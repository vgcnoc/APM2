<template>
    <AppLayout title="Penagihan Pelanggan" subtitle="Menu untuk Penagih menerima pembayaran tagihan internet pelanggan">
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-3.5 pb-10 font-sans">
            
            <!-- Alert Messages -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/90 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs">
                ✅ {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash?.error" class="bg-rose-50 dark:bg-rose-950/60 border border-rose-200/90 dark:border-rose-800 text-rose-800 dark:text-rose-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs">
                ❌ {{ $page.props.flash.error }}
            </div>

            <!-- ── CARDS SECTION ── -->
            <div class="space-y-2.5">
                <!-- Executive Toggle Bar untuk Akun Admin / Finance (Global vs Setoran Saya) -->
                <div v-if="is_admin" class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 px-3.5 py-2 shadow-2xs flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-6 h-6 rounded-lg bg-slate-900 dark:bg-indigo-600 text-white inline-flex items-center justify-center text-[11px] shrink-0">📊</span>
                        <span class="text-[11px] font-extrabold text-slate-800 dark:text-slate-100 uppercase tracking-wider truncate">
                            {{ adminViewMode === 'global' ? 'Ringkasan Tagihan Global Perusahaan' : 'Nominal Terima Setoran Saya (Petugas)' }}
                        </span>
                    </div>

                    <div class="inline-flex p-0.5 bg-slate-100 dark:bg-slate-800 rounded-xl gap-1 text-[11px] font-bold border border-slate-200/70 dark:border-slate-700">
                        <button 
                            type="button"
                            @click="adminViewMode = 'global'"
                            class="px-2.5 py-1 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer"
                            :class="adminViewMode === 'global' ? 'bg-slate-900 dark:bg-indigo-600 text-white shadow-2xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                        >
                            <span>🏢 Global Perusahaan</span>
                        </button>
                        <button 
                            type="button"
                            @click="adminViewMode = 'collector'"
                            class="px-2.5 py-1 rounded-lg transition-all flex items-center gap-1.5 cursor-pointer"
                            :class="adminViewMode === 'collector' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                        >
                            <span>👤 Setoran Saya</span>
                        </button>
                    </div>
                </div>

                <!-- ── 1. KARTU KHUSUS TERIMA SETORAN (Horizontal Split-Rail Telemetry Tiles) ── -->
                <div v-if="!is_admin || adminViewMode === 'collector'">
                    <div class="ws-kpi-compact grid grid-cols-2 xl:grid-cols-4 gap-2.5">
                        
                        <!-- Card 1: Setoran Hari Ini (Tunai di Tangan / Menunggu Setor) -->
                        <div class="rounded-xl px-3 py-2 min-w-0 border bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2.5">
                            <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all" :class="(collector_stats?.today_pending_count || 0) > 0 ? 'animate-pulse' : ''"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 leading-none truncate">Di Tangan (Hari Ini)</span>
                                    <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800 leading-none shrink-0">Menunggu</span>
                                </div>
                                <div class="text-[15px] sm:text-[16px] font-black text-slate-900 dark:text-white leading-tight tabular-nums truncate mt-0.5">
                                    Rp {{ formatRupiah(collector_stats?.today_pending_amount || 0) }}
                                </div>
                                <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                                    <span class="truncate">{{ collector_stats?.today_pending_count || 0 }} Tagihan</span>
                                    <span class="text-amber-700 dark:text-amber-400 font-bold shrink-0">Fisik Tunai</span>
                                </div>
                            </div>
                            <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                        </div>

                        <!-- Card 2: Setoran Terverifikasi Hari Ini -->
                        <div class="rounded-xl px-3 py-2 min-w-0 border bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2.5">
                            <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-500 to-blue-600 shrink-0 transition-all"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400 leading-none truncate">Tervalidasi Hari Ini</span>
                                    <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200/80 dark:border-sky-800 leading-none shrink-0">Kasir</span>
                                </div>
                                <div class="text-[15px] sm:text-[16px] font-black text-sky-700 dark:text-sky-300 leading-tight tabular-nums truncate mt-0.5">
                                    Rp {{ formatRupiah(collector_stats?.today_verified_amount || 0) }}
                                </div>
                                <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                                    <span class="truncate">{{ collector_stats?.today_verified_count || 0 }} Setoran</span>
                                    <span class="text-sky-600 dark:text-sky-400 font-bold shrink-0">✓ Disetor</span>
                                </div>
                            </div>
                            <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                        </div>

                        <!-- Card 3: Total Terima Setoran Bulan Ini -->
                        <div class="rounded-xl px-3 py-2 min-w-0 border bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 shadow-2xs hover:shadow-sm transition-all relative overflow-hidden group flex items-center gap-2.5">
                            <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-violet-600 shrink-0 transition-all"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400 leading-none truncate">Setoran Bulan Ini</span>
                                    <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800 leading-none shrink-0">{{ currentMonthName }}</span>
                                </div>
                                <div class="text-[15px] sm:text-[16px] font-black text-indigo-700 dark:text-indigo-300 leading-tight tabular-nums truncate mt-0.5">
                                    Rp {{ formatRupiah(collector_stats?.month_amount || 0) }}
                                </div>
                                <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight">
                                    <span class="truncate">{{ collector_stats?.month_count || 0 }} Tagihan</span>
                                    <span class="text-indigo-600 dark:text-indigo-400 font-bold shrink-0">Akumulasi</span>
                                </div>
                            </div>
                            <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                        </div>

                        <!-- Card 4: Total Riwayat Penagihan (Executive Dark Spotlight) -->
                        <div class="rounded-xl px-3 py-2 min-w-0 border bg-slate-900 dark:bg-slate-950 border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2.5">
                            <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-400 to-teal-400 shrink-0 transition-all"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Total Riwayat</span>
                                    <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded bg-white/10 text-emerald-300 border border-white/10 leading-none shrink-0">Semua</span>
                                </div>
                                <div class="text-[15px] sm:text-[16px] font-black text-white leading-tight tabular-nums truncate mt-0.5">
                                    Rp {{ formatRupiah(collector_stats?.all_amount || 0) }}
                                </div>
                                <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-slate-400 font-medium leading-tight">
                                    <span class="truncate">{{ collector_stats?.all_count || 0 }} Transaksi</span>
                                    <Link href="/customer-settlements" class="text-emerald-300 hover:text-emerald-200 font-bold underline shrink-0">Rincian &rarr;</Link>
                                </div>
                            </div>
                            <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-emerald-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                        </div>

                    </div>
                </div>

                <!-- ── 2. KARTU GLOBAL MANAJEMEN (7 Horizontal Split-Rail Telemetry Tiles) ── -->
                <div v-if="is_admin && adminViewMode === 'global'" class="ws-kpi-compact grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-7 gap-2">
                    
                    <!-- Card 1: Belum Lunas -->
                    <div 
                        @click="switchTab('unpaid')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'unpaid'
                                ? 'bg-amber-50/85 dark:bg-amber-950/40 border-amber-400 dark:border-amber-500 ring-2 ring-amber-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 dark:hover:border-amber-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 leading-none truncate">Total Belum Lunas</span>
                                <span v-if="activeTab === 'unpaid'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-amber-500 text-white leading-none shrink-0">Aktif</span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-slate-900 dark:text-white leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.unpaid?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-amber-700/90 dark:text-amber-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.unpaid?.count || 0 }} Tagihan</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 2: Tunggakan Bulan Lalu -->
                    <div 
                        @click="switchTab('arrears')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'arrears'
                                ? 'bg-pink-50/90 dark:bg-pink-950/40 border-pink-400 dark:border-pink-500 ring-2 ring-pink-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-pink-300 dark:hover:border-pink-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-pink-500 to-rose-600 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-pink-700 dark:text-pink-400 leading-none truncate">Tunggakan Lalu</span>
                                <span v-if="activeTab === 'arrears'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-pink-600 text-white leading-none shrink-0">Aktif</span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-pink-700 dark:text-pink-300 leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.arrears?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-pink-700/85 dark:text-pink-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.arrears?.count || 0 }} Menunggak</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-pink-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 2: Bayar Sebagian -->
                    <div 
                        @click="switchTab('partial')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'partial'
                                ? 'bg-sky-50/85 dark:bg-sky-950/40 border-sky-400 dark:border-sky-500 ring-2 ring-sky-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-sky-300 dark:hover:border-sky-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-500 to-blue-600 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400 leading-none truncate">Bayar Sebagian</span>
                                <span v-if="activeTab === 'partial'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-sky-600 text-white leading-none shrink-0">Aktif</span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-sky-700 dark:text-sky-300 leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.partial?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-sky-700/85 dark:text-sky-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.partial?.count || 0 }} Tagihan</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 3: Janji Bayar -->
                    <div 
                        @click="switchTab('promise')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'promise'
                                ? 'bg-purple-50/85 dark:bg-purple-950/40 border-purple-400 dark:border-purple-500 ring-2 ring-purple-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-purple-300 dark:hover:border-purple-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-purple-500 to-fuchsia-600 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-purple-700 dark:text-purple-400 leading-none truncate">Janji Bayar</span>
                                <span v-if="activeTab === 'promise'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-purple-600 text-white leading-none shrink-0">Aktif</span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-purple-700 dark:text-purple-300 leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.promise?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-purple-700/85 dark:text-purple-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.promise?.count || 0 }} Pelanggan</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-purple-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 4: Lewat Jatuh Tempo (Nunggak) -->
                    <div 
                        @click="switchTab('overdue')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'overdue'
                                ? 'bg-rose-50/90 dark:bg-rose-950/40 border-rose-400 dark:border-rose-500 ring-2 ring-rose-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-rose-300 dark:hover:border-rose-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-rose-500 to-red-600 shrink-0 transition-all" :class="(stats?.overdue?.count || 0) > 0 ? 'animate-pulse' : ''"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400 leading-none truncate">Lewat Jatuh Tempo</span>
                                <span v-if="activeTab === 'overdue'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-rose-600 text-white leading-none shrink-0">Aktif</span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-rose-700 dark:text-rose-300 leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.overdue?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-rose-700/85 dark:text-rose-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.overdue?.count || 0 }} Bulan Ini</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-rose-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 5: Sudah Lunas -->
                    <div 
                        @click="switchTab('paid')"
                        class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                        :class="[
                            activeTab === 'paid'
                                ? 'bg-emerald-50/90 dark:bg-emerald-950/40 border-emerald-400 dark:border-emerald-500 ring-2 ring-emerald-500/30 shadow-sm'
                                : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 dark:hover:border-emerald-600 shadow-2xs hover:shadow-sm'
                        ]"
                    >
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-500 to-teal-600 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 leading-none truncate">Sudah Lunas</span>
                                <div class="flex items-center gap-1 shrink-0">
                                    <span v-if="paid_period_badge" class="text-[8.5px] font-bold px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/70 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 leading-none">
                                        {{ paid_period_badge }}
                                    </span>
                                    <span v-if="activeTab === 'paid'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-emerald-600 text-white leading-none">Aktif</span>
                                </div>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-emerald-700 dark:text-emerald-300 leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.paid?.total || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-emerald-700/85 dark:text-emerald-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.paid?.count || 0 }} Lunas</span>
                                <span class="font-bold shrink-0">&rarr;</span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                    </div>

                    <!-- Card 6: Hari Ini (Global) - Executive Dark Spotlight -->
                    <div class="rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border bg-slate-900 dark:bg-slate-950 border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2">
                        <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-400 to-cyan-400 shrink-0 transition-all"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Hari Ini (Global)</span>
                                <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded-md bg-white/10 text-indigo-200 border border-white/10 leading-none shrink-0">
                                    {{ new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) }}
                                </span>
                            </div>
                            <div class="text-[14px] sm:text-[15px] font-black text-white leading-tight tabular-nums truncate mt-0.5">
                                Rp {{ formatRupiah(stats?.today?.verified_amount || 0) }}
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-1 text-[10px] text-slate-400 font-medium leading-tight">
                                <span class="truncate">{{ stats?.today?.verified_count || 0 }} Lunas</span>
                                <span v-if="stats?.today?.pending_amount > 0" class="text-[8.5px] text-amber-200 font-bold bg-amber-500/20 px-1 py-0.5 rounded border border-amber-400/30 leading-none shrink-0 tabular-nums">
                                    +{{ formatRupiah(stats.today.pending_amount) }}
                                </span>
                            </div>
                        </div>
                        <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-indigo-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                    </div>

                </div>
            </div>

            <!-- ── FILTER BAR (COLLAPSIBLE) ── -->
            <CollapsibleFilterPanel
                title="Filter Wilayah, Periode & Tanggal"
                :active-count="drawerFiltersCount"
                :default-open="false"
                @reset="resetFilters"
            >
                <template #toolbar>
                    <div class="relative w-full">
                        <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-gray-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input
                            type="text"
                            v-model="filterForm.search"
                            @input="handleSearchInput"
                            placeholder="Cari nama, telp, alamat, invoice..."
                            class="block w-full pl-8 pr-3 text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors"
                        />
                    </div>
                </template>

                <template #actions>
                    <select
                        v-model="exportScope"
                        class="text-xs font-bold rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/80 dark:bg-slate-800 text-gray-800 dark:text-slate-100 py-1.5 pl-3 pr-7 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 cursor-pointer"
                        title="Pilih jenis laporan yang ingin dicetak atau diunduh sebagai PDF"
                    >
                        <option value="active">📋 Daftar Tagihan (Tab Aktif)</option>
                        <option value="collector_sheet">📝 Lembar Kerja Kolektor</option>
                        <option value="my_collections">💰 Rekap Setoran Saya</option>
                        <option value="all_summary">📊 Ringkasan Lengkap</option>
                    </select>

                    <button
                        type="button"
                        @click="openExportReport('print')"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white shadow-xs transition-all cursor-pointer whitespace-nowrap active:scale-95"
                        title="Buka pratinjau cetak (Print) sesuai filter & cakupan"
                    >
                        <span>🖨️ Print</span>
                    </button>

                    <button
                        type="button"
                        @click="openExportReport('pdf')"
                        class="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white shadow-xs transition-all cursor-pointer whitespace-nowrap"
                        title="Download file PDF resmi sesuai filter & cakupan"
                    >
                        <span>📄 PDF</span>
                    </button>
                </template>

                <template #filters>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6 gap-2.5 items-end">
                        <!-- Filter Bulan / Periode -->
                        <div class="min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1 flex items-center justify-between gap-1">
                                <span class="truncate">Bulan / Periode</span>
                                <span v-if="filterForm.period && filterForm.period !== 'all'" class="text-[9px] font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200 shrink-0">
                                    Per Bulan
                                </span>
                            </label>
                            <select
                                v-model="filterForm.period"
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Bulan Ini (Lunas {{ current_month_short || 'Berjalan' }})</option>
                                <option v-for="p in available_periods" :key="p.value" :value="p.value">
                                    {{ p.label }}
                                </option>
                                <option value="all">Semua Bulan (Akumulasi)</option>
                            </select>
                        </div>

                        <!-- Filter Area / Wilayah -->
                        <div class="min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                Wilayah / Area
                            </label>
                            <select
                                v-model="filterForm.area_id"
                                @change="onAreaChange"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Wilayah / Area</option>
                                <option v-for="area in areas" :key="area.id" :value="area.id">
                                    {{ area.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Desa / Kelurahan -->
                        <div class="min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1 flex items-center justify-between gap-1">
                                <span class="truncate">Desa / Kelurahan</span>
                                <span v-if="filterForm.area_id" class="text-[9px] font-bold text-indigo-600 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200 shrink-0">
                                    Sesuai Area
                                </span>
                            </label>
                            <select
                                v-model="filterForm.desa"
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Desa / Kelurahan</option>
                                <option v-if="filterForm.area_id && availableDesas.length === 0" disabled value="">
                                    (Belum ada desa di area ini)
                                </option>
                                <option v-for="d in availableDesas" :key="d" :value="d">
                                    {{ d }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Tanggal Mulai -->
                        <div class="min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                {{ activeTab === 'paid' ? 'Tgl Bayar Dari' : (activeTab === 'promise' ? 'Tgl Janji Dari' : 'Jatuh Tempo Dari') }}
                            </label>
                            <input
                                type="date"
                                v-model="filterForm.start_date"
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>

                        <!-- Filter Tanggal Selesai -->
                        <div class="min-w-0">
                            <label class="block text-[11px] font-bold uppercase tracking-wider text-gray-500 mb-1">
                                Sampai Dengan
                            </label>
                            <input
                                type="date"
                                v-model="filterForm.end_date"
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-800 text-gray-900 dark:text-slate-100 focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button
                                v-if="hasActiveFilters"
                                type="button"
                                @click="resetFilters"
                                class="w-full px-3 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold rounded-xl transition-colors whitespace-nowrap shadow-2xs cursor-pointer"
                                title="Reset semua filter"
                            >
                                ↺ Reset Filter
                            </button>
                        </div>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- ── TABLE SECTION ── -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-hidden min-w-0">
                <!-- Table Header with Tabs -->
                <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80 flex flex-col xl:flex-row items-start xl:items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <h3 class="text-sm sm:text-[15px] font-extrabold text-slate-900 dark:text-white flex flex-wrap items-center gap-2 tracking-tight">
                            <span>Daftar Tagihan Pelanggan</span>
                            <span 
                                class="text-[10.5px] font-bold px-2 py-0.5 rounded-full border"
                                :class="{
                                    'bg-amber-50 text-amber-700 border-amber-200/80': activeTab === 'unpaid',
                                    'bg-pink-50 text-pink-700 border-pink-200/80': activeTab === 'arrears',
                                    'bg-sky-50 text-sky-700 border-sky-200/80': activeTab === 'partial',
                                    'bg-purple-50 text-purple-700 border-purple-200/80': activeTab === 'promise',
                                    'bg-rose-50 text-rose-700 border-rose-200/80': activeTab === 'overdue',
                                    'bg-emerald-50 text-emerald-700 border-emerald-200/80': activeTab === 'paid',
                                }"
                            >
                                {{ 
                                    activeTab === 'unpaid' ? 'Belum Lunas' : 
                                    activeTab === 'arrears' ? 'Tunggakan Bulan Lalu' :
                                    activeTab === 'partial' ? 'Bayar Sebagian' :
                                    activeTab === 'promise' ? 'Janji Bayar' :
                                    activeTab === 'overdue' ? 'Lewat Jatuh Tempo (Bulan Ini)' : 'Sudah Lunas' 
                                }}
                            </span>
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Menampilkan data invoice sesuai tab dan filter yang aktif
                        </p>
                    </div>
                    
                    <!-- Tabs Switcher -->
                    <div class="flex bg-slate-100/90 dark:bg-slate-800 p-1 rounded-xl w-full xl:w-auto max-w-full overflow-x-auto overscroll-x-contain gap-1 border border-slate-200/70 dark:border-slate-700">
                        <button 
                            type="button"
                            @click="switchTab('unpaid')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'unpaid' ? 'bg-slate-900 dark:bg-indigo-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Belum Lunas</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'unpaid' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.unpaid?.count || 0 }}
                            </span>
                        </button>
                        <button 
                            type="button"
                            @click="switchTab('arrears')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'arrears' ? 'bg-pink-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Tunggakan Bulan Lalu</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'arrears' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.arrears?.count || 0 }}
                            </span>
                        </button>
                        <button 
                            type="button"
                            @click="switchTab('overdue')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'overdue' ? 'bg-rose-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Lewat Jatuh Tempo (Bulan Ini)</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'overdue' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.overdue?.count || 0 }}
                            </span>
                        </button>
                        <button 
                            type="button"
                            @click="switchTab('partial')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'partial' ? 'bg-sky-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Bayar Sebagian</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'partial' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.partial?.count || 0 }}
                            </span>
                        </button>
                        <button 
                            type="button"
                            @click="switchTab('promise')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'promise' ? 'bg-purple-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Janji Bayar</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'promise' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.promise?.count || 0 }}
                            </span>
                        </button>
                        <button 
                            type="button"
                            @click="switchTab('paid')" 
                            class="px-2.5 py-1 text-[11.5px] font-bold rounded-lg transition-all flex items-center justify-center gap-1.5 whitespace-nowrap shrink-0 cursor-pointer"
                            :class="activeTab === 'paid' ? 'bg-emerald-600 text-white shadow-2xs' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'">
                            <span>Sudah Lunas</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="activeTab === 'paid' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300'">
                                {{ stats?.paid?.count || 0 }}
                            </span>
                        </button>
                    </div>
                </div>

                <!-- Table Content -->
                <div class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-800">
                        <thead class="bg-slate-50/85 dark:bg-slate-900/70">
                            <tr>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">No. Tagihan</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Pelanggan / Wilayah</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total / Sisa</th>
                                <th scope="col" class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">
                                    <span v-if="activeTab === 'paid'">Tgl Bayar Lunas</span>
                                    <span v-else-if="activeTab === 'promise'">Tgl Janji Bayar</span>
                                    <span v-else>Jatuh Tempo</span>
                                </th>
                                <th scope="col" class="px-4 py-2.5 text-right text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white divide-y divide-gray-200">
                            <tr v-for="inv in invoices.data" :key="inv.id" class="hover:bg-gray-50/50 transition-colors">
                                <!-- No. Tagihan -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900">{{ inv.invoice_number }}</div>
                                    <div class="flex items-center gap-1.5 mt-0.5">
                                        <span v-if="inv.status === 'unpaid'" class="bg-red-50 text-red-700 px-2 py-0.5 rounded text-[11px] font-bold border border-red-200">Belum Lunas</span>
                                        <span v-else-if="inv.status === 'partial'" class="bg-yellow-50 text-yellow-700 px-2 py-0.5 rounded text-[11px] font-bold border border-yellow-200">Sebagian</span>
                                        <span v-else-if="inv.status === 'paid'" class="bg-green-50 text-green-700 px-2 py-0.5 rounded text-[11px] font-bold border border-green-200">Lunas</span>
                                        <span v-if="inv.period_label" class="text-[11px] text-gray-500 font-medium">({{ inv.period_label }})</span>
                                    </div>
                                </td>

                                <!-- Pelanggan / Wilayah -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <button 
                                        type="button" 
                                        @click="openCustomerModal(inv.customer_details || inv.customer)"
                                        class="group text-left inline-flex items-center gap-1.5 focus:outline-hidden hover:opacity-90"
                                        title="Klik untuk melihat koordinat GPS, foto KTP, dan foto rumah pelanggan"
                                    >
                                        <span class="text-sm font-bold text-indigo-600 group-hover:text-indigo-800 group-hover:underline">
                                            {{ inv.customer?.name || 'Unknown' }}
                                        </span>
                                        <span class="inline-flex items-center justify-center w-4 h-4 rounded-full bg-indigo-50 group-hover:bg-indigo-100 text-[10px] text-indigo-600 font-bold border border-indigo-200 transition-colors shadow-2xs">
                                            ℹ️
                                        </span>
                                    </button>
                                    <div class="text-xs text-gray-500 flex items-center gap-2 mt-0.5">
                                        <span>{{ inv.customer?.phone || '-' }}</span>
                                        <span v-if="inv.customer?.area_model?.name || inv.customer?.area" class="text-[10px] bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded font-medium border border-slate-200/60">
                                            📍 {{ inv.customer?.area_model?.name || inv.customer?.area }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Total / Sisa -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-xs font-medium text-gray-500">Total: Rp {{ formatRupiah(inv.amount) }}</div>
                                    <div class="text-sm font-black text-indigo-600 mt-0.5">Sisa: Rp {{ formatRupiah(inv.remaining) }}</div>
                                    <div v-if="inv.pending_amount > 0" class="mt-1 flex items-center gap-1.5 bg-yellow-50 text-yellow-700 px-2 py-0.5 rounded-md text-[10px] font-bold border border-yellow-200 w-max">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        Pending: Rp {{ formatRupiah(inv.pending_amount) }}
                                    </div>
                                </td>

                                <!-- Tanggal -->
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                                    <template v-if="activeTab === 'paid'">
                                        <div class="font-medium text-gray-900">
                                            {{ inv.payments?.length ? new Date(Math.max(...inv.payments.map(p => new Date(p.payment_date)))).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) : '-' }}
                                        </div>
                                    </template>
                                    <template v-else-if="activeTab === 'promise'">
                                        <div class="font-bold text-purple-700 flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            {{ inv.promise_date ? new Date(inv.promise_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) : '-' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 mt-0.5">
                                            Tempo: {{ new Date(inv.due_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) }}
                                        </div>
                                    </template>
                                    <template v-else>
                                        <div class="font-medium text-gray-900">{{ new Date(inv.due_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) }}</div>
                                        <div v-if="inv.status !== 'paid'" :class="getDueDuration(inv.due_date).class" class="text-[11px] font-bold mt-1">
                                            {{ getDueDuration(inv.due_date).text }}
                                        </div>
                                        <div v-if="inv.promise_date && inv.status !== 'paid'" class="mt-1 flex items-center gap-1 bg-purple-50 text-purple-800 px-2 py-0.5 rounded-md text-[10px] font-bold border border-purple-200 w-max">
                                            <svg class="w-3 h-3 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            Janji: {{ new Date(inv.promise_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) }}
                                        </div>
                                    </template>
                                </td>

                                <!-- Aksi -->
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <!-- Tombol Terima Uang (Jika belum lunas & sisa > 0) -->
                                        <button 
                                            v-if="canCollect && inv.status !== 'paid' && inv.effective_remaining > 0" 
                                            type="button"
                                            @click="openModal(inv)" 
                                            class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-xl shadow-xs transition-all hover:shadow text-xs font-bold ring-1 ring-indigo-700/50"
                                        >
                                            💰 Terima Uang
                                        </button>
                                        <span v-else-if="canCollect && inv.status !== 'paid' && inv.effective_remaining <= 0" class="text-[11px] font-bold text-amber-600 bg-amber-50 px-2.5 py-1 rounded-lg border border-amber-200">
                                            Menunggu Validasi
                                        </span>

                                        <!-- Tombol Janji Bayar (Jika belum lunas) -->
                                        <button 
                                            v-if="canPromise && inv.status !== 'paid'" 
                                            type="button"
                                            @click="openPromiseModal(inv)" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all border shadow-2xs"
                                            :class="inv.promise_date ? 'bg-amber-100 hover:bg-amber-200 text-amber-900 border-amber-300' : 'bg-amber-50 hover:bg-amber-100 text-amber-700 border-amber-200'"
                                            title="Atur / Ubah Janji Bayar"
                                        >
                                            <svg class="w-3.5 h-3.5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span>{{ inv.promise_date ? 'Ubah Janji' : 'Janji Bayar' }}</span>
                                        </button>

                                        <!-- Tombol Cetak & PDF Nota / Kwitansi -->
                                        <a
                                            :href="`/customer-billing/${inv.id}/print?mode=print`"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            :title="inv.status === 'paid' ? 'Cetak Kwitansi Pembayaran' : 'Cetak Nota Tagihan Invoice'"
                                        >
                                            <span>🖨️</span>
                                            <span>{{ inv.status === 'paid' ? 'Kwitansi' : 'Nota' }}</span>
                                        </a>
                                        <a
                                            :href="`/customer-billing/${inv.id}/print?mode=pdf`"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            :title="inv.status === 'paid' ? 'Download PDF Kwitansi Pembayaran' : 'Download PDF Nota Tagihan Invoice'"
                                        >
                                            <span>📄</span>
                                            <span>PDF</span>
                                        </a>

                                        <!-- Tombol Cetak & PDF Surat Janji Bayar -->
                                        <a 
                                            v-if="inv.promise_date"
                                            :href="'/customer-billing/' + inv.id + '/print-promise'" 
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            title="Cetak Surat Komitmen Janji Bayar"
                                        >
                                            <svg class="w-3.5 h-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Surat</span>
                                        </a>
                                        <a 
                                            v-if="inv.promise_date"
                                            :href="'/customer-billing/' + inv.id + '/print-promise?mode=pdf'" 
                                            target="_blank"
                                            class="inline-flex items-center gap-1 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-300 px-2 py-1.5 rounded-xl text-xs font-bold transition-all shadow-2xs"
                                            title="Download PDF Surat Komitmen Janji Bayar"
                                        >
                                            <span>📄 PDF Surat</span>
                                        </a>

                                        <!-- Status Lunas jika Paid -->
                                        <span v-if="inv.status === 'paid'" class="text-green-700 font-bold text-xs bg-green-50 px-2.5 py-1.5 rounded-lg border border-green-200">
                                            ✓ Lunas
                                        </span>

                                        <!-- Tombol Rollback (Hanya untuk Admin / Finance / pemilik izin rollback atau pembatalan setoran) -->
                                        <button 
                                            v-if="canRollback && (inv.status === 'paid' || inv.status === 'partial' || (inv.payments && inv.payments.length > 0))" 
                                            type="button"
                                            @click="rollbackInvoice(inv)" 
                                            class="inline-flex items-center gap-1 bg-rose-50 hover:bg-rose-100 text-rose-700 px-2.5 py-1.5 rounded-xl border border-rose-200 text-xs font-bold transition-all shadow-2xs hover:border-rose-300"
                                            title="Batalkan pembayaran / Rollback status invoice"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                            <span>Rollback</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!invoices.data.length">
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500">
                                    <svg class="w-10 h-10 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <p class="font-medium text-gray-600">Tidak ada tagihan yang cocok dengan filter</p>
                                    <p class="text-xs text-gray-400 mt-1">Coba ubah tanggal, pilihan wilayah, atau kata kunci pencarian Anda</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div v-if="invoices.links && invoices.links.length > 3" class="px-6 py-4 bg-gray-50/50 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="text-xs text-gray-500">
                        Menampilkan <span class="font-bold">{{ invoices.from || 0 }}</span> - <span class="font-bold">{{ invoices.to || 0 }}</span> dari <span class="font-bold">{{ invoices.total || 0 }}</span> tagihan
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Link 
                            v-for="(link, i) in invoices.links" 
                            :key="i" 
                            :href="link.url || '#'" 
                            v-html="link.label"
                            class="px-3 py-1.5 text-xs rounded-lg border transition-all"
                            :class="[
                                link.active ? 'bg-indigo-600 text-white font-bold border-indigo-600 shadow-sm' : 'bg-white text-gray-600 hover:bg-gray-50 border-gray-200',
                                !link.url ? 'opacity-40 pointer-events-none' : ''
                            ]"
                        />
                    </div>
                </div>

            </div>
        </div>

        <!-- Collect Modal -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4">
            <div class="fixed inset-0 bg-gray-500 bg-opacity-75 transition-opacity" @click="showModal = false"></div>
            <div class="relative z-10 bg-white rounded-2xl text-left overflow-hidden shadow-xl transform transition-all sm:max-w-lg w-full max-h-[90vh] flex flex-col">
                <div class="bg-white p-4 sm:p-6 overflow-y-auto flex-1">
                    <h3 class="text-base sm:text-lg leading-6 font-bold text-gray-900 mb-2 break-words">Penerimaan Uang - {{ selectedInvoice.invoice_number }}</h3>
                    <div class="bg-indigo-50 border border-indigo-100 p-3 rounded-xl mb-4">
                        <p class="text-[11px] text-indigo-600 uppercase font-bold tracking-wider mb-1">Sisa Tagihan Bisa Diterima</p>
                        <p class="font-black text-xl sm:text-2xl text-indigo-700 break-words">Rp {{ formatRupiah(selectedInvoice.effective_remaining) }}</p>
                        <p v-if="selectedInvoice.pending_amount > 0" class="text-xs text-yellow-600 mt-2 flex items-start gap-1">
                            <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>Ada pembayaran Rp {{ formatRupiah(selectedInvoice.pending_amount) }} sedang menunggu validasi admin.</span>
                        </p>
                    </div>
                    
                    <!-- History Area -->
                    <div v-if="selectedInvoice.payments && selectedInvoice.payments.length > 0" class="mb-4 bg-gray-50 p-3 rounded-xl border border-gray-100">
                        <p class="text-xs font-bold text-gray-700 mb-2 uppercase tracking-wide">Riwayat Cicilan/Pembayaran</p>
                        <ul class="space-y-2">
                            <li v-for="pay in selectedInvoice.payments" :key="pay.id" class="flex flex-wrap justify-between items-center gap-1 text-sm border-b border-gray-200 pb-1 last:border-0 last:pb-0">
                                <div>
                                    <span class="font-semibold text-gray-800">Rp {{ formatRupiah(pay.amount) }}</span>
                                    <span class="text-xs text-gray-500 ml-2">({{ new Date(pay.payment_date).toLocaleDateString('id-ID') }})</span>
                                </div>
                                <span v-if="pay.status === 'verified'" class="text-xs font-bold text-green-600 bg-green-50 px-2 py-0.5 rounded">Lunas</span>
                                <span v-else-if="pay.status === 'pending'" class="text-xs font-bold text-yellow-600 bg-yellow-50 px-2 py-0.5 rounded">Menunggu Val.</span>
                            </li>
                        </ul>
                    </div>
                    
                    <form @submit.prevent="submitCollection" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Tanggal Penerimaan</label>
                            <input type="date" v-model="form.payment_date" class="mt-1 block w-full border-gray-300 rounded-xl" required>
                        </div>
                        <!-- Pilihan Jenis Pembayaran (Penuh vs Sebagian) -->
                        <div>
                            <label class="block text-[11px] uppercase tracking-wider font-bold text-gray-600 mb-2">Tipe Pembayaran</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button 
                                    type="button" 
                                    @click="setPaymentType('full')"
                                    class="p-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-2 transition-all cursor-pointer"
                                    :class="paymentType === 'full' 
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-200' 
                                        : 'bg-gray-50 hover:bg-gray-100 text-gray-700 border-gray-200'"
                                >
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span>Bayar Lunas (Penuh)</span>
                                </button>
                                <button 
                                    type="button" 
                                    @click="setPaymentType('partial')"
                                    class="p-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-2 transition-all cursor-pointer"
                                    :class="paymentType === 'partial' 
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-200' 
                                        : 'bg-gray-50 hover:bg-gray-100 text-gray-700 border-gray-200'"
                                >
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    <span>Bayar Sebagian (Cicil)</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] uppercase tracking-wider font-bold text-gray-600 mb-1">
                                Nominal Diterima (Rp) <span class="text-red-500">*</span>
                            </label>
                            <input 
                                type="number" 
                                v-model="form.amount" 
                                :min="Math.min(1000, Math.max(1, Number(selectedInvoice.effective_remaining || 1)))"
                                :max="selectedInvoice.effective_remaining"
                                class="block w-full border-gray-200 bg-gray-50 focus:bg-white rounded-xl font-bold text-lg px-4 py-2.5" 
                                required 
                            />

                            <!-- Kalkulasi Sisa untuk Pembayaran Sebagian -->
                            <div v-if="paymentType === 'partial'" class="mt-2.5 p-3 bg-amber-50/80 border border-amber-200 rounded-xl space-y-1 text-xs">
                                <div class="flex flex-wrap justify-between gap-1 text-gray-600">
                                    <span>Total Sisa Saat Ini:</span>
                                    <span class="font-bold font-mono">Rp {{ formatRupiah(selectedInvoice.effective_remaining) }}</span>
                                </div>
                                <div class="flex flex-wrap justify-between gap-1 text-indigo-700">
                                    <span>Nominal Dibayar Sekarang:</span>
                                    <span class="font-bold font-mono">- Rp {{ formatRupiah(form.amount || 0) }}</span>
                                </div>
                                <div class="border-t border-amber-200 pt-1 flex flex-wrap justify-between gap-1 font-bold" :class="remainingAfterPartial > 0 ? 'text-amber-800' : 'text-green-700'">
                                    <span>Sisa Tagihan Berikutnya:</span>
                                    <span class="font-mono">Rp {{ formatRupiah(Math.max(0, remainingAfterPartial)) }}</span>
                                </div>
                                <p v-if="remainingAfterPartial > 0" class="text-[10px] text-amber-700 mt-0.5">
                                    ℹ️ Tagihan ini akan berstatus <strong>Bayar Sebagian (Partial)</strong> hingga sisa Rp {{ formatRupiah(remainingAfterPartial) }} dilunasi.
                                </p>
                                <p v-else class="text-[10px] text-green-700 mt-0.5 font-bold">
                                    ✓ Nominal ini akan melunasi seluruh tagihan.
                                </p>
                            </div>
                            <div v-else class="flex flex-wrap justify-between items-center gap-1.5 mt-1.5 text-xs text-gray-500">
                                <span>Pembayaran penuh akan melunasi seluruh sisa tagihan.</span>
                                <button type="button" @click="form.amount = selectedInvoice.effective_remaining" class="text-[11px] font-bold text-indigo-600 hover:text-indigo-800 bg-indigo-50 px-2 py-0.5 rounded cursor-pointer shrink-0">Isi Penuh</button>
                            </div>
                        </div>

                        <!-- Kontrol Status Internet Pelanggan (Nyalakan / Matikan Internet — Sync MikroTik & RADIUS) -->
                        <div class="rounded-2xl border border-gray-200 dark:border-slate-700 bg-gray-50/70 dark:bg-slate-800/60 p-3.5 space-y-2.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-[11px] uppercase tracking-wider font-bold text-gray-700 dark:text-slate-200 flex items-center gap-1.5">
                                    <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                    <span>Kontrol Koneksi Internet</span>
                                </label>
                                <span
                                    class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border"
                                    :class="selectedInvoice?.customer?.connection_disabled || selectedInvoice?.customer?.service_status === 'isolir'
                                        ? 'bg-slate-100 text-slate-700 border-slate-300'
                                        : (selectedInvoice?.customer?.status === 'suspended'
                                            ? 'bg-rose-100 text-rose-700 border-rose-200'
                                            : 'bg-emerald-100 text-emerald-700 border-emerald-200')"
                                >
                                    <span
                                        class="w-1.5 h-1.5 rounded-full"
                                        :class="selectedInvoice?.customer?.connection_disabled || selectedInvoice?.customer?.service_status === 'isolir'
                                            ? 'bg-slate-500'
                                            : (selectedInvoice?.customer?.status === 'suspended' ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500')"
                                    ></span>
                                    {{ selectedInvoice?.customer?.connection_disabled || selectedInvoice?.customer?.service_status === 'isolir'
                                        ? 'Diblokir Manual'
                                        : (selectedInvoice?.customer?.status === 'suspended' ? 'Saat Ini Terisolir' : 'Saat Ini Aktif') }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5">
                                <!-- Opsi Nyalakan Internet -->
                                <label class="cursor-pointer relative">
                                    <input type="radio" v-model="form.internet_action" value="on" class="peer sr-only" />
                                    <div class="h-full rounded-xl border-2 border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5 flex flex-col items-center text-center gap-1 transition-all hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:bg-emerald-50/80 dark:peer-checked:bg-emerald-950/40 peer-checked:ring-1 peer-checked:ring-emerald-500 cursor-pointer">
                                        <div class="w-7 h-7 rounded-full bg-emerald-100 dark:bg-emerald-900/60 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                        </div>
                                        <div>
                                            <div class="text-xs font-extrabold text-gray-800 dark:text-slate-100 peer-checked:text-emerald-800 dark:peer-checked:text-emerald-300">Nyalakan Internet</div>
                                            <div class="text-[10px] text-gray-400 peer-checked:text-emerald-700 font-medium leading-tight mt-0.5">
                                                {{ remainingAfterPartial > 0 ? 'Buka isolir (Kompensasi cicil)' : 'Buka isolir & aktifkan' }}
                                            </div>
                                        </div>
                                    </div>
                                </label>

                                <!-- Opsi Matikan Internet -->
                                <label class="cursor-pointer relative">
                                    <input type="radio" v-model="form.internet_action" value="off" class="peer sr-only" />
                                    <div class="h-full rounded-xl border-2 border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 p-2.5 flex flex-col items-center text-center gap-1 transition-all hover:border-rose-300 peer-checked:border-rose-500 peer-checked:bg-rose-50/80 dark:peer-checked:bg-rose-950/40 peer-checked:ring-1 peer-checked:ring-rose-500 cursor-pointer">
                                        <div class="w-7 h-7 rounded-full bg-rose-100 dark:bg-rose-900/60 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                        </div>
                                        <div>
                                            <div class="text-xs font-extrabold text-gray-800 dark:text-slate-100 peer-checked:text-rose-800 dark:peer-checked:text-rose-300">Matikan Internet</div>
                                            <div class="text-[10px] text-gray-400 peer-checked:text-rose-700 font-medium leading-tight mt-0.5">
                                                {{ selectedInvoice?.customer?.status === 'suspended' ? 'Tetap isolir (Suspend)' : 'Isolir / matikan sekarang' }}
                                            </div>
                                        </div>
                                    </div>
                                </label>
                            </div>

                            <!-- Info Cerdas Status Sinkronisasi -->
                            <div
                                v-if="selectedInvoice?.customer?.connection_disabled || selectedInvoice?.customer?.service_status === 'isolir'"
                                class="text-[10px] font-semibold text-slate-700 bg-slate-100 border border-slate-200 rounded-lg px-2.5 py-1.5 leading-snug"
                            >
                                ⚠️ Pelanggan sedang diblokir manual / status layanan isolir khusus. Pembayaran tidak akan mencabut blokir manual tersebut.
                            </div>
                            <div
                                v-else
                                class="text-[10px] font-semibold rounded-lg px-2.5 py-1.5 leading-snug border"
                                :class="form.internet_action === 'on'
                                    ? 'bg-emerald-50/80 text-emerald-800 border-emerald-200'
                                    : 'bg-rose-50/80 text-rose-800 border-rose-200'"
                            >
                                <template v-if="form.internet_action === 'on'">
                                    🟢 Internet pelanggan akan <strong>langsung dinyalakan</strong> &amp; disinkronkan ke MikroTik/RADIUS
                                    <span v-if="remainingAfterPartial > 0"> (dilindungi dari auto-isolir periode ini)</span>.
                                    <span v-if="!form.is_direct_payment"> Jika setoran dibatalkan kasir saat validasi, isolir akan aktif kembali otomatis.</span>
                                </template>
                                <template v-else>
                                    🔴 Internet pelanggan akan <strong>dimatikan / tetap terisolir</strong> di MikroTik &amp; RADIUS sampai diaktifkan kembali.
                                </template>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Metode Bayar</label>
                            <select v-model="form.payment_method" class="mt-1 block w-full border-gray-300 rounded-xl" required>
                                <option value="cash">Tunai (Cash)</option>
                                <option value="transfer">Transfer Bank</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Catatan</label>
                            <textarea v-model="form.notes" rows="2" class="mt-1 block w-full border-gray-300 rounded-xl"></textarea>
                        </div>
                        <!-- Khusus Admin/Kasir: opsi pembayaran langsung di kantor -->
                        <div v-if="is_admin" class="flex items-start bg-indigo-50 p-3 rounded-xl border border-indigo-100">
                            <div class="flex items-center h-5">
                                <input id="direct" v-model="form.is_direct_payment" type="checkbox" class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded">
                            </div>
                            <div class="ml-3 text-sm">
                                <label for="direct" class="font-medium text-indigo-900">Pembayaran Langsung di Kantor (Kasir/Admin)</label>
                                <p class="text-indigo-700 text-xs mt-0.5">Mencentang ini akan langsung melunaskan tagihan (khusus kasir/admin saat uang tunai sudah diterima di kantor).</p>
                            </div>
                        </div>

                        <!-- Info untuk Teknisi / Kolektor Lapangan -->
                        <div v-else class="flex items-start bg-amber-50 p-3 rounded-xl border border-amber-200 text-xs text-amber-800">
                            <span class="mr-2 text-sm">ℹ️</span>
                            <p>Setoran lapangan yang Anda catat akan berstatus <strong>Pending (Menunggu Validasi)</strong>. Tagihan pelanggan akan resmi lunas setelah setoran disetujui oleh Admin / Kasir kantor.</p>
                        </div>
                    </form>
                </div>
                <div v-if="Object.keys(form.errors).length > 0" class="bg-rose-50 px-4 py-2.5 sm:px-6 border-t border-rose-200 text-xs text-rose-700 font-semibold space-y-0.5 shrink-0">
                    <p v-for="(err, key) in form.errors" :key="'collect-err-' + key">{{ err }}</p>
                </div>
                <div class="bg-gray-50 px-4 py-3 sm:px-6 flex flex-col-reverse sm:flex-row sm:justify-end gap-2 shrink-0 border-t border-gray-100">
                    <button type="button" @click="showModal = false" class="w-full inline-flex justify-center rounded-xl border border-gray-300 shadow-sm px-4 py-2 bg-white text-sm font-medium text-gray-700 hover:bg-gray-50 sm:w-auto">
                        Batal
                    </button>
                    <button type="button" @click="submitCollection" :disabled="form.processing" class="w-full inline-flex justify-center rounded-xl border border-transparent shadow-sm px-4 py-2 bg-indigo-600 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50 sm:w-auto">
                        {{ form.processing ? 'Memproses...' : 'Catat Penerimaan' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- ── CUSTOMER DETAIL & QUICK EDIT MODAL ── -->
        <CustomerQuickDetailModal
            :show="showCustomerModal"
            :customer="selectedCustomer"
            @close="showCustomerModal = false"
            @updated="onCustomerUpdated"
        />

        <!-- ── JANJI BAYAR MODAL ── -->
        <Teleport to="body">
            <!-- Modal Atur Janji Bayar dengan TTD Digital Lapangan -->
            <div v-if="showPromiseModal" class="fixed inset-0 z-100 flex items-center justify-center p-3 sm:p-4">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-xs transition-opacity" @click="closePromiseModal"></div>

                <div class="bg-white rounded-3xl shadow-2xl overflow-hidden w-full max-w-2xl max-h-[92vh] flex flex-col relative z-10 animate-fade-in-up border border-gray-100">
                    <div class="px-4 sm:px-6 py-4 border-b border-gray-100 flex items-center justify-between bg-amber-50/70 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center text-lg shrink-0 shadow-xs shadow-amber-200">
                                ✍️
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-bold text-gray-900 flex items-center gap-2">
                                    <span>Atur Janji Bayar & TTD Digital</span>
                                    <span v-if="promiseInvoice?.customer_promise_signature" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                        ✓ Sudah TTD
                                    </span>
                                </h3>
                                <p class="text-xs font-semibold text-gray-500 mt-0.5 truncate">
                                    {{ promiseInvoice?.customer?.name || promiseInvoice?.customer_details?.name }} • #{{ promiseInvoice?.invoice_number }}
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="closePromiseModal" class="text-gray-400 hover:text-red-500 hover:bg-red-50 p-2 rounded-xl transition-colors shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitPromise" class="flex flex-col flex-1 overflow-hidden">
                        <div class="p-4 sm:p-6 space-y-4 overflow-y-auto flex-1">
                            <!-- Info Sisa Tagihan -->
                            <div class="p-3 bg-indigo-50/70 border border-indigo-100 rounded-2xl flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-gray-600">Sisa Tagihan Pelanggan:</span>
                                <span class="text-sm font-black font-mono text-indigo-700">Rp {{ formatRupiah(promiseInvoice?.remaining) }}</span>
                            </div>

                            <!-- Input Tanggal & Cepat Preset -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">
                                        Tanggal Janji Bayar <span class="text-red-500">*</span>
                                    </label>
                                    <div class="flex items-center gap-1">
                                        <button 
                                            type="button" 
                                            @click="setPromisePreset(1)" 
                                            class="text-[10px] font-bold px-2 py-0.5 bg-gray-100 hover:bg-amber-100 text-gray-700 hover:text-amber-800 rounded-lg transition-colors cursor-pointer"
                                        >+1 Hari</button>
                                        <button 
                                            type="button" 
                                            @click="setPromisePreset(3)" 
                                            class="text-[10px] font-bold px-2 py-0.5 bg-gray-100 hover:bg-amber-100 text-gray-700 hover:text-amber-800 rounded-lg transition-colors cursor-pointer"
                                        >+3 Hari</button>
                                        <button 
                                            type="button" 
                                            @click="setPromisePreset(7)" 
                                            class="text-[10px] font-bold px-2 py-0.5 bg-gray-100 hover:bg-amber-100 text-gray-700 hover:text-amber-800 rounded-lg transition-colors cursor-pointer"
                                        >+7 Hari</button>
                                        <button 
                                            type="button" 
                                            @click="setPromiseEndOfMonth" 
                                            class="text-[10px] font-bold px-2 py-0.5 bg-amber-100 hover:bg-amber-200 text-amber-900 rounded-lg transition-colors cursor-pointer"
                                        >Akhir Bulan</button>
                                    </div>
                                </div>
                                <input 
                                    type="date" 
                                    v-model="promiseForm.promise_date" 
                                    required 
                                    :min="new Date().toISOString().split('T')[0]" 
                                    class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-xl text-sm font-bold text-gray-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent transition-all"
                                />
                            </div>

                            <!-- Catatan -->
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                    Catatan / Keterangan (Opsional)
                                </label>
                                <textarea 
                                    v-model="promiseForm.notes" 
                                    rows="2" 
                                    placeholder="Contoh: Pelanggan berjanji melunasi pada tanggal tersebut melalui transfer / petugas lapangan..." 
                                    class="w-full px-4 py-2 bg-gray-50 border border-gray-200 rounded-xl text-xs text-gray-900 focus:bg-white focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent transition-all"
                                ></textarea>
                            </div>

                            <!-- Opsi Status Koneksi Internet Pelanggan -->
                            <div class="bg-gray-50/90 rounded-2xl p-3.5 border border-gray-200">
                                <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1.5">
                                    <label class="text-[11px] font-bold text-gray-700 uppercase tracking-wider flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0"/></svg>
                                        <span>Status Internet Pelanggan</span>
                                    </label>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold"
                                        :class="(promiseInvoice?.customer?.status === 'suspended' || promiseInvoice?.customer_details?.status === 'suspended') ? 'bg-rose-100 text-rose-700 border border-rose-200' : 'bg-emerald-100 text-emerald-700 border border-emerald-200'"
                                    >
                                        <span class="w-1.5 h-1.5 rounded-full" :class="(promiseInvoice?.customer?.status === 'suspended' || promiseInvoice?.customer_details?.status === 'suspended') ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500'"></span>
                                        {{ (promiseInvoice?.customer?.status === 'suspended' || promiseInvoice?.customer_details?.status === 'suspended') ? 'Saat Ini Terisolir' : 'Saat Ini Aktif' }}
                                    </span>
                                </div>
                                
                                <p class="text-[10px] text-gray-500 mb-2 leading-snug">
                                    Pilih apakah koneksi internet dinyalakan atau dimatikan (sync MikroTik & RADIUS) selama masa janji bayar:
                                </p>

                                <div class="grid grid-cols-2 gap-2">
                                    <!-- Opsi Nyalakan -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" v-model="promiseForm.internet_action" value="on" class="peer sr-only" />
                                        <div class="h-full rounded-xl border-2 border-gray-200 bg-white p-2.5 flex flex-col items-center text-center gap-1 transition-all hover:border-emerald-300 peer-checked:border-emerald-500 peer-checked:bg-emerald-50/70 peer-checked:ring-1 peer-checked:ring-emerald-500 cursor-pointer">
                                            <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                            <div>
                                                <div class="text-[11px] font-bold text-gray-800 peer-checked:text-emerald-800">Nyalakan Internet</div>
                                                <div class="text-[9px] text-gray-400 peer-checked:text-emerald-600 font-medium leading-tight">Buka isolir (Kompensasi)</div>
                                            </div>
                                        </div>
                                    </label>

                                    <!-- Opsi Matikan -->
                                    <label class="cursor-pointer relative">
                                        <input type="radio" v-model="promiseForm.internet_action" value="off" class="peer sr-only" />
                                        <div class="h-full rounded-xl border-2 border-gray-200 bg-white p-2.5 flex flex-col items-center text-center gap-1 transition-all hover:border-rose-300 peer-checked:border-rose-500 peer-checked:bg-rose-50/70 peer-checked:ring-1 peer-checked:ring-rose-500 cursor-pointer">
                                            <div class="w-6 h-6 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636"/></svg>
                                            </div>
                                            <div>
                                                <div class="text-[11px] font-bold text-gray-800 peer-checked:text-rose-800">Matikan Internet</div>
                                                <div class="text-[9px] text-gray-400 peer-checked:text-rose-600 font-medium leading-tight">Tetap isolir (Suspend)</div>
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- ── SECTION TTD DIGITAL LAPANGAN ── -->
                            <div class="border border-slate-200 bg-slate-50/70 rounded-2xl p-3.5 space-y-3">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="w-2.5 h-2.5 rounded-full bg-indigo-600 animate-pulse"></span>
                                        <h4 class="text-xs font-bold text-slate-800 uppercase tracking-wider">
                                            Tanda Tangan Digital Lapangan (TTD)
                                        </h4>
                                    </div>
                                    <span class="text-[10px] text-slate-500 font-medium">Bisa langsung gores di layar HP</span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                                    <!-- 1. Tanda Tangan Pelanggan -->
                                    <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-2xs space-y-2.5">
                                        <div class="flex items-center justify-between">
                                            <span class="text-[11px] font-bold text-emerald-800 flex items-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                                <span>TTD Pelanggan</span>
                                            </span>
                                            <button 
                                                v-if="isResigningCustomer"
                                                type="button" 
                                                @click="clearCustomerCanvas"
                                                class="text-[10px] font-bold text-rose-500 hover:text-rose-700 hover:bg-rose-50 px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                            <button 
                                                v-else
                                                type="button" 
                                                @click="startResignCustomer"
                                                class="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 hover:bg-indigo-50 px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                                            >
                                                Ganti TTD
                                            </button>
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Nama Pelanggan / Yang Berjanji</label>
                                            <input 
                                                type="text" 
                                                v-model="promiseForm.signer_name" 
                                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:bg-white focus:outline-none focus:ring-2 focus:ring-emerald-500" 
                                                placeholder="Nama penandatangan..." 
                                                required 
                                            />
                                        </div>

                                        <!-- Preview TTD Lama jika Ada -->
                                        <div v-if="existingCustomerSignature && !isResigningCustomer" class="bg-emerald-50/40 rounded-xl border border-emerald-200 p-2 flex flex-col items-center justify-center min-h-[110px]">
                                            <img :src="existingCustomerSignature" class="max-h-20 object-contain mx-auto" alt="TTD Pelanggan" />
                                            <div class="mt-1 flex items-center gap-1 text-[9px] text-emerald-700 font-bold">
                                                <span>✓ TTD Pelanggan Tersimpan</span>
                                            </div>
                                        </div>

                                        <!-- Canvas TTD Pelanggan -->
                                        <div v-show="isResigningCustomer" class="relative bg-white rounded-xl border-2 border-dashed border-slate-300 overflow-hidden touch-none">
                                            <canvas 
                                                ref="customerCanvasRef" 
                                                class="w-full h-28 block cursor-crosshair bg-white"
                                                @mousedown="startDrawingCustomer"
                                                @mousemove="drawCustomer"
                                                @mouseup="stopDrawingCustomer"
                                                @mouseleave="stopDrawingCustomer"
                                            ></canvas>
                                            <div v-if="!customerHasDrawn" class="absolute inset-0 pointer-events-none flex items-center justify-center text-slate-300 text-[11px] font-medium italic">
                                                Sentuh & gambar TTD pelanggan di sini
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 2. Tanda Tangan Petugas / Penagih -->
                                    <div class="bg-white p-3 rounded-2xl border border-slate-200 shadow-2xs space-y-2.5">
                                        <div class="flex items-center justify-between">
                                            <span class="text-[11px] font-bold text-blue-800 flex items-center gap-1.5">
                                                <span class="w-2 h-2 rounded-full bg-blue-500"></span>
                                                <span>TTD Petugas Penagih</span>
                                            </span>
                                            <button 
                                                v-if="isResigningCollector"
                                                type="button" 
                                                @click="clearCollectorCanvas"
                                                class="text-[10px] font-bold text-rose-500 hover:text-rose-700 hover:bg-rose-50 px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                                            >
                                                Hapus
                                            </button>
                                            <button 
                                                v-else
                                                type="button" 
                                                @click="startResignCollector"
                                                class="text-[10px] font-bold text-indigo-600 hover:text-indigo-800 hover:bg-indigo-50 px-2 py-0.5 rounded-md transition-colors cursor-pointer"
                                            >
                                                Ganti TTD
                                            </button>
                                        </div>

                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-500 uppercase tracking-wider mb-1">Nama Petugas Penagih</label>
                                            <input 
                                                type="text" 
                                                v-model="promiseForm.collector_name" 
                                                class="w-full text-xs font-semibold bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500" 
                                                placeholder="Nama petugas penagih..." 
                                                required 
                                            />
                                        </div>

                                        <!-- Preview TTD Lama jika Ada -->
                                        <div v-if="existingCollectorSignature && !isResigningCollector" class="bg-blue-50/40 rounded-xl border border-blue-200 p-2 flex flex-col items-center justify-center min-h-[110px]">
                                            <img :src="existingCollectorSignature" class="max-h-20 object-contain mx-auto" alt="TTD Petugas" />
                                            <div class="mt-1 flex items-center gap-1 text-[9px] text-blue-700 font-bold">
                                                <span>✓ TTD Petugas Tersimpan</span>
                                            </div>
                                        </div>

                                        <!-- Canvas TTD Petugas -->
                                        <div v-show="isResigningCollector" class="relative bg-white rounded-xl border-2 border-dashed border-slate-300 overflow-hidden touch-none">
                                            <canvas 
                                                ref="collectorCanvasRef" 
                                                class="w-full h-28 block cursor-crosshair bg-white"
                                                @mousedown="startDrawingCollector"
                                                @mousemove="drawCollector"
                                                @mouseup="stopDrawingCollector"
                                                @mouseleave="stopDrawingCollector"
                                            ></canvas>
                                            <div v-if="!collectorHasDrawn" class="absolute inset-0 pointer-events-none flex items-center justify-center text-slate-300 text-[11px] font-medium italic">
                                                Sentuh & gambar TTD petugas di sini
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- 3. Upload Foto Bukti Pelanggan dengan Petugas -->
                                <div class="bg-white p-3.5 rounded-2xl border border-emerald-200 shadow-2xs space-y-2.5">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <span class="text-[11px] font-bold text-emerald-900 flex items-center gap-1.5">
                                                <span>📸</span>
                                                <span>Foto Bukti Pelanggan Bersama Petugas (Tercetak di Surat)</span>
                                            </span>
                                            <p class="text-[10px] text-slate-500 mt-0.5">
                                                Ambil foto langsung dari kamera HP atau pilih dari galeri sebagai bukti kesepakatan janji bayar.
                                            </p>
                                        </div>
                                        <button
                                            v-if="promisePhotoPreview"
                                            type="button"
                                            @click="removePromisePhoto"
                                            class="text-[10px] font-bold text-rose-600 hover:text-rose-800 bg-rose-50 hover:bg-rose-100 border border-rose-200 px-2.5 py-1 rounded-lg transition-colors cursor-pointer"
                                        >
                                            🗑️ Hapus Foto
                                        </button>
                                    </div>

                                    <input
                                        ref="promiseCameraInputRef"
                                        type="file"
                                        accept="image/*"
                                        capture="environment"
                                        class="hidden"
                                        @change="onPromisePhotoSelected"
                                    />
                                    <input
                                        ref="promiseGalleryInputRef"
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="onPromisePhotoSelected"
                                    />

                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            @click="promiseCameraInputRef?.click()"
                                            class="py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center justify-center gap-1.5 shadow-2xs transition cursor-pointer"
                                        >
                                            <span>📷</span>
                                            <span>Ambil Foto Kamera</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="promiseGalleryInputRef?.click()"
                                            class="py-2 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 text-xs font-bold flex items-center justify-center gap-1.5 transition cursor-pointer"
                                        >
                                            <span>🖼️</span>
                                            <span>Pilih dari Galeri</span>
                                        </button>
                                    </div>

                                    <div v-if="promisePhotoPreview" class="bg-emerald-50/40 rounded-xl border border-emerald-200 p-2.5 flex flex-col items-center justify-center">
                                        <img :src="promisePhotoPreview" class="max-h-40 rounded-lg border border-slate-200 object-contain mx-auto bg-white" alt="Foto Bukti Janji Bayar" />
                                        <span class="mt-1.5 text-[10px] font-bold text-emerald-700">✓ Foto bukti siap dilampirkan pada Surat Janji Bayar</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Checkbox Buat Surat Janji Bayar -->
                            <div class="flex items-center gap-2 p-2.5 bg-amber-50/80 rounded-xl border border-amber-200">
                                <input 
                                    type="checkbox" 
                                    id="print_promise_billing" 
                                    v-model="printPromiseAfterSave" 
                                    class="w-4 h-4 text-amber-600 rounded border-gray-300 focus:ring-amber-500 cursor-pointer shrink-0"
                                />
                                <label for="print_promise_billing" class="text-xs font-bold text-amber-950 flex items-center gap-1.5 cursor-pointer select-none">
                                    <svg class="w-4 h-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <span>Buat & Buka Surat Janji Bayar setelah disimpan</span>
                                </label>
                            </div>
                        </div>

                        <div class="px-4 sm:px-6 py-3.5 border-t border-gray-100 bg-gray-50/80 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <button 
                                    v-if="promiseInvoice?.promise_date"
                                    type="button" 
                                    @click="removePromise" 
                                    class="px-3 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50 rounded-xl transition-colors border border-rose-200 whitespace-nowrap cursor-pointer"
                                >
                                    Hapus Janji
                                </button>
                                <a 
                                    v-if="promiseInvoice?.promise_date"
                                    :href="'/customer-billing/' + promiseInvoice?.id + '/print-promise'" 
                                    target="_blank" 
                                    class="px-3 py-1.5 text-xs font-bold text-amber-900 bg-amber-100 hover:bg-amber-200 rounded-xl transition-colors border border-amber-300 inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5 text-amber-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <span>Cetak Surat</span>
                                </a>
                                <a 
                                    v-if="promiseInvoice?.promise_date"
                                    :href="'/customer-billing/' + promiseInvoice?.id + '/print-promise?mode=pdf'" 
                                    target="_blank" 
                                    class="px-3 py-1.5 text-xs font-bold text-rose-700 bg-rose-50 hover:bg-rose-100 rounded-xl transition-colors border border-rose-200 inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                                >
                                    <span>📄 PDF</span>
                                </a>
                                <button 
                                    v-if="promiseInvoice?.promise_date"
                                    type="button"
                                    @click="sendPromiseWhatsApp(promiseInvoice)" 
                                    class="px-3 py-1.5 text-xs font-bold text-emerald-800 bg-emerald-100 hover:bg-emerald-200 rounded-xl transition-colors border border-emerald-300 inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer"
                                    title="Kirim Surat Pernyataan Janji Bayar via WhatsApp ke Pelanggan"
                                >
                                    <span>💬 Kirim WA</span>
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 ml-auto">
                                <button type="button" @click="closePromiseModal" class="px-4 py-2 text-xs font-bold text-gray-600 hover:bg-gray-200 bg-gray-100 rounded-xl transition-colors cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit" :disabled="promiseForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-bold transition-all shadow-sm shadow-amber-200 flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                                    {{ promiseForm.processing ? 'Menyimpan...' : 'Simpan Janji Bayar' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, nextTick, watch } from 'vue';
import { useForm, Link, router, usePage } from '@inertiajs/vue3';
import { buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import CustomerQuickDetailModal from '@/Components/CustomerQuickDetailModal.vue';
import debounce from 'lodash/debounce';
import { checkUserPermission } from '@/Directives/can';

const props = defineProps({
    invoices: {
        type: Object,
        default: () => ({ data: [] }),
    },
    activeTab: {
        type: String,
        default: 'unpaid',
    },
    areas: {
        type: Array,
        default: () => [],
    },
    desas: {
        type: Array,
        default: () => [],
    },
    area_desas: {
        type: Object,
        default: () => ({}),
    },
    available_periods: {
        type: Array,
        default: () => [],
    },
    paid_period_badge: {
        type: String,
        default: '',
    },
    current_month_short: {
        type: String,
        default: '',
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({
            unpaid: { total: 0, count: 0 },
            arrears: { total: 0, count: 0 },
            partial: { total: 0, count: 0 },
            promise: { total: 0, count: 0 },
            overdue: { total: 0, count: 0 },
            paid: { total: 0, count: 0 },
            today: { verified_amount: 0, verified_count: 0, pending_amount: 0, total_amount: 0 },
        }),
    },
    collector_stats: {
        type: Object,
        default: () => ({
            today_pending_amount: 0,
            today_pending_count: 0,
            today_verified_amount: 0,
            today_verified_count: 0,
            today_total_amount: 0,
            today_total_count: 0,
            month_amount: 0,
            month_count: 0,
            all_amount: 0,
            all_count: 0,
        }),
    },
    is_admin: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user || null);
const canCollect = computed(() => props.is_admin || checkUserPermission(['customer_billing_collect', 'invoices_pay'], null, authUser.value));
const canPromise = computed(() => props.is_admin || checkUserPermission(['invoices_promise', 'customer_billing_promise', 'customer_billing_collect'], null, authUser.value));
const canRollback = computed(() => props.is_admin || checkUserPermission(['invoices_rollback', 'customer_settlements_cancel'], null, authUser.value));
const adminViewMode = ref('global');
const currentMonthName = computed(() => {
    return new Date().toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
});

const formatRupiah = (number) => {
    return new Intl.NumberFormat('id-ID').format(number || 0);
};

// ── Filter State ──
const filterForm = reactive({
    tab: props.filters?.tab || props.activeTab || 'unpaid',
    period: props.filters?.period || '',
    area_id: props.filters?.area_id || '',
    desa: props.filters?.desa || '',
    start_date: props.filters?.start_date || '',
    end_date: props.filters?.end_date || '',
    search: props.filters?.search || '',
});

const hasActiveFilters = computed(() => {
    return !!(filterForm.period || filterForm.area_id || filterForm.desa || filterForm.start_date || filterForm.end_date || filterForm.search);
});

const drawerFiltersCount = computed(() => {
    let count = 0;
    if (filterForm.period) count++;
    if (filterForm.area_id) count++;
    if (filterForm.desa) count++;
    if (filterForm.start_date || filterForm.end_date) count++;
    return count;
});

// Daftar Desa dinamis mengikuti Area yang dipilih
const availableDesas = computed(() => {
    if (filterForm.area_id && props.area_desas && props.area_desas[filterForm.area_id]) {
        return props.area_desas[filterForm.area_id];
    }
    return props.desas || [];
});

const executeFilter = () => {
    router.get(route('customer-billing.index'), {
        tab: filterForm.tab,
        period: filterForm.period || undefined,
        area_id: filterForm.area_id || undefined,
        desa: filterForm.desa || undefined,
        start_date: filterForm.start_date || undefined,
        end_date: filterForm.end_date || undefined,
        search: filterForm.search || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const onAreaChange = () => {
    // Jika desa yang sedang dipilih tidak tersedia di area yang baru dipilih, reset pilihan desa
    if (filterForm.desa && filterForm.area_id) {
        const validList = props.area_desas?.[filterForm.area_id] || [];
        if (!validList.includes(filterForm.desa)) {
            filterForm.desa = '';
        }
    }
    executeFilter();
};

const switchTab = (tab) => {
    filterForm.tab = tab;
    executeFilter();
};

const handleSearchInput = debounce(() => {
    executeFilter();
}, 400);

const resetFilters = () => {
    filterForm.period = '';
    filterForm.area_id = '';
    filterForm.desa = '';
    filterForm.start_date = '';
    filterForm.end_date = '';
    filterForm.search = '';
    executeFilter();
};

// ── Print & PDF Export State & Handler ──
const exportScope = ref('active');

const openExportReport = (mode = 'print', overrideScope = null) => {
    const scopeVal = overrideScope || exportScope.value || 'active';
    const params = new URLSearchParams();
    params.set('mode', mode);
    params.set('scope', scopeVal);
    params.set('tab', filterForm.tab || props.activeTab || 'unpaid');
    if (filterForm.period) params.set('period', filterForm.period);
    if (filterForm.area_id) params.set('area_id', filterForm.area_id);
    if (filterForm.desa) params.set('desa', filterForm.desa);
    if (filterForm.start_date) params.set('start_date', filterForm.start_date);
    if (filterForm.end_date) params.set('end_date', filterForm.end_date);
    if (filterForm.search) params.set('search', filterForm.search);

    const url = `/customer-billing/export?${params.toString()}`;
    window.open(url, '_blank');
};

// ── Collect Modal State ──
const showModal = ref(false);
const selectedInvoice = ref(null);

// ── Customer Detail Modal State ──
const showCustomerModal = ref(false);
const selectedCustomer = ref(null);
const previewImageModal = ref({ show: false, title: '', url: '' });

const openCustomerModal = (customer) => {
    if (!customer) return;
    selectedCustomer.value = customer;
    showCustomerModal.value = true;
};

const openImagePreview = (title, url) => {
    if (!url) return;
    previewImageModal.value = {
        show: true,
        title,
        url
    };
};

const cleanPhone = (phone) => {
    if (!phone) return '';
    let p = String(phone).replace(/[^0-9]/g, '');
    if (p.startsWith('0')) {
        p = '62' + p.substring(1);
    }
    return p;
};

const paymentType = ref('full');

const form = useForm({
    amount: '',
    payment_date: new Date().toISOString().split('T')[0],
    payment_method: 'cash',
    notes: '',
    is_direct_payment: false,
    internet_action: 'on', // 'on' | 'off'
});

const setPaymentType = (type) => {
    paymentType.value = type;
    if (type === 'full') {
        form.amount = selectedInvoice.value ? selectedInvoice.value.effective_remaining : '';
        form.internet_action = 'on';
    } else {
        const rem = Number(selectedInvoice.value?.effective_remaining || 0);
        if (selectedInvoice.value && (Number(form.amount) >= rem || !form.amount)) {
            form.amount = Math.max(1, Math.min(rem, Math.max(Math.min(1000, rem), Math.floor(rem / 2))));
        }
        // Smart default: jika pelanggan terisolir & cicilan masih menyisakan tagihan, defaultkan 'off' (tetap bebas pilih 'on')
        const nextRem = Math.max(0, rem - Number(form.amount || 0));
        if (selectedInvoice.value?.customer?.status === 'suspended' && nextRem > 0) {
            form.internet_action = 'off';
        } else {
            form.internet_action = 'on';
        }
    }
};

const remainingAfterPartial = computed(() => {
    const rem = Number(selectedInvoice.value?.effective_remaining || 0);
    const amt = Number(form.amount || 0);
    return Math.max(0, rem - amt);
});

watch(remainingAfterPartial, (nextRem, prevRem) => {
    if (!showModal.value || !selectedInvoice.value) return;
    if (prevRem > 0 && nextRem <= 0 && form.internet_action === 'off') {
        form.internet_action = 'on';
    }
});

const openModal = (inv) => {
    selectedInvoice.value = inv;
    form.clearErrors();
    paymentType.value = 'full';
    form.amount = inv.effective_remaining;
    form.notes = 'Terima dana tagihan pelanggan';
    form.is_direct_payment = false;
    form.internet_action = 'on';
    showModal.value = true;
};

const submitCollection = () => {
    form.post(route('customer-billing.collect', selectedInvoice.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            showModal.value = false;
        }
    });
};

// ── Rollback Action ──
const rollbackInvoice = (inv) => {
    if (confirm(`Yakin ingin melakukan rollback (membatalkan pembayaran) untuk tagihan #${inv.invoice_number}? Status tagihan akan dikembalikan menjadi belum lunas dan riwayat pembayaran terkait akan dibatalkan.`)) {
        router.post(`/customer-billing/${inv.id}/rollback`, {}, {
            preserveScroll: true,
        });
    }
};

// ── Janji Bayar State & Handlers ──
const showPromiseModal = ref(false);
const promiseInvoice = ref(null);
const printPromiseAfterSave = ref(true);
const promiseCameraInputRef = ref(null);
const promiseGalleryInputRef = ref(null);
const promisePhotoPreview = ref('');
const promiseForm = useForm({
    promise_date: '',
    notes: '',
    internet_action: 'on', // 'on' | 'off'
    customer_signature: '',
    collector_signature: '',
    signer_name: '',
    collector_name: '',
    promise_proof_photo_base64: '',
    remove_promise_proof_photo: false,
});

const onPromisePhotoSelected = (event) => {
    const file = event.target?.files?.[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = new Image();
        img.onload = () => {
            const maxDim = 1280;
            let w = img.width;
            let h = img.height;
            if (w > maxDim || h > maxDim) {
                if (w > h) {
                    h = Math.round((h * maxDim) / w);
                    w = maxDim;
                } else {
                    w = Math.round((w * maxDim) / h);
                    h = maxDim;
                }
            }
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, w, h);
            const dataUrl = canvas.toDataURL('image/jpeg', 0.82);
            promiseForm.promise_proof_photo_base64 = dataUrl;
            promiseForm.remove_promise_proof_photo = false;
            promisePhotoPreview.value = dataUrl;
        };
        img.src = e.target.result;
    };
    reader.readAsDataURL(file);
};

const removePromisePhoto = () => {
    promiseForm.promise_proof_photo_base64 = '';
    promiseForm.remove_promise_proof_photo = true;
    promisePhotoPreview.value = '';
    if (promiseCameraInputRef.value) promiseCameraInputRef.value.value = '';
    if (promiseGalleryInputRef.value) promiseGalleryInputRef.value.value = '';
};

// Canvas Signature References & State
const customerCanvasRef = ref(null);
const collectorCanvasRef = ref(null);
let customerCtx = null;
let collectorCtx = null;
let isDrawingCustomer = false;
let isDrawingCollector = false;
const customerHasDrawn = ref(false);
const collectorHasDrawn = ref(false);
const existingCustomerSignature = ref('');
const existingCollectorSignature = ref('');
const isResigningCustomer = ref(false);
const isResigningCollector = ref(false);

function setupCanvas(canvas) {
    if (!canvas) return null;
    const rect = canvas.getBoundingClientRect();
    const dpr = window.devicePixelRatio || 1;
    
    canvas.width = rect.width * dpr;
    canvas.height = rect.height * dpr;

    const ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);
    ctx.strokeStyle = '#0f172a';
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    return ctx;
}

function getPos(canvas, event) {
    const rect = canvas.getBoundingClientRect();
    const clientX = event.clientX !== undefined ? event.clientX : event.touches?.[0]?.clientX;
    const clientY = event.clientY !== undefined ? event.clientY : event.touches?.[0]?.clientY;
    return {
        x: clientX - rect.left,
        y: clientY - rect.top,
    };
}

function attachTouchListeners(canvas, type) {
    if (!canvas || canvas._hasTouchListeners) return;
    canvas._hasTouchListeners = true;

    const onTouchStart = (e) => {
        e.preventDefault();
        const pos = getPos(canvas, e);
        if (type === 'collector') {
            isDrawingCollector = true;
            collectorHasDrawn.value = true;
            collectorCtx?.beginPath();
            collectorCtx?.moveTo(pos.x, pos.y);
        } else {
            isDrawingCustomer = true;
            customerHasDrawn.value = true;
            customerCtx?.beginPath();
            customerCtx?.moveTo(pos.x, pos.y);
        }
    };

    const onTouchMove = (e) => {
        e.preventDefault();
        const pos = getPos(canvas, e);
        if (type === 'collector' && isDrawingCollector) {
            collectorCtx?.lineTo(pos.x, pos.y);
            collectorCtx?.stroke();
        } else if (type === 'customer' && isDrawingCustomer) {
            customerCtx?.lineTo(pos.x, pos.y);
            customerCtx?.stroke();
        }
    };

    const onTouchEnd = (e) => {
        e.preventDefault();
        if (type === 'collector') {
            isDrawingCollector = false;
        } else {
            isDrawingCustomer = false;
        }
    };

    canvas.addEventListener('touchstart', onTouchStart, { passive: false });
    canvas.addEventListener('touchmove', onTouchMove, { passive: false });
    canvas.addEventListener('touchend', onTouchEnd, { passive: false });
    canvas.addEventListener('touchcancel', onTouchEnd, { passive: false });
}

function startDrawingCustomer(e) {
    isDrawingCustomer = true;
    customerHasDrawn.value = true;
    const pos = getPos(customerCanvasRef.value, e);
    customerCtx?.beginPath();
    customerCtx?.moveTo(pos.x, pos.y);
}
function drawCustomer(e) {
    if (!isDrawingCustomer) return;
    const pos = getPos(customerCanvasRef.value, e);
    customerCtx?.lineTo(pos.x, pos.y);
    customerCtx?.stroke();
}
function stopDrawingCustomer() {
    isDrawingCustomer = false;
}

function startDrawingCollector(e) {
    isDrawingCollector = true;
    collectorHasDrawn.value = true;
    const pos = getPos(collectorCanvasRef.value, e);
    collectorCtx?.beginPath();
    collectorCtx?.moveTo(pos.x, pos.y);
}
function drawCollector(e) {
    if (!isDrawingCollector) return;
    const pos = getPos(collectorCanvasRef.value, e);
    collectorCtx?.lineTo(pos.x, pos.y);
    collectorCtx?.stroke();
}
function stopDrawingCollector() {
    isDrawingCollector = false;
}

function clearCustomerCanvas() {
    if (!customerCanvasRef.value || !customerCtx) return;
    const rect = customerCanvasRef.value.getBoundingClientRect();
    customerCtx.clearRect(0, 0, rect.width, rect.height);
    customerHasDrawn.value = false;
}

function clearCollectorCanvas() {
    if (!collectorCanvasRef.value || !collectorCtx) return;
    const rect = collectorCanvasRef.value.getBoundingClientRect();
    collectorCtx.clearRect(0, 0, rect.width, rect.height);
    collectorHasDrawn.value = false;
}

function startResignCustomer() {
    isResigningCustomer.value = true;
    customerHasDrawn.value = false;
    nextTick(() => {
        if (customerCanvasRef.value) {
            customerCtx = setupCanvas(customerCanvasRef.value);
            attachTouchListeners(customerCanvasRef.value, 'customer');
            clearCustomerCanvas();
        }
    });
}

function startResignCollector() {
    isResigningCollector.value = true;
    collectorHasDrawn.value = false;
    nextTick(() => {
        if (collectorCanvasRef.value) {
            collectorCtx = setupCanvas(collectorCanvasRef.value);
            attachTouchListeners(collectorCanvasRef.value, 'collector');
            clearCollectorCanvas();
        }
    });
}

function setPromisePreset(days) {
    const d = new Date();
    d.setDate(d.getDate() + days);
    const pad = (n) => String(n).padStart(2, '0');
    promiseForm.promise_date = `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function setPromiseEndOfMonth() {
    const now = new Date();
    const lastDay = new Date(now.getFullYear(), now.getMonth() + 1, 0);
    const pad = (n) => String(n).padStart(2, '0');
    promiseForm.promise_date = `${lastDay.getFullYear()}-${pad(lastDay.getMonth() + 1)}-${pad(lastDay.getDate())}`;
}

const openPromiseModal = (inv) => {
    promiseInvoice.value = inv;
    promiseForm.promise_date = inv.promise_date ? String(inv.promise_date).split('T')[0] : '';
    promiseForm.notes = inv.notes || '';
    promiseForm.internet_action = 'on';
    
    // Inisialisasi TTD & Nama
    existingCustomerSignature.value = inv.customer_promise_signature || '';
    existingCollectorSignature.value = inv.collector_promise_signature || '';
    isResigningCustomer.value = !inv.customer_promise_signature;
    isResigningCollector.value = !inv.collector_promise_signature;
    customerHasDrawn.value = false;
    collectorHasDrawn.value = false;

    promiseForm.signer_name = inv.promise_signer_name || (inv.customer?.name || inv.customer_details?.name || '');
    promiseForm.collector_name = inv.promise_collector_name || (page.props.auth?.user?.name || '');
    promiseForm.customer_signature = '';
    promiseForm.collector_signature = '';
    promiseForm.promise_proof_photo_base64 = '';
    promiseForm.remove_promise_proof_photo = false;
    promisePhotoPreview.value = inv.promise_proof_photo_url || '';

    showPromiseModal.value = true;

    nextTick(() => {
        if (isResigningCustomer.value && customerCanvasRef.value) {
            customerCtx = setupCanvas(customerCanvasRef.value);
            attachTouchListeners(customerCanvasRef.value, 'customer');
            clearCustomerCanvas();
        }
        if (isResigningCollector.value && collectorCanvasRef.value) {
            collectorCtx = setupCanvas(collectorCanvasRef.value);
            attachTouchListeners(collectorCanvasRef.value, 'collector');
            clearCollectorCanvas();
        }
    });
};

const closePromiseModal = () => {
    showPromiseModal.value = false;
    promiseInvoice.value = null;
    customerHasDrawn.value = false;
    collectorHasDrawn.value = false;
    customerCtx = null;
    collectorCtx = null;
    promiseForm.reset();
};

const submitPromise = () => {
    if (!promiseInvoice.value) return;
    const targetInvoice = promiseInvoice.value;
    const shouldPrint = printPromiseAfterSave.value;

    // Ambil TTD Pelanggan
    if (isResigningCustomer.value) {
        if (customerHasDrawn.value && customerCanvasRef.value) {
            promiseForm.customer_signature = customerCanvasRef.value.toDataURL('image/png');
        } else {
            promiseForm.customer_signature = '';
        }
    } else {
        promiseForm.customer_signature = existingCustomerSignature.value || '';
    }

    // Ambil TTD Petugas
    if (isResigningCollector.value) {
        if (collectorHasDrawn.value && collectorCanvasRef.value) {
            promiseForm.collector_signature = collectorCanvasRef.value.toDataURL('image/png');
        } else {
            promiseForm.collector_signature = '';
        }
    } else {
        promiseForm.collector_signature = existingCollectorSignature.value || '';
    }

    promiseForm.post(`/customer-billing/${targetInvoice.id}/promise`, {
        preserveScroll: true,
        onSuccess: () => {
            closePromiseModal();
            if (shouldPrint && targetInvoice?.id) {
                window.open(`/customer-billing/${targetInvoice.id}/print-promise`, '_blank');
            }
        }
    });
};

const removePromise = () => {
    if (!promiseInvoice.value) return;
    if (confirm(`Hapus tanggal janji bayar untuk tagihan #${promiseInvoice.value.invoice_number}?`)) {
        router.post(`/customer-billing/${promiseInvoice.value.id}/promise`, {
            promise_date: null,
            notes: promiseInvoice.value.notes || null,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                closePromiseModal();
            }
        });
    }
};

function sendPromiseWhatsApp(inv) {
    if (!inv) return;
    const rawPhone = inv.customer?.phone || inv.customer_details?.phone || '';
    let phone = String(rawPhone).replace(/\D/g, '');
    if (phone.startsWith('0')) phone = '62' + phone.substring(1);

    const custName = inv.customer?.name || inv.customer_details?.name || 'Pelanggan';
    const invNo = inv.invoice_number || '';
    const dateFormatted = inv.promise_date ? new Date(inv.promise_date).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '-';
    const remaining = formatRupiah(inv.remaining || inv.total_amount || 0);
    const linkSurat = buildCompanyPortalUrl(page.props, inv.company_id || inv.customer_details?.company_id, `/customer-billing/${inv.id}/print-promise`);
    
    const text = `Halo Bapak/Ibu *${custName}*,\n\nTerima kasih telah melakukan konfirmasi komitmen pembayaran untuk tagihan *#${invNo}*.\n\nBerikut rincian Surat Komitmen Janji Bayar:\n• Sisa Tagihan: *Rp ${remaining}*\n• Batas Janji Bayar: *${dateFormatted}*\n• Status: *Telah Ditandatangani Digital*\n\nSurat Komitmen Janji Bayar resmi dapat Anda lihat/unduh melalui tautan resmi berikut:\n${linkSurat}\n\nMohon melakukan pelunasan sebelum jatuh tempo demi kelancaran layanan internet Anda. Terima kasih 🙏`;

    const url = phone ? `https://wa.me/${phone}?text=${encodeURIComponent(text)}` : `https://wa.me/?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
}

const getDueDuration = (dueDateStr) => {
    const due = new Date(dueDateStr);
    const today = new Date();
    due.setHours(0,0,0,0);
    today.setHours(0,0,0,0);
    
    const diffTime = due - today;
    const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
    
    if (diffDays < 0) {
        return { text: `Lewat ${Math.abs(diffDays)} hari`, class: 'text-red-600 bg-red-50 px-2 py-0.5 rounded inline-block border border-red-200' };
    } else if (diffDays === 0) {
        return { text: 'Jatuh tempo hari ini', class: 'text-orange-600 bg-orange-50 px-2 py-0.5 rounded inline-block border border-orange-200' };
    } else {
        return { text: `Sisa ${diffDays} hari`, class: 'text-green-600 bg-green-50 px-2 py-0.5 rounded inline-block border border-green-200' };
    }
};
</script>
