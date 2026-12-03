<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Exports\ArrearsExport;
use App\Exports\CashLedgerExport;
use App\Exports\IncomeExpenseExport;
use App\Exports\UnitConsolidatedRecapExport;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\Classroom;
use App\Models\FeeCategory;
use App\Models\Unit;
use App\Services\AccountingReportService;
use App\Services\FinancialReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ReportController extends Controller
{
    public function __construct(
        protected FinancialReportService $reportService,
        protected AccountingReportService $accountingReportService
    ) {}

    public function cashLedger(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $cashAccounts = CashAccount::where('is_active', true)->orderBy('unit_id')->orderBy('id')->get();

        $report = $this->reportService->getCashLedgerReport(
            cashAccountId: $cashAccountId,
            unitId: $unitId,
            startDate: $startDate,
            endDate: $endDate
        );

        return view('reports.cash_ledger', compact('report', 'units', 'cashAccounts', 'unitId', 'cashAccountId', 'startDate', 'endDate'));
    }

    public function exportCashLedgerExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $report = $this->reportService->getCashLedgerReport($cashAccountId, $unitId, $startDate, $endDate);

        return Excel::download(
            new CashLedgerExport($report['mutations'], $report['opening_balance'], $report['closing_balance']),
            'Buku-Kas-Umum-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportCashLedgerPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $report = $this->reportService->getCashLedgerReport($cashAccountId, $unitId, $startDate, $endDate);

        return Pdf::loadView('pdf.cash_ledger', compact('report', 'startDate', 'endDate'))
            ->setPaper('a4', 'landscape')
            ->download('Buku-Kas-Umum-'.now()->format('YmdHis').'.pdf');
    }

    public function incomeExpense(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $units = Unit::where('is_active', true)->orderBy('id')->get();

        $report = $this->reportService->getIncomeExpenseReport($unitId, $startDate, $endDate);

        return view('reports.income_expense', compact('report', 'units', 'unitId', 'startDate', 'endDate'));
    }

    public function exportIncomeExpenseExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $report = $this->reportService->getIncomeExpenseReport($unitId, $startDate, $endDate);

        return Excel::download(
            new IncomeExpenseExport(
                $report['incomes'],
                $report['expenses'],
                $report['total_income'],
                $report['total_expense'],
                $report['surplus_deficit']
            ),
            'Laporan-Surplus-Defisit-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportIncomeExpensePdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $report = $this->reportService->getIncomeExpenseReport($unitId, $startDate, $endDate);

        return Pdf::loadView('pdf.income_expense', compact('report'))
            ->setPaper('a4', 'portrait')
            ->download('Laporan-Surplus-Defisit-'.now()->format('YmdHis').'.pdf');
    }

    public function arrears(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $periodScope = (string) $request->query('period_scope', 'all_due');
        $studentStatus = $request->query('student_status') ?: null;
        $viewMode = (string) $request->query('view_mode', 'invoices'); // invoices | students
        $search = $request->query('search');

        $units = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id')->get();
        $classrooms = Classroom::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();
        $feeCategories = FeeCategory::visibleForUnit($unitId)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $academicYears = AcademicYear::orderByDesc('start_date')->get();

        $arrearsSplit = $this->reportService->getArrearsSplitMetrics($unitId);

        $baseQuery = $this->reportService->getArrearsQuery(
            unitId: $unitId,
            classroomId: $classroomId,
            search: $search,
            feeCategoryId: $feeCategoryId,
            periodScope: $academicYearId ? null : $periodScope,
            academicYearId: $academicYearId,
            studentStatus: $studentStatus
        );

        $arrearsSums = (clone $baseQuery)
            ->reorder()
            ->selectRaw('COALESCE(SUM(net_amount), 0) as sum_net, COALESCE(SUM(paid_amount), 0) as sum_paid')
            ->first();
        $totalArrearsAmount = max(0, (int) ($arrearsSums->sum_net ?? 0) - (int) ($arrearsSums->sum_paid ?? 0));
        $totalArrearsCount = (clone $baseQuery)->reorder()->count();
        $arrearsStudentsCount = (clone $baseQuery)->reorder()->distinct()->count('student_id');

        $arrears = $baseQuery->paginate(25)->withQueryString();
        $studentRecaps = $viewMode === 'students'
            ? $this->reportService->getArrearsStudentRecap(
                unitId: $unitId,
                classroomId: $classroomId,
                feeCategoryId: $feeCategoryId,
                periodScope: $academicYearId ? null : $periodScope,
                academicYearId: $academicYearId,
                studentStatus: $studentStatus,
                search: $search
            )
            : collect();

        return view('reports.arrears', compact(
            'arrears',
            'studentRecaps',
            'units',
            'classrooms',
            'feeCategories',
            'academicYears',
            'unitId',
            'classroomId',
            'feeCategoryId',
            'academicYearId',
            'periodScope',
            'studentStatus',
            'viewMode',
            'search',
            'arrearsSplit',
            'totalArrearsAmount',
            'totalArrearsCount',
            'arrearsStudentsCount'
        ));
    }

    public function exportArrearsExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $periodScope = (string) $request->query('period_scope', 'all_due');
        $studentStatus = $request->query('student_status') ?: null;
        $search = $request->query('search');

        $arrears = $this->reportService->getArrearsList(
            unitId: $unitId,
            classroomId: $classroomId,
            feeCategoryId: $feeCategoryId,
            periodScope: $academicYearId ? null : $periodScope,
            academicYearId: $academicYearId,
            studentStatus: $studentStatus,
            search: $search
        );

        return Excel::download(
            new ArrearsExport($arrears),
            'Data-Tunggakan-Siswa-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportArrearsPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $periodScope = (string) $request->query('period_scope', 'all_due');
        $studentStatus = $request->query('student_status') ?: null;
        $search = $request->query('search');

        $arrears = $this->reportService->getArrearsList(
            unitId: $unitId,
            classroomId: $classroomId,
            feeCategoryId: $feeCategoryId,
            periodScope: $academicYearId ? null : $periodScope,
            academicYearId: $academicYearId,
            studentStatus: $studentStatus,
            search: $search
        );

        return Pdf::loadView('pdf.arrears', [
            'arrears' => $arrears,
            'totalAmount' => $arrears->sum(fn ($a) => $a->remaining_amount),
            'unit' => $unitId ? Unit::find($unitId) : null,
        ])->setPaper('a4', 'landscape')->download('Rekap-Tunggakan-Siswa-'.now()->format('YmdHis').'.pdf');
    }

    /**
     * Rekap Unit Yayasan Mandiri & Konsolidasi Keseluruhan (Yayasan + Semua Unit).
     */
    public function unitRecap(Request $request): View
    {
        abort_unless(auth()->user()->can('view-all-units') || auth()->user()->can('view-reports'), 403);

        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $recap = $this->accountingReportService->getUnitConsolidatedRecap($startDate, $endDate);

        if (auth()->user()->unit_id) {
            $recap['rows'] = array_values(array_filter(
                $recap['rows'],
                fn (array $r) => (int) $r['unit']->id === (int) auth()->user()->unit_id
            ));
        }

        return view('reports.unit_recap', compact('recap', 'startDate', 'endDate'));
    }

    public function exportUnitRecapExcel(Request $request): BinaryFileResponse
    {
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();
        $recap = $this->accountingReportService->getUnitConsolidatedRecap($startDate, $endDate);

        return Excel::download(
            new UnitConsolidatedRecapExport($recap),
            'Rekap-Yayasan-Dan-Unit-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportUnitRecapPdf(Request $request): Response
    {
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();
        $recap = $this->accountingReportService->getUnitConsolidatedRecap($startDate, $endDate);

        return Pdf::loadView('pdf.unit_recap', compact('recap'))
            ->setPaper('a4', 'landscape')
            ->download('Rekap-Yayasan-Dan-Unit-'.now()->format('YmdHis').'.pdf');
    }
}
