@extends('layouts.app', ['title' => 'Layanan & Rekap TPA Fleksibel'])

@section('content')
<div class="space-y-6" x-data="{ enrollModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-teal-600 text-white uppercase">Daycare Fleksibel</span>
                <h2 class="text-2xl font-black text-slate-900 tracking-tight">Rekap &amp; Penagihan TPA (Taman Penitipan Anak)</h2>
            </div>
            <p class="text-xs text-slate-500 mt-0.5">Kelola tarif TPA fleksibel per siswa &amp; per bulan (Full Day, Half Day, Harian, Makan, Overtime, Potongan) yang langsung terhubung ke tagihan &amp; kasir.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="enrollModal = true" class="px-3.5 py-2 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs shadow-sm cursor-pointer">
                + Daftarkan Peserta TPA
            </button>
            <a href="{{ route('tpa.excel', ['unit_id' => $unitId, 'month' => $month, 'year' => $year]) }}" class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs">
                Export Excel
            </a>
            <a href="{{ route('tpa.pdf', ['unit_id' => $unitId, 'month' => $month, 'year' => $year]) }}" class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs">
                Export PDF
            </a>
        </div>
    </div>

    <!-- Summary Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-slate-500 uppercase">Peserta TPA Aktif</span>
            <div class="text-xl font-bold text-slate-900 mt-1 tabular-nums">{{ $enrollments->count() }} Anak</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs min-w-0">
            <span class="text-xs font-bold text-slate-500 uppercase">Tagihan TPA Bln {{ $month }}/{{ $year }}</span>
            <div class="text-xl font-bold text-[#0B3B6F] mt-1 tabular-nums break-words">{{ format_rupiah($totalBilled) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-emerald-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-emerald-700 uppercase">Terbayar Bln {{ $month }}/{{ $year }}</span>
            <div class="text-xl font-bold text-emerald-700 mt-1 tabular-nums break-words">{{ format_rupiah($totalPaid) }}</div>
        </div>
        <div class="bg-white p-4 rounded-2xl border border-amber-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-amber-700 uppercase">Tunggakan Bln {{ $month }}/{{ $year }}</span>
            <div class="text-xl font-bold text-amber-700 mt-1 tabular-nums break-words">{{ format_rupiah($totalArrears) }}</div>
        </div>
        <div class="sm:col-span-2 bg-white p-4 rounded-2xl border border-teal-200 shadow-xs min-w-0">
            <span class="text-xs font-bold text-teal-700 uppercase">Akumulasi Semua Periode TPA</span>
            <div class="mt-1 flex flex-wrap items-baseline gap-x-5 gap-y-1">
                <span class="text-base font-bold text-teal-800 tabular-nums">Masuk: {{ format_rupiah($overallPaid) }}</span>
                <span class="text-base font-bold text-rose-700 tabular-nums">Sisa Tunggakan: {{ format_rupiah(max(0, $overallBilled - $overallPaid)) }}</span>
            </div>
        </div>
    </div>

    <!-- Period Filter -->
    <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs">
        <form method="GET" action="{{ route('tpa.index') }}" class="grid grid-cols-1 sm:grid-cols-5 gap-3 items-end">
            @if(!auth()->user()->unit_id)
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Unit</label>
                    <select name="unit_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                        <option value="">-- Semua Unit --</option>
                        @foreach($units as $u)
                            <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Bulan</label>
                <select name="month" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }}</option>
                    @endfor
                </select>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun</label>
                <input type="number" name="year" value="{{ $year }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Paket TPA</label>
                <select name="package_type" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                    <option value="">-- Semua Paket --</option>
                    @foreach(\App\Enums\TpaPackageType::cases() as $pt)
                        <option value="{{ $pt->value }}" {{ $packageType === $pt->value ? 'selected' : '' }}>{{ $pt->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit" class="w-full py-2 px-4 rounded-xl bg-emerald-600 text-white font-bold text-xs cursor-pointer">Tampilkan Periode</button>
            </div>
        </form>
    </div>

    <!-- Flexible TPA Monthly Grid Editor -->
    <form action="{{ route('tpa.billings.save') }}" method="POST" class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        @csrf
        <input type="hidden" name="month" value="{{ $month }}">
        <input type="hidden" name="year" value="{{ $year }}">
        <input type="hidden" name="unit_id" value="{{ $unitId }}">

        <div class="p-4 bg-slate-50 border-b border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h3 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Input Fleksibel Tagihan TPA &mdash; {{ \Carbon\Carbon::create($year, $month, 1)->translatedFormat('F Y') }}</h3>
                <p class="text-[11px] text-slate-500">Sesuaikan nominal Paket, Makan/Snack, Overtime, Lain-lain, dan Potongan untuk masing-masing anak lalu klik Simpan.</p>
            </div>
            <div class="flex items-center gap-2">
                <label class="text-[11px] font-bold text-slate-600">Jatuh Tempo:</label>
                <input type="date" name="due_date" value="{{ sprintf('%04d-%02d-10', $year, $month) }}" class="text-xs rounded-lg border border-slate-300 px-2.5 py-1.5">
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#0B3B6F] hover:bg-[#062547] text-white font-bold text-xs shadow-sm cursor-pointer">
                    Simpan &amp; Terbitkan Tagihan TPA
                </button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="bg-slate-100 border-b border-slate-200 text-slate-600 font-bold uppercase text-[10px]">
                        <th class="py-3 px-3">Peserta TPA</th>
                        <th class="py-3 px-3">Paket</th>
                        <th class="py-3 px-3 w-16 text-center">Hari</th>
                        <th class="py-3 px-3 text-right w-28">Biaya Paket</th>
                        <th class="py-3 px-3 text-right w-28">Makan/Snack</th>
                        <th class="py-3 px-3 text-right w-28">Overtime</th>
                        <th class="py-3 px-3 text-right w-28">Lain-lain</th>
                        <th class="py-3 px-3 text-right w-28">Potongan</th>
                        <th class="py-3 px-3 text-right">Total Tagihan</th>
                        <th class="py-3 px-3 text-center">Status &amp; Kasir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($enrollments as $idx => $enr)
                        @php
                            $b = $billings->get($enr->student_id);
                            $inv = $b?->invoice;
                        @endphp
                        <tr class="hover:bg-teal-50/30" x-data="{
                            base: {{ (int)($b?->base_fee ?? $enr->default_monthly_fee) }},
                            meal: {{ (int)($b?->meal_fee ?? 0) }},
                            overtime: {{ (int)($b?->overtime_fee ?? 0) }},
                            other: {{ (int)($b?->other_fee ?? 0) }},
                            disc: {{ (int)($b?->discount_amount ?? 0) }}
                        }">
                            <td class="py-2.5 px-3 min-w-[170px]">
                                <input type="hidden" name="rows[{{ $idx }}][student_id]" value="{{ $enr->student_id }}">
                                <input type="hidden" name="rows[{{ $idx }}][enrollment_id]" value="{{ $enr->id }}">
                                <div class="font-bold text-slate-900">{{ $enr->student?->name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $enr->unit?->code?->value }} &bull; {{ $enr->student?->classroom?->name ?? '-' }}</div>
                            </td>
                            <td class="py-2 px-2">
                                <select name="rows[{{ $idx }}][package_type]" class="text-[11px] rounded-lg border border-slate-200 px-2 py-1.5 bg-white">
                                    @foreach(\App\Enums\TpaPackageType::cases() as $pt)
                                        <option value="{{ $pt->value }}" {{ ($b?->package_type ?? $enr->package_type)->value === $pt->value ? 'selected' : '' }}>{{ $pt->label() }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][attendance_days]" value="{{ $b?->attendance_days }}" min="0" max="31" placeholder="-" class="w-16 text-center font-mono text-xs rounded-lg border border-slate-200 px-1.5 py-1.5">
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][base_fee]" x-model.number="base" min="0" class="w-28 text-right font-mono font-bold text-xs rounded-lg border border-slate-200 px-2 py-1.5">
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][meal_fee]" x-model.number="meal" min="0" class="w-28 text-right font-mono text-xs rounded-lg border border-slate-200 px-2 py-1.5">
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][overtime_fee]" x-model.number="overtime" min="0" class="w-28 text-right font-mono text-xs rounded-lg border border-slate-200 px-2 py-1.5">
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][other_fee]" x-model.number="other" min="0" class="w-28 text-right font-mono text-xs rounded-lg border border-slate-200 px-2 py-1.5">
                            </td>
                            <td class="py-2 px-2">
                                <input type="number" name="rows[{{ $idx }}][discount_amount]" x-model.number="disc" min="0" class="w-28 text-right font-mono text-xs rounded-lg border border-emerald-200 px-2 py-1.5 text-emerald-700">
                            </td>
                            <td class="py-2.5 px-3 text-right font-mono font-black text-slate-900 whitespace-nowrap"
                                x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(Math.max(0, (base||0) + (meal||0) + (overtime||0) + (other||0) - (disc||0)))">
                            </td>
                            <td class="py-2.5 px-3 text-center whitespace-nowrap">
                                @if($inv)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $inv->status->value === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $inv->status->label() }}
                                    </span>
                                    @if($inv->remaining_amount > 0)
                                        <a href="{{ route('payments.cashier', ['student_id' => $enr->student_id]) }}" class="ml-1 px-2 py-0.5 rounded bg-amber-500 text-slate-950 font-bold text-[10px]">Bayar</a>
                                    @endif
                                @else
                                    <span class="text-[10px] text-slate-400">Belum terbit</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-8 text-center text-slate-400">Belum ada peserta TPA terdaftar. Klik "+ Daftarkan Peserta TPA" untuk menambahkan anak.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    <!-- Historical TPA Billings Summary -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-4 bg-slate-50 border-b border-slate-200">
            <h3 class="text-xs font-extrabold text-slate-700 uppercase">Riwayat Rekap Tagihan TPA Terbaru</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead>
                    <tr class="border-b border-slate-200 text-slate-500 font-bold uppercase text-[10px]">
                        <th class="py-2.5 px-4">Periode</th>
                        <th class="py-2.5 px-4">Siswa &amp; Unit</th>
                        <th class="py-2.5 px-4">Paket &amp; Rincian</th>
                        <th class="py-2.5 px-4 text-right">Total Tagihan</th>
                        <th class="py-2.5 px-4 text-right">Terbayar</th>
                        <th class="py-2.5 px-4 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($allBillingsHistory as $hist)
                        <tr class="hover:bg-slate-50">
                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $hist->billing_month }}/{{ $hist->billing_year }}</td>
                            <td class="py-2.5 px-4 font-bold text-slate-800">{{ $hist->student?->name }} <span class="text-slate-400 font-normal">({{ $hist->unit?->code?->value }})</span></td>
                            <td class="py-2.5 px-4">
                                <span class="px-2 py-0.5 rounded bg-teal-50 text-teal-800 font-bold text-[10px]">{{ $hist->package_type->label() }}</span>
                                <span class="text-[10px] text-slate-500 ml-1">{{ $hist->notes }}</span>
                            </td>
                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ format_rupiah($hist->total_amount) }}</td>
                            <td class="py-2.5 px-4 text-right font-mono text-emerald-700">{{ format_rupiah($hist->invoice?->paid_amount ?? 0) }}</td>
                            <td class="py-2.5 px-4 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $hist->invoice?->status?->value === 'paid' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $hist->invoice?->status?->label() ?? 'Draft' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-400">Belum ada riwayat penagihan TPA.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Daftarkan Peserta TPA -->
    <div x-show="enrollModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.away="enrollModal = false" class="bg-white rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-extrabold text-slate-900">Daftarkan Peserta TPA Baru</h3>
            <form action="{{ route('tpa.enrollments.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Pilih Siswa *</label>
                    <select name="student_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                        @foreach($candidateStudents as $cs)
                            <option value="{{ $cs->id }}">{{ $cs->name }} ({{ $cs->unit?->code?->value }} - {{ $cs->classroom?->name ?? '-' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Jenis Paket *</label>
                        <select name="package_type" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                            @foreach(\App\Enums\TpaPackageType::cases() as $pt)
                                <option value="{{ $pt->value }}">{{ $pt->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Paket *</label>
                        <input type="text" name="package_name" required value="TPA Full Day" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Tarif Default Bulanan (Rp)</label>
                        <input type="number" name="default_monthly_fee" required min="0" value="410000" class="w-full text-xs font-mono font-bold rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Tarif Harian (Rp)</label>
                        <input type="number" name="daily_rate" min="0" value="50000" class="w-full text-xs font-mono rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="enrollModal = false" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 text-xs font-semibold">Batal</button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-teal-600 text-white text-xs font-bold">Simpan Peserta</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
