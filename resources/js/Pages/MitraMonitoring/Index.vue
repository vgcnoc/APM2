<template>
    <AppLayout
        title="Monitor Koneksi Mitra"
        subtitle="Pusat kendali NOC Holding untuk memantau trafik, router NAS, & sesi seluruh Mitra"
    >
        <!-- ═══ 1. NOC MULTI-TENANT COMMAND BAR ═══ -->
        <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 sm:p-5 border border-slate-200/80 dark:border-slate-800 shadow-xs mb-5">
            <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-emerald-500"></div>

            <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-indigo-600 to-violet-600 text-white shadow-sm flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Command Center Koneksi Mitra
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 inline-flex items-center gap-1.5">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                                LIVE TELEMETRY
                            </span>
                            <span v-if="incidents.length > 0" class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-600 text-white shadow-xs">
                                {{ incidents.length }} Anomali Terdeteksi
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Pemantauan serentak seluruh router MikroTik NAS, sesi PPPoE/Hotspot, &amp; kesehatan jaringan Mitra · Update terakhir:
                            <strong class="font-mono text-slate-700 dark:text-slate-200">{{ snapshot.last_updated_full || lastUpdated }}</strong>
                        </p>
                    </div>
                </div>

                <!-- Auto-refresh & Action Controls -->
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="flex items-center bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl border border-slate-200/70 dark:border-slate-700/80 text-[11px] font-bold">
                        <span class="px-2 text-slate-500 dark:text-slate-400">Auto:</span>
                        <button
                            v-for="opt in pollOptions"
                            :key="opt.value"
                            type="button"
                            @click="setPollInterval(opt.value)"
                            :class="[
                                'px-2.5 py-1 rounded-lg transition cursor-pointer',
                                pollInterval === opt.value
                                    ? 'bg-white dark:bg-slate-700 text-indigo-600 dark:text-indigo-300 shadow-xs'
                                    : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'
                            ]"
                        >
                            {{ opt.label }}
                        </button>
                    </div>

                    <div v-if="pollInterval > 0" class="px-2.5 py-1.5 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 text-[11px] font-mono font-extrabold tabular-nums">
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
                        <span>{{ isRefreshing ? 'Memindai NAS...' : 'Probe Ulang Sekarang' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 2. SMART ANOMALY ALERT STRIP ═══ -->
        <div
            v-if="incidents.length > 0 && !isAlertBannerDismissed"
            class="bg-rose-50/95 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-500/40 rounded-2xl p-4 mb-5 shadow-xs"
        >
            <div class="flex items-start justify-between gap-3 mb-2.5">
                <div class="flex items-center gap-2.5">
                    <span class="px-2.5 py-1 rounded-lg bg-rose-600 text-white text-[10px] font-black tracking-wider uppercase animate-pulse">
                        Deteksi NOC Cerdas
                    </span>
                    <h3 class="text-xs sm:text-sm font-extrabold text-rose-900 dark:text-rose-200">
                        {{ incidents.length }} Kondisi Perhatian Koneksi Mitra Terdeteksi
                    </h3>
                </div>
                <button
                    type="button"
                    @click="isAlertBannerDismissed = true"
                    class="text-rose-500 hover:text-rose-700 text-xs font-bold px-2 py-0.5 cursor-pointer"
                    title="Tutup sementara"
                >
                    ✕
                </button>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-2.5">
                <div
                    v-for="inc in incidents.slice(0, 6)"
                    :key="inc.company_id"
                    class="bg-white/90 dark:bg-slate-900/90 rounded-xl px-3.5 py-2.5 border flex items-center justify-between gap-3"
                    :class="inc.severity === 'critical' ? 'border-rose-300 dark:border-rose-500/40' : 'border-amber-300 dark:border-amber-500/40'"
                >
                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="w-2 h-2 rounded-full shrink-0"
                                :class="inc.severity === 'critical' ? 'bg-rose-500 animate-ping' : 'bg-amber-500'"
                            ></span>
                            <p class="text-xs font-extrabold text-slate-900 dark:text-white truncate">{{ inc.title }}</p>
                        </div>
                        <p class="text-[11px] text-slate-600 dark:text-slate-400 truncate mt-0.5">{{ inc.detail }}</p>
                    </div>
                    <button
                        type="button"
                        @click="openMitraModalById(inc.company_id)"
                        class="px-2.5 py-1 rounded-lg bg-slate-900 hover:bg-indigo-600 dark:bg-slate-800 dark:hover:bg-indigo-600 text-white text-[10.5px] font-bold shrink-0 transition cursor-pointer"
                    >
                        Inspeksi
                    </button>
                </div>
            </div>
        </div>

        <!-- ═══ 3. 5 GLOBAL KPI HERO CARDS ═══ -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-5">
            <!-- Total Mitra -->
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

            <!-- Status Router NAS -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Router NAS Mitra</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">
                        {{ summary.online_nas }}<span class="text-sm text-slate-400 font-bold">/{{ summary.total_nas }}</span>
                    </span>
                    <span class="text-[10.5px] font-extrabold text-emerald-600 dark:text-emerald-400">API Online</span>
                </div>
                <div class="flex items-center gap-2 mt-2 text-[10.5px] font-bold">
                    <span class="px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300">{{ summary.radius_only_nas }} RADIUS</span>
                    <span class="px-1.5 py-0.5 rounded bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300">{{ summary.offline_nas }} Offline</span>
                </div>
            </div>

            <!-- Sesi Online Gabungan -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-sky-500 to-cyan-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Sesi Aktif Mitra</p>
                <div class="flex items-baseline justify-between mt-1.5">
                    <span class="text-2xl font-black text-slate-900 dark:text-white font-mono tabular-nums">{{ formatNum(summary.total_sessions_online) }}</span>
                    <span class="text-[10.5px] font-bold text-slate-500 dark:text-slate-400">{{ formatNum(summary.total_customers) }} Pelanggan</span>
                </div>
                <div class="flex items-center gap-2 mt-2 text-[10.5px] font-bold">
                    <span class="px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300">{{ formatNum(summary.total_ppp_online) }} PPPoE</span>
                    <span class="px-1.5 py-0.5 rounded bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300">{{ formatNum(summary.total_hotspot_online) }} Hotspot</span>
                </div>
            </div>

            <!-- Throughput Live Gabungan -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs">
                <div class="absolute top-0 inset-x-0 h-1 bg-gradient-to-r from-emerald-400 to-sky-500"></div>
                <p class="text-[10.5px] font-bold text-slate-400 uppercase tracking-wider">Throughput Live Total</p>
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

            <!-- Total Transfer Teramati Hari Ini -->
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

        <!-- ═══ 4. MODERN LIVE TRAFFIC OSCILLOSCOPE + COMPARATIVE MITRA RANKING ═══ -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 mb-6">
            <!-- Left 8 cols: Interactive Dual-Wave NOC Oscilloscope -->
            <div class="lg:col-span-8 bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-200/70 dark:border-emerald-500/30 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6" />
                                </svg>
                            </div>
                            <div>
                                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">
                                    Grafik Trafik Live — {{ activeChartTitle }}
                                </h3>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Arahkan kursor pada grafik untuk membaca titik Rx/Tx tepat per sampel waktu
                                </p>
                            </div>
                        </div>

                        <!-- Target Selector: All Mitra or Single Mitra -->
                        <div class="flex items-center gap-2">
                            <select
                                v-model="selectedChartMitraId"
                                class="text-xs font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                            >
                                <option value="all">Gabungan Semua Mitra ({{ mitraList.length }})</option>
                                <option v-for="m in mitraList" :key="m.id" :value="String(m.id)">
                                    {{ m.name }} ({{ metric(m.total_mbps) }} Mbps)
                                </option>
                            </select>
                        </div>
                    </div>

                    <!-- 4 Sub-metrics for active chart target -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 mb-4">
                        <div class="rounded-xl p-3 bg-emerald-50/80 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-500/25">
                            <div class="flex items-center justify-between text-[11px] font-bold text-emerald-700 dark:text-emerald-300">
                                <span>↓ Download (Rx)</span>
                                <span class="w-2 h-2 rounded-full" :class="(activeChartStats.rx_mbps || 0) > 0 ? 'bg-emerald-500 animate-ping' : 'bg-slate-400'"></span>
                            </div>
                            <p class="text-lg font-black font-mono text-emerald-800 dark:text-emerald-200 mt-0.5 tabular-nums">
                                {{ metric(activeChartStats.rx_mbps) }} <span class="text-[10px] font-sans font-bold">Mbps</span>
                            </p>
                        </div>

                        <div class="rounded-xl p-3 bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/70 dark:border-sky-500/25">
                            <div class="flex items-center justify-between text-[11px] font-bold text-sky-700 dark:text-sky-300">
                                <span>↑ Upload (Tx)</span>
                                <span class="w-2 h-2 rounded-full" :class="(activeChartStats.tx_mbps || 0) > 0 ? 'bg-sky-500' : 'bg-slate-400'"></span>
                            </div>
                            <p class="text-lg font-black font-mono text-sky-800 dark:text-sky-200 mt-0.5 tabular-nums">
                                {{ metric(activeChartStats.tx_mbps) }} <span class="text-[10px] font-sans font-bold">Mbps</span>
                            </p>
                        </div>

                        <div class="rounded-xl p-3 bg-violet-50/80 dark:bg-violet-500/10 border border-violet-200/70 dark:border-violet-500/25">
                            <p class="text-[11px] font-bold text-violet-700 dark:text-violet-300">Puncak Terukur</p>
                            <p class="text-lg font-black font-mono text-violet-800 dark:text-violet-200 mt-0.5 tabular-nums">
                                {{ metric(activeChartStats.peak_mbps_today) }} <span class="text-[10px] font-sans font-bold">Mbps</span>
                            </p>
                        </div>

                        <div class="rounded-xl p-3 bg-amber-50/80 dark:bg-amber-500/10 border border-amber-200/70 dark:border-amber-500/25">
                            <p class="text-[11px] font-bold text-amber-700 dark:text-amber-300">Transfer Harian</p>
                            <p class="text-lg font-black font-mono text-amber-800 dark:text-amber-200 mt-0.5 tabular-nums">
                                {{ metric(activeChartStats.total_gb_today) }} <span class="text-[10px] font-sans font-bold">GB</span>
                            </p>
                        </div>
                    </div>

                    <!-- Dark Glass SVG Oscilloscope -->
                    <div class="relative bg-slate-950 rounded-2xl p-4 border border-slate-800/90 shadow-inner overflow-hidden">
                        <div class="flex items-center justify-between text-[11px] font-bold text-slate-400 mb-3 flex-wrap gap-2">
                            <div class="flex items-center gap-4">
                                <span class="flex items-center gap-1.5 text-emerald-400">
                                    <span class="w-3 h-1 rounded-full bg-emerald-400 shadow-[0_0_8px_#34d399]"></span>
                                    Download Rx: <strong class="font-mono text-white">{{ metric(hoveredPoint ? hoveredPoint.rx : activeChartStats.rx_mbps) }} Mbps</strong>
                                </span>
                                <span class="flex items-center gap-1.5 text-sky-400">
                                    <span class="w-3 h-1 rounded-full bg-sky-400 shadow-[0_0_8px_#38bdf8]"></span>
                                    Upload Tx: <strong class="font-mono text-white">{{ metric(hoveredPoint ? hoveredPoint.tx : activeChartStats.tx_mbps) }} Mbps</strong>
                                </span>
                            </div>
                            <span class="font-mono text-[10.5px] text-slate-400">
                                <template v-if="hoveredPoint">
                                    Sampel <strong class="text-amber-300">{{ hoveredPoint.time }}</strong> · Total {{ ((hoveredPoint.rx || 0) + (hoveredPoint.tx || 0)).toFixed(2) }} Mbps
                                </template>
                                <template v-else>
                                    {{ activeHistory.length }} sampel terukur
                                    <span v-if="activeHistory.length === 1" class="text-amber-300 ml-1">· Menambah kurva tiap {{ pollInterval > 0 ? pollInterval : 15 }}s</span>
                                </template>
                            </span>
                        </div>

                        <div v-if="activeHistory.length" class="h-44 w-full relative pl-14 select-none">
                            <!-- Y-Axis Scale -->
                            <div class="absolute left-0 top-0 bottom-0 w-12 flex flex-col justify-between text-[10px] font-mono font-bold text-slate-400 text-right pr-2 py-1 pointer-events-none">
                                <span>{{ chartMaxMbps }}M</span>
                                <span>{{ (chartMaxMbps / 2).toFixed(chartMaxMbps < 10 ? 1 : 0) }}M</span>
                                <span>0M</span>
                            </div>

                            <svg
                                class="w-full h-full overflow-visible cursor-crosshair"
                                viewBox="0 0 600 130"
                                preserveAspectRatio="none"
                                @mouseleave="hoveredIndex = null"
                            >
                                <defs>
                                    <linearGradient id="mitraRxGrad" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#34d399" stop-opacity="0.46" />
                                        <stop offset="100%" stop-color="#10b981" stop-opacity="0.02" />
                                    </linearGradient>
                                    <linearGradient id="mitraTxGrad" x1="0" y1="0" x2="0" y2="1">
                                        <stop offset="0%" stop-color="#38bdf8" stop-opacity="0.34" />
                                        <stop offset="100%" stop-color="#0284c7" stop-opacity="0.02" />
                                    </linearGradient>
                                </defs>

                                <!-- Grid Lines -->
                                <line x1="0" y1="10" x2="600" y2="10" stroke="rgba(148,163,184,0.16)" stroke-dasharray="4,4" />
                                <line x1="0" y1="65" x2="600" y2="65" stroke="rgba(148,163,184,0.2)" stroke-dasharray="4,4" />
                                <line x1="0" y1="120" x2="600" y2="120" stroke="rgba(148,163,184,0.3)" />

                                <!-- Vertical Hover Guideline -->
                                <line
                                    v-if="hoveredCoord"
                                    :x1="hoveredCoord.x"
                                    y1="6"
                                    :x2="hoveredCoord.x"
                                    y2="122"
                                    stroke="rgba(255,255,255,0.28)"
                                    stroke-width="1.2"
                                    stroke-dasharray="3,3"
                                />

                                <!-- Areas & Lines -->
                                <polygon :points="rxAreaPoints" fill="url(#mitraRxGrad)" />
                                <polyline
                                    :points="rxLinePoints"
                                    fill="none"
                                    stroke="#34d399"
                                    stroke-width="2.8"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :stroke-dasharray="activeHistory.length === 1 ? '6,4' : undefined"
                                />

                                <polygon :points="txAreaPoints" fill="url(#mitraTxGrad)" />
                                <polyline
                                    :points="txLinePoints"
                                    fill="none"
                                    stroke="#38bdf8"
                                    stroke-width="2.3"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :stroke-dasharray="activeHistory.length === 1 ? '6,4' : undefined"
                                />

                                <!-- Sample Dots -->
                                <circle
                                    v-for="(pt, idx) in rxCoords"
                                    :key="`m-rxd-${idx}`"
                                    :cx="pt.x"
                                    :cy="pt.y"
                                    :r="hoveredIndex === idx ? 5 : 2.6"
                                    fill="#34d399"
                                    :stroke="hoveredIndex === idx ? '#ffffff' : 'none'"
                                    stroke-width="1.5"
                                />
                                <circle
                                    v-for="(pt, idx) in txCoords"
                                    :key="`m-txd-${idx}`"
                                    :cx="pt.x"
                                    :cy="pt.y"
                                    :r="hoveredIndex === idx ? 4.5 : 2.2"
                                    fill="#38bdf8"
                                    :stroke="hoveredIndex === idx ? '#ffffff' : 'none'"
                                    stroke-width="1.5"
                                />

                                <!-- Live Endpoint -->
                                <circle :cx="latestX" :cy="latestTxY" r="4" fill="#38bdf8" stroke="#020617" stroke-width="1.8" />
                                <circle :cx="latestX" :cy="latestRxY" r="5" fill="#34d399" stroke="#020617" stroke-width="2" class="animate-pulse" />

                                <!-- Invisible Interactive Hover Columns -->
                                <rect
                                    v-for="(pt, idx) in rxCoords"
                                    :key="`hover-${idx}`"
                                    :x="hoverBandStart(idx)"
                                    y="0"
                                    :width="hoverBandWidth()"
                                    height="130"
                                    fill="transparent"
                                    @mouseenter="hoveredIndex = idx"
                                />
                            </svg>
                        </div>
                        <div v-else class="h-44 flex flex-col items-center justify-center text-center text-xs text-slate-400 px-4">
                            <p class="font-bold text-slate-300 mb-1">Belum ada sampel trafik terukur untuk target ini</p>
                            <p class="text-[11px] text-slate-500">Pastikan router NAS Mitra terjangkau via VPN/API atau interval accounting RADIUS aktif, lalu klik Probe Ulang.</p>
                        </div>

                        <!-- Time Axis -->
                        <div v-if="activeHistory.length" class="flex items-center justify-between text-[9.5px] font-mono text-slate-400 mt-2 pl-14">
                            <span
                                v-for="(item, idx) in activeHistory"
                                :key="idx"
                                :class="{ 'hidden sm:inline': idx % 2 !== 0 && activeHistory.length > 7 }"
                            >
                                {{ item.time }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Right 4 cols: Comparative Live Bandwidth Share by Mitra -->
            <div class="lg:col-span-4 bg-white dark:bg-slate-900 rounded-2xl p-5 border border-slate-200/80 dark:border-slate-800 shadow-xs flex flex-col">
                <div class="flex items-center justify-between mb-3.5">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">Beban Trafik per Mitra</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Klik baris untuk fokus grafik oscilloscope</p>
                    </div>
                    <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-[10.5px] font-mono font-bold text-slate-600 dark:text-slate-300">
                        Top {{ rankedMitra.length }}
                    </span>
                </div>

                <div v-if="rankedMitra.length" class="space-y-2.5 flex-1 overflow-y-auto max-h-80 pr-1">
                    <button
                        v-for="m in rankedMitra"
                        :key="`rank-${m.id}`"
                        type="button"
                        @click="selectedChartMitraId = String(m.id)"
                        class="w-full text-left p-2.5 rounded-xl border transition cursor-pointer"
                        :class="selectedChartMitraId === String(m.id)
                            ? 'bg-indigo-50/90 dark:bg-indigo-500/15 border-indigo-300 dark:border-indigo-500/40'
                            : 'bg-slate-50/70 dark:bg-slate-800/40 border-slate-200/60 dark:border-slate-800 hover:border-indigo-200 dark:hover:border-slate-700'"
                    >
                        <div class="flex items-center justify-between gap-2 text-xs mb-1.5">
                            <div class="flex items-center gap-2 min-w-0">
                                <span :class="['w-2 h-2 rounded-full shrink-0', healthDotClass(m.health?.status)]"></span>
                                <span class="font-extrabold text-slate-800 dark:text-slate-100 truncate">{{ m.name }}</span>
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
                            <span>{{ m.sessions_online }} sesi ON · NAS {{ m.nas_online }}/{{ m.nas_total }}</span>
                            <span>↓{{ metric(m.rx_mbps) }}M / ↑{{ metric(m.tx_mbps) }}M</span>
                        </div>
                    </button>
                </div>
                <div v-else class="flex-1 flex items-center justify-center text-xs text-slate-400 py-8">
                    Belum ada perusahaan Mitra terdaftar.
                </div>
            </div>
        </div>

        <!-- ═══ 5. FILTER, HEALTH TABS & SEARCH BAR ═══ -->
        <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-xs mb-5">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                <!-- Health Status Filter Pills -->
                <div class="flex items-center gap-1.5 flex-wrap">
                    <button
                        v-for="tab in statusTabs"
                        :key="tab.key"
                        type="button"
                        @click="statusFilter = tab.key"
                        class="px-3 py-1.5 rounded-xl text-xs font-extrabold transition inline-flex items-center gap-1.5 cursor-pointer border"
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

                <!-- Search & Sort -->
                <div class="flex items-center gap-2.5 flex-wrap sm:flex-nowrap">
                    <div class="relative flex-1 sm:w-64">
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari nama mitra, kode, router, IP..."
                            class="w-full text-xs bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl pl-8 pr-3 py-2 text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-indigo-500"
                        />
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>

                    <select
                        v-model="sortBy"
                        class="text-xs font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-slate-700 dark:text-slate-200"
                    >
                        <option value="traffic">Urut: Trafik Tertinggi</option>
                        <option value="severity">Urut: Gangguan Terdahulu</option>
                        <option value="sessions">Urut: Sesi Online Terbanyak</option>
                        <option value="name">Urut: Nama Mitra (A–Z)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- ═══ 6. PER-MITRA MODERN TELEMETRY CARDS ═══ -->
        <div v-if="filteredMitra.length" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
            <div
                v-for="m in filteredMitra"
                :key="m.id"
                class="relative overflow-hidden bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 shadow-xs hover:shadow-md transition-all duration-200 flex flex-col justify-between"
            >
                <div :class="['h-1.5 w-full', healthStripClass(m.health?.status)]"></div>

                <div class="p-5 flex-1">
                    <!-- Header: Mitra Identity + Health Score -->
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span :class="['w-2.5 h-2.5 rounded-full shrink-0', healthDotClass(m.health?.status)]"></span>
                                <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">{{ m.name }}</h3>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/60 dark:border-indigo-500/30">
                                    {{ m.mitra_type_label }}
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

                    <!-- Mini Dark Oscilloscope Sparkline + Live Bandwidth -->
                    <div class="bg-slate-950 rounded-xl p-3 border border-slate-800 mb-3.5 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Live Throughput</p>
                            <p class="text-lg font-black font-mono text-white tabular-nums mt-0.5">
                                {{ metric(m.total_mbps) }} <span class="text-[10px] font-sans font-bold text-slate-400">Mbps</span>
                            </p>
                            <div class="flex items-center gap-2 text-[10px] font-mono mt-0.5">
                                <span class="text-emerald-400">↓ {{ metric(m.rx_mbps) }}M</span>
                                <span class="text-sky-400">↑ {{ metric(m.tx_mbps) }}M</span>
                            </div>
                        </div>

                        <div class="w-36 h-12 shrink-0">
                            <svg v-if="(m.history || []).length" class="w-full h-full overflow-visible" viewBox="0 0 140 44" preserveAspectRatio="none">
                                <polyline
                                    :points="miniSparkPoints(m.history, 'rx')"
                                    fill="none"
                                    stroke="#34d399"
                                    stroke-width="2"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                                <polyline
                                    :points="miniSparkPoints(m.history, 'tx')"
                                    fill="none"
                                    stroke="#38bdf8"
                                    stroke-width="1.6"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                />
                                <circle
                                    v-if="(m.history || []).length"
                                    :cx="miniLastPoint(m.history, 'rx').x"
                                    :cy="miniLastPoint(m.history, 'rx').y"
                                    r="2.8"
                                    fill="#34d399"
                                />
                            </svg>
                            <div v-else class="w-full h-full flex items-center justify-end text-[10px] font-mono text-slate-500">
                                No traffic sample
                            </div>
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
                            <p class="text-xs font-black font-mono text-indigo-800 dark:text-indigo-200 mt-0.5">{{ m.ppp_online }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-violet-50/70 dark:bg-violet-500/10 border border-violet-200/60 dark:border-violet-500/20">
                            <p class="text-[9.5px] font-bold text-violet-600 dark:text-violet-300 uppercase">Hotspot</p>
                            <p class="text-xs font-black font-mono text-violet-800 dark:text-violet-200 mt-0.5">{{ m.hotspot_online }}</p>
                        </div>
                        <div class="p-2 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                            <p class="text-[9.5px] font-bold text-slate-400 uppercase">CPU Max</p>
                            <p class="text-xs font-black font-mono mt-0.5" :class="(m.max_cpu_load || 0) >= 85 ? 'text-rose-600' : 'text-slate-800 dark:text-slate-100'">
                                {{ m.max_cpu_load !== null ? `${m.max_cpu_load}%` : '—' }}
                            </p>
                        </div>
                    </div>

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
                            <span class="font-mono font-bold text-slate-600 dark:text-slate-300 shrink-0">
                                {{ r.total_mbps !== null ? `${r.total_mbps}M` : r.status_label }}
                            </span>
                        </div>
                        <p v-if="!(m.routers || []).length" class="text-[11px] text-center text-slate-400 py-1.5 bg-slate-50 dark:bg-slate-800/40 rounded-xl">
                            Belum ada NAS router terdaftar
                        </p>
                    </div>

                    <!-- Smart Alert Notes -->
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
                        Detail Router ({{ m.nas_total }})
                    </button>
                    <button
                        type="button"
                        @click="switchToMitraWorkspace(m.id)"
                        class="py-2 px-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold transition cursor-pointer shrink-0"
                    >
                        Buka Workspace →
                    </button>
                </div>
            </div>
        </div>

        <div v-else class="bg-white dark:bg-slate-900 rounded-2xl p-10 border border-slate-200/80 dark:border-slate-800 text-center">
            <p class="text-sm font-extrabold text-slate-700 dark:text-slate-200">Tidak ada Mitra yang cocok dengan filter saat ini</p>
            <p class="text-xs text-slate-400 mt-1">Ubah filter status atau kata kunci pencarian untuk menampilkan data Mitra.</p>
        </div>

        <!-- ═══ 7. DRILL-DOWN MODAL DETAIL ROUTER & SESI MITRA ═══ -->
        <div
            v-if="selectedMitraDetail"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/65 backdrop-blur-xs p-4"
            @click.self="selectedMitraDetailId = null"
        >
            <div class="bg-white dark:bg-slate-900 rounded-2xl max-w-4xl w-full max-h-[88vh] overflow-hidden border border-slate-200 dark:border-slate-800 shadow-2xl flex flex-col">
                <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <span :class="['w-3 h-3 rounded-full shrink-0', healthDotClass(selectedMitraDetail.health?.status)]"></span>
                        <div class="min-w-0">
                            <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">
                                Telemetri Router &amp; Koneksi — {{ selectedMitraDetail.name }}
                            </h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ selectedMitraDetail.mitra_type_label }} · Total Pelanggan: {{ selectedMitraDetail.customers_total }} ({{ selectedMitraDetail.customers_active }} Aktif, {{ selectedMitraDetail.customers_isolir }} Isolir) · Transfer Hari Ini: {{ metric(selectedMitraDetail.total_gb_today) }} GB
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="selectedMitraDetailId = null"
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
                                Live Total: {{ metric(selectedMitraDetail.total_mbps) }} Mbps (Peak {{ metric(selectedMitraDetail.peak_mbps_today) }} Mbps)
                            </span>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="probeSingleMitra(selectedMitraDetail.id)"
                                :disabled="isRefreshing"
                                class="px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-indigo-600 text-white text-xs font-bold cursor-pointer"
                            >
                                {{ isRefreshing ? 'Memindai...' : 'Probe Ulang Mitra Ini' }}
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

                    <div v-if="(selectedMitraDetail.routers || []).length" class="space-y-3">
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
                                            NAS IP: {{ r.ip || '-' }} · VPN: {{ r.vpn_ip || '-' }} · API Port: {{ r.api_port }}
                                            <span v-if="r.board"> · {{ r.board }} ({{ r.version || '-' }})</span>
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="px-2.5 py-1 rounded-xl text-[11px] font-extrabold self-start sm:self-auto"
                                    :class="r.status === 'online'
                                        ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/20 dark:text-emerald-300'
                                        : (r.status === 'radius_only' ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300' : 'bg-rose-100 text-rose-800 dark:bg-rose-500/20 dark:text-rose-300')"
                                >
                                    {{ r.status_label }}
                                </span>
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
                                    <p class="text-xs font-black font-mono text-slate-800 dark:text-slate-100">{{ r.ppp_online }} / {{ r.hotspot_online }}</p>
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

                            <div class="mt-2.5 flex items-center justify-between flex-wrap gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                                <span>
                                    Interface WAN: <strong class="font-mono text-slate-700 dark:text-slate-200">{{ r.interface || 'Auto / RADIUS' }}</strong>
                                    · Mode Backup: <strong class="uppercase text-slate-700 dark:text-slate-200">{{ r.local_backup_mode || 'radius' }}</strong>
                                </span>
                                <span v-if="r.error" class="text-rose-600 dark:text-rose-400 font-semibold">
                                    {{ r.error }}
                                </span>
                            </div>
                        </div>
                    </div>
                    <div v-else class="text-center py-8 text-xs text-slate-400">
                        Mitra ini belum menambahkan perangkat router NAS di Pengaturan / Jaringan.
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, shallowRef, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    initialSnapshot: {
        type: Object,
        default: () => ({
            summary: {},
            mitra: [],
            incidents: [],
        }),
    },
});

const snapshot = shallowRef({ ...props.initialSnapshot });
const isRefreshing = ref(false);
const lastUpdated = ref(props.initialSnapshot?.last_updated || new Date().toLocaleTimeString('id-ID'));
const selectedChartMitraId = ref('all');
const statusFilter = ref('all');
const searchQuery = ref('');
const sortBy = ref('traffic');
const selectedMitraDetailId = ref(null);
const isAlertBannerDismissed = ref(false);
const hoveredIndex = ref(null);

const pollOptions = [
    { label: 'Pause', value: 0 },
    { label: '5s', value: 5 },
    { label: '15s', value: 15 },
    { label: '30s', value: 30 },
    { label: '60s', value: 60 },
];
const pollInterval = ref(15);
const countdown = ref(15);
let pollTimer = null;
let abortController = null;

const summary = computed(() => snapshot.value.summary || {});
const mitraList = computed(() => snapshot.value.mitra || []);
const incidents = computed(() => snapshot.value.incidents || []);

const metric = (value) => (value === null || value === undefined ? '—' : value);
const formatNum = (val) => Number(val || 0).toLocaleString('id-ID');

// Active Oscilloscope Chart Source (Global or Focused Mitra)
const focusedChartMitra = computed(() => {
    if (selectedChartMitraId.value === 'all') return null;
    return mitraList.value.find((m) => String(m.id) === String(selectedChartMitraId.value)) || null;
});

const activeChartTitle = computed(() => focusedChartMitra.value ? focusedChartMitra.value.name : 'Gabungan Semua Mitra');
const activeChartStats = computed(() => focusedChartMitra.value || summary.value);
const activeHistory = computed(() => activeChartStats.value.history || []);

// SVG Oscilloscope Scale (600x130)
const chartMaxMbps = computed(() => {
    const vals = activeHistory.value.flatMap((h) => [Number(h.rx || 0), Number(h.tx || 0)]);
    const raw = Math.max(1, ...vals);
    return raw < 5 ? Number((Math.ceil(raw * 2) / 2).toFixed(1)) : Math.ceil(raw * 1.15);
});

const buildCoords = (key) => {
    const list = activeHistory.value;
    if (!list.length) return [];
    const maxVal = chartMaxMbps.value;
    const n = list.length;
    if (n === 1) {
        const y = 120 - (Math.min(maxVal, Number(list[0][key] || 0)) / maxVal) * 105;
        return [{ x: 20, y }, { x: 580, y }];
    }
    return list.map((item, idx) => ({
        x: (idx / (n - 1)) * 580 + 10,
        y: 120 - (Math.min(maxVal, Number(item[key] || 0)) / maxVal) * 105,
    }));
};

const rxCoords = computed(() => buildCoords('rx'));
const txCoords = computed(() => buildCoords('tx'));
const rxLinePoints = computed(() => rxCoords.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const txLinePoints = computed(() => txCoords.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));

const buildArea = (coords) => {
    if (!coords.length) return '';
    const line = coords.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
    const first = coords[0].x.toFixed(1);
    const last = coords[coords.length - 1].x.toFixed(1);
    return `${first},120 ${line} ${last},120`;
};
const rxAreaPoints = computed(() => buildArea(rxCoords.value));
const txAreaPoints = computed(() => buildArea(txCoords.value));

const latestX = computed(() => (rxCoords.value.length ? rxCoords.value[rxCoords.value.length - 1].x : 580));
const latestRxY = computed(() => (rxCoords.value.length ? rxCoords.value[rxCoords.value.length - 1].y : 120));
const latestTxY = computed(() => (txCoords.value.length ? txCoords.value[txCoords.value.length - 1].y : 120));

const hoveredPoint = computed(() => {
    if (hoveredIndex.value === null) return null;
    if (activeHistory.value.length === 1) return activeHistory.value[0];
    return activeHistory.value[hoveredIndex.value] || null;
});
const hoveredCoord = computed(() => {
    if (hoveredIndex.value === null) return null;
    return rxCoords.value[hoveredIndex.value] || null;
});

const hoverBandWidth = () => {
    const n = rxCoords.value.length;
    return n > 1 ? 600 / n : 600;
};
const hoverBandStart = (idx) => {
    const n = rxCoords.value.length;
    if (n <= 1) return 0;
    const w = 600 / n;
    return Math.max(0, (rxCoords.value[idx]?.x || 0) - w / 2);
};

// Ranked Mitra Bandwidth Bars
const rankedMitra = computed(() => {
    return [...mitraList.value].sort((a, b) => Number(b.total_mbps || -1) - Number(a.total_mbps || -1));
});
const maxMitraTraffic = computed(() => {
    const max = Math.max(1, ...mitraList.value.map((m) => Number(m.total_mbps || 0)));
    return max;
});
const barPercent = (mbps) => {
    const v = Number(mbps || 0);
    if (v <= 0) return 0;
    return Math.min(100, Math.max(2, (v / maxMitraTraffic.value) * 100));
};

// Mini Sparkline per Card
const miniSparkPoints = (history, key) => {
    if (!history || !history.length) return '';
    const maxVal = Math.max(1, ...history.flatMap((h) => [Number(h.rx || 0), Number(h.tx || 0)]));
    if (history.length === 1) {
        const y = 39 - (Math.min(maxVal, Number(history[0][key] || 0)) / maxVal) * 32;
        return `2,${y.toFixed(1)} 136,${y.toFixed(1)}`;
    }
    return history.map((item, idx) => {
        const x = (idx / (history.length - 1)) * 134 + 3;
        const y = 39 - (Math.min(maxVal, Number(item[key] || 0)) / maxVal) * 32;
        return `${x.toFixed(1)},${y.toFixed(1)}`;
    }).join(' ');
};
const miniLastPoint = (history, key) => {
    if (!history || !history.length) return { x: 136, y: 39 };
    const maxVal = Math.max(1, ...history.flatMap((h) => [Number(h.rx || 0), Number(h.tx || 0)]));
    const last = history[history.length - 1];
    return {
        x: history.length === 1 ? 136 : 137,
        y: Number((39 - (Math.min(maxVal, Number(last[key] || 0)) / maxVal) * 32).toFixed(1)),
    };
};

// Filter & Sort Mitra Cards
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
        if (statusFilter.value !== 'all' && m.health?.status !== statusFilter.value) {
            return false;
        }
        if (!q) return true;
        const routerMatch = (m.routers || []).some((r) =>
            (r.name && r.name.toLowerCase().includes(q)) ||
            (r.ip && r.ip.toLowerCase().includes(q)) ||
            (r.vpn_ip && r.vpn_ip.toLowerCase().includes(q))
        );
        return (
            (m.name && m.name.toLowerCase().includes(q)) ||
            (m.code && m.code.toLowerCase().includes(q)) ||
            (m.brand_name && m.brand_name.toLowerCase().includes(q)) ||
            routerMatch
        );
    });

    return [...list].sort((a, b) => {
        if (sortBy.value === 'severity') {
            return (severityRank[a.health?.status] ?? 9) - (severityRank[b.health?.status] ?? 9);
        }
        if (sortBy.value === 'sessions') {
            return Number(b.sessions_online || 0) - Number(a.sessions_online || 0);
        }
        if (sortBy.value === 'name') {
            return String(a.name || '').localeCompare(String(b.name || ''));
        }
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

// Styling helpers
const healthDotClass = (st) => {
    if (st === 'healthy') return 'bg-emerald-500 shadow-[0_0_8px_rgba(16,185,129,0.7)]';
    if (st === 'warning') return 'bg-amber-500 animate-pulse';
    if (st === 'critical') return 'bg-rose-500 animate-ping';
    return 'bg-slate-400';
};
const routerDotClass = (st) => {
    if (st === 'online') return 'bg-emerald-500';
    if (st === 'radius_only') return 'bg-amber-500';
    return 'bg-rose-500';
};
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

// Polling & API Fetch
const fetchSnapshot = async (forceRefresh = false, onlyCompanyId = null) => {
    if (abortController) {
        abortController.abort();
    }
    abortController = new AbortController();
    isRefreshing.value = true;

    try {
        const params = {};
        if (forceRefresh) params._refresh = 1;
        if (onlyCompanyId) params.company_id = onlyCompanyId;

        const { data } = await axios.get('/mitra-monitoring/api', {
            params,
            signal: abortController.signal,
        });
        if (data && data.summary) {
            snapshot.value = data;
            lastUpdated.value = data.last_updated || new Date().toLocaleTimeString('id-ID');
        }
    } catch (err) {
        if (err?.name !== 'CanceledError' && err?.code !== 'ERR_CANCELED') {
            console.error('Gagal memperbarui Monitor Koneksi Mitra:', err);
        }
    } finally {
        isRefreshing.value = false;
        countdown.value = pollInterval.value;
    }
};

const probeSingleMitra = (companyId) => fetchSnapshot(true, companyId);

const setPollInterval = (sec) => {
    pollInterval.value = sec;
    countdown.value = sec;
};

const switchToMitraWorkspace = (companyId) => {
    router.post(`/settings/companies/switch/${companyId}`);
};

watch(selectedChartMitraId, () => {
    hoveredIndex.value = null;
});

onMounted(() => {
    pollTimer = setInterval(() => {
        if (pollInterval.value <= 0 || isRefreshing.value) return;
        countdown.value -= 1;
        if (countdown.value <= 0) {
            fetchSnapshot(false);
        }
    }, 1000);
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
    if (abortController) abortController.abort();
});
</script>
