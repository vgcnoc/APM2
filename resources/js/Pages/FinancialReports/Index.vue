<template>
    <AppLayout title="Laporan Keuangan Keseluruhan" subtitle="Master Dashboard Keuangan">
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-4 pb-8">
            
            <!-- Filter Bulan & Tahun (Compact Executive Bar) -->
            <div class="flex flex-col sm:flex-row justify-between items-stretch sm:items-center gap-2.5 bg-white px-4 py-2.5 rounded-2xl shadow-2xs border border-slate-200/85 min-w-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 bg-slate-100 text-slate-700 rounded-xl flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                    </div>
                    <div class="min-w-0">
                        <h2 class="text-xs sm:text-sm font-extrabold text-slate-900 leading-tight truncate">Periode Pembukuan</h2>
                        <p class="text-[11px] text-slate-500 truncate">Bulan & tahun acuan laporan keuangan</p>
                    </div>
                </div>
                <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 w-full sm:w-auto">
                    <button 
                        @click="setThisMonth" 
                        type="button"
                        class="px-3 py-1.5 bg-slate-50 hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shrink-0 cursor-pointer"
                        title="Tampilkan bulan ini"
                    >
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Bulan Ini</span>
                    </button>
                    <select v-model="form.month" class="block flex-1 sm:flex-none sm:w-32 py-1.5 border-slate-200 bg-slate-50 focus:bg-white rounded-xl text-xs font-semibold text-slate-800 focus:ring-slate-900/10 focus:border-slate-400">
                        <option v-for="(m, i) in months" :key="i" :value="i + 1">{{ m }}</option>
                    </select>
                    <select v-model="form.year" class="block flex-1 sm:flex-none sm:w-24 py-1.5 border-slate-200 bg-slate-50 focus:bg-white rounded-xl text-xs font-semibold text-slate-800 focus:ring-slate-900/10 focus:border-slate-400">
                        <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                    </select>
                    <button @click="applyPeriodFilter" class="bg-slate-900 hover:bg-slate-800 text-white px-3.5 py-1.5 rounded-xl text-xs font-bold shadow-2xs transition whitespace-nowrap shrink-0 flex items-center gap-1.5 cursor-pointer">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                        <span>Terapkan</span>
                    </button>
                    <button @click="printReport" type="button" class="bg-white hover:bg-slate-50 text-slate-700 border border-slate-200 px-3 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap shrink-0 flex items-center gap-1.5 cursor-pointer" title="Cetak Laporan Keuangan">
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Cetak</span>
                    </button>
                </div>
            </div>

            <!-- Grand Summary Cards (Executive Corporate Clean) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                <!-- Omzet -->
                <div class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs hover:shadow-md hover:border-slate-300/90 transition-all overflow-hidden flex flex-col justify-between min-w-0">
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-indigo-500 to-violet-500"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Total Pemasukan (Omzet)</p>
                                <span class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-slate-900 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary?.total_omzet || 0) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 pb-3 pt-2 border-t border-slate-100 bg-slate-50/40 flex flex-col gap-1 text-[11px] text-slate-500">
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Pelanggan Reguler</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.omzet_customer || 0) }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Reseller Voucher</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.omzet_reseller || 0) }}</span>
                        </div>
                        <button
                            type="button"
                            @click="filterByVoucherSystem"
                            class="w-full flex justify-between gap-2 text-left text-indigo-600 hover:text-indigo-800 transition-colors cursor-pointer"
                            :title="voucherBreakdownTooltip"
                        >
                            <span class="underline decoration-dotted underline-offset-2 truncate">
                                Voucher Hotspot<span v-if="summary?.omzet_voucher_breakdown?.total_count > 0"> ({{ summary.omzet_voucher_breakdown.total_count }})</span>
                            </span>
                            <span class="font-bold tabular-nums shrink-0">Rp {{ formatRupiah(summary?.omzet_voucher_system || 0) }}</span>
                        </button>
                        <div v-if="summary?.omzet_manual > 0" class="flex justify-between gap-2 text-emerald-700 pt-1 border-t border-slate-100">
                            <span class="truncate">Pemasukan Lainnya</span>
                            <span class="font-bold tabular-nums shrink-0">Rp {{ formatRupiah(summary?.omzet_manual || 0) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Pengeluaran -->
                <div class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs hover:shadow-md hover:border-slate-300/90 transition-all overflow-hidden flex flex-col justify-between min-w-0">
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-rose-500 to-red-500"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Total Pengeluaran Kas</p>
                                <span class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"/></svg>
                                </span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-rose-600 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary?.total_pengeluaran || 0) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 pb-3 pt-2 border-t border-slate-100 bg-slate-50/40 flex flex-col gap-1 text-[11px] text-slate-500">
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Belanja Material</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.pengeluaran_material || 0) }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Operasional &amp; Lainnya</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.pengeluaran_operasional || 0) }}</span>
                        </div>
                    </div>
                </div>

                <!-- Laba Bersih -->
                <div class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs hover:shadow-md hover:border-slate-300/90 transition-all overflow-hidden flex flex-col justify-between min-w-0">
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-emerald-500 to-teal-500"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Laba Bersih Perusahaan</p>
                                <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                </span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-emerald-600 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary?.laba_bersih || 0) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 pb-3 pt-2 border-t border-slate-100 bg-slate-50/40 flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span>Selisih Omzet – Pengeluaran</span>
                        <span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px]">Net Cash</span>
                    </div>
                </div>

                <!-- Piutang Keseluruhan -->
                <div class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs hover:shadow-md hover:border-slate-300/90 transition-all overflow-hidden flex flex-col justify-between min-w-0">
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-amber-400 to-orange-500"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Total Piutang Berjalan</p>
                                <span class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-amber-600 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary?.total_piutang || 0) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 pb-3 pt-2 border-t border-slate-100 bg-slate-50/40 flex flex-col gap-1 text-[11px] text-slate-500">
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Tunggakan Pelanggan Aktif</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.piutang_customer || 0) }}</span>
                        </div>
                        <div class="flex justify-between gap-2">
                            <span class="truncate">Kasbon Reseller</span>
                            <span class="font-bold text-slate-800 tabular-nums shrink-0">Rp {{ formatRupiah(summary?.piutang_reseller || 0) }}</span>
                        </div>
                        <div v-if="summary?.piutang_terminated > 0" class="flex justify-between gap-2 text-rose-600 pt-1 border-t border-slate-100">
                            <span class="truncate">Piutang Stop Permanen</span>
                            <span class="font-bold tabular-nums shrink-0">Rp {{ formatRupiah(summary?.piutang_terminated || 0) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-4">
                <!-- Grafik -->
                <div class="xl:col-span-2 bg-white p-4 min-w-0 overflow-hidden rounded-2xl shadow-2xs border border-slate-200/85">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 12l3-3 3 3 4-4M8 21l4-4 4 4M3 4h18M4 4h16v12a1 1 0 01-1 1H5a1 1 0 01-1-1V4z"></path></svg>
                            </span>
                            <span>Tren Pendapatan &amp; Pengeluaran (6 Bulan Terakhir)</span>
                        </h3>
                    </div>
                    <div class="h-60 sm:h-64 w-full relative z-10 min-w-0">
                        <apexchart type="area" height="100%" :options="chartOptions" :series="chartSeries"></apexchart>
                    </div>
                </div>

                <!-- KPI Penagih -->
                <div class="bg-white p-4 min-w-0 rounded-2xl shadow-2xs border border-slate-200/85 flex flex-col">
                    <div class="flex items-center justify-between gap-2 mb-3">
                        <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 flex items-center gap-2">
                            <span class="w-6 h-6 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z"></path></svg>
                            </span>
                            <span>Papan Skor Penagih</span>
                        </h3>
                        <span class="text-[10px] font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md">Bulan Ini</span>
                    </div>
                    <div v-if="!kpi || kpi.length === 0" class="flex-1 flex flex-col items-center justify-center text-slate-400 py-6">
                        <svg class="w-9 h-9 mb-2 text-slate-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"></path></svg>
                        <p class="text-xs font-medium text-center">Belum ada setoran penagih bulan ini.</p>
                    </div>
                    <ul v-else class="space-y-1.5 max-h-64 overflow-y-auto pr-0.5">
                        <li v-for="(person, idx) in kpi" :key="idx" class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl bg-slate-50/70 hover:bg-slate-50 border border-slate-100 transition-colors min-w-0">
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="w-6 h-6 rounded-lg flex items-center justify-center font-black text-[11px] shrink-0"
                                    :class="idx === 0 ? 'bg-amber-100 text-amber-800 border border-amber-200' : (idx === 1 ? 'bg-slate-200 text-slate-700' : (idx === 2 ? 'bg-orange-100 text-orange-800' : 'bg-white text-slate-500 border border-slate-200'))"
                                >
                                    {{ idx + 1 }}
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-900 truncate leading-tight">{{ person.name }}</p>
                                    <p class="text-[10px] text-slate-500">{{ person.count }} transaksi</p>
                                </div>
                            </div>
                            <div class="text-right shrink-0">
                                <p class="text-xs font-extrabold text-emerald-600 tabular-nums whitespace-nowrap">Rp {{ formatRupiah(person.total_collected) }}</p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Buku Kas Umum (Unified Ledger) -->
            <div class="bg-white rounded-2xl shadow-2xs border border-slate-200/85 overflow-hidden min-w-0">
                <!-- Header Card -->
                <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/40 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-base font-extrabold text-slate-900 flex items-center gap-2">
                            <span>Buku Kas Umum (General Ledger)</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Rekapitulasi riwayat mutasi kas keluar masuk secara real-time</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-1.5 w-full sm:w-auto">
                        <button @click="printReport" type="button" class="flex-1 sm:flex-initial justify-center inline-flex items-center gap-1.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-3 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap cursor-pointer" title="Cetak Buku Kas Umum Sesuai Filter">
                            <svg class="w-3.5 h-3.5 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            Cetak
                        </button>
                        <Link :href="route('expense-categories.index')" class="flex-1 sm:flex-initial justify-center inline-flex items-center gap-1.5 bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-3 py-1.5 rounded-xl text-xs font-bold transition whitespace-nowrap">
                            <svg class="w-3.5 h-3.5 text-slate-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                            Kategori
                        </Link>
                        <button @click="showIncomeModal = true" class="flex-1 sm:flex-initial justify-center inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-1.5 rounded-xl shadow-2xs transition text-xs font-bold whitespace-nowrap cursor-pointer">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Pemasukan
                        </button>
                        <button @click="showExpenseModal = true" class="flex-1 sm:flex-initial justify-center inline-flex items-center gap-1.5 bg-rose-600 hover:bg-rose-700 text-white px-3 py-1.5 rounded-xl shadow-2xs transition text-xs font-bold whitespace-nowrap cursor-pointer">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                            Pengeluaran
                        </button>
                    </div>
                </div>

                <!-- FILTER LENGKAP TOOLBAR (COLLAPSIBLE) -->
                <div class="p-3.5 sm:p-4 border-b border-gray-100 bg-white space-y-3">
                    <CollapsibleFilterPanel
                        title="Filter Mutasi, Kategori, Area & Tanggal"
                        :active-count="ledgerDrawerFiltersCount"
                        :default-open="false"
                        container-class="border-gray-100 shadow-none bg-gray-50/40"
                        @reset="resetLedgerFilter"
                    >
                        <template #toolbar>
                            <div class="relative w-full">
                                <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                </span>
                                <input
                                    type="text"
                                    v-model="ledgerFilter.search"
                                    @keyup.enter="applyLedgerFilter(true)"
                                    placeholder="Cari keterangan, nama, admin..."
                                    class="w-full pl-9 pr-8 py-2 text-xs sm:text-sm border-gray-200 bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium placeholder-gray-400"
                                />
                                <button
                                    v-if="ledgerFilter.search"
                                    @click="ledgerFilter.search = ''; applyLedgerFilter(true)"
                                    type="button"
                                    class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-600"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </template>

                        <template #actions>
                            <select
                                v-model="ledgerFilter.per_page"
                                @change="applyLedgerFilter(true)"
                                class="py-1.5 px-2.5 text-xs border-gray-200 bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-bold cursor-pointer"
                                title="Jumlah baris per halaman"
                            >
                                <option :value="10">10 / hal</option>
                                <option :value="25">25 / hal</option>
                                <option :value="50">50 / hal</option>
                                <option :value="100">100 / hal</option>
                            </select>

                            <button
                                @click="printReport"
                                type="button"
                                class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer flex items-center gap-1 shadow-2xs whitespace-nowrap"
                                title="Cetak Laporan Buku Kas Sesuai Filter Saat Ini"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                <span>Cetak</span>
                            </button>
                        </template>

                        <template #filters>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
                                <!-- Tipe Mutasi -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                        Tipe Mutasi
                                    </label>
                                    <select
                                        v-model="ledgerFilter.type"
                                        @change="applyLedgerFilter(true)"
                                        class="w-full py-2 px-3 text-xs sm:text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium"
                                    >
                                        <option value="all">Semua Tipe Mutasi</option>
                                        <option value="income">🟢 Pemasukan Kas (+)</option>
                                        <option value="expense">🔴 Pengeluaran Kas (-)</option>
                                    </select>
                                </div>

                                <!-- Kategori -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                        Kategori
                                    </label>
                                    <select
                                        v-model="ledgerFilter.category"
                                        @change="applyLedgerFilter(true)"
                                        class="w-full py-2 px-3 text-xs sm:text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium"
                                    >
                                        <option value="all">Semua Kategori</option>
                                        <optgroup label="Sumber Pemasukan">
                                            <option value="customer">👤 Pelanggan Reguler</option>
                                            <option value="reseller">🏷️ Reseller Voucher</option>
                                            <option value="voucher_system">🎫 Voucher System / Hotspot</option>
                                            <option value="manual_income">💰 Pemasukan Kas Lainnya (Semua)</option>
                                            <option v-for="cat in income_categories" :key="'inc_'+cat.id" :value="cat.id">
                                                {{ cat.code ? '[' + cat.code + '] ' : '' }}{{ cat.name }}
                                            </option>
                                        </optgroup>
                                        <optgroup label="Kategori Pengeluaran">
                                            <option value="material">📦 Belanja Material (Order Toko)</option>
                                            <option v-for="cat in expense_categories" :key="cat.id" :value="cat.id">
                                                {{ cat.code ? '[' + cat.code + '] ' : '' }}{{ cat.name }}
                                            </option>
                                        </optgroup>
                                    </select>
                                </div>

                                <!-- Area / Wilayah -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                        Area / Wilayah
                                    </label>
                                    <select
                                        v-model="ledgerFilter.area"
                                        @change="applyLedgerFilter(true)"
                                        class="w-full py-2 px-3 text-xs sm:text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium"
                                    >
                                        <option value="all">Semua Wilayah</option>
                                        <option v-for="a in areas" :key="a.id" :value="a.id">
                                            {{ a.name }}
                                        </option>
                                    </select>
                                </div>

                                <!-- Rentang Tanggal -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                        Tanggal Spesifik
                                    </label>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <input
                                            type="date"
                                            v-model="ledgerFilter.date_from"
                                            title="Dari Tanggal"
                                            class="w-full p-1.5 text-[11px] border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium"
                                        />
                                        <input
                                            type="date"
                                            v-model="ledgerFilter.date_to"
                                            title="Sampai Tanggal"
                                            class="w-full p-1.5 text-[11px] border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-blue-500 focus:border-blue-500 font-medium"
                                        />
                                    </div>
                                </div>

                                <!-- Terapkan & Reset -->
                                <div class="flex items-center gap-1.5">
                                    <button
                                        @click="applyLedgerFilter(true)"
                                        type="button"
                                        class="flex-1 bg-slate-900 hover:bg-slate-800 text-white py-2 px-3 rounded-xl text-xs font-bold transition shadow-xs flex items-center justify-center gap-1 cursor-pointer"
                                        title="Terapkan Filter"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        <span>Terapkan</span>
                                    </button>
                                    <button
                                        v-if="hasActiveFilters"
                                        @click="resetLedgerFilter"
                                        type="button"
                                        class="bg-gray-100 hover:bg-gray-200 text-gray-600 p-2 rounded-xl text-xs transition cursor-pointer"
                                        title="Reset Semua Filter"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </CollapsibleFilterPanel>

                    <!-- Active Filter Chips & Intelligent Subtotals -->
                    <div class="pt-2 border-t border-gray-100 flex flex-col md:flex-row md:items-center justify-between gap-3 text-xs">
                        
                        <!-- Left: Active Filter Chips -->
                        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                            <span class="text-gray-400 font-semibold mr-1">Filter Aktif:</span>
                            
                            <span v-if="ledgerFilter.search" class="inline-flex items-center gap-1 bg-blue-50 text-blue-700 px-2.5 py-1 rounded-lg text-xs font-bold border border-blue-200">
                                <span>Cari: "{{ ledgerFilter.search }}"</span>
                                <button @click="ledgerFilter.search = ''; applyLedgerFilter(true)" class="text-blue-500 hover:text-blue-800 ml-0.5">&times;</button>
                            </span>

                            <span v-if="ledgerFilter.type && ledgerFilter.type !== 'all'" class="inline-flex items-center gap-1 bg-indigo-50 text-indigo-700 px-2.5 py-1 rounded-lg text-xs font-bold border border-indigo-200">
                                <span>Tipe: {{ ledgerFilter.type === 'income' ? 'Pemasukan' : 'Pengeluaran' }}</span>
                                <button @click="ledgerFilter.type = 'all'; applyLedgerFilter(true)" class="text-indigo-500 hover:text-indigo-800 ml-0.5">&times;</button>
                            </span>

                            <span v-if="ledgerFilter.category && ledgerFilter.category !== 'all'" class="inline-flex items-center gap-1 bg-purple-50 text-purple-700 px-2.5 py-1 rounded-lg text-xs font-bold border border-purple-200">
                                <span>Kategori: {{ getCategoryLabel(ledgerFilter.category) }}</span>
                                <button @click="ledgerFilter.category = 'all'; applyLedgerFilter(true)" class="text-purple-500 hover:text-purple-800 ml-0.5">&times;</button>
                            </span>

                            <span v-if="ledgerFilter.area && ledgerFilter.area !== 'all'" class="inline-flex items-center gap-1 bg-emerald-50 text-emerald-700 px-2.5 py-1 rounded-lg text-xs font-bold border border-emerald-200">
                                <span>Wilayah: {{ getAreaLabel(ledgerFilter.area) }}</span>
                                <button @click="ledgerFilter.area = 'all'; applyLedgerFilter(true)" class="text-emerald-500 hover:text-emerald-800 ml-0.5">&times;</button>
                            </span>

                            <span v-if="ledgerFilter.date_from || ledgerFilter.date_to" class="inline-flex items-center gap-1 bg-amber-50 text-amber-800 px-2.5 py-1 rounded-lg text-xs font-bold border border-amber-200">
                                <span>Tgl: {{ ledgerFilter.date_from || '...' }} s/d {{ ledgerFilter.date_to || '...' }}</span>
                                <button @click="ledgerFilter.date_from = ''; ledgerFilter.date_to = ''; applyLedgerFilter(true)" class="text-amber-600 hover:text-amber-900 ml-0.5">&times;</button>
                            </span>

                            <span v-if="Number(ledgerFilter.per_page) !== 10" class="inline-flex items-center gap-1 bg-gray-100 text-gray-700 px-2 py-1 rounded-lg text-xs font-medium border border-gray-200">
                                <span>{{ ledgerFilter.per_page }}/hal</span>
                                <button @click="ledgerFilter.per_page = 10; applyLedgerFilter(true)" class="text-gray-500 hover:text-gray-800 ml-0.5">&times;</button>
                            </span>

                            <button 
                                v-if="hasActiveFilters" 
                                @click="resetLedgerFilter" 
                                type="button" 
                                class="text-rose-600 hover:text-rose-800 font-bold underline text-xs ml-1 cursor-pointer"
                            >
                                Hapus Semua
                            </button>

                            <span v-if="!hasActiveFilters" class="text-gray-400 italic">
                                Menampilkan semua transaksi bulan {{ months[(form.month || 1) - 1] }} {{ form.year }} (Default 10 per hal)
                            </span>
                        </div>

                        <!-- Right: Subtotal Mutasi Terfilter -->
                        <div class="flex flex-wrap items-center gap-3 shrink-0 bg-gray-50 px-3 py-1.5 rounded-xl border border-gray-200 font-mono text-[11px] sm:text-xs">
                            <span class="text-gray-500 font-sans font-medium">
                                Cocok: <strong class="text-gray-900 font-mono font-bold">{{ ledger_summary?.total_count ?? (ledgerPagination?.total ?? ledgerItems.length) }}</strong> data
                            </span>
                            <span class="text-emerald-700 font-bold">
                                +Rp {{ formatRupiah(ledger_summary?.total_income || 0) }}
                            </span>
                            <span class="text-rose-600 font-bold">
                                -Rp {{ formatRupiah(ledger_summary?.total_expense || 0) }}
                            </span>
                            <span class="font-bold border-l border-gray-300 pl-2 text-indigo-700">
                                Net: Rp {{ formatRupiah(ledger_summary?.net || 0) }}
                            </span>
                        </div>

                    </div>
                </div>
                
                <!-- Tabel Ledger -->
                <div class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tanggal &amp; Waktu</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tipe / Kategori</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Keterangan</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Mutasi Nominal</th>
                                <th scope="col" class="px-4 py-2.5 text-center text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            <tr v-for="item in ledgerItems" :key="item.id" class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-500 tabular-nums">
                                    {{ new Date(item.date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute:'2-digit'}) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <span
                                        v-if="item.type === 'income'"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold border"
                                        :class="(item.is_voucher_system || item.category === 'voucher_system') ? 'bg-violet-50 text-violet-700 border-violet-200/80' : 'bg-emerald-50 text-emerald-700 border-emerald-200/80'"
                                    >
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"></path></svg>
                                        <span v-if="item.is_voucher_system || item.category === 'voucher_system'">{{ item.category_name || 'Voucher System' }}</span>
                                        <span v-else-if="item.is_manual">Pemasukan ({{ item.category_name || 'Lainnya' }})</span>
                                        <span v-else>Pemasukan ({{ item.category === 'reseller' ? 'Reseller' : 'Pelanggan' }})</span>
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold border" :class="item.category_code === 'MAT' ? 'bg-indigo-50 text-indigo-700 border-indigo-200/80' : 'bg-rose-50 text-rose-700 border-rose-200/80'">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"></path></svg>
                                        {{ item.category_name || 'Pengeluaran Kas' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5">
                                    <div class="flex items-start gap-1.5 flex-wrap">
                                        <p class="text-xs sm:text-[13px] text-slate-900 font-semibold leading-snug">{{ item.description }}</p>
                                        <span v-if="item.source" class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700 bg-blue-50 border border-blue-200/80 px-1.5 py-0.5 rounded">
                                            Dari: {{ item.source }}
                                        </span>
                                        <span v-if="item.payment_method && (item.is_manual || item.is_voucher_system)" class="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-600 bg-slate-100 border border-slate-200 px-1.5 py-0.5 rounded uppercase">
                                            {{ item.payment_method }}
                                        </span>
                                        <span v-if="item.reference_no" class="inline-flex items-center gap-1 text-[10px] font-mono font-medium text-slate-600 bg-slate-50 border border-slate-200 px-1.5 py-0.5 rounded">
                                            Ref: {{ item.reference_no }}
                                        </span>
                                        <button v-if="item.material_order" @click="openMaterialDetail(item.material_order)" type="button" class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-600 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200/80 px-1.5 py-0.5 rounded transition-colors cursor-pointer">
                                            <svg class="w-3 h-3 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            {{ item.material_order.items_count }} Item Material
                                        </button>
                                        <span v-if="item.area" class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/80 px-1.5 py-0.5 rounded">
                                            {{ item.area }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-0.5">Oleh: {{ item.user }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right">
                                    <p v-if="item.type === 'income'" class="text-xs sm:text-sm font-black text-emerald-600 tabular-nums">+ Rp {{ formatRupiah(item.amount) }}</p>
                                    <p v-else class="text-xs sm:text-sm font-black text-rose-600 tabular-nums">- Rp {{ formatRupiah(item.amount) }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-center">
                                    <div class="inline-flex items-center gap-1 justify-center">
                                        <!-- 1. Tombol View / Lihat Detail Transaksi -->
                                        <button 
                                            @click="viewTransaction(item)" 
                                            type="button" 
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold text-slate-700 bg-white hover:bg-slate-100 border border-slate-200 rounded-lg transition cursor-pointer" 
                                            title="Lihat Rincian / Detail Transaksi Lengkap"
                                        >
                                            <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <span>View</span>
                                        </button>

                                        <!-- 2. Tombol Print / Cetak Bukti Transaksi Kas -->
                                        <button 
                                            @click="printSingleTransaction(item)" 
                                            type="button" 
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold text-emerald-700 bg-emerald-50/70 hover:bg-emerald-100 border border-emerald-200/80 rounded-lg transition cursor-pointer" 
                                            title="Cetak Bukti Kas Masuk / Kas Keluar (Kuitansi / Voucher)"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                            <span>Print</span>
                                        </button>

                                        <!-- 3. Tombol Hapus (Khusus Pengeluaran & Pemasukan Manual) -->
                                        <button 
                                            v-if="item.type === 'expense' && item.expense_id" 
                                            @click="deleteExpense(item.expense_id, item.description)" 
                                            type="button" 
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold text-rose-700 bg-rose-50/70 hover:bg-rose-100 border border-rose-200/80 rounded-lg transition cursor-pointer" 
                                            title="Hapus Catatan Pengeluaran"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            <span>Hapus</span>
                                        </button>
                                        <button 
                                            v-else-if="item.type === 'income' && item.income_id" 
                                            @click="deleteIncome(item.income_id, item.description)" 
                                            type="button" 
                                            class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-bold text-rose-700 bg-rose-50/70 hover:bg-rose-100 border border-rose-200/80 rounded-lg transition cursor-pointer" 
                                            title="Hapus Catatan Pemasukan"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="ledgerItems.length === 0">
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                    <div class="max-w-sm mx-auto space-y-2">
                                        <svg class="w-12 h-12 text-gray-300 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <p class="font-bold text-gray-800 text-sm">Tidak ada transaksi yang cocok</p>
                                        <p class="text-xs text-gray-500">Coba ubah kata kunci pencarian, kategori, atau rentang tanggal pada filter di atas.</p>
                                        <button v-if="hasActiveFilters" @click="resetLedgerFilter" type="button" class="mt-2 inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-50 text-blue-700 hover:bg-blue-100 rounded-xl text-xs font-bold transition">
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINASI 10 FOOTER (Sesuai Permintaan User) -->
                <div v-if="ledgerPagination" class="p-4 sm:p-5 border-t border-gray-100 bg-gray-50/50 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs">
                    <!-- Left Info -->
                    <div class="text-gray-500 font-medium text-center sm:text-left">
                        Menampilkan <strong class="text-gray-900 font-bold">{{ ledgerPagination.from || 0 }}</strong> - <strong class="text-gray-900 font-bold">{{ ledgerPagination.to || 0 }}</strong> dari <strong class="text-gray-900 font-bold">{{ ledgerPagination.total || 0 }}</strong> transaksi
                        <span class="text-gray-400 ml-1">({{ ledgerFilter.per_page }} per halaman)</span>
                    </div>

                    <!-- Right Navigation Buttons -->
                    <div v-if="ledgerPagination.links && ledgerPagination.links.length > 3" class="flex flex-wrap items-center justify-center gap-1">
                        <template v-for="(link, idx) in ledgerPagination.links" :key="idx">
                            <button
                                v-if="link.url"
                                @click="goToPage(link.url)"
                                v-html="link.label"
                                :class="[
                                    link.active 
                                        ? 'bg-blue-600 text-white font-black shadow-sm border border-blue-600' 
                                        : 'bg-white text-gray-700 hover:bg-gray-100 hover:text-gray-900 border border-gray-200',
                                    'px-3 py-1.5 rounded-xl text-xs font-medium transition cursor-pointer min-w-[32px] text-center'
                                ]"
                            ></button>
                            <span 
                                v-else 
                                v-html="link.label"
                                class="px-3 py-1.5 rounded-xl text-xs font-medium text-gray-300 border border-gray-100 bg-white/50 cursor-not-allowed min-w-[32px] text-center"
                            ></span>
                        </template>
                    </div>
                </div>

            </div>

        </div>

        <!-- Modal Form Pemasukan Baru (Manual Income) -->
        <div v-if="showIncomeModal" class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="showIncomeModal = false"></div>
            <div class="relative z-10 bg-white rounded-3xl text-left overflow-hidden shadow-xl transform transition-all sm:max-w-md w-full max-h-[90vh] flex flex-col border border-gray-100">
                <div class="bg-gray-50/50 px-4 sm:px-6 py-4 sm:py-5 border-b border-gray-100 flex items-center justify-between shrink-0">
                    <h3 class="text-base sm:text-lg leading-6 font-bold text-gray-900 flex items-center gap-2">
                        <span class="bg-emerald-100 text-emerald-600 p-1.5 rounded-lg shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        </span>
                        <span>Catat Pemasukan Baru</span>
                    </h3>
                    <button @click="showIncomeModal = false" class="text-gray-400 hover:text-gray-500 shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                
                <form @submit.prevent="submitIncome" class="p-4 sm:p-6 overflow-y-auto space-y-4 flex-1">
                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Tanggal Pemasukan <span class="text-rose-500">*</span>
                        </label>
                        <input 
                            type="date" 
                            v-model="incomeForm.income_date" 
                            required 
                            class="w-full px-3.5 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium" 
                        />
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                Kategori Pemasukan
                            </label>
                            <Link :href="route('income-categories.index')" class="text-[11px] font-bold text-emerald-600 hover:text-emerald-700 hover:underline">
                                + Kelola Kategori
                            </Link>
                        </div>
                        <select 
                            v-model="incomeForm.income_category_id" 
                            class="w-full px-3.5 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                        >
                            <option value="">-- Tanpa Kategori (Umum) --</option>
                            <option v-for="cat in income_categories" :key="cat.id" :value="cat.id">
                                {{ cat.code ? '[' + cat.code + '] ' : '' }}{{ cat.name }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Sumber Dana / Pembayar
                        </label>
                        <input 
                            type="text" 
                            v-model="incomeForm.source" 
                            placeholder="Contoh: Bpk. Bambang, CV Sinar Terang, Penjualan Router" 
                            class="w-full px-3.5 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium placeholder-gray-400" 
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Area / Wilayah
                        </label>
                        <select 
                            v-model="incomeForm.area_id" 
                            class="w-full px-3.5 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                        >
                            <option value="">-- Kantor Pusat / Semua Wilayah (Umum) --</option>
                            <option v-for="a in areas" :key="a.id" :value="a.id">
                                {{ a.name }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Metode Pembayaran
                            </label>
                            <select 
                                v-model="incomeForm.payment_method" 
                                class="w-full px-3 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                            >
                                <option value="transfer">Transfer Bank</option>
                                <option value="cash">Tunai / Cash</option>
                                <option value="qris">QRIS / E-Wallet</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                No. Bukti / Ref
                            </label>
                            <input 
                                type="text" 
                                v-model="incomeForm.reference_no" 
                                placeholder="TRX-123 / No. Ref" 
                                class="w-full px-3 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium placeholder-gray-400" 
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Nominal (Rp) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative rounded-xl shadow-xs">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none">
                                <span class="text-gray-500 font-bold sm:text-sm">Rp</span>
                            </div>
                            <input 
                                type="text" 
                                v-model="incomeForm.amount" 
                                placeholder="Contoh: 500000" 
                                required 
                                class="w-full pl-11 pr-4 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-bold text-gray-900" 
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                            Keterangan / Rincian Pemasukan <span class="text-rose-500">*</span>
                        </label>
                        <textarea 
                            v-model="incomeForm.description" 
                            rows="3" 
                            required 
                            placeholder="Contoh: Penjualan 5 router bekas ganti unit pelanggan, jasa setting hotspot cafe, dll" 
                            class="w-full px-3.5 py-2.5 text-sm border-gray-200 bg-gray-50 focus:bg-white rounded-xl focus:ring-emerald-500 focus:border-emerald-500 font-medium placeholder-gray-400"
                        ></textarea>
                    </div>
                    
                    <div class="pt-3 flex flex-wrap justify-end gap-2.5">
                        <button type="button" @click="showIncomeModal = false" class="flex-1 sm:flex-initial bg-white py-2.5 px-5 border border-gray-300 rounded-xl shadow-sm text-sm font-bold text-gray-700 hover:bg-gray-50 transition-all cursor-pointer">
                            Batal
                        </button>
                        <button type="submit" :disabled="incomeForm.processing" class="flex-1 sm:flex-initial inline-flex justify-center items-center gap-1.5 py-2.5 px-5 border border-transparent shadow-sm text-sm font-bold rounded-xl text-white bg-emerald-600 hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 transition-all disabled:opacity-50 whitespace-nowrap cursor-pointer">
                            <span v-if="incomeForm.processing" class="animate-spin mr-1">⌛</span>
                            <span>Simpan Pemasukan</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Form Pengeluaran -->
        <div v-if="showExpenseModal" class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4" aria-labelledby="modal-title" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="showExpenseModal = false"></div>
            <div class="relative z-10 bg-white rounded-3xl text-left overflow-hidden shadow-xl transform transition-all sm:max-w-md w-full max-h-[90vh] flex flex-col border border-gray-100">
                <div class="bg-gray-50/50 px-4 sm:px-6 py-4 sm:py-5 border-b border-gray-100 flex items-center justify-between shrink-0">
                    <h3 class="text-base sm:text-lg leading-6 font-bold text-gray-900 flex items-center gap-2">
                        <span class="bg-rose-100 text-rose-600 p-1.5 rounded-lg shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                        </span>
                        <span>Catat Pengeluaran Baru</span>
                    </h3>
                    <button @click="showExpenseModal = false" class="text-gray-400 hover:text-gray-500 shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                </div>
                
                <div class="px-4 sm:px-6 py-4 sm:py-5 overflow-y-auto flex-1">
                    <form @submit.prevent="submitExpense" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Tanggal Pengeluaran <span class="text-rose-500">*</span></label>
                            <input type="date" v-model="expenseForm.expense_date" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-rose-500 focus:border-rose-500 text-sm" required>
                            <p v-if="expenseForm.errors.expense_date" class="text-xs text-rose-500 mt-1 font-medium">{{ expenseForm.errors.expense_date }}</p>
                        </div>
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-1">
                                <label class="block text-sm font-medium text-gray-700">Kategori Pengeluaran</label>
                                <Link :href="route('expense-categories.index')" class="text-xs font-bold text-rose-600 hover:text-rose-800">
                                    + Kelola Kategori
                                </Link>
                            </div>
                            <select v-model="expenseForm.expense_category_id" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-rose-500 focus:border-rose-500 text-sm font-medium">
                                <option value="">-- Tanpa Kategori (Umum) --</option>
                                <option v-for="cat in expense_categories" :key="cat.id" :value="cat.id">
                                    {{ cat.code ? '[' + cat.code + '] ' : '' }}{{ cat.name }}
                                </option>
                            </select>
                            <p v-if="expenseForm.errors.expense_category_id" class="text-xs text-rose-500 mt-1 font-medium">{{ expenseForm.errors.expense_category_id }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Area / Wilayah</label>
                            <select v-model="expenseForm.area_id" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-rose-500 focus:border-rose-500 text-sm font-medium">
                                <option value="">-- Kantor Pusat / Semua Wilayah (Umum) --</option>
                                <option v-for="a in areas" :key="a.id" :value="a.id">
                                    {{ a.name }}
                                </option>
                            </select>
                            <p v-if="expenseForm.errors.area_id" class="text-xs text-rose-500 mt-1 font-medium">{{ expenseForm.errors.area_id }}</p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Nominal (Rp) <span class="text-rose-500">*</span></label>
                            <div class="relative mt-1">
                                <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-sm font-bold text-gray-400">Rp</span>
                                <input type="number" v-model="expenseForm.amount" min="1" step="1" class="pl-10 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-rose-500 focus:border-rose-500 font-bold text-lg" placeholder="Contoh: 150000" required>
                            </div>
                            <p v-if="expenseForm.errors.amount" class="text-xs text-rose-500 mt-1 font-medium">{{ expenseForm.errors.amount }}</p>
                            <p v-if="expenseForm.amount && !isNaN(expenseForm.amount) && Number(expenseForm.amount) > 0" class="text-xs text-emerald-600 font-semibold mt-1">
                                Terbaca: Rp {{ formatRupiah(expenseForm.amount) }}
                            </p>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Keterangan / Tujuan Pengeluaran <span class="text-rose-500">*</span></label>
                            <textarea v-model="expenseForm.description" rows="2" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-rose-500 focus:border-rose-500 text-sm" placeholder="Contoh: Beli kabel LAN, bensin teknisi, dll" required></textarea>
                            <p v-if="expenseForm.errors.description" class="text-xs text-rose-500 mt-1 font-medium">{{ expenseForm.errors.description }}</p>
                        </div>
                        
                        <div class="pt-3 flex flex-wrap justify-end gap-2.5">
                            <button type="button" @click="showExpenseModal = false" class="flex-1 sm:flex-initial bg-white py-2.5 px-5 border border-gray-300 rounded-xl shadow-sm text-sm font-bold text-gray-700 hover:bg-gray-50 transition-all cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" :disabled="expenseForm.processing" class="flex-1 sm:flex-initial inline-flex justify-center items-center gap-1.5 py-2.5 px-5 border border-transparent shadow-sm text-sm font-bold rounded-xl text-white bg-rose-600 hover:bg-rose-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-rose-500 transition-all disabled:opacity-50 whitespace-nowrap cursor-pointer">
                                <svg v-if="expenseForm.processing" class="animate-spin -ml-1 mr-1 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ expenseForm.processing ? 'Menyimpan...' : 'Simpan Pengeluaran' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Modal Detail Rincian Material Order -->
        <Teleport to="body">
            <div v-if="showMaterialDetailModal && selectedMaterialOrder" class="fixed inset-0 z-[110] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showMaterialDetailModal = false"></div>
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- Header Modal -->
                    <div class="p-6 border-b border-gray-100 bg-gradient-to-r from-indigo-50/70 via-blue-50/50 to-white flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center shadow-md shadow-indigo-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Rincian Material Order Toko</h3>
                                <p class="text-xs text-gray-500 font-mono">{{ selectedMaterialOrder.transaction_number }} &bull; Wilayah: <span class="font-bold text-indigo-700">{{ selectedMaterialOrder.area_name }}</span></p>
                            </div>
                        </div>
                        <button @click="showMaterialDetailModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body Modal -->
                    <div class="p-6 overflow-y-auto space-y-4 flex-1">
                        <!-- Summary Cards -->
                        <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 p-3 bg-gray-50 rounded-2xl border border-gray-100 text-xs">
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Tanggal Order</span>
                                <span class="font-bold text-gray-800">{{ selectedMaterialOrder.date }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Area / Wilayah</span>
                                <span class="font-bold text-indigo-700">{{ selectedMaterialOrder.area_name }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Jenis Barang</span>
                                <span class="font-bold text-gray-800">{{ selectedMaterialOrder.items?.length || 0 }} Jenis</span>
                            </div>
                        </div>

                        <!-- Catatan jika ada -->
                        <div v-if="selectedMaterialOrder.notes" class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-xs text-amber-800">
                            <span class="font-bold">Catatan:</span> {{ selectedMaterialOrder.notes }}
                        </div>

                        <!-- Tabel Rincian Barang -->
                        <div class="border border-gray-100 rounded-2xl overflow-x-auto shadow-2xs">
                            <table class="min-w-full divide-y divide-gray-100">
                                <thead class="bg-gray-50/80">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-500 uppercase">Barang / Kategori</th>
                                        <th class="px-4 py-3 text-center text-[11px] font-bold text-gray-500 uppercase">Jumlah</th>
                                        <th class="px-4 py-3 text-right text-[11px] font-bold text-gray-500 uppercase">Harga Satuan</th>
                                        <th class="px-4 py-3 text-right text-[11px] font-bold text-gray-500 uppercase">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-100 text-xs">
                                    <tr v-for="it in selectedMaterialOrder.items" :key="it.id" class="hover:bg-gray-50/50">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-gray-900">{{ it.material_name }}</div>
                                            <span class="inline-block text-[10px] font-semibold text-gray-500 bg-gray-100 px-1.5 py-0.2 rounded mt-0.5">{{ it.category }}</span>
                                        </td>
                                        <td class="px-4 py-3 text-center font-bold text-emerald-600">
                                            +{{ it.quantity }} {{ it.unit }}
                                        </td>
                                        <td class="px-4 py-3 text-right text-gray-600 font-mono">
                                            Rp {{ formatRupiah(it.price_per_unit) }}
                                        </td>
                                        <td class="px-4 py-3 text-right font-black text-gray-900 font-mono">
                                            Rp {{ formatRupiah(it.total_price) }}
                                        </td>
                                    </tr>
                                    <tr v-if="!selectedMaterialOrder.items || selectedMaterialOrder.items.length === 0">
                                        <td colspan="4" class="px-4 py-6 text-center text-gray-400 italic">
                                            Tidak ada rincian item material pada order ini.
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot class="bg-gray-50/70 border-t-2 border-gray-200">
                                    <tr>
                                        <td colspan="3" class="px-4 py-3 text-right text-xs font-black text-gray-700 uppercase tracking-wider">Total Biaya Belanja:</td>
                                        <td class="px-4 py-3 text-right font-black text-rose-600 text-sm font-mono">
                                            Rp {{ formatRupiah(selectedMaterialOrder.total_cost) }}
                                        </td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Footer Modal -->
                    <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-3">
                        <Link :href="route('order-toko.index')" class="text-xs text-indigo-600 hover:text-indigo-800 font-bold underline flex items-center gap-1">
                            Buka di Menu Order Toko &rarr;
                        </Link>
                        <button @click="showMaterialDetailModal = false" class="px-5 py-2.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                            Tutup
                        </button>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Modal Detail Transaksi Kas / Buku Kas Umum -->
        <Teleport to="body">
            <div v-if="showTransactionModal && selectedTransaction" class="fixed inset-0 z-[110] flex items-center justify-center p-3 sm:p-4">
                <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-xs transition-opacity" @click="showTransactionModal = false"></div>
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-xl max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- Header Modal -->
                    <div 
                        :class="[
                            'p-5 sm:p-6 border-b border-gray-100 flex items-center justify-between',
                            selectedTransaction.type === 'income' 
                                ? 'bg-gradient-to-r from-emerald-50/80 via-teal-50/40 to-white' 
                                : 'bg-gradient-to-r from-rose-50/80 via-red-50/40 to-white'
                        ]"
                    >
                        <div class="flex items-center gap-3">
                            <div 
                                :class="[
                                    'w-11 h-11 rounded-2xl flex items-center justify-center shadow-md shrink-0',
                                    selectedTransaction.type === 'income' 
                                        ? 'bg-emerald-600 text-white shadow-emerald-500/20' 
                                        : 'bg-rose-600 text-white shadow-rose-500/20'
                                ]"
                            >
                                <svg v-if="selectedTransaction.type === 'income'" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 14l-7 7m0 0l-7-7m7 7V3"/></svg>
                                <svg v-else class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">
                                    {{ selectedTransaction.type === 'income' ? 'Detail Pemasukan Kas' : 'Detail Pengeluaran Kas' }}
                                </h3>
                                <p class="text-xs text-gray-500 font-mono">
                                    ID: {{ selectedTransaction.id }} &bull; Waktu: {{ formatDateTime(selectedTransaction.date) }}
                                </p>
                            </div>
                        </div>
                        <button @click="showTransactionModal = false" class="text-gray-400 hover:text-gray-600 p-2 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body Modal -->
                    <div class="p-5 sm:p-6 overflow-y-auto space-y-4 flex-1">
                        <!-- Big Nominal Card -->
                        <div 
                            :class="[
                                'p-4 rounded-2xl border text-center',
                                selectedTransaction.type === 'income' 
                                    ? 'bg-emerald-50/70 border-emerald-200' 
                                    : 'bg-rose-50/70 border-rose-200'
                            ]"
                        >
                            <span 
                                :class="[
                                    'inline-block px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider mb-1.5',
                                    selectedTransaction.type === 'income' 
                                        ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' 
                                        : 'bg-rose-100 text-rose-800 border border-rose-300'
                                ]"
                            >
                                {{ selectedTransaction.type === 'income' ? 'Kas Masuk (+)' : 'Kas Keluar (-)' }}
                            </span>
                            <div 
                                :class="[
                                    'text-2xl sm:text-3xl font-black font-mono',
                                    selectedTransaction.type === 'income' ? 'text-emerald-700' : 'text-rose-700'
                                ]"
                            >
                                {{ selectedTransaction.type === 'income' ? '+' : '-' }} Rp {{ formatRupiah(selectedTransaction.amount) }}
                            </div>
                        </div>

                        <!-- Metadata Grid -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 bg-gray-50/80 rounded-2xl border border-gray-100 text-xs">
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Kategori Mutasi</span>
                                <span class="font-bold text-gray-900">
                                    <span v-if="selectedTransaction.category_code" class="text-indigo-600 font-mono">[{{ selectedTransaction.category_code }}]</span> 
                                    {{ selectedTransaction.category_name }}
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Wilayah / Area</span>
                                <span class="font-bold text-emerald-700 flex items-center gap-1 mt-0.5">
                                    <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    {{ selectedTransaction.area || 'Semua Wilayah' }}
                                </span>
                            </div>
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Pihak Terkait (Sumber / Penerima)</span>
                                <span class="font-bold text-gray-800">{{ selectedTransaction.person || selectedTransaction.source || '-' }}</span>
                            </div>
                            <div>
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Dicatat Oleh (User)</span>
                                <span class="font-bold text-gray-800">{{ selectedTransaction.user || 'Admin' }}</span>
                            </div>
                            <div v-if="selectedTransaction.payment_method">
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">Metode Pembayaran</span>
                                <span class="font-bold text-gray-800 uppercase font-mono">{{ selectedTransaction.payment_method }}</span>
                            </div>
                            <div v-if="selectedTransaction.reference_no">
                                <span class="text-gray-400 block text-[10px] uppercase font-bold">No. Referensi</span>
                                <span class="font-mono font-bold text-gray-800">{{ selectedTransaction.reference_no }}</span>
                            </div>
                        </div>

                        <!-- Uraian / Keterangan Box -->
                        <div class="p-4 bg-white rounded-2xl border border-gray-200 shadow-2xs space-y-1">
                            <span class="text-gray-400 block text-[10px] uppercase font-bold">Uraian / Keterangan Transaksi</span>
                            <p class="text-sm text-gray-900 font-medium whitespace-pre-line leading-relaxed">
                                {{ selectedTransaction.description }}
                            </p>
                        </div>

                        <!-- Jika Ada Rincian Material PO -->
                        <div v-if="selectedTransaction.material_order" class="space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-gray-700">📦 Rincian Barang Material (PO: {{ selectedTransaction.material_order.transaction_number }}):</span>
                                <span class="text-xs font-bold text-indigo-600">{{ selectedTransaction.material_order.items?.length || 0 }} Item</span>
                            </div>
                            <div class="border border-gray-200 rounded-xl overflow-x-auto text-xs">
                                <table class="min-w-full divide-y divide-gray-100">
                                    <thead class="bg-gray-50">
                                        <tr>
                                            <th class="px-3 py-2 text-left text-[10px] font-bold text-gray-500 uppercase">Barang</th>
                                            <th class="px-3 py-2 text-center text-[10px] font-bold text-gray-500 uppercase">Qty</th>
                                            <th class="px-3 py-2 text-right text-[10px] font-bold text-gray-500 uppercase">Harga</th>
                                            <th class="px-3 py-2 text-right text-[10px] font-bold text-gray-500 uppercase">Total</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 bg-white">
                                        <tr v-for="it in (selectedTransaction.material_order.items || [])" :key="it.id">
                                            <td class="px-3 py-2 font-medium text-gray-900">{{ it.material_name }}</td>
                                            <td class="px-3 py-2 text-center font-bold text-emerald-600">{{ it.quantity }} {{ it.unit }}</td>
                                            <td class="px-3 py-2 text-right text-gray-600 font-mono">Rp {{ formatRupiah(it.price_per_unit) }}</td>
                                            <td class="px-3 py-2 text-right font-bold text-gray-900 font-mono">Rp {{ formatRupiah(it.total_price) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Modal -->
                    <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-3">
                        <button 
                            @click="printSingleTransaction(selectedTransaction)" 
                            type="button" 
                            class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-xs flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            <span>Cetak Bukti Kas (Print)</span>
                        </button>
                        <button 
                            @click="showTransactionModal = false" 
                            type="button" 
                            class="px-5 py-2.5 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl text-xs font-bold transition cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>

                </div>
            </div>
        </Teleport>

    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import VueApexCharts from 'vue3-apexcharts';
import Swal from 'sweetalert2';

const props = defineProps({
    month: {
        type: Number,
        default: () => new Date().getMonth() + 1
    },
    year: {
        type: Number,
        default: () => new Date().getFullYear()
    },
    summary: {
        type: Object,
        default: () => ({})
    },
    chartData: {
        type: Array,
        default: () => []
    },
    ledger: {
        type: [Object, Array],
        default: () => []
    },
    ledger_summary: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    },
    kpi: {
        type: Array,
        default: () => []
    },
    income_categories: {
        type: Array,
        default: () => []
    },
    expense_categories: {
        type: Array,
        default: () => []
    },
    areas: {
        type: Array,
        default: () => []
    }
});

const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const currentYear = new Date().getFullYear();
const years = Array.from({length: 5}, (_, i) => currentYear - i);

// Top Period form
const form = useForm({
    month: props.month,
    year: props.year
});

// Buku Kas Ledger Filters
const ledgerFilter = ref({
    search: props.filters?.search || '',
    type: props.filters?.type || 'all',
    category: props.filters?.category || 'all',
    area: props.filters?.area || 'all',
    date_from: props.filters?.date_from || '',
    date_to: props.filters?.date_to || '',
    per_page: Number(props.filters?.per_page) || 10,
});

// Computed ledger items
const ledgerItems = computed(() => {
    if (!props.ledger) return [];
    if (Array.isArray(props.ledger)) return props.ledger;
    return props.ledger.data || [];
});

const ledgerPagination = computed(() => {
    if (!props.ledger || Array.isArray(props.ledger)) return null;
    return props.ledger;
});

const hasActiveFilters = computed(() => {
    return Boolean(
        ledgerFilter.value.search ||
        (ledgerFilter.value.type && ledgerFilter.value.type !== 'all') ||
        (ledgerFilter.value.category && ledgerFilter.value.category !== 'all') ||
        (ledgerFilter.value.area && ledgerFilter.value.area !== 'all') ||
        ledgerFilter.value.date_from ||
        ledgerFilter.value.date_to ||
        Number(ledgerFilter.value.per_page) !== 10
    );
});

const ledgerDrawerFiltersCount = computed(() => {
    let count = 0;
    if (ledgerFilter.value.type && ledgerFilter.value.type !== 'all') count++;
    if (ledgerFilter.value.category && ledgerFilter.value.category !== 'all') count++;
    if (ledgerFilter.value.area && ledgerFilter.value.area !== 'all') count++;
    if (ledgerFilter.value.date_from || ledgerFilter.value.date_to) count++;
    return count;
});

const getCategoryLabel = (val) => {
    if (val === 'customer') return 'Pelanggan Reguler';
    if (val === 'reseller') return 'Reseller Voucher';
    if (val === 'voucher_system') return 'Voucher System / Hotspot';
    if (val === 'manual_income') return 'Pemasukan Kas Lainnya';
    if (val === 'material') return 'Belanja Material';
    const foundInc = props.income_categories.find(c => String(c.id) === String(val) || String(c.code) === String(val));
    if (foundInc) return foundInc.name;
    const found = props.expense_categories.find(c => String(c.id) === String(val) || String(c.code) === String(val));
    return found ? found.name : val;
};

const voucherBreakdownTooltip = computed(() => {
    const b = props.summary?.omzet_voucher_breakdown;
    if (!b) return 'Klik untuk memfilter Buku Kas Umum ke Penjualan Voucher System / Hotspot';
    return `Voucher System: Rp ${formatRupiah(b.system_amount || 0)} (${b.system_count || 0}) | Tunai Kantor: Rp ${formatRupiah(b.cash_reseller_amount || 0)} (${b.cash_reseller_count || 0}) | Online Gateway: Rp ${formatRupiah(b.gateway_amount || 0)} (${b.gateway_count || 0}) — Klik untuk filter Buku Kas`;
});

const filterByVoucherSystem = () => {
    ledgerFilter.value.type = 'income';
    ledgerFilter.value.category = 'voucher_system';
    applyLedgerFilter(true);
};

const getAreaLabel = (val) => {
    const found = props.areas.find(a => String(a.id) === String(val) || String(a.name) === String(val));
    return found ? found.name : val;
};

// Actions to apply filter
const applyLedgerFilter = (resetPage = true) => {
    const params = {
        month: form.month,
        year: form.year,
        search: ledgerFilter.value.search || undefined,
        type: ledgerFilter.value.type !== 'all' ? ledgerFilter.value.type : undefined,
        category: ledgerFilter.value.category !== 'all' ? ledgerFilter.value.category : undefined,
        area: ledgerFilter.value.area !== 'all' ? ledgerFilter.value.area : undefined,
        date_from: ledgerFilter.value.date_from || undefined,
        date_to: ledgerFilter.value.date_to || undefined,
        per_page: Number(ledgerFilter.value.per_page) !== 10 ? ledgerFilter.value.per_page : 10,
        page: resetPage ? 1 : (props.ledger?.current_page || 1)
    };

    // Remove undefined/empty keys
    Object.keys(params).forEach(key => (params[key] === undefined || params[key] === '') && delete params[key]);

    router.get(route('financial-reports.index'), params, {
        preserveState: true,
        preserveScroll: true
    });
};

const applyPeriodFilter = () => {
    // When changing month/year in top bar, clear date_from/date_to and reset to page 1
    ledgerFilter.value.date_from = '';
    ledgerFilter.value.date_to = '';
    applyLedgerFilter(true);
};

const setThisMonth = () => {
    const now = new Date();
    form.month = now.getMonth() + 1;
    form.year = now.getFullYear();
    ledgerFilter.value.date_from = '';
    ledgerFilter.value.date_to = '';
    applyLedgerFilter(true);
};

const resetLedgerFilter = () => {
    ledgerFilter.value = {
        search: '',
        type: 'all',
        category: 'all',
        area: 'all',
        date_from: '',
        date_to: '',
        per_page: 10,
    };
    router.get(route('financial-reports.index'), {
        month: form.month,
        year: form.year,
        per_page: 10,
        page: 1
    }, {
        preserveState: true,
        preserveScroll: true
    });
};

const printReport = () => {
    const params = new URLSearchParams();
    if (form.month) params.append('month', form.month);
    if (form.year) params.append('year', form.year);
    if (ledgerFilter.value.search) params.append('search', ledgerFilter.value.search);
    if (ledgerFilter.value.type && ledgerFilter.value.type !== 'all') params.append('type', ledgerFilter.value.type);
    if (ledgerFilter.value.category && ledgerFilter.value.category !== 'all') params.append('category', ledgerFilter.value.category);
    if (ledgerFilter.value.area && ledgerFilter.value.area !== 'all') params.append('area', ledgerFilter.value.area);
    if (ledgerFilter.value.date_from) params.append('date_from', ledgerFilter.value.date_from);
    if (ledgerFilter.value.date_to) params.append('date_to', ledgerFilter.value.date_to);

    window.open(route('financial-reports.print') + '?' + params.toString(), '_blank');
};

const goToPage = (url) => {
    if (!url) return;
    router.get(url, {}, {
        preserveState: true,
        preserveScroll: true
    });
};

const formatRupiah = (number) => {
    if (number === null || number === undefined || isNaN(number)) return '0';
    return new Intl.NumberFormat('id-ID').format(number);
};

const getTodayDate = () => {
    const d = new Date();
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const showIncomeModal = ref(false);
const incomeForm = useForm({
    income_category_id: '',
    area_id: '',
    source: '',
    amount: '',
    description: '',
    income_date: getTodayDate(),
    payment_method: 'transfer',
    reference_no: '',
});

const submitIncome = () => {
    incomeForm.post(route('incomes.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showIncomeModal.value = false;
            incomeForm.reset();
            incomeForm.income_category_id = '';
            incomeForm.area_id = '';
            incomeForm.source = '';
            incomeForm.amount = '';
            incomeForm.description = '';
            incomeForm.payment_method = 'transfer';
            incomeForm.reference_no = '';
            incomeForm.income_date = getTodayDate();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Dicatat!',
                text: 'Catatan pemasukan berhasil disimpan ke buku kas.',
                timer: 1800,
                showConfirmButton: false
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'Terjadi kesalahan saat menyimpan pemasukan.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: firstError
            });
        }
    });
};

const deleteIncome = (id, desc = '') => {
    Swal.fire({
        title: 'Hapus Pemasukan?',
        text: desc ? `Yakin ingin menghapus catatan pemasukan "${desc}"? Buku kas dan laba bersih akan diperbarui secara otomatis.` : 'Apakah Anda yakin ingin menghapus catatan pemasukan ini?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('incomes.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus!',
                        text: 'Catatan pemasukan berhasil dihapus dari buku kas.',
                        timer: 1600,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    const errorMsg = Object.values(err)[0] || 'Gagal menghapus catatan pemasukan.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: errorMsg
                    });
                }
            });
        }
    });
};

const showExpenseModal = ref(false);
const expenseForm = useForm({
    expense_category_id: '',
    area_id: '',
    amount: '',
    description: '',
    expense_date: getTodayDate(),
});

// Modal Detail Material Order Toko
const selectedMaterialOrder = ref(null);
const showMaterialDetailModal = ref(false);

const openMaterialDetail = (order) => {
    selectedMaterialOrder.value = order;
    showMaterialDetailModal.value = true;
};

// Modal Detail Transaksi Kas Tunggal & Aksi Print
const selectedTransaction = ref(null);
const showTransactionModal = ref(false);

const viewTransaction = (item) => {
    if (!item) return;
    selectedTransaction.value = item;
    showTransactionModal.value = true;
};

const printSingleTransaction = (item) => {
    if (!item || !item.id) return;
    try {
        window.open(route('financial-reports.print-transaction', { id: item.id }), '_blank');
    } catch (e) {
        window.open(`/financial-reports/print-transaction/${item.id}`, '_blank');
    }
};

const formatDateTime = (dateStr) => {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        }) + ' WIB';
    } catch (e) {
        return dateStr;
    }
};

const submitExpense = () => {
    expenseForm.post(route('expenses.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showExpenseModal.value = false;
            expenseForm.reset();
            expenseForm.expense_category_id = '';
            expenseForm.area_id = '';
            expenseForm.expense_date = getTodayDate();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Dicatat!',
                text: 'Catatan pengeluaran berhasil disimpan ke buku kas.',
                timer: 1800,
                showConfirmButton: false
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'Terjadi kesalahan saat menyimpan pengeluaran.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: firstError
            });
        }
    });
};

const deleteExpense = (id, desc = '') => {
    Swal.fire({
        title: 'Hapus Pengeluaran?',
        text: desc ? `Yakin ingin menghapus catatan "${desc}"? Buku kas dan laba bersih akan diperbarui secara otomatis.` : 'Apakah Anda yakin ingin menghapus catatan pengeluaran ini?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#6b7280',
        confirmButtonText: 'Ya, Hapus!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('expenses.destroy', id), {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Terhapus!',
                        text: 'Catatan pengeluaran berhasil dihapus.',
                        timer: 1600,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    const errorMsg = Object.values(err)[0] || 'Gagal menghapus catatan pengeluaran.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: errorMsg
                    });
                }
            });
        }
    });
};

// Setup Chart
const apexchart = VueApexCharts;

const chartOptions = computed(() => ({
    chart: {
        type: 'area',
        fontFamily: 'inherit',
        toolbar: { show: false },
        zoom: { enabled: false },
        parentHeightOffset: 0
    },
    colors: ['#4f46e5', '#10b981', '#8b5cf6', '#059669', '#f43f5e'],
    dataLabels: { enabled: false },
    stroke: {
        curve: 'smooth',
        width: 3
    },
    fill: {
        type: 'gradient',
        gradient: {
            shadeIntensity: 1,
            opacityFrom: 0.4,
            opacityTo: 0.05,
            stops: [0, 90, 100]
        }
    },
    xaxis: {
        categories: props.chartData ? props.chartData.map(d => d.month) : [],
        axisBorder: { show: false },
        axisTicks: { show: false },
        labels: {
            style: { colors: '#6b7280', fontSize: '12px', fontWeight: 500 }
        }
    },
    yaxis: {
        labels: {
            formatter: (val) => {
                if (val >= 1000000) return 'Rp ' + (val / 1000000).toFixed(1) + ' Jt';
                if (val >= 1000) return 'Rp ' + (val / 1000).toFixed(0) + ' Rb';
                return 'Rp ' + val;
            },
            style: { colors: '#6b7280', fontSize: '11px', fontWeight: 500 }
        }
    },
    grid: {
        borderColor: '#f3f4f6',
        strokeDashArray: 4,
        yaxis: { lines: { show: true } },
        xaxis: { lines: { show: false } },
        padding: { top: 0, right: 0, bottom: 0, left: 10 }
    },
    legend: {
        position: 'top',
        horizontalAlign: 'right',
        offsetY: -20,
        markers: { radius: 12 },
        itemMargin: { horizontal: 10 }
    },
    tooltip: {
        y: { formatter: (val) => 'Rp ' + formatRupiah(val) }
    }
}));

const chartSeries = computed(() => [
    {
        name: 'Omzet Pelanggan',
        data: props.chartData ? props.chartData.map(d => d.customer) : []
    },
    {
        name: 'Omzet Reseller',
        data: props.chartData ? props.chartData.map(d => d.reseller) : []
    },
    {
        name: 'Voucher System / Hotspot',
        data: props.chartData ? props.chartData.map(d => d.voucher_system || 0) : []
    },
    {
        name: 'Pemasukan Lainnya',
        data: props.chartData ? props.chartData.map(d => d.manual_income || 0) : []
    },
    {
        name: 'Pengeluaran',
        data: props.chartData ? props.chartData.map(d => d.expense) : []
    }
]);
</script>
