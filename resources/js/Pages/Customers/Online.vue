<template>
    <AppLayout title="Status Koneksi Pelanggan" subtitle="Pusat Kendali & Monitoring Real-Time Sesi Konektivitas Pelanggan (PPPoE & Hotspot)">
        <!-- Top Executive NOC Bar: Status & Auto-Refresh Controls -->
        <div class="mb-3 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 px-3.5 py-2 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-2.5">
            <div class="flex items-center gap-2 flex-wrap min-w-0">
                <span :class="[
                    'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-extrabold border transition-colors',
                    (stats.online > 0 || (stats.isolir_online ?? 0) > 0)
                        ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200/90 dark:border-emerald-800'
                        : 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200/90 dark:border-amber-800'
                ]">
                    <span class="relative flex h-2 w-2">
                        <span v-if="stats.online > 0 || (stats.isolir_online ?? 0) > 0" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span :class="['relative inline-flex rounded-full h-2 w-2', (stats.online > 0 || (stats.isolir_online ?? 0) > 0) ? 'bg-emerald-500' : 'bg-amber-500']"></span>
                    </span>
                    <span>
                        {{ (stats.online > 0 || (stats.isolir_online ?? 0) > 0)
                            ? `RADIUS NOC LIVE (${stats.online} AKTIF${(stats.isolir_online ?? 0) > 0 ? ` • ${stats.isolir_online} ISOLIR` : ''})`
                            : 'RADIUS STANDBY' }}
                    </span>
                </span>
                <span class="text-xs text-slate-300 dark:text-slate-600 hidden sm:inline">|</span>
                <span class="text-[11.5px] text-slate-500 dark:text-slate-400 font-medium">
                    Kesehatan Jaringan: 
                    <strong class="tabular-nums" :class="stats.health_rate >= 80 ? 'text-emerald-600 dark:text-emerald-400' : (stats.health_rate >= 50 ? 'text-amber-600 dark:text-amber-400' : 'text-rose-600 dark:text-rose-400')">
                        {{ stats.health_rate }}%
                    </strong>
                </span>
            </div>

            <!-- Bulk Offline WA, Bulk Kick, Auto Refresh & Manual Reload -->
            <div class="flex items-center flex-wrap gap-1.5 self-start md:self-auto shrink-0">
                <button
                    id="btn-open-bulk-offline-wa"
                    type="button"
                    @click="openBulkWaModal()"
                    :disabled="stats.offline === 0 && selectedOfflineWaRows.length === 0"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow-2xs transition-all disabled:opacity-45 disabled:cursor-not-allowed focus:outline-none focus:ring-0 select-none cursor-pointer active:scale-95"
                    title="Kirim WhatsApp Massal ke Pelanggan Offline (Anti-Banned & Live Re-Check)"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.1" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                    </svg>
                    <span>WA Offline</span>
                    <span
                        v-if="selectedOfflineWaRows.length > 0"
                        class="ml-0.5 px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-white/25 text-white leading-none tabular-nums"
                    >
                        {{ selectedOfflineWaRows.length }}
                    </span>
                    <span
                        v-else-if="stats.offline > 0"
                        class="ml-0.5 px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-white/20 text-white leading-none tabular-nums"
                    >
                        {{ stats.offline }}
                    </span>
                </button>

                <button
                    v-if="canKick"
                    id="btn-open-bulk-kick"
                    type="button"
                    @click="openBulkKickModal()"
                    :disabled="(stats.online + (stats.isolir_online ?? 0)) === 0 && selectedRowsList.length === 0"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 shadow-2xs transition-all disabled:opacity-45 disabled:cursor-not-allowed focus:outline-none focus:ring-0 select-none cursor-pointer active:scale-95"
                    title="Buka Pusat Kendali Kick Massal Cerdas"
                >
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                    <span>Kick Massal</span>
                    <span
                        v-if="selectedRowsList.length > 0"
                        class="ml-0.5 px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-white/25 text-white leading-none"
                    >
                        {{ selectedRowsList.length }}
                    </span>
                </button>

                <button
                    type="button"
                    @click="toggleAutoRefresh"
                    :class="[
                        'inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold border transition-all duration-200 shadow-2xs focus:outline-none focus:ring-0 select-none cursor-pointer',
                        autoRefreshEnabled && !autoRefreshPaused
                            ? 'bg-emerald-50 dark:bg-emerald-950/60 border-emerald-300/90 dark:border-emerald-700 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60'
                            : (autoRefreshEnabled && autoRefreshPaused
                                ? 'bg-amber-50 dark:bg-amber-950/60 border-amber-300 dark:border-amber-700 text-amber-700 dark:text-amber-300'
                                : 'bg-white dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700')
                    ]"
                    :title="autoRefreshPaused ? 'Auto refresh dijeda sementara saat memilih / kick massal' : (autoRefreshEnabled ? 'Klik untuk mematikan auto refresh' : 'Klik untuk mengaktifkan auto refresh tiap 30 detik')"
                >
                    <span v-if="autoRefreshEnabled && !autoRefreshPaused" class="relative flex h-2 w-2">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                    </span>
                    <span v-else-if="autoRefreshEnabled && autoRefreshPaused" class="w-2 h-2 rounded-full bg-amber-500"></span>
                    <span v-else class="w-2 h-2 rounded-full bg-slate-400"></span>
                    <span class="tabular-nums">
                        {{ !autoRefreshEnabled ? 'Auto: Off' : (autoRefreshPaused ? 'Auto NOC (Dijeda)' : `Auto NOC (${countdown}s)`) }}
                    </span>
                </button>

                <button
                    id="btn-refresh-connections"
                    type="button"
                    @click="refreshData(false)"
                    :disabled="refreshing"
                    class="bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white font-bold text-xs py-1.5 px-2.5 rounded-xl shadow-2xs flex items-center gap-1.5 transition-all disabled:opacity-50 focus:outline-none focus:ring-0 select-none cursor-pointer active:scale-95"
                >
                    <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': refreshing }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>{{ refreshing ? 'Sinkron...' : 'Refresh' }}</span>
                </button>
            </div>
        </div>

        <!-- 5 Interactive Horizontal Split-Rail Telemetry KPI Tiles -->
        <div v-can="'customers_card_summary'" class="ws-kpi-compact grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 mb-3">
            <!-- Card 1: Status Online -->
            <div
                @click="filterCardStatus('online')"
                :class="[
                    'group relative rounded-xl px-3 py-2 border transition-all duration-200 cursor-pointer overflow-hidden flex items-center gap-2.5 select-none',
                    filterStatus === 'online'
                        ? 'bg-emerald-50/85 dark:bg-emerald-950/50 border-emerald-400 dark:border-emerald-500 ring-2 ring-emerald-500/30 shadow-sm'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 dark:hover:border-emerald-600 shadow-2xs hover:shadow-sm'
                ]"
            >
                <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-400 to-teal-500 shrink-0 transition-all"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] uppercase tracking-wider font-bold text-emerald-700 dark:text-emerald-400 leading-none flex items-center gap-1 truncate">
                            <span class="relative flex h-1.5 w-1.5 shrink-0">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-1.5 w-1.5 bg-emerald-500"></span>
                            </span>
                            Online
                        </span>
                        <span class="w-6 h-6 rounded-lg bg-emerald-50 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                        </span>
                    </div>
                    <div class="flex items-baseline gap-1 mt-0.5">
                        <span class="text-[17px] sm:text-[18px] font-black text-emerald-700 dark:text-emerald-300 tracking-tight leading-tight tabular-nums">{{ stats.online }}</span>
                        <span class="text-[10px] font-semibold text-emerald-600/80 dark:text-emerald-500">sesi</span>
                    </div>
                    <div class="text-[9.5px] text-emerald-700/85 dark:text-emerald-400 font-medium truncate leading-tight mt-0.5">
                        {{ stats.health_rate }}% Aktif
                        <span v-if="(stats.isolir_online ?? 0) > 0" class="text-amber-600 dark:text-amber-400 font-bold">• +{{ stats.isolir_online }} isolir</span>
                    </div>
                </div>
                <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
            </div>

            <!-- Card 2: Status Offline -->
            <div
                @click="filterCardStatus('offline')"
                :class="[
                    'group relative rounded-xl px-3 py-2 border transition-all duration-200 cursor-pointer overflow-hidden flex items-center gap-2.5 select-none',
                    filterStatus === 'offline'
                        ? 'bg-rose-50/85 dark:bg-rose-950/50 border-rose-400 dark:border-rose-500 ring-2 ring-rose-500/30 shadow-sm'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-rose-300 dark:hover:border-rose-600 shadow-2xs hover:shadow-sm'
                ]"
            >
                <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-rose-500 to-red-600 shrink-0 transition-all"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] uppercase tracking-wider font-bold text-rose-700 dark:text-rose-400 leading-none truncate">Offline</span>
                        <span class="w-6 h-6 rounded-lg bg-rose-50 dark:bg-rose-950/70 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243 4.243a9 9 0 01-12.728 0m0 0l2.829-2.829m-2.829 2.829L3 21m2.828-5.657a5 5 0 010-7.072m0 0l2.829 2.829m0 0l4.242 4.243"/></svg>
                        </span>
                    </div>
                    <div class="flex items-baseline gap-1 mt-0.5">
                        <span class="text-[17px] sm:text-[18px] font-black text-rose-700 dark:text-rose-300 tracking-tight leading-tight tabular-nums">{{ stats.offline }}</span>
                        <span class="text-[10px] font-semibold text-rose-600/80 dark:text-rose-500">pelanggan</span>
                    </div>
                    <div class="text-[9.5px] text-rose-600/85 dark:text-rose-400 font-medium truncate leading-tight mt-0.5">
                        {{ stats.total > 0 ? (100 - stats.health_rate).toFixed(1) : 0 }}% Perlu Cek
                    </div>
                </div>
                <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-rose-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
            </div>

            <!-- Card 3: PPPoE Count -->
            <div
                @click="filterCardMode('pppoe')"
                :class="[
                    'group relative rounded-xl px-3 py-2 border transition-all duration-200 cursor-pointer overflow-hidden flex items-center gap-2.5 select-none',
                    filterMode === 'pppoe'
                        ? 'bg-indigo-50/85 dark:bg-indigo-950/50 border-indigo-400 dark:border-indigo-500 ring-2 ring-indigo-500/30 shadow-sm'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-indigo-300 dark:hover:border-indigo-600 shadow-2xs hover:shadow-sm'
                ]"
            >
                <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-blue-600 shrink-0 transition-all"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] uppercase tracking-wider font-bold text-indigo-700 dark:text-indigo-400 leading-none truncate">PPPoE</span>
                        <span class="w-6 h-6 rounded-lg bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                        </span>
                    </div>
                    <div class="flex items-baseline gap-1 mt-0.5">
                        <span class="text-[17px] sm:text-[18px] font-black text-indigo-700 dark:text-indigo-300 tracking-tight leading-tight tabular-nums">{{ stats.pppoe_count }}</span>
                        <span class="text-[10px] font-semibold text-indigo-600/80 dark:text-indigo-500">pelanggan</span>
                    </div>
                    <div class="text-[9.5px] text-slate-400 dark:text-slate-400 font-medium truncate leading-tight mt-0.5">Broadband Rumahan</div>
                </div>
                <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
            </div>

            <!-- Card 4: Hotspot Count -->
            <div
                @click="filterCardMode('hotspot')"
                :class="[
                    'group relative rounded-xl px-3 py-2 border transition-all duration-200 cursor-pointer overflow-hidden flex items-center gap-2.5 select-none',
                    filterMode === 'hotspot'
                        ? 'bg-amber-50/85 dark:bg-amber-950/50 border-amber-400 dark:border-amber-500 ring-2 ring-amber-500/30 shadow-sm'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 dark:hover:border-amber-600 shadow-2xs hover:shadow-sm'
                ]"
            >
                <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] uppercase tracking-wider font-bold text-amber-700 dark:text-amber-400 leading-none truncate">Hotspot</span>
                        <span class="w-6 h-6 rounded-lg bg-amber-50 dark:bg-amber-950/70 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </span>
                    </div>
                    <div class="flex items-baseline gap-1 mt-0.5">
                        <span class="text-[17px] sm:text-[18px] font-black text-amber-700 dark:text-amber-300 tracking-tight leading-tight tabular-nums">{{ stats.hotspot_count }}</span>
                        <span class="text-[10px] font-semibold text-amber-600/80 dark:text-amber-500">pelanggan</span>
                    </div>
                    <div class="text-[9.5px] text-slate-400 dark:text-slate-400 font-medium truncate leading-tight mt-0.5">Login Member</div>
                </div>
                <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
            </div>

            <!-- Card 5: Total Pelanggan (Executive Dark Spotlight / Reset) -->
            <div
                @click="resetAllFilters"
                :class="[
                    'group relative rounded-xl px-3 py-2 border transition-all duration-200 cursor-pointer overflow-hidden flex items-center gap-2.5 select-none col-span-2 sm:col-span-1 bg-slate-900 dark:bg-slate-950',
                    filterStatus === 'all' && filterMode === 'all' && !filterArea && !filterPackage
                        ? 'border-sky-400 ring-2 ring-sky-500/35 shadow-sm'
                        : 'border-slate-800 dark:border-slate-700/90 hover:border-sky-500/60 shadow-xs'
                ]"
            >
                <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-400 to-indigo-400 shrink-0 transition-all"></span>
                <div class="min-w-0 flex-1">
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-[9.5px] uppercase tracking-wider font-bold text-slate-300 leading-none truncate">Semua</span>
                        <span class="w-6 h-6 rounded-lg bg-white/10 text-sky-300 border border-white/10 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </span>
                    </div>
                    <div class="flex items-baseline gap-1 mt-0.5">
                        <span class="text-[17px] sm:text-[18px] font-black text-white tracking-tight leading-tight tabular-nums">{{ stats.total }}</span>
                        <span class="text-[10px] font-semibold text-slate-400">terdaftar</span>
                    </div>
                    <div class="text-[9.5px] text-sky-300/85 font-medium truncate leading-tight mt-0.5">Non-Voucher • Reset</div>
                </div>
                <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-sky-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
            </div>
        </div>

        <!-- Segmented Control Bar: Status Tabs & Mode Pills -->
        <div class="mb-3 flex flex-col md:flex-row items-stretch md:items-center justify-between gap-2 bg-white dark:bg-slate-900 px-2.5 py-1.5 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 shadow-2xs">
            <!-- Left: Status Segmented Tabs -->
            <div class="flex items-center gap-1 bg-slate-100/90 dark:bg-slate-800 p-1 rounded-xl overflow-x-auto">
                <button
                    id="tab-status-all"
                    type="button"
                    @click="filterStatusTab('all')"
                    :class="[
                        'px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all duration-200 flex items-center gap-1.5 focus:outline-none focus:ring-0 select-none cursor-pointer whitespace-nowrap',
                        filterStatus === 'all'
                            ? 'bg-slate-900 dark:bg-indigo-600 text-white shadow-2xs'
                            : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'
                    ]"
                >
                    <span>Semua Sesi</span>
                    <span :class="['px-1.5 py-0.5 rounded-full text-[9.5px] font-black leading-none tabular-nums', filterStatus === 'all' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300']">
                        {{ stats.tab_total ?? stats.total }}
                    </span>
                </button>

                <button
                    id="tab-status-online"
                    type="button"
                    @click="filterStatusTab('online')"
                    :class="[
                        'px-3.5 py-1.5 text-xs font-bold rounded-lg transition-all duration-200 flex items-center gap-1.5 focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterStatus === 'online'
                            ? 'bg-emerald-600 dark:bg-emerald-600 text-white shadow-sm'
                            : 'text-gray-600 dark:text-gray-400 hover:text-emerald-700 dark:hover:text-emerald-400 hover:bg-emerald-50/60 dark:hover:bg-emerald-950/40'
                    ]"
                >
                    <span class="relative flex h-2 w-2">
                        <span v-if="filterStatus === 'online'" class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-300 opacity-75"></span>
                        <span :class="['relative inline-flex rounded-full h-2 w-2', filterStatus === 'online' ? 'bg-white' : 'bg-emerald-500']"></span>
                    </span>
                    <span>Online</span>
                    <span :class="['px-1.5 py-0.5 rounded-full text-[10px] font-black', filterStatus === 'online' ? 'bg-emerald-700 dark:bg-emerald-800 text-emerald-100' : 'bg-emerald-100 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-300']">
                        {{ stats.tab_online ?? stats.online }}
                    </span>
                </button>

                <button
                    id="tab-status-isolir"
                    type="button"
                    @click="filterStatusTab('isolir')"
                    :class="[
                        'px-3.5 py-1.5 text-xs font-bold rounded-lg transition-all duration-200 flex items-center gap-1.5 focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterStatus === 'isolir'
                            ? 'bg-amber-600 dark:bg-amber-600 text-white shadow-sm'
                            : 'text-gray-600 dark:text-gray-400 hover:text-amber-700 dark:hover:text-amber-400 hover:bg-amber-50/60 dark:hover:bg-amber-950/40'
                    ]"
                    :title="`Total ${stats.tab_isolir ?? stats.isolir_total ?? 0} pelanggan isolir/cuti (${stats.tab_isolir_online ?? stats.isolir_online ?? 0} sedang terhubung ke VIZBILLISOLIR)`"
                >
                    <span :class="['inline-block w-2 h-2 rounded-full', filterStatus === 'isolir' ? 'bg-white' : 'bg-amber-500']"></span>
                    <span>Isolir / Cuti</span>
                    <span :class="['px-1.5 py-0.5 rounded-full text-[10px] font-black', filterStatus === 'isolir' ? 'bg-amber-700 dark:bg-amber-800 text-amber-100' : 'bg-amber-100 dark:bg-amber-950/80 text-amber-700 dark:text-amber-300']">
                        {{ stats.tab_isolir ?? stats.isolir_total ?? 0 }}
                    </span>
                    <span
                        v-if="(stats.tab_isolir_online ?? stats.isolir_online ?? 0) > 0"
                        :class="['text-[9px] font-bold hidden sm:inline', filterStatus === 'isolir' ? 'text-amber-100' : 'text-amber-600 dark:text-amber-400']"
                    >
                        ({{ stats.tab_isolir_online ?? stats.isolir_online }} sesi)
                    </span>
                </button>

                <button
                    id="tab-status-offline"
                    type="button"
                    @click="filterStatusTab('offline')"
                    :class="[
                        'px-3.5 py-1.5 text-xs font-bold rounded-lg transition-all duration-200 flex items-center gap-1.5 focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterStatus === 'offline'
                            ? 'bg-rose-600 dark:bg-rose-600 text-white shadow-sm'
                            : 'text-gray-600 dark:text-gray-400 hover:text-rose-700 dark:hover:text-rose-400 hover:bg-rose-50/60 dark:hover:bg-rose-950/40'
                    ]"
                >
                    <span :class="['inline-block w-2 h-2 rounded-full', filterStatus === 'offline' ? 'bg-white' : 'bg-rose-500']"></span>
                    <span>Offline</span>
                    <span :class="['px-1.5 py-0.5 rounded-full text-[10px] font-black', filterStatus === 'offline' ? 'bg-rose-700 dark:bg-rose-800 text-rose-100' : 'bg-rose-100 dark:bg-rose-950/80 text-rose-700 dark:text-rose-300']">
                        {{ stats.tab_offline ?? stats.offline }}
                    </span>
                </button>
            </div>

            <!-- Right: Access Mode Sub-Filter Pills -->
            <div class="flex items-center gap-1 flex-wrap">
                <span class="text-[11px] font-bold text-gray-400 dark:text-gray-500 uppercase tracking-wider mr-1 hidden sm:inline">Mode:</span>
                <button
                    type="button"
                    @click="filterModePill('all')"
                    :class="[
                        'px-2.5 py-1 text-xs font-semibold rounded-lg transition-all focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterMode === 'all'
                            ? 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800 shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-gray-800 dark:hover:text-gray-200 hover:bg-gray-100 dark:hover:bg-gray-700'
                    ]"
                >
                    Semua Mode
                </button>
                <button
                    type="button"
                    @click="filterModePill('pppoe')"
                    :class="[
                        'px-2.5 py-1 text-xs font-semibold rounded-lg transition-all flex items-center gap-1 focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterMode === 'pppoe'
                            ? 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-indigo-700 dark:hover:text-indigo-300 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/40'
                    ]"
                >
                    <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                    PPPoE ({{ stats.mode_pppoe_count ?? stats.pppoe_count }})
                </button>
                <button
                    type="button"
                    @click="filterModePill('hotspot')"
                    :class="[
                        'px-2.5 py-1 text-xs font-semibold rounded-lg transition-all flex items-center gap-1 focus:outline-none focus:ring-0 select-none cursor-pointer',
                        filterMode === 'hotspot'
                            ? 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800 shadow-xs'
                            : 'text-gray-500 dark:text-gray-400 hover:text-amber-700 dark:hover:text-amber-300 hover:bg-amber-50/50 dark:hover:bg-amber-950/40'
                    ]"
                >
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    Hotspot ({{ stats.mode_hotspot_count ?? stats.hotspot_count }})
                </button>
            </div>
        </div>

        <!-- DataTable with Rich Filters & Dynamic Rows -->
        <DataTable
            :columns="columns"
            :data="customers.data"
            :pagination="customers"
            searchPlaceholder="Cari nama, kode, phone, user, IP, MAC, SN, ODP..."
            :searchRoute="currentSearchRoute"
            :filters="tableFilters"
            :collapsibleFilters="true"
            :selectable="true"
            :selectableFilter="isRowSelectable"
            v-model:selected="selectedIds"
        >
            <!-- Dropdown Filters Slot -->
            <template #filters>
                <!-- Area -->
                <div class="relative flex items-center bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl pl-3 pr-2 py-1 shadow-xs w-full sm:w-auto sm:min-w-[170px]">
                    <div class="shrink-0 mr-2 text-gray-400 dark:text-gray-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </div>
                    <div class="flex flex-col flex-1 min-w-0">
                        <span class="text-[10px] text-gray-400 dark:text-gray-500 font-bold uppercase tracking-wider mb-0.5 leading-none mt-0.5">Area / Wilayah</span>
                        <select v-model="filterArea" @change="applyFilters" class="form-select border-0 pt-0 pb-0.5 pl-0 !pr-7 h-auto text-xs bg-transparent focus:ring-0 text-gray-700 dark:text-gray-200 font-semibold w-full cursor-pointer truncate">
                            <option value="" class="dark:bg-gray-800">Semua Area / Wilayah</option>
                            <option v-for="a in areas" :key="a.id" :value="a.id" class="dark:bg-gray-800">{{ a.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Paket -->
                <div class="relative flex items-center bg-white dark:bg-gray-800 border border-gray-200 dark:border-gray-700 rounded-xl pl-3 pr-2 py-1 shadow-xs w-full sm:w-auto sm:min-w-[180px]">
                    <div class="shrink-0 mr-2 text-gray-400 dark:text-gray-500">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                    </div>
                    <div class="flex flex-col flex-1 min-w-0">
                        <span class="text-[10px] text-gray-400 dark:text-gray-500 font-bold uppercase tracking-wider mb-0.5 leading-none mt-0.5">Paket Layanan</span>
                        <select v-model="filterPackage" @change="applyFilters" class="form-select border-0 pt-0 pb-0.5 pl-0 !pr-7 h-auto text-xs bg-transparent focus:ring-0 text-gray-700 dark:text-gray-200 font-semibold w-full cursor-pointer truncate">
                            <option value="" class="dark:bg-gray-800">Semua Paket Layanan</option>
                            <option v-for="p in packages" :key="p.id" :value="p.id" class="dark:bg-gray-800">{{ p.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Tombol Tampilkan & Reset -->
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="applyFilters"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-sm transition-all flex items-center gap-1.5 focus:outline-none select-none cursor-pointer"
                        title="Terapkan filter"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                        </svg>
                        <span>Tampilkan</span>
                    </button>

                    <button
                        type="button"
                        v-if="hasActiveFilter"
                        @click="resetAllFilters"
                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 dark:text-rose-400 hover:text-rose-700 hover:bg-rose-50 dark:hover:bg-rose-950/40 border border-rose-200 dark:border-rose-800 transition-colors flex items-center gap-1.5 focus:outline-none select-none cursor-pointer"
                        title="Reset semua filter ke kondisi awal"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </template>

            <!-- Table Rows -->
            <template #row="{ row, index }">
                <!-- Index -->
                <td class="text-gray-400 text-xs text-center font-mono w-10">
                    {{ (customers.current_page - 1) * customers.per_page + index + 1 }}
                </td>

                <!-- Pelanggan Profile -->
                <td>
                    <div class="flex items-center gap-3">
                        <div class="relative shrink-0">
                            <div :class="[
                                'w-9 h-9 rounded-xl flex items-center justify-center text-xs font-black text-white shadow-sm ring-2',
                                row.status_connection === 'online'
                                    ? 'ring-emerald-400 dark:ring-emerald-500 shadow-emerald-100 dark:shadow-none'
                                    : (row.status_connection === 'isolir_online' || row.status_connection === 'isolir_offline'
                                        ? 'ring-amber-400 dark:ring-amber-500 shadow-amber-100 dark:shadow-none'
                                        : 'ring-rose-300 dark:ring-rose-600 shadow-rose-100 dark:shadow-none'),
                                getAvatarColor(row.name)
                            ]">
                                {{ (row.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <span :class="[
                                'absolute -bottom-1 -right-1 w-3 h-3 rounded-full border-2 border-white dark:border-gray-800',
                                row.status_connection === 'online'
                                    ? 'bg-emerald-500 ring-1 ring-emerald-300'
                                    : (row.status_connection === 'isolir_online'
                                        ? 'bg-amber-500 ring-1 ring-amber-300'
                                        : (row.status_connection === 'isolir_offline'
                                            ? 'bg-amber-400/80 ring-1 ring-amber-200'
                                            : 'bg-rose-500 ring-1 ring-rose-200'))
                            ]"></span>
                        </div>
                        <div class="flex flex-col min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <Link
                                    :href="`/customers/${row.customer_id || row.id}`"
                                    class="font-bold text-sm text-gray-900 dark:text-gray-100 hover:text-blue-600 dark:hover:text-blue-400 transition-colors truncate max-w-[200px]"
                                    :title="row.name"
                                >
                                    {{ row.name }}
                                </Link>
                                <span v-if="row.odp_name" class="inline-flex px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700" :title="`ODP: ${row.odp_name}`">
                                    {{ row.odp_name }}
                                </span>
                            </div>
                            <div class="flex items-center gap-2 mt-0.5 text-[11px] text-gray-500 dark:text-gray-400 font-mono">
                                <span class="font-semibold text-gray-700 dark:text-gray-300">{{ row.customer_code }}</span>
                                <span v-if="hasValidWaPhone(row.phone)" class="text-gray-400">•</span>
                                <a
                                    v-if="hasValidWaPhone(row.phone)"
                                    :href="`https://wa.me/${formatWaNumber(row.phone)}`"
                                    target="_blank"
                                    class="text-emerald-600 dark:text-emerald-400 hover:text-emerald-700 dark:hover:text-emerald-300 hover:underline flex items-center gap-1"
                                    title="Hubungi via WhatsApp"
                                >
                                    <span>{{ row.phone }}</span>
                                </a>
                            </div>
                        </div>
                    </div>
                </td>

                <!-- Kolom Aksi (Tepat di belakang nama pelanggan agar mudah diproses) -->
                <td class="whitespace-nowrap">
                    <div class="flex items-center justify-start gap-1.5">
                        <!-- Tombol WA ke Pelanggan -->
                        <button
                            type="button"
                            @click="openWaModal(row)"
                            :disabled="!hasValidWaPhone(row.phone)"
                            :class="[
                                'inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold border transition-all shadow-2xs',
                                hasValidWaPhone(row.phone)
                                    ? 'text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-600 hover:text-white dark:hover:bg-emerald-600 dark:hover:text-white border-emerald-200 dark:border-emerald-800 cursor-pointer'
                                    : 'text-slate-400 dark:text-slate-500 bg-slate-50 dark:bg-gray-800 border-slate-200 dark:border-gray-700 opacity-55 cursor-not-allowed'
                            ]"
                            :title="hasValidWaPhone(row.phone) ? `Kirim WhatsApp ke ${row.name} (${row.phone})` : 'Nomor WhatsApp pelanggan belum terdaftar / tidak valid'"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M20.52 3.48A11.86 11.86 0 0012.04 0C5.47 0 .12 5.35.12 11.92c0 2.1.55 4.15 1.59 5.95L0 24l6.3-1.65a11.87 11.87 0 005.74 1.47h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.45-8.42zm-8.48 18.33h-.01a9.9 9.9 0 01-5.05-1.38l-.36-.22-3.74.98 1-3.64-.24-.37a9.89 9.89 0 01-1.52-5.26c0-5.46 4.45-9.91 9.92-9.91 2.65 0 5.14 1.03 7.01 2.91a9.85 9.85 0 012.9 7.01c0 5.47-4.45 9.92-9.91 9.92zm5.44-7.43c-.3-.15-1.76-.87-2.04-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35z"/>
                            </svg>
                            <span>WA</span>
                        </button>

                        <!-- Kick Sesi Button (Hanya jika Online) -->
                        <button
                            v-if="row.is_online"
                            v-can="'customers_active_suspend'"
                            :id="`btn-kick-${row.id}`"
                            @click="kickSession(row)"
                            :disabled="kicking === row.id"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold text-rose-600 dark:text-rose-400 bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-600 hover:text-white border border-rose-200 dark:border-rose-800 transition-all shadow-xs disabled:opacity-50 cursor-pointer"
                            :title="row.device_count > 1 ? `Kick perangkat ${row.device_index}/${row.device_count} (${row.ip_address || row.mac_address || row.username}) saja` : 'Kick / Putuskan sesi online ini dari Mikrotik'"
                        >
                            <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': kicking === row.id }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                            </svg>
                            <span>{{ kicking === row.id ? 'Kicking...' : 'KICK' }}</span>
                        </button>

                        <!-- Link Detail Pelanggan -->
                        <Link
                            :href="`/customers/${row.customer_id || row.id}`"
                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:text-blue-600 dark:hover:text-blue-400 bg-slate-50 dark:bg-gray-700/70 hover:bg-blue-50 dark:hover:bg-gray-700 rounded-lg transition-colors border border-slate-200 dark:border-gray-600 hover:border-blue-200 dark:hover:border-blue-500 shadow-2xs"
                            title="Buka Profil Pelanggan"
                        >
                            <span>Detail</span>
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                        </Link>
                    </div>
                </td>

                <!-- Status & Sesi Live -->
                <td>
                    <div class="flex flex-col gap-1 items-start">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span
                                v-if="row.status_connection === 'online'"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 uppercase tracking-wider"
                            >
                                <span class="relative flex h-2 w-2">
                                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                    <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                                </span>
                                Online
                            </span>
                            <span
                                v-else-if="row.status_connection === 'isolir_online'"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-300 dark:border-amber-700 uppercase tracking-wider"
                                title="Sesi PPPoE tersambung ke profil isolir (VIZBILLISOLIR) — akses internet diblokir"
                            >
                                <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                                {{ row.is_cuti ? 'Cuti • Terblokir' : (row.is_disabled ? 'Disable • Terblokir' : 'Isolir • Terblokir') }}
                            </span>
                            <span
                                v-else-if="row.status_connection === 'isolir_offline'"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50/70 dark:bg-amber-950/40 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800 uppercase tracking-wider"
                                title="Pelanggan sedang diisolir / cuti dan tidak memiliki sesi aktif di NAS"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                {{ row.is_cuti ? 'Cuti • Offline' : (row.is_disabled ? 'Disable • Offline' : 'Isolir • Offline') }}
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-300 dark:border-rose-800 uppercase tracking-wider"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                Offline
                            </span>

                            <!-- Multi-device Hotspot indicator -->
                            <span
                                v-if="row.is_online && row.device_index && row.device_count > 1"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-extrabold bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 whitespace-nowrap"
                                :title="`Perangkat ke-${row.device_index} dari ${row.device_count} perangkat online${row.max_devices ? ` (kuota paket: ${row.max_devices} device)` : ''}`"
                            >
                                <svg class="w-2.5 h-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                                </svg>
                                Device {{ row.device_index }}/{{ row.device_count }}
                            </span>
                            <span
                                v-else-if="row.is_online && row.device_index && row.max_devices && row.max_devices > 1"
                                class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[9px] font-bold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 whitespace-nowrap"
                                :title="`1 dari maksimal ${row.max_devices} perangkat aktif`"
                            >
                                1/{{ row.max_devices }} Dev
                            </span>
                        </div>

                        <!-- IP Address / Disconnect Cause -->
                        <div v-if="row.is_online && row.ip_address" class="flex items-center gap-1">
                            <span :class="[
                                'inline-flex px-1.5 py-0.5 rounded border text-[10px] font-mono font-bold',
                                row.status_connection === 'isolir_online'
                                    ? 'bg-amber-50/70 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200'
                                    : 'bg-slate-50 dark:bg-slate-800 border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-200'
                            ]">
                                {{ row.ip_address }}
                            </span>
                            <button
                                @click="copyText(row.ip_address, 'IP Address')"
                                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 p-0.5 transition-colors cursor-pointer"
                                title="Salin IP"
                            >
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            </button>
                        </div>
                        <div v-else-if="!row.is_online && row.disconnect_cause" class="text-[10px]">
                            <span
                                :class="[
                                    'inline-flex px-1.5 py-0.5 rounded border text-[9px] font-semibold',
                                    getDisconnectCauseStyle(row.disconnect_cause)
                                ]"
                                :title="row.disconnect_cause"
                            >
                                {{ humanizeDisconnectCause(row.disconnect_cause) }}
                            </span>
                        </div>
                    </div>
                </td>

                <!-- Paket & Area -->
                <td>
                    <div class="flex flex-col items-start gap-1">
                        <span v-if="row.package" class="inline-flex items-center gap-1 text-xs font-bold text-gray-800 dark:text-gray-200 whitespace-nowrap">
                            <svg class="w-3.5 h-3.5 text-blue-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/>
                            </svg>
                            {{ typeof row.package === 'object' ? (row.package?.name || '-') : (row.package || '-') }}
                        </span>
                        <span v-else class="text-xs text-gray-400 font-medium">-</span>

                        <span v-if="row.area" class="inline-flex px-2 py-0.5 bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800 rounded text-[9px] font-bold uppercase tracking-wider">
                            {{ typeof row.area === 'object' ? (row.area?.name || '-') : (row.area || '-') }}
                        </span>
                        <span v-else class="text-[10px] text-gray-400">-</span>
                    </div>
                </td>

                <!-- Akun / Kredensial (Username & MAC) -->
                <td>
                    <div class="flex flex-col items-start gap-1">
                        <div class="flex items-center gap-1.5 flex-wrap">
                            <span v-if="row.access_mode" :class="['inline-flex px-1.5 py-0.5 border rounded text-[9px] font-extrabold uppercase whitespace-nowrap', modeClass(row.access_mode)]">
                                {{ modeLabel(row.access_mode) }}
                            </span>
                            <div class="flex items-center gap-1">
                                <span class="font-mono text-xs font-bold text-gray-800 dark:text-gray-200">
                                    {{ row.username || '-' }}
                                </span>
                                <button
                                    v-if="row.username"
                                    @click="copyText(row.username, 'Username')"
                                    class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 p-0.5 transition-colors cursor-pointer"
                                    title="Salin Username"
                                >
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center gap-1.5 text-[10px] text-gray-500 dark:text-gray-400 font-mono">
                            <span v-if="row.mac_address" title="MAC Address">{{ row.mac_address }}</span>
                            <span v-if="row.ont_sn" class="text-gray-400">|</span>
                            <span v-if="row.ont_sn" class="text-indigo-600 dark:text-indigo-400 font-semibold" title="ONT Serial Number">SN: {{ row.ont_sn }}</span>
                        </div>
                    </div>
                </td>

                <!-- Metrik Uptime / Terakhir Terhubung -->
                <td>
                    <!-- Online / Isolir Terhubung: Uptime + Live Traffic -->
                    <div v-if="row.is_online" class="flex flex-col gap-0.5">
                        <div :class="[
                            'flex items-center gap-1 text-xs font-bold whitespace-nowrap',
                            row.status_connection === 'isolir_online'
                                ? 'text-amber-700 dark:text-amber-400'
                                : 'text-emerald-700 dark:text-emerald-400'
                        ]">
                            <svg :class="['w-3.5 h-3.5', row.status_connection === 'isolir_online' ? 'text-amber-500' : 'text-emerald-500']" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            Up: {{ formatUptime(row.session_time) }}
                        </div>
                        <div class="flex items-center gap-2 text-[10px] font-mono font-medium whitespace-nowrap">
                            <span class="text-blue-600 dark:text-blue-400" title="Download">↓ {{ formatBytes(row.download) }}</span>
                            <span class="text-gray-300 dark:text-gray-600">/</span>
                            <span class="text-amber-600 dark:text-amber-400" title="Upload">↑ {{ formatBytes(row.upload) }}</span>
                        </div>
                        <span v-if="row.status_connection === 'isolir_online'" class="text-[9px] font-semibold text-amber-600 dark:text-amber-400">
                            Akses diblokir (VIZBILLISOLIR)
                        </span>
                        <span class="text-[9px] text-gray-400 dark:text-gray-500">Login: {{ formatDate(row.start_time) }}</span>
                    </div>

                    <!-- Offline: Last Logout + Duration Ago -->
                    <div v-else class="flex flex-col gap-0.5">
                        <template v-if="row.last_logout">
                            <span class="text-xs font-semibold text-gray-800 dark:text-gray-200 whitespace-nowrap">
                                {{ formatDate(row.last_logout) }}
                            </span>
                            <span class="text-[10px] text-gray-500 dark:text-gray-400 font-medium">
                                {{ formatTimeAgo(row.last_logout) }}
                            </span>
                        </template>
                        <template v-else>
                            <span class="text-xs font-semibold text-gray-500 dark:text-gray-400">
                                Belum Pernah Login
                            </span>
                            <span class="text-[10px] text-gray-400 dark:text-gray-500 italic">
                                Belum ada riwayat sesi
                            </span>
                        </template>
                    </div>
                </td>
            </template>
        </DataTable>

        <!-- Floating Sticky Bulk Action Dock -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="translate-y-6 opacity-0"
                enter-to-class="translate-y-0 opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="translate-y-0 opacity-100"
                leave-to-class="translate-y-6 opacity-0"
            >
                <div
                    v-if="((canKick && selectedRowsList.length > 0) || selectedOfflineWaRows.length > 0) && !bulkModalOpen && !bulkWaModalOpen"
                    class="fixed bottom-5 left-1/2 -translate-x-1/2 z-40 w-[calc(100%-1.5rem)] max-w-3xl"
                >
                    <div class="rounded-2xl bg-slate-900/95 dark:bg-gray-900/95 text-white backdrop-blur-md border border-slate-700/80 shadow-2xl px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <span :class="[
                                'inline-flex items-center justify-center w-9 h-9 rounded-xl border font-black text-sm shrink-0',
                                selectedOfflineWaRows.length > 0 && selectedRowsList.length === 0
                                    ? 'bg-emerald-500/20 border-emerald-400/30 text-emerald-300'
                                    : 'bg-rose-500/20 border-rose-400/30 text-rose-300'
                            ]">
                                {{ selectedRowsList.length + selectedOfflineWaRows.length }}
                            </span>
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold tracking-wide text-white">
                                    <template v-if="selectedOfflineWaRows.length > 0 && selectedRowsList.length === 0">
                                        {{ selectedOfflineWaRows.length }} Pelanggan Offline Terpilih untuk WA Massal
                                    </template>
                                    <template v-else-if="selectedRowsList.length > 0 && selectedOfflineWaRows.length === 0">
                                        {{ selectedRowsList.length }} Sesi Terpilih untuk Kick
                                    </template>
                                    <template v-else>
                                        {{ selectedRowsList.length }} Sesi Online &amp; {{ selectedOfflineWaRows.length }} Pelanggan Offline Terpilih
                                    </template>
                                </p>
                                <p class="text-[11px] text-slate-300 flex items-center gap-2 flex-wrap">
                                    <span v-if="selectedSummary.online > 0" class="text-emerald-300 font-semibold">{{ selectedSummary.online }} Aktif</span>
                                    <span v-if="selectedSummary.isolir > 0" class="text-amber-300 font-semibold">{{ selectedSummary.isolir }} Isolir</span>
                                    <span v-if="selectedOfflineWaRows.length > 0" class="text-rose-300 font-semibold">{{ selectedOfflineWaRows.length }} Offline (WA Valid)</span>
                                    <span class="text-slate-400">• Auto-refresh dijeda</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2 ml-auto flex-wrap">
                            <button
                                v-if="selectedOfflineWaRows.length > 0"
                                type="button"
                                @click="openBulkWaModal('filtered')"
                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-slate-200 hover:text-white bg-slate-800 hover:bg-slate-700 border border-slate-700 transition-colors cursor-pointer"
                                title="Pilih seluruh pelanggan offline lintas halaman sesuai filter aktif"
                            >
                                Semua Offline Filter
                            </button>
                            <button
                                v-if="canKick && selectedRowsList.length > 0"
                                type="button"
                                @click="openBulkKickModal('filtered')"
                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold text-slate-200 hover:text-white bg-slate-800 hover:bg-slate-700 border border-slate-700 transition-colors cursor-pointer"
                                title="Pilih seluruh sesi online lintas halaman sesuai filter aktif"
                            >
                                Semua Online Filter
                            </button>
                            <button
                                type="button"
                                @click="clearSelection"
                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-slate-300 hover:text-white hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                v-if="selectedOfflineWaRows.length > 0"
                                type="button"
                                @click="openBulkWaModal('selected')"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-extrabold text-white bg-gradient-to-r from-emerald-500 to-green-600 hover:from-emerald-600 hover:to-green-700 shadow-lg shadow-emerald-900/40 transition-all cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.1" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                </svg>
                                <span>WA Offline ({{ selectedOfflineWaRows.length }})</span>
                            </button>
                            <button
                                v-if="canKick && selectedRowsList.length > 0"
                                type="button"
                                @click="openBulkKickModal('selected')"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-lg text-xs font-extrabold text-white bg-gradient-to-r from-rose-500 to-red-600 hover:from-rose-600 hover:to-red-700 shadow-lg shadow-rose-900/40 transition-all cursor-pointer"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                                <span>Kick Terpilih ({{ selectedRowsList.length }})</span>
                            </button>
                        </div>
                    </div>
                </div>
            </Transition>

            <!-- Smart Bulk Kick Command Center Modal -->
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="bulkModalOpen"
                    class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-950/65 backdrop-blur-xs"
                    @click.self="closeBulkKickModal"
                >
                    <div class="w-full max-w-3xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-gray-900 border border-slate-200 dark:border-gray-700 shadow-2xl overflow-hidden">
                        <!-- Modal Header -->
                        <div class="px-5 py-4 border-b border-slate-200 dark:border-gray-800 bg-gradient-to-r from-rose-50/80 via-white to-amber-50/50 dark:from-rose-950/30 dark:via-gray-900 dark:to-amber-950/20 flex items-center justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-rose-500 to-red-600 text-white flex items-center justify-center shadow-md shadow-rose-500/20 shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight">
                                        Kick Massal Cerdas (NOC)
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400">
                                        Eksekusi batch CoA + RouterOS API terkelola, real-time log & anti-timeout
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeBulkKickModal"
                                :disabled="bulkRunning"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-gray-800 disabled:opacity-35 disabled:cursor-not-allowed transition-colors cursor-pointer"
                                title="Tutup"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <!-- Modal Body (Scrollable) -->
                        <div class="p-5 overflow-y-auto flex-1 space-y-4">
                            <!-- PHASE 1: CONFIGURE & PREVIEW -->
                            <template v-if="bulkPhase === 'configure'">
                                <!-- Smart Scope Selector -->
                                <div>
                                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                                        1. Pilih Sumber Target Kick
                                    </label>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2.5">
                                        <button
                                            type="button"
                                            @click="selectBulkScope('selected')"
                                            :class="[
                                                'text-left p-3 rounded-xl border transition-all cursor-pointer',
                                                bulkScope === 'selected'
                                                    ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-400 dark:border-rose-600 ring-2 ring-rose-300/50 dark:ring-rose-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-rose-300 dark:hover:border-rose-700'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Terpilih Manual</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-rose-100 dark:bg-rose-900/60 text-rose-700 dark:text-rose-300">{{ selectedIds.length }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Dari checkbox tabel</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkScope('filtered')"
                                            :class="[
                                                'text-left p-3 rounded-xl border transition-all cursor-pointer',
                                                bulkScope === 'filtered'
                                                    ? 'bg-blue-50 dark:bg-blue-950/40 border-blue-400 dark:border-blue-600 ring-2 ring-blue-300/50 dark:ring-blue-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-blue-300 dark:hover:border-blue-700'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Filter Aktif</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-blue-100 dark:bg-blue-900/60 text-blue-700 dark:text-blue-300">Lintas Hal</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Area / Paket / Mode / Tab</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkScope('isolir')"
                                            :class="[
                                                'text-left p-3 rounded-xl border transition-all cursor-pointer',
                                                bulkScope === 'isolir'
                                                    ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-400 dark:border-amber-600 ring-2 ring-amber-300/50 dark:ring-amber-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-amber-300 dark:hover:border-amber-700'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Khusus Isolir</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300">{{ stats.isolir_online ?? 0 }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Semua sesi terblokir</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkScope('online_all')"
                                            :class="[
                                                'text-left p-3 rounded-xl border transition-all cursor-pointer',
                                                bulkScope === 'online_all'
                                                    ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-400 dark:border-emerald-600 ring-2 ring-emerald-300/50 dark:ring-emerald-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-emerald-300 dark:hover:border-emerald-700'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Semua Online</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black bg-emerald-100 dark:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300">{{ stats.online }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">Seluruh sesi aktif normal</p>
                                        </button>
                                    </div>
                                </div>

                                <!-- Smart Options -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 bg-slate-50 dark:bg-gray-800/60 p-3.5 rounded-xl border border-slate-200/80 dark:border-gray-700/80">
                                    <label class="flex items-start gap-2.5 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="bulkSyncRadius"
                                            class="mt-0.5 rounded border-slate-300 dark:border-gray-600 text-indigo-600 focus:ring-indigo-500"
                                        />
                                        <span>
                                            <span class="block text-xs font-bold text-slate-800 dark:text-slate-100">
                                                Sinkronkan Profil RADIUS sebelum Kick
                                            </span>
                                            <span class="block text-[11px] text-slate-500 dark:text-slate-400">
                                                Memastikan rate-limit paket / profil isolir terbaru langsung aktif saat ONT reconnect.
                                            </span>
                                        </span>
                                    </label>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">
                                            Catatan Audit (Opsional)
                                        </label>
                                        <input
                                            type="text"
                                            v-model="bulkReason"
                                            maxlength="200"
                                            placeholder="Contoh: Refresh profil pasca update paket / maintenance"
                                            class="w-full rounded-lg border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:border-indigo-500 focus:ring-indigo-500/20"
                                        />
                                    </div>
                                </div>

                                <!-- Target Preview List -->
                                <div class="rounded-xl border border-slate-200 dark:border-gray-700 overflow-hidden">
                                    <div class="px-3.5 py-2.5 bg-slate-50 dark:bg-gray-800 border-b border-slate-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                                Daftar Target ({{ bulkTargets.length }} sesi)
                                            </span>
                                            <span v-if="bulkTargetSummary.online > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300">
                                                {{ bulkTargetSummary.online }} Aktif
                                            </span>
                                            <span v-if="bulkTargetSummary.isolir > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300">
                                                {{ bulkTargetSummary.isolir }} Isolir
                                            </span>
                                        </div>
                                        <input
                                            v-if="bulkTargets.length > 5"
                                            v-model="bulkPreviewSearch"
                                            type="text"
                                            placeholder="Filter target..."
                                            class="px-2.5 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-slate-700 dark:text-slate-200 w-44 focus:outline-none focus:border-indigo-500"
                                        />
                                    </div>

                                    <div v-if="bulkLoadingTargets" class="py-10 flex flex-col items-center justify-center gap-2 text-slate-500 dark:text-slate-400">
                                        <svg class="w-6 h-6 animate-spin text-indigo-500" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span class="text-xs font-semibold">Mengumpulkan sesi aktif dari RADIUS &amp; MikroTik...</span>
                                    </div>

                                    <div v-else-if="bulkTargets.length === 0" class="py-8 text-center px-4">
                                        <p class="text-xs font-bold text-slate-600 dark:text-slate-300">Belum ada sesi aktif pada sumber target ini.</p>
                                        <p class="text-[11px] text-slate-400 mt-1">Pilih checkbox di tabel atau ganti sumber target di atas.</p>
                                    </div>

                                    <div v-else class="max-h-60 overflow-y-auto divide-y divide-slate-100 dark:divide-gray-800">
                                        <div
                                            v-for="t in filteredBulkTargets"
                                            :key="getTargetKey(t)"
                                            class="px-3.5 py-2 flex items-center justify-between gap-2 hover:bg-slate-50/80 dark:hover:bg-gray-800/50 transition-colors"
                                        >
                                            <div class="min-w-0 flex items-center gap-2.5">
                                                <span :class="[
                                                    'w-2 h-2 rounded-full shrink-0',
                                                    (t.status_connection === 'isolir' || t.status_connection === 'isolir_online') ? 'bg-amber-500' : 'bg-emerald-500'
                                                ]"></span>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate max-w-[200px]">{{ t.name }}</span>
                                                        <span class="font-mono text-[11px] text-indigo-600 dark:text-indigo-400 font-semibold">{{ t.username }}</span>
                                                        <span v-if="t.device_index && t.device_count > 1" class="px-1.5 py-0.2 rounded text-[9px] font-extrabold bg-indigo-100 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300">
                                                            Device {{ t.device_index }}/{{ t.device_count }}
                                                        </span>
                                                        <span v-if="t.status_connection === 'isolir' || t.status_connection === 'isolir_online'" class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase bg-amber-100 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300">
                                                            Isolir
                                                        </span>
                                                    </div>
                                                    <div class="text-[10px] text-slate-400 font-mono flex items-center gap-2 flex-wrap">
                                                        <span v-if="t.ip_address">{{ t.ip_address }}</span>
                                                        <span v-if="t.session_mac || t.mac_address">• {{ t.session_mac || t.mac_address }}</span>
                                                        <span v-if="t.area">• {{ t.area }}</span>
                                                        <span v-if="t.package">• {{ t.package }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                @click="removeBulkTarget(getTargetKey(t))"
                                                class="p-1 rounded-md text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors shrink-0 cursor-pointer"
                                                title="Keluarkan dari daftar kick"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Safety Warning for Large Active Kick -->
                                <div
                                    v-if="bulkTargetSummary.online >= 10"
                                    class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 flex items-start gap-2.5"
                                >
                                    <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                    </svg>
                                    <p class="text-[11px] text-amber-800 dark:text-amber-200 leading-relaxed">
                                        <strong>Perhatian Operasional:</strong> Terdapat <strong>{{ bulkTargetSummary.online }} pelanggan aktif normal</strong> dalam daftar. Koneksi mereka akan terputus sementara 5–15 detik saat ONT melakukan reconnect otomatis.
                                    </p>
                                </div>
                            </template>

                            <!-- PHASE 2: LIVE EXECUTION & REPORT -->
                            <template v-else>
                                <!-- Progress Bar & Live Counters -->
                                <div class="p-4 rounded-xl bg-slate-50 dark:bg-gray-800/70 border border-slate-200 dark:border-gray-700 space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <span v-if="bulkRunning" class="relative flex h-2.5 w-2.5">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-rose-500"></span>
                                            </span>
                                            <span v-else-if="bulkAborted" class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                            <span v-else class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                            <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                                {{ bulkRunning
                                                    ? `Memproses batch (${bulkProcessed} / ${bulkTotalToRun})...`
                                                    : (bulkAborted ? `Dihentikan oleh operator (${bulkProcessed} / ${bulkTotalToRun})` : `Eksekusi Selesai (${bulkProcessed} / ${bulkTotalToRun})`) }}
                                            </span>
                                        </div>
                                        <span class="text-sm font-black font-mono text-slate-900 dark:text-white">{{ bulkProgressPercent }}%</span>
                                    </div>

                                    <div class="w-full h-2.5 rounded-full bg-slate-200 dark:bg-gray-700 overflow-hidden">
                                        <div
                                            class="h-full rounded-full transition-all duration-300"
                                            :class="bulkRunStats.failed > 0 && !bulkRunning ? 'bg-gradient-to-r from-emerald-500 via-amber-500 to-rose-500' : 'bg-gradient-to-r from-rose-500 to-emerald-500'"
                                            :style="{ width: `${bulkProgressPercent}%` }"
                                        ></div>
                                    </div>

                                    <div class="grid grid-cols-3 gap-2 pt-1">
                                        <div class="p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-center">
                                            <div class="text-lg font-black text-emerald-700 dark:text-emerald-300">{{ bulkRunStats.kicked }}</div>
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Diputus</div>
                                        </div>
                                        <div class="p-2.5 rounded-lg bg-slate-100 dark:bg-gray-800 border border-slate-200 dark:border-gray-700 text-center">
                                            <div class="text-lg font-black text-slate-700 dark:text-slate-200">{{ bulkRunStats.already_offline }}</div>
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sudah Offline</div>
                                        </div>
                                        <div class="p-2.5 rounded-lg bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-center">
                                            <div class="text-lg font-black text-rose-700 dark:text-rose-300">{{ bulkRunStats.failed }}</div>
                                            <div class="text-[10px] font-bold uppercase tracking-wider text-rose-600 dark:text-rose-400">Gagal</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Live Execution Log -->
                                <div class="rounded-xl border border-slate-200 dark:border-gray-700 overflow-hidden">
                                    <div class="px-3.5 py-2 bg-slate-50 dark:bg-gray-800 border-b border-slate-200 dark:border-gray-700 flex items-center justify-between">
                                        <span class="text-xs font-extrabold text-slate-700 dark:text-slate-200">Log Eksekusi Real-Time</span>
                                        <span class="text-[11px] font-mono text-slate-400">{{ bulkResults.length }} entri</span>
                                    </div>
                                    <div class="max-h-64 overflow-y-auto divide-y divide-slate-100 dark:divide-gray-800">
                                        <div
                                            v-for="(res, idx) in bulkResults"
                                            :key="`${getTargetKey(res)}-${idx}`"
                                            class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs"
                                        >
                                            <div class="min-w-0 flex items-center gap-2">
                                                <span v-if="res.ok && !res.already_offline" class="w-5 h-5 rounded-full bg-emerald-100 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 font-bold text-[10px]">✓</span>
                                                <span v-else-if="res.ok && res.already_offline" class="w-5 h-5 rounded-full bg-slate-100 dark:bg-gray-800 text-slate-500 flex items-center justify-center shrink-0 font-bold text-[10px]">•</span>
                                                <span v-else class="w-5 h-5 rounded-full bg-rose-100 dark:bg-rose-950/70 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0 font-bold text-[10px]">✕</span>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="font-bold text-slate-800 dark:text-slate-100 truncate max-w-[180px]">{{ res.name }}</span>
                                                        <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400">{{ res.username }}</span>
                                                        <span v-if="res.ip_address" class="font-mono text-[10px] text-indigo-600 dark:text-indigo-400">{{ res.ip_address }}</span>
                                                    </div>
                                                    <p class="text-[10px] text-slate-500 dark:text-slate-400 truncate">{{ res.message }}</p>
                                                </div>
                                            </div>
                                            <span :class="[
                                                'px-2 py-0.5 rounded-full text-[10px] font-extrabold whitespace-nowrap shrink-0',
                                                res.ok && !res.already_offline
                                                    ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800'
                                                    : (res.ok && res.already_offline
                                                        ? 'bg-slate-100 dark:bg-gray-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-gray-700'
                                                        : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800')
                                            ]">
                                                {{ res.method }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Modal Footer -->
                        <div class="px-5 py-3.5 border-t border-slate-200 dark:border-gray-800 bg-slate-50/80 dark:bg-gray-900/90 flex items-center justify-between gap-2 shrink-0">
                            <template v-if="bulkPhase === 'configure'">
                                <button
                                    type="button"
                                    @click="closeBulkKickModal"
                                    class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-gray-800 transition-colors cursor-pointer"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    @click="executeBulkKick()"
                                    :disabled="bulkLoadingTargets || bulkTargets.length === 0"
                                    class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 shadow-md shadow-rose-500/20 disabled:opacity-45 disabled:cursor-not-allowed transition-all cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                    </svg>
                                    <span>Eksekusi Kick ({{ bulkTargets.length }} Sesi)</span>
                                </button>
                            </template>

                            <template v-else>
                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="bulkRunning"
                                        type="button"
                                        @click="abortBulkKick"
                                        class="px-3.5 py-2 rounded-xl text-xs font-extrabold text-amber-700 dark:text-amber-300 bg-amber-100 dark:bg-amber-950/60 hover:bg-amber-200 dark:hover:bg-amber-900/60 border border-amber-300 dark:border-amber-700 transition-colors cursor-pointer"
                                    >
                                        Hentikan Proses
                                    </button>
                                    <button
                                        v-if="!bulkRunning && bulkFailedTargets.length > 0"
                                        type="button"
                                        @click="retryFailedBulkKick"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold text-rose-700 dark:text-rose-300 bg-rose-100 dark:bg-rose-950/60 hover:bg-rose-200 dark:hover:bg-rose-900/60 border border-rose-300 dark:border-rose-700 transition-colors cursor-pointer"
                                    >
                                        <span>Ulangi yang Gagal ({{ bulkFailedTargets.length }})</span>
                                    </button>
                                </div>
                                <button
                                    type="button"
                                    @click="finishAndCloseBulkModal"
                                    :disabled="bulkRunning"
                                    class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-slate-900 dark:bg-indigo-600 hover:bg-slate-800 dark:hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                                >
                                    Tutup &amp; Muat Ulang
                                </button>
                            </template>
                        </div>
                    </div>
                </div>
            </Transition>

            <!-- Modal Kirim WhatsApp ke Pelanggan -->
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="waModalOpen && waTarget"
                    class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-950/65 backdrop-blur-xs"
                    @click.self="closeWaModal"
                >
                    <div class="w-full max-w-xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-gray-900 border border-slate-200 dark:border-gray-700 shadow-2xl overflow-hidden">
                        <!-- Header -->
                        <div class="px-5 py-4 border-b border-slate-200 dark:border-gray-800 bg-gradient-to-r from-emerald-50 via-white to-teal-50/50 dark:from-emerald-950/40 dark:via-gray-900 dark:to-teal-950/20 flex items-center justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-500 to-green-600 text-white flex items-center justify-center shadow-md shadow-emerald-500/20 shrink-0">
                                    <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                                        <path d="M20.52 3.48A11.86 11.86 0 0012.04 0C5.47 0 .12 5.35.12 11.92c0 2.1.55 4.15 1.59 5.95L0 24l6.3-1.65a11.87 11.87 0 005.74 1.47h.01c6.57 0 11.92-5.35 11.92-11.92 0-3.18-1.24-6.17-3.45-8.42zm-8.48 18.33h-.01a9.9 9.9 0 01-5.05-1.38l-.36-.22-3.74.98 1-3.64-.24-.37a9.89 9.89 0 01-1.52-5.26c0-5.46 4.45-9.91 9.92-9.91 2.65 0 5.14 1.03 7.01 2.91a9.85 9.85 0 012.9 7.01c0 5.47-4.45 9.92-9.91 9.92zm5.44-7.43c-.3-.15-1.76-.87-2.04-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.22 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.08 1.76-.72 2.01-1.41.25-.7.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight truncate">
                                        WhatsApp ke Pelanggan
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 truncate">
                                        {{ waTarget.name }} • <span class="font-mono font-semibold text-emerald-700 dark:text-emerald-400">{{ waTarget.phone }}</span>
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeWaModal"
                                :disabled="waSending"
                                class="p-1.5 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-gray-800 disabled:opacity-40 cursor-pointer"
                                title="Tutup"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <!-- Body -->
                        <div class="p-5 overflow-y-auto flex-1 space-y-4">
                            <!-- Info Ringkas Pelanggan -->
                            <div class="p-3 rounded-xl bg-slate-50 dark:bg-gray-800/80 border border-slate-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono font-bold text-slate-700 dark:text-slate-200">{{ waTarget.customer_code }}</span>
                                    <span v-if="waTarget.package" class="text-slate-500 dark:text-slate-400">• {{ typeof waTarget.package === 'object' ? waTarget.package?.name : waTarget.package }}</span>
                                    <span v-if="waTarget.odp_name" class="px-1.5 py-0.5 rounded bg-white dark:bg-gray-900 border border-slate-200 dark:border-gray-700 text-[10px] font-bold text-slate-600 dark:text-slate-300">{{ waTarget.odp_name }}</span>
                                </div>
                                <span
                                    :class="[
                                        'px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase border',
                                        waTarget.status_connection === 'online'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : (waTarget.status_connection === 'isolir_online' || waTarget.status_connection === 'isolir_offline'
                                                ? 'bg-amber-50 text-amber-700 border-amber-200'
                                                : 'bg-rose-50 text-rose-700 border-rose-200')
                                    ]"
                                >
                                    {{ waTarget.status_connection === 'online' ? 'Online' : (waTarget.status_connection === 'isolir_online' || waTarget.status_connection === 'isolir_offline' ? 'Isolir / Cuti' : 'Offline') }}
                                    <template v-if="!waTarget.is_online && waTarget.disconnect_cause">
                                        • {{ humanizeDisconnectCause(waTarget.disconnect_cause) }}
                                    </template>
                                </span>
                            </div>

                            <!-- Template Cepat -->
                            <div>
                                <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                                    Pilih Template Cepat
                                </label>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="tpl in waTemplateOptions"
                                        :key="tpl.key"
                                        type="button"
                                        @click="applyWaTemplate(tpl.key)"
                                        :class="[
                                            'px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition-all cursor-pointer',
                                            waTemplateKey === tpl.key
                                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                                : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-gray-700 hover:border-emerald-300 hover:bg-emerald-50/50 dark:hover:bg-emerald-950/30'
                                        ]"
                                    >
                                        {{ tpl.label }}
                                    </button>
                                </div>
                            </div>

                            <!-- Editor Pesan -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                        Isi Pesan WhatsApp
                                    </label>
                                    <span class="text-[10px] text-slate-400 font-mono">{{ waMessage.length }} karakter</span>
                                </div>
                                <textarea
                                    v-model="waMessage"
                                    rows="10"
                                    class="w-full rounded-xl border border-slate-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-slate-800 dark:text-slate-100 text-xs sm:text-sm p-3 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500 leading-relaxed"
                                    placeholder="Ketik pesan WhatsApp untuk pelanggan..."
                                ></textarea>
                            </div>

                            <!-- Alert jika WA Gateway offline -->
                            <div
                                v-if="waGatewayFallbackMsg"
                                class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs flex items-start gap-2"
                            >
                                <span class="text-base leading-none">⚠️</span>
                                <div class="flex-1">
                                    <p class="font-bold">WA Gateway tidak aktif / gagal mengirim otomatis</p>
                                    <p class="text-[11px] mt-0.5 opacity-90">{{ waGatewayFallbackMsg }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Footer Actions -->
                        <div class="px-5 py-3.5 border-t border-slate-200 dark:border-gray-800 bg-slate-50/80 dark:bg-gray-900 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <button
                                type="button"
                                @click="copyText(waMessage, 'Pesan WA')"
                                :disabled="!waMessage.trim()"
                                class="px-3 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-gray-800 hover:bg-slate-100 dark:hover:bg-gray-700 border border-slate-200 dark:border-gray-700 disabled:opacity-40 cursor-pointer"
                            >
                                📋 Salin Pesan
                            </button>

                            <div class="flex items-center gap-2 flex-wrap">
                                <button
                                    type="button"
                                    @click="openDirectWaLink"
                                    :disabled="!waMessage.trim()"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-300 dark:border-emerald-700 disabled:opacity-40 cursor-pointer"
                                    title="Buka langsung di WhatsApp Web / Aplikasi WhatsApp"
                                >
                                    <span>Buka WA Web / App</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </button>

                                <button
                                    type="button"
                                    @click="sendViaWaGateway"
                                    :disabled="waSending || !waMessage.trim()"
                                    class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-gradient-to-r from-emerald-600 to-green-600 hover:from-emerald-700 hover:to-green-700 shadow-sm shadow-emerald-600/20 disabled:opacity-45 cursor-pointer"
                                >
                                    <svg v-if="waSending" class="w-3.5 h-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                                    </svg>
                                    <span>{{ waSending ? 'Mengirim...' : 'Kirim via WA Gateway' }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </Transition>

            <!-- Smart Bulk Offline WhatsApp Broadcast Modal -->
            <Transition
                enter-active-class="transition ease-out duration-200"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition ease-in duration-150"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="bulkWaModalOpen"
                    class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-950/65 backdrop-blur-xs"
                    @click.self="closeBulkWaModal"
                >
                    <div class="w-full max-w-4xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-gray-900 border border-slate-200 dark:border-gray-700 shadow-2xl overflow-hidden">
                        <!-- Modal Header -->
                        <div class="px-5 py-3.5 border-b border-slate-200 dark:border-gray-800 bg-gradient-to-r from-slate-950 via-slate-900 to-emerald-950 text-white flex items-center justify-between gap-3 shrink-0">
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-400/35 text-emerald-300 flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <h3 class="text-sm sm:text-base font-black tracking-tight">
                                            WA Massal Pelanggan Offline
                                        </h3>
                                        <span :class="[
                                            'inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-extrabold border',
                                            bulkWaGateway.connected
                                                ? 'bg-emerald-500/20 text-emerald-200 border-emerald-400/40'
                                                : 'bg-rose-500/20 text-rose-200 border-rose-400/40'
                                        ]">
                                            <span :class="['w-1.5 h-1.5 rounded-full', bulkWaGateway.connected ? 'bg-emerald-400 animate-pulse' : 'bg-rose-400']"></span>
                                            {{ bulkWaGateway.connected ? `WA Terhubung${bulkWaGateway.phone ? ' (' + bulkWaGateway.phone + ')' : ''}` : 'WA Gateway Offline' }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-300 mt-0.5 truncate">
                                        Broadcast pintar dengan jeda anti-banned, Spintax, anti-spam &amp; live re-check RADIUS sebelum kirim
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="closeBulkWaModal"
                                :disabled="bulkWaRunning"
                                class="p-1.5 rounded-lg text-slate-300 hover:text-white hover:bg-white/10 disabled:opacity-35 disabled:cursor-not-allowed transition-colors cursor-pointer shrink-0"
                                title="Tutup"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <!-- Modal Body -->
                        <div class="p-4 sm:p-5 overflow-y-auto flex-1 space-y-4">
                            <!-- PHASE 1: CONFIGURE & PREVIEW -->
                            <template v-if="bulkWaPhase === 'configure'">
                                <!-- Alert jika WA Gateway Offline -->
                                <div
                                    v-if="!bulkWaLoadingTargets && !bulkWaGateway.connected"
                                    class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 flex items-start gap-2.5 text-xs text-rose-800 dark:text-rose-200"
                                >
                                    <span class="text-base leading-none shrink-0">⚠️</span>
                                    <div>
                                        <p class="font-extrabold">WhatsApp Gateway sedang Offline / Belum Terhubung</p>
                                        <p class="text-[11px] opacity-90 mt-0.5">
                                            Hubungkan perangkat WhatsApp terlebih dahulu di menu <strong>WhatsApp Blast → Koneksi Perangkat (Scan Barcode)</strong> agar pengiriman massal berjalan lancar.
                                        </p>
                                    </div>
                                </div>

                                <!-- 1. Smart Scope Selector -->
                                <div>
                                    <label class="block text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                                        1. Pilih Target Pelanggan Offline
                                    </label>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('selected')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'selected'
                                                    ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-500 ring-2 ring-emerald-300/50 dark:ring-emerald-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-emerald-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">Terpilih</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-emerald-100 dark:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 tabular-nums">{{ selectedOfflineWaRows.length }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Checkbox tabel</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('filtered')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'filtered'
                                                    ? 'bg-blue-50 dark:bg-blue-950/40 border-blue-500 ring-2 ring-blue-300/50 dark:ring-blue-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-blue-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">Filter Aktif</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-blue-100 dark:bg-blue-900/60 text-blue-700 dark:text-blue-300 tabular-nums">{{ bulkWaSummary.scope_counts?.filtered ?? '...' }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Lintas halaman</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('offline_all')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'offline_all'
                                                    ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-500 ring-2 ring-rose-300/50 dark:ring-rose-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-rose-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">Semua Offline</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-rose-100 dark:bg-rose-900/60 text-rose-700 dark:text-rose-300 tabular-nums">{{ bulkWaSummary.scope_counts?.offline_all ?? stats.offline }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Aktif non-isolir</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('lost_carrier')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'lost_carrier'
                                                    ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-500 ring-2 ring-amber-300/50 dark:ring-amber-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-amber-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">Kabel / LOS</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300 tabular-nums">{{ bulkWaSummary.scope_counts?.lost_carrier ?? 0 }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Lost-Carrier</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('pppoe_offline')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'pppoe_offline'
                                                    ? 'bg-indigo-50 dark:bg-indigo-950/40 border-indigo-500 ring-2 ring-indigo-300/50 dark:ring-indigo-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-indigo-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">PPPoE</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-indigo-100 dark:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 tabular-nums">{{ bulkWaSummary.scope_counts?.pppoe_offline ?? 0 }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Offline PPPoE</p>
                                        </button>

                                        <button
                                            type="button"
                                            @click="selectBulkWaScope('hotspot_offline')"
                                            :class="[
                                                'text-left p-2.5 rounded-xl border transition-all cursor-pointer',
                                                bulkWaScope === 'hotspot_offline'
                                                    ? 'bg-orange-50 dark:bg-orange-950/40 border-orange-500 ring-2 ring-orange-300/50 dark:ring-orange-800/60'
                                                    : 'bg-white dark:bg-gray-800/70 border-slate-200 dark:border-gray-700 hover:border-orange-300'
                                            ]"
                                        >
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 truncate">Hotspot</span>
                                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black bg-orange-100 dark:bg-orange-900/60 text-orange-700 dark:text-orange-300 tabular-nums">{{ bulkWaSummary.scope_counts?.hotspot_offline ?? 0 }}</span>
                                            </div>
                                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">Offline Member</p>
                                        </button>
                                    </div>
                                </div>

                                <!-- 2. Template Pesan & Live Preview -->
                                <div class="grid grid-cols-1 lg:grid-cols-12 gap-3.5">
                                    <div class="lg:col-span-7 space-y-2">
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <label class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                2. Template Pesan &amp; Spintax Anti-Ban
                                            </label>
                                            <span class="text-[10px] text-slate-400 font-mono">{{ bulkWaTemplate.length }} karakter</span>
                                        </div>

                                        <div class="flex flex-wrap gap-1.5">
                                            <button
                                                v-for="tpl in bulkWaPresetOptions"
                                                :key="tpl.key"
                                                type="button"
                                                @click="applyBulkWaPreset(tpl.key)"
                                                :class="[
                                                    'px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-all cursor-pointer',
                                                    bulkWaPresetKey === tpl.key
                                                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                                        : 'bg-white dark:bg-gray-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-gray-700 hover:border-emerald-300'
                                                ]"
                                            >
                                                {{ tpl.label }}
                                            </button>
                                        </div>

                                        <div class="flex flex-wrap gap-1">
                                            <button
                                                v-for="v in bulkWaVariables"
                                                :key="v"
                                                type="button"
                                                @click="insertBulkWaVariable(v)"
                                                class="px-1.5 py-0.5 rounded-md text-[10px] font-mono font-bold bg-slate-100 dark:bg-gray-800 text-indigo-700 dark:text-indigo-300 border border-slate-200 dark:border-gray-700 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 transition-colors cursor-pointer"
                                                title="Klik untuk sisipkan variabel"
                                            >
                                                {{ v }}
                                            </button>
                                        </div>

                                        <textarea
                                            v-model="bulkWaTemplate"
                                            rows="8"
                                            class="w-full rounded-xl border border-slate-300 dark:border-gray-700 bg-white dark:bg-gray-800 text-slate-800 dark:text-slate-100 text-xs p-3 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500 leading-relaxed font-sans"
                                            placeholder="Tulis pesan untuk pelanggan offline... Gunakan {nama}, {paket}, {terakhir_online}, atau Spintax {Halo|Selamat pagi}."
                                        ></textarea>
                                    </div>

                                    <!-- Live WhatsApp Preview Bubble -->
                                    <div class="lg:col-span-5 flex flex-col">
                                        <div class="flex items-center justify-between mb-2">
                                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                                Pratinjau Live WA
                                            </span>
                                            <span v-if="bulkWaTargets.length > 0" class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400 truncate max-w-[160px]">
                                                Contoh: {{ bulkWaTargets[0].name }}
                                            </span>
                                        </div>
                                        <div class="flex-1 rounded-xl bg-slate-900 border border-slate-800 p-3 flex flex-col justify-between min-h-[210px]">
                                            <div class="flex items-center gap-2 pb-2 mb-2 border-b border-slate-800">
                                                <div class="w-7 h-7 rounded-full bg-emerald-500/20 text-emerald-300 flex items-center justify-center text-xs font-black shrink-0">
                                                    {{ (bulkWaTargets[0]?.name || 'P').charAt(0).toUpperCase() }}
                                                </div>
                                                <div class="min-w-0">
                                                    <p class="text-[11px] font-bold text-white truncate">{{ bulkWaTargets[0]?.name || 'Contoh Pelanggan' }}</p>
                                                    <p class="text-[9.5px] font-mono text-emerald-400 truncate">{{ bulkWaTargets[0]?.normalized_phone || '62812xxxxxxx' }}</p>
                                                </div>
                                            </div>
                                            <div class="rounded-xl rounded-tl-none bg-[#dcf8c6] text-slate-900 text-[11px] leading-relaxed p-2.5 whitespace-pre-line break-words max-h-52 overflow-y-auto shadow-xs">
                                                {{ bulkWaLivePreview }}
                                            </div>
                                            <p class="text-[10px] text-slate-400 mt-2">
                                                ✨ Mendukung Spintax <code class="text-emerald-300">{opsi1|opsi2}</code> agar tiap pesan unik &amp; aman dari blokir WA.
                                            </p>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3. Anti-Banned & Smart Protection Settings -->
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 bg-slate-50 dark:bg-gray-800/60 p-3.5 rounded-xl border border-slate-200/80 dark:border-gray-700/80">
                                    <div class="space-y-2.5">
                                        <label class="flex items-start gap-2.5 cursor-pointer select-none">
                                            <input
                                                type="checkbox"
                                                v-model="bulkWaSkipIfOnline"
                                                class="mt-0.5 rounded border-slate-300 dark:border-gray-600 text-emerald-600 focus:ring-emerald-500"
                                            />
                                            <span>
                                                <span class="block text-xs font-bold text-slate-800 dark:text-slate-100">
                                                    Live Re-Check RADIUS sebelum kirim
                                                </span>
                                                <span class="block text-[10.5px] text-slate-500 dark:text-slate-400">
                                                    Otomatis melewati pelanggan jika koneksi mereka sudah kembali <strong>ONLINE</strong> saat antrean tiba.
                                                </span>
                                            </span>
                                        </label>

                                        <div class="flex items-center justify-between gap-2 pt-1 border-t border-slate-200/70 dark:border-gray-700/70">
                                            <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300">
                                                🛡️ Anti-Spam Cooldown:
                                            </span>
                                            <select
                                                v-model.number="bulkWaSkipRecentMinutes"
                                                class="rounded-lg border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-[11px] font-semibold text-slate-700 dark:text-slate-200 py-1 pl-2.5 pr-7 focus:border-emerald-500 focus:ring-0"
                                            >
                                                <option :value="60">Lewati jika sudah di-WA &lt; 60 mnt</option>
                                                <option :value="30">Lewati jika sudah di-WA &lt; 30 mnt</option>
                                                <option :value="180">Lewati jika sudah di-WA &lt; 3 jam</option>
                                                <option :value="0">Kirim semua (Tanpa Cooldown)</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[11px] font-extrabold text-slate-700 dark:text-slate-200">⏱️ Pengaturan Jeda Anti-Banned</span>
                                            <span class="text-[10.5px] font-bold text-indigo-600 dark:text-indigo-400 tabular-nums">
                                                Est. {{ bulkWaEstimatedDuration }}
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-3 gap-2">
                                            <div>
                                                <label class="block text-[9.5px] font-bold text-slate-500 uppercase mb-0.5">Jeda Min (dtk)</label>
                                                <input
                                                    v-model.number="bulkWaDelayMin"
                                                    type="number"
                                                    min="3"
                                                    max="30"
                                                    class="w-full rounded-lg border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-bold text-slate-800 dark:text-slate-100 py-1 px-2"
                                                />
                                            </div>
                                            <div>
                                                <label class="block text-[9.5px] font-bold text-slate-500 uppercase mb-0.5">Jeda Max (dtk)</label>
                                                <input
                                                    v-model.number="bulkWaDelayMax"
                                                    type="number"
                                                    min="4"
                                                    max="60"
                                                    class="w-full rounded-lg border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-bold text-slate-800 dark:text-slate-100 py-1 px-2"
                                                />
                                            </div>
                                            <div>
                                                <label class="block text-[9.5px] font-bold text-slate-500 uppercase mb-0.5">Pause / {{ bulkWaBatchSize }} psn</label>
                                                <input
                                                    v-model.number="bulkWaBatchPause"
                                                    type="number"
                                                    min="10"
                                                    max="120"
                                                    class="w-full rounded-lg border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-xs font-bold text-slate-800 dark:text-slate-100 py-1 px-2"
                                                />
                                            </div>
                                        </div>
                                        <p class="text-[10px] text-slate-500 dark:text-slate-400">
                                            Jeda acak meniru perilaku manusia dan otomatis jeda sejenak tiap {{ bulkWaBatchSize }} pesan.
                                        </p>
                                    </div>
                                </div>

                                <!-- 4. Target Preview List -->
                                <div class="rounded-xl border border-slate-200 dark:border-gray-700 overflow-hidden">
                                    <div class="px-3.5 py-2 bg-slate-50 dark:bg-gray-800 border-b border-slate-200 dark:border-gray-700 flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                                Daftar Penerima ({{ bulkWaTargets.length }} pelanggan)
                                            </span>
                                            <span v-if="bulkWaSummary.lost_carrier > 0" class="px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-amber-100 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300">
                                                {{ bulkWaSummary.lost_carrier }} LOS/Kabel
                                            </span>
                                            <span v-if="bulkWaSummary.recently_notified > 0" class="px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-sky-100 dark:bg-sky-950/70 text-sky-700 dark:text-sky-300">
                                                {{ bulkWaSummary.recently_notified }} Baru di-WA (&lt;60m)
                                            </span>
                                            <span v-if="bulkWaSummary.no_phone > 0" class="px-2 py-0.5 rounded-full text-[9.5px] font-bold bg-slate-200 dark:bg-gray-700 text-slate-600 dark:text-slate-300">
                                                {{ bulkWaSummary.no_phone }} Tanpa No. HP
                                            </span>
                                        </div>
                                        <input
                                            v-if="bulkWaTargets.length > 5"
                                            v-model="bulkWaPreviewSearch"
                                            type="text"
                                            placeholder="Filter penerima..."
                                            class="px-2.5 py-1 text-[11px] rounded-lg border border-slate-200 dark:border-gray-700 bg-white dark:bg-gray-900 text-slate-700 dark:text-slate-200 w-44 focus:outline-none focus:border-emerald-500"
                                        />
                                    </div>

                                    <div v-if="bulkWaLoadingTargets" class="py-8 flex flex-col items-center justify-center gap-2 text-slate-500 dark:text-slate-400">
                                        <svg class="w-6 h-6 animate-spin text-emerald-500" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                        </svg>
                                        <span class="text-xs font-semibold">Mengumpulkan pelanggan offline &amp; cek status WA Gateway...</span>
                                    </div>

                                    <div v-else-if="bulkWaTargets.length === 0" class="py-7 text-center px-4">
                                        <p class="text-xs font-bold text-slate-600 dark:text-slate-300">Belum ada pelanggan offline dengan nomor WA valid pada sumber target ini.</p>
                                        <p class="text-[11px] text-slate-400 mt-1">Pilih checkbox pelanggan offline di tabel atau ganti kategori target di atas.</p>
                                    </div>

                                    <div v-else class="max-h-48 overflow-y-auto divide-y divide-slate-100 dark:divide-gray-800">
                                        <div
                                            v-for="t in filteredBulkWaTargets"
                                            :key="t.customer_id"
                                            class="px-3.5 py-2 flex items-center justify-between gap-2 hover:bg-slate-50/80 dark:hover:bg-gray-800/50 transition-colors"
                                        >
                                            <div class="min-w-0 flex items-center gap-2.5">
                                                <span :class="['w-2 h-2 rounded-full shrink-0', t.is_lost_carrier ? 'bg-amber-500' : 'bg-rose-500']"></span>
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-1.5 flex-wrap">
                                                        <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate max-w-[190px]">{{ t.name }}</span>
                                                        <span class="font-mono text-[10.5px] text-emerald-700 dark:text-emerald-400 font-semibold">{{ t.normalized_phone || t.phone }}</span>
                                                        <span v-if="t.is_lost_carrier" class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase bg-amber-100 dark:bg-amber-950/70 text-amber-700 dark:text-amber-300">LOS</span>
                                                        <span v-if="t.recently_notified" class="px-1.5 py-0.2 rounded text-[9px] font-extrabold bg-sky-100 dark:bg-sky-950/70 text-sky-700 dark:text-sky-300">Baru di-WA</span>
                                                    </div>
                                                    <div class="text-[10px] text-slate-400 flex items-center gap-1.5 flex-wrap">
                                                        <span v-if="t.customer_code" class="font-mono">{{ t.customer_code }}</span>
                                                        <span v-if="t.area">• {{ t.area }}</span>
                                                        <span v-if="t.odp_name">• {{ t.odp_name }}</span>
                                                        <span v-if="t.disconnect_cause_label">• {{ t.disconnect_cause_label }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <button
                                                type="button"
                                                @click="removeBulkWaTarget(t.customer_id)"
                                                class="p-1 rounded-md text-slate-400 hover:text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/50 transition-colors shrink-0 cursor-pointer"
                                                title="Keluarkan dari daftar kirim"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>

                            <!-- PHASE 2: LIVE EXECUTION & REPORT -->
                            <template v-else>
                                <div class="p-4 rounded-xl bg-slate-50 dark:bg-gray-800/70 border border-slate-200 dark:border-gray-700 space-y-3">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <div class="flex items-center gap-2">
                                            <span v-if="bulkWaRunning && !bulkWaPaused" class="relative flex h-2.5 w-2.5">
                                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                                <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-emerald-500"></span>
                                            </span>
                                            <span v-else-if="bulkWaPaused" class="w-2.5 h-2.5 rounded-full bg-amber-500"></span>
                                            <span v-else-if="bulkWaAborted" class="w-2.5 h-2.5 rounded-full bg-rose-500"></span>
                                            <span v-else class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                                            <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                                {{ bulkWaRunning
                                                    ? (bulkWaPaused
                                                        ? `Dijeda (${bulkWaProcessed} / ${bulkWaTotalToRun})`
                                                        : `Mengirim WA Massal (${bulkWaProcessed} / ${bulkWaTotalToRun})...`)
                                                    : (bulkWaAborted
                                                        ? `Dihentikan Operator (${bulkWaProcessed} / ${bulkWaTotalToRun})`
                                                        : `Pengiriman Selesai (${bulkWaProcessed} / ${bulkWaTotalToRun})`) }}
                                            </span>
                                        </div>
                                        <span class="text-xs font-black text-emerald-600 dark:text-emerald-400 tabular-nums">
                                            {{ bulkWaProgressPercent }}%
                                        </span>
                                    </div>

                                    <div class="w-full h-2.5 rounded-full bg-slate-200 dark:bg-gray-700 overflow-hidden">
                                        <div
                                            class="h-full rounded-full bg-gradient-to-r from-emerald-500 to-green-600 transition-all duration-300"
                                            :style="{ width: bulkWaProgressPercent + '%' }"
                                        ></div>
                                    </div>

                                    <!-- Live Status Banner (Delay Countdown / Current Target / Pause Alert) -->
                                    <div
                                        v-if="bulkWaStatusMessage"
                                        :class="[
                                            'px-3 py-2 rounded-lg text-[11px] font-semibold border flex items-center justify-between gap-2 flex-wrap',
                                            bulkWaPaused
                                                ? 'bg-amber-50 dark:bg-amber-950/40 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200'
                                                : 'bg-white dark:bg-gray-900 border-slate-200 dark:border-gray-700 text-slate-700 dark:text-slate-200'
                                        ]"
                                    >
                                        <span class="flex-1 min-w-0">{{ bulkWaStatusMessage }}</span>
                                        <a
                                            v-if="!bulkWaGateway.connected"
                                            href="/whatsapp-blast"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="px-2.5 py-1 rounded-lg text-[10.5px] font-extrabold bg-emerald-600 hover:bg-emerald-700 text-white shrink-0 transition-colors"
                                        >
                                            📷 Scan Barcode WA ↗
                                        </a>
                                        <span v-if="bulkWaWaitSeconds > 0 && !bulkWaPaused" class="font-mono font-black text-emerald-600 dark:text-emerald-400 shrink-0 tabular-nums">
                                            {{ bulkWaWaitSeconds }}s
                                        </span>
                                    </div>

                                    <!-- Live Counters -->
                                    <div class="grid grid-cols-3 gap-2">
                                        <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-center">
                                            <p class="text-[10px] font-bold uppercase text-emerald-600 dark:text-emerald-400">Terkirim</p>
                                            <p class="text-lg font-black text-emerald-700 dark:text-emerald-300 tabular-nums">{{ bulkWaStats.sent }}</p>
                                        </div>
                                        <div class="p-2.5 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 text-center">
                                            <p class="text-[10px] font-bold uppercase text-sky-600 dark:text-sky-400">Dilewati (Online/Spam)</p>
                                            <p class="text-lg font-black text-sky-700 dark:text-sky-300 tabular-nums">{{ bulkWaStats.skipped }}</p>
                                        </div>
                                        <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-center">
                                            <p class="text-[10px] font-bold uppercase text-rose-600 dark:text-rose-400">Gagal</p>
                                            <p class="text-lg font-black text-rose-700 dark:text-rose-300 tabular-nums">{{ bulkWaStats.failed }}</p>
                                        </div>
                                    </div>
                                </div>

                                <!-- Real-Time Per-Customer Log -->
                                <div class="rounded-xl border border-slate-200 dark:border-gray-700 overflow-hidden">
                                    <div class="px-3.5 py-2 bg-slate-50 dark:bg-gray-800 border-b border-slate-200 dark:border-gray-700 flex items-center justify-between">
                                        <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Log Pengiriman Real-Time</span>
                                        <span class="text-[10px] text-slate-400 font-mono">{{ bulkWaResults.length }} entri</span>
                                    </div>
                                    <div class="max-h-64 overflow-y-auto divide-y divide-slate-100 dark:divide-gray-800">
                                        <div
                                            v-for="(res, idx) in bulkWaResults"
                                            :key="res.customer_id + '-' + idx"
                                            class="px-3.5 py-2 flex items-center justify-between gap-2 text-xs"
                                        >
                                            <div class="min-w-0 flex items-center gap-2">
                                                <span v-if="res.status === 'sent'" class="px-1.5 py-0.5 rounded text-[9.5px] font-black bg-emerald-100 dark:bg-emerald-950/70 text-emerald-700 dark:text-emerald-300 shrink-0">✓ TERKIRIM</span>
                                                <span v-else-if="res.status === 'skipped_online'" class="px-1.5 py-0.5 rounded text-[9.5px] font-black bg-sky-100 dark:bg-sky-950/70 text-sky-700 dark:text-sky-300 shrink-0">🟢 ONLINE</span>
                                                <span v-else-if="res.status?.startsWith('skipped_')" class="px-1.5 py-0.5 rounded text-[9.5px] font-black bg-slate-200 dark:bg-gray-700 text-slate-700 dark:text-slate-300 shrink-0">⏭️ LEWATI</span>
                                                <span v-else class="px-1.5 py-0.5 rounded text-[9.5px] font-black bg-rose-100 dark:bg-rose-950/70 text-rose-700 dark:text-rose-300 shrink-0">✕ GAGAL</span>
                                                <div class="min-w-0">
                                                    <p class="font-bold text-slate-800 dark:text-slate-100 truncate">
                                                        {{ res.name }} <span class="font-mono text-[10px] text-slate-400">{{ res.phone }}</span>
                                                    </p>
                                                    <p class="text-[10.5px] text-slate-500 dark:text-slate-400 truncate">{{ res.message }}</p>
                                                </div>
                                            </div>
                                            <a
                                                v-if="res.status === 'failed' && res.wa_url"
                                                :href="res.wa_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="px-2 py-1 rounded-lg text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 hover:bg-emerald-100 shrink-0"
                                            >
                                                Buka WA ↗
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Modal Footer -->
                        <div class="px-5 py-3.5 border-t border-slate-200 dark:border-gray-800 bg-slate-50/80 dark:bg-gray-900 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <template v-if="bulkWaPhase === 'configure'">
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Siap kirim ke <strong class="text-slate-800 dark:text-white">{{ bulkWaTargets.length }}</strong> pelanggan offline
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="closeBulkWaModal"
                                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-gray-800 hover:bg-slate-100 dark:hover:bg-gray-700 border border-slate-200 dark:border-gray-700 cursor-pointer"
                                    >
                                        Tutup
                                    </button>
                                    <button
                                        type="button"
                                        @click="executeBulkWa()"
                                        :disabled="bulkWaLoadingTargets || bulkWaTargets.length === 0 || !bulkWaTemplate.trim() || !bulkWaGateway.connected"
                                        class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-gradient-to-r from-emerald-600 to-green-600 hover:from-emerald-700 hover:to-green-700 shadow-sm shadow-emerald-600/20 disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/>
                                        </svg>
                                        <span>Mulai Kirim WA ({{ bulkWaTargets.length }})</span>
                                    </button>
                                </div>
                            </template>

                            <template v-else>
                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="bulkWaRunning"
                                        type="button"
                                        @click="togglePauseBulkWa"
                                        class="px-3.5 py-2 rounded-xl text-xs font-bold border transition-colors cursor-pointer"
                                        :class="bulkWaPaused
                                            ? 'bg-emerald-600 hover:bg-emerald-700 text-white border-emerald-600'
                                            : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-300'"
                                    >
                                        {{ bulkWaPaused ? '▶️ Lanjutkan' : '⏸️ Jeda' }}
                                    </button>
                                    <button
                                        v-if="bulkWaRunning"
                                        type="button"
                                        @click="abortBulkWa"
                                        class="px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 cursor-pointer"
                                    >
                                        ⏹️ Hentikan
                                    </button>
                                    <button
                                        v-if="!bulkWaRunning && bulkWaFailedTargets.length > 0"
                                        type="button"
                                        @click="retryFailedBulkWa"
                                        class="px-3.5 py-2 rounded-xl text-xs font-extrabold bg-amber-600 hover:bg-amber-700 text-white cursor-pointer"
                                    >
                                        🔁 Ulangi yang Gagal ({{ bulkWaFailedTargets.length }})
                                    </button>
                                </div>
                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="!bulkWaRunning"
                                        type="button"
                                        @click="bulkWaPhase = 'configure'"
                                        class="px-3.5 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 bg-white dark:bg-gray-800 hover:bg-slate-100 border border-slate-200 dark:border-gray-700 cursor-pointer"
                                    >
                                        ← Pengaturan
                                    </button>
                                    <button
                                        type="button"
                                        @click="closeBulkWaModal"
                                        :disabled="bulkWaRunning"
                                        class="px-4 py-2 rounded-xl text-xs font-extrabold text-white bg-slate-900 hover:bg-slate-800 disabled:opacity-45 cursor-pointer"
                                    >
                                        Selesai &amp; Tutup
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </Transition>
        </Teleport>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';
import AppLayout from '@/Layouts/AppLayout.vue';
import DataTable from '@/Components/DataTable.vue';
import { checkUserPermission } from '@/Directives/can';
import Swal from 'sweetalert2';

const props = defineProps({
    customers: { type: Object, required: true },
    areas: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    stats: {
        type: Object,
        default: () => ({
            total: 0,
            online: 0,
            offline: 0,
            health_rate: 0,
            pppoe_count: 0,
            hotspot_count: 0,
            tab_total: 0,
            tab_online: 0,
            tab_offline: 0,
            mode_pppoe_count: 0,
            mode_hotspot_count: 0,
        })
    },
    totalOnline: { type: Number, default: 0 },
    totalOffline: { type: Number, default: 0 },
});

// State Filters
const filterArea = ref(props.filters?.area_id || '');
const filterPackage = ref(props.filters?.package_id || '');
const filterStatus = ref(props.filters?.status || 'all');
const filterMode = ref(props.filters?.mode || 'all');

// Permission & Bulk Kick State
const canKick = computed(() => checkUserPermission('customers_active_suspend'));
const selectedIds = ref([]);
const selectedRowsMap = ref(new Map());

function isRowKickable(row) {
    return Boolean(row && row.is_online && row.username && row.username !== '-');
}

function isRowOfflineWaEligible(row) {
    return Boolean(row && row.status_connection === 'offline' && hasValidWaPhone(row.phone));
}

function isRowSelectable(row) {
    if (canKick.value && isRowKickable(row)) return true;
    return isRowOfflineWaEligible(row);
}

// Sinkronkan metadata baris terpilih lintas halaman & bersihkan baris yang tidak lagi eligible
watch(() => props.customers?.data, (rows) => {
    if (!Array.isArray(rows)) return;
    const nextMap = new Map(selectedRowsMap.value);
    const invalidIds = new Set();
    rows.forEach((r) => {
        if (isRowSelectable(r)) {
            if (selectedIds.value.includes(r.id)) {
                nextMap.set(r.id, r);
            }
        } else {
            invalidIds.add(r.id);
            nextMap.delete(r.id);
        }
    });
    if (invalidIds.size > 0) {
        const cleaned = selectedIds.value.filter((id) => !invalidIds.has(id));
        if (cleaned.length !== selectedIds.value.length) {
            selectedIds.value = cleaned;
        }
    }
    selectedRowsMap.value = nextMap;
}, { immediate: true });

watch(selectedIds, (ids) => {
    const nextMap = new Map();
    const currentRows = props.customers?.data || [];
    const currentById = new Map(currentRows.map((r) => [r.id, r]));

    ids.forEach((id) => {
        const row = currentById.get(id) || selectedRowsMap.value.get(id);
        if (row && isRowSelectable(row)) {
            nextMap.set(id, row);
        }
    });
    selectedRowsMap.value = nextMap;
    if (nextMap.size !== ids.length) {
        selectedIds.value = Array.from(nextMap.keys());
    }
}, { deep: true });

const selectedRowsList = computed(() => {
    return selectedIds.value
        .map((id) => selectedRowsMap.value.get(id))
        .filter((r) => r && isRowKickable(r));
});

const selectedOfflineWaRows = computed(() => {
    const seen = new Set();
    const list = [];
    selectedIds.value.forEach((id) => {
        const r = selectedRowsMap.value.get(id);
        if (!r || !isRowOfflineWaEligible(r)) return;
        const cid = r.customer_id || r.id;
        const normPhone = formatWaNumber(r.phone);
        const dedupKey = `${cid}|${normPhone}`;
        if (seen.has(dedupKey) || seen.has(`p:${normPhone}`)) return;
        seen.add(dedupKey);
        seen.add(`p:${normPhone}`);
        list.push(r);
    });
    return list;
});

const selectedSummary = computed(() => {
    let online = 0;
    let isolir = 0;
    selectedRowsList.value.forEach((r) => {
        if (r.status_connection === 'isolir' || r.status_connection === 'isolir_online') isolir++;
        else online++;
    });
    return { total: selectedRowsList.value.length, online, isolir };
});

function clearSelection() {
    selectedIds.value = [];
    selectedRowsMap.value = new Map();
}

// Smart Bulk Kick Command Center Modal State
const bulkModalOpen = ref(false);
const bulkPhase = ref('configure'); // 'configure' | 'running'
const bulkScope = ref('selected'); // 'selected' | 'filtered' | 'isolir' | 'online_all'
const bulkTargets = ref([]);
const bulkLoadingTargets = ref(false);
const bulkPreviewSearch = ref('');
const bulkSyncRadius = ref(false);
const bulkReason = ref('');
const bulkRunning = ref(false);
const bulkAborted = ref(false);
const bulkProcessed = ref(0);
const bulkTotalToRun = ref(0);
const bulkResults = ref([]);
let bulkAbortController = null;
let bulkOriginalTargetsMap = new Map();

const bulkTargetSummary = computed(() => {
    let online = 0;
    let isolir = 0;
    bulkTargets.value.forEach((t) => {
        if (t.status_connection === 'isolir' || t.status_connection === 'isolir_online') isolir++;
        else online++;
    });
    return { total: bulkTargets.value.length, online, isolir };
});

const filteredBulkTargets = computed(() => {
    const q = bulkPreviewSearch.value.trim().toLowerCase();
    if (!q) return bulkTargets.value;
    return bulkTargets.value.filter((t) =>
        [t.name, t.username, t.ip_address, t.mac_address, t.session_mac, t.area, t.package, t.customer_code]
            .some((v) => v && String(v).toLowerCase().includes(q))
    );
});

const bulkProgressPercent = computed(() => {
    if (bulkTotalToRun.value <= 0) return 0;
    return Math.min(100, Math.round((bulkProcessed.value / bulkTotalToRun.value) * 100));
});

const bulkRunStats = computed(() => {
    let kicked = 0;
    let already_offline = 0;
    let failed = 0;
    bulkResults.value.forEach((r) => {
        if (r.ok && !r.already_offline) kicked++;
        else if (r.ok && r.already_offline) already_offline++;
        else failed++;
    });
    return { kicked, already_offline, failed };
});

function getTargetKey(t) {
    if (!t) return '';
    if (t.id !== undefined && t.id !== null && String(t.id) !== '') {
        return `id:${String(t.id)}`;
    }
    return `${String(t.username || '').toLowerCase()}|${String(t.ip_address || '')}|${String(t.session_mac || t.mac_address || '').toLowerCase()}`;
}

function isHotspotRow(row) {
    return String(row?.access_mode || '').toLowerCase().includes('hotspot');
}

const bulkFailedTargets = computed(() => {
    return bulkResults.value
        .filter((r) => !r.ok)
        .map((r) => bulkOriginalTargetsMap.get(getTargetKey(r)) || bulkOriginalTargetsMap.get(String(r.username || '').toLowerCase()))
        .filter(Boolean);
});

function getCsrfHeaders() {
    const headers = {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const meta = typeof document !== 'undefined' ? document.querySelector('meta[name="csrf-token"]') : null;
    if (meta?.content) {
        headers['X-CSRF-TOKEN'] = meta.content;
    }
    if (typeof document !== 'undefined' && document.cookie) {
        const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
        if (match) {
            headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
        }
    }
    return headers;
}

function mapRowToTarget(r) {
    return {
        id: r.id,
        customer_id: r.customer_id ?? r.id,
        customer_code: r.customer_code || '',
        name: r.name || r.username,
        username: r.username,
        access_mode: r.access_mode || 'pppoe',
        ip_address: r.ip_address || null,
        mac_address: r.mac_address || null,
        session_mac: r.session_mac || null,
        nas_ip: r.nas_ip || null,
        radacctid: r.radacctid || null,
        device_index: r.device_index || null,
        device_count: r.device_count || 1,
        max_devices: r.max_devices || null,
        area: typeof r.area === 'object' ? (r.area?.name || '') : (r.area || ''),
        package: typeof r.package === 'object' ? (r.package?.name || '') : (r.package || ''),
        status_connection: r.status_connection || 'online',
    };
}

async function openBulkKickModal(preferredScope = null) {
    bulkModalOpen.value = true;
    bulkPhase.value = 'configure';
    bulkPreviewSearch.value = '';
    bulkResults.value = [];
    bulkProcessed.value = 0;
    bulkTotalToRun.value = 0;
    bulkAborted.value = false;

    const initialScope = preferredScope
        || (selectedRowsList.value.length > 0
            ? 'selected'
            : (filterStatus.value === 'isolir'
                ? 'isolir'
                : (hasActiveFilter.value ? 'filtered' : ((props.stats?.isolir_online ?? 0) > 0 && props.stats?.online === 0 ? 'isolir' : 'filtered'))));

    await selectBulkScope(initialScope);
}

async function selectBulkScope(scope) {
    bulkScope.value = scope;
    bulkPreviewSearch.value = '';

    if (scope === 'selected') {
        bulkTargets.value = selectedRowsList.value.map(mapRowToTarget);
        return;
    }

    bulkLoadingTargets.value = true;
    bulkTargets.value = [];
    try {
        const params = new URLSearchParams();
        params.set('scope', scope);
        if (scope === 'filtered') {
            if (filterArea.value) params.set('area_id', filterArea.value);
            if (filterPackage.value) params.set('package_id', filterPackage.value);
            if (filterStatus.value && filterStatus.value !== 'all') params.set('status', filterStatus.value);
            if (filterMode.value && filterMode.value !== 'all') params.set('mode', filterMode.value);
            const urlSearch = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('search') : '';
            const activeSearch = urlSearch || props.filters?.search || '';
            if (activeSearch) params.set('search', activeSearch);
        }

        const resp = await fetch(`/customers/connections/bulk-kick-targets?${params.toString()}`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: getCsrfHeaders(),
        });

        if (resp.status === 419) {
            window.location.reload();
            return;
        }
        if (!resp.ok) {
            throw new Error(`Gagal memuat target (HTTP ${resp.status})`);
        }
        const data = await resp.json();
        bulkTargets.value = Array.isArray(data.targets) ? data.targets : [];
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Memuat Target',
            text: err?.message || 'Terjadi kesalahan saat mengambil daftar sesi aktif.',
        });
    } finally {
        bulkLoadingTargets.value = false;
    }
}

function removeBulkTarget(targetKey) {
    bulkTargets.value = bulkTargets.value.filter((t) => getTargetKey(t) !== targetKey);
}

async function executeBulkKick(customList = null) {
    const list = Array.isArray(customList) ? customList : [...bulkTargets.value];
    if (list.length === 0 || bulkRunning.value) return;

    bulkPhase.value = 'running';
    bulkRunning.value = true;
    bulkAborted.value = false;
    bulkProcessed.value = 0;
    bulkTotalToRun.value = list.length;
    bulkResults.value = [];
    bulkOriginalTargetsMap = new Map();
    list.forEach((t) => {
        bulkOriginalTargetsMap.set(getTargetKey(t), t);
        const uKey = String(t.username || '').toLowerCase();
        if (!bulkOriginalTargetsMap.has(uKey)) {
            bulkOriginalTargetsMap.set(uKey, t);
        }
    });
    bulkAbortController = new AbortController();

    const CHUNK_SIZE = 5;

    try {
        for (let i = 0; i < list.length; i += CHUNK_SIZE) {
            if (bulkAborted.value) break;

            const chunk = list.slice(i, i + CHUNK_SIZE);
            const payload = {
                targets: chunk.map((t) => {
                    const perDevice = isHotspotRow(t) || Number(t.device_count || 1) > 1;
                    return {
                        id: t.id ?? null,
                        username: t.username,
                        customer_id: t.customer_id ?? (typeof t.id === 'number' ? t.id : null),
                        code: t.customer_code || null,
                        name: t.name || t.username,
                        nas_ip: t.nas_ip || null,
                        ip_address: perDevice ? (t.ip_address || null) : null,
                        mac_address: perDevice ? (t.session_mac || null) : null,
                        radacctid: perDevice ? (t.radacctid || null) : null,
                    };
                }),
                sync_radius: bulkSyncRadius.value,
                reason: bulkReason.value.trim() || null,
            };

            try {
                const resp = await fetch('/radius/online-users/bulk-disconnect', {
                    method: 'POST',
                    credentials: 'same-origin',
                    signal: bulkAbortController.signal,
                    headers: {
                        ...getCsrfHeaders(),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify(payload),
                });

                if (resp.status === 419) {
                    bulkAborted.value = true;
                    Swal.fire({
                        icon: 'warning',
                        title: 'Sesi Login Berakhir',
                        text: 'Halaman akan dimuat ulang agar token keamanan diperbarui.',
                    }).then(() => window.location.reload());
                    break;
                }

                const data = await resp.json().catch(() => ({}));
                if (!resp.ok) {
                    const errMsg = data?.message || `HTTP ${resp.status}`;
                    chunk.forEach((t) => {
                        bulkResults.value.push({
                            id: t.id ?? null,
                            username: t.username,
                            name: t.name || t.username,
                            ip_address: t.ip_address || null,
                            mac_address: t.session_mac || t.mac_address || null,
                            ok: false,
                            already_offline: false,
                            method: 'Error',
                            message: errMsg,
                        });
                    });
                } else if (Array.isArray(data.results)) {
                    bulkResults.value.push(...data.results);
                }
            } catch (err) {
                if (err?.name === 'AbortError') {
                    bulkAborted.value = true;
                    break;
                }
                chunk.forEach((t) => {
                    bulkResults.value.push({
                        id: t.id ?? null,
                        username: t.username,
                        name: t.name || t.username,
                        ip_address: t.ip_address || null,
                        mac_address: t.session_mac || t.mac_address || null,
                        ok: false,
                        already_offline: false,
                        method: 'Network Error',
                        message: err?.message || 'Koneksi terputus saat mengirim batch',
                    });
                });
            }

            bulkProcessed.value = Math.min(list.length, i + chunk.length);
        }
    } finally {
        bulkRunning.value = false;
        bulkAbortController = null;
    }
}

function abortBulkKick() {
    bulkAborted.value = true;
    if (bulkAbortController) {
        try {
            bulkAbortController.abort();
        } catch {}
    }
}

function retryFailedBulkKick() {
    const failed = [...bulkFailedTargets.value];
    if (failed.length === 0) return;
    executeBulkKick(failed);
}

function closeBulkKickModal() {
    if (bulkRunning.value) return;
    if (bulkPhase.value === 'running' && bulkResults.value.length > 0) {
        finishAndCloseBulkModal();
        return;
    }
    bulkModalOpen.value = false;
}

function finishAndCloseBulkModal() {
    if (bulkRunning.value) return;
    bulkModalOpen.value = false;
    clearSelection();
    refreshData(false);
}

// Loading & Operation States
const page = usePage();
const refreshing = ref(false);
const kicking = ref(null);

// Modal WhatsApp ke Pelanggan State
const waModalOpen = ref(false);
const waTarget = ref(null);
const waTemplateKey = ref('offline');
const waMessage = ref('');
const waSending = ref(false);
const waGatewayFallbackMsg = ref('');

const waTemplateOptions = [
    { key: 'offline', label: '🔴 Cek Offline / Gangguan' },
    { key: 'isolir', label: '🔒 Info Isolir / Tagihan' },
    { key: 'online', label: '🟢 Follow-up Koneksi' },
    { key: 'custom', label: '✏️ Pesan Bebas' },
];

function getActiveBrandName() {
    const p = page?.props || {};
    return p.current_company?.brand_name
        || p.current_company?.name
        || p.branding?.app_name
        || 'Tim Teknis';
}

function getSenderAccountName() {
    const u = page?.props?.auth?.user;
    const raw = String(u?.name || '').trim();
    return raw && raw !== '-' ? raw : 'Customer Support';
}

function hasValidWaPhone(phone) {
    return formatWaNumber(phone).length >= 9;
}

function getTimeGreeting() {
    const h = new Date().getHours();
    if (h >= 4 && h < 11) return 'Selamat pagi';
    if (h >= 11 && h < 15) return 'Selamat siang';
    if (h >= 15 && h < 18) return 'Selamat sore';
    return 'Selamat malam';
}

function buildWaTemplateMessage(row, key) {
    if (!row) return '';
    const brand = getActiveBrandName();
    const senderName = getSenderAccountName();
    const greeting = getTimeGreeting();
    const nama = row.name || 'Pelanggan';
    const kode = row.customer_code ? ` (${row.customer_code})` : '';
    const paket = typeof row.package === 'object' ? (row.package?.name || '') : (row.package || '');
    const paketLine = paket ? `• Paket Layanan: ${paket}` : '';
    const causeHuman = row.disconnect_cause ? humanizeDisconnectCause(row.disconnect_cause) : '';
    const lastTime = row.last_logout ? `${formatDate(row.last_logout)} (${formatTimeAgo(row.last_logout)})` : '';
    const portalUrl = buildCompanyPortalUrl(page.props, row.company_id, '/login?portal=customer');
    const isolirUrl = buildCompanyPortalUrl(
        page.props,
        row.company_id,
        row.customer_code ? `/isolir?q=${encodeURIComponent(row.customer_code)}` : '/isolir'
    );

    if (key === 'offline') {
        const isLostCarrier = String(row.disconnect_cause || '').toLowerCase().includes('lost-carrier')
            || String(row.disconnect_cause || '').toLowerCase().includes('lost carrier');
        const detailLines = [
            lastTime ? `• Terakhir Terhubung: ${lastTime}` : null,
            paketLine || null,
        ].filter(Boolean).join('\n');

        return `Yth. Bapak/Ibu *${nama}*${kode},\n${greeting}.\n\n`
            + `Melalui sistem monitoring jaringan *${brand}*, kami mendeteksi bahwa layanan internet Anda saat ini sedang dalam status *OFFLINE*.`
            + (detailLines ? `\n${detailLines}` : '')
            + `\n\n`
            + (isLostCarrier
                ? `Mohon kesediaannya untuk memastikan perangkat modem/ONT di lokasi dalam keadaan menyala, kabel terpasang dengan baik, serta menginformasikan apabila lampu indikator *LOS* berkedip merah.`
                : `Mohon konfirmasinya apakah perangkat modem/router sedang dimatikan atau saat ini terdapat kendala pada koneksi internet Anda.`)
            + `\n\nApabila memerlukan bantuan pengecekan lebih lanjut, silakan membalas pesan ini agar tim teknis kami dapat segera menindaklanjutinya.\n\n`
            + `Hormat kami,\n*${senderName}*\nTim Support *${brand}*`;
    }

    if (key === 'isolir') {
        return `Yth. Bapak/Ibu *${nama}*${kode},\n${greeting}.\n\n`
            + `Kami menginformasikan bahwa layanan internet *${brand}* Anda saat ini sedang dalam status *ISOLIR / NONAKTIF SEMENTARA*.`
            + (paketLine ? `\n${paketLine}` : '')
            + `\n• Cek Status & Bayar Online: ${isolirUrl}`
            + `\n\nUntuk mengaktifkan kembali layanan internet Anda secara otomatis, mohon kesediaannya untuk menyelesaikan pembayaran tagihan melalui tautan di atas. Apabila Bapak/Ibu sudah melakukan pembayaran, silakan membalas pesan ini.\n\n`
            + `Terima kasih atas perhatian dan kerja samanya.\n\n`
            + `Hormat kami,\n*${senderName}*\nTim Layanan Pelanggan *${brand}*`;
    }

    if (key === 'online') {
        return `Yth. Bapak/Ibu *${nama}*${kode},\n${greeting}.\n\n`
            + `Kami dari *${brand}* ingin mengonfirmasi bahwa layanan internet Anda`
            + (paket ? ` (*${paket}*)` : '')
            + ` saat ini terpantau *ONLINE* dan beroperasi dengan normal.\n`
            + `• Portal Pelanggan: ${portalUrl}\n\n`
            + `Apabila Bapak/Ibu mengalami kendala jaringan atau membutuhkan bantuan teknis maupun informasi layanan, jangan ragu untuk menghubungi kami melalui pesan ini.\n\n`
            + `Terima kasih telah mempercayakan layanan internet Anda kepada *${brand}*.\n\n`
            + `Hormat kami,\n*${senderName}*\nTim Support *${brand}*`;
    }

    return `Yth. Bapak/Ibu *${nama}*${kode},\n${greeting}.\n\n\n\n`
        + `Hormat kami,\n*${senderName}*\nTim *${brand}*`;
}

function openWaModal(row) {
    if (!row || !hasValidWaPhone(row.phone)) return;
    waTarget.value = row;
    waGatewayFallbackMsg.value = '';
    const defaultKey = (row.status_connection === 'isolir_online' || row.status_connection === 'isolir_offline')
        ? 'isolir'
        : (row.status_connection === 'online' ? 'online' : 'offline');
    waTemplateKey.value = defaultKey;
    waMessage.value = buildWaTemplateMessage(row, defaultKey);
    waModalOpen.value = true;
}

function applyWaTemplate(key) {
    waTemplateKey.value = key;
    waMessage.value = buildWaTemplateMessage(waTarget.value, key);
}

function closeWaModal() {
    if (waSending.value) return;
    waModalOpen.value = false;
    waGatewayFallbackMsg.value = '';
}

function openDirectWaLink() {
    if (!waTarget.value?.phone || !waMessage.value.trim()) return;
    const phone = formatWaNumber(waTarget.value.phone);
    if (!phone) return;
    const url = `https://wa.me/${phone}?text=${encodeURIComponent(waMessage.value.trim())}`;
    window.open(url, '_blank', 'noopener,noreferrer');
}

async function sendViaWaGateway() {
    if (!waTarget.value || !waMessage.value.trim() || waSending.value) return;
    const customerId = waTarget.value.customer_id || waTarget.value.id;
    waSending.value = true;
    waGatewayFallbackMsg.value = '';

    try {
        const resp = await fetch(`/customers/${customerId}/send-connection-wa`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                ...getCsrfHeaders(),
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                message: waMessage.value.trim(),
                phone: waTarget.value.phone,
                delivery: 'gateway',
                status_connection: waTarget.value.status_connection || '',
            }),
        });

        if (resp.status === 419) {
            window.location.reload();
            return;
        }

        const data = await resp.json().catch(() => ({}));
        if (resp.ok && data.success) {
            waModalOpen.value = false;
            Swal.fire({
                icon: 'success',
                title: 'WhatsApp Terkirim',
                text: data.message || `Pesan berhasil dikirim ke ${waTarget.value.name}.`,
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true,
            });
        } else {
            waGatewayFallbackMsg.value = data.message || 'Gagal mengirim via WA Gateway. Silakan klik "Buka WA Web / App" untuk kirim manual.';
        }
    } catch (err) {
        waGatewayFallbackMsg.value = err?.message || 'Koneksi ke server terputus. Silakan gunakan tombol "Buka WA Web / App".';
    } finally {
        waSending.value = false;
    }
}

// =========================================================================
// SMART BULK OFFLINE WHATSAPP BROADCAST ENGINE (ANTI-BANNED & LIVE RE-CHECK)
// =========================================================================
const bulkWaModalOpen = ref(false);
const bulkWaPhase = ref('configure'); // 'configure' | 'running'
const bulkWaScope = ref('filtered'); // 'selected' | 'filtered' | 'offline_all' | 'lost_carrier' | 'pppoe_offline' | 'hotspot_offline'
const bulkWaTargets = ref([]);
const bulkWaLoadingTargets = ref(false);
const bulkWaPreviewSearch = ref('');
const bulkWaSummary = ref({
    total: 0,
    no_phone: 0,
    duplicate_phone: 0,
    recently_notified: 0,
    lost_carrier: 0,
    pppoe: 0,
    hotspot: 0,
    scope_counts: {},
});
const bulkWaGateway = ref({ connected: false, phone: null, message: '' });

const bulkWaPresetKey = ref('confirm_offline');
const bulkWaTemplate = ref('');
const bulkWaSkipIfOnline = ref(true);
const bulkWaSkipRecentMinutes = ref(60);
const bulkWaDelayMin = ref(5);
const bulkWaDelayMax = ref(10);
const bulkWaBatchSize = ref(20);
const bulkWaBatchPause = ref(25);

const bulkWaRunning = ref(false);
const bulkWaPaused = ref(false);
const bulkWaAborted = ref(false);
const bulkWaProcessed = ref(0);
const bulkWaTotalToRun = ref(0);
const bulkWaResults = ref([]);
const bulkWaStatusMessage = ref('');
const bulkWaWaitSeconds = ref(0);
let bulkWaAbortController = null;
let bulkWaOriginalTargetsMap = new Map();

const bulkWaPresetOptions = [
    { key: 'confirm_offline', label: '🔍 Konfirmasi Offline' },
    { key: 'los_outage', label: '🔴 Gangguan Kabel / LOS' },
    { key: 'maintenance', label: '🔧 Info Maintenance' },
    { key: 'custom', label: '✏️ Pesan Bebas' },
];

const bulkWaVariables = [
    '{nama}', '{id_pelanggan}', '{paket}', '{area}', '{odp}',
    '{terakhir_online}', '{penyebab}', '{salam}', '{perusahaan}', '{pengirim}',
];

function getBulkWaPresetTemplate(key) {
    if (key === 'los_outage') {
        return `{Yth.|Halo} Bapak/Ibu *{nama}* ({id_pelanggan}),\n{salam}.\n\n`
            + `🔴 Berdasarkan pantauan tim NOC *{perusahaan}*, koneksi internet Anda ({paket}) terdeteksi sedang *OFFLINE* dengan indikasi *{penyebab}*.\n`
            + `📍 Area/ODP: {area} / {odp}\n`
            + `🕒 Terakhir Terhubung: {terakhir_online}\n\n`
            + `{Mohon bantuannya untuk memastikan|Mohon dicek} apakah perangkat modem/ONT menyala dan lampu indikator *LOS* berkedip merah. {Jika lampu LOS merah, balas pesan ini agar tim teknisi kami segera meluncur ke lokasi.|Silakan balas pesan ini jika membutuhkan pengecekan teknisi segera.}\n\n`
            + `Terima kasih atas kerja samanya.\n*{pengirim}* — Tim NOC *{perusahaan}*`;
    }
    if (key === 'maintenance') {
        return `{Yth.|Halo} Bapak/Ibu *{nama}* ({id_pelanggan}),\n{salam}.\n\n`
            + `🔧 Kami menginformasikan bahwa saat ini tim teknis *{perusahaan}* sedang melakukan *perbaikan / pemeliharaan jaringan* di area *{area}* (ODP {odp}), sehingga layanan internet *{paket}* Anda sementara terpantau *OFFLINE*.\n\n`
            + `Tim kami sedang bekerja maksimal agar koneksi segera kembali normal. Kami mohon maaf atas ketidaknyamanan ini dan terima kasih atas pengertian Bapak/Ibu.\n\n`
            + `Hormat kami,\n*{pengirim}* — Tim Support *{perusahaan}*`;
    }
    if (key === 'custom') {
        return `{Yth.|Halo} Bapak/Ibu *{nama}* ({id_pelanggan}),\n{salam}.\n\n\n\nHormat kami,\n*{pengirim}* — *{perusahaan}*`;
    }
    return `{Yth.|Halo} Bapak/Ibu *{nama}* ({id_pelanggan}),\n{salam}.\n\n`
        + `📡 Melalui sistem monitoring jaringan *{perusahaan}*, kami mendeteksi layanan internet *{paket}* Anda saat ini sedang dalam status *OFFLINE*.\n`
        + `🕒 Terakhir Terhubung: {terakhir_online}\n`
        + `ℹ️ Status: {penyebab}\n\n`
        + `{Mohon konfirmasinya apakah perangkat modem/ONT sedang dimatikan atau saat ini terdapat kendala jaringan di lokasi Anda?|Apakah perangkat modem di rumah sedang dimatikan, atau sedang mengalami kendala koneksi internet?}\n\n`
        + `Silakan balas pesan ini apabila memerlukan bantuan pengecekan dari tim teknis kami.\n\n`
        + `Hormat kami,\n*{pengirim}* — Tim Support *{perusahaan}*`;
}

function applyBulkWaPreset(key) {
    bulkWaPresetKey.value = key;
    bulkWaTemplate.value = getBulkWaPresetTemplate(key);
}

function insertBulkWaVariable(variable) {
    bulkWaTemplate.value = (bulkWaTemplate.value || '') + variable;
}

const filteredBulkWaTargets = computed(() => {
    const q = bulkWaPreviewSearch.value.trim().toLowerCase();
    if (!q) return bulkWaTargets.value;
    return bulkWaTargets.value.filter((t) =>
        [t.name, t.customer_code, t.phone, t.normalized_phone, t.area, t.odp_name, t.package, t.disconnect_cause_label]
            .some((v) => v && String(v).toLowerCase().includes(q))
    );
});

const bulkWaLivePreview = computed(() => {
    const tpl = bulkWaTemplate.value || '';
    if (!tpl.trim()) return 'Ketik template pesan untuk melihat pratinjau...';
    const sample = bulkWaTargets.value[0] || {
        name: 'Budi Santoso',
        customer_code: 'CUS-001234',
        package: 'INTERNET HEBAT 20 MBPS',
        area: 'BC 1',
        odp_name: 'ODP-01',
        last_logout: new Date().toISOString(),
        disconnect_cause_label: 'Kabel Lepas / Redaman (LOS)',
    };
    const lastLogoutStr = sample.last_logout ? `${formatDate(sample.last_logout)} WIB` : '-';
    const replacements = {
        '{nama}': sample.name || 'Pelanggan',
        '{id_pelanggan}': sample.customer_code || '-',
        '{paket}': (typeof sample.package === 'object' ? sample.package?.name : sample.package) || 'Paket Internet',
        '{area}': sample.area || '-',
        '{odp}': sample.odp_name || '-',
        '{terakhir_online}': lastLogoutStr,
        '{penyebab}': sample.disconnect_cause_label || humanizeDisconnectCause(sample.disconnect_cause) || 'Koneksi Terputus',
        '{perusahaan}': getActiveBrandName(),
        '{salam}': getTimeGreeting(),
        '{pengirim}': getSenderAccountName(),
    };
    let text = tpl;
    Object.entries(replacements).forEach(([k, v]) => {
        text = text.split(k).join(v);
    });
    // Resolve spintax preview (ambil opsi pertama)
    return text.replace(/\{([^{}|]+\|[^{}]+)\}/g, (_, group) => group.split('|')[0]);
});

const bulkWaEstimatedDuration = computed(() => {
    const n = bulkWaTargets.value.length;
    if (n <= 1) return '< 5 detik';
    const minD = Math.max(3, Number(bulkWaDelayMin.value) || 5);
    const maxD = Math.max(minD + 1, Number(bulkWaDelayMax.value) || 10);
    const avgDelay = (minD + maxD) / 2;
    const bSize = Math.max(5, Number(bulkWaBatchSize.value) || 20);
    const bPause = Math.max(10, Number(bulkWaBatchPause.value) || 25);
    const totalSec = Math.round((n - 1) * avgDelay + Math.floor((n - 1) / bSize) * bPause + n * 1.2);
    if (totalSec < 60) return `±${totalSec} detik`;
    const mins = Math.floor(totalSec / 60);
    const secs = totalSec % 60;
    return `±${mins} mnt ${secs} dtk`;
});

const bulkWaProgressPercent = computed(() => {
    if (bulkWaTotalToRun.value <= 0) return 0;
    return Math.min(100, Math.round((bulkWaProcessed.value / bulkWaTotalToRun.value) * 100));
});

const bulkWaStats = computed(() => {
    let sent = 0;
    let skipped = 0;
    let failed = 0;
    bulkWaResults.value.forEach((r) => {
        if (r.status === 'sent') sent++;
        else if (r.status && r.status.startsWith('skipped_')) skipped++;
        else failed++;
    });
    return { sent, skipped, failed };
});

const bulkWaFailedTargets = computed(() => {
    return bulkWaResults.value
        .filter((r) => r.status === 'failed')
        .map((r) => bulkWaOriginalTargetsMap.get(r.customer_id))
        .filter(Boolean);
});

function mapOfflineRowToWaTarget(r) {
    const cid = r.customer_id || r.id;
    const causeLower = String(r.disconnect_cause || '').toLowerCase();
    return {
        id: cid,
        customer_id: cid,
        company_id: r.company_id || 1,
        customer_code: r.customer_code || '',
        name: r.name || 'Pelanggan',
        phone: r.phone || '',
        normalized_phone: formatWaNumber(r.phone),
        area: r.area || '',
        package: typeof r.package === 'object' ? (r.package?.name || '') : (r.package || ''),
        username: r.username || '-',
        access_mode: r.access_mode || 'pppoe',
        odp_name: r.odp_name || '',
        last_logout: r.last_logout || null,
        disconnect_cause: r.disconnect_cause || null,
        disconnect_cause_label: humanizeDisconnectCause(r.disconnect_cause),
        is_lost_carrier: causeLower.includes('lost-carrier') || causeLower.includes('lost carrier'),
        recently_notified: false,
        status_connection: 'offline',
    };
}

async function openBulkWaModal(preferredScope = null) {
    bulkWaModalOpen.value = true;
    bulkWaPhase.value = 'configure';
    bulkWaPreviewSearch.value = '';
    bulkWaResults.value = [];
    bulkWaProcessed.value = 0;
    bulkWaTotalToRun.value = 0;
    bulkWaPaused.value = false;
    bulkWaAborted.value = false;
    bulkWaStatusMessage.value = '';
    bulkWaWaitSeconds.value = 0;

    if (!bulkWaTemplate.value.trim()) {
        applyBulkWaPreset('confirm_offline');
    }

    const initialScope = preferredScope
        || (selectedOfflineWaRows.value.length > 0
            ? 'selected'
            : (hasActiveFilter.value ? 'filtered' : 'offline_all'));

    await selectBulkWaScope(initialScope);
}

async function selectBulkWaScope(scope) {
    bulkWaScope.value = scope;
    bulkWaPreviewSearch.value = '';

    if (scope === 'selected') {
        const mapped = selectedOfflineWaRows.value.map(mapOfflineRowToWaTarget);
        bulkWaTargets.value = mapped;
        bulkWaSummary.value = {
            ...bulkWaSummary.value,
            total: mapped.length,
            no_phone: 0,
            lost_carrier: mapped.filter((t) => t.is_lost_carrier).length,
        };
        // Selalu segarkan status WA Gateway & badge scope lintas halaman secara ringan
        fetchBulkWaTargetsFromServer('filtered', true);
        return;
    }

    await fetchBulkWaTargetsFromServer(scope, false);
}

async function fetchBulkWaTargetsFromServer(scope, metaOnly = false) {
    if (!metaOnly) {
        bulkWaLoadingTargets.value = true;
        bulkWaTargets.value = [];
    }
    try {
        const params = new URLSearchParams();
        params.set('scope', scope);
        if (filterArea.value) params.set('area_id', filterArea.value);
        if (filterPackage.value) params.set('package_id', filterPackage.value);
        if (filterMode.value && filterMode.value !== 'all') params.set('mode', filterMode.value);
        const urlSearch = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('search') : '';
        const activeSearch = urlSearch || props.filters?.search || '';
        if (activeSearch) params.set('search', activeSearch);

        const resp = await fetch(`/customers/connections/bulk-offline-wa-targets?${params.toString()}`, {
            method: 'GET',
            credentials: 'same-origin',
            headers: getCsrfHeaders(),
        });
        if (resp.status === 419) {
            window.location.reload();
            return;
        }
        if (!resp.ok) {
            throw new Error(`Gagal memuat daftar pelanggan offline (HTTP ${resp.status})`);
        }
        const data = await resp.json();
        if (data.gateway) {
            bulkWaGateway.value = data.gateway;
        }
        if (data.anti_ban) {
            bulkWaDelayMin.value = Math.max(3, Number(data.anti_ban.delay_min) || 5);
            bulkWaDelayMax.value = Math.max(bulkWaDelayMin.value + 1, Number(data.anti_ban.delay_max) || 10);
            bulkWaBatchSize.value = Math.max(5, Number(data.anti_ban.batch_size) || 20);
            bulkWaBatchPause.value = Math.max(10, Number(data.anti_ban.batch_pause) || 25);
        }
        if (data.summary) {
            if (metaOnly) {
                bulkWaSummary.value = {
                    ...bulkWaSummary.value,
                    scope_counts: data.summary.scope_counts || {},
                };
            } else {
                bulkWaSummary.value = data.summary;
            }
        }
        if (!metaOnly) {
            bulkWaTargets.value = Array.isArray(data.targets) ? data.targets : [];
        }
    } catch (err) {
        if (!metaOnly) {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Memuat Target Offline',
                text: err?.message || 'Terjadi kesalahan saat mengambil daftar pelanggan offline.',
            });
        }
    } finally {
        if (!metaOnly) {
            bulkWaLoadingTargets.value = false;
        }
    }
}

function removeBulkWaTarget(customerId) {
    bulkWaTargets.value = bulkWaTargets.value.filter((t) => t.customer_id !== customerId);
}

async function waitWithAntiBanCountdown(seconds, nextTargetName, isBatchPause = false) {
    bulkWaWaitSeconds.value = seconds;
    for (let s = seconds; s > 0; s--) {
        if (bulkWaAborted.value) break;
        while (bulkWaPaused.value && !bulkWaAborted.value) {
            await new Promise((r) => setTimeout(r, 300));
        }
        if (bulkWaAborted.value) break;
        bulkWaWaitSeconds.value = s;
        bulkWaStatusMessage.value = isBatchPause
            ? `🛡️ Istirahat batch anti-banned (${s} dtk) sebelum lanjut ke ${nextTargetName}...`
            : `⏱️ Jeda acak anti-banned (${s} dtk) menuju ${nextTargetName}...`;
        await new Promise((r) => setTimeout(r, 1000));
    }
    bulkWaWaitSeconds.value = 0;
}

async function executeBulkWa(customList = null) {
    const list = Array.isArray(customList) ? customList : [...bulkWaTargets.value];
    if (list.length === 0 || bulkWaRunning.value || !bulkWaTemplate.value.trim()) return;

    bulkWaPhase.value = 'running';
    bulkWaRunning.value = true;
    bulkWaPaused.value = false;
    bulkWaAborted.value = false;
    bulkWaProcessed.value = 0;
    bulkWaTotalToRun.value = list.length;
    bulkWaResults.value = [];
    bulkWaStatusMessage.value = 'Memulai pengiriman WA Massal Pelanggan Offline...';
    bulkWaWaitSeconds.value = 0;

    bulkWaOriginalTargetsMap = new Map();
    list.forEach((t) => bulkWaOriginalTargetsMap.set(t.customer_id, t));
    bulkWaAbortController = new AbortController();

    const minDelay = Math.max(3, Math.min(30, Number(bulkWaDelayMin.value) || 5));
    const maxDelay = Math.max(minDelay + 1, Math.min(60, Number(bulkWaDelayMax.value) || 10));
    const bSize = Math.max(5, Math.min(100, Number(bulkWaBatchSize.value) || 20));
    const bPause = Math.max(10, Math.min(120, Number(bulkWaBatchPause.value) || 25));

    let consecutiveGatewayErrors = 0;
    let sentCounter = 0;

    try {
        for (let i = 0; i < list.length; i++) {
            if (bulkWaAborted.value) break;

            while (bulkWaPaused.value && !bulkWaAborted.value) {
                await new Promise((r) => setTimeout(r, 300));
            }
            if (bulkWaAborted.value) break;

            const target = list[i];
            bulkWaStatusMessage.value = `📤 Mengirim (${i + 1}/${list.length}) ke ${target.name} (${target.normalized_phone || target.phone})...`;

            let entry = {
                customer_id: target.customer_id,
                name: target.name,
                phone: target.normalized_phone || target.phone,
                status: 'failed',
                message: 'Gagal mengirim pesan.',
                wa_url: null,
            };

            try {
                const resp = await fetch('/customers/connections/bulk-offline-wa-send', {
                    method: 'POST',
                    credentials: 'same-origin',
                    signal: bulkWaAbortController.signal,
                    headers: {
                        ...getCsrfHeaders(),
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        customer_id: target.customer_id,
                        template: bulkWaTemplate.value,
                        skip_if_online: bulkWaSkipIfOnline.value,
                        skip_recent_minutes: bulkWaSkipRecentMinutes.value,
                        last_logout: target.last_logout || null,
                        disconnect_cause: target.disconnect_cause || null,
                    }),
                });

                if (resp.status === 419) {
                    window.location.reload();
                    return;
                }

                const data = await resp.json().catch(() => ({}));
                entry = {
                    customer_id: target.customer_id,
                    name: target.name,
                    phone: data.phone || target.normalized_phone || target.phone,
                    status: data.status || (resp.ok && data.success ? 'sent' : 'failed'),
                    message: data.message || (resp.ok ? 'Selesai' : `HTTP ${resp.status}`),
                    wa_url: data.wa_url || null,
                };

                if (entry.status === 'sent') {
                    sentCounter++;
                    consecutiveGatewayErrors = 0;
                    bulkWaGateway.value.connected = true;
                } else if (entry.status === 'failed' && data.gateway_offline) {
                    consecutiveGatewayErrors++;
                    bulkWaGateway.value = {
                        ...bulkWaGateway.value,
                        connected: false,
                        phone: null,
                        message: entry.message,
                    };
                } else if (entry.status?.startsWith('skipped_')) {
                    consecutiveGatewayErrors = 0;
                }
            } catch (err) {
                if (err?.name === 'AbortError' || bulkWaAborted.value) {
                    break;
                }
                entry.message = err?.message || 'Koneksi jaringan ke server terputus.';
                consecutiveGatewayErrors++;
            }

            bulkWaResults.value.unshift(entry);
            bulkWaProcessed.value++;

            // Auto-Pause SEKETIKA saat WA Gateway terputus / belum scan barcode agar sisa antrean tidak terbuang gagal
            if (consecutiveGatewayErrors >= 1 && !bulkWaGateway.value.connected && i < list.length - 1) {
                bulkWaPaused.value = true;
                bulkWaStatusMessage.value = '⚠️ Dijeda otomatis: WhatsApp Gateway terputus / perlu scan barcode. Hubungkan WA lalu klik "Lanjutkan" (atau "Ulangi yang Gagal" setelah selesai).';
                consecutiveGatewayErrors = 0;
                continue;
            }
            if (consecutiveGatewayErrors >= 3 && i < list.length - 1) {
                bulkWaPaused.value = true;
                bulkWaStatusMessage.value = '⚠️ Dijeda otomatis: Terjadi 3x kegagalan koneksi beruntun. Cek koneksi WA lalu klik Lanjutkan.';
                consecutiveGatewayErrors = 0;
                continue;
            }

            // Jeda anti-banned hanya diterapkan jika pesan benar-benar terkirim & masih ada target berikutnya
            if (i < list.length - 1 && !bulkWaAborted.value && entry.status === 'sent') {
                const nextTarget = list[i + 1];
                if (sentCounter > 0 && sentCounter % bSize === 0) {
                    await waitWithAntiBanCountdown(bPause, nextTarget.name, true);
                } else {
                    const randSec = Math.floor(Math.random() * (maxDelay - minDelay + 1)) + minDelay;
                    await waitWithAntiBanCountdown(randSec, nextTarget.name, false);
                }
            }
        }
    } finally {
        bulkWaRunning.value = false;
        bulkWaPaused.value = false;
        bulkWaWaitSeconds.value = 0;
        bulkWaAbortController = null;
        bulkWaStatusMessage.value = bulkWaAborted.value
            ? `⏹️ Pengiriman dihentikan oleh operator (${bulkWaStats.value.sent} terkirim, ${bulkWaStats.value.skipped} dilewati, ${bulkWaStats.value.failed} gagal).`
            : `✅ Pengiriman selesai! ${bulkWaStats.value.sent} terkirim, ${bulkWaStats.value.skipped} dilewati otomatis, ${bulkWaStats.value.failed} gagal.`;
    }
}

function togglePauseBulkWa() {
    if (!bulkWaRunning.value) return;
    bulkWaPaused.value = !bulkWaPaused.value;
    if (bulkWaPaused.value) {
        bulkWaStatusMessage.value = '⏸️ Pengiriman dijeda oleh operator. Klik "Lanjutkan" untuk meneruskan antrean.';
    }
}

function abortBulkWa() {
    bulkWaAborted.value = true;
    bulkWaPaused.value = false;
    if (bulkWaAbortController) {
        try {
            bulkWaAbortController.abort();
        } catch {}
    }
}

function retryFailedBulkWa() {
    const failed = [...bulkWaFailedTargets.value];
    if (failed.length === 0) return;
    executeBulkWa(failed);
}

function closeBulkWaModal() {
    if (bulkWaRunning.value) return;
    bulkWaModalOpen.value = false;
}

// NOC Auto-Refresh Engine (30s) — otomatis dijeda saat memilih checkbox / modal bulk kick / modal WA terbuka
const autoRefreshEnabled = ref(true);
const countdown = ref(30);
let timerInterval = null;

const autoRefreshPaused = computed(() => {
    return selectedIds.value.length > 0
        || bulkModalOpen.value
        || bulkRunning.value
        || waModalOpen.value
        || bulkWaModalOpen.value
        || bulkWaRunning.value;
});

function startAutoRefreshTimer() {
    stopAutoRefreshTimer();
    countdown.value = 30;
    timerInterval = setInterval(() => {
        if (!autoRefreshEnabled.value || autoRefreshPaused.value || refreshing.value || kicking.value) {
            return;
        }
        if (countdown.value > 1) {
            countdown.value--;
        } else {
            countdown.value = 30;
            refreshData(true);
        }
    }, 1000);
}

function stopAutoRefreshTimer() {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
}

function toggleAutoRefresh() {
    autoRefreshEnabled.value = !autoRefreshEnabled.value;
    if (autoRefreshEnabled.value) {
        startAutoRefreshTimer();
    }
}

onMounted(() => {
    startAutoRefreshTimer();
});

onUnmounted(() => {
    stopAutoRefreshTimer();
    if (bulkAbortController) {
        try {
            bulkAbortController.abort();
        } catch {}
    }
    if (bulkWaAbortController) {
        bulkWaAborted.value = true;
        try {
            bulkWaAbortController.abort();
        } catch {}
    }
});

// Watch props.filters to keep reactive state in sync
// Dynamic Columns Definition
const columns = computed(() => {
    let modeLabel = 'AKUN & MODE';
    if (filterMode.value === 'pppoe') modeLabel = 'AKUN PPPoE';
    else if (filterMode.value === 'hotspot') modeLabel = 'AKUN HOTSPOT';

    return [
        { key: 'index', label: '#', class: 'w-10 text-center' },
        { key: 'name', label: 'PELANGGAN' },
        { key: 'actions', label: 'AKSI', class: 'text-left w-40' },
        { key: 'status_session', label: 'STATUS & IP' },
        { key: 'package_area', label: 'PAKET & AREA' },
        { key: 'credentials', label: modeLabel },
        { key: 'uptime_activity', label: 'METRIK / SESI TERAKHIR' },
    ];
});

// Search Route with contextual query params
const currentSearchRoute = computed(() => {
    const params = new URLSearchParams();
    if (filterArea.value) params.set('area_id', filterArea.value);
    if (filterPackage.value) params.set('package_id', filterPackage.value);
    if (filterStatus.value && filterStatus.value !== 'all') params.set('status', filterStatus.value);
    if (filterMode.value && filterMode.value !== 'all') params.set('mode', filterMode.value);
    const qs = params.toString();
    return qs ? `/customers/online?${qs}` : '/customers/online';
});

// Table Filters passed to DataTable search query
const tableFilters = computed(() => {
    return {
        area_id: filterArea.value || undefined,
        package_id: filterPackage.value || undefined,
        status: filterStatus.value !== 'all' ? filterStatus.value : undefined,
        mode: filterMode.value !== 'all' ? filterMode.value : undefined,
    };
});

const hasActiveFilter = computed(() => {
    return Boolean(
        filterArea.value ||
        filterPackage.value ||
        (filterStatus.value && filterStatus.value !== 'all') ||
        (filterMode.value && filterMode.value !== 'all') ||
        props.filters?.search
    );
});

// Filter Handlers
function applyFilters() {
    const urlParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
    const currentSearch = urlParams.get('search') || props.filters?.search || undefined;

    router.get('/customers/online', {
        search: currentSearch || undefined,
        area_id: filterArea.value || undefined,
        package_id: filterPackage.value || undefined,
        status: filterStatus.value || 'all',
        mode: filterMode.value || 'all',
    }, {
        preserveState: true,
        preserveScroll: true,
    });
}

function filterCardStatus(status) {
    if (filterStatus.value === status) {
        filterStatus.value = 'all';
    } else {
        filterStatus.value = status;
    }
    applyFilters();
}

function filterCardMode(mode) {
    if (filterMode.value === mode) {
        filterMode.value = 'all';
    } else {
        filterMode.value = mode;
    }
    applyFilters();
}

function filterStatusTab(status) {
    filterStatus.value = status;
    applyFilters();
}

function filterModePill(mode) {
    filterMode.value = mode;
    applyFilters();
}

function resetAllFilters() {
    filterArea.value = '';
    filterPackage.value = '';
    filterStatus.value = 'all';
    filterMode.value = 'all';
    router.get('/customers/online', {}, {
        preserveState: true,
        preserveScroll: true,
    });
}

// Watch props.filters to sync local state
watch(() => props.filters, (newFilters) => {
    filterArea.value = newFilters?.area_id || '';
    filterPackage.value = newFilters?.package_id || '';
    filterStatus.value = newFilters?.status || 'all';
    filterMode.value = newFilters?.mode || 'all';
}, { deep: true });

// Refresh Data
function refreshData(silent = false) {
    if (!silent) refreshing.value = true;
    router.reload({
        only: ['customers', 'stats', 'totalOnline', 'totalOffline'],
        onFinish: () => {
            refreshing.value = false;
            countdown.value = 30;
        },
    });
}

// Kick Sesi Session (mendukung kick per perangkat khusus Hotspot multi-device)
function kickSession(row) {
    if (!row.username) return;

    const perDevice = isHotspotRow(row) || Number(row.device_count || 1) > 1;
    const deviceDetail = [
        row.device_index && row.device_count > 1 ? `Device ${row.device_index}/${row.device_count}` : null,
        row.ip_address ? `IP ${row.ip_address}` : null,
        row.session_mac ? `MAC ${row.session_mac}` : null,
    ].filter(Boolean).join(' • ');

    const confirmHtml = perDevice && deviceDetail
        ? `Apakah Anda yakin ingin memutuskan sesi perangkat <b>${deviceDetail}</b> milik <b>${row.name}</b> (${row.username})?${row.device_count > 1 ? '<br><small class="text-slate-500">Perangkat lain milik pelanggan ini tetap tersambung.</small>' : ''}`
        : `Apakah Anda yakin ingin memutuskan sesi koneksi online pelanggan <b>${row.name}</b> (${row.username}) di Mikrotik?`;

    Swal.fire({
        title: row.device_count > 1 ? 'Kick Perangkat Ini?' : 'Kick Sesi Online?',
        html: confirmHtml,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: row.device_count > 1 ? 'Ya, Kick Perangkat!' : 'Ya, Kick Sesi!',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    }).then((result) => {
        if (result.isConfirmed) {
            kicking.value = row.id;
            router.post('/radius/online-users/disconnect', {
                username: row.username,
                code: row.customer_code || undefined,
                nasipaddress: row.nas_ip || undefined,
                framedipaddress: perDevice ? (row.ip_address || undefined) : undefined,
                callingstationid: perDevice ? (row.session_mac || undefined) : undefined,
                radacctid: perDevice ? (row.radacctid || undefined) : undefined,
            }, {
                preserveScroll: true,
                onSuccess: (pageRes) => {
                    const flash = pageRes?.props?.flash || {};
                    if (flash.error) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Gagal',
                            text: flash.error,
                        });
                        return;
                    }
                    if (flash.info) {
                        Swal.fire({
                            icon: 'info',
                            title: 'Informasi',
                            text: flash.info,
                        });
                        refreshData(true);
                        return;
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: flash.success || (deviceDetail
                            ? `Sesi ${deviceDetail} (${row.username}) berhasil diputuskan.`
                            : `Sesi online untuk ${row.name} (${row.username}) berhasil diputuskan.`),
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false,
                        timer: 3000,
                    });
                    refreshData(true);
                },
                onError: () => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: 'Gagal memutuskan sesi online. Periksa koneksi RADIUS / Mikrotik.',
                    });
                },
                onFinish: () => {
                    kicking.value = null;
                },
            });
        }
    });
}

// Clipboard Copy
function copyText(text, label = 'Teks') {
    if (!text) return;
    navigator.clipboard.writeText(text).then(() => {
        Swal.fire({
            icon: 'success',
            title: `${label} Disalin`,
            text: text,
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 2000,
        });
    });
}

// Helpers & Formatters
function getAvatarColor(name) {
    if (!name) return 'bg-gray-500';
    const colors = [
        'bg-indigo-600',
        'bg-blue-600',
        'bg-emerald-600',
        'bg-violet-600',
        'bg-cyan-600',
        'bg-teal-600',
        'bg-amber-600',
        'bg-rose-600',
    ];
    let hash = 0;
    for (let i = 0; i < name.length; i++) {
        hash = name.charCodeAt(i) + ((hash << 5) - hash);
    }
    return colors[Math.abs(hash) % colors.length];
}

function formatWaNumber(phone) {
    if (!phone) return '';
    let p = String(phone).replace(/\D/g, '');
    if (p.startsWith('0')) {
        p = '62' + p.slice(1);
    } else if (p.startsWith('8')) {
        p = '62' + p;
    }
    return p;
}

const modeLabels = {
    pppoe: 'PPPoE',
    hotspot: 'Hotspot',
    static_ip: 'Static IP',
    voucher: 'Voucher',
    lainnya: 'Lainnya',
};

function modeLabel(mode) {
    return modeLabels[mode] || mode;
}

function modeClass(mode) {
    switch (mode) {
        case 'pppoe': return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'hotspot': return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'static_ip': return 'bg-sky-50 text-sky-700 border-sky-200';
        default: return 'bg-gray-50 text-gray-700 border-gray-200';
    }
}

function formatBytes(bytes) {
    if (!bytes || isNaN(bytes) || bytes <= 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

function formatUptime(seconds) {
    if (!seconds || isNaN(seconds) || seconds <= 0) return '0s';
    const d = Math.floor(seconds / (3600 * 24));
    const h = Math.floor((seconds % (3600 * 24)) / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const s = Math.floor(seconds % 60);

    let parts = [];
    if (d > 0) parts.push(`${d}d`);
    if (h > 0) parts.push(`${h}h`);
    if (m > 0) parts.push(`${m}m`);
    if (s > 0 || parts.length === 0) parts.push(`${s}s`);

    return parts.join(' ');
}

function formatDate(isoString) {
    if (!isoString) return '';
    try {
        const date = new Date(isoString);
        if (isNaN(date.getTime())) return isoString;
        return date.toLocaleString('id-ID', {
            day: '2-digit',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch (e) {
        return isoString;
    }
}

function formatTimeAgo(isoString) {
    if (!isoString) return '';
    try {
        const date = new Date(isoString);
        if (isNaN(date.getTime())) return '';
        const now = new Date();
        const diffSeconds = Math.floor((now.getTime() - date.getTime()) / 1000);

        if (diffSeconds < 60) return 'Baru saja';
        if (diffSeconds < 3600) return `${Math.floor(diffSeconds / 60)} menit lalu`;
        if (diffSeconds < 86400) return `${Math.floor(diffSeconds / 3600)} jam lalu`;
        if (diffSeconds < 604800) return `${Math.floor(diffSeconds / 86400)} hari lalu`;
        return `${Math.floor(diffSeconds / 604800)} minggu lalu`;
    } catch (e) {
        return '';
    }
}

function humanizeDisconnectCause(cause) {
    if (!cause) return '';
    const c = String(cause).toLowerCase();
    if (c.includes('lost-carrier') || c.includes('lost carrier')) return 'Kabel Lepas / Redaman';
    if (c.includes('user-request') || c.includes('user request')) return 'User / Router Logout';
    if (c.includes('nas-reboot') || c.includes('nas reboot')) return 'Router Reboot';
    if (c.includes('admin-reset') || c.includes('admin reset')) return 'Kick oleh Admin';
    if (c.includes('idle-timeout') || c.includes('idle timeout')) return 'Idle Timeout';
    if (c.includes('session-timeout') || c.includes('session timeout')) return 'Sesi Habis';
    if (c.includes('port-error')) return 'Gangguan Port';
    return cause;
}

function getDisconnectCauseStyle(cause) {
    if (!cause) return 'bg-gray-50 dark:bg-gray-800 text-gray-500 dark:text-gray-400 border-gray-200 dark:border-gray-700';
    const c = String(cause).toLowerCase();
    if (c.includes('lost-carrier')) return 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800';
    if (c.includes('user-request')) return 'bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border-slate-200 dark:border-slate-700';
    if (c.includes('nas-reboot')) return 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800';
    if (c.includes('admin-reset')) return 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800';
    return 'bg-gray-50 dark:bg-gray-800 text-gray-700 dark:text-gray-300 border-gray-200 dark:border-gray-700';
}
</script>
