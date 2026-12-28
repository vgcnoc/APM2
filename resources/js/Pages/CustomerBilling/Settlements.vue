<template>
    <AppLayout title="Pelunasan Pelanggan" subtitle="Verifikasi penerimaan setoran penagih & bukti transfer pelanggan">
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-3.5 pb-10 font-sans">

            <!-- Alert Messages -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/90 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs flex items-center gap-2">
                <span>✅</span>
                <span>{{ $page.props.flash.success }}</span>
            </div>
            <div v-if="$page.props.flash?.error" class="bg-rose-50 dark:bg-rose-950/60 border border-rose-200/90 dark:border-rose-800 text-rose-800 dark:text-rose-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs flex items-center gap-2">
                <span>❌</span>
                <span>{{ $page.props.flash.error }}</span>
            </div>

            <!-- ── 4 HORIZONTAL SPLIT-RAIL TELEMETRY TILES (SINKRON 1:1 DENGAN TABEL) ── -->
            <div class="ws-kpi-compact grid grid-cols-2 xl:grid-cols-4 gap-2.5">

                <!-- Card 1: Menunggu Validasi -->
                <div
                    @click="selectCardShortcut('pending')"
                    class="cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5 select-none"
                    :class="[
                        activeTab === 'pending'
                            ? 'bg-amber-50/85 dark:bg-amber-950/45 border-amber-400 dark:border-amber-500 ring-2 ring-amber-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 dark:hover:border-amber-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all" :class="(stats?.pending_count || 0) > 0 ? 'animate-pulse' : ''"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 leading-none truncate">Menunggu Validasi</span>
                            <span v-if="activeTab === 'pending'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-amber-500 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[15px] sm:text-[16px] font-black text-amber-700 dark:text-amber-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.pending_amount || 0) }}
                        </div>
                        <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-amber-700/85 dark:text-amber-400 font-medium leading-tight">
                            <span class="truncate">{{ stats?.pending_count || 0 }} Setoran Menunggu</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 2: Tervalidasi Hari Ini -->
                <div
                    @click="selectCardShortcut('today')"
                    class="cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5 select-none"
                    :class="[
                        isTodayShortcutActive
                            ? 'bg-sky-50/85 dark:bg-sky-950/45 border-sky-400 dark:border-sky-500 ring-2 ring-sky-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-sky-300 dark:hover:border-sky-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-500 to-blue-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400 leading-none truncate">Tervalidasi Hari Ini</span>
                            <span
                                class="text-[8.5px] font-bold px-1.5 py-0.5 rounded-md leading-none shrink-0 border"
                                :class="isTodayShortcutActive ? 'bg-sky-600 text-white border-sky-600' : 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800'"
                            >
                                {{ isTodayShortcutActive ? 'Aktif' : 'Hari Ini' }}
                            </span>
                        </div>
                        <div class="text-[15px] sm:text-[16px] font-black text-sky-700 dark:text-sky-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.today_verified_amount || 0) }}
                        </div>
                        <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-sky-700/85 dark:text-sky-400 font-medium leading-tight">
                            <span class="truncate">{{ stats?.today_verified_count || 0 }} Setoran Masuk</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 3: Tervalidasi Bulan Ini -->
                <div
                    @click="selectCardShortcut('month')"
                    class="cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5 select-none"
                    :class="[
                        isMonthShortcutActive
                            ? 'bg-indigo-50/85 dark:bg-indigo-950/45 border-indigo-400 dark:border-indigo-500 ring-2 ring-indigo-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-indigo-300 dark:hover:border-indigo-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-violet-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400 leading-none truncate">Tervalidasi Bulan Ini</span>
                            <span
                                class="text-[8.5px] font-bold px-1.5 py-0.5 rounded-md leading-none shrink-0 border"
                                :class="isMonthShortcutActive ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800'"
                            >
                                {{ isMonthShortcutActive ? 'Aktif' : 'Bulan Ini' }}
                            </span>
                        </div>
                        <div class="text-[15px] sm:text-[16px] font-black text-indigo-700 dark:text-indigo-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.month_verified_amount || 0) }}
                        </div>
                        <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-indigo-700/85 dark:text-indigo-400 font-medium leading-tight">
                            <span class="truncate">{{ stats?.month_verified_count || 0 }} Setoran Masuk</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 4: Total Tervalidasi (Executive Dark Spotlight) -->
                <div
                    @click="selectCardShortcut('verified_all')"
                    class="cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5 select-none bg-slate-900 dark:bg-slate-950"
                    :class="[
                        activeTab === 'verified' && !isTodayShortcutActive && !isMonthShortcutActive
                            ? 'border-emerald-400 ring-2 ring-emerald-500/40 shadow-sm'
                            : 'border-slate-800 dark:border-slate-700/90 hover:border-emerald-500/60 shadow-xs'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-400 to-teal-400 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Total Tervalidasi</span>
                            <span v-if="activeTab === 'verified' && !isTodayShortcutActive && !isMonthShortcutActive" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-emerald-500 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[15px] sm:text-[16px] font-black text-white leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.total_verified_amount || 0) }}
                        </div>
                        <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-emerald-300/90 font-medium leading-tight">
                            <span class="truncate">{{ stats?.total_verified_count || 0 }} Masuk Kas</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-emerald-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>

            </div>

            <!-- ── FILTER BAR (COLLAPSIBLE) ── -->
            <CollapsibleFilterPanel
                title="Filter Setoran & Tanggal"
                :active-count="drawerFiltersCount"
                :default-open="false"
                @reset="resetFilters"
            >
                <template #toolbar>
                    <div class="relative w-full">
                        <input
                            type="text"
                            v-model="filterForm.search"
                            @input="onSearchInput"
                            @keyup.enter="applyFilters"
                            placeholder="Cari nama, ID, HP, invoice, rekening, catatan..."
                            class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 pl-8 pr-3 py-2 transition-colors"
                        />
                        <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                    </div>
                </template>

                <template #actions>
                    <select
                        v-model="filterForm.per_page"
                        @change="applyFilters"
                        class="text-xs font-bold rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/80 dark:bg-slate-800 text-gray-800 dark:text-slate-100 py-1.5 pl-2.5 pr-7 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer"
                        title="Jumlah baris per halaman"
                    >
                        <option :value="10">10 / hal</option>
                        <option :value="25">25 / hal</option>
                        <option :value="50">50 / hal</option>
                        <option :value="100">100 / hal</option>
                    </select>

                    <select
                        v-model="exportScope"
                        class="text-xs font-bold rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/80 dark:bg-slate-800 text-gray-800 dark:text-slate-100 py-1.5 pl-3 pr-7 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer"
                    >
                        <option value="active">Tab Aktif Saat Ini</option>
                        <option value="pending">Menunggu Validasi</option>
                        <option value="verified">Sudah Tervalidasi</option>
                        <option value="all">Semua Setoran (Lengkap)</option>
                    </select>

                    <button
                        type="button"
                        @click="openExportSettlements('print')"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white shadow-xs transition-all cursor-pointer whitespace-nowrap active:scale-95"
                        title="Cetak (Print) Daftar Setoran Pelanggan"
                    >
                        <span>🖨️ Print</span>
                    </button>

                    <button
                        type="button"
                        @click="openExportSettlements('pdf')"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-xs transition-all cursor-pointer whitespace-nowrap"
                        title="Download PDF Daftar Setoran Pelanggan"
                    >
                        <span>📄 PDF</span>
                    </button>
                </template>

                <template #filters>
                    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-12 gap-3 items-end">
                        <!-- Filter Petugas / Sumber Setoran -->
                        <div class="xl:col-span-3 min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Petugas / Sumber Setoran
                            </label>
                            <select
                                v-model="filterForm.collector_id"
                                @change="applyFilters"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Petugas &amp; Sumber</option>
                                <optgroup v-if="is_admin" label="Sumber Mandiri &amp; Otomatis">
                                    <option value="self_transfer">📱 Upload Mandiri Pelanggan (Client Area)</option>
                                    <option value="payment_gateway">⚡ Payment Gateway Otomatis</option>
                                </optgroup>
                                <optgroup label="Petugas Penagih / Kasir">
                                    <option v-for="c in collectors" :key="c.id" :value="String(c.id)">
                                        {{ c.name }}
                                    </option>
                                </optgroup>
                            </select>
                        </div>

                        <!-- Filter Metode Pembayaran -->
                        <div class="xl:col-span-2 min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Metode Bayar
                            </label>
                            <select
                                v-model="filterForm.payment_method"
                                @change="applyFilters"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Metode</option>
                                <option value="cash">Tunai (Cash)</option>
                                <option value="transfer">Transfer Bank / E-Wallet</option>
                                <option value="payment_gateway">Payment Gateway</option>
                                <option value="qris">QRIS</option>
                                <option value="reseller_balance">Loket Mitra / Reseller</option>
                            </select>
                        </div>

                        <!-- Filter Bukti Foto -->
                        <div class="xl:col-span-2 min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Lampiran Bukti
                            </label>
                            <select
                                v-model="filterForm.has_proof"
                                @change="applyFilters"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Setoran</option>
                                <option value="with_proof">🖼️ Ada Foto Bukti</option>
                                <option value="without_proof">Tanpa Foto Bukti</option>
                            </select>
                        </div>

                        <div class="xl:col-span-2 min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Tanggal Terima Dari
                            </label>
                            <input
                                type="date"
                                v-model="filterForm.start_date"
                                @change="applyFilters"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>

                        <div class="xl:col-span-2 min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Sampai Dengan
                            </label>
                            <input
                                type="date"
                                v-model="filterForm.end_date"
                                @change="applyFilters"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>

                        <div class="xl:col-span-1 flex items-center gap-1.5">
                            <button
                                @click="applyFilters"
                                type="button"
                                class="flex-1 inline-flex items-center justify-center gap-1 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold py-2 px-3 rounded-xl transition shadow-xs cursor-pointer"
                                title="Terapkan Filter"
                            >
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                                <span class="xl:hidden">Filter</span>
                            </button>
                            <button
                                v-if="hasActiveFilters"
                                @click="resetFilters"
                                type="button"
                                title="Reset Semua Filter"
                                class="inline-flex items-center justify-center bg-gray-100 dark:bg-slate-800 hover:bg-rose-50 dark:hover:bg-rose-950/60 hover:text-rose-600 text-gray-600 dark:text-slate-300 text-xs font-bold py-2 px-2.5 rounded-xl transition border border-gray-200 dark:border-slate-700 cursor-pointer shrink-0"
                            >
                                ↺
                            </button>
                        </div>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- ── TABEL DAFTAR SETORAN ── -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-hidden min-w-0">
                <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80 flex flex-col lg:flex-row lg:items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-[15px] font-extrabold text-slate-900 dark:text-slate-100 tracking-tight">Validasi Setoran &amp; Bukti Transfer Pelanggan</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            <template v-if="can_approve">
                                Setoran penagih lapangan &amp; unggahan bukti transfer mandiri pelanggan (Client Area) diverifikasi di sini.
                            </template>
                            <template v-else>
                                Menampilkan riwayat setoran penagihan lapangan Anda beserta status verifikasi kasir.
                            </template>
                        </p>
                    </div>

                    <div class="flex bg-slate-100/90 dark:bg-slate-800 p-1 rounded-xl w-full lg:w-auto max-w-full overflow-x-auto overscroll-x-contain gap-1 border border-slate-200/70 dark:border-slate-700">
                        <button
                            type="button"
                            @click="switchTab('pending')"
                            class="px-3 py-1.5 text-xs font-bold rounded-lg transition-all whitespace-nowrap text-center flex-1 lg:flex-none flex items-center justify-center gap-1.5 cursor-pointer shrink-0"
                            :class="activeTab === 'pending' ? 'bg-slate-900 dark:bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200'"
                        >
                            <span>Menunggu Validasi</span>
                            <span
                                class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black leading-none tabular-nums"
                                :class="activeTab === 'pending' ? 'bg-amber-400/25 text-amber-200' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-300'"
                            >
                                {{ stats?.pending_count || 0 }}
                            </span>
                        </button>
                        <button
                            type="button"
                            @click="switchTab('verified')"
                            class="px-3 py-1.5 text-xs font-bold rounded-lg transition-all whitespace-nowrap text-center flex-1 lg:flex-none flex items-center justify-center gap-1.5 cursor-pointer shrink-0"
                            :class="activeTab === 'verified' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200'"
                        >
                            <span>Sudah Tervalidasi</span>
                            <span
                                class="px-1.5 py-0.5 rounded-full text-[9.5px] font-black leading-none tabular-nums"
                                :class="activeTab === 'verified' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-300'"
                            >
                                {{ stats?.total_verified_count || 0 }}
                            </span>
                        </button>
                    </div>
                </div>

                <div class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800">
                        <thead class="bg-slate-50/85 dark:bg-slate-900/70">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Tanggal Terima</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Pelanggan / Invoice</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Penagih &amp; Metode</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Rincian Pembayaran</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-gray-200 dark:divide-slate-800">
                            <tr v-for="pay in payments.data" :key="pay.id" class="hover:bg-gray-50/60 dark:hover:bg-slate-800/40 transition-colors">
                                <!-- Tanggal Terima -->
                                <td class="px-5 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-slate-400 align-top">
                                    <div class="font-bold text-gray-800 dark:text-slate-100">
                                        {{ formatDateYmd(pay.payment_date_ymd || pay.payment_date) }}
                                    </div>
                                    <div
                                        v-if="pay.created_date_ymd && pay.payment_date_ymd && pay.created_date_ymd !== pay.payment_date_ymd"
                                        class="text-[11px] text-amber-600 dark:text-amber-400 font-medium mt-0.5"
                                        title="Tanggal input ke sistem berbeda dengan tanggal bayar/transfer"
                                    >
                                        Input: {{ pay.created_short_wib }} WIB
                                    </div>
                                    <div v-else-if="pay.created_time_wib" class="text-[11px] text-gray-400 dark:text-slate-500 mt-0.5">
                                        {{ pay.created_time_wib }} WIB
                                    </div>
                                </td>

                                <!-- Pelanggan / Invoice -->
                                <td class="px-5 py-4 whitespace-nowrap align-top">
                                    <div class="text-sm font-bold text-gray-900 dark:text-slate-100">{{ pay.customer?.name || 'Pelanggan Tidak Dikenal' }}</div>
                                    <div class="text-xs text-gray-500 dark:text-slate-400 flex items-center gap-1.5 mt-0.5">
                                        <span v-if="pay.customer?.customer_code" class="text-indigo-600 dark:text-indigo-400 font-mono font-semibold">{{ pay.customer.customer_code }}</span>
                                        <span v-if="pay.customer?.phone" class="text-gray-400 dark:text-slate-500">({{ pay.customer.phone }})</span>
                                    </div>
                                    <div class="text-[11px] font-mono text-gray-500 dark:text-slate-400 mt-0.5">
                                        INV: <span class="font-semibold text-gray-700 dark:text-slate-200">{{ pay.invoice?.invoice_number || '-' }}</span>
                                    </div>
                                </td>

                                <!-- Penagih / Sumber & Metode -->
                                <td class="px-5 py-4 align-top">
                                    <div v-if="pay.collector?.name" class="text-sm font-semibold text-gray-900 dark:text-slate-100 flex items-center gap-1.5 whitespace-nowrap">
                                        <span class="w-6 h-6 rounded-full bg-indigo-100 dark:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 text-xs font-bold inline-flex items-center justify-center shrink-0">
                                            {{ pay.collector.name[0].toUpperCase() }}
                                        </span>
                                        <span>{{ pay.collector.name }}</span>
                                    </div>
                                    <div
                                        v-else-if="pay.payment_method === 'payment_gateway'"
                                        class="text-xs font-bold text-teal-700 dark:text-teal-300 inline-flex items-center gap-1.5 bg-teal-50 dark:bg-teal-950/50 px-2.5 py-1 rounded-lg border border-teal-200 dark:border-teal-800 whitespace-nowrap"
                                    >
                                        <span>⚡</span>
                                        <span>Payment Gateway Otomatis</span>
                                    </div>
                                    <div
                                        v-else
                                        class="text-xs font-bold text-indigo-700 dark:text-indigo-300 inline-flex items-center gap-1.5 bg-indigo-50 dark:bg-indigo-950/50 px-2.5 py-1 rounded-lg border border-indigo-200 dark:border-indigo-800 whitespace-nowrap"
                                    >
                                        <span>📱</span>
                                        <span>Upload Mandiri (Client Area)</span>
                                    </div>

                                    <div class="mt-1.5 flex items-center gap-1.5 flex-wrap max-w-[260px]">
                                        <span
                                            class="inline-block text-[10px] font-bold px-2 py-0.5 rounded-full"
                                            :class="getMethodBadgeClass(pay.payment_method)"
                                        >
                                            {{ formatMethodLabel(pay.payment_method) }}
                                        </span>
                                        <span
                                            v-if="pay.payment_channel"
                                            class="text-[10px] font-semibold text-slate-700 dark:text-slate-300 bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2 py-0.5 rounded-lg break-words leading-tight"
                                        >
                                            {{ pay.payment_channel }}
                                        </span>
                                        <span
                                            v-if="pay.internet_action === 'on'"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800"
                                            title="Petugas memilih Nyalakan Internet saat penerimaan uang"
                                        >
                                            🟢 Nyalakan Internet
                                        </span>
                                        <span
                                            v-else-if="pay.internet_action === 'off'"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800"
                                            title="Petugas memilih Matikan / Tetap Isolir Internet saat penerimaan uang"
                                        >
                                            🔴 Matikan Internet
                                        </span>
                                    </div>
                                    <div v-if="pay.reference_number" class="text-[10px] font-mono text-gray-500 dark:text-slate-400 mt-1 break-all max-w-[260px]">
                                        Ref: {{ pay.reference_number }}
                                    </div>
                                </td>

                                <!-- Rincian Pembayaran -->
                                <td class="px-5 py-4 align-top">
                                    <div class="flex flex-col gap-1 min-w-[200px] max-w-[300px]">
                                        <div class="text-[11px] text-gray-500 dark:text-slate-400 font-medium">
                                            Tagihan: Rp {{ formatRupiah(pay.invoice?.amount || 0) }}
                                        </div>
                                        <div
                                            class="text-sm font-black flex items-center gap-1.5"
                                            :class="pay.status === 'pending' ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'"
                                        >
                                            <span
                                                class="px-1.5 py-0.5 rounded text-[10px] uppercase font-bold"
                                                :class="pay.status === 'pending' ? 'bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300'"
                                            >
                                                {{ pay.status === 'pending' ? 'Pending' : 'Setor' }}
                                            </span>
                                            <span>Rp {{ formatRupiah(pay.amount) }}</span>
                                        </div>
                                        <div class="text-[11px] font-bold" :class="(pay.invoice?.remaining || 0) > 0 ? 'text-rose-500 dark:text-rose-400' : 'text-gray-400 dark:text-slate-500'">
                                            Sisa Utang: Rp {{ formatRupiah(pay.invoice?.remaining || 0) }}
                                        </div>
                                        <div
                                            v-if="pay.notes"
                                            class="text-[11px] text-gray-600 dark:text-slate-300 italic mt-0.5 whitespace-normal break-words leading-snug bg-gray-50 dark:bg-slate-800/70 px-2 py-1 rounded-lg border border-gray-100 dark:border-slate-800"
                                        >
                                            📝 {{ pay.notes }}
                                        </div>
                                    </div>
                                </td>

                                <!-- Aksi -->
                                <td class="px-5 py-4 whitespace-nowrap text-right text-sm font-medium align-top">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <button
                                            v-if="pay.proof_url"
                                            type="button"
                                            @click="openProofModal(pay)"
                                            class="inline-flex items-center gap-1 bg-sky-50 dark:bg-sky-950/60 hover:bg-sky-100 dark:hover:bg-sky-900/70 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs cursor-pointer"
                                            title="Lihat Foto / File Bukti Transfer"
                                        >
                                            <span>🖼️ Bukti</span>
                                        </button>
                                        <a
                                            v-if="pay.invoice?.id"
                                            :href="`/customer-billing/${pay.invoice.id}/print?mode=print`"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-300 dark:border-slate-700 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            title="Cetak Kwitansi / Nota Tagihan"
                                        >
                                            <span>🖨️ Kwitansi</span>
                                        </a>
                                        <a
                                            v-if="pay.invoice?.id"
                                            :href="`/customer-billing/${pay.invoice.id}/print?mode=pdf`"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 dark:hover:bg-rose-900/70 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            title="Download PDF Kwitansi / Nota Tagihan"
                                        >
                                            <span>📄 PDF</span>
                                        </a>

                                        <template v-if="pay.status === 'pending'">
                                            <button
                                                v-if="can_approve"
                                                type="button"
                                                @click="approve(pay)"
                                                class="inline-flex items-center gap-1.5 bg-emerald-600 hover:bg-emerald-700 text-white px-3.5 py-1.5 rounded-xl shadow-sm transition-all hover:shadow text-xs font-bold ring-1 ring-emerald-600/50 cursor-pointer"
                                            >
                                                ✓ Validasi
                                            </button>
                                            <span
                                                v-else
                                                class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-300 font-bold text-xs bg-amber-50 dark:bg-amber-950/50 px-2.5 py-1.5 rounded-lg border border-amber-200 dark:border-amber-800"
                                            >
                                                ⏳ Menunggu Kasir
                                            </span>

                                            <button
                                                v-if="pay.can_cancel"
                                                type="button"
                                                @click="cancel(pay)"
                                                class="inline-flex items-center gap-1 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 dark:hover:bg-rose-900/70 text-rose-600 dark:text-rose-300 hover:text-rose-700 px-3 py-1.5 rounded-xl border border-rose-200 dark:border-rose-800 transition-all text-xs font-bold shadow-2xs cursor-pointer"
                                            >
                                                ✕ Cancel
                                            </button>
                                        </template>
                                        <template v-else>
                                            <div class="flex flex-col items-end gap-1">
                                                <div class="flex items-center justify-end gap-1.5">
                                                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-300 font-bold text-xs bg-emerald-50 dark:bg-emerald-950/50 px-3 py-1.5 rounded-lg border border-emerald-200 dark:border-emerald-800">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"></path></svg>
                                                        Tervalidasi
                                                    </span>
                                                    <button
                                                        v-if="pay.can_cancel"
                                                        type="button"
                                                        @click="cancel(pay)"
                                                        title="Batalkan validasi setoran ini"
                                                        class="inline-flex items-center gap-1 bg-gray-50 dark:bg-slate-800 hover:bg-rose-50 dark:hover:bg-rose-950/60 text-gray-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-300 px-2.5 py-1.5 rounded-lg border border-gray-200 dark:border-slate-700 hover:border-rose-200 text-xs font-semibold transition-all cursor-pointer"
                                                    >
                                                        ✕ Cancel
                                                    </button>
                                                </div>
                                                <div class="text-[11px] text-gray-500 dark:text-slate-400 flex items-center justify-end gap-1 flex-wrap" title="Akun yang melunaskan / memvalidasi setoran">
                                                    <span class="text-[10px] text-gray-400 dark:text-slate-500">Validasi:</span>
                                                    <span class="font-bold text-emerald-700 dark:text-emerald-400">
                                                        ✍️ {{ pay.verifier_name || pay.verifier?.name || 'Data lama' }}
                                                    </span>
                                                    <span v-if="pay.verified_at_wib" class="text-[10px] text-gray-400 dark:text-slate-500">
                                                        &bull; {{ pay.verified_at_wib }}
                                                    </span>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!payments.data.length">
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-slate-400">
                                    <div class="max-w-sm mx-auto flex flex-col items-center">
                                        <div class="w-12 h-12 rounded-2xl bg-gray-100 dark:bg-slate-800 text-gray-400 flex items-center justify-center text-2xl mb-3">
                                            {{ activeTab === 'pending' && !hasActiveFilters ? '✅' : '🔍' }}
                                        </div>
                                        <p class="font-bold text-gray-700 dark:text-slate-200 text-sm">
                                            {{ activeTab === 'pending' && !hasActiveFilters ? 'Tidak ada antrean setoran yang menunggu validasi' : 'Tidak ada data setoran yang cocok' }}
                                        </p>
                                        <p class="text-xs text-gray-400 dark:text-slate-500 mt-1">
                                            {{ activeTab === 'pending' && !hasActiveFilters ? 'Seluruh setoran penagih dan unggahan bukti transfer pelanggan sudah tervalidasi.' : 'Coba sesuaikan kata kunci pencarian, rentang tanggal, atau sumber setoran pada filter.' }}
                                        </p>
                                        <button
                                            v-if="hasActiveFilters"
                                            @click="resetFilters"
                                            class="mt-3 text-xs text-indigo-600 dark:text-indigo-400 font-bold hover:underline cursor-pointer"
                                        >
                                            Reset Semua Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="payments.total > 0" class="px-6 py-4 bg-gray-50/50 dark:bg-slate-900/60 border-t border-gray-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        Menampilkan <span class="font-bold text-gray-700 dark:text-slate-200">{{ payments.from || 0 }}</span> - <span class="font-bold text-gray-700 dark:text-slate-200">{{ payments.to || 0 }}</span> dari <span class="font-bold text-gray-700 dark:text-slate-200">{{ payments.total || 0 }}</span> data setoran
                    </div>
                    <div v-if="payments.links && payments.links.length > 3" class="flex flex-wrap gap-1">
                        <Link
                            v-for="(link, i) in payments.links"
                            :key="i"
                            :href="link.url || '#'"
                            v-html="link.label"
                            preserve-scroll
                            class="px-3 py-1.5 text-xs rounded-lg border transition-all"
                            :class="[
                                link.active
                                    ? 'bg-indigo-600 text-white font-bold border-indigo-600 shadow-sm'
                                    : 'bg-white dark:bg-slate-800 text-gray-600 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-700 border-gray-200 dark:border-slate-700',
                                !link.url ? 'opacity-40 pointer-events-none' : ''
                            ]"
                        />
                    </div>
                </div>

            </div>
        </div>

        <!-- Modal Lightbox Preview Bukti Transfer -->
        <div
            v-if="proofModalPayment"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/75 backdrop-blur-xs overflow-y-auto"
            @click.self="proofModalPayment = null"
        >
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-2xl w-full border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden my-auto">
                <div class="px-6 py-4 bg-slate-900 text-white flex items-center justify-between gap-3">
                    <div>
                        <h4 class="text-sm sm:text-base font-extrabold">Bukti Pembayaran / Transfer Pelanggan</h4>
                        <p class="text-xs text-slate-300 mt-0.5">
                            {{ proofModalPayment.customer?.name }} ({{ proofModalPayment.customer?.customer_code }}) &bull; {{ proofModalPayment.invoice?.invoice_number }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="proofModalPayment = null"
                        class="text-slate-300 hover:text-white text-2xl leading-none px-1 cursor-pointer"
                    >
                        &times;
                    </button>
                </div>

                <div class="p-6 space-y-4">
                    <!-- Detail Ringkas -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs bg-slate-50 dark:bg-slate-800/80 p-3.5 rounded-2xl border border-slate-200 dark:border-slate-700">
                        <div>
                            <span class="text-slate-500 dark:text-slate-400 block">Nominal Setoran</span>
                            <strong class="text-emerald-700 dark:text-emerald-400 font-mono text-sm">Rp {{ formatRupiah(proofModalPayment.amount) }}</strong>
                        </div>
                        <div>
                            <span class="text-slate-500 dark:text-slate-400 block">Tanggal Bayar</span>
                            <strong class="text-slate-800 dark:text-slate-100">{{ formatDateYmd(proofModalPayment.payment_date_ymd || proofModalPayment.payment_date) }}</strong>
                        </div>
                        <div class="col-span-2">
                            <span class="text-slate-500 dark:text-slate-400 block">Rekening Tujuan / Saluran</span>
                            <strong class="text-slate-800 dark:text-slate-100 break-words">{{ proofModalPayment.payment_channel || formatMethodLabel(proofModalPayment.payment_method) }}</strong>
                        </div>
                    </div>

                    <div v-if="proofModalPayment.notes" class="text-xs text-slate-700 dark:text-amber-200 bg-amber-50/80 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl px-3.5 py-2.5 break-words">
                        <strong>Catatan:</strong> {{ proofModalPayment.notes }}
                    </div>

                    <!-- Preview Gambar atau Link PDF -->
                    <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100/70 dark:bg-slate-800/60 p-3 flex flex-col items-center justify-center min-h-[220px]">
                        <iframe
                            v-if="isPdfProof(proofModalPayment.proof_url)"
                            :src="proofModalPayment.proof_url"
                            class="w-full h-[420px] rounded-xl bg-white"
                        />
                        <img
                            v-else
                            :src="proofModalPayment.proof_url"
                            alt="Bukti Transfer Pelanggan"
                            class="max-h-[460px] w-auto object-contain rounded-xl shadow-xs"
                        />
                    </div>
                </div>

                <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/70 border-t border-slate-200 dark:border-slate-700 flex items-center justify-between flex-wrap gap-2">
                    <a
                        :href="proofModalPayment.proof_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 text-xs font-bold"
                    >
                        ↗ Buka Ukuran Penuh
                    </a>

                    <div class="flex items-center gap-2">
                        <template v-if="proofModalPayment.status === 'pending'">
                            <button
                                v-if="proofModalPayment.can_cancel"
                                type="button"
                                @click="cancel(proofModalPayment, true)"
                                class="px-4 py-2 rounded-xl bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-bold cursor-pointer"
                            >
                                ✕ Tolak / Hapus
                            </button>
                            <button
                                v-if="can_approve"
                                type="button"
                                @click="approve(proofModalPayment, true)"
                                class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs cursor-pointer"
                            >
                                ✓ Validasi &amp; Lunasi
                            </button>
                        </template>
                        <button
                            type="button"
                            @click="proofModalPayment = null"
                            class="px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white text-xs font-bold cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';

const props = defineProps({
    payments: Object,
    activeTab: String,
    stats: Object,
    is_admin: {
        type: Boolean,
        default: false,
    },
    can_approve: {
        type: Boolean,
        default: false,
    },
    can_cancel_verified: {
        type: Boolean,
        default: false,
    },
    filters: Object,
    collectors: {
        type: Array,
        default: () => [],
    },
});

const filterForm = reactive({
    search: props.filters?.search || '',
    collector_id: props.filters?.collector_id ? String(props.filters.collector_id) : '',
    payment_method: props.filters?.payment_method || '',
    has_proof: props.filters?.has_proof || '',
    start_date: props.filters?.start_date || '',
    end_date: props.filters?.end_date || '',
    per_page: Number(props.filters?.per_page || 10),
    tab: props.activeTab || 'pending',
});

const isTodayShortcutActive = computed(() => {
    const today = props.stats?.today_date;
    return !!(
        today &&
        props.activeTab === 'verified' &&
        filterForm.start_date === today &&
        filterForm.end_date === today
    );
});

const isMonthShortcutActive = computed(() => {
    const mStart = props.stats?.month_start;
    const mEnd = props.stats?.month_end;
    return !!(
        mStart &&
        mEnd &&
        props.activeTab === 'verified' &&
        filterForm.start_date === mStart &&
        filterForm.end_date === mEnd
    );
});

const hasActiveFilters = computed(() => {
    return !!(
        filterForm.search ||
        filterForm.collector_id ||
        filterForm.payment_method ||
        filterForm.has_proof ||
        filterForm.start_date ||
        filterForm.end_date
    );
});

const drawerFiltersCount = computed(() => {
    let count = 0;
    if (filterForm.collector_id) count++;
    if (filterForm.payment_method) count++;
    if (filterForm.has_proof) count++;
    if (filterForm.start_date || filterForm.end_date) count++;
    return count;
});

let searchTimeout = null;
const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 450);
};

const applyFilters = () => {
    router.get(route('customer-settlements.index'), {
        search: filterForm.search || undefined,
        collector_id: filterForm.collector_id || undefined,
        payment_method: filterForm.payment_method || undefined,
        has_proof: filterForm.has_proof || undefined,
        start_date: filterForm.start_date || undefined,
        end_date: filterForm.end_date || undefined,
        per_page: filterForm.per_page !== 10 ? filterForm.per_page : undefined,
        tab: filterForm.tab || 'pending',
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const switchTab = (tabName) => {
    filterForm.tab = tabName;
    applyFilters();
};

const selectCardShortcut = (cardType) => {
    if (cardType === 'pending') {
        filterForm.tab = 'pending';
        filterForm.start_date = '';
        filterForm.end_date = '';
    } else if (cardType === 'today') {
        filterForm.tab = 'verified';
        filterForm.start_date = props.stats?.today_date || '';
        filterForm.end_date = props.stats?.today_date || '';
    } else if (cardType === 'month') {
        filterForm.tab = 'verified';
        filterForm.start_date = props.stats?.month_start || '';
        filterForm.end_date = props.stats?.month_end || '';
    } else if (cardType === 'verified_all') {
        filterForm.tab = 'verified';
        filterForm.start_date = '';
        filterForm.end_date = '';
    }
    applyFilters();
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.collector_id = '';
    filterForm.payment_method = '';
    filterForm.has_proof = '';
    filterForm.start_date = '';
    filterForm.end_date = '';
    applyFilters();
};

const exportScope = ref('active');
const proofModalPayment = ref(null);

const openProofModal = (pay) => {
    proofModalPayment.value = pay;
};

const isPdfProof = (url) => {
    return String(url || '').toLowerCase().split('?')[0].endsWith('.pdf');
};

const openExportSettlements = (mode = 'print') => {
    const resolvedScope = exportScope.value === 'active'
        ? (filterForm.tab || props.activeTab || 'pending')
        : exportScope.value;
    const params = new URLSearchParams();
    params.set('mode', mode);
    params.set('scope', resolvedScope);
    if (filterForm.search) params.set('search', filterForm.search);
    if (filterForm.collector_id) params.set('collector_id', filterForm.collector_id);
    if (filterForm.payment_method) params.set('payment_method', filterForm.payment_method);
    if (filterForm.has_proof) params.set('has_proof', filterForm.has_proof);
    if (filterForm.start_date) params.set('start_date', filterForm.start_date);
    if (filterForm.end_date) params.set('end_date', filterForm.end_date);

    window.open(`/customer-settlements/export?${params.toString()}`, '_blank');
};

const formatRupiah = (number) => {
    return new Intl.NumberFormat('id-ID').format(Number(number || 0));
};

const MONTHS_SHORT_ID = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const formatDateYmd = (rawDate) => {
    if (!rawDate) return '-';
    const str = String(rawDate).slice(0, 10);
    const parts = str.split('-');
    if (parts.length === 3) {
        const year = parts[0];
        const monthIdx = parseInt(parts[1], 10) - 1;
        const day = parts[2];
        if (monthIdx >= 0 && monthIdx < 12) {
            return `${day} ${MONTHS_SHORT_ID[monthIdx]} ${year}`;
        }
    }
    return new Date(rawDate).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const formatMethodLabel = (method) => {
    const m = String(method || '').toLowerCase();
    if (m === 'cash' || m === 'tunai') return 'Tunai';
    if (m === 'transfer') return 'Transfer';
    if (m === 'payment_gateway') return 'Payment Gateway';
    if (m === 'qris') return 'QRIS';
    if (m === 'loket' || m === 'reseller_balance') return 'Loket Mitra';
    return method || 'Tunai';
};

const getMethodBadgeClass = (method) => {
    const m = String(method || '').toLowerCase();
    if (m === 'cash' || m === 'tunai') return 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800';
    if (m === 'transfer') return 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200 dark:border-blue-800';
    if (m === 'payment_gateway') return 'bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 border border-teal-200 dark:border-teal-800';
    if (m === 'qris') return 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200 dark:border-purple-800';
    if (m === 'loket' || m === 'reseller_balance') return 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800';
    return 'bg-gray-100 dark:bg-slate-800 text-gray-700 dark:text-slate-300 border border-gray-200 dark:border-slate-700';
};

const approve = async (pay, fromModal = false) => {
    if (!props.can_approve) return;

    const custName = pay.customer?.name || 'Pelanggan';
    const invNum = pay.invoice?.invoice_number || '';
    const result = await Swal.fire({
        title: 'Validasi Setoran Ini?',
        html: `Konfirmasi penerimaan dana <b>Rp ${formatRupiah(pay.amount)}</b> dari <b>${custName}</b> ${invNum ? `(${invNum})` : ''}.<br><span style="font-size:12px;color:#64748b;">Tagihan akan otomatis diperbarui &amp; isolir dibuka bila lunas.</span>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
        confirmButtonText: '✓ Ya, Validasi Sekarang',
        cancelButtonText: 'Batal',
        reverseButtons: true,
    });

    if (result.isConfirmed) {
        router.post(route('customer-settlements.approve', pay.id), {}, {
            preserveScroll: true,
            onSuccess: () => {
                if (fromModal) {
                    proofModalPayment.value = null;
                }
            },
        });
    }
};

const cancel = async (pay, fromModal = false) => {
    if (!pay.can_cancel) return;

    const isVerified = pay.status === 'verified';
    const custName = pay.customer?.name || 'Pelanggan';
    const invNum = pay.invoice?.invoice_number || '';
    const result = await Swal.fire({
        title: isVerified ? 'Batalkan Setoran Tervalidasi?' : 'Tolak / Hapus Setoran Pending?',
        html: isVerified
            ? `Anda akan menghapus pembayaran tervalidasi sebesar <b>Rp ${formatRupiah(pay.amount)}</b> milik <b>${custName}</b> ${invNum ? `(${invNum})` : ''}.<br><span style="font-size:12px;color:#dc2626;">Status Invoice akan dikembalikan ke belum lunas / sebagian.</span>`
            : `Hapus setoran pending <b>Rp ${formatRupiah(pay.amount)}</b> milik <b>${custName}</b> ${invNum ? `(${invNum})` : ''}?<br><span style="font-size:12px;color:#64748b;">Pelanggan atau penagih dapat menginput ulang setoran yang benar.</span>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: isVerified ? '✕ Ya, Batalkan Setoran' : '✕ Ya, Tolak & Hapus',
        cancelButtonText: 'Kembali',
        reverseButtons: true,
    });

    if (result.isConfirmed) {
        router.post(route('customer-settlements.cancel', pay.id), {}, {
            preserveScroll: true,
            onSuccess: () => {
                if (fromModal) {
                    proofModalPayment.value = null;
                }
            },
        });
    }
};
</script>
