<?php

declare(strict_types=1);

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class UnitConsolidatedRecapExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function __construct(
        protected array $recap
    ) {}

    public function collection(): Collection
    {
        $rows = collect();

        foreach ($this->recap['rows'] as $row) {
            $rows->push([
                $row['unit']->code->value,
                $row['unit']->name,
                $row['is_yayasan'] ? 'Unit Yayasan Mandiri' : 'Unit Sekolah',
                $row['cash_balance'],
                $row['student_income'],
                $row['non_student_income'],
                $row['total_income'],
                $row['total_expense'],
                $row['surplus_deficit'],
                $row['arrears_current_ay'],
                $row['arrears_previous_ay'],
                $row['total_arrears'],
                $row['savings_balance'],
            ]);
        }

        $grand = $this->recap['grand'];
        $rows->push([
            'KONSOLIDASI',
            'TOTAL KESELURUHAN (YAYASAN + SEMUA UNIT)',
            'Konsolidasi',
            $grand['cash_balance_including_central'],
            $grand['student_income'],
            $grand['non_student_income'],
            $grand['total_income'],
            $grand['total_expense'],
            $grand['surplus_deficit'],
            $grand['arrears_current_ay'],
            $grand['arrears_previous_ay'],
            $grand['total_arrears'],
            $grand['savings_balance'],
        ]);

        return $rows;
    }

    public function headings(): array
    {
        return [
            'Kode',
            'Nama Unit',
            'Jenis Entitas',
            'Saldo Kas & Bank',
            'Pemasukan Siswa',
            'Pemasukan Non-Siswa',
            'Total Pemasukan',
            'Total Pengeluaran',
            'Surplus / Defisit',
            'Tunggakan TA Ini',
            'Tunggakan TA Lalu',
            'Total Tunggakan',
            'Saldo Tabungan Siswa',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
