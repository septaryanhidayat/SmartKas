<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashAccountType;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\SavingsTransactionType;
use App\Models\CashAccount;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRequest;
use App\Models\FeeCategory;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\StudentSavingsTransaction;
use Illuminate\Support\Facades\DB;

class AccountingSyncService
{
    public function __construct(
        protected AccountingInitializerService $initializer,
        protected AccountingService $accountingService
    ) {}

    /**
     * Backfill / synchronize any un-journaled financial records into double-entry journals.
     * Safe and idempotent to run repeatedly.
     *
     * @return array{invoices: int, payments: int, expenses: int, savings: int, opening_accounts: int}
     */
    public function syncMissingJournals(): array
    {
        $this->initializer->ensureDefaults();
        DB::connection()->disableQueryLog();

        $counts = [
            'invoices' => 0,
            'payments' => 0,
            'expenses' => 0,
            'savings' => 0,
            'opening_accounts' => 0,
        ];

        $coaMap = DB::table('coa_accounts')->pluck('id', 'code')->all();
        $arCoaId = $coaMap['1110'];
        $savingsLiabilityCoaId = $coaMap['2101'];
        $netAssetCoaId = $coaMap['3101'];
        $defaultRevCoaId = $coaMap['4101'];
        $freeRevCoaId = $coaMap['4105'];
        $defaultExpCoaId = $coaMap['5107'];

        $cashAccounts = CashAccount::withoutGlobalScope('unit_scope')->get()->keyBy('id');
        $feeCatCoa = FeeCategory::pluck('coa_account_id', 'id')->all();
        $feeCompCat = DB::table('fee_components')->pluck('fee_category_id', 'id')->all();
        $expCatCoa = ExpenseCategory::pluck('coa_account_id', 'id')->all();
        $unitCodes = DB::table('units')->pluck('code', 'id')->all();

        $existingSeq = (int) JournalEntry::withoutGlobalScope('unit_scope')->withTrashed()->count();
        $nowStr = now()->toDateTimeString();

        // 1. Invoices (AR Accrual)
        $syncedInvoiceIds = JournalEntry::withoutGlobalScope('unit_scope')
            ->where('source_type', Invoice::class)
            ->pluck('source_id')
            ->flip()
            ->all();

        Invoice::withoutGlobalScope('unit_scope')
            ->where('status', '!=', InvoiceStatus::VOID->value)
            ->where('net_amount', '>', 0)
            ->orderBy('id')
            ->chunkById(500, function ($invoices) use (
                &$syncedInvoiceIds,
                &$counts,
                &$existingSeq,
                $arCoaId,
                $feeCatCoa,
                $feeCompCat,
                $defaultRevCoaId,
                $freeRevCoaId,
                $unitCodes,
                $nowStr
            ): void {
                $entryBatch = [];
                $pendingLines = [];

                foreach ($invoices as $inv) {
                    if (isset($syncedInvoiceIds[$inv->id])) {
                        continue;
                    }

                    $catId = $inv->fee_category_id ?: ($feeCompCat[$inv->fee_component_id] ?? null);
                    $revCoaId = ($catId && ! empty($feeCatCoa[$catId]))
                        ? $feeCatCoa[$catId]
                        : ($inv->is_free_bill ? $freeRevCoaId : $defaultRevCoaId);

                    $existingSeq++;
                    $unitCode = $unitCodes[$inv->unit_id] ?? 'UNIT';
                    $entryDate = $inv->due_date?->toDateString() ?? $inv->created_at?->toDateString() ?? now()->toDateString();
                    $ym = str_replace('-', '', substr($entryDate, 0, 7));
                    $jrnNo = sprintf('JRN/%s/%s/S%06d', $unitCode, $ym, $existingSeq);

                    $entryBatch[] = [
                        'unit_id' => $inv->unit_id,
                        'journal_number' => $jrnNo,
                        'entry_date' => $entryDate,
                        'source_type' => Invoice::class,
                        'source_id' => $inv->id,
                        'description' => mb_strimwidth("Pengakuan Piutang {$inv->invoice_number}", 0, 255, '...', 'UTF-8'),
                        'total_debit' => (int) $inv->net_amount,
                        'total_credit' => (int) $inv->net_amount,
                        'status' => 'posted',
                        'is_auto' => true,
                        'created_by' => $inv->created_by,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];

                    $pendingLines[$jrnNo] = [
                        ['coa_account_id' => $arCoaId, 'unit_id' => $inv->unit_id, 'cash_account_id' => null, 'debit' => (int) $inv->net_amount, 'credit' => 0, 'memo' => $inv->invoice_number],
                        ['coa_account_id' => $revCoaId, 'unit_id' => $inv->unit_id, 'cash_account_id' => null, 'debit' => 0, 'credit' => (int) $inv->net_amount, 'memo' => $inv->invoice_number],
                    ];
                    $counts['invoices']++;
                }

                if ($entryBatch !== []) {
                    $this->insertJournalBatch($entryBatch, $pendingLines, $nowStr);
                }
            });

        // 2. Payments (Completed)
        $syncedPaymentIds = JournalEntry::withoutGlobalScope('unit_scope')
            ->where('source_type', Payment::class)
            ->pluck('source_id')
            ->flip()
            ->all();

        Payment::withoutGlobalScope('unit_scope')
            ->where('status', PaymentStatus::COMPLETED->value)
            ->where('total_amount', '>', 0)
            ->orderBy('id')
            ->chunkById(500, function ($payments) use (
                &$syncedPaymentIds,
                &$counts,
                &$existingSeq,
                $cashAccounts,
                $coaMap,
                $arCoaId,
                $unitCodes,
                $nowStr
            ): void {
                $entryBatch = [];
                $pendingLines = [];

                foreach ($payments as $pay) {
                    if (isset($syncedPaymentIds[$pay->id])) {
                        continue;
                    }

                    $ca = $cashAccounts->get($pay->cash_account_id);
                    $cashCoaId = $this->resolveCashCoaId($ca, $coaMap);
                    $existingSeq++;
                    $unitCode = $unitCodes[$pay->unit_id] ?? 'UNIT';
                    $entryDate = $pay->payment_date?->toDateString() ?? now()->toDateString();
                    $ym = str_replace('-', '', substr($entryDate, 0, 7));
                    $jrnNo = sprintf('JRN/%s/%s/S%06d', $unitCode, $ym, $existingSeq);

                    $entryBatch[] = [
                        'unit_id' => $pay->unit_id,
                        'journal_number' => $jrnNo,
                        'entry_date' => $entryDate,
                        'source_type' => Payment::class,
                        'source_id' => $pay->id,
                        'description' => mb_strimwidth("Penerimaan Pembayaran {$pay->receipt_number}", 0, 255, '...', 'UTF-8'),
                        'total_debit' => (int) $pay->total_amount,
                        'total_credit' => (int) $pay->total_amount,
                        'status' => 'posted',
                        'is_auto' => true,
                        'created_by' => $pay->created_by,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];

                    $pendingLines[$jrnNo] = [
                        ['coa_account_id' => $cashCoaId, 'unit_id' => $pay->unit_id, 'cash_account_id' => $pay->cash_account_id, 'debit' => (int) $pay->total_amount, 'credit' => 0, 'memo' => $pay->receipt_number],
                        ['coa_account_id' => $arCoaId, 'unit_id' => $pay->unit_id, 'cash_account_id' => null, 'debit' => 0, 'credit' => (int) $pay->total_amount, 'memo' => $pay->receipt_number],
                    ];
                    $counts['payments']++;
                }

                if ($entryBatch !== []) {
                    $this->insertJournalBatch($entryBatch, $pendingLines, $nowStr);
                }
            });

        // 3. Disbursed Expenses
        $syncedExpenseIds = JournalEntry::withoutGlobalScope('unit_scope')
            ->where('source_type', ExpenseRequest::class)
            ->pluck('source_id')
            ->flip()
            ->all();

        ExpenseRequest::withoutGlobalScope('unit_scope')
            ->where('status', ExpenseStatus::DISBURSED->value)
            ->whereNotNull('cash_account_id')
            ->orderBy('id')
            ->chunkById(200, function ($expenses) use (
                &$syncedExpenseIds,
                &$counts,
                &$existingSeq,
                $cashAccounts,
                $coaMap,
                $expCatCoa,
                $defaultExpCoaId,
                $unitCodes,
                $nowStr
            ): void {
                $entryBatch = [];
                $pendingLines = [];

                foreach ($expenses as $exp) {
                    if (isset($syncedExpenseIds[$exp->id])) {
                        continue;
                    }

                    $amt = (int) ($exp->approved_amount ?? $exp->requested_amount);
                    if ($amt <= 0) {
                        continue;
                    }

                    $ca = $cashAccounts->get($exp->cash_account_id);
                    $cashCoaId = $this->resolveCashCoaId($ca, $coaMap);
                    $expCoaId = $expCatCoa[$exp->expense_category_id] ?? $defaultExpCoaId;

                    $existingSeq++;
                    $unitCode = $unitCodes[$exp->unit_id] ?? 'UNIT';
                    $entryDate = $exp->disbursed_at?->toDateString() ?? $exp->transaction_date?->toDateString() ?? now()->toDateString();
                    $ym = str_replace('-', '', substr($entryDate, 0, 7));
                    $jrnNo = sprintf('JRN/%s/%s/S%06d', $unitCode, $ym, $existingSeq);

                    $entryBatch[] = [
                        'unit_id' => $exp->unit_id,
                        'journal_number' => $jrnNo,
                        'entry_date' => $entryDate,
                        'source_type' => ExpenseRequest::class,
                        'source_id' => $exp->id,
                        'description' => mb_strimwidth("Pengeluaran {$exp->request_number}: {$exp->title}", 0, 255, '...', 'UTF-8'),
                        'total_debit' => $amt,
                        'total_credit' => $amt,
                        'status' => 'posted',
                        'is_auto' => true,
                        'created_by' => $exp->disbursed_by ?? $exp->requested_by,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];

                    $pendingLines[$jrnNo] = [
                        ['coa_account_id' => $expCoaId, 'unit_id' => $exp->unit_id, 'cash_account_id' => null, 'debit' => $amt, 'credit' => 0, 'memo' => $exp->title],
                        ['coa_account_id' => $cashCoaId, 'unit_id' => $exp->unit_id, 'cash_account_id' => $exp->cash_account_id, 'debit' => 0, 'credit' => $amt, 'memo' => $exp->request_number],
                    ];
                    $counts['expenses']++;
                }

                if ($entryBatch !== []) {
                    $this->insertJournalBatch($entryBatch, $pendingLines, $nowStr);
                }
            });

        // 4. Student Savings Transactions
        $syncedSavingsIds = JournalEntry::withoutGlobalScope('unit_scope')
            ->where('source_type', StudentSavingsTransaction::class)
            ->pluck('source_id')
            ->flip()
            ->all();

        StudentSavingsTransaction::withoutGlobalScope('unit_scope')
            ->where('amount', '>', 0)
            ->orderBy('id')
            ->chunkById(200, function ($txs) use (
                &$syncedSavingsIds,
                &$counts,
                &$existingSeq,
                $cashAccounts,
                $coaMap,
                $savingsLiabilityCoaId,
                $netAssetCoaId,
                $unitCodes,
                $nowStr
            ): void {
                $entryBatch = [];
                $pendingLines = [];

                foreach ($txs as $tx) {
                    if (isset($syncedSavingsIds[$tx->id])) {
                        continue;
                    }

                    $ca = $tx->cash_account_id ? $cashAccounts->get($tx->cash_account_id) : null;
                    $cashOrEquityCoaId = $ca ? $this->resolveCashCoaId($ca, $coaMap) : $netAssetCoaId;
                    $isDeposit = in_array($tx->type, [SavingsTransactionType::DEPOSIT, SavingsTransactionType::OPENING_BALANCE], true);

                    $existingSeq++;
                    $unitCode = $unitCodes[$tx->unit_id] ?? 'UNIT';
                    $entryDate = $tx->transaction_date?->toDateString() ?? now()->toDateString();
                    $ym = str_replace('-', '', substr($entryDate, 0, 7));
                    $jrnNo = sprintf('JRN/%s/%s/S%06d', $unitCode, $ym, $existingSeq);
                    $amt = (int) $tx->amount;

                    $entryBatch[] = [
                        'unit_id' => $tx->unit_id,
                        'journal_number' => $jrnNo,
                        'entry_date' => $entryDate,
                        'source_type' => StudentSavingsTransaction::class,
                        'source_id' => $tx->id,
                        'description' => mb_strimwidth("{$tx->type->label()} [{$tx->reference_number}]", 0, 255, '...', 'UTF-8'),
                        'total_debit' => $amt,
                        'total_credit' => $amt,
                        'status' => 'posted',
                        'is_auto' => true,
                        'created_by' => $tx->created_by,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];

                    $pendingLines[$jrnNo] = $isDeposit
                        ? [
                            ['coa_account_id' => $cashOrEquityCoaId, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'debit' => $amt, 'credit' => 0, 'memo' => $tx->reference_number],
                            ['coa_account_id' => $savingsLiabilityCoaId, 'unit_id' => $tx->unit_id, 'cash_account_id' => null, 'debit' => 0, 'credit' => $amt, 'memo' => $tx->reference_number],
                        ]
                        : [
                            ['coa_account_id' => $savingsLiabilityCoaId, 'unit_id' => $tx->unit_id, 'cash_account_id' => null, 'debit' => $amt, 'credit' => 0, 'memo' => $tx->reference_number],
                            ['coa_account_id' => $cashOrEquityCoaId, 'unit_id' => $tx->unit_id, 'cash_account_id' => $tx->cash_account_id, 'debit' => 0, 'credit' => $amt, 'memo' => $tx->reference_number],
                        ];
                    $counts['savings']++;
                }

                if ($entryBatch !== []) {
                    $this->insertJournalBatch($entryBatch, $pendingLines, $nowStr);
                }
            });

        // 5. Reconcile any un-journaled opening cash balances (e.g. seeded cash accounts)
        $hasOpening = JournalEntry::withoutGlobalScope('unit_scope')
            ->where('source_type', 'OpeningBalanceSync')
            ->exists();

        if (! $hasOpening) {
            $journaledCashByAccount = DB::table('journal_entry_lines')
                ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_entry_id')
                ->where('journal_entries.status', 'posted')
                ->whereNull('journal_entries.deleted_at')
                ->whereNotNull('journal_entry_lines.cash_account_id')
                ->groupBy('journal_entry_lines.cash_account_id')
                ->selectRaw('journal_entry_lines.cash_account_id, COALESCE(SUM(debit), 0) as sum_debit, COALESCE(SUM(credit), 0) as sum_credit')
                ->get()
                ->mapWithKeys(fn ($row) => [$row->cash_account_id => (int) $row->sum_debit - (int) $row->sum_credit])
                ->all();

            foreach ($cashAccounts as $ca) {
                $journalBal = (int) ($journaledCashByAccount[$ca->id] ?? 0);
                $diff = (int) $ca->current_balance - $journalBal;
                if ($diff <= 0) {
                    continue;
                }

                $cashCoaId = $this->resolveCashCoaId($ca, $coaMap);
                $this->accountingService->postJournal(
                    unitId: $ca->unit_id,
                    entryDate: now()->startOfYear()->toDateString(),
                    description: "Saldo Awal Akun Kas/Bank: {$ca->name}",
                    lines: [
                        ['coa_account_id' => $cashCoaId, 'unit_id' => $ca->unit_id, 'cash_account_id' => $ca->id, 'debit' => $diff, 'memo' => 'Saldo Awal'],
                        ['coa_account_id' => $netAssetCoaId, 'unit_id' => $ca->unit_id, 'credit' => $diff, 'memo' => 'Saldo Awal'],
                    ],
                    sourceType: 'OpeningBalanceSync',
                    sourceId: $ca->id,
                    isAuto: true,
                    skipClosingCheck: true
                );
                $counts['opening_accounts']++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<int, array<string, mixed>>  $entryBatch
     * @param  array<string, array<int, array<string, mixed>>>  $pendingLines
     */
    protected function insertJournalBatch(array $entryBatch, array $pendingLines, string $nowStr): void
    {
        DB::transaction(function () use ($entryBatch, $pendingLines, $nowStr): void {
            DB::table('journal_entries')->insert($entryBatch);

            $jrnNumbers = array_keys($pendingLines);
            $idMap = DB::table('journal_entries')
                ->whereIn('journal_number', $jrnNumbers)
                ->pluck('id', 'journal_number')
                ->all();

            $lineBatch = [];
            foreach ($pendingLines as $jrnNo => $lines) {
                $entryId = $idMap[$jrnNo] ?? null;
                if (! $entryId) {
                    continue;
                }
                foreach ($lines as $line) {
                    $lineBatch[] = [
                        'journal_entry_id' => $entryId,
                        'coa_account_id' => $line['coa_account_id'],
                        'unit_id' => $line['unit_id'],
                        'cash_account_id' => $line['cash_account_id'],
                        'debit' => $line['debit'],
                        'credit' => $line['credit'],
                        'memo' => $line['memo'],
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }
            }

            if ($lineBatch !== []) {
                foreach (array_chunk($lineBatch, 1000) as $chunk) {
                    DB::table('journal_entry_lines')->insert($chunk);
                }
            }
        });
    }

    /**
     * @param  array<string, int>  $coaMap
     */
    protected function resolveCashCoaId(?CashAccount $ca, array $coaMap): int
    {
        if (! $ca) {
            return $coaMap['1101'];
        }

        return match ($ca->type) {
            CashAccountType::BANK => $coaMap['1102'],
            CashAccountType::PETTY_CASH => $coaMap['1103'],
            default => $coaMap['1101'],
        };
    }
}
