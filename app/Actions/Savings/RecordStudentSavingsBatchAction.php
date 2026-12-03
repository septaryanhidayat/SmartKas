<?php

declare(strict_types=1);

namespace App\Actions\Savings;

use App\Enums\LedgerType;
use App\Enums\SavingsTransactionType;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\Student;
use App\Models\StudentSavingsTransaction;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordStudentSavingsBatchAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    /**
     * Execute bulk deposit & withdrawal transactions from Excel-like grid.
     *
     * @param  array<array{student_id: int, deposit?: int, withdrawal?: int, notes?: ?string}>  $rows
     * @return Collection<int, StudentSavingsTransaction>
     */
    public function execute(
        int $cashAccountId,
        Carbon $transactionDate,
        array $rows,
        ?int $createdByUserId = null
    ): Collection {
        $normalized = [];
        foreach ($rows as $row) {
            $studentId = (int) ($row['student_id'] ?? 0);
            $deposit = max(0, (int) ($row['deposit'] ?? 0));
            $withdrawal = max(0, (int) ($row['withdrawal'] ?? 0));
            $notes = isset($row['notes']) ? trim((string) $row['notes']) : null;

            if ($studentId <= 0 || ($deposit === 0 && $withdrawal === 0)) {
                continue;
            }

            if ($deposit > 0 && $withdrawal > 0) {
                throw new InvalidArgumentException('Satu siswa tidak boleh mengisi Setoran dan Penarikan sekaligus pada baris yang sama.');
            }

            $normalized[] = [
                'student_id' => $studentId,
                'type' => $deposit > 0 ? SavingsTransactionType::DEPOSIT : SavingsTransactionType::WITHDRAWAL,
                'amount' => $deposit > 0 ? $deposit : $withdrawal,
                'notes' => $notes,
            ];
        }

        if (empty($normalized)) {
            throw new InvalidArgumentException('Belum ada nominal Setoran atau Penarikan yang diisi.');
        }

        $creatorId = $createdByUserId ?? auth()->id() ?? 1;
        $created = collect();

        DB::transaction(function () use ($cashAccountId, $transactionDate, $normalized, $creatorId, &$created): void {
            $cashAccount = CashAccount::withoutGlobalScope('unit_scope')
                ->where('id', $cashAccountId)
                ->lockForUpdate()
                ->firstOrFail();

            $checkedUnits = [];

            foreach ($normalized as $entry) {
                $student = Student::withoutGlobalScope('unit_scope')
                    ->with('unit')
                    ->where('id', $entry['student_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! isset($checkedUnits[$student->unit_id])) {
                    $this->closingPeriodService->ensurePeriodIsOpen($student->unit_id, $transactionDate);
                    $checkedUnits[$student->unit_id] = true;
                }

                $type = $entry['type'];
                $amount = $entry['amount'];
                $stuBalBefore = (int) $student->savings_balance;

                if ($type === SavingsTransactionType::WITHDRAWAL) {
                    if ($stuBalBefore < $amount) {
                        throw new DomainException(
                            "Saldo tabungan {$student->name} tidak mencukupi (Tersedia: ".
                            format_rupiah($stuBalBefore).', Penarikan: '.format_rupiah($amount).').'
                        );
                    }
                    if ((int) $cashAccount->current_balance < $amount) {
                        throw new DomainException(
                            "Saldo akun kas [{$cashAccount->name}] tidak mencukupi untuk penarikan tabungan {$student->name}."
                        );
                    }
                    $stuBalAfter = $stuBalBefore - $amount;
                } else {
                    $stuBalAfter = $stuBalBefore + $amount;
                }

                $prefix = sprintf('TAB/%s/%s', $student->unit->code->value, $transactionDate->format('Ym'));
                $seq = StudentSavingsTransaction::withoutGlobalScope('unit_scope')
                    ->withTrashed()
                    ->where('reference_number', 'like', "{$prefix}%")
                    ->count() + 1;
                $refNo = sprintf('%s/%04d', $prefix, $seq);

                $tx = StudentSavingsTransaction::create([
                    'unit_id' => $student->unit_id,
                    'student_id' => $student->id,
                    'cash_account_id' => $cashAccount->id,
                    'reference_number' => $refNo,
                    'transaction_date' => $transactionDate,
                    'type' => $type,
                    'amount' => $amount,
                    'balance_before' => $stuBalBefore,
                    'balance_after' => $stuBalAfter,
                    'depositor_name' => $student->name,
                    'notes' => $entry['notes'] ?: ($type === SavingsTransactionType::DEPOSIT ? 'Setoran tabungan siswa' : 'Penarikan tabungan siswa'),
                    'created_by' => $creatorId,
                ]);

                $student->update(['savings_balance' => $stuBalAfter]);

                $cashBefore = (int) $cashAccount->current_balance;
                $cashAfter = $type === SavingsTransactionType::DEPOSIT ? ($cashBefore + $amount) : ($cashBefore - $amount);
                $cashAccount->update(['current_balance' => $cashAfter]);

                CashLedger::create([
                    'unit_id' => $student->unit_id,
                    'cash_account_id' => $cashAccount->id,
                    'transaction_date' => $transactionDate,
                    'type' => $type === SavingsTransactionType::DEPOSIT ? LedgerType::IN : LedgerType::OUT,
                    'amount' => $amount,
                    'balance_before' => $cashBefore,
                    'balance_after' => $cashAfter,
                    'reference_type' => StudentSavingsTransaction::class,
                    'reference_id' => $tx->id,
                    'description' => "{$type->label()} {$refNo} - {$student->name} ({$student->nis})",
                    'created_by' => $creatorId,
                ]);

                $this->accountingService->postSavingsTransaction($tx, skipClosingCheck: true);
                $created->push($tx);
            }
        });

        return $created;
    }
}
