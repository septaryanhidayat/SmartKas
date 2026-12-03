<?php

declare(strict_types=1);

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClosingPeriodController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GeneralBillController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SavingsController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TpaController;
use Illuminate\Support\Facades\Route;

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index']);

    // Students Directory
    Route::get('/students', [StudentController::class, 'index'])->name('students.index');
    Route::get('/students/{student}', [StudentController::class, 'show'])->name('students.show');

    // Categories (Kategori Tagihan/Tunggakan, Komponen Biaya, Kategori Belanja)
    Route::prefix('categories')->name('categories.')->group(function () {
        Route::get('/', [CategoryController::class, 'index'])->name('index');
        Route::post('/fee-categories', [CategoryController::class, 'storeFeeCategory'])->name('fee-categories.store');
        Route::put('/fee-categories/{feeCategory}', [CategoryController::class, 'updateFeeCategory'])->name('fee-categories.update');
        Route::post('/fee-components', [CategoryController::class, 'storeFeeComponent'])->name('fee-components.store');
        Route::put('/fee-components/{feeComponent}', [CategoryController::class, 'updateFeeComponent'])->name('fee-components.update');
        Route::post('/expense-categories', [CategoryController::class, 'storeExpenseCategory'])->name('expense-categories.store');
        Route::put('/expense-categories/{expenseCategory}', [CategoryController::class, 'updateExpenseCategory'])->name('expense-categories.update');
    });

    // Invoices & Billing (incl. Tagihan Bebas & Multi-Item Siswa)
    Route::get('/invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('/invoices/export-excel', [InvoiceController::class, 'exportExcel'])->name('invoices.export-excel');
    Route::get('/invoices/export-pdf', [InvoiceController::class, 'exportPdf'])->name('invoices.export-pdf');
    Route::get('/invoices/generate', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::get('/invoices/student-context', [InvoiceController::class, 'studentContext'])->name('invoices.student-context');
    Route::post('/invoices/generate-monthly', [InvoiceController::class, 'generateMonthly'])->name('invoices.generate-monthly');
    Route::post('/invoices/generate-incidental', [InvoiceController::class, 'generateIncidental'])->name('invoices.generate-incidental');
    Route::post('/invoices/store-free', [InvoiceController::class, 'storeFree'])->name('invoices.store-free');
    Route::post('/invoices/store-multi-item', [InvoiceController::class, 'storeMultiItem'])->name('invoices.store-multi-item');
    Route::get('/invoices/student/{student}/bundle-pdf', [InvoiceController::class, 'downloadStudentBundlePdf'])->name('invoices.student-bundle-pdf');
    Route::get('/invoices/{invoice}/download', [InvoiceController::class, 'downloadPdf'])->name('invoices.download');

    // General Bills (Tagihan Bebas Non-Siswa / Umum)
    Route::prefix('general-bills')->name('general-bills.')->group(function () {
        Route::get('/', [GeneralBillController::class, 'index'])->name('index');
        Route::post('/', [GeneralBillController::class, 'store'])->name('store');
        Route::post('/{generalBill}/pay', [GeneralBillController::class, 'pay'])->name('pay');
    });

    // Cashier & Payments
    Route::get('/cashier', [PaymentController::class, 'cashier'])->name('payments.cashier');
    Route::get('/cashier/students-search', [PaymentController::class, 'searchStudents'])->name('payments.cashier.search-students');
    Route::get('/payments', [PaymentController::class, 'index'])->name('payments.index');
    Route::post('/payments', [PaymentController::class, 'store'])->name('payments.store');
    Route::get('/payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
    Route::get('/payments/{payment}/download', [PaymentController::class, 'downloadPdf'])->name('receipts.download');
    Route::post('/payments/{payment}/void', [PaymentController::class, 'voidPayment'])->name('payments.void');

    // Student Savings (Tabungan Siswa & Input Ala Excel)
    Route::prefix('savings')->name('savings.')->group(function () {
        Route::get('/', [SavingsController::class, 'index'])->name('index');
        Route::get('/grid', [SavingsController::class, 'grid'])->name('grid');
        Route::post('/bulk', [SavingsController::class, 'storeBulk'])->name('bulk');
        Route::get('/excel', [SavingsController::class, 'exportExcel'])->name('excel');
        Route::get('/student/{student}', [SavingsController::class, 'showStudent'])->name('student');
        Route::get('/student/{student}/pdf', [SavingsController::class, 'downloadStudentPdf'])->name('student.pdf');
    });

    // TPA (Taman Penitipan Anak) Fleksibel
    Route::prefix('tpa')->name('tpa.')->group(function () {
        Route::get('/', [TpaController::class, 'index'])->name('index');
        Route::post('/enrollments', [TpaController::class, 'storeEnrollment'])->name('enrollments.store');
        Route::post('/billings/save', [TpaController::class, 'saveBillings'])->name('billings.save');
        Route::get('/excel', [TpaController::class, 'exportExcel'])->name('excel');
        Route::get('/pdf', [TpaController::class, 'exportPdf'])->name('pdf');
    });

    // Expenses & Approvals
    Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses.index');
    Route::get('/expenses/create', [ExpenseController::class, 'create'])->name('expenses.create');
    Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    Route::get('/expenses/{expense}', [ExpenseController::class, 'show'])->name('expenses.show');
    Route::post('/expenses/{expense}/approve-principal', [ExpenseController::class, 'approvePrincipal'])->name('expenses.approve-principal');
    Route::post('/expenses/{expense}/approve-treasurer', [ExpenseController::class, 'approveTreasurer'])->name('expenses.approve-treasurer');
    Route::post('/expenses/{expense}/disburse', [ExpenseController::class, 'disburse'])->name('expenses.disburse');
    Route::post('/expenses/{expense}/reject', [ExpenseController::class, 'reject'])->name('expenses.reject');

    // Financial Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/cash-ledger', [ReportController::class, 'cashLedger'])->name('cash-ledger');
        Route::get('/cash-ledger/excel', [ReportController::class, 'exportCashLedgerExcel'])->name('cash-ledger.excel');
        Route::get('/cash-ledger/pdf', [ReportController::class, 'exportCashLedgerPdf'])->name('cash-ledger.pdf');

        Route::get('/income-expense', [ReportController::class, 'incomeExpense'])->name('income-expense');
        Route::get('/income-expense/excel', [ReportController::class, 'exportIncomeExpenseExcel'])->name('income-expense.excel');
        Route::get('/income-expense/pdf', [ReportController::class, 'exportIncomeExpensePdf'])->name('income-expense.pdf');

        Route::get('/arrears', [ReportController::class, 'arrears'])->name('arrears');
        Route::get('/arrears/excel', [ReportController::class, 'exportArrearsExcel'])->name('arrears.excel');
        Route::get('/arrears/pdf', [ReportController::class, 'exportArrearsPdf'])->name('arrears.pdf');

        Route::get('/unit-recap', [ReportController::class, 'unitRecap'])->name('unit-recap');
        Route::get('/unit-recap/excel', [ReportController::class, 'exportUnitRecapExcel'])->name('unit-recap.excel');
        Route::get('/unit-recap/pdf', [ReportController::class, 'exportUnitRecapPdf'])->name('unit-recap.pdf');
    });

    // Full Accounting Suite (Buku Besar, Kas Kecil, Neraca, Piutang, Mutasi, Jurnal, COA)
    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('/general-ledger', [AccountingController::class, 'generalLedger'])->name('general-ledger');
        Route::get('/general-ledger/excel', [AccountingController::class, 'exportGeneralLedgerExcel'])->name('general-ledger.excel');
        Route::get('/general-ledger/pdf', [AccountingController::class, 'exportGeneralLedgerPdf'])->name('general-ledger.pdf');

        Route::get('/balance-sheet', [AccountingController::class, 'balanceSheet'])->name('balance-sheet');
        Route::get('/balance-sheet/excel', [AccountingController::class, 'exportBalanceSheetExcel'])->name('balance-sheet.excel');
        Route::get('/balance-sheet/pdf', [AccountingController::class, 'exportBalanceSheetPdf'])->name('balance-sheet.pdf');

        Route::get('/receivables', [AccountingController::class, 'receivables'])->name('receivables');
        Route::get('/receivables/excel', [AccountingController::class, 'exportReceivablesExcel'])->name('receivables.excel');

        Route::get('/petty-cash', [AccountingController::class, 'pettyCash'])->name('petty-cash');
        Route::post('/petty-cash/expense', [AccountingController::class, 'storePettyCashExpense'])->name('petty-cash.expense');

        Route::get('/cash-transactions', [AccountingController::class, 'cashTransactions'])->name('cash-transactions');
        Route::post('/cash-transactions', [AccountingController::class, 'storeCashTransaction'])->name('cash-transactions.store');
        Route::post('/transfers', [AccountingController::class, 'storeCashTransfer'])->name('transfers.store');

        Route::get('/journals', [AccountingController::class, 'journals'])->name('journals');
        Route::post('/journals', [AccountingController::class, 'storeManualJournal'])->name('journals.store');

        Route::get('/coa', [AccountingController::class, 'coa'])->name('coa');
        Route::post('/coa', [AccountingController::class, 'storeCoa'])->name('coa.store');

        Route::post('/sync', [AccountingController::class, 'syncHistorical'])->name('sync');
    });

    // Closing Periods (Tutup Buku)
    Route::get('/closing-periods', [ClosingPeriodController::class, 'index'])->name('closing-periods.index');
    Route::post('/closing-periods/close', [ClosingPeriodController::class, 'close'])->name('closing-periods.close');
    Route::post('/closing-periods/reopen', [ClosingPeriodController::class, 'reopen'])->name('closing-periods.reopen');

    // Audit Trail
    Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');

    // Application Settings & User Management
    Route::middleware('can:manage-settings')->prefix('settings')->name('settings.')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::post('/general', [SettingController::class, 'updateGeneral'])->name('update-general');
        Route::post('/invoice', [SettingController::class, 'updateInvoice'])->name('update-invoice');
        Route::post('/cash-accounts', [SettingController::class, 'storeCashAccount'])->name('cash-accounts.store');
        Route::put('/cash-accounts/{cashAccount}', [SettingController::class, 'updateCashAccount'])->name('cash-accounts.update');
        Route::post('/appearance', [SettingController::class, 'updateAppearance'])->name('update-appearance');
        Route::post('/units/{unit}', [SettingController::class, 'updateUnit'])->name('update-unit');
        Route::post('/users', [SettingController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [SettingController::class, 'updateUser'])->name('users.update');
        Route::delete('/users/{user}', [SettingController::class, 'destroyUser'])->name('users.destroy');
    });
});
