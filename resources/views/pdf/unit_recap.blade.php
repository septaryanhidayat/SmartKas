<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Rekap Unit Yayasan & Konsolidasi</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; font-size: 9px; color: #1e293b; margin: 0; padding: 18px; }
        .title { font-size: 13px; font-weight: bold; color: #0B3B6F; margin-bottom: 2px; }
        .sub { font-size: 8.5px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #0B3B6F; color: #fff; text-align: left; padding: 5px; font-size: 8px; text-transform: uppercase; }
        td { padding: 5px; border-bottom: 1px solid #e2e8f0; }
        .num { text-align: right; font-family: monospace; }
        .total td { font-weight: bold; background: #0f172a; color: #fff; }
    </style>
</head>
<body>
    <div class="title">REKAP KEUANGAN YAYASAN MANDIRI &amp; KONSOLIDASI UNIT &mdash; {{ strtoupper(app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan')) }}</div>
    <div class="sub">Periode: {{ $recap['start_date']->translatedFormat('d F Y') }} s/d {{ $recap['end_date']->translatedFormat('d F Y') }}</div>
    <table>
        <thead>
            <tr>
                <th>Unit</th>
                <th class="num">Saldo Kas</th>
                <th class="num">Masuk Siswa</th>
                <th class="num">Masuk Non-Siswa</th>
                <th class="num">Total Masuk</th>
                <th class="num">Total Keluar</th>
                <th class="num">Surplus/Defisit</th>
                <th class="num">Tunggakan TA Ini</th>
                <th class="num">Tunggakan TA Lalu</th>
                <th class="num">Tabungan</th>
            </tr>
        </thead>
        <tbody>
            @foreach($recap['rows'] as $row)
                <tr>
                    <td><strong>{{ $row['unit']->name }}</strong></td>
                    <td class="num">{{ format_rupiah($row['cash_balance']) }}</td>
                    <td class="num">{{ format_rupiah($row['student_income']) }}</td>
                    <td class="num">{{ format_rupiah($row['non_student_income']) }}</td>
                    <td class="num">{{ format_rupiah($row['total_income']) }}</td>
                    <td class="num">{{ format_rupiah($row['total_expense']) }}</td>
                    <td class="num">{{ format_rupiah($row['surplus_deficit']) }}</td>
                    <td class="num">{{ format_rupiah($row['arrears_current_ay']) }}</td>
                    <td class="num">{{ format_rupiah($row['arrears_previous_ay']) }}</td>
                    <td class="num">{{ format_rupiah($row['savings_balance']) }}</td>
                </tr>
            @endforeach
            @php $g = $recap['grand']; @endphp
            <tr class="total">
                <td>KONSOLIDASI KESELURUHAN (TERMASUK REK. PUSAT)</td>
                <td class="num">{{ format_rupiah($g['cash_balance_including_central']) }}</td>
                <td class="num">{{ format_rupiah($g['student_income']) }}</td>
                <td class="num">{{ format_rupiah($g['non_student_income']) }}</td>
                <td class="num">{{ format_rupiah($g['total_income']) }}</td>
                <td class="num">{{ format_rupiah($g['total_expense']) }}</td>
                <td class="num">{{ format_rupiah($g['surplus_deficit']) }}</td>
                <td class="num">{{ format_rupiah($g['arrears_current_ay']) }}</td>
                <td class="num">{{ format_rupiah($g['arrears_previous_ay']) }}</td>
                <td class="num">{{ format_rupiah($g['savings_balance']) }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
