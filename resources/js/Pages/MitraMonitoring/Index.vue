<template>
    <AppLayout
        title="Monitor Koneksi Mitra (MRTG NOC)"
        subtitle="Sistem MRTG multi-timeframe, statistik 95th percentile, & inspeksi port router MikroTik seluruh Mitra"
    >
        <!-- ═══ 1. NOC MULTI-TENANT COMMAND BAR ═══ -->
        <div class="ws-hero-compact relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs mb-4">
            <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-500 via-indigo-500 to-sky-500"></div>

            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-600 via-teal-600 to-indigo-600 text-white shadow-sm flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white tracking-tight">
                                MRTG &amp; NOC Command Center Mitra
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                                LIVE RRD TELEMETRY
                            </span>
                            <span v-if="incidents.length > 0" class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white shadow-xs">
                                {{ incidents.length }} Anomali Terdeteksi
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            MRTG Multi-Router (Live · 24j · 7h · 30h), 95th Percentile ISP, &amp; Port Scanner MikroTik · Update:
                            <strong class="font-mono text-slate-700 dark:text-slate-200">{{ snapshot.last_updated_full || lastUpdated }}</strong>
                        </p>
                    </div>
                </div>

                <!-- Auto-refresh, Holding Scope, Alarm & Probe Controls -->
                <div class="flex items-center gap-2 flex-wrap">
                    <!-- Holding + Mitra Toggle -->
                    <button
                        type="button"
                        @click="toggleIncludeHolding"
                        class="px-3 py-1.5 rounded-xl text-xs font-extrabold border transition inline-flex items-center gap-1.5 cursor-pointer active:scale-95"
                        :class="includeHolding
                            ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-500/40'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700'"
                        title="Tampilkan atau sembunyikan koneksi jaringan VIRUZS (Pusat) di halaman ini"
                    >
                        <span>{{ includeHolding ? '⭐ Pusat + Mitra' : '🏢 Hanya Mitra' }}</span>
                    </button>

                    <!-- Alarm Toggle -->
                    <button
                        type="button"
                        @click="toggleAlarmSound"
                        class="px-3 py-1.5 rounded-xl text-xs font-extrabold border transition inline-flex items-center gap-1.5 cursor-pointer active:scale-95"
                        :class="isAlarmSoundEnabled
                            ? (isSirenRinging
                                ? 'bg-rose-600 text-white border-rose-600 animate-pulse shadow-sm'
                                : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-500/30')
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
                        :title="isAlarmSoundEnabled ? 'Klik untuk membisukan alarm suara' : 'Klik untuk menyalakan alarm suara'"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                        </svg>
                        <span>{{ isAlarmSoundEnabled ? (isSirenRinging ? 'SIRINE BUNYI' : 'Alarm: Nyala') : 'Alarm: Bisu' }}</span>
                    </button>

                    <!-- Voice Announcement Toggle -->
                    <button
                        type="button"
                        @click="toggleVoiceAnnounce"
                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold border transition inline-flex items-center gap-1 cursor-pointer active:scale-95"
                        :class="isVoiceEnabled
                            ? 'bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border-violet-200 dark:border-violet-500/30'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
                        title="Umumkan nama Mitra yang down secara lisan (Bahasa Indonesia)"
                    >
                        <span>{{ isVoiceEnabled ? '🗣 Suara Mitra: ON' : '🗣 Suara: OFF' }}</span>
                    </button>

                    <!-- Desktop Popup Toggle -->
                    <button
                        type="button"
                        @click="toggleDesktopNotif"
                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold border transition cursor-pointer active:scale-95"
                        :class="isDesktopNotifEnabled
                            ? 'bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-500/30'
                            : 'bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 border-slate-200 dark:border-slate-700'"
                        title="Notifikasi popup desktop browser saat Mitra terdeteksi down"
                    >
                        {{ isDesktopNotifEnabled ? '🔔 Popup: ON' : '🔔 Popup' }}
                    </button>

                    <!-- Test Alarm Button -->
                    <button
                        type="button"
                        @click="testMitraAlarm"
                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition cursor-pointer active:scale-95"
                        title="Uji sirine alarm & pengumuman nama Mitra down"
                    >
                        🔊 Tes
                    </button>

                    <!-- WA & Telegram Auto Alert Settings Button -->
                    <button
                        type="button"
                        @click="showAlertSettingsModal = true"
                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-extrabold border transition inline-flex items-center gap-1.5 cursor-pointer active:scale-95"
                        :class="alertSummary.enabled && (alertSummary.wa_enabled || alertSummary.tg_enabled || alertSummary.mitra_alerts_enabled)
                            ? 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-300 dark:border-emerald-500/40 shadow-2xs'
                            : 'bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700'"
                        title="Atur notifikasi otomatis WhatsApp & Telegram (Internal NOC & Grup WA Masing-Masing Mitra)"
                    >
                        <span
                            class="w-2 h-2 rounded-full"
                            :class="alertSummary.enabled && (alertSummary.wa_enabled || alertSummary.tg_enabled || alertSummary.mitra_alerts_enabled)
                                ? 'bg-emerald-500 animate-pulse'
                                : 'bg-slate-400'"
                        ></span>
                        <span>{{ alertSummary.enabled && (alertSummary.wa_enabled || alertSummary.tg_enabled || alertSummary.mitra_alerts_enabled) ? 'WA/TG: ON' : 'Notif WA/TG' }}</span>
                    </button>

                    <div class="flex items-center bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl border border-slate-200/70 dark:border-slate-700/80 text-[11px] font-bold">
                        <span class="px-2 text-slate-500 dark:text-slate-400">Poll:</span>
                        <button
                            v-for="opt in pollOptions"
                            :key="opt.value"
                            type="button"
                            @click="setPollInterval(opt.value)"
                            :class="[
                                'px-2.5 py-1 rounded-lg transition cursor-pointer',
                                pollInterval === opt.value
                                    ? 'bg-white dark:bg-slate-700 text-emerald-600 dark:text-emerald-300 shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'
                            ]"
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <div v-if="pollInterval > 0" class="px-2.5 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30 text-[11px] font-mono font-extrabold tabular-nums">
                        {{ countdown }}s
                    </div>

                    <button
                        type="button"
                        @click="fetchSnapshot(true)"
                        :disabled="isRefreshing"
                        class="px-3.5 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-60 text-white text-xs font-extrabold shadow-xs transition inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <svg :class="['w-3.5 h-3.5', isRefreshing ? 'animate-spin' : '']" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        <span>{{ isRefreshing ? 'Memindai...' : 'Probe Sekarang' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 2A. RADAR ALARM MITRA DOWN (KRITIS - SELALU JELAS SIAPA YANG DOWN) ═══ -->
        <div
            v-if="downMitraList.length > 0"
            class="bg-rose-50 dark:bg-rose-950/50 border-2 border-rose-400 dark:border-rose-500/70 rounded-2xl p-4 mb-5 shadow-md"
        >
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 mb-3">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="px-3 py-1 rounded-lg bg-rose-600 text-white text-[11px] font-black tracking-wider uppercase animate-pulse inline-flex items-center gap-1.5">
                        <span class="w-2 h-2 rounded-full bg-white animate-ping"></span>
                        ALARM MITRA DOWN
                    </span>
                    <h3 class="text-sm sm:text-base font-black text-rose-900 dark:text-rose-100">
                        {{ downMitraList.length }} Mitra Sedang Offline / Router Terputus:
                    </h3>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            v-for="dm in downMitraList"
                            :key="`pill-down-${dm.id}`"
                            type="button"
                            @click="openMitraModalById(dm.id)"
                            class="px-2.5 py-0.5 rounded-full bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold shadow-xs cursor-pointer"
                        >
                            ● {{ dm.name }}
                        </button>
                    </div>
                </div>

                <div class="flex items-center gap-2 flex-wrap shrink-0">
                    <button
                        v-if="!isOutageAcknowledged && isAlarmSoundEnabled"
                        type="button"
                        @click="acknowledgeOutageAlarm"
                        class="px-3 py-1.5 rounded-xl bg-rose-700 hover:bg-rose-800 text-white text-xs font-extrabold transition cursor-pointer shadow-xs"
                    >
                        🔇 Matikan Sirine Insiden Ini
                    </button>
                    <button
                        v-else-if="isAlarmSoundEnabled"
                        type="button"
                        @click="replayDownAlert"
                        class="px-3 py-1.5 rounded-xl bg-rose-100 hover:bg-rose-200 dark:bg-rose-900/50 text-rose-800 dark:text-rose-200 text-xs font-extrabold transition cursor-pointer"
                    >
                        🔊 Bunyikan Ulang Alarm
                    </button>

                    <button
                        type="button"
                        @click="copyDownMitraReport"
                        class="px-3 py-1.5 rounded-xl bg-white dark:bg-slate-900 hover:bg-slate-100 text-slate-800 dark:text-slate-100 border border-rose-300 dark:border-rose-500/40 text-xs font-extrabold transition cursor-pointer"
                    >
                        {{ reportCopied ? '✓ Laporan Disalin' : '📋 Salin Laporan Down' }}
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-3">
                <div
                    v-for="dm in downMitraList"
                    :key="`down-card-${dm.id}`"
                    class="bg-white dark:bg-slate-900 rounded-xl p-3.5 border border-rose-300 dark:border-rose-500/50 shadow-xs flex flex-col justify-between gap-2.5"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="w-2.5 h-2.5 rounded-full bg-rose-600 animate-ping shrink-0"></span>
                                <h4 class="text-sm font-black text-rose-700 dark:text-rose-300 truncate">{{ dm.name }}</h4>
                                <span class="px-1.5 py-0.5 rounded bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 text-[9.5px] font-extrabold shrink-0">
                                    {{ dm.mitra_type_label }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-1">
                                Router Offline:
                                <strong class="font-mono text-rose-700 dark:text-rose-300">
                                    {{ offlineRouterSummary(dm) }}
                                </strong>
                            </p>
                            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">
                                NAS Online: {{ dm.nas_online }}/{{ dm.nas_total }} · Pelanggan: {{ dm.customers_total }}
                                <span v-if="downSinceMap[dm.id]"> · Terdeteksi down {{ downSinceMap[dm.id] }}</span>
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 pt-1 border-t border-rose-100 dark:border-rose-500/20">
                        <button
                            type="button"
                            @click="openMitraModalById(dm.id)"
                            class="flex-1 py-1.5 px-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-extrabold cursor-pointer"
                        >
                            Inspeksi Router
                        </button>
                        <button
                            type="button"
                            @click="selectedMrtgTarget = `mitra:${dm.id}`"
                            class="py-1.5 px-2.5 rounded-lg bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 text-slate-700 dark:text-slate-200 text-[11px] font-bold cursor-pointer"
                        >
                            Fokus MRTG
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ 2B. SMART WARNING / DEGRADATION STRIP (NON-CRITICAL) ═══ -->
        <div
            v-if="warningIncidents.length > 0 && !isAlertBannerDismissed"
            class="bg-amber-50/90 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-500/40 rounded-2xl p-3.5 mb-5 shadow-xs"
        >
            <div class="flex items-center justify-between gap-3 mb-2">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md bg-amber-500 text-white text-[10px] font-black uppercase">
                        Peringatan Degradasi
                    </span>
                    <h3 class="text-xs font-extrabold text-amber-900 dark:text-amber-200">
                        {{ warningIncidents.length }} Mitra Perlu Perhatian (Monitoring Putus / CPU Tinggi / Parsial)
                    </h3>
                </div>
                <button
                    type="button"
                    @click="isAlertBannerDismissed = true"
                    class="text-amber-600 hover:text-amber-800 text-xs font-bold px-2 py-0.5 cursor-pointer"
                >
                    ✕
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2">
                <div
                    v-for="inc in warningIncidents.slice(0, 6)"
                    :key="`warn-${inc.company_id}`"
                    class="bg-white/90 dark:bg-slate-900/90 rounded-xl px-3 py-2 border border-amber-300/80 dark:border-amber-500/30 flex items-center justify-between gap-2.5"
                >
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-slate-900 dark:text-white truncate">{{ inc.title }}</p>
                        <p class="text-[10.5px] text-slate-600 dark:text-slate-400 truncate">{{ inc.detail }}</p>
                    </div>
                    <button
                        type="button"
                        @click="openMitraModalById(inc.company_id)"
                        class="px-2.5 py-1 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-[10.5px] font-bold shrink-0 cursor-pointer"
                    >
                        Cek
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 3. 5 GLOBAL KPI HERO CARDS ═══ -->
        <div class="ws-kpi-compact grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 mb-4">
            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-indigo-500 to-violet-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Mitra Terdaftar</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">{{ summary.total_mitra }}</span>
                    <span class="text-[10.5px] font-bold text-emerald-600 dark:text-emerald-400">{{ summary.healthy_count }} Sehat</span>
                </div>
                <div class="flex items-center gap-2 mt-2 text-[10.5px] font-bold">
                    <span class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300">{{ summary.warning_count }} Peringatan</span>
                    <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300">{{ summary.critical_count }} Kritis</span>
                </div>
            </div>

            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Router NAS Mitra</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">
                        {{ summary.online_nas }}<span class="text-sm text-slate-400 font-bold">/{{ summary.total_nas }}</span>
                    </span>
                    <span class="text-[10.5px] font-extrabold text-emerald-600 dark:text-emerald-400">Monitoring Online (API / SNMP)</span>
                </div>
                <div class="flex items-center gap-2 mt-2 text-[10.5px] font-bold">
                    <span class="px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300">{{ summary.radius_only_nas }} RADIUS</span>
                    <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300">{{ summary.offline_nas }} Offline</span>
                </div>
            </div>

            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-sky-500 to-cyan-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Sesi Aktif Mitra</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">{{ formatNum(summary.total_sessions_online) }}</span>
                    <span class="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">{{ formatNum(summary.total_customers) }} Plg</span>
                </div>
                <div class="flex items-center gap-2 mt-2 text-[10.5px] font-bold">
                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300">{{ summary.session_breakdown_available === false ? '—' : formatNum(summary.total_ppp_online) }} PPPoE</span>
                    <span class="px-1.5 py-0.5 rounded bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300">{{ summary.session_breakdown_available === false ? '—' : formatNum(summary.total_hotspot_online) }} Hotspot</span>
                    <span v-if="summary.session_breakdown_available === false" class="text-slate-500">Total termasuk sesi accounting RADIUS; jenis sesi belum terklasifikasi.</span>
                </div>
            </div>

            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-400 to-sky-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Throughput Agregat</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">
                        {{ metric(summary.total_mbps) }} <span class="text-xs font-bold text-slate-400">Mbps</span>
                    </span>
                </div>
                <div class="flex items-center justify-between gap-2 mt-2 text-[10.5px] font-mono font-bold">
                    <span class="text-emerald-600 dark:text-emerald-400">↓ {{ metric(summary.rx_mbps) }}M</span>
                    <span class="text-sky-600 dark:text-sky-400">↑ {{ metric(summary.tx_mbps) }}M</span>
                    <span class="text-violet-600 dark:text-violet-400">Peak {{ metric(summary.peak_mbps_today) }}M</span>
                </div>
            </div>

            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-amber-500 to-orange-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Volume Transfer Hari Ini</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">
                        {{ metric(summary.total_gb_today) }} <span class="text-xs font-bold text-slate-400">GB</span>
                    </span>
                </div>
                <div class="flex items-center justify-between gap-2 mt-2 text-[10.5px] font-mono font-bold text-slate-500 dark:text-slate-400">
                    <span>↓ {{ metric(summary.download_gb_today) }} GB</span>
                    <span>↑ {{ metric(summary.upload_gb_today) }} GB</span>
                </div>
            </div>
        </div>

        <!-- ═══ 4. NEXT-GEN MRTG WORKBENCH + COMPARATIVE MITRA BAR RANKING ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
            <!-- Left 8 cols: Full Next-Gen MRTG Canvas + Legend Table -->
            <div class="lg:col-span-8 bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col justify-between">
                <div>
                    <!-- MRTG Top Toolbar -->
                    <div class="flex flex-col gap-3 mb-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                                    </svg>
                                </div>
                                <div class="min-w-0">
                                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight truncate">
                                        MRTG Trafik — {{ activeTargetTitle }}
                                    </h3>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">
                                        Inbound Hijau Terisi (Rx) · Outbound Biru (Tx) · Garis Putus Puncak &amp; 95th Percentile
                                    </p>
                                </div>
                            </div>

                            <!-- Target Selector: All -> Company -> Router NAS -->
                            <select
                                v-model="selectedMrtgTarget"
                                class="text-xs font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500 max-w-full sm:max-w-xs"
                            >
                                <option value="all">🌐 {{ includeHolding ? 'Gabungan Pusat & Mitra' : 'Gabungan Semua Mitra' }} ({{ mitraList.length }})</option>
                                <optgroup v-for="m in mitraList" :key="`optg-${m.id}`" :label="`${m.is_holding ? '⭐ ' : ''}${m.name} (${metric(m.total_mbps)} Mbps)`">
                                    <option :value="`mitra:${m.id}`">
                                        {{ m.is_holding ? '⭐' : '🏢' }} {{ m.name }} — Total ({{ metric(m.total_mbps) }}M)
                                    </option>
                                    <option v-for="r in (m.routers || [])" :key="`optr-${r.nas_id}`" :value="`nas:${r.nas_id}`">
                                        &nbsp;&nbsp;↳ 📡 {{ r.name }} [{{ r.vpn_ip || r.ip || '-' }}] ({{ metric(r.total_mbps) }}M)
                                    </option>
                                </optgroup>
                            </select>
                        </div>

                        <!-- MRTG Timeframe Tabs + Graph Mode + Port Capacity Controls -->
                        <div class="flex items-center justify-between flex-wrap gap-2 bg-slate-50 dark:bg-slate-800/60 p-2 rounded-xl border border-slate-200/70 dark:border-slate-800">
                            <!-- Timeframes -->
                            <div class="flex items-center gap-1 flex-wrap">
                                <button
                                    v-for="tf in timeframeOptions"
                                    :key="tf.key"
                                    type="button"
                                    @click="activeTimeframe = tf.key"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-extrabold transition cursor-pointer"
                                    :class="activeTimeframe === tf.key
                                        ? 'bg-emerald-600 text-white shadow-xs'
                                        : 'text-slate-600 dark:text-slate-300 hover:bg-white dark:hover:bg-slate-700'"
                                >
                                    {{ tf.label }}
                                </button>
                            </div>

                            <!-- Port Capacity SLA & CSV -->
                            <div class="flex items-center gap-1.5 flex-wrap text-[11px] font-bold">
                                <select
                                    v-model.number="linkCapacityMbps"
                                    class="text-[11px] font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2 py-1.5 text-slate-700 dark:text-slate-200"
                                    title="Referensi kapasitas port link untuk hitung % utilisasi"
                                >
                                    <option :value="0">Skala: Auto</option>
                                    <option :value="100">Port 100M</option>
                                    <option :value="500">Port 500M</option>
                                    <option :value="1000">Port 1G</option>
                                    <option :value="2500">Port 2.5G</option>
                                    <option :value="10000">Port 10G</option>
                                </select>

                                <button
                                    type="button"
                                    @click="exportMrtgCsv"
                                    :disabled="!activeSeries.length"
                                    class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 disabled:opacity-40 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 cursor-pointer"
                                    title="Unduh data grafik MRTG sebagai CSV"
                                >
                                    ⬇ CSV
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Enterprise Interface Throughput Chart -->
                    <InterfaceTrafficChart
                        :title="`Interface · ${activeTargetTitle}`"
                        :series="activeSeries"
                        :mrtg="activeTargetObject.mrtg || null"
                        v-model:timeframe="activeTimeframe"
                        :current-rx-mbps="mrtgStats.rx?.cur ?? null"
                        :current-tx-mbps="mrtgStats.tx?.cur ?? null"
                        :data-available="Boolean(activeSeries.length)"
                        :capacity-mbps="linkCapacityMbps"
                        :height-px="225"
                        :refreshing="isRefreshing"
                        @refresh="fetchSnapshot(true)"
                    />

                    <!-- Authentic MRTG Statistical Legend Table -->
                    <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200/80 dark:border-slate-800">
                        <table class="w-full text-xs">
                            <thead class="bg-slate-50 dark:bg-slate-800/70 text-[10.5px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <tr>
                                    <th class="text-left px-3 py-2 font-extrabold">Arah Trafik ({{ activeTimeframeLabel }})</th>
                                    <th class="text-right px-3 py-2 font-extrabold">Current</th>
                                    <th class="text-right px-3 py-2 font-extrabold">Average</th>
                                    <th class="text-right px-3 py-2 font-extrabold">Max (Peak)</th>
                                    <th class="text-right px-3 py-2 font-extrabold">Min</th>
                                    <th class="text-right px-3 py-2 font-extrabold">95th %ile</th>
                                    <th class="text-right px-3 py-2 font-extrabold">Utilisasi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 font-mono">
                                <tr class="bg-orange-50/45 dark:bg-orange-950/15">
                                    <td class="px-3 py-2 font-sans font-extrabold text-orange-700 dark:text-orange-300 flex items-center gap-2">
                                        <span class="w-3 h-3 rounded-[3px] bg-orange-400 inline-block shrink-0"></span>
                                        <span>Ingress (Download / Rx)</span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-black text-slate-900 dark:text-white">{{ formatMbps(mrtgStats.rx?.cur) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-700 dark:text-slate-300">{{ formatMbps(mrtgStats.rx?.avg) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-orange-700 dark:text-orange-300">
                                        {{ formatMbps(mrtgStats.rx?.max) }}
                                        <span v-if="mrtgStats.rx?.peak_time" class="block text-[9.5px] font-normal text-slate-400">@ {{ mrtgStats.rx.peak_time }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right text-slate-500 dark:text-slate-400">{{ formatMbps(mrtgStats.rx?.min) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400">{{ formatMbps(mrtgStats.rx?.p95) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600 dark:text-slate-300">{{ utilizationPct(mrtgStats.rx?.cur) }}</td>
                                </tr>
                                <tr class="bg-purple-50/45 dark:bg-purple-950/15">
                                    <td class="px-3 py-2 font-sans font-extrabold text-purple-700 dark:text-purple-300 flex items-center gap-2">
                                        <span class="w-3 h-3 rounded-[3px] bg-purple-500 inline-block shrink-0"></span>
                                        <span>Egress (Upload / Tx)</span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-black text-slate-900 dark:text-white">{{ formatMbps(mrtgStats.tx?.cur) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-700 dark:text-slate-300">{{ formatMbps(mrtgStats.tx?.avg) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-purple-700 dark:text-purple-300">
                                        {{ formatMbps(mrtgStats.tx?.max) }}
                                        <span v-if="mrtgStats.tx?.peak_time" class="block text-[9.5px] font-normal text-slate-400">@ {{ mrtgStats.tx.peak_time }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-right text-slate-500 dark:text-slate-400">{{ formatMbps(mrtgStats.tx?.min) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400">{{ formatMbps(mrtgStats.tx?.p95) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600 dark:text-slate-300">{{ utilizationPct(mrtgStats.tx?.cur) }}</td>
                                </tr>
                                <tr>
                                    <td class="px-3 py-2 font-sans font-extrabold text-violet-700 dark:text-violet-300 flex items-center gap-2">
                                        <span class="w-3 h-3 rounded-full bg-violet-500/20 border-2 border-violet-500 inline-block shrink-0"></span>
                                        <span>Total Agregat (Rx + Tx)</span>
                                    </td>
                                    <td class="px-3 py-2 text-right font-black text-slate-900 dark:text-white">{{ formatMbps(mrtgStats.total?.cur) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-700 dark:text-slate-300">{{ formatMbps(mrtgStats.total?.avg) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-violet-700 dark:text-violet-300">{{ formatMbps(mrtgStats.total?.max) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-500 dark:text-slate-400">{{ formatMbps(mrtgStats.total?.min) }}</td>
                                    <td class="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400">{{ formatMbps(mrtgStats.total?.p95) }}</td>
                                    <td class="px-3 py-2 text-right text-slate-600 dark:text-slate-300">{{ utilizationPct(mrtgStats.total?.cur) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Right 4 cols: Comparative Live Bandwidth Share by Mitra -->
            <div class="lg:col-span-4 bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col">
                <div class="flex items-center justify-between mb-3.5">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">Beban Bandwidth per Mitra</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Klik Mitra untuk melihat MRTG khusus</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-[10.5px] font-mono font-bold text-slate-600 dark:text-slate-300">
                        Top {{ rankedMitra.length }}
                    </span>
                </div>

                <div v-if="rankedMitra.length" class="space-y-2.5 flex-1 overflow-y-auto max-h-[27rem] pr-1">
                    <button
                        v-for="m in rankedMitra"
                        :key="`rank-${m.id}`"
                        type="button"
                        @click="selectedMrtgTarget = `mitra:${m.id}`"
                        class="w-full text-left p-2.5 rounded-xl border transition cursor-pointer"
                        :class="selectedMrtgTarget === `mitra:${m.id}`
                            ? 'bg-emerald-50/90 dark:bg-emerald-500/15 border-emerald-300 dark:border-emerald-500/40'
                            : 'bg-slate-50/70 dark:bg-slate-800/40 border-slate-200/60 dark:border-slate-800 hover:border-emerald-200 dark:hover:border-slate-700'"
                    >
                        <div class="flex items-center justify-between gap-2 text-xs mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                <span :class="['w-2 h-2 rounded-full shrink-0', healthDotClass(m.health?.status)]"></span>
                                <span class="font-extrabold text-slate-800 dark:text-slate-100 truncate">{{ m.name }}</span>
                                <span v-if="m.is_holding" class="px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-500/20 text-amber-800 dark:text-amber-300 text-[9px] font-black uppercase shrink-0">PUSAT</span>
                            </div>
                            <span class="font-mono font-black text-slate-900 dark:text-white shrink-0">
                                {{ metric(m.total_mbps) }} <span class="text-[10px] font-normal text-slate-400">Mbps</span>
                            </span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-slate-200/80 dark:bg-slate-800 overflow-hidden flex">
                            <div
                                class="h-full bg-gradient-to-r from-emerald-500 to-teal-400 transition-all duration-300"
                                :style="{ width: `${barPercent(m.rx_mbps)}%` }"
                            ></div>
                            <div
                                class="h-full bg-sky-400 transition-all duration-300"
                                :style="{ width: `${barPercent(m.tx_mbps)}%` }"
                            ></div>
                        </div>
                        <div class="flex items-center justify-between text-[10px] font-mono text-slate-500 dark:text-slate-400 mt-1">
                            <span>{{ m.sessions_online }} sesi · NAS {{ m.nas_online }}/{{ m.nas_total }}</span>
                            <span>↓{{ metric(m.rx_mbps) }}M / ↑{{ metric(m.tx_mbps) }}M</span>
                        </div>
                    </button>
                </div>
                <div v-else class="flex-1 flex items-center justify-center text-xs text-slate-400 py-8">
                    Belum ada perusahaan Mitra terdaftar.
                </div>
            </div>
        </div>

        <!-- ═══ 5. FILTER, HEALTH TABS & SEARCH BAR (COLLAPSIBLE) ═══ -->
        <CollapsibleFilterPanel
            title="Filter Status & Urutkan"
            :active-count="mitraDrawerFiltersCount"
            :default-open="false"
            :dense="true"
            container-class="mb-4"
            @reset="resetMitraFilters"
        >
            <template #toolbar>
                <div class="relative flex-1 min-w-[200px] max-w-md">
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Cari nama mitra, kode, router, IP..."
                        class="w-full text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-8 pr-3 py-1.5 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                    />
                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
            </template>

            <template #filters>
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <button
                            v-for="tab in statusTabs"
                            :key="tab.key"
                            type="button"
                            @click="statusFilter = tab.key"
                            class="px-2.5 py-1.5 rounded-xl text-xs font-extrabold transition inline-flex items-center gap-1.5 cursor-pointer border"
                            :class="statusFilter === tab.key
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                : 'bg-slate-50 dark:bg-slate-800/70 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800'"
                        >
                            <span>{{ tab.label }}</span>
                            <span
                                class="px-1.5 py-0.2 rounded-full text-[10px] font-mono"
                                :class="statusFilter === tab.key ? 'bg-white/20 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200'"
                            >
                                {{ tab.count }}
                            </span>
                        </button>
                    </div>

                    <select
                        v-model="sortBy"
                        class="text-xs font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5 text-slate-700 dark:text-slate-200 cursor-pointer shrink-0"
                    >
                        <option value="traffic">Urut: Trafik Tertinggi</option>
                        <option value="severity">Urut: Gangguan Terdahulu</option>
                        <option value="sessions">Urut: Sesi Online Terbanyak</option>
                        <option value="name">Urut: Nama Mitra (A–Z)</option>
                    </select>
                </div>
            </template>
        </CollapsibleFilterPanel>

        <!-- ═══ 6. PER-MITRA MINI-MRTG MATRIX CARDS ═══ -->
        <div v-if="filteredMitra.length" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <div
                v-for="m in filteredMitra"
                :key="m.id"
                class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs hover:shadow-md transition-all duration-200 flex flex-col justify-between"
            >
                <div :class="['h-1.5 w-full', healthStripClass(m.health?.status)]"></div>

                <div class="p-5 flex-1">
                    <!-- Header -->
                    <div class="flex items-start justify-between gap-3 mb-3.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span :class="['w-2.5 h-2.5 rounded-full shrink-0', healthDotClass(m.health?.status)]"></span>
                                <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">{{ m.name }}</h3>
                                <span
                                    class="px-2 py-0.5 rounded-md text-[10px] font-extrabold border"
                                    :class="m.is_holding
                                        ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-200/80 dark:border-amber-500/40'
                                        : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200/60 dark:border-indigo-500/30'"
                                >
                                    {{ m.is_holding ? '⭐ ' : '' }}{{ m.mitra_type_label }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 font-mono truncate">
                                Kode: {{ m.code || `CID-${m.id}` }} · {{ m.brand_name }}
                            </p>
                        </div>

                        <div class="text-right shrink-0">
                            <span :class="['inline-flex items-center px-2.5 py-1 rounded-xl text-[10.5px] font-extrabold border', healthBadgeClass(m.health?.status)]">
                                {{ m.health?.label }}
                            </span>
                            <p v-if="m.health?.score !== null" class="text-[10px] font-mono font-bold text-slate-400 mt-1">
                                Skor: <strong class="text-slate-700 dark:text-slate-200">{{ m.health.score }}%</strong>
                            </p>
                        </div>
                    </div>

                    <!-- Mini MRTG Filled-Green + Blue Sparkline Box -->
                    <div class="bg-slate-950 rounded-xl p-3 border border-slate-800 mb-3.5">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">MRTG Live ({{ activeTimeframe }})</p>
                                <p class="text-lg font-black font-mono text-white tabular-nums mt-0.5">
                                    {{ metric(m.total_mbps) }} <span class="text-[10px] font-sans font-bold text-slate-400">Mbps</span>
                                </p>
                                <div class="flex items-center gap-2 text-[10px] font-mono mt-0.5">
                                    <span class="text-emerald-400">↓ {{ metric(m.rx_mbps) }}M</span>
                                    <span class="text-sky-400">↑ {{ metric(m.tx_mbps) }}M</span>
                                </div>
                            </div>

                            <div class="w-40 h-14 shrink-0">
                                <svg v-if="cardSeries(m).length" class="w-full h-full overflow-visible" viewBox="0 0 150 48" preserveAspectRatio="none">
                                    <polygon :points="miniAreaPoints(cardSeries(m), 'rx')" fill="rgba(16,185,129,0.28)" />
                                    <polyline
                                        :points="miniSparkPoints(cardSeries(m), 'rx')"
                                        fill="none"
                                        stroke="#34d399"
                                        stroke-width="2"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    />
                                    <polyline
                                        :points="miniSparkPoints(cardSeries(m), 'tx')"
                                        fill="none"
                                        stroke="#38bdf8"
                                        stroke-width="1.6"
                                        stroke-linecap="round"
                                        stroke-linejoin="round"
                                    />
                                    <circle
                                        :cx="miniLastPoint(cardSeries(m), 'rx').x"
                                        :cy="miniLastPoint(cardSeries(m), 'rx').y"
                                        r="2.6"
                                        fill="#34d399"
                                    />
                                </svg>
                                <div v-else class="w-full h-full flex items-center justify-end text-[10px] font-mono text-slate-500">
                                    No MRTG sample
                                </div>
                            </div>
                        </div>

                        <!-- Mini MRTG Avg / Max / 95th %ile Footer inside Dark Box -->
                        <div class="grid grid-cols-3 gap-1 pt-2 mt-2 border-t border-slate-800/80 text-[9.5px] font-mono text-slate-400">
                            <span>Avg: <strong class="text-slate-200">{{ metric(cardStats(m).total?.avg) }}M</strong></span>
                            <span class="text-center">Max: <strong class="text-emerald-300">{{ metric(cardStats(m).total?.max) }}M</strong></span>
                            <span class="text-right">P95: <strong class="text-amber-300">{{ metric(cardStats(m).rx?.p95) }}M</strong></span>
                        </div>
                    </div>

                    <!-- 4 Quick Telemetry Boxes -->
                    <div class="grid grid-cols-4 gap-1.5 mb-3.5 text-center">
                        <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                            <p class="text-[9.5px] font-bold text-slate-400 uppercase">NAS</p>
                            <p class="text-xs font-black font-mono text-slate-800 dark:text-slate-100 mt-0.5">{{ m.nas_online }}/{{ m.nas_total }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-indigo-50/70 dark:bg-indigo-500/10 border border-indigo-200/60 dark:border-indigo-500/20">
                            <p class="text-[9.5px] font-bold text-indigo-600 dark:text-indigo-300 uppercase">PPPoE</p>
                            <p class="text-xs font-black font-mono text-indigo-800 dark:text-indigo-200 mt-0.5">{{ m.session_breakdown_available === false ? '—' : m.ppp_online }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-violet-50/70 dark:bg-violet-500/10 border border-violet-200/60 dark:border-violet-500/20">
                            <p class="text-[9.5px] font-bold text-violet-600 dark:text-violet-300 uppercase">Hotspot</p>
                            <p class="text-xs font-black font-mono text-violet-800 dark:text-violet-200 mt-0.5">{{ m.session_breakdown_available === false ? '—' : m.hotspot_online }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                            <p class="text-[9.5px] font-bold text-slate-400 uppercase">CPU Max</p>
                            <p class="text-xs font-black font-mono mt-0.5" :class="(m.max_cpu_load || 0) >= 85 ? 'text-rose-600' : 'text-slate-800 dark:text-slate-100'">
                                {{ m.max_cpu_load !== null ? `${m.max_cpu_load}%` : '—' }}
                            </p>
                        </div>
                    </div>

                    <!-- Per-Company Downtime Counter Strip (1H / 3H / 7H / 30H - Klik untuk filter riwayat) -->
                    <button
                        type="button"
                        @click="focusDowntimeCompany(m.id)"
                        class="w-full grid grid-cols-4 gap-1 mb-3 px-2 py-1.5 rounded-xl bg-slate-50/90 dark:bg-slate-800/40 hover:bg-slate-100 dark:hover:bg-slate-800 border border-slate-200/70 dark:border-slate-800 text-center transition cursor-pointer"
                        title="Klik untuk melihat riwayat & bulan downtime perusahaan ini"
                    >
                        <div v-for="dw in downtimeWindowDefs" :key="`${m.id}-dw-${dw.key}`">
                            <p class="text-[9px] font-bold text-slate-400 uppercase">Down {{ dw.short }}</p>
                            <p
                                class="text-[11px] font-black font-mono tabular-nums"
                                :class="((m.downtime?.windows?.[dw.key]?.count || 0) > 0) ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                            >
                                {{ m.downtime?.windows?.[dw.key]?.count || 0 }}x
                            </p>
                        </div>
                    </button>

                    <!-- Router Quick Status List -->
                    <div class="space-y-1.5 mb-3">
                        <div
                            v-for="r in (m.routers || []).slice(0, 3)"
                            :key="r.nas_id"
                            class="px-2.5 py-1.5 rounded-xl bg-slate-50/90 dark:bg-slate-800/50 border border-slate-200/60 dark:border-slate-800 flex items-center justify-between text-[11px] gap-2"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <span :class="['w-2 h-2 rounded-full shrink-0', routerDotClass(r.status)]"></span>
                                <span class="font-bold text-slate-800 dark:text-slate-200 truncate">{{ r.name }}</span>
                                <span class="text-[10px] font-mono text-slate-400 truncate hidden sm:inline">{{ r.vpn_ip || r.ip || '-' }}</span>
                            </div>
                            <button
                                type="button"
                                @click="focusNasGraph(r.nas_id)"
                                class="font-mono font-bold text-emerald-600 dark:text-emerald-400 hover:underline shrink-0 cursor-pointer"
                                title="Fokuskan grafik MRTG ke router ini"
                            >
                                {{ r.total_mbps !== null ? `${r.total_mbps}M` : r.status_label }}
                            </button>
                        </div>
                        <p v-if="!(m.routers || []).length" class="text-[11px] text-center text-slate-400 py-1.5 bg-slate-50 dark:bg-slate-800/40 rounded-xl">
                            Belum ada NAS router terdaftar
                        </p>
                    </div>

                    <div
                        v-if="(m.health?.alerts || []).length"
                        class="px-3 py-2 rounded-xl text-[11px] font-medium border"
                        :class="m.health?.status === 'critical'
                            ? 'bg-rose-50 dark:bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-200/70 dark:border-rose-500/30'
                            : 'bg-amber-50 dark:bg-amber-500/10 text-amber-800 dark:text-amber-300 border-amber-200/70 dark:border-amber-500/30'"
                    >
                        ⚠ {{ m.health.alerts[0] }}
                    </div>
                </div>

                <!-- Card Footer Actions -->
                <div class="px-5 py-3 bg-slate-50/80 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        @click="selectedMitraDetailId = m.id"
                        class="flex-1 py-2 px-3 rounded-xl bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 text-xs font-extrabold transition cursor-pointer"
                    >
                        MRTG &amp; Port ({{ m.nas_total }})
                    </button>
                    <button
                        type="button"
                        @click="switchToMitraWorkspace(m.id)"
                        class="py-2 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold transition cursor-pointer shrink-0"
                    >
                        Workspace →
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="bg-white dark:bg-slate-900 rounded-2xl p-10 border border-slate-200/80 dark:border-slate-800 text-center">
            <p class="text-sm font-extrabold text-slate-700 dark:text-slate-200">Tidak ada Mitra yang cocok dengan filter saat ini</p>
            <p class="text-xs text-slate-400 mt-1">Ubah filter status atau kata kunci pencarian untuk menampilkan data Mitra.</p>
        </div>

        <!-- ═══ 6B. PANEL RIWAYAT & REKAP DOWNTIME PERSISTEN (1H · 3H · 7H · 30H · PER BULAN) ═══ -->
        <div id="downtime-history-panel" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs mt-5 p-4">
            <CollapsibleFilterPanel
                title="Filter Riwayat Downtime"
                :active-count="downtimeDrawerFiltersCount"
                :default-open="false"
                :dense="true"
                container-class="mb-3.5 border-slate-100 dark:border-slate-800 shadow-none bg-slate-50/40 dark:bg-slate-800/30"
                @reset="resetDowntimeFilters"
            >
                <template #toolbar>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Riwayat &amp; Rekap Downtime Koneksi
                            </h3>
                            <span
                                v-if="(activeDowntimeReport.ongoing_count || 0) > 0"
                                class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white animate-pulse"
                            >
                                {{ activeDowntimeReport.ongoing_count }} Sedang Down
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Terekam otomatis setiap menit (1 Hari · 3 Hari · 7 Hari · 1 Bulan &amp; Bulanan)
                        </p>
                    </div>
                </template>

                <template #actions>
                    <button
                        type="button"
                        @click="fetchDowntimeReport"
                        :disabled="isLoadingDowntime"
                        class="px-3 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer disabled:opacity-50 whitespace-nowrap"
                    >
                        {{ isLoadingDowntime ? 'Memuat...' : '↻ Segarkan' }}
                    </button>
                </template>

                <template #filters>
                    <div class="flex items-center gap-2 flex-wrap">
                        <select
                            v-model="downtimeFilterCompanyId"
                            @change="fetchDowntimeReport"
                            class="text-xs font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5 text-slate-700 dark:text-slate-200 cursor-pointer"
                        >
                            <option value="all">Semua ({{ mitraList.length }})</option>
                            <option v-for="m in mitraList" :key="`dwopt-${m.id}`" :value="String(m.id)">
                                {{ m.is_holding ? '⭐ ' : '🏢 ' }}{{ m.name }}
                            </option>
                        </select>

                        <select
                            v-model="downtimeFilterWindow"
                            @change="fetchDowntimeReport"
                            class="text-xs font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5 text-slate-700 dark:text-slate-200 cursor-pointer"
                        >
                            <option value="all">Semua Rentang</option>
                            <option v-for="dw in downtimeWindowDefs" :key="`dwf-${dw.key}`" :value="dw.key">
                                {{ dw.label }}
                            </option>
                        </select>

                        <select
                            v-model="downtimeFilterMonth"
                            @change="fetchDowntimeReport"
                            class="text-xs font-bold bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-1.5 text-slate-700 dark:text-slate-200 cursor-pointer"
                        >
                            <option value="all">Semua Bulan</option>
                            <option
                                v-for="mb in (activeDowntimeReport.by_month || [])"
                                :key="`dwm-${mb.month_key}`"
                                :value="mb.month_key"
                            >
                                {{ mb.month_label }} ({{ mb.count }}x)
                            </option>
                        </select>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- 4 Window Cards (1 Hari, 3 Hari, 7 Hari, 30 Hari / 1 Bulan) -->
            <div class="ws-kpi-compact grid grid-cols-2 lg:grid-cols-4 gap-2.5 mb-3.5">
                <button
                    v-for="dw in downtimeWindowDefs"
                    :key="`dwcard-${dw.key}`"
                    type="button"
                    @click="downtimeFilterWindow = (downtimeFilterWindow === dw.key ? 'all' : dw.key); fetchDowntimeReport();"
                    class="text-left p-3.5 rounded-xl border transition cursor-pointer"
                    :class="downtimeFilterWindow === dw.key
                        ? 'bg-rose-50/90 dark:bg-rose-950/30 border-rose-400 dark:border-rose-500/50 shadow-xs'
                        : 'bg-slate-50/80 dark:bg-slate-800/40 border-slate-200/80 dark:border-slate-800 hover:border-slate-300'"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10.5px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ dw.label }}</span>
                        <span class="text-[10px] font-mono text-slate-400">{{ activeDowntimeReport.windows?.[dw.key]?.duration_label || '0 dtk' }}</span>
                    </div>
                    <div class="flex items-baseline justify-between mt-1.5">
                        <span
                            class="text-xl font-black font-mono tabular-nums"
                            :class="(activeDowntimeReport.windows?.[dw.key]?.count || 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                        >
                            {{ activeDowntimeReport.windows?.[dw.key]?.count || 0 }} <span class="text-xs font-sans font-bold">kali</span>
                        </span>
                        <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">
                            Off {{ activeDowntimeReport.windows?.[dw.key]?.offline_count || 0 }} · API {{ activeDowntimeReport.windows?.[dw.key]?.api_down_count || 0 }}
                        </span>
                    </div>
                </button>
            </div>

            <!-- Rekap Bulanan ("Bulan Apa") -->
            <div class="mb-4">
                <p class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400 mb-2">
                    Rekap Downtime Berdasarkan Bulan (Klik Bulan untuk Filter)
                </p>
                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        v-for="mb in (activeDowntimeReport.by_month || [])"
                        :key="`chip-${mb.month_key}`"
                        type="button"
                        @click="downtimeFilterMonth = (downtimeFilterMonth === mb.month_key ? 'all' : mb.month_key); fetchDowntimeReport();"
                        class="px-3 py-1.5 rounded-xl border text-xs font-bold transition inline-flex items-center gap-2 cursor-pointer"
                        :class="downtimeFilterMonth === mb.month_key
                            ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                            : 'bg-slate-50 dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-100'"
                    >
                        <span>📅 {{ mb.month_label }}</span>
                        <span
                            class="px-1.5 py-0.5 rounded-md text-[10px] font-mono"
                            :class="downtimeFilterMonth === mb.month_key ? 'bg-white/20 text-white' : (mb.count > 0 ? 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300')"
                        >
                            {{ mb.count }}x ({{ mb.duration_label }})
                        </span>
                    </button>
                </div>
            </div>

            <!-- Log Insiden Table -->
            <div class="overflow-x-auto rounded-xl border border-slate-200/80 dark:border-slate-800">
                <table class="w-full text-xs">
                    <thead class="bg-slate-50 dark:bg-slate-800/70 text-[10.5px] uppercase tracking-wider text-slate-500 dark:text-slate-400">
                        <tr>
                            <th class="text-left px-3 py-2.5 font-extrabold">Perusahaan</th>
                            <th class="text-left px-3 py-2.5 font-extrabold">Router NAS</th>
                            <th class="text-left px-3 py-2.5 font-extrabold">Jenis Gangguan</th>
                            <th class="text-left px-3 py-2.5 font-extrabold">Mulai Down</th>
                            <th class="text-left px-3 py-2.5 font-extrabold">Pulih (Recovery)</th>
                            <th class="text-right px-3 py-2.5 font-extrabold">Durasi</th>
                            <th class="text-left px-3 py-2.5 font-extrabold">Bulan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        <tr
                            v-for="ev in (activeDowntimeReport.recent_events || [])"
                            :key="`dwev-${ev.id}`"
                            class="hover:bg-slate-50/80 dark:hover:bg-slate-800/40"
                        >
                            <td class="px-3 py-2.5 font-extrabold text-slate-800 dark:text-slate-100">{{ ev.company_name }}</td>
                            <td class="px-3 py-2.5 font-mono text-slate-700 dark:text-slate-300">{{ ev.router_name }}</td>
                            <td class="px-3 py-2.5">
                                <span
                                    class="px-2 py-0.5 rounded-md text-[10px] font-extrabold"
                                    :class="ev.downtime_type === 'offline'
                                        ? 'bg-rose-100 text-rose-700 dark:bg-rose-500/20 dark:text-rose-300'
                                        : 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300'"
                                >
                                    {{ ev.downtime_label }}
                                </span>
                                <span v-if="ev.last_error" class="block text-[10px] text-slate-400 truncate max-w-xs mt-0.5">{{ ev.last_error }}</span>
                            </td>
                            <td class="px-3 py-2.5 font-mono text-[11px] text-slate-700 dark:text-slate-300 whitespace-nowrap">{{ ev.started_at_label }}</td>
                            <td class="px-3 py-2.5 font-mono text-[11px] whitespace-nowrap" :class="ev.is_resolved ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400 font-bold'">
                                {{ ev.ended_at_label }}
                            </td>
                            <td class="px-3 py-2.5 text-right font-mono font-bold text-slate-900 dark:text-white whitespace-nowrap">{{ ev.duration_label }}</td>
                            <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300 whitespace-nowrap">{{ ev.month_label }}</td>
                        </tr>
                        <tr v-if="!(activeDowntimeReport.recent_events || []).length">
                            <td colspan="7" class="px-4 py-8 text-center text-slate-400 text-xs">
                                Tidak ada catatan downtime pada filter ini — seluruh router dalam kondisi stabil.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ═══ 7. DRILL-DOWN MODAL: ROUTER TELEMETRY + MRTG ALL-INTERFACES PORT SCANNER ═══ -->
        <div
            v-if="selectedMitraDetail"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/65 backdrop-blur-xs p-4"
            @click.self="closeDetailModal"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-5xl w-full max-h-[90vh] overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl flex flex-col">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span :class="['w-3 h-3 rounded-full shrink-0', healthDotClass(selectedMitraDetail.health?.status)]"></span>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">
                                MRTG Router &amp; Scanner Port Interface — {{ selectedMitraDetail.name }}
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ selectedMitraDetail.mitra_type_label }} · Pelanggan: {{ selectedMitraDetail.customers_total }} ({{ selectedMitraDetail.customers_active }} Aktif, {{ selectedMitraDetail.customers_isolir }} Isolir) · Transfer Hari Ini: {{ metric(selectedMitraDetail.total_gb_today) }} GB
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeDetailModal"
                        class="w-8 h-8 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 font-bold cursor-pointer"
                    >
                        ✕
                    </button>
                </div>

                <div class="p-6 overflow-y-auto space-y-4">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span :class="['px-3 py-1 rounded-xl text-xs font-extrabold border', healthBadgeClass(selectedMitraDetail.health?.status)]">
                                {{ selectedMitraDetail.health?.label }}
                            </span>
                            <span class="px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 text-xs font-mono font-bold text-slate-700 dark:text-slate-200">
                                Live Total: {{ metric(selectedMitraDetail.total_mbps) }} Mbps · Peak {{ metric(selectedMitraDetail.peak_mbps_today) }} Mbps
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="probeSingleMitra(selectedMitraDetail.id)"
                                :disabled="isRefreshing"
                                class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-indigo-600 text-white text-xs font-bold cursor-pointer"
                            >
                                {{ isRefreshing ? 'Memindai...' : 'Probe Ulang Mitra' }}
                            </button>
                            <button
                                type="button"
                                @click="switchToMitraWorkspace(selectedMitraDetail.id)"
                                class="px-3 py-1.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold cursor-pointer"
                            >
                                Masuk Workspace Mitra →
                            </button>
                        </div>
                    </div>

                    <div v-if="(selectedMitraDetail.routers || []).length" class="space-y-4">
                        <div
                            v-for="r in selectedMitraDetail.routers"
                            :key="`modal-nas-${r.nas_id}`"
                            class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40"
                        >
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                                <div class="flex items-center gap-2.5">
                                    <span :class="['w-2.5 h-2.5 rounded-full shrink-0', routerDotClass(r.status)]"></span>
                                    <div>
                                        <h4 class="text-sm font-extrabold text-slate-900 dark:text-white">{{ r.name }}</h4>
                                        <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                                            NAS: {{ r.ip || '-' }} · VPN: {{ r.vpn_ip || '-' }} · {{ r.monitor_protocol === 'snmp' ? 'Monitoring: SNMPv3' : `API: ${r.api_port}` }}
                                            <span v-if="r.board"> · {{ r.board }} ({{ r.version || '-' }})</span>
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 flex-wrap">
                                    <button
                                        type="button"
                                        @click="focusNasGraph(r.nas_id); closeDetailModal();"
                                        class="px-2.5 py-1 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer"
                                    >
                                        Grafik MRTG Router Ini
                                    </button>
                                    <button
                                        v-if="canScanPorts"
                                        type="button"
                                        @click="scanNasInterfaces(r.nas_id)"
                                        :disabled="scanningNasId === r.nas_id"
                                        class="px-2.5 py-1 rounded-xl bg-indigo-600 hover:bg-indigo-700 disabled:opacity-60 text-white text-[11px] font-bold cursor-pointer"
                                    >
                                        {{ scanningNasId === r.nas_id ? 'Memuat Port...' : r.monitor_protocol === 'snmp' ? 'Lihat Port SNMP (Cache)' : 'Scan Semua Port MRTG' }}
                                    </button>
                                </div>
                            </div>

                            <div v-if="r.monitor_protocol === 'snmp'" class="mb-3 rounded-xl border border-sky-200 bg-sky-50 p-3 text-xs text-sky-900">
                                <p>SNMP: {{ r.snmp_status }} · API: tidak dipoll NOC · RADIUS: {{ r.rad_fresh }} sesi segar</p>
                                <p>RAM: {{ r.memory_total_bytes > 0 ? `${((r.memory_used_bytes / r.memory_total_bytes) * 100).toFixed(1)}%` : '—' }} · Uptime: {{ r.uptime_ticks !== null ? `${Math.floor(r.uptime_ticks / 360000)} jam` : '—' }}</p>
                                <p v-if="r.error" class="mt-1 text-amber-800">{{ r.error }}</p>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2 text-center">
                                <div class="p-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
                                    <p class="text-[10px] font-bold text-slate-400">Download (Rx)</p>
                                    <p class="text-xs font-black font-mono text-emerald-600 dark:text-emerald-400">{{ metric(r.rx_mbps) }} Mbps</p>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
                                    <p class="text-[10px] font-bold text-slate-400">Upload (Tx)</p>
                                    <p class="text-xs font-black font-mono text-sky-600 dark:text-sky-400">{{ metric(r.tx_mbps) }} Mbps</p>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
                                    <p class="text-[10px] font-bold text-slate-400">PPPoE / Hotspot</p>
                                    <p class="text-xs font-black font-mono text-slate-800 dark:text-slate-100">{{ r.ppp_online ?? '—' }} / {{ r.hotspot_online ?? '—' }}</p>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
                                    <p class="text-[10px] font-bold text-slate-400">RADIUS Segar</p>
                                    <p class="text-xs font-black font-mono text-slate-800 dark:text-slate-100">{{ r.rad_fresh }} sesi</p>
                                </div>
                                <div class="p-2 rounded-xl bg-white dark:bg-slate-900 border border-slate-200/70 dark:border-slate-800">
                                    <p class="text-[10px] font-bold text-slate-400">CPU Load</p>
                                    <p class="text-xs font-black font-mono text-slate-800 dark:text-slate-100">{{ r.cpu_load !== null ? `${r.cpu_load}%` : '—' }}</p>
                                </div>
                            </div>

                            <!-- Live MRTG All-Interfaces Table (when scanned) -->
                            <div v-if="nasInterfacesMap[r.nas_id]" class="mt-3 rounded-xl bg-slate-950 border border-slate-800 p-3 text-slate-200">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-[11px] font-extrabold text-emerald-400">
                                        MRTG Multi-Interface Port ({{ nasInterfacesMap[r.nas_id].interfaces?.length || 0 }} port terdeteksi @ {{ nasInterfacesMap[r.nas_id].probed_at }})
                                    </span>
                                    <button
                                        type="button"
                                        @click="scanNasInterfaces(r.nas_id)"
                                        class="text-[10.5px] font-bold text-sky-400 hover:underline cursor-pointer"
                                    >
                                        ↻ Refresh Port
                                    </button>
                                </div>

                                <p v-if="nasInterfacesMap[r.nas_id].error" class="text-xs text-rose-400">
                                    {{ nasInterfacesMap[r.nas_id].error }}
                                </p>

                                <div v-else class="overflow-x-auto max-h-64">
                                    <table class="w-full text-[11px] font-mono">
                                        <thead class="text-[10px] text-slate-400 uppercase border-b border-slate-800">
                                            <tr>
                                                <th class="text-left py-1.5 px-2">Interface</th>
                                                <th class="text-left py-1.5 px-2">Tipe</th>
                                                <th class="text-center py-1.5 px-2">Link</th>
                                                <th class="text-right py-1.5 px-2">Rx Live</th>
                                                <th class="text-right py-1.5 px-2">Tx Live</th>
                                                <th class="text-right py-1.5 px-2">Total</th>
                                                <th class="text-right py-1.5 px-2">Counter Rx/Tx</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-800/70">
                                            <tr v-for="iface in nasInterfacesMap[r.nas_id].interfaces" :key="iface.name" class="hover:bg-slate-900/70">
                                                <td class="py-1.5 px-2 font-bold text-white">
                                                    {{ iface.name }}
                                                    <span v-if="iface.comment" class="block text-[9.5px] font-sans text-slate-400">{{ iface.comment }}</span>
                                                </td>
                                                <td class="py-1.5 px-2 text-slate-400">{{ iface.type }}</td>
                                                <td class="py-1.5 px-2 text-center">
                                                    <span
                                                        class="px-1.5 py-0.5 rounded text-[9.5px] font-bold"
                                                        :class="iface.running ? 'bg-emerald-500/20 text-emerald-300' : 'bg-slate-800 text-slate-500'"
                                                    >
                                                        {{ iface.disabled ? 'DISABLED' : (iface.running ? 'UP' : 'DOWN') }}
                                                    </span>
                                                </td>
                                                <td class="py-1.5 px-2 text-right text-emerald-400">{{ iface.rx_mbps !== null ? `${iface.rx_mbps}M` : '—' }}</td>
                                                <td class="py-1.5 px-2 text-right text-sky-400">{{ iface.tx_mbps !== null ? `${iface.tx_mbps}M` : '—' }}</td>
                                                <td class="py-1.5 px-2 text-right font-bold text-white">{{ iface.total_mbps !== null ? `${iface.total_mbps}M` : '—' }}</td>
                                                <td class="py-1.5 px-2 text-right text-slate-400">{{ iface.rx_gb_counter }} / {{ iface.tx_gb_counter }} GB</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div v-else class="text-center py-8 text-xs text-slate-400">
                        Mitra ini belum menambahkan perangkat router NAS di Pengaturan / Jaringan.
                    </div>
                </div>
            </div>
        </div>

        <!-- ═══ 8. FLOATING LIVE ALARM TOASTS (BOTTOM-RIGHT) ═══ -->
        <div
            v-if="liveAlertToasts.length > 0"
            class="fixed bottom-4 right-4 z-50 flex flex-col gap-2.5 w-80 sm:w-96 max-w-[calc(100vw-2rem)]"
        >
            <div
                v-for="t in liveAlertToasts"
                :key="t.key"
                class="rounded-2xl p-3.5 shadow-xl border backdrop-blur-md flex items-start justify-between gap-3 transition-all"
                :class="t.level === 'critical'
                    ? 'bg-rose-950/95 border-rose-500 text-white'
                    : (t.level === 'recovery'
                        ? 'bg-emerald-950/95 border-emerald-500 text-white'
                        : 'bg-amber-950/95 border-amber-400 text-white')"
            >
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <span
                            class="w-2.5 h-2.5 rounded-full shrink-0"
                            :class="t.level === 'critical' ? 'bg-rose-400 animate-ping' : (t.level === 'recovery' ? 'bg-emerald-400' : 'bg-amber-400')"
                        ></span>
                        <p class="text-[11px] font-black uppercase tracking-wider truncate">{{ t.title }}</p>
                    </div>
                    <p class="text-sm font-black mt-1 truncate">{{ t.mitraName }}</p>
                    <p class="text-[11px] opacity-90 mt-0.5 leading-snug">{{ t.detail }}</p>
                    <div v-if="t.companyId" class="mt-2 flex items-center gap-2">
                        <button
                            type="button"
                            @click="openMitraModalById(t.companyId)"
                            class="px-2.5 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-white text-[10.5px] font-bold cursor-pointer"
                        >
                            Inspeksi Mitra
                        </button>
                        <button
                            v-if="t.level === 'critical' && !isOutageAcknowledged"
                            type="button"
                            @click="acknowledgeOutageAlarm"
                            class="px-2.5 py-1 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[10.5px] font-bold cursor-pointer"
                        >
                            Matikan Sirine
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    @click="dismissLiveToast(t.key)"
                    class="text-white/70 hover:text-white text-xs font-bold p-1 cursor-pointer"
                >
                    ✕
                </button>
            </div>
        </div>

        <!-- ═══ 9. MODAL PENGATURAN NOTIFIKASI OTOMATIS NOC (WHATSAPP & TELEGRAM) ═══ -->
        <NocAlertSettingsModal
            :open="showAlertSettingsModal"
            @close="showAlertSettingsModal = false"
            @updated="onAlertSummaryUpdated"
        />
    </AppLayout>
</template>

<script setup>
import { ref, shallowRef, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import InterfaceTrafficChart from '@/Components/InterfaceTrafficChart.vue';
import NocAlertSettingsModal from '@/Components/NocAlertSettingsModal.vue';
import { useNocPollSync } from '@/Composables/useNocPollSync';
import {
    initNocAudioContext,
    stopActiveNocSiren,
    playNocChime,
    playNocSoftWarningBeep,
    playNocSiren,
    speakMitraDownAlert,
} from '@/Utils/nocAlarm';

const props = defineProps({
    initialSnapshot: {
        type: Object,
        default: () => ({
            summary: {},
            mitra: [],
            incidents: [],
        }),
    },
    initialIncludeHolding: {
        type: Boolean,
        default: true,
    },
    canScanPorts: {
        type: Boolean,
        default: true,
    },
    initialAlertSummary: {
        type: Object,
        default: () => ({
            enabled: false,
            wa_enabled: false,
            tg_enabled: false,
        }),
    },
    initialPollInterval: {
        type: Number,
        default: 15,
    },
    initialPollVersion: {
        type: Number,
        default: 0,
    },
});

const snapshot = shallowRef({ ...props.initialSnapshot });
const includeHolding = ref(props.initialIncludeHolding);
const isRefreshing = ref(false);
const lastUpdated = ref(props.initialSnapshot?.last_updated || new Date().toLocaleTimeString('id-ID'));

// Auto Alert WA & Telegram Modal State
const showAlertSettingsModal = ref(false);
const alertSummary = ref({
    enabled: Boolean(props.initialAlertSummary?.enabled),
    wa_enabled: Boolean(props.initialAlertSummary?.wa_enabled),
    tg_enabled: Boolean(props.initialAlertSummary?.tg_enabled),
    mitra_alerts_enabled: Boolean(props.initialAlertSummary?.mitra_alerts_enabled),
});
const onAlertSummaryUpdated = (summary) => {
    alertSummary.value = {
        enabled: Boolean(summary?.enabled),
        wa_enabled: Boolean(summary?.wa_enabled),
        tg_enabled: Boolean(summary?.tg_enabled),
        mitra_alerts_enabled: Boolean(summary?.mitra_alerts_enabled),
    };
};

// MRTG UI State
const selectedMrtgTarget = ref('all'); // 'all' | 'mitra:<id>' | 'nas:<id>'
const activeTimeframe = ref('live'); // 'live' | '24h' | '7d' | '30d'
const linkCapacityMbps = ref(0);

// Filters & Modals
const statusFilter = ref('all');
const searchQuery = ref('');
const sortBy = ref('traffic');

const mitraDrawerFiltersCount = computed(() => {
    let count = 0;
    if (statusFilter.value && statusFilter.value !== 'all') count++;
    if (sortBy.value && sortBy.value !== 'traffic') count++;
    return count;
});

const resetMitraFilters = () => {
    statusFilter.value = 'all';
    sortBy.value = 'traffic';
    searchQuery.value = '';
};
const selectedMitraDetailId = ref(null);
const isAlertBannerDismissed = ref(false);
const scanningNasId = ref(null);
const nasInterfacesMap = ref({});

// Alarm & Down-Mitra Tracking State
const isAlarmSoundEnabled = ref(true);
const isVoiceEnabled = ref(true);
const isDesktopNotifEnabled = ref(false);
const isOutageAcknowledged = ref(false);
const isSirenRinging = ref(false);
const reportCopied = ref(false);
const liveAlertToasts = ref([]);
const downSinceMap = ref({});
let alarmLoopTimer = null;
let lastOutageFingerprint = '';
let lastSpokenAt = 0;
let previousDownIds = new Set();
let unlockAudioHandler = null;

const timeframeOptions = [
    { key: 'live', label: '⚡ Live (Detik)' },
    { key: '24h', label: '🕒 Harian (24j · 5m)' },
    { key: '7d', label: '📅 Mingguan (7h · 1j)' },
    { key: '30d', label: '📆 Bulanan (30h · 1h)' },
];

const pollOptions = [
    { label: 'Pause', value: 0 },
    { label: '5s', value: 5 },
    { label: '15s', value: 15 },
    { label: '30s', value: 30 },
    { label: '60s', value: 60 },
];
const {
    pollInterval,
    countdown,
    setPollInterval,
    applySyncedPoll,
    startSync,
    stopSync,
} = useNocPollSync({
    prefKey: 'mitra_poll_sec',
    responseField: 'mitra_poll',
    initialInterval: props.initialPollInterval,
    initialVersion: props.initialPollVersion,
    isRefreshing,
    onRefreshNeeded: () => fetchSnapshot(false),
});
let abortController = null;

const summary = computed(() => snapshot.value.summary || {});
const mitraList = computed(() => snapshot.value.mitra || []);
const incidents = computed(() => snapshot.value.incidents || []);
const downMitraList = computed(() => mitraList.value.filter((m) => m.health?.status === 'critical'));
const warningIncidents = computed(() => incidents.value.filter((i) => i.severity !== 'critical'));

const offlineRouterSummary = (m) => {
    const off = (m.routers || []).filter((r) => r.status !== 'online');
    if (!off.length) return 'Tidak ada router aktif';
    return off.map((r) => `${r.name}${r.vpn_ip || r.ip ? ` (${r.vpn_ip || r.ip})` : ''}`).join(', ');
};

const metric = (value) => (value === null || value === undefined ? '—' : value);
const formatNum = (val) => Number(val || 0).toLocaleString('id-ID');
const formatMbps = (val) => (val === null || val === undefined ? '—' : `${Number(val).toFixed(2)} Mbps`);
const formatAxisVal = (v) => (v < 10 ? Number(v).toFixed(1) : Math.round(v));

const activeTimeframeLabel = computed(() => timeframeOptions.find((t) => t.key === activeTimeframe.value)?.label || 'Live');

// Resolve active target (All Mitra, Specific Mitra, or Specific NAS Router)
const activeTargetObject = computed(() => {
    const t = String(selectedMrtgTarget.value || 'all');
    if (t.startsWith('mitra:')) {
        const cid = Number(t.split(':')[1]);
        const m = mitraList.value.find((item) => Number(item.id) === cid);
        if (m) return { title: m.name, mrtg: m.mrtg || {} };
    }
    if (t.startsWith('nas:')) {
        const nid = Number(t.split(':')[1]);
        for (const m of mitraList.value) {
            const r = (m.routers || []).find((nas) => Number(nas.nas_id) === nid);
            if (r) return { title: `${m.name} — ${r.name}`, mrtg: r.mrtg || {} };
        }
    }
    return {
        title: includeHolding.value ? 'Gabungan Pusat & Mitra' : 'Gabungan Semua Mitra',
        mrtg: summary.value.mrtg || {},
    };
});

const activeTargetTitle = computed(() => activeTargetObject.value.title);
const activeBucketData = computed(() => activeTargetObject.value.mrtg?.[activeTimeframe.value] || { series: [], stats: {} });
const activeSeries = computed(() => activeBucketData.value.series || []);
const mrtgStats = computed(() => activeBucketData.value.stats || {});

const utilizationPct = (mbps) => {
    if (!linkCapacityMbps.value || mbps === null || mbps === undefined) return '—';
    return `${((Number(mbps) / linkCapacityMbps.value) * 100).toFixed(1)}%`;
};

// Per-card MRTG helper (follows activeTimeframe!)
const cardSeries = (m) => m.mrtg?.[activeTimeframe.value]?.series || m.history || [];
const cardStats = (m) => m.mrtg?.[activeTimeframe.value]?.stats || {};

const miniSparkPoints = (series, key) => {
    if (!series || !series.length) return '';
    const maxVal = Math.max(1, ...series.flatMap((h) => [Number(h.rx || 0), Number(h.tx || 0)]));
    if (series.length === 1) {
        const y = 43 - (Math.min(maxVal, Number(series[0][key] || 0)) / maxVal) * 35;
        return `2,${y.toFixed(1)} 146,${y.toFixed(1)}`;
    }
    return series.map((item, idx) => {
        const x = (idx / (series.length - 1)) * 144 + 3;
        const y = 43 - (Math.min(maxVal, Number(item[key] || 0)) / maxVal) * 35;
        return `${x.toFixed(1)},${y.toFixed(1)}`;
    }).join(' ');
};
const miniAreaPoints = (series, key) => {
    const pts = miniSparkPoints(series, key);
    if (!pts) return '';
    return `3,43 ${pts} 147,43`;
};
const miniLastPoint = (series, key) => {
    if (!series || !series.length) return { x: 147, y: 43 };
    const maxVal = Math.max(1, ...series.flatMap((h) => [Number(h.rx || 0), Number(h.tx || 0)]));
    const last = series[series.length - 1];
    return {
        x: series.length === 1 ? 146 : 147,
        y: Number((43 - (Math.min(maxVal, Number(last[key] || 0)) / maxVal) * 35).toFixed(1)),
    };
};

// Ranking & Filters
const rankedMitra = computed(() => [...mitraList.value].sort((a, b) => Number(b.total_mbps || -1) - Number(a.total_mbps || -1)));
const maxMitraTraffic = computed(() => Math.max(1, ...mitraList.value.map((m) => Number(m.total_mbps || 0))));
const barPercent = (mbps) => {
    const v = Number(mbps || 0);
    return v <= 0 ? 0 : Math.min(100, Math.max(2, (v / maxMitraTraffic.value) * 100));
};

const statusTabs = computed(() => [
    { key: 'all', label: 'Semua', count: mitraList.value.length },
    { key: 'healthy', label: 'Sehat / Online', count: mitraList.value.filter((m) => m.health?.status === 'healthy').length },
    { key: 'warning', label: 'Peringatan', count: mitraList.value.filter((m) => m.health?.status === 'warning').length },
    { key: 'critical', label: 'Kritis / Offline', count: mitraList.value.filter((m) => m.health?.status === 'critical').length },
    { key: 'unconfigured', label: 'Belum Ada NAS', count: mitraList.value.filter((m) => m.health?.status === 'unconfigured').length },
]);
const severityRank = { critical: 0, warning: 1, unconfigured: 2, healthy: 3 };

const filteredMitra = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    const list = mitraList.value.filter((m) => {
        if (statusFilter.value !== 'all' && m.health?.status !== statusFilter.value) return false;
        if (!q) return true;
        const routerMatch = (m.routers || []).some((r) =>
            (r.name && r.name.toLowerCase().includes(q)) ||
            (r.ip && r.ip.toLowerCase().includes(q)) ||
            (r.vpn_ip && r.vpn_ip.toLowerCase().includes(q))
        );
        return (m.name && m.name.toLowerCase().includes(q)) || (m.code && m.code.toLowerCase().includes(q)) || (m.brand_name && m.brand_name.toLowerCase().includes(q)) || routerMatch;
    });

    return [...list].sort((a, b) => {
        if (sortBy.value === 'severity') return (severityRank[a.health?.status] ?? 9) - (severityRank[b.health?.status] ?? 9);
        if (sortBy.value === 'sessions') return Number(b.sessions_online || 0) - Number(a.sessions_online || 0);
        if (sortBy.value === 'name') return String(a.name || '').localeCompare(String(b.name || ''));
        return Number(b.total_mbps || -1) - Number(a.total_mbps || -1);
    });
});

const selectedMitraDetail = computed(() => {
    if (!selectedMitraDetailId.value) return null;
    return mitraList.value.find((m) => Number(m.id) === Number(selectedMitraDetailId.value)) || null;
});

const openMitraModalById = (companyId) => {
    selectedMitraDetailId.value = companyId;
};
const closeDetailModal = () => {
    selectedMitraDetailId.value = null;
};
const focusNasGraph = (nasId) => {
    selectedMrtgTarget.value = `nas:${nasId}`;
    window.scrollTo({ top: 0, behavior: 'smooth' });
};

// On-demand Port Scanner per NAS
const scanNasInterfaces = async (nasId) => {
    scanningNasId.value = nasId;
    try {
        const { data } = await axios.get(`/mitra-monitoring/nas/${nasId}/interfaces`);
        nasInterfacesMap.value = { ...nasInterfacesMap.value, [nasId]: data };
    } catch (err) {
        console.error('Gagal scan port NAS:', err);
    } finally {
        scanningNasId.value = null;
    }
};

// CSV Export MRTG
const exportMrtgCsv = () => {
    const rows = activeSeries.value;
    if (!rows.length) return;
    const header = 'Waktu,Rx_Avg_Mbps,Tx_Avg_Mbps,Rx_Max_Mbps,Tx_Max_Mbps,Rx_Min_Mbps,Tx_Min_Mbps\n';
    const body = rows.map((r) => [r.time, r.rx, r.tx, r.rx_max ?? r.rx, r.tx_max ?? r.tx, r.rx_min ?? r.rx, r.tx_min ?? r.tx].join(',')).join('\n');
    const blob = new Blob([header + body], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `mrtg-${activeTimeframe.value}-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click();
    URL.revokeObjectURL(url);
};

// Styling helpers
const healthDotClass = (st) => {
    if (st === 'healthy') return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]';
    if (st === 'warning') return 'bg-amber-500 animate-pulse';
    if (st === 'critical') return 'bg-rose-500 animate-ping';
    return 'bg-slate-400';
};
const routerDotClass = (st) => (st === 'online' ? 'bg-emerald-500' : (['radius_only', 'unknown'].includes(st) ? 'bg-amber-500' : 'bg-rose-500'));
const healthStripClass = (st) => {
    if (st === 'healthy') return 'bg-gradient-to-r from-emerald-500 to-teal-400';
    if (st === 'warning') return 'bg-gradient-to-r from-amber-500 to-orange-400';
    if (st === 'critical') return 'bg-gradient-to-r from-rose-600 to-red-500';
    return 'bg-slate-300 dark:bg-slate-700';
};
const healthBadgeClass = (st) => {
    if (st === 'healthy') return 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30';
    if (st === 'warning') return 'bg-amber-50 text-amber-800 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30';
    if (st === 'critical') return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30';
    return 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700';
};

const toggleIncludeHolding = () => {
    includeHolding.value = !includeHolding.value;
    if (!includeHolding.value && String(selectedMrtgTarget.value).startsWith('mitra:')) {
        const targetId = Number(String(selectedMrtgTarget.value).split(':')[1]);
        const targetObj = mitraList.value.find((m) => Number(m.id) === targetId);
        if (targetObj?.is_holding) selectedMrtgTarget.value = 'all';
    }
    fetchSnapshot(false);
};

// Polling & Fetch (guarded by controller identity so aborted polls never clear active Probe Sekarang state)
const fetchSnapshot = async (forceRefresh = false, onlyCompanyId = null) => {
    if (abortController) abortController.abort();
    const controller = new AbortController();
    abortController = controller;
    isRefreshing.value = true;

    try {
        const params = {
            include_holding: includeHolding.value ? 1 : 0,
        };
        if (forceRefresh) {
            params._refresh = 1;
        } else if (pollInterval.value > 0) {
            params.poll_sec = pollInterval.value;
        }
        if (onlyCompanyId) params.company_id = onlyCompanyId;

        const { data } = await axios.get('/mitra-monitoring/api', { params, signal: controller.signal });
        if (abortController !== controller) return;
        if (data && data.summary) {
            snapshot.value = data;
            lastUpdated.value = data.last_updated || new Date().toLocaleTimeString('id-ID');
            if (data.sync_poll) {
                applySyncedPoll(data.sync_poll, { triggerIfUnpaused: false });
            }
            evaluateOutageAlarms(data, false);
            if (customDowntimeReport.value !== null) {
                fetchDowntimeReport();
            }
        }
    } catch (err) {
        if (!axios.isCancel(err) && err?.name !== 'CanceledError' && err?.code !== 'ERR_CANCELED') {
            console.error('Gagal memperbarui Monitor Koneksi Mitra:', err);
        }
    } finally {
        if (abortController === controller) {
            abortController = null;
            isRefreshing.value = false;
            countdown.value = pollInterval.value;
        }
    }
};

// ── NOC Alarm & Down-Mitra Engine ───────────────────────────────────
const pushLiveToast = (toast) => {
    const key = toast.key || `${Date.now()}-${Math.random()}`;
    if (liveAlertToasts.value.some((t) => t.key === key)) return;
    liveAlertToasts.value = [{ ...toast, key }, ...liveAlertToasts.value].slice(0, 4);
    setTimeout(() => dismissLiveToast(key), toast.level === 'critical' ? 25000 : 12000);
};
const dismissLiveToast = (key) => {
    liveAlertToasts.value = liveAlertToasts.value.filter((t) => t.key !== key);
};

const sendDesktopNotif = (title, body) => {
    if (!isDesktopNotifEnabled.value || typeof window === 'undefined' || !('Notification' in window)) return;
    if (Notification.permission !== 'granted') return;
    try {
        new Notification(title, { body, tag: 'vizbill-mitra-noc-alarm' });
    } catch (e) {}
};

const startSirenLoop = () => {
    stopSirenLoop();
    if (!isAlarmSoundEnabled.value || !downMitraList.value.length || isOutageAcknowledged.value) return;
    isSirenRinging.value = true;
    playNocSiren();
    alarmLoopTimer = setInterval(() => {
        if (isAlarmSoundEnabled.value && downMitraList.value.length > 0 && !isOutageAcknowledged.value) {
            playNocSiren();
        } else {
            stopSirenLoop();
        }
    }, 10000);
};

const stopSirenLoop = () => {
    if (alarmLoopTimer) {
        clearInterval(alarmLoopTimer);
        alarmLoopTimer = null;
    }
    stopActiveNocSiren();
    isSirenRinging.value = false;
};

const acknowledgeOutageAlarm = () => {
    isOutageAcknowledged.value = true;
    stopSirenLoop();
    try {
        if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
            window.speechSynthesis.cancel();
        }
    } catch (e) {}
};

const replayDownAlert = () => {
    isOutageAcknowledged.value = false;
    initNocAudioContext();
    startSirenLoop();
    if (isVoiceEnabled.value && downMitraList.value.length > 0) {
        const names = downMitraList.value.map((m) => m.name).join(', ');
        speakMitraDownAlert(`Perhatian NOC! Mitra ${names} terdeteksi down!`);
    }
};

const toggleAlarmSound = () => {
    isAlarmSoundEnabled.value = !isAlarmSoundEnabled.value;
    try { localStorage.setItem('noc_mitra_alarm_sound', isAlarmSoundEnabled.value ? '1' : '0'); } catch (e) {}
    if (isAlarmSoundEnabled.value) {
        playNocChime(880, 0.14);
        if (downMitraList.value.length > 0 && !isOutageAcknowledged.value) {
            startSirenLoop();
        }
    } else {
        stopSirenLoop();
    }
};

const toggleVoiceAnnounce = () => {
    isVoiceEnabled.value = !isVoiceEnabled.value;
    try { localStorage.setItem('noc_mitra_voice_announce', isVoiceEnabled.value ? '1' : '0'); } catch (e) {}
    if (!isVoiceEnabled.value) {
        try { window.speechSynthesis?.cancel(); } catch (e) {}
    } else {
        playNocChime(660, 0.1);
    }
};

const toggleDesktopNotif = async () => {
    if (typeof window === 'undefined' || !('Notification' in window)) return;
    if (isDesktopNotifEnabled.value) {
        isDesktopNotifEnabled.value = false;
        try { localStorage.setItem('noc_mitra_desktop_notif', '0'); } catch (e) {}
        return;
    }
    let perm = Notification.permission;
    if (perm === 'default') perm = await Notification.requestPermission();
    if (perm === 'granted') {
        isDesktopNotifEnabled.value = true;
        try { localStorage.setItem('noc_mitra_desktop_notif', '1'); } catch (e) {}
        sendDesktopNotif('Alarm Desktop NOC Mitra Aktif', 'Popup otomatis akan muncul bila ada Mitra terdeteksi down.');
    }
};

const testMitraAlarm = () => {
    initNocAudioContext();
    playNocSiren();
    const targetText = downMitraList.value.length > 0
        ? downMitraList.value.map((m) => m.name).join(', ')
        : 'Contoh Mitra (Simulasi Tes Alarm)';
    if (isVoiceEnabled.value) {
        speakMitraDownAlert(`Tes Alarm NOC! Mitra ${targetText} terdeteksi down.`);
    }
    pushLiveToast({
        key: `test-${Date.now()}`,
        level: 'critical',
        title: 'Tes Alarm MRTG NOC Mitra',
        mitraName: targetText,
        detail: 'Sirine NOC, pengumuman suara Mitra, dan toast notifikasi berfungsi normal.',
        companyId: downMitraList.value[0]?.id || null,
    });
};

const copyDownMitraReport = async () => {
    if (!downMitraList.value.length) return;
    const lines = [
        `🚨 *LAPORAN MITRA DOWN NOC* (${snapshot.value.last_updated_full || lastUpdated.value})`,
        ...downMitraList.value.map((m, i) => `${i + 1}. *${m.name}* (${m.mitra_type_label}) — Router: ${offlineRouterSummary(m)} [NAS ${m.nas_online}/${m.nas_total}]`),
    ];
    try {
        await navigator.clipboard.writeText(lines.join('\n'));
        reportCopied.value = true;
        setTimeout(() => { reportCopied.value = false; }, 2500);
    } catch (e) {}
};

const evaluateOutageAlarms = (data, isInitialMount = false) => {
    const list = data?.mitra || [];
    const criticals = list.filter((m) => m.health?.status === 'critical');
    const currentDownIds = new Set(criticals.map((m) => Number(m.id)));
    const nowTime = data?.last_updated || new Date().toLocaleTimeString('id-ID');

    // Track timestamps since detected down
    const updatedSince = { ...downSinceMap.value };
    criticals.forEach((m) => {
        if (!updatedSince[m.id]) updatedSince[m.id] = nowTime;
    });
    Object.keys(updatedSince).forEach((id) => {
        if (!currentDownIds.has(Number(id))) delete updatedSince[id];
    });
    downSinceMap.value = updatedSince;

    // Notify recovered Mitra
    if (!isInitialMount) {
        previousDownIds.forEach((oldId) => {
            if (!currentDownIds.has(oldId)) {
                const recovered = list.find((m) => Number(m.id) === oldId);
                if (recovered) {
                    if (isAlarmSoundEnabled.value) playNocChime(987.77, 0.18);
                    pushLiveToast({
                        key: `rec-${oldId}-${Date.now()}`,
                        level: 'recovery',
                        title: 'Mitra Kembali Online',
                        mitraName: recovered.name,
                        detail: `Router NAS terhubung kembali (${recovered.nas_online}/${recovered.nas_total} NAS online).`,
                        companyId: recovered.id,
                    });
                }
            }
        });
    }

    const fingerprint = criticals
        .map((m) => `${m.id}:${(m.routers || []).filter((r) => r.status !== 'online').map((r) => r.nas_id).join(',')}`)
        .sort()
        .join('|');

    if (criticals.length > 0) {
        const isNewIncident = fingerprint !== lastOutageFingerprint;
        if (isNewIncident) {
            lastOutageFingerprint = fingerprint;
            isOutageAcknowledged.value = false;
            if (isAlarmSoundEnabled.value) {
                startSirenLoop();
            }

            const names = criticals.map((m) => m.name).join(', ');
            const routersSummary = criticals.map((m) => `${m.name}: ${offlineRouterSummary(m)}`).join(' | ');
            sendDesktopNotif(`🚨 ${criticals.length} MITRA DOWN: ${names}`, routersSummary);

            criticals.slice(0, 3).forEach((m) => {
                pushLiveToast({
                    key: `down-${m.id}-${fingerprint}`,
                    level: 'critical',
                    title: 'Mitra Terdeteksi Down',
                    mitraName: m.name,
                    detail: `Router offline: ${offlineRouterSummary(m)}`,
                    companyId: m.id,
                });
            });

            // Speak newly down Mitra (cooldown >= 15s)
            if (isAlarmSoundEnabled.value && isVoiceEnabled.value && Date.now() - lastSpokenAt > 15000) {
                lastSpokenAt = Date.now();
                setTimeout(() => {
                    if (!isOutageAcknowledged.value && downMitraList.value.length > 0) {
                        speakMitraDownAlert(`Perhatian NOC! Mitra ${names} terdeteksi down.`);
                    }
                }, 2600);
            }
        } else if (!isOutageAcknowledged.value && isAlarmSoundEnabled.value && !alarmLoopTimer) {
            startSirenLoop();
        }
    } else {
        lastOutageFingerprint = '';
        isOutageAcknowledged.value = false;
        stopSirenLoop();

        // Soft warning beep when new partial degradation appears without critical down
        const warnings = list.filter((m) => m.health?.status === 'warning' && m.nas_offline > 0);
        if (!isInitialMount && warnings.length > 0 && isAlarmSoundEnabled.value) {
            playNocSoftWarningBeep();
        }
    }

    previousDownIds = currentDownIds;
};

const probeSingleMitra = (companyId) => fetchSnapshot(true, companyId);
const focusDowntimeCompany = (companyId) => {
    downtimeFilterCompanyId.value = String(companyId);
    fetchDowntimeReport();
    if (typeof document !== 'undefined') {
        document.getElementById('downtime-history-panel')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};
const switchToMitraWorkspace = (companyId) => router.post(`/settings/companies/switch/${companyId}`);

// ── Downtime Analytics & Filter State ─────────────────────────────────
const downtimeWindowDefs = [
    { key: '1d', short: '1H', label: '1 Hari (24j)' },
    { key: '3d', short: '3H', label: '3 Hari' },
    { key: '7d', short: '7H', label: '7 Hari' },
    { key: '30d', short: '30H', label: '30 Hari (1 Bln)' },
];
const downtimeFilterCompanyId = ref('all');
const downtimeFilterWindow = ref('all');
const downtimeFilterMonth = ref('all');

const downtimeDrawerFiltersCount = computed(() => {
    let count = 0;
    if (downtimeFilterCompanyId.value && downtimeFilterCompanyId.value !== 'all') count++;
    if (downtimeFilterWindow.value && downtimeFilterWindow.value !== 'all') count++;
    if (downtimeFilterMonth.value && downtimeFilterMonth.value !== 'all') count++;
    return count;
});

const resetDowntimeFilters = () => {
    downtimeFilterCompanyId.value = 'all';
    downtimeFilterWindow.value = 'all';
    downtimeFilterMonth.value = 'all';
    fetchDowntimeReport();
};
const isLoadingDowntime = ref(false);
const customDowntimeReport = ref(null);

const activeDowntimeReport = computed(() => {
    if (customDowntimeReport.value) {
        return customDowntimeReport.value;
    }
    return summary.value.downtime || {
        ongoing_count: 0,
        windows: {},
        by_month: [],
        recent_events: [],
    };
});

const fetchDowntimeReport = async () => {
    isLoadingDowntime.value = true;
    try {
        const params = {
            include_holding: includeHolding.value ? 1 : 0,
            window: downtimeFilterWindow.value,
            month: downtimeFilterMonth.value,
        };
        if (downtimeFilterCompanyId.value !== 'all') {
            params.company_id = downtimeFilterCompanyId.value;
        }
        const { data } = await axios.get('/mitra-monitoring/downtime', { params });
        customDowntimeReport.value = data;
    } catch (err) {
        console.error('Gagal mengambil log downtime:', err);
    } finally {
        isLoadingDowntime.value = false;
    }
};

watch(includeHolding, () => {
    if (downtimeFilterCompanyId.value !== 'all' || downtimeFilterWindow.value !== 'all' || downtimeFilterMonth.value !== 'all') {
        fetchDowntimeReport();
    } else {
        customDowntimeReport.value = null;
    }
});

onMounted(() => {
    try {
        const sSound = localStorage.getItem('noc_mitra_alarm_sound');
        if (sSound !== null) isAlarmSoundEnabled.value = sSound === '1';
        const sVoice = localStorage.getItem('noc_mitra_voice_announce');
        if (sVoice !== null) isVoiceEnabled.value = sVoice === '1';
        const sDesk = localStorage.getItem('noc_mitra_desktop_notif');
        if (sDesk === '1' && typeof window !== 'undefined' && 'Notification' in window && Notification.permission === 'granted') {
            isDesktopNotifEnabled.value = true;
        }
    } catch (e) {}

    unlockAudioHandler = () => {
        initNocAudioContext();
        if (downMitraList.value.length > 0 && !isOutageAcknowledged.value && isAlarmSoundEnabled.value && !alarmLoopTimer) {
            startSirenLoop();
        }
        window.removeEventListener('click', unlockAudioHandler);
        window.removeEventListener('keydown', unlockAudioHandler);
        window.removeEventListener('touchstart', unlockAudioHandler);
    };
    window.addEventListener('click', unlockAudioHandler, { once: true });
    window.addEventListener('keydown', unlockAudioHandler, { once: true });
    window.addEventListener('touchstart', unlockAudioHandler, { once: true });

    evaluateOutageAlarms(snapshot.value, true);

    startSync();
});

onBeforeUnmount(() => {
    stopSirenLoop();
    if (unlockAudioHandler) {
        window.removeEventListener('click', unlockAudioHandler);
        window.removeEventListener('keydown', unlockAudioHandler);
        window.removeEventListener('touchstart', unlockAudioHandler);
    }
    stopSync();
    if (abortController) abortController.abort();
});
</script>
