<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\CreateFreeInvoicesAction;
use App\Actions\Billing\GenerateIncidentalInvoicesAction;
use App\Actions\Billing\GenerateMonthlyInvoicesAction;
use App\Actions\Billing\SaveStudentMultiItemBillingAction;
use App\Enums\BillingType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exports\InvoicesExport;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\Classroom;
use App\Models\FeeCategory;
use App\Models\FeeComponent;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Services\InvoicePdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $search = $request->query('search');
        $status = $request->has('status') ? $request->query('status') : ($search ? 'all' : 'open');

        $units = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id')->get();
        $classrooms = Classroom::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();
        $feeCategories = FeeCategory::visibleForUnit($unitId)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $academicYears = AcademicYear::orderByDesc('start_date')->get();

        $query = $this->buildFilteredQuery($unitId, $classroomId, $feeCategoryId, $academicYearId, $status, $search);

        $summaryNet = (int) (clone $query)->reorder()->sum('net_amount');
        $summaryPaid = (int) (clone $query)->reorder()->sum('paid_amount');
        $summaryRemaining = max(0, $summaryNet - $summaryPaid);

        $invoices = $query->paginate(20)->withQueryString();

        return view('invoices.index', compact(
            'invoices',
            'units',
            'classrooms',
            'feeCategories',
            'academicYears',
            'unitId',
            'classroomId',
            'feeCategoryId',
            'academicYearId',
            'status',
            'search',
            'summaryNet',
            'summaryPaid',
            'summaryRemaining'
        ));
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $search = $request->query('search');
        $status = $request->has('status') ? $request->query('status') : ($search ? 'all' : 'open');

        $invoices = $this->buildFilteredQuery($unitId, $classroomId, $feeCategoryId, $academicYearId, $status, $search)->get();

        return Excel::download(
            new InvoicesExport($invoices),
            'Tagihan-Siswa-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $search = $request->query('search');
        $status = $request->has('status') ? $request->query('status') : ($search ? 'all' : 'open');

        $invoices = $this->buildFilteredQuery($unitId, $classroomId, $feeCategoryId, $academicYearId, $status, $search)
            ->limit(500)
            ->get();

        return Pdf::loadView('pdf.invoices_recap', [
            'invoices' => $invoices,
            'unit' => $unitId ? Unit::find($unitId) : null,
            'totalNet' => (int) $invoices->sum('net_amount'),
            'totalPaid' => (int) $invoices->sum('paid_amount'),
            'totalRemaining' => (int) $invoices->sum(fn (Invoice $i) => $i->remaining_amount),
        ])->setPaper('a4', 'landscape')->download('Rekap-Tagihan-Siswa-'.now()->format('YmdHis').'.pdf');
    }

    public function create(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $preselectStudentId = $request->query('student_id') ? (int) $request->query('student_id') : null;
        $activeTab = (string) $request->query('tab', $preselectStudentId ? 'free' : 'monthly');

        $units = Unit::where('is_active', true)
            ->where('level', '!=', 'foundation')
            ->when($user->unit_id, fn ($q) => $q->where('id', $user->unit_id))
            ->orderBy('id')
            ->get();
        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('start_date')->get();
        $feeCategories = FeeCategory::visibleForUnit($user->unit_id)->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
        $classrooms = Classroom::query()
            ->when($user->unit_id, fn ($q) => $q->where('unit_id', $user->unit_id))
            ->orderBy('unit_id')
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $feeComponentsQuery = FeeComponent::with('feeCategory')->where('is_active', true)->orderBy('unit_id')->orderBy('name');
        if ($user->unit_id) {
            $feeComponentsQuery->where('unit_id', $user->unit_id);
        }
        $feeComponents = $feeComponentsQuery->get();

        $studentsQuery = Student::with(['unit', 'classroom'])
            ->where(function ($q) use ($preselectStudentId) {
                $q->where('status', 'active');
                if ($preselectStudentId) {
                    $q->orWhere('id', $preselectStudentId);
                }
            })
            ->orderBy('name');
        if ($user->unit_id) {
            $studentsQuery->where('unit_id', $user->unit_id);
        }
        $students = $studentsQuery->get();

        $cashAccounts = CashAccount::where('is_active', true)
            ->when($user->unit_id, fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $user->unit_id)->orWhereNull('unit_id')))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();

        return view('invoices.create', compact(
            'units',
            'academicYears',
            'feeCategories',
            'classrooms',
            'feeComponents',
            'students',
            'cashAccounts',
            'unitId',
            'preselectStudentId',
            'activeTab'
        ));
    }

    /**
     * JSON endpoint returning student bio, open unpaid invoices, available components with auto-calculated net nominal,
     * and period paid status so already-paid items never appear as open bills.
     */
    public function studentContext(Request $request): JsonResponse
    {
        $studentId = (int) $request->query('student_id');
        if ($studentId <= 0) {
            return response()->json(['error' => 'Siswa tidak dipilih.'], 422);
        }

        $student = Student::withoutGlobalScope('unit_scope')
            ->withTrashed()
            ->with(['unit', 'classroom', 'studentDiscounts.discount'])
            ->findOrFail($studentId);

        abort_unless(auth()->user()->canAccessUnit((int) $student->unit_id), 403);

        $activeAy = AcademicYear::getActive();
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : ($activeAy?->id ?? AcademicYear::orderByDesc('id')->value('id'));
        $month = (int) $request->query('month', date('n'));
        $year = (int) $request->query('year', date('Y'));
        $dueDate = Carbon::create($year, $month, max(1, min(28, (int) app_setting('default_due_day', '10'))));

        $allStudentInvoices = Invoice::withoutGlobalScope('unit_scope')
            ->with(['feeComponent.feeCategory', 'feeCategory', 'academicYear'])
            ->where('student_id', $student->id)
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $openInvoices = $allStudentInvoices
            ->filter(fn (Invoice $inv) => in_array($inv->status, [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL], true))
            ->values();

        $paidInvoices = $allStudentInvoices
            ->filter(fn (Invoice $inv) => $inv->status === InvoiceStatus::PAID)
            ->values();

        $unitComponents = FeeComponent::withoutGlobalScope('unit_scope')
            ->with('feeCategory')
            ->where('unit_id', $student->unit_id)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN academic_year_id = ? THEN 0 ELSE 1 END', [$academicYearId])
            ->orderByDesc('academic_year_id')
            ->orderBy('name')
            ->get()
            ->unique(fn (FeeComponent $c) => strtoupper(trim((string) $c->code)).'|'.strtoupper(trim($c->name)))
            ->values();

        $components = $unitComponents->map(function (FeeComponent $comp) use ($student, $openInvoices, $paidInvoices, $academicYearId, $month, $year, $dueDate) {
            $openMatch = $openInvoices->first(function (Invoice $inv) use ($comp, $academicYearId, $month, $year) {
                if ((int) $inv->fee_component_id !== (int) $comp->id) {
                    return false;
                }
                if ($comp->billing_type === BillingType::MONTHLY) {
                    return (int) $inv->billing_month === $month && (int) $inv->billing_year === $year;
                }

                return (int) $inv->academic_year_id === (int) $academicYearId;
            });

            $paidMatch = $paidInvoices->first(function (Invoice $inv) use ($comp, $academicYearId, $month, $year) {
                if ((int) $inv->fee_component_id !== (int) $comp->id) {
                    return false;
                }
                if ($comp->billing_type === BillingType::MONTHLY) {
                    return (int) $inv->billing_month === $month && (int) $inv->billing_year === $year;
                }

                return (int) $inv->academic_year_id === (int) $academicYearId;
            });

            $discount = $student->calculateDiscountFor($comp, $dueDate);
            $netTariff = max(0, (int) $comp->default_amount - $discount);

            return [
                'id' => $comp->id,
                'code' => $comp->code,
                'name' => $comp->name,
                'fee_category_id' => $comp->fee_category_id,
                'category_name' => $comp->feeCategory?->name ?? 'Lainnya',
                'billing_type' => $comp->billing_type->value,
                'default_amount' => (int) $comp->default_amount,
                'discount_amount' => $discount,
                'net_amount' => $netTariff,
                'open_invoice_id' => $openMatch?->id,
                'open_invoice_number' => $openMatch?->invoice_number,
                'open_remaining_amount' => $openMatch?->remaining_amount,
                'is_paid_for_period' => $openMatch === null && $paidMatch !== null,
                'auto_amount' => $openMatch ? $openMatch->remaining_amount : $netTariff,
            ];
        })->values();

        $cashAccounts = CashAccount::where('is_active', true)
            ->where(fn ($q) => $q->where('unit_id', $student->unit_id)->orWhereNull('unit_id'))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get()
            ->map(fn (CashAccount $ca) => [
                'id' => $ca->id,
                'name' => $ca->name,
                'unit_label' => $ca->unit?->code?->value ?? 'YAYASAN',
            ]);

        return response()->json([
            'student' => [
                'id' => $student->id,
                'name' => $student->name,
                'nis' => $student->nis,
                'nisn' => $student->nisn,
                'unit_id' => $student->unit_id,
                'unit_name' => $student->unit?->name ?? '-',
                'unit_code' => $student->unit?->code?->value ?? '-',
                'classroom_id' => $student->classroom_id,
                'classroom_name' => $student->classroom?->name ?? '-',
                'parent_name' => $student->parent_name,
                'parent_whatsapp' => $student->parent_whatsapp,
                'status_value' => $student->trashed() ? 'archived' : $student->status->value,
                'status_label' => $student->trashed() ? 'Arsip' : $student->status->label(),
                'savings_balance' => (int) $student->savings_balance,
                'discounts' => $student->studentDiscounts->map(fn ($sd) => $sd->discount?->name)->filter()->values(),
            ],
            'open_invoices' => $openInvoices->map(fn (Invoice $inv) => [
                'id' => $inv->id,
                'invoice_number' => $inv->invoice_number,
                'fee_component_id' => $inv->fee_component_id,
                'fee_category_id' => $inv->fee_category_id ?? $inv->feeComponent?->fee_category_id,
                'category_name' => $inv->display_category_name,
                'title' => $inv->display_title,
                'billing_month' => $inv->billing_month,
                'billing_year' => $inv->billing_year,
                'period_label' => $inv->billing_month ? sprintf('%02d/%d', $inv->billing_month, $inv->billing_year) : 'Insidentil / Bebas',
                'due_date' => $inv->due_date->format('d/m/Y'),
                'net_amount' => (int) $inv->net_amount,
                'paid_amount' => (int) $inv->paid_amount,
                'remaining_amount' => (int) $inv->remaining_amount,
            ]),
            'total_open_arrears' => (int) $openInvoices->sum(fn (Invoice $i) => $i->remaining_amount),
            'components' => $components,
            'cash_accounts' => $cashAccounts,
            'bundle_pdf_url' => route('invoices.student-bundle-pdf', $student),
        ]);
    }

    public function generateMonthly(Request $request, GenerateMonthlyInvoicesAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'min:2020'],
            'due_date' => ['nullable', 'date'],
        ]);

        abort_unless(auth()->user()->canAccessUnit((int) $validated['unit_id']), 403, 'Anda tidak memiliki akses untuk unit sekolah tersebut.');

        $dueDate = ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null;

        try {
            $result = $action->execute(
                unitId: (int) $validated['unit_id'],
                academicYearId: (int) $validated['academic_year_id'],
                month: (int) $validated['month'],
                year: (int) $validated['year'],
                dueDate: $dueDate,
                createdByUserId: auth()->id()
            );

            return redirect()->route('invoices.index')->with(
                'success',
                "Tagihan bulanan berhasil digenerate! {$result['created_count']} tagihan baru dibuat, {$result['skipped_count']} dilewati (duplikat)."
            );
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function generateIncidental(Request $request, GenerateIncidentalInvoicesAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'fee_component_id' => ['required', 'exists:fee_components,id'],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['exists:students,id'],
            'custom_amount' => ['nullable', 'integer', 'min:0'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $component = FeeComponent::findOrFail((int) $validated['fee_component_id']);
        abort_unless(auth()->user()->canAccessUnit((int) $component->unit_id), 403, 'Anda tidak memiliki akses untuk komponen biaya unit tersebut.');

        $dueDate = ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null;

        try {
            $created = $action->execute(
                feeComponentId: (int) $validated['fee_component_id'],
                studentIds: array_map('intval', $validated['student_ids']),
                customAmount: ! empty($validated['custom_amount']) ? (int) $validated['custom_amount'] : null,
                dueDate: $dueDate,
                notes: $validated['notes'] ?? null,
                createdByUserId: auth()->id()
            );

            return redirect()->route('invoices.index')->with(
                'success',
                "Berhasil membuat {$created->count()} tagihan insidentil untuk siswa terpilih."
            );
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    /**
     * Store free-form custom student invoices (uniform or per-student amounts).
     */
    public function storeFree(Request $request, CreateFreeInvoicesAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'custom_title' => ['required', 'string', 'max:150'],
            'fee_category_id' => ['nullable', 'exists:fee_categories,id'],
            'academic_year_id' => ['nullable', 'exists:academic_years,id'],
            'billing_month' => ['nullable', 'integer', 'between:1,12'],
            'billing_year' => ['nullable', 'integer', 'min:2020'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'input_mode' => ['required', 'in:uniform,per_student'],
            'uniform_amount' => ['nullable', 'integer', 'min:1'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['exists:students,id'],
            'rows' => ['nullable', 'array'],
            'rows.*.student_id' => ['required_with:rows', 'exists:students,id'],
            'rows.*.amount' => ['nullable', 'integer', 'min:0'],
            'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $unitId = (int) $validated['unit_id'];
        abort_unless(auth()->user()->canAccessUnit($unitId), 403, 'Anda tidak memiliki akses untuk unit sekolah tersebut.');

        $items = [];
        if ($validated['input_mode'] === 'uniform') {
            $uniformAmt = (int) ($validated['uniform_amount'] ?? 0);
            foreach ($validated['student_ids'] ?? [] as $sid) {
                $items[] = ['student_id' => (int) $sid, 'amount' => $uniformAmt];
            }
        } else {
            foreach ($validated['rows'] ?? [] as $row) {
                if ((int) ($row['amount'] ?? 0) > 0) {
                    $items[] = [
                        'student_id' => (int) $row['student_id'],
                        'amount' => (int) $row['amount'],
                        'notes' => $row['notes'] ?? null,
                    ];
                }
            }
        }

        try {
            $created = $action->execute(
                unitId: $unitId,
                customTitle: $validated['custom_title'],
                items: $items,
                feeCategoryId: ! empty($validated['fee_category_id']) ? (int) $validated['fee_category_id'] : null,
                academicYearId: ! empty($validated['academic_year_id']) ? (int) $validated['academic_year_id'] : null,
                billingMonth: ! empty($validated['billing_month']) ? (int) $validated['billing_month'] : null,
                billingYear: ! empty($validated['billing_year']) ? (int) $validated['billing_year'] : null,
                dueDate: ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null,
                defaultNotes: $validated['notes'] ?? null,
                createdByUserId: auth()->id()
            );

            return redirect()->route('invoices.index')->with(
                'success',
                "Tagihan Bebas '{$validated['custom_title']}' berhasil dibuat untuk {$created->count()} siswa dan langsung masuk sistem!"
            );
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storeMultiItem(Request $request, SaveStudentMultiItemBillingAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'student_id' => ['required', 'exists:students,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'billing_month' => ['required', 'integer', 'between:1,12'],
            'billing_year' => ['required', 'integer', 'min:2020'],
            'action_mode' => ['required', 'in:invoice,pay_now'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
            'cash_account_id' => ['required_if:action_mode,pay_now', 'nullable', 'exists:cash_accounts,id'],
            'payment_method' => ['required_if:action_mode,pay_now', 'nullable', 'string'],
            'payment_date' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.existing_invoice_id' => ['nullable', 'integer'],
            'rows.*.fee_component_id' => ['nullable', 'integer'],
            'rows.*.fee_category_id' => ['nullable', 'integer'],
            'rows.*.custom_title' => ['nullable', 'string', 'max:150'],
            'rows.*.amount' => ['nullable', 'integer', 'min:0'],
            'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        $student = Student::withoutGlobalScope('unit_scope')->withTrashed()->findOrFail((int) $validated['student_id']);
        abort_unless(auth()->user()->canAccessUnit((int) $student->unit_id), 403, 'Anda tidak memiliki akses untuk unit siswa tersebut.');

        if ($validated['action_mode'] === 'pay_now' && ! empty($validated['cash_account_id'])) {
            $cashAccount = CashAccount::withoutGlobalScope('unit_scope')->findOrFail((int) $validated['cash_account_id']);
            if ($cashAccount->unit_id && ! auth()->user()->canAccessUnit((int) $cashAccount->unit_id)) {
                abort(403, 'Akun kas bukan milik unit Anda.');
            }
        }

        try {
            $result = $action->execute(
                studentId: $student->id,
                academicYearId: (int) $validated['academic_year_id'],
                billingMonth: (int) $validated['billing_month'],
                billingYear: (int) $validated['billing_year'],
                rows: $validated['rows'],
                actionMode: $validated['action_mode'],
                dueDate: ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null,
                defaultNotes: $validated['notes'] ?? null,
                cashAccountId: ! empty($validated['cash_account_id']) ? (int) $validated['cash_account_id'] : null,
                paymentMethod: ! empty($validated['payment_method']) ? PaymentMethod::from($validated['payment_method']) : null,
                paymentDate: ! empty($validated['payment_date']) ? Carbon::parse($validated['payment_date']) : null,
                referenceNumber: $validated['reference_number'] ?? null,
                createdByUserId: auth()->id()
            );

            if ($result['payment']) {
                return redirect()->route('payments.show', $result['payment'])->with(
                    'success',
                    "Pembayaran sekaligus ({$result['invoices']->count()} item) berhasil diproses dengan Kwitansi {$result['payment']->receipt_number}! Tagihan yang sudah dibayar otomatis hilang dari daftar tagihan aktif."
                );
            }

            $ids = $result['invoices']->pluck('id')->implode(',');

            return redirect()->route('invoices.create', ['tab' => 'free', 'student_id' => $student->id])
                ->with('generated_bundle_student_id', $student->id)
                ->with('generated_bundle_ids', $ids)
                ->with('generated_bundle_notes', $validated['notes'] ?? null)
                ->with('success', "Berhasil menyiapkan {$result['invoices']->count()} item tagihan untuk {$student->name}. Silakan langsung cetak Invoice Gabungan PDF atau proses pembayaran.");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function downloadStudentBundlePdf(Request $request, int $student, InvoicePdfService $pdfService): Response
    {
        $studentModel = Student::withoutGlobalScope('unit_scope')->withTrashed()->findOrFail($student);
        abort_unless(auth()->user()->canAccessUnit((int) $studentModel->unit_id), 403);

        $rawIds = trim((string) $request->query('invoice_ids', ''));
        $query = Invoice::withoutGlobalScope('unit_scope')
            ->with(['feeComponent.feeCategory', 'feeCategory', 'academicYear', 'unit'])
            ->where('student_id', $studentModel->id)
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc');

        if ($rawIds !== '') {
            $ids = array_values(array_filter(array_map('intval', explode(',', $rawIds))));
            $query->whereIn('id', $ids)->where('status', '!=', InvoiceStatus::VOID);
        } else {
            $query->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL]);
        }

        $invoices = $query->get();

        return $pdfService->downloadCombined($studentModel, $invoices, $request->query('notes'));
    }

    public function downloadPdf(Invoice $invoice, InvoicePdfService $pdfService): Response
    {
        abort_unless(auth()->user()->canAccessUnit((int) $invoice->unit_id), 403);

        return $pdfService->download($invoice);
    }

    protected function buildFilteredQuery(
        ?int $unitId,
        ?int $classroomId,
        ?int $feeCategoryId,
        ?int $academicYearId,
        ?string $status,
        ?string $search
    ): Builder {
        $query = Invoice::with(['unit', 'student.classroom', 'feeComponent.feeCategory', 'feeCategory', 'academicYear'])
            ->orderBy('due_date', 'desc')
            ->orderBy('id', 'desc');

        if ($unitId) {
            $query->where('unit_id', $unitId);
        }

        if ($classroomId) {
            $query->whereHas('student', fn (Builder $q) => $q->withTrashed()->where('classroom_id', $classroomId));
        }

        if ($feeCategoryId) {
            $query->where(function (Builder $q) use ($feeCategoryId) {
                $q->where('fee_category_id', $feeCategoryId)
                    ->orWhereHas('feeComponent', fn (Builder $fc) => $fc->withoutGlobalScope('unit_scope')->withTrashed()->where('fee_category_id', $feeCategoryId));
            });
        }

        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        }

        if ($status === 'open') {
            $query->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL]);
        } elseif ($status && $status !== 'all') {
            $query->where('status', $status);
        }

        if ($search) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('custom_title', 'like', "%{$search}%")
                    ->orWhereHas('student', fn (Builder $sq) => $sq->withTrashed()->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
            });
        }

        return $query;
    }
}
