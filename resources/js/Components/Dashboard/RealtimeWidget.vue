<template>
    <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-sm border border-slate-200/80 dark:border-slate-800 p-5 md:p-6 transition-all duration-200 hover:shadow-md relative overflow-hidden flex flex-col justify-between">
        <div class="absolute top-0 inset-x-0 h-1.5 bg-gradient-to-r from-indigo-500 via-violet-500 to-cyan-400"></div>
        <!-- Card Header -->
        <div class="flex items-center justify-between mb-5">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-200/70 dark:border-indigo-500/30 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Realtime Koneksi &amp; Billing</h3>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500 font-medium">Monitoring aktivitas sesi user &amp; status tagihan live</p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[10px] font-extrabold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-ping"></span>
                    <span>LIVE</span>
                </span>
                <button
                    @click="onRefreshClick"
                    :disabled="isLoading"
                    class="p-1.5 rounded-xl border border-slate-200/80 dark:border-slate-700 text-slate-500 hover:text-indigo-600 dark:hover:text-indigo-300 hover:bg-slate-50 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                    title="Refresh Data Realtime"
                >
                    <svg class="w-4 h-4" :class="{ 'animate-spin text-indigo-600': isLoading }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                </button>
            </div>
        </div>

        <div class="space-y-5">
            <!-- ═══ ROW 1: Real Online ═══ -->
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold text-slate-400 dark:text-slate-400 tracking-wider uppercase">Real Online</p>
                        <p class="text-2xl font-black text-slate-900 dark:text-white tracking-tight mt-0.5 tabular-nums">
                            {{ formatNumber(currentStats.real_online) }}<span class="text-slate-400 font-semibold text-base" title="Total pelanggan aktif (tidak termasuk isolir)"> / {{ formatNumber(onlineTargetTotal) }}</span>
                        </p>
                    </div>
                    <span
                        class="px-3 py-1 rounded-xl text-[11px] font-mono font-black bg-slate-950 text-cyan-300 border border-cyan-500/30 cursor-help tabular-nums shadow-inner"
                        :title="capacityTooltip"
                    >
                        Kap. {{ formatNumber(currentStats.max_capacity) }}
                    </span>
                </div>

                <!-- Striped Indigo-Violet Progress Bar (Fixed: solid base + gradient preserved under ::after stripes) -->
                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-5 overflow-hidden shadow-inner relative flex items-center">
                    <div
                        class="h-full bg-indigo-600 bg-gradient-to-r from-indigo-600 via-violet-600 to-blue-500 transition-all duration-700 ease-out flex items-center justify-center relative overflow-hidden striped-bar rounded-full"
                        :style="{ width: `${Math.min(100, Math.max(3, realOnlinePercent))}%` }"
                    >
                        <span v-if="realOnlinePercent > 10" class="relative z-10 text-[11px] font-black text-white px-2 tracking-wide drop-shadow-sm select-none tabular-nums">
                            {{ formatNumber(currentStats.real_online) }}
                        </span>
                    </div>
                    <span v-if="realOnlinePercent <= 10" class="text-[11px] font-black text-indigo-600 dark:text-indigo-400 px-2.5 tabular-nums">
                        {{ formatNumber(currentStats.real_online) }}
                    </span>
                </div>

                <!-- Info Sumber Kapasitas (Deteksi Otomatis CPU) -->
                <div v-if="capacitySummary" class="flex items-center justify-between gap-2 text-[11px] text-slate-400 dark:text-slate-500">
                    <span class="truncate" :title="capacityTooltip">
                        <span class="font-bold" :class="currentStats.capacity_source === 'router' ? 'text-indigo-600 dark:text-indigo-400' : 'text-amber-600 dark:text-amber-400'">
                            {{ currentStats.capacity_source === 'router' ? 'CPU Router' : 'CPU Server' }}
                        </span>
                        · {{ capacitySummary }}
                    </span>
                    <span v-if="currentStats.capacity_cpu_load !== null && currentStats.capacity_cpu_load !== undefined" class="shrink-0 font-mono font-extrabold tabular-nums px-2.5 py-0.5 rounded-lg bg-slate-950 border border-slate-800" :class="cpuLoadClass">
                        Load {{ currentStats.capacity_cpu_load }}%
                    </span>
                </div>
            </div>

            <!-- ═══ ROW 2: Rincian Online & Offline (PPPoE / Hotspot Member / Voucher) ═══ -->
            <div class="space-y-2.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div>
                        <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400 tracking-wide">
                            Online: <span class="text-sky-600 dark:text-sky-400 font-extrabold">PPPoE</span> · <span class="text-indigo-600 dark:text-indigo-400 font-extrabold">Member</span> · <span class="text-emerald-600 dark:text-emerald-400 font-extrabold">Voucher</span>
                        </p>
                        <p class="text-2xl font-black text-slate-900 dark:text-white tracking-tight mt-0.5 tabular-nums">
                            {{ formatNumber(onlinePppoeCount) }}<span class="text-slate-400 font-semibold text-base"> / {{ formatNumber(onlineMemberCount) }} / {{ formatNumber(onlineVoucherCount) }}</span>
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-xl text-[11px] font-extrabold bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 border border-violet-200/70 dark:border-violet-500/30 tabular-nums">
                            {{ formatNumber(currentStats.pending_count) }} Pending
                        </span>

                        <!-- Tombol Action Expired Voucher -->
                        <button
                            @click="openModal('expired')"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-bold text-rose-700 dark:text-rose-300 bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 border border-rose-200/80 dark:border-rose-500/30 active:scale-95 transition-all cursor-pointer tabular-nums"
                            title="Kelola & Hapus Voucher Expired"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span>{{ formatNumber(currentStats.expired_voucher_count) }} Expired</span>
                        </button>
                    </div>
                </div>

                <!-- Triple Striped Bar: Sky (PPPoE) + Indigo (Hotspot Member) + Emerald (Voucher) -->
                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-5 overflow-hidden shadow-inner flex relative items-center">
                    <!-- PPPoE Segment -->
                    <div
                        v-if="onlinePppoeCount > 0"
                        class="h-full bg-sky-500 transition-all duration-700 ease-out flex items-center justify-center relative striped-bar"
                        :style="{ width: `${pppoePercent}%` }"
                        :title="`PPPoE Online: ${formatNumber(onlinePppoeCount)} | Offline: ${formatNumber(offlinePppoeCount)}`"
                    >
                        <span v-if="pppoePercent > 8" class="relative z-10 text-[10px] font-black text-white px-1 truncate select-none drop-shadow-sm tabular-nums">
                            {{ formatNumber(onlinePppoeCount) }}
                        </span>
                    </div>

                    <!-- Hotspot Member Segment -->
                    <div
                        v-if="onlineMemberCount > 0"
                        class="h-full bg-indigo-500 transition-all duration-700 ease-out flex items-center justify-center relative striped-bar"
                        :style="{ width: `${memberPercent}%` }"
                        :title="`Hotspot Member Online: ${formatNumber(onlineMemberCount)} | Offline: ${formatNumber(offlineMemberCount)}`"
                    >
                        <span v-if="memberPercent > 6" class="relative z-10 text-[10px] font-black text-white px-1 truncate select-none drop-shadow-sm tabular-nums">
                            {{ formatNumber(onlineMemberCount) }}
                        </span>
                    </div>

                    <!-- Voucher Segment -->
                    <div
                        v-if="onlineVoucherCount > 0"
                        class="h-full bg-emerald-500 transition-all duration-700 ease-out flex items-center justify-center relative striped-bar"
                        :style="{ width: `${voucherPercent}%` }"
                        :title="`Voucher Online: ${formatNumber(onlineVoucherCount)} | Offline: ${formatNumber(offlineVoucherCount)}`"
                    >
                        <span v-if="voucherPercent > 6" class="relative z-10 text-[10px] font-black text-white px-1 truncate select-none drop-shadow-sm tabular-nums">
                            {{ formatNumber(onlineVoucherCount) }}
                        </span>
                    </div>

                    <!-- Zero Online State -->
                    <span
                        v-if="!onlinePppoeCount && !onlineMemberCount && !onlineVoucherCount"
                        class="text-[10px] font-bold text-slate-400 dark:text-slate-500 px-2.5 flex items-center h-full select-none"
                    >
                        0 Sesi Online
                    </span>
                </div>

                <!-- 3-Service Compact Online / Offline Breakdown -->
                <div class="grid grid-cols-3 gap-2.5 pt-0.5">
                    <div class="dash-pastel-tile dash-tile-sky !py-2 !px-3">
                        <p class="text-[10px] font-extrabold text-sky-700 dark:text-sky-300 uppercase tracking-wider truncate">PPPoE</p>
                        <div class="flex items-center justify-between gap-1 mt-1 font-mono text-[11px] tabular-nums">
                            <span class="font-black text-emerald-600 dark:text-emerald-400" title="PPPoE Online">{{ formatNumber(onlinePppoeCount) }} <span class="text-[9px] font-sans font-bold">ON</span></span>
                            <span class="font-bold text-rose-500 dark:text-rose-400" title="PPPoE Offline">{{ formatNumber(offlinePppoeCount) }} <span class="text-[9px] font-sans">OFF</span></span>
                        </div>
                    </div>
                    <div class="dash-pastel-tile dash-tile-indigo !py-2 !px-3">
                        <p class="text-[10px] font-extrabold text-indigo-700 dark:text-indigo-300 uppercase tracking-wider truncate">Hotspot / Member</p>
                        <div class="flex items-center justify-between gap-1 mt-1 font-mono text-[11px] tabular-nums">
                            <span class="font-black text-emerald-600 dark:text-emerald-400" title="Hotspot Member Online">{{ formatNumber(onlineMemberCount) }} <span class="text-[9px] font-sans font-bold">ON</span></span>
                            <span class="font-bold text-rose-500 dark:text-rose-400" title="Hotspot Member Offline">{{ formatNumber(offlineMemberCount) }} <span class="text-[9px] font-sans">OFF</span></span>
                        </div>
                    </div>
                    <div class="dash-pastel-tile dash-tile-emerald !py-2 !px-3" :title="`Voucher Online — Berbayar: ${formatNumber(onlineVoucherPaidCount)}, Gratis: ${formatNumber(onlineVoucherFreeCount)}${onlineVoucherExternalCount > 0 ? ', Non-DB: ' + formatNumber(onlineVoucherExternalCount) : ''} | Stok tersedia: ${formatNumber(availableVoucherCount)}`">
                        <p class="text-[10px] font-extrabold text-emerald-700 dark:text-emerald-300 uppercase tracking-wider truncate">Voucher</p>
                        <div class="flex items-center justify-between gap-1 mt-1 font-mono text-[11px] tabular-nums">
                            <span class="font-black text-emerald-600 dark:text-emerald-400" title="Voucher Online">{{ formatNumber(onlineVoucherCount) }} <span class="text-[9px] font-sans font-bold">ON</span></span>
                            <span class="font-bold text-rose-500 dark:text-rose-400" title="Voucher Offline (terpakai tapi tidak aktif)">{{ formatNumber(offlineVoucherCount) }} <span class="text-[9px] font-sans">OFF</span></span>
                        </div>
                        <p v-if="hasVoucherOnlineBreakdown" class="mt-0.5 text-[9.5px] font-semibold text-emerald-700/80 dark:text-emerald-300/80 truncate tabular-nums">
                            Bayar {{ formatNumber(onlineVoucherPaidCount) }} · Gratis {{ formatNumber(onlineVoucherFreeCount) }}<template v-if="onlineVoucherExternalCount > 0"> · Lokal {{ formatNumber(onlineVoucherExternalCount) }}</template>
                        </p>
                    </div>
                </div>
            </div>

            <!-- ═══ ROW 3: Billing: UNPAID / ISOLIR ═══ -->
            <div class="space-y-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold text-slate-500 dark:text-slate-400 tracking-wide">
                            Billing: <span class="text-amber-600 dark:text-amber-400 font-extrabold uppercase">UNPAID</span> / <span class="text-rose-600 dark:text-rose-400 font-extrabold uppercase">ISOLIR</span>
                        </p>
                        <p class="text-2xl font-black text-slate-900 dark:text-white tracking-tight mt-0.5 tabular-nums">
                            {{ formatNumber(currentStats.unpaid_count) }}<span class="text-slate-400 font-semibold text-base"> / {{ formatNumber(currentStats.isolir_count) }}</span>
                        </p>
                    </div>

                    <div class="flex items-center gap-2">
                        <!-- Tombol Action Unpaid -->
                        <button
                            v-can="'dashboard_realtime_btn_unpaid'"
                            @click="openModal('unpaid')"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-amber-700 dark:text-amber-300 bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 border border-amber-200/80 dark:border-amber-500/30 active:scale-95 transition-all cursor-pointer"
                            title="Aksi Pelanggan Unpaid"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Unpaid</span>
                        </button>

                        <!-- Tombol Action Isolir -->
                        <button
                            v-can="'dashboard_realtime_btn_isolir'"
                            @click="openModal('isolir')"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold text-rose-700 dark:text-rose-300 bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 border border-rose-200/80 dark:border-rose-500/30 active:scale-95 transition-all cursor-pointer"
                            title="Aksi Pelanggan Isolir"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            <span>Isolir</span>
                        </button>
                    </div>
                </div>

                <!-- Dual Striped Bar: Amber (Unpaid) + Rose (Isolir) -->
                <div class="w-full bg-slate-100 dark:bg-slate-800 rounded-full h-5 overflow-hidden shadow-inner flex relative items-center">
                    <!-- Unpaid Segment -->
                    <div
                        v-if="currentStats.unpaid_count > 0"
                        class="h-full bg-amber-500 transition-all duration-700 ease-out flex items-center justify-center relative striped-bar"
                        :style="{ width: `${unpaidPercent}%` }"
                        :title="`Unpaid Invoices: ${formatNumber(currentStats.unpaid_count)}`"
                    >
                        <span v-if="unpaidPercent > 5" class="relative z-10 text-[10px] font-black text-white px-1 select-none drop-shadow-sm tabular-nums">
                            {{ formatNumber(currentStats.unpaid_count) }}
                        </span>
                    </div>

                    <!-- Isolir Segment -->
                    <div
                        v-if="currentStats.isolir_count > 0"
                        class="h-full bg-rose-500 transition-all duration-700 ease-out flex items-center justify-center relative striped-bar"
                        :style="{ width: `${isolirPercent}%` }"
                        :title="`Pelanggan Isolir: ${formatNumber(currentStats.isolir_count)}`"
                    >
                        <span v-if="isolirPercent > 6" class="relative z-10 text-[10px] font-black text-white px-1 select-none drop-shadow-sm tabular-nums">
                            {{ formatNumber(currentStats.isolir_count) }}
                        </span>
                    </div>

                    <!-- Zero State -->
                    <span
                        v-if="!currentStats.unpaid_count && !currentStats.isolir_count"
                        class="text-[10px] font-bold text-slate-400 dark:text-slate-500 px-2.5 flex items-center h-full select-none"
                    >
                        0 Tagihan / 0 Isolir
                    </span>
                </div>
            </div>
        </div>

        <!-- Footer Status -->
        <div class="pt-3 mt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs text-slate-400">
            <span>Status Sistem: <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ currentStats.capacity_source === 'router' ? 'Router MikroTik Online' : 'Kapasitas Server' }}</strong></span>
            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-emerald-600 dark:text-emerald-400">
                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                Monitoring Aktif
            </span>
        </div>

        <!-- ═══ MODAL DETAIL & QUICK BLAST / EXPIRED ═══ -->
        <div v-if="activeModal" class="fixed inset-0 z-[60] flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs animate-in fade-in duration-150">
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200 dark:border-slate-800 w-full max-w-lg overflow-hidden animate-in zoom-in-95 duration-200">
                <!-- Modal Header -->
                <div class="px-6 py-4 flex items-center justify-between border-b border-slate-100 dark:border-slate-800"
                    :class="activeModal === 'unpaid' ? 'bg-amber-500/10' : (activeModal === 'expired' ? 'bg-rose-500/10' : 'bg-red-500/10')">
                    <div class="flex items-center gap-3">
                        <span class="text-2xl">{{ activeModal === 'unpaid' ? '📢' : (activeModal === 'expired' ? '🎟️' : '🚨') }}</span>
                        <div>
                            <h4 class="text-base font-black text-slate-900 dark:text-white">
                                {{ activeModal === 'unpaid' ? 'Pelanggan Unpaid (Belum Bayar)' : (activeModal === 'expired' ? 'Voucher Hotspot Expired' : 'Pelanggan Status Isolir') }}
                            </h4>
                            <p class="text-xs text-slate-500">
                                <template v-if="activeModal === 'unpaid'">
                                    Total {{ formatNumber(currentStats.unpaid_count) }} invoice belum bayar
                                </template>
                                <template v-else-if="activeModal === 'expired'">
                                    Total {{ formatNumber(expiredTotalCount) }} kedaluwarsa · {{ formatNumber(expiredDeletableCount) }} Kantor/Gratis siap hapus · {{ formatNumber(expiredProtectedCount) }} Arsip Reseller
                                </template>
                                <template v-else>
                                    Total {{ formatNumber(currentStats.isolir_count) }} pelanggan tercatat
                                </template>
                            </p>
                        </div>
                    </div>
                    <button @click="activeModal = null" class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 text-slate-400 hover:text-slate-600 flex items-center justify-center">
                        ✕
                    </button>
                </div>

                <!-- Modal Body: Customer / Voucher List -->
                <div class="p-6 max-h-[380px] overflow-y-auto space-y-2.5">
                    <!-- 1. Modal Unpaid Invoices -->
                    <template v-if="activeModal === 'unpaid'">
                        <div v-for="item in currentStats.unpaid_customers" :key="item.id"
                            class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60">
                            <div>
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ item.customer_name }}</p>
                                <p class="text-[10px] text-slate-400 font-mono">{{ item.invoice_number }} · {{ item.area_name }}</p>
                            </div>
                            <div class="text-right">
                                <p class="text-xs font-black text-amber-600 dark:text-amber-400">Rp {{ formatCurrency(item.amount) }}</p>
                                <p class="text-[10px] text-slate-400">{{ item.customer_phone }}</p>
                            </div>
                        </div>
                        <div v-if="!currentStats.unpaid_customers?.length" class="text-center py-6 text-xs text-slate-400">
                            Tidak ada data invoice unpaid.
                        </div>
                    </template>

                    <!-- 2. Modal Expired Vouchers (Bisa Dihapus Satuan & Massal) -->
                    <template v-else-if="activeModal === 'expired'">
                        <!-- Toolbar: Search & Hapus Semua -->
                        <div class="flex items-center gap-2 mb-3">
                            <div class="relative flex-1">
                                <input
                                    v-model="expiredSearch"
                                    type="text"
                                    placeholder="Cari kode/profil/reseller..."
                                    class="w-full text-xs rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100 py-2 pl-3 pr-7 focus:ring-rose-500 focus:border-rose-500"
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
                                v-if="expiredDeletableCount > 0"
                                @click="deleteAllExpiredVouchers"
                                :disabled="isBulkDeleting"
                                type="button"
                                class="px-3 py-2 bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-700 hover:to-red-700 text-white rounded-xl text-xs font-black transition flex items-center gap-1.5 shadow-sm shadow-rose-500/20 active:scale-95 disabled:opacity-50 shrink-0"
                                title="Hapus voucher expired Kantor & Gratis dari database & VizBillRadius (Arsip penjualan reseller tetap dilindungi)"
                            >
                                <svg v-if="isBulkDeleting" class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <span v-else>🗑️</span>
                                <span>Hapus ({{ formatNumber(expiredDeletableCount) }})</span>
                            </button>
                        </div>

                        <div
                            v-if="expiredTotalCount > 0 && expiredDeletableCount === 0"
                            class="mb-3 px-3 py-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-700/40 text-[11px] text-amber-800 dark:text-amber-300 leading-relaxed"
                        >
                            <strong>Info Perlindungan Reseller:</strong> Seluruh {{ formatNumber(expiredTotalCount) }} voucher expired saat ini merupakan arsip penjualan reseller (Saldo/Tunai/Konsinyasi), sehingga tidak ikut dibersihkan oleh <em>Hapus Semua</em> agar riwayat omzet &amp; setoran konsinyasi reseller tetap akurat.
                        </div>

                        <!-- Daftar Voucher Expired -->
                        <div
                            v-for="item in filteredExpiredVouchers"
                            :key="item.id"
                            class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60 gap-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-xs font-mono font-black text-slate-900 dark:text-white bg-slate-200 dark:bg-slate-700 px-1.5 py-0.5 rounded">
                                        {{ item.code }}
                                    </span>
                                    <span v-if="item.is_free" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-400 border border-emerald-200/60">
                                        🎁 Gratis
                                    </span>
                                    <span v-else class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-blue-50 text-blue-700 dark:bg-blue-950/60 dark:text-blue-400 border border-blue-200/60 font-mono">
                                        {{ item.price_formatted }}
                                    </span>
                                    <span v-if="item.payment_label" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300 border border-slate-200/60 dark:border-slate-700">
                                        {{ item.payment_label }}
                                    </span>
                                    <span class="text-[10px] text-slate-500 font-semibold truncate">
                                        {{ item.profile_name }}
                                    </span>
                                </div>
                                <div class="flex items-center gap-2 text-[10px] text-slate-400 mt-1 flex-wrap">
                                    <span>👤 {{ item.reseller_name }}</span>
                                    <span>·</span>
                                    <span class="text-rose-500 dark:text-rose-400 font-medium">⏱️ Habis: {{ item.expired_at }}</span>
                                </div>
                            </div>

                            <span
                                v-if="item.is_deletable === false"
                                :title="item.protection_reason || 'Voucher dilindungi dari penghapusan'"
                                class="px-2.5 py-1.5 bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-700/40 rounded-xl text-[10px] font-bold shrink-0 cursor-help"
                            >
                                🔒 Dilindungi
                            </span>
                            <button
                                v-else
                                @click="deleteSingleExpiredVoucher(item)"
                                :disabled="deletingId === item.id"
                                type="button"
                                class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-1 shadow-xs active:scale-95 disabled:opacity-50 shrink-0"
                                title="Hapus voucher ini"
                            >
                                <svg v-if="deletingId === item.id" class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <span v-else>🗑️</span>
                                <span>Hapus</span>
                            </button>
                        </div>

                        <div v-if="!filteredExpiredVouchers.length" class="text-center py-8 text-xs text-slate-400">
                            <div class="text-3xl mb-2">🎉</div>
                            <p class="font-bold text-slate-600 dark:text-slate-300">Tidak ada voucher expired</p>
                            <p class="text-[11px] mt-0.5">Semua voucher aktif atau telah dibersihkan.</p>
                        </div>
                    </template>

                    <!-- 3. Modal Isolir Customers -->
                    <template v-else>
                        <div v-for="item in currentStats.isolir_customers" :key="item.id"
                            class="flex items-center justify-between p-3 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-slate-100 dark:border-slate-700/60">
                            <div>
                                <p class="text-xs font-bold text-slate-900 dark:text-white">{{ item.name }}</p>
                                <p class="text-[10px] text-slate-400 font-mono">{{ item.customer_code }} · {{ item.area_name }}</p>
                            </div>
                            <div class="text-right">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                                    ISOLIR
                                </span>
                                <p class="text-[10px] text-slate-400 mt-1">{{ item.phone }}</p>
                            </div>
                        </div>
                        <div v-if="!currentStats.isolir_customers?.length" class="text-center py-6 text-xs text-slate-400">
                            Tidak ada data pelanggan isolir.
                        </div>
                    </template>
                </div>

                <!-- Modal Footer -->
                <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/40 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between">
                    <button @click="activeModal = null" type="button" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-200/60 dark:hover:bg-slate-700 transition">
                        Tutup
                    </button>
                    <Link
                        v-if="activeModal === 'unpaid'"
                        href="/invoices?status=unpaid"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-amber-500 hover:bg-amber-600 transition flex items-center gap-1.5 shadow-sm"
                    >
                        <span>Buka Menu Invoice →</span>
                    </Link>
                    <Link
                        v-else-if="activeModal === 'expired'"
                        href="/vouchers/expired"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition flex items-center gap-1.5 shadow-sm"
                    >
                        <span>Buka Menu Voucher Expired →</span>
                    </Link>
                    <Link
                        v-else
                        href="/customers/isolir"
                        class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 transition flex items-center gap-1.5 shadow-sm"
                    >
                        <span>Buka Pelanggan Isolir →</span>
                    </Link>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';
import { Link } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    stats: {
        type: Object,
        default: () => ({
            real_online: 0,
            total_active_customers: 0,
            max_capacity: 0,
            capacity_source: null,
            capacity_cpu_load: null,
            capacity_devices: [],
            online_voucher: 0,
            online_billing: 0,
            pending_count: 0,
            expired_voucher_count: 0,
            expired_deletable_count: 0,
            expired_protected_count: 0,
            expired_vouchers: [],
            unpaid_count: 0,
            isolir_count: 0,
            unpaid_customers: [],
            isolir_customers: [],
        }),
    },
    areaId: {
        type: [String, Number],
        default: 'all',
    },
    autoPoll: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['refresh']);

const currentStats = ref({ ...props.stats });
watch(() => props.stats, (newVal) => {
    if (newVal) currentStats.value = { ...newVal };
}, { deep: true });
const isLoading = ref(false);
const activeModal = ref(null);
const expiredSearch = ref('');
const deletingId = ref(null);
const isBulkDeleting = ref(false);
let pollTimer = null;

const expiredTotalCount = computed(() => Number(currentStats.value.expired_voucher_count) || 0);
const expiredDeletableCount = computed(() => {
    if (currentStats.value.expired_deletable_count !== undefined && currentStats.value.expired_deletable_count !== null) {
        return Number(currentStats.value.expired_deletable_count) || 0;
    }
    return (currentStats.value.expired_vouchers || []).filter((v) => v.is_bulk_purgable !== false).length;
});
const expiredProtectedCount = computed(() => {
    if (currentStats.value.expired_protected_count !== undefined && currentStats.value.expired_protected_count !== null) {
        return Number(currentStats.value.expired_protected_count) || 0;
    }
    return Math.max(0, expiredTotalCount.value - expiredDeletableCount.value);
});

const filteredExpiredVouchers = computed(() => {
    let list = currentStats.value.expired_vouchers || [];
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

const formatNumber = (num) => {
    if (num === null || num === undefined) return '0';
    return Number(num).toLocaleString('id-ID');
};

const formatCurrency = (amount) => {
    if (!amount) return '0';
    return Number(amount).toLocaleString('id-ID');
};


// Pembagi target online: gunakan total pelanggan aktif (bukan kapasitas CPU router)
const onlineTargetTotal = computed(() => {
    const active = Number(currentStats.value.total_active_customers);
    if (Number.isFinite(active) && active > 0) return active;
    const online = Number(currentStats.value.real_online) || 0;
    if (online > 0) return online;
    return Number(currentStats.value.max_capacity) || 0;
});

// Row 1: Real Online %
const realOnlinePercent = computed(() => {
    const max = onlineTargetTotal.value || 1;
    const current = currentStats.value.real_online || 0;
    return Math.min(100, Math.max(0, (current / max) * 100));
});

// Ringkasan perangkat sumber kapasitas (hasil deteksi otomatis CPU)
const capacityDevices = computed(() => currentStats.value.capacity_devices || []);

const describeDevice = (d) => {
    const parts = [];
    parts.push(d.board || d.name || 'Perangkat');
    if (d.cores) {
        const ghz = d.mhz ? ` @${(d.mhz / 1000).toFixed(1)}GHz` : '';
        parts.push(`${d.cores} core${ghz}`);
    }
    return parts.join(' · ');
};

const capacitySummary = computed(() => {
    const usable = capacityDevices.value.filter((d) => d.capacity > 0);
    if (!usable.length) return '';
    if (usable.length === 1) return describeDevice(usable[0]);
    return `${usable.length} perangkat`;
});

const capacityTooltip = computed(() => {
    if (!capacityDevices.value.length) return 'Kapasitas belum terdeteksi';
    const lines = capacityDevices.value.map((d) => {
        const status = d.status === 'online' ? 'online' : 'tidak terjangkau';
        const cap = d.capacity > 0 ? `±${formatNumber(d.capacity)} sesi` : 'belum terdeteksi';
        const extra = d.status !== 'online' && d.capacity > 0 ? ' (data deteksi terakhir)' : '';
        return `${d.name}: ${describeDevice(d)} — ${cap}, ${status}${extra}`;
    });
    const header = currentStats.value.capacity_source === 'router'
        ? 'Kapasitas dihitung otomatis dari CPU router MikroTik:'
        : 'Router belum terdeteksi, kapasitas sementara dari CPU server:';
    return [header, ...lines].join('\n');
});

const cpuLoadClass = computed(() => {
    const load = currentStats.value.capacity_cpu_load || 0;
    if (load >= 80) return 'text-rose-500';
    if (load >= 60) return 'text-amber-500';
    return 'text-emerald-500';
});

// Row 2: Rincian 3 Layanan (PPPoE, Hotspot Member, Voucher)
const onlinePppoeCount = computed(() => {
    const val = currentStats.value.online_pppoe;
    if (val !== undefined && val !== null) return Number(val) || 0;
    return Number(currentStats.value.online_billing) || 0;
});
const offlinePppoeCount = computed(() => Number(currentStats.value.offline_pppoe ?? currentStats.value.pppoe?.down ?? 0) || 0);
const onlineMemberCount = computed(() => Number(currentStats.value.online_hotspot_member ?? currentStats.value.hotspot_member?.online ?? 0) || 0);
const offlineMemberCount = computed(() => Number(currentStats.value.offline_hotspot_member ?? currentStats.value.hotspot_member?.down ?? 0) || 0);
const onlineVoucherCount = computed(() => Number(currentStats.value.online_voucher ?? currentStats.value.hotspot?.online ?? 0) || 0);
const onlineVoucherPaidCount = computed(() => Number(currentStats.value.online_voucher_paid ?? currentStats.value.hotspot?.online_paid ?? 0) || 0);
const onlineVoucherFreeCount = computed(() => Number(currentStats.value.online_voucher_free ?? currentStats.value.hotspot?.online_free ?? 0) || 0);
const onlineVoucherExternalCount = computed(() => Number(currentStats.value.online_voucher_external ?? currentStats.value.hotspot?.online_external ?? 0) || 0);
const hasVoucherOnlineBreakdown = computed(() => (onlineVoucherPaidCount.value + onlineVoucherFreeCount.value + onlineVoucherExternalCount.value) > 0);
const offlineVoucherCount = computed(() => Number(currentStats.value.offline_voucher ?? currentStats.value.hotspot?.down ?? 0) || 0);
const availableVoucherCount = computed(() => Number(currentStats.value.available_voucher ?? currentStats.value.hotspot?.available ?? 0) || 0);

const onlineBarMax = computed(() => Math.max(onlineTargetTotal.value, onlinePppoeCount.value + onlineMemberCount.value + onlineVoucherCount.value, 1));
const pppoePercent = computed(() => Math.min(100, Math.max(0, (onlinePppoeCount.value / onlineBarMax.value) * 100)));
const memberPercent = computed(() => Math.min(100, Math.max(0, (onlineMemberCount.value / onlineBarMax.value) * 100)));
const voucherPercent = computed(() => Math.min(100, Math.max(0, (onlineVoucherCount.value / onlineBarMax.value) * 100)));

// Row 3: Unpaid % vs Isolir %
const unpaidPercent = computed(() => {
    const total = Math.max(1, (currentStats.value.unpaid_count || 0) + (currentStats.value.isolir_count || 0));
    const unpaid = currentStats.value.unpaid_count || 0;
    return Math.min(100, Math.max(0, (unpaid / total) * 100));
});

const isolirPercent = computed(() => {
    const total = Math.max(1, (currentStats.value.unpaid_count || 0) + (currentStats.value.isolir_count || 0));
    const isolir = currentStats.value.isolir_count || 0;
    return Math.min(100, Math.max(0, (isolir / total) * 100));
});

const openModal = (type) => {
    activeModal.value = type;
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

    deletingId.value = item.id;
    try {
        const res = await axios.post(`/dashboard/vouchers/${item.id}/delete`);
        if (res.data?.success) {
            // Hapus dari list lokal langsung dan sinkronkan sisa counter dari server
            if (currentStats.value.expired_vouchers) {
                currentStats.value.expired_vouchers = currentStats.value.expired_vouchers.filter((v) => v.id !== item.id);
            }
            if (res.data.remaining_expired_count !== undefined) {
                currentStats.value.expired_voucher_count = Number(res.data.remaining_expired_count) || 0;
            } else if (currentStats.value.expired_voucher_count > 0) {
                currentStats.value.expired_voucher_count--;
            }
            if (res.data.remaining_deletable_count !== undefined) {
                currentStats.value.expired_deletable_count = Number(res.data.remaining_deletable_count) || 0;
            }
            if (res.data.remaining_protected_count !== undefined) {
                currentStats.value.expired_protected_count = Number(res.data.remaining_protected_count) || 0;
            }
            Swal.fire({
                title: 'Berhasil!',
                text: res.data.message || `Voucher ${item.code} berhasil dihapus.`,
                icon: 'success',
                timer: 1500,
                showConfirmButton: false,
            });
            if (props.autoPoll) {
                refreshData();
            } else {
                emit('refresh');
            }
        }
    } catch (e) {
        console.error('Delete error:', e);
        Swal.fire({
            title: 'Gagal',
            text: e.response?.data?.message || 'Gagal menghapus voucher.',
            icon: 'error',
        });
    } finally {
        deletingId.value = null;
    }
};

const deleteAllExpiredVouchers = async () => {
    const count = expiredDeletableCount.value;
    if (count <= 0) {
        await Swal.fire({
            title: 'Tidak Ada Voucher Kantor/Gratis',
            text: expiredProtectedCount.value > 0
                ? `${formatNumber(expiredProtectedCount.value)} voucher expired lainnya merupakan arsip penjualan reseller yang dilindungi.`
                : 'Tidak ada voucher expired yang dapat dihapus massal.',
            icon: 'info',
        });
        return;
    }
    const result = await Swal.fire({
        title: `Hapus ${formatNumber(count)} Voucher Expired Kantor/Gratis?`,
        text: 'Voucher expired kantor & gratis akan dibersihkan permanen dari database & VizBillRadius. Arsip penjualan reseller tetap dilindungi.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: `Ya, Hapus (${formatNumber(count)})!`,
        cancelButtonText: 'Batal',
    });

    if (!result.isConfirmed) return;

    isBulkDeleting.value = true;
    try {
        const res = await axios.post('/dashboard/vouchers/delete-expired');
        if (res.data?.success) {
            const deletedCount = Number(res.data.deleted_count || 0);
            if (res.data.remaining_expired_count !== undefined) {
                currentStats.value.expired_voucher_count = Number(res.data.remaining_expired_count) || 0;
            }
            if (res.data.remaining_deletable_count !== undefined) {
                currentStats.value.expired_deletable_count = Number(res.data.remaining_deletable_count) || 0;
            }
            if (res.data.remaining_protected_count !== undefined) {
                currentStats.value.expired_protected_count = Number(res.data.remaining_protected_count) || 0;
            }
            if (deletedCount > 0 && currentStats.value.expired_vouchers) {
                currentStats.value.expired_vouchers = currentStats.value.expired_vouchers.filter((v) => !v.is_bulk_purgable);
            }
            Swal.fire({
                title: deletedCount > 0 ? 'Dibersihkan!' : 'Info',
                text: res.data.message || 'Voucher expired kantor/gratis berhasil dibersihkan.',
                icon: deletedCount > 0 ? 'success' : 'info',
                timer: deletedCount > 0 ? 2000 : undefined,
                showConfirmButton: deletedCount === 0,
            });
            if (props.autoPoll) {
                refreshData();
            } else {
                emit('refresh');
            }
        }
    } catch (e) {
        console.error('Bulk delete error:', e);
        Swal.fire({
            title: 'Gagal',
            text: e.response?.data?.message || 'Gagal menghapus voucher expired massal.',
            icon: 'error',
        });
    } finally {
        isBulkDeleting.value = false;
    }
};


const onRefreshClick = () => {
    emit('refresh');
    if (props.autoPoll) {
        refreshData();
    }
};

const refreshData = async () => {
    isLoading.value = true;
    try {
        const res = await axios.get('/dashboard/realtime-api', {
            params: { area_id: props.areaId, force: 1, summary: 1 },
        });
        if (res.data) {
            currentStats.value = { ...res.data };
        }
    } catch (e) {
        console.warn('Realtime polling skipped:', e);
    } finally {
        isLoading.value = false;
    }
};

onMounted(() => {
    if (props.autoPoll) {
        pollTimer = setInterval(() => {
            refreshData();
        }, 30000); // Poll every 30s
    }
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
});
</script>

<style scoped>
.striped-bar {
    position: relative;
}

.striped-bar::after {
    content: '';
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image: repeating-linear-gradient(
        -45deg,
        rgba(255, 255, 255, 0.22),
        rgba(255, 255, 255, 0.22) 8px,
        rgba(255, 255, 255, 0) 8px,
        rgba(255, 255, 255, 0) 16px
    );
    background-size: 200% 200%;
    animation: moveStripes 25s linear infinite;
}

@keyframes moveStripes {
    0% {
        background-position: 0 0;
    }
    100% {
        background-position: 100px 0;
    }
}
</style>
