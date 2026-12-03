<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Tunggakan Siswa</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9.5px; color: #1e293b; margin: 0; padding: 18px; }
        .title { font-size: 14px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 9px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 6px; font-size: 8.5px; text-transform: uppercase; }
        td { padding: 5px 6px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
        .total td { font-weight: bold; background: #fef3c7; border-top: 2px solid #b45309; }
    </style>
</head>
<body>
    <div class="title">REKAP TUNGGAKAN SISWA &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">Cakupan: {{ $unit?->name ?? 'Seluruh Unit' }} &bull; Dicetak: {{ now()->translatedFormat('d F Y H:i') }} WIB</div>
    <table>
        <thead>
            <tr>
                <th>No</th>
                <th>No. Tagihan</th>
                <th>Siswa / NIS</th>
                <th>Unit &amp; Kelas</th>
                <th>Tahun Ajaran</th>
                <th>Kategori &amp; Komponen</th>
                <th>Jatuh Tempo</th>
                <th class="num">Sisa Tunggakan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($arrears as $idx => $arr)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="font-family: monospace;">{{ $arr->invoice_number }}</td>
                    <td><strong>{{ $arr->student?->name ?? 'Siswa Arsip' }}</strong><br>{{ $arr->student?->nis ?? '-' }}</td>
                    <td>{{ $arr->unit?->code?->value ?? '-' }} / {{ $arr->student?->classroom?->name ?? '-' }}</td>
                    <td>{{ $arr->academicYear?->name ?? '-' }}</td>
                    <td>{{ $arr->display_category_name }} &mdash; {{ $arr->display_title }}</td>
                    <td>{{ $arr->due_date?->format('d/m/Y') ?? '-' }}</td>
                    <td class="num">{{ format_rupiah($arr->remaining_amount) }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="7" class="num">TOTAL TUNGGAKAN ({{ $arrears->count() }} TAGIHAN):</td>
                <td class="num">{{ format_rupiah($totalAmount) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
