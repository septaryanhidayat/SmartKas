@extends('layouts.app', ['title' => 'Jurnal Umum & Penyesuaian'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Jurnal Umum Akuntansi (General Journal)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Catatan jurnal otomatis berpasangan (double-entry) dari seluruh transaksi serta jurnal penyesuaian manual.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('accounting.coa') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Bagan Akun (COA)
            </a>
            <a href="{{ route('accounting.general-ledger') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Buku Besar
            </a>
            @can('manage-accounting')
                <form action="{{ route('accounting.sync') }}" method="POST" onsubmit="return confirm('Sinkronisasi jurnal historis untuk transaksi yang belum memiliki entri jurnal?');">
                    @csrf
                    <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-600 text-white font-bold text-xs shadow-sm cursor-pointer transition">
                        Sinkronisasi Jurnal Historis
                    </button>
                </form>
            @endcan
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.journals') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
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
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari No. Jurnal / Keterangan</label>
                <input type="text" name="search" value="{{ $search }}" placeholder="JRN-... atau keterangan..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs cursor-pointer">Filter Jurnal</button>
            </div>
        </form>
    </div>

    @can('manage-accounting')
    <!-- Form Input Jurnal Manual / Penyesuaian -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4"
         x-data="{
            lines: [
                { coa_account_id: '', debit: 0, credit: 0, memo: '' },
                { coa_account_id: '', debit: 0, credit: 0, memo: '' }
            ],
            addLine() {
                this.lines.push({ coa_account_id: '', debit: 0, credit: 0, memo: '' });
            },
            removeLine(idx) {
                if (this.lines.length > 2) this.lines.splice(idx, 1);
            },
            totalDebit() {
                return this.lines.reduce((s, l) => s + (parseInt(l.debit, 10) || 0), 0);
            },
            totalCredit() {
                return this.lines.reduce((s, l) => s + (parseInt(l.credit, 10) || 0), 0);
            },
            isBalanced() {
                return this.totalDebit() > 0 && this.totalDebit() === this.totalCredit();
            },
            formatRp(val) {
                return 'Rp ' + new Intl.NumberFormat('id-ID').format(val || 0);
            }
         }">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Buat Jurnal Penyesuaian Manual</h3>
                <p class="text-[11px] text-slate-500">Total Debit dan Total Kredit wajib seimbang (&gt; Rp 0) sebelum disimpan.</p>
            </div>
            <button type="button" @click="addLine()" class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs cursor-pointer">
                + Tambah Baris Jurnal
            </button>
        </div>

        <form action="{{ route('accounting.journals.store') }}" method="POST" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Unit / Yayasan</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Konsolidasi / Yayasan --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal Jurnal *</label>
                    <input type="date" name="entry_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Uraian Jurnal *</label>
                    <input type="text" name="description" required placeholder="Misal: Penyesuaian beban penyusutan / koreksi akun" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>
            </div>

            <div class="overflow-x-auto border border-slate-200 rounded-xl">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                            <th class="py-2.5 px-3">Akun COA *</th>
                            <th class="py-2.5 px-3 w-36 text-right">Debit (Rp)</th>
                            <th class="py-2.5 px-3 w-36 text-right">Kredit (Rp)</th>
                            <th class="py-2.5 px-3">Memo Baris</th>
                            <th class="py-2.5 px-2 w-12 text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <template x-for="(line, idx) in lines" :key="idx">
                            <tr>
                                <td class="p-2">
                                    <select x-bind:name="`lines[${idx}][coa_account_id]`" x-model="line.coa_account_id" required class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5">
                                        <option value="">-- Pilih Akun COA --</option>
                                        @foreach($coaAccounts as $coa)
                                            <option value="{{ $coa->id }}">{{ $coa->code }} &mdash; {{ $coa->name }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="p-2">
                                    <input type="number" min="0" x-bind:name="`lines[${idx}][debit]`" x-model="line.debit" class="w-full text-xs font-mono text-right rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5">
                                </td>
                                <td class="p-2">
                                    <input type="number" min="0" x-bind:name="`lines[${idx}][credit]`" x-model="line.credit" class="w-full text-xs font-mono text-right rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5">
                                </td>
                                <td class="p-2">
                                    <input type="text" x-bind:name="`lines[${idx}][memo]`" x-model="line.memo" placeholder="Catatan opsional" class="w-full text-xs rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5">
                                </td>
                                <td class="p-2 text-center">
                                    <button type="button" @click="removeLine(idx)" x-show="lines.length > 2" class="text-rose-600 hover:text-rose-800 font-bold text-xs cursor-pointer">
                                        &times;
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                    <tfoot>
                        <tr class="bg-slate-50 font-bold border-t border-slate-200">
                            <td class="py-2.5 px-3 text-right uppercase text-[10px] text-slate-500">Total Pengecekan Keseimbangan</td>
                            <td class="py-2.5 px-3 text-right font-mono text-emerald-700" x-text="formatRp(totalDebit())"></td>
                            <td class="py-2.5 px-3 text-right font-mono text-rose-700" x-text="formatRp(totalCredit())"></td>
                            <td colspan="2" class="py-2.5 px-3 text-[11px]">
                                <span x-show="isBalanced()" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">SEIMBANG</span>
                                <span x-show="!isBalanced()" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">BELUM SEIMBANG</span>
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex justify-end">
                <button type="submit" :disabled="!isBalanced()" :class="isBalanced() ? 'bg-[#0B3B6F] hover:bg-[#082d54] cursor-pointer' : 'bg-slate-300 cursor-not-allowed'" class="px-5 py-2 rounded-xl text-white font-bold text-xs transition">
                    Posting Jurnal Manual
                </button>
            </div>
        </form>
    </div>
    @endcan

    <!-- Tabel Daftar Jurnal -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">No. Jurnal &amp; Tanggal</th>
                        <th class="py-3 px-3">Unit</th>
                        <th class="py-3 px-4">Uraian &amp; Rincian Akun</th>
                        <th class="py-3 px-3 text-right">Debit</th>
                        <th class="py-3 px-3 text-right">Kredit</th>
                        <th class="py-3 px-4">Pembuat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($journals as $j)
                        <tr class="hover:bg-slate-50/70 align-top">
                            <td class="py-3 px-4">
                                <div class="font-mono font-bold text-slate-900">{{ $j->journal_number }}</div>
                                <div class="text-[11px] font-mono text-slate-500 mt-0.5">{{ $j->entry_date?->format('d/m/Y') }}</div>
                                <span class="inline-block mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold {{ $j->is_auto ? 'bg-slate-100 text-slate-600' : 'bg-indigo-100 text-indigo-700' }}">
                                    {{ $j->is_auto ? 'Auto' : 'Manual' }}
                                </span>
                            </td>
                            <td class="py-3 px-3 font-semibold text-slate-700">{{ $j->unit?->code ?? 'YAYASAN' }}</td>
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900 mb-1.5">{{ $j->description }}</div>
                                <div class="space-y-1 bg-slate-50 p-2 rounded-lg border border-slate-100">
                                    @foreach($j->lines as $line)
                                        <div class="flex items-center justify-between gap-4 text-[11px]">
                                            <div class="{{ $line->credit > 0 && $line->debit === 0 ? 'pl-4 text-slate-600' : 'font-semibold text-slate-800' }}">
                                                <span class="font-mono text-slate-500">{{ $line->coaAccount?->code }}</span>
                                                {{ $line->coaAccount?->name }}
                                                @if($line->memo)
                                                    <span class="text-slate-400">&mdash; {{ $line->memo }}</span>
                                                @endif
                                            </div>
                                            <div class="font-mono whitespace-nowrap">
                                                @if($line->debit > 0)
                                                    <span class="text-emerald-700 font-bold">D: {{ format_rupiah($line->debit) }}</span>
                                                @endif
                                                @if($line->credit > 0)
                                                    <span class="text-rose-700 font-bold">K: {{ format_rupiah($line->credit) }}</span>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">{{ format_rupiah($j->total_debit) }}</td>
                            <td class="py-3 px-3 text-right font-mono font-bold text-rose-700 whitespace-nowrap">{{ format_rupiah($j->total_credit) }}</td>
                            <td class="py-3 px-4 text-slate-600 text-[11px]">{{ $j->creator?->name ?? 'Sistem' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">Belum ada entri jurnal akuntansi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($journals->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $journals->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
