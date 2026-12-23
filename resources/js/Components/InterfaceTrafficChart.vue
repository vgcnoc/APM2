<template>
    <div :class="isFullscreen ? 'fixed inset-0 z-[90] bg-slate-950/75 backdrop-blur-sm p-3 sm:p-6 flex items-center justify-center' : ''">
        <div
            :class="[
                'relative bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 shadow-xs transition-all duration-200 overflow-hidden flex flex-col',
                isFullscreen ? 'w-full max-w-6xl max-h-[92vh] p-5 sm:p-6 shadow-2xl' : 'p-4'
            ]"
        >
            <!-- Top Accent Bar -->
            <div class="absolute top-0 inset-x-0 h-[3px] bg-gradient-to-r from-orange-400 via-amber-400 to-purple-500"></div>

            <!-- ═══ HEADER & ENTERPRISE CONTROLS (Interface Toolbar) ═══ -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 pb-3 mb-2 border-b border-slate-100 dark:border-slate-800/80">
                <!-- Left: Interface Title & Live Readout -->
                <div class="flex items-center gap-2.5 min-w-0 flex-wrap">
                    <span class="text-sm font-extrabold text-slate-700 dark:text-slate-100 tracking-tight truncate">
                        {{ title }}
                    </span>
                    <span
                        v-if="dataAvailable"
                        class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                        LIVE
                    </span>
                    <span
                        v-else
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400"
                    >
                        NO SIGNAL
                    </span>

                    <div class="hidden xl:flex items-center gap-2 text-[11px] font-mono pl-1">
                        <span class="text-orange-600 dark:text-orange-400 font-bold">
                            In: {{ formatReadout(activeRxValue) }}
                        </span>
                        <span class="text-slate-300 dark:text-slate-600">|</span>
                        <span class="text-purple-600 dark:text-purple-400 font-bold">
                            Out: {{ formatReadout(activeTxValue) }}
                        </span>
                    </div>
                </div>

                <!-- Right: Interactive Dropdown Controls & Icons -->
                <div class="flex items-center gap-1.5 flex-wrap">
                    <!-- Refresh -->
                    <button
                        type="button"
                        @click="$emit('refresh')"
                        :disabled="refreshing"
                        class="w-7 h-7 rounded-lg bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 border border-slate-200/90 dark:border-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center transition cursor-pointer disabled:opacity-50"
                        title="Refresh telemetry grafik sekarang"
                    >
                        <svg :class="['w-3.5 h-3.5', refreshing ? 'animate-spin text-indigo-600 dark:text-indigo-400' : '']" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                    </button>

                    <!-- Scale: Linear / Log -->
                    <select
                        v-model="scaleMode"
                        class="text-[11px] font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200/90 dark:border-slate-700 rounded-lg py-1 pl-2 pr-6 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-orange-400/30 focus:border-orange-400 cursor-pointer"
                        title="Skala sumbu vertikal grafik"
                    >
                        <option value="linear">Linear</option>
                        <option value="log">Logarithmic</option>
                    </select>

                    <!-- View / Direction -->
                    <select
                        v-model="directionMode"
                        class="text-[11px] font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200/90 dark:border-slate-700 rounded-lg py-1 pl-2 pr-6 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-orange-400/30 focus:border-orange-400 cursor-pointer"
                        title="Mode tampilan Ingress (Download) & Egress (Upload)"
                    >
                        <option value="stacked">Stacked (In + Out)</option>
                        <option value="overlay">Overlay</option>
                        <option value="mirror">Mirror (±)</option>
                        <option value="inbound">Inbound Only</option>
                        <option value="outbound">Outbound Only</option>
                    </select>

                    <!-- Units -->
                    <select
                        v-model="unitMode"
                        class="text-[11px] font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200/90 dark:border-slate-700 rounded-lg py-1 pl-2 pr-6 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-orange-400/30 focus:border-orange-400 cursor-pointer"
                        title="Satuan pengukuran throughput"
                    >
                        <option value="auto">Auto (Mbps/Gbps)</option>
                        <option value="bits">Bits (bps)</option>
                        <option value="mbps">Mbps</option>
                        <option value="bytes">Bytes (MB/s)</option>
                    </select>

                    <!-- Timeframe -->
                    <select
                        v-if="hasTimeframes"
                        :value="timeframe"
                        @change="$emit('update:timeframe', $event.target.value)"
                        class="text-[11px] font-bold bg-slate-50 dark:bg-slate-800 border border-slate-200/90 dark:border-slate-700 rounded-lg py-1 pl-2 pr-6 text-slate-700 dark:text-slate-200 focus:ring-2 focus:ring-orange-400/30 focus:border-orange-400 cursor-pointer"
                        title="Rentang waktu pengukuran RRD"
                    >
                        <option value="live">Live (Detik)</option>
                        <option value="24h">24 Jam (5m)</option>
                        <option value="7d">7 Hari (1j)</option>
                        <option value="30d">30 Hari (1h)</option>
                    </select>

                    <!-- P95 Pin Toggle -->
                    <button
                        type="button"
                        @click="showP95 = !showP95"
                        class="w-7 h-7 rounded-lg border flex items-center justify-center transition cursor-pointer"
                        :class="showP95
                            ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 border-amber-300 dark:border-amber-500/40'
                            : 'bg-slate-50 dark:bg-slate-800 text-slate-400 border-slate-200/90 dark:border-slate-700 hover:text-slate-600'"
                        title="Tampilkan / sembunyikan garis referensi 95th Percentile"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                        </svg>
                    </button>

                    <!-- Fullscreen Toggle -->
                    <button
                        type="button"
                        @click="isFullscreen = !isFullscreen"
                        class="w-7 h-7 rounded-lg bg-slate-50 dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 border border-slate-200/90 dark:border-slate-700 text-slate-600 dark:text-slate-300 flex items-center justify-center transition cursor-pointer"
                        :title="isFullscreen ? 'Keluar layar penuh' : 'Perbesar grafik (Layar Penuh)'"
                    >
                        <svg v-if="!isFullscreen" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                        </svg>
                        <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- ═══ CHART CANVAS BODY (Rotated Y-Axis + Layered SVG + Floating Tooltip) ═══ -->
            <div v-if="cleanSeries.length" class="relative select-none" :class="isFullscreen ? 'flex-1 min-h-[340px]' : ''">
                <div class="relative flex items-stretch" :style="{ height: isFullscreen ? '380px' : `${heightPx}px` }">
                    <!-- Rotated Y-Axis Title -->
                    <div class="w-5 shrink-0 flex items-center justify-center pointer-events-none">
                        <span class="-rotate-90 whitespace-nowrap text-[10.5px] font-semibold text-slate-500 dark:text-slate-400 tracking-wide">
                            {{ yAxisTitle }}
                        </span>
                    </div>

                    <!-- Numeric Y-Axis Tick Labels -->
                    <div class="w-[4.6rem] sm:w-20 shrink-0 flex flex-col justify-between text-[10px] font-mono font-semibold text-slate-500 dark:text-slate-400 text-right pr-2 py-1 pointer-events-none tabular-nums">
                        <template v-if="directionMode === 'mirror'">
                            <span class="text-orange-600 dark:text-orange-400">+{{ formatAxisTick(yMaxMbps) }}</span>
                            <span>{{ formatAxisTick(0) }}</span>
                            <span class="text-purple-600 dark:text-purple-400">-{{ formatAxisTick(yMaxMbps) }}</span>
                        </template>
                        <template v-else>
                            <span>{{ formatAxisTick(yMaxMbps) }}</span>
                            <span>{{ formatAxisTick(midTickValue) }}</span>
                            <span>0</span>
                        </template>
                    </div>

                    <!-- SVG Plot Box -->
                    <div class="relative flex-1 min-w-0">
                        <svg
                            ref="svgRef"
                            class="w-full h-full overflow-visible cursor-crosshair"
                            viewBox="0 0 720 180"
                            preserveAspectRatio="none"
                            @mouseleave="hoveredIndex = null"
                        >
                            <defs>
                                <!-- Ingress / Inbound Coral-Orange Gradient -->
                                <linearGradient :id="`ingressGrad-${uid}`" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#fb923c" stop-opacity="0.78" />
                                    <stop offset="75%" stop-color="#f97316" stop-opacity="0.58" />
                                    <stop offset="100%" stop-color="#fdba74" stop-opacity="0.28" />
                                </linearGradient>
                                <!-- Egress / Outbound Orchid-Purple Gradient -->
                                <linearGradient :id="`egressGrad-${uid}`" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#a855f7" stop-opacity="0.78" />
                                    <stop offset="80%" stop-color="#9333ea" stop-opacity="0.62" />
                                    <stop offset="100%" stop-color="#c084fc" stop-opacity="0.40" />
                                </linearGradient>
                                <linearGradient :id="`egressMirrorGrad-${uid}`" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stop-color="#c084fc" stop-opacity="0.28" />
                                    <stop offset="100%" stop-color="#9333ea" stop-opacity="0.76" />
                                </linearGradient>
                            </defs>

                            <!-- Horizontal Grid Lines -->
                            <line x1="0" y1="12" x2="720" y2="12" class="stroke-slate-200 dark:stroke-slate-800" stroke-width="1" />
                            <line x1="0" y1="51" x2="720" y2="51" class="stroke-slate-100 dark:stroke-slate-800/70" stroke-width="1" stroke-dasharray="3,3" />
                            <line x1="0" y1="90" x2="720" y2="90" :class="directionMode === 'mirror' ? 'stroke-slate-300 dark:stroke-slate-700' : 'stroke-slate-200 dark:stroke-slate-800'" :stroke-width="directionMode === 'mirror' ? 1.2 : 1" />
                            <line v-if="directionMode !== 'mirror'" x1="0" y1="129" x2="720" y2="129" class="stroke-slate-100 dark:stroke-slate-800/70" stroke-width="1" stroke-dasharray="3,3" />
                            <line x1="0" y1="168" x2="720" y2="168" :class="directionMode === 'mirror' ? 'stroke-slate-200 dark:stroke-slate-800' : 'stroke-slate-300 dark:stroke-slate-700'" stroke-width="1.2" />

                            <!-- Vertical Grid Lines -->
                            <line
                                v-for="(vx, vIdx) in verticalGridXs"
                                :key="`vgrid-${vIdx}`"
                                :x1="vx"
                                y1="12"
                                :x2="vx"
                                y2="168"
                                class="stroke-slate-200/80 dark:stroke-slate-800/80"
                                stroke-width="1"
                            />

                            <!-- INGRESS (Inbound / Download Rx) Layer -->
                            <template v-if="showInbound">
                                <polygon :points="ingressAreaPoints" :fill="`url(#ingressGrad-${uid})`" />
                                <polyline
                                    :points="ingressTopLinePoints"
                                    fill="none"
                                    stroke="#f97316"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :stroke-dasharray="cleanSeries.length === 1 ? '6,4' : undefined"
                                />
                            </template>

                            <!-- EGRESS (Outbound / Upload Tx) Layer -->
                            <template v-if="showOutbound">
                                <polygon
                                    :points="egressAreaPoints"
                                    :fill="directionMode === 'mirror' ? `url(#egressMirrorGrad-${uid})` : `url(#egressGrad-${uid})`"
                                />
                                <polyline
                                    :points="egressLinePoints"
                                    fill="none"
                                    stroke="#9333ea"
                                    stroke-width="1.7"
                                    stroke-linecap="round"
                                    stroke-linejoin="round"
                                    :stroke-dasharray="cleanSeries.length === 1 ? '6,4' : undefined"
                                />
                            </template>

                            <!-- 95th Percentile Reference Line -->
                            <line
                                v-if="showP95 && p95Y !== null"
                                x1="0"
                                :y1="p95Y"
                                x2="720"
                                :y2="p95Y"
                                stroke="#f59e0b"
                                stroke-width="1.4"
                                stroke-dasharray="5,4"
                            />

                            <!-- Capacity SLA Reference Line -->
                            <line
                                v-if="capacityY !== null"
                                x1="0"
                                :y1="capacityY"
                                x2="720"
                                :y2="capacityY"
                                stroke="#ef4444"
                                stroke-width="1.2"
                                stroke-dasharray="3,3"
                                opacity="0.85"
                            />

                            <!-- Hover Vertical Guideline & Ring Markers -->
                            <template v-if="hoveredPoint && hoveredCoordX !== null">
                                <line
                                    :x1="hoveredCoordX"
                                    y1="10"
                                    :x2="hoveredCoordX"
                                    y2="168"
                                    stroke="#64748b"
                                    stroke-width="1.2"
                                    stroke-dasharray="3,3"
                                />
                                <circle
                                    v-if="showInbound && hoveredIngressY !== null"
                                    :cx="hoveredCoordX"
                                    :cy="hoveredIngressY"
                                    r="4.2"
                                    fill="#f97316"
                                    stroke="#ffffff"
                                    stroke-width="1.8"
                                />
                                <circle
                                    v-if="showOutbound && hoveredEgressY !== null"
                                    :cx="hoveredCoordX"
                                    :cy="hoveredEgressY"
                                    r="4"
                                    fill="#9333ea"
                                    stroke="#ffffff"
                                    stroke-width="1.8"
                                />
                            </template>

                            <!-- Live End-Point Pulse Dots -->
                            <circle
                                v-if="showInbound && latestIngressPoint"
                                :cx="latestIngressPoint.x"
                                :cy="latestIngressPoint.y"
                                r="3.6"
                                fill="#f97316"
                                stroke="#ffffff"
                                stroke-width="1.5"
                                class="animate-pulse"
                            />
                            <circle
                                v-if="showOutbound && latestEgressPoint"
                                :cx="latestEgressPoint.x"
                                :cy="latestEgressPoint.y"
                                r="3.2"
                                fill="#9333ea"
                                stroke="#ffffff"
                                stroke-width="1.4"
                            />

                            <!-- Wide Invisible Scrub Zones -->
                            <rect
                                v-for="(_, idx) in cleanSeries"
                                :key="`scrub-${idx}`"
                                :x="scrubBandX(idx)"
                                y="0"
                                :width="scrubBandW"
                                height="180"
                                fill="transparent"
                                @mouseenter="hoveredIndex = idx"
                                @touchstart.passive="hoveredIndex = idx"
                            />
                        </svg>

                        <!-- Smart Floating Glass Tooltip -->
                        <div
                            v-if="hoveredPoint && hoveredCoordX !== null"
                            class="absolute top-2 z-20 pointer-events-none px-3 py-2 rounded-xl bg-slate-900/95 dark:bg-slate-950/95 text-white shadow-xl border border-slate-700/80 text-[11px] font-mono backdrop-blur-md min-w-[175px]"
                            :style="tooltipPositionStyle"
                        >
                            <div class="flex items-center justify-between gap-3 border-b border-slate-700/80 pb-1 mb-1">
                                <span class="text-slate-300 font-bold">{{ hoveredPoint.time }}</span>
                                <span class="text-amber-300 font-extrabold">{{ formatReadout((hoveredPoint.rx || 0) + (hoveredPoint.tx || 0)) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3 text-orange-300">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-xs bg-orange-400"></span>
                                    Ingress (Rx)
                                </span>
                                <strong class="text-white">{{ formatReadout(hoveredPoint.rx) }}</strong>
                            </div>
                            <div class="flex items-center justify-between gap-3 text-purple-300 mt-0.5">
                                <span class="inline-flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-xs bg-purple-400"></span>
                                    Egress (Tx)
                                </span>
                                <strong class="text-white">{{ formatReadout(hoveredPoint.tx) }}</strong>
                            </div>
                            <div v-if="capacityMbps > 0" class="flex items-center justify-between gap-3 text-slate-400 mt-1 pt-1 border-t border-slate-800 text-[10px]">
                                <span>Utilisasi ({{ capacityMbps }}M)</span>
                                <span>{{ ((((hoveredPoint.rx || 0) + (hoveredPoint.tx || 0)) / capacityMbps) * 100).toFixed(1) }}%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Time Axis Labels -->
                <div class="flex items-center justify-between text-[10.5px] font-mono text-slate-500 dark:text-slate-400 mt-1.5 pl-[5.85rem] sm:pl-[6.25rem] pr-1">
                    <span v-for="(lbl, idx) in xAxisTicks" :key="`xt-${idx}`">{{ lbl }}</span>
                </div>
            </div>

            <!-- Empty State -->
            <div v-else class="flex flex-col items-center justify-center text-center py-10 px-4 text-xs text-slate-400 border border-dashed border-slate-200 dark:border-slate-800 rounded-xl my-2">
                <p class="font-bold text-slate-600 dark:text-slate-300 mb-1">Belum ada sampel trafik terukur</p>
                <p class="text-[11px] max-w-md">
                    Menunggu sampel dari MikroTik RouterOS API atau RADIUS accounting. Klik tombol refresh di kanan atas untuk probe manual.
                </p>
            </div>

            <!-- ═══ BOTTOM INTERACTIVE LEGEND & SUMMARY STRIP ═══ -->
            <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between flex-wrap gap-2 text-xs">
                <div class="flex items-center gap-4 flex-wrap mx-auto sm:mx-0">
                    <button
                        type="button"
                        @click="toggleLegend('outbound')"
                        class="inline-flex items-center gap-1.5 font-bold transition cursor-pointer"
                        :class="showOutbound ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400 line-through opacity-60'"
                    >
                        <span class="w-3 h-3 rounded-[3px] bg-purple-500 border border-purple-700/60 inline-block shadow-2xs"></span>
                        <span>{{ egressLegendLabel }}</span>
                    </button>

                    <button
                        type="button"
                        @click="toggleLegend('inbound')"
                        class="inline-flex items-center gap-1.5 font-bold transition cursor-pointer"
                        :class="showInbound ? 'text-slate-700 dark:text-slate-200' : 'text-slate-400 line-through opacity-60'"
                    >
                        <span class="w-3 h-3 rounded-[3px] bg-orange-400 border border-orange-600/60 inline-block shadow-2xs"></span>
                        <span>{{ ingressLegendLabel }}</span>
                    </button>

                    <span
                        v-if="showP95 && effectiveP95Mbps !== null"
                        class="inline-flex items-center gap-1.5 text-[11px] font-mono font-bold text-amber-600 dark:text-amber-400"
                    >
                        <span class="w-4 border-t-2 border-dashed border-amber-500 inline-block"></span>
                        95th %ile: {{ formatReadout(effectiveP95Mbps) }}
                    </span>
                </div>

                <div class="text-[10.5px] font-mono text-slate-400 flex items-center gap-2 ml-auto">
                    <span>{{ cleanSeries.length }} sampel</span>
                    <span v-if="cleanSeries.length === 1 && pollHint" class="text-amber-600 dark:text-amber-400">· {{ pollHint }}</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
    title: { type: String, default: 'Interface' },
    series: { type: Array, default: () => [] },
    mrtg: { type: Object, default: null },
    timeframe: { type: String, default: 'live' },
    currentRxMbps: { type: Number, default: null },
    currentTxMbps: { type: Number, default: null },
    dataAvailable: { type: Boolean, default: true },
    capacityMbps: { type: Number, default: 0 },
    heightPx: { type: Number, default: 195 },
    refreshing: { type: Boolean, default: false },
    pollHint: { type: String, default: '' },
    defaultUnit: { type: String, default: 'auto' },
});

defineEmits(['refresh', 'update:timeframe']);

const uid = Math.random().toString(36).slice(2, 8);
const scaleMode = ref('linear'); // 'linear' | 'log'
const directionMode = ref('stacked'); // 'stacked' | 'overlay' | 'mirror' | 'inbound' | 'outbound'
const unitMode = ref(props.defaultUnit || 'auto'); // 'auto' | 'bits' | 'mbps' | 'bytes'
const showP95 = ref(true);
const isFullscreen = ref(false);
const hoveredIndex = ref(null);

watch([() => props.title, () => props.timeframe], () => {
    hoveredIndex.value = null;
});

const hasTimeframes = computed(() => Boolean(props.mrtg && (props.mrtg['24h'] || props.mrtg['7d'] || props.mrtg['30d'])));

const cleanSeries = computed(() => {
    const raw = Array.isArray(props.series) ? props.series : [];
    return raw
        .filter((pt) => pt && typeof pt === 'object')
        .map((pt) => ({
            time: String(pt.time ?? ''),
            timestamp: Number(pt.timestamp || 0),
            rx: Math.max(0, Number.isFinite(Number(pt.rx)) ? Number(pt.rx) : 0),
            tx: Math.max(0, Number.isFinite(Number(pt.tx)) ? Number(pt.tx) : 0),
            rx_max: Math.max(0, Number.isFinite(Number(pt.rx_max)) ? Number(pt.rx_max) : Number(pt.rx || 0)),
            tx_max: Math.max(0, Number.isFinite(Number(pt.tx_max)) ? Number(pt.tx_max) : Number(pt.tx || 0)),
        }));
});

const showInbound = computed(() => directionMode.value !== 'outbound');
const showOutbound = computed(() => directionMode.value !== 'inbound');

const toggleLegend = (dir) => {
    if (dir === 'inbound') {
        directionMode.value = directionMode.value === 'outbound' ? 'stacked' : 'outbound';
    } else {
        directionMode.value = directionMode.value === 'inbound' ? 'stacked' : 'inbound';
    }
};

// Unit labels & formatters
const yAxisTitle = computed(() => {
    if (unitMode.value === 'bits') return 'Throughput (bps)';
    if (unitMode.value === 'bytes') return 'Throughput (MB/s)';
    if (unitMode.value === 'mbps') return 'Throughput (Mbps)';
    return 'Throughput (Mbps / Gbps)';
});

const ingressLegendLabel = computed(() => {
    if (unitMode.value === 'bits') return 'Ingress Bits/Sec (Rx)';
    if (unitMode.value === 'bytes') return 'Ingress MB/Sec (Rx)';
    return 'Ingress Download (Rx)';
});

const egressLegendLabel = computed(() => {
    if (unitMode.value === 'bits') return 'Egress Bits/Sec (Tx)';
    if (unitMode.value === 'bytes') return 'Egress MB/Sec (Tx)';
    return 'Egress Upload (Tx)';
});

const formatReadout = (mbpsVal) => {
    if (mbpsVal === null || mbpsVal === undefined || !Number.isFinite(Number(mbpsVal))) return '—';
    const v = Math.max(0, Number(mbpsVal));
    if (unitMode.value === 'bits') {
        return `${Math.round(v * 1_000_000).toLocaleString('en-US')} bps`;
    }
    if (unitMode.value === 'bytes') {
        return `${(v / 8).toFixed(2)} MB/s`;
    }
    if (unitMode.value === 'auto' && v >= 1000) {
        return `${(v / 1000).toFixed(2)} Gbps`;
    }
    return `${v.toFixed(2)} Mbps`;
};

const formatAxisTick = (mbpsVal) => {
    const v = Math.max(0, Number(mbpsVal || 0));
    if (v === 0) return '0';
    if (unitMode.value === 'bits') {
        return Math.round(v * 1_000_000).toLocaleString('en-US');
    }
    if (unitMode.value === 'bytes') {
        const mbs = v / 8;
        return mbs >= 100 ? `${Math.round(mbs)} MB/s` : `${mbs.toFixed(1)} MB/s`;
    }
    if (unitMode.value === 'auto' && v >= 1000) {
        return `${(v / 1000).toFixed(2)}G`;
    }
    return v >= 100 ? `${Math.round(v)}M` : `${v.toFixed(v < 10 ? 1 : 0)}M`;
};

// Active header KPI readout (follows hover point smoothly)
const hoveredPoint = computed(() => {
    if (hoveredIndex.value === null) return null;
    return cleanSeries.value[hoveredIndex.value] || null;
});

const activeRxValue = computed(() => {
    if (hoveredPoint.value) return hoveredPoint.value.rx;
    if (props.currentRxMbps !== null && props.currentRxMbps !== undefined) return props.currentRxMbps;
    const last = cleanSeries.value[cleanSeries.value.length - 1];
    return last ? last.rx : null;
});

const activeTxValue = computed(() => {
    if (hoveredPoint.value) return hoveredPoint.value.tx;
    if (props.currentTxMbps !== null && props.currentTxMbps !== undefined) return props.currentTxMbps;
    const last = cleanSeries.value[cleanSeries.value.length - 1];
    return last ? last.tx : null;
});

// 95th percentile (Total stacked when stacked, else Inbound Rx)
const effectiveP95Mbps = computed(() => {
    const tfStats = props.mrtg?.[props.timeframe]?.stats;
    if (directionMode.value === 'outbound') {
        if (tfStats?.tx?.p95 !== null && tfStats?.tx?.p95 !== undefined) return Number(tfStats.tx.p95);
    } else if (directionMode.value === 'stacked') {
        if (tfStats?.total?.p95 !== null && tfStats?.total?.p95 !== undefined) return Number(tfStats.total.p95);
    } else if (tfStats?.rx?.p95 !== null && tfStats?.rx?.p95 !== undefined) {
        return Number(tfStats.rx.p95);
    }
    if (!cleanSeries.value.length) return null;
    const vals = cleanSeries.value.map((p) => {
        if (directionMode.value === 'outbound') return p.tx;
        if (directionMode.value === 'stacked') return p.rx + p.tx;
        return p.rx;
    }).sort((a, b) => a - b);
    const idx = Math.min(vals.length - 1, Math.max(0, Math.ceil(vals.length * 0.95) - 1));
    return Number(vals[idx].toFixed(2));
});

// Y-Axis Maximum with nice rounding
const yMaxMbps = computed(() => {
    const vals = cleanSeries.value.map((p) => {
        if (directionMode.value === 'stacked') return p.rx + p.tx;
        if (directionMode.value === 'inbound') return p.rx;
        if (directionMode.value === 'outbound') return p.tx;
        return Math.max(p.rx, p.tx);
    });
    if (showP95.value && effectiveP95Mbps.value !== null) {
        vals.push(effectiveP95Mbps.value);
    }
    if (props.capacityMbps > 0 && directionMode.value !== 'mirror') {
        vals.push(props.capacityMbps * 0.25);
    }
    const peak = Math.max(1, ...vals);
    const target = peak * 1.15;
    if (target <= 5) return Math.ceil(target * 2) / 2;
    if (target <= 50) return Math.ceil(target / 5) * 5;
    if (target <= 250) return Math.ceil(target / 25) * 25;
    if (target <= 1000) return Math.ceil(target / 100) * 100;
    return Math.ceil(target / 250) * 250;
});

const midTickValue = computed(() => {
    if (scaleMode.value === 'log') {
        return Math.max(0, Math.pow(10, Math.log10(yMaxMbps.value + 1) / 2) - 1);
    }
    return yMaxMbps.value * 0.5;
});

// Coordinate mapping (Plot box: x in [4..716], top y=12, bottom y=168, mirror center y=90)
const baselineY = computed(() => (directionMode.value === 'mirror' ? 90 : 168));

const normalizeVal = (val) => {
    const v = Math.max(0, Number(val || 0));
    const max = Math.max(0.001, yMaxMbps.value);
    if (scaleMode.value === 'log') {
        return Math.min(1, Math.log10(1 + v) / Math.log10(1 + max));
    }
    return Math.min(1, v / max);
};

const valToY = (val, isMirrorLower = false) => {
    const norm = normalizeVal(val);
    if (directionMode.value === 'mirror') {
        const halfSpan = 76; // 90 - 14
        return isMirrorLower ? 90 + norm * halfSpan : 90 - norm * halfSpan;
    }
    const fullSpan = 154; // 168 - 14
    return 168 - norm * fullSpan;
};

const xPositions = computed(() => {
    const n = cleanSeries.value.length;
    if (n === 0) return [];
    if (n === 1) return [4, 716];
    return cleanSeries.value.map((_, idx) => 4 + (idx / (n - 1)) * 712);
});

const plotSeries = computed(() => {
    const list = cleanSeries.value;
    if (!list.length) return [];
    if (list.length === 1) {
        return [list[0], list[0]];
    }
    return list;
});

const egressCoords = computed(() => {
    return plotSeries.value.map((pt, idx) => ({
        x: xPositions.value[idx] ?? 4,
        y: valToY(pt.tx, directionMode.value === 'mirror'),
    }));
});

const ingressTopCoords = computed(() => {
    return plotSeries.value.map((pt, idx) => {
        const val = directionMode.value === 'stacked' && showOutbound.value ? pt.tx + pt.rx : pt.rx;
        return {
            x: xPositions.value[idx] ?? 4,
            y: valToY(val, false),
        };
    });
});

const egressLinePoints = computed(() => egressCoords.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const egressAreaPoints = computed(() => {
    if (!egressCoords.value.length) return '';
    const firstX = egressCoords.value[0].x.toFixed(1);
    const lastX = egressCoords.value[egressCoords.value.length - 1].x.toFixed(1);
    return `${firstX},${baselineY.value} ${egressLinePoints.value} ${lastX},${baselineY.value}`;
});

const ingressTopLinePoints = computed(() => ingressTopCoords.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' '));
const ingressAreaPoints = computed(() => {
    if (!ingressTopCoords.value.length) return '';
    if (directionMode.value === 'stacked' && showOutbound.value && egressCoords.value.length) {
        // Upper curve (Tx+Rx) forward, lower curve (Tx) in reverse for crisp zero-overlap stacking
        const upper = ingressTopCoords.value.map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
        const lower = [...egressCoords.value].reverse().map((p) => `${p.x.toFixed(1)},${p.y.toFixed(1)}`).join(' ');
        return `${upper} ${lower}`;
    }
    const firstX = ingressTopCoords.value[0].x.toFixed(1);
    const lastX = ingressTopCoords.value[ingressTopCoords.value.length - 1].x.toFixed(1);
    return `${firstX},${baselineY.value} ${ingressTopLinePoints.value} ${lastX},${baselineY.value}`;
});

const p95Y = computed(() => {
    if (effectiveP95Mbps.value === null || !cleanSeries.value.length) return null;
    return valToY(effectiveP95Mbps.value, directionMode.value === 'outbound' && directionMode.value === 'mirror');
});

const capacityY = computed(() => {
    if (!props.capacityMbps || props.capacityMbps > yMaxMbps.value || directionMode.value === 'mirror') return null;
    return valToY(props.capacityMbps, false);
});

const latestIngressPoint = computed(() => {
    if (!ingressTopCoords.value.length) return null;
    return ingressTopCoords.value[ingressTopCoords.value.length - 1];
});

const latestEgressPoint = computed(() => {
    if (!egressCoords.value.length) return null;
    return egressCoords.value[egressCoords.value.length - 1];
});

// Hover markers & tooltip alignment
const hoveredCoordX = computed(() => {
    if (hoveredIndex.value === null || !xPositions.value.length) return null;
    return cleanSeries.value.length === 1 ? 716 : (xPositions.value[hoveredIndex.value] ?? null);
});
const hoveredIngressY = computed(() => {
    if (hoveredIndex.value === null || !ingressTopCoords.value.length) return null;
    const idx = cleanSeries.value.length === 1 ? 0 : hoveredIndex.value;
    return ingressTopCoords.value[idx]?.y ?? null;
});
const hoveredEgressY = computed(() => {
    if (hoveredIndex.value === null || !egressCoords.value.length) return null;
    const idx = cleanSeries.value.length === 1 ? 0 : hoveredIndex.value;
    return egressCoords.value[idx]?.y ?? null;
});

const scrubBandW = computed(() => {
    const count = cleanSeries.value.length;
    return count > 1 ? 720 / count : 720;
});
const scrubBandX = (idx) => {
    if (cleanSeries.value.length <= 1) return 0;
    return Math.max(0, (xPositions.value[idx] ?? 0) - scrubBandW.value / 2);
};

const tooltipPositionStyle = computed(() => {
    if (hoveredCoordX.value === null) return {};
    const pct = (hoveredCoordX.value / 720) * 100;
    if (pct > 62) {
        return { right: `${Math.max(2, 100 - pct + 2)}%` };
    }
    return { left: `${Math.min(72, Math.max(2, pct + 2))}%` };
});

// Grid & X-axis labels (up to 9 cleanly spaced ticks)
const verticalGridXs = computed(() => [120, 240, 360, 480, 600]);
const xAxisTicks = computed(() => {
    const list = cleanSeries.value;
    if (!list.length) return [];
    if (list.length <= 8) return list.map((i) => i.time);
    const out = [];
    const step = (list.length - 1) / 7;
    for (let i = 0; i < 8; i++) {
        out.push(list[Math.round(i * step)].time);
    }
    return out;
});
</script>
