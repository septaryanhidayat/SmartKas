<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\JournalEntryLine;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class GeneralLedgerExport implements FromCollection, ShouldAutoSize, WithHeadings, WithMapping, WithStyles
{
    public function __construct(
        protected Collection $lines
    ) {}

    public function collection(): Collection
    {
        return $this->lines;
    }

    public function headings(): array
    {
        return [
            'Tanggal',
            'No. Jurnal',
            'Unit',
            'Akun Kas/Bank',
            'Keterangan',
            'Debit (Rp)',
            'Kredit (Rp)',
            'Saldo Berjalan (Rp)',
        ];
    }

    /**
     * @param  JournalEntryLine  $row
     */
    public function map($row): array
    {
        return [
            $row->journalEntry?->entry_date?->format('d/m/Y') ?? '-',
            $row->journalEntry?->journal_number ?? '-',
            $row->unit?->code?->value ?? 'YAYASAN',
            $row->cashAccount?->name ?? '-',
            $row->journalEntry?->description ?? ($row->memo ?? '-'),
            (int) $row->debit,
            (int) $row->credit,
            (int) ($row->running_balance ?? 0),
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
