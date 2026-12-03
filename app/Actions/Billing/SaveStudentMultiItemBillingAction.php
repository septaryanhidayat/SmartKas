<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Actions\Payment\RecordStudentPaymentAction;
use App\Enums\BillingType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\AcademicYear;
use App\Models\FeeCategory;
use App\Models\FeeComponent;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaveStudentMultiItemBillingAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService,
        protected RecordStudentPaymentAction $paymentAction
    ) {}

    /**
     * Save multi-category / multi-component bills for a single student cleanly without duplicates,
     * and optionally settle all items immediately in one integrated Payment transaction.
     *
     * @param  array<array{
     *     existing_invoice_id?: ?int,
     *     fee_component_id?: ?int,
     *     fee_category_id?: ?int,
     *     custom_title?: ?string,
     *     amount: int,
     *     notes?: ?string
     * }>  $rows
     * @return array{invoices: Collection<int, Invoice>, payment: ?Payment}
     */
    public function execute(
        int $studentId,
        int $academicYearId,
        int $billingMonth,
        int $billingYear,
        array $rows,
        string $actionMode = 'invoice', // 'invoice' | 'pay_now'
        ?Carbon $dueDate = null,
        ?string $defaultNotes = null,
        ?int $cashAccountId = null,
        ?PaymentMethod $paymentMethod = null,
        ?Carbon $paymentDate = null,
        ?string $referenceNumber = null,
        ?int $createdByUserId = null
    ): array {
        if (empty($rows)) {
            throw new InvalidArgumentException('Minimal harus mengisi 1 baris rincian tagihan.');
        }

        $student = Student::withoutGlobalScope('unit_scope')
            ->withTrashed()
            ->with(['unit', 'studentDiscounts.discount'])
            ->findOrFail($studentId);

        $ay = AcademicYear::findOrFail($academicYearId);
        $due = $dueDate ?? Carbon::create($billingYear, $billingMonth, max(1, min(28, (int) app_setting('default_due_day', '10'))));
        $txDate = $paymentDate ?? Carbon::now();
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;

        $this->closingPeriodService->ensurePeriodIsOpen($student->unit_id, $actionMode === 'pay_now' ? $txDate : Carbon::now());

        $resultInvoices = collect();
        $payment = null;

        DB::transaction(function () use (
            $student,
            $ay,
            $billingMonth,
            $billingYear,
            $rows,
            $actionMode,
            $due,
            $defaultNotes,
            $cashAccountId,
            $paymentMethod,
            $txDate,
            $referenceNumber,
            $creatorId,
            &$resultInvoices,
            &$payment
        ): void {
            $invPrefix = strtoupper(trim((string) app_setting('invoice_prefix', 'INV')) ?: 'INV');
            $prefix = sprintf('%s/%s/%04d%02d', $invPrefix, $student->unit->code->value, $billingYear, $billingMonth);
            $sequence = Invoice::query()
                ->withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('invoice_number', 'like', "{$prefix}%")
                ->count();

            $defaultCategoryId = FeeCategory::where('code', 'LAINNYA')->value('id');
            $allocationsByInvoiceId = [];
            $consumedInvoiceIds = [];

            foreach ($rows as $row) {
                $existingInvoiceId = ! empty($row['existing_invoice_id']) ? (int) $row['existing_invoice_id'] : null;
                $feeComponentId = ! empty($row['fee_component_id']) ? (int) $row['fee_component_id'] : null;
                $feeCategoryId = ! empty($row['fee_category_id']) ? (int) $row['fee_category_id'] : null;
                $customTitle = isset($row['custom_title']) ? trim((string) $row['custom_title']) : '';
                $amount = max(0, (int) ($row['amount'] ?? 0));
                $lineNotes = isset($row['notes']) && trim((string) $row['notes']) !== '' ? trim((string) $row['notes']) : $defaultNotes;

                if ($amount <= 0 && ! $feeComponentId && ! $existingInvoiceId) {
                    continue;
                }

                // 1. Reuse explicitly selected open invoice
                if ($existingInvoiceId) {
                    $inv = Invoice::query()
                        ->withoutGlobalScope('unit_scope')
                        ->where('id', $existingInvoiceId)
                        ->where('student_id', $student->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    if ($inv->status === InvoiceStatus::PAID || $inv->status === InvoiceStatus::VOID) {
                        throw new DomainException("Tagihan [{$inv->invoice_number}] sudah {$inv->status->label()} dan tidak dapat diproses ulang.");
                    }

                    $payAmount = $amount > 0 ? min($amount, $inv->remaining_amount) : $inv->remaining_amount;
                    $consumedInvoiceIds[] = $inv->id;
                    $resultInvoices->push($inv);

                    if ($payAmount > 0) {
                        $allocationsByInvoiceId[$inv->id] = ($allocationsByInvoiceId[$inv->id] ?? 0) + $payAmount;
                    }

                    continue;
                }

                // 2. Selected master FeeComponent: reuse existing open invoice for same period if unbilled/unpaid, else create new
                if ($feeComponentId) {
                    $component = FeeComponent::query()
                        ->withoutGlobalScope('unit_scope')
                        ->where('id', $feeComponentId)
                        ->where('unit_id', $student->unit_id)
                        ->firstOrFail();

                    $matchingOpenQuery = Invoice::query()
                        ->withoutGlobalScope('unit_scope')
                        ->where('student_id', $student->id)
                        ->where('fee_component_id', $component->id)
                        ->whereIn('status', [InvoiceStatus::UNPAID, InvoiceStatus::PARTIAL])
                        ->when($consumedInvoiceIds !== [], fn ($q) => $q->whereNotIn('id', $consumedInvoiceIds));

                    if ($component->billing_type === BillingType::MONTHLY) {
                        $matchingOpenQuery
                            ->where('billing_month', $billingMonth)
                            ->where('billing_year', $billingYear);
                    } else {
                        $matchingOpenQuery->where('academic_year_id', $ay->id);
                    }

                    $openMatch = $matchingOpenQuery->lockForUpdate()->first();
                    if ($openMatch) {
                        $payAmount = $amount > 0 ? min($amount, $openMatch->remaining_amount) : $openMatch->remaining_amount;
                        $consumedInvoiceIds[] = $openMatch->id;
                        $resultInvoices->push($openMatch);

                        if ($payAmount > 0) {
                            $allocationsByInvoiceId[$openMatch->id] = ($allocationsByInvoiceId[$openMatch->id] ?? 0) + $payAmount;
                        }

                        continue;
                    }

                    $autoDiscount = $student->calculateDiscountFor($component, $due);
                    $expectedNet = max(0, (int) $component->default_amount - $autoDiscount);
                    $grossAmount = ($amount === $expectedNet && $autoDiscount > 0) ? (int) $component->default_amount : $amount;
                    $discountAmount = ($amount === $expectedNet && $autoDiscount > 0) ? $autoDiscount : 0;
                    $netAmount = max(0, $grossAmount - $discountAmount);

                    if ($netAmount <= 0 && $amount <= 0) {
                        throw new InvalidArgumentException("Nominal tagihan untuk komponen [{$component->name}] harus lebih dari Rp 0.");
                    }

                    $sequence++;
                    $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);
                    while (Invoice::withoutGlobalScope('unit_scope')->withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
                        $sequence++;
                        $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);
                    }

                    $inv = Invoice::create([
                        'unit_id' => $student->unit_id,
                        'student_id' => $student->id,
                        'fee_component_id' => $component->id,
                        'fee_category_id' => $feeCategoryId ?? $component->fee_category_id ?? $defaultCategoryId,
                        'academic_year_id' => $ay->id,
                        'invoice_number' => $invoiceNumber,
                        'custom_title' => $customTitle !== '' ? $customTitle : null,
                        'is_free_bill' => false,
                        'billing_month' => $component->billing_type === BillingType::MONTHLY ? $billingMonth : $billingMonth,
                        'billing_year' => $billingYear,
                        'due_date' => $due->toDateString(),
                        'gross_amount' => $grossAmount,
                        'discount_amount' => $discountAmount,
                        'net_amount' => $netAmount,
                        'paid_amount' => 0,
                        'status' => InvoiceStatus::UNPAID,
                        'notes' => $lineNotes,
                        'created_by' => $creatorId,
                    ]);

                    $this->accountingService->postInvoiceAccrual($inv, skipClosingCheck: true);

                    $consumedInvoiceIds[] = $inv->id;
                    $resultInvoices->push($inv);
                    $allocationsByInvoiceId[$inv->id] = ($allocationsByInvoiceId[$inv->id] ?? 0) + $netAmount;

                    continue;
                }

                // 3. Free-form custom item row
                if ($customTitle === '' || $amount <= 0) {
                    throw new InvalidArgumentException('Setiap baris item custom wajib mengisi Judul/Kategori dan Nominal > Rp 0.');
                }

                $sequence++;
                $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);
                while (Invoice::withoutGlobalScope('unit_scope')->withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
                    $sequence++;
                    $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);
                }

                $inv = Invoice::create([
                    'unit_id' => $student->unit_id,
                    'student_id' => $student->id,
                    'fee_component_id' => null,
                    'fee_category_id' => $feeCategoryId ?? $defaultCategoryId,
                    'academic_year_id' => $ay->id,
                    'invoice_number' => $invoiceNumber,
                    'custom_title' => $customTitle,
                    'is_free_bill' => true,
                    'billing_month' => $billingMonth,
                    'billing_year' => $billingYear,
                    'due_date' => $due->toDateString(),
                    'gross_amount' => $amount,
                    'discount_amount' => 0,
                    'net_amount' => $amount,
                    'paid_amount' => 0,
                    'status' => InvoiceStatus::UNPAID,
                    'notes' => $lineNotes ?? $customTitle,
                    'created_by' => $creatorId,
                ]);

                $this->accountingService->postInvoiceAccrual($inv, skipClosingCheck: true);

                $consumedInvoiceIds[] = $inv->id;
                $resultInvoices->push($inv);
                $allocationsByInvoiceId[$inv->id] = ($allocationsByInvoiceId[$inv->id] ?? 0) + $amount;
            }

            if ($resultInvoices->isEmpty()) {
                throw new InvalidArgumentException('Tidak ada item tagihan yang valid untuk diproses.');
            }

            // Optional integrated direct settlement ("Proses Pembayaran")
            if ($actionMode === 'pay_now') {
                if (! $cashAccountId || ! $paymentMethod) {
                    throw new InvalidArgumentException('Pilih Akun Kas/Bank dan Metode Pembayaran untuk memproses pembayaran langsung.');
                }

                $paymentItems = [];
                foreach ($allocationsByInvoiceId as $invId => $allocAmt) {
                    if ($allocAmt > 0) {
                        $paymentItems[] = [
                            'invoice_id' => $invId,
                            'amount' => $allocAmt,
                        ];
                    }
                }

                if (empty($paymentItems)) {
                    throw new InvalidArgumentException('Total nominal yang akan dibayar harus lebih dari Rp 0.');
                }

                $payment = $this->paymentAction->execute(
                    studentId: $student->id,
                    cashAccountId: $cashAccountId,
                    paymentMethod: $paymentMethod,
                    items: $paymentItems,
                    paymentDate: $txDate,
                    referenceNumber: $referenceNumber,
                    createdByUserId: $creatorId
                );
            }
        });

        return [
            'invoices' => $resultInvoices,
            'payment' => $payment,
        ];
    }
}
