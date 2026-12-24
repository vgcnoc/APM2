<template>
    <div class="apm-shell workspace-ui workspace-partner min-h-screen flex flex-col transition-colors">
        <!-- Top Navbar (Executive Glass Fintech Shell) -->
        <nav class="apm-topbar bg-white/85 dark:bg-slate-950/85 backdrop-blur-2xl shadow-[0_1px_0_rgba(15,23,42,0.06)] dark:shadow-[0_1px_0_rgba(148,163,184,0.12)] border-b border-slate-200/80 dark:border-slate-800/80 sticky top-0 z-50 transition-colors print:hidden">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
                <div class="flex justify-between items-center h-16 gap-2 sm:gap-3 lg:gap-4">
                    <!-- Sisi Kiri: Hamburger Mobile & Logo -->
                    <div class="flex items-center gap-2 sm:gap-3 shrink-0">
                        <button
                            @click="toggleMobileMenu"
                            type="button"
                            class="md:hidden inline-flex items-center justify-center w-9 h-9 rounded-xl text-slate-600 hover:text-slate-900 hover:bg-slate-100 dark:text-slate-300 dark:hover:text-white dark:hover:bg-slate-800/80 border border-transparent hover:border-slate-200 dark:hover:border-slate-700 transition-all focus:outline-none cursor-pointer"
                            :aria-expanded="showMobileMenu"
                            aria-label="Buka menu navigasi"
                        >
                            <svg v-if="!showMobileMenu" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                            <svg v-else class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>

                        <Link href="/client-area/dashboard" class="flex-shrink-0 flex items-center gap-2 group">
                            <AppLogo context="navbar" :prefer-company-logo="true" />
                        </Link>
                    </div>

                    <!-- Menu Utama Desktop: Executive Glass Pill Rail -->
                    <div class="hidden md:flex items-center justify-center min-w-0">
                        <div class="inline-flex items-center gap-0.5 lg:gap-1 p-1 rounded-2xl bg-slate-100/85 dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-700/70 shadow-inner">
                            <!-- 1. Dashboard -->
                            <Link
                                href="/client-area/dashboard"
                                class="inline-flex items-center gap-1.5 px-2.5 lg:px-3 py-1.5 rounded-xl text-xs lg:text-[13px] whitespace-nowrap shrink-0 transition-all duration-200"
                                :class="isDashboardActive
                                    ? 'bg-white dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 font-bold shadow-xs ring-1 ring-slate-200/90 dark:ring-indigo-400/35'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-white/70 dark:hover:bg-slate-800/70 font-semibold'"
                            >
                                <svg class="w-4 h-4 shrink-0" :class="isDashboardActive ? 'text-indigo-600 dark:text-indigo-300' : 'opacity-75'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                                </svg>
                                <span>Dashboard</span>
                            </Link>

                            <!-- 2. Loket Bayar -->
                            <Link
                                v-if="canPayBills"
                                href="/client-area/biller"
                                class="inline-flex items-center gap-1.5 px-2 lg:px-3 py-1.5 rounded-xl text-xs lg:text-[13px] whitespace-nowrap shrink-0 transition-all duration-200"
                                :class="isBillerActive
                                    ? 'bg-white dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 font-bold shadow-xs ring-1 ring-emerald-200/90 dark:ring-emerald-400/35'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-emerald-600 dark:hover:text-emerald-300 hover:bg-white/70 dark:hover:bg-slate-800/70 font-semibold'"
                            >
                                <svg class="w-4 h-4 shrink-0 opacity-85" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                                <span>Loket<span class="hidden lg:inline"> Bayar</span></span>
                            </Link>

                            <!-- 3. Voucher (Dropdown) -->
                            <div v-if="canSellVouchers" class="relative shrink-0" ref="voucherDropdownRef">
                                <button
                                    type="button"
                                    @click="toggleMenu('voucher')"
                                    class="inline-flex items-center gap-1.5 px-2.5 lg:px-3 py-1.5 rounded-xl text-xs lg:text-[13px] whitespace-nowrap shrink-0 transition-all duration-200 cursor-pointer"
                                    :class="isVoucherActive
                                        ? 'bg-white dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 font-bold shadow-xs ring-1 ring-indigo-200/90 dark:ring-indigo-400/35'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-300 hover:bg-white/70 dark:hover:bg-slate-800/70 font-semibold'"
                                >
                                    <svg class="w-4 h-4 shrink-0 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                                    </svg>
                                    <span>Voucher</span>
                                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openMenu === 'voucher' ? 'rotate-180 text-indigo-600 dark:text-indigo-400' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>

                                <div
                                    v-if="openMenu === 'voucher'"
                                    class="absolute left-0 mt-2.5 w-72 bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl rounded-2xl shadow-xl border border-gray-200/80 dark:border-gray-800 p-1.5 z-50 animate-fade-in-up"
                                >
                                    <div class="px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Layanan Hotspot Voucher
                                    </div>
                                    <Link
                                        href="/vouchers"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-indigo-50/70 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url === '/vouchers' || $page.url.startsWith('/vouchers?') ? 'bg-indigo-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Semua Voucher</p>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Generate, cetak &amp; bagikan WA</p>
                                        </div>
                                    </Link>
                                    <Link
                                        href="/vouchers/online"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-emerald-50/70 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url.startsWith('/vouchers/online') || $page.url.startsWith('/vouchers/offline') ? 'bg-emerald-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform relative">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                            <span class="absolute top-1 right-1 w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Monitoring Sesi</p>
                                                <span class="text-[9px] font-extrabold px-1.5 py-0.5 bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300 rounded-md">Live</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Pantau online, offline &amp; kick</p>
                                        </div>
                                    </Link>
                                    <Link
                                        href="/vouchers/expired"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-rose-50/70 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url.startsWith('/vouchers/expired') ? 'bg-rose-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Voucher Expired</p>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Riwayat &amp; perpanjang masa aktif</p>
                                        </div>
                                    </Link>
                                    <div class="my-1 border-t border-gray-100 dark:border-gray-800"></div>
                                    <button
                                        type="button"
                                        @click="openLayoutTutorialModal"
                                        class="w-full text-left flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-emerald-50/70 dark:hover:bg-gray-800/80 transition-colors group cursor-pointer"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                                            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Video Tutorial</p>
                                                <span class="text-[9px] font-extrabold px-1.5 py-0.5 bg-indigo-100 text-indigo-700 dark:bg-indigo-900/60 dark:text-indigo-300 rounded-md">HD</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Panduan suara + download MP4</p>
                                        </div>
                                    </button>
                                </div>
                            </div>

                            <!-- 4. Keuangan (Dropdown Tagihan, Kasbon & Mutasi) -->
                            <div class="relative shrink-0" ref="financeDropdownRef">
                                <button
                                    type="button"
                                    @click="toggleMenu('finance')"
                                    class="inline-flex items-center gap-1.5 px-2.5 lg:px-3 py-1.5 rounded-xl text-xs lg:text-[13px] whitespace-nowrap shrink-0 transition-all duration-200 cursor-pointer"
                                    :class="isBillingActive
                                        ? 'bg-white dark:bg-sky-500/20 text-sky-600 dark:text-sky-300 font-bold shadow-xs ring-1 ring-sky-200/90 dark:ring-sky-400/35'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-sky-600 dark:hover:text-sky-300 hover:bg-white/70 dark:hover:bg-slate-800/70 font-semibold'"
                                >
                                    <svg class="w-4 h-4 shrink-0 opacity-80" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                                    </svg>
                                    <span>Keuangan</span>
                                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openMenu === 'finance' ? 'rotate-180 text-blue-600 dark:text-blue-400' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>

                                <div
                                    v-if="openMenu === 'finance'"
                                    class="absolute left-0 mt-2.5 w-72 bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl rounded-2xl shadow-xl border border-gray-200/80 dark:border-gray-800 p-1.5 z-50 animate-fade-in-up"
                                >
                                    <div class="px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Saldo, Faktur &amp; Kasbon
                                    </div>
                                    <Link
                                        href="/client-area/billing?tab=invoices"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-blue-50/70 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="isBillingActive && !$page.url.includes('tab=mutations') ? 'bg-blue-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Tagihan &amp; Kasbon</p>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Faktur top up &amp; rincian kasbon</p>
                                        </div>
                                    </Link>
                                    <Link
                                        href="/client-area/billing?tab=mutations"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-purple-50/70 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url.includes('tab=mutations') ? 'bg-purple-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-purple-50 dark:bg-purple-950/60 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Mutasi Saldo &amp; Royalti</p>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Riwayat debit, kredit &amp; override</p>
                                        </div>
                                    </Link>
                                </div>
                            </div>

                            <!-- 5. Mitra Affiliate (Dropdown Terpadu) -->
                            <div v-if="canAccessAffiliate" class="relative shrink-0" ref="affiliateDropdownRef">
                                <button
                                    type="button"
                                    @click="toggleMenu('affiliate')"
                                    class="inline-flex items-center gap-1.5 px-2.5 lg:px-3 py-1.5 rounded-xl text-xs lg:text-[13px] whitespace-nowrap shrink-0 transition-all duration-200 cursor-pointer"
                                    :class="isAffiliateActive
                                        ? 'bg-white dark:bg-violet-500/20 text-violet-600 dark:text-violet-300 font-bold shadow-xs ring-1 ring-violet-200/90 dark:ring-violet-400/35'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-violet-600 dark:hover:text-violet-300 hover:bg-white/70 dark:hover:bg-slate-800/70 font-semibold'"
                                >
                                    <svg class="w-4 h-4 shrink-0 opacity-85 text-violet-500 dark:text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    </svg>
                                    <span>Affiliate</span>
                                    <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="openMenu === 'affiliate' ? 'rotate-180 text-violet-600 dark:text-violet-400' : 'text-slate-400'" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                    </svg>
                                </button>

                                <div
                                    v-if="openMenu === 'affiliate'"
                                    class="absolute right-0 mt-2.5 w-72 bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl rounded-2xl shadow-xl border border-gray-200/80 dark:border-gray-800 p-1.5 z-50 animate-fade-in-up"
                                >
                                    <div class="px-3 py-1.5 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                                        Program Kemitraan Affiliate
                                    </div>
                                    <Link
                                        href="/affiliate/booking/create"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-violet-50/80 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url.startsWith('/affiliate/booking') ? 'bg-violet-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-violet-100 dark:bg-violet-950/60 text-violet-600 dark:text-violet-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Booking Pelanggan Baru</p>
                                                <span class="text-[9px] font-extrabold px-1.5 py-0.5 bg-violet-100 text-violet-700 dark:bg-violet-900/60 dark:text-violet-300 rounded-md">Baru</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Daftarkan WiFi rumah &amp; raih komisi</p>
                                        </div>
                                    </Link>
                                    <Link
                                        href="/affiliate/dashboard?tab=downlines&register=1"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-teal-50/80 dark:hover:bg-gray-800/80 transition-colors group"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-teal-100 dark:bg-teal-950/60 text-teal-600 dark:text-teal-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5">
                                                <p class="text-xs font-bold text-gray-900 dark:text-gray-100">+ Daftarkan Downline Affiliate</p>
                                                <span class="text-[9px] font-extrabold px-1.5 py-0.5 bg-emerald-100 text-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-300 rounded-md">Aktif</span>
                                            </div>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Bangun tim sales &amp; komisi pasif L1/L2</p>
                                        </div>
                                    </Link>
                                    <Link
                                        href="/affiliate/dashboard"
                                        @click="closeAllMenus"
                                        class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-emerald-50/80 dark:hover:bg-gray-800/80 transition-colors group"
                                        :class="$page.url.startsWith('/affiliate') && !$page.url.startsWith('/affiliate/booking') ? 'bg-emerald-50/80 dark:bg-gray-800' : ''"
                                    >
                                        <div class="w-8 h-8 rounded-xl bg-emerald-100 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="text-xs font-bold text-gray-900 dark:text-gray-100">Komisi &amp; Tarik Saldo</p>
                                            <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate">Pantau pelanggan, downline &amp; withdraw</p>
                                        </div>
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sisi Kanan: Utilitas, Switcher & Profile -->
                    <div class="flex items-center gap-1.5 sm:gap-2 shrink-0 relative">
                        <!-- Quick Switcher to Admin ISP Panel (Desktop Lebar) -->
                        <Link
                            v-if="isAdmin"
                            href="/switch-portal/staff"
                            class="hidden 2xl:inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60 border border-indigo-200/80 dark:border-indigo-800/80 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 transition whitespace-nowrap shrink-0"
                            title="Beralih ke Panel Utama Admin ISP"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                            </svg>
                            <span>Admin ISP</span>
                        </Link>

                        <ThemeToggle />

                        <!-- User Profile Dropdown -->
                        <div class="relative" ref="userDropdownRef">
                            <button
                                type="button"
                                @click="toggleMenu('user')"
                                class="flex items-center gap-2 focus:outline-none hover:bg-slate-100/80 dark:hover:bg-gray-800 p-1 lg:pr-2 rounded-xl transition-colors cursor-pointer border border-transparent hover:border-slate-200/70 dark:hover:border-gray-700"
                            >
                                <img
                                    class="h-8 w-8 rounded-full object-cover ring-2 ring-blue-500/25 shadow-2xs shrink-0"
                                    :src="'https://ui-avatars.com/api/?name='+encodeURIComponent($page.props.auth?.user?.name || 'User')+'&color=4F46E5&background=EEF2FF'"
                                    :alt="$page.props.auth?.user?.name || 'User'"
                                />
                                <div class="hidden lg:flex flex-col items-start text-left max-w-[100px]">
                                    <span class="text-xs font-bold text-gray-800 dark:text-gray-100 truncate w-full leading-tight">
                                        {{ $page.props.auth?.user?.name || 'User' }}
                                    </span>
                                    <span class="text-[10px] font-medium text-slate-400 dark:text-slate-400 leading-tight truncate w-full">
                                        {{ partnerStatusLabel }}
                                    </span>
                                </div>
                                <svg
                                    class="w-3.5 h-3.5 text-gray-400 transition-transform duration-200 hidden lg:block"
                                    :class="openMenu === 'user' ? 'rotate-180' : ''"
                                    fill="none"
                                    stroke="currentColor"
                                    viewBox="0 0 24 24"
                                >
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <div
                                v-if="openMenu === 'user'"
                                class="absolute right-0 mt-2.5 w-64 bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl rounded-2xl shadow-xl p-1.5 border border-gray-200/80 dark:border-gray-800 z-50 animate-fade-in-up"
                            >
                                <div class="px-3.5 py-3 mb-1 rounded-xl bg-slate-50/90 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-800">
                                    <p class="text-xs font-extrabold text-gray-900 dark:text-gray-100 truncate">{{ $page.props.auth?.user?.name }}</p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400 truncate mt-0.5">{{ $page.props.auth?.user?.email }}</p>
                                    <div class="mt-2 inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-bold"
                                        :class="isMasterBiller ? 'bg-amber-100 dark:bg-amber-950/70 text-amber-800 dark:text-amber-300' : 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300'">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="isMasterBiller ? 'bg-amber-500' : 'bg-blue-500'"></span>
                                        {{ partnerStatusLabel }}
                                    </div>
                                </div>

                                <Link
                                    v-if="hasPersonalPackage"
                                    href="/my/dashboard"
                                    @click="closeAllMenus"
                                    class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-slate-100/80 dark:hover:bg-gray-800 transition-colors"
                                >
                                    <svg class="w-4 h-4 text-sky-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01M5.636 13.636a9 9 0 0112.728 0"/></svg>
                                    <span>Layanan Internet Saya</span>
                                </Link>

                                <button
                                    type="button"
                                    @click="openLayoutTutorialModal"
                                    class="w-full text-left flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50/70 dark:hover:bg-gray-800 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                    <span>Video Tutorial Lengkap</span>
                                </button>

                                <button
                                    type="button"
                                    @click="openChangePassword"
                                    class="w-full text-left flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-gray-700 dark:text-gray-200 hover:bg-slate-100/80 dark:hover:bg-gray-800 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                    </svg>
                                    <span>Ganti Password</span>
                                </button>

                                <Link
                                    v-if="isAdmin"
                                    href="/switch-portal/staff"
                                    @click="closeAllMenus"
                                    class="flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                                    </svg>
                                    <span>Panel Admin ISP</span>
                                </Link>

                                <div class="my-1 border-t border-gray-100 dark:border-gray-800"></div>

                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    class="w-full text-left flex items-center gap-2.5 px-3 py-2 rounded-xl text-xs font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                    </svg>
                                    <span>Keluar (Logout)</span>
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile Categorized Drawer Menu (< md) -->
            <div v-if="showMobileMenu" class="md:hidden border-t border-slate-200/80 dark:border-slate-800 bg-white/95 dark:bg-slate-950/95 backdrop-blur-2xl max-h-[78vh] overflow-y-auto shadow-2xl">
                <div class="px-3.5 py-3.5 space-y-4">
                    <!-- Mobile Profile Identity Banner -->
                    <div class="flex items-center justify-between gap-3 p-3 rounded-2xl bg-gradient-to-r from-slate-50 to-indigo-50/60 dark:from-slate-900 dark:to-indigo-950/40 border border-slate-200/80 dark:border-slate-800">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <img
                                class="h-9 w-9 rounded-full object-cover ring-2 ring-indigo-500/30 shrink-0"
                                :src="'https://ui-avatars.com/api/?name='+encodeURIComponent($page.props.auth?.user?.name || 'User')+'&color=4F46E5&background=EEF2FF'"
                                :alt="$page.props.auth?.user?.name || 'User'"
                            />
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-slate-900 dark:text-white truncate">{{ $page.props.auth?.user?.name }}</p>
                                <p class="text-[11px] font-semibold inline-flex items-center gap-1 truncate" :class="isMasterBiller ? 'text-amber-600 dark:text-amber-400' : 'text-indigo-600 dark:text-indigo-400'">
                                    <svg v-if="isMasterBiller" class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                    <span>{{ partnerStatusLabel }}</span>
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="showMobileMenu = false" class="px-2.5 py-1 rounded-lg text-[11px] font-bold text-slate-500 hover:bg-white dark:hover:bg-slate-800 cursor-pointer">Tutup</button>
                    </div>

                    <!-- Section 1: Utama & Keuangan -->
                    <div class="space-y-1">
                        <p class="px-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Utama &amp; Keuangan</p>
                        <Link
                            href="/client-area/dashboard"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="isDashboardActive ? 'text-indigo-600 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                        >
                            <span class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                            </span>
                            <span>Dashboard</span>
                        </Link>
                        <Link
                            v-if="canPayBills"
                            href="/client-area/biller"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="isBillerActive ? 'text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                        >
                            <span class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            </span>
                            <span>Loket Bayar Tagihan</span>
                        </Link>
                        <Link
                            href="/client-area/billing?tab=invoices"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="isBillingActive && !$page.url.includes('tab=mutations') ? 'text-sky-600 dark:text-sky-300 bg-sky-50 dark:bg-sky-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                        >
                            <span class="w-7 h-7 rounded-lg bg-sky-50 dark:bg-sky-500/20 text-sky-600 dark:text-sky-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </span>
                            <span>Tagihan &amp; Kasbon</span>
                        </Link>
                        <Link
                            href="/client-area/billing?tab=mutations"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="$page.url.includes('tab=mutations') ? 'text-violet-600 dark:text-violet-300 bg-violet-50 dark:bg-violet-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                        >
                            <span class="w-7 h-7 rounded-lg bg-violet-50 dark:bg-violet-500/20 text-violet-600 dark:text-violet-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                            </span>
                            <span>Mutasi Saldo &amp; Royalti</span>
                        </Link>
                    </div>

                    <!-- Section 2: Hotspot Voucher -->
                    <div v-if="canSellVouchers" class="space-y-1">
                        <button
                            type="button"
                            @click="mobileVoucherOpen = !mobileVoucherOpen"
                            class="w-full flex items-center justify-between px-2 py-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 cursor-pointer"
                        >
                            <span>Layanan Voucher Hotspot</span>
                            <svg class="w-3.5 h-3.5 transition-transform" :class="mobileVoucherOpen ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <div v-show="mobileVoucherOpen" class="space-y-1">
                            <Link
                                href="/vouchers"
                                @click="closeAllMenus"
                                class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                                :class="$page.url === '/vouchers' || $page.url.startsWith('/vouchers?') ? 'text-indigo-600 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                            >
                                <span class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-500/20 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                </span>
                                <span>Semua Voucher</span>
                            </Link>
                            <Link
                                href="/vouchers/online"
                                @click="closeAllMenus"
                                class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                                :class="$page.url.startsWith('/vouchers/online') || $page.url.startsWith('/vouchers/offline') ? 'text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                            >
                                <span class="flex items-center gap-3">
                                    <span class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                    </span>
                                    <span>Monitoring Sesi</span>
                                </span>
                                <span class="text-[10px] font-bold px-2 py-0.5 bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 rounded-md">Live</span>
                            </Link>
                            <Link
                                href="/vouchers/expired"
                                @click="closeAllMenus"
                                class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                                :class="$page.url.startsWith('/vouchers/expired') ? 'text-rose-600 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                            >
                                <span class="w-7 h-7 rounded-lg bg-rose-50 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                                <span>Voucher Expired</span>
                            </Link>
                            <button
                                type="button"
                                @click="openLayoutTutorialModal"
                                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50/70 dark:bg-emerald-500/15 hover:bg-emerald-100/70 transition-colors cursor-pointer"
                            >
                                <span class="w-7 h-7 rounded-lg bg-emerald-100 dark:bg-emerald-500/25 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                </span>
                                <span>Video Tutorial Lengkap (MP4)</span>
                            </button>
                        </div>
                    </div>

                    <!-- Section 3: Program Affiliate -->
                    <div v-if="canAccessAffiliate" class="space-y-1">
                        <p class="px-2 text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Program Mitra Affiliate</p>
                        <Link
                            href="/affiliate/booking/create"
                            @click="closeAllMenus"
                            class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="$page.url.startsWith('/affiliate/booking') ? 'text-violet-600 dark:text-violet-300 bg-violet-50 dark:bg-violet-500/15 font-bold' : 'text-violet-700 dark:text-violet-300 bg-violet-50/50 dark:bg-violet-500/10 hover:bg-violet-100/70'"
                        >
                            <span class="flex items-center gap-3">
                                <span class="w-7 h-7 rounded-lg bg-violet-100 dark:bg-violet-500/25 text-violet-600 dark:text-violet-300 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                </span>
                                <span>Booking Pelanggan Baru</span>
                            </span>
                            <span class="text-[10px] font-extrabold px-2 py-0.5 bg-violet-100 dark:bg-violet-500/25 text-violet-700 dark:text-violet-300 rounded-md">+Komisi</span>
                        </Link>
                        <Link
                            href="/affiliate/dashboard?tab=downlines&register=1"
                            @click="closeAllMenus"
                            class="flex items-center justify-between px-3 py-2.5 rounded-xl text-sm font-semibold text-teal-700 dark:text-teal-300 bg-teal-50/60 dark:bg-teal-500/10 hover:bg-teal-100/70 transition-colors"
                        >
                            <span class="flex items-center gap-3">
                                <span class="w-7 h-7 rounded-lg bg-teal-100 dark:bg-teal-500/25 text-teal-600 dark:text-teal-300 flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </span>
                                <span>+ Daftarkan Downline Affiliate</span>
                            </span>
                            <span class="text-[10px] font-extrabold px-2 py-0.5 bg-teal-100 dark:bg-teal-500/25 text-teal-700 dark:text-teal-300 rounded-md">Aktif</span>
                        </Link>
                        <Link
                            href="/affiliate/dashboard"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-colors"
                            :class="$page.url.startsWith('/affiliate') && !$page.url.startsWith('/affiliate/booking') ? 'text-emerald-600 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 font-bold' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70'"
                        >
                            <span class="w-7 h-7 rounded-lg bg-emerald-50 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </span>
                            <span>Portal &amp; Komisi Affiliate</span>
                        </Link>
                    </div>

                    <!-- Section 4: Pengaturan Akun -->
                    <div class="space-y-1 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <button
                            v-if="!canSellVouchers"
                            type="button"
                            @click="openLayoutTutorialModal"
                            class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50/70 dark:bg-emerald-500/15 hover:bg-emerald-100/70 transition-colors cursor-pointer"
                        >
                            <span class="w-7 h-7 rounded-lg bg-emerald-100 dark:bg-emerald-500/25 text-emerald-600 dark:text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                            </span>
                            <span>Video Tutorial Lengkap (MP4)</span>
                        </button>
                        <Link
                            v-if="hasPersonalPackage"
                            href="/my/dashboard"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70"
                        >
                            <span class="w-7 h-7 rounded-lg bg-sky-50 dark:bg-sky-500/20 text-sky-600 dark:text-sky-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01M5.636 13.636a9 9 0 0112.728 0"/></svg>
                            </span>
                            <span>Layanan Internet Saya</span>
                        </Link>
                        <button
                            type="button"
                            @click="openChangePassword"
                            class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800/70 cursor-pointer"
                        >
                            <span class="w-7 h-7 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            </span>
                            <span>Ganti Password</span>
                        </button>
                        <Link
                            v-if="isAdmin"
                            href="/switch-portal/staff"
                            @click="closeAllMenus"
                            class="flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-indigo-600 dark:text-indigo-300 bg-indigo-50/70 dark:bg-indigo-500/15"
                        >
                            <span class="w-7 h-7 rounded-lg bg-indigo-100 dark:bg-indigo-500/25 text-indigo-600 dark:text-indigo-300 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                            </span>
                            <span>Kembali ke Panel Admin ISP</span>
                        </Link>
                        <Link
                            href="/logout"
                            method="post"
                            as="button"
                            class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-500/15 cursor-pointer"
                        >
                            <span class="w-7 h-7 rounded-lg bg-rose-50 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                            </span>
                            <span>Keluar (Logout)</span>
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Main Content Slot -->
        <main class="workspace-content max-w-7xl mx-auto pt-4 pb-24 md:py-6 px-3 sm:px-6 lg:px-8 flex-1 w-full print:pb-0 print:py-2">
            <!-- Global Flash Notification Banners -->
            <div v-if="activeFlashError" class="mb-4 rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 px-4 py-3 text-xs font-semibold text-rose-800 dark:text-rose-200 flex items-start justify-between gap-3 shadow-2xs print:hidden">
                <div class="flex items-start gap-2.5">
                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span class="leading-relaxed">{{ activeFlashError }}</span>
                </div>
                <button type="button" @click="dismissedFlash.error = true" class="text-rose-500 hover:text-rose-700 dark:hover:text-rose-300 font-bold cursor-pointer p-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div v-if="activeFlashSuccess" class="mb-4 rounded-2xl border border-emerald-200 dark:border-emerald-500/30 bg-emerald-50 dark:bg-emerald-500/10 px-4 py-3 text-xs font-semibold text-emerald-800 dark:text-emerald-200 flex items-start justify-between gap-3 shadow-2xs print:hidden">
                <div class="flex items-start gap-2.5">
                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="leading-relaxed">{{ activeFlashSuccess }}</span>
                </div>
                <button type="button" @click="dismissedFlash.success = true" class="text-emerald-500 hover:text-emerald-700 dark:hover:text-emerald-300 font-bold cursor-pointer p-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div v-if="activeFlashInfo" class="mb-4 rounded-2xl border border-sky-200 dark:border-sky-500/30 bg-sky-50 dark:bg-sky-500/10 px-4 py-3 text-xs font-semibold text-sky-800 dark:text-sky-200 flex items-start justify-between gap-3 shadow-2xs print:hidden">
                <div class="flex items-start gap-2.5">
                    <svg class="w-4 h-4 mt-0.5 shrink-0 text-sky-600 dark:text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span class="leading-relaxed">{{ activeFlashInfo }}</span>
                </div>
                <button type="button" @click="dismissedFlash.info = true" class="text-sky-500 hover:text-sky-700 dark:hover:text-sky-300 font-bold cursor-pointer p-0.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <slot />
        </main>

        <!-- Footer -->
        <footer class="mt-auto mb-16 md:mb-0 py-3.5 px-4 sm:px-6 lg:px-8 border-t border-slate-200/80 dark:border-slate-800/80 bg-white/70 dark:bg-slate-900/70 backdrop-blur-md text-xs text-slate-500 dark:text-slate-400 print:hidden transition-colors">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-2 text-center sm:text-left">
                <p class="font-medium">
                    Copyright {{ new Date().getFullYear() }} &copy; <span class="font-extrabold text-slate-800 dark:text-slate-100 tracking-tight">VIRUZS</span> - Smart Billing, Smarter Business.
                </p>
                <p class="text-[11px] text-slate-400 dark:text-slate-500">Portal Mitra &amp; Reseller</p>
            </div>
        </footer>

        <!-- Mobile Quick Bottom Dock (< md) -->
        <div class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-gray-900/95 backdrop-blur-xl border-t border-gray-200/80 dark:border-gray-800 px-2 pt-1.5 pb-safe-bottom shadow-[0_-6px_24px_rgba(15,23,42,0.06)] print:hidden">
            <div class="flex items-center justify-around gap-1">
                <Link
                    href="/client-area/dashboard"
                    @click="closeAllMenus"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="isDashboardActive ? 'text-blue-600 dark:text-blue-400 bg-blue-50/70 dark:bg-blue-950/50' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    <span class="text-[10px] font-bold">Home</span>
                </Link>

                <Link
                    v-if="canPayBills"
                    href="/client-area/biller"
                    @click="closeAllMenus"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="isBillerActive ? 'text-emerald-600 dark:text-emerald-400 bg-emerald-50/70 dark:bg-emerald-950/50' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                    <span class="text-[10px] font-bold">Loket</span>
                </Link>

                <Link
                    v-if="canSellVouchers"
                    href="/vouchers"
                    @click="closeAllMenus"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="isVoucherActive ? 'text-indigo-600 dark:text-indigo-400 bg-indigo-50/70 dark:bg-indigo-950/50' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                    <span class="text-[10px] font-bold">Voucher</span>
                </Link>

                <Link
                    v-if="canAccessAffiliate"
                    href="/affiliate/booking/create"
                    @click="closeAllMenus"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="isAffiliateActive ? 'text-violet-600 dark:text-violet-400 bg-violet-50/80 dark:bg-violet-950/50' : 'text-violet-600/80 dark:text-violet-400/80'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                    <span class="text-[10px] font-bold">Booking</span>
                </Link>

                <button
                    type="button"
                    @click="toggleMobileMenu"
                    class="flex flex-col items-center justify-center gap-0.5 py-1 px-2.5 rounded-xl min-w-[56px] transition-colors cursor-pointer"
                    :class="showMobileMenu || isBillingActive ? 'text-blue-600 dark:text-blue-400 bg-blue-50/70 dark:bg-blue-950/50' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <span class="text-[10px] font-bold">Menu</span>
                </button>
            </div>
        </div>

        <ChangePasswordModal :show="showChangePassword" @close="showChangePassword = false" />

        <!-- Global Video Tutorial Lengkap Modal (Accessible from any Reseller/Biller page) -->
        <Teleport to="body">
            <div v-if="showLayoutTutorialModal" class="fixed inset-0 z-[120] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="closeLayoutTutorialModal"></div>
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10">
                    <div class="px-5 sm:px-6 py-4 bg-gradient-to-r from-indigo-950 via-slate-900 to-emerald-950 text-white flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm sm:text-base font-extrabold tracking-tight text-white truncate">
                                    Video Tutorial Lengkap Akun Reseller &amp; Biller
                                </h3>
                                <p class="text-[11px] sm:text-xs text-slate-300 truncate">
                                    Panduan 10 Bab Lengkap Menu, Fitur, Fungsi &amp; Tim Affiliate (Suara &amp; Teks • 05:09)
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeLayoutTutorialModal"
                            class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                            aria-label="Tutup modal tutorial"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="p-4 sm:p-5 overflow-y-auto space-y-4 bg-slate-50 dark:bg-slate-950">
                        <div class="rounded-2xl overflow-hidden bg-black shadow-lg border border-slate-200 dark:border-slate-800 aspect-video">
                            <video
                                ref="layoutTutorialVideoRef"
                                src="/tutorials/tutorial-generate-voucher-reseller-vizbill.mp4?v=5"
                                controls
                                playsinline
                                preload="metadata"
                                class="w-full h-full object-contain bg-black"
                            >
                                Browser Anda tidak mendukung pemutar video HTML5. Silakan klik tombol Download Video di bawah.
                            </video>
                        </div>

                        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-3.5">
                            <div class="flex items-center justify-between gap-2 mb-2.5">
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Lompat Cepat ke Bagian Tutorial
                                </span>
                                <span class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400">
                                    Klik untuk langsung memutar
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="ch in layoutTutorialChapters"
                                    :key="ch.time"
                                    type="button"
                                    @click="seekLayoutTutorial(ch.time)"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 dark:bg-slate-800 dark:hover:bg-indigo-950 dark:text-slate-200 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 transition-colors cursor-pointer"
                                >
                                    <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-900/70 text-indigo-700 dark:text-indigo-300">{{ ch.stamp }}</span>
                                    <span>{{ ch.label }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="px-5 sm:px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 shrink-0">
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Video format <strong>MP4 HD (suara narasi Indonesia + teks)</strong> — bisa disimpan di HP atau dibagikan via WhatsApp.
                        </p>
                        <div class="flex items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                @click="closeLayoutTutorialModal"
                                class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl text-xs font-bold border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Tutup
                            </button>
                            <a
                                href="/client-area/tutorial-voucher/download"
                                download="Tutorial-Lengkap-Reseller-Biller-VizBill.mp4"
                                class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white shadow-sm shadow-emerald-500/25 transition-all cursor-pointer"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                <span>Download Video (MP4)</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import ChangePasswordModal from '@/Components/ChangePasswordModal.vue';
import { initTheme } from '@/Composables/useTheme';

const page = usePage();

const dismissedFlash = ref({ success: false, error: false, info: false });
watch(
    () => [page.props.flash?.success, page.props.flash?.error, page.props.flash?.info],
    () => {
        dismissedFlash.value = { success: false, error: false, info: false };
    }
);
const activeFlashError = computed(() => (!dismissedFlash.value.error ? page.props.flash?.error : null));
const activeFlashSuccess = computed(() => (!dismissedFlash.value.success ? page.props.flash?.success : null));
const activeFlashInfo = computed(() => (!dismissedFlash.value.info ? page.props.flash?.info : null));

const isAdmin = computed(() => {
    const role = String(page.props.auth?.user?.role || '').toLowerCase();
    const hasRole = page.props.auth?.user?.roles?.some(r => {
        const name = typeof r === 'string' ? r : (r?.name || '');
        return ['admin', 'superadmin', 'super admin', 'super-admin'].includes(String(name).toLowerCase());
    });
    return ['admin', 'superadmin', 'super admin', 'super-admin'].includes(role) || Boolean(hasRole);
});

const canSellVouchers = computed(() => {
    if (page.props.can_sell_vouchers !== undefined) return Boolean(page.props.can_sell_vouchers);
    return Boolean(page.props.auth?.user?.reseller_features?.can_sell_vouchers ?? false);
});

const canPayBills = computed(() => {
    if (page.props.can_pay_bills !== undefined) return Boolean(page.props.can_pay_bills);
    return Boolean(page.props.auth?.user?.reseller_features?.can_pay_bills ?? false);
});

const canAccessAffiliate = computed(() => {
    const company = page.props.current_company;
    if (company && !company.is_holding && Array.isArray(company.allowed_modules) && !company.allowed_modules.includes('affiliates')) {
        return false;
    }
    if (isAdmin.value) return true;
    const role = String(page.props.auth?.user?.role || '').toLowerCase();
    const roles = (page.props.auth?.user?.roles || []).map((r) => String(typeof r === 'string' ? r : (r?.name || '')).toLowerCase());
    const rf = page.props.auth?.user?.reseller_features;

    if (rf) {
        return rf.is_active === undefined ? true : Boolean(rf.is_active);
    }

    return ['affiliate', 'sales', 'reseller', 'biller'].includes(role)
        || roles.some((r) => ['affiliate', 'sales', 'reseller', 'biller'].includes(r));
});

const isMasterBiller = computed(() => {
    if (page.props.is_master !== undefined) return Boolean(page.props.is_master);
    return String(page.props.auth?.user?.reseller_features?.tier || '').toLowerCase() === 'master';
});

const partnerStatusLabel = computed(() => {
    if (page.props.partner_label) return String(page.props.partner_label);
    if (page.props.auth?.user?.reseller_features?.partner_label) {
        return String(page.props.auth.user.reseller_features.partner_label);
    }
    if (isMasterBiller.value) return 'Master Biller';
    if (canPayBills.value && canSellVouchers.value) return 'Biller + Reseller';
    if (canPayBills.value) return 'Loket Biller';
    return 'Reseller Voucher';
});

const hasPersonalPackage = computed(() => {
    return Boolean(page.props.auth?.user?.customer?.has_package);
});

const openMenu = ref(null);
const showMobileMenu = ref(false);
const mobileVoucherOpen = ref(true);
const showChangePassword = ref(false);
const showLayoutTutorialModal = ref(false);
const layoutTutorialVideoRef = ref(null);
const layoutTutorialChapters = [
    { stamp: '00:18', time: 18.28, label: '1. Login & Navigasi' },
    { stamp: '00:45', time: 45.35, label: '2. Saldo & Konter' },
    { stamp: '01:15', time: 75.51, label: '3. Keuangan & Kasbon' },
    { stamp: '01:39', time: 99.42, label: '4. Loket Bayar & Fee' },
    { stamp: '02:04', time: 124.09, label: '5. Master Biller' },
    { stamp: '02:28', time: 148.68, label: '6. Generate Voucher' },
    { stamp: '02:57', time: 177.78, label: '7. Cetak, WA & Kick' },
    { stamp: '03:22', time: 202.66, label: '8. Katalog & Live' },
    { stamp: '03:49', time: 229.13, label: '9. Affiliate & Tim Multi-Tier' },
    { stamp: '04:43', time: 283.07, label: '10. 4 Sumber Cuan' },
];

const voucherDropdownRef = ref(null);
const financeDropdownRef = ref(null);
const affiliateDropdownRef = ref(null);
const userDropdownRef = ref(null);

const isDashboardActive = computed(() => (page.url || '').startsWith('/client-area/dashboard'));
const isBillerActive = computed(() => (page.url || '').startsWith('/client-area/biller'));
const isBillingActive = computed(() => (page.url || '').startsWith('/client-area/billing'));
const isVoucherActive = computed(() => (page.url || '').startsWith('/vouchers'));
const isAffiliateActive = computed(() => (page.url || '').startsWith('/affiliate'));

const closeAllMenus = () => {
    openMenu.value = null;
    showMobileMenu.value = false;
};

const toggleMenu = (name) => {
    openMenu.value = openMenu.value === name ? null : name;
};

const toggleMobileMenu = () => {
    openMenu.value = null;
    showMobileMenu.value = !showMobileMenu.value;
};

const openLayoutTutorialModal = () => {
    closeAllMenus();
    showLayoutTutorialModal.value = true;
};

const closeLayoutTutorialModal = () => {
    if (layoutTutorialVideoRef.value) {
        layoutTutorialVideoRef.value.pause();
    }
    showLayoutTutorialModal.value = false;
};

const seekLayoutTutorial = (seconds) => {
    const vid = layoutTutorialVideoRef.value;
    if (!vid) return;
    vid.currentTime = seconds;
    vid.play().catch(() => {});
};

const openChangePassword = () => {
    closeAllMenus();
    showChangePassword.value = true;
};

const handleClickOutside = (event) => {
    const refs = [voucherDropdownRef.value, financeDropdownRef.value, affiliateDropdownRef.value, userDropdownRef.value];
    const clickedInside = refs.some(el => el && el.contains(event.target));
    if (!clickedInside) {
        openMenu.value = null;
    }
};

const handleEscapeKey = (event) => {
    if (event.key === 'Escape') {
        openMenu.value = null;
        showMobileMenu.value = false;
    }
};

watch(() => page.url, () => {
    closeAllMenus();
});

onMounted(() => {
    if (typeof window !== 'undefined') {
        initTheme();
        document.addEventListener('click', handleClickOutside);
        document.addEventListener('keydown', handleEscapeKey);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        document.removeEventListener('click', handleClickOutside);
        document.removeEventListener('keydown', handleEscapeKey);
    }
});
</script>
