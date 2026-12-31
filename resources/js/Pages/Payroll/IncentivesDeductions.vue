<template>
    <AppLayout title="Insentif & Potongan">
        <div class="max-w-[1600px] w-full mx-auto py-6 px-4 sm:px-6 lg:px-8 space-y-6 font-sans">
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 bg-white p-5 rounded-3xl border border-gray-100 shadow-sm">
                <div>
                    <h1 class="text-xl font-extrabold text-gray-900 tracking-tight">Insentif &amp; Potongan</h1>
                    <p class="text-xs text-gray-500 mt-0.5">Daftar semua bonus, insentif, dan potongan karyawan</p>
                </div>
                <div class="flex gap-2">
                    <button v-if="canAddIncentive || canAddDeduction" @click="openCreateModal" class="inline-flex items-center px-4 py-2.5 bg-indigo-600 border border-transparent rounded-xl font-bold text-xs text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition-all cursor-pointer">
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                        Tambah Manual
                    </button>
                </div>
            </div>

            <!-- Flash Banners -->
            <div v-if="$page.props.flash?.error" class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-xs">
                <span>⚠️</span>
                <span>{{ $page.props.flash.error }}</span>
            </div>
            <div v-if="$page.props.flash?.info" class="bg-blue-50 border border-blue-200 text-blue-800 px-4 py-3 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-xs">
                <span>ℹ️</span>
                <span>{{ $page.props.flash.info }}</span>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="bg-white rounded-3xl shadow-sm border border-gray-100 p-5 relative overflow-hidden flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Insentif</p>
                            <p class="mt-1 text-2xl font-black text-emerald-600 font-mono tracking-tight">Rp {{ formatCurrency(kpi.totalIncentive) }}</p>
                        </div>
                        <div class="w-11 h-11 bg-emerald-50 rounded-2xl flex items-center justify-center text-emerald-600 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"></path></svg>
                        </div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-gray-50 flex items-center justify-between gap-2 flex-wrap text-[11px]">
                        <span class="text-gray-500 font-medium">Siap Cair: <b class="text-orange-600 font-mono">Rp {{ formatCurrency(kpi.totalReadyToDisburseIncentive || 0) }}</b></span>
                        <span class="text-gray-500 font-medium">Gaji: <b class="text-amber-600 font-mono">Rp {{ formatCurrency(kpi.totalPendingIncentive || 0) }}</b></span>
                        <span class="text-gray-500 font-medium">Cair: <b class="text-emerald-700 font-mono">Rp {{ formatCurrency(kpi.totalDisbursedIncentive || 0) }}</b></span>
                    </div>
                </div>

                <div class="bg-white rounded-3xl shadow-sm border border-gray-100 p-5 relative overflow-hidden flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Total Potongan</p>
                            <p class="mt-1 text-2xl font-black text-rose-600 font-mono tracking-tight">Rp {{ formatCurrency(kpi.totalDeduction) }}</p>
                        </div>
                        <div class="w-11 h-11 bg-rose-50 rounded-2xl flex items-center justify-center text-rose-600 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"></path></svg>
                        </div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-gray-50 flex items-center justify-between text-[11px]">
                        <span class="text-gray-500 font-medium">Potongan Auto: <b class="text-gray-800">{{ kpi.deductionCountAuto ?? 0 }}</b></span>
                        <span class="text-gray-500 font-medium">Potongan Manual: <b class="text-gray-800">{{ kpi.deductionCountManual ?? 0 }}</b></span>
                    </div>
                </div>

                <div class="bg-white rounded-3xl shadow-sm border border-gray-100 p-5 relative overflow-hidden flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Komponen Otomatis</p>
                            <p class="mt-1 text-2xl font-black text-gray-900 tracking-tight">{{ kpi.countAuto }}</p>
                        </div>
                        <div class="w-11 h-11 bg-indigo-50 rounded-2xl flex items-center justify-center text-indigo-600 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"></path></svg>
                        </div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-gray-50 flex items-center justify-between text-[11px] text-gray-500">
                        <span>Insentif: <b class="text-emerald-700">{{ kpi.incentiveCountAuto ?? 0 }}</b></span>
                        <span>Potongan: <b class="text-rose-600">{{ kpi.deductionCountAuto ?? 0 }}</b></span>
                    </div>
                </div>

                <div class="bg-white rounded-3xl shadow-sm border border-gray-100 p-5 relative overflow-hidden flex flex-col justify-between">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-xs font-bold text-gray-500 uppercase tracking-wider">Komponen Manual</p>
                            <p class="mt-1 text-2xl font-black text-gray-900 tracking-tight">{{ kpi.countManual }}</p>
                        </div>
                        <div class="w-11 h-11 bg-teal-50 rounded-2xl flex items-center justify-center text-teal-600 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                        </div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-gray-50 flex items-center justify-between text-[11px] text-gray-500">
                        <span>Insentif: <b class="text-emerald-700">{{ kpi.incentiveCountManual ?? 0 }}</b></span>
                        <span>Potongan: <b class="text-rose-600">{{ kpi.deductionCountManual ?? 0 }}</b></span>
                    </div>
                </div>
            </div>

            <!-- Filters -->
            <div class="bg-white p-5 rounded-3xl shadow-sm border border-gray-100 space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-gray-100">
                    <div class="flex items-center gap-2">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-gray-700 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/></svg>
                            Filter Insentif &amp; Potongan
                        </span>
                        <span v-if="activeFilterChips.length > 0" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 px-2.5 py-0.5 rounded-full border border-indigo-200">
                            {{ activeFilterChips.length }} Filter Aktif
                        </span>
                        <span v-else class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200">
                            Semua Data
                        </span>
                    </div>
                    
                    <div class="flex items-center gap-2">
                        <!-- Toggle Rentang Tanggal Kustom -->
                        <button
                            type="button"
                            @click="toggleDateRangeMode"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold transition-all border cursor-pointer"
                            :class="isCustomDateRange 
                                ? 'bg-indigo-50 border-indigo-200 text-indigo-700 shadow-xs' 
                                : 'bg-gray-50 border-gray-200 text-gray-600 hover:bg-gray-100'"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span>{{ isCustomDateRange ? 'Mode: Rentang Tanggal' : 'Mode: Bulan & Tahun' }}</span>
                        </button>

                        <button
                            v-if="hasActiveFilters"
                            @click="resetFilters"
                            type="button"
                            class="text-xs text-rose-600 hover:text-rose-700 font-bold flex items-center gap-1 hover:underline cursor-pointer px-2 py-1"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                            Reset Filter
                        </button>
                    </div>
                </div>
                
                <!-- Baris 1: Waktu & Target (Karyawan & Wilayah) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                    <!-- Tanggal / Periode -->
                    <template v-if="!isCustomDateRange">
                        <!-- Bulan -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                Bulan
                            </label>
                            <select v-model="filter.month" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                                <option v-for="(name, index) in months" :key="index" :value="index + 1">{{ name }}</option>
                            </select>
                        </div>

                        <!-- Tahun -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                Tahun
                            </label>
                            <select v-model="filter.year" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                                <option v-for="y in [2024, 2025, 2026, 2027, 2028]" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>
                    </template>
                    <template v-else>
                        <!-- Dari Tanggal -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                Dari Tanggal
                            </label>
                            <input type="date" v-model="filter.start_date" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2 px-3 transition-all" />
                        </div>

                        <!-- Sampai Tanggal -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                Sampai Tanggal
                            </label>
                            <input type="date" v-model="filter.end_date" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2 px-3 transition-all" />
                        </div>
                    </template>

                    <!-- Filter Karyawan / Staf -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            Karyawan / Staf
                        </label>
                        <select v-model="filter.user_id" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Karyawan</option>
                            <option v-for="user in (users || [])" :key="user.id" :value="user.id">
                                {{ user.name }}{{ user.is_active === false ? ' [Resign]' : '' }} {{ user.area ? `(${user.area.name})` : '' }}
                            </option>
                        </select>
                    </div>

                    <!-- Area / Wilayah Filter -->
                    <div v-if="can('payroll_view_all') || can('payroll_view_area')">
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            Area / Wilayah
                        </label>
                        <select v-model="filter.area_id" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Wilayah</option>
                            <option v-for="area in (areas || [])" :key="area.id" :value="area.id">{{ area.name }}</option>
                        </select>
                    </div>
                </div>

                <!-- Baris 2: Dimensi Transaksi (Tipe, Mode, Status, Kategori, Pencarian) -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-2 border-t border-gray-50">
                    <!-- Tipe Transaksi -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                            Tipe Transaksi
                        </label>
                        <select v-model="filter.type" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Tipe</option>
                            <option value="insentif">Insentif (Bonus)</option>
                            <option value="potongan">Potongan</option>
                        </select>
                    </div>

                    <!-- Mode Transaksi -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            Mode Transaksi
                        </label>
                        <select v-model="filter.mode" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Mode</option>
                            <option value="auto">Otomatis (Sistem)</option>
                            <option value="manual">Manual (Input Staf)</option>
                        </select>
                    </div>

                    <!-- Status Pencairan -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            Status Pencairan
                        </label>
                        <select v-model="filter.status" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Status</option>
                            <option value="ready_to_disburse">Siap Cair (Validasi Finance)</option>
                            <option value="pending">Belum Cair (Gabung Gaji)</option>
                            <option value="disbursed">Sudah Dicairkan</option>
                        </select>
                    </div>

                    <!-- Kategori / Komponen -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                            Kategori Komponen
                        </label>
                        <select v-model="filter.category" class="block w-full border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-bold py-2.5 px-3 transition-all">
                            <option value="">Semua Kategori</option>
                            <option v-for="cat in (availableCategories || [])" :key="cat.id" :value="cat.id">
                                {{ cat.name }}
                            </option>
                        </select>
                    </div>

                    <!-- Pencarian Bebas -->
                    <div>
                        <label class="block text-[11px] font-bold text-gray-600 mb-1 flex items-center gap-1">
                            <svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            Pencarian Bebas
                        </label>
                        <div class="relative">
                            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
                            </div>
                            <input
                                type="text"
                                v-model="filter.search"
                                placeholder="Cari nama, CUS, ket..."
                                class="block w-full pl-9 pr-8 border-gray-200 bg-gray-50/50 rounded-xl shadow-xs focus:ring-indigo-500 focus:border-indigo-500 text-xs font-medium py-2.5 transition-all"
                            >
                            <button
                                v-if="filter.search"
                                @click="filter.search = ''"
                                type="button"
                                class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-gray-400 hover:text-gray-600 transition-colors"
                                title="Hapus pencarian"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Active Filter Chips -->
                <div v-if="activeFilterChips.length > 0" class="flex flex-wrap items-center gap-2 pt-2 border-t border-gray-100">
                    <span class="text-[11px] font-bold text-gray-400 mr-1">Filter Terpasang:</span>
                    <span
                        v-for="chip in activeFilterChips"
                        :key="chip.key"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200 shadow-2xs"
                    >
                        <span>{{ chip.label }}</span>
                        <button
                            type="button"
                            @click="removeChip(chip.key)"
                            class="text-indigo-400 hover:text-indigo-700 rounded p-0.5 hover:bg-indigo-100 transition cursor-pointer"
                            title="Hapus filter ini"
                        >
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </span>
                    <button
                        type="button"
                        @click="resetFilters"
                        class="text-[11px] text-rose-600 hover:text-rose-700 font-bold hover:underline ml-1 cursor-pointer"
                    >
                        Hapus Semua
                    </button>
                </div>
            </div>

            <!-- Tabs -->
            <div class="border-b border-gray-200">
                <nav class="flex space-x-2 overflow-x-auto pb-1" aria-label="Tabs">
                    <button @click="setTab('semua')" :class="[filter.tab === 'semua' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Semua</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-indigo-50 text-indigo-700">{{ counts?.semua ?? records.total }}</span>
                    </button>
                    <button @click="setTab('insentif')" :class="[filter.tab === 'insentif' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Insentif</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-emerald-50 text-emerald-700">{{ counts?.insentif ?? 0 }}</span>
                    </button>
                    <button @click="setTab('potongan')" :class="[filter.tab === 'potongan' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Potongan</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-rose-50 text-rose-700">{{ counts?.potongan ?? 0 }}</span>
                    </button>
                    <button @click="setTab('auto')" :class="[filter.tab === 'auto' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Auto</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-blue-50 text-blue-700">{{ counts?.auto ?? 0 }}</span>
                    </button>
                    <button @click="setTab('manual')" :class="[filter.tab === 'manual' ? 'border-indigo-600 text-indigo-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Manual</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-teal-50 text-teal-700">{{ counts?.manual ?? 0 }}</span>
                    </button>
                    <button @click="setTab('ready_to_disburse')" :class="[filter.tab === 'ready_to_disburse' ? 'border-orange-600 text-orange-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>⚡ Siap Cair (Finance)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-orange-50 text-orange-700 font-bold border border-orange-200">{{ counts?.ready_to_disburse ?? 0 }}</span>
                    </button>
                    <button @click="setTab('pending')" :class="[filter.tab === 'pending' ? 'border-amber-600 text-amber-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Belum Cair (Gaji)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-amber-50 text-amber-700 font-bold border border-amber-200">{{ counts?.pending ?? 0 }}</span>
                    </button>
                    <button @click="setTab('disbursed')" :class="[filter.tab === 'disbursed' ? 'border-emerald-600 text-emerald-600' : 'border-transparent text-gray-500 hover:text-gray-700', 'py-3 px-3 text-xs sm:text-sm font-bold border-b-2 transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap']">
                        <span>Sudah Cair</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">{{ counts?.disbursed ?? 0 }}</span>
                    </button>
                </nav>
            </div>

            <!-- Floating / Sticky Selection Bar for Pending Incentives -->
            <transition enter-active-class="transition ease-out duration-200" enter-from-class="transform opacity-0 -translate-y-2" enter-to-class="transform opacity-100 translate-y-0" leave-active-class="transition ease-in duration-150" leave-from-class="transform opacity-100 translate-y-0" leave-to-class="transform opacity-0 -translate-y-2">
                <div v-if="canDisburse && selectedIds.length > 0" class="bg-gradient-to-r from-emerald-600 via-emerald-700 to-teal-700 text-white px-5 py-3 rounded-2xl shadow-lg flex flex-wrap items-center justify-between gap-3 border border-emerald-500">
                    <div class="flex items-center gap-3">
                        <span class="w-7 h-7 rounded-full bg-white/20 flex items-center justify-center text-xs font-black">
                            {{ selectedIds.length }}
                        </span>
                        <div>
                            <span class="text-xs font-bold block sm:inline">
                                Insentif Terpilih:
                            </span>
                            <span class="font-mono font-extrabold text-amber-200 text-sm ml-1">
                                Rp {{ formatCurrency(selectedTotalAmount) }}
                            </span>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button 
                            @click="disburseSelected" 
                            type="button"
                            class="px-4 py-2 bg-white text-emerald-800 hover:bg-emerald-50 active:bg-emerald-100 rounded-xl text-xs font-extrabold shadow-sm transition-all flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-amber-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/></svg>
                            <span>Cairkan {{ selectedIds.length }} Insentif Terpilih</span>
                        </button>
                        <button 
                            @click="selectedIds = []" 
                            type="button"
                            class="px-3.5 py-2 bg-emerald-800/80 hover:bg-emerald-800 text-white rounded-xl text-xs font-bold transition-all cursor-pointer"
                        >
                            Batal
                        </button>
                    </div>
                </div>
            </transition>

            <!-- Table -->
            <div class="bg-white shadow-sm border border-gray-100 rounded-3xl overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs min-w-[980px] divide-y divide-gray-100">
                        <thead class="bg-gray-50/80 text-[11px] font-bold text-gray-400 uppercase tracking-wider">
                            <tr>
                                <th v-if="canDisburse" scope="col" class="w-10 px-4 py-4 text-center">
                                    <input 
                                        type="checkbox" 
                                        :checked="isAllSelected" 
                                        :disabled="pendingIncentivesOnPage.length === 0"
                                        @change="toggleSelectAll" 
                                        class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-gray-300 transition cursor-pointer disabled:opacity-40"
                                        title="Pilih semua insentif pending di halaman ini"
                                    />
                                </th>
                                <th scope="col" class="px-6 py-4">Karyawan &amp; Area</th>
                                <th scope="col" class="px-5 py-4">Tipe</th>
                                <th scope="col" class="px-5 py-4">Mode</th>
                                <th scope="col" class="px-5 py-4">Jumlah</th>
                                <th scope="col" class="px-6 py-4">Keterangan</th>
                                <th scope="col" class="px-5 py-4">Tanggal</th>
                                <th scope="col" class="px-5 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 font-medium">
                            <tr v-for="record in records.data" :key="record.id" :class="[selectedIds.includes(record.id) ? 'bg-emerald-50/50' : 'hover:bg-gray-50/70', 'transition-colors']">
                                <td v-if="canDisburse" class="px-4 py-4 text-center whitespace-nowrap">
                                    <input 
                                        v-if="record.record_type === 'Insentif' && (record.status === 'pending' || record.status === 'ready_to_disburse')"
                                        type="checkbox" 
                                        :value="record.id" 
                                        v-model="selectedIds"
                                        class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-gray-300 transition cursor-pointer"
                                    />
                                    <span v-else class="text-gray-300 text-xs">-</span>
                                </td>
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="font-bold text-gray-900 text-sm">{{ record.user_name }}</div>
                                    <div class="text-[11px] text-gray-500 flex items-center gap-1 mt-0.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                                            📍 {{ record.area_name || 'Semua Area' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <span :class="[record.record_type === 'Insentif' ? 'bg-indigo-50 text-indigo-700 border border-indigo-200' : 'bg-rose-50 text-rose-700 border border-rose-200', 'px-2.5 py-1 inline-flex text-xs leading-5 font-bold rounded-full']">
                                        {{ record.record_type }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <span :class="[record.mode === 'Auto' ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-teal-50 text-teal-700 border border-teal-200', 'px-2.5 py-1 inline-flex text-xs leading-5 font-semibold rounded-full']">
                                        {{ record.mode }}
                                    </span>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap font-mono font-bold text-sm">
                                    <span :class="record.record_type === 'Insentif' ? 'text-emerald-600' : 'text-rose-600'">
                                        {{ record.record_type === 'Insentif' ? '+' : '-' }}Rp {{ formatCurrency(record.amount) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <div class="text-xs text-gray-800 font-semibold leading-relaxed">{{ record.description }}</div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-xs text-gray-500 font-medium">
                                    <div class="font-bold text-gray-700">{{ formatDate(record.date) }}</div>
                                    <div v-if="record.disbursed_at && record.status === 'paid'" class="text-[11px] text-emerald-700 font-semibold mt-0.5 flex items-center gap-1">
                                        <svg class="w-3 h-3 text-emerald-600 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/></svg>
                                        <span>Cair: {{ formatDate(record.disbursed_at) }}</span>
                                    </div>
                                    <div v-if="record.record_type === 'Insentif'" class="mt-0.5">
                                        <span v-if="record.status === 'ready_to_disburse'" class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-orange-50 text-orange-800 border border-orange-300">
                                            ⚡ Siap Cair (Menunggu Validasi Finance)
                                        </span>
                                        <span v-else-if="record.is_cash_disbursed || record.payout_mode === 'immediate'" class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            ⚡ Sudah Cair (Kas Operasional)
                                        </span>
                                        <span v-else-if="record.payroll_id" class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                            💳 Slip Gaji
                                        </span>
                                        <span v-else-if="record.status === 'pending'" class="inline-flex items-center px-1.5 py-0.5 rounded text-[9.5px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                            💳 Gabung Gaji (Pending)
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-center text-xs font-medium">
                                    <div v-if="record.status === 'pending' || record.status === 'ready_to_disburse'" class="flex items-center justify-center gap-1.5">
                                        <button 
                                            v-if="record.record_type === 'Insentif' && canDisburse" 
                                            @click="disburseRecord(record)" 
                                            type="button" 
                                            :class="record.status === 'ready_to_disburse' ? 'bg-orange-600 hover:bg-orange-700 active:bg-orange-800' : 'bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800'"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 text-white font-bold rounded-lg text-[11px] shadow-xs transition-all cursor-pointer" 
                                            :title="record.status === 'ready_to_disburse' ? 'Validasi Finance & Cairkan ke Buku Kas' : 'Cairkan Insentif ke Kas Sekarang'"
                                        >
                                            <svg class="w-3.5 h-3.5 text-amber-300" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/></svg>
                                            <span>{{ record.status === 'ready_to_disburse' ? 'Validasi & Cairkan' : 'Cairkan' }}</span>
                                        </button>
                                        <button 
                                            v-if="canDeleteRecord(record)" 
                                            @click="deleteRecord(record)" 
                                            class="text-rose-500 hover:text-rose-700 p-1.5 hover:bg-rose-50 rounded-lg transition-colors cursor-pointer" 
                                            title="Hapus Data"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                                        </button>
                                        <span v-if="!(record.record_type === 'Insentif' && canDisburse) && !canDeleteRecord(record)" class="inline-flex items-center gap-1 text-[10px] font-bold text-amber-700 bg-amber-50 px-2.5 py-1 rounded-full border border-amber-200">
                                            Pending
                                        </span>
                                    </div>
                                    <div v-else class="flex flex-col items-center justify-center gap-0.5">
                                        <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-full border border-emerald-200">
                                            <svg class="w-3 h-3 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            {{ record.record_type === 'Potongan' ? 'Sudah Dipotong' : 'Sudah Cair' }}
                                        </span>
                                        <span v-if="record.disbursed_at" class="text-[10px] text-emerald-600 font-bold" :title="'Tanggal Cair: ' + formatDate(record.disbursed_at)">
                                            {{ formatDate(record.disbursed_at) }}
                                        </span>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="records.data.length === 0">
                                <td :colspan="canDisburse ? 8 : 7" class="px-6 py-12 text-center text-gray-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <svg class="w-12 h-12 text-gray-300 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"></path></svg>
                                        <span class="text-sm font-bold text-gray-700">Tidak Ada Data Ditemukan</span>
                                        <p class="text-xs text-gray-400 mt-1">Belum ada insentif atau potongan di filter periode ini.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div v-if="records.links && records.links.length > 3" class="bg-white px-4 py-3 border-t border-gray-100 sm:px-6 flex flex-col sm:flex-row gap-3 justify-between items-center">
                    <div>
                        <p class="text-xs sm:text-sm text-gray-700">
                            Menampilkan <span class="font-medium">{{ records.from }}</span> sampai <span class="font-medium">{{ records.to }}</span> dari <span class="font-medium">{{ records.total }}</span> data
                        </p>
                    </div>
                    <div class="overflow-x-auto max-w-full">
                        <nav class="relative z-0 inline-flex rounded-md shadow-sm -space-x-px" aria-label="Pagination">
                            <template v-for="(link, k) in records.links" :key="k">
                                <button v-if="link.url" @click.prevent="goToPage(link.url)" v-html="link.label"
                                    :class="[link.active ? 'z-10 bg-indigo-50 border-indigo-500 text-indigo-600' : 'bg-white border-gray-300 text-gray-500 hover:bg-gray-50', 'relative inline-flex items-center px-3 sm:px-4 py-2 border text-xs sm:text-sm font-medium cursor-pointer']">
                                </button>
                                <span v-else v-html="link.label" class="relative inline-flex items-center px-3 sm:px-4 py-2 border border-gray-300 bg-white text-xs sm:text-sm font-medium text-gray-300"></span>
                            </template>
                        </nav>
                    </div>
                </div>
            </div>

            <!-- Modal Tambah Manual -->
            <div v-if="showManualModal" class="fixed inset-0 z-[100] overflow-y-auto" aria-labelledby="modal-title" role="dialog" aria-modal="true">
                <div class="flex items-end justify-center min-h-screen pt-4 px-4 pb-20 text-center sm:block sm:p-0">
                    <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="showManualModal = false"></div>
                    <span class="hidden sm:inline-block sm:align-middle sm:h-screen" aria-hidden="true">&#8203;</span>
                    <div class="inline-block align-bottom bg-white rounded-3xl text-left overflow-hidden shadow-xl transform transition-all sm:my-8 sm:align-middle sm:max-w-md w-full border border-gray-100">
                        <div class="bg-gray-50/50 px-6 py-5 border-b border-gray-100 flex items-center justify-between">
                            <h3 class="text-lg leading-6 font-bold text-gray-900 flex items-center gap-2">
                                <span class="bg-indigo-100 text-indigo-600 p-1.5 rounded-lg">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6"></path></svg>
                                </span>
                                Tambah Insentif / Potongan
                            </h3>
                            <button @click="showManualModal = false" class="text-gray-400 hover:text-gray-500">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                            </button>
                        </div>
                        
                        <div class="px-6 py-5">
                            <form @submit.prevent="submitManual" class="space-y-4">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Jenis</label>
                                    <select v-model="manualForm.type" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-indigo-500 focus:border-indigo-500" required>
                                        <option v-if="canAddIncentive" value="incentive">Bonus / Insentif</option>
                                        <option v-if="canAddDeduction" value="deduction">Potongan</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Karyawan</label>
                                    <select v-model="manualForm.user_id" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-indigo-500 focus:border-indigo-500" required>
                                        <option value="" disabled>Pilih Karyawan</option>
                                        <option v-for="user in activeStaffUsers" :key="user.id" :value="user.id">
                                            {{ user.name }} {{ user.area ? `(${user.area.name})` : '' }}
                                        </option>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Tanggal</label>
                                    <input type="date" v-model="manualForm.date" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-indigo-500 focus:border-indigo-500" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Nominal (Rp)</label>
                                    <input type="number" v-model="manualForm.amount" min="1" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-indigo-500 focus:border-indigo-500 font-bold text-lg" placeholder="Contoh: 50000" required>
                                </div>
                                <div>
                                    <label class="block text-sm font-medium text-gray-700">Kategori / Keterangan</label>
                                    <input list="category-list-global" v-model="manualForm.description" @input="handleDescriptionChange" class="mt-1 block w-full border-gray-300 rounded-xl shadow-sm focus:ring-indigo-500 focus:border-indigo-500" placeholder="Pilih atau ketik keterangan..." required>
                                    <datalist id="category-list-global">
                                        <template v-if="manualForm.type === 'incentive'">
                                            <option v-for="cat in (payrollCategories || []).filter(c => c.type === 'incentive' && c.mode === 'manual')" :key="cat.id" :value="cat.name"></option>
                                        </template>
                                        <template v-else>
                                            <option v-for="cat in (payrollCategories || []).filter(c => c.type === 'deduction' && c.mode === 'manual')" :key="cat.id" :value="cat.name"></option>
                                        </template>
                                    </datalist>
                                </div>
                                
                                <div class="pt-4 flex justify-end gap-3">
                                    <button type="button" @click="showManualModal = false" class="bg-white py-2.5 px-5 border border-gray-300 rounded-xl shadow-sm text-sm font-bold text-gray-700 hover:bg-gray-50 transition-all">
                                        Batal
                                    </button>
                                    <button type="submit" :disabled="isSubmittingManual" class="bg-indigo-600 hover:bg-indigo-700 focus:ring-indigo-500 inline-flex justify-center py-2.5 px-5 border border-transparent shadow-sm text-sm font-bold rounded-xl text-white focus:outline-none focus:ring-2 focus:ring-offset-2 transition-all disabled:opacity-50 cursor-pointer">
                                        {{ isSubmittingManual ? 'Menyimpan...' : 'Simpan Data' }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, watch, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';
import { usePermission } from '@/Composables/usePermission';

const { can, hasRole } = usePermission();

const canDisburse = computed(() => {
    return hasRole(['admin', 'superadmin', 'hrd', 'finance']) || can('payroll_incentives_disburse');
});

const canAddIncentive = computed(() => can('payroll_incentives') || can('payroll_manage'));
const canAddDeduction = computed(() => can('payroll_deductions') || can('payroll_manage'));
const canDeleteRecord = (record) => {
    if (can('payroll_incentives_delete') || can('payroll_manage')) return true;
    return record?.record_type === 'Insentif' ? can('payroll_incentives') : can('payroll_deductions');
};

const getLocalTodayDate = () => {
    const now = new Date();
    const yyyy = now.getFullYear();
    const mm = String(now.getMonth() + 1).padStart(2, '0');
    const dd = String(now.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
};

const handleActionFlash = (responsePage, successTitle, fallbackText, onCleanSuccess = null) => {
    const flash = responsePage?.props?.flash || {};
    if (flash.error) {
        Swal.fire({
            icon: 'error',
            title: 'Aksi Ditolak',
            text: flash.error,
            confirmButtonColor: '#dc2626',
        });
        return;
    }
    if (flash.info) {
        Swal.fire({
            icon: 'info',
            title: 'Informasi',
            text: flash.info,
            confirmButtonColor: '#4f46e5',
        });
        return;
    }
    if (typeof onCleanSuccess === 'function') {
        onCleanSuccess();
    }
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: successTitle,
        text: flash.success || fallbackText,
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
    });
};

const props = defineProps({
    records: Object,
    kpi: Object,
    filters: Object,
    users: Array,
    payrollCategories: Array,
    availableCategories: Array,
    areas: Array,
    counts: Object,
});

const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const isCustomDateRange = ref(Boolean(props.filters?.start_date && props.filters?.end_date));

const filter = reactive({
    tab: props.filters?.tab || 'semua',
    month: Number(props.filters?.month) || new Date().getMonth() + 1,
    year: Number(props.filters?.year) || new Date().getFullYear(),
    area_id: props.filters?.area_id || '',
    user_id: props.filters?.user_id || '',
    type: props.filters?.type || '',
    mode: props.filters?.mode || '',
    status: props.filters?.status || '',
    category: props.filters?.category || '',
    start_date: props.filters?.start_date || '',
    end_date: props.filters?.end_date || '',
    search: props.filters?.search || '',
});

const isSyncingFilter = ref(false);

const activeStaffUsers = computed(() => {
    return (props.users || []).filter(u => u.is_active !== false);
});

const toggleDateRangeMode = () => {
    isCustomDateRange.value = !isCustomDateRange.value;
    if (!isCustomDateRange.value) {
        isSyncingFilter.value = true;
        filter.start_date = '';
        filter.end_date = '';
        isSyncingFilter.value = false;
        fetchData();
    }
};

const activeFilterChips = computed(() => {
    const chips = [];
    
    if (filter.user_id) {
        const u = (props.users || []).find(x => String(x.id) === String(filter.user_id));
        chips.push({ key: 'user_id', label: `Karyawan: ${u ? u.name : filter.user_id}` });
    }
    if (filter.area_id) {
        const a = (props.areas || []).find(x => String(x.id) === String(filter.area_id));
        chips.push({ key: 'area_id', label: `Area: ${a ? a.name : filter.area_id}` });
    }
    if (filter.type) {
        const typeLabel = filter.type === 'insentif' ? 'Insentif' : 'Potongan';
        chips.push({ key: 'type', label: `Tipe: ${typeLabel}` });
    }
    if (filter.mode) {
        const modeLabel = filter.mode === 'auto' ? 'Otomatis' : 'Manual';
        chips.push({ key: 'mode', label: `Mode: ${modeLabel}` });
    }
    if (filter.status) {
        const statusLabel = filter.status === 'ready_to_disburse'
            ? 'Siap Cair (Validasi Finance)'
            : (filter.status === 'pending' ? 'Belum Cair (Gaji)' : 'Sudah Cair');
        chips.push({ key: 'status', label: `Status: ${statusLabel}` });
    }
    if (filter.category) {
        const c = (props.availableCategories || []).find(x => x.id === filter.category);
        chips.push({ key: 'category', label: `Kategori: ${c ? c.name : filter.category}` });
    }
    if (isCustomDateRange.value && filter.start_date && filter.end_date) {
        chips.push({ key: 'dates', label: `Tgl: ${formatDate(filter.start_date)} - ${formatDate(filter.end_date)}` });
    }
    if (filter.search && filter.search.trim()) {
        chips.push({ key: 'search', label: `Cari: "${filter.search}"` });
    }
    
    return chips;
});

const removeChip = (key) => {
    isSyncingFilter.value = true;
    if (key === 'user_id') filter.user_id = '';
    if (key === 'area_id') filter.area_id = '';
    if (key === 'type') { filter.type = ''; if (['insentif', 'potongan'].includes(filter.tab)) filter.tab = 'semua'; }
    if (key === 'mode') { filter.mode = ''; if (['auto', 'manual'].includes(filter.tab)) filter.tab = 'semua'; }
    if (key === 'status') { filter.status = ''; if (['pending', 'ready_to_disburse', 'disbursed'].includes(filter.tab)) filter.tab = 'semua'; }
    if (key === 'category') filter.category = '';
    if (key === 'dates') {
        filter.start_date = '';
        filter.end_date = '';
        isCustomDateRange.value = false;
    }
    if (key === 'search') filter.search = '';
    isSyncingFilter.value = false;
    fetchData();
};

const showManualModal = ref(false);
const isSubmittingManual = ref(false);
const selectedIds = ref([]);

const pendingIncentivesOnPage = computed(() => {
    return (props.records?.data || []).filter(r => r.record_type === 'Insentif' && (r.status === 'pending' || r.status === 'ready_to_disburse'));
});

const isAllSelected = computed(() => {
    return pendingIncentivesOnPage.value.length > 0 && pendingIncentivesOnPage.value.every(r => selectedIds.value.includes(r.id));
});

const selectedTotalAmount = computed(() => {
    return (props.records?.data || [])
        .filter(r => selectedIds.value.includes(r.id))
        .reduce((sum, item) => sum + (Number(item.amount) || 0), 0);
});

const toggleSelectAll = () => {
    if (isAllSelected.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = pendingIncentivesOnPage.value.map(r => r.id);
    }
};

const openCreateModal = () => {
    manualForm.reset();
    manualForm.type = canAddIncentive.value ? 'incentive' : 'deduction';
    manualForm.user_id = '';
    const now = new Date();
    const isCurrentPeriod = (now.getMonth() + 1 === Number(filter.month) && now.getFullYear() === Number(filter.year));
    manualForm.date = isCurrentPeriod
        ? getLocalTodayDate()
        : `${filter.year}-${String(filter.month).padStart(2, '0')}-01`;
    showManualModal.value = true;
};

const manualForm = useForm({
    type: 'incentive',
    user_id: '',
    amount: '',
    description: '',
    date: getLocalTodayDate(),
});

const formatCurrency = (value) => {
    return new Intl.NumberFormat('id-ID').format(value || 0);
};

const formatDate = (dateString) => {
    if (!dateString) return '-';
    const str = String(dateString);
    const date = /^\d{4}-\d{2}-\d{2}$/.test(str) ? new Date(`${str}T00:00:00`) : new Date(str);
    if (Number.isNaN(date.getTime())) return str;
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit', month: 'short', year: 'numeric'
    }).format(date);
};

const hasActiveFilters = computed(() => {
    return Boolean(
        filter.area_id !== '' ||
        filter.user_id !== '' ||
        filter.type !== '' ||
        filter.mode !== '' ||
        filter.status !== '' ||
        filter.category !== '' ||
        (isCustomDateRange.value && (filter.start_date !== '' || filter.end_date !== '')) ||
        filter.search.trim() !== '' ||
        Number(filter.month) !== (new Date().getMonth() + 1) ||
        Number(filter.year) !== new Date().getFullYear() ||
        filter.tab !== 'semua'
    );
});

const resetFilters = () => {
    isSyncingFilter.value = true;
    filter.month = new Date().getMonth() + 1;
    filter.year = new Date().getFullYear();
    filter.area_id = '';
    filter.user_id = '';
    filter.type = '';
    filter.mode = '';
    filter.status = '';
    filter.category = '';
    filter.start_date = '';
    filter.end_date = '';
    filter.search = '';
    filter.tab = 'semua';
    isCustomDateRange.value = false;
    isSyncingFilter.value = false;
    fetchData();
};

const fetchData = () => {
    selectedIds.value = [];
    router.get(route('insentif-potongan.index'), { ...filter }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

// ── Auto-Filter Watchers ──
let debounceTimer = null;
const applyFilter = (immediate = false) => {
    if (isSyncingFilter.value) return;
    if (debounceTimer) clearTimeout(debounceTimer);
    if (immediate) {
        fetchData();
    } else {
        debounceTimer = setTimeout(() => {
            fetchData();
        }, 350);
    }
};

watch(() => filter.search, () => {
    if (isSyncingFilter.value) return;
    applyFilter(false); // debounced 350ms
});

watch([
    () => filter.month,
    () => filter.year,
    () => filter.area_id,
    () => filter.user_id,
    () => filter.category
], () => {
    if (isSyncingFilter.value) return;
    applyFilter(true);
});

watch([
    () => filter.type,
    () => filter.mode,
    () => filter.status
], ([newType, newMode, newStatus]) => {
    if (isSyncingFilter.value) return;
    const activeDims = [newType, newMode, newStatus].filter(Boolean);
    if (activeDims.length === 0) {
        filter.tab = 'semua';
    } else if (activeDims.length === 1) {
        filter.tab = activeDims[0];
    } else {
        filter.tab = 'semua';
    }
    applyFilter(true);
});

watch([() => filter.start_date, () => filter.end_date], ([newStart, newEnd]) => {
    if (isSyncingFilter.value) return;
    if (isCustomDateRange.value && newStart && newEnd) {
        applyFilter(true);
    }
});

const setTab = (tab) => {
    isSyncingFilter.value = true;
    filter.tab = tab;
    filter.type = '';
    filter.mode = '';
    filter.status = '';

    if (tab === 'insentif' || tab === 'potongan') {
        filter.type = tab;
    } else if (tab === 'auto' || tab === 'manual') {
        filter.mode = tab;
    } else if (tab === 'ready_to_disburse' || tab === 'pending' || tab === 'disbursed') {
        filter.status = tab;
    }
    isSyncingFilter.value = false;
    fetchData();
};

const goToPage = (url) => {
    if (!url) return;
    selectedIds.value = [];
    const urlObj = new URL(url, window.location.origin);
    const page = urlObj.searchParams.get('page');
    router.get(route('insentif-potongan.index'), { ...filter, page }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const deleteRecord = (record) => {
    const isAutoRecord = record.mode === 'Auto';
    const autoWarning = isAutoRecord
        ? `<div class="mt-2 p-2.5 bg-amber-50 border border-amber-200 rounded-xl text-[11px] text-amber-800 text-left"><b>Perhatian:</b> Ini adalah komponen <b>Otomatis</b>. Jika berasal dari potongan absensi, sinkronisasi payroll berikutnya dapat menghitungnya ulang kecuali data absensi/dispensasi sudah diperbarui.</div>`
        : '';

    Swal.fire({
        title: `Hapus ${record.record_type}?`,
        html: `<div class="text-xs text-slate-600">Apakah Anda yakin ingin menghapus ${record.record_type.toLowerCase()} untuk <b>${record.user_name}</b> sejumlah <b>Rp ${formatCurrency(record.amount)}</b>?${autoWarning}</div>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus Data',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b'
    }).then((res) => {
        if (res.isConfirmed) {
            router.delete(route('insentif-potongan.destroy'), {
                data: { id: record.id },
                preserveScroll: true,
                onSuccess: (page) => {
                    handleActionFlash(
                        page,
                        `${record.record_type} Dihapus!`,
                        `Data ${record.record_type.toLowerCase()} berhasil dihapus.`,
                        () => {
                            selectedIds.value = selectedIds.value.filter(id => id !== record.id);
                        }
                    );
                },
                onError: (err) => {
                    const msg = Object.values(err || {})[0] || 'Gagal menghapus data.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal',
                        text: msg,
                        confirmButtonColor: '#dc2626'
                    });
                }
            });
        }
    });
};

const disburseRecord = (record) => {
    if (record.status !== 'pending' && record.status !== 'ready_to_disburse') {
        Swal.fire({
            icon: 'warning',
            title: 'Sudah Dicairkan',
            text: 'Data insentif ini sudah dicairkan sebelumnya dan tidak dapat dicairkan ulang.',
            confirmButtonColor: '#059669'
        });
        return;
    }

    const todayDate = getLocalTodayDate();

    Swal.fire({
        title: 'Cairkan Insentif Sekarang?',
        html: `
            <div class="text-left text-xs text-slate-600 space-y-3 mt-2 font-sans">
                <p>Insentif ini akan langsung dicairkan ke <b>Buku Kas Umum</b> untuk staf:</p>
                <div class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-2xl">
                    <div class="font-extrabold text-slate-900 text-sm">${record.user_name}</div>
                    <div class="text-emerald-700 font-mono font-bold text-base mt-1">Rp ${formatCurrency(record.amount)}</div>
                    <div class="text-[11px] text-slate-600 mt-1">${record.description || 'Insentif Manual'}</div>
                    <div class="text-[10px] text-slate-400 mt-0.5">Tgl Insentif: ${formatDate(record.date)}</div>
                </div>
                
                <div class="bg-slate-50 p-3 rounded-xl border border-slate-200">
                    <label for="swal-disburse-date" class="block text-xs font-bold text-slate-700 mb-1 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Tanggal Pencairan Kas:
                    </label>
                    <input 
                        type="date" 
                        id="swal-disburse-date" 
                        value="${todayDate}" 
                        class="w-full text-xs font-bold px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white text-slate-800"
                        required
                    />
                    <p class="text-[10px] text-slate-400 mt-1">Pengeluaran kas otomatis dicatat pada tanggal ini.</p>
                </div>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: '⚡ Ya, Cairkan Sekarang',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
        focusConfirm: false,
        preConfirm: () => {
            const input = document.getElementById('swal-disburse-date');
            if (!input || !input.value) {
                Swal.showValidationMessage('Silakan tentukan tanggal pencairan!');
                return false;
            }
            return input.value;
        }
    }).then((res) => {
        if (res.isConfirmed && res.value) {
            const chosenDate = res.value;
            router.post(route('insentif-potongan.disburse'), {
                id: record.id,
                disburse_date: chosenDate,
            }, {
                preserveScroll: true,
                onSuccess: (page) => {
                    handleActionFlash(
                        page,
                        'Insentif Berhasil Dicairkan!',
                        `Insentif untuk ${record.user_name} berhasil dicairkan ke kas.`,
                        () => {
                            selectedIds.value = selectedIds.value.filter(id => id !== record.id);
                        }
                    );
                },
                onError: (err) => {
                    const msg = Object.values(err || {})[0] || 'Gagal memproses pencairan insentif.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Pencairan Gagal',
                        text: msg,
                        confirmButtonColor: '#dc2626'
                    });
                }
            });
        }
    });
};

const disburseSelected = () => {
    if (selectedIds.value.length === 0) return;
    const count = selectedIds.value.length;
    const totalFormatted = formatCurrency(selectedTotalAmount.value);
    const todayDate = getLocalTodayDate();

    Swal.fire({
        title: `Cairkan ${count} Insentif Terpilih?`,
        html: `
            <div class="text-left text-xs text-slate-600 space-y-3 mt-2 font-sans">
                <p>Anda akan mencairkan <b>${count} insentif terpilih</b> secara langsung ke <b>Buku Kas Umum</b>:</p>
                <div class="p-3.5 bg-emerald-50 border border-emerald-200 rounded-2xl">
                    <div class="text-xs font-bold text-emerald-800">Total Pengeluaran Kas:</div>
                    <div class="text-emerald-700 font-mono font-black text-lg mt-0.5">Rp ${totalFormatted}</div>
                    <div class="text-[11px] text-slate-600 mt-1">Jumlah Item: ${count} Insentif Pending</div>
                </div>

                <div class="bg-slate-50 p-3 rounded-xl border border-slate-200">
                    <label for="swal-disburse-date-bulk" class="block text-xs font-bold text-slate-700 mb-1 flex items-center gap-1.5">
                        <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Tanggal Pencairan Kas:
                    </label>
                    <input 
                        type="date" 
                        id="swal-disburse-date-bulk" 
                        value="${todayDate}" 
                        class="w-full text-xs font-bold px-3 py-2 border border-slate-300 rounded-lg focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 bg-white text-slate-800"
                        required
                    />
                    <p class="text-[10px] text-slate-400 mt-1">Pengeluaran kas otomatis dicatat pada tanggal ini untuk seluruh insentif terpilih.</p>
                </div>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: `⚡ Ya, Cairkan Semua (${count} Item)`,
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
        focusConfirm: false,
        preConfirm: () => {
            const input = document.getElementById('swal-disburse-date-bulk');
            if (!input || !input.value) {
                Swal.showValidationMessage('Silakan tentukan tanggal pencairan!');
                return false;
            }
            return input.value;
        }
    }).then((res) => {
        if (res.isConfirmed && res.value) {
            const chosenDate = res.value;
            router.post(route('insentif-potongan.disburse'), {
                ids: selectedIds.value,
                disburse_date: chosenDate,
            }, {
                preserveScroll: true,
                onSuccess: (page) => {
                    handleActionFlash(
                        page,
                        'Pencairan Massal Selesai!',
                        `${count} insentif berhasil dicairkan ke kas.`,
                        () => {
                            selectedIds.value = [];
                        }
                    );
                },
                onError: (err) => {
                    const msg = Object.values(err || {})[0] || 'Gagal memproses pencairan massal.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Pencairan Gagal',
                        text: msg,
                        confirmButtonColor: '#dc2626'
                    });
                }
            });
        }
    });
};

const handleDescriptionChange = () => {
    const category = (props.payrollCategories || []).find(c => c.name === manualForm.description && c.type === manualForm.type);
    if (category && category.default_amount > 0) {
        manualForm.amount = category.default_amount;
    }
};

const submitManual = () => {
    if (isSubmittingManual.value) return;
    const isInc = manualForm.type === 'incentive';
    const routeName = isInc ? 'payroll.incentive.store' : 'payroll.deduction.store';

    const payload = {
        amount: manualForm.amount,
        description: manualForm.description,
        incentive_date: manualForm.date,
        deduction_date: manualForm.date,
        date: manualForm.date,
    };

    isSubmittingManual.value = true;
    router.post(route(routeName, manualForm.user_id), payload, {
        preserveScroll: true,
        onFinish: () => {
            isSubmittingManual.value = false;
        },
        onSuccess: (page) => {
            handleActionFlash(
                page,
                'Data Berhasil Disimpan!',
                `${isInc ? 'Insentif' : 'Potongan'} manual berhasil ditambahkan.`,
                () => {
                    showManualModal.value = false;
                    manualForm.reset();
                    manualForm.user_id = '';
                }
            );
        },
        onError: (err) => {
            const msg = Object.values(err || {})[0] || 'Gagal menyimpan data manual.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: msg,
                confirmButtonColor: '#dc2626'
            });
        }
    });
};
</script>
