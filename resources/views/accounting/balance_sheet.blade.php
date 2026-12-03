@extends('layouts.app', ['title' => 'Neraca & Neraca Saldo'])

@section('content')
<div class="space-y-6" x-data="{ tab: 'balance_sheet' }">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Neraca Keuangan &amp; Neraca Saldo</h2>
            <p class="text-xs text-slate-500 mt-0.5">Posisi Aset, Kewajiban, dan Aset Neto Yayasan (ISAK 35) per tanggal laporan.</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('accounting.balance-sheet.excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs">Export Excel</a>
            <a href="{{ route('accounting.balance-sheet.pdf', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs">Export PDF</a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.balance-sheet') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cakupan Unit</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Konsolidasi Yayasan + Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Periode Awal (Neraca Saldo)</label>
                <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Per Tanggal (Neraca)</label>
                <input type="date" name="as_of_date" value="{{ $asOfDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs cursor-pointer">Tampilkan Neraca</button>
            </div>
        </form>
    </div>

    <!-- Tabs -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-1.5 flex gap-1">
            <button type="button" @click="tab = 'balance_sheet'" :class="tab === 'balance_sheet' ? 'bg-[#0B3B6F] text-white' : 'text-slate-600'" class="px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">
                Neraca (Balance Sheet)
            </button>
            <button type="button" @click="tab = 'trial_balance'" :class="tab === 'trial_balance' ? 'bg-[#0B3B6F] text-white' : 'text-slate-600'" class="px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">
                Neraca Saldo (Trial Balance)
            </button>
        </div>

        <div class="px-3.5 py-2 rounded-xl text-xs font-extrabold border {{ $sheet['is_balanced'] ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' }}">
            {{ $sheet['is_balanced'] ? 'SEIMBANG (BALANCED): Aset = Kewajiban + Aset Neto' : 'SELISIH NERACA: ' . format_rupiah($sheet['difference']) }}
        </div>
    </div>

    <!-- TAB 1: BALANCE SHEET -->
    <div x-show="tab === 'balance_sheet'" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- AKTIVA / ASET -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="p-4 bg-[#0B3B6F] text-white font-extrabold text-xs uppercase tracking-wider flex justify-between">
                <span>AKTIVA / ASET</span>
                <span>Per {{ $asOfDate->translatedFormat('d F Y') }}</span>
            </div>
            <div class="p-5 space-y-2 text-xs">
                @foreach($sheet['assets'] as $item)
                    <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-100">
                        <div class="min-w-0 leading-snug">
                            <span class="text-[11px] font-bold text-slate-400 mr-1.5">{{ $item->account->code }}</span>
                            <span class="font-semibold text-slate-800">{{ $item->account->name }}</span>
                        </div>
                        <span class="font-bold text-slate-900 tabular-nums shrink-0">{{ format_rupiah($item->balance) }}</span>
                    </div>
                @endforeach
                <div class="flex items-center justify-between gap-3 pt-3 mt-2 border-t-2 border-[#0B3B6F] text-sm font-extrabold text-[#0B3B6F]">
                    <span>TOTAL ASET (AKTIVA)</span>
                    <span class="tabular-nums shrink-0">{{ format_rupiah($sheet['total_assets']) }}</span>
                </div>
            </div>
        </div>

        <!-- PASIVA: KEWAJIBAN & ASET NETO -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="p-4 bg-teal-800 text-white font-extrabold text-xs uppercase tracking-wider flex justify-between">
                <span>KEWAJIBAN &amp; ASET NETO</span>
                <span>Per {{ $asOfDate->translatedFormat('d F Y') }}</span>
            </div>
            <div class="p-5 space-y-5 text-xs">
                <div>
                    <div class="font-extrabold text-[11px] text-slate-500 uppercase mb-2">1. Kewajiban (Liabilitas)</div>
                    @foreach($sheet['liabilities'] as $item)
                        <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-100">
                            <div class="min-w-0 leading-snug">
                                <span class="text-[11px] font-bold text-slate-400 mr-1.5">{{ $item->account->code }}</span>
                                <span class="font-semibold text-slate-800">{{ $item->account->name }}</span>
                            </div>
                            <span class="font-bold text-slate-900 tabular-nums shrink-0">{{ format_rupiah($item->balance) }}</span>
                        </div>
                    @endforeach
                    <div class="flex items-center justify-between pt-2 font-bold text-slate-800">
                        <span>Total Kewajiban</span>
                        <span class="font-mono">{{ format_rupiah($sheet['total_liabilities']) }}</span>
                    </div>
                </div>

                <div>
                    <div class="font-extrabold text-[11px] text-slate-500 uppercase mb-2">2. Aset Neto / Ekuitas Yayasan</div>
                    @foreach($sheet['net_assets'] as $item)
                        <div class="flex items-start justify-between gap-3 py-1.5 border-b border-slate-100">
                            <div class="min-w-0 leading-snug">
                                <span class="text-[11px] font-bold text-slate-400 mr-1.5">{{ $item->account->code }}</span>
                                <span class="font-semibold text-slate-800">{{ $item->account->name }}</span>
                            </div>
                            <span class="font-bold text-slate-900 tabular-nums shrink-0">{{ format_rupiah($item->balance) }}</span>
                        </div>
                    @endforeach
                    <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                        <div>
                            <span class="font-mono text-[10px] text-slate-400 mr-1.5">3999</span>
                            <span class="font-semibold text-teal-800">Surplus / (Defisit) Akumulasi</span>
                        </div>
                        <span class="font-mono font-bold {{ $sheet['current_surplus_deficit'] >= 0 ? 'text-teal-700' : 'text-rose-700' }}">{{ format_rupiah($sheet['current_surplus_deficit']) }}</span>
                    </div>
                    <div class="flex items-center justify-between pt-2 font-bold text-slate-800">
                        <span>Total Aset Neto</span>
                        <span class="font-mono">{{ format_rupiah($sheet['total_net_assets']) }}</span>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-3 border-t-2 border-teal-800 text-sm font-black text-teal-900">
                    <span>TOTAL KEWAJIBAN &amp; ASET NETO</span>
                    <span class="font-mono">{{ format_rupiah($sheet['total_liabilities_and_net_assets']) }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 2: TRIAL BALANCE -->
    <div x-show="tab === 'trial_balance'" x-cloak class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Kode &amp; Akun COA</th>
                        <th class="py-3 px-4 text-right">Awal Debit</th>
                        <th class="py-3 px-4 text-right">Awal Kredit</th>
                        <th class="py-3 px-4 text-right">Mutasi Debit</th>
                        <th class="py-3 px-4 text-right">Mutasi Kredit</th>
                        <th class="py-3 px-4 text-right">Akhir Debit</th>
                        <th class="py-3 px-4 text-right">Akhir Kredit</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($trialBalance['rows'] as $tb)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4">
                                <span class="font-mono text-[10px] font-bold text-slate-500 mr-1.5">{{ $tb->account->code }}</span>
                                <span class="font-semibold text-slate-900">{{ $tb->account->name }}</span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono">{{ format_rupiah($tb->opening_debit) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono">{{ format_rupiah($tb->opening_credit) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono text-emerald-700">{{ format_rupiah($tb->period_debit) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono text-rose-700">{{ format_rupiah($tb->period_credit) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ format_rupiah($tb->ending_debit) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ format_rupiah($tb->ending_credit) }}</td>
                        </tr>
                    @endforeach
                    @php $t = $trialBalance['totals']; @endphp
                    <tr class="bg-slate-900 text-white font-black">
                        <td class="py-3 px-4 uppercase">TOTAL NERACA SALDO</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['opening_debit']) }}</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['opening_credit']) }}</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['period_debit']) }}</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['period_credit']) }}</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['ending_debit']) }}</td>
                        <td class="py-3 px-4 text-right font-mono">{{ format_rupiah($t['ending_credit']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
