<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Tagihan Siswa</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5px; color: #1e293b; margin: 0; padding: 18px; }
        .title { font-size: 14px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 9px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 6px; font-size: 8.5px; text-transform: uppercase; }
        td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
        .total td { font-weight: bold; background: #f0fdfa; border-top: 2px solid #0B3B6F; }
    </style>
</head>
<body>
    <div class="title">REKAP TAGIHAN SISWA &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">Cakupan: {{ $unit?->name ?? 'Seluruh Unit' }} &bull; Dicetak: {{ now()->translatedFormat('d F Y H:i') }} WIB</div>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>No. Tagihan</th>
                <th>Siswa / Kelas</th>
                <th>Kategori &amp; Item</th>
                <th>Periode / TA</th>
                <th class="num">Total Net</th>
                <th class="num">Dibayar</th>
                <th class="num">Sisa</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($invoices as $idx => $inv)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="font-family: monospace;">{{ $inv->invoice_number }}</td>
                    <td><strong>{{ $inv->student?->name ?? 'Siswa Arsip' }}</strong><br>{{ $inv->unit?->code?->value }} / {{ $inv->student?->classroom?->name ?? '-' }}</td>
                    <td>{{ $inv->display_category_name }} &mdash; {{ $inv->display_title }}</td>
                    <td>{{ $inv->billing_month ? "{$inv->billing_month}/{$inv->billing_year}" : 'Insidentil' }} (TA {{ $inv->academicYear?->name ?? '-' }})</td>
                    <td class="num">{{ format_rupiah($inv->net_amount) }}</td>
                    <td class="num">{{ format_rupiah($inv->paid_amount) }}</td>
                    <td class="num">{{ format_rupiah($inv->remaining_amount) }}</td>
                    <td>{{ $inv->status->label() }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="5" class="num">TOTAL ({{ $invoices->count() }} TAGIHAN):</td>
                <td class="num">{{ format_rupiah($totalNet) }}</td>
                <td class="num">{{ format_rupiah($totalPaid) }}</td>
                <td class="num">{{ format_rupiah($totalRemaining) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>
</body>
</html>
