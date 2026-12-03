@extends('layouts.app', ['title' => 'Kas Kecil (Petty Cash)'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Manajemen Kas Kecil (Petty Cash)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Monitoring saldo kas kecil per unit, pengisian kembali (top-up), dan pencatatan pengeluaran operasional harian.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('reports.cash-ledger') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Buku Kas Umum
            </a>
            <a href="{{ route('accounting.cash-transactions') }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm transition">
                Pemasukan / Pengeluaran &amp; Transfer Kas
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.petty-cash') }}" class="grid grid-cols-1 sm:grid-cols-4 gap-3 items-end">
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
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Dari Tanggal</label>
                <input type="date" name="start_date" value="{{ $startDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Sampai Tanggal</label>
                <input type="date" name="end_date" value="{{ $endDate->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs cursor-pointer">Tampilkan Data</button>
            </div>
        </form>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 uppercase">Total Saldo Kas Kecil Saat Ini</span>
            <div class="text-xl font-black text-slate-900 mt-1 font-mono">{{ format_rupiah($summary['total_balance']) }}</div>
        </div>
        <div class="bg-emerald-50 p-4 rounded-2xl border border-emerald-200 shadow-xs">
            <span class="text-[11px] font-bold text-emerald-700 uppercase">Total Top-Up / Masuk Periode Ini</span>
            <div class="text-xl font-black text-emerald-900 mt-1 font-mono">{{ format_rupiah($summary['total_in']) }}</div>
        </div>
        <div class="bg-rose-50 p-4 rounded-2xl border border-rose-200 shadow-xs">
            <span class="text-[11px] font-bold text-rose-700 uppercase">Total Pengeluaran Kas Kecil</span>
            <div class="text-xl font-black text-rose-900 mt-1 font-mono">{{ format_rupiah($summary['total_out']) }}</div>
        </div>
    </div>

    <!-- Akun Kas Kecil per Unit -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @forelse($summary['accounts'] as $acc)
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex items-center justify-between">
                <div>
                    <div class="text-[11px] font-bold text-teal-700 uppercase">{{ $acc->unit?->name ?? 'Yayasan' }}</div>
                    <div class="text-sm font-bold text-slate-900 mt-0.5">{{ $acc->name }}</div>
                    <div class="text-[11px] text-slate-400 font-mono">COA: {{ $acc->coaAccount?->code ?? '1102' }}</div>
                </div>
                <div class="text-right">
                    <div class="text-base font-black text-slate-900 font-mono">{{ format_rupiah($acc->balance) }}</div>
                </div>
            </div>
        @empty
            <div class="col-span-full bg-amber-50 border border-amber-200 text-amber-800 p-4 rounded-2xl text-xs">
                Belum ada akun kas bertipe Kas Kecil (Petty Cash). Tambahkan melalui Pengaturan &rarr; Akun Kas &amp; Bank.
            </div>
        @endforelse
    </div>

    @can('manage-accounting')
    <!-- Action Forms -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Form Pengeluaran Kas Kecil -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Catat Pengeluaran Langsung Kas Kecil</h3>
                <p class="text-[11px] text-slate-500">Langsung memotong saldo Kas Kecil, mencatat di BKU, serta memposting jurnal Beban vs Kas Kecil.</p>
            </div>
            <form action="{{ route('accounting.petty-cash.expense') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Akun Kas Kecil *</label>
                        <select name="cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($summary['accounts'] as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }} ({{ format_rupiah($acc->balance) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Kategori Biaya *</label>
                        <select name="expense_category_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($expenseCategories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }} {{ $cat->unit ? '('.$cat->unit->code.')' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Keperluan / Judul *</label>
                        <input type="text" name="title" required placeholder="Misal: Pembelian ATK & Konsumsi Rapat" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal *</label>
                        <input type="date" name="transaction_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nominal (Rp) *</label>
                        <input type="number" name="amount" min="1" required placeholder="50000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Keterangan Tambahan</label>
                        <input type="text" name="description" placeholder="Catatan nota / kwitansi..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>
                <div class="pt-1">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs cursor-pointer transition">
                        Simpan Pengeluaran Kas Kecil
                    </button>
                </div>
            </form>
        </div>

        <!-- Form Pengisian Kembali (Top-Up) -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Pengisian Kembali Kas Kecil (Top-Up / Imprest)</h3>
                <p class="text-[11px] text-slate-500">Transfer dana dari Kas Tunai atau Rekening Bank Yayasan/Unit menuju akun Kas Kecil.</p>
            </div>
            <form action="{{ route('accounting.transfers.store') }}" method="POST" class="space-y-3">
                @csrf
                <input type="hidden" name="transfer_type" value="petty_cash_topup">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Sumber Dana (Kas/Bank) *</label>
                        <select name="from_cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($sourceAccounts as $src)
                                <option value="{{ $src->id }}">{{ $src->name }} ({{ $src->unit?->code ?? 'YAYASAN' }}) &mdash; {{ format_rupiah($src->balance) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tujuan Kas Kecil *</label>
                        <select name="to_cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($summary['accounts'] as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->unit?->code ?? 'YAYASAN' }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nominal Top-Up (Rp) *</label>
                        <input type="number" name="amount" min="1" required placeholder="1000000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal Transfer *</label>
                        <input type="date" name="transfer_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Catatan / Keterangan</label>
                    <input type="text" name="notes" placeholder="Misal: Pengisian kembali kas kecil bulan berjalan" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>
                <div class="pt-1">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer transition">
                        Proses Top-Up Kas Kecil
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- Mutasi Kas Kecil -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-900">Riwayat Mutasi Kas Kecil ({{ $startDate->format('d/m/Y') }} &ndash; {{ $endDate->format('d/m/Y') }})</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">Akun Kas Kecil</th>
                        <th class="py-3 px-4">Uraian Mutasi</th>
                        <th class="py-3 px-3 text-right">Masuk (Debit)</th>
                        <th class="py-3 px-3 text-right">Keluar (Kredit)</th>
                        <th class="py-3 px-4 text-right">Saldo Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($summary['mutations'] as $mut)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono text-slate-600">{{ $mut->transaction_date?->format('d/m/Y') }}</td>
                            <td class="py-2.5 px-4 font-semibold text-slate-800">{{ $mut->cashAccount?->name }}</td>
                            <td class="py-2.5 px-4 text-slate-700">{{ format_ledger_description($mut->description) }}</td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-emerald-700">
                                {{ $mut->type->value === 'in' ? format_rupiah($mut->amount) : '-' }}
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-bold text-rose-700">
                                {{ $mut->type->value === 'out' ? format_rupiah($mut->amount) : '-' }}
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold text-slate-900">{{ format_rupiah($mut->balance_after) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">Belum ada mutasi kas kecil pada periode ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
