<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashAccountType;
use App\Enums\CashTransactionType;
use App\Enums\CoaType;
use App\Enums\ExpenseStatus;
use App\Enums\GeneralBillStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LedgerType;
use App\Enums\NormalBalance;
use App\Enums\PaymentStatus;
use App\Enums\UnitCode;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\CashTransaction;
use App\Models\CashTransfer;
use App\Models\CoaAccount;
use App\Models\ExpenseRequest;
use App\Models\GeneralBill;
use App\Models\Invoice;
use App\Models\JournalEntryLine;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AccountingReportService
{
    public function __construct(
        protected AccountingInitializerService $initializer
    ) {}

    /**
     * Buku Besar (General Ledger) for a specific COA account.
     *
     * @return array{
     *     account: ?CoaAccount,
     *     opening_balance: int,
     *     total_debit: int,
     *     total_credit: int,
     *     closing_balance: int,
     *     lines: Collection
     * }
     */
    public function getGeneralLedger(
        ?int $coaAccountId,
        ?int $unitId,
        Carbon $startDate,
        Carbon $endDate,
        ?int $cashAccountId = null
    ): array {
        $this->initializer->ensureCoaAccounts();

        $account = $coaAccountId
            ? CoaAccount::find($coaAccountId)
            : CoaAccount::where('code', '1101')->first();

        if (! $account) {
            return [
                'account' => null,
                'opening_balance' => 0,
                'total_debit' => 0,
                'total_credit' => 0,
                'closing_balance' => 0,
                'lines' => collect(),
            ];
        }

        $isDebitNormal = $account->normal_balance === NormalBalance::DEBIT;

        $priorRow = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.coa_account_id', $account->id)
            ->where('e.status', 'posted')
            ->whereNull('e.deleted_at')
            ->where('e.entry_date', '<', $startDate->toDateString())
            ->when($unitId, fn ($q) => $q->where('l.unit_id', $unitId))
            ->when($cashAccountId, fn ($q) => $q->where('l.cash_account_id', $cashAccountId))
            ->selectRaw('COALESCE(SUM(l.debit), 0) as sum_debit, COALESCE(SUM(l.credit), 0) as sum_credit')
            ->first();

        $priorDebit = (int) ($priorRow->sum_debit ?? 0);
        $priorCredit = (int) ($priorRow->sum_credit ?? 0);
        $openingBalance = $isDebitNormal ? ($priorDebit - $priorCredit) : ($priorCredit - $priorDebit);

        $lines = JournalEntryLine::query()
            ->with(['journalEntry', 'unit', 'cashAccount'])
            ->where('coa_account_id', $account->id)
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                $q->withoutGlobalScope('unit_scope')
                    ->where('status', 'posted')
                    ->whereBetween('entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()]);
            })
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($cashAccountId, fn ($q) => $q->where('cash_account_id', $cashAccountId))
            ->get()
            ->sortBy(fn (JournalEntryLine $line) => sprintf('%s-%010d', $line->journalEntry->entry_date->toDateString(), $line->id))
            ->values();

        $running = $openingBalance;
        $totalDebit = 0;
        $totalCredit = 0;

        $lines = $lines->map(function (JournalEntryLine $line) use (&$running, &$totalDebit, &$totalCredit, $isDebitNormal) {
            $d = (int) $line->debit;
            $c = (int) $line->credit;
            $totalDebit += $d;
            $totalCredit += $c;
            $running += $isDebitNormal ? ($d - $c) : ($c - $d);
            $line->running_balance = $running;

            return $line;
        });

        return [
            'account' => $account,
            'opening_balance' => $openingBalance,
            'total_debit' => $totalDebit,
            'total_credit' => $totalCredit,
            'closing_balance' => $running,
            'lines' => $lines,
        ];
    }

    /**
     * Neraca Saldo (Trial Balance).
     */
    public function getTrialBalance(?int $unitId, Carbon $startDate, Carbon $endDate): array
    {
        $this->initializer->ensureCoaAccounts();

        $accounts = CoaAccount::where('is_active', true)->orderBy('code')->get();

        $priorSums = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')
            ->whereNull('e.deleted_at')
            ->where('e.entry_date', '<', $startDate->toDateString())
            ->when($unitId, fn ($q) => $q->where('l.unit_id', $unitId))
            ->groupBy('l.coa_account_id')
            ->selectRaw('l.coa_account_id, COALESCE(SUM(l.debit), 0) as sum_debit, COALESCE(SUM(l.credit), 0) as sum_credit')
            ->get()
            ->keyBy('coa_account_id');

        $periodSums = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')
            ->whereNull('e.deleted_at')
            ->whereBetween('e.entry_date', [$startDate->toDateString(), $endDate->copy()->endOfDay()->toDateTimeString()])
            ->when($unitId, fn ($q) => $q->where('l.unit_id', $unitId))
            ->groupBy('l.coa_account_id')
            ->selectRaw('l.coa_account_id, COALESCE(SUM(l.debit), 0) as sum_debit, COALESCE(SUM(l.credit), 0) as sum_credit')
            ->get()
            ->keyBy('coa_account_id');

        $rows = collect();
        $totals = [
            'opening_debit' => 0,
            'opening_credit' => 0,
            'period_debit' => 0,
            'period_credit' => 0,
            'ending_debit' => 0,
            'ending_credit' => 0,
        ];

        foreach ($accounts as $acc) {
            $prior = $priorSums->get($acc->id);
            $period = $periodSums->get($acc->id);

            $pNet = (int) ($prior->sum_debit ?? 0) - (int) ($prior->sum_credit ?? 0);
            $openDebit = $pNet > 0 ? $pNet : 0;
            $openCredit = $pNet < 0 ? abs($pNet) : 0;

            $mDebit = (int) ($period->sum_debit ?? 0);
            $mCredit = (int) ($period->sum_credit ?? 0);

            $endNet = $pNet + ($mDebit - $mCredit);
            $endDebit = $endNet > 0 ? $endNet : 0;
            $endCredit = $endNet < 0 ? abs($endNet) : 0;

            if ($openDebit === 0 && $openCredit === 0 && $mDebit === 0 && $mCredit === 0) {
                continue;
            }

            $totals['opening_debit'] += $openDebit;
            $totals['opening_credit'] += $openCredit;
            $totals['period_debit'] += $mDebit;
            $totals['period_credit'] += $mCredit;
            $totals['ending_debit'] += $endDebit;
            $totals['ending_credit'] += $endCredit;

            $rows->push((object) [
                'account' => $acc,
                'opening_debit' => $openDebit,
                'opening_credit' => $openCredit,
                'period_debit' => $mDebit,
                'period_credit' => $mCredit,
                'ending_debit' => $endDebit,
                'ending_credit' => $endCredit,
            ]);
        }

        return [
            'rows' => $rows,
            'totals' => $totals,
        ];
    }

    /**
     * Neraca (Balance Sheet) per Unit or Consolidated as of date.
     */
    public function getBalanceSheet(?int $unitId, Carbon $asOfDate): array
    {
        $this->initializer->ensureCoaAccounts();

        $accounts = CoaAccount::where('is_active', true)->orderBy('code')->get();

        $sums = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.status', 'posted')
            ->whereNull('e.deleted_at')
            ->where('e.entry_date', '<=', $asOfDate->copy()->endOfDay()->toDateTimeString())
            ->when($unitId, fn ($q) => $q->where('l.unit_id', $unitId))
            ->groupBy('l.coa_account_id')
            ->selectRaw('l.coa_account_id, COALESCE(SUM(l.debit), 0) as sum_debit, COALESCE(SUM(l.credit), 0) as sum_credit')
            ->get()
            ->keyBy('coa_account_id');

        $assets = collect();
        $liabilities = collect();
        $netAssets = collect();
        $totalRevenue = 0;
        $totalExpense = 0;

        foreach ($accounts as $acc) {
            $row = $sums->get($acc->id);
            $d = (int) ($row->sum_debit ?? 0);
            $c = (int) ($row->sum_credit ?? 0);

            if ($acc->type === CoaType::REVENUE) {
                $totalRevenue += ($c - $d);

                continue;
            }

            if ($acc->type === CoaType::EXPENSE) {
                $totalExpense += ($d - $c);

                continue;
            }

            $balance = $acc->normal_balance === NormalBalance::DEBIT ? ($d - $c) : ($c - $d);
            if ($acc->code === '1209') {
                // Contra asset (accumulated depreciation) reduces asset total
                $balance = -($c - $d);
            }

            if ($balance === 0 && ! in_array($acc->code, ['1101', '1102', '1103', '1110', '2101', '3101'], true)) {
                continue;
            }

            $item = (object) [
                'account' => $acc,
                'balance' => $balance,
            ];

            match ($acc->type) {
                CoaType::ASSET => $assets->push($item),
                CoaType::LIABILITY => $liabilities->push($item),
                CoaType::NET_ASSET => $netAssets->push($item),
                default => null,
            };
        }

        $currentSurplusDeficit = $totalRevenue - $totalExpense;
        $totalAssets = (int) $assets->sum('balance');
        $totalLiabilities = (int) $liabilities->sum('balance');
        $totalNetAssets = (int) $netAssets->sum('balance') + $currentSurplusDeficit;
        $totalLiabilitiesAndNetAssets = $totalLiabilities + $totalNetAssets;

        return [
            'as_of_date' => $asOfDate,
            'unit' => $unitId ? Unit::find($unitId) : null,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'net_assets' => $netAssets,
            'current_surplus_deficit' => $currentSurplusDeficit,
            'total_revenue' => $totalRevenue,
            'total_expense' => $totalExpense,
            'total_assets' => $totalAssets,
            'total_liabilities' => $totalLiabilities,
            'total_net_assets' => $totalNetAssets,
            'total_liabilities_and_net_assets' => $totalLiabilitiesAndNetAssets,
            'difference' => $totalAssets - $totalLiabilitiesAndNetAssets,
            'is_balanced' => $totalAssets === $totalLiabilitiesAndNetAssets,
        ];
    }

    /**
     * Buku Pembantu Piutang & Aging Schedule (Student + General Bills).
     */
    public function getReceivablesLedger(
        ?int $unitId = null,
        ?int $academicYearId = null,
        ?int $feeCategoryId = null,
        ?string $search = null
    ): array {
        $today = Carbon::today();

        $unpaidInvoices = Invoice::withoutGlobalScope('unit_scope')
            ->with(['student.classroom', 'unit', 'academicYear', 'feeCategory', 'feeComponent'])
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($academicYearId, fn ($q) => $q->where('academic_year_id', $academicYearId))
            ->when($feeCategoryId, fn ($q) => $q->where(function ($sub) use ($feeCategoryId) {
                $sub->where('fee_category_id', $feeCategoryId)
                    ->orWhereHas('feeComponent', fn ($fc) => $fc->withoutGlobalScope('unit_scope')->where('fee_category_id', $feeCategoryId));
            }))
            ->when($search, fn ($q) => $q->where(function ($sub) use ($search) {
                $sub->where('invoice_number', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($sq) => $sq->withTrashed()->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
            }))
            ->get();

        $aging = [
            'not_due' => 0,
            'days_1_30' => 0,
            'days_31_90' => 0,
            'days_91_180' => 0,
            'days_181_365' => 0,
            'over_365' => 0,
            'total' => 0,
        ];

        $byStudent = [];
        foreach ($unpaidInvoices as $inv) {
            $rem = $inv->remaining_amount;
            if ($rem <= 0) {
                continue;
            }

            $aging['total'] += $rem;
            $daysOverdue = $inv->due_date ? (int) $inv->due_date->diffInDays($today, false) : 0;

            if ($daysOverdue <= 0) {
                $aging['not_due'] += $rem;
                $bucket = 'not_due';
            } elseif ($daysOverdue <= 30) {
                $aging['days_1_30'] += $rem;
                $bucket = 'days_1_30';
            } elseif ($daysOverdue <= 90) {
                $aging['days_31_90'] += $rem;
                $bucket = 'days_31_90';
            } elseif ($daysOverdue <= 180) {
                $aging['days_91_180'] += $rem;
                $bucket = 'days_91_180';
            } elseif ($daysOverdue <= 365) {
                $aging['days_181_365'] += $rem;
                $bucket = 'days_181_365';
            } else {
                $aging['over_365'] += $rem;
                $bucket = 'over_365';
            }

            $sid = $inv->student_id;
            if (! isset($byStudent[$sid])) {
                $byStudent[$sid] = [
                    'student' => $inv->student,
                    'unit' => $inv->unit,
                    'invoice_count' => 0,
                    'total_billed' => 0,
                    'total_paid' => 0,
                    'total_remaining' => 0,
                    'not_due' => 0,
                    'days_1_30' => 0,
                    'days_31_90' => 0,
                    'days_91_180' => 0,
                    'days_181_365' => 0,
                    'over_365' => 0,
                    'oldest_due_date' => $inv->due_date,
                ];
            }

            $byStudent[$sid]['invoice_count']++;
            $byStudent[$sid]['total_billed'] += (int) $inv->net_amount;
            $byStudent[$sid]['total_paid'] += (int) $inv->paid_amount;
            $byStudent[$sid]['total_remaining'] += $rem;
            $byStudent[$sid][$bucket] += $rem;
            if ($inv->due_date && (! $byStudent[$sid]['oldest_due_date'] || $inv->due_date->lt($byStudent[$sid]['oldest_due_date']))) {
                $byStudent[$sid]['oldest_due_date'] = $inv->due_date;
            }
        }

        $studentRows = collect($byStudent)
            ->map(fn (array $row) => (object) $row)
            ->sortByDesc('total_remaining')
            ->values();

        $generalBills = GeneralBill::withoutGlobalScope('unit_scope')
            ->with(['unit', 'coaAccount'])
            ->whereIn('status', [GeneralBillStatus::UNPAID, GeneralBillStatus::PARTIAL])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('bill_number', 'like', "%{$search}%")->orWhere('payer_name', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
            ->orderBy('due_date')
            ->get();

        $generalBillsTotal = (int) $generalBills->sum(fn (GeneralBill $b) => $b->remaining_amount);

        return [
            'aging' => $aging,
            'student_rows' => $studentRows,
            'general_bills' => $generalBills,
            'general_bills_total' => $generalBillsTotal,
            'grand_total_receivables' => $aging['total'] + $generalBillsTotal,
        ];
    }

    /**
     * Kas Kecil (Petty Cash) Summary & Mutations.
     */
    public function getPettyCashSummary(?int $unitId, Carbon $startDate, Carbon $endDate): array
    {
        $accounts = CashAccount::withoutGlobalScope('unit_scope')
            ->with('unit')
            ->where('type', CashAccountType::PETTY_CASH)
            ->where('is_active', true)
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('id')
            ->get();

        $accountIds = $accounts->pluck('id')->all();

        $mutations = empty($accountIds)
            ? collect()
            : CashLedger::withoutGlobalScope('unit_scope')
                ->with(['cashAccount', 'unit', 'creator'])
                ->whereIn('cash_account_id', $accountIds)
                ->whereBetween('transaction_date', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
                ->orderBy('transaction_date', 'desc')
                ->orderBy('id', 'desc')
                ->get();

        $totalIn = (int) $mutations->where('type', LedgerType::IN)->sum('amount');
        $totalOut = (int) $mutations->where('type', LedgerType::OUT)->sum('amount');

        $topups = CashTransfer::with(['fromCashAccount', 'toCashAccount', 'creator'])
            ->whereIn('to_cash_account_id', $accountIds ?: [0])
            ->whereBetween('transfer_date', [$startDate->copy()->startOfDay(), $endDate->copy()->endOfDay()])
            ->orderBy('transfer_date', 'desc')
            ->get();

        return [
            'accounts' => $accounts,
            'total_balance' => (int) $accounts->sum('current_balance'),
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'mutations' => $mutations,
            'topups' => $topups,
        ];
    }

    /**
     * Rekap Keuangan per Unit (termasuk Unit Yayasan Mandiri) + Konsolidasi Keseluruhan.
     */
    public function getUnitConsolidatedRecap(Carbon $startDate, Carbon $endDate): array
    {
        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $activeAy = AcademicYear::getActive();
        $today = Carbon::today()->endOfDay()->toDateTimeString();

        $startDt = $startDate->copy()->startOfDay();
        $endDt = $endDate->copy()->endOfDay();

        $rows = [];
        $grand = [
            'cash_balance' => 0,
            'student_income' => 0,
            'non_student_income' => 0,
            'total_income' => 0,
            'expense_disbursed' => 0,
            'non_student_expense' => 0,
            'total_expense' => 0,
            'surplus_deficit' => 0,
            'arrears_current_ay' => 0,
            'arrears_previous_ay' => 0,
            'total_arrears' => 0,
            'savings_balance' => 0,
            'general_receivables' => 0,
        ];

        foreach ($units as $unit) {
            $cashBal = (int) CashAccount::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->where('is_active', true)
                ->sum('current_balance');

            $studentIncome = (int) Payment::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->where('status', PaymentStatus::COMPLETED)
                ->whereBetween('payment_date', [$startDt, $endDt])
                ->sum('total_amount');

            $generalBillIncome = (int) DB::table('general_bill_payments')
                ->where('unit_id', $unit->id)
                ->where('status', 'completed')
                ->whereNull('deleted_at')
                ->whereBetween('payment_date', [$startDt, $endDt])
                ->sum('amount');

            $cashTxIncome = (int) CashTransaction::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->where('type', CashTransactionType::INCOME)
                ->where('status', 'posted')
                ->whereBetween('transaction_date', [$startDt, $endDt])
                ->sum('amount');

            $nonStudentIncome = $generalBillIncome + $cashTxIncome;
            $totalIncome = $studentIncome + $nonStudentIncome;

            $expenseDisbursed = (int) ExpenseRequest::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->where('status', ExpenseStatus::DISBURSED)
                ->whereBetween('disbursed_at', [$startDt, $endDt])
                ->sum('approved_amount');

            $cashTxExpense = (int) CashTransaction::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->where('type', CashTransactionType::EXPENSE)
                ->where('status', 'posted')
                ->whereBetween('transaction_date', [$startDt, $endDt])
                ->sum('amount');

            $totalExpense = $expenseDisbursed + $cashTxExpense;
            $surplusDeficit = $totalIncome - $totalExpense;

            $arrearsCurrent = (int) Invoice::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
                ->when($activeAy, fn ($q) => $q->where('academic_year_id', $activeAy->id))
                ->where('due_date', '<=', $today)
                ->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')
                ->value('total');

            $arrearsPrevious = (int) Invoice::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
                ->when($activeAy, fn ($q) => $q->where('academic_year_id', '!=', $activeAy->id))
                ->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')
                ->value('total');

            $savingsBalance = (int) Student::withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('unit_id', $unit->id)
                ->sum('savings_balance');

            $generalReceivables = (int) GeneralBill::withoutGlobalScope('unit_scope')
                ->where('unit_id', $unit->id)
                ->whereIn('status', [GeneralBillStatus::UNPAID, GeneralBillStatus::PARTIAL])
                ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as total')
                ->value('total');

            $row = [
                'unit' => $unit,
                'is_yayasan' => $unit->code === UnitCode::YAYASAN,
                'cash_balance' => $cashBal,
                'student_income' => $studentIncome,
                'non_student_income' => $nonStudentIncome,
                'total_income' => $totalIncome,
                'expense_disbursed' => $expenseDisbursed,
                'non_student_expense' => $cashTxExpense,
                'total_expense' => $totalExpense,
                'surplus_deficit' => $surplusDeficit,
                'arrears_current_ay' => $arrearsCurrent,
                'arrears_previous_ay' => $arrearsPrevious,
                'total_arrears' => $arrearsCurrent + $arrearsPrevious,
                'savings_balance' => $savingsBalance,
                'general_receivables' => $generalReceivables,
            ];

            $rows[] = $row;

            foreach ($grand as $k => $v) {
                $grand[$k] += $row[$k];
            }
        }

        // Also include Central Shared Bank Accounts (unit_id IS NULL) in consolidated cash balance
        $centralBankBalance = (int) CashAccount::withoutGlobalScope('unit_scope')
            ->whereNull('unit_id')
            ->where('is_active', true)
            ->sum('current_balance');

        $grand['central_shared_cash'] = $centralBankBalance;
        $grand['cash_balance_including_central'] = $grand['cash_balance'] + $centralBankBalance;

        return [
            'rows' => $rows,
            'grand' => $grand,
            'central_accounts' => CashAccount::withoutGlobalScope('unit_scope')->whereNull('unit_id')->where('is_active', true)->get(),
            'start_date' => $startDate,
            'end_date' => $endDate,
            'active_academic_year' => $activeAy,
        ];
    }
}
