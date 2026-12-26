<template>
    <Head title="Loket Pembayaran Internet - Reseller" />

    <ClientAreaLayout>
        <div class="space-y-6 pb-12">
            <!-- Executive Loket Header -->
            <div class="relative overflow-hidden rounded-2xl bg-white dark:bg-slate-900/85 border border-slate-200/80 dark:border-slate-700/70 px-5 py-4 sm:px-6 sm:py-5 shadow-xs">
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-emerald-500 via-teal-500 to-indigo-500 opacity-85"></div>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Loket Pembayaran Resmi
                            </span>
                            <span v-if="is_master" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-gradient-to-r from-amber-500 to-yellow-500 text-slate-950 shadow-xs tracking-wide">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                MASTER BILLER
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                {{ reseller.outlet_name || reseller.customer?.name || $page.props.auth?.user?.name || 'Mitra Reseller' }}
                            </span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">
                            Loket Pembayaran Internet Pelanggan
                        </h1>
                        <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Terima pembayaran pelanggan, lunasi tagihan internet instan potong saldo modal, dan cetak struk resmi.
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <Link href="/client-area/dashboard" class="px-4 py-2.5 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/80 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap">
                            <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                            <span>Dashboard</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 4 Executive Fintech KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                <!-- 1. Sisa Saldo Dompet Modal -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md hover:border-blue-300 dark:hover:border-blue-500/50 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-sky-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sisa Saldo Modal</span>
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-baseline gap-1 min-w-0">
                                <span class="text-xs font-bold text-slate-400">Rp</span>
                                <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums truncate">{{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <button @click="openTopUpModal()" class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-[11px] font-bold shadow-xs transition active:scale-95 cursor-pointer flex items-center gap-1 shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Isi Saldo
                            </button>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                        Saldo aktif loket pembayaran
                    </p>
                </div>

                <!-- 2. Total Transaksi Loket -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md hover:border-indigo-300 dark:hover:border-indigo-500/50 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-purple-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Transaksi</span>
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center border border-indigo-100 dark:border-indigo-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums">{{ totalTransactionsCount || 0 }}</span>
                            <span class="text-[11px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 px-2 py-0.5 rounded-md border border-indigo-200/70 dark:border-indigo-500/30">Tagihan</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500 shrink-0"></span>
                        Pelanggan sukses dibayar
                    </p>
                </div>

                <!-- 3. Perputaran Uang Loket -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md hover:border-purple-300 dark:hover:border-purple-500/50 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-500 via-fuchsia-500 to-pink-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Perputaran Uang</span>
                            <div class="w-10 h-10 rounded-xl bg-purple-50 dark:bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center border border-purple-100 dark:border-purple-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-1">
                            <span class="text-xs font-bold text-slate-400">Rp</span>
                            <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums">{{ Number(totalTransactionsAmount || 0).toLocaleString('id-ID') }}</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-purple-500 shrink-0"></span>
                        Total tagihan terbayar
                    </p>
                </div>

                <!-- 4. Keuntungan Tunai Loket & Fee Mitra -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-emerald-200/80 dark:border-emerald-500/35 p-5 shadow-xs hover:shadow-md hover:border-emerald-400/60 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-400 to-cyan-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Keuntungan &amp; Fee Mitra</span>
                            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-1">
                            <span class="text-xs font-bold text-slate-400">Rp</span>
                            <span class="text-xl sm:text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight tabular-nums">{{ Number((total_fee_profit || 0) + ((totalTransactionsCount || 0) * effectiveAdminFee)).toLocaleString('id-ID') }}</span>
                        </div>
                    </div>
                    <p class="text-[11px] text-emerald-700 dark:text-emerald-300/90 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5 font-medium">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 shrink-0"></span>
                        <span v-if="effectiveAdminFee > 0">
                            Fee Paket: Rp {{ Number(total_fee_profit || 0).toLocaleString('id-ID') }} + Admin (Rp {{ Number(effectiveAdminFee).toLocaleString('id-ID') }}/trx)
                        </span>
                        <span v-else>
                            Dipotong langsung dari harga paket (Rp 0 admin ke pelanggan)
                        </span>
                    </p>
                </div>
            </div>

            <!-- Box Pencarian Pelanggan & Loket Kasir -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl sm:rounded-3xl border border-slate-200/80 dark:border-slate-700/70 shadow-xs p-5 sm:p-7 space-y-6">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-500"></div>
                <div class="flex items-start gap-3">
                    <div class="w-9 h-9 rounded-xl bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-extrabold text-sm border border-indigo-100 dark:border-indigo-500/30 shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <div>
                        <h2 class="text-[15px] sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Cari Data Pelanggan Internet</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Ketik ID Pelanggan (contoh: CUS-000001), Nama Pelanggan, atau Nomor WhatsApp pelanggan yang ingin membayar.
                        </p>
                    </div>
                </div>

                <!-- Input Search -->
                <div class="relative max-w-2xl">
                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-slate-400">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input 
                        v-model="searchQuery" 
                        @input="handleSearchInput" 
                        type="text" 
                        placeholder="Ketik No. Pelanggan, Nama, atau No. WhatsApp..." 
                        class="w-full pl-11 pr-24 py-3.5 bg-slate-50/80 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700 rounded-2xl text-sm font-semibold text-slate-900 dark:text-white placeholder-slate-400 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition shadow-2xs"
                    />
                    <div class="absolute inset-y-0 right-0 flex items-center pr-2">
                        <button 
                            v-if="searchQuery" 
                            @click="clearSearch" 
                            type="button" 
                            class="px-2.5 py-1.5 text-xs font-semibold text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 rounded-lg mr-1 cursor-pointer"
                        >
                            Bersihkan
                        </button>
                        <span v-if="isSearching" class="pr-3 flex items-center">
                            <svg class="animate-spin h-5 w-5 text-indigo-600 dark:text-indigo-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        </span>
                    </div>
                </div>

                <!-- Hasil Pencarian Pelanggan -->
                <div v-if="searchResults.length > 0" class="space-y-4 pt-2">
                    <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Hasil Pencarian ({{ searchResults.length }} Pelanggan Ditemukan)</h3>
                    
                    <div class="grid grid-cols-1 gap-4">
                        <div 
                            v-for="cust in searchResults" 
                            :key="cust.id" 
                            class="border rounded-2xl p-5 transition-all space-y-4"
                            :class="selectedCustomer?.id === cust.id ? 'border-indigo-500 bg-indigo-50/20 dark:bg-indigo-500/10 ring-2 ring-indigo-500/20' : 'border-slate-200/80 dark:border-slate-700/80 bg-slate-50/40 dark:bg-slate-800/40 hover:border-indigo-300 dark:hover:border-indigo-500/40'"
                        >
                            <!-- Info Pelanggan Header -->
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200/70 dark:border-slate-700/70">
                                <div class="flex items-start gap-3.5">
                                    <!-- Foto KTP Thumbnail / Avatar -->
                                    <div v-if="cust.identity_photo_url" class="relative group shrink-0">
                                        <img 
                                            :src="cust.identity_photo_url" 
                                            alt="Foto KTP" 
                                            @click="openPhotoPreview(cust.identity_photo_url, cust.name + ' (' + cust.customer_code + ')')"
                                            class="w-16 h-12 sm:w-20 sm:h-14 object-cover rounded-xl border-2 border-indigo-200 dark:border-indigo-500/40 shadow-sm cursor-pointer transition transform group-hover:scale-105 group-hover:border-indigo-500 bg-slate-100 dark:bg-slate-800"
                                            title="Klik untuk memperbesar Foto KTP"
                                        />
                                        <div 
                                            @click="openPhotoPreview(cust.identity_photo_url, cust.name + ' (' + cust.customer_code + ')')"
                                            class="absolute -bottom-1 -right-1 bg-indigo-600 hover:bg-indigo-700 text-white p-1 rounded-full shadow cursor-pointer"
                                            title="Perbesar KTP"
                                        >
                                            <svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0zM10 7v6m3-3H7"/></svg>
                                        </div>
                                    </div>
                                    <div v-else class="w-12 h-12 rounded-xl bg-gradient-to-br from-indigo-500 to-violet-600 text-white font-extrabold text-base flex items-center justify-center shrink-0 shadow-sm">
                                        {{ (cust.name || 'P').charAt(0).toUpperCase() }}
                                    </div>

                                    <div class="space-y-1">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <h4 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white">{{ cust.name }}</h4>
                                            <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700">{{ cust.customer_code }}</span>
                                            
                                            <!-- BADGE WILAYAH / AREA -->
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 dark:bg-blue-500/15 text-blue-700 dark:text-blue-300 border border-blue-200/70 dark:border-blue-500/30">
                                                <svg class="w-3.5 h-3.5 text-blue-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                                <span>{{ cust.area || 'Pusat' }}</span>
                                            </span>

                                            <!-- Status Layanan -->
                                            <span v-if="cust.status === 'active'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                Layanan Aktif
                                            </span>
                                            <span v-else-if="cust.status === 'suspended'" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30">
                                                <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                                Terisolir (Otomatis Aktif jika Dibayar)
                                            </span>
                                            <span v-else class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                                {{ cust.status }}
                                            </span>

                                            <!-- Tombol Preview KTP -->
                                            <button 
                                                v-if="cust.identity_photo_url" 
                                                @click="openPhotoPreview(cust.identity_photo_url, cust.name + ' (' + cust.customer_code + ')')"
                                                type="button"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 dark:bg-indigo-500/15 hover:bg-indigo-100 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition cursor-pointer"
                                            >
                                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <span>Foto KTP</span>
                                            </button>
                                            <span v-else class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 dark:bg-slate-800 text-slate-400 border border-slate-200/70 dark:border-slate-700">
                                                Belum Ada KTP
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-3 text-xs text-slate-500 dark:text-slate-400 flex-wrap">
                                            <span>Paket: <strong class="text-indigo-600 dark:text-indigo-400">{{ cust.package_name }}</strong> (Rp {{ Number(cust.package_price).toLocaleString('id-ID') }})</span>
                                            <span v-if="cust.phone">• WA: <strong class="text-slate-700 dark:text-slate-200 tabular-nums">{{ cust.phone }}</strong></span>
                                            <span v-if="cust.address">• {{ cust.address }}</span>
                                        </div>
                                    </div>
                                </div>

                                <div class="text-left sm:text-right shrink-0 bg-slate-100/70 dark:bg-slate-800/70 sm:bg-transparent sm:dark:bg-transparent p-3 sm:p-0 rounded-xl">
                                    <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-400 block">Total Tagihan Tertunggak</span>
                                    <span class="text-xl sm:text-2xl font-extrabold font-mono tabular-nums" :class="cust.total_unpaid > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                                        Rp {{ Number(cust.total_unpaid || 0).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                            </div>

                            <!-- Daftar Invoice Pelanggan -->
                            <div v-if="cust.unpaid_invoices.length > 0" class="space-y-3">
                                <span class="text-xs font-bold text-slate-700 dark:text-slate-200 block">Pilih Tagihan yang Ingin Dibayarkan Pelanggan:</span>
                                
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div 
                                        v-for="inv in cust.unpaid_invoices" 
                                        :key="inv.id" 
                                        class="p-4 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-700/80 flex flex-col justify-between gap-3 hover:border-indigo-300 dark:hover:border-indigo-500/40 hover:shadow-xs transition"
                                    >
                                        <div>
                                            <div class="flex items-center justify-between gap-2 mb-1">
                                                <span class="font-mono font-bold text-sm text-slate-900 dark:text-white">{{ inv.invoice_number }}</span>
                                                <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-md bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300">
                                                    {{ inv.status }}
                                                </span>
                                            </div>
                                            <div class="text-xs text-slate-600 dark:text-slate-300 space-y-0.5">
                                                <div>Periode: <strong>{{ inv.period_label || (inv.period_month + '/' + inv.period_year) }}</strong></div>
                                                <div>Jatuh Tempo: <span class="text-rose-600 dark:text-rose-400 font-semibold">{{ inv.due_date }}</span></div>
                                                <div v-if="inv.notes" class="text-[11px] text-slate-400 italic">{{ inv.notes }}</div>
                                            </div>
                                        </div>

                                        <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                            <div>
                                                <div class="flex items-center gap-2">
                                                    <span class="text-[10px] uppercase font-bold text-slate-400 block">Nominal Tagihan:</span>
                                                    <span class="text-sm font-extrabold text-rose-600 dark:text-rose-400 font-mono tabular-nums">
                                                        Rp {{ Number(inv.remaining).toLocaleString('id-ID') }}
                                                    </span>
                                                </div>
                                                <div v-if="inv.fee_reseller > 0" class="flex flex-wrap items-center gap-2 mt-1">
                                                    <span class="px-2 py-0.5 rounded-md bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 text-[10px] font-extrabold border border-emerald-200/80 dark:border-emerald-500/30">
                                                        Fee Mitra: +Rp {{ Number(inv.fee_reseller).toLocaleString('id-ID') }}
                                                    </span>
                                                    <span class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                                        Modal: <strong class="text-indigo-600 dark:text-indigo-400 font-mono font-extrabold tabular-nums">Rp {{ Number(inv.modal_cost).toLocaleString('id-ID') }}</strong>
                                                    </span>
                                                </div>
                                            </div>

                                            <!-- Tombol Bayar Potong Saldo -->
                                            <button 
                                                @click="confirmPayInvoice(cust, inv)"
                                                :disabled="payingInvoiceId === inv.id || reseller.balance < (inv.modal_cost !== undefined ? inv.modal_cost : inv.remaining)"
                                                class="px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-1.5 shadow-sm cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap self-end sm:self-auto"
                                                :class="reseller.balance >= (inv.modal_cost !== undefined ? inv.modal_cost : inv.remaining) ? 'bg-emerald-600 hover:bg-emerald-500 active:scale-95 text-white shadow-emerald-500/20' : 'bg-slate-200 dark:bg-slate-800 text-slate-500'"
                                                :title="reseller.balance < (inv.modal_cost !== undefined ? inv.modal_cost : inv.remaining) ? 'Saldo Anda kurang untuk bayar modal tagihan ini' : 'Bayar via Saldo Dompet Reseller'"
                                            >
                                                <svg v-if="payingInvoiceId === inv.id" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span>{{ reseller.balance >= (inv.modal_cost !== undefined ? inv.modal_cost : inv.remaining) ? 'Bayar Potong Saldo' : 'Saldo Kurang' }}</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div v-else class="p-4 bg-emerald-50 dark:bg-emerald-500/10 rounded-xl border border-emerald-200/80 dark:border-emerald-500/30 text-xs text-emerald-800 dark:text-emerald-300 flex items-center gap-2">
                                <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                <span>Pelanggan ini <strong>tidak memiliki tagihan internet yang tertunggak</strong>. Semua tagihan telah lunas.</span>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div v-else-if="searchQuery && !isSearching" class="p-8 text-center bg-slate-50 dark:bg-slate-800/50 rounded-2xl border border-dashed border-slate-200 dark:border-slate-700">
                    <svg class="w-10 h-10 text-slate-300 dark:text-slate-600 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Pelanggan tidak ditemukan</p>
                    <p class="text-xs text-slate-400 mt-0.5">Pastikan nomor ID pelanggan, nama, atau nomor WhatsApp yang Anda masukkan sudah benar.</p>
                </div>
            </div>

            <!-- Tabel Riwayat Pembayaran Loket yang Diproses -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl sm:rounded-3xl border border-slate-200/80 dark:border-slate-700/70 shadow-xs flex flex-col">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-indigo-500 to-violet-500"></div>
                <div class="p-5 sm:p-6 border-b border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                    <div>
                        <h2 class="text-[15px] sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Riwayat Pembayaran di Loket Anda</h2>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar tagihan internet pelanggan yang telah sukses dibayarkan melalui loket reseller Anda.</p>
                    </div>
                </div>

                <div class="overflow-x-auto flex-1">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-left text-sm">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/60">
                            <tr>
                                <th class="px-5 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Waktu &amp; No. Ref</th>
                                <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pelanggan</th>
                                <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Faktur Tagihan</th>
                                <th class="px-4 py-3.5 text-right text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nominal Tagihan</th>
                                <th class="px-4 py-3.5 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                                <th class="px-5 py-3.5 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Struk Sah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900 text-xs">
                            <tr v-for="pay in recentPayments.data" :key="pay.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors">
                                <!-- Waktu & Ref -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 dark:text-white font-mono text-xs">{{ pay.reference_number || ('PAY-' + pay.id) }}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        {{ (pay.created_at || pay.payment_date) ? new Date(pay.created_at || pay.payment_date).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-' }}
                                    </div>
                                </td>

                                <!-- Pelanggan -->
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 dark:text-white">{{ pay.customer?.name || '-' }}</div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono flex items-center gap-1.5 mt-0.5">
                                        <span>{{ pay.customer?.customer_code || '-' }}</span>
                                        <span class="text-slate-300 dark:text-slate-600">•</span>
                                        <span class="text-blue-600 dark:text-blue-400 font-sans font-semibold">{{ pay.customer?.areaModel?.name || pay.customer?.area || '-' }}</span>
                                    </div>
                                </td>

                                <!-- Faktur Tagihan -->
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <div class="font-mono font-bold text-indigo-600 dark:text-indigo-400">{{ pay.invoice?.invoice_number || '-' }}</div>
                                    <div class="text-[11px] text-slate-400">Periode: {{ pay.invoice?.period_month }}/{{ pay.invoice?.period_year }}</div>
                                </td>

                                <!-- Nominal Tagihan -->
                                <td class="px-4 py-4 whitespace-nowrap text-right font-extrabold text-slate-900 dark:text-white font-mono text-sm tabular-nums">
                                    Rp {{ Number(pay.amount || 0).toLocaleString('id-ID') }}
                                </td>

                                <!-- Status -->
                                <td class="px-4 py-4 whitespace-nowrap text-center">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Lunas Terpotong
                                    </span>
                                </td>

                                <!-- Aksi Cetak Struk -->
                                <td class="px-5 py-4 whitespace-nowrap text-center">
                                    <button 
                                        @click="openReceiptFromPayment(pay)" 
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/70 dark:border-slate-700 rounded-xl font-bold text-xs transition cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        <span>Lihat Struk</span>
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="!recentPayments.data || recentPayments.data.length === 0">
                                <td colspan="6" class="px-6 py-12 text-center text-slate-400">
                                    Belum ada transaksi pembayaran pelanggan yang diproses lewat loket ini.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="recentPayments.links && recentPayments.links.length > 3" class="px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex flex-wrap gap-1.5 justify-center sm:justify-start">
                        <template v-for="(link, p) in recentPayments.links" :key="p">
                            <div v-if="link.url === null" class="px-3 py-1.5 text-xs font-medium text-slate-300 dark:text-slate-600 border border-slate-100 dark:border-slate-800 rounded-lg bg-slate-50 dark:bg-slate-800/50" v-html="link.label" />
                            <Link v-else :href="link.url" class="px-3 py-1.5 text-xs font-semibold border rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-500/20 focus:border-indigo-500 focus:text-indigo-600 transition-colors shadow-2xs" :class="{ 'bg-indigo-600 border-indigo-600 text-white hover:bg-indigo-700': link.active, 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800/80': !link.active }" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </div>

        </div>

        <!-- MODAL STRUK PEMBAYARAN RESMI (THERMAL RECEIPT) -->
        <Teleport to="body">
            <div v-if="activeReceipt" class="fixed inset-0 z-[120] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-gray-900/70 backdrop-blur-sm" @click="activeReceipt = null"></div>
                
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-md overflow-hidden animate-fade-in-up flex flex-col max-h-[90vh]">
                    
                    <!-- Header Modal Struk -->
                    <div class="p-4 sm:p-5 border-b border-gray-100 flex items-center justify-between bg-slate-50 no-print">
                        <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                            <span class="text-xs font-bold uppercase tracking-wider text-gray-700">Bukti Pembayaran Sah</span>
                        </div>
                        <button @click="activeReceipt = null" class="text-gray-400 hover:text-gray-600 p-1 rounded-lg cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Area Kertas Struk (Thermal Format) -->
                    <div id="receipt-paper" class="p-6 bg-white overflow-y-auto space-y-4 font-mono text-xs text-gray-900 flex-1">
                        <!-- Logo & Kop Loket -->
                        <div class="text-center space-y-1 pb-3 border-b-2 border-dashed border-gray-300">
                            <div class="text-base font-black tracking-wider uppercase">{{ companyDisplayName }}</div>
                            <div class="text-[11px] text-gray-600 font-sans">Layanan Internet Cepat &amp; Stabil</div>
                            <div class="text-[10px] text-gray-500">Loket Mitra: <strong class="text-gray-800">{{ activeReceipt.reseller_name }}</strong></div>
                        </div>

                        <!-- Data Transaksi -->
                        <div class="space-y-1 text-[11px] pb-3 border-b border-dashed border-gray-300">
                            <div class="flex justify-between">
                                <span class="text-gray-500">No. Ref:</span>
                                <span class="font-bold">{{ activeReceipt.reference_number }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Waktu:</span>
                                <span>{{ activeReceipt.payment_date }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">No. Faktur:</span>
                                <span class="font-bold">{{ activeReceipt.invoice_number }}</span>
                            </div>
                        </div>

                        <!-- Data Pelanggan -->
                        <div class="space-y-1 text-[11px] pb-3 border-b border-dashed border-gray-300">
                            <div class="flex justify-between">
                                <span class="text-gray-500">ID Pelanggan:</span>
                                <span class="font-bold">{{ activeReceipt.customer_code }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Nama:</span>
                                <span class="font-bold uppercase">{{ activeReceipt.customer_name }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Wilayah/Area:</span>
                                <span class="font-bold">{{ activeReceipt.customer_area || '-' }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Paket:</span>
                                <span>{{ activeReceipt.package_name }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-500">Periode:</span>
                                <span>{{ activeReceipt.period }}</span>
                            </div>
                        </div>

                        <!-- Rincian Biaya -->
                        <div class="space-y-1 text-[11px] pb-3 border-b-2 border-dashed border-gray-300">
                            <div class="flex justify-between">
                                <span class="text-gray-500">Tagihan Internet:</span>
                                <span>Rp {{ Number(activeReceipt.amount).toLocaleString('id-ID') }}</span>
                            </div>
                            <div v-if="Number(activeReceipt.admin_fee ?? effectiveAdminFee) > 0" class="flex justify-between">
                                <span class="text-gray-500">Biaya Admin Loket:</span>
                                <span>Rp {{ Number(activeReceipt.admin_fee ?? effectiveAdminFee).toLocaleString('id-ID') }}</span>
                            </div>
                            <div class="flex justify-between text-sm font-black pt-1 border-t border-gray-200">
                                <span>TOTAL TUNAI:</span>
                                <span>Rp {{ Number(activeReceipt.total_collected ?? (Number(activeReceipt.amount || 0) + Number(activeReceipt.admin_fee ?? effectiveAdminFee))).toLocaleString('id-ID') }}</span>
                            </div>
                        </div>

                        <!-- Status Lunas Footer -->
                        <div class="text-center pt-2 space-y-1">
                            <div class="inline-block px-3 py-1 bg-emerald-100 text-emerald-800 font-black rounded text-xs uppercase tracking-widest border border-emerald-300">
                                *** LUNAS ***
                            </div>
                            <p class="text-[10px] text-gray-500 font-sans mt-2">
                                Terima kasih atas pembayaran Anda.<br/>Simpan struk ini sebagai bukti pembayaran sah.
                            </p>
                        </div>
                    </div>

                    <!-- Footer Action Modal -->
                    <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-2 no-print">
                        <button 
                            @click="printReceipt" 
                            type="button" 
                            class="flex-1 py-2.5 px-4 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer shadow-sm"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            <span>Cetak Struk</span>
                        </button>

                        <button 
                            @click="shareViaWhatsApp" 
                            type="button" 
                            class="flex-1 py-2.5 px-4 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5 cursor-pointer shadow-sm"
                        >
                            <svg class="w-4 h-4 fill-current" viewBox="0 0 24 24"><path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.969.587 1.961.954 2.795.955 3.179 0 5.767-2.587 5.768-5.766.001-3.18-2.585-5.766-5.767-5.766zm3.374 8.214c-.14.394-.813.738-1.121.785-.29.044-.658.077-1.077-.058-.261-.084-.596-.197-1.026-.385-1.815-.796-3.003-2.628-3.094-2.75-.091-.122-.74-1.002-.74-1.912 0-.91.477-1.357.646-1.543.17-.186.371-.233.495-.233.123 0 .248.001.356.006.113.006.265-.043.414.316.155.372.527 1.284.573 1.377.046.093.078.201.016.324-.063.124-.094.201-.186.309-.093.109-.196.243-.28.327-.094.093-.191.194-.082.381.109.186.484.798 1.037 1.291.713.636 1.314.833 1.5.926.186.093.295.078.403-.047.109-.124.465-.543.589-.729.124-.186.248-.155.418-.093.17.062 1.085.512 1.271.605.186.093.309.14.356.217.047.077.047.45-.093.844zM12 2C6.477 2 2 6.477 2 12c0 1.891.524 3.662 1.433 5.178L2 22l4.981-1.306C8.423 21.536 10.155 22 12 22c5.523 0 10-4.477 10-10S17.523 2 12 2zm0 18c-1.634 0-3.167-.487-4.449-1.323l-.319-.209-2.969.779.792-2.898-.222-.353C3.91 14.73 3.4 13.411 3.4 12c0-4.743 3.857-8.6 8.6-8.6 4.743 0 8.6 3.857 8.6 8.6 0 4.743-3.857 8.6-8.6 8.6z"/></svg>
                            <span>Kirim WA</span>
                        </button>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Modal Top Up Saldo Mandiri Reseller -->
        <Teleport to="body">
            <div v-if="showTopUpModal" class="fixed inset-0 z-[130] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showTopUpModal = false"></div>
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10 border border-gray-100">
                    <div class="p-5 sm:p-6 border-b border-gray-100 bg-gradient-to-r from-blue-50/80 via-indigo-50/50 to-white flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-blue-600 text-white flex items-center justify-center shadow-md shadow-blue-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Isi Saldo Dompet Modal</h3>
                                <p class="text-xs text-gray-500">Top up instan otomatis via QRIS &amp; Virtual Account</p>
                            </div>
                        </div>
                        <button @click="showTopUpModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitTopUp" class="flex flex-col flex-1 overflow-hidden min-h-0">
                        <!-- Scrollable Body Content -->
                        <div class="p-5 sm:p-6 space-y-4 sm:space-y-5 overflow-y-auto flex-1">
                            <!-- Saldo Saat Ini -->
                            <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-2xl flex items-center justify-between">
                                <span class="text-xs font-semibold text-gray-500">Saldo Dompet Saat Ini</span>
                                <span class="text-sm font-black text-gray-900 font-mono">Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>

                            <!-- Pilihan Nominal Cepat -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Pilih Nominal Cepat</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <button 
                                        v-for="amt in presetAmounts" 
                                        :key="amt"
                                        type="button"
                                        @click="topUpForm.amount = amt"
                                        :class="topUpForm.amount == amt ? 'bg-blue-600 text-white border-blue-600 ring-2 ring-blue-500/30' : 'bg-white text-gray-700 border-gray-200 hover:border-blue-300 hover:bg-blue-50/50'"
                                        class="py-2.5 px-3 rounded-xl border text-xs font-black transition cursor-pointer text-center"
                                    >
                                        {{ formatPresetLabel(amt) }}
                                    </button>
                                </div>
                            </div>

                            <!-- Atau Masukkan Nominal Sendiri (Dengan Proteksi Tolak di Bawah 2.000.000) -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700">Atau Masukkan Nominal Sendiri</label>
                                    <span class="text-[11px] font-bold" :class="isAmountBelowMin ? 'text-rose-600 font-extrabold' : 'text-gray-400'">
                                        Min: Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div class="relative rounded-2xl">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 font-black text-sm" :class="isAmountBelowMin ? 'text-rose-600' : 'text-gray-500'">
                                        Rp
                                    </div>
                                    <input 
                                        v-model.number="topUpForm.amount" 
                                        type="number" 
                                        :min="effectiveMinDeposit" 
                                        :max="effectiveMaxDeposit" 
                                        step="5000"
                                        required
                                        :placeholder="effectiveMinDeposit.toString()"
                                        class="w-full text-base font-extrabold rounded-2xl block pl-11 pr-4 py-3 shadow-xs transition" 
                                        :class="isAmountBelowMin 
                                            ? 'bg-rose-50/60 border-2 border-rose-500 text-rose-950 ring-2 ring-rose-400/30 focus:border-rose-600 focus:ring-rose-500' 
                                            : 'bg-gray-50/70 border border-gray-300 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:bg-white'"
                                    />
                                </div>

                                <!-- Pesan Peringatan Nyata Tolak Nominal di Bawah Batas Minimum -->
                                <div v-if="isAmountBelowMin" class="mt-2.5 p-3.5 bg-rose-50 border border-rose-200/90 rounded-2xl flex items-start gap-3 text-xs text-rose-900 animate-fade-in shadow-2xs">
                                    <div class="w-6 h-6 rounded-lg bg-rose-600 text-white flex items-center justify-center font-black text-xs shrink-0 shadow-xs">
                                        ✕
                                    </div>
                                    <div class="flex-1">
                                        <div class="flex items-center justify-between flex-wrap gap-1">
                                            <strong class="font-black text-rose-950">Nominal Ditolak (Kurang dari Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }})</strong>
                                            <button 
                                                type="button" 
                                                @click="topUpForm.amount = effectiveMinDeposit" 
                                                class="px-2 py-0.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-black text-[10px] shadow-2xs cursor-pointer transition active:scale-95"
                                            >
                                                Pasang Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}
                                            </button>
                                        </div>
                                        <p class="text-[11px] text-rose-800 mt-1 leading-snug">
                                            Sistem menolak pengisian di bawah batas minimum. Syarat minimal pengisian saldo modal untuk <strong>{{ partnerDisplayLabel }}</strong> adalah <strong>Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>.
                                        </p>
                                    </div>
                                </div>
                                <span v-else class="text-[11px] text-gray-500 mt-1 block">
                                    Minimal pengisian saldo ({{ partnerDisplayLabel }}): <strong class="text-gray-800">Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>
                                </span>
                            </div>

                            <!-- Metode Pembayaran -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Metode Pembayaran</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <label 
                                        v-for="ch in paymentChannels" 
                                        :key="ch.id"
                                        :class="topUpForm.channel === ch.id ? 'border-blue-600 bg-blue-50/60 ring-2 ring-blue-500/30' : 'border-gray-200 bg-white hover:border-gray-300'"
                                        class="p-3 rounded-xl border flex items-center gap-2.5 cursor-pointer transition"
                                    >
                                        <input 
                                            type="radio" 
                                            v-model="topUpForm.channel" 
                                            :value="ch.id" 
                                            class="text-blue-600 focus:ring-blue-500 h-4 w-4 border-gray-300"
                                        />
                                        <div>
                                            <div class="text-xs font-bold text-gray-900">{{ ch.name }}</div>
                                            <div class="text-[10px] text-gray-500">{{ ch.desc }}</div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- PANDUAN PENGISIAN, SYARAT & KETENTUAN LENGKAP -->
                            <div class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/70 via-sky-50/40 to-blue-50/50 overflow-hidden shadow-2xs">
                                <button
                                    type="button"
                                    @click="showGuideAccordion = !showGuideAccordion"
                                    class="w-full px-4 py-3 flex items-center justify-between text-left text-xs font-black text-indigo-950 hover:bg-indigo-100/40 transition cursor-pointer"
                                >
                                    <span class="flex items-center gap-2">
                                        <span class="p-1 rounded-lg bg-indigo-600 text-white text-[10px]">📘</span>
                                        <span>Panduan Pengisian, Syarat &amp; Ketentuan Lengkap</span>
                                    </span>
                                    <span class="flex items-center gap-1 text-[11px] text-indigo-600 font-bold">
                                        <span>{{ showGuideAccordion ? 'Tutup' : 'Lihat S&amp;K' }}</span>
                                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="showGuideAccordion ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </span>
                                </button>

                                <div v-show="showGuideAccordion" class="px-4 pb-4 pt-1 text-xs text-slate-700 space-y-3.5 border-t border-indigo-100/80 animate-fade-in">
                                    <!-- 1. Ketentuan Minimal Saldo Modal -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>1.</span>
                                            <span>Ketentuan Minimal Saldo Modal:</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1 text-[11px]">
                                            <div v-for="pt in partnerTypesList" :key="pt.type" class="p-2.5 rounded-xl bg-white border shadow-2xs" :class="pt.type === activePartnerType ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-indigo-100'">
                                                <div class="font-bold text-slate-800 flex items-center justify-between gap-1">
                                                    <span class="truncate">{{ pt.label }}</span>
                                                    <span v-if="pt.type === activePartnerType" class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[9px] font-black uppercase shrink-0">Akun Anda</span>
                                                </div>
                                                <div class="font-black text-indigo-700 font-mono mt-0.5">Min: Rp {{ Number(pt.min_deposit || 0).toLocaleString('id-ID') }}</div>
                                                <p class="text-[10px] text-slate-500 mt-0.5">{{ pt.description }}</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 2. Alur Pembayaran & Konfirmasi Otomatis -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>2.</span>
                                            <span>Langkah Pengisian Saldo Instan (4 Langkah):</span>
                                        </div>
                                        <ol class="list-decimal list-inside space-y-1 text-[11px] text-slate-600 pl-1 leading-relaxed">
                                            <li>Pilih tombol nominal cepat atau ketik nominal sendiri (<strong>wajib &ge; Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>).</li>
                                            <li>Pilih metode pembayaran (<strong>QRIS</strong> untuk semua e-wallet/m-banking atau <strong>Virtual Account</strong> BCA, BRI, BNI, Mandiri).</li>
                                            <li>Klik <strong>Lanjut ke Pembayaran</strong> untuk membuka invoice resmi dengan QRIS / No. VA unik.</li>
                                            <li>Lakukan transfer tepat sesuai tagihan invoice. Saldo otomatis masuk ke akun Anda secara <strong>100% instan realtime (5-30 detik)</strong> tanpa perlu konfirmasi manual ke admin.</li>
                                        </ol>
                                    </div>

                                    <!-- 3. Syarat & Kebijakan Transaksi -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>3.</span>
                                            <span>Syarat &amp; Kebijakan Transaksi:</span>
                                        </div>
                                        <ul class="list-disc list-inside space-y-0.5 text-[11px] text-slate-600 pl-1 leading-relaxed">
                                            <li><strong>Saldo Tanpa Kadaluarsa:</strong> Saldo modal aktif selamanya tanpa ada masa hangus.</li>
                                            <li><strong>Bebas Potongan Bulanan:</strong> Bebas dari biaya administrasi bulanan akun kemitraan.</li>
                                            <li><strong>Batas Waktu Invoice:</strong> Invoice pembayaran berlaku selama 30 menit. Jangan mentransfer jika invoice telah kedaluwarsa.</li>
                                            <li><strong>Bantuan 24/7:</strong> Jika saldo belum bertambah dalam 3 menit setelah pembayaran sukses, hubungi Admin ISP dengan menyertakan Nomor Invoice pembayaran.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Footer -->
                        <div class="p-5 sm:p-6 border-t border-gray-100 bg-gray-50/70 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="showTopUpModal = false" class="px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 hover:bg-gray-100 transition cursor-pointer">
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="topUpForm.processing || !topUpForm.amount || isAmountBelowMin" 
                                class="px-6 py-2.5 rounded-xl text-xs font-black transition shadow-sm flex items-center gap-2 cursor-pointer"
                                :class="(!topUpForm.amount || isAmountBelowMin) 
                                    ? 'bg-gray-300 text-gray-500 cursor-not-allowed opacity-60' 
                                    : 'bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white shadow-blue-500/25'"
                            >
                                <svg v-if="topUpForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ topUpForm.processing ? 'Memproses...' : 'Lanjut ke Pembayaran' }}</span>
                                <svg v-if="!topUpForm.processing" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- MODAL PREVIEW FOTO KTP PELANGGAN -->
        <Teleport to="body">
            <div v-if="previewPhotoModal" class="fixed inset-0 z-[150] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-gray-950/80 backdrop-blur-sm" @click="previewPhotoModal = false"></div>
                
                <div class="relative bg-white rounded-3xl shadow-2xl max-w-lg w-full overflow-hidden animate-fade-in-up flex flex-col z-10 border border-gray-100">
                    <!-- Header Modal KTP -->
                    <div class="p-4 sm:p-5 border-b border-gray-100 flex items-center justify-between bg-slate-50">
                        <div class="flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-xl bg-indigo-100 text-indigo-700 flex items-center justify-center font-bold">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                            </div>
                            <div>
                                <h4 class="text-sm font-bold text-gray-900">Verifikasi Dokumen KTP</h4>
                                <p class="text-xs text-gray-500">{{ previewPhotoTitle }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-1">
                            <a :href="previewPhotoUrl" target="_blank" class="p-2 text-gray-400 hover:text-indigo-600 hover:bg-gray-100 rounded-xl transition" title="Buka Gambar Asli">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>
                            <button @click="previewPhotoModal = false" class="p-2 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-xl transition cursor-pointer">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Body Image -->
                    <div class="p-4 bg-slate-900 flex items-center justify-center min-h-[250px] max-h-[70vh] overflow-hidden">
                        <img :src="previewPhotoUrl" alt="Foto KTP Pelanggan" class="max-h-[65vh] w-auto max-w-full rounded-xl object-contain shadow-2xl" />
                    </div>

                    <!-- Footer -->
                    <div class="p-3.5 bg-gray-50 border-t border-gray-100 flex items-center justify-between text-xs text-gray-500">
                        <span class="flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                            Identitas Sah Terdaftar di Sistem
                        </span>
                        <button @click="previewPhotoModal = false" class="px-4 py-1.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl font-bold text-xs cursor-pointer shadow-xs">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </ClientAreaLayout>
</template>

<script setup>
import { ref, watch, computed, onMounted } from 'vue';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import ClientAreaLayout from '@/Layouts/ClientAreaLayout.vue';
import Swal from 'sweetalert2';
import axios from 'axios';

const props = defineProps({
    reseller: Object,
    is_master: {
        type: Boolean,
        default: false
    },
    min_deposit: {
        type: Number,
        default: 20000
    },
    max_deposit: {
        type: Number,
        default: null
    },
    reseller_min_deposit: {
        type: Number,
        default: 20000
    },
    biller_min_deposit: {
        type: Number,
        default: 1000000
    },
    master_biller_repeat_min_deposit: {
        type: Number,
        default: 700000
    },
    master_deposit_meta: {
        type: Object,
        default: null
    },
    topup_presets: {
        type: Array,
        default: () => []
    },
    partner_type: {
        type: String,
        default: ''
    },
    partner_label: {
        type: String,
        default: ''
    },
    partner_types: {
        type: Object,
        default: () => ({})
    },
    biller_fee_mode: {
        type: String,
        default: 'potong_paket'
    },
    biller_default_fee: {
        type: Number,
        default: 2500
    },
    biller_admin_fee: {
        type: Number,
        default: 0
    },
    payment_channels: {
        type: Array,
        default: () => []
    },
    recentPayments: Object,
    totalTransactionsAmount: Number,
    totalTransactionsCount: Number,
    total_fee_profit: Number,
});

const page = usePage();

const effectiveAdminFee = computed(() => {
    if (props.biller_fee_mode === 'potong_paket') return 0;
    return Math.max(0, Number(props.biller_admin_fee ?? 0));
});
const companyDisplayName = computed(() => {
    return (page.props.company_name || page.props.current_company?.name || page.props.app_name || 'VIRUZS').toString().trim();
});

// Search state
const searchQuery = ref('');
const searchResults = ref([]);
const isSearching = ref(false);
const selectedCustomer = ref(null);
let searchDebounce = null;

// Biller Action State
const payingInvoiceId = ref(null);
const activeReceipt = ref(null);

// Modal Preview Foto KTP
const previewPhotoModal = ref(false);
const previewPhotoUrl = ref('');
const previewPhotoTitle = ref('');

const openPhotoPreview = (url, title) => {
    previewPhotoUrl.value = url;
    previewPhotoTitle.value = title || 'Foto KTP';
    previewPhotoModal.value = true;
};

// Auto-cari jika user datang dari shortcut Dashboard (?search=...)
onMounted(() => {
    if (typeof window !== 'undefined') {
        const params = new URLSearchParams(window.location.search);
        const initialQ = (params.get('search') || '').trim();
        if (initialQ.length >= 2) {
            searchQuery.value = initialQ;
            performSearch(initialQ);
        }
    }
});

// Cek apakah ada flash receipt setelah pembayaran berhasil
watch(() => page.props.flash, (flash) => {
    if (flash?.billerReceipt) {
        activeReceipt.value = flash.billerReceipt;
        // Refresh pencarian agar invoice yang barusan lunas hilang
        if (searchQuery.value) {
            performSearch(searchQuery.value);
        }
    }
}, { immediate: true });

const handleSearchInput = () => {
    clearTimeout(searchDebounce);
    if (!searchQuery.value || searchQuery.value.trim().length < 2) {
        searchResults.value = [];
        isSearching.value = false;
        return;
    }

    isSearching.value = true;
    searchDebounce = setTimeout(() => {
        performSearch(searchQuery.value);
    }, 350);
};

const performSearch = async (q) => {
    isSearching.value = true;
    try {
        const response = await axios.get(route('client-area.biller.search-customer'), {
            params: { q: q.trim() }
        });
        if (response.data.success) {
            searchResults.value = response.data.customers || [];
        }
    } catch (e) {
        console.error('Search error', e);
    } finally {
        isSearching.value = false;
    }
};

const clearSearch = () => {
    searchQuery.value = '';
    searchResults.value = [];
    selectedCustomer.value = null;
};

// Konfirmasi & Bayar Tagihan
const confirmPayInvoice = (customer, invoice) => {
    const remaining = Number(invoice.remaining);
    const feeReseller = Number(invoice.fee_reseller || customer.package_fee_reseller || 0);
    const modalCost = Number(invoice.modal_cost !== undefined ? invoice.modal_cost : Math.max(0, remaining - feeReseller));
    const balance = Number(props.reseller.balance || 0);

    if (balance < modalCost) {
        Swal.fire({
            icon: 'warning',
            title: 'Saldo Modal Tidak Cukup',
            text: `Saldo dompet modal Anda (Rp ${balance.toLocaleString('id-ID')}) tidak mencukupi untuk membayar harga modal tagihan Rp ${modalCost.toLocaleString('id-ID')}. Silakan isi saldo terlebih dahulu.`,
            confirmButtonText: 'Isi Saldo Sekarang',
            showCancelButton: true,
            cancelButtonText: 'Tutup'
        }).then((result) => {
            if (result.isConfirmed) {
                openTopUpModal();
            }
        });
        return;
    }

    Swal.fire({
        title: 'Konfirmasi Pembayaran Loket',
        html: `
            <div class="text-left text-xs space-y-2 mt-2">
                <div class="p-3 bg-gray-50 rounded-xl space-y-1">
                    <div class="flex justify-between"><span>Pelanggan:</span> <strong>${customer.name}</strong></div>
                    <div class="flex justify-between"><span>ID Pelanggan:</span> <span class="font-mono">${customer.customer_code}</span></div>
                    <div class="flex justify-between"><span>No. Faktur:</span> <span class="font-mono">${invoice.invoice_number}</span></div>
                    <div class="flex justify-between"><span>Periode:</span> <strong>${invoice.period_label}</strong></div>
                    <div class="flex justify-between text-gray-700"><span>Tagihan Internet:</span> <strong>Rp ${remaining.toLocaleString('id-ID')}</strong></div>
                    ${feeReseller > 0 ? `
                        <div class="flex justify-between text-emerald-600 font-bold"><span>Fee Reseller/Mitra:</span> <span>-Rp ${feeReseller.toLocaleString('id-ID')}</span></div>
                    ` : ''}
                    <div class="flex justify-between text-indigo-700 font-extrabold border-t pt-1">
                        <span>Potong Saldo Modal:</span> <strong>Rp ${modalCost.toLocaleString('id-ID')}</strong>
                    </div>
                </div>
                <div class="p-2.5 bg-emerald-50 text-emerald-800 rounded-xl border border-emerald-200 space-y-1">
                    <div>💡 <strong>Tagih Tunai ke Pelanggan:</strong> <strong>Rp ${(remaining + effectiveAdminFee.value).toLocaleString('id-ID')}</strong> ${effectiveAdminFee.value > 0 ? `(termasuk admin Rp ${effectiveAdminFee.value.toLocaleString('id-ID')})` : '(sesuai harga paket, tanpa tambahan admin)'}.</div>
                    ${(feeReseller > 0 || effectiveAdminFee.value > 0) ? `
                        <div class="text-[11px] text-emerald-700 font-semibold">🎉 <strong>Keuntungan Bersih Anda:</strong> <strong>Rp ${(feeReseller + effectiveAdminFee.value).toLocaleString('id-ID')}</strong> ${effectiveAdminFee.value > 0 ? `(Fee Paket Rp ${feeReseller.toLocaleString('id-ID')} + Admin Rp ${effectiveAdminFee.value.toLocaleString('id-ID')})` : '(langsung dipotong dari harga paket)'}</div>
                    ` : ''}
                </div>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Ya, Bayar Sekarang',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
    }).then((res) => {
        if (res.isConfirmed) {
            executePayment(invoice.id);
        }
    });
};

const executePayment = (invoiceId) => {
    payingInvoiceId.value = invoiceId;
    router.post(route('client-area.biller.pay', invoiceId), {}, {
        preserveScroll: true,
        onSuccess: (respPage) => {
            payingInvoiceId.value = null;
            const flashError = respPage?.props?.flash?.error;
            const flashInfo = respPage?.props?.flash?.info;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Memproses Pembayaran',
                    text: flashError,
                });
            } else if (flashInfo && !respPage?.props?.flash?.billerReceipt) {
                Swal.fire({
                    icon: 'info',
                    title: 'Informasi',
                    text: flashInfo,
                });
            }
        },
        onError: (err) => {
            payingInvoiceId.value = null;
            Swal.fire({
                icon: 'error',
                title: 'Gagal Memproses Pembayaran',
                text: err.error || 'Terjadi kesalahan saat memproses pembayaran loket.',
            });
        }
    });
};

// Buka Struk dari Riwayat Tabel
const openReceiptFromPayment = (pay) => {
    const adminFee = effectiveAdminFee.value;
    activeReceipt.value = {
        payment_id: pay.id,
        reference_number: pay.reference_number || ('PAY-' + pay.id),
        payment_date: (pay.created_at || pay.payment_date) ? new Date(pay.created_at || pay.payment_date).toLocaleString('id-ID') : '-',
        reseller_name: props.reseller.outlet_name || props.reseller.customer?.name || props.reseller.user?.name || 'Mitra Reseller',
        customer_code: pay.customer?.customer_code || '-',
        customer_name: pay.customer?.name || '-',
        customer_phone: pay.customer?.phone || '',
        customer_address: pay.customer?.address || '',
        customer_area: pay.customer?.areaModel?.name || pay.customer?.area || '-',
        package_name: pay.customer?.package?.name || 'Internet Rumah',
        invoice_number: pay.invoice?.invoice_number || '-',
        period: (pay.invoice?.period_month && pay.invoice?.period_year) ? `${pay.invoice.period_month}/${pay.invoice.period_year}` : '-',
        amount: Number(pay.amount || 0),
        admin_fee: adminFee,
        total_collected: Number(pay.amount || 0) + adminFee,
    };
};

// Cetak Struk
const printReceipt = () => {
    document.body.classList.add('is-printing-biller-receipt');
    setTimeout(() => {
        window.print();
        setTimeout(() => {
            document.body.classList.remove('is-printing-biller-receipt');
        }, 1000);
    }, 100);
};

// Kirim Struk via WhatsApp
const shareViaWhatsApp = () => {
    if (!activeReceipt.value) return;
    const r = activeReceipt.value;
    const phone = (r.customer_phone || '').replace(/[^0-9]/g, '');
    const cleanPhone = phone.startsWith('0') ? '62' + phone.substring(1) : phone;

    const adminFee = Number(r.admin_fee ?? effectiveAdminFee.value);
    const totalCollected = Number(r.total_collected ?? (Number(r.amount || 0) + adminFee));

    const adminLine = adminFee > 0 ? `\nAdmin Loket : Rp ${adminFee.toLocaleString('id-ID')}` : '';

    const message = 
`*BUKTI PEMBAYARAN INTERNET ${companyDisplayName.value.toUpperCase()}*
---------------------------------------
Loket Mitra : ${r.reseller_name}
No. Ref     : ${r.reference_number}
Waktu       : ${r.payment_date}
No. Faktur  : ${r.invoice_number}
---------------------------------------
ID Pelanggan: ${r.customer_code}
Nama        : ${r.customer_name}
Wilayah     : ${r.customer_area || '-'}
Paket       : ${r.package_name}
Periode     : ${r.period}
---------------------------------------
Tagihan     : Rp ${Number(r.amount).toLocaleString('id-ID')}${adminLine}
*TOTAL TUNAI : Rp ${totalCollected.toLocaleString('id-ID')}*
---------------------------------------
Status      : *LUNAS (TERVERIFIKASI)*

_Terima kasih atas pembayaran Anda. Simpan bukti ini sebagai tanda terima sah._`;

    const url = cleanPhone 
        ? `https://wa.me/${cleanPhone}?text=${encodeURIComponent(message)}`
        : `https://wa.me/?text=${encodeURIComponent(message)}`;
    
    window.open(url, '_blank');
};

// Top Up Modal State
const showTopUpModal = ref(false);
const showGuideAccordion = ref(false);
const effectiveMinDeposit = computed(() => {
    if (props.min_deposit !== undefined && props.min_deposit !== null) {
        return Math.max(1000, Number(props.min_deposit));
    }
    return props.is_master
        ? Math.max(1000, Number(props.biller_min_deposit ?? 1000000))
        : Math.max(1000, Number(props.reseller_min_deposit ?? 20000));
});

const activePartnerType = computed(() => {
    if (props.partner_type) return props.partner_type;
    return props.is_master ? 'master_biller' : 'biller';
});

const partnerDisplayLabel = computed(() => {
    if (props.partner_label) return props.partner_label;
    return props.partner_types?.[activePartnerType.value]?.label || (props.is_master ? 'Master Biller' : 'Loket Biller');
});

const partnerTypesList = computed(() => {
    const order = ['reseller', 'biller', 'biller_reseller', 'master_biller'];
    if (props.partner_types && Object.keys(props.partner_types).length > 0) {
        return order.map((k) => props.partner_types[k]).filter(Boolean);
    }
    return [
        { type: 'reseller', label: 'Reseller Voucher', min_deposit: 20000, description: 'Penjualan voucher hotspot eceran.' },
        { type: 'biller', label: 'Loket Biller', min_deposit: 200000, description: 'Loket pembayaran tagihan bulanan.' },
        { type: 'biller_reseller', label: 'Biller + Reseller', min_deposit: 300000, description: 'Loket tagihan bulanan + voucher.' },
        { type: 'master_biller', label: 'Master Biller', min_deposit: 1000000, description: 'Distributor P2P & royalti pasif.' },
    ];
});

const topUpForm = useForm({
    amount: effectiveMinDeposit.value,
    channel: props.payment_channels?.[0]?.id || 'QRIS',
});

const effectiveMaxDeposit = computed(() => {
    if (props.max_deposit && Number(props.max_deposit) >= effectiveMinDeposit.value) {
        return Number(props.max_deposit);
    }
    return Math.max(props.is_master ? 50000000 : 10000000, effectiveMinDeposit.value * 5);
});

const isAmountBelowMin = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) < effectiveMinDeposit.value;
});

const isAmountAboveMax = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) > effectiveMaxDeposit.value;
});

const openTopUpModal = () => {
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        topUpForm.amount = effectiveMinDeposit.value;
    }
    showTopUpModal.value = true;
};

const presetAmounts = computed(() => {
    if (Array.isArray(props.topup_presets) && props.topup_presets.length > 0) {
        return props.topup_presets.map((n) => Number(n)).filter((n) => n >= effectiveMinDeposit.value && n <= effectiveMaxDeposit.value);
    }
    const min = effectiveMinDeposit.value;
    const max = effectiveMaxDeposit.value;
    const ladder = props.is_master
        ? [100000, 250000, 500000, 1000000, 1500000, 2000000, 3000000, 5000000, 10000000, 15000000, 25000000, 50000000]
        : [10000, 20000, 50000, 100000, 200000, 500000, 1000000, 2000000, 5000000, 10000000];
    const items = [min];
    for (const c of ladder) {
        if (c > min && c <= max && items.length < 6) items.push(c);
    }
    return items;
});

const formatPresetLabel = (amt) => {
    if (amt >= 1000000) {
        return 'Rp ' + (amt / 1000000).toLocaleString('id-ID') + ' Jt';
    }
    return 'Rp ' + (amt / 1000).toLocaleString('id-ID') + 'k';
};
const defaultPaymentChannels = [
    { id: 'QRIS', name: 'QRIS', desc: 'GoPay, OVO, Dana, ShopeePay, BCA/BRI/Mandiri QR' },
    { id: 'BCAVA', name: 'BCA Virtual Account', desc: 'Transfer Otomatis Bank BCA' },
    { id: 'BRIVA', name: 'BRI Virtual Account', desc: 'Transfer Otomatis Bank BRI' },
    { id: 'BNIVA', name: 'BNI Virtual Account', desc: 'Transfer Otomatis Bank BNI' },
    { id: 'MANDIRIVA', name: 'Mandiri Virtual Account', desc: 'Transfer Otomatis Bank Mandiri' },
];
const paymentChannels = computed(() => {
    return (props.payment_channels && props.payment_channels.length > 0)
        ? props.payment_channels
        : defaultPaymentChannels;
});
if (paymentChannels.value.length > 0 && !paymentChannels.value.some(c => c.id === topUpForm.channel)) {
    topUpForm.channel = paymentChannels.value[0].id;
}

const submitTopUp = () => {
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Nominal Ditolak',
            html: `<div class="text-sm">Nominal pengisian saldo Anda <b>Rp ${(Number(topUpForm.amount) || 0).toLocaleString('id-ID')}</b> berada di bawah batas minimum.<br><br>Batas minimum pengisian saldo modal untuk <b>${partnerDisplayLabel.value}</b> adalah <b>Rp ${effectiveMinDeposit.value.toLocaleString('id-ID')}</b>.</div>`,
            confirmButtonText: `Pasang Rp ${effectiveMinDeposit.value.toLocaleString('id-ID')}`,
            showCancelButton: true,
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
        }).then((res) => {
            if (res.isConfirmed) {
                topUpForm.amount = effectiveMinDeposit.value;
            }
        });
        return;
    }

    if (Number(topUpForm.amount) > effectiveMaxDeposit.value) {
        Swal.fire({
            icon: 'error',
            title: 'Nominal Melebihi Batas',
            text: `Nominal pengisian saldo maksimal adalah Rp ${effectiveMaxDeposit.value.toLocaleString('id-ID')}.`,
        });
        return;
    }

    topUpForm.post(route('client-area.top-up-balance'), {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashError = respPage?.props?.flash?.error;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Top Up Gagal',
                    text: flashError,
                });
            }
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: errors.amount || errors.error || 'Terjadi kesalahan saat memproses top up.',
            });
        }
    });
};
</script>

<style>
@media print {
    body.is-printing-biller-receipt * {
        visibility: hidden !important;
    }
    body.is-printing-biller-receipt #receipt-paper,
    body.is-printing-biller-receipt #receipt-paper * {
        visibility: visible !important;
    }
    body.is-printing-biller-receipt #receipt-paper {
        position: absolute !important;
        left: 0 !important;
        top: 0 !important;
        width: 80mm !important;
        max-width: 80mm !important;
        margin: 0 !important;
        padding: 10px !important;
        background: white !important;
        color: black !important;
        font-size: 11px !important;
    }
    body.is-printing-biller-receipt .no-print {
        display: none !important;
    }
}
</style>
