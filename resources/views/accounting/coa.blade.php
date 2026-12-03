@extends('layouts.app', ['title' => 'Bagan Akun Akuntansi (COA)'])

@section('content')
<div class="space-y-6">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Bagan Akun Akuntansi (Chart of Accounts / COA)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftar kode akun standar akuntansi Yayasan (Aset, Kewajiban, Aset Neto, Pendapatan, dan Beban).</p>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('accounting.journals') }}" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition">
                &larr; Jurnal Umum
            </a>
            <a href="{{ route('accounting.general-ledger') }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-sm transition">
                Buku Besar
            </a>
        </div>
    </div>

    @can('manage-accounting')
    <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs space-y-4">
        <div>
            <h3 class="text-sm font-bold text-slate-900">Tambah Akun COA Baru</h3>
            <p class="text-[11px] text-slate-500">Saldo normal (Debit/Kredit) ditentukan otomatis sesuai tipe akun akuntansi.</p>
        </div>
        <form action="{{ route('accounting.coa.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
            @csrf
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Kode Akun *</label>
                <input type="text" name="code" required placeholder="Misal: 4109" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Nama Akun *</label>
                <input type="text" name="name" required placeholder="Misal: Pendapatan Kantin & Koperasi" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Klasifikasi Akun *</label>
                <select name="type" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    @foreach(\App\Enums\CoaType::cases() as $t)
                        <option value="{{ $t->value }}">{{ $t->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Keterangan</label>
                <input type="text" name="description" placeholder="Deskripsi singkat akun..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer transition">
                    + Tambah Akun COA
                </button>
            </div>
        </form>
    </div>
    @endcan

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-3 px-4">Kode</th>
                        <th class="py-3 px-4">Nama Akun</th>
                        <th class="py-3 px-4">Klasifikasi</th>
                        <th class="py-3 px-3">Saldo Normal</th>
                        <th class="py-3 px-4">Link Akun Kas</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-4 text-center">Sifat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($accounts as $acc)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono font-black text-slate-900">{{ $acc->code }}</td>
                            <td class="py-2.5 px-4 font-bold text-slate-800">{{ $acc->name }}</td>
                            <td class="py-2.5 px-4 text-slate-700">{{ $acc->type->label() }}</td>
                            <td class="py-2.5 px-3 font-semibold text-slate-600">{{ $acc->normal_balance->label() }}</td>
                            <td class="py-2.5 px-4 text-slate-500">{{ $acc->cashAccount?->name ?? '-' }}</td>
                            <td class="py-2.5 px-4 text-slate-500">{{ $acc->description ?? '-' }}</td>
                            <td class="py-2.5 px-4 text-center">
                                @if($acc->is_system)
                                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 font-bold text-[10px]">Bawaan Sistem</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 font-bold text-[10px]">Kustom</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
