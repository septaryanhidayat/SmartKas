@extends('layouts.app', ['title' => 'Buku Tabungan: ' . $student->name])

@section('content')
<div class="space-y-6 max-w-4xl mx-auto">
    <div class="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h2 class="text-xl font-black text-slate-900">{{ $student->name }}</h2>
            <p class="text-xs text-slate-500 mt-0.5">NIS: <strong class="font-mono">{{ $student->nis }}</strong> &bull; {{ $student->unit?->name }} ({{ $student->classroom?->name ?? '-' }})</p>
        </div>
        <div class="flex items-center gap-3">
            <div class="px-4 py-2 rounded-xl bg-teal-50 border border-teal-200 text-right">
                <div class="text-[10px] font-bold text-teal-700 uppercase">Saldo Tabungan</div>
                <div class="text-lg font-black text-teal-900 font-mono">{{ format_rupiah($student->savings_balance) }}</div>
            </div>
            <a href="{{ route('savings.student.pdf', $student) }}" class="px-4 py-2.5 rounded-xl bg-[#0B3B6F] text-white font-bold text-xs">Cetak Buku PDF</a>
            <a href="{{ route('savings.index') }}" class="px-3 py-2.5 rounded-xl bg-slate-100 text-slate-700 font-semibold text-xs">&larr; Kembali</a>
        </div>
    </div>

    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase">
                        <th class="py-3 px-4">Tanggal</th>
                        <th class="py-3 px-4">No. Referensi</th>
                        <th class="py-3 px-4">Keterangan</th>
                        <th class="py-3 px-4 text-right">Setoran (+)</th>
                        <th class="py-3 px-4 text-right">Penarikan (-)</th>
                        <th class="py-3 px-4 text-right">Saldo Akhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($transactions as $tx)
                        <tr class="hover:bg-slate-50">
                            <td class="py-3 px-4 font-mono text-slate-600 whitespace-nowrap">{{ $tx->transaction_date->format('d/m/Y H:i') }}</td>
                            <td class="py-3 px-4 font-mono font-bold text-slate-700 whitespace-nowrap">{{ $tx->reference_number }}</td>
                            <td class="py-3 px-4">{{ $tx->notes }}</td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">
                                {{ $tx->type->value !== 'withdrawal' ? format_rupiah($tx->amount) : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-bold text-rose-700 whitespace-nowrap">
                                {{ $tx->type->value === 'withdrawal' ? format_rupiah($tx->amount) : '-' }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono font-black text-slate-900 whitespace-nowrap">{{ format_rupiah($tx->balance_after) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400">Belum ada transaksi tabungan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($transactions->hasPages())
            <div class="p-4 border-t border-slate-200">{{ $transactions->links() }}</div>
        @endif
    </div>
</div>
@endsection
