@extends('layouts.app', ['title' => 'Rekap Tunggakan SPP'])

@section('content')
<div class="space-y-6" x-data="{ newCatModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Rekap Tunggakan Siswa (Arrears)</h2>
            <p class="text-xs text-slate-500 mt-0.5">Mencakup tunggakan Tahun Ajaran Aktif (jatuh tempo) dan Tahun-Tahun Sebelumnya (termasuk siswa lulus/pindah).</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'))
                <button type="button" @click="newCatModal = true" class="px-3.5 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 font-bold text-xs transition cursor-pointer">
                    + Buat Kategori Tunggakan
                </button>
            @endif
            <a href="{{ route('reports.arrears.excel', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition flex items-center gap-1.5">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                Export Excel
            </a>
            <a href="{{ route('reports.arrears.pdf', request()->query()) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs shadow-md transition flex items-center gap-1.5">
                Export PDF
            </a>
        </div>
    </div>

    <!-- Summary Cards: Dipisah TA Aktif vs TA Sebelumnya + Filter Result -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-slate-500 uppercase">Total Tunggakan (Hasil Filter)</span>
            <div class="text-lg font-bold text-slate-900 mt-1 tabular-nums break-words">{{ format_rupiah($totalArrearsAmount) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($totalArrearsCount, 0, ',', '.') }} Lembar &bull; {{ number_format($arrearsStudentsCount, 0, ',', '.') }} Siswa</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-amber-700 uppercase">Tunggakan TA {{ $arrearsSplit['active_academic_year']?->name ?? 'Aktif' }}</span>
            <div class="text-lg font-bold text-amber-700 mt-1 tabular-nums break-words">{{ format_rupiah($arrearsSplit['current_ay_amount']) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($arrearsSplit['current_ay_count'], 0, ',', '.') }} tagihan jatuh tempo ({{ $arrearsSplit['current_ay_students'] }} siswa)</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-rose-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-rose-700 uppercase">Tunggakan Tahun Sebelumnya</span>
            <div class="text-lg font-bold text-rose-700 mt-1 tabular-nums break-words">{{ format_rupiah($arrearsSplit['previous_ay_amount']) }}</div>
            <div class="text-xs text-slate-500 mt-1">{{ number_format($arrearsSplit['previous_ay_count'], 0, ',', '.') }} tagihan lama ({{ $arrearsSplit['previous_ay_students'] }} siswa)</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-slate-500 uppercase">Tagihan Mendatang (Belum Tempo)</span>
            <div class="text-lg font-bold text-[#0B3B6F] mt-1 tabular-nums break-words">{{ format_rupiah($arrearsSplit['upcoming_amount']) }}</div>
            <div class="text-xs text-slate-500 mt-1">Bulan depan pada TA aktif</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('reports.arrears') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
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
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Kategori Tunggakan</label>
                <select name="fee_category_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Kategori --</option>
                    @foreach($feeCategories as $cat)
                        <option value="{{ $cat->id }}" {{ (string)$feeCategoryId === (string)$cat->id ? 'selected' : '' }}>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Periode / Tahun Ajaran</label>
                <select name="period_scope" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="all_due" {{ $periodScope === 'all_due' && !$academicYearId ? 'selected' : '' }}>Semua Tunggakan (TA Ini + Tahun Kemarin)</option>
                    <option value="current" {{ $periodScope === 'current' && !$academicYearId ? 'selected' : '' }}>Hanya TA Aktif (Jatuh Tempo s/d Hari Ini)</option>
                    <option value="previous" {{ $periodScope === 'previous' && !$academicYearId ? 'selected' : '' }}>Hanya Tunggakan Tahun-Tahun Sebelumnya</option>
                    <option value="upcoming" {{ $periodScope === 'upcoming' && !$academicYearId ? 'selected' : '' }}>Tagihan Mendatang (Belum Jatuh Tempo)</option>
                    <option value="all" {{ $periodScope === 'all' && !$academicYearId ? 'selected' : '' }}>Semua (Termasuk Mendatang)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun Ajaran Spesifik</label>
                <select name="academic_year_id" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Ikuti Pilihan Periode --</option>
                    @foreach($academicYears as $ay)
                        <option value="{{ $ay->id }}" {{ (string)$academicYearId === (string)$ay->id ? 'selected' : '' }}>
                            TA {{ $ay->name }} {{ $ay->is_active ? '(Aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Status Siswa</label>
                <select name="student_status" class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua (Aktif + Lulus/Pindah) --</option>
                    <option value="active" {{ $studentStatus === 'active' ? 'selected' : '' }}>Siswa Aktif Saja</option>
                    <option value="exited" {{ $studentStatus === 'exited' ? 'selected' : '' }}>Alumni / Lulus / Pindah Saja</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Mode Tampilan</label>
                <select name="view_mode" class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="invoices" {{ $viewMode === 'invoices' ? 'selected' : '' }}>Rincian Per Tagihan</option>
                    <option value="students" {{ $viewMode === 'students' ? 'selected' : '' }}>Rekap Per Siswa (TA Lalu vs TA Ini)</option>
                </select>
            </div>

            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Cari Siswa / No. Tagihan</label>
                <div class="flex gap-2">
                    <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Nama, NIS, kode..." class="w-full text-xs font-medium rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <button type="submit" class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs transition shrink-0">Filter</button>
                    <a href="{{ route('reports.arrears') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold shrink-0">Reset</a>
                </div>
            </div>
        </form>
    </div>

    @if($viewMode === 'students')
        <!-- Rekap Per Siswa Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="p-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                <span class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Rekap Tunggakan Per Siswa (Tahun Sebelumnya vs Tahun Ajaran Ini)</span>
                <span class="text-xs text-slate-500">{{ $studentRecaps->count() }} siswa</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase tracking-wider">
                            <th class="py-3 px-4">Siswa / NIS</th>
                            <th class="py-3 px-4">Unit &amp; Kelas</th>
                            <th class="py-3 px-4 text-center">Jml Tagihan</th>
                            <th class="py-3 px-4 text-right">Tunggakan TA Lalu</th>
                            <th class="py-3 px-4 text-right">Tunggakan TA Ini</th>
                            <th class="py-3 px-4 text-right">Total Tunggakan</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($studentRecaps as $sr)
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3 px-4">
                                    <div class="font-bold text-slate-900">{{ $sr->student?->name ?? 'Siswa Arsip' }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ $sr->student?->nis ?? '-' }}
                                        @if($sr->student && ($sr->student->trashed() || $sr->student->status->value !== 'active'))
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-sans font-bold">{{ $sr->student->trashed() ? 'Arsip' : $sr->student->status->label() }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700">{{ $sr->unit?->code?->value ?? '-' }}</span>
                                    <span class="text-slate-600 font-medium ml-1">{{ $sr->student?->classroom?->name ?? '-' }}</span>
                                </td>
                                <td class="py-3 px-4 text-center font-mono font-bold">{{ $sr->invoice_count }}</td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-rose-700 whitespace-nowrap">{{ format_rupiah($sr->previous_ay_amount) }}</td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-amber-700 whitespace-nowrap">{{ format_rupiah($sr->current_ay_amount) }}</td>
                                <td class="py-3 px-4 text-right font-mono font-black text-slate-900 whitespace-nowrap">{{ format_rupiah($sr->total_amount) }}</td>
                                <td class="py-3 px-4 text-center">
                                    <a href="{{ route('payments.cashier', ['student_id' => $sr->student_id]) }}" class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[10px] transition">
                                        Bayar di Kasir
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-400">Tidak ada tunggakan siswa pada filter ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <!-- Detailed Arrears Table -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500 font-bold uppercase tracking-wider">
                            <th class="py-3 px-4">No. Tagihan</th>
                            <th class="py-3 px-4">Siswa / NIS</th>
                            <th class="py-3 px-4">Unit &amp; Kelas</th>
                            <th class="py-3 px-4">Kategori &amp; Item</th>
                            <th class="py-3 px-4">Tahun Ajaran</th>
                            <th class="py-3 px-4">Jatuh Tempo</th>
                            <th class="py-3 px-4 text-right">Sisa Tunggakan</th>
                            <th class="py-3 px-4 text-center">Pengingat WA</th>
                            <th class="py-3 px-4 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($arrears as $arr)
                            @php
                                $stName = $arr->student?->name ?? 'Siswa Arsip';
                                $compName = $arr->display_title;
                                $isPrevAy = $arrearsSplit['active_academic_year'] && (int)$arr->academic_year_id !== (int)$arrearsSplit['active_academic_year']->id;
                                $waText = urlencode("Assalamu'alaikum Wr. Wb. Yth. Orang Tua dari {$stName}. Kami mengingatkan terdapat tagihan {$compName} (No: {$arr->invoice_number}) sebesar " . format_rupiah($arr->remaining_amount) . ' dengan jatuh tempo ' . ($arr->due_date?->format('d/m/Y') ?? '-') . '. Mohon untuk melakukan penyelesaian melalui kasir sekolah. Terima kasih.');
                                $waLink = $arr->student?->parent_whatsapp && $arr->student->parent_whatsapp !== '-' ? "https://wa.me/{$arr->student->parent_whatsapp}?text={$waText}" : null;
                            @endphp
                            <tr class="hover:bg-slate-50 transition">
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <x-code-badge :code="$arr->invoice_number" />
                                </td>
                                <td class="py-3 px-4 min-w-[160px]">
                                    <div class="font-bold text-slate-900 leading-snug">{{ $stName }}</div>
                                    <div class="text-[10px] text-slate-400 font-mono">
                                        {{ $arr->student?->nis ?? '-' }}
                                        @if($arr->student && ($arr->student->trashed() || $arr->student->status->value !== 'active'))
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-sans font-bold">{{ $arr->student->trashed() ? 'Arsip' : $arr->student->status->label() }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-slate-100 text-slate-700">{{ $arr->unit?->code?->value ?? '-' }}</span>
                                    <div class="text-slate-600 font-medium mt-0.5">{{ $arr->student?->classroom?->name ?? '-' }}</div>
                                </td>
                                <td class="py-3 px-4 font-semibold text-slate-800 min-w-[150px]">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200 mb-0.5">{{ $arr->display_category_name }}</span>
                                    <div class="leading-snug">{{ $compName }}</div>
                                    @if($arr->billing_month)
                                        <div class="text-[10px] text-slate-400 font-normal whitespace-nowrap">Bln {{ $arr->billing_month }}/{{ $arr->billing_year }}</div>
                                    @endif
                                </td>
                                <td class="py-3 px-4 whitespace-nowrap">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $isPrevAy ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800' }}">
                                        TA {{ $arr->academicYear?->name ?? '-' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-rose-600 font-semibold whitespace-nowrap font-mono">
                                    {{ $arr->due_date?->format('d/m/Y') ?? '-' }}
                                </td>
                                <td class="py-3 px-4 text-right font-black text-amber-700 text-sm font-mono tabular-nums whitespace-nowrap">
                                    {{ format_rupiah($arr->remaining_amount) }}
                                </td>
                                <td class="py-3 px-4 text-center whitespace-nowrap">
                                    @if($waLink)
                                        <a href="{{ $waLink }}" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-100 hover:bg-emerald-200 text-emerald-800 font-bold text-[10px] transition">
                                            Kirim WA
                                        </a>
                                    @else
                                        <span class="text-slate-400 text-[10px]">No WA kosong</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <a href="{{ route('payments.cashier', ['student_id' => $arr->student_id]) }}" class="px-2.5 py-1 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[10px] transition">
                                        Bayar
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="py-8 text-center text-slate-400">Tidak ada tunggakan siswa pada kategori ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($arrears->hasPages())
                <div class="p-4 border-t border-slate-200">
                    {{ $arrears->links() }}
                </div>
            @endif
        </div>
    @endif

    <!-- Modal: Buat Kategori Tunggakan Baru -->
    <div x-show="newCatModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.away="newCatModal = false" class="bg-white rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-extrabold text-slate-900">Buat Kategori Tunggakan / Tagihan Baru</h3>
            <form action="{{ route('categories.fee-categories.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Kategori *</label>
                    <input type="text" name="name" required placeholder="Misal: Biaya Outing / Wisuda / Buku Paket" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kode Singkat (Opsional)</label>
                    <input type="text" name="code" placeholder="Otomatis jika dikosongkan" class="w-full text-xs font-mono uppercase rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Keterangan</label>
                    <input type="text" name="description" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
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
