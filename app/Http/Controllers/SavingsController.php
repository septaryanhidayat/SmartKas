<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Savings\RecordStudentSavingsBatchAction;
use App\Enums\SavingsTransactionType;
use App\Exports\StudentSavingsExport;
use App\Models\CashAccount;
use App\Models\Classroom;
use App\Models\Student;
use App\Models\StudentSavingsTransaction;
use App\Models\Unit;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SavingsController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $search = $request->query('search');

        $units = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id')->get();
        $classrooms = Classroom::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        $studentsQuery = Student::with(['unit', 'classroom'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%")))
            ->orderByDesc('savings_balance')
            ->orderBy('name');

        $totalSavingsBalance = (int) Student::query()
            ->withTrashed()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->sum('savings_balance');

        $saversCount = (int) Student::query()
            ->withTrashed()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where('savings_balance', '>', 0)
            ->count();

        $monthStart = Carbon::now()->startOfMonth();
        $monthEnd = Carbon::now()->endOfMonth();

        $monthlyDeposits = (int) StudentSavingsTransaction::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->whereIn('type', [SavingsTransactionType::DEPOSIT, SavingsTransactionType::OPENING_BALANCE])
            ->whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $monthlyWithdrawals = (int) StudentSavingsTransaction::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->where('type', SavingsTransactionType::WITHDRAWAL)
            ->whereBetween('transaction_date', [$monthStart, $monthEnd])
            ->sum('amount');

        $students = $studentsQuery->paginate(25)->withQueryString();

        $recentTransactions = StudentSavingsTransaction::with(['student.classroom', 'unit', 'cashAccount', 'creator'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('savings.index', compact(
            'students',
            'recentTransactions',
            'units',
            'classrooms',
            'unitId',
            'classroomId',
            'search',
            'totalSavingsBalance',
            'saversCount',
            'monthlyDeposits',
            'monthlyWithdrawals'
        ));
    }

    /**
     * Excel-like Mass Spreadsheet Grid Input for Student Savings.
     */
    public function grid(Request $request): View
    {
        abort_unless(auth()->user()->can('manage-savings') || auth()->user()->can('receive-payments'), 403);

        $user = auth()->user();
        $units = Unit::where('is_active', true)->where('level', '!=', 'foundation')->orderBy('id')->get();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : ($units->first()?->id));
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;
        $search = $request->query('search');

        $classrooms = Classroom::query()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('grade_level')
            ->orderBy('name')
            ->get();

        if (! $classroomId && $classrooms->isNotEmpty() && ! $search) {
            $classroomId = $classrooms->first()->id;
        }

        $students = Student::with(['unit', 'classroom'])
            ->where('status', 'active')
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%")))
            ->orderBy('name')
            ->get();

        $cashAccounts = CashAccount::where('is_active', true)
            ->when($unitId, fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $unitId)->orWhereNull('unit_id')))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();

        return view('savings.grid', compact(
            'units',
            'classrooms',
            'students',
            'cashAccounts',
            'unitId',
            'classroomId',
            'search'
        ));
    }

    public function storeBulk(Request $request, RecordStudentSavingsBatchAction $action): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-savings') || auth()->user()->can('receive-payments'), 403);

        $validated = $request->validate([
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'transaction_date' => ['required', 'date'],
            'rows' => ['required', 'array', 'min:1'],
            'rows.*.student_id' => ['required', 'exists:students,id'],
            'rows.*.deposit' => ['nullable', 'integer', 'min:0'],
            'rows.*.withdrawal' => ['nullable', 'integer', 'min:0'],
            'rows.*.notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $created = $action->execute(
                cashAccountId: (int) $validated['cash_account_id'],
                transactionDate: Carbon::parse($validated['transaction_date']),
                rows: $validated['rows'],
                createdByUserId: auth()->id()
            );

            return redirect()->route('savings.grid', $request->only(['unit_id', 'classroom_id']))
                ->with('success', "Berhasil menyimpan {$created->count()} mutasi tabungan siswa dan memperbarui Buku Kas Umum serta Neraca!");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function showStudent(Student $student): View
    {
        $student->load(['unit', 'classroom']);
        $transactions = StudentSavingsTransaction::with(['cashAccount', 'creator'])
            ->where('student_id', $student->id)
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(30);

        return view('savings.student', compact('student', 'transactions'));
    }

    public function downloadStudentPdf(Student $student): Response
    {
        $student->load(['unit', 'classroom']);
        $transactions = StudentSavingsTransaction::with(['cashAccount', 'creator'])
            ->where('student_id', $student->id)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        return Pdf::loadView('pdf.student_savings', compact('student', 'transactions'))
            ->setPaper('a4', 'portrait')
            ->download('Buku-Tabungan-'.str_replace(' ', '-', $student->nis).'.pdf');
    }

    public function exportExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $classroomId = $request->query('classroom_id') ? (int) $request->query('classroom_id') : null;

        $students = Student::with(['unit', 'classroom'])
            ->withTrashed()
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($classroomId, fn ($q) => $q->where('classroom_id', $classroomId))
            ->where(fn ($q) => $q->where('savings_balance', '>', 0)->orWhereNull('deleted_at'))
            ->orderBy('unit_id')
            ->orderBy('name')
            ->get();

        return Excel::download(
            new StudentSavingsExport($students),
            'Rekap-Saldo-Tabungan-Siswa-'.now()->format('YmdHis').'.xlsx'
        );
    }
}
