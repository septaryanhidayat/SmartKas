<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\BillingType;
use App\Enums\CoaType;
use App\Models\AcademicYear;
use App\Models\CoaAccount;
use App\Models\ExpenseCategory;
use App\Models\FeeCategory;
use App\Models\FeeComponent;
use App\Models\Unit;
use App\Services\AccountingInitializerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        protected AccountingInitializerService $initializer
    ) {}

    public function index(Request $request): View
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'), 403);

        $this->initializer->ensureCoaAccounts();
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $activeTab = (string) $request->query('tab', 'fee_categories');

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $academicYears = AcademicYear::orderByDesc('is_active')->orderByDesc('start_date')->get();

        $feeCategories = FeeCategory::with(['unit', 'coaAccount'])
            ->withCount(['feeComponents', 'invoices'])
            ->visibleForUnit($user->unit_id)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $feeComponents = FeeComponent::with(['unit', 'academicYear', 'feeCategory'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->orderBy('unit_id')
            ->orderBy('name')
            ->get();

        $expenseCategories = ExpenseCategory::with(['coaAccount', 'unit'])
            ->withCount('expenseRequests')
            ->orderBy('name')
            ->get();

        $revenueCoas = CoaAccount::where('type', CoaType::REVENUE)->where('is_active', true)->orderBy('code')->get();
        $expenseCoas = CoaAccount::where('type', CoaType::EXPENSE)->where('is_active', true)->orderBy('code')->get();

        return view('categories.index', compact(
            'activeTab',
            'units',
            'unitId',
            'academicYears',
            'feeCategories',
            'feeComponents',
            'expenseCategories',
            'revenueCoas',
            'expenseCoas'
        ));
    }

    public function storeFeeCategory(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:30'],
            'unit_id' => ['nullable', 'exists:units,id'],
            'coa_account_id' => ['nullable', 'exists:coa_accounts,id'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $user = auth()->user();
        $unitId = $user->unit_id ?: (! empty($validated['unit_id']) ? (int) $validated['unit_id'] : null);
        $rawCode = trim((string) (($validated['code'] ?? null) ?: Str::upper(Str::slug($validated['name'], '_'))));
        $baseCode = Str::substr(preg_replace('/[^A-Z0-9_]/', '', strtoupper($rawCode)) ?: 'KAT', 0, 24);
        $code = $baseCode;
        $i = 2;
        while (FeeCategory::withTrashed()->where('code', $code)->exists()) {
            $code = Str::substr($baseCode, 0, 20).'_'.$i;
            $i++;
        }

        $defaultRevId = CoaAccount::where('code', '4105')->value('id');

        FeeCategory::create([
            'unit_id' => $unitId,
            'coa_account_id' => $validated['coa_account_id'] ?? $defaultRevId,
            'code' => $code,
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) FeeCategory::max('sort_order') + 1,
            'is_active' => true,
        ]);

        return back()->with('success', "Kategori tagihan/tunggakan \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function updateFeeCategory(Request $request, FeeCategory $feeCategory): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'coa_account_id' => ['nullable', 'exists:coa_accounts,id'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $feeCategory->update([
            'name' => trim($validated['name']),
            'coa_account_id' => $validated['coa_account_id'] ?? $feeCategory->coa_account_id,
            'description' => $validated['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Kategori \"{$feeCategory->name}\" berhasil diperbarui.");
    }

    public function storeFeeComponent(Request $request): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-fee-components'), 403);

        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'academic_year_id' => ['required', 'exists:academic_years,id'],
            'fee_category_id' => ['required', 'exists:fee_categories,id'],
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:30'],
            'billing_type' => ['required', 'string'],
            'default_amount' => ['required', 'integer', 'min:0'],
        ]);

        abort_unless(auth()->user()->canAccessUnit((int) $validated['unit_id']), 403);

        $code = strtoupper(trim((string) ($validated['code'] ?: Str::slug($validated['name'], '-'))));
        $code = Str::substr($code, 0, 30);

        FeeComponent::create([
            'unit_id' => (int) $validated['unit_id'],
            'academic_year_id' => (int) $validated['academic_year_id'],
            'fee_category_id' => (int) $validated['fee_category_id'],
            'code' => $code,
            'name' => trim($validated['name']),
            'billing_type' => BillingType::from($validated['billing_type']),
            'default_amount' => (int) $validated['default_amount'],
            'is_active' => true,
        ]);

        return back()->with('success', "Komponen biaya \"{$validated['name']}\" berhasil dibuat.");
    }

    public function updateFeeComponent(Request $request, FeeComponent $feeComponent): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-fee-components'), 403);
        abort_unless(auth()->user()->canAccessUnit((int) $feeComponent->unit_id), 403);

        $validated = $request->validate([
            'fee_category_id' => ['nullable', 'exists:fee_categories,id'],
            'name' => ['required', 'string', 'max:100'],
            'default_amount' => ['required', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $feeComponent->update([
            'fee_category_id' => $validated['fee_category_id'] ?? $feeComponent->fee_category_id,
            'name' => trim($validated['name']),
            'default_amount' => (int) $validated['default_amount'],
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Komponen biaya \"{$feeComponent->name}\" berhasil diperbarui.");
    }

    public function storeExpenseCategory(Request $request): RedirectResponse
    {
        abort_unless(
            auth()->user()->can('manage-categories') || auth()->user()->can('submit-expense') || auth()->user()->can('manage-settings'),
            403
        );

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:30'],
            'coa_account_id' => ['nullable', 'exists:coa_accounts,id'],
        ]);

        $rawCode = trim((string) (($validated['code'] ?? null) ?: Str::upper(Str::slug($validated['name'], '_'))));
        $baseCode = Str::substr(preg_replace('/[^A-Z0-9_]/', '', strtoupper($rawCode)) ?: 'BIAYA', 0, 24);
        $code = $baseCode;
        $i = 2;
        while (ExpenseCategory::withTrashed()->where('code', $code)->exists()) {
            $code = Str::substr($baseCode, 0, 20).'_'.$i;
            $i++;
        }

        $defaultExpCoaId = CoaAccount::where('code', '5107')->value('id');

        ExpenseCategory::create([
            'unit_id' => auth()->user()->unit_id,
            'coa_account_id' => $validated['coa_account_id'] ?? $defaultExpCoaId,
            'code' => $code,
            'name' => trim($validated['name']),
            'is_active' => true,
        ]);

        return back()->with('success', "Kategori biaya belanja \"{$validated['name']}\" berhasil ditambahkan dan siap dipilih.");
    }

    public function updateExpenseCategory(Request $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        abort_unless(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'), 403);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'coa_account_id' => ['nullable', 'exists:coa_accounts,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $expenseCategory->update([
            'name' => trim($validated['name']),
            'coa_account_id' => $validated['coa_account_id'] ?? $expenseCategory->coa_account_id,
            'is_active' => $request->boolean('is_active'),
        ]);

        return back()->with('success', "Kategori biaya \"{$expenseCategory->name}\" berhasil diperbarui.");
    }
}
