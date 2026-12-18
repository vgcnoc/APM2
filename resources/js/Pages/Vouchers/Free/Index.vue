<template>
    <AppLayout title="Data Voucher Gratis" subtitle="Kelola dan generate voucher hotspot gratis">

        <!-- EXECUTIVE KPI STATS CARDS -->
        <div v-if="can('voucher_free_card_stats')" class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-3.5 sm:gap-4 mb-6">
            <!-- Card 1: Total Voucher Gratis -->
            <div 
                @click="filterByStatus('')" 
                :class="currentTab === 'vouchers' && statusFilter === '' && !search ? 'ring-2 ring-emerald-500 border-emerald-500 bg-emerald-50/30' : 'border-gray-200 bg-white hover:border-emerald-300 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-emerald-800 uppercase tracking-wider">Total Voucher Gratis</span>
                    <div class="w-8 h-8 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-black text-gray-900 tracking-tight">
                        {{ Number(stats?.total || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-emerald-700 font-semibold mt-0.5 flex items-center gap-1">
                        <span>🎁 Kuota Bebas Biaya (Rp 0)</span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Tersedia -->
            <div 
                @click="filterByStatus('available')" 
                :class="currentTab === 'vouchers' && statusFilter === 'available' ? 'ring-2 ring-blue-500 border-blue-500 bg-blue-50/30' : 'border-gray-200 bg-white hover:border-blue-300 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-blue-700 uppercase tracking-wider">Tersedia</span>
                    <div class="w-8 h-8 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-black text-blue-900 tracking-tight">
                        {{ Number(stats?.available || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-blue-600 font-medium mt-0.5">
                        Siap dibagikan & login
                    </div>
                </div>
            </div>

            <!-- Card 3: Digunakan & Online -->
            <div 
                @click="filterByStatus('used')" 
                :class="currentTab === 'vouchers' && statusFilter === 'used' ? 'ring-2 ring-purple-500 border-purple-500 bg-purple-50/30' : 'border-gray-200 bg-white hover:border-purple-300 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-purple-700 uppercase tracking-wider">Digunakan</span>
                    <div class="w-8 h-8 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-black text-purple-900 tracking-tight">
                        {{ Number(stats?.used || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] font-semibold mt-1 flex items-center gap-1.5 flex-wrap">
                        <button 
                            type="button"
                            @click.stop="filterByStatus('online')"
                            :class="currentTab === 'vouchers' && statusFilter === 'online' ? 'bg-emerald-600 text-white shadow-2xs font-bold' : 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer"
                            title="Filter Hanya Voucher Online"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="currentTab === 'vouchers' && statusFilter === 'online' ? 'bg-white' : 'bg-emerald-500 animate-pulse'"></span>
                            {{ Number(stats?.online || 0) }} Online
                        </button>
                        <button 
                            type="button"
                            @click.stop="filterByStatus('offline')"
                            :class="currentTab === 'vouchers' && statusFilter === 'offline' ? 'bg-rose-600 text-white shadow-2xs font-bold' : 'bg-rose-100 text-rose-800 hover:bg-rose-200'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer"
                            title="Filter Hanya Voucher Offline"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="currentTab === 'vouchers' && statusFilter === 'offline' ? 'bg-white' : 'bg-rose-500'"></span>
                            {{ Number(stats?.offline || 0) }} Offline
                        </button>
                    </div>
                </div>
            </div>

            <!-- Card 4: Expired -->
            <div 
                @click="switchTab('expired')" 
                :class="currentTab === 'expired' ? 'ring-2 ring-rose-500 border-rose-500 bg-rose-50/40 shadow-sm' : 'border-gray-200 bg-white hover:border-rose-300 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-rose-700 uppercase tracking-wider">Expired</span>
                    <div class="w-8 h-8 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-black text-rose-900 tracking-tight">
                        {{ Number(stats?.expired || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-rose-600 font-medium mt-0.5">
                        Durasi masa aktif habis
                    </div>
                </div>
            </div>

            <!-- Card 5: Pelanggan ONT -->
            <div 
                v-if="can('voucher_free_tab_customers')"
                @click="switchTab('customers')" 
                :class="currentTab === 'customers' ? 'ring-2 ring-indigo-500 border-indigo-500 bg-indigo-50/30' : 'border-gray-200 bg-white hover:border-indigo-300 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between col-span-2 sm:col-span-1 lg:col-span-1"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-bold text-indigo-700 uppercase tracking-wider">Pelanggan ONT</span>
                    <div class="w-8 h-8 rounded-xl bg-indigo-50 text-indigo-600 flex items-center justify-center shrink-0 group-hover:scale-110 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-black text-indigo-900 tracking-tight">
                        {{ Number(stats?.customer_count || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] font-semibold mt-1 flex items-center gap-1.5 flex-wrap">
                        <button 
                            type="button"
                            @click.stop="filterCustomerByConnection('online')"
                            :class="currentTab === 'customers' && connectionStatusFilter === 'online' ? 'bg-emerald-600 text-white shadow-2xs font-bold' : 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer"
                            title="Filter Pelanggan ONT Online"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="currentTab === 'customers' && connectionStatusFilter === 'online' ? 'bg-white' : 'bg-emerald-500 animate-pulse'"></span>
                            {{ Number(stats?.ont_online || 0) }} Online
                        </button>
                        <button 
                            type="button"
                            @click.stop="filterCustomerByConnection('offline')"
                            :class="currentTab === 'customers' && connectionStatusFilter === 'offline' ? 'bg-rose-600 text-white shadow-2xs font-bold' : 'bg-rose-100 text-rose-800 hover:bg-rose-200'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer"
                            title="Filter Pelanggan ONT Offline"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="currentTab === 'customers' && connectionStatusFilter === 'offline' ? 'bg-white' : 'bg-rose-500'"></span>
                            {{ Number(stats?.ont_offline || 0) }} Offline
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MAIN SUB-TAB NAVIGATION & ACTION BUTTONS -->
        <div class="mb-6 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-2.5 rounded-2xl border border-gray-200 shadow-2xs">
            <!-- Tab Buttons -->
            <div class="flex items-center gap-1.5 w-full sm:w-auto overflow-x-auto pb-1 sm:pb-0">
                <button 
                    v-if="can('voucher_free_tab_generated') || can('menu_vouchers_free')"
                    @click="switchTab('vouchers')"
                    :class="currentTab === 'vouchers' 
                        ? 'bg-emerald-600 text-white shadow-xs font-bold' 
                        : 'text-gray-600 hover:text-emerald-700 hover:bg-emerald-50/60 font-semibold'"
                    class="px-4 py-2 rounded-xl text-xs sm:text-sm flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                    </svg>
                    <span>Voucher Gratis (Hasil Generate)</span>
                    <span 
                        :class="currentTab === 'vouchers' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'"
                        class="px-2 py-0.5 text-[11px] font-bold rounded-full"
                    >
                        {{ Number(stats?.total || 0).toLocaleString('id-ID') }}
                    </span>
                </button>

                <button 
                    v-if="can('voucher_free_tab_customers')"
                    @click="switchTab('customers')"
                    :class="currentTab === 'customers' 
                        ? 'bg-indigo-600 text-white shadow-xs font-bold' 
                        : 'text-gray-600 hover:text-indigo-700 hover:bg-indigo-50/60 font-semibold'"
                    class="px-4 py-2 rounded-xl text-xs sm:text-sm flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.75 17L9 20l-1 1h8l-1-1-.75-3M3 13h18M5 17h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                    </svg>
                    <span>Hotspot Pelanggan ONT (Aktivasi)</span>
                    <span 
                        :class="currentTab === 'customers' ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-700'"
                        class="px-2 py-0.5 text-[11px] font-bold rounded-full"
                    >
                        {{ Number(stats?.customer_count || 0).toLocaleString('id-ID') }}
                    </span>
                </button>

                <!-- TAB 3: VOUCHER EXPIRED -->
                <button 
                    @click="switchTab('expired')"
                    :class="currentTab === 'expired' 
                        ? 'bg-rose-600 text-white shadow-xs font-bold' 
                        : 'text-gray-600 hover:text-rose-700 hover:bg-rose-50/60 font-semibold'"
                    class="px-4 py-2 rounded-xl text-xs sm:text-sm flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span>Voucher Expired</span>
                    <span 
                        :class="currentTab === 'expired' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-800'"
                        class="px-2 py-0.5 text-[11px] font-bold rounded-full"
                    >
                        {{ Number(stats?.expired || 0).toLocaleString('id-ID') }}
                    </span>
                </button>
            </div>

            <!-- Action Buttons (Print & Generate / Expired Actions) -->
            <div class="flex items-center gap-2 w-full sm:w-auto justify-end flex-wrap">
                <!-- EXPIRED TAB ACTIONS -->
                <template v-if="currentTab === 'expired'">
                    <button 
                        @click="triggerCheckExpired"
                        :disabled="checkingExpired"
                        class="px-3.5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs sm:text-sm font-semibold shadow-xs flex items-center gap-1.5 transition-colors disabled:opacity-50 cursor-pointer"
                        title="Audit & sinkronkan voucher yang durasi masa aktifnya sudah habis"
                    >
                        <svg class="w-4 h-4" :class="{ 'animate-spin': checkingExpired }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>{{ checkingExpired ? 'Memeriksa...' : 'Cek Masa Aktif' }}</span>
                    </button>

                    <button 
                        v-if="selectedVouchers.length > 0 && can('vouchers_free_delete')" 
                        @click="bulkDelete" 
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs sm:text-sm font-semibold shadow-xs flex items-center gap-2 transition-colors animate-fade-in cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span>Hapus Terpilih ({{ selectedVouchers.length }})</span>
                    </button>

                    <button 
                        v-if="Number(stats?.expired || 0) > 0 && can('vouchers_free_delete')"
                        @click="cleanAllExpired"
                        class="px-3.5 py-2 bg-rose-700 hover:bg-rose-800 text-white rounded-xl text-xs sm:text-sm font-bold shadow-md shadow-rose-700/20 flex items-center gap-2 transition-all hover:scale-[1.02] active:scale-[0.98] cursor-pointer"
                        title="Hapus semua voucher gratis yang sudah expired dari database dan RADIUS"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span>Bersihkan Semua Expired</span>
                    </button>
                </template>

                <!-- VOUCHERS TAB ACTIONS -->
                <template v-else-if="currentTab === 'vouchers'">
                    <!-- Bulk Print Button -->
                    <button 
                        v-if="selectedVouchers.length > 0 && can('vouchers_free_print')" 
                        @click="printSelected" 
                        class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs sm:text-sm font-semibold shadow-xs flex items-center gap-2 transition-colors animate-fade-in cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                        </svg>
                        <span>Cetak ({{ selectedVouchers.length }})</span>
                    </button>

                    <!-- Bulk Delete Button -->
                    <button 
                        v-if="selectedVouchers.length > 0 && can('vouchers_free_delete')" 
                        @click="bulkDelete" 
                        class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs sm:text-sm font-semibold shadow-xs flex items-center gap-2 transition-colors animate-fade-in cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span>Hapus ({{ selectedVouchers.length }})</span>
                    </button>

                    <!-- Main Generate Voucher Gratis Button -->
                    <button 
                        v-if="can('vouchers_free_create')"
                        @click="openGenerateModal" 
                        class="px-4 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white rounded-xl text-xs sm:text-sm font-bold shadow-md shadow-emerald-600/20 flex items-center gap-2 transition-all hover:scale-[1.02] active:scale-[0.98] cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/>
                        </svg>
                        <span>Generate Voucher Gratis</span>
                    </button>
                </template>
            </div>
        </div>

        <!-- ========================================================================================= -->
        <!-- SUB-TAB 1 & 3: DAFTAR VOUCHER GRATIS (HASIL GENERATE) & EXPIRED -->
        <!-- ========================================================================================= -->
        <div v-if="currentTab === 'vouchers' || currentTab === 'expired'" class="space-y-4">
            <!-- BANNER KHUSUS TAB EXPIRED -->
            <div v-if="currentTab === 'expired'" class="bg-gradient-to-r from-rose-50 via-red-50 to-amber-50 border border-rose-200 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="p-3 bg-rose-600 text-white rounded-xl shadow-xs shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-bold text-gray-900">Data Voucher Gratis Kedaluwarsa (Expired)</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-200">Masa Aktif Habis</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200">Sesi Terputus</span>
                        </div>
                        <p class="text-xs text-gray-600 mt-1">
                            Daftar voucher gratis yang durasi masa aktifnya telah habis berdasarkan profil hotspot atau pemakaian sesi VizBillRadius.
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button 
                        @click="triggerCheckExpired"
                        :disabled="checkingExpired"
                        class="px-3.5 py-2 bg-white hover:bg-amber-50 text-amber-800 rounded-xl text-xs font-bold border border-amber-200 shadow-2xs flex items-center gap-1.5 transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        <svg class="w-4 h-4" :class="{ 'animate-spin': checkingExpired }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>{{ checkingExpired ? 'Memeriksa...' : 'Cek Masa Aktif Sekarang' }}</span>
                    </button>
                </div>
            </div>

            <!-- FILTER BAR & SEGMENTED PILLS -->
            <div class="flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3">
                <!-- Segmented Filter Pills for Vouchers (Hanya tampil di tab vouchers) -->
                <div v-if="currentTab === 'vouchers'" class="flex items-center gap-1.5 p-1 bg-gray-100 rounded-2xl border border-gray-200 shadow-2xs overflow-x-auto shrink-0">
                    <!-- Tab: Semua -->
                    <button 
                        type="button" 
                        @click="setVoucherStatus('')"
                        :class="statusFilter === '' 
                            ? 'bg-white text-emerald-900 shadow-xs font-bold border border-gray-200' 
                            : 'text-gray-600 hover:text-gray-900 hover:bg-white/60 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span>Semua</span>
                        <span 
                            :class="statusFilter === '' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-200 text-gray-700'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.total || 0).toLocaleString('id-ID') }}
                        </span>
                    </button>

                    <!-- Tab: Tersedia -->
                    <button 
                        type="button" 
                        @click="setVoucherStatus('available')"
                        :class="statusFilter === 'available' 
                            ? 'bg-blue-600 text-white shadow-xs font-bold border border-blue-700' 
                            : 'text-blue-800 hover:bg-blue-100/70 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span>Tersedia</span>
                        <span 
                            :class="statusFilter === 'available' ? 'bg-white/20 text-white' : 'bg-blue-100 text-blue-800'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.available || 0).toLocaleString('id-ID') }}
                        </span>
                    </button>

                    <!-- Tab: 🟢 Online -->
                    <button 
                        v-if="can('voucher_free_filter_connection')"
                        type="button" 
                        @click="setVoucherStatus('online')"
                        :class="statusFilter === 'online' 
                            ? 'bg-emerald-600 text-white shadow-xs font-bold border border-emerald-700' 
                            : 'text-emerald-800 hover:bg-emerald-100/70 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span class="w-2 h-2 rounded-full" :class="statusFilter === 'online' ? 'bg-white' : 'bg-emerald-500 animate-pulse'"></span>
                        <span>🟢 Sesi Online</span>
                        <span 
                            :class="statusFilter === 'online' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.online || 0) }}
                        </span>
                    </button>

                    <!-- Tab: 🔴 Offline -->
                    <button 
                        v-if="can('voucher_free_filter_connection')"
                        type="button" 
                        @click="setVoucherStatus('offline')"
                        :class="statusFilter === 'offline' 
                            ? 'bg-rose-600 text-white shadow-xs font-bold border border-rose-700' 
                            : 'text-rose-800 hover:bg-rose-100/70 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span class="w-2 h-2 rounded-full" :class="statusFilter === 'offline' ? 'bg-white' : 'bg-rose-500'"></span>
                        <span>🔴 Sesi Offline</span>
                        <span 
                            :class="statusFilter === 'offline' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-800'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.offline || 0) }}
                        </span>
                    </button>

                    <!-- Tab: Expired (Langsung beralih ke Sub-Tab Expired) -->
                    <button 
                        type="button" 
                        @click="switchTab('expired')"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer text-gray-700 hover:bg-rose-50/70 hover:text-rose-800 font-semibold border border-transparent"
                    >
                        <span>Expired</span>
                        <span class="px-2 py-0.5 text-[11px] font-extrabold rounded-full bg-rose-100 text-rose-800">
                            {{ Number(stats?.expired || 0).toLocaleString('id-ID') }}
                        </span>
                    </button>
                </div>

                <!-- Indikator Tab Expired Aktif -->
                <div v-else class="flex items-center gap-2 shrink-0">
                    <span class="px-3.5 py-1.5 rounded-xl text-xs font-bold bg-rose-100 text-rose-900 border border-rose-300 flex items-center gap-1.5 shadow-2xs">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        Menampilkan Voucher Status: Expired ({{ Number(stats?.expired || 0).toLocaleString('id-ID') }})
                    </span>
                </div>

                <div class="flex flex-wrap items-center gap-2 flex-1 justify-end">
                    <!-- Search Input -->
                    <div class="relative flex-1 min-w-[200px] max-w-sm">
                        <input 
                            v-model="search" 
                            type="text" 
                            placeholder="Cari kode / username / nama..." 
                            class="w-full pl-10 pr-4 py-2 bg-white border border-gray-300 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 text-sm shadow-2xs"
                            @keyup.enter="doFilterVouchers"
                        >
                        <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>

                    <!-- Profile Filter -->
                    <select v-model="profileFilter" @change="doFilterVouchers" class="bg-white border-gray-300 rounded-xl text-sm shadow-2xs focus:ring-emerald-500 focus:border-emerald-500 max-w-[200px]">
                        <option value="">Semua Profil</option>
                        <option v-for="prof in (freeProfiles?.length ? freeProfiles : allProfiles)" :key="prof.id" :value="prof.id">
                            {{ prof.name }} ({{ prof.duration || 'Unlimited' }})
                        </option>
                    </select>

                    <!-- Reset Filter Button -->
                    <button 
                        v-if="search || statusFilter || profileFilter" 
                        @click="resetVoucherFilter" 
                        class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-2xs shrink-0 cursor-pointer"
                        title="Reset Filter"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- VISUAL COLOR INDICATOR LEGEND (Hanya jika di tab vouchers) -->
            <div v-if="currentTab === 'vouchers' && can('voucher_free_color_indicator')" class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 bg-gray-50/90 dark:bg-slate-800/80 rounded-xl border border-gray-200 dark:border-slate-700 text-xs shadow-2xs">
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="font-bold text-gray-700 dark:text-gray-300 text-[11px] uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-gray-500 dark:text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                        Indikator Barisan:
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-blue-50 dark:bg-blue-900/40 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-800 font-bold text-[11px]">
                        <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                        Barisan Biru/Netral = Tersedia ({{ stats?.available || 0 }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-100 dark:bg-emerald-900/40 text-emerald-900 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 font-bold text-[11px]">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Barisan Hijau = Sesi Online ({{ stats?.online || 0 }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-rose-100 dark:bg-rose-900/40 text-rose-900 dark:text-rose-300 border border-rose-300 dark:border-rose-800 font-bold text-[11px]">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        Barisan Merah = Sesi Offline ({{ stats?.offline || 0 }})
                    </span>
                </div>
                <div class="text-[11px] text-gray-500 dark:text-gray-400">
                    Status sesi voucher real-time VizBillRadius
                </div>
            </div>

            <!-- TABLE OF GENERATED FREE VOUCHERS / EXPIRED VOUCHERS -->
            <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-xs border border-gray-200 dark:border-slate-700 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                        <thead class="bg-gray-50/80 dark:bg-slate-900/50">
                            <tr>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider w-10">
                                    <input 
                                        type="checkbox" 
                                        @change="toggleSelectAll" 
                                        :checked="isAllSelected" 
                                        class="rounded border-gray-300 text-emerald-600 shadow-xs focus:ring-emerald-500"
                                    >
                                </th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Kode / User</th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Password</th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Profil Hotspot</th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Penerima / Pelanggan</th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Status & Sesi</th>
                                <th class="px-5 py-3.5 text-left text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Masa Aktif & Kedaluwarsa</th>
                                <th class="px-5 py-3.5 text-right text-xs font-bold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-800 divide-y divide-gray-100 dark:divide-slate-700/50">
                            <tr 
                                v-for="voucher in vouchers.data" 
                                :key="voucher.id" 
                                :class="[
                                    voucher.status === 'expired'
                                        ? 'bg-rose-50/40 dark:bg-rose-950/20 hover:bg-rose-100/60 dark:hover:bg-rose-950/40 border-l-4 border-l-rose-500'
                                        : voucher.status === 'used'
                                            ? (isVoucherOnline(voucher) 
                                                ? 'bg-emerald-50/80 dark:bg-emerald-950/40 hover:bg-emerald-100/90 dark:hover:bg-emerald-950/60 border-l-4 border-l-emerald-500' 
                                                : 'bg-rose-50/75 dark:bg-rose-950/40 hover:bg-rose-100/80 dark:hover:bg-rose-950/60 border-l-4 border-l-rose-500')
                                            : 'bg-white dark:bg-slate-800 hover:bg-blue-50/30 dark:hover:bg-slate-750 border-l-4 border-l-blue-400'
                                ]"
                                class="transition-colors"
                            >
                                <td class="px-5 py-4">
                                    <input 
                                        type="checkbox" 
                                        v-model="selectedVouchers" 
                                        :value="voucher.id" 
                                        class="rounded border-gray-300 text-emerald-600 shadow-xs focus:ring-emerald-500"
                                    >
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-mono font-bold text-gray-900 tracking-wide">{{ voucher.code }}</span>
                                        <button 
                                            @click="copyText(voucher.code, 'Kode voucher')" 
                                            class="text-gray-400 hover:text-emerald-600 transition-colors p-1" 
                                            title="Salin Kode"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                    <div v-if="voucher.username && voucher.username !== voucher.code" class="text-xs text-gray-500 font-mono mt-0.5">
                                        User: {{ voucher.username }}
                                    </div>
                                    <div class="flex items-center gap-1.5 mt-1.5">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                            🎁 Gratis (Rp 0)
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-mono text-gray-700 bg-gray-50 px-2 py-1 rounded border border-gray-200">{{ voucher.password }}</span>
                                        <button 
                                            @click="copyText(voucher.password, 'Password')" 
                                            class="text-gray-400 hover:text-emerald-600 transition-colors p-1" 
                                            title="Salin Password"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">{{ voucher.profile?.name || 'Profil Khusus' }}</div>
                                    <div class="text-xs text-gray-500 flex items-center gap-1.5 mt-0.5">
                                        <span class="font-semibold text-gray-700">Durasi: {{ voucher.profile?.duration || 'Tanpa Batas' }}</span>
                                        <span v-if="voucher.profile?.limit_rate" class="text-[10px] bg-purple-50 text-purple-700 font-mono px-1.5 py-0.2 rounded border border-purple-200">
                                            {{ voucher.profile.limit_rate }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div v-if="voucher.buyer_name || voucher.buyer_phone" class="flex flex-col items-start gap-0.5">
                                        <span class="text-xs font-bold text-gray-900 flex items-center gap-1">
                                            <svg class="w-3.5 h-3.5 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            {{ voucher.buyer_name || 'Tanpa Nama' }}
                                        </span>
                                        <span v-if="voucher.buyer_phone" class="text-[11px] text-gray-500 font-mono flex items-center gap-1">
                                            <span>📱</span> {{ voucher.buyer_phone }}
                                        </span>
                                    </div>
                                    <div v-else-if="voucher.customer" class="flex flex-col items-start gap-1">
                                        <div class="text-sm font-semibold text-indigo-700 hover:underline">
                                            {{ voucher.customer.name }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 font-mono">
                                            ID: {{ voucher.customer.customer_id }}
                                        </div>
                                    </div>
                                    <div v-else-if="voucher.reseller" class="flex flex-col items-start gap-1">
                                        <span class="text-xs font-medium text-gray-700 bg-gray-100 px-2 py-0.5 rounded">
                                            Mitra: {{ voucher.reseller.customer?.name || ('Reseller #' + voucher.reseller.id) }}
                                        </span>
                                    </div>
                                    <div v-else>
                                        <span class="inline-flex items-center gap-1 text-xs text-gray-600 bg-gray-50 border border-gray-200 px-2 py-0.5 rounded-lg">
                                            <span>🏢 Bebas (Promosi/Trial)</span>
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1.5">
                                        <!-- Primary Status -->
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span 
                                                v-if="voucher.status === 'available'" 
                                                class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-100 text-blue-800 border border-blue-200"
                                            >
                                                TERSEDIA
                                            </span>
                                            <span 
                                                v-else-if="voucher.status === 'used'" 
                                                class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-100 text-purple-800 border border-purple-200"
                                            >
                                                DIGUNAKAN
                                            </span>
                                            <span 
                                                v-else 
                                                class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200"
                                            >
                                                EXPIRED
                                            </span>

                                            <span v-if="!voucher.is_active && voucher.status !== 'expired'" class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200 uppercase">
                                                Nonaktif
                                            </span>
                                        </div>

                                        <!-- RADIUS Live Sesi Online Mandiri -->
                                        <div v-if="voucher.status !== 'expired'" class="w-full mt-0.5">
                                            <div v-if="isVoucherOnline(voucher)" class="flex flex-col gap-1 bg-emerald-50/90 border border-emerald-300 rounded-xl p-2 shadow-2xs min-w-[210px]">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span class="inline-flex items-center gap-1.5 text-xs font-extrabold text-emerald-800">
                                                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                        SESI ONLINE
                                                    </span>
                                                    <span v-if="voucher.online_session?.uptime" class="text-[10px] font-bold text-emerald-900 bg-emerald-200/70 px-1.5 py-0.5 rounded font-mono">
                                                        ⏱️ {{ formatSeconds(voucher.online_session.uptime) }}
                                                    </span>
                                                </div>
                                                <div class="text-[11px] font-mono text-gray-700 flex flex-col gap-0.5 mt-0.5">
                                                    <div v-if="voucher.online_session?.ip_address && voucher.online_session.ip_address !== '-'" class="flex items-center gap-1 text-gray-800">
                                                        <span class="text-gray-400 font-sans font-semibold text-[10px]">IP:</span>
                                                        <span class="font-bold text-emerald-950">{{ voucher.online_session.ip_address }}</span>
                                                    </div>
                                                    <div v-if="voucher.online_session?.mac_address && voucher.online_session.mac_address !== '-'" class="flex items-center gap-1 text-gray-700">
                                                        <span class="text-gray-400 font-sans font-semibold text-[10px]">MAC:</span>
                                                        <span>{{ voucher.online_session.mac_address }}</span>
                                                    </div>
                                                    <div v-if="voucher.online_session?.download || voucher.online_session?.upload" class="flex items-center gap-1.5 text-[10px] text-gray-600 mt-0.5 font-sans font-semibold">
                                                        <span class="text-emerald-700 font-mono">⬇️ {{ formatBytes(voucher.online_session.download) }}</span>
                                                        <span class="text-gray-300">|</span>
                                                        <span class="text-indigo-700 font-mono">⬆️ {{ formatBytes(voucher.online_session.upload) }}</span>
                                                    </div>
                                                </div>
                                            </div>
                                            <div v-else-if="voucher.status === 'used'" class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-800 bg-rose-100/80 px-2.5 py-1 rounded-xl border border-rose-200 shadow-2xs">
                                                <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                                <span>🔴 Sesi Terputus (Offline)</span>
                                            </div>
                                            <div v-else class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 bg-slate-100 px-2.5 py-1 rounded-xl border border-slate-200 shadow-2xs">
                                                <span class="w-2 h-2 rounded-full bg-blue-400"></span>
                                                <span>⚪ Standby (Belum Login)</span>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <!-- KOLOM MASA AKTIF & KEDALUWARSA -->
                                <td class="px-5 py-4 whitespace-nowrap text-xs">
                                    <div v-if="voucher.status === 'expired'" class="flex flex-col items-start gap-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                            <svg class="w-3 h-3 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Kedaluwarsa
                                        </span>
                                        <div class="text-xs font-bold text-rose-900">
                                            {{ formatDateTime(voucher.used_at || voucher.updated_at) }}
                                        </div>
                                        <div class="text-[11px] text-gray-500">
                                            Durasi: {{ voucher.profile?.duration || '-' }}
                                        </div>
                                    </div>
                                    <div v-else-if="voucher.status === 'used'" class="flex flex-col items-start gap-1">
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 border border-purple-200">
                                            <svg class="w-3 h-3 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                            Mulai Aktif
                                        </span>
                                        <div class="text-xs font-semibold text-gray-800">
                                            {{ formatDateTime(voucher.used_at) }}
                                        </div>
                                        <div v-if="getExpireEstimate(voucher)" class="text-[10px] font-bold text-amber-800 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">
                                            Habis: {{ getExpireEstimate(voucher) }}
                                        </div>
                                        <div v-else-if="isUnlimitedDuration(voucher.profile?.duration)" class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
                                            ♾️ Tanpa Batas Waktu
                                        </div>
                                    </div>
                                    <div v-else class="flex flex-col items-start gap-0.5">
                                        <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-blue-700 bg-blue-50 px-2 py-0.5 rounded border border-blue-200">
                                            Belum Digunakan
                                        </span>
                                        <div class="text-[11px] text-gray-600 font-medium mt-0.5">
                                            Durasi: {{ voucher.profile?.duration || 'Tanpa Batas' }}
                                        </div>
                                        <div class="text-[10px] text-gray-400">
                                            Dibuat: {{ formatDateTime(voucher.created_at) }}
                                        </div>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-right text-xs font-semibold">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <!-- 0. Detail / View Voucher Modal -->
                                        <button 
                                            @click="openDetailModal(voucher)" 
                                            class="p-1.5 text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 cursor-pointer" 
                                            title="Lihat Detail Lengkap Voucher & Sesi"
                                        >
                                            <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>

                                        <!-- 1. Putuskan Sesi / Kick CoA (Hanya muncul jika voucher sedang ONLINE) -->
                                        <button 
                                            v-if="isVoucherOnline(voucher)"
                                            @click="kickVoucherSession(voucher)" 
                                            :disabled="kickingVoucher === voucher.id"
                                            class="p-1.5 text-white bg-rose-600 hover:bg-rose-700 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 disabled:opacity-50 cursor-pointer" 
                                            title="Putuskan Sesi Aktif (Kick CoA Disconnect)"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                        </button>

                                        <!-- 2. Reset Binding MAC / Buka Kunci Perangkat -->
                                        <button 
                                            v-if="voucher.status !== 'expired'"
                                            @click="resetVoucherMac(voucher)" 
                                            :disabled="resettingMac === voucher.id"
                                            class="p-1.5 text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 disabled:opacity-50 cursor-pointer" 
                                            title="Reset Binding MAC (Buka Kunci Perangkat Lain)"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                        </button>

                                        <!-- 3. Edit Voucher (Password, Profil, Nama/No HP Penerima) -->
                                        <button 
                                            v-if="voucher.status !== 'expired'"
                                            @click="openEditModal(voucher)" 
                                            class="p-1.5 text-teal-700 bg-teal-50 hover:bg-teal-100 border border-teal-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 cursor-pointer" 
                                            title="Edit Voucher (Password / Penerima / Profil)"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>

                                        <!-- 4. Cetak Satuan -->
                                        <button 
                                            v-if="can('vouchers_free_print')"
                                            @click="printSingle(voucher.id)" 
                                            class="p-1.5 text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 cursor-pointer" 
                                            title="Cetak Voucher Gratis"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </button>

                                        <!-- 5. Toggle Status (Jika belum expired) -->
                                        <button 
                                            v-if="voucher.status !== 'expired' && can('vouchers_free_toggle')"
                                            @click="toggleStatus(voucher)" 
                                            :disabled="toggling === voucher.id"
                                            :class="voucher.is_active ? 'text-amber-700 bg-amber-50 hover:bg-amber-100 border-amber-200' : 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border-emerald-200'"
                                            class="p-1.5 rounded-lg border shadow-2xs transition-all hover:scale-105 active:scale-95 disabled:opacity-50 cursor-pointer"
                                            :title="voucher.is_active ? 'Nonaktifkan Voucher' : 'Aktifkan Voucher'"
                                        >
                                            <svg v-if="voucher.is_active" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </button>

                                        <!-- 6. Tandai Expired Manual (Jika belum expired) -->
                                        <button 
                                            v-if="voucher.status !== 'expired'"
                                            @click="forceExpireVoucher(voucher)" 
                                            :disabled="expiringVoucher === voucher.id"
                                            class="p-1.5 text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95 disabled:opacity-50 cursor-pointer" 
                                            title="Tandai Expired & Putuskan Koneksi Sekarang"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </button>

                                        <!-- 7. Hapus Voucher -->
                                        <button 
                                            v-if="can('vouchers_free_delete')"
                                            @click="deleteVoucher(voucher.id)" 
                                            class="p-1.5 text-red-600 hover:text-red-700 hover:bg-red-50 rounded-lg transition-all hover:scale-105 active:scale-95 cursor-pointer" 
                                            title="Hapus Voucher Gratis"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!vouchers.data || vouchers.data.length === 0">
                                <td colspan="8" class="px-6 py-12 text-center text-gray-500">
                                    <!-- Empty State Khusus Tab Expired -->
                                    <div v-if="currentTab === 'expired'" class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                        <div class="w-14 h-14 rounded-2xl bg-rose-50 text-rose-600 flex items-center justify-center mb-3">
                                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </div>
                                        <h3 class="text-base font-bold text-gray-900 mb-1">Tidak Ada Voucher Gratis yang Expired</h3>
                                        <p class="text-xs text-gray-500 mb-4">Semua voucher gratis yang telah dibuat saat ini masih aktif atau belum digunakan.</p>
                                        <button 
                                            @click="triggerCheckExpired"
                                            :disabled="checkingExpired"
                                            class="px-4 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-bold shadow-xs transition-all flex items-center gap-1.5 cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': checkingExpired }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>Periksa Masa Aktif Sekarang</span>
                                        </button>
                                    </div>

                                    <!-- Empty State Khusus Tab Vouchers -->
                                    <div v-else class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                        <div class="w-14 h-14 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mb-3">
                                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                        </div>
                                        <h3 class="text-base font-bold text-gray-900 mb-1">Belum Ada Voucher Gratis yang Di-generate</h3>
                                        <p class="text-xs text-gray-500 mb-4">Mulai buat voucher hotspot gratis untuk kebutuhan promosi, trial kuota, atau pelanggan ONT dengan tombol di bawah.</p>
                                        <button 
                                            v-if="can('vouchers_free_create')"
                                            @click="openGenerateModal" 
                                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all cursor-pointer"
                                        >
                                            + Generate Voucher Gratis Sekarang
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION FOR VOUCHERS -->
                <div class="bg-gray-50/80 px-6 py-3.5 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3" v-if="vouchers.links && vouchers.links.length > 3">
                    <div class="text-xs text-gray-500">
                        Menampilkan <span class="font-bold text-gray-900">{{ vouchers.from || 0 }}</span> - <span class="font-bold text-gray-900">{{ vouchers.to || 0 }}</span> dari <span class="font-bold text-gray-900">{{ vouchers.total || 0 }}</span> voucher
                    </div>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, i) in vouchers.links" :key="i">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors"
                                :class="link.active ? 'bg-emerald-600 text-white shadow-xs' : 'text-gray-700 bg-white border border-gray-200 hover:bg-gray-100'"
                                v-html="link.label"
                            />
                            <span 
                                v-else 
                                class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed" 
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================================= -->
        <!-- SUB-TAB 2: HOTSPOT PELANGGAN ONT (AKTIVASI) -->
        <!-- ========================================================================================= -->
        <div v-else-if="currentTab === 'customers'" class="space-y-4">
            <!-- INFO BANNER -->
            <div class="bg-gradient-to-r from-indigo-50 via-purple-50 to-pink-50 border border-indigo-200 rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-center gap-3">
                    <div class="p-3 bg-indigo-600 text-white rounded-xl shadow-xs">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-bold text-gray-900">Fasilitas Hotspot Gratis Pelanggan ONT</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-100 text-indigo-800 border border-indigo-200">Aktivasi ONT</span>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">Rp 0 / Bebas Biaya</span>
                            <span v-if="(stats?.ont_conflict || 0) > 0" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-200">⚠️ {{ stats.ont_conflict }} Bentrok PPPoE</span>
                            <span v-if="(stats?.ont_empty || 0) > 0" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-200">{{ stats.ont_empty }} Belum Dibuat</span>
                        </div>
                        <p class="text-xs text-gray-600 mt-1">
                            Akun hotspot gratis (1 perangkat) aktif di VizBillRadius selama pelanggan aktif & tidak isolir, dengan username unik terpisah dari PPPoE. Klik <b>"Perbaiki & Sinkron Semua"</b> untuk merapikan bentrok/kosong sekaligus.
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <button
                        v-if="can('vouchers_free_sync_customer')"
                        type="button"
                        @click="syncAllFreeCustomers"
                        :disabled="syncingAllCustomers"
                        class="text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 px-3.5 py-2 rounded-xl border border-indigo-700 shadow-2xs transition-colors whitespace-nowrap disabled:opacity-50 flex items-center gap-1.5 cursor-pointer"
                    >
                        <svg v-if="syncingAllCustomers" class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        <span>{{ syncingAllCustomers ? 'Menyinkronkan...' : 'Perbaiki & Sinkron Semua' }}</span>
                    </button>
                    <Link href="/vouchers/profiles" class="text-xs font-bold text-indigo-700 hover:text-indigo-900 bg-white px-3.5 py-2 rounded-xl border border-indigo-200 shadow-2xs hover:bg-indigo-50 transition-colors whitespace-nowrap">
                        Kelola Profil Voucher &rarr;
                    </Link>
                </div>
            </div>

            <!-- SEGMENTED TABS (SEMUA / ONLINE / OFFLINE) & SEARCH FOR CUSTOMERS -->
            <div class="flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3">
                <!-- Segmented Filter Pills -->
                <div class="flex items-center gap-1.5 p-1 bg-gray-100 rounded-2xl border border-gray-200 shadow-2xs overflow-x-auto shrink-0">
                    <!-- Tab: Semua -->
                    <button 
                        type="button" 
                        @click="setCustomerConnection('')"
                        :class="connectionStatusFilter === '' 
                            ? 'bg-white text-indigo-900 shadow-xs font-bold border border-gray-200' 
                            : 'text-gray-600 hover:text-gray-900 hover:bg-white/60 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span>Semua Pelanggan ONT</span>
                        <span 
                            :class="connectionStatusFilter === '' ? 'bg-indigo-100 text-indigo-800' : 'bg-gray-200 text-gray-700'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.customer_count || 0).toLocaleString('id-ID') }}
                        </span>
                    </button>

                    <!-- Tab: Online -->
                    <button 
                        type="button" 
                        @click="setCustomerConnection('online')"
                        :class="connectionStatusFilter === 'online' 
                            ? 'bg-emerald-600 text-white shadow-xs font-bold border border-emerald-700' 
                            : 'text-emerald-800 hover:bg-emerald-100/70 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span class="w-2 h-2 rounded-full" :class="connectionStatusFilter === 'online' ? 'bg-white' : 'bg-emerald-500 animate-pulse'"></span>
                        <span>🟢 Sesi Online</span>
                        <span 
                            :class="connectionStatusFilter === 'online' ? 'bg-white/20 text-white' : 'bg-emerald-100 text-emerald-800'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.ont_online || 0) }}
                        </span>
                    </button>

                    <!-- Tab: Offline -->
                    <button 
                        type="button" 
                        @click="setCustomerConnection('offline')"
                        :class="connectionStatusFilter === 'offline' 
                            ? 'bg-rose-600 text-white shadow-xs font-bold border border-rose-700' 
                            : 'text-rose-800 hover:bg-rose-100/70 font-semibold border border-transparent'"
                        class="px-3.5 py-1.5 rounded-xl text-xs flex items-center gap-2 transition-all whitespace-nowrap cursor-pointer"
                    >
                        <span class="w-2 h-2 rounded-full" :class="connectionStatusFilter === 'offline' ? 'bg-white' : 'bg-rose-500'"></span>
                        <span>🔴 Sesi Offline</span>
                        <span 
                            :class="connectionStatusFilter === 'offline' ? 'bg-white/20 text-white' : 'bg-rose-100 text-rose-800'"
                            class="px-2 py-0.5 text-[11px] font-extrabold rounded-full"
                        >
                            {{ Number(stats?.ont_offline || 0) }}
                        </span>
                    </button>
                </div>

                <!-- Search Input & Reset -->
                <div class="flex items-center gap-2 flex-1 max-w-md">
                    <div class="relative flex-1">
                        <input 
                            v-model="searchCustomer" 
                            type="text" 
                            placeholder="Cari nama pelanggan, ID, atau hotspot user..." 
                            class="w-full pl-10 pr-4 py-2 bg-white border border-gray-300 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-2xs"
                            @keyup.enter="doFilterCustomers"
                        >
                        <svg class="w-5 h-5 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>

                    <button
                        v-if="selectedCustomers.length > 0"
                        type="button"
                        @click="printSelectedCustomers"
                        class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5 transition-colors shadow-xs whitespace-nowrap shrink-0 cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>Print Terpilih ({{ selectedCustomers.length }})</span>
                    </button>

                    <button 
                        v-if="searchCustomer || connectionStatusFilter" 
                        @click="resetCustomerFilter" 
                        class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-2xs whitespace-nowrap shrink-0"
                        title="Reset Filter Pelanggan"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- VISUAL COLOR INDICATOR LEGEND FOR CUSTOMERS -->
            <div v-if="can('voucher_free_color_indicator')" class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 bg-gray-50/90 rounded-xl border border-gray-200 text-xs shadow-2xs">
                <div class="flex items-center gap-3 flex-wrap">
                    <span class="font-bold text-gray-700 text-[11px] uppercase tracking-wider flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                        Indikator Barisan:
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-300 font-bold text-[11px]">
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                        Barisan Hijau = Sesi Online ({{ stats?.ont_online || 0 }})
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-rose-100 text-rose-900 border border-rose-300 font-bold text-[11px]">
                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                        Barisan Merah = Sesi Offline ({{ stats?.ont_offline || 0 }})
                    </span>
                </div>
                <div class="text-[11px] text-gray-500">
                    Status sesi Hotspot Gratis ONT real-time VizBillRadius
                </div>
            </div>

            <!-- TABLE OF CUSTOMERS WITH FREE HOTSPOT -->
            <div class="bg-white rounded-2xl shadow-xs border border-gray-200 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50/80">
                            <tr>
                                <th class="px-4 py-4 text-left w-10">
                                    <input
                                        type="checkbox"
                                        :checked="isAllCustomersSelected"
                                        @change="toggleSelectAllCustomers"
                                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                        title="Pilih semua pelanggan yang siap cetak di halaman ini"
                                    />
                                </th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Nama Pelanggan</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">ID & Paket</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Hotspot User</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Hotspot Password</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">VLAN & ONT</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status & Masa Aktif</th>
                                <th class="px-6 py-4 text-right text-xs font-bold text-gray-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-100">
                            <tr 
                                v-for="customer in customers.data" 
                                :key="customer.id" 
                                :class="[
                                    can('voucher_free_color_indicator') 
                                        ? (isCustomerOnline(customer) 
                                            ? 'bg-emerald-50/80 hover:bg-emerald-100/90 border-l-4 border-l-emerald-500' 
                                            : 'bg-rose-50/75 hover:bg-rose-100/80 border-l-4 border-l-rose-500')
                                        : 'hover:bg-indigo-50/20'
                                ]"
                                class="transition-colors"
                            >
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <input
                                        type="checkbox"
                                        :value="customer.id"
                                        v-model="selectedCustomers"
                                        :disabled="!customer.ont?.hotspot_user"
                                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer disabled:opacity-35 disabled:cursor-not-allowed"
                                        title="Pilih untuk cetak kartu Hotspot"
                                    />
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">{{ customer.name }}</div>
                                    <div class="text-xs text-gray-500">{{ customer.area_model?.name || customer.area || 'Area -' }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-mono font-medium text-gray-700">{{ customer.customer_code || customer.customer_id }}</div>
                                    <div class="text-xs text-indigo-600 font-medium">{{ customer.package?.name || 'Paket Internet' }}</div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-mono font-bold text-gray-900">{{ customer.ont?.hotspot_user || '-' }}</span>
                                        <button 
                                            v-if="customer.ont?.hotspot_user" 
                                            @click="copyText(customer.ont.hotspot_user, 'Hotspot User')" 
                                            class="text-gray-400 hover:text-indigo-600 p-1" 
                                            title="Salin Username"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                    <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span 
                                            v-if="isCustomerOnline(customer)" 
                                            class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-800 bg-emerald-100 px-2.5 py-0.5 rounded-full border border-emerald-300 shadow-2xs"
                                        >
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                            Online Hotspot
                                        </span>
                                        <span 
                                            v-else 
                                            class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-800 bg-rose-100 px-2.5 py-0.5 rounded-full border border-rose-300 shadow-2xs"
                                        >
                                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                            Offline
                                        </span>
                                        <span v-if="customer.hotspot_status === 'ready'" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-teal-50 text-teal-700 border border-teal-200">✓ Siap Dipakai</span>
                                        <span v-else-if="customer.hotspot_status === 'conflict'" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 border border-rose-300">⚠️ Bentrok PPPoE</span>
                                        <span v-else-if="customer.hotspot_status === 'empty'" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-300">Belum Dibuat</span>
                                        <span v-else-if="customer.hotspot_status === 'isolated'" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300">Nonaktif (Isolir)</span>
                                        <span v-else-if="customer.hotspot_status === 'unsynced'" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 border border-sky-300">Belum Sinkron</span>
                                    </div>
                                    <div
                                        v-if="isCustomerOnline(customer) && customer.hotspot_session"
                                        class="mt-1.5 flex items-center gap-1.5 flex-wrap text-[10px] font-mono text-emerald-900"
                                        :title="`NAS: ${customer.hotspot_session.nas_ip || '-'} | MAC: ${customer.hotspot_session.mac_address || '-'}`"
                                    >
                                        <span v-if="customer.hotspot_session.ip_address && customer.hotspot_session.ip_address !== '-'" class="px-1.5 py-0.5 rounded bg-emerald-100/80 border border-emerald-200 font-semibold">
                                            IP {{ customer.hotspot_session.ip_address }}
                                        </span>
                                        <span v-if="customer.hotspot_session.uptime" class="px-1.5 py-0.5 rounded bg-white/90 border border-emerald-200 text-emerald-800 font-semibold">
                                            ⏱ {{ formatSeconds(customer.hotspot_session.uptime) }}
                                        </span>
                                        <span v-if="customer.hotspot_session.mac_address && customer.hotspot_session.mac_address !== '-'" class="text-gray-500">
                                            {{ customer.hotspot_session.mac_address }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-mono text-gray-700 bg-gray-50 px-2 py-0.5 rounded border border-gray-200">{{ customer.ont?.hotspot_password || '-' }}</span>
                                        <button 
                                            v-if="customer.ont?.hotspot_password" 
                                            @click="copyText(customer.ont.hotspot_password, 'Hotspot Password')" 
                                            class="text-gray-400 hover:text-indigo-600 p-1" 
                                            title="Salin Password"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-xs font-medium text-gray-700">
                                        VLAN: <span class="font-mono font-bold">{{ customer.ont?.hotspot_vlan_id || '-' }}</span>
                                    </div>
                                    <div class="text-[11px] text-gray-400 mt-0.5">
                                        Modem ONT
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-full text-xs font-bold" :class="{
                                        'bg-emerald-100 text-emerald-800': customer.status === 'active',
                                        'bg-amber-100 text-amber-800': customer.status === 'suspended',
                                        'bg-blue-100 text-blue-800': customer.status === 'installing',
                                        'bg-purple-100 text-purple-800': customer.status === 'survey',
                                        'bg-gray-100 text-gray-800': !['active', 'suspended', 'installing', 'survey'].includes(customer.status)
                                    }">
                                        {{ 
                                            customer.status === 'active' ? 'Aktif' : 
                                            (customer.status === 'suspended' ? 'Isolir' : 
                                            (customer.status === 'installing' ? 'Instalasi' : 
                                            (customer.status === 'survey' ? 'Survey' : customer.status)))
                                        }}
                                    </span>
                                    <div class="text-[11px] text-gray-500 mt-1">
                                        Aktivasi: {{ customer.activation_date ? new Date(customer.activation_date).toLocaleDateString('id-ID') : '-' }}
                                    </div>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap text-right text-xs font-semibold">
                                    <div class="inline-flex items-center justify-end gap-2">
                                        <button
                                            v-if="isCustomerOnline(customer) && (can('vouchers_free_sync_customer') || can('voucher_monitoring_btn_kick') || can('menu_vouchers_free'))"
                                            type="button"
                                            @click="kickCustomerHotspot(customer)"
                                            :disabled="kickingCustomer === customer.id"
                                            class="px-3 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl font-bold border border-rose-700 shadow-2xs transition-all inline-flex items-center gap-1.5 disabled:opacity-50 cursor-pointer"
                                            title="Putuskan sesi Hotspot aktif (CoA + MikroTik API + bersihkan cookie) tanpa mengganggu PPPoE"
                                        >
                                            <svg v-if="kickingCustomer === customer.id" class="animate-spin w-3.5 h-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                            <svg v-else class="w-3.5 h-3.5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                            <span>{{ kickingCustomer === customer.id ? 'Memutus...' : 'Kick' }}</span>
                                        </button>
                                        <button
                                            v-if="customer.ont?.hotspot_user"
                                            type="button"
                                            @click="printCustomerHotspot(customer)"
                                            class="px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 text-emerald-700 rounded-xl font-bold border border-emerald-200 transition-all inline-flex items-center gap-1.5 cursor-pointer"
                                            title="Cetak kartu Username & Password Hotspot agar pelanggan tidak lupa"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                            <span>Print</span>
                                        </button>
                                        <button 
                                            v-if="can('vouchers_free_sync_customer')"
                                            @click="syncVoucherForCustomer(customer)" 
                                            :disabled="syncingCustomer === customer.id"
                                            class="px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-xl font-bold border border-indigo-200 transition-all inline-flex items-center gap-1.5 disabled:opacity-50 cursor-pointer"
                                        >
                                            <svg v-if="syncingCustomer === customer.id" class="animate-spin w-3.5 h-3.5 text-indigo-700" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                            <svg v-else class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>{{ syncingCustomer === customer.id ? 'Menyinkronkan...' : 'Sinkron / Buat Voucher' }}</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!customers.data || customers.data.length === 0">
                                <td colspan="8" class="px-6 py-10 text-center text-gray-500">
                                    <div class="flex flex-col items-center justify-center max-w-md mx-auto">
                                        <svg class="w-10 h-10 text-gray-400 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                        <p class="text-sm font-semibold text-gray-700">
                                            <template v-if="connectionStatusFilter === 'online'">
                                                Belum ada pelanggan Free Hotspot ONT yang sedang online saat ini.
                                            </template>
                                            <template v-else-if="connectionStatusFilter === 'offline'">
                                                Tidak ada pelanggan Free Hotspot ONT yang berstatus offline.
                                            </template>
                                            <template v-else-if="searchCustomer">
                                                Tidak ditemukan pelanggan Free Hotspot ONT yang cocok dengan "{{ searchCustomer }}".
                                            </template>
                                            <template v-else>
                                                Tidak ada data pelanggan dengan fasilitas Free Hotspot ONT.
                                            </template>
                                        </p>
                                        <button
                                            v-if="connectionStatusFilter || searchCustomer"
                                            type="button"
                                            @click="resetCustomerFilter"
                                            class="mt-3 px-3.5 py-1.5 bg-indigo-50 hover:bg-indigo-100 text-indigo-700 rounded-xl text-xs font-bold border border-indigo-200 transition-colors cursor-pointer"
                                        >
                                            Tampilkan Semua Pelanggan ONT
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- PAGINATION FOR CUSTOMERS -->
                <div class="bg-gray-50/80 px-6 py-3.5 border-t border-gray-200 flex flex-col sm:flex-row items-center justify-between gap-3" v-if="customers.links && customers.links.length > 3">
                    <div class="text-xs text-gray-500">
                        Menampilkan <span class="font-bold text-gray-900">{{ customers.from || 0 }}</span> - <span class="font-bold text-gray-900">{{ customers.to || 0 }}</span> dari <span class="font-bold text-gray-900">{{ customers.total || 0 }}</span> data pelanggan
                    </div>
                    <div class="flex items-center gap-1">
                        <template v-for="(link, i) in customers.links" :key="i">
                            <Link
                                v-if="link.url"
                                :href="link.url"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors"
                                :class="link.active ? 'bg-indigo-600 text-white shadow-xs' : 'text-gray-700 bg-white border border-gray-200 hover:bg-gray-100'"
                                v-html="link.label"
                            />
                            <span 
                                v-else 
                                class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-400 bg-gray-100 cursor-not-allowed" 
                                v-html="link.label"
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================================= -->
        <!-- MODAL GENERATE VOUCHER GRATIS (DUAL-TAB: SINGLE / BULK) -->
        <!-- ========================================================================================= -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 overflow-y-auto">
                <div class="relative bg-white border border-gray-200 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- MODAL HEADER -->
                    <div class="px-6 py-4 bg-gradient-to-r from-emerald-800 via-teal-800 to-slate-900 text-white flex justify-between items-center shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md flex items-center justify-center border border-white/20 text-emerald-300">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                            </div>
                            <div>
                                <h2 class="text-base font-bold tracking-tight text-white flex items-center gap-2">
                                    Generate Voucher Gratis
                                    <span class="px-2 py-0.5 text-[10px] font-extrabold bg-emerald-500/30 text-emerald-200 rounded-full border border-emerald-400/30">Rp 0 / Bebas Biaya</span>
                                </h2>
                                <p class="text-xs text-emerald-200/80">Buat voucher gratis kustom satuan atau cetak voucher gratis massal</p>
                            </div>
                        </div>
                        <button @click="closeModal" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- TAB SELECTOR -->
                    <div class="bg-gray-50 border-b border-gray-200 px-6 pt-3 flex gap-2 shrink-0">
                        <button 
                            type="button" 
                            @click="activeModalTab = 'single'"
                            :class="activeModalTab === 'single' ? 'bg-white text-emerald-700 border-emerald-600 shadow-xs font-bold' : 'text-gray-500 hover:text-gray-700 border-transparent font-medium'"
                            class="px-4 py-2.5 text-xs rounded-t-xl border-b-2 flex items-center gap-2 transition-all"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Single Voucher (Satuan)</span>
                            <span class="px-1.5 py-0.2 bg-emerald-100 text-emerald-800 text-[10px] rounded-full font-bold">Kustom</span>
                        </button>
                        <button 
                            type="button" 
                            @click="activeModalTab = 'bulk'"
                            :class="activeModalTab === 'bulk' ? 'bg-white text-emerald-700 border-emerald-600 shadow-xs font-bold' : 'text-gray-500 hover:text-gray-700 border-transparent font-medium'"
                            class="px-4 py-2.5 text-xs rounded-t-xl border-b-2 flex items-center gap-2 transition-all"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            <span>Generate Massal (Batch)</span>
                            <span class="px-1.5 py-0.2 bg-teal-100 text-teal-800 text-[10px] rounded-full font-bold">Otomatis</span>
                        </button>
                    </div>

                    <!-- MODAL BODY -->
                    <div class="p-6 overflow-y-auto space-y-5">
                        
                        <!-- ================= TAB 1: SINGLE VOUCHER ================= -->
                        <form v-if="activeModalTab === 'single'" @submit.prevent="submitSingleForm" class="space-y-4">
                            
                            <!-- 1. Pilih Profil Paket Hotspot -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                    Pilih Profil Paket Hotspot <span class="text-red-500">*</span>
                                </label>
                                <select v-model="singleForm.voucher_profile_id" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500 transition-all" required>
                                    <option value="" disabled>-- Pilih Profil Paket --</option>
                                    <optgroup v-if="freeOnlyProfiles.length" label="Profil Gratis (Rp 0)">
                                        <option v-for="prof in freeOnlyProfiles" :key="'s-free-' + prof.id" :value="prof.id">
                                            {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Limit: {{ prof.limit_rate || 'Default' }} (Gratis)
                                        </option>
                                    </optgroup>
                                    <optgroup v-if="regularProfilesForFree.length" label="Profil Paket Hotspot (Dibuat Gratis Rp 0)">
                                        <option v-for="prof in regularProfilesForFree" :key="'s-reg-' + prof.id" :value="prof.id">
                                            {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Limit: {{ prof.limit_rate || 'Default' }} (Dibuat Gratis)
                                        </option>
                                    </optgroup>
                                </select>
                            </div>

                            <!-- 2. Format Kredensial Login -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                    Format Kredensial Login <span class="text-red-500">*</span>
                                </label>
                                <div class="grid grid-cols-2 gap-3">
                                    <button 
                                        type="button" 
                                        @click="singleForm.login_type = 'username_only'"
                                        :class="singleForm.login_type === 'username_only' ? 'bg-emerald-600 text-white font-bold shadow-xs' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 font-medium'"
                                        class="px-3 py-2.5 rounded-xl text-xs flex items-center justify-center gap-2 transition-all"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                        <span>Kode Saja (Username = Password)</span>
                                    </button>
                                    <button 
                                        type="button" 
                                        @click="singleForm.login_type = 'username_password'"
                                        :class="singleForm.login_type === 'username_password' ? 'bg-emerald-600 text-white font-bold shadow-xs' : 'bg-gray-100 text-gray-700 hover:bg-gray-200 font-medium'"
                                        class="px-3 py-2.5 rounded-xl text-xs flex items-center justify-center gap-2 transition-all"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                        <span>Username & Password Terpisah</span>
                                    </button>
                                </div>
                            </div>

                            <!-- 3. Input Username & Password -->
                            <div class="bg-gray-50/80 p-4 rounded-xl border border-gray-200 space-y-4">
                                <div>
                                    <div class="flex justify-between items-center mb-1">
                                        <label class="block text-xs font-bold text-gray-700">Username / Kode Voucher <span class="text-red-500">*</span></label>
                                        <button 
                                            type="button" 
                                            @click="generateRandomUsername"
                                            class="text-xs text-emerald-600 hover:text-emerald-800 font-bold flex items-center gap-1 transition-colors"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>Acak Kode</span>
                                        </button>
                                    </div>
                                    <input 
                                        v-model="singleForm.username" 
                                        @input="singleForm.username = (singleForm.username || '').toUpperCase().replace(/\s+/g, '')"
                                        type="text" 
                                        placeholder="Contoh: FREE-ABC123" 
                                        :class="singleForm.errors.username ? 'border-red-500 focus:ring-red-200 focus:border-red-500' : 'border-gray-300 focus:ring-emerald-500 focus:border-emerald-500'"
                                        class="w-full rounded-xl text-sm font-mono uppercase" 
                                        required
                                    >
                                    <p v-if="singleForm.errors.username" class="text-[11px] font-semibold text-red-600 mt-1">{{ singleForm.errors.username }}</p>
                                </div>

                                <div v-if="singleForm.login_type === 'username_password'">
                                    <div class="flex justify-between items-center mb-1">
                                        <label class="block text-xs font-bold text-gray-700">Password <span class="text-red-500">*</span></label>
                                        <button 
                                            type="button" 
                                            @click="generateRandomPassword"
                                            class="text-xs text-emerald-600 hover:text-emerald-800 font-bold flex items-center gap-1 transition-colors"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>Acak Password</span>
                                        </button>
                                    </div>
                                    <input 
                                        v-model="singleForm.password" 
                                        type="text" 
                                        placeholder="Contoh: 849201" 
                                        class="w-full border-gray-300 rounded-xl text-sm font-mono focus:ring-emerald-500 focus:border-emerald-500" 
                                        required
                                    >
                                    <p v-if="singleForm.errors.password" class="text-[11px] font-semibold text-red-600 mt-1">{{ singleForm.errors.password }}</p>
                                </div>
                            </div>

                            <!-- 4. Hubungkan ke Pelanggan (Opsional) -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                    Hubungkan ke Pelanggan (Opsional)
                                </label>
                                <select v-model="singleForm.customer_id" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500">
                                    <option value="">-- Bebas (Bukan untuk pelanggan tertentu) --</option>
                                    <option v-for="cust in customerList" :key="cust.id" :value="cust.id">
                                        {{ cust.name }} ({{ cust.customer_id }})
                                    </option>
                                </select>
                                <p class="text-[11px] text-gray-500 mt-1">
                                    Kosongkan jika voucher gratis ini ditujukan untuk tamu, trial promosi, atau publik.
                                </p>
                            </div>

                            <!-- Single Form Submit -->
                            <div class="pt-2 flex justify-end gap-2">
                                <button type="button" @click="closeModal" class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                    Batal
                                </button>
                                <button 
                                    type="submit" 
                                    :disabled="singleForm.processing"
                                    class="px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-200 transition-all disabled:opacity-50 flex items-center gap-2"
                                >
                                    <svg v-if="singleForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    <span>{{ singleForm.processing ? 'Menyimpan...' : 'Buat Voucher Gratis Satuan' }}</span>
                                </button>
                            </div>
                        </form>

                        <!-- ================= TAB 2: BULK VOUCHER ================= -->
                        <form v-else-if="activeModalTab === 'bulk'" @submit.prevent="submitBulkForm" class="space-y-4">
                            
                            <!-- 1. Profil Paket -->
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                    Pilih Profil Paket Hotspot <span class="text-red-500">*</span>
                                </label>
                                <select v-model="bulkForm.voucher_profile_id" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" required>
                                    <option value="" disabled>-- Pilih Profil Paket --</option>
                                    <optgroup v-if="freeOnlyProfiles.length" label="Profil Gratis (Rp 0)">
                                        <option v-for="prof in freeOnlyProfiles" :key="'b-free-' + prof.id" :value="prof.id">
                                            {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Limit: {{ prof.limit_rate || 'Default' }} (Gratis)
                                        </option>
                                    </optgroup>
                                    <optgroup v-if="regularProfilesForFree.length" label="Profil Paket Hotspot (Dibuat Gratis Rp 0)">
                                        <option v-for="prof in regularProfilesForFree" :key="'b-reg-' + prof.id" :value="prof.id">
                                            {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Limit: {{ prof.limit_rate || 'Default' }} (Dibuat Gratis)
                                        </option>
                                    </optgroup>
                                </select>
                            </div>

                            <!-- 2. Jumlah Generate & Quick Pick -->
                            <div>
                                <div class="flex justify-between items-center mb-1">
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">Jumlah Generate <span class="text-red-500">*</span></label>
                                    <div class="flex gap-1.5">
                                        <button type="button" @click="bulkForm.amount = 5" class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 transition-colors">5</button>
                                        <button type="button" @click="bulkForm.amount = 10" class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 transition-colors">10</button>
                                        <button type="button" @click="bulkForm.amount = 25" class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 transition-colors">25</button>
                                        <button type="button" @click="bulkForm.amount = 50" class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 transition-colors">50</button>
                                        <button type="button" @click="bulkForm.amount = 100" class="px-2 py-0.5 rounded text-[10px] font-bold bg-gray-100 hover:bg-emerald-50 hover:text-emerald-700 transition-colors">100</button>
                                    </div>
                                </div>
                                <input v-model="bulkForm.amount" type="number" min="1" max="500" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" required>
                            </div>

                            <!-- 3. Prefix & Panjang Karakter -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Prefix Kode</label>
                                    <input v-model="bulkForm.prefix" type="text" maxlength="10" placeholder="FREE-" class="w-full border-gray-300 rounded-xl text-sm font-mono uppercase focus:ring-emerald-500 focus:border-emerald-500">
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Panjang Karakter <span class="text-red-500">*</span></label>
                                    <input v-model="bulkForm.length" type="number" min="4" max="12" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" required>
                                </div>
                            </div>

                            <!-- 4. Format Tipe & Kombinasi Karakter -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Tipe Voucher <span class="text-red-500">*</span></label>
                                    <select v-model="bulkForm.type" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500">
                                        <option value="vc">Kode Saja (User = Pass)</option>
                                        <option value="up">Username & Password</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">Kombinasi Karakter</label>
                                    <select v-model="bulkForm.combination" class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500">
                                        <option value="alphanumeric">Alfanumerik (Huruf & Angka)</option>
                                        <option value="numeric">Angka Saja (0-9)</option>
                                        <option value="alpha">Huruf Saja (A-Z)</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Submit Bulk -->
                            <div class="pt-2 flex justify-end gap-2">
                                <button type="button" @click="closeModal" class="px-4 py-2 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50">
                                    Batal
                                </button>
                                <button 
                                    type="submit" 
                                    :disabled="bulkForm.processing"
                                    class="px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-200 transition-all disabled:opacity-50 flex items-center gap-2"
                                >
                                    <svg v-if="bulkForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    <span>{{ bulkForm.processing ? 'Generating...' : `Generate ${bulkForm.amount} Voucher Gratis` }}</span>
                                </button>
                            </div>
                        </form>

                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL EDIT VOUCHER GRATIS                                                 -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showEditModal && editingVoucher" 
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/60 backdrop-blur-xs animate-fade-in"
            >
                <div 
                    class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-gray-100 overflow-hidden transform transition-all animate-scale-up"
                    @click.stop
                >
                    <!-- Header Modal Edit -->
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-teal-50 text-teal-700 rounded-2xl border border-teal-200 shadow-2xs">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Edit Voucher Gratis</h3>
                                <p class="text-xs text-gray-500 font-mono">Kode: <span class="font-bold text-emerald-700">{{ editingVoucher.code }}</span></p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeEditModal" 
                            class="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-xl transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Form Edit -->
                    <form @submit.prevent="submitEditForm" class="mt-5 space-y-4">
                        <!-- 1. Username / Kode (Editable + Validasi Duplikasi) -->
                        <div>
                            <div class="flex justify-between items-center mb-1.5">
                                <div class="flex items-center gap-2">
                                    <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                        Username / Kode Voucher <span class="text-red-500">*</span>
                                    </label>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        🎁 Gratis (Rp 0)
                                    </span>
                                </div>
                                <button 
                                    type="button" 
                                    @click="editForm.username = 'FREE-' + getRandomChars(6)" 
                                    class="text-xs text-teal-600 hover:text-teal-800 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <span>Acak Kode</span>
                                </button>
                            </div>
                            <input 
                                v-model="editForm.username" 
                                @input="editForm.username = (editForm.username || '').toUpperCase().replace(/\s+/g, '')"
                                type="text" 
                                :class="editForm.errors.username ? 'border-red-500 focus:ring-red-200 focus:border-red-500' : 'border-gray-300 focus:ring-teal-500 focus:border-teal-500'"
                                class="w-full rounded-xl text-sm font-mono uppercase shadow-2xs" 
                                required
                            >
                            <p v-if="editForm.errors.username" class="text-[11px] font-semibold text-red-600 mt-1">{{ editForm.errors.username }}</p>
                            <p class="text-[11px] text-gray-500 mt-1">Sistem menolak otomatis jika username sama dengan voucher lain atau akun PPPoE/Hotspot pelanggan.</p>
                        </div>

                        <!-- 2. Password Hotspot -->
                        <div>
                            <div class="flex justify-between items-center mb-1.5">
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider">
                                    Password Hotspot <span class="text-red-500">*</span>
                                </label>
                                <button 
                                    type="button" 
                                    @click="editForm.password = getRandomChars(6)" 
                                    class="text-xs text-teal-600 hover:text-teal-800 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <span>Acak Sandi</span>
                                </button>
                            </div>
                            <input 
                                v-model="editForm.password" 
                                type="text" 
                                :class="editForm.errors.password ? 'border-red-500 focus:ring-red-200 focus:border-red-500' : 'border-gray-300 focus:ring-teal-500 focus:border-teal-500'"
                                class="w-full rounded-xl text-sm font-mono shadow-2xs" 
                                required
                            >
                            <p v-if="editForm.errors.password" class="text-[11px] font-semibold text-red-600 mt-1">{{ editForm.errors.password }}</p>
                            <p class="text-[11px] text-gray-500 mt-1">Perubahan username &amp; sandi akan otomatis disinkronkan ke VizBillRadius radcheck.</p>
                        </div>

                        <!-- 3. Profil Voucher Gratis -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Profil Hotspot <span class="text-red-500">*</span>
                            </label>
                            <select 
                                v-model="editForm.voucher_profile_id" 
                                class="w-full border-gray-300 rounded-xl text-sm focus:ring-teal-500 focus:border-teal-500 shadow-2xs" 
                                required
                            >
                                <optgroup v-if="freeOnlyProfiles.length" label="Profil Gratis (Rp 0)">
                                    <option v-for="prof in freeOnlyProfiles" :key="'e-free-' + prof.id" :value="prof.id">
                                        {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Rate: {{ prof.limit_rate || 'Default' }}
                                    </option>
                                </optgroup>
                                <optgroup v-if="regularProfilesForFree.length" label="Profil Paket Hotspot (Gratis / Khusus)">
                                    <option v-for="prof in regularProfilesForFree" :key="'e-reg-' + prof.id" :value="prof.id">
                                        {{ prof.name }} &bull; Durasi: {{ prof.duration || 'Unlimited' }} &bull; Rate: {{ prof.limit_rate || 'Default' }}
                                    </option>
                                </optgroup>
                                <option
                                    v-if="editingVoucher?.profile && !availableProfiles.some(p => Number(p.id) === Number(editingVoucher.voucher_profile_id))"
                                    :value="editingVoucher.voucher_profile_id"
                                >
                                    {{ editingVoucher.profile.name }} &bull; Durasi: {{ editingVoucher.profile.duration || 'Unlimited' }} &bull; Rate: {{ editingVoucher.profile.limit_rate || 'Default' }}
                                </option>
                            </select>
                            <p v-if="editForm.errors.voucher_profile_id" class="text-[11px] font-semibold text-red-600 mt-1">{{ editForm.errors.voucher_profile_id }}</p>
                        </div>

                        <!-- 4. Nama Pembeli / Penerima -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                Nama Penerima / Pengguna (Opsional)
                            </label>
                            <input 
                                v-model="editForm.buyer_name" 
                                type="text" 
                                placeholder="Contoh: Tamu Kantor / Warung A / Bpk Budi" 
                                class="w-full border-gray-300 rounded-xl text-sm focus:ring-teal-500 focus:border-teal-500 shadow-2xs"
                            >
                        </div>

                        <!-- 5. No. WhatsApp / HP Penerima -->
                        <div>
                            <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                No. WhatsApp / HP (Opsional)
                            </label>
                            <input 
                                v-model="editForm.buyer_phone" 
                                type="tel" 
                                placeholder="Contoh: 08123456789" 
                                class="w-full border-gray-300 rounded-xl text-sm font-mono focus:ring-teal-500 focus:border-teal-500 shadow-2xs"
                            >
                        </div>

                        <!-- Tombol Batal & Simpan -->
                        <div class="pt-3 border-t border-gray-100 flex items-center justify-end gap-2">
                            <button 
                                type="button" 
                                @click="closeEditModal" 
                                class="px-4 py-2.5 border border-gray-300 rounded-xl text-xs font-semibold text-gray-700 hover:bg-gray-50 transition-colors cursor-pointer"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="editForm.processing"
                                class="px-5 py-2.5 bg-gradient-to-r from-teal-600 to-emerald-600 hover:from-teal-700 hover:to-emerald-700 text-white rounded-xl text-xs font-bold shadow-md shadow-teal-600/20 transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                            >
                                <svg v-if="editForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL DETAIL / VIEW VOUCHER GRATIS                                        -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showDetailModal && detailVoucher" 
                class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-gray-900/60 backdrop-blur-xs animate-fade-in"
                @click.self="closeDetailModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col max-h-[90vh]"
                    @click.stop
                >
                    <!-- Header Modal Detail -->
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 rounded-2xl border border-emerald-200 dark:border-emerald-800 shadow-2xs">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Detail Voucher Gratis</h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 dark:bg-emerald-900/60 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                        🎁 Gratis (Rp 0)
                                    </span>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400 font-mono mt-0.5">Kode: <span class="font-bold text-emerald-600 dark:text-emerald-400">{{ detailVoucher.code }}</span></p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeDetailModal" 
                            class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Scrollable Modal Body -->
                    <div class="mt-4 space-y-4 overflow-y-auto pr-1">
                        <!-- 1. Kredensial Login Card -->
                        <div class="bg-gradient-to-br from-slate-50 to-slate-100/70 dark:from-slate-900/60 dark:to-slate-800/60 rounded-2xl p-4 border border-slate-200 dark:border-slate-700">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-3 flex items-center justify-between">
                                <span>Kredensial Akses Hotspot</span>
                                <span class="text-[10px] lowercase text-slate-400 dark:text-slate-500">(klik icon untuk salin)</span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                    <div>
                                        <div class="text-[10px] text-slate-400 uppercase font-semibold">Username / Kode</div>
                                        <div class="text-sm font-mono font-bold text-slate-900 dark:text-white mt-0.5">{{ detailVoucher.username || detailVoucher.code }}</div>
                                    </div>
                                    <button 
                                        type="button" 
                                        @click="copyText(detailVoucher.username || detailVoucher.code, 'Username')" 
                                        class="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/50 rounded-lg transition-colors cursor-pointer"
                                        title="Salin Username"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    </button>
                                </div>
                                <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                                    <div>
                                        <div class="text-[10px] text-slate-400 uppercase font-semibold">Password</div>
                                        <div class="text-sm font-mono font-bold text-slate-900 dark:text-white mt-0.5">{{ detailVoucher.password || '-' }}</div>
                                    </div>
                                    <button 
                                        type="button" 
                                        @click="copyText(detailVoucher.password, 'Password')" 
                                        class="p-1.5 text-slate-400 hover:text-emerald-600 hover:bg-emerald-50 dark:hover:bg-emerald-950/50 rounded-lg transition-colors cursor-pointer"
                                        title="Salin Password"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- 2. Profil & Status Live Radius -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="bg-gray-50 dark:bg-slate-900/40 p-3.5 rounded-2xl border border-gray-200 dark:border-slate-700 space-y-2">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Profil & Durasi</div>
                                <div>
                                    <div class="text-sm font-bold text-gray-900 dark:text-white">{{ detailVoucher.profile?.name || 'Paket Hotspot' }}</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 flex items-center gap-2">
                                        <span>⏱️ Durasi: <b>{{ detailVoucher.profile?.duration || '-' }}</b></span>
                                        <span v-if="detailVoucher.profile?.limit_bandwidth">⚡ {{ detailVoucher.profile.limit_bandwidth }}</span>
                                    </div>
                                </div>
                                <div class="text-xs text-gray-500 dark:text-gray-400 pt-1 border-t border-gray-200/60 dark:border-slate-700/60">
                                    Dibuat: <span class="font-medium text-gray-700 dark:text-gray-300">{{ formatDate(detailVoucher.created_at) }}</span>
                                </div>
                            </div>

                            <div class="bg-gray-50 dark:bg-slate-900/40 p-3.5 rounded-2xl border border-gray-200 dark:border-slate-700 space-y-2">
                                <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Status Sesi Saat Ini</div>
                                <div>
                                    <div v-if="detailVoucher.status === 'available'" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-blue-50 dark:bg-blue-900/40 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-800 text-xs font-bold">
                                        <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                        <span>Tersedia (Belum Login)</span>
                                    </div>
                                    <div v-else-if="detailVoucher.status === 'used' && isVoucherOnline(detailVoucher)" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-emerald-100 dark:bg-emerald-900/40 text-emerald-900 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 text-xs font-bold">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        <span>Online (Sedang Aktif)</span>
                                    </div>
                                    <div v-else-if="detailVoucher.status === 'used'" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-rose-100 dark:bg-rose-900/40 text-rose-900 dark:text-rose-300 border border-rose-300 dark:border-rose-800 text-xs font-bold">
                                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                        <span>Sesi Terputus (Offline)</span>
                                    </div>
                                    <div v-else-if="detailVoucher.status === 'expired'" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-gray-200 dark:bg-slate-700 text-gray-700 dark:text-gray-300 text-xs font-bold">
                                        <span class="w-2 h-2 rounded-full bg-gray-500"></span>
                                        <span>Masa Aktif Berakhir (Expired)</span>
                                    </div>
                                </div>
                                <div class="text-xs text-gray-500 dark:text-gray-400 pt-1 border-t border-gray-200/60 dark:border-slate-700/60">
                                    Login Pertama: <span class="font-medium text-gray-700 dark:text-gray-300">{{ detailVoucher.used_at ? formatDate(detailVoucher.used_at) : 'Belum pernah login' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Detail Session RADIUS (Jika Sedang Online) -->
                        <div v-if="detailVoucher.is_online && detailVoucher.online_session" class="bg-emerald-50/70 dark:bg-emerald-950/30 rounded-2xl p-4 border border-emerald-200 dark:border-emerald-800 space-y-3">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-800 dark:text-emerald-300 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                    Data Sesi Live VizBillRadius
                                </span>
                                <span class="font-mono text-[10px] text-emerald-700 dark:text-emerald-400">Acct ID: #{{ detailVoucher.online_session.radacctid }}</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-xs">
                                <div class="bg-white/80 dark:bg-slate-800/80 p-2 rounded-xl border border-emerald-100 dark:border-emerald-900">
                                    <div class="text-[10px] text-gray-500 dark:text-gray-400 font-semibold">IP Address</div>
                                    <div class="font-mono font-bold text-gray-800 dark:text-gray-200 truncate mt-0.5">{{ detailVoucher.online_session.ip_address }}</div>
                                </div>
                                <div class="bg-white/80 dark:bg-slate-800/80 p-2 rounded-xl border border-emerald-100 dark:border-emerald-900">
                                    <div class="text-[10px] text-gray-500 dark:text-gray-400 font-semibold">MAC Address</div>
                                    <div class="font-mono font-bold text-gray-800 dark:text-gray-200 truncate mt-0.5" :title="detailVoucher.online_session.mac_address">{{ detailVoucher.online_session.mac_address }}</div>
                                </div>
                                <div class="bg-white/80 dark:bg-slate-800/80 p-2 rounded-xl border border-emerald-100 dark:border-emerald-900">
                                    <div class="text-[10px] text-gray-500 dark:text-gray-400 font-semibold">Uptime Sesi</div>
                                    <div class="font-bold text-emerald-700 dark:text-emerald-400 truncate mt-0.5">{{ detailVoucher.online_session.uptime }}</div>
                                </div>
                                <div class="bg-white/80 dark:bg-slate-800/80 p-2 rounded-xl border border-emerald-100 dark:border-emerald-900">
                                    <div class="text-[10px] text-gray-500 dark:text-gray-400 font-semibold">Trafik Data</div>
                                    <div class="font-bold text-gray-800 dark:text-gray-200 truncate mt-0.5">
                                        ↓{{ formatBytes(detailVoucher.online_session.download) }} ↑{{ formatBytes(detailVoucher.online_session.upload) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 4. Penerima / Pembeli & WhatsApp -->
                        <div class="bg-gray-50 dark:bg-slate-900/40 rounded-2xl p-4 border border-gray-200 dark:border-slate-700 space-y-2">
                            <div class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400">Penerima / Data Pembeli</div>
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                                <div>
                                    <div class="text-sm font-bold text-gray-900 dark:text-white">
                                        {{ detailVoucher.buyer_name || (detailVoucher.customer ? detailVoucher.customer.name : 'Bebas (Promosi/Trial)') }}
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 flex items-center gap-2">
                                        <span v-if="detailVoucher.customer" class="font-mono text-emerald-600 font-semibold">({{ detailVoucher.customer.customer_code }})</span>
                                        <span>No WA: <b>{{ detailVoucher.buyer_phone || detailVoucher.customer?.phone || '-' }}</b></span>
                                    </div>
                                </div>
                                <button 
                                    v-if="detailVoucher.buyer_phone || detailVoucher.customer?.phone"
                                    type="button" 
                                    @click="sendWhatsAppVoucher(detailVoucher)"
                                    class="inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs transition-colors cursor-pointer shrink-0"
                                >
                                    <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>
                                    <span>Kirim ke WA</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Action Modal -->
                    <div class="mt-5 pt-4 border-t border-gray-100 dark:border-slate-700 flex items-center justify-between gap-3">
                        <button 
                            type="button" 
                            @click="printSingle(detailVoucher.id)" 
                            class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs transition-colors flex items-center gap-2 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            <span>Cetak Voucher</span>
                        </button>
                        <button 
                            type="button" 
                            @click="closeDetailModal" 
                            class="px-5 py-2.5 bg-gray-100 hover:bg-gray-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-gray-700 dark:text-gray-200 rounded-xl text-xs font-bold transition-colors cursor-pointer"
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
import { ref, computed, watch } from 'vue';
import { useForm, router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';
import { usePermission } from '@/Composables/usePermission';

const page = usePage();
const { can, hasRole } = usePermission();

const props = defineProps({
    vouchers: Object,
    customers: Object,
    freeProfile: Object,
    freeProfiles: Array,
    allProfiles: Array,
    resellers: Array,
    customerList: Array,
    onlineUsernames: {
        type: Array,
        default: () => []
    },
    stats: Object,
    filters: Object,
});

// Tab state
const currentTab = ref(props.filters?.tab || 'vouchers');

// Helper to check if customer or voucher is currently online in VizBillRadius (Hotspot session only, case-insensitive)
const onlineUsernamesLowerSet = computed(() => {
    return new Set((props.onlineUsernames || []).map((u) => String(u || '').trim().toLowerCase()).filter(Boolean));
});

const isCustomerOnline = (customer) => {
    if (customer?.is_hotspot_online !== undefined) return !!customer.is_hotspot_online;
    const user = String(customer?.ont?.hotspot_user || '').trim().toLowerCase();
    return !!(user && onlineUsernamesLowerSet.value.has(user));
};

const isVoucherOnline = (voucher) => {
    if (voucher?.is_online !== undefined) return voucher.is_online;
    const u = String(voucher?.username || '').trim().toLowerCase();
    const c = String(voucher?.code || '').trim().toLowerCase();
    return !!(
        (u && onlineUsernamesLowerSet.value.has(u)) ||
        (c && onlineUsernamesLowerSet.value.has(c))
    );
};

const formatBytes = (bytes) => {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
};

const formatSeconds = (sec) => {
    if (!sec || sec <= 0) return '0d';
    const h = Math.floor(sec / 3600);
    const m = Math.floor((sec % 3600) / 60);
    const s = sec % 60;
    if (h > 0) return `${h}j ${m}m`;
    if (m > 0) return `${m}m ${s}d`;
    return `${s}d`;
};

const switchTab = (tab) => {
    currentTab.value = tab;
    if (tab === 'expired') {
        statusFilter.value = 'expired';
    } else if (tab === 'vouchers' && statusFilter.value === 'expired') {
        statusFilter.value = '';
    }
    router.get('/vouchers/free', {
        tab: tab,
        search: search.value,
        status: statusFilter.value,
        profile_id: profileFilter.value,
        search_customer: searchCustomer.value,
        connection_status: connectionStatusFilter.value,
    }, {
        preserveState: true,
        replace: true
    });
};

// Filter states for Vouchers
const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const profileFilter = ref(props.filters?.profile_id || '');

const doFilterVouchers = () => {
    router.get('/vouchers/free', {
        tab: currentTab.value === 'expired' ? 'expired' : 'vouchers',
        search: search.value,
        status: currentTab.value === 'expired' ? 'expired' : statusFilter.value,
        profile_id: profileFilter.value,
    }, {
        preserveState: true,
        replace: true
    });
};

const filterByStatus = (status) => {
    if (status === 'expired') {
        switchTab('expired');
        return;
    }
    currentTab.value = 'vouchers';
    if (statusFilter.value === status) {
        statusFilter.value = '';
    } else {
        statusFilter.value = status;
    }
    doFilterVouchers();
};

const setVoucherStatus = (status) => {
    if (status === 'expired') {
        switchTab('expired');
        return;
    }
    statusFilter.value = status;
    doFilterVouchers();
};

const resetVoucherFilter = () => {
    search.value = '';
    statusFilter.value = currentTab.value === 'expired' ? 'expired' : '';
    profileFilter.value = '';
    doFilterVouchers();
};

// Expired voucher actions & helpers
const checkingExpired = ref(false);
const triggerCheckExpired = () => {
    checkingExpired.value = true;
    router.post('/vouchers/free/check-expired', {}, {
        preserveScroll: true,
        onSuccess: () => {
            checkingExpired.value = false;
            Swal.fire({
                icon: 'success',
                title: 'Audit Selesai',
                text: 'Status masa aktif voucher gratis telah disinkronkan dengan VizBillRadius.',
            });
        },
        onError: () => {
            checkingExpired.value = false;
            Swal.fire('Gagal', 'Terjadi kesalahan saat memeriksa masa aktif voucher.', 'error');
        },
        onFinish: () => {
            checkingExpired.value = false;
        }
    });
};

const cleanAllExpired = () => {
    const count = Number(props.stats?.expired || 0);
    Swal.fire({
        title: `Bersihkan ${count} Voucher Expired?`,
        text: 'Semua voucher gratis yang telah kedaluwarsa akan dihapus permanen dari sistem dan RADIUS.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Bersihkan Semua!',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            router.post('/vouchers/free/clean-expired', {}, {
                preserveScroll: true,
                onSuccess: () => {
                    selectedVouchers.value = [];
                    Swal.fire('Bersih!', 'Seluruh voucher gratis yang kedaluwarsa berhasil dibersihkan.', 'success');
                }
            });
        }
    });
};

const expiringVoucher = ref(null);
const forceExpireVoucher = (voucher) => {
    Swal.fire({
        title: `Tandai Expired ${voucher.code}?`,
        text: 'Voucher ini akan langsung diubah statusnya menjadi Expired dan sesi pengguna di RADIUS akan diputus.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Set Expired!',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            expiringVoucher.value = voucher.id;
            router.post(`/vouchers/${voucher.id}/expire`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    expiringVoucher.value = null;
                    Swal.fire('Expired!', `Voucher ${voucher.code} kini berstatus expired.`, 'success');
                },
                onError: () => {
                    expiringVoucher.value = null;
                    Swal.fire('Gagal', 'Terjadi kesalahan saat mengubah status voucher.', 'error');
                }
            });
        }
    });
};

const formatDateTime = (dateStr) => {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        if (isNaN(d.getTime())) return '-';
        return d.toLocaleDateString('id-ID', {
            year: 'numeric',
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return dateStr;
    }
};

const isUnlimitedDuration = (duration) => {
    if (!duration) return false;
    const normalized = String(duration).trim().toLowerCase();
    return ['unlimited', 'tanpa batas', 'tanpa limit', 'lifetime', 'selamanya'].includes(normalized);
};

const getExpireEstimate = (voucher) => {
    if (!voucher?.used_at || !voucher?.profile?.duration) return null;
    const durStr = voucher.profile.duration.toLowerCase();
    if (durStr.includes('mengikuti') || isUnlimitedDuration(durStr)) return null;
    
    let seconds = 0;
    const match = durStr.match(/(\d+)\s*(jam|hari|minggu|menit|h|d|w|m)?/);
    if (match) {
        const val = parseInt(match[1]);
        const unit = match[2] || 'h';
        if (unit.startsWith('jam') || unit === 'h') seconds = val * 3600;
        else if (unit.startsWith('hari') || unit === 'd') seconds = val * 86400;
        else if (unit.startsWith('minggu') || unit === 'w') seconds = val * 604800;
        else if (unit.startsWith('menit') || unit === 'm') seconds = val * 60;
    }
    if (!seconds) return null;
    
    try {
        const start = new Date(voucher.used_at).getTime();
        const expireTime = new Date(start + seconds * 1000);
        return expireTime.toLocaleDateString('id-ID', {
            month: 'short',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch (e) {
        return null;
    }
};

// Search & Connection Filter for Customers tab
const searchCustomer = ref(props.filters?.search_customer || '');
const connectionStatusFilter = ref(props.filters?.connection_status || '');

const doFilterCustomers = () => {
    router.get('/vouchers/free', {
        tab: 'customers',
        search_customer: searchCustomer.value,
        connection_status: connectionStatusFilter.value,
    }, {
        preserveState: true,
        replace: true
    });
};

const filterCustomerByConnection = (status) => {
    currentTab.value = 'customers';
    if (connectionStatusFilter.value === status) {
        connectionStatusFilter.value = '';
    } else {
        connectionStatusFilter.value = status;
    }
    doFilterCustomers();
};

const setCustomerConnection = (status) => {
    connectionStatusFilter.value = status;
    doFilterCustomers();
};

const resetCustomerFilter = () => {
    searchCustomer.value = '';
    connectionStatusFilter.value = '';
    doFilterCustomers();
};

// Selection and bulk actions
const selectedVouchers = ref([]);
const isAllSelected = computed(() => {
    const list = props.vouchers?.data || [];
    return list.length > 0 && selectedVouchers.value.length === list.length;
});

const toggleSelectAll = (e) => {
    if (e.target.checked) {
        selectedVouchers.value = (props.vouchers?.data || []).map(v => v.id);
    } else {
        selectedVouchers.value = [];
    }
};

const printSelected = () => {
    if (selectedVouchers.value.length === 0) return;
    const url = `/vouchers/print?ids=${selectedVouchers.value.join(',')}`;
    window.open(url, '_blank');
};

const printSingle = (id) => {
    window.open(`/vouchers/print?ids=${id}`, '_blank');
};

// Print & Selection for Pelanggan ONT Hotspot Gratis
const selectedCustomers = ref([]);
const printablePageCustomers = computed(() => {
    return (props.customers?.data || []).filter((c) => Boolean(c?.ont?.hotspot_user));
});
const isAllCustomersSelected = computed(() => {
    const list = printablePageCustomers.value;
    return list.length > 0 && list.every((c) => selectedCustomers.value.includes(c.id));
});
const toggleSelectAllCustomers = (e) => {
    if (e.target.checked) {
        selectedCustomers.value = printablePageCustomers.value.map((c) => c.id);
    } else {
        selectedCustomers.value = [];
    }
};
const printCustomerHotspot = (customer) => {
    if (!customer?.ont?.hotspot_user) return;
    window.open(`/vouchers/print?customer_ids=${customer.id}`, '_blank');
};
const printSelectedCustomers = () => {
    if (selectedCustomers.value.length === 0) return;
    window.open(`/vouchers/print?customer_ids=${selectedCustomers.value.join(',')}`, '_blank');
};

const bulkDelete = () => {
    if (selectedVouchers.value.length === 0) return;
    Swal.fire({
        title: `Hapus ${selectedVouchers.value.length} Voucher Gratis?`,
        text: 'Voucher terpilih akan dihapus permanen dari sistem dan RADIUS.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus Semua!'
    }).then((res) => {
        if (res.isConfirmed) {
            router.post('/vouchers/bulk-destroy', {
                ids: selectedVouchers.value
            }, {
                preserveScroll: true,
                onSuccess: () => {
                    selectedVouchers.value = [];
                    Swal.fire('Terhapus!', 'Voucher gratis terpilih berhasil dihapus.', 'success');
                }
            });
        }
    });
};

const deleteVoucher = (id) => {
    Swal.fire({
        title: 'Hapus Voucher Gratis?',
        text: 'Voucher ini akan dihapus dari sistem dan VizBillRadius.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus!'
    }).then((res) => {
        if (res.isConfirmed) {
            router.post(`/vouchers/${id}/delete`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire('Terhapus!', 'Voucher gratis berhasil dihapus.', 'success');
                }
            });
        }
    });
};

const toggling = ref(null);
const toggleStatus = (voucher) => {
    const action = voucher.is_active ? 'Nonaktifkan' : 'Aktifkan';
    if (!confirm(`${action} voucher ${voucher.code}?`)) return;
    toggling.value = voucher.id;
    router.post(`/vouchers/${voucher.id}/toggle-status`, {}, {
        preserveScroll: true,
        onFinish: () => (toggling.value = null)
    });
};

// 1. Putuskan Sesi Online Aktif (Kick CoA + MikroTik API + Cookie Cleanup)
const kickingVoucher = ref(null);
const kickVoucherSession = (voucher) => {
    Swal.fire({
        title: `Putuskan Sesi ${voucher.code}?`,
        text: 'Perangkat pengguna akan diputus seketika dari jaringan hotspot VizBillRadius dan cookie hotspot dibersihkan.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Putuskan (Kick)!',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            kickingVoucher.value = voucher.id;
            router.post(`/vouchers/free/${voucher.id}/disconnect`, {}, {
                preserveScroll: true,
                onSuccess: (page) => {
                    kickingVoucher.value = null;
                    const errMsg = page?.props?.flash?.error;
                    if (errMsg) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Informasi Sesi',
                            text: errMsg,
                        });
                        return;
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Sesi Diputuskan',
                        text: page?.props?.flash?.success || `Koneksi voucher ${voucher.code} berhasil diputus dari hotspot.`,
                        timer: 2500,
                        showConfirmButton: false
                    });
                },
                onError: () => {
                    kickingVoucher.value = null;
                    Swal.fire('Gagal', 'Terjadi kesalahan saat memutuskan sesi.', 'error');
                },
                onFinish: () => {
                    kickingVoucher.value = null;
                }
            });
        }
    });
};

const escapeHtml = (val) => String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

// 1B. Putuskan Sesi Hotspot Gratis Pelanggan ONT (CoA + MikroTik API + Cookie Cleanup, tanpa menyentuh PPPoE)
const kickingCustomer = ref(null);
const kickCustomerHotspot = (customer) => {
    const hsUser = customer?.ont?.hotspot_user || '-';
    const sess = customer?.hotspot_session || null;
    const safeName = escapeHtml(customer.name || '-');
    const safeCode = escapeHtml(customer.customer_code || '-');
    const safeUser = escapeHtml(hsUser);
    const safeIp = escapeHtml(sess?.ip_address || '');
    const safeMac = escapeHtml(sess?.mac_address || '');
    const safeNas = escapeHtml(sess?.nas_ip || '');
    const detailLines = [
        `<div class="text-left text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1 mt-2">`,
        `<div><span class="text-slate-500">Pelanggan:</span> <b class="text-slate-900">${safeName}</b> <span class="font-mono text-slate-500">(${safeCode})</span></div>`,
        `<div><span class="text-slate-500">Hotspot User:</span> <b class="font-mono text-rose-700">${safeUser}</b></div>`,
        sess?.ip_address && sess.ip_address !== '-' ? `<div><span class="text-slate-500">IP / MAC:</span> <span class="font-mono">${safeIp}${sess?.mac_address && sess.mac_address !== '-' ? ' &bull; ' + safeMac : ''}</span></div>` : '',
        sess?.nas_ip && sess.nas_ip !== '-' ? `<div><span class="text-slate-500">NAS Router:</span> <span class="font-mono">${safeNas}</span></div>` : '',
        `</div>`,
        `<p class="text-xs text-slate-600 mt-3">Sesi hotspot & cookie perangkat akan diputus seketika agar tidak auto-login ulang. <b>Koneksi PPPoE modem ONT tetap aman dan tidak terputus.</b></p>`,
    ].join('');

    Swal.fire({
        title: `Kick Hotspot ${hsUser}?`,
        html: detailLines,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Kick Hotspot!',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (!res.isConfirmed) return;
        kickingCustomer.value = customer.id;
        router.post(`/vouchers/free/customer/${customer.id}/disconnect`, {}, {
            preserveScroll: true,
            onSuccess: (page) => {
                kickingCustomer.value = null;
                const errMsg = page?.props?.flash?.error;
                if (errMsg) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Informasi Sesi',
                        text: errMsg,
                    });
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Hotspot Diputuskan',
                    text: page?.props?.flash?.success || `Sesi hotspot ${hsUser} milik ${customer.name} berhasil diputuskan.`,
                    timer: 2800,
                    showConfirmButton: false
                });
            },
            onError: (errors) => {
                kickingCustomer.value = null;
                const msg = errors?.message || 'Terjadi kesalahan saat memutuskan sesi hotspot pelanggan.';
                Swal.fire('Gagal', msg, 'error');
            },
            onFinish: () => {
                kickingCustomer.value = null;
            }
        });
    });
};

// 2. Reset Binding MAC / Buka Kunci Perangkat
const resettingMac = ref(null);
const resetVoucherMac = (voucher) => {
    Swal.fire({
        title: `Reset MAC ${voucher.code}?`,
        text: 'Kunci MAC address perangkat akan dihapus dari VizBillRadius sehingga voucher dapat dipakai di perangkat/HP lain.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#6366f1',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Reset MAC!',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            resettingMac.value = voucher.id;
            router.post(`/vouchers/free/${voucher.id}/reset-mac`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    resettingMac.value = null;
                    Swal.fire({
                        icon: 'success',
                        title: 'MAC Di-reset',
                        text: `Binding MAC voucher ${voucher.code} berhasil dihapus.`,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: () => {
                    resettingMac.value = null;
                    Swal.fire('Gagal', 'Terjadi kesalahan saat me-reset MAC voucher.', 'error');
                },
                onFinish: () => {
                    resettingMac.value = null;
                }
            });
        }
    });
};

// 3. Edit Modal Handlers & Form State
const showEditModal = ref(false);
const editingVoucher = ref(null);
const editForm = useForm({
    username: '',
    password: '',
    buyer_name: '',
    buyer_phone: '',
    voucher_profile_id: '',
});

const openEditModal = (voucher) => {
    editingVoucher.value = voucher;
    editForm.reset();
    editForm.clearErrors();
    editForm.username = voucher.username || voucher.code || '';
    editForm.password = voucher.password || '';
    editForm.buyer_name = voucher.buyer_name || '';
    editForm.buyer_phone = voucher.buyer_phone || '';
    editForm.voucher_profile_id = voucher.voucher_profile_id || (props.freeProfiles?.[0]?.id || props.allProfiles?.[0]?.id || '');
    showEditModal.value = true;
};

const closeEditModal = () => {
    showEditModal.value = false;
    editingVoucher.value = null;
};

const submitEditForm = () => {
    if (!editingVoucher.value) return;
    editForm.post(`/vouchers/free/${editingVoucher.value.id}/update`, {
        preserveScroll: true,
        onSuccess: (page) => {
            closeEditModal();
            const warningMsg = page?.props?.flash?.warning;
            const successMsg = page?.props?.flash?.success;
            if (warningMsg) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Perhatian Sinkronisasi RADIUS',
                    text: warningMsg,
                    confirmButtonText: 'Mengerti'
                });
                return;
            }
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Diperbarui',
                text: successMsg || 'Data voucher gratis berhasil disimpan dan disinkronkan ke VizBillRadius.',
                timer: 2200,
                showConfirmButton: false
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors || {})[0];
            if (firstError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Username / Data Ditolak',
                    text: firstError,
                });
            }
        }
    });
};

// 1-Click Sync/Generate for Customer ONT
const syncingCustomer = ref(null);
const syncingAllCustomers = ref(false);
const syncAllFreeCustomers = () => {
    Swal.fire({
        title: 'Perbaiki & Sinkron Semua Hotspot Gratis?',
        text: 'Sistem akan memisahkan username yang bentrok dengan PPPoE (mengembalikan PPPoE ke paket asli), membuatkan akun unik bagi yang kosong, dan menyinkronkan semuanya ke VizBillRadius.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#4f46e5',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Jalankan Sekarang',
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (!res.isConfirmed) return;
        syncingAllCustomers.value = true;
        router.post('/vouchers/free/customers/sync-all', {}, {
            preserveScroll: true,
            onSuccess: (page) => {
                syncingAllCustomers.value = false;
                Swal.fire({
                    icon: 'success',
                    title: 'Selesai!',
                    text: page?.props?.flash?.success || 'Seluruh akun hotspot gratis pelanggan berhasil diperbaiki dan disinkronkan ke VizBillRadius.',
                });
            },
            onError: () => {
                syncingAllCustomers.value = false;
                Swal.fire('Gagal', 'Terjadi kesalahan saat menyinkronkan massal hotspot gratis.', 'error');
            },
            onFinish: () => {
                syncingAllCustomers.value = false;
            }
        });
    });
};

const syncVoucherForCustomer = (customer) => {
    syncingCustomer.value = customer.id;
    router.post(`/vouchers/free/customer/${customer.id}`, {}, {
        preserveScroll: true,
        onSuccess: (page) => {
            syncingCustomer.value = null;
            Swal.fire({
                icon: 'success',
                title: 'Tersinkronisasi!',
                text: page?.props?.flash?.success || `Voucher gratis untuk ${customer.name} berhasil dibuat / disinkronkan ke VizBillRadius.`,
            });
        },
        onError: () => {
            syncingCustomer.value = null;
            Swal.fire('Gagal', 'Terjadi kesalahan saat menyinkronkan voucher pelanggan.', 'error');
        }
    });
};

// Clipboard Helper
const copyText = (txt, label = 'Teks') => {
    if (!txt || txt === '-') return;
    navigator.clipboard.writeText(txt).then(() => {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `${label} disalin ke clipboard!`,
            showConfirmButton: false,
            timer: 1500,
            timerProgressBar: true
        });
    });
};

// Modal and Forms
const showModal = ref(false);
const activeModalTab = ref('single');

const freeOnlyProfiles = computed(() => {
    if (props.freeProfiles && props.freeProfiles.length > 0) {
        return props.freeProfiles;
    }
    return (props.allProfiles || []).filter((prof) => Number(prof.price || 0) <= 0);
});

const regularProfilesForFree = computed(() => {
    const freeIds = new Set(freeOnlyProfiles.value.map((prof) => Number(prof.id)));
    return (props.allProfiles || []).filter((prof) => !freeIds.has(Number(prof.id)));
});

const availableProfiles = computed(() => {
    const combined = [...freeOnlyProfiles.value, ...regularProfilesForFree.value];
    if (combined.length > 0) {
        return combined;
    }
    return props.allProfiles || [];
});

const defaultProfileId = computed(() => {
    return props.freeProfile?.id || freeOnlyProfiles.value[0]?.id || availableProfiles.value[0]?.id || '';
});

// Helper Generate Random Chars
function getRandomChars(len = 6, numericOnly = false) {
    const chars = numericOnly ? '0123456789' : 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let res = '';
    for (let i = 0; i < len; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return res;
}

function generateRandomUsername() {
    singleForm.username = 'FREE-' + getRandomChars(6);
}

function generateRandomPassword() {
    singleForm.password = getRandomChars(6);
}

const singleForm = useForm({
    mode: 'single',
    is_free: true,
    cost_type: 'free',
    voucher_profile_id: '',
    login_type: 'username_only',
    username: '',
    password: '',
    customer_id: '',
});

const bulkForm = useForm({
    mode: 'bulk',
    is_free: true,
    cost_type: 'free',
    voucher_profile_id: '',
    amount: 10,
    prefix: 'FREE-',
    length: 6,
    type: 'vc',
    combination: 'alphanumeric',
});

const openGenerateModal = () => {
    singleForm.reset();
    singleForm.clearErrors();
    singleForm.is_free = true;
    singleForm.cost_type = 'free';
    singleForm.voucher_profile_id = defaultProfileId.value;
    generateRandomUsername();

    bulkForm.reset();
    bulkForm.clearErrors();
    bulkForm.is_free = true;
    bulkForm.cost_type = 'free';
    bulkForm.voucher_profile_id = defaultProfileId.value;

    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
};

const submitSingleForm = () => {
    singleForm.is_free = true;
    singleForm.cost_type = 'free';
    singleForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            closeModal();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Dibuat',
                text: `Voucher gratis ${singleForm.username} berhasil di-generate.`,
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors || {})[0];
            if (firstError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Username / Data Ditolak',
                    text: firstError,
                });
            }
        }
    });
};

const submitBulkForm = () => {
    bulkForm.is_free = true;
    bulkForm.cost_type = 'free';
    bulkForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            closeModal();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Generate Massal',
                text: `${bulkForm.amount} Voucher gratis berhasil di-generate dan tersimpan ke RADIUS.`,
            });
        }
    });
};

// ==========================================
// Detail Modal & WhatsApp Actions
// ==========================================
const showDetailModal = ref(false);
const detailVoucher = ref(null);

const openDetailModal = (voucher) => {
    detailVoucher.value = voucher;
    showDetailModal.value = true;
};

const closeDetailModal = () => {
    showDetailModal.value = false;
    detailVoucher.value = null;
};

const formatWaPhone = (phone) => {
    if (!phone) return '';
    let cleaned = phone.toString().replace(/\D/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.substring(1);
    } else if (cleaned.startsWith('8')) {
        cleaned = '62' + cleaned;
    }
    return cleaned;
};

const sendWhatsAppVoucher = (voucher) => {
    if (!voucher) return;
    const phone = voucher.buyer_phone || voucher.customer?.phone;
    const cleanPhone = formatWaPhone(phone);
    if (!cleanPhone) return;

    const buyerName = voucher.buyer_name || voucher.customer?.name || 'Kak';
    const profileName = voucher.profile?.name || 'Paket Hotspot Gratis';
    const duration = voucher.profile?.duration ? ` (${voucher.profile.duration})` : '';

    let credText = '';
    if (voucher.password && voucher.password !== voucher.username && voucher.password !== voucher.code) {
        credText = `🔑 *Username:* ${voucher.username}\n🔒 *Password:* ${voucher.password}`;
    } else {
        credText = `🔑 *Kode Voucher:* ${voucher.code || voucher.username}\n_(Username dan Password sama)_`;
    }

    const message = `Halo Kak *${buyerName}*,\nBerikut detail voucher internet WiFi gratis Anda:\n\n🎁 *Paket:* ${profileName}${duration}\n💰 *Tarif:* Gratis (Rp 0)\n\n${credText}\n\n🌐 *Cara Login:*\n1. Hubungkan HP/Laptop ke WiFi Hotspot\n2. Buka browser dan masukkan Kode Login di atas\n3. Klik Login untuk mulai berselancar internet\n\nTerima kasih! 🙏`;
    const url = `https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(message)}`;
    window.open(url, '_blank');
};
</script>
