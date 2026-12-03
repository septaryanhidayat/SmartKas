<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Models\AcademicYear;
use App\Models\FeeCategory;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\Unit;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CreateFreeInvoicesAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    /**
     * Create custom free-form student invoices (uniform or per-student custom amounts).
     *
     * @param  array<array{student_id: int, amount: int, notes?: ?string}>  $items
     * @return Collection<int, Invoice>
     */
    public function execute(
        int $unitId,
        string $customTitle,
        array $items,
        ?int $feeCategoryId = null,
        ?int $academicYearId = null,
        ?int $billingMonth = null,
        ?int $billingYear = null,
        ?Carbon $dueDate = null,
        ?string $defaultNotes = null,
        ?int $createdByUserId = null
    ): Collection {
        $validItems = array_values(array_filter($items, fn (array $row) => (int) ($row['amount'] ?? 0) > 0));
        if (empty($validItems)) {
            throw new InvalidArgumentException('Minimal harus ada 1 siswa dengan nominal tagihan lebih dari Rp 0.');
        }

        $unit = Unit::findOrFail($unitId);
        $this->closingPeriodService->ensurePeriodIsOpen($unit->id, Carbon::now());

        $ayId = $academicYearId ?? AcademicYear::getActive()?->id ?? AcademicYear::orderByDesc('id')->value('id');
        $due = $dueDate ?? Carbon::now()->addDays(14);
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;
        $categoryId = $feeCategoryId ?? FeeCategory::where('code', 'LAINNYA')->value('id');

        $invPrefix = strtoupper(trim((string) app_setting('invoice_prefix', 'INV')) ?: 'INV');
        $year = $billingYear ?? Carbon::now()->year;
        $month = $billingMonth ?? Carbon::now()->month;
        $prefix = sprintf('%s/%s/%04d%02d', $invPrefix, $unit->code->value, $year, $month);

        $created = collect();

        DB::transaction(function () use (
            $unit,
            $customTitle,
            $validItems,
            $categoryId,
            $ayId,
            $billingMonth,
            $billingYear,
            $due,
            $defaultNotes,
            $creatorId,
            $prefix,
            &$created
        ): void {
            $sequence = Invoice::query()
                ->withoutGlobalScope('unit_scope')
                ->withTrashed()
                ->where('invoice_number', 'like', "{$prefix}%")
                ->count();

            foreach ($validItems as $item) {
                $student = Student::query()
                    ->withoutGlobalScope('unit_scope')
                    ->withTrashed()
                    ->where('id', (int) $item['student_id'])
                    ->where('unit_id', $unit->id)
                    ->firstOrFail();

                $amount = (int) $item['amount'];
                $sequence++;
                $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);

                while (Invoice::withoutGlobalScope('unit_scope')->withTrashed()->where('invoice_number', $invoiceNumber)->exists()) {
                    $sequence++;
                    $invoiceNumber = sprintf('%s/%04d', $prefix, $sequence);
                }

                $invoice = Invoice::create([
                    'unit_id' => $unit->id,
                    'student_id' => $student->id,
                    'fee_component_id' => null,
                    'fee_category_id' => $categoryId,
                    'academic_year_id' => $ayId,
                    'invoice_number' => $invoiceNumber,
                    'custom_title' => trim($customTitle),
                    'is_free_bill' => true,
                    'billing_month' => $billingMonth,
                    'billing_year' => $billingYear,
                    'due_date' => $due->toDateString(),
                    'gross_amount' => $amount,
                    'discount_amount' => 0,
                    'net_amount' => $amount,
                    'paid_amount' => 0,
                    'status' => InvoiceStatus::UNPAID,
                    'notes' => $item['notes'] ?? $defaultNotes ?? $customTitle,
                    'created_by' => $creatorId,
                ]);

                $this->accountingService->postInvoiceAccrual($invoice, skipClosingCheck: true);
                $created->push($invoice);
            }
        });

        return $created;
    }
}
