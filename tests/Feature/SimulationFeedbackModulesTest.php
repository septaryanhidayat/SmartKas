<?php

declare(strict_types=1);

use App\Enums\BillingType;
use App\Enums\CashAccountType;
use App\Enums\CoaType;
use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\CashAccount;
use App\Models\Classroom;
use App\Models\CoaAccount;
use App\Models\ExpenseCategory;
use App\Models\ExpenseRequest;
use App\Models\FeeCategory;
use App\Models\FeeComponent;
use App\Models\GeneralBill;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentSavingsTransaction;
use App\Models\TpaBilling;
use App\Models\Unit;
use App\Models\User;
use App\Services\AccountingReportService;
use App\Services\InvoicePdfService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('separates active year overdue arrears vs previous academic year arrears on dashboard and includes alumni in arrears report & cashier', function () {
    $sughesti = User::where('email', 'sughesti@sitrobbani.sch.id')->firstOrFail();
    $sdit = Unit::where('code', 'SDIT')->firstOrFail();
    $activeAy = AcademicYear::getActive();

    $prevAy = AcademicYear::create([
        'name' => '2024/2025',
        'start_date' => '2024-07-01',
        'end_date' => '2025-06-30',
        'is_active' => false,
    ]);

    $sppCat = FeeCategory::where('code', 'SPP')->firstOrFail();
    $classroom = Classroom::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();

    $alumni = Student::create([
        'unit_id' => $sdit->id,
        'classroom_id' => $classroom->id,
        'nis' => 'ALUMNI-001',
        'name' => 'Alumni Penunggak Test',
        'parent_name' => 'Orang Tua Alumni',
        'parent_whatsapp' => '0811111111',
        'status' => StudentStatus::GRADUATED,
    ]);

    $activeStudent = Student::withoutGlobalScope('unit_scope')
        ->where('unit_id', $sdit->id)
        ->where('status', StudentStatus::ACTIVE)
        ->firstOrFail();

    // Past academic year invoice for alumni
    $prevInv = Invoice::create([
        'unit_id' => $sdit->id,
        'student_id' => $alumni->id,
        'academic_year_id' => $prevAy->id,
        'fee_category_id' => $sppCat->id,
        'custom_title' => 'SPP Alumni 2024',
        'is_free_bill' => true,
        'invoice_number' => 'INV-TEST-PREV-001',
        'billing_month' => 5,
        'billing_year' => 2025,
        'gross_amount' => 450000,
        'discount_amount' => 0,
        'net_amount' => 450000,
        'paid_amount' => 0,
        'due_date' => '2025-05-10',
        'status' => InvoiceStatus::UNPAID,
        'created_by' => $sughesti->id,
    ]);

    // Active academic year overdue invoice
    $currDueInv = Invoice::create([
        'unit_id' => $sdit->id,
        'student_id' => $activeStudent->id,
        'academic_year_id' => $activeAy->id,
        'fee_category_id' => $sppCat->id,
        'custom_title' => 'SPP Tahun Aktif Jatuh Tempo',
        'is_free_bill' => true,
        'invoice_number' => 'INV-TEST-CURR-001',
        'billing_month' => 8,
        'billing_year' => 2026,
        'gross_amount' => 300000,
        'discount_amount' => 0,
        'net_amount' => 300000,
        'paid_amount' => 0,
        'due_date' => now()->subDays(10)->toDateString(),
        'status' => InvoiceStatus::UNPAID,
        'created_by' => $sughesti->id,
    ]);

    // Dashboard shows separated arrears and Yayasan standalone unit card
    $this->actingAs($sughesti)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('450.000')
        ->assertSee('300.000')
        ->assertSee('Yayasan')
        ->assertSee('Tunggakan TA Lalu');

    // Arrears report supports category filter, previous AY filter, alumni filter, student recap & exports
    $this->actingAs($sughesti)
        ->get(route('reports.arrears', [
            'fee_category_id' => $sppCat->id,
            'period_scope' => 'previous',
            'student_status' => 'exited',
        ]))
        ->assertOk()
        ->assertSee('Alumni Penunggak Test')
        ->assertDontSee($currDueInv->invoice_number);

    $this->actingAs($sughesti)
        ->get(route('reports.arrears', ['view_mode' => 'students']))
        ->assertOk()
        ->assertSee('Alumni Penunggak Test');

    $this->actingAs($sughesti)->get(route('reports.arrears.excel'))->assertOk();
    $this->actingAs($sughesti)->get(route('reports.arrears.pdf'))->assertOk();

    // Cashier live search finds graduated alumni and allows paying previous-year invoice
    $this->actingAs($sughesti)
        ->getJson(route('payments.cashier.search-students', ['q' => 'Alumni Penunggak']))
        ->assertOk()
        ->assertJsonFragment(['nis' => 'ALUMNI-001', 'name' => 'Alumni Penunggak Test']);

    $cash = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();

    $this->actingAs($sughesti)
        ->post(route('payments.store'), [
            'student_id' => $alumni->id,
            'cash_account_id' => $cash->id,
            'payment_method' => 'cash',
            'items' => [
                ['invoice_id' => $prevInv->id, 'amount' => 450000],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($prevInv->fresh()->status)->toBe(InvoiceStatus::PAID)
        ->and($prevInv->fresh()->paid_amount)->toBe(450000);
});

it('manages custom fee & expense categories, filters invoices, downloads excel/pdf, and creates free student & non-student general bills', function () {
    $dessy = User::where('email', 'dessy@sitrobbani.sch.id')->firstOrFail();
    $tkAdmin = User::where('email', 'tk@sitrobbani.sch.id')->firstOrFail();
    $tkit = Unit::where('code', 'TKIT')->firstOrFail();
    $sdit = Unit::where('code', 'SDIT')->firstOrFail();
    $activeAy = AcademicYear::getActive();

    // Create custom arrears/fee category & custom expense category
    $this->actingAs($dessy)
        ->post(route('categories.fee-categories.store'), [
            'name' => 'Outing & Rihlah Khusus',
            'description' => 'Kegiatan outing semester',
        ])
        ->assertRedirect();

    $customCat = FeeCategory::where('name', 'Outing & Rihlah Khusus')->firstOrFail();

    $this->actingAs($dessy)
        ->post(route('categories.expense-categories.store'), [
            'name' => 'Pemeliharaan AC & CCTV',
        ])
        ->assertRedirect();

    expect(ExpenseCategory::where('name', 'Pemeliharaan AC & CCTV')->exists())->toBeTrue();

    // Free-form uniform student invoice + per-student variable free invoice
    $tkitStudents = Student::withoutGlobalScope('unit_scope')
        ->where('unit_id', $tkit->id)
        ->where('status', StudentStatus::ACTIVE)
        ->take(2)
        ->get();

    $this->actingAs($tkAdmin)
        ->post(route('invoices.store-free'), [
            'unit_id' => $tkit->id,
            'custom_title' => 'Iuran Rihlah Alam',
            'fee_category_id' => $customCat->id,
            'academic_year_id' => $activeAy->id,
            'input_mode' => 'uniform',
            'uniform_amount' => 175000,
            'student_ids' => $tkitStudents->pluck('id')->all(),
        ])
        ->assertRedirect(route('invoices.index'));

    $freeInvoices = Invoice::withoutGlobalScope('unit_scope')
        ->where('custom_title', 'Iuran Rihlah Alam')
        ->get();

    expect($freeInvoices)->toHaveCount(2)
        ->and((int) $freeInvoices->first()->net_amount)->toBe(175000)
        ->and($freeInvoices->first()->is_free_bill)->toBeTrue();

    // Per-student amount mode
    $this->actingAs($tkAdmin)
        ->post(route('invoices.store-free'), [
            'unit_id' => $tkit->id,
            'custom_title' => 'Tagihan Seragam Custom',
            'fee_category_id' => $customCat->id,
            'academic_year_id' => $activeAy->id,
            'input_mode' => 'per_student',
            'rows' => [
                ['student_id' => $tkitStudents[0]->id, 'amount' => 210000, 'notes' => 'Size L'],
                ['student_id' => $tkitStudents[1]->id, 'amount' => 195000, 'notes' => 'Size M'],
            ],
        ])
        ->assertRedirect(route('invoices.index'));

    // Cross-unit isolation check on free invoices
    $this->actingAs($tkAdmin)
        ->post(route('invoices.store-free'), [
            'unit_id' => $sdit->id,
            'custom_title' => 'Cross Unit Block',
            'input_mode' => 'uniform',
            'uniform_amount' => 50000,
            'student_ids' => [$tkitStudents[0]->id],
        ])
        ->assertForbidden();

    // Filter invoices by classroom & custom category + download Excel & PDF
    $this->actingAs($dessy)
        ->get(route('invoices.index', [
            'unit_id' => $tkit->id,
            'classroom_id' => $tkitStudents[0]->classroom_id,
            'fee_category_id' => $customCat->id,
        ]))
        ->assertOk()
        ->assertSee('Iuran Rihlah Alam')
        ->assertSee('Tagihan Seragam Custom');

    $this->actingAs($dessy)->get(route('invoices.export-excel', ['fee_category_id' => $customCat->id]))->assertOk();
    $this->actingAs($dessy)->get(route('invoices.export-pdf', ['fee_category_id' => $customCat->id]))->assertOk();

    // Non-student General Bill creation & installment payment
    $cashTk = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $tkit->id)->firstOrFail();
    $cashBefore = (int) $cashTk->current_balance;

    $this->actingAs($dessy)
        ->post(route('general-bills.store'), [
            'unit_id' => $tkit->id,
            'payer_name' => 'PT Katering Sehat',
            'payer_type' => 'instansi',
            'category_name' => 'Sewa Kantin',
            'title' => 'Sewa Kantin Semester Ganjil',
            'amount' => 2000000,
            'pay_immediately' => false,
        ])
        ->assertRedirect(route('general-bills.index'));

    $gb = GeneralBill::withoutGlobalScope('unit_scope')->where('payer_name', 'PT Katering Sehat')->firstOrFail();
    expect($gb->remaining_amount)->toBe(2000000);

    $this->actingAs($dessy)
        ->post(route('general-bills.pay', $gb), [
            'cash_account_id' => $cashTk->id,
            'amount' => 1250000,
            'payment_method' => 'cash',
        ])
        ->assertRedirect();

    expect($gb->fresh()->paid_amount)->toBe(1250000)
        ->and($gb->fresh()->remaining_amount)->toBe(750000)
        ->and((int) $cashTk->fresh()->current_balance)->toBe($cashBefore + 1250000);
});

it('filters receipts by date range, submits expenses for Yayasan standalone unit, and manages multiple banks & invoice display settings', function () {
    $dessy = User::where('email', 'dessy@sitrobbani.sch.id')->firstOrFail();
    $yayasan = Unit::where('code', 'YAYASAN')->firstOrFail();
    $sdit = Unit::where('code', 'SDIT')->firstOrFail();

    $student = Student::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();
    $cash = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();

    // Create two payments on distinct dates
    $inv = Invoice::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->where('status', InvoiceStatus::UNPAID)->first();
    if (! $inv) {
        $comp = FeeComponent::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();
        $inv = Invoice::create([
            'unit_id' => $sdit->id,
            'student_id' => $student->id,
            'academic_year_id' => AcademicYear::getActive()->id,
            'fee_component_id' => $comp->id,
            'invoice_number' => 'INV-RCPT-001',
            'gross_amount' => 500000,
            'discount_amount' => 0,
            'net_amount' => 500000,
            'paid_amount' => 0,
            'due_date' => '2026-10-10',
            'status' => InvoiceStatus::UNPAID,
            'created_by' => $dessy->id,
        ]);
    }

    $pOld = Payment::create([
        'unit_id' => $sdit->id,
        'student_id' => $student->id,
        'cash_account_id' => $cash->id,
        'receipt_number' => 'KWT-DATE-OLD',
        'payment_date' => '2026-01-15 10:00:00',
        'payment_method' => 'cash',
        'total_amount' => 100000,
        'status' => 'completed',
        'created_by' => $dessy->id,
    ]);

    $pNew = Payment::create([
        'unit_id' => $sdit->id,
        'student_id' => $student->id,
        'cash_account_id' => $cash->id,
        'receipt_number' => 'KWT-DATE-NEW',
        'payment_date' => '2026-11-20 10:00:00',
        'payment_method' => 'cash',
        'total_amount' => 150000,
        'status' => 'completed',
        'created_by' => $dessy->id,
    ]);

    // Filter payments by date range
    $this->actingAs($dessy)
        ->get(route('payments.index', ['start_date' => '2026-11-01', 'end_date' => '2026-11-30']))
        ->assertOk()
        ->assertSee('KWT-DATE-NEW')
        ->assertDontSee('KWT-DATE-OLD');

    // Expense request for standalone YAYASAN unit
    $expCat = ExpenseCategory::firstOrFail();
    $this->actingAs($dessy)
        ->post(route('expenses.store'), [
            'unit_id' => $yayasan->id,
            'expense_category_id' => $expCat->id,
            'title' => 'Audit Tahunan Kantor Yayasan',
            'expense_type' => 'operational',
            'amount' => 750000,
        ])
        ->assertRedirect();

    expect(ExpenseRequest::withoutGlobalScope('unit_scope')->where('unit_id', $yayasan->id)->where('title', 'Audit Tahunan Kantor Yayasan')->exists())->toBeTrue();

    // Manage additional bank account & customize invoice display settings
    $this->actingAs($dessy)
        ->post(route('settings.cash-accounts.store'), [
            'name' => 'Bank Mandiri Operasional',
            'type' => CashAccountType::BANK->value,
            'bank_name' => 'Bank Mandiri',
            'account_number' => '112000999888',
            'account_holder' => 'Yayasan Generasi Robbani Sumsel',
            'bank_branch' => 'KC Palembang',
            'show_on_invoice' => 1,
            'is_active' => 1,
        ])
        ->assertRedirect(route('settings.index', ['tab' => 'banks']));

    $renderedBanks = app(InvoicePdfService::class)->getBankAccountsForInvoice($inv)->pluck('account_number')->all();
    expect($renderedBanks)->toContain('112000999888');

    // Also render actual PDF download route
    $this->actingAs($dessy)->get(route('invoices.download', $inv))->assertOk();

    // Disable showing banks via invoice display settings
    $this->actingAs($dessy)
        ->post(route('settings.update-invoice'), [
            'invoice_prefix' => 'INV-ROBBANI',
            'receipt_prefix' => 'KWT-ROBBANI',
            'default_due_day' => 10,
            'code_display_mode' => 'compact',
            'show_foundation_logo_on_pdf' => 1,
            'invoice_footer_note' => 'Catatan baru',
            'receipt_signer_title' => 'Bendahara Yayasan',
            'invoice_display_form' => 1,
            'invoice_header_title' => 'TAGIHAN RESMI',
            'invoice_bank_section_title' => 'Rekening Resmi',
            'invoice_bank_display_mode' => 'all_enabled',
            'invoice_accent_color' => '#0B3B6F',
            // omit invoice_show_bank_info => false
        ])
        ->assertRedirect(route('settings.index', ['tab' => 'invoice']));

    expect(app(InvoicePdfService::class)->getBankAccountsForInvoice($inv)->all())->toBe([]);
});

it('handles Excel-like bulk student savings grid atomically and updates CashLedger and Balance Sheet liability 2101', function () {
    $tkAdmin = User::where('email', 'tk@sitrobbani.sch.id')->firstOrFail();
    $dessy = User::where('email', 'dessy@sitrobbani.sch.id')->firstOrFail();
    $tkit = Unit::where('code', 'TKIT')->firstOrFail();
    $students = Student::withoutGlobalScope('unit_scope')->where('unit_id', $tkit->id)->take(2)->get();
    $cashTk = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $tkit->id)->firstOrFail();

    $cashBefore = (int) $cashTk->current_balance;

    // Grid page accessible
    $this->actingAs($tkAdmin)->get(route('savings.grid'))->assertOk();

    // Bulk deposit 150.000 and 200.000
    $this->actingAs($tkAdmin)
        ->post(route('savings.bulk'), [
            'cash_account_id' => $cashTk->id,
            'transaction_date' => now()->toDateString(),
            'rows' => [
                ['student_id' => $students[0]->id, 'deposit' => 150000, 'withdrawal' => 0, 'notes' => 'Setor Excel 1'],
                ['student_id' => $students[1]->id, 'deposit' => 200000, 'withdrawal' => 0, 'notes' => 'Setor Excel 2'],
            ],
        ])
        ->assertRedirect();

    expect((int) $students[0]->fresh()->savings_balance)->toBe(150000)
        ->and((int) $students[1]->fresh()->savings_balance)->toBe(200000)
        ->and((int) $cashTk->fresh()->current_balance)->toBe($cashBefore + 350000);

    // Overdraft rejection must rollback entire batch
    $this->actingAs($tkAdmin)
        ->post(route('savings.bulk'), [
            'cash_account_id' => $cashTk->id,
            'transaction_date' => now()->toDateString(),
            'rows' => [
                ['student_id' => $students[0]->id, 'deposit' => 50000, 'withdrawal' => 0],
                ['student_id' => $students[1]->id, 'deposit' => 0, 'withdrawal' => 999999],
            ],
        ])
        ->assertSessionHasErrors('error');

    expect((int) $students[0]->fresh()->savings_balance)->toBe(150000)
        ->and((int) $students[1]->fresh()->savings_balance)->toBe(200000)
        ->and((int) $cashTk->fresh()->current_balance)->toBe($cashBefore + 350000);

    // Partial withdrawal succeeds and Balance Sheet COA 2101 equals total savings balance
    $this->actingAs($tkAdmin)
        ->post(route('savings.bulk'), [
            'cash_account_id' => $cashTk->id,
            'transaction_date' => now()->toDateString(),
            'rows' => [
                ['student_id' => $students[0]->id, 'deposit' => 0, 'withdrawal' => 50000, 'notes' => 'Tarik sebagian'],
            ],
        ])
        ->assertRedirect();

    expect((int) $students[0]->fresh()->savings_balance)->toBe(100000)
        ->and((int) $cashTk->fresh()->current_balance)->toBe($cashBefore + 300000);

    $bs = app(AccountingReportService::class)->getBalanceSheet($tkit->id, Carbon::today());
    $coa2101 = collect($bs['liabilities'])->first(fn ($r) => $r->account->code === '2101');
    expect($bs['is_balanced'])->toBeTrue()
        ->and((int) ($coa2101?->balance ?? 0))->toBe(300000);

    $this->actingAs($dessy)->get(route('savings.excel'))->assertOk();
    $this->actingAs($tkAdmin)->get(route('savings.student', $students[0]))->assertOk();
    $this->actingAs($tkAdmin)->get(route('savings.student.pdf', $students[0]))->assertOk();
});

it('manages flexible TPA enrollment and variable monthly billing synced to cashier invoices & exports', function () {
    $tkAdmin = User::where('email', 'tk@sitrobbani.sch.id')->firstOrFail();
    $tkit = Unit::where('code', 'TKIT')->firstOrFail();
    $student = Student::withoutGlobalScope('unit_scope')->where('unit_id', $tkit->id)->firstOrFail();

    $this->actingAs($tkAdmin)
        ->post(route('tpa.enrollments.store'), [
            'student_id' => $student->id,
            'package_type' => 'full_day',
            'package_name' => 'Full Day Care',
            'default_monthly_fee' => 600000,
            'daily_rate' => 50000,
        ])
        ->assertRedirect();

    $this->actingAs($tkAdmin)
        ->post(route('tpa.billings.save'), [
            'month' => 11,
            'year' => 2026,
            'rows' => [
                [
                    'student_id' => $student->id,
                    'package_type' => 'full_day',
                    'attendance_days' => 22,
                    'base_fee' => 600000,
                    'meal_fee' => 150000,
                    'overtime_fee' => 75000,
                    'other_fee' => 25000,
                    'discount_amount' => 50000,
                    'notes' => 'Overtime 3x',
                ],
            ],
        ])
        ->assertRedirect();

    $billing = TpaBilling::withoutGlobalScope('unit_scope')
        ->where('student_id', $student->id)
        ->where('billing_month', 11)
        ->where('billing_year', 2026)
        ->firstOrFail();

    expect($billing->total_amount)->toBe(800000)
        ->and($billing->invoice_id)->not->toBeNull();

    $invoice = Invoice::withoutGlobalScope('unit_scope')->findOrFail($billing->invoice_id);
    expect($invoice->net_amount)->toBe(800000);

    $this->actingAs($tkAdmin)->get(route('tpa.index', ['month' => 11, 'year' => 2026]))->assertOk()->assertSee('800.000');
    $this->actingAs($tkAdmin)->get(route('tpa.excel', ['month' => 11, 'year' => 2026]))->assertOk();
    $this->actingAs($tkAdmin)->get(route('tpa.pdf', ['month' => 11, 'year' => 2026]))->assertOk();
});

it('runs full accounting suite (BOS income, inter-unit transfers, petty cash, manual journals, GL, balance sheet, unit consolidated recap) with strict RBAC & unit isolation', function () {
    $dessy = User::where('email', 'dessy@sitrobbani.sch.id')->firstOrFail();
    $tkAdmin = User::where('email', 'tk@sitrobbani.sch.id')->firstOrFail();
    $yayasan = Unit::where('code', 'YAYASAN')->firstOrFail();
    $tkit = Unit::where('code', 'TKIT')->firstOrFail();

    $cashYayasan = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $yayasan->id)->where('type', CashAccountType::CASH)->firstOrFail();
    $pettyTk = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $tkit->id)->where('type', CashAccountType::PETTY_CASH)->first()
        ?? CashAccount::create([
            'unit_id' => $tkit->id,
            'name' => 'Kas Kecil TKIT Test',
            'type' => CashAccountType::PETTY_CASH,
            'current_balance' => 0,
            'is_active' => true,
        ]);

    $coaBos = CoaAccount::where('code', '4201')->firstOrFail();
    $coaSalary = CoaAccount::where('code', '5101')->firstOrFail();
    $expCat = ExpenseCategory::firstOrFail();

    $cashYayasanBefore = (int) $cashYayasan->current_balance;
    $pettyBefore = (int) $pettyTk->current_balance;

    // 1. Non-student BOS Income for Yayasan
    $this->actingAs($dessy)
        ->post(route('accounting.cash-transactions.store'), [
            'unit_id' => $yayasan->id,
            'cash_account_id' => $cashYayasan->id,
            'coa_account_id' => $coaBos->id,
            'type' => 'income',
            'amount' => 10000000,
            'title' => 'Pencairan BOS & Hibah Pusat',
            'counterparty' => 'Kemendikbud',
            'transaction_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect((int) $cashYayasan->fresh()->current_balance)->toBe($cashYayasanBefore + 10000000);

    // 2. Inter-unit transfer (Yayasan -> Kas Kecil TKIT) + Petty cash expense
    $this->actingAs($dessy)
        ->post(route('accounting.transfers.store'), [
            'from_cash_account_id' => $cashYayasan->id,
            'to_cash_account_id' => $pettyTk->id,
            'transfer_type' => 'petty_cash_topup',
            'amount' => 1500000,
            'transfer_date' => now()->toDateString(),
            'notes' => 'Dropping Kas Kecil TKIT',
        ])
        ->assertRedirect();

    expect((int) $cashYayasan->fresh()->current_balance)->toBe($cashYayasanBefore + 8500000)
        ->and((int) $pettyTk->fresh()->current_balance)->toBe($pettyBefore + 1500000);

    $this->actingAs($dessy)
        ->post(route('accounting.petty-cash.expense'), [
            'cash_account_id' => $pettyTk->id,
            'expense_category_id' => $expCat->id,
            'title' => 'Beli ATK TKIT',
            'amount' => 250000,
            'transaction_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect((int) $pettyTk->fresh()->current_balance)->toBe($pettyBefore + 1250000);

    // 3. Unbalanced manual journal must fail validation/redirect with errors
    $coaCash = CoaAccount::where('code', '1101')->firstOrFail();
    $this->actingAs($dessy)
        ->post(route('accounting.journals.store'), [
            'unit_id' => $yayasan->id,
            'entry_date' => now()->toDateString(),
            'description' => 'Unbalanced test',
            'lines' => [
                ['coa_account_id' => $coaSalary->id, 'debit' => 500000, 'credit' => 0],
                ['coa_account_id' => $coaCash->id, 'debit' => 0, 'credit' => 400000],
            ],
        ])
        ->assertSessionHasErrors('error');

    // Balanced manual journal succeeds
    $this->actingAs($dessy)
        ->post(route('accounting.journals.store'), [
            'unit_id' => $yayasan->id,
            'entry_date' => now()->toDateString(),
            'description' => 'Koreksi Biaya Honor',
            'lines' => [
                ['coa_account_id' => $coaSalary->id, 'debit' => 500000, 'credit' => 0],
                ['coa_account_id' => $coaCash->id, 'debit' => 0, 'credit' => 500000],
            ],
        ])
        ->assertRedirect();

    expect(JournalEntry::withoutGlobalScope('unit_scope')->where('description', 'Koreksi Biaya Honor')->exists())->toBeTrue();

    // Consolidated & per-unit Balance Sheets stay balanced (difference === 0)
    $svc = app(AccountingReportService::class);
    expect($svc->getBalanceSheet(null, Carbon::today())['is_balanced'])->toBeTrue()
        ->and($svc->getBalanceSheet($yayasan->id, Carbon::today())['is_balanced'])->toBeTrue()
        ->and($svc->getBalanceSheet($tkit->id, Carbon::today())['is_balanced'])->toBeTrue();

    // Unit Recap + Accounting endpoints render & export cleanly
    $this->actingAs($dessy)->get(route('reports.unit-recap'))->assertOk()->assertSee('YAYASAN');
    $this->actingAs($dessy)->get(route('reports.unit-recap.excel'))->assertOk();
    $this->actingAs($dessy)->get(route('reports.unit-recap.pdf'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.general-ledger'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.general-ledger.excel'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.general-ledger.pdf'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.balance-sheet'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.balance-sheet.excel'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.balance-sheet.pdf'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.receivables'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.receivables.excel'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.petty-cash'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.cash-transactions'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.journals'))->assertOk();
    $this->actingAs($dessy)->get(route('accounting.coa'))->assertOk();

    // Custom COA creation
    $this->actingAs($dessy)
        ->post(route('accounting.coa.store'), [
            'code' => '4999',
            'name' => 'Pendapatan Uji Coba',
            'type' => CoaType::REVENUE->value,
        ])
        ->assertRedirect();

    // Unit admin cannot invoke manage-accounting write operations
    $this->actingAs($tkAdmin)->post(route('accounting.coa.store'), ['code' => '4888', 'name' => 'Blocked', 'type' => CoaType::REVENUE->value])->assertForbidden();
    $this->actingAs($tkAdmin)->post(route('accounting.journals.store'), ['entry_date' => now()->toDateString(), 'description' => 'Blocked', 'lines' => []])->assertForbidden();
});

it('integrates multi-category per-student billing with auto-nominal, combined invoice PDF, direct settlement, and hides paid invoices everywhere', function () {
    $dessy = User::where('email', 'dessy@sitrobbani.sch.id')->firstOrFail();
    $sdit = Unit::where('code', 'SDIT')->firstOrFail();
    $ay = AcademicYear::getActive();
    $student = Student::withoutGlobalScope('unit_scope')
        ->where('unit_id', $sdit->id)
        ->whereDoesntHave('studentDiscounts')
        ->first()
        ?? Student::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();

    // Ensure clean starting state for this student
    Invoice::withoutGlobalScope('unit_scope')->where('student_id', $student->id)->delete();

    $sppComp = FeeComponent::withoutGlobalScope('unit_scope')
        ->where('unit_id', $sdit->id)
        ->where('billing_type', BillingType::MONTHLY)
        ->firstOrFail();

    $otherCat = FeeCategory::where('code', 'LAINNYA')->firstOrFail();
    $cateringComp = FeeComponent::create([
        'unit_id' => $sdit->id,
        'academic_year_id' => $ay->id,
        'fee_category_id' => $otherCat->id,
        'code' => 'CATERING-INT',
        'name' => 'Catering Test Terintegrasi',
        'billing_type' => BillingType::MONTHLY,
        'default_amount' => 180000,
        'is_active' => true,
    ]);

    // Pre-issue 1 open SPP invoice (to test anti-duplicate linking!)
    $preOpenInv = Invoice::create([
        'unit_id' => $sdit->id,
        'student_id' => $student->id,
        'fee_component_id' => $sppComp->id,
        'fee_category_id' => $sppComp->fee_category_id,
        'academic_year_id' => $ay->id,
        'invoice_number' => 'INV-PRE-MULTI-001',
        'billing_month' => 12,
        'billing_year' => 2026,
        'due_date' => '2026-12-10',
        'gross_amount' => 425000,
        'discount_amount' => 0,
        'net_amount' => 425000,
        'paid_amount' => 0,
        'status' => InvoiceStatus::UNPAID,
        'created_by' => $dessy->id,
    ]);

    // 1. JSON context returns biodata, existing open invoice, and auto-calculated component nominal
    $ctxRes = $this->actingAs($dessy)
        ->getJson(route('invoices.student-context', [
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'month' => 12,
            'year' => 2026,
        ]))
        ->assertOk()
        ->assertJsonPath('student.id', $student->id)
        ->assertJsonPath('total_open_arrears', 425000);

    $componentsJson = collect($ctxRes->json('components'));
    $cateringCtx = $componentsJson->firstWhere('id', $cateringComp->id);
    $sppCtx = $componentsJson->firstWhere('id', $sppComp->id);
    expect($cateringCtx['auto_amount'])->toBe(180000)
        ->and($sppCtx['open_invoice_id'])->toBe($preOpenInv->id)
        ->and($sppCtx['is_paid_for_period'])->toBeFalse();

    // 2. Save multi-category invoice bundle (reuses open SPP + creates Catering + custom item) & download Combined PDF
    $this->actingAs($dessy)
        ->post(route('invoices.store-multi-item'), [
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'billing_month' => 12,
            'billing_year' => 2026,
            'action_mode' => 'invoice',
            'notes' => 'Tagihan gabungan Desember',
            'rows' => [
                ['existing_invoice_id' => $preOpenInv->id, 'amount' => 425000],
                ['fee_component_id' => $cateringComp->id, 'fee_category_id' => $otherCat->id, 'amount' => 180000],
                ['custom_title' => 'Ekskul Memanah Terintegrasi', 'fee_category_id' => $otherCat->id, 'amount' => 50000],
            ],
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('generated_bundle_student_id', $student->id)
        ->assertRedirect();

    $openInvoices = Invoice::withoutGlobalScope('unit_scope')
        ->where('student_id', $student->id)
        ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
        ->get();

    // Must NOT duplicate $preOpenInv -> exactly 3 open invoices total
    expect($openInvoices)->toHaveCount(3)
        ->and((int) $openInvoices->sum('net_amount'))->toBe(655000);

    // Combined PDF renders cleanly
    $this->actingAs($dessy)->get(route('invoices.student-bundle-pdf', $student))->assertOk();

    // Default invoices.index & students.show display open invoices
    $this->actingAs($dessy)
        ->get(route('invoices.index', ['unit_id' => $sdit->id]))
        ->assertOk()
        ->assertSee('INV-PRE-MULTI-001');

    // 3. Process direct multi-category payment in one click ('pay_now')
    $cashSdit = CashAccount::withoutGlobalScope('unit_scope')->where('unit_id', $sdit->id)->firstOrFail();
    $cashBefore = (int) $cashSdit->current_balance;

    $rowsToPay = $openInvoices->map(fn (Invoice $inv) => [
        'existing_invoice_id' => $inv->id,
        'amount' => $inv->remaining_amount,
    ])->values()->all();

    $this->actingAs($dessy)
        ->post(route('invoices.store-multi-item'), [
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'billing_month' => 12,
            'billing_year' => 2026,
            'action_mode' => 'pay_now',
            'cash_account_id' => $cashSdit->id,
            'payment_method' => 'cash',
            'rows' => $rowsToPay,
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect((int) $cashSdit->fresh()->current_balance)->toBe($cashBefore + 655000);

    // 4. Paid bills MUST disappear from active student bills across ALL screens!
    $ctxAfter = $this->actingAs($dessy)
        ->getJson(route('invoices.student-context', [
            'student_id' => $student->id,
            'academic_year_id' => $ay->id,
            'month' => 12,
            'year' => 2026,
        ]))
        ->assertOk()
        ->assertJsonPath('total_open_arrears', 0)
        ->assertJsonPath('open_invoices', []);

    $sppCtxAfter = collect($ctxAfter->json('components'))->firstWhere('id', $sppComp->id);
    $cateringCtxAfter = collect($ctxAfter->json('components'))->firstWhere('id', $cateringComp->id);
    expect($sppCtxAfter['is_paid_for_period'])->toBeTrue()
        ->and($cateringCtxAfter['is_paid_for_period'])->toBeTrue();

    // Paid invoice is gone from default Tagihan Siswa (/invoices)
    $this->actingAs($dessy)
        ->get(route('invoices.index', ['unit_id' => $sdit->id]))
        ->assertOk()
        ->assertDontSee('INV-PRE-MULTI-001');

    // Still accessible when explicitly filtering status=paid
    $this->actingAs($dessy)
        ->get(route('invoices.index', ['unit_id' => $sdit->id, 'status' => 'paid']))
        ->assertOk()
        ->assertSee('INV-PRE-MULTI-001');

    // Paid invoice disappears from Student Detail active bills & Cashier shows zero arrears
    $this->actingAs($dessy)
        ->get(route('students.show', $student))
        ->assertOk()
        ->assertSee('Tagihan Siswa Belum Dibayar (0 Item)')
        ->assertSee('Tidak ada tagihan yang belum dibayar');

    $this->actingAs($dessy)
        ->get(route('payments.cashier', ['student_id' => $student->id]))
        ->assertOk()
        ->assertSee('Tidak Ada Tunggakan');

    // Consolidated Balance Sheet stays 100% balanced
    expect(app(AccountingReportService::class)->getBalanceSheet(null, Carbon::today())['is_balanced'])->toBeTrue();
});

it('imports legacy student savings cleanly and idempotently from an SQL dump file without requiring a second live database', function () {
    $student = Student::withoutGlobalScope('unit_scope')->firstOrFail();
    $cashBefore = (int) CashAccount::withoutGlobalScope('unit_scope')->sum('current_balance');

    $tmpSql = tempnam(sys_get_temp_dir(), 'legacy_arsi_').'.sql';
    $sql = <<<SQL
INSERT INTO `spa_students` (`student_id`, `student_name`, `student_number`) VALUES
(9901, 'Test Siswa Dump', '{$student->nis}');

INSERT INTO `spa_payments` (`payment_id`, `payment_method`, `payment_channel`) VALUES
(8801, 'TN', 'Tunai');

INSERT INTO `spa_savings` (`unit_id`, `saving_id`, `student_id`, `payment_id`, `reference`, `depositor`, `description`, `amount_total`, `amount_current`, `amount_end`, `category`, `note`, `created_at`) VALUES
(2, 7701, 9901, 8801, 'CR-TEST-SQL-001', 'Wali Test, A.Md', 'Setoran Awal, Test (SQL)', 250000, 0, 250000, 'CR', 'Migrasi test SQL', '2025-05-10 09:00:00');
SQL;
    file_put_contents($tmpSql, $sql);

    try {
        $this->artisan('smartkas:import-legacy-savings', ['--source-file' => $tmpSql])
            ->assertExitCode(0);

        expect((int) $student->fresh()->savings_balance)->toBe(250000)
            ->and(StudentSavingsTransaction::withoutGlobalScope('unit_scope')->where('reference_number', 'CR-TEST-SQL-001')->exists())->toBeTrue()
            ->and((int) CashAccount::withoutGlobalScope('unit_scope')->sum('current_balance'))->toBe($cashBefore + 250000)
            ->and(app(AccountingReportService::class)->getBalanceSheet(null, Carbon::today())['is_balanced'])->toBeTrue();

        // Second run must be idempotent
        $this->artisan('smartkas:import-legacy-savings', ['--source-file' => $tmpSql])
            ->assertExitCode(0);

        expect((int) $student->fresh()->savings_balance)->toBe(250000)
            ->and((int) CashAccount::withoutGlobalScope('unit_scope')->sum('current_balance'))->toBe($cashBefore + 250000);
    } finally {
        @unlink($tmpSql);
    }
});
