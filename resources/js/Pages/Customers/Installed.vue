<template>
    <AppLayout :title="isPsbSurveyRequired ? 'Pelanggan Instalasi' : 'Pasang Teknisi (PSB)'" :subtitle="isPsbSurveyRequired ? 'Pelanggan yang sedang diinstalasi' : 'Penugasan teknisi lapangan & penyelesaian pasang sebelum aktivasi'">
        <div v-if="loadingAssignMaterials" role="status" class="mb-4 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 text-sm font-semibold text-blue-800">
            Memuat data material dan stok untuk jadwal instalasi...
        </div>
        <div v-if="materialLoadError" role="alert" class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            <span>Data material belum dapat dimuat. Jadwal belum dibuka; silakan coba lagi.</span>
            <button type="button" class="rounded-lg border border-red-300 bg-white px-3 py-1 font-bold" @click="openAssignModal(materialLoadCustomer)">Coba lagi</button>
            <button type="button" class="font-semibold underline" @click="materialLoadError = false">Tutup</button>
        </div>
        
        <!-- Panduan & SOP Penggunaan Fitur -->
        <PipelineGuideCard stage="installed" />
        
        <!-- Statistik Cards -->
        <div v-can="'customers_installed_card_stats'" :class="['ws-kpi-compact grid grid-cols-1 md:grid-cols-2 gap-3 mb-4', (isPsbSurveyRequired || (stats?.audit || 0) > 0) ? 'lg:grid-cols-4' : 'lg:grid-cols-3']">
            <StatCard 
                :title="isPsbSurveyRequired ? 'Jadwal Pasang' : '1. Pilih Teknisi'" 
                :value="stats?.jadwal_pasang || 0" 
                icon="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" 
                color="blue" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="filterState.tab = 'jadwal_pasang'; applyFilter()"
            />
            <StatCard 
                :title="isPsbSurveyRequired ? 'Laporan Pasang' : '2. Proses Teknisi'" 
                :value="stats?.laporan_pasang || 0" 
                icon="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" 
                color="amber" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="filterState.tab = 'laporan_pasang'; applyFilter()"
            />
            <StatCard 
                v-if="isPsbSurveyRequired || (stats?.audit || 0) > 0"
                title="Menunggu Audit" 
                :value="stats?.audit || 0" 
                icon="M15 12a3 3 0 11-6 0 3 3 0 016 0z" 
                color="purple" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="filterState.tab = 'audit'; applyFilter()"
            />
            <StatCard 
                :title="isPsbSurveyRequired ? 'Selesai Instalasi' : '3. Siap Aktivasi / Selesai'" 
                :value="stats?.selesai_instalasi || 0" 
                icon="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" 
                color="emerald" 
                class="cursor-pointer transition-all hover:scale-[1.01]"
                @click="filterState.tab = 'selesai_instalasi'; applyFilter()"
            />
        </div>

        <!-- Tabs Menu -->
        <div class="flex flex-wrap items-center gap-1.5 mb-4 bg-slate-100/80 p-1 rounded-xl border border-slate-200/70 overflow-x-auto shadow-2xs">
            <button 
                type="button"
                @click="filterState.tab = ''; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    (filterState.tab === '' || filterState.tab === 'dalam_proses') 
                        ? 'bg-white text-blue-700 shadow-xs ring-1 ring-blue-200' 
                        : 'text-slate-600 hover:text-slate-900 hover:bg-white/60'
                ]"
            >
                <span class="w-2 h-2 rounded-full bg-blue-600"></span>
                <span>Dalam Proses</span>
                <span v-if="stats?.dalam_proses !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', (filterState.tab === '' || filterState.tab === 'dalam_proses') ? 'bg-blue-100 text-blue-800 border border-blue-200' : 'bg-slate-200/70 text-slate-600']">{{ stats.dalam_proses }}</span>
            </button>
            <button 
                type="button"
                @click="filterState.tab = 'jadwal_pasang'; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'jadwal_pasang' 
                        ? 'bg-white text-blue-600 shadow-xs ring-1 ring-blue-200' 
                        : 'text-slate-600 hover:text-blue-600 hover:bg-white/60'
                ]"
            >
                <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                <span>Jadwal Pasang</span>
                <span v-if="stats?.jadwal_pasang !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'jadwal_pasang' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-slate-200/70 text-slate-600']">{{ stats.jadwal_pasang }}</span>
            </button>
            <button 
                type="button"
                @click="filterState.tab = 'laporan_pasang'; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'laporan_pasang' 
                        ? 'bg-white text-amber-600 shadow-xs ring-1 ring-amber-200' 
                        : 'text-slate-600 hover:text-amber-600 hover:bg-white/60'
                ]"
            >
                <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                <span>Laporan Pasang</span>
                <span v-if="stats?.laporan_pasang !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'laporan_pasang' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-slate-200/70 text-slate-600']">{{ stats.laporan_pasang }}</span>
            </button>
            <button 
                v-if="isPsbSurveyRequired || (stats?.audit || 0) > 0"
                type="button"
                @click="filterState.tab = 'audit'; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'audit' 
                        ? 'bg-white text-purple-600 shadow-xs ring-1 ring-purple-200' 
                        : 'text-slate-600 hover:text-purple-600 hover:bg-white/60'
                ]"
            >
                <span class="w-2 h-2 rounded-full bg-purple-500"></span>
                <span>Audit</span>
                <span v-if="stats?.audit !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'audit' ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-slate-200/70 text-slate-600']">{{ stats.audit }}</span>
            </button>
            <button 
                type="button"
                @click="filterState.tab = 'selesai_instalasi'; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'selesai_instalasi' 
                        ? 'bg-white text-emerald-600 shadow-xs ring-1 ring-emerald-200' 
                        : 'text-slate-600 hover:text-emerald-600 hover:bg-white/60'
                ]"
            >
                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                <span>{{ isPsbSurveyRequired ? 'Selesai Instalasi' : 'Siap Aktivasi / Selesai' }}</span>
                <span v-if="stats?.selesai_instalasi !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'selesai_instalasi' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-200/70 text-slate-600']">{{ stats.selesai_instalasi }}</span>
            </button>
            <button 
                v-if="canShowResellerTab"
                type="button"
                @click="filterState.tab = 'reseller'; applyFilter()" 
                :class="[
                    'px-4 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex-1 flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'reseller' 
                        ? 'bg-white text-amber-600 shadow-xs ring-1 ring-amber-300' 
                        : 'text-amber-700 hover:text-amber-800 hover:bg-white/60 font-semibold'
                ]"
            >
                <span class="w-2 h-2 rounded-full" :class="filterState.tab === 'reseller' ? 'bg-amber-500 animate-pulse' : 'bg-amber-400'"></span>
                <span>🎟️ Khusus Reseller Voucher</span>
                <span v-if="stats?.reseller !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'reseller' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-amber-100/80 text-amber-800']">{{ stats.reseller }}</span>
            </button>
            <button 
                type="button"
                @click="filterState.tab = 'semua'; applyFilter()" 
                :class="[
                    'px-3.5 py-2 rounded-xl text-xs font-bold transition-all duration-200 whitespace-nowrap flex items-center justify-center gap-2 cursor-pointer', 
                    filterState.tab === 'semua' 
                        ? 'bg-white text-slate-900 shadow-xs ring-1 ring-slate-300' 
                        : 'text-slate-500 hover:text-slate-900 hover:bg-white/60'
                ]"
                title="Tampilkan semua riwayat termasuk yang sudah selesai"
            >
                <span>Semua Riwayat</span>
                <span v-if="stats?.semua !== undefined" :class="['px-2 py-0.5 rounded-full text-[10px] font-bold', filterState.tab === 'semua' ? 'bg-slate-200 text-slate-900' : 'bg-slate-200/60 text-slate-500']">{{ stats.semua }}</span>
            </button>
        </div>

        <DataTable
            :columns="columns"
            :data="customers.data"
            :pagination="customers"
            searchPlaceholder="Cari pelanggan instalasi..."
            searchRoute="/customers/installed"
            :filters="filterState"
            :collapsibleFilters="true"
            selectable
            v-model:selected="selectedIds"
        >
            <template #filters>
                <form v-can="'customers_installed_filter'" @submit.prevent="applyFilter" class="flex flex-col md:flex-row md:items-center gap-2 md:gap-3 w-full">
                    <!-- Filter Teknisi -->
                    <select v-model="filterState.technician_id" @change="applyFilter" class="w-full md:w-auto px-3.5 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-2xs transition-all pr-8">
                        <option value="">Semua Teknisi</option>
                        <option v-for="tech in technicians" :key="tech.id" :value="tech.id">{{ tech.name }}</option>
                    </select>

                    <!-- Filter Area -->
                    <select v-model="filterState.area" @change="applyFilter" class="w-full md:w-auto px-3.5 py-2 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-2xs transition-all pr-8">
                        <option value="">Semua Area</option>
                        <option v-for="area in areas" :key="typeof area === 'object' && area !== null ? (area.name || area.id) : area" :value="typeof area === 'object' && area !== null ? (area.name || area.id) : area">
                            {{ typeof area === 'object' && area !== null ? area.name : area }}
                        </option>
                    </select>
                    
                    <div class="flex items-center gap-2 w-full md:w-auto">
                        <input type="date" v-model="filterState.date_from" @change="onDateFilterChange" @keydown.enter.prevent="applyFilter" class="w-full md:w-auto px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-2xs transition-all" title="Tanggal Dari">
                        <span class="text-xs text-slate-400 font-medium px-0.5">s/d</span>
                        <input type="date" v-model="filterState.date_to" @change="onDateFilterChange" @keydown.enter.prevent="applyFilter" class="w-full md:w-auto px-3 py-1.5 border border-slate-200 rounded-xl text-xs font-medium focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white shadow-2xs transition-all" title="Tanggal Sampai">
                    </div>

                    <div class="flex items-center gap-2 w-full md:w-auto mt-2 md:mt-0">
                        <button type="submit" class="w-full md:w-auto px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-semibold text-xs rounded-xl transition-all shadow-sm shadow-blue-200 cursor-pointer">
                            Terapkan
                        </button>
                        
                        <button type="button" @click="resetFilter" class="w-full md:w-auto px-3.5 py-2 bg-slate-100 text-slate-600 hover:bg-slate-200 font-semibold text-xs rounded-xl transition-all cursor-pointer">
                            Reset
                        </button>
                    </div>
                </form>
            </template>
            
            <template #actions>
                <div class="flex items-center gap-2">
                    <button v-if="selectedIds.length > 0" 
                        @click="openPrintModal" 
                        class="px-3.5 py-2 bg-indigo-50 text-indigo-600 hover:bg-indigo-100 font-semibold text-xs rounded-xl transition-colors border border-indigo-200 flex items-center gap-2 cursor-pointer shadow-2xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Print Card ({{ selectedIds.length }})</span>
                    </button>
                    <button v-if="canDelete && selectedIds.length > 0" 
                        @click="bulkDelete" 
                        class="px-3.5 py-2 bg-red-50 text-red-600 hover:bg-red-100 font-semibold text-xs rounded-xl transition-colors border border-red-200 flex items-center gap-2 cursor-pointer shadow-2xs">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        <span>Hapus Terpilih ({{ selectedIds.length }})</span>
                    </button>
                </div>
            </template>
            <template #row="{ row }">
                <!-- Aksi Pelanggan (Sebelum Nama Pelanggan) -->
                <td class="whitespace-nowrap">
                    <div class="flex items-center justify-start gap-1.5 whitespace-nowrap">
                        <button
                            v-if="getCustomerProgressStatus(row) === 'jadwal_pasang' && hasPermission('customers_installed_assign')"
                            type="button"
                            @click="openAssignModal(row)"
                            class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-xs font-bold shadow-2xs transition cursor-pointer"
                            title="Pilih Teknisi & Jadwal Pasang"
                        >
                            📅 Pilih Teknisi
                        </button>
                        <Link
                            v-else-if="getCustomerProgressStatus(row) === 'laporan_pasang' && hasPermission('customers_installed_report')"
                            :href="`/customers/${row.id}?source=instalasi`"
                            class="px-2.5 py-1.5 bg-amber-500 hover:bg-amber-600 text-white rounded-lg text-xs font-bold shadow-2xs transition cursor-pointer"
                            title="Isi Laporan Selesai Pasang"
                        >
                            📝 Laporan
                        </Link>
                        <Link
                            v-else-if="getCustomerProgressStatus(row) === 'menunggu_aktivasi' && hasPermission('customers_activation_activate', 'menu_customers_activation')"
                            :href="`/customers/activation?search=${encodeURIComponent(row.customer_code || row.name || '')}`"
                            class="px-2.5 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold shadow-2xs transition cursor-pointer"
                            title="Lanjut Aktivasi Layanan"
                        >
                            ⚡ Aktivasi
                        </Link>
                        <!-- Tombol Dropdown Menu Aksi -->
                        <button 
                            type="button" 
                            @click.stop="toggleDropdown($event, row)" 
                            class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white hover:bg-slate-50 text-slate-700 hover:text-slate-900 border border-slate-200 hover:border-slate-300 rounded-lg transition-all shadow-2xs hover:shadow-xs cursor-pointer text-xs font-semibold focus:outline-none"
                            :class="{ 'ring-2 ring-blue-500 bg-blue-50 text-blue-600 border-blue-300': activeDropdownRow?.id === row.id }"
                            title="Pilihan Aksi"
                        >
                            <span>Aksi</span>
                            <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200" :class="{ 'rotate-180 text-blue-600': activeDropdownRow?.id === row.id }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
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
                            <Link :href="`/customers/${row.id}?source=instalasi`" class="text-slate-900 font-bold hover:text-blue-600 transition-colors block text-xs md:text-sm">
                                {{ row.name }}
                            </Link>
                            <p class="text-[11px] text-slate-500 font-mono">{{ row.customer_code }}</p>
                            <div v-if="getAssignedTechnicians(row, 'installation') !== '-'" class="mt-1 flex items-center gap-1 text-[11px] text-blue-700 font-semibold bg-blue-50/80 px-2 py-0.5 rounded-md border border-blue-100 w-fit">
                                <svg class="w-3 h-3 text-blue-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                <span>Teknisi: {{ getAssignedTechnicians(row, 'installation') }}</span>
                            </div>
                            <div v-else-if="getCustomerProgressStatus(row) === 'jadwal_pasang'" class="mt-1 flex items-center gap-1 text-[11px] text-amber-700 font-semibold bg-amber-50/80 px-2 py-0.5 rounded-md border border-amber-200/70 w-fit">
                                <svg class="w-3 h-3 text-amber-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span>Belum Dijadwalkan</span>
                            </div>
                        </div>
                    </div>
                </td>
                <td>
                    <span v-if="row.service_status === 'free_home'" class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-700 border border-amber-200 rounded text-[10px] font-bold whitespace-nowrap">
                        <span>🏠</span> Free Home
                    </span>
                    <span v-else-if="row.service_status === 'gratis'" class="inline-flex items-center gap-1 px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded text-[10px] font-bold whitespace-nowrap">
                        <span>🎁</span> Gratis
                    </span>
                    <span v-else-if="row.is_reseller && !row.package" class="inline-flex items-center gap-1 px-2 py-0.5 bg-amber-50 text-amber-800 border border-amber-200 rounded text-[10px] font-bold whitespace-nowrap">
                        <span>🎟️</span> Reseller Voucher
                    </span>
                    <div v-else class="flex items-center gap-1 flex-wrap">
                        <span class="text-xs text-blue-600 font-bold whitespace-nowrap">{{ row.package?.name || '-' }}</span>
                        <span v-if="row.is_reseller && row.package" class="inline-flex items-center gap-0.5 px-1.5 py-0.5 bg-amber-100 text-amber-900 border border-amber-300 rounded text-[10px] font-bold whitespace-nowrap">
                            🎟️ + Reseller
                        </span>
                    </div>
                </td>
                <td>
                    <StatusBadge :status="getCustomerProgressStatus(row)" />
                </td>
                <td v-if="showInstallNetworkCols">
                    <span v-if="row.ont?.serial_number" class="text-xs font-mono font-semibold text-slate-800 bg-slate-100/80 px-2 py-0.5 rounded border border-slate-200/60 whitespace-nowrap">{{ row.ont.serial_number }}</span>
                    <span v-else class="text-xs text-slate-400">-</span>
                </td>
                <td v-if="showInstallNetworkCols">
                    <template v-if="row.ont?.odp">
                        <div class="text-xs space-y-0.5">
                            <p v-if="row.ont.odp.odc?.olt" class="text-[11px] text-slate-500 font-medium">{{ row.ont.odp.odc.olt.name }}</p>
                            <p class="text-xs text-slate-700 font-medium whitespace-nowrap">
                                <span v-if="row.ont.odp.odc" class="text-slate-400">→ {{ row.ont.odp.odc.name }} </span>
                                <span class="text-emerald-700 font-bold bg-emerald-50/80 px-1.5 py-0.5 rounded border border-emerald-200/60">→ {{ row.ont.odp.name }}</span>
                            </p>
                        </div>
                    </template>
                    <span v-else class="text-xs text-slate-400">-</span>
                </td>
                <td v-if="showInstallNetworkCols">
                    <div v-if="row.ont?.rx_power" class="space-y-0.5 whitespace-nowrap">
                        <span :class="signalClass(row.ont.rx_power)" class="text-sm font-mono font-bold block">
                            {{ row.ont.rx_power }} dBm
                        </span>
                        <div v-if="row.ont?.initial_rx_power && row.ont.initial_rx_power != row.ont.rx_power" class="text-[10px] text-slate-500 font-mono" title="Redaman acuan awal saat instalasi PSB">
                            Awal: {{ row.ont.initial_rx_power }} dBm
                        </div>
                        <div v-if="row.ont?.last_rx_ticket_ref" class="text-[9px] text-emerald-600 font-semibold" :title="'Diperbarui pasca penanganan gangguan tiket ' + row.ont.last_rx_ticket_ref">
                            ✓ {{ row.ont.last_rx_ticket_ref }}
                        </div>
                    </div>
                    <span v-else class="text-slate-400 text-xs">-</span>
                </td>
            </template>
        </DataTable>

        <!-- Action Dropdown Menu Floating -->
        <Teleport to="body">
            <div v-if="activeDropdownRow" class="fixed inset-0 z-[120]" @click="closeDropdown" @contextmenu.prevent="closeDropdown">
                <div 
                    :style="{ top: `${dropdownPos.top}px`, left: `${dropdownPos.left}px` }"
                    class="fixed w-64 bg-white/95 backdrop-blur-md rounded-2xl shadow-2xl border border-slate-200/80 py-1.5 z-[121] text-xs divide-y divide-slate-100 animate-fade-in-up"
                    @click.stop
                >
                    <!-- Header Info Pelanggan -->
                    <div class="px-3.5 py-2.5 bg-slate-50/90 -mt-1.5 rounded-t-2xl border-b border-slate-100 mb-1">
                        <div class="flex items-center gap-2.5">
                            <div :class="['w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold text-white shrink-0 shadow-2xs', getAvatarColor(activeDropdownRow.name)]">
                                {{ (activeDropdownRow.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900 truncate text-xs">{{ activeDropdownRow.name }}</div>
                                <div class="flex items-center gap-1.5 text-[10px] text-slate-500 font-mono mt-0.5">
                                    <span class="font-semibold text-slate-600">{{ activeDropdownRow.customer_code }}</span>
                                    <span>&bull;</span>
                                    <span class="truncate text-blue-600 font-medium">{{ activeDropdownRow.package?.name || (activeDropdownRow.service_status === 'gratis' ? 'Gratis' : (activeDropdownRow.service_status === 'free_home' ? 'Free Home' : '-')) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Grup 1: Alur Kerja & Tindakan Instalasi -->
                    <div class="py-1">
                        <!-- Jadwal Pasang / Ubah Jadwal -->
                        <button 
                            v-if="['jadwal_pasang', 'laporan_pasang'].includes(getCustomerProgressStatus(activeDropdownRow)) && hasPermission('customers_installed_assign')"
                            type="button"
                            @click="openAssignModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-blue-50/80 hover:text-blue-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 group-hover:bg-blue-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-blue-700">{{ getCustomerProgressStatus(activeDropdownRow) === 'laporan_pasang' ? 'Ubah Jadwal & Teknisi' : 'Jadwal Pasang' }}</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">{{ getCustomerProgressStatus(activeDropdownRow) === 'laporan_pasang' ? 'Ganti penugasan teknisi atau jadwal' : 'Pilih teknisi & jadwal instalasi' }}</p>
                            </div>
                        </button>

                        <!-- Input Laporan (Menunggu Laporan) -->
                        <Link 
                            v-if="getCustomerProgressStatus(activeDropdownRow) === 'laporan_pasang' && hasPermission('customers_installed_report')"
                            :href="`/customers/${activeDropdownRow.id}?source=instalasi`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-amber-50/80 hover:text-amber-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-amber-50 group-hover:bg-amber-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-amber-700">Input Laporan Pasang</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-amber-500 font-normal leading-tight">Input redaman & foto bukti instalasi</p>
                            </div>
                        </Link>

                        <!-- Review Audit (Selesai Pasang, Menunggu Audit) -->
                        <Link 
                            v-if="getCustomerProgressStatus(activeDropdownRow) === 'audit' && hasPermission('customers_installed_audit')"
                            :href="`/customers/${activeDropdownRow.id}?source=instalasi`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-blue-50/80 hover:text-blue-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 group-hover:bg-blue-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-blue-700">Audit Hasil Pemasangan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">Review redaman & foto instalasi</p>
                            </div>
                        </Link>

                        <!-- Aktivasi Layanan (Sudah Audit) -->
                        <Link 
                            v-if="getCustomerProgressStatus(activeDropdownRow) === 'menunggu_aktivasi'"
                            href="/customers/activation"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-amber-50/80 hover:text-amber-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-amber-50 group-hover:bg-amber-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-amber-700">Aktivasi Layanan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-amber-500 font-normal leading-tight">Buka menu aktivasi koneksi</p>
                            </div>
                        </Link>

                        <!-- WhatsApp Teknisi (HANYA KETIKA JADWAL PASANG) -->
                        <button 
                            v-if="['jadwal_pasang', 'laporan_pasang'].includes(getCustomerProgressStatus(activeDropdownRow)) && activeDropdownRow.technician_schedules?.length > 0 && hasPermission('customers_installed_whatsapp', 'customers_installed_assign', 'customers_btn_whatsapp')"
                            type="button"
                            @click="openTechnicianWaModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-emerald-50/80 hover:text-emerald-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-50 group-hover:bg-emerald-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.885-9.89 9.885m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.712 1.457h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.415z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-emerald-700">Kirim WA Teknisi</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-emerald-500 font-normal leading-tight">Kirim info jadwal & alamat ke WA teknisi</p>
                            </div>
                        </button>
                    </div>

                    <!-- Grup 2: Informasi Pelanggan -->
                    <div class="py-1">
                        <!-- Detail Instalasi -->
                        <button 
                            type="button"
                            @click="openDetailModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-slate-100 group-hover:bg-slate-200/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-slate-900">Detail Lengkap Instalasi</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-slate-500 font-normal leading-tight">Lihat foto ODP, ONT, redaman & teknisi</p>
                            </div>
                        </button>

                        <!-- Profil Pelanggan -->
                        <Link 
                            :href="`/customers/${activeDropdownRow.id}`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-slate-50 hover:text-slate-900 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-slate-100 group-hover:bg-slate-200/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-slate-900">Buka Profil Pelanggan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-slate-500 font-normal leading-tight">Ke halaman utama data pelanggan</p>
                            </div>
                        </Link>

                        <!-- Chat WhatsApp Pelanggan -->
                        <a 
                            v-if="activeDropdownRow.phone"
                            :href="`https://wa.me/${cleanPhoneNumber(activeDropdownRow.phone)}`" 
                            target="_blank"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-emerald-50/80 hover:text-emerald-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-50 group-hover:bg-emerald-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.885-9.89 9.885m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.712 1.457h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.415z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-emerald-700">Chat WhatsApp Pelanggan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-emerald-500 font-normal leading-tight">{{ activeDropdownRow.phone }}</p>
                            </div>
                        </a>

                        <!-- Syarat & Ketentuan (TTD Digital) -->
                        <button 
                            type="button"
                            @click="openTermsModal(activeDropdownRow)"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-indigo-50/80 hover:text-indigo-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-indigo-50 group-hover:bg-indigo-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-indigo-700">Syarat &amp; Ketentuan (TTD)</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-indigo-500 font-normal leading-tight">Form S&amp;K &amp; Tanda Tangan Digital HP</p>
                            </div>
                        </button>

                        <!-- Cetak Formulir & SPK -->
                        <a 
                            :href="`/customers/${activeDropdownRow.id}/print-booking`" 
                            target="_blank"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 hover:bg-purple-50/80 hover:text-purple-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-purple-50 group-hover:bg-purple-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-slate-800 group-hover:text-purple-700">Cetak Formulir & SPK</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-purple-500 font-normal leading-tight">Cetak form pasang baru & tanda terima</p>
                            </div>
                        </a>
                    </div>

                    <!-- Grup 3: Pembatalan & Hapus -->
                    <div v-if="canCancel || canDelete" class="py-1">
                        <!-- Batalkan Pemasangan -->
                        <button 
                            v-if="canCancel"
                            type="button"
                            @click="openCancelModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-rose-600 hover:bg-rose-50/80 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-rose-50 group-hover:bg-rose-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-rose-700">Batalkan Pemasangan</span>
                                <p class="text-[10px] text-rose-400 group-hover:text-rose-500 font-normal leading-tight">Keluarkan dari antrean instalasi</p>
                            </div>
                        </button>

                        <!-- Hapus Pelanggan -->
                        <button 
                            v-if="canDelete"
                            type="button"
                            @click="confirmDelete(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-red-600 hover:bg-red-50/80 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-red-50 group-hover:bg-red-100/80 flex items-center justify-center shrink-0 transition-colors">
                                <svg class="w-3.5 h-3.5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-semibold text-xs block text-red-700">Hapus Pelanggan</span>
                                <p class="text-[10px] text-red-400 group-hover:text-red-500 font-normal leading-tight">Hapus permanen dari sistem</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Detail Pelanggan (Instalasi — Executive Modern Bento) -->
        <Teleport to="body">
            <div v-if="showDetailModal && detailCustomer" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4">
                <div class="absolute inset-0 bg-slate-950/70 backdrop-blur-md cursor-pointer" @click="closeDetailModal"></div>
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200/80 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up">
                    <!-- Executive Dark Hero Header -->
                    <div class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-slate-900 to-emerald-950 px-5 sm:px-6 py-4 sm:py-5 shrink-0 border-b border-white/10">
                        <div class="pointer-events-none absolute -right-12 -top-12 w-44 h-44 rounded-full bg-emerald-500/20 blur-2xl"></div>
                        <div class="pointer-events-none absolute -left-10 -bottom-14 w-36 h-36 rounded-full bg-teal-500/15 blur-2xl"></div>
                        <div class="relative flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3.5 min-w-0">
                                <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-600 text-white font-black text-sm flex items-center justify-center shadow-lg shadow-emerald-950/50 ring-2 ring-white/15 shrink-0">
                                    {{ (detailCustomer.name || 'P').trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() }}
                                </div>
                                <div class="min-w-0">
                                    <div class="flex items-center flex-wrap gap-1.5 mb-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-extrabold uppercase tracking-wider bg-emerald-400/15 text-emerald-300 border border-emerald-400/25">
                                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                            Detail Instalasi Pelanggan
                                        </span>
                                        <span v-if="detailCustomer.customer_code" class="px-2 py-0.5 rounded-md text-[10px] font-mono font-bold bg-white/10 text-slate-200 border border-white/15">
                                            {{ detailCustomer.customer_code }}
                                        </span>
                                    </div>
                                    <h3 class="text-base sm:text-lg font-extrabold text-white truncate leading-tight">
                                        {{ detailCustomer.name }}
                                    </h3>
                                    <div class="flex items-center flex-wrap gap-x-3 gap-y-1 mt-1 text-[11px] text-slate-300/90">
                                        <span class="inline-flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <strong class="text-white">{{ detailCustomer.area || '-' }}</strong>
                                        </span>
                                        <span v-if="detailCustomer.ont?.rx_power" class="text-white/25">•</span>
                                        <span v-if="detailCustomer.ont?.rx_power" class="font-mono font-bold text-emerald-300">RX {{ detailCustomer.ont.rx_power }} dBm</span>
                                    </div>
                                </div>
                            </div>
                            <button @click="closeDetailModal" class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 text-slate-300 hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer" title="Tutup">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Bento Content -->
                    <div class="p-4 sm:p-5 space-y-3.5 overflow-y-auto flex-1 bg-slate-50/70 dark:bg-slate-950/60">
                        <!-- Row 1: Kontak & Paket -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 border border-slate-200/80 dark:border-slate-800 shadow-2xs flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1">Telepon / WhatsApp</p>
                                    <p class="text-sm font-bold font-mono text-slate-900 dark:text-white truncate">{{ detailCustomer.phone || '-' }}</p>
                                </div>
                                <a
                                    v-if="detailCustomer.phone"
                                    :href="`https://wa.me/${String(detailCustomer.phone).replace(/[^0-9]/g, '').replace(/^0/, '62')}`"
                                    target="_blank"
                                    class="shrink-0 inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30 transition-colors"
                                >
                                    <span>WA</span>
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                            </div>

                            <div class="bg-white dark:bg-slate-900 rounded-2xl p-3.5 border border-slate-200/80 dark:border-slate-800 shadow-2xs flex flex-col justify-center">
                                <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500 mb-1.5">Paket / Layanan</p>
                                <div>
                                    <span v-if="detailCustomer.service_status === 'free_home'" class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 rounded-lg border border-amber-200 dark:border-amber-500/30 text-xs font-extrabold">
                                        <span>🏠</span> Free Home
                                    </span>
                                    <span v-else-if="detailCustomer.service_status === 'gratis'" class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 rounded-lg border border-emerald-200 dark:border-emerald-500/30 text-xs font-extrabold">
                                        <span>🎁</span> Gratis
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1.5 px-2.5 py-1 bg-violet-50 dark:bg-violet-500/15 text-violet-700 dark:text-violet-300 rounded-lg border border-violet-200/90 dark:border-violet-500/30 text-xs font-extrabold">
                                        <span class="w-1.5 h-1.5 rounded-full bg-violet-500"></span>
                                        {{ detailCustomer.package?.name || 'Belum dipilih' }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Alamat & Koordinat -->
                        <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-2xs space-y-3">
                            <div class="flex items-start gap-2.5">
                                <div class="w-8 h-8 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/20 flex items-center justify-center shrink-0 mt-0.5">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 dark:text-slate-500">Alamat Lengkap</p>
                                    <p class="text-xs sm:text-sm font-medium text-slate-700 dark:text-slate-200 leading-relaxed mt-0.5">{{ detailCustomer.address || '-' }}</p>
                                </div>
                            </div>

                            <div v-if="detailCustomer.latitude || detailCustomer.longitude" class="pt-2.5 border-t border-slate-100 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-1.5 font-mono text-[11px]">
                                    <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700">Lat {{ detailCustomer.latitude || '-' }}</span>
                                    <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700">Lng {{ detailCustomer.longitude || '-' }}</span>
                                </div>
                                <a v-if="detailCustomer.latitude && detailCustomer.longitude" :href="`https://www.google.com/maps?q=${detailCustomer.latitude},${detailCustomer.longitude}`" target="_blank" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-bold bg-rose-50 hover:bg-rose-100 dark:bg-rose-500/15 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30 transition-colors">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    Buka Lokasi di Maps
                                </a>
                            </div>
                        </div>

                        <!-- Row 3: Data Instalasi & Jaringan -->
                        <div class="bg-white dark:bg-slate-900 rounded-2xl p-4 border border-slate-200/80 dark:border-slate-800 shadow-2xs space-y-3.5">
                            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200 flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                Data Instalasi &amp; Jaringan
                            </h4>

                            <div v-if="detailCustomer.ont" class="space-y-3.5">
                                <!-- Info Penugasan Pasang -->
                                <div class="rounded-xl p-3.5 bg-indigo-50/70 dark:bg-indigo-500/10 border border-indigo-200/70 dark:border-indigo-500/25 border-l-[3px] border-l-indigo-500 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <div>
                                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Teknisi Pasang</p>
                                        <p class="text-xs font-bold text-slate-900 dark:text-white mt-0.5">{{ getAssignedTechnicians(detailCustomer, 'installation') }}</p>
                                    </div>
                                    <div>
                                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">Tanggal Pasang</p>
                                        <p class="text-xs font-bold text-slate-900 dark:text-white mt-0.5">
                                            {{ formatDate(detailCustomer.technician_schedules?.find(s => s.type === 'installation')?.scheduled_date) }}
                                            <span v-if="detailCustomer.technician_schedules?.find(s => s.type === 'installation')?.scheduled_time" class="font-mono text-[11px] text-indigo-600 dark:text-indigo-300 ml-1">
                                                ({{ String(detailCustomer.technician_schedules.find(s => s.type === 'installation').scheduled_time).substring(0, 5) }} WIB)
                                            </span>
                                        </p>
                                    </div>
                                </div>

                                <!-- Catatan Tambahan Penugasan -->
                                <div v-if="installationNotes" class="rounded-xl p-3 bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/70 dark:border-sky-500/25 border-l-[3px] border-l-sky-500 flex items-start gap-2.5">
                                    <svg class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <div>
                                        <p class="text-[10px] font-extrabold uppercase tracking-wider text-sky-800 dark:text-sky-300 mb-0.5">Catatan Penugasan</p>
                                        <p class="text-xs text-slate-700 dark:text-slate-300 whitespace-pre-line">{{ installationNotes }}</p>
                                    </div>
                                </div>

                                <!-- Kebutuhan Material -->
                                <div v-if="hardwareItems.length > 0" class="rounded-xl p-3.5 bg-amber-50/70 dark:bg-amber-500/10 border border-amber-200/70 dark:border-amber-500/25 space-y-2">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-amber-800 dark:text-amber-300">Material Terpasang ({{ hardwareItems.length }})</p>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div v-for="item in hardwareItems" :key="item.id" class="bg-white dark:bg-slate-900 px-3 py-2 rounded-xl border border-amber-200/80 dark:border-slate-700 flex items-center justify-between gap-2">
                                            <div class="min-w-0">
                                                <span class="text-[10px] text-slate-400 font-semibold block truncate">{{ item.type }}</span>
                                                <span class="text-xs font-bold text-slate-900 dark:text-white truncate block">{{ item.name }}</span>
                                            </div>
                                            <span class="shrink-0 text-[10px] font-extrabold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 px-2 py-0.5 rounded-md border border-emerald-200/80 dark:border-emerald-500/30">
                                                ✓ Pasang
                                            </span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Telemetry Grid Optik & Perangkat -->
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Waktu Mulai</p>
                                        <p class="text-xs font-bold font-mono text-slate-900 dark:text-white mt-0.5 truncate">{{ detailCustomer.ont?.start_time || '-' }}</p>
                                    </div>
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Waktu Selesai</p>
                                        <p class="text-xs font-bold font-mono text-slate-900 dark:text-white mt-0.5 truncate">{{ detailCustomer.ont?.end_time || '-' }}</p>
                                    </div>
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Redaman Kini</p>
                                        <p class="text-xs font-black font-mono mt-0.5" :class="signalClass(detailCustomer.ont?.rx_power)">
                                            {{ detailCustomer.ont?.rx_power ? `${detailCustomer.ont.rx_power} dBm` : '-' }}
                                        </p>
                                    </div>
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Port ODP</p>
                                        <p class="text-xs font-bold font-mono text-slate-900 dark:text-white mt-0.5">Port {{ detailCustomer.ont?.port_number || '-' }}</p>
                                    </div>
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">VLAN Layanan</p>
                                        <p class="text-xs font-extrabold font-mono text-indigo-700 dark:text-indigo-300 mt-0.5">
                                            {{ detailCustomer.ont?.vlan_id ? 'VLAN ' + detailCustomer.ont.vlan_id : (detailCustomer.ont?.hotspot_vlan_id ? 'HS ' + detailCustomer.ont.hotspot_vlan_id : '-') }}
                                        </p>
                                    </div>
                                    <div class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70 col-span-2 sm:col-span-2">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Serial Number (Auto)</p>
                                        <p class="text-xs font-bold font-mono text-slate-900 dark:text-white mt-0.5 truncate">{{ detailCustomer.ont?.serial_number || '-' }}</p>
                                    </div>
                                    <div v-if="detailCustomer.ont?.initial_rx_power" class="rounded-xl p-2.5 bg-slate-50/90 dark:bg-slate-800/60 border border-slate-200/70 dark:border-slate-700/70">
                                        <p class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Redaman Awal</p>
                                        <p class="text-xs font-bold font-mono text-sky-700 dark:text-sky-300 mt-0.5">{{ detailCustomer.ont.initial_rx_power }} dBm</p>
                                    </div>
                                    <div v-if="detailCustomer.ont?.last_rx_ticket_ref" class="rounded-xl p-2.5 bg-emerald-50/70 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-500/25 col-span-2 sm:col-span-4 flex items-center justify-between">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Update Pasca Gangguan</span>
                                        <span class="text-xs font-extrabold font-mono text-emerald-700 dark:text-emerald-300">Tiket {{ detailCustomer.ont.last_rx_ticket_ref }}</span>
                                    </div>
                                </div>

                                <!-- Hasil Dokumentasi Lapangan -->
                                <div v-if="detailCustomer.ont?.photo_odp || detailCustomer.ont?.photo_installation || detailCustomer.ont?.photo_ont || detailCustomer.ont?.photo_customer || detailCustomer.ont?.photo_redaman" class="pt-3 border-t border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2.5">Hasil Dokumentasi Lapangan</p>
                                    <div class="flex gap-2.5 overflow-x-auto pb-1.5">
                                        <a v-if="detailCustomer.ont?.photo_odp" :href="`/storage/${detailCustomer.ont.photo_odp}`" target="_blank" class="shrink-0 group relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 block">
                                            <img :src="`/storage/${detailCustomer.ont.photo_odp}`" class="h-24 w-24 object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-x-0 bottom-0 bg-slate-950/70 py-1 px-1.5 text-[10px] font-bold text-center text-white truncate">Foto ODP</div>
                                        </a>
                                        <a v-if="detailCustomer.ont?.photo_installation" :href="`/storage/${detailCustomer.ont.photo_installation}`" target="_blank" class="shrink-0 group relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 block">
                                            <img :src="`/storage/${detailCustomer.ont.photo_installation}`" class="h-24 w-24 object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-x-0 bottom-0 bg-slate-950/70 py-1 px-1.5 text-[10px] font-bold text-center text-white truncate">Foto Instalasi</div>
                                        </a>
                                        <a v-if="detailCustomer.ont?.photo_ont" :href="`/storage/${detailCustomer.ont.photo_ont}`" target="_blank" class="shrink-0 group relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 block">
                                            <img :src="`/storage/${detailCustomer.ont.photo_ont}`" class="h-24 w-24 object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-x-0 bottom-0 bg-slate-950/70 py-1 px-1.5 text-[10px] font-bold text-center text-white truncate">Foto ONT</div>
                                        </a>
                                        <a v-if="detailCustomer.ont?.photo_customer" :href="`/storage/${detailCustomer.ont.photo_customer}`" target="_blank" class="shrink-0 group relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 block">
                                            <img :src="`/storage/${detailCustomer.ont.photo_customer}`" class="h-24 w-24 object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-x-0 bottom-0 bg-slate-950/70 py-1 px-1.5 text-[10px] font-bold text-center text-white truncate">Foto Selfie</div>
                                        </a>
                                        <a v-if="detailCustomer.ont?.photo_redaman" :href="`/storage/${detailCustomer.ont.photo_redaman}`" target="_blank" class="shrink-0 group relative rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 block">
                                            <img :src="`/storage/${detailCustomer.ont.photo_redaman}`" class="h-24 w-24 object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-x-0 bottom-0 bg-slate-950/70 py-1 px-1.5 text-[10px] font-bold text-center text-white truncate">Foto Redaman</div>
                                        </a>
                                    </div>
                                </div>

                                <!-- Dokumentasi Foto Instalasi (Legacy) -->
                                <div v-if="detailCustomer.ont.photos && detailCustomer.ont.photos.length > 0 && !detailCustomer.ont.photo_odp" class="pt-3 border-t border-slate-100 dark:border-slate-800">
                                    <p class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-2.5">Dokumentasi Laporan (Lama)</p>
                                    <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                        <div v-for="(photo, idx) in detailCustomer.ont.photos" :key="idx" class="relative group rounded-xl overflow-hidden border border-slate-200 dark:border-slate-700 shadow-2xs bg-slate-100 dark:bg-slate-800 aspect-square">
                                            <img :src="`/storage/${photo.path}`" :alt="photo.label" class="w-full h-full object-cover transition-transform duration-300 group-hover:scale-105" />
                                            <div class="absolute inset-0 bg-slate-950/65 opacity-0 group-hover:opacity-100 transition-opacity flex flex-col justify-between p-2">
                                                <p class="text-[11px] text-white font-bold truncate drop-shadow">{{ photo.label }}</p>
                                                <div class="flex gap-1.5">
                                                    <a :href="`/storage/${photo.path}`" target="_blank" class="flex-1 bg-white/20 hover:bg-white/35 text-white rounded-lg p-1.5 flex justify-center items-center backdrop-blur-sm transition-colors" title="Lihat Penuh">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                    </a>
                                                    <a :href="`/storage/${photo.path}`" download class="flex-1 bg-sky-500/85 hover:bg-sky-500 text-white rounded-lg p-1.5 flex justify-center items-center backdrop-blur-sm transition-colors" title="Download">
                                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                                    </a>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div v-else-if="detailCustomer.technician_schedules?.filter(s => s.type === 'installation').length" class="rounded-xl p-3.5 bg-sky-50/80 dark:bg-sky-500/10 border border-sky-200/80 dark:border-sky-500/25 border-l-[3px] border-l-sky-500">
                                <div class="flex gap-3 items-start">
                                    <div class="w-8 h-8 rounded-xl bg-sky-100 dark:bg-sky-500/20 text-sky-600 dark:text-sky-300 flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div class="min-w-0 text-xs space-y-0.5">
                                        <h5 class="font-extrabold text-slate-900 dark:text-white">Telah Dijadwalkan (Belum Ada Laporan)</h5>
                                        <p class="text-slate-600 dark:text-slate-300">Teknisi: <strong class="text-slate-900 dark:text-white">{{ getAssignedTechnicians(detailCustomer, 'installation') }}</strong></p>
                                        <p class="text-slate-600 dark:text-slate-300">Waktu: <strong class="font-mono text-slate-900 dark:text-white">{{ formatDate(detailCustomer.technician_schedules.find(s => s.type === 'installation')?.scheduled_date) }} ({{ String(detailCustomer.technician_schedules.find(s => s.type === 'installation')?.scheduled_time || '10:00').substring(0, 5) }} WIB)</strong></p>
                                    </div>
                                </div>
                            </div>

                            <div v-else class="text-xs text-slate-400 italic p-4 bg-slate-50/70 dark:bg-slate-800/40 border border-dashed border-slate-200 dark:border-slate-700 rounded-xl text-center">
                                Belum ada data instalasi.
                            </div>
                        </div>
                    </div>

                    <!-- Sticky Executive Footer -->
                    <div class="bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800 px-4 sm:px-5 py-3.5 flex justify-end items-center shrink-0">
                        <button @click="closeDetailModal" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 dark:bg-slate-800 dark:hover:bg-slate-700 text-white rounded-xl text-xs font-bold transition-colors cursor-pointer">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Assign Jadwal Pasang -->
        <div v-if="showAssignModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div class="bg-white border border-gray-200 rounded-2xl shadow-xl w-full max-w-md flex flex-col max-h-[calc(100vh-2rem)] overflow-hidden animate-fade-in-up">
                <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-slate-50 to-white shrink-0">
                    <h3 class="text-lg font-bold text-slate-800 flex items-center gap-2">
                        <svg class="w-5 h-5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                        {{ isEditingSchedule ? 'Ubah Jadwal & Teknisi' : 'Jadwal Pasang Baru' }}
                    </h3>
                    <button @click="showAssignModal = false" class="text-gray-400 hover:text-gray-700 bg-white hover:bg-gray-100 p-1.5 rounded-lg border border-transparent hover:border-gray-200 transition-all">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                
                <!-- Informasi Hasil Survey -->
                <div class="bg-blue-50/50 px-5 py-3 border-b border-blue-100/50 flex flex-col gap-1.5 text-sm shrink-0">
                    <div class="flex justify-between items-center">
                        <span class="text-slate-500 font-medium text-xs">Pelanggan</span>
                        <span class="font-bold text-slate-800">{{ activeCustomer?.name }}</span>
                    </div>
                    <div v-if="isPsbSurveyRequired || activeCustomer?.surveys?.length" class="flex justify-between items-center">
                        <span class="text-slate-500 font-medium text-xs">ODP & Jarak Kabel</span>
                        <span class="font-semibold text-slate-700 text-right">
                            {{ activeCustomer?.surveys?.[0]?.odp?.name || 'Tidak diketahui' }} 
                            <span class="text-xs font-normal text-slate-400 mx-1">•</span> 
                            {{ activeCustomer?.surveys?.[0]?.distance_meters ? activeCustomer.surveys[0].distance_meters + ' m' : '-' }}
                        </span>
                    </div>
                    <div class="flex justify-between items-center">
                        <span class="text-slate-500 font-medium text-xs">Paket Internet</span>
                        <span class="font-semibold text-indigo-600 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-100/50">{{ activeCustomer?.package?.name || '-' }}</span>
                    </div>
                </div>
                <form @submit.prevent="submitAssign" class="flex flex-col min-h-0">
                    <div class="p-5 space-y-4 overflow-y-auto">
                        <div v-if="Object.keys(assignForm.errors).length > 0" class="bg-red-50 text-red-600 p-3 rounded-lg text-sm mb-4 border border-red-200">
                            <strong>Gagal menyimpan:</strong> Terdapat data yang tidak valid. Silakan periksa kembali isian Anda.
                            <ul class="list-disc ml-5 mt-1">
                                <li v-for="(error, field) in assignForm.errors" :key="field">{{ error }}</li>
                            </ul>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-2">Pilih Teknisi</label>
                            
                            <!-- Invisible Backdrop for dropdown -->
                            <div v-if="showTechDropdown" @click="showTechDropdown = false" class="fixed inset-0 z-[55]"></div>
                            
                            <div class="relative z-[60]">
                                <button type="button" @click="showTechDropdown = !showTechDropdown" class="w-full bg-white border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-left text-slate-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-sm transition-all flex justify-between items-center h-auto min-h-[44px]">
                                    <span class="truncate pr-4 leading-tight">
                                        {{ assignForm.technician_ids.length > 0 
                                            ? assignForm.technician_ids.map(id => technicians.find(t => t.id === id)?.name).join(', ') 
                                            : '-- Pilih Teknisi --' 
                                        }}
                                    </span>
                                    <svg class="w-4 h-4 text-gray-400 shrink-0" :class="{'rotate-180': showTechDropdown}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"></path></svg>
                                </button>
                                <div v-if="assignForm.errors.technician_ids" class="text-red-500 text-xs mt-1">{{ assignForm.errors.technician_ids }}</div>
                                
                                <div v-if="showTechDropdown" class="absolute z-10 w-full mt-1.5 bg-white border border-gray-200 rounded-xl shadow-xl max-h-48 overflow-y-auto py-1">
                                    <label v-for="tech in technicians" :key="tech.id" class="flex items-center justify-between cursor-pointer px-4 py-2.5 hover:bg-slate-50 transition-colors border-b border-gray-50 last:border-0">
                                        <div class="flex items-center gap-3">
                                            <input type="checkbox" :value="tech.id" v-model="assignForm.technician_ids" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 w-4 h-4">
                                            <span class="text-sm font-medium text-slate-700">{{ tech.name }}</span>
                                        </div>
                                        <span class="text-xs text-slate-400 font-normal">({{ tech.role || 'Karyawan' }})</span>
                                    </label>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1.5 flex items-center gap-1">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                    Anda dapat memilih lebih dari satu teknisi/karyawan (tidak dibatasi area)
                                </p>
                                <p v-if="isFeeInstallationEnabled && assignForm.technician_ids.length > 0" class="text-[11px] text-emerald-700 font-semibold mt-1.5 flex items-center gap-1.5 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200">
                                    <span>⚡</span>
                                    <span>Insentif Pasang: Masing-masing dari <b>{{ assignForm.technician_ids.length }} teknisi</b> mendapatkan insentif penuh<template v-if="canViewNominal"> (Rp 35.000 / orang)</template>.</span>
                                </p>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1.5">Tanggal Pasang</label>
                                <input v-model="assignForm.scheduled_date" type="date" class="w-full bg-white border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-sm transition-all" required />
                                <div v-if="assignForm.errors.scheduled_date" class="text-red-500 text-xs mt-1">{{ assignForm.errors.scheduled_date }}</div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1.5">Waktu (Jam)</label>
                                <input v-model="assignForm.scheduled_time" type="time" class="w-full bg-white border border-gray-200 rounded-xl px-4 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 shadow-sm transition-all" required />
                                <div v-if="assignForm.errors.scheduled_time" class="text-red-500 text-xs mt-1">{{ assignForm.errors.scheduled_time }}</div>
                            </div>
                        </div>
                        <div v-if="showAssignOntBox || isMaterialTrackingEnabled" class="space-y-5">
                            <!-- Data ONT Section -->
                            <div v-if="showAssignOntBox" class="bg-white border border-gray-100 rounded-xl p-4 shadow-sm">
                                <div class="flex items-center justify-between mb-3">
                                    <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Data ONT</label>
                                    <button type="button" @click="assignForm.ont_models.push('')" :disabled="filteredOnts.length <= assignForm.ont_models.length" class="text-blue-600 hover:text-blue-700 hover:bg-blue-50 p-1.5 rounded-md focus:outline-none transition-colors border border-transparent hover:border-blue-200 text-xs font-medium flex items-center gap-1 disabled:opacity-50 disabled:cursor-not-allowed" title="Tambah ONT">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                        Tambah
                                    </button>
                                </div>
                                <div class="space-y-3">
                                    <div v-for="(ont, index) in assignForm.ont_models" :key="'ont-'+index" class="group relative">
                                        <div class="flex gap-2 items-center">
                                            <select v-model="assignForm.ont_models[index]" :disabled="filteredOnts.length === 0" class="w-full bg-slate-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 shadow-sm transition-all truncate hover:bg-white disabled:bg-gray-100 disabled:text-gray-400">
                                                <option value="" v-if="filteredOnts.length > 0">-- Pilih ONT --</option>
                                                <option value="" v-else>-- Stok ONT Kosong --</option>
                                                <option v-for="ontOption in filteredOnts" :key="ontOption.id" :value="ontOption.id">
                                                    {{ ontOption.brand }} {{ ontOption.model || '' }} - SN: {{ ontOption.serial_number }}{{ activeCustomer?.ont?.id == ontOption.id ? ' (Terpasang Saat Ini)' : '' }}
                                                </option>
                                            </select>
                                            <button v-if="assignForm.ont_models.length > 1" type="button" @click="assignForm.ont_models.splice(index, 1)" class="text-red-400 hover:text-red-600 hover:bg-red-50 p-2 rounded-lg transition-all focus:outline-none shrink-0" title="Hapus">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"/></svg>
                                            </button>
                                        </div>
                                        <div v-if="assignForm.ont_models[index] && getSelectedOntDetails(assignForm.ont_models[index])" class="mt-2.5 bg-indigo-50/70 p-3 rounded-lg border border-indigo-100 text-xs text-slate-700 space-y-1.5 shadow-inner">
                                            <div class="flex justify-between"><span class="text-slate-500">Merek:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).brand }}</span></div>
                                            <div class="flex justify-between"><span class="text-slate-500">Model:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).model || '-' }}</span></div>
                                            <div class="flex justify-between"><span class="text-slate-500">SN:</span> <span class="font-mono font-bold text-indigo-700 bg-indigo-100/50 px-1 rounded">{{ getSelectedOntDetails(assignForm.ont_models[index]).serial_number }}</span></div>
                                            <div class="flex justify-between"><span class="text-slate-500">VLAN:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).vlan_id || '-' }}</span></div>
                                            <div class="flex justify-between"><span class="text-slate-500">ID ONU:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).ont_id || '-' }}</span></div>
                                            
                                            <template v-if="getSelectedOntDetails(assignForm.ont_models[index]).access_mode?.toLowerCase() !== 'hotspot' && (getSelectedOntDetails(assignForm.ont_models[index]).pppoe_user || getSelectedOntDetails(assignForm.ont_models[index]).access_mode === 'PPPoE' || activeCustomer?.package?.name?.toLowerCase().includes('pppoe'))">
                                                <div class="my-1.5 border-t border-indigo-200/60"></div>
                                                <div class="flex justify-between"><span class="text-slate-500">Akun PPPoE:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).pppoe_user || '-' }}</span></div>
                                                <div class="flex justify-between"><span class="text-slate-500">Pass PPPoE:</span> <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).pppoe_password || '-' }}</span></div>
                                            </template>
                                            
                                            <template v-else-if="getSelectedOntDetails(assignForm.ont_models[index]).access_mode?.toLowerCase() === 'hotspot'">
                                                <div class="my-1.5 border-t border-indigo-200/60"></div>
                                                <div class="flex justify-between items-center text-[11px] text-purple-700 bg-purple-50/80 p-1.5 rounded border border-purple-100">
                                                    <span class="font-semibold">Mode Hotspot:</span>
                                                    <span class="italic text-purple-600">Akun diset saat aktivasi</span>
                                                </div>
                                            </template>
                                            
                                            <template v-if="getSelectedOntDetails(assignForm.ont_models[index]).free_hotspot || getSelectedOntDetails(assignForm.ont_models[index]).hotspot_user">
                                                <div class="my-1.5 border-t border-indigo-200/60"></div>
                                                <div class="flex justify-between items-center mb-1">
                                                    <span class="text-slate-500">Mode Akses:</span> 
                                                    <span class="font-bold text-[9px] bg-orange-100 text-orange-600 px-1.5 py-0.5 rounded border border-orange-200 uppercase tracking-wider">Dual Mode (Hotspot)</span>
                                                </div>
                                                <div class="flex justify-between items-center mb-1" v-if="getSelectedOntDetails(assignForm.ont_models[index]).hotspot_vlan_id">
                                                    <span class="text-slate-500">VLAN Hotspot:</span> 
                                                    <span class="font-semibold">{{ getSelectedOntDetails(assignForm.ont_models[index]).hotspot_vlan_id }}</span>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Material Section -->
                            <div v-if="isMaterialTrackingEnabled" class="bg-white border border-gray-100 rounded-xl p-4 shadow-sm">
                                <div class="flex items-center justify-between mb-3">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Material dari Inventory Gudang</label>
                                        <span class="text-[11px] text-gray-500">Ambil material dari persediaan inventory gudang & area pelanggan</span>
                                    </div>
                                    <button type="button" @click="assignForm.material_items.push({id: '', name: '', qty: 1, unit: '', trx_number: '', material_id: ''})" class="text-blue-600 hover:text-blue-700 hover:bg-blue-50 p-1.5 rounded-md focus:outline-none transition-colors border border-transparent hover:border-blue-200 text-xs font-medium flex items-center gap-1" title="Tambah Material dari Gudang">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                        + Tambah Material Gudang
                                    </button>
                                </div>
                                <div class="space-y-3">
                                    <div v-for="(mItem, index) in assignForm.material_items" :key="'mat-'+index" class="flex gap-2 items-center group">
                                        <select v-model="assignForm.material_items[index].id" @change="updateMaterialItemDetails(index)" class="flex-1 bg-slate-50 border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 shadow-sm transition-all hover:bg-white min-w-0">
                                            <option value="">-- Pilih Material dari Inventory Gudang --</option>
                                            <option v-if="mItem.id && !availableMaterialItems.some(i => String(i.unique_key) === String(mItem.id))" :value="mItem.id" disabled class="text-red-500 bg-red-50 font-medium">
                                                ⚠️ {{ mItem.name }} — Alokasi Sebelumnya (Stok Gudang Kosong / 0)
                                            </option>
                                            <option v-for="item in availableMaterialItems" :key="item.unique_key" :value="item.unique_key">
                                                {{ item.name }} — Stok Gudang: {{ item.area_stock }} {{ item.unit }} {{ item.trx_number ? '(PO: ' + item.trx_number + ')' : '' }}
                                            </option>
                                        </select>
                                        <div class="flex items-center gap-1.5 shrink-0" v-if="assignForm.material_items[index].id">
                                            <input v-model="assignForm.material_items[index].qty" @input="validateMaterialQty(index)" type="number" step="0.01" min="0" class="w-20 px-2 py-2.5 text-sm border border-gray-300 rounded-lg focus:ring-blue-500 text-center font-semibold text-blue-700 bg-blue-50/50" placeholder="Qty">
                                            <span class="text-xs font-medium text-gray-500 w-12 truncate">{{ assignForm.material_items[index].unit }}</span>
                                        </div>
                                        <button type="button" @click="assignForm.material_items.splice(index, 1)" class="text-red-400 hover:text-red-600 hover:bg-red-50 p-2 rounded-lg transition-all focus:outline-none shrink-0" title="Hapus">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 12H4"/></svg>
                                        </button>
                                    </div>
                                    <div v-if="assignForm.material_items.length === 0" class="text-xs text-gray-400 italic text-center py-2">
                                        Belum ada material yang ditambahkan dari gudang
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-600 uppercase tracking-wider mb-1.5">Catatan (Opsional)</label>
                            <textarea v-model="assignForm.notes" rows="2" class="w-full bg-white border border-gray-200 rounded-xl px-4 py-3 text-sm text-slate-700 focus:ring-2 focus:ring-blue-500 shadow-sm transition-all resize-none"></textarea>
                        </div>

                        <!-- Opsi Kirim WhatsApp Otomatis ke Teknisi -->
                        <div class="bg-emerald-50/70 border border-emerald-200/80 rounded-xl p-3.5 flex items-center justify-between">
                            <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                <input type="checkbox" v-model="assignForm.send_wa" class="w-4 h-4 text-emerald-600 rounded border-gray-300 focus:ring-emerald-500">
                                <div>
                                    <span class="text-xs font-bold text-emerald-950 block">Kirim Notifikasi WhatsApp ke Teknisi</span>
                                    <span class="text-[11px] text-emerald-700">Kirim rincian jadwal, alamat pelanggan, ODP & bahan ke WA teknisi</span>
                                </div>
                            </label>
                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 border border-emerald-200">
                                WA Otomatis
                            </span>
                        </div>
                    </div>
                    <div class="p-5 bg-slate-50 border-t border-gray-200 flex justify-end gap-3 rounded-b-2xl shrink-0">
                        <button type="button" @click="showAssignModal = false" class="px-5 py-2.5 text-sm font-semibold text-slate-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 hover:text-slate-900 transition-all shadow-sm">Batal</button>
                        <button type="submit" :disabled="assignForm.processing" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-sm font-semibold transition-all shadow-md focus:ring-2 focus:ring-blue-500 focus:ring-offset-2 flex items-center gap-2">
                            <svg v-if="assignForm.processing" class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            {{ assignForm.processing ? 'Menyimpan...' : (isEditingSchedule ? 'Simpan Perubahan' : 'Tugaskan') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Activation Modal -->
        <div v-if="showActivationModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 backdrop-blur-sm p-4">
            <div class="bg-white border border-gray-200 rounded-2xl shadow-xl w-full max-w-lg max-h-[90vh] overflow-y-auto overflow-hidden animate-fade-in-up">
                <div class="p-5 border-b border-gray-200 flex items-center justify-between bg-gradient-to-r from-purple-50 to-purple-100/50">
                    <h3 class="text-lg font-bold text-purple-900 flex items-center gap-2">
                        <span class="text-2xl">⚡</span> Aktivasi Pelanggan
                    </h3>
                    <button @click="showActivationModal = false" class="text-gray-500 hover:text-gray-900">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <form @submit.prevent="submitActivation">
                    <div class="p-6 space-y-5 max-h-[70vh] overflow-y-auto">
                        <div class="bg-purple-50 text-purple-800 p-4 rounded-xl text-sm mb-4 border border-purple-200 shadow-sm flex gap-3">
                            <svg class="w-6 h-6 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <p>Pastikan Anda telah memeriksa data fisik dan foto hasil instalasi sebelum melakukan aktivasi.</p>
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

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Aktivasi</label>
                            <input v-model="activationForm.activation_date" type="date" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" required />
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">PPPoE/Member Username</label>
                                <input v-model="activationForm.pppoe_user" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="user@isp" />
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">PPPoE/Member Password</label>
                                <input v-model="activationForm.pppoe_password" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="***" />
                            </div>
                        </div>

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

                        <!-- Hotspot Gratis -->
                        <div class="bg-gray-50 p-4 rounded-xl border border-gray-200 space-y-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" v-model="activationForm.free_hotspot" class="rounded border-gray-300 text-purple-600 focus:ring-purple-500 w-4 h-4">
                                <span class="text-sm font-semibold text-gray-700">Berikan Gratis 1 User Hotspot</span>
                            </label>

                            <div v-if="activationForm.free_hotspot" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 pt-2">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">User Hotspot</label>
                                    <input v-model="activationForm.hotspot_user" type="text" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="user_hotspot" />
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
                        
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan Tambahan (Opsional)</label>
                            <textarea v-model="activationForm.notes" rows="2" class="w-full bg-white border border-gray-200 rounded-lg px-4 py-2.5 focus:ring-2 focus:ring-purple-500 focus:border-purple-500 shadow-sm transition-all" placeholder="Catatan internal setelah aktivasi..."></textarea>
                        </div>
                    </div>
                    <div class="p-5 bg-gray-50 border-t border-gray-200 flex justify-end gap-3 rounded-b-2xl">
                        <button type="button" @click="showActivationModal = false" class="px-5 py-2.5 text-sm font-medium text-gray-600 hover:text-gray-900 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-colors shadow-sm">Batal</button>
                        <button type="submit" :disabled="activationForm.processing" class="px-6 py-2.5 bg-gradient-to-r from-purple-500 to-purple-600 hover:from-purple-600 hover:to-purple-700 text-white rounded-lg text-sm font-bold shadow-md hover:shadow-lg transition-all flex items-center gap-2">
                            <svg v-if="activationForm.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            {{ activationForm.processing ? 'Memproses...' : 'Aktivasi Sekarang' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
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

        <!-- Modal Print Card Preview -->
        <Teleport to="body">
            <div v-if="isPrintModalOpen" id="customer-card-print-modal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/50 backdrop-blur-sm overflow-y-auto">
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-5xl max-h-[90vh] overflow-hidden flex flex-col print-modal-box">
                    <div class="bg-white px-6 py-4 border-b border-gray-100 flex items-center justify-between no-print">
                        <h3 class="text-lg font-bold text-gray-900">Preview Print Card ({{ selectedIds.length }} Item)</h3>
                        <div class="flex gap-2">
                            <button @click="printCards" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition-colors flex items-center gap-2">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                Print Sekarang
                            </button>
                            <button @click="isPrintModalOpen = false" class="text-gray-400 hover:text-gray-500 p-2">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    
                    <!-- A4 Paper Preview -->
                    <div class="p-6 overflow-y-auto bg-gray-300 flex-1 flex justify-center print-preview-wrapper">
                        <div class="bg-white shadow-2xl print-card-paper" style="width: 210mm; min-height: 297mm; padding: 10mm;" id="print-area">
                            <div class="print-card-grid" style="display: flex; flex-wrap: wrap; gap: 6mm; justify-content: center;">
                                <!-- Template Card VIRUZS -->
                                <div v-for="customer in getSelectedCustomerData()" :key="customer.id" class="print-card" style="width: 90mm; position: relative; break-inside: avoid; page-break-inside: avoid;">
                                    <!-- Background Template Image -->
                                    <img src="/images/card-template.jpg?v=2" alt="Card Template" style="width: 100%; display: block; border-radius: 6px; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;" />
                                    
                                    <!-- Overlay: Nama Pelanggan -->
                                    <div style="position: absolute; top: 46%; left: 41.5%; right: 3%; transform: translateY(-50%); font-size: 11px; font-weight: 700; color: #1e1b4b; font-family: 'Segoe UI', Arial, sans-serif; line-height: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                                        {{ customer.name || '-' }}
                                    </div>
                                    
                                    <!-- Overlay: Sales + No WA -->
                                    <div style="position: absolute; top: 61%; left: 41.5%; right: 3%; transform: translateY(-50%); font-size: 11px; font-weight: 700; color: #1e1b4b; font-family: 'Segoe UI', Arial, sans-serif; line-height: 1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" :title="getCardSalesInfo(customer)">
                                        {{ getCardSalesInfo(customer) }}
                                    </div>
                                    
                                    <!-- Overlay: Tanggal Instalasi (dari Penugasan) -->
                                    <div style="position: absolute; top: 76%; left: 41.5%; right: 3%; transform: translateY(-50%); font-size: 11px; font-weight: 700; color: #1e1b4b; font-family: 'Segoe UI', Arial, sans-serif; line-height: 1;">
                                        {{ getCardInstallationDate(customer) }}
                                    </div>
                                    
                                    <!-- Overlay: ID-O -->
                                    <div style="position: absolute; top: 91%; left: 41.5%; right: 3%; transform: translateY(-50%); font-size: 12px; font-weight: 800; color: #4c1d95; font-family: 'Consolas', 'Courier New', monospace; line-height: 1; display: flex; justify-content: space-between; align-items: center;">
                                        <span>{{ customer.ont ? customer.ont.ont_id : '-' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Batal Pasang -->
        <Teleport to="body">
            <div v-if="showCancelModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-orange-900/60 backdrop-blur-sm cursor-pointer" @click="showCancelModal = false"></div>
                <div class="relative bg-white border border-orange-200 rounded-2xl shadow-2xl w-full max-w-md p-6 animate-fade-in-up">
                    <div class="w-16 h-16 bg-orange-100 text-orange-600 rounded-full flex items-center justify-center mx-auto mb-4 border-4 border-orange-50">
                        <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="text-lg font-bold text-gray-900 mb-2 text-center">
                        Batalkan Pemasangan?
                    </h3>
                    <p class="text-sm text-gray-500 mb-4 text-center">
                        Pelanggan <strong>{{ cancelCustomer?.name }}</strong> akan dipindahkan ke menu "Dibatalkan" (<span class="font-semibold text-rose-600">Batal Pasang</span>). Seluruh material instalasi dan unit ONT akan <strong>otomatis dikembalikan ke stok gudang</strong>.
                    </p>
                    <div class="mb-4">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Pembatalan <span class="text-red-500">*</span></label>
                        <input type="date" v-model="cancelDate" class="w-full rounded-xl border-gray-300 focus:border-orange-500 focus:ring focus:ring-orange-200 transition-all text-sm" required />
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1">Alasan Pembatalan <span class="text-red-500">*</span></label>
                        <textarea v-model="cancelReason" rows="3" class="w-full rounded-xl border-gray-300 focus:border-orange-500 focus:ring focus:ring-orange-200 transition-all text-sm" placeholder="Masukkan alasan pembatalan pemasangan..." required></textarea>
                    </div>
                    <div class="flex items-center justify-center gap-3">
                        <button @click="showCancelModal = false" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 font-medium text-sm rounded-xl transition-colors w-full">Kembali</button>
                        <button @click="submitCancel" :disabled="!cancelReason || !cancelDate || isCanceling" class="px-4 py-2 bg-orange-500 hover:bg-orange-600 text-white font-medium text-sm rounded-xl transition-colors w-full flex justify-center items-center shadow-sm shadow-orange-200 disabled:opacity-50 disabled:cursor-not-allowed">
                            <svg v-if="isCanceling" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                            <span v-else>Ya, Batalkan</span>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Pemberitahuan WhatsApp Teknisi -->
        <Teleport to="body">
            <div v-if="showTechnicianWaModal && waCustomer" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/60 backdrop-blur-sm cursor-pointer" @click="showTechnicianWaModal = false"></div>
                <div class="relative bg-white border border-gray-200 rounded-3xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- Header Modal -->
                    <div class="p-5 border-b border-gray-100 flex items-center justify-between bg-gradient-to-r from-emerald-600 via-teal-600 to-emerald-700 text-white shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-white/15 backdrop-blur-md flex items-center justify-center text-white border border-white/20 shadow-inner">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.885-9.89 9.885m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.712 1.457h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.415z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base sm:text-lg font-black tracking-tight leading-tight">Pemberitahuan Pemasangan ke Teknisi</h3>
                                <p class="text-xs text-emerald-100">Kirim rincian jadwal, alamat, ODP, dan kontak pelanggan via WhatsApp</p>
                            </div>
                        </div>
                        <button @click="showTechnicianWaModal = false" class="text-white/80 hover:text-white bg-white/10 hover:bg-white/20 p-2 rounded-xl transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body Modal -->
                    <div class="p-6 space-y-4 overflow-y-auto min-h-0 flex-1">
                        
                        <!-- Alert Flash / Status -->
                        <div v-if="waSuccessStatus" class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-xl text-xs font-semibold text-emerald-800 flex items-center gap-2">
                            <span>✅</span>
                            <span>{{ waSuccessStatus }}</span>
                        </div>
                        <div v-if="waErrorStatus" class="p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs font-semibold text-rose-800 flex items-center gap-2">
                            <span>⚠️</span>
                            <span>{{ waErrorStatus }}</span>
                        </div>

                        <!-- Pilih Teknisi Tujuan -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Teknisi Tujuan Pemberitahuan
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <label 
                                    class="flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-all"
                                    :class="waSelectedTechId === 'all' ? 'border-emerald-600 bg-emerald-50/40 ring-1 ring-emerald-600' : 'border-gray-200 hover:border-gray-300'"
                                >
                                    <input type="radio" value="all" v-model="waSelectedTechId" @change="updateWaMessagePreview" class="text-emerald-600 focus:ring-emerald-500">
                                    <div>
                                        <span class="text-xs font-bold text-gray-900 block">Kirim ke Semua Teknisi</span>
                                        <span class="text-[10px] text-gray-500">({{ getAssignedTechnicianObjects(waCustomer, 'installation').length }} teknisi terdaftar di jadwal)</span>
                                    </div>
                                </label>

                                <label 
                                    v-for="t in getAssignedTechnicianObjects(waCustomer, 'installation')" 
                                    :key="t.id"
                                    class="flex items-center gap-3 p-3 rounded-xl border cursor-pointer transition-all"
                                    :class="waSelectedTechId == t.id ? 'border-emerald-600 bg-emerald-50/40 ring-1 ring-emerald-600' : 'border-gray-200 hover:border-gray-300'"
                                >
                                    <input type="radio" :value="t.id" v-model="waSelectedTechId" @change="updateWaMessagePreview" class="text-emerald-600 focus:ring-emerald-500">
                                    <div class="min-w-0">
                                        <span class="text-xs font-bold text-gray-900 block truncate">{{ t.name }}</span>
                                        <span class="text-[10px] text-gray-500 font-mono">{{ t.phone || 'Nomor HP -' }}</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Ringkasan Info Pelanggan & Jadwal -->
                        <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-4 text-xs space-y-2">
                            <div class="flex items-center justify-between pb-2 border-b border-slate-200/60">
                                <div>
                                    <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">Pelanggan</span>
                                    <span class="text-sm font-bold text-gray-900">{{ waCustomer.name }}</span>
                                    <span class="text-[11px] text-gray-500 font-mono ml-1.5">({{ waCustomer.customer_code }})</span>
                                </div>
                                <span class="text-[11px] font-bold px-2.5 py-1 rounded-lg bg-blue-50 text-blue-700 border border-blue-200">
                                    {{ waCustomer.package?.name || '-' }}
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-[11px]">
                                <div>
                                    <span class="text-gray-500 block">Jadwal:</span>
                                    <span class="font-semibold text-gray-800">
                                        {{ waCustomer.technician_schedules?.[0]?.scheduled_date ? formatDateIndo(waCustomer.technician_schedules[0].scheduled_date) : '-' }} 
                                        ({{ waCustomer.technician_schedules?.[0]?.scheduled_time || '10:00' }} WIB)
                                    </span>
                                </div>
                                <div>
                                    <span class="text-gray-500 block">ODP:</span>
                                    <span class="font-semibold text-gray-800">
                                        {{ waCustomer.surveys?.[0]?.odp?.name || waCustomer.ont?.odp?.name || '-' }}
                                    </span>
                                </div>
                            </div>
                        </div>

                        <!-- Template Pesan WhatsApp yang Bisa Diedit -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="text-xs font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                                    <span>📝</span> Pratinjau Pesan WhatsApp
                                </label>
                                <button 
                                    @click="copyWaText" 
                                    type="button" 
                                    class="text-[11px] text-gray-600 hover:text-emerald-700 font-semibold flex items-center gap-1 hover:underline cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    <span>{{ waCopySuccess ? '✅ Tersalin!' : 'Salin Pesan' }}</span>
                                </button>
                            </div>
                            <textarea 
                                v-model="waCustomMessage" 
                                rows="9" 
                                class="w-full bg-white border border-gray-300 rounded-xl p-3.5 text-xs text-gray-800 font-sans focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 transition-all leading-relaxed"
                                placeholder="Tuliskan pesan..."
                            ></textarea>
                            <p class="text-[10px] text-gray-400 mt-1">Pesan dapat disesuaikan sebelum dikirim. Tag <code class="bg-gray-100 px-1 rounded">{nama_teknisi}</code> akan otomatis diganti sesuai nama masing-masing teknisi.</p>
                        </div>
                    </div>

                    <!-- Footer Action Modal -->
                    <div class="p-4 bg-slate-50 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-1.5 w-full sm:w-auto overflow-x-auto">
                            <!-- Direct WhatsApp Links per Technician -->
                            <template v-for="t in getAssignedTechnicianObjects(waCustomer, 'installation')" :key="t.id">
                                <button 
                                    v-if="t.phone"
                                    type="button" 
                                    @click="openWhatsAppDirect(t)"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 hover:border-emerald-300 rounded-xl text-xs font-bold transition-all shadow-2xs shrink-0"
                                    :title="`Buka chat WA langsung dengan ${t.name} (${t.phone})`"
                                >
                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.885-9.89 9.885m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L0 24l6.335-1.662c1.746.953 3.71 1.455 5.712 1.457h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.415z"/></svg>
                                    <span>Chat WA: {{ t.name.split(' ')[0] }}</span>
                                </button>
                            </template>
                        </div>

                        <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                            <button 
                                type="button" 
                                @click="showTechnicianWaModal = false" 
                                class="px-4 py-2 text-xs font-semibold text-gray-600 bg-white border border-gray-300 rounded-xl hover:bg-gray-100 transition-colors shadow-2xs"
                            >
                                Batal
                            </button>
                            <button 
                                type="button" 
                                @click="sendWaViaGateway" 
                                :disabled="waSending" 
                                class="px-5 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white text-xs font-bold rounded-xl transition-all shadow-md flex items-center gap-2 disabled:opacity-50 cursor-pointer"
                            >
                                <svg v-if="waSending" class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <svg v-else class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                <span>{{ waSending ? 'Mengirim...' : 'Kirim via WA Gateway' }}</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Syarat & Ketentuan Digital Signature Modal -->
        <CustomerTermsModal
            v-if="showTermsModal"
            v-model:show="showTermsModal"
            :customer-id="selectedTermsCustomer?.id"
            :customer="selectedTermsCustomer"
            stage="installation"
        />

    </AppLayout>
</template>

<style>
@media print {
    @page {
        size: A4 portrait;
        margin: 10mm;
    }

    body.is-printing-customer-card #app {
        display: none !important;
    }

    body.is-printing-customer-card {
        background: #ffffff !important;
        margin: 0 !important;
        padding: 0 !important;
    }

    body.is-printing-customer-card #customer-card-print-modal {
        position: static !important;
        inset: auto !important;
        display: block !important;
        width: 100% !important;
        height: auto !important;
        background: transparent !important;
        backdrop-filter: none !important;
        padding: 0 !important;
        margin: 0 !important;
        overflow: visible !important;
        box-shadow: none !important;
        visibility: visible !important;
    }

    body.is-printing-customer-card #customer-card-print-modal * {
        visibility: visible !important;
    }

    body.is-printing-customer-card .no-print,
    body.is-printing-customer-card .no-print * {
        display: none !important;
        visibility: hidden !important;
    }

    body.is-printing-customer-card .print-modal-box {
        width: 100% !important;
        max-width: none !important;
        max-height: none !important;
        box-shadow: none !important;
        border: none !important;
        border-radius: 0 !important;
        overflow: visible !important;
        background: transparent !important;
        display: block !important;
    }

    body.is-printing-customer-card .print-preview-wrapper {
        padding: 0 !important;
        margin: 0 !important;
        background: transparent !important;
        overflow: visible !important;
        display: block !important;
    }

    body.is-printing-customer-card #print-area,
    body.is-printing-customer-card .print-card-paper {
        width: 100% !important;
        max-width: 190mm !important;
        min-height: auto !important;
        height: auto !important;
        margin: 0 auto !important;
        padding: 0 !important;
        box-shadow: none !important;
        background: transparent !important;
        display: block !important;
    }

    body.is-printing-customer-card .print-card-grid {
        display: flex !important;
        flex-wrap: wrap !important;
        gap: 6mm !important;
        justify-content: flex-start !important;
        margin: 0 auto !important;
        width: 100% !important;
    }

    body.is-printing-customer-card .print-card {
        width: 90mm !important;
        position: relative !important;
        page-break-inside: avoid !important;
        break-inside: avoid !important;
        box-shadow: none !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
        margin-bottom: 2mm !important;
    }

    body.is-printing-customer-card .print-card img {
        width: 100% !important;
        display: block !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
        color-adjust: exact !important;
    }
}
</style>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { Link, router, useForm , usePage} from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import PipelineGuideCard from '@/Components/Customers/PipelineGuideCard.vue';
import CustomerTermsModal from '@/Components/CustomerTermsModal.vue';
import DataTable from '@/Components/DataTable.vue';
import StatusBadge from '@/Components/StatusBadge.vue';
import StatCard from '@/Components/StatCard.vue';

const page = usePage();

const isTeknisi = computed(() => {
    try {
        if (!page || !page.props || !page.props.auth || !page.props.auth.user) return false;
        const user = page.props.auth.user;
        if (user.role && typeof user.role === 'string' && user.role.toLowerCase().trim() === 'teknisi') return true;
        let roles = [];
        if (Array.isArray(user.roles)) roles = user.roles;
        else if (user.roles) roles = Object.values(user.roles);
        return roles.some(r => typeof r === 'string' && r.toLowerCase().trim() === 'teknisi');
    } catch (e) {
        return false;
    }
});
const hasPermission = (...permissions) => {
    try {
        const user = page.props.auth?.user;
        if (!user) return false;
        if (user.role === 'admin' || user.role === 'Super Admin') return true;
        let roles = [];
        if (Array.isArray(user.roles)) roles = user.roles;
        else if (user.roles) roles = Object.values(user.roles);
        if (roles.includes('admin') || roles.includes('Super Admin')) return true;
        let perms = [];
        if (Array.isArray(user.permissions)) perms = user.permissions;
        else if (user.permissions) perms = Object.values(user.permissions);
        return permissions.some(p => perms.includes(p));
    } catch (e) {
        return false;
    }
};

function getAvatarColor(name) {
    if (!name) return 'bg-indigo-500';
    const colors = ['bg-indigo-500', 'bg-blue-500', 'bg-emerald-500', 'bg-purple-500', 'bg-pink-500', 'bg-orange-500'];
    let hash = 0;
    for (let i = 0; i < name.length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
    return colors[Math.abs(hash) % colors.length];
}

// ── Floating Action Dropdown Logic ─────────────────────────
const showTermsModal = ref(false);
const selectedTermsCustomer = ref(null);
function openTermsModal(row) {
    const target = (row && row.id) ? row : (activeDropdownRow.value || row);
    selectedTermsCustomer.value = target;
    showTermsModal.value = true;
    closeDropdown();
}

const activeDropdownRow = ref(null);
const dropdownPos = ref({ top: 0, left: 0 });

function toggleDropdown(event, row) {
    if (activeDropdownRow.value && activeDropdownRow.value.id === row.id) {
        activeDropdownRow.value = null;
        return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const dropdownHeight = 320;
    const dropdownWidth = 260; // w-64 = 256px + margin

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

const showTechDropdown = ref(false);

const getCustomerProgressStatus = (customer) => {
    if (customer.status === 'active') return 'active';
    if (customer.is_audited) return 'menunggu_aktivasi';
    if (customer.technician_schedules && customer.technician_schedules.some(s => s.type === 'installation' && ['scheduled', 'on_the_way', 'working'].includes(s.status))) return 'laporan_pasang';
    if (customer.ont && customer.ont.rx_power) return 'audit';
    return 'jadwal_pasang';
};

const props = defineProps({ 
    canViewNominal: { type: Boolean, default: null },
    customers: Object, 
    technicians: Array, 
    availableOnts: { type: Array, default: () => [] }, 
    materials: { type: Array, default: () => [] },
    materialTransactions: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
    stats: Object,
    filters: Object,
    networkConfig: {
        type: Object,
        default: () => ({
            has_network_module: true,
            psb_survey_required: true,
            psb_install_enabled: true,
            ftth_required: true,
            material_tracking_enabled: true,
            network_data_enabled: true,
            fee_installation_enabled: true,
        }),
    },
});

const currentCompany = computed(() => page.props?.current_company || null);
const canViewNominal = computed(() => {
    if (typeof props.canViewNominal === 'boolean') {
        return props.canViewNominal && hasPermission('customers_field_nominal');
    }
    return hasPermission('customers_field_nominal');
});
const isPsbSurveyRequired = computed(() => {
    if (currentCompany.value && !currentCompany.value.is_holding) {
        return currentCompany.value.features?.psb_survey_required !== false;
    }
    return props.networkConfig?.psb_survey_required !== false;
});
const isMaterialTrackingEnabled = computed(() => {
    if (currentCompany.value && !currentCompany.value.is_holding) {
        const hasMod = !Array.isArray(currentCompany.value.allowed_modules) || currentCompany.value.allowed_modules.includes('materials');
        return hasMod && currentCompany.value.features?.material_tracking_enabled !== false;
    }
    return props.networkConfig?.material_tracking_enabled !== false;
});
const isFeeInstallationEnabled = computed(() => {
    if (currentCompany.value && !currentCompany.value.is_holding) {
        return currentCompany.value.features?.fee_installation_enabled !== false;
    }
    return props.networkConfig?.fee_installation_enabled !== false;
});
const canShowResellerTab = computed(() => {
    if (!currentCompany.value || currentCompany.value.is_holding) return true;
    if (!Array.isArray(currentCompany.value.allowed_modules)) return true;
    return currentCompany.value.allowed_modules.includes('resellers');
});
const showInstallNetworkCols = computed(() => {
    if (currentCompany.value && !currentCompany.value.is_holding && Array.isArray(currentCompany.value.allowed_modules)) {
        const hasNet = ['network', 'network_data', 'radar_tikor'].some(m => currentCompany.value.allowed_modules.includes(m));
        return hasNet || Boolean(currentCompany.value.features?.ftth_required);
    }
    return Boolean(props.networkConfig?.has_network_module || props.networkConfig?.ftth_required);
});
const showAssignOntBox = computed(() => {
    return showInstallNetworkCols.value && ((props.availableOnts || []).length > 0 || Boolean(activeCustomer.value?.ont));
});


const selectedIds = ref([]);

const canDelete = computed(() => {
    return hasPermission('customers_installed_delete', 'customers_delete');
});

const canCancel = computed(() => {
    return hasPermission('customers_installed_cancel', 'customers_booking_delete', 'customers_delete');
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
    const base = [
        { key: 'actions', label: 'AKSI', class: 'whitespace-nowrap min-w-[100px]' },
        { key: 'name', label: 'PELANGGAN' },
        { key: 'package', label: 'PAKET' },
        { key: 'status', label: 'STATUS' },
    ];
    if (showInstallNetworkCols.value) {
        base.push(
            { key: 'ont', label: 'ONT S/N' },
            { key: 'topology', label: 'TOPOLOGI & ODP' },
            { key: 'signal', label: 'REDAMAN' },
        );
    }
    return base;
});

const activeCustomer = ref(null);

const customerAreaId = computed(() => {
    if (!activeCustomer.value) return null;
    if (activeCustomer.value.area_id) return activeCustomer.value.area_id;
    if (activeCustomer.value.area && props.areas) {
        const custArea = String(activeCustomer.value.area).toLowerCase().trim();
        const found = props.areas.find(a => {
            if (typeof a === 'object' && a !== null) {
                return String(a.id) === custArea || a.name?.toLowerCase().trim() === custArea;
            }
            return String(a).toLowerCase().trim() === custArea;
        });
        if (found && typeof found === 'object') return found.id;
    }
    return null;
});

const filteredOnts = computed(() => {
    let onts = (props.availableOnts || []).filter(ont => ont.status === 'Sudah Set');
    const areaId = customerAreaId.value;
    let result = areaId ? onts.filter(ont => ont.area_id == areaId) : onts;
    const currentOnt = activeCustomer.value?.ont;
    if (currentOnt && !result.some(o => String(o.id) === String(currentOnt.id))) {
        return [currentOnt, ...result];
    }
    return result;
});

const filteredMaterialTransactions = computed(() => {
    const allTrx = props.materialTransactions || [];
    const areaId = customerAreaId.value;
    if (!areaId) return allTrx;
    return allTrx.filter(trx => trx.area_id && trx.area_id == areaId);
});

const getStrictAreaStock = (material, targetAreaId) => {
    if (!material) return 0;
    if (targetAreaId) {
        if (!material.stocks || !Array.isArray(material.stocks)) return 0;
        const stockObj = material.stocks.find(s => String(s.area_id) === String(targetAreaId));
        return stockObj ? Math.max(0, parseFloat(stockObj.stock) || 0) : 0;
    }
    return Math.max(0, parseFloat(material.stock) || 0);
};

const availableMaterialItems = computed(() => {
    let items = [];
    const areaId = customerAreaId.value;
    const handledMaterialIds = new Set();

    // 1. Ambil dari Order Toko / Restock Area jika ada
    const trxs = filteredMaterialTransactions.value || [];
    if (trxs) {
        trxs.forEach(trx => {
            if (trx.items) {
                trx.items.forEach(item => {
                    if (!item.material) return;
                    const name = (item.material.name || '').toLowerCase();
                    const category = (item.material.category || '').toLowerCase();
                    const isRegistered = item.is_registered_to_ont === 1 || item.is_registered_to_ont === true;
                    
                    if (!name.includes('ont') && !name.includes('modem') && !category.includes('ont') && !category.includes('modem') && !isRegistered) {
                        const actualAreaStock = getStrictAreaStock(item.material, areaId);
                        // KETAT: Jika stok aktual di area ini <= 0, jangan tampilkan sama sekali!
                        if (actualAreaStock <= 0) return;

                        let remainingInOrder = typeof item.remaining_quantity !== 'undefined'
                            ? parseFloat(item.remaining_quantity)
                            : parseFloat(item.quantity);

                        let availableQty = Math.min(remainingInOrder, actualAreaStock);

                        if (availableQty > 0) {
                            handledMaterialIds.add(item.material.id);
                            items.push({
                                unique_key: 'ord-' + item.id,
                                id: item.id,
                                material_id: item.material_id,
                                trx_number: trx.transaction_number,
                                name: item.material.name,
                                area_stock: availableQty,
                                unit: item.material ? item.material.unit : (item.unit || 'pcs'),
                                material: item.material
                            });
                        }
                    }
                });
            }
        });
    }

    // 2. Material dari Inventory Gudang yang ada stok di area pelanggan
    const allMaterials = props.materials || [];
    allMaterials.forEach(m => {
        const name = (m.name || '').toLowerCase();
        const category = (m.category || '').toLowerCase();
        if (name.includes('ont') || name.includes('modem') || category.includes('ont') || category.includes('modem')) {
            return;
        }

        const areaStock = getStrictAreaStock(m, areaId);
        // KETAT: Jika stok aktual di area ini <= 0, jangan tampilkan!
        if (areaStock <= 0) return;

        if (!handledMaterialIds.has(m.id)) {
            items.push({
                unique_key: 'mat-' + m.id,
                id: 'mat-' + m.id,
                material_id: m.id,
                trx_number: '',
                name: m.name,
                area_stock: areaStock,
                unit: m.unit || 'pcs',
                material: m
            });
        }
    });

    return items.filter(item => (parseFloat(item.area_stock) || 0) > 0);
});

function updateMaterialItemDetails(index) {
    const selectedKey = assignForm.material_items[index].id;
    if (!selectedKey) return;
    
    const item = availableMaterialItems.value.find(i => i.unique_key === selectedKey || i.id === selectedKey);
    if (item) {
        let qty = 1;
        let unit = item.unit || (item.material ? item.material.unit : 'pcs');
        
        assignForm.material_items[index].material_id = item.material_id || item.material?.id;
        assignForm.material_items[index].name = item.name || (item.material ? item.material.name : 'Unknown');
        assignForm.material_items[index].qty = qty;
        assignForm.material_items[index].unit = unit;
        assignForm.material_items[index].trx_number = item.trx_number || '';
        assignForm.material_items[index].area_stock = item.area_stock;
    }
}

function validateMaterialQty(index) {
    const formItem = assignForm.material_items[index];
    if (formItem.id && formItem.area_stock !== undefined) {
        if (formItem.qty > formItem.area_stock) {
            formItem.qty = formItem.area_stock;
            alert(`Stok tidak mencukupi! Maksimal stok untuk material ini adalah ${formItem.area_stock} ${formItem.unit}`);
        }
    }
}

function addManualMaterial() {
    assignForm.material_items.push({
        id: 'manual-' + Date.now() + '-' + Math.floor(Math.random() * 1000),
        name: '',
        qty: 1,
        unit: 'pcs'
    });
}

function getSelectedOntDetails(val) {
    if (!val) return null;
    const found = (props.availableOnts || []).find(ont => String(ont.id) === String(val));
    if (found) return found;
    if (activeCustomer.value?.ont && String(activeCustomer.value.ont.id) === String(val)) {
        return activeCustomer.value.ont;
    }
    return null;
}

function getTransactionLabel(trx) {
    let itemsStr = 'Tidak ada barang';
    if (trx.items && trx.items.length > 0) {
        const nonOntItems = trx.items.filter(item => {
            const name = item.material && item.material.name ? item.material.name.toLowerCase() : '';
            const category = item.material && item.material.category ? item.material.category.toLowerCase() : '';
            const isRegistered = item.is_registered_to_ont === 1 || item.is_registered_to_ont === true;
            return !name.includes('ont') && !name.includes('modem') && !category.includes('ont') && !category.includes('modem') && !isRegistered;
        });

        if (nonOntItems.length > 0) {
            itemsStr = nonOntItems.map(item => {
                const name = item.material ? item.material.name : 'Unknown';
                let stock = item.material ? item.material.stock : 0;
                
                // Get area stock if available
                if (item.material && item.material.stocks && trx.area_id) {
                    const areaStock = item.material.stocks.find(s => parseInt(s.area_id) === parseInt(trx.area_id));
                    if (areaStock) {
                        stock = areaStock.stock;
                    }
                }
                
                let unit = item.material ? item.material.unit : 'pcs';
                if (item.material && item.material.category) {
                    const cat = item.material.category.toLowerCase();
                    if (cat.includes('kabel')) unit = 'meter';
                    else if (cat.includes('isolasi')) unit = 'cm';
                    else if (cat.includes('klem')) unit = 'pcs';
                }
                
                return `${name} (Stok Sisa: ${stock} ${unit})`;
            }).join(', ');
            
            if (itemsStr.length > 60) {
                itemsStr = itemsStr.substring(0, 57) + '...';
            }
        } else {
            itemsStr = 'Hanya ONT/Modem';
        }
    }
    return itemsStr;
}

const filterState = ref({
    date_from: props.filters?.date_from || '',
    date_to: props.filters?.date_to || '',
    area: props.filters?.area || props.filters?.area_id || '',
    tab: props.filters?.tab || '',
    technician_id: props.filters?.technician_id || '',
});

watch(() => props.filters?.tab, (newTab) => {
    filterState.value.tab = newTab || '';
});

function isCompleteDateOrEmpty(val) {
    if (!val) return true;
    return /^(19|20)\d{2}-\d{2}-\d{2}$/.test(String(val));
}

function onDateFilterChange() {
    if (!isCompleteDateOrEmpty(filterState.value.date_from) || !isCompleteDateOrEmpty(filterState.value.date_to)) {
        return;
    }
    applyFilter();
}

function getTabUrl(tab) {
    const params = new URLSearchParams();
    if (tab) params.append('tab', tab);
    if (filterState.value.date_from) params.append('date_from', filterState.value.date_from);
    if (filterState.value.date_to) params.append('date_to', filterState.value.date_to);
    if (filterState.value.area) params.append('area', filterState.value.area);
    if (filterState.value.technician_id) params.append('technician_id', filterState.value.technician_id);
    if (props.filters?.search) params.append('search', props.filters.search);
    
    return `/customers/installed?${params.toString()}`;
}

function applyFilter() {
    const currentSearch = typeof window !== 'undefined' ? (new URLSearchParams(window.location.search).get('search') || props.filters?.search || undefined) : props.filters?.search;
    router.get('/customers/installed', {
        tab: filterState.value.tab || undefined,
        area: filterState.value.area || undefined,
        technician_id: filterState.value.technician_id || undefined,
        date_from: filterState.value.date_from || undefined,
        date_to: filterState.value.date_to || undefined,
        search: currentSearch || undefined,
    }, { preserveState: true, preserveScroll: true });
}

function resetFilter() {
    filterState.value.date_from = '';
    filterState.value.date_to = '';
    filterState.value.area = '';
    filterState.value.technician_id = '';
    router.get('/customers/installed', {
        tab: filterState.value.tab || undefined,
    }, { preserveState: true, preserveScroll: true });
}

function signalClass(rx) {
    if (!rx) return 'text-slate-400';
    if (rx >= -20) return 'text-emerald-600';
    if (rx >= -25) return 'text-teal-600';
    if (rx >= -28) return 'text-amber-600';
    return 'text-rose-600';
}

const showAssignModal = ref(false);
const loadingAssignMaterials = ref(false);
const materialLoadError = ref(false);
const materialLoadCustomer = ref(null);
const isEditingSchedule = computed(() => {
    return (activeCustomer.value?.technician_schedules || []).some(
        s => s.type === 'installation' && s.status !== 'cancelled'
    );
});

function toLocalDateInputValue(dateObj = new Date()) {
    const y = dateObj.getFullYear();
    const m = String(dateObj.getMonth() + 1).padStart(2, '0');
    const d = String(dateObj.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
}

function normalizeScheduleDateInput(dateVal) {
    if (!dateVal) return toLocalDateInputValue();
    const str = String(dateVal).trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(str)) return str;
    const d = new Date(str);
    if (!isNaN(d.getTime())) return toLocalDateInputValue(d);
    return str.substring(0, 10);
}

const assignForm = useForm({
    technician_ids: [],
    scheduled_date: '',
    scheduled_time: '',
    ont_models: [''],
    material_transaction_ids: [],
    material_items: [],
    notes: '',
    send_wa: true,
});

function openAssignModal(customer) {
    if (!customer || loadingAssignMaterials.value) return;
    if (!isMaterialTrackingEnabled.value) {
        openAssignModalWithMaterials(customer);
        return;
    }
    materialLoadCustomer.value = customer;
    materialLoadError.value = false;
    loadingAssignMaterials.value = true;
    let loaded = false;
    router.reload({
        only: ['materials', 'materialTransactions'],
        preserveScroll: true,
        onSuccess: async (response) => {
            if (!Array.isArray(response.props.materials) || !Array.isArray(response.props.materialTransactions)) return;
            loaded = true;
            await nextTick();
            openAssignModalWithMaterials(customer);
        },
        onFinish: () => {
            loadingAssignMaterials.value = false;
            if (!loaded) materialLoadError.value = true;
        },
    });
}

function openAssignModalWithMaterials(customer) {
    activeCustomer.value = customer;
    showTechDropdown.value = false;
    assignForm.reset();
    assignForm.clearErrors();
    assignForm.send_wa = true;
    assignForm.ont_models = customer.ont?.id ? [customer.ont.id] : [''];
    assignForm.material_items = [];
    assignForm.material_transaction_ids = [];
    
    // Pre-populate with existing installation schedule if any
    const existingSchedules = (customer.technician_schedules || []).filter(
        s => s.type === 'installation' && s.status !== 'cancelled'
    );
    if (existingSchedules.length > 0) {
        assignForm.technician_ids = [...new Set(existingSchedules.map(s => Number(s.technician_id)).filter(Boolean))];
        const first = existingSchedules[0];
        assignForm.scheduled_date = normalizeScheduleDateInput(first.scheduled_date);
        assignForm.scheduled_time = String(first.scheduled_time || '10:00').substring(0, 5);

        const cleanNotes = [];
        const parsedMaterials = [];
        let lastTrxNumber = '';

        if (first.notes) {
            first.notes.split(/\r?\n/).forEach(rawLine => {
                const trimmed = rawLine.trim();
                if (!trimmed) return;

                if (trimmed.startsWith('Material diambil dari Surat Jalan')) {
                    const mTrx = trimmed.match(/:\s*(.+)$/);
                    if (mTrx) {
                        lastTrxNumber = mTrx[1].split(',')[0].trim();
                    }
                    return;
                }
                if (
                    trimmed.startsWith('ONT:') ||
                    trimmed.startsWith('Alokasi Awal:') ||
                    trimmed.startsWith('Material Dikembalikan:') ||
                    trimmed.startsWith('Retur Gudang:') ||
                    trimmed.startsWith('WiFi:')
                ) {
                    return;
                }
                if (trimmed.startsWith('Material:')) {
                    const matMatch = trimmed.match(/^Material:\s*(.+?)\s*\(([\d.]+)\s*(.+?)\)$/i);
                    const matName = matMatch ? matMatch[1].trim() : trimmed.replace(/^Material:\s*/i, '').trim();
                    const matQty = matMatch ? (parseFloat(matMatch[2]) || 1) : 1;
                    const matUnit = matMatch ? matMatch[3].trim() : 'pcs';

                    const matchedOpt = availableMaterialItems.value.find(
                        i => i.name.toLowerCase() === matName.toLowerCase() && (!lastTrxNumber || i.trx_number === lastTrxNumber)
                    ) || availableMaterialItems.value.find(
                        i => i.name.toLowerCase() === matName.toLowerCase()
                    );

                    parsedMaterials.push({
                        id: matchedOpt ? matchedOpt.unique_key : ('custom-' + parsedMaterials.length + '-' + matName),
                        material_id: matchedOpt?.material_id || '',
                        name: matName,
                        qty: matQty,
                        unit: matchedOpt?.unit || matUnit,
                        trx_number: matchedOpt?.trx_number || lastTrxNumber || '',
                        area_stock: matchedOpt ? Math.max(matchedOpt.area_stock, matQty) : Math.max(matQty, 9999),
                    });
                    return;
                }

                const cleanedNote = trimmed.replace(/^Catatan(\s+(Tambahan|Khusus))?:\s*/i, '').trim();
                if (cleanedNote && cleanedNote !== 'Jadwal pasang') {
                    cleanNotes.push(cleanedNote);
                }
            });
        }

        assignForm.material_items = parsedMaterials;
        assignForm.notes = cleanNotes.join('\n');
    } else {
        assignForm.technician_ids = [];
        assignForm.scheduled_date = toLocalDateInputValue();
        assignForm.scheduled_time = '10:00';
        assignForm.notes = '';
    }
    
    showAssignModal.value = true;
}

const showDetailModal = ref(false);
const detailCustomer = ref(null);

function openDetailModal(customer) {
    detailCustomer.value = customer;
    showDetailModal.value = true;
}

function closeDetailModal() {
    showDetailModal.value = false;
    setTimeout(() => detailCustomer.value = null, 300);
}

function submitAssign() {
    if (!activeCustomer.value || !activeCustomer.value.id) {
        return;
    }
    
    // Auto-populate material_transaction_ids based on material_items
    const trxSet = new Set();
    assignForm.material_items.forEach(item => {
        if (item.trx_number && item.trx_number !== 'STOK-UTAMA') {
            trxSet.add(item.trx_number);
        }
    });
    assignForm.material_transaction_ids = Array.from(trxSet);
    
    const url = `/customers/${activeCustomer.value.id}/assign-install`;
    
    assignForm.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            showAssignModal.value = false;
        },
    });
}

const showActivationModal = ref(false);
const activationForm = useForm({
    activation_date: '',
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
    hotspot_vlan_id: ''
});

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

function normalizeAccessMode(val, fallback = 'PPPOE') {
    const raw = String(val || fallback).trim().toUpperCase();
    if (raw.includes('HOTSPOT') || raw.includes('MEMBER')) return 'HOTSPOT/MEMBER';
    if (raw === 'PPPOE') return 'PPPOE';
    if (raw.includes('STATIC')) return 'STATIC';
    if (raw === 'DHCP') return 'DHCP';
    if (raw === 'BRIDGE') return 'Bridge';
    return fallback;
}

function openActivationModal(customer) {
    activeCustomer.value = customer;
    activationForm.reset();
    activationForm.activation_date = new Date().toISOString().split('T')[0];
    activationForm.pppoe_user = customer.ont?.pppoe_user || customer.ont?.hotspot_user || customer.pppoe_username || '';
    activationForm.pppoe_password = customer.ont?.pppoe_password || customer.ont?.hotspot_password || customer.pppoe_password || '';

    const defaultPppoeVlan = resolveDefaultPppoeVlan(customer);
    const defaultHsVlan = resolveDefaultHotspotVlan(customer);

    activationForm.vlan_mode = customer.ont?.vlan_mode || (customer.ont?.vlan_id || defaultPppoeVlan ? 'VLAN' : '');
    activationForm.vlan_id = customer.ont?.vlan_id || defaultPppoeVlan || '';
    activationForm.access_mode = normalizeAccessMode(customer.ont?.access_mode || customer.package?.access_mode);
    activationForm.ip_login = customer.ont?.ip_login || '192.168.1.1';
    activationForm.login_user = customer.ont?.login_user || 'admin';
    activationForm.login_password = customer.ont?.login_password || 'admin';
    activationForm.notes = '';
    activationForm.free_hotspot = !!customer.ont?.free_hotspot;
    activationForm.hotspot_user = customer.ont?.hotspot_user || '';
    activationForm.hotspot_password = customer.ont?.hotspot_password || '';
    activationForm.hotspot_vlan_id = customer.ont?.hotspot_vlan_id || defaultHsVlan || '';
    showActivationModal.value = true;
}

watch(() => activationForm.free_hotspot, (val) => {
    if (val && activeCustomer.value) {
        if (!activationForm.hotspot_vlan_id) {
            activationForm.hotspot_vlan_id = resolveDefaultHotspotVlan(activeCustomer.value) || '';
        }
        if (!activationForm.hotspot_user) {
            const cleanName = (activeCustomer.value.name || 'USER').replace(/[^a-zA-Z0-9]/g, '').slice(0, 8).toUpperCase();
            const randSuffix = Math.floor(10 + Math.random() * 90);
            activationForm.hotspot_user = cleanName + randSuffix;
            activationForm.hotspot_password = cleanName + randSuffix;
        }
    }
});

function submitActivation() {
    const isHs = ['HOTSPOT/MEMBER', 'HOTSPOT', 'MEMBER'].includes((activationForm.access_mode || '').toUpperCase());
    if (isHs) {
        const u = activationForm.pppoe_user || activationForm.hotspot_user;
        const p = activationForm.pppoe_password || activationForm.hotspot_password;
        if (u) {
            activationForm.hotspot_user = u;
            activationForm.pppoe_user = u;
        }
        if (p) {
            activationForm.hotspot_password = p;
            activationForm.pppoe_password = p;
        }
    }
    activationForm.post(`/customers/${activeCustomer.value.id}/activate`, {
        preserveScroll: true,
        onSuccess: () => {
            showActivationModal.value = false;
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

// Print Card Logic
const isPrintModalOpen = ref(false);

function openPrintModal() {
    isPrintModalOpen.value = true;
    document.body.classList.add('is-printing-customer-card');
}

function printCards() {
    document.body.classList.add('is-printing-customer-card');
    setTimeout(() => {
        window.print();
    }, 150);
}

watch(isPrintModalOpen, (isOpen) => {
    if (isOpen) {
        document.body.classList.add('is-printing-customer-card');
    } else {
        document.body.classList.remove('is-printing-customer-card');
    }
});

onUnmounted(() => {
    document.body.classList.remove('is-printing-customer-card');
    window.removeEventListener('scroll', handleWindowChange);
    window.removeEventListener('resize', handleWindowChange);
});

function getSelectedCustomerData() {
    return props.customers.data.filter(customer => selectedIds.value.includes(customer.id));
}

function getCardSalesInfo(customer) {
    if (!customer) return '-';
    const sales = customer.sales;
    if (!sales) return '-';
    const name = sales.name || '-';
    const phone = sales.phone || sales.whatsapp || sales.no_wa || sales.employee?.phone;
    if (phone) {
        return `${name} (${phone})`;
    }
    return name;
}

function getCardInstallationDate(customer) {
    if (!customer) return '-';
    // 1. Ambil dari penugasan teknisi (technician_schedules) tipe installation
    const schedules = customer.technician_schedules || customer.technicianSchedules || [];
    const installSched = schedules.find(s => s.type === 'installation' || s.type === 'instalasi') || schedules[0];
    if (installSched && installSched.scheduled_date) {
        return formatDate(installSched.scheduled_date);
    }
    // 2. Fallback cerdas: data instalasi atau tanggal terkait
    if (customer.installation_date) {
        return formatDate(customer.installation_date);
    }
    if (customer.ont && customer.ont.start_time) {
        return formatDate(customer.ont.start_time);
    }
    if (customer.activation_date) {
        return formatDate(customer.activation_date);
    }
    if (customer.registration_date) {
        return formatDate(customer.registration_date);
    }
    return formatDate(customer.created_at);
}

function formatDate(dateStr) {
    if (!dateStr) return '-';
    const str = String(dateStr).trim();
    let d;
    if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
        const [y, m, dayNum] = str.split('-').map(Number);
        d = new Date(y, m - 1, dayNum);
    } else {
        d = new Date(str);
    }
    if (isNaN(d.getTime())) return str;
    const day = String(d.getDate()).padStart(2, '0');
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${day} ${months[d.getMonth()]} ${d.getFullYear()}`;
}

function sanitizeScheduleNoteLines(noteLines) {
    let startDay = null;
    let startTotalMins = null;

    for (const line of noteLines) {
        const m = line.match(/^\[(\d{2}\/\d{2})\s+(\d{2}):(\d{2})\]/);
        if (m) {
            if (startDay === null || line.includes('Pemasangan dimulai')) {
                startDay = m[1];
                startTotalMins = parseInt(m[2], 10) * 60 + parseInt(m[3], 10);
                if (line.includes('Pemasangan dimulai')) break;
            }
        }
    }

    return noteLines.map(line => {
        return line.replace(/\(Durasi:\s*(\d+)\s*jam(?:\s*(\d+)\s*menit)?\)/gi, (full, hStr, mStr) => {
            const hours = parseInt(hStr, 10);
            const mins = mStr !== undefined ? parseInt(mStr, 10) : 0;
            if (hours < 24) return full;

            const endMatch = line.match(/^\[(\d{2}\/\d{2})\s+(\d{2}):(\d{2})\]/);
            if (endMatch && startDay && endMatch[1] === startDay && startTotalMins !== null) {
                const endTotalMins = parseInt(endMatch[2], 10) * 60 + parseInt(endMatch[3], 10);
                const diff = endTotalMins - startTotalMins;
                if (diff >= 0 && diff < 1440) {
                    const dHours = Math.floor(diff / 60);
                    const dMins = diff % 60;
                    if (dHours > 0) {
                        return `(Durasi: ${dHours} jam${dMins > 0 ? ' ' + dMins + ' menit' : ''})`;
                    }
                    return `(Durasi: ${Math.max(1, dMins)} menit)`;
                }
            }

            const remHours = hours % 24;
            if (remHours > 0 && remHours <= 5) {
                return `(Durasi: ${remHours} jam${mins > 0 ? ' ' + mins + ' menit' : ''})`;
            }
            return `(Durasi: ${mins > 0 ? mins : 10} menit)`;
        });
    });
}

function isScheduleLogOrNoteLine(text) {
    if (!text) return false;
    return (
        /^\[?\d{2}\/\d{2}\s+\d{2}:\d{2}\]?/.test(text) ||
        text.startsWith('[') ||
        text.startsWith('WiFi:') ||
        text.startsWith('---') ||
        text.startsWith('▶') ||
        text.startsWith('🔌') ||
        text.startsWith('📦') ||
        text.startsWith('📍') ||
        text.startsWith('⏹') ||
        text.includes('Pemasangan dimulai') ||
        text.includes('Pemasangan selesai') ||
        text.includes('ONT dipasang') ||
        text.includes('Material dipasang') ||
        text.includes('Port ODP dipilih')
    );
}

function isScheduleMetadataHeader(text) {
    if (!text) return true;
    return (
        text === 'ONT:' ||
        text === 'Material:' ||
        text === 'Jadwal pasang' ||
        text.startsWith('Material diambil dari Surat Jalan') ||
        text.startsWith('Alokasi Awal:') ||
        text.startsWith('Material Dikembalikan:') ||
        text.startsWith('Retur Gudang:')
    );
}

const installationNotes = computed(() => {
    if (!detailCustomer.value) return '';
    const schedule = detailCustomer.value.technician_schedules?.find(s => s.type === 'installation');
    if (!schedule || !schedule.notes) return '';
    const lines = schedule.notes.split('\n');
    const notesList = [];
    let inNoteSection = false;

    lines.forEach(line => {
        const text = line.trim();
        if (!text) return;

        if (text.startsWith('ONT: ') || text.startsWith('Material: ') || text.startsWith('Material Terpasang: ') || isScheduleMetadataHeader(text)) {
            inNoteSection = false;
            return;
        }

        if (text.toLowerCase().startsWith('catatan')) {
            inNoteSection = true;
            const cleanNote = text.replace(/^catatan[^:]*:\s*/i, '').trim();
            if (cleanNote && cleanNote !== 'Jadwal pasang') notesList.push(cleanNote);
        } else if (inNoteSection || isScheduleLogOrNoteLine(text)) {
            notesList.push(text);
        }
    });

    return sanitizeScheduleNoteLines(notesList).join('\n');
});

const hardwareItems = computed(() => {
    if (!detailCustomer.value) return [];
    const schedule = detailCustomer.value.technician_schedules?.find(s => s.type === 'installation');
    if (!schedule || !schedule.notes) return [];
    
    const lines = schedule.notes.split('\n');
    const items = [];
    let idCounter = 0;
    let inNoteSection = false;
    
    lines.forEach(line => {
        const text = line.trim();
        if (!text) return;
        if (text.startsWith('ONT: ')) {
            inNoteSection = false;
            const onts = text.replace('ONT: ', '').split(', ');
            onts.forEach(ont => {
                if (ont.trim()) items.push({ id: idCounter++, type: 'ONT', name: ont.trim() });
            });
        } else if (text.startsWith('Material: ') || text.startsWith('Material Terpasang: ')) {
            inNoteSection = false;
            const mats = text.replace(/^Material(\s+Terpasang)?:\s*/i, '').split(', ');
            mats.forEach(mat => {
                if (mat.trim()) items.push({ id: idCounter++, type: 'Material', name: mat.trim() });
            });
        } else if (text.toLowerCase().startsWith('catatan')) {
            inNoteSection = true;
        } else if (isScheduleMetadataHeader(text) || isScheduleLogOrNoteLine(text) || inNoteSection) {
            // Note, log, or transaction header — not hardware
        } else {
            items.push({ id: idCounter++, type: 'Material', name: text });
        }
    });
    return items;
});

const getAssignedTechnicians = (customer, type = 'installation') => {
    if (!customer?.technician_schedules) return '-';
    let schedules = customer.technician_schedules;
    if (type) {
        schedules = schedules.filter(s => s.type === type);
    }
    if (schedules.length === 0) return '-';
    const names = [];
    schedules.forEach(s => {
        const name = s.technician?.name;
        if (name && !names.includes(name)) {
            names.push(name);
        }
    });
    return names.join(', ') || '-';
};

const getAssignedTechnicianObjects = (customer, type = 'installation') => {
    if (!customer?.technician_schedules) return [];
    let schedules = customer.technician_schedules;
    if (type) {
        schedules = schedules.filter(s => s.type === type);
    }
    const techMap = new Map();
    schedules.forEach(s => {
        if (s.technician && !techMap.has(s.technician.id)) {
            techMap.set(s.technician.id, s.technician);
        }
    });
    return Array.from(techMap.values());
};

// ── Batal Pasang ───────────────────────────────────────────────
const showCancelModal = ref(false);
const cancelCustomer = ref(null);
const cancelReason = ref('');
const cancelDate = ref(new Date().toISOString().split('T')[0]);
const isCanceling = ref(false);

function openCancelModal(row) {
    cancelCustomer.value = row;
    cancelReason.value = '';
    cancelDate.value = new Date().toISOString().split('T')[0];
    showCancelModal.value = true;
}

function submitCancel() {
    if (!cancelCustomer.value || !cancelReason.value || !cancelDate.value) return;
    
    isCanceling.value = true;
    router.post(`/customers/${cancelCustomer.value.id}/cancel`, {
        cancel_stage: 'installing',
        cancel_reason: cancelReason.value,
        cancel_date: cancelDate.value
    }, {
        preserveScroll: true,
        onSuccess: () => {
            showCancelModal.value = false;
            cancelCustomer.value = null;
            cancelReason.value = '';
            selectedIds.value = [];
        },
        onFinish: () => {
            isCanceling.value = false;
        }
    });
}

// ── WhatsApp Notifikasi Teknisi ────────────────────────────────
const showTechnicianWaModal = ref(false);
const waCustomer = ref(null);
const waSelectedTechId = ref('all');
const waCustomMessage = ref('');
const waSending = ref(false);
const waSuccessStatus = ref('');
const waErrorStatus = ref('');
const waCopySuccess = ref(false);

function cleanPhoneNumber(phone) {
    if (!phone) return '';
    let cleaned = String(phone).replace(/[^0-9]/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.substring(1);
    }
    return cleaned;
}

function formatDateIndo(dateStr) {
    if (!dateStr) return '-';
    try {
        const str = String(dateStr).trim();
        let d;
        if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
            const [y, m, dayNum] = str.split('-').map(Number);
            d = new Date(y, m - 1, dayNum);
        } else {
            d = new Date(str);
        }
        if (isNaN(d.getTime())) return dateStr;
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric'
        });
    } catch (e) {
        return dateStr;
    }
}

function updateWaMessagePreview() {
    if (!waCustomer.value) return;
    const c = waCustomer.value;
    const latestSchedule = c.technician_schedules?.find(s => s.type === 'installation') || c.technician_schedules?.[0];
    const dateFormatted = latestSchedule?.scheduled_date ? formatDateIndo(latestSchedule.scheduled_date) : '-';
    const timeFormatted = String(latestSchedule?.scheduled_time || '10:00').substring(0, 5);
    const odpName = c.surveys?.[0]?.odp?.name || c.ont?.odp?.name || '-';
    const portOdp = c.ont?.port_number ? `Port ${c.ont.port_number}` : (c.surveys?.[0]?.port_number ? `Port ${c.surveys[0].port_number}` : '-');
    const distMeters = c.surveys?.[0]?.distance_meters || c.surveys?.[0]?.cable_distance;
    const cableDist = distMeters ? `${distMeters} meter` : '-';
    const notes = latestSchedule?.notes || '';
    const mapsLink = (c.latitude && c.longitude) ? `https://www.google.com/maps?q=${c.latitude},${c.longitude}` : (c.address_url || '');

    let techTarget = '{nama_teknisi}';
    if (waSelectedTechId.value !== 'all') {
        const t = getAssignedTechnicianObjects(c, 'installation').find(tech => tech.id == waSelectedTechId.value);
        if (t) techTarget = t.name;
    }

    let msg = `Halo Rekan Teknisi *${techTarget}*,\n`;
    msg += `Berikut penugasan *Jadwal Pasang Baru (PSB)*:\n\n`;
    msg += `👤 *Data Pelanggan:*\n`;
    msg += `• Nama: *${c.name}*\n`;
    msg += `• ID Pelanggan: ${c.customer_code || '-'}\n`;
    msg += `• No. HP / WhatsApp: ${c.phone || '-'}\n`;
    msg += `• Wilayah / Area: ${c.area || '-'}\n`;
    msg += `• Alamat: ${c.address || '-'}\n`;
    if (mapsLink) {
        msg += `• Titik Maps: ${mapsLink}\n`;
    }
    msg += `\n📦 *Paket & Waktu Pasang:*\n`;
    msg += `• Paket: *${c.package?.name || '-'}*\n`;
    msg += `• Tanggal Pasang: *${dateFormatted}*\n`;
    msg += `• Jam: *${timeFormatted}* WIB\n`;
    msg += `\n📡 *Data ODP / Jaringan:*\n`;
    msg += `• ODP: *${odpName}* (${portOdp})\n`;
    msg += `• Estimasi Kabel: ${cableDist}\n`;
    if (notes) {
        msg += `\n🔧 *Alokasi Perangkat & Material:*\n${notes}\n`;
    }
    msg += `\n━━━━━━━━━━━━━━━━━━━━\n`;
    msg += `⚡ _Silakan konfirmasi ke pelanggan sebelum berangkat ke lokasi. Tetap utamakan K3 & submit laporan selesai instalasi di sistem!_`;

    waCustomMessage.value = msg;
}

function openTechnicianWaModal(customer) {
    waCustomer.value = customer;
    waSelectedTechId.value = 'all';
    waSuccessStatus.value = '';
    waErrorStatus.value = '';
    waCopySuccess.value = false;
    updateWaMessagePreview();
    showTechnicianWaModal.value = true;
}

async function copyWaText() {
    try {
        await navigator.clipboard.writeText(waCustomMessage.value);
        waCopySuccess.value = true;
        setTimeout(() => {
            waCopySuccess.value = false;
        }, 3000);
    } catch (err) {
        console.error('Failed to copy text: ', err);
    }
}

function openWhatsAppDirect(tech) {
    if (!tech?.phone) {
        alert('Nomor HP teknisi ini belum diisi di sistem.');
        return;
    }
    const cleanPhone = cleanPhoneNumber(tech.phone);
    const resolvedMsg = waCustomMessage.value.replace(/\{nama_teknisi\}/g, tech.name);
    const url = `https://wa.me/${cleanPhone}?text=${encodeURIComponent(resolvedMsg)}`;
    window.open(url, '_blank');
}

async function sendWaViaGateway() {
    if (!waCustomer.value) return;
    waSending.value = true;
    waSuccessStatus.value = '';
    waErrorStatus.value = '';

    const payload = {
        custom_message: waCustomMessage.value,
        technician_ids: waSelectedTechId.value === 'all' 
            ? getAssignedTechnicianObjects(waCustomer.value, 'installation').map(t => t.id)
            : [parseInt(waSelectedTechId.value)]
    };

    try {
        const response = await axios.post(`/customers/${waCustomer.value.id}/notify-technician-wa`, payload);
        if (response.data?.success) {
            waSuccessStatus.value = response.data.message || 'Pemberitahuan WhatsApp berhasil dikirim ke teknisi!';
        } else {
            waErrorStatus.value = response.data.message || 'Gagal mengirim melalui Gateway. Silakan gunakan tombol Chat WA langsung.';
        }
    } catch (error) {
        console.error('Error sending WA notification:', error);
        waErrorStatus.value = error.response?.data?.message || 'Terjadi kesalahan saat menghubungi server gateway. Silakan gunakan tombol Chat WA langsung.';
    } finally {
        waSending.value = false;
    }
}

</script>
