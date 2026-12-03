<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Billing\CreateGeneralBillAction;
use App\Actions\Billing\PayGeneralBillAction;
use App\Enums\CoaType;
use App\Enums\GeneralBillStatus;
use App\Enums\PaymentMethod;
use App\Models\CashAccount;
use App\Models\CoaAccount;
use App\Models\GeneralBill;
use App\Models\Unit;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GeneralBillController extends Controller
{
    public function index(Request $request): View
    {
        $user = auth()->user();
        $unitId = $user->unit_id ?? ($request->query('unit_id') ? (int) $request->query('unit_id') : null);
        $status = $request->query('status');
        $search = $request->query('search');

        $units = Unit::where('is_active', true)->orderBy('id')->get();
        $cashAccounts = CashAccount::where('is_active', true)
            ->when($user->unit_id, fn ($q) => $q->where(fn ($sub) => $sub->where('unit_id', $user->unit_id)->orWhereNull('unit_id')))
            ->orderBy('unit_id')
            ->orderBy('id')
            ->get();
        $revenueCoas = CoaAccount::where('type', CoaType::REVENUE)->where('is_active', true)->orderBy('code')->get();

        $query = GeneralBill::with(['unit', 'coaAccount', 'payments'])
            ->when($unitId, fn ($q) => $q->where('unit_id', $unitId))
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search, fn ($q) => $q->where(fn ($sub) => $sub->where('bill_number', 'like', "%{$search}%")->orWhere('payer_name', 'like', "%{$search}%")->orWhere('title', 'like', "%{$search}%")))
            ->orderByDesc('bill_date')
            ->orderByDesc('id');

        $totalReceivable = (int) (clone $query)
            ->reorder()
            ->whereIn('status', [GeneralBillStatus::UNPAID, GeneralBillStatus::PARTIAL])
            ->selectRaw('COALESCE(SUM(amount - paid_amount), 0) as total')
            ->value('total');

        $bills = $query->paginate(20)->withQueryString();

        return view('general_bills.index', compact(
            'bills',
            'units',
            'cashAccounts',
            'revenueCoas',
            'unitId',
            'status',
            'search',
            'totalReceivable'
        ));
    }

    public function store(Request $request, CreateGeneralBillAction $action): RedirectResponse
    {
        $validated = $request->validate([
            'unit_id' => ['required', 'exists:units,id'],
            'payer_name' => ['required', 'string', 'max:150'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'payer_type' => ['required', 'string', 'in:umum,instansi,guru,donatur'],
            'category_name' => ['required', 'string', 'max:100'],
            'coa_account_id' => ['nullable', 'exists:coa_accounts,id'],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'bill_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date'],
            'amount' => ['required', 'integer', 'min:1000'],
            'pay_immediately' => ['nullable', 'boolean'],
            'cash_account_id' => ['required_if:pay_immediately,1', 'nullable', 'exists:cash_accounts,id'],
            'payment_method' => ['nullable', 'string'],
            'reference_number' => ['nullable', 'string', 'max:100'],
        ]);

        abort_unless(auth()->user()->canAccessUnit((int) $validated['unit_id']), 403);

        try {
            $bill = $action->execute(
                unitId: (int) $validated['unit_id'],
                payerName: $validated['payer_name'],
                categoryName: $validated['category_name'],
                title: $validated['title'],
                amount: (int) $validated['amount'],
                coaAccountId: ! empty($validated['coa_account_id']) ? (int) $validated['coa_account_id'] : null,
                payerType: $validated['payer_type'],
                payerPhone: $validated['payer_phone'] ?? null,
                description: $validated['description'] ?? null,
                billDate: ! empty($validated['bill_date']) ? Carbon::parse($validated['bill_date']) : null,
                dueDate: ! empty($validated['due_date']) ? Carbon::parse($validated['due_date']) : null,
                payImmediately: $request->boolean('pay_immediately'),
                cashAccountId: ! empty($validated['cash_account_id']) ? (int) $validated['cash_account_id'] : null,
                paymentMethod: ! empty($validated['payment_method']) ? PaymentMethod::from($validated['payment_method']) : PaymentMethod::CASH,
                referenceNumber: $validated['reference_number'] ?? null,
                createdByUserId: auth()->id()
            );

            return redirect()->route('general-bills.index')->with(
                'success',
                "Tagihan bebas [{$bill->bill_number}] berhasil dicatat ke sistem".($bill->status === GeneralBillStatus::PAID ? ' dan langsung lunas di Buku Kas Umum!' : '.')
            );
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['error' => $e->getMessage()]);
        }
    }

    public function pay(Request $request, GeneralBill $generalBill, PayGeneralBillAction $action): RedirectResponse
    {
        abort_unless(auth()->user()->canAccessUnit((int) $generalBill->unit_id), 403);

        $validated = $request->validate([
            'cash_account_id' => ['required', 'exists:cash_accounts,id'],
            'amount' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'string'],
            'payment_date' => ['nullable', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $payment = $action->execute(
                generalBillId: $generalBill->id,
                cashAccountId: (int) $validated['cash_account_id'],
                amount: (int) $validated['amount'],
                paymentMethod: PaymentMethod::from($validated['payment_method']),
                paymentDate: ! empty($validated['payment_date']) ? Carbon::parse($validated['payment_date']) : null,
                referenceNumber: $validated['reference_number'] ?? null,
                notes: $validated['notes'] ?? null,
                createdByUserId: auth()->id()
            );

            return back()->with('success', "Pembayaran [{$payment->receipt_number}] berhasil dibukukan ke Kas Umum & Jurnal Akuntansi!");
        } catch (\Throwable $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }
    }
}
