@php
    $appSetting = app(\App\Services\AppSettingService::class);
    $appName = app_setting('app_name', 'SmartKas');
    $foundationShort = app_setting('foundation_short_name', 'Yayasan Generasi Robbani Sumsel');
    $foundationName = app_setting('foundation_name', 'Yayasan Generasi Robbani Sumatera Selatan');
    $academicYear = app_setting('academic_year_label', '2026/2027');
    $appLogoUrl = app_asset_url(app_setting('app_logo_path', 'images/smartkas-horizontal.png'));
    $appIconUrl = app_asset_url(app_setting('app_icon_path', 'images/smartkas-icon.png'), 'images/smartkas-icon.png');
    $activeTheme = $appSetting->activeTheme();
    $tableDensity = app_setting('table_density', 'comfortable');
@endphp
<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50" style="font-size: {{ $appSetting->activeFontSizePx() }}px;">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title . ' - ' : '' }}{{ $appName }} | {{ $foundationShort }}</title>
    <link rel="icon" type="image/png" href="{{ $appIconUrl }}">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>
        :root {
            --font-sans: {!! $appSetting->activeFontStack() !!};
            --font-mono: {!! $appSetting->activeFontStack() !!};
            --brand-sidebar: {{ $activeTheme['sidebar'] }};
            --brand-footer: {{ $activeTheme['footer'] }};
        }
        body {
            font-family: var(--font-sans) !important;
            line-height: 1.5;
        }
        .font-mono {
            font-family: var(--font-sans) !important;
            font-variant-numeric: tabular-nums;
            font-feature-settings: "tnum" 1;
        }
        [data-density="compact"] table td,
        [data-density="compact"] table th {
            padding-top: 0.45rem !important;
            padding-bottom: 0.45rem !important;
        }
    </style>
</head>
<body class="h-screen overflow-hidden antialiased text-slate-800 bg-slate-50 flex" data-density="{{ $tableDensity }}" x-data="{ sidebarOpen: false }">

    <!-- Mobile Sidebar Backdrop -->
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         x-transition:enter="transition-opacity ease-linear duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-sm lg:hidden"></div>

    <!-- Sidebar Navigation (Deep Institutional Theme) -->
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           style="background-color: var(--brand-sidebar);"
           class="fixed inset-y-0 left-0 z-50 w-72 lg:w-64 shrink-0 text-white flex flex-col h-full transition-transform duration-200 ease-in-out lg:translate-x-0 lg:static lg:inset-auto border-r border-slate-800/40 shadow-2xl lg:shadow-none">

        <!-- App Official Logo Card -->
        <div class="p-4 border-b border-white/10">
            <div class="bg-white rounded-2xl px-4 py-2.5 shadow-md flex items-center justify-between gap-2">
                <a href="{{ route('dashboard') }}" class="flex items-center">
                    <img src="{{ $appLogoUrl }}" alt="{{ $appName }}" class="h-8 w-auto object-contain">
                </a>
                <button @click="sidebarOpen = false" class="lg:hidden p-1.5 rounded-lg text-slate-400 hover:text-slate-700 hover:bg-slate-100">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <div class="mt-2.5 px-1 flex items-center justify-between gap-2 text-[10px] text-teal-200/85 font-semibold tracking-wide">
                <span class="leading-tight">{{ $foundationShort }}</span>
                <span class="px-1.5 py-0.5 rounded bg-white/10 text-white shrink-0">4 Unit</span>
            </div>
        </div>

        <!-- Navigation Links -->
        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1 text-[13px] font-medium custom-scrollbar">

            <!-- Dashboard -->
            <a href="{{ route('dashboard') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('dashboard') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('dashboard') ? 'text-white' : 'text-teal-300' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
                </svg>
                <span>Dashboard Utama</span>
            </a>

            <!-- Quick Action POS: Kasir Pembayaran SPP -->
            @can('receive-payments')
                <div class="pt-2 pb-2">
                    <a href="{{ route('payments.cashier') }}"
                       class="flex items-center justify-between px-3.5 py-2.5 rounded-xl bg-gradient-to-r from-amber-400 to-amber-500 hover:from-amber-300 hover:to-amber-400 text-slate-950 font-extrabold shadow-lg shadow-slate-950/20 transition">
                        <span class="flex items-center gap-2.5">
                            <svg class="w-5 h-5 shrink-0 text-slate-950" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <span>Kasir SPP (POS)</span>
                        </span>
                        <span class="text-[10px] bg-slate-950/15 px-1.5 py-0.5 rounded-md font-black tracking-wide">POS</span>
                    </a>
                </div>
            @endcan

            <!-- SECTION: PENERIMAAN SISWA -->
            <div class="pt-3 pb-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-widest px-3">
                Penerimaan Siswa
            </div>

            <a href="{{ route('invoices.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('invoices.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('invoices.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Tagihan Siswa</span>
            </a>

            <a href="{{ route('general-bills.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('general-bills.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('general-bills.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                </svg>
                <span>Tagihan Bebas (Umum)</span>
            </a>

            <a href="{{ route('payments.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('payments.index', 'payments.show') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('payments.index', 'payments.show') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                </svg>
                <span>Riwayat Kwitansi</span>
            </a>

            <a href="{{ route('savings.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('savings.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('savings.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/>
                </svg>
                <span>Tabungan Siswa</span>
            </a>

            <a href="{{ route('tpa.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('tpa.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('tpa.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.828 14.828a4 4 0 01-5.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Layanan &amp; Rekap TPA</span>
            </a>

            <a href="{{ route('students.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('students.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('students.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                </svg>
                <span>Data Siswa &amp; Kelas</span>
            </a>

            @if(auth()->user()->can('manage-categories') || auth()->user()->can('manage-settings'))
                <a href="{{ route('categories.index') }}"
                   class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('categories.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('categories.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                    </svg>
                    <span>Kategori &amp; Tarif Biaya</span>
                </a>
            @endif

            <!-- SECTION: PENGELUARAN & ANGGARAN -->
            <div class="pt-4 pb-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-widest px-3">
                Pengeluaran &amp; Kas
            </div>

            <a href="{{ route('expenses.index') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('expenses.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('expenses.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span>Pengajuan Belanja &amp; Kas</span>
            </a>

            <a href="{{ route('accounting.petty-cash') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.petty-cash*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.petty-cash*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                </svg>
                <span>Kas Kecil (Petty Cash)</span>
            </a>

            <a href="{{ route('accounting.cash-transactions') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.cash-transactions*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.cash-transactions*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                </svg>
                <span>Kas Non-Siswa &amp; Mutasi</span>
            </a>

            <!-- SECTION: LAPORAN & AKUNTANSI KEUANGAN -->
            <div class="pt-4 pb-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-widest px-3">
                Akuntansi &amp; Laporan
            </div>

            <a href="{{ route('reports.cash-ledger') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('reports.cash-ledger*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('reports.cash-ledger*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/>
                </svg>
                <span>Buku Kas Umum (BKU)</span>
            </a>

            <a href="{{ route('accounting.general-ledger') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.general-ledger*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.general-ledger*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                </svg>
                <span>Buku Besar (Ledger)</span>
            </a>

            <a href="{{ route('accounting.balance-sheet') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.balance-sheet*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.balance-sheet*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 6l3 1m0 0l-3 9a5.002 5.002 0 006.001 0M6 7l3 9M6 7l6-2m6 2l3-1m-3 1l-3 9a5.002 5.002 0 006.001 0M18 7l3 9m-3-9l-6-2m0-2v2m0 16V5m0 16H9m3 0h3"/>
                </svg>
                <span>Neraca &amp; Neraca Saldo</span>
            </a>

            <a href="{{ route('accounting.receivables') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.receivables*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.receivables*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                <span>Buku Piutang &amp; Aging</span>
            </a>

            <a href="{{ route('reports.income-expense') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('reports.income-expense*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('reports.income-expense*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                </svg>
                <span>Surplus / Defisit</span>
            </a>

            <a href="{{ route('reports.arrears') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('reports.arrears*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('reports.arrears*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span>Rekap Tunggakan SPP</span>
            </a>

            <a href="{{ route('reports.unit-recap') }}"
               class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('reports.unit-recap*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('reports.unit-recap*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                </svg>
                <span>Rekap Yayasan &amp; Unit</span>
            </a>

            @can('view-accounting')
                <a href="{{ route('accounting.journals') }}"
                   class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('accounting.journals*', 'accounting.coa*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                    <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('accounting.journals*', 'accounting.coa*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    <span>Jurnal &amp; Bagan Akun (COA)</span>
                </a>
            @endcan

            @if(auth()->user()->can('manage-closing-periods') || auth()->user()->can('view-audit-logs') || auth()->user()->can('manage-settings'))
                <div class="pt-4 pb-1 text-[10px] font-extrabold text-slate-400 uppercase tracking-widest px-3">
                    Tata Kelola &amp; Audit
                </div>

                @can('manage-closing-periods')
                    <a href="{{ route('closing-periods.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('closing-periods.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('closing-periods.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                        </svg>
                        <span>Tutup Buku Bulanan</span>
                    </a>
                @endcan

                @can('view-audit-logs')
                    <a href="{{ route('audit-logs.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('audit-logs.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('audit-logs.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                        </svg>
                        <span>Audit Trail (Log)</span>
                    </a>
                @endcan

                @can('manage-settings')
                    <a href="{{ route('settings.index') }}"
                       class="flex items-center gap-3 px-3 py-2 rounded-xl transition {{ request()->routeIs('settings.*') ? 'bg-teal-600 text-white font-bold shadow-md shadow-teal-950/30' : 'text-slate-200 hover:bg-white/10 hover:text-white' }}">
                        <svg class="w-5 h-5 shrink-0 {{ request()->routeIs('settings.*') ? 'text-white' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span>Pengaturan Aplikasi</span>
                    </a>
                @endcan
            @endif

        </nav>

        <!-- Current User Profile in Footer -->
        <div class="p-3.5 border-t border-white/10" style="background-color: var(--brand-footer);">
            <div class="flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-teal-600 text-white font-extrabold text-sm flex items-center justify-center shrink-0 shadow-sm">
                        {{ mb_substr(auth()->user()->name, 0, 1) }}
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-bold text-white leading-snug break-words">{{ auth()->user()->name }}</div>
                        <div class="text-[11px] text-teal-300 font-medium leading-snug break-words">{{ auth()->user()->displayRoleTitle() }}</div>
                    </div>
                </div>

                <form action="{{ route('logout') }}" method="POST" class="shrink-0">
                    @csrf
                    <button type="submit" title="Keluar / Logout" class="p-2 rounded-xl bg-white/10 hover:bg-rose-600 text-slate-200 hover:text-white transition cursor-pointer">
                        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0 h-full overflow-hidden">

        <!-- Top Institutional Header Bar -->
        <header class="min-h-16 py-2 shrink-0 bg-white/95 backdrop-blur-md border-b border-slate-200 flex items-center justify-between gap-3 px-4 sm:px-6 z-20">
            <div class="flex items-center gap-3 min-w-0">
                <button @click="sidebarOpen = true" class="lg:hidden p-2 rounded-xl text-slate-600 hover:bg-slate-100 transition shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>

                <div class="flex flex-wrap items-center gap-2 min-w-0">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold bg-teal-50 text-[#0B3B6F] border border-teal-200 leading-snug">
                        <span class="w-2 h-2 rounded-full bg-teal-500 shrink-0"></span>
                        <span>{{ auth()->user()->unit?->name ?? "{$foundationName} (Pusat Konsolidasi)" }}</span>
                    </span>
                    <span class="text-xs text-slate-500 font-medium hidden md:inline shrink-0">&bull; TA {{ $academicYear }}</span>
                </div>
            </div>

            <!-- Top Header Right -->
            <div class="flex items-center gap-2.5 shrink-0">
                @can('receive-payments')
                    <a href="{{ route('payments.cashier') }}" class="hidden sm:inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-900 border border-amber-300 text-xs font-bold transition">
                        <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <span>Kasir POS</span>
                    </a>
                @endcan

                <div class="px-3 py-1.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-700 text-xs font-bold hidden sm:block">
                    {{ auth()->user()->displayRoleTitle() }}
                </div>
            </div>
        </header>

        <!-- Flash Messages & Main Scrollable Content -->
        <main class="flex-1 overflow-y-auto overflow-x-hidden bg-slate-50/80 p-4 sm:p-6">
            <div class="max-w-[1440px] mx-auto space-y-6">

                @if(session('success'))
                    <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs sm:text-sm flex items-center gap-3 shadow-sm">
                        <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                            </svg>
                        </div>
                        <span class="font-medium">{{ session('success') }}</span>
                    </div>
                @endif

                @if(session('error') || $errors->any())
                    <div class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-rose-900 text-xs sm:text-sm shadow-sm">
                        <div class="flex items-center gap-2 font-bold mb-1">
                            <svg class="w-5 h-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <span>Perhatian / Terjadi Kesalahan:</span>
                        </div>
                        <ul class="list-disc list-inside ml-6 text-xs text-rose-800 space-y-0.5">
                            @if(session('error'))
                                <li>{{ session('error') }}</li>
                            @endif
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                {{ $slot ?? '' }}
                @yield('content')

            </div>
        </main>
    </div>

    @stack('scripts')
</body>
</html>
