<template>
    <AppLayout title="Dashboard" subtitle="Ringkasan statistik jaringan, voucher & pelanggan ISP">
        <!-- ═══ ROW 0: MODERN NOC EXECUTIVE COMMAND STRIP ═══ -->
        <div class="relative rounded-2xl overflow-hidden bg-slate-950 bg-gradient-to-r from-slate-900 via-[#170f38] to-indigo-950 text-white border border-violet-500/20 shadow-md p-4 sm:p-5 mb-5">
            <div class="pointer-events-none absolute inset-0 opacity-20" style="background-image: radial-gradient(circle at 12% 20%, rgba(16, 185, 129, 0.35), transparent 36%), radial-gradient(circle at 88% 15%, rgba(139, 92, 246, 0.45), transparent 40%), linear-gradient(to right, rgba(255,255,255,0.04) 1px, transparent 1px), linear-gradient(to bottom, rgba(255,255,255,0.04) 1px, transparent 1px); background-size: 100% 100%, 100% 100%, 28px 28px, 28px 28px;"></div>
            <div class="relative flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-[0.14em] bg-emerald-500/15 text-emerald-300 border border-emerald-400/30">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-ping"></span>
                            NOC COMMAND CENTER
                        </span>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-violet-500/20 text-violet-200 border border-violet-400/30">
                            {{ currentAreaName }}
                        </span>
                        <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-md text-[10.5px] font-mono font-semibold bg-white/10 text-slate-200 border border-white/10">
                            {{ currentPeriodLabel }}
                        </span>
                    </div>
                    <h1 class="text-base sm:text-lg font-black text-white tracking-tight mt-1.5">
                        Dashboard Operasional &amp; Telemetri ISP
                    </h1>
                </div>

                <!-- Live NOC Telemetry Mini Chips & Shortcuts -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <div v-if="isDashModuleActive('customers')" class="px-3 py-1.5 rounded-xl bg-white/[0.07] border border-white/10 backdrop-blur-xs">
                        <p class="text-[9.5px] uppercase tracking-wider font-bold text-slate-300">Pelanggan Aktif</p>
                        <p class="text-sm font-mono font-black text-emerald-300 tabular-nums">
                            {{ customerStats?.total_active || 0 }} <span class="text-[11px] font-normal text-slate-400">/ {{ customerStats?.total_all || 0 }}</span>
                        </p>
                    </div>
                    <div v-if="realtimeStats?.real_online !== undefined" class="px-3 py-1.5 rounded-xl bg-white/[0.07] border border-white/10 backdrop-blur-xs">
                        <p class="text-[9.5px] uppercase tracking-wider font-bold text-slate-300">Live Online</p>
                        <p class="text-sm font-mono font-black text-cyan-300 tabular-nums">{{ realtimeStats?.real_online || 0 }}</p>
                    </div>
                    <div v-if="isDashModuleActive('tickets') && isDashFeatureActive('dashboard_tickets_enabled')" class="px-3 py-1.5 rounded-xl bg-white/[0.07] border border-white/10 backdrop-blur-xs">
                        <p class="text-[9.5px] uppercase tracking-wider font-bold text-slate-300">Tiket Aktif</p>
                        <p class="text-sm font-mono font-black text-amber-300 tabular-nums">{{ (ticketStats?.open || 0) + (ticketStats?.in_progress || 0) }}</p>
                    </div>
                    <div v-if="isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')" class="px-3 py-1.5 rounded-xl bg-white/[0.07] border border-white/10 backdrop-blur-xs">
                        <p class="text-[9.5px] uppercase tracking-wider font-bold text-slate-300">Perangkat FTTH</p>
                        <p class="text-sm font-mono font-black text-violet-200 tabular-nums">{{ infraStats?.olt_total || 0 }} OLT · {{ infraStats?.odp_total || 0 }} ODP</p>
                    </div>

                    <a
                        v-can="'menu_dashboard_realtime'"
                        href="/dashboard/realtime"
                        class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white text-xs font-bold shadow-md shadow-violet-950/50 border border-violet-400/30 transition active:scale-95"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-300 animate-ping"></span>
                        <span>Monitor Realtime</span>
                    </a>
                </div>
            </div>
        </div>

        <!-- ═══ ROW 1: Quick Lookup & Operational Status / Area Filter ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-5">
            <!-- Left: Quick Check Voucher / PPPoE / Pelanggan -->
            <div class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 shadow-xs hover:shadow-md transition-all duration-200">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3.5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">
                                {{ (isDashModuleActive('vouchers') && isDashFeatureActive('dashboard_vouchers_enabled')) ? 'Cek Cepat Pelanggan / PPP / Voucher' : 'Cek Cepat Pelanggan / PPPoE' }}
                            </h2>
                            <p class="text-[11px] text-slate-400 hidden sm:block">
                                {{ (isDashModuleActive('vouchers') && isDashFeatureActive('dashboard_vouchers_enabled')) ? 'Akses cepat profil pelanggan PPPoE maupun kode voucher hotspot' : 'Akses cepat profil pelanggan PPPoE secara mandiri' }}
                            </p>
                        </div>
                    </div>
                    <div class="inline-flex rounded-xl bg-slate-100/90 dark:bg-slate-800 p-0.5 border border-slate-200/80 dark:border-slate-700 text-xs font-bold">
                        <button
                            type="button"
                            @click="switchQuickLookupMode('customer')"
                            class="px-3 py-1 rounded-lg transition cursor-pointer"
                            :class="quickLookupMode === 'customer' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700'"
                        >
                            Pelanggan / PPPoE
                        </button>
                        <button
                            v-if="isDashModuleActive('vouchers') && isDashFeatureActive('dashboard_vouchers_enabled')"
                            v-can="'menu_vouchers'"
                            type="button"
                            @click="switchQuickLookupMode('voucher')"
                            class="px-3 py-1 rounded-lg transition cursor-pointer"
                            :class="quickLookupMode === 'voucher' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-700'"
                        >
                            Voucher
                        </button>
                    </div>
                </div>

                <form @submit.prevent="submitQuickLookup" class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                        </span>
                        <input
                            v-model="quickLookupQuery"
                            type="text"
                            :placeholder="quickLookupMode === 'voucher' ? 'Masukkan kode voucher, username hotspot, atau nama pembeli...' : 'Masukkan nama, ID pelanggan, nomor WA, SN ONT, atau user PPPoE...'"
                            class="w-full pl-10 pr-8 py-2.5 text-xs sm:text-sm rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/70 focus:bg-white dark:focus:bg-slate-900 focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 outline-none transition"
                        />
                        <button
                            v-if="quickLookupQuery"
                            type="button"
                            @click="clearQuickLookup"
                            class="absolute inset-y-0 right-2.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                            title="Bersihkan pencarian"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <button
                        type="submit"
                        :disabled="quickLookupLoading"
                        class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs hover:shadow transition shrink-0 cursor-pointer active:scale-95 disabled:opacity-60"
                    >
                        <svg v-if="quickLookupLoading" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span>{{ quickLookupLoading ? 'Mencari...' : 'Cek' }}</span>
                    </button>
                </form>

                <p v-if="quickLookupError" class="mt-2.5 px-3 py-1.5 rounded-xl bg-rose-50/90 dark:bg-rose-500/10 border border-rose-200/70 dark:border-rose-500/20 text-[11px] font-semibold text-rose-600 dark:text-rose-300 flex items-center gap-1.5">
                    <span>!</span>
                    <span>{{ quickLookupError }}</span>
                </p>
                <p v-else class="mt-2.5 text-[11px] text-slate-400 dark:text-slate-400">
                    Tekan Enter atau klik <strong class="text-slate-600 dark:text-slate-300">Cek</strong> untuk melihat status koneksi, IP, ODP, &amp; detail langsung di sini tanpa berpindah halaman.
                </p>
            </div>

            <!-- Right: Ringkasan Operasional & Filter Wilayah -->
            <div class="lg:col-span-5 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 shadow-xs hover:shadow-md transition-all duration-200 flex flex-col justify-between">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3.5">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </div>
                        <div>
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">Ruang Kerja &amp; Wilayah</h2>
                            <p class="text-[11px] text-slate-400 hidden sm:block">Kontrol cakupan area operasional</p>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap">
                        <a
                            v-if="isDashModuleActive('network')"
                            v-can="'menu_network_map'"
                            href="/network-map"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-cyan-50 hover:bg-cyan-100 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border border-cyan-200/70 dark:border-cyan-500/30 text-[11px] font-bold transition"
                        >
                            Peta Jaringan
                        </a>
                        <a
                            v-else-if="isDashModuleActive('radar_tikor') && isDashFeatureActive('radar_tikor_enabled')"
                            v-can="'menu_network_radar'"
                            href="/network-radar"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-cyan-50 hover:bg-cyan-100 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border border-cyan-200/70 dark:border-cyan-500/30 text-[11px] font-bold transition"
                        >
                            Radar Tikor
                        </a>
                        <button
                            type="button"
                            @click="refreshDashboard"
                            :disabled="isFiltering"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 text-[11px] font-bold transition cursor-pointer disabled:opacity-50"
                            title="Muat ulang data terbaru"
                        >
                            <svg class="w-3 h-3" :class="{ 'animate-spin': isFiltering }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                            </svg>
                            <span>Refresh</span>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <!-- Box 1: Periode / Tanggal Aktif -->
                    <div class="rounded-xl border border-slate-200/80 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-800/50 px-3 py-2.5">
                        <p class="text-[10.5px] font-semibold text-slate-400 flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <span>Periode Operasional</span>
                        </p>
                        <p class="text-sm font-extrabold text-slate-800 dark:text-white mt-0.5 tabular-nums">{{ currentPeriodLabel }}</p>
                    </div>

                    <!-- Box 2: Area Selector Dropdown -->
                    <div class="relative" ref="dropdownRef">
                        <button
                            v-if="canFilterArea && availableAreas && availableAreas.length > 0"
                            @click="isDropdownOpen = !isDropdownOpen"
                            type="button"
                            :disabled="isFiltering"
                            class="w-full text-left rounded-xl border border-slate-200/80 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-800/50 hover:bg-white dark:hover:bg-slate-800 px-3 py-2.5 transition cursor-pointer"
                        >
                            <p class="text-[10.5px] font-semibold text-slate-400 flex items-center justify-between">
                                <span>Filter Wilayah</span>
                                <svg class="w-3 h-3 transition-transform" :class="{ 'rotate-180': isDropdownOpen }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 9l-7 7-7-7"/>
                                </svg>
                            </p>
                            <p class="text-sm font-extrabold text-indigo-700 dark:text-indigo-300 mt-0.5 truncate">{{ currentAreaName }}</p>
                        </button>
                        <div v-else class="rounded-xl border border-slate-200/80 dark:border-slate-700/70 bg-slate-50/60 dark:bg-slate-800/50 px-3 py-2.5">
                            <p class="text-[10.5px] font-semibold text-slate-400">Wilayah Aktif</p>
                            <p class="text-sm font-extrabold text-slate-800 dark:text-white mt-0.5 truncate">{{ currentAreaName }}</p>
                        </div>

                        <!-- Area Dropdown Popover -->
                        <div
                            v-if="isDropdownOpen"
                            class="absolute right-0 mt-2 w-72 bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-700 py-2 z-50"
                        >
                            <div v-if="availableAreas && availableAreas.length > 4" class="px-3 pb-2 pt-1 border-b border-slate-100 dark:border-slate-800">
                                <input
                                    v-model="searchQuery"
                                    type="text"
                                    placeholder="Cari nama wilayah..."
                                    class="w-full text-xs rounded-lg border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 py-1.5 px-2.5"
                                    @click.stop
                                />
                            </div>
                            <div class="max-h-60 overflow-y-auto px-1.5 py-1 space-y-0.5">
                                <button
                                    v-if="canViewAllAreas"
                                    @click="selectAndClose('all')"
                                    type="button"
                                    class="w-full text-left px-3 py-2 rounded-xl text-xs font-semibold flex items-center justify-between transition"
                                    :class="selectedAreaId === 'all' ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'"
                                >
                                    <span>Semua Wilayah</span>
                                    <span v-if="selectedAreaId === 'all'">✓</span>
                                </button>
                                <button
                                    v-for="area in filteredAreas"
                                    :key="area.id"
                                    @click="selectAndClose(area.id)"
                                    type="button"
                                    class="w-full text-left px-3 py-2 rounded-xl text-xs font-semibold flex items-center justify-between transition"
                                    :class="selectedAreaId == area.id ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 font-bold' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800'"
                                >
                                    <span class="truncate">{{ area.name }}</span>
                                    <span v-if="selectedAreaId == area.id">✓</span>
                                </button>
                                <div v-if="filteredAreas.length === 0" class="text-center py-4 text-xs text-slate-400">
                                    Wilayah tidak ditemukan
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ HASIL CEK CEPAT MANDIRI (INLINE — TANPA PINDAH HALAMAN) ═══ -->
        <transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 -translate-y-2"
            enter-to-class="opacity-100 translate-y-0"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 translate-y-0"
            leave-to-class="opacity-0 -translate-y-2"
        >
            <div
                v-if="quickLookupHasSearched"
                class="mb-6 bg-white dark:bg-slate-900 rounded-2xl border border-indigo-200/80 dark:border-indigo-500/30 shadow-sm overflow-hidden"
            >
                <!-- Header Panel Hasil -->
                <div class="px-5 py-3 bg-gradient-to-r from-indigo-50/70 via-white to-slate-50/80 dark:from-slate-800/80 dark:via-slate-900 dark:to-slate-900 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300">
                            {{ quickLookupResultMode === 'voucher' ? 'Hasil Cek Voucher' : 'Hasil Cek Pelanggan / PPPoE' }}
                        </span>
                        <span class="text-xs font-semibold text-slate-600 dark:text-slate-300">
                            Kata kunci: <strong class="text-slate-900 dark:text-white">"{{ quickLookupLastQuery }}"</strong>
                        </span>
                        <span v-if="!quickLookupLoading" class="text-[11px] font-bold text-slate-400">
                            · {{ quickLookupResults.length }} data ditemukan
                        </span>
                    </div>
                    <button
                        type="button"
                        @click="clearQuickLookup"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold text-slate-500 hover:text-slate-800 dark:text-slate-400 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Tutup</span>
                    </button>
                </div>

                <!-- Loading State -->
                <div v-if="quickLookupLoading" class="p-6 flex items-center justify-center gap-3 text-xs font-semibold text-slate-500">
                    <svg class="w-5 h-5 animate-spin text-indigo-600" fill="none" viewBox="0 0 24 24">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                    </svg>
                    <span>Memeriksa data &amp; status sesi live RADIUS...</span>
                </div>

                <!-- Empty State -->
                <div v-else-if="quickLookupResults.length === 0" class="p-6 text-center">
                    <p class="text-sm font-extrabold text-slate-800 dark:text-white">Data Tidak Ditemukan</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                        Tidak ada {{ quickLookupResultMode === 'voucher' ? 'voucher hotspot' : 'pelanggan / user PPPoE' }} yang cocok dengan <strong class="text-slate-700 dark:text-slate-200">"{{ quickLookupLastQuery }}"</strong>.
                    </p>
                </div>

                <!-- Results Body -->
                <div v-else class="p-5 space-y-4">
                    <!-- Selector Strip jika ditemukan lebih dari 1 data -->
                    <div v-if="quickLookupResults.length > 1" class="flex items-center gap-2 overflow-x-auto pb-1">
                        <button
                            v-for="(item, idx) in quickLookupResults"
                            :key="`${item.type}-${item.id}`"
                            type="button"
                            @click="quickLookupSelectedIndex = idx"
                            class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-bold border transition shrink-0 cursor-pointer"
                            :class="quickLookupSelectedIndex === idx
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                : 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:border-indigo-300'"
                        >
                            <span
                                class="w-2 h-2 rounded-full shrink-0"
                                :class="item.is_online ? 'bg-emerald-400' : (quickLookupSelectedIndex === idx ? 'bg-white/60' : 'bg-slate-400')"
                            ></span>
                            <span>{{ item.type === 'voucher' ? item.code : item.name }}</span>
                            <span
                                v-if="item.type === 'customer' && item.customer_code && item.customer_code !== '-'"
                                class="text-[10px] font-mono opacity-80"
                            >
                                {{ item.customer_code }}
                            </span>
                        </button>
                    </div>

                    <!-- DETAIL MANDIRI: PELANGGAN / PPPoE -->
                    <template v-if="selectedQuickLookupItem && selectedQuickLookupItem.type === 'customer'">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-indigo-600 to-blue-600 text-white font-black text-base flex items-center justify-center shrink-0 shadow-xs">
                                    {{ selectedQuickLookupItem.initial }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">
                                            {{ selectedQuickLookupItem.name }}
                                        </h3>
                                        <span class="px-2 py-0.5 rounded-md text-[10.5px] font-mono font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700">
                                            {{ selectedQuickLookupItem.customer_code }}
                                        </span>
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase"
                                            :class="getStatusColor(selectedQuickLookupItem.status)"
                                        >
                                            {{ getStatusLabel(selectedQuickLookupItem.status) }}
                                        </span>
                                        <span
                                            v-if="selectedQuickLookupItem.is_online"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                                            ONLINE
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                            OFFLINE
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                                        {{ selectedQuickLookupItem.package_name }}
                                        <span v-if="selectedQuickLookupItem.speed_mbps"> · {{ selectedQuickLookupItem.speed_mbps }}</span>
                                        · {{ selectedQuickLookupItem.area_name }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                <button
                                    v-if="selectedQuickLookupItem.pppoe_user && selectedQuickLookupItem.pppoe_user !== '-'"
                                    type="button"
                                    @click="copyQuickText(selectedQuickLookupItem.pppoe_user, 'user')"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 transition cursor-pointer"
                                >
                                    {{ quickCopiedKey === 'user' ? '✓ Tersalin' : 'Salin User' }}
                                </button>
                                <a
                                    v-if="selectedQuickLookupItem.wa_url"
                                    :href="selectedQuickLookupItem.wa_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 transition"
                                >
                                    Chat WA
                                </a>
                                <a
                                    :href="selectedQuickLookupItem.detail_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition"
                                >
                                    Buka Profil ↗
                                </a>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                            <!-- Col 1: Akun & Layanan -->
                            <div class="dash-pastel-tile dash-tile-indigo space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-700 dark:text-indigo-300">Akun &amp; Layanan</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">User PPP/HS</span><strong class="font-mono text-slate-900 dark:text-white truncate">{{ selectedQuickLookupItem.pppoe_user }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Mode Akses</span><strong class="text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.access_mode }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Aktif Sejak</span><strong class="text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.activation_date }}</strong></div>
                            </div>

                            <!-- Col 2: Sesi Live RADIUS -->
                            <div class="dash-pastel-tile" :class="selectedQuickLookupItem.is_online ? 'dash-tile-emerald' : 'dash-tile-rose'">
                                <div class="space-y-1.5">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider" :class="selectedQuickLookupItem.is_online ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">Sesi Live RADIUS</p>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">IP / MAC</span><strong class="font-mono text-slate-900 dark:text-white truncate">{{ selectedQuickLookupItem.ip_address !== '-' ? selectedQuickLookupItem.ip_address : selectedQuickLookupItem.mac_address }}</strong></div>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">Uptime</span><strong class="font-mono text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.uptime_label }}</strong></div>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">Trafik Sesi</span><strong class="font-mono text-slate-800 dark:text-slate-200">↓{{ selectedQuickLookupItem.download_mb }}MB · ↑{{ selectedQuickLookupItem.upload_mb }}MB</strong></div>
                                    <p class="text-[10.5px] text-slate-500 truncate pt-0.5" :title="selectedQuickLookupItem.last_seen_label + ' — ' + selectedQuickLookupItem.disconnect_cause">
                                        {{ selectedQuickLookupItem.last_seen_label !== '-' ? selectedQuickLookupItem.last_seen_label : selectedQuickLookupItem.disconnect_cause }}
                                    </p>
                                </div>
                            </div>

                            <!-- Col 3: Jaringan FTTH -->
                            <div class="dash-pastel-tile dash-tile-sky space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-700 dark:text-sky-300">Jaringan FTTH</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">ODP / Port</span><strong class="text-slate-900 dark:text-white truncate">{{ selectedQuickLookupItem.odp_name }}{{ selectedQuickLookupItem.port_number ? ' · ' + selectedQuickLookupItem.port_number : '' }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">SN ONT</span><strong class="font-mono text-slate-800 dark:text-slate-200 truncate">{{ selectedQuickLookupItem.ont_sn }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Redaman RX</span><strong class="font-mono text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.rx_power ? selectedQuickLookupItem.rx_power + ' dBm' : '-' }}</strong></div>
                            </div>

                            <!-- Col 4: Kontak & Status Tagihan (Tanpa Nominal Harga) -->
                            <div class="dash-pastel-tile dash-tile-amber space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">Kontak &amp; Status Tagihan</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">No. WA</span><strong class="font-mono text-slate-900 dark:text-white">{{ selectedQuickLookupItem.phone }}</strong></div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-slate-500">Tagihan</span>
                                    <strong :class="selectedQuickLookupItem.unpaid_count > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                                        {{ selectedQuickLookupItem.unpaid_count > 0 ? `${selectedQuickLookupItem.unpaid_count} Belum Lunas` : 'Lunas' }}
                                    </strong>
                                </div>
                                <p class="text-[10.5px] text-slate-500 line-clamp-2 pt-0.5" :title="selectedQuickLookupItem.address">
                                    {{ selectedQuickLookupItem.address }}
                                </p>
                            </div>
                        </div>
                    </template>

                    <!-- DETAIL MANDIRI: VOUCHER HOTSPOT -->
                    <template v-else-if="selectedQuickLookupItem && selectedQuickLookupItem.type === 'voucher'">
                        <div class="flex flex-col md:flex-row md:items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-violet-600 to-indigo-600 text-white font-black flex items-center justify-center shrink-0 shadow-xs">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 class="text-base font-black font-mono text-slate-900 dark:text-white tracking-wide">
                                            {{ selectedQuickLookupItem.code }}
                                        </h3>
                                        <span class="px-2 py-0.5 rounded-md text-[10.5px] font-bold bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border border-violet-200/80 dark:border-violet-500/30">
                                            {{ selectedQuickLookupItem.profile_name }}
                                        </span>
                                        <span
                                            v-if="selectedQuickLookupItem.is_online"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80"
                                        >
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                                            ONLINE
                                        </span>
                                        <span
                                            v-else-if="selectedQuickLookupItem.status === 'available'"
                                            class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-200/80"
                                        >
                                            TERSEDIA (BELUM DIPAKAI)
                                        </span>
                                        <span
                                            v-else-if="selectedQuickLookupItem.status === 'expired'"
                                            class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/80"
                                        >
                                            EXPIRED
                                        </span>
                                        <span
                                            v-else
                                            class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/80 uppercase"
                                        >
                                            {{ selectedQuickLookupItem.status }} (OFFLINE)
                                        </span>
                                    </div>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                                        {{ selectedQuickLookupItem.is_free ? 'Voucher Gratis Pelanggan' : 'Voucher Hotspot Reguler' }} · Sumber: <strong class="text-slate-700 dark:text-slate-200">{{ selectedQuickLookupItem.owner_name }}</strong>
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                <button
                                    type="button"
                                    @click="copyQuickText(selectedQuickLookupItem.code, 'code')"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 transition cursor-pointer"
                                >
                                    {{ quickCopiedKey === 'code' ? '✓ Kode Tersalin' : 'Salin Kode' }}
                                </button>
                                <button
                                    v-if="selectedQuickLookupItem.password && selectedQuickLookupItem.password !== selectedQuickLookupItem.code"
                                    type="button"
                                    @click="copyQuickText(selectedQuickLookupItem.password, 'pass')"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition cursor-pointer"
                                >
                                    {{ quickCopiedKey === 'pass' ? '✓ Pass Tersalin' : 'Salin Password' }}
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                            <!-- Col 1: Kredensial & Profil -->
                            <div class="dash-pastel-tile dash-tile-violet space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-violet-700 dark:text-violet-300">Kredensial &amp; Profil</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Username</span><strong class="font-mono text-slate-900 dark:text-white">{{ selectedQuickLookupItem.username }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Password</span><strong class="font-mono text-slate-900 dark:text-white">{{ selectedQuickLookupItem.password }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Speed / Device</span><strong class="text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.limit_rate }} · {{ selectedQuickLookupItem.shared_users }} Dev</strong></div>
                            </div>

                            <!-- Col 2: Masa Aktif & Waktu -->
                            <div class="dash-pastel-tile dash-tile-sky space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-700 dark:text-sky-300">Masa Aktif &amp; Waktu</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Durasi</span><strong class="text-slate-900 dark:text-white">{{ selectedQuickLookupItem.duration }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Terpakai Sejak</span><strong class="text-slate-800 dark:text-slate-200 text-right">{{ selectedQuickLookupItem.used_at_label }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Aktif Sampai</span><strong class="text-slate-800 dark:text-slate-200 text-right">{{ selectedQuickLookupItem.expires_at_label }}</strong></div>
                            </div>

                            <!-- Col 3: Sesi Live Hotspot -->
                            <div class="dash-pastel-tile" :class="selectedQuickLookupItem.is_online ? 'dash-tile-emerald' : 'dash-tile-rose'">
                                <div class="space-y-1.5">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider" :class="selectedQuickLookupItem.is_online ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300'">Sesi Live Hotspot</p>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">IP / MAC</span><strong class="font-mono text-slate-900 dark:text-white truncate">{{ selectedQuickLookupItem.ip_address !== '-' ? selectedQuickLookupItem.ip_address : selectedQuickLookupItem.mac_address }}</strong></div>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">Uptime</span><strong class="font-mono text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.uptime_label }}</strong></div>
                                    <div class="flex justify-between gap-2"><span class="text-slate-500">Trafik</span><strong class="font-mono text-slate-800 dark:text-slate-200">↓{{ selectedQuickLookupItem.download_mb }}MB · ↑{{ selectedQuickLookupItem.upload_mb }}MB</strong></div>
                                </div>
                            </div>

                            <!-- Col 4: Pemilik & Pembeli -->
                            <div class="dash-pastel-tile dash-tile-amber space-y-1.5">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700 dark:text-amber-300">Pemilik &amp; Pembeli</p>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Reseller / Sumber</span><strong class="text-slate-900 dark:text-white truncate">{{ selectedQuickLookupItem.owner_name }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">Pembeli</span><strong class="text-slate-800 dark:text-slate-200 truncate">{{ selectedQuickLookupItem.buyer_name }}</strong></div>
                                <div class="flex justify-between gap-2"><span class="text-slate-500">No. HP</span><strong class="font-mono text-slate-800 dark:text-slate-200">{{ selectedQuickLookupItem.buyer_phone }}</strong></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </transition>

        <!-- ═══ Presensi Reguler Staf Widget (Fleksibel sesuai modul & setting mitra) ═══ -->
        <DashboardAttendanceWidget
            v-if="isDashModuleActive('attendance') && isDashFeatureActive('dashboard_attendance_enabled') && !['customer', 'reseller', 'toko', 'demo'].includes(String($page.props.auth?.user?.role || '').toLowerCase())"
            :attendance-data="attendanceData"
            class="mb-6"
        />

        <!-- ═══ Evaluasi Pelanggaran Presensi, Absen Terburuk & Potongan Denda ═══ -->
        <DashboardWorstAttendanceWidget
            v-if="isDashModuleActive('attendance') && isDashFeatureActive('dashboard_attendance_enabled') && !['customer', 'reseller', 'toko', 'demo'].includes(String($page.props.auth?.user?.role || '').toLowerCase())"
            :data="worstAttendanceData"
            :worst-month="worstMonth"
            :selected-area-id="selectedAreaId"
            :available-areas="availableAreas"
            class="mb-6"
        />

        <!-- ═══ Pencarian Cepat Pelanggan & Foto Rumah (Tetap Utuh) ═══ -->
        <CustomerSearchWidget class="mb-6" :initial-area-id="selectedAreaId" :available-areas="availableAreas" />

        <!-- ═══ Stat Cards Operasional (Responsif Otomatis sesuai Modul & Fitur Mitra) ═══ -->
        <div :class="statCardsGridClass" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
            <!-- 1. Pelanggan Aktif -->
            <div v-if="isDashModuleActive('customers')" v-can="'dashboard_card_stats'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1.5 bg-gradient-to-r from-blue-500 to-indigo-600"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Pelanggan Aktif</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-slate-900 dark:text-white mt-2 tabular-nums">{{ customerStats?.total_active || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">Total {{ customerStats?.total_all || 0 }} terdaftar</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200/60 dark:border-emerald-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_all || 0) > 0 ? Math.round((customerStats?.total_active || 0) / customerStats.total_all * 100) : 0 }}%
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Berlangganan</span>
                    <a href="/customers" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Semua →</a>
                </div>
            </div>

            <!-- 2. Jatuh Tempo -->
            <div v-if="isDashModuleActive('billing') && isDashFeatureActive('dashboard_finance_enabled')" v-can="'dashboard_card_stats'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-amber-400 to-orange-500"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Jatuh Tempo</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-amber-600 dark:text-amber-400 mt-2 tabular-nums">{{ customerStats?.total_overdue ?? (billingStats?.overdue_customers || 0) }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">{{ customerStats?.total_overdue_invoices ?? (billingStats?.overdue_invoices || 0) }} Tagihan</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/15 border border-amber-200/60 dark:border-amber-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_overdue ?? billingStats?.overdue_customers) > 0 ? 'Follow-Up' : 'Aman' }}
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Tertunda</span>
                    <a href="/invoices?tab=jatuh_tempo" class="font-bold text-amber-600 dark:text-amber-400 hover:underline">Lihat →</a>
                </div>
            </div>

            <!-- 3. Stop Permanen -->
            <div v-if="isDashModuleActive('customers')" v-can="'dashboard_card_stats'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-rose-500 to-pink-500"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Stop Permanen</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-rose-600 dark:text-rose-400 mt-2 tabular-nums">{{ customerStats?.total_terminated || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">Berhenti / Cabut</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-500/15 border border-rose-200/60 dark:border-rose-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_all || 0) > 0 ? Math.round((customerStats?.total_terminated || 0) / customerStats.total_all * 100) : 0 }}%
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Berhenti</span>
                    <a href="/customers/terminated" class="font-bold text-rose-600 dark:text-rose-400 hover:underline">Data →</a>
                </div>
            </div>

            <!-- 4. Antrean PSB -->
            <div v-if="isDashModuleActive('customers') && (isDashFeatureActive('psb_survey_required') || isDashFeatureActive('psb_install_enabled'))" v-can="'dashboard_card_stats'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-indigo-500 to-violet-500"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Antrean PSB</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-slate-900 dark:text-white mt-2 tabular-nums">
                            {{ (customerStats?.total_booking || 0) + (isDashFeatureActive('psb_survey_required') ? (customerStats?.total_survey || 0) : 0) + (customerStats?.total_installing || 0) + (customerStats?.total_activation || 0) }}
                        </p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            <template v-if="isDashFeatureActive('psb_survey_required')">
                                {{ customerStats?.total_installing || 0 }} Pasang · {{ customerStats?.total_survey || 0 }} Survey
                            </template>
                            <template v-else>
                                {{ customerStats?.total_booking || 0 }} Booking · {{ customerStats?.total_installing || 0 }} Pasang Teknisi
                            </template>
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 border border-indigo-200/60 dark:border-indigo-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_activation || 0) > 0 ? (customerStats.total_activation + ' Aktif') : 'PSB' }}
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">{{ isDashFeatureActive('psb_survey_required') ? 'Instalasi' : 'Pasang Teknisi' }}</span>
                    <a href="/customers/installed" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Antrean →</a>
                </div>
            </div>

            <!-- 5. Tiket Gangguan -->
            <div v-if="isDashModuleActive('tickets') && isDashFeatureActive('dashboard_tickets_enabled')" v-can="'dashboard_card_tickets'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-orange-400 to-rose-500"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-orange-50 dark:bg-orange-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-orange-600 dark:text-orange-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Tiket Gangguan</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-slate-900 dark:text-white mt-2 tabular-nums">
                            {{ (ticketStats?.open || 0) + (ticketStats?.in_progress || 0) }}
                        </p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            {{ ticketStats?.open || 0 }} Antre · {{ ticketStats?.in_progress || 0 }} Proses
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 border border-emerald-200/60 dark:border-emerald-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ ticketStats?.resolved_today || 0 }} Selesai
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Support</span>
                    <a href="/pgk" class="font-bold text-orange-600 dark:text-orange-400 hover:underline">Kelola →</a>
                </div>
            </div>

            <!-- 6. Infrastruktur ODP & FTTH -->
            <div v-if="isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')" v-can="'dashboard_card_infra'" class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:-translate-y-0.5 hover:shadow-md transition-all duration-200">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
                <div class="flex items-start justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            </div>
                            <p class="text-xs font-bold text-slate-500 dark:text-slate-400 truncate">Infrastruktur ODP</p>
                        </div>
                        <p class="text-2xl font-black font-mono text-slate-900 dark:text-white mt-2 tabular-nums">{{ infraStats?.odp_total || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            {{ infraStats?.odp_active || 0 }} ODP · {{ infraStats?.ont_total || 0 }} ONT
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-sky-700 dark:text-sky-300 bg-sky-50 dark:bg-sky-500/15 border border-sky-200/60 dark:border-sky-500/20 px-2 py-0.5 rounded-lg shrink-0">
                        {{ infraStats?.olt_total || 0 }} OLT
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2.5 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Topologi</span>
                    <a href="/network/capacity-monitoring" class="font-bold text-emerald-600 dark:text-emerald-400 hover:underline">Port →</a>
                </div>
            </div>
        </div>

        <!-- ═══ Pipeline Pelanggan (Tetap Utuh) ═══ -->
        <div v-if="isDashModuleActive('customers')" v-can="'dashboard_view_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 mb-6 hover:shadow-md transition-all duration-200">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    </div>
                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">
                        Pipeline Pelanggan
                    </h3>
                </div>
                <a href="/customers" class="px-3 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 text-xs text-indigo-600 dark:text-indigo-400 font-bold transition">
                    Lihat Semua →
                </a>
            </div>

            <div class="flex flex-wrap gap-2 mb-4">
                <button @click="pipelineTab = 'terbaru'"
                    :class="pipelineTab === 'terbaru' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Terbaru
                </button>
                <button v-can="'menu_customers_booking'" @click="pipelineTab = 'booking'"
                    :class="pipelineTab === 'booking' ? 'bg-amber-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Booking <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'booking' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_booking || 0 }}</span>
                </button>
                <button v-if="isDashFeatureActive('psb_survey_required')" v-can="'menu_customers_survey'" @click="pipelineTab = 'survey'"
                    :class="pipelineTab === 'survey' ? 'bg-cyan-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Survey <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'survey' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_survey || 0 }}</span>
                </button>
                <button v-if="isDashFeatureActive('psb_survey_required') || isDashFeatureActive('psb_install_enabled')" v-can="'menu_customers_installed'" @click="pipelineTab = 'instalasi'"
                    :class="pipelineTab === 'instalasi' ? 'bg-indigo-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    {{ isDashFeatureActive('psb_survey_required') ? 'Instalasi' : 'Pasang Teknisi' }} <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'instalasi' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_installing || 0 }}</span>
                </button>
                <button v-can="'menu_customers_activation'" @click="pipelineTab = 'aktivasi'"
                    :class="pipelineTab === 'aktivasi' ? 'bg-purple-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Aktivasi <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'aktivasi' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_activation || 0 }}</span>
                </button>
            </div>

            <div class="space-y-2.5 max-h-[340px] overflow-y-auto pr-1">
                <div v-for="cust in filteredPipeline" :key="cust.id"
                    class="flex items-center justify-between p-3 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors border border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-xl flex items-center justify-center text-sm font-bold shrink-0"
                            :class="getAvatarColor(cust.initial)">
                            {{ cust.initial }}
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-semibold text-slate-900 dark:text-white truncate">{{ cust.name }}</p>
                            <p class="text-[11px] text-slate-400 truncate flex items-center gap-1.5">
                                <span>{{ typeof cust.package === 'object' ? (cust.package?.name || '-') : (cust.package || '-') }}</span>
                                <span v-if="cust.area_name && cust.area_name !== '-'" class="inline-flex items-center text-[10px] font-semibold text-indigo-600 bg-indigo-50 dark:bg-indigo-500/15 px-1.5 rounded">
                                    {{ cust.area_name }}
                                </span>
                            </p>
                        </div>
                    </div>
                    <div class="text-right shrink-0 ml-3">
                        <p class="text-[10px] text-slate-400 mb-1">{{ cust.created_at }}</p>
                        <span class="inline-block text-[10px] font-bold uppercase tracking-wide px-2 py-0.5 rounded-md"
                            :class="getStatusColor(cust.status)">
                            {{ getStatusLabel(cust.status) }}
                        </span>
                    </div>
                </div>
                <div v-if="filteredPipeline.length === 0" class="text-center py-8 text-slate-400 text-sm">
                    Tidak ada data untuk tab ini.
                </div>
            </div>
        </div>

        <!-- ═══ Bottom Row (Aktivitas, Distribusi Paket, Top 5 Area — Tetap Utuh) ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <!-- Aktivitas Terbaru -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 hover:shadow-md transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-orange-50 dark:bg-orange-500/15 text-orange-600 dark:text-orange-400 border border-orange-200/70 dark:border-orange-500/30 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Aktivitas Terbaru</h3>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[10.5px] text-slate-500 dark:text-slate-400 font-bold">Hari Ini</span>
                </div>
                <div class="space-y-2.5 max-h-[280px] overflow-y-auto">
                    <div v-for="act in recentActivities" :key="act.id"
                        class="flex items-start gap-3 p-2.5 rounded-xl hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                        <div class="w-8 h-8 rounded-lg shrink-0 flex items-center justify-center text-[10px] font-bold mt-0.5"
                            :class="getActivityColor(act.action)">
                            {{ getActivityIcon(act.action) }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="text-xs text-slate-900 dark:text-white font-semibold leading-relaxed">{{ act.action }}</p>
                            <p class="text-[11px] text-slate-400 truncate">
                                {{ act.user_name }} · {{ act.entity_type }} · {{ act.created_date }}
                            </p>
                        </div>
                        <span class="text-[10px] text-slate-400 font-mono shrink-0">{{ act.created_at }}</span>
                    </div>
                    <div v-if="!recentActivities || recentActivities.length === 0" class="text-center py-6 text-slate-400 text-xs">
                        Belum ada aktivitas.
                    </div>
                </div>
            </div>

            <!-- Distribusi Paket -->
            <div v-can="'dashboard_view_charts'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 hover:shadow-md transition-all duration-200">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-cyan-50 dark:bg-cyan-500/15 text-cyan-600 dark:text-cyan-400 border border-cyan-200/70 dark:border-cyan-500/30 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                        </div>
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Distribusi Paket</h3>
                    </div>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[10.5px] text-slate-500 dark:text-slate-400 font-bold">Berdasarkan Paket</span>
                </div>

                <div class="flex items-center gap-6">
                    <div class="w-32 h-32 shrink-0 relative">
                        <svg viewBox="0 0 100 100" class="w-full h-full -rotate-90">
                            <circle cx="50" cy="50" r="40" fill="none" stroke="#e5e7eb" stroke-width="12"/>
                            <circle v-for="(seg, idx) in donutSegments" :key="idx"
                                cx="50" cy="50" r="40" fill="none"
                                :stroke="seg.color"
                                stroke-width="12"
                                :stroke-dasharray="seg.dashArray"
                                :stroke-dashoffset="seg.dashOffset"
                                stroke-linecap="round"/>
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-xl font-extrabold text-slate-900 dark:text-white">{{ totalPackageCustomers }}</span>
                            <span class="text-[10px] text-slate-400">Pelanggan</span>
                        </div>
                    </div>

                    <div class="space-y-2 flex-1 min-w-0">
                        <div v-for="(pkg, idx) in (packageDistribution || []).slice(0, 4)" :key="idx"
                            class="flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2 min-w-0">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="{ backgroundColor: donutColors[idx] }"></span>
                                <span class="text-slate-700 dark:text-slate-300 font-medium truncate max-w-[120px]">{{ pkg.name }}</span>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <span class="text-slate-900 dark:text-white font-bold">{{ pkg.total }}</span>
                                <span class="text-slate-400">({{ totalPackageCustomers > 0 ? (pkg.total / totalPackageCustomers * 100).toFixed(1) : 0 }}%)</span>
                            </div>
                        </div>
                        <div v-if="(packageDistribution || []).length > 4" class="flex items-center justify-between text-xs">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-slate-300"></span>
                                <span class="text-slate-700 dark:text-slate-300 font-medium">Lainnya</span>
                            </div>
                            <span class="text-slate-900 dark:text-white font-bold">{{ othersPackageTotal }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Top 5 Area vs Detail Wilayah Terpilih -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6">
                <template v-if="selectedAreaDetail">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white">Wilayah {{ selectedAreaDetail.name }}</h3>
                        <span class="text-xs font-bold text-indigo-700 bg-indigo-50 dark:bg-indigo-500/15 px-2 py-0.5 rounded-full">Filter Aktif</span>
                    </div>

                    <div class="space-y-3">
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300">
                            <p class="font-bold text-slate-800 dark:text-white mb-0.5">Alamat / Lokasi:</p>
                            <p class="leading-relaxed">{{ selectedAreaDetail.address }}</p>
                            <p v-if="selectedAreaDetail.radius_meters > 0" class="text-[11px] text-slate-400 mt-1">
                                Radius Presensi: {{ selectedAreaDetail.radius_meters }} meter
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-2 text-xs">
                            <div class="dash-pastel-tile dash-tile-indigo">
                                <span class="text-[10px] font-bold text-indigo-600 uppercase">Pelanggan Aktif</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">
                                    {{ selectedAreaDetail.active_customers }} <span class="text-xs font-normal text-slate-400">/ {{ selectedAreaDetail.total_customers }}</span>
                                </div>
                            </div>
                            <div v-if="isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')" class="dash-pastel-tile dash-tile-emerald">
                                <span class="text-[10px] font-bold text-emerald-600 uppercase">ODP</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">{{ selectedAreaDetail.total_odp }}</div>
                            </div>
                            <div v-if="isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')" class="dash-pastel-tile dash-tile-violet">
                                <span class="text-[10px] font-bold text-violet-600 uppercase">ODC</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">{{ selectedAreaDetail.total_odc }}</div>
                            </div>
                            <div v-if="isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')" class="dash-pastel-tile dash-tile-amber">
                                <span class="text-[10px] font-bold text-amber-600 uppercase">ONT</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">{{ selectedAreaDetail.total_ont }}</div>
                            </div>
                        </div>

                        <div class="pt-2 flex items-center justify-between border-t border-slate-100 dark:border-slate-800 text-xs">
                            <button @click="changeArea('all')" type="button" class="text-slate-500 hover:text-slate-800 font-bold cursor-pointer">
                                ← Semua Area
                            </button>
                            <a :href="'/customers?area_id=' + selectedAreaDetail.id" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                                Kelola Pelanggan →
                            </a>
                        </div>
                    </div>
                </template>

                <template v-else>
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                            </div>
                            <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Top 5 Area Pelanggan</h3>
                        </div>
                        <span class="px-2 py-0.5 rounded-full bg-slate-100 dark:bg-slate-800 text-[10.5px] text-slate-500 dark:text-slate-400 font-bold">Klik filter</span>
                    </div>

                    <div class="space-y-3">
                        <div v-for="(area, idx) in (topAreas || [])" :key="idx"
                            @click="area.id && changeArea(area.id)"
                            :class="[
                                'flex items-center gap-3 p-1.5 -mx-1.5 rounded-xl transition-colors',
                                area.id ? 'hover:bg-indigo-50/70 dark:hover:bg-indigo-500/10 cursor-pointer group' : ''
                            ]"
                        >
                            <span class="w-6 h-6 rounded-lg flex items-center justify-center text-[10px] font-bold shrink-0"
                                :class="idx < 3 ? 'bg-indigo-50 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 group-hover:bg-indigo-600 group-hover:text-white transition-colors' : 'bg-slate-100 dark:bg-slate-800 text-slate-600'">
                                {{ idx + 1 }}
                            </span>
                            <div class="flex-1 min-w-0">
                                <div class="flex items-center justify-between mb-1">
                                    <span class="text-xs font-semibold text-slate-900 dark:text-white group-hover:text-indigo-600 transition-colors truncate">{{ area.name }}</span>
                                    <span class="text-[10px] text-slate-400 shrink-0 ml-2">{{ area.total }} pelanggan</span>
                                </div>
                                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-1.5">
                                    <div class="h-1.5 rounded-full transition-all"
                                        :class="idx === 0 ? 'bg-indigo-500' : idx === 1 ? 'bg-sky-500' : idx === 2 ? 'bg-emerald-500' : 'bg-slate-400'"
                                        :style="{ width: (totalCustomersInAreas > 0 ? area.total / totalCustomersInAreas * 100 : 0) + '%' }"></div>
                                </div>
                            </div>
                            <span class="text-xs font-bold text-slate-600 dark:text-slate-300 shrink-0 w-12 text-right tabular-nums">
                                {{ totalCustomersInAreas > 0 ? (area.total / totalCustomersInAreas * 100).toFixed(1) : 0 }}%
                            </span>
                        </div>
                        <div v-if="!topAreas || topAreas.length === 0" class="text-center py-6 text-slate-400 text-xs">
                            Belum ada data area.
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import DashboardAttendanceWidget from '@/Components/Attendance/DashboardAttendanceWidget.vue';
import DashboardWorstAttendanceWidget from '@/Components/Attendance/DashboardWorstAttendanceWidget.vue';
import CustomerSearchWidget from '@/Components/Dashboard/CustomerSearchWidget.vue';

const page = usePage();
const activeCompany = computed(() => page.props?.current_company || null);

const isDashModuleActive = (moduleKey) => {
    if (!moduleKey) return true;
    const c = activeCompany.value;
    if (!c || c.is_holding) return true;
    if (!Array.isArray(c.allowed_modules)) return false;
    if (Array.isArray(moduleKey)) {
        return moduleKey.some((k) => c.allowed_modules.includes(k));
    }
    if (typeof moduleKey === 'string' && moduleKey.includes('|')) {
        return moduleKey.split('|').some((k) => c.allowed_modules.includes(k.trim()));
    }
    return c.allowed_modules.includes(moduleKey);
};

const isDashFeatureActive = (featureKey) => {
    if (!featureKey) return true;
    const c = activeCompany.value;
    if (!c || c.is_holding) return true;
    if (!c.features || typeof c.features !== 'object') return true;
    return c.features[featureKey] !== false;
};

const statCardsGridClass = computed(() => {
    let count = 0;
    if (isDashModuleActive('customers')) count += 2;
    if (isDashModuleActive('billing') && isDashFeatureActive('dashboard_finance_enabled')) count++;
    if (isDashModuleActive('customers') && (isDashFeatureActive('psb_survey_required') || isDashFeatureActive('psb_install_enabled'))) count++;
    if (isDashModuleActive('tickets') && isDashFeatureActive('dashboard_tickets_enabled')) count++;
    if (isDashModuleActive(['network', 'network_data', 'radar_tikor']) && isDashFeatureActive('dashboard_ftth_enabled')) count++;
    if (count <= 2) return 'xl:grid-cols-2';
    if (count === 3) return 'xl:grid-cols-3';
    if (count === 4) return 'xl:grid-cols-4';
    if (count === 5) return 'xl:grid-cols-5';
    return 'xl:grid-cols-6';
});

const props = defineProps({
    customerStats: Object,
    billingStats: { type: Object, default: () => ({}) },
    infraStats: Object,
    ticketStats: Object,
    invoiceStats: Object,
    voucherStats: { type: Object, default: () => ({}) },
    realtimeStats: { type: Object, default: () => ({}) },
    resellerUnpaidCount: { type: Number, default: 0 },
    resellerUnpaidAmount: { type: Number, default: 0 },
    monthlyRevenue: Number,
    totalRevenue: Number,
    avgMonthlyRevenue: Number,
    totalInvoices: Number,
    newCustomersThisMonth: Number,
    revenueChart: Array,
    recentCustomers: Array,
    recentTickets: Array,
    recentActivities: Array,
    packageDistribution: Array,
    topAreas: Array,
    totalCustomersInAreas: Number,
    attendanceData: { type: Object, default: () => ({}) },
    worstAttendanceData: { type: Object, default: () => ({ summary: {}, worst_employees: [] }) },
    worstMonth: { type: String, default: '' },
    selectedAreaId: { type: [String, Number], default: 'all' },
    availableAreas: { type: Array, default: () => [] },
    selectedAreaDetail: { type: Object, default: null },
    canViewAllAreas: { type: Boolean, default: true },
    canFilterArea: { type: Boolean, default: true },
});

// ── Quick Lookup Bar (Tampil Mandiri Tanpa Redirect) ──
const quickLookupMode = ref('customer');
const quickLookupQuery = ref('');
const quickLookupError = ref('');
const quickLookupLoading = ref(false);
const quickLookupHasSearched = ref(false);
const quickLookupResults = ref([]);
const quickLookupSelectedIndex = ref(0);
const quickLookupResultMode = ref('customer');
const quickLookupLastQuery = ref('');
const quickCopiedKey = ref('');

const selectedQuickLookupItem = computed(() => {
    return quickLookupResults.value[quickLookupSelectedIndex.value] || quickLookupResults.value[0] || null;
});

const switchQuickLookupMode = (mode) => {
    if (quickLookupMode.value === mode) return;
    quickLookupMode.value = mode;
    quickLookupError.value = '';
    if (quickLookupQuery.value.trim()) {
        submitQuickLookup();
    } else {
        quickLookupHasSearched.value = false;
        quickLookupResults.value = [];
    }
};

const clearQuickLookup = () => {
    quickLookupQuery.value = '';
    quickLookupError.value = '';
    quickLookupHasSearched.value = false;
    quickLookupResults.value = [];
    quickLookupSelectedIndex.value = 0;
    quickLookupLastQuery.value = '';
};

const copyQuickText = async (text, key) => {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(String(text));
        quickCopiedKey.value = key;
        setTimeout(() => {
            if (quickCopiedKey.value === key) quickCopiedKey.value = '';
        }, 1800);
    } catch {}
};

const submitQuickLookup = async () => {
    const q = quickLookupQuery.value.trim();
    if (!q) {
        quickLookupError.value = 'Masukkan username, nama, atau kode pelanggan terlebih dahulu.';
        return;
    }
    quickLookupError.value = '';
    quickLookupLoading.value = true;
    quickLookupHasSearched.value = true;
    quickLookupResultMode.value = quickLookupMode.value;
    quickLookupLastQuery.value = q;
    quickLookupSelectedIndex.value = 0;

    try {
        const { data } = await axios.get('/dashboard/quick-lookup', {
            params: {
                mode: quickLookupMode.value,
                q,
                area_id: props.selectedAreaId,
            },
        });
        quickLookupResults.value = Array.isArray(data?.items) ? data.items : [];
    } catch (err) {
        quickLookupResults.value = [];
        quickLookupError.value = err?.response?.data?.message || 'Gagal memeriksa data. Silakan coba lagi.';
    } finally {
        quickLookupLoading.value = false;
    }
};

const currentPeriodLabel = computed(() => {
    try {
        return new Intl.DateTimeFormat('id-ID', {
            timeZone: 'Asia/Jakarta',
            month: 'long',
            year: 'numeric',
        }).format(new Date());
    } catch {
        return new Date().toISOString().slice(0, 7);
    }
});

// ── Area Filter State & Action ────────────────────
const isFiltering = ref(false);
const isDropdownOpen = ref(false);
const dropdownRef = ref(null);
const searchQuery = ref('');

const currentAreaName = computed(() => {
    if (props.selectedAreaId === 'all') return 'Semua Wilayah';
    const found = props.availableAreas?.find((a) => a.id == props.selectedAreaId);
    return found ? found.name : `Wilayah #${props.selectedAreaId}`;
});

const filteredAreas = computed(() => {
    if (!searchQuery.value) return props.availableAreas || [];
    const q = searchQuery.value.toLowerCase().trim();
    return (props.availableAreas || []).filter(
        (a) => a.name?.toLowerCase().includes(q) || (a.address && a.address.toLowerCase().includes(q))
    );
});

const selectAndClose = (areaId) => {
    isDropdownOpen.value = false;
    searchQuery.value = '';
    changeArea(areaId);
};

const handleClickOutside = (e) => {
    if (dropdownRef.value && !dropdownRef.value.contains(e.target)) {
        isDropdownOpen.value = false;
    }
};

const changeArea = (newAreaId) => {
    if (props.selectedAreaId == newAreaId && !isFiltering.value) return;
    isFiltering.value = true;
    try {
        localStorage.setItem('dashboard_selected_area', String(newAreaId));
    } catch (e) {}

    router.get(
        '/',
        { area_id: newAreaId },
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isFiltering.value = false;
            },
        }
    );
};

const refreshDashboard = () => {
    if (isFiltering.value) return;
    isFiltering.value = true;
    router.get(
        '/',
        { area_id: props.selectedAreaId, refresh: 1 },
        {
            preserveState: true,
            preserveScroll: true,
            onFinish: () => {
                isFiltering.value = false;
            },
        }
    );
};

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
});

// ── Pipeline Tab ──────────────────────────────────
const pipelineTab = ref('terbaru');

const filteredPipeline = computed(() => {
    const list = props.recentCustomers || [];
    if (pipelineTab.value === 'terbaru') return list;
    const statusMap = {
        booking: 'booking',
        survey: 'survey',
        instalasi: 'installing',
        aktivasi: 'menunggu_aktivasi',
    };
    const filterStatus = statusMap[pipelineTab.value];
    return list.filter((c) => c.status === filterStatus);
});

function formatCurrency(val) {
    return Number(val || 0).toLocaleString('id-ID');
}

function formatNumber(val) {
    return Number(val || 0).toLocaleString('id-ID');
}

// ── Donut Chart ───────────────────────────────────
const donutColors = ['#6366f1', '#06b6d4', '#f59e0b', '#10b981', '#94a3b8'];

const totalPackageCustomers = computed(() => props.packageDistribution?.reduce((sum, p) => sum + p.total, 0) || 0);

const othersPackageTotal = computed(() => {
    if (!props.packageDistribution || props.packageDistribution.length <= 4) return 0;
    return props.packageDistribution.slice(4).reduce((sum, p) => sum + p.total, 0);
});

const donutSegments = computed(() => {
    if (!props.packageDistribution?.length || totalPackageCustomers.value === 0) return [];
    const circumference = 2 * Math.PI * 40;
    let offset = 0;
    return props.packageDistribution.slice(0, 5).map((pkg, idx) => {
        const pct = pkg.total / totalPackageCustomers.value;
        const length = pct * circumference;
        const gap = 4;
        const seg = {
            color: donutColors[idx] || donutColors[4],
            dashArray: `${Math.max(0, length - gap)} ${circumference - length + gap}`,
            dashOffset: -offset,
        };
        offset += length;
        return seg;
    });
});

// ── Helpers ───────────────────────────────────────
function getAvatarColor(initial) {
    const colors = {
        A: 'bg-blue-100 text-blue-700', B: 'bg-emerald-100 text-emerald-700', C: 'bg-amber-100 text-amber-700',
        D: 'bg-violet-100 text-violet-700', E: 'bg-rose-100 text-rose-700', F: 'bg-cyan-100 text-cyan-700',
        G: 'bg-indigo-100 text-indigo-700', H: 'bg-pink-100 text-pink-700', I: 'bg-teal-100 text-teal-700',
        J: 'bg-orange-100 text-orange-700', K: 'bg-lime-100 text-lime-700', L: 'bg-sky-100 text-sky-700',
        M: 'bg-fuchsia-100 text-fuchsia-700', N: 'bg-red-100 text-red-700',
    };
    return colors[initial] || 'bg-slate-100 text-slate-700';
}

function getStatusColor(status) {
    const map = {
        booking: 'bg-amber-100 text-amber-700',
        survey: 'bg-cyan-100 text-cyan-700',
        installing: 'bg-indigo-100 text-indigo-700',
        active: 'bg-emerald-100 text-emerald-700',
        menunggu_aktivasi: 'bg-purple-100 text-purple-700',
        suspended: 'bg-orange-100 text-orange-700',
        terminated: 'bg-rose-100 text-rose-700',
    };
    return map[status] || 'bg-slate-100 text-slate-700';
}

function getStatusLabel(status) {
    const map = {
        booking: 'BOOKING', survey: 'SURVEY', installing: 'INSTALASI',
        active: 'AKTIF', menunggu_aktivasi: 'AKTIVASI',
        suspended: 'SUSPENDED', terminated: 'TERMINATED',
    };
    return map[status] || status?.toUpperCase();
}

function getActivityColor(action) {
    if (action?.includes('Login') || action?.includes('login')) return 'bg-emerald-100 text-emerald-600';
    if (action?.includes('ditambahkan') || action?.includes('create') || action?.includes('Tambah')) return 'bg-blue-100 text-blue-600';
    if (action?.includes('diubah') || action?.includes('update') || action?.includes('Ubah')) return 'bg-amber-100 text-amber-600';
    if (action?.includes('dihapus') || action?.includes('delete') || action?.includes('Hapus')) return 'bg-rose-100 text-rose-600';
    return 'bg-slate-100 text-slate-600';
}

function getActivityIcon(action) {
    if (action?.includes('Login') || action?.includes('login')) return 'IN';
    if (action?.includes('ditambahkan') || action?.includes('create') || action?.includes('Tambah')) return '+';
    if (action?.includes('diubah') || action?.includes('update') || action?.includes('Ubah')) return 'ED';
    if (action?.includes('dihapus') || action?.includes('delete') || action?.includes('Hapus')) return 'DEL';
    return 'LOG';
}
</script>
