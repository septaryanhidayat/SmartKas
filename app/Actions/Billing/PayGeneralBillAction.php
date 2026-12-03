<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\GeneralBillStatus;
use App\Enums\LedgerType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\GeneralBill;
use App\Models\GeneralBillPayment;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PayGeneralBillAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    public function execute(
        int $generalBillId,
        int $cashAccountId,
        int $amount,
        PaymentMethod $paymentMethod = PaymentMethod::CASH,
        ?Carbon $paymentDate = null,
        ?string $referenceNumber = null,
        ?string $notes = null,
        ?int $createdByUserId = null
    ): GeneralBillPayment {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal pembayaran tagihan bebas harus lebih dari Rp 0.');
        }

        $date = $paymentDate ?? Carbon::now();
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;

        return DB::transaction(function () use (
            $generalBillId,
            $cashAccountId,
            $amount,
            $paymentMethod,
            $date,
            $referenceNumber,
            $notes,
            $creatorId
        ): GeneralBillPayment {
            $bill = GeneralBill::withoutGlobalScope('unit_scope')
                ->with('unit')
                ->where('id', $generalBillId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->closingPeriodService->ensurePeriodIsOpen($bill->unit_id, $date);

            if ($bill->status === GeneralBillStatus::PAID) {
                throw new DomainException("Tagihan bebas [{$bill->bill_number}] sudah lunas.");
            }
            if ($bill->status === GeneralBillStatus::VOID) {
                throw new DomainException("Tagihan bebas [{$bill->bill_number}] telah dibatalkan.");
            }

            $remaining = $bill->remaining_amount;
            if ($amount > $remaining) {
                throw new DomainException('Nominal pembayaran melebihi sisa tagihan ('.format_rupiah($remaining).').');
            }

            $cashAccount = CashAccount::withoutGlobalScope('unit_scope')
                ->where('id', $cashAccountId)
                ->lockForUpdate()
                ->firstOrFail();

            $prefix = sprintf('KWB/%s/%s', $bill->unit->code->value, $date->format('Ym'));
            $seq = GeneralBillPayment::withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('receipt_number', 'like', "{$prefix}%")
                ->count() + 1;
            $receiptNo = sprintf('%s/%04d', $prefix, $seq);

            $payment = GeneralBillPayment::create([
                'unit_id' => $bill->unit_id,
                'general_bill_id' => $bill->id,
                'cash_account_id' => $cashAccount->id,
                'receipt_number' => $receiptNo,
                'payment_date' => $date,
                'payment_method' => $paymentMethod,
                'amount' => $amount,
                'reference_number' => $referenceNumber,
                'notes' => $notes,
                'status' => PaymentStatus::COMPLETED,
                'created_by' => $creatorId,
            ]);

            $newPaid = (int) $bill->paid_amount + $amount;
            $bill->update([
                'paid_amount' => $newPaid,
                'status' => $newPaid >= (int) $bill->amount ? GeneralBillStatus::PAID : GeneralBillStatus::PARTIAL,
            ]);

            $balanceBefore = (int) $cashAccount->current_balance;
            $balanceAfter = $balanceBefore + $amount;
            $cashAccount->update(['current_balance' => $balanceAfter]);

            CashLedger::create([
                'unit_id' => $bill->unit_id,
                'cash_account_id' => $cashAccount->id,
                'transaction_date' => $date,
                'type' => LedgerType::IN,
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reference_type' => GeneralBillPayment::class,
                'reference_id' => $payment->id,
                'description' => "Penerimaan Tagihan Bebas {$receiptNo} ({$bill->title} - {$bill->payer_name})",
                'created_by' => $creatorId,
            ]);

            $this->accountingService->postGeneralBillPayment($payment);

            return $payment;
        });
    }
}
