<template>
    <AppLayout title="Jadwal CBP" subtitle="Manajemen Jadwal Pencabutan Perangkat">
        <div class="space-y-3.5">
            <!-- Stats Overview Cards (Horizontal Split-Rail Telemetry) -->
            <div v-if="can('cbp_card_stats')" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                <!-- Card 1: Total Jadwal -->
                <div 
                    @click="filterByStatus('all')" 
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 select-none" 
                    :class="(!filterStatus || filterStatus === 'all') ? 'border-slate-800 dark:border-slate-500 ring-1 ring-slate-300/60' : 'border-slate-200/85 dark:border-slate-800 hover:border-slate-400'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-slate-500 to-slate-800 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 flex items-center justify-center text-slate-600 dark:text-slate-300 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Total Jadwal</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-slate-900 dark:text-white tabular-nums leading-none">{{ counts?.all || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">tiket jadwal</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-slate-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 2: Menunggu Penugasan -->
                <div 
                    @click="filterByStatus('pending')" 
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 select-none" 
                    :class="filterStatus === 'pending' ? 'border-orange-500 ring-1 ring-orange-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-orange-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-orange-400 to-amber-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-orange-50 dark:bg-orange-950/70 flex items-center justify-center text-orange-600 dark:text-orange-400 shrink-0 relative">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="absolute top-1 right-1 w-1.5 h-1.5 rounded-full bg-orange-500 animate-pulse"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Belum Ditugaskan</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-orange-600 dark:text-orange-400 tabular-nums leading-none">{{ counts?.pending || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">perlu teknisi</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-orange-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 3: Sedang Dikerjakan -->
                <div 
                    @click="filterByStatus('assigned')" 
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 select-none" 
                    :class="filterStatus === 'assigned' ? 'border-blue-500 ring-1 ring-blue-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-blue-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-blue-400 to-indigo-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-blue-50 dark:bg-blue-950/70 flex items-center justify-center text-blue-600 dark:text-blue-400 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Ditugaskan</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-blue-600 dark:text-blue-400 tabular-nums leading-none">{{ counts?.assigned || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">penarikan</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-blue-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 4: Terlewat (Perlu Reschedule) -->
                <div 
                    @click="filterByStatus('overdue')" 
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 select-none" 
                    :class="filterStatus === 'overdue' ? 'border-rose-500 ring-1 ring-rose-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-rose-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-rose-400 to-red-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-rose-50 dark:bg-rose-950/70 flex items-center justify-center text-rose-600 dark:text-rose-400 shrink-0 relative">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                        <span class="absolute top-1 right-1 w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Terlewat</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-rose-600 dark:text-rose-400 tabular-nums leading-none">{{ counts?.overdue || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">reschedule</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-rose-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>

                <!-- Card 5: Selesai Hari Ini -->
                <div 
                    @click="filterByStatus('completed_today')" 
                    class="bg-white dark:bg-slate-900 px-2.5 py-2 rounded-xl border transition-all cursor-pointer shadow-2xs hover:shadow-sm relative overflow-hidden group flex items-center gap-2 min-w-0 col-span-2 sm:col-span-1 select-none"
                    :class="filterStatus === 'completed_today' ? 'border-emerald-500 ring-1 ring-emerald-200' : 'border-slate-200/85 dark:border-slate-800 hover:border-emerald-300'"
                >
                    <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-emerald-400 to-teal-600 shrink-0 transition-all"></span>
                    <div class="w-8 h-8 rounded-lg bg-emerald-50 dark:bg-emerald-950/70 flex items-center justify-center text-emerald-600 dark:text-emerald-400 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold text-slate-400 uppercase tracking-wider leading-none truncate">Selesai Hari Ini</div>
                        <div class="flex items-baseline gap-1.5 mt-1">
                            <span class="text-base sm:text-[17px] font-black text-emerald-600 dark:text-emerald-400 tabular-nums leading-none">{{ counts?.completed_today || 0 }}</span>
                            <span class="text-[10px] text-slate-400 truncate">hari ini</span>
                        </div>
                    </div>
                    <div class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></div>
                </div>
            </div>

            <!-- Header Actions & Filters -->
            <div class="bg-white dark:bg-slate-900 px-3.5 py-2.5 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-800 flex flex-col md:flex-row justify-between items-stretch md:items-center gap-2">
                <div v-if="can('cbp_filter')" class="flex flex-wrap items-center gap-1.5 flex-1">
                    <div class="relative flex-1 min-w-[200px] max-w-md">
                        <input 
                            type="text" 
                            v-model="search" 
                            placeholder="Cari ID CBP, pelanggan, HP, ODP, ONT, teknisi..." 
                            class="w-full pl-8 pr-7 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800 focus:bg-white focus:border-slate-400 text-xs transition-all font-medium placeholder:text-slate-400"
                            @input="debouncedSearch"
                            @keyup.enter="performSearchImmediately"
                        >
                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <button v-if="search" @click="clearSearch" type="button" class="absolute right-2 top-2 text-slate-400 hover:text-slate-600 p-0.5 rounded-full hover:bg-slate-100 transition-colors" title="Hapus pencarian">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <select v-model="filterStatus" @change="performSearchImmediately" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-[11px] bg-slate-50/70 dark:bg-slate-800 font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                        <option value="">Semua Status Jadwal</option>
                        <option value="pending">⏳ Belum Ditugaskan</option>
                        <option value="assigned">🔵 Sedang Dikerjakan (Assigned)</option>
                        <option value="overdue">⚠️ Terlewat (Perlu Reschedule)</option>
                        <option value="completed_today">✅ Selesai Hari Ini</option>
                        <option value="completed">✔️ Semua Selesai (Completed)</option>
                        <option value="rescheduled">🗓️ Pernah Di-Reschedule</option>
                    </select>

                    <select v-model="filterArea" @change="performSearchImmediately" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-slate-700 text-[11px] bg-slate-50/70 dark:bg-slate-800 font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                        <option value="">Semua Wilayah / Area</option>
                        <option v-for="area in areas" :key="area.id" :value="area.id">📍 {{ area.name }}</option>
                    </select>

                    <div class="flex items-center gap-1 bg-slate-50/70 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-2 py-1 relative">
                        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Tgl:</span>
                        <input 
                            type="date" 
                            v-model="filterDate" 
                            @change="performSearchImmediately" 
                            class="bg-transparent border-0 p-0 text-[11px] font-semibold text-slate-700 dark:text-slate-200 focus:ring-0 cursor-pointer"
                            title="Filter Tanggal Pencabutan"
                        />
                        <button v-if="filterDate" @click="clearDate" type="button" class="text-slate-400 hover:text-slate-600 ml-1" title="Hapus Filter Tanggal">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <button 
                        @click="resetFilters" 
                        type="button" 
                        class="px-2.5 py-1.5 rounded-xl text-[11px] font-bold transition-all flex items-center gap-1 cursor-pointer"
                        :class="hasActiveFilters 
                            ? 'text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200' 
                            : 'text-slate-400 bg-slate-50 hover:bg-slate-100 border border-slate-200'"
                        title="Reset Semua Filter"
                    >
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Flash Messages -->
            <div v-if="$page.props.flash?.success" class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-600">
                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <span class="text-xs font-semibold">{{ $page.props.flash.success }}</span>
            </div>

            <!-- Data Table -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-800 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 dark:bg-slate-800/60 border-b border-slate-200/80 dark:border-slate-800 text-[10.5px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="px-4 py-2.5 w-36">Nomor CBP</th>
                                <th class="px-4 py-2.5">Pelanggan</th>
                                <th class="px-4 py-2.5 w-44">Tgl Pencabutan</th>
                                <th class="px-4 py-2.5">Alasan Cabut</th>
                                <th class="px-4 py-2.5">Status</th>
                                <th class="px-4 py-2.5">Teknisi</th>
                                <th class="px-4 py-2.5 w-20 text-center whitespace-nowrap">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 text-sm">
                            <tr v-for="req in requests.data" :key="req.id" class="hover:bg-gray-50/50 transition-colors">
                                <td class="p-4 font-mono font-medium text-red-600">{{ req.cbp_number }}</td>
                                <td class="p-4">
                                    <div 
                                        @click="openCustomerModal(req.customer)"
                                        class="font-bold text-gray-900 hover:text-blue-600 cursor-pointer transition-colors flex items-center gap-1 group"
                                        title="Klik untuk melihat Detail Pelanggan"
                                    >
                                        <span>{{ req.customer?.name || '-' }}</span>
                                        <svg class="w-3.5 h-3.5 text-blue-500 opacity-0 group-hover:opacity-100 transition-opacity" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                    </div>
                                    <div class="text-[11px] text-gray-500 flex flex-wrap items-center gap-1 mt-0.5">
                                        <span class="px-1.5 py-0.5 rounded bg-gray-100 border border-gray-200 font-mono">{{ req.customer?.customer_code || '-' }}</span>
                                        <span v-if="req.customer?.areaModel?.name || req.customer?.area" class="text-slate-400">• {{ req.customer?.areaModel?.name || req.customer?.area }}</span>
                                        <span v-if="!req.customer?.ont && !req.customer?.activation_date" class="px-1.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-bold" title="Pelanggan belum pernah dipasang perangkat / tidak memiliki ONT">
                                            ⚠️ Belum Pasang / Tanpa ONT
                                        </span>
                                    </div>
                                </td>
                                <td class="p-4">
                                    <div v-if="req.scheduled_date" class="flex flex-col gap-1">
                                        <div class="flex items-center gap-1.5 font-bold text-xs" :class="getScheduleDateTextColor(req.scheduled_date, req.status)">
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span>{{ formatDisplayDate(req.scheduled_date) }}</span>
                                        </div>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider w-fit border" :class="getScheduleBadgeClass(req.scheduled_date, req.status)">
                                            <span class="w-1.5 h-1.5 rounded-full" :class="getScheduleDotClass(req.scheduled_date, req.status)"></span>
                                            {{ getScheduleBadgeLabel(req.scheduled_date, req.status) }}
                                        </span>
                                        <span v-if="req.reschedule_count > 0" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[9px] font-black uppercase tracking-wider w-fit bg-amber-50 text-amber-800 border border-amber-200 mt-0.5" :title="'Telah di-reschedule ' + req.reschedule_count + 'x. Alasan: ' + (req.reschedule_reason || '-')">
                                            <span>🗓️ Reschedule (x{{ req.reschedule_count }})</span>
                                        </span>
                                    </div>
                                    <div v-else class="text-xs text-slate-400 italic">
                                        Belum dijadwalkan
                                    </div>
                                </td>
                                <td class="p-4">
                                    <div class="text-gray-700 max-w-xs truncate" :title="req.reason">{{ req.reason || '-' }}</div>
                                    <div v-if="req.dispatch_notes" class="text-[11px] font-medium text-blue-700 bg-blue-50 border border-blue-200/60 rounded-md px-2 py-0.5 mt-1 flex items-start gap-1 max-w-xs truncate" :title="'Disposisi: ' + req.dispatch_notes">
                                        <span class="font-bold shrink-0">Disposisi:</span>
                                        <span class="truncate">{{ req.dispatch_notes }}</span>
                                    </div>
                                    <div v-if="req.reschedule_reason" class="text-[11px] font-medium text-amber-800 bg-amber-50 border border-amber-200 rounded-md px-2 py-0.5 mt-1 flex items-start gap-1 max-w-xs" :title="'Alasan Reschedule: ' + req.reschedule_reason">
                                        <span class="font-bold shrink-0">Reschedule:</span>
                                        <span class="italic truncate">{{ req.reschedule_reason }}</span>
                                    </div>
                                    <div v-if="req.notes" class="text-[10px] text-gray-400 mt-1 border-t border-gray-100 pt-1" :title="req.notes">
                                        Note: <span class="truncate">{{ req.notes }}</span>
                                    </div>
                                </td>
                                <td class="p-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold border"
                                        :class="{
                                            'bg-orange-50 text-orange-600 border-orange-200': req.status === 'pending',
                                            'bg-blue-50 text-blue-600 border-blue-200': req.status === 'assigned',
                                            'bg-emerald-50 text-emerald-600 border-emerald-200': req.status === 'completed',
                                            'bg-gray-50 text-gray-600 border-gray-200': req.status === 'canceled'
                                        }">
                                        <span :class="[
                                            'w-1.5 h-1.5 rounded-full',
                                            req.status === 'pending' ? 'bg-orange-500 animate-pulse' :
                                            req.status === 'assigned' ? 'bg-blue-500' :
                                            req.status === 'completed' ? 'bg-emerald-500' :
                                            'bg-gray-500'
                                        ]"></span>
                                        {{ req.status === 'pending' ? 'Pending' : req.status === 'assigned' ? 'Ditugaskan' : req.status === 'completed' ? 'Selesai' : 'Dibatalkan' }}
                                    </span>
                                </td>
                                <td class="p-4">
                                    <div v-if="req.technicians && req.technicians.length" class="flex flex-col gap-1">
                                        <div v-for="tech in req.technicians" :key="tech.id" class="flex items-center gap-2">
                                            <div class="w-5 h-5 rounded-full bg-blue-100 flex items-center justify-center text-[9px] font-bold text-blue-700">
                                                {{ tech.name.charAt(0) }}
                                            </div>
                                            <span class="text-xs font-medium text-gray-700">{{ tech.name }}</span>
                                        </div>
                                    </div>
                                    <span v-else class="text-xs text-gray-400 italic">Belum ditugaskan</span>
                                </td>
                                <td class="p-4 text-center whitespace-nowrap">
                                    <button 
                                        type="button" 
                                        @click.stop="toggleActionMenu($event, req)" 
                                        class="w-8 h-8 rounded-xl inline-flex items-center justify-center bg-white hover:bg-slate-100 text-slate-600 hover:text-slate-900 border border-slate-200/80 hover:border-slate-300 shadow-2xs hover:shadow-xs transition-all active:scale-95 cursor-pointer"
                                        :class="{ 'ring-2 ring-blue-500 bg-blue-50 text-blue-600 border-blue-300': activeActionRow?.id === req.id }"
                                        title="Pilihan Aksi"
                                    >
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                                            <circle cx="12" cy="5" r="2"/>
                                            <circle cx="12" cy="12" r="2"/>
                                            <circle cx="12" cy="19" r="2"/>
                                        </svg>
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="!requests.data.length">
                                <td colspan="7" class="p-8 text-center text-gray-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <p class="font-medium text-slate-600">{{ hasActiveFilters ? 'Tidak ada Jadwal CBP yang cocok dengan filter pencarian.' : 'Belum ada Jadwal CBP.' }}</p>
                                        <button v-if="hasActiveFilters" @click="resetFilters" type="button" class="mt-2 text-xs font-semibold text-rose-600 hover:text-rose-700 underline cursor-pointer">
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="requests.links?.length > 3" class="px-6 py-4 border-t border-gray-100 flex items-center justify-between bg-gray-50/30">
                    <span class="text-sm text-gray-500">Menampilkan {{ requests.from }} - {{ requests.to }} dari {{ requests.total }} data</span>
                    <div class="flex gap-1">
                        <template v-for="link in requests.links" :key="link.label">
                            <Link v-if="link.url" :href="link.url" :class="['px-3 py-1.5 text-sm rounded-lg transition-colors', link.active ? 'bg-red-50 text-red-600 font-bold border border-red-200' : 'text-gray-600 hover:bg-gray-100 border border-transparent']" v-html="link.label"></Link>
                            <span v-else class="px-3 py-1.5 text-sm text-gray-400" v-html="link.label"></span>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Assign Modal (Ultra Modern & Intelligent Dispatch UX) -->
        <Teleport to="body">
            <div v-if="showAssignModal" class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4">
                <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-md transition-opacity" @click="closeAssignModal"></div>
                <div class="bg-white rounded-[28px] shadow-[0_25px_70px_-15px_rgba(15,23,42,0.3)] w-full max-w-xl relative z-10 animate-fade-in-up border border-slate-100 overflow-hidden flex flex-col">
                    
                    <!-- Decorative ambient gradient lights -->
                    <div class="absolute -top-24 -right-24 w-56 h-56 bg-gradient-to-br from-blue-500/20 to-indigo-500/20 rounded-full blur-3xl pointer-events-none"></div>
                    <div class="absolute top-1/2 -left-28 w-56 h-56 bg-gradient-to-tr from-cyan-500/15 to-blue-500/15 rounded-full blur-3xl pointer-events-none"></div>

                    <!-- Header -->
                    <div class="px-6 py-5 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-center justify-between relative overflow-hidden shrink-0">
                        <div class="absolute -right-10 -bottom-10 w-36 h-36 bg-blue-500/20 rounded-full blur-2xl pointer-events-none"></div>
                        
                        <div class="flex items-center gap-3.5 relative z-10">
                            <div class="w-11 h-11 rounded-2xl bg-gradient-to-tr from-blue-500 to-indigo-500 flex items-center justify-center shadow-lg shadow-blue-500/40 text-white ring-2 ring-white/10 shrink-0">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-lg font-black text-white tracking-tight flex items-center gap-2">
                                    Tugaskan Tim Teknisi
                                </h3>
                                <div class="flex items-center gap-2 mt-0.5 text-xs text-slate-300">
                                    <span class="font-mono font-bold bg-white/15 px-2 py-0.5 rounded-md text-cyan-300">{{ selectedCbp?.cbp_number || '-' }}</span>
                                    <span class="text-slate-400">•</span>
                                    <span class="text-slate-300 font-medium">Penugasan CBP (Cabut Perangkat)</span>
                                </div>
                            </div>
                        </div>

                        <button @click="closeAssignModal" class="relative z-10 text-slate-300 hover:text-white bg-white/10 hover:bg-white/20 p-2 rounded-xl transition-all duration-200 hover:rotate-90">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitAssign" class="flex flex-col relative z-10 flex-1 overflow-hidden">
                        <div class="p-6 space-y-4 max-h-[68vh] overflow-y-auto custom-scrollbar bg-slate-50/60">
                            
                            <!-- Smart Customer & Target Hardware Dossier Card -->
                            <div v-if="selectedCbp?.customer" class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3 relative overflow-hidden group">
                                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
                                    <div>
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-base font-black text-slate-900">{{ selectedCbp.customer.name }}</span>
                                            <span class="font-mono text-xs font-bold bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md border border-slate-200">
                                                {{ selectedCbp.customer.customer_code || '-' }}
                                            </span>
                                        </div>
                                        <div class="text-xs text-slate-500 flex items-center gap-1.5 mt-1 font-medium">
                                            <span class="inline-flex items-center gap-1 text-blue-700 font-bold bg-blue-50 px-2 py-0.5 rounded-md border border-blue-100">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                {{ selectedCbp.customer.area_model?.name || selectedCbp.customer.area || '-' }}
                                            </span>
                                            <span class="text-slate-400">•</span>
                                            <span class="truncate max-w-[260px]" :title="selectedCbp.customer.address">{{ selectedCbp.customer.address || '-' }}</span>
                                        </div>
                                    </div>

                                    <!-- Quick WhatsApp Contact Button -->
                                    <a v-if="selectedCbp.customer.phone" 
                                       :href="'https://wa.me/' + formatWaNumber(selectedCbp.customer.phone)" 
                                       target="_blank" 
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold transition-all shadow-sm shrink-0"
                                       title="Hubungi Pelanggan via WhatsApp">
                                        <svg class="w-4 h-4 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                                        <span>WA Pelanggan</span>
                                    </a>
                                </div>

                                <!-- ONT Target Extraction Info -->
                                <div v-if="selectedCbp.customer.ont" class="bg-gradient-to-r from-blue-50/80 via-indigo-50/50 to-slate-50 border border-blue-200/80 rounded-xl p-3 text-xs">
                                    <div class="flex items-center justify-between mb-2">
                                        <span class="font-bold text-[10px] tracking-wider text-blue-900 uppercase flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-blue-600 animate-pulse"></span>
                                            Target Perangkat Cabut (ONT)
                                        </span>
                                        <span v-if="selectedCbp.customer.ont.serial_number" 
                                              @click="copySn(selectedCbp.customer.ont.serial_number)" 
                                              class="text-[10px] text-blue-600 hover:text-blue-800 font-bold cursor-pointer inline-flex items-center gap-1 bg-white px-2 py-0.5 rounded-md border border-blue-200 shadow-2xs">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                            {{ copiedSn ? '✓ Tersalin' : 'Salin SN' }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                        <div class="bg-white/80 p-2 rounded-lg border border-blue-100/60">
                                            <span class="block text-[9px] font-bold text-slate-400 uppercase">Perangkat</span>
                                            <span class="font-bold text-slate-800 truncate block">{{ selectedCbp.customer.ont.brand || '-' }} {{ selectedCbp.customer.ont.model || '' }}</span>
                                        </div>
                                        <div class="bg-white/80 p-2 rounded-lg border border-blue-100/60">
                                            <span class="block text-[9px] font-bold text-slate-400 uppercase">Serial Number</span>
                                            <span class="font-mono font-bold text-blue-800 truncate block">{{ selectedCbp.customer.ont.serial_number || '-' }}</span>
                                        </div>
                                        <div class="col-span-2 sm:col-span-1 bg-white/80 p-2 rounded-lg border border-blue-100/60">
                                            <span class="block text-[9px] font-bold text-slate-400 uppercase">ODP / Port</span>
                                            <span class="font-bold text-slate-700 truncate block">{{ selectedCbp.customer.ont.odp?.name || selectedCbp.customer.ont.odp || '-' }}</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Alasan Pencabutan Alert -->
                                <div v-if="selectedCbp.reason" class="flex items-start gap-2 bg-amber-50/90 border border-amber-200/80 rounded-xl p-2.5 text-xs text-amber-900">
                                    <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <div>
                                        <span class="font-bold">Alasan CBP:</span> {{ selectedCbp.reason }}
                                    </div>
                                </div>
                            </div>

                            <!-- Tanggal Pencabutan (Rencana Cabut) -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        TANGGAL PENCABUTAN <span class="text-rose-500">*</span>
                                    </label>
                                    <span v-if="assignForm.scheduled_date" class="text-[11px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2.5 py-0.5 rounded-full animate-fade-in-up">
                                        {{ formatFullIndonesianDate(assignForm.scheduled_date) }}
                                    </span>
                                </div>

                                <div class="space-y-2.5">
                                    <div class="relative">
                                        <input 
                                            type="date" 
                                            v-model="assignForm.scheduled_date" 
                                            required
                                            class="w-full text-xs font-bold text-slate-800 px-3.5 py-2.5 bg-slate-50/80 hover:bg-white border-2 border-slate-200 rounded-xl focus:border-indigo-500 focus:ring-4 focus:ring-indigo-500/10 focus:outline-none transition-all cursor-pointer shadow-2xs"
                                        />
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5 sm:gap-2">
                                        <button 
                                            type="button" 
                                            @click="setScheduleDatePreset(0)" 
                                            class="px-2.5 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isDatePresetActive(0) ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-slate-50 hover:bg-indigo-50 text-slate-700 border-slate-200 hover:border-indigo-300'"
                                        >
                                            ⚡ Hari Ini
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setScheduleDatePreset(1)" 
                                            class="px-2.5 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isDatePresetActive(1) ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-slate-50 hover:bg-indigo-50 text-slate-700 border-slate-200 hover:border-indigo-300'"
                                        >
                                            📅 Besok
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setScheduleDatePreset(2)" 
                                            class="px-2.5 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isDatePresetActive(2) ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm' : 'bg-slate-50 hover:bg-indigo-50 text-slate-700 border-slate-200 hover:border-indigo-300'"
                                        >
                                            📆 Lusa
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Modern Multi-Select Dropdown Section -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <label class="text-xs font-black text-slate-800 uppercase tracking-wider">
                                            PILIH TIM TEKNISI
                                        </label>
                                        <span v-if="assignForm.technicians.length > 0" class="text-[11px] font-bold text-blue-700 bg-blue-50 border border-blue-200 px-2.5 py-0.5 rounded-full animate-fade-in-up">
                                            ✨ {{ assignForm.technicians.length }} Terpilih
                                        </span>
                                        <span v-else class="text-[11px] text-slate-400 bg-slate-100 px-2 py-0.5 rounded-full font-medium">
                                            Bisa pilih lebih dari 1
                                        </span>
                                    </div>
                                    <div class="flex items-center gap-1.5 text-xs font-bold">
                                        <button type="button" @click="selectAllTechnicians" class="text-blue-600 hover:text-blue-800 hover:bg-blue-50 px-2 py-1 rounded-lg transition-colors">
                                            Pilih Semua
                                        </button>
                                        <span class="text-slate-300">|</span>
                                        <button type="button" @click="clearAllTechnicians" class="text-slate-500 hover:text-rose-600 hover:bg-rose-50 px-2 py-1 rounded-lg transition-colors">
                                            Reset
                                        </button>
                                    </div>
                                </div>

                                <div class="relative" v-click-outside="() => showDropdown = false">
                                    <!-- Trigger Button -->
                                    <div @click="showDropdown = !showDropdown" 
                                         class="w-full min-h-[54px] px-3.5 py-2.5 bg-slate-50/80 hover:bg-white border-2 border-slate-200 rounded-2xl text-sm cursor-pointer flex items-center justify-between hover:border-blue-400 focus-within:border-blue-500 focus-within:ring-4 focus-within:ring-blue-500/10 transition-all duration-200 shadow-2xs">
                                        <div class="flex flex-wrap gap-1.5 flex-1 items-center">
                                            <template v-if="assignForm.technicians.length">
                                                <div v-for="(tId, idx) in assignForm.technicians" :key="tId" 
                                                     class="inline-flex items-center gap-1.5 bg-gradient-to-r from-blue-50 to-indigo-50 text-blue-900 px-2.5 py-1 rounded-xl text-xs font-bold border border-blue-200/80 shadow-2xs animate-fade-in-up">
                                                    <div class="w-4 h-4 rounded-full bg-gradient-to-tr text-[9px] text-white font-black flex items-center justify-center shrink-0"
                                                         :class="getAvatarGradient(idx)">
                                                        {{ getTechnicianName(tId).charAt(0) }}
                                                    </div>
                                                    <span>{{ getTechnicianName(tId) }}</span>
                                                    <span @click.stop="removeTechnician(tId)" class="hover:bg-blue-200/80 p-0.5 rounded-md cursor-pointer transition-colors text-blue-500 hover:text-blue-900">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                                    </span>
                                                </div>
                                            </template>
                                            <span v-else class="text-slate-400 flex items-center gap-2 font-medium text-xs py-1">
                                                <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                                                Klik untuk memilih anggota teknisi lapangan...
                                            </span>
                                        </div>
                                        <div class="ml-2 pl-2 border-l border-slate-200 flex items-center justify-center">
                                            <div class="w-7 h-7 rounded-full bg-white border border-slate-200 flex items-center justify-center transition-transform duration-300 shadow-2xs" 
                                                 :class="{'rotate-180 bg-blue-50 text-blue-600 border-blue-300': showDropdown}">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Dropdown List with Animation -->
                                    <transition
                                        enter-active-class="transition duration-200 ease-out"
                                        enter-from-class="transform scale-95 opacity-0 -translate-y-2"
                                        enter-to-class="transform scale-100 opacity-100 translate-y-0"
                                        leave-active-class="transition duration-150 ease-in"
                                        leave-from-class="transform scale-100 opacity-100 translate-y-0"
                                        leave-to-class="transform scale-95 opacity-0 -translate-y-2"
                                    >
                                        <div v-if="showDropdown" class="absolute z-50 w-full mt-2 bg-white/98 backdrop-blur-2xl border border-slate-200 rounded-2xl shadow-[0_15px_50px_-10px_rgba(15,23,42,0.2)] max-h-72 overflow-hidden flex flex-col">
                                            <!-- Smart Live Search Bar -->
                                            <div class="p-2.5 border-b border-slate-100 bg-slate-50/70">
                                                <div class="relative">
                                                    <input 
                                                        v-model="techSearch" 
                                                        type="text" 
                                                        placeholder="Ketik untuk mencari nama teknisi..." 
                                                        class="w-full pl-9 pr-8 py-2 text-xs bg-white border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all"
                                                        @click.stop
                                                    />
                                                    <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                                    <button v-if="techSearch" @click.stop="techSearch = ''" class="text-slate-400 hover:text-slate-600 absolute right-2.5 top-2.5">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                                    </button>
                                                </div>
                                            </div>

                                            <!-- Technician Cards List -->
                                            <div class="p-2 space-y-1.5 overflow-y-auto custom-scrollbar max-h-56">
                                                <div v-for="(tech, idx) in filteredTechnicians" :key="tech.id" 
                                                     @click="toggleTechnician(tech.id)"
                                                     class="flex items-center justify-between p-2.5 rounded-xl cursor-pointer transition-all duration-200 group relative overflow-hidden select-none" 
                                                     :class="isTechnicianSelected(tech.id) ? 'bg-gradient-to-r from-blue-50/90 to-indigo-50/80 border border-blue-200/90 shadow-2xs' : 'hover:bg-slate-50 border border-transparent'">
                                                    
                                                    <div class="flex items-center gap-3">
                                                        <div class="w-9 h-9 rounded-xl flex items-center justify-center text-xs font-black text-white shadow-sm ring-1 ring-white/50 transition-transform group-hover:scale-105 shrink-0 bg-gradient-to-tr"
                                                             :class="getAvatarGradient(idx)">
                                                            {{ tech.name.charAt(0) }}
                                                        </div>
                                                        <div>
                                                            <div class="text-xs font-bold transition-colors leading-tight" 
                                                                 :class="isTechnicianSelected(tech.id) ? 'text-blue-900' : 'text-slate-800 group-hover:text-slate-900'">
                                                                {{ tech.name }}
                                                            </div>
                                                            <div class="flex items-center gap-1.5 mt-0.5 text-[10px] text-slate-500 font-medium">
                                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                                <span>Teknisi Lapangan • Siap</span>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    <!-- Checkbox Indicator -->
                                                    <div class="flex items-center justify-center w-5 h-5 rounded-md border-2 transition-all duration-200 shrink-0" 
                                                         :class="isTechnicianSelected(tech.id) ? 'bg-gradient-to-tr from-blue-600 to-indigo-600 border-blue-600 shadow-sm' : 'bg-white border-slate-300 group-hover:border-blue-400'">
                                                        <svg v-if="isTechnicianSelected(tech.id)" class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                                    </div>
                                                </div>

                                                <div v-if="!filteredTechnicians || filteredTechnicians.length === 0" class="py-6 text-center text-xs text-slate-400">
                                                    Tidak ada teknisi yang cocok dengan pencarian "{{ techSearch }}".
                                                </div>
                                            </div>
                                        </div>
                                    </transition>
                                </div>
                            </div>

                            <!-- Smart Dispatcher Instructions & Quick Chips -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-2.5">
                                <label class="text-xs font-black text-slate-800 uppercase tracking-wider block">
                                    INSTRUKSI / CATATAN KHUSUS (OPSIONAL)
                                </label>
                                <textarea 
                                    v-model="assignForm.notes" 
                                    rows="2" 
                                    placeholder="Contoh: Bawa tangga 7m, hubungi pelanggan sebelum meluncur..."
                                    class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 placeholder:text-slate-400 transition-all p-3"
                                ></textarea>
                                
                                <!-- Quick Smart Chips to Insert -->
                                <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mr-1">Rekomendasi:</span>
                                    <button type="button" 
                                            @click="addInstruction('Bawa tangga & toolkit lengkap')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 border border-slate-200 rounded-lg px-2 py-0.5 transition-all">
                                        + Tangga & Toolkit
                                    </button>
                                    <button type="button" 
                                            @click="addInstruction('Pastikan ONT & Adaptor diambil lengkap')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 border border-slate-200 rounded-lg px-2 py-0.5 transition-all">
                                        + ONT & Adaptor
                                    </button>
                                    <button type="button" 
                                            @click="addInstruction('Hubungi pelanggan sebelum ke lokasi')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 border border-slate-200 rounded-lg px-2 py-0.5 transition-all">
                                        + Hubungi Dulu
                                    </button>
                                    <button type="button" 
                                            @click="addInstruction('Foto kondisi perangkat saat dicabut')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-blue-50 hover:text-blue-700 text-slate-600 border border-slate-200 rounded-lg px-2 py-0.5 transition-all">
                                        + Foto Bukti
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 bg-white border-t border-slate-100 flex items-center justify-between z-10 shrink-0">
                            <div class="text-xs text-slate-500 font-medium hidden sm:flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full" :class="assignForm.technicians.length > 0 ? 'bg-blue-600' : 'bg-slate-300'"></span>
                                <span>{{ assignForm.technicians.length }} personel ditugaskan</span>
                            </div>

                            <div class="flex items-center gap-2.5 w-full sm:w-auto justify-end">
                                <button type="button" @click="closeAssignModal" class="px-5 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition-colors">
                                    Batal
                                </button>
                                <button type="submit" 
                                        :disabled="assignForm.processing || assignForm.technicians.length === 0" 
                                        class="bg-gradient-to-r from-blue-600 via-indigo-600 to-blue-700 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-xs px-6 py-2.5 rounded-xl shadow-lg shadow-blue-500/25 hover:shadow-blue-500/40 hover:-translate-y-0.5 active:translate-y-0 transition-all disabled:opacity-50 disabled:hover:translate-y-0 disabled:shadow-none disabled:cursor-not-allowed flex items-center gap-2">
                                    <svg v-if="assignForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    <span>{{ assignForm.processing ? 'Menyimpan...' : (assignForm.technicians.length > 0 ? `Tugaskan Sekarang (${assignForm.technicians.length})` : 'Tugaskan Teknisi') }}</span>
                                    <svg v-if="!assignForm.processing" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Reschedule Modal (Ultra Modern, Intelligent & Complete UX) -->
        <Teleport to="body">
            <div v-if="showRescheduleModal" class="fixed inset-0 z-[100] flex items-center justify-center p-3 sm:p-4">
                <div class="fixed inset-0 bg-slate-950/60 backdrop-blur-md transition-opacity" @click="closeRescheduleModal"></div>
                <div class="bg-white rounded-[28px] shadow-[0_25px_70px_-15px_rgba(15,23,42,0.3)] w-full max-w-xl sm:max-w-2xl relative z-10 animate-fade-in-up border border-slate-100 overflow-hidden flex flex-col max-h-[92vh]">
                    
                    <!-- Ambient gradient accents -->
                    <div class="absolute -top-24 -right-24 w-56 h-56 bg-gradient-to-br from-amber-500/20 to-orange-500/20 rounded-full blur-3xl pointer-events-none"></div>
                    <div class="absolute top-1/2 -left-28 w-56 h-56 bg-gradient-to-tr from-purple-500/15 to-indigo-500/15 rounded-full blur-3xl pointer-events-none"></div>

                    <!-- Header -->
                    <div class="px-5 sm:px-6 py-4 sm:py-5 bg-gradient-to-r from-slate-900 via-amber-950 to-slate-900 text-white flex items-center justify-between relative overflow-hidden shrink-0">
                        <div class="absolute -right-10 -bottom-10 w-36 h-36 bg-amber-500/20 rounded-full blur-2xl pointer-events-none"></div>
                        
                        <div class="flex items-center gap-3 sm:gap-3.5 relative z-10 min-w-0">
                            <div class="w-10 h-10 sm:w-11 sm:h-11 rounded-2xl bg-gradient-to-tr from-amber-500 to-orange-500 flex items-center justify-center shadow-lg shadow-amber-500/40 text-white ring-2 ring-white/10 shrink-0">
                                <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 12v3l2 2"/>
                                </svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base sm:text-lg font-black text-white tracking-tight truncate">
                                    Jadwalkan Ulang (Reschedule) CBP
                                </h3>
                                <div class="flex items-center gap-1.5 sm:gap-2 mt-0.5 text-xs text-slate-300 flex-wrap">
                                    <span class="font-mono font-bold bg-white/15 px-2 py-0.5 rounded-md text-amber-300 text-[11px] sm:text-xs">{{ selectedRescheduleCbp?.cbp_number || '-' }}</span>
                                    <span class="text-slate-400">•</span>
                                    <span class="text-slate-300 font-medium text-[11px] sm:text-xs">Penyesuaian Jadwal & Personel</span>
                                </div>
                            </div>
                        </div>

                        <button @click="closeRescheduleModal" class="relative z-10 text-slate-300 hover:text-white bg-white/10 hover:bg-white/20 p-2 rounded-xl transition-all duration-200 hover:rotate-90 shrink-0 ml-2">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Form Content -->
                    <form @submit.prevent="submitReschedule" class="flex flex-col relative z-10 flex-1 overflow-hidden">
                        <div class="p-4 sm:p-6 space-y-4 overflow-y-auto custom-scrollbar bg-slate-50/60 flex-1">
                            
                            <!-- Customer & Hardware Snapshot -->
                            <div v-if="selectedRescheduleCbp?.customer" class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3">
                                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 border-b border-slate-100 pb-3">
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-base font-black text-slate-900">{{ selectedRescheduleCbp.customer.name }}</span>
                                            <span class="font-mono text-xs font-bold bg-slate-100 text-slate-700 px-2 py-0.5 rounded-md border border-slate-200">
                                                {{ selectedRescheduleCbp.customer.customer_code || '-' }}
                                            </span>
                                        </div>
                                        <div class="text-xs text-slate-500 flex flex-wrap items-center gap-1.5 mt-1 font-medium">
                                            <span class="inline-flex items-center gap-1 text-blue-700 font-bold bg-blue-50 px-2 py-0.5 rounded-md border border-blue-100 shrink-0">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                {{ selectedRescheduleCbp.customer.area_model?.name || selectedRescheduleCbp.customer.area || '-' }}
                                            </span>
                                            <span class="text-slate-400">•</span>
                                            <span class="text-slate-600 break-words">{{ selectedRescheduleCbp.customer.address || '-' }}</span>
                                        </div>
                                    </div>

                                    <a v-if="selectedRescheduleCbp.customer.phone" 
                                       :href="'https://wa.me/' + formatWaNumber(selectedRescheduleCbp.customer.phone)" 
                                       target="_blank" 
                                       class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 text-xs font-bold transition-all shadow-sm shrink-0 self-start"
                                       title="Hubungi Pelanggan via WhatsApp">
                                        <svg class="w-4 h-4 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                                        <span>WA Pelanggan</span>
                                    </a>
                                </div>

                                <!-- Schedule Comparison Banner -->
                                <div class="bg-gradient-to-r from-amber-50/90 via-orange-50/70 to-amber-50/90 border border-amber-200/90 rounded-xl p-3 text-xs">
                                    <div class="text-[10px] font-black uppercase tracking-wider text-amber-900 mb-2 flex items-center justify-between">
                                        <span class="flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            Pergeseran Jadwal Pencabutan:
                                        </span>
                                        <span v-if="selectedRescheduleCbp.reschedule_count > 0" class="text-amber-800 bg-amber-100/80 px-2 py-0.5 rounded-md font-bold">
                                            Reschedule ke-{{ selectedRescheduleCbp.reschedule_count + 1 }}
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-[1fr,auto,1fr] items-center gap-2">
                                        <div class="bg-white/95 px-3 py-2 rounded-xl border border-amber-200 shadow-2xs">
                                            <span class="text-[10px] text-slate-400 block font-semibold uppercase tracking-wider">Jadwal Lama:</span>
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-bold text-slate-800 text-xs">{{ formatDisplayDate(selectedRescheduleCbp.scheduled_date) }}</span>
                                                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded" :class="getScheduleDateTextColor(selectedRescheduleCbp.scheduled_date, selectedRescheduleCbp.status)">
                                                    ({{ getScheduleBadgeLabel(selectedRescheduleCbp.scheduled_date, selectedRescheduleCbp.status) }})
                                                </span>
                                            </div>
                                        </div>
                                        <div class="flex items-center justify-center text-amber-600 font-black">
                                            <svg class="w-5 h-5 hidden sm:block" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                            <svg class="w-5 h-5 block sm:hidden rotate-90 my-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M13 7l5 5m0 0l-5 5m5-5H6"/></svg>
                                        </div>
                                        <div class="bg-gradient-to-r from-amber-600 to-orange-600 text-white px-3 py-2 rounded-xl shadow-sm">
                                            <span class="text-[10px] text-amber-200 block font-semibold uppercase tracking-wider">Jadwal Baru:</span>
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-bold text-white text-xs">{{ formatDisplayDate(rescheduleForm.scheduled_date) }}</span>
                                                <span class="text-[10px] font-medium text-amber-100 bg-white/20 px-1.5 py-0.5 rounded">
                                                    {{ getDaysDifferenceText(selectedRescheduleCbp.scheduled_date, rescheduleForm.scheduled_date) }}
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Tanggal Pencabutan Baru -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3">
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <label class="text-xs font-black text-slate-800 uppercase tracking-wider flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        TANGGAL PENCABUTAN BARU <span class="text-rose-500">*</span>
                                    </label>
                                    <span v-if="rescheduleForm.scheduled_date" class="text-[11px] font-bold text-amber-800 bg-amber-50 border border-amber-200 px-2.5 py-0.5 rounded-full animate-fade-in-up">
                                        {{ formatFullIndonesianDate(rescheduleForm.scheduled_date) }}
                                    </span>
                                </div>

                                <div class="space-y-2.5">
                                    <div class="relative">
                                        <input 
                                            type="date" 
                                            v-model="rescheduleForm.scheduled_date" 
                                            required
                                            class="w-full text-xs font-bold text-slate-800 px-3.5 py-2.5 bg-slate-50/80 hover:bg-white border-2 border-slate-200 rounded-xl focus:border-amber-500 focus:ring-4 focus:ring-amber-500/10 focus:outline-none transition-all cursor-pointer shadow-2xs"
                                        />
                                    </div>
                                    <div class="grid grid-cols-3 sm:grid-cols-5 gap-1.5 sm:gap-2">
                                        <button 
                                            type="button" 
                                            @click="setRescheduleDatePreset(0)" 
                                            class="px-2 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isRescheduleDatePresetActive(0) ? 'bg-amber-600 text-white border-amber-600 shadow-sm ring-2 ring-amber-500/20' : 'bg-slate-50 hover:bg-amber-50 text-slate-700 border-slate-200 hover:border-amber-300'"
                                        >
                                            ⚡ Hari Ini
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setRescheduleDatePreset(1)" 
                                            class="px-2 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isRescheduleDatePresetActive(1) ? 'bg-amber-600 text-white border-amber-600 shadow-sm ring-2 ring-amber-500/20' : 'bg-slate-50 hover:bg-amber-50 text-slate-700 border-slate-200 hover:border-amber-300'"
                                        >
                                            📅 Besok
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setRescheduleDatePreset(2)" 
                                            class="px-2 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isRescheduleDatePresetActive(2) ? 'bg-amber-600 text-white border-amber-600 shadow-sm ring-2 ring-amber-500/20' : 'bg-slate-50 hover:bg-amber-50 text-slate-700 border-slate-200 hover:border-amber-300'"
                                        >
                                            📆 Lusa
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setRescheduleDatePreset(3)" 
                                            class="px-2 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isRescheduleDatePresetActive(3) ? 'bg-amber-600 text-white border-amber-600 shadow-sm ring-2 ring-amber-500/20' : 'bg-slate-50 hover:bg-amber-50 text-slate-700 border-slate-200 hover:border-amber-300'"
                                        >
                                            ⏱️ +3 Hari
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="setRescheduleDatePreset(7)" 
                                            class="col-span-2 sm:col-span-1 px-2 py-2 text-xs font-bold rounded-xl border transition-all select-none text-center truncate"
                                            :class="isRescheduleDatePresetActive(7) ? 'bg-amber-600 text-white border-amber-600 shadow-sm ring-2 ring-amber-500/20' : 'bg-slate-50 hover:bg-amber-50 text-slate-700 border-slate-200 hover:border-amber-300'"
                                        >
                                            🗓️ +1 Minggu
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Alasan Jadwal Ulang (Reschedule Reason) -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-2.5">
                                <label class="text-xs font-black text-slate-800 uppercase tracking-wider block">
                                    ALASAN JADWAL ULANG / RESCHEDULE <span class="text-rose-500">*</span>
                                </label>
                                <textarea 
                                    v-model="rescheduleForm.reschedule_reason" 
                                    rows="2" 
                                    required
                                    placeholder="Contoh: Pelanggan meminta tunda karena sedang di luar kota / Rumah kosong..."
                                    class="w-full text-xs rounded-xl border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 placeholder:text-slate-400 transition-all p-3"
                                ></textarea>
                                
                                <!-- Quick Preset Chips -->
                                <div class="flex items-center gap-1.5 flex-wrap pt-0.5">
                                    <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mr-1">Preset Cepat:</span>
                                    <button type="button" 
                                            @click="addRescheduleReason('Pelanggan Tidak Ada di Rumah')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-600 border border-slate-200 rounded-lg px-2 py-1 transition-all">
                                        🏠 Rumah Kosong
                                    </button>
                                    <button type="button" 
                                            @click="addRescheduleReason('Pelanggan Meminta Tunda')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-600 border border-slate-200 rounded-lg px-2 py-1 transition-all">
                                        📞 Pelanggan Minta Tunda
                                    </button>
                                    <button type="button" 
                                            @click="addRescheduleReason('Cuaca Buruk / Hujan Lebat')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-600 border border-slate-200 rounded-lg px-2 py-1 transition-all">
                                        🌧️ Kendala Cuaca
                                    </button>
                                    <button type="button" 
                                            @click="addRescheduleReason('Jadwal Terlewat / Re-alokasi Lapangan')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-600 border border-slate-200 rounded-lg px-2 py-1 transition-all">
                                        ⏳ Jadwal Terlewat
                                    </button>
                                    <button type="button" 
                                            @click="addRescheduleReason('Teknisi Terkendala / Overload')" 
                                            class="text-[10px] font-semibold bg-slate-100 hover:bg-amber-50 hover:text-amber-800 text-slate-600 border border-slate-200 rounded-lg px-2 py-1 transition-all">
                                        🔧 Teknisi Overload
                                    </button>
                                </div>
                            </div>

                            <!-- Opsi Penugasan Personel Lapangan (Teknisi) -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-3">
                                <label class="text-xs font-black text-slate-800 uppercase tracking-wider block">
                                    PENGATURAN TEKNISI LAPANGAN
                                </label>

                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                                    <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all"
                                           :class="rescheduleForm.technician_mode === 'keep' ? 'bg-amber-50/70 border-amber-300 text-amber-900 font-bold shadow-2xs' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'">
                                        <input type="radio" v-model="rescheduleForm.technician_mode" value="keep" class="text-amber-600 focus:ring-amber-500">
                                        <span class="text-xs">Tetap (Pertahankan)</span>
                                    </label>
                                    <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all"
                                           :class="rescheduleForm.technician_mode === 'change' ? 'bg-amber-50/70 border-amber-300 text-amber-900 font-bold shadow-2xs' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'">
                                        <input type="radio" v-model="rescheduleForm.technician_mode" value="change" class="text-amber-600 focus:ring-amber-500">
                                        <span class="text-xs">Ganti / Pilih Teknisi</span>
                                    </label>
                                    <label class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all"
                                           :class="rescheduleForm.technician_mode === 'reset' ? 'bg-amber-50/70 border-amber-300 text-amber-900 font-bold shadow-2xs' : 'bg-slate-50 border-slate-200 text-slate-600 hover:bg-slate-100'">
                                        <input type="radio" v-model="rescheduleForm.technician_mode" value="reset" class="text-amber-600 focus:ring-amber-500">
                                        <span class="text-xs">Reset (Jadikan Pending)</span>
                                    </label>
                                </div>

                                <!-- Info Teknisi Saat Ini (Mode Keep) -->
                                <div v-if="rescheduleForm.technician_mode === 'keep'" class="text-xs text-slate-600 bg-slate-50 p-2.5 rounded-xl border border-slate-200/80">
                                    <span class="font-bold text-slate-700">Teknisi Saat Ini:</span> 
                                    {{ selectedRescheduleCbp?.technicians?.map(t => t.name).join(', ') || 'Belum ada teknisi ditugaskan (Status tetap Pending)' }}
                                </div>

                                <!-- Selector Teknisi Baru (Mode Change) -->
                                <div v-if="rescheduleForm.technician_mode === 'change'" class="space-y-2 pt-1">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[11px] font-bold text-slate-500">Pilih personel baru:</span>
                                        <div class="flex items-center gap-1.5 text-xs font-bold">
                                            <button type="button" @click="rescheduleForm.technicians = technicians ? technicians.map(t => Number(t.id)) : []" class="text-blue-600 hover:text-blue-800 text-[11px]">Pilih Semua</button>
                                            <span class="text-slate-300">|</span>
                                            <button type="button" @click="rescheduleForm.technicians = []" class="text-slate-500 hover:text-rose-600 text-[11px]">Reset</button>
                                        </div>
                                    </div>

                                    <div class="relative" v-click-outside="() => showRescheduleTechDropdown = false">
                                        <div @click="showRescheduleTechDropdown = !showRescheduleTechDropdown" 
                                             class="w-full min-h-[48px] px-3.5 py-2 bg-slate-50/80 hover:bg-white border-2 border-slate-200 rounded-xl text-sm cursor-pointer flex items-center justify-between hover:border-amber-400 transition-all">
                                            <div class="flex flex-wrap gap-1.5 flex-1 items-center">
                                                <template v-if="rescheduleForm.technicians.length">
                                                    <div v-for="(tId, idx) in rescheduleForm.technicians" :key="tId" 
                                                         class="inline-flex items-center gap-1.5 bg-amber-50 text-amber-900 px-2 py-0.5 rounded-lg text-xs font-bold border border-amber-200">
                                                        <span>{{ getTechnicianName(tId) }}</span>
                                                        <span @click.stop="toggleRescheduleTech(tId)" class="hover:text-rose-600 cursor-pointer">✕</span>
                                                    </div>
                                                </template>
                                                <span v-else class="text-slate-400 text-xs">Klik untuk memilih teknisi...</span>
                                            </div>
                                            <svg class="w-4 h-4 text-slate-400 transition-transform" :class="{'rotate-180': showRescheduleTechDropdown}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                        </div>

                                        <div v-if="showRescheduleTechDropdown" class="absolute z-50 w-full mt-1 bg-white border border-slate-200 rounded-xl shadow-lg max-h-56 overflow-hidden flex flex-col">
                                            <div class="p-2 border-b border-slate-100 bg-slate-50">
                                                <input v-model="rescheduleTechSearch" type="text" placeholder="Cari nama teknisi..." class="w-full px-2.5 py-1 text-xs border border-slate-200 rounded-lg focus:outline-none focus:border-amber-500">
                                            </div>
                                            <div class="p-1 space-y-1 overflow-y-auto max-h-44 custom-scrollbar">
                                                <div v-for="tech in filteredRescheduleTechnicians" :key="tech.id" 
                                                     @click="toggleRescheduleTech(tech.id)" 
                                                     class="flex items-center justify-between p-2 rounded-lg cursor-pointer text-xs transition-colors"
                                                     :class="isRescheduleTechSelected(tech.id) ? 'bg-amber-50 font-bold text-amber-900' : 'hover:bg-slate-50 text-slate-700'">
                                                    <span>{{ tech.name }}</span>
                                                    <span v-if="isRescheduleTechSelected(tech.id)" class="text-amber-600">✓</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Catatan Tambahan (Opsional) -->
                            <div class="bg-white rounded-2xl p-4 border border-slate-200/80 shadow-sm space-y-2">
                                <label class="text-xs font-black text-slate-800 uppercase tracking-wider block">
                                    CATATAN TAMBAHAN (OPSIONAL)
                                </label>
                                <textarea 
                                    v-model="rescheduleForm.notes" 
                                    rows="2" 
                                    placeholder="Catatan tambahan untuk tim lapangan..."
                                    class="w-full text-xs rounded-xl border-slate-200 focus:border-amber-500 focus:ring-2 focus:ring-amber-500/20 placeholder:text-slate-400 transition-all p-3"
                                ></textarea>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-5 sm:px-6 py-4 bg-white border-t border-slate-100 flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-between gap-3 z-10 shrink-0">
                            <button 
                                type="button" 
                                @click="shareRescheduleWhatsApp(selectedRescheduleCbp, rescheduleForm.scheduled_date, rescheduleForm.reschedule_reason)" 
                                class="w-full sm:w-auto justify-center px-4 py-2.5 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-xl transition-colors inline-flex items-center gap-1.5 shadow-2xs shrink-0"
                                title="Buka Template Pesan WhatsApp Reschedule"
                            >
                                <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                                <span>WA Reschedule</span>
                            </button>

                            <div class="flex items-center gap-2 sm:gap-2.5 w-full sm:w-auto justify-end">
                                <button type="button" @click="closeRescheduleModal" class="flex-1 sm:flex-initial px-4 sm:px-5 py-2.5 text-xs font-bold text-slate-600 hover:bg-slate-100 rounded-xl transition-colors text-center">
                                    Batal
                                </button>
                                <button type="submit" 
                                        :disabled="rescheduleForm.processing || !rescheduleForm.scheduled_date || !rescheduleForm.reschedule_reason" 
                                        class="flex-1 sm:flex-initial justify-center bg-gradient-to-r from-amber-600 via-orange-600 to-amber-700 hover:from-amber-700 hover:to-orange-700 text-white font-bold text-xs px-5 sm:px-6 py-2.5 rounded-xl shadow-lg shadow-amber-500/25 hover:shadow-amber-500/40 hover:-translate-y-0.5 active:translate-y-0 transition-all disabled:opacity-50 disabled:hover:translate-y-0 disabled:shadow-none disabled:cursor-not-allowed flex items-center gap-2 text-center whitespace-nowrap">
                                    <svg v-if="rescheduleForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    <span>{{ rescheduleForm.processing ? 'Menyimpan...' : 'Simpan & Jadwal Ulang' }}</span>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- History Modal -->
        <Teleport to="body">
            <div v-if="showHistoryModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4 sm:p-0">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm transition-opacity" @click="closeHistoryModal"></div>
                <div class="bg-white rounded-2xl shadow-2xl w-full max-w-lg relative z-10 animate-fade-in-up">
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gray-50/50">
                        <h3 class="text-lg font-bold text-gray-900">Riwayat CBP</h3>
                        <button @click="closeHistoryModal" class="text-gray-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-xl transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="p-6 max-h-[60vh] overflow-y-auto custom-scrollbar">
                        <div v-if="!selectedHistoryCbp?.audit_logs || selectedHistoryCbp.audit_logs.length === 0" class="text-center py-8 text-gray-500">
                            Tidak ada riwayat ditemukan.
                        </div>
                        <div v-else class="space-y-6 relative before:absolute before:inset-0 before:ml-5 before:-translate-x-px md:before:mx-auto md:before:translate-x-0 before:h-full before:w-0.5 before:bg-gradient-to-b before:from-transparent before:via-gray-200 before:to-transparent">
                            <div v-for="log in selectedHistoryCbp.audit_logs" :key="log.id" class="relative flex items-center justify-between md:justify-normal md:odd:flex-row-reverse group is-active">
                                <div class="flex items-center justify-center w-10 h-10 rounded-full border-4 border-white bg-indigo-100 text-indigo-600 shadow shrink-0 md:order-1 md:group-odd:-translate-x-1/2 md:group-even:translate-x-1/2 z-10 relative">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </div>
                                <div class="w-[calc(100%-4rem)] md:w-[calc(50%-2.5rem)] bg-white p-4 rounded-xl border border-gray-100 shadow-sm relative">
                                    <div class="flex items-center justify-between mb-1">
                                        <div class="font-bold text-gray-900 text-sm">{{ log.action }}</div>
                                        <div class="text-[10px] text-gray-500 font-mono">{{ new Date(log.created_at).toLocaleString('id-ID') }}</div>
                                    </div>
                                    <div class="text-xs text-gray-600 mb-2">{{ log.notes }}</div>
                                    <div class="flex items-center gap-2 mt-2 pt-2 border-t border-gray-50">
                                        <span class="text-[10px] font-medium text-gray-500">Oleh: <span class="text-gray-700 font-bold">{{ log.user_name }}</span></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Floating Action Dropdown Menu (Titik 3) -->
        <Teleport to="body">
            <div 
                v-if="activeActionRow" 
                class="fixed inset-0 z-[120]" 
                @click="closeActionMenu" 
                @contextmenu.prevent="closeActionMenu"
            >
                <div 
                    :style="{ top: `${actionMenuPos.top}px`, left: `${actionMenuPos.left}px` }"
                    class="fixed w-60 bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-slate-200/90 py-1.5 z-[121] text-xs divide-y divide-slate-100 animate-fade-in-up"
                    @click.stop
                >
                    <!-- Header Info Singkat Tiket -->
                    <div class="px-3 py-2 bg-slate-50/70 -mt-1.5 rounded-t-2xl border-b border-slate-100 flex items-center justify-between">
                        <div class="min-w-0 flex-1">
                            <div class="text-[9px] font-mono font-bold text-slate-400 uppercase tracking-wider">Aksi CBP</div>
                            <div class="text-xs font-bold text-slate-900 truncate">{{ activeActionRow.cbp_number }}</div>
                            <div class="text-[11px] text-slate-500 truncate">{{ activeActionRow.customer?.name || '-' }}</div>
                        </div>
                        <span 
                            class="px-2 py-0.5 rounded-full text-[9px] font-bold border shrink-0"
                            :class="{
                                'bg-orange-50 text-orange-700 border-orange-200': activeActionRow.status === 'pending',
                                'bg-blue-50 text-blue-700 border-blue-200': activeActionRow.status === 'assigned',
                                'bg-emerald-50 text-emerald-700 border-emerald-200': activeActionRow.status === 'completed'
                            }"
                        >
                            {{ activeActionRow.status === 'pending' ? 'Pending' : activeActionRow.status === 'assigned' ? 'Ditugaskan' : 'Selesai' }}
                        </span>
                    </div>

                    <!-- Grup 1: Penugasan & Reschedule -->
                    <div class="py-1">
                        <!-- Tugaskan Teknisi (Pending) -->
                        <button 
                            v-if="activeActionRow.status === 'pending' && can('cbp_btn_assign')" 
                            type="button" 
                            @click="runAction((row) => openAssignModal(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-blue-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 group-hover:bg-blue-100 flex items-center justify-center shrink-0 border border-blue-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-blue-800">Tugaskan Teknisi</div>
                                <div class="text-[10px] text-slate-400">Atur personel lapangan</div>
                            </div>
                        </button>

                        <!-- Ubah Teknisi (Assigned) -->
                        <button 
                            v-if="activeActionRow.status === 'assigned' && can('cbp_btn_assign')" 
                            type="button" 
                            @click="runAction((row) => openAssignModal(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-orange-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-orange-50 text-orange-600 group-hover:bg-orange-100 flex items-center justify-center shrink-0 border border-orange-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-orange-800">Ubah Teknisi</div>
                                <div class="text-[10px] text-slate-400">Ganti personel tugas</div>
                            </div>
                        </button>

                        <!-- Reschedule (Jadwalkan Ulang) -->
                        <button 
                            v-if="can(['cbp_btn_reschedule', 'cbp_btn_assign', 'cbp_manage'])" 
                            type="button" 
                            @click="runAction((row) => openRescheduleModal(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-amber-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 group-hover:bg-amber-100 flex items-center justify-center shrink-0 border border-amber-100 transition-colors">
                                <svg class="w-3.5 h-3.5 transition-transform duration-200 group-hover:rotate-12" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 12v3l2 2"/>
                                </svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-amber-800">Reschedule Jadwal</div>
                                <div class="text-[10px] text-slate-400">Atur ulang tanggal cabut</div>
                            </div>
                        </button>
                    </div>

                    <!-- Grup 2: Laporan & WhatsApp -->
                    <div class="py-1">
                        <!-- Lapor Eksekusi (Assigned) -->
                        <Link 
                            v-if="activeActionRow.status === 'assigned' && can('cbp_btn_report')" 
                            :href="'/cbp/laporan?search=' + activeActionRow.cbp_number" 
                            @click="closeActionMenu"
                            class="w-full text-left px-3 py-2 hover:bg-teal-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-teal-50 text-teal-600 group-hover:bg-teal-100 flex items-center justify-center shrink-0 border border-teal-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-teal-800">Lapor Hasil Eksekusi</div>
                                <div class="text-[10px] text-slate-400">Input material & bukti</div>
                            </div>
                        </Link>

                        <!-- Detail Laporan Selesai (Completed) -->
                        <Link 
                            v-else-if="activeActionRow.status === 'completed'" 
                            :href="'/cbp/laporan?search=' + activeActionRow.cbp_number" 
                            @click="closeActionMenu"
                            class="w-full text-left px-3 py-2 hover:bg-emerald-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 group-hover:bg-emerald-100 flex items-center justify-center shrink-0 border border-emerald-100 transition-colors">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-emerald-800">Detail Laporan Selesai</div>
                                <div class="text-[10px] text-slate-400">Lihat bukti & retur gudang</div>
                            </div>
                        </Link>

                        <!-- WhatsApp Share -->
                        <button 
                            type="button" 
                            @click="runAction((row) => shareWhatsApp(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-emerald-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-600 group-hover:bg-emerald-100 flex items-center justify-center shrink-0 border border-emerald-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-emerald-800">Kirim WA Disposisi</div>
                                <div class="text-[10px] text-slate-400">Share info ke WhatsApp</div>
                            </div>
                        </button>

                        <!-- Detail Pelanggan -->
                        <button 
                            type="button" 
                            @click="runAction((row) => openCustomerModal((row || activeActionRow)?.customer))"
                            class="w-full text-left px-3 py-2 hover:bg-blue-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-blue-50 text-blue-600 group-hover:bg-blue-100 flex items-center justify-center shrink-0 border border-blue-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" /></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-blue-800">Detail Pelanggan</div>
                                <div class="text-[10px] text-slate-400">Info kontak, lokasi & KTP</div>
                            </div>
                        </button>
                    </div>

                    <!-- Grup 3: Riwayat & Batalkan -->
                    <div class="py-1">
                        <!-- Riwayat CBP -->
                        <button 
                            type="button" 
                            @click="runAction((row) => openHistoryModal(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-indigo-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-indigo-50 text-indigo-600 group-hover:bg-indigo-100 flex items-center justify-center shrink-0 border border-indigo-100 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-slate-800 group-hover:text-indigo-800">Riwayat CBP</div>
                                <div class="text-[10px] text-slate-400">Audit log & kronologi</div>
                            </div>
                        </button>

                        <!-- Tarik ke Antrean Request Cabut -->
                        <button 
                            v-if="activeActionRow.status !== 'completed' && activeActionRow.status !== 'canceled'" 
                            type="button" 
                            @click="runAction((row) => retractFromSchedule(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-amber-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-amber-50 text-amber-600 group-hover:bg-amber-100 flex items-center justify-center shrink-0 border border-amber-200 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-amber-700 group-hover:text-amber-800">Tarik ke Request Cabut</div>
                                <div class="text-[10px] text-slate-400">Batal jadwal & kembali ke antrean</div>
                            </div>
                        </button>

                        <!-- Batal Stop Permanen / Batalkan CBP & Reaktivasi Pelanggan -->
                        <button 
                            v-if="activeActionRow.status !== 'completed' && activeActionRow.status !== 'canceled'" 
                            type="button" 
                            @click="runAction((row) => openCancelModal(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-rose-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-7 h-7 rounded-lg bg-rose-50 text-rose-600 group-hover:bg-rose-100 flex items-center justify-center shrink-0 border border-rose-200 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-rose-700 group-hover:text-rose-800">Batal Stop Permanen (Reaktivasi)</div>
                                <div class="text-[10px] text-slate-400">Pelanggan lanjut & aktifkan kembali</div>
                            </div>
                        </button>

                        <!-- Hapus Tiket CBP (Misal Tiket Invalid / Belum Pasang) -->
                        <button 
                            v-if="can('cbp_btn_delete') || can('cbp_manage')" 
                            type="button" 
                            @click="runAction((row) => deleteCbp(row || activeActionRow))"
                            class="w-full text-left px-3 py-2 hover:bg-red-50/80 text-slate-700 flex items-center gap-2.5 transition-colors font-medium group cursor-pointer border-t border-slate-100 mt-1"
                        >
                            <div class="w-7 h-7 rounded-lg bg-red-50 text-red-600 group-hover:bg-red-100 flex items-center justify-center shrink-0 border border-red-200 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </div>
                            <div>
                                <div class="font-bold text-xs text-red-700 group-hover:text-red-800">Hapus Tiket CBP</div>
                                <div class="text-[10px] text-slate-400">Hapus permanen dari sistem</div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Quick Detail & Edit Customer Modal -->
        <CustomerQuickDetailModal
            :show="showCustomerModal"
            :customer="selectedCustomer"
            @close="showCustomerModal = false"
            @updated="onCustomerUpdated"
        />
    </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, watch } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/Composables/usePermission';
import CustomerQuickDetailModal from '@/Components/CustomerQuickDetailModal.vue';
import Swal from 'sweetalert2';

const { can } = usePermission();

// Customer Detail Modal State
const showCustomerModal = ref(false);
const selectedCustomer = ref(null);

const openCustomerModal = (customer) => {
    if (!customer) return;
    selectedCustomer.value = customer;
    showCustomerModal.value = true;
};

const onCustomerUpdated = (updatedCust) => {
    if (!updatedCust) return;
    selectedCustomer.value = updatedCust;
    if (props.requests?.data) {
        props.requests.data.forEach((req) => {
            if (req.customer && req.customer.id === updatedCust.id) {
                req.customer = { ...req.customer, ...updatedCust };
            }
        });
    }
};

const props = defineProps({
    requests: Object,
    counts: Object,
    technicians: Array,
    areas: Array,
    filters: Object,
});

const search = ref(props.filters?.search || '');
const filterStatus = ref(props.filters?.status || '');
const filterArea = ref(props.filters?.area_id || '');
const filterDate = ref(props.filters?.scheduled_date || '');

let searchDebounceTimeout = null;

const hasActiveFilters = computed(() => {
    return !!(search.value || filterStatus.value || filterArea.value || filterDate.value);
});

function debouncedSearch() {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
    searchDebounceTimeout = setTimeout(() => {
        performSearch();
    }, 400);
}

function performSearchImmediately() {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
    performSearch();
}

function clearSearch() {
    search.value = '';
    performSearchImmediately();
}

function clearDate() {
    filterDate.value = '';
    performSearchImmediately();
}

function filterByStatus(status) {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
    if (status === 'all') {
        filterStatus.value = '';
    } else if (filterStatus.value === status) {
        filterStatus.value = '';
    } else {
        filterStatus.value = status;
    }
    performSearch();
}

function performSearch() {
    router.get('/cbp/jadwal', {
        search: search.value ? search.value.trim() : undefined,
        status: filterStatus.value || undefined,
        area_id: filterArea.value || undefined,
        scheduled_date: filterDate.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
    search.value = '';
    filterStatus.value = '';
    filterArea.value = '';
    filterDate.value = '';
    router.get('/cbp/jadwal', {}, { preserveState: true, preserveScroll: true });
}

watch(() => props.filters, (newFilters) => {
    if (!newFilters) return;
    search.value = newFilters.search || '';
    filterStatus.value = newFilters.status || '';
    filterArea.value = newFilters.area_id || '';
    filterDate.value = newFilters.scheduled_date || '';
}, { deep: true });

onUnmounted(() => {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
});

// Click outside directive implementation
const vClickOutside = {
    mounted(el, binding) {
        el.clickOutsideEvent = (event) => {
            if (!(el === event.target || el.contains(event.target))) {
                binding.value();
            }
        };
        document.body.addEventListener('click', el.clickOutsideEvent);
    },
    unmounted(el) {
        document.body.removeEventListener('click', el.clickOutsideEvent);
    }
};

// Smart Date Helpers
function getIsoDate(offsetDays = 0) {
    const d = new Date();
    d.setDate(d.getDate() + offsetDays);
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function setScheduleDatePreset(offsetDays) {
    assignForm.scheduled_date = getIsoDate(offsetDays);
}

function isDatePresetActive(offsetDays) {
    return assignForm.scheduled_date === getIsoDate(offsetDays);
}

const indonesianMonths = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const indonesianDays = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function formatFullIndonesianDate(dateStr) {
    if (!dateStr) return '-';
    const cleanStr = String(dateStr).substring(0, 10);
    const parts = cleanStr.split('-');
    if (parts.length !== 3) return cleanStr;
    const y = Number(parts[0]);
    const m = Number(parts[1]);
    const d = Number(parts[2]);
    if (!y || !m || !d) return cleanStr;
    const dateObj = new Date(y, m - 1, d);
    const dayName = indonesianDays[dateObj.getDay()] || '';
    const monthName = indonesianMonths[m - 1] || '';
    return `${dayName}, ${d} ${monthName} ${y}`;
}

function formatDisplayDate(dateStr) {
    if (!dateStr) return '-';
    const cleanStr = String(dateStr).substring(0, 10);
    const parts = cleanStr.split('-');
    if (parts.length !== 3) return cleanStr;
    const y = Number(parts[0]);
    const m = Number(parts[1]);
    const d = Number(parts[2]);
    if (!y || !m || !d) return cleanStr;
    const shortMonths = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${d} ${shortMonths[m - 1]} ${y}`;
}

function getScheduleBadgeLabel(dateStr, status) {
    if (!dateStr) return 'Belum Dijadwalkan';
    const cleanStr = String(dateStr).substring(0, 10);
    const today = getIsoDate(0);
    const tomorrow = getIsoDate(1);
    
    if (cleanStr === today) return '⚡ Hari Ini';
    if (cleanStr === tomorrow) return '📅 Besok';
    if (cleanStr < today && status !== 'completed') return '⚠️ Terlewat';
    return '📆 Terjadwal';
}

function getScheduleBadgeClass(dateStr, status) {
    if (!dateStr) return 'bg-slate-100 text-slate-600 border-slate-200';
    const cleanStr = String(dateStr).substring(0, 10);
    const today = getIsoDate(0);
    const tomorrow = getIsoDate(1);

    if (cleanStr === today) return 'bg-cyan-50 text-cyan-800 border-cyan-200';
    if (cleanStr === tomorrow) return 'bg-blue-50 text-blue-800 border-blue-200';
    if (cleanStr < today && status !== 'completed') return 'bg-rose-50 text-rose-800 border-rose-200';
    return 'bg-emerald-50 text-emerald-800 border-emerald-200';
}

function getScheduleDotClass(dateStr, status) {
    if (!dateStr) return 'bg-slate-400';
    const cleanStr = String(dateStr).substring(0, 10);
    const today = getIsoDate(0);
    const tomorrow = getIsoDate(1);

    if (cleanStr === today) return 'bg-cyan-500 animate-pulse';
    if (cleanStr === tomorrow) return 'bg-blue-500';
    if (cleanStr < today && status !== 'completed') return 'bg-rose-500 animate-pulse';
    return 'bg-emerald-500';
}

function getScheduleDateTextColor(dateStr, status) {
    if (!dateStr) return 'text-slate-500';
    const cleanStr = String(dateStr).substring(0, 10);
    const today = getIsoDate(0);

    if (cleanStr < today && status !== 'completed') return 'text-rose-700';
    if (cleanStr === today) return 'text-cyan-700';
    return 'text-slate-800';
}

// Assign Modal (Smart & Interactive)
const showAssignModal = ref(false);
const showDropdown = ref(false);
const selectedCbp = ref(null);
const techSearch = ref('');
const copiedSn = ref(false);

const assignForm = useForm({
    technicians: [],
    notes: '',
    scheduled_date: '',
});

const avatarGradients = [
    'from-blue-600 to-indigo-600',
    'from-indigo-600 to-purple-600',
    'from-emerald-600 to-teal-600',
    'from-violet-600 to-fuchsia-600',
    'from-amber-600 to-orange-600',
    'from-cyan-600 to-blue-600',
    'from-rose-600 to-pink-600',
];

function getAvatarGradient(index) {
    return avatarGradients[index % avatarGradients.length];
}

const filteredTechnicians = computed(() => {
    if (!props.technicians) return [];
    if (!techSearch.value.trim()) return props.technicians;
    const q = techSearch.value.toLowerCase();
    return props.technicians.filter(t => t.name.toLowerCase().includes(q));
});

function openAssignModal(req) {
    const target = req || activeActionRow.value || selectedCbp.value;
    if (!target) return;
    selectedCbp.value = target;
    // Tiket yang baru masuk / pending (belum pernah di-assign secara resmi) HARUS selalu mulai dalam keadaan kosong (0 Terpilih),
    // sehingga Kepala Teknisi / Admin bebas memilih teknisi lapangan tanpa ada yang terpilih otomatis secara prematur.
    if (target.status === 'assigned' && target.technicians && target.technicians.length) {
        assignForm.technicians = target.technicians.map(t => Number(t.id));
    } else {
        assignForm.technicians = [];
    }
    assignForm.notes = target.notes || '';
    assignForm.scheduled_date = target.scheduled_date ? String(target.scheduled_date).substring(0, 10) : getIsoDate(0);
    techSearch.value = '';
    copiedSn.value = false;
    showAssignModal.value = true;
    showDropdown.value = false;
}

function closeAssignModal() {
    showAssignModal.value = false;
    showDropdown.value = false;
    selectedCbp.value = null;
    techSearch.value = '';
    assignForm.reset();
}

function isTechnicianSelected(id) {
    const numId = Number(id);
    return assignForm.technicians.some(t => Number(t) === numId);
}

function toggleTechnician(id) {
    const numId = Number(id);
    const index = assignForm.technicians.findIndex(t => Number(t) === numId);
    if (index === -1) {
        assignForm.technicians.push(numId);
    } else {
        assignForm.technicians.splice(index, 1);
    }
}

function selectAllTechnicians() {
    assignForm.technicians = props.technicians ? props.technicians.map(t => Number(t.id)) : [];
}

function clearAllTechnicians() {
    assignForm.technicians = [];
}

function addInstruction(text) {
    if (!assignForm.notes) {
        assignForm.notes = text;
    } else if (!assignForm.notes.includes(text)) {
        assignForm.notes = assignForm.notes.trim() + '\n• ' + text;
    }
}

function copySn(sn) {
    if (!sn) return;
    navigator.clipboard.writeText(sn);
    copiedSn.value = true;
    setTimeout(() => {
        copiedSn.value = false;
    }, 2000);
}

function formatWaNumber(phone) {
    if (!phone) return '';
    let cleaned = String(phone).replace(/\D/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.substring(1);
    }
    return cleaned;
}

function submitAssign() {
    assignForm.post(`/cbp/${selectedCbp.value.id}/assign`, {
        preserveScroll: true,
        onSuccess: () => closeAssignModal(),
    });
}

function getTechnicianName(id) {
    const numId = Number(id);
    const tech = props.technicians?.find(t => Number(t.id) === numId);
    return tech ? tech.name : '';
}

function removeTechnician(id) {
    const numId = Number(id);
    assignForm.technicians = assignForm.technicians.filter(t => Number(t) !== numId);
}

// History Modal
const showHistoryModal = ref(false);
const selectedHistoryCbp = ref(null);

function openHistoryModal(cbp) {
    const target = cbp || activeActionRow.value || selectedHistoryCbp.value;
    if (!target) return;
    selectedHistoryCbp.value = target;
    showHistoryModal.value = true;
}

function closeHistoryModal() {
    showHistoryModal.value = false;
    selectedHistoryCbp.value = null;
}

// Tarik ke Request Cabut (Antrean Request)
function retractFromSchedule(req) {
    const target = req || activeActionRow.value;
    if (!target) return;

    Swal.fire({
        title: 'Tarik ke Request Cabut?',
        html: `Apakah Anda yakin ingin menarik tiket <b>${target.cbp_number}</b> (${target.customer?.name || 'Pelanggan'}) dari Jadwal CBP?<br><br><div class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-left text-xs text-amber-800 space-y-1"><p class="font-bold">Dampak Tindakan Ini:</p><ul class="list-disc list-inside space-y-0.5"><li>Jadwal pencabutan dan penugasan teknisi dibatalkan.</li><li>Tiket dipindahkan kembali ke <b>Antrean Request CBP (/cbp)</b> pada tab <i>Belum Dikirim ke Jadwal</i>.</li><li>Status pelanggan tetap <i>Berhenti/Terminated</i> sampai ada keputusan lebih lanjut.</li></ul></div>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#d97706',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Tarik ke Request!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(`/cbp/${target.id}/retract-schedule`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Ditarik!',
                        text: `Tiket ${target.cbp_number} telah dipindahkan kembali ke Antrean Request CBP.`,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    Swal.fire('Gagal!', err?.message || 'Gagal menarik tiket dari jadwal.', 'error');
                }
            });
        }
    });
}

// Batal Stop Permanen / Batalkan CBP & Reaktivasi Pelanggan
function openCancelModal(req) {
    const target = req || activeActionRow.value;
    if (!target) return;
    const custName = target.customer?.name || 'Pelanggan';

    Swal.fire({
        title: 'Batalkan Stop Permanen?',
        html: `
            <div class="text-left text-xs space-y-3">
                <p class="text-slate-600">
                    Pelanggan <b>${custName}</b> batal stop permanen? Tiket <b>${target.cbp_number}</b> akan dibatalkan resmi dan penugasan teknisi dicabut.
                </p>
                <div class="p-3 bg-emerald-50 border border-emerald-200 rounded-xl space-y-2">
                    <label class="flex items-center gap-2 cursor-pointer font-bold text-emerald-900">
                        <input type="checkbox" id="swal-reactivate-cust" checked class="w-4 h-4 text-emerald-600 rounded">
                        <span>Aktifkan Kembali Status Pelanggan (Reaktivasi)</span>
                    </label>
                    <p class="text-[11px] text-emerald-700 pl-6">
                        Status pelanggan akan otomatis diubah kembali menjadi <b>Aktif</b> (atau <i>Isolir</i> jika masih ada tagihan belum lunas) agar layanan internet dapat digunakan kembali.
                    </p>
                </div>
                <div>
                    <label class="block font-bold text-slate-700 mb-1">Alasan Pembatalan / Catatan:</label>
                    <input id="swal-cancel-reason" type="text" class="w-full px-3 py-2 border border-slate-300 rounded-lg text-xs" placeholder="Misal: Pelanggan melunasi tunggakan / lanjut berlangganan" value="Pelanggan tidak jadi stop permanen / lanjut berlangganan">
                </div>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Batalkan & Pulihkan!',
        cancelButtonText: 'Tutup',
        preConfirm: () => {
            const reasonInput = document.getElementById('swal-cancel-reason')?.value;
            const reactivateCust = document.getElementById('swal-reactivate-cust')?.checked;
            return {
                cancel_reason: reasonInput || 'Pelanggan tidak jadi stop permanen / lanjut berlangganan',
                reactivate_customer: reactivateCust !== false
            };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(`/cbp/${target.id}/cancel`, result.value, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Tiket Dibatalkan!',
                        text: `Tiket ${target.cbp_number} telah dibatalkan & status pelanggan berhasil dipulihkan.`,
                        timer: 2200,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    Swal.fire('Gagal!', err?.message || 'Gagal membatalkan tiket CBP.', 'error');
                }
            });
        }
    });
}

// Hapus Tiket CBP (Misal Tiket Invalid / Belum Pasang)
function deleteCbp(req) {
    const target = req || activeActionRow.value;
    if (!target) return;
    const custName = target.customer?.name || 'Pelanggan';

    Swal.fire({
        title: 'Hapus Tiket CBP?',
        html: `Apakah Anda yakin ingin menghapus tiket CBP <b>${target.cbp_number}</b> (${custName})?<br><br><div class="p-3 bg-red-50 border border-red-200 rounded-xl text-left text-xs text-red-800 space-y-1"><p class="font-bold">Perhatian:</p><ul class="list-disc list-inside space-y-0.5"><li>Tindakan ini permanen dan akan menghapus tiket CBP dari sistem.</li><li>Gunakan opsi ini jika tiket CBP dibuat karena kesalahan atau pelanggan belum pernah dipasang perangkat.</li></ul></div>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus Tiket!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(`/cbp/${target.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Tiket Berhasil Dihapus!',
                        text: `Tiket ${target.cbp_number} telah dihapus dari sistem.`,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    Swal.fire('Gagal!', err?.message || 'Gagal menghapus tiket CBP.', 'error');
                }
            });
        }
    });
}

// WhatsApp Dispatch to Lead Technician
function shareWhatsApp(req) {
    const target = req || activeActionRow.value;
    if (!target) return;
    const cust = target.customer || {};
    const ont = cust.ont || {};
    let ontInfo = '';
    if (ont.brand || ont.serial_number) {
        ontInfo = `📟 *Perangkat ONT:* ${ont.brand || ''} ${ont.model || ''} (SN: ${ont.serial_number || '-'})` + (ont.odp ? ` | ODP: ${ont.odp.name || ont.odp}` : '') + `\n`;
    }

    const text = `*DISPOSISI CABUT PERANGKAT (CBP)*\n` +
        `--------------------------------------\n` +
        `📌 *No. Tiket:* ${target.cbp_number}\n` +
        (target.scheduled_date ? `📅 *Tgl Rencana Cabut:* ${formatFullIndonesianDate(target.scheduled_date)}\n` : '') +
        `👤 *Pelanggan:* ${cust.name || '-'} (${cust.customer_code || '-'})\n` +
        `📞 *No. HP:* ${cust.phone || '-'}\n` +
        `📍 *Alamat:* ${cust.address || '-'}\n` +
        ontInfo +
        `⚠️ *Alasan:* ${target.reason || '-'}\n` +
        (target.technicians?.length ? `🔧 *Teknisi Ditugaskan:* ${target.technicians.map(t => t.name).join(', ')}\n` : '') +
        (target.dispatch_notes ? `📋 *Catatan Disposisi:* ${target.dispatch_notes}\n` : '') +
        (target.notes ? `📝 *Catatan Lain:* ${target.notes}\n` : '') +
        `--------------------------------------\n` +
        `Kepada: *Kepala Teknisi / Tim Maintenance*\n` +
        `Mohon laksanakan penarikan/pencabutan perangkat ONT sesuai jadwal yang telah ditentukan.\n` +
        `Jadwal sistem: ${window.location.origin}/cbp/jadwal`;

    const url = `https://wa.me/?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
}

// Reschedule Modal (Smart & Interactive)
const showRescheduleModal = ref(false);
const selectedRescheduleCbp = ref(null);
const rescheduleTechSearch = ref('');
const showRescheduleTechDropdown = ref(false);

const rescheduleForm = useForm({
    scheduled_date: '',
    reschedule_reason: '',
    technician_mode: 'keep', // 'keep' | 'change' | 'reset'
    technicians: [],
    notes: '',
});

function openRescheduleModal(req) {
    const target = req || activeActionRow.value || selectedRescheduleCbp.value;
    if (!target) return;
    selectedRescheduleCbp.value = target;
    rescheduleForm.scheduled_date = target.scheduled_date ? String(target.scheduled_date).substring(0, 10) : getIsoDate(1);
    rescheduleForm.reschedule_reason = target.reschedule_reason || '';
    rescheduleForm.notes = target.notes || '';
    rescheduleTechSearch.value = '';
    showRescheduleTechDropdown.value = false;

    if (target.technicians && target.technicians.length) {
        rescheduleForm.technician_mode = 'keep';
        rescheduleForm.technicians = target.technicians.map(t => Number(t.id));
    } else {
        rescheduleForm.technician_mode = 'reset';
        rescheduleForm.technicians = [];
    }

    showRescheduleModal.value = true;
}

function closeRescheduleModal() {
    showRescheduleModal.value = false;
    selectedRescheduleCbp.value = null;
    rescheduleTechSearch.value = '';
    showRescheduleTechDropdown.value = false;
    rescheduleForm.reset();
}

function setRescheduleDatePreset(offsetDays) {
    rescheduleForm.scheduled_date = getIsoDate(offsetDays);
}

function isRescheduleDatePresetActive(offsetDays) {
    return rescheduleForm.scheduled_date === getIsoDate(offsetDays);
}

function addRescheduleReason(text) {
    if (!rescheduleForm.reschedule_reason) {
        rescheduleForm.reschedule_reason = text;
    } else if (!rescheduleForm.reschedule_reason.includes(text)) {
        rescheduleForm.reschedule_reason = rescheduleForm.reschedule_reason.trim() + ', ' + text;
    }
}

function submitReschedule() {
    if (!selectedRescheduleCbp.value) return;
    rescheduleForm.post(`/cbp/${selectedRescheduleCbp.value.id}/reschedule`, {
        preserveScroll: true,
        onSuccess: () => closeRescheduleModal(),
    });
}

function getDaysDifferenceText(oldDateStr, newDateStr) {
    if (!oldDateStr || !newDateStr) return '';
    const oldD = new Date(String(oldDateStr).substring(0, 10));
    const newD = new Date(String(newDateStr).substring(0, 10));
    const diffTime = newD.getTime() - oldD.getTime();
    const diffDays = Math.round(diffTime / (1000 * 60 * 60 * 24));
    if (diffDays === 0) return 'Hari yang sama (Ganti Jam/Petugas)';
    if (diffDays > 0) return `Maju +${diffDays} hari`;
    return `Mundur ${Math.abs(diffDays)} hari`;
}

const filteredRescheduleTechnicians = computed(() => {
    if (!props.technicians) return [];
    if (!rescheduleTechSearch.value.trim()) return props.technicians;
    const q = rescheduleTechSearch.value.toLowerCase();
    return props.technicians.filter(t => t.name.toLowerCase().includes(q));
});

function isRescheduleTechSelected(id) {
    const numId = Number(id);
    return rescheduleForm.technicians.some(t => Number(t) === numId);
}

function toggleRescheduleTech(id) {
    const numId = Number(id);
    const index = rescheduleForm.technicians.findIndex(t => Number(t) === numId);
    if (index === -1) {
        rescheduleForm.technicians.push(numId);
    } else {
        rescheduleForm.technicians.splice(index, 1);
    }
}

function shareRescheduleWhatsApp(cbp, newDate, reason) {
    if (!cbp) return;
    const cust = cbp.customer || {};
    const ont = cust.ont || {};
    let ontInfo = '';
    if (ont.brand || ont.serial_number) {
        ontInfo = `📟 *Perangkat:* ${ont.brand || ''} ${ont.model || ''} (SN: ${ont.serial_number || '-'})` + (ont.odp ? ` | ODP: ${ont.odp.name || ont.odp}` : '') + `\n`;
    }

    const text = `🗓️ *UPDATE JADWAL RESCHEDULE CABUT PERANGKAT (CBP)*\n` +
        `--------------------------------------\n` +
        `📌 *No. Tiket:* ${cbp.cbp_number}\n` +
        `👤 *Pelanggan:* ${cust.name || '-'} (${cust.customer_code || '-'})\n` +
        `📞 *No. HP:* ${cust.phone || '-'}\n` +
        `📍 *Alamat:* ${cust.address || '-'}\n` +
        ontInfo +
        `📅 *Jadwal Lama:* ${cbp.scheduled_date ? formatDisplayDate(cbp.scheduled_date) : '-'}\n` +
        `🚀 *Jadwal Baru:* ${formatFullIndonesianDate(newDate)}\n` +
        `⚠️ *Alasan Reschedule:* ${reason || '-'}\n` +
        (cbp.technicians?.length ? `🔧 *Teknisi:* ${cbp.technicians.map(t => t.name).join(', ')}\n` : '') +
        `--------------------------------------\n` +
        `Sistem VIZBILL - Jadwal CBP: ${window.location.origin}/cbp/jadwal`;

    const url = `https://wa.me/?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
}

// ========================================================
// FLOATING ACTION DROPDOWN (TITIK 3)
// ========================================================
const activeActionRow = ref(null);
const actionMenuPos = ref({ top: 0, left: 0 });

function toggleActionMenu(event, req) {
    if (activeActionRow.value && activeActionRow.value.id === req.id) {
        activeActionRow.value = null;
        return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const menuWidth = 250;
    const menuHeight = 380;

    let top = rect.bottom + 6;
    if (top + menuHeight > window.innerHeight) {
        if (rect.top > menuHeight) {
            top = Math.max(10, rect.top - menuHeight - 6);
        } else {
            top = Math.max(10, window.innerHeight - menuHeight - 10);
        }
    }

    let left = rect.right - menuWidth;
    if (left < 10) {
        left = 10;
    }

    actionMenuPos.value = { top, left };
    activeActionRow.value = req;
}

function closeActionMenu() {
    activeActionRow.value = null;
}

function runAction(actionFn) {
    const row = activeActionRow.value;
    if (typeof actionFn === 'function') {
        actionFn(row);
    }
    closeActionMenu();
}

function handleWindowChange() {
    if (activeActionRow.value) {
        activeActionRow.value = null;
    }
}

onMounted(() => {
    window.addEventListener('scroll', handleWindowChange, { passive: true });
    window.addEventListener('resize', handleWindowChange);
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleWindowChange);
    window.removeEventListener('resize', handleWindowChange);
});
</script>
