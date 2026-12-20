<template>
    <AppLayout title="Dashboard" subtitle="Ringkasan statistik jaringan, voucher & pelanggan ISP">
        <!-- ═══ ROW 1: Quick Lookup & Operational Status / Area Filter ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 mb-5">
            <!-- Left: Quick Check Voucher / PPPoE / Pelanggan -->
            <div class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 shadow-xs">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-500/15 text-rose-500 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-white">Cek Cepat Pelanggan / PPP / Voucher</h2>
                    </div>
                    <div class="flex items-center gap-3 text-xs font-medium text-slate-500 dark:text-slate-400">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                            <input v-model="quickLookupMode" type="radio" value="customer" class="w-3.5 h-3.5 text-indigo-600 focus:ring-indigo-500" />
                            <span>Pelanggan / PPPoE</span>
                        </label>
                        <label v-can="'menu_vouchers'" class="inline-flex items-center gap-1.5 cursor-pointer select-none">
                            <input v-model="quickLookupMode" type="radio" value="voucher" class="w-3.5 h-3.5 text-indigo-600 focus:ring-indigo-500" />
                            <span>Voucher</span>
                        </label>
                    </div>
                </div>

                <form @submit.prevent="submitQuickLookup" class="flex items-center gap-2">
                    <div class="relative flex-1">
                        <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                            </svg>
                        </span>
                        <input
                            v-model="quickLookupQuery"
                            type="text"
                            :placeholder="quickLookupMode === 'voucher' ? 'Masukkan kode voucher atau username hotspot...' : 'Masukkan nama, ID pelanggan, nomor WA, atau user PPPoE...'"
                            class="w-full pl-9 pr-3 py-2 text-xs sm:text-sm rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/70 focus:bg-white dark:focus:bg-slate-900 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-500/20 outline-none transition"
                        />
                    </div>
                    <button
                        type="submit"
                        class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 text-rose-600 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30 text-xs font-bold transition shrink-0 cursor-pointer active:scale-95"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <span>Cek</span>
                    </button>
                </form>

                <p v-if="quickLookupError" class="mt-2.5 px-3 py-1.5 rounded-xl bg-rose-50/90 dark:bg-rose-500/10 border border-rose-200/70 dark:border-rose-500/20 text-[11px] font-semibold text-rose-600 dark:text-rose-300 flex items-center gap-1.5">
                    <span>!</span>
                    <span>{{ quickLookupError }}</span>
                </p>
                <p v-else class="mt-2.5 text-[11px] text-slate-400 dark:text-slate-400">
                    Tekan Enter atau klik <strong class="text-slate-600 dark:text-slate-300">Cek</strong> untuk langsung membuka data pelanggan / voucher terkait.
                </p>
            </div>

            <!-- Right: Ringkasan Operasional & Filter Wilayah -->
            <div class="lg:col-span-5 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 shadow-xs flex flex-col justify-between">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl bg-cyan-50 dark:bg-cyan-500/15 text-cyan-600 dark:text-cyan-400 flex items-center justify-center shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                            </svg>
                        </div>
                        <h2 class="text-sm font-bold text-slate-800 dark:text-white">Ruang Kerja &amp; Wilayah</h2>
                    </div>

                    <div class="flex items-center gap-1.5 flex-wrap">
                        <a
                            v-can="'menu_network_map'"
                            href="/network-map"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-cyan-50 hover:bg-cyan-100 dark:bg-cyan-500/15 text-cyan-700 dark:text-cyan-300 border border-cyan-200/70 dark:border-cyan-500/30 text-[11px] font-bold transition"
                        >
                            Peta Jaringan
                        </a>
                        <button
                            type="button"
                            @click="refreshDashboard"
                            :disabled="isFiltering"
                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-sky-50 hover:bg-sky-100 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-500/30 text-[11px] font-bold transition cursor-pointer disabled:opacity-50"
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

        <!-- ═══ ROW 2: 3-Column Hero Banner + Kapasitas Sistem + Realtime ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-5">
            <!-- Col 1: Gradient Welcome Hero Card -->
            <div class="dash-hero-banner rounded-2xl p-5 sm:p-6 relative overflow-hidden flex flex-col justify-between min-h-[215px]">
                <div class="relative z-10 max-w-[70%]">
                    <p class="text-base sm:text-lg font-extrabold leading-snug tracking-tight">
                        Welcome to {{ $page.props.current_company?.name || $page.props.company_name || 'VIRUZS GLOBAL CONNECTION' }}
                    </p>
                    <p class="dash-hero-muted text-xs font-medium mt-1.5 flex items-center gap-1.5">
                        <span>Omset Billing Bulan Ini</span>
                    </p>
                    <p class="text-2xl sm:text-3xl font-extrabold mt-1 tabular-nums tracking-tight">
                        Rp {{ formatCurrency(monthlyRevenue || realtimeStats?.billing_month_revenue || 0) }}
                    </p>
                </div>

                <div class="relative z-10 flex flex-wrap items-center gap-2 mt-4">
                    <a v-can="'menu_customers_booking'" href="/customers/booking" class="dash-hero-pill inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] font-bold">
                        <span>+ Booking</span>
                    </a>
                    <a v-can="'menu_vouchers'" href="/vouchers" class="dash-hero-pill inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] font-bold">
                        <span>+ Voucher</span>
                    </a>
                    <a v-can="'menu_invoices'" href="/invoices" class="dash-hero-pill inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-[11px] font-bold">
                        <span>+ Billing</span>
                    </a>
                </div>

                <!-- Clean Geometric Signal & Network Accent SVG -->
                <svg class="absolute -right-2 bottom-0 w-36 h-36 opacity-90 pointer-events-none select-none" viewBox="0 0 180 180" fill="none" aria-hidden="true">
                    <circle cx="128" cy="52" r="46" fill="white" fill-opacity="0.10"/>
                    <circle cx="136" cy="134" r="56" fill="white" fill-opacity="0.08"/>
                    <rect x="66" y="76" width="84" height="58" rx="12" fill="white" fill-opacity="0.18" stroke="white" stroke-opacity="0.35" stroke-width="1.5"/>
                    <rect x="76" y="88" width="42" height="6" rx="3" fill="white" fill-opacity="0.8"/>
                    <rect x="76" y="100" width="60" height="5" rx="2.5" fill="white" fill-opacity="0.45"/>
                    <rect x="76" y="111" width="32" height="12" rx="6" fill="white" fill-opacity="0.85"/>
                    <circle cx="130" cy="48" r="14" fill="white" fill-opacity="0.22" stroke="white" stroke-opacity="0.5" stroke-width="1.5"/>
                    <path d="M124 48l4 4 8-8" stroke="white" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>

            <!-- Col 2: Kapasitas Sistem -->
            <div v-can="'dashboard_card_infra'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">Kapasitas Sistem</h3>
                    <a href="/network/capacity-monitoring" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Detail →</a>
                </div>

                <div class="space-y-3.5">
                    <!-- Metric 1: Port ODP -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-500 block">Port ODP Terpakai</span>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(realtimeStats?.odp_ports_used || 0) }}/{{ formatNumber(realtimeStats?.odp_ports_total || 0) }}
                                </span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 tabular-nums">
                                {{ odpUsagePct }}%
                            </span>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-indigo" :style="{ width: Math.max(odpUsagePct, odpUsagePct > 0 ? 12 : 0) + '%' }">
                                <span v-if="odpUsagePct >= 10">{{ odpUsagePct }}%</span>
                            </div>
                        </div>
                    </div>

                    <!-- Metric 2: Voucher Expired -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <div class="flex items-center gap-1.5">
                                    <span class="text-[11px] font-semibold text-slate-500">Voucher Expired</span>
                                    <span class="px-1.5 py-0.2 rounded text-[9.5px] font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300">
                                        Stok {{ formatNumber(voucherStats?.stock_available || 0) }}
                                    </span>
                                </div>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(voucherStats?.expired_count || 0) }}/{{ formatNumber(voucherStats?.total_vouchers || 0) }}
                                </span>
                            </div>
                            <a v-can="'menu_vouchers'" href="/vouchers/expired" class="w-7 h-7 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 text-rose-500 flex items-center justify-center transition" title="Lihat Voucher Expired">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                </svg>
                            </a>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-rose" :style="{ width: Math.max(voucherExpiredPct, voucherExpiredPct > 0 ? 12 : 0) + '%' }">
                                <span v-if="voucherExpiredPct >= 10">{{ voucherExpiredPct }}%</span>
                            </div>
                        </div>
                    </div>

                    <!-- Metric 3: Router / NAS Aktif -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-500 block">Router / NAS</span>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(realtimeStats?.nas_active || 0) }}/{{ formatNumber(realtimeStats?.nas_total || 0) }}
                                </span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 tabular-nums">
                                {{ nasActivePct }}%
                            </span>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-emerald" :style="{ width: Math.max(nasActivePct, nasActivePct > 0 ? 12 : 0) + '%' }">
                                <span v-if="nasActivePct >= 10">{{ nasActivePct }}%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Col 3: Realtime (RADIUS Online & Billing Isolir) -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs flex flex-col justify-between">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">Realtime</h3>
                    <a v-can="'menu_radius_online_users'" href="/radius/online-users" class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Monitor →</a>
                </div>

                <div class="space-y-3.5">
                    <!-- Metric 1: Real Online -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-500 block">Real Online</span>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(realtimeStats?.online_total || 0) }}/{{ formatNumber(onlineCapacityTarget) }}
                                </span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 tabular-nums">
                                Aktif {{ formatNumber(customerStats?.total_active || 0) }}
                            </span>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-indigo" :style="{ width: Math.max(onlineRatioPct, (realtimeStats?.online_total || 0) > 0 ? 14 : 0) + '%' }">
                                <span v-if="(realtimeStats?.online_total || 0) > 0">{{ formatNumber(realtimeStats?.online_total || 0) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Metric 2: Online Voucher / PPPoE -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-500 block">
                                    Online: <span class="text-emerald-600 font-bold">Voucher</span> / <span class="text-cyan-600 font-bold">PPPoE</span>
                                </span>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(realtimeStats?.online_voucher || 0) }}/{{ formatNumber(realtimeStats?.online_pppoe || 0) }}
                                </span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 tabular-nums">
                                {{ formatNumber((customerStats?.total_booking || 0) + (customerStats?.total_survey || 0) + (customerStats?.total_installing || 0)) }} PSB
                            </span>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-cyan" :style="{ width: Math.max(pppoeOnlinePct, (realtimeStats?.online_pppoe || 0) > 0 ? 14 : 0) + '%' }">
                                <span v-if="(realtimeStats?.online_pppoe || 0) > 0">{{ formatNumber(realtimeStats?.online_pppoe || 0) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Metric 3: Billing Unpaid / Isolir -->
                    <div>
                        <div class="flex items-center justify-between text-xs mb-1">
                            <div>
                                <span class="text-[11px] font-semibold text-slate-500 block">
                                    Billing: <span class="text-amber-600 font-bold">UNPAID</span> / <span class="text-rose-600 font-bold">ISOLIR</span>
                                </span>
                                <span class="text-sm font-extrabold text-slate-900 dark:text-white tabular-nums">
                                    {{ formatNumber(invoiceStats?.unpaid_this_month || 0) }}/{{ formatNumber(realtimeStats?.isolated_count || 0) }}
                                </span>
                            </div>
                            <div class="flex items-center gap-1">
                                <a href="/invoices?tab=belum_bayar" class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70">Unpaid</a>
                                <a href="/customers/isolir" class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-300 border border-rose-200/70">Isolir</a>
                            </div>
                        </div>
                        <div class="dash-stripe-track">
                            <div class="dash-stripe-fill dash-stripe-rose" :style="{ width: Math.max(unpaidRatioPct, ((invoiceStats?.unpaid_this_month || 0) + (realtimeStats?.isolated_count || 0)) > 0 ? 14 : 0) + '%' }">
                                <span v-if="(invoiceStats?.unpaid_this_month || 0) > 0">{{ formatNumber(invoiceStats?.unpaid_this_month || 0) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ ROW 3: Split Summary Cards — Voucher & Billing ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-5">
            <!-- Left: Voucher Card -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">Voucher</h3>
                    <a v-can="'menu_vouchers'" href="/vouchers" class="w-8 h-8 rounded-xl bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 flex items-center justify-center transition" title="Kelola Voucher">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                        </svg>
                    </a>
                </div>

                <div class="flex items-end justify-between pb-3.5 mb-3.5 border-b border-slate-100 dark:border-slate-800">
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400">Stok Voucher Tersedia</p>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white tabular-nums mt-0.5">{{ formatNumber(voucherStats?.stock_available || 0) }}</p>
                    </div>
                    <span class="text-xs font-semibold text-slate-400">Total {{ formatNumber(voucherStats?.total_vouchers || 0) }} Qty</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mb-2.5">
                    <div class="dash-pastel-tile dash-tile-amber">
                        <p class="text-[11px] font-semibold text-amber-700 dark:text-amber-300">Voucher Tercetak Hari Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(voucherStats?.printed_today || 0) }}</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-rose">
                        <p class="text-[11px] font-semibold text-rose-700 dark:text-rose-300">Voucher Aktif Hari Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(voucherStats?.active_today || 0) }}</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-emerald">
                        <p class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">Pendapatan Hari Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ formatCurrency(voucherStats?.revenue_today || 0) }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div class="dash-pastel-tile dash-tile-indigo">
                        <p class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">Voucher Aktif Bulan Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(voucherStats?.active_month || 0) }} Qty</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-sky">
                        <p class="text-[11px] font-semibold text-sky-700 dark:text-sky-300">Pendapatan Voucher Bulan Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ formatCurrency(voucherStats?.revenue_month || 0) }}</p>
                    </div>
                </div>
            </div>

            <!-- Right: Billing Card -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">Billing</h3>
                    <a v-can="'menu_invoices'" href="/invoices" class="w-8 h-8 rounded-xl bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 flex items-center justify-center transition" title="Kelola Invoice & Tagihan">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                        </svg>
                    </a>
                </div>

                <div class="flex items-end justify-between pb-3.5 mb-3.5 border-b border-slate-100 dark:border-slate-800">
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400">Total Data Pelanggan Aktif</p>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white tabular-nums mt-0.5">{{ formatNumber(customerStats?.total_active || 0) }}</p>
                    </div>
                    <span class="text-xs font-semibold text-slate-400">dari {{ formatNumber(customerStats?.total_all || 0) }} terdaftar</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mb-2.5">
                    <div class="dash-pastel-tile dash-tile-amber">
                        <p class="text-[11px] font-semibold text-amber-700 dark:text-amber-300">Pelanggan Baru Bulan Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(newCustomersThisMonth || 0) }}</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-rose">
                        <p class="text-[11px] font-semibold text-rose-700 dark:text-rose-300">Transaksi Bayar Hari Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(realtimeStats?.billing_today_count || 0) }}</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-emerald">
                        <p class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-300">Pendapatan Billing Hari Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ formatCurrency(realtimeStats?.billing_today_revenue || 0) }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                    <div class="dash-pastel-tile dash-tile-indigo">
                        <p class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">Tagihan Lunas Bulan Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">{{ formatNumber(invoiceStats?.paid_this_month || 0) }} Invoice</p>
                    </div>
                    <div class="dash-pastel-tile dash-tile-sky">
                        <p class="text-[11px] font-semibold text-sky-700 dark:text-sky-300">Pendapatan Billing Bulan Ini</p>
                        <p class="text-base font-extrabold text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ formatCurrency(monthlyRevenue || realtimeStats?.billing_month_revenue || 0) }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ ROW 4: Dual Modern Profit Charts (Voucher & Billing) ═══ -->
        <div v-can="'dashboard_view_charts'" class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-6">
            <!-- Left Chart: Grafik Profit Voucher 14 Hari Terakhir -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 dark:text-white">Grafik Profit Voucher (14 Hari)</h3>
                        <p class="text-[11px] text-slate-400">Tren penjualan voucher aktif harian</p>
                    </div>
                    <span class="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 text-xs font-extrabold tabular-nums">
                        Rp {{ formatCurrency(voucherChartTotal) }}
                    </span>
                </div>
                <div class="h-44 flex items-end gap-1.5 pt-4 px-1">
                    <div
                        v-for="(bar, idx) in voucherDailyBars"
                        :key="idx"
                        class="flex-1 flex flex-col items-center justify-end h-full group relative"
                    >
                        <div class="opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none absolute -top-8 bg-slate-900 text-white text-[10px] font-bold px-2 py-1 rounded-md whitespace-nowrap z-20 shadow-md">
                            {{ bar.label }}: Rp {{ formatCurrency(bar.total) }} ({{ bar.qty }})
                        </div>
                        <div class="w-full flex items-end justify-center flex-1">
                            <div
                                class="w-full max-w-[26px] rounded-t-lg bg-gradient-to-t from-indigo-600 to-sky-400 group-hover:from-indigo-500 group-hover:to-cyan-300 transition-all duration-300"
                                :style="{ height: bar.heightPct + '%' }"
                            ></div>
                        </div>
                        <span class="text-[9px] font-semibold text-slate-400 mt-1.5 truncate w-full text-center">{{ bar.shortLabel }}</span>
                    </div>
                </div>
            </div>

            <!-- Right Chart: Grafik Profit Billing -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-5 shadow-xs">
                <div class="flex items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="text-sm font-bold text-slate-800 dark:text-white">
                            {{ billingChartMode === 'daily' ? 'Grafik Profit Billing (14 Hari)' : 'Grafik Pendapatan Billing (6 Bulan)' }}
                        </h3>
                        <p class="text-[11px] text-slate-400">Pembayaran pelanggan terverifikasi</p>
                    </div>
                    <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-0.5 rounded-lg text-[10.5px] font-bold">
                        <button
                            type="button"
                            @click="billingChartMode = 'daily'"
                            class="px-2 py-1 rounded-md transition cursor-pointer"
                            :class="billingChartMode === 'daily' ? 'bg-white dark:bg-slate-700 text-indigo-600 dark:text-indigo-300 shadow-2xs' : 'text-slate-500'"
                        >
                            Harian
                        </button>
                        <button
                            type="button"
                            @click="billingChartMode = 'monthly'"
                            class="px-2 py-1 rounded-md transition cursor-pointer"
                            :class="billingChartMode === 'monthly' ? 'bg-white dark:bg-slate-700 text-indigo-600 dark:text-indigo-300 shadow-2xs' : 'text-slate-500'"
                        >
                            6 Bulan
                        </button>
                    </div>
                </div>
                <div class="h-44 flex items-end gap-1.5 pt-4 px-1">
                    <div
                        v-for="(bar, idx) in activeBillingBars"
                        :key="idx"
                        class="flex-1 flex flex-col items-center justify-end h-full group relative"
                    >
                        <div class="opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none absolute -top-8 bg-slate-900 text-white text-[10px] font-bold px-2 py-1 rounded-md whitespace-nowrap z-20 shadow-md">
                            {{ bar.label }}: Rp {{ formatCurrency(bar.total) }}
                        </div>
                        <div class="w-full flex items-end justify-center flex-1">
                            <div
                                class="w-full max-w-[34px] rounded-t-lg bg-gradient-to-t from-emerald-600 to-teal-400 group-hover:from-emerald-500 group-hover:to-emerald-300 transition-all duration-300"
                                :style="{ height: bar.heightPct + '%' }"
                            ></div>
                        </div>
                        <span class="text-[9px] font-semibold text-slate-400 mt-1.5 truncate w-full text-center">{{ bar.shortLabel }}</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ Presensi Reguler Staf Widget (Tetap Utuh) ═══ -->
        <DashboardAttendanceWidget
            v-if="!['customer', 'reseller', 'toko', 'demo'].includes(String($page.props.auth?.user?.role || '').toLowerCase())"
            :attendance-data="attendanceData"
            class="mb-6"
        />

        <!-- ═══ Evaluasi Pelanggaran Presensi, Absen Terburuk & Potongan Denda (Tetap Utuh) ═══ -->
        <DashboardWorstAttendanceWidget
            v-if="!['customer', 'reseller', 'toko', 'demo'].includes(String($page.props.auth?.user?.role || '').toLowerCase())"
            :data="worstAttendanceData"
            :worst-month="worstMonth"
            :selected-area-id="selectedAreaId"
            :available-areas="availableAreas"
            class="mb-6"
        />

        <!-- ═══ Pencarian Cepat Pelanggan & Foto Rumah (Tetap Utuh) ═══ -->
        <CustomerSearchWidget class="mb-6" :initial-area-id="selectedAreaId" :available-areas="availableAreas" />

        <!-- ═══ Stat Cards Operasional (6 Kartu — Tetap Utuh) ═══ -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-4 mb-6">
            <!-- 1. Pelanggan Aktif -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-blue-50 dark:bg-blue-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Pelanggan Aktif</p>
                        </div>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-2 tabular-nums">{{ customerStats?.total_active || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">Total {{ customerStats?.total_all || 0 }} terdaftar</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-emerald-600 bg-emerald-50 dark:bg-emerald-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_all || 0) > 0 ? Math.round((customerStats?.total_active || 0) / customerStats.total_all * 100) : 0 }}%
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Berlangganan</span>
                    <a href="/customers" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Semua →</a>
                </div>
            </div>

            <!-- 2. Jatuh Tempo -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-amber-50 dark:bg-amber-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Jatuh Tempo</p>
                        </div>
                        <p class="text-2xl font-extrabold text-amber-600 mt-2 tabular-nums">{{ customerStats?.total_overdue ?? (billingStats?.overdue_customers || 0) }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">{{ customerStats?.total_overdue_invoices ?? (billingStats?.overdue_invoices || 0) }} Tagihan</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-amber-700 bg-amber-50 dark:bg-amber-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_overdue_amount ?? billingStats?.overdue_amount) > 0 ? 'Rp ' + formatCurrency(customerStats?.total_overdue_amount ?? billingStats?.overdue_amount) : 'Aman' }}
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Tertunda</span>
                    <a href="/invoices?tab=jatuh_tempo" class="font-bold text-amber-600 hover:underline">Lihat →</a>
                </div>
            </div>

            <!-- 3. Stop Permanen -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Stop Permanen</p>
                        </div>
                        <p class="text-2xl font-extrabold text-rose-600 mt-2 tabular-nums">{{ customerStats?.total_terminated || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">Berhenti / Cabut</p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-rose-700 bg-rose-50 dark:bg-rose-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_all || 0) > 0 ? Math.round((customerStats?.total_terminated || 0) / customerStats.total_all * 100) : 0 }}%
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Berhenti</span>
                    <a href="/customers/terminated" class="font-bold text-rose-600 hover:underline">Data →</a>
                </div>
            </div>

            <!-- 4. Antrean PSB -->
            <div v-can="'dashboard_card_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6m5 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Antrean PSB</p>
                        </div>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {{ (customerStats?.total_booking || 0) + (customerStats?.total_survey || 0) + (customerStats?.total_installing || 0) + (customerStats?.total_activation || 0) }}
                        </p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            {{ customerStats?.total_installing || 0 }} Pasang · {{ customerStats?.total_survey || 0 }} Survey
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-indigo-700 bg-indigo-50 dark:bg-indigo-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ (customerStats?.total_activation || 0) > 0 ? (customerStats.total_activation + ' Aktif') : 'PSB' }}
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Instalasi</span>
                    <a href="/customers/installed" class="font-bold text-indigo-600 dark:text-indigo-400 hover:underline">Antrean →</a>
                </div>
            </div>

            <!-- 5. Tiket Gangguan -->
            <div v-can="'dashboard_card_tickets'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-orange-50 dark:bg-orange-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-orange-600 dark:text-orange-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Tiket Gangguan</p>
                        </div>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-2 tabular-nums">
                            {{ (ticketStats?.open || 0) + (ticketStats?.in_progress || 0) }}
                        </p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            {{ ticketStats?.open || 0 }} Antre · {{ ticketStats?.in_progress || 0 }} Proses
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-emerald-700 bg-emerald-50 dark:bg-emerald-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ ticketStats?.resolved_today || 0 }} Selesai
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Support</span>
                    <a href="/tickets" class="font-bold text-orange-600 hover:underline">Kelola →</a>
                </div>
            </div>

            <!-- 6. Infrastruktur ODP & FTTH -->
            <div v-can="'dashboard_card_infra'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-4 sm:p-5 hover:shadow-md transition-shadow">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-500 truncate">Infrastruktur ODP</p>
                        </div>
                        <p class="text-2xl font-extrabold text-slate-900 dark:text-white mt-2 tabular-nums">{{ infraStats?.odp_total || 0 }}</p>
                        <p class="text-[11px] text-slate-500 mt-1 truncate">
                            {{ infraStats?.odp_active || 0 }} ODP · {{ infraStats?.ont_total || 0 }} ONT
                        </p>
                    </div>
                    <span class="inline-flex items-center text-[10px] font-bold text-sky-700 bg-sky-50 dark:bg-sky-500/15 px-2 py-0.5 rounded-lg shrink-0">
                        {{ infraStats?.olt_total || 0 }} OLT
                    </span>
                </div>
                <div class="mt-3 flex items-center justify-between pt-2 border-t border-slate-100 dark:border-slate-800 text-[11px]">
                    <span class="text-slate-400 font-medium">Topologi</span>
                    <a href="/network/capacity-monitoring" class="font-bold text-emerald-600 hover:underline">Port →</a>
                </div>
            </div>
        </div>

        <!-- ═══ Pipeline Pelanggan (Tetap Utuh) ═══ -->
        <div v-can="'dashboard_view_stats'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6 mb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                    Pipeline Pelanggan
                </h3>
                <a href="/customers" class="text-xs text-indigo-600 dark:text-indigo-400 hover:underline font-bold">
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
                <button v-can="'menu_customers_survey'" @click="pipelineTab = 'survey'"
                    :class="pipelineTab === 'survey' ? 'bg-cyan-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Survey <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'survey' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_survey || 0 }}</span>
                </button>
                <button v-can="'menu_customers_installed'" @click="pipelineTab = 'instalasi'"
                    :class="pipelineTab === 'instalasi' ? 'bg-indigo-500 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200'"
                    class="px-3 py-1.5 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Instalasi <span class="ml-1 px-1.5 py-0.5 rounded-md text-[10px]" :class="pipelineTab === 'instalasi' ? 'bg-white/20' : 'bg-slate-200 dark:bg-slate-700'">{{ customerStats?.total_installing || 0 }}</span>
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
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <svg class="w-5 h-5 text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Aktivitas Terbaru
                    </h3>
                    <span class="text-xs text-slate-400 font-medium">Hari Ini</span>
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
            <div v-can="'dashboard_view_charts'" class="bg-white dark:bg-slate-900 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-5 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <svg class="w-5 h-5 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/></svg>
                        Distribusi Paket Pelanggan
                    </h3>
                    <span class="text-xs text-slate-400 font-medium">Berdasarkan Paket</span>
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
                            <div class="dash-pastel-tile dash-tile-emerald">
                                <span class="text-[10px] font-bold text-emerald-600 uppercase">ODP</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">{{ selectedAreaDetail.total_odp }}</div>
                            </div>
                            <div class="dash-pastel-tile dash-tile-violet">
                                <span class="text-[10px] font-bold text-violet-600 uppercase">ODC</span>
                                <div class="text-lg font-extrabold text-slate-900 dark:text-white mt-0.5">{{ selectedAreaDetail.total_odc }}</div>
                            </div>
                            <div class="dash-pastel-tile dash-tile-amber">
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
                        <h3 class="text-sm sm:text-base font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <svg class="w-5 h-5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                            Top 5 Area Pelanggan
                        </h3>
                        <span class="text-[11px] text-slate-400 font-medium">Klik untuk filter</span>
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
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import DashboardAttendanceWidget from '@/Components/Attendance/DashboardAttendanceWidget.vue';
import DashboardWorstAttendanceWidget from '@/Components/Attendance/DashboardWorstAttendanceWidget.vue';
import CustomerSearchWidget from '@/Components/Dashboard/CustomerSearchWidget.vue';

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

// ── Quick Lookup Bar ──────────────────────────────
const quickLookupMode = ref('customer');
const quickLookupQuery = ref('');
const quickLookupError = ref('');

const submitQuickLookup = () => {
    const q = quickLookupQuery.value.trim();
    if (!q) {
        quickLookupError.value = 'Masukkan username, nama, atau kode pelanggan terlebih dahulu.';
        return;
    }
    quickLookupError.value = '';
    const targetUrl = quickLookupMode.value === 'voucher' ? '/vouchers' : '/customers';
    router.get(targetUrl, { search: q });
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

// ── Progress Percentages (Kapasitas Sistem & Realtime) ──
const clampPct = (val) => Math.max(0, Math.min(100, Math.round(val * 10) / 10));

const odpUsagePct = computed(() => {
    const total = Number(props.realtimeStats?.odp_ports_total || 0);
    const used = Number(props.realtimeStats?.odp_ports_used || 0);
    return total > 0 ? clampPct((used / total) * 100) : 0;
});

const voucherExpiredPct = computed(() => {
    const total = Number(props.voucherStats?.total_vouchers || 0);
    const expired = Number(props.voucherStats?.expired_count || 0);
    return total > 0 ? clampPct((expired / total) * 100) : 0;
});

const nasActivePct = computed(() => {
    const total = Number(props.realtimeStats?.nas_total || 0);
    const active = Number(props.realtimeStats?.nas_active || 0);
    return total > 0 ? clampPct((active / total) * 100) : 0;
});

const onlineCapacityTarget = computed(() => {
    const activeCust = Number(props.customerStats?.total_active || 0);
    const onlineNow = Number(props.realtimeStats?.online_total || 0);
    return Math.max(activeCust, onlineNow, 1);
});

const onlineRatioPct = computed(() => {
    const online = Number(props.realtimeStats?.online_total || 0);
    return clampPct((online / onlineCapacityTarget.value) * 100);
});

const pppoeOnlinePct = computed(() => {
    const total = Number(props.realtimeStats?.online_total || 0);
    const pppoe = Number(props.realtimeStats?.online_pppoe || 0);
    return total > 0 ? clampPct((pppoe / total) * 100) : 0;
});

const unpaidRatioPct = computed(() => {
    const unpaid = Number(props.invoiceStats?.unpaid_this_month || 0);
    const paid = Number(props.invoiceStats?.paid_this_month || 0);
    const total = unpaid + paid;
    return total > 0 ? clampPct((unpaid / total) * 100) : 0;
});

// ── Charts (Voucher Daily & Billing Daily/Monthly) ──
const billingChartMode = ref('daily');
const monthShortNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agt', 'Sep', 'Okt', 'Nov', 'Des'];

const voucherDailyBars = computed(() => {
    const list = props.voucherStats?.daily_chart || [];
    const maxVal = Math.max(...list.map((i) => Number(i.total || 0)), 1);
    return list.map((item) => ({
        label: item.label,
        shortLabel: (item.label || '').split(' ')[0],
        qty: item.qty || 0,
        total: Number(item.total || 0),
        heightPct: item.total > 0 ? Math.max(8, Math.round((Number(item.total) / maxVal) * 100)) : 3,
    }));
});

const voucherChartTotal = computed(() =>
    (props.voucherStats?.daily_chart || []).reduce((acc, i) => acc + Number(i.total || 0), 0)
);

const activeBillingBars = computed(() => {
    if (billingChartMode.value === 'monthly') {
        const list = props.revenueChart || [];
        const maxVal = Math.max(...list.map((i) => Number(i.total || 0)), 1);
        return list.map((item) => {
            const mIdx = Math.max(0, Math.min(11, Number(item.period_month || 1) - 1));
            const label = `${monthShortNames[mIdx]} ${item.period_year}`;
            return {
                label,
                shortLabel: monthShortNames[mIdx],
                total: Number(item.total || 0),
                heightPct: item.total > 0 ? Math.max(8, Math.round((Number(item.total) / maxVal) * 100)) : 3,
            };
        });
    }

    const list = props.realtimeStats?.billing_daily_chart || [];
    const maxVal = Math.max(...list.map((i) => Number(i.total || 0)), 1);
    return list.map((item) => ({
        label: item.label,
        shortLabel: (item.label || '').split(' ')[0],
        total: Number(item.total || 0),
        heightPct: item.total > 0 ? Math.max(8, Math.round((Number(item.total) / maxVal) * 100)) : 3,
    }));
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
