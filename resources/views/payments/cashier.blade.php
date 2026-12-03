@extends('layouts.app', ['title' => 'Kasir Pembayaran SPP (POS)'])

@section('content')
<div class="space-y-6" x-data="cashierSearch({
    searchUrl: '{{ route('payments.cashier.search-students') }}',
    initialQuery: @js($search ?? ''),
    unitId: @js((string)($unitId ?? ''))
})">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-400 text-slate-950 uppercase tracking-wide">Point of Sale</span>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Kasir Penerimaan Pembayaran SPP</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Cari cepat nama/NIS siswa (termasuk alumni dengan tunggakan tahun lalu), centang tagihan, dan cetak e-Kwitansi PDF.</p>
        </div>

        @can('generate-invoices')
            <a href="{{ route('invoices.create', ['tab' => 'free', 'student_id' => $selectedStudent?->id]) }}"
               class="px-4 py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs shadow-md transition inline-flex items-center gap-1.5 self-start">
                + Buat Tagihan Bebas {{ $selectedStudent ? 'untuk ' . $selectedStudent->name : '' }}
            </a>
        @endcan
    </div>

    <!-- Step 1: Select Student with Live Name Search -->
    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
        <form method="GET" action="{{ route('payments.cashier') }}" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">1. Filter Unit</label>
                    <select name="unit_id" x-model="unitId" onchange="this.form.submit()" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                        <option value="">-- Semua Unit Sekolah --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <!-- Live Name Search Filter -->
            <div class="{{ auth()->user()->unit_id ? 'md:col-span-5' : 'md:col-span-4' }} relative">
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">2. Cari Cepat Nama / NIS Siswa</label>
                <div class="relative">
                    <input type="text" name="search" x-model="query" @input.debounce.200ms="fetchStudents()" @focus="openResults = true"
                           autocomplete="off"
                           placeholder="Ketik nama siswa atau NIS..."
                           class="w-full text-xs font-bold rounded-xl border border-teal-400 bg-teal-50/30 pl-9 pr-3 py-2.5 text-slate-900 focus:ring-2 focus:ring-teal-500">
                    <svg class="w-4 h-4 text-teal-600 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                <!-- Live Dropdown Results -->
                <div x-show="openResults && results.length > 0" x-cloak @click.away="openResults = false"
                     class="absolute left-0 right-0 mt-1.5 bg-white border border-slate-200 rounded-xl shadow-2xl z-30 max-h-72 overflow-y-auto divide-y divide-slate-100">
                    <template x-for="item in results" :key="item.id">
                        <a :href="item.url" class="flex items-center justify-between px-3.5 py-2.5 hover:bg-teal-50 transition text-xs">
                            <div>
                                <div class="font-bold text-slate-900" x-text="item.name"></div>
                                <div class="text-[10px] text-slate-500">
                                    <span class="font-mono" x-text="item.nis"></span> &bull;
                                    <span x-text="item.unit_code + ' / ' + item.classroom"></span>
                                    <template x-if="!item.is_active">
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold" x-text="item.status_label"></span>
                                    </template>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                  :class="item.unpaid_count > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'"
                                  x-text="item.unpaid_count > 0 ? item.unpaid_count + ' Tunggakan' : 'Lunas'"></span>
                        </a>
                    </template>
                </div>
            </div>

            <div class="{{ auth()->user()->unit_id ? 'md:col-span-5' : 'md:col-span-3' }}">
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">3. Atau Pilih Dari Daftar</label>
                <select name="student_id" onchange="this.form.submit()" class="w-full text-xs font-bold rounded-xl border border-emerald-400 bg-emerald-50/30 px-3 py-2.5 text-slate-900 focus:ring-2 focus:ring-emerald-500">
                    <option value="">-- Pilih Nama / NIS Siswa --</option>
                    @foreach($students as $st)
                        <option value="{{ $st->id }}" {{ $selectedStudent && $selectedStudent->id === $st->id ? 'selected' : '' }}>
                            {{ $st->name }} ({{ $st->nis }} - {{ $st->unit?->code?->value }} / {{ $st->classroom?->name ?? '-' }}){{ ($st->trashed() || $st->status->value !== 'active') ? ' [' . ($st->trashed() ? 'Arsip' : $st->status->label()) . ']' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="md:col-span-2">
                <button type="submit" class="w-full py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs transition cursor-pointer">
                    Cari Siswa
                </button>
            </div>
        </form>
    </div>

    @if($selectedStudent)
        <!-- Selected Student Bio & Active Discounts -->
        <div class="bg-gradient-to-r from-emerald-900 to-teal-950 p-5 rounded-2xl text-white shadow-md flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <h3 class="text-xl font-black text-white tracking-tight">{{ $selectedStudent->name }}</h3>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-800 text-emerald-200">
                        {{ $selectedStudent->unit->code->value }} • {{ $selectedStudent->classroom?->name ?? 'Tanpa Kelas' }}
                    </span>
                    @if($selectedStudent->trashed() || $selectedStudent->status->value !== 'active')
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-500/80 text-white">
                            Status: {{ $selectedStudent->trashed() ? 'Arsip' : $selectedStudent->status->label() }}
                        </span>
                    @endif
                </div>
                <div class="text-xs text-emerald-300 mt-1 space-x-3">
                    <span>NIS: <strong>{{ $selectedStudent->nis }}</strong></span>
                    <span>Wali: <strong>{{ $selectedStudent->parent_name }}</strong></span>
                    <span>WA: <strong>{{ $selectedStudent->parent_whatsapp }}</strong></span>
                    <span>Tabungan: <strong>{{ format_rupiah($selectedStudent->savings_balance) }}</strong></span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @if($unpaidInvoices->isNotEmpty())
                    <a href="{{ route('invoices.student-bundle-pdf', $selectedStudent) }}" target="_blank"
                       class="px-3.5 py-2 rounded-xl bg-white/15 hover:bg-white/25 border border-white/20 text-white font-bold text-xs transition inline-flex items-center gap-1.5">
                        Cetak Invoice Gabungan
                    </a>
                @endif
                @if($selectedStudent->studentDiscounts->isNotEmpty())
                    <div class="bg-white/10 px-3 py-2 rounded-xl border border-white/10 text-xs">
                        <span class="text-emerald-300 font-bold">Beasiswa:</span>
                        @foreach($selectedStudent->studentDiscounts as $sd)
                            <span class="font-semibold text-white">{{ $sd->discount->name }}</span>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        @if($unpaidInvoices->isEmpty())
            <div class="bg-white p-10 rounded-2xl border border-slate-200/80 text-center text-slate-400">
                <svg class="w-12 h-12 mx-auto text-emerald-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div class="text-base font-bold text-slate-800">Alhamdulillah, Tidak Ada Tunggakan!</div>
                <p class="text-xs mt-1">Seluruh tagihan siswa ini telah lunas tercatat di sistem.</p>
            </div>
        @else
            <!-- Payment Form with Cart / Allocation Table -->
            <form action="{{ route('payments.store') }}" method="POST" id="paymentForm" class="space-y-6">
                @csrf
                <input type="hidden" name="student_id" value="{{ $selectedStudent->id }}">

                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                    <div class="p-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700 uppercase tracking-wider">Daftar Tagihan Belum Lunas (Centang yang akan dibayar)</span>
                        <span class="text-xs text-slate-500">Mendukung cicilan &amp; pelunasan tunggakan tahun lalu</span>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead>
                                <tr class="border-b border-slate-200 text-slate-400 font-bold uppercase tracking-wider">
                                    <th class="py-3 px-4 w-10 text-center">Pilih</th>
                                    <th class="py-3 px-4">No. Tagihan</th>
                                    <th class="py-3 px-4">Tahun Ajaran</th>
                                    <th class="py-3 px-4">Komponen / Item</th>
                                    <th class="py-3 px-4">Periode</th>
                                    <th class="py-3 px-4 text-right">Tagihan Net</th>
                                    <th class="py-3 px-4 text-right">Sisa Belum Dibayar</th>
                                    <th class="py-3 px-4 text-right w-44">Jumlah Dibayar (Rp)</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach($unpaidInvoices as $index => $inv)
                                    @php
                                        $isPrevAy = $activeAcademicYear && (int)$inv->academic_year_id !== (int)$activeAcademicYear->id;
                                    @endphp
                                    <tr class="hover:bg-slate-50/80 transition {{ $isPrevAy ? 'bg-rose-50/30' : '' }}" x-data="{ checked: true, amount: {{ $inv->remaining_amount }} }">
                                        <td class="py-3 px-4 text-center">
                                            <input type="checkbox" x-model="checked" name="items[{{ $index }}][invoice_id]" value="{{ $inv->id }}" class="rounded text-teal-600 focus:ring-teal-500 w-4 h-4 cursor-pointer item-checkbox">
                                        </td>
                                        <td class="py-3 px-4 whitespace-nowrap"><x-code-badge :code="$inv->invoice_number" /></td>
                                        <td class="py-3 px-4 whitespace-nowrap">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isPrevAy ? 'bg-rose-100 text-rose-800' : 'bg-teal-100 text-teal-800' }}">
                                                {{ $inv->academicYear?->name ?? '-' }} {{ $isPrevAy ? '(TA Lalu)' : '' }}
                                            </span>
                                        </td>
                                        <td class="py-3 px-4 font-semibold text-slate-900">
                                            <div class="text-[10px] text-slate-400 uppercase font-bold">{{ $inv->display_category_name }}</div>
                                            <div>{{ $inv->display_title }}</div>
                                            @if($inv->discount_amount > 0)
                                                <div class="text-[10px] text-emerald-600 whitespace-nowrap">Diskon: {{ format_rupiah($inv->discount_amount) }}</div>
                                            @endif
                                        </td>
                                        <td class="py-3 px-4 text-slate-600 whitespace-nowrap">{{ $inv->billing_month ? "{$inv->billing_month}/{$inv->billing_year}" : '-' }}</td>
                                        <td class="py-3 px-4 text-right font-medium text-slate-700 font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->net_amount) }}</td>
                                        <td class="py-3 px-4 text-right font-bold text-amber-700 font-mono tabular-nums whitespace-nowrap">{{ format_rupiah($inv->remaining_amount) }}</td>
                                        <td class="py-3 px-4 text-right">
                                            <input type="number" name="items[{{ $index }}][amount]" x-model.number="amount" :disabled="!checked" max="{{ $inv->remaining_amount }}" min="1"
                                                class="w-full text-right font-bold text-xs rounded-xl border border-slate-300 bg-white px-3 py-1.5 focus:ring-2 focus:ring-teal-500 disabled:bg-slate-100 disabled:text-slate-400">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Payment Details Card -->
                <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs">
                    <h4 class="font-bold text-base text-slate-900 mb-4">Detail Transaksi Pembayaran</h4>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Akun Kas / Bank Penerima *</label>
                            <select name="cash_account_id" required class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                @foreach($cashAccounts as $ca)
                                    <option value="{{ $ca->id }}">{{ $ca->name }} (Saldo: {{ format_rupiah($ca->current_balance) }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Metode Pembayaran *</label>
                            <select name="payment_method" required class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                <option value="cash">Tunai (Kasir)</option>
                                <option value="transfer">Transfer Bank Manual</option>
                                <option value="qris">QRIS Yayasan</option>
                                <option value="virtual_account">Virtual Account</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">No. Referensi / Bukti Transfer (Opsional)</label>
                            <input type="text" name="reference_number" placeholder="Misal: TRF-123456" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div class="mt-6 pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
                        <div class="text-xs text-slate-500">
                            * Kwitansi PDF resmi berkop surat sekolah akan otomatis dibuat dan siap dicetak / dikirim via WhatsApp.
                        </div>

                        <button type="submit" class="w-full sm:w-auto px-6 py-3 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-sm shadow-lg shadow-amber-500/20 transition flex items-center justify-center gap-2 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            Simpan Pembayaran &amp; Buat Kwitansi
                        </button>
                    </div>
                </div>

            </form>
        @endif
    @endif

</div>

<script>
function cashierSearch(config) {
    return {
        searchUrl: config.searchUrl,
        query: config.initialQuery || '',
        unitId: config.unitId || '',
        results: [],
        openResults: false,
        async fetchStudents() {
            const q = this.query.trim();
            if (q.length < 1) {
                this.results = [];
                return;
            }
            const params = new URLSearchParams({ q, unit_id: this.unitId });
            const res = await fetch(`${this.searchUrl}?${params.toString()}`, {
                headers: { 'Accept': 'application/json' }
            });
            if (res.ok) {
                const data = await res.json();
                this.results = data.students || [];
                this.openResults = true;
            }
        }
    }
}
</script>
@endsection
