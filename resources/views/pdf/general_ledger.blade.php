<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buku Besar - {{ $ledger['account']?->code }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #1e293b; margin: 0; padding: 18px; }
        .title { font-size: 13px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 8.5px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 5px; font-size: 8px; text-transform: uppercase; }
        td { padding: 5px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
    </style>
</head>
<body>
    <div class="title">BUKU BESAR ({{ $ledger['account']?->code }} &mdash; {{ $ledger['account']?->name }})</div>
    <div class="sub">Periode: {{ $startDate->translatedFormat('d F Y') }} s/d {{ $endDate->translatedFormat('d F Y') }} &bull; Saldo Awal: {{ format_rupiah($ledger['opening_balance']) }} &bull; Saldo Akhir: {{ format_rupiah($ledger['closing_balance']) }}</div>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>No. Jurnal</th>
                <th>Unit</th>
                <th>Keterangan</th>
                <th class="num">Debit</th>
                <th class="num">Kredit</th>
                <th class="num">Saldo</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ledger['lines'] as $line)
                <tr>
                    <td>{{ $line->journalEntry->entry_date->format('d/m/Y') }}</td>
                    <td style="font-family: monospace;">{{ $line->journalEntry->journal_number }}</td>
                    <td>{{ $line->unit?->code?->value ?? 'YAYASAN' }}</td>
                    <td>{{ $line->journalEntry->description }}</td>
                    <td class="num">{{ $line->debit > 0 ? format_rupiah($line->debit) : '-' }}</td>
                    <td class="num">{{ $line->credit > 0 ? format_rupiah($line->credit) : '-' }}</td>
                    <td class="num" style="font-weight: bold;">{{ format_rupiah($line->running_balance) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
