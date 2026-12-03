<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashTransactionType;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LedgerType;
use App\Enums\PaymentStatus;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashLedger;
use App\Models\FeeComponent;
use App\Models\Invoice;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinancialReportService
{
    /**
     * Buku Kas Umum (Cash Flow & Mutation Ledger).
     *
     * @return array{
     *     cash_account: ?CashAccount,
     *     opening_balance: int,
     *     total_in: int,
     *     total_out: int,
     *     closing_balance: int,
     *     mutations: Collection<int, CashLedger>
     * }
     */
    public function getCashLedgerReport(
        ?int $cashAccountId,
        ?int $unitId,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        $account = $cashAccountId ? CashAccount::withoutGlobalScope('unit_scope')->find($cashAccountId) : null;

        $query = CashLedger::withoutGlobalScope('unit_scope')
            ->whereBetween('transaction_date', [
                $startDate->copy()->startOfDay(),
                $endDate->copy()->endOfDay(),
            ])
            ->orderBy('transaction_date', 'asc')
            ->orderBy('id', 'asc');

        if ($cashAccountId) {
            $query->where('cash_account_id', $cashAccountId);
        } elseif ($unitId) {
            $query->where('unit_id', $unitId);
        }

        $mutations = $query->with(['cashAccount', 'unit', 'creator'])->get();

        $openingBalanceQuery = CashLedger::withoutGlobalScope('unit_scope')
            ->where('transaction_date', '<', $startDate->copy()->startOfDay());

        if ($cashAccountId) {
            $openingBalanceQuery->where('cash_account_id', $cashAccountId);
        } elseif ($unitId) {
            $openingBalanceQuery->where('unit_id', $unitId);
        }

        $priorIn = (int) (clone $openingBalanceQuery)->where('type', LedgerType::IN)->sum('amount');
        $priorOut = (int) (clone $openingBalanceQuery)->where('type', LedgerType::OUT)->sum('amount');
        $openingBalance = $priorIn - $priorOut;

        $totalIn = (int) $mutations->where('type', LedgerType::IN)->sum('amount');
        $totalOut = (int) $mutations->where('type', LedgerType::OUT)->sum('amount');
        $closingBalance = $openingBalance + $totalIn - $totalOut;

        return [
            'cash_account' => $account,
            'opening_balance' => $openingBalance,
            'total_in' => $totalIn,
            'total_out' => $totalOut,
            'closing_balance' => $closingBalance,
            'mutations' => $mutations,
        ];
    }

    /**
     * Laporan Surplus / Defisit (Laba Rugi) mencakup Pendapatan Siswa, Tagihan Bebas Non-Siswa,
     * Pemasukan Non-Siswa (BOS/Donasi/Lainnya), dan Pengeluaran Belanja & Kas Umum.
     */
    public function getIncomeExpenseReport(
        ?int $unitId,
        Carbon $startDate,
        Carbon $endDate
    ): array {
        $unit = $unitId ? Unit::find($unitId) : null;
        $startDt = $startDate->copy()->startOfDay();
        $endDt = $endDate->copy()->endOfDay();

        // 1a. Student fee component incomes
        $incomesQuery = DB::table('payment_items')
            ->join('payments', 'payments.id', '=', 'payment_items.payment_id')
            ->join('invoices', 'invoices.id', '=', 'payment_items.invoice_id')
            ->leftJoin('fee_components', 'fee_components.id', '=', 'invoices.fee_component_id')
            ->leftJoin('fee_categories', 'fee_categories.id', '=', 'invoices.fee_category_id')
            ->where('payments.status', PaymentStatus::COMPLETED->value)
            ->whereNull('payments.deleted_at')
            ->whereBetween('payments.payment_date', [$startDt, $endDt])
            ->select(
                DB::raw('COALESCE(fee_components.id, 0) as id'),
                DB::raw("COALESCE(fee_components.code, fee_categories.code, 'BEBAS') as code"),
                DB::raw("COALESCE(fee_components.name, fee_categories.name, 'Tagihan Bebas Siswa') as name"),
                DB::raw('SUM(payment_items.amount) as total_amount'),
                DB::raw('COUNT(DISTINCT payments.id) as payment_count')
            )
            ->groupBy(
                DB::raw('COALESCE(fee_components.id, 0)'),
                DB::raw("COALESCE(fee_components.code, fee_categories.code, 'BEBAS')"),
                DB::raw("COALESCE(fee_components.name, fee_categories.name, 'Tagihan Bebas Siswa')")
            );

        if ($unitId) {
            $incomesQuery->where('payments.unit_id', $unitId);
        }

        $incomes = collect($incomesQuery->get());

        // 1b. Non-student cash incomes (BOS, Donasi, Wakaf, Usaha Yayasan, etc.)
        $cashTxIncomes = DB::table('cash_transactions')
            ->join('coa_accounts', 'coa_accounts.id', '=', 'cash_transactions.coa_account_id')
            ->where('cash_transactions.type', CashTransactionType::INCOME->value)
            ->where('cash_transactions.status', 'posted')
            ->whereNull('cash_transactions.deleted_at')
            ->whereBetween('cash_transactions.transaction_date', [$startDt, $endDt])
            ->when($unitId, fn ($q) => $q->where('cash_transactions.unit_id', $unitId))
            ->select(
                'coa_accounts.id',
                'coa_accounts.code',
                'coa_accounts.name',
                DB::raw('SUM(cash_transactions.amount) as total_amount'),
                DB::raw('COUNT(cash_transactions.id) as payment_count')
            )
            ->groupBy('coa_accounts.id', 'coa_accounts.code', 'coa_accounts.name')
            ->get();

        // 1c. General bills payments (Tagihan Bebas Non-Siswa)
        $generalBillIncomes = DB::table('general_bill_payments')
            ->join('general_bills', 'general_bills.id', '=', 'general_bill_payments.general_bill_id')
            ->where('general_bill_payments.status', PaymentStatus::COMPLETED->value)
            ->whereNull('general_bill_payments.deleted_at')
            ->whereBetween('general_bill_payments.payment_date', [$startDt, $endDt])
            ->when($unitId, fn ($q) => $q->where('general_bill_payments.unit_id', $unitId))
            ->select(
                DB::raw('0 as id'),
                DB::raw("'TGB-UMUM' as code"),
                DB::raw('general_bills.category_name as name'),
                DB::raw('SUM(general_bill_payments.amount) as total_amount'),
                DB::raw('COUNT(general_bill_payments.id) as payment_count')
            )
            ->groupBy('general_bills.category_name')
            ->get();

        $incomes = $incomes->concat($cashTxIncomes)->concat($generalBillIncomes)->sortByDesc('total_amount')->values();
        $totalIncome = (int) $incomes->sum('total_amount');

        // 2a. Disbursed expense requests
        $expensesQuery = DB::table('expense_requests')
            ->join('expense_categories', 'expense_categories.id', '=', 'expense_requests.expense_category_id')
            ->where('expense_requests.status', ExpenseStatus::DISBURSED->value)
            ->whereNull('expense_requests.deleted_at')
            ->whereBetween('expense_requests.disbursed_at', [$startDt, $endDt])
            ->select(
                'expense_categories.id',
                'expense_categories.code',
                'expense_categories.name',
                DB::raw('SUM(expense_requests.approved_amount) as total_amount'),
                DB::raw('COUNT(expense_requests.id) as request_count')
            )
            ->groupBy('expense_categories.id', 'expense_categories.code', 'expense_categories.name');

        if ($unitId) {
            $expensesQuery->where('expense_requests.unit_id', $unitId);
        }

        $expenses = collect($expensesQuery->get());

        // 2b. Non-student direct cash expenses (CashTransaction EXPENSE)
        $cashTxExpenses = DB::table('cash_transactions')
            ->join('coa_accounts', 'coa_accounts.id', '=', 'cash_transactions.coa_account_id')
            ->where('cash_transactions.type', CashTransactionType::EXPENSE->value)
            ->where('cash_transactions.status', 'posted')
            ->whereNull('cash_transactions.deleted_at')
            ->whereBetween('cash_transactions.transaction_date', [$startDt, $endDt])
            ->when($unitId, fn ($q) => $q->where('cash_transactions.unit_id', $unitId))
            ->select(
                'coa_accounts.id',
                'coa_accounts.code',
                'coa_accounts.name',
                DB::raw('SUM(cash_transactions.amount) as total_amount'),
                DB::raw('COUNT(cash_transactions.id) as request_count')
            )
            ->groupBy('coa_accounts.id', 'coa_accounts.code', 'coa_accounts.name')
            ->get();

        $expenses = $expenses->concat($cashTxExpenses)->sortByDesc('total_amount')->values();
        $totalExpense = (int) $expenses->sum('total_amount');

        return [
            'unit' => $unit,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'incomes' => $incomes,
            'total_income' => $totalIncome,
            'expenses' => $expenses,
            'total_expense' => $totalExpense,
            'surplus_deficit' => $totalIncome - $totalExpense,
        ];
    }

    /**
     * Rekap Penerimaan per Komponen Biaya.
     */
    public function getFeeRecapReport(
        ?int $unitId,
        ?int $academicYearId,
        Carbon $startDate,
        Carbon $endDate
    ): Collection {
        $query = FeeComponent::withoutGlobalScope('unit_scope')
            ->with(['unit', 'feeCategory'])
            ->withCount([
                'invoices as total_invoices_count',
                'invoices as paid_invoices_count' => fn ($q) => $q->where('status', InvoiceStatus::PAID),
                'invoices as unpaid_invoices_count' => fn ($q) => $q->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL]),
            ])
            ->withSum('invoices as total_billed', 'net_amount')
            ->withSum('invoices as total_paid', 'paid_amount');

        if ($unitId) {
            $query->where('unit_id', $unitId);
        }

        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        }

        return $query->get()->map(function (FeeComponent $comp) {
            $billed = (int) ($comp->total_billed ?? 0);
            $paid = (int) ($comp->total_paid ?? 0);
            $outstanding = max(0, $billed - $paid);
            $percentage = $billed > 0 ? round(($paid / $billed) * 100, 1) : 0;

            $comp->total_outstanding = $outstanding;
            $comp->collection_rate = $percentage;

            return $comp;
        });
    }

    /**
     * Separated arrears metrics: Active Academic Year (due <= today) vs Previous Academic Years.
     *
     * @return array{
     *     active_academic_year: ?AcademicYear,
     *     current_ay_amount: int,
     *     current_ay_count: int,
     *     current_ay_students: int,
     *     previous_ay_amount: int,
     *     previous_ay_count: int,
     *     previous_ay_students: int,
     *     upcoming_amount: int,
     *     total_due_amount: int
     * }
     */
    public function getArrearsSplitMetrics(?int $unitId = null): array
    {
        $activeAy = AcademicYear::getActive();
        $today = Carbon::today()->endOfDay()->toDateTimeString();

        $currentDueBase = Invoice::withoutGlobalScope('unit_scope')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($activeAy, fn ($q) => $q->where('academic_year_id', $activeAy->id))
            ->where('due_date', '<=', $today);

        $previousBase = Invoice::withoutGlobalScope('unit_scope')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($activeAy, fn ($q) => $q->where('academic_year_id', '!=', $activeAy->id));

        $upcomingBase = Invoice::withoutGlobalScope('unit_scope')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($activeAy, fn ($q) => $q->where('academic_year_id', $activeAy->id))
            ->where('due_date', '>', $today);

        $currentAmt = (int) (clone $currentDueBase)->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')->value('total');
        $currentCnt = (int) (clone $currentDueBase)->count();
        $currentStudents = (int) (clone $currentDueBase)->distinct()->count('student_id');

        $prevAmt = $activeAy ? (int) (clone $previousBase)->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')->value('total') : 0;
        $prevCnt = $activeAy ? (int) (clone $previousBase)->count() : 0;
        $prevStudents = $activeAy ? (int) (clone $previousBase)->distinct()->count('student_id') : 0;

        $upcomingAmt = (int) (clone $upcomingBase)->selectRaw('COALESCE(SUM(net_amount - paid_amount), 0) as total')->value('total');

        return [
            'active_academic_year' => $activeAy,
            'current_ay_amount' => $currentAmt,
            'current_ay_count' => $currentCnt,
            'current_ay_students' => $currentStudents,
            'previous_ay_amount' => $prevAmt,
            'previous_ay_count' => $prevCnt,
            'previous_ay_students' => $prevStudents,
            'upcoming_amount' => $upcomingAmt,
            'total_due_amount' => $currentAmt + $prevAmt,
        ];
    }

    /**
     * Query builder for Student Arrears (Piutang SPP & Tagihan Lainnya).
     */
    public function getArrearsQuery(
        ?int $unitId = null,
        ?int $classroomId = null,
        ?int $feeComponentId = null,
        ?string $search = null,
        ?int $feeCategoryId = null,
        ?string $periodScope = null,
        ?int $academicYearId = null,
        ?string $studentStatus = null
    ): Builder {
        $activeAy = AcademicYear::getActive();
        $today = Carbon::today()->endOfDay()->toDateTimeString();

        $query = Invoice::withoutGlobalScope('unit_scope')
            ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
            ->with(['student.classroom', 'feeComponent.feeCategory', 'feeCategory', 'academicYear', 'unit'])
            ->orderBy('due_date', 'asc')
            ->orderBy('id', 'asc');

        if ($unitId) {
            $query->where('unit_id', $unitId);
        }

        if ($feeComponentId) {
            $query->where('fee_component_id', $feeComponentId);
        }

        if ($feeCategoryId) {
            $query->where(function (Builder $q) use ($feeCategoryId) {
                $q->where('fee_category_id', $feeCategoryId)
                    ->orWhereHas('feeComponent', fn (Builder $fc) => $fc->withoutGlobalScope('unit_scope')->withTrashed()->where('fee_category_id', $feeCategoryId));
            });
        }

        if ($academicYearId) {
            $query->where('academic_year_id', $academicYearId);
        } elseif ($periodScope === 'current' && $activeAy) {
            $query->where('academic_year_id', $activeAy->id)
                ->where('due_date', '<=', $today);
        } elseif ($periodScope === 'previous' && $activeAy) {
            $query->where('academic_year_id', '!=', $activeAy->id);
        } elseif ($periodScope === 'upcoming' && $activeAy) {
            $query->where('academic_year_id', $activeAy->id)
                ->where('due_date', '>', $today);
        } elseif ($periodScope === 'all_due' && $activeAy) {
            $query->where(function (Builder $q) use ($activeAy, $today) {
                $q->where('academic_year_id', '!=', $activeAy->id)
                    ->orWhere(function (Builder $sub) use ($activeAy, $today) {
                        $sub->where('academic_year_id', $activeAy->id)
                            ->where('due_date', '<=', $today);
                    });
            });
        }

        if ($classroomId) {
            $query->whereHas('student', fn (Builder $q) => $q->withoutGlobalScope('unit_scope')->withTrashed()->where('classroom_id', $classroomId));
        }

        if ($studentStatus === 'active') {
            $query->whereHas('student', fn (Builder $q) => $q->withoutGlobalScope('unit_scope')->whereNull('deleted_at')->where('status', 'active'));
        } elseif ($studentStatus === 'exited') {
            $query->whereHas('student', fn (Builder $q) => $q->withoutGlobalScope('unit_scope')->withTrashed()->where(function (Builder $sq) {
                $sq->whereNotNull('deleted_at')->orWhere('status', '!=', 'active');
            }));
        }

        if ($search) {
            $query->where(function (Builder $q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                    ->orWhere('custom_title', 'like', "%{$search}%")
                    ->orWhereHas('student', fn (Builder $sq) => $sq->withoutGlobalScope('unit_scope')->withTrashed()->where('name', 'like', "%{$search}%")->orWhere('nis', 'like', "%{$search}%"));
            });
        }

        return $query;
    }

    /**
     * Per-student summary recap showing previous academic years vs current academic year arrears side by side.
     */
    public function getArrearsStudentRecap(
        ?int $unitId = null,
        ?int $classroomId = null,
        ?int $feeCategoryId = null,
        ?string $periodScope = 'all_due',
        ?int $academicYearId = null,
        ?string $studentStatus = null,
        ?string $search = null
    ): Collection {
        $activeAy = AcademicYear::getActive();
        $invoices = $this->getArrearsQuery(
            unitId: $unitId,
            classroomId: $classroomId,
            search: $search,
            feeCategoryId: $feeCategoryId,
            periodScope: $periodScope,
            academicYearId: $academicYearId,
            studentStatus: $studentStatus
        )->get();

        $grouped = [];
        foreach ($invoices as $inv) {
            $sid = $inv->student_id;
            $rem = $inv->remaining_amount;
            if ($rem <= 0) {
                continue;
            }

            if (! isset($grouped[$sid])) {
                $grouped[$sid] = [
                    'student_id' => $sid,
                    'student' => $inv->student,
                    'unit' => $inv->unit,
                    'previous_ay_amount' => 0,
                    'current_ay_amount' => 0,
                    'total_amount' => 0,
                    'invoice_count' => 0,
                    'oldest_due_date' => $inv->due_date,
                ];
            }

            $isPrevious = $activeAy && (int) $inv->academic_year_id !== (int) $activeAy->id;
            if ($isPrevious) {
                $grouped[$sid]['previous_ay_amount'] += $rem;
            } else {
                $grouped[$sid]['current_ay_amount'] += $rem;
            }
            $grouped[$sid]['total_amount'] += $rem;
            $grouped[$sid]['invoice_count']++;
        }

        return collect($grouped)
            ->map(fn (array $row) => (object) $row)
            ->sortByDesc('total_amount')
            ->values();
    }

    public function getArrearsList(
        ?int $unitId = null,
        ?int $classroomId = null,
        ?int $feeComponentId = null,
        ?int $minMonthsOverdue = null,
        ?int $feeCategoryId = null,
        ?string $periodScope = null,
        ?int $academicYearId = null,
        ?string $studentStatus = null,
        ?string $search = null
    ): Collection {
        return $this->getArrearsQuery(
            unitId: $unitId,
            classroomId: $classroomId,
            feeComponentId: $feeComponentId,
            search: $search,
            feeCategoryId: $feeCategoryId,
            periodScope: $periodScope,
            academicYearId: $academicYearId,
            studentStatus: $studentStatus
        )->get();
    }
}
