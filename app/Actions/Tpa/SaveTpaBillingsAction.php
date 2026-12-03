<?php

declare(strict_types=1);

namespace App\Actions\Tpa;

use App\Enums\InvoiceStatus;
use App\Enums\TpaPackageType;
use App\Models\AcademicYear;
use App\Models\FeeCategory;
use App\Models\Invoice;
use App\Models\Student;
use App\Models\TpaBilling;
use App\Models\TpaEnrollment;
use App\Services\AccountingService;
use App\Services\ClosingPeriodService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class SaveTpaBillingsAction
{
    public function __construct(
        protected ClosingPeriodService $closingPeriodService,
        protected AccountingService $accountingService
    ) {}

    /**
     * Save flexible per-student TPA billings for a given month/year and publish/sync their invoices.
     *
     * @param  array<array{
     *     student_id: int,
     *     enrollment_id?: ?int,
     *     package_type: string,
     *     attendance_days?: ?int,
     *     base_fee: int,
     *     meal_fee?: int,
     *     overtime_fee?: int,
     *     other_fee?: int,
     *     discount_amount?: int,
     *     notes?: ?string
     * }>  $rows
     * @return Collection<int, TpaBilling>
     */
    public function execute(
        int $month,
        int $year,
        array $rows,
        ?Carbon $dueDate = null,
        ?int $createdByUserId = null
    ): Collection {
        $creatorId = $createdByUserId ?? auth()->id() ?? 1;
        $due = $dueDate ?? Carbon::create($year, $month, min(28, max(1, (int) app_setting('default_due_day', '10'))));
        $tpaCategory = FeeCategory::where('code', 'TPA')->first();
        $activeAy = AcademicYear::getActive() ?? AcademicYear::orderByDesc('id')->first();
        $invPrefix = strtoupper(trim((string) app_setting('invoice_prefix', 'INV')) ?: 'INV');

        $saved = collect();

        DB::transaction(function () use (
            $month,
            $year,
            $rows,
            $due,
            $creatorId,
            $tpaCategory,
            $activeAy,
            $invPrefix,
            &$saved
        ): void {
            $checkedUnits = [];

            foreach ($rows as $row) {
                $studentId = (int) ($row['student_id'] ?? 0);
                if ($studentId <= 0) {
                    continue;
                }

                $baseFee = max(0, (int) ($row['base_fee'] ?? 0));
                $mealFee = max(0, (int) ($row['meal_fee'] ?? 0));
                $overtimeFee = max(0, (int) ($row['overtime_fee'] ?? 0));
                $otherFee = max(0, (int) ($row['other_fee'] ?? 0));
                $discount = max(0, (int) ($row['discount_amount'] ?? 0));

                $gross = $baseFee + $mealFee + $overtimeFee + $otherFee;
                if ($gross <= 0) {
                    continue;
                }

                $net = max(0, $gross - min($discount, $gross));
                $student = Student::withoutGlobalScope('unit_scope')->with('unit')->findOrFail($studentId);

                if (! isset($checkedUnits[$student->unit_id])) {
                    $this->closingPeriodService->ensurePeriodIsOpen($student->unit_id, Carbon::create($year, $month, 1));
                    $checkedUnits[$student->unit_id] = true;
                }

                $pkgType = TpaPackageType::tryFrom((string) ($row['package_type'] ?? 'custom')) ?? TpaPackageType::CUSTOM;

                $enrollment = null;
                if (! empty($row['enrollment_id'])) {
                    $enrollment = TpaEnrollment::withoutGlobalScope('unit_scope')->find((int) $row['enrollment_id']);
                }
                if (! $enrollment) {
                    $enrollment = TpaEnrollment::withoutGlobalScope('unit_scope')->firstOrCreate(
                        ['student_id' => $student->id],
                        [
                            'unit_id' => $student->unit_id,
                            'package_type' => $pkgType,
                            'package_name' => $pkgType->label(),
                            'default_monthly_fee' => $baseFee,
                            'daily_rate' => 50000,
                            'joined_at' => Carbon::now()->toDateString(),
                            'is_active' => true,
                        ]
                    );
                }

                $existing = TpaBilling::withoutGlobalScope('unit_scope')
                    ->where('student_id', $student->id)
                    ->where('billing_month', $month)
                    ->where('billing_year', $year)
                    ->first();

                $monthLabel = Carbon::create($year, $month, 1)->translatedFormat('F Y');
                $invoiceTitle = "Layanan TPA ({$pkgType->label()}) - {$monthLabel}";
                $notesText = trim((string) ($row['notes'] ?? ''));

                if ($existing && $existing->invoice_id) {
                    $inv = Invoice::withoutGlobalScope('unit_scope')->find($existing->invoice_id);
                    if ($inv && (int) $inv->paid_amount > $net) {
                        throw new InvalidArgumentException("Tagihan TPA {$student->name} sudah terbayar ".format_rupiah($inv->paid_amount).', nominal baru tidak boleh lebih kecil.');
                    }
                    if ($inv && $inv->status !== InvoiceStatus::VOID) {
                        $oldNet = (int) $inv->net_amount;
                        $inv->update([
                            'custom_title' => $invoiceTitle,
                            'gross_amount' => $gross,
                            'discount_amount' => min($discount, $gross),
                            'net_amount' => $net,
                            'due_date' => $due->toDateString(),
                            'status' => $inv->paid_amount >= $net ? InvoiceStatus::PAID : ($inv->paid_amount > 0 ? InvoiceStatus::PARTIAL : InvoiceStatus::UNPAID),
                            'notes' => $notesText ?: $invoiceTitle,
                        ]);

                        $diff = $net - $oldNet;
                        if ($diff !== 0) {
                            $arCoa = $this->accountingService->coaByCode('1110');
                            $tpaRevCoa = $this->accountingService->coaByCode('4104');
                            $this->accountingService->postJournal(
                                unitId: $student->unit_id,
                                entryDate: now(),
                                description: "Penyesuaian Tagihan TPA {$inv->invoice_number}",
                                lines: $diff > 0
                                    ? [
                                        ['coa_account_id' => $arCoa->id, 'unit_id' => $student->unit_id, 'debit' => $diff, 'memo' => $inv->invoice_number],
                                        ['coa_account_id' => $tpaRevCoa->id, 'unit_id' => $student->unit_id, 'credit' => $diff, 'memo' => $invoiceTitle],
                                    ]
                                    : [
                                        ['coa_account_id' => $tpaRevCoa->id, 'unit_id' => $student->unit_id, 'debit' => abs($diff), 'memo' => $invoiceTitle],
                                        ['coa_account_id' => $arCoa->id, 'unit_id' => $student->unit_id, 'credit' => abs($diff), 'memo' => $inv->invoice_number],
                                    ],
                                sourceType: TpaBilling::class,
                                sourceId: $existing->id,
                                skipClosingCheck: true
                            );
                        }
                    }
                    $existing->update([
                        'package_type' => $pkgType,
                        'attendance_days' => ! empty($row['attendance_days']) ? (int) $row['attendance_days'] : null,
                        'base_fee' => $baseFee,
                        'meal_fee' => $mealFee,
                        'overtime_fee' => $overtimeFee,
                        'other_fee' => $otherFee,
                        'discount_amount' => min($discount, $gross),
                        'total_amount' => $net,
                        'notes' => $notesText ?: null,
                    ]);
                    $saved->push($existing->fresh());

                    continue;
                }

                $prefix = sprintf('%s/%s/%04d%02d', $invPrefix, $student->unit->code->value, $year, $month);
                $seq = Invoice::withoutGlobalScope('unit_scope')->withTrashed()->where('invoice_number', 'like', "{$prefix}%")->count() + 1;
                $invNumber = sprintf('%s/%04d', $prefix, $seq);
                while (Invoice::withoutGlobalScope('unit_scope')->withTrashed()->where('invoice_number', $invNumber)->exists()) {
                    $seq++;
                    $invNumber = sprintf('%s/%04d', $prefix, $seq);
                }

                $invoice = Invoice::create([
                    'unit_id' => $student->unit_id,
                    'student_id' => $student->id,
                    'fee_component_id' => null,
                    'fee_category_id' => $tpaCategory?->id,
                    'academic_year_id' => $activeAy?->id ?? 1,
                    'invoice_number' => $invNumber,
                    'custom_title' => $invoiceTitle,
                    'is_free_bill' => true,
                    'billing_month' => $month,
                    'billing_year' => $year,
                    'due_date' => $due->toDateString(),
                    'gross_amount' => $gross,
                    'discount_amount' => min($discount, $gross),
                    'net_amount' => $net,
                    'paid_amount' => 0,
                    'status' => $net === 0 ? InvoiceStatus::PAID : InvoiceStatus::UNPAID,
                    'notes' => $notesText ?: $invoiceTitle,
                    'created_by' => $creatorId,
                ]);

                $this->accountingService->postInvoiceAccrual($invoice, skipClosingCheck: true);

                $billing = TpaBilling::create([
                    'tpa_enrollment_id' => $enrollment->id,
                    'unit_id' => $student->unit_id,
                    'student_id' => $student->id,
                    'invoice_id' => $invoice->id,
                    'billing_month' => $month,
                    'billing_year' => $year,
                    'package_type' => $pkgType,
                    'attendance_days' => ! empty($row['attendance_days']) ? (int) $row['attendance_days'] : null,
                    'base_fee' => $baseFee,
                    'meal_fee' => $mealFee,
                    'overtime_fee' => $overtimeFee,
                    'other_fee' => $otherFee,
                    'discount_amount' => min($discount, $gross),
                    'total_amount' => $net,
                    'notes' => $notesText ?: null,
                    'created_by' => $creatorId,
                ]);

                $saved->push($billing);
            }
        });

        return $saved;
    }
}
