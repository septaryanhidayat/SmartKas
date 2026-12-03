@extends('layouts.app', ['title' => 'Master Kategori & Tarif Biaya'])

@section('content')
<div class="space-y-6" x-data="{ tab: '{{ $activeTab }}' }">

    <div>
        <h2 class="text-2xl font-black text-slate-900 tracking-tight">Kategori Tagihan, Tunggakan &amp; Biaya Belanja</h2>
        <p class="text-xs text-slate-500 mt-0.5">Kelola kategori sendiri untuk Tagihan Siswa, Rekap Tunggakan, Komponen Biaya per Unit, dan Kategori Biaya Belanja.</p>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 p-2 shadow-xs flex flex-wrap gap-1.5">
        <button type="button" @click="tab = 'fee_categories'" :class="tab === 'fee_categories' ? 'bg-[#0B3B6F] text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">
            1. Kategori Tagihan &amp; Tunggakan ({{ $feeCategories->count() }})
        </button>
        <button type="button" @click="tab = 'fee_components'" :class="tab === 'fee_components' ? 'bg-[#0B3B6F] text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">
            2. Komponen Tarif Biaya ({{ $feeComponents->count() }})
        </button>
        <button type="button" @click="tab = 'expense_categories'" :class="tab === 'expense_categories' ? 'bg-[#0B3B6F] text-white' : 'text-slate-600 hover:bg-slate-100'" class="px-4 py-2 rounded-xl text-xs font-bold cursor-pointer">
            3. Kategori Biaya Belanja ({{ $expenseCategories->count() }})
        </button>
    </div>

    <!-- TAB 1: KATEGORI TAGIHAN & TUNGGAKAN -->
    <div x-show="tab === 'fee_categories'" class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs self-start">
            <h3 class="font-extrabold text-sm text-slate-900 mb-3">+ Buat Kategori Tagihan / Tunggakan</h3>
            <form action="{{ route('categories.fee-categories.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Kategori *</label>
                    <input type="text" name="name" required placeholder="Misal: Biaya Outing / Buku Paket" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kode Singkat (Opsional)</label>
                    <input type="text" name="code" placeholder="Misal: BUKU_PAKET" class="w-full text-xs font-mono uppercase rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Akun Pendapatan (COA)</label>
                    <select name="coa_account_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                        @foreach($revenueCoas as $coa)
                            <option value="{{ $coa->id }}" {{ $coa->code === '4105' ? 'selected' : '' }}>{{ $coa->code }} - {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Deskripsi</label>
                    <input type="text" name="description" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer">
                    Simpan Kategori
                </button>
            </form>
        </div>

        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase">
                            <th class="py-3 px-4">Kode &amp; Nama Kategori</th>
                            <th class="py-3 px-4">Akun COA</th>
                            <th class="py-3 px-4 text-center">Komponen / Tagihan</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-center">Simpan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($feeCategories as $cat)
                            <tr>
                                <form action="{{ route('categories.fee-categories.update', $cat) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <td class="py-2.5 px-4">
                                        <span class="font-mono text-[10px] font-bold text-slate-400">{{ $cat->code }}</span>
                                        <input type="text" name="name" value="{{ $cat->name }}" required class="mt-0.5 w-full text-xs font-bold rounded-lg border border-slate-200 px-2.5 py-1.5">
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <select name="coa_account_id" class="w-full text-[11px] rounded-lg border border-slate-200 px-2 py-1.5">
                                            @foreach($revenueCoas as $coa)
                                                <option value="{{ $coa->id }}" {{ $cat->coa_account_id === $coa->id ? 'selected' : '' }}>{{ $coa->code }} - {{ $coa->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-4 text-center font-mono text-[11px]">
                                        {{ $cat->fee_components_count }} / {{ $cat->invoices_count }}
                                    </td>
                                    <td class="py-2.5 px-4 text-center">
                                        <input type="checkbox" name="is_active" value="1" {{ $cat->is_active ? 'checked' : '' }} class="rounded text-teal-600">
                                    </td>
                                    <td class="py-2.5 px-4 text-center">
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-[#0B3B6F] text-white text-[11px] font-bold cursor-pointer">Simpan</button>
                                    </td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: KOMPONEN TARIF BIAYA -->
    <div x-show="tab === 'fee_components'" x-cloak class="space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
            <h3 class="font-extrabold text-sm text-slate-900 mb-3">+ Tambah Komponen Biaya Baru</h3>
            <form action="{{ route('categories.fee-components.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-6 gap-3 items-end">
                @csrf
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit *</label>
                    <select name="unit_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        @foreach($units->where('level', '!=', 'foundation') as $u)
                            <option value="{{ $u->id }}">{{ $u->code->value }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun Ajaran *</label>
                    <select name="academic_year_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        @foreach($academicYears as $ay)
                            <option value="{{ $ay->id }}" {{ $ay->is_active ? 'selected' : '' }}>{{ $ay->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kategori *</label>
                    <select name="fee_category_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        @foreach($feeCategories as $cat)
                            <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Nama Komponen *</label>
                    <input type="text" name="name" required placeholder="Misal: SPP 2026/2027" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Jenis &amp; Nominal (Rp)</label>
                    <div class="flex gap-1.5">
                        <select name="billing_type" class="text-xs rounded-xl border border-slate-200 bg-slate-50 px-2 py-2">
                            <option value="monthly">Bulanan</option>
                            <option value="annual">Tahunan</option>
                            <option value="incidental">Insidentil</option>
                        </select>
                        <input type="number" name="default_amount" required min="0" placeholder="Rp" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-2">
                    </div>
                </div>
                <div>
                    <button type="submit" class="w-full py-2 px-4 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer">
                        + Tambah
                    </button>
                </div>
            </form>
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase">
                            <th class="py-3 px-4">Unit &amp; Kode</th>
                            <th class="py-3 px-4">Nama Komponen</th>
                            <th class="py-3 px-4">Kategori</th>
                            <th class="py-3 px-4">Jenis</th>
                            <th class="py-3 px-4">Tarif Default (Rp)</th>
                            <th class="py-3 px-4 text-center">Aktif</th>
                            <th class="py-3 px-4 text-center">Simpan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($feeComponents as $fc)
                            <tr>
                                <form action="{{ route('categories.fee-components.update', $fc) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <td class="py-2 px-4 whitespace-nowrap">
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ $fc->unit?->code?->value }}</span>
                                        <span class="font-mono text-[10px] text-slate-400 ml-1">{{ $fc->code }}</span>
                                    </td>
                                    <td class="py-2 px-4">
                                        <input type="text" name="name" value="{{ $fc->name }}" class="w-full text-xs font-semibold rounded-lg border border-slate-200 px-2.5 py-1.5">
                                    </td>
                                    <td class="py-2 px-4">
                                        <select name="fee_category_id" class="text-[11px] rounded-lg border border-slate-200 px-2 py-1.5">
                                            @foreach($feeCategories as $cat)
                                                <option value="{{ $cat->id }}" {{ $fc->fee_category_id === $cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2 px-4 text-[11px] text-slate-500 whitespace-nowrap">{{ $fc->billing_type->value }}</td>
                                    <td class="py-2 px-4">
                                        <input type="number" name="default_amount" value="{{ $fc->default_amount }}" class="w-32 text-right font-mono font-bold text-xs rounded-lg border border-slate-200 px-2 py-1.5">
                                    </td>
                                    <td class="py-2 px-4 text-center">
                                        <input type="checkbox" name="is_active" value="1" {{ $fc->is_active ? 'checked' : '' }} class="rounded text-teal-600">
                                    </td>
                                    <td class="py-2 px-4 text-center">
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-[#0B3B6F] text-white text-[11px] font-bold cursor-pointer">Simpan</button>
                                    </td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: KATEGORI BIAYA BELANJA -->
    <div x-show="tab === 'expense_categories'" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs self-start">
            <h3 class="font-extrabold text-sm text-slate-900 mb-3">+ Tambah Kategori Biaya Belanja</h3>
            <form action="{{ route('categories.expense-categories.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Kategori Biaya *</label>
                    <input type="text" name="name" required placeholder="Misal: Biaya Kebersihan / Transportasi" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kode Singkat (Opsional)</label>
                    <input type="text" name="code" class="w-full text-xs font-mono uppercase rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Akun Beban (COA)</label>
                    <select name="coa_account_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                        @foreach($expenseCoas as $coa)
                            <option value="{{ $coa->id }}" {{ $coa->code === '5107' ? 'selected' : '' }}>{{ $coa->code }} - {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="w-full py-2.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer">
                    Simpan Kategori Belanja
                </button>
            </form>
        </div>

        <div class="lg:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase">
                            <th class="py-3 px-4">Kode &amp; Nama Kategori Biaya</th>
                            <th class="py-3 px-4">Akun Beban (COA)</th>
                            <th class="py-3 px-4 text-center">Dipakai</th>
                            <th class="py-3 px-4 text-center">Aktif</th>
                            <th class="py-3 px-4 text-center">Simpan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($expenseCategories as $ec)
                            <tr>
                                <form action="{{ route('categories.expense-categories.update', $ec) }}" method="POST">
                                    @csrf
                                    @method('PUT')
                                    <td class="py-2.5 px-4">
                                        <span class="font-mono text-[10px] text-slate-400">{{ $ec->code }}</span>
                                        <input type="text" name="name" value="{{ $ec->name }}" required class="mt-0.5 w-full text-xs font-bold rounded-lg border border-slate-200 px-2.5 py-1.5">
                                    </td>
                                    <td class="py-2.5 px-4">
                                        <select name="coa_account_id" class="w-full text-[11px] rounded-lg border border-slate-200 px-2 py-1.5">
                                            @foreach($expenseCoas as $coa)
                                                <option value="{{ $coa->id }}" {{ $ec->coa_account_id === $coa->id ? 'selected' : '' }}>{{ $coa->code }} - {{ $coa->name }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td class="py-2.5 px-4 text-center font-mono">{{ $ec->expense_requests_count }}</td>
                                    <td class="py-2.5 px-4 text-center">
                                        <input type="checkbox" name="is_active" value="1" {{ $ec->is_active ? 'checked' : '' }} class="rounded text-teal-600">
                                    </td>
                                    <td class="py-2.5 px-4 text-center">
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-[#0B3B6F] text-white text-[11px] font-bold cursor-pointer">Simpan</button>
                                    </td>
                                </form>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection
