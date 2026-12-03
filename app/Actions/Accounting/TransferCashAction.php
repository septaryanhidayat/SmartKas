<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Enums\CashTransferType;
use App\Enums\LedgerType;
use App\Enums\UnitCode;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\CashTransfer;
use App\Models\Unit;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class TransferCashAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    public function execute(
        int $fromCashAccountId,
        int $toCashAccountId,
        int $amount,
        CashTransferType $transferType = CashTransferType::INTERNAL_TRANSFER,
        ?Carbon $transferDate = null,
        ?string $referenceNumber = null,
        ?string $notes = null,
        ?int $createdByUserId = null
    ): CashTransfer {
        if ($fromCashAccountId === $toCashAccountId) {
            throw new InvalidArgumentException('Rekening sumber dan rekening tujuan transfer tidak boleh sama.');
        }
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal transfer harus lebih besar dari Rp 0.');
        }

        $date = $transferDate ?? Carbon::now();
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;
        $yayasanId = Unit::where('code', UnitCode::YAYASAN)->value('id');

        return DB::transaction(function () use (
            $fromCashAccountId,
            $toCashAccountId,
            $amount,
            $transferType,
            $date,
            $referenceNumber,
            $notes,
            $creatorId,
            $yayasanId
        ): CashTransfer {
            $orderedIds = [$fromCashAccountId, $toCashAccountId];
            sort($orderedIds);

            $locked = CashAccount::withoutGlobalScope('unit_scope')
                ->whereIn('id', $orderedIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $fromAcc = $locked->get($fromCashAccountId);
            $toAcc = $locked->get($toCashAccountId);

            if (! $fromAcc || ! $toAcc) {
                throw new DomainException('Akun kas/bank sumber atau tujuan tidak ditemukan.');
            }

            $fromUnitId = $fromAcc->unit_id ?? $yayasanId;
            $toUnitId = $toAcc->unit_id ?? $yayasanId;

            $this->closingPeriodService->ensurePeriodIsOpen($fromUnitId, $date);
            if ($toUnitId !== $fromUnitId) {
                $this->closingPeriodService->ensurePeriodIsOpen($toUnitId, $date);
            }

            if ((int) $fromAcc->current_balance < $amount) {
                throw new DomainException(
                    "Saldo akun [{$fromAcc->name}] tidak mencukupi (Tersedia: ".format_rupiah($fromAcc->current_balance).').'
                );
            }

            $prefix = 'TRF/'.$date->format('Ym');
            $seq = CashTransfer::withTrashed()->where('transfer_number', 'like', "{$prefix}%")->count() + 1;
            $transferNo = sprintf('%s/%04d', $prefix, $seq);

            $transfer = CashTransfer::create([
                'transfer_number' => $transferNo,
                'from_unit_id' => $fromUnitId,
                'to_unit_id' => $toUnitId,
                'from_cash_account_id' => $fromAcc->id,
                'to_cash_account_id' => $toAcc->id,
                'transfer_date' => $date,
                'amount' => $amount,
                'transfer_type' => $transferType,
                'reference_number' => $referenceNumber,
                'notes' => $notes,
                'created_by' => $creatorId,
            ]);

            $fromBefore = (int) $fromAcc->current_balance;
            $fromAfter = $fromBefore - $amount;
            $fromAcc->update(['current_balance' => $fromAfter]);

            $toBefore = (int) $toAcc->current_balance;
            $toAfter = $toBefore + $amount;
            $toAcc->update(['current_balance' => $toAfter]);

            CashLedger::create([
                'unit_id' => $fromUnitId,
                'cash_account_id' => $fromAcc->id,
                'transaction_date' => $date,
                'type' => LedgerType::OUT,
                'amount' => $amount,
                'balance_before' => $fromBefore,
                'balance_after' => $fromAfter,
                'reference_type' => CashTransfer::class,
                'reference_id' => $transfer->id,
                'description' => "Mutasi Keluar [{$transferNo}] ke {$toAcc->name}".($notes ? " ({$notes})" : ''),
                'created_by' => $creatorId,
            ]);

            CashLedger::create([
                'unit_id' => $toUnitId,
                'cash_account_id' => $toAcc->id,
                'transaction_date' => $date,
                'type' => LedgerType::IN,
                'amount' => $amount,
                'balance_before' => $toBefore,
                'balance_after' => $toAfter,
                'reference_type' => CashTransfer::class,
                'reference_id' => $transfer->id,
                'description' => "Mutasi Masuk [{$transferNo}] dari {$fromAcc->name}".($notes ? " ({$notes})" : ''),
                'created_by' => $creatorId,
            ]);

            $this->accountingService->postCashTransfer($transfer);

            return $transfer;
        });
    }
}
