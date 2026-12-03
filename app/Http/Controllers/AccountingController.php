<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Accounting\RecordCashTransactionAction;
use App\Actions\Accounting\TransferCashAction;
use App\Actions\Expense\RecordDirectExpenseAction;
use App\Enums\CashAccountType;
use App\Enums\CashTransactionType;
use App\Enums\CashTransferType;
use App\Enums\CoaType;
use App\Enums\ExpenseType;
use App\Exports\BalanceSheetExport;
use App\Exports\GeneralLedgerExport;
use App\Exports\ReceivablesExport;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\CashTransaction;
use App\Models\CashTransfer;
use App\Models\CoaAccount;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\JournalEntry;
use App\Models\Unit;
use App\Services\AccountingInitializerService;
use App\Services\AccountingReportService;
use App\Services\AccountingService;
use App\Services\AccountingSyncService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AccountingController extends Controller
{
    public function __construct(
        protected AccountingReportService $reportService,
        protected AccountingService $accountingService,
        protected AccountingInitializerService $initializer
    ) {}

    public function generalLedger(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting') || auth()->user()->can('view-reports'), 403);
        $this->initializer->ensureCoaAccounts();

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $coaAccountId = $request->query('coa_account_id') ? (int) $request->query('coa_account_id') : null;
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $coaAccounts = CoaAccount::where('is_active', true)->orderBy('code')->get();
        $cashAccounts = CashAccount::where('is_active', true)->orderBy('unit_id')->orderBy('id')->get();

        $ledger = $this->reportService->getGeneralLedger($coaAccountId, $unitId, $startDate, $endDate, $cashAccountId);

        return view('accounting.general_ledger', compact(
            'ledger',
            'units',
            'coaAccounts',
            'cashAccounts',
            'unitId',
            'coaAccountId',
            'cashAccountId',
            'startDate',
            'endDate'
        ));
    }

    public function exportGeneralLedgerExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $coaAccountId = $request->query('coa_account_id') ? (int) $request->query('coa_account_id') : null;
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $ledger = $this->reportService->getGeneralLedger($coaAccountId, $unitId, $startDate, $endDate, $cashAccountId);

        return Excel::download(
            new GeneralLedgerExport($ledger['lines']),
            'Buku-Besar-'.($ledger['account']?->code ?? 'COA').'-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportGeneralLedgerPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $coaAccountId = $request->query('coa_account_id') ? (int) $request->query('coa_account_id') : null;
        $cashAccountId = $request->query('cash_account_id') ? (int) $request->query('cash_account_id') : null;
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $ledger = $this->reportService->getGeneralLedger($coaAccountId, $unitId, $startDate, $endDate, $cashAccountId);

        return Pdf::loadView('pdf.general_ledger', compact('ledger', 'startDate', 'endDate'))
            ->setPaper('a4', 'landscape')
            ->download('Buku-Besar-'.now()->format('YmdHis').'.pdf');
    }

    public function balanceSheet(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting') || auth()->user()->can('view-reports'), 403);

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $asOfDate = $request->query('as_of_date') ? Carbon::parse($request->query('as_of_date')) : Carbon::today();
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $sheet = $this->reportService->getBalanceSheet($unitId, $asOfDate);
        $trialBalance = $this->reportService->getTrialBalance($unitId, $startDate, $asOfDate);

        return view('accounting.balance_sheet', compact(
            'sheet',
            'trialBalance',
            'units',
            'unitId',
            'asOfDate',
            'startDate'
        ));
    }

    public function exportBalanceSheetExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $asOfDate = $request->query('as_of_date') ? Carbon::parse($request->query('as_of_date')) : Carbon::today();
        $sheet = $this->reportService->getBalanceSheet($unitId, $asOfDate);

        return Excel::download(
            new BalanceSheetExport($sheet),
            'Neraca-Keuangan-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function exportBalanceSheetPdf(Request $request): Response
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $asOfDate = $request->query('as_of_date') ? Carbon::parse($request->query('as_of_date')) : Carbon::today();
        $sheet = $this->reportService->getBalanceSheet($unitId, $asOfDate);

        return Pdf::loadView('pdf.balance_sheet', compact('sheet'))
            ->setPaper('a4', 'portrait')
            ->download('Neraca-Keuangan-'.now()->format('YmdHis').'.pdf');
    }

    public function receivables(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting') || auth()->user()->can('view-reports'), 403);

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $search = $request->query('search');

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $academicYears = AcademicYear::orderByDesc('start_date')->get();
        $feeCategories = FeeCategory::visibleForUnit($unitId)->where('is_active', true)->orderBy('sort_order')->get();

        $report = $this->reportService->getReceivablesLedger($unitId, $academicYearId, $feeCategoryId, $search);

        return view('accounting.receivables', compact(
            'report',
            'units',
            'academicYears',
            'feeCategories',
            'unitId',
            'academicYearId',
            'feeCategoryId',
            'search'
        ));
    }

    public function exportReceivablesExcel(Request $request): BinaryFileResponse
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $academicYearId = $request->query('academic_year_id') ? (int) $request->query('academic_year_id') : null;
        $feeCategoryId = $request->query('fee_category_id') ? (int) $request->query('fee_category_id') : null;
        $search = $request->query('search');

        $report = $this->reportService->getReceivablesLedger($unitId, $academicYearId, $feeCategoryId, $search);

        return Excel::download(
            new ReceivablesExport($report['student_rows']),
            'Buku-Pembantu-Piutang-'.now()->format('YmdHis').'.xlsx'
        );
    }

    public function pettyCash(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting') || auth()->user()->can('submit-expense'), 403);

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $startDate = $request->query('start_date') ? Carbon::parse($request->query('start_date')) : Carbon::now()->startOfMonth();
        $endDate = $request->query('end_date') ? Carbon::parse($request->query('end_date')) : Carbon::now()->endOfMonth();

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $summary = $this->reportService->getPettyCashSummary($unitId, $startDate, $endDate);
        $expenseCategories = ExpenseCategory::where('is_active', true)->orderBy('name')->get();
        $sourceAccounts = CashAccount::where('is_active', true)
            ->where('type', '!=', CashAccountType::PETTY_CASH)
            ->when($user->unit_id, fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $user->unit_id)->orWhereNull('unit_id')))
            ->orderBy('unit_id')
            ->get();

        return view('accounting.petty_cash', compact(
            'summary',
            'units',
            'unitId',
            'startDate',
            'endDate',
            'expenseCategories',
            'sourceAccounts'
        ));
    }

    public function storePettyCashExpense(Request $request, RecordDirectExpenseAction $directExpenseAction): RedirectResponse
    {
        abort_unless(auth()->user()->can('submit-expense') || auth()->user()->can('manage-accounting'), 403);

        $validated = $request->validate([
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'expense_category_id' => ['required', 'exists:expense_categories,id'],
            'title' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:500'],
            'transaction_date' => ['required', 'date'],
            'description' => ['nullable', 'string'],
        ]);

        $pettyCashAccount = CashAccount::withoutGlobalScope('unit_scope')->findOrFail((int) $validated['cash_account_id']);
        $targetUnitId = $pettyCashAccount->unit_id ?: Unit::where('code', 'YAYASAN')->value('id');
        abort_unless(auth()->user()->canAccessUnit((int) $targetUnitId), 403);

        try {
            $directExpenseAction->execute(
                unitId: (int) $targetUnitId,
                expenseCategoryId: (int) $validated['expense_category_id'],
                cashAccountId: $pettyCashAccount->id,
                title: $validated['title'],
                amount: (int) $validated['amount'],
                expenseType: ExpenseType::PETTY_CASH,
                description: $validated['description'] ?? null,
                transactionDate: Carbon::parse($validated['transaction_date']),
                userId: auth()->id()
            );

            return back()->with('success', 'Pengeluaran Kas Kecil (Petty Cash) berhasil dicatat ke BKU & Buku Besar!');
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function cashTransactions(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting') || auth()->user()->can('manage-accounting'), 403);
        $this->initializer->ensureCoaAccounts();

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $type = $request->query('type');

        $units = Unit::where('is_active', true)->when($user->unit_id, fn ($q) => $q->where('id', $user->unit_id))->orderBy('id')->get();
        $cashAccounts = CashAccount::where('is_active', true)
            ->when($user->unit_id, fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $user->unit_id)->orWhereNull('unit_id')))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();
        $revenueCoas = CoaAccount::where('type', CoaType::REVENUE)->where('is_active', true)->orderBy('code')->get();
        $expenseCoas = CoaAccount::where('type', CoaType::EXPENSE)->where('is_active', true)->orderBy('code')->get();

        $transactions = CashTransaction::with(['unit', 'cashAccount', 'coaAccount', 'creator'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($type, fn ($q) => $q->where('type', $type))
            ->orderByDesc('transaction_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $transfers = CashTransfer::with(['fromUnit', 'toUnit', 'fromCashAccount', 'toCashAccount', 'creator'])
            ->when($user->unit_id, fn ($q) => $q->where(fn ($sub) => $sub->where('from_unit_id', $user->unit_id)->orWhere('to_unit_id', $user->unit_id)))
            ->orderByDesc('transfer_date')
            ->orderByDesc('id')
            ->limit(15)
            ->get();

        return view('accounting.cash_transactions', compact(
            'transactions',
            'transfers',
            'units',
            'cashAccounts',
            'revenueCoas',
            'expenseCoas',
            'unitId',
            'type'
        ));
    }

    public function storeCashTransaction(Request $request, RecordCashTransactionAction $action): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-accounting') || auth()->user()->can('view-all-units'), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'coa_account_id' => ['required', 'exists:coa_accounts,id'],
            'type' => ['required', 'in:income,expense'],
            'amount' => ['required', 'integer', 'min:100'],
            'title' => ['required', 'string', 'max:150'],
            'counterparty' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'transaction_date' => ['required', 'date'],
        ]);

        abort_unless(auth()->user()->canAccessUnit((int) $validated['unit_id']), 403);

        try {
            $tx = $action->execute(
                unitId: (int) $validated['unit_id'],
                cashAccountId: (int) $validated['cash_account_id'],
                coaAccountId: (int) $validated['coa_account_id'],
                type: CashTransactionType::from($validated['type']),
                amount: (int) $validated['amount'],
                title: $validated['title'],
                counterparty: $validated['counterparty'] ?? null,
                description: $validated['description'] ?? null,
                referenceNumber: $validated['reference_number'] ?? null,
                transactionDate: Carbon::parse($validated['transaction_date']),
                createdByUserId: auth()->id()
            );

            return back()->with('success', "Transaksi [{$tx->transaction_number}] berhasil dibukukan ke BKU & Jurnal Umum!");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function storeCashTransfer(Request $request, TransferCashAction $action): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-accounting') || auth()->user()->can('disburse-expense'), 403);

        $validated = $request->validate([
            'from_cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'to_cash_account_id' => ['required', 'exists:cash_accounts,id', 'different:from_cash_account_id'],
            'amount' => ['required', 'integer', 'min:100'],
            'transfer_type' => ['required', 'string'],
            'transfer_date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);

        try {
            $transfer = $action->execute(
                fromCashAccountId: (int) $validated['from_cash_account_id'],
                toCashAccountId: (int) $validated['to_cash_account_id'],
                amount: (int) $validated['amount'],
                transferType: CashTransferType::from($validated['transfer_type']),
                transferDate: Carbon::parse($validated['transfer_date']),
                referenceNumber: $validated['reference_number'] ?? null,
                notes: $validated['notes'] ?? null,
                createdByUserId: auth()->id()
            );

            return back()->with('success', "Mutasi / Transfer Kas [{$transfer->transfer_number}] berhasil dicatat ke BKU & Jurnal!");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function journals(Request $request): View
    {
        abort_unless(auth()->user()->can('view-accounting'), 403);
        $this->initializer->ensureCoaAccounts();

        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $search = $request->query('search');

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $coaAccounts = CoaAccount::where('is_active', true)->orderBy('code')->get();

        $journals = JournalEntry::with(['unit', 'lines.coaAccount', 'creator'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('journal_number', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%")))
            ->orderByDesc('entry_date')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('accounting.journals', compact('journals', 'units', 'coaAccounts', 'unitId', 'search'));
    }

    public function storeManualJournal(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-accounting'), 403);

        $validated = $request->validate([
            'unit_id' => ['nullable', 'exists:units,id'],
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.coa_account_id' => ['required', 'exists:coa_accounts,id'],
            'lines.*.debit' => ['nullable', 'integer', 'min:0'],
            'lines.*.credit' => ['nullable', 'integer', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $entry = $this->accountingService->postJournal(
                unitId: ! empty($validated['unit_id']) ? (int) $validated['unit_id'] : null,
                entryDate: $validated['entry_date'],
                description: $validated['description'],
                lines: $validated['lines'],
                sourceType: 'ManualJournal',
                isAuto: false,
                createdByUserId: auth()->id()
            );

            return back()->with('success', "Jurnal Umum [{$entry->journal_number}] berhasil diposting!");
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function coa(): View
    {
        abort_unless(auth()->user()->can('view-accounting'), 403);
        $this->initializer->ensureCoaAccounts();

        $accounts = CoaAccount::orderBy('code')->get();

        return view('accounting.coa', compact('accounts'));
    }

    public function storeCoa(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-accounting'), 403);

        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:coa_accounts,code'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_map(fn ($c) => $c->value, CoaType::cases()))],
            'description' => ['nullable', 'string'],
        ]);

        $type = CoaType::from($validated['type']);

        CoaAccount::create([
            'code' => strtoupper(trim($validated['code'])),
            'name' => trim($validated['name']),
            'type' => $type,
            'normal_balance' => $type->defaultNormalBalance(),
            'is_system' => false,
            'is_active' => true,
            'description' => $validated['description'] ?? null,
        ]);

        return back()->with('success', "Akun COA [{$validated['code']}] {$validated['name']} berhasil ditambahkan.");
    }

    public function syncHistorical(AccountingSyncService $syncService): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-accounting'), 403);

        $res = $syncService->syncMissingJournals();

        return back()->with(
            'success',
            "Sinkronisasi selesai: {$res['invoices']} tagihan, {$res['payments']} kwitansi, {$res['expenses']} belanja, {$res['savings']} tabungan, {$res['opening_accounts']} saldo awal kas."
        );
    }
}
