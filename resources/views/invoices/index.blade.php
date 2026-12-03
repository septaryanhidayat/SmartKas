@extends('layouts.app', ['title' => 'Daftar Tagihan Siswa'])

@section('content')
<div class="space-y-6" x-data="{ newCatModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Tagihan &amp; Billing Siswa</h2>
            <p class="text-xs text-slate-500 mt-0.5">Default menampilkan tagihan belum lunas agar yang sudah dibayar tidak menumpuk; pilih Status "Semua Status" atau "Lunas" untuk melihat histori.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'))
                <button type="button" @click="newCatModal = true" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition cursor-pointer">
                    + Buat Kategori
                </button>
            @endif
            <a href="{{ route('invoices.export-excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Download Excel
            </a>
            <a href="{{ route('invoices.export-pdf', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm transition">
                Download PDF
            </a>
            <a href="{{ route('invoices.create', ['tab' => 'free']) }}" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs shadow-sm transition">
                + Tagihan Bebas
            </a>
            <a href="{{ route('invoices.create') }}" class="px-4 py-2 rounded-xl bg-[#0B3B6F] hover:bg-[#062547] text-white font-bold text-xs shadow-md transition flex items-center gap-1.5">
                + Generate Tagihan
            </a>
        </div>
    </div>

    <!-- Summary Bar -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Total Tagihan Net (Terfilter)</span>
            <div class="text-lg font-black text-slate-900 mt-1 font-mono">{{ format_rupiah($summaryNet) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-emerald-600 uppercase">Sudah Dibayar</span>
            <div class="text-lg font-black text-emerald-700 mt-1 font-mono">{{ format_rupiah($summaryPaid) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs">
            <span class="text-[11px] font-bold text-amber-700 uppercase">Sisa Belum Dibayar</span>
            <div class="text-lg font-black text-amber-700 mt-1 font-mono">{{ format_rupiah($summaryRemaining) }}</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('invoices.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit Sekolah</label>
                    <select name="unit_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kelas</label>
                <select name="classroom_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Kelas --</option>
                    @foreach($classrooms as $c)
                        <option value="{{ $c->id }}" {{ (string)$classroomId === (string)$c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kategori Tagihan</label>
                <select name="fee_category_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Kategori --</option>
                    @foreach($feeCategories as $cat)
                        <option value="{{ $cat->id }}" {{ (string)$feeCategoryId === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun Ajaran</label>
                <select name="academic_year_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua TA --</option>
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->id }}" {{ (string)$academicYearId === (string)$ay->id ? 'selected' : '' }}>TA {{ $ay->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Status Pembayaran</label>
                <select name="status" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="open" {{ $status === 'open' ? 'selected' : '' }}>Belum Lunas (Unpaid &amp; Cicilan)</option>
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>Semua Status (Termasuk Lunas)</option>
                    <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Belum Dibayar (Unpaid)</option>
                    <option value="partial" {{ $status === 'partial' ? 'selected' : '' }}>Cicilan (Partial)</option>
                    <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Sudah Lunas (Paid)</option>
                    <option value="void" {{ $status === 'void' ? 'selected' : '' }}>Batal (Void)</option>
                </select>
            </div>

            <div class="{{ auth()->user()->unit_id ? 'sm:col-span-2 lg:col-span-2' : '' }}">
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari No. Tagihan / Siswa</label>
                <div class="flex gap-2">
                    <input type="text" name="search" value="{{ $search }}" placeholder="No. invoice, nama, NIS..." class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition shrink-0">Filter</button>
                    <a href="{{ route('invoices.index') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold shrink-0">Reset</a>
                </div>
            </div>
        </form>
    </div>

    <!-- Invoices Table -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">No. Tagihan</th>
                        <th class="py-3 px-4">Siswa &amp; Unit</th>
                        <th class="py-3 px-4">Kategori &amp; Item</th>
                        <th class="py-3 px-4">Periode / Tempo</th>
                        <th class="py-3 px-4 text-right">Nominal Tagihan</th>
                        <th class="py-3 px-4 text-right">Dibayar</th>
                        <th class="py-3 px-4 text-right">Sisa Tagihan</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($invoices as $inv)
                        <tr class="hover:bg-slate-50 transition">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <x-code-badge :code="$inv->invoice_number" />
                            </td>
                            <td class="py-3 px-4 min-w-[170px]">
                                <div class="font-bold text-slate-900 leading-snug">{{ $inv->student?->name ?? 'Siswa Arsip' }}</div>
                                <div class="text-[11px] text-slate-500 font-medium mt-0.5">
                                    {{ $inv->unit?->code?->value ?? '-' }} &bull; {{ $inv->student?->classroom?->name ?? 'NIS: ' . ($inv->student?->nis ?? '-') }}
                                </div>
                            </td>
                            <td class="py-3 px-4 font-semibold text-slate-800 min-w-[160px]">
                                <div class="flex flex-wrap items-center gap-1 mb-0.5">
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200">{{ $inv->display_category_name }}</span>
                                    @if($inv->is_free_bill)
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800">Bebas</span>
                                    @endif
                                </div>
                                <div class="leading-snug">{{ $inv->display_title }}</div>
                                @if($inv->discount_amount > 0)
                                    <div class="text-[10px] text-emerald-600 font-medium whitespace-nowrap">Potongan: {{ format_rupiah($inv->discount_amount) }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <div class="font-medium text-slate-700">{{ $inv->billing_month ? "Bln {$inv->billing_month}/{$inv->billing_year}" : 'Insidentil / Bebas' }}</div>
                                <div class="text-[10px] text-slate-400">TA {{ $inv->academicYear?->name ?? '-' }} &bull; {{ $inv->due_date->format('d/m/Y') }}</div>
                            </td>
                            <td class="py-3 px-4 text-right font-medium text-slate-900 font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->net_amount) }}</td>
                            <td class="py-3 px-4 text-right font-medium text-emerald-600 font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->paid_amount) }}</td>
                            <td class="py-3 px-4 text-right font-bold font-mono tabular-nums whitespace-nowrap {{ $inv->remaining_amount > 0 ? 'text-amber-700' : 'text-slate-400' }}">
                                {{ format_rupiah($inv->remaining_amount) }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold inline-block
                                    {{ $inv->status->value === 'paid' ? 'bg-emerald-100 text-emerald-800' : '' }}
                                    {{ $inv->status->value === 'partial' ? 'bg-amber-100 text-amber-800' : '' }}
                                    {{ $inv->status->value === 'unpaid' ? 'bg-rose-100 text-rose-800' : '' }}
                                    {{ $inv->status->value === 'void' ? 'bg-slate-200 text-slate-600' : '' }}
                                ">
                                    {{ $inv->status->label() }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="{{ route('invoices.download', $inv) }}" class="p-1.5 rounded-lg bg-slate-100 hover:bg-emerald-50 text-slate-600 hover:text-emerald-700 transition" title="Cetak / Unduh Invoice PDF">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </a>
                                    @if($inv->status->value !== 'paid' && $inv->status->value !== 'void')
                                        <a href="{{ route('payments.cashier', ['student_id' => $inv->student_id]) }}" class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[10px] transition">
                                            Bayar
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-slate-400">Belum ada data tagihan yang sesuai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($invoices->hasPages())
            <div class="p-4 border-t border-slate-200">
                {{ $invoices->links() }}
            </div>
        @endif
    </div>

    <!-- Modal: Buat Kategori Tagihan -->
    <div x-show="newCatModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.away="newCatModal = false" class="bg-white rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-extrabold text-slate-900">Buat Kategori Tagihan Baru</h3>
            <form action="{{ route('categories.fee-categories.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Kategori *</label>
                    <input type="text" name="name" required placeholder="Misal: Biaya Buku / Kegiatan Tahfidz" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kode Singkat (Opsional)</label>
                    <input type="text" name="code" placeholder="Otomatis jika dikosongkan" class="w-full text-xs font-mono uppercase rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="newCatModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white text-xs font-bold">Simpan Kategori</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
