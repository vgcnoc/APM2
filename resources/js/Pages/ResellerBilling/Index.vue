<template>
    <AppLayout title="Penagihan Reseller" subtitle="Menu untuk Penagih menerima pembayaran kasbon deposit voucher reseller">
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-3.5 pb-10 font-sans">
            
            <!-- Alert Messages -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200/90 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs">
                ✅ {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash?.error" class="bg-rose-50 dark:bg-rose-950/60 border border-rose-200/90 dark:border-rose-800 text-rose-800 dark:text-rose-300 px-3.5 py-2.5 rounded-xl text-xs font-semibold shadow-2xs">
                ❌ {{ $page.props.flash.error }}
            </div>

            <!-- ── 7 SYNCHRONIZED HORIZONTAL SPLIT-RAIL TELEMETRY TILES ── -->
            <div class="ws-kpi-compact grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 2xl:grid-cols-7 gap-2">
                
                <!-- Card 1: Semua Belum Lunas -->
                <div 
                    @click="switchTab('unpaid')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'unpaid'
                            ? 'bg-indigo-50/80 dark:bg-indigo-950/40 border-indigo-400 dark:border-indigo-500 ring-2 ring-indigo-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-indigo-300 dark:hover:border-indigo-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-violet-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 leading-none truncate">Belum Lunas</span>
                            <span v-if="activeTab === 'unpaid'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-indigo-600 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-slate-900 dark:text-white leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.unpaid?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-slate-500 dark:text-slate-400 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.unpaid?.count || 0 }} Tagihan</span>
                            <span class="text-indigo-500 dark:text-indigo-400 font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 2: Isi Saldo Hari Ini -->
                <div 
                    @click="switchTab('issued_today')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'issued_today'
                            ? 'bg-cyan-50/85 dark:bg-cyan-950/45 border-cyan-400 dark:border-cyan-500 ring-2 ring-cyan-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-cyan-300 dark:hover:border-cyan-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-cyan-500 to-teal-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-cyan-700 dark:text-cyan-400 leading-none truncate">Isi Hari Ini</span>
                            <span v-if="activeTab === 'issued_today'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-cyan-600 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-cyan-700 dark:text-cyan-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.issued_today?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-cyan-700/80 dark:text-cyan-400/90 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.issued_today?.count || 0 }} Order Hari Ini</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-cyan-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 3: Berjalan / H-1 -->
                <div 
                    @click="switchTab('upcoming')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'upcoming'
                            ? 'bg-sky-50/85 dark:bg-sky-950/45 border-sky-400 dark:border-sky-500 ring-2 ring-sky-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-sky-300 dark:hover:border-sky-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-sky-500 to-blue-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-sky-700 dark:text-sky-400 leading-none truncate">Berjalan / H-1</span>
                            <span v-if="activeTab === 'upcoming'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-sky-600 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-sky-700 dark:text-sky-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.upcoming?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-sky-700/80 dark:text-sky-400/90 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.upcoming?.count || 0 }} Berjalan</span>
                            <span v-if="(stats?.upcoming?.tomorrow_count || 0) > 0" class="text-[8.5px] font-extrabold px-1 py-0.5 rounded bg-sky-100 dark:bg-sky-900/70 text-sky-800 dark:text-sky-200 leading-none shrink-0">
                                {{ stats.upcoming.tomorrow_count }} Besok
                            </span>
                            <span v-else class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-sky-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 4: Jatuh Tempo Hari Ini -->
                <div 
                    @click="switchTab('due_today')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'due_today'
                            ? 'bg-amber-50/90 dark:bg-amber-950/45 border-amber-400 dark:border-amber-500 ring-2 ring-amber-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 dark:hover:border-amber-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all" :class="(stats?.due_today?.count || 0) > 0 ? 'animate-pulse' : ''"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-400 leading-none truncate">Jatuh Tempo</span>
                            <span v-if="activeTab === 'due_today'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-amber-500 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-amber-700 dark:text-amber-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.due_today?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-amber-700/80 dark:text-amber-400/90 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.due_today?.count || 0 }} Tagih Hari Ini</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 5: Menunggak -->
                <div 
                    @click="switchTab('overdue')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'overdue'
                            ? 'bg-rose-50/90 dark:bg-rose-950/45 border-rose-400 dark:border-rose-500 ring-2 ring-rose-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-rose-300 dark:hover:border-rose-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-rose-500 to-red-600 shrink-0 transition-all" :class="(stats?.overdue?.count || 0) > 0 ? 'animate-pulse' : ''"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400 leading-none truncate">Menunggak</span>
                            <span v-if="activeTab === 'overdue'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-rose-600 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-rose-700 dark:text-rose-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.overdue?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-rose-700/80 dark:text-rose-400/90 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.overdue?.count || 0 }} Lewat Tempo</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-rose-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 6: Sudah Lunas -->
                <div 
                    @click="switchTab('paid')"
                    class="cursor-pointer rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2 select-none"
                    :class="[
                        activeTab === 'paid'
                            ? 'bg-emerald-50/90 dark:bg-emerald-950/45 border-emerald-400 dark:border-emerald-500 ring-2 ring-emerald-500/30 shadow-sm'
                            : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-emerald-300 dark:hover:border-emerald-600 shadow-2xs hover:shadow-sm'
                    ]"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-500 to-teal-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400 leading-none truncate">Sudah Lunas</span>
                            <span v-if="activeTab === 'paid'" class="text-[8.5px] font-extrabold px-1.5 py-0.5 rounded-md bg-emerald-600 text-white leading-none shrink-0">Aktif</span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-emerald-700 dark:text-emerald-300 leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.paid?.total || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-emerald-700/80 dark:text-emerald-400/90 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.paid?.count || 0 }} Lunas</span>
                            <span class="font-bold shrink-0">&rarr;</span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-10 h-10 rounded-full bg-emerald-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </div>

                <!-- Card 7: Uang Diterima Hari Ini (Executive Dark Spotlight) -->
                <div class="rounded-xl px-2.5 sm:px-3 py-2 min-w-0 border bg-slate-900 dark:bg-slate-950 border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2 col-span-2 sm:col-span-1">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-400 to-cyan-400 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold uppercase tracking-wider text-slate-300 leading-none truncate">Kas Hari Ini</span>
                            <span class="text-[8.5px] font-bold px-1.5 py-0.5 rounded-md bg-white/10 text-indigo-200 border border-white/10 leading-none shrink-0">
                                {{ new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'short' }) }}
                            </span>
                        </div>
                        <div class="text-[13.5px] sm:text-[14.5px] font-black text-white leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ formatRupiah(stats?.today?.verified_amount || 0) }}
                        </div>
                        <div class="flex items-center justify-between gap-1 text-[10px] text-slate-400 font-medium leading-tight mt-0.5">
                            <span class="truncate">{{ stats?.today?.verified_count || 0 }} Setoran</span>
                            <span v-if="stats?.today?.pending_amount > 0" class="text-[8.5px] text-amber-200 font-bold bg-amber-500/20 px-1 py-0.5 rounded border border-amber-400/30 leading-none shrink-0 tabular-nums">
                                +{{ formatRupiah(stats.today.pending_amount) }}
                            </span>
                        </div>
                    </div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-indigo-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>

            </div>

            <!-- ── ALUR OTOMATIS PENAGIHAN KASBON (COMPACT EXECUTIVE PIPELINE) ── -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 px-3.5 py-2.5 shadow-2xs">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 mb-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="inline-flex items-center justify-center w-5 h-5 rounded-md bg-slate-900 dark:bg-indigo-600 text-white text-[10px] font-black shrink-0">⚡</span>
                        <div class="min-w-0 flex flex-wrap items-baseline gap-x-2">
                            <h4 class="text-[11px] font-extrabold uppercase tracking-wider text-slate-800 dark:text-white">Alur Otomatis Penagihan (WIB)</h4>
                            <span class="text-[10.5px] text-slate-400 dark:text-slate-500 truncate hidden md:inline">Perpindahan status otomatis pukul 00:00 WIB sesuai tanggal jatuh tempo</span>
                        </div>
                    </div>
                    <span class="text-[10px] font-bold px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700 self-start sm:self-center shrink-0">
                        📅 {{ formatShortIndoDate(stats?.today_date) }}
                    </span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-2">
                    <!-- Step 1: Isi Saldo Hari Ini -->
                    <button
                        type="button"
                        @click="switchTab('issued_today')"
                        class="text-left rounded-xl px-2.5 py-2 border transition-all cursor-pointer flex items-center justify-between gap-2 group"
                        :class="activeTab === 'issued_today'
                            ? 'bg-cyan-50/70 dark:bg-cyan-950/40 border-cyan-400 ring-1 ring-cyan-400/50 shadow-2xs'
                            : 'bg-slate-50/60 dark:bg-slate-800/60 border-slate-200/75 dark:border-slate-700/80 hover:border-cyan-300 hover:bg-white dark:hover:bg-slate-800'"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 text-[10.5px] font-bold text-cyan-800 dark:text-cyan-300">
                                <span class="w-4 h-4 inline-flex items-center justify-center rounded-md bg-cyan-100 dark:bg-cyan-900/70 text-[9.5px] font-black shrink-0">1</span>
                                <span class="truncate">Isi Saldo Hari Ini</span>
                            </div>
                            <div class="text-[13px] font-black text-slate-900 dark:text-white mt-0.5 tabular-nums truncate">
                                {{ stats?.issued_today?.count || 0 }} Tagihan <span class="text-slate-300 dark:text-slate-600 font-normal">&bull;</span> <span class="text-cyan-700 dark:text-cyan-400">Rp {{ formatRupiah(stats?.issued_today?.total || 0) }}</span>
                            </div>
                            <div class="mt-0.5 text-[9.5px] font-medium truncate" :class="(stats?.issued_today?.count || 0) > 0 ? 'text-cyan-700 dark:text-cyan-300' : 'text-slate-400 dark:text-slate-500'">
                                {{ (stats?.issued_today?.count || 0) > 0 ? 'Baru isi hari ini — mulai ditagih besok' : 'Belum ada order kasbon hari ini' }}
                            </div>
                        </div>
                        <span class="text-slate-300 dark:text-slate-600 group-hover:text-cyan-500 font-bold text-xs shrink-0 hidden xl:inline transition-colors">&rarr;</span>
                    </button>

                    <!-- Step 2: Berjalan / H-1 -->
                    <button
                        type="button"
                        @click="switchTab('upcoming')"
                        class="text-left rounded-xl px-2.5 py-2 border transition-all cursor-pointer flex items-center justify-between gap-2 group"
                        :class="activeTab === 'upcoming'
                            ? 'bg-sky-50/70 dark:bg-sky-950/40 border-sky-400 ring-1 ring-sky-400/50 shadow-2xs'
                            : 'bg-slate-50/60 dark:bg-slate-800/60 border-slate-200/75 dark:border-slate-700/80 hover:border-sky-300 hover:bg-white dark:hover:bg-slate-800'"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 text-[10.5px] font-bold text-sky-800 dark:text-sky-300">
                                <span class="w-4 h-4 inline-flex items-center justify-center rounded-md bg-sky-100 dark:bg-sky-900/70 text-[9.5px] font-black shrink-0">2</span>
                                <span class="truncate">Berjalan / H-1</span>
                            </div>
                            <div class="text-[13px] font-black text-slate-900 dark:text-white mt-0.5 tabular-nums truncate">
                                {{ stats?.upcoming?.count || 0 }} Tagihan <span class="text-slate-300 dark:text-slate-600 font-normal">&bull;</span> <span class="text-sky-700 dark:text-sky-400">Rp {{ formatRupiah(stats?.upcoming?.total || 0) }}</span>
                            </div>
                            <div class="mt-0.5 text-[9.5px] font-semibold truncate">
                                <span v-if="(stats?.upcoming?.tomorrow_count || 0) > 0" class="text-sky-700 dark:text-sky-300">
                                    ⏰ {{ stats.upcoming.tomorrow_count }} Besok JT (Rp {{ formatRupiah(stats.upcoming.tomorrow_total || 0) }})
                                </span>
                                <span v-else class="text-slate-400 dark:text-slate-500 font-medium">
                                    Tagihan hari sebelumnya menjelang JT
                                </span>
                            </div>
                        </div>
                        <span class="text-slate-300 dark:text-slate-600 group-hover:text-sky-500 font-bold text-xs shrink-0 hidden xl:inline transition-colors">&rarr;</span>
                    </button>

                    <!-- Step 3: Jatuh Tempo Hari Ini -->
                    <button
                        type="button"
                        @click="switchTab('due_today')"
                        class="text-left rounded-xl px-2.5 py-2 border transition-all cursor-pointer flex items-center justify-between gap-2 group"
                        :class="activeTab === 'due_today'
                            ? 'bg-amber-50/75 dark:bg-amber-950/40 border-amber-400 ring-1 ring-amber-400/50 shadow-2xs'
                            : 'bg-slate-50/60 dark:bg-slate-800/60 border-slate-200/75 dark:border-slate-700/80 hover:border-amber-300 hover:bg-white dark:hover:bg-slate-800'"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 text-[10.5px] font-bold text-amber-800 dark:text-amber-300">
                                <span class="w-4 h-4 inline-flex items-center justify-center rounded-md bg-amber-100 dark:bg-amber-900/70 text-[9.5px] font-black shrink-0">3</span>
                                <span class="truncate">Jatuh Tempo Hari Ini</span>
                            </div>
                            <div class="text-[13px] font-black text-slate-900 dark:text-white mt-0.5 tabular-nums truncate">
                                {{ stats?.due_today?.count || 0 }} Tagihan <span class="text-slate-300 dark:text-slate-600 font-normal">&bull;</span> <span class="text-amber-700 dark:text-amber-400">Rp {{ formatRupiah(stats?.due_today?.total || 0) }}</span>
                            </div>
                            <div class="mt-0.5 text-[9.5px] font-semibold truncate" :class="(stats?.due_today?.count || 0) > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-slate-400 dark:text-slate-500'">
                                {{ (stats?.due_today?.count || 0) > 0 ? '⚡ Wajib ditagih sebelum lewat JT' : 'Belum ada jatuh tempo hari ini' }}
                            </div>
                        </div>
                        <span class="text-slate-300 dark:text-slate-600 group-hover:text-amber-500 font-bold text-xs shrink-0 hidden xl:inline transition-colors">&rarr;</span>
                    </button>

                    <!-- Step 4: Menunggak -->
                    <button
                        type="button"
                        @click="switchTab('overdue')"
                        class="text-left rounded-xl px-2.5 py-2 border transition-all cursor-pointer flex items-center justify-between gap-2 group"
                        :class="activeTab === 'overdue'
                            ? 'bg-rose-50/75 dark:bg-rose-950/40 border-rose-400 ring-1 ring-rose-400/50 shadow-2xs'
                            : 'bg-slate-50/60 dark:bg-slate-800/60 border-slate-200/75 dark:border-slate-700/80 hover:border-rose-300 hover:bg-white dark:hover:bg-slate-800'"
                    >
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-1.5 text-[10.5px] font-bold text-rose-800 dark:text-rose-300">
                                <span class="w-4 h-4 inline-flex items-center justify-center rounded-md bg-rose-100 dark:bg-rose-900/70 text-[9.5px] font-black shrink-0">4</span>
                                <span class="truncate">Menunggak (Lewat Tempo)</span>
                            </div>
                            <div class="text-[13px] font-black text-slate-900 dark:text-white mt-0.5 tabular-nums truncate">
                                {{ stats?.overdue?.count || 0 }} Tagihan <span class="text-slate-300 dark:text-slate-600 font-normal">&bull;</span> <span class="text-rose-700 dark:text-rose-400">Rp {{ formatRupiah(stats?.overdue?.total || 0) }}</span>
                            </div>
                            <div class="mt-0.5 text-[9.5px] font-semibold truncate" :class="(stats?.overdue?.count || 0) > 0 ? 'text-rose-600 dark:text-rose-300' : 'text-emerald-600 dark:text-emerald-400'">
                                {{ (stats?.overdue?.count || 0) > 0 ? '🚨 Otomatis naik setelah lewat JT' : '✓ Tidak ada tagihan menunggak' }}
                            </div>
                        </div>
                    </button>
                </div>
            </div>

            <!-- ── FILTER BAR RESELLER (Collapsible) ── -->
            <CollapsibleFilterPanel
                :active-count="(filterForm.area_id ? 1 : 0) + (filterForm.start_date ? 1 : 0) + (filterForm.end_date ? 1 : 0)"
                :show-reset="hasActiveFilters"
                @reset="resetFilters"
            >
                <template #toolbar>
                    <div class="relative flex-1 min-w-[220px]">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 dark:text-slate-500">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input 
                            type="text" 
                            v-model="filterForm.search" 
                            @input="handleSearchInput"
                            placeholder="Cari reseller, telepon, invoice..."
                            class="block w-full pl-9 pr-3 text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-900 text-gray-900 dark:text-white placeholder-gray-400 dark:placeholder-slate-500 focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors"
                        />
                    </div>
                </template>

                <template #actions>
                    <!-- Tombol Cetak / PDF Penagihan -->
                    <button
                        type="button"
                        @click="openPrintList('print')"
                        class="px-3 py-1.5 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-bold rounded-xl transition-all shadow-xs inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer active:scale-95"
                        :title="activeTab === 'resellers' ? 'Cetak lembar penagihan & transaksi reseller' : 'Cetak daftar tagihan kasbon reseller'"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                        <span>{{ activeTab === 'resellers' && selectedResellerIds.length > 0 ? `Print (${selectedResellerIds.length})` : 'Print Penagihan' }}</span>
                    </button>
                    <button
                        type="button"
                        @click="openPrintList('pdf')"
                        class="px-3 py-1.5 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-xs font-bold rounded-xl transition-all shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer active:scale-95"
                        title="Download daftar penagihan format PDF"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        <span>PDF</span>
                    </button>
                </template>

                <template #filters>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 w-full">
                        <!-- Filter Area / Wilayah -->
                        <div class="min-w-0">
                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Wilayah / Area Reseller
                            </label>
                            <select 
                                v-model="filterForm.area_id" 
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-900 text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-2 transition-colors cursor-pointer"
                            >
                                <option value="">Semua Wilayah / Area</option>
                                <option v-for="area in areas" :key="area.id" :value="area.id">
                                    {{ area.name }}
                                </option>
                            </select>
                        </div>

                        <!-- Filter Tanggal Mulai -->
                        <div class="min-w-0">
                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                {{ activeTab === 'paid' ? 'Tgl Bayar Dari' : (activeTab === 'promise' ? 'Tgl Janji Dari' : (activeTab === 'resellers' ? 'Tgl Transaksi Dari' : 'Jatuh Tempo Dari')) }}
                            </label>
                            <input 
                                type="date" 
                                v-model="filterForm.start_date" 
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-900 text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>

                        <!-- Filter Tanggal Selesai -->
                        <div class="min-w-0">
                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-gray-500 dark:text-slate-400 mb-1">
                                Sampai Dengan
                            </label>
                            <input 
                                type="date" 
                                v-model="filterForm.end_date" 
                                @change="executeFilter"
                                class="block w-full text-xs rounded-xl border-gray-300 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-900 text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 py-1.5 transition-colors"
                            />
                        </div>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- ── TABLE SECTION RESELLER ── -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-hidden min-w-0 transition-colors">
                <!-- Table Header with Clean Professional Grouped Tabs -->
                <div class="px-4 py-3 border-b border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/80 flex flex-col gap-2.5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 min-w-0">
                        <div class="min-w-0">
                            <h3 class="text-sm sm:text-[15px] font-extrabold text-slate-900 dark:text-white flex flex-wrap items-center gap-2 tracking-tight">
                                <span>
                                    {{ activeTab === 'resellers'
                                        ? 'Data Reseller Bertransaksi'
                                        : activeTab === 'consignment'
                                            ? 'Daftar Setoran Konsinyasi Reseller'
                                            : 'Daftar Tagihan Kasbon Reseller' }}
                                </span>
                                <span
                                    class="text-[11px] font-bold px-2.5 py-0.5 rounded-full border"
                                    :class="{
                                        'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800': activeTab === 'unpaid' || activeTab === 'resellers',
                                        'bg-cyan-50 dark:bg-cyan-950/60 text-cyan-700 dark:text-cyan-300 border-cyan-200 dark:border-cyan-800': activeTab === 'issued_today',
                                        'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800': activeTab === 'upcoming' || activeTab === 'partial',
                                        'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800': activeTab === 'due_today' || activeTab === 'consignment',
                                        'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300 border-purple-200 dark:border-purple-800': activeTab === 'promise',
                                        'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800': activeTab === 'overdue',
                                        'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800': activeTab === 'paid',
                                    }"
                                >
                                    {{
                                        activeTab === 'unpaid' ? 'Semua Belum Lunas' :
                                        activeTab === 'issued_today' ? 'Isi Saldo Hari Ini' :
                                        activeTab === 'upcoming' ? 'Berjalan / H-1' :
                                        activeTab === 'due_today' ? 'Jatuh Tempo Hari Ini' :
                                        activeTab === 'partial' ? 'Bayar Sebagian' :
                                        activeTab === 'promise' ? 'Janji Bayar' :
                                        activeTab === 'overdue' ? 'Menunggak (Lewat Tempo)' :
                                        activeTab === 'consignment' ? 'Titip Jual / Konsinyasi' :
                                        activeTab === 'resellers' ? 'Reseller Transaksi' : 'Sudah Lunas'
                                    }}
                                </span>
                            </h3>
                            <p class="text-xs text-gray-500 dark:text-slate-400 mt-0.5">
                                {{ activeTab === 'issued_today'
                                    ? 'Kasbon saldo yang baru diisi HARI INI — dipisahkan dari H-1 karena mulai ditagih besok / sesuai tanggal jatuh tempo'
                                    : activeTab === 'upcoming'
                                        ? 'Tagihan kasbon dari hari sebelumnya yang belum melewati tanggal jatuh tempo (termasuk H-1 besok ditagih), tidak termasuk isi saldo hari ini'
                                        : activeTab === 'due_today'
                                            ? 'Tagihan kasbon yang tepat jatuh tempo HARI INI sesuai jadwal yang diset Admin saat isi saldo'
                                            : activeTab === 'overdue'
                                                ? 'Tagihan kasbon yang sudah melewati tanggal jatuh tempo (otomatis menunggak) — diurutkan dari tunggakan terlama'
                                                : activeTab === 'consignment'
                                                    ? 'Daftar reseller dengan skema Konsinyasi / Titip Jual — hanya wajib setor voucher yang sudah laku terjual'
                                                    : activeTab === 'resellers'
                                                        ? 'Daftar reseller yang memiliki transaksi saldo, kasbon, konsinyasi, atau voucher — siap dicetak untuk memudahkan penagihan'
                                                        : 'Menampilkan kasbon deposit voucher reseller sesuai tab dan filter yang dipilih' }}
                            </p>
                        </div>
                    </div>

                    <!-- Professional Full-Width Grouped Tabs Bar (Zero Overflow / Zero Scrollbar) -->
                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                        <!-- Grup 1: Status Tagihan Kasbon -->
                        <div class="flex flex-wrap items-center gap-1.5 bg-white dark:bg-slate-900/70 p-1.5 rounded-2xl border border-gray-200/80 dark:border-slate-700/80 shadow-2xs">
                            <button
                                type="button"
                                @click="switchTab('unpaid')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'unpaid'
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-800 hover:text-gray-900 dark:hover:text-white'"
                            >
                                <span>Belum Lunas</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'unpaid' ? 'bg-white/20 text-white' : 'bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300'"
                                >
                                    {{ stats?.unpaid?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('issued_today')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'issued_today'
                                    ? 'bg-cyan-600 text-white border-cyan-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-cyan-50 dark:hover:bg-cyan-950/40 hover:text-cyan-700 dark:hover:text-cyan-300'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="activeTab === 'issued_today' ? 'bg-white' : 'bg-cyan-500'"></span>
                                <span>Isi Saldo Hari Ini</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'issued_today' ? 'bg-white/20 text-white' : 'bg-cyan-50 dark:bg-cyan-950/60 text-cyan-700 dark:text-cyan-300'"
                                >
                                    {{ stats?.issued_today?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('upcoming')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'upcoming'
                                    ? 'bg-sky-600 text-white border-sky-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-sky-50 dark:hover:bg-sky-950/40 hover:text-sky-700 dark:hover:text-sky-300'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="activeTab === 'upcoming' ? 'bg-white' : 'bg-sky-500'"></span>
                                <span>Berjalan / H-1</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'upcoming' ? 'bg-white/20 text-white' : 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300'"
                                >
                                    {{ stats?.upcoming?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('due_today')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'due_today'
                                    ? 'bg-amber-500 text-white border-amber-500 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-amber-50 dark:hover:bg-amber-950/40 hover:text-amber-700 dark:hover:text-amber-300'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="activeTab === 'due_today' ? 'bg-white' : ((stats?.due_today?.count || 0) > 0 ? 'bg-amber-500 animate-pulse' : 'bg-amber-400')"></span>
                                <span>Jatuh Tempo</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'due_today' ? 'bg-white/25 text-white' : 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300'"
                                >
                                    {{ stats?.due_today?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('overdue')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'overdue'
                                    ? 'bg-rose-600 text-white border-rose-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-rose-50 dark:hover:bg-rose-950/40 hover:text-rose-700 dark:hover:text-rose-300'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="activeTab === 'overdue' ? 'bg-white' : ((stats?.overdue?.count || 0) > 0 ? 'bg-rose-500 animate-pulse' : 'bg-rose-400')"></span>
                                <span>Menunggak</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'overdue' ? 'bg-white/20 text-white' : 'bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300'"
                                >
                                    {{ stats?.overdue?.count || 0 }}
                                </span>
                            </button>

                            <span class="hidden sm:inline-block w-px h-4 bg-gray-200 dark:bg-slate-700 mx-0.5"></span>

                            <button
                                type="button"
                                @click="switchTab('partial')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'partial'
                                    ? 'bg-slate-800 dark:bg-slate-700 text-white border-slate-800 dark:border-slate-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-800 hover:text-gray-900 dark:hover:text-white'"
                            >
                                <span>Bayar Sebagian</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'partial' ? 'bg-white/20 text-white' : 'bg-gray-100 dark:bg-slate-800 text-gray-600 dark:text-slate-300'"
                                >
                                    {{ stats?.partial?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('promise')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'promise'
                                    ? 'bg-purple-600 text-white border-purple-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-purple-50 dark:hover:bg-purple-950/40 hover:text-purple-700 dark:hover:text-purple-300'"
                            >
                                <span>Janji Bayar</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'promise' ? 'bg-white/20 text-white' : 'bg-purple-50 dark:bg-purple-950/60 text-purple-700 dark:text-purple-300'"
                                >
                                    {{ stats?.promise?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('paid')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'paid'
                                    ? 'bg-emerald-600 text-white border-emerald-600 shadow-xs'
                                    : 'bg-transparent border-transparent text-gray-600 dark:text-slate-300 hover:bg-emerald-50 dark:hover:bg-emerald-950/40 hover:text-emerald-700 dark:hover:text-emerald-300'"
                            >
                                <span>Sudah Lunas</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'paid' ? 'bg-white/20 text-white' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300'"
                                >
                                    {{ stats?.paid?.count || 0 }}
                                </span>
                            </button>
                        </div>

                        <!-- Grup 2: Konsinyasi & Rekap Reseller -->
                        <div class="flex flex-wrap items-center gap-1.5 bg-white dark:bg-slate-900/70 p-1.5 rounded-2xl border border-gray-200/80 dark:border-slate-700/80 shadow-2xs">
                            <button
                                type="button"
                                @click="switchTab('consignment')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'consignment'
                                    ? 'bg-amber-600 text-white border-amber-600 shadow-xs'
                                    : 'bg-amber-50/70 dark:bg-amber-950/30 border-amber-200/70 dark:border-amber-800/60 text-amber-800 dark:text-amber-300 hover:bg-amber-100/80 dark:hover:bg-amber-950/60'"
                            >
                                <span>🤝 Konsinyasi</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'consignment' ? 'bg-white/25 text-white' : 'bg-amber-200/80 dark:bg-amber-900/70 text-amber-900 dark:text-amber-200'"
                                >
                                    {{ stats?.consignment?.count || 0 }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="switchTab('resellers')"
                                class="px-3 py-1.5 text-xs font-bold rounded-xl transition-all inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer border"
                                :class="activeTab === 'resellers'
                                    ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                    : 'bg-indigo-50/70 dark:bg-indigo-950/30 border-indigo-200/70 dark:border-indigo-800/60 text-indigo-800 dark:text-indigo-300 hover:bg-indigo-100/80 dark:hover:bg-indigo-950/60'"
                            >
                                <span>Reseller Transaksi</span>
                                <span
                                    class="min-w-[1.25rem] px-1.5 py-0.5 rounded-full text-[10px] font-extrabold tabular-nums text-center leading-none"
                                    :class="activeTab === 'resellers' ? 'bg-white/25 text-white' : 'bg-indigo-200/80 dark:bg-indigo-900/70 text-indigo-900 dark:text-indigo-200'"
                                >
                                    {{ stats?.resellers?.count || 0 }}
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Table Content: TAB SETORAN KONSINYASI -->
                <div v-if="activeTab === 'consignment'" class="overflow-x-auto w-full overscroll-x-contain">
                    <div class="px-6 py-3 bg-amber-50/70 dark:bg-amber-950/30 border-b border-amber-100 dark:border-amber-900/50 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-black text-amber-900 dark:text-amber-300">
                                🤝 Total Wajib Setor Konsinyasi: <span class="font-mono">Rp {{ formatRupiah(stats?.consignment?.total || 0) }}</span>
                                <span class="font-semibold text-amber-700 dark:text-amber-400">({{ stats?.consignment?.total_qty || 0 }} voucher terjual)</span>
                            </span>
                            <span class="text-amber-300 dark:text-amber-700">|</span>
                            <span class="font-bold text-teal-700 dark:text-teal-400">
                                ✓ Sudah Disetor: <span class="font-mono">Rp {{ formatRupiah(stats?.consignment?.settled_total || 0) }}</span>
                            </span>
                        </div>
                        <span class="text-[11px] text-amber-800 dark:text-amber-300 font-medium">
                            Kas ISP otomatis tercatat saat klik <strong>Terima Setoran</strong> (BKM-VCS).
                        </span>
                    </div>

                    <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                        <thead class="bg-gray-50/80 dark:bg-slate-900/60">
                            <tr>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Reseller / Wilayah</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Stok &amp; Terjual Konsinyasi</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Wajib Setor ke ISP</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Sudah Disetor</th>
                                <th scope="col" class="px-5 py-3.5 text-right text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-800 divide-y divide-gray-100 dark:divide-slate-700/60">
                            <tr v-for="r in consignmentResellers" :key="r.id" class="hover:bg-amber-50/30 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-bold text-gray-900 dark:text-white">{{ r.name }}</span>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                            🤝 Konsinyasi
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-slate-400 flex items-center gap-2 mt-0.5 flex-wrap">
                                        <span class="font-mono">{{ r.code }}</span>
                                        <span>&middot;</span>
                                        <span>{{ r.phone }}</span>
                                        <a
                                            v-if="r.phone && r.phone !== '-'"
                                            :href="`https://wa.me/${formatWa(r.phone)}?text=${encodeURIComponent(getWaResellerMessage(r))}`"
                                            target="_blank"
                                            class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold hover:underline"
                                        >
                                            💬 WA
                                        </a>
                                        <span v-if="r.area_name && r.area_name !== '-'" class="text-[10px] bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 px-1.5 py-0.5 rounded font-medium border border-slate-200/60 dark:border-slate-600">
                                            📍 {{ r.area_name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="text-xs font-bold text-gray-900 dark:text-white">
                                        Terjual: <span class="text-emerald-700 dark:text-emerald-400">{{ r.consignment_sold_count || 0 }}</span> / {{ r.consignment_total_count || 0 }} pcs
                                    </div>
                                    <div class="text-[11px] text-purple-700 dark:text-purple-400 font-semibold mt-0.5">
                                        Sisa Stok Titip: {{ r.consignment_available_count || 0 }} pcs
                                    </div>
                                    <div v-if="(r.consignment_unsettled_breakdown || []).length > 0" class="flex flex-wrap gap-1 mt-1">
                                        <span
                                            v-for="b in r.consignment_unsettled_breakdown"
                                            :key="b.profile_id"
                                            class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800"
                                        >
                                            {{ b.profile_name }}: {{ b.qty }} pcs (Rp {{ formatRupiah(b.amount) }})
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div v-if="r.consignment_unsettled_amount > 0">
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <span class="text-sm font-black font-mono text-amber-700 dark:text-amber-300">
                                                Rp {{ formatRupiah(r.consignment_unsettled_amount) }}
                                            </span>
                                            <span v-if="r.consignment_is_partial" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-sky-100 dark:bg-sky-950/70 text-sky-800 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                                💳 Bayar Sebagian
                                            </span>
                                        </div>
                                        <div class="text-[10px] font-bold text-amber-600 dark:text-amber-400 mt-0.5">
                                            {{ r.consignment_unsettled_qty }} voucher terjual belum lunas setor
                                        </div>
                                        <div v-if="Number(r.consignment_pending_amount || 0) > 0" class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                            ⏳ Menunggu Validasi: Rp {{ formatRupiah(r.consignment_pending_amount) }}
                                        </div>
                                        <div v-if="r.consignment_is_partial && r.consignment_total_sold_net > 0" class="mt-1 w-36 h-1.5 rounded-full bg-gray-200 dark:bg-slate-700 overflow-hidden">
                                            <div
                                                class="h-full bg-sky-500 rounded-full"
                                                :style="{ width: Math.min(100, Math.round(((r.consignment_settled_amount || 0) / r.consignment_total_sold_net) * 100)) + '%' }"
                                            ></div>
                                        </div>
                                    </div>
                                    <div v-else class="text-xs font-bold text-emerald-700 dark:text-emerald-400">
                                        ✓ Tidak Ada Setoran Tertunggak
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold font-mono text-teal-700 dark:text-teal-400">
                                        Rp {{ formatRupiah(r.consignment_settled_amount || 0) }}
                                    </div>
                                    <div class="text-[10px] text-gray-400 mt-0.5">Sudah masuk Buku Kas</div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-right text-xs font-semibold">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            v-if="permissions?.can_settle_consignment && Number(r.consignment_effective_remaining ?? r.consignment_unsettled_amount ?? 0) > 0"
                                            type="button"
                                            @click="openSettleConsignmentModal(r)"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-extrabold shadow-xs transition-all cursor-pointer"
                                        >
                                            💰 Terima Setoran
                                        </button>
                                        <Link
                                            v-else-if="Number(r.consignment_pending_amount || 0) > 0"
                                            href="/reseller-settlements?tab=pending&type=consignment"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-amber-50 dark:bg-amber-950/60 hover:bg-amber-100 text-amber-800 dark:text-amber-300 rounded-xl border border-amber-200 dark:border-amber-800 text-[11px] font-bold"
                                        >
                                            ⏳ Menunggu Validasi
                                        </Link>
                                        <button
                                            type="button"
                                            @click="openPrintReseller(r, 'print')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-emerald-50 dark:bg-emerald-950/50 hover:bg-emerald-100 text-emerald-700 dark:text-emerald-300 rounded-xl border border-emerald-200 dark:border-emerald-800 font-bold transition-all cursor-pointer"
                                        >
                                            Print
                                        </button>
                                        <button
                                            type="button"
                                            @click="openPrintReseller(r, 'pdf')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 text-rose-700 dark:text-rose-300 rounded-xl border border-rose-200 dark:border-rose-800 font-bold transition-all cursor-pointer"
                                        >
                                            PDF
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!consignmentResellers.length">
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-slate-400">
                                    <p class="font-bold text-gray-600 dark:text-slate-300">Tidak ada setoran konsinyasi yang belum lunas / perlu ditagih.</p>
                                    <p class="text-xs text-gray-400 mt-1">Semua voucher konsinyasi yang terjual sudah lunas disetor &amp; tervalidasi, atau stok titip belum ada yang terjual. Cek riwayat di tab <strong>Reseller Transaksi</strong> atau menu <strong>Pelunasan Reseller</strong>.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Table Content: TAB RESELLER TRANSAKSI -->
                <div v-else-if="activeTab === 'resellers'" class="overflow-x-auto w-full overscroll-x-contain">
                    <div v-if="transactingResellers.length > 0" class="px-6 py-3 bg-indigo-50/50 dark:bg-slate-900/50 border-b border-gray-100 dark:border-slate-700/80 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-bold text-indigo-900 dark:text-indigo-300">
                                Total Saldo Beredar: <span class="font-mono">Rp {{ formatRupiah(stats?.resellers?.total_balance || 0) }}</span>
                            </span>
                            <span class="text-gray-300 dark:text-slate-600">|</span>
                            <span class="font-bold text-emerald-700 dark:text-emerald-400">
                                Deposit Masuk: <span class="font-mono">Rp {{ formatRupiah(stats?.resellers?.total_credit || 0) }}</span>
                            </span>
                            <span class="text-gray-300 dark:text-slate-600">|</span>
                            <span class="font-bold text-rose-700 dark:text-rose-400">
                                Sisa Piutang Kasbon: <span class="font-mono">Rp {{ formatRupiah(stats?.resellers?.total_piutang || 0) }}</span>
                            </span>
                            <template v-if="Number(stats?.resellers?.total_consignment_unsettled || 0) > 0">
                                <span class="text-gray-300 dark:text-slate-600">|</span>
                                <span class="font-black text-amber-700 dark:text-amber-300">
                                    🤝 Setor Konsinyasi: <span class="font-mono">Rp {{ formatRupiah(stats?.resellers?.total_consignment_unsettled || 0) }}</span>
                                </span>
                            </template>
                        </div>
                        <div v-if="selectedResellerIds.length > 0" class="flex items-center gap-2">
                            <span class="text-indigo-700 dark:text-indigo-300 font-semibold">{{ selectedResellerIds.length }} reseller dipilih</span>
                            <button
                                type="button"
                                @click="selectedResellerIds = []"
                                class="text-[11px] text-gray-500 hover:text-gray-800 underline cursor-pointer"
                            >
                                Batal pilih
                            </button>
                        </div>
                    </div>

                    <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                        <thead class="bg-gray-50/80 dark:bg-slate-900/60">
                            <tr>
                                <th scope="col" class="px-4 py-3.5 text-left w-10">
                                    <input
                                        type="checkbox"
                                        :checked="isAllResellersSelected"
                                        @change="toggleSelectAllResellers"
                                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                        title="Pilih semua reseller untuk dicetak"
                                    />
                                </th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Reseller / Wilayah</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Saldo &amp; Mutasi</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Tagihan Kasbon &amp; Konsinyasi</th>
                                <th scope="col" class="px-5 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Aktivitas Terakhir</th>
                                <th scope="col" class="px-5 py-3.5 text-right text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Aksi Cetak</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-800 divide-y divide-gray-100 dark:divide-slate-700/60">
                            <tr v-for="r in transactingResellers" :key="r.id" class="hover:bg-indigo-50/30 dark:hover:bg-slate-700/40 transition-colors">
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <input
                                        type="checkbox"
                                        :value="r.id"
                                        v-model="selectedResellerIds"
                                        class="w-4 h-4 rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 cursor-pointer"
                                    />
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-bold text-gray-900 dark:text-white">{{ r.name }}</span>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">
                                            {{ r.type }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-slate-400 flex items-center gap-2 mt-0.5 flex-wrap">
                                        <span class="font-mono">{{ r.code }}</span>
                                        <span>&middot;</span>
                                        <span>{{ r.phone }}</span>
                                        <a
                                            v-if="r.phone && r.phone !== '-'"
                                            :href="`https://wa.me/${formatWa(r.phone)}?text=${encodeURIComponent(getWaResellerMessage(r))}`"
                                            target="_blank"
                                            class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold hover:underline"
                                        >
                                            💬 WA
                                        </a>
                                        <span v-if="r.area_name && r.area_name !== '-'" class="text-[10px] bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 px-1.5 py-0.5 rounded font-medium border border-slate-200/60 dark:border-slate-600">
                                            📍 {{ r.area_name }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="text-sm font-black font-mono text-gray-900 dark:text-white">
                                        Saldo: Rp {{ formatRupiah(r.balance) }}
                                    </div>
                                    <div class="text-[11px] font-mono mt-0.5 flex items-center gap-2">
                                        <span class="text-emerald-700 dark:text-emerald-400 font-bold">+Rp {{ formatRupiah(r.total_credit) }}</span>
                                        <span class="text-gray-300">|</span>
                                        <span class="text-rose-600 dark:text-rose-400">-Rp {{ formatRupiah(r.total_debit) }}</span>
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div v-if="r.total_kasbon > 0 || r.piutang > 0" class="text-xs text-gray-500 dark:text-slate-400">
                                        Kasbon: <span class="font-mono font-semibold text-gray-800 dark:text-slate-200">Rp {{ formatRupiah(r.total_kasbon) }}</span>
                                    </div>
                                    <div v-if="r.piutang > 0" class="text-sm font-black font-mono mt-0.5 text-rose-600 dark:text-rose-400">
                                        Sisa Kasbon: Rp {{ formatRupiah(r.piutang) }}
                                    </div>
                                    <div v-if="Number(r.consignment_unsettled_amount || 0) > 0" class="mt-0.5">
                                        <div class="text-sm font-black font-mono text-amber-700 dark:text-amber-300 flex items-center gap-1.5 flex-wrap">
                                            <span>🤝 Setor Konsinyasi: Rp {{ formatRupiah(r.consignment_unsettled_amount) }}</span>
                                            <span v-if="r.consignment_is_partial" class="px-1.5 py-0.5 rounded text-[9px] font-extrabold bg-sky-100 text-sky-800 border border-sky-200">💳 Sebagian</span>
                                        </div>
                                        <div class="text-[10px] font-bold text-amber-600 dark:text-amber-400">
                                            {{ r.consignment_unsettled_qty }} terjual belum lunas ({{ r.consignment_available_count || 0 }} stok<span v-if="r.consignment_settled_amount > 0"> &bull; sudah setor Rp {{ formatRupiah(r.consignment_settled_amount) }}</span>)
                                        </div>
                                    </div>
                                    <div v-else-if="Number(r.consignment_settled_amount || 0) > 0 && r.piutang <= 0" class="text-xs font-bold text-teal-700 dark:text-teal-400 mt-0.5">
                                        ✓ Konsinyasi Disetor: Rp {{ formatRupiah(r.consignment_settled_amount) }}
                                    </div>
                                    <div v-else-if="r.piutang <= 0" class="text-sm font-black font-mono mt-0.5 text-emerald-700 dark:text-emerald-400">
                                        Tidak Ada Tunggakan
                                    </div>
                                    <div v-if="r.pending_amount > 0" class="text-[10px] font-bold text-amber-700 dark:text-amber-300 mt-0.5">
                                        Pending Validasi Kasbon: Rp {{ formatRupiah(r.pending_amount) }}
                                    </div>
                                    <div v-if="Number(r.consignment_pending_amount || 0) > 0" class="text-[10px] font-bold text-amber-700 dark:text-amber-300 mt-0.5">
                                        ⏳ Pending Validasi Konsinyasi: Rp {{ formatRupiah(r.consignment_pending_amount) }}
                                    </div>
                                </td>
                                <td class="px-5 py-4">
                                    <div class="text-xs font-bold text-gray-800 dark:text-slate-200">
                                        {{ r.tx_count }} Transaksi
                                        <span v-if="r.voucher_total_count > 0" class="text-indigo-600 dark:text-indigo-400 font-normal">({{ r.voucher_sold_count }}/{{ r.voucher_total_count }} voucher)</span>
                                    </div>
                                    <div class="text-[11px] text-gray-500 dark:text-slate-400 mt-0.5">
                                        {{ formatDateTime(r.last_tx_at) }}
                                    </div>
                                    <div class="text-[11px] text-gray-500 dark:text-slate-400 truncate max-w-[240px]" :title="r.last_tx_label">
                                        {{ r.last_tx_label }}
                                    </div>
                                </td>
                                <td class="px-5 py-4 whitespace-nowrap text-right text-xs font-semibold">
                                    <div class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            v-if="permissions?.can_settle_consignment && Number(r.consignment_effective_remaining ?? r.consignment_unsettled_amount ?? 0) > 0"
                                            type="button"
                                            @click="openSettleConsignmentModal(r)"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl font-extrabold shadow-xs transition-all cursor-pointer"
                                            :title="`Terima setoran konsinyasi Rp ${formatRupiah(r.consignment_effective_remaining ?? r.consignment_unsettled_amount)}`"
                                        >
                                            <span>💰 Terima Setoran</span>
                                        </button>
                                        <Link
                                            v-else-if="Number(r.consignment_pending_amount || 0) > 0"
                                            href="/reseller-settlements?tab=pending&type=consignment"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 rounded-xl border border-amber-200 dark:border-amber-800 text-[11px] font-bold"
                                        >
                                            ⏳ Menunggu Validasi
                                        </Link>
                                        <button
                                            type="button"
                                            @click="openPrintReseller(r, 'print')"
                                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 dark:bg-emerald-950/50 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 rounded-xl border border-emerald-200 dark:border-emerald-800 font-bold transition-all cursor-pointer"
                                            title="Cetak rekap transaksi & lembar penagihan reseller ini"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                            <span>Print</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="openPrintReseller(r, 'pdf')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 rounded-xl border border-rose-200 dark:border-rose-800 font-bold transition-all cursor-pointer"
                                            title="Download PDF rekap transaksi & penagihan reseller ini"
                                        >
                                            <span>PDF</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!transactingResellers.length">
                                <td colspan="6" class="px-6 py-12 text-center text-gray-500 dark:text-slate-400">
                                    <svg class="w-10 h-10 text-gray-300 dark:text-slate-600 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                    </svg>
                                    <p class="font-medium text-gray-600 dark:text-slate-300">Belum ada reseller bertransaksi yang cocok dengan filter</p>
                                    <p class="text-xs text-gray-400 dark:text-slate-500 mt-1">Reseller otomatis tampil di sini setelah memiliki transaksi saldo, kasbon, atau penjualan voucher.</p>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Table Content: TAB TAGIHAN KASBON -->
                <div v-else class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-gray-200 dark:divide-slate-700">
                        <thead class="bg-gray-50/80 dark:bg-slate-900/60">
                            <tr>
                                <th scope="col" class="px-6 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">No. Tagihan</th>
                                <th scope="col" class="px-6 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Reseller / Wilayah</th>
                                <th scope="col" class="px-6 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Total / Sisa Kasbon</th>
                                <th scope="col" class="px-6 py-3.5 text-left text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">
                                    <span v-if="activeTab === 'paid'">Tgl Bayar Lunas</span>
                                    <span v-else-if="activeTab === 'promise'">Tgl Janji Bayar</span>
                                    <span v-else>Jatuh Tempo</span>
                                </th>
                                <th scope="col" class="px-6 py-3.5 text-right text-xs font-black text-gray-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-800 divide-y divide-gray-100 dark:divide-slate-700/60">
                            <tr v-for="inv in invoices.data" :key="inv.id" class="hover:bg-indigo-50/30 dark:hover:bg-slate-700/40 transition-colors">
                                <!-- No. Tagihan -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900 dark:text-white">{{ inv.invoice_number }}</div>
                                    <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
                                        <span v-if="inv.status === 'unpaid'" class="bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 px-2 py-0.5 rounded text-[11px] font-bold border border-rose-200 dark:border-rose-800">Belum Lunas</span>
                                        <span v-else-if="inv.status === 'partial'" class="bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 px-2 py-0.5 rounded text-[11px] font-bold border border-amber-200 dark:border-amber-800">Sebagian</span>
                                        <span v-else-if="inv.status === 'paid'" class="bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 px-2 py-0.5 rounded text-[11px] font-bold border border-emerald-200 dark:border-emerald-800">Lunas</span>
                                        <span v-if="inv.period_label" class="text-[11px] text-gray-500 dark:text-slate-400 font-medium">({{ inv.period_label }})</span>
                                    </div>
                                </td>

                                <!-- Reseller / Wilayah -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-sm font-bold text-gray-900 dark:text-white flex items-center gap-1.5 flex-wrap">
                                        <span>{{ inv.display_name || inv.customer?.name || 'Reseller' }}</span>
                                        <span
                                            v-if="inv.is_system_voucher_kasbon"
                                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800"
                                        >
                                            🏢 Voucher System
                                        </span>
                                        <span
                                            v-if="inv.requires_validation_kasbon"
                                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-extrabold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800"
                                            title="Paket Wajib Kasbon: Pelunasan wajib melalui Penagihan Kasbon dan Validasi Pelunasan"
                                        >
                                            🔒 Wajib Validasi
                                        </span>
                                    </div>
                                    <div v-if="inv.voucher_summary || inv.creator_name" class="flex items-center gap-1.5 flex-wrap mt-0.5">
                                        <span v-if="inv.voucher_summary" class="text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
                                            {{ inv.voucher_summary }}
                                        </span>
                                        <span v-if="inv.creator_name" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800" title="Akun pembuat">
                                            ✍️ {{ inv.creator_name }}
                                        </span>
                                    </div>
                                    <div class="text-xs text-gray-500 dark:text-slate-400 flex items-center gap-2 mt-0.5">
                                        <span>{{ getCustomerPhone(inv) }}</span>
                                        <a 
                                            v-if="getCustomerPhone(inv) !== '-'" 
                                            :href="`https://wa.me/${formatWa(getCustomerPhone(inv))}?text=${encodeURIComponent(getWaInvoiceMessage(inv))}`" 
                                            target="_blank" 
                                            class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold hover:underline flex items-center gap-0.5"
                                            title="Kirim pesan penagihan kasbon via WhatsApp"
                                        >
                                            <span>💬 WA</span>
                                        </a>
                                        <span v-if="inv.customer?.area_model?.name || inv.customer?.area" class="text-[10px] bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 px-1.5 py-0.5 rounded font-medium border border-slate-200/60 dark:border-slate-600">
                                            📍 {{ inv.customer?.area_model?.name || inv.customer?.area }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Total / Sisa -->
                                <td class="px-6 py-4 whitespace-nowrap">
                                    <div class="text-xs font-medium text-gray-500 dark:text-slate-400">Total: Rp {{ formatRupiah(inv.amount) }}</div>
                                    <div class="text-sm font-black text-indigo-600 dark:text-indigo-400 mt-0.5">Sisa: Rp {{ formatRupiah(inv.remaining) }}</div>
                                    <div v-if="inv.pending_amount > 0" class="mt-1 flex items-center gap-1.5 bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 px-2 py-0.5 rounded-md text-[10px] font-bold border border-amber-200 dark:border-amber-800 w-max">
                                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                                        Pending: Rp {{ formatRupiah(inv.pending_amount) }}
                                    </div>
                                </td>

                                <!-- Tanggal -->
                                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500 dark:text-slate-400">
                                    <template v-if="activeTab === 'paid'">
                                        <div class="font-medium text-gray-900 dark:text-white">
                                            {{ getPaidDateLabel(inv) }}
                                        </div>
                                    </template>
                                    <template v-else-if="activeTab === 'promise'">
                                        <div class="font-bold text-purple-700 dark:text-purple-400 flex items-center gap-1.5">
                                            <svg class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            {{ inv.promise_date ? new Date(inv.promise_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) : '-' }}
                                        </div>
                                        <div class="text-[11px] text-gray-500 dark:text-slate-400 mt-0.5">
                                            Tempo: {{ new Date(inv.due_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) }}
                                        </div>
                                    </template>
                                    <template v-else>
                                        <div class="font-bold text-gray-900 dark:text-white">
                                            {{ inv.due_date ? new Date(inv.due_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) : '-' }}
                                        </div>
                                        <div v-if="inv.issued_date" class="text-[10px] text-gray-400 dark:text-slate-500 mt-0.5 flex items-center gap-1 flex-wrap">
                                            <span>Order: {{ new Date(inv.issued_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short'}) }}</span>
                                            <span v-if="inv.is_issued_today" class="px-1 py-0.2 rounded bg-indigo-50 dark:bg-indigo-950/60 text-indigo-700 dark:text-indigo-300 font-bold border border-indigo-200 dark:border-indigo-800">🆕 Hari Ini</span>
                                        </div>
                                        <div v-if="inv.status !== 'paid'" :class="getDueDuration(inv).class" class="text-[11px] font-bold mt-1">
                                            {{ getDueDuration(inv).text }}
                                        </div>
                                        <div v-if="inv.promise_date && inv.status !== 'paid'" class="mt-1 flex items-center gap-1 bg-purple-50 dark:bg-purple-950/60 text-purple-800 dark:text-purple-300 px-2 py-0.5 rounded-md text-[10px] font-bold border border-purple-200 dark:border-purple-800 w-max">
                                            <svg class="w-3 h-3 text-purple-600 dark:text-purple-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            Janji: {{ new Date(inv.promise_date).toLocaleDateString('id-ID', {day: '2-digit', month: 'short', year: 'numeric'}) }}
                                        </div>
                                    </template>
                                </td>

                                <!-- Aksi -->
                                <td class="px-6 py-4 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <!-- Tombol Terima Uang (Jika belum lunas & sisa > 0) -->
                                        <button 
                                            v-if="inv.status !== 'paid' && inv.effective_remaining > 0" 
                                            type="button"
                                            @click="openModal(inv)" 
                                            class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-xl shadow-xs transition-all hover:shadow text-xs font-bold ring-1 ring-indigo-700/50 cursor-pointer active:scale-95"
                                        >
                                            💰 Terima Uang
                                        </button>
                                        <span v-else-if="inv.status !== 'paid' && inv.effective_remaining <= 0" class="text-[11px] font-bold text-amber-600 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/60 px-2.5 py-1 rounded-lg border border-amber-200 dark:border-amber-800">
                                            Menunggu Validasi
                                        </span>

                                        <!-- Tombol Janji Bayar (Jika belum lunas) -->
                                        <button 
                                            v-if="inv.status !== 'paid'" 
                                            type="button"
                                            @click="openPromiseModal(inv)" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-xs font-bold transition-all border shadow-2xs cursor-pointer"
                                            :class="inv.promise_date ? 'bg-amber-100 dark:bg-amber-950/60 hover:bg-amber-200 dark:hover:bg-amber-900/60 text-amber-900 dark:text-amber-200 border-amber-300 dark:border-amber-700' : 'bg-amber-50 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800'"
                                            title="Atur / Ubah Janji Bayar"
                                        >
                                            <svg class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                            <span>{{ inv.promise_date ? 'Ubah Janji' : 'Janji Bayar' }}</span>
                                        </button>

                                        <!-- Status Lunas jika Paid -->
                                        <span v-if="inv.status === 'paid'" class="text-emerald-700 dark:text-emerald-300 font-bold text-xs bg-emerald-50 dark:bg-emerald-950/60 px-2.5 py-1 rounded-lg border border-emerald-200 dark:border-emerald-800">
                                            ✓ Lunas
                                        </span>

                                        <!-- Tombol Print Nota Kasbon -->
                                        <button
                                            type="button"
                                            @click="openPrintInvoice(inv, 'print')"
                                            class="inline-flex items-center gap-1 bg-emerald-50 dark:bg-emerald-950/50 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 px-2.5 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800 text-xs font-bold transition-all shadow-2xs cursor-pointer"
                                            title="Cetak Nota / Kwitansi Kasbon Reseller"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                            <span>Print</span>
                                        </button>

                                        <!-- Tombol Rollback (Hanya Admin/Keuangan jika sudah lunas, bayar sebagian, atau punya transaksi pembayaran) -->
                                        <button 
                                            v-if="permissions?.can_rollback && (inv.status === 'paid' || inv.status === 'partial' || (inv.payments && inv.payments.length > 0))" 
                                            type="button"
                                            @click="rollbackInvoice(inv)" 
                                            class="inline-flex items-center gap-1 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 px-2.5 py-1.5 rounded-xl border border-rose-200 dark:border-rose-800 text-xs font-bold transition-all shadow-2xs cursor-pointer"
                                            title="Batalkan pembayaran / Rollback status invoice"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                                            <span>Rollback</span>
                                        </button>

                                        <!-- Tombol Hapus Tagihan Kasbon (Hanya Admin/Keuangan) -->
                                        <button 
                                            v-if="permissions?.can_delete"
                                            type="button"
                                            @click="deleteInvoice(inv)" 
                                            class="inline-flex items-center gap-1 bg-rose-50 dark:bg-rose-950/50 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-700 dark:text-rose-300 px-2.5 py-1.5 rounded-xl border border-rose-200 dark:border-rose-800 text-xs font-bold transition-all shadow-2xs cursor-pointer"
                                            title="Hapus tagihan kasbon ini"
                                        >
                                            <svg class="w-3.5 h-3.5 text-rose-600 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!invoices.data.length">
                                <td colspan="5" class="px-6 py-12 text-center text-gray-500 dark:text-slate-400">
                                    <svg class="w-10 h-10 text-gray-300 dark:text-slate-600 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                    <p class="font-medium text-gray-600 dark:text-slate-300">Tidak ada kasbon reseller yang cocok dengan filter</p>
                                    <p class="text-xs text-gray-400 dark:text-slate-500 mt-1">
                                        {{ hasActiveFilters ? 'Coba ubah tanggal, pilihan wilayah, atau kata kunci pencarian Anda' : 'Tagihan kasbon muncul otomatis saat Admin menyetujui atau membuat Top Up Saldo metode Kasbon.' }}
                                    </p>
                                    <Link
                                        v-if="!hasActiveFilters && permissions?.can_create_kasbon"
                                        href="/reseller-requests"
                                        class="mt-3 inline-flex items-center gap-1.5 px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-xs transition-colors"
                                    >
                                        <span>+ Buat / Kelola Top Up Kasbon Reseller</span>
                                    </Link>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer (Khusus tab Tagihan Kasbon) -->
                <div v-if="activeTab !== 'resellers' && invoices.links && invoices.links.length > 3" class="px-6 py-4 bg-gray-50/50 dark:bg-slate-800 border-t border-gray-100 dark:border-slate-700 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <div class="text-xs text-gray-500 dark:text-slate-400">
                        Menampilkan <span class="font-bold text-gray-800 dark:text-white">{{ invoices.from || 0 }}</span> - <span class="font-bold text-gray-800 dark:text-white">{{ invoices.to || 0 }}</span> dari <span class="font-bold text-gray-800 dark:text-white">{{ invoices.total || 0 }}</span> tagihan kasbon
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <Link 
                            v-for="(link, i) in invoices.links" 
                            :key="i" 
                            :href="link.url || '#'" 
                            v-html="link.label"
                            preserve-scroll
                            preserve-state
                            class="px-3 py-1.5 text-xs rounded-lg border transition-all"
                            :class="[
                                link.active ? 'bg-indigo-600 text-white font-bold border-indigo-600 shadow-sm' : 'bg-white dark:bg-slate-700 text-gray-600 dark:text-slate-200 hover:bg-gray-50 dark:hover:bg-slate-600 border-gray-200 dark:border-slate-600',
                                !link.url ? 'opacity-40 pointer-events-none' : ''
                            ]"
                        />
                    </div>
                </div>

            </div>
        </div>

        <!-- Collect Modal -->
        <div v-if="showModal && selectedInvoice" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-gray-900/60 dark:bg-black/70 backdrop-blur-sm transition-opacity" @click="showModal = false"></div>
            <div class="relative z-10 bg-white dark:bg-slate-800 rounded-2xl sm:rounded-3xl text-left overflow-hidden shadow-2xl transform transition-all sm:max-w-lg w-full max-h-[90vh] flex flex-col border border-gray-100 dark:border-slate-700">
                <div class="bg-gradient-to-r from-indigo-600 to-purple-600 px-5 sm:px-6 py-4 text-white flex items-center justify-between shrink-0">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold leading-tight">Penerimaan Uang Kasbon</h3>
                        <p class="text-xs text-indigo-100 mt-0.5">Invoice #{{ selectedInvoice.invoice_number }} &middot; {{ selectedInvoice.display_name || selectedInvoice.customer?.name || 'Voucher System' }}</p>
                    </div>
                    <button type="button" @click="showModal = false" class="text-white/80 hover:text-white p-1 rounded-xl hover:bg-white/10 transition shrink-0 cursor-pointer">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <div class="p-4 sm:p-6 overflow-y-auto flex-1 space-y-4">
                    <div class="bg-indigo-50/70 dark:bg-slate-900/60 border border-indigo-100 dark:border-slate-700 p-3.5 rounded-2xl">
                        <p class="text-[11px] text-indigo-600 dark:text-indigo-400 uppercase font-bold tracking-wider mb-1">Sisa Tagihan Kasbon Bisa Diterima</p>
                        <p class="font-black text-xl sm:text-2xl text-indigo-950 dark:text-white break-words">Rp {{ formatRupiah(selectedInvoice.effective_remaining) }}</p>
                        <p v-if="selectedInvoice.pending_amount > 0" class="text-xs text-amber-600 dark:text-amber-400 mt-2 flex items-start gap-1">
                            <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <span>Ada pembayaran Rp {{ formatRupiah(selectedInvoice.pending_amount) }} sedang menunggu validasi admin.</span>
                        </p>
                    </div>
                    
                    <!-- History Area -->
                    <div v-if="selectedInvoice.payments && selectedInvoice.payments.length > 0" class="bg-gray-50 dark:bg-slate-900/60 p-3.5 rounded-2xl border border-gray-100 dark:border-slate-700">
                        <p class="text-xs font-bold text-gray-700 dark:text-slate-300 mb-2 uppercase tracking-wide">Riwayat Cicilan / Pembayaran Kasbon</p>
                        <ul class="space-y-2">
                            <li v-for="pay in selectedInvoice.payments" :key="pay.id" class="flex flex-wrap justify-between items-center gap-1 text-sm border-b border-gray-200 dark:border-slate-700 pb-1.5 last:border-0 last:pb-0">
                                <div>
                                    <span class="font-semibold text-gray-800 dark:text-white">Rp {{ formatRupiah(pay.amount) }}</span>
                                    <span class="text-xs text-gray-500 dark:text-slate-400 ml-2">({{ new Date(pay.payment_date).toLocaleDateString('id-ID') }})</span>
                                </div>
                                <span v-if="pay.status === 'verified'" class="text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800">Lunas</span>
                                <span v-else-if="pay.status === 'pending'" class="text-xs font-bold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-800">Menunggu Validasi</span>
                            </li>
                        </ul>
                    </div>
                    
                    <form @submit.prevent="submitCollection" class="space-y-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">Tanggal Penerimaan</label>
                            <input type="date" v-model="form.payment_date" class="block w-full border-gray-300 dark:border-slate-700 bg-gray-50 dark:bg-slate-900 text-gray-900 dark:text-white rounded-xl text-xs py-2 px-3" required>
                        </div>

                        <!-- Pilihan Jenis Pembayaran (Penuh vs Sebagian) -->
                        <div>
                            <label class="block text-[11px] uppercase tracking-wider font-bold text-gray-600 dark:text-slate-400 mb-2">Tipe Pembayaran</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <button 
                                    type="button" 
                                    @click="setPaymentType('full')"
                                    class="p-2.5 rounded-xl border text-xs font-bold flex items-center justify-center gap-2 transition-all cursor-pointer"
                                    :class="paymentType === 'full' 
                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm shadow-indigo-200' 
                                        : 'bg-gray-50 dark:bg-slate-900 hover:bg-gray-100 dark:hover:bg-slate-700 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-700'"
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
                                        : 'bg-gray-50 dark:bg-slate-900 hover:bg-gray-100 dark:hover:bg-slate-700 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-700'"
                                >
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                    <span>Bayar Sebagian (Cicil)</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] uppercase tracking-wider font-bold text-gray-600 dark:text-slate-400 mb-1">
                                Nominal Diterima (Rp) <span class="text-rose-500">*</span>
                            </label>
                            <input 
                                type="number" 
                                v-model.number="form.amount" 
                                :min="Math.min(1000, selectedInvoice.effective_remaining || 1)"
                                :max="selectedInvoice.effective_remaining"
                                class="block w-full border-gray-200 dark:border-slate-700 bg-gray-50 dark:bg-slate-900 text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 rounded-xl font-bold text-lg px-4 py-2.5 font-mono" 
                                required 
                            />

                            <!-- Quick Chips -->
                            <div class="flex items-center gap-1.5 flex-wrap mt-2">
                                <button 
                                    type="button" 
                                    @click="form.amount = selectedInvoice.effective_remaining"
                                    class="text-[11px] font-bold px-2.5 py-1 rounded-lg border transition cursor-pointer"
                                    :class="form.amount === selectedInvoice.effective_remaining ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-gray-100 dark:bg-slate-700 hover:bg-gray-200 dark:hover:bg-slate-600 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-600'"
                                >
                                    Bayar Penuh (Rp {{ formatRupiah(selectedInvoice.effective_remaining) }})
                                </button>
                                <button 
                                    v-if="selectedInvoice.effective_remaining >= 2000"
                                    type="button" 
                                    @click="form.amount = Math.floor(selectedInvoice.effective_remaining / 2)"
                                    class="text-[11px] font-bold px-2.5 py-1 rounded-lg border transition cursor-pointer"
                                    :class="form.amount === Math.floor(selectedInvoice.effective_remaining / 2) ? 'bg-indigo-600 text-white border-indigo-600' : 'bg-gray-100 dark:bg-slate-700 hover:bg-gray-200 dark:hover:bg-slate-600 text-gray-700 dark:text-slate-200 border-gray-200 dark:border-slate-600'"
                                >
                                    50% (Rp {{ formatRupiah(Math.floor(selectedInvoice.effective_remaining / 2)) }})
                                </button>
                            </div>

                            <!-- Kalkulasi Sisa untuk Pembayaran Sebagian -->
                            <div v-if="paymentType === 'partial'" class="mt-2.5 p-3 bg-amber-50/80 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 rounded-xl space-y-1 text-xs">
                                <div class="flex flex-wrap justify-between gap-1 text-gray-600 dark:text-slate-300">
                                    <span>Total Sisa Saat Ini:</span>
                                    <span class="font-bold font-mono">Rp {{ formatRupiah(selectedInvoice.effective_remaining) }}</span>
                                </div>
                                <div class="flex flex-wrap justify-between gap-1 text-indigo-700 dark:text-indigo-300">
                                    <span>Nominal Dibayar Sekarang:</span>
                                    <span class="font-bold font-mono">- Rp {{ formatRupiah(form.amount || 0) }}</span>
                                </div>
                                <div class="border-t border-amber-200 dark:border-amber-800 pt-1 flex flex-wrap justify-between gap-1 font-bold" :class="remainingAfterPartial > 0 ? 'text-amber-800 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-400'">
                                    <span>Sisa Tagihan Berikutnya:</span>
                                    <span class="font-mono">Rp {{ formatRupiah(Math.max(0, remainingAfterPartial)) }}</span>
                                </div>
                                <p v-if="remainingAfterPartial > 0" class="text-[10px] text-amber-700 dark:text-amber-400 mt-0.5">
                                    ℹ️ Tagihan ini akan berstatus <strong>Bayar Sebagian (Partial)</strong> hingga sisa Rp {{ formatRupiah(remainingAfterPartial) }} dilunasi.
                                </p>
                                <p v-else class="text-[10px] text-emerald-700 dark:text-emerald-400 mt-0.5 font-bold">
                                    ✓ Nominal ini akan melunasi seluruh tagihan.
                                </p>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">Metode Bayar</label>
                            <select v-model="form.payment_method" class="block w-full border-gray-300 dark:border-slate-700 bg-gray-50 dark:bg-slate-900 text-gray-900 dark:text-white rounded-xl text-xs py-2 px-3" required>
                                <option value="cash">Tunai (Cash)</option>
                                <option value="transfer">Transfer Bank</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">Catatan</label>
                            <textarea v-model="form.notes" rows="2" class="block w-full border-gray-300 dark:border-slate-700 bg-gray-50 dark:bg-slate-900 text-gray-900 dark:text-white rounded-xl text-xs p-3"></textarea>
                        </div>

                        <div v-if="selectedInvoice.requires_validation_kasbon" class="bg-amber-50/90 dark:bg-amber-950/40 p-3 rounded-2xl border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-200">
                            <div class="font-extrabold flex items-center gap-1.5">
                                <span>🔒 Paket Wajib Kasbon (Wajib Validasi Finance)</span>
                            </div>
                            <p class="text-[11px] mt-0.5 text-amber-800 dark:text-amber-300">
                                Penerimaan yang dicatat di sini otomatis masuk antrean <strong>Menunggu Validasi</strong> di menu <strong>Pelunasan Reseller</strong>, lalu voucher otomatis Lunas setelah divalidasi.
                            </p>
                        </div>

                        <div v-else-if="permissions?.can_direct_pay" class="flex items-start bg-indigo-50/80 dark:bg-slate-900/60 p-3 rounded-2xl border border-indigo-100 dark:border-slate-700">
                            <div class="flex items-center h-5">
                                <input id="direct" v-model="form.is_direct_payment" type="checkbox" class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded cursor-pointer">
                            </div>
                            <div class="ml-3 text-xs">
                                <label for="direct" class="font-bold text-indigo-900 dark:text-indigo-300 cursor-pointer">Pembayaran Langsung di Kantor</label>
                                <p class="text-indigo-700 dark:text-slate-400 text-[11px] mt-0.5">Mencentang ini akan langsung melunaskan kasbon (bypass verifikasi admin). Gunakan jika uang sudah ada di kasir.</p>
                            </div>
                        </div>

                        <div class="pt-4 flex flex-wrap items-center justify-end gap-2.5 sm:gap-3 border-t border-gray-100 dark:border-slate-700">
                            <button type="button" @click="showModal = false" class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl border border-gray-300 dark:border-slate-600 text-xs font-bold text-gray-700 dark:text-slate-300 hover:bg-gray-50 dark:hover:bg-slate-700 transition cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" :disabled="form.processing" class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-md shadow-indigo-200 dark:shadow-indigo-950/50 transition cursor-pointer disabled:opacity-50">
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>Catat Penerimaan</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- ── JANJI BAYAR MODAL RESELLER ── -->
        <Teleport to="body">
            <div v-if="showPromiseModal" class="fixed inset-0 z-100 flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 dark:bg-black/70 backdrop-blur-sm transition-opacity" @click="closePromiseModal"></div>

                <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-2xl overflow-hidden w-full max-w-md max-h-[90vh] flex flex-col relative z-10 border border-gray-100 dark:border-slate-700">
                    <div class="px-5 py-4 border-b border-gray-100 dark:border-slate-700 flex items-center justify-between bg-amber-50/60 dark:bg-slate-850 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 flex items-center justify-center text-lg shrink-0">
                                📅
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">Atur Janji Bayar Kasbon</h3>
                                <p class="text-xs font-semibold text-gray-500 dark:text-slate-400 mt-0.5 truncate">
                                    {{ promiseInvoice?.customer?.name }} &middot; #{{ promiseInvoice?.invoice_number }}
                                </p>
                            </div>
                        </div>
                        <button type="button" @click="closePromiseModal" class="text-gray-400 hover:text-red-500 hover:bg-red-50 dark:hover:bg-slate-700 p-2 rounded-xl transition-colors shrink-0 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitPromise" class="flex flex-col flex-1 overflow-hidden">
                        <div class="p-4 sm:p-6 space-y-4 overflow-y-auto flex-1">
                            <div class="p-3.5 bg-indigo-50/60 dark:bg-slate-900/60 border border-indigo-100 dark:border-slate-700 rounded-2xl flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-bold text-gray-600 dark:text-slate-300">Sisa Tagihan Kasbon:</span>
                                <span class="text-sm font-black font-mono text-indigo-700 dark:text-indigo-400">Rp {{ formatRupiah(promiseInvoice?.remaining) }}</span>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-gray-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Tanggal Janji Bayar <span class="text-rose-500">*</span>
                                </label>
                                <input 
                                    type="date" 
                                    v-model="promiseForm.promise_date" 
                                    required 
                                    :min="todayLocalDate" 
                                    class="w-full px-4 py-2.5 bg-gray-50 dark:bg-slate-900 border border-gray-200 dark:border-slate-700 rounded-xl text-sm font-bold text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent transition-all"
                                />
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-gray-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Catatan / Keterangan (Opsional)
                                </label>
                                <textarea 
                                    v-model="promiseForm.notes" 
                                    rows="2" 
                                    placeholder="Contoh: Reseller janji setoran setelah voucher habis tgl 20..." 
                                    class="w-full px-4 py-2.5 bg-gray-50 dark:bg-slate-900 border border-gray-200 dark:border-slate-700 rounded-xl text-xs text-gray-900 dark:text-white focus:bg-white dark:focus:bg-slate-900 focus:outline-none focus:ring-2 focus:ring-amber-500 focus:border-transparent transition-all"
                                ></textarea>
                            </div>

                            <p class="text-[11px] text-gray-500 dark:text-slate-400 leading-relaxed bg-amber-50/40 dark:bg-amber-950/30 p-3 rounded-xl border border-amber-100/60 dark:border-amber-800/40">
                                ℹ️ Tagihan ini akan ditandai dengan tanggal janji bayar dan otomatis tersinkronisasi ke daftar Invoice Pelanggan/Reseller.
                            </p>
                        </div>

                        <div class="px-5 py-3.5 border-t border-gray-100 dark:border-slate-700 bg-gray-50/50 dark:bg-slate-850 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <div>
                                <button 
                                    v-if="promiseInvoice?.promise_date"
                                    type="button" 
                                    @click="removePromise" 
                                    class="px-3.5 py-2 text-xs font-bold text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/50 rounded-xl transition-colors border border-rose-200 dark:border-rose-800 whitespace-nowrap cursor-pointer"
                                >
                                    Hapus Janji
                                </button>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 ml-auto">
                                <button type="button" @click="closePromiseModal" class="px-4 py-2 text-xs font-bold text-gray-600 dark:text-slate-300 hover:bg-gray-200 dark:hover:bg-slate-700 bg-gray-100 dark:bg-slate-800 rounded-xl transition-colors cursor-pointer">
                                    Batal
                                </button>
                                <button type="submit" :disabled="promiseForm.processing" class="px-5 py-2 bg-amber-500 hover:bg-amber-600 text-white rounded-xl text-xs font-bold transition-all shadow-xs shadow-amber-200 flex items-center gap-1.5 whitespace-nowrap cursor-pointer disabled:opacity-50">
                                    {{ promiseForm.processing ? 'Menyimpan...' : 'Simpan Janji Bayar' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Terima Setoran Konsinyasi / Titip Jual (Lunas & Bayar Sebagian) -->
        <Teleport to="body">
            <div v-if="settleConsignmentModal.open" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs" @click.self="closeSettleConsignmentModal">
                <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl border border-gray-200 dark:border-slate-700 w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 dark:border-slate-800 flex items-center justify-between gap-3 bg-gradient-to-r from-emerald-50 via-teal-50/60 to-white dark:from-emerald-950/40 dark:via-slate-900 dark:to-slate-900 shrink-0">
                        <div>
                            <h3 class="text-base font-black text-gray-900 dark:text-white">
                                💰 Terima Setoran Konsinyasi
                            </h3>
                            <p class="text-xs text-gray-600 dark:text-slate-400 mt-0.5">
                                {{ settleConsignmentModal.resellerName }} &bull; Hanya voucher konsinyasi terjual
                            </p>
                        </div>
                        <button type="button" @click="closeSettleConsignmentModal" class="p-2 rounded-xl text-gray-400 hover:bg-gray-100 dark:hover:bg-slate-800 hover:text-gray-700 cursor-pointer">✕</button>
                    </div>

                    <form @submit.prevent="submitSettleConsignment" class="p-5 space-y-4 overflow-y-auto">
                        <!-- Rincian Wajib Setor -->
                        <div class="rounded-xl border border-indigo-100 dark:border-slate-700 bg-indigo-50/40 dark:bg-slate-800/60 p-3 space-y-2">
                            <div class="flex items-center justify-between text-[11px] font-bold text-indigo-900 dark:text-indigo-300">
                                <span>Rincian Sisa Wajib Setor ke ISP</span>
                                <span class="font-mono">{{ selectedConsignmentSummary.qty }} voucher terjual</span>
                            </div>
                            <div class="divide-y divide-indigo-100/80 dark:divide-slate-700 text-xs">
                                <div v-for="b in settleConsignmentModal.breakdown" :key="b.profile_id" class="py-1.5 flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-bold text-gray-800 dark:text-slate-100">{{ b.profile_name }}</span>
                                        <span class="text-[11px] text-gray-500 ml-1">({{ b.qty }} pcs)</span>
                                        <span v-if="Number(b.paid_amount || 0) > 0" class="ml-1 text-[10px] font-bold text-sky-700 dark:text-sky-400">
                                            • sudah setor Rp {{ formatRupiah(b.paid_amount) }}
                                        </span>
                                    </div>
                                    <span class="font-extrabold text-indigo-700 dark:text-indigo-300 font-mono">Rp {{ formatRupiah(b.amount) }}</span>
                                </div>
                            </div>
                            <div class="pt-2 border-t border-indigo-200/80 dark:border-slate-600 flex items-center justify-between">
                                <span class="text-xs font-black text-gray-900 dark:text-white uppercase">Sisa Bisa Diterima</span>
                                <span class="text-lg font-black text-indigo-700 dark:text-indigo-300 font-mono">Rp {{ formatRupiah(selectedConsignmentSummary.amount) }}</span>
                            </div>
                            <div v-if="settleConsignmentModal.pendingAmount > 0" class="rounded-lg bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                                ⏳ Ada setoran <strong>Rp {{ formatRupiah(settleConsignmentModal.pendingAmount) }}</strong> sedang menunggu validasi di menu Pelunasan Reseller.
                            </div>
                        </div>

                        <!-- Pilih Cakupan Paket -->
                        <div v-if="settleConsignmentModal.breakdown.length > 1">
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Cakupan Paket yang Disetor</label>
                            <select
                                v-model="settleConsignmentModal.profileId"
                                @change="onConsignmentScopeChange"
                                class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                            >
                                <option value="">Semua Paket Terjual (Sisa Rp {{ formatRupiah(settleConsignmentModal.totalAmount) }})</option>
                                <option v-for="b in settleConsignmentModal.breakdown" :key="b.profile_id" :value="String(b.profile_id)">
                                    Khusus {{ b.profile_name }} — {{ b.qty }} pcs (Sisa Rp {{ formatRupiah(b.amount) }})
                                </option>
                            </select>
                        </div>

                        <!-- Jenis Setoran: Bayar Lunas vs Bayar Sebagian -->
                        <div>
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1.5">Jenis Setoran</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="setConsignmentPaymentMode('full')"
                                    class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl border text-xs font-extrabold transition cursor-pointer"
                                    :class="settleConsignmentModal.paymentMode === 'full'
                                        ? 'border-emerald-500 bg-emerald-50 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 ring-1 ring-emerald-500/40'
                                        : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-gray-600 dark:text-slate-300 hover:bg-gray-50'"
                                >
                                    <span>✓ Bayar Lunas</span>
                                </button>
                                <button
                                    type="button"
                                    @click="setConsignmentPaymentMode('partial')"
                                    class="flex items-center justify-center gap-1.5 p-2.5 rounded-xl border text-xs font-extrabold transition cursor-pointer"
                                    :class="settleConsignmentModal.paymentMode === 'partial'
                                        ? 'border-sky-500 bg-sky-50 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300 ring-1 ring-sky-500/40'
                                        : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-gray-600 dark:text-slate-300 hover:bg-gray-50'"
                                >
                                    <span>💳 Bayar Sebagian</span>
                                </button>
                            </div>
                        </div>

                        <!-- Input Nominal Setoran (Aktif saat Bayar Sebagian) -->
                        <div v-if="settleConsignmentModal.paymentMode === 'partial'" class="rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50/60 dark:bg-sky-950/30 p-3 space-y-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-sky-900 dark:text-sky-300 mb-1">
                                    Nominal Disetor Sekarang (Rp) <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model.number="settleConsignmentModal.amount"
                                    type="number"
                                    min="1"
                                    :max="selectedConsignmentSummary.amount"
                                    step="500"
                                    required
                                    placeholder="Masukkan nominal yang diterima..."
                                    class="w-full rounded-xl border-sky-300 dark:border-sky-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white text-sm font-black font-mono py-2 px-3 focus:ring-2 focus:ring-sky-500"
                                />
                                <p v-if="consignmentAmountError" class="text-[11px] font-bold text-rose-600 dark:text-rose-400 mt-1">
                                    ⚠️ {{ consignmentAmountError }}
                                </p>
                            </div>

                            <!-- Quick Nominal Presets -->
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="text-[10px] font-bold text-sky-800 dark:text-sky-300 uppercase">Cepat:</span>
                                <button
                                    v-for="pct in [25, 50, 75, 100]"
                                    :key="pct"
                                    type="button"
                                    @click="applyConsignmentPercent(pct)"
                                    class="px-2.5 py-1 rounded-lg text-[10px] font-extrabold border transition cursor-pointer"
                                    :class="pct === 100
                                        ? 'bg-emerald-50 border-emerald-300 text-emerald-700 hover:bg-emerald-100'
                                        : 'bg-white dark:bg-slate-800 border-sky-200 dark:border-sky-700 text-sky-700 dark:text-sky-300 hover:bg-sky-100'"
                                >
                                    {{ pct === 100 ? '100% Lunas' : pct + '%' }}
                                </button>
                            </div>

                            <!-- Live Simulasi Sisa -->
                            <div class="pt-2 border-t border-sky-200/80 dark:border-sky-800 grid grid-cols-2 gap-2 text-xs">
                                <div class="bg-white dark:bg-slate-900 rounded-lg p-2 border border-sky-100 dark:border-slate-700">
                                    <div class="text-[10px] text-gray-500 font-semibold">Disetor Sekarang</div>
                                    <div class="font-black font-mono text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiah(effectiveConsignmentPayAmount) }}</div>
                                </div>
                                <div class="bg-white dark:bg-slate-900 rounded-lg p-2 border border-sky-100 dark:border-slate-700">
                                    <div class="text-[10px] text-gray-500 font-semibold">Sisa Setelah Ini</div>
                                    <div class="font-black font-mono" :class="consignmentRemainingAfter > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-emerald-700 dark:text-emerald-400'">
                                        Rp {{ formatRupiah(consignmentRemainingAfter) }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1.5">Metode Penerimaan Uang</label>
                            <div class="grid grid-cols-2 gap-2">
                                <label
                                    :class="settleConsignmentModal.paymentChannel === 'cash' ? 'border-emerald-500 bg-emerald-50/80 dark:bg-emerald-950/40 ring-1 ring-emerald-500/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800'"
                                    class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                >
                                    <input type="radio" value="cash" v-model="settleConsignmentModal.paymentChannel" class="text-emerald-600 focus:ring-emerald-500">
                                    <span class="font-bold text-gray-900 dark:text-white">💵 Tunai / Cash</span>
                                </label>
                                <label
                                    :class="settleConsignmentModal.paymentChannel === 'transfer' ? 'border-indigo-500 bg-indigo-50/80 dark:bg-indigo-950/40 ring-1 ring-indigo-500/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800'"
                                    class="flex items-center gap-2 p-2.5 rounded-xl border cursor-pointer text-xs transition"
                                >
                                    <input type="radio" value="transfer" v-model="settleConsignmentModal.paymentChannel" class="text-indigo-600 focus:ring-indigo-500">
                                    <span class="font-bold text-gray-900 dark:text-white">🏦 Transfer Bank</span>
                                </label>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Tanggal Terima Setoran</label>
                                <input
                                    v-model="settleConsignmentModal.settledDate"
                                    type="date"
                                    required
                                    class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-gray-700 dark:text-slate-300 mb-1">Catatan (Opsional)</label>
                                <input
                                    v-model="settleConsignmentModal.notes"
                                    type="text"
                                    :placeholder="settleConsignmentModal.paymentMode === 'partial' ? 'Contoh: Cicilan tahap 1' : 'Contoh: Setoran mingguan'"
                                    class="w-full rounded-xl border-gray-200 dark:border-slate-700 dark:bg-slate-800 dark:text-white text-xs py-2"
                                />
                            </div>
                        </div>

                        <!-- Riwayat Setoran / Cicilan Sebelumnya -->
                        <div v-if="(settleConsignmentModal.recentSettlements || []).length > 0" class="rounded-xl border border-gray-200 dark:border-slate-700 bg-gray-50/80 dark:bg-slate-800/50 p-3 space-y-1.5">
                            <div class="text-[10px] font-black uppercase tracking-wider text-gray-500 dark:text-slate-400">
                                Riwayat Setoran Konsinyasi Terakhir
                            </div>
                            <div class="divide-y divide-gray-200/70 dark:divide-slate-700 text-[11px]">
                                <div v-for="st in settleConsignmentModal.recentSettlements" :key="st.id" class="py-1 flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <span class="font-bold text-gray-800 dark:text-slate-200">{{ formatDateTime(st.settled_at) }}</span>
                                        <span class="mx-1 text-gray-400">&bull;</span>
                                        <span class="uppercase font-semibold text-gray-600 dark:text-slate-300">{{ st.payment_channel === 'transfer' ? 'Transfer' : 'Tunai' }}</span>
                                        <span v-if="st.status === 'pending'" class="ml-1 px-1.5 py-0.2 rounded text-[9px] font-bold bg-amber-100 text-amber-800">⏳ Pending</span>
                                        <span v-else-if="st.is_partial" class="ml-1 px-1 py-0.2 rounded text-[9px] font-bold bg-sky-100 text-sky-700">✓ Sebagian</span>
                                        <span v-else class="ml-1 px-1 py-0.2 rounded text-[9px] font-bold bg-emerald-100 text-emerald-700">✓ Lunas</span>
                                        <span class="ml-1 text-[10px] text-gray-400">✍️ {{ st.settler_name }}</span>
                                    </div>
                                    <span class="font-black font-mono shrink-0" :class="st.status === 'pending' ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-700 dark:text-emerald-400'">Rp {{ formatRupiah(st.amount) }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Opsi Pembayaran Langsung di Kantor (Khusus Admin / Keuangan, sama persis dengan Kasbon) -->
                        <div v-if="permissions?.can_direct_pay" class="flex items-start bg-indigo-50/80 dark:bg-slate-800/80 p-3 rounded-2xl border border-indigo-100 dark:border-slate-700">
                            <div class="flex items-center h-5">
                                <input
                                    id="direct-consignment"
                                    v-model="settleConsignmentModal.isDirectPayment"
                                    type="checkbox"
                                    class="focus:ring-indigo-500 h-4 w-4 text-indigo-600 border-gray-300 rounded cursor-pointer"
                                />
                            </div>
                            <div class="ml-3 text-xs">
                                <label for="direct-consignment" class="font-bold text-indigo-900 dark:text-indigo-300 cursor-pointer">
                                    Pembayaran Langsung di Kantor
                                </label>
                                <p class="text-indigo-700 dark:text-slate-400 text-[11px] mt-0.5">
                                    Mencentang ini akan langsung memvalidasi setoran &amp; memasukkannya ke Buku Kas Umum (bypass verifikasi). Gunakan jika uang sudah diterima langsung oleh kasir/keuangan.
                                </p>
                            </div>
                        </div>

                        <div
                            class="rounded-xl border px-3 py-2 text-[11px]"
                            :class="settleConsignmentModal.isDirectPayment
                                ? 'bg-emerald-50/80 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300'
                                : 'bg-amber-50/80 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300'"
                        >
                            <template v-if="settleConsignmentModal.isDirectPayment">
                                ✓ Uang setoran <strong>Rp {{ formatRupiah(effectiveConsignmentPayAmount) }}</strong>
                                <span v-if="consignmentRemainingAfter > 0"> (Bayar Sebagian • Sisa <strong>Rp {{ formatRupiah(consignmentRemainingAfter) }}</strong>)</span>
                                <span v-else> (Lunas)</span>
                                langsung divalidasi &amp; tercatat masuk di <strong>Buku Kas Umum ISP</strong> (BKM-VCS) tanpa dobel hitung.
                            </template>
                            <template v-else>
                                ⏳ Setoran <strong>Rp {{ formatRupiah(effectiveConsignmentPayAmount) }}</strong>
                                <span v-if="consignmentRemainingAfter > 0"> (Bayar Sebagian • Sisa <strong>Rp {{ formatRupiah(consignmentRemainingAfter) }}</strong>)</span>
                                <span v-else> (Lunas)</span>
                                akan masuk antrean <strong>Menunggu Validasi</strong> di menu <strong>Pelunasan Reseller</strong>. Dana baru masuk ke Buku Kas Umum setelah disetujui Finance/Admin.
                            </template>
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100 dark:border-slate-800">
                            <button type="button" @click="closeSettleConsignmentModal" class="px-4 py-2 rounded-xl text-xs font-bold bg-gray-100 hover:bg-gray-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-gray-700 dark:text-slate-300 cursor-pointer">
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="settleConsignmentModal.processing || selectedConsignmentSummary.amount <= 0 || !!consignmentAmountError"
                                class="px-4 py-2 rounded-xl text-xs font-extrabold text-white shadow-xs transition cursor-pointer disabled:opacity-50"
                                :class="settleConsignmentModal.isDirectPayment
                                    ? (consignmentRemainingAfter > 0 ? 'bg-sky-600 hover:bg-sky-700' : 'bg-emerald-600 hover:bg-emerald-700')
                                    : 'bg-indigo-600 hover:bg-indigo-700'"
                            >
                                {{ settleConsignmentModal.processing
                                    ? 'Memproses...'
                                    : (settleConsignmentModal.isDirectPayment
                                        ? (consignmentRemainingAfter > 0
                                            ? `✓ Validasi Langsung Sebagian (Rp ${formatRupiah(effectiveConsignmentPayAmount)})`
                                            : '✓ Validasi Langsung Lunas')
                                        : `⏳ Catat Setoran (Rp ${formatRupiah(effectiveConsignmentPayAmount)})`) }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { useForm, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import debounce from 'lodash/debounce';
import Swal from 'sweetalert2';

const props = defineProps({
    invoices: {
        type: Object,
        default: () => ({ data: [] }),
    },
    transactingResellers: {
        type: Array,
        default: () => [],
    },
    consignmentResellers: {
        type: Array,
        default: () => [],
    },
    activeTab: {
        type: String,
        default: 'unpaid',
    },
    areas: {
        type: Array,
        default: () => [],
    },
    permissions: {
        type: Object,
        default: () => ({
            can_direct_pay: false,
            can_rollback: false,
            can_delete: false,
            can_create_kasbon: false,
        }),
    },
    filters: {
        type: Object,
        default: () => ({}),
    },
    stats: {
        type: Object,
        default: () => ({
            unpaid: { total: 0, count: 0 },
            issued_today: { total: 0, count: 0 },
            upcoming: { total: 0, count: 0, tomorrow_count: 0, tomorrow_total: 0 },
            due_today: { total: 0, count: 0 },
            partial: { total: 0, count: 0 },
            promise: { total: 0, count: 0 },
            overdue: { total: 0, count: 0 },
            paid: { total: 0, count: 0 },
            today: { verified_amount: 0, verified_count: 0, pending_amount: 0, total_amount: 0 },
        }),
    },
});

const toLocalDateStr = (d = new Date()) => {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
};

const todayLocalDate = computed(() => toLocalDateStr());

const escapeHtml = (val) => String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

const getPaidDateLabel = (inv) => {
    const verifiedTimestamps = (inv?.payments || [])
        .filter((p) => p?.status === 'verified' && p?.payment_date)
        .map((p) => new Date(p.payment_date).getTime())
        .filter((ts) => !Number.isNaN(ts));
    if (!verifiedTimestamps.length) return '-';
    return new Date(Math.max(...verifiedTimestamps)).toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    });
};

const formatRupiah = (number) => {
    return new Intl.NumberFormat('id-ID').format(number || 0);
};

const formatWa = (phone) => {
    if (!phone) return '';
    const clean = String(phone).replace(/\D/g, '');
    if (clean.startsWith('0')) {
        return '62' + clean.slice(1);
    }
    return clean;
};

const getCustomerPhone = (inv) => {
    return inv.display_phone || inv.customer?.phone || inv.customer?.reseller?.user?.phone || '-';
};

const getWaInvoiceMessage = (inv) => {
    const customerName = inv.display_name || inv.customer?.name || 'Mitra Reseller';
    const amountStr = formatRupiah(inv.remaining || inv.amount);
    const labelType = inv.is_system_voucher_kasbon
        ? `kasbon voucher #${inv.invoice_number}${inv.voucher_summary ? ' (' + inv.voucher_summary + ')' : ''}`
        : `kasbon saldo reseller #${inv.invoice_number}`;
    const dueStr = inv.due_date
        ? new Date(inv.due_date).toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
        : '';

    if (inv.due_stage === 'overdue') {
        const daysLate = Math.abs(Number(inv.due_diff_days || 0));
        return `Halo kak ${customerName}, kami dari tim keuangan memberitahukan bahwa tagihan ${labelType} sebesar Rp ${amountStr} telah melewati tanggal jatuh tempo (${dueStr} / menunggak ${daysLate} hari). Mohon segera dilakukan pelunasan. Terima kasih.`;
    }
    if (inv.due_stage === 'due_today') {
        return `Halo kak ${customerName}, kami dari tim keuangan mengingatkan bahwa tagihan ${labelType} sebesar Rp ${amountStr} jatuh tempo HARI INI (${dueStr}). Mohon konfirmasi pembayarannya. Terima kasih.`;
    }
    if (inv.due_stage === 'due_tomorrow') {
        return `Halo kak ${customerName}, kami dari tim keuangan mengingatkan bahwa tagihan ${labelType} sebesar Rp ${amountStr} akan jatuh tempo BESOK (${dueStr}). Terima kasih.`;
    }
    return `Halo kak ${customerName}, kami dari tim keuangan mengonfirmasi tagihan ${labelType} sebesar Rp ${amountStr}${dueStr ? ' (jatuh tempo ' + dueStr + ')' : ''}. Terima kasih.`;
};

const getWaResellerMessage = (r) => {
    if (Number(r.consignment_unsettled_amount || 0) > 0 && r.piutang > 0) {
        return `Halo kak ${r.name}, berikut informasi penagihan reseller Anda: Setoran konsinyasi voucher terjual (${r.consignment_unsettled_qty} pcs) sebesar Rp ${formatRupiah(r.consignment_unsettled_amount)} dan sisa kasbon Rp ${formatRupiah(r.piutang)}. Terima kasih.`;
    }
    if (Number(r.consignment_unsettled_amount || 0) > 0) {
        return `Halo kak ${r.name}, berikut informasi setoran konsinyasi voucher Anda: ${r.consignment_unsettled_qty} voucher sudah terjual dengan total wajib setor ke ISP sebesar Rp ${formatRupiah(r.consignment_unsettled_amount)} (sisa stok titip ${r.consignment_available_count || 0} pcs). Terima kasih.`;
    }
    if (r.piutang > 0) {
        return `Halo kak ${r.name}, berikut informasi rekap kasbon reseller Anda: Sisa tagihan kasbon Rp ${formatRupiah(r.piutang)} (Saldo dompet aktif Rp ${formatRupiah(r.balance)}). Terima kasih.`;
    }
    return `Halo kak ${r.name}, berikut informasi saldo reseller Anda saat ini Rp ${formatRupiah(r.balance)} (${r.tx_count} transaksi tercatat). Terima kasih.`;
};

const formatDateTime = (dateStr) => {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime())) return '-';
    return d.toLocaleDateString('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
};

// ── Selection & Print Handlers ──
const selectedResellerIds = ref([]);
const isAllResellersSelected = computed(() => {
    const list = props.transactingResellers || [];
    return list.length > 0 && list.every((r) => selectedResellerIds.value.includes(r.id));
});
const toggleSelectAllResellers = (e) => {
    if (e.target.checked) {
        selectedResellerIds.value = (props.transactingResellers || []).map((r) => r.id);
    } else {
        selectedResellerIds.value = [];
    }
};

const openPrintList = (mode = 'print') => {
    const params = new URLSearchParams();
    const scope = (filterForm.tab === 'resellers' || filterForm.tab === 'consignment') ? 'resellers' : 'invoices';
    params.set('scope', scope);
    params.set('tab', filterForm.tab || 'unpaid');
    if (filterForm.area_id) params.set('area_id', filterForm.area_id);
    if (filterForm.start_date) params.set('start_date', filterForm.start_date);
    if (filterForm.end_date) params.set('end_date', filterForm.end_date);
    if (filterForm.search) params.set('search', filterForm.search);
    if (scope === 'resellers' && selectedResellerIds.value.length > 0) {
        params.set('reseller_ids', selectedResellerIds.value.join(','));
    }
    if (mode === 'pdf') params.set('mode', 'pdf');
    window.open(`${route('reseller-billing.print')}?${params.toString()}`, '_blank');
};

const openPrintReseller = (r, mode = 'print') => {
    const params = new URLSearchParams();
    if (filterForm.start_date) params.set('start_date', filterForm.start_date);
    if (filterForm.end_date) params.set('end_date', filterForm.end_date);
    if (mode === 'pdf') params.set('mode', 'pdf');
    const qs = params.toString();
    window.open(`${route('reseller-billing.print-reseller', r.id)}${qs ? '?' + qs : ''}`, '_blank');
};

const openPrintInvoice = (inv, mode = 'print') => {
    const qs = mode === 'pdf' ? '?mode=pdf' : '';
    window.open(`${route('reseller-billing.print-invoice', inv.id)}${qs}`, '_blank');
};

// ── Filter State ──
const filterForm = reactive({
    tab: props.filters?.tab || props.activeTab || 'unpaid',
    area_id: props.filters?.area_id || '',
    start_date: props.filters?.start_date || '',
    end_date: props.filters?.end_date || '',
    search: props.filters?.search || '',
});

watch(
    () => [props.activeTab, props.filters],
    ([newTab, newFilters]) => {
        filterForm.tab = newFilters?.tab || newTab || 'unpaid';
        filterForm.area_id = newFilters?.area_id ?? '';
        filterForm.start_date = newFilters?.start_date ?? '';
        filterForm.end_date = newFilters?.end_date ?? '';
        filterForm.search = newFilters?.search ?? '';
    },
    { deep: true }
);

const hasActiveFilters = computed(() => {
    return !!(filterForm.area_id || filterForm.start_date || filterForm.end_date || filterForm.search);
});

const executeFilter = () => {
    router.get(route('reseller-billing.index'), {
        tab: filterForm.tab,
        area_id: filterForm.area_id || undefined,
        start_date: filterForm.start_date || undefined,
        end_date: filterForm.end_date || undefined,
        search: filterForm.search || undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const switchTab = (tab) => {
    filterForm.tab = tab;
    executeFilter();
};

const handleSearchInput = debounce(() => {
    executeFilter();
}, 400);

const resetFilters = () => {
    filterForm.area_id = '';
    filterForm.start_date = '';
    filterForm.end_date = '';
    filterForm.search = '';
    executeFilter();
};

// ── Modal Terima Setoran Konsinyasi ──
const todayLocalIso = () => {
    const now = new Date();
    return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`;
};

const settleConsignmentModal = reactive({
    open: false,
    processing: false,
    resellerId: null,
    resellerName: '',
    totalQty: 0,
    totalAmount: 0,
    breakdown: [],
    recentSettlements: [],
    pendingAmount: 0,
    profileId: '',
    paymentMode: 'full', // 'full' | 'partial'
    amount: 0,
    paymentChannel: 'cash',
    settledDate: todayLocalIso(),
    notes: '',
    isDirectPayment: false,
});

const selectedConsignmentSummary = computed(() => {
    const pending = Number(settleConsignmentModal.pendingAmount || 0);
    if (!settleConsignmentModal.profileId) {
        return {
            qty: settleConsignmentModal.totalQty,
            amount: Math.max(0, Number(settleConsignmentModal.totalAmount || 0) - pending),
        };
    }
    const found = (settleConsignmentModal.breakdown || []).find((b) => String(b.profile_id) === String(settleConsignmentModal.profileId));
    if (!found) return { qty: 0, amount: 0 };
    const effectiveAll = Math.max(0, Number(settleConsignmentModal.totalAmount || 0) - pending);
    return { qty: found.qty, amount: Math.min(Number(found.amount || 0), effectiveAll) };
});

const effectiveConsignmentPayAmount = computed(() => {
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    if (settleConsignmentModal.paymentMode === 'full') {
        return maxAmt;
    }
    const val = Number(settleConsignmentModal.amount || 0);
    return Number.isFinite(val) && val > 0 ? val : 0;
});

const consignmentRemainingAfter = computed(() => {
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    return Math.max(0, maxAmt - effectiveConsignmentPayAmount.value);
});

const consignmentAmountError = computed(() => {
    if (settleConsignmentModal.paymentMode !== 'partial') return '';
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    const val = Number(settleConsignmentModal.amount || 0);
    if (!Number.isFinite(val) || val <= 0) {
        return 'Masukkan nominal setoran lebih dari Rp 0.';
    }
    if (val > maxAmt) {
        return `Nominal tidak boleh melebihi sisa wajib setor (Rp ${formatRupiah(maxAmt)}).`;
    }
    return '';
});

const setConsignmentPaymentMode = (mode) => {
    settleConsignmentModal.paymentMode = mode;
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    if (mode === 'full') {
        settleConsignmentModal.amount = maxAmt;
    } else if (!settleConsignmentModal.amount || settleConsignmentModal.amount >= maxAmt) {
        const half = maxAmt >= 2000 ? Math.floor((maxAmt / 2) / 1000) * 1000 : Math.floor(maxAmt / 2);
        settleConsignmentModal.amount = half > 0 ? half : maxAmt;
    }
};

const applyConsignmentPercent = (pct) => {
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    if (pct >= 100) {
        settleConsignmentModal.paymentMode = 'full';
        settleConsignmentModal.amount = maxAmt;
        return;
    }
    settleConsignmentModal.paymentMode = 'partial';
    const raw = (maxAmt * pct) / 100;
    const rounded = maxAmt >= 2000 ? Math.max(1000, Math.round(raw / 1000) * 1000) : Math.max(1, Math.round(raw));
    settleConsignmentModal.amount = Math.min(maxAmt, rounded);
};

const onConsignmentScopeChange = () => {
    const maxAmt = Number(selectedConsignmentSummary.value.amount || 0);
    if (settleConsignmentModal.paymentMode === 'full' || settleConsignmentModal.amount > maxAmt) {
        settleConsignmentModal.amount = maxAmt;
    }
};

const openSettleConsignmentModal = (r) => {
    const totalAmt = Number(r.consignment_unsettled_amount || 0);
    const pendingAmt = Number(r.consignment_pending_amount || 0);
    const effectiveAmt = Math.max(0, totalAmt - pendingAmt);
    settleConsignmentModal.resellerId = r.id;
    settleConsignmentModal.resellerName = r.name;
    settleConsignmentModal.totalQty = Number(r.consignment_unsettled_qty || 0);
    settleConsignmentModal.totalAmount = totalAmt;
    settleConsignmentModal.pendingAmount = pendingAmt;
    settleConsignmentModal.breakdown = Array.isArray(r.consignment_unsettled_breakdown) ? r.consignment_unsettled_breakdown : [];
    settleConsignmentModal.recentSettlements = Array.isArray(r.consignment_recent_settlements) ? r.consignment_recent_settlements : [];
    settleConsignmentModal.profileId = '';
    settleConsignmentModal.paymentMode = 'full';
    settleConsignmentModal.amount = effectiveAmt;
    settleConsignmentModal.paymentChannel = 'cash';
    settleConsignmentModal.settledDate = todayLocalIso();
    settleConsignmentModal.notes = '';
    settleConsignmentModal.isDirectPayment = false;
    settleConsignmentModal.processing = false;
    settleConsignmentModal.open = true;
};

const closeSettleConsignmentModal = () => {
    if (settleConsignmentModal.processing) return;
    settleConsignmentModal.open = false;
};

const submitSettleConsignment = () => {
    if (!settleConsignmentModal.resellerId || settleConsignmentModal.processing || selectedConsignmentSummary.value.amount <= 0 || consignmentAmountError.value) return;
    settleConsignmentModal.processing = true;
    router.post(
        route('reseller-billing.settle-consignment', settleConsignmentModal.resellerId),
        {
            payment_channel: settleConsignmentModal.paymentChannel,
            payment_mode: settleConsignmentModal.paymentMode,
            amount: settleConsignmentModal.paymentMode === 'partial' ? Number(settleConsignmentModal.amount) : null,
            settled_date: settleConsignmentModal.settledDate,
            profile_id: settleConsignmentModal.profileId || null,
            notes: settleConsignmentModal.notes || null,
            is_direct_payment: !!settleConsignmentModal.isDirectPayment,
        },
        {
            preserveScroll: true,
            onSuccess: (res) => {
                settleConsignmentModal.processing = false;
                if (res?.props?.flash?.error) {
                    Swal.fire('Gagal', res.props.flash.error, 'error');
                    return;
                }
                settleConsignmentModal.open = false;
                Swal.fire({
                    icon: 'success',
                    title: settleConsignmentModal.isDirectPayment ? 'Setoran Tervalidasi!' : 'Menunggu Validasi!',
                    text: res?.props?.flash?.success || 'Setoran konsinyasi berhasil dicatat.',
                    timer: 2600,
                    showConfirmButton: false,
                });
            },
            onError: () => {
                settleConsignmentModal.processing = false;
            },
            onFinish: () => {
                settleConsignmentModal.processing = false;
            },
        }
    );
};

// ── Modal State ──
const showModal = ref(false);
const selectedInvoice = ref(null);

const paymentType = ref('full');

const form = useForm({
    amount: '',
    payment_date: toLocalDateStr(),
    payment_method: 'cash',
    notes: '',
    is_direct_payment: false
});

const setPaymentType = (type) => {
    paymentType.value = type;
    if (type === 'full') {
        form.amount = selectedInvoice.value ? selectedInvoice.value.effective_remaining : '';
    } else {
        if (selectedInvoice.value && (form.amount >= selectedInvoice.value.effective_remaining || !form.amount)) {
            const half = Math.floor(selectedInvoice.value.effective_remaining / 2);
            form.amount = Math.min(selectedInvoice.value.effective_remaining, Math.max(1, half));
        }
    }
};

const remainingAfterPartial = computed(() => {
    const rem = Number(selectedInvoice.value?.effective_remaining || 0);
    const amt = Number(form.amount || 0);
    return Math.max(0, rem - amt);
});

const openModal = (inv) => {
    selectedInvoice.value = inv;
    paymentType.value = 'full';
    form.clearErrors();
    form.amount = inv.effective_remaining;
    form.payment_date = toLocalDateStr();
    form.payment_method = 'cash';
    form.notes = 'Terima dana kasbon reseller';
    form.is_direct_payment = false;
    showModal.value = true;
};

const submitCollection = () => {
    if (!selectedInvoice.value) return;
    form.post(route('reseller-billing.collect', selectedInvoice.value.id), {
        preserveScroll: true,
        onSuccess: (res) => {
            if (res?.props?.flash?.error) {
                Swal.fire('Gagal', res.props.flash.error, 'error');
                return;
            }
            showModal.value = false;
            Swal.fire({
                icon: 'success',
                title: 'Berhasil!',
                text: res?.props?.flash?.success || 'Penerimaan pembayaran kasbon berhasil dicatat.',
                timer: 2000,
                showConfirmButton: false
            });
        },
        onError: (err) => {
            const msg = Object.values(err || {}).flat().join('<br>') || 'Gagal memproses pembayaran.';
            Swal.fire('Gagal', msg, 'error');
        }
    });
};

// ── Rollback Action ──
const rollbackInvoice = (inv) => {
    const safeInvNum = escapeHtml(inv.invoice_number);
    Swal.fire({
        title: 'Rollback Pembayaran Kasbon?',
        html: `Apakah Anda yakin ingin membatalkan pembayaran untuk tagihan kasbon <strong>#${safeInvNum}</strong>?<br><br>Status tagihan akan dikembalikan menjadi belum lunas dan riwayat pembayaran terkait akan dibatalkan.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#EF4444',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Rollback',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('reseller-billing.rollback', inv.id), {}, {
                preserveScroll: true,
                onSuccess: (res) => {
                    if (res?.props?.flash?.error) {
                        Swal.fire('Gagal', res.props.flash.error, 'error');
                        return;
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Rollback Berhasil!',
                        text: res?.props?.flash?.success || `Status tagihan #${inv.invoice_number} dikembalikan menjadi belum lunas.`,
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    Swal.fire('Gagal Rollback', err?.error || 'Gagal memproses rollback invoice.', 'error');
                }
            });
        }
    });
};

// ── Delete Invoice Kasbon Action ──
const deleteInvoice = (inv) => {
    const safeCustomerName = escapeHtml(inv.customer?.name || 'Reseller');
    const safeInvNum = escapeHtml(inv.invoice_number);
    const amountStr = formatRupiah(inv.amount);
    
    Swal.fire({
        title: 'Hapus Tagihan Kasbon?',
        html: `
            <div class="text-left text-xs text-gray-600 dark:text-gray-300 space-y-3 mt-2">
                <p>Apakah Anda yakin ingin menghapus tagihan kasbon <strong>#${safeInvNum}</strong>?</p>
                <div class="bg-gray-50 dark:bg-slate-700 p-3 rounded-xl border border-gray-200 dark:border-slate-600 text-xs space-y-1">
                    <div><span class="text-gray-500 dark:text-gray-400 font-semibold">Reseller:</span> <strong class="text-gray-900 dark:text-white">${safeCustomerName}</strong></div>
                    <div><span class="text-gray-500 dark:text-gray-400 font-semibold">Total Tagihan:</span> <span class="font-bold font-mono text-gray-900 dark:text-white">Rp ${amountStr}</span></div>
                    <div><span class="text-gray-500 dark:text-gray-400 font-semibold">Sisa Tagihan:</span> <span class="font-bold font-mono text-indigo-600 dark:text-indigo-400">Rp ${formatRupiah(inv.remaining)}</span></div>
                </div>
                <div class="p-3 rounded-xl text-xs bg-amber-50 dark:bg-amber-950/40 text-amber-900 dark:text-amber-200 border border-amber-200 dark:border-amber-800">
                    <label class="flex items-start gap-2.5 cursor-pointer font-medium">
                        <input type="checkbox" id="swal-adjust-balance-kasbon" class="mt-0.5 rounded text-indigo-600 focus:ring-indigo-500 w-4 h-4" />
                        <span>
                            <strong>Tarik Kembali Saldo Reseller</strong><br>
                            <span class="text-[11px] opacity-90">Kurangi saldo dompet reseller sebesar Rp ${amountStr} dan batalkan pengisian saldonya (centang jika kasbon dibatalkan total).</span>
                        </span>
                    </label>
                </div>
            </div>
        `,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#EF4444',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus Tagihan',
        cancelButtonText: 'Batal',
        preConfirm: () => {
            const checkbox = document.getElementById('swal-adjust-balance-kasbon');
            return {
                adjust_balance: checkbox ? checkbox.checked : false
            };
        }
    }).then((result) => {
        if (result.isConfirmed) {
            const adjust = result.value?.adjust_balance ?? false;
            router.delete(route('reseller-billing.destroy', inv.id), {
                data: { adjust_balance: adjust },
                preserveScroll: true,
                onSuccess: (res) => {
                    if (res?.props?.flash?.error) {
                        Swal.fire('Gagal Menghapus', res.props.flash.error, 'error');
                        return;
                    }
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Dihapus!',
                        text: res?.props?.flash?.success || (`Tagihan kasbon #${inv.invoice_number} berhasil dihapus.` + (adjust ? ' Saldo dompet reseller juga telah disesuaikan.' : '')),
                        timer: 2000,
                        showConfirmButton: false
                    });
                },
                onError: (err) => {
                    const msg = err?.error || Object.values(err || {}).flat().join('<br>') || 'Gagal menghapus tagihan kasbon.';
                    Swal.fire('Gagal Menghapus', msg, 'error');
                }
            });
        }
    });
};

// ── Janji Bayar State & Handlers ──
const showPromiseModal = ref(false);
const promiseInvoice = ref(null);
const promiseForm = useForm({
    promise_date: '',
    notes: '',
});

const openPromiseModal = (inv) => {
    promiseInvoice.value = inv;
    promiseForm.clearErrors();
    promiseForm.promise_date = inv.promise_date ? String(inv.promise_date).split('T')[0] : '';
    promiseForm.notes = inv.notes || '';
    showPromiseModal.value = true;
};

const closePromiseModal = () => {
    showPromiseModal.value = false;
    promiseInvoice.value = null;
    promiseForm.reset();
};

const submitPromise = () => {
    if (!promiseInvoice.value) return;
    promiseForm.post(route('reseller-billing.promise', promiseInvoice.value.id), {
        preserveScroll: true,
        onSuccess: (res) => {
            if (res?.props?.flash?.error) {
                Swal.fire('Gagal', res.props.flash.error, 'error');
                return;
            }
            closePromiseModal();
            Swal.fire({
                icon: 'success',
                title: 'Berhasil!',
                text: res?.props?.flash?.success || 'Tanggal janji bayar berhasil disimpan.',
                timer: 2000,
                showConfirmButton: false
            });
        },
        onError: (err) => {
            Swal.fire('Gagal', Object.values(err || {}).flat().join('<br>') || 'Gagal menyimpan janji bayar.', 'error');
        }
    });
};

const removePromise = () => {
    if (!promiseInvoice.value) return;
    const safeInvNum = escapeHtml(promiseInvoice.value.invoice_number);
    Swal.fire({
        title: 'Hapus Janji Bayar?',
        html: `Hapus tanggal janji bayar untuk kasbon <strong>#${safeInvNum}</strong>?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#EF4444',
        cancelButtonColor: '#6B7280',
        confirmButtonText: 'Ya, Hapus Janji',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('reseller-billing.promise', promiseInvoice.value.id), {
                promise_date: null,
                notes: promiseInvoice.value.notes || null,
            }, {
                preserveScroll: true,
                onSuccess: (res) => {
                    if (res?.props?.flash?.error) {
                        Swal.fire('Gagal', res.props.flash.error, 'error');
                        return;
                    }
                    closePromiseModal();
                    Swal.fire({
                        icon: 'success',
                        title: 'Dihapus!',
                        text: res?.props?.flash?.success || 'Tanggal janji bayar berhasil dihapus.',
                        timer: 2000,
                        showConfirmButton: false
                    });
                }
            });
        }
    });
};

const formatShortIndoDate = (dateStr) => {
    const d = dateStr ? new Date(String(dateStr).slice(0, 10) + 'T00:00:00') : new Date();
    if (Number.isNaN(d.getTime())) return '-';
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const getDueDuration = (invOrDate) => {
    let diffDays = null;
    if (invOrDate && typeof invOrDate === 'object' && invOrDate.due_diff_days !== null && invOrDate.due_diff_days !== undefined) {
        diffDays = Number(invOrDate.due_diff_days);
    } else {
        const raw = typeof invOrDate === 'object' ? invOrDate?.due_date : invOrDate;
        if (!raw) {
            return { text: '-', class: 'text-gray-400' };
        }
        const due = new Date(String(raw).slice(0, 10) + 'T00:00:00');
        const today = new Date();
        due.setHours(0, 0, 0, 0);
        today.setHours(0, 0, 0, 0);
        diffDays = Math.round((due - today) / (1000 * 60 * 60 * 24));
    }

    if (diffDays < 0) {
        return {
            text: `🚨 Menunggak ${Math.abs(diffDays)} hari`,
            class: 'text-rose-700 dark:text-rose-300 bg-rose-50 dark:bg-rose-950/60 px-2 py-0.5 rounded-md inline-block border border-rose-200 dark:border-rose-800',
        };
    }
    if (diffDays === 0) {
        return {
            text: '🔔 Jatuh Tempo Hari Ini',
            class: 'text-amber-800 dark:text-amber-300 bg-amber-100 dark:bg-amber-950/60 px-2 py-0.5 rounded-md inline-block border border-amber-300 dark:border-amber-700 animate-pulse',
        };
    }
    if (diffDays === 1) {
        return {
            text: '⏰ Besok Jatuh Tempo (H-1)',
            class: 'text-sky-800 dark:text-sky-300 bg-sky-50 dark:bg-sky-950/60 px-2 py-0.5 rounded-md inline-block border border-sky-200 dark:border-sky-800',
        };
    }
    return {
        text: `📅 Sisa ${diffDays} hari`,
        class: 'text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded-md inline-block border border-emerald-200 dark:border-emerald-800',
    };
};
</script>
