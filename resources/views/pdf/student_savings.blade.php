<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Buku Tabungan - {{ $student->name }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1e293b; margin: 0; padding: 20px; }
        .title { font-size: 14px; font-weight: bold; color: #0B3B6F; margin-bottom: 4px; }
        .sub { font-size: 9.5px; color: #475569; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 6px; font-size: 9px; text-transform: uppercase; }
        td { padding: 6px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
    </style>
</head>
<body>
    <div class="title">BUKU TABUNGAN SISWA &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">
        Nama: <strong>{{ $student->name }}</strong> (NIS: {{ $student->nis }}) &bull;
        Unit/Kelas: {{ $student->unit?->code?->value }} / {{ $student->classroom?->name ?? '-' }} &bull;
        <strong>Saldo Akhir: {{ format_rupiah($student->savings_balance) }}</strong>
    </div>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>No. Referensi</th>
                <th>Keterangan</th>
                <th class="num">Setoran (+)</th>
                <th class="num">Penarikan (-)</th>
                <th class="num">Saldo</th>
            </tr>
        </thead>
        <tbody>
            @foreach($transactions as $tx)
                <tr>
                    <td>{{ $tx->transaction_date->format('d/m/Y H:i') }}</td>
                    <td style="font-family: monospace;">{{ $tx->reference_number }}</td>
                    <td>{{ $tx->notes }}</td>
                    <td class="num">{{ $tx->type->value !== 'withdrawal' ? format_rupiah($tx->amount) : '-' }}</td>
                    <td class="num">{{ $tx->type->value === 'withdrawal' ? format_rupiah($tx->amount) : '-' }}</td>
                    <td class="num" style="font-weight: bold;">{{ format_rupiah($tx->balance_after) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
