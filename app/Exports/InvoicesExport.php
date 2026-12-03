<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Invoice;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class InvoicesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected Collection $invoices
    ) {}

    public function collection(): Collection
    {
        return $this->invoices;
    }

    public function headings(): array
    {
        return [
            'No. Tagihan',
            'Unit',
            'NIS',
            'Nama Siswa',
            'Kelas',
            'Tahun Ajaran',
            'Kategori',
            'Komponen / Judul Tagihan',
            'Jenis',
            'Bulan/Tahun',
            'Jatuh Tempo',
            'Tagihan Awal',
            'Potongan',
            'Total Net',
            'Sudah Dibayar',
            'Sisa Tagihan',
            'Status',
        ];
    }

    /**
     * @param  Invoice  $row
     */
    public function map($row): array
    {
        return [
            $row->invoice_number,
            $row->unit?->code?->value ?? '-',
            $row->student?->nis ?? '-',
            $row->student?->name ?? 'Siswa Arsip',
            $row->student?->classroom?->name ?? '-',
            $row->academicYear?->name ?? '-',
            $row->display_category_name,
            $row->display_title,
            $row->is_free_bill ? 'Tagihan Bebas' : 'Komponen Baku',
            $row->billing_month ? "{$row->billing_month}/{$row->billing_year}" : '-',
            $row->due_date?->format('d/m/Y') ?? '-',
            (int) $row->gross_amount,
            (int) $row->discount_amount,
            (int) $row->net_amount,
            (int) $row->paid_amount,
            (int) $row->remaining_amount,
            $row->status->label(),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
