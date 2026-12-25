<template>
    <component :is="layoutComponent" title="Data Voucher" subtitle="Kelola dan generate voucher hotspot">
        <div v-if="layoutComponent === ClientAreaLayout" class="relative overflow-hidden rounded-2xl bg-white dark:bg-slate-900/85 border border-slate-200/80 dark:border-slate-700/70 px-5 py-4 sm:px-6 sm:py-5 mb-6 shadow-xs">
            <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-500 opacity-85"></div>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30">
                            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 animate-pulse"></span>
                            Layanan Hotspot Voucher
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">Semua Data Voucher</h1>
                    <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-0.5">Kelola stok, generate, cetak, dan bagikan voucher hotspot Anda dengan cepat.</p>
                </div>
                <Link href="/client-area/dashboard" class="px-4 py-2.5 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/80 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap self-start sm:self-auto">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Dashboard</span>
                </Link>
            </div>
        </div>
        <!-- TAB PEMISAH KANAL PENJUALAN VOUCHER -->
        <VoucherChannelTabs
            :model-value="categoryFilter"
            :counts="stats?.category_counts || { all: stats?.total ?? 0, consignment: 0, reseller: 0, office: 0 }"
            :is-reseller="isReseller"
            @select="selectCategory"
        />

        <!-- EXECUTIVE KPI CARDS -->
        <div class="grid grid-cols-2 sm:grid-cols-2 lg:grid-cols-5 gap-3.5 sm:gap-4 mb-6">
            <!-- Card 1: Total Voucher -->
            <div 
                @click="filterByStatus('')" 
                :class="statusFilter === '' && !search && !resellerFilter && !areaFilter && !categoryFilter ? 'ring-2 ring-indigo-500/40 border-indigo-500 dark:border-indigo-400 bg-indigo-50/20 dark:bg-indigo-500/10' : 'border-slate-200/80 dark:border-slate-700/70 bg-white dark:bg-slate-900/90 hover:border-indigo-300 dark:hover:border-indigo-500/50 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Voucher</span>
                    <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 border border-indigo-100 dark:border-indigo-500/25 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums">
                        {{ Number(stats?.total || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 flex items-center gap-1.5 font-medium">
                        <span>{{ activeCategorySubtitle }}</span>
                    </div>
                </div>
            </div>

            <!-- Card 2: Voucher Tersedia -->
            <div 
                @click="filterByStatus('available')" 
                :class="statusFilter === 'available' ? 'ring-2 ring-blue-500/40 border-blue-500 dark:border-blue-400 bg-blue-50/25 dark:bg-blue-500/10' : 'border-slate-200/80 dark:border-slate-700/70 bg-white dark:bg-slate-900/90 hover:border-blue-300 dark:hover:border-blue-500/50 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-sky-400 to-cyan-400"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-blue-700 dark:text-blue-400 uppercase tracking-wider">Tersedia</span>
                    <div class="w-9 h-9 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-400 border border-blue-100 dark:border-blue-500/25 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-extrabold text-blue-700 dark:text-blue-300 tracking-tight tabular-nums">
                        {{ Number(stats?.available || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-blue-600 dark:text-blue-400 font-semibold mt-0.5 truncate tabular-nums" :title="'Potensi Rp ' + Number(stats?.nominal_available || 0).toLocaleString('id-ID')">
                        Potensi Rp {{ Number(stats?.nominal_available || 0).toLocaleString('id-ID') }}
                    </div>
                </div>
            </div>

            <!-- Card 3: Voucher Digunakan -->
            <div 
                @click="filterByStatus('used')" 
                :class="statusFilter === 'used' ? 'ring-2 ring-emerald-500/40 border-emerald-500 dark:border-emerald-400 bg-emerald-50/25 dark:bg-emerald-500/10' : 'border-slate-200/80 dark:border-slate-700/70 bg-white dark:bg-slate-900/90 hover:border-emerald-300 dark:hover:border-emerald-500/50 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-400 to-green-400"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wider">Digunakan</span>
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border border-emerald-100 dark:border-emerald-500/25 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-extrabold text-emerald-700 dark:text-emerald-300 tracking-tight tabular-nums">
                        {{ Number(stats?.used || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] font-semibold mt-1 flex items-center gap-1.5 flex-wrap">
                        <button 
                            type="button"
                            @click.stop="filterByStatus('online')"
                            :class="statusFilter === 'online' ? 'bg-emerald-600 text-white shadow-2xs font-bold' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30 hover:bg-emerald-100'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer tabular-nums"
                            title="Filter Hanya Voucher Online"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="statusFilter === 'online' ? 'bg-white' : 'bg-emerald-500 animate-pulse'"></span>
                            {{ Number(stats?.online || 0) }} Online
                        </button>
                        <button 
                            type="button"
                            @click.stop="filterByStatus('offline')"
                            :class="statusFilter === 'offline' ? 'bg-rose-600 text-white shadow-2xs font-bold' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/70 dark:border-rose-500/30 hover:bg-rose-100'"
                            class="px-2 py-0.5 rounded-md flex items-center gap-1 text-[10px] transition-all cursor-pointer tabular-nums"
                            title="Filter Hanya Voucher Offline"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="statusFilter === 'offline' ? 'bg-white' : 'bg-rose-500'"></span>
                            {{ Number(stats?.offline || 0) }} Offline
                        </button>
                    </div>
                </div>
            </div>

            <!-- Card 4: Voucher Expired -->
            <div 
                @click="filterByStatus('expired')" 
                :class="statusFilter === 'expired' ? 'ring-2 ring-rose-500/40 border-rose-500 dark:border-rose-400 bg-rose-50/25 dark:bg-rose-500/10' : 'border-slate-200/80 dark:border-slate-700/70 bg-white dark:bg-slate-900/90 hover:border-rose-300 dark:hover:border-rose-500/50 hover:shadow-md'"
                class="border rounded-2xl p-4 shadow-xs transition-all duration-200 cursor-pointer relative overflow-hidden group flex flex-col justify-between"
            >
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-rose-500 via-red-400 to-orange-400"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-rose-700 dark:text-rose-400 uppercase tracking-wider">Expired</span>
                    <div class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-100 dark:border-rose-500/25 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-2xl font-extrabold text-rose-700 dark:text-rose-300 tracking-tight tabular-nums">
                        {{ Number(stats?.expired || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-rose-600 dark:text-rose-400 font-medium mt-0.5">
                        Masa aktif habis
                    </div>
                </div>
            </div>

            <!-- Card 5: Omset Terpakai -->
            <div 
                class="border border-purple-200/80 dark:border-purple-500/35 bg-white dark:bg-slate-900/90 rounded-2xl p-4 shadow-xs hover:shadow-md transition-all duration-200 relative overflow-hidden group flex flex-col justify-between col-span-2 sm:col-span-1 lg:col-span-1"
            >
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-500 via-purple-500 to-fuchsia-400"></div>
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold text-purple-700 dark:text-purple-300 uppercase tracking-wider">Omset Terpakai</span>
                    <div class="w-9 h-9 rounded-xl bg-purple-50 dark:bg-purple-500/15 text-purple-600 dark:text-purple-400 border border-purple-100 dark:border-purple-500/25 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="text-lg sm:text-xl font-extrabold text-purple-700 dark:text-purple-300 tracking-tight truncate tabular-nums" :title="'Rp ' + Number(stats?.nominal_used || 0).toLocaleString('id-ID')">
                        Rp {{ Number(stats?.nominal_used || 0).toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold mt-0.5">
                        Voucher berbayar terjual
                    </div>
                </div>
            </div>
        </div>

        <!-- BANNER RINGKASAN KASBON BELUM LUNAS (TERPISAH PER KANAL - KHUSUS ADMIN) -->
        <div
            v-if="!isReseller && Number(stats?.kasbon_count || 0) > 0"
            class="mb-4 px-4 py-3 rounded-2xl border border-rose-200 dark:border-rose-500/35 bg-gradient-to-r from-rose-50 via-amber-50/70 to-white dark:from-rose-950/40 dark:via-amber-950/20 dark:to-slate-900 flex flex-col lg:flex-row lg:items-center justify-between gap-3 shadow-2xs"
        >
            <div class="flex items-start sm:items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 flex items-center justify-center shrink-0 text-base">
                    ⏳
                </div>
                <div>
                    <p class="text-xs sm:text-sm font-bold text-rose-900 dark:text-rose-200">
                        {{ Number(stats?.kasbon_count || 0).toLocaleString('id-ID') }}
                        {{ categoryFilter === 'reseller'
                            ? 'Voucher Kasbon Dijual Reseller Belum Lunas'
                            : (categoryFilter === 'office'
                                ? 'Voucher Kasbon Dijual oleh Kantor Belum Lunas'
                                : 'Voucher Kasbon Belum Lunas') }}
                        <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-lg bg-rose-600 text-white text-[11px] font-extrabold tabular-nums">
                            Rp {{ Number(stats?.kasbon_nominal || 0).toLocaleString('id-ID') }}
                        </span>
                    </p>
                    <div v-if="categoryFilter === ''" class="flex flex-wrap items-center gap-1.5 mt-1.5">
                        <button
                            v-if="Number(stats?.kasbon_reseller_count || 0) > 0"
                            type="button"
                            @click="selectCategoryAndStatus('reseller', 'kasbon')"
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-[11px] font-bold transition cursor-pointer tabular-nums"
                        >
                            <span>📦 Dijual Reseller: {{ Number(stats?.kasbon_reseller_count || 0).toLocaleString('id-ID') }}</span>
                            <span class="text-indigo-600 font-extrabold">(Rp {{ Number(stats?.kasbon_reseller_nominal || 0).toLocaleString('id-ID') }})</span>
                        </button>
                        <button
                            v-if="Number(stats?.kasbon_office_count || 0) > 0"
                            type="button"
                            @click="selectCategoryAndStatus('office', 'kasbon')"
                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 text-[11px] font-bold transition cursor-pointer tabular-nums"
                        >
                            <span>🏢 Dijual Kantor: {{ Number(stats?.kasbon_office_count || 0).toLocaleString('id-ID') }}</span>
                            <span class="text-slate-900 font-extrabold">(Rp {{ Number(stats?.kasbon_office_nominal || 0).toLocaleString('id-ID') }})</span>
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-1">
                        Klik tombol filter untuk melihat voucher kasbon sesuai kategori, lalu lunasi satuan atau centang banyak untuk <b>Lunasi Massal</b>.
                    </p>
                </div>
            </div>
            <button
                type="button"
                @click="filterByStatus('kasbon')"
                :class="statusFilter === 'kasbon'
                    ? 'bg-slate-800 hover:bg-slate-900 text-white'
                    : 'bg-rose-600 hover:bg-rose-700 text-white'"
                class="px-3.5 py-2 rounded-xl text-xs font-bold shadow-xs transition-colors shrink-0 cursor-pointer self-start lg:self-auto"
            >
                {{ statusFilter === 'kasbon' ? '✕ Tampilkan Semua Status' : '🔍 Filter Voucher Kasbon' }}
            </button>
        </div>

        <!-- BANNER RINGKASAN KONSINYASI BELUM DISETOR (KHUSUS ADMIN) -->
        <div
            v-if="!isReseller && (categoryFilter === '' || categoryFilter === 'consignment') && Number(stats?.consignment_unsettled_count || 0) > 0"
            class="mb-4 px-4 py-3 rounded-2xl border border-indigo-200 dark:border-indigo-500/35 bg-gradient-to-r from-indigo-50 via-teal-50/60 to-white dark:from-indigo-950/40 dark:via-teal-950/20 dark:to-slate-900 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 shadow-2xs"
        >
            <div class="flex items-center gap-3">
                <div class="w-9 h-9 rounded-xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 flex items-center justify-center shrink-0 text-base">
                    🤝
                </div>
                <div>
                    <p class="text-xs sm:text-sm font-bold text-indigo-950 dark:text-indigo-200">
                        {{ Number(stats?.consignment_unsettled_count || 0).toLocaleString('id-ID') }} Voucher Konsinyasi Terpakai Belum Disetor
                        <span class="ml-1.5 inline-flex items-center px-2 py-0.5 rounded-lg bg-indigo-600 text-white text-[11px] font-extrabold tabular-nums">
                            Rp {{ Number(stats?.consignment_unsettled_nominal || 0).toLocaleString('id-ID') }}
                        </span>
                    </p>
                    <p class="text-[11px] text-slate-600 dark:text-slate-400">
                        Voucher titip jual yang sudah laku digunakan pelanggan dan menunggu setoran modal ke ISP.
                    </p>
                </div>
            </div>
            <button
                type="button"
                @click="categoryFilter === 'consignment' && statusFilter === 'consignment_unsettled' ? filterByStatus('consignment_unsettled') : selectCategoryAndStatus('consignment', 'consignment_unsettled')"
                :class="categoryFilter === 'consignment' && statusFilter === 'consignment_unsettled'
                    ? 'bg-slate-800 hover:bg-slate-900 text-white'
                    : 'bg-indigo-600 hover:bg-indigo-700 text-white'"
                class="px-3.5 py-2 rounded-xl text-xs font-bold shadow-xs transition-colors shrink-0 cursor-pointer self-start sm:self-auto"
            >
                {{ categoryFilter === 'consignment' && statusFilter === 'consignment_unsettled' ? '✕ Tampilkan Semua Konsinyasi' : '🔍 Filter Konsinyasi Belum Disetor' }}
            </button>
        </div>

        <!-- FILTER BAR & ACTIONS -->
        <div class="mb-6 flex flex-col lg:flex-row justify-between items-stretch lg:items-center gap-3">
            <div class="flex flex-wrap items-center gap-2 flex-1">
                <!-- Search Input -->
                <div class="relative flex-1 min-w-[200px]">
                    <input 
                        v-model="search" 
                        type="text" 
                        placeholder="Cari kode/username/nama pembeli/no hp/reseller..." 
                        class="w-full pl-10 pr-4 py-2 bg-white dark:bg-slate-900 border border-gray-300 dark:border-slate-700 text-gray-900 dark:text-slate-100 placeholder-gray-400 dark:placeholder-slate-500 rounded-xl focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 text-sm shadow-2xs"
                        @keyup.enter="doFilter"
                    >
                    <svg class="w-5 h-5 text-gray-400 dark:text-slate-500 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                    </svg>
                </div>

                <!-- Status Filter -->
                <select v-model="statusFilter" @change="doFilter" class="bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-slate-100 rounded-xl text-sm shadow-2xs focus:ring-indigo-500 focus:border-indigo-500">
                    <option value="">Semua Status</option>
                    <option value="available">Tersedia</option>
                    <option value="used">Digunakan</option>
                    <option v-if="!isReseller && categoryFilter !== 'consignment'" value="kasbon">⏳ Kasbon / Belum Lunas</option>
                    <option v-if="!isReseller && (categoryFilter === '' || categoryFilter === 'consignment')" value="consignment">🤝 Semua Konsinyasi</option>
                    <option v-if="!isReseller && (categoryFilter === '' || categoryFilter === 'consignment')" value="consignment_unsettled">🤝 Konsinyasi Belum Disetor</option>
                    <option v-if="!isReseller && (categoryFilter === '' || categoryFilter === 'consignment')" value="consignment_settled">✅ Konsinyasi Sudah Disetor</option>
                    <option value="online">🟢 Sesi Online</option>
                    <option value="offline">🔴 Sesi Offline</option>
                    <option value="expired">Expired</option>
                </select>

                <!-- Reseller Filter -->
                <select v-if="layoutComponent === AppLayout && categoryFilter !== 'office'" v-model="resellerFilter" @change="doFilter" class="bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-slate-100 rounded-xl text-sm shadow-2xs focus:ring-indigo-500 focus:border-indigo-500 max-w-[220px]">
                    <option value="">Semua Pemilik / Reseller</option>
                    <option v-if="categoryFilter === ''" value="system">🏢 Kantor / System</option>
                    <option v-for="res in resellers" :key="res.id" :value="res.id">
                        👤 {{ res.customer?.name || ('Reseller #' + res.id) }}
                    </option>
                </select>

                <!-- Area / Wilayah Filter -->
                <select v-if="layoutComponent === AppLayout" v-model="areaFilter" @change="doFilter" class="bg-white dark:bg-slate-900 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-slate-100 rounded-xl text-sm shadow-2xs focus:ring-indigo-500 focus:border-indigo-500 max-w-[220px]">
                    <option value="">Semua Area / Wilayah</option>
                    <option v-for="area in areas" :key="area.id" :value="area.id">
                        📍 {{ area.name }}
                    </option>
                </select>

                <!-- Reset Button -->
                <button 
                    v-if="search || statusFilter || resellerFilter || areaFilter || categoryFilter" 
                    @click="resetFilter" 
                    class="px-3 py-2 bg-gray-100 dark:bg-slate-800 hover:bg-gray-200 dark:hover:bg-slate-700 text-gray-600 dark:text-slate-300 rounded-xl text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-2xs"
                    title="Reset Filter"
                >
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    <span>Reset</span>
                </button>
            </div>
            
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    v-if="!isReseller && selectedKasbonVouchers.length > 0"
                    @click="bulkSettleKasbon"
                    class="px-4 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-sm font-semibold shadow-sm flex items-center gap-2 transition-colors cursor-pointer"
                    :title="`Lunasi ${selectedKasbonVouchers.length} voucher kasbon terpilih (Rp ${selectedKasbonTotal.toLocaleString('id-ID')})`"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    Lunasi Kasbon ({{ selectedKasbonVouchers.length }})
                </button>
                <div
                    v-if="!isReseller && selectedMandatoryKasbonVouchers.length > 0"
                    class="px-3.5 py-2 bg-rose-50 text-rose-800 border border-rose-200 rounded-xl text-xs font-bold shadow-2xs flex items-center gap-1.5 cursor-default select-none"
                    title="Paket bertanda Wajib Kasbon wajib ditagih melalui Penagihan Kasbon & divalidasi Finance"
                >
                    <span>🔒 {{ selectedMandatoryKasbonVouchers.length }} Wajib Penagihan Kasbon & Validasi</span>
                </div>
                <button v-if="selectedVouchers.length > 0" @click="printSelected" class="px-4 py-2 bg-emerald-600 text-white rounded-xl text-sm font-semibold hover:bg-emerald-700 shadow-sm flex items-center gap-2 transition-colors cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Cetak ({{ selectedVouchers.length }})
                </button>
                <button v-else-if="vouchers.data && vouchers.data.length > 0" @click="printVisible" class="px-3.5 py-2 bg-emerald-50 text-emerald-700 border border-emerald-200 hover:bg-emerald-100 rounded-xl text-sm font-semibold shadow-2xs flex items-center gap-2 transition-colors cursor-pointer" title="Buka Studio Cetak 10 Template Voucher">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Cetak Halaman Ini
                </button>
                <button v-if="Number(vouchers.total) > 0" @click="printAllFiltered" class="px-3.5 py-2 bg-emerald-600 text-white hover:bg-emerald-700 rounded-xl text-sm font-semibold shadow-sm transition-colors cursor-pointer" title="Cetak semua voucher sesuai filter dari seluruh halaman, bukan hanya yang dicentang">
                    Cetak Semua Hasil Filter ({{ Number(vouchers.total).toLocaleString('id-ID') }})
                </button>
                <button v-if="selectedVouchers.length > 0 && can('vouchers_delete')" @click="bulkDelete" class="px-4 py-2 bg-red-600 text-white rounded-xl text-sm font-semibold hover:bg-red-700 shadow-sm flex items-center gap-2 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    Hapus ({{ selectedVouchers.length }})
                </button>
                <button @click="openGenerateModal" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-sm font-semibold shadow-sm flex items-center gap-2 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"/></svg>
                    Generate Voucher
                </button>
            </div>
        </div>

        <!-- VISUAL COLOR INDICATOR LEGEND -->
        <div v-if="can('voucher_free_color_indicator')" class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5 bg-gray-50/90 rounded-xl border border-gray-200 text-xs shadow-2xs mb-4">
            <div class="flex items-center gap-3 flex-wrap">
                <span class="font-bold text-gray-700 text-[11px] uppercase tracking-wider flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21a4 4 0 01-4-4V5a2 2 0 012-2h4a2 2 0 012 2v12a4 4 0 01-4 4zm0 0h12a2 2 0 002-2v-4a2 2 0 00-2-2h-2.343M11 7.343l1.657-1.657a2 2 0 012.828 0l2.829 2.829a2 2 0 010 2.828l-8.486 8.485M7 17h.01"/></svg>
                    Indikator Barisan:
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-100 text-emerald-900 border border-emerald-300 font-bold text-[11px]">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    Barisan Hijau = Sesi Online ({{ stats?.online || 0 }})
                </span>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-rose-100 text-rose-900 border border-rose-300 font-bold text-[11px]">
                    <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                    Barisan Merah = Sesi Offline ({{ stats?.offline || 0 }})
                </span>
            </div>
            <div class="text-[11px] text-gray-500">
                Status sesi voucher real-time VizBillRadius
            </div>
        </div>

        <!-- TABLE -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr>
                            <th class="px-4 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider w-10">
                                <input type="checkbox" @change="toggleSelectAll" :checked="isAllSelected" class="rounded border-gray-300 text-indigo-600 shadow-sm focus:border-indigo-300 focus:ring focus:ring-indigo-200 focus:ring-opacity-50">
                            </th>
                            <th class="px-4 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider whitespace-nowrap w-24">Aksi</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Kode / User</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Password</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Profil</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Pemilik / Area</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Status</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Terpakai Sejak</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Aktif Sampai</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">Penggunaan</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200">
                        <tr 
                            v-for="voucher in vouchers.data" 
                            :key="voucher.id" 
                            :class="[
                                can('voucher_free_color_indicator') 
                                    ? (onlineUsernames.includes(voucher.username) 
                                        ? 'bg-emerald-50/80 hover:bg-emerald-100/90 border-l-4 border-l-emerald-500' 
                                        : 'bg-rose-50/75 hover:bg-rose-100/80 border-l-4 border-l-rose-500')
                                    : 'hover:bg-gray-50'
                            ]"
                            class="transition-colors"
                        >
                            <td class="px-4 py-4">
                                <input type="checkbox" v-model="selectedVouchers" :value="voucher.id" class="rounded border-gray-300 text-indigo-600 shadow-sm">
                            </td>
                            <!-- Kolom Aksi Dropdown di Depan Kode Voucher -->
                            <td class="px-4 py-4 whitespace-nowrap">
                                <button
                                    type="button"
                                    @click.stop="toggleActionDropdown($event, voucher)"
                                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 bg-white dark:bg-slate-800 hover:bg-indigo-50/70 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 hover:text-indigo-700 border border-slate-200/90 dark:border-slate-700 hover:border-indigo-300 rounded-xl transition-all cursor-pointer text-xs font-bold shadow-2xs focus:outline-none relative"
                                    :class="{ 'ring-2 ring-indigo-500/30 bg-indigo-50 text-indigo-700 border-indigo-400': activeDropdownVoucher?.id === voucher.id }"
                                    title="Pilihan Aksi Voucher"
                                >
                                    <span
                                        v-if="!isReseller && voucher.payment_method === 'kasbon' && !voucher.kasbon_paid_at"
                                        class="w-2 h-2 rounded-full bg-rose-500 shrink-0"
                                        title="Kasbon Belum Lunas"
                                    ></span>
                                    <span>Aksi</span>
                                    <svg
                                        class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200"
                                        :class="{ 'rotate-180 text-indigo-600': activeDropdownVoucher?.id === voucher.id }"
                                        fill="none"
                                        stroke="currentColor"
                                        viewBox="0 0 24 24"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>
                            </td>
                            <td class="px-6 py-4">
                                <div class="text-sm font-bold text-gray-900 font-mono">{{ voucher.code }}</div>
                                <div class="text-xs text-gray-500" v-if="voucher.username !== voucher.code">User: {{ voucher.username }}</div>
                                
                                <!-- Nama Pembeli & No HP -->
                                <div v-if="voucher.buyer_name" class="mt-1 flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200 shadow-2xs">
                                        👤 {{ voucher.buyer_name }}
                                    </span>
                                    <span v-if="voucher.buyer_phone" class="text-[10px] text-gray-500 font-mono">({{ voucher.buyer_phone }})</span>
                                </div>

                                <div class="flex items-center gap-1.5 mt-1.5 flex-wrap">
                                    <span v-if="voucher.is_free" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        🎁 Gratis
                                    </span>
                                    <span v-else class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-blue-50 text-blue-700 border border-blue-200">
                                        💰 Berbayar
                                    </span>
                                    <span v-if="voucher.payment_method === 'kasbon'" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200" :title="voucher.kasbon_notes || 'Pembayaran Kasbon / Belum Lunas'">
                                        ⏳ Kasbon{{ voucher.kasbon_due_date ? ' • Tempo ' + new Date(voucher.kasbon_due_date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short' }) : '' }}
                                    </span>
                                    <span v-if="voucher.payment_method === 'kasbon' && !voucher.kasbon_paid_at && voucher.profile?.require_kasbon && hasPendingKasbonValidation(voucher)" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-300" title="Pembayaran sudah diterima penagih & menunggu Validasi Finance di Pelunasan Reseller">
                                        ⏳ Menunggu Validasi
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'kasbon' && !voucher.kasbon_paid_at && voucher.profile?.require_kasbon" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="Pelunasan melalui menu Penagihan Kasbon dan Validasi Pelunasan">
                                        🧾 Via Penagihan Kasbon
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'cash'" class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-50 text-amber-700 border border-amber-200" title="Bayar tunai di kantor / non-saldo">
                                        💵 Tunai/Kantor
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'transfer'" class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-cyan-50 text-cyan-700 border border-cyan-200" title="Bayar transfer bank">
                                        🏦 Transfer
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'consignment' && voucher.consignment_settled_at" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-700 border border-teal-200" :title="voucher.consignment_settlement_notes || 'Konsinyasi sudah disetor ke ISP'">
                                        ✅ Konsinyasi Disetor
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'consignment'" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200" title="Konsinyasi / Titip Jual — setor ke ISP sesuai terjual">
                                        🤝 Konsinyasi
                                    </span>
                                    <span v-else-if="voucher.payment_method === 'balance'" class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-purple-50 text-purple-700 border border-purple-200" title="Potong saldo reseller">
                                        💳 Saldo
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700 font-mono">
                                {{ voucher.password }}
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <div class="font-bold text-gray-900">{{ voucher.profile?.name }}</div>
                                <div v-if="voucher.profile?.duration" class="text-xs text-gray-500 font-medium">{{ voucher.profile.duration }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm">
                                <div v-if="voucher.reseller?.customer?.name || voucher.reseller?.outlet_name || voucher.reseller?.user?.name" class="flex flex-col items-start gap-1">
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-2xs">
                                        <svg class="w-3.5 h-3.5 text-indigo-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                                        </svg>
                                        <span class="font-bold">{{ voucher.reseller?.customer?.name || voucher.reseller?.outlet_name || voucher.reseller?.user?.name }}</span>
                                    </div>
                                    <div class="flex items-center gap-1 flex-wrap">
                                        <span
                                            v-if="voucher.payment_method === 'consignment'"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-teal-800 bg-teal-50 px-1.5 py-0.5 rounded border border-teal-200"
                                            title="Kanal: Voucher Konsinyasi / Titip Jual"
                                        >
                                            🤝 Konsinyasi
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-sky-800 bg-sky-50 px-1.5 py-0.5 rounded border border-sky-200"
                                            title="Kanal: Voucher Dijual Reseller"
                                        >
                                            📦 Dijual Reseller
                                        </span>
                                        <span v-if="voucher.reseller?.customer?.area_model?.name || voucher.reseller?.customer?.areaModel?.name || voucher.reseller?.customer?.area || voucher.reseller?.user?.area?.name" class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
                                            📍 {{ voucher.reseller?.customer?.area_model?.name || voucher.reseller?.customer?.areaModel?.name || voucher.reseller?.customer?.area || voucher.reseller?.user?.area?.name }}
                                        </span>
                                        <span v-if="voucher.payment_method === 'kasbon'" class="text-[10px] font-bold text-rose-700 bg-rose-50 px-1.5 py-0.5 rounded border border-rose-200" title="Kasbon / Belum Lunas">
                                            ⏳ Kasbon
                                        </span>
                                        <span v-else-if="voucher.payment_method === 'cash'" class="text-[10px] font-medium text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded border border-amber-200" title="Bayar Tunai di Kantor">
                                            💵 Tunai (Kantor)
                                        </span>
                                        <span v-else-if="voucher.payment_method === 'transfer'" class="text-[10px] font-medium text-cyan-700 bg-cyan-50 px-1.5 py-0.5 rounded border border-cyan-200" title="Bayar Transfer Bank">
                                            🏦 Transfer
                                        </span>
                                        <span v-else-if="voucher.payment_method === 'consignment' && voucher.consignment_settled_at" class="text-[10px] font-bold text-teal-700 bg-teal-50 px-1.5 py-0.5 rounded border border-teal-200" title="Konsinyasi sudah disetor ke ISP">
                                            ✅ Disetor
                                        </span>
                                        <span v-else-if="voucher.payment_method === 'consignment'" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200" title="Menunggu setor konsinyasi">
                                            ⏳ Titip Jual
                                        </span>
                                        <span v-else-if="voucher.payment_method === 'balance'" class="text-[10px] font-medium text-purple-700 bg-purple-50 px-1.5 py-0.5 rounded border border-purple-200" title="Potong Saldo Reseller">
                                            💳 Saldo Reseller
                                        </span>
                                        <span v-if="voucher.creator?.name" class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200" :title="'Dicetak / Digenerate oleh: ' + voucher.creator.name">
                                            ✍️ {{ voucher.creator.name }}
                                        </span>
                                        <span v-else class="inline-flex items-center gap-1 text-[10px] font-medium text-slate-400 bg-slate-50 px-1.5 py-0.5 rounded border border-slate-200" title="Voucher dibuat sebelum pencatatan akun pembuat aktif">
                                            ✍️ Data lama
                                        </span>
                                    </div>
                                </div>
                                <div v-else class="flex flex-col items-start gap-1">
                                    <div class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-medium bg-gray-100 text-gray-700 border border-gray-200">
                                        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                                        </svg>
                                        <span class="font-semibold">Kantor / System</span>
                                    </div>
                                    <div class="flex items-center gap-1 flex-wrap">
                                        <span
                                            v-if="voucher.payment_method === 'consignment'"
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-teal-800 bg-teal-50 px-1.5 py-0.5 rounded border border-teal-200"
                                            title="Kanal: Voucher Konsinyasi / Titip Jual"
                                        >
                                            🤝 Konsinyasi
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 text-[10px] font-bold text-slate-700 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200"
                                            title="Kanal: Voucher Dijual oleh Kantor"
                                        >
                                            🏢 Dijual Kantor
                                        </span>
                                        <span v-if="voucher.creator?.name" class="inline-flex items-center gap-1 text-[10px] font-bold text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200" :title="'Digenerate oleh: ' + voucher.creator.name">
                                            ✍️ {{ voucher.creator.name }}
                                        </span>
                                        <span v-else class="inline-flex items-center gap-1 text-[10px] font-medium text-slate-400 bg-slate-50 px-1.5 py-0.5 rounded border border-slate-200" title="Voucher dibuat sebelum pencatatan akun pembuat aktif">
                                            ✍️ Data lama
                                        </span>
                                        <span v-if="voucher.customer?.area_model?.name || voucher.customer?.areaModel?.name || voucher.customer?.area" class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
                                            📍 {{ voucher.customer?.area_model?.name || voucher.customer?.areaModel?.name || voucher.customer?.area }}
                                        </span>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span v-if="voucher.status === 'available'" class="px-2 py-1 bg-blue-100 text-blue-700 text-xs font-bold rounded">TERSEDIA</span>
                                <span v-else-if="voucher.status === 'used'" class="px-2 py-1 bg-emerald-100 text-emerald-700 text-xs font-bold rounded">DIGUNAKAN</span>
                                <span v-else class="px-2 py-1 bg-red-100 text-red-700 text-xs font-bold rounded">EXPIRED</span>

                                <div v-if="voucher.is_renewal_archive" class="mt-1">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        🔄 Arsip Diperpanjang
                                    </span>
                                </div>
                                <div v-else-if="voucher.renewed_from_id" class="mt-1">
                                    <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                        🔄 Perpanjangan
                                    </span>
                                </div>

                                <div class="mt-2 flex flex-col gap-1 items-start">
                                    <span v-if="!voucher.is_active" class="inline-flex items-center gap-1.5 px-2 py-1 rounded-md text-[10px] font-bold bg-rose-100 text-rose-700 uppercase tracking-widest">
                                        Nonaktif
                                    </span>
                                    <span v-else-if="onlineUsernames.includes(voucher.username)" class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-800 bg-emerald-100 px-2.5 py-0.5 rounded-full border border-emerald-300 shadow-2xs">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Online
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-800 bg-rose-100 px-2.5 py-0.5 rounded-full border border-rose-300 shadow-2xs">
                                        <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                        Offline
                                    </span>
                                    <span
                                        v-if="voucher.created_at"
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 tabular-nums"
                                        title="Tanggal &amp; Jam Cetak / Generate Voucher"
                                    >
                                        🕒 Cetak: {{ formatPrintedAt(voucher.created_at) }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <div v-if="usageStats[voucher.username]?.first_login">
                                    {{ new Date(usageStats[voucher.username].first_login).toLocaleString('id-ID', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' }) }}
                                </div>
                                <div v-else class="text-gray-400">-</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <div v-if="usageStats[voucher.username]?.first_login && voucher.profile?.duration">
                                    {{ calculateExpiration(usageStats[voucher.username].first_login, voucher.profile.duration) }}
                                </div>
                                <div v-else class="text-gray-400">-</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-700">
                                <div v-if="usageStats[voucher.username]?.total_time !== undefined">
                                    <span :class="usageStats[voucher.username].total_time > 0 ? 'text-indigo-600 font-bold' : ''">
                                        {{ formatSeconds(usageStats[voucher.username].total_time) }} 
                                    </span>
                                    <span class="text-gray-400 text-xs ml-1" v-if="voucher.profile?.duration">
                                        / {{ voucher.profile.duration }}
                                    </span>
                                </div>
                                <div v-else class="text-gray-400">-</div>
                            </td>
                        </tr>
                        <tr v-if="vouchers.data.length === 0">
                            <td colspan="10" class="px-6 py-12 text-center">
                                <p class="text-gray-500 text-base font-medium">Belum ada data voucher.</p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <div class="px-6 py-4 border-t border-gray-200 flex justify-center gap-2" v-if="vouchers.links && vouchers.links.length > 3">
                <template v-for="(link, idx) in vouchers.links" :key="idx">
                    <Link v-if="link.url" :href="link.url" v-html="link.label" class="px-3 py-1 border rounded text-sm" :class="link.active ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"></Link>
                    <span v-else v-html="link.label" class="px-3 py-1 border rounded bg-gray-100 text-gray-400 border-gray-300 cursor-not-allowed text-sm"></span>
                </template>
            </div>
        </div>

        <!-- DROPDOWN MENU AKSI VOUCHER (TELEPORT AGAR TIDAK TERPOTONG SCROLL TABEL) -->
        <Teleport to="body">
            <div
                v-if="activeDropdownVoucher"
                @click.stop
                :style="{ top: actionDropdownPos.top + 'px', left: actionDropdownPos.left + 'px' }"
                class="fixed z-50 w-56 bg-white dark:bg-slate-900 rounded-2xl shadow-xl border border-slate-200 dark:border-slate-700 py-1.5 text-xs overflow-hidden"
            >
                <div class="px-3 py-2 border-b border-slate-100 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-800/70">
                    <div class="font-mono font-extrabold text-slate-900 dark:text-white truncate">{{ activeDropdownVoucher.code }}</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate">{{ activeDropdownVoucher.profile?.name || 'Voucher Hotspot' }}</div>
                </div>

                <div class="py-1 space-y-0.5">
                    <!-- Lunasi Kasbon (Khusus Admin; Wajib Kasbon hanya keterangan non-klik karena wajib via Penagihan Kasbon & Validasi Finance) -->
                    <template v-if="!isReseller && activeDropdownVoucher.payment_method === 'kasbon' && !activeDropdownVoucher.kasbon_paid_at">
                        <div
                            v-if="activeDropdownVoucher.profile?.require_kasbon && hasPendingKasbonValidation(activeDropdownVoucher)"
                            class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 text-amber-800 dark:text-amber-200 bg-amber-50/90 dark:bg-amber-950/50 cursor-default select-none"
                        >
                            <div class="flex items-start gap-2 min-w-0">
                                <span class="leading-tight mt-0.5">⏳</span>
                                <div class="min-w-0">
                                    <div class="font-bold text-xs leading-snug">Menunggu Validasi Finance</div>
                                    <div class="text-[10px] font-medium text-amber-700/80 dark:text-amber-300/80 leading-tight">Pelunasan via Pelunasan Reseller</div>
                                </div>
                            </div>
                            <span class="text-[10px] font-extrabold tabular-nums shrink-0">Rp {{ Number(getVoucherKasbonNominal(activeDropdownVoucher)).toLocaleString('id-ID') }}</span>
                        </div>
                        <div
                            v-else-if="activeDropdownVoucher.profile?.require_kasbon"
                            class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 text-slate-700 dark:text-slate-200 bg-slate-50/90 dark:bg-slate-800/60 cursor-default select-none"
                        >
                            <div class="flex items-start gap-2 min-w-0">
                                <span class="leading-tight mt-0.5">🔒</span>
                                <div class="min-w-0">
                                    <div class="font-bold text-xs leading-snug">Via Penagihan Kasbon</div>
                                    <div class="text-[10px] font-medium text-slate-500 dark:text-slate-400 leading-tight">Tidak dilunasi via Data Voucher</div>
                                </div>
                            </div>
                            <span class="text-[10px] font-extrabold tabular-nums shrink-0">Rp {{ Number(getVoucherKasbonNominal(activeDropdownVoucher)).toLocaleString('id-ID') }}</span>
                        </div>
                        <button
                            v-else
                            type="button"
                            @click="runDropdownAction((v) => settleKasbon(v))"
                            class="w-full px-3 py-2 text-left flex items-center justify-between gap-2 text-rose-700 dark:text-rose-300 bg-rose-50/70 dark:bg-rose-950/40 hover:bg-emerald-50 hover:text-emerald-700 dark:hover:bg-emerald-950/40 font-bold transition-colors cursor-pointer"
                        >
                            <span class="flex items-center gap-2">
                                <span>✅</span>
                                <span>Lunasi Kasbon</span>
                            </span>
                            <span class="text-[10px] font-extrabold tabular-nums">Rp {{ Number(getVoucherKasbonNominal(activeDropdownVoucher)).toLocaleString('id-ID') }}</span>
                        </button>
                    </template>

                    <!-- Perpanjang Masa Aktif -->
                    <button
                        v-if="activeDropdownVoucher.status === 'expired' && !activeDropdownVoucher.is_renewal_archive"
                        type="button"
                        @click="runDropdownAction((v) => openRenewModal(v))"
                        class="w-full px-3 py-2 text-left flex items-center gap-2 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 font-semibold transition-colors cursor-pointer"
                    >
                        <span>🔄</span>
                        <span>Perpanjang Masa Aktif</span>
                    </button>

                    <!-- Kick Sesi Aktif -->
                    <button
                        v-if="activeDropdownVoucher.is_active && (onlineUsernames.includes(activeDropdownVoucher.username) || activeDropdownVoucher.status === 'used')"
                        type="button"
                        @click="runDropdownAction((v) => kickVoucher(v))"
                        :disabled="kickingId === activeDropdownVoucher.id"
                        class="w-full px-3 py-2 text-left flex items-center gap-2 text-amber-700 dark:text-amber-300 hover:bg-amber-50 dark:hover:bg-amber-950/40 font-semibold transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" :class="{'animate-spin': kickingId === activeDropdownVoucher.id}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                        </svg>
                        <span>{{ kickingId === activeDropdownVoucher.id ? 'Memutus Sesi...' : 'Kick Sesi Aktif' }}</span>
                    </button>

                    <!-- Kirim WA & Nama Pembeli -->
                    <button
                        type="button"
                        @click="runDropdownAction((v) => openBuyerModal(v))"
                        class="w-full px-3 py-2 text-left flex items-center gap-2 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 font-semibold transition-colors cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                        <span>{{ activeDropdownVoucher.buyer_name ? 'Kirim WA Pembeli' : 'Tambah Nama / Kirim WA' }}</span>
                    </button>

                    <!-- Enable / Disable -->
                    <button
                        v-if="isClientArea || can('voucher_monitoring_btn_toggle') || can('menu_vouchers')"
                        type="button"
                        @click="runDropdownAction((v) => toggleStatus(v))"
                        :disabled="toggling === activeDropdownVoucher.id"
                        :class="activeDropdownVoucher.is_active ? 'text-orange-600 dark:text-orange-400 hover:bg-orange-50 dark:hover:bg-orange-950/40' : 'text-emerald-600 dark:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40'"
                        class="w-full px-3 py-2 text-left flex items-center gap-2 font-semibold transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        <span>{{ activeDropdownVoucher.is_active ? '⏸️' : '▶️' }}</span>
                        <span>{{ activeDropdownVoucher.is_active ? 'Disable Voucher' : 'Enable Voucher' }}</span>
                    </button>

                    <!-- Hapus Voucher -->
                    <template v-if="can('vouchers_delete') && (!isResellerPortal || activeDropdownVoucher.status !== 'used')">
                        <div class="my-1 border-t border-slate-100 dark:border-slate-800"></div>
                        <button
                            type="button"
                            @click="runDropdownAction((v) => deleteVoucher(v.id))"
                            class="w-full px-3 py-2 text-left flex items-center gap-2 text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-950/40 font-semibold transition-colors cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            <span>Hapus Voucher</span>
                        </button>
                    </template>
                </div>
            </div>
        </Teleport>

        <!-- MODAL GENERATE VOUCHER (MODERN CLEAN LIGHT MODE & DARK COMPATIBLE) -->
        <Teleport to="body">
            <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-3 sm:p-4 overflow-y-auto">
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl w-full max-w-3xl max-h-[92vh] sm:max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up text-slate-800 dark:text-slate-100">
                    
                    <!-- MODAL HEADER -->
                    <div class="px-5 py-3.5 bg-slate-50/90 dark:bg-slate-800/80 border-b border-slate-200 dark:border-slate-700/80 flex justify-between items-center shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-950/60 flex items-center justify-center border border-indigo-200/80 dark:border-indigo-800 text-indigo-600 dark:text-indigo-400 shadow-xs shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h2 class="text-sm sm:text-base font-bold tracking-tight text-slate-900 dark:text-white">Generator Voucher Hotspot</h2>
                                    <span class="px-2 py-0.5 text-[10px] font-bold bg-indigo-100 dark:bg-indigo-900/60 text-indigo-700 dark:text-indigo-300 rounded-full border border-indigo-200 dark:border-indigo-800">Mikrotik / RADIUS</span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400">Buat voucher kustom satuan atau cetak voucher massal otomatis</p>
                            </div>
                        </div>
                        <button @click="closeModal" class="w-8 h-8 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- TAB SELECTOR -->
                    <div class="bg-slate-100/70 dark:bg-slate-800/60 border-b border-slate-200 dark:border-slate-700/80 px-5 pt-2 flex gap-2 shrink-0">
                        <button 
                            type="button" 
                            @click="switchTab('single')"
                            :class="activeTab === 'single' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 border-b-2 border-indigo-600 shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200 border-b-2 border-transparent font-medium'"
                            class="px-3.5 py-2 text-xs rounded-t-xl flex items-center gap-2 transition-all cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-indigo-500 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Single Voucher (Satuan)</span>
                            <span class="px-1.5 py-0.5 bg-indigo-50 dark:bg-indigo-950/80 text-indigo-600 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-[10px] rounded-full font-semibold">Kustom</span>
                        </button>
                        <button 
                            type="button" 
                            @click="switchTab('bulk')"
                            :class="activeTab === 'bulk' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 border-b-2 border-indigo-600 shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200 border-b-2 border-transparent font-medium'"
                            class="px-3.5 py-2 text-xs rounded-t-xl flex items-center gap-2 transition-all cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-indigo-500 dark:text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            <span>Generate Massal (Batch)</span>
                            <span class="px-1.5 py-0.5 bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-300 text-[10px] rounded-full font-semibold">Otomatis</span>
                        </button>
                    </div>

                    <!-- MODAL BODY -->
                    <div ref="modalBodyRef" class="p-4 sm:p-5 overflow-y-auto space-y-3.5 sm:space-y-4 bg-white dark:bg-slate-900 flex-1 custom-modal-scroll">
                        
                        <!-- ================= TAB 1: SINGLE VOUCHER ================= -->
                        <form v-if="activeTab === 'single'" @submit.prevent="submitSingleForm" class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start">
                            <!-- LEFT COLUMN: Paket & Kredensial Login -->
                            <div class="space-y-3.5">
                                <!-- 1. Profil Paket Hotspot -->
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                        Pilih Profil Paket Hotspot <span class="text-rose-500">*</span>
                                    </label>
                                    <select v-model="singleForm.voucher_profile_id" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-medium text-slate-900 dark:text-slate-100 p-2.5 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 shadow-xs" required>
                                        <option value="" disabled>-- Pilih Profil Paket --</option>
                                        <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                            {{ prof.name }}{{ !isReseller && prof.require_kasbon ? ' [⏳ Wajib Kasbon]' : '' }} • Durasi: {{ prof.duration || '-' }} • {{ isReseller ? 'Harga: Rp' + Number(getProfileResellerCost(prof)).toLocaleString('id-ID') : 'Tarif: Rp' + Number(prof.price).toLocaleString('id-ID') }}
                                        </option>
                                    </select>
                                    <div v-if="singleForm.errors.voucher_profile_id" class="text-rose-500 text-xs mt-1">{{ singleForm.errors.voucher_profile_id }}</div>
                                </div>

                                <!-- 2. Jenis Voucher (Berbayar vs Gratis - Khusus Admin/Kantor) -->
                                <div v-if="!isReseller">
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                        Jenis Tarif Voucher <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label 
                                            :class="singleForm.cost_type === 'paid' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-2 ring-indigo-500/20 text-indigo-700 dark:text-indigo-300' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/60 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300'"
                                            class="border rounded-xl p-2 cursor-pointer flex items-center gap-2 transition-all shadow-xs"
                                        >
                                            <input type="radio" value="paid" v-model="singleForm.cost_type" class="text-indigo-600 focus:ring-indigo-500">
                                            <div class="leading-tight">
                                                <span class="text-xs font-bold block">💰 Berbayar</span>
                                                <span class="text-[10px] text-slate-500 dark:text-slate-400">Sesuai tarif</span>
                                            </div>
                                        </label>

                                        <label 
                                            :class="singleForm.cost_type === 'free' ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 ring-2 ring-emerald-500/20 text-emerald-700 dark:text-emerald-300' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/60 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300'"
                                            class="border rounded-xl p-2 cursor-pointer flex items-center gap-2 transition-all shadow-xs"
                                        >
                                            <input type="radio" value="free" v-model="singleForm.cost_type" class="text-emerald-600 focus:ring-emerald-500">
                                            <div class="leading-tight">
                                                <span class="text-xs font-bold block">🎁 Gratis</span>
                                                <span class="text-[10px] text-slate-500 dark:text-slate-400">Rp 0 / Free</span>
                                            </div>
                                        </label>
                                    </div>
                                </div>

                                <!-- 3. Tipe Kredensial Login -->
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                        Format Kredensial Login <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button 
                                            type="button" 
                                            @click="singleForm.login_type = 'username_only'"
                                            :class="singleForm.login_type === 'username_only' ? 'bg-indigo-600 text-white font-bold shadow-sm ring-2 ring-indigo-500/30' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-700 font-medium border border-slate-200 dark:border-slate-700'"
                                            class="px-2.5 py-1.5 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            <span>User = Password</span>
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="singleForm.login_type = 'username_password'"
                                            :class="singleForm.login_type === 'username_password' ? 'bg-indigo-600 text-white font-bold shadow-sm ring-2 ring-indigo-500/30' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-slate-200/80 dark:hover:bg-slate-700 font-medium border border-slate-200 dark:border-slate-700'"
                                            class="px-2.5 py-1.5 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                            <span>User & Pass Beda</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- 4. Input Username & Password -->
                                <div class="bg-slate-50/80 dark:bg-slate-800/50 p-3 rounded-xl border border-slate-200 dark:border-slate-700 space-y-2.5">
                                    <div>
                                        <div class="flex justify-between items-center mb-1">
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">Username / Kode Login <span class="text-rose-500">*</span></label>
                                            <button 
                                                type="button" 
                                                @click="generateRandomUsername"
                                                class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                Acak
                                            </button>
                                        </div>
                                        <div class="relative">
                                            <input 
                                                v-model="singleForm.username" 
                                                @input="singleForm.username = singleForm.username.toUpperCase().replace(/\s+/g, '')"
                                                type="text" 
                                                placeholder="Contoh: VC8ZHP5" 
                                                class="w-full font-mono text-sm sm:text-base font-bold tracking-wider text-slate-900 dark:text-white bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-xl uppercase px-3 py-2 pr-10 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 shadow-xs" 
                                                required
                                            />
                                            <div class="absolute inset-y-0 right-0 pr-3 flex items-center pointer-events-none text-slate-400">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            </div>
                                        </div>
                                        <div v-if="singleForm.errors.username" class="text-rose-500 text-xs mt-1 font-semibold">{{ singleForm.errors.username }}</div>
                                    </div>

                                    <div v-if="singleForm.login_type === 'username_password'">
                                        <div class="flex justify-between items-center mb-1">
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">Password <span class="text-rose-500">*</span></label>
                                            <button 
                                                type="button" 
                                                @click="generateRandomPassword"
                                                class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                Acak
                                            </button>
                                        </div>
                                        <div class="relative">
                                            <input 
                                                v-model="singleForm.password" 
                                                :type="showSinglePassword ? 'text' : 'password'" 
                                                placeholder="Ketik password manual..." 
                                                class="w-full font-mono text-sm font-semibold text-slate-900 dark:text-white bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-xl px-3 py-2 pr-10 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 shadow-xs" 
                                                required
                                            />
                                            <button 
                                                type="button" 
                                                @click="showSinglePassword = !showSinglePassword"
                                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 cursor-pointer"
                                            >
                                                <svg v-if="!showSinglePassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>
                                            </button>
                                        </div>
                                        <div v-if="singleForm.errors.password" class="text-rose-500 text-xs mt-1 font-semibold">{{ singleForm.errors.password }}</div>
                                    </div>
                                </div>
                            </div>

                            <!-- RIGHT COLUMN: Data Pembeli, Reseller, & Live Preview -->
                            <div class="space-y-3.5">
                                <!-- 5. Data Pembeli (Opsional) -->
                                <div class="bg-emerald-50/70 dark:bg-emerald-950/30 p-3 rounded-xl border border-emerald-200 dark:border-emerald-800/60 space-y-2">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-900 dark:text-emerald-300">
                                        <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                        <span>Data Pembeli (Opsional — untuk kirim WA)</span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[11px] font-bold text-emerald-900 dark:text-emerald-200 mb-1">Nama Pembeli</label>
                                            <input 
                                                v-model="singleForm.buyer_name" 
                                                type="text" 
                                                placeholder="Contoh: Budi" 
                                                class="w-full bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700/80 rounded-xl text-xs font-medium text-slate-900 dark:text-slate-100 p-2 focus:ring-2 focus:ring-emerald-500 shadow-xs placeholder:text-slate-400" 
                                            />
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-bold text-emerald-900 dark:text-emerald-200 mb-1">No. WhatsApp</label>
                                            <input 
                                                v-model="singleForm.buyer_phone" 
                                                type="text" 
                                                placeholder="Contoh: 08123456789" 
                                                class="w-full bg-white dark:bg-slate-900 border border-emerald-300 dark:border-emerald-700/80 rounded-xl text-xs font-medium text-slate-900 dark:text-slate-100 p-2 focus:ring-2 focus:ring-emerald-500 shadow-xs placeholder:text-slate-400" 
                                            />
                                        </div>
                                    </div>
                                </div>

                                <!-- 6. Peruntukan Reseller -->
                                <div v-if="!isReseller" class="bg-slate-50/80 dark:bg-slate-800/50 p-3 rounded-xl border border-slate-200 dark:border-slate-700 space-y-2">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            Peruntukan Reseller (Opsional)
                                        </label>
                                        <select v-model="singleForm.reseller_id" class="w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-xl text-xs text-slate-900 dark:text-slate-100 p-2 focus:ring-2 focus:ring-indigo-500">
                                            <option value="">-- System / Kantor (Bukan Reseller) --</option>
                                            <option v-for="reseller in resellers" :key="reseller.id" :value="reseller.id">
                                                {{ reseller.customer?.name || reseller.outlet_name || reseller.user?.name || ('Reseller #' + reseller.id) }}{{ reseller.voucher_payment_scheme === 'consignment' ? ' (🤝 Wajib Konsinyasi)' : '' }} (Saldo: Rp{{ Number(reseller.balance).toLocaleString('id-ID') }})
                                            </option>
                                        </select>
                                        <div v-if="singleForm.errors.reseller_id" class="text-rose-500 text-xs mt-1 font-semibold">{{ singleForm.errors.reseller_id }}</div>
                                    </div>

                                    <!-- Opsi Pembayaran Reseller jika Berbayar -->
                                    <div v-if="singleForm.reseller_id && singleForm.cost_type === 'paid'" class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-2">
                                        <div class="flex items-center justify-between gap-2 flex-wrap">
                                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300">
                                                Metode Pembayaran Reseller:
                                            </label>
                                            <span v-if="isSingleConsignmentOnly" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-100 text-sky-800 border border-sky-300">
                                                🔒 Wajib Konsinyasi (Anti Kasbon)
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1.5">
                                            <label
                                                :class="[
                                                    isSingleConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                    !isSingleConsignmentOnly && singleForm.reseller_payment === 'balance' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                                ]"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="balance" v-model="singleForm.reseller_payment" :disabled="isSingleConsignmentOnly" class="text-indigo-600 focus:ring-indigo-500">
                                                <span class="font-bold text-slate-900 dark:text-slate-100 text-[11px]">💳 Saldo</span>
                                            </label>
                                            <label
                                                :class="[
                                                    isSingleConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                    !isSingleConsignmentOnly && singleForm.reseller_payment === 'cash' ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 ring-1 ring-emerald-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                                ]"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="cash" v-model="singleForm.reseller_payment" :disabled="isSingleConsignmentOnly" class="text-emerald-600 focus:ring-emerald-500">
                                                <span class="font-bold text-emerald-700 dark:text-emerald-400 text-[11px]">💵 Tunai</span>
                                            </label>
                                            <label
                                                :class="[
                                                    isSingleConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                    !isSingleConsignmentOnly && singleForm.reseller_payment === 'kasbon' ? 'border-rose-500 bg-rose-50/80 dark:bg-rose-950/40 ring-1 ring-rose-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                                ]"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="kasbon" v-model="singleForm.reseller_payment" :disabled="isSingleConsignmentOnly" class="text-rose-600 focus:ring-rose-500">
                                                <span class="font-bold text-rose-700 dark:text-rose-400 text-[11px]">⏳ Kasbon</span>
                                            </label>
                                            <label
                                                :class="singleForm.reseller_payment === 'consignment' ? 'border-sky-500 bg-sky-50/80 dark:bg-sky-950/40 ring-1 ring-sky-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border cursor-pointer text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="consignment" v-model="singleForm.reseller_payment" class="text-sky-600 focus:ring-sky-500">
                                                <span class="font-bold text-sky-700 dark:text-sky-400 text-[11px]">🤝 Konsinyasi</span>
                                            </label>
                                        </div>
                                        <div v-if="singleForm.errors.reseller_payment" class="text-rose-500 text-xs font-semibold">{{ singleForm.errors.reseller_payment }}</div>
                                        <p v-if="singleForm.reseller_payment === 'consignment'" class="text-[10px] text-sky-700 dark:text-sky-300 leading-snug bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800 rounded-lg p-2">
                                            ✓ <b>Titip Jual (Konsinyasi):</b> Saldo tidak dipotong &amp; kas Rp 0 saat cetak. Setor ke ISP dicatat lewat tombol <b>Terima Setoran</b> di menu <i>Monitoring Voucher Reseller</i> setelah voucher laku terjual.
                                        </p>
                                    </div>

                                    <!-- Opsi Pembayaran Kantor / System jika tanpa Reseller & Berbayar -->
                                    <div v-else-if="!singleForm.reseller_id && singleForm.cost_type === 'paid'" class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-2">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="block text-[11px] font-bold text-slate-700 dark:text-slate-300">
                                                Status Pembayaran Kantor:
                                            </label>
                                            <span v-if="isSingleForceKasbon" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300">
                                                🔒 Wajib Penagihan Kasbon
                                            </span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1.5">
                                            <label
                                                :class="[
                                                    isSingleForceKasbon ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                    !isSingleForceKasbon && singleForm.office_payment === 'system' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                                ]"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="system" v-model="singleForm.office_payment" :disabled="isSingleForceKasbon" class="text-indigo-600 focus:ring-indigo-500">
                                                <span class="font-bold text-slate-900 dark:text-slate-100 text-[11px]">⚡ Lunas / System</span>
                                            </label>
                                            <label
                                                :class="singleForm.office_payment === 'kasbon' ? 'border-rose-500 bg-rose-50/80 dark:bg-rose-950/40 ring-1 ring-rose-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'"
                                                class="flex items-center gap-1.5 p-1.5 rounded-xl border cursor-pointer text-xs shadow-xs transition-all"
                                            >
                                                <input type="radio" value="kasbon" v-model="singleForm.office_payment" class="text-rose-600 focus:ring-rose-500">
                                                <span class="font-bold text-rose-700 dark:text-rose-400 text-[11px]">⏳ Kasbon / Belum Bayar</span>
                                            </label>
                                        </div>
                                    </div>

                                    <!-- Detail Kasbon (Single) -->
                                    <div v-if="isSingleKasbon" class="p-2.5 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/70 space-y-2">
                                        <div class="flex items-center justify-between text-[11px]">
                                            <span class="font-bold text-rose-800 dark:text-rose-300">⏳ Tagihan Kasbon:</span>
                                            <span class="font-extrabold text-rose-700 dark:text-rose-300 tabular-nums">Rp {{ Number(singleKasbonNominal).toLocaleString('id-ID') }}</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <div>
                                                <label class="block text-[10px] font-bold text-rose-900 dark:text-rose-200 mb-0.5">Jatuh Tempo</label>
                                                <input v-model="singleForm.kasbon_due_date" type="date" class="w-full bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-lg text-xs p-1.5 text-slate-900 dark:text-slate-100" />
                                            </div>
                                            <div>
                                                <label class="block text-[10px] font-bold text-rose-900 dark:text-rose-200 mb-0.5">Catatan (Opsional)</label>
                                                <input v-model="singleForm.kasbon_notes" type="text" placeholder="Contoh: Bayar akhir pekan" class="w-full bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-lg text-xs p-1.5 text-slate-900 dark:text-slate-100" />
                                            </div>
                                        </div>
                                        <p class="text-[10px] text-rose-700 dark:text-rose-300 leading-snug">
                                            {{ singleForm.reseller_id
                                                ? '✓ Saldo reseller tidak dipotong. Invoice Kasbon resmi otomatis diterbitkan & sinkron dengan Penagihan Kasbon.'
                                                : (isSingleForceKasbon
                                                    ? '🔒 Paket bertanda Wajib Kasbon: Tagihan masuk menu Penagihan Kasbon dan pelunasan wajib melalui Penagihan Kasbon + Validasi (bukan langsung lewat Data Voucher).'
                                                    : '✓ Voucher tetap aktif, tercatat Belum Bayar hingga dilunasi lewat tombol Lunasi di Data Voucher.') }}
                                        </p>
                                    </div>
                                </div>

                                <!-- Info Reseller jika login sebagai Reseller -->
                                <div v-else class="bg-indigo-50/80 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/80 rounded-xl p-2.5 flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <div class="w-7 h-7 rounded-lg bg-indigo-600 text-white flex items-center justify-center font-bold text-xs shadow-sm">
                                            💳
                                        </div>
                                        <div>
                                            <p class="text-xs font-bold text-slate-900 dark:text-slate-100">{{ currentReseller?.outlet_name || currentReseller?.customer?.name || $page.props.auth.user.name }}</p>
                                            <p class="text-[10px] text-indigo-700 dark:text-indigo-300">Biaya otomatis memotong Saldo Reseller</p>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="text-[9px] uppercase font-bold text-slate-500 dark:text-slate-400">Saldo</span>
                                        <p class="text-xs font-extrabold text-indigo-700 dark:text-indigo-400">Rp{{ Number(currentReseller?.balance || 0).toLocaleString('id-ID') }}</p>
                                    </div>
                                </div>

                                <!-- 7. LIVE PREVIEW VOUCHER CARD -->
                                <div v-if="singleForm.username" class="p-3 bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 rounded-xl text-white shadow-md border border-indigo-800/50">
                                    <div class="flex justify-between items-start mb-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                            <span class="text-[10px] uppercase font-bold tracking-wider text-indigo-300">Live Preview</span>
                                        </div>
                                        <span v-if="singleForm.cost_type === 'free'" class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-emerald-500 text-white shadow-sm">
                                            GRATIS (Rp 0)
                                        </span>
                                        <span v-else-if="isSingleKasbon" class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-rose-500 text-white shadow-sm">
                                            ⏳ KASBON • Rp {{ Number(singleKasbonNominal).toLocaleString('id-ID') }}
                                        </span>
                                        <span v-else class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-indigo-500 text-white shadow-sm">
                                            Rp {{ getSelectedProfilePrice(singleForm.voucher_profile_id) }}
                                        </span>
                                    </div>
                                    <div class="bg-white/10 backdrop-blur-sm p-2.5 rounded-xl border border-white/10 flex justify-between items-center">
                                        <div>
                                            <p class="text-xs text-indigo-200">Username: <span class="font-mono font-bold text-white text-sm tracking-wider">{{ singleForm.username }}</span></p>
                                            <p v-if="singleForm.login_type === 'username_password'" class="text-xs text-indigo-200 mt-0.5">
                                                Password: <span class="font-mono font-bold text-amber-300 text-xs">{{ singleForm.password || '-' }}</span>
                                            </p>
                                            <p v-else class="text-[10px] text-indigo-300/80 italic mt-0.5">User = Password</p>
                                        </div>
                                        <div class="text-right">
                                            <p class="text-xs font-bold text-white">{{ getSelectedProfileName(singleForm.voucher_profile_id) }}</p>
                                            <p class="text-[10px] text-indigo-300">{{ getSelectedProfileDuration(singleForm.voucher_profile_id) }}</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </form>

                        <!-- ================= TAB 2: BULK / MASSAL ================= -->
                        <form v-else @submit.prevent="submitBulkForm" class="space-y-3.5 sm:space-y-4">
                            <!-- 1 & 2: Pilih Profil & Jenis Biaya (Side by side) -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 sm:gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Pilih Profil <span class="text-rose-500">*</span></label>
                                    <select v-model="bulkForm.voucher_profile_id" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-medium text-slate-900 dark:text-slate-100 p-2.5 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 shadow-xs" required>
                                        <option value="" disabled>-- Pilih Profil --</option>
                                        <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                            {{ prof.name }}{{ !isReseller && prof.require_kasbon ? ' [⏳ Wajib Kasbon]' : '' }} ({{ isReseller ? 'Harga: Rp' + Number(getProfileResellerCost(prof)).toLocaleString('id-ID') : 'Rp' + Number(prof.price).toLocaleString('id-ID') }})
                                        </option>
                                    </select>
                                    <div v-if="bulkForm.errors.voucher_profile_id" class="text-rose-500 text-xs mt-1 font-semibold">{{ bulkForm.errors.voucher_profile_id }}</div>
                                </div>
                                
                                <!-- 2. Jenis Biaya Bulk (Khusus Admin/Kantor) -->
                                <div v-if="!isReseller">
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Jenis Tarif <span class="text-rose-500">*</span></label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label 
                                            :class="bulkForm.cost_type === 'paid' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-2 ring-indigo-500/20 text-indigo-700 dark:text-indigo-300' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/60 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300'"
                                            class="border rounded-xl p-2 sm:p-2.5 cursor-pointer flex items-center gap-2 transition-all text-xs shadow-xs"
                                        >
                                            <input type="radio" value="paid" v-model="bulkForm.cost_type" class="text-indigo-600 focus:ring-indigo-500">
                                            <span class="font-bold">💰 Berbayar</span>
                                        </label>
                                        <label 
                                            :class="bulkForm.cost_type === 'free' ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 ring-2 ring-emerald-500/20 text-emerald-700 dark:text-emerald-300' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800/60 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300'"
                                            class="border rounded-xl p-2 sm:p-2.5 cursor-pointer flex items-center gap-2 transition-all text-xs shadow-xs"
                                        >
                                            <input type="radio" value="free" v-model="bulkForm.cost_type" class="text-emerald-600 focus:ring-emerald-500">
                                            <span class="font-bold">🎁 Gratis</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- 3. Jumlah Generate & Quick Pick -->
                            <div>
                                <div class="flex justify-between items-center mb-1">
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">Jumlah Generate <span class="text-rose-500">*</span></label>
                                    <div class="flex gap-1.5">
                                        <button type="button" @click="bulkForm.amount = 10" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-400 border border-slate-200 dark:border-slate-700 transition-colors">10</button>
                                        <button type="button" @click="bulkForm.amount = 25" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-400 border border-slate-200 dark:border-slate-700 transition-colors">25</button>
                                        <button type="button" @click="bulkForm.amount = 50" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-400 border border-slate-200 dark:border-slate-700 transition-colors">50</button>
                                        <button type="button" @click="bulkForm.amount = 100" class="px-2.5 py-1 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:bg-indigo-50 hover:text-indigo-600 dark:hover:bg-indigo-950/60 dark:hover:text-indigo-400 border border-slate-200 dark:border-slate-700 transition-colors">100</button>
                                    </div>
                                </div>
                                <input v-model.number="bulkForm.amount" type="number" min="1" max="500" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-sm font-bold text-slate-900 dark:text-white p-2 sm:p-2.5 focus:ring-2 focus:ring-indigo-500 shadow-xs" required>
                            </div>

                            <!-- 4. Panjang Karakter & Prefix -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Panjang Karakter <span class="text-rose-500">*</span></label>
                                    <input v-model.number="bulkForm.length" type="number" min="4" max="12" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-semibold text-slate-900 dark:text-white p-2 sm:p-2.5 shadow-xs" required>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Prefix (Opsional)</label>
                                    <input v-model="bulkForm.prefix" type="text" maxlength="4" placeholder="Contoh: VC" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm uppercase font-mono font-semibold text-slate-900 dark:text-white p-2 sm:p-2.5 shadow-xs placeholder:text-slate-400">
                                </div>
                            </div>

                            <!-- 5. Kombinasi Username & Tipe Login -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Kombinasi <span class="text-rose-500">*</span></label>
                                    <select v-model="bulkForm.combination" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-medium text-slate-900 dark:text-slate-100 p-2 sm:p-2.5 shadow-xs" required>
                                        <optgroup label="── Populer & Standar ──">
                                            <option value="alphanumeric">Huruf Besar & Angka (A1B2C)</option>
                                            <option value="alphanumeric_lower">Huruf Kecil & Angka (a1b2c)</option>
                                            <option value="alphanumeric_mixed">Campur Huruf Besar, Kecil & Angka (aB1c2)</option>
                                            <option value="numeric">Hanya Angka (12345)</option>
                                        </optgroup>
                                        <optgroup label="── Anti Salah Ketik (Rekomendasi) ──">
                                            <option value="clean_readable">Mudah Dibaca Kapital (Tanpa 0, O, 1, I, L)</option>
                                            <option value="clean_readable_lower">Mudah Dibaca Kecil (Tanpa 0, o, 1, i, l)</option>
                                        </optgroup>
                                        <optgroup label="── Pola Unik ──">
                                            <option value="consonant_vowel">Mudah Dieja: Konsonan-Vokal (BADE84)</option>
                                            <option value="words_numeric">Kata Indonesia + Angka (KOPI25, CERIA78)</option>
                                        </optgroup>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-1">Tipe Login <span class="text-rose-500">*</span></label>
                                    <select v-model="bulkForm.type" class="w-full bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs sm:text-sm font-medium text-slate-900 dark:text-slate-100 p-2 sm:p-2.5 shadow-xs" required>
                                        <option value="vc">Satu Kode (User = Password)</option>
                                        <option value="up">Username & Password Berbeda</option>
                                    </select>
                                </div>
                            </div>
                            
                            <!-- 6. Reseller Assignment -->
                            <div v-if="!isReseller" class="bg-slate-50/80 dark:bg-slate-800/50 p-3 sm:p-3.5 rounded-xl border border-slate-200 dark:border-slate-700 space-y-2.5">
                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Generate Untuk Reseller (Opsional)</label>
                                    <select v-model="bulkForm.reseller_id" class="w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-600 rounded-xl text-xs sm:text-sm text-slate-900 dark:text-slate-100 p-2 sm:p-2.5">
                                        <option value="">-- System (Tanpa Reseller) --</option>
                                        <option v-for="reseller in resellers" :key="reseller.id" :value="reseller.id">
                                            {{ reseller.customer?.name || reseller.outlet_name || reseller.user?.name || ('Reseller #' + reseller.id) }}{{ reseller.voucher_payment_scheme === 'consignment' ? ' (🤝 Wajib Konsinyasi)' : '' }} (Saldo: Rp{{ Number(reseller.balance).toLocaleString('id-ID') }})
                                        </option>
                                    </select>
                                    <div v-if="bulkForm.errors.reseller_id" class="text-rose-500 text-xs mt-1 font-semibold">{{ bulkForm.errors.reseller_id }}</div>
                                </div>

                                <div v-if="bulkForm.reseller_id && bulkForm.cost_type === 'paid'" class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-2">
                                    <div class="flex items-center justify-between gap-2 flex-wrap">
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">Metode Pembayaran Reseller:</label>
                                        <span v-if="isBulkConsignmentOnly" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-sky-100 text-sky-800 border border-sky-300">
                                            🔒 Wajib Konsinyasi (Anti Kasbon)
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <label
                                            :class="[
                                                isBulkConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                !isBulkConsignmentOnly && bulkForm.reseller_payment === 'balance' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                            ]"
                                            class="flex items-center gap-2 p-2 rounded-xl border text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="balance" v-model="bulkForm.reseller_payment" :disabled="isBulkConsignmentOnly" class="text-indigo-600 focus:ring-indigo-500">
                                            <div>
                                                <span class="font-bold text-slate-900 dark:text-slate-100">💳 Potong Saldo</span>
                                            </div>
                                        </label>
                                        <label
                                            :class="[
                                                isBulkConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                !isBulkConsignmentOnly && bulkForm.reseller_payment === 'cash' ? 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-950/40 ring-1 ring-emerald-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                            ]"
                                            class="flex items-center gap-2 p-2 rounded-xl border text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="cash" v-model="bulkForm.reseller_payment" :disabled="isBulkConsignmentOnly" class="text-emerald-600 focus:ring-emerald-500">
                                            <div>
                                                <span class="font-bold text-emerald-700 dark:text-emerald-400">💵 Bayar Tunai (Beli Putus)</span>
                                            </div>
                                        </label>
                                        <label
                                            :class="[
                                                isBulkConsignmentOnly ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                !isBulkConsignmentOnly && bulkForm.reseller_payment === 'kasbon' ? 'border-rose-500 bg-rose-50/80 dark:bg-rose-950/40 ring-1 ring-rose-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                            ]"
                                            class="flex items-center gap-2 p-2 rounded-xl border text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="kasbon" v-model="bulkForm.reseller_payment" :disabled="isBulkConsignmentOnly" class="text-rose-600 focus:ring-rose-500">
                                            <div>
                                                <span class="font-bold text-rose-700 dark:text-rose-400">⏳ Kasbon / Tempo</span>
                                            </div>
                                        </label>
                                        <label
                                            :class="bulkForm.reseller_payment === 'consignment' ? 'border-sky-500 bg-sky-50/80 dark:bg-sky-950/40 ring-1 ring-sky-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'"
                                            class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="consignment" v-model="bulkForm.reseller_payment" class="text-sky-600 focus:ring-sky-500">
                                            <div>
                                                <span class="font-bold text-sky-700 dark:text-sky-400">🤝 Konsinyasi (Titip Jual)</span>
                                            </div>
                                        </label>
                                    </div>
                                    <div v-if="bulkForm.errors.reseller_payment" class="text-rose-500 text-xs font-semibold">{{ bulkForm.errors.reseller_payment }}</div>
                                    <p v-if="bulkForm.reseller_payment === 'cash'" class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium">
                                        ✓ Saldo reseller tidak dipotong &amp; langsung tercatat Tunai di Laporan Keuangan.
                                    </p>
                                    <p v-else-if="bulkForm.reseller_payment === 'consignment'" class="text-[11px] text-sky-700 dark:text-sky-300 font-medium bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800 rounded-lg p-2">
                                        ✓ <b>Titip Jual (Konsinyasi):</b> Saldo reseller tidak dipotong &amp; kas ISP tetap Rp 0 saat cetak. Setor ke ISP hanya dari voucher yang laku terjual lewat tombol <b>Terima Setoran</b> di menu <i>Monitoring Voucher Reseller</i>.
                                    </p>
                                </div>

                                <div v-else-if="!bulkForm.reseller_id && bulkForm.cost_type === 'paid'" class="pt-2 border-t border-slate-200 dark:border-slate-700 space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300">Status Pembayaran Kantor:</label>
                                        <span v-if="isBulkForceKasbon" class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 text-rose-800 border border-rose-300">
                                            🔒 Wajib Penagihan Kasbon
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label
                                            :class="[
                                                isBulkForceKasbon ? 'opacity-45 cursor-not-allowed bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700' : 'cursor-pointer',
                                                !isBulkForceKasbon && bulkForm.office_payment === 'system' ? 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'
                                            ]"
                                            class="flex items-center gap-2 p-2 rounded-xl border text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="system" v-model="bulkForm.office_payment" :disabled="isBulkForceKasbon" class="text-indigo-600 focus:ring-indigo-500">
                                            <span class="font-bold text-slate-900 dark:text-slate-100">⚡ Otomatis / System</span>
                                        </label>
                                        <label
                                            :class="bulkForm.office_payment === 'kasbon' ? 'border-rose-500 bg-rose-50/80 dark:bg-rose-950/40 ring-1 ring-rose-500/30' : 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900'"
                                            class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs shadow-xs transition-all"
                                        >
                                            <input type="radio" value="kasbon" v-model="bulkForm.office_payment" class="text-rose-600 focus:ring-rose-500">
                                            <span class="font-bold text-rose-700 dark:text-rose-400">⏳ Kasbon / Belum Bayar</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Detail Kasbon (Bulk) -->
                                <div v-if="isBulkKasbon" class="p-3 rounded-xl bg-rose-50/80 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/70 space-y-2">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-bold text-rose-800 dark:text-rose-300">⏳ Total Tagihan Kasbon ({{ bulkForm.amount || 0 }} voucher):</span>
                                        <span class="font-extrabold text-rose-700 dark:text-rose-300 tabular-nums">Rp {{ Number(bulkKasbonNominal).toLocaleString('id-ID') }}</span>
                                    </div>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                        <div>
                                            <label class="block text-[11px] font-bold text-rose-900 dark:text-rose-200 mb-0.5">Jatuh Tempo</label>
                                            <input v-model="bulkForm.kasbon_due_date" type="date" class="w-full bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-lg text-xs p-2 text-slate-900 dark:text-slate-100" />
                                        </div>
                                        <div>
                                            <label class="block text-[11px] font-bold text-rose-900 dark:text-rose-200 mb-0.5">Catatan Kasbon (Opsional)</label>
                                            <input v-model="bulkForm.kasbon_notes" type="text" placeholder="Contoh: Titip jual warung / counter" class="w-full bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-lg text-xs p-2 text-slate-900 dark:text-slate-100" />
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-rose-700 dark:text-rose-300 leading-snug">
                                        {{ bulkForm.reseller_id
                                            ? '✓ Saldo reseller tidak dipotong. 1 Invoice Kasbon resmi untuk batch ini otomatis dibuat & sinkron 2 arah dengan Penagihan Kasbon.'
                                            : (isBulkForceKasbon
                                                ? '🔒 Paket bertanda Wajib Kasbon: 1 Invoice tagihan batch masuk menu Penagihan Kasbon & pelunasan wajib melalui Penagihan Kasbon + Validasi (bukan lewat Data Voucher).'
                                                : '✓ Semua voucher tetap aktif & bertanda Kasbon. Anda bisa melunasinya satuan atau massal lewat tombol Lunasi Kasbon.') }}
                                    </p>
                                </div>
                            </div>
                            <!-- Info Akun Reseller jika Reseller -->
                            <div v-else class="bg-indigo-50/80 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/80 rounded-xl p-3 flex items-center justify-between">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-lg bg-indigo-600 text-white flex items-center justify-center font-bold text-xs shadow-sm">
                                        💳
                                    </div>
                                    <div>
                                        <p class="text-xs font-bold text-slate-900 dark:text-slate-100">Akun: {{ currentReseller?.outlet_name || currentReseller?.customer?.name || $page.props.auth.user.name }}</p>
                                        <p class="text-[11px] text-indigo-700 dark:text-indigo-300 font-medium">Pembayaran batch otomatis memotong Saldo Reseller Anda</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="text-[10px] uppercase font-bold text-slate-500 dark:text-slate-400">Saldo Anda</span>
                                    <p class="text-sm font-extrabold text-indigo-700 dark:text-indigo-400">Rp{{ Number(currentReseller?.balance || 0).toLocaleString('id-ID') }}</p>
                                </div>
                            </div>
                        </form>

                    </div>

                    <!-- MODAL FOOTER -->
                    <div class="px-5 py-3.5 border-t border-slate-200 dark:border-slate-700/80 bg-slate-50/95 dark:bg-slate-800/95 flex justify-between items-center shrink-0">
                        <button type="button" @click="closeModal" class="px-4 py-2 sm:px-5 sm:py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-xs font-bold text-slate-700 dark:text-slate-300 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer shadow-xs">
                            Batal
                        </button>
                        <div class="flex items-center gap-2">
                            <button 
                                v-if="activeTab === 'single'" 
                                type="button" 
                                @click="submitSingleForm" 
                                :disabled="singleForm.processing || !singleForm.username || !singleForm.voucher_profile_id" 
                                class="px-5 py-2 sm:px-6 sm:py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 active:from-indigo-700 text-white rounded-xl text-xs font-bold shadow-md shadow-indigo-500/20 hover:shadow-lg transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <svg v-if="singleForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ singleForm.processing ? 'Menyimpan...' : 'Buat 1 Voucher' }}</span>
                            </button>

                            <button 
                                v-else 
                                type="button" 
                                @click="submitBulkForm" 
                                :disabled="bulkForm.processing || !bulkForm.voucher_profile_id" 
                                class="px-5 py-2 sm:px-6 sm:py-2.5 bg-gradient-to-r from-indigo-600 to-indigo-700 hover:from-indigo-500 hover:to-indigo-600 active:from-indigo-700 text-white rounded-xl text-xs font-bold shadow-md shadow-indigo-500/20 hover:shadow-lg transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <svg v-if="bulkForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ bulkForm.processing ? 'Generating...' : `Generate ${bulkForm.amount} Voucher` }}</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- MODAL BERI NAMA & KIRIM WHATSAPP -->
        <Teleport to="body">
            <div v-if="showBuyerModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 overflow-y-auto">
                <div class="relative bg-white border border-gray-200 rounded-2xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- HEADER -->
                    <div class="px-6 py-4 bg-gradient-to-r from-emerald-800 to-teal-900 text-white flex justify-between items-center shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md flex items-center justify-center border border-white/20 text-emerald-300">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-white flex items-center gap-2">
                                    Kirim Voucher via WhatsApp
                                </h2>
                                <p class="text-xs text-emerald-100">Beri nama pembeli & kirim rincian login ke WhatsApp</p>
                            </div>
                        </div>
                        <button @click="closeBuyerModal" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- BODY -->
                    <div class="p-6 overflow-y-auto space-y-4">
                        <!-- Info Voucher Card -->
                        <div class="bg-gray-50 rounded-xl p-3.5 border border-gray-200">
                            <div class="flex justify-between items-start">
                                <div>
                                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wider">Voucher Dipilih</span>
                                    <div class="text-lg font-mono font-extrabold text-gray-900 mt-0.5">{{ selectedVoucherForBuyer?.code }}</div>
                                    <div v-if="selectedVoucherForBuyer?.password && selectedVoucherForBuyer?.password !== selectedVoucherForBuyer?.code" class="text-xs text-gray-600 font-mono">
                                        Password: <strong class="text-indigo-600">{{ selectedVoucherForBuyer?.password }}</strong>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-100 text-indigo-700">
                                        {{ selectedVoucherForBuyer?.profile?.name || '-' }}
                                    </span>
                                    <div class="text-xs font-semibold text-gray-600 mt-1">
                                        {{ selectedVoucherForBuyer?.profile?.duration || '-' }}
                                    </div>
                                    <div class="text-xs font-bold text-emerald-600 mt-0.5">
                                        Rp {{ Number(selectedVoucherForBuyer?.profile?.price || 0).toLocaleString('id-ID') }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Input Nama & WhatsApp -->
                        <div class="space-y-3">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                                    Nama Pembeli <span class="text-red-500">*</span>
                                </label>
                                <input 
                                    v-model="buyerForm.buyer_name" 
                                    type="text" 
                                    placeholder="Contoh: Budi Santoso" 
                                    class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" 
                                    required
                                />
                                <p class="text-[11px] text-gray-400 mt-1">Jika pembeli lupa kodenya, Anda bisa mencari langsung dengan nama ini di kolom pencarian.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 uppercase tracking-wider mb-1">
                                    No. WhatsApp Pembeli
                                </label>
                                <div class="relative">
                                    <input 
                                        v-model="buyerForm.buyer_phone" 
                                        type="text" 
                                        placeholder="Contoh: 081234567890 atau 6281234567890" 
                                        class="w-full border-gray-300 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" 
                                    />
                                </div>
                                <p class="text-[11px] text-gray-400 mt-1">Jika diisi, WhatsApp akan otomatis terbuka langsung ke nomor pembeli tersebut.</p>
                            </div>
                        </div>

                        <!-- Preview Pesan WhatsApp -->
                        <div class="bg-emerald-50/60 rounded-xl p-3.5 border border-emerald-200">
                            <div class="flex justify-between items-center mb-1.5">
                                <span class="text-xs font-bold text-emerald-900 flex items-center gap-1.5">
                                    <span>💬 Preview Pesan WhatsApp</span>
                                </span>
                                <button 
                                    type="button" 
                                    @click="copyWaMessage" 
                                    class="text-[11px] font-bold text-emerald-700 hover:text-emerald-900 flex items-center gap-1 bg-white px-2 py-0.5 rounded border border-emerald-300 transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                                    <span>Salin Teks</span>
                                </button>
                            </div>
                            <pre class="text-[11px] text-gray-700 font-sans whitespace-pre-wrap bg-white/80 p-2.5 rounded-lg border border-emerald-100 max-h-40 overflow-y-auto leading-relaxed">{{ previewWaMessage }}</pre>
                        </div>
                    </div>

                    <!-- FOOTER -->
                    <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex flex-col sm:flex-row justify-between items-center gap-2 shrink-0">
                        <button type="button" @click="closeBuyerModal" class="w-full sm:w-auto px-4 py-2 border border-gray-300 rounded-xl text-xs font-bold text-gray-700 hover:bg-gray-100 transition-colors">
                            Tutup
                        </button>
                        <div class="flex items-center gap-2 w-full sm:w-auto">
                            <button 
                                type="button" 
                                @click="saveBuyerOnly" 
                                :disabled="buyerForm.processing"
                                class="flex-1 sm:flex-initial px-4 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-xl text-xs font-bold transition-all disabled:opacity-50 cursor-pointer"
                            >
                                {{ buyerForm.processing ? 'Menyimpan...' : 'Hanya Simpan Nama' }}
                            </button>
                            <button 
                                type="button" 
                                @click="sendViaWhatsApp" 
                                :disabled="buyerForm.processing"
                                class="flex-1 sm:flex-initial px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-700 hover:from-emerald-700 hover:to-teal-800 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-200 hover:shadow-lg transition-all flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
                            >
                                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                <span>Kirim ke WhatsApp</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Modal Perpanjang Voucher -->
        <VoucherRenewModal
            :show="showRenewModal"
            :voucher="selectedRenewVoucher"
            :profiles="profiles"
            :resellers="resellers"
            :is-reseller-portal="isReseller"
            :current-reseller="currentReseller"
            @close="closeRenewModal"
        />

    </component>
</template>

<script setup>
import { ref, computed, nextTick, onMounted, onUnmounted, watch } from 'vue';
import { useForm, router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClientAreaLayout from '@/Layouts/ClientAreaLayout.vue';
import VoucherRenewModal from '@/Components/VoucherRenewModal.vue';
import VoucherChannelTabs from '@/Components/VoucherChannelTabs.vue';
import Swal from 'sweetalert2';
import { usePermission } from '@/Composables/usePermission';
import { filteredVoucherPrintParams } from '@/Utils/voucher-print.mjs';

const page = usePage();
const { can, hasRole } = usePermission();

const props = defineProps({
    vouchers: Object,
    profiles: Array,
    resellers: Array,
    currentReseller: Object,
    isResellerPortal: Boolean,
    filters: Object,
    onlineUsernames: Array,
    usageStats: Object,
    areas: Array,
    stats: Object,
    filteredPrintLimit: { type: Number, default: 5000 },
});

const isClientArea = computed(() => {
    const role = (page.props.auth?.user?.role || '').toLowerCase();
    const portal = (page.props.auth?.user?.login_portal || '').toLowerCase();
    const url = typeof window !== 'undefined' ? window.location.pathname : '';
    const isAdmin = role === 'admin' || role === 'super admin' || role === 'superadmin' || hasRole('admin') || hasRole('super admin');

    // Jika admin mengakses dari panel utama, wajib AppLayout
    if (isAdmin && portal !== 'reseller' && !url.startsWith('/client-area') && !props.isResellerPortal) {
        return false;
    }

    return role === 'reseller' 
        || role === 'biller'
        || role === 'customer' 
        || portal === 'reseller'
        || Boolean(props.isResellerPortal)
        || url.startsWith('/client-area');
});

const layoutComponent = computed(() => isClientArea.value ? ClientAreaLayout : AppLayout);

const isReseller = computed(() => {
    const role = (page.props.auth?.user?.role || '').toLowerCase();
    const portal = (page.props.auth?.user?.login_portal || '').toLowerCase();
    const url = typeof window !== 'undefined' ? window.location.pathname : '';
    const isAdmin = role === 'admin' || role === 'super admin' || role === 'superadmin' || hasRole('admin') || hasRole('super admin');

    if (isAdmin && portal !== 'reseller' && !url.startsWith('/client-area') && !props.isResellerPortal) {
        return false;
    }

    return isClientArea.value 
        || role === 'reseller' 
        || role === 'biller'
        || portal === 'reseller'
        || Boolean(props.isResellerPortal);
});

const sellableProfiles = computed(() => {
    return (props.profiles || []).filter(p => {
        if (p.is_customer_free) return false;
        if (isReseller.value) {
            return Number(p.price || 0) > 0
                && p.duration !== 'Mengikuti Pelanggan'
                && p.name !== 'Hotspot Gratis Pelanggan';
        }
        return true;
    });
});

const getProfileResellerCost = (prof) => {
    if (!prof) return 0;
    const sellPrice = Number(prof.price || 0);
    const margin = Number(prof.fee_reseller || 0);
    return Math.max(0, sellPrice - margin);
};

const formatSeconds = (seconds) => {
    if (!seconds) return '0 mnt';
    const h = Math.floor(seconds / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    if (h > 0) return `${h} jam ${m} mnt`;
    return `${m} mnt`;
};

const formatPrintedAt = (isoStr) => {
    if (!isoStr) return '-';
    const d = new Date(isoStr);
    if (isNaN(d.getTime())) return '-';
    return d.toLocaleString('id-ID', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const parseDurationToSeconds = (duration) => {
    if (!duration) return 0;
    const str = duration.toString().toLowerCase().trim();
    if (/^\d+$/.test(str)) return parseInt(str);
    
    let seconds = 0;
    const regex = /(\d+)\s*([wdhms])/g;
    let match;
    const units = { w: 604800, d: 86400, h: 3600, m: 60, s: 1 };
    
    while ((match = regex.exec(str)) !== null) {
        seconds += parseInt(match[1]) * units[match[2]];
    }
    return seconds;
};

const calculateExpiration = (firstLoginIso, durationStr) => {
    if (!firstLoginIso || !durationStr) return '-';
    const normalized = String(durationStr).trim().toLowerCase();
    if (['unlimited', 'tanpa batas', 'tanpa limit', 'lifetime', 'selamanya'].includes(normalized)) {
        return 'Tanpa Batas Waktu';
    }
    const seconds = parseDurationToSeconds(durationStr);
    if (!seconds) return '-';
    
    const date = new Date(firstLoginIso);
    date.setSeconds(date.getSeconds() + seconds);
    
    return date.toLocaleString('id-ID', { year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' });
};

const categoryFilter = ref(props.filters?.category || '');
const search = ref(props.filters?.search || '');
const statusFilter = ref(props.filters?.status || '');
const resellerFilter = ref(props.filters?.reseller_id || '');
const areaFilter = ref(props.filters?.area_id || '');

watch(() => props.filters, (nextFilters) => {
    categoryFilter.value = nextFilters?.category || '';
    search.value = nextFilters?.search || '';
    statusFilter.value = nextFilters?.status || '';
    resellerFilter.value = nextFilters?.reseller_id || '';
    areaFilter.value = nextFilters?.area_id || '';
});

const activeCategorySubtitle = computed(() => {
    if (categoryFilter.value === 'consignment') return 'Kanal: Konsinyasi (Titip Jual)';
    if (categoryFilter.value === 'reseller') return 'Kanal: Dijual Reseller';
    if (categoryFilter.value === 'office') return 'Kanal: Dijual oleh Kantor';
    return 'Semua kanal voucher';
});
const showModal = ref(false);
const modalBodyRef = ref(null);
const activeTab = ref('single');
const switchTab = (tab) => {
    activeTab.value = tab;
    nextTick(() => {
        if (modalBodyRef.value) {
            modalBodyRef.value.scrollTop = 0;
        }
    });
};
const showSinglePassword = ref(false);
const selectedVouchers = ref([]);
const toggling = ref(null);
const kickingId = ref(null);
const showRenewModal = ref(false);
const selectedRenewVoucher = ref(null);

// Dropdown Aksi Baris Voucher (Teleported agar tidak terpotong overflow-x-auto)
const activeDropdownVoucher = ref(null);
const actionDropdownPos = ref({ top: 0, left: 0 });

const closeActionDropdown = () => {
    activeDropdownVoucher.value = null;
};

const toggleActionDropdown = (event, voucher) => {
    if (activeDropdownVoucher.value && activeDropdownVoucher.value.id === voucher.id) {
        activeDropdownVoucher.value = null;
        return;
    }

    const rect = event.currentTarget.getBoundingClientRect();
    const dropdownWidth = 224; // w-56
    const estimatedHeight = 290;

    let top = rect.bottom + 6;
    if (top + estimatedHeight > window.innerHeight) {
        top = Math.max(10, rect.top - estimatedHeight - 6);
    }

    let left = rect.left;
    if (left + dropdownWidth > window.innerWidth - 10) {
        left = Math.max(10, window.innerWidth - dropdownWidth - 10);
    }

    actionDropdownPos.value = { top, left };
    activeDropdownVoucher.value = voucher;
};

const runDropdownAction = (fn) => {
    const voucher = activeDropdownVoucher.value;
    closeActionDropdown();
    if (voucher) {
        fn(voucher);
    }
};

const handleActionDropdownKeydown = (e) => {
    if (e.key === 'Escape' && activeDropdownVoucher.value) {
        closeActionDropdown();
    }
};

onMounted(() => {
    window.addEventListener('click', closeActionDropdown);
    window.addEventListener('scroll', closeActionDropdown, true);
    window.addEventListener('resize', closeActionDropdown);
    window.addEventListener('keydown', handleActionDropdownKeydown);
});

onUnmounted(() => {
    window.removeEventListener('click', closeActionDropdown);
    window.removeEventListener('scroll', closeActionDropdown, true);
    window.removeEventListener('resize', closeActionDropdown);
    window.removeEventListener('keydown', handleActionDropdownKeydown);
});

const openRenewModal = (voucher) => {
    selectedRenewVoucher.value = voucher;
    showRenewModal.value = true;
};

const closeRenewModal = () => {
    showRenewModal.value = false;
    selectedRenewVoucher.value = null;
};

const defaultKasbonDueDate = () => {
    const d = new Date();
    d.setDate(d.getDate() + 7);
    const yyyy = d.getFullYear();
    const mm = String(d.getMonth() + 1).padStart(2, '0');
    const dd = String(d.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
};

const getVoucherKasbonNominal = (voucher) => {
    const sell = Number(voucher?.sell_price > 0 ? voucher.sell_price : (voucher?.profile?.price ?? 0));
    const fee = Number(voucher?.fee_reseller ?? voucher?.profile?.fee_reseller ?? 0);
    return voucher?.reseller_id ? Math.max(0, sell - fee) : Math.max(0, sell);
};

const hasPendingKasbonValidation = (voucher) => {
    const payments = voucher?.kasbon_invoice?.payments || [];
    return payments.some(p => p.status === 'pending');
};

const selectedKasbonVouchers = computed(() => {
    const rows = props.vouchers?.data || [];
    const selectedSet = new Set(selectedVouchers.value);
    return rows.filter(v => selectedSet.has(v.id) && v.payment_method === 'kasbon' && !v.kasbon_paid_at && !v.profile?.require_kasbon);
});

const selectedMandatoryKasbonVouchers = computed(() => {
    const rows = props.vouchers?.data || [];
    const selectedSet = new Set(selectedVouchers.value);
    return rows.filter(v => selectedSet.has(v.id) && v.payment_method === 'kasbon' && !v.kasbon_paid_at && Boolean(v.profile?.require_kasbon));
});

const selectedKasbonTotal = computed(() => {
    return selectedKasbonVouchers.value.reduce((sum, v) => sum + getVoucherKasbonNominal(v), 0);
});

const settleKasbon = (voucher) => {
    const nominal = getVoucherKasbonNominal(voucher);
    const isResellerVoucher = Boolean(voucher.reseller_id);
    Swal.fire({
        title: `Lunasi Kasbon ${voucher.code}?`,
        html: `
            <p class="text-xs text-slate-600 mb-1">Nominal tagihan${isResellerVoucher ? ' (Modal Reseller)' : ''}: <b>Rp ${Number(nominal).toLocaleString('id-ID')}</b></p>
            ${voucher.kasbon_notes ? `<p class="text-[11px] text-slate-500 mb-2">Catatan: ${voucher.kasbon_notes}</p>` : '<div class="mb-2"></div>'}
            <select id="swal-settle-channel" class="swal2-input" style="width:85%;font-size:13px;">
                <option value="cash">💵 Tunai (Cash ke Kantor)</option>
                <option value="transfer">🏦 Transfer Bank</option>
            </select>
            <input id="swal-settle-notes" class="swal2-input" placeholder="Catatan pelunasan (opsional)" style="width:85%;font-size:13px;" />
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        confirmButtonText: 'Ya, Tandai Lunas',
        cancelButtonText: 'Batal',
        preConfirm: () => ({
            payment_channel: document.getElementById('swal-settle-channel')?.value || 'cash',
            notes: document.getElementById('swal-settle-notes')?.value || '',
        }),
    }).then((res) => {
        if (!res.isConfirmed) return;
        router.post(route('vouchers.settle-kasbon', voucher.id), res.value, {
            preserveScroll: true,
            onSuccess: (pageRes) => {
                const errMsg = pageRes.props?.flash?.error;
                if (errMsg) {
                    Swal.fire('Gagal', errMsg, 'error');
                    return;
                }
                Swal.fire({
                    icon: 'success',
                    title: 'Kasbon Lunas!',
                    text: pageRes.props?.flash?.success || `Kasbon voucher ${voucher.code} berhasil dilunasi.`,
                    timer: 2200,
                    showConfirmButton: false,
                });
            },
        });
    });
};

const bulkSettleKasbon = () => {
    const targets = selectedKasbonVouchers.value;
    if (targets.length === 0) return;
    const total = selectedKasbonTotal.value;

    Swal.fire({
        title: `Lunasi ${targets.length} Voucher Kasbon?`,
        html: `
            <p class="text-xs text-slate-600 mb-3">Total tagihan terpilih: <b>Rp ${Number(total).toLocaleString('id-ID')}</b><br/><span class="text-[11px] text-slate-500">Invoice Kasbon Reseller terkait otomatis disinkronkan (penuh / parsial).</span></p>
            <select id="swal-bulk-settle-channel" class="swal2-input" style="width:85%;font-size:13px;">
                <option value="cash">💵 Tunai (Cash ke Kantor)</option>
                <option value="transfer">🏦 Transfer Bank</option>
            </select>
            <input id="swal-bulk-settle-notes" class="swal2-input" placeholder="Catatan pelunasan massal (opsional)" style="width:85%;font-size:13px;" />
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        confirmButtonText: `Ya, Lunasi ${targets.length} Voucher`,
        cancelButtonText: 'Batal',
        preConfirm: () => ({
            ids: targets.map(v => v.id),
            payment_channel: document.getElementById('swal-bulk-settle-channel')?.value || 'cash',
            notes: document.getElementById('swal-bulk-settle-notes')?.value || '',
        }),
    }).then((res) => {
        if (!res.isConfirmed) return;
        router.post(route('vouchers.bulk-settle-kasbon'), res.value, {
            preserveScroll: true,
            onSuccess: (pageRes) => {
                const errMsg = pageRes.props?.flash?.error;
                if (errMsg) {
                    Swal.fire('Gagal', errMsg, 'error');
                    return;
                }
                selectedVouchers.value = [];
                Swal.fire({
                    icon: 'success',
                    title: 'Kasbon Massal Lunas!',
                    text: pageRes.props?.flash?.success || `${targets.length} voucher kasbon berhasil dilunasi.`,
                    timer: 2600,
                    showConfirmButton: true,
                });
            },
        });
    });
};

const kickVoucher = (voucher) => {
    Swal.fire({
        title: 'Kick Sesi Voucher?',
        text: `Putus paksa koneksi aktif & bersihkan cookie/host MikroTik untuk voucher ${voucher.code} agar bisa login ulang di perangkat baru?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        confirmButtonText: 'Ya, Kick Sekarang!',
        cancelButtonText: 'Batal',
    }).then((res) => {
        if (!res.isConfirmed) return;
        kickingId.value = voucher.id;
        router.post(`/vouchers/${voucher.id}/kick`, {}, {
            preserveScroll: true,
            onFinish: () => { kickingId.value = null; },
            onSuccess: (pageRes) => {
                const flash = pageRes.props?.flash;
                if (flash?.error) {
                    Swal.fire('Gagal', flash.error, 'error');
                } else if (flash?.info) {
                    Swal.fire('Informasi', flash.info, 'info');
                } else {
                    Swal.fire('Berhasil di-Kick', flash?.success || `Sesi voucher ${voucher.code} berhasil diputuskan.`, 'success');
                }
            },
        });
    });
};

const toggleStatus = (voucher) => {
    const action = voucher.is_active ? 'Nonaktifkan' : 'Aktifkan';
    if (!confirm(`${action} voucher ${voucher.code}?`)) return;
    toggling.value = voucher.id;
    router.post(`/vouchers/${voucher.id}/toggle-status`, {}, {
        preserveScroll: true,
        onFinish: () => (toggling.value = null),
    });
};

// Form Single Voucher
const singleForm = useForm({
    mode: 'single',
    voucher_profile_id: '',
    login_type: 'username_only', // 'username_only' atau 'username_password'
    username: '',
    password: '',
    cost_type: 'paid', // 'paid' atau 'free'
    buyer_name: '',
    buyer_phone: '',
    reseller_id: '',
    reseller_payment: 'balance', // 'balance', 'cash', atau 'kasbon'
    office_payment: 'system', // 'system' atau 'kasbon'
    kasbon_due_date: defaultKasbonDueDate(),
    kasbon_notes: '',
});

// Form Bulk Voucher
const bulkForm = useForm({
    mode: 'bulk',
    voucher_profile_id: '',
    amount: 10,
    length: 6,
    prefix: '',
    type: 'vc',
    combination: 'alphanumeric',
    cost_type: 'paid', // 'paid' atau 'free'
    reseller_id: '',
    reseller_payment: 'balance', // 'balance', 'cash', atau 'kasbon'
    office_payment: 'system', // 'system' atau 'kasbon'
    kasbon_due_date: defaultKasbonDueDate(),
    kasbon_notes: '',
});

const selectedSingleReseller = computed(() => {
    if (!singleForm.reseller_id) return null;
    return (props.resellers || []).find(r => Number(r.id) === Number(singleForm.reseller_id)) || null;
});

const selectedBulkReseller = computed(() => {
    if (!bulkForm.reseller_id) return null;
    return (props.resellers || []).find(r => Number(r.id) === Number(bulkForm.reseller_id)) || null;
});

const isSingleConsignmentOnly = computed(() => {
    return !isReseller.value && singleForm.cost_type === 'paid' && selectedSingleReseller.value?.voucher_payment_scheme === 'consignment';
});

const isBulkConsignmentOnly = computed(() => {
    return !isReseller.value && bulkForm.cost_type === 'paid' && selectedBulkReseller.value?.voucher_payment_scheme === 'consignment';
});

watch(isSingleConsignmentOnly, (locked) => {
    if (locked) {
        singleForm.reseller_payment = 'consignment';
    }
}, { immediate: true });

watch(isBulkConsignmentOnly, (locked) => {
    if (locked) {
        bulkForm.reseller_payment = 'consignment';
    }
}, { immediate: true });

const isSingleForceKasbon = computed(() => {
    if (isReseller.value || singleForm.cost_type !== 'paid' || singleForm.reseller_id) return false;
    const prof = (props.profiles || []).find(p => p.id === singleForm.voucher_profile_id);
    return Boolean(prof?.require_kasbon);
});

const isBulkForceKasbon = computed(() => {
    if (isReseller.value || bulkForm.cost_type !== 'paid' || bulkForm.reseller_id) return false;
    const prof = (props.profiles || []).find(p => p.id === bulkForm.voucher_profile_id);
    return Boolean(prof?.require_kasbon);
});

watch(isSingleForceKasbon, (forced) => {
    if (forced) {
        singleForm.office_payment = 'kasbon';
    }
}, { immediate: true });

watch(isBulkForceKasbon, (forced) => {
    if (forced) {
        bulkForm.office_payment = 'kasbon';
    }
}, { immediate: true });

const isSingleKasbon = computed(() => {
    if (isReseller.value || singleForm.cost_type !== 'paid') return false;
    if (isSingleForceKasbon.value) return true;
    return singleForm.reseller_id ? singleForm.reseller_payment === 'kasbon' : singleForm.office_payment === 'kasbon';
});

const isBulkKasbon = computed(() => {
    if (isReseller.value || bulkForm.cost_type !== 'paid') return false;
    if (isBulkForceKasbon.value) return true;
    return bulkForm.reseller_id ? bulkForm.reseller_payment === 'kasbon' : bulkForm.office_payment === 'kasbon';
});

const singleKasbonNominal = computed(() => {
    const prof = (props.profiles || []).find(p => p.id === singleForm.voucher_profile_id);
    if (!prof) return 0;
    return singleForm.reseller_id ? getProfileResellerCost(prof) : Number(prof.price || 0);
});

const bulkKasbonNominal = computed(() => {
    const prof = (props.profiles || []).find(p => p.id === bulkForm.voucher_profile_id);
    if (!prof) return 0;
    const perVoucher = bulkForm.reseller_id ? getProfileResellerCost(prof) : Number(prof.price || 0);
    return perVoucher * Math.max(0, Number(bulkForm.amount || 0));
});

// Helper Generate Random Strings
function getRandomChars(len = 6, numericOnly = false) {
    const chars = numericOnly ? '0123456789' : 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let res = '';
    for (let i = 0; i < len; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    return res;
}

function generateRandomUsername() {
    singleForm.username = 'VC' + getRandomChars(5);
}

function generateRandomPassword() {
    singleForm.password = getRandomChars(6);
}

// Helpers Info Profil
function getSelectedProfilePrice(profileId) {
    if (!profileId) return '0';
    const prof = (props.profiles || []).find(p => p.id === profileId);
    if (!prof) return '0';
    if (isReseller.value) {
        return Number(getProfileResellerCost(prof)).toLocaleString('id-ID');
    }
    return Number(prof.price).toLocaleString('id-ID');
}

function getSelectedProfileName(profileId) {
    if (!profileId) return 'Pilih Profil';
    const prof = props.profiles.find(p => p.id === profileId);
    return prof ? prof.name : 'Pilih Profil';
}

function getSelectedProfileDuration(profileId) {
    if (!profileId) return '';
    const prof = props.profiles.find(p => p.id === profileId);
    return prof?.duration ? `Durasi: ${prof.duration}` : '';
}

const doFilter = () => {
    selectedVouchers.value = [];
    const params = Object.fromEntries(
        Object.entries({
            category: categoryFilter.value,
            search: search.value,
            status: statusFilter.value,
            reseller_id: resellerFilter.value,
            area_id: areaFilter.value,
        }).filter(([, v]) => v !== '' && v !== null && v !== undefined)
    );
    router.get(route('vouchers.index'), params, { preserveState: true, replace: true });
};

const selectCategory = (cat) => {
    categoryFilter.value = cat;
    if (cat === 'office') {
        resellerFilter.value = '';
    } else if ((cat === 'consignment' || cat === 'reseller') && resellerFilter.value === 'system') {
        resellerFilter.value = '';
    }

    if (cat !== '' && cat !== 'consignment' && ['consignment', 'consignment_unsettled', 'consignment_settled'].includes(statusFilter.value)) {
        statusFilter.value = '';
    }
    if (cat === 'consignment' && statusFilter.value === 'kasbon') {
        statusFilter.value = '';
    }
    doFilter();
};

const selectCategoryAndStatus = (cat, status) => {
    categoryFilter.value = cat;
    statusFilter.value = status;
    if (cat === 'office') {
        resellerFilter.value = '';
    } else if ((cat === 'consignment' || cat === 'reseller') && resellerFilter.value === 'system') {
        resellerFilter.value = '';
    }
    doFilter();
};

const filterByStatus = (status) => {
    if (statusFilter.value === status) {
        statusFilter.value = '';
    } else {
        statusFilter.value = status;
    }
    doFilter();
};

const resetFilter = () => {
    categoryFilter.value = '';
    search.value = '';
    statusFilter.value = '';
    resellerFilter.value = '';
    areaFilter.value = '';
    doFilter();
};

const openGenerateModal = () => {
    const nextDue = defaultKasbonDueDate();
    singleForm.reset();
    singleForm.clearErrors();
    singleForm.buyer_name = '';
    singleForm.buyer_phone = '';
    singleForm.office_payment = 'system';
    singleForm.reseller_payment = 'balance';
    singleForm.kasbon_due_date = nextDue;
    singleForm.kasbon_notes = '';
    singleForm.voucher_profile_id = sellableProfiles.value[0]?.id || props.profiles[0]?.id || '';
    if (isReseller.value) {
        singleForm.cost_type = 'paid';
        singleForm.reseller_id = props.currentReseller?.id || '';
        singleForm.reseller_payment = 'balance';
    }
    generateRandomUsername();
    
    bulkForm.reset();
    bulkForm.clearErrors();
    bulkForm.office_payment = 'system';
    bulkForm.reseller_payment = 'balance';
    bulkForm.kasbon_due_date = nextDue;
    bulkForm.kasbon_notes = '';
    bulkForm.voucher_profile_id = sellableProfiles.value[0]?.id || props.profiles[0]?.id || '';
    if (isReseller.value) {
        bulkForm.cost_type = 'paid';
        bulkForm.reseller_id = props.currentReseller?.id || '';
        bulkForm.reseller_payment = 'balance';
    }

    showModal.value = true;
    nextTick(() => {
        if (modalBodyRef.value) {
            modalBodyRef.value.scrollTop = 0;
        }
    });
};

const closeModal = () => {
    showModal.value = false;
};

const submitSingleForm = () => {
    if (!singleForm.voucher_profile_id) {
        Swal.fire({
            icon: 'warning',
            title: 'Profil Belum Dipilih',
            text: 'Silakan pilih Profil Paket Hotspot terlebih dahulu.',
        });
        return;
    }
    if (!singleForm.username) {
        Swal.fire({
            icon: 'warning',
            title: 'Username Belum Diisi',
            text: 'Silakan isi atau acak Username voucher.',
        });
        return;
    }
    if (singleForm.login_type === 'username_password' && !singleForm.password) {
        Swal.fire({
            icon: 'warning',
            title: 'Password Belum Diisi',
            text: 'Silakan isi atau acak Password login voucher.',
        });
        return;
    }
    if (isReseller.value) {
        singleForm.cost_type = 'paid';
        singleForm.reseller_id = props.currentReseller?.id || '';
        singleForm.reseller_payment = 'balance';
    }
    const createdUsername = singleForm.username;
    const rawBuyerPhone = singleForm.buyer_phone;
    const cleanBuyerPhone = rawBuyerPhone ? formatWaPhone(rawBuyerPhone) : '';
    const buyerName = singleForm.buyer_name ? singleForm.buyer_name.trim() : 'Kak';
    const profileName = getSelectedProfileName(singleForm.voucher_profile_id);
    const profileDuration = getSelectedProfileDuration(singleForm.voucher_profile_id);
    const profilePrice = getSelectedProfilePrice(singleForm.voucher_profile_id);
    const passwordText = singleForm.login_type === 'username_password' ? singleForm.password : createdUsername;
    const isFreeVoucher = singleForm.cost_type === 'free';

    singleForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: (pageRes) => {
            closeModal();
            const flashSuccess = pageRes?.props?.flash?.success;
            if (cleanBuyerPhone) {
                const waMessage = `Halo Kak *${buyerName}*,\nBerikut detail voucher internet WiFi Anda:\n\n📶 *Paket:* ${profileName}${profileDuration ? ' (' + profileDuration + ')' : ''}\n💰 *Harga:* Rp ${profilePrice}\n\n🔑 *Kode Login:* ${createdUsername}\n${singleForm.login_type === 'username_password' ? '🔒 *Password:* ' + passwordText + '\n' : '_(Username dan Password sama)_\n'}\n🌐 *Cara Login:*\n1. Hubungkan HP/Laptop ke WiFi Hotspot\n2. Buka browser dan masukkan Kode Login di atas\n\nTerima kasih! 🙏`;
                const waUrl = `https://api.whatsapp.com/send?phone=${cleanBuyerPhone}&text=${encodeURIComponent(waMessage)}`;

                Swal.fire({
                    icon: 'success',
                    title: 'Voucher Berhasil Dibuat!',
                    html: `<div class="text-left text-xs sm:text-sm space-y-1.5 mt-2 bg-slate-50 dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                        <p>Kode Login: <strong class="font-mono text-indigo-600 dark:text-indigo-400 text-sm sm:text-base">${createdUsername}</strong></p>
                        ${singleForm.login_type === 'username_password' ? '<p>Password: <strong class="font-mono text-amber-500">' + passwordText + '</strong></p>' : ''}
                        <p>Pembeli: <strong>${buyerName}</strong> (${cleanBuyerPhone})</p>
                        ${flashSuccess ? '<p class="text-xs text-emerald-700 dark:text-emerald-300 font-semibold">' + flashSuccess + '</p>' : ''}
                        <p class="text-xs text-slate-500 dark:text-slate-400 pt-1 border-t border-slate-200 dark:border-slate-700">Ingin langsung kirimkan detail voucher ke WhatsApp pembeli sekarang?</p>
                    </div>`,
                    showCancelButton: true,
                    confirmButtonText: '📲 Kirim ke WhatsApp',
                    cancelButtonText: 'Selesai',
                    confirmButtonColor: '#10b981',
                    cancelButtonColor: '#6b7280',
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.open(waUrl, '_blank');
                    }
                });
            } else {
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil Dibuat',
                    text: flashSuccess || `Single Voucher ${createdUsername} berhasil dibuat (${isFreeVoucher ? 'Gratis' : 'Berbayar'}).`,
                    timer: 2800,
                    showConfirmButton: true,
                });
            }
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'Terjadi kesalahan saat membuat voucher.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Membuat Voucher',
                text: firstError,
            });
        }
    });
};

const submitBulkForm = () => {
    if (!bulkForm.voucher_profile_id) {
        Swal.fire({
            icon: 'warning',
            title: 'Profil Belum Dipilih',
            text: 'Silakan pilih Profil Paket Hotspot terlebih dahulu.',
        });
        return;
    }
    if (!bulkForm.amount || bulkForm.amount < 1) {
        Swal.fire({
            icon: 'warning',
            title: 'Jumlah Tidak Valid',
            text: 'Jumlah voucher massal yang digenerate minimal 1.',
        });
        return;
    }
    if (isReseller.value) {
        bulkForm.cost_type = 'paid';
        bulkForm.reseller_id = props.currentReseller?.id || '';
        bulkForm.reseller_payment = 'balance';
    }
    bulkForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: (pageRes) => {
            closeModal();
            const flashSuccess = pageRes?.props?.flash?.success;
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Digenerate',
                text: flashSuccess || `${bulkForm.amount} Voucher berhasil digenerate (${bulkForm.cost_type === 'free' ? 'Gratis' : 'Berbayar'}).`,
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'Terjadi kesalahan saat generate voucher massal.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Generate Voucher',
                text: firstError,
            });
        }
    });
};

const deleteVoucher = (id) => {
    Swal.fire({
        title: 'Hapus Voucher?',
        text: 'Voucher belum terpakai dari saldo reseller akan otomatis mengembalikan saldo modal. Voucher terpakai / expired / tunai tidak mengembalikan saldo.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Ya, Hapus!'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('vouchers.destroy.post', id), {}, {
                onSuccess: (page) => {
                    if (page?.props?.flash?.error) {
                        Swal.fire('Tidak Dapat Dihapus', page.props.flash.error, 'warning');
                    } else {
                        Swal.fire('Terhapus!', page?.props?.flash?.success || 'Voucher berhasil dihapus.', 'success');
                    }
                }
            });
        }
    });
};

const bulkDelete = () => {
    Swal.fire({
        title: 'Hapus ' + selectedVouchers.value.length + ' Voucher?',
        text: 'Voucher belum terpakai dari saldo reseller akan otomatis mengembalikan saldo modal. Voucher terpakai / expired / tunai tidak mengembalikan saldo.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'Ya, Hapus Semua!'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('vouchers.bulk-destroy'), { ids: selectedVouchers.value }, {
                onSuccess: (page) => {
                    if (page?.props?.flash?.error) {
                        Swal.fire('Tidak Dapat Dihapus', page.props.flash.error, 'warning');
                    } else {
                        selectedVouchers.value = [];
                        Swal.fire('Terhapus!', page?.props?.flash?.success || 'Voucher berhasil dihapus.', 'success');
                    }
                }
            });
        }
    });
};

const printSelected = () => {
    if (selectedVouchers.value.length === 0) return;

    const queryParams = new URLSearchParams();
    selectedVouchers.value.forEach(id => {
        queryParams.append('ids[]', id);
    });

    const url = route('vouchers.print') + '?' + queryParams.toString();
    window.open(url, '_blank');
};

const printAllFiltered = () => {
    if (!Number(props.vouchers?.total)) return;
    if (Number(props.vouchers.total) > props.filteredPrintLimit) {
        Swal.fire('Persempit Filter Cetak', `Maksimal ${props.filteredPrintLimit.toLocaleString('id-ID')} voucher per proses. Pilih filter paket, tanggal, atau reseller terlebih dahulu.`, 'info');
        return;
    }
    const params = filteredVoucherPrintParams(props.filters);
    window.open(route('vouchers.print') + '?' + params.toString(), '_blank', 'noopener,noreferrer');
};

const printVisible = () => {
    const rows = props.vouchers?.data || [];
    if (rows.length === 0) return;

    const queryParams = new URLSearchParams();
    rows.forEach(v => {
        queryParams.append('ids[]', v.id);
    });

    const url = route('vouchers.print') + '?' + queryParams.toString();
    window.open(url, '_blank');
};

const isAllSelected = computed(() => {
    const rows = props.vouchers?.data || [];
    return rows.length > 0 && rows.every(v => selectedVouchers.value.includes(v.id));
});

const toggleSelectAll = (e) => {
    if (e.target.checked) {
        selectedVouchers.value = props.vouchers.data.map(v => v.id);
    } else {
        selectedVouchers.value = [];
    }
};

// WhatsApp & Buyer Modal Logic
const showBuyerModal = ref(false);
const selectedVoucherForBuyer = ref(null);

const buyerForm = useForm({
    buyer_name: '',
    buyer_phone: '',
});

const openBuyerModal = (voucher) => {
    selectedVoucherForBuyer.value = voucher;
    buyerForm.buyer_name = voucher.buyer_name || '';
    buyerForm.buyer_phone = voucher.buyer_phone || '';
    showBuyerModal.value = true;
};

const closeBuyerModal = () => {
    showBuyerModal.value = false;
    selectedVoucherForBuyer.value = null;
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

const previewWaMessage = computed(() => {
    const v = selectedVoucherForBuyer.value;
    if (!v) return '';
    const buyerName = buyerForm.buyer_name ? buyerForm.buyer_name.trim() : 'Kak';
    const profileName = v.profile?.name || 'Paket Hotspot';
    const duration = v.profile?.duration ? ` (${v.profile.duration})` : '';
    const price = Number(v.profile?.price || 0).toLocaleString('id-ID');

    let credText = '';
    if (v.password && v.password !== v.username && v.password !== v.code) {
        credText = `🔑 *Username:* ${v.username}\n🔒 *Password:* ${v.password}`;
    } else {
        credText = `🔑 *Kode Voucher:* ${v.code}\n_(Username dan Password sama)_`;
    }

    return `Halo Kak *${buyerName}*,\nBerikut detail voucher internet WiFi Anda:\n\n📶 *Paket:* ${profileName}${duration}\n💰 *Harga:* Rp ${price}\n\n${credText}\n\n🌐 *Cara Login:*\n1. Hubungkan HP/Laptop ke sinyal WiFi Hotspot\n2. Buka browser (Chrome/Safari)\n3. Masukkan Username & Password di atas lalu klik Login\n\n⚠️ *Penting:* Simpan pesan WhatsApp ini agar kode voucher tidak hilang jika perangkat Anda terputus.\n\nTerima kasih! 🙏`;
});

const copyWaMessage = async () => {
    try {
        await navigator.clipboard.writeText(previewWaMessage.value);
        Swal.fire({
            icon: 'success',
            title: 'Tersalin!',
            text: 'Teks pesan voucher berhasil disalin ke clipboard.',
            timer: 1500,
            showConfirmButton: false
        });
    } catch (e) {
        Swal.fire('Info', 'Silakan salin teks pesan secara manual.', 'info');
    }
};

const saveBuyerOnly = () => {
    if (!selectedVoucherForBuyer.value) return;
    buyerForm.post(route('vouchers.assign-buyer', selectedVoucherForBuyer.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeBuyerModal();
            Swal.fire({
                icon: 'success',
                title: 'Tersimpan',
                text: 'Data nama pembeli voucher berhasil diperbarui.',
                timer: 1500,
                showConfirmButton: false
            });
        }
    });
};

const sendViaWhatsApp = () => {
    if (!selectedVoucherForBuyer.value) return;
    const v = selectedVoucherForBuyer.value;
    const cleanPhone = formatWaPhone(buyerForm.buyer_phone);
    const message = previewWaMessage.value;
    const waUrl = cleanPhone 
        ? `https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(message)}`
        : `https://api.whatsapp.com/send?text=${encodeURIComponent(message)}`;

    // Pre-open window synchronously to prevent browser popup blocker
    const waWindow = window.open('about:blank', '_blank');

    buyerForm.post(route('vouchers.assign-buyer', v.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeBuyerModal();
            if (waWindow) {
                waWindow.location.href = waUrl;
            } else {
                window.location.href = waUrl;
            }
        },
        onError: () => {
            if (waWindow) waWindow.close();
        }
    });
};
</script>

<style scoped>
.custom-modal-scroll::-webkit-scrollbar {
    width: 6px;
}
.custom-modal-scroll::-webkit-scrollbar-track {
    background: rgba(0, 0, 0, 0.04);
    border-radius: 6px;
}
.custom-modal-scroll::-webkit-scrollbar-thumb {
    background: rgba(99, 102, 241, 0.35);
    border-radius: 6px;
}
.custom-modal-scroll::-webkit-scrollbar-thumb:hover {
    background: rgba(99, 102, 241, 0.65);
}
</style>
