<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Tpa\SaveTpaBillingsAction;
use App\Enums\ExpenseStatus;
use App\Enums\TpaPackageType;
use App\Exports\TpaRecapExport;
use App\Models\ExpenseRequest;
use App\Models\FeeCategory;
use App\Models\Student;
use App\Models\TpaBilling;
use App\Models\TpaEnrollment;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TpaController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $month = (int) $request->query('month', date('n'));
        $year = (int) $request->query('year', date('Y'));
        $packageType = $request->query('package_type');

        $units = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id')->get();

        $enrollments = TpaEnrollment::with(['student.classroom', 'unit'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($packageType, fn ($q) => $q->where('package_type', $packageType))
            ->where('is_active', true)
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();

        $billings = TpaBilling::with(['student.classroom', 'unit', 'invoice', 'enrollment'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where('billing_month', $month)
            ->where('billing_year', $year)
            ->when($packageType, fn ($q) => $q->where('package_type', $packageType))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get()
            ->keyBy('student_id');

        $allBillingsHistory = TpaBilling::with(['student.classroom', 'unit', 'invoice'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderByDesc('billing_year')
            ->orderByDesc('billing_month')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        // Metrics for selected period
        $periodBillings = $billings->values();
        $totalBilled = (int) $periodBillings->sum('total_amount');
        $totalPaid = (int) $periodBillings->sum(fn (TpaBilling $b) => (int) ($b->invoice?->paid_amount ?? 0));
        $totalArrears = max(0, $totalBilled - $totalPaid);

        // Overall TPA arrears across all periods
        $tpaCategory = FeeCategory::where('code', 'TPA')->first();
        $overallTpaStats = TpaBilling::with('invoice')
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->get();
        $overallBilled = (int) $overallTpaStats->sum('total_amount');
        $overallPaid = (int) $overallTpaStats->sum(fn (TpaBilling $b) => (int) ($b->invoice?->paid_amount ?? 0));

        // TPA Expenses (if any expense request mentions TPA)
        $tpaExpenses = (int) ExpenseRequest::withoutGlobalScope('unit_scope')
            ->where('status', ExpenseStatus::DISBURSED)
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where(fn ($q) => $q->where('title', 'like', '%TPA%')->orWhere('description', 'like', '%TPA%'))
            ->sum('approved_amount');

        $candidateStudents = Student::with(['unit', 'classroom'])
            ->where('status', 'active')
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->whereNotIn('id', $enrollments->pluck('student_id')->all() ?: [0])
            ->orderBy('name')
            ->get();

        return view('tpa.index', compact(
            'units',
            'unitId',
            'month',
            'year',
            'packageType',
            'enrollments',
            'billings',
            'allBillingsHistory',
            'candidateStudents',
            'totalBilled',
            'totalPaid',
            'totalArrears',
            'overallBilled',
            'overallPaid',
            'tpaExpenses',
            'tpaCategory'
        ));
    }

    public function storeEnrollment(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-tpa') || auth()->user()->can('generate-invoices'), 403);

        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'package_type' => ['required', 'string'],
            'package_name' => ['required', 'string', 'max:100'],
            'default_monthly_fee' => ['required', 'integer', 'min:0'],
            'daily_rate' => ['nullable', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $student = Student::findOrFail((int) $validated['student_id']);
        abort_unless(auth()->user()->canAccessUnit((int) $student->unit_id), 403);

        TpaEnrollment::updateOrCreate(
            ['student_id' => $student->id],
            [
                'unit_id' => $student->unit_id,
                'package_type' => TpaPackageType::from($validated['package_type']),
                'package_name' => $validated['package_name'],
                'default_monthly_fee' => (int) $validated['default_monthly_fee'],
                'daily_rate' => (int) ($validated['daily_rate'] ?? 50000),
                'joined_at' => Carbon::now()->toDateString(),
                'is_active' => true,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return back()->with('success', "Peserta TPA \"{$student->name}\" berhasil didaftarkan.");
    }

    public function saveBillings(Request $request, SaveTpaBillingsAction $action): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-tpa') || auth()->user()->can('generate-invoices'), 403);

        $validated = $request->validate([
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2020'],
            'due_date' => ['nullable', 'date'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.student_id' => ['required', 'exists:students,id'],
            'rows.*.enrollment_id' => ['nullable', 'integer'],
            'rows.*.package_type' => ['required', 'string'],
            'rows.*.attendance_days' => ['nullable', 'integer', 'min:0', 'max:31'],
            'rows.*.base_fee' => ['nullable', 'integer', 'min:0'],
            'rows.*.meal_fee' => ['nullable', 'integer', 'min:0'],
            'rows.*.overtime_fee' => ['nullable', 'integer', 'min:0'],
            'rows.*.other_fee' => ['nullable', 'integer', 'min:0'],
            'rows.*.discount_amount' => ['nullable', 'integer', 'min:0'],
            'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $saved = $action->execute(
                month: (int) $validated['month'],
                year: (int) $validated['year'],
                rows: $validated['rows'],
                dueDate: ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null,
                createdByUserId: auth()->id()
            );

            return redirect()->route('tpa.index', ['month' => $validated['month'], 'year' => $validated['year'], 'unit_id' => $request->input('unit_id')])
                ->with('success', "Berhasil menyimpan & menerbitkan {$saved->count()} tagihan TPA fleksibel ke sistem & kasir!");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $month = (int) $request->query('month', date('n'));
        $year = (int) $request->query('year', date('Y'));

        $billings = TpaBilling::with(['student.classroom', 'unit', 'invoice'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where('billing_month', $month)
            ->where('billing_year', $year)
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();

        return Excel::download(
            new TpaRecapExport($billings),
            "Rekap-TPA-{$year}-{$month}.xlsx"
        );
    }

    public function exportPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $month = (int) $request->query('month', date('n'));
        $year = (int) $request->query('year', date('Y'));

        $billings = TpaBilling::with(['student.classroom', 'unit', 'invoice'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where('billing_month', $month)
            ->where('billing_year', $year)
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();

        return Pdf::loadView('pdf.tpa_recap', [
            'billings' => $billings,
            'month' => $month,
            'year' => $year,
            'totalBilled' => (int) $billings->sum('total_amount'),
            'totalPaid' => (int) $billings->sum(fn (TpaBilling $b) => (int) ($b->invoice?->paid_amount ?? 0)),
        ])->setPaper('a4', 'landscape')->download("Rekap-TPA-{$year}-{$month}.pdf");
    }
}
