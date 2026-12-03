<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Neraca Keuangan</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10px; color: #1e293b; margin: 0; padding: 20px; }
        .title { font-size: 14px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 9px; color: #64748b; margin-bottom: 14px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 6px; font-size: 9px; text-transform: uppercase; }
        td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
        .total td { font-weight: bold; background: #f0fdfa; border-top: 2px solid #0B3B6F; }
    </style>
</head>
<body>
    <div class="title">NERACA KEUANGAN (POSISI KEUANGAN) &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">Cakupan: {{ $sheet['unit']?->name ?? 'Konsolidasi Yayasan + Semua Unit' }} &bull; Per Tanggal: {{ $sheet['as_of_date']->translatedFormat('d F Y') }}</div>
    <table>
        <thead><tr><th>Kode</th><th>ASET (AKTIVA)</th><th class="num">Saldo</th></tr></thead>
        <tbody>
            @foreach($sheet['assets'] as $item)
                <tr><td style="font-family: monospace;">{{ $item->account->code }}</td><td>{{ $item->account->name }}</td><td class="num">{{ format_rupiah($item->balance) }}</td></tr>
            @endforeach
            <tr class="total"><td colspan="2">TOTAL ASET</td><td class="num">{{ format_rupiah($sheet['total_assets']) }}</td></tr>
        </tbody>
    </table>
    <table>
        <thead><tr><th>Kode</th><th>KEWAJIBAN &amp; ASET NETO</th><th class="num">Saldo</th></tr></thead>
        <tbody>
            @foreach($sheet['liabilities'] as $item)
                <tr><td style="font-family: monospace;">{{ $item->account->code }}</td><td>{{ $item->account->name }}</td><td class="num">{{ format_rupiah($item->balance) }}</td></tr>
            @endforeach
            @foreach($sheet['net_assets'] as $item)
                <tr><td style="font-family: monospace;">{{ $item->account->code }}</td><td>{{ $item->account->name }}</td><td class="num">{{ format_rupiah($item->balance) }}</td></tr>
            @endforeach
            <tr><td style="font-family: monospace;">3999</td><td>Surplus / (Defisit) Akumulasi</td><td class="num">{{ format_rupiah($sheet['current_surplus_deficit']) }}</td></tr>
            <tr class="total"><td colspan="2">TOTAL KEWAJIBAN &amp; ASET NETO</td><td class="num">{{ format_rupiah($sheet['total_liabilities_and_net_assets']) }}</td></tr>
        </tbody>
    </table>
</body>
</html>
