<template>
    <AppLayout title="Monitoring Penjualan Voucher Reseller">
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 print:hidden">
                <div>
                    <h2 class="text-lg sm:text-xl font-black text-gray-900 dark:text-white tracking-tight">
                        Monitoring Penjualan Voucher Reseller
                    </h2>
                    <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                        Rekap penjualan, stok, modal ISP, omzet jual, dan margin bersih per reseller
                    </p>
                </div>
                <div v-if="canExport" class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="exportCsv"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                        </svg>
                        <span>Export CSV</span>
                    </button>
                    <button
                        type="button"
                        @click="printReport"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-900 dark:bg-indigo-600 dark:hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                        <span>Cetak Laporan</span>
                    </button>
                </div>
            </div>
        </template>

        <div class="space-y-3.5" :class="{ 'print:hidden': isPrintingDetail }">
            <!-- Header Khusus Cetak -->
            <div class="hidden print:block border-b-2 border-gray-800 pb-3 mb-4">
                <div class="flex items-start justify-between">
                    <div>
                        <h1 class="text-lg font-black text-gray-900 uppercase">Rekap Penjualan Voucher per Reseller</h1>
                        <p class="text-xs text-gray-600 mt-0.5">
                            Periode: <strong>{{ periodLabel }}</strong> &bull; Basis: <strong>{{ form.date_basis === 'used' ? 'Tanggal Terpakai' : 'Tanggal Generate' }}</strong>
                        </p>
                    </div>
                    <div class="text-right text-[11px] text-gray-600">
                        <div>Dicetak: {{ printedAt }}</div>
                        <div>Total Reseller: {{ summary.total_resellers }} ({{ summary.active_selling_resellers }} aktif transaksi)</div>
                    </div>
                </div>
            </div>

            <!-- 1. KPI Summary Cards (Horizontal Split-Rail Telemetry) -->
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2 print:grid-cols-5">
                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-400 to-violet-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Voucher Terjual</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9px] font-black bg-indigo-50 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300 leading-none shrink-0">{{ summary.sell_through_rate }}%</span>
                        </div>
                        <div class="mt-1 text-[15px] sm:text-base font-black text-slate-900 dark:text-white tabular-nums leading-tight truncate">
                            {{ formatNumber(summary.qty_sold) }} <span class="text-[10px] font-semibold text-slate-400">pcs</span>
                        </div>
                        <div class="mt-0.5 flex items-center justify-between text-[10px] text-slate-400 truncate gap-1">
                            <span class="truncate">Gen: <strong class="text-slate-600 dark:text-slate-300">{{ formatNumber(summary.qty_generated) }}</strong></span>
                            <span v-if="summary.qty_online > 0" class="text-emerald-600 dark:text-emerald-400 font-bold shrink-0">● {{ summary.qty_online }}</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-400 to-teal-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Omzet Terjual</div>
                        <div class="mt-1 text-[15px] sm:text-base font-black text-emerald-600 dark:text-emerald-400 tabular-nums leading-tight truncate">
                            Rp {{ formatRupiah(summary.omzet_sold) }}
                        </div>
                        <div class="mt-0.5 text-[10px] text-slate-400 truncate">
                            Potensi: <strong class="text-slate-600 dark:text-slate-300">Rp {{ formatRupiah(summary.omzet_generated) }}</strong>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-blue-400 to-indigo-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Modal ISP</div>
                        <div class="mt-1 text-[15px] sm:text-base font-black text-blue-600 dark:text-blue-400 tabular-nums leading-tight truncate">
                            Rp {{ formatRupiah(summary.modal_generated) }}
                        </div>
                        <div class="mt-0.5 text-[10px] text-slate-400 truncate">
                            Setor: <strong class="text-indigo-600 dark:text-indigo-300">Rp {{ formatRupiah(summary.modal_sold) }}</strong>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-blue-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Laba Reseller</div>
                        <div class="mt-1 text-[15px] sm:text-base font-black text-amber-600 dark:text-amber-400 tabular-nums leading-tight truncate">
                            Rp {{ formatRupiah(summary.profit_sold) }}
                        </div>
                        <div class="mt-0.5 text-[10px] text-slate-400 truncate">
                            Aktif: <strong class="text-slate-600 dark:text-slate-300">{{ summary.active_selling_resellers }}/{{ summary.total_resellers }}</strong>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-800 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 col-span-2 sm:col-span-1">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-purple-400 to-fuchsia-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Sisa Stok</div>
                        <div class="mt-1 text-[15px] sm:text-base font-black text-purple-600 dark:text-purple-400 tabular-nums leading-tight truncate">
                            {{ formatNumber(summary.qty_available) }} <span class="text-[10px] font-semibold text-slate-400">pcs</span>
                        </div>
                        <div class="mt-0.5 flex items-center justify-between text-[10px] text-slate-400 truncate gap-1">
                            <span class="truncate">Rp {{ formatRupiah(summary.stock_value) }}</span>
                            <span v-if="summary.qty_expired > 0" class="text-rose-600 font-semibold shrink-0">Exp:{{ summary.qty_expired }}</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-purple-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>
            </div>

            <!-- Banner Ringkasan Konsinyasi Belum Disetor (Compact) -->
            <div
                v-if="Number(summary.consignment_all_unsettled_amount || 0) > 0"
                class="rounded-xl border border-amber-200/90 dark:border-amber-700/60 bg-amber-50/70 dark:bg-amber-950/30 px-3.5 py-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2 shadow-2xs print:hidden"
            >
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-7 h-7 rounded-lg bg-amber-100 dark:bg-amber-900/50 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-700 flex items-center justify-center text-sm shrink-0">
                        🤝
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs font-black text-slate-900 dark:text-white flex flex-wrap items-center gap-1.5">
                            <span>Konsinyasi Belum Disetor ke ISP:</span>
                            <span class="px-2 py-0.5 rounded-lg bg-slate-900 dark:bg-amber-600 text-white text-[11px] font-extrabold tabular-nums">
                                Rp {{ formatRupiah(summary.consignment_all_unsettled_amount) }}
                            </span>
                            <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300">
                                ({{ formatNumber(summary.consignment_all_unsettled_qty) }} voucher terjual)
                            </span>
                        </div>
                    </div>
                </div>
                <span class="text-[10.5px] text-slate-500 dark:text-slate-400 shrink-0">Klik <strong>Terima Setoran</strong> pada baris reseller</span>
            </div>

            <!-- 2. Panel Filter (Collapsible) -->
            <CollapsibleFilterPanel
                container-class="print:hidden"
                :active-count="(form.area_id ? 1 : 0) + (form.profile_id ? 1 : 0) + (form.reseller_id ? 1 : 0) + (form.activity !== 'all' ? 1 : 0) + (customDateActive ? 1 : 0)"
                :show-reset="true"
                @reset="resetFilters"
            >
                <template #toolbar>
                    <div class="relative flex-1 min-w-[200px]">
                        <input
                            v-model="form.search"
                            type="text"
                            @keyup.enter="applyFilters"
                            placeholder="Cari nama reseller / no WA..."
                            class="w-full pl-8 pr-3 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-slate-300/60 focus:border-slate-400"
                        />
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                </template>

                <template #actions>
                    <button
                        type="button"
                        @click="applyFilters"
                        class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold shrink-0 transition cursor-pointer"
                    >
                        Terapkan
                    </button>
                </template>

                <template #filters>
                    <div class="space-y-2.5">
                        <!-- Baris 1: Quick Presets & Basis Tanggal -->
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1">
                                <button
                                    v-for="preset in periodPresets"
                                    :key="preset.key"
                                    type="button"
                                    @click="selectPreset(preset.key)"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="form.period === preset.key && !customDateActive
                                        ? 'bg-slate-900 text-white shadow-2xs'
                                        : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>
                            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-0.5 rounded-xl">
                                <button
                                    type="button"
                                    @click="setDateBasis('created')"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="form.date_basis === 'created'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-2xs'
                                        : 'text-slate-500 dark:text-slate-400'"
                                >
                                    Berdasarkan Tgl Generate
                                </button>
                                <button
                                    type="button"
                                    @click="setDateBasis('used')"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="form.date_basis === 'used'
                                        ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-2xs'
                                        : 'text-slate-500 dark:text-slate-400'"
                                >
                                    Berdasarkan Tgl Terpakai
                                </button>
                            </div>
                        </div>

                        <!-- Baris 2: Filter Inputs -->
                        <form @submit.prevent="applyFilters" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Dari Tanggal</label>
                                <input v-model="form.start_date" type="date" @change="customDateActive = true" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Sampai Tanggal</label>
                                <input v-model="form.end_date" type="date" @change="customDateActive = true" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Wilayah / Area</label>
                                <select v-model="form.area_id" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5">
                                    <option value="">Semua Wilayah</option>
                                    <option v-for="a in areas" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Profil Paket</label>
                                <select v-model="form.profile_id" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5">
                                    <option value="">Semua Profil</option>
                                    <option v-for="p in profiles" :key="p.id" :value="String(p.id)">{{ p.name }} (Rp {{ formatRupiah(p.price) }})</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Reseller</label>
                                <select v-model="form.reseller_id" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5">
                                    <option value="">Semua Reseller</option>
                                    <option v-for="r in resellerOptions" :key="r.id" :value="String(r.id)">{{ r.name }}</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Aktivitas</label>
                                <select v-model="form.activity" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5">
                                    <option value="all">Semua Reseller</option>
                                    <option value="has_sales">Ada Penjualan / Generate</option>
                                    <option value="no_sales">Belum Ada Transaksi</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-slate-400 mb-0.5">Urutkan</label>
                                <select v-model="form.sort" class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 dark:text-white text-xs py-1.5">
                                    <option value="omzet_desc">Omzet Terjual Tertinggi</option>
                                    <option value="qty_sold_desc">Keping Terjual Terbanyak</option>
                                    <option value="qty_generated_desc">Generate Terbanyak</option>
                                    <option value="modal_desc">Modal ISP Tertinggi</option>
                                    <option value="setor_desc">Setor ke ISP Tertinggi</option>
                                    <option value="consignment_unsettled_desc">Belum Disetor Konsinyasi Tertinggi</option>
                                    <option value="profit_desc">Laba Reseller Tertinggi</option>
                                    <option value="stock_desc">Sisa Stok Terbanyak</option>
                                    <option value="name_asc">Nama Reseller (A-Z)</option>
                                </select>
                            </div>
                            <div class="flex items-end">
                                <button type="submit" class="w-full px-3 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold transition cursor-pointer">
                                    Terapkan Filter
                                </button>
                            </div>
                        </form>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- 3. Ringkasan Penjualan per Profil Paket (Compact) -->
            <div v-if="profileSummaries.length > 0" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-800 shadow-2xs p-3.5">
                <div class="flex items-center justify-between mb-2">
                    <h3 class="text-[11px] font-black uppercase tracking-wider text-slate-700 dark:text-slate-200">
                        Ringkasan Penjualan per Profil Paket
                    </h3>
                    <span class="text-[10.5px] text-slate-400">{{ profileSummaries.length }} profil aktif</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                    <div
                        v-for="ps in profileSummaries"
                        :key="ps.profile_id"
                        class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/50 px-3 py-2 flex flex-col justify-between"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-black text-gray-900 dark:text-white truncate">{{ ps.profile_name }}</span>
                            <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-white dark:bg-slate-700 text-gray-600 dark:text-slate-300 border border-gray-200/70 dark:border-slate-600">
                                {{ ps.profile_duration }}
                            </span>
                        </div>
                        <div class="mt-2 grid grid-cols-3 gap-1 text-center text-[11px]">
                            <div class="bg-white dark:bg-slate-900 rounded-lg py-1">
                                <div class="text-[9px] text-gray-400 uppercase font-bold">Gen</div>
                                <div class="font-black text-gray-800 dark:text-slate-100">{{ formatNumber(ps.qty_generated) }}</div>
                            </div>
                            <div class="bg-emerald-50 dark:bg-emerald-950/50 rounded-lg py-1">
                                <div class="text-[9px] text-emerald-600 uppercase font-bold">Terjual</div>
                                <div class="font-black text-emerald-700 dark:text-emerald-400">{{ formatNumber(ps.qty_sold) }}</div>
                            </div>
                            <div class="bg-purple-50 dark:bg-purple-950/50 rounded-lg py-1">
                                <div class="text-[9px] text-purple-600 uppercase font-bold">Stok</div>
                                <div class="font-black text-purple-700 dark:text-purple-400">{{ formatNumber(ps.qty_available) }}</div>
                            </div>
                        </div>
                        <div class="mt-2 pt-2 border-t border-gray-200/70 dark:border-slate-700 space-y-0.5 text-[11px]">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-500">Omzet: <strong class="text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(ps.omzet_sold) }}</strong></span>
                                <span class="text-gray-400">Modal: Rp {{ formatRupiah(ps.modal_generated) }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-indigo-600 dark:text-indigo-400 font-semibold">Setor ke ISP: <strong>Rp {{ formatRupiah(ps.modal_sold) }}</strong></span>
                                <span class="text-amber-600 dark:text-amber-400">Laba: Rp {{ formatRupiah(ps.profit_sold) }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 4. Tabel Rekap Penjualan per Reseller -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-gray-200/80 dark:border-slate-800 shadow-xs overflow-hidden">
                <div class="px-5 py-3.5 border-b border-gray-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-black text-gray-900 dark:text-white">
                            Rekap Penjualan Voucher per Reseller
                        </h3>
                        <p class="text-[11px] text-gray-500 dark:text-slate-400">
                            <template v-if="resellerSales.length > 0">
                                Menampilkan {{ paginationStart }}–{{ paginationEnd }} dari {{ resellerSales.length }} reseller &bull; Periode {{ periodLabel }}
                            </template>
                            <template v-else>
                                0 reseller &bull; Periode {{ periodLabel }}
                            </template>
                        </p>
                    </div>
                    <div class="flex items-center gap-2 print:hidden">
                        <label class="text-[11px] font-semibold text-gray-500 dark:text-slate-400">Tampilkan:</label>
                        <select
                            v-model.number="perPage"
                            class="rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs font-bold py-1.5 pl-2.5 pr-7"
                        >
                            <option :value="10">10 / hal</option>
                            <option :value="15">15 / hal</option>
                            <option :value="25">25 / hal</option>
                            <option :value="50">50 / hal</option>
                            <option :value="0">Semua</option>
                        </select>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-100 dark:divide-slate-800 text-xs">
                        <thead class="bg-gray-50/90 dark:bg-slate-800/80 text-[10px] font-extrabold uppercase tracking-wider text-gray-500 dark:text-slate-400">
                            <tr>
                                <th class="px-4 py-3 text-left">Reseller &amp; Wilayah</th>
                                <th class="px-3 py-3 text-right">Generate</th>
                                <th class="px-3 py-3 text-right">Terjual / Online</th>
                                <th class="px-3 py-3 text-right">Sisa Stok</th>
                                <th class="px-3 py-3 text-left">Rincian Paket</th>
                                <th class="px-3 py-3 text-right">Modal &amp; Setor ISP</th>
                                <th class="px-3 py-3 text-right">Omzet &amp; Laba</th>
                                <th class="px-4 py-3 text-right print:hidden">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr v-if="resellerSales.length === 0">
                                <td colspan="8" class="px-6 py-12 text-center text-gray-400">
                                    <div class="text-sm font-bold text-gray-600 dark:text-slate-300">Belum ada data reseller yang cocok dengan filter.</div>
                                    <div class="text-xs mt-1">Coba ubah periode tanggal atau reset filter di atas.</div>
                                </td>
                            </tr>

                            <template v-for="row in paginatedResellerSales" :key="row.id">
                                <tr class="hover:bg-gray-50/70 dark:hover:bg-slate-800/40 transition">
                                    <!-- Reseller & Wilayah -->
                                    <td class="px-4 py-3 align-top">
                                        <div class="flex items-start gap-2.5">
                                            <div
                                                class="w-8 h-8 rounded-xl flex items-center justify-center text-xs font-black shrink-0"
                                                :class="row.qty_sold > 0 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : 'bg-gray-100 text-gray-500 dark:bg-slate-800 dark:text-slate-400'"
                                            >
                                                {{ (row.name || 'R').slice(0, 2).toUpperCase() }}
                                            </div>
                                            <div class="min-w-0">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <span class="font-bold text-gray-900 dark:text-white truncate max-w-[180px]">{{ row.name }}</span>
                                                    <span
                                                        class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded"
                                                        :class="row.tier === 'Master Biller'
                                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300'
                                                            : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-400'"
                                                    >
                                                        {{ row.tier }}
                                                    </span>
                                                    <span v-if="!row.is_active" class="text-[9px] font-bold uppercase px-1.5 py-0.5 rounded bg-rose-100 text-rose-700">Nonaktif</span>
                                                </div>
                                                <div class="text-[11px] text-gray-500 dark:text-slate-400 mt-0.5">
                                                    <span>{{ row.area_name }}</span>
                                                    <span v-if="row.phone && row.phone !== '-'"> &bull; {{ row.phone }}</span>
                                                </div>
                                                <div class="text-[10px] text-gray-400 mt-0.5">
                                                    Saldo Dompet: <strong class="text-gray-700 dark:text-slate-300">Rp {{ formatRupiah(row.balance) }}</strong>
                                                </div>
                                            </div>
                                        </div>
                                    </td>

                                    <!-- Generate -->
                                    <td class="px-3 py-3 text-right align-top tabular-nums">
                                        <div class="font-black text-gray-900 dark:text-white">{{ formatNumber(row.qty_generated) }} pcs</div>
                                        <div v-if="row.last_activity_at" class="text-[10px] text-gray-400 mt-0.5">
                                            {{ formatShortDate(row.last_activity_at) }}
                                        </div>
                                    </td>

                                    <!-- Terjual / Online -->
                                    <td class="px-3 py-3 text-right align-top tabular-nums">
                                        <div class="font-black text-emerald-700 dark:text-emerald-400">{{ formatNumber(row.qty_sold) }} pcs</div>
                                        <div class="mt-1 flex items-center justify-end gap-1.5">
                                            <div class="w-14 h-1.5 bg-gray-100 dark:bg-slate-800 rounded-full overflow-hidden">
                                                <div
                                                    class="h-full bg-emerald-500 rounded-full"
                                                    :style="{ width: Math.min(100, row.sell_through_rate) + '%' }"
                                                ></div>
                                            </div>
                                            <span class="text-[10px] font-bold text-gray-500">{{ row.sell_through_rate }}%</span>
                                        </div>
                                        <div v-if="row.qty_online > 0" class="text-[10px] font-bold text-emerald-600 mt-0.5">
                                            ● {{ row.qty_online }} Online
                                        </div>
                                        <div v-if="row.qty_expired > 0" class="text-[10px] font-semibold text-rose-500 mt-0.5">
                                            ⏱ {{ row.qty_expired }} Expired
                                        </div>
                                    </td>

                                    <!-- Sisa Stok -->
                                    <td class="px-3 py-3 text-right align-top tabular-nums">
                                        <div class="font-bold text-purple-700 dark:text-purple-400">{{ formatNumber(row.qty_available) }} pcs</div>
                                        <div class="text-[10px] text-gray-400 mt-0.5">Rp {{ formatRupiah(row.stock_value) }}</div>
                                        <div v-if="row.qty_expired_unused > 0" class="text-[10px] text-rose-500 font-semibold">
                                            Exp hangus: {{ row.qty_expired_unused }}
                                        </div>
                                    </td>

                                    <!-- Rincian Paket -->
                                    <td class="px-3 py-3 align-top max-w-[230px]">
                                        <div v-if="row.profile_breakdown.length > 0" class="flex flex-wrap gap-1">
                                            <span
                                                v-for="pb in row.profile_breakdown.slice(0, 3)"
                                                :key="pb.profile_id"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-semibold bg-indigo-50/80 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-100 dark:border-indigo-900/50"
                                            >
                                                <span>{{ pb.profile_name }}:</span>
                                                <strong>{{ pb.qty_sold }}/{{ pb.qty_generated }}</strong>
                                            </span>
                                            <span
                                                v-if="row.profile_breakdown.length > 3"
                                                class="text-[10px] font-bold text-gray-400 px-1"
                                            >
                                                +{{ row.profile_breakdown.length - 3 }} paket
                                            </span>
                                        </div>
                                        <span v-else class="text-[11px] italic text-gray-400">Belum ada voucher</span>
                                    </td>

                                    <!-- Modal & Setor ISP -->
                                    <td class="px-3 py-3 text-right align-top tabular-nums">
                                        <div class="font-black text-blue-700 dark:text-blue-400">Rp {{ formatRupiah(row.modal_generated) }}</div>
                                        <div class="text-[10px] font-bold text-indigo-600 dark:text-indigo-400 mt-0.5">Setor ke ISP: Rp {{ formatRupiah(row.modal_sold) }}</div>
                                        <div v-if="Number(row.consignment_all_unsettled_amount || 0) > 0" class="mt-1 flex flex-col items-end gap-0.5">
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300 border border-amber-200 dark:border-amber-700">
                                                🤝 Sisa Setor: Rp {{ formatRupiah(row.consignment_all_unsettled_amount) }}
                                            </span>
                                            <span v-if="row.consignment_is_partial" class="inline-flex items-center px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-sky-100 text-sky-800 dark:bg-sky-900/50 dark:text-sky-300 border border-sky-200 dark:border-sky-700">
                                                💳 Sebagian (Rp {{ formatRupiah(row.consignment_settled_amount) }} masuk)
                                            </span>
                                        </div>
                                        <div v-else-if="Number(row.consignment_settled_amount || 0) > 0" class="mt-1 inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-700 dark:bg-teal-900/40 dark:text-teal-300 border border-teal-200 dark:border-teal-700">
                                            ✓ Konsinyasi Lunas: Rp {{ formatRupiah(row.consignment_settled_amount) }}
                                        </div>
                                    </td>

                                    <!-- Omzet & Laba -->
                                    <td class="px-3 py-3 text-right align-top tabular-nums">
                                        <div class="font-black text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(row.omzet_sold) }}</div>
                                        <div class="text-[10px] font-bold text-amber-600 dark:text-amber-400 mt-0.5">
                                            Laba: Rp {{ formatRupiah(row.profit_sold) }}
                                        </div>
                                    </td>

                                    <!-- Aksi -->
                                    <td class="px-4 py-3 text-right align-top whitespace-nowrap print:hidden">
                                        <div class="inline-flex items-center gap-1 flex-wrap justify-end">
                                            <button
                                                v-if="canSettleConsignment && Number(row.consignment_effective_remaining ?? row.consignment_all_unsettled_amount ?? 0) > 0"
                                                type="button"
                                                @click="openSettleModal(row)"
                                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-extrabold bg-emerald-600 hover:bg-emerald-700 text-white shadow-xs transition cursor-pointer"
                                                :title="`Terima setoran konsinyasi Rp ${formatRupiah(row.consignment_effective_remaining ?? row.consignment_all_unsettled_amount)}`"
                                            >
                                                💰 Terima Setoran
                                            </button>
                                            <a
                                                v-else-if="Number(row.consignment_pending_amount || 0) > 0"
                                                href="/reseller-settlements?tab=pending&type=consignment"
                                                class="px-2 py-1.5 rounded-lg text-[10px] font-extrabold bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800"
                                            >
                                                ⏳ Pending Rp {{ formatRupiah(row.consignment_pending_amount) }}
                                            </a>
                                            <button
                                                v-if="row.profile_breakdown.length > 0"
                                                type="button"
                                                @click="toggleExpand(row.id)"
                                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition cursor-pointer"
                                                :class="expandedIds.includes(row.id)
                                                    ? 'bg-indigo-50 border-indigo-200 text-indigo-700 dark:bg-indigo-900/40 dark:border-indigo-700 dark:text-indigo-300'
                                                    : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50 dark:bg-slate-800 dark:border-slate-700 dark:text-slate-300'"
                                            >
                                                {{ expandedIds.includes(row.id) ? 'Tutup' : 'Paket' }}
                                            </button>
                                            <button
                                                v-if="row.qty_generated > 0"
                                                type="button"
                                                @click="openDetailModal(row)"
                                                class="px-2.5 py-1.5 rounded-lg text-[11px] font-bold bg-indigo-600 hover:bg-indigo-700 text-white transition cursor-pointer"
                                            >
                                                Voucher
                                            </button>
                                        </div>
                                    </td>
                                </tr>

                                <!-- Baris Expandable: Rincian Per Profil Paket untuk Reseller ini -->
                                <tr v-if="expandedIds.includes(row.id) && row.profile_breakdown.length > 0" class="bg-indigo-50/30 dark:bg-slate-800/50">
                                    <td colspan="8" class="px-6 py-3">
                                        <div class="text-[11px] font-bold text-indigo-800 dark:text-indigo-300 mb-2">
                                            Rincian Profil Voucher — {{ row.name }}
                                        </div>
                                        <div class="overflow-x-auto rounded-xl border border-indigo-100 dark:border-slate-700 bg-white dark:bg-slate-900">
                                            <table class="min-w-full divide-y divide-gray-100 dark:divide-slate-800 text-[11px]">
                                                <thead class="bg-gray-50 dark:bg-slate-800 text-[10px] uppercase text-gray-500">
                                                    <tr>
                                                        <th class="px-3 py-2 text-left">Profil Paket</th>
                                                        <th class="px-3 py-2 text-left">Durasi</th>
                                                        <th class="px-3 py-2 text-right">Generate</th>
                                                        <th class="px-3 py-2 text-right">Terjual</th>
                                                        <th class="px-3 py-2 text-right">Sisa Stok</th>
                                                        <th class="px-3 py-2 text-right">Modal ISP (Gen)</th>
                                                        <th class="px-3 py-2 text-right">Omzet Terjual</th>
                                                        <th class="px-3 py-2 text-right">Setor ke ISP</th>
                                                        <th class="px-3 py-2 text-right">Laba Reseller</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100 dark:divide-slate-800 tabular-nums">
                                                    <tr v-for="pb in row.profile_breakdown" :key="pb.profile_id">
                                                        <td class="px-3 py-2 font-bold text-gray-900 dark:text-white">{{ pb.profile_name }}</td>
                                                        <td class="px-3 py-2 text-gray-500">{{ pb.profile_duration }}</td>
                                                        <td class="px-3 py-2 text-right font-semibold">{{ formatNumber(pb.qty_generated) }}</td>
                                                        <td class="px-3 py-2 text-right font-bold text-emerald-700 dark:text-emerald-400">{{ formatNumber(pb.qty_sold) }}</td>
                                                        <td class="px-3 py-2 text-right text-purple-700 dark:text-purple-400">{{ formatNumber(pb.qty_available) }}</td>
                                                        <td class="px-3 py-2 text-right font-semibold text-blue-700 dark:text-blue-400">Rp {{ formatRupiah(pb.modal_generated) }}</td>
                                                        <td class="px-3 py-2 text-right font-bold text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(pb.omzet_sold) }}</td>
                                                        <td class="px-3 py-2 text-right font-bold text-indigo-700 dark:text-indigo-400">
                                                            <div>Rp {{ formatRupiah(pb.modal_sold) }}</div>
                                                            <div v-if="Number(pb.consignment_unsettled_amount || 0) > 0" class="text-[9px] font-extrabold text-amber-700 dark:text-amber-300">
                                                                Belum setor: Rp {{ formatRupiah(pb.consignment_unsettled_amount) }}
                                                            </div>
                                                            <div v-else-if="Number(pb.consignment_settled_amount || 0) > 0" class="text-[9px] font-bold text-teal-700 dark:text-teal-300">
                                                                ✓ Disetor: Rp {{ formatRupiah(pb.consignment_settled_amount) }}
                                                            </div>
                                                        </td>
                                                        <td class="px-3 py-2 text-right font-bold text-amber-600 dark:text-amber-400">Rp {{ formatRupiah(pb.profit_sold) }}</td>
                                                    </tr>
                                                </tbody>
                                                <tfoot class="bg-indigo-50/60 dark:bg-slate-800/80 border-t border-indigo-100 dark:border-slate-700 font-black tabular-nums">
                                                    <tr>
                                                        <td colspan="2" class="px-3 py-2 text-left text-[10px] uppercase text-indigo-900 dark:text-indigo-300">Total {{ row.name }}</td>
                                                        <td class="px-3 py-2 text-right text-gray-900 dark:text-white">{{ formatNumber(row.qty_generated) }}</td>
                                                        <td class="px-3 py-2 text-right text-emerald-700 dark:text-emerald-400">{{ formatNumber(row.qty_sold) }}</td>
                                                        <td class="px-3 py-2 text-right text-purple-700 dark:text-purple-400">{{ formatNumber(row.qty_available) }}</td>
                                                        <td class="px-3 py-2 text-right text-blue-700 dark:text-blue-400">Rp {{ formatRupiah(row.modal_generated) }}</td>
                                                        <td class="px-3 py-2 text-right text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(row.omzet_sold) }}</td>
                                                        <td class="px-3 py-2 text-right text-indigo-700 dark:text-indigo-400">Rp {{ formatRupiah(row.modal_sold) }}</td>
                                                        <td class="px-3 py-2 text-right text-amber-600 dark:text-amber-400">Rp {{ formatRupiah(row.profit_sold) }}</td>
                                                    </tr>
                                                </tfoot>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                        <tfoot v-if="resellerSales.length > 0" class="bg-gray-50 dark:bg-slate-800/90 font-black text-gray-900 dark:text-white border-t-2 border-gray-200 dark:border-slate-700 tabular-nums">
                            <tr>
                                <td class="px-4 py-3 text-left text-xs uppercase">Grand Total ({{ resellerSales.length }} Reseller)</td>
                                <td class="px-3 py-3 text-right">{{ formatNumber(summary.qty_generated) }} pcs</td>
                                <td class="px-3 py-3 text-right text-emerald-700 dark:text-emerald-400">{{ formatNumber(summary.qty_sold) }} pcs ({{ summary.sell_through_rate }}%)</td>
                                <td class="px-3 py-3 text-right text-purple-700 dark:text-purple-400">{{ formatNumber(summary.qty_available) }} pcs</td>
                                <td class="px-3 py-3"></td>
                                <td class="px-3 py-3 text-right">
                                    <div class="text-blue-700 dark:text-blue-400">Rp {{ formatRupiah(summary.modal_generated) }}</div>
                                    <div class="text-[10px] text-indigo-600 dark:text-indigo-400">Setor ke ISP: Rp {{ formatRupiah(summary.modal_sold) }}</div>
                                </td>
                                <td class="px-3 py-3 text-right">
                                    <div class="text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(summary.omzet_sold) }}</div>
                                    <div class="text-[10px] text-amber-600 dark:text-amber-400">Laba: Rp {{ formatRupiah(summary.profit_sold) }}</div>
                                </td>
                                <td class="px-4 py-3 print:hidden"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <!-- Bar Paginasi Utama -->
                <div
                    v-if="totalPages > 1"
                    class="px-5 py-3.5 border-t border-gray-100 dark:border-slate-800 bg-gray-50/50 dark:bg-slate-900/60 flex flex-col sm:flex-row items-center justify-between gap-3 print:hidden"
                >
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        Menampilkan <strong class="text-gray-800 dark:text-slate-200">{{ paginationStart }}–{{ paginationEnd }}</strong> dari
                        <strong class="text-gray-800 dark:text-slate-200">{{ resellerSales.length }}</strong> reseller
                        <span class="text-gray-400 ml-1">(Halaman {{ currentPage }} / {{ totalPages }})</span>
                    </div>
                    <div class="flex items-center gap-1 flex-wrap justify-center">
                        <button
                            type="button"
                            :disabled="currentPage <= 1"
                            @click="goToPage(currentPage - 1)"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                        >
                            &larr; Sebelumnya
                        </button>
                        <template v-for="(p, idx) in visiblePageNumbers" :key="idx">
                            <span v-if="p === '...'" class="px-2 text-xs text-gray-400 select-none">...</span>
                            <button
                                v-else
                                type="button"
                                @click="goToPage(p)"
                                class="min-w-[32px] h-8 px-2.5 rounded-xl text-xs font-bold border transition cursor-pointer"
                                :class="p === currentPage
                                    ? 'bg-indigo-600 border-indigo-600 text-white shadow-xs'
                                    : 'bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200 hover:bg-gray-100 dark:hover:bg-slate-700'"
                            >
                                {{ p }}
                            </button>
                        </template>
                        <button
                            type="button"
                            :disabled="currentPage >= totalPages"
                            @click="goToPage(currentPage + 1)"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed bg-white dark:bg-slate-800 border-gray-200 dark:border-slate-700 text-gray-700 dark:text-slate-200 hover:bg-gray-100 dark:hover:bg-slate-700"
                        >
                            Berikutnya &rarr;
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lembar Cetak Khusus Detail Voucher Reseller (Tampil hanya saat tombol Print di Modal diklik) -->
        <div v-if="isPrintingDetail" class="hidden print:block bg-white text-slate-900 p-2">
            <div class="border-b-2 border-slate-800 pb-3 mb-4 flex items-start justify-between gap-4">
                <div>
                    <div class="text-[10px] font-bold uppercase tracking-widest text-indigo-700">Monitoring Penjualan Voucher Reseller</div>
                    <h1 class="text-lg font-black uppercase text-slate-900 mt-0.5">
                        Detail Voucher — {{ detailModal.resellerName }}
                    </h1>
                    <p class="text-[11px] text-slate-600 mt-1">
                        Area: <strong>{{ detailModal.resellerArea || '-' }}</strong>
                        &bull; Periode: <strong>{{ detailPeriodLabel }}</strong>
                        &bull; Basis: <strong>{{ detailModal.dateBasis === 'used' ? 'Tgl Terpakai' : 'Tgl Generate' }}</strong>
                        &bull; Filter Status: <strong>{{ detailStatusLabel }}</strong>
                        <span v-if="detailModal.search"> &bull; Cari: "<strong>{{ detailModal.search }}</strong>"</span>
                    </p>
                </div>
                <div class="text-right text-[10px] text-slate-600 shrink-0">
                    <div>Dicetak: <strong>{{ printedAt }}</strong></div>
                    <div>Jumlah Data: <strong>{{ formatNumber(detailModal.vouchers.length) }}</strong><span v-if="detailModal.totalCount > detailModal.vouchers.length"> / {{ formatNumber(detailModal.totalCount) }}</span> voucher</div>
                </div>
            </div>

            <div class="grid grid-cols-4 gap-2 mb-3 text-[11px]">
                <div class="border border-slate-300 rounded-lg px-3 py-2 bg-slate-50">
                    <div class="text-[9px] font-bold uppercase text-slate-500">Ringkasan Unit</div>
                    <div class="font-black text-slate-900 tabular-nums mt-0.5">{{ formatNumber(detailModal.statusCounts.all) }} Voucher</div>
                    <div class="text-[9px] text-slate-600">Terjual: {{ detailModal.statusCounts.sold }} &bull; Stok: {{ detailModal.statusCounts.available }} &bull; Exp: {{ detailModal.statusCounts.expired }}</div>
                </div>
                <div class="border border-slate-300 rounded-lg px-3 py-2 bg-slate-50">
                    <div class="text-[9px] font-bold uppercase text-slate-500">Total Modal ISP (Filter)</div>
                    <div class="font-black text-blue-800 tabular-nums mt-0.5">Rp {{ formatRupiah(detailModal.financialSummary.modal_total) }}</div>
                    <div class="text-[9px] text-slate-600">Terjual (Setor): Rp {{ formatRupiah(detailModal.financialSummary.sold_modal_total) }}</div>
                </div>
                <div class="border border-slate-300 rounded-lg px-3 py-2 bg-slate-50">
                    <div class="text-[9px] font-bold uppercase text-slate-500">Total Harga Jual</div>
                    <div class="font-black text-emerald-800 tabular-nums mt-0.5">Rp {{ formatRupiah(detailModal.financialSummary.sell_total) }}</div>
                    <div class="text-[9px] text-slate-600">Omzet Terjual: Rp {{ formatRupiah(detailModal.financialSummary.sold_sell_total) }}</div>
                </div>
                <div class="border border-slate-300 rounded-lg px-3 py-2 bg-slate-50">
                    <div class="text-[9px] font-bold uppercase text-slate-500">Total Laba Reseller</div>
                    <div class="font-black text-amber-700 tabular-nums mt-0.5">Rp {{ formatRupiah(detailModal.financialSummary.profit_total) }}</div>
                    <div class="text-[9px] text-slate-600">Laba Terjual: Rp {{ formatRupiah(detailModal.financialSummary.sold_profit_total) }}</div>
                </div>
            </div>

            <table class="w-full border-collapse text-[10px]">
                <thead>
                    <tr class="bg-slate-100 border-y border-slate-400 text-slate-700 uppercase">
                        <th class="py-1.5 px-2 text-center w-8">No</th>
                        <th class="py-1.5 px-2 text-left">Kode / User</th>
                        <th class="py-1.5 px-2 text-left">Profil</th>
                        <th class="py-1.5 px-2 text-center">Status</th>
                        <th class="py-1.5 px-2 text-right whitespace-nowrap">Modal ISP</th>
                        <th class="py-1.5 px-2 text-right whitespace-nowrap">Harga Jual</th>
                        <th class="py-1.5 px-2 text-right whitespace-nowrap">Laba</th>
                        <th class="py-1.5 px-2 text-left whitespace-nowrap">Tgl Generate</th>
                        <th class="py-1.5 px-2 text-left whitespace-nowrap">Tgl Terpakai</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 tabular-nums">
                    <tr v-for="(v, idx) in detailModal.vouchers" :key="'p-' + v.id">
                        <td class="py-1.5 px-2 text-center text-slate-500">{{ idx + 1 }}</td>
                        <td class="py-1.5 px-2 font-mono font-bold text-slate-900 whitespace-nowrap">
                            {{ v.code || v.username }}
                            <div v-if="v.buyer_name" class="font-sans text-[9px] font-normal text-slate-600">{{ v.buyer_name }}</div>
                        </td>
                        <td class="py-1.5 px-2 text-slate-800">{{ v.profile_name }} ({{ v.profile_duration || '-' }})</td>
                        <td class="py-1.5 px-2 text-center whitespace-nowrap">
                            <span class="font-bold">
                                {{ (v.status === 'expired' && (v.is_sold || v.used_at)) ? 'TERJUAL / EXPIRED' : (v.is_sold || v.status === 'used' || v.used_at) ? 'TERJUAL' : v.status === 'available' ? 'STOK' : 'EXPIRED' }}
                            </span>
                            <span v-if="v.payment_method === 'consignment'" class="text-[9px] text-slate-600">
                                ({{ v.consignment_settled_at ? 'Disetor' : Number(v.consignment_paid_amount || 0) > 0 ? 'Dicicil' : 'Konsinyasi' }})
                            </span>
                        </td>
                        <td class="py-1.5 px-2 text-right whitespace-nowrap">Rp {{ formatRupiah(v.modal_price) }}</td>
                        <td class="py-1.5 px-2 text-right font-semibold whitespace-nowrap">Rp {{ formatRupiah(v.sell_price) }}</td>
                        <td class="py-1.5 px-2 text-right whitespace-nowrap">Rp {{ formatRupiah(v.fee_reseller) }}</td>
                        <td class="py-1.5 px-2 whitespace-nowrap">{{ formatDateTimeCompact(v.created_at) }}</td>
                        <td class="py-1.5 px-2 whitespace-nowrap">
                            {{ v.used_at ? formatDateTimeCompact(v.used_at) : '-' }}
                            <span v-if="v.expires_at" class="text-[9px] text-slate-500">({{ v.status === 'expired' ? 'Habis' : 's/d' }} {{ formatDateTimeCompact(v.expires_at) }})</span>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="bg-slate-100 border-t-2 border-slate-500 font-black tabular-nums">
                        <td colspan="4" class="py-2 px-2 text-left uppercase">Total ({{ formatNumber(detailModal.vouchers.length) }} Voucher)</td>
                        <td class="py-2 px-2 text-right whitespace-nowrap">Rp {{ formatRupiah(detailDisplayedTotals.modal) }}</td>
                        <td class="py-2 px-2 text-right whitespace-nowrap">Rp {{ formatRupiah(detailDisplayedTotals.sell) }}</td>
                        <td class="py-2 px-2 text-right whitespace-nowrap">Rp {{ formatRupiah(detailDisplayedTotals.profit) }}</td>
                        <td colspan="2" class="py-2 px-2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Modal Drill-Down Daftar Voucher Reseller -->
        <Teleport to="body">
            <div v-if="detailModal.open" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-5 bg-slate-900/65 backdrop-blur-xs print:hidden" @click.self="closeDetailModal">
                <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-slate-200 dark:border-slate-700 w-full max-w-6xl max-h-[90vh] flex flex-col overflow-hidden">
                    <!-- Header Modal -->
                    <div class="px-5 py-4 border-b border-slate-200/80 dark:border-slate-800 bg-gradient-to-r from-slate-50 via-indigo-50/40 to-white dark:from-slate-900 dark:via-indigo-950/30 dark:to-slate-900 flex flex-wrap items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center text-sm font-black shadow-xs shrink-0">
                                {{ (detailModal.resellerName || 'R').slice(0, 2).toUpperCase() }}
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-base font-black text-slate-900 dark:text-white truncate">
                                        Detail Voucher — {{ detailModal.resellerName }}
                                    </h3>
                                    <span v-if="detailModal.resellerArea && detailModal.resellerArea !== '-'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                        📍 {{ detailModal.resellerArea }}
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 flex flex-wrap items-center gap-1.5">
                                    <span>Periode <strong>{{ detailPeriodLabel }}</strong></span>
                                    <span>&bull;</span>
                                    <span class="font-semibold text-indigo-700 dark:text-indigo-300">{{ detailModal.dateBasis === 'used' ? 'Tgl Terpakai' : 'Tgl Generate' }}</span>
                                    <span>&bull;</span>
                                    <span>Total <strong>{{ formatNumber(detailModal.totalCount) }}</strong> voucher</span>
                                    <span v-if="detailModal.totalCount > detailModal.showingLimit" class="text-amber-600 font-semibold">(menampilkan {{ detailModal.showingLimit }} terbaru)</span>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="printDetailVouchers"
                                :disabled="detailModal.loading || detailModal.printing || detailModal.vouchers.length === 0"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-900 dark:bg-indigo-600 dark:hover:bg-indigo-700 text-white shadow-xs transition cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                                title="Cetak semua voucher sesuai filter aktif"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                                </svg>
                                <span>{{ detailModal.printing ? 'Menyiapkan...' : 'Print' }}</span>
                            </button>
                            <button
                                type="button"
                                @click="closeDetailModal"
                                class="p-2 rounded-xl text-slate-400 hover:bg-slate-200/60 dark:hover:bg-slate-800 hover:text-slate-700 dark:hover:text-slate-200 transition cursor-pointer"
                                title="Tutup"
                            >
                                ✕
                            </button>
                        </div>
                    </div>

                    <!-- Filter Status, Search & Filter Tanggal -->
                    <div class="px-5 py-3 bg-slate-50/90 dark:bg-slate-800/60 border-b border-slate-200/70 dark:border-slate-800 space-y-2.5 shrink-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-for="st in [
                                        { key: 'all', label: 'Semua' },
                                        { key: 'sold', label: 'Terjual / Terpakai' },
                                        { key: 'available', label: 'Stok Tersedia' },
                                        { key: 'expired', label: 'Expired' },
                                    ]"
                                    :key="st.key"
                                    type="button"
                                    @click="changeDetailStatus(st.key)"
                                    class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer inline-flex items-center gap-1.5"
                                    :class="detailModal.status === st.key
                                        ? 'bg-indigo-600 text-white shadow-xs'
                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                >
                                    <span>{{ st.label }}</span>
                                    <span
                                        class="px-1.5 py-0.2 rounded-full text-[10px] font-extrabold tabular-nums"
                                        :class="detailModal.status === st.key
                                            ? 'bg-white/20 text-white'
                                            : 'bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300'"
                                    >
                                        {{ detailModal.statusCounts?.[st.key] ?? 0 }}
                                    </span>
                                </button>
                            </div>
                            <div class="relative w-full sm:w-64">
                                <input
                                    v-model="detailModal.search"
                                    @input="onDetailSearchInput"
                                    type="text"
                                    placeholder="Cari kode / profil / pembeli..."
                                    class="w-full pl-3 pr-7 py-1.5 text-xs rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-slate-800 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                />
                                <button
                                    v-if="detailModal.search"
                                    type="button"
                                    @click="detailModal.search = ''; detailModal.page = 1; fetchDetailVouchers()"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs font-bold cursor-pointer"
                                    title="Hapus pencarian"
                                >
                                    ✕
                                </button>
                            </div>
                        </div>

                        <!-- Filter Tanggal di dalam Modal -->
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-200/70 dark:border-slate-700/70">
                            <div class="flex flex-wrap items-center gap-1">
                                <button
                                    v-for="preset in periodPresets"
                                    :key="'dt-' + preset.key"
                                    type="button"
                                    @click="selectDetailPreset(preset.key)"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                    :class="detailModal.period === preset.key && !detailModal.customDateActive
                                        ? 'bg-slate-800 text-white dark:bg-indigo-500'
                                        : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                >
                                    {{ preset.label }}
                                </button>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <div class="inline-flex items-center gap-1 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-2 py-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Dari</span>
                                    <input
                                        v-model="detailModal.startDate"
                                        @change="onDetailDateInputChange"
                                        type="date"
                                        class="border-0 p-0 bg-transparent text-[11px] font-semibold text-slate-800 dark:text-slate-100 focus:ring-0"
                                    />
                                </div>
                                <span class="text-xs text-slate-400 font-bold">&ndash;</span>
                                <div class="inline-flex items-center gap-1 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl px-2 py-1">
                                    <span class="text-[10px] font-bold uppercase text-slate-400">Sampai</span>
                                    <input
                                        v-model="detailModal.endDate"
                                        @change="onDetailDateInputChange"
                                        type="date"
                                        class="border-0 p-0 bg-transparent text-[11px] font-semibold text-slate-800 dark:text-slate-100 focus:ring-0"
                                    />
                                </div>
                                <div class="inline-flex items-center bg-slate-200/70 dark:bg-slate-800 p-0.5 rounded-lg">
                                    <button
                                        type="button"
                                        @click="setDetailDateBasis('created')"
                                        class="px-2 py-1 rounded-md text-[10px] font-bold transition cursor-pointer"
                                        :class="detailModal.dateBasis === 'created'
                                            ? 'bg-white dark:bg-slate-700 text-indigo-700 dark:text-indigo-300 shadow-2xs'
                                            : 'text-slate-500 dark:text-slate-400'"
                                    >
                                        Tgl Generate
                                    </button>
                                    <button
                                        type="button"
                                        @click="setDetailDateBasis('used')"
                                        class="px-2 py-1 rounded-md text-[10px] font-bold transition cursor-pointer"
                                        :class="detailModal.dateBasis === 'used'
                                            ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-2xs'
                                            : 'text-slate-500 dark:text-slate-400'"
                                    >
                                        Tgl Terpakai
                                    </button>
                                </div>
                                <button
                                    type="button"
                                    @click="resetDetailFilters"
                                    title="Reset filter modal ke default halaman"
                                    class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 text-[11px] font-bold transition cursor-pointer"
                                >
                                    ↺ Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Mini Ringkasan Keuangan Modal -->
                    <div class="px-5 py-2.5 bg-white dark:bg-slate-900 border-b border-slate-100 dark:border-slate-800 grid grid-cols-2 lg:grid-cols-4 gap-2 shrink-0">
                        <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 px-3 py-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Filter Aktif</div>
                            <div class="text-xs font-black text-slate-900 dark:text-white tabular-nums mt-0.5">
                                {{ formatNumber(detailModal.totalCount) }} Voucher
                                <span class="text-[10px] font-semibold text-slate-500 ml-1">({{ detailStatusLabel }})</span>
                            </div>
                        </div>
                        <div class="rounded-xl border border-blue-100 dark:border-blue-900/40 bg-blue-50/50 dark:bg-blue-950/20 px-3 py-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-blue-600 dark:text-blue-400">Modal ISP (Daftar Ini)</div>
                            <div class="text-xs font-black text-blue-800 dark:text-blue-300 tabular-nums mt-0.5">
                                Rp {{ formatRupiah(detailModal.financialSummary.modal_total) }}
                                <span class="text-[10px] font-semibold text-indigo-600 dark:text-indigo-400 ml-1">&bull; Setor: Rp {{ formatRupiah(detailModal.financialSummary.sold_modal_total) }}</span>
                            </div>
                        </div>
                        <div class="rounded-xl border border-emerald-100 dark:border-emerald-900/40 bg-emerald-50/50 dark:bg-emerald-950/20 px-3 py-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Harga Jual / Omzet</div>
                            <div class="text-xs font-black text-emerald-800 dark:text-emerald-300 tabular-nums mt-0.5">
                                Rp {{ formatRupiah(detailModal.financialSummary.sell_total) }}
                                <span class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 ml-1">&bull; Terjual: Rp {{ formatRupiah(detailModal.financialSummary.sold_sell_total) }}</span>
                            </div>
                        </div>
                        <div class="rounded-xl border border-amber-100 dark:border-amber-900/40 bg-amber-50/50 dark:bg-amber-950/20 px-3 py-1.5">
                            <div class="text-[10px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">Laba Reseller</div>
                            <div class="text-xs font-black text-amber-700 dark:text-amber-300 tabular-nums mt-0.5">
                                Rp {{ formatRupiah(detailModal.financialSummary.profit_total) }}
                                <span class="text-[10px] font-semibold text-amber-600 dark:text-amber-400 ml-1">&bull; Terjual: Rp {{ formatRupiah(detailModal.financialSummary.sold_profit_total) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Tabel Elegan Modal -->
                    <div class="flex-1 overflow-y-auto overflow-x-auto">
                        <div v-if="detailModal.loading" class="py-14 text-center text-xs font-semibold text-slate-500">
                            Memuat daftar voucher...
                        </div>
                        <div v-else-if="detailModal.error" class="py-14 text-center text-xs text-rose-600 font-semibold">
                            {{ detailModal.error }}
                        </div>
                        <table v-else class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800 text-xs">
                            <thead class="bg-slate-100/95 dark:bg-slate-800/95 backdrop-blur-xs text-[10px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300 sticky top-0 z-10 border-b border-slate-200 dark:border-slate-700">
                                <tr>
                                    <th class="pl-5 pr-2 py-3 text-center whitespace-nowrap w-10">No</th>
                                    <th class="px-3 py-3 text-left whitespace-nowrap">Kode / User</th>
                                    <th class="px-3 py-3 text-left whitespace-nowrap">Profil Paket</th>
                                    <th class="px-3 py-3 text-center whitespace-nowrap">Status</th>
                                    <th class="px-3 py-3 text-right whitespace-nowrap">Modal ISP</th>
                                    <th class="px-3 py-3 text-right whitespace-nowrap">Harga Jual</th>
                                    <th class="px-3 py-3 text-right whitespace-nowrap">Laba</th>
                                    <th class="px-3 py-3 text-left whitespace-nowrap">Tgl Generate</th>
                                    <th class="pl-3 pr-5 py-3 text-left whitespace-nowrap">Tgl Terpakai</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80 tabular-nums bg-white dark:bg-slate-900">
                                <tr v-if="detailModal.vouchers.length === 0">
                                    <td colspan="9" class="px-5 py-12 text-center text-slate-400 font-medium">
                                        Tidak ada voucher pada status dan rentang tanggal ini.
                                    </td>
                                </tr>
                                <tr
                                    v-for="(v, idx) in paginatedDetailVouchers"
                                    :key="v.id"
                                    class="transition-colors hover:bg-indigo-50/40 dark:hover:bg-slate-800/50 odd:bg-white even:bg-slate-50/40 dark:odd:bg-slate-900 dark:even:bg-slate-800/20"
                                >
                                    <td class="pl-5 pr-2 py-2.5 text-center text-[11px] font-semibold text-slate-400 whitespace-nowrap">
                                        {{ ((detailModal.page - 1) * (detailModal.perPage || 15)) + idx + 1 }}
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="font-mono font-black text-slate-900 dark:text-white tracking-wide">{{ v.code || v.username }}</div>
                                        <div v-if="v.buyer_name" class="text-[10px] font-semibold text-slate-500 dark:text-slate-400 mt-0.5">
                                            👤 {{ v.buyer_name }}
                                        </div>
                                        <div v-if="v.creator_name" class="text-[10px] text-indigo-600/80 dark:text-indigo-400 mt-0.5">
                                            ✍️ {{ v.creator_name }}
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5">
                                        <div class="font-bold text-slate-800 dark:text-slate-200 leading-snug">{{ v.profile_name }}</div>
                                        <span v-if="v.profile_duration" class="inline-block mt-0.5 px-1.5 py-0.2 rounded text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400">
                                            ⏱ {{ v.profile_duration }}
                                        </span>
                                    </td>
                                    <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                        <div class="inline-flex items-center justify-center gap-1">
                                            <template v-if="v.status === 'expired' && (v.is_sold || v.used_at)">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-100 text-emerald-800 border border-emerald-200/80">
                                                    Terjual
                                                </span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-rose-100 text-rose-700 border border-rose-200/80">
                                                    Expired
                                                </span>
                                            </template>
                                            <span
                                                v-else
                                                class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase border"
                                                :class="(v.is_sold || v.status === 'used' || v.used_at)
                                                    ? 'bg-emerald-100 text-emerald-800 border-emerald-200/80'
                                                    : v.status === 'available'
                                                        ? 'bg-purple-100 text-purple-800 border-purple-200/80'
                                                        : 'bg-rose-100 text-rose-700 border-rose-200/80'"
                                            >
                                                {{ (v.is_sold || v.status === 'used' || v.used_at) ? 'Terjual' : v.status === 'available' ? 'Stok' : 'Expired' }}
                                            </span>
                                        </div>
                                        <div v-if="v.payment_method === 'consignment'" class="mt-1">
                                            <span v-if="v.consignment_settled_at" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                                ✓ Disetor
                                            </span>
                                            <span v-else-if="Number(v.consignment_paid_amount || 0) > 0" class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-sky-50 text-sky-700 border border-sky-200">
                                                💳 Dicicil Rp {{ formatRupiah(v.consignment_paid_amount) }}
                                            </span>
                                            <span v-else class="px-1.5 py-0.5 rounded text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                                🤝 Konsinyasi
                                            </span>
                                        </div>
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap font-semibold text-blue-700 dark:text-blue-400">
                                        Rp {{ formatRupiah(v.modal_price) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap font-extrabold text-slate-900 dark:text-white">
                                        Rp {{ formatRupiah(v.sell_price) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap font-bold text-amber-600 dark:text-amber-400">
                                        Rp {{ formatRupiah(v.fee_reseller) }}
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">
                                        <div class="text-[11px] font-semibold text-slate-700 dark:text-slate-300">{{ formatDateOnly(v.created_at) }}</div>
                                        <div class="text-[10px] text-slate-400">{{ formatTimeOnly(v.created_at) }} WIB</div>
                                    </td>
                                    <td class="pl-3 pr-5 py-2.5 whitespace-nowrap">
                                        <template v-if="v.used_at">
                                            <div class="text-[11px] font-semibold text-slate-800 dark:text-slate-200">
                                                {{ formatDateOnly(v.used_at) }} <span class="text-slate-400 font-normal">&bull; {{ formatTimeOnly(v.used_at) }}</span>
                                            </div>
                                            <div v-if="v.expires_at" class="text-[10px]" :class="v.status === 'expired' ? 'text-rose-600 font-bold' : 'text-slate-400'">
                                                {{ v.status === 'expired' ? 'Habis:' : 's.d.' }} {{ formatDateTimeCompact(v.expires_at) }}
                                            </div>
                                        </template>
                                        <span v-else class="text-[11px] text-slate-400">-</span>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot v-if="detailModal.vouchers.length > 0" class="bg-slate-100/90 dark:bg-slate-800/90 border-t-2 border-slate-200 dark:border-slate-700 font-black tabular-nums sticky bottom-0">
                                <tr>
                                    <td colspan="4" class="pl-5 pr-3 py-2.5 text-left text-[11px] uppercase text-slate-700 dark:text-slate-200">
                                        Total {{ formatNumber(detailModal.totalCount) }} Voucher (Filter Aktif)
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap text-blue-700 dark:text-blue-400">
                                        Rp {{ formatRupiah(detailModal.financialSummary.modal_total) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap text-slate-900 dark:text-white">
                                        Rp {{ formatRupiah(detailModal.financialSummary.sell_total) }}
                                    </td>
                                    <td class="px-3 py-2.5 text-right whitespace-nowrap text-amber-600 dark:text-amber-400">
                                        Rp {{ formatRupiah(detailModal.financialSummary.profit_total) }}
                                    </td>
                                    <td colspan="2" class="pr-5"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Paginasi Modal Detail Voucher -->
                    <div
                        v-if="!detailModal.loading"
                        class="px-5 py-3 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50 dark:bg-slate-800/60 flex flex-wrap items-center justify-between gap-2 text-xs shrink-0"
                    >
                        <div class="flex items-center gap-3">
                            <span class="text-slate-500 dark:text-slate-400">
                                Hal. <strong class="text-slate-800 dark:text-slate-200">{{ detailModal.page }}</strong> / {{ detailTotalPages }}
                                ({{ formatNumber(detailModal.vouchers.length) }} voucher dimuat)
                            </span>
                            <select
                                v-model.number="detailModal.perPage"
                                @change="detailModal.page = 1"
                                class="rounded-lg border-slate-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-[11px] font-bold py-1 pl-2 pr-6"
                            >
                                <option :value="15">15 / hal</option>
                                <option :value="30">30 / hal</option>
                                <option :value="50">50 / hal</option>
                                <option :value="0">Semua</option>
                            </select>
                        </div>
                        <div v-if="detailTotalPages > 1" class="flex items-center gap-1.5">
                            <button
                                type="button"
                                :disabled="detailModal.page <= 1"
                                @click="detailModal.page--"
                                class="px-3 py-1.5 rounded-lg font-bold border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 disabled:opacity-40 cursor-pointer hover:bg-slate-100"
                            >
                                &larr; Prev
                            </button>
                            <button
                                type="button"
                                :disabled="detailModal.page >= detailTotalPages"
                                @click="detailModal.page++"
                                class="px-3 py-1.5 rounded-lg font-bold border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 disabled:opacity-40 cursor-pointer hover:bg-slate-100"
                            >
                                Next &rarr;
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Terima Setoran Konsinyasi / Titip Jual (Lunas & Bayar Sebagian) -->
        <Teleport to="body">
            <div v-if="settleModal.open" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs print:hidden" @click.self="closeSettleModal">
                <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-gray-200 dark:border-slate-700 w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 dark:border-slate-800 flex items-center justify-between gap-3 bg-gradient-to-r from-emerald-50 via-teal-50/60 to-white dark:from-emerald-950/40 dark:via-slate-900 dark:to-slate-900 shrink-0">
                        <div>
                            <h3 class="text-base font-black text-gray-900 dark:text-white">
                                💰 Terima Setoran Konsinyasi
                            </h3>
                            <p class="text-xs text-gray-600 dark:text-slate-400 mt-0.5">
                                {{ settleModal.resellerName }} &bull; Hanya voucher konsinyasi yang sudah terjual
                            </p>
                        </div>
                        <button type="button" @click="closeSettleModal" class="p-2 rounded-xl text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800 hover:text-gray-700 cursor-pointer">✕</button>
                    </div>

                    <form @submit.prevent="submitSettleConsignment" class="p-5 space-y-4 overflow-y-auto">
                        <!-- Rincian Voucher Terjual Belum Disetor -->
                        <div class="rounded-xl border border-indigo-100 dark:border-slate-700 bg-indigo-50/40 dark:bg-slate-800/60 p-3 space-y-2">
                            <div class="flex items-center justify-between text-[11px] font-bold text-indigo-900 dark:text-indigo-300">
                                <span>Rincian Sisa Wajib Setor ke ISP</span>
                                <span class="tabular-nums">{{ formatNumber(selectedSettleSummary.qty) }} voucher terjual</span>
                            </div>
                            <div class="divide-y divide-indigo-100/80 dark:divide-slate-700 text-xs">
                                <div v-for="b in settleModal.breakdown" :key="b.profile_id" class="py-1.5 flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-gray-800 dark:text-slate-100">{{ b.profile_name }}</span>
                                        <span class="text-[11px] text-gray-500 ml-1">({{ formatNumber(b.qty) }} pcs)</span>
                                        <span v-if="Number(b.paid_amount || 0) > 0" class="ml-1 text-[10px] font-bold text-sky-700 dark:text-sky-400">
                                            • sudah setor Rp {{ formatRupiah(b.paid_amount) }}
                                        </span>
                                    </div>
                                    <span class="font-extrabold text-indigo-700 dark:text-indigo-300 tabular-nums">Rp {{ formatRupiah(b.amount) }}</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-indigo-200/80 dark:border-slate-600 flex items-center justify-between">
                                <span class="text-xs font-black text-gray-900 dark:text-white uppercase">Sisa Bisa Diterima</span>
                                <span class="text-lg font-black text-indigo-700 dark:text-indigo-300 tabular-nums">Rp {{ formatRupiah(selectedSettleSummary.amount) }}</span>
                            </div>
                            <div v-if="settleModal.pendingAmount > 0" class="rounded-lg bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                                ⏳ Ada setoran <strong>Rp {{ formatRupiah(settleModal.pendingAmount) }}</strong> sedang menunggu validasi di menu Pelunasan Reseller.
                            </div>
                        </div>

                        <!-- Pilih Cakupan Paket (jika lebih dari 1 profil) -->
                        <div v-if="settleModal.breakdown.length > 1">
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Cakupan Paket yang Disetor</label>
                            <select
                                v-model="settleModal.profileId"
                                @change="onSettleScopeChange"
                                class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                            >
                                <option value="">Semua Paket Terjual (Sisa Rp {{ formatRupiah(settleModal.totalAmount) }})</option>
                                <option v-for="b in settleModal.breakdown" :key="b.profile_id" :value="String(b.profile_id)">
                                    Khusus {{ b.profile_name }} — {{ b.qty }} pcs (Sisa Rp {{ formatRupiah(b.amount) }})
                                </option>
                            </select>
                        </div>

                        <!-- Jenis Setoran: Bayar Lunas vs Bayar Sebagian -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1.5">Jenis Setoran</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="setSettlePaymentMode('full')"
                                    class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl border text-xs font-extrabold transition cursor-pointer"
                                    :class="settleModal.paymentMode === 'full'
                                        ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 ring-1 ring-emerald-500/40'
                                        : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-gray-600 dark:text-slate-300 hover:bg-gray-50'"
                                >
                                    <span>✓ Bayar Lunas</span>
                                </button>
                                <button
                                    type="button"
                                    @click="setSettlePaymentMode('partial')"
                                    class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl border text-xs font-extrabold transition cursor-pointer"
                                    :class="settleModal.paymentMode === 'partial'
                                        ? 'border-sky-500 bg-sky-50 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 ring-1 ring-sky-500/40'
                                        : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-gray-600 dark:text-slate-300 hover:bg-gray-50'"
                                >
                                    <span>💳 Bayar Sebagian</span>
                                </button>
                            </div>
                        </div>

                        <!-- Input Nominal Setoran (Bayar Sebagian) -->
                        <div v-if="settleModal.paymentMode === 'partial'" class="rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50/60 dark:bg-sky-950/30 p-3 space-y-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-sky-900 dark:text-sky-300 mb-1">
                                    Nominal Disetor Sekarang (Rp) <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model.number="settleModal.amount"
                                    type="number"
                                    min="1"
                                    :max="selectedSettleSummary.amount"
                                    step="500"
                                    required
                                    placeholder="Masukkan nominal yang diterima..."
                                    class="w-full rounded-xl border-sky-300 dark:border-sky-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white text-sm font-black tabular-nums py-2 px-3 focus:ring-2 focus:ring-sky-500"
                                />
                                <p v-if="settleAmountError" class="text-[11px] font-bold text-rose-600 dark:text-rose-400 mt-1">
                                    ⚠️ {{ settleAmountError }}
                                </p>
                            </div>

                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-[10px] font-bold text-sky-800 dark:text-sky-300 uppercase">Cepat:</span>
                                <button
                                    v-for="pct in [25, 50, 75, 100]"
                                    :key="pct"
                                    type="button"
                                    @click="applySettlePercent(pct)"
                                    class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold border transition cursor-pointer"
                                    :class="pct === 100
                                        ? 'bg-emerald-50 border-emerald-300 text-emerald-700 hover:bg-emerald-100'
                                        : 'bg-white dark:bg-slate-800 border-sky-200 dark:border-sky-700 text-sky-700 dark:text-sky-300 hover:bg-sky-100'"
                                >
                                    {{ pct === 100 ? '100% Lunas' : pct + '%' }}
                                </button>
                            </div>

                            <div class="pt-2 border-t border-sky-200/80 dark:border-sky-800 grid grid-cols-2 gap-2 text-xs">
                                <div class="bg-white dark:bg-slate-900 rounded-lg p-2 border border-sky-100 dark:border-slate-700">
                                    <div class="text-[10px] text-gray-500 font-semibold">Disetor Sekarang</div>
                                    <div class="font-black tabular-nums text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(effectiveSettlePayAmount) }}</div>
                                </div>
                                <div class="bg-white dark:bg-slate-900 rounded-lg p-2 border border-sky-100 dark:border-slate-700">
                                    <div class="text-[10px] text-gray-500 font-semibold">Sisa Setelah Ini</div>
                                    <div class="font-black tabular-nums" :class="settleRemainingAfter > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-400'">
                                        Rp {{ formatRupiah(settleRemainingAfter) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Metode Pembayaran -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1.5">Metode Penerimaan Uang</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label
                                    :class="settleModal.paymentChannel === 'cash' ? 'border-emerald-500 bg-emerald-50/80 dark:bg-emerald-950/40 ring-1 ring-emerald-500/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800'"
                                    class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                >
                                    <input type="radio" value="cash" v-model="settleModal.paymentChannel" class="text-emerald-600 focus:ring-emerald-500">
                                    <span class="font-bold text-gray-900 dark:text-white">💵 Tunai / Cash</span>
                                </label>
                                <label
                                    :class="settleModal.paymentChannel === 'transfer' ? 'border-indigo-500 bg-indigo-50/80 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800'"
                                    class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                >
                                    <input type="radio" value="transfer" v-model="settleModal.paymentChannel" class="text-indigo-600 focus:ring-indigo-500">
                                    <span class="font-bold text-gray-900 dark:text-white">🏦 Transfer Bank</span>
                                </label>
                            </div>
                        </div>

                        <!-- Tanggal Setor & Catatan -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Tanggal Terima Setoran</label>
                                <input
                                    v-model="settleModal.settledDate"
                                    type="date"
                                    required
                                    class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Catatan (Opsional)</label>
                                <input
                                    v-model="settleModal.notes"
                                    type="text"
                                    :placeholder="settleModal.paymentMode === 'partial' ? 'Contoh: Cicilan tahap 1' : 'Contoh: Setoran mingguan'"
                                    class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                                />
                            </div>
                        </div>

                        <!-- Riwayat Setoran Sebelumnya -->
                        <div v-if="(settleModal.recentSettlements || []).length > 0" class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/80 dark:bg-slate-800/50 p-3 space-y-1.5">
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-slate-400">
                                Riwayat Setoran Konsinyasi Terakhir
                            </div>
                            <div class="divide-y divide-gray-200/70 dark:divide-slate-700 text-[11px]">
                                <div v-for="st in settleModal.recentSettlements" :key="st.id" class="py-1 flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="font-bold text-gray-800 dark:text-slate-200">{{ formatDateTime(st.settled_at) }}</span>
                                        <span class="mx-1 text-gray-400">&bull;</span>
                                        <span class="uppercase font-semibold text-gray-600 dark:text-slate-300">{{ st.payment_channel === 'transfer' ? 'Transfer' : 'Tunai' }}</span>
                                        <span v-if="st.status === 'pending'" class="ml-1 px-1.5 py-0.2 rounded text-[9px] font-bold bg-amber-100 text-amber-800">⏳ Pending</span>
                                        <span v-else-if="st.is_partial" class="ml-1 px-1 py-0.2 rounded text-[9px] font-bold bg-sky-100 text-sky-700">✓ Sebagian</span>
                                        <span v-else class="ml-1 px-1 py-0.2 rounded text-[9px] font-bold bg-emerald-100 text-emerald-700">✓ Lunas</span>
                                        <span class="ml-1 text-[10px] text-gray-400">✍️ {{ st.settler_name }}</span>
                                    </div>
                                    <span class="font-black tabular-nums shrink-0" :class="st.status === 'pending' ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400'">Rp {{ formatRupiah(st.amount) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Pembayaran Langsung di Kantor (Khusus Admin / Keuangan) -->
                        <div v-if="canDirectPayConsignment" class="flex items-start bg-indigo-50/80 dark:bg-slate-800/80 p-3 rounded-2xl border border-indigo-100 dark:border-slate-700">
                            <div class="flex items-center h-5">
                                <input
                                    id="direct-consignment-report"
                                    v-model="settleModal.isDirectPayment"
                                    type="checkbox"
                                    class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded cursor-pointer"
                                />
                            </div>
                            <div class="ml-3 text-xs">
                                <label for="direct-consignment-report" class="font-bold text-indigo-900 dark:text-indigo-300 cursor-pointer">
                                    Pembayaran Langsung di Kantor
                                </label>
                                <p class="text-indigo-700 dark:text-slate-400 text-[11px] mt-0.5">
                                    Mencentang ini akan langsung memvalidasi setoran &amp; memasukkannya ke Buku Kas Umum (bypass verifikasi). Jika tidak dicentang, setoran masuk antrean Menunggu Validasi di Pelunasan Reseller.
                                </p>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border px-3 py-2 text-[11px]"
                            :class="settleModal.isDirectPayment
                                ? 'bg-emerald-50/80 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300'
                                : 'bg-amber-50/80 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300'"
                        >
                            <template v-if="settleModal.isDirectPayment">
                                ✓ Uang setoran <strong>Rp {{ formatRupiah(effectiveSettlePayAmount) }}</strong>
                                <span v-if="settleRemainingAfter > 0"> (Bayar Sebagian • Sisa <strong>Rp {{ formatRupiah(settleRemainingAfter) }}</strong>)</span>
                                <span v-else> (Lunas)</span>
                                langsung divalidasi &amp; masuk ke <strong>Buku Kas Umum ISP</strong> (BKM-VCS) tanpa dobel hitung.
                            </template>
                            <template v-else>
                                ⏳ Setoran <strong>Rp {{ formatRupiah(effectiveSettlePayAmount) }}</strong>
                                <span v-if="settleRemainingAfter > 0"> (Bayar Sebagian • Sisa <strong>Rp {{ formatRupiah(settleRemainingAfter) }}</strong>)</span>
                                <span v-else> (Lunas)</span>
                                akan dicatat sebagai <strong>Menunggu Validasi</strong> di menu <strong>Pelunasan Reseller</strong> sebelum masuk Buku Kas Umum.
                            </template>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100 dark:border-slate-800">
                            <button type="button" @click="closeSettleModal" class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 hover:bg-gray-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-gray-700 dark:text-slate-300 cursor-pointer">
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="settleModal.processing || selectedSettleSummary.amount <= 0 || !!settleAmountError"
                                class="px-4 py-2 rounded-xl text-xs font-extrabold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                                :class="settleModal.isDirectPayment
                                    ? (settleRemainingAfter > 0 ? 'bg-sky-600 hover:bg-sky-700' : 'bg-emerald-600 hover:bg-emerald-700')
                                    : 'bg-indigo-600 hover:bg-indigo-700'"
                            >
                                {{ settleModal.processing
                                    ? 'Memproses...'
                                    : (settleModal.isDirectPayment
                                        ? (settleRemainingAfter > 0
                                            ? `✓ Validasi Langsung Sebagian (Rp ${formatRupiah(effectiveSettlePayAmount)})`
                                            : '✓ Validasi Langsung Lunas')
                                        : `⏳ Catat Setoran (Rp ${formatRupiah(effectiveSettlePayAmount)})`) }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<script setup>
import { reactive, ref, computed, watch, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';

const props = defineProps({
    summary: Object,
    resellerSales: Array,
    profileSummaries: Array,
    areas: Array,
    profiles: Array,
    resellerOptions: Array,
    canExport: Boolean,
    canSettleConsignment: Boolean,
    canDirectPayConsignment: Boolean,
    filters: Object,
});

const periodPresets = [
    { key: 'today', label: 'Hari Ini' },
    { key: 'last_7_days', label: '7 Hari' },
    { key: 'this_month', label: 'Bulan Ini' },
    { key: 'last_month', label: 'Bulan Lalu' },
    { key: 'all', label: 'Semua Waktu' },
];

const form = reactive({
    period: props.filters?.period || 'this_month',
    date_basis: props.filters?.date_basis || 'created',
    start_date: props.filters?.start_date || '',
    end_date: props.filters?.end_date || '',
    area_id: props.filters?.area_id || '',
    profile_id: props.filters?.profile_id || '',
    reseller_id: props.filters?.reseller_id || '',
    activity: props.filters?.activity || 'all',
    sort: props.filters?.sort || 'omzet_desc',
    search: props.filters?.search || '',
});

const customDateActive = ref(false);
const expandedIds = ref([]);
const currentPage = ref(1);
const perPage = ref(10);
const isPrinting = ref(false);

const totalPages = computed(() => {
    const total = (props.resellerSales || []).length;
    if (!perPage.value || perPage.value <= 0) return 1;
    return Math.max(1, Math.ceil(total / perPage.value));
});

const paginatedResellerSales = computed(() => {
    const list = props.resellerSales || [];
    if (isPrinting.value || !perPage.value || perPage.value <= 0) {
        return list;
    }
    const start = (currentPage.value - 1) * perPage.value;
    return list.slice(start, start + perPage.value);
});

const paginationStart = computed(() => {
    const total = (props.resellerSales || []).length;
    if (total === 0) return 0;
    if (!perPage.value || perPage.value <= 0) return 1;
    return (currentPage.value - 1) * perPage.value + 1;
});

const paginationEnd = computed(() => {
    const total = (props.resellerSales || []).length;
    if (total === 0) return 0;
    if (!perPage.value || perPage.value <= 0) return total;
    return Math.min(total, currentPage.value * perPage.value);
});

const visiblePageNumbers = computed(() => {
    const total = totalPages.value;
    const current = currentPage.value;
    if (total <= 7) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }
    const pages = [1];
    if (current > 3) pages.push('...');
    const start = Math.max(2, current - 1);
    const end = Math.min(total - 1, current + 1);
    for (let i = start; i <= end; i++) pages.push(i);
    if (current < total - 2) pages.push('...');
    pages.push(total);
    return pages;
});

const goToPage = (page) => {
    if (page < 1 || page > totalPages.value) return;
    currentPage.value = page;
};

watch(() => props.resellerSales, () => {
    currentPage.value = 1;
    expandedIds.value = [];
});

watch(perPage, () => {
    currentPage.value = 1;
});

const periodLabel = computed(() => {
    if (form.start_date && form.end_date) {
        return `${form.start_date} s.d. ${form.end_date}`;
    }
    if (form.start_date) return `Mulai ${form.start_date}`;
    if (form.end_date) return `Sampai ${form.end_date}`;
    return 'Semua Waktu';
});

const printedAt = computed(() => new Date().toLocaleString('id-ID', {
    day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit',
}));

const selectPreset = (presetKey) => {
    form.period = presetKey;
    form.start_date = '';
    form.end_date = '';
    customDateActive.value = false;
    applyFilters();
};

const setDateBasis = (basis) => {
    form.date_basis = basis;
    applyFilters();
};

const applyFilters = () => {
    const params = {
        period: form.period,
        date_basis: form.date_basis,
        activity: form.activity,
        sort: form.sort,
    };
    if (customDateActive.value || (form.start_date && form.period !== 'all')) {
        if (form.start_date) params.start_date = form.start_date;
        if (form.end_date) params.end_date = form.end_date;
    }
    if (form.area_id) params.area_id = form.area_id;
    if (form.profile_id) params.profile_id = form.profile_id;
    if (form.reseller_id) params.reseller_id = form.reseller_id;
    if (form.search) params.search = form.search;

    router.get('/reseller-voucher-sales', params, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    form.period = 'this_month';
    form.date_basis = 'created';
    form.start_date = '';
    form.end_date = '';
    form.area_id = '';
    form.profile_id = '';
    form.reseller_id = '';
    form.activity = 'all';
    form.sort = 'omzet_desc';
    form.search = '';
    customDateActive.value = false;
    router.get('/reseller-voucher-sales', {}, { preserveScroll: true, replace: true });
};

const toggleExpand = (id) => {
    if (expandedIds.value.includes(id)) {
        expandedIds.value = expandedIds.value.filter((x) => x !== id);
    } else {
        expandedIds.value.push(id);
    }
};

// Drill-Down Modal
const isPrintingDetail = ref(false);
const detailModal = reactive({
    open: false,
    loading: false,
    printing: false,
    error: '',
    resellerId: null,
    resellerName: '',
    resellerArea: '-',
    status: 'all',
    search: '',
    period: 'this_month',
    dateBasis: 'created',
    startDate: '',
    endDate: '',
    customDateActive: false,
    page: 1,
    perPage: 15,
    totalCount: 0,
    showingLimit: 500,
    statusCounts: { all: 0, sold: 0, available: 0, expired: 0 },
    financialSummary: {
        qty: 0,
        modal_total: 0,
        sell_total: 0,
        profit_total: 0,
        sold_modal_total: 0,
        sold_sell_total: 0,
        sold_profit_total: 0,
    },
    vouchers: [],
});

const detailPeriodLabel = computed(() => {
    if (detailModal.startDate && detailModal.endDate) {
        return `${detailModal.startDate} s.d. ${detailModal.endDate}`;
    }
    if (detailModal.startDate) return `Mulai ${detailModal.startDate}`;
    if (detailModal.endDate) return `Sampai ${detailModal.endDate}`;
    return detailModal.period === 'all' ? 'Semua Waktu' : periodLabel.value;
});

const detailStatusLabel = computed(() => ({
    all: 'Semua',
    sold: 'Terjual / Terpakai',
    available: 'Stok Tersedia',
    expired: 'Expired',
}[detailModal.status] || 'Semua'));

const detailDisplayedTotals = computed(() => {
    let modal = 0;
    let sell = 0;
    let profit = 0;
    for (const v of (detailModal.vouchers || [])) {
        modal += Number(v.modal_price || 0);
        sell += Number(v.sell_price || 0);
        profit += Number(v.fee_reseller || 0);
    }
    return { modal, sell, profit };
});

const detailTotalPages = computed(() => {
    const total = (detailModal.vouchers || []).length;
    if (!detailModal.perPage || detailModal.perPage <= 0) return 1;
    return Math.max(1, Math.ceil(total / detailModal.perPage));
});
const paginatedDetailVouchers = computed(() => {
    const list = detailModal.vouchers || [];
    if (!detailModal.perPage || detailModal.perPage <= 0) return list;
    const start = (detailModal.page - 1) * detailModal.perPage;
    return list.slice(start, start + detailModal.perPage);
});

let detailSearchTimer = null;
const onDetailSearchInput = () => {
    clearTimeout(detailSearchTimer);
    detailSearchTimer = setTimeout(() => {
        detailModal.page = 1;
        fetchDetailVouchers();
    }, 300);
};

const fetchDetailVouchers = async (limitOverride = 500) => {
    if (!detailModal.resellerId) return;
    detailModal.loading = true;
    detailModal.error = '';
    try {
        const res = await axios.get(`/reseller-voucher-sales/${detailModal.resellerId}/detail`, {
            params: {
                period: detailModal.period,
                date_basis: detailModal.dateBasis,
                start_date: (detailModal.customDateActive || detailModal.startDate) ? (detailModal.startDate || undefined) : undefined,
                end_date: (detailModal.customDateActive || detailModal.endDate) ? (detailModal.endDate || undefined) : undefined,
                profile_id: form.profile_id || undefined,
                status: detailModal.status,
                search: detailModal.search || undefined,
                limit: limitOverride,
            },
        });
        detailModal.totalCount = res.data.total_count || 0;
        detailModal.showingLimit = res.data.showing_limit || limitOverride;
        detailModal.statusCounts = res.data.status_counts || { all: 0, sold: 0, available: 0, expired: 0 };
        detailModal.financialSummary = res.data.financial_summary || {
            qty: 0,
            modal_total: 0,
            sell_total: 0,
            profit_total: 0,
            sold_modal_total: 0,
            sold_sell_total: 0,
            sold_profit_total: 0,
        };
        if (res.data.reseller?.area_name) {
            detailModal.resellerArea = res.data.reseller.area_name;
        }
        detailModal.startDate = res.data.effective_start_date || '';
        detailModal.endDate = res.data.effective_end_date || '';
        detailModal.vouchers = res.data.vouchers || [];
    } catch (e) {
        detailModal.error = 'Gagal memuat detail voucher reseller.';
    } finally {
        detailModal.loading = false;
    }
};

const openDetailModal = (row) => {
    detailModal.resellerId = row.id;
    detailModal.resellerName = row.name;
    detailModal.resellerArea = row.area_name || '-';
    detailModal.status = 'all';
    detailModal.search = '';
    detailModal.period = form.period || 'this_month';
    detailModal.dateBasis = form.date_basis || 'created';
    detailModal.startDate = form.start_date || '';
    detailModal.endDate = form.end_date || '';
    detailModal.customDateActive = customDateActive.value || !!(form.start_date || form.end_date);
    detailModal.page = 1;
    detailModal.statusCounts = {
        all: Number(row.qty_generated || 0),
        sold: Number(row.qty_sold || 0),
        available: Number(row.qty_available || 0),
        expired: Number(row.qty_expired ?? row.qty_expired_unused ?? 0),
    };
    detailModal.financialSummary = {
        qty: Number(row.qty_generated || 0),
        modal_total: Number(row.modal_generated || 0),
        sell_total: Number(row.omzet_generated || 0),
        profit_total: Number(row.profit_sold || 0),
        sold_modal_total: Number(row.modal_sold || 0),
        sold_sell_total: Number(row.omzet_sold || 0),
        sold_profit_total: Number(row.profit_sold || 0),
    };
    detailModal.vouchers = [];
    detailModal.open = true;
    fetchDetailVouchers();
};

const selectDetailPreset = (presetKey) => {
    detailModal.period = presetKey;
    detailModal.startDate = '';
    detailModal.endDate = '';
    detailModal.customDateActive = false;
    detailModal.page = 1;
    fetchDetailVouchers();
};

const onDetailDateInputChange = () => {
    if (!detailModal.startDate && !detailModal.endDate) {
        detailModal.customDateActive = false;
        detailModal.period = 'all';
        detailModal.page = 1;
        fetchDetailVouchers();
        return;
    }
    if (detailModal.startDate && detailModal.endDate && detailModal.startDate > detailModal.endDate) {
        const tmp = detailModal.startDate;
        detailModal.startDate = detailModal.endDate;
        detailModal.endDate = tmp;
    }
    detailModal.customDateActive = true;
    detailModal.period = 'custom';
    detailModal.page = 1;
    fetchDetailVouchers();
};

const setDetailDateBasis = (basis) => {
    detailModal.dateBasis = basis;
    detailModal.page = 1;
    fetchDetailVouchers();
};

const resetDetailFilters = () => {
    detailModal.status = 'all';
    detailModal.search = '';
    detailModal.period = form.period || 'this_month';
    detailModal.dateBasis = form.date_basis || 'created';
    detailModal.startDate = form.start_date || '';
    detailModal.endDate = form.end_date || '';
    detailModal.customDateActive = !!(form.start_date || form.end_date);
    detailModal.page = 1;
    fetchDetailVouchers();
};

const printDetailVouchers = async () => {
    if (!detailModal.resellerId || detailModal.printing) return;
    detailModal.printing = true;
    try {
        if (detailModal.totalCount > detailModal.vouchers.length && detailModal.vouchers.length < 5000) {
            await fetchDetailVouchers(5000);
        }
        isPrintingDetail.value = true;
        await nextTick();
        window.print();
    } finally {
        detailModal.printing = false;
        setTimeout(() => {
            isPrintingDetail.value = false;
        }, 400);
    }
};

const changeDetailStatus = (st) => {
    detailModal.status = st;
    detailModal.page = 1;
    fetchDetailVouchers();
};

const closeDetailModal = () => {
    detailModal.open = false;
};

// Modal Terima Setoran Konsinyasi
const todayIso = () => {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
};

const settleModal = reactive({
    open: false,
    processing: false,
    resellerId: null,
    resellerName: '',
    totalQty: 0,
    totalAmount: 0,
    breakdown: [],
    recentSettlements: [],
    pendingAmount: 0,
    profileId: '',
    paymentMode: 'full',
    amount: 0,
    paymentChannel: 'cash',
    settledDate: todayIso(),
    notes: '',
    isDirectPayment: false,
});

const selectedSettleSummary = computed(() => {
    const pending = Number(settleModal.pendingAmount || 0);
    if (!settleModal.profileId) {
        return {
            qty: settleModal.totalQty,
            amount: Math.max(0, Number(settleModal.totalAmount || 0) - pending),
        };
    }
    const found = (settleModal.breakdown || []).find((b) => String(b.profile_id) === String(settleModal.profileId));
    if (!found) return { qty: 0, amount: 0 };
    const effectiveAll = Math.max(0, Number(settleModal.totalAmount || 0) - pending);
    return { qty: found.qty, amount: Math.min(Number(found.amount || 0), effectiveAll) };
});

const effectiveSettlePayAmount = computed(() => {
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    if (settleModal.paymentMode === 'full') return maxAmt;
    const val = Number(settleModal.amount || 0);
    return Number.isFinite(val) && val > 0 ? val : 0;
});

const settleRemainingAfter = computed(() => {
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    return Math.max(0, maxAmt - effectiveSettlePayAmount.value);
});

const settleAmountError = computed(() => {
    if (settleModal.paymentMode !== 'partial') return '';
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    const val = Number(settleModal.amount || 0);
    if (!Number.isFinite(val) || val <= 0) return 'Masukkan nominal setoran lebih dari Rp 0.';
    if (val > maxAmt) return `Nominal tidak boleh melebihi sisa wajib setor (Rp ${formatRupiah(maxAmt)}).`;
    return '';
});

const setSettlePaymentMode = (mode) => {
    settleModal.paymentMode = mode;
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    if (mode === 'full') {
        settleModal.amount = maxAmt;
    } else if (!settleModal.amount || settleModal.amount >= maxAmt) {
        const half = maxAmt >= 2000 ? Math.floor((maxAmt / 2) / 1000) * 1000 : Math.floor(maxAmt / 2);
        settleModal.amount = half > 0 ? half : maxAmt;
    }
};

const applySettlePercent = (pct) => {
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    if (pct >= 100) {
        settleModal.paymentMode = 'full';
        settleModal.amount = maxAmt;
        return;
    }
    settleModal.paymentMode = 'partial';
    const raw = (maxAmt * pct) / 100;
    const rounded = maxAmt >= 2000 ? Math.max(1000, Math.round(raw / 1000) * 1000) : Math.max(1, Math.round(raw));
    settleModal.amount = Math.min(maxAmt, rounded);
};

const onSettleScopeChange = () => {
    const maxAmt = Number(selectedSettleSummary.value.amount || 0);
    if (settleModal.paymentMode === 'full' || settleModal.amount > maxAmt) {
        settleModal.amount = maxAmt;
    }
};

const openSettleModal = (row) => {
    const totalAmt = Number(row.consignment_all_unsettled_amount || 0);
    const pendingAmt = Number(row.consignment_pending_amount || 0);
    const effectiveAmt = Math.max(0, totalAmt - pendingAmt);
    settleModal.resellerId = row.id;
    settleModal.resellerName = row.name;
    settleModal.totalQty = Number(row.consignment_all_unsettled_qty || 0);
    settleModal.totalAmount = totalAmt;
    settleModal.pendingAmount = pendingAmt;
    settleModal.breakdown = Array.isArray(row.consignment_unsettled_breakdown) ? row.consignment_unsettled_breakdown : [];
    settleModal.recentSettlements = Array.isArray(row.consignment_recent_settlements) ? row.consignment_recent_settlements : [];
    settleModal.profileId = '';
    settleModal.paymentMode = 'full';
    settleModal.amount = effectiveAmt;
    settleModal.paymentChannel = 'cash';
    settleModal.settledDate = todayIso();
    settleModal.notes = '';
    settleModal.isDirectPayment = false;
    settleModal.processing = false;
    settleModal.open = true;
};

const closeSettleModal = () => {
    if (settleModal.processing) return;
    settleModal.open = false;
};

const submitSettleConsignment = () => {
    if (!settleModal.resellerId || settleModal.processing || selectedSettleSummary.value.amount <= 0 || settleAmountError.value) return;
    settleModal.processing = true;
    router.post(
        `/reseller-voucher-sales/${settleModal.resellerId}/settle-consignment`,
        {
            payment_channel: settleModal.paymentChannel,
            payment_mode: settleModal.paymentMode,
            amount: settleModal.paymentMode === 'partial' ? Number(settleModal.amount) : null,
            settled_date: settleModal.settledDate,
            profile_id: settleModal.profileId || null,
            notes: settleModal.notes || null,
            is_direct_payment: !!settleModal.isDirectPayment,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                settleModal.processing = false;
                settleModal.open = false;
            },
            onError: () => {
                settleModal.processing = false;
            },
            onFinish: () => {
                settleModal.processing = false;
            },
        }
    );
};

const formatRupiah = (val) => new Intl.NumberFormat('id-ID').format(Math.round(Number(val || 0)));
const formatNumber = (val) => new Intl.NumberFormat('id-ID').format(Number(val || 0));

const formatShortDate = (val) => {
    if (!val) return '-';
    const d = new Date(String(val).replace(' ', 'T'));
    if (isNaN(d.getTime())) return val;
    return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const formatDateTime = (val) => {
    if (!val) return '-';
    const d = new Date(String(val).replace(' ', 'T'));
    if (isNaN(d.getTime())) return val;
    return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
};

const formatDateOnly = (val) => {
    if (!val) return '-';
    const d = new Date(String(val).replace(' ', 'T'));
    if (isNaN(d.getTime())) return val;
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const formatTimeOnly = (val) => {
    if (!val) return '-';
    const d = new Date(String(val).replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
};

const formatDateTimeCompact = (val) => {
    if (!val) return '-';
    const d = new Date(String(val).replace(' ', 'T'));
    if (isNaN(d.getTime())) return val;
    return d.toLocaleString('id-ID', { day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit' });
};

const printReport = async () => {
    isPrinting.value = true;
    await nextTick();
    window.print();
    setTimeout(() => {
        isPrinting.value = false;
    }, 300);
};

const exportCsv = () => {
    const headers = [
        'ID Reseller',
        'Nama Reseller',
        'Outlet / Konter',
        'Tier',
        'Wilayah',
        'No WA',
        'Saldo Dompet (Rp)',
        'Qty Generate',
        'Qty Terjual',
        'Sell-Through (%)',
        'Qty Online',
        'Qty Sisa Stok',
        'Qty Expired',
        'Modal ISP Generate (Rp)',
        'Setor ke ISP / Modal Terjual (Rp)',
        'Omzet Terjual (Rp)',
        'Laba Reseller (Rp)',
        'Nilai Sisa Stok (Rp)',
    ];
    const escapeCell = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [headers.map(escapeCell).join(',')];
    for (const r of (props.resellerSales || [])) {
        lines.push([
            r.id,
            r.name,
            r.outlet_name,
            r.tier,
            r.area_name,
            r.phone,
            Math.round(r.balance || 0),
            r.qty_generated || 0,
            r.qty_sold || 0,
            r.sell_through_rate || 0,
            r.qty_online || 0,
            r.qty_available || 0,
            r.qty_expired ?? r.qty_expired_unused ?? 0,
            Math.round(r.modal_generated || 0),
            Math.round(r.modal_sold || 0),
            Math.round(r.omzet_sold || 0),
            Math.round(r.profit_sold || 0),
            Math.round(r.stock_value || 0),
        ].map(escapeCell).join(','));
    }
    const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `penjualan-voucher-reseller-${form.start_date || form.period}.csv`;
    a.click();
    URL.revokeObjectURL(url);
};
</script>
