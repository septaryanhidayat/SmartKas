<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CashAccountType;
use App\Enums\CoaType;
use App\Enums\NormalBalance;
use App\Enums\TpaPackageType;
use App\Enums\UnitCode;
use App\Enums\UserRole;
use App\Models\CashAccount;
use App\Models\CoaAccount;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeComponent;
use App\Models\Invoice;
use App\Models\TpaBilling;
use App\Models\TpaEnrollment;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AccountingInitializerService
{
    /**
     * Ensure all default COA accounts, fee categories, permissions, settings,
     * Yayasan standalone cash accounts, and category mappings exist idempotently.
     */
    public function ensureDefaults(): void
    {
        $this->ensureSettings();
        $this->ensurePermissions();
        $coaByCode = $this->ensureCoaAccounts();
        $catByCode = $this->ensureFeeCategories($coaByCode);
        $this->mapExistingFeeComponentsAndInvoices($catByCode);
        $this->mapExistingExpenseCategories($coaByCode);
        $this->ensureYayasanCashAccounts();
        $this->backfillExistingTpaRecords($catByCode);
    }

    protected function ensureSettings(): void
    {
        if (! Schema::hasTable('app_settings')) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (AppSettingService::DEFAULTS as $key => $meta) {
            $rows[] = [
                'key' => $key,
                'value' => $meta['value'],
                'group' => $meta['group'],
                'type' => $meta['type'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::table('app_settings')->insertOrIgnore($rows);
        app(AppSettingService::class)->clearCache();
    }

    protected function ensurePermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $newPermissions = [
            'manage-categories',
            'manage-savings',
            'manage-tpa',
            'view-accounting',
            'manage-accounting',
        ];

        foreach (array_merge($newPermissions, ['generate-invoices', 'submit-expense']) as $permName) {
            Permission::firstOrCreate(['name' => $permName]);
        }

        $superadmin = Role::where('name', UserRole::SUPERADMIN->value)->first();
        if ($superadmin) {
            $superadmin->syncPermissions(Permission::all());
        }

        $treasurer = Role::where('name', UserRole::TREASURER->value)->first();
        if ($treasurer) {
            $treasurer->givePermissionTo([
                'generate-invoices',
                'submit-expense',
                'manage-categories',
                'manage-savings',
                'manage-tpa',
                'view-accounting',
                'manage-accounting',
            ]);
        }

        $principal = Role::where('name', UserRole::PRINCIPAL->value)->first();
        if ($principal) {
            $principal->givePermissionTo(['view-accounting']);
        }

        $financeAdmin = Role::where('name', UserRole::FINANCE_ADMIN->value)->first();
        if ($financeAdmin) {
            $financeAdmin->givePermissionTo([
                'manage-categories',
                'manage-savings',
                'manage-tpa',
                'view-accounting',
            ]);
        }
    }

    /**
     * @return array<string, CoaAccount>
     */
    public function ensureCoaAccounts(): array
    {
        if (! Schema::hasTable('coa_accounts')) {
            return [];
        }

        $definitions = [
            // 1xxx Aset
            ['code' => '1101', 'name' => 'Kas Tunai (Kasir & Brankas)', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1102', 'name' => 'Kas di Bank (Rekening Yayasan & Unit)', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1103', 'name' => 'Kas Kecil (Petty Cash)', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1110', 'name' => 'Piutang Tagihan Siswa (SPP & Pendidikan)', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1111', 'name' => 'Piutang Umum & Pihak Lain', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1120', 'name' => 'Uang Muka / Panjar Kegiatan', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '1201', 'name' => 'Aset Tetap (Tanah, Gedung & Inventaris)', 'type' => CoaType::ASSET, 'normal' => NormalBalance::DEBIT, 'system' => false],
            ['code' => '1209', 'name' => 'Akumulasi Penyusutan Aset Tetap', 'type' => CoaType::ASSET, 'normal' => NormalBalance::CREDIT, 'system' => false],

            // 2xxx Kewajiban
            ['code' => '2101', 'name' => 'Dana Titipan Tabungan Siswa', 'type' => CoaType::LIABILITY, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '2102', 'name' => 'Hutang Operasional & Kewajiban Lancar', 'type' => CoaType::LIABILITY, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '2103', 'name' => 'Pendapatan Diterima di Muka', 'type' => CoaType::LIABILITY, 'normal' => NormalBalance::CREDIT, 'system' => false],

            // 3xxx Aset Neto / Ekuitas
            ['code' => '3101', 'name' => 'Aset Neto Tidak Terikat (Saldo Yayasan)', 'type' => CoaType::NET_ASSET, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '3102', 'name' => 'Aset Neto Terikat (Dana Wakaf & Hibah Khusus)', 'type' => CoaType::NET_ASSET, 'normal' => NormalBalance::CREDIT, 'system' => false],
            ['code' => '3109', 'name' => 'Mutasi Dana Antar Unit (RK Yayasan)', 'type' => CoaType::NET_ASSET, 'normal' => NormalBalance::CREDIT, 'system' => true],

            // 4xxx Pendapatan
            ['code' => '4101', 'name' => 'Pendapatan SPP & Pendidikan Rutin', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4102', 'name' => 'Pendapatan Uang Pangkal, Gedung & Daftar Ulang', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4103', 'name' => 'Pendapatan Katering, Seragam & Ekstrakurikuler', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4104', 'name' => 'Pendapatan Taman Penitipan Anak (TPA)', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4105', 'name' => 'Pendapatan Tagihan Bebas & Kegiatan Siswa', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4201', 'name' => 'Pendapatan Dana BOS / Bantuan Pemerintah', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4202', 'name' => 'Pendapatan Donasi, Infaq, Zakat & Wakaf', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],
            ['code' => '4203', 'name' => 'Pendapatan Unit Usaha / Sewa / Non-Siswa Lainnya', 'type' => CoaType::REVENUE, 'normal' => NormalBalance::CREDIT, 'system' => true],

            // 5xxx Beban
            ['code' => '5101', 'name' => 'Beban Gaji, Honor & Tunjangan SDM', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5102', 'name' => 'Beban Listrik, Air, Internet & Utilitas', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5103', 'name' => 'Beban ATK & Perlengkapan Kantor', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5104', 'name' => 'Beban Kegiatan Siswa, PHBI & Outing', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5105', 'name' => 'Beban Pemeliharaan Gedung & Sarpras', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5106', 'name' => 'Beban Konsumsi, Rapat & Pelatihan', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
            ['code' => '5107', 'name' => 'Beban Operasional Umum & Kas Kecil', 'type' => CoaType::EXPENSE, 'normal' => NormalBalance::DEBIT, 'system' => true],
        ];

        $map = [];
        foreach ($definitions as $def) {
            $account = CoaAccount::withTrashed()->firstOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'type' => $def['type'],
                    'normal_balance' => $def['normal'],
                    'is_system' => $def['system'],
                    'is_active' => true,
                ]
            );
            if ($account->trashed()) {
                $account->restore();
            }
            $map[$def['code']] = $account;
        }

        return $map;
    }

    /**
     * @param  array<string, CoaAccount>  $coaByCode
     * @return array<string, FeeCategory>
     */
    public function ensureFeeCategories(array $coaByCode): array
    {
        if (! Schema::hasTable('fee_categories')) {
            return [];
        }

        $categories = [
            ['code' => 'SPP', 'name' => 'SPP / Pendidikan Bulanan', 'coa' => '4101', 'sort' => 1],
            ['code' => 'UANG_PANGKAL', 'name' => 'Uang Pangkal & Gedung', 'coa' => '4102', 'sort' => 2],
            ['code' => 'DAFTAR_ULANG', 'name' => 'Daftar Ulang Tahunan', 'coa' => '4102', 'sort' => 3],
            ['code' => 'SERAGAM', 'name' => 'Seragam & Perlengkapan', 'coa' => '4103', 'sort' => 4],
            ['code' => 'KATERING', 'name' => 'Katering & Konsumsi Siswa', 'coa' => '4103', 'sort' => 5],
            ['code' => 'EKSKUL', 'name' => 'Ekstrakurikuler', 'coa' => '4103', 'sort' => 6],
            ['code' => 'TPA', 'name' => 'Taman Penitipan Anak (TPA)', 'coa' => '4104', 'sort' => 7],
            ['code' => 'KEGIATAN', 'name' => 'Kegiatan, Ujian & Outing', 'coa' => '4105', 'sort' => 8],
            ['code' => 'LAINNYA', 'name' => 'Tagihan Bebas & Lainnya', 'coa' => '4105', 'sort' => 9],
        ];

        $map = [];
        foreach ($categories as $cat) {
            $record = FeeCategory::withTrashed()->firstOrCreate(
                ['code' => $cat['code']],
                [
                    'name' => $cat['name'],
                    'coa_account_id' => $coaByCode[$cat['coa']]->id ?? null,
                    'sort_order' => $cat['sort'],
                    'is_active' => true,
                ]
            );
            if ($record->trashed()) {
                $record->restore();
            }
            $map[$cat['code']] = $record;
        }

        return $map;
    }

    /**
     * @param  array<string, FeeCategory>  $catByCode
     */
    protected function mapExistingFeeComponentsAndInvoices(array $catByCode): void
    {
        if (empty($catByCode) || ! Schema::hasTable('fee_components')) {
            return;
        }

        $components = FeeComponent::withoutGlobalScope('unit_scope')
            ->whereNull('fee_category_id')
            ->get();

        foreach ($components as $comp) {
            $catCode = $this->inferCategoryCode($comp->code.' '.$comp->name);
            $catId = $catByCode[$catCode]->id ?? $catByCode['LAINNYA']->id;
            $comp->update(['fee_category_id' => $catId]);
        }

        // Sync invoices.fee_category_id from their fee_component where missing
        $driver = DB::getDriverName();
        if ($driver === 'mysql') {
            DB::statement('
                UPDATE invoices i
                INNER JOIN fee_components fc ON fc.id = i.fee_component_id
                SET i.fee_category_id = fc.fee_category_id
                WHERE i.fee_category_id IS NULL AND fc.fee_category_id IS NOT NULL
            ');
        } else {
            $unmapped = Invoice::withoutGlobalScope('unit_scope')
                ->whereNull('fee_category_id')
                ->whereNotNull('fee_component_id')
                ->with(['feeComponent' => fn ($q) => $q->withoutGlobalScope('unit_scope')->withTrashed()])
                ->get();

            foreach ($unmapped as $inv) {
                if ($inv->feeComponent?->fee_category_id) {
                    $inv->update(['fee_category_id' => $inv->feeComponent->fee_category_id]);
                }
            }
        }
    }

    public function inferCategoryCode(string $haystack): string
    {
        $upper = strtoupper($haystack);

        return match (true) {
            str_contains($upper, 'TPA') => 'TPA',
            (bool) preg_match('/CATERING|KATERING|CS\w+|CTG/', $upper) => 'KATERING',
            (bool) preg_match('/EKSKUL|FUTSAL|MEMANAH|CODING|RENANG/', $upper) => 'EKSKUL',
            (bool) preg_match('/SERAGAM|SRGM|SGM|CELANA/', $upper) => 'SERAGAM',
            (bool) preg_match('/DAFTAR|UDU|DU\d|UANGPENDIDIKAN/', $upper) => 'DAFTAR_ULANG',
            (bool) preg_match('/PANGKAL|GEDUNG|\bUP\b|UP2|UBT/', $upper) => 'UANG_PANGKAL',
            (bool) preg_match('/UJIAN|USG|KEGIATAN|OUTING|WISUDA|STUDY/', $upper) => 'KEGIATAN',
            (bool) preg_match('/SPP|SUMBANGAN|PENDAMPING|UGP/', $upper) => 'SPP',
            default => 'LAINNYA',
        };
    }

    /**
     * @param  array<string, CoaAccount>  $coaByCode
     */
    protected function mapExistingExpenseCategories(array $coaByCode): void
    {
        if (empty($coaByCode) || ! Schema::hasTable('expense_categories')) {
            return;
        }

        $codeMap = [
            'GAJI_HONOR' => '5101',
            'LISTRIK_AIR_WIFI' => '5102',
            'ATK_OPERASIONAL' => '5103',
            'KEGIATAN_SISWA' => '5104',
            'PEMELIHARAAN' => '5105',
            'KONSUMSI' => '5106',
            'PETTY_CASH_TOPUP' => '5107',
        ];

        $categories = ExpenseCategory::whereNull('coa_account_id')->get();
        foreach ($categories as $cat) {
            $coaCode = $codeMap[$cat->code] ?? '5107';
            $cat->update(['coa_account_id' => $coaByCode[$coaCode]->id ?? null]);
        }
    }

    protected function ensureYayasanCashAccounts(): void
    {
        if (! Schema::hasTable('units') || ! Schema::hasTable('cash_accounts')) {
            return;
        }

        $yayasan = Unit::where('code', UnitCode::YAYASAN)->first();
        if ($yayasan) {
            $hasOwnCash = CashAccount::withoutGlobalScope('unit_scope')
                ->where('unit_id', $yayasan->id)
                ->exists();

            if (! $hasOwnCash) {
                CashAccount::create([
                    'unit_id' => $yayasan->id,
                    'name' => 'Kas Operasional Yayasan (Mandiri)',
                    'type' => CashAccountType::CASH,
                    'current_balance' => 0,
                    'is_active' => true,
                    'show_on_invoice' => false,
                ]);

                CashAccount::create([
                    'unit_id' => $yayasan->id,
                    'name' => 'Petty Cash Kantor Yayasan',
                    'type' => CashAccountType::PETTY_CASH,
                    'current_balance' => 0,
                    'is_active' => true,
                    'show_on_invoice' => false,
                ]);
            }
        }

        // Fill default account_holder for bank accounts missing it
        $foundationName = app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan');
        CashAccount::withoutGlobalScope('unit_scope')
            ->where('type', CashAccountType::BANK)
            ->whereNull('account_holder')
            ->update(['account_holder' => $foundationName]);
    }

    /**
     * @param  array<string, FeeCategory>  $catByCode
     */
    protected function backfillExistingTpaRecords(array $catByCode): void
    {
        if (! Schema::hasTable('tpa_enrollments') || ! Schema::hasTable('tpa_billings') || empty($catByCode['TPA'])) {
            return;
        }

        if (TpaBilling::withoutGlobalScope('unit_scope')->exists()) {
            return;
        }

        $tpaCatId = $catByCode['TPA']->id;
        $tpaInvoices = Invoice::withoutGlobalScope('unit_scope')
            ->where('fee_category_id', $tpaCatId)
            ->with(['feeComponent' => fn ($q) => $q->withoutGlobalScope('unit_scope')->withTrashed()])
            ->orderBy('due_date')
            ->get();

        foreach ($tpaInvoices as $inv) {
            $compName = strtolower((string) ($inv->feeComponent?->name ?? $inv->custom_title ?? ''));
            $pkgType = match (true) {
                str_contains($compName, 'setengah') || str_contains($compName, 'half') => TpaPackageType::HALF_DAY,
                str_contains($compName, 'harian') => TpaPackageType::DAILY,
                str_contains($compName, 'full') => TpaPackageType::FULL_DAY,
                default => TpaPackageType::CUSTOM,
            };

            $enrollment = TpaEnrollment::withoutGlobalScope('unit_scope')->firstOrCreate(
                ['student_id' => $inv->student_id],
                [
                    'unit_id' => $inv->unit_id,
                    'package_type' => $pkgType,
                    'package_name' => $inv->feeComponent?->name ?? 'Peserta TPA',
                    'default_monthly_fee' => (int) $inv->gross_amount,
                    'daily_rate' => $pkgType === TpaPackageType::HALF_DAY ? 25000 : 50000,
                    'joined_at' => $inv->due_date?->toDateString() ?? now()->toDateString(),
                    'is_active' => true,
                ]
            );

            TpaBilling::create([
                'tpa_enrollment_id' => $enrollment->id,
                'unit_id' => $inv->unit_id,
                'student_id' => $inv->student_id,
                'invoice_id' => $inv->id,
                'billing_month' => $inv->billing_month ?: (int) ($inv->due_date?->month ?? now()->month),
                'billing_year' => $inv->billing_year ?: (int) ($inv->due_date?->year ?? now()->year),
                'package_type' => $pkgType,
                'base_fee' => (int) $inv->gross_amount,
                'discount_amount' => (int) $inv->discount_amount,
                'total_amount' => (int) $inv->net_amount,
                'notes' => $inv->notes,
                'created_by' => $inv->created_by,
            ]);
        }
    }
}
