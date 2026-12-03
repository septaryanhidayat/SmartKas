<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CashTransactionType;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Enums\UnitCode;
use App\Enums\UserRole;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\CashTransaction;
use App\Models\ExpenseRequest;
use App\Models\GeneralBillPayment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Unit;
use App\Models\User;
use App\Services\ClosingPeriodService;
use App\Services\FinancialReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(
        protected ClosingPeriodService $closingService,
        protected FinancialReportService $reportService
    ) {}

    public function index(Request $request): View
    {
        $user = auth()->user();
        $activeUnitId = $request->query('unit_id');

        // Enforce strict unit isolation for unit-bound users
        if ($user->unit_id) {
            $activeUnitId = (string) $user->unit_id;
        }

        $unitId = $activeUnitId ? (int) $activeUnitId : null;

        // School units (always needed for unit summary cards and unit isolation checks)
        $schoolUnitsQuery = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id');
        if ($user->unit_id) {
            $schoolUnitsQuery->where('id', $user->unit_id);
        }
        $schoolUnits = $schoolUnitsQuery->get();

        // All units including Yayasan (for foundation-level dropdown)
        $allUnits = $user->unit_id
            ? $schoolUnits
            : Unit::where('is_active', true)->orderBy('id')->get();
        $units = $schoolUnits;

        $yayasanUnit = $user->unit_id ? null : Unit::where('code', UnitCode::YAYASAN)->first();

        // 1. Total Saldo Kas & Bank
        $cashAccountsQuery = CashAccount::withoutGlobalScope('unit_scope')->where('is_active', true);
        if ($unitId) {
            $cashAccountsQuery->where('unit_id', $unitId);
        }
        $cashAccounts = $cashAccountsQuery->orderBy('type')->orderBy('id')->get();
        $totalBalance = (int) $cashAccounts->sum('current_balance');

        // 2. Total Pemasukan Bulan Ini & Hari Ini (Siswa + Tagihan Bebas Umum + Kas Non-Siswa)
        $startOfMonth = Carbon::now()->startOfMonth();
        $endOfMonth = Carbon::now()->endOfMonth();
        $startOfDay = Carbon::now()->startOfDay();
        $endOfDay = Carbon::now()->endOfDay();

        $monthlyIncome = $this->sumIncomeBetween($unitId, $startOfMonth, $endOfMonth);
        $todayIncome = $this->sumIncomeBetween($unitId, $startOfDay, $endOfDay);

        // 3. Total Pengeluaran Bulan Ini & Hari Ini (Pengajuan Cair + Pengeluaran Kas Langsung)
        $monthlyExpense = $this->sumExpenseBetween($unitId, $startOfMonth, $endOfMonth);
        $todayExpense = $this->sumExpenseBetween($unitId, $startOfDay, $endOfDay);

        // 4. Tunggakan SPP Dipisah: Tahun Ajaran Ini (Jatuh Tempo) vs Tahun Ajaran Sebelumnya
        $arrearsSplit = $this->reportService->getArrearsSplitMetrics($unitId);
        $totalArrears = $arrearsSplit['total_due_amount'];
        $arrearsStudentsCount = $arrearsSplit['current_ay_students'] + $arrearsSplit['previous_ay_students'];

        // 5. Total Siswa Aktif & Total Tabungan Siswa
        $studentsCountQuery = Student::withoutGlobalScope('unit_scope')->where('status', 'active');
        $savingsBalanceQuery = Student::withoutGlobalScope('unit_scope')->withTrashed();
        if ($unitId) {
            $studentsCountQuery->where('unit_id', $unitId);
            $savingsBalanceQuery->where('unit_id', $unitId);
        }
        $activeStudentsCount = $studentsCountQuery->count();
        $totalSavingsBalance = (int) $savingsBalanceQuery->sum('savings_balance');

        // 6. Mutasi Transaksi Terakhir
        $recentLedgersQuery = CashLedger::withoutGlobalScope('unit_scope')
            ->with(['unit', 'cashAccount', 'creator'])
            ->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->limit(8);
        if ($unitId) {
            $recentLedgersQuery->where('unit_id', $unitId);
        }
        $recentLedgers = $recentLedgersQuery->get();

        // 7. Pengajuan Dana Menunggu Persetujuan
        $pendingExpensesQuery = ExpenseRequest::withoutGlobalScope('unit_scope')
            ->with(['unit', 'expenseCategory', 'requestedBy'])
            ->whereIn('status', [ExpenseStatus::SUBMITTED, ExpenseStatus::APPROVED_PRINCIPAL])
            ->orderBy('created_at', 'desc')
            ->limit(5);
        if ($unitId) {
            $pendingExpensesQuery->where('unit_id', $unitId);
        }
        $pendingExpenses = $pendingExpensesQuery->get();

        // 8. Breakdown per Unit Sekolah (strictly scoped for unit users)
        $unitSummaries = [];
        $summaryUnits = $unitId ? $schoolUnits->where('id', $unitId) : $schoolUnits;

        $unitAdminsMap = User::whereNotNull('unit_id')
            ->role(UserRole::FINANCE_ADMIN->value)
            ->pluck('name', 'unit_id');

        $activeAy = $arrearsSplit['active_academic_year'];
        $todayStr = Carbon::today()->toDateString();

        foreach ($summaryUnits as $u) {
            $uStudentCount = Student::withoutGlobalScope('unit_scope')->where('unit_id', $u->id)->where('status', 'active')->count();

            $uMonthlyBilled = (int) Invoice::withoutGlobalScope('unit_scope')
                ->where('unit_id', $u->id)
                ->where('billing_month', Carbon::now()->month)
                ->where('billing_year', Carbon::now()->year)
                ->sum('net_amount');

            $uMonthlyPaid = $this->sumIncomeBetween($u->id, $startOfMonth, $endOfMonth);

            $uArrearsCurrent = (int) Invoice::withoutGlobalScope('unit_scope')
                ->where('unit_id', $u->id)
                ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
                ->when($activeAy, fn ($q) => $q->where('academic_year_id', $activeAy->id))
                ->where('due_date', '<=', $todayStr)
                ->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')
                ->value('total');

            $uArrearsPrevious = $activeAy ? (int) Invoice::withoutGlobalScope('unit_scope')
                ->where('unit_id', $u->id)
                ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
                ->where('academic_year_id', '!=', $activeAy->id)
                ->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')
                ->value('total') : 0;

            $collectionRate = $uMonthlyBilled > 0 ? min(100.0, round(($uMonthlyPaid / $uMonthlyBilled) * 100, 1)) : 0.0;

            $unitSummaries[] = [
                'unit' => $u,
                'admin_name' => $unitAdminsMap[$u->id] ?? 'Admin Unit',
                'student_count' => $uStudentCount,
                'monthly_billed' => $uMonthlyBilled,
                'monthly_paid' => $uMonthlyPaid,
                'arrears' => $uArrearsCurrent + $uArrearsPrevious,
                'arrears_current' => $uArrearsCurrent,
                'arrears_previous' => $uArrearsPrevious,
                'collection_rate' => $collectionRate,
            ];
        }

        // 8b. Yayasan Standalone Summary (for foundation leadership when viewing consolidated or Yayasan unit)
        $yayasanSummary = null;
        if ($yayasanUnit && (! $unitId || $unitId === $yayasanUnit->id)) {
            $yCashBalance = (int) CashAccount::withoutGlobalScope('unit_scope')
                ->where('unit_id', $yayasanUnit->id)
                ->where('is_active', true)
                ->sum('current_balance');
            $yIncome = $this->sumIncomeBetween($yayasanUnit->id, $startOfMonth, $endOfMonth);
            $yExpense = $this->sumExpenseBetween($yayasanUnit->id, $startOfMonth, $endOfMonth);
            $yayasanSummary = [
                'unit' => $yayasanUnit,
                'cash_balance' => $yCashBalance,
                'monthly_income' => $yIncome,
                'monthly_expense' => $yExpense,
                'surplus_deficit' => $yIncome - $yExpense,
            ];
        }

        // 9. Status Tutup Buku Bulan Ini
        $isPeriodClosed = $this->closingService->isPeriodClosed($unitId, Carbon::now());

        return view('dashboard.index', compact(
            'units',
            'allUnits',
            'unitId',
            'totalBalance',
            'monthlyIncome',
            'monthlyExpense',
            'todayIncome',
            'todayExpense',
            'totalArrears',
            'arrearsSplit',
            'arrearsStudentsCount',
            'activeStudentsCount',
            'totalSavingsBalance',
            'recentLedgers',
            'pendingExpenses',
            'cashAccounts',
            'unitSummaries',
            'yayasanSummary',
            'isPeriodClosed'
        ));
    }

    protected function sumIncomeBetween(?int $unitId, Carbon $start, Carbon $end): int
    {
        $studentPay = (int) Payment::withoutGlobalScope('unit_scope')
            ->where('status', PaymentStatus::COMPLETED)
            ->whereBetween('payment_date', [$start, $end])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('total_amount');

        $generalPay = (int) GeneralBillPayment::withoutGlobalScope('unit_scope')
            ->where('status', PaymentStatus::COMPLETED)
            ->whereBetween('payment_date', [$start, $end])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('amount');

        $cashIn = (int) CashTransaction::withoutGlobalScope('unit_scope')
            ->where('type', CashTransactionType::INCOME)
            ->where('status', 'posted')
            ->whereBetween('transaction_date', [$start, $end])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('amount');

        return $studentPay + $generalPay + $cashIn;
    }

    protected function sumExpenseBetween(?int $unitId, Carbon $start, Carbon $end): int
    {
        $disbursed = (int) ExpenseRequest::withoutGlobalScope('unit_scope')
            ->where('status', ExpenseStatus::DISBURSED)
            ->whereBetween('disbursed_at', [$start, $end])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('approved_amount');

        $cashOut = (int) CashTransaction::withoutGlobalScope('unit_scope')
            ->where('type', CashTransactionType::EXPENSE)
            ->where('status', 'posted')
            ->whereBetween('transaction_date', [$start, $end])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('amount');

        return $disbursed + $cashOut;
    }
}
