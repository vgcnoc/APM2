<template>
    <AppLayout title="Laporan Penanganan PGK" subtitle="Pelaporan Hasil Pengerjaan Lapangan & Material Terpakai oleh Teknisi">
        <div class="space-y-3.5">

            <!-- ════════════ STATS SUMMARY CARDS (HORIZONTAL SPLIT-RAIL TELEMETRY) ════════════ -->
            <div v-if="can('pgk_card_stats')" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                <!-- Card 1: Total Laporan -->
                <div 
                    @click="filterByCard('all')"
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="(!filterStatus && !filterReplacement) ? 'border-slate-800 dark:border-slate-500 ring-1 ring-slate-300/60' : 'border-slate-200/85 dark:border-slate-800 hover:border-slate-400'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-slate-500 to-slate-800 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0 text-sm">📋</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Total Laporan</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-slate-900 dark:text-white tabular-nums leading-none">{{ counts.total || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">pengaduan</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-slate-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 2: Siap Ditangani -->
                <div 
                    @click="filterByCard('scheduled')"
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'scheduled' ? 'border-indigo-500 ring-1 ring-indigo-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-indigo-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-indigo-400 to-violet-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0 text-sm relative">
                        ⏳
                        <span class="absolute top-1 right-1 w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Siap Ditangani</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-indigo-600 dark:text-indigo-400 tabular-nums leading-none">{{ counts.scheduled || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">tunggu teknisi</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 3: Sedang Dikerjakan -->
                <div 
                    @click="filterByCard('in_progress')"
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'in_progress' ? 'border-sky-500 ring-1 ring-sky-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-sky-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-sky-400 to-blue-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-sky-50 dark:bg-sky-950/70 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0 text-sm">⚙️</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Sedang Proses</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-sky-600 dark:text-sky-400 tabular-nums leading-none">{{ counts.in_progress || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">ditangani</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 4: Selesai Dikerjakan -->
                <div 
                    @click="filterByCard('completed')"
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0"
                    :class="filterStatus === 'completed' ? 'border-emerald-500 ring-1 ring-emerald-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-emerald-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-emerald-400 to-teal-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/70 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0 text-sm">✅</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Selesai</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-emerald-600 dark:text-emerald-400 tabular-nums leading-none">{{ counts.completed || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">laporan OK</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 5: Ada Pergantian Material / ONT -->
                <div 
                    @click="filterByCard('replacement')"
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 col-span-2 sm:col-span-1"
                    :class="filterReplacement === 'yes' ? 'border-amber-500 ring-1 ring-amber-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-amber-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-amber-50 dark:bg-amber-950/70 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 text-sm">🔄</div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Ganti Material/ONT</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-amber-600 dark:text-amber-400 tabular-nums leading-none">{{ counts.with_replacement || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">ganti unit</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>
            </div>

            <!-- ════════════ SMART FILTER BAR ════════════ -->
            <div v-if="can('pgk_filter')" class="bg-white dark:bg-slate-900 px-3.5 py-2.5 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-800 space-y-2">
                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2">
                    <!-- Search input -->
                    <div class="relative lg:col-span-2">
                        <input 
                            type="text" 
                            v-model="search" 
                            placeholder="Cari No. PGK, pelanggan, ODP, tindakan..." 
                            class="w-full pl-8 pr-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 focus:bg-white focus:border-slate-400 text-xs transition-all"
                            @keyup.enter="applyFilters()"
                        >
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <button v-if="search" @click="search = ''; applyFilters({ search: '' })" class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-600 text-xs font-bold cursor-pointer">✕</button>
                    </div>

                    <!-- Filter Status -->
                    <div>
                        <select v-model="filterStatus" @change="applyFilters()" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs bg-slate-50/70 dark:bg-slate-800 font-semibold cursor-pointer">
                            <option value="">Semua Status</option>
                            <option value="scheduled">⏳ Siap Ditangani</option>
                            <option value="in_progress">⚙️ Sedang Dikerjakan</option>
                            <option value="completed">✅ Selesai Dikerjakan</option>
                        </select>
                    </div>

                    <!-- Filter Prioritas -->
                    <div>
                        <select v-model="filterPriority" @change="applyFilters()" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs bg-slate-50/70 dark:bg-slate-800 font-semibold cursor-pointer">
                            <option value="">Semua Prioritas</option>
                            <option value="low">Low</option>
                            <option value="medium">Medium</option>
                            <option value="high">High</option>
                            <option value="critical">Critical</option>
                        </select>
                    </div>

                    <!-- Filter Area -->
                    <div>
                        <select v-model="filterArea" @change="applyFilters()" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs bg-slate-50/70 dark:bg-slate-800 font-semibold cursor-pointer">
                            <option value="">Semua Area</option>
                            <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>
                    </div>

                    <!-- Filter Periode -->
                    <div>
                        <select v-model="filterPeriod" @change="applyFilters()" class="w-full px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs bg-slate-50/70 dark:bg-slate-800 font-semibold cursor-pointer">
                            <option value="">Semua Waktu</option>
                            <option value="today">Hari Ini</option>
                            <option value="this_week">Minggu Ini</option>
                            <option value="this_month">Bulan Ini</option>
                            <option value="custom">Pilih Tanggal...</option>
                        </select>
                    </div>
                </div>

                <!-- Secondary Filter Row: Custom Dates + Pergantian + Action Buttons -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <!-- Custom Date Range -->
                        <div v-if="filterPeriod === 'custom'" class="flex items-center gap-1.5 bg-slate-50 dark:bg-slate-800 p-1 rounded-xl border border-slate-200 dark:border-slate-700">
                            <input type="date" v-model="filterStartDate" class="text-[11px] px-2 py-0.5 border border-slate-300 rounded-lg" />
                            <span class="text-[11px] text-slate-500">s/d</span>
                            <input type="date" v-model="filterEndDate" class="text-[11px] px-2 py-0.5 border border-slate-300 rounded-lg" />
                            <button @click="applyFilters()" class="px-2.5 py-0.5 bg-slate-900 hover:bg-slate-800 text-white rounded-lg text-[11px] font-bold cursor-pointer">Cari</button>
                        </div>

                        <!-- Filter Pergantian Material -->
                        <select v-model="filterReplacement" @change="applyFilters()" class="px-2.5 py-1 rounded-xl border border-slate-200 dark:border-slate-700 text-[11px] bg-slate-50/70 dark:bg-slate-800 font-semibold cursor-pointer">
                            <option value="">Semua Pergantian Material</option>
                            <option value="yes">🔄 Ada Pergantian (ONT/Material)</option>
                            <option value="no">➖ Tanpa Pergantian</option>
                        </select>

                        <!-- Tombol Terapkan Search -->
                        <button @click="applyFilters()" class="px-3 py-1 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-[11px] font-bold transition-all shadow-2xs cursor-pointer flex items-center gap-1">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                            <span>Filter</span>
                        </button>

                        <!-- Reset Filter -->
                        <button @click="resetFilters" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-[11px] font-bold transition-all cursor-pointer flex items-center gap-1">
                            <span>↺ Reset</span>
                        </button>
                    </div>

                    <!-- Right side: Bulk Delete All Filtered Button -->
                    <div v-if="can('pgk_btn_delete_all')" class="flex items-center gap-2">
                        <button 
                            @click="bulkDeleteAllFiltered"
                            class="px-2.5 py-1 bg-red-50 hover:bg-red-100 text-red-700 border border-red-200 rounded-xl text-[11px] font-bold transition-all cursor-pointer flex items-center gap-1"
                            title="Hapus SEMUA data sesuai filter yang sedang aktif"
                        >
                            <svg class="w-3.5 h-3.5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span>Hapus Semua Sesuai Filter</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Flash Alert -->
            <div v-if="$page.props.flash?.success" class="px-3.5 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="text-xs font-semibold">{{ $page.props.flash.success }}</span>
            </div>
            <div v-if="$page.props.flash?.error" class="px-3.5 py-2.5 rounded-xl bg-red-50 border border-red-200 text-red-700 flex items-center gap-2.5">
                <svg class="w-4 h-4 shrink-0 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span class="text-xs font-semibold">{{ $page.props.flash.error }}</span>
            </div>

            <!-- Table Card -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-800 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 dark:bg-slate-800/60 border-b border-slate-200/80 dark:border-slate-800 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="px-3 py-2.5 w-10 text-center">
                                    <input 
                                        type="checkbox" 
                                        :checked="isAllSelected" 
                                        @change="toggleSelectAll" 
                                        class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer" 
                                        title="Pilih Semua di Halaman Ini"
                                    />
                                </th>
                                <th class="px-4 py-2.5">No. Tiket & Pelanggan</th>
                                <th class="px-4 py-2.5">Instruksi & Material Disiapkan</th>
                                <th class="px-4 py-2.5">Status & Waktu Pengerjaan</th>
                                <th class="px-4 py-2.5">Hasil Tindakan & Redaman</th>
                                <th class="px-4 py-2.5 text-center">Aksi Teknisi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <tr v-for="ticket in tickets.data" :key="ticket.id" class="hover:bg-emerald-50/20 transition-colors group">
                                <!-- Checkbox Row -->
                                <td class="p-4 text-center">
                                    <input 
                                        type="checkbox" 
                                        :checked="selectedIds.includes(ticket.id)" 
                                        @change="toggleSelectRow(ticket.id)" 
                                        class="rounded border-gray-300 text-emerald-600 focus:ring-emerald-500 cursor-pointer" 
                                    />
                                </td>

                                <!-- 1. No Tiket & Pelanggan -->
                                <td class="p-4">
                                    <div class="flex items-center gap-2">
                                        <span class="font-mono font-bold text-emerald-600 text-xs">{{ ticket.ticket_number }}</span>
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase border" :class="ticket.priority === 'critical' ? 'bg-red-50 text-red-700 border-red-200' : 'bg-gray-50 text-gray-700 border-gray-200'">
                                            {{ ticket.priority }}
                                        </span>
                                    </div>
                                    <div class="font-bold text-gray-900 mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span>{{ ticket.customer?.name || '-' }}</span>
                                        <span v-if="ticket.customer?.is_reseller && !ticket.customer?.package_id" class="inline-flex items-center gap-0.5 px-1.5 py-0.2 bg-amber-50 text-amber-800 border border-amber-200 rounded text-[10px] font-bold">
                                            <span>🎟️</span> Reseller Voucher
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 flex flex-wrap items-center gap-1.5 mt-0.5">
                                        <span class="px-1.5 py-0.2 rounded bg-gray-100 border text-gray-700 font-mono text-[10px]">{{ ticket.customer?.customer_code }}</span>
                                        <span>· {{ ticket.customer?.phone || '-' }}</span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 mt-1 truncate max-w-xs" :title="ticket.customer?.address">
                                        📍 {{ ticket.customer?.address || '-' }}
                                    </div>
                                    <div class="text-[10px] text-emerald-700 font-semibold mt-0.5">
                                        ODP: {{ ticket.customer?.ont?.odp?.name || '-' }} · Area: {{ ticket.area?.name || ticket.customer?.area_model?.name || '-' }}
                                    </div>
                                    <!-- Badge Multi-Tikor -->
                                    <div v-if="ticket.incident_coordinates && ticket.incident_coordinates.length > 0" class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200 flex items-center gap-1">
                                            <span>📍</span> {{ ticket.incident_coordinates.length }} Tikor Insiden
                                        </span>
                                        <a 
                                            v-if="ticket.incident_coordinates[0]?.latitude && ticket.incident_coordinates[0]?.longitude"
                                            :href="`https://www.google.com/maps?q=${ticket.incident_coordinates[0].latitude},${ticket.incident_coordinates[0].longitude}`"
                                            target="_blank"
                                            class="text-[10px] text-purple-600 hover:text-purple-800 font-semibold underline flex items-center gap-0.5"
                                            title="Buka titik koordinat pertama di Google Maps"
                                        >
                                            <span>🗺️ Peta</span>
                                        </a>
                                    </div>
                                    <!-- Badge Status Pergantian ONT -->
                                    <div v-if="ticket.ont_replacement_status && ticket.ont_replacement_status !== 'none'" class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                                        <span v-if="ticket.ont_replacement_status === 'requested'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300 animate-pulse">
                                            🔄 Req Ganti ONT
                                        </span>
                                        <span v-else-if="ticket.ont_replacement_status === 'prepared'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-300">
                                            📦 ONT Disiapkan: {{ ticket.prepared_ont?.serial_number || 'Unit Baru' }}
                                        </span>
                                        <span v-else-if="ticket.ont_replacement_status === 'installed'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-300">
                                            ✅ ONT Diganti: {{ ticket.prepared_ont?.serial_number || '-' }}
                                        </span>
                                        <span v-else-if="ticket.ont_replacement_status === 'rejected'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-300">
                                            ❌ Req Ganti ONT Ditolak
                                        </span>
                                        <span v-else-if="ticket.ont_replacement_status === 'cancelled'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-gray-100 text-gray-600 border border-gray-200">
                                            ↩️ Ganti Batal (Retur Gudang)
                                        </span>
                                    </div>
                                </td>

                                <!-- 2. Instruksi & Material Disiapkan -->
                                <td class="p-4">
                                    <div class="text-xs font-semibold text-gray-800">
                                        Keluhan: "{{ ticket.reported_issue }}"
                                    </div>
                                    <div v-if="ticket.lead_notes" class="mt-1.5 p-2 rounded-xl bg-amber-50/80 border border-amber-100 text-xs text-amber-900">
                                        <span class="font-bold text-amber-800">Instruksi Ka. Teknisi:</span> {{ ticket.lead_notes }}
                                    </div>
                                    <!-- Material disiapkan -->
                                    <div v-if="ticket.materials && ticket.materials.length > 0" class="mt-2 text-xs space-y-1">
                                        <div class="text-[10px] text-gray-400 font-bold uppercase">Material Dibawa:</div>
                                        <div v-for="m in ticket.materials" :key="m.id" class="text-[11px] bg-gray-50 px-2 py-0.5 rounded border border-gray-100 flex justify-between">
                                            <span class="text-gray-700 font-medium">{{ m.material?.name }}</span>
                                            <span class="text-gray-900 font-bold">{{ parseFloat(m.quantity_prepared) }} {{ m.unit || m.material?.unit }}</span>
                                        </div>
                                    </div>
                                </td>

                                <!-- 3. Status & Waktu Pengerjaan -->
                                <td class="p-4">
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wider" :class="ticket.status === 'completed' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-indigo-50 text-indigo-700 border border-indigo-200'">
                                        <span class="w-1.5 h-1.5 rounded-full" :class="ticket.status === 'completed' ? 'bg-emerald-500' : 'bg-indigo-500 animate-pulse'"></span>
                                        {{ ticket.status === 'completed' ? 'Selesai Dikerjakan' : 'Siap Ditangani' }}
                                    </span>

                                    <div class="mt-2 text-xs text-gray-600">
                                        <div class="text-[10px] text-gray-400 font-bold uppercase">Jadwal:</div>
                                        <div class="font-semibold text-gray-800">{{ formatDate(ticket.scheduled_date) }} ({{ ticket.scheduled_time || 'Fleksibel' }})</div>
                                    </div>

                                    <div v-if="ticket.start_time || ticket.end_time" class="mt-1 text-xs text-gray-500">
                                        Jam Kerja: {{ ticket.start_time || '-' }} s/d {{ ticket.end_time || '-' }}
                                    </div>
                                </td>

                                <!-- 4. Hasil Tindakan & Redaman -->
                                <td class="p-4">
                                    <div v-if="ticket.status === 'completed'">
                                        <div class="text-xs font-bold text-gray-900">
                                            {{ ticket.action_taken || '-' }}
                                        </div>
                                        <div class="mt-1 text-xs text-gray-600 flex items-center flex-wrap gap-2">
                                            <span class="font-semibold text-gray-500">Redaman:</span>
                                            <span v-if="ticket.customer?.ont?.initial_rx_power" class="text-[10px] font-mono font-semibold px-1.5 py-0.5 bg-blue-50 text-blue-700 border border-blue-200 rounded" title="Redaman acuan awal saat instalasi PSB">
                                                Awal: {{ ticket.customer.ont.initial_rx_power }} dBm
                                            </span>
                                            <span class="font-mono text-gray-500">{{ ticket.optical_power_before || '-' }} dBm</span>
                                            <span>&rarr;</span>
                                            <span class="font-mono font-bold text-emerald-600">{{ ticket.optical_power_after || '-' }} dBm</span>
                                            <span v-if="ticket.optical_power_after && getRxSignalBadge(ticket.optical_power_after)" :class="getRxSignalBadge(ticket.optical_power_after).class" class="text-[9px] font-bold px-1.5 py-0.2 rounded border">
                                                {{ getRxSignalBadge(ticket.optical_power_after).text }}
                                            </span>
                                        </div>
                                        <div v-if="ticket.resolution_notes" class="mt-1 text-[11px] text-gray-500 italic">
                                            "{{ ticket.resolution_notes }}"
                                        </div>
                                        <div v-if="ticket.materials && ticket.materials.some(m => parseFloat(m.quantity_returned) > 0)" class="mt-1.5 p-1.5 rounded-lg bg-blue-50 border border-blue-200 text-[11px] text-blue-900 flex items-center gap-1">
                                            <span class="font-bold">↩️ Sisa Dikembalikan:</span>
                                            <span>{{ ticket.materials.filter(m => parseFloat(m.quantity_returned) > 0).map(m => '+' + parseFloat(m.quantity_returned) + ' ' + (m.unit || m.material?.unit) + ' ' + m.material?.name).join(', ') }}</span>
                                        </div>
                                        <!-- Badge Material Bekas Bongkaran -->
                                        <div v-if="ticket.dismantled_materials && ticket.dismantled_materials.length > 0" class="mt-1.5 p-1.5 rounded-lg bg-amber-50 border border-amber-200 text-[11px] text-amber-900 flex items-center gap-1">
                                            <span class="font-bold">📦 Serah Terima Bekas:</span>
                                            <span>{{ ticket.dismantled_materials.map(d => d.item_name + ' (' + parseFloat(d.quantity) + ' ' + d.unit + ' - ' + (d.handover_status === 'pending_handover' ? '⏳ Antre Gudang' : '✅ Diterima') + ')').join(', ') }}</span>
                                        </div>
                                    </div>
                                    <div v-else class="text-xs text-gray-400 italic">
                                        Menunggu teknisi melaporkan hasil perbaikan lapangan...
                                    </div>
                                </td>

                                <!-- 5. Aksi Teknisi -->
                                <td class="p-4 text-center">
                                    <div class="flex items-center justify-center gap-1.5">
                                        <!-- Jika BELUM selesai: Tombol Lihat Detail + Tombol Input Laporan -->
                                        <template v-if="ticket.status !== 'completed'">
                                            <button 
                                                v-if="can(['pgk_btn_view', 'pgk_btn_report'])"
                                                @click="openDetailModal(ticket)" 
                                                class="p-2 text-gray-500 hover:text-indigo-600 hover:bg-indigo-50 rounded-xl transition-colors cursor-pointer"
                                                title="Lihat Detail Laporan Lengkap"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            </button>

                                            <button 
                                                v-if="can('pgk_btn_report')"
                                                @click="openReportModal(ticket)" 
                                                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl shadow-md shadow-emerald-500/20 transition-all flex items-center gap-1.5 cursor-pointer shrink-0"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                                <span>Input Laporan</span>
                                            </button>
                                        </template>

                                        <!-- Jika SUDAH selesai: Tombol Lihat Laporan (Read-Only) + Revisi khusus Admin/Ka. Teknisi -->
                                        <template v-else>
                                            <button 
                                                @click="openDetailModal(ticket)" 
                                                class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-xs rounded-xl transition-all flex items-center gap-1.5 cursor-pointer shrink-0"
                                                title="Lihat Detail Hasil Laporan Penanganan"
                                            >
                                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span>Lihat Laporan</span>
                                            </button>

                                            <button 
                                                v-if="can('pgk_manage')"
                                                @click="openReportModal(ticket)" 
                                                class="p-2 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-xl transition-colors cursor-pointer"
                                                title="Revisi / Koreksi Laporan (Admin / Ka. Teknisi)"
                                            >
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            </button>
                                        </template>

                                        <!-- Cetak SPK Button -->
                                        <a :href="`/pgk/${ticket.id}/print`" target="_blank" title="Cetak Berita Acara & SPK" class="p-2 text-gray-500 hover:text-blue-600 hover:bg-blue-50 rounded-xl transition-colors">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </a>

                                        <!-- Delete Button -->
                                        <button 
                                            v-if="can('pgk_btn_delete')"
                                            @click="deleteTicket(ticket)" 
                                            class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-xl transition-colors cursor-pointer"
                                            title="Hapus Tiket PGK"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="tickets.data.length === 0">
                                <td colspan="6" class="p-8 text-center text-gray-400">
                                    <svg class="w-12 h-12 mx-auto mb-3 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    Tidak ada tiket penanganan komplain yang sesuai dengan filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="tickets.links && tickets.links.length > 3" class="p-4 border-t border-gray-100 flex items-center justify-between">
                    <div class="text-xs text-gray-500">
                        Menampilkan {{ tickets.from || 0 }} - {{ tickets.to || 0 }} dari {{ tickets.total || 0 }} komplain
                    </div>
                    <div class="flex gap-1">
                        <template v-for="(link, idx) in tickets.links" :key="idx">
                            <Link 
                                v-if="link.url" 
                                :href="link.url" 
                                v-html="link.label"
                                class="px-3 py-1 text-xs rounded-lg transition-colors border"
                                :class="link.active ? 'bg-emerald-600 text-white border-emerald-600 font-bold' : 'bg-white text-gray-700 hover:bg-gray-50 border-gray-200'"
                            />
                            <span v-else v-html="link.label" class="px-3 py-1 text-xs rounded-lg text-gray-300 border border-transparent"></span>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ════════════ MODAL INPUT LAPORAN PENANGANAN PGK ════════════ -->
        <div v-if="showReportModal" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center overflow-y-auto transition-all" :class="isReportModalMaximized ? 'p-0' : 'p-3 sm:p-4'">
            <div 
                class="bg-white shadow-2xl border border-gray-100 flex flex-col overflow-hidden transition-all duration-200"
                :class="isReportModalMaximized ? 'w-full h-full max-w-none max-h-none rounded-none' : 'rounded-3xl max-w-3xl w-full max-h-[92vh] my-auto animate-fade-in-up'"
            >
                <!-- Modal Header -->
                <div class="px-5 py-3.5 bg-gradient-to-r from-emerald-600 via-teal-600 to-emerald-700 text-white flex justify-between items-center shrink-0">
                    <div>
                        <div class="flex items-center gap-2">
                            <h3 class="font-black text-base sm:text-lg">Laporan Penanganan Lapangan PGK</h3>
                            <span class="px-2 py-0.5 rounded-md bg-white/20 text-white font-mono text-xs font-bold">#{{ selectedTicket?.ticket_number }}</span>
                        </div>
                        <p class="text-[11px] text-emerald-100 mt-0.5">Alur simpel 3 langkah: Tindakan & Tikor → Material & Bekal → Foto & Selesai</p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span v-if="hasSavedDraft" class="hidden sm:inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 border border-amber-300/30 text-[10px] font-medium">
                            <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-pulse"></span>
                            Draft Tersimpan
                        </span>
                        <!-- Tombol Perbesar / Perkecil Form -->
                        <button 
                            type="button" 
                            @click="isReportModalMaximized = !isReportModalMaximized" 
                            class="text-white/80 hover:text-white p-1.5 rounded-lg hover:bg-white/10 transition-colors cursor-pointer flex items-center justify-center"
                            :title="isReportModalMaximized ? 'Perkecil Ukuran Form (Kembali Normal)' : 'Perbesar Form (Layar Penuh)'"
                        >
                            <!-- Icon Perkecil (Restore) -->
                            <svg v-if="isReportModalMaximized" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 14h6m0 0v6m0-6L3 21m17-7h-6m0 0v6m0-6l7 7m-7-17v6m0 0h6m-6 0L21 3M10 3v6m0 0H4m0 0L3 3" />
                            </svg>
                            <!-- Icon Perbesar (Maximize) -->
                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                        </button>
                        <!-- Tombol Tutup -->
                        <button @click="closeReportModal" class="text-white/80 hover:text-white text-2xl font-bold leading-none p-1 rounded-lg hover:bg-white/10 transition-colors cursor-pointer">&times;</button>
                    </div>
                </div>

                <!-- Alert Draft Restored (Compact) -->
                <div v-if="hasSavedDraft" class="px-5 py-2 bg-amber-50 border-b border-amber-200 text-amber-900 flex items-center justify-between text-xs shrink-0">
                    <span class="flex items-center gap-1.5 font-medium">
                        <span>💾</span> <b>Draft Aktif:</b> Data dan timer otomatis dimuat dari sesi sebelumnya.
                    </span>
                    <button type="button" @click="clearDraft" class="text-rose-600 hover:text-rose-800 font-bold hover:underline text-[11px] cursor-pointer">
                        ✕ Buang Draft
                    </button>
                </div>

                <!-- Ringkasan Pelanggan (Compact Header Bar) -->
                <div class="px-5 py-2.5 bg-emerald-50/60 border-b border-emerald-100/80 text-xs shrink-0">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 truncate">
                            <span class="font-black text-gray-900 text-sm truncate">{{ selectedTicket?.customer?.name }}</span>
                            <span class="px-1.5 py-0.5 rounded bg-white text-gray-700 border text-[10px] font-mono shrink-0">{{ selectedTicket?.customer?.customer_code }}</span>
                            <span v-if="selectedTicket?.customer?.is_reseller && !selectedTicket?.customer?.package_id" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold shrink-0">🎟️ Reseller Voucher</span>
                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold shrink-0">Area: {{ selectedTicket?.area?.name || selectedTicket?.customer?.area_model?.name || '-' }}</span>
                        </div>
                        <button type="button" @click="showCustomerDetail = !showCustomerDetail" class="text-[11px] text-emerald-700 hover:text-emerald-900 font-bold flex items-center gap-0.5 shrink-0 cursor-pointer">
                            <span>{{ showCustomerDetail ? 'Tutup Detail ▴' : 'Detail Pelanggan ▾' }}</span>
                        </button>
                    </div>
                    <!-- Detail Pelanggan Expandable -->
                    <div v-if="showCustomerDetail" class="mt-2 pt-2 border-t border-emerald-200/60 text-gray-700 space-y-1 animate-fade-in-up">
                        <div><strong>Keluhan Pelanggan:</strong> <span class="text-red-700 font-medium">"{{ selectedTicket?.reported_issue }}"</span></div>
                        <div v-if="selectedTicket?.customer?.ont?.odp?.name"><strong>ODP:</strong> {{ selectedTicket.customer.ont.odp.name }} · <strong>Alamat:</strong> {{ selectedTicket.customer?.address || '-' }}</div>
                        <div v-if="selectedTicket?.lead_notes" class="text-amber-900 font-medium"><strong>Instruksi Ka. Teknisi:</strong> "{{ selectedTicket?.lead_notes }}"</div>
                    </div>
                    <!-- Quick Badges Row -->
                    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                        <span class="px-2 py-0.5 rounded-md bg-white text-purple-900 border border-purple-200 text-[10px] font-bold shadow-2xs">
                            📍 {{ incidentCoordinates.length }} Tikor
                        </span>
                        <span class="px-2 py-0.5 rounded-md bg-white text-teal-900 border border-teal-200 text-[10px] font-bold shadow-2xs">
                            📦 {{ activeCustomerMaterials.length }} Terpasang
                        </span>
                        <span v-if="materialReplacements.length > 0" class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-bold animate-pulse shadow-2xs">
                            🔄 {{ materialReplacements.length }} Diganti
                        </span>
                        <span v-if="countReturnedMaterials > 0" class="px-2 py-0.5 rounded-md bg-blue-100 text-blue-900 border border-blue-300 text-[10px] font-bold shadow-2xs">
                            ↩️ {{ countReturnedMaterials }} Retur
                        </span>
                    </div>
                </div>

                <!-- ════════ 3-STEP TAB NAVIGATION BAR ════════ -->
                <div class="px-5 py-2 bg-gray-50 border-b border-gray-200 flex items-center justify-between gap-1.5 shrink-0">
                    <div class="grid grid-cols-3 gap-1.5 w-full">
                        <button 
                            type="button" 
                            @click="activeReportTab = 'tindakan'"
                            :class="activeReportTab === 'tindakan' ? 'bg-emerald-600 text-white shadow-sm font-bold' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200 font-medium'"
                            class="py-2 px-2 rounded-xl text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer text-center truncate"
                        >
                            <span>🛠️</span>
                            <span class="truncate">1. Tindakan & Tikor</span>
                        </button>

                        <button 
                            type="button" 
                            @click="activeReportTab = 'material'"
                            :class="activeReportTab === 'material' ? 'bg-emerald-600 text-white shadow-sm font-bold' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200 font-medium'"
                            class="py-2 px-2 rounded-xl text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer text-center truncate relative"
                        >
                            <span>📦</span>
                            <span class="truncate">2. Material & Bekal</span>
                            <span v-if="materialReplacements.length > 0" class="w-2 h-2 rounded-full bg-amber-400 absolute top-1 right-1"></span>
                        </button>

                        <button 
                            type="button" 
                            @click="activeReportTab = 'selesai'"
                            :class="activeReportTab === 'selesai' ? 'bg-emerald-600 text-white shadow-sm font-bold' : 'bg-white text-gray-600 hover:bg-gray-100 border border-gray-200 font-medium'"
                            class="py-2 px-2 rounded-xl text-xs transition-all flex items-center justify-center gap-1.5 cursor-pointer text-center truncate"
                        >
                            <span>📸</span>
                            <span class="truncate">3. Foto & Selesai</span>
                        </button>
                    </div>
                </div>

                <!-- ════════ FORM WRAPPER WITH BODY AND FOOTER ════════ -->
                <form @submit.prevent="submitReport" class="flex flex-col flex-1 overflow-hidden min-h-0">
                    <div class="p-5 space-y-4 overflow-y-auto flex-1">
                        <!-- ═════════════════════════════════════════════════════ -->
                        <!-- TAB 1: TINDAKAN, REDAMAN, & MULTI-TIKOR               -->
                        <!-- ═════════════════════════════════════════════════════ -->
                        <div v-show="activeReportTab === 'tindakan'" class="space-y-4">
                            <!-- 1. Jam Mulai & Live Stopwatch (Compact Card) -->
                            <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-2xs">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-800 uppercase tracking-wider mb-1">
                                        ⏱️ Jam Mulai Pengerjaan Lapangan <span class="text-red-500">*</span>
                                    </label>
                                    <div class="flex items-center gap-2">
                                        <input 
                                            type="time" 
                                            v-model="reportForm.start_time" 
                                            :readonly="isWorking"
                                            class="rounded-xl border-gray-300 py-1.5 px-3 text-xs font-bold text-gray-800 bg-white focus:border-emerald-500" 
                                            required
                                        />
                                        <button 
                                            type="button" 
                                            @click="startWork" 
                                            :class="isWorking ? 'bg-emerald-700 hover:bg-emerald-800' : 'bg-emerald-600 hover:bg-emerald-700'"
                                            class="px-3 py-1.5 text-white font-bold text-xs rounded-xl shadow-sm transition-all flex items-center gap-1.5 shrink-0 cursor-pointer"
                                        >
                                            <span>{{ reportForm.start_time ? 'Reset' : '▶ Mulai Pengerjaan' }}</span>
                                        </button>
                                    </div>
                                </div>
                                <!-- Live Running Stopwatch -->
                                <div v-if="isWorking" class="flex items-center gap-2 px-3 py-1.5 rounded-xl bg-emerald-100 border border-emerald-300 text-emerald-800 self-start sm:self-auto">
                                    <span class="w-2 h-2 rounded-full bg-emerald-600 animate-ping"></span>
                                    <span class="text-[10px] font-bold uppercase">Berjalan:</span>
                                    <span class="font-mono text-xs font-black text-emerald-950">{{ formatSecondsToClock(elapsedSeconds) }}</span>
                                </div>
                            </div>

                            <!-- 2. Tindakan Perbaikan Lapangan -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase mb-1">
                                    Tindakan Perbaikan Lapangan <span class="text-red-500">*</span>
                                </label>
                                <textarea 
                                    v-model="reportForm.action_taken" 
                                    rows="3" 
                                    placeholder="Contoh: Pemotongan kabel dropcore tertekuk di tiang ODP, splicing ulang core 1 ODP-BTR-04, dan penggantian adapter SC-UPC."
                                    class="w-full rounded-xl border-gray-200 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 text-xs" 
                                    required
                                ></textarea>
                                <!-- Template Cepat Tindakan (Termasuk Splice Ulang) -->
                                <div class="mt-1.5 flex flex-wrap items-center gap-1">
                                    <span class="text-[10px] text-gray-500 font-bold mr-1">⚡ Contoh Cepat:</span>
                                    <button 
                                        type="button" 
                                        v-for="chip in quickActionTemplates" 
                                        :key="chip"
                                        @click="appendActionTemplate(chip)"
                                        class="px-2 py-0.5 rounded-lg text-[10px] bg-white hover:bg-emerald-50 hover:text-emerald-800 text-gray-700 border border-gray-200 hover:border-emerald-300 font-semibold shadow-2xs transition-all cursor-pointer"
                                    >
                                        {{ chip }}
                                    </button>
                                </div>
                            </div>

                            <!-- 3. Redaman Optik (dBm) -->
                            <div class="p-3.5 rounded-2xl bg-slate-50/90 border border-slate-200/90 space-y-3">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="text-xs font-bold text-gray-800 uppercase tracking-wider flex items-center gap-1.5">
                                        <span>⚡</span> Pengukuran Redaman Optik (OPM)
                                    </label>
                                    <div v-if="selectedTicket?.customer?.ont?.rx_power || selectedTicket?.customer?.ont?.initial_rx_power" class="flex items-center gap-1.5">
                                        <span class="text-[11px] font-semibold text-gray-500">Standar Acuan Pelanggan:</span>
                                        <span class="px-2 py-0.5 rounded-md font-mono text-xs font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            {{ selectedTicket.customer.ont.initial_rx_power || selectedTicket.customer.ont.rx_power }} dBm
                                        </span>
                                    </div>
                                </div>

                                <!-- Box Keterangan Redaman Awal Instalasi -->
                                <div class="p-2.5 rounded-xl bg-blue-50/70 border border-blue-200/80 flex items-center justify-between flex-wrap gap-2 text-xs text-blue-950">
                                    <div class="flex items-start sm:items-center gap-2">
                                        <span class="text-base shrink-0 mt-0.5 sm:mt-0">📌</span>
                                        <div>
                                            <div class="font-bold">
                                                Redaman Awal Saat Instalasi PSB:
                                                <span class="font-mono font-bold text-blue-800 ml-1">
                                                    {{ (selectedTicket?.customer?.ont?.initial_rx_power || selectedTicket?.customer?.ont?.rx_power) ? `${(selectedTicket?.customer?.ont?.initial_rx_power || selectedTicket?.customer?.ont?.rx_power)} dBm` : 'Belum tercatat' }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] text-blue-700">
                                                Batas Ideal: -13 s/d -23 dBm | Batas Kritis Maksimal: -27 dBm
                                            </div>
                                        </div>
                                    </div>
                                    <button 
                                        v-if="!reportForm.optical_power_before && (selectedTicket?.customer?.ont?.initial_rx_power || selectedTicket?.customer?.ont?.rx_power)"
                                        type="button"
                                        @click="reportForm.optical_power_before = (selectedTicket.customer.ont.initial_rx_power || selectedTicket.customer.ont.rx_power) + ' dBm'"
                                        class="px-2.5 py-1 bg-white hover:bg-blue-100 text-blue-700 border border-blue-300 rounded-lg text-[11px] font-semibold transition-all shadow-2xs cursor-pointer flex items-center gap-1 shrink-0"
                                        title="Salin acuan redaman awal instalasi ke input redaman sebelum"
                                    >
                                        <span>📋 Salin sbg Acuan</span>
                                    </button>
                                </div>

                                <!-- Input Sinyal Sebelum & Sesudah -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-[11px] font-bold text-gray-700 uppercase">Redaman Sebelum (Saat Gangguan)</label>
                                            <span class="text-[10px] text-gray-400">Contoh: -31.50 dBm / LOS</span>
                                        </div>
                                        <input 
                                            type="text" 
                                            v-model="reportForm.optical_power_before" 
                                            placeholder="Contoh: -31.50 dBm / LOS (Kabel Putus)"
                                            class="w-full rounded-xl border-gray-200 focus:border-emerald-500 py-1.5 text-xs font-mono" 
                                        />
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-[11px] font-bold text-gray-700 uppercase flex items-center gap-1">
                                                <span>Redaman Baru Sesudah (Hasil Perbaikan)</span>
                                                <span class="text-emerald-600 font-bold">*</span>
                                            </label>
                                            <span v-if="getRxSignalBadge(reportForm.optical_power_after)" :class="getRxSignalBadge(reportForm.optical_power_after).class" class="text-[10px] font-bold px-1.5 py-0.5 rounded border">
                                                {{ getRxSignalBadge(reportForm.optical_power_after).text }}
                                            </span>
                                        </div>
                                        <input 
                                            type="text" 
                                            v-model="reportForm.optical_power_after" 
                                            placeholder="Contoh: -18.40 dBm"
                                            class="w-full rounded-xl border-gray-200 focus:border-emerald-500 py-1.5 text-xs font-mono font-bold text-emerald-700" 
                                        />
                                        <p class="text-[10px] text-emerald-700 font-medium mt-1 flex items-center gap-1">
                                            <span>🔄</span>
                                            <span>Otomatis memperbarui data redaman pada instalasi pelanggan & perangkat ONT di sistem.</span>
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- 4A. Perubahan Nama & Password WiFi Pelanggan (SSID / Sandi WiFi) -->
                            <div class="p-3.5 rounded-2xl bg-emerald-50/70 border border-emerald-200/90 space-y-3">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="flex items-center gap-2 cursor-pointer select-none">
                                        <input type="checkbox" v-model="reportForm.update_wifi" class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4" />
                                        <span class="text-xs font-bold text-emerald-950 uppercase tracking-wider flex items-center gap-1.5">
                                            <span>📶</span> Ganti Nama WiFi (SSID) & Sandi WiFi Pelanggan
                                        </span>
                                    </label>
                                    <span v-if="selectedTicket?.category === 'WiFi / Sinyal Lemah' || selectedTicket?.category === 'Konfigurasi / PPPoE / VLAN'" class="px-2 py-0.5 bg-emerald-200 text-emerald-900 rounded-full text-[10px] font-bold">
                                        Rekomendasi Tiket
                                    </span>
                                </div>

                                <!-- Info WiFi Saat Ini -->
                                <div class="text-[11px] text-emerald-900 bg-white/95 p-2.5 rounded-xl border border-emerald-100 flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-gray-500 font-medium">Nama WiFi (SSID) Saat Ini:</span>
                                        <span class="font-mono font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">{{ selectedTicket?.customer?.ont?.wifi_ssid || selectedTicket?.customer?.wifi_ssid || '(Belum tercatat)' }}</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-gray-500 font-medium">Sandi WiFi Saat Ini:</span>
                                        <span class="font-mono font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-200">{{ selectedTicket?.customer?.ont?.wifi_password || selectedTicket?.customer?.wifi_password || '(Belum tercatat)' }}</span>
                                    </div>
                                </div>

                                <!-- Form Input WiFi Baru -->
                                <div v-if="reportForm.update_wifi" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1 border-t border-emerald-200/60 animate-fade-in">
                                    <div>
                                        <label class="block text-[11px] font-bold text-emerald-900 uppercase mb-1">Nama WiFi Baru (SSID) <span class="text-red-500">*</span></label>
                                        <input 
                                            type="text" 
                                            v-model="reportForm.new_wifi_ssid" 
                                            placeholder="Contoh: WiFi-Keluarga / Net-Rumah" 
                                            class="w-full rounded-xl border-emerald-200 focus:border-emerald-500 py-1.5 px-3 text-xs font-medium text-gray-800 bg-white" 
                                            :required="reportForm.update_wifi"
                                        />
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-[11px] font-bold text-emerald-900 uppercase">Sandi WiFi Baru (WPA2) <span class="text-red-500">*</span></label>
                                            <button type="button" @click="generateReportWifiPassword()" class="text-[10px] text-emerald-700 hover:text-emerald-900 font-bold flex items-center gap-1 cursor-pointer">
                                                <span>🎲</span> Acak Sandi
                                            </button>
                                        </div>
                                        <input 
                                            type="text" 
                                            v-model="reportForm.new_wifi_password" 
                                            placeholder="Minimal 8 karakter sandi..." 
                                            class="w-full rounded-xl border-emerald-200 focus:border-emerald-500 py-1.5 px-3 text-xs font-mono font-bold text-gray-800 bg-white" 
                                            :required="reportForm.update_wifi"
                                        />
                                    </div>
                                    <p class="col-span-full text-[10px] text-emerald-800 flex items-center gap-1">
                                        <span>💡</span>
                                        <span>Nama WiFi & sandi ini yang diketik pelanggan pada HP, Laptop, atau Smart TV saat menyambung internet di rumah. Pastikan teknisi juga telah merubah settingan pada modem ONT.</span>
                                    </p>
                                </div>
                            </div>


                            <!-- 5. Titik Koordinat Insiden (Multi-Tikor) -->
                            <div class="p-3.5 rounded-2xl bg-purple-50/60 border border-purple-200/80 space-y-2.5">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="text-xs font-bold text-purple-950 uppercase tracking-wider flex items-center gap-1.5">
                                        <span>📍</span> Titik Koordinat Insiden Lapangan (Tikor)
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        <button 
                                            type="button" 
                                            @click="getCurrentGpsLocation()" 
                                            :disabled="isFetchingGps"
                                            class="px-2.5 py-1 bg-purple-600 hover:bg-purple-700 text-white rounded-lg text-xs font-bold shadow-sm transition-all flex items-center gap-1 cursor-pointer disabled:opacity-50"
                                        >
                                            <span v-if="isFetchingGps" class="w-3 h-3 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                            <span v-else>📡</span>
                                            <span>{{ isFetchingGps ? 'Mencari...' : 'Ambil GPS Sekarang' }}</span>
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="addIncidentCoordinate('Titik Insiden Baru', 'incident_point')" 
                                            class="px-2 py-1 bg-white hover:bg-purple-100 text-purple-800 border border-purple-300 rounded-lg text-xs font-semibold cursor-pointer"
                                        >
                                            + Tambah
                                        </button>
                                    </div>
                                </div>

                                <!-- GPS Status notification -->
                                <div v-if="gpsStatusMessage" class="p-2 rounded-lg bg-purple-100/90 text-[11px] text-purple-900 font-medium flex items-center justify-between">
                                    <span>{{ gpsStatusMessage }}</span>
                                    <button type="button" @click="gpsStatusMessage = ''" class="text-purple-700 font-bold ml-2">✕</button>
                                </div>

                                <!-- Quick preset chips -->
                                <div class="flex flex-wrap items-center gap-1">
                                    <span class="text-[9px] font-bold text-purple-900 uppercase">Preset:</span>
                                    <button 
                                        type="button" 
                                        v-for="chip in quickTikorChips" 
                                        :key="chip.label"
                                        @click="addIncidentCoordinate(chip.label, chip.category)"
                                        class="px-2 py-0.5 rounded text-[10px] bg-white hover:bg-purple-100 text-purple-900 border border-purple-200 shadow-2xs cursor-pointer"
                                    >
                                        + {{ chip.label }}
                                    </button>
                                </div>

                                <!-- Empty State -->
                                <div v-if="incidentCoordinates.length === 0" class="p-2.5 rounded-xl bg-white border border-dashed border-purple-200 text-center text-xs text-purple-600 italic">
                                    Belum ada koordinat dicatat. Klik <b>"Ambil GPS Sekarang"</b> saat berada di titik insiden.
                                </div>

                                <!-- Coordinates List -->
                                <div v-else class="space-y-2">
                                    <div 
                                        v-for="(coord, cIdx) in incidentCoordinates" 
                                        :key="coord.id || cIdx"
                                        class="p-2.5 bg-white rounded-xl border border-purple-200 shadow-2xs space-y-1.5"
                                    >
                                        <div class="flex items-center justify-between gap-1.5">
                                            <input 
                                                type="text" 
                                                v-model="coord.label" 
                                                placeholder="Label titik (cth: Kabel Putus Tiang 04...)"
                                                class="text-xs font-bold text-gray-900 border-0 border-b border-gray-200 focus:border-purple-500 focus:ring-0 p-0.5 flex-1 bg-transparent"
                                            />
                                            <div class="flex items-center gap-1 shrink-0">
                                                <button type="button" @click="getCurrentGpsLocation(coord)" title="Perbarui titik ini dengan GPS saat ini" class="p-1 text-purple-600 hover:bg-purple-50 rounded text-xs font-bold border border-purple-200 cursor-pointer">📡 GPS</button>
                                                <a v-if="coord.latitude && coord.longitude" :href="`https://www.google.com/maps?q=${coord.latitude},${coord.longitude}`" target="_blank" class="p-1 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 rounded text-xs font-bold border border-emerald-200">🗺️</a>
                                                <button type="button" @click="removeIncidentCoordinate(cIdx)" class="p-1 text-rose-500 hover:bg-rose-50 rounded text-xs font-bold cursor-pointer">✕</button>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5 text-xs">
                                            <input type="number" step="any" v-model="coord.latitude" placeholder="Lat (-6.xxx)" class="text-xs rounded-lg border-gray-300 font-mono py-1 px-2" />
                                            <input type="number" step="any" v-model="coord.longitude" placeholder="Lng (106.xxx)" class="text-xs rounded-lg border-gray-300 font-mono py-1 px-2" />
                                            <input type="text" v-model="coord.address_reference" placeholder="Patokan Tiang/Lokasi" class="text-xs rounded-lg border-gray-300 py-1 px-2" />
                                            <input type="text" v-model="coord.notes" placeholder="Catatan teknis" class="text-xs rounded-lg border-gray-300 py-1 px-2" />
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- ═════════════════════════════════════════════════════ -->
                        <!-- TAB 2: REKONSILIASI MATERIAL, BEKAL & PERGANTIAN      -->
                        <!-- ═════════════════════════════════════════════════════ -->
                        <div v-show="activeReportTab === 'material'" class="space-y-4">
                            <!-- 2A. Material Bekal Ka. Teknisi (Stok Gudang yang Dibawa) -->
                            <div class="p-4 rounded-2xl bg-amber-50/60 border border-amber-200/80 space-y-3 shadow-2xs">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div>
                                        <div class="text-xs font-black text-amber-950 uppercase tracking-wider flex items-center gap-1.5">
                                            <span>🎒</span> A. Bekal Material dari Ka. Teknisi ({{ reportForm.materials.length }} Jenis)
                                        </div>
                                        <p class="text-[11px] text-amber-800">
                                            Sesuaikan kuantitas terpakai. Sisa material otomatis dibuatkan transaksi retur kembali ke stok gudang.
                                        </p>
                                    </div>
                                    <button 
                                        type="button" 
                                        @click="isRequestFormOpen = !isRequestFormOpen" 
                                        class="px-2.5 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-bold shadow-sm transition-all flex items-center gap-1 shrink-0 cursor-pointer"
                                    >
                                        <span>{{ isRequestFormOpen ? '✕ Tutup Form' : '📢 + Butuh Tambahan Dadakan?' }}</span>
                                    </button>
                                </div>

                                <!-- Form Permintaan Tambahan Dadakan ke Ka. Teknisi jika dibuka -->
                                <div v-if="isRequestFormOpen" class="p-3.5 rounded-xl bg-white border border-amber-300 space-y-2.5 animate-fade-in-up">
                                    <div class="flex items-center justify-between">
                                        <span class="text-xs font-bold text-amber-900">📝 Form Kebutuhan Dadakan ke Ka. Teknisi:</span>
                                        <span class="text-[10px] text-gray-500">Ka. Teknisi akan approve & alokasikan stok gudang</span>
                                    </div>
                                    <div class="space-y-2">
                                        <div v-for="(item, idx) in materialRequestForm.items" :key="'req-item-' + idx" class="grid grid-cols-12 gap-1.5">
                                            <input type="text" v-model="item.item_name" placeholder="Nama material (cth: Dropcore 50m...)" class="col-span-6 text-xs rounded-lg border-gray-300 py-1 px-2" />
                                            <input type="number" step="0.01" min="0.01" v-model="item.quantity" placeholder="Qty" class="col-span-3 text-xs rounded-lg border-gray-300 py-1 text-center font-bold" />
                                            <select v-model="item.unit" class="col-span-3 text-xs rounded-lg border-gray-300 py-1 px-1">
                                                <option value="meter">meter</option>
                                                <option value="pcs">pcs</option>
                                                <option value="rol">rol</option>
                                                <option value="set">set</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="flex gap-1.5 items-center">
                                        <input type="text" v-model="materialRequestForm.notes" placeholder="Alasan kebutuhan di lapangan..." class="flex-1 text-xs rounded-lg border-gray-300 py-1 px-2" />
                                        <button type="button" @click="sendMaterialRequest" :disabled="materialRequestForm.processing || validRequestItemsCount === 0 || !materialRequestForm.notes" class="px-3 py-1 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-lg text-xs disabled:opacity-50 cursor-pointer shrink-0">
                                            Kirim Permintaan
                                        </button>
                                    </div>
                                </div>

                                <!-- List Bekal Material Disiapkan -->
                                <div v-if="reportForm.materials.length === 0" class="p-3 rounded-xl bg-white border border-amber-200 text-xs text-gray-400 italic text-center">
                                    Tidak ada bekal material yang disiapkan pada tiket ini.
                                </div>

                                <div v-else class="space-y-2">
                                    <div 
                                        v-for="(m, idx) in reportForm.materials" 
                                        :key="'prep-' + idx" 
                                        class="p-2.5 rounded-xl bg-white border transition-all flex flex-col sm:flex-row sm:items-center justify-between gap-2 shadow-2xs"
                                        :class="m.quantity_used == m.quantity_prepared ? 'border-emerald-300' : (m.quantity_used == 0 ? 'border-amber-300' : 'border-blue-300')"
                                    >
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 truncate">
                                                <span class="font-bold text-gray-900 text-xs truncate">{{ m.name }}</span>
                                                <span class="text-[10px] text-gray-500">(Bawa: <b>{{ m.quantity_prepared }} {{ m.unit }}</b>)</span>
                                            </div>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0">
                                            <!-- Stepper Terpakai -->
                                            <div class="flex items-center border border-gray-300 rounded-lg overflow-hidden bg-white">
                                                <button type="button" @click="stepPreparedMaterial(m, -1)" class="px-2 py-0.5 text-gray-600 hover:bg-gray-100 font-bold text-xs select-none cursor-pointer">-</button>
                                                <input type="number" step="0.01" min="0" :max="m.quantity_prepared" v-model="m.quantity_used" @input="calculateReturned(m)" class="w-14 border-0 text-xs py-0.5 text-center font-black text-emerald-700 focus:ring-0 p-0" />
                                                <button type="button" @click="stepPreparedMaterial(m, 1)" class="px-2 py-0.5 text-gray-600 hover:bg-gray-100 font-bold text-xs select-none cursor-pointer">+</button>
                                            </div>

                                            <!-- Tombol Cepat All vs 0 -->
                                            <div class="flex gap-1">
                                                <button type="button" @click="setPreparedMaterialQty(m, m.quantity_prepared)" class="px-1.5 py-0.5 text-[9px] font-bold rounded bg-emerald-50 text-emerald-700 border border-emerald-200 cursor-pointer" title="Pakai semua">All</button>
                                                <button type="button" @click="setPreparedMaterialQty(m, 0)" class="px-1.5 py-0.5 text-[9px] font-bold rounded bg-gray-50 text-gray-600 border border-gray-200 cursor-pointer" title="Retur semua">0</button>
                                            </div>

                                            <!-- Sisa Kembali -->
                                            <div class="px-2 py-0.5 text-center font-mono font-bold text-xs text-blue-800 bg-blue-50 rounded-lg border border-blue-200">
                                                ↩️ Sisa: {{ m.quantity_returned }} {{ m.unit }}
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Riwayat & Status Permintaan Material Tambahan ke Ka. Teknisi -->
                                <div v-if="selectedTicket?.material_requests && selectedTicket.material_requests.length > 0" class="p-3 rounded-xl bg-white border border-amber-200 space-y-2 shadow-2xs">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-amber-900 uppercase flex items-center gap-1.5">
                                            <span>📋</span> Status Permintaan Material Tambahan ({{ selectedTicket.material_requests.length }})
                                        </span>
                                        <span class="text-[10px] text-gray-500">Otomatis masuk ke daftar bekal saat disetujui Ka. Teknisi</span>
                                    </div>
                                    <div class="space-y-1.5">
                                        <div
                                            v-for="mr in selectedTicket.material_requests"
                                            :key="'mr-pgk-lap-' + mr.id"
                                            class="p-2.5 rounded-lg border text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-2"
                                            :class="mr.status === 'pending' ? 'bg-amber-50/70 border-amber-300' : (mr.status === 'approved' ? 'bg-emerald-50/60 border-emerald-200' : 'bg-rose-50/60 border-rose-200')"
                                        >
                                            <div>
                                                <div class="font-bold text-gray-900 flex items-center gap-1.5 flex-wrap">
                                                    <span>{{ mr.material?.name || mr.item_name }}</span>
                                                    <span class="px-1.5 py-0.5 rounded bg-white border border-gray-200 text-[11px] font-black text-indigo-700">
                                                        {{ parseFloat(mr.quantity) }} {{ mr.unit }}
                                                    </span>
                                                </div>
                                                <div class="text-[11px] text-gray-600 mt-0.5">
                                                    Alasan: "{{ mr.notes }}"
                                                    <span v-if="mr.rejection_reason" class="text-rose-700 font-semibold"> • Ditolak: "{{ mr.rejection_reason }}"</span>
                                                </div>
                                            </div>
                                            <span
                                                class="px-2.5 py-1 rounded-full text-[10px] font-extrabold uppercase shrink-0 self-start sm:self-center"
                                                :class="mr.status === 'pending' ? 'bg-amber-200 text-amber-900 animate-pulse' : (mr.status === 'approved' ? 'bg-emerald-200 text-emerald-900' : 'bg-rose-200 text-rose-900')"
                                            >
                                                {{ mr.status === 'pending' ? '⏳ Menunggu Ka. Teknisi' : (mr.status === 'approved' ? '✅ Disetujui & Masuk Bekal' : '❌ Ditolak') }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 2B. Material Terpasang di Pelanggan & Pergantian Bekas -->
                            <div class="p-4 rounded-2xl bg-teal-50/60 border border-teal-200/80 space-y-3 shadow-2xs">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div>
                                        <div class="text-xs font-black text-teal-950 uppercase tracking-wider flex items-center gap-1.5">
                                            <span>🔄</span> B. Material Terpasang di Pelanggan & Pergantian Bekas
                                        </div>
                                        <p class="text-[11px] text-teal-800">
                                            Daftar material dan perangkat (kabel, konektor, roset, serta modem ONT) yang terpasang di pelanggan. Klik <b>Ganti</b> jika ada barang yang dibongkar/diganti bekasnya.
                                        </p>
                                    </div>
                                    <button 
                                        type="button" 
                                        @click="isAddInstalledMatModalOpen = !isAddInstalledMatModalOpen" 
                                        class="px-2.5 py-1 bg-teal-600 hover:bg-teal-700 text-white rounded-lg text-xs font-bold shadow-sm cursor-pointer"
                                    >
                                        + Tambah Item Terpasang
                                    </button>
                                </div>

                                <!-- Form Tambah Item Terpasang Custom jika dibutuhkan -->
                                <div v-if="isAddInstalledMatModalOpen" class="p-3 bg-white rounded-xl border border-teal-300 space-y-2 animate-fade-in-up">
                                    <div class="grid grid-cols-12 gap-1.5 text-xs">
                                        <input type="text" v-model="newInstalledMatForm.item_name" placeholder="Nama item terpasang..." class="col-span-6 rounded-lg border-gray-300 py-1 px-2" />
                                        <input type="number" step="0.01" min="0.01" v-model="newInstalledMatForm.quantity" placeholder="Qty" class="col-span-2 rounded-lg border-gray-300 py-1 text-center font-bold" />
                                        <select v-model="newInstalledMatForm.unit" class="col-span-2 rounded-lg border-gray-300 py-1 px-1">
                                            <option value="pcs">pcs</option>
                                            <option value="meter">meter</option>
                                            <option value="unit">unit</option>
                                        </select>
                                        <button type="button" @click="saveNewInstalledMaterial" :disabled="!newInstalledMatForm.item_name" class="col-span-2 bg-teal-600 text-white rounded-lg font-bold text-xs disabled:opacity-50 cursor-pointer">Simpan</button>
                                    </div>
                                </div>

                                <!-- Grid Material Terpasang Aktif -->
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <div 
                                        v-for="inst in activeCustomerMaterials" 
                                        :key="'inst-' + inst.id"
                                        class="p-2.5 rounded-xl bg-white border border-teal-100 shadow-2xs flex items-center justify-between gap-2"
                                    >
                                        <div class="min-w-0">
                                            <div class="font-bold text-gray-900 text-xs truncate flex items-center gap-1.5" :title="inst.item_name">
                                            <span v-if="(inst.item_name || '').toLowerCase().includes('ont') || (inst.item_name || '').toLowerCase().includes('modem')">📶</span>
                                            <span v-else-if="(inst.item_name || '').toLowerCase().includes('kabel') || (inst.item_name || '').toLowerCase().includes('dropcore')">🔌</span>
                                            <span v-else>📦</span>
                                            <span class="truncate">{{ inst.item_name }}</span>
                                            <span v-if="(inst.item_name || '').toLowerCase().includes('ont') || (inst.item_name || '').toLowerCase().includes('modem')" class="px-1.5 py-0.2 rounded text-[9px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0">
                                                MODEM ONT
                                            </span>
                                        </div>
                                            <div class="text-[10px] text-gray-500 font-mono">
                                                {{ parseFloat(inst.quantity) }} {{ inst.unit }}
                                                <span v-if="inst.serial_number">· SN: {{ inst.serial_number }}</span>
                                            </div>
                                            <!-- Status Sumber Pengganti Langsung di Item -->
                                            <div v-if="materialReplacements.some(r => r.installed_material_id === inst.id)" class="mt-1">
                                                <span v-if="findMatchingPreparedMaterial(inst)" class="inline-flex items-center gap-1 text-[9px] text-emerald-800 bg-emerald-50 px-1.5 py-0.5 rounded font-bold border border-emerald-300">
                                                    <span>✓ Pengganti: Diambil dari Bekal ({{ findMatchingPreparedMaterial(inst).name }})</span>
                                                    <span v-if="getMaterialCategory(inst)" class="opacity-75 font-normal">· Kategori: {{ getMaterialCategory(inst) }}</span>
                                                </span>
                                                <span v-else class="inline-flex items-center gap-1 text-[9px] text-amber-800 bg-amber-50 px-1.5 py-0.5 rounded font-bold border border-amber-300">
                                                    ⚠️ Belum ada bekal cocok di Bagian A
                                                </span>
                                            </div>
                                        </div>

                                        <button 
                                            type="button" 
                                            @click="initReplacementForInstalledMaterial(inst)"
                                            :class="materialReplacements.some(r => r.installed_material_id === inst.id) ? 'bg-amber-100 text-amber-800 border-amber-300' : 'bg-teal-50 text-teal-700 hover:bg-teal-100 border-teal-200'"
                                            class="px-2 py-1 rounded-lg border text-[11px] font-bold transition-all flex items-center gap-1 shrink-0 cursor-pointer"
                                        >
                                            <span>🔄</span>
                                            <span>{{ materialReplacements.some(r => r.installed_material_id === inst.id) ? 'Sedang Diganti' : 'Ganti' }}</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Detail Form Pergantian (Jika ada item yang dipilih untuk diganti) -->
                                <div v-if="materialReplacements.length > 0" class="space-y-3 pt-2 border-t border-teal-200/80">
                                    <div class="text-xs font-bold text-amber-950 uppercase flex items-center gap-1">
                                        <span>⚠️</span> Rincian Material yang Diganti & Dibawa ke Gudang ({{ materialReplacements.length }} Item):
                                    </div>

                                    <div 
                                        v-for="(rep, rIdx) in materialReplacements" 
                                        :key="'rep-' + rIdx"
                                        class="p-3.5 rounded-2xl bg-white border-2 border-amber-300 shadow-sm space-y-2.5"
                                    >
                                        <div class="flex items-start justify-between gap-2">
                                            <div>
                                                <span class="font-black text-gray-900 text-xs">📦 {{ rep.item_name }}</span>
                                                <span class="text-[11px] text-gray-500 ml-1">(Total Terpasang: {{ rep.total_installed_qty }} {{ rep.unit }})</span>
                                            </div>
                                            <button type="button" @click="removeReplacement(rIdx)" class="text-rose-500 hover:text-rose-700 text-xs font-bold cursor-pointer">✕ Batalkan</button>
                                        </div>

                                        <!-- Pilihan Mode: Ganti Seluruhnya vs Sebagian -->
                                        <div class="grid grid-cols-2 gap-2 text-xs">
                                            <label class="p-2 rounded-xl border flex items-center gap-1.5 cursor-pointer" :class="rep.replacement_type === 'full' ? 'bg-amber-50 border-amber-500 font-bold text-amber-950' : 'border-gray-200 text-gray-600'">
                                                <input type="radio" v-model="rep.replacement_type" value="full" @change="rep.quantity = rep.total_installed_qty; rep.replacement_quantity = rep.total_installed_qty" class="text-amber-600">
                                                <span>🔄 Ganti 100% Seluruhnya</span>
                                            </label>
                                            <label class="p-2 rounded-xl border flex items-center gap-1.5 cursor-pointer" :class="rep.replacement_type === 'partial' ? 'bg-amber-50 border-amber-500 font-bold text-amber-950' : 'border-gray-200 text-gray-600'">
                                                <input type="radio" v-model="rep.replacement_type" value="partial" class="text-amber-600">
                                                <span>✂️ Ganti Sebagian (Potong)</span>
                                            </label>
                                        </div>

                                        <!-- Qty Dibongkar & Kondisi Fisik -->
                                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 text-xs">
                                            <div class="sm:col-span-3">
                                                <label class="block text-[9px] font-bold text-gray-600 uppercase mb-0.5">Jumlah Dibongkar *</label>
                                                <div class="flex items-center gap-1">
                                                    <input type="number" step="0.01" min="0.01" :max="rep.total_installed_qty" v-model="rep.quantity" class="w-full text-xs rounded-lg border-gray-300 font-black text-center py-1" required />
                                                    <span class="text-gray-500 font-bold text-xs">{{ rep.unit }}</span>
                                                </div>
                                            </div>

                                            <div class="sm:col-span-4">
                                                <label class="block text-[9px] font-bold text-gray-600 uppercase mb-0.5">Kondisi Fisik Bekas *</label>
                                                <select v-model="rep.condition" class="w-full text-xs rounded-lg border-gray-300 font-semibold py-1 px-1.5" required>
                                                    <option value="rusak_scrap">🔴 Rusak / Scrap (Afkir)</option>
                                                    <option value="normal_reusable">🟢 Layak Pakai (Bisa Dipakai)</option>
                                                    <option value="perlu_cek">🟡 Perlu Cek Lab / Servis</option>
                                                </select>
                                            </div>

                                            <div class="sm:col-span-5">
                                                <label class="block text-[9px] font-bold text-gray-600 uppercase mb-0.5">Alasan Kerusakan *</label>
                                                <input type="text" v-model="rep.damage_reason" placeholder="Putus / redaman drop / pecah..." class="w-full text-xs rounded-lg border-gray-300 py-1 px-2" required />
                                            </div>
                                        </div>

                                        <!-- Sumber Unit Baru Pengganti (Smart Bridge) -->
                                        <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200/90 text-xs">
                                            <!-- Opsi 1: Jika cocok dengan bekal Ka. Teknisi -->
                                            <div v-if="findMatchingPreparedMaterial(rep)" class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                                <div class="text-[11px] text-emerald-800 flex items-center gap-1.5 flex-wrap">
                                                    <span>✓ <b>Unit Baru Pengganti:</b> Diambil dari <b>Bekal Ka. Teknisi (Bagian A)</b> &rarr; <b>{{ findMatchingPreparedMaterial(rep).name }}</b> (Tercatat terpakai: {{ findMatchingPreparedMaterial(rep).quantity_used }} {{ findMatchingPreparedMaterial(rep).unit }})</span>
                                                    <span v-if="getMaterialCategory(rep)" class="px-1.5 py-0.2 rounded text-[9px] font-black uppercase bg-emerald-100 text-emerald-900 border border-emerald-300">
                                                        Kategori: {{ getMaterialCategory(rep) }}
                                                    </span>
                                                </div>
                                                <button type="button" @click="syncReplacementToPrepared(rep, findMatchingPreparedMaterial(rep))" class="px-2 py-0.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold rounded text-[10px] shadow-sm flex items-center gap-1 cursor-pointer shrink-0">
                                                    <span>⚡ Sinkron Terpakai Bekal (Sync Bagian A)</span>
                                                </button>
                                            </div>
                                            <!-- Opsi 2: Jika belum ada di bekal -> Tombol Ajukan Dadakan -->
                                            <div v-else class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                                <span class="text-[11px] text-amber-800">⚠️ <b>Belum ada bekal yang cocok di Bagian A</b> untuk item ini.</span>
                                                <button type="button" @click="openEmergencyRequestForReplacement(rep)" class="px-2 py-0.5 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded text-[10px] shadow-sm flex items-center gap-1 cursor-pointer shrink-0">
                                                    <span>📢 + Ajukan Dadakan ke Ka. Teknisi</span>
                                                </button>
                                            </div>
                                        </div>

                                        <div class="text-[10px] text-amber-800 bg-amber-50/80 p-2 rounded-lg flex items-center justify-between">
                                            <span>📦 Barang bekas (<b>{{ rep.quantity }} {{ rep.unit }}</b>) otomatis berstatus <b>Menunggu Serah Terima</b> ke Gudang / Ka. Teknisi.</span>
                                            <span class="font-bold text-[9px] uppercase px-1.5 py-0.2 bg-white rounded border border-amber-200">{{ rep.condition === 'normal_reusable' ? '🟢 Restock Gudang' : '🔴 Scrap / Afkir' }}</span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- 2C. Pergantian Unit ONT (Jika Ada) -->
                            <div class="p-3.5 rounded-2xl bg-indigo-50/70 border border-indigo-200 text-xs space-y-2">
                                <div class="flex items-center justify-between flex-wrap gap-1.5">
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-indigo-950 flex items-center gap-1">
                                            <span>📶</span> C. Pergantian Unit ONT Pelanggan
                                        </span>
                                        <span class="text-[10px] text-indigo-700 bg-indigo-100 px-2 py-0.5 rounded-full font-semibold border border-indigo-200">
                                            Perangkat Hardware Ber-SN
                                        </span>
                                    </div>
                                    <span v-if="selectedTicket?.ont_replacement_status === 'prepared'" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-300">
                                        📦 ONT Baru Disiapkan: {{ selectedTicket.prepared_ont?.serial_number }}
                                    </span>
                                </div>

                                <div v-if="selectedTicket?.ont_replacement_status === 'prepared'" class="space-y-2 pt-1">
                                    <div class="grid grid-cols-2 gap-2">
                                        <label class="p-2 rounded-xl border flex items-center gap-1.5 cursor-pointer" :class="reportForm.ont_replacement_action === 'installed' ? 'bg-white border-emerald-500 font-bold text-emerald-900 shadow-2xs' : 'border-gray-200 text-gray-600'">
                                            <input type="radio" v-model="reportForm.ont_replacement_action" value="installed" class="text-emerald-600">
                                            <span>🟢 Berhasil Dipasang</span>
                                        </label>
                                        <label class="p-2 rounded-xl border flex items-center gap-1.5 cursor-pointer" :class="reportForm.ont_replacement_action === 'cancelled' ? 'bg-white border-rose-500 font-bold text-rose-900 shadow-2xs' : 'border-gray-200 text-gray-600'">
                                            <input type="radio" v-model="reportForm.ont_replacement_action" value="cancelled" class="text-rose-600">
                                            <span>🔴 Retur Gudang (Tidak Jadi)</span>
                                        </label>
                                    </div>

                                    <!-- Verifikasi Fisik ONT Lama jika Berhasil Dipasang -->
                                    <div v-if="reportForm.ont_replacement_action === 'installed'" class="p-2.5 bg-indigo-50/70 rounded-xl border border-indigo-200 text-xs space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold text-indigo-950 flex items-center gap-1 text-[11px]">
                                                <span>🏷️</span> Verifikasi Fisik ONT Lama (Ditarik)
                                            </span>
                                            <span class="text-[10px] text-indigo-700">Koreksi jika fisik lapangan berbeda</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                            <div>
                                                <label class="block text-[10px] font-semibold text-gray-600 mb-0.5">Merek Fisik</label>
                                                <input type="text" v-model="reportForm.old_ont_brand" placeholder="cth: NETVIBES / ZTE / HUAWEI" class="w-full text-xs rounded-lg border-gray-300 py-1 px-2 uppercase bg-white focus:ring-indigo-500" />
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-gray-600 mb-0.5">Tipe / Model Fisik</label>
                                                <input type="text" v-model="reportForm.old_ont_model" placeholder="cth: NVB663nv9 / F660" class="w-full text-xs rounded-lg border-gray-300 py-1 px-2 uppercase bg-white focus:ring-indigo-500" />
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-semibold text-gray-600 mb-0.5">Kondisi Fisik</label>
                                                <select v-model="reportForm.old_ont_condition" class="w-full text-xs rounded-lg border-gray-300 py-1 px-2 bg-white focus:ring-indigo-500">
                                                    <option value="rusak_scrap">Rusak / Afkir</option>
                                                    <option value="normal_reusable">Layak Pakai (Stok Gudang)</option>
                                                    <option value="perlu_cek">Perlu Pengecekan Lab</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div v-if="reportForm.old_ont_serial_number" class="text-[10px] text-gray-500">
                                            Nomor Seri (SN) Lama: <span class="font-mono font-bold text-gray-700">{{ reportForm.old_ont_serial_number }}</span>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="selectedTicket?.ont_replacement_status === 'rejected'" class="p-2 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-900 space-y-0.5">
                                    <div class="font-bold flex items-center gap-1 text-[11px] text-rose-800">
                                        <span>❌</span> Request ganti ONT ditolak Ka. Teknisi:
                                    </div>
                                    <div class="text-[11px] text-rose-900 italic">
                                        "{{ selectedTicket.ont_replacement_notes || 'Ditolak' }}"
                                    </div>
                                </div>
                                <div v-if="selectedTicket?.ont_replacement_status === 'installed'" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs flex items-center justify-between gap-2 shadow-2xs">
                                    <div>
                                        <div class="font-bold text-emerald-950 flex items-center gap-1 text-[11px]">
                                            <span>✅</span> Unit ONT Baru Terpasang: <span class="font-mono text-emerald-800 font-black">{{ selectedTicket.prepared_ont?.serial_number || selectedTicket.customer?.ont?.serial_number }}</span>
                                        </div>
                                        <div class="text-[10px] text-emerald-700 italic mt-0.5">
                                            {{ selectedTicket.ont_replacement_notes || 'Unit ONT baru berhasil dipasang di pelanggan.' }}
                                        </div>
                                    </div>
                                    <button 
                                        type="button" 
                                        @click="cancelPreparedOnt(selectedTicket)"
                                        class="px-2.5 py-1 rounded-lg bg-rose-100 hover:bg-rose-200 text-rose-800 font-bold border border-rose-300 text-[10px] cursor-pointer transition-all shrink-0"
                                        title="Batalkan pemasangan unit ONT baru, kembalikan unit baru ke gudang, dan pulihkan ONT lama pelanggan"
                                    >
                                        ↩️ Batalkan & Retur
                                    </button>
                                </div>
                                <div v-if="selectedTicket?.ont_replacement_status === 'cancelled'" class="p-2 rounded-xl bg-gray-50 border border-gray-200 text-xs text-gray-700 space-y-0.5">
                                    <div class="font-bold flex items-center gap-1 text-[11px] text-gray-800">
                                        <span>↩️</span> Pergantian ONT dibatalkan / diretur:
                                    </div>
                                    <div class="text-[11px] text-gray-600 italic">
                                        "{{ selectedTicket.ont_replacement_notes || 'Unit ONT telah diretur ke stok gudang dan ONT lama tetap aktif.' }}"
                                    </div>
                                </div>
                                <div v-if="selectedTicket?.ont_replacement_status !== 'prepared' && selectedTicket?.ont_replacement_status !== 'installed'" class="text-[11px] text-gray-500 flex items-center justify-between">
                                    <span>ONT terpasang: {{ selectedTicket?.customer?.ont?.serial_number || '-' }}</span>
                                    <button v-if="!selectedTicket?.ont_replacement_status || selectedTicket?.ont_replacement_status === 'none' || selectedTicket?.ont_replacement_status === 'rejected' || selectedTicket?.ont_replacement_status === 'cancelled'" type="button" @click="isOntRequestFormOpen = !isOntRequestFormOpen" class="text-indigo-600 hover:text-indigo-800 font-bold underline cursor-pointer">
                                        + Ajukan Ganti ONT
                                    </button>
                                </div>
                                <!-- Form Request Ganti ONT jika dibuka -->
                                <div v-if="isOntRequestFormOpen" class="pt-2 border-t border-indigo-200 flex gap-1.5">
                                    <input type="text" v-model="ontRequestForm.requested_ont_notes" placeholder="Alasan ganti ONT (cth: mati tersambar petir)..." class="flex-1 text-xs rounded-lg border-indigo-300 py-1 px-2" />
                                    <button type="button" @click="sendOntRequest" :disabled="ontRequestForm.processing || !ontRequestForm.requested_ont_notes" class="px-3 py-1 bg-indigo-600 text-white rounded-lg font-bold text-xs cursor-pointer disabled:opacity-50">Kirim</button>
                                </div>
                            </div>
                        </div>

                        <!-- ═════════════════════════════════════════════════════ -->
                        <!-- TAB 3: FOTO, CATATAN SELESAI, & SUBMIT               -->
                        <!-- ═════════════════════════════════════════════════════ -->
                        <div v-show="activeReportTab === 'selesai'" class="space-y-4">
                            <!-- 1. Upload Foto Bukti Lapangan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="p-3 rounded-2xl bg-gray-50 border border-gray-200 space-y-1.5">
                                    <label class="block text-xs font-bold text-gray-700 uppercase">📷 Foto Sebelum Perbaikan</label>
                                    <input 
                                        type="file" 
                                        accept="image/*"
                                        @change="onPhotoBeforeChange"
                                        class="w-full text-xs text-gray-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100" 
                                    />
                                    <div v-if="photoBeforePreview" class="mt-1">
                                        <img :src="photoBeforePreview" class="h-20 w-auto rounded-lg border border-gray-200 object-cover" />
                                    </div>
                                </div>

                                <div class="p-3 rounded-2xl bg-gray-50 border border-gray-200 space-y-1.5">
                                    <label class="block text-xs font-bold text-gray-700 uppercase">📷 Foto Sesudah Perbaikan</label>
                                    <input 
                                        type="file" 
                                        accept="image/*"
                                        @change="onPhotoAfterChange"
                                        class="w-full text-xs text-gray-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-50 file:text-emerald-700 hover:file:bg-emerald-100" 
                                    />
                                    <div v-if="photoAfterPreview" class="mt-1">
                                        <img :src="photoAfterPreview" class="h-20 w-auto rounded-lg border border-gray-200 object-cover" />
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Jam Selesai & Durasi Pengerjaan -->
                            <div class="p-3.5 rounded-2xl bg-gradient-to-r from-blue-50/70 via-indigo-50/60 to-blue-50/70 border border-blue-200 flex flex-col sm:flex-row sm:items-center justify-between gap-3 shadow-2xs">
                                <div>
                                    <label class="block text-[11px] font-black text-blue-950 uppercase tracking-wider mb-1">
                                        🏁 Jam Selesai Pengerjaan Lapangan <span class="text-red-500">*</span>
                                    </label>
                                    <div class="flex items-center gap-2">
                                        <input 
                                            type="time" 
                                            v-model="reportForm.end_time" 
                                            class="rounded-xl border-gray-300 py-1.5 px-3 text-xs font-bold text-gray-800 bg-white focus:border-blue-500" 
                                            required
                                        />
                                        <button 
                                            type="button" 
                                            @click="finishWork" 
                                            class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl shadow-sm transition-all flex items-center gap-1 shrink-0 cursor-pointer"
                                        >
                                            <span>{{ reportForm.end_time ? 'Update Jam' : '✓ Selesai Sekarang' }}</span>
                                        </button>
                                    </div>
                                </div>
                                <div class="px-3 py-1.5 rounded-xl bg-white border border-blue-100 shadow-2xs flex items-center gap-2 self-start sm:self-auto">
                                    <span class="text-[11px] text-gray-500">Total Durasi:</span>
                                    <span class="text-xs font-black text-blue-900">{{ calculatedDurationText }}</span>
                                </div>
                            </div>

                            <!-- 3. Catatan Akhir Penanganan -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase mb-1">Catatan Akhir Penanganan</label>
                                <textarea 
                                    v-model="reportForm.resolution_notes" 
                                    rows="2" 
                                    placeholder="Contoh: Koneksi internet pelanggan telah diuji coba streaming dan speedtest normal. Pelanggan telah konfirmasi puas."
                                    class="w-full rounded-xl border-gray-200 focus:border-emerald-500 focus:ring-2 focus:ring-emerald-100 text-xs" 
                                ></textarea>
                            </div>

                            <!-- 4. Ringkasan Rekonsiliasi Otomatis Sebelum Submit -->
                            <div class="p-3 rounded-2xl bg-emerald-50/80 border border-emerald-200 text-xs text-emerald-950 space-y-1.5">
                                <div class="font-bold flex items-center gap-1.5 text-emerald-900">
                                    <span>⚡</span> Ringkasan Otomatis Saat Disimpan:
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px] pt-1">
                                    <div class="p-2 rounded-xl bg-white border border-emerald-100">
                                        <span class="text-gray-400 block text-[9px] uppercase font-bold">Waktu Mulai - Selesai</span>
                                        <span class="font-bold text-gray-800">{{ reportForm.start_time || '-' }} &rarr; {{ reportForm.end_time || '-' }}</span>
                                    </div>
                                    <div class="p-2 rounded-xl bg-white border border-emerald-100">
                                        <span class="text-gray-400 block text-[9px] uppercase font-bold">Bekal Terpakai</span>
                                        <span class="font-bold text-emerald-700">{{ countUsedMaterials }} jenis material</span>
                                    </div>
                                    <div class="p-2 rounded-xl bg-white border border-emerald-100">
                                        <span class="text-gray-400 block text-[9px] uppercase font-bold">Retur Gudang (IN-PGK)</span>
                                        <span class="font-bold text-blue-700">{{ countReturnedMaterials }} jenis sisa</span>
                                    </div>
                                    <div class="p-2 rounded-xl bg-white border border-emerald-100">
                                        <span class="text-gray-400 block text-[9px] uppercase font-bold">Serah Terima Bekas</span>
                                        <span class="font-bold text-amber-800">{{ materialReplacements.length }} item</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ════════ FIXED FOOTER (ALWAYS VISIBLE AT BOTTOM) ════════ -->
                    <div class="px-5 py-3 bg-white border-t border-gray-200 flex items-center justify-between gap-3 shrink-0">
                        <div>
                            <button 
                                v-if="activeReportTab !== 'tindakan'" 
                                type="button" 
                                @click="goToPrevTab" 
                                class="px-3.5 py-2 border border-gray-300 rounded-xl text-xs font-bold text-gray-700 hover:bg-gray-50 flex items-center gap-1 cursor-pointer transition-all shadow-2xs"
                            >
                                <span>⬅ Sebelumnya</span>
                            </button>
                            <button 
                                v-else 
                                type="button" 
                                @click="closeReportModal" 
                                class="px-3.5 py-2 border border-gray-200 rounded-xl text-xs font-semibold text-gray-500 hover:bg-gray-50 cursor-pointer"
                            >
                                Batal
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <button 
                                v-if="activeReportTab !== 'selesai'" 
                                type="button" 
                                @click="goToNextTab" 
                                class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-600/20 flex items-center gap-1.5 cursor-pointer transition-all"
                            >
                                <span>{{ activeReportTab === 'tindakan' ? 'Lanjut ke Material ➔' : 'Lanjut ke Foto & Selesai ➔' }}</span>
                            </button>
                            <button 
                                v-else 
                                type="submit" 
                                :disabled="reportForm.processing || !reportForm.action_taken" 
                                class="px-6 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-black shadow-lg shadow-emerald-600/20 disabled:opacity-50 flex items-center gap-2 cursor-pointer transition-all"
                            >
                                <svg v-if="reportForm.processing" class="w-4 h-4 animate-spin text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ reportForm.processing ? 'Menyimpan...' : '💾 Simpan Laporan & Selesaikan PGK' }}</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- ════════════ FLOATING BULK ACTION TOOLBAR ════════════ -->
        <div v-if="selectedIds.length > 0" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-40 bg-gray-900/95 text-white backdrop-blur-md px-5 py-3 rounded-2xl shadow-2xl border border-gray-700 flex items-center gap-4 animate-bounce-in">
            <div class="text-xs font-bold flex items-center">
                <span class="px-2 py-0.5 rounded-full bg-emerald-500 text-white font-mono text-xs mr-2">{{ selectedIds.length }}</span>
                <span>tiket terpilih</span>
            </div>
            <div class="h-4 w-px bg-gray-700"></div>
            <button 
                v-if="can('pgk_btn_delete_all')"
                @click="bulkDeleteSelected"
                class="px-3.5 py-1.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-xs font-bold shadow-lg shadow-red-500/30 transition-all flex items-center gap-1.5 cursor-pointer"
            >
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                <span>Hapus Terpilih</span>
            </button>
            <button 
                @click="clearSelection"
                class="px-3 py-1.5 bg-gray-800 hover:bg-gray-700 text-gray-300 rounded-xl text-xs font-medium transition-all cursor-pointer"
            >
                Batal
            </button>
        </div>

        <!-- ════════════ MODAL VIEW DETAIL LAPORAN PENANGANAN PGK (READ-ONLY) ════════════ -->
        <div v-if="showDetailModal" class="fixed inset-0 z-50 bg-gray-900/60 backdrop-blur-sm flex items-center justify-center overflow-y-auto transition-all" :class="isDetailModalMaximized ? 'p-0' : 'p-3 sm:p-4'">
            <div 
                class="bg-white shadow-2xl border border-gray-100 flex flex-col overflow-hidden transition-all duration-200"
                :class="isDetailModalMaximized ? 'w-full h-full max-w-none max-h-none rounded-none' : 'rounded-3xl max-w-4xl w-full max-h-[92vh] my-auto animate-fade-in-up'"
            >
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex justify-between items-center shrink-0">
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="px-2.5 py-0.5 rounded-lg bg-emerald-500/20 text-emerald-300 font-mono text-xs font-bold border border-emerald-500/30">
                                #{{ detailTicket?.ticket_number }}
                            </span>
                            <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase tracking-wider" :class="detailTicket?.priority === 'critical' ? 'bg-red-500 text-white' : 'bg-slate-700 text-gray-200'">
                                {{ detailTicket?.priority }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold" :class="detailTicket?.status === 'completed' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30' : 'bg-indigo-500/20 text-indigo-300 border border-indigo-500/30'">
                                {{ detailTicket?.status === 'completed' ? '✅ SELESAI DIKERJAKAN' : '⏳ SIAP DITANGANI' }}
                            </span>
                        </div>
                        <h3 class="font-black text-lg text-white mt-1">Detail Laporan Penanganan Komplain Lapangan</h3>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <!-- Tombol Perbesar / Perkecil Modal Detail -->
                        <button 
                            type="button" 
                            @click="isDetailModalMaximized = !isDetailModalMaximized" 
                            class="p-2 text-gray-400 hover:text-white rounded-xl hover:bg-white/10 transition-colors cursor-pointer flex items-center justify-center"
                            :title="isDetailModalMaximized ? 'Perkecil Ukuran Modal' : 'Perbesar Layar Penuh'"
                        >
                            <svg v-if="isDetailModalMaximized" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 14h6m0 0v6m0-6L3 21m17-7h-6m0 0v6m0-6l7 7m-7-17v6m0 0h6m-6 0L21 3M10 3v6m0 0H4m0 0L3 3" />
                            </svg>
                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                            </svg>
                        </button>
                        <button @click="closeDetailModal" class="p-2 text-gray-400 hover:text-white rounded-xl hover:bg-white/10 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Modal Body (Scrollable) -->
                <div class="p-6 overflow-y-auto space-y-6">
                    <!-- 1. Customer & Network Info Card -->
                    <div class="p-4 rounded-2xl bg-gradient-to-br from-gray-50 to-slate-50 border border-gray-200/80 shadow-2xs">
                        <div class="text-[11px] font-bold text-gray-400 uppercase tracking-wider mb-2">Informasi Pelanggan & Jaringan</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3 text-xs">
                            <div>
                                <span class="text-gray-500">Nama Pelanggan:</span>
                                <div class="font-bold text-gray-900 text-sm mt-0.5">{{ detailTicket?.customer?.name || '-' }}</div>
                                <div class="text-[11px] font-mono text-gray-500">{{ detailTicket?.customer?.customer_code }}</div>
                            </div>
                            <div>
                                <span class="text-gray-500">No. WhatsApp / HP:</span>
                                <div class="font-bold text-gray-900 mt-0.5 flex items-center gap-1.5">
                                    <span>{{ detailTicket?.customer?.phone || '-' }}</span>
                                    <a 
                                        v-if="detailTicket?.customer?.phone"
                                        :href="`https://wa.me/${detailTicket.customer.phone.replace(/^0/, '62').replace(/[^0-9]/g, '')}`" 
                                        target="_blank" 
                                        class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold hover:bg-emerald-200 transition-colors"
                                    >
                                        Chat WA ↗
                                    </a>
                                </div>
                            </div>
                            <div>
                                <span class="text-gray-500">ODP & Wilayah / Cabang:</span>
                                <div class="font-bold text-emerald-700 mt-0.5">
                                    {{ detailTicket?.customer?.ont?.odp?.name || '-' }} · {{ detailTicket?.area?.name || detailTicket?.customer?.area_model?.name || '-' }}
                                </div>
                            </div>
                            <div class="sm:col-span-2 md:col-span-3">
                                <span class="text-gray-500">Alamat Lengkap:</span>
                                <div class="font-medium text-gray-800 mt-0.5">{{ detailTicket?.customer?.address || '-' }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Waktu, Jadwal & Tim Teknisi -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="p-4 rounded-2xl bg-indigo-50/50 border border-indigo-100">
                            <div class="text-[11px] font-bold text-indigo-900 uppercase tracking-wider mb-2">Jadwal & Waktu Kerja</div>
                            <div class="space-y-1.5 text-xs">
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Tanggal Jadwal:</span>
                                    <span class="font-bold text-gray-900">{{ formatDate(detailTicket?.scheduled_date) }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Jam Jadwal:</span>
                                    <span class="font-bold text-gray-900">{{ detailTicket?.scheduled_time || 'Fleksibel' }}</span>
                                </div>
                                <div class="flex justify-between">
                                    <span class="text-gray-600">Waktu Pengerjaan:</span>
                                    <span class="font-bold text-emerald-700">{{ detailTicket?.start_time || '-' }} s/d {{ detailTicket?.end_time || '-' }}</span>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 rounded-2xl bg-slate-50 border border-gray-200">
                            <div class="text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Tim Teknisi yang Bertugas</div>
                            <div class="space-y-1 text-xs">
                                <div v-if="detailTicket?.lead_technician" class="text-gray-700">
                                    <span class="text-gray-500">Ka. Teknisi:</span> <b>{{ detailTicket.lead_technician.name }}</b>
                                </div>
                                <div class="text-gray-700">
                                    <span class="text-gray-500">Teknisi Lapangan:</span>
                                    <div v-if="detailTicket?.technicians && detailTicket.technicians.length > 0" class="flex flex-wrap gap-1 mt-1">
                                        <span v-for="tech in detailTicket.technicians" :key="tech.id" class="px-2 py-0.5 rounded-md bg-white border border-gray-200 text-gray-800 font-medium text-[11px]">
                                            👤 {{ tech.name }}
                                        </span>
                                    </div>
                                    <span v-else class="text-gray-400 italic">Belum ada teknisi di-assign</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Masalah, Instruksi & Tindakan Perbaikan -->
                    <div class="space-y-3">
                        <div class="p-4 rounded-2xl bg-amber-50/60 border border-amber-200">
                            <div class="text-[11px] font-bold text-amber-900 uppercase tracking-wider mb-1">Keluhan Gangguan & Instruksi</div>
                            <div class="text-xs text-amber-950 font-semibold">"{{ detailTicket?.reported_issue }}"</div>
                            <div v-if="detailTicket?.lead_notes" class="mt-2 text-xs text-amber-800 bg-white/70 p-2 rounded-xl border border-amber-200">
                                <span class="font-bold">Instruksi Ka. Teknisi:</span> {{ detailTicket.lead_notes }}
                            </div>
                        </div>

                        <div class="p-4 rounded-2xl bg-emerald-50/60 border border-emerald-200">
                            <div class="text-[11px] font-bold text-emerald-900 uppercase tracking-wider mb-1">Hasil Tindakan Perbaikan Lapangan</div>
                            <div class="text-xs text-emerald-950 font-bold whitespace-pre-line">{{ detailTicket?.action_taken || 'Belum dilaporkan' }}</div>
                            <div v-if="detailTicket?.resolution_notes" class="mt-2 text-xs text-emerald-800 bg-white/70 p-2 rounded-xl border border-emerald-200">
                                <span class="font-bold">Catatan Solusi:</span> {{ detailTicket.resolution_notes }}
                            </div>
                        </div>
                    </div>

                    <!-- 4. Redaman Optik (dBm) -->
                    <div class="p-4 rounded-2xl bg-white border border-gray-200 shadow-2xs space-y-3">
                        <div class="flex items-center justify-between flex-wrap gap-2">
                            <div class="text-[11px] font-bold text-gray-500 uppercase tracking-wider flex items-center gap-1.5">
                                <span>⚡</span> Pengukuran Redaman Optik (OPM)
                            </div>
                            <span v-if="detailTicket?.optical_power_after && getRxSignalBadge(detailTicket.optical_power_after)" :class="getRxSignalBadge(detailTicket.optical_power_after).class" class="text-[10px] font-bold px-2 py-0.5 rounded-full border">
                                {{ getRxSignalBadge(detailTicket.optical_power_after).text }}
                            </span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-blue-50/70 border border-blue-200/80 text-center">
                                <div class="text-[10px] text-blue-600 uppercase font-bold flex items-center justify-center gap-1">
                                    <span>📌</span> Redaman Awal Instalasi
                                </div>
                                <div class="text-lg font-mono font-bold text-blue-900 mt-1">
                                    {{ (detailTicket?.customer?.ont?.initial_rx_power || detailTicket?.customer?.ont?.rx_power) ? `${(detailTicket?.customer?.ont?.initial_rx_power || detailTicket?.customer?.ont?.rx_power)} dBm` : '-' }}
                                </div>
                                <div class="text-[9px] text-blue-600 mt-0.5">Standar Acuan PSB</div>
                            </div>
                            <div class="p-3 rounded-xl bg-rose-50/60 border border-rose-200 text-center">
                                <div class="text-[10px] text-rose-600 uppercase font-bold flex items-center justify-center gap-1">
                                    <span>⚠️</span> Saat Terjadi Gangguan
                                </div>
                                <div class="text-lg font-mono font-bold text-rose-800 mt-1">
                                    {{ detailTicket?.optical_power_before || '-' }} {{ detailTicket?.optical_power_before && !detailTicket.optical_power_before.includes('dBm') ? 'dBm' : '' }}
                                </div>
                                <div class="text-[9px] text-rose-500 mt-0.5">Kondisi Drop / Putus</div>
                            </div>
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-300 text-center shadow-2xs">
                                <div class="text-[10px] text-emerald-700 uppercase font-bold flex items-center justify-center gap-1">
                                    <span>✅</span> Hasil Akhir Penanganan
                                </div>
                                <div class="text-lg font-mono font-bold text-emerald-700 mt-1">
                                    {{ detailTicket?.optical_power_after || '-' }} {{ detailTicket?.optical_power_after && !detailTicket.optical_power_after.includes('dBm') ? 'dBm' : '' }}
                                </div>
                                <div class="text-[9px] text-emerald-600 font-semibold mt-0.5">✓ Update ke Data Pelanggan</div>
                            </div>
                        </div>
                    </div>

                    <!-- 5. Titik Koordinat Insiden (Tikor GPS Multi) -->
                    <div v-if="detailTicket?.incident_coordinates && detailTicket.incident_coordinates.length > 0" class="p-4 rounded-2xl bg-purple-50/50 border border-purple-200">
                        <div class="text-[11px] font-bold text-purple-900 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <span>📍</span> Titik Koordinat Insiden / Lokasi Perbaikan ({{ detailTicket.incident_coordinates.length }} Titik)
                        </div>
                        <div class="space-y-2">
                            <div v-for="(tikor, tIdx) in detailTicket.incident_coordinates" :key="'tikor-' + tIdx" class="p-2.5 rounded-xl bg-white border border-purple-100 flex items-center justify-between gap-2 text-xs">
                                <div>
                                    <div class="font-bold text-purple-950">{{ tikor.label || ('Titik #' + (tIdx + 1)) }}</div>
                                    <div class="font-mono text-[11px] text-gray-600">{{ tikor.latitude }}, {{ tikor.longitude }}</div>
                                    <div v-if="tikor.notes" class="text-[10px] text-gray-500 italic mt-0.5">"{{ tikor.notes }}"</div>
                                </div>
                                <a 
                                    :href="`https://www.google.com/maps?q=${tikor.latitude},${tikor.longitude}`" 
                                    target="_blank" 
                                    class="px-3 py-1 bg-purple-600 hover:bg-purple-700 text-white rounded-lg text-xs font-bold transition-colors shrink-0 flex items-center gap-1"
                                >
                                    <span>🗺️ Buka Maps</span>
                                </a>
                            </div>
                        </div>
                    </div>

                    <!-- 6. Bukti Foto Sebelum & Sesudah -->
                    <div class="p-4 rounded-2xl bg-gray-50 border border-gray-200">
                        <div class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Foto Dokumentasi Perbaikan</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <div class="text-[11px] font-bold text-gray-600 mb-1.5 flex items-center gap-1">
                                    <span>📸 Foto Sebelum Pengerjaan</span>
                                </div>
                                <div v-if="detailTicket?.photo_before" class="relative group rounded-xl overflow-hidden border border-gray-300 aspect-video bg-gray-900 cursor-pointer" @click="zoomPhotoUrl = `/storage/${detailTicket.photo_before}`">
                                    <img :src="`/storage/${detailTicket.photo_before}`" alt="Foto Sebelum" class="w-full h-full object-cover group-hover:scale-105 transition-transform" />
                                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs font-bold">
                                        🔍 Klik untuk perbesar
                                    </div>
                                </div>
                                <div v-else class="h-28 rounded-xl border border-dashed border-gray-300 flex items-center justify-center text-gray-400 text-xs italic bg-white">
                                    Tidak ada foto sebelum
                                </div>
                            </div>

                            <div>
                                <div class="text-[11px] font-bold text-emerald-700 mb-1.5 flex items-center gap-1">
                                    <span>📸 Foto Sesudah Pengerjaan</span>
                                </div>
                                <div v-if="detailTicket?.photo_after" class="relative group rounded-xl overflow-hidden border border-emerald-300 aspect-video bg-gray-900 cursor-pointer" @click="zoomPhotoUrl = `/storage/${detailTicket.photo_after}`">
                                    <img :src="`/storage/${detailTicket.photo_after}`" alt="Foto Sesudah" class="w-full h-full object-cover group-hover:scale-105 transition-transform" />
                                    <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center text-white text-xs font-bold">
                                        🔍 Klik untuk perbesar
                                    </div>
                                </div>
                                <div v-else class="h-28 rounded-xl border border-dashed border-gray-300 flex items-center justify-center text-gray-400 text-xs italic bg-white">
                                    Tidak ada foto sesudah
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 7. Rekonsiliasi Bekal Material -->
                    <div v-if="detailTicket?.materials && detailTicket.materials.length > 0" class="p-4 rounded-2xl bg-white border border-gray-200 shadow-2xs">
                        <div class="text-[11px] font-bold text-gray-500 uppercase tracking-wider mb-2">Rincian Bekal Material Diberikan vs Terpakai vs Sisa</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-gray-50 border-b text-[10px] uppercase text-gray-500 font-bold">
                                    <tr>
                                        <th class="p-2">Material</th>
                                        <th class="p-2 text-center">Bawa</th>
                                        <th class="p-2 text-center">Terpakai</th>
                                        <th class="p-2 text-center">Sisa (Retur)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    <tr v-for="m in detailTicket.materials" :key="m.id">
                                        <td class="p-2 font-medium text-gray-900">{{ m.material?.name || '-' }}</td>
                                        <td class="p-2 text-center font-bold text-gray-700">{{ parseFloat(m.quantity_prepared) }} {{ m.unit || m.material?.unit }}</td>
                                        <td class="p-2 text-center font-bold text-emerald-600">{{ parseFloat(m.quantity_used || 0) }} {{ m.unit || m.material?.unit }}</td>
                                        <td class="p-2 text-center font-bold text-blue-700 font-mono">
                                            {{ parseFloat(m.quantity_returned || 0) > 0 ? ('+' + parseFloat(m.quantity_returned) + ' ' + (m.unit || m.material?.unit)) : '-' }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 8. Material Bekas Bongkaran (Dismantle) -->
                    <div v-if="detailTicket?.dismantled_materials && detailTicket.dismantled_materials.length > 0" class="p-4 rounded-2xl bg-amber-50/50 border border-amber-200">
                        <div class="text-[11px] font-bold text-amber-900 uppercase tracking-wider mb-2 flex items-center gap-1.5">
                            <span>📦</span> Material Bekas / Copotan yang Diserahterimakan ({{ detailTicket.dismantled_materials.length }} Item)
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-amber-100/60 border-b border-amber-200 text-[10px] uppercase text-amber-900 font-bold">
                                    <tr>
                                        <th class="p-2">Nama Material Bekas</th>
                                        <th class="p-2 text-center">Qty</th>
                                        <th class="p-2">Kondisi</th>
                                        <th class="p-2 text-center">Status Serah Terima</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-amber-100">
                                    <tr v-for="d in detailTicket.dismantled_materials" :key="d.id">
                                        <td class="p-2 font-bold text-amber-950">{{ d.item_name }}</td>
                                        <td class="p-2 text-center font-bold">{{ parseFloat(d.quantity) }} {{ d.unit }}</td>
                                        <td class="p-2">
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold" :class="d.condition === 'rusak_scrap' ? 'bg-red-100 text-red-800' : 'bg-emerald-100 text-emerald-800'">
                                                {{ d.condition }}
                                            </span>
                                        </td>
                                        <td class="p-2 text-center">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="d.handover_status === 'received' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'">
                                                {{ d.handover_status === 'received' ? '✅ Diterima Gudang' : '⏳ Menunggu Serah Terima' }}
                                            </span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- 9. Info Pergantian ONT -->
                    <div v-if="detailTicket?.ont_replacement_status && detailTicket.ont_replacement_status !== 'none'" class="p-4 rounded-2xl bg-teal-50 border border-teal-200">
                        <div class="text-[11px] font-bold text-teal-900 uppercase tracking-wider mb-2">Informasi Pergantian Modem ONT</div>
                        <div class="text-xs space-y-1">
                            <div class="flex justify-between">
                                <span class="text-gray-600">Status Penggantian:</span>
                                <span class="font-bold text-teal-900 uppercase">{{ detailTicket.ont_replacement_status }}</span>
                            </div>
                            <div v-if="detailTicket.old_ont" class="flex justify-between">
                                <span class="text-gray-600">ONT Lama:</span>
                                <span class="font-mono text-gray-700">{{ detailTicket.old_ont.serial_number }} ({{ detailTicket.old_ont.brand }} {{ detailTicket.old_ont.model }})</span>
                            </div>
                            <div v-if="detailTicket.prepared_ont" class="flex justify-between">
                                <span class="text-gray-600">ONT Baru:</span>
                                <span class="font-mono font-bold text-emerald-700">{{ detailTicket.prepared_ont.serial_number }} ({{ detailTicket.prepared_ont.brand }} {{ detailTicket.prepared_ont.model }})</span>
                            </div>
                            <div v-if="detailTicket.ont_replacement_notes" class="mt-1 text-[11px] text-teal-800 italic">
                                "{{ detailTicket.ont_replacement_notes }}"
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="px-6 py-3.5 bg-gray-50 border-t border-gray-200 flex items-center justify-between shrink-0">
                    <a :href="`/pgk/${detailTicket?.id}/print`" target="_blank" class="px-4 py-2 bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Cetak SPK / Berita Acara</span>
                    </a>

                    <div class="flex items-center gap-2">
                        <button 
                            v-if="detailTicket?.status !== 'completed' && can('pgk_btn_report')"
                            @click="closeDetailModal(); openReportModal(detailTicket)"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-500/20 transition-all flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            <span>Input Laporan</span>
                        </button>
                        <button 
                            v-else-if="detailTicket?.status === 'completed' && can('pgk_manage')"
                            @click="closeDetailModal(); openReportModal(detailTicket)"
                            class="px-4 py-2 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            <span>Revisi Laporan</span>
                        </button>
                        <button @click="closeDetailModal" class="px-4 py-2 bg-gray-200 hover:bg-gray-300 text-gray-700 rounded-xl text-xs font-bold cursor-pointer">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lightbox Zoom Image Modal -->
        <div v-if="zoomPhotoUrl" class="fixed inset-0 z-60 bg-black/90 backdrop-blur-md flex items-center justify-center p-4 cursor-pointer" @click="zoomPhotoUrl = null">
            <div class="relative max-w-4xl max-h-[90vh]">
                <img :src="zoomPhotoUrl" alt="Zoom Foto" class="max-w-full max-h-[85vh] rounded-2xl object-contain shadow-2xl" />
                <button @click.stop="zoomPhotoUrl = null" class="absolute -top-10 right-0 text-white text-sm font-bold bg-white/20 hover:bg-white/30 px-3 py-1 rounded-full cursor-pointer">
                    ✕ Tutup
                </button>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/Composables/usePermission';

const { can } = usePermission();

const props = defineProps({
    tickets: Object,
    areas: Array,
    materials: {
        type: Array,
        default: () => []
    },
    availableOnts: {
        type: Array,
        default: () => []
    },
    counts: {
        type: Object,
        default: () => ({
            total: 0,
            scheduled: 0,
            in_progress: 0,
            completed: 0,
            with_replacement: 0,
        })
    },
    filters: Object,
});

const search = ref(props.filters?.search || '');
const filterArea = ref(props.filters?.area_id || '');
const filterStatus = ref(props.filters?.status || '');
const filterPriority = ref(props.filters?.priority || '');
const filterPeriod = ref(props.filters?.period || '');
const filterStartDate = ref(props.filters?.start_date || '');
const filterEndDate = ref(props.filters?.end_date || '');
const filterReplacement = ref(props.filters?.has_replacement || '');

// Selection & Bulk Action State
const selectedIds = ref([]);
const isAllSelected = computed(() => {
    if (!props.tickets?.data?.length) return false;
    return props.tickets.data.every(t => selectedIds.value.includes(t.id));
});

const toggleSelectAll = () => {
    if (isAllSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = props.tickets.data.map(t => t.id);
    }
};

const toggleSelectRow = (id) => {
    const idx = selectedIds.value.indexOf(id);
    if (idx > -1) {
        selectedIds.value.splice(idx, 1);
    } else {
        selectedIds.value.push(id);
    }
};

const clearSelection = () => {
    selectedIds.value = [];
};

// View Detail Modal State
const showDetailModal = ref(false);
const isDetailModalMaximized = ref(false);
const detailTicket = ref(null);
const zoomPhotoUrl = ref(null);

const openDetailModal = (ticket) => {
    detailTicket.value = ticket;
    isDetailModalMaximized.value = false;
    showDetailModal.value = true;
};

const closeDetailModal = () => {
    showDetailModal.value = false;
    isDetailModalMaximized.value = false;
    detailTicket.value = null;
};

const showReportModal = ref(false);
const isReportModalMaximized = ref(false);
const selectedTicket = ref(null);
const hasSavedDraft = ref(false);
const activeReportTab = ref('tindakan');
const showCustomerDetail = ref(false);

const goToNextTab = () => {
    if (activeReportTab.value === 'tindakan') {
        if (!reportForm.action_taken || !reportForm.action_taken.trim()) {
            alert('Mohon isi Tindakan Perbaikan Lapangan terlebih dahulu!');
            return;
        }
        activeReportTab.value = 'material';
    } else if (activeReportTab.value === 'material') {
        activeReportTab.value = 'selesai';
    }
};

const goToPrevTab = () => {
    if (activeReportTab.value === 'selesai') {
        activeReportTab.value = 'material';
    } else if (activeReportTab.value === 'material') {
        activeReportTab.value = 'tindakan';
    }
};

// Timer & Stopwatch State
const startedAt = ref(null);
const elapsedSeconds = ref(0);
const isWorking = ref(false);
let timerInterval = null;

// Permintaan Tambahan Material ke Ka. Teknisi State
const isRequestFormOpen = ref(false);
const materialRequestForm = useForm({
    items: [
        { item_name: '', quantity: 1, unit: 'meter' }
    ],
    notes: '',
});

const addRequestItem = (name = '', quantity = 1, unit = 'pcs') => {
    materialRequestForm.items.push({
        item_name: name,
        quantity: quantity,
        unit: unit,
    });
};

const removeRequestItem = (index) => {
    if (materialRequestForm.items.length > 1) {
        materialRequestForm.items.splice(index, 1);
    } else {
        materialRequestForm.items[0].item_name = '';
        materialRequestForm.items[0].quantity = 1;
        materialRequestForm.items[0].unit = 'meter';
    }
};

const validRequestItemsCount = computed(() => {
    return materialRequestForm.items.filter(i => i.item_name && i.item_name.trim() && parseFloat(i.quantity) > 0).length;
});

// Quick suggestion chips pintar untuk teknisi lapangan
const quickMaterialChips = [
    { name: 'Kabel Dropcore 1 Core', unit: 'meter', defaultQty: 30 },
    { name: 'Fast Connector SC-UPC', unit: 'pcs', defaultQty: 2 },
    { name: 'Patchcord SC-UPC 3m', unit: 'pcs', defaultQty: 1 },
    { name: 'Klem Buaya / S-Clamp', unit: 'pcs', defaultQty: 4 },
    { name: 'Protection Sleeve', unit: 'pcs', defaultQty: 2 },
    { name: 'Roset Optik 1 Core', unit: 'pcs', defaultQty: 1 },
    { name: 'Adapter SC-UPC', unit: 'pcs', defaultQty: 1 },
    { name: 'Isolasi Listrik Hitam', unit: 'pcs', defaultQty: 1 },
];

const quickReasonChips = [
    'Dropcore putus tertimpa dahan pohon',
    'Redaman dropcore tinggi / tekukan kabel parah',
    'Kurang panjang tarikan dropcore dari tiang ODP',
    'Konektor patah / pecah di lokasi pelanggan',
    'Aksesoris clamp tiang lepas / rusak',
];

const applyQuickMaterialChip = (chip) => {
    const emptyItem = materialRequestForm.items.find(i => !i.item_name || !i.item_name.trim());
    if (emptyItem) {
        emptyItem.item_name = chip.name;
        emptyItem.unit = chip.unit;
        emptyItem.quantity = chip.defaultQty;
    } else {
        addRequestItem(chip.name, chip.defaultQty, chip.unit);
    }
};

const applyQuickReasonChip = (reason) => {
    if (materialRequestForm.notes) {
        materialRequestForm.notes = materialRequestForm.notes + ' - ' + reason;
    } else {
        materialRequestForm.notes = reason;
    }
};

// Permintaan Pergantian ONT ke Ka. Teknisi State
const isOntRequestFormOpen = ref(false);
const ontRequestForm = useForm({
    requested_ont_notes: '',
});

// ── Multi-Tikor State & Logika ─────────────────────────────────
const incidentCoordinates = ref([]);
const isFetchingGps = ref(false);
const gpsStatusMessage = ref('');

const quickTikorChips = [
    { label: 'Titik Kabel Putus / Terjepit', category: 'incident_point' },
    { label: 'Titik ODP', category: 'odp_point' },
    { label: 'Tiang Distribusi / Pole', category: 'pole_point' },
    { label: 'Rumah Pelanggan', category: 'customer_point' },
    { label: 'Titik Joint Closure / Splicing', category: 'closure_point' },
];

const addIncidentCoordinate = (label = 'Titik Insiden Baru', category = 'incident_point', lat = '', lng = '', notes = '') => {
    incidentCoordinates.value.push({
        id: Date.now() + Math.random(),
        label,
        category,
        latitude: lat,
        longitude: lng,
        address_reference: '',
        notes
    });
    saveDraft();
};

const removeIncidentCoordinate = (index) => {
    incidentCoordinates.value.splice(index, 1);
    saveDraft();
};

const getCurrentGpsLocation = (targetCoord = null) => {
    if (!navigator.geolocation) {
        alert('Perangkat Anda tidak mendukung fitur GPS Geolocation.');
        return;
    }
    isFetchingGps.value = true;
    gpsStatusMessage.value = 'Mendeteksi titik koordinat satelit GPS...';
    
    navigator.geolocation.getCurrentPosition(
        (pos) => {
            const lat = parseFloat(pos.coords.latitude.toFixed(7));
            const lng = parseFloat(pos.coords.longitude.toFixed(7));
            const acc = Math.round(pos.coords.accuracy);
            isFetchingGps.value = false;
            gpsStatusMessage.value = `✓ GPS Berhasil: ${lat}, ${lng} (Akurasi ±${acc}m)`;
            
            if (targetCoord) {
                targetCoord.latitude = lat;
                targetCoord.longitude = lng;
                if (!targetCoord.notes) targetCoord.notes = `Akurasi GPS: ±${acc}m`;
            } else {
                addIncidentCoordinate('Titik Insiden Lapangan', 'incident_point', lat, lng, `Akurasi GPS: ±${acc}m`);
            }
            saveDraft();
        },
        (err) => {
            isFetchingGps.value = false;
            gpsStatusMessage.value = 'Gagal mengambil GPS: ' + err.message;
            alert('Gagal mengambil titik koordinat GPS: ' + err.message);
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
};

// ── Material Terpasang & Pergantian Bekas State & Logika ────────
const materialReplacements = ref([]);
const isAddInstalledMatModalOpen = ref(false);
const newInstalledMatForm = useForm({
    item_name: '',
    quantity: 1,
    unit: 'pcs',
    serial_number: '',
    notes: ''
});

const activeCustomerMaterials = computed(() => {
    const list = selectedTicket.value?.customer?.active_installed_materials || selectedTicket.value?.customer?.activeInstalledMaterials;
    let items = [];
    if (Array.isArray(list) && list.length > 0) {
        items = [...list];
    } else {
        items = [
            {
                id: 'fallback-dropcore',
                item_name: 'Kabel Dropcore 1 Core',
                quantity: 150,
                unit: 'meter',
                status: 'installed',
                notes: 'Kabel dropcore tarikan instalasi awal'
            },
            {
                id: 'fallback-fc',
                item_name: 'Fast Connector SC/UPC',
                quantity: 2,
                unit: 'pcs',
                status: 'installed',
                notes: 'Konektor optik ujung ODP & Roset'
            },
            {
                id: 'fallback-roset',
                item_name: 'Roset Optik 1 Core',
                quantity: 1,
                unit: 'pcs',
                status: 'installed',
                notes: 'Roset terminasi indoor dinding'
            },
            {
                id: 'fallback-patchcord',
                item_name: 'Patchcord SC-SC 3M',
                quantity: 1,
                unit: 'pcs',
                status: 'installed',
                notes: 'Kabel jumper roset ke modem ONT'
            }
        ];
    }

    // Pastikan ONT pelanggan tercantum di Material Terpasang
    const hasOnt = items.some(item => {
        const name = (item.item_name || '').toLowerCase();
        return name.includes('ont') || name.includes('modem');
    });

    if (!hasOnt && selectedTicket.value?.customer?.ont) {
        const ont = selectedTicket.value.customer.ont;
        const ontName = `ONT ${ont.brand || ''} ${ont.model || ''}`.trim() || 'Modem ONT Standar';
        items.push({
            id: 'cust-ont-' + ont.id,
            item_name: ontName,
            quantity: 1,
            unit: 'unit',
            serial_number: ont.serial_number,
            status: 'installed',
            notes: `Modem ONT aktif pelanggan (SN: ${ont.serial_number || '-'})`
        });
    }

    return items;
});

const quickActionTemplates = [
    'Splicing ulang core putus di tiang / roset',
    'Rapikan lekukan kabel dropcore & splicing ulang',
    'Splicing ulang di terminal ODP',
    'Perbaikan sambungan kabel indoor & roset',
    'Pembersihan patchcord & konektor adapter optik',
    'Ganti user & password login PPPoE baru di ONT pelanggan',
];

const appendActionTemplate = (text) => {
    if (!reportForm.action_taken || !reportForm.action_taken.trim()) {
        reportForm.action_taken = text;
    } else {
        reportForm.action_taken += ', ' + text.toLowerCase();
    }
    saveDraft();
};

const quickDamageChips = [
    'Kabel Putus / Terlindas Truk',
    'Redaman Drop / Klosur Banjir',
    'Konektor Pecah / Loss Tinggi',
    'Tergigit Hama Tikus / Terjepit',
    'Penggantian Jalur / Sambung Ulang'
];

// ── Helper Deteksi Kategori & Satuan Cerdas Material ───────────────────
const getMaterialCategory = (item) => {
    if (!item) return '';
    // 1. Dari property langsung jika ada
    if (item.category && String(item.category).trim()) return String(item.category).trim();
    if (item.material?.category && String(item.material.category).trim()) return String(item.material.category).trim();

    // 2. Lookup di master props.materials jika ada material_id
    const matId = item.material_id || item.id;
    if (matId && Array.isArray(props.materials)) {
        const found = props.materials.find(m => m.id == matId);
        if (found?.category && String(found.category).trim()) return String(found.category).trim();
    }

    // 3. Smart deduction dari nama jika kolom kategori belum terisi
    const name = (item.item_name || item.name || '').toLowerCase();
    if (name.includes('frecon') || name.includes('precon') || name.includes('dropcore') || name.includes('kabel') || name.includes('patchcord') || name.includes('pigtail')) {
        return 'Kabel';
    }
    if (name.includes('fast connector') || name.includes('frecon connector') || name.includes('konektor') || name.includes('adapter') || name.includes('soc') || name.includes('sc/upc') || name.includes('sc/apc')) {
        return 'Konektor';
    }
    if (name.includes('ont') || name.includes('modem') || name.includes('router') || name.includes('onu')) {
        return 'ONT';
    }
    if (name.includes('roset') || name.includes('s-clamp') || name.includes('klem') || name.includes('protection sleeve') || name.includes('isolas')) {
        return 'Aksesoris';
    }
    return '';
};

const getMaterialUnit = (item) => {
    if (!item) return '';
    if (item.unit && String(item.unit).trim()) return String(item.unit).toLowerCase().trim();
    if (item.material?.unit && String(item.material.unit).trim()) return String(item.material.unit).toLowerCase().trim();
    const matId = item.material_id || item.id;
    if (matId && Array.isArray(props.materials)) {
        const found = props.materials.find(m => m.id == matId);
        if (found?.unit && String(found.unit).trim()) return String(found.unit).toLowerCase().trim();
    }
    const cat = getMaterialCategory(item).toLowerCase();
    if (cat === 'kabel') return 'meter';
    if (cat === 'ont') return 'unit';
    return 'pcs';
};

const findMatchingPreparedMaterial = (rep) => {
    if (!rep || !reportForm.materials || reportForm.materials.length === 0) return null;

    // 1. Direct match by material_id
    if (rep.material_id) {
        const directMatch = reportForm.materials.find(m => m.material_id == rep.material_id);
        if (directMatch) return directMatch;
    }

    const repCat = getMaterialCategory(rep);
    const repUnit = getMaterialUnit(rep);
    const repNameLower = (rep.item_name || rep.name || '').toLowerCase();

    // 2. Deteksi Cerdas Berdasarkan Sistem Kategori & Satuan (misal Kategori 'Kabel' & Satuan 'meter')
    if (repCat) {
        const categoryMatches = reportForm.materials.filter(m => {
            const mCat = getMaterialCategory(m);
            if (!mCat || mCat.toLowerCase() !== repCat.toLowerCase()) return false;

            const mUnit = getMaterialUnit(m);
            // Validasi kesesuaian satuan agar tidak salah pasang (contoh Kabel meter vs Kabel meter)
            if (repUnit && mUnit && repUnit !== mUnit) {
                const isBothCableUnit = (repUnit === 'meter' || repUnit === 'rol') && (mUnit === 'meter' || mUnit === 'rol');
                if (!isBothCableUnit) return false;
            }
            return true;
        });

        if (categoryMatches.length === 1) {
            return categoryMatches[0];
        }

        // Jika ada lebih dari 1 bekal dalam kategori yang sama (cth ada Kabel FO 1 Core & Kabel FO 2 Core),
        // pilih yang paling spesifik / mirip namanya
        if (categoryMatches.length > 1) {
            const bestSubMatch = categoryMatches.find(m => {
                const mName = (m.name || '').toLowerCase();
                return mName.includes(repNameLower) || repNameLower.includes(mName);
            });
            return bestSubMatch || categoryMatches[0];
        }
    }

    // 3. Fallback Keyword Match (dropcore, frecon, precon, fast connector, dll.)
    const keywords = ['dropcore', 'frecon', 'precon', 'fast connector', 'patchcord', 'roset', 'ont', 'modem', 'adapter', 'klem', 's-clamp', 'protection sleeve'];
    for (const kw of keywords) {
        if (repNameLower.includes(kw)) {
            const found = reportForm.materials.find(m => (m.name || '').toLowerCase().includes(kw));
            if (found) return found;
        }
    }

    // 4. Fallback match kata pertama (min 3 huruf, abaikan kata generik 'kabel', 'unit', 'set')
    const firstWord = repNameLower.split(' ')[0];
    if (firstWord && firstWord.length >= 3 && !['kabel', 'unit', 'set'].includes(firstWord.toLowerCase())) {
        const found = reportForm.materials.find(m => (m.name || '').toLowerCase().includes(firstWord.toLowerCase()));
        if (found) return found;
    }

    return null;
};

const initReplacementForInstalledMaterial = (installedItem) => {
    const existing = materialReplacements.value.find(r => r.installed_material_id === installedItem.id);
    if (existing) return;

    const name = (installedItem.item_name || '').toLowerCase();
    const isOnt = name.includes('ont') || name.includes('modem') || getMaterialCategory(installedItem) === 'ONT';

    // Cek kecocokan otomatis dengan bekal di Bagian A (menggunakan kategori & satuan cerdas)
    const dummyRep = { 
        item_name: installedItem.item_name, 
        material_id: installedItem.material_id || null,
        material: installedItem.material || null,
        category: getMaterialCategory(installedItem),
        unit: getMaterialUnit(installedItem)
    };
    const matched = findMatchingPreparedMaterial(dummyRep);

    // Jika ada di bekal dan kuantitas terpakai masih 0, otomatis sinkronkan terpakai
    if (matched && (!matched.quantity_used || parseFloat(matched.quantity_used) === 0)) {
        const qtyToUse = Math.min(parseFloat(matched.quantity_prepared) || 0, parseFloat(installedItem.quantity) || 0);
        if (qtyToUse > 0) {
            matched.quantity_used = qtyToUse;
            calculateReturned(matched);
        }
    }

    materialReplacements.value.push({
        installed_material_id: installedItem.id,
        item_name: installedItem.item_name,
        serial_number: installedItem.serial_number || '',
        material_id: installedItem.material_id || null,
        category: getMaterialCategory(installedItem),
        replacement_type: 'full',
        total_installed_qty: parseFloat(installedItem.quantity) || 1,
        quantity: parseFloat(installedItem.quantity) || 1,
        unit: installedItem.unit || (isOnt ? 'unit' : 'pcs'),
        condition: 'rusak_scrap',
        damage_reason: isOnt ? 'ONT / Modem kendala fisik/mati/rusak di lokasi pelanggan' : 'Kabel / material putus atau rusak di lapangan',
        replacement_material_id: matched ? matched.material_id : (installedItem.material_id || null),
        replacement_quantity: matched && parseFloat(matched.quantity_used) > 0 ? parseFloat(matched.quantity_used) : parseFloat(installedItem.quantity),
    });
    saveDraft();
};

const removeReplacement = (index) => {
    materialReplacements.value.splice(index, 1);
    saveDraft();
};

const syncReplacementToPrepared = (rep, matched) => {
    if (!matched) return;
    rep.replacement_material_id = matched.material_id;
    // Set kuantitas terpakai pada bekal agar sesuai dengan yang dibongkar/diganti
    const qtyToUse = Math.min(parseFloat(matched.quantity_prepared) || 0, parseFloat(rep.quantity) || 0);
    matched.quantity_used = qtyToUse;
    rep.replacement_quantity = qtyToUse;
    calculateReturned(matched);
    saveDraft();
};

const openEmergencyRequestForReplacement = (rep) => {
    isRequestFormOpen.value = true;
    const emptyItem = materialRequestForm.items.find(i => !i.item_name || !i.item_name.trim());
    if (emptyItem) {
        emptyItem.item_name = rep.item_name;
        emptyItem.quantity = parseFloat(rep.quantity) || 1;
        emptyItem.unit = rep.unit || 'pcs';
    } else {
        addRequestItem(rep.item_name, parseFloat(rep.quantity) || 1, rep.unit || 'pcs');
    }
    if (!materialRequestForm.notes) {
        materialRequestForm.notes = `Kebutuhan mendesak pergantian material rusak (${rep.item_name}) di lokasi pelanggan`;
    }
    saveDraft();
};

const saveNewInstalledMaterial = () => {
    if (!selectedTicket.value || !newInstalledMatForm.item_name) return;



    newInstalledMatForm.post(`/pgk/${selectedTicket.value.id}/installed-materials`, {
        preserveScroll: true,
        onSuccess: () => {
            newInstalledMatForm.reset();
            isAddInstalledMatModalOpen.value = false;
            const fresh = props.tickets?.data?.find(t => t.id === selectedTicket.value?.id);
            if (fresh) {
                selectedTicket.value = fresh;
            }
        }
    });
};

// Photo Previews
const photoBeforePreview = ref(null);
const photoAfterPreview = ref(null);

const reportForm = useForm({
    action_taken: '',
    optical_power_before: '',
    optical_power_after: '',
    start_time: '',
    end_time: '',
    resolution_notes: '',
    photo_before: null,
    photo_after: null,
    update_wifi: false,
    new_wifi_ssid: '',
    new_wifi_password: '',
    ont_replacement_action: 'installed',
    ont_replacement_notes: '',
    old_ont_brand: '',
    old_ont_model: '',
    old_ont_serial_number: '',
    old_ont_condition: 'rusak_scrap',
    materials: [],
});

const applyFilters = (overrides = {}) => {
    const params = {
        search: overrides.search !== undefined ? overrides.search : search.value,
        area_id: overrides.area_id !== undefined ? overrides.area_id : filterArea.value,
        status: overrides.status !== undefined ? overrides.status : filterStatus.value,
        priority: overrides.priority !== undefined ? overrides.priority : filterPriority.value,
        period: overrides.period !== undefined ? overrides.period : filterPeriod.value,
        start_date: overrides.start_date !== undefined ? overrides.start_date : filterStartDate.value,
        end_date: overrides.end_date !== undefined ? overrides.end_date : filterEndDate.value,
        has_replacement: overrides.has_replacement !== undefined ? overrides.has_replacement : filterReplacement.value,
    };
    Object.keys(params).forEach(key => {
        if (!params[key] || params[key] === 'all') delete params[key];
    });
    router.get('/pgk/laporan', params, { preserveState: true, replace: true });
};

const resetFilters = () => {
    search.value = '';
    filterArea.value = '';
    filterStatus.value = '';
    filterPriority.value = '';
    filterPeriod.value = '';
    filterStartDate.value = '';
    filterEndDate.value = '';
    filterReplacement.value = '';
    router.get('/pgk/laporan', {}, { preserveState: true, replace: true });
};

const filterByCard = (type) => {
    if (type === 'all') {
        filterStatus.value = '';
        filterReplacement.value = '';
        applyFilters({ status: '', has_replacement: '' });
    } else if (type === 'scheduled') {
        filterStatus.value = 'scheduled';
        applyFilters({ status: 'scheduled' });
    } else if (type === 'in_progress') {
        filterStatus.value = 'in_progress';
        applyFilters({ status: 'in_progress' });
    } else if (type === 'completed') {
        filterStatus.value = 'completed';
        applyFilters({ status: 'completed' });
    } else if (type === 'replacement') {
        filterReplacement.value = 'yes';
        applyFilters({ has_replacement: 'yes' });
    }
};

const deleteTicket = (ticket) => {
    if (!confirm(`Hapus permanen tiket PGK #${ticket.ticket_number} (${ticket.customer?.name || 'Pelanggan'})? Tindakan ini tidak dapat dibatalkan.`)) {
        return;
    }
    router.delete(`/pgk/${ticket.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = selectedIds.value.filter(id => id !== ticket.id);
        }
    });
};

const bulkDeleteSelected = () => {
    if (selectedIds.value.length === 0) return;
    if (!confirm(`Hapus permanen ${selectedIds.value.length} tiket PGK yang dipilih? Seluruh foto dan riwayat tindakan akan ikut terhapus.`)) {
        return;
    }
    router.post('/pgk/bulk-destroy', {
        ids: selectedIds.value
    }, {
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        }
    });
};

const bulkDeleteAllFiltered = () => {
    const totalCount = props.counts?.total || 0;
    if (!confirm(`PERINGATAN PENGHAPUSAN MASSAL!\n\nAnda akan menghapus SEMUA tiket PGK yang sesuai dengan filter aktif saat ini (${totalCount} data) secara permanen.\n\nApakah Anda benar-benar yakin ingin melanjutkan?`)) {
        return;
    }
    const secondConfirm = prompt('Ketik "HAPUS SEMUA" untuk konfirmasi penghapusan:');
    if (secondConfirm !== 'HAPUS SEMUA') {
        alert('Penghapusan massal dibatalkan.');
        return;
    }
    router.post('/pgk/bulk-destroy', {
        delete_all: true,
        search: search.value,
        area_id: filterArea.value,
        status: filterStatus.value,
        priority: filterPriority.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            selectedIds.value = [];
        }
    });
};

// ── Live Timer Logic ───────────────────────────────────────────
const startLiveTimer = () => {
    stopLiveTimer();
    updateElapsed();
    timerInterval = setInterval(() => {
        updateElapsed();
    }, 1000);
};

const stopLiveTimer = () => {
    if (timerInterval) {
        clearInterval(timerInterval);
        timerInterval = null;
    }
};

const updateElapsed = () => {
    if (startedAt.value) {
        const diff = Math.floor((Date.now() - startedAt.value) / 1000);
        elapsedSeconds.value = Math.max(0, diff);
    }
};

const formatSecondsToClock = (totalSec) => {
    if (!totalSec || totalSec < 0) totalSec = 0;
    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    const seconds = totalSec % 60;
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(hours)}:${pad(minutes)}:${pad(seconds)}`;
};

const calculatedDurationText = computed(() => {
    if (!reportForm.start_time) return 'Belum dimulai';
    if (!reportForm.end_time) {
        if (isWorking.value) {
            return `${formatSecondsToClock(elapsedSeconds.value)} (Sedang berjalan)`;
        }
        return 'Sedang berjalan';
    }

    try {
        const [sh, sm] = reportForm.start_time.split(':').map(Number);
        const [eh, em] = reportForm.end_time.split(':').map(Number);
        let diffMinutes = (eh * 60 + em) - (sh * 60 + sm);
        if (diffMinutes < 0) diffMinutes += 24 * 60; // Cross midnight
        const hours = Math.floor(diffMinutes / 60);
        const mins = diffMinutes % 60;
        if (hours > 0) {
            return `${hours} Jam ${mins} Menit`;
        }
        return `${mins} Menit`;
    } catch (e) {
        return '-';
    }
});

const startWork = () => {
    const now = new Date();
    const hrs = String(now.getHours()).padStart(2, '0');
    const mins = String(now.getMinutes()).padStart(2, '0');
    reportForm.start_time = `${hrs}:${mins}`;
    
    // Reset end_time when starting/restarting
    reportForm.end_time = '';
    
    startedAt.value = Date.now();
    isWorking.value = true;
    startLiveTimer();
    saveDraft();
};

const finishWork = () => {
    const now = new Date();
    const hrs = String(now.getHours()).padStart(2, '0');
    const mins = String(now.getMinutes()).padStart(2, '0');
    reportForm.end_time = `${hrs}:${mins}`;
    
    isWorking.value = false;
    stopLiveTimer();
    saveDraft();
};

// ── Draft Persistence (localStorage) ───────────────────────────
const getDraftKey = (ticketId) => `pgk_report_draft_${ticketId}`;

const saveDraft = () => {
    if (!selectedTicket.value) return;
    try {
        const draft = {
            ticket_id: selectedTicket.value.id,
            action_taken: reportForm.action_taken,
            optical_power_before: reportForm.optical_power_before,
            optical_power_after: reportForm.optical_power_after,
            start_time: reportForm.start_time,
            end_time: reportForm.end_time,
            resolution_notes: reportForm.resolution_notes,
            update_wifi: reportForm.update_wifi,
            new_wifi_ssid: reportForm.new_wifi_ssid,
            new_wifi_password: reportForm.new_wifi_password,
            ont_replacement_action: reportForm.ont_replacement_action,
            ont_replacement_notes: reportForm.ont_replacement_notes,
            old_ont_brand: reportForm.old_ont_brand,
            old_ont_model: reportForm.old_ont_model,
            old_ont_serial_number: reportForm.old_ont_serial_number,
            old_ont_condition: reportForm.old_ont_condition,
            started_at: startedAt.value,
            is_working: isWorking.value,
            materials: reportForm.materials.map(m => ({
                pgk_material_id: m.pgk_material_id,
                material_id: m.material_id,
                name: m.name,
                unit: m.unit,
                quantity_prepared: m.quantity_prepared,
                quantity_used: m.quantity_used,
                quantity_returned: m.quantity_returned,
            })),
            incident_coordinates: incidentCoordinates.value,
            material_replacements: materialReplacements.value,
            active_tab: activeReportTab.value,
            saved_at: new Date().toISOString(),
        };
        localStorage.setItem(getDraftKey(selectedTicket.value.id), JSON.stringify(draft));
        hasSavedDraft.value = true;
    } catch (e) {
        console.error('Gagal menyimpan draft:', e);
    }
};

const clearDraft = () => {
    if (!selectedTicket.value) return;
    if (confirm('Apakah Anda yakin ingin membuang draft tersimpan dan memuat ulang data awal tiket?')) {
        localStorage.removeItem(getDraftKey(selectedTicket.value.id));
        hasSavedDraft.value = false;
        openReportModal(selectedTicket.value, true);
    }
};

// ── Modal Actions & Initialization ──────────────────────────────
const openReportModal = (ticket, ignoreDraft = false) => {
    selectedTicket.value = ticket;
    stopLiveTimer();
    reportForm.reset();
    hasSavedDraft.value = false;
    photoBeforePreview.value = ticket.photo_before ? `/storage/${ticket.photo_before}` : null;
    photoAfterPreview.value = ticket.photo_after ? `/storage/${ticket.photo_after}` : null;

    const draftKey = getDraftKey(ticket.id);
    const savedDraftRaw = !ignoreDraft ? localStorage.getItem(draftKey) : null;
    let draftLoaded = false;

    if (savedDraftRaw) {
        try {
            const draft = JSON.parse(savedDraftRaw);
            reportForm.action_taken = draft.action_taken || '';
            reportForm.optical_power_before = draft.optical_power_before || '';
            reportForm.optical_power_after = draft.optical_power_after || '';
            reportForm.start_time = draft.start_time || '';
            reportForm.end_time = draft.end_time || '';
            reportForm.resolution_notes = draft.resolution_notes || '';
            reportForm.update_wifi = draft.update_wifi ?? (ticket.category === 'WiFi / Sinyal Lemah');
            reportForm.new_wifi_ssid = draft.new_wifi_ssid ?? (ticket.customer?.ont?.wifi_ssid || ticket.customer?.wifi_ssid || '');
            reportForm.new_wifi_password = draft.new_wifi_password ?? (ticket.customer?.ont?.wifi_password || ticket.customer?.wifi_password || '');
            reportForm.ont_replacement_action = draft.ont_replacement_action || 'installed';
            reportForm.ont_replacement_notes = draft.ont_replacement_notes || '';
            reportForm.old_ont_brand = draft.old_ont_brand ?? (ticket.old_ont?.brand || ticket.customer?.ont?.brand || '');
            reportForm.old_ont_model = draft.old_ont_model ?? (ticket.old_ont?.model || ticket.customer?.ont?.model || '');
            reportForm.old_ont_serial_number = draft.old_ont_serial_number ?? (ticket.old_ont?.serial_number || ticket.customer?.ont?.serial_number || '');

            if (Array.isArray(draft.materials) && draft.materials.length > 0) {
                reportForm.materials = draft.materials;
            } else {
                initPreparedMaterials(ticket);
            }

            if (Array.isArray(draft.incident_coordinates)) {
                incidentCoordinates.value = draft.incident_coordinates;
            } else if (Array.isArray(ticket.incident_coordinates)) {
                incidentCoordinates.value = JSON.parse(JSON.stringify(ticket.incident_coordinates));
            }

            if (Array.isArray(draft.material_replacements)) {
                materialReplacements.value = draft.material_replacements.filter(rep => {
                    return rep.installed_material_id !== 'fallback-ont';
                });
            }

            if (draft.started_at && !draft.end_time) {
                startedAt.value = draft.started_at;
                isWorking.value = true;
                const elapsed = Math.floor((Date.now() - draft.started_at) / 1000);
                elapsedSeconds.value = Math.max(0, elapsed);
                startLiveTimer();
            } else if (draft.started_at && draft.end_time) {
                startedAt.value = draft.started_at;
                isWorking.value = false;
            }

            hasSavedDraft.value = true;
            draftLoaded = true;
        } catch (e) {
            console.error('Error loading draft:', e);
        }
    }

    if (!draftLoaded) {
        reportForm.action_taken = ticket.action_taken || '';
        reportForm.optical_power_before = ticket.optical_power_before || '';
        reportForm.optical_power_after = ticket.optical_power_after || '';
        reportForm.start_time = ticket.start_time || '';
        reportForm.end_time = ticket.end_time || '';
        reportForm.resolution_notes = ticket.resolution_notes || '';
        reportForm.update_wifi = ticket.category === 'WiFi / Sinyal Lemah';
        reportForm.new_wifi_ssid = ticket.customer?.ont?.wifi_ssid || ticket.customer?.wifi_ssid || '';
        reportForm.new_wifi_password = ticket.customer?.ont?.wifi_password || ticket.customer?.wifi_password || '';
        reportForm.ont_replacement_action = ticket.ont_replacement_action || 'installed';
        reportForm.ont_replacement_notes = ticket.ont_replacement_notes || '';
        reportForm.old_ont_brand = ticket.old_ont?.brand || ticket.customer?.ont?.brand || '';
        reportForm.old_ont_model = ticket.old_ont?.model || ticket.customer?.ont?.model || '';
        reportForm.old_ont_serial_number = ticket.old_ont?.serial_number || ticket.customer?.ont?.serial_number || '';

        initPreparedMaterials(ticket);

        if (Array.isArray(ticket.incident_coordinates) && ticket.incident_coordinates.length > 0) {
            incidentCoordinates.value = JSON.parse(JSON.stringify(ticket.incident_coordinates));
        } else {
            incidentCoordinates.value = [];
        }
        materialReplacements.value = [];

        if (ticket.start_time && !ticket.end_time) {
            isWorking.value = true;
            const [h, m] = ticket.start_time.split(':').map(Number);
            const d = new Date();
            d.setHours(h, m, 0, 0);
            startedAt.value = d.getTime();
            elapsedSeconds.value = Math.max(0, Math.floor((Date.now() - startedAt.value) / 1000));
            startLiveTimer();
        } else {
            isWorking.value = false;
            startedAt.value = null;
            elapsedSeconds.value = 0;
        }
    }

    showReportModal.value = true;
};

const closeReportModal = () => {
    stopLiveTimer();
    showReportModal.value = false;
    isReportModalMaximized.value = false;
    selectedTicket.value = null;
};

const initPreparedMaterials = (ticket) => {
    if (ticket.materials && ticket.materials.length > 0) {
        reportForm.materials = ticket.materials.map(m => {
            const prep = parseFloat(m.quantity_prepared) || 0;
            const used = m.quantity_used !== null ? parseFloat(m.quantity_used) : prep;
            const cat = m.material?.category || (props.materials?.find(mat => mat.id == m.material_id)?.category) || '';
            return {
                pgk_material_id: m.id,
                material_id: m.material_id,
                name: m.material?.name || 'Material',
                category: cat,
                unit: m.unit || m.material?.unit || '',
                quantity_prepared: prep,
                quantity_used: used,
                quantity_returned: Math.max(0, prep - used),
            };
        });
    } else {
        reportForm.materials = [];
    }
};

// ── Material Reconciliation Helpers ────────────────────────────
const calculateReturned = (item) => {
    const prep = parseFloat(item.quantity_prepared) || 0;
    let used = parseFloat(item.quantity_used);
    if (isNaN(used) || used < 0) used = 0;
    if (used > prep) used = prep;
    item.quantity_used = used;
    item.quantity_returned = Math.max(0, parseFloat((prep - used).toFixed(2)));
    saveDraft();
};

const stepPreparedMaterial = (item, delta) => {
    let current = parseFloat(item.quantity_used) || 0;
    current = Math.max(0, Math.min(parseFloat(item.quantity_prepared) || 0, current + delta));
    item.quantity_used = current;
    calculateReturned(item);
};

const setPreparedMaterialQty = (item, qty) => {
    item.quantity_used = qty;
    calculateReturned(item);
};

// ── Pengajuan Kebutuhan Tambahan ke Ka. Teknisi ─────────────────
const sendMaterialRequest = () => {
    if (!selectedTicket.value) return;

    const validItems = materialRequestForm.items.filter(i => i.item_name && i.item_name.trim());
    if (validItems.length === 0) {
        alert('Silakan tuliskan setidaknya 1 nama / kebutuhan material yang dibutuhkan.');
        return;
    }

    for (const item of validItems) {
        if (!item.quantity || parseFloat(item.quantity) <= 0) {
            alert(`Jumlah kebutuhan untuk material '${item.item_name}' harus lebih dari 0.`);
            return;
        }
    }

    if (!materialRequestForm.notes || !materialRequestForm.notes.trim()) {
        alert('Mohon tulis alasan atau kondisi kebutuhan di lapangan.');
        return;
    }

    materialRequestForm.items = validItems.map(i => ({
        item_name: i.item_name.trim(),
        quantity: parseFloat(i.quantity),
        unit: i.unit || 'pcs',
    }));

    materialRequestForm.post(`/pgk/${selectedTicket.value.id}/request-material`, {
        preserveScroll: true,
        onSuccess: () => {
            materialRequestForm.reset();
            materialRequestForm.items = [{ item_name: '', quantity: 1, unit: 'meter' }];
            materialRequestForm.notes = '';
            isRequestFormOpen.value = false;
            // Sinkronkan selectedTicket dengan data terbaru di props
            const fresh = props.tickets?.data?.find(t => t.id === selectedTicket.value?.id);
            if (fresh) {
                selectedTicket.value = fresh;
            }
        }
    });
};

const sendOntRequest = () => {
    if (!ontRequestForm.requested_ont_notes) {
        alert('Harap isi alasan pergantian ONT!');
        return;
    }
    ontRequestForm.post(`/pgk/${selectedTicket.value.id}/request-ont`, {
        preserveScroll: true,
        onSuccess: () => {
            ontRequestForm.reset();
            isOntRequestFormOpen.value = false;
            const fresh = props.tickets?.data?.find(t => t.id === selectedTicket.value?.id);
            if (fresh) {
                selectedTicket.value = fresh;
            }
        }
    });
};

const cancelPreparedOnt = (ticket) => {
    if (!confirm('Apakah Anda yakin ingin membatalkan pergantian ONT ini? Unit ONT baru akan otomatis dikembalikan ke stok gudang dan unit ONT lama pelanggan akan dipulihkan aktif.')) {
        return;
    }
    router.post(`/pgk/${ticket.id}/cancel-ont`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            const fresh = props.tickets?.data?.find(t => t.id === selectedTicket.value?.id);
            if (fresh) {
                selectedTicket.value = fresh;
            }
        }
    });
};

const countUsedMaterials = computed(() => {
    return reportForm.materials.filter(m => parseFloat(m.quantity_used) > 0).length;
});

const countReturnedMaterials = computed(() => {
    return reportForm.materials.filter(m => parseFloat(m.quantity_returned) > 0).length;
});

const returnedMaterialsList = computed(() => {
    return reportForm.materials.filter(m => parseFloat(m.quantity_returned) > 0);
});

// Photo Change Handlers
const onPhotoBeforeChange = (e) => {
    const file = e.target.files[0] || null;
    reportForm.photo_before = file;
    if (file) {
        photoBeforePreview.value = URL.createObjectURL(file);
    }
};

const onPhotoAfterChange = (e) => {
    const file = e.target.files[0] || null;
    reportForm.photo_after = file;
    if (file) {
        photoAfterPreview.value = URL.createObjectURL(file);
    }
};

// ── Submit Report ──────────────────────────────────────────────
const submitReport = () => {
    if (!selectedTicket.value) return;

    reportForm.transform((data) => ({
        ...data,
        incident_coordinates: incidentCoordinates.value.filter(c => c.latitude && c.longitude),
        material_replacements: materialReplacements.value.filter(r => r.item_name && parseFloat(r.quantity) > 0),
    })).post(`/pgk/${selectedTicket.value.id}/report`, {
        forceFormData: true,
        onSuccess: () => {
            if (selectedTicket.value) {
                localStorage.removeItem(getDraftKey(selectedTicket.value.id));
            }
            stopLiveTimer();
            showReportModal.value = false;
            selectedTicket.value = null;
        }
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
    } catch (e) {
        return dateStr;
    }
};

const generateReportWifiPassword = () => {
    const chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    let pass = '';
    for (let i = 0; i < 8; i++) pass += chars.charAt(Math.floor(Math.random() * chars.length));
    reportForm.new_wifi_password = pass;
};

// Deep Watcher to Auto-Save to localStorage
watch([
    () => reportForm.action_taken,
    () => reportForm.optical_power_before,
    () => reportForm.optical_power_after,
    () => reportForm.start_time,
    () => reportForm.end_time,
    () => reportForm.resolution_notes,
    () => reportForm.update_wifi,
    () => reportForm.new_wifi_ssid,
    () => reportForm.new_wifi_password,
    () => reportForm.materials,
], () => {
    if (showReportModal.value && selectedTicket.value) {
        saveDraft();
    }
}, { deep: true });

// Sinkronkan data jika ada material baru disetujui oleh Ka. Teknisi
watch(() => props.tickets, (newVal) => {
    if (selectedTicket.value && newVal?.data) {
        const fresh = newVal.data.find(t => t.id === selectedTicket.value.id);
        if (fresh) {
            selectedTicket.value = fresh;
            if (fresh.materials && fresh.materials.length > 0) {
                fresh.materials.forEach(fm => {
                    const existing = reportForm.materials.find(rm => rm.pgk_material_id === fm.id || rm.material_id === fm.material_id);
                    const prep = parseFloat(fm.quantity_prepared) || 0;
                    if (existing) {
                        existing.quantity_prepared = prep;
                        calculateReturned(existing);
                    } else {
                        const used = fm.quantity_used !== null ? parseFloat(fm.quantity_used) : prep;
                        const cat = fm.material?.category || (props.materials?.find(mat => mat.id == fm.material_id)?.category) || '';
                        reportForm.materials.push({
                            pgk_material_id: fm.id,
                            material_id: fm.material_id,
                            name: fm.material?.name || 'Material',
                            category: cat,
                            unit: fm.unit || fm.material?.unit || '',
                            quantity_prepared: prep,
                            quantity_used: used,
                            quantity_returned: Math.max(0, prep - used),
                        });
                    }
                });
            }
        }
    }
}, { deep: true });

const parseRxNumber = (val) => {
    if (!val) return null;
    let clean = String(val).replace(/dBm|dbm|\s/g, '').replace(',', '.');
    let num = parseFloat(clean);
    return isNaN(num) ? null : num;
};

const getRxSignalBadge = (val) => {
    const num = parseRxNumber(val);
    if (num === null) return null;
    const valDbm = num > 0 ? -num : num;
    if (valDbm >= -23 && valDbm <= -13) {
        return { text: '✓ Sinyal Sangat Baik & Ideal', class: 'bg-emerald-100 text-emerald-800 border-emerald-300' };
    } else if (valDbm >= -27 && valDbm < -23) {
        return { text: '⚠ Sinyal Cukup / Waspada', class: 'bg-amber-100 text-amber-800 border-amber-300' };
    } else if (valDbm < -27) {
        return { text: '✕ Redaman Buruk (> -27 dBm)', class: 'bg-rose-100 text-rose-800 border-rose-300' };
    } else if (valDbm > -13) {
        return { text: '⚠ Sinyal Terlalu Kuat (< -13 dBm)', class: 'bg-yellow-100 text-yellow-800 border-yellow-300' };
    }
    return null;
};

onUnmounted(() => {
    stopLiveTimer();
});
</script>
