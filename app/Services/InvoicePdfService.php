<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CashAccount;
use App\Models\Invoice;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

class InvoicePdfService
{
    public function generate(Invoice $invoice): \Barryvdh\DomPDF\PDF
    {
        $invoice->load([
            'unit',
            'student.classroom',
            'feeComponent.feeCategory',
            'feeCategory',
            'academicYear',
            'creator',
            'paymentItems.payment',
        ]);

        $bankAccounts = $this->getBankAccountsForInvoice($invoice);

        return Pdf::loadView('pdf.invoice', [
            'invoice' => $invoice,
            'unit' => $invoice->unit,
            'student' => $invoice->student,
            'bankAccounts' => $bankAccounts,
        ])->setPaper('a4', 'portrait');
    }

    /**
     * Generate combined multi-item invoice PDF for a student.
     *
     * @param  Collection<int, Invoice>  $invoices
     */
    public function generateCombined(Student $student, Collection $invoices, ?string $notes = null): \Barryvdh\DomPDF\PDF
    {
        $student->loadMissing(['unit', 'classroom']);
        $invoices->load(['feeComponent.feeCategory', 'feeCategory', 'academicYear', 'unit']);

        $bankAccounts = $this->getVisibleBankAccounts((int) $student->unit_id);

        return Pdf::loadView('pdf.invoice_bundle', [
            'student' => $student,
            'unit' => $student->unit,
            'invoices' => $invoices,
            'bankAccounts' => $bankAccounts,
            'notes' => $notes,
        ])->setPaper('a4', 'portrait');
    }

    public function downloadCombined(Student $student, Collection $invoices, ?string $notes = null): Response
    {
        $pdf = $this->generateCombined($student, $invoices, $notes);
        $cleanNis = str_replace(['/', '\\', ' '], '-', (string) $student->nis);

        return $pdf->download("Invoice-Gabungan-{$cleanNis}-".now()->format('YmdHis').'.pdf');
    }

    /**
     * Resolve visible bank accounts for an invoice PDF according to display settings.
     *
     * @return Collection<int, CashAccount>
     */
    public function getBankAccountsForInvoice(Invoice $invoice): Collection
    {
        return $this->getVisibleBankAccounts((int) $invoice->unit_id);
    }

    /**
     * @return Collection<int, CashAccount>
     */
    public function getVisibleBankAccounts(?int $unitId = null): Collection
    {
        $showBankInfo = app_setting('invoice_show_bank_info', '1') === '1';
        $bankDisplayMode = app_setting('invoice_bank_display_mode', 'all_enabled');

        if (! $showBankInfo) {
            return collect();
        }

        return CashAccount::query()
            ->withoutGlobalScope('unit_scope')
            ->where('type', 'bank')
            ->where('is_active', true)
            ->where('show_on_invoice', true)
            ->when($bankDisplayMode === 'unit_and_central' && $unitId, function ($q) use ($unitId) {
                $q->where(fn ($sub) => $sub->whereNull('unit_id')->orWhere('unit_id', $unitId));
            })
            ->orderBy('id')
            ->get();
    }

    public function download(Invoice $invoice): Response
    {
        $pdf = $this->generate($invoice);
        $filename = 'Tagihan-'.str_replace(['/', '\\'], '-', $invoice->invoice_number).'.pdf';

        return $pdf->download($filename);
    }
}
