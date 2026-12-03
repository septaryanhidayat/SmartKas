<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\TpaBilling;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TpaRecapExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected Collection $billings
    ) {}

    public function collection(): Collection
    {
        return $this->billings;
    }

    public function headings(): array
    {
        return [
            'Unit',
            'NIS',
            'Nama Anak',
            'Kelas',
            'Periode',
            'Paket TPA',
            'Hari Hadir',
            'Biaya Paket',
            'Makan / Snack',
            'Overtime / Tambahan',
            'Lain-lain',
            'Potongan',
            'Total Tagihan',
            'Terbayar',
            'Sisa Tunggakan',
            'Status',
        ];
    }

    /**
     * @param  TpaBilling  $row
     */
    public function map($row): array
    {
        $paid = (int) ($row->invoice?->paid_amount ?? 0);
        $rem = max(0, (int) $row->total_amount - $paid);

        return [
            $row->unit?->code?->value ?? '-',
            $row->student?->nis ?? '-',
            $row->student?->name ?? '-',
            $row->student?->classroom?->name ?? '-',
            "{$row->billing_month}/{$row->billing_year}",
            $row->package_type->label(),
            $row->attendance_days ?? '-',
            (int) $row->base_fee,
            (int) $row->meal_fee,
            (int) $row->overtime_fee,
            (int) $row->other_fee,
            (int) $row->discount_amount,
            (int) $row->total_amount,
            $paid,
            $rem,
            $row->invoice?->status?->label() ?? 'Belum Terbit',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
