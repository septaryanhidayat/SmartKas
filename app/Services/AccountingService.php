<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashAccountType;
use App\Enums\CashTransactionType;
use App\Enums\SavingsTransactionType;
use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\CashTransfer;
use App\Models\CoaAccount;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRequest;
use App\Models\GeneralBill;
use App\Models\GeneralBillPayment;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use App\Models\StudentSavingsTransaction;
use App\Models\Unit;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class AccountingService
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingInitializerService $initializer
    ) {}

    /**
     * Create a balanced double-entry journal entry.
     *
     * @param  array<array{coa_account_id: int, unit_id?: ?int, cash_account_id?: ?int, debit?: int, credit?: int, memo?: ?string}>  $lines
     */
    public function postJournal(
        ?int $unitId,
        CarbonInterface|string $entryDate,
        string $description,
        array $lines,
        ?string $sourceType = null,
        ?int $sourceId = null,
        bool $isAuto = true,
        ?int $createdByUserId = null,
        bool $skipClosingCheck = false
    ): JournalEntry {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('Jurnal akuntansi wajib memiliki minimal 2 baris (Debit & Kredit).');
        }

        $date = Carbon::parse($entryDate);
        if (! $skipClosingCheck) {
            $this->closingPeriodService->ensurePeriodIsOpen($unitId, $date);
        }

        $totalDebit = 0;
        $totalCredit = 0;
        $normalizedLines = [];

        foreach ($lines as $line) {
            $debit = max(0, (int) ($line['debit'] ?? 0));
            $credit = max(0, (int) ($line['credit'] ?? 0));

            if ($debit === 0 && $credit === 0) {
                continue;
            }

            if ($debit > 0 && $credit > 0) {
                throw new InvalidArgumentException('Satu baris jurnal tidak boleh memiliki nominal Debit dan Kredit sekaligus.');
            }

            $totalDebit += $debit;
            $totalCredit += $credit;

            $normalizedLines[] = [
                'coa_account_id' => (int) $line['coa_account_id'],
                'unit_id' => $line['unit_id'] ?? $unitId,
                'cash_account_id' => $line['cash_account_id'] ?? null,
                'debit' => $debit,
                'credit' => $credit,
                'memo' => $line['memo'] ?? null,
            ];
        }

        if ($totalDebit <= 0 || $totalDebit !== $totalCredit) {
            throw new InvalidArgumentException(
                'Jurnal tidak seimbang (unbalanced): Total Debit ('.format_rupiah($totalDebit).') != Total Kredit ('.format_rupiah($totalCredit).').'
            );
        }

        $creatorId = $createdByUserId ?? auth()->id() ?? 1;

        return DB::transaction(function () use (
            $unitId,
            $date,
            $description,
            $normalizedLines,
            $totalDebit,
            $totalCredit,
            $sourceType,
            $sourceId,
            $isAuto,
            $creatorId
        ): JournalEntry {
            $unitCode = $unitId ? (Unit::find($unitId)?->code?->value ?? 'UNIT') : 'YAYASAN';
            $prefix = sprintf('JRN/%s/%s', $unitCode, $date->format('Ym'));
            $seq = JournalEntry::withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('journal_number', 'like', "{$prefix}%")
                ->count() + 1;
            $journalNumber = sprintf('%s/%05d', $prefix, $seq);

            $entry = JournalEntry::create([
                'unit_id' => $unitId,
                'journal_number' => $journalNumber,
                'entry_date' => $date->toDateString(),
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => mb_strimwidth($description, 0, 255, '...', 'UTF-8'),
                'total_debit' => $totalDebit,
                'total_credit' => $totalCredit,
                'status' => 'posted',
                'is_auto' => $isAuto,
                'created_by' => $creatorId,
            ]);

            foreach ($normalizedLines as $line) {
                JournalEntryLine::create([
                    'journal_entry_id' => $entry->id,
                    'coa_account_id' => $line['coa_account_id'],
                    'unit_id' => $line['unit_id'],
                    'cash_account_id' => $line['cash_account_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'],
                ]);
            }

            return $entry;
        });
    }

    public function coaByCode(string $code): CoaAccount
    {
        $account = CoaAccount::where('code', $code)->first();
        if (! $account) {
            $this->initializer->ensureCoaAccounts();
            $account = CoaAccount::where('code', $code)->firstOrFail();
        }

        return $account;
    }

    public function resolveCashCoa(CashAccount $cashAccount): CoaAccount
    {
        if ($cashAccount->coaAccount) {
            return $cashAccount->coaAccount;
        }

        return match ($cashAccount->type) {
            CashAccountType::BANK => $this->coaByCode('1102'),
            CashAccountType::PETTY_CASH => $this->coaByCode('1103'),
            default => $this->coaByCode('1101'),
        };
    }

    public function resolveRevenueCoaForInvoice(Invoice $invoice): CoaAccount
    {
        $invoice->loadMissing([
            'feeCategory.coaAccount',
            'feeComponent' => fn ($q) => $q->withoutGlobalScope('unit_scope')->withTrashed()->with('feeCategory.coaAccount'),
        ]);

        if ($invoice->feeCategory?->coaAccount) {
            return $invoice->feeCategory->coaAccount;
        }

        if ($invoice->feeComponent?->feeCategory?->coaAccount) {
            return $invoice->feeComponent->feeCategory->coaAccount;
        }

        return $this->coaByCode($invoice->is_free_bill ? '4105' : '4101');
    }

    public function resolveExpenseCoaForCategory(?ExpenseCategory $category): CoaAccount
    {
        if ($category?->coaAccount) {
            return $category->coaAccount;
        }

        return $this->coaByCode('5107');
    }

    public function postInvoiceAccrual(Invoice $invoice, bool $skipClosingCheck = false): ?JournalEntry
    {
        if ((int) $invoice->net_amount <= 0) {
            return null;
        }

        $arCoa = $this->coaByCode('1110');
        $revCoa = $this->resolveRevenueCoaForInvoice($invoice);
        $amount = (int) $invoice->net_amount;
        $entryDate = $invoice->due_date ?? $invoice->created_at ?? now();

        return $this->postJournal(
            unitId: $invoice->unit_id,
            entryDate: $entryDate,
            description: "Pengakuan Piutang Tagihan {$invoice->invoice_number} ({$invoice->display_title})",
            lines: [
                ['coa_account_id' => $arCoa->id, 'unit_id' => $invoice->unit_id, 'debit' => $amount, 'memo' => $invoice->invoice_number],
                ['coa_account_id' => $revCoa->id, 'unit_id' => $invoice->unit_id, 'credit' => $amount, 'memo' => $invoice->display_title],
            ],
            sourceType: Invoice::class,
            sourceId: $invoice->id,
            isAuto: true,
            createdByUserId: $invoice->created_by,
            skipClosingCheck: $skipClosingCheck
        );
    }

    public function postPaymentReceipt(Payment $payment, bool $skipClosingCheck = false): ?JournalEntry
    {
        if ((int) $payment->total_amount <= 0) {
            return null;
        }

        $payment->loadMissing('cashAccount');
        $cashCoa = $this->resolveCashCoa($payment->cashAccount);
        $arCoa = $this->coaByCode('1110');
        $amount = (int) $payment->total_amount;

        return $this->postJournal(
            unitId: $payment->unit_id,
            entryDate: $payment->payment_date,
            description: "Penerimaan Pembayaran {$payment->receipt_number}",
            lines: [
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $payment->unit_id, 'cash_account_id' => $payment->cash_account_id, 'debit' => $amount, 'memo' => $payment->receipt_number],
                ['coa_account_id' => $arCoa->id, 'unit_id' => $payment->unit_id, 'credit' => $amount, 'memo' => $payment->receipt_number],
            ],
            sourceType: Payment::class,
            sourceId: $payment->id,
            isAuto: true,
            createdByUserId: $payment->created_by,
            skipClosingCheck: $skipClosingCheck
        );
    }

    public function postPaymentVoid(Payment $payment): ?JournalEntry
    {
        if ((int) $payment->total_amount <= 0) {
            return null;
        }

        $payment->loadMissing('cashAccount');
        $cashCoa = $this->resolveCashCoa($payment->cashAccount);
        $arCoa = $this->coaByCode('1110');
        $amount = (int) $payment->total_amount;

        return $this->postJournal(
            unitId: $payment->unit_id,
            entryDate: $payment->voided_at ?? now(),
            description: "Jurnal Pembalik Void Kwitansi {$payment->receipt_number}",
            lines: [
                ['coa_account_id' => $arCoa->id, 'unit_id' => $payment->unit_id, 'debit' => $amount, 'memo' => "Void {$payment->receipt_number}"],
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $payment->unit_id, 'cash_account_id' => $payment->cash_account_id, 'credit' => $amount, 'memo' => "Void {$payment->receipt_number}"],
            ],
            sourceType: Payment::class,
            sourceId: $payment->id,
            isAuto: true,
            createdByUserId: $payment->voided_by ?? auth()->id() ?? 1
        );
    }

    public function postExpenseDisbursement(ExpenseRequest $expense, bool $skipClosingCheck = false): ?JournalEntry
    {
        $amount = (int) ($expense->approved_amount ?? $expense->requested_amount);
        if ($amount <= 0 || ! $expense->cash_account_id) {
            return null;
        }

        $expense->loadMissing(['cashAccount', 'expenseCategory.coaAccount']);
        $cashCoa = $this->resolveCashCoa($expense->cashAccount);
        $expenseCoa = $this->resolveExpenseCoaForCategory($expense->expenseCategory);

        return $this->postJournal(
            unitId: $expense->unit_id,
            entryDate: $expense->disbursed_at ?? $expense->transaction_date ?? now(),
            description: "Pengeluaran {$expense->request_number}: {$expense->title}",
            lines: [
                ['coa_account_id' => $expenseCoa->id, 'unit_id' => $expense->unit_id, 'debit' => $amount, 'memo' => $expense->title],
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $expense->unit_id, 'cash_account_id' => $expense->cash_account_id, 'credit' => $amount, 'memo' => $expense->request_number],
            ],
            sourceType: ExpenseRequest::class,
            sourceId: $expense->id,
            isAuto: true,
            createdByUserId: $expense->disbursed_by ?? $expense->requested_by,
            skipClosingCheck: $skipClosingCheck
        );
    }

    public function postSavingsTransaction(StudentSavingsTransaction $tx, bool $skipClosingCheck = false): ?JournalEntry
    {
        if ((int) $tx->amount <= 0) {
            return null;
        }

        $tx->loadMissing('cashAccount');
        $savingsLiabilityCoa = $this->coaByCode('2101');
        $cashCoa = $tx->cashAccount
            ? $this->resolveCashCoa($tx->cashAccount)
            : $this->coaByCode('3101');

        $amount = (int) $tx->amount;
        $isDeposit = in_array($tx->type, [SavingsTransactionType::DEPOSIT, SavingsTransactionType::OPENING_BALANCE], true);

        $lines = $isDeposit
            ? [
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'debit' => $amount, 'memo' => $tx->reference_number],
                ['coa_account_id' => $savingsLiabilityCoa->id, 'unit_id' => $tx->unit_id, 'credit' => $amount, 'memo' => $tx->notes ?? $tx->reference_number],
            ]
            : [
                ['coa_account_id' => $savingsLiabilityCoa->id, 'unit_id' => $tx->unit_id, 'debit' => $amount, 'memo' => $tx->notes ?? $tx->reference_number],
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'credit' => $amount, 'memo' => $tx->reference_number],
            ];

        return $this->postJournal(
            unitId: $tx->unit_id,
            entryDate: $tx->transaction_date,
            description: "{$tx->type->label()} [{$tx->reference_number}]",
            lines: $lines,
            sourceType: StudentSavingsTransaction::class,
            sourceId: $tx->id,
            isAuto: true,
            createdByUserId: $tx->created_by,
            skipClosingCheck: $skipClosingCheck
        );
    }

    public function postCashTransfer(CashTransfer $transfer): JournalEntry
    {
        $transfer->loadMissing(['fromCashAccount', 'toCashAccount']);
        $fromCoa = $this->resolveCashCoa($transfer->fromCashAccount);
        $toCoa = $this->resolveCashCoa($transfer->toCashAccount);
        $amount = (int) $transfer->amount;

        $fromUnit = $transfer->from_unit_id;
        $toUnit = $transfer->to_unit_id;

        if ($fromUnit && $toUnit && $fromUnit !== $toUnit) {
            $rkCoa = $this->coaByCode('3109');

            return $this->postJournal(
                unitId: $toUnit,
                entryDate: $transfer->transfer_date,
                description: "{$transfer->transfer_type->label()} [{$transfer->transfer_number}]",
                lines: [
                    ['coa_account_id' => $toCoa->id, 'unit_id' => $toUnit, 'cash_account_id' => $transfer->to_cash_account_id, 'debit' => $amount, 'memo' => "Masuk ke {$transfer->toCashAccount->name}"],
                    ['coa_account_id' => $rkCoa->id, 'unit_id' => $toUnit, 'credit' => $amount, 'memo' => 'Terima dana dari unit asal'],
                    ['coa_account_id' => $rkCoa->id, 'unit_id' => $fromUnit, 'debit' => $amount, 'memo' => 'Kirim dana ke unit tujuan'],
                    ['coa_account_id' => $fromCoa->id, 'unit_id' => $fromUnit, 'cash_account_id' => $transfer->from_cash_account_id, 'credit' => $amount, 'memo' => "Keluar dari {$transfer->fromCashAccount->name}"],
                ],
                sourceType: CashTransfer::class,
                sourceId: $transfer->id,
                isAuto: true,
                createdByUserId: $transfer->created_by
            );
        }

        return $this->postJournal(
            unitId: $toUnit ?? $fromUnit,
            entryDate: $transfer->transfer_date,
            description: "{$transfer->transfer_type->label()} [{$transfer->transfer_number}]",
            lines: [
                ['coa_account_id' => $toCoa->id, 'unit_id' => $toUnit, 'cash_account_id' => $transfer->to_cash_account_id, 'debit' => $amount, 'memo' => "Masuk ke {$transfer->toCashAccount->name}"],
                ['coa_account_id' => $fromCoa->id, 'unit_id' => $fromUnit, 'cash_account_id' => $transfer->from_cash_account_id, 'credit' => $amount, 'memo' => "Keluar dari {$transfer->fromCashAccount->name}"],
            ],
            sourceType: CashTransfer::class,
            sourceId: $transfer->id,
            isAuto: true,
            createdByUserId: $transfer->created_by
        );
    }

    public function postCashTransaction(CashTransaction $tx): JournalEntry
    {
        $tx->loadMissing('cashAccount');
        $cashCoa = $this->resolveCashCoa($tx->cashAccount);
        $amount = (int) $tx->amount;

        $lines = $tx->type === CashTransactionType::INCOME
            ? [
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'debit' => $amount, 'memo' => $tx->transaction_number],
                ['coa_account_id' => $tx->coa_account_id, 'unit_id' => $tx->unit_id, 'credit' => $amount, 'memo' => $tx->title],
            ]
            : [
                ['coa_account_id' => $tx->coa_account_id, 'unit_id' => $tx->unit_id, 'debit' => $amount, 'memo' => $tx->title],
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'credit' => $amount, 'memo' => $tx->transaction_number],
            ];

        return $this->postJournal(
            unitId: $tx->unit_id,
            entryDate: $tx->transaction_date,
            description: "{$tx->type->label()} [{$tx->transaction_number}]: {$tx->title}",
            lines: $lines,
            sourceType: CashTransaction::class,
            sourceId: $tx->id,
            isAuto: true,
            createdByUserId: $tx->created_by
        );
    }

    public function postGeneralBillAccrual(GeneralBill $bill): JournalEntry
    {
        $arCoa = $this->coaByCode('1111');
        $revCoaId = $bill->coa_account_id ?: $this->coaByCode('4203')->id;
        $amount = (int) $bill->amount;

        return $this->postJournal(
            unitId: $bill->unit_id,
            entryDate: $bill->bill_date,
            description: "Tagihan Bebas Umum [{$bill->bill_number}]: {$bill->title} ({$bill->payer_name})",
            lines: [
                ['coa_account_id' => $arCoa->id, 'unit_id' => $bill->unit_id, 'debit' => $amount, 'memo' => $bill->bill_number],
                ['coa_account_id' => $revCoaId, 'unit_id' => $bill->unit_id, 'credit' => $amount, 'memo' => $bill->title],
            ],
            sourceType: GeneralBill::class,
            sourceId: $bill->id,
            isAuto: true,
            createdByUserId: $bill->created_by
        );
    }

    public function postGeneralBillPayment(GeneralBillPayment $payment): JournalEntry
    {
        $payment->loadMissing(['cashAccount', 'generalBill']);
        $cashCoa = $this->resolveCashCoa($payment->cashAccount);
        $arCoa = $this->coaByCode('1111');
        $amount = (int) $payment->amount;

        return $this->postJournal(
            unitId: $payment->unit_id,
            entryDate: $payment->payment_date,
            description: "Pembayaran Tagihan Bebas [{$payment->receipt_number}]: {$payment->generalBill->title}",
            lines: [
                ['coa_account_id' => $cashCoa->id, 'unit_id' => $payment->unit_id, 'cash_account_id' => $payment->cash_account_id, 'debit' => $amount, 'memo' => $payment->receipt_number],
                ['coa_account_id' => $arCoa->id, 'unit_id' => $payment->unit_id, 'credit' => $amount, 'memo' => $payment->generalBill->bill_number],
            ],
            sourceType: GeneralBillPayment::class,
            sourceId: $payment->id,
            isAuto: true,
            createdByUserId: $payment->created_by
        );
    }
}
