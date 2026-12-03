<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Layanan TPA {{ $month }}/{{ $year }}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5px; color: #1e293b; margin: 0; padding: 18px; }
        .title { font-size: 14px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 9px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0f766e; color: #fff; text-align: left; padding: 6px; font-size: 8.5px; text-transform: uppercase; }
        td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
        .total td { font-weight: bold; background: #f0fdfa; border-top: 2px solid #0f766e; }
    </style>
</head>
<body>
    <div class="title">REKAP LAYANAN TAMAN PENITIPAN ANAK (TPA) &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">Periode: {{ \Carbon\Carbon::create($year, $month, 1)->translatedFormat('F Y') }} &bull; Dicetak: {{ now()->translatedFormat('d F Y H:i') }} WIB</div>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>Nama Anak</th>
                <th>Unit</th>
                <th>Paket</th>
                <th>Hari</th>
                <th class="num">Paket</th>
                <th class="num">Makan</th>
                <th class="num">Overtime</th>
                <th class="num">Lainnya</th>
                <th class="num">Potongan</th>
                <th class="num">Total</th>
                <th class="num">Terbayar</th>
            </tr>
        </thead>
        <tbody>
            @foreach($billings as $idx => $b)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $b->student?->name }}</strong></td>
                    <td>{{ $b->unit?->code?->value }}</td>
                    <td>{{ $b->package_type->label() }}</td>
                    <td>{{ $b->attendance_days ?? '-' }}</td>
                    <td class="num">{{ format_rupiah($b->base_fee) }}</td>
                    <td class="num">{{ format_rupiah($b->meal_fee) }}</td>
                    <td class="num">{{ format_rupiah($b->overtime_fee) }}</td>
                    <td class="num">{{ format_rupiah($b->other_fee) }}</td>
                    <td class="num">{{ format_rupiah($b->discount_amount) }}</td>
                    <td class="num" style="font-weight: bold;">{{ format_rupiah($b->total_amount) }}</td>
                    <td class="num">{{ format_rupiah($b->invoice?->paid_amount ?? 0) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="10" class="num">TOTAL TPA:</td>
                <td class="num">{{ format_rupiah($totalBilled) }}</td>
                <td class="num">{{ format_rupiah($totalPaid) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
