@extends('layouts.app', ['title' => 'Transaksi Non-Siswa & Transfer Kas'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Pemasukan Non-Siswa, Pengeluaran Langsung &amp; Transfer Kas</h2>
            <p class="text-xs text-slate-500 mt-0.5">Pencatatan penerimaan BOS, donasi, wakaf, hibah, sewa, serta mutasi transfer antar rekening bank &amp; kas tunai.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('reports.cash-ledger') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Buku Kas Umum
            </a>
            <a href="{{ route('accounting.petty-cash') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                Kas Kecil
            </a>
            <a href="{{ route('accounting.balance-sheet') }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm transition">
                Neraca &amp; Saldo
            </a>
        </div>
    </div>

    <!-- Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('accounting.cash-transactions') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Filter Unit / Yayasan</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Jenis Transaksi</label>
                <select name="type" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Jenis --</option>
                    <option value="income" {{ $type === 'income' ? 'selected' : '' }}>Pemasukan Non-Siswa / Umum</option>
                    <option value="expense" {{ $type === 'expense' ? 'selected' : '' }}>Pengeluaran Kas Langsung</option>
                </select>
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs cursor-pointer">Tampilkan Data</button>
            </div>
        </form>
    </div>

    @can('manage-accounting')
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Form Pemasukan / Pengeluaran Non-Siswa -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Input Pemasukan / Pengeluaran Non-Siswa</h3>
                <p class="text-[11px] text-slate-500">Otomatis memperbarui saldo Akun Kas, Buku Kas Umum (BKU), dan Jurnal Akuntansi.</p>
            </div>
            <form action="{{ route('accounting.cash-transactions.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Unit Pemilik *</label>
                        <select name="unit_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($units as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Jenis Transaksi *</label>
                        <select name="type" required class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <option value="income">Pemasukan (BOS / Donasi / Wakaf / Lainnya)</option>
                            <option value="expense">Pengeluaran Kas Langsung</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Akun Kas / Bank *</label>
                        <select name="cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($cashAccounts as $ca)
                                <option value="{{ $ca->id }}">{{ $ca->name }} ({{ $ca->unit?->code ?? 'YAYASAN' }}) &mdash; {{ format_rupiah($ca->balance) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Akun Lawan COA *</label>
                        <select name="coa_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            <optgroup label="Akun Pendapatan (Untuk Pemasukan)">
                                @foreach($revenueCoas as $coa)
                                    <option value="{{ $coa->id }}">{{ $coa->code }} &mdash; {{ $coa->name }}</option>
                                @endforeach
                            </optgroup>
                            <optgroup label="Akun Beban / Pengeluaran">
                                @foreach($expenseCoas as $coa)
                                    <option value="{{ $coa->id }}">{{ $coa->code }} &mdash; {{ $coa->name }}</option>
                                @endforeach
                            </optgroup>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Judul / Uraian Transaksi *</label>
                        <input type="text" name="title" required placeholder="Misal: Pencairan Dana BOS Tahap II" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal *</label>
                        <input type="date" name="transaction_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nominal (Rp) *</label>
                        <input type="number" name="amount" min="1" required placeholder="5000000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Pihak / Sumber</label>
                        <input type="text" name="counterparty" placeholder="Misal: Kemenag / Donatur" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">No. Referensi</label>
                        <input type="text" name="reference_number" placeholder="No. Bukti / Transfer" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Catatan Tambahan</label>
                    <input type="text" name="description" placeholder="Keterangan rinci..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>

                <div class="pt-1">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer transition">
                        Simpan Transaksi Non-Siswa
                    </button>
                </div>
            </form>
        </div>

        <!-- Form Transfer Antar Kas / Bank / Antar Unit -->
        <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Transfer Antar Rekening / Setor Tunai / Antar Unit</h3>
                <p class="text-[11px] text-slate-500">Transfer antar unit otomatis mencatat akun perantara 3109 (RK Yayasan) yang saling tereliminasi di Neraca Konsolidasi.</p>
            </div>
            <form action="{{ route('accounting.transfers.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Dari Akun Kas/Bank *</label>
                        <select name="from_cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($cashAccounts as $ca)
                                <option value="{{ $ca->id }}">{{ $ca->name }} ({{ $ca->unit?->code ?? 'YAYASAN' }}) &mdash; {{ format_rupiah($ca->balance) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Ke Akun Kas/Bank Tujuan *</label>
                        <select name="to_cash_account_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach($cashAccounts as $ca)
                                <option value="{{ $ca->id }}">{{ $ca->name }} ({{ $ca->unit?->code ?? 'YAYASAN' }})</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Jenis Mutasi *</label>
                        <select name="transfer_type" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                            @foreach(\App\Enums\CashTransferType::cases() as $tt)
                                <option value="{{ $tt->value }}">{{ $tt->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal Transfer *</label>
                        <input type="date" name="transfer_date" value="{{ date('Y-m-d') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nominal Transfer (Rp) *</label>
                        <input type="number" name="amount" min="1" required placeholder="2500000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">No. Referensi Slip</label>
                        <input type="text" name="reference_number" placeholder="Opsional" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Catatan Transfer</label>
                    <input type="text" name="notes" placeholder="Misal: Setoran kas tunai unit ke rekening bank Yayasan" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>

                <div class="pt-1">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B3B6F] hover:bg-[#082d54] text-white font-bold text-xs cursor-pointer transition">
                        Proses Transfer Dana
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- Daftar Transaksi Non-Siswa -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-900">Riwayat Pemasukan Non-Siswa &amp; Pengeluaran Langsung</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">No. Transaksi</th>
                        <th class="py-3 px-3">Tanggal</th>
                        <th class="py-3 px-3">Unit</th>
                        <th class="py-3 px-3">Jenis</th>
                        <th class="py-3 px-4">Judul &amp; Pihak</th>
                        <th class="py-3 px-3">Akun Kas / COA</th>
                        <th class="py-3 px-4 text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transactions as $tx)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-700">{{ $tx->transaction_number }}</td>
                            <td class="py-2.5 px-3 font-mono text-slate-600">{{ $tx->transaction_date?->format('d/m/Y') }}</td>
                            <td class="py-2.5 px-3 font-semibold text-slate-700">{{ $tx->unit?->code ?? 'YAYASAN' }}</td>
                            <td class="py-2.5 px-3">
                                @if($tx->type->value === 'income')
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]">Pemasukan</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]">Pengeluaran</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-4">
                                <div class="font-bold text-slate-900">{{ $tx->title }}</div>
                                @if($tx->counterparty || $tx->description)
                                    <div class="text-[11px] text-slate-500">{{ trim(($tx->counterparty ? $tx->counterparty.' — ' : '').($tx->description ?? ''), ' —') }}</div>
                                @endif
                            </td>
                            <td class="py-2.5 px-3">
                                <div class="font-semibold text-slate-800">{{ $tx->cashAccount?->name }}</div>
                                <div class="text-[10px] font-mono text-slate-500">{{ $tx->coaAccount?->code }} {{ $tx->coaAccount?->name }}</div>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-black {{ $tx->type->value === 'income' ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ format_rupiah($tx->amount) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-8 text-center text-slate-400">Belum ada catatan pemasukan non-siswa atau pengeluaran langsung.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="px-5 py-3 border-t border-slate-100">
                {{ $transactions->links() }}
            </div>
        @endif
    </div>

    <!-- Riwayat Transfer Antar Kas -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200">
            <h3 class="text-sm font-bold text-slate-900">Riwayat Transfer Antar Rekening / Antar Unit</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">No. Transfer</th>
                        <th class="py-3 px-3">Tanggal</th>
                        <th class="py-3 px-3">Jenis</th>
                        <th class="py-3 px-4">Dari Akun</th>
                        <th class="py-3 px-4">Ke Akun</th>
                        <th class="py-3 px-4">Catatan</th>
                        <th class="py-3 px-4 text-right">Nominal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transfers as $tr)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono font-bold text-slate-700">{{ $tr->transfer_number }}</td>
                            <td class="py-2.5 px-3 font-mono text-slate-600">{{ $tr->transfer_date?->format('d/m/Y') }}</td>
                            <td class="py-2.5 px-3 text-slate-700 font-semibold">{{ $tr->transfer_type?->label() }}</td>
                            <td class="py-2.5 px-4">
                                <span class="font-semibold text-slate-800">{{ $tr->fromCashAccount?->name }}</span>
                                <span class="text-[10px] text-slate-400">({{ $tr->fromUnit?->code ?? 'YAYASAN' }})</span>
                            </td>
                            <td class="py-2.5 px-4">
                                <span class="font-semibold text-slate-800">{{ $tr->toCashAccount?->name }}</span>
                                <span class="text-[10px] text-slate-400">({{ $tr->toUnit?->code ?? 'YAYASAN' }})</span>
                            </td>
                            <td class="py-2.5 px-4 text-slate-600">{{ $tr->notes ?: '-' }}</td>
                            <td class="py-2.5 px-4 text-right font-mono font-black text-slate-900">{{ format_rupiah($tr->amount) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-6 text-center text-slate-400">Belum ada riwayat transfer antar kas/bank.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
