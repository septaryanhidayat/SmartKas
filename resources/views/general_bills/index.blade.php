@extends('layouts.app', ['title' => 'Tagihan Bebas Non-Siswa (Umum)'])

@section('content')
<div class="space-y-6" x-data="{ payModal: null, payImmediately: false }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Tagihan &amp; Penerimaan Bebas (Non-Siswa / Umum)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Input tagihan atau penerimaan bebas pihak umum/instansi/guru/donatur — langsung masuk Buku Kas Umum, Piutang &amp; Jurnal.</p>
        </div>
        <div class="px-4 py-2 rounded-xl bg-amber-50 border border-amber-200 text-xs">
            <span class="text-amber-700 font-semibold">Sisa Piutang Bebas Umum:</span>
            <strong class="text-amber-900 font-mono ml-1">{{ format_rupiah($totalReceivable) }}</strong>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Input Form -->
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs self-start">
            <h3 class="font-extrabold text-sm text-slate-900 mb-3">+ Input Tagihan Bebas Baru</h3>
            <form action="{{ route('general-bills.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Unit / Yayasan *</label>
                    <select name="unit_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        @foreach($units as $u)
                            <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->code->value }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Pihak / Pembayar *</label>
                        <input type="text" name="payer_name" required placeholder="Nama orang/instansi" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Jenis Pihak</label>
                        <select name="payer_type" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <option value="umum">Umum / Orang Tua</option>
                            <option value="instansi">Instansi / Mitra</option>
                            <option value="guru">Guru / Pegawai</option>
                            <option value="donatur">Donatur</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Kategori Bebas *</label>
                        <input type="text" name="category_name" required placeholder="Sewa / Kantin / Kegiatan" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Pos Pendapatan COA</label>
                        <select name="coa_account_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($revenueCoas as $coa)
                                <option value="{{ $coa->id }}" {{ $coa->code === '4203' ? 'selected' : '' }}>{{ $coa->code }} - {{ $coa->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Judul Tagihan *</label>
                    <input type="text" name="title" required placeholder="Misal: Sewa Kantin Bulan Desember 2026" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nominal (Rp) *</label>
                        <input type="number" name="amount" required min="1000" class="w-full text-xs font-mono font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Jatuh Tempo</label>
                        <input type="date" name="due_date" value="{{ now()->addDays(7)->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>

                <label class="flex items-center gap-2 text-xs font-bold text-teal-800 pt-1 cursor-pointer">
                    <input type="checkbox" name="pay_immediately" value="1" x-model="payImmediately" class="rounded text-teal-600">
                    <span>Langsung Terima Pembayaran (Lunas Masuk Kas)</span>
                </label>

                <div x-show="payImmediately" x-cloak class="p-3 rounded-xl bg-teal-50 border border-teal-200 space-y-2">
                    <div>
                        <label class="block text-[10px] font-bold text-teal-800 uppercase mb-1">Akun Kas / Bank Penerima *</label>
                        <select name="cash_account_id" :required="payImmediately" class="w-full text-xs rounded-lg border border-teal-200 bg-white px-2.5 py-2">
                            @foreach($cashAccounts as $ca)
                                <option value="{{ $ca->id }}">{{ $ca->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-teal-800 uppercase mb-1">Metode</label>
                        <select name="payment_method" class="w-full text-xs rounded-lg border border-teal-200 bg-white px-2.5 py-2">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="qris">QRIS</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="w-full py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs shadow-sm cursor-pointer">
                    Simpan ke Sistem &rarr;
                </button>
            </form>
        </div>

        <!-- Bills List -->
        <div class="lg:col-span-8 space-y-4">
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
                <form method="GET" action="{{ route('general-bills.index') }}" class="flex flex-wrap gap-2">
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari kode, pembayar, judul..." class="flex-1 min-w-[180px] text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <select name="status" class="text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Status --</option>
                        <option value="unpaid" {{ $status === 'unpaid' ? 'selected' : '' }}>Belum Lunas</option>
                        <option value="partial" {{ $status === 'partial' ? 'selected' : '' }}>Cicilan</option>
                        <option value="paid" {{ $status === 'paid' ? 'selected' : '' }}>Lunas</option>
                    </select>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">Filter</button>
                </form>
            </div>

            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase">
                                <th class="py-3 px-4">No. Tagihan</th>
                                <th class="py-3 px-4">Pembayar &amp; Unit</th>
                                <th class="py-3 px-4">Judul &amp; Kategori</th>
                                <th class="py-3 px-4 text-right">Nominal</th>
                                <th class="py-3 px-4 text-right">Sisa</th>
                                <th class="py-3 px-4 text-center">Status</th>
                                <th class="py-3 px-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($bills as $b)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-3 px-4 font-mono font-bold text-slate-700 whitespace-nowrap">{{ $b->bill_number }}</td>
                                    <td class="py-3 px-4">
                                        <div class="font-bold text-slate-900">{{ $b->payer_name }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $b->unit?->code?->value }} &bull; {{ ucfirst($b->payer_type) }}</div>
                                    </td>
                                    <td class="py-3 px-4">
                                        <div class="font-semibold text-slate-800">{{ $b->title }}</div>
                                        <div class="text-[10px] text-teal-700 font-bold">{{ $b->category_name }}</div>
                                    </td>
                                    <td class="py-3 px-4 text-right font-mono font-medium whitespace-nowrap">{{ format_rupiah($b->amount) }}</td>
                                    <td class="py-3 px-4 text-right font-mono font-bold text-amber-700 whitespace-nowrap">{{ format_rupiah($b->remaining_amount) }}</td>
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $b->status->value === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $b->status->label() }}
                                        </span>
                                    </td>
                                    <td class="py-3 px-4 text-center whitespace-nowrap">
                                        @if($b->remaining_amount > 0)
                                            <button type="button" @click="payModal = {{ json_encode(['url' => route('general-bills.pay', $b), 'title' => $b->title, 'remaining' => $b->remaining_amount]) }}"
                                                    class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[10px] cursor-pointer">
                                                Bayar
                                            </button>
                                        @else
                                            <span class="text-[10px] text-emerald-600 font-bold">Selesai</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="py-8 text-center text-slate-400">Belum ada tagihan bebas non-siswa.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($bills->hasPages())
                    <div class="p-4 border-t border-slate-200">{{ $bills->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    <!-- Modal: Pay General Bill -->
    <div x-show="payModal !== null" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.away="payModal = null" class="bg-white rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-extrabold text-slate-900">Terima Pembayaran Tagihan Bebas</h3>
            <template x-if="payModal">
                <form :action="payModal.url" method="POST" class="space-y-3">
                    @csrf
                    <div class="text-xs font-bold text-slate-700" x-text="payModal.title"></div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Akun Kas / Bank Penerima *</label>
                        <select name="cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($cashAccounts as $ca)
                                <option value="{{ $ca->id }}">{{ $ca->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nominal Bayar *</label>
                            <input type="number" name="amount" :value="payModal.remaining" :max="payModal.remaining" min="1" required class="w-full text-xs font-mono font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Metode</label>
                            <select name="payment_method" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                <option value="cash">Tunai</option>
                                <option value="transfer">Transfer Bank</option>
                                <option value="qris">QRIS</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Catatan</label>
                        <input type="text" name="notes" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="payModal = null" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold">Batal</button>
                        <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 text-white text-xs font-bold">Simpan Pembayaran</button>
                    </div>
                </form>
            </template>
        </div>
    </div>

</div>
@endsection
