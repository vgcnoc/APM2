<template>
    <AppLayout title="Pelanggan Berbayar" subtitle="Manajemen pelanggan internet reguler, pemantauan tagihan & status layanan realtime">
        <div class="max-w-7xl mx-auto space-y-3.5 pb-10 font-sans">
            <CustomerCategoryTabs />
            
            <!-- Alert Flash Messages -->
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
                    <div class="w-8 h-8 rounded-xl bg-slate-900 dark:bg-indigo-600 text-amber-300 dark:text-white flex items-center justify-center text-sm shrink-0 shadow-2xs">⭐</div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight truncate">Pelanggan Berbayar</h2>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800">
                                Periode: {{ currentPeriod.label }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Status invoice reguler, audit tunggakan, dan sesi VizBillRadius.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap shrink-0">
                    <Link 
                        v-can="'menu_invoices'"
                        :href="route('invoices.index')"
                        class="inline-flex items-center gap-1.5 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 px-3 py-1.5 rounded-xl font-bold text-xs border border-slate-200/90 dark:border-slate-700 transition-all shadow-2xs"
                        title="Buka Menu Manajemen Invoice"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>Invoice Tagihan</span>
                    </Link>
                    <Link 
                        v-can="['customers_all_create', 'customers_booking_create']"
                        :href="route('customers.create')"
                        class="inline-flex items-center gap-1.5 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white px-3 py-1.5 rounded-xl font-bold text-xs shadow-xs transition-all active:scale-95 cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Tambah Pelanggan</span>
                    </Link>
                </div>
            </div>

            <!-- ── 6 HORIZONTAL SPLIT-RAIL TELEMETRY TILES ── -->
            <div class="ws-kpi-compact grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2">
                
                <!-- Card 1: Total Pelanggan Berbayar (Executive Dark Spotlight) -->
                <div @click="setActiveTab('semua')" class="bg-slate-900 dark:bg-slate-950 rounded-xl px-2.5 sm:px-3 py-2 border border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-blue-400 to-indigo-400 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Berbayar</div>
                        <div class="text-[16px] font-black text-white leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.total || 0).toLocaleString('id-ID') }}
                        </div>
                        <div v-if="canViewNominal" class="text-[9.5px] text-sky-300/90 font-semibold leading-tight mt-0.5 truncate tabular-nums">
                            Potensi {{ formatShortRupiah(stats.total_potential) }}
                        </div>
                        <div v-else class="text-[9.5px] text-sky-300/80 font-medium leading-tight mt-0.5 truncate">
                            Pelanggan Reguler
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-blue-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>

                <!-- Card 2: Lunas Periode Ini -->
                <div @click="setActiveTab('lunas')" class="bg-white dark:bg-slate-900 rounded-xl px-2.5 sm:px-3 py-2 border border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-500 to-teal-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 leading-none truncate">Lunas (Paid)</div>
                        <div class="text-[16px] font-black text-emerald-700 dark:text-emerald-300 leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.paid_count || 0).toLocaleString('id-ID') }}
                        </div>
                        <div v-if="canViewNominal" class="text-[9.5px] text-slate-500 dark:text-slate-400 font-semibold leading-tight mt-0.5 truncate tabular-nums">
                            {{ formatShortRupiah(stats.paid_amount) }}
                        </div>
                        <div v-else class="text-[9.5px] text-slate-500 dark:text-slate-400 font-medium leading-tight mt-0.5 truncate">
                            Tagihan Lunas
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 3: Belum Bayar -->
                <div @click="setActiveTab('semua')" class="bg-white dark:bg-slate-900 rounded-xl px-2.5 sm:px-3 py-2 border border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 leading-none truncate">Belum Bayar</div>
                        <div class="text-[16px] font-black text-amber-600 dark:text-amber-300 leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.unpaid_count || 0).toLocaleString('id-ID') }}
                        </div>
                        <div v-if="canViewNominal" class="text-[9.5px] text-slate-500 dark:text-slate-400 font-semibold leading-tight mt-0.5 truncate tabular-nums">
                            {{ formatShortRupiah(stats.unpaid_amount) }}<span v-if="Number(stats.partial_count || 0) > 0" class="text-blue-600"> +{{ Number(stats.partial_count || 0) }} cicil</span>
                        </div>
                        <div v-else class="text-[9.5px] text-slate-500 dark:text-slate-400 font-medium leading-tight mt-0.5 truncate">
                            Menunggu Bayar<span v-if="Number(stats.partial_count || 0) > 0" class="text-blue-600 font-semibold"> +{{ Number(stats.partial_count || 0) }} cicil</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 4: Menunggak / Overdue -->
                <div @click="setActiveTab('jatuh_tempo')" class="bg-white dark:bg-slate-900 rounded-xl px-2.5 sm:px-3 py-2 border border-slate-200/85 dark:border-slate-700/80 hover:border-rose-300 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-rose-500 to-red-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400 leading-none truncate">Jatuh Tempo</div>
                        <div class="text-[16px] font-black text-rose-600 dark:text-rose-300 leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.overdue_count || 0).toLocaleString('id-ID') }}
                        </div>
                        <div v-if="canViewNominal" class="text-[9.5px] text-slate-500 dark:text-slate-400 font-semibold leading-tight mt-0.5 truncate tabular-nums">
                            {{ formatShortRupiah(stats.overdue_amount) }}
                        </div>
                        <div v-else class="text-[9.5px] text-slate-500 dark:text-slate-400 font-medium leading-tight mt-0.5 truncate">
                            Perlu Tindak Lanjut
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-rose-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 5: Terisolir -->
                <div @click="setActiveTab('terisolir')" class="bg-white dark:bg-slate-900 rounded-xl px-2.5 sm:px-3 py-2 border border-slate-200/85 dark:border-slate-700/80 hover:border-purple-300 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-purple-500 to-fuchsia-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 leading-none truncate">Terisolir</div>
                        <div class="text-[16px] font-black text-purple-600 dark:text-purple-300 leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.terisolir ?? stats.suspended_count ?? 0).toLocaleString('id-ID') }}
                        </div>
                        <div class="text-[9.5px] text-slate-500 dark:text-slate-400 font-medium leading-tight mt-0.5 truncate">
                            Layanan Diblokir<span v-if="Number(stats.stop_sementara || 0) > 0" class="text-orange-600 font-semibold"> · {{ Number(stats.stop_sementara) }} Cuti</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-purple-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 6: Sesi Jaringan (RADIUS) -->
                <div @click="toggleConnectionQuickFilter" :class="['bg-white dark:bg-slate-900 rounded-xl px-2.5 sm:px-3 py-2 border shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2 min-w-0 cursor-pointer', formFilters.connection_status === 'online' ? 'border-teal-400 ring-2 ring-teal-500/25' : 'border-slate-200/85 dark:border-slate-700/80 hover:border-teal-300']">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-teal-400 to-cyan-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-teal-700 dark:text-teal-400 leading-none truncate">Online PPPoE</div>
                        <div class="text-[16px] font-black text-teal-600 dark:text-teal-300 leading-tight tabular-nums mt-0.5">
                            {{ Number(stats.online_count || 0).toLocaleString('id-ID') }}
                        </div>
                        <div class="text-[9.5px] text-rose-600 dark:text-rose-400 font-semibold leading-tight mt-0.5 truncate tabular-nums">
                            Offline: {{ Number(stats.offline_count || 0).toLocaleString('id-ID') }}
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-teal-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

            </div>

            <!-- ── 12 TAB SINKRON DENGAN INVOICE PELANGGAN + FILTER CERDAS ── -->
            <div class="space-y-3">
                <!-- Tabs Section (Tegas Segmented Command Tray — 100% Identik dengan Invoice Pelanggan) -->
                <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/90 dark:border-slate-800 p-2 shadow-sm">
                    <div class="flex flex-nowrap lg:flex-wrap gap-1.5 overflow-x-auto max-w-full overscroll-x-contain custom-scrollbar items-center">
                        <!-- 1. Daftar Tagihan -->
                        <button
                            type="button"
                            @click="setActiveTab('semua')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'semua' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            <span>Daftar Tagihan</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'semua' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300']">{{ Number(stats?.semua ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 2. Tunggakan Bulan Lalu -->
                        <button
                            type="button"
                            @click="setActiveTab('belum_lunas')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'belum_lunas' ? 'bg-rose-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-rose-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Tunggakan Bulan Lalu</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'belum_lunas' ? 'bg-white/20 text-white' : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200/70 dark:border-rose-800/60']">{{ Number(stats?.belum_lunas ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 3. Lewat Jatuh Tempo (Bulan Ini) -->
                        <button
                            type="button"
                            @click="setActiveTab('jatuh_tempo')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'jatuh_tempo' ? 'bg-red-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-red-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Lewat Jatuh Tempo (Bulan Ini)</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'jatuh_tempo' ? 'bg-white/20 text-white' : 'bg-red-50 dark:bg-red-950/60 text-red-700 dark:text-red-300 border border-red-200/70 dark:border-red-800/60']">{{ Number(stats?.jatuh_tempo ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 4. Piutang (Bayar Sebagian) -->
                        <button
                            type="button"
                            @click="setActiveTab('piutang')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'piutang' ? 'bg-amber-500 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-amber-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Piutang (Bayar Sebagian)</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'piutang' ? 'bg-white/20 text-white' : 'bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/60']">{{ Number(stats?.piutang ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 5. Lunas -->
                        <button
                            type="button"
                            @click="setActiveTab('lunas')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'lunas' ? 'bg-emerald-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-emerald-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Lunas</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'lunas' ? 'bg-white/20 text-white' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-800/60']">{{ Number(stats?.lunas ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 6. Pelanggan Prorata -->
                        <button
                            type="button"
                            @click="setActiveTab('prorata')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'prorata' ? 'bg-blue-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-blue-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            <span>Pelanggan Prorata</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'prorata' ? 'bg-white/20 text-white' : 'bg-blue-50 dark:bg-blue-950/60 text-blue-700 dark:text-blue-300 border border-blue-200/70 dark:border-blue-800/60']">{{ Number(stats?.prorata ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 7. Pasang Baru (Bulan Ini) -->
                        <button
                            type="button"
                            @click="setActiveTab('pasang_baru')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'pasang_baru' ? 'bg-teal-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-teal-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            <span>Pasang Baru (Bulan Ini)</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'pasang_baru' ? 'bg-white/20 text-white' : 'bg-teal-50 dark:bg-teal-950/60 text-teal-700 dark:text-teal-300 border border-teal-200/70 dark:border-teal-800/60']">{{ Number(stats?.pasang_baru ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 8. Upgrade / Downgrade -->
                        <button
                            type="button"
                            @click="setActiveTab('upgrade')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'upgrade' ? 'bg-purple-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-purple-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                            <span>Upgrade / Downgrade</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'upgrade' ? 'bg-white/20 text-white' : 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border border-purple-200/70 dark:border-purple-800/60']">{{ Number(stats?.upgrade ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 9. Janji Bayar -->
                        <button
                            type="button"
                            @click="setActiveTab('janji_bayar')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'janji_bayar' ? 'bg-amber-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-amber-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span>Janji Bayar</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'janji_bayar' ? 'bg-white/20 text-white' : 'bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200/70 dark:border-amber-800/60']">{{ Number(stats?.janji_bayar ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 10. Terisolir -->
                        <button
                            type="button"
                            @click="setActiveTab('terisolir')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'terisolir' ? 'bg-rose-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-rose-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                            <span>Terisolir</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'terisolir' ? 'bg-white/20 text-white' : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200/70 dark:border-rose-800/60']">{{ Number(stats?.terisolir ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 11. Stop Sementara (Cuti) -->
                        <button
                            type="button"
                            @click="setActiveTab('stop_sementara')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'stop_sementara' ? 'bg-orange-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-orange-50 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Stop Sementara (Cuti)</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'stop_sementara' ? 'bg-white/20 text-white' : 'bg-orange-50 dark:bg-orange-950/60 text-orange-700 dark:text-orange-300 border border-orange-200/70 dark:border-orange-800/60']">{{ Number(stats?.stop_sementara ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- 12. Stop Permanen -->
                        <button
                            type="button"
                            @click="setActiveTab('stop_permanen')"
                            :class="['px-3.5 py-2 text-xs font-extrabold rounded-xl transition-all flex items-center gap-1.5 whitespace-nowrap cursor-pointer', activeTab === 'stop_permanen' ? 'bg-slate-900 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800']"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                            <span>Stop Permanen</span>
                            <span :class="['px-2 py-0.5 rounded-full text-[10px] font-mono tabular-nums', activeTab === 'stop_permanen' ? 'bg-white/20 text-white' : 'bg-red-50 dark:bg-red-950/60 text-red-800 dark:text-red-300 border border-red-200/70 dark:border-red-800/60']">{{ Number(stats?.stop_permanen ?? 0).toLocaleString('id-ID') }}</span>
                        </button>

                        <!-- Tombol Panduan Detail 12 Tab -->
                        <button
                            type="button"
                            @click="tabGuideRef?.openModal(activeTab || 'semua')"
                            class="ml-auto px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white border border-slate-700 rounded-xl text-xs font-extrabold transition-all flex items-center gap-1.5 shrink-0 shadow-xs whitespace-nowrap cursor-pointer"
                            title="Buka Buku Panduan Detail 12 Tab"
                        >
                            <svg class="w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                            <span>Panduan 12 Tab</span>
                        </button>
                    </div>
                </div>

                <!-- Dynamic Smart Tab Guide Component (Mematuhi Izin Nominal Uang) -->
                <InvoiceTabGuide
                    ref="tabGuideRef"
                    :stats="stats"
                    :active-tab="activeTab || 'semua'"
                    :invoice-issue-date="invoice_issue_date"
                    :can-view-nominal="canViewNominal"
                    @select-tab="setActiveTab"
                />

                <!-- Collapsible Filter Toolbar -->
                <CollapsibleFilterPanel
                    :active-count="(formFilters.area_id ? 1 : 0) + (formFilters.package_id ? 1 : 0) + (formFilters.connection_status ? 1 : 0)"
                    :show-reset="hasActiveFilter"
                    @reset="resetFilters"
                >
                    <template #toolbar>
                        <div class="relative flex-1 min-w-[220px]">
                            <input 
                                v-model="formFilters.search" 
                                type="text" 
                                placeholder="Cari nama pelanggan, ID pelanggan, no WA, alamat, user PPPoE, nomor invoice..." 
                                class="w-full pl-9 pr-4 py-2 bg-gray-50 dark:bg-slate-800 border border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-xs sm:text-sm shadow-2xs placeholder-gray-400 dark:placeholder-gray-500"
                                @keyup.enter="applyFilters"
                            >
                            <svg class="w-4 h-4 text-gray-400 absolute left-3 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                    </template>

                    <template #actions>
                        <button 
                            type="button"
                            @click="applyFilters" 
                            class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs transition-colors flex items-center gap-1.5 cursor-pointer whitespace-nowrap"
                        >
                            <span>Terapkan</span>
                        </button>
                    </template>

                    <template #filters>
                        <!-- 5 Dropdown Filter Spesifik -->
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5 w-full">
                            <!-- Dropdown Periode Bulan -->
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Periode Bulan</label>
                                <select v-model="formFilters.period_month" @change="applyFilters" class="w-full bg-gray-50 dark:bg-slate-800 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-xs shadow-2xs focus:ring-blue-500 focus:border-blue-500 py-2">
                                    <option v-for="(mName, mIdx) in months" :key="mIdx" :value="mIdx + 1">
                                        {{ mName }}
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Periode Tahun -->
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Tahun</label>
                                <select v-model="formFilters.period_year" @change="applyFilters" class="w-full bg-gray-50 dark:bg-slate-800 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-xs shadow-2xs focus:ring-blue-500 focus:border-blue-500 py-2">
                                    <option v-for="yr in yearOptions" :key="yr" :value="yr">
                                        {{ yr }}
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Paket Internet -->
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Paket Layanan</label>
                                <select v-model="formFilters.package_id" @change="applyFilters" class="w-full bg-gray-50 dark:bg-slate-800 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-xs shadow-2xs focus:ring-blue-500 focus:border-blue-500 py-2">
                                    <option value="">Semua Paket</option>
                                    <option v-for="pkg in packages" :key="pkg.id" :value="pkg.id">
                                        {{ pkg.name }} ({{ pkg.speed_mbps }}M)
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Area / Wilayah -->
                            <div>
                                <label class="block text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Area / Wilayah</label>
                                <select v-model="formFilters.area_id" @change="applyFilters" class="w-full bg-gray-50 dark:bg-slate-800 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-xs shadow-2xs focus:ring-blue-500 focus:border-blue-500 py-2">
                                    <option value="">Semua Wilayah</option>
                                    <option v-for="ar in areas" :key="ar.id" :value="ar.id">
                                        {{ ar.name }}
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Koneksi Online/Offline -->
                            <div class="col-span-2 sm:col-span-1">
                                <label class="block text-[10px] font-bold text-gray-500 dark:text-gray-400 uppercase tracking-wider mb-1">Sesi Jaringan</label>
                                <select v-model="formFilters.connection_status" @change="applyFilters" class="w-full bg-gray-50 dark:bg-slate-800 border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white rounded-xl text-xs shadow-2xs focus:ring-blue-500 focus:border-blue-500 py-2">
                                    <option value="">Semua Sesi</option>
                                    <option value="online">🟢 Online</option>
                                    <option value="offline">🔴 Offline</option>
                                </select>
                            </div>
                        </div>
                    </template>
                </CollapsibleFilterPanel>
            </div>

            <!-- ── TABEL DATA PELANGGAN BERBAYAR ── -->
            <div class="bg-white dark:bg-slate-900/90 rounded-3xl shadow-xs border border-gray-200 dark:border-slate-800 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-800 text-xs sm:text-sm">
                        <thead class="bg-gray-50/90 dark:bg-slate-800/90 text-gray-600 dark:text-gray-300 uppercase text-[11px] font-bold tracking-wider">
                            <tr>
                                <th class="px-5 py-3.5 text-left">Pelanggan & Kontak</th>
                                <th class="px-5 py-3.5 text-left">{{ canViewNominal ? 'Paket & Tarif' : 'Paket Layanan' }}</th>
                                <th class="px-5 py-3.5 text-left">Wilayah & ODP</th>
                                <th class="px-5 py-3.5 text-left">Sesi Jaringan</th>
                                <th class="px-5 py-3.5 text-left">Status Tagihan (Periode)</th>
                                <th v-if="canViewNominal" class="px-5 py-3.5 text-left">Total Tagihan / Tunggakan</th>
                                <th class="px-5 py-3.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                            <tr 
                                v-for="customer in customers.data" 
                                :key="customer.id"
                                :class="[
                                    customer.is_suspended 
                                        ? 'bg-purple-50/40 dark:bg-purple-950/20 hover:bg-purple-50/70 dark:hover:bg-purple-950/40 border-l-4 border-l-purple-500' 
                                        : (customer.payment_summary?.status === 'overdue' 
                                            ? 'bg-rose-50/30 dark:bg-rose-950/20 hover:bg-rose-50/60 dark:hover:bg-rose-950/40 border-l-4 border-l-rose-500' 
                                            : (customer.payment_summary?.status === 'paid' 
                                                ? 'hover:bg-emerald-50/30 dark:hover:bg-emerald-950/20 border-l-4 border-l-emerald-500' 
                                                : 'hover:bg-blue-50/20 dark:hover:bg-slate-800/50 border-l-4 border-l-gray-300 dark:border-l-slate-700'))
                                ]"
                                class="transition-colors"
                            >
                                <!-- 1. Pelanggan & Kontak -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-0.5">
                                        <Link 
                                            :href="route('customers.show', customer.id)"
                                            class="font-bold text-gray-900 dark:text-white hover:text-blue-700 dark:hover:text-blue-400 transition-colors text-sm flex items-center gap-1.5"
                                        >
                                            <span>{{ customer.name }}</span>
                                            <span v-if="customer.is_terminated" class="px-1.5 py-0.2 rounded text-[10px] font-extrabold bg-slate-200 dark:bg-slate-700 text-slate-800 dark:text-slate-200 border border-slate-300 dark:border-slate-600">
                                                STOP PERMANEN
                                            </span>
                                            <span v-else-if="customer.is_cuti" class="px-1.5 py-0.2 rounded text-[10px] font-extrabold bg-orange-100 dark:bg-orange-950 text-orange-800 dark:text-orange-300 border border-orange-200 dark:border-orange-800">
                                                CUTI
                                            </span>
                                            <span v-else-if="customer.is_suspended" class="px-1.5 py-0.2 rounded text-[10px] font-extrabold bg-purple-100 dark:bg-purple-950 text-purple-800 dark:text-purple-300 border border-purple-200 dark:border-purple-800">
                                                ISOLIR
                                            </span>
                                            <span v-if="customer.is_new_install" class="px-1.5 py-0.2 rounded text-[10px] font-extrabold bg-teal-100 dark:bg-teal-950 text-teal-800 dark:text-teal-300 border border-teal-200 dark:border-teal-800">
                                                PASANG BARU
                                            </span>
                                        </Link>
                                        <div class="flex items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                            <span class="font-mono font-bold text-blue-700 dark:text-blue-300 bg-blue-50 dark:bg-blue-950/60 px-1.5 py-0.2 rounded border border-blue-200 dark:border-blue-800/60">
                                                {{ customer.customer_code }}
                                            </span>
                                            <span v-if="customer.ont?.pppoe_user || customer.ont?.hotspot_user" class="font-mono text-gray-600 dark:text-gray-400 text-[11px]" :title="customer.ont?.pppoe_user ? 'Username PPPoE' : 'Username Member'">
                                                User: {{ customer.ont?.pppoe_user || customer.ont?.hotspot_user }}
                                            </span>
                                        </div>
                                        <div v-if="customer.phone" class="mt-1 flex items-center gap-1.5">
                                            <a 
                                                :href="getWhatsAppUrl(customer)" 
                                                target="_blank" 
                                                class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 hover:text-emerald-800 bg-emerald-50 dark:bg-emerald-950/60 hover:bg-emerald-100 px-2 py-0.5 rounded-lg border border-emerald-200 dark:border-emerald-800/60 transition-colors"
                                                title="Chat WhatsApp"
                                            >
                                                <span>📱</span>
                                                <span class="font-mono">{{ customer.phone }}</span>
                                            </a>
                                        </div>
                                    </div>
                                </td>

                                <!-- 2. Paket & Tarif -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-0.5">
                                        <span class="font-bold text-gray-900 dark:text-white text-sm">
                                            {{ customer.package?.name || 'Paket Standar' }}
                                        </span>
                                        <div class="flex items-center gap-1.5 text-xs">
                                            <span v-if="canViewNominal" class="font-mono font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-1.5 py-0.5 rounded border border-emerald-200 dark:border-emerald-800/60">
                                                {{ formatRupiah(customer.package?.price || 0) }} / bln
                                            </span>
                                            <span v-if="customer.package?.speed_mbps" class="font-semibold text-gray-500 dark:text-gray-400 text-[11px]">
                                                {{ customer.package.speed_mbps }} Mbps
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- 3. Wilayah & ODP -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col gap-0.5 text-xs">
                                        <span class="font-bold text-gray-800 dark:text-gray-200">
                                            {{ customer.areaModel?.name || customer.area || '-' }}
                                        </span>
                                        <span v-if="customer.ont?.odp?.name" class="text-[11px] text-gray-500 dark:text-gray-400 flex items-center gap-1">
                                            <span>📍</span> ODP: {{ customer.ont.odp.name }}
                                        </span>
                                        <span v-else class="text-[11px] text-gray-400">
                                            Alamat: {{ truncateText(customer.address, 25) }}
                                        </span>
                                    </div>
                                </td>

                                <!-- 4. Sesi Jaringan (RADIUS) -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div v-if="customer.is_online" class="flex flex-col gap-1">
                                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-emerald-800 dark:text-emerald-300 bg-emerald-100 dark:bg-emerald-950/70 px-2.5 py-0.5 rounded-full border border-emerald-300 dark:border-emerald-700 w-max shadow-2xs">
                                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                                            ONLINE
                                        </span>
                                        <div v-if="customer.online_session?.ip && customer.online_session.ip !== '-'" class="text-[10px] font-mono text-gray-600 dark:text-gray-400">
                                            IP: <span class="font-bold text-gray-800 dark:text-gray-200">{{ customer.online_session.ip }}</span>
                                        </div>
                                    </div>
                                    <div v-else>
                                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-rose-800 dark:text-rose-300 bg-rose-100 dark:bg-rose-950/70 px-2.5 py-0.5 rounded-full border border-rose-300 dark:border-rose-700 w-max shadow-2xs">
                                            <span class="w-2 h-2 rounded-full bg-rose-500"></span>
                                            OFFLINE
                                        </span>
                                    </div>
                                </td>

                                <!-- 5. Status Tagihan Periode Terpilih -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1">
                                        <!-- Badge Status -->
                                        <span 
                                            v-if="customer.payment_summary?.status === 'paid'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-200"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            LUNAS
                                        </span>
                                        <span 
                                            v-else-if="customer.payment_summary?.status === 'overdue'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-rose-100 text-rose-800 border border-rose-200 animate-pulse"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            MENUNGGAK
                                        </span>
                                        <span 
                                            v-else-if="customer.payment_summary?.status === 'partial'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-blue-100 text-blue-800 border border-blue-200"
                                        >
                                            SEBAGIAN (CICILAN)
                                        </span>
                                        <span 
                                            v-else-if="customer.payment_summary?.status === 'unpaid'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-100 text-amber-800 border border-amber-200"
                                        >
                                            BELUM BAYAR
                                        </span>
                                        <span 
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold bg-gray-100 text-gray-700 border border-gray-200"
                                        >
                                            BELUM TERBIT
                                        </span>

                                        <!-- Invoice Meta Details -->
                                        <div v-if="customer.current_invoice" class="flex flex-wrap items-center gap-1 text-[11px] text-gray-500 font-mono">
                                            <span>Inv: {{ customer.current_invoice.invoice_number }}</span>
                                            <span v-if="customer.current_invoice.is_prorata" class="px-1.5 py-0.2 rounded font-sans text-[9.5px] font-bold bg-blue-50 text-blue-700 border border-blue-200">PRORATA</span>
                                            <span v-else-if="['upgrade', 'downgrade'].includes(customer.current_invoice.billing_type)" class="px-1.5 py-0.2 rounded font-sans text-[9.5px] font-bold bg-purple-50 text-purple-700 border border-purple-200 uppercase">{{ customer.current_invoice.billing_type }}</span>
                                        </div>
                                        <div v-if="customer.current_invoice?.due_date" class="text-[10px] text-gray-500">
                                            Jatuh Tempo: {{ formatDate(customer.current_invoice.due_date) }}
                                        </div>
                                        <div v-if="customer.current_invoice?.promise_date" class="text-[10px] font-bold text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">
                                            Janji Bayar: {{ formatDate(customer.current_invoice.promise_date) }}
                                        </div>
                                        <div v-if="customer.payment_summary?.days_overdue > 0" class="text-[10px] font-bold text-rose-600 bg-rose-50 px-1.5 py-0.2 rounded border border-rose-200">
                                            Lewat {{ customer.payment_summary.days_overdue }} Hari
                                        </div>
                                        <div v-if="!canViewNominal && customer.payment_summary?.past_debt_months > 0" class="inline-flex items-center gap-1 text-[10px] font-extrabold text-rose-800 bg-rose-100 px-2 py-0.5 rounded-md border border-rose-200">
                                            <span>⚠️</span> Menunggak {{ customer.payment_summary.past_debt_months }} Bulan
                                        </div>
                                    </div>
                                </td>

                                <!-- 6. Total Tagihan / Akumulasi Tunggakan -->
                                <td v-if="canViewNominal" class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex flex-col items-start gap-1">
                                        <div class="font-bold text-sm font-mono" :class="customer.payment_summary?.status === 'paid' ? 'text-gray-400 line-through' : 'text-gray-900 dark:text-white'">
                                            {{ formatRupiah(customer.payment_summary?.total_bill || 0) }}
                                        </div>

                                        <!-- Warning Tunggakan Masa Lalu -->
                                        <div v-if="customer.payment_summary?.past_debt_months > 0" class="flex flex-col gap-0.5">
                                            <span class="inline-flex items-center gap-1 text-[10px] font-extrabold text-rose-800 bg-rose-100 px-2 py-0.5 rounded-md border border-rose-200">
                                                <span>⚠️</span> Menunggak {{ customer.payment_summary.past_debt_months }} Bulan
                                            </span>
                                            <span class="text-[10px] text-rose-600 font-mono font-semibold">
                                                Tunggakan: {{ formatRupiah(customer.payment_summary.past_debt_amount) }}
                                            </span>
                                        </div>
                                        <div v-else-if="customer.payment_summary?.status === 'paid'" class="text-[10px] text-emerald-700 font-semibold flex items-center gap-1">
                                            <span>✨</span> Bebas Tunggakan
                                        </div>
                                    </div>
                                </td>

                                <!-- 7. Aksi Layanan & Profil -->
                                <td class="px-5 py-4 whitespace-nowrap text-right">
                                    <div class="flex items-center justify-end gap-1.5">

                                        <!-- Tombol WhatsApp Pengingat Tagihan (Jika belum bayar / overdue) -->
                                        <a 
                                            v-if="customer.phone && canSendReminder(customer)"
                                            :href="getWhatsAppReminderUrl(customer)" 
                                            target="_blank"
                                            class="p-1.5 text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95"
                                            title="Kirim Tagihan / Reminder via WhatsApp"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                        </a>

                                        <!-- Tombol WhatsApp Kwitansi Lunas (Jika lunas) -->
                                        <a 
                                            v-else-if="customer.payment_summary?.status === 'paid' && customer.phone"
                                            :href="getWhatsAppReceiptUrl(customer)" 
                                            target="_blank"
                                            class="p-1.5 text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95"
                                            title="Kirim Kwitansi Lunas via WhatsApp"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        </a>

                                        <!-- Tombol Cetak Kwitansi / Invoice -->
                                        <a 
                                            v-if="customer.current_invoice && canViewNominal"
                                            :href="route('invoices.print', customer.current_invoice.id)"
                                            target="_blank"
                                            class="p-1.5 text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-lg shadow-2xs transition-all hover:scale-105 active:scale-95"
                                            title="Cetak Invoice / Kwitansi"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                        </a>

                                        <!-- Tombol Isolir / Buka Isolir Cepat -->
                                        <button 
                                            v-if="!customer.is_terminated && !customer.is_cuti"
                                            v-can="'customers_active_suspend'"
                                            @click="toggleIsolir(customer)"
                                            :disabled="isolirProcessing === customer.id"
                                            :class="customer.is_suspended ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border-emerald-200' : 'text-purple-700 bg-purple-50 hover:bg-purple-100 border-purple-200'"
                                            class="p-1.5 rounded-lg border shadow-2xs transition-all hover:scale-105 active:scale-95 disabled:opacity-50 cursor-pointer"
                                            :title="customer.is_suspended ? 'Buka Isolir (Aktifkan Kembali Layanan)' : 'Isolir Layanan (Blokir Penagihan)'"
                                        >
                                            <svg v-if="customer.is_suspended" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        </button>

                                        <!-- Tombol Detail Pelanggan -->
                                        <Link 
                                            :href="route('customers.show', customer.id)"
                                            class="p-1.5 text-gray-600 hover:text-gray-900 hover:bg-gray-100 rounded-lg transition-colors"
                                            title="Buka Profil Lengkap Pelanggan"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </Link>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!customers.data || customers.data.length === 0">
                                <td :colspan="canViewNominal ? 7 : 6" class="px-6 py-12 text-center text-gray-500">
                                    <div class="flex flex-col items-center justify-center max-w-sm mx-auto">
                                        <div class="w-14 h-14 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mb-3">
                                            <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                        </div>
                                        <h3 class="text-base font-bold text-gray-900 mb-1">Tidak Ada Pelanggan Ditemukan</h3>
                                        <p class="text-xs text-gray-500 mb-4">Coba sesuaikan kata kunci pencarian, filter status pembayaran, atau periode penagihan.</p>
                                        <button 
                                            @click="resetFilters"
                                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow-xs transition-all cursor-pointer"
                                        >
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="customers.links && customers.links.length > 3" class="px-5 py-4 border-t border-gray-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-gray-600 dark:text-gray-400">
                    <div>
                        Menampilkan <span class="font-bold text-gray-900 dark:text-white">{{ customers.from || 0 }}</span> - <span class="font-bold text-gray-900 dark:text-white">{{ customers.to || 0 }}</span> dari <span class="font-bold text-gray-900 dark:text-white">{{ customers.total || 0 }}</span> pelanggan
                    </div>
                    <div class="flex items-center gap-1">
                        <Link 
                            v-for="(link, idx) in customers.links" 
                            :key="idx" 
                            :href="link.url || '#'" 
                            :class="[
                                link.active ? 'bg-blue-600 text-white font-bold' : (link.url ? 'bg-white dark:bg-slate-800 hover:bg-gray-100 dark:hover:bg-slate-700 text-gray-700 dark:text-gray-300 border border-gray-200 dark:border-slate-700' : 'text-gray-400 opacity-50 cursor-not-allowed'),
                                'px-3 py-1.5 rounded-xl text-xs transition-colors'
                            ]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>

        </div>

    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CustomerCategoryTabs from '@/Components/CustomerCategoryTabs.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import InvoiceTabGuide from '@/Components/Invoices/InvoiceTabGuide.vue';
import Swal from 'sweetalert2';
import { buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';
import { usePermission } from '@/Composables/usePermission';

const page = usePage();
const { can } = usePermission();
const tabGuideRef = ref(null);

const props = defineProps({
    canViewNominal: { type: Boolean, default: null },
    customers: Object,
    packages: Array,
    areas: Array,
    filters: Object,
    stats: Object,
    invoice_issue_date: { type: [Number, String], default: 1 },
    defaultPeriod: { type: Object, default: null },
    currentPeriod: Object,
});

const canViewNominal = computed(() => {
    if (typeof props.canViewNominal === 'boolean') {
        return props.canViewNominal && can('customers_field_nominal');
    }
    return can('customers_field_nominal');
});

const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const currentYear = new Date().getFullYear();
const yearOptions = [currentYear - 2, currentYear - 1, currentYear, currentYear + 1];

// Form filter reactive state
const formFilters = ref({
    search: props.filters?.search || '',
    area_id: props.filters?.area_id || '',
    package_id: props.filters?.package_id || '',
    tab: props.filters?.tab || 'semua',
    connection_status: props.filters?.connection_status || '',
    period_month: props.filters?.period_month || (new Date().getMonth() + 1),
    period_year: props.filters?.period_year || currentYear,
    per_page: props.filters?.per_page || 15,
});

const activeTab = computed(() => formFilters.value.tab || 'semua');

watch(() => props.filters, (nf) => {
    if (!nf) return;
    formFilters.value.search = nf.search || '';
    formFilters.value.area_id = nf.area_id || '';
    formFilters.value.package_id = nf.package_id || '';
    formFilters.value.tab = nf.tab || 'semua';
    formFilters.value.connection_status = nf.connection_status || '';
    formFilters.value.period_month = nf.period_month || (new Date().getMonth() + 1);
    formFilters.value.period_year = nf.period_year || currentYear;
    formFilters.value.per_page = nf.per_page || 15;
}, { deep: true });

const defaultMonth = computed(() => props.defaultPeriod?.month || (new Date().getMonth() + 1));
const defaultYear = computed(() => props.defaultPeriod?.year || currentYear);

const hasActiveFilter = computed(() => {
    return !!(
        formFilters.value.search || 
        formFilters.value.area_id || 
        formFilters.value.package_id || 
        (formFilters.value.tab && formFilters.value.tab !== 'semua') || 
        formFilters.value.connection_status ||
        Number(formFilters.value.period_month) !== Number(defaultMonth.value) ||
        Number(formFilters.value.period_year) !== Number(defaultYear.value)
    );
});

const applyFilters = () => {
    const payload = {
        ...formFilters.value,
        tab: formFilters.value.tab || 'semua',
    };
    router.get('/customers/paid', payload, {
        preserveState: true,
        replace: true,
    });
};

const setActiveTab = (tabKey) => {
    formFilters.value.tab = tabKey || 'semua';
    applyFilters();
};

const toggleConnectionQuickFilter = () => {
    formFilters.value.connection_status = formFilters.value.connection_status === 'online' ? '' : 'online';
    applyFilters();
};

const resetFilters = () => {
    formFilters.value.search = '';
    formFilters.value.area_id = '';
    formFilters.value.package_id = '';
    formFilters.value.tab = 'semua';
    formFilters.value.connection_status = '';
    formFilters.value.period_month = defaultMonth.value;
    formFilters.value.period_year = defaultYear.value;
    applyFilters();
};

// Formatting Helpers
const formatRupiah = (val) => {
    const num = Number(val || 0);
    return 'Rp ' + num.toLocaleString('id-ID');
};

const formatShortRupiah = (val) => {
    const num = Number(val || 0);
    if (num >= 1000000000) {
        return 'Rp ' + (num / 1000000000).toFixed(1) + ' M';
    }
    if (num >= 1000000) {
        return 'Rp ' + (num / 1000000).toFixed(1) + ' jt';
    }
    if (num >= 1000) {
        return 'Rp ' + (num / 1000).toFixed(0) + ' rb';
    }
    return 'Rp ' + num.toLocaleString('id-ID');
};

const formatDate = (dateStr) => {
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
};

const truncateText = (txt, maxLen = 30) => {
    if (!txt) return '-';
    return txt.length > maxLen ? txt.substring(0, maxLen) + '...' : txt;
};

// WhatsApp Helpers
const cleanPhone = (phone) => {
    if (!phone) return '';
    let p = String(phone).replace(/\D/g, '');
    if (p.startsWith('0')) p = '62' + p.substring(1);
    else if (p.startsWith('8')) p = '62' + p;
    return p;
};

// Pengingat hanya relevan jika ada tagihan berjalan yang belum lunas atau ada tunggakan bulan lalu
const canSendReminder = (customer) => {
    const status = customer.payment_summary?.status;
    if (['unpaid', 'overdue', 'partial'].includes(status)) return true;
    return Number(customer.payment_summary?.past_debt_months || 0) > 0 || Number(customer.payment_summary?.past_debt_amount || 0) > 0;
};

const getWhatsAppUrl = (customer) => {
    const p = cleanPhone(customer.phone);
    return `https://wa.me/${p}`;
};

const getWhatsAppReminderUrl = (customer) => {
    const p = cleanPhone(customer.phone);
    const inv = customer.current_invoice;
    const invNum = inv?.invoice_number || '-';
    const dueDate = inv?.due_date ? formatDate(inv.due_date) : 'Segera';
    const period = props.currentPeriod?.label || '';
    const pastMonths = Number(customer.payment_summary?.past_debt_months || 0);
    const payUrl = inv?.id
        ? buildCompanyPortalUrl(page.props, customer.company_id, `/payment-gateway/pay/${inv.id}`)
        : buildCompanyPortalUrl(page.props, customer.company_id, '/login?portal=customer');

    let nominalLines = '';
    if (canViewNominal.value) {
        const amount = formatRupiah(customer.payment_summary?.total_bill || inv?.remaining || inv?.amount || customer.package?.price || 0);
        const pastLine = pastMonths > 0
            ? `• Tunggakan Sebelumnya: *${formatRupiah(customer.payment_summary.past_debt_amount)}* (${pastMonths} bulan)\n`
            : '';
        nominalLines = pastLine + `• Total Tagihan: *${amount}*\n`;
    } else if (pastMonths > 0) {
        nominalLines = `• Tunggakan Sebelumnya: *${pastMonths} bulan*\n`;
    }

    const text = `Halo Kak *${customer.name}*,\n\nKami menginformasikan tagihan internet Anda periode *${period}*:\n` +
        `• No. Pelanggan: *${customer.customer_code}*\n` +
        `• No. Tagihan: *${invNum}*\n` +
        `• Paket: *${customer.package?.name || '-'}*\n` +
        nominalLines +
        `• Jatuh Tempo: *${dueDate}*\n` +
        `• Link Pembayaran Online: ${payUrl}\n\n` +
        `Mohon dapat melakukan pembayaran sebelum tanggal jatuh tempo agar koneksi internet tetap lancar dan tidak terisolir. Terima kasih! 🙏`;

    return `https://wa.me/${p}?text=${encodeURIComponent(text)}`;
};

const getWhatsAppReceiptUrl = (customer) => {
    const p = cleanPhone(customer.phone);
    const inv = customer.current_invoice;
    const invNum = inv?.invoice_number || '-';
    const period = props.currentPeriod?.label || '';
    const paidLine = canViewNominal.value
        ? `• Total Dibayar: *${formatRupiah(inv?.total_paid || inv?.amount || 0)}*\n`
        : '';

    const text = `Terima kasih Kak *${customer.name}*!\n\nPembayaran tagihan internet periode *${period}* telah kami terima dengan rincian:\n` +
        `• No. Pelanggan: *${customer.customer_code}*\n` +
        `• No. Kwitansi: *${invNum}*\n` +
        paidLine +
        `• Status: *LUNAS (PAID)* ✅\n\n` +
        `Terima kasih telah setia berlangganan bersama kami. Selamat menikmati layanan internet berkecepatan tinggi! 🚀`;

    return `https://wa.me/${p}?text=${encodeURIComponent(text)}`;
};



// Isolir / Buka Isolir
const isolirProcessing = ref(null);
const toggleIsolir = (customer) => {
    const isSuspended = customer.is_suspended;
    const actionText = isSuspended ? 'Buka Isolir' : 'Isolir Layanan';
    const descText = isSuspended 
        ? `Buka isolir untuk ${customer.name}? Layanan internet pelanggan akan diaktifkan kembali di RADIUS.` 
        : `Isolir koneksi internet untuk ${customer.name}? Akses internet pelanggan akan dinonaktifkan sementara di RADIUS.`;

    Swal.fire({
        title: `${actionText}?`,
        text: descText,
        icon: isSuspended ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonColor: isSuspended ? '#059669' : '#9333ea',
        cancelButtonColor: '#64748b',
        confirmButtonText: `Ya, ${actionText}!`,
        cancelButtonText: 'Batal'
    }).then((res) => {
        if (res.isConfirmed) {
            isolirProcessing.value = customer.id;
            const routeName = isSuspended ? 'customers.unsuspend' : 'customers.suspend';
            
            router.post(route(routeName, customer.id), {}, {
                preserveScroll: true,
                onSuccess: () => {
                    isolirProcessing.value = null;
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil',
                        text: `Status layanan ${customer.name} berhasil diperbarui.`,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: () => {
                    isolirProcessing.value = null;
                    Swal.fire('Gagal', 'Terjadi kesalahan saat mengubah status isolir.', 'error');
                },
                onFinish: () => {
                    isolirProcessing.value = null;
                }
            });
        }
    });
};
</script>
