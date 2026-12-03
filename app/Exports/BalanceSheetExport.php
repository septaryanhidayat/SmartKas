<?php

declare(strict_types=1);

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BalanceSheetExport implements FromCollection, ShouldAutoSize, WithHeadings, WithStyles
{
    public function __construct(
        protected array $sheet
    ) {}

    public function collection(): Collection
    {
        $rows = collect();

        $rows->push(['=== ASET (AKTIVA) ===', '', '']);
        foreach ($this->sheet['assets'] as $item) {
            $rows->push([$item->account->code, $item->account->name, (int) $item->balance]);
        }
        $rows->push(['TOTAL ASET', '', (int) $this->sheet['total_assets']]);
        $rows->push(['', '', '']);

        $rows->push(['=== KEWAJIBAN (LIABILITAS) ===', '', '']);
        foreach ($this->sheet['liabilities'] as $item) {
            $rows->push([$item->account->code, $item->account->name, (int) $item->balance]);
        }
        $rows->push(['TOTAL KEWAJIBAN', '', (int) $this->sheet['total_liabilities']]);
        $rows->push(['', '', '']);

        $rows->push(['=== ASET NETO / EKUITAS ===', '', '']);
        foreach ($this->sheet['net_assets'] as $item) {
            $rows->push([$item->account->code, $item->account->name, (int) $item->balance]);
        }
        $rows->push(['3999', 'Ikhtisar Surplus / (Defisit) Berjalan', (int) $this->sheet['current_surplus_deficit']]);
        $rows->push(['TOTAL ASET NETO', '', (int) $this->sheet['total_net_assets']]);
        $rows->push(['TOTAL KEWAJIBAN & ASET NETO', '', (int) $this->sheet['total_liabilities_and_net_assets']]);

        return $rows;
    }

    public function headings(): array
    {
        return ['Kode Akun', 'Nama Akun', 'Saldo (Rp)'];
    }

    public function styles(Worksheet $sheet): array
    {
        return [1 => ['font' => ['bold' => true]]];
    }
}
