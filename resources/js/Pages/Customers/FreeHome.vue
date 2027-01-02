<template>
    <AppLayout title="Pelanggan Free Home" subtitle="Manajemen pelanggan Voucher Rumahan ONT (Non-PPPoE & Non-Invoice)">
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
                    <div class="w-8 h-8 rounded-xl bg-amber-500 text-white flex items-center justify-center text-sm shrink-0 shadow-2xs">🏠</div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight truncate">Pelanggan Free Home</h2>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800">Voucher ONT • Non-Invoice</span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Modem ONT rumahan tanpa PPPoE RADIUS dan bebas tagihan rutin bulanan.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <Link 
                        v-can="'customers_all_create'"
                        :href="route('customers.create', { service_status: 'free_home' })"
                        class="inline-flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 dark:bg-amber-600 dark:hover:bg-amber-500 text-white px-3 py-1.5 rounded-xl font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer whitespace-nowrap"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Booking Free Home</span>
                    </Link>
                </div>
            </div>

            <!-- ── 4 HORIZONTAL SPLIT-RAIL TELEMETRY TILES ── -->
            <div v-can="'customers_card_summary'" class="ws-kpi-compact grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                
                <!-- Card 1: Total Pelanggan Free Home (Executive Dark Spotlight) -->
                <div 
                    @click="filterCard('all')"
                    :class="[
                        'rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none bg-slate-900 dark:bg-slate-950',
                        !filterForm.status && !filterForm.has_ont && !filterForm.has_odp
                            ? 'border-amber-400 ring-2 ring-amber-500/35 shadow-sm'
                            : 'border-slate-800 dark:border-slate-700/90 hover:border-amber-400/70 shadow-xs'
                    ]"
                    title="Klik untuk tampilkan semua pelanggan Free Home"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Total Free Home</span>
                            <span class="text-[8.5px] bg-white/10 text-amber-200 px-1.5 py-0.5 rounded font-bold leading-none shrink-0">ONT</span>
                        </div>
                        <div class="text-[18px] font-black text-white leading-tight tabular-nums mt-0.5">{{ stats.total || 0 }}</div>
                        <div class="text-[10px] text-amber-300/85 font-medium truncate mt-0.5">Bebas Invoice Rutin</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-amber-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>

                <!-- Card 2: Layanan Aktif -->
                <div 
                    @click="filterCard('active')"
                    :class="[
                        'rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none',
                        filterForm.status === 'active'
                            ? 'bg-emerald-50/85 dark:bg-emerald-950/45 border-emerald-400 ring-2 ring-emerald-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 shadow-2xs hover:shadow-sm'
                    ]"
                    title="Klik untuk filter pelanggan Aktif (klik lagi untuk reset)"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-500 to-teal-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 leading-none truncate">Pelanggan Aktif</span>
                            <span class="text-[8.5px] bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 px-1.5 py-0.5 rounded font-bold leading-none shrink-0">{{ stats.total > 0 ? Math.round((stats.active / stats.total) * 100) : 0 }}%</span>
                        </div>
                        <div class="text-[18px] font-black text-emerald-700 dark:text-emerald-300 leading-tight tabular-nums mt-0.5">{{ stats.active || 0 }}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Siap pakai aktif</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 3: Terpasang ONT -->
                <div 
                    @click="filterCard('ont')"
                    :class="[
                        'rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none',
                        filterForm.has_ont === 'yes'
                            ? 'bg-sky-50/85 dark:bg-sky-950/45 border-sky-400 ring-2 ring-sky-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-sky-300 shadow-2xs hover:shadow-sm'
                    ]"
                    title="Klik untuk filter yang terpasang ONT (klik lagi untuk reset)"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-500 to-blue-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400 leading-none truncate">Terpasang ONT</div>
                        <div class="text-[18px] font-black text-sky-700 dark:text-sky-300 leading-tight tabular-nums mt-0.5">{{ stats.installed_ont || 0 }}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Modem di lokasi</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 4: Terhubung ODP -->
                <div 
                    @click="filterCard('odp')"
                    :class="[
                        'rounded-xl px-3 py-2 border transition-all cursor-pointer relative overflow-hidden group flex items-center gap-2.5 select-none',
                        filterForm.has_odp === 'yes'
                            ? 'bg-indigo-50/85 dark:bg-indigo-950/45 border-indigo-400 ring-2 ring-indigo-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-indigo-300 shadow-2xs hover:shadow-sm'
                    ]"
                    title="Klik untuk filter yang terhubung ke ODP (klik lagi untuk reset)"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-violet-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400 leading-none truncate">Terhubung ODP</div>
                        <div class="text-[18px] font-black text-indigo-700 dark:text-indigo-300 leading-tight tabular-nums mt-0.5">{{ stats.with_odp || 0 }}</div>
                        <div class="text-[10px] text-slate-500 dark:text-slate-400 font-medium truncate mt-0.5">Jalur dropcore fiber</div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

            </div>

            <!-- ── FILTER BAR (COLLAPSIBLE) ── -->
            <div v-can="'customers_filter_search'">
                <CollapsibleFilterPanel
                    :active-count="(filterForm.area_id ? 1 : 0) + (filterForm.status ? 1 : 0) + (filterForm.has_ont ? 1 : 0) + (filterForm.has_odp ? 1 : 0)"
                    :show-reset="hasActiveFilters"
                    @reset="resetFilters"
                >
                    <template #toolbar>
                        <div class="relative flex-1 min-w-[220px]">
                            <input 
                                type="text" 
                                v-model="filterForm.search" 
                                @input="onSearchInput"
                                @keyup.enter="applyFilters"
                                placeholder="Cari nama, kode pelanggan, no HP, SN / model ONT..." 
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-amber-500 focus:border-amber-500 pl-8 pr-7 py-2 transition-colors"
                            />
                            <svg class="w-4 h-4 text-gray-400 absolute left-2.5 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                            <button 
                                v-if="filterForm.search" 
                                @click="filterForm.search = ''; applyFilters()" 
                                type="button" 
                                class="absolute right-2.5 top-2.5 text-gray-400 hover:text-gray-600 text-xs p-0.5 rounded-full hover:bg-gray-100 cursor-pointer"
                                title="Hapus pencarian"
                            >
                                ✕
                            </button>
                        </div>
                    </template>

                    <template #filters>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 w-full">
                            <!-- Filter Area / Wilayah -->
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">Wilayah / Area</label>
                                <select 
                                    v-model="filterForm.area_id" 
                                    @change="applyFilters"
                                    class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-amber-500 focus:border-amber-500 py-2 transition-colors cursor-pointer"
                                >
                                    <option value="">Semua Wilayah</option>
                                    <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                                </select>
                            </div>

                            <!-- Filter Status Pelanggan -->
                            <div>
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">Status PSB</label>
                                <select 
                                    v-model="filterForm.status" 
                                    @change="applyFilters"
                                    class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-white focus:bg-white focus:ring-2 focus:ring-amber-500 focus:border-amber-500 py-2 transition-colors cursor-pointer"
                                >
                                    <option value="">Semua Status</option>
                                    <option value="active">Aktif</option>
                                    <option value="installing">Proses Pasang</option>
                                    <option value="survey">Survey</option>
                                    <option value="booking">Booking</option>
                                </select>
                            </div>
                        </div>
                    </template>
                </CollapsibleFilterPanel>
            </div>

            <!-- ── TABEL DAFTAR PELANGGAN FREE HOME ── -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-[15px] font-extrabold text-slate-900 dark:text-white flex items-center gap-2 tracking-tight">
                            <span>🏠</span> Daftar Pelanggan Free Home (Voucher Rumahan)
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Modem ONT rumahan tanpa akun RADIUS PPPoE dan bebas penagihan rutin.</p>
                    </div>
                    
                    <div class="flex items-center gap-2 shrink-0">
                        <Link 
                            :href="route('customers.index')" 
                            class="inline-flex items-center gap-1 text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-2.5 py-1.5 rounded-xl shadow-2xs transition"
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
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Perangkat ONT &amp; ODP</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status Layanan</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Wilayah &amp; Alamat</th>
                                <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Tahap PSB</th>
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
                                                    : 'bg-amber-100 text-amber-800 border-amber-200'
                                            ]">
                                                🏠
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

                                <!-- Perangkat ONT & ODP -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div v-if="c.ont">
                                        <div class="text-sm font-bold text-gray-900 flex items-center gap-1.5">
                                            <span>📟 {{ c.ont.model || 'ONT Standar' }}</span>
                                        </div>
                                        <div class="text-xs text-gray-500 font-mono mt-0.5">
                                            SN: <span class="font-bold text-gray-700">{{ c.ont.serial_number || c.ont.sn || '-' }}</span>
                                        </div>
                                        <div class="text-[11px] text-indigo-600 font-medium mt-1 flex items-center gap-1">
                                            <span>📦 ODP:</span>
                                            <span class="font-bold">{{ c.ont.odp?.name || 'Belum terhubung ODP' }}</span>
                                            <span v-if="c.ont.port_number || c.ont.odp_port" class="text-gray-500 font-mono">(Port {{ c.ont.port_number || c.ont.odp_port }})</span>
                                        </div>
                                    </div>
                                    <div v-else class="text-xs text-amber-600 italic flex items-center gap-1">
                                        <span>⚠️ Belum terpasang ONT</span>
                                    </div>
                                </td>

                                <!-- Status Layanan -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-1 items-start">
                                        <span class="inline-flex items-center gap-1.5 text-xs font-black px-2.5 py-1 rounded-xl bg-amber-100 text-amber-800 border border-amber-300 shadow-xs">
                                            <span>🏠</span>
                                            <span>{{ canViewNominal ? 'FREE HOME (Rp 0)' : 'FREE HOME' }}</span>
                                        </span>
                                        <span class="text-[10px] text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded-md">
                                            Voucher Rumahan • Non-PPPoE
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

                                <!-- Tahap PSB -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span 
                                        class="text-xs uppercase px-2.5 py-1 rounded-xl font-extrabold inline-flex items-center gap-1 shadow-xs"
                                        :class="{
                                            'bg-emerald-100 text-emerald-800 border border-emerald-300': c.status === 'active',
                                            'bg-blue-100 text-blue-800 border border-blue-300': c.status === 'installing',
                                            'bg-amber-100 text-amber-800 border border-amber-300': c.status === 'survey',
                                            'bg-purple-100 text-purple-800 border border-purple-300': c.status === 'booking',
                                            'bg-gray-100 text-gray-700 border border-gray-300': !['active','installing','survey','booking'].includes(c.status)
                                        }"
                                    >
                                        <span v-if="c.status === 'active'">⚡ Aktif</span>
                                        <span v-else-if="c.status === 'installing'">🛠️ Pasang ONT</span>
                                        <span v-else-if="c.status === 'survey'">🔍 Survey</span>
                                        <span v-else-if="c.status === 'booking'">📝 Booking</span>
                                        <span v-else>{{ c.status }}</span>
                                    </span>
                                    <div v-if="c.sales" class="text-[10px] text-gray-400 mt-1">
                                        Sales: <span class="text-gray-600 font-medium">{{ c.sales.name }}</span>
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
                                            class="inline-flex items-center gap-1 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 px-3 py-1.5 rounded-xl border border-emerald-300 transition text-xs font-bold cursor-pointer shadow-xs"
                                            title="Ubah status menjadi Pelanggan Berbayar"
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
                                        <div class="w-14 h-14 rounded-3xl bg-amber-50 text-amber-600 flex items-center justify-center text-3xl mb-3 shadow-inner">
                                            🏠
                                        </div>
                                        <p class="font-bold text-gray-800 text-base">Tidak ada pelanggan Free Home</p>
                                        <p class="text-xs text-gray-400 mt-1">Belum ada pelanggan Free Home yang cocok dengan filter atau pencarian Anda.</p>
                                        <button 
                                            v-if="hasActiveFilters" 
                                            @click="resetFilters" 
                                            class="mt-3 text-xs text-amber-600 font-bold hover:underline cursor-pointer"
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
                        Menampilkan <span class="font-bold">{{ customers.from || 0 }}</span> - <span class="font-bold">{{ customers.to || 0 }}</span> dari <span class="font-bold">{{ customers.total || 0 }}</span> pelanggan Free Home
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Link 
                            v-for="(link, i) in customers.links" 
                            :key="i" 
                            :href="link.url || '#'" 
                            v-html="link.label"
                            class="px-3 py-1.5 text-xs rounded-lg border transition-all"
                            :class="[
                                link.active ? 'bg-amber-600 text-white font-bold border-amber-600 shadow-sm' : 'bg-white text-gray-600 hover:bg-gray-50 border-gray-200',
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
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-lg p-6 overflow-hidden animate-fade-in-up border border-gray-100">
                    <div class="flex items-center justify-between pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-emerald-100 text-emerald-800 flex items-center justify-center text-lg">
                                💳
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Ubah Menjadi Pelanggan Berbayar</h3>
                                <p class="text-xs text-gray-500">{{ selectedCustomer.name }} ({{ selectedCustomer.customer_code }})</p>
                            </div>
                        </div>
                        <button @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg cursor-pointer">✕</button>
                    </div>

                    <form @submit.prevent="submitSwitchStatus" class="space-y-4 pt-4">
                        <div class="bg-amber-50 border border-amber-200 p-3.5 rounded-2xl text-xs text-amber-900 leading-relaxed">
                            <p class="font-bold flex items-center gap-1.5">
                                <span>⚡</span> Transisi ke Langganan Berbayar
                            </p>
                            <p class="mt-1">
                                Pelanggan Free Home tidak memiliki paket langganan aktif. Silakan pilih <strong>Paket Internet</strong> dan tentukan <strong>Tarif Bulanan</strong> untuk memulai siklus penagihan invoice rutin.
                            </p>
                        </div>

                        <!-- Pilih Paket Internet -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">
                                Pilih Paket Internet <span class="text-rose-500">*</span>
                            </label>
                            <select 
                                v-model="switchForm.package_id" 
                                @change="onPackageChange"
                                required
                                class="w-full text-xs rounded-xl border-gray-300 p-2.5 focus:ring-emerald-500 focus:border-emerald-500 cursor-pointer"
                            >
                                <option value="" disabled>-- Pilih Paket Langganan --</option>
                                <option v-for="p in packages" :key="p.id" :value="p.id">
                                    {{ canViewNominal ? `${p.name} (${p.speed_mbps} Mbps) - Rp ${formatRupiah(p.price)}/bln` : `${p.name} (${p.speed_mbps} Mbps)` }}
                                </option>
                            </select>
                        </div>

                        <!-- Tarif Bulanan -->
                        <div v-if="canViewNominal">
                            <label class="block text-xs font-bold text-gray-700 mb-1">
                                Tarif Tagihan Bulanan (Rp) <span class="text-rose-500">*</span>
                            </label>
                            <input 
                                type="number" 
                                v-model.number="switchForm.base_amount" 
                                min="0" 
                                required
                                placeholder="Nominal tagihan bulanan..."
                                class="w-full text-xs rounded-xl border-gray-300 p-2.5 focus:ring-emerald-500 focus:border-emerald-500 font-mono font-bold text-gray-800"
                            />
                            <p class="text-[11px] text-gray-500 mt-1">Tarif ini akan dijadikan dasar pembuatan invoice bulanan pelanggan.</p>
                        </div>

                        <!-- Catatan Pengalihan -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Catatan / Alasan Pengalihan</label>
                            <textarea 
                                v-model="switchForm.notes" 
                                rows="2" 
                                placeholder="Contoh: Pelanggan mengajukan upgrade ke paket langganan rumah 20 Mbps..."
                                class="w-full text-xs rounded-xl border-gray-300 p-2.5 focus:ring-emerald-500 focus:border-emerald-500"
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
                                :disabled="switchForm.processing || !switchForm.package_id"
                                class="px-5 py-2 rounded-xl text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 shadow-sm transition cursor-pointer disabled:opacity-50"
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
    status: props.filters?.status || '',
    has_ont: props.filters?.has_ont || '',
    has_odp: props.filters?.has_odp || '',
});

const hasActiveFilters = computed(() => {
    return !!(filterForm.search || filterForm.area_id || filterForm.status || filterForm.has_ont || filterForm.has_odp);
});

// Watch props.filters to sync local state
watch(() => props.filters, (newFilters) => {
    filterForm.search = newFilters?.search || '';
    filterForm.area_id = newFilters?.area_id || '';
    filterForm.status = newFilters?.status || '';
    filterForm.has_ont = newFilters?.has_ont || '';
    filterForm.has_odp = newFilters?.has_odp || '';
}, { deep: true });

let searchTimeout = null;
const onSearchInput = () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 400);
};

const filterCard = (type) => {
    if (type === 'all') {
        filterForm.status = '';
        filterForm.has_ont = '';
        filterForm.has_odp = '';
    } else if (type === 'active') {
        filterForm.status = filterForm.status === 'active' ? '' : 'active';
        filterForm.has_ont = '';
        filterForm.has_odp = '';
    } else if (type === 'ont') {
        filterForm.has_ont = filterForm.has_ont === 'yes' ? '' : 'yes';
        filterForm.status = '';
        filterForm.has_odp = '';
    } else if (type === 'odp') {
        filterForm.has_odp = filterForm.has_odp === 'yes' ? '' : 'yes';
        filterForm.status = '';
        filterForm.has_ont = '';
    }
    applyFilters();
};

const applyFilters = () => {
    router.get(route('customers.free-home'), {
        search: filterForm.search || undefined,
        area_id: filterForm.area_id || undefined,
        status: filterForm.status || undefined,
        has_ont: filterForm.has_ont || undefined,
        has_odp: filterForm.has_odp || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const resetFilters = () => {
    filterForm.search = '';
    filterForm.area_id = '';
    filterForm.status = '';
    filterForm.has_ont = '';
    filterForm.has_odp = '';
    applyFilters();
};

const formatRupiah = (val) => {
    return new Intl.NumberFormat('id-ID').format(val || 0);
};

const isCustomerOnline = (c) => {
    const user = c.ont?.pppoe_user || c.ont?.hotspot_user;
    return !!(user && props.onlineUsernames?.includes(user));
};

// Modal switch status ke berbayar
const showModal = ref(false);
const selectedCustomer = ref(null);
const switchForm = useForm({
    service_status: 'berbayar',
    package_id: '',
    base_amount: 0,
    notes: '',
});

const onPackageChange = () => {
    const pkg = (props.packages || []).find(p => p.id === switchForm.package_id);
    if (pkg) {
        switchForm.base_amount = pkg.price || 0;
    }
};

const openSwitchModal = (customer) => {
    selectedCustomer.value = customer;
    switchForm.service_status = 'berbayar';
    switchForm.package_id = props.packages?.[0]?.id || '';
    switchForm.base_amount = props.packages?.[0]?.price || 0;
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
