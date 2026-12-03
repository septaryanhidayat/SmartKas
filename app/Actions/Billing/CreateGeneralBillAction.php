<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\GeneralBillStatus;
use App\Enums\PaymentMethod;
use App\Models\GeneralBill;
use App\Models\Unit;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CreateGeneralBillAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService,
        protected PayGeneralBillAction $payAction
    ) {}

    public function execute(
        int $unitId,
        string $payerName,
        string $categoryName,
        string $title,
        int $amount,
        ?int $coaAccountId = null,
        string $payerType = 'umum',
        ?string $payerPhone = null,
        ?string $description = null,
        ?Carbon $billDate = null,
        ?Carbon $dueDate = null,
        bool $payImmediately = false,
        ?int $cashAccountId = null,
        ?PaymentMethod $paymentMethod = null,
        ?string $referenceNumber = null,
        ?int $createdByUserId = null
    ): GeneralBill {
        $unit = Unit::findOrFail($unitId);
        $bDate = $billDate ?? Carbon::now();
        $dDate = $dueDate ?? $bDate->copy()->addDays(14);
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;

        $this->closingPeriodService->ensurePeriodIsOpen($unit->id, $bDate);

        return DB::transaction(function () use (
            $unit,
            $coaAccountId,
            $payerName,
            $payerPhone,
            $payerType,
            $categoryName,
            $title,
            $description,
            $bDate,
            $dDate,
            $amount,
            $payImmediately,
            $cashAccountId,
            $paymentMethod,
            $referenceNumber,
            $creatorId
        ): GeneralBill {
            $prefix = sprintf('TGB/%s/%s', $unit->code->value, $bDate->format('Ym'));
            $seq = GeneralBill::withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('bill_number', 'like', "{$prefix}%")
                ->count() + 1;
            $billNumber = sprintf('%s/%04d', $prefix, $seq);

            $bill = GeneralBill::create([
                'unit_id' => $unit->id,
                'coa_account_id' => $coaAccountId ?: $this->accountingService->coaByCode('4203')->id,
                'bill_number' => $billNumber,
                'payer_name' => $payerName,
                'payer_phone' => $payerPhone,
                'payer_type' => $payerType,
                'category_name' => $categoryName,
                'title' => $title,
                'description' => $description,
                'bill_date' => $bDate->toDateString(),
                'due_date' => $dDate->toDateString(),
                'amount' => $amount,
                'paid_amount' => 0,
                'status' => GeneralBillStatus::UNPAID,
                'created_by' => $creatorId,
            ]);

            $this->accountingService->postGeneralBillAccrual($bill);

            if ($payImmediately && $cashAccountId) {
                $this->payAction->execute(
                    generalBillId: $bill->id,
                    cashAccountId: $cashAccountId,
                    amount: $amount,
                    paymentMethod: $paymentMethod ?? PaymentMethod::CASH,
                    paymentDate: $bDate,
                    referenceNumber: $referenceNumber,
                    notes: 'Pelunasan langsung saat input tagihan bebas',
                    createdByUserId: $creatorId
                );
            }

            return $bill->fresh(['payments', 'unit']);
        });
    }
}
