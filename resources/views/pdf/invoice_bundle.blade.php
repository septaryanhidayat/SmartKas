<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Invoice Gabungan Tagihan Siswa - {{ $student->nis }}</title>
    @php
        $accentColor = app_setting('invoice_accent_color', '#0B3B6F') ?: '#0B3B6F';
        $logoUri = app_setting('show_foundation_logo_on_pdf', '1') === '1'
            ? logo_data_uri(app_setting('foundation_logo_path', 'images/yayasan-logo.png'))
            : null;
        $foundationName = app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan');
        $foundationAddress = app_setting('foundation_address', 'Jl. Sarjana Blok A No. 25 Timbangan, Indralaya Utara, Ogan Ilir');
        $foundationPhone = $unit?->phone ?: app_setting('foundation_phone', '0711-820123');
        $headerTitle = app_setting('invoice_header_title', 'INVOICE TAGIHAN') ?: 'INVOICE TAGIHAN';
        $bankSectionTitle = app_setting('invoice_bank_section_title', 'Informasi Pembayaran Resmi') ?: 'Informasi Pembayaran Resmi';
        $showNotes = app_setting('invoice_show_notes', '1') === '1';
        $showSignature = app_setting('invoice_show_signature', '1') === '1';

        $totalNet = (int) $invoices->sum('net_amount');
        $totalPaid = (int) $invoices->sum('paid_amount');
        $totalRemaining = (int) $invoices->sum(fn ($i) => $i->remaining_amount);
        $bundleCode = 'BND-' . ($unit?->code?->value ?? 'YYS') . '-' . $student->nis . '-' . now()->format('Ymd');
    @endphp
    <style>
        body { font-family: 'Helvetica Neue', Helvetica, Arial, sans-serif; color: #1e293b; margin: 0; padding: 24px 28px; font-size: 11px; line-height: 1.45; }
        .header { border-bottom: 2.5px solid {{ $accentColor }}; padding-bottom: 12px; margin-bottom: 16px; }
        .kop-table { width: 100%; border-collapse: collapse; }
        .logo-cell { width: 130px; vertical-align: middle; padding-right: 12px; }
        .logo-img { max-height: 54px; max-width: 125px; width: auto; }
        .foundation-name { font-size: 10.5px; font-weight: bold; color: {{ $accentColor }}; text-transform: uppercase; letter-spacing: 0.3px; }
        .unit-name { font-size: 15px; font-weight: bold; color: #0f766e; text-transform: uppercase; margin-top: 2px; }
        .unit-address { font-size: 9.5px; color: #475569; margin-top: 2px; }
        .doc-title-cell { text-align: right; vertical-align: middle; width: 205px; }
        .doc-badge { font-size: 14px; font-weight: bold; color: {{ $accentColor }}; letter-spacing: 0.6px; }
        .doc-number { font-size: 9.5px; color: #334155; font-family: monospace; font-weight: bold; margin-top: 3px; }
        .meta-table { width: 100%; margin-bottom: 14px; border-collapse: collapse; }
        .meta-table td { padding: 3px 4px; vertical-align: top; }
        .items-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .items-table th { background-color: #f1f5f9; color: {{ $accentColor }}; text-align: left; padding: 7px 8px; border-top: 1.5px solid {{ $accentColor }}; border-bottom: 1.5px solid #cbd5e1; font-size: 9.5px; text-transform: uppercase; }
        .items-table td { padding: 7px 8px; border-bottom: 1px solid #e2e8f0; }
        .summary-table { width: 52%; margin-left: auto; border-collapse: collapse; margin-bottom: 16px; }
        .summary-table td { padding: 5px 8px; border-bottom: 1px solid #e2e8f0; }
        .summary-total td { font-weight: bold; font-size: 12px; border-top: 2px solid {{ $accentColor }}; border-bottom: 2px solid {{ $accentColor }}; background-color: #f0fdfa; color: {{ $accentColor }}; }
        .payment-info-box { background-color: #f8fafc; border: 1px solid #cbd5e1; border-left: 4px solid #0f766e; padding: 10px 14px; margin-bottom: 16px; }
    </style>
</head>
<body>

    <div class="header">
        <table class="kop-table">
            <tr>
                @if($logoUri)
                    <td class="logo-cell">
                        <img src="{{ $logoUri }}" alt="Logo Yayasan" class="logo-img">
                    </td>
                @endif
                <td style="vertical-align: middle;">
                    <div class="foundation-name">{{ $foundationName }}</div>
                    <div class="unit-name">{{ $unit?->name }}</div>
                    <div class="unit-address">{{ $foundationAddress }}@if($foundationPhone) | Telp: {{ $foundationPhone }}@endif</div>
                </td>
                <td class="doc-title-cell">
                    <div class="doc-badge">{{ $headerTitle }} GABUNGAN</div>
                    <div class="doc-number">{{ $bundleCode }}</div>
                    <div style="font-size: 9px; color: #64748b; margin-top: 2px;">Tanggal Cetak: {{ now()->translatedFormat('d F Y') }}</div>
                    <div style="margin-top: 4px;">
                        @if($totalRemaining <= 0)
                            <span style="padding: 2px 8px; font-size: 9px; font-weight: bold; background: #dcfce7; color: #166534; border: 1px solid #86efac; border-radius: 3px;">LUNAS</span>
                        @else
                            <span style="padding: 2px 8px; font-size: 9px; font-weight: bold; background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; border-radius: 3px;">BELUM LUNAS</span>
                        @endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    <table class="meta-table">
        <tr>
            <td style="width: 17%; color: #64748b;">Nama Siswa</td>
            <td style="width: 33%; font-weight: bold;">: {{ $student->name }}</td>
            <td style="width: 18%; color: #64748b;">NIS / NISN</td>
            <td style="width: 32%; font-weight: bold;">: {{ $student->nis }} {{ $student->nisn ? '/ ' . $student->nisn : '' }}</td>
        </tr>
        <tr>
            <td style="color: #64748b;">Unit / Kelas</td>
            <td style="font-weight: bold;">: {{ $unit?->name }} / {{ $student->classroom?->name ?? '-' }}</td>
            <td style="color: #64748b;">Wali / WhatsApp</td>
            <td>: {{ $student->parent_name }} ({{ $student->parent_whatsapp }})</td>
        </tr>
    </table>

    <table class="items-table">
        <thead>
            <tr>
                <th style="width: 28px;">No</th>
                <th style="width: 120px;">No. Tagihan</th>
                <th>Kategori &amp; Rincian Item</th>
                <th style="width: 78px;">Periode / Tempo</th>
                <th style="text-align: right; width: 88px;">Nominal Net</th>
                <th style="text-align: right; width: 80px;">Terbayar</th>
                <th style="text-align: right; width: 92px;">Sisa Tagihan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($invoices as $idx => $inv)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td style="font-family: monospace; font-size: 9.5px;">{{ $inv->invoice_number }}</td>
                    <td>
                        <div style="font-weight: bold; color: #0f172a;">{{ $inv->display_title }}</div>
                        <div style="font-size: 9px; color: #64748b;">Kategori: {{ $inv->display_category_name }}</div>
                    </td>
                    <td style="font-size: 9.5px;">
                        {{ $inv->billing_month ? sprintf('%02d/%d', $inv->billing_month, $inv->billing_year) : '-' }}<br>
                        <span style="color: #64748b;">JT: {{ $inv->due_date->format('d/m/Y') }}</span>
                    </td>
                    <td style="text-align: right; font-family: monospace;">{{ format_rupiah($inv->net_amount) }}</td>
                    <td style="text-align: right; font-family: monospace; color: #059669;">{{ format_rupiah($inv->paid_amount) }}</td>
                    <td style="text-align: right; font-family: monospace; font-weight: bold;">{{ format_rupiah($inv->remaining_amount) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 14px; color: #64748b;">Seluruh tagihan siswa ini sudah lunas (tidak ada sisa tagihan aktif).</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="summary-table">
        <tr>
            <td style="color: #64748b;">Total Rincian Tagihan ({{ $invoices->count() }} Item)</td>
            <td style="text-align: right; font-family: monospace;">{{ format_rupiah($totalNet) }}</td>
        </tr>
        @if($totalPaid > 0)
            <tr>
                <td style="color: #059669;">Sudah Dibayar / Angsuran</td>
                <td style="text-align: right; font-family: monospace; color: #059669;">- {{ format_rupiah($totalPaid) }}</td>
            </tr>
        @endif
        <tr class="summary-total">
            <td>TOTAL YANG HARUS DIBAYAR</td>
            <td style="text-align: right; font-family: monospace;">{{ format_rupiah($totalRemaining) }}</td>
        </tr>
    </table>

    <div style="margin-bottom: 14px; font-size: 10px; color: #334155;">
        <strong>Terbilang:</strong> <em>{{ ucwords(terbilang($totalRemaining)) }} Rupiah</em>
    </div>

    @if($showNotes && ($notes || app_setting('invoice_footer_note')))
        <div style="margin-bottom: 14px; padding: 8px 12px; background: #fffbeb; border: 1px solid #fde68a; font-size: 9.5px; color: #78350f;">
            @if($notes)
                <div><strong>Catatan Tagihan:</strong> {{ $notes }}</div>
            @endif
            @if(app_setting('invoice_footer_note'))
                <div style="margin-top: 2px;">{{ app_setting('invoice_footer_note') }}</div>
            @endif
        </div>
    @endif

    @if($bankAccounts->isNotEmpty())
        <div class="payment-info-box">
            <div style="font-weight: bold; color: {{ $accentColor }}; font-size: 10px; text-transform: uppercase; margin-bottom: 5px;">
                {{ $bankSectionTitle }}
            </div>
            <table style="width: 100%; border-collapse: collapse; font-size: 9.5px;">
                @foreach($bankAccounts as $bank)
                    <tr>
                        <td style="padding: 2px 0; width: 28%; font-weight: bold; color: #0f766e;">{{ $bank->bank_name ?: $bank->name }}</td>
                        <td style="padding: 2px 6px; width: 26%; font-family: monospace; font-weight: bold;">{{ $bank->account_number ?: '-' }}</td>
                        <td style="padding: 2px 0;">
                            a.n. {{ $bank->account_holder ?: $foundationName }}
                            @if($bank->bank_branch) ({{ $bank->bank_branch }}) @endif
                        </td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif

    @if($showSignature)
        <table style="width: 100%; margin-top: 16px;">
            <tr>
                <td style="width: 60%; vertical-align: bottom; font-size: 9px; color: #64748b;">
                    Dokumen resmi dihasilkan oleh SmartKas Yayasan Generasi Robbani Sumatera Selatan.
                </td>
                <td style="width: 40%; text-align: center; font-size: 10px;">
                    <div>Indralaya Utara, {{ now()->translatedFormat('d F Y') }}</div>
                    <div style="font-weight: bold; margin-top: 3px;">{{ app_setting('receipt_signer_title', 'Bagian Keuangan Yayasan') }}</div>
                    <div style="height: 44px;"></div>
                    <div style="font-weight: bold; text-decoration: underline;">Admin Keuangan</div>
                </td>
            </tr>
        </table>
    @endif

</body>
</html>
