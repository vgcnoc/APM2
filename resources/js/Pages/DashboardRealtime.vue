<template>
    <AppLayout title="Dashboard Realtime" subtitle="Monitoring live koneksi pelanggan, voucher, billing & radius">
        <!-- ═══ 1. SMART OUTAGE DETECTION BANNER (Fitur Cerdas Gangguan Massal) ═══ -->
        <transition
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="transform -translate-y-4 opacity-0"
            enter-to-class="transform translate-y-0 opacity-100"
            leave-active-class="transition duration-200 ease-in"
            leave-from-class="transform translate-y-0 opacity-100"
            leave-to-class="transform -translate-y-4 opacity-0"
        >
            <div
                v-if="stats.smart_outage?.detected && !isOutageDismissed"
                class="mb-6 rounded-2xl bg-gradient-to-r from-rose-500 via-red-600 to-amber-600 p-0.5 shadow-lg shadow-rose-500/20"
            >
                <div class="rounded-[14px] bg-white dark:bg-slate-900 p-4 md:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div class="flex items-start sm:items-center gap-3.5 min-w-0">
                        <div class="relative w-10 h-10 rounded-xl bg-rose-100 dark:bg-rose-950/80 text-rose-600 dark:text-rose-400 flex items-center justify-center text-xl shrink-0">
                            <span :class="isAlarmSoundEnabled ? 'animate-bounce' : ''">⚠️</span>
                            <!-- Alarm Pulse Indicator -->
                            <span v-if="isAlarmSoundEnabled" class="absolute -top-1 -right-1 flex h-3.5 w-3.5" title="Alarm Suara Aktif">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-rose-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-3.5 w-3.5 bg-rose-600 border border-white text-[8px] text-white font-bold items-center justify-center">🔔</span>
                            </span>
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-500 text-white shadow-2xs">
                                    Deteksi Cerdas Gangguan
                                </span>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">
                                    Potensi Gangguan Jalur / ODP Terdeteksi!
                                </h3>
                            </div>
                            <p class="text-xs text-slate-600 dark:text-slate-300 mt-1">
                                {{ stats.smart_outage?.summary }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0 flex-wrap sm:flex-nowrap">
                        <!-- Toggle Suara Alarm -->
                        <button
                            @click="toggleAlarmSound"
                            type="button"
                            :class="isAlarmSoundEnabled ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800' : 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'"
                            class="px-3 py-2 rounded-xl text-xs font-bold border transition flex items-center gap-1.5 cursor-pointer shadow-2xs hover:scale-105 active:scale-95"
                            :title="isAlarmSoundEnabled ? 'Klik untuk membisukan alarm suara' : 'Klik untuk menyalakan alarm suara'"
                        >
                            <span>{{ isAlarmSoundEnabled ? '🔔 Alarm: Nyala' : '🔕 Alarm: Bisu' }}</span>
                        </button>

                        <!-- Tombol Tes Suara Alarm -->
                        <button
                            @click="testAlarmSound"
                            type="button"
                            class="px-2.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 rounded-xl text-xs font-bold transition flex items-center gap-1 cursor-pointer"
                            title="Uji coba dengarkan bunyi alarm di browser"
                        >
                            <span>🔊 Tes</span>
                        </button>

                        <button
                            @click="openOutageModal"
                            type="button"
                            class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-md shadow-rose-500/30 active:scale-95 cursor-pointer"
                        >
                            <span>🔍 Investigasi ODP</span>
                        </button>
                        <button
                            @click="shareOutageToWhatsApp"
                            type="button"
                            class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm active:scale-95 cursor-pointer"
                            title="Kirim laporan gangguan ke WhatsApp Grup NOC / Teknisi"
                        >
                            <span>📲 WA Grup</span>
                        </button>
                        <button
                            @click="copyOutageReport"
                            type="button"
                            class="px-3.5 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition flex items-center gap-1.5 cursor-pointer"
                            title="Salin Rincian Gangguan"
                        >
                            <span>📋 Salin</span>
                        </button>
                        <button
                            @click="dismissOutage"
                            type="button"
                            class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 rounded-xl transition cursor-pointer"
                            title="Tutup Notifikasi & Matikan Alarm"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>
            </div>
        </transition>

        <!-- ═══ 1B. TIER-2 WARNING STRIP (Pelanggan Baru Putus <=15m / Sebagian Router NAS Offline) ═══ -->
        <div
            v-if="!stats.smart_outage?.detected && (nasOfflineList.length > 0 || recentSingleDowns.length > 0) && !isWarningDismissed"
            class="mb-5 rounded-2xl bg-amber-50/90 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-2xs"
        >
            <div class="flex items-center gap-3 min-w-0">
                <span class="w-8 h-8 rounded-xl bg-amber-100 dark:bg-amber-900/60 text-amber-700 dark:text-amber-300 flex items-center justify-center text-base shrink-0">
                    📡
                </span>
                <div class="min-w-0 text-xs">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-amber-500 text-white">
                            Peringatan NOC
                        </span>
                        <span v-if="recentSingleDowns.length > 0" class="font-bold text-amber-900 dark:text-amber-200">
                            {{ recentSingleDowns.length }} pelanggan baru terputus (≤15 menit terakhir)
                        </span>
                        <span v-if="recentSingleDowns.length > 0 && nasOfflineList.length > 0" class="text-amber-400">·</span>
                        <span v-if="nasOfflineList.length > 0" class="font-semibold text-amber-800 dark:text-amber-300">
                            {{ nasOfflineList.length }} Router NAS offline ({{ nasOfflineList.map(n => n.name).join(', ') }})
                        </span>
                    </div>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button
                    @click="openOutageModal"
                    type="button"
                    class="px-3 py-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition cursor-pointer shadow-2xs"
                >
                    🔍 Lihat Rincian
                </button>
                <button
                    @click="isWarningDismissed = true"
                    type="button"
                    class="p-1.5 text-amber-600 hover:text-amber-800 hover:bg-amber-100 dark:hover:bg-amber-900/40 rounded-lg transition cursor-pointer"
                    title="Sembunyikan strip peringatan ini"
                >
                    ✕
                </button>
            </div>
        </div>

        <!-- ═══ 2. COMPREHENSIVE FILTER & LIVE CONTROL BAR ═══ -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-100 dark:border-slate-800 p-4 md:p-5 mb-6 transition-all">
            <!-- Top Row: Title, Area Context & Auto Refresh Controller -->
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-slate-100 dark:border-slate-800/80">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-purple-600 via-indigo-600 to-blue-600 text-white flex items-center justify-center font-black shadow-md shadow-purple-500/20 text-lg shrink-0">
                        ⚡
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-base font-black text-slate-900 dark:text-white">Live Realtime Operations Center</h2>
                            <span
                                v-if="activeAreaId !== 'all'"
                                class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-blue-50 dark:bg-blue-950/50 text-blue-700 dark:text-blue-300 border border-blue-200"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-blue-600 animate-pulse"></span>
                                📍 {{ currentAreaName }}
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 text-[11px] font-bold px-2.5 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200"
                            >
                                🌐 Seluruh Wilayah (Nasional)
                            </span>
                        </div>
                        <p class="text-xs text-slate-400 mt-0.5 truncate">
                            Monitoring terintegrasi: Trafik Internet, PPPoE/Hotspot UP-DOWN, Transaksi Saldo, & Penjualan Voucher.
                        </p>
                    </div>
                </div>

                <!-- Right: Auto-Refresh Controls with Timer Circle & Refresh Button -->
                <div class="flex items-center gap-3 shrink-0 flex-wrap sm:flex-nowrap">
                    <!-- Interval Selector -->
                    <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl text-xs">
                        <span class="text-[11px] font-bold text-slate-400 px-2 flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full" :class="pollInterval > 0 ? 'bg-emerald-500 animate-ping' : 'bg-slate-400'"></span>
                            Auto:
                        </span>
                        <button
                            v-for="opt in refreshOptions"
                            :key="opt.value"
                            @click="setPollInterval(opt.value)"
                            type="button"
                            class="px-2.5 py-1 rounded-lg font-bold text-[11px] transition-all"
                            :class="pollInterval === opt.value
                                ? 'bg-white dark:bg-slate-700 text-purple-600 dark:text-purple-300 shadow-2xs'
                                : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white'"
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <!-- Countdown Progress Ring or Counter -->
                    <div
                        v-if="pollInterval > 0"
                        class="hidden sm:flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl bg-purple-50 dark:bg-purple-950/40 border border-purple-100 dark:border-purple-900/40 text-purple-700 dark:text-purple-300 text-xs font-mono font-bold"
                        title="Waktu mundur refresh berikutnya"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-600 animate-pulse"></span>
                        <span>{{ countdown }}s</span>
                    </div>

                    <!-- Live NOC Status Pill (Klik untuk Pusat Alarm & Insiden) -->
                    <button
                        @click="openOutageModal"
                        type="button"
                        :class="stats.smart_outage?.detected
                            ? 'bg-rose-600 text-white border-rose-600 shadow-md shadow-rose-500/30 animate-pulse'
                            : ((nasOfflineList.length > 0 || recentSingleDowns.length > 0)
                                ? 'bg-amber-50 text-amber-800 border-amber-300 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-700'
                                : 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800')"
                        class="px-2.5 py-1.5 rounded-xl border text-[11px] font-bold transition flex items-center gap-1.5 cursor-pointer hover:opacity-90"
                        title="Buka Pusat Peringatan & Insiden NOC"
                    >
                        <span
                            class="w-2 h-2 rounded-full"
                            :class="stats.smart_outage?.detected ? 'bg-white' : ((nasOfflineList.length > 0 || recentSingleDowns.length > 0) ? 'bg-amber-500 animate-ping' : 'bg-emerald-500')"
                        ></span>
                        <span v-if="stats.smart_outage?.detected">🚨 {{ stats.smart_outage.clusters?.length || 1 }} Gangguan</span>
                        <span v-else-if="recentSingleDowns.length > 0">{{ recentSingleDowns.length }} Baru Putus</span>
                        <span v-else-if="nasOfflineList.length > 0">{{ nasOfflineList.length }} NAS Offline</span>
                        <span v-else>NOC Aman</span>
                    </button>

                    <!-- Quick Alarm Sound Toggle Button -->
                    <button
                        @click="toggleAlarmSound"
                        type="button"
                        :class="isAlarmSoundEnabled ? 'bg-rose-50 text-rose-600 border-rose-200 dark:bg-rose-950/40 dark:text-rose-300 dark:border-rose-800' : 'bg-slate-100 text-slate-400 border-slate-200 dark:bg-slate-800 dark:text-slate-500 dark:border-slate-700'"
                        class="p-2 rounded-xl border text-xs font-bold transition flex items-center justify-center cursor-pointer hover:scale-105 active:scale-95 shadow-2xs"
                        :title="isAlarmSoundEnabled ? 'Alarm Suara Gangguan: AKTIF (Klik untuk Bisu)' : 'Alarm Suara Gangguan: BISU (Klik untuk Nyalakan)'"
                    >
                        <span>{{ isAlarmSoundEnabled ? '🔔' : '🔕' }}</span>
                    </button>

                    <!-- Tombol Tes Sirine Langsung di Toolbar -->
                    <button
                        @click="testAlarmSound"
                        type="button"
                        class="px-2.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition flex items-center gap-1 cursor-pointer active:scale-95 shadow-2xs"
                        title="Uji coba bunyi alarm sirine NOC di browser sekarang"
                    >
                        <span>🔊</span>
                        <span class="hidden xl:inline">Tes</span>
                    </button>

                    <!-- Toggle Notifikasi Desktop Windows/Browser -->
                    <button
                        @click="toggleDesktopNotif"
                        type="button"
                        :class="isDesktopNotifEnabled ? 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/40 dark:text-indigo-300 dark:border-indigo-800' : 'bg-slate-50 text-slate-500 border-slate-200 dark:bg-slate-800 dark:text-slate-400 dark:border-slate-700'"
                        class="p-2 rounded-xl border text-xs font-bold transition flex items-center justify-center cursor-pointer hover:scale-105 active:scale-95 shadow-2xs"
                        :title="isDesktopNotifEnabled ? 'Notifikasi Desktop: AKTIF (muncul meski tab diminimize)' : 'Aktifkan Notifikasi Desktop agar tetap muncul saat buka aplikasi lain'"
                    >
                        <span>🖥️</span>
                    </button>

                    <!-- Manual Refresh Button -->
                    <button
                        @click="triggerManualRefresh"
                        :disabled="isRefreshing"
                        type="button"
                        class="px-3.5 py-2 bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5 active:scale-95 shadow-md shadow-purple-500/20 disabled:opacity-70"
                    >
                        <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': isRefreshing }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>{{ isRefreshing ? 'Memuat...' : 'Refresh' }}</span>
                    </button>
                </div>
            </div>

            <!-- Bottom Row: Filter Controls (Area, NAS, Layanan, Status, Periode, Live Search) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-3 pt-4">
                <!-- 1. Filter Area -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">📍 Wilayah / Area</label>
                    <select
                        v-model="activeAreaId"
                        @change="onFilterChange"
                        class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-8 focus:ring-purple-500 focus:border-purple-500 cursor-pointer"
                    >
                        <option value="all">Semua Wilayah</option>
                        <option v-for="area in availableAreas" :key="area.id" :value="area.id">
                            {{ area.name }}
                        </option>
                    </select>
                </div>

                <!-- 2. Filter Router NAS -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">📡 Router NAS</label>
                    <select
                        v-model="activeNasId"
                        @change="onFilterChange"
                        class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-8 focus:ring-purple-500 focus:border-purple-500 cursor-pointer"
                    >
                        <option value="all">Semua Router NAS</option>
                        <option v-for="nas in availableNas" :key="nas.id" :value="nas.id">
                            {{ nas.shortname }} ({{ nas.nasname }})
                        </option>
                    </select>
                </div>

                <!-- 3. Filter Layanan (Service) -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">⚙️ Layanan</label>
                    <select
                        v-model="activeService"
                        @change="onFilterChange"
                        class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-8 focus:ring-purple-500 focus:border-purple-500 cursor-pointer"
                    >
                        <option value="all">Semua Layanan</option>
                        <option value="pppoe">Hanya PPPoE</option>
                        <option value="hotspot_member">Hanya Hotspot / Member</option>
                        <option value="hotspot">Hanya Voucher Hotspot</option>
                    </select>
                </div>

                <!-- 4. Filter Status (UP / DOWN / Isolir / Expired) -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">🟢 Status Koneksi</label>
                    <select
                        v-model="activeStatus"
                        @change="onFilterChange"
                        class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-8 focus:ring-purple-500 focus:border-purple-500 cursor-pointer"
                    >
                        <option value="all">Semua Status</option>
                        <option value="up">Hanya ONLINE (UP)</option>
                        <option value="down">Hanya OFFLINE (DOWN)</option>
                        <option value="isolir">Hanya ISOLIR</option>
                        <option value="expired">Hanya EXPIRED</option>
                    </select>
                </div>

                <!-- 5. Filter Periode -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">📅 Periode</label>
                    <select
                        v-model="activePeriod"
                        @change="onFilterChange"
                        class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-8 focus:ring-purple-500 focus:border-purple-500 cursor-pointer"
                    >
                        <option value="today">Hari Ini</option>
                        <option value="24h">24 Jam Terakhir</option>
                        <option value="7d">7 Hari Terakhir</option>
                        <option value="30d">Bulan Ini</option>
                    </select>
                </div>

                <!-- 6. Live Search Input -->
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 dark:text-slate-400 mb-1">🔍 Pencarian Cepat</label>
                    <div class="relative">
                        <input
                            v-model="searchKeyword"
                            @input="onSearchInput"
                            @keydown.enter="onFilterChange"
                            type="text"
                            placeholder="Cari Nama/IP/ODP/HP..."
                            class="w-full text-xs rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-7 focus:ring-purple-500 focus:border-purple-500"
                        />
                        <button
                            v-if="searchKeyword"
                            @click="searchKeyword = ''; onFilterChange();"
                            type="button"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs cursor-pointer"
                        >
                            ✕
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ 3. TOP SECTION: REALTIME CARD + TRAFIK INTERNET BANDWIDTH LIVE ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 mb-6">
            <!-- Left: RealtimeWidget Core (6 Cols) -->
            <div class="lg:col-span-6 flex flex-col">
                <RealtimeWidget
                    ref="realtimeWidgetRef"
                    :stats="stats"
                    :area-id="activeAreaId"
                    :auto-poll="false"
                    @refresh="triggerManualRefresh"
                    class="h-full"
                />
            </div>

            <!-- Right: TRAFIK INTERNET & BANDWIDTH MONITOR (6 Cols) -->
            <div class="lg:col-span-6 bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-100 dark:border-slate-800 p-5 md:p-6 flex flex-col justify-between relative overflow-hidden group">
                <!-- Top Header: Title & Badges -->
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-gradient-to-tr from-emerald-500 to-teal-600 text-white flex items-center justify-center font-black text-sm shadow-sm shadow-emerald-500/20">
                                📶
                            </div>
                            <div>
                                <h3 class="text-base font-black text-slate-900 dark:text-white tracking-tight flex items-center gap-2">
                                    <span>Trafik Jaringan Internet Live</span>
                                    <span
                                        v-if="trafficStats.source_type === 'routeros'"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-extrabold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 border border-emerald-200/60 animate-pulse"
                                    >
                                        ● LIVE MIKROTIK
                                    </span>
                                    <span
                                        v-else-if="trafficStats.source_type === 'radius'"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-extrabold bg-blue-50 dark:bg-blue-950/50 text-blue-600 dark:text-blue-400 border border-blue-200/60 animate-pulse"
                                    >
                                        ● LIVE RADIUS
                                    </span>
                                    <span v-else-if="trafficStats.source_type === 'mixed'" class="text-[9px] font-extrabold text-teal-500">
                                        ● API + RADIUS
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[9px] font-extrabold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border border-slate-200/60"
                                    >
                                        ● DATA BELUM TERSEDIA
                                    </span>
                                </h3>
                                <p class="text-[11px] text-slate-400 font-medium">Throughput live bandwidth download (Rx) & upload (Tx)</p>
                            </div>
                        </div>

                        <div class="text-right">
                            <span class="text-xs font-mono font-black text-slate-900 dark:text-white">
                                {{ metric(trafficStats.total_mbps) }} <span class="text-[10px] text-slate-400 font-normal">Mbps</span>
                            </span>
                            <p class="text-[10px] text-slate-400">Total Throughput</p>
                        </div>
                    </div>

                    <!-- Bandwidth KPI Cards (Rx / Tx / Peak / Total GB) -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mb-4">
                        <!-- 1. Download (Rx) -->
                        <div class="p-3 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-100 dark:border-emerald-900/40">
                            <div class="flex items-center justify-between text-emerald-600 dark:text-emerald-400 text-xs font-bold mb-1">
                                <span>↓ Download (Rx)</span>
                                <span class="w-2 h-2 rounded-full" :class="trafficStats.download_mbps > 0 ? 'bg-emerald-500 animate-ping' : 'bg-slate-400'"></span>
                            </div>
                            <p class="text-lg font-black text-emerald-700 dark:text-emerald-300 font-mono">
                                {{ metric(trafficStats.download_mbps) }} <span class="text-[10px] font-bold">Mbps</span>
                            </p>
                            <p class="text-[10px] text-emerald-600/80 mt-0.5">{{ metric(trafficStats.download_gb_today) }} GB RADIUS teramati</p>
                        </div>

                        <!-- 2. Upload (Tx) -->
                        <div class="p-3 rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-100 dark:border-sky-900/40">
                            <div class="flex items-center justify-between text-sky-600 dark:text-sky-400 text-xs font-bold mb-1">
                                <span>↑ Upload (Tx)</span>
                                <span class="w-2 h-2 rounded-full" :class="trafficStats.upload_mbps > 0 ? 'bg-sky-500' : 'bg-slate-400'"></span>
                            </div>
                            <p class="text-lg font-black text-sky-700 dark:text-sky-300 font-mono">
                                {{ metric(trafficStats.upload_mbps) }} <span class="text-[10px] font-bold">Mbps</span>
                            </p>
                            <p class="text-[10px] text-sky-600/80 mt-0.5">{{ metric(trafficStats.upload_gb_today) }} GB RADIUS teramati</p>
                        </div>

                        <!-- 3. Peak Bandwidth -->
                        <div class="p-3 rounded-xl bg-purple-50/70 dark:bg-purple-950/30 border border-purple-100 dark:border-purple-900/40">
                            <p class="text-xs font-bold text-purple-600 dark:text-purple-400 mb-1">⚡ Puncak Trafik</p>
                            <p class="text-lg font-black text-purple-700 dark:text-purple-300 font-mono">
                                {{ metric(trafficStats.peak_mbps_today) }} <span class="text-[10px] font-bold">Mbps</span>
                            </p>
                            <p class="text-[10px] text-purple-600/80 mt-0.5">Puncak Terukur Hari Ini</p>
                        </div>

                        <!-- 4. Total Kuota GB Hari Ini -->
                        <div class="p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-100 dark:border-amber-900/40">
                            <p class="text-xs font-bold text-amber-600 dark:text-amber-400 mb-1">📦 Total Transfer</p>
                            <p class="text-lg font-black text-amber-700 dark:text-amber-300 font-mono">
                                {{ metric(trafficStats.total_gb_today) }} <span class="text-[10px] font-bold">GB</span>
                            </p>
                            <p class="text-[10px] text-amber-600/80 mt-0.5">{{ dailyUsageLabel }}</p>
                        </div>
                    </div>

                    <!-- Dynamic Live SVG Area Chart -->
                    <div class="relative bg-slate-50 dark:bg-slate-800/40 rounded-xl p-3 border border-slate-100 dark:border-slate-800">
                        <div class="flex items-center justify-between text-[11px] font-bold text-slate-400 mb-2">
                            <div class="flex items-center gap-3">
                                <span class="flex items-center gap-1 text-emerald-600 dark:text-emerald-400">
                                    <span class="w-2.5 h-1 rounded-full bg-emerald-500"></span> Rx (Download)
                                </span>
                                <span class="flex items-center gap-1 text-sky-600 dark:text-sky-400">
                                    <span class="w-2.5 h-1 rounded-full bg-sky-500"></span> Tx (Upload)
                                </span>
                            </div>
                            <span>{{ trafficHistory.length }} sampel terukur terakhir</span>
                        </div>

                        <!-- SVG Curve -->
                        <div v-if="trafficHistory.length" class="h-28 w-full relative">
                            <svg class="w-full h-full overflow-visible" viewBox="0 0 500 100" preserveAspectRatio="none">
                                <defs>
                                    <linearGradient id="rxGrad" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#10b981" stop-opacity="0.35" />
                                        <stop offset="100%" stop-color="#10b981" stop-opacity="0.0" />
                                    </linearGradient>
                                    <linearGradient id="txGrad" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#0284c7" stop-opacity="0.25" />
                                        <stop offset="100%" stop-color="#0284c7" stop-opacity="0.0" />
                                    </linearGradient>
                                </defs>

                                <!-- Grid Lines -->
                                <line x1="0" y1="25" x2="500" y2="25" stroke="currentColor" class="text-slate-200 dark:text-slate-800" stroke-dasharray="3,3" />
                                <line x1="0" y1="50" x2="500" y2="50" stroke="currentColor" class="text-slate-200 dark:text-slate-800" stroke-dasharray="3,3" />
                                <line x1="0" y1="75" x2="500" y2="75" stroke="currentColor" class="text-slate-200 dark:text-slate-800" stroke-dasharray="3,3" />

                                <!-- RX Area & Line -->
                                <polygon :points="rxAreaPoints" fill="url(#rxGrad)" />
                                <polyline :points="rxLinePoints" fill="none" stroke="#10b981" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" />

                                <!-- TX Area & Line -->
                                <polygon :points="txAreaPoints" fill="url(#txGrad)" />
                                <polyline :points="txLinePoints" fill="none" stroke="#0284c7" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />

                                <!-- Current Point Indicator -->
                                <circle :cx="latestX" :cy="latestRxY" r="4" fill="#10b981" stroke="#ffffff" stroke-width="2" class="animate-pulse" />
                            </svg>
                        </div>
                        <div v-else class="h-28 flex items-center justify-center text-center text-xs text-slate-500">
                            Belum ada sampel trafik. Periksa koneksi VPN/API router dan pembaruan accounting RADIUS.
                        </div>

                        <!-- Time Axis Labels -->
                        <div class="flex items-center justify-between text-[9px] font-mono text-slate-400 mt-1">
                            <span v-for="(item, idx) in trafficHistory" :key="idx" :class="{ 'hidden sm:inline': idx % 2 !== 0 }">
                                {{ item.time }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Footer Status -->
                <div class="pt-3 mt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs text-slate-400">
                    <span>Diperbarui: <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ stats.last_updated_full || lastUpdated }}</strong></span>
                    <span
                        class="inline-flex items-center gap-1.5 text-[11px] font-bold"
                        :class="trafficStats.source_type === 'routeros' ? 'text-emerald-600 dark:text-emerald-400' : (trafficStats.source_type === 'radius' ? 'text-blue-600 dark:text-blue-400' : 'text-slate-500 dark:text-slate-400')"
                    >
                        <span class="w-1.5 h-1.5 rounded-full" :class="trafficStats.data_available ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'"></span>
                        {{ trafficStats.source_label || 'Data belum tersedia' }}
                    </span>
                </div>
            </div>
        </div>

        <!-- ═══ 4A. SERVICE STATUS ROW: PPPoE, HOTSPOT / MEMBER, & VOUCHER HOTSPOT ═══ -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mb-5">
            <!-- 1. PPPoE Online & Down Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-9 h-9 rounded-xl bg-sky-100 dark:bg-sky-950 text-sky-600 flex items-center justify-center text-lg">
                                🏠
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Layanan PPPoE</h4>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">Pelanggan PPPoE</h3>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-50 dark:bg-sky-950 text-sky-600 border border-sky-200/60">
                            {{ pppoeStats.uptime_rate }}% UP
                        </span>
                    </div>

                    <!-- 3 Stat Blocks (ONLINE, OFFLINE, ISOLIR) -->
                    <div class="grid grid-cols-3 gap-2 mb-3">
                        <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900/40 text-center">
                            <p class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">ONLINE</p>
                            <p class="text-base font-black text-emerald-700 dark:text-emerald-300 font-mono">{{ pppoeStats.online }}</p>
                        </div>
                        <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-100 dark:border-rose-900/40 text-center">
                            <p class="text-[10px] font-bold text-rose-600 dark:text-rose-400">OFFLINE</p>
                            <p class="text-base font-black text-rose-700 dark:text-rose-300 font-mono">{{ pppoeStats.down }}</p>
                        </div>
                        <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-100 dark:border-amber-900/40 text-center">
                            <p class="text-[10px] font-bold text-amber-600 dark:text-amber-400">ISOLIR</p>
                            <p class="text-base font-black text-amber-700 dark:text-amber-300 font-mono">{{ pppoeStats.isolir }}</p>
                        </div>
                    </div>

                    <!-- Mini sample list of down PPPoE -->
                    <div class="space-y-1.5 mb-3">
                        <div
                            v-for="item in pppoeDownSample"
                            :key="item.id"
                            class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between text-[11px]"
                        >
                            <div class="min-w-0 pr-2">
                                <p class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ item.name }}</p>
                                <p class="text-[10px] text-rose-500 font-medium truncate">{{ item.disconnect_cause }}</p>
                            </div>
                            <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ item.time_ago }}</span>
                        </div>
                        <p v-if="!pppoeDownSample.length" class="text-[11px] text-center text-emerald-600 py-1 font-medium">
                            ✓ Seluruh pelanggan PPPoE saat ini online
                        </p>
                    </div>
                </div>

                <button
                    @click="activeModal = 'pppoe_all'"
                    type="button"
                    class="w-full py-2 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1 cursor-pointer"
                >
                    <span>Rincian PPPoE ({{ pppoeStats.total }})</span>
                    <span>→</span>
                </button>
            </div>

            <!-- 2. Hotspot Member (Pelanggan Non-Voucher) Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-9 h-9 rounded-xl bg-indigo-100 dark:bg-indigo-950 text-indigo-600 flex items-center justify-center text-lg">
                                📶
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Hotspot / Member</h4>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">Pelanggan Hotspot</h3>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-50 dark:bg-indigo-950 text-indigo-600 border border-indigo-200/60">
                            {{ hotspotMemberStats.uptime_rate }}% UP
                        </span>
                    </div>

                    <!-- 3 Stat Blocks (ONLINE, OFFLINE, ISOLIR) -->
                    <div class="grid grid-cols-3 gap-2 mb-3">
                        <div class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900/40 text-center">
                            <p class="text-[10px] font-bold text-emerald-600 dark:text-emerald-400">ONLINE</p>
                            <p class="text-base font-black text-emerald-700 dark:text-emerald-300 font-mono">{{ hotspotMemberStats.online }}</p>
                        </div>
                        <div class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-100 dark:border-rose-900/40 text-center">
                            <p class="text-[10px] font-bold text-rose-600 dark:text-rose-400">OFFLINE</p>
                            <p class="text-base font-black text-rose-700 dark:text-rose-300 font-mono">{{ hotspotMemberStats.down }}</p>
                        </div>
                        <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-100 dark:border-amber-900/40 text-center">
                            <p class="text-[10px] font-bold text-amber-600 dark:text-amber-400">ISOLIR</p>
                            <p class="text-base font-black text-amber-700 dark:text-amber-300 font-mono">{{ hotspotMemberStats.isolir }}</p>
                        </div>
                    </div>

                    <!-- Mini sample list of down Hotspot Member -->
                    <div class="space-y-1.5 mb-3">
                        <div
                            v-for="item in hotspotMemberDownSample"
                            :key="item.id"
                            class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between text-[11px]"
                        >
                            <div class="min-w-0 pr-2">
                                <p class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ item.name }}</p>
                                <p class="text-[10px] text-rose-500 font-medium truncate">{{ item.disconnect_cause }}</p>
                            </div>
                            <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ item.time_ago }}</span>
                        </div>
                        <p v-if="!hotspotMemberDownSample.length" class="text-[11px] text-center py-1 font-medium" :class="hotspotMemberStats.total > 0 ? 'text-emerald-600' : 'text-slate-400'">
                            {{ hotspotMemberStats.total > 0 ? '✓ Seluruh member hotspot saat ini online' : 'Belum ada pelanggan paket Hotspot Member' }}
                        </p>
                    </div>
                </div>

                <button
                    @click="activeModal = 'hotspot_member_all'"
                    type="button"
                    class="w-full py-2 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1 cursor-pointer"
                >
                    <span>Rincian Hotspot Member ({{ hotspotMemberStats.total }})</span>
                    <span>→</span>
                </button>
            </div>

            <!-- 3. Voucher Hotspot Online, Offline, Expired & Stok Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-9 h-9 rounded-xl bg-purple-100 dark:bg-purple-950 text-purple-600 flex items-center justify-center text-lg">
                                🎟️
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Voucher Hotspot</h4>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">Sesi &amp; Stok Voucher</h3>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-purple-50 dark:bg-purple-950 text-purple-600 border border-purple-200/60">
                            {{ hotspotStats.uptime_rate }}% UP
                        </span>
                    </div>

                    <!-- 4 Stat Blocks (ONLINE, OFFLINE, EXPIRED, STOK) -->
                    <div class="grid grid-cols-4 gap-1.5 mb-3">
                        <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-100 dark:border-emerald-900/40 text-center">
                            <p class="text-[9px] font-bold text-emerald-600 dark:text-emerald-400">ONLINE</p>
                            <p class="text-sm font-black text-emerald-700 dark:text-emerald-300 font-mono">{{ hotspotStats.online }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200 dark:border-slate-700/60 text-center">
                            <p class="text-[9px] font-bold text-slate-500 dark:text-slate-400">OFFLINE</p>
                            <p class="text-sm font-black text-slate-700 dark:text-slate-200 font-mono">{{ hotspotStats.down }}</p>
                        </div>
                        <div
                            @click="activeModal = 'expired_vouchers'"
                            class="px-1.5 py-2 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-100 dark:border-rose-900/40 text-center cursor-pointer hover:bg-rose-100 dark:hover:bg-rose-900/60 transition group"
                            title="Klik untuk kelola & hapus voucher expired"
                        >
                            <p class="text-[9px] font-bold text-rose-600 dark:text-rose-400 flex items-center justify-center gap-0.5 whitespace-nowrap">
                                <span>EXP</span>
                                <span class="text-[8px] opacity-80 group-hover:scale-110">🗑</span>
                            </p>
                            <p class="text-sm font-black text-rose-700 dark:text-rose-300 font-mono">{{ stats.expired_voucher_count ?? hotspotStats.expired ?? 0 }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-100 dark:border-indigo-900/40 text-center">
                            <p class="text-[9px] font-bold text-indigo-600 dark:text-indigo-400">STOK</p>
                            <p class="text-sm font-black text-indigo-700 dark:text-indigo-300 font-mono">{{ hotspotStats.available }}</p>
                        </div>
                    </div>

                    <!-- Mini sample list of recent vouchers -->
                    <div class="space-y-1.5 mb-3">
                        <div
                            v-for="item in hotspotSample"
                            :key="item.id"
                            class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between text-[11px]"
                        >
                            <div class="min-w-0 pr-2">
                                <p class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ item.code }}</p>
                                <p class="text-[10px] text-purple-600 font-medium truncate">{{ item.package_name }}</p>
                            </div>
                            <span class="text-[10px] font-mono text-slate-400 shrink-0">{{ item.time_ago }}</span>
                        </div>
                        <p v-if="!hotspotSample.length" class="text-[11px] text-center text-slate-400 py-1">
                            Belum ada sesi voucher aktif atau terpakai
                        </p>
                    </div>
                </div>

                <button
                    @click="activeModal = 'hotspot_all'"
                    type="button"
                    class="w-full py-2 bg-purple-50 hover:bg-purple-100 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1 cursor-pointer"
                >
                    <span>Rincian Voucher ({{ hotspotStats.total }})</span>
                    <span>→</span>
                </button>
            </div>
        </div>

        <!-- ═══ 4B. FINANCIAL ROW: ISI SALDO AGEN & PENJUALAN VOUCHER ═══ -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mb-6">
            <!-- 1. Isi Saldo Reseller Hari Ini Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-950 text-emerald-600 flex items-center justify-center text-lg">
                                💰
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Top Up Agen</h4>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">Isi Saldo Hari Ini</h3>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-950 text-emerald-600 border border-emerald-200/60">
                            {{ topupStats.today_count }} Top-up
                        </span>
                    </div>

                    <!-- Big Stat Topup -->
                    <div class="p-3 rounded-xl bg-gradient-to-r from-emerald-500/10 via-teal-500/10 to-transparent border border-emerald-500/20 mb-3">
                        <p class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300">Total Top-up {{ topupStats.period_label || 'Hari Ini' }}</p>
                        <p class="text-xl font-black text-slate-900 dark:text-white tracking-tight mt-0.5 font-mono">
                            {{ topupStats.today_amount_formatted }}
                        </p>
                        <p class="text-[10px] text-slate-400 mt-1">Akumulasi Sepanjang Waktu: {{ topupStats.total_all_formatted }}</p>
                    </div>

                    <!-- Recent top-ups feed -->
                    <div class="space-y-1.5 mb-3">
                        <div
                            v-for="item in topupStats.recent_topups?.slice(0, 2)"
                            :key="item.id"
                            class="p-2 rounded-lg bg-slate-50 dark:bg-slate-800/60 flex items-center justify-between text-[11px]"
                        >
                            <div class="min-w-0 pr-2">
                                <p class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ item.reseller_name }}</p>
                                <p class="text-[10px] text-slate-400 truncate">{{ item.full_time }}</p>
                            </div>
                            <span class="text-xs font-bold font-mono text-emerald-600 shrink-0">{{ item.amount_formatted }}</span>
                        </div>
                        <p v-if="!topupStats.recent_topups?.length" class="text-[11px] text-center text-slate-400 py-1">
                            Belum ada transaksi top-up pada periode ini
                        </p>
                    </div>
                </div>

                <button
                    @click="activeModal = 'topup_details'"
                    type="button"
                    class="w-full py-2 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1"
                >
                    <span>Rincian Isi Saldo</span>
                    <span>→</span>
                </button>
            </div>

            <!-- 4. Voucher Terjual Hari Ini Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-100 dark:border-slate-800 shadow-sm hover:shadow-md transition-all flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-9 h-9 rounded-xl bg-amber-100 dark:bg-amber-950 text-amber-600 flex items-center justify-center text-lg">
                                📊
                            </div>
                            <div>
                                <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider">Omset Penjualan</h4>
                                <h3 class="text-sm font-black text-slate-900 dark:text-white">Voucher Terjual</h3>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-50 dark:bg-amber-950 text-amber-600 border border-amber-200/60">
                            {{ voucherSalesStats.today_count }} Lembar
                        </span>
                    </div>

                    <!-- Big Stat Voucher Sales -->
                    <div class="p-3 rounded-xl bg-gradient-to-r from-amber-500/10 via-orange-500/10 to-transparent border border-amber-500/20 mb-3">
                        <p class="text-[11px] font-bold text-amber-700 dark:text-amber-300">Pendapatan Voucher {{ voucherSalesStats.period_label || 'Hari Ini' }}</p>
                        <p class="text-xl font-black text-slate-900 dark:text-white tracking-tight mt-0.5 font-mono">
                            {{ voucherSalesStats.today_amount_formatted }}
                        </p>
                        <p class="text-[10px] text-slate-400 mt-1">{{ voucherSalesStats.today_count }} lembar voucher diaktifkan</p>
                    </div>

                    <!-- Breakdown Pills per profile -->
                    <div class="flex flex-wrap gap-1.5 mb-3">
                        <span
                            v-for="(bk, idx) in voucherSalesStats.breakdown"
                            :key="idx"
                            class="px-2 py-1 rounded-lg text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 flex items-center gap-1"
                        >
                            <span>{{ bk.profile_name }}:</span>
                            <span class="font-mono text-purple-600 dark:text-purple-400">{{ bk.count }}x</span>
                        </span>
                        <p v-if="!voucherSalesStats.breakdown?.length" class="text-[11px] text-center text-slate-400 py-1 w-full">
                            Belum ada voucher terjual pada {{ (voucherSalesStats.period_label || 'hari ini').toLowerCase() }}
                        </p>
                    </div>
                </div>

                <button
                    @click="activeModal = 'voucher_details'"
                    type="button"
                    class="w-full py-2 bg-amber-50 hover:bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1"
                >
                    <span>Rincian Penjualan Voucher</span>
                    <span>→</span>
                </button>
            </div>
        </div>

        <!-- ═══ 5. TABEL AKTIVITAS KONEKSI UP & DOWN TERKINI (LIVE FEED) ═══ -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-100 dark:border-slate-800 p-5 md:p-6 mb-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-4">
                <div>
                    <h3 class="text-base font-black text-slate-900 dark:text-white flex items-center gap-2">
                        <span>📡 Log Aktivitas Koneksi UP & DOWN Terkini</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">
                            {{ feedTotalItems }} Sesi
                        </span>
                    </h3>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Keterangan waktu lengkap detik WIB, penyebab disconnect, alamat IP, ODP, dan follow-up WhatsApp langsung.
                    </p>
                </div>

                <div class="flex items-center gap-2 flex-wrap">
                    <span class="text-xs text-slate-400 font-medium">Tampilan Cepat:</span>
                    <button
                        @click="setTableFilterStatus('all')"
                        type="button"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold transition"
                        :class="tableFilterStatus === 'all' ? 'bg-purple-600 text-white shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                    >
                        Semua
                    </button>
                    <button
                        @click="setTableFilterStatus('up')"
                        type="button"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1"
                        :class="tableFilterStatus === 'up' ? 'bg-emerald-600 text-white shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-emerald-600 dark:text-emerald-400'"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span> UP (Online)
                    </button>
                    <button
                        @click="setTableFilterStatus('down')"
                        type="button"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1"
                        :class="tableFilterStatus === 'down' ? 'bg-rose-600 text-white shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-rose-600 dark:text-rose-400'"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-rose-400"></span> DOWN (Offline)
                    </button>
                    <button
                        @click="setTableFilterStatus('isolir')"
                        type="button"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1"
                        :class="tableFilterStatus === 'isolir' ? 'bg-amber-600 text-white shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-amber-600 dark:text-amber-400'"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span> ISOLIR
                    </button>
                    <button
                        @click="setTableFilterStatus('expired')"
                        type="button"
                        class="px-2.5 py-1 rounded-lg text-xs font-bold transition flex items-center gap-1"
                        :class="tableFilterStatus === 'expired' ? 'bg-red-600 text-white shadow-2xs' : 'bg-slate-100 dark:bg-slate-800 text-red-600 dark:text-red-400'"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-red-400"></span> EXPIRED
                    </button>
                </div>
            </div>

            <!-- Table Container -->
            <div class="overflow-x-auto rounded-xl border border-slate-100 dark:border-slate-800">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/80 text-slate-400 uppercase font-bold text-[10px] tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Status</th>
                            <th class="py-3 px-4">Pelanggan / Kode</th>
                            <th class="py-3 px-4">Waktu Lengkap (WIB)</th>
                            <th class="py-3 px-4">Penyebab Disconnect / Keterangan</th>
                            <th class="py-3 px-4">Jaringan & Lokasi</th>
                            <th class="py-3 px-4 text-center">Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr
                            v-for="item in paginatedConnectionFeed"
                            :key="`${item.service_type}-${item.id}`"
                            class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors"
                        >
                            <!-- Status Badge -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span
                                    v-if="item.status === 'up'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 border border-emerald-200/60 dark:border-emerald-800/40"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                                    <span>ONLINE (UP)</span>
                                </span>
                                <span
                                    v-else-if="item.status === 'down'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 border border-rose-200/60 dark:border-rose-800/40"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    <span>OFFLINE (DOWN)</span>
                                </span>
                                <span
                                    v-else-if="item.status === 'expired'"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-100 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400 border border-rose-200/60 dark:border-rose-800/40"
                                >
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    <span>EXPIRED</span>
                                </span>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 border border-amber-200/60 dark:border-amber-800/40"
                                >
                                    <span>ISOLIR</span>
                                </span>
                            </td>

                            <!-- Pelanggan / Kode -->
                            <td class="py-3 px-4">
                                <div class="flex items-center gap-2">
                                    <span
                                        class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase tracking-wide shrink-0"
                                        :class="item.service_type === 'pppoe' ? 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300' : (item.service_type === 'hotspot_member' ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300' : 'bg-purple-100 text-purple-700 dark:bg-purple-950 dark:text-purple-300')"
                                    >
                                        {{ item.access_label || item.service_type }}
                                    </span>
                                    <div>
                                        <p class="font-bold text-slate-900 dark:text-white">{{ item.name }}</p>
                                        <p class="text-[10px] font-mono text-slate-400">{{ item.customer_code }} · {{ item.package_name }}</p>
                                    </div>
                                </div>
                            </td>

                            <!-- Waktu Lengkap (WIB) & Waktu Relatif -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <p class="font-mono font-bold text-slate-800 dark:text-slate-200 text-xs">
                                    {{ item.full_time }}
                                </p>
                                <p class="text-[10px] text-slate-400 mt-0.5 font-medium">
                                    ⏱️ {{ item.time_ago }}
                                </p>
                            </td>

                            <!-- Penyebab Disconnect / Keterangan -->
                            <td class="py-3 px-4">
                                <span
                                    class="inline-block px-2 py-0.5 rounded-md text-[11px] font-medium"
                                    :class="item.status === 'up' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 font-semibold'"
                                >
                                    {{ item.disconnect_cause }}
                                </span>
                            </td>

                            <!-- Jaringan & Lokasi -->
                            <td class="py-3 px-4 whitespace-nowrap">
                                <p class="text-xs font-mono text-slate-700 dark:text-slate-300">
                                    <template v-if="item.ip_address && item.ip_address !== '-'">IP: {{ item.ip_address }}</template>
                                    <template v-else-if="item.mac_address && item.mac_address !== '-'">MAC: {{ item.mac_address }}</template>
                                    <template v-else>IP: -</template>
                                </p>
                                <p class="text-[10px] text-slate-400">
                                    📍 {{ item.area_name }} · 🗄️ {{ item.odp_name }}
                                </p>
                            </td>

                            <!-- Aksi Cepat (WhatsApp Follow-up / Hapus Expired) -->
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <button
                                    v-if="item.service_type === 'hotspot' && item.status === 'expired'"
                                    @click="deleteFeedVoucher(item)"
                                    type="button"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-bold shadow-sm shadow-rose-500/20 active:scale-95 transition"
                                    title="Hapus Voucher Expired Ini"
                                >
                                    <span>🗑️ Hapus</span>
                                </button>
                                <a
                                    v-else-if="item.whatsapp_url"
                                    :href="item.whatsapp_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-[11px] font-bold shadow-sm shadow-emerald-500/20 active:scale-95 transition"
                                    title="Hubungi Pelanggan via WhatsApp"
                                >
                                    <span>💬 Hubungi WA</span>
                                </a>
                                <span v-else class="text-[10px] text-slate-400">-</span>
                            </td>
                        </tr>

                        <!-- Empty state -->
                        <tr v-if="!filteredConnectionFeed.length">
                            <td colspan="6" class="text-center py-10 text-slate-400">
                                <div class="w-12 h-12 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mx-auto text-xl mb-2">
                                    🔍
                                </div>
                                <p class="font-bold text-xs text-slate-600 dark:text-slate-300">Tidak ada sesi koneksi yang sesuai dengan filter.</p>
                                <p class="text-[11px] mt-1">Coba ubah kata kunci pencarian atau filter status koneksi di atas.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- ── Paginasi 10 (Pagination Controls) ── -->
            <div
                v-if="feedTotalItems > 0"
                class="mt-4 pt-4 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs"
            >
                <div class="flex items-center gap-2 text-slate-500 dark:text-slate-400">
                    <span>
                        Menampilkan
                        <strong class="text-slate-800 dark:text-slate-200">{{ feedStartIndex + 1 }}</strong>
                        -
                        <strong class="text-slate-800 dark:text-slate-200">{{ feedEndIndex }}</strong>
                        dari
                        <strong class="text-slate-800 dark:text-slate-200">{{ feedTotalItems }}</strong>
                        sesi
                    </span>
                    <span class="text-slate-300 dark:text-slate-700">|</span>
                    <div class="flex items-center gap-1.5">
                        <label for="feedPerPageSelect" class="text-[11px] text-slate-400">Baris:</label>
                        <select
                            id="feedPerPageSelect"
                            v-model.number="feedPerPage"
                            @change="onPerPageChange"
                            class="text-xs py-1 px-2 rounded-lg border border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-700 dark:text-slate-200 focus:ring-purple-500 focus:border-purple-500 cursor-pointer font-bold"
                        >
                            <option :value="10">10 / hal</option>
                            <option :value="25">25 / hal</option>
                            <option :value="50">50 / hal</option>
                            <option :value="100">100 / hal</option>
                        </select>
                    </div>
                </div>

                <div class="flex items-center gap-1 self-center sm:self-auto flex-wrap">
                    <!-- Prev Button -->
                    <button
                        @click="goToFeedPage(feedCurrentPage - 1)"
                        :disabled="feedCurrentPage <= 1"
                        type="button"
                        class="px-3 py-1.5 rounded-lg border text-xs font-bold transition flex items-center gap-1 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                        :class="feedCurrentPage <= 1 ? 'border-slate-200 dark:border-slate-800 text-slate-400' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 shadow-2xs active:scale-95'"
                    >
                        <span>‹</span>
                        <span>Sebelumnya</span>
                    </button>

                    <!-- Page Numbers -->
                    <template v-for="(p, idx) in visibleFeedPages" :key="idx">
                        <span
                            v-if="p === '...'"
                            class="px-2 py-1 text-slate-400 select-none text-xs font-bold"
                        >
                            ...
                        </span>
                        <button
                            v-else
                            @click="goToFeedPage(p)"
                            type="button"
                            class="min-w-[32px] h-8 px-2 rounded-lg text-xs font-bold transition cursor-pointer flex items-center justify-center"
                            :class="feedCurrentPage === p ? 'bg-purple-600 text-white shadow-sm shadow-purple-500/20' : 'border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/60'"
                        >
                            {{ p }}
                        </button>
                    </template>

                    <!-- Next Button -->
                    <button
                        @click="goToFeedPage(feedCurrentPage + 1)"
                        :disabled="feedCurrentPage >= feedTotalPages"
                        type="button"
                        class="px-3 py-1.5 rounded-lg border text-xs font-bold transition flex items-center gap-1 disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer"
                        :class="feedCurrentPage >= feedTotalPages ? 'border-slate-200 dark:border-slate-800 text-slate-400' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 shadow-2xs active:scale-95'"
                    >
                        <span>Selanjutnya</span>
                        <span>›</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 6. MODAL PUSAT PERINGATAN & INVESTIGASI INSIDEN NOC (3-TIER) ═══ -->
        <div v-if="activeModal === 'outage'" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full shadow-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                <div class="p-5 md:p-6 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between" :class="stats.smart_outage?.detected ? 'bg-rose-50 dark:bg-rose-950/30' : 'bg-slate-50 dark:bg-slate-800/60'">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl text-white flex items-center justify-center text-xl shadow-md" :class="stats.smart_outage?.detected ? 'bg-rose-600' : ((nasOfflineList.length || recentSingleDowns.length) ? 'bg-amber-500' : 'bg-emerald-600')">
                            {{ stats.smart_outage?.detected ? '🚨' : ((nasOfflineList.length || recentSingleDowns.length) ? '📡' : '✅') }}
                        </div>
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-white">Pusat Peringatan & Alarm NOC Realtime</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Klaster ODP/Area, status Router NAS, & pelanggan baru putus (≤15 menit)</p>
                        </div>
                    </div>
                    <button @click="activeModal = null" class="w-8 h-8 rounded-full bg-white/80 dark:bg-slate-800 text-slate-400 hover:text-slate-600 flex items-center justify-center cursor-pointer">
                        ✕
                    </button>
                </div>

                <div class="p-5 md:p-6 space-y-4 max-h-[460px] overflow-y-auto">
                    <!-- Section A: Critical Mass Outage Clusters (ODP / AREA / ALL NAS) -->
                    <div v-if="stats.smart_outage?.clusters?.length" class="space-y-2.5">
                        <h4 class="text-[11px] font-black uppercase tracking-wider text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
                            <span>🚨</span> Gangguan Kritis / Jalur Massal ({{ stats.smart_outage.clusters.length }})
                        </h4>
                        <div
                            v-for="(cl, idx) in stats.smart_outage.clusters"
                            :key="idx"
                            class="p-4 rounded-2xl bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-800/60"
                        >
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="font-bold text-xs text-slate-900 dark:text-white">
                                    {{ cl.target_type === 'ROUTER_NAS' ? '📡' : (cl.target_type === 'AREA' ? '🌐' : '📍') }} {{ cl.target_type }}: {{ cl.target_name }}
                                </span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white shrink-0">
                                    {{ cl.affected_count }} {{ cl.target_type === 'ROUTER_NAS' ? 'Router' : 'Pelanggan' }} Down
                                </span>
                            </div>
                            <p class="text-xs text-slate-700 dark:text-slate-300 mb-2">{{ cl.message }}</p>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                <strong>Terdampak:</strong>
                                <p class="mt-0.5 font-mono text-[10px] leading-relaxed">{{ cl.customers?.join(', ') }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Section B: Partial Router NAS Offline -->
                    <div v-if="nasOfflineList.length" class="space-y-2">
                        <h4 class="text-[11px] font-black uppercase tracking-wider text-amber-700 dark:text-amber-400 flex items-center gap-1.5">
                            <span>📡</span> Router NAS Tidak Terjangkau ({{ nasOfflineList.length }})
                        </h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div
                                v-for="nas in nasOfflineList"
                                :key="nas.nas_id || nas.name"
                                class="p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-xs"
                            >
                                <div class="font-bold text-amber-900 dark:text-amber-200 flex items-center justify-between">
                                    <span>{{ nas.name }}</span>
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-black bg-amber-500 text-white">OFFLINE</span>
                                </div>
                                <p class="text-[10px] text-amber-700 dark:text-amber-300/80 mt-1 truncate" :title="nas.error">{{ nas.error }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Section C: Recent Single Customer Downs (<= 15 minutes) -->
                    <div v-if="recentSingleDowns.length" class="space-y-2">
                        <h4 class="text-[11px] font-black uppercase tracking-wider text-orange-600 dark:text-orange-400 flex items-center gap-1.5">
                            <span>⚡</span> Pelanggan Baru Terputus ≤15 Menit Terakhir ({{ recentSingleDowns.length }})
                        </h4>
                        <div class="space-y-2">
                            <div
                                v-for="item in recentSingleDowns"
                                :key="item.id"
                                class="p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/80 dark:border-slate-700/60 flex items-center justify-between gap-3"
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-xs font-bold text-slate-900 dark:text-white">{{ item.name }}</span>
                                        <span class="text-[10px] font-mono text-slate-400">({{ item.customer_code }})</span>
                                        <span v-if="item.is_fiber_cut" class="px-1.5 py-0.5 rounded text-[9px] font-black bg-rose-100 text-rose-700 border border-rose-200">
                                            FIBER / ONT
                                        </span>
                                    </div>
                                    <p class="text-[10px] text-rose-600 dark:text-rose-400 font-semibold mt-0.5">{{ item.disconnect_cause }}</p>
                                    <p class="text-[10px] text-slate-400 mt-0.5">
                                        ⏱️ {{ item.full_time }} · 📍 {{ item.area_name }} · 🗄️ {{ item.odp_name }}
                                    </p>
                                </div>
                                <a
                                    v-if="item.whatsapp_url"
                                    :href="item.whatsapp_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="px-3 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-[11px] font-bold shrink-0 shadow-2xs"
                                >
                                    💬 WA
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- All Clear State -->
                    <div v-if="!stats.smart_outage?.clusters?.length && !nasOfflineList.length && !recentSingleDowns.length" class="text-center py-8">
                        <div class="text-4xl mb-2">🛡️</div>
                        <p class="text-sm font-black text-emerald-700 dark:text-emerald-400">Semua Jalur & Router NAS Aman</p>
                        <p class="text-xs text-slate-500 mt-1 max-w-md mx-auto">
                            Tidak ada gangguan massal ODP/Area, tidak ada Router NAS offline, dan tidak ada pelanggan baru putus dalam 15 menit terakhir.
                        </p>
                        <div class="mt-4 flex items-center justify-center gap-2 flex-wrap">
                            <button @click="testAlarmSound" type="button" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold cursor-pointer">
                                🔊 Tes Sirine Kritis
                            </button>
                            <button @click="playSoftWarningBeep" type="button" class="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 dark:bg-amber-900/40 text-amber-800 dark:text-amber-300 text-xs font-bold cursor-pointer">
                                🔔 Tes Beep Single Down
                            </button>
                        </div>
                    </div>
                </div>

                <div class="p-4 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex flex-wrap justify-between items-center gap-2">
                    <div class="flex items-center gap-2 flex-wrap">
                        <button @click="copyOutageReport" type="button" class="px-3.5 py-2 bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 rounded-xl text-xs font-bold text-slate-700 dark:text-slate-200 transition cursor-pointer">
                            📋 Salin Laporan
                        </button>
                        <button @click="shareOutageToWhatsApp" type="button" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                            <span>📲 Kirim ke WA Grup</span>
                        </button>
                        <Link :href="route('network-data.index')" class="px-3.5 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1 cursor-pointer">
                            <span>🗺️ Data Jaringan</span>
                        </Link>
                    </div>
                    <button @click="activeModal = null" type="button" class="px-4 py-2 bg-slate-900 dark:bg-white text-white dark:text-slate-900 rounded-xl text-xs font-bold cursor-pointer">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 7. MODAL DETAIL ISI SALDO & VOUCHER TERJUAL ═══ -->
        <div v-if="activeModal === 'topup_details' || activeModal === 'voucher_details'" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-xl w-full shadow-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="text-xl">{{ activeModal === 'topup_details' ? '💰' : '🎟️' }}</span>
                        <h3 class="text-base font-black text-slate-900 dark:text-white">
                            {{ activeModal === 'topup_details' ? `Rincian Transaksi Isi Saldo (${topupStats.period_label || 'Hari Ini'})` : `Rincian Penjualan Voucher (${voucherSalesStats.period_label || 'Hari Ini'})` }}
                        </h3>
                    </div>
                    <button @click="activeModal = null" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 hover:text-slate-600 flex items-center justify-center">
                        ✕
                    </button>
                </div>

                <div class="p-6 max-h-[380px] overflow-y-auto space-y-2.5">
                    <template v-if="activeModal === 'topup_details'">
                        <div
                            v-for="item in topupStats.recent_topups"
                            :key="item.id"
                            class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 flex items-center justify-between"
                        >
                            <div>
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ item.reseller_name }}</p>
                                <p class="text-[10px] text-slate-400 font-mono">{{ item.full_time }} ({{ item.time_ago }})</p>
                                <p class="text-[10px] text-slate-500 mt-0.5">{{ item.description }}</p>
                            </div>
                            <span class="text-sm font-black font-mono text-emerald-600 dark:text-emerald-400">{{ item.amount_formatted }}</span>
                        </div>
                    </template>

                    <template v-else>
                        <div
                            v-for="item in voucherSalesStats.recent_vouchers"
                            :key="item.id"
                            class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 flex items-center justify-between"
                        >
                            <div>
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ item.code }}</p>
                                <p class="text-[10px] text-purple-600 font-bold">{{ item.profile_name }} · {{ item.reseller_name }}</p>
                                <p class="text-[10px] text-slate-400 font-mono">{{ item.full_time }}</p>
                            </div>
                            <span class="text-sm font-black font-mono text-amber-600 dark:text-amber-400">{{ item.price_formatted }}</span>
                        </div>
                    </template>
                </div>

                <div class="p-4 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                    <button @click="activeModal = null" type="button" class="px-5 py-2 bg-slate-900 dark:bg-white text-white dark:text-slate-900 rounded-xl text-xs font-bold">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 8. MODAL DETAIL PPPOE, HOTSPOT MEMBER & VOUCHER KONEKSI ═══ -->
        <div v-if="activeModal === 'pppoe_all' || activeModal === 'hotspot_member_all' || activeModal === 'hotspot_all'" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-3xl w-full shadow-2xl border border-slate-100 dark:border-slate-800 overflow-hidden">
                <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <div class="flex items-center gap-2.5">
                        <span class="text-xl">{{ activeModal === 'pppoe_all' ? '🏠' : (activeModal === 'hotspot_member_all' ? '📶' : '🎟️') }}</span>
                        <h3 class="text-base font-black text-slate-900 dark:text-white">
                            {{ activeModal === 'pppoe_all' ? 'Daftar Sesi Pelanggan PPPoE (ONLINE & OFFLINE)' : (activeModal === 'hotspot_member_all' ? 'Daftar Sesi Hotspot / Member (ONLINE & OFFLINE)' : 'Daftar Sesi Voucher Hotspot (ONLINE & OFFLINE)') }}
                        </h3>
                    </div>
                    <button @click="activeModal = null" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 hover:text-slate-600 flex items-center justify-center cursor-pointer">
                        ✕
                    </button>
                </div>

                <div class="p-6 max-h-[440px] overflow-y-auto space-y-2">
                    <div
                        v-for="item in (activeModal === 'pppoe_all' ? pppoeStats.items : (activeModal === 'hotspot_member_all' ? hotspotMemberStats.items : hotspotStats.items))"
                        :key="item.id"
                        class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 flex items-center justify-between gap-3"
                    >
                        <div>
                            <div class="flex items-center gap-2">
                                <span
                                    class="w-2 h-2 rounded-full"
                                    :class="item.status === 'up' ? 'bg-emerald-500' : (item.status === 'isolir' ? 'bg-amber-500' : 'bg-rose-500')"
                                ></span>
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ item.name }}</p>
                                <span v-if="item.service_type !== 'hotspot'" class="text-[10px] font-mono text-slate-400">({{ item.customer_code }})</span>
                                <span v-else class="text-[10px] font-medium text-purple-600 dark:text-purple-400">({{ item.package_name }})</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                <strong class="text-slate-700 dark:text-slate-300">{{ item.full_time }}</strong> · {{ item.time_ago }}
                            </p>
                            <p class="text-[10px] text-slate-400 mt-0.5">
                                Keterangan: <span :class="item.status === 'up' ? 'text-emerald-600' : 'text-rose-600 font-bold'">{{ item.disconnect_cause }}</span> · 📍 {{ item.area_name }} / {{ item.odp_name }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a
                                v-if="item.whatsapp_url"
                                :href="item.whatsapp_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="px-3 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-[11px] font-bold shadow-sm"
                            >
                                WhatsApp
                            </a>
                        </div>
                    </div>
                    <p
                        v-if="!(activeModal === 'pppoe_all' ? pppoeStats.items : (activeModal === 'hotspot_member_all' ? hotspotMemberStats.items : hotspotStats.items))?.length"
                        class="text-xs text-center text-slate-400 py-8"
                    >
                        Belum ada data sesi pada layanan ini.
                    </p>
                </div>

                <div class="p-4 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex justify-end">
                    <button @click="activeModal = null" type="button" class="px-5 py-2 bg-slate-900 dark:bg-white text-white dark:text-slate-900 rounded-xl text-xs font-bold">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 9. MODAL DETAIL VOUCHER HOTSPOT EXPIRED (BISA DIHAPUS) ═══ -->
        <div v-if="activeModal === 'expired_vouchers'" class="fixed inset-0 z-[60] flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4 animate-in fade-in duration-150">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full shadow-2xl border border-slate-100 dark:border-slate-800 overflow-hidden animate-in zoom-in-95 duration-200">
                <!-- Header -->
                <div class="p-5 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between bg-rose-500/10">
                    <div class="flex items-center gap-2.5">
                        <span class="text-2xl">🎟️</span>
                        <div>
                            <h3 class="text-base font-black text-slate-900 dark:text-white">
                                Kelola & Hapus Voucher Hotspot Expired
                            </h3>
                            <p class="text-xs text-slate-500">
                                Total {{ stats.expired_voucher_count || (stats.expired_vouchers?.length || 0) }} voucher masa aktif telah kedaluwarsa
                            </p>
                        </div>
                    </div>
                    <button @click="activeModal = null" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 hover:text-slate-600 flex items-center justify-center">
                        ✕
                    </button>
                </div>

                <!-- Body -->
                <div class="p-6">
                    <!-- Toolbar: Search & Hapus Semua -->
                    <div class="flex items-center gap-2 mb-4">
                        <div class="relative flex-1">
                            <input
                                v-model="expiredSearch"
                                type="text"
                                placeholder="Cari kode voucher, profil, reseller..."
                                class="w-full text-xs rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2.5 pl-3 pr-7 focus:ring-rose-500 focus:border-rose-500"
                            />
                            <button
                                v-if="expiredSearch"
                                @click="expiredSearch = ''"
                                type="button"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 text-xs"
                            >
                                ✕
                            </button>
                        </div>
                        <button
                            v-if="(stats.expired_vouchers?.length || 0) > 0"
                            @click="deleteAllExpiredVouchers"
                            :disabled="isBulkDeleting"
                            type="button"
                            class="px-4 py-2.5 bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 text-white rounded-xl text-xs font-black transition flex items-center gap-1.5 shadow-sm shadow-rose-500/20 active:scale-95 disabled:opacity-50 shrink-0"
                            title="Hapus SEMUA voucher expired dari database & VizBillRadius"
                        >
                            <svg v-if="isBulkDeleting" class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            <span v-else>🗑️</span>
                            <span>Hapus Semua ({{ stats.expired_voucher_count || stats.expired_vouchers?.length || 0 }})</span>
                        </button>
                    </div>

                    <!-- List Container -->
                    <div class="max-h-[380px] overflow-y-auto space-y-2.5 pr-1">
                        <div
                            v-for="item in filteredExpiredVouchers"
                            :key="item.id"
                            class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-xs font-mono font-black text-slate-900 dark:text-white bg-slate-200 dark:bg-slate-700 px-2 py-0.5 rounded">
                                        {{ item.code }}
                                    </span>
                                    <span v-if="item.is_free" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400 border border-emerald-200/60">
                                        🎁 Gratis
                                    </span>
                                    <span v-else class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-400 border border-blue-200/60 font-mono">
                                        {{ item.price_formatted }}
                                    </span>
                                    <span class="text-[10px] text-slate-600 dark:text-slate-300 font-semibold truncate">
                                        {{ item.profile_name }} ({{ item.duration }})
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 text-[10px] text-slate-400 mt-1 flex-wrap">
                                    <span>👤 {{ item.reseller_name }}</span>
                                    <span>·</span>
                                    <span>📍 {{ item.area_name }}</span>
                                    <span>·</span>
                                    <span class="text-rose-500 font-medium">⏱️ Habis: {{ item.expired_at }}</span>
                                </div>
                            </div>

                            <button
                                @click="deleteSingleExpiredVoucher(item)"
                                :disabled="deletingVoucherId === item.id"
                                type="button"
                                class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1 shadow-xs active:scale-95 disabled:opacity-50 shrink-0"
                                title="Hapus voucher ini"
                            >
                                <svg v-if="deletingVoucherId === item.id" class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <span v-else>🗑️</span>
                                <span>Hapus</span>
                            </button>
                        </div>

                        <div v-if="!filteredExpiredVouchers.length" class="text-center py-10 text-xs text-slate-400">
                            <div class="text-4xl mb-2">🎉</div>
                            <p class="font-bold text-slate-700 dark:text-slate-200 text-sm">Tidak ada voucher expired</p>
                            <p class="text-[11px] mt-1">Seluruh voucher aktif atau database telah dibersihkan.</p>
                        </div>
                    </div>
                </div>

                <!-- Footer -->
                <div class="p-4 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <button @click="activeModal = null" type="button" class="px-4 py-2 bg-slate-200 dark:bg-slate-700 rounded-xl text-xs font-bold text-slate-700 dark:text-slate-200">
                        Tutup
                    </button>
                    <a
                        href="/vouchers/expired"
                        class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1 shadow-sm"
                    >
                        <span>Buka Halaman Lengkap Voucher Expired →</span>
                    </a>
                </div>
            </div>
        </div>
        <!-- ═══ 10. FLOATING LIVE NOC ALERT TOASTS (Pojok Kanan Bawah untuk Pelanggan Baru Putus) ═══ -->
        <div v-if="liveAlertToasts.length" class="fixed bottom-4 right-4 z-[70] flex flex-col gap-2.5 max-w-sm w-[calc(100vw-2rem)] pointer-events-none">
            <div
                v-for="t in liveAlertToasts"
                :key="t.key"
                class="pointer-events-auto rounded-2xl bg-white dark:bg-slate-900 shadow-2xl border-l-4 p-3.5 flex items-start justify-between gap-2.5 transition-all"
                :class="t.level === 'critical' ? 'border-l-rose-600 border border-rose-200 dark:border-rose-800' : 'border-l-amber-500 border border-amber-200 dark:border-amber-800'"
            >
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5">
                        <span class="text-sm">{{ t.level === 'critical' ? '🚨' : '⚠️' }}</span>
                        <span class="text-[11px] font-black uppercase tracking-wide" :class="t.level === 'critical' ? 'text-rose-600' : 'text-amber-700 dark:text-amber-400'">
                            {{ t.title }}
                        </span>
                    </div>
                    <p class="text-xs font-bold text-slate-900 dark:text-white mt-0.5 truncate">{{ t.name }}</p>
                    <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5">{{ t.detail }}</p>
                    <div class="mt-2 flex items-center gap-2">
                        <a
                            v-if="t.whatsapp_url"
                            :href="t.whatsapp_url"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-2.5 py-1 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white text-[10px] font-bold"
                        >
                            💬 Hubungi WA
                        </a>
                        <button
                            @click="openOutageModal"
                            type="button"
                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-[10px] font-bold cursor-pointer"
                        >
                            Detail NOC
                        </button>
                    </div>
                </div>
                <button
                    @click="dismissLiveToast(t.key)"
                    type="button"
                    class="text-slate-400 hover:text-slate-600 text-xs font-bold p-1 cursor-pointer"
                >
                    ✕
                </button>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, shallowRef, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import AppLayout from '@/Layouts/AppLayout.vue';
import RealtimeWidget from '@/Components/Dashboard/RealtimeWidget.vue';

const props = defineProps({
    realtimeStats: {
        type: Object,
        default: () => ({}),
    },
    availableAreas: {
        type: Array,
        default: () => [],
    },
    availableNas: {
        type: Array,
        default: () => [],
    },
    selectedAreaId: {
        type: [String, Number],
        default: 'all',
    },
    selectedNasId: {
        type: [String, Number],
        default: 'all',
    },
    selectedPeriod: {
        type: String,
        default: 'today',
    },
    selectedService: {
        type: String,
        default: 'all',
    },
    selectedStatus: {
        type: String,
        default: 'all',
    },
    searchQuery: {
        type: String,
        default: '',
    },
    nasStats: {
        type: Object,
        default: () => ({ total_nas: 1 }),
    },
});

// State Filter
const activeAreaId = ref(props.selectedAreaId);
const activeNasId = ref(props.selectedNasId);
const activePeriod = ref(props.selectedPeriod);
const activeService = ref(props.selectedService);
const activeStatus = ref(props.selectedStatus);
const searchKeyword = ref(props.searchQuery);
const tableFilterStatus = ref('all');

// Live State Data (shallowRef mencegah Vue membuat puluhan ribu nested Proxy setiap polling)
const stats = shallowRef({ ...props.realtimeStats });
const isRefreshing = ref(false);
let activeAbortController = null;
let searchDebounceTimer = null;
const realtimeWidgetRef = ref(null);
const lastUpdated = ref(props.realtimeStats?.last_updated || new Date().toLocaleTimeString('id-ID'));
const activeModal = ref(null);
const isOutageDismissed = ref(false);
const isWarningDismissed = ref(false);
const isAlarmSoundEnabled = ref(true);
const isDesktopNotifEnabled = ref(false);
const liveAlertToasts = ref([]);
const seenDownIds = new Set();
let lastOutageFingerprint = props.realtimeStats?.smart_outage?.fingerprint || '';

const nasOfflineList = computed(() => stats.value.smart_outage?.nas_offline || []);
const recentSingleDowns = computed(() => stats.value.smart_outage?.recent_single_downs || []);
let audioCtx = null;
let alarmIntervalTimer = null;
let activeSirenStopper = null;
let unlockAudioGesture = null;
const expiredSearch = ref('');
const deletingVoucherId = ref(null);
const isBulkDeleting = ref(false);

const filteredExpiredVouchers = computed(() => {
    let list = stats.value.expired_vouchers || [];
    if (!expiredSearch.value) return list;
    const q = expiredSearch.value.toLowerCase();
    return list.filter((v) =>
        (v.code && v.code.toLowerCase().includes(q)) ||
        (v.username && v.username.toLowerCase().includes(q)) ||
        (v.profile_name && v.profile_name.toLowerCase().includes(q)) ||
        (v.reseller_name && v.reseller_name.toLowerCase().includes(q)) ||
        (v.area_name && v.area_name.toLowerCase().includes(q))
    );
});

// Auto Refresh & Countdown Timer
const pollInterval = ref(30); // Default 30s
const countdown = ref(30);
let timerInterval = null;

const refreshOptions = [
    { label: 'Pause', value: 0 },
    { label: '5s', value: 5 },
    { label: '15s', value: 15 },
    { label: '30s', value: 30 },
    { label: '60s', value: 60 },
];

const setPollInterval = (sec) => {
    pollInterval.value = sec;
    countdown.value = sec;
};

// Computed Helpers
const currentAreaName = computed(() => {
    if (activeAreaId.value === 'all') return 'Seluruh Wilayah (Nasional)';
    const found = props.availableAreas.find((a) => a.id == activeAreaId.value);
    return found ? found.name : 'Wilayah';
});

const trafficStats = computed(() => stats.value.traffic || {
    download_mbps: null,
    upload_mbps: null,
    total_mbps: null,
    peak_mbps_today: null,
    download_gb_today: null,
    upload_gb_today: null,
    total_gb_today: null,
    source_type: 'unavailable',
    data_available: false,
    history: [],
});

const trafficHistory = computed(() => trafficStats.value.history || []);
const metric = (value) => value === null || value === undefined ? '—' : value;
const dailyUsageLabel = computed(() => trafficStats.value.daily_usage_status === 'partial'
    ? 'RADIUS hari ini · parsial sejak observasi'
    : trafficStats.value.daily_usage_status === 'recorded' ? 'RADIUS teramati hari ini' : 'Volume RADIUS belum tersedia');

const pppoeStats = computed(() => stats.value.pppoe || {
    online: 0,
    down: 0,
    isolir: 0,
    total: 0,
    uptime_rate: 100,
    items: [],
});

const pppoeDownSample = computed(() => {
    return (pppoeStats.value.items || []).filter((i) => i.status === 'down').slice(0, 3);
});

const hotspotMemberStats = computed(() => stats.value.hotspot_member || {
    online: 0,
    down: 0,
    isolir: 0,
    total: 0,
    uptime_rate: 100,
    items: [],
});

const hotspotMemberDownSample = computed(() => {
    return (hotspotMemberStats.value.items || []).filter((i) => i.status === 'down').slice(0, 3);
});

const hotspotStats = computed(() => stats.value.hotspot || {
    online: 0,
    down: 0,
    available: 0,
    total: 0,
    uptime_rate: 100,
    items: [],
});

const hotspotSample = computed(() => {
    return (hotspotStats.value.items || []).slice(0, 3);
});

const topupStats = computed(() => stats.value.topup || {
    today_amount_formatted: 'Rp 0',
    today_count: 0,
    total_all_formatted: 'Rp 0',
    recent_topups: [],
});

const voucherSalesStats = computed(() => stats.value.voucher_sales || {
    today_amount_formatted: 'Rp 0',
    today_count: 0,
    breakdown: [],
    recent_vouchers: [],
});

// SVG Chart Calculations
const rxLinePoints = computed(() => {
    const list = trafficHistory.value;
    if (!list.length) return '';
    const maxVal = Math.max(50, ...list.map((d) => Math.max(d.rx, d.tx))) * 1.15;
    return list
        .map((d, idx) => {
            const x = list.length === 1 ? 500 : (idx / (list.length - 1)) * 500;
            const y = 95 - (d.rx / maxVal) * 85;
            return `${x},${y}`;
        })
        .join(' ');
});

const rxAreaPoints = computed(() => {
    const line = rxLinePoints.value;
    return trafficHistory.value.length < 2 ? '' : `0,100 ${line} 500,100`;
});

const txLinePoints = computed(() => {
    const list = trafficHistory.value;
    if (!list.length) return '';
    const maxVal = Math.max(50, ...list.map((d) => Math.max(d.rx, d.tx))) * 1.15;
    return list
        .map((d, idx) => {
            const x = list.length === 1 ? 500 : (idx / (list.length - 1)) * 500;
            const y = 95 - (d.tx / maxVal) * 85;
            return `${x},${y}`;
        })
        .join(' ');
});

const txAreaPoints = computed(() => {
    const line = txLinePoints.value;
    return trafficHistory.value.length < 2 ? '' : `0,100 ${line} 500,100`;
});

const latestX = computed(() => 500);
const latestRxY = computed(() => {
    const list = trafficHistory.value;
    if (!list.length) return 50;
    const maxVal = Math.max(50, ...list.map((d) => Math.max(d.rx, d.tx))) * 1.15;
    const last = list[list.length - 1];
    return 95 - (last.rx / maxVal) * 85;
});

// Server-Paginated Connection Feed (hemat >95% payload & tanpa beban filter ribuan objek di browser)
const feedCurrentPage = ref(props.realtimeStats?.connection_feed_meta?.current_page || 1);
const feedPerPage = ref(props.realtimeStats?.connection_feed_meta?.per_page || 10);

const feedMeta = computed(() => stats.value.connection_feed_meta || null);
const filteredConnectionFeed = computed(() => stats.value.connection_feed || []);

const feedTotalItems = computed(() => {
    if (feedMeta.value) return Number(feedMeta.value.total || 0);
    return filteredConnectionFeed.value.length;
});
const feedTotalPages = computed(() => {
    if (feedMeta.value) return Math.max(1, Number(feedMeta.value.last_page || 1));
    return Math.max(1, Math.ceil(feedTotalItems.value / feedPerPage.value));
});
const feedStartIndex = computed(() => {
    if (feedMeta.value) return Math.max(0, Number(feedMeta.value.from || 1) - 1);
    return (feedCurrentPage.value - 1) * feedPerPage.value;
});
const feedEndIndex = computed(() => {
    if (feedMeta.value) return Number(feedMeta.value.to || 0);
    return Math.min(feedStartIndex.value + feedPerPage.value, feedTotalItems.value);
});
const paginatedConnectionFeed = computed(() => {
    if (feedMeta.value) return filteredConnectionFeed.value;
    return filteredConnectionFeed.value.slice(feedStartIndex.value, feedStartIndex.value + feedPerPage.value);
});

const goToFeedPage = (page) => {
    if (page >= 1 && page <= feedTotalPages.value && page !== feedCurrentPage.value) {
        feedCurrentPage.value = page;
        fetchRealtimeData({ force: false });
    }
};

const onPerPageChange = () => {
    feedCurrentPage.value = 1;
    fetchRealtimeData({ force: false });
};

const setTableFilterStatus = (status) => {
    if (tableFilterStatus.value === status) return;
    tableFilterStatus.value = status;
    feedCurrentPage.value = 1;
    fetchRealtimeData({ force: false });
};

// Calculate visible page numbers for pagination buttons
const visibleFeedPages = computed(() => {
    const total = feedTotalPages.value;
    const current = feedCurrentPage.value;
    const delta = 2;
    const range = [];
    const rangeWithDots = [];
    let l;

    for (let i = 1; i <= total; i++) {
        if (i === 1 || i === total || (i >= current - delta && i <= current + delta)) {
            range.push(i);
        }
    }

    for (let i of range) {
        if (l) {
            if (i - l === 2) {
                rangeWithDots.push(l + 1);
            } else if (i - l !== 1) {
                rangeWithDots.push('...');
            }
        }
        rangeWithDots.push(i);
        l = i;
    }

    return rangeWithDots;
});

// Methods
const onSearchInput = () => {
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    searchDebounceTimer = setTimeout(() => {
        feedCurrentPage.value = 1;
        fetchRealtimeData({ force: false });
    }, 350);
};

const onFilterChange = () => {
    feedCurrentPage.value = 1;
    fetchRealtimeData({ force: false });
};

const fetchRealtimeData = async ({ force = false } = {}) => {
    if (activeAbortController) {
        activeAbortController.abort();
    }
    const controller = new AbortController();
    activeAbortController = controller;
    isRefreshing.value = true;
    try {
        const params = {
            area_id: activeAreaId.value,
            nas_id: activeNasId.value,
            period: activePeriod.value,
            service: activeService.value,
            status: activeStatus.value,
            search: searchKeyword.value,
            feed_page: feedCurrentPage.value,
            feed_per_page: feedPerPage.value,
            table_status: tableFilterStatus.value,
        };
        if (force) {
            params.force = 1;
        }
        const res = await axios.get('/dashboard/realtime-api', {
            params,
            signal: controller.signal,
        });
        if (res.data) {
            stats.value = res.data;
            if (res.data.connection_feed_meta?.current_page) {
                feedCurrentPage.value = res.data.connection_feed_meta.current_page;
            }
            lastUpdated.value = res.data.last_updated || new Date().toLocaleTimeString('id-ID');
            evaluateLiveAlerts(res.data);
        }
    } catch (e) {
        if (!axios.isCancel(e) && e?.name !== 'CanceledError') {
            console.warn('Refresh error:', e);
        }
    } finally {
        if (activeAbortController === controller) {
            activeAbortController = null;
            isRefreshing.value = false;
            countdown.value = pollInterval.value;
        }
    }
};

const triggerManualRefresh = () => fetchRealtimeData({ force: true });

// ═══ AUDIO ALARM ENGINE (Web Audio API Synthesizer) ═══
const initAudioContext = () => {
    if (!audioCtx) {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        if (AudioContextClass) {
            audioCtx = new AudioContextClass();
        }
    }
    if (audioCtx && audioCtx.state === 'suspended') {
        audioCtx.resume();
    }
    return audioCtx;
};

// Play a short acoustic chime (for test/feedback)
const playChime = (frequency = 880, duration = 0.15) => {
    try {
        const ctx = initAudioContext();
        if (!ctx) return;
        const now = ctx.currentTime;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(frequency, now);

        gain.gain.setValueAtTime(0.0001, now);
        gain.gain.exponentialRampToValueAtTime(0.2, now + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + duration);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start(now);
        osc.stop(now + duration + 0.05);
    } catch (e) {
        console.warn('Audio chime error:', e);
    }
};

const stopCurrentAlertSound = () => {
    if (activeSirenStopper) {
        try {
            activeSirenStopper();
        } catch (e) {}
        activeSirenStopper = null;
    }
};

// Play emergency ambulance-style sweeping siren alert
const playAlertSound = () => {
    try {
        stopCurrentAlertSound();
        const ctx = initAudioContext();
        if (!ctx) return;
        const now = ctx.currentTime;

        const cycles = 3;
        const halfCycle = 0.45; // 0.45s naik + 0.45s turun = 0.90s per siklus "weee-wooo"
        const totalDuration = cycles * halfCycle * 2;
        const lowFreq = 620;
        const highFreq = 1220;

        const primaryOsc = ctx.createOscillator();
        const harmonicOsc = ctx.createOscillator();
        const filter = ctx.createBiquadFilter();
        const masterGain = ctx.createGain();

        primaryOsc.type = 'sawtooth';
        harmonicOsc.type = 'triangle';
        harmonicOsc.detune.setValueAtTime(6, now);

        filter.type = 'lowpass';
        filter.Q.setValueAtTime(2.2, now);

        primaryOsc.frequency.setValueAtTime(lowFreq, now);
        harmonicOsc.frequency.setValueAtTime(lowFreq, now);
        filter.frequency.setValueAtTime(lowFreq * 2.4, now);

        for (let i = 0; i < cycles; i++) {
            const peakTime = now + i * (halfCycle * 2) + halfCycle;
            const troughTime = now + (i + 1) * (halfCycle * 2);

            primaryOsc.frequency.linearRampToValueAtTime(highFreq, peakTime);
            primaryOsc.frequency.linearRampToValueAtTime(lowFreq, troughTime);

            harmonicOsc.frequency.linearRampToValueAtTime(highFreq, peakTime);
            harmonicOsc.frequency.linearRampToValueAtTime(lowFreq, troughTime);

            filter.frequency.linearRampToValueAtTime(highFreq * 2.2, peakTime);
            filter.frequency.linearRampToValueAtTime(lowFreq * 2.4, troughTime);
        }

        masterGain.gain.setValueAtTime(0.0001, now);
        masterGain.gain.exponentialRampToValueAtTime(0.24, now + 0.05);
        masterGain.gain.setValueAtTime(0.24, Math.max(now + 0.06, now + totalDuration - 0.14));
        masterGain.gain.exponentialRampToValueAtTime(0.0001, now + totalDuration + 0.04);

        primaryOsc.connect(filter);
        harmonicOsc.connect(filter);
        filter.connect(masterGain);
        masterGain.connect(ctx.destination);

        let stopped = false;
        const cleanup = () => {
            if (stopped) return;
            stopped = true;
            try {
                const t = ctx.currentTime;
                masterGain.gain.cancelScheduledValues(t);
                masterGain.gain.setValueAtTime(Math.max(masterGain.gain.value, 0.0001), t);
                masterGain.gain.exponentialRampToValueAtTime(0.0001, t + 0.04);
                primaryOsc.stop(t + 0.05);
                harmonicOsc.stop(t + 0.05);
            } catch (e) {}
            if (activeSirenStopper === cleanup) {
                activeSirenStopper = null;
            }
        };

        activeSirenStopper = cleanup;
        primaryOsc.onended = () => {
            if (activeSirenStopper === cleanup) {
                activeSirenStopper = null;
            }
        };

        primaryOsc.start(now);
        harmonicOsc.start(now);
        primaryOsc.stop(now + totalDuration + 0.08);
        harmonicOsc.stop(now + totalDuration + 0.08);
    } catch (e) {
        console.warn('Play alert sound error:', e);
    }
};

const startAlarmLoop = () => {
    stopAlarmLoop();
    if (!isAlarmSoundEnabled.value) return;

    // Play immediate ambulance siren alert
    playAlertSound();

    // Loop every 8 seconds while outage persists & unacknowledged
    alarmIntervalTimer = setInterval(() => {
        if (stats.value.smart_outage?.detected && !isOutageDismissed.value && isAlarmSoundEnabled.value) {
            playAlertSound();
        } else {
            stopAlarmLoop();
        }
    }, 8000);
};

const stopAlarmLoop = () => {
    if (alarmIntervalTimer) {
        clearInterval(alarmIntervalTimer);
        alarmIntervalTimer = null;
    }
    stopCurrentAlertSound();
};

const toggleAlarmSound = () => {
    isAlarmSoundEnabled.value = !isAlarmSoundEnabled.value;
    try {
        localStorage.setItem('noc_smart_outage_sound', isAlarmSoundEnabled.value ? '1' : '0');
    } catch (e) {}

    if (isAlarmSoundEnabled.value) {
        playChime(880, 0.15);
        if (stats.value.smart_outage?.detected && !isOutageDismissed.value) {
            startAlarmLoop();
        }
    } else {
        stopAlarmLoop();
    }
};

// Play gentle 2-tone ping for single customer newly disconnected (distinct from critical siren)
const playSoftWarningBeep = () => {
    try {
        const ctx = initAudioContext();
        if (!ctx) return;
        const now = ctx.currentTime;
        const notes = [
            { freq: 659.25, start: 0.00, dur: 0.12 },
            { freq: 523.25, start: 0.16, dur: 0.18 },
        ];
        notes.forEach(({ freq, start, dur }) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'triangle';
            osc.frequency.setValueAtTime(freq, now + start);
            gain.gain.setValueAtTime(0.0001, now + start);
            gain.gain.exponentialRampToValueAtTime(0.18, now + start + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + start + dur);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start(now + start);
            osc.stop(now + start + dur + 0.05);
        });
    } catch (e) {
        console.warn('Soft warning beep error:', e);
    }
};

const pushLiveToast = (toast) => {
    const key = toast.key || `${Date.now()}-${Math.random()}`;
    if (liveAlertToasts.value.some((t) => t.key === key)) return;
    liveAlertToasts.value = [{ ...toast, key }, ...liveAlertToasts.value].slice(0, 4);
    setTimeout(() => {
        dismissLiveToast(key);
    }, toast.level === 'critical' ? 20000 : 12000);
};

const dismissLiveToast = (key) => {
    liveAlertToasts.value = liveAlertToasts.value.filter((t) => t.key !== key);
};

const sendDesktopNotification = (title, body) => {
    if (!isDesktopNotifEnabled.value || typeof window === 'undefined' || !('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;
    try {
        new Notification(title, { body, tag: 'vizbill-noc-alert' });
    } catch (e) {}
};

const toggleDesktopNotif = async () => {
    if (typeof window === 'undefined' || !('Notification' in window)) {
        Swal.fire({ icon: 'info', title: 'Browser Tidak Mendukung', text: 'Browser ini tidak mendukung Notifikasi Desktop.' });
        return;
    }
    if (isDesktopNotifEnabled.value) {
        isDesktopNotifEnabled.value = false;
        try { localStorage.setItem('noc_desktop_notif', '0'); } catch (e) {}
        return;
    }
    let perm = Notification.permission;
    if (perm === 'default') {
        perm = await Notification.requestPermission();
    }
    if (perm === 'granted') {
        isDesktopNotifEnabled.value = true;
        try { localStorage.setItem('noc_desktop_notif', '1'); } catch (e) {}
        sendDesktopNotification('Notifikasi NOC Aktif', 'Anda akan menerima popup otomatis saat ada jalur/pelanggan baru putus.');
    } else {
        Swal.fire({ icon: 'warning', title: 'Izin Ditolak', text: 'Aktifkan izin Notifications untuk situs ini di pengaturan browser Anda.' });
    }
};

const evaluateLiveAlerts = (data) => {
    const so = data?.smart_outage || {};

    // 1. Jika muncul fingerprint gangguan massal BARU, buka kembali banner & nyalakan sirine
    const fp = so.fingerprint || '';
    if (so.detected && fp && fp !== lastOutageFingerprint) {
        lastOutageFingerprint = fp;
        isOutageDismissed.value = false;
        if (isAlarmSoundEnabled.value) startAlarmLoop();
        sendDesktopNotification('🚨 GANGGUAN MASSAL NOC TERDETEKSI', so.summary || 'Periksa Dashboard Realtime segera!');
        pushLiveToast({
            key: `crit-${fp}`,
            level: 'critical',
            title: 'Gangguan Jalur / Router Kritis',
            name: (so.clusters || []).map((c) => `${c.target_type}: ${c.target_name}`).join(', ') || 'Insiden NOC',
            detail: so.summary || 'Gangguan massal terdeteksi.',
            whatsapp_url: null,
        });
    } else if (!so.detected) {
        lastOutageFingerprint = '';
    }

    // 2. Deteksi pelanggan tunggal BARU putus (<=15 menit) yang belum pernah dinotifikasi di sesi ini
    const singles = so.recent_single_downs || [];
    let hasNewSingle = false;
    for (const item of singles) {
        const uniq = `${item.id}-${item.exact_timestamp}`;
        if (!seenDownIds.has(uniq)) {
            seenDownIds.add(uniq);
            hasNewSingle = true;
            pushLiveToast({
                key: `down-${uniq}`,
                level: 'warning',
                title: item.is_fiber_cut ? 'Pelanggan Putus (Fiber/ONT)' : 'Pelanggan Baru Offline',
                name: `${item.name} (${item.customer_code})`,
                detail: `${item.disconnect_cause} · ${item.odp_name} · ${item.full_time}`,
                whatsapp_url: item.whatsapp_url || null,
            });
            sendDesktopNotification(
                `⚠️ Pelanggan Putus: ${item.name}`,
                `${item.disconnect_cause} · ${item.odp_name} (${item.area_name})`
            );
        }
    }
    if (hasNewSingle) {
        isWarningDismissed.value = false;
        if (isAlarmSoundEnabled.value && !so.detected) {
            playSoftWarningBeep();
        }
    }
};

const buildIncidentReportText = () => {
    const so = stats.value.smart_outage || {};
    const lines = [];
    lines.push(`🚨 *LAPORAN MONITORING NOC REALTIME*`);
    lines.push(`Waktu: ${stats.value.last_updated_full || lastUpdated.value}`);
    lines.push('');
    if (so.clusters?.length) {
        lines.push('*[GANGGUAN KRITIS / MASSAL]*');
        so.clusters.forEach((cl, idx) => {
            lines.push(`${idx + 1}. ${cl.target_type}: *${cl.target_name}* (${cl.affected_count} terdampak)`);
            lines.push(`   ${cl.message}`);
            if (cl.customers?.length) {
                lines.push(`   Daftar: ${cl.customers.slice(0, 10).join(', ')}${cl.customers.length > 10 ? ', ...' : ''}`);
            }
        });
        lines.push('');
    }
    if (nasOfflineList.value.length) {
        lines.push('*[ROUTER NAS OFFLINE]*');
        nasOfflineList.value.forEach((n) => lines.push(`• ${n.name} (${n.error})`));
        lines.push('');
    }
    if (recentSingleDowns.value.length) {
        lines.push(`*[PELANGGAN BARU PUTUS ≤15 MENIT (${recentSingleDowns.value.length})]*`);
        recentSingleDowns.value.slice(0, 8).forEach((it) => {
            lines.push(`• ${it.name} (${it.customer_code}) · ${it.odp_name} · ${it.disconnect_cause}`);
        });
    }
    if (!so.clusters?.length && !nasOfflineList.value.length && !recentSingleDowns.value.length) {
        lines.push('✅ Semua jalur & router dalam kondisi normal.');
    }
    return lines.join('\n');
};

const testAlarmSound = () => {
    initAudioContext();
    playAlertSound();
    pushLiveToast({
        key: `test-${Date.now()}`,
        level: 'critical',
        title: 'Tes Alarm Sirine Ambulans NOC',
        name: 'Sistem Suara & Notifikasi Berfungsi Normal',
        detail: 'Sirine ambulans aktif untuk gangguan massal • Beep 2-nada untuk 1 pelanggan baru putus.',
        whatsapp_url: null,
    });
};

const openOutageModal = () => {
    stopAlarmLoop(); // Mute alarm as operator investigates the ODP
    activeModal.value = 'outage';
};

const dismissOutage = () => {
    stopAlarmLoop();
    isOutageDismissed.value = true;
};

const copyOutageReport = async () => {
    const text = buildIncidentReportText();
    try {
        await navigator.clipboard.writeText(text);
        Swal.fire({ icon: 'success', title: 'Tersalin!', text: 'Laporan insiden NOC disalin ke clipboard.', timer: 1600, showConfirmButton: false });
    } catch (e) {
        alert(text);
    }
};

const shareOutageToWhatsApp = () => {
    const text = buildIncidentReportText();
    window.open(`https://wa.me/?text=${encodeURIComponent(text)}`, '_blank', 'noopener,noreferrer');
};

// Auto start/stop alarm on live outage state change
watch(() => stats.value.smart_outage?.detected, (isDetected) => {
    if (isDetected && !isOutageDismissed.value && isAlarmSoundEnabled.value) {
        startAlarmLoop();
    } else if (!isDetected) {
        stopAlarmLoop();
    }
});

const deleteFeedVoucher = async (item) => {
    const result = await Swal.fire({
        title: `Hapus Voucher ${item.customer_code || item.name}?`,
        text: 'Voucher expired ini akan dihapus permanen dari sistem & VizBillRadius.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal',
    });

    if (!result.isConfirmed) return;

    try {
        const res = await axios.post(`/dashboard/vouchers/${item.id}/delete`);
        if (res.data?.success) {
            Swal.fire({
                title: 'Berhasil!',
                text: res.data.message || 'Voucher expired berhasil dihapus.',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false,
            });
            triggerManualRefresh();
        }
    } catch (e) {
        Swal.fire({
            title: 'Gagal',
            text: e.response?.data?.message || 'Gagal menghapus voucher.',
            icon: 'error',
        });
    }
};

const deleteSingleExpiredVoucher = async (item) => {
    const result = await Swal.fire({
        title: `Hapus Voucher ${item.code}?`,
        text: 'Voucher akan dihapus permanen dari sistem & VizBillRadius.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal',
    });

    if (!result.isConfirmed) return;

    deletingVoucherId.value = item.id;
    try {
        const res = await axios.post(`/dashboard/vouchers/${item.id}/delete`);
        if (res.data?.success) {
            const nextVouchers = (stats.value.expired_vouchers || []).filter((v) => v.id !== item.id);
            stats.value = {
                ...stats.value,
                expired_vouchers: nextVouchers,
                expired_voucher_count: Math.max(0, (stats.value.expired_voucher_count || 0) - 1),
            };
            Swal.fire({
                title: 'Berhasil!',
                text: res.data.message || 'Voucher berhasil dihapus.',
                icon: 'success',
                timer: 1500,
                showConfirmButton: false,
            });
            triggerManualRefresh();
        }
    } catch (e) {
        Swal.fire({
            title: 'Gagal',
            text: e.response?.data?.message || 'Gagal menghapus voucher.',
            icon: 'error',
        });
    } finally {
        deletingVoucherId.value = null;
    }
};

const deleteAllExpiredVouchers = async () => {
    const count = stats.value.expired_voucher_count || stats.value.expired_vouchers?.length || 0;
    const result = await Swal.fire({
        title: `Hapus SEMUA (${count}) Voucher Expired?`,
        text: 'Seluruh voucher yang telah habis masa aktifnya akan dibersihkan permanen dari database & VizBillRadius.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: `Ya, Hapus Semua (${count})!`,
        cancelButtonText: 'Batal',
    });

    if (!result.isConfirmed) return;

    isBulkDeleting.value = true;
    try {
        const res = await axios.post('/dashboard/vouchers/delete-expired');
        if (res.data?.success) {
            stats.value = {
                ...stats.value,
                expired_vouchers: [],
                expired_voucher_count: 0,
            };
            Swal.fire({
                title: 'Dibersihkan!',
                text: res.data.message || 'Semua voucher expired berhasil dihapus.',
                icon: 'success',
                timer: 2000,
                showConfirmButton: false,
            });
            triggerManualRefresh();
        }
    } catch (e) {
        Swal.fire({
            title: 'Gagal',
            text: e.response?.data?.message || 'Gagal menghapus voucher expired massal.',
            icon: 'error',
        });
    } finally {
        isBulkDeleting.value = false;
    }
};

// Lifecycle
onMounted(() => {
    // Load stored sound & desktop notification preferences from localStorage
    try {
        const savedSound = localStorage.getItem('noc_smart_outage_sound');
        if (savedSound !== null) {
            isAlarmSoundEnabled.value = savedSound === '1';
        }
        const savedDesktop = localStorage.getItem('noc_desktop_notif');
        if (savedDesktop === '1' && typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted') {
            isDesktopNotifEnabled.value = true;
        }
    } catch (e) {}

    // Seed daftar single-down awal agar toast hanya muncul untuk pelanggan yang BARU putus setelah halaman dibuka
    (stats.value.smart_outage?.recent_single_downs || []).forEach((it) => {
        seenDownIds.add(`${it.id}-${it.exact_timestamp}`);
    });

    // Setup browser gesture unlock for Web Audio API
    unlockAudioGesture = () => {
        initAudioContext();
        if (stats.value.smart_outage?.detected && !isOutageDismissed.value && isAlarmSoundEnabled.value) {
            startAlarmLoop();
        }
        window.removeEventListener('click', unlockAudioGesture);
        window.removeEventListener('keydown', unlockAudioGesture);
        window.removeEventListener('touchstart', unlockAudioGesture);
    };
    window.addEventListener('click', unlockAudioGesture, { passive: true });
    window.addEventListener('keydown', unlockAudioGesture, { passive: true });
    window.addEventListener('touchstart', unlockAudioGesture, { passive: true });

    if (stats.value.smart_outage?.detected && !isOutageDismissed.value && isAlarmSoundEnabled.value) {
        startAlarmLoop();
    }

    timerInterval = setInterval(() => {
        if (pollInterval.value <= 0 || document.hidden) return;
        if (countdown.value > 1) {
            countdown.value--;
        } else {
            countdown.value = pollInterval.value;
            fetchRealtimeData({ force: false });
        }
    }, 1000);
});

onBeforeUnmount(() => {
    stopAlarmLoop();
    if (timerInterval) clearInterval(timerInterval);
    if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    if (activeAbortController) activeAbortController.abort();
    if (unlockAudioGesture) {
        window.removeEventListener('click', unlockAudioGesture);
        window.removeEventListener('keydown', unlockAudioGesture);
        window.removeEventListener('touchstart', unlockAudioGesture);
    }
});
</script>
