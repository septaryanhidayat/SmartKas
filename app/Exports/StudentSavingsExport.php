<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Student;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class StudentSavingsExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected Collection $students
    ) {}

    public function collection(): Collection
    {
        return $this->students;
    }

    public function headings(): array
    {
        return [
            'NIS',
            'Nama Siswa',
            'Unit',
            'Kelas',
            'Orang Tua / Wali',
            'No. WhatsApp',
            'Status Siswa',
            'Saldo Tabungan (Rp)',
        ];
    }

    /**
     * @param  Student  $row
     */
    public function map($row): array
    {
        return [
            $row->nis,
            $row->name,
            $row->unit?->code?->value ?? '-',
            $row->classroom?->name ?? '-',
            $row->parent_name,
            $row->parent_whatsapp,
            $row->status->label(),
            (int) $row->savings_balance,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
