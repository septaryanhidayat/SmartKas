@extends('layouts.app', ['title' => 'Generate & Input Tagihan Siswa'])

@section('content')
<div class="space-y-6 max-w-5xl" x-data="{ tab: '{{ $activeTab }}', newCatModal: false }">

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <h2 class="text-2xl font-black text-slate-900 tracking-tight">Buat &amp; Generate Tagihan Siswa</h2>
            <p class="text-xs text-slate-500 mt-0.5">Buat tagihan bulanan massal, insidentil komponen baku, atau Tagihan Bebas custom langsung masuk sistem.</p>
        </div>
        <div class="flex items-center gap-2">
            @if(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'))
                <button type="button" @click="newCatModal = true" class="px-3 py-2 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-bold cursor-pointer">
                    + Buat Kategori
                </button>
            @endif
            <a href="{{ route('general-bills.index') }}" class="px-3 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-bold">
                Tagihan Bebas Non-Siswa &rarr;
            </a>
            <a href="{{ route('invoices.index') }}" class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold">
                &larr; Daftar Tagihan
            </a>
        </div>
    </div>

    <!-- Tabs Container -->
    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">

        <div class="flex flex-wrap border-b border-slate-200">
            <button type="button" @click="tab = 'monthly'" :class="tab === 'monthly' ? 'border-b-2 border-emerald-600 text-emerald-700 font-bold bg-emerald-50/40' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-4 px-3 text-xs font-bold uppercase tracking-wider text-center transition cursor-pointer">
                1. Tagihan Bulanan (SPP Rutin)
            </button>
            <button type="button" @click="tab = 'incidental'" :class="tab === 'incidental' ? 'border-b-2 border-emerald-600 text-emerald-700 font-bold bg-emerald-50/40' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-4 px-3 text-xs font-bold uppercase tracking-wider text-center transition cursor-pointer">
                2. Insidentil / Tahunan (Baku)
            </button>
            <button type="button" @click="tab = 'free'" :class="tab === 'free' ? 'border-b-2 border-amber-500 text-amber-800 font-bold bg-amber-50/50' : 'text-slate-500 hover:text-slate-700'" class="flex-1 py-4 px-3 text-xs font-bold uppercase tracking-wider text-center transition cursor-pointer">
                3. Tagihan Bebas Siswa (Custom)
            </button>
        </div>

        <!-- Tab 1: Monthly Invoices -->
        <div x-show="tab === 'monthly'" class="p-6">
            <div class="mb-5 p-4 rounded-xl bg-teal-50 border border-teal-200 text-teal-800 text-xs">
                <strong>Informasi Tagihan Rutin:</strong> Sistem akan otomatis mencari seluruh siswa aktif pada unit yang dipilih, menghitung tarif komponen bulanan dan potongan beasiswa masing-masing siswa, serta mencegah duplikasi tagihan untuk bulan &amp; tahun yang sama.
            </div>

            <form action="{{ route('invoices.generate-monthly') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Unit Sekolah *</label>
                        <select name="unit_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            @foreach($units as $u)
                                <option value="{{ $u->id }}" {{ (string)$unitId === (string)$u->id ? 'selected' : '' }}>
                                    {{ $u->name }} ({{ $u->code->value }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Tahun Ajaran *</label>
                        <select name="academic_year_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            @foreach($academicYears as $ay)
                                <option value="{{ $ay->id }}" {{ $ay->is_active ? 'selected' : '' }}>{{ $ay->name }} {{ $ay->is_active ? '(Aktif)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Bulan Tagihan *</label>
                        <select name="month" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            @for($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" {{ $m == date('n') ? 'selected' : '' }}>
                                    Bulan {{ $m }} ({{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('F') }})
                                </option>
                            @endfor
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Tahun Tagihan *</label>
                        <input type="number" name="year" value="{{ date('Y') }}" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Batas Jatuh Tempo (Due Date)</label>
                        <input type="date" name="due_date" value="{{ date('Y-m-10') }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex justify-end">
                    <button type="submit" onclick="return confirm('Mulai proses generate tagihan bulanan untuk seluruh siswa aktif?')" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition">
                        Generate Tagihan Bulanan Sekarang &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab 2: Incidental Invoices -->
        <div x-show="tab === 'incidental'" x-cloak class="p-6">
            <form action="{{ route('invoices.generate-incidental') }}" method="POST" class="space-y-4">
                @csrf
                <div class="space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Komponen Biaya *</label>
                        <select name="fee_component_id" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                            @foreach($feeComponents as $fc)
                                <option value="{{ $fc->id }}">{{ $fc->unit->code->value }} - {{ $fc->name }} (Standar: {{ format_rupiah($fc->default_amount) }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nominal Custom (Kosongkan jika mengikuti tarif standar)</label>
                            <input type="number" name="custom_amount" placeholder="Contoh: 5000000" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Batas Jatuh Tempo</label>
                            <input type="date" name="due_date" value="{{ now()->addDays(14)->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div x-data="{ studentFilter: '' }">
                        <div class="flex items-center justify-between gap-2 mb-1.5">
                            <label class="block text-xs font-bold text-slate-700 uppercase">Pilih Siswa Penerima Tagihan *</label>
                            <input type="text" x-model="studentFilter" placeholder="Cari cepat nama / NIS..." class="text-xs rounded-lg border border-slate-200 px-2.5 py-1 w-52 focus:outline-none focus:ring-2 focus:ring-teal-500">
                        </div>
                        <div class="max-h-52 overflow-y-auto border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-1.5 text-xs">
                            @foreach($students as $st)
                                <label data-search="{{ strtolower($st->name . ' ' . $st->nis . ' ' . $st->unit->code->value) }}"
                                    x-show="!studentFilter || $el.dataset.search.includes(studentFilter.toLowerCase())"
                                    class="flex items-center gap-2.5 hover:bg-white p-1.5 rounded cursor-pointer">
                                    <input type="checkbox" name="student_ids[]" value="{{ $st->id }}" class="rounded text-emerald-600 focus:ring-emerald-500">
                                    <span class="font-bold text-slate-800">{{ $st->name }}</span>
                                    <span class="text-slate-400 font-mono">({{ $st->nis }} - {{ $st->unit->code->value }} / {{ $st->classroom?->name }})</span>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Catatan Tagihan (Opsional)</label>
                        <input type="text" name="notes" placeholder="Misal: Uang Pangkal Gelombang 1" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 flex justify-end">
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-md transition">
                        Buat Tagihan Insidentil &rarr;
                    </button>
                </div>
            </form>
        </div>

        <!-- Tab 3: Tagihan Bebas Siswa (Terintegrasi Multi-Kategori + Massal) -->
        <div x-show="tab === 'free'" x-cloak class="p-6 space-y-5" x-data="multiItemBilling({
            contextUrl: '{{ route('invoices.student-context') }}',
            initialStudentId: '{{ $preselectStudentId ?? '' }}',
            initialUnitId: '{{ $unitId ?: ($units->first()?->id ?? '') }}',
            initialAyId: '{{ $academicYears->firstWhere('is_active', true)?->id ?? ($academicYears->first()?->id ?? '') }}',
            initialMonth: {{ (int) date('n') }},
            initialYear: {{ (int) date('Y') }},
            defaultCategoryId: '{{ $feeCategories->firstWhere('code', 'LAINNYA')?->id ?? ($feeCategories->first()?->id ?? '') }}'
        })">

            @if(session('generated_bundle_student_id') && session('generated_bundle_ids'))
                <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="text-xs text-emerald-900">
                        <div class="font-black text-sm text-emerald-950">Invoice Multi-Kategori Siap Dicetak!</div>
                        <div class="mt-0.5">Tagihan siswa telah tersimpan di sistem dan siap dicetak dalam 1 lembar Invoice Gabungan PDF maupun dibayar di Kasir.</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('invoices.student-bundle-pdf', ['student' => session('generated_bundle_student_id'), 'invoice_ids' => session('generated_bundle_ids'), 'notes' => session('generated_bundle_notes')]) }}"
                           target="_blank"
                           class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs shadow-sm transition">
                            Cetak / Download Invoice Gabungan PDF
                        </a>
                        <a href="{{ route('payments.cashier', ['student_id' => session('generated_bundle_student_id')]) }}"
                           class="px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-xs shadow-sm transition">
                            Buka di Kasir SPP &rarr;
                        </a>
                    </div>
                </div>
            @endif

            <!-- Sub-Mode Switcher -->
            <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
                <button type="button" @click="freeMode = 'multi'"
                        :class="freeMode === 'multi' ? 'bg-[#0B3B6F] text-white shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    Per Siswa &mdash; Pilih Kategori, Auto Nominal, Cetak Invoice / Bayar
                </button>
                <button type="button" @click="freeMode = 'massal'"
                        :class="freeMode === 'massal' ? 'bg-amber-500 text-slate-950 shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-slate-200'"
                        class="px-4 py-2 rounded-xl text-xs font-bold transition cursor-pointer">
                    Massal &mdash; Banyak Siswa Sekaligus (Seragam / Tabel Excel)
                </button>
            </div>

            <!-- SUB-MODE A: PER SISWA MULTI-KATEGORI (PERSIS WORKFLOW ARSI + TERINTEGRASI PENUH) -->
            <div x-show="freeMode === 'multi'" class="space-y-5">

                <!-- 1. Pilih Siswa & Periode -->
                <div class="bg-slate-50 p-4 rounded-2xl border border-slate-200 grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                    <div class="md:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun Ajaran</label>
                        <select x-model="academicYearId" @change="loadContext()" class="w-full text-xs font-semibold rounded-xl border border-slate-200 bg-white px-3 py-2.5">
                            @foreach($academicYears as $ay)
                                <option value="{{ $ay->id }}">{{ $ay->name }} {{ $ay->is_active ? '(Aktif)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Filter Kelas</label>
                        <select x-model="classFilterId" @change="studentId = ''; ctx = null" class="w-full text-xs font-semibold rounded-xl border border-slate-200 bg-white px-3 py-2.5">
                            <option value="">-- Semua Kelas --</option>
                            @foreach($classrooms as $cls)
                                <option value="{{ $cls->id }}">{{ $cls->unit?->code?->value ?? '' }} &bull; {{ $cls->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Pilih Siswa *</label>
                        <select x-model="studentId" @change="loadContext()" class="w-full text-xs font-bold rounded-xl border border-teal-400 bg-white px-3 py-2.5 text-slate-900">
                            <option value="">-- Pilih Siswa --</option>
                            @foreach($students as $idx => $st)
                                <option value="{{ $st->id }}"
                                        data-classroom="{{ $st->classroom_id }}"
                                        x-show="!classFilterId || classFilterId == '{{ $st->classroom_id }}'">
                                    {{ $st->nis }} &mdash; {{ $st->name }} ({{ $st->unit?->code?->value }} / {{ $st->classroom?->name ?? '-' }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="md:col-span-2 grid grid-cols-2 gap-1.5">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Bulan</label>
                            <select x-model.number="billingMonth" @change="loadContext()" class="w-full text-xs rounded-xl border border-slate-200 bg-white px-2 py-2.5">
                                @for($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}">{{ \Carbon\Carbon::create(2026, $m, 1)->translatedFormat('M') }}</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tahun</label>
                            <input type="number" x-model.number="billingYear" @change="loadContext()" class="w-full text-xs rounded-xl border border-slate-200 bg-white px-2 py-2.5">
                        </div>
                    </div>
                </div>

                <!-- Empty Prompt if No Student Selected -->
                <div x-show="!studentId" class="p-8 rounded-2xl border border-dashed border-slate-300 bg-slate-50/60 text-center text-xs text-slate-500">
                    Pilih <strong>Siswa</strong> di atas untuk memunculkan Detail Info Siswa, daftar tagihan yang masih terbuka, dan pilihan kategori biaya dengan nominal otomatis.
                </div>

                <!-- Loaded Student Detail + Multi-Category Composer -->
                <div x-show="studentId" x-cloak class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

                    <!-- Left Column: Detail Info Siswa & Tagihan Belum Lunas -->
                    <div class="lg:col-span-4 space-y-4">
                        <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                            <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                                <h4 class="text-xs font-extrabold text-slate-700 uppercase tracking-wider">Detail Info Siswa</h4>
                                <span x-show="ctx?.student" class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                                      :class="ctx?.student?.status_value === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                      x-text="ctx?.student?.status_label ?? '-'"></span>
                            </div>
                            <div class="p-4 text-xs space-y-2" x-show="ctx?.student">
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">Nama Lengkap</span>
                                    <span class="col-span-2 font-bold text-slate-900" x-text="ctx.student.name"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">NIS / NISN</span>
                                    <span class="col-span-2 font-mono font-bold text-slate-800" x-text="ctx.student.nis + (ctx.student.nisn ? ' / ' + ctx.student.nisn : '')"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">Nama Unit</span>
                                    <span class="col-span-2 font-semibold text-slate-800" x-text="ctx.student.unit_name"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">Kelas Sekarang</span>
                                    <span class="col-span-2 font-semibold text-slate-800" x-text="ctx.student.classroom_name"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">Wali / Orang Tua</span>
                                    <span class="col-span-2 text-slate-700" x-text="ctx.student.parent_name"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">No. WhatsApp</span>
                                    <span class="col-span-2 font-mono text-slate-700" x-text="ctx.student.parent_whatsapp"></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1">
                                    <span class="text-slate-400">Saldo Tabungan</span>
                                    <span class="col-span-2 font-mono font-bold text-teal-700" x-text="formatRp(ctx.student.savings_balance)"></span>
                                </div>
                                <template x-if="ctx.student.discounts && ctx.student.discounts.length > 0">
                                    <div class="pt-1 border-t border-slate-100">
                                        <span class="text-[10px] font-bold text-emerald-700 uppercase">Beasiswa:</span>
                                        <span class="text-[11px] font-semibold text-emerald-800" x-text="ctx.student.discounts.join(', ')"></span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Tagihan Belum Lunas Siswa (Lunas tidak pernah muncul di sini) -->
                        <div class="bg-white rounded-2xl border border-amber-200 shadow-xs overflow-hidden">
                            <div class="px-4 py-3 bg-amber-50 border-b border-amber-200 flex items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-extrabold text-amber-900 uppercase">Tagihan Belum Lunas</h4>
                                    <p class="text-[10px] text-amber-700">Yang sudah dibayar otomatis hilang.</p>
                                </div>
                                <span class="font-mono font-black text-xs text-rose-700" x-text="formatRp(ctx?.total_open_arrears || 0)"></span>
                            </div>
                            <div class="p-3 space-y-2 max-h-60 overflow-y-auto text-xs">
                                <template x-if="!ctx?.open_invoices || ctx.open_invoices.length === 0">
                                    <div class="py-4 text-center text-emerald-700 font-semibold">Semua tagihan sebelumnya sudah lunas.</div>
                                </template>
                                <template x-for="inv in (ctx?.open_invoices || [])" :key="inv.id">
                                    <div class="p-2.5 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="font-bold text-slate-800 leading-snug break-words" x-text="inv.title"></div>
                                            <div class="text-[10px] text-slate-500 font-mono" x-text="inv.invoice_number + ' • ' + inv.period_label"></div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <div class="font-mono font-bold text-amber-700" x-text="formatRp(inv.remaining_amount)"></div>
                                            <button type="button" @click="addExistingInvoice(inv)" class="text-[10px] font-bold text-[#0B3B6F] hover:underline cursor-pointer">
                                                + Pilih
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                            <div x-show="ctx?.open_invoices && ctx.open_invoices.length > 0" class="px-3 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
                                <button type="button" @click="loadAllOpenInvoices()" class="text-[11px] font-bold text-[#0B3B6F] hover:underline cursor-pointer">
                                    Muat Semua ke Rincian &rarr;
                                </button>
                                <a :href="ctx?.bundle_pdf_url" target="_blank" class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white font-bold text-[10px]">
                                    Cetak Invoice Gabungan
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- Right Column: Detail Rincian Multi-Kategori & Pembayaran/Invoice -->
                    <form action="{{ route('invoices.store-multi-item') }}" method="POST" class="lg:col-span-8 bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
                        @csrf
                        <input type="hidden" name="student_id" :value="studentId">
                        <input type="hidden" name="academic_year_id" :value="academicYearId">
                        <input type="hidden" name="billing_month" :value="billingMonth">
                        <input type="hidden" name="billing_year" :value="billingYear">
                        <input type="hidden" name="action_mode" x-model="actionMode">

                        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Detail Pembayaran &amp; Rincian Tagihan</h4>
                                <p class="text-[11px] text-slate-500">Pilih kategori/komponen yang sudah dibuat maka nominal terisi otomatis. Tagihan lunas periode ini otomatis disembunyikan.</p>
                            </div>
                            <button type="button" @click="addEmptyRow()" class="px-3 py-1.5 rounded-xl bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs cursor-pointer">
                                + Tambah Baris Item
                            </button>
                        </div>

                        <div class="p-5 space-y-4">
                            <!-- Quick Pick by Category -->
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-[10px] font-bold text-slate-500 uppercase mr-1">Tambah Cepat Kategori:</span>
                                @foreach($feeCategories as $cat)
                                    <button type="button" @click="addCategoryItems({{ $cat->id }}, '{{ addslashes($cat->name) }}')"
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-teal-100 hover:text-teal-900 text-slate-700 text-[11px] font-bold transition cursor-pointer">
                                        + {{ $cat->name }}
                                    </button>
                                @endforeach
                            </div>

                            <!-- Rows List -->
                            <div class="space-y-2.5">
                                <template x-for="(row, rIdx) in rows" :key="row._key">
                                    <div class="p-3 rounded-xl border border-slate-200 bg-slate-50/70 space-y-2">
                                        <input type="hidden" :name="`rows[${rIdx}][existing_invoice_id]`" :value="row.existing_invoice_id || ''">
                                        <input type="hidden" :name="`rows[${rIdx}][fee_component_id]`" :value="row.fee_component_id || ''">
                                        <input type="hidden" :name="`rows[${rIdx}][fee_category_id]`" :value="row.fee_category_id || ''">

                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-center">
                                            <div class="sm:col-span-7">
                                                <select @change="onSelectOption(rIdx, $event.target.value)" x-model="row.picker_value"
                                                        class="w-full text-xs font-semibold rounded-xl border border-slate-300 bg-white px-3 py-2 text-slate-800">
                                                    <option value="">-- Pilih Kategori / Komponen Biaya atau Tagihan Terbuka --</option>
                                                    <optgroup label="Tagihan Belum Lunas Siswa (Sudah Terbit)">
                                                        <template x-for="inv in (ctx?.open_invoices || [])" :key="'inv-' + inv.id">
                                                            <option :value="`inv:${inv.id}`" x-text="`[BELUM LUNAS] ${inv.title} (${inv.period_label}) — ${formatRp(inv.remaining_amount)}`"></option>
                                                        </template>
                                                    </optgroup>
                                                    <optgroup label="Komponen &amp; Kategori Biaya (Auto Nominal)">
                                                        <template x-for="comp in availableUnpaidComponents()" :key="'comp-' + comp.id">
                                                            <option :value="`comp:${comp.id}`" x-text="`(${comp.code}) ${comp.name} [${comp.category_name}] — ${formatRp(comp.auto_amount)}`"></option>
                                                        </template>
                                                    </optgroup>
                                                    <option value="custom">+ Input Tagihan Bebas Custom (Ketik Sendiri)</option>
                                                </select>
                                            </div>

                                            <div class="sm:col-span-4">
                                                <div class="flex items-center">
                                                    <span class="px-2.5 py-2 bg-slate-200 text-slate-600 font-bold text-xs rounded-l-xl border border-r-0 border-slate-300">Rp</span>
                                                    <input type="number" min="0" required
                                                           :name="`rows[${rIdx}][amount]`"
                                                           x-model.number="row.amount"
                                                           class="w-full text-right font-mono font-bold text-xs rounded-r-xl border border-slate-300 bg-white px-3 py-2 text-slate-900">
                                                </div>
                                            </div>

                                            <div class="sm:col-span-1 text-right">
                                                <button type="button" @click="removeRow(rIdx)" x-show="rows.length > 1"
                                                        class="px-2.5 py-2 rounded-xl bg-rose-100 hover:bg-rose-200 text-rose-700 font-bold text-xs cursor-pointer">
                                                    &times;
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Extra fields when custom free item is chosen -->
                                        <div x-show="row.picker_value === 'custom'" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1">
                                            <input type="text" :name="`rows[${rIdx}][custom_title]`" x-model="row.custom_title"
                                                   placeholder="Nama item bebas (misal: Study Tour / Buku Tambahan)..."
                                                   :disabled="row.picker_value !== 'custom'"
                                                   :required="row.picker_value === 'custom'"
                                                   class="w-full text-xs rounded-lg border border-amber-300 bg-white px-3 py-1.5">
                                            <select x-model="row.fee_category_id" :disabled="row.picker_value !== 'custom'"
                                                    class="w-full text-xs rounded-lg border border-slate-300 bg-white px-3 py-1.5">
                                                @foreach($feeCategories as $cat)
                                                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>

                                        <div x-show="row.meta_badge" class="text-[10px] font-semibold text-teal-700" x-text="row.meta_badge"></div>
                                    </div>
                                </template>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-slate-100">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Tanggal Jatuh Tempo</label>
                                    <input type="date" name="due_date" value="{{ now()->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Keterangan Tambahan</label>
                                    <input type="text" name="notes" placeholder="Catatan opsional pada Invoice / Kwitansi..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
                                </div>
                            </div>

                            <!-- Optional Payment Settings when Admin Wants Direct Payment -->
                            <div class="p-4 rounded-2xl bg-emerald-50/70 border border-emerald-200 space-y-3">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div>
                                        <span class="text-[11px] font-bold text-emerald-800 uppercase">Total Tagihan / Pembayaran</span>
                                        <div class="text-2xl font-black text-slate-900 font-mono" x-text="formatRp(totalAmount())"></div>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-0.5">Akun Kas/Bank (Jika Langsung Bayar)</label>
                                            <select name="cash_account_id" class="w-full text-xs rounded-xl border border-emerald-300 bg-white px-2.5 py-2">
                                                <template x-for="ca in (ctx?.cash_accounts || [])" :key="ca.id">
                                                    <option :value="ca.id" x-text="`${ca.name} (${ca.unit_label})`"></option>
                                                </template>
                                                @foreach($cashAccounts as $ca)
                                                    <option x-show="!ctx" value="{{ $ca->id }}">{{ $ca->name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-0.5">Metode Pembayaran</label>
                                            <select name="payment_method" class="w-full text-xs rounded-xl border border-emerald-300 bg-white px-2.5 py-2">
                                                @foreach(\App\Enums\PaymentMethod::cases() as $pm)
                                                    <option value="{{ $pm->value }}">{{ $pm->label() }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2 border-t border-emerald-200/80">
                                    <button type="submit" @click="actionMode = 'invoice'"
                                            class="px-5 py-2.5 rounded-xl bg-[#0B3B6F] hover:bg-[#082d54] text-white font-bold text-xs shadow-sm transition cursor-pointer">
                                        Simpan Tagihan &amp; Cetak Invoice PDF
                                    </button>
                                    <button type="submit" @click="actionMode = 'pay_now'"
                                            class="px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs shadow-md transition cursor-pointer">
                                        Proses Pembayaran Sekarang &amp; Cetak Kwitansi
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- SUB-MODE B: MASSAL BANYAK SISWA SEKALIGUS (SERAGAM / GRID EXCEL) -->
            <div x-show="freeMode === 'massal'" x-cloak class="space-y-4">
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs">
                    <strong>Input Massal Kelas / Sekolah:</strong> Terbitkan tagihan bebas sekaligus untuk banyak siswa (nominal sama atau tabel per siswa). Data langsung masuk ke Tagihan Siswa, Rekap Tunggakan, Jurnal Piutang, dan Kasir SPP.
                </div>

                <form action="{{ route('invoices.store-free') }}" method="POST" class="space-y-4">
                    @csrf

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Unit Sekolah *</label>
                            <select name="unit_id" x-model="selectedUnitId" required class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                @foreach($units as $u)
                                    <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->code->value }})</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kategori Tagihan *</label>
                            <select name="fee_category_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                @foreach($feeCategories as $cat)
                                    <option value="{{ $cat->id }}" {{ $cat->code === 'LAINNYA' ? 'selected' : '' }}>{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Tahun Ajaran</label>
                            <select name="academic_year_id" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                @foreach($academicYears as $ay)
                                    <option value="{{ $ay->id }}" {{ $ay->is_active ? 'selected' : '' }}>{{ $ay->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Judul / Nama Tagihan Bebas *</label>
                            <input type="text" name="custom_title" required placeholder="Misal: Iuran Study Tour / Buku Paket Tambahan / Denda / Ekstra" class="w-full text-xs font-bold rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Batas Jatuh Tempo</label>
                            <input type="date" name="due_date" value="{{ now()->toDateString() }}" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200 flex flex-wrap items-center justify-between gap-3 text-xs">
                        <div class="font-bold text-slate-700">Metode Input Nominal:</div>
                        <div class="flex items-center gap-4">
                            <label class="flex items-center gap-1.5 cursor-pointer font-bold text-slate-800">
                                <input type="radio" name="input_mode" value="uniform" x-model="inputMode" class="text-amber-500">
                                Nominal Sama untuk Siswa Terpilih
                            </label>
                            <label class="flex items-center gap-1.5 cursor-pointer font-bold text-slate-800">
                                <input type="radio" name="input_mode" value="per_student" x-model="inputMode" class="text-amber-500">
                                Nominal Berbeda per Siswa (Tabel Excel)
                            </label>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
                        <div x-show="inputMode === 'uniform'">
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nominal Tagihan (Rp) *</label>
                            <input type="number" name="uniform_amount" :required="inputMode === 'uniform'" min="1000" placeholder="Misal: 150000" class="w-full text-xs font-bold rounded-xl border border-amber-300 bg-amber-50/40 px-3.5 py-2.5">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Filter Kelas</label>
                            <select x-model="selectedClassId" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                                <option value="">-- Semua Kelas di Unit --</option>
                                @foreach($classrooms as $cls)
                                    <option value="{{ $cls->id }}" x-show="!selectedUnitId || selectedUnitId == '{{ $cls->unit_id }}'">{{ $cls->name }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Cari Nama / NIS</label>
                            <input type="text" x-model="studentFilter" placeholder="Ketik nama atau NIS..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                        </div>
                    </div>

                    <div x-show="inputMode === 'uniform'" class="max-h-60 overflow-y-auto border border-slate-200 rounded-xl p-3 bg-slate-50 space-y-1 text-xs">
                        @foreach($students as $st)
                            <label data-search="{{ strtolower($st->name . ' ' . $st->nis) }}"
                                   x-show="(!selectedUnitId || selectedUnitId == '{{ $st->unit_id }}') && (!selectedClassId || selectedClassId == '{{ $st->classroom_id }}') && (!studentFilter || $el.dataset.search.includes(studentFilter.toLowerCase()))"
                                   class="flex items-center gap-2.5 hover:bg-white p-1.5 rounded cursor-pointer">
                                <input type="checkbox" name="student_ids[]" value="{{ $st->id }}" {{ $preselectStudentId === $st->id ? 'checked' : '' }} class="rounded text-amber-600 focus:ring-amber-500">
                                <span class="font-bold text-slate-800">{{ $st->name }}</span>
                                <span class="text-slate-400 font-mono">({{ $st->nis }} - {{ $st->unit->code->value }} / {{ $st->classroom?->name ?? '-' }})</span>
                            </label>
                        @endforeach
                    </div>

                    <div x-show="inputMode === 'per_student'" x-cloak class="border border-slate-200 rounded-xl overflow-hidden">
                        <div class="max-h-72 overflow-y-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-100 sticky top-0 text-slate-600 font-bold uppercase">
                                    <tr>
                                        <th class="py-2.5 px-3">Siswa &amp; Kelas</th>
                                        <th class="py-2.5 px-3 w-44 text-right">Nominal Tagihan (Rp)</th>
                                        <th class="py-2.5 px-3">Keterangan Baris (Opsional)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach($students as $idx => $st)
                                        <tr data-search="{{ strtolower($st->name . ' ' . $st->nis) }}"
                                            x-show="(!selectedUnitId || selectedUnitId == '{{ $st->unit_id }}') && (!selectedClassId || selectedClassId == '{{ $st->classroom_id }}') && (!studentFilter || $el.dataset.search.includes(studentFilter.toLowerCase()))"
                                            class="hover:bg-amber-50/40">
                                            <td class="py-2 px-3">
                                                <input type="hidden" name="rows[{{ $idx }}][student_id]" value="{{ $st->id }}" :disabled="inputMode !== 'per_student'">
                                                <div class="font-bold text-slate-800">{{ $st->name }}</div>
                                                <div class="text-[10px] text-slate-400 font-mono">{{ $st->nis }} &bull; {{ $st->classroom?->name ?? '-' }}</div>
                                            </td>
                                            <td class="py-2 px-3">
                                                <input type="number" name="rows[{{ $idx }}][amount]" min="0" placeholder="0 (lewati)" :disabled="inputMode !== 'per_student'"
                                                       class="w-full text-right font-mono font-bold text-xs rounded-lg border border-slate-300 px-2.5 py-1.5">
                                            </td>
                                            <td class="py-2 px-3">
                                                <input type="text" name="rows[{{ $idx }}][notes]" placeholder="Catatan..." :disabled="inputMode !== 'per_student'"
                                                       class="w-full text-xs rounded-lg border border-slate-200 px-2.5 py-1.5">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Catatan Umum (Opsional)</label>
                        <input type="text" name="notes" placeholder="Catatan yang tercetak di invoice..." class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5">
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end">
                        <button type="submit" class="px-6 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs shadow-md transition cursor-pointer">
                            Terbitkan Tagihan Massal ke Sistem &rarr;
                        </button>
                    </div>
                </form>
            </div>
        </div>

    </div>

    @push('scripts')
    <script>
        function multiItemBilling(cfg) {
            let uidSeq = 1;
            const makeEmpty = () => ({
                _key: 'row-' + (uidSeq++),
                picker_value: '',
                existing_invoice_id: '',
                fee_component_id: '',
                fee_category_id: cfg.defaultCategoryId || '',
                custom_title: '',
                amount: 0,
                meta_badge: '',
            });

            return {
                freeMode: 'multi',
                inputMode: 'uniform',
                selectedUnitId: cfg.initialUnitId,
                selectedClassId: '',
                studentFilter: '',

                contextUrl: cfg.contextUrl,
                studentId: cfg.initialStudentId || '',
                academicYearId: cfg.initialAyId || '',
                classFilterId: '',
                billingMonth: cfg.initialMonth,
                billingYear: cfg.initialYear,
                actionMode: 'invoice',
                ctx: null,
                rows: [makeEmpty()],

                init() {
                    if (this.studentId) {
                        this.loadContext();
                    }
                },

                async loadContext() {
                    if (!this.studentId) {
                        this.ctx = null;
                        return;
                    }
                    try {
                        const params = new URLSearchParams({
                            student_id: this.studentId,
                            academic_year_id: this.academicYearId || '',
                            month: this.billingMonth,
                            year: this.billingYear,
                        });
                        const res = await fetch(`${this.contextUrl}?${params.toString()}`, {
                            headers: { 'Accept': 'application/json' }
                        });
                        if (res.ok) {
                            this.ctx = await res.json();
                        }
                    } catch (e) {
                        console.error(e);
                    }
                },

                availableUnpaidComponents() {
                    return (this.ctx?.components || []).filter(c => !c.is_paid_for_period);
                },

                addEmptyRow() {
                    this.rows.push(makeEmpty());
                },

                removeRow(idx) {
                    if (this.rows.length > 1) {
                        this.rows.splice(idx, 1);
                    }
                },

                addExistingInvoice(inv) {
                    if (this.rows.some(r => String(r.existing_invoice_id) === String(inv.id))) {
                        return;
                    }
                    const target = (this.rows.length === 1 && !this.rows[0].picker_value) ? this.rows[0] : null;
                    const row = target || makeEmpty();
                    row.picker_value = `inv:${inv.id}`;
                    row.existing_invoice_id = inv.id;
                    row.fee_component_id = '';
                    row.fee_category_id = inv.fee_category_id || cfg.defaultCategoryId;
                    row.custom_title = '';
                    row.amount = inv.remaining_amount;
                    row.meta_badge = `Terhubung ke tagihan ${inv.invoice_number} (${inv.period_label})`;
                    if (!target) {
                        this.rows.push(row);
                    }
                },

                loadAllOpenInvoices() {
                    const opens = this.ctx?.open_invoices || [];
                    if (opens.length === 0) return;
                    opens.forEach(inv => this.addExistingInvoice(inv));
                },

                onSelectOption(idx, val) {
                    const row = this.rows[idx];
                    if (!val) {
                        row.existing_invoice_id = '';
                        row.fee_component_id = '';
                        row.amount = 0;
                        row.meta_badge = '';
                        return;
                    }
                    if (val === 'custom') {
                        row.existing_invoice_id = '';
                        row.fee_component_id = '';
                        row.meta_badge = 'Item Bebas Custom — ketik judul & nominal sesuai kebutuhan.';
                        return;
                    }
                    if (val.startsWith('inv:')) {
                        const invId = val.slice(4);
                        const inv = (this.ctx?.open_invoices || []).find(i => String(i.id) === invId);
                        if (inv) {
                            row.existing_invoice_id = inv.id;
                            row.fee_component_id = '';
                            row.fee_category_id = inv.fee_category_id || cfg.defaultCategoryId;
                            row.amount = inv.remaining_amount;
                            row.meta_badge = `Tagihan terbuka ${inv.invoice_number} (Sisa ${this.formatRp(inv.remaining_amount)})`;
                        }
                        return;
                    }
                    if (val.startsWith('comp:')) {
                        const compId = val.slice(5);
                        const comp = (this.ctx?.components || []).find(c => String(c.id) === compId);
                        if (comp) {
                            row.fee_category_id = comp.fee_category_id || cfg.defaultCategoryId;
                            if (comp.open_invoice_id) {
                                row.existing_invoice_id = comp.open_invoice_id;
                                row.fee_component_id = '';
                                row.amount = comp.open_remaining_amount;
                                row.meta_badge = `Otomatis memakai tagihan terbuka ${comp.open_invoice_number} (anti-duplikat)`;
                            } else {
                                row.existing_invoice_id = '';
                                row.fee_component_id = comp.id;
                                row.amount = comp.auto_amount;
                                row.meta_badge = comp.discount_amount > 0
                                    ? `Tarif standar ${this.formatRp(comp.default_amount)} - Diskon beasiswa ${this.formatRp(comp.discount_amount)}`
                                    : `Tarif standar komponen (${comp.category_name})`;
                            }
                        }
                    }
                },

                addCategoryItems(catId, catName) {
                    if (!this.ctx) return;
                    let added = 0;

                    (this.ctx.open_invoices || [])
                        .filter(inv => String(inv.fee_category_id) === String(catId))
                        .forEach(inv => {
                            this.addExistingInvoice(inv);
                            added++;
                        });

                    this.availableUnpaidComponents()
                        .filter(c => String(c.fee_category_id) === String(catId))
                        .forEach(c => {
                            if (c.open_invoice_id && this.rows.some(r => String(r.existing_invoice_id) === String(c.open_invoice_id))) {
                                return;
                            }
                            if (!c.open_invoice_id && this.rows.some(r => String(r.fee_component_id) === String(c.id))) {
                                return;
                            }
                            const target = (this.rows.length === 1 && !this.rows[0].picker_value) ? this.rows[0] : null;
                            const row = target || makeEmpty();
                            if (!target) {
                                this.rows.push(row);
                            }
                            const rowIdx = target ? 0 : (this.rows.length - 1);
                            row.picker_value = `comp:${c.id}`;
                            this.onSelectOption(rowIdx, `comp:${c.id}`);
                            added++;
                        });

                    if (added === 0) {
                        const target = (this.rows.length === 1 && !this.rows[0].picker_value) ? this.rows[0] : null;
                        const row = target || makeEmpty();
                        row.picker_value = 'custom';
                        row.fee_category_id = String(catId);
                        row.custom_title = catName || '';
                        row.meta_badge = `Item kategori "${catName}" — ketik judul & nominal.`;
                        if (!target) {
                            this.rows.push(row);
                        }
                    }
                },

                totalAmount() {
                    return this.rows.reduce((sum, r) => sum + (parseInt(r.amount, 10) || 0), 0);
                },

                formatRp(n) {
                    return 'Rp ' + new Intl.NumberFormat('id-ID').format(parseInt(n, 10) || 0);
                }
            };
        }
    </script>
    @endpush

    <!-- Modal: Buat Kategori Baru -->
    <div x-show="newCatModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4">
        <div @click.away="newCatModal = false" class="bg-white rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <h3 class="text-base font-extrabold text-slate-900">Buat Kategori Tagihan Baru</h3>
            <form action="{{ route('categories.fee-categories.store') }}" method="POST" class="space-y-3">
                @csrf
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Nama Kategori *</label>
                    <input type="text" name="name" required placeholder="Misal: Biaya Outing / Buku" class="w-full text-xs rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 uppercase mb-1">Kode Singkat (Opsional)</label>
                    <input type="text" name="code" class="w-full text-xs font-mono uppercase rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5">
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
