@extends('layouts.app', ['title' => 'Buku Pembantu Piutang & Aging'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Buku Pembantu Piutang &amp; Analisis Umur (Aging)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Monitoring saldo piutang tagihan siswa &amp; tagihan umum non-siswa berdasarkan kelompok umur jatuh tempo.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('reports.arrears', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Rekap Tunggakan
            </a>
            <a href="{{ route('accounting.balance-sheet') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Neraca &amp; Saldo
            </a>
            <a href="{{ route('accounting.receivables.excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition">
                Export Excel Aging
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.receivables') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit / Yayasan</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun Ajaran</label>
                <select name="academic_year_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Tahun Ajaran --</option>
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->id }}" {{ (string)$academicYearId === (string)$ay->id ? 'selected' : '' }}>
                            {{ $ay->name }} {{ $ay->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kategori Biaya</label>
                <select name="fee_category_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Kategori --</option>
                    @foreach($feeCategories as $cat)
                        <option value="{{ $cat->id }}" {{ (string)$feeCategoryId === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Siswa / NIS</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Nama siswa atau NIS..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] hover:bg-[#082d54] text-white font-bold text-xs cursor-pointer transition">
                    Terapkan Filter
                </button>
            </div>
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3.5">
        <div class="sm:col-span-2 lg:col-span-2 bg-slate-900 text-white p-4 rounded-2xl shadow-xs min-w-0">
            <span class="text-xs font-bold text-slate-300 uppercase">Total Piutang Gabungan</span>
            <div class="text-xl font-bold mt-1 tabular-nums break-words">{{ format_rupiah($report['grand_total_receivables']) }}</div>
            <div class="text-xs text-slate-300 mt-1.5 flex flex-wrap gap-x-4 gap-y-1">
                <span>Siswa: {{ format_rupiah($report['aging']['total']) }}</span>
                <span>Umum: {{ format_rupiah($report['general_bills_total']) }}</span>
            </div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-sky-700 uppercase">Belum Jatuh Tempo</span>
            <div class="text-base font-bold text-sky-900 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['not_due']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-amber-700 uppercase">Terlambat 1 – 30 Hari</span>
            <div class="text-base font-bold text-amber-900 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['days_1_30']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-orange-700 uppercase">Terlambat 31 – 90 Hari</span>
            <div class="text-base font-bold text-orange-900 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['days_31_90']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-rose-600 uppercase">Terlambat 91 – 180 Hari</span>
            <div class="text-base font-bold text-rose-800 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['days_91_180']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-rose-700 uppercase">Terlambat 181 – 365 Hari</span>
            <div class="text-base font-bold text-rose-900 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['days_181_365']) }}</div>
        </div>
        <div class="bg-rose-50 p-4 rounded-2xl border border-rose-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-rose-800 uppercase">Macet (&gt; 365 Hari)</span>
            <div class="text-base font-bold text-rose-950 mt-1 tabular-nums break-words">{{ format_rupiah($report['aging']['over_365']) }}</div>
        </div>
    </div>

    <!-- Buku Pembantu Piutang Siswa -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Buku Pembantu Piutang Siswa ({{ $report['student_rows']->count() }} Siswa)</h3>
                <p class="text-[11px] text-slate-500">Termasuk siswa aktif, lulus/alumni, pindah, dan arsip yang masih memiliki saldo tagihan terbuka.</p>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Siswa / NIS</th>
                        <th class="py-3 px-3">Unit</th>
                        <th class="py-3 px-3 text-center">Lembar</th>
                        <th class="py-3 px-3 text-right">Sisa Piutang</th>
                        <th class="py-3 px-3 text-right">Blm JT</th>
                        <th class="py-3 px-3 text-right">1-30 Hr</th>
                        <th class="py-3 px-3 text-right">31-90 Hr</th>
                        <th class="py-3 px-3 text-right">91-180 Hr</th>
                        <th class="py-3 px-3 text-right">181-365 Hr</th>
                        <th class="py-3 px-3 text-right">&gt; 365 Hr</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['student_rows'] as $row)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-2.5 px-4">
                                <div class="font-bold text-slate-900">{{ $row->student->name }}</div>
                                <div class="text-[10px] text-slate-500 font-mono">
                                    {{ $row->student->nis }}
                                    @if($row->student->trashed())
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-sans font-bold">Arsip</span>
                                    @elseif($row->student->status->value !== 'active')
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-sans font-bold">{{ $row->student->status->label() }}</span>
                                    @endif
                                </div>
                            </td>
                            <td class="py-2.5 px-3 font-semibold text-slate-700">{{ $row->unit?->code ?? '-' }}</td>
                            <td class="py-2.5 px-3 text-center font-mono">{{ $row->invoice_count }}</td>
                            <td class="py-2.5 px-3 text-right font-mono font-black text-slate-900">{{ format_rupiah($row->total_remaining) }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-sky-700">{{ $row->not_due > 0 ? format_rupiah($row->not_due) : '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-amber-700">{{ $row->days_1_30 > 0 ? format_rupiah($row->days_1_30) : '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-orange-700">{{ $row->days_31_90 > 0 ? format_rupiah($row->days_31_90) : '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-rose-600">{{ $row->days_91_180 > 0 ? format_rupiah($row->days_91_180) : '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-rose-700">{{ $row->days_181_365 > 0 ? format_rupiah($row->days_181_365) : '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-rose-900">{{ $row->over_365 > 0 ? format_rupiah($row->over_365) : '-' }}</td>
                            <td class="py-2.5 px-4 text-center">
                                <a href="{{ route('payments.cashier', ['student_id' => $row->student->id]) }}" class="inline-flex px-2.5 py-1 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-bold text-[11px]">
                                    Bayar
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="11" class="py-8 text-center text-slate-400">Tidak ada piutang siswa yang terbuka untuk filter ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Piutang Tagihan Bebas Non-Siswa -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Piutang Tagihan Bebas Non-Siswa / Umum</h3>
                <p class="text-[11px] text-slate-500">Total Sisa Piutang Umum: <strong class="text-slate-900">{{ format_rupiah($report['general_bills_total']) }}</strong></p>
            </div>
            <a href="{{ route('general-bills.index') }}" class="text-xs font-bold text-[#0B3B6F] hover:underline">Kelola Tagihan Umum &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">No. Tagihan</th>
                        <th class="py-3 px-4">Pihak / Pembayar</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-3">Unit</th>
                        <th class="py-3 px-3">Jatuh Tempo</th>
                        <th class="py-3 px-3 text-right">Nominal</th>
                        <th class="py-3 px-3 text-right">Terbayar</th>
                        <th class="py-3 px-4 text-right">Sisa Piutang</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($report['general_bills'] as $gb)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-700">{{ $gb->bill_number }}</td>
                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $gb->payer_name }}</td>
                            <td class="py-2.5 px-4 text-slate-700">{{ $gb->title }}</td>
                            <td class="py-2.5 px-3 font-semibold">{{ $gb->unit?->code ?? 'YAYASAN' }}</td>
                            <td class="py-2.5 px-3 font-mono text-slate-600">{{ $gb->due_date?->format('d/m/Y') ?? '-' }}</td>
                            <td class="py-2.5 px-3 text-right font-mono">{{ format_rupiah($gb->amount) }}</td>
                            <td class="py-2.5 px-3 text-right font-mono text-emerald-700">{{ format_rupiah($gb->paid_amount) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-black text-rose-700">{{ format_rupiah($gb->remaining_amount) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-slate-400">Tidak ada piutang tagihan umum non-siswa yang belum lunas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
