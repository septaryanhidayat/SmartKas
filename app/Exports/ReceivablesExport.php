<?php

declare(strict_types=1);

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ReceivablesExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function __construct(
        protected Collection $studentRows
    ) {}

    public function collection(): Collection
    {
        return $this->studentRows->map(fn ($r) => [
            $r->student?->nis ?? '-',
            $r->student?->name ?? 'Siswa Arsip',
            $r->unit?->code?->value ?? '-',
            $r->student?->classroom?->name ?? '-',
            $r->invoice_count,
            $r->total_billed,
            $r->total_paid,
            $r->not_due,
            $r->days_1_30,
            $r->days_31_90,
            $r->days_91_180,
            $r->days_181_365,
            $r->over_365,
            $r->total_remaining,
        ]);
    }

    public function headings(): array
    {
        return [
            'NIS',
            'Nama Siswa',
            'Unit',
            'Kelas',
            'Jml Tagihan',
            'Total Tagihan',
            'Sudah Dibayar',
            'Belum Jatuh Tempo',
            '1-30 Hari',
            '31-90 Hari',
            '91-180 Hari',
            '181-365 Hari',
            '> 365 Hari',
            'Total Sisa Piutang',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
