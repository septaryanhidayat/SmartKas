<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\CashAccountType;
use App\Enums\LedgerType;
use App\Enums\SavingsTransactionType;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\Student;
use App\Models\StudentSavingsTransaction;
use App\Models\User;
use App\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PDO;

class ImportLegacySavingsCommand extends Command
{
    protected $signature = 'smartkas:import-legacy-savings
                            {--source-db=pesonaas_db_arsi : Source MySQL database containing spa_savings}';

    protected $description = 'Import legacy student savings transactions (spa_savings) into SmartKas cleanly and idempotently';

    public function handle(AccountingService $accountingService): int
    {
        $sourceDb = (string) $this->option('source-db');
        $host = config('database.connections.mysql.host', '127.0.0.1');
        $port = config('database.connections.mysql.port', '3306');
        $user = config('database.connections.mysql.username', 'root');
        $pass = config('database.connections.mysql.password', '');

        try {
            $pdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$sourceDb};charset=utf8mb4",
                $user,
                $pass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
        } catch (\Throwable $e) {
            $this->error("Gagal terhubung ke database [{$sourceDb}]: {$e->getMessage()}");

            return self::FAILURE;
        }

        $rows = $pdo->query('
            SELECT s.*, st.student_number, p.payment_method, p.payment_channel
            FROM spa_savings s
            JOIN spa_students st ON st.student_id = s.student_id
            LEFT JOIN spa_payments p ON p.payment_id = s.payment_id
            ORDER BY s.created_at ASC, s.saving_id ASC
        ')->fetchAll();

        $studentsByNis = Student::withoutGlobalScope('unit_scope')->withTrashed()->get()->keyBy('nis');
        $bankBsi = CashAccount::withoutGlobalScope('unit_scope')->where('type', CashAccountType::BANK)->first();
        $unitCashMap = CashAccount::withoutGlobalScope('unit_scope')
            ->where('type', CashAccountType::CASH)
            ->whereNotNull('unit_id')
            ->get()
            ->keyBy('unit_id');
        $defaultCash = CashAccount::withoutGlobalScope('unit_scope')->where('type', CashAccountType::CASH)->first();
        $defaultUserId = User::where('email', 'anis@sitrobbani.sch.id')->value('id')
            ?? User::where('email', 'sughesti@sitrobbani.sch.id')->value('id')
            ?? 1;

        $imported = 0;
        $skipped = 0;
        $totalAmount = 0;

        DB::transaction(function () use (
            $rows,
            $studentsByNis,
            $bankBsi,
            $unitCashMap,
            $defaultCash,
            $defaultUserId,
            $accountingService,
            &$imported,
            &$skipped,
            &$totalAmount
        ): void {
            foreach ($rows as $row) {
                $nis = trim((string) ($row['student_number'] ?? ''));
                $student = $studentsByNis->get($nis);
                if (! $student) {
                    $skipped++;

                    continue;
                }

                $refNo = trim((string) ($row['reference'] ?? ''));
                if ($refNo === '') {
                    $refNo = sprintf('TAB/LEG/%06d', (int) $row['saving_id']);
                }

                if (StudentSavingsTransaction::withoutGlobalScope('unit_scope')->withTrashed()->where('reference_number', $refNo)->exists()) {
                    $skipped++;

                    continue;
                }

                $amount = (int) round((float) ($row['amount_total'] ?? 0));
                if ($amount <= 0) {
                    $skipped++;

                    continue;
                }

                $isBank = strtoupper((string) ($row['payment_method'] ?? 'TN')) !== 'TN';
                $cashAccount = $isBank && $bankBsi
                    ? $bankBsi
                    : ($unitCashMap->get($student->unit_id) ?? $defaultCash);

                $lockedStudent = Student::withoutGlobalScope('unit_scope')->withTrashed()->where('id', $student->id)->lockForUpdate()->firstOrFail();
                $lockedCash = $cashAccount
                    ? CashAccount::withoutGlobalScope('unit_scope')->where('id', $cashAccount->id)->lockForUpdate()->firstOrFail()
                    : null;

                $isWithdrawal = strtoupper((string) ($row['category'] ?? 'CR')) === 'DB';
                $type = $isWithdrawal ? SavingsTransactionType::WITHDRAWAL : SavingsTransactionType::DEPOSIT;
                $stuBefore = (int) $lockedStudent->savings_balance;
                $stuAfter = $isWithdrawal ? ($stuBefore - $amount) : ($stuBefore + $amount);
                $txDate = Carbon::parse($row['created_at'] ?: now());

                $tx = StudentSavingsTransaction::create([
                    'unit_id' => $lockedStudent->unit_id,
                    'student_id' => $lockedStudent->id,
                    'cash_account_id' => $lockedCash?->id,
                    'reference_number' => $refNo,
                    'transaction_date' => $txDate,
                    'type' => $type,
                    'amount' => $amount,
                    'balance_before' => $stuBefore,
                    'balance_after' => $stuAfter,
                    'depositor_name' => trim((string) ($row['depositor'] ?? $lockedStudent->name)),
                    'notes' => mb_strimwidth(trim((string) ($row['note'] ?? $row['description'] ?? 'Migrasi Tabungan Lama')), 0, 255, '...', 'UTF-8'),
                    'created_by' => $defaultUserId,
                ]);

                $lockedStudent->update(['savings_balance' => $stuAfter]);

                if ($lockedCash) {
                    $cashBefore = (int) $lockedCash->current_balance;
                    $cashAfter = $isWithdrawal ? ($cashBefore - $amount) : ($cashBefore + $amount);
                    $lockedCash->update(['current_balance' => $cashAfter]);

                    CashLedger::create([
                        'unit_id' => $lockedStudent->unit_id,
                        'cash_account_id' => $lockedCash->id,
                        'transaction_date' => $txDate,
                        'type' => $isWithdrawal ? LedgerType::OUT : LedgerType::IN,
                        'amount' => $amount,
                        'balance_before' => $cashBefore,
                        'balance_after' => $cashAfter,
                        'reference_type' => StudentSavingsTransaction::class,
                        'reference_id' => $tx->id,
                        'description' => "Migrasi {$type->label()} {$refNo} - {$lockedStudent->name}",
                        'created_by' => $defaultUserId,
                    ]);
                }

                $accountingService->postSavingsTransaction($tx, skipClosingCheck: true);
                $imported++;
                $totalAmount += $isWithdrawal ? -$amount : $amount;
            }
        });

        $this->info("Migrasi tabungan selesai: {$imported} transaksi diimpor (Rp ".number_format($totalAmount, 0, ',', '.')."), {$skipped} dilewati.");

        return self::SUCCESS;
    }
}
