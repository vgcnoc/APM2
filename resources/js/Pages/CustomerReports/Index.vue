<template>
    <AppLayout title="Laporan Keuangan Pelanggan" subtitle="Rekapitulasi pemasukan dan piutang pelanggan internet">
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-4 pb-8">
            
            <!-- Filter Periode & Area (Collapsible) -->
            <CollapsibleFilterPanel
                :title="`Filter Periode & Wilayah (${months[(props.month || 1) - 1]} ${props.year})`"
                :active-count="drawerFiltersCount"
                :default-open="false"
                @reset="resetReportFilter"
            >
                <template #toolbar>
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div class="p-2 bg-sky-50 text-sky-600 rounded-xl shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-xs sm:text-sm font-bold text-gray-900 truncate">
                                Periode {{ months[(props.month || 1) - 1] }} {{ props.year }}
                                <span v-if="selectedAreaName" class="text-sky-600">• {{ selectedAreaName }}</span>
                            </h2>
                            <p class="text-[11px] text-gray-500 truncate">Klik Filter untuk mengubah bulan, tahun, atau wilayah</p>
                        </div>
                    </div>
                </template>

                <template #filters>
                    <div class="flex flex-wrap items-end gap-2.5">
                        <div class="min-w-[150px] flex-1 sm:flex-initial">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Wilayah / Area</label>
                            <select v-model="form.area_id" class="block w-full sm:w-44 border-gray-200 bg-gray-50 focus:bg-white rounded-xl text-xs font-medium focus:ring-sky-500 focus:border-sky-500">
                                <option value="">Semua Area</option>
                                <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                        </div>

                        <div class="min-w-[130px] flex-1 sm:flex-initial">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Bulan</label>
                            <select v-model="form.month" class="block w-full sm:w-36 border-gray-200 bg-gray-50 focus:bg-white rounded-xl text-xs font-medium focus:ring-sky-500 focus:border-sky-500">
                                <option v-for="(m, i) in months" :key="i" :value="i + 1">{{ m }}</option>
                            </select>
                        </div>

                        <div class="min-w-[100px] flex-1 sm:flex-initial">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">Tahun</label>
                            <select v-model="form.year" class="block w-full sm:w-24 border-gray-200 bg-gray-50 focus:bg-white rounded-xl text-xs font-medium focus:ring-sky-500 focus:border-sky-500">
                                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>

                        <button @click="applyFilter" type="button" class="bg-sky-600 hover:bg-sky-700 text-white px-4 py-2 rounded-xl text-xs font-bold shadow-xs transition-all whitespace-nowrap cursor-pointer">
                            Terapkan Filter
                        </button>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- Summary Cards (Interactive Executive Corporate Clean) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-3 gap-3">
                <!-- Card 1: Total Pemasukan -->
                <div
                    @click="setActiveTab('pembayaran', true)"
                    :class="[
                        'cursor-pointer transition-all rounded-2xl bg-white border shadow-2xs hover:shadow-md overflow-hidden flex flex-col justify-between min-w-0 select-none group',
                        activeTab === 'pembayaran' ? 'border-sky-400 ring-2 ring-sky-500/20' : 'border-slate-200/85 hover:border-slate-300'
                    ]"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-sky-500 to-blue-600"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Total Pemasukan Pelanggan</p>
                                <span class="text-[10px] font-bold bg-sky-50 text-sky-700 border border-sky-200/80 px-2 py-0.5 rounded-md tabular-nums shrink-0">{{ ledger.length }} Trx</span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-slate-900 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary.pemasukan) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 py-2 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span>Bulan {{ months[props.month - 1] }} {{ props.year }}</span>
                        <span class="font-bold text-sky-600 group-hover:translate-x-0.5 transition-transform">Buka Tabel &rarr;</span>
                    </div>
                </div>

                <!-- Card 2: Piutang Berjalan (Aktif) -->
                <div
                    @click="setActiveTab('piutang_aktif', true)"
                    :class="[
                        'cursor-pointer transition-all rounded-2xl bg-white border shadow-2xs hover:shadow-md overflow-hidden flex flex-col justify-between min-w-0 select-none group',
                        activeTab === 'piutang_aktif' ? 'border-amber-400 ring-2 ring-amber-500/20' : 'border-slate-200/85 hover:border-slate-300'
                    ]"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-amber-400 to-orange-500"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Piutang Pelanggan Aktif</p>
                                <span class="text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200/80 px-2 py-0.5 rounded-md tabular-nums shrink-0">{{ activePiutangList.length }} Tagihan</span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-amber-600 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary.piutang) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 py-2 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span>Tunggakan pelanggan berjalan</span>
                        <span class="font-bold text-amber-600 group-hover:translate-x-0.5 transition-transform">Buka Tabel &rarr;</span>
                    </div>
                </div>

                <!-- Card 3: Piutang Pelanggan Stop Permanen -->
                <div
                    @click="setActiveTab('piutang_terminated', true)"
                    :class="[
                        'sm:col-span-2 xl:col-span-1 cursor-pointer transition-all rounded-2xl bg-white border shadow-2xs hover:shadow-md overflow-hidden flex flex-col justify-between min-w-0 select-none group',
                        activeTab === 'piutang_terminated' ? 'border-rose-400 ring-2 ring-rose-500/20' : 'border-slate-200/85 hover:border-slate-300'
                    ]"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-rose-500 to-red-600"></div>
                        <div class="p-3.5 pb-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-[10px] font-bold text-slate-500 uppercase tracking-wider truncate">Piutang Stop Permanen</p>
                                <span class="text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200/80 px-2 py-0.5 rounded-md tabular-nums shrink-0">{{ terminatedPiutangList.length }} Tagihan</span>
                            </div>
                            <h3 class="text-lg sm:text-xl font-black text-rose-600 tabular-nums tracking-tight mt-1 leading-tight break-words">
                                Rp {{ formatRupiah(summary.piutang_terminated || 0) }}
                            </h3>
                        </div>
                    </div>
                    <div class="px-3.5 py-2 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px] text-slate-500">
                        <span>Pelanggan nonaktif / diputus</span>
                        <span class="font-bold text-rose-600 group-hover:translate-x-0.5 transition-transform">Buka Tabel &rarr;</span>
                    </div>
                </div>
            </div>

            <!-- Grafik Tren -->
            <div class="bg-white p-4 min-w-0 overflow-hidden rounded-2xl shadow-2xs border border-slate-200/85">
                <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 mb-3 flex items-center gap-2">
                    <span class="w-6 h-6 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                    </span>
                    <span>Tren Pemasukan Pelanggan (6 Bulan Terakhir)</span>
                </h3>
                <div class="h-56 sm:h-64 w-full relative z-10 min-w-0">
                    <apexchart type="area" height="100%" :options="chartOptions" :series="chartSeries"></apexchart>
                </div>
            </div>

            <!-- Bagian Rincian Data (Tabs Sinkron dengan Card) -->
            <div id="report-table-section" class="bg-white rounded-2xl shadow-2xs border border-slate-200/85 overflow-hidden min-w-0 scroll-mt-6">
                <!-- Header Tabs & Controls -->
                <div class="px-4 py-3 border-b border-slate-100 bg-slate-50/40 flex flex-col gap-3">
                    <!-- Row 1: Title and Tab Buttons -->
                    <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-sm sm:text-base font-extrabold text-slate-900">Rincian Data Laporan</h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">Selaras 100% dengan nominal kartu ringkasan di atas.</p>
                        </div>

                        <!-- Tab Buttons -->
                        <div class="flex items-center gap-1 p-1 bg-slate-100 rounded-xl w-full sm:w-fit max-w-full overflow-x-auto overscroll-x-contain border border-slate-200/70">
                            <button @click="setActiveTab('pembayaran')" 
                                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer',
                                             activeTab === 'pembayaran' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900']">
                                <span>Riwayat Pembayaran</span>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums', activeTab === 'pembayaran' ? 'bg-sky-50 text-sky-700' : 'bg-slate-200/80 text-slate-600']">
                                    {{ ledger.length }}
                                </span>
                            </button>
                            <button @click="setActiveTab('piutang_aktif')" 
                                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer',
                                             activeTab === 'piutang_aktif' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900']">
                                <span>Tunggakan Aktif</span>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums', activeTab === 'piutang_aktif' ? 'bg-amber-50 text-amber-700' : 'bg-slate-200/80 text-slate-600']">
                                    {{ activePiutangList.length }}
                                </span>
                            </button>
                            <button @click="setActiveTab('piutang_terminated')" 
                                    :class="['px-3 py-1.5 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer',
                                             activeTab === 'piutang_terminated' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-600 hover:text-slate-900']">
                                <span>Stop Permanen</span>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold tabular-nums', activeTab === 'piutang_terminated' ? 'bg-rose-50 text-rose-700' : 'bg-slate-200/80 text-slate-600']">
                                    {{ terminatedPiutangList.length }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Row 2: Search Bar & Per-Page Selector -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-2.5 pt-2.5 border-t border-slate-200/60">
                        <!-- Search Input -->
                        <div class="relative flex-1 max-w-md">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            </div>
                            <input 
                                v-model="tableSearch" 
                                type="text" 
                                :placeholder="searchPlaceholder"
                                class="block w-full pl-9 pr-8 py-1.5 text-xs bg-white border border-slate-200 rounded-xl focus:ring-slate-900/10 focus:border-slate-400 text-slate-800 placeholder-slate-400 transition-colors"
                            >
                            <button 
                                v-if="tableSearch" 
                                @click="tableSearch = ''" 
                                class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600"
                                title="Hapus Pencarian"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>

                        <!-- Per-Page Selector -->
                        <div class="flex items-center gap-2 self-end sm:self-auto text-xs text-slate-500 font-medium">
                            <span>Tampilkan:</span>
                            <select 
                                v-model.number="perPage" 
                                class="py-1 pl-2.5 pr-7 text-xs font-semibold bg-white border border-slate-200 rounded-xl focus:ring-slate-900/10 focus:border-slate-400 text-slate-700"
                            >
                                <option :value="10">10 baris</option>
                                <option :value="15">15 baris</option>
                                <option :value="25">25 baris</option>
                                <option :value="50">50 baris</option>
                                <option :value="100">100 baris</option>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- TAB 1: RIWAYAT PEMBAYARAN -->
                <div v-if="activeTab === 'pembayaran'" class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tanggal & Waktu</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pelanggan / Kode</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Area</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Invoice</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Metode & Penagih</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Nominal Diterima</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            <tr v-for="item in paginatedList" :key="item.id" class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-500 tabular-nums">
                                    {{ new Date(item.date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute:'2-digit'}) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <p class="text-xs sm:text-[13px] text-slate-900 font-bold leading-tight">{{ item.customer }}</p>
                                    <p class="text-[11px] text-slate-400 font-mono">{{ item.customer_code }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-600 font-semibold">
                                    {{ item.area }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <span class="text-[11px] font-mono font-bold text-sky-700 bg-sky-50 border border-sky-200/70 px-2 py-0.5 rounded-md">
                                        {{ item.invoice_number }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <p class="text-xs text-slate-900 capitalize font-semibold">{{ item.method }}</p>
                                    <p class="text-[11px] text-slate-400">Oleh: {{ item.collector }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right">
                                    <p class="text-xs sm:text-sm font-black text-emerald-600 tabular-nums">+ Rp {{ formatRupiah(item.amount) }}</p>
                                </td>
                            </tr>
                            <tr v-if="paginatedList.length === 0">
                                <td colspan="6" class="px-4 py-10 text-center text-slate-500 text-xs">
                                    <p v-if="tableSearch" class="font-semibold text-slate-700">Tidak ada riwayat pembayaran yang cocok dengan "<span class="text-sky-600 font-bold">{{ tableSearch }}</span>".</p>
                                    <p v-else class="font-medium">Belum ada pembayaran pelanggan terverifikasi pada periode/area ini.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- TAB 2: DAFTAR TUNGGAKAN AKTIF -->
                <div v-else-if="activeTab === 'piutang_aktif'" class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Jatuh Tempo</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pelanggan / Kode</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Area / No. HP</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">No. Invoice</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tagihan</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Terbayar</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sisa</th>
                                <th scope="col" class="px-4 py-2.5 text-center text-[11px] font-bold text-slate-500 uppercase tracking-wider">Status</th>
                                <th scope="col" class="px-4 py-2.5 text-center text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            <tr v-for="item in paginatedList" :key="item.id" class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-500 tabular-nums">
                                    {{ item.due_date }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <p class="text-xs sm:text-[13px] text-slate-900 font-bold leading-tight">{{ item.customer }}</p>
                                    <p class="text-[11px] text-slate-400 font-mono">{{ item.customer_code }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-600">
                                    <p class="font-semibold text-slate-800">{{ item.area }}</p>
                                    <p class="text-[11px] text-slate-400">{{ item.phone }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <span class="text-[11px] font-mono font-bold text-amber-700 bg-amber-50 border border-amber-200/70 px-2 py-0.5 rounded-md">
                                        {{ item.invoice_number }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right text-xs font-semibold text-slate-700 tabular-nums">
                                    Rp {{ formatRupiah(item.amount) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right text-xs font-semibold text-emerald-600 tabular-nums">
                                    Rp {{ formatRupiah(item.paid) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right text-xs sm:text-sm font-black text-amber-600 tabular-nums">
                                    Rp {{ formatRupiah(item.remaining) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-center">
                                    <span :class="['px-2 py-0.5 text-[10px] font-bold rounded-md uppercase tracking-wide border',
                                                   item.status === 'partial' ? 'bg-amber-50 text-amber-700 border-amber-200/80' : 'bg-rose-50 text-rose-700 border-rose-200/80']">
                                        {{ item.status === 'partial' ? 'Sebagian' : 'Belum Bayar' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-center">
                                    <a :href="`/invoices?search=${encodeURIComponent(item.invoice_number)}`" 
                                       class="text-[11px] font-bold text-slate-700 hover:text-slate-900 bg-white hover:bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-lg transition-colors">
                                        Tagihan &rarr;
                                    </a>
                                </td>
                            </tr>
                            <tr v-if="paginatedList.length === 0">
                                <td colspan="9" class="px-4 py-10 text-center text-slate-500 text-xs">
                                    <p v-if="tableSearch" class="font-semibold text-slate-700">Tidak ada tunggakan yang cocok dengan "<span class="text-sky-600 font-bold">{{ tableSearch }}</span>".</p>
                                    <p v-else class="font-medium">Tidak ada tunggakan dari pelanggan aktif pada periode/area ini (Lunas semua).</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- TAB 3: PIUTANG PELANGGAN STOP PERMANEN -->
                <div v-else-if="activeTab === 'piutang_terminated'" class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Tgl Stop / Due</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Pelanggan / Kode</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Area / No. HP</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">No. Invoice</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[11px] font-bold text-slate-500 uppercase tracking-wider">Alasan Stop</th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[11px] font-bold text-slate-500 uppercase tracking-wider">Sisa Piutang</th>
                                <th scope="col" class="px-4 py-2.5 text-center text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-slate-100">
                            <tr v-for="item in paginatedList" :key="item.id" class="hover:bg-slate-50/70 transition-colors">
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-500 tabular-nums">
                                    <p class="font-bold text-rose-600">{{ item.cancel_date }}</p>
                                    <p class="text-[11px] text-slate-400">Due: {{ item.due_date }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <p class="text-xs sm:text-[13px] text-slate-900 font-bold leading-tight">{{ item.customer }}</p>
                                    <p class="text-[11px] text-slate-400 font-mono">{{ item.customer_code }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-xs text-slate-600">
                                    <p class="font-semibold text-slate-800">{{ item.area }}</p>
                                    <p class="text-[11px] text-slate-400">{{ item.phone }}</p>
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap">
                                    <span class="text-[11px] font-mono font-bold text-rose-700 bg-rose-50 border border-rose-200/70 px-2 py-0.5 rounded-md">
                                        {{ item.invoice_number }}
                                    </span>
                                </td>
                                <td class="px-4 py-2.5 text-xs text-slate-600 max-w-xs truncate">
                                    {{ item.cancel_reason || '-' }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-right text-xs sm:text-sm font-black text-rose-600 tabular-nums">
                                    Rp {{ formatRupiah(item.remaining) }}
                                </td>
                                <td class="px-4 py-2.5 whitespace-nowrap text-center">
                                    <a :href="`/invoices?tab=stop_permanen&search=${encodeURIComponent(item.invoice_number)}`" 
                                       class="text-[11px] font-bold text-rose-700 hover:text-rose-900 bg-rose-50/70 hover:bg-rose-100 border border-rose-200/80 px-2.5 py-1 rounded-lg transition-colors">
                                        Kelola &rarr;
                                    </a>
                                </td>
                            </tr>
                            <tr v-if="paginatedList.length === 0">
                                <td colspan="7" class="px-4 py-10 text-center text-slate-500 text-xs">
                                    <p v-if="tableSearch" class="font-semibold text-slate-700">Tidak ada data stop permanen yang cocok dengan "<span class="text-sky-600 font-bold">{{ tableSearch }}</span>".</p>
                                    <p v-else class="font-medium">Tidak ada tunggakan dari pelanggan stop permanen pada area ini.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Bar -->
                <div v-if="filteredList.length > 0" class="px-4 py-3 border-t border-slate-100 bg-slate-50/60 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div>
                        <p class="text-xs text-slate-500">
                            Menampilkan <span class="font-bold text-slate-900">{{ fromIndex }}</span> - <span class="font-bold text-slate-900">{{ toIndex }}</span> dari <span class="font-bold text-slate-900">{{ filteredList.length }}</span> hasil
                            <span v-if="tableSearch" class="text-[11px] text-slate-400 ml-1">(difilter dari {{ currentRawList.length }} total data)</span>
                        </p>
                    </div>
                    <div v-if="totalPages > 1">
                        <nav class="relative z-0 inline-flex rounded-xl shadow-2xs -space-x-px" aria-label="Pagination">
                            <template v-for="(link, i) in paginationLinks" :key="i">
                                <button
                                    v-if="!link.disabled"
                                    type="button"
                                    @click="changePage(link.page)"
                                    v-html="link.label"
                                    class="relative inline-flex items-center px-3 py-1.5 border text-xs font-bold transition-all select-none cursor-pointer"
                                    :class="[
                                        link.active 
                                            ? 'z-10 bg-slate-900 border-slate-900 text-white' 
                                            : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50 hover:text-slate-900',
                                        { 'rounded-l-xl': i === 0, 'rounded-r-xl': i === paginationLinks.length - 1 }
                                    ]"
                                />
                                <span
                                    v-else
                                    v-html="link.label"
                                    class="relative inline-flex items-center px-3 py-1.5 border text-xs font-medium bg-slate-100/70 border-slate-200 text-slate-400 cursor-not-allowed select-none"
                                    :class="{ 'rounded-l-xl': i === 0, 'rounded-r-xl': i === paginationLinks.length - 1 }"
                                />
                            </template>
                        </nav>
                    </div>
                </div>

            </div>

        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import VueApexCharts from 'vue3-apexcharts';

const props = defineProps({
    month: Number,
    year: Number,
    area_id: [Number, String],
    areas: Array,
    summary: Object,
    chartData: Array,
    ledger: Array,
    activePiutangList: Array,
    terminatedPiutangList: Array
});

// Active tab for table: 'pembayaran' | 'piutang_aktif' | 'piutang_terminated'
const activeTab = ref('pembayaran');

// Pagination & search state
const tableSearch = ref('');
const perPage = ref(15);
const currentPage = ref(1);

const setActiveTab = (tab, scroll = false) => {
    activeTab.value = tab;
    currentPage.value = 1;
    tableSearch.value = '';
    if (scroll) {
        const el = document.getElementById('report-table-section');
        if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};

const searchPlaceholder = computed(() => {
    if (activeTab.value === 'pembayaran') return 'Cari nama, kode pelanggan, no. invoice, penagih, metode...';
    if (activeTab.value === 'piutang_aktif') return 'Cari nama, kode pelanggan, no. invoice, area, status...';
    if (activeTab.value === 'piutang_terminated') return 'Cari nama, no. invoice, alasan stop...';
    return 'Cari...';
});

// Current raw dataset for active tab
const currentRawList = computed(() => {
    if (activeTab.value === 'pembayaran') return props.ledger || [];
    if (activeTab.value === 'piutang_aktif') return props.activePiutangList || [];
    if (activeTab.value === 'piutang_terminated') return props.terminatedPiutangList || [];
    return [];
});

// Filtered dataset based on live tableSearch
const filteredList = computed(() => {
    const list = currentRawList.value;
    const query = (tableSearch.value || '').trim().toLowerCase();
    if (!query) return list;

    return list.filter(item => {
        const customer = (item.customer || '').toLowerCase();
        const customerCode = (item.customer_code || '').toLowerCase();
        const invoiceNumber = (item.invoice_number || '').toLowerCase();
        const area = (item.area || '').toLowerCase();

        if (activeTab.value === 'pembayaran') {
            const method = (item.method || '').toLowerCase();
            const collector = (item.collector || '').toLowerCase();
            return customer.includes(query) ||
                   customerCode.includes(query) ||
                   invoiceNumber.includes(query) ||
                   area.includes(query) ||
                   method.includes(query) ||
                   collector.includes(query);
        } else if (activeTab.value === 'piutang_aktif') {
            const phone = (item.phone || '').toLowerCase();
            const status = (item.status || '').toLowerCase();
            return customer.includes(query) ||
                   customerCode.includes(query) ||
                   invoiceNumber.includes(query) ||
                   area.includes(query) ||
                   phone.includes(query) ||
                   status.includes(query);
        } else if (activeTab.value === 'piutang_terminated') {
            const phone = (item.phone || '').toLowerCase();
            const reason = (item.cancel_reason || '').toLowerCase();
            return customer.includes(query) ||
                   customerCode.includes(query) ||
                   invoiceNumber.includes(query) ||
                   area.includes(query) ||
                   phone.includes(query) ||
                   reason.includes(query);
        }
        return false;
    });
});

// Total pages calculation
const totalPages = computed(() => {
    return Math.max(1, Math.ceil(filteredList.value.length / perPage.value));
});

// Sliced paginated list
const paginatedList = computed(() => {
    const start = (currentPage.value - 1) * perPage.value;
    return filteredList.value.slice(start, start + perPage.value);
});

// Counters for footer display
const fromIndex = computed(() => {
    if (filteredList.value.length === 0) return 0;
    return (currentPage.value - 1) * perPage.value + 1;
});

const toIndex = computed(() => {
    return Math.min(currentPage.value * perPage.value, filteredList.value.length);
});

// Watch search & perPage changes to reset to page 1
watch([tableSearch, perPage], () => {
    currentPage.value = 1;
});

// Pagination links generation
const paginationLinks = computed(() => {
    const total = totalPages.value;
    const cur = currentPage.value;
    const links = [];

    // Previous button
    links.push({
        label: '&laquo; Previous',
        page: cur > 1 ? cur - 1 : null,
        active: false,
        disabled: cur <= 1
    });

    if (total <= 7) {
        for (let p = 1; p <= total; p++) {
            links.push({
                label: String(p),
                page: p,
                active: p === cur,
                disabled: false
            });
        }
    } else {
        links.push({ label: '1', page: 1, active: cur === 1, disabled: false });

        if (cur > 3) {
            links.push({ label: '...', page: null, active: false, disabled: true });
        }

        const start = Math.max(2, cur - 1);
        const end = Math.min(total - 1, cur + 1);

        for (let p = start; p <= end; p++) {
            links.push({
                label: String(p),
                page: p,
                active: p === cur,
                disabled: false
            });
        }

        if (cur < total - 2) {
            links.push({ label: '...', page: null, active: false, disabled: true });
        }

        links.push({ label: String(total), page: total, active: cur === total, disabled: false });
    }

    // Next button
    links.push({
        label: 'Next &raquo;',
        page: cur < total ? cur + 1 : null,
        active: false,
        disabled: cur >= total
    });

    return links;
});

const changePage = (page) => {
    if (!page || page === currentPage.value) return;
    currentPage.value = page;
    const tableSection = document.getElementById('report-table-section');
    if (tableSection) {
        tableSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};

const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const currentYear = new Date().getFullYear();
const years = Array.from({length: 5}, (_, i) => currentYear - i);

const form = useForm({
    month: props.month,
    year: props.year,
    area_id: props.area_id || ''
});

const applyFilter = () => {
    form.get(route('customer-reports.index'), {
        preserveState: true,
        preserveScroll: true
    });
};

const selectedAreaName = computed(() => {
    if (!form.area_id) return '';
    const found = (props.areas || []).find(a => String(a.id) === String(form.area_id));
    return found ? found.name : '';
});

const drawerFiltersCount = computed(() => {
    let count = 0;
    if (form.area_id) count++;
    const now = new Date();
    if (Number(form.month) !== (now.getMonth() + 1) || Number(form.year) !== now.getFullYear()) count++;
    return count;
});

const resetReportFilter = () => {
    const now = new Date();
    form.area_id = '';
    form.month = now.getMonth() + 1;
    form.year = now.getFullYear();
    applyFilter();
};

const formatRupiah = (number) => {
    return new Intl.NumberFormat('id-ID').format(number || 0);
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
    colors: ['#0ea5e9'],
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
        categories: (props.chartData || []).map(d => d.month),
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
    },
    tooltip: {
        y: { formatter: (val) => 'Rp ' + formatRupiah(val) }
    }
}));

const chartSeries = computed(() => [
    {
        name: 'Omzet Pelanggan',
        data: (props.chartData || []).map(d => d.amount)
    }
]);
</script>
