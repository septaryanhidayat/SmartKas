<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Enums\CashTransactionType;
use App\Enums\LedgerType;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\CashTransaction;
use App\Models\Unit;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordCashTransactionAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    public function execute(
        int $unitId,
        int $cashAccountId,
        int $coaAccountId,
        CashTransactionType $type,
        int $amount,
        string $title,
        ?string $counterparty = null,
        ?string $description = null,
        ?string $referenceNumber = null,
        ?Carbon $transactionDate = null,
        ?int $createdByUserId = null
    ): CashTransaction {
        if ($amount <= 0) {
            throw new InvalidArgumentException('Nominal transaksi harus lebih dari Rp 0.');
        }

        $unit = Unit::findOrFail($unitId);
        $date = $transactionDate ?? Carbon::now();
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;

        $this->closingPeriodService->ensurePeriodIsOpen($unit->id, $date);

        return DB::transaction(function () use (
            $unit,
            $cashAccountId,
            $coaAccountId,
            $type,
            $amount,
            $title,
            $counterparty,
            $description,
            $referenceNumber,
            $date,
            $creatorId
        ): CashTransaction {
            $cashAccount = CashAccount::withoutGlobalScope('unit_scope')
                ->where('id', $cashAccountId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($type === CashTransactionType::EXPENSE && (int) $cashAccount->current_balance < $amount) {
                throw new DomainException("Saldo akun [{$cashAccount->name}] tidak mencukupi.");
            }

            $prefix = sprintf('%s/%s/%s', $type === CashTransactionType::INCOME ? 'KMU' : 'KKU', $unit->code->value, $date->format('Ym'));
            $seq = CashTransaction::withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('transaction_number', 'like', "{$prefix}%")
                ->count() + 1;
            $txNumber = sprintf('%s/%04d', $prefix, $seq);

            $tx = CashTransaction::create([
                'unit_id' => $unit->id,
                'cash_account_id' => $cashAccount->id,
                'coa_account_id' => $coaAccountId,
                'transaction_number' => $txNumber,
                'transaction_date' => $date,
                'type' => $type,
                'amount' => $amount,
                'counterparty' => $counterparty,
                'title' => $title,
                'description' => $description,
                'reference_number' => $referenceNumber,
                'status' => 'posted',
                'created_by' => $creatorId,
            ]);

            $balBefore = (int) $cashAccount->current_balance;
            $balAfter = $type === CashTransactionType::INCOME ? ($balBefore + $amount) : ($balBefore - $amount);
            $cashAccount->update(['current_balance' => $balAfter]);

            CashLedger::create([
                'unit_id' => $unit->id,
                'cash_account_id' => $cashAccount->id,
                'transaction_date' => $date,
                'type' => $type === CashTransactionType::INCOME ? LedgerType::IN : LedgerType::OUT,
                'amount' => $amount,
                'balance_before' => $balBefore,
                'balance_after' => $balAfter,
                'reference_type' => CashTransaction::class,
                'reference_id' => $tx->id,
                'description' => "{$type->label()} [{$txNumber}]: {$title}".($counterparty ? " ({$counterparty})" : ''),
                'created_by' => $creatorId,
            ]);

            $this->accountingService->postCashTransaction($tx);

            return $tx;
        });
    }
}
