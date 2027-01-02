<template>
    <AppLayout title="Pelanggan Gratis" subtitle="Manajemen pelanggan non-berbayar, fasilitas kantor, kompensasi jalur & CSR">
        <div class="max-w-7xl mx-auto space-y-3.5 pb-10 font-sans">
            <CustomerCategoryTabs />
            
            <!-- Alert Messages -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/90 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs flex items-center gap-2">
                <span>✅</span>
                <span>{{ $page.props.flash.success }}</span>
            </div>
            <div v-if="$page.props.flash?.error" class="bg-rose-50 dark:bg-rose-950/60 border border-rose-200/90 dark:border-rose-800 text-rose-800 dark:text-rose-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs flex items-center gap-2">
                <span>❌</span>
                <span>{{ $page.props.flash.error }}</span>
            </div>

            <!-- Executive Compact Action Bar -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 px-4 py-2.5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-emerald-600 text-white flex items-center justify-center text-sm shrink-0 shadow-2xs">🎁</div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight truncate">Pelanggan Gratis (CSR &amp; Kompensasi)</h2>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800">Bebas Invoice</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Otomatis dibebaskan dari penerbitan tagihan billing bulanan.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <Link 
                        v-can="'customers_all_create'"
                        :href="route('customers.create', { service_status: 'gratis' })"
                        class="inline-flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white px-3 py-1.5 rounded-xl font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer whitespace-nowrap"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Booking Pelanggan Gratis</span>
                    </Link>
                </div>
            </div>

            <!-- ── 4 HORIZONTAL SPLIT-RAIL TELEMETRY TILES ── -->
            <div v-can="'customers_card_summary'" :class="['ws-kpi-compact grid grid-cols-2 gap-2.5', canViewNominal ? 'lg:grid-cols-4' : 'lg:grid-cols-3']">
                
                <!-- Card 1: Total Pelanggan Gratis -->
                <div 
                    @click="selectCardFilter('all')"
                    class="rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none"
                    :class="!filterForm.status && !filterForm.connection_status ? 'bg-emerald-50/85 dark:bg-emerald-950/45 ring-2 ring-emerald-500/30 border-emerald-400 shadow-sm' : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 shadow-2xs hover:shadow-sm'"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-500 to-teal-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 leading-none truncate">Total Gratis</span>
                            <span class="text-[8.5px] bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 px-1.5 py-0.5 rounded font-bold leading-none shrink-0">100% Free</span>
                        </div>
                        <div class="text-[18px] font-black text-slate-900 dark:text-white leading-tight tabular-nums mt-0.5">{{ stats.total || 0 }}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Bebas Invoice Bulanan</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 2: Layanan Aktif -->
                <div 
                    @click="selectCardFilter('active')"
                    class="rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none"
                    :class="filterForm.status === 'active' ? 'bg-teal-50/85 dark:bg-teal-950/45 ring-2 ring-teal-500/30 border-teal-400 shadow-sm' : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-teal-300 shadow-2xs hover:shadow-sm'"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-teal-400 to-cyan-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-teal-700 dark:text-teal-400 leading-none truncate">Pelanggan Aktif</span>
                            <span class="text-[8.5px] bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 px-1.5 py-0.5 rounded font-bold leading-none shrink-0">{{ stats.total > 0 ? Math.round((stats.active / stats.total) * 100) : 0 }}%</span>
                        </div>
                        <div class="text-[18px] font-black text-teal-700 dark:text-teal-300 leading-tight tabular-nums mt-0.5">{{ stats.active || 0 }}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Status aktif terhubung</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-teal-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 3: Total Bandwidth -->
                <div class="bg-white dark:bg-slate-900 rounded-xl px-3 py-2 border border-slate-200/85 dark:border-slate-700/80 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2.5">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-blue-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400 leading-none truncate">Alokasi Bandwidth</div>
                        <div class="text-[18px] font-black text-indigo-700 dark:text-indigo-300 leading-tight tabular-nums mt-0.5">
                            {{ stats.total_bandwidth || 0 }} <span class="text-[11px] font-bold text-slate-400">Mbps</span>
                        </div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Kapasitas pipa jaringan</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 4: Nilai CSR Bulanan (Executive Dark Spotlight) -->
                <div v-if="canViewNominal" class="bg-slate-900 dark:bg-slate-950 rounded-xl px-3 py-2 border border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2.5">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-purple-400 to-fuchsia-400 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Valuasi CSR / Bln</span>
                            <span class="text-[8.5px] bg-white/10 text-purple-200 px-1.5 py-0.5 rounded font-bold leading-none shrink-0">CSR</span>
                        </div>
                        <div class="text-[16px] sm:text-[17px] font-black text-white leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats.monthly_csr_value || 0) }}
                        </div>
                        <div class="text-[10px] text-purple-300/85 font-medium truncate mt-0.5">Nilai paket digratiskan</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-purple-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>

            </div>

            <!-- ── 2. TABS STATUS KONEKSI (SEMUA / ONLINE / OFFLINE) ── -->
            <div class="flex items-center gap-1.5 bg-white dark:bg-slate-900 p-1.5 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-x-auto">
                <button 
                    @click="selectCardFilter('all')"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all whitespace-nowrap cursor-pointer"
                    :class="!filterForm.connection_status && !filterForm.status ? 'bg-slate-900 dark:bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'"
                >
                    <span>📋</span> Semua Gratis
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums"
                        :class="!filterForm.connection_status && !filterForm.status ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300'">
                        {{ stats.total || 0 }}
                    </span>
                </button>

                <button 
                    @click="selectCardFilter('online')"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all whitespace-nowrap cursor-pointer"
                    :class="filterForm.connection_status === 'online' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'"
                >
                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    Online
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums"
                        :class="filterForm.connection_status === 'online' ? 'bg-white/20 text-white' : 'bg-emerald-50 text-emerald-700 border border-emerald-200'">
                        {{ stats.online || 0 }}
                    </span>
                </button>

                <button 
                    @click="selectCardFilter('offline')"
                    class="px-3 py-1.5 rounded-xl text-xs font-bold flex items-center gap-1.5 transition-all whitespace-nowrap cursor-pointer"
                    :class="filterForm.connection_status === 'offline' ? 'bg-rose-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:bg-slate-100 dark:hover:bg-slate-800'"
                >
                    <span class="w-2 h-2 rounded-full bg-rose-400"></span>
                    Offline
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black leading-none tabular-nums"
                        :class="filterForm.connection_status === 'offline' ? 'bg-white/20 text-white' : 'bg-rose-50 text-rose-700 border border-rose-200'">
                        {{ stats.offline || 0 }}
                    </span>
                </button>
            </div>

            <!-- ── FILTER BAR (COLLAPSIBLE) ── -->
            <div v-can="'customers_filter_search'">
                <CollapsibleFilterPanel
                    :active-count="(filterForm.area_id ? 1 : 0) + (filterForm.package_id ? 1 : 0) + (filterForm.access_mode ? 1 : 0)"
                    :show-reset="Boolean(filterForm.search || filterForm.area_id || filterForm.package_id || filterForm.access_mode || filterForm.status)"
                    @reset="resetFilters"
                >
                    <template #toolbar>
                        <div class="relative flex-1 min-w-[220px]">
                            <input 
                                type="text" 
                                v-model="filterForm.search" 
                                @input="onSearchInput"
                                @keyup.enter="applyFilters"
                                placeholder="Cari nama, kode, HP, user PPPoE..." 
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 pl-8 pr-7 py-2 transition-colors"
                            />
                            <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <button 
                                v-if="filterForm.search" 
                                @click="filterForm.search = ''; applyFilters()" 
                                type="button" 
                                class="absolute right-2 top-2 text-gray-400 hover:text-gray-600 text-xs p-0.5 rounded-full hover:bg-gray-100 cursor-pointer"
                                title="Hapus pencarian"
                            >
                                ✕
                            </button>
                        </div>
                    </template>

                    <template #filters>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 w-full">
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">Wilayah / Area</label>
                                <select 
                                    v-model="filterForm.area_id" 
                                    @change="applyFilters"
                                    class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 py-2 transition-colors cursor-pointer"
                                >
                                    <option value="">Semua Wilayah</option>
                                    <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">Paket Layanan</label>
                                <select 
                                    v-model="filterForm.package_id" 
                                    @change="applyFilters"
                                    class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 py-2 transition-colors cursor-pointer"
                                >
                                    <option value="">Semua Paket</option>
                                    <option v-for="p in packages" :key="p.id" :value="p.id">{{ p.name }} ({{ p.speed_mbps }} Mbps)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">Mode Akses</label>
                                <select 
                                    v-model="filterForm.access_mode" 
                                    @change="applyFilters"
                                    class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 py-2 transition-colors cursor-pointer font-medium"
                                >
                                    <option value="">Semua Mode</option>
                                    <option value="pppoe">⚡ PPPoE</option>
                                    <option value="static">🌐 Static IP</option>
                                    <option value="hotspot">📶 Hotspot</option>
                                </select>
                            </div>
                        </div>
                    </template>
                </CollapsibleFilterPanel>
            </div>

            <!-- ── TABEL DAFTAR PELANGGAN GRATIS ── -->
            <div class="bg-white rounded-3xl shadow-[0_4px_20px_rgb(0,0,0,0.03)] border border-gray-100 overflow-hidden">
                <div class="p-6 border-b border-gray-100 bg-gray-50/50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <span>🎁</span> Daftar Pelanggan Non-Invoice (Gratis)
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">Menampilkan seluruh data pelanggan dengan status non-berbayar.</p>
                    </div>
                    
                    <div class="flex items-center gap-2">
                        <Link 
                            :href="route('customers.index')" 
                            class="inline-flex items-center gap-1.5 text-xs font-bold text-gray-600 hover:text-gray-900 bg-white border border-gray-200 px-3 py-1.5 rounded-xl shadow-xs transition"
                        >
                            <span>Semua Pelanggan &rarr;</span>
                        </Link>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Pelanggan</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Paket &amp; Bandwidth</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status Layanan</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Wilayah &amp; Alamat</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status &amp; Mode Akses</th>
                                <th scope="col" class="px-6 py-4 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <tr v-for="c in customers.data" :key="c.id" class="hover:bg-gray-50/50 transition-colors">
                                <!-- Pelanggan Info -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-3">
                                        <div class="relative shrink-0">
                                            <div :class="[
                                                'w-10 h-10 rounded-2xl font-bold flex items-center justify-center text-sm shadow-xs border',
                                                isCustomerOnline(c) 
                                                    ? 'bg-emerald-100 text-emerald-800 border-emerald-300 ring-2 ring-emerald-400/60' 
                                                    : 'bg-gray-100 text-gray-700 border-gray-200'
                                            ]">
                                                {{ (c.name || 'P')[0].toUpperCase() }}
                                            </div>
                                            <span v-if="isCustomerOnline(c)" class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 rounded-full bg-emerald-500 border-2 border-white ring-1 ring-emerald-300"></span>
                                        </div>
                                        <div>
                                            <div :class="isCustomerOnline(c) ? 'text-emerald-600' : 'text-gray-900'" class="text-sm font-bold flex items-center gap-1.5">
                                                <span v-if="isCustomerOnline(c)" class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
                                                <span>{{ c.name }}</span>
                                                <span v-if="c.is_reseller" class="text-[9px] font-black uppercase px-1.5 py-0.2 bg-purple-100 text-purple-700 rounded">Reseller</span>
                                            </div>
                                            <div :class="isCustomerOnline(c) ? 'text-emerald-700/80 font-medium' : 'text-gray-500'" class="text-xs font-mono mt-0.5">
                                                {{ c.customer_code }}
                                            </div>
                                            <div class="text-xs text-gray-400 flex items-center gap-2 mt-0.5">
                                                <span v-if="c.phone">{{ c.phone }}</span>
                                                <a v-if="c.phone" :href="`https://wa.me/${c.phone.replace(/^0/, '62')}`" target="_blank" class="text-[10px] text-emerald-600 font-bold hover:underline">
                                                    💬 WA
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Paket & Bandwidth -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">
                                        {{ c.package?.name || 'Paket Kustom' }}
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-1">
                                        <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            ⚡ {{ c.package?.speed_mbps || 0 }} Mbps
                                        </span>
                                        <span v-if="canViewNominal" class="text-[11px] text-gray-400 line-through">
                                            Rp {{ formatRupiah(c.package?.price || 0) }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Status Layanan -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-1 items-start">
                                        <span class="inline-flex items-center gap-1.5 text-xs font-black px-2.5 py-1 rounded-xl bg-emerald-100 text-emerald-800 border border-emerald-300 shadow-xs">
                                            <span>🎁</span>
                                            <span>{{ canViewNominal ? 'GRATIS (Rp 0)' : 'GRATIS' }}</span>
                                        </span>
                                        <span class="text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded-md">
                                            Bebas Invoice Tagihan
                                        </span>
                                        <span v-if="c.notes" class="text-[11px] text-gray-500 italic line-clamp-1 max-w-[200px]" :title="c.notes">
                                            📝 {{ c.notes }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Wilayah & Alamat -->
                                <td class="px-6 py-4">
                                    <div class="text-xs font-bold text-gray-800">
                                        {{ c.areaModel?.name || c.area || '-' }}
                                    </div>
                                    <div class="text-[11px] text-gray-500 line-clamp-2 max-w-[220px] mt-0.5">
                                        {{ c.address }}
                                    </div>
                                    <div v-if="c.latitude && c.longitude" class="mt-1">
                                        <a :href="`https://www.google.com/maps?q=${c.latitude},${c.longitude}`" target="_blank" class="inline-flex items-center gap-1 text-[10px] text-blue-600 hover:underline font-bold">
                                            📍 Maps
                                        </a>
                                    </div>
                                </td>

                                <!-- Status & Mode Akses -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-1.5">
                                        <span 
                                            class="w-2.5 h-2.5 rounded-full"
                                            :class="isCustomerOnline(c) ? 'bg-emerald-500 animate-pulse' : 'bg-rose-400'"
                                        ></span>
                                        <span 
                                            class="text-xs font-black"
                                            :class="isCustomerOnline(c) ? 'text-emerald-700' : 'text-rose-600'"
                                        >
                                            {{ isCustomerOnline(c) ? 'Online' : 'Offline' }}
                                        </span>
                                        <span 
                                            class="text-[10px] font-bold uppercase px-1.5 py-0.5 rounded border ml-1 shadow-2xs"
                                            :class="getAccessModeBadgeClass(getAccessMode(c))"
                                        >
                                            {{ getAccessModeLabel(getAccessMode(c)) }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 font-mono mt-1 flex items-center gap-1">
                                        <span class="text-gray-400 text-[10px]">User:</span>
                                        <span v-if="c.ont?.pppoe_user || c.ont?.hotspot_user" class="font-bold text-gray-700 truncate max-w-[140px]">{{ c.ont?.pppoe_user || c.ont?.hotspot_user }}</span>
                                        <span v-else class="italic text-amber-600 font-semibold font-sans">Belum diset</span>
                                    </div>
                                    <div class="mt-0.5 flex items-center gap-1.5">
                                        <span class="text-[9px] uppercase px-1.5 py-0.2 rounded font-bold" :class="c.status === 'active' ? 'bg-green-100 text-green-700' : 'bg-amber-100 text-amber-700'">
                                            {{ c.status === 'active' ? 'Aktif' : c.status }}
                                        </span>
                                        <span v-if="c.ont?.serial_number" class="text-[9px] text-gray-400 font-mono">
                                            SN: {{ c.ont.serial_number }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Aksi -->
                                <td class="px-6 py-4 whitespace-nowrap text-right text-xs font-medium">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <!-- Lihat Detail -->
                                        <Link 
                                            :href="route('customers.show', c.id)" 
                                            class="p-2 rounded-xl text-gray-500 hover:bg-gray-100 hover:text-indigo-600 transition" 
                                            title="Lihat Profil Pelanggan"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </Link>

                                        <!-- Edit -->
                                        <Link 
                                            v-can="'customers_all_edit'"
                                            :href="route('customers.edit', c.id)" 
                                            class="p-2 rounded-xl text-gray-500 hover:bg-gray-100 hover:text-amber-600 transition" 
                                            title="Edit Data"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                        </Link>

                                        <!-- Ubah ke Berbayar -->
                                        <button 
                                            v-can="'customers_all_edit'"
                                            @click="openSwitchModal(c)" 
                                            class="inline-flex items-center gap-1 bg-amber-50 hover:bg-amber-100 text-amber-700 px-3 py-1.5 rounded-xl border border-amber-200 transition text-xs font-bold cursor-pointer"
                                            title="Ubah status ke Berbayar"
                                        >
                                            <span>💳 Jadikan Berbayar</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!customers.data.length">
                                <td colspan="6" class="px-6 py-16 text-center text-gray-500">
                                    <div class="max-w-sm mx-auto flex flex-col items-center">
                                        <div class="w-14 h-14 rounded-3xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-3xl mb-3 shadow-inner">
                                            🎁
                                        </div>
                                        <p class="font-bold text-gray-800 text-base">Tidak ada pelanggan gratis</p>
                                        <p class="text-xs text-gray-400 mt-1">Belum ada pelanggan berstatus gratis yang cocok dengan pencarian / filter Anda.</p>
                                        <button 
                                            v-if="hasActiveFilters" 
                                            @click="resetFilters" 
                                            class="mt-3 text-xs text-emerald-600 font-bold hover:underline cursor-pointer"
                                        >
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="customers.links && customers.links.length > 3" class="px-6 py-4 bg-gray-50/50 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="text-xs text-gray-500">
                        Menampilkan <span class="font-bold">{{ customers.from || 0 }}</span> - <span class="font-bold">{{ customers.to || 0 }}</span> dari <span class="font-bold">{{ customers.total || 0 }}</span> pelanggan gratis
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Link 
                            v-for="(link, i) in customers.links" 
                            :key="i" 
                            :href="link.url || '#'" 
                            v-html="link.label"
                            class="px-3 py-1.5 text-xs rounded-lg border transition-all"
                            :class="[
                                link.active ? 'bg-emerald-600 text-white font-bold border-emerald-600 shadow-sm' : 'bg-white text-gray-600 hover:bg-gray-50 border-gray-200',
                                !link.url ? 'opacity-40 pointer-events-none' : ''
                            ]"
                        />
                    </div>
                </div>

            </div>

        </div>

        <!-- ── MODAL BERALIH STATUS KE BERBAYAR ── -->
        <Teleport to="body">
            <div v-if="showModal && selectedCustomer" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showModal = false"></div>
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-md p-6 overflow-hidden animate-fade-in-up border border-gray-100">
                    <div class="flex items-center justify-between pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-amber-100 text-amber-700 flex items-center justify-center text-lg">
                                💳
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Ubah Menjadi Berbayar</h3>
                                <p class="text-xs text-gray-500">{{ selectedCustomer.name }} ({{ selectedCustomer.customer_code }})</p>
                            </div>
                        </div>
                        <button @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg">✕</button>
                    </div>

                    <form @submit.prevent="submitSwitchStatus" class="space-y-4 pt-4">
                        <div class="bg-amber-50 border border-amber-200 p-3.5 rounded-2xl text-xs text-amber-800">
                            <p class="font-bold">Konfirmasi Pengalihan Layanan</p>
                            <p class="mt-1">
                                Mengubah pelanggan ini ke status <strong>Berbayar</strong> akan mengaktifkan kembali tarif bulanan normal<template v-if="canViewNominal"> (<strong>Rp {{ formatRupiah(selectedCustomer.package?.price || 0) }}</strong>)</template> dan sistem billing akan mulai menerbitkan invoice rutin.
                            </p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Catatan / Alasan Pengalihan</label>
                            <textarea 
                                v-model="switchForm.notes" 
                                rows="2" 
                                placeholder="Contoh: Masa trial selesai / kesepakatan kompensasi berakhir..."
                                class="w-full text-xs rounded-xl border-gray-200 p-2.5 focus:ring-amber-500 focus:border-amber-500"
                            ></textarea>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                            <button 
                                type="button" 
                                @click="showModal = false" 
                                class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 text-gray-700 hover:bg-gray-200 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="switchForm.processing"
                                class="px-5 py-2 rounded-xl text-xs font-bold bg-amber-600 text-white hover:bg-amber-700 shadow-sm transition cursor-pointer disabled:opacity-50"
                            >
                                {{ switchForm.processing ? 'Memproses...' : 'Ya, Ubah Jadi Berbayar' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { router, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CustomerCategoryTabs from '@/Components/CustomerCategoryTabs.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import { usePermission } from '@/Composables/usePermission';

const { can } = usePermission();

const props = defineProps({
    canViewNominal: { type: Boolean, default: null },
    customers: Object,
    packages: Array,
    areas: Array,
    filters: Object,
    onlineUsernames: Array,
    stats: Object,
});

const canViewNominal = computed(() => {
    if (typeof props.canViewNominal === 'boolean') {
        return props.canViewNominal && can('customers_field_nominal');
    }
    return can('customers_field_nominal');
});

const filterForm = reactive({
    search: props.filters?.search || '',
    area_id: props.filters?.area_id || '',
    package_id: props.filters?.package_id || '',
    status: props.filters?.status || '',
    connection_status: props.filters?.connection_status || '',
    access_mode: props.filters?.access_mode || '',
});

// Sinkronkan form jika ada perubahan props dari router / browser navigation
watch(() => props.filters, (newFilters) => {
    if (newFilters) {
        filterForm.search = newFilters.search || '';
        filterForm.area_id = newFilters.area_id || '';
        filterForm.package_id = newFilters.package_id || '';
        filterForm.status = newFilters.status || '';
        filterForm.connection_status = newFilters.connection_status || '';
        filterForm.access_mode = newFilters.access_mode || '';
    }
}, { deep: true });

const selectCardFilter = (type) => {
    if (type === 'all') {
        filterForm.status = '';
        filterForm.connection_status = '';
    } else if (type === 'active') {
        filterForm.status = filterForm.status === 'active' ? '' : 'active';
        filterForm.connection_status = '';
    } else if (type === 'online') {
        filterForm.connection_status = filterForm.connection_status === 'online' ? '' : 'online';
        filterForm.status = '';
    } else if (type === 'offline') {
        filterForm.connection_status = filterForm.connection_status === 'offline' ? '' : 'offline';
        filterForm.status = '';
    }
    applyFilters();
};

const setConnectionTab = (status) => {
    filterForm.connection_status = filterForm.connection_status === status ? '' : status;
    applyFilters();
};

const hasActiveFilters = computed(() => {
    return !!(filterForm.search || filterForm.area_id || filterForm.package_id || filterForm.status || filterForm.connection_status || filterForm.access_mode);
});

let searchTimeout = null;
const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 400);
};

const applyFilters = () => {
    router.get('/customers/gratis', {
        search: filterForm.search || undefined,
        area_id: filterForm.area_id || undefined,
        package_id: filterForm.package_id || undefined,
        status: filterForm.status || undefined,
        connection_status: filterForm.connection_status || undefined,
        access_mode: filterForm.access_mode || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.area_id = '';
    filterForm.package_id = '';
    filterForm.status = '';
    filterForm.connection_status = '';
    filterForm.access_mode = '';
    router.get('/customers/gratis', {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const formatRupiah = (val) => {
    return new Intl.NumberFormat('id-ID').format(val || 0);
};

const onlineLookupSet = computed(() => {
    const set = new Set();
    for (const u of (props.onlineUsernames || [])) {
        const key = String(u || '').trim().toLowerCase();
        if (!key) continue;
        set.add(key);
        const stripped = key.replace(/@.+$/, '');
        if (stripped && stripped !== key) set.add(stripped);
    }
    return set;
});

const isCustomerOnline = (customer) => {
    if (typeof customer?.is_online === 'boolean') return customer.is_online;
    const candidates = [customer?.ont?.pppoe_user, customer?.ont?.hotspot_user, customer?.customer_code]
        .map((v) => String(v || '').trim().toLowerCase())
        .filter(Boolean);
    for (const key of candidates) {
        if (onlineLookupSet.value.has(key)) return true;
        const stripped = key.replace(/@.+$/, '');
        if (stripped && onlineLookupSet.value.has(stripped)) return true;
    }
    return false;
};

const getAccessMode = (customer) => {
    const mode = customer.package?.access_mode || customer.ont?.access_mode || (customer.ont?.pppoe_user ? 'pppoe' : 'static');
    return (mode || 'pppoe').toLowerCase();
};

const getAccessModeLabel = (mode) => {
    if (mode === 'pppoe') return 'PPPoE';
    if (mode === 'static' || mode === 'static_ip' || mode === 'ip_static') return 'Static IP';
    if (mode === 'hotspot') return 'Hotspot';
    return (mode || 'PPPoE').toUpperCase();
};

const getAccessModeBadgeClass = (mode) => {
    if (mode === 'pppoe') return 'bg-blue-50 text-blue-700 border-blue-200';
    if (mode === 'static' || mode === 'static_ip' || mode === 'ip_static') return 'bg-purple-50 text-purple-700 border-purple-200';
    if (mode === 'hotspot') return 'bg-amber-50 text-amber-700 border-amber-200';
    return 'bg-gray-100 text-gray-700 border-gray-200';
};

// Modal switch status
const showModal = ref(false);
const selectedCustomer = ref(null);
const switchForm = useForm({
    service_status: 'berbayar',
    notes: '',
});

const openSwitchModal = (customer) => {
    selectedCustomer.value = customer;
    switchForm.service_status = 'berbayar';
    switchForm.notes = '';
    showModal.value = true;
};

const submitSwitchStatus = () => {
    if (!selectedCustomer.value) return;
    switchForm.post(route('customers.toggle-service-status', selectedCustomer.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
        }
    });
};
</script>
