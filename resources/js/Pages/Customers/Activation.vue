<template>
    <AppLayout title="Aktivasi Pelanggan" :subtitle="currentTab === 'riwayat' ? 'Riwayat pelanggan yang telah berhasil diaktivasi' : 'Pelanggan yang menunggu proses aktivasi layanan'">
        
        <!-- Panduan & SOP Penggunaan Fitur -->
        <PipelineGuideCard stage="activation" />
        
        <!-- Statistik Cards -->
        <div v-can="'customers_activation_card_stats'" class="ws-kpi-compact grid grid-cols-1 sm:grid-cols-3 gap-3 mb-4">
            <StatCard 
                title="Menunggu Aktivasi" 
                :value="stats?.aktivasi || 0" 
                icon="M13 10V3L4 14h7v7l9-11h-7z" 
                color="purple" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="switchTab('menunggu')"
            />
            <StatCard 
                title="Riwayat Aktivasi" 
                :value="stats?.riwayat || 0" 
                icon="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" 
                color="emerald" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="switchTab('riwayat')"
            />
            <StatCard 
                title="Khusus Reseller Voucher" 
                :value="stats?.reseller || 0" 
                icon="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z" 
                color="amber" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="switchTab('reseller')"
            />
        </div>

        <!-- Tabs Status Filter -->
        <div class="flex space-x-1.5 bg-slate-100/80 p-1 rounded-xl mb-4 shadow-inner border border-slate-200/60 overflow-x-auto">
            <button 
                type="button"
                @click="switchTab('menunggu')" 
                :class="[
                    'px-5 py-2.5 rounded-lg text-sm font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    currentTab === 'menunggu' 
                        ? 'bg-white text-purple-600 shadow-sm ring-1 ring-gray-900/5' 
                        : 'text-gray-500 hover:text-gray-700 hover:bg-white/50'
                ]"
            >
                <span class="w-2 h-2 rounded-full" :class="currentTab === 'menunggu' ? 'bg-purple-500 animate-pulse' : 'bg-gray-400'"></span>
                <span>Menunggu Aktivasi</span>
                <span :class="['px-2 py-0.5 rounded-full text-xs font-semibold', currentTab === 'menunggu' ? 'bg-purple-100 text-purple-700' : 'bg-gray-200 text-gray-600']">
                    {{ stats?.aktivasi || 0 }}
                </span>
                <span v-if="stats?.menunggu_affiliate > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="Bookingan masuk melalui Affiliate">
                    🤝 {{ stats.menunggu_affiliate }} Affiliate
                </span>
            </button>

            <button 
                type="button"
                @click="switchTab('riwayat')" 
                :class="[
                    'px-5 py-2.5 rounded-lg text-sm font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    currentTab === 'riwayat' 
                        ? 'bg-white text-emerald-600 shadow-sm ring-1 ring-gray-900/5' 
                        : 'text-gray-500 hover:text-gray-700 hover:bg-white/50'
                ]"
            >
                <span class="w-2 h-2 rounded-full" :class="currentTab === 'riwayat' ? 'bg-emerald-500' : 'bg-gray-400'"></span>
                <span>Riwayat Aktivasi</span>
                <span :class="['px-2 py-0.5 rounded-full text-xs font-semibold', currentTab === 'riwayat' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-200 text-gray-600']">
                    {{ stats?.riwayat || 0 }}
                </span>
                <span v-if="stats?.riwayat_affiliate > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="Pelanggan aktif hasil booking Affiliate">
                    🤝 {{ stats.riwayat_affiliate }} Affiliate
                </span>
            </button>

            <button 
                type="button"
                @click="switchTab('reseller')" 
                :class="[
                    'px-5 py-2.5 rounded-lg text-sm font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    currentTab === 'reseller' 
                        ? 'bg-white text-amber-600 shadow-sm ring-1 ring-amber-400' 
                        : 'text-amber-700 hover:text-amber-800 hover:bg-white/50 font-semibold'
                ]"
            >
                <span class="w-2 h-2 rounded-full" :class="currentTab === 'reseller' ? 'bg-amber-500 animate-pulse' : 'bg-amber-400'"></span>
                <span>🎟️ Khusus Reseller Voucher</span>
                <span :class="['px-2 py-0.5 rounded-full text-xs font-semibold', currentTab === 'reseller' ? 'bg-amber-100 text-amber-700' : 'bg-amber-100/80 text-amber-800']">
                    {{ stats?.reseller || 0 }}
                </span>
            </button>
        </div>

        <DataTable
            :columns="columns"
            :data="customers.data"
            :pagination="customers"
            searchPlaceholder="Cari nama, ID, PPPoE, kode referral, affiliate..."
            searchRoute="/customers/activation"
            :filters="{ tab: currentTab, area: filterArea, date_from: filterDateFrom, date_to: filterDateTo, source: filterSource }"
            :collapsibleFilters="true"
            selectable
            v-model:selected="selectedIds"
        >
            <template #filters>
                <div class="flex flex-wrap items-center gap-2.5 w-full">
                    <select v-model="filterArea" @change="applyFilters" class="form-select w-full sm:w-44 md:w-48 text-sm bg-white">
                        <option value="">Semua Area</option>
                        <option v-for="area in areas" :key="typeof area === 'object' && area !== null ? (area.name || area.id) : area" :value="typeof area === 'object' && area !== null ? (area.name || area.id) : area">
                            {{ typeof area === 'object' && area !== null ? area.name : area }}
                        </option>
                    </select>

                    <select v-model="filterSource" @change="applyFilters" class="form-select w-full sm:w-44 text-sm bg-white">
                        <option value="">Semua Sumber Booking</option>
                        <option value="affiliate">🤝 Booking via Affiliate</option>
                        <option value="internal">🏢 Reguler / Staf</option>
                    </select>

                    <!-- Filter Rentang Tanggal -->
                    <div class="flex items-center gap-1.5 bg-white border border-gray-200 rounded-lg px-2.5 py-1.5 text-xs text-slate-600 shadow-2xs">
                        <span class="text-gray-400 font-medium">{{ currentTab === 'riwayat' ? 'Tgl Aktif:' : 'Tgl Daftar:' }}</span>
                        <input v-model="filterDateFrom" @change="onDateFilterChange" @keydown.enter.prevent="applyFilters" type="date" class="border-0 p-0 text-xs text-slate-700 focus:ring-0" />
                        <span class="text-gray-300">s/d</span>
                        <input v-model="filterDateTo" @change="onDateFilterChange" @keydown.enter.prevent="applyFilters" type="date" class="border-0 p-0 text-xs text-slate-700 focus:ring-0" />
                    </div>

                    <button type="button" @click="applyFilters" class="px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white font-medium text-xs rounded-lg transition-colors shadow-2xs cursor-pointer">
                        Filter
                    </button>

                    <button type="button" v-if="filterArea || filterDateFrom || filterDateTo || filterSource" @click="resetFilters" class="px-3.5 py-2 bg-gray-50 text-gray-600 hover:bg-gray-100 font-medium text-xs rounded-lg transition-colors border border-gray-200 whitespace-nowrap cursor-pointer">
                        Reset
                    </button>
                </div>
            </template>
            
            <template #actions>
                <div class="flex items-center gap-2">
                    <button v-if="canDelete && selectedIds.length > 0" 
                        v-can="'customers_delete'"
                        @click="bulkDelete" 
                        class="px-4 py-2 bg-red-50 text-red-600 hover:bg-red-100 font-medium text-sm rounded-lg transition-colors border border-red-200 flex items-center gap-2 cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        Hapus Terpilih ({{ selectedIds.length }})
                    </button>
                </div>
            </template>
            
            <template #row="{ row }">
                <!-- ================= RIWAYAT AKTIVASI ROWS ================= -->
                <template v-if="currentTab === 'riwayat'">
                    <!-- Aksi Pelanggan Riwayat (Sebelum Nama Pelanggan) -->
                    <td class="w-14 text-center whitespace-nowrap px-2">
                        <div class="flex items-center justify-center">
                            <!-- Tombol Titik 3 Menu Aksi -->
                            <button 
                                type="button" 
                                @click.stop="toggleDropdown($event, row)" 
                                class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-700 hover:border-slate-300 transition-all shadow-2xs hover:shadow-xs cursor-pointer focus:outline-none"
                                :class="{ 'ring-2 ring-indigo-500 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 border-indigo-300 dark:border-indigo-600': activeDropdownRow?.id === row.id }"
                                title="Pilihan Aksi Pelanggan (Titik 3)"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/>
                                </svg>
                            </button>
                        </div>
                    </td>

                    <!-- Pelanggan -->
                    <td>
                        <div class="flex items-center gap-3">
                            <div :class="['w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold text-white shrink-0 shadow-2xs', getAvatarColor(row.name)]">
                                {{ (row.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <div>
                                <Link :href="`/customers/${row.id}`" class="text-gray-900 font-bold hover:text-blue-600 transition-colors block text-sm">
                                    {{ row.name }}
                                </Link>
                                <div class="flex items-center gap-1.5 text-xs text-gray-500 font-mono">
                                    <span>{{ row.customer_code }}</span>
                                    <span v-if="row.phone">&bull; {{ row.phone }}</span>
                                </div>
                                <div v-if="row.affiliate_info?.is_affiliate_booking" class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-400/30" :title="`Booking melalui ${row.affiliate_info.referrer_role_label}: ${row.affiliate_info.referrer_name || '-'}`">
                                        <span>🤝</span>
                                        <span>Via Affiliate: {{ row.affiliate_info.referrer_name || 'Mitra Affiliate' }}</span>
                                    </span>
                                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                        {{ row.affiliate_info.referrer_role_label }}
                                    </span>
                                    <span v-if="row.affiliate_info.referral_code" class="px-1.5 py-0.5 rounded font-mono text-[9.5px] font-semibold bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-400/30">
                                        {{ row.affiliate_info.referral_code }}
                                    </span>
                                    <span v-if="row.affiliate_info.recorded_commission && canViewNominal" class="px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-400/30">
                                        ✓ Komisi {{ formatRupiah(row.affiliate_info.recorded_commission.amount) }} ({{ row.affiliate_info.recorded_commission.status === 'payroll' ? 'Payroll' : 'Dompet' }})
                                    </span>
                                </div>
                            </div>
                        </div>
                    </td>

                    <!-- Paket & Tagihan -->
                    <td>
                        <div class="space-y-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span v-if="row.is_reseller && !row.package" class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded text-[10px] font-bold whitespace-nowrap">
                                    <span>🎟️</span> Reseller Voucher
                                </span>
                                <span v-else-if="row.service_status === 'free_home'" class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-700 border border-amber-200 rounded text-[10px] font-bold whitespace-nowrap">
                                    <span>🏠</span> Free Home
                                </span>
                                <span v-else-if="row.service_status === 'gratis'" class="inline-flex items-center gap-1 px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded text-[10px] font-bold whitespace-nowrap">
                                    <span>🎁</span> Gratis
                                </span>
                                <span v-else class="text-xs font-bold text-slate-800">{{ row.package?.name || '-' }}</span>

                                <span v-if="row.is_reseller && row.package" class="inline-flex items-center gap-0.5 px-1.5 py-0.5 bg-amber-100 text-amber-900 border border-amber-300 rounded text-[10px] font-bold whitespace-nowrap" title="Pelanggan Internet sekaligus Mitra Reseller Voucher">
                                    🎟️ + Reseller
                                </span>

                                <span v-if="!(row.is_reseller && !row.package) && row.service_status !== 'free_home'" :class="['px-1.5 py-0.5 rounded text-[10px] font-semibold border', row.billing_type === 'pascabayar' ? 'bg-purple-50 text-purple-700 border-purple-200' : 'bg-blue-50 text-blue-700 border-blue-200']">
                                    {{ row.billing_type === 'pascabayar' ? 'Pascabayar' : 'Prabayar' }}
                                </span>
                                <span v-if="row.billing_cycle && row.billing_cycle !== 'default'" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ row.billing_cycle === 'anniversary' ? 'Tgl Aktivasi' : (row.billing_cycle === 'custom_date' ? `Tgl ${row.billing_day || 1}` : 'Kalender') }}
                                </span>
                                <span v-if="row.isolate_mode === 'due_days'" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                    Isolir H+{{ row.isolate_days ?? 3 }} ({{ row.isolate_time || '00:00' }})
                                </span>
                                <span v-else-if="row.isolate_mode === 'fixed_date'" class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-50 text-rose-700 border border-rose-200">
                                    Isolir Tgl {{ row.isolate_day ?? 12 }} ({{ row.isolate_time || '00:00' }})
                                </span>
                                <span
                                    v-if="canConfigureCustomerAffiliate && !(row.is_reseller && !row.package)"
                                    :class="[
                                        'px-1.5 py-0.5 rounded text-[10px] font-semibold border',
                                        row.portal_affiliate_enabled === false
                                            ? 'bg-slate-100 text-slate-500 border-slate-200'
                                            : 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    ]"
                                    :title="row.portal_affiliate_enabled === false ? 'Akun Affiliate Portal Pelanggan dinonaktifkan' : 'Akun Affiliate Portal Pelanggan aktif'"
                                >
                                    {{ row.portal_affiliate_enabled === false ? 'Affiliate OFF' : '🤝 Affiliate ON' }}
                                </span>
                            </div>
                            <p v-if="canViewNominal && row.service_status === 'berbayar' && (row.base_amount || row.package?.price)" class="text-[11px] text-slate-500 font-medium">
                                {{ formatRupiah(row.base_amount || row.package?.price) }} / bln
                            </p>
                            <div class="mt-1 flex items-center gap-1">
                                <span v-if="row.psb_payment_status === 'unpaid'" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                    {{ canViewNominal ? `PSB: ${formatRupiah(row.installation_fee || 0)} (Belum Lunas)` : 'PSB: Belum Lunas' }}
                                </span>
                                <span v-else-if="row.psb_payment_status === 'free' || (canViewNominal && !row.installation_fee)" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-50 text-slate-500 border border-slate-200">
                                    PSB: Bebas Biaya
                                </span>
                                <span v-else class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                    {{ canViewNominal ? `PSB: ${formatRupiah(row.installation_fee || 0)} (Lunas)` : 'PSB: Lunas' }}
                                </span>
                            </div>
                        </div>
                    </td>

                    <!-- Tanggal Aktivasi -->
                    <td>
                        <div>
                            <div class="flex items-center gap-1.5 text-xs font-bold text-slate-800">
                                <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                <span>{{ formatDateIndo(row.activation_date) }}</span>
                            </div>
                            <p class="text-[10px] text-slate-400 mt-0.5">
                                Terdaftar: {{ formatDateShort(row.registration_date || row.created_at) }}
                            </p>
                        </div>
                    </td>

                    <!-- Perangkat ONT (Riwayat Aktivasi) -->
                    <td>
                        <div v-if="row.ont" class="space-y-1">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-bold text-xs text-slate-900 flex items-center gap-1">
                                    <span>📟</span>
                                    <span>{{ row.ont.brand || 'ONT' }} {{ row.ont.model || '' }}</span>
                                </span>
                                <span v-if="row.ont.ont_id" class="text-[10px] bg-purple-50 text-purple-700 border border-purple-200 px-1 py-0.2 rounded font-mono font-bold">
                                    {{ row.ont.ont_id }}
                                </span>
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="font-mono text-xs text-slate-700 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200 font-medium">
                                    {{ row.ont.serial_number || '-' }}
                                </span>
                                <span v-if="(row.ont.description && row.ont.description.includes('Menggantikan SN')) || row.ont.last_rx_ticket_ref" class="text-[9px] font-bold bg-amber-50 text-amber-700 border border-amber-300 px-1.5 py-0.2 rounded inline-flex items-center gap-0.5" title="ONT hasil pergantian tiket PGS/PGK">
                                    <span>🔄</span> Ganti ONT
                                </span>
                            </div>
                            <div v-if="row.ont.rx_power" class="text-[10px] text-slate-500 font-mono">
                                Redaman: <span :class="Number(row.ont.rx_power) >= -27 ? 'text-emerald-700 font-bold' : 'text-rose-600 font-bold'">{{ row.ont.rx_power }} dBm</span>
                            </div>
                        </div>
                        <span v-else class="text-xs text-slate-400 italic">Tanpa ONT</span>
                    </td>

                    <!-- Akun / Mode Akses -->
                    <td>
                        <div class="space-y-1">
                            <div v-if="row.ont?.pppoe_user" class="flex items-center gap-1">
                                <span class="text-[10px] text-slate-400">PPPoE:</span>
                                <span class="font-mono font-bold text-xs text-indigo-700 bg-indigo-50/80 px-1.5 py-0.5 rounded border border-indigo-100">
                                    {{ row.ont.pppoe_user }}
                                </span>
                            </div>
                            <div v-else-if="row.ont?.hotspot_user" class="flex items-center gap-1">
                                <span class="text-[10px] text-purple-600 font-semibold">Member:</span>
                                <span class="font-mono font-bold text-xs text-purple-700 bg-purple-50/80 px-1.5 py-0.5 rounded border border-purple-100">
                                    {{ row.ont.hotspot_user }}
                                </span>
                            </div>
                            <div v-else class="text-xs text-slate-400 italic">
                                Belum diset
                            </div>
                            <div class="flex items-center gap-1 text-[10px] text-slate-500">
                                <span>{{ row.ont?.access_mode || 'PPPoE' }}</span>
                                <span v-if="row.ont?.vlan_id">&bull; VLAN {{ row.ont.vlan_id }}</span>
                                <span v-if="row.ont?.free_hotspot" class="text-orange-600 font-bold bg-orange-50 px-1 rounded">&bull; HS</span>
                            </div>
                        </div>
                    </td>

                    <!-- Status -->
                    <td>
                        <StatusBadge :status="row.status" />
                    </td>

                    <!-- Topologi -->
                    <td>
                        <template v-if="row.ont?.odp">
                            <div class="text-xs space-y-0.5">
                                <p v-if="row.ont.odp.odc?.olt" class="text-gray-500 text-[11px]">{{ row.ont.odp.odc.olt.name }}</p>
                                <p class="text-gray-700 font-medium text-xs">
                                    <span v-if="row.ont.odp.odc">{{ row.ont.odp.odc.name }} &rarr; </span>
                                    <span>{{ row.ont.odp.name }}</span>
                                    <span v-if="row.ont.port_number" class="text-indigo-600 font-bold ml-1">(Port {{ row.ont.port_number }})</span>
                                </p>
                            </div>
                        </template>
                        <span v-else class="text-xs text-gray-400">-</span>
                    </td>
                </template>

                <!-- ================= MENUNGGU AKTIVASI ROWS ================= -->
                <template v-else>
                    <!-- Aksi Pelanggan Menunggu (Sebelum Nama Pelanggan) -->
                    <td class="w-32 whitespace-nowrap px-2">
                        <div class="flex items-center justify-start gap-1.5 whitespace-nowrap">
                            <button v-if="isRowReadyForActivation(row)" 
                                v-can="'customers_activation_activate'" 
                                @click="openActivationModal(row)" 
                                class="flex items-center gap-1.5 px-3 py-1.5 bg-gradient-to-r from-purple-600 to-indigo-600 hover:from-purple-700 hover:to-indigo-700 text-white rounded-lg text-xs font-bold transition-all shadow-sm cursor-pointer" 
                                title="Proses Aktivasi Pelanggan">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                <span>Aktivasi</span>
                            </button>
                            <span v-else-if="row.status === 'active'" class="inline-flex items-center gap-1 px-2.5 py-1 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg text-xs font-bold">
                                <span>✓</span> Aktif
                            </span>

                            <!-- Tombol Titik 3 Menu Aksi -->
                            <button 
                                type="button" 
                                @click.stop="toggleDropdown($event, row)" 
                                class="inline-flex items-center justify-center w-8 h-8 rounded-lg bg-white dark:bg-slate-800 hover:bg-slate-50 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white border border-slate-200 dark:border-slate-700 hover:border-slate-300 transition-all shadow-2xs hover:shadow-xs cursor-pointer focus:outline-none"
                                :class="{ 'ring-2 ring-indigo-500 bg-indigo-50 dark:bg-indigo-950/40 text-indigo-600 dark:text-indigo-400 border-indigo-300 dark:border-indigo-600': activeDropdownRow?.id === row.id }"
                                title="Pilihan Aksi Pelanggan (Titik 3)"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/>
                                </svg>
                            </button>
                        </div>
                    </td>

                    <!-- Pelanggan -->
                    <td>
                        <div class="flex items-center gap-3">
                            <div :class="['w-9 h-9 rounded-full flex items-center justify-center text-sm font-bold text-white shrink-0 shadow-2xs', getAvatarColor(row.name)]">
                                {{ (row.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <div>
                                <Link :href="`/customers/${row.id}`" class="text-gray-900 font-medium hover:text-blue-400 transition-colors block">
                                    {{ row.name }}
                                </Link>
                                <div class="flex items-center gap-1.5 text-xs text-gray-500 font-mono">
                                    <span>{{ row.customer_code }}</span>
                                    <span v-if="row.phone">&bull; {{ row.phone }}</span>
                                </div>
                                <div v-if="row.affiliate_info?.is_affiliate_booking" class="mt-1.5 flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-400/30" :title="`Booking melalui ${row.affiliate_info.referrer_role_label}: ${row.affiliate_info.referrer_name || '-'}`">
                                        <span>🤝</span>
                                        <span>Booking Affiliate: {{ row.affiliate_info.referrer_name || 'Mitra Affiliate' }}</span>
                                    </span>
                                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-semibold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:border-slate-700">
                                        {{ row.affiliate_info.referrer_role_label }}
                                    </span>
                                    <span v-if="row.affiliate_info.referral_code" class="px-1.5 py-0.5 rounded font-mono text-[9.5px] font-semibold bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-500/15 dark:text-purple-300 dark:border-purple-400/30">
                                        {{ row.affiliate_info.referral_code }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </td>
                    <td>
                        <span v-if="row.is_reseller && !row.package" class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded text-[10px] font-bold whitespace-nowrap">
                            <span>🎟️</span> Reseller Voucher
                        </span>
                        <span v-else class="text-xs text-cyan-600 font-medium">{{ row.package?.name || '-' }}</span>
                    </td>
                    <td><StatusBadge :status="row.status" /></td>
                    <td>
                        <span v-if="row.ont" class="text-xs font-mono text-gray-700 font-semibold">{{ row.ont.serial_number }}</span>
                        <span v-else class="text-xs text-gray-400">-</span>
                    </td>
                    <td>
                        <template v-if="row.ont?.odp">
                            <div class="text-xs space-y-0.5">
                                <p v-if="row.ont.odp.odc?.olt" class="text-gray-500">{{ row.ont.odp.odc.olt.name }}</p>
                                <p class="text-gray-500">
                                    <span v-if="row.ont.odp.odc">→ {{ row.ont.odp.odc.name }}</span>
                                    → {{ row.ont.odp.name }}
                                </p>
                            </div>
                        </template>
                        <span v-else class="text-xs text-gray-600">-</span>
                    </td>
                    <td>
                        <span v-if="row.ont?.rx_power" :class="signalClass(row.ont.rx_power)" class="text-sm font-mono font-bold">
                            {{ row.ont.rx_power }} dBm
                        </span>
                        <span v-else class="text-gray-600">-</span>
                    </td>
                </template>
            </template>

        </DataTable>

        <!-- Action Dropdown Menu Floating (Titik 3 Teleport) -->
        <Teleport to="body">
            <div v-if="activeDropdownRow" class="fixed inset-0 z-[120]" @click="closeDropdown" @contextmenu.prevent="closeDropdown">
                <div 
                    :style="{ top: `${dropdownPos.top}px`, left: `${dropdownPos.left}px` }"
                    class="fixed w-64 bg-white/95 dark:bg-slate-900/95 backdrop-blur-md rounded-2xl shadow-2xl border border-slate-200/80 dark:border-slate-800 py-1.5 z-[121] text-xs divide-y divide-slate-100 dark:divide-slate-800 animate-fade-in-up font-sans"
                    @click.stop
                >
                    <!-- Header Info Pelanggan -->
                    <div class="px-3.5 py-2.5 bg-slate-50/90 dark:bg-slate-800/90 -mt-1.5 rounded-t-2xl border-b border-slate-100 dark:border-slate-800 mb-1">
                        <div class="flex items-center gap-2.5">
                            <div :class="['w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold text-white shrink-0 shadow-2xs', getAvatarColor(activeDropdownRow.name)]">
                                {{ (activeDropdownRow.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900 dark:text-white truncate text-xs">{{ activeDropdownRow.name }}</div>
                                <div class="flex items-center gap-1.5 text-[10px] text-slate-500 dark:text-slate-400 font-mono mt-0.5">
                                    <span class="font-semibold text-slate-600 dark:text-slate-300">{{ activeDropdownRow.customer_code }}</span>
                                    <span>&bull;</span>
                                    <span class="truncate text-indigo-600 font-medium">{{ activeDropdownRow.package?.name || (activeDropdownRow.service_status === 'gratis' ? 'Gratis' : (activeDropdownRow.service_status === 'free_home' ? 'Free Home' : '-')) }}</span>
                                </div>
                                <div v-if="activeDropdownRow.affiliate_info?.is_affiliate_booking" class="mt-1 flex items-center gap-1 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200">
                                        🤝 Via Affiliate: {{ activeDropdownRow.affiliate_info.referrer_name || 'Mitra' }}
                                    </span>
                                    <span v-if="activeDropdownRow.affiliate_info.referral_code" class="px-1.5 py-0.5 rounded font-mono text-[9px] font-semibold bg-purple-100 text-purple-800">
                                        {{ activeDropdownRow.affiliate_info.referral_code }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pilihan Aksi untuk Tab Riwayat Aktivasi -->
                    <div v-if="currentTab === 'riwayat'" class="py-1">
                        <!-- 1. Invoice PSB -->
                        <button 
                            type="button"
                            @click="openPsbInvoiceModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-emerald-50/80 dark:hover:bg-emerald-950/40 hover:text-emerald-700 dark:hover:text-emerald-300 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-50 group-hover:bg-emerald-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 dark:text-slate-100 group-hover:text-emerald-700 dark:group-hover:text-emerald-300">Invoice PSB</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-emerald-600 font-normal leading-tight">Kirim WA atau cetak invoice PSB</p>
                            </div>
                        </button>

                        <!-- 1b. Konfirmasi Pelunasan PSB (Jika status belum lunas) -->
                        <button 
                            v-if="activeDropdownRow.psb_payment_status === 'unpaid'"
                            type="button"
                            @click="openConfirmPsbModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 hover:text-emerald-800 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-100 group-hover:bg-emerald-200 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-emerald-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-emerald-700 dark:text-emerald-300">Pelunasan PSB</span>
                                <p class="text-[10px] text-emerald-600 dark:text-emerald-400 font-normal leading-tight">Konfirmasi pembayaran & catat kas masuk</p>
                            </div>
                        </button>

                        <!-- 2. Edit Aktivasi -->
                        <button 
                            type="button"
                            @click="openEditActivationModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800/80 hover:text-slate-900 dark:hover:text-white transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-slate-100 group-hover:bg-slate-200/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 dark:text-slate-100 group-hover:text-slate-900 dark:group-hover:text-white">Edit Aktivasi</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-slate-500 font-normal leading-tight">Edit konfigurasi ont, pppoe & paket</p>
                            </div>
                        </button>

                        <!-- 3. Profil Pelanggan -->
                        <Link 
                            :href="`/customers/${activeDropdownRow.id}`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-blue-50/80 dark:hover:bg-blue-950/40 hover:text-blue-700 dark:hover:text-blue-300 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 group-hover:bg-blue-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 dark:text-slate-100 group-hover:text-blue-700 dark:group-hover:text-blue-300">Profil Pelanggan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">Buka rincian lengkap pelanggan</p>
                            </div>
                        </Link>

                        <!-- 4. Hapus Pelanggan -->
                        <button 
                            v-if="canDelete"
                            type="button"
                            @click="confirmDelete(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-rose-700 dark:text-rose-400 hover:bg-rose-50/80 dark:hover:bg-rose-950/40 hover:text-rose-800 dark:hover:text-rose-300 transition-colors font-medium group cursor-pointer border-t border-slate-100 dark:border-slate-800"
                        >
                            <div class="w-6 h-6 rounded-lg bg-rose-50 group-hover:bg-rose-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-rose-700">Hapus Pelanggan</span>
                                <p class="text-[10px] text-rose-400 font-normal leading-tight">Hapus data pelanggan dari sistem</p>
                            </div>
                        </button>
                    </div>

                    <!-- Pilihan Aksi untuk Tab Menunggu Aktivasi -->
                    <div v-else class="py-1">
                        <button 
                            v-if="isRowReadyForActivation(activeDropdownRow)"
                            type="button"
                            @click="openActivationModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-purple-700 hover:bg-purple-50/80 hover:text-purple-800 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-purple-50 group-hover:bg-purple-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-purple-800">Proses Aktivasi</span>
                                <p class="text-[10px] text-purple-500 font-normal leading-tight">Aktifkan layanan internet pelanggan</p>
                            </div>
                        </button>

                        <Link 
                            :href="`/customers/${activeDropdownRow.id}`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-blue-50/80 hover:text-blue-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 group-hover:bg-blue-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-blue-700">Profil Pelanggan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">Buka rincian lengkap pelanggan</p>
                            </div>
                        </Link>

                        <button 
                            v-if="canDelete"
                            type="button"
                            @click="confirmDelete(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-rose-700 hover:bg-rose-50/80 hover:text-rose-800 transition-colors font-medium group cursor-pointer border-t border-slate-100"
                        >
                            <div class="w-6 h-6 rounded-lg bg-rose-50 group-hover:bg-rose-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-rose-700">Hapus Pelanggan</span>
                                <p class="text-[10px] text-rose-400 font-normal leading-tight">Hapus data pelanggan dari sistem</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Activation Modal -->
        <div v-if="showActivationModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div class="bg-white border border-gray-200 rounded-2xl shadow-xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden animate-fade-in-up">
                <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-purple-50 to-purple-100/50 shrink-0">
                    <h3 class="text-lg font-bold text-purple-900 flex items-center gap-2">
                        <span class="text-2xl">⚡</span> Aktivasi Pelanggan
                    </h3>
                    <button @click="showActivationModal = false" class="text-gray-500 hover:text-gray-900">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form @submit.prevent="submitActivation" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                    <div class="p-6 space-y-5 flex-1 min-h-0 overflow-y-auto">
                        <div class="bg-purple-50 text-purple-800 p-4 rounded-xl text-sm mb-4 border border-purple-200 shadow-sm flex gap-3">
                            <svg class="w-6 h-6 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <p>Pastikan Anda telah memeriksa data fisik dan foto hasil instalasi sebelum melakukan aktivasi.</p>
                        </div>

                        <!-- Banner Keterangan Khusus Booking Melalui Affiliate -->
                        <div v-if="activeCustomer?.affiliate_info?.is_affiliate_booking" class="p-4 rounded-xl border border-indigo-200 bg-gradient-to-br from-indigo-50/90 via-violet-50/60 to-white shadow-xs space-y-2.5">
                            <div class="flex items-start justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center text-base shrink-0 shadow-xs">
                                        🤝
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-extrabold text-indigo-950 uppercase tracking-wider">Bookingan Melalui Affiliate</h4>
                                        <p class="text-[11px] text-indigo-700">
                                            Didaftarkan oleh <strong>{{ activeCustomer.affiliate_info.referrer_name || 'Mitra Affiliate' }}</strong>
                                            <span class="text-indigo-600">({{ activeCustomer.affiliate_info.referrer_role_label }})</span>
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span v-if="activeCustomer.affiliate_info.referral_code" class="px-2 py-0.5 rounded-md font-mono text-[10px] font-bold bg-white text-indigo-700 border border-indigo-200">
                                        {{ activeCustomer.affiliate_info.referral_code }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold border"
                                        :class="activeCustomer.affiliate_info.is_internal_employee ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200'">
                                        {{ activeCustomer.affiliate_info.is_internal_employee ? 'Insentif Payroll Karyawan' : 'Saldo Dompet Afiliasi' }}
                                    </span>
                                </div>
                            </div>
                            <div v-if="canViewNominal" class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-2 border-t border-indigo-100/90 text-[11px]">
                                <div class="bg-white/80 rounded-lg px-2.5 py-1.5 border border-indigo-100 flex items-center justify-between gap-2">
                                    <span class="text-slate-500 font-medium">Komisi Booking:</span>
                                    <span v-if="isResellerVoucher || activationForm.service_status !== 'berbayar'" class="font-bold text-slate-500">Rp 0 (Non-Berbayar)</span>
                                    <span v-else-if="!activeCustomer.affiliate_info.fee_booking_enabled" class="font-bold text-slate-500">Rp 0 (Fitur Nonaktif)</span>
                                    <span v-else-if="!isActivationOperationalEligible" class="font-bold text-amber-700">Rp 0 (Pra-Okt 2026)</span>
                                    <span v-else class="font-mono font-bold text-indigo-700">{{ formatRupiah(activeCustomer.affiliate_info.booking_commission_rate) }}</span>
                                </div>
                                <div class="bg-white/80 rounded-lg px-2.5 py-1.5 border border-indigo-100 flex items-center justify-between gap-2">
                                    <span class="text-slate-500 font-medium">Komisi Bulanan:</span>
                                    <span v-if="isResellerVoucher || activationForm.service_status !== 'berbayar'" class="font-bold text-slate-500">Nonaktif</span>
                                    <span v-else class="font-mono font-bold text-emerald-700">
                                        {{ formatRupiah(activeCustomer.affiliate_info.monthly_commission_rate) }}/bln
                                        <span v-if="activeCustomer.affiliate_info.upline_name && activeCustomer.affiliate_info.upline_1_rate > 0" class="text-[10px] text-indigo-600 font-semibold">
                                            (+Upline {{ formatRupiah(activeCustomer.affiliate_info.upline_1_rate) }})
                                        </span>
                                    </span>
                                </div>
                            </div>
                            <p v-if="!isResellerVoucher && activationForm.service_status !== 'berbayar'" class="text-[11px] font-semibold text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-1.5">
                                ⚠️ Perhatian: Pelanggan booking Affiliate idealnya berstatus <strong>Berbayar</strong>. Status <strong>{{ activationForm.service_status === 'free_home' ? 'Free Home' : 'Gratis' }}</strong> akan menonaktifkan komisi booking &amp; komisi bulanan affiliate.
                            </p>
                        </div>
                        
                        <!-- Ringkasan Data ONT -->
                        <div v-if="activeCustomer" class="bg-gray-50 p-4 rounded-xl border border-gray-200">
                            <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-3">Detail Data ONT & Pelanggan</h4>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-y-3 gap-x-4 text-sm">
                                <div>
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Nama Pelanggan</span>
                                    <span class="font-bold text-gray-900">{{ activeCustomer.name }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Area/Wilayah</span>
                                    <span class="font-bold text-gray-900">{{ activeCustomer.area || '-' }}</span>
                                </div>
                                <div v-if="activeCustomer.affiliate_info?.is_affiliate_booking" class="col-span-2">
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Sumber Booking (Affiliate)</span>
                                    <span class="font-bold text-indigo-700 inline-flex items-center gap-1.5 flex-wrap">
                                        <span>🤝 {{ activeCustomer.affiliate_info.referrer_name || 'Mitra Affiliate' }}</span>
                                        <span class="text-[11px] font-semibold text-slate-500">({{ activeCustomer.affiliate_info.referrer_role_label }})</span>
                                        <span v-if="activeCustomer.affiliate_info.referral_code" class="text-[10px] font-mono bg-indigo-50 text-indigo-700 border border-indigo-200 px-1.5 py-0.5 rounded">{{ activeCustomer.affiliate_info.referral_code }}</span>
                                    </span>
                                </div>
                                <div class="col-span-2">
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Paket Berlangganan</span>
                                    <span class="font-bold text-gray-900">{{ activeCustomer.package?.name || '-' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Nama ODP</span>
                                    <span class="font-bold text-gray-900">{{ activeCustomer.ont?.odp?.name || '-' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 block text-[10px] uppercase font-semibold">Port ODP</span>
                                    <span class="font-bold text-gray-900">Port {{ activeCustomer.ont?.port_number || '-' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Pemilihan / Koreksi Data Jaringan (ONT, ODP, Port ODP, Redaman) -->
                        <div v-if="showActivationNetworkFields && !isResellerVoucher" class="bg-indigo-50/60 p-4 rounded-xl border border-indigo-200 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-bold text-indigo-950 uppercase tracking-wider flex items-center gap-1.5">
                                        <span>📡</span>
                                        <span>Data Jaringan FTTH (ONT, ODP &amp; Port)</span>
                                    </h4>
                                    <p class="text-[11px] text-indigo-700 mt-0.5">Pilih atau perbarui ODP, Port ODP, dan perangkat ONT sebelum aktivasi layanan.</p>
                                </div>
                                <span
                                    class="text-[10px] font-bold px-2 py-0.5 rounded-full border shrink-0"
                                    :class="props.networkConfig?.ftth_required ? 'bg-rose-100 text-rose-800 border-rose-200' : 'bg-white text-indigo-700 border-indigo-200'"
                                >
                                    {{ props.networkConfig?.ftth_required ? 'Wajib FTTH' : 'Opsional' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">
                                        Pilih ODP <span v-if="props.networkConfig?.ftth_required" class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-model="activationForm.odp_id"
                                        :required="Boolean(props.networkConfig?.ftth_required)"
                                        class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-2 text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-indigo-500"
                                    >
                                        <option value="">-- Pilih ODP --</option>
                                        <option
                                            v-for="odp in activationFilteredOdps"
                                            :key="'act-odp-' + odp.id"
                                            :value="String(odp.id)"
                                            :disabled="(odp.total_ports - odp.used_ports) <= 0 && String(activeCustomer?.ont?.odp_id || '') !== String(odp.id)"
                                        >
                                            {{ odp.name }} ({{ Math.max(0, (odp.total_ports || 0) - (odp.used_ports || 0)) }}/{{ odp.total_ports || 0 }} kosong)
                                        </option>
                                    </select>
                                    <p v-if="activationForm.errors.odp_id" class="mt-1 text-[11px] font-semibold text-rose-600">{{ activationForm.errors.odp_id }}</p>
                                    <p v-else-if="activationFilteredOdps.length === 0" class="mt-1 text-[10px] text-amber-700">Belum ada ODP aktif pada area ini.</p>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">
                                        Port ODP <span v-if="props.networkConfig?.ftth_required" class="text-rose-500">*</span>
                                    </label>
                                    <select
                                        v-model="activationForm.port_number"
                                        :disabled="!activationForm.odp_id"
                                        :required="Boolean(props.networkConfig?.ftth_required || activationForm.odp_id)"
                                        class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-2 text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-indigo-500 disabled:bg-gray-100"
                                    >
                                        <option value="">-- Pilih Port --</option>
                                        <option
                                            v-for="p in Number(selectedActivationOdp?.total_ports || 0)"
                                            :key="'act-port-' + p"
                                            :value="String(p)"
                                            :disabled="isActivationPortUsed(selectedActivationOdp, p)"
                                        >
                                            Port {{ p }} {{ getActivationPortStatus(selectedActivationOdp, p) }}
                                        </option>
                                    </select>
                                    <p v-if="activationForm.errors.port_number" class="mt-1 text-[11px] font-semibold text-rose-600">{{ activationForm.errors.port_number }}</p>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 mb-1">Pilih ONT Gudang (Opsional)</label>
                                    <select
                                        v-model="activationForm.ont_id"
                                        class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-2 text-xs font-semibold text-gray-800 focus:ring-2 focus:ring-indigo-500"
                                    >
                                        <option value="">-- Gunakan ONT Terpasang / Buat Baru --</option>
                                        <option v-for="ontOpt in activationFilteredOnts" :key="'act-ont-' + ontOpt.id" :value="String(ontOpt.id)">
                                            {{ ontOpt.brand || 'ONT' }} {{ ontOpt.model || '' }} - SN: {{ ontOpt.serial_number }}{{ activeCustomer?.ont?.id == ontOpt.id ? ' (Terpasang)' : '' }}
                                        </option>
                                    </select>
                                    <p v-if="activationForm.errors.ont_id" class="mt-1 text-[11px] font-semibold text-rose-600">{{ activationForm.errors.ont_id }}</p>
                                </div>

                                <div class="grid grid-cols-2 gap-2">
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">SN ONT</label>
                                        <input
                                            v-model="activationForm.ont_serial_number"
                                            type="text"
                                            class="w-full bg-white border border-indigo-200 rounded-lg px-2.5 py-2 text-xs font-mono text-gray-800 focus:ring-2 focus:ring-indigo-500"
                                            placeholder="Opsional / SN"
                                        />
                                        <p v-if="activationForm.errors.ont_serial_number" class="mt-1 text-[10px] font-semibold text-rose-600">{{ activationForm.errors.ont_serial_number }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">Redaman (dBm)</label>
                                        <input
                                            v-model="activationForm.rx_power"
                                            type="text"
                                            class="w-full bg-white border border-indigo-200 rounded-lg px-2.5 py-2 text-xs font-mono text-gray-800 focus:ring-2 focus:ring-indigo-500"
                                            placeholder="-18.50"
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Status Layanan Pelanggan -->
                        <div v-if="isResellerVoucher" class="p-4 bg-gradient-to-r from-amber-50 via-orange-50 to-amber-50 border border-amber-200 rounded-xl space-y-2">
                            <div class="flex items-center gap-2.5">
                                <div class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center font-bold text-base shadow-sm shrink-0">
                                    🎟️
                                </div>
                                <div>
                                    <h4 class="text-xs font-bold text-amber-950 uppercase tracking-wider">Kemitraan Khusus Reseller Voucher</h4>
                                    <p class="text-[11px] text-amber-800">Status Layanan: <strong class="text-emerald-700">Gratis (Rp 0 / Non-Invoice)</strong></p>
                                </div>
                            </div>
                            <p class="text-[11px] text-amber-900 leading-relaxed pl-10.5">
                                Mitra Reseller Voucher hanya menjual voucher hotspot. Seluruh fasilitas ONT hotspot disediakan <strong>gratis oleh perusahaan tanpa siklus penagihan invoice atau tagihan bulanan</strong>.
                            </p>
                        </div>

                        <div v-else class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-2">
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Status Layanan Pelanggan <span class="text-red-500">*</span>
                                </span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', activationForm.service_status === 'berbayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <div class="flex items-center gap-2">
                                        <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.service_status === 'berbayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                            <div v-if="activationForm.service_status === 'berbayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                        </div>
                                        <div>
                                            <span class="text-xs font-bold text-gray-900 block">Berbayar</span>
                                            <span class="text-[10px] text-gray-500">Tarif bulanan</span>
                                        </div>
                                    </div>
                                    <input type="radio" value="berbayar" v-model="activationForm.service_status" class="sr-only">
                                </label>
                                
                                <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', activationForm.service_status === 'gratis' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <div class="flex items-center gap-2">
                                        <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.service_status === 'gratis' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                            <div v-if="activationForm.service_status === 'gratis'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                        </div>
                                        <div>
                                            <span class="text-xs font-bold text-gray-900 block">Gratis (Rp 0)</span>
                                            <span class="text-[10px] text-gray-500">Non-invoice</span>
                                        </div>
                                    </div>
                                    <input type="radio" value="gratis" v-model="activationForm.service_status" class="sr-only">
                                </label>

                                <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', activationForm.service_status === 'free_home' ? 'border-amber-600 bg-amber-50/60 ring-1 ring-amber-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <div class="flex items-center gap-2">
                                        <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.service_status === 'free_home' ? 'border-amber-600 bg-amber-600' : 'border-gray-300']">
                                            <div v-if="activationForm.service_status === 'free_home'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                        </div>
                                        <div>
                                            <span class="text-xs font-bold text-gray-900 block">Free Home</span>
                                            <span class="text-[10px] text-amber-700 font-semibold">Voucher ONT</span>
                                        </div>
                                    </div>
                                    <input type="radio" value="free_home" v-model="activationForm.service_status" class="sr-only">
                                </label>
                            </div>
                        </div>

                        <!-- Siklus Penagihan & Timeline Jadwal Isolir Per Pelanggan (Ditiadakan jika Free Home atau Reseller Voucher) -->
                        <div v-if="!isResellerVoucher && activationForm.service_status !== 'free_home'" class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                    Siklus Penagihan &amp; Jadwal Isolir <span class="text-red-500">*</span>
                                </label>
                                <span class="text-[10.5px] text-purple-700 bg-purple-100/70 px-2 py-0.5 rounded-md font-semibold">
                                    Default: {{ defaultBillingCycle === 'anniversary' ? 'Tgl Aktivasi' : 'Kalender' }} &bull; {{ formatBillingName(defaultBillingType) }}
                                </span>
                            </div>

                            <!-- 1. Mode Penentuan Tanggal Tagihan -->
                            <div class="space-y-1.5">
                                <label class="block text-[11px] font-bold text-slate-700">1. Mode Penentuan Tanggal Tagihan (Billing Cycle)</label>
                                <select v-model="activationForm.billing_cycle" class="w-full bg-white border border-gray-200 rounded-xl px-3 py-2 text-xs text-slate-700 focus:ring-2 focus:ring-purple-500 shadow-sm font-medium">
                                    <option value="default">Ikuti Default Perusahaan ({{ defaultBillingCycle === 'anniversary' ? 'Sesuai Tanggal Aktivasi' : `Tanggal Serentak / Kalender Tgl ${page.props.billingSettings?.invoice_issue_date || 1}` }})</option>
                                    <option value="anniversary">Sesuai Tanggal Aktivasi (Anniversary — Flat 1 Bulan Penuh)</option>
                                    <option value="calendar">Tanggal Serentak / Kalender (Tgl {{ page.props.billingSettings?.invoice_issue_date || 1 }} tiap bulan)</option>
                                    <option value="custom_date">Pilih Tanggal Khusus Sendiri (1–28 tiap bulan)</option>
                                </select>
                                <div v-if="activationForm.billing_cycle === 'custom_date'" class="flex items-center justify-between gap-2 mt-2 p-2.5 bg-purple-50/60 border border-purple-200 rounded-xl">
                                    <span class="text-xs text-purple-900 font-semibold">Tanggal Terbit Invoice Rutin:</span>
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-[11px] text-purple-700">Tgl</span>
                                        <input type="number" v-model.number="activationForm.billing_day" min="1" max="28" required class="w-20 px-2.5 py-1 text-xs border border-purple-300 rounded-lg focus:ring-purple-500 font-bold text-purple-800 bg-white text-center" placeholder="1-28" />
                                        <span class="text-xs text-purple-700">tiap bln</span>
                                    </div>
                                </div>
                            </div>

                            <!-- 2. Metode Pembayaran Tagihan -->
                            <div class="space-y-1.5">
                                <label class="block text-[11px] font-bold text-slate-700">2. Metode Pembayaran Tagihan</label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <label :class="['relative flex flex-col p-3 rounded-xl border cursor-pointer transition-all', activationForm.billing_type === 'prabayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <input type="radio" value="prabayar" v-model="activationForm.billing_type" class="sr-only">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-xs font-bold" :class="activationForm.billing_type === 'prabayar' ? 'text-purple-900' : 'text-gray-900'">Prabayar</span>
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center', activationForm.billing_type === 'prabayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="activationForm.billing_type === 'prabayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                        </div>
                                        <span class="text-[10px] text-gray-500">Bayar dulu baru pakai (Full 1 bulan di muka)</span>
                                    </label>

                                    <label :class="['relative flex flex-col p-3 rounded-xl border cursor-pointer transition-all', activationForm.billing_type === 'pascabayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <input type="radio" value="pascabayar" v-model="activationForm.billing_type" class="sr-only">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-xs font-bold" :class="activationForm.billing_type === 'pascabayar' ? 'text-purple-900' : 'text-gray-900'">Pasca Bayar</span>
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center', activationForm.billing_type === 'pascabayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="activationForm.billing_type === 'pascabayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                        </div>
                                        <span class="text-[10px] text-gray-500">Pakai dulu baru bayar (Postpaid)</span>
                                    </label>
                                </div>
                            </div>

                            <!-- Sistem Sembunyi Fitur: Prorata & Rumusan tampil saat siklus Kalender/Tgl Khusus (Prabayar maupun Pascabayar) -->
                            <div v-if="effectiveActivationCycle === 'anniversary'" class="p-3 bg-purple-50/70 border border-purple-200 rounded-xl text-[11px] text-purple-900">
                                <span class="font-bold block">Siklus Sesuai Tanggal Aktivasi (Anniversary — Flat)</span>
                                <span v-if="activationForm.billing_type === 'prabayar'" class="text-purple-800">Pelanggan Prabayar membayar penuh 1 bulan di muka saat aktivasi tanpa pemotongan prorata kalender. Perpanjangan bulan berikutnya jatuh di tanggal yang sama setiap bulan.</span>
                                <span v-else class="text-purple-800">Tagihan berjalan 1 bulan penuh terhitung sejak tanggal aktivasi tanpa pemotongan prorata kalender.</span>
                            </div>

                            <div v-else class="p-3.5 bg-purple-50/70 border border-purple-200 rounded-xl space-y-2.5 animate-fade-in">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2.5 cursor-pointer">
                                        <input type="checkbox" v-model="activationForm.is_prorata" class="w-4 h-4 text-purple-600 rounded border-gray-300 focus:ring-purple-500">
                                        <span class="text-xs font-bold text-purple-950">
                                            Hitung Tagihan Pertama secara Prorata
                                        </span>
                                    </label>
                                    <span class="text-[10px] font-bold px-2 py-0.5 bg-purple-200/80 text-purple-800 rounded-full">
                                        Hanya 1 Kali
                                    </span>
                                </div>
                                <div v-if="activationForm.is_prorata" class="space-y-1.5 pt-1 border-t border-purple-200/70">
                                    <label class="block text-[11px] font-bold text-purple-900">Rumusan Prorata Pelanggan Ini:</label>
                                    <select v-model="activationForm.prorata_formula" class="w-full bg-white border border-purple-200 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-purple-950 focus:ring-2 focus:ring-purple-500">
                                        <option value="default">Ikuti Default Perusahaan ({{ formatProrataFormulaName(page.props.billingSettings?.prorata_formula || 'exact_days') }})</option>
                                        <option value="exact_days">Sangat Akurat (Bulan Berjalan) — Harga / Hari Bulan Ini × Hari Pakai</option>
                                        <option value="fixed_30">Konstan 30 Hari — Harga / 30 × Hari Pakai</option>
                                        <option value="mid_month">Paruh Bulan (Cut-Off Tengah) — Diskon 50% Lewat Tengah Siklus</option>
                                    </select>
                                    <p v-if="activationForm.billing_type === 'prabayar'" class="text-[10.5px] text-purple-700 leading-snug">
                                        Tagihan pertama Prabayar dihitung prorata hingga akhir siklus kalender (s/d sebelum tgl {{ effectiveActivationIssueDay }}) dan dibayar di muka saat aktivasi; bulan berikutnya normal penuh.
                                    </p>
                                </div>
                                <p v-else class="text-[11px] text-purple-700 leading-relaxed pl-6.5">
                                    <span v-if="activationForm.billing_type === 'prabayar'">Prorata dimatikan untuk pelanggan ini. Tagihan pertama Prabayar dibayar penuh 1 bulan di muka saat aktivasi.</span>
                                    <span v-else>Prorata dimatikan untuk pelanggan ini. Tagihan pertama ditagih penuh 1 bulan pada tanggal terbit siklus berikutnya.</span>
                                </p>
                            </div>

                            <!-- 3. Mode Jatuh Tempo & Jadwal Isolir Per Pelanggan -->
                            <div class="pt-2 border-t border-gray-200 space-y-2.5">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <label class="block text-[11px] font-bold text-rose-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <span>⏱️</span>
                                        <span>Mode Jatuh Tempo &amp; Jadwal Isolir (WIB)</span>
                                    </label>
                                    <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200">
                                        Default: {{ defaultIsolationSummary }}
                                    </span>
                                </div>

                                <div :class="['grid grid-cols-1 gap-2', (isActivationPrabayarKalender && defaultIsolationIsDueDays) ? 'sm:grid-cols-1' : (isActivationPrabayarKalender ? 'sm:grid-cols-2' : 'sm:grid-cols-3')]">
                                    <label v-if="!(isActivationPrabayarKalender && defaultIsolationIsDueDays)" :class="['flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all text-xs', activationForm.isolate_mode === 'default' ? 'border-indigo-600 bg-indigo-50/70 ring-1 ring-indigo-600 font-bold text-indigo-950' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300']">
                                        <input type="radio" value="default" v-model="activationForm.isolate_mode" class="sr-only">
                                        <span>Ikuti Default</span>
                                    </label>
                                    <label v-if="!isActivationPrabayarKalender" :class="['flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all text-xs', activationForm.isolate_mode === 'due_days' ? 'border-rose-600 bg-rose-50/70 ring-1 ring-rose-600 font-bold text-rose-950' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300']">
                                        <input type="radio" value="due_days" v-model="activationForm.isolate_mode" class="sr-only">
                                        <span>H+Hari (Toleransi)</span>
                                    </label>
                                    <label :class="['flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all text-xs', activationForm.isolate_mode === 'fixed_date' ? 'border-rose-600 bg-rose-50/70 ring-1 ring-rose-600 font-bold text-rose-950' : 'border-gray-200 bg-white text-slate-700 hover:border-gray-300']">
                                        <input type="radio" value="fixed_date" v-model="activationForm.isolate_mode" class="sr-only">
                                        <span>Tanggal Tetap</span>
                                    </label>
                                </div>

                                <div v-if="activationForm.isolate_mode === 'due_days' && !isActivationPrabayarKalender" class="p-3 bg-rose-50/60 border border-rose-200 rounded-xl grid grid-cols-1 sm:grid-cols-2 gap-3 animate-fade-in">
                                    <div>
                                        <label class="block text-[11px] font-bold text-rose-900 mb-1">Toleransi Hari (H+X dari Terbit)</label>
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-xs font-bold text-rose-700">H+</span>
                                            <input type="number" v-model.number="activationForm.isolate_days" min="0" max="31" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-bold text-rose-900" placeholder="3" />
                                            <span class="text-[11px] text-rose-700 shrink-0">hari</span>
                                        </div>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-rose-900 mb-1">Jam Isolir Otomatis (WIB)</label>
                                        <input type="time" v-model="activationForm.isolate_time" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-rose-900" />
                                    </div>
                                </div>

                                <div v-else-if="activationForm.isolate_mode === 'fixed_date'" class="p-3 bg-rose-50/60 border border-rose-200 rounded-xl space-y-2 animate-fade-in">
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-bold text-rose-900 mb-1">Tanggal Isolir Tetap (1–31)</label>
                                            <div class="flex items-center gap-1.5">
                                                <span class="text-[11px] text-rose-700">Tgl</span>
                                                <input type="number" v-model.number="activationForm.isolate_day" min="1" max="31" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-bold text-rose-900" placeholder="12" />
                                            </div>
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-bold text-rose-900 mb-1">Jam Isolir Otomatis (WIB)</label>
                                            <input type="time" v-model="activationForm.isolate_time" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-rose-900" />
                                        </div>
                                    </div>
                                    <p class="text-[10.5px] text-rose-700 leading-snug">
                                        Jika tanggal isolir lebih kecil dari tanggal terbit invoice, jadwal otomatis masuk bulan berikutnya (tgl 29–31 menyesuaikan akhir bulan).
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Banner Khusus Free Home Tanpa Tagihan & Siklus Invoice -->
                        <div v-if="activationForm.service_status === 'free_home'" class="p-4 bg-gradient-to-r from-amber-50 via-orange-50 to-yellow-50 border border-amber-200 rounded-xl space-y-2">
                            <div class="flex items-center gap-2">
                                <span class="text-xl">🏠</span>
                                <div>
                                    <h4 class="text-xs font-bold text-amber-950 uppercase tracking-wider">Aktivasi Mode Free Home (Voucher Rumahan ONT)</h4>
                                    <p class="text-[11px] text-amber-800">Pelanggan tidak dikenakan tagihan aktivasi dan tidak membentuk invoice.</p>
                                </div>
                            </div>
                            <p class="text-[11px] text-amber-900 leading-relaxed">
                                Pelanggan menggunakan ONT di rumah khusus untuk koneksi voucher hotspot. Sistem tidak akan membuat invoice tagihan atau piutang bulanan.
                            </p>
                        </div>

                        <!-- Akun Login Portal Pelanggan (/my) -->
                        <div class="p-4 rounded-xl border transition-all space-y-3" :class="activationForm.create_portal_account ? 'bg-indigo-50/70 border-indigo-200/90' : 'bg-slate-50 border-slate-200'">
                            <div class="flex items-center justify-between gap-3">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <span class="text-lg shrink-0 mt-0.5">🔐</span>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-xs font-bold text-slate-900">Akun Login Portal Pelanggan (/my)</span>
                                            <span
                                                v-if="activeCustomer?.user?.email"
                                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300"
                                            >
                                                ✓ Sudah Terdaftar
                                            </span>
                                            <span
                                                v-else
                                                :class="['px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide border', activationForm.create_portal_account ? 'bg-indigo-100 text-indigo-800 border-indigo-300' : 'bg-slate-200 text-slate-600 border-slate-300']"
                                            >
                                                {{ activationForm.create_portal_account ? 'Buat Saat Aktivasi' : 'Lewati' }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                            <span v-if="activeCustomer?.user?.email">
                                                Akun sudah tertaut ke <strong class="font-mono text-indigo-700">{{ activeCustomer.user.email }}</strong>. Aktifkan switch jika ingin memperbarui password atau mengirim ulang detail login ke WA.
                                            </span>
                                            <span v-else>
                                                Pelanggan langsung bisa login ke Portal Pelanggan untuk cek tagihan, bayar QRIS/VA, &amp; otomatis tersinkron dengan WhatsApp Tagihan.
                                            </span>
                                        </p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" v-model="activationForm.create_portal_account" class="sr-only peer">
                                    <div class="w-11 h-6 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                                </label>
                            </div>

                            <div v-if="activationForm.create_portal_account" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-indigo-200/70">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                        Username / Email Login Portal <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="activationForm.portal_email"
                                        type="email"
                                        placeholder="contoh: cus001234@pelanggan.viruzs.net"
                                        class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-2 text-xs font-mono font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                        required
                                    />
                                    <p v-if="activationForm.errors.portal_email" class="text-[11px] text-rose-600 font-semibold mt-1">
                                        {{ activationForm.errors.portal_email }}
                                    </p>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                        Password Login Portal <span v-if="!activeCustomer?.user?.email" class="text-rose-500">*</span>
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        <div class="relative flex-1 min-w-0">
                                            <input
                                                v-model="activationForm.portal_password"
                                                :type="showActivationPortalPass ? 'text' : 'password'"
                                                :placeholder="activeCustomer?.user?.email ? 'Kosongkan jika tetap' : 'Min. 6 karakter'"
                                                :required="!activeCustomer?.user?.email"
                                                minlength="6"
                                                class="w-full bg-white border border-indigo-200 rounded-lg pl-3 pr-8 py-2 text-xs font-mono font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                            />
                                            <button
                                                type="button"
                                                @click="showActivationPortalPass = !showActivationPortalPass"
                                                class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs cursor-pointer"
                                                :title="showActivationPortalPass ? 'Sembunyikan' : 'Tampilkan'"
                                            >
                                                {{ showActivationPortalPass ? '🙈' : '👁️' }}
                                            </button>
                                        </div>
                                        <button
                                            type="button"
                                            @click="regenerateActivationPortalPassword"
                                            class="px-2.5 py-2 rounded-lg bg-white hover:bg-indigo-100 border border-indigo-200 text-indigo-700 text-[11px] font-bold shrink-0 transition-colors cursor-pointer"
                                            title="Generate password acak aman"
                                        >
                                            🎲 Acak
                                        </button>
                                    </div>
                                    <p v-if="activationForm.errors.portal_password" class="text-[11px] text-rose-600 font-semibold mt-1">
                                        {{ activationForm.errors.portal_password }}
                                    </p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="activationForm.portal_send_wa"
                                            class="rounded border-indigo-300 text-emerald-600 focus:ring-emerald-500"
                                        />
                                        <span class="text-[11.5px] font-semibold text-slate-700">
                                            💬 Kirim detail akun login Portal Pelanggan ke WhatsApp (<span class="font-mono text-indigo-700">{{ activeCustomer?.phone || 'Nomor belum diisi' }}</span>) otomatis setelah aktivasi
                                        </span>
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Kontrol ON/OFF Akun Affiliate di Portal Pelanggan -->
                        <div v-if="!isResellerVoucher && canConfigureCustomerAffiliate" :class="['p-3.5 rounded-xl border transition-all flex items-center justify-between gap-3', activationForm.portal_affiliate_enabled ? 'bg-emerald-50/70 border-emerald-200' : 'bg-slate-50 border-slate-200']">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="text-lg shrink-0 mt-0.5">{{ activationForm.portal_affiliate_enabled ? '🤝' : '🚫' }}</span>
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="text-xs font-bold text-slate-900">Akun Affiliate Portal Pelanggan (/my)</span>
                                        <span :class="['px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide border', activationForm.portal_affiliate_enabled ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-slate-200 text-slate-600 border-slate-300']">
                                            {{ activationForm.portal_affiliate_enabled ? 'ON • Aktif' : 'OFF • Nonaktif' }}
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                        <span v-if="activationForm.portal_affiliate_enabled">Pelanggan dapat memakai program Affiliate, kode referral, booking pelanggan baru &amp; downline di Portal Pelanggan.</span>
                                        <span v-else>Fitur &amp; menu Affiliate di Portal Pelanggan disembunyikan dan diblokir khusus untuk pelanggan ini.</span>
                                    </p>
                                </div>
                            </div>
                            <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                <input type="checkbox" v-model="activationForm.portal_affiliate_enabled" class="sr-only peer">
                                <div class="w-11 h-6 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                            </label>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Aktivasi</label>
                            <input v-model="activationForm.activation_date" type="date" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" required />
                        </div>

                        <!-- Info Khusus Migrasi -->
                        <div v-if="customerIncentivesPreview.isMigrated" class="p-3 bg-amber-50/80 rounded-xl border border-amber-200/80 text-amber-900 text-xs flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-sm">ℹ️</span>
                                <div>
                                    <span class="font-bold">Pelanggan Hasil Migrasi:</span>
                                    <span class="text-amber-800 ml-1">Insentif internal teknisi & sales dinonaktifkan (hanya fee market affiliate luar yang berlaku).</span>
                                </div>
                            </div>
                            <span v-if="customerIncentivesPreview.hasAny" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-200 text-amber-900">Affiliate Luar Aktif</span>
                        </div>

                        <!-- Info Khusus Reseller Voucher (Tanpa Fee Karyawan) -->
                        <div v-if="isResellerVoucher" class="p-3.5 bg-blue-50/90 rounded-xl border border-blue-200 text-blue-950 text-xs flex items-start justify-between gap-2 shadow-xs">
                            <div class="flex items-start gap-2.5">
                                <span class="text-base">🎟️</span>
                                <div>
                                    <span class="font-bold block text-blue-950">Reseller Voucher: Bebas Fee Karyawan</span>
                                    <span class="text-blue-800 text-[11px] leading-relaxed">Tidak ada fee untuk karyawan (Fee Booking, Fee Survey, maupun Fee Pasang) karena kemitraan voucher difasilitasi gratis oleh perusahaan. Reseller hanya menjual voucher hotspot.</span>
                                </div>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-blue-200 text-blue-900 whitespace-nowrap">Bebas Fee</span>
                        </div>

                        <!-- Modul Fee Booking, Survey & Instalasi (Selalu Tampil untuk Non-Reseller-Voucher) -->
                        <ActivationFeePanel
                            v-if="!isResellerVoucher"
                            :preview="customerIncentivesPreview"
                            :form="activationForm"
                            :customer="activeCustomer"
                            :master-fee-config="masterFeeConfig"
                            :master-fees="masterFees"
                            :master-fee-pasang="masterFeePasang"
                            :is-edit-mode="false"
                        />

                        <!-- Simulasi Tagihan Invoice Pertama (Hanya Berbayar & Gratis, Bukan Reseller Voucher) -->
                        <div v-if="canViewNominal && !isResellerVoucher && invoiceSimulation && activationForm.service_status !== 'free_home'" class="bg-gradient-to-br from-slate-50 via-purple-50/40 to-slate-50 p-4 rounded-xl border border-purple-200/90 shadow-sm space-y-3">
                            <div class="flex items-center justify-between border-b border-purple-100 pb-2.5">
                                <div class="flex items-center gap-2">
                                    <div class="w-7 h-7 rounded-lg bg-purple-600 text-white flex items-center justify-center text-sm shadow-sm font-bold">
                                        🧾
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wider">Simulasi Tagihan Pertama</h4>
                                        <p class="text-[10px] text-gray-500">Estimasi tagihan invoice yang langsung terbentuk</p>
                                    </div>
                                </div>
                                <span :class="[
                                    'text-[10px] font-bold px-2.5 py-0.5 rounded-full border shadow-2xs',
                                    invoiceSimulation.isGratis ? 'bg-emerald-100 text-emerald-800 border-emerald-300' :
                                    (invoiceSimulation.isProrata ? 'bg-amber-100 text-amber-900 border-amber-300' : 
                                    (invoiceSimulation.billingType === 'prabayar' ? 'bg-purple-100 text-purple-900 border-purple-200' : 'bg-blue-100 text-blue-900 border-blue-200'))
                                ]">
                                    {{ invoiceSimulation.badgeLabel }}
                                </span>
                            </div>

                            <!-- Rincian Biaya -->
                            <div class="space-y-1.5 text-xs">
                                <div class="flex justify-between items-center py-1 border-b border-gray-100">
                                    <span class="text-gray-600">Paket Berlangganan</span>
                                    <span class="font-semibold text-gray-900">{{ invoiceSimulation.packageName }} ({{ formatRupiah(invoiceSimulation.basePrice) }}/bln)</span>
                                </div>
                                
                                <div class="flex justify-between items-start py-1 border-b border-gray-100">
                                    <div>
                                        <span class="text-gray-600 block">Periode Pemakaian</span>
                                        <span v-if="invoiceSimulation.formulaDesc" class="text-[10px] text-purple-700 font-mono block mt-0.5">
                                            Rumus: {{ invoiceSimulation.formulaDesc }}
                                        </span>
                                    </div>
                                    <span class="font-semibold text-gray-900 text-right">{{ invoiceSimulation.periodText }}</span>
                                </div>

                                <div class="flex justify-between items-center py-1 border-b border-gray-100">
                                    <span class="text-gray-600">Biaya Pokok</span>
                                    <span class="font-bold text-gray-900">{{ formatRupiah(invoiceSimulation.subtotal) }}</span>
                                </div>

                                <div v-if="invoiceSimulation.totalTaxPercent > 0 && !invoiceSimulation.isGratis" class="flex justify-between items-center py-1 border-b border-gray-100 text-purple-700">
                                    <span class="flex items-center gap-1">
                                        Pajak ({{ invoiceSimulation.taxBreakdownText }})
                                    </span>
                                    <span class="font-semibold">+ {{ formatRupiah(invoiceSimulation.taxAmount) }}</span>
                                </div>

                                <div v-if="invoiceSimulation.isGratis" class="flex justify-between items-center py-1 border-b border-gray-100 text-emerald-600 font-semibold">
                                    <span>Status Layanan</span>
                                    <span>Gratis (Rp 0)</span>
                                </div>

                                <!-- Total Tagihan Pertama -->
                                <div class="flex justify-between items-center pt-2">
                                    <div>
                                        <span class="text-xs font-bold text-gray-800 block">Total Tagihan Pertama</span>
                                        <span class="text-[10px] text-gray-500">Tanggal Isolir: <strong class="text-rose-600 font-semibold">{{ invoiceSimulation.dueDate }}</strong></span>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-sm sm:text-base font-extrabold text-purple-700 bg-purple-100/70 px-3 py-1 rounded-lg border border-purple-200">
                                            {{ formatRupiah(invoiceSimulation.totalAmount) }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Catatan Bulan Berikutnya jika Prorata -->
                            <div v-if="invoiceSimulation.isProrata" class="bg-amber-50/80 border border-amber-200/80 rounded-lg p-2.5 text-[11px] text-amber-800 flex items-start gap-2">
                                <svg class="w-4 h-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div class="leading-relaxed">
                                    Prorata hanya berlaku <strong>1 kali</strong> pada invoice pertama ini. Bulan berikutnya (<span class="font-semibold">{{ invoiceSimulation.nextBillingMonthName }}</span>), tagihan otomatis normal pascabayar penuh sebesar <strong class="text-amber-950">{{ formatRupiah(invoiceSimulation.nextMonthNormalTotal) }}</strong> (terbit setiap tgl {{ invoiceSimulation.issueDateSetting }}).
                                </div>
                            </div>
                        </div>

                        <!-- WiFi Pelanggan (SSID & Sandi HP) -->
                        <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200 mb-4">
                            <label class="block text-xs font-bold text-emerald-950 uppercase mb-2">📶 WiFi Pelanggan (SSID & Sandi HP)</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-medium text-emerald-900 mb-1">Nama WiFi (SSID)</label>
                                    <input v-model="activationForm.wifi_ssid" type="text" class="w-full bg-white border border-emerald-300 rounded-lg px-3 py-2 text-sm shadow-sm focus:ring-2 focus:ring-emerald-500" placeholder="Misal: WiFi-Rumah" />
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-emerald-900 mb-1">Sandi WiFi</label>
                                    <input v-model="activationForm.wifi_password" type="text" class="w-full bg-white border border-emerald-300 rounded-lg px-3 py-2 text-sm font-mono shadow-sm focus:ring-2 focus:ring-emerald-500" placeholder="Sandi WiFi..." />
                                </div>
                            </div>
                        </div>

                        <!-- Banner Bypass PPPoE & Hotspot Radius untuk Free Home -->
                        <div v-if="activationForm.service_status === 'free_home'" class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                            <div class="flex items-center gap-2 text-slate-800">
                                <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span class="text-xs font-bold text-slate-900 uppercase tracking-wider">PPPoE & Hotspot Radius Dilewati</span>
                            </div>
                            <p class="text-xs text-slate-600 leading-relaxed">
                                Karena pelanggan <strong>Free Home</strong> menggunakan voucher hotspot untuk akses internet melalui Wi-Fi ONT rumahan, <strong>akun PPPoE / secret Radius mikrotik tidak dibuat dan tidak disinkronisasi</strong>. ONT siap memancarkan sinyal Wi-Fi login voucher secara stabil.
                            </p>
                        </div>

                        <template v-else>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-sm font-medium text-gray-700">
                                            {{ activationForm.access_mode === 'HOTSPOT/MEMBER' ? 'Username Hotspot / Member' : 'PPPoE / Member Username' }}
                                        </label>
                                        <button type="button" @click="generateActivationPppoe" :disabled="isGeneratingActivationPppoe" class="text-[11px] text-purple-600 hover:text-purple-800 font-semibold flex items-center gap-1 cursor-pointer disabled:opacity-50">
                                            <svg :class="{'animate-spin': isGeneratingActivationPppoe}" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            {{ isGeneratingActivationPppoe ? 'Generating...' : 'Generate' }}
                                        </button>
                                    </div>
                                    <div class="relative">
                                        <input v-model="activationForm.pppoe_user" type="text" class="w-full bg-white border rounded-lg px-4 py-2.5 focus:ring-2 shadow-sm transition-all text-sm font-mono pr-8"
                                            :class="activationPppoeStatus === 'duplicate' ? 'border-rose-400 focus:ring-rose-500 focus:border-rose-500 bg-rose-50/30' : activationPppoeStatus === 'available' ? 'border-emerald-400 focus:ring-emerald-500 focus:border-emerald-500' : 'border-gray-200 focus:ring-purple-500 focus:border-purple-500'"
                                            :placeholder="activationForm.access_mode === 'HOTSPOT/MEMBER' ? 'username_member' : 'user@isp'" />
                                        <span v-if="activationPppoeStatus === 'checking'" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs">
                                            <svg class="w-4 h-4 animate-spin inline" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                        </span>
                                        <span v-else-if="activationPppoeStatus === 'available'" class="absolute right-3 top-1/2 -translate-y-1/2 text-emerald-500 text-sm font-bold" title="Tersedia & Bebas Bentrok">✓</span>
                                        <span v-else-if="activationPppoeStatus === 'duplicate'" class="absolute right-3 top-1/2 -translate-y-1/2 text-rose-500 text-sm font-bold" title="Username Duplikat">⚠️</span>
                                    </div>
                                    <p v-if="activationPppoeStatus === 'duplicate'" class="text-[11px] text-rose-600 font-medium mt-1">
                                        {{ activationPppoeConflictMessage }}
                                    </p>
                                    <p v-else-if="activationPppoeStatus === 'available'" class="text-[11px] text-emerald-600 font-medium mt-1">
                                        ✓ Akun PPPoE / Member tersedia & bebas bentrok.
                                    </p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                        {{ activationForm.access_mode === 'HOTSPOT/MEMBER' ? 'Password Hotspot / Member' : 'PPPoE / Member Password' }}
                                    </label>
                                    <input v-model="activationForm.pppoe_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all text-sm font-mono" placeholder="***" />
                                </div>
                            </div>
                        </template>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Mode Akses (Catatan)</label>
                                <select v-model="activationForm.access_mode" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all">
                                    <option value="PPPOE">PPPoE</option>
                                    <option value="HOTSPOT/MEMBER">Hotspot / Member</option>
                                    <option value="STATIC">Static IP</option>
                                    <option value="DHCP">DHCP / Dynamic</option>
                                    <option value="Bridge">Bridge</option>
                                </select>
                            </div>
                            
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">VLAN Mode</label>
                                <select v-model="activationForm.vlan_mode" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all">
                                    <option value="">-- Pilih --</option>
                                    <option value="Route">Route</option>
                                    <option value="Bridge">Bridge</option>
                                    <option value="VLAN">VLAN (Tagged)</option>
                                    <option value="Untagged">Untagged</option>
                                </select>
                            </div>
                            
                            <div v-if="activationForm.vlan_mode === 'VLAN'" class="col-span-full">
                                <label class="block text-sm font-medium text-gray-700 mb-1">No VLAN ID</label>
                                <input v-model="activationForm.vlan_id" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="Misal: 100" />
                            </div>
                        </div>
                        
                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                            <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Akses Login ONT</h4>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">IP Login ONT</label>
                                <input v-model="activationForm.ip_login" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="192.168.1.1" />
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Username ONT</label>
                                    <input v-model="activationForm.login_user" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="admin" />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Password ONT</label>
                                    <input v-model="activationForm.login_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="admin" />
                                </div>
                            </div>
                        </div>
                        
                        <!-- Hotspot Gratis (Ditiadakan jika Free Home) -->
                        <div v-if="activationForm.service_status !== 'free_home'" class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" v-model="activationForm.free_hotspot" class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 w-4 h-4">
                                <span class="text-sm font-semibold text-gray-700">Berikan Gratis 1 User Hotspot</span>
                            </label>

                            <div v-if="activationForm.free_hotspot" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">User Hotspot</label>
                                    <input v-model="activationForm.hotspot_user" @input="checkActivationHotspotUser" type="text" class="w-full bg-white border rounded-lg px-4 py-2.5 shadow-sm transition-all" :class="(activationHotspotStatus === 'duplicate' || activationForm.errors.hotspot_user) ? 'border-rose-400 bg-rose-50/40 focus:ring-2 focus:ring-rose-500' : (activationHotspotStatus === 'available' ? 'border-emerald-400 focus:ring-2 focus:ring-emerald-500' : 'border-gray-200 focus:ring-2 focus:ring-purple-500 focus:border-purple-500')" placeholder="Ketik manual username hotspot unik" />
                                    <p v-if="activationForm.errors.hotspot_user" class="mt-1 text-xs font-semibold text-rose-600">⚠️ {{ activationForm.errors.hotspot_user }}</p>
                                    <p v-else-if="activationHotspotStatus === 'checking'" class="mt-1 text-[11px] text-gray-500">Memeriksa ketersediaan...</p>
                                    <p v-else-if="activationHotspotStatus === 'duplicate'" class="mt-1 text-xs font-semibold text-rose-600">⚠️ {{ activationHotspotMessage }}</p>
                                    <p v-else-if="activationHotspotStatus === 'available'" class="mt-1 text-[11px] font-semibold text-emerald-600">✓ {{ activationHotspotMessage }}</p>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Password Hotspot</label>
                                    <input v-model="activationForm.hotspot_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="***" />
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-sm font-medium text-gray-700">VLAN ID Hotspot</label>
                                        <button v-if="resolveDefaultHotspotVlan(activeCustomer)" type="button" @click="activationForm.hotspot_vlan_id = resolveDefaultHotspotVlan(activeCustomer)" class="text-[10px] text-purple-700 hover:text-purple-900 bg-purple-100 hover:bg-purple-200 px-1.5 py-0.5 rounded font-bold transition-all flex items-center gap-0.5 cursor-pointer" title="Sinkronkan dengan VLAN Hotspot OLT PON">
                                            <span>⚡ OLT: {{ resolveDefaultHotspotVlan(activeCustomer) }}</span>
                                        </button>
                                    </div>
                                    <input v-model="activationForm.hotspot_vlan_id" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" :placeholder="resolveDefaultHotspotVlan(activeCustomer) ? `Auto: ${resolveDefaultHotspotVlan(activeCustomer)}` : 'Misal: 200'" />
                                </div>
                            </div>
                        </div>

                        <!-- Pengaturan Pajak Pelanggan (Ditiadakan jika Free Home atau Reseller Voucher) -->
                        <div v-if="!isResellerVoucher && activationForm.service_status !== 'free_home'" class="bg-white border rounded-xl p-4 shadow-sm space-y-3 transition-all"
                            :class="activationForm.enable_tax ? 'border-purple-200 ring-1 ring-purple-100 bg-purple-50/20' : 'border-gray-200 bg-gray-50/50'">
                            
                            <!-- Jika user berwenang (Admin/Finance/customers_tax_toggle): Tampilkan kontrol aktif -->
                            <template v-if="canToggleTax">
                                <div class="flex items-center justify-between">
                                    <label for="enable_tax" class="flex items-center gap-2.5 cursor-pointer select-none">
                                        <input 
                                            type="checkbox" 
                                            id="enable_tax" 
                                            v-model="activationForm.enable_tax" 
                                            class="w-4 h-4 rounded border-gray-300 text-purple-600 focus:ring-purple-500 cursor-pointer transition-colors"
                                        />
                                        <span class="text-xs font-bold text-gray-700 uppercase tracking-wider">
                                            Pengaturan Pajak Pelanggan (PPN)
                                        </span>
                                    </label>
                                    
                                    <span 
                                        class="text-[10px] font-bold px-2 py-0.5 rounded-full border transition-all"
                                        :class="activationForm.enable_tax 
                                            ? 'bg-purple-100 text-purple-700 border-purple-200' 
                                            : 'bg-gray-100 text-gray-500 border-gray-200'"
                                    >
                                        {{ activationForm.enable_tax ? 'PPN Aktif (' + (activationForm.tax_ppn || 11) + '%)' : 'Bebas PPN (Nonaktif)' }}
                                    </span>
                                </div>

                                <!-- Form Input PPN (Muncul jika enable_tax aktif) -->
                                <div v-if="activationForm.enable_tax" class="pt-2 border-t border-purple-100/60 space-y-2">
                                    <p class="text-[11px] text-gray-500">Pajak Pertambahan Nilai (PPN) yang ditambahkan ke invoice tagihan pelanggan:</p>
                                    <div class="max-w-xs">
                                        <label class="block text-xs font-semibold text-gray-700 mb-1">PPN (%)</label>
                                        <div class="relative">
                                            <input 
                                                v-model="activationForm.tax_ppn" 
                                                type="number" 
                                                step="0.01" 
                                                min="0" 
                                                max="100" 
                                                class="w-full bg-white border border-gray-200 rounded-lg pr-7 pl-3 py-2 text-sm focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all font-semibold text-purple-700" 
                                                placeholder="11" 
                                            />
                                            <span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 text-xs font-semibold">%</span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Informasi ketika Bebas Pajak -->
                                <div v-else class="pt-1.5 flex items-center gap-2 text-xs text-emerald-700 bg-emerald-50/70 p-2.5 rounded-lg border border-emerald-100">
                                    <svg class="w-4 h-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>Pelanggan ini <strong>bebas pajak</strong> (invoice tidak dikenakan PPN / 0%).</span>
                                </div>
                            </template>

                            <!-- Jika user NON-Admin / NON-Finance (CS, Teknisi, Sales): SELALU CENTANG, TERKUNCI & TIDAK BISA DIUBAH -->
                            <template v-else>
                                <div class="flex items-center justify-between p-2.5 bg-gradient-to-r from-purple-50/80 via-indigo-50/40 to-slate-50 border border-purple-200/80 rounded-xl">
                                    <div class="flex items-center gap-2.5 select-none">
                                        <div class="w-5 h-5 rounded-md bg-purple-600 text-white flex items-center justify-center text-xs font-bold shadow-xs">
                                            ✓
                                        </div>
                                        <div>
                                            <span class="text-xs font-bold text-gray-800 uppercase tracking-wider flex items-center gap-1.5">
                                                Pengaturan Pajak Pelanggan (PPN)
                                                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 flex items-center gap-1">
                                                    🔒 Selalu Aktif &amp; Terkunci
                                                </span>
                                            </span>
                                            <p class="text-[11px] text-gray-500 mt-0.5">
                                                Pajak PPN ({{ activationForm.tax_ppn || 11 }}%) wajib dikenakan saat aktivasi.
                                            </p>
                                        </div>
                                    </div>
                                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-purple-100 text-purple-700 border border-purple-200 shadow-2xs">
                                        PPN Aktif ({{ activationForm.tax_ppn || 11 }}%)
                                    </span>
                                </div>
                            </template>
                        </div>

                        <!-- Status Pembayaran Biaya Pasang Baru (PSB) -->
                        <div v-if="isResellerVoucher" class="p-3.5 bg-slate-50 border border-slate-200 rounded-xl flex items-center justify-between">
                            <div class="flex items-center gap-2.5">
                                <span class="text-base">🎁</span>
                                <div>
                                    <span class="text-xs font-bold text-slate-800 block">Biaya Pasang Baru (PSB)</span>
                                    <span class="text-[11px] text-slate-600">Gratis Rp 0 (Fasilitas Resmi Perusahaan)</span>
                                </div>
                            </div>
                            <span class="text-[10px] font-bold px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-700">
                                Bebas Biaya
                            </span>
                        </div>

                        <div v-else class="bg-white border rounded-xl p-4 shadow-sm space-y-3 transition-all"
                            :class="activationForm.psb_payment_status === 'paid' ? 'border-emerald-200 ring-1 ring-emerald-100 bg-emerald-50/20' : (activationForm.psb_payment_status === 'unpaid' ? 'border-rose-200 ring-1 ring-rose-100 bg-rose-50/20' : 'border-gray-200 bg-gray-50/40')">
                            
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="w-6 h-6 rounded-lg flex items-center justify-center font-bold text-xs"
                                        :class="activationForm.psb_payment_status === 'paid' ? 'bg-emerald-100 text-emerald-700' : (activationForm.psb_payment_status === 'unpaid' ? 'bg-rose-100 text-rose-700' : 'bg-gray-100 text-gray-600')">
                                        Rp
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-800 uppercase tracking-wider block">
                                            Status Biaya Pasang Baru (PSB)
                                        </span>
                                        <span class="text-[11px] text-gray-500">
                                            Nominal: <strong class="font-mono text-gray-900">{{ formatRupiah(activeCustomer?.installation_fee || 0) }}</strong>
                                        </span>
                                    </div>
                                </div>
                                <span 
                                    class="text-[10px] font-bold px-2.5 py-0.5 rounded-full border transition-all"
                                    :class="activationForm.psb_payment_status === 'paid' 
                                        ? 'bg-emerald-100 text-emerald-800 border-emerald-200' 
                                        : (activationForm.psb_payment_status === 'unpaid' ? 'bg-rose-100 text-rose-800 border-rose-200' : 'bg-gray-100 text-gray-600 border-gray-200')"
                                >
                                    {{ activationForm.psb_payment_status === 'paid' ? '✓ Lunas (Masuk Kas)' : (activationForm.psb_payment_status === 'unpaid' ? '⚠️ Belum Lunas (Piutang)' : 'Bebas Biaya') }}
                                </span>
                            </div>

                            <!-- Opsi Pilihan Status PSB -->
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 pt-1">
                                <label :class="['flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-all', activationForm.psb_payment_status === 'paid' ? 'border-emerald-600 bg-emerald-50/60 ring-1 ring-emerald-600 shadow-2xs' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <input type="radio" value="paid" v-model="activationForm.psb_payment_status" class="sr-only">
                                    <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.psb_payment_status === 'paid' ? 'border-emerald-600 bg-emerald-600' : 'border-gray-300']">
                                        <div v-if="activationForm.psb_payment_status === 'paid'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-900 block">Sudah Lunas</span>
                                        <span class="text-[10px] text-gray-500">Diterima teknisi/transfer</span>
                                    </div>
                                </label>

                                <label :class="['flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-all', activationForm.psb_payment_status === 'unpaid' ? 'border-rose-600 bg-rose-50/60 ring-1 ring-rose-600 shadow-2xs' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <input type="radio" value="unpaid" v-model="activationForm.psb_payment_status" class="sr-only">
                                    <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.psb_payment_status === 'unpaid' ? 'border-rose-600 bg-rose-600' : 'border-gray-300']">
                                        <div v-if="activationForm.psb_payment_status === 'unpaid'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-900 block">Belum Lunas</span>
                                        <span class="text-[10px] text-rose-600 font-semibold">Tunggakan/Piutang</span>
                                    </div>
                                </label>

                                <label :class="['flex items-center gap-2.5 p-3 rounded-xl border cursor-pointer transition-all', activationForm.psb_payment_status === 'free' ? 'border-slate-600 bg-slate-100 ring-1 ring-slate-600 shadow-2xs' : 'border-gray-200 bg-white hover:border-gray-300']">
                                    <input type="radio" value="free" v-model="activationForm.psb_payment_status" class="sr-only">
                                    <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', activationForm.psb_payment_status === 'free' ? 'border-slate-600 bg-slate-600' : 'border-gray-300']">
                                        <div v-if="activationForm.psb_payment_status === 'free'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                    </div>
                                    <div>
                                        <span class="text-xs font-bold text-gray-900 block">Gratis (Promo)</span>
                                        <span class="text-[10px] text-gray-500">Bebas biaya pasang</span>
                                    </div>
                                </label>
                            </div>

                            <!-- Pilihan Metode Penerimaan Kas jika Lunas -->
                            <div v-if="activationForm.psb_payment_status === 'paid'" class="pt-2 border-t border-emerald-100 flex items-center gap-4 text-xs">
                                <span class="font-semibold text-gray-700">Metode Bayar:</span>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" value="cash" v-model="activationForm.psb_payment_method" class="text-emerald-600 focus:ring-emerald-500">
                                    <span class="font-medium text-gray-800">💵 Tunai / Cash (Teknisi)</span>
                                </label>
                                <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                    <input type="radio" value="transfer" v-model="activationForm.psb_payment_method" class="text-emerald-600 focus:ring-emerald-500">
                                    <span class="font-medium text-gray-800">🏦 Transfer Bank</span>
                                </label>
                            </div>
                        </div>
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Tambahan (Opsional)</label>
                            <textarea v-model="activationForm.notes" rows="2" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="Catatan internal setelah aktivasi..."></textarea>
                        </div>
                    </div>
                    <div class="p-5 bg-gray-50 border-t border-gray-200 flex justify-end gap-3 rounded-b-2xl shrink-0">
                        <button type="button" @click="showActivationModal = false" class="px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-900 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors shadow-sm">Batal</button>
                        <button v-can="'customers_activation_activate'" type="submit" :disabled="activationForm.processing" class="px-6 py-2.5 bg-gradient-to-r from-purple-500 to-purple-600 hover:from-purple-600 hover:to-purple-700 text-white rounded-lg text-sm font-bold shadow-md hover:shadow-lg transition-all flex items-center gap-2">
                            <svg v-if="activationForm.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            {{ activationForm.processing ? 'Memproses...' : 'Aktivasi Sekarang' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Edit Data & Konfigurasi Aktivasi -->
        <Teleport to="body">
            <div v-if="showEditModal && editCustomer" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
                <div class="bg-white border border-gray-200 rounded-2xl shadow-xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden animate-fade-in-up">
                    <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-purple-50 to-purple-100/50 shrink-0">
                        <div class="flex items-center gap-3">
                            <span class="text-2xl">⚡</span>
                            <div>
                                <h3 class="text-lg font-bold text-purple-900 leading-tight">Edit Konfigurasi Aktivasi</h3>
                                <div class="flex items-center gap-2 mt-0.5 flex-wrap">
                                    <p class="text-xs text-purple-700 font-medium">{{ editCustomer.name }} ({{ editCustomer.customer_code }})</p>
                                    <span v-if="editCustomer.ont" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-purple-200/80 text-purple-900 border border-purple-300 flex items-center gap-1">
                                        <span>📟</span>
                                        <span>{{ editCustomer.ont.brand || 'ONT' }} {{ editCustomer.ont.model || '' }}</span>
                                        <span class="font-mono text-purple-800 font-medium">({{ editCustomer.ont.serial_number || '-' }})</span>
                                        <span v-if="(editCustomer.ont.description && editCustomer.ont.description.includes('Menggantikan SN')) || editCustomer.ont.last_rx_ticket_ref" class="ml-1 px-1.5 py-0.2 bg-amber-400 text-amber-950 rounded text-[9px] font-bold inline-flex items-center gap-0.5">
                                            <span>🔄</span> Ganti ONT
                                        </span>
                                    </span>
                                </div>
                            </div>
                        </div>
                        <button @click="showEditModal = false" class="text-gray-500 hover:text-gray-900">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitEditActivation" class="flex flex-col flex-1 min-h-0 overflow-hidden">
                        <div class="p-6 space-y-5 flex-1 min-h-0 overflow-y-auto">
                            <!-- Detail Data ONT & Pelanggan -->
                            <div class="bg-gray-50 p-4 rounded-xl border border-gray-200">
                                <div class="flex items-center justify-between mb-3">
                                    <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider">Detail Data ONT & Pelanggan</h4>
                                    <span v-if="editCustomer.ont" class="text-[10px] font-bold text-purple-700 bg-purple-50 px-2 py-0.5 rounded-md border border-purple-200 flex items-center gap-1">
                                        {{ editCustomer.ont.ont_id ? (editCustomer.ont.ont_id + ' • ') : '' }}{{ editCustomer.ont.brand || 'ONT' }} {{ editCustomer.ont.model || '' }}
                                        <span v-if="(editCustomer.ont.description && editCustomer.ont.description.includes('Menggantikan SN')) || editCustomer.ont.last_rx_ticket_ref" class="ml-1 px-1 bg-amber-400 text-amber-950 rounded text-[9px] font-bold">
                                            🔄 Pengganti
                                        </span>
                                    </span>
                                </div>

                                <!-- Banner Info Jika ONT Merupakan Unit Pengganti Tiket PGS/PGK -->
                                <div v-if="(editCustomer.ont?.description && editCustomer.ont.description.includes('Menggantikan SN')) || editCustomer.ont?.last_rx_ticket_ref" class="mb-3 p-3 bg-amber-50 border border-amber-300 rounded-xl flex items-start gap-2.5 text-xs text-amber-900 shadow-2xs">
                                    <span class="text-base leading-none">🔄</span>
                                    <div class="space-y-0.5">
                                        <div class="font-extrabold flex items-center gap-1.5 text-amber-950">
                                            <span>Perangkat ONT Hasil Pergantian Tiket</span>
                                            <span v-if="editCustomer.ont?.last_rx_ticket_ref" class="px-1.5 py-0.2 bg-amber-200 text-amber-900 rounded font-mono font-bold text-[10px]">
                                                #{{ editCustomer.ont.last_rx_ticket_ref }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-amber-800">
                                            {{ editCustomer.ont?.description || 'Unit baru ini telah dipasang dan disinkronkan otomatis dari penyelesaian tiket pergantian perangkat.' }}
                                        </p>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-y-3 gap-x-4 text-sm">
                                    <div v-if="editCustomer.affiliate_info?.is_affiliate_booking" class="col-span-2">
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Sumber Booking (Affiliate)</span>
                                        <span class="font-bold text-indigo-700 inline-flex items-center gap-1.5 flex-wrap mt-0.5">
                                            <span>🤝 {{ editCustomer.affiliate_info.referrer_name || 'Mitra Affiliate' }}</span>
                                            <span class="text-[11px] font-semibold text-slate-500">({{ editCustomer.affiliate_info.referrer_role_label }})</span>
                                            <span v-if="editCustomer.affiliate_info.referral_code" class="text-[10px] font-mono bg-indigo-50 text-indigo-700 border border-indigo-200 px-1.5 py-0.5 rounded">{{ editCustomer.affiliate_info.referral_code }}</span>
                                        </span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Nama Pelanggan</span>
                                        <span class="font-bold text-gray-900">{{ editCustomer.name }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Area / Wilayah</span>
                                        <span class="font-bold text-gray-900">{{ editCustomer.area || '-' }}</span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Nama / Tipe Perangkat ONT</span>
                                        <span class="font-bold text-purple-950 flex items-center gap-1.5 mt-0.5">
                                            <span>📟</span>
                                            <span>{{ editCustomer.ont?.brand || '-' }} {{ editCustomer.ont?.model || '' }}</span>
                                        </span>
                                    </div>
                                    <div>
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Serial Number & Kode ONT</span>
                                        <div class="flex items-center gap-1.5 flex-wrap mt-0.5">
                                            <span class="font-bold text-gray-900 font-mono text-xs">{{ editCustomer.ont?.serial_number || editCustomer.ont?.sn || '-' }}</span>
                                            <span v-if="editCustomer.ont?.ont_id" class="text-[10px] bg-purple-100 text-purple-800 border border-purple-200 px-1.5 py-0.5 rounded font-mono font-bold">
                                                {{ editCustomer.ont.ont_id }}
                                            </span>
                                            <span v-if="editCustomer.ont?.description && editCustomer.ont.description.includes('Menggantikan SN')" class="text-[10px] bg-emerald-50 text-emerald-700 border border-emerald-200 px-1.5 py-0.5 rounded font-bold">
                                                ONT Pengganti
                                            </span>
                                        </div>
                                    </div>
                                    <div v-if="editCustomer.ont?.odp">
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">ODP & Port</span>
                                        <span class="font-bold text-gray-900">{{ editCustomer.ont?.odp?.name || '-' }} (Port {{ editCustomer.ont?.port_number || '-' }})</span>
                                    </div>
                                    <div v-if="editCustomer.ont?.rx_power">
                                        <span class="text-gray-500 block text-[10px] uppercase font-semibold">Redaman Optik (RX Power)</span>
                                        <span class="font-bold font-mono text-xs" :class="Number(editCustomer.ont.rx_power) >= -27 ? 'text-emerald-700' : 'text-rose-600'">
                                            {{ editCustomer.ont.rx_power }} dBm
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Status Layanan Pelanggan -->
                            <div v-if="isEditResellerVoucher" class="p-4 bg-gradient-to-r from-amber-50 via-orange-50 to-amber-50 border border-amber-200 rounded-xl space-y-2">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center font-bold text-base shadow-sm shrink-0">
                                        🎟️
                                    </div>
                                    <div>
                                        <h4 class="text-xs font-bold text-amber-950 uppercase tracking-wider">Kemitraan Khusus Reseller Voucher</h4>
                                        <p class="text-[11px] text-amber-800">Status Layanan: <strong class="text-emerald-700">Gratis (Rp 0 / Non-Invoice)</strong></p>
                                    </div>
                                </div>
                                <p class="text-[11px] text-amber-900 leading-relaxed pl-10.5">
                                    Mitra Reseller Voucher hanya menjual voucher hotspot tanpa invoice atau tagihan bulanan.
                                </p>
                            </div>

                            <div v-else class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-2">
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center justify-between">
                                    <span class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        Status Layanan Pelanggan <span class="text-red-500">*</span>
                                    </span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', editForm.service_status === 'berbayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <div class="flex items-center gap-2">
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', editForm.service_status === 'berbayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="editForm.service_status === 'berbayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold text-gray-900 block">Berbayar</span>
                                                <span class="text-[10px] text-gray-500">Tarif bulanan</span>
                                            </div>
                                        </div>
                                        <input type="radio" value="berbayar" v-model="editForm.service_status" class="sr-only">
                                    </label>
                                    
                                    <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', editForm.service_status === 'gratis' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <div class="flex items-center gap-2">
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', editForm.service_status === 'gratis' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="editForm.service_status === 'gratis'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold text-gray-900 block">Gratis (Rp 0)</span>
                                                <span class="text-[10px] text-gray-500">Non-invoice</span>
                                            </div>
                                        </div>
                                        <input type="radio" value="gratis" v-model="editForm.service_status" class="sr-only">
                                    </label>

                                    <label :class="['flex items-center justify-between p-3 rounded-xl border cursor-pointer transition-all', editForm.service_status === 'free_home' ? 'border-amber-600 bg-amber-50/60 ring-1 ring-amber-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <div class="flex items-center gap-2">
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', editForm.service_status === 'free_home' ? 'border-amber-600 bg-amber-600' : 'border-gray-300']">
                                                <div v-if="editForm.service_status === 'free_home'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                            <div>
                                                <span class="text-xs font-bold text-gray-900 block">Free Home</span>
                                                <span class="text-[10px] text-amber-700 font-semibold">Voucher ONT</span>
                                            </div>
                                        </div>
                                        <input type="radio" value="free_home" v-model="editForm.service_status" class="sr-only">
                                    </label>
                                </div>
                            </div>

                            <!-- Siklus Penagihan Invoice (Ditiadakan jika Free Home atau Reseller Voucher) -->
                            <div v-if="!isEditResellerVoucher && editForm.service_status !== 'free_home'" class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-3">
                                <div class="flex items-center justify-between">
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                        Siklus Penagihan Invoice <span class="text-red-500">*</span>
                                    </label>
                                    <span class="text-[11px] text-purple-700 bg-purple-100/70 px-2 py-0.5 rounded-md font-semibold">
                                        Default: {{ formatBillingName(defaultBillingType) }}
                                    </span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label :class="['relative flex flex-col p-3 rounded-xl border cursor-pointer transition-all', editForm.billing_type === 'prabayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <input type="radio" value="prabayar" v-model="editForm.billing_type" class="sr-only">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-xs font-bold" :class="editForm.billing_type === 'prabayar' ? 'text-purple-900' : 'text-gray-900'">Prabayar</span>
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center', editForm.billing_type === 'prabayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="editForm.billing_type === 'prabayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                        </div>
                                        <span class="text-[10px] text-gray-500">Bayar dulu baru pakai (Full 1 bulan di muka)</span>
                                    </label>
                                    
                                    <label :class="['relative flex flex-col p-3 rounded-xl border cursor-pointer transition-all', editForm.billing_type === 'pascabayar' ? 'border-purple-600 bg-purple-50/50 ring-1 ring-purple-600' : 'border-gray-200 bg-white hover:border-gray-300']">
                                        <input type="radio" value="pascabayar" v-model="editForm.billing_type" class="sr-only">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-xs font-bold" :class="editForm.billing_type === 'pascabayar' ? 'text-purple-900' : 'text-gray-900'">Pasca Bayar</span>
                                            <div :class="['w-4 h-4 rounded-full border flex items-center justify-center', editForm.billing_type === 'pascabayar' ? 'border-purple-600 bg-purple-600' : 'border-gray-300']">
                                                <div v-if="editForm.billing_type === 'pascabayar'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                            </div>
                                        </div>
                                        <span class="text-[10px] text-gray-500">Pakai dulu baru bayar (Postpaid)</span>
                                    </label>
                                </div>

                                <!-- Pilihan Siklus Tanggal Tagihan (Billing Cycle) -->
                                <div class="space-y-1.5 pt-1">
                                    <div class="flex items-center justify-between">
                                        <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                            Siklus Tanggal Tagihan
                                        </label>
                                        <span class="text-[10px] text-purple-700 bg-purple-100/70 px-2 py-0.5 rounded-md font-semibold">
                                            Default: {{ defaultBillingCycle === 'anniversary' ? 'Sesuai Tgl Aktivasi' : 'Kalender Serentak' }}
                                        </span>
                                    </div>
                                    <select v-model="editForm.billing_cycle" class="w-full bg-white border border-gray-200 rounded-xl px-3 py-2 text-xs text-slate-700 focus:ring-2 focus:ring-purple-500 shadow-sm">
                                        <option value="default">Ikuti Default Sistem ({{ defaultBillingCycle === 'anniversary' ? 'Sesuai Tgl Aktivasi' : 'Kalender Serentak' }})</option>
                                        <option value="anniversary">Sesuai Tanggal Aktivasi (Anniversary)</option>
                                        <option value="calendar">Siklus Kalender (Tanggal Serentak)</option>
                                        <option value="custom_date">Pilih Tanggal Khusus Sendiri</option>
                                    </select>
                                    <div v-if="editForm.billing_cycle === 'custom_date'" class="flex items-center gap-2 mt-2 p-2.5 bg-purple-50/50 border border-purple-200 rounded-xl">
                                        <span class="text-xs text-purple-900 font-medium">Tanggal Tagihan Rutin:</span>
                                        <input type="number" v-model.number="editForm.billing_day" min="1" max="28" required class="w-20 px-2.5 py-1 text-xs border border-purple-300 rounded-lg focus:ring-purple-500 font-bold text-purple-800 bg-white" placeholder="1-28" />
                                        <span class="text-xs text-purple-700">tiap bulan</span>
                                    </div>
                                </div>

                                <!-- Rumusan Prorata Pelanggan (tampil jika non-Anniversary, termasuk Prabayar Kalender) -->
                                <div v-if="effectiveEditCycle !== 'anniversary'" class="space-y-1.5 pt-1">
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Rumusan Prorata Pelanggan</label>
                                    <select v-model="editForm.prorata_formula" class="w-full bg-white border border-gray-200 rounded-xl px-3 py-2 text-xs text-slate-700 focus:ring-2 focus:ring-purple-500 shadow-sm">
                                        <option value="default">Ikuti Default Perusahaan ({{ formatProrataFormulaName(page.props.billingSettings?.prorata_formula || 'exact_days') }})</option>
                                        <option value="exact_days">Sangat Akurat (Bulan Berjalan)</option>
                                        <option value="fixed_30">Konstan 30 Hari</option>
                                        <option value="mid_month">Paruh Bulan (Cut-Off Tengah)</option>
                                    </select>
                                    <p class="text-[10.5px] text-purple-700 leading-snug">
                                        <span v-if="editForm.billing_type === 'prabayar'">Prorata tetap tersedia sebagai pilihan acuan perhitungan pelanggan Prabayar pada siklus {{ effectiveEditCycle === 'calendar' ? 'Kalender Serentak' : 'Tanggal Khusus' }}.</span>
                                        <span v-else>Digunakan saat perhitungan prorata kalender atau sisa pemakaian cuti pelanggan.</span>
                                    </p>
                                </div>

                                <!-- Mode Jatuh Tempo & Jadwal Isolir Per Pelanggan -->
                                <div class="pt-2 border-t border-gray-200 space-y-2">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <label class="block text-[11px] font-bold text-rose-700 uppercase tracking-wider">⏱️ Jadwal Jatuh Tempo &amp; Isolir (WIB)</label>
                                        <span class="text-[10px] font-semibold px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200">
                                            Default: {{ defaultIsolationSummary }}
                                        </span>
                                    </div>
                                    <div :class="['grid grid-cols-1 gap-2', (isEditPrabayarKalender && defaultIsolationIsDueDays) ? 'sm:grid-cols-1' : (isEditPrabayarKalender ? 'sm:grid-cols-2' : 'sm:grid-cols-3')]">
                                        <label v-if="!(isEditPrabayarKalender && defaultIsolationIsDueDays)" :class="['flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs', editForm.isolate_mode === 'default' ? 'border-indigo-600 bg-indigo-50/70 ring-1 ring-indigo-600 font-bold text-indigo-950' : 'border-gray-200 bg-white text-slate-700']">
                                            <input type="radio" value="default" v-model="editForm.isolate_mode" class="sr-only">
                                            <span>Ikuti Default</span>
                                        </label>
                                        <label v-if="!isEditPrabayarKalender" :class="['flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs', editForm.isolate_mode === 'due_days' ? 'border-rose-600 bg-rose-50/70 ring-1 ring-rose-600 font-bold text-rose-950' : 'border-gray-200 bg-white text-slate-700']">
                                            <input type="radio" value="due_days" v-model="editForm.isolate_mode" class="sr-only">
                                            <span>H+Hari</span>
                                        </label>
                                        <label :class="['flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs', editForm.isolate_mode === 'fixed_date' ? 'border-rose-600 bg-rose-50/70 ring-1 ring-rose-600 font-bold text-rose-950' : 'border-gray-200 bg-white text-slate-700']">
                                            <input type="radio" value="fixed_date" v-model="editForm.isolate_mode" class="sr-only">
                                            <span>Tanggal Tetap</span>
                                        </label>
                                    </div>
                                    <div v-if="editForm.isolate_mode === 'due_days' && !isEditPrabayarKalender" class="p-2.5 bg-rose-50/60 border border-rose-200 rounded-xl grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <div>
                                            <label class="block text-[10px] font-bold text-rose-900 mb-1">Toleransi Hari (H+X)</label>
                                            <input type="number" v-model.number="editForm.isolate_days" min="0" max="31" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-bold text-rose-900" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-rose-900 mb-1">Jam Isolir (WIB)</label>
                                            <input type="time" v-model="editForm.isolate_time" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-rose-900" />
                                        </div>
                                    </div>
                                    <div v-else-if="editForm.isolate_mode === 'fixed_date'" class="p-2.5 bg-rose-50/60 border border-rose-200 rounded-xl grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                        <div>
                                            <label class="block text-[10px] font-bold text-rose-900 mb-1">Tanggal Isolir (1–31)</label>
                                            <input type="number" v-model.number="editForm.isolate_day" min="1" max="31" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-bold text-rose-900" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-rose-900 mb-1">Jam Isolir (WIB)</label>
                                            <input type="time" v-model="editForm.isolate_time" required class="w-full bg-white border border-rose-200 rounded-lg px-2.5 py-1.5 text-xs font-mono font-bold text-rose-900" />
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Banner Khusus Free Home Tanpa Tagihan -->
                            <div v-if="editForm.service_status === 'free_home'" class="p-4 bg-gradient-to-r from-amber-50 via-orange-50 to-yellow-50 border border-amber-200 rounded-xl space-y-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-xl">🏠</span>
                                    <div>
                                        <h4 class="text-xs font-bold text-amber-950 uppercase tracking-wider">Aktivasi Mode Free Home (Voucher Rumahan ONT)</h4>
                                        <p class="text-[11px] text-amber-800">Pelanggan tidak dikenakan tagihan aktivasi dan tidak membentuk invoice.</p>
                                    </div>
                                </div>
                                <p class="text-[11px] text-amber-900 leading-relaxed">
                                    Pelanggan menggunakan ONT di rumah khusus untuk koneksi voucher hotspot. Sistem tidak akan membuat invoice tagihan atau piutang bulanan.
                                </p>
                            </div>

                            <!-- Akun Login Portal Pelanggan (/my) pada Edit Konfigurasi Aktivasi -->
                            <div class="p-4 rounded-xl border transition-all space-y-3" :class="editForm.create_portal_account ? 'bg-indigo-50/70 border-indigo-200/90' : 'bg-slate-50 border-slate-200'">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-start gap-2.5 min-w-0">
                                        <span class="text-lg shrink-0 mt-0.5">🔐</span>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <span class="text-xs font-bold text-slate-900">Akun Login Portal Pelanggan (/my)</span>
                                                <span
                                                    v-if="editCustomer?.user?.email"
                                                    class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300"
                                                >
                                                    ✓ Sudah Terdaftar
                                                </span>
                                                <span
                                                    v-else
                                                    :class="['px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide border', editForm.create_portal_account ? 'bg-indigo-100 text-indigo-800 border-indigo-300' : 'bg-amber-100 text-amber-800 border-amber-300']"
                                                >
                                                    {{ editForm.create_portal_account ? 'Buat Saat Simpan' : 'Belum Punya Akun' }}
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                                <span v-if="editCustomer?.user?.email">
                                                    Akun tertaut ke <strong class="font-mono text-indigo-700">{{ editCustomer.user.email }}</strong>. Aktifkan switch jika ingin mengganti email, reset password, atau kirim ulang detail login ke WA.
                                                </span>
                                                <span v-else>
                                                    Pelanggan ini belum memiliki akun login Portal Pelanggan. Aktifkan switch di kanan untuk membuat user &amp; password sekarang.
                                                </span>
                                            </p>
                                        </div>
                                    </div>
                                    <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                        <input type="checkbox" v-model="editForm.create_portal_account" class="sr-only peer">
                                        <div class="w-11 h-6 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-indigo-600"></div>
                                    </label>
                                </div>

                                <div v-if="editForm.create_portal_account" class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-indigo-200/70">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                            Username / Email Login Portal <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="editForm.portal_email"
                                            type="email"
                                            placeholder="contoh: cus002646@pelanggan.viruzs.net"
                                            class="w-full bg-white border border-indigo-200 rounded-lg px-3 py-2 text-xs font-mono font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                            required
                                        />
                                        <p v-if="editForm.errors.portal_email" class="text-[11px] text-rose-600 font-semibold mt-1">
                                            {{ editForm.errors.portal_email }}
                                        </p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 uppercase tracking-wider mb-1">
                                            Password Login Portal <span v-if="!editCustomer?.user?.email" class="text-rose-500">*</span>
                                        </label>
                                        <div class="flex items-center gap-1.5">
                                            <div class="relative flex-1 min-w-0">
                                                <input
                                                    v-model="editForm.portal_password"
                                                    :type="showEditPortalPass ? 'text' : 'password'"
                                                    :placeholder="editCustomer?.user?.email ? 'Kosongkan jika tetap' : 'Min. 6 karakter'"
                                                    :required="!editCustomer?.user?.email"
                                                    minlength="6"
                                                    class="w-full bg-white border border-indigo-200 rounded-lg pl-3 pr-8 py-2 text-xs font-mono font-semibold text-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500"
                                                />
                                                <button
                                                    type="button"
                                                    @click="showEditPortalPass = !showEditPortalPass"
                                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-700 text-xs cursor-pointer"
                                                    :title="showEditPortalPass ? 'Sembunyikan' : 'Tampilkan'"
                                                >
                                                    {{ showEditPortalPass ? '🙈' : '👁️' }}
                                                </button>
                                            </div>
                                            <button
                                                type="button"
                                                @click="regenerateEditPortalPassword"
                                                class="px-2.5 py-2 rounded-lg bg-white hover:bg-indigo-100 border border-indigo-200 text-indigo-700 text-[11px] font-bold shrink-0 transition-colors cursor-pointer"
                                                title="Generate password acak aman"
                                            >
                                                🎲 Acak
                                            </button>
                                        </div>
                                        <p v-if="editForm.errors.portal_password" class="text-[11px] text-rose-600 font-semibold mt-1">
                                            {{ editForm.errors.portal_password }}
                                        </p>
                                    </div>

                                    <div class="sm:col-span-2">
                                        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                            <input
                                                type="checkbox"
                                                v-model="editForm.portal_send_wa"
                                                class="rounded border-indigo-300 text-emerald-600 focus:ring-emerald-500"
                                            />
                                            <span class="text-[11.5px] font-semibold text-slate-700">
                                                💬 Kirim detail akun login Portal Pelanggan ke WhatsApp (<span class="font-mono text-indigo-700">{{ editCustomer?.phone || 'Nomor belum diisi' }}</span>) otomatis setelah disimpan
                                            </span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Kontrol ON/OFF Akun Affiliate di Portal Pelanggan -->
                            <div v-if="!isEditResellerVoucher && canConfigureCustomerAffiliate" :class="['p-3.5 rounded-xl border transition-all flex items-center justify-between gap-3', editForm.portal_affiliate_enabled ? 'bg-emerald-50/70 border-emerald-200' : 'bg-slate-50 border-slate-200']">
                                <div class="flex items-start gap-2.5 min-w-0">
                                    <span class="text-lg shrink-0 mt-0.5">{{ editForm.portal_affiliate_enabled ? '🤝' : '🚫' }}</span>
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="text-xs font-bold text-slate-900">Akun Affiliate Portal Pelanggan (/my)</span>
                                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide border', editForm.portal_affiliate_enabled ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-slate-200 text-slate-600 border-slate-300']">
                                                {{ editForm.portal_affiliate_enabled ? 'ON • Aktif' : 'OFF • Nonaktif' }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 mt-0.5 leading-snug">
                                            <span v-if="editForm.portal_affiliate_enabled">Pelanggan dapat memakai program Affiliate, kode referral, booking pelanggan baru &amp; downline di Portal Pelanggan.</span>
                                            <span v-else>Fitur &amp; menu Affiliate di Portal Pelanggan disembunyikan dan diblokir (saldo &amp; riwayat lama tetap aman jika diaktifkan kembali).</span>
                                        </p>
                                    </div>
                                </div>
                                <label class="relative inline-flex items-center cursor-pointer shrink-0">
                                    <input type="checkbox" v-model="editForm.portal_affiliate_enabled" class="sr-only peer">
                                    <div class="w-11 h-6 bg-slate-300 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-emerald-600"></div>
                                </label>
                            </div>

                            <!-- Detail Paket & Tanggal Aktivasi -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Aktivasi <span class="text-red-500">*</span></label>
                                    <input v-model="editForm.activation_date" type="date" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" required />
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Paket Berlangganan</label>
                                    <select v-model="editForm.package_id" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all">
                                        <option value="">-- Tetap Pakai Paket Saat Ini --</option>
                                        <option v-for="pkg in packages" :key="pkg.id" :value="pkg.id">
                                            {{ pkg.name }} ({{ formatRupiah(pkg.price) }})
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <!-- Modul Fee Booking, Survey & Instalasi pada Edit Konfigurasi Aktivasi -->
                            <ActivationFeePanel
                                v-if="!isEditResellerVoucher"
                                :preview="editIncentivesPreview"
                                :form="editForm"
                                :customer="editCustomer"
                                :master-fee-config="masterFeeConfig"
                                :master-fees="masterFees"
                                :master-fee-pasang="masterFeePasang"
                                :is-edit-mode="true"
                            />

                            <!-- Banner Bypass PPPoE & Hotspot Radius untuk Free Home -->
                            <div v-if="editForm.service_status === 'free_home'" class="p-4 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                                <div class="flex items-center gap-2 text-slate-800">
                                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span class="text-xs font-bold text-slate-900 uppercase tracking-wider">PPPoE & Hotspot Radius Dilewati</span>
                                </div>
                                <p class="text-xs text-slate-600 leading-relaxed">
                                    Karena pelanggan <strong>Free Home</strong> menggunakan voucher hotspot untuk akses internet melalui Wi-Fi ONT rumahan, <strong>akun PPPoE / secret Radius mikrotik tidak dibuat dan tidak disinkronisasi</strong>. ONT siap memancarkan sinyal Wi-Fi login voucher secara stabil.
                                </p>
                            </div>

                            <!-- PPPoE / Member Username & Password (Hanya jika bukan Free Home) -->
                            <template v-else>
                                <!-- Info Target Perangkat ONT yang Dikonfigurasi -->
                                <div :class="editCustomer.ont ? 'from-purple-50 via-indigo-50 to-white border-purple-200' : 'from-amber-50 via-orange-50/70 to-white border-amber-300'" class="p-3.5 bg-gradient-to-r border rounded-xl flex items-center justify-between gap-3 text-xs shadow-2xs">
                                    <div class="flex items-center gap-2.5">
                                        <span :class="editCustomer.ont ? 'bg-purple-100 text-purple-700' : 'bg-amber-100 text-amber-700'" class="p-1.5 rounded-lg text-sm">📟</span>
                                        <div>
                                            <div :class="editCustomer.ont ? 'text-purple-700' : 'text-amber-800'" class="text-[10px] font-bold uppercase tracking-wider flex items-center gap-1.5">
                                                <span>Target Perangkat ONT</span>
                                                <span v-if="editCustomer.ont?.ont_id" class="bg-purple-200/80 text-purple-900 px-1.5 py-0.2 rounded font-mono text-[9px] font-bold">
                                                    {{ editCustomer.ont.ont_id }}
                                                </span>
                                            </div>
                                            <div v-if="editCustomer.ont" class="font-black text-purple-950 flex items-center gap-1.5 flex-wrap mt-0.5">
                                                <span>{{ editCustomer.ont.brand || 'Modem ONT' }} {{ editCustomer.ont.model || '' }}</span>
                                                <span class="font-mono text-purple-700 font-semibold text-[11px]">({{ editCustomer.ont.serial_number || 'Tanpa SN' }})</span>
                                            </div>
                                            <div v-else class="font-bold text-amber-950 mt-0.5">
                                                Belum Ada ONT Terkait — akan otomatis ditautkan/disinkronkan ke Data ONT saat disimpan
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <span class="text-[10px] font-bold text-emerald-800 bg-emerald-100/80 border border-emerald-300 px-2.5 py-1 rounded-full inline-flex items-center gap-1 shadow-2xs">
                                            <span>✓</span> Auto-Sync ke Data ONT
                                        </span>
                                    </div>
                                </div>

                                <!-- WiFi Pelanggan (SSID & Sandi HP) -->
                                <div class="p-3.5 rounded-xl bg-emerald-50/70 border border-emerald-200">
                                    <label class="block text-xs font-bold text-emerald-950 uppercase mb-2">📶 WiFi Pelanggan (SSID & Sandi HP)</label>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-xs font-medium text-emerald-900 mb-1">Nama WiFi (SSID)</label>
                                            <input v-model="editForm.wifi_ssid" type="text" class="w-full bg-white border border-emerald-300 rounded-lg px-3 py-2 text-sm shadow-sm focus:ring-2 focus:ring-emerald-500" placeholder="Misal: WiFi-Rumah" />
                                        </div>
                                        <div>
                                            <label class="block text-xs font-medium text-emerald-900 mb-1">Sandi WiFi</label>
                                            <input v-model="editForm.wifi_password" type="text" class="w-full bg-white border border-emerald-300 rounded-lg px-3 py-2 text-sm font-mono shadow-sm focus:ring-2 focus:ring-emerald-500" placeholder="Sandi WiFi..." />
                                        </div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-sm font-medium text-gray-700">
                                                {{ editForm.access_mode === 'HOTSPOT/MEMBER' ? 'Username Hotspot / Member' : 'PPPoE / Member Username' }}
                                            </label>
                                            <button type="button" @click="generateEditPppoe" :disabled="isGeneratingEditPppoe" class="text-[11px] text-purple-600 hover:text-purple-800 font-semibold flex items-center gap-1 cursor-pointer disabled:opacity-50">
                                                <svg :class="{'animate-spin': isGeneratingEditPppoe}" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                {{ isGeneratingEditPppoe ? 'Generating...' : 'Generate' }}
                                            </button>
                                        </div>
                                        <div class="relative">
                                            <input v-model="editForm.pppoe_user" type="text" class="w-full bg-white border rounded-lg px-4 py-2.5 focus:ring-2 shadow-sm transition-all text-sm font-mono pr-8"
                                                :class="editPppoeStatus === 'duplicate' ? 'border-rose-400 focus:ring-rose-500 focus:border-rose-500 bg-rose-50/30' : editPppoeStatus === 'available' ? 'border-emerald-400 focus:ring-emerald-500 focus:border-emerald-500' : 'border-gray-200 focus:ring-purple-500 focus:border-purple-500'"
                                                :placeholder="editForm.access_mode === 'HOTSPOT/MEMBER' ? 'username_member' : 'user@isp'" />
                                            <span v-if="editPppoeStatus === 'checking'" class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs">
                                                <svg class="w-4 h-4 animate-spin inline" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg>
                                            </span>
                                            <span v-else-if="editPppoeStatus === 'available'" class="absolute right-3 top-1/2 -translate-y-1/2 text-emerald-500 text-sm font-bold" title="Tersedia & Bebas Bentrok">✓</span>
                                            <span v-else-if="editPppoeStatus === 'duplicate'" class="absolute right-3 top-1/2 -translate-y-1/2 text-rose-500 text-sm font-bold" title="Username Duplikat">⚠️</span>
                                        </div>
                                        <p v-if="editForm.errors.pppoe_user" class="text-[11px] text-rose-600 font-medium mt-1">
                                            {{ editForm.errors.pppoe_user }}
                                        </p>
                                        <p v-else-if="editPppoeStatus === 'duplicate'" class="text-[11px] text-rose-600 font-medium mt-1">
                                            {{ editPppoeConflictMessage }}
                                        </p>
                                        <p v-else-if="editPppoeStatus === 'available'" class="text-[11px] text-emerald-600 font-medium mt-1">
                                            ✓ Akun PPPoE / Member tersedia & bebas bentrok.
                                        </p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">
                                            {{ editForm.access_mode === 'HOTSPOT/MEMBER' ? 'Password Hotspot / Member' : 'PPPoE / Member Password' }}
                                        </label>
                                        <input v-model="editForm.pppoe_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all text-sm font-mono" placeholder="***" />
                                    </div>
                                </div>
                            </template>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Mode Akses (Catatan)</label>
                                    <select v-model="editForm.access_mode" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all text-sm">
                                        <option value="PPPOE">PPPoE</option>
                                        <option value="HOTSPOT/MEMBER">Hotspot / Member</option>
                                        <option value="STATIC">Static IP</option>
                                        <option value="DHCP">DHCP / Dynamic</option>
                                        <option value="Bridge">Bridge</option>
                                    </select>
                                </div>
                                
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">VLAN Mode</label>
                                    <select v-model="editForm.vlan_mode" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all">
                                        <option value="">-- Pilih --</option>
                                        <option value="Route">Route</option>
                                        <option value="Bridge">Bridge</option>
                                        <option value="VLAN">VLAN (Tagged)</option>
                                        <option value="Untagged">Untagged</option>
                                    </select>
                                </div>
                                
                                <div v-if="editForm.vlan_mode === 'VLAN'" class="col-span-full">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">No VLAN ID</label>
                                    <input v-model="editForm.vlan_id" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="Misal: 100" />
                                </div>
                            </div>
                            
                            <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                                <h4 class="text-xs font-bold text-gray-500 uppercase tracking-wider mb-2">Akses Login ONT</h4>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">IP Login ONT</label>
                                    <input v-model="editForm.ip_login" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="192.168.1.1" />
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Username ONT</label>
                                        <input v-model="editForm.login_user" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="admin" />
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Password ONT</label>
                                        <input v-model="editForm.login_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="admin" />
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Hotspot Gratis (Ditiadakan jika Free Home) -->
                            <div v-if="editForm.service_status !== 'free_home'" class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" v-model="editForm.free_hotspot" class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 w-4 h-4">
                                    <span class="text-sm font-semibold text-gray-700">Berikan Gratis 1 User Hotspot</span>
                                </label>

                                <div v-if="editForm.free_hotspot" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">User Hotspot</label>
                                        <input v-model="editForm.hotspot_user" @input="checkEditHotspotUser" type="text" class="w-full bg-white border rounded-lg px-4 py-2.5 shadow-sm transition-all" :class="(editHotspotStatus === 'duplicate' || editForm.errors.hotspot_user) ? 'border-rose-400 bg-rose-50/40 focus:ring-2 focus:ring-rose-500' : (editHotspotStatus === 'available' ? 'border-emerald-400 focus:ring-2 focus:ring-emerald-500' : 'border-gray-200 focus:ring-2 focus:ring-purple-500 focus:border-purple-500')" placeholder="Ketik manual username hotspot unik" />
                                        <p v-if="editForm.errors.hotspot_user" class="mt-1 text-xs font-semibold text-rose-600">⚠️ {{ editForm.errors.hotspot_user }}</p>
                                        <p v-else-if="editHotspotStatus === 'checking'" class="mt-1 text-[11px] text-gray-500">Memeriksa ketersediaan...</p>
                                        <p v-else-if="editHotspotStatus === 'duplicate'" class="mt-1 text-xs font-semibold text-rose-600">⚠️ {{ editHotspotMessage }}</p>
                                        <p v-else-if="editHotspotStatus === 'available'" class="mt-1 text-[11px] font-semibold text-emerald-600">✓ {{ editHotspotMessage }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-sm font-medium text-gray-700 mb-1">Password Hotspot</label>
                                        <input v-model="editForm.hotspot_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="***" />
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block text-sm font-medium text-gray-700">VLAN ID Hotspot</label>
                                            <button v-if="resolveDefaultHotspotVlan(editCustomer)" type="button" @click="editForm.hotspot_vlan_id = resolveDefaultHotspotVlan(editCustomer)" class="text-[10px] text-purple-700 hover:text-purple-900 bg-purple-100 hover:bg-purple-200 px-1.5 py-0.5 rounded font-bold transition-all flex items-center gap-0.5 cursor-pointer" title="Sinkronkan dengan VLAN Hotspot OLT PON">
                                                <span>⚡ OLT: {{ resolveDefaultHotspotVlan(editCustomer) }}</span>
                                            </button>
                                        </div>
                                        <input v-model="editForm.hotspot_vlan_id" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" :placeholder="resolveDefaultHotspotVlan(editCustomer) ? `Auto: ${resolveDefaultHotspotVlan(editCustomer)}` : 'Misal: 200'" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="p-5 bg-gray-50 border-t border-gray-200 flex justify-end gap-3 rounded-b-2xl shrink-0">
                            <button type="button" @click="showEditModal = false" class="px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-900 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors shadow-sm">Batal</button>
                            <button type="submit" :disabled="editForm.processing" class="px-6 py-2.5 bg-gradient-to-r from-purple-500 to-purple-600 hover:from-purple-600 hover:to-purple-700 text-white rounded-lg text-sm font-bold shadow-md hover:shadow-lg transition-all flex items-center gap-2">
                                <svg v-if="editForm.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ================= MODAL INVOICE PSB ================= -->
        <Teleport to="body">
            <div v-if="showPsbModal && selectedPsbCustomer" class="fixed inset-0 z-[100] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="closePsbInvoiceModal"></div>
                <div class="relative bg-white border border-gray-200 rounded-2xl shadow-2xl max-w-2xl w-full max-h-[92vh] overflow-hidden flex flex-col animate-fade-in-up">
                    
                    <!-- Header Modal -->
                    <div class="px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-gradient-to-r from-emerald-600 to-teal-700 text-white">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-white/15 backdrop-blur-md flex items-center justify-center shadow-inner">
                                <svg class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-white leading-tight">
                                    Invoice Pasang Baru (PSB) & Bukti Aktivasi
                                </h3>
                                <p class="text-xs text-emerald-100 mt-0.5">
                                    No: <span class="font-mono font-semibold">{{ getPsbInvoiceNumber(selectedPsbCustomer) }}</span>
                                </p>
                            </div>
                        </div>
                        <button @click="closePsbInvoiceModal" class="text-white/80 hover:text-white p-1 rounded-lg hover:bg-white/10 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body Modal (Scrollable) -->
                    <div class="p-6 overflow-y-auto space-y-5 flex-1">
                        
                        <!-- Banner Berhasil Aktivasi -->
                        <div class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl flex items-start gap-3">
                            <span class="text-2xl mt-0.5">🎉</span>
                            <div>
                                <h4 class="text-xs font-bold text-emerald-900 uppercase tracking-wider">Aktivasi Pelanggan Selesai</h4>
                                <p class="text-xs text-emerald-700 mt-0.5 leading-relaxed">
                                    Layanan pelanggan telah aktif. Anda dapat langsung mengirimkan bukti pembayaran & invoice PSB ini ke nomor WhatsApp pelanggan atau mencetaknya.
                                </p>
                            </div>
                        </div>

                        <!-- Ringkasan Invoice PSB Sheet Preview -->
                        <div class="bg-gray-50/70 border border-gray-200 rounded-xl p-4 space-y-4">
                            
                            <!-- Kop Invoice Sederhana -->
                            <div class="flex items-start justify-between border-b border-gray-200 pb-3">
                                <div>
                                    <h4 class="text-sm font-extrabold text-gray-900 tracking-tight">
                                        {{ $page.props.company_name || 'VIZBILL INTERNET' }}
                                    </h4>
                                    <p class="text-[11px] text-gray-500">
                                        {{ $page.props.company_address || 'Penyedia Layanan Internet Cepat & Stabil' }}
                                    </p>
                                </div>
                                <div class="text-right flex items-center justify-end">
                                    <!-- Stempel Resmi Berlogo Perusahaan -->
                                    <div 
                                        class="relative w-24 h-24 rounded-full border-[2.5px] p-1 flex flex-col items-center justify-between text-center select-none rotate-[-6deg] transition-all shadow-xs"
                                        :class="Number(selectedPsbCustomer.installation_fee || 0) <= 0 || selectedPsbCustomer.psb_payment_status === 'free'
                                            ? 'border-teal-700 text-teal-800 bg-teal-50/60'
                                            : (selectedPsbCustomer.psb_payment_status === 'unpaid'
                                                ? 'border-rose-700 text-rose-800 bg-rose-50/60'
                                                : 'border-emerald-700 text-emerald-800 bg-emerald-50/60')"
                                    >
                                        <!-- Dashed inner ring watermark -->
                                        <div class="absolute inset-1 rounded-full border border-dashed border-current opacity-60 pointer-events-none"></div>

                                        <!-- Top Company Text -->
                                        <div class="text-[7px] font-black uppercase tracking-wider leading-none z-10 pt-0.5 truncate max-w-[90%]">
                                            ★ {{ $page.props.company_name || 'VIRUZS' }} ★
                                        </div>

                                        <!-- Center Logo & Status Ribbon -->
                                        <div class="flex flex-col items-center justify-center my-auto w-full z-10 px-1">
                                            <img 
                                                v-if="$page.props.company_logo" 
                                                :src="$page.props.company_logo" 
                                                alt="Logo" 
                                                class="max-h-5 max-w-[48px] object-contain drop-shadow-2xs mb-0.5"
                                            />
                                            <div 
                                                class="w-full border-y-[1.5px] border-current py-0.5 my-0.5 font-black uppercase text-[8.5px] tracking-wider leading-none bg-white/85"
                                            >
                                                {{ Number(selectedPsbCustomer.installation_fee || 0) <= 0 || selectedPsbCustomer.psb_payment_status === 'free'
                                                    ? 'BEBAS BIAYA'
                                                    : (selectedPsbCustomer.psb_payment_status === 'unpaid' ? 'BELUM LUNAS' : 'LUNAS') }}
                                            </div>
                                            <div class="text-[6.5px] font-bold tracking-tight opacity-90">
                                                {{ formatDateIndo(selectedPsbCustomer.activation_date || new Date()) }}
                                            </div>
                                        </div>

                                        <!-- Bottom Dept Text -->
                                        <div class="text-[6.5px] font-black uppercase tracking-wider leading-none z-10 pb-0.5">
                                            ★ FINANCE & BILLING ★
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Alert Banner jika PSB Belum Lunas -->
                            <div v-if="selectedPsbCustomer.psb_payment_status === 'unpaid' && Number(selectedPsbCustomer.installation_fee || 0) > 0" class="p-3 bg-rose-50 border border-rose-200 rounded-xl flex items-center justify-between gap-3 text-xs">
                                <div class="flex items-center gap-2">
                                    <span class="w-6 h-6 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center font-bold text-xs shrink-0">!</span>
                                    <div>
                                        <span class="font-bold text-rose-900 block">Biaya PSB Belum Lunas (Piutang)</span>
                                        <span class="text-rose-700 text-[11px]">Uang belum diterima dan belum masuk ke Buku Kas Umum.</span>
                                    </div>
                                </div>
                                <button 
                                    type="button" 
                                    @click="openConfirmPsbModal(selectedPsbCustomer)"
                                    class="shrink-0 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg font-bold text-xs shadow-sm flex items-center gap-1.5 transition-all cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Pelunasan PSB</span>
                                </button>
                            </div>

                            <!-- Data Pelanggan & Paket Grid -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                <div class="bg-white p-3 rounded-lg border border-gray-200 shadow-2xs space-y-1.5">
                                    <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Data Pelanggan</span>
                                    <div>
                                        <span class="font-bold text-gray-900 text-sm block">{{ selectedPsbCustomer.name }}</span>
                                        <span class="text-gray-500 font-mono text-[11px]">{{ selectedPsbCustomer.customer_code }}</span>
                                    </div>
                                    <div class="text-gray-600 text-[11px]">
                                        <span>📞 {{ selectedPsbCustomer.phone || '-' }}</span>
                                    </div>
                                    <div class="text-gray-600 text-[11px] truncate" :title="selectedPsbCustomer.address">
                                        <span>📍 {{ selectedPsbCustomer.address || '-' }}</span>
                                    </div>
                                </div>

                                <div class="bg-white p-3 rounded-lg border border-gray-200 shadow-2xs space-y-1.5">
                                    <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Detail Layanan</span>
                                    <div>
                                        <span class="font-bold text-gray-900 text-sm block">
                                            {{ selectedPsbCustomer.package?.name || 'Internet Service' }}
                                        </span>
                                        <span v-if="selectedPsbCustomer.package?.speed" class="text-emerald-700 font-bold text-[11px]">
                                            {{ selectedPsbCustomer.package?.speed }} Mbps
                                        </span>
                                    </div>
                                    <div class="text-gray-600 text-[11px]">
                                        <span>📅 Aktivasi: <strong>{{ formatDateIndo(selectedPsbCustomer.activation_date || new Date()) }}</strong></span>
                                    </div>
                                    <div class="text-gray-600 text-[11px]">
                                        <span>🌐 Wilayah: {{ selectedPsbCustomer.area || '-' }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Rincian Biaya PSB -->
                            <div class="bg-white rounded-lg border border-gray-200 overflow-hidden shadow-2xs">
                                <div class="px-4 py-2.5 bg-gray-50 border-b border-gray-200 flex justify-between items-center text-xs font-bold text-gray-700">
                                    <span>Rincian Biaya</span>
                                    <span>Nominal</span>
                                </div>
                                <div class="p-4 space-y-2">
                                    <div class="flex justify-between items-center text-xs">
                                        <div>
                                            <span class="font-bold text-gray-900">Biaya Pasang Baru (PSB) & Registrasi</span>
                                            <p class="text-[11px] text-gray-500">Instalasi kabel, konfigurasi ONT modem, & aktivasi</p>
                                        </div>
                                        <span class="font-bold font-mono text-gray-900 text-sm">
                                            {{ formatRupiah(selectedPsbCustomer.installation_fee || 0) }}
                                        </span>
                                    </div>
                                    <div class="border-t border-gray-100 pt-2 flex justify-between items-center">
                                        <span class="text-xs font-extrabold text-gray-900 uppercase tracking-wide">Total Invoice PSB:</span>
                                        <span class="text-base font-extrabold font-mono text-emerald-700">
                                            {{ formatRupiah(selectedPsbCustomer.installation_fee || 0) }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <!-- Preview Pesan WhatsApp -->
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-bold text-gray-700 flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.861.173.086.275.072.376-.044.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.043.072.043.419-.101.824z"/></svg>
                                    Format Pesan WhatsApp untuk Pelanggan:
                                </label>
                                <button 
                                    type="button" 
                                    @click="copyPsbText" 
                                    class="text-[11px] font-semibold text-emerald-700 hover:text-emerald-800 flex items-center gap-1 hover:underline cursor-pointer"
                                >
                                    <svg v-if="!copySuccess" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    <span v-if="copySuccess" class="text-emerald-600 font-bold">✓ Tersalin!</span>
                                    <span v-else>Salin Teks</span>
                                </button>
                            </div>
                            <div class="bg-gray-50 border border-gray-200 rounded-xl p-3 text-xs text-gray-700 whitespace-pre-line font-mono max-h-36 overflow-y-auto leading-relaxed">
                                {{ generatePsbWhatsAppText(selectedPsbCustomer) }}
                            </div>
                        </div>

                    </div>

                    <!-- Footer Action Buttons -->
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-200 flex flex-wrap items-center justify-between gap-2.5">
                        <button 
                            type="button" 
                            @click="closePsbInvoiceModal" 
                            class="px-4 py-2.5 bg-white hover:bg-gray-100 text-gray-700 border border-gray-300 rounded-xl text-xs font-semibold transition-colors cursor-pointer shadow-2xs"
                        >
                            Tutup
                        </button>
                        
                        <div class="flex items-center gap-2">
                            <!-- Cetak / Print Invoice PSB -->
                            <a 
                                :href="`/customers/${selectedPsbCustomer.id}/print-psb`" 
                                target="_blank"
                                class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-xs font-bold transition-all shadow-sm hover:shadow cursor-pointer"
                            >
                                <svg class="w-4 h-4 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                <span>Cetak Invoice PSB</span>
                            </a>

                            <!-- Kirim ke WhatsApp -->
                            <button 
                                type="button" 
                                @click="sendPsbWhatsApp" 
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white rounded-xl text-xs font-bold transition-all shadow-md shadow-emerald-600/20 hover:shadow-lg hover:shadow-emerald-600/30 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.582 2.128 2.182-.573c.978.58 1.911.928 3.145.929 3.178 0 5.767-2.587 5.768-5.766.001-3.187-2.575-5.77-5.764-5.771zm3.392 8.244c-.144.405-.837.774-1.17.824-.299.045-.677.063-1.092-.069-.252-.08-.575-.187-.988-.365-1.739-.751-2.874-2.502-2.961-2.617-.087-.116-.708-.94-.708-1.793s.448-1.273.607-1.446c.159-.173.346-.217.462-.217l.332.006c.106.005.249-.04.39.298.144.347.491 1.2.534 1.287.043.087.072.188.014.304-.058.116-.087.188-.173.289l-.26.304c-.087.086-.177.18-.076.354.101.174.449.741.964 1.201.662.591 1.221.774 1.394.861.173.086.275.072.376-.044.101-.116.433-.506.549-.68.116-.173.231-.145.39-.087s1.011.477 1.184.564.289.13.332.202c.043.072.043.419-.101.824z"/></svg>
                                <span>Kirim ke WhatsApp Pelanggan</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Hapus -->
        <Teleport to="body">
            <div v-if="showDeleteModal" class="fixed inset-0 z-[100] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showDeleteModal = false"></div>
                <div class="relative bg-white border border-gray-200 rounded-2xl shadow-2xl p-6 max-w-sm w-full max-h-[90vh] overflow-y-auto animate-fade-in-up">
                    <div class="flex items-center gap-4 mb-4">
                        <div class="w-12 h-12 rounded-xl bg-red-100 flex items-center justify-center">
                            <svg class="w-6 h-6 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </div>
                        <div>
                            <h3 class="text-lg font-semibold text-gray-900">Hapus Pelanggan?</h3>
                            <p class="text-sm text-red-500 font-medium">{{ deleteCustomer?.name }}</p>
                        </div>
                    </div>
                    <p class="text-sm text-gray-500 mb-6 leading-relaxed">
                        Semua data terkait pelanggan ini (jadwal teknisi, data perangkat, status) akan <strong class="text-red-600">dihapus permanen</strong>. Tindakan ini tidak dapat dibatalkan.
                    </p>
                    <div class="flex justify-end gap-3 pt-4 border-t border-gray-100">
                        <button @click="showDeleteModal = false" class="px-4 py-2 text-sm font-medium text-gray-600 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 hover:text-gray-900 transition-colors shadow-sm">Batal</button>
                        <button @click="executeDelete" :disabled="isDeleting" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-lg text-sm font-medium transition-colors shadow-sm focus:ring-2 focus:ring-red-500 focus:ring-offset-2">
                            {{ isDeleting ? 'Menghapus...' : 'Ya, Hapus' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Konfirmasi Pelunasan PSB -->
        <Teleport to="body">
            <div v-if="showConfirmPsbModal" class="fixed inset-0 z-[110] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/60 backdrop-blur-sm" @click="showConfirmPsbModal = false"></div>
                <div class="relative bg-white border border-gray-200 rounded-2xl shadow-2xl p-6 max-w-md w-full animate-fade-in-up">
                    <div class="flex items-center justify-between pb-3 border-b border-gray-100 mb-4">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-sm">
                                ✓
                            </div>
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">Konfirmasi Pelunasan Biaya PSB</h3>
                                <p class="text-xs text-gray-500 font-mono">{{ confirmPsbCustomer?.name }} ({{ confirmPsbCustomer?.customer_code }})</p>
                            </div>
                        </div>
                        <button type="button" @click="showConfirmPsbModal = false" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitConfirmPsb" class="space-y-4">
                        <div class="bg-emerald-50 border border-emerald-200 p-3.5 rounded-xl flex justify-between items-center text-xs">
                            <div>
                                <span class="font-bold text-emerald-950 block">Tagihan Biaya Pasang Baru (PSB)</span>
                                <span class="text-emerald-700 text-[11px]">Otomatis dibukukan ke Buku Kas Umum [PSB]</span>
                            </div>
                            <span class="text-base font-extrabold font-mono text-emerald-800">
                                {{ formatRupiah(confirmPsbCustomer?.installation_fee || 0) }}
                            </span>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1.5">Metode Penerimaan Uang <span class="text-red-500">*</span></label>
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <label :class="['flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all', psbPaymentForm.payment_method === 'cash' ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-600 font-bold text-emerald-900' : 'border-gray-200 bg-white text-gray-700']">
                                    <input type="radio" value="cash" v-model="psbPaymentForm.payment_method" class="sr-only">
                                    <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', psbPaymentForm.payment_method === 'cash' ? 'border-emerald-600 bg-emerald-600' : 'border-gray-300']">
                                        <div v-if="psbPaymentForm.payment_method === 'cash'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                    </div>
                                    <span>💵 Tunai (Cash)</span>
                                </label>
                                <label :class="['flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer transition-all', psbPaymentForm.payment_method === 'transfer' ? 'border-emerald-600 bg-emerald-50 ring-1 ring-emerald-600 font-bold text-emerald-900' : 'border-gray-200 bg-white text-gray-700']">
                                    <input type="radio" value="transfer" v-model="psbPaymentForm.payment_method" class="sr-only">
                                    <div :class="['w-4 h-4 rounded-full border flex items-center justify-center shrink-0', psbPaymentForm.payment_method === 'transfer' ? 'border-emerald-600 bg-emerald-600' : 'border-gray-300']">
                                        <div v-if="psbPaymentForm.payment_method === 'transfer'" class="w-1.5 h-1.5 bg-white rounded-full"></div>
                                    </div>
                                    <span>🏦 Transfer Bank</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Tanggal Pelunasan <span class="text-red-500">*</span></label>
                            <input v-model="psbPaymentForm.paid_at" type="date" class="w-full bg-white border border-gray-200 rounded-lg px-3 py-2 text-xs text-gray-800 focus:ring-2 focus:ring-emerald-500 shadow-2xs font-medium" required>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Catatan Tambahan (Opsional)</label>
                            <input v-model="psbPaymentForm.notes" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-3 py-2 text-xs text-gray-800 focus:ring-2 focus:ring-emerald-500 shadow-2xs" placeholder="Contoh: Diterima oleh teknisi Dani / Bukti transfer BRI">
                        </div>

                        <div class="pt-2 flex justify-end gap-2.5">
                            <button type="button" @click="showConfirmPsbModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-semibold">Batal</button>
                            <button type="submit" :disabled="psbPaymentForm.processing" class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-1.5 cursor-pointer">
                                <span v-if="psbPaymentForm.processing">Menyimpan...</span>
                                <span v-else>✓ Simpan & Bukukan ke Kas</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

    </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Link, router, useForm , usePage} from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import AppLayout from '@/Layouts/AppLayout.vue';
import ActivationFeePanel from '@/Components/Customers/ActivationFeePanel.vue';
import PipelineGuideCard from '@/Components/Customers/PipelineGuideCard.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StatCard from '@/Components/StatCard.vue';
import { billingIsolationDate } from '@/Utils/billingIsolation';
import { buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';
import { usePermission } from '@/Composables/usePermission';

const { can } = usePermission();

const props = defineProps({
    canViewNominal: { type: Boolean, default: null },
    customers: Object,
    packages: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
    stats: Object,
    filters: Object,
    taxSettings: Object,
    billingSettings: Object,
    masterFeePasang: { type: Number, default: 35000 },
    paymentBanks: { type: Array, default: () => [] },
    canConfigureCustomerAffiliate: { type: Boolean, default: true },
    masterFees: {
        type: Object,
        default: () => ({ booking: 35000, survey: 15000, pasang: 35000 })
    },
    masterFeeConfig: {
        type: Object,
        default: () => ({
            booking: { default: 35000, is_active: true, mode: 'Auto', default_apply: true, feature_enabled: true, options: [] },
            survey: { default: 15000, is_active: true, mode: 'Auto', default_apply: true, feature_enabled: true, options: [] },
            pasang: { default: 35000, is_active: true, mode: 'Auto', default_apply: true, feature_enabled: true, options: [] },
        })
    },
    availableOdps: { type: Array, default: () => [] },
    availableOnts: { type: Array, default: () => [] },
    networkConfig: {
        type: Object,
        default: () => ({ has_network_module: true, ftth_required: true, psb_survey_required: true, network_data_enabled: true })
    },
});

const canViewNominal = computed(() => {
    if (typeof props.canViewNominal === 'boolean') {
        return props.canViewNominal && can('customers_field_nominal');
    }
    return can('customers_field_nominal');
});

// State Dropdown Menu Titik 3
const activeDropdownRow = ref(null);
const dropdownPos = ref({ top: 0, left: 0 });

function toggleDropdown(event, row) {
    if (activeDropdownRow.value && activeDropdownRow.value.id === row.id) {
        activeDropdownRow.value = null;
        return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const dropdownHeight = 260;
    const dropdownWidth = 256;

    let top = rect.bottom + 6;
    if (top + dropdownHeight > window.innerHeight) {
        if (rect.top > dropdownHeight) {
            top = Math.max(10, rect.top - dropdownHeight - 6);
        } else {
            top = Math.max(10, window.innerHeight - dropdownHeight - 10);
        }
    }

    let left = rect.left;
    if (left + dropdownWidth > window.innerWidth - 10) {
        left = Math.max(10, window.innerWidth - dropdownWidth - 10);
    }
    if (left < 10) {
        left = 10;
    }

    dropdownPos.value = { top, left };
    activeDropdownRow.value = row;
}

function closeDropdown() {
    activeDropdownRow.value = null;
}

function handleWindowChange() {
    if (activeDropdownRow.value) {
        activeDropdownRow.value = null;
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


const currentTab = ref(props.filters?.tab || 'menunggu');
const filterArea = ref(props.filters?.area || props.filters?.area_id || '');
const filterSource = ref(props.filters?.source || '');
const filterDateFrom = ref(props.filters?.date_from || '');
const filterDateTo = ref(props.filters?.date_to || '');

watch(() => props.filters?.tab, (newTab) => {
    if (newTab) currentTab.value = newTab;
});

function isCompleteDateOrEmpty(val) {
    if (!val) return true;
    return /^(19|20)\d{2}-\d{2}-\d{2}$/.test(String(val));
}

function onDateFilterChange() {
    if (!isCompleteDateOrEmpty(filterDateFrom.value) || !isCompleteDateOrEmpty(filterDateTo.value)) {
        return;
    }
    applyFilters();
}

function switchTab(tab) {
    currentTab.value = tab;
    const currentSearch = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('search') || props.filters?.search || undefined) : props.filters?.search;
    router.get('/customers/activation', {
        tab: tab,
        area: filterArea.value || undefined,
        source: filterSource.value || undefined,
        search: currentSearch || undefined,
        date_from: filterDateFrom.value || undefined,
        date_to: filterDateTo.value || undefined,
    }, { preserveState: false, preserveScroll: true });
}

function applyFilters() {
    const currentSearch = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('search') || props.filters?.search || undefined) : props.filters?.search;
    router.get('/customers/activation', {
        tab: currentTab.value,
        search: currentSearch || undefined,
        area: filterArea.value || undefined,
        source: filterSource.value || undefined,
        date_from: filterDateFrom.value || undefined,
        date_to: filterDateTo.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

function resetFilters() {
    filterArea.value = '';
    filterSource.value = '';
    filterDateFrom.value = '';
    filterDateTo.value = '';
    const currentSearch = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('search') || props.filters?.search || undefined) : props.filters?.search;
    router.get('/customers/activation', {
        tab: currentTab.value,
        search: currentSearch || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
}

const buildSearchRoute = () => {
    return '/customers/activation';
};

const page = usePage();
const selectedIds = ref([]);

const canDelete = computed(() => {
    try {
        if (!page || !page.props || !page.props.auth || !page.props.auth.user) return false;
        const user = page.props.auth.user;
        if (user.role && typeof user.role === 'string') {
            const roleStr = user.role.toLowerCase().trim();
            if (roleStr === 'admin' || roleStr === 'super admin' || roleStr.includes('admin')) return true;
        }
        let roles = [];
        if (Array.isArray(user.roles)) roles = user.roles;
        else if (user.roles) roles = Object.values(user.roles);
        for (let r of roles) {
            if (typeof r === 'string') {
                const rStr = r.toLowerCase().trim();
                if (rStr === 'admin' || rStr === 'super admin' || rStr.includes('admin')) return true;
            }
        }
        let perms = [];
        if (Array.isArray(user.permissions)) perms = user.permissions;
        else if (user.permissions) perms = Object.values(user.permissions);
        return perms.includes('menu_customers_survey') || perms.includes('customers_survey_delete') || perms.includes('customers_delete');
    } catch (e) {
        return false;
    }
});

const canToggleTax = computed(() => {
    try {
        const user = page.props.auth?.user;
        if (!user) return false;
        const r = String(user.role || '').toLowerCase().trim();
        if (['admin', 'super admin', 'superadmin', 'finance'].includes(r) || user.id === 1) return true;
        let roles = [];
        if (Array.isArray(user.roles)) roles = user.roles.map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
        else if (user.roles) roles = Object.values(user.roles).map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
        if (roles.some(rl => ['admin', 'super admin', 'superadmin', 'finance'].includes(rl))) return true;
        let perms = [];
        if (Array.isArray(user.permissions)) perms = user.permissions;
        else if (user.permissions) perms = Object.values(user.permissions);
        return perms.includes('customers_tax_toggle');
    } catch (e) {
        return false;
    }
});

function bulkDelete() {
    if (confirm(`Hapus ${selectedIds.value.length} data terpilih secara permanen?`)) {
        router.post('/customers/bulk-destroy', { ids: selectedIds.value }, {
            preserveScroll: true,
            onSuccess: () => selectedIds.value = []
        });
    }
}

const columns = computed(() => {
    if (currentTab.value === 'riwayat') {
        return [
            { key: 'actions', label: 'Aksi', class: 'w-14 text-center whitespace-nowrap' },
            { key: 'name', label: 'Pelanggan', class: 'min-w-[190px]' },
            { key: 'package', label: 'Paket & Tagihan', class: 'whitespace-nowrap' },
            { key: 'activation_date', label: 'Tgl Aktivasi', class: 'whitespace-nowrap' },
            { key: 'ont', label: 'Perangkat ONT', class: 'min-w-[160px] whitespace-nowrap' },
            { key: 'account', label: 'Akun / Mode', class: 'whitespace-nowrap' },
            { key: 'status', label: 'Status', class: 'text-center whitespace-nowrap' },
            { key: 'topology', label: 'Topologi', class: 'min-w-[140px]' },
        ];
    }
    return [
        { key: 'actions', label: 'Aksi', class: 'w-32 text-center whitespace-nowrap' },
        { key: 'name', label: 'Pelanggan', class: 'min-w-[190px]' },
        { key: 'package', label: 'Kategori / Paket', class: 'whitespace-nowrap' },
        { key: 'status', label: 'Status', class: 'text-center whitespace-nowrap' },
        { key: 'ont', label: 'ONT S/N', class: 'whitespace-nowrap' },
        { key: 'topology', label: 'Topologi', class: 'min-w-[140px]' },
        { key: 'signal', label: 'Redaman', class: 'text-center whitespace-nowrap' },
    ];
});

function getAvatarColor(name) {
    if (!name) return 'bg-indigo-500';
    const colors = ['bg-indigo-500', 'bg-blue-500', 'bg-emerald-500', 'bg-purple-500', 'bg-pink-500', 'bg-orange-500'];
    let hash = 0;
    for (let i = 0; i < name.length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
    return colors[Math.abs(hash) % colors.length];
}

function formatDateIndo(dateStr) {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric'
        });
    } catch (e) {
        return dateStr;
    }
}

// Resolusi otomatis VLAN dari topologi ODP -> ODC -> OLT
function resolveDefaultHotspotVlan(customer) {
    if (!customer) return '';
    if (customer.ont?.hotspot_vlan_id) return String(customer.ont.hotspot_vlan_id);
    if (customer.ont?.resolved_hotspot_vlan_id) return String(customer.ont.resolved_hotspot_vlan_id);

    const ont = customer.ont;
    const odp = ont?.odp || (customer.surveys && customer.surveys[0]?.odp);
    const odc = odp?.odc;
    const olt = odc?.olt;
    const ponPort = odc?.pon_port;

    if (olt && olt.pon_vlans) {
        let vlans = olt.pon_vlans;
        if (typeof vlans === 'string') {
            try { vlans = JSON.parse(vlans); } catch (e) { vlans = []; }
        }
        if (Array.isArray(vlans)) {
            if (ponPort) {
                const portData = vlans.find(p => String(p.port) === String(ponPort));
                if (portData && Array.isArray(portData.vlans)) {
                    const hsVlan = portData.vlans.find(v => {
                        const mode = (v.access_mode || '').toUpperCase();
                        const name = (v.name || '').toLowerCase();
                        return mode === 'HOTSPOT' || name.includes('hotspot');
                    });
                    if (hsVlan && hsVlan.vlan_id) {
                        return String(hsVlan.vlan_id);
                    }
                }
            }
            for (const p of vlans) {
                if (Array.isArray(p.vlans)) {
                    const hs = p.vlans.find(v => {
                        const mode = (v.access_mode || '').toUpperCase();
                        const name = (v.name || '').toLowerCase();
                        return (mode === 'HOTSPOT' || name.includes('hotspot')) && v.vlan_id;
                    });
                    if (hs && hs.vlan_id) return String(hs.vlan_id);
                }
            }
        }
    }

    return '';
}

function resolveDefaultPppoeVlan(customer) {
    if (!customer) return '';
    if (customer.ont?.vlan_id) return String(customer.ont.vlan_id);
    if (customer.ont?.resolved_vlan_id) return String(customer.ont.resolved_vlan_id);

    const ont = customer.ont;
    const odp = ont?.odp || (customer.surveys && customer.surveys[0]?.odp);
    const odc = odp?.odc;
    const olt = odc?.olt;
    const ponPort = odc?.pon_port;

    if (olt && olt.pon_vlans) {
        let vlans = olt.pon_vlans;
        if (typeof vlans === 'string') {
            try { vlans = JSON.parse(vlans); } catch (e) { vlans = []; }
        }
        if (Array.isArray(vlans)) {
            if (ponPort) {
                const portData = vlans.find(p => String(p.port) === String(ponPort));
                if (portData && Array.isArray(portData.vlans)) {
                    const pppoeVlan = portData.vlans.find(v => {
                        const mode = (v.access_mode || '').toUpperCase();
                        const name = (v.name || '').toLowerCase();
                        return mode === 'PPPOE' || name.includes('pppoe');
                    });
                    if (pppoeVlan && pppoeVlan.vlan_id) {
                        return String(pppoeVlan.vlan_id);
                    }
                }
            }
            for (const p of vlans) {
                if (Array.isArray(p.vlans)) {
                    const pv = p.vlans.find(v => {
                        const mode = (v.access_mode || '').toUpperCase();
                        const name = (v.name || '').toLowerCase();
                        return (mode === 'PPPOE' || name.includes('pppoe')) && v.vlan_id;
                    });
                    if (pv && pv.vlan_id) return String(pv.vlan_id);
                }
            }
        }
    }

    return olt?.default_vlan ? String(olt.default_vlan) : '';
}

// Edit Activation Modal State
const showEditModal = ref(false);
const editCustomer = ref(null);
const isGeneratingEditPppoe = ref(false);
const editPppoeStatus = ref('idle'); // 'idle' | 'checking' | 'available' | 'duplicate'
const editPppoeConflictMessage = ref('');
let editPppoeTimeout = null;
const isEditResellerVoucher = computed(() => {
    const cust = editCustomer.value;
    if (!cust) return false;
    return isCustomerResellerVoucher(cust);
});
const editForm = useForm({
    activation_date: '',
    service_status: 'berbayar',
    portal_affiliate_enabled: true,
    billing_type: (page.props.billingSettings?.billing_type === 'pascabayar') ? 'pascabayar' : 'prabayar',
    billing_cycle: 'default',
    billing_day: null,
    prorata_formula: 'default',
    isolate_mode: 'default',
    isolate_days: 3,
    isolate_day: 12,
    isolate_time: '00:00',
    package_id: '',
    wifi_ssid: '',
    wifi_password: '',
    pppoe_user: '',
    pppoe_password: '',
    vlan_mode: '',
    vlan_id: '',
    access_mode: 'PPPOE',
    ip_login: '192.168.1.1',
    login_user: 'admin',
    login_password: 'admin',
    free_hotspot: false,
    hotspot_user: '',
    hotspot_password: '',
    hotspot_vlan_id: '',
    sync_fees: true,
    fee_booking_mode: 'off',
    apply_fee_booking: false,
    fee_booking_amount: '',
    fee_booking_payout: 'default',
    fee_survey_mode: 'off',
    apply_fee_survey: false,
    fee_survey_amount: '',
    fee_survey_payout: 'default',
    fee_pasang_mode: 'off',
    apply_fee_pasang: false,
    fee_pasang_amount: '',
    fee_pasang_payout: 'default',
    create_portal_account: false,
    portal_email: '',
    portal_password: '',
    portal_send_wa: false,
});

const showEditPortalPass = ref(false);
function regenerateEditPortalPassword() {
    editForm.portal_password = generatePortalPassword();
    showEditPortalPass.value = true;
}

function openEditActivationModal(customer) {
    editCustomer.value = customer;
    editForm.activation_date = customer.activation_date || new Date().toISOString().split('T')[0];
    const isReseller = Boolean(customer.is_reseller && (!customer.package || !customer.package_id || Number(customer.base_amount || 0) === 0));
    if (isReseller) {
        editForm.service_status = 'gratis';
        editForm.portal_affiliate_enabled = false;
        editForm.billing_type = 'prabayar';
    } else {
        editForm.service_status = customer.service_status || 'berbayar';
        editForm.portal_affiliate_enabled = customer.portal_affiliate_enabled === undefined || customer.portal_affiliate_enabled === null
            ? true
            : Boolean(customer.portal_affiliate_enabled);
        editForm.billing_type = customer.billing_type || defaultBillingType.value;
    }
    editForm.billing_cycle = customer.billing_cycle || 'default';
    editForm.billing_day = customer.billing_day || null;
    editForm.prorata_formula = ['exact_days', 'fixed_30', 'mid_month'].includes(customer.prorata_formula) ? customer.prorata_formula : 'default';
    editForm.isolate_mode = ['due_days', 'fixed_date'].includes(customer.isolate_mode) ? customer.isolate_mode : 'default';
    const effCycle = editForm.billing_cycle === 'default' ? defaultBillingCycle.value : editForm.billing_cycle;
    if (editForm.billing_type === 'prabayar' && effCycle === 'calendar') {
        if (editForm.isolate_mode === 'due_days') {
            editForm.isolate_mode = defaultIsolationIsDueDays.value ? 'fixed_date' : 'default';
        } else if (editForm.isolate_mode === 'default' && defaultIsolationIsDueDays.value) {
            editForm.isolate_mode = 'fixed_date';
        }
    }
    editForm.isolate_days = customer.isolate_days !== null && customer.isolate_days !== undefined ? Number(customer.isolate_days) : Number(page.props.billingSettings?.isolate_days ?? 3);
    editForm.isolate_day = customer.isolate_day !== null && customer.isolate_day !== undefined ? Number(customer.isolate_day) : Number(page.props.billingSettings?.isolate_day || 12);
    editForm.isolate_time = customer.isolate_time || page.props.billingSettings?.isolate_time || '00:00';
    editForm.package_id = customer.package_id || '';

    // Normalisasi Mode Akses
    let mode = (customer.ont?.access_mode || customer.package?.access_mode || 'PPPOE').trim();
    const upperMode = mode.toUpperCase();
    if (upperMode.includes('HOTSPOT') || upperMode.includes('MEMBER')) {
        mode = 'HOTSPOT/MEMBER';
    } else if (upperMode === 'PPPOE') {
        mode = 'PPPOE';
    } else if (upperMode.includes('STATIC')) {
        mode = 'STATIC';
    } else if (upperMode === 'DHCP') {
        mode = 'DHCP';
    } else if (upperMode === 'BRIDGE') {
        mode = 'Bridge';
    }
    editForm.access_mode = mode;

    editForm.wifi_ssid = customer.ont?.wifi_ssid || customer.wifi_ssid || '';
    editForm.wifi_password = customer.ont?.wifi_password || customer.wifi_password || '';

    // Ambil kredensial akun: jika pppoe_user kosong tapi hotspot_user ada (seperti pada pelanggan Hotspot/Member), ambil dari hotspot_user
    editForm.pppoe_user = customer.ont?.pppoe_user || customer.ont?.hotspot_user || '';
    editForm.pppoe_password = customer.ont?.pppoe_password || customer.ont?.hotspot_password || '';

    const defaultPppoeVlan = resolveDefaultPppoeVlan(customer);
    const defaultHsVlan = resolveDefaultHotspotVlan(customer);

    editForm.vlan_mode = customer.ont?.vlan_mode || (customer.ont?.vlan_id || defaultPppoeVlan ? 'VLAN' : '');
    editForm.vlan_id = customer.ont?.vlan_id || defaultPppoeVlan || '';
    editForm.ip_login = customer.ont?.ip_login || '192.168.1.1';
    editForm.login_user = customer.ont?.login_user || 'admin';
    editForm.login_password = customer.ont?.login_password || 'admin';
    editForm.free_hotspot = !!customer.ont?.free_hotspot;
    editForm.hotspot_user = customer.ont?.hotspot_user || '';
    editForm.hotspot_password = customer.ont?.hotspot_password || '';
    editForm.hotspot_vlan_id = customer.ont?.hotspot_vlan_id || defaultHsVlan || '';

    const rec = customer.recorded_fees || {};
    const bookingCfg = props.masterFeeConfig?.booking || {};
    const surveyCfg = props.masterFeeConfig?.survey || {};
    const pasangCfg = props.masterFeeConfig?.pasang || {};
    const resolvedBookingDef = customer.affiliate_info
        ? (Number(customer.affiliate_info.booking_commission_rate) > 0 ? Number(customer.affiliate_info.booking_commission_rate) : Number(bookingCfg.default ?? props.masterFees?.booking ?? 35000))
        : (Number(customer.sales?.booking_fee) > 0 ? Number(customer.sales.booking_fee) : Number(bookingCfg.default ?? props.masterFees?.booking ?? 35000));
    const resolvedSurveyDef = Number(surveyCfg.default ?? props.masterFees?.survey ?? 15000);
    const resolvedPasangDef = Number(pasangCfg.default ?? props.masterFees?.pasang ?? props.masterFeePasang ?? 35000);
    const editInstallTechs = Array.isArray(customer.technician_schedules)
        ? customer.technician_schedules.filter(s => s.type === 'installation' && s.technician).map(s => s.technician)
        : [];
    const editAllDefaultPasang = editInstallTechs.every(t => {
        const expected = Number(t.installation_fee) > 0 ? Number(t.installation_fee) : resolvedPasangDef;
        const saved = rec.pasang?.by_user?.[String(t.id)]?.amount;
        return saved !== undefined && Number(saved) === Number(expected);
    });

    editForm.sync_fees = true;
    if (!isReseller && rec.booking?.has_record) {
        const isMasterMatch = bookingCfg.default_apply !== false && Number(rec.booking.amount) === Number(resolvedBookingDef);
        editForm.fee_booking_mode = isMasterMatch ? 'master' : 'custom';
        editForm.apply_fee_booking = true;
        editForm.fee_booking_amount = isMasterMatch ? '' : Number(rec.booking.amount);
        editForm.fee_booking_payout = rec.booking.payout_mode || 'default';
    } else {
        editForm.fee_booking_mode = 'off';
        editForm.apply_fee_booking = false;
        editForm.fee_booking_amount = 0;
        editForm.fee_booking_payout = 'default';
    }

    if (!isReseller && rec.survey?.has_record) {
        const isMasterMatch = surveyCfg.default_apply !== false && Number(rec.survey.amount) === Number(resolvedSurveyDef);
        editForm.fee_survey_mode = isMasterMatch ? 'master' : 'custom';
        editForm.apply_fee_survey = true;
        editForm.fee_survey_amount = isMasterMatch ? '' : Number(rec.survey.amount);
        editForm.fee_survey_payout = rec.survey.payout_mode || 'default';
    } else {
        editForm.fee_survey_mode = 'off';
        editForm.apply_fee_survey = false;
        editForm.fee_survey_amount = 0;
        editForm.fee_survey_payout = 'default';
    }

    if (!isReseller && rec.pasang?.has_record) {
        const isMasterMatch = pasangCfg.default_apply !== false && editAllDefaultPasang;
        editForm.fee_pasang_mode = isMasterMatch ? 'master' : 'custom';
        editForm.apply_fee_pasang = true;
        editForm.fee_pasang_amount = isMasterMatch ? '' : (rec.pasang.amount !== null && rec.pasang.amount !== undefined ? Number(rec.pasang.amount) : resolvedPasangDef);
        editForm.fee_pasang_payout = rec.pasang.payout_mode || 'default';
    } else {
        editForm.fee_pasang_mode = 'off';
        editForm.apply_fee_pasang = false;
        editForm.fee_pasang_amount = 0;
        editForm.fee_pasang_payout = 'default';
    }

    editPppoeStatus.value = 'idle';
    editPppoeConflictMessage.value = '';

    // Inisialisasi Akun Login Portal Pelanggan (/my) di modal Edit Konfigurasi Aktivasi
    const hasEditPortalUser = Boolean(customer.user && customer.user.email);
    editForm.create_portal_account = false;
    editForm.portal_email = suggestPortalEmail(customer);
    editForm.portal_password = hasEditPortalUser ? '' : generatePortalPassword();
    editForm.portal_send_wa = Boolean(customer.phone && String(customer.phone).replace(/\D/g, '').length >= 9);
    editForm.clearErrors('portal_email', 'portal_password');
    showEditPortalPass.value = !hasEditPortalUser;

    showEditModal.value = true;
}

watch(() => editForm.pppoe_user, () => {
    if (showEditModal.value) {
        checkEditPppoeAvailability();
    }
});

function checkEditPppoeAvailability() {
    clearTimeout(editPppoeTimeout);
    const val = String(editForm.pppoe_user || '').trim();
    if (!val) {
        editPppoeStatus.value = 'idle';
        editPppoeConflictMessage.value = '';
        return;
    }
    editPppoeStatus.value = 'checking';
    editPppoeTimeout = setTimeout(async () => {
        try {
            const res = await axios.get('/onts/check-pppoe-user', {
                params: {
                    user: val,
                    ignore_ont_id: editCustomer.value?.ont?.id || null,
                    ignore_customer_id: editCustomer.value?.id || null
                }
            });
            if (res.data && res.data.available) {
                editPppoeStatus.value = 'available';
                editPppoeConflictMessage.value = '';
            } else if (res.data) {
                editPppoeStatus.value = 'duplicate';
                editPppoeConflictMessage.value = res.data.message || 'Akun PPPoE sudah digunakan oleh pelanggan lain!';
            }
        } catch (e) {
            editPppoeStatus.value = 'idle';
        }
    }, 350);
}

const generateRandomHotspotCreds = () => {
    const chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    const rand = (len) => Array.from({ length: len }, () => chars[Math.floor(Math.random() * chars.length)]).join('');
    const user = 'HS-' + rand(6);
    let pass = rand(6);
    while (pass === user) pass = rand(6);
    return { user, pass };
};

const editHotspotStatus = ref('');
const editHotspotMessage = ref('');
let editHotspotTimer = null;
const checkEditHotspotUser = () => {
    clearTimeout(editHotspotTimer);
    editForm.clearErrors('hotspot_user');
    const val = (editForm.hotspot_user || '').trim();
    if (!val || editForm.access_mode === 'HOTSPOT/MEMBER') {
        editHotspotStatus.value = '';
        editHotspotMessage.value = '';
        return;
    }
    editHotspotStatus.value = 'checking';
    editHotspotTimer = setTimeout(async () => {
        try {
            const params = new URLSearchParams({
                user: val,
                ignore_ont_id: editCustomer.value?.ont?.id ? String(editCustomer.value.ont.id) : '',
                ignore_customer_id: editCustomer.value?.id ? String(editCustomer.value.id) : '',
                pppoe_user: (editForm.pppoe_user || '').trim(),
            });
            const res = await fetch(`/onts/check-hotspot-user?${params.toString()}`, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || typeof data?.available !== 'boolean') {
                editHotspotStatus.value = '';
                editHotspotMessage.value = '';
                return;
            }
            editHotspotStatus.value = data.available ? 'available' : 'duplicate';
            editHotspotMessage.value = data.message || '';
        } catch (e) {
            editHotspotStatus.value = '';
            editHotspotMessage.value = '';
        }
    }, 350);
};

watch(() => editForm.free_hotspot, (val) => {
    if (val && editCustomer.value) {
        if (!editForm.hotspot_vlan_id) {
            editForm.hotspot_vlan_id = resolveDefaultHotspotVlan(editCustomer.value) || '';
        }
        if (!editForm.hotspot_user) {
            const creds = generateRandomHotspotCreds();
            editForm.hotspot_user = creds.user;
            editForm.hotspot_password = creds.pass;
            checkEditHotspotUser();
        }
    }
});

const defaultBillingCycle = computed(() => {
    return page.props.billingSettings?.billing_cycle || 'anniversary';
});

async function submitEditActivation() {
    if (!editCustomer.value) return;

    if (editPppoeStatus.value === 'duplicate') {
        Swal.fire({
            icon: 'error',
            title: 'Akun PPPoE Duplikat Ditolak!',
            html: `<p class="text-sm text-gray-700">${editPppoeConflictMessage.value}</p><p class="mt-2 text-xs font-semibold text-rose-600">Sistem otomatis menolak duplikasi akun. Silakan ganti username atau klik tombol <strong>Generate</strong>.</p>`,
            confirmButtonColor: '#e11d48'
        });
        return;
    }

    if (editForm.access_mode !== 'HOTSPOT/MEMBER' && editForm.free_hotspot && editHotspotStatus.value === 'duplicate') {
        Swal.fire({
            icon: 'error',
            title: 'Username Hotspot Duplikat Ditolak!',
            text: editHotspotMessage.value || 'Username hotspot sudah digunakan oleh akun lain. Silakan ketik username yang berbeda.',
            confirmButtonColor: '#e11d48'
        });
        return;
    }

    if (editForm.access_mode === 'HOTSPOT/MEMBER') {
        editForm.hotspot_user = editForm.pppoe_user;
        editForm.hotspot_password = editForm.pppoe_password;
    }
    editForm.post(`/customers/${editCustomer.value.id}/update-activation`, {
        preserveScroll: true,
        onSuccess: () => {
            showEditModal.value = false;
        }
    });
}

async function generateEditPppoe() {
    if (editForm.access_mode === 'HOTSPOT/MEMBER') {
        const cleanName = (editCustomer.value?.name || 'MEMBER').replace(/[^a-zA-Z0-9]/g, '').slice(0, 8).toUpperCase();
        const randSuffix = Math.floor(100 + Math.random() * 900);
        editForm.pppoe_user = 'HS_' + cleanName + randSuffix;
        editForm.pppoe_password = String(Math.floor(100000 + Math.random() * 900000));
        checkEditPppoeAvailability();
        return;
    }

    isGeneratingEditPppoe.value = true;
    try {
        const res = await axios.get('/onts/generate-pppoe');
        if (res.data && res.data.success) {
            editForm.pppoe_user = res.data.pppoe_user || res.data.user;
            editForm.pppoe_password = res.data.pppoe_password || res.data.password;
            editPppoeStatus.value = 'available';
            editPppoeConflictMessage.value = '';
        }
    } catch (err) {
        console.error('Error generating PPPoE:', err);
        const ontId = editCustomer.value?.ont?.ont_id || ('V' + Math.floor(1000 + Math.random() * 9000));
        editForm.pppoe_user = `${ontId}@vnet.id`;
        editForm.pppoe_password = String(Math.floor(10000000 + Math.random() * 90000000));
        checkEditPppoeAvailability();
    } finally {
        isGeneratingEditPppoe.value = false;
    }
}

const defaultBillingType = computed(() => {
    const t = page.props.billingSettings?.billing_type;
    return (t === 'pascabayar') ? 'pascabayar' : 'prabayar';
});

const formatBillingName = (type) => {
    if (type === 'pascabayar') return 'Pasca Bayar';
    return 'Prabayar';
};

const formatRupiah = (val) => {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
};

const formatDateShort = (d) => {
    if (!d) return '-';
    try {
        const dateObj = typeof d === 'string' ? new Date(d) : d;
        return dateObj.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
    } catch (e) {
        return String(d);
    }
};

function signalClass(rx) {
    if (!rx) return 'text-gray-400';
    const num = parseFloat(rx);
    if (isNaN(num)) return 'text-gray-400';
    if (num >= -20) return 'text-emerald-500 font-bold';
    if (num >= -25) return 'text-green-500 font-bold';
    if (num >= -28) return 'text-amber-500 font-bold';
    return 'text-rose-500 font-bold';
}

const activeCustomer = ref(null);
const showActivationModal = ref(false);
const isGeneratingActivationPppoe = ref(false);
const activationPppoeStatus = ref('idle'); // 'idle' | 'checking' | 'available' | 'duplicate'
const activationPppoeConflictMessage = ref('');
let activationPppoeTimeout = null;
const activationForm = useForm({
    activation_date: '',
    billing_type: (page.props.billingSettings?.billing_type === 'pascabayar') ? 'pascabayar' : 'prabayar',
    billing_cycle: 'default',
    billing_day: null,
    prorata_formula: 'default',
    isolate_mode: 'default',
    isolate_days: Number(page.props.billingSettings?.isolate_days ?? 3),
    isolate_day: Number(page.props.billingSettings?.isolate_day || 12),
    isolate_time: page.props.billingSettings?.isolate_time || '00:00',
    is_prorata: true,
    service_status: 'berbayar',
    portal_affiliate_enabled: true,
    create_portal_account: true,
    portal_email: '',
    portal_password: '',
    portal_send_wa: true,
    enable_tax: true,
    wifi_ssid: '',
    wifi_password: '',
    pppoe_user: '',
    pppoe_password: '',
    vlan_mode: '',
    vlan_id: '',
    access_mode: 'PPPOE',
    ip_login: '192.168.1.1',
    login_user: 'admin',
    login_password: 'admin',
    notes: '',
    free_hotspot: false,
    hotspot_user: '',
    hotspot_password: '',
    hotspot_vlan_id: '',
    tax_ppn: 11,
    tax_bhp: 0,
    tax_uso: 0,
    psb_payment_status: 'paid',
    psb_payment_method: 'cash',
    psb_notes: '',
    ont_id: '',
    ont_serial_number: '',
    odp_id: '',
    port_number: '',
    rx_power: '',
    fee_booking_mode: 'master',
    apply_fee_booking: true,
    fee_booking_amount: '',
    fee_booking_payout: 'default',
    fee_survey_mode: 'master',
    apply_fee_survey: true,
    fee_survey_amount: '',
    fee_survey_payout: 'default',
    fee_pasang_mode: 'master',
    apply_fee_pasang: true,
    fee_pasang_amount: '',
    fee_pasang_payout: 'default',
});

const showActivationPortalPass = ref(true);

const generatePortalPassword = () => {
    const num = Math.floor(100000 + Math.random() * 900000);
    return `vz${num}`;
};

const regenerateActivationPortalPassword = () => {
    activationForm.portal_password = generatePortalPassword();
    showActivationPortalPass.value = true;
};

const suggestPortalEmail = (customer) => {
    const existing = String(customer?.user?.email || customer?.email || '').trim().toLowerCase();
    if (existing && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(existing)) {
        return existing;
    }
    const cleanCode = String(customer?.customer_code || `p${customer?.id || ''}`)
        .toLowerCase()
        .replace(/[^a-z0-9]/g, '') || `p${customer?.id || Date.now()}`;
    return `${cleanCode}@pelanggan.viruzs.net`;
};

const showActivationNetworkFields = computed(() => {
    return Boolean(
        props.networkConfig?.has_network_module ||
        props.networkConfig?.ftth_required ||
        activeCustomer.value?.ont
    );
});

const isRowReadyForActivation = (row) => {
    if (!row || row.status === 'active') return false;
    const surveyRequired = props.networkConfig?.psb_survey_required !== false;
    const ftthRequired = props.networkConfig?.ftth_required !== false;
    if (!surveyRequired) {
        return ['booking', 'survey', 'installing'].includes(row.status);
    }
    return row.status === 'installing' && Boolean(row.is_audited) && (Boolean(row.ont) || !ftthRequired);
};

const activationFilteredOdps = computed(() => {
    const cust = activeCustomer.value;
    const allOdps = props.availableOdps || [];
    if (!cust) return allOdps;
    const custAreaId = cust.area_id ? Number(cust.area_id) : null;
    const custAreaName = String(cust.area || '').trim().toLowerCase();
    if (!custAreaId && !custAreaName) return allOdps;

    const matched = allOdps.filter((odp) => {
        if (custAreaId && odp.area_id && Number(odp.area_id) === custAreaId) return true;
        const odpAreaName = String(odp.area?.name || '').trim().toLowerCase();
        if (custAreaName && odpAreaName && odpAreaName === custAreaName) return true;
        return false;
    });
    return matched.length > 0 ? matched : allOdps;
});

const selectedActivationOdp = computed(() => {
    if (!activationForm.odp_id) return null;
    return (props.availableOdps || []).find((o) => String(o.id) === String(activationForm.odp_id)) || null;
});

const activationFilteredOnts = computed(() => {
    const cust = activeCustomer.value;
    const list = [...(props.availableOnts || [])];
    if (cust?.ont && !list.some((o) => String(o.id) === String(cust.ont.id))) {
        list.unshift(cust.ont);
    }
    if (!cust?.area_id) return list;
    return list.filter((o) => !o.area_id || String(o.area_id) === String(cust.area_id) || String(o.id) === String(cust.ont?.id));
});

const isActivationPortUsed = (odp, portNumber) => {
    if (!odp) return false;
    const custId = activeCustomer.value?.id;
    const inventoryStatuses = ['in_stock', 'damaged', 'maintenance', 'returned'];
    if (Array.isArray(odp.onts) && odp.onts.some((ont) => Number(ont.port_number) === Number(portNumber) && !inventoryStatuses.includes(ont.status) && String(ont.customer_id) !== String(custId))) {
        return true;
    }
    if (Array.isArray(odp.ports)) {
        const port = odp.ports.find((p) => Number(p.port_number) === Number(portNumber));
        if (port && ['fault', 'stop'].includes(port.status)) return true;
    }
    return false;
};

const getActivationPortStatus = (odp, portNumber) => {
    if (!odp) return '';
    const custId = activeCustomer.value?.id;
    if (Array.isArray(odp.onts)) {
        const ont = odp.onts.find((o) => Number(o.port_number) === Number(portNumber));
        if (ont) {
            if (String(ont.customer_id) === String(custId)) return '(Port Pelanggan Ini)';
            if (ont.customer) return `(Terpakai - ${ont.customer.name || ont.customer.customer_code})`;
            return '(Terpakai)';
        }
    }
    if (Array.isArray(odp.ports)) {
        const port = odp.ports.find((p) => Number(p.port_number) === Number(portNumber));
        if (port) {
            if (port.status === 'fault') return '(Rusak)';
            if (port.status === 'stop') return '(Stop)';
            if (port.status === 'reserved') return '(Reservasi Survey)';
        }
    }
    return '(Tersedia)';
};

watch(() => activationForm.odp_id, (newVal, oldVal) => {
    if (showActivationModal.value && oldVal !== undefined && String(newVal || '') !== String(oldVal || '')) {
        const maxPort = Number(selectedActivationOdp.value?.total_ports || 0);
        if (!newVal || Number(activationForm.port_number || 0) > maxPort || isActivationPortUsed(selectedActivationOdp.value, activationForm.port_number)) {
            activationForm.port_number = '';
        }
    }
});

watch(() => activationForm.ont_id, (newId) => {
    if (!showActivationModal.value || !newId) return;
    const found = activationFilteredOnts.value.find((o) => String(o.id) === String(newId));
    if (found?.serial_number) {
        activationForm.ont_serial_number = found.serial_number;
    }
});

watch(() => activationForm.enable_tax, (val) => {
    if (!canToggleTax.value && !val) {
        activationForm.enable_tax = true;
    }
    if (val && !activationForm.tax_ppn) {
        activationForm.tax_ppn = page.props.taxSettings?.tax_ppn || 11;
    }
});

watch(() => activationForm.billing_cycle, (val) => {
    if (val === 'custom_date' && !activationForm.billing_day) {
        activationForm.billing_day = Number(page.props.billingSettings?.invoice_issue_date || 1);
    }
});

watch(() => editForm.billing_cycle, (val) => {
    if (val === 'custom_date' && !editForm.billing_day) {
        editForm.billing_day = Number(page.props.billingSettings?.invoice_issue_date || 1);
    }
});

const isCustomerResellerVoucher = (cust) => {
    if (!cust) return false;
    const isResellerFlag = cust.is_reseller === true || cust.is_reseller === 1 || cust.is_reseller === '1';
    if (!isResellerFlag) return false;
    const hasPaidInternetPackage = Boolean(
        cust.package_id &&
        cust.package &&
        Number(cust.base_amount || cust.package?.price || 0) > 0 &&
        cust.service_status === 'berbayar'
    );
    return !hasPaidInternetPackage;
};

const isResellerVoucher = computed(() => {
    if (currentTab.value === 'reseller') return true;
    return isCustomerResellerVoucher(activeCustomer.value);
});

const isActivationOperationalEligible = computed(() => {
    const cust = activeCustomer.value;
    if (!cust) return false;
    const refDate = activationForm.activation_date || cust.activation_date || cust.registration_date || cust.created_at;
    if (!refDate) return Boolean(cust.affiliate_info?.is_operational_fee_eligible);
    return String(refDate).slice(0, 10) >= '2026-10-01';
});

const buildIncentivesPreview = (cust, form, isReseller, isEditMode = false) => {
    if (!cust) {
        return {
            booking: null,
            bookingDisabledReason: null,
            surveyDisabledReason: null,
            pasangDisabledReason: null,
            canEditBooking: false,
            canEditSurvey: false,
            canEditPasang: false,
            bookingLocked: false,
            surveyLocked: false,
            pasangLocked: false,
            surveys: [],
            installers: [],
            totalAmount: 0,
            hasAny: false,
            isMigrated: false,
        };
    }

    if (isReseller) {
        return {
            booking: null,
            bookingDisabledReason: null,
            surveyDisabledReason: null,
            pasangDisabledReason: null,
            canEditBooking: false,
            canEditSurvey: false,
            canEditPasang: false,
            bookingLocked: false,
            surveyLocked: false,
            pasangLocked: false,
            surveys: [],
            installers: [],
            totalAmount: 0,
            hasAny: false,
            isMigrated: false,
            isResellerVoucher: true,
        };
    }

    const rec = cust.recorded_fees || {};
    const bookingLocked = Boolean(rec.booking?.is_locked);
    const surveyLocked = Boolean(rec.survey?.is_locked);
    const pasangLocked = Boolean(rec.pasang?.is_locked);

    const affInfo = cust.affiliate_info || null;
    const bookingCfg = props.masterFeeConfig?.booking || {};
    const surveyCfg = props.masterFeeConfig?.survey || {};
    const pasangCfg = props.masterFeeConfig?.pasang || {};
    const masterBooking = Number(bookingCfg.default ?? props.masterFees?.booking ?? 35000);
    const masterSurvey = Number(surveyCfg.default ?? props.masterFees?.survey ?? 15000);
    const masterPasang = Number(pasangCfg.default ?? props.masterFees?.pasang ?? props.masterFeePasang ?? 35000);

    const resolveEffPayout = (val, cfg) => {
        if (val === 'payroll' || val === 'immediate') return val;
        return cfg?.payout_mode === 'immediate' ? 'immediate' : 'payroll';
    };
    const bookingPayoutMode = resolveEffPayout(form.fee_booking_payout, bookingCfg);
    const surveyPayoutMode = resolveEffPayout(form.fee_survey_payout, surveyCfg);
    const pasangPayoutMode = resolveEffPayout(form.fee_pasang_payout, pasangCfg);

    const refDate = form.activation_date || cust.activation_date || cust.registration_date || cust.created_at;
    const opEligible = refDate ? String(refDate).slice(0, 10) >= '2026-10-01' : Boolean(affInfo?.is_operational_fee_eligible);

    const serviceIsPaid = form.service_status === 'berbayar';
    const feeBookingFeature = affInfo ? Boolean(affInfo.fee_booking_enabled) : (bookingCfg.feature_enabled !== false);
    const feeSurveyFeature = surveyCfg.feature_enabled !== false;
    const feePasangFeature = pasangCfg.feature_enabled !== false;
    const hasSalesOrAff = Boolean(cust.sales || affInfo?.referrer_id);
    const isMigrated = Boolean(cust.is_migrated);

    const canEditBooking = hasSalesOrAff && serviceIsPaid && feeBookingFeature && opEligible && !bookingLocked;

    const buildBookingPreview = () => {
        if (!hasSalesOrAff) {
            return { item: null, reason: 'Rp 0 (Tanpa Sales)' };
        }
        if (!serviceIsPaid) {
            return { item: null, reason: 'Rp 0 (Status Non-Berbayar)' };
        }
        if (!feeBookingFeature) {
            return { item: null, reason: 'Rp 0 (Fitur Fee Booking Nonaktif)' };
        }
        if (!opEligible && !rec.booking?.has_record) {
            return { item: null, reason: 'Rp 0 (Aktivasi Pra-Oktober 2026)' };
        }
        if (form.fee_booking_mode === 'off' || (!form.apply_fee_booking && !bookingLocked)) {
            return { item: null, reason: isEditMode ? 'Rp 0 (Nonaktif / Belum Tercatat)' : (masterBooking <= 0 || bookingCfg.default_apply === false ? 'Rp 0 (Ikut Master Fee: Nonaktif / Manual)' : 'Rp 0 (Dinonaktifkan saat aktivasi)') };
        }

        const isAffBooking = Boolean(affInfo?.is_affiliate_booking);
        const isInternalEmp = affInfo ? Boolean(affInfo.is_internal_employee) : (cust.sales?.role !== 'affiliate');
        const destination = isInternalEmp ? 'payroll' : 'wallet';

        const defaultRate = affInfo
            ? Number(affInfo.booking_commission_rate || 0)
            : (Number(cust.sales?.booking_fee) > 0 ? Number(cust.sales.booking_fee) : masterBooking);

        const rawOverride = form.fee_booking_amount;
        const rate = bookingLocked && rec.booking?.amount !== undefined && rec.booking?.amount !== null
            ? Number(rec.booking.amount)
            : (form.fee_booking_mode === 'master'
                ? defaultRate
                : ((rawOverride !== '' && rawOverride !== null && rawOverride !== undefined && !isNaN(Number(rawOverride)))
                    ? Math.max(0, Number(rawOverride))
                    : defaultRate));

        if (rate <= 0) {
            return { item: null, reason: 'Rp 0' };
        }

        return {
            item: {
                id: affInfo?.referrer_id || cust.sales?.id,
                name: affInfo?.referrer_name || cust.sales?.name || 'Sales',
                role: isAffBooking ? (affInfo?.referrer_role_label || 'Mitra Afiliasi') : (cust.sales?.role || 'Sales'),
                referralCode: affInfo?.referral_code || null,
                destination,
                payoutMode: destination === 'wallet' ? 'immediate' : bookingPayoutMode,
                amount: rate,
            },
            reason: null,
        };
    };

    const bookingPreview = buildBookingPreview();
    const booking = bookingPreview.item;

    // 2. Fee Survey (Surveyor)
    const surveyMap = new Map();
    if (Array.isArray(cust.surveys)) {
        cust.surveys.forEach(s => {
            if (s.surveyor && !surveyMap.has(s.surveyor.id)) {
                surveyMap.set(s.surveyor.id, {
                    id: s.surveyor.id,
                    name: s.surveyor.name,
                    role: s.surveyor.role || 'Surveyor',
                });
            }
        });
    }
    if (Array.isArray(cust.technician_schedules)) {
        cust.technician_schedules.filter(s => s.type === 'survey' && s.technician).forEach(s => {
            if (!surveyMap.has(s.technician_id)) {
                surveyMap.set(s.technician_id, {
                    id: s.technician.id,
                    name: s.technician.name,
                    role: s.technician.role || 'Surveyor',
                });
            }
        });
    }
    const rawSurveyors = Array.from(surveyMap.values());
    const canEditSurvey = rawSurveyors.length > 0 && feeSurveyFeature && opEligible && !surveyLocked;
    const rawSurveyAmt = form.fee_survey_amount;
    const resolvedSurveyAmt = form.fee_survey_mode === 'master'
        ? masterSurvey
        : ((rawSurveyAmt !== '' && rawSurveyAmt !== null && rawSurveyAmt !== undefined && !isNaN(Number(rawSurveyAmt)))
            ? Math.max(0, Number(rawSurveyAmt))
            : masterSurvey);

    let surveyDisabledReason = null;
    if (rawSurveyors.length === 0) surveyDisabledReason = 'Rp 0 (Tanpa Surveyor)';
    else if (!feeSurveyFeature) surveyDisabledReason = 'Rp 0 (Fitur Fee Survey Nonaktif)';
    else if (!opEligible && !rec.survey?.has_record) surveyDisabledReason = 'Rp 0 (Aktivasi Pra-Oktober 2026)';
    else if (form.fee_survey_mode === 'off' || (!form.apply_fee_survey && !surveyLocked)) surveyDisabledReason = form.fee_survey_mode === 'master' ? 'Rp 0 (Ikut Master Fee: Nonaktif / Manual)' : (isEditMode ? 'Rp 0 (Nonaktif / Belum Tercatat)' : 'Rp 0 (Dinonaktifkan saat aktivasi)');
    else if (resolvedSurveyAmt <= 0) surveyDisabledReason = 'Rp 0';

    const surveys = ((canEditSurvey && form.apply_fee_survey && resolvedSurveyAmt > 0) || surveyLocked)
        ? rawSurveyors.map(s => ({
            ...s,
            amount: surveyLocked && rec.survey?.amount ? Number(rec.survey.amount) : resolvedSurveyAmt,
        }))
        : [];

    // 3. Fee Instalasi / Pasang (Teknisi)
    const installMap = new Map();
    if (Array.isArray(cust.technician_schedules)) {
        cust.technician_schedules.filter(s => s.type === 'installation' && s.technician).forEach(s => {
            if (!installMap.has(s.technician_id)) {
                const defaultTechFee = Number(s.technician.installation_fee) > 0 ? Number(s.technician.installation_fee) : masterPasang;
                const savedUserFee = rec.pasang?.by_user?.[String(s.technician_id)]?.amount;
                installMap.set(s.technician_id, {
                    id: s.technician.id,
                    name: s.technician.name,
                    role: s.technician.role || 'Teknisi',
                    defaultAmount: savedUserFee !== undefined ? Number(savedUserFee) : defaultTechFee,
                });
            }
        });
    }
    const rawInstallers = Array.from(installMap.values());
    const canEditPasang = rawInstallers.length > 0 && feePasangFeature && opEligible && !pasangLocked;
    const rawPasangAmt = form.fee_pasang_amount;
    const hasCustomPasangAmt = form.fee_pasang_mode === 'custom' && rawPasangAmt !== '' && rawPasangAmt !== null && rawPasangAmt !== undefined && !isNaN(Number(rawPasangAmt));
    const overridePasangAmt = hasCustomPasangAmt ? Math.max(0, Number(rawPasangAmt)) : null;

    let pasangDisabledReason = null;
    if (rawInstallers.length === 0) pasangDisabledReason = 'Rp 0 (Belum ada Teknisi)';
    else if (!feePasangFeature) pasangDisabledReason = 'Rp 0 (Fitur Fee Pasang Nonaktif)';
    else if (!opEligible && !rec.pasang?.has_record) pasangDisabledReason = 'Rp 0 (Aktivasi Pra-Oktober 2026)';
    else if (form.fee_pasang_mode === 'off' || (!form.apply_fee_pasang && !pasangLocked)) pasangDisabledReason = form.fee_pasang_mode === 'master' ? 'Rp 0 (Ikut Master Fee: Nonaktif / Manual)' : (isEditMode ? 'Rp 0 (Nonaktif / Belum Tercatat)' : 'Rp 0 (Dinonaktifkan saat aktivasi)');
    else if (overridePasangAmt !== null && overridePasangAmt <= 0) pasangDisabledReason = 'Rp 0';

    const installers = ((canEditPasang && form.apply_fee_pasang) || pasangLocked)
        ? rawInstallers
            .map(i => ({
                id: i.id,
                name: i.name,
                role: i.role,
                amount: (!pasangLocked && overridePasangAmt !== null) ? overridePasangAmt : i.defaultAmount,
            }))
            .filter(i => i.amount > 0)
        : [];

    let totalAmount = 0;
    if (booking) totalAmount += booking.amount;
    surveys.forEach(s => totalAmount += s.amount);
    installers.forEach(i => totalAmount += i.amount);

    return {
        booking,
        bookingDisabledReason: bookingPreview.reason,
        surveyDisabledReason,
        pasangDisabledReason,
        canEditBooking,
        canEditSurvey,
        canEditPasang,
        bookingLocked,
        surveyLocked,
        pasangLocked,
        bookingPayoutMode,
        surveyPayoutMode,
        pasangPayoutMode,
        surveys,
        installers,
        totalAmount,
        hasAny: Boolean(hasSalesOrAff || rawSurveyors.length > 0 || rawInstallers.length > 0),
        isMigrated,
    };
};

const customerIncentivesPreview = computed(() =>
    buildIncentivesPreview(activeCustomer.value, activationForm, isResellerVoucher.value, false)
);

const editIncentivesPreview = computed(() =>
    buildIncentivesPreview(editCustomer.value, editForm, isEditResellerVoucher.value, true)
);

const assignedInstallationTechnicians = computed(() => customerIncentivesPreview.value.installers);

const effectiveActivationCycle = computed(() => {
    const c = activationForm.billing_cycle || 'default';
    return c === 'default' ? defaultBillingCycle.value : c;
});

const effectiveEditCycle = computed(() => {
    const c = editForm.billing_cycle || 'default';
    return c === 'default' ? defaultBillingCycle.value : c;
});

const defaultIsolationIsDueDays = computed(() => {
    const b = page.props.billingSettings || {};
    return b.isolate_mode === 'due_days' || (b.isolate_mode !== 'fixed_date' && !b.isolate_day);
});

const isActivationPrabayarKalender = computed(() =>
    activationForm.billing_type === 'prabayar' && effectiveActivationCycle.value === 'calendar'
);

const isEditPrabayarKalender = computed(() =>
    editForm.billing_type === 'prabayar' && effectiveEditCycle.value === 'calendar'
);

watch(isActivationPrabayarKalender, (val) => {
    if (!val) return;
    if (activationForm.isolate_mode === 'due_days') {
        activationForm.isolate_mode = defaultIsolationIsDueDays.value ? 'fixed_date' : 'default';
    } else if (activationForm.isolate_mode === 'default' && defaultIsolationIsDueDays.value) {
        activationForm.isolate_mode = 'fixed_date';
    }
}, { immediate: true });

watch(isEditPrabayarKalender, (val) => {
    if (!val) return;
    if (editForm.isolate_mode === 'due_days') {
        editForm.isolate_mode = defaultIsolationIsDueDays.value ? 'fixed_date' : 'default';
    } else if (editForm.isolate_mode === 'default' && defaultIsolationIsDueDays.value) {
        editForm.isolate_mode = 'fixed_date';
    }
}, { immediate: true });

const effectiveActivationIssueDay = computed(() => {
    if (effectiveActivationCycle.value === 'custom_date') {
        return Math.max(1, Math.min(28, Number(activationForm.billing_day || 1)));
    }
    return Math.max(1, Math.min(28, Number(page.props.billingSettings?.invoice_issue_date || 1)));
});

const formatProrataFormulaName = (formula) => {
    if (formula === 'fixed_30') return 'Konstan 30 Hari';
    if (formula === 'mid_month') return 'Paruh Bulan (Cut-Off Tengah)';
    return 'Sangat Akurat (Bulan Berjalan)';
};

const defaultIsolationSummary = computed(() => {
    const b = page.props.billingSettings || {};
    const time = b.isolate_time || '00:00';
    if (b.isolate_mode === 'fixed_date' || (b.isolate_mode !== 'due_days' && b.isolate_day)) {
        return `Tgl Tetap Tgl ${b.isolate_day || 12} (${time} WIB)`;
    }
    return `H+${Number(b.isolate_days ?? 3)} (${time} WIB)`;
});

const invoiceSimulation = computed(() => {
    const cust = activeCustomer.value;
    if (!cust || isResellerVoucher.value) return null;

    const basePrice = Number(cust.base_amount || cust.package?.price || 0);
    const isGratis = activationForm.service_status === 'gratis';
    const bType = activationForm.billing_type || 'prabayar';
    const effCycle = effectiveActivationCycle.value;
    const isProrataChecked = effCycle !== 'anniversary' && Boolean(activationForm.is_prorata);

    const bSettings = page.props.billingSettings || {};
    const issueDateSetting = effectiveActivationIssueDay.value;
    const prorataFormula = (activationForm.prorata_formula && activationForm.prorata_formula !== 'default')
        ? activationForm.prorata_formula
        : (bSettings.prorata_formula || 'exact_days');

    const effectiveIsoSettings = (() => {
        if (activationForm.isolate_mode === 'due_days') {
            return {
                isolate_mode: 'due_days',
                isolate_days: Math.max(0, Math.min(31, Number(activationForm.isolate_days ?? bSettings.isolate_days ?? 3))),
                isolate_day: null,
                isolate_time: activationForm.isolate_time || bSettings.isolate_time || '00:00',
            };
        }
        if (activationForm.isolate_mode === 'fixed_date') {
            return {
                isolate_mode: 'fixed_date',
                isolate_day: Math.max(1, Math.min(31, Number(activationForm.isolate_day || bSettings.isolate_day || 12))),
                isolate_days: Number(bSettings.isolate_days ?? 3),
                isolate_time: activationForm.isolate_time || bSettings.isolate_time || '00:00',
            };
        }
        return bSettings;
    })();

    // Parse activation date safely (local date)
    let actDate = new Date();
    if (activationForm.activation_date) {
        const parts = activationForm.activation_date.split('-');
        if (parts.length === 3) {
            actDate = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
        }
    }

    const endOfMonthDate = new Date(actDate.getFullYear(), actDate.getMonth() + 1, 0);
    const totalDaysInMonth = endOfMonthDate.getDate();

    let subtotal = basePrice;
    let daysUsed = 0;
    let totalDaysInCycle = totalDaysInMonth;
    let nextCutOffDate = null;
    let dueDate = null;
    let formulaDesc = '';
    let isProrataApplied = false;
    let periodText = '';
    let badgeLabel = 'Prabayar (Bayar di Muka)';

    if (effCycle === 'anniversary') {
        isProrataApplied = false;
        subtotal = basePrice;
        if (bType === 'pascabayar') {
            nextCutOffDate = new Date(actDate.getFullYear(), actDate.getMonth() + 1, Math.min(actDate.getDate(), new Date(actDate.getFullYear(), actDate.getMonth() + 2, 0).getDate()));
            badgeLabel = 'Pascabayar Anniversary (Flat)';
            periodText = `${formatDateShort(actDate)} s/d ${formatDateShort(nextCutOffDate)} (1 Bulan Penuh)`;
            dueDate = billingIsolationDate(nextCutOffDate, effectiveIsoSettings);
        } else {
            const endDate = new Date(actDate.getFullYear(), actDate.getMonth() + 1, actDate.getDate());
            badgeLabel = 'Prabayar (Bayar di Muka)';
            periodText = `${formatDateShort(actDate)} s/d ${formatDateShort(endDate)} (1 Bulan di Muka)`;
            dueDate = billingIsolationDate(actDate, effectiveIsoSettings);
        }
    } else {
        const actYear = actDate.getFullYear();
        const actMonth = actDate.getMonth();
        const actDay = actDate.getDate();

        if (actDay >= issueDateSetting) {
            const nmDays = new Date(actYear, actMonth + 2, 0).getDate();
            nextCutOffDate = new Date(actYear, actMonth + 1, Math.min(issueDateSetting, nmDays));
        } else {
            const cmDays = new Date(actYear, actMonth + 1, 0).getDate();
            nextCutOffDate = new Date(actYear, actMonth, Math.min(issueDateSetting, cmDays));
        }

        const periodEnd = new Date(nextCutOffDate.getFullYear(), nextCutOffDate.getMonth(), nextCutOffDate.getDate() - 1);
        daysUsed = Math.max(1, Math.round((nextCutOffDate.getTime() - actDate.getTime()) / 86400000));
        totalDaysInCycle = issueDateSetting === 1
            ? totalDaysInMonth
            : new Date(nextCutOffDate.getFullYear(), nextCutOffDate.getMonth(), 0).getDate();

        if (isProrataChecked && basePrice > 0 && daysUsed > 0 && daysUsed < totalDaysInCycle) {
            isProrataApplied = true;
            badgeLabel = bType === 'prabayar' ? 'Prabayar - Prorata (1x)' : 'Pascabayar - Prorata (1x)';
            if (prorataFormula === 'fixed_30') {
                subtotal = Math.round((basePrice / 30) * daysUsed);
                formulaDesc = `(${formatRupiah(basePrice)} / 30 hr) × ${daysUsed} hr`;
            } else if (prorataFormula === 'mid_month') {
                if (daysUsed < (totalDaysInCycle - 14)) {
                    subtotal = Math.round(basePrice / 2);
                    formulaDesc = `Lewat pertengahan siklus (50%)`;
                } else {
                    subtotal = basePrice;
                    formulaDesc = `Awal siklus (100% normal)`;
                }
            } else {
                subtotal = Math.round((basePrice / totalDaysInCycle) * daysUsed);
                formulaDesc = `(${formatRupiah(basePrice)} / ${totalDaysInCycle} hr) × ${daysUsed} hr`;
            }
            periodText = `${formatDateShort(actDate)} s/d ${formatDateShort(periodEnd)} (${daysUsed} hr aktif)`;
        } else {
            const modeLabel = bType === 'prabayar' ? 'Prabayar' : 'Pascabayar';
            badgeLabel = effCycle === 'custom_date' ? `${modeLabel} (Tgl ${issueDateSetting})` : `${modeLabel} Kalender`;
            subtotal = basePrice;
            if (bType === 'prabayar') {
                const endDate = new Date(actDate.getFullYear(), actDate.getMonth() + 1, actDate.getDate());
                periodText = `${formatDateShort(actDate)} s/d ${formatDateShort(endDate)} (1 Bulan di Muka)`;
            } else {
                periodText = `1 Bulan Penuh (Terbit tgl ${issueDateSetting} ${nextCutOffDate.toLocaleDateString('id-ID', { month: 'short', year: 'numeric' })})`;
            }
        }

        dueDate = billingIsolationDate(bType === 'pascabayar' ? nextCutOffDate : actDate, effectiveIsoSettings);
    }

    if (isGratis) {
        badgeLabel = 'Layanan Gratis (Rp 0)';
    }

    // Taxes (Hanya PPN yang ditagihkan ke invoice pelanggan)
    const isTaxEnabled = activationForm.enable_tax;
    const taxPpn = isTaxEnabled ? Number(activationForm.tax_ppn || 0) : 0;
    const totalTaxPercent = taxPpn;

    let taxAmount = 0;
    let totalAmount = subtotal;

    if (isGratis) {
        subtotal = 0;
        taxAmount = 0;
        totalAmount = 0;
    } else if (totalTaxPercent > 0) {
        taxAmount = Math.round(subtotal * (totalTaxPercent / 100));
        totalAmount = subtotal + taxAmount;
    }

    // Tax breakdown text
    const taxBreakdownText = `PPN ${taxPpn}%`;

    // Next month preview (normal postpaid)
    let nextMonthNormalSubtotal = basePrice;
    let nextMonthNormalTax = totalTaxPercent > 0 ? Math.round(basePrice * (totalTaxPercent / 100)) : 0;
    let nextMonthNormalTotal = isGratis ? 0 : (nextMonthNormalSubtotal + nextMonthNormalTax);
    let nextBillingMonthName = nextCutOffDate ? nextCutOffDate.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' }) : '';

    return {
        billingType: bType,
        isProrata: isProrataApplied,
        isGratis,
        badgeLabel,
        packageName: cust.package?.name || 'Paket Internet',
        basePrice,
        subtotal,
        formulaDesc,
        daysUsed,
        totalDaysInCycle,
        endOfMonthText: formatDateShort(endOfMonthDate),
        nextCutOffDate: nextCutOffDate ? formatDateShort(nextCutOffDate) : null,
        periodText,
        dueDate: dueDate ? `${formatDateShort(dueDate)} ${effectiveIsoSettings.isolate_time || '00:00'} WIB` : null,
        taxPpn,
        taxBhp: 0,
        taxUso: 0,
        totalTaxPercent,
        taxBreakdownText,
        taxAmount,
        totalAmount,
        issueDateSetting,
        nextBillingMonthName,
        nextMonthNormalTotal,
    };
});

function openActivationModal(customer) {
    activeCustomer.value = customer;
    activationForm.reset();
    activationForm.activation_date = new Date().toISOString().split('T')[0];

    const isReseller = isCustomerResellerVoucher(customer);
    if (isReseller) {
        activationForm.service_status = 'gratis';
        activationForm.portal_affiliate_enabled = false;
        activationForm.billing_type = 'prabayar';
        activationForm.is_prorata = false;
        activationForm.psb_payment_status = 'free';
        activationForm.enable_tax = false;
        activationForm.tax_ppn = 0;
    } else {
        let bType = customer.billing_type || defaultBillingType.value;
        if (bType !== 'pascabayar') bType = 'prabayar';
        activationForm.billing_type = bType;
        activationForm.billing_cycle = customer.billing_cycle || 'default';
        activationForm.billing_day = customer.billing_day || null;
        activationForm.prorata_formula = ['exact_days', 'fixed_30', 'mid_month'].includes(customer.prorata_formula) ? customer.prorata_formula : 'default';
        activationForm.isolate_mode = ['due_days', 'fixed_date'].includes(customer.isolate_mode) ? customer.isolate_mode : 'default';
        activationForm.isolate_days = customer.isolate_days !== null && customer.isolate_days !== undefined ? Number(customer.isolate_days) : Number(page.props.billingSettings?.isolate_days ?? 3);
        activationForm.isolate_day = customer.isolate_day !== null && customer.isolate_day !== undefined ? Number(customer.isolate_day) : Number(page.props.billingSettings?.isolate_day || 12);
        activationForm.isolate_time = customer.isolate_time || page.props.billingSettings?.isolate_time || '00:00';
        if (activationForm.billing_type === 'prabayar' && (activationForm.billing_cycle === 'default' ? defaultBillingCycle.value : activationForm.billing_cycle) === 'calendar') {
            if (activationForm.isolate_mode === 'due_days') {
                activationForm.isolate_mode = defaultIsolationIsDueDays.value ? 'fixed_date' : 'default';
            } else if (activationForm.isolate_mode === 'default' && defaultIsolationIsDueDays.value) {
                activationForm.isolate_mode = 'fixed_date';
            }
        }
        activationForm.is_prorata = page.props.billingSettings?.prorata_first_month !== false;
        activationForm.service_status = customer.service_status === 'free_home' ? 'free_home' : (customer.service_status === 'gratis' ? 'gratis' : 'berbayar');
        activationForm.portal_affiliate_enabled = customer.portal_affiliate_enabled === undefined || customer.portal_affiliate_enabled === null
            ? true
            : Boolean(customer.portal_affiliate_enabled);

        // Default status PSB
        const fee = Number(customer.installation_fee || 0);
        if (fee <= 0) {
            activationForm.psb_payment_status = 'free';
        } else {
            activationForm.psb_payment_status = customer.psb_payment_status || 'paid';
        }
    }
    activationForm.psb_payment_method = customer.psb_payment_method || 'cash';
    activationForm.psb_notes = customer.psb_notes || '';

    // Normalisasi Mode Akses
    let mode = (customer.ont?.access_mode || customer.package?.access_mode || 'PPPOE').trim();
    const upperMode = mode.toUpperCase();
    if (upperMode.includes('HOTSPOT') || upperMode.includes('MEMBER')) {
        mode = 'HOTSPOT/MEMBER';
    } else if (upperMode === 'PPPOE') {
        mode = 'PPPOE';
    } else if (upperMode.includes('STATIC')) {
        mode = 'STATIC';
    } else if (upperMode === 'DHCP') {
        mode = 'DHCP';
    } else if (upperMode === 'BRIDGE') {
        mode = 'Bridge';
    }
    activationForm.access_mode = mode;

    activationForm.wifi_ssid = customer.ont?.wifi_ssid || customer.wifi_ssid || '';
    activationForm.wifi_password = customer.ont?.wifi_password || customer.wifi_password || '';

    // Untuk mode hotspot, user & password diset baru saat aktivasi, tidak boleh mengambil dari data ONT
    if (mode === 'HOTSPOT/MEMBER') {
        activationForm.pppoe_user = '';
        activationForm.pppoe_password = '';
        activationForm.hotspot_user = '';
        activationForm.hotspot_password = '';
    } else {
        activationForm.pppoe_user = customer.ont?.pppoe_user || '';
        activationForm.pppoe_password = customer.ont?.pppoe_password || '';
        activationForm.hotspot_user = customer.ont?.hotspot_user || '';
        activationForm.hotspot_password = customer.ont?.hotspot_password || '';
    }
    const defaultPppoeVlan = resolveDefaultPppoeVlan(customer);
    const defaultHsVlan = resolveDefaultHotspotVlan(customer);

    activationForm.vlan_mode = customer.ont?.vlan_mode || (customer.ont?.vlan_id || defaultPppoeVlan ? 'VLAN' : '');
    activationForm.vlan_id = customer.ont?.vlan_id || defaultPppoeVlan || '';
    activationForm.ip_login = customer.ont?.ip_login || '192.168.1.1';
    activationForm.login_user = customer.ont?.login_user || 'admin';
    activationForm.login_password = customer.ont?.login_password || 'admin';
    activationForm.notes = '';
    activationForm.free_hotspot = !!customer.ont?.free_hotspot;
    activationForm.hotspot_vlan_id = customer.ont?.hotspot_vlan_id || defaultHsVlan || '';
    activationForm.ont_id = customer.ont?.id ? String(customer.ont.id) : '';
    activationForm.ont_serial_number = customer.ont?.serial_number || '';
    activationForm.odp_id = (customer.ont?.odp_id || customer.surveys?.[0]?.odp_id) ? String(customer.ont?.odp_id || customer.surveys?.[0]?.odp_id) : '';
    activationForm.port_number = (customer.ont?.port_number || customer.surveys?.[0]?.port_number) ? String(customer.ont?.port_number || customer.surveys?.[0]?.port_number) : '';
    activationForm.rx_power = customer.ont?.rx_power ? String(customer.ont.rx_power) : '';
    
    // Default to customer's saved PPN or global tax settings (default 11%)
    if (isReseller) {
        activationForm.enable_tax = false;
        activationForm.tax_ppn = 0;
    } else {
        const custPpn = customer.tax_ppn !== null && customer.tax_ppn !== undefined ? Number(customer.tax_ppn) : null;
        const globalPpn = Number(page.props.taxSettings?.tax_ppn || 11);

        if (!canToggleTax.value) {
            activationForm.enable_tax = true;
            activationForm.tax_ppn = (custPpn !== null && custPpn > 0) ? custPpn : (globalPpn || 11);
        } else if (custPpn !== null && custPpn === 0) {
            activationForm.enable_tax = false;
            activationForm.tax_ppn = globalPpn || 11;
        } else if (custPpn !== null && custPpn > 0) {
            activationForm.enable_tax = true;
            activationForm.tax_ppn = custPpn;
        } else {
            const hasGlobalTax = globalPpn > 0;
            activationForm.enable_tax = hasGlobalTax;
            activationForm.tax_ppn = globalPpn || 11;
        }
    }

    // Inisialisasi konfigurasi Fee Aktivasi (Booking, Survey, Pasang) sesuai Master Fee & penerima
    const bookingCfg = props.masterFeeConfig?.booking || {};
    const surveyCfg = props.masterFeeConfig?.survey || {};
    const pasangCfg = props.masterFeeConfig?.pasang || {};
    const resolvedBookingDefault = customer.affiliate_info
        ? (Number(customer.affiliate_info.booking_commission_rate) > 0 ? Number(customer.affiliate_info.booking_commission_rate) : Number(bookingCfg.default ?? props.masterFees?.booking ?? 35000))
        : (Number(customer.sales?.booking_fee) > 0 ? Number(customer.sales.booking_fee) : Number(bookingCfg.default ?? props.masterFees?.booking ?? 35000));
    const resolvedSurveyDefault = Number(surveyCfg.default ?? props.masterFees?.survey ?? 15000);
    const resolvedPasangDefault = Number(pasangCfg.default ?? props.masterFees?.pasang ?? props.masterFeePasang ?? 35000);

    const isMigratedCust = Boolean(customer.is_migrated);
    activationForm.fee_booking_mode = isReseller ? 'off' : 'master';
    activationForm.apply_fee_booking = !isReseller && Boolean(bookingCfg.feature_enabled !== false) && (bookingCfg.default_apply !== false);
    activationForm.fee_booking_amount = '';
    activationForm.fee_booking_payout = 'default';

    activationForm.fee_survey_mode = (isReseller || isMigratedCust) ? 'off' : 'master';
    activationForm.apply_fee_survey = !isReseller && !isMigratedCust && Boolean(surveyCfg.feature_enabled !== false) && (surveyCfg.default_apply !== false);
    activationForm.fee_survey_amount = '';
    activationForm.fee_survey_payout = 'default';

    activationForm.fee_pasang_mode = (isReseller || isMigratedCust) ? 'off' : 'master';
    activationForm.apply_fee_pasang = !isReseller && !isMigratedCust && Boolean(pasangCfg.feature_enabled !== false) && (pasangCfg.default_apply !== false);
    activationForm.fee_pasang_amount = '';
    activationForm.fee_pasang_payout = 'default';

    // Inisialisasi Akun Login Portal Pelanggan (/my)
    const hasExistingPortal = Boolean(customer.user?.email);
    activationForm.create_portal_account = !hasExistingPortal;
    activationForm.portal_email = suggestPortalEmail(customer);
    activationForm.portal_password = hasExistingPortal ? '' : generatePortalPassword();
    activationForm.portal_send_wa = Boolean(customer.phone && String(customer.phone).trim() !== '');
    showActivationPortalPass.value = true;

    activationPppoeStatus.value = 'idle';
    activationPppoeConflictMessage.value = '';
    showActivationModal.value = true;
}

watch(() => activationForm.pppoe_user, () => {
    if (showActivationModal.value) {
        checkActivationPppoeAvailability();
    }
});

function checkActivationPppoeAvailability() {
    clearTimeout(activationPppoeTimeout);
    const val = String(activationForm.pppoe_user || '').trim();
    if (!val) {
        activationPppoeStatus.value = 'idle';
        activationPppoeConflictMessage.value = '';
        return;
    }
    activationPppoeStatus.value = 'checking';
    activationPppoeTimeout = setTimeout(async () => {
        try {
            const res = await axios.get('/onts/check-pppoe-user', {
                params: {
                    user: val,
                    ignore_ont_id: activeCustomer.value?.ont?.id || null,
                    ignore_customer_id: activeCustomer.value?.id || null
                }
            });
            if (res.data && res.data.available) {
                activationPppoeStatus.value = 'available';
                activationPppoeConflictMessage.value = '';
            } else if (res.data) {
                activationPppoeStatus.value = 'duplicate';
                activationPppoeConflictMessage.value = res.data.message || 'Akun PPPoE sudah digunakan oleh pelanggan lain!';
            }
        } catch (e) {
            activationPppoeStatus.value = 'idle';
        }
    }, 350);
}

async function generateActivationPppoe() {
    if (activationForm.access_mode === 'HOTSPOT/MEMBER') {
        const cleanName = (activeCustomer.value?.name || 'MEMBER').replace(/[^a-zA-Z0-9]/g, '').slice(0, 8).toUpperCase();
        const randSuffix = Math.floor(100 + Math.random() * 900);
        activationForm.pppoe_user = 'HS_' + cleanName + randSuffix;
        activationForm.pppoe_password = String(Math.floor(100000 + Math.random() * 900000));
        checkActivationPppoeAvailability();
        return;
    }

    isGeneratingActivationPppoe.value = true;
    try {
        const res = await axios.get('/onts/generate-pppoe');
        if (res.data && res.data.success) {
            activationForm.pppoe_user = res.data.pppoe_user || res.data.user;
            activationForm.pppoe_password = res.data.pppoe_password || res.data.password;
            activationPppoeStatus.value = 'available';
            activationPppoeConflictMessage.value = '';
        }
    } catch (err) {
        console.error('Error generating PPPoE:', err);
        const ontId = activeCustomer.value?.ont?.ont_id || ('V' + Math.floor(1000 + Math.random() * 9000));
        activationForm.pppoe_user = `${ontId}@vnet.id`;
        activationForm.pppoe_password = String(Math.floor(10000000 + Math.random() * 90000000));
        checkActivationPppoeAvailability();
    } finally {
        isGeneratingActivationPppoe.value = false;
    }
}

watch(() => activationForm.access_mode, (newMode, oldMode) => {
    if (newMode === 'HOTSPOT/MEMBER' && oldMode !== 'HOTSPOT/MEMBER') {
        if (activationForm.pppoe_user === activeCustomer.value?.ont?.pppoe_user) {
            activationForm.pppoe_user = '';
            activationForm.pppoe_password = '';
        }
    }
});

const activationHotspotStatus = ref('');
const activationHotspotMessage = ref('');
let activationHotspotTimer = null;
const checkActivationHotspotUser = () => {
    clearTimeout(activationHotspotTimer);
    activationForm.clearErrors('hotspot_user');
    const val = (activationForm.hotspot_user || '').trim();
    if (!val || activationForm.access_mode === 'HOTSPOT/MEMBER') {
        activationHotspotStatus.value = '';
        activationHotspotMessage.value = '';
        return;
    }
    activationHotspotStatus.value = 'checking';
    activationHotspotTimer = setTimeout(async () => {
        try {
            const params = new URLSearchParams({
                user: val,
                ignore_ont_id: activeCustomer.value?.ont?.id ? String(activeCustomer.value.ont.id) : '',
                ignore_customer_id: activeCustomer.value?.id ? String(activeCustomer.value.id) : '',
                pppoe_user: (activationForm.pppoe_user || '').trim(),
            });
            const res = await fetch(`/onts/check-hotspot-user?${params.toString()}`, { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || typeof data?.available !== 'boolean') {
                activationHotspotStatus.value = '';
                activationHotspotMessage.value = '';
                return;
            }
            activationHotspotStatus.value = data.available ? 'available' : 'duplicate';
            activationHotspotMessage.value = data.message || '';
        } catch (e) {
            activationHotspotStatus.value = '';
            activationHotspotMessage.value = '';
        }
    }, 350);
};

watch(() => activationForm.free_hotspot, (val) => {
    if (val && activeCustomer.value) {
        if (!activationForm.hotspot_vlan_id) {
            activationForm.hotspot_vlan_id = resolveDefaultHotspotVlan(activeCustomer.value) || '';
        }
        if (!activationForm.hotspot_user) {
            const creds = generateRandomHotspotCreds();
            activationForm.hotspot_user = creds.user;
            activationForm.hotspot_password = creds.pass;
            checkActivationHotspotUser();
        }
    }
});

function submitActivation() {
    if (activationPppoeStatus.value === 'duplicate') {
        Swal.fire({
            icon: 'error',
            title: 'Akun PPPoE Duplikat Ditolak!',
            html: `<p class="text-sm text-gray-700">${activationPppoeConflictMessage.value}</p><p class="mt-2 text-xs font-semibold text-rose-600">Sistem otomatis menolak duplikasi akun. Silakan ganti username atau klik tombol <strong>Generate</strong>.</p>`,
            confirmButtonColor: '#e11d48'
        });
        return;
    }

    if (activationForm.access_mode !== 'HOTSPOT/MEMBER' && activationForm.free_hotspot && activationHotspotStatus.value === 'duplicate') {
        Swal.fire({
            icon: 'error',
            title: 'Username Hotspot Duplikat Ditolak!',
            text: activationHotspotMessage.value || 'Username hotspot sudah digunakan oleh akun lain. Silakan ketik username yang berbeda.',
            confirmButtonColor: '#e11d48'
        });
        return;
    }

    if (activationForm.access_mode === 'HOTSPOT/MEMBER') {
        activationForm.hotspot_user = activationForm.pppoe_user;
        activationForm.hotspot_password = activationForm.pppoe_password;
    }
    const customerSnapshot = {
        ...activeCustomer.value,
        activation_date: activationForm.activation_date || new Date().toISOString().slice(0, 10),
        installation_fee: (isResellerVoucher.value || activationForm.psb_payment_status === 'free') ? 0 : (activeCustomer.value?.installation_fee || 0),
        psb_payment_status: isResellerVoucher.value ? 'free' : activationForm.psb_payment_status,
        psb_payment_method: activationForm.psb_payment_method,
        pppoe_user: activationForm.access_mode === 'HOTSPOT/MEMBER' ? activationForm.hotspot_user : activationForm.pppoe_user,
        access_mode: activationForm.access_mode
    };
    activationForm.post(`/customers/${activeCustomer.value.id}/activate`, {
        preserveScroll: true,
        onSuccess: () => {
            showActivationModal.value = false;
            // Buka otomatis Invoice PSB agar langsung bisa kirim ke WhatsApp / cetak jika berbayar
            if (!isResellerVoucher.value && customerSnapshot.installation_fee > 0 && customerSnapshot.psb_payment_status !== 'free') {
                openPsbInvoiceModal(customerSnapshot);
            }
        }
    });
}

// ================= PSB INVOICE MODAL STATE & ACTIONS =================
const showPsbModal = ref(false);
const selectedPsbCustomer = ref(null);
const copySuccess = ref(false);

function openPsbInvoiceModal(customer) {
    if (!customer) return;
    selectedPsbCustomer.value = customer;
    copySuccess.value = false;
    showPsbModal.value = true;
}

function closePsbInvoiceModal() {
    showPsbModal.value = false;
    selectedPsbCustomer.value = null;
}

function cleanPhone(phone) {
    if (!phone) return '';
    let cleaned = String(phone).replace(/[^0-9]/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.substring(1);
    } else if (cleaned.startsWith('8')) {
        cleaned = '62' + cleaned;
    }
    return cleaned;
}

function getPsbInvoiceNumber(customer) {
    if (!customer) return 'PSB-00000';
    const code = customer.customer_code || ('CUS-' + String(customer.id).padStart(5, '0'));
    return `INV-PSB-${code}`;
}

function generatePsbWhatsAppText(customer) {
    if (!customer) return '';
    const compName = page.props.company_name || 'VIZBILL INTERNET';
    const compPhone = page.props.company_phone || '088976397034';
    const invNum = getPsbInvoiceNumber(customer);
    const custCode = customer.customer_code || '-';
    const custName = customer.name || '-';
    const custPhone = customer.phone || '-';
    const custAddress = customer.address || '-';
    const pkgName = customer.package?.name || 'Paket Internet';
    const actDate = formatDateIndo(customer.activation_date || new Date().toISOString());
    const psbFee = formatRupiah(customer.installation_fee || 0);

    const feeNum = Number(customer.installation_fee || 0);
    const isFree = customer.psb_payment_status === 'free' || feeNum <= 0;
    const isUnpaid = !isFree && customer.psb_payment_status === 'unpaid';
    const isPaid = !isFree && !isUnpaid;

    let statusLine = '';
    let footerNote = '';

    if (isUnpaid) {
        const portalUrl = buildCompanyPortalUrl(page.props, customer.company_id, '/login?portal=customer');
        const banks = Array.isArray(props.paymentBanks) ? props.paymentBanks : [];
        const bankLines = banks.length > 0
            ? banks.map((b) => `🏦 *${String(b.bank_name || 'BANK').toUpperCase()}*: ${b.account_number || '-'}${b.account_name ? ` (a.n. ${b.account_name})` : ''}`).join('\n') + '\n'
            : '';

        statusLine = `⚠️ *Status Pembayaran*: BELUM LUNAS (MENUNGGAK)\n` +
            `💰 *Total Tagihan PSB*: ${psbFee}\n\n` +
            (bankLines
                ? `*Petunjuk Pembayaran Transfer:*\n${bankLines}Atau bayar tunai ke petugas teknisi resmi kami.\n\nSetelah transfer, silakan kirimkan bukti pembayaran ke WhatsApp ini.\n`
                : `Silakan selesaikan pembayaran melalui portal pelanggan atau bayar tunai ke petugas teknisi resmi kami.\n\n`) +
            `Portal Client Area: ${portalUrl}\n`;
        footerNote = `_Harap lakukan pelunasan biaya pasang baru tepat waktu._\n\n`;
    } else if (isFree) {
        statusLine = `🎁 *Status Pembayaran*: GRATIS (Promo Bebas Biaya Registrasi)\n`;
        footerNote = `_Layanan aktif dengan promo bebas biaya pasang baru._\n\n`;
    } else {
        const method = customer.psb_payment_method ? customer.psb_payment_method.toUpperCase() : 'TUNAI';
        statusLine = `✅ *Status Pembayaran*: LUNAS (Sudah Diterima via ${method})\n`;
        footerNote = `_Simpan pesan ini sebagai bukti pembayaran dan registrasi resmi pemasangan baru._\n\n`;
    }

    return `*INVOICE PEMASANGAN BARU (PSB)*\n` +
        `*${compName.toUpperCase()}*\n` +
        `----------------------------------------\n` +
        `Halo Bpk/Ibu *${custName}*,\n` +
        `Terima kasih telah mempercayakan kebutuhan internet Anda kepada kami. Layanan internet Anda telah *BERHASIL DIAKTIVASI* dan siap digunakan.\n\n` +
        `Berikut rincian Invoice Biaya Pasang Baru (PSB):\n` +
        `📄 *No. Invoice*: ${invNum}\n` +
        `🆔 *ID Pelanggan*: ${custCode}\n` +
        `👤 *Nama*: ${custName}\n` +
        `📞 *No. WhatsApp*: ${custPhone}\n` +
        `📍 *Alamat*: ${custAddress}\n` +
        `📦 *Paket Layanan*: ${pkgName}\n` +
        `📅 *Tanggal Aktivasi*: ${actDate}\n` +
        `💰 *Biaya Pasang Baru (PSB)*: ${psbFee}\n` +
        statusLine +
        `----------------------------------------\n` +
        footerNote +
        (compPhone ? `Bila ada kendala atau pertanyaan teknis, hubungi kami di *${compPhone}*.\n\n` : '') +
        `Salam,\n*${compName}*`;
}

function sendPsbWhatsApp() {
    if (!selectedPsbCustomer.value) return;
    const phone = cleanPhone(selectedPsbCustomer.value.phone);
    const text = generatePsbWhatsAppText(selectedPsbCustomer.value);
    const isMobile = typeof navigator !== 'undefined' && /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
    let url = '';
    if (phone) {
        url = isMobile 
            ? `https://wa.me/${phone}?text=${encodeURIComponent(text)}`
            : `https://web.whatsapp.com/send?phone=${phone}&text=${encodeURIComponent(text)}`;
    } else {
        url = `https://wa.me/?text=${encodeURIComponent(text)}`;
    }
    window.open(url, '_blank');
}

function copyPsbText() {
    if (!selectedPsbCustomer.value) return;
    const text = generatePsbWhatsAppText(selectedPsbCustomer.value);
    if (typeof navigator !== 'undefined' && navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(text).then(() => {
            copySuccess.value = true;
            setTimeout(() => { copySuccess.value = false; }, 2500);
        });
    } else {
        copySuccess.value = true;
        setTimeout(() => { copySuccess.value = false; }, 2500);
    }
}

// ================= PELUNASAN PSB MODAL STATE & ACTIONS =================
const showConfirmPsbModal = ref(false);
const confirmPsbCustomer = ref(null);
const psbPaymentForm = useForm({
    payment_method: 'cash',
    paid_at: new Date().toISOString().split('T')[0],
    notes: '',
});

function openConfirmPsbModal(customer) {
    if (!customer) return;
    confirmPsbCustomer.value = customer;
    psbPaymentForm.payment_method = 'cash';
    psbPaymentForm.paid_at = new Date().toISOString().split('T')[0];
    psbPaymentForm.notes = '';
    showConfirmPsbModal.value = true;
}

function submitConfirmPsb() {
    if (!confirmPsbCustomer.value) return;
    psbPaymentForm.post(`/customers/${confirmPsbCustomer.value.id}/confirm-psb-payment`, {
        preserveScroll: true,
        onSuccess: () => {
            showConfirmPsbModal.value = false;
            // Jika modal invoice PSB juga sedang terbuka, perbarui datanya real-time
            if (selectedPsbCustomer.value && selectedPsbCustomer.value.id === confirmPsbCustomer.value.id) {
                selectedPsbCustomer.value.psb_payment_status = 'paid';
                selectedPsbCustomer.value.psb_paid_at = psbPaymentForm.paid_at;
                selectedPsbCustomer.value.psb_payment_method = psbPaymentForm.payment_method;
            }
        }
    });
}

// Delete Logic
const showDeleteModal = ref(false);
const deleteCustomer = ref(null);
const isDeleting = ref(false);

function confirmDelete(customer) {
    deleteCustomer.value = customer;
    showDeleteModal.value = true;
}

function executeDelete() {
    isDeleting.value = true;
    router.post(`/customers/${deleteCustomer.value.id}/delete`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            showDeleteModal.value = false;
            isDeleting.value = false;
        },
        onError: () => {
            isDeleting.value = false;
        }
    });
}
</script>
