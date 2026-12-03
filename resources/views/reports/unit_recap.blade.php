@extends('layouts.app', ['title' => 'Rekap Yayasan & Konsolidasi Unit'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Rekap Unit Yayasan Mandiri &amp; Konsolidasi Keseluruhan</h2>
            <p class="text-xs text-slate-500 mt-0.5">Perbandingan keuangan berdiri sendiri untuk Unit Yayasan, masing-masing Unit Sekolah (TKIT/SDIT/SMPIT/SMAIT), serta Total Konsolidasi Keseluruhan.</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('reports.unit-recap.excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm">
                Export Excel
            </a>
            <a href="{{ route('reports.unit-recap.pdf', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm">
                Export PDF
            </a>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('reports.unit-recap') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tanggal Mulai</label>
                <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tanggal Akhir</label>
                <input type="date" name="end_date" value="{{ $endDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] hover:bg-[#062547] text-white font-bold text-xs cursor-pointer">
                    Tampilkan Rekap Periode
                </button>
            </div>
        </form>
    </div>

    <!-- Consolidated Executive Totals -->
    @php $grand = $recap['grand']; @endphp
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div class="bg-[#0B3B6F] text-white p-5 rounded-2xl shadow-md min-w-0">
            <span class="text-xs font-bold uppercase tracking-wide text-teal-200">Total Kas &amp; Bank Konsolidasi</span>
            <div class="text-xl font-bold tabular-nums mt-1.5 break-words">{{ format_rupiah($grand['cash_balance_including_central']) }}</div>
            <div class="text-xs text-teal-100 mt-1.5">Termasuk Rek. Penampung Pusat: {{ format_rupiah($grand['central_shared_cash']) }}</div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-emerald-200 shadow-xs min-w-0">
            <span class="text-xs font-bold uppercase text-emerald-700">Total Pemasukan Keseluruhan</span>
            <div class="text-xl font-bold text-emerald-700 tabular-nums mt-1.5 break-words">{{ format_rupiah($grand['total_income']) }}</div>
            <div class="text-xs text-slate-500 mt-1.5">Siswa + Non-Siswa</div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-rose-200 shadow-xs min-w-0">
            <span class="text-xs font-bold uppercase text-rose-700">Total Pengeluaran Keseluruhan</span>
            <div class="text-xl font-bold text-rose-700 tabular-nums mt-1.5 break-words">{{ format_rupiah($grand['total_expense']) }}</div>
        </div>
        <div class="sm:col-span-2 bg-white p-5 rounded-2xl border border-amber-200 shadow-xs min-w-0">
            <span class="text-xs font-bold uppercase text-amber-700">Total Tunggakan TA Ini &amp; Tahun Sebelumnya</span>
            <div class="mt-1.5 flex flex-wrap items-baseline gap-x-5 gap-y-1">
                <span class="text-lg font-bold text-amber-700 tabular-nums">TA Ini: {{ format_rupiah($grand['arrears_current_ay']) }}</span>
                <span class="text-lg font-bold text-rose-700 tabular-nums">TA Lalu: {{ format_rupiah($grand['arrears_previous_ay']) }}</span>
            </div>
        </div>
        <div class="bg-white p-5 rounded-2xl border border-teal-200 shadow-xs min-w-0">
            <span class="text-xs font-bold uppercase text-teal-700">Total Tabungan Siswa</span>
            <div class="text-xl font-bold text-teal-800 tabular-nums mt-1.5 break-words">{{ format_rupiah($grand['savings_balance']) }}</div>
        </div>
    </div>

    <!-- Breakdown Table: Yayasan Standalone + 4 Units + Grand Consolidated -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Entitas / Unit</th>
                        <th class="py-3 px-4 text-right">Saldo Kas Unit</th>
                        <th class="py-3 px-4 text-right">Masuk Siswa</th>
                        <th class="py-3 px-4 text-right">Masuk Non-Siswa</th>
                        <th class="py-3 px-4 text-right">Total Pemasukan</th>
                        <th class="py-3 px-4 text-right">Total Pengeluaran</th>
                        <th class="py-3 px-4 text-right">Surplus / Defisit</th>
                        <th class="py-3 px-4 text-right">Tunggakan TA Ini</th>
                        <th class="py-3 px-4 text-right">Tunggakan TA Lalu</th>
                        <th class="py-3 px-4 text-right">Tabungan Siswa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($recap['rows'] as $row)
                        <tr class="{{ $row['is_yayasan'] ? 'bg-[#0B3B6F]/5 font-semibold' : 'hover:bg-slate-50' }}">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-extrabold {{ $row['is_yayasan'] ? 'bg-[#0B3B6F] text-white' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $row['unit']->code->value }}
                                    </span>
                                    <div>
                                        <div class="font-bold text-slate-900">{{ $row['unit']->name }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $row['is_yayasan'] ? 'Unit Yayasan Berdiri Sendiri' : 'Unit Sekolah' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold whitespace-nowrap">{{ format_rupiah($row['cash_balance']) }}</td>
                            <td class="py-3 px-4 text-right font-mono text-teal-700 whitespace-nowrap">{{ format_rupiah($row['student_income']) }}</td>
                            <td class="py-3 px-4 text-right font-mono text-sky-700 whitespace-nowrap">{{ format_rupiah($row['non_student_income']) }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">{{ format_rupiah($row['total_income']) }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-rose-700 whitespace-nowrap">{{ format_rupiah($row['total_expense']) }}</td>
                            <td class="py-3 px-4 text-right font-mono font-black whitespace-nowrap {{ $row['surplus_deficit'] >= 0 ? 'text-emerald-800' : 'text-rose-800' }}">
                                {{ format_rupiah($row['surplus_deficit']) }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono text-amber-700 whitespace-nowrap">{{ format_rupiah($row['arrears_current_ay']) }}</td>
                            <td class="py-3 px-4 text-right font-mono text-rose-700 whitespace-nowrap">{{ format_rupiah($row['arrears_previous_ay']) }}</td>
                            <td class="py-3 px-4 text-right font-mono text-slate-700 whitespace-nowrap">{{ format_rupiah($row['savings_balance']) }}</td>
                        </tr>
                    @endforeach

                    @if($recap['central_accounts']->isNotEmpty())
                        <tr class="bg-slate-50/70 text-slate-600">
                            <td class="py-2.5 px-4 whitespace-nowrap font-bold">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-teal-100 text-teal-800">PENAMPUNG</span>
                                Rekening Pusat Penampung Transfer (Semua Unit)
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ format_rupiah($grand['central_shared_cash']) }}</td>
                            <td colspan="8" class="py-2.5 px-4 text-[11px] text-slate-400 italic">
                                @foreach($recap['central_accounts'] as $ca)
                                    {{ $ca->name }} ({{ format_rupiah($ca->current_balance) }}){{ !$loop->last ? ' • ' : '' }}
                                @endforeach
                            </td>
                        </tr>
                    @endif

                    @if(!auth()->user()->unit_id)
                        <tr class="bg-slate-900 text-white font-black">
                            <td class="py-3.5 px-4 uppercase tracking-wider">TOTAL KONSOLIDASI KESELURUHAN (YAYASAN + SEMUA UNIT)</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['cash_balance_including_central']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['student_income']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['non_student_income']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono text-emerald-300 whitespace-nowrap">{{ format_rupiah($grand['total_income']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono text-rose-300 whitespace-nowrap">{{ format_rupiah($grand['total_expense']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono text-amber-300 whitespace-nowrap">{{ format_rupiah($grand['surplus_deficit']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['arrears_current_ay']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['arrears_previous_ay']) }}</td>
                            <td class="py-3.5 px-4 text-right font-mono whitespace-nowrap">{{ format_rupiah($grand['savings_balance']) }}</td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
