@extends('layouts.app', ['title' => 'Data Tabungan Siswa'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Data Tabungan Siswa</h2>
            <p class="text-xs text-slate-500 mt-0.5">Rekap saldo tabungan siswa per unit/kelas. Terintegrasi langsung ke Buku Kas Umum dan Neraca (Titipan Tabungan).</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('savings.excel', request()->query()) }}" class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition">
                Export Excel (.xlsx)
            </a>
            <a href="{{ route('savings.grid', ['unit_id' => $unitId, 'classroom_id' => $classroomId]) }}" class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs shadow-md transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                Input Massal Ala Excel
            </a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-teal-200 shadow-xs">
            <span class="text-[11px] font-bold text-teal-700 uppercase">Total Saldo Tabungan Siswa</span>
            <div class="text-xl font-black text-teal-800 mt-1 font-mono">{{ format_rupiah($totalSavingsBalance) }}</div>
            <div class="text-[11px] text-slate-500 mt-1">{{ $saversCount }} siswa memiliki saldo</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Setoran Bulan Ini</span>
            <div class="text-xl font-black text-emerald-700 mt-1 font-mono">+{{ format_rupiah($monthlyDeposits) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Penarikan Bulan Ini</span>
            <div class="text-xl font-black text-rose-700 mt-1 font-mono">-{{ format_rupiah($monthlyWithdrawals) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
            <div>
                <span class="text-[11px] font-bold text-slate-400 uppercase">Mode Input Cepat</span>
                <div class="text-xs font-bold text-slate-700 mt-1">Isi setoran/tarik sekaligus satu kelas tanpa buka siswa satu per satu.</div>
            </div>
            <a href="{{ route('savings.grid') }}" class="px-3 py-2 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs shrink-0">Buka Grid</a>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('savings.index') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit Sekolah</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kelas</label>
                <select name="classroom_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Kelas --</option>
                    @foreach($classrooms as $c)
                        <option value="{{ $c->id }}" {{ (string)$classroomId === (string)$c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="{{ auth()->user()->unit_id ? 'sm:col-span-2' : '' }}">
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Siswa / NIS</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Ketik nama atau NIS..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-emerald-600 text-white font-bold text-xs">Filter</button>
                <a href="{{ route('savings.index') }}" class="py-2 px-3 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold">Reset</a>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Student Balances -->
        <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="p-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <span class="text-xs font-extrabold text-slate-700 uppercase">Daftar Saldo Tabungan Siswa</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="border-b border-slate-200 text-slate-500 font-bold uppercase">
                            <th class="py-3 px-4">Siswa / NIS</th>
                            <th class="py-3 px-4">Unit / Kelas</th>
                            <th class="py-3 px-4 text-right">Saldo Tabungan</th>
                            <th class="py-3 px-4 text-center">Buku Tabungan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($students as $st)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2.5 px-4">
                                    <div class="font-bold text-slate-900">{{ $st->name }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">{{ $st->nis }}</div>
                                </td>
                                <td class="py-2.5 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ $st->unit?->code?->value }}</span>
                                    <span class="text-slate-600 ml-1">{{ $st->classroom?->name ?? '-' }}</span>
                                </td>
                                <td class="py-2.5 px-4 text-right font-mono font-black {{ $st->savings_balance > 0 ? 'text-teal-700' : 'text-slate-400' }}">
                                    {{ format_rupiah($st->savings_balance) }}
                                </td>
                                <td class="py-2.5 px-4 text-center whitespace-nowrap">
                                    <a href="{{ route('savings.student', $st) }}" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#0B3B6F] text-slate-700 hover:text-white font-bold text-[10px] transition">
                                        Riwayat
                                    </a>
                                    <a href="{{ route('savings.student.pdf', $st) }}" class="px-2.5 py-1 rounded-lg bg-teal-50 hover:bg-teal-100 text-teal-800 font-bold text-[10px] transition ml-1">
                                        PDF
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-8 text-center text-slate-400">Belum ada data siswa.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($students->hasPages())
                <div class="p-4 border-t border-slate-200">{{ $students->links() }}</div>
            @endif
        </div>

        <!-- Recent Mutations -->
        <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden self-start">
            <div class="p-4 bg-slate-50 border-b border-slate-200">
                <span class="text-xs font-extrabold text-slate-700 uppercase">Mutasi Tabungan Terakhir</span>
            </div>
            <div class="divide-y divide-slate-100 max-h-[540px] overflow-y-auto">
                @forelse($recentTransactions as $tx)
                    <div class="p-3.5 hover:bg-slate-50 flex items-start justify-between gap-3 text-xs">
                        <div>
                            <div class="font-bold text-slate-900">{{ $tx->student?->name ?? '-' }}</div>
                            <div class="text-[10px] text-slate-400 font-mono">
                                {{ $tx->transaction_date->format('d/m/Y H:i') }} &bull; {{ $tx->reference_number }}
                            </div>
                            <div class="text-[11px] text-slate-600 mt-0.5">{{ $tx->notes }}</div>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="font-mono font-extrabold {{ $tx->type->value === 'withdrawal' ? 'text-rose-700' : 'text-emerald-700' }}">
                                {{ $tx->type->value === 'withdrawal' ? '-' : '+' }}{{ format_rupiah($tx->amount, false) }}
                            </div>
                            <div class="text-[10px] text-slate-400 font-mono">Saldo: {{ format_rupiah($tx->balance_after, false) }}</div>
                        </div>
                    </div>
                @empty
                    <div class="p-8 text-center text-xs text-slate-400">Belum ada mutasi tabungan tercatat.</div>
                @endforelse
            </div>
        </div>
    </div>

</div>
@endsection
