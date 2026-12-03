@extends('layouts.app', ['title' => 'Buku Besar (General Ledger)'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Buku Besar Akuntansi (General Ledger)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Rincian mutasi Debit, Kredit, Saldo Awal, dan Saldo Akhir per Akun Bagan Akun (COA).</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('accounting.general-ledger.excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm">
                Export Excel
            </a>
            <a href="{{ route('accounting.general-ledger.pdf', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm">
                Export PDF
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.general-ledger') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Akun COA *</label>
                <select name="coa_account_id" class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    @foreach($coaAccounts as $acc)
                        <option value="{{ $acc->id }}" {{ ($ledger['account']?->id === $acc->id) ? 'selected' : '' }}>
                            {{ $acc->code }} &mdash; {{ $acc->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit / Yayasan</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Konsolidasi Semua --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Akun Kas (Opsional)</label>
                <select name="cash_account_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Akun Kas --</option>
                    @foreach($cashAccounts as $ca)
                        <option value="{{ $ca->id }}" {{ (string)$cashAccountId === (string)$ca->id ? 'selected' : '' }}>{{ $ca->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Dari</label>
                    <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Sampai</label>
                    <input type="date" name="end_date" value="{{ $endDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2">
                </div>
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs cursor-pointer">Tampilkan Buku Besar</button>
            </div>
        </form>
    </div>

    <!-- Summary -->
    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Saldo Awal ({{ $ledger['account']?->code }})</span>
            <div class="text-lg font-black text-slate-900 mt-1 font-mono">{{ format_rupiah($ledger['opening_balance']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-emerald-700 uppercase">Total Mutasi Debit</span>
            <div class="text-lg font-black text-emerald-700 mt-1 font-mono">{{ format_rupiah($ledger['total_debit']) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-rose-700 uppercase">Total Mutasi Kredit</span>
            <div class="text-lg font-black text-rose-700 mt-1 font-mono">{{ format_rupiah($ledger['total_credit']) }}</div>
        </div>
        <div class="bg-teal-50 p-4 rounded-2xl border border-teal-300 shadow-xs">
            <span class="text-[11px] font-bold text-teal-800 uppercase">Saldo Akhir ({{ $ledger['account']?->normal_balance?->label() }})</span>
            <div class="text-lg font-black text-teal-900 mt-1 font-mono">{{ format_rupiah($ledger['closing_balance']) }}</div>
        </div>
    </div>

    <!-- Lines Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">No. Jurnal</th>
                        <th class="py-3 px-4">Unit / Akun Kas</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-4 text-right">Debit</th>
                        <th class="py-3 px-4 text-right">Kredit</th>
                        <th class="py-3 px-4 text-right">Saldo</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($ledger['lines'] as $line)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $line->journalEntry->entry_date->format('d/m/Y') }}</td>
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-700 whitespace-nowrap">{{ $line->journalEntry->journal_number }}</td>
                            <td class="py-2.5 px-4 whitespace-nowrap">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ $line->unit?->code?->value ?? 'YAYASAN' }}</span>
                                @if($line->cashAccount)
                                    <div class="text-[10px] text-slate-400">{{ $line->cashAccount->name }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 px-4">{{ $line->journalEntry->description }} @if($line->memo) <span class="text-slate-400">({{ $line->memo }})</span> @endif</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">{{ $line->debit > 0 ? format_rupiah($line->debit) : '-' }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-rose-700 whitespace-nowrap">{{ $line->credit > 0 ? format_rupiah($line->credit) : '-' }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-black text-slate-900 whitespace-nowrap">{{ format_rupiah($line->running_balance) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">Tidak ada mutasi jurnal untuk akun dan periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
