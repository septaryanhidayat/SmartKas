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
                            {--source-db=pesonaas_db_arsi : Source MySQL database containing spa_savings}
                            {--source-file= : Optional path to phpMyAdmin SQL dump file (e.g. database/pesonaas_db_arsi.sql)}';

    protected $description = 'Import legacy student savings transactions (spa_savings) into SmartKas cleanly and idempotently';

    public function handle(AccountingService $accountingService): int
    {
        $sourceDb = (string) $this->option('source-db');
        $sourceFileOpt = trim((string) ($this->option('source-file') ?? ''));

        $rows = null;

        if ($sourceFileOpt !== '') {
            $resolvedPath = $this->resolveSqlFilePath($sourceFileOpt);
            if (! $resolvedPath) {
                $this->error("File SQL tidak ditemukan: {$sourceFileOpt}");

                return self::FAILURE;
            }
            $this->info("Membaca data tabungan dari file SQL: {$resolvedPath}");
            $rows = $this->extractRowsFromSqlDump($resolvedPath);
        } else {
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

                $rows = $pdo->query('
                    SELECT s.*, st.student_number, p.payment_method, p.payment_channel
                    FROM spa_savings s
                    JOIN spa_students st ON st.student_id = s.student_id
                    LEFT JOIN spa_payments p ON p.payment_id = s.payment_id
                    ORDER BY s.created_at ASC, s.saving_id ASC
                ')->fetchAll();
            } catch (\Throwable $e) {
                $fallbackFile = database_path('pesonaas_db_arsi.sql');
                if (is_file($fallbackFile)) {
                    $this->warn("Database [{$sourceDb}] tidak terhubung ({$e->getMessage()}), beralih ke file SQL lokal: {$fallbackFile}");
                    $rows = $this->extractRowsFromSqlDump($fallbackFile);
                } else {
                    $this->error("Gagal terhubung ke database [{$sourceDb}]: {$e->getMessage()}");
                    $this->line('Tips: Anda juga dapat mengimpor langsung dari dump SQL dengan opsi --source-file=database/pesonaas_db_arsi.sql');

                    return self::FAILURE;
                }
            }
        }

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

    protected function resolveSqlFilePath(string $path): ?string
    {
        $candidates = [
            $path,
            base_path($path),
            database_path(basename($path)),
        ];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Stream and extract joined spa_savings rows directly from a phpMyAdmin/mysqldump .sql file.
     *
     * @return array<int, array<string, mixed>>
     */
    public function extractRowsFromSqlDump(string $filePath): array
    {
        $fh = fopen($filePath, 'rb');
        if (! $fh) {
            return [];
        }

        $studentsById = [];
        $paymentsById = [];
        $rawSavings = [];

        $currentTable = null;
        $currentColumns = [];
        $buffer = '';
        $inString = false;
        $escaped = false;

        try {
            while (($line = fgets($fh)) !== false) {
                if ($currentTable === null) {
                    if (preg_match('/^INSERT\s+INTO\s+`(spa_savings|spa_students|spa_payments)`\s*\(([^)]+)\)\s*VALUES\s*(.*)$/is', $line, $m)) {
                        $currentTable = strtolower($m[1]);
                        $currentColumns = array_map(
                            fn (string $col) => trim($col, " \t\n\r`"),
                            explode(',', $m[2])
                        );
                        $buffer = '';
                        $inString = false;
                        $escaped = false;
                        $chunk = $m[3];
                    } else {
                        continue;
                    }
                } else {
                    $chunk = $line;
                }

                $buffer .= $chunk;
                $statementEnded = $this->scanChunkForStatementEnd($chunk, $inString, $escaped);

                if ($statementEnded) {
                    foreach ($this->parseSqlTuples($buffer, $currentColumns) as $row) {
                        if ($currentTable === 'spa_students') {
                            $sid = (int) ($row['student_id'] ?? 0);
                            if ($sid > 0) {
                                $studentsById[$sid] = (string) ($row['student_number'] ?? '');
                            }
                        } elseif ($currentTable === 'spa_payments') {
                            $pid = (int) ($row['payment_id'] ?? 0);
                            if ($pid > 0) {
                                $paymentsById[$pid] = [
                                    'payment_method' => $row['payment_method'] ?? 'TN',
                                    'payment_channel' => $row['payment_channel'] ?? null,
                                ];
                            }
                        } elseif ($currentTable === 'spa_savings') {
                            $rawSavings[] = $row;
                        }
                    }

                    $currentTable = null;
                    $currentColumns = [];
                    $buffer = '';
                    $inString = false;
                    $escaped = false;
                }
            }
        } finally {
            fclose($fh);
        }

        usort($rawSavings, function (array $a, array $b): int {
            $cmp = strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));

            return $cmp !== 0 ? $cmp : ((int) ($a['saving_id'] ?? 0) <=> (int) ($b['saving_id'] ?? 0));
        });

        $joined = [];
        foreach ($rawSavings as $row) {
            $sid = (int) ($row['student_id'] ?? 0);
            if (! isset($studentsById[$sid])) {
                continue;
            }
            $pid = (int) ($row['payment_id'] ?? 0);
            $pay = $paymentsById[$pid] ?? ['payment_method' => 'TN', 'payment_channel' => null];

            $row['student_number'] = $studentsById[$sid];
            $row['payment_method'] = $pay['payment_method'];
            $row['payment_channel'] = $pay['payment_channel'];
            $joined[] = $row;
        }

        return $joined;
    }

    protected function scanChunkForStatementEnd(string $chunk, bool &$inString, bool &$escaped): bool
    {
        $len = strlen($chunk);
        for ($i = 0; $i < $len; $i++) {
            $ch = $chunk[$i];
            if ($escaped) {
                $escaped = false;

                continue;
            }
            if ($inString) {
                if ($ch === '\\') {
                    $escaped = true;
                } elseif ($ch === "'") {
                    $inString = false;
                }

                continue;
            }

            if ($ch === "'") {
                $inString = true;
            } elseif ($ch === ';') {
                return true;
            }
        }

        return false;
    }

    /**
     * Parse SQL multi-tuple VALUES string into associative row arrays.
     *
     * @param  array<int, string>  $columns
     * @return \Generator<int, array<string, ?string>>
     */
    protected function parseSqlTuples(string $valuesSql, array $columns): \Generator
    {
        $len = strlen($valuesSql);
        $i = 0;

        while ($i < $len) {
            while ($i < $len && $valuesSql[$i] !== '(') {
                if ($valuesSql[$i] === ';') {
                    return;
                }
                $i++;
            }
            if ($i >= $len) {
                break;
            }

            $i++; // skip '('
            $values = [];

            while ($i < $len) {
                while ($i < $len && ($valuesSql[$i] === ' ' || $valuesSql[$i] === "\t" || $valuesSql[$i] === "\r" || $valuesSql[$i] === "\n")) {
                    $i++;
                }
                if ($i >= $len) {
                    break;
                }

                if ($valuesSql[$i] === "'") {
                    $i++; // skip opening quote
                    $str = '';
                    $esc = false;
                    while ($i < $len) {
                        $c = $valuesSql[$i];
                        $i++;
                        if ($esc) {
                            $str .= match ($c) {
                                'n' => "\n",
                                'r' => "\r",
                                't' => "\t",
                                '0' => "\0",
                                'Z' => "\x1A",
                                default => $c,
                            };
                            $esc = false;

                            continue;
                        }
                        if ($c === '\\') {
                            $esc = true;

                            continue;
                        }
                        if ($c === "'") {
                            break;
                        }
                        $str .= $c;
                    }
                    $values[] = mb_check_encoding($str, 'UTF-8') ? $str : mb_convert_encoding($str, 'UTF-8', 'ISO-8859-1');

                    while ($i < $len && $valuesSql[$i] !== ',' && $valuesSql[$i] !== ')') {
                        $i++;
                    }
                } else {
                    $raw = '';
                    while ($i < $len && $valuesSql[$i] !== ',' && $valuesSql[$i] !== ')') {
                        $raw .= $valuesSql[$i];
                        $i++;
                    }
                    $trimmed = trim($raw);
                    $values[] = strcasecmp($trimmed, 'NULL') === 0 ? null : $trimmed;
                }

                if ($i < $len && $valuesSql[$i] === ',') {
                    $i++;

                    continue;
                }
                if ($i < $len && $valuesSql[$i] === ')') {
                    $i++;
                    break;
                }
            }

            if (count($values) === count($columns)) {
                yield array_combine($columns, $values);
            }
        }
    }
}
