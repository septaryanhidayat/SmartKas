@extends('layouts.app', ['title' => 'Profil Siswa: ' . $student->name])

@section('content')
<div class="space-y-6">

    <!-- Header & Student Summary -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">{{ $student->name }}</h2>
                <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                    {{ $student->unit->code->value }} • {{ $student->classroom?->name }}
                </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">NIS: <span class="font-mono font-bold text-slate-800">{{ $student->nis }}</span> | Orang Tua: <span class="font-bold text-slate-800">{{ $student->parent_name }}</span> (WA: {{ $student->parent_whatsapp }})</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('savings.student', $student) }}" class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs shadow-sm transition">
                Tabungan: {{ format_rupiah($student->savings_balance) }}
            </a>
            @if($unpaidInvoices->isNotEmpty())
                <a href="{{ route('invoices.student-bundle-pdf', $student) }}" target="_blank" class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm transition">
                    Cetak Invoice Gabungan
                </a>
            @endif
            @can('generate-invoices')
                <a href="{{ route('invoices.create', ['tab' => 'free', 'student_id' => $student->id]) }}" class="px-4 py-2.5 rounded-xl bg-[#0B3B6F] hover:bg-[#062547] text-white font-bold text-xs shadow-sm transition">
                    + Tagihan Bebas / Multi-Item
                </a>
            @endcan
            <a href="{{ route('payments.cashier', ['student_id' => $student->id]) }}" class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs shadow-md transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                Buka Kasir Pembayaran Siswa
            </a>
        </div>
    </div>

    <!-- Active Discounts Section -->
    <div class="bg-emerald-50/60 p-4 rounded-2xl border border-emerald-200 text-xs">
        <h3 class="font-bold text-emerald-950 mb-1">Potongan / Beasiswa Aktif:</h3>
        @forelse($student->studentDiscounts as $sd)
            <div class="inline-flex items-center gap-2 px-3 py-1 bg-white rounded-lg border border-emerald-300 text-emerald-800 font-semibold mr-2 my-1">
                <span>{{ $sd->discount->name }}</span>
                <span class="text-[10px] text-emerald-600">({{ $sd->valid_from->format('d/m/Y') }} s/d {{ $sd->valid_until ? $sd->valid_until->format('d/m/Y') : 'Seterusnya' }})</span>
            </div>
        @empty
            <p class="text-emerald-700">Siswa ini membayar tagihan dengan tarif reguler penuh (tanpa beasiswa).</p>
        @endforelse
    </div>

    <!-- Tagihan Aktif / Belum Dibayar (Tagihan lunas tidak muncul di sini!) -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <div>
                <h3 class="font-bold text-base text-slate-900">Tagihan Siswa Belum Dibayar ({{ $unpaidInvoices->count() }} Item)</h3>
                <p class="text-[11px] text-slate-500">Hanya menampilkan tagihan terbuka (Belum Lunas / Cicilan). Tagihan yang sudah dibayar otomatis hilang dari daftar ini.</p>
            </div>
            <div class="text-right">
                <span class="text-[10px] font-bold text-slate-400 uppercase block">Total Sisa Tagihan</span>
                <span class="text-base font-black font-mono text-amber-700">{{ format_rupiah((int) $unpaidInvoices->sum(fn ($i) => $i->remaining_amount)) }}</span>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-400 font-bold uppercase tracking-wider">
                        <th class="py-3 px-4">No. Tagihan</th>
                        <th class="py-3 px-4">Kategori &amp; Komponen Biaya</th>
                        <th class="py-3 px-4">Bulan/Tahun</th>
                        <th class="py-3 px-4">Jatuh Tempo</th>
                        <th class="py-3 px-4 text-right">Tagihan Net</th>
                        <th class="py-3 px-4 text-right">Sudah Dibayar</th>
                        <th class="py-3 px-4 text-right">Sisa Tagihan</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-center">Invoice</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($unpaidInvoices as $inv)
                        <tr class="hover:bg-slate-50">
                            <td class="py-3 px-4 whitespace-nowrap">
                                <x-code-badge :code="$inv->invoice_number" />
                            </td>
                            <td class="py-3 px-4">
                                <div class="text-[10px] font-bold text-teal-700">{{ $inv->display_category_name }}</div>
                                <div class="font-semibold text-slate-900">{{ $inv->display_title }}</div>
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">{{ $inv->billing_month ? "{$inv->billing_month}/{$inv->billing_year}" : '-' }}</td>
                            <td class="py-3 px-4 whitespace-nowrap font-mono">{{ $inv->due_date->format('d/m/Y') }}</td>
                            <td class="py-3 px-4 text-right font-medium font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->net_amount) }}</td>
                            <td class="py-3 px-4 text-right font-medium text-emerald-600 font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->paid_amount) }}</td>
                            <td class="py-3 px-4 text-right font-bold font-mono tabular-nums whitespace-nowrap text-amber-700">
                                {{ format_rupiah($inv->remaining_amount) }}
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold inline-block {{ $inv->status->value === 'partial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800' }}">
                                    {{ $inv->status->label() }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <a href="{{ route('invoices.download', $inv) }}" class="inline-flex items-center px-2 py-1 rounded-lg bg-slate-100 hover:bg-emerald-50 text-slate-700 hover:text-emerald-700 font-bold text-[10px] transition" title="Unduh Invoice PDF">
                                    PDF
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-emerald-700 font-bold">Tidak ada tagihan yang belum dibayar (seluruh tagihan lunas).</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Arsip Tagihan Sudah Lunas (Terpisah dari Tagihan Aktif) -->
    @if($settledInvoices->isNotEmpty())
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden" x-data="{ showSettled: false }">
            <button type="button" @click="showSettled = !showSettled" class="w-full p-4 flex items-center justify-between text-left bg-slate-50 hover:bg-slate-100 transition cursor-pointer">
                <div>
                    <h3 class="font-bold text-sm text-slate-700">Arsip Tagihan Sudah Lunas / Void ({{ $settledInvoices->count() }} Item)</h3>
                    <p class="text-[11px] text-slate-400">Klik untuk melihat histori tagihan yang telah dilunasi.</p>
                </div>
                <span class="text-xs font-bold text-[#0B3B6F]" x-text="showSettled ? 'Tutup Arsip' : 'Tampilkan Arsip'"></span>
            </button>
            <div x-show="showSettled" x-cloak class="overflow-x-auto border-t border-slate-200">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-400 font-bold uppercase tracking-wider">
                            <th class="py-2.5 px-4">No. Tagihan</th>
                            <th class="py-2.5 px-4">Komponen Biaya</th>
                            <th class="py-2.5 px-4">Periode</th>
                            <th class="py-2.5 px-4 text-right">Nominal Net</th>
                            <th class="py-2.5 px-4 text-right">Terbayar</th>
                            <th class="py-2.5 px-4 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($settledInvoices as $inv)
                            <tr class="hover:bg-slate-50">
                                <td class="py-2.5 px-4 whitespace-nowrap"><x-code-badge :code="$inv->invoice_number" /></td>
                                <td class="py-2.5 px-4 font-semibold text-slate-700">{{ $inv->display_title }}</td>
                                <td class="py-2.5 px-4 whitespace-nowrap">{{ $inv->billing_month ? "{$inv->billing_month}/{$inv->billing_year}" : '-' }}</td>
                                <td class="py-2.5 px-4 text-right font-mono">{{ format_rupiah($inv->net_amount) }}</td>
                                <td class="py-2.5 px-4 text-right font-mono text-emerald-700">{{ format_rupiah($inv->paid_amount) }}</td>
                                <td class="py-2.5 px-4 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">{{ $inv->status->label() }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
@endsection
