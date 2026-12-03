@extends('layouts.app', ['title' => 'Input Tabungan Massal (Mode Excel)'])

@section('content')
<div class="space-y-5" x-data="savingsGrid()">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-600 text-white uppercase tracking-wide">Spreadsheet Grid</span>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Input Tabungan Siswa (Ala Excel)</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Isi langsung nominal Setoran atau Penarikan di baris siswa. Tekan <strong>Enter</strong> atau tombol panah Atas/Bawah untuk berpindah baris seperti Excel.</p>
        </div>
        <a href="{{ route('savings.index') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold self-start">
            &larr; Kembali ke Rekap Tabungan
        </a>
    </div>

    <!-- Filter Kelas / Unit -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('savings.grid') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">1. Pilih Unit</label>
                    <select name="unit_id" onchange="this.form.submit()" class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">2. Pilih Kelas</label>
                <select name="classroom_id" onchange="this.form.submit()" class="w-full text-xs font-bold rounded-xl border border-teal-400 bg-teal-50/40 px-3 py-2">
                    <option value="">-- Semua Siswa Unit --</option>
                    @foreach($classrooms as $c)
                        <option value="{{ $c->id }}" {{ (string)$classroomId === (string)$c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">3. Cari Nama / NIS</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="Ketik nama/NIS..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>

            <div class="flex gap-2">
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs cursor-pointer">
                    Tampilkan Daftar
                </button>
            </div>
        </form>
    </div>

    <!-- Spreadsheet Input Form -->
    <form action="{{ route('savings.bulk') }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="unit_id" value="{{ $unitId }}">
        <input type="hidden" name="classroom_id" value="{{ $classroomId }}">

        <!-- Transaction Meta & Quick Fill -->
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal Transaksi *</label>
                <input type="date" name="transaction_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Akun Kas / Bank *</label>
                <select name="cash_account_id" required class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    @foreach($cashAccounts as $ca)
                        <option value="{{ $ca->id }}">{{ $ca->name }} ({{ format_rupiah($ca->current_balance) }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Isi Cepat Setoran Massal (Opsional)</label>
                <div class="flex gap-1.5">
                    <input type="number" x-model.number="quickAmount" min="0" placeholder="Misal: 10000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <button type="button" @click="applyQuickDeposit()" class="px-3 py-2 rounded-xl bg-teal-100 hover:bg-teal-200 text-teal-900 font-bold text-[11px] shrink-0 cursor-pointer">
                        Isi Semua
                    </button>
                </div>
            </div>

            <div class="flex justify-end">
                <button type="button" @click="clearAll()" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold cursor-pointer">
                    Bersihkan Input
                </button>
            </div>
        </div>

        <!-- Excel-Like Table -->
        <div class="bg-white rounded-2xl border border-slate-300 shadow-sm overflow-hidden">
            <div class="overflow-x-auto max-h-[540px] overflow-y-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="sticky top-0 z-10 bg-[#0B3B6F] text-white font-bold uppercase tracking-wider text-[11px]">
                        <tr>
                            <th class="py-3 px-3 border-r border-white/15 w-10 text-center">#</th>
                            <th class="py-3 px-3 border-r border-white/15">NIS</th>
                            <th class="py-3 px-3 border-r border-white/15 min-w-[200px]">Nama Siswa &amp; Kelas</th>
                            <th class="py-3 px-3 border-r border-white/15 text-right whitespace-nowrap">Saldo Saat Ini</th>
                            <th class="py-3 px-3 border-r border-white/15 text-right bg-emerald-800/80 w-40">Setoran Masuk (+)</th>
                            <th class="py-3 px-3 border-r border-white/15 text-right bg-rose-900/80 w-40">Penarikan (-)</th>
                            <th class="py-3 px-3 border-r border-white/15 text-right whitespace-nowrap">Proyeksi Saldo</th>
                            <th class="py-3 px-3 min-w-[180px]">Keterangan / Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($students as $idx => $st)
                            <tr class="hover:bg-amber-50/40 transition"
                                :class="(rows[{{ $idx }}]?.withdrawal > {{ (int)$st->savings_balance }}) ? 'bg-rose-50' : ((rows[{{ $idx }}]?.deposit > 0 || rows[{{ $idx }}]?.withdrawal > 0) ? 'bg-emerald-50/50' : '')">
                                <td class="py-1.5 px-3 border-r border-slate-200 text-center text-slate-400 font-mono">{{ $idx + 1 }}</td>
                                <td class="py-1.5 px-3 border-r border-slate-200 font-mono text-slate-600 whitespace-nowrap">{{ $st->nis }}</td>
                                <td class="py-1.5 px-3 border-r border-slate-200">
                                    <input type="hidden" name="rows[{{ $idx }}][student_id]" value="{{ $st->id }}">
                                    <div class="font-bold text-slate-900 leading-tight">{{ $st->name }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $st->classroom?->name ?? '-' }}</div>
                                </td>
                                <td class="py-1.5 px-3 border-r border-slate-200 text-right font-mono font-bold text-slate-700 whitespace-nowrap">
                                    {{ format_rupiah($st->savings_balance) }}
                                </td>
                                <td class="p-1 border-r border-slate-200 bg-emerald-50/30">
                                    <input type="number" min="0" step="500"
                                           name="rows[{{ $idx }}][deposit]"
                                           x-model.number="rows[{{ $idx }}].deposit"
                                           @input="if(rows[{{ $idx }}].deposit > 0) rows[{{ $idx }}].withdrawal = 0"
                                           @keydown="handleGridNav($event, {{ $idx }}, 'deposit')"
                                           data-grid-row="{{ $idx }}" data-grid-col="deposit"
                                           placeholder="0"
                                           class="w-full text-right font-mono font-bold text-xs rounded-lg border border-emerald-200 bg-white px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                </td>
                                <td class="p-1 border-r border-slate-200 bg-rose-50/30">
                                    <input type="number" min="0" step="500" max="{{ max(0, (int)$st->savings_balance) }}"
                                           name="rows[{{ $idx }}][withdrawal]"
                                           x-model.number="rows[{{ $idx }}].withdrawal"
                                           @input="if(rows[{{ $idx }}].withdrawal > 0) rows[{{ $idx }}].deposit = 0"
                                           @keydown="handleGridNav($event, {{ $idx }}, 'withdrawal')"
                                           data-grid-row="{{ $idx }}" data-grid-col="withdrawal"
                                           placeholder="0"
                                           class="w-full text-right font-mono font-bold text-xs rounded-lg border border-rose-200 bg-white px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-rose-500">
                                </td>
                                <td class="py-1.5 px-3 border-r border-slate-200 text-right font-mono font-black whitespace-nowrap"
                                    :class="({{ (int)$st->savings_balance }} + (rows[{{ $idx }}]?.deposit || 0) - (rows[{{ $idx }}]?.withdrawal || 0)) < 0 ? 'text-rose-700' : 'text-teal-800'"
                                    x-text="formatRp({{ (int)$st->savings_balance }} + (rows[{{ $idx }}]?.deposit || 0) - (rows[{{ $idx }}]?.withdrawal || 0))">
                                </td>
                                <td class="p-1">
                                    <input type="text"
                                           name="rows[{{ $idx }}][notes]"
                                           x-model="rows[{{ $idx }}].notes"
                                           @keydown="handleGridNav($event, {{ $idx }}, 'notes')"
                                           data-grid-row="{{ $idx }}" data-grid-col="notes"
                                           placeholder="Catatan (opsional)..."
                                           class="w-full text-xs rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 focus:outline-none focus:ring-2 focus:ring-teal-500">
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-10 text-center text-slate-400">Tidak ada siswa aktif pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Sticky Live Summary Footer -->
            <div class="p-4 bg-slate-900 text-white flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="flex flex-wrap items-center gap-6 text-xs">
                    <div>
                        <span class="text-slate-400">Baris Terisi:</span>
                        <strong class="font-mono text-amber-400 ml-1" x-text="filledCount() + ' Siswa'"></strong>
                    </div>
                    <div>
                        <span class="text-slate-400">Total Setoran:</span>
                        <strong class="font-mono text-emerald-400 ml-1" x-text="'+' + formatRp(totalDeposit())"></strong>
                    </div>
                    <div>
                        <span class="text-slate-400">Total Penarikan:</span>
                        <strong class="font-mono text-rose-400 ml-1" x-text="'-' + formatRp(totalWithdrawal())"></strong>
                    </div>
                    <div>
                        <span class="text-slate-400">Selisih Masuk Kas:</span>
                        <strong class="font-mono text-white ml-1" x-text="formatRp(totalDeposit() - totalWithdrawal())"></strong>
                    </div>
                </div>

                <button type="submit" class="px-6 py-3 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs shadow-lg transition cursor-pointer">
                    Simpan Semua Transaksi Tabungan &rarr;
                </button>
            </div>
        </div>
    </form>

</div>

<script>
function savingsGrid() {
    const count = {{ $students->count() }};
    const initial = [];
    for (let i = 0; i < count; i++) {
        initial.push({ deposit: null, withdrawal: null, notes: '' });
    }
    return {
        rows: initial,
        quickAmount: null,
        applyQuickDeposit() {
            if (!this.quickAmount || this.quickAmount <= 0) return;
            this.rows.forEach(r => {
                r.deposit = this.quickAmount;
                r.withdrawal = null;
            });
        },
        clearAll() {
            this.rows.forEach(r => {
                r.deposit = null;
                r.withdrawal = null;
                r.notes = '';
            });
        },
        filledCount() {
            return this.rows.filter(r => (r.deposit || 0) > 0 || (r.withdrawal || 0) > 0).length;
        },
        totalDeposit() {
            return this.rows.reduce((sum, r) => sum + (Number(r.deposit) || 0), 0);
        },
        totalWithdrawal() {
            return this.rows.reduce((sum, r) => sum + (Number(r.withdrawal) || 0), 0);
        },
        formatRp(val) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(val || 0);
        },
        handleGridNav(e, rowIdx, col) {
            if (e.key === 'Enter' || e.key === 'ArrowDown') {
                e.preventDefault();
                const next = document.querySelector(`[data-grid-row="${rowIdx + 1}"][data-grid-col="${col}"]`);
                if (next) { next.focus(); next.select?.(); }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                const prev = document.querySelector(`[data-grid-row="${rowIdx - 1}"][data-grid-col="${col}"]`);
                if (prev) { prev.focus(); prev.select?.(); }
            }
        }
    };
}
</script>
@endsection
