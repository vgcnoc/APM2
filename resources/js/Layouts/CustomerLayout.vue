<template>
    <div class="apm-shell workspace-ui workspace-customer min-h-screen text-slate-900 dark:text-slate-100 flex flex-col font-sans transition-colors">
        <!-- Top Navbar -->
        <nav class="apm-topbar bg-white/95 dark:bg-slate-900/95 backdrop-blur-md shadow-xs border-b border-slate-200 dark:border-slate-800 sticky top-0 z-50 transition-colors print:hidden">
            <div class="max-w-7xl mx-auto px-3 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-2 sm:gap-3 lg:gap-4 h-16">
                    <div class="flex items-center gap-2 md:gap-4 min-w-0 flex-1">
                        <!-- Mobile & Small-Tablet menu button -->
                        <div class="flex items-center md:hidden shrink-0">
                            <button @click="showMobileMenu = !showMobileMenu" type="button" class="inline-flex items-center justify-center p-2 rounded-xl text-slate-500 hover:text-slate-700 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-800 focus:outline-hidden">
                                <span class="sr-only">Buka menu</span>
                                <svg v-if="!showMobileMenu" class="block h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                </svg>
                                <svg v-else class="block h-6 w-6" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <!-- Logo Perusahaan dengan Badge Area Pelanggan -->
                        <Link href="/my/dashboard" class="shrink-0 flex items-center gap-2.5 group">
                            <AppLogo context="navbar" :prefer-company-logo="true" />
                            <div class="hidden xl:flex items-center pl-2.5 border-l border-slate-200 dark:border-slate-700 shrink-0">
                                <span class="whitespace-nowrap shrink-0 text-[11px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60 px-2.5 py-1 rounded-full border border-indigo-200/80 dark:border-indigo-800/60 leading-none inline-flex items-center gap-1.5 shadow-2xs">
                                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse shrink-0"></span>
                                    <span>Area Pelanggan</span>
                                </span>
                            </div>
                        </Link>
                        
                        <!-- Desktop & Landscape Tablet Navigation (Anti-Overlap Scroll Container) -->
                        <div class="hidden md:flex items-center gap-1 lg:gap-1.5 min-w-0 flex-1 overflow-x-auto py-1" style="scrollbar-width: none;">
                            <Link href="/my/dashboard" :class="[route().current('customer-area.dashboard') ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white font-medium', 'px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 transition-colors flex items-center gap-1.5']">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                <span>Beranda</span>
                            </Link>
                            <Link href="/my/billing" :class="[route().current('customer-area.billing') ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-bold' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white font-medium', 'px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 transition-colors flex items-center gap-1.5']">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span>Tagihan</span>
                            </Link>
                            <Link
                                v-if="canAffiliateBook"
                                href="/affiliate/booking/create"
                                class="px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white font-medium transition-colors flex items-center gap-1.5"
                            >
                                <svg class="w-4 h-4 shrink-0 text-violet-500 dark:text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                <span>Booking<span class="hidden lg:inline"> Affiliate</span></span>
                            </Link>
                            <Link
                                v-if="canAffiliateBook"
                                href="/affiliate/dashboard"
                                class="px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white font-medium transition-colors flex items-center gap-1.5"
                            >
                                <svg class="w-4 h-4 shrink-0 text-emerald-500 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span>Komisi<span class="hidden xl:inline"> Affiliate</span></span>
                            </Link>
                            <a href="#kontak-support" class="px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 hover:text-slate-900 dark:hover:text-white font-medium transition-colors">Support</a>
                            <button
                                type="button"
                                @click="openTermsModal"
                                class="px-2.5 lg:px-3 py-2 rounded-xl text-xs whitespace-nowrap shrink-0 text-slate-600 dark:text-slate-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 hover:text-indigo-700 dark:hover:text-indigo-300 font-medium transition-colors flex items-center gap-1.5 cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5 shrink-0 text-indigo-500 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span>S&amp;K</span>
                            </button>
                        </div>
                    </div>

                    <!-- Right Controls -->
                    <div class="flex items-center gap-1.5 sm:gap-2 shrink-0">
                        <ThemeToggle />
                        <!-- Pintasan ke Portal Reseller bagi akun hybrid Pelanggan + Reseller -->
                        <Link
                            v-if="isReseller"
                            href="/client-area/dashboard"
                            class="hidden 2xl:inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60 rounded-xl text-xs font-semibold whitespace-nowrap shrink-0 transition-colors"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            <span>Portal Reseller</span>
                        </Link>
                        <!-- Admin Return Button (jika yang login adalah staf/admin) -->
                        <Link
                            v-if="isStaff"
                            href="/switch-portal/staff"
                            class="hidden 2xl:inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-semibold whitespace-nowrap shrink-0 transition-colors"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                            <span>Panel Admin</span>
                        </Link>

                        <!-- User Profile Dropdown -->
                        <div ref="userMenuRef" class="relative">
                            <button
                                type="button"
                                @click="showUserMenu = !showUserMenu"
                                :aria-expanded="showUserMenu"
                                class="flex items-center gap-2.5 focus:outline-hidden hover:bg-slate-100 dark:hover:bg-slate-800 p-1.5 rounded-xl transition-colors cursor-pointer"
                            >
                                <img
                                    class="h-8 w-8 rounded-full object-cover ring-2 ring-indigo-50 dark:ring-indigo-900/50 shadow-xs"
                                    :src="'https://ui-avatars.com/api/?name='+encodeURIComponent(userName)+'&color=4F46E5&background=EEF2FF'"
                                    :alt="userName"
                                />
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 hidden lg:block max-w-[120px] truncate">
                                    {{ userName }}
                                </span>
                                <svg class="w-4 h-4 text-slate-400 transition-transform" :class="showUserMenu ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </button>

                            <!-- Dropdown Menu -->
                            <div
                                v-if="showUserMenu"
                                class="absolute right-0 mt-2 w-56 bg-white dark:bg-slate-900 rounded-2xl shadow-xl py-1.5 border border-slate-100 dark:border-slate-800 z-50 animate-in fade-in zoom-in-95 duration-100"
                            >
                                <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800">
                                    <p class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate">{{ userName }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">{{ userEmail }}</p>
                                </div>
                                <button
                                    type="button"
                                    @click="openChangePassword"
                                    class="flex items-center gap-2 w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    Ganti Password
                                </button>
                                <button
                                    type="button"
                                    @click="openTermsModal"
                                    class="flex items-center gap-2 w-full text-left px-4 py-2 text-xs font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer"
                                >
                                    <svg class="w-4 h-4 text-indigo-500 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    Syarat &amp; Ketentuan
                                </button>
                                <Link
                                    v-if="canAffiliateBook"
                                    href="/affiliate/booking/create"
                                    @click="showUserMenu = false"
                                    class="block w-full text-left px-4 py-2 text-xs font-semibold text-violet-700 dark:text-violet-300 hover:bg-violet-50 dark:hover:bg-violet-950/50 transition-colors"
                                >
                                    + Booking Pelanggan Baru
                                </Link>
                                <Link
                                    v-if="canAffiliateBook"
                                    href="/affiliate/dashboard?tab=downlines&register=1"
                                    @click="showUserMenu = false"
                                    class="block w-full text-left px-4 py-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/50 transition-colors"
                                >
                                    + Daftar Downline Affiliate
                                </Link>
                                <Link
                                    v-if="canAffiliateBook"
                                    href="/affiliate/dashboard"
                                    @click="showUserMenu = false"
                                    class="block w-full text-left px-4 py-2 text-xs font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors"
                                >
                                    Dompet &amp; Komisi Affiliate
                                </Link>
                                <Link
                                    v-if="isReseller"
                                    href="/client-area/dashboard"
                                    @click="showUserMenu = false"
                                    class="block w-full text-left px-4 py-2 text-xs font-semibold text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/50 transition-colors"
                                >
                                    Buka Portal Reseller
                                </Link>
                                <Link
                                    v-if="isStaff"
                                    href="/switch-portal/staff"
                                    @click="showUserMenu = false"
                                    class="block w-full text-left px-4 py-2 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors"
                                >
                                    Kembali ke Panel Admin
                                </Link>
                                <Link
                                    href="/logout"
                                    method="post"
                                    as="button"
                                    class="block w-full text-left px-4 py-2.5 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40 transition-colors cursor-pointer"
                                >
                                    Keluar / Logout
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Mobile & Portrait-Tablet menu (< md) -->
            <div v-if="showMobileMenu" class="md:hidden border-t border-slate-100 dark:border-slate-800 bg-white dark:bg-slate-900 px-4 pt-2 pb-4 space-y-1 max-h-[75vh] overflow-y-auto shadow-xl">
                <Link href="/my/dashboard" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold" :class="route().current('customer-area.dashboard') ? 'text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800'">Beranda</Link>
                <Link href="/my/billing" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold" :class="route().current('customer-area.billing') ? 'text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950/60' : 'text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800'">Tagihan Saya</Link>
                <Link v-if="canAffiliateBook" href="/affiliate/booking/create" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-violet-700 dark:text-violet-300 hover:bg-violet-50 dark:hover:bg-violet-950/40">+ Booking Pelanggan Baru</Link>
                <Link v-if="canAffiliateBook" href="/affiliate/dashboard?tab=downlines&register=1" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40">+ Daftar Downline Affiliate</Link>
                <Link v-if="canAffiliateBook" href="/affiliate/dashboard" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40">Dompet &amp; Komisi Affiliate</Link>
                <a href="#kontak-support" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-800">Kontak Support</a>
                <button type="button" @click="openTermsModal" class="block w-full text-left px-3.5 py-2.5 rounded-xl text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 cursor-pointer">Syarat &amp; Ketentuan Berlangganan</button>
                <Link v-if="isReseller" href="/client-area/dashboard" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-emerald-700 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40">Portal Reseller</Link>
                <button type="button" @click="openChangePassword" class="block w-full text-left px-3.5 py-2.5 rounded-xl text-sm font-semibold text-indigo-700 dark:text-indigo-300 hover:bg-indigo-50 dark:hover:bg-indigo-950/40 cursor-pointer">Ganti Password</button>
                <Link v-if="isStaff" href="/switch-portal/staff" @click="showMobileMenu = false" class="block px-3.5 py-2.5 rounded-xl text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800">Panel Admin</Link>
            </div>
        </nav>

        <!-- Flash Alerts (tanpa mutasi langsung props Inertia) -->
        <div v-if="activeFlashSuccess || activeFlashError || activeFlashInfo" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 mt-4 w-full space-y-2 print:hidden">
            <div v-if="activeFlashSuccess" class="p-4 bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200 rounded-2xl text-xs font-semibold flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    <span>{{ activeFlashSuccess }}</span>
                </div>
                <button type="button" @click="dismissedFlash.success = activeFlashSuccess" class="text-emerald-500 hover:text-emerald-800 dark:hover:text-emerald-200 text-base leading-none px-1 cursor-pointer">&times;</button>
            </div>
            <div v-if="activeFlashError" class="p-4 bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800/70 text-rose-800 dark:text-rose-200 rounded-2xl text-xs font-semibold flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span>{{ activeFlashError }}</span>
                </div>
                <button type="button" @click="dismissedFlash.error = activeFlashError" class="text-rose-500 hover:text-rose-800 dark:hover:text-rose-200 text-base leading-none px-1 cursor-pointer">&times;</button>
            </div>
            <div v-if="activeFlashInfo" class="p-4 bg-sky-50 dark:bg-sky-950/50 border border-sky-200 dark:border-sky-800/70 text-sky-800 dark:text-sky-200 rounded-2xl text-xs font-semibold flex items-center justify-between shadow-xs">
                <div class="flex items-center gap-2">
                    <svg class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ activeFlashInfo }}</span>
                </div>
                <button type="button" @click="dismissedFlash.info = activeFlashInfo" class="text-sky-500 hover:text-sky-800 dark:hover:text-sky-200 text-base leading-none px-1 cursor-pointer">&times;</button>
            </div>
        </div>

        <!-- Main Content Slot -->
        <main class="workspace-content max-w-7xl mx-auto pt-4 pb-24 md:py-6 px-3 sm:px-6 lg:px-8 flex-1 w-full print:pb-0 print:py-2">
            <slot />
            <CustomerPortalTermsWidget ref="termsWidgetRef" :company-name="companyName" />
            <section id="kontak-support" aria-labelledby="kontak-support-title" class="mt-6 scroll-mt-24 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 sm:p-6 print:hidden">
                <div class="mb-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h2 id="kontak-support-title" class="text-base font-bold text-slate-900 dark:text-slate-100">Kontak Support {{ companyName }}</h2>
                        <p class="mt-1 text-xs text-slate-600 dark:text-slate-400">Hubungi kami jika membutuhkan bantuan terkait layanan internet atau tagihan Anda.</p>
                    </div>
                    <a
                        v-if="supportWhatsappHref"
                        :href="supportWhatsappHref"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center justify-center gap-2 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-xs transition-colors shrink-0"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                        Chat WhatsApp CS
                    </a>
                </div>
                <dl class="grid gap-4 sm:grid-cols-3">
                    <div class="min-w-0 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/80">
                        <dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Email</dt>
                        <dd class="mt-1.5 break-words text-sm font-medium text-slate-900 dark:text-slate-100">
                            <a v-if="supportEmail" :href="`mailto:${supportEmail}`" class="text-indigo-700 hover:underline dark:text-indigo-300">{{ supportEmail }}</a>
                            <span v-else>Belum tersedia</span>
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/80">
                        <dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Nomor Telepon / WhatsApp</dt>
                        <dd class="mt-1.5 break-words text-sm font-medium text-slate-900 dark:text-slate-100">
                            <a v-if="supportPhone && supportPhoneHref" :href="supportPhoneHref" class="text-indigo-700 hover:underline dark:text-indigo-300">{{ supportPhone }}</a>
                            <span v-else>{{ supportPhone || 'Belum tersedia' }}</span>
                        </dd>
                    </div>
                    <div class="min-w-0 rounded-xl bg-slate-50 p-4 dark:bg-slate-800/80">
                        <dt class="text-xs font-semibold text-slate-500 dark:text-slate-400">Alamat Usaha</dt>
                        <dd class="mt-1.5 whitespace-pre-line break-words text-sm font-medium text-slate-900 dark:text-slate-100">{{ supportAddress || 'Belum tersedia' }}</dd>
                    </div>
                </dl>
            </section>
        </main>

        <!-- Footer -->
        <footer class="mt-auto mb-16 md:mb-0 py-3.5 px-4 sm:px-6 lg:px-8 border-t border-slate-200/80 dark:border-slate-800/80 bg-white/70 dark:bg-slate-900/70 backdrop-blur-md text-xs text-slate-500 dark:text-slate-400 print:hidden transition-colors">
            <div class="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between text-xs text-slate-500 dark:text-slate-400 gap-2">
                <p class="font-medium">
                    Copyright {{ new Date().getFullYear() }} &copy; <span class="font-extrabold text-slate-800 dark:text-slate-100 tracking-tight">{{ companyName }}</span> - Smart Billing, Smarter Business.
                </p>
                <div class="flex items-center gap-4 text-xs">
                    <Link href="/my/dashboard" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">Beranda</Link>
                    <Link href="/my/billing" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">Tagihan</Link>
                    <button type="button" @click="openTermsModal" class="hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer">Syarat &amp; Ketentuan</button>
                </div>
            </div>
        </footer>

        <!-- Mobile & Portrait-Tablet Bottom Quick Dock (< md) -->
        <div class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 dark:bg-slate-900/95 backdrop-blur-xl border-t border-slate-200/80 dark:border-slate-800 px-2 pt-1.5 pb-safe-bottom shadow-[0_-6px_24px_rgba(15,23,42,0.06)] print:hidden">
            <div class="flex items-center justify-around gap-1">
                <Link
                    href="/my/dashboard"
                    @click="showMobileMenu = false"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="route().current('customer-area.dashboard') ? 'text-indigo-600 dark:text-indigo-400 bg-indigo-50/80 dark:bg-indigo-950/60' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                    <span class="text-[10px] font-bold">Beranda</span>
                </Link>
                <Link
                    href="/my/billing"
                    @click="showMobileMenu = false"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 px-2.5 rounded-xl min-w-[56px] transition-colors"
                    :class="route().current('customer-area.billing') ? 'text-indigo-600 dark:text-indigo-400 bg-indigo-50/80 dark:bg-indigo-950/60' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span class="text-[10px] font-bold">Tagihan</span>
                </Link>
                <Link
                    v-if="canAffiliateBook"
                    href="/affiliate/booking/create"
                    @click="showMobileMenu = false"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 px-2.5 rounded-xl min-w-[56px] text-violet-600 dark:text-violet-400 transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                    <span class="text-[10px] font-bold">Booking</span>
                </Link>
                <a
                    href="#kontak-support"
                    @click="showMobileMenu = false"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 px-2.5 rounded-xl min-w-[56px] text-slate-500 dark:text-slate-400 transition-colors"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    <span class="text-[10px] font-bold">Support</span>
                </a>
                <button
                    type="button"
                    @click="showMobileMenu = !showMobileMenu"
                    class="flex flex-col items-center justify-center gap-0.5 py-1.5 px-2.5 rounded-xl min-w-[56px] transition-colors cursor-pointer"
                    :class="showMobileMenu ? 'text-indigo-600 dark:text-indigo-400 bg-indigo-50/80 dark:bg-indigo-950/60' : 'text-slate-500 dark:text-slate-400'"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    <span class="text-[10px] font-bold">Menu</span>
                </button>
            </div>
        </div>

        <ChangePasswordModal :show="showChangePassword" @close="showChangePassword = false" />
    </div>
</template>

<script setup>
import { ref, computed, reactive, onMounted, onBeforeUnmount } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import ThemeToggle from '@/Components/ThemeToggle.vue';
import ChangePasswordModal from '@/Components/ChangePasswordModal.vue';
import CustomerPortalTermsWidget from '@/Components/CustomerArea/CustomerPortalTermsWidget.vue';
import { useTheme } from '@/Composables/useTheme';

const page = usePage();
const { initTheme } = useTheme();

const companyName = computed(() => page.props.current_company?.brand_name || page.props.current_company?.name || page.props.company_name || page.props.app_name || 'VIRUZS');
const supportEmail = computed(() => page.props.current_company?.email || page.props.company_email || '');
const supportPhone = computed(() => page.props.current_company?.phone || page.props.company_phone || '');
const supportAddress = computed(() => page.props.current_company?.address || page.props.company_address || '');

const supportPhoneHref = computed(() => {
    const digits = (supportPhone.value || '').replace(/[^\d+]/g, '');
    return /^\+?\d+$/.test(digits) ? `tel:${digits}` : '';
});

const supportWhatsappHref = computed(() => {
    let digits = (supportPhone.value || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) {
        digits = '62' + digits.slice(1);
    }
    const text = `Halo Customer Service ${companyName.value}, saya pelanggan ${userName.value} membutuhkan bantuan terkait layanan internet saya.`;
    return `https://wa.me/${digits}?text=${encodeURIComponent(text)}`;
});

const dismissedFlash = reactive({ success: null, error: null, info: null });
const activeFlashSuccess = computed(() => {
    const msg = page.props.flash?.success || null;
    return msg && dismissedFlash.success !== msg ? msg : null;
});
const activeFlashError = computed(() => {
    const msg = page.props.flash?.error || null;
    return msg && dismissedFlash.error !== msg ? msg : null;
});
const activeFlashInfo = computed(() => {
    const msg = page.props.flash?.info || null;
    return msg && dismissedFlash.info !== msg ? msg : null;
});

const userMenuRef = ref(null);
const termsWidgetRef = ref(null);
const showUserMenu = ref(false);
const showMobileMenu = ref(false);
const showChangePassword = ref(false);

const openTermsModal = () => {
    showUserMenu.value = false;
    showMobileMenu.value = false;
    termsWidgetRef.value?.openModal();
};

const openChangePassword = () => {
    showUserMenu.value = false;
    showMobileMenu.value = false;
    showChangePassword.value = true;
};

const handleOutsideClick = (event) => {
    if (userMenuRef.value && !userMenuRef.value.contains(event.target)) {
        showUserMenu.value = false;
    }
};

const handleKeydown = (event) => {
    if (event.key === 'Escape') {
        showUserMenu.value = false;
        showMobileMenu.value = false;
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        initTheme();
        document.addEventListener('click', handleOutsideClick);
        document.addEventListener('keydown', handleKeydown);
    }
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        document.removeEventListener('click', handleOutsideClick);
        document.removeEventListener('keydown', handleKeydown);
    }
});

const userName = computed(() => page.props.auth?.user?.name || 'Pelanggan');
const userEmail = computed(() => page.props.auth?.user?.email || '-');
const userRole = computed(() => page.props.auth?.user?.role || '');

const isStaff = computed(() => {
    const role = (userRole.value || '').toLowerCase().trim();
    const roles = (page.props.auth?.user?.roles || []).map((r) => String(r).toLowerCase().trim());
    const staffRoles = ['admin', 'super admin', 'superadmin', 'super-admin', 'dispatcher', 'auditor', 'management'];
    return staffRoles.includes(role) || roles.some((r) => staffRoles.includes(r));
});

const isReseller = computed(() => {
    const role = (userRole.value || '').toLowerCase().trim();
    const roles = (page.props.auth?.user?.roles || []).map((r) => String(r).toLowerCase().trim());
    return Boolean(
        page.props.isReseller
        || page.props.auth?.user?.reseller_features?.is_active
        || page.props.auth?.user?.customer?.is_reseller
        || ['reseller', 'biller'].includes(role)
        || roles.some((r) => ['reseller', 'biller'].includes(r))
    );
});

const canAffiliateBook = computed(() => {
    if (isStaff.value) return false;
    const company = page.props.current_company;
    if (company && !company.is_holding) {
        if (Array.isArray(company.allowed_modules) && !company.allowed_modules.includes('affiliates')) {
            return false;
        }
        if (company.features && company.features.affiliate_customer_booking_enabled === false) {
            return false;
        }
    }
    return Boolean(page.props.auth?.user?.is_affiliate)
        && (Boolean(page.props.auth?.user?.customer) || Boolean(page.props.affiliateSummary));
});
</script>
