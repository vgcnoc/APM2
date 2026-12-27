<template>
    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-800 shadow-2xs overflow-hidden transition-all">
        <!-- TOP EXECUTIVE HEADER -->
        <div class="px-4 py-2.5 bg-slate-50/70 dark:bg-slate-900 flex flex-col md:flex-row md:items-center justify-between gap-2 border-b border-slate-100 dark:border-slate-800">
            <div class="flex flex-wrap items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-500/30 flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>

                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight">
                            Evaluasi Pelanggaran &amp; Denda Presensi
                        </h3>
                        <span v-if="data?.summary?.total_employees_with_penalties > 0" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30">
                            {{ data.summary.total_employees_with_penalties }} Karyawan Perlu Evaluasi
                        </span>
                        <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">
                            Disiplin Normal
                        </span>
                    </div>
                    <p class="text-[11px] font-medium text-slate-500 dark:text-slate-400">
                        Periode {{ data?.summary?.month_name || 'Bulan Berjalan' }}
                    </p>
                </div>
            </div>

            <!-- Compact Controls + Collapsible Filter Toggle -->
            <div class="flex flex-wrap items-center gap-2 self-start md:self-auto">
                <!-- Toggle Personal vs Team if Admin/Manager has own employee record -->
                <div v-if="myStat && canSendTeguran" class="inline-flex rounded-xl bg-slate-100/90 dark:bg-slate-800 p-0.5 border border-slate-200/80 dark:border-slate-700">
                    <button
                        type="button"
                        @click="viewMode = 'team'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                        :class="viewMode === 'team' ? 'bg-white dark:bg-slate-900 text-rose-600 dark:text-rose-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'"
                    >
                        Total Tim
                    </button>
                    <button
                        type="button"
                        @click="viewMode = 'personal'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                        :class="viewMode === 'personal' ? 'bg-white dark:bg-slate-900 text-indigo-600 dark:text-indigo-400 shadow-xs' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'"
                    >
                        Presensi Saya
                    </button>
                </div>

                <!-- Toggle Filter Wilayah & Bulan -->
                <button
                    type="button"
                    @click="showWorstFilters = !showWorstFilters"
                    :aria-expanded="showWorstFilters"
                    class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer"
                    :class="showWorstFilters || worstActiveFiltersCount > 0
                        ? 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/35'
                        : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-slate-50'"
                    :title="showWorstFilters ? 'Sembunyikan filter' : 'Tampilkan filter wilayah & bulan'"
                >
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                    <span>Filter</span>
                    <span v-if="worstActiveFiltersCount > 0" class="px-1.5 py-0.2 rounded-full text-[10px] font-extrabold bg-indigo-600 text-white tabular-nums">
                        {{ worstActiveFiltersCount }}
                    </span>
                    <svg class="w-3 h-3 transition-transform" :class="{ 'rotate-180': showWorstFilters }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>
            </div>
        </div>

        <!-- Collapsible Filter Drawer (Wilayah & Bulan) -->
        <div
            v-show="showWorstFilters"
            class="px-4 py-2.5 bg-slate-50/70 dark:bg-slate-800/40 border-b border-slate-100 dark:border-slate-800 flex flex-wrap items-center gap-2.5"
        >
            <div v-if="availableAreas && availableAreas.length > 0" class="flex items-center gap-1.5">
                <label class="text-[11px] font-bold text-slate-500 dark:text-slate-400">Wilayah:</label>
                <select
                    :value="selectedAreaId"
                    @change="onAreaChange($event.target.value)"
                    class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-100 text-xs font-semibold rounded-xl px-3 py-1.5 border border-slate-200 dark:border-slate-700 hover:border-indigo-300 focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition cursor-pointer"
                    title="Filter Wilayah Evaluasi Presensi"
                >
                    <option value="all">Semua Wilayah</option>
                    <option v-for="area in availableAreas" :key="area.id" :value="area.id">
                        {{ area.name }}
                    </option>
                </select>
            </div>

            <div class="flex items-center gap-1.5">
                <label class="text-[11px] text-slate-500 dark:text-slate-400 font-bold">Bulan:</label>
                <input
                    type="month"
                    :value="currentMonthValue"
                    @change="onMonthChange($event.target.value)"
                    class="bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-100 text-xs font-semibold rounded-xl px-3 py-1.5 border border-slate-200 dark:border-slate-700 hover:border-indigo-300 focus:outline-hidden focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 transition cursor-pointer"
                    title="Pilih Bulan Evaluasi Presensi"
                />
            </div>
        </div>

        <!-- MAIN BODY -->
        <div class="p-3.5 sm:p-4 space-y-3.5">
            <!-- 1. STAT CARDS ROW (4 COMPACT EXECUTIVE CARDS — MATCHING ABSEN TERBAIK) -->
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                <!-- Card 1: Total Potongan Denda -->
                <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/85 dark:border-slate-800 px-3 py-2.5 shadow-2xs flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="text-base sm:text-lg font-black text-rose-700 dark:text-rose-300 leading-tight font-mono tabular-nums truncate">
                            {{ formatRupiah(isPersonalView ? (myStat?.total_deduction || 0) : (data?.summary?.total_deductions_amount || 0)) }}
                        </div>
                        <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200 truncate mt-0.5">
                            {{ isPersonalView ? 'Potongan Denda Anda' : 'Total Potongan Denda' }}
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            <template v-if="isPersonalView">
                                {{ (myStat?.total_deduction > 0 || myStat?.infractions_count > 0) ? `${myStat.infractions_count} Penalti` : 'Bebas Denda' }}
                            </template>
                            <template v-else>
                                {{ `${data?.summary?.total_employees_with_penalties || 0}/${data?.summary?.total_monitored_employees || 0} Karyawan · ${data?.summary?.total_infractions_count || 0} Pelanggaran` }}
                            </template>
                        </p>
                    </div>
                </div>

                <!-- Card 2: Keterlambatan -->
                <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/85 dark:border-slate-800 px-3 py-2.5 shadow-2xs flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-1">
                            <span class="text-base sm:text-lg font-black text-slate-900 dark:text-white leading-tight tabular-nums">
                                {{ isPersonalView ? (myStat?.lates || 0) : (data?.summary?.total_lates_count || 0) }} <span class="text-[11px] font-semibold text-slate-400">Kejadian</span>
                            </span>
                            <span class="text-[10px] font-bold text-amber-700 dark:text-amber-300 font-mono shrink-0">
                                {{ formatRupiah(isPersonalView ? (myStat?.late_deduction || 0) : (data?.summary?.total_late_deductions || 0)) }}
                            </span>
                        </div>
                        <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200 truncate mt-0.5">
                            {{ isPersonalView ? 'Keterlambatan Anda' : 'Total Keterlambatan' }}
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            Akumulasi {{ isPersonalView ? (myStat?.late_minutes || 0) : (data?.summary?.total_late_minutes || 0) }} menit
                        </p>
                    </div>
                </div>

                <!-- Card 3: Lupa Absen Pulang & Cepat -->
                <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/85 dark:border-slate-800 px-3 py-2.5 shadow-2xs flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-violet-50 dark:bg-violet-500/15 text-violet-600 dark:text-violet-400 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-1">
                            <span class="text-base sm:text-lg font-black text-slate-900 dark:text-white leading-tight tabular-nums">
                                {{ isPersonalView ? ((myStat?.missing_outs || 0) + (myStat?.early_leaves || 0)) : ((data?.summary?.total_missing_outs_count || 0) + (data?.summary?.total_early_leaves_count || 0)) }} <span class="text-[11px] font-semibold text-slate-400">Kejadian</span>
                            </span>
                            <span class="text-[10px] font-bold text-violet-700 dark:text-violet-300 font-mono shrink-0">
                                {{ formatRupiah(isPersonalView ? ((myStat?.missing_out_deduction || 0) + (myStat?.early_leave_deduction || 0)) : ((data?.summary?.total_missing_out_deductions || 0) + (data?.summary?.total_early_leave_deductions || 0))) }}
                            </span>
                        </div>
                        <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200 truncate mt-0.5">Tanpa Pulang / Cepat</p>
                        <p class="text-[10px] text-slate-400 truncate">
                            {{ isPersonalView ? (myStat?.missing_outs || 0) : (data?.summary?.total_missing_outs_count || 0) }} No-Out · {{ isPersonalView ? (myStat?.early_leaves || 0) : (data?.summary?.total_early_leaves_count || 0) }} Cepat
                        </p>
                    </div>
                </div>

                <!-- Card 4: Alpha / Sakit Tanpa Surat / Izin -->
                <div class="bg-white dark:bg-slate-900 rounded-xl border border-slate-200/85 dark:border-slate-800 px-3 py-2.5 shadow-2xs flex items-center gap-2.5 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-baseline justify-between gap-1">
                            <span class="text-base sm:text-lg font-black text-slate-900 dark:text-white leading-tight tabular-nums">
                                {{ isPersonalView ? ((myStat?.alphas || 0) + (myStat?.sick_no_cert || 0) + (myStat?.permits || 0)) : ((data?.summary?.total_alphas_count || 0) + (data?.summary?.total_sick_no_cert_count || 0) + (data?.summary?.total_permits_count || 0)) }} <span class="text-[11px] font-semibold text-slate-400">Hari</span>
                            </span>
                            <span class="text-[10px] font-bold text-rose-700 dark:text-rose-300 font-mono shrink-0">
                                {{ formatRupiah(isPersonalView ? ((myStat?.alpha_deduction || 0) + (myStat?.sick_no_cert_deduction || 0) + (myStat?.permit_deduction || 0)) : ((data?.summary?.total_alpha_deductions || 0) + (data?.summary?.total_sick_no_cert_deductions || 0) + (data?.summary?.total_permit_deductions || 0))) }}
                            </span>
                        </div>
                        <p class="text-[11px] font-bold text-slate-700 dark:text-slate-200 truncate mt-0.5">Alpha / Sakit / Izin</p>
                        <p class="text-[10px] text-slate-400 truncate">
                            {{ isPersonalView ? (myStat?.alphas || 0) : (data?.summary?.total_alphas_count || 0) }} Alpha ·
                            {{ isPersonalView ? (myStat?.sick_no_cert || 0) : (data?.summary?.total_sick_no_cert_count || 0) }} Sakit ·
                            {{ isPersonalView ? (myStat?.permits || 0) : (data?.summary?.total_permits_count || 0) }} Izin
                        </p>
                    </div>
                </div>
            </div>

            <!-- 2. PAPAN PERINGKAT ABSEN TERBURUK (COLLAPSIBLE EXECUTIVE DRAWER) -->
            <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/40 dark:bg-slate-800/20 overflow-hidden">
                <button
                    type="button"
                    @click="showWorstRanking = !showWorstRanking"
                    :aria-expanded="showWorstRanking"
                    class="w-full px-3.5 py-2.5 flex items-center justify-between gap-2 text-left hover:bg-slate-100/60 dark:hover:bg-slate-800/50 transition cursor-pointer"
                >
                    <div class="flex items-center gap-2 min-w-0 flex-wrap">
                        <div class="w-6 h-6 rounded-lg bg-rose-50 dark:bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6" />
                            </svg>
                        </div>
                        <h4 class="text-xs font-extrabold text-slate-900 dark:text-white tracking-tight">
                            Papan Peringkat Absen Terburuk
                        </h4>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30 tabular-nums">
                            {{ worstEmployeesWithInfractions.length }} Karyawan
                        </span>
                    </div>
                    <div class="flex items-center gap-1.5 text-[11px] font-bold text-slate-500 dark:text-slate-400 shrink-0">
                        <span>{{ showWorstRanking ? 'Sembunyikan' : 'Tampilkan Rincian' }}</span>
                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="{ 'rotate-180': showWorstRanking }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                        </svg>
                    </div>
                </button>

                <div v-show="showWorstRanking" class="p-3 border-t border-slate-200/70 dark:border-slate-800 bg-white dark:bg-slate-900 space-y-2.5">
                <!-- List/Table -->
                <div v-if="hasInfractions" class="space-y-2">
                    <div 
                        v-for="(emp, idx) in paginatedEmployees"
                        :key="emp.id"
                        class="p-2.5 sm:p-3 rounded-xl border transition-all duration-200 bg-white dark:bg-slate-800/40 hover:bg-slate-50/80 dark:hover:bg-slate-800/70 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-3"
                        :class="[
                            isCurrentUser(emp) ? 'ring-2 ring-indigo-400 bg-indigo-50/20' : '',
                            rankOffset + idx === 0 ? 'border-rose-200 dark:border-rose-500/40 ring-1 ring-rose-200/50 bg-rose-50/15' :
                            rankOffset + idx === 1 ? 'border-amber-200/80 dark:border-amber-500/30 bg-amber-50/10' :
                            'border-slate-200/80 dark:border-slate-700/70'
                        ]"
                    >
                        <!-- Left: Rank Badge + Avatar + Info -->
                        <div class="flex items-center gap-3 min-w-0 md:w-1/3">
                            <!-- Rank Number -->
                            <div 
                                class="w-8 h-8 rounded-xl font-black text-xs flex items-center justify-center shrink-0"
                                :class="[
                                    rankOffset + idx === 0 ? 'bg-rose-600 text-white shadow-xs shadow-rose-500/25' :
                                    rankOffset + idx === 1 ? 'bg-amber-500 text-white shadow-xs shadow-amber-500/25' :
                                    rankOffset + idx === 2 ? 'bg-orange-500 text-white' :
                                    'bg-slate-100 dark:bg-slate-700 text-slate-600 dark:text-slate-300'
                                ]"
                            >
                                #{{ rankOffset + idx + 1 }}
                            </div>

                            <!-- Avatar -->
                            <div class="relative shrink-0">
                                <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-slate-700 to-slate-900 text-white font-bold flex items-center justify-center overflow-hidden shadow-xs">
                                    <img v-if="emp.photo_url" :src="emp.photo_url" :alt="emp.name" class="w-full h-full object-cover" />
                                    <span v-else>{{ emp.name.charAt(0).toUpperCase() }}</span>
                                </div>
                            </div>

                            <!-- Name & Position -->
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-1.5">
                                    <h5 class="text-sm font-bold text-slate-900 dark:text-white truncate">
                                        {{ emp.name }}
                                    </h5>
                                    <span v-if="isCurrentUser(emp)" class="px-1.5 py-0.5 rounded text-[9px] font-black bg-indigo-100 text-indigo-800 border border-indigo-200 shrink-0">
                                        Anda
                                    </span>
                                    <span v-if="rankOffset + idx === 0" class="px-1.5 py-0.5 rounded text-[9px] font-black bg-rose-100 text-rose-800 border border-rose-200 shrink-0">
                                        TERBURUK #1
                                    </span>
                                </div>
                                <div class="text-xs text-slate-500 dark:text-slate-400 flex items-center gap-1.5 mt-0.5 truncate">
                                    <span class="font-semibold text-slate-700 dark:text-slate-300">{{ emp.position }}</span>
                                    <span>•</span>
                                    <span>{{ emp.branch }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Center: Breakdown Pelanggaran -->
                        <div class="flex flex-wrap items-center gap-2 text-xs md:flex-1">
                            <!-- Kehadiran -->
                            <div class="px-2.5 py-1 rounded-lg bg-slate-100/90 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                <span class="text-[9.5px] text-slate-400 font-bold block">HADIR</span>
                                <span class="font-bold">{{ emp.presents }}/{{ emp.target_days }} Hari</span>
                            </div>

                            <!-- Telat -->
                            <div class="px-2.5 py-1 rounded-lg" :class="emp.lates > 0 ? 'bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-200/60 dark:border-amber-500/20' : 'bg-slate-50 dark:bg-slate-800/50 text-slate-400'">
                                <span class="text-[9.5px] font-bold block" :class="emp.lates > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-400'">TELAT</span>
                                <span class="font-bold">{{ emp.lates }}x ({{ emp.late_minutes }}m)</span>
                            </div>

                            <!-- Lupa Pulang -->
                            <div class="px-2.5 py-1 rounded-lg" :class="emp.missing_outs > 0 ? 'bg-violet-50 dark:bg-violet-500/15 text-violet-800 dark:text-violet-300 border border-violet-200/60 dark:border-violet-500/20' : 'bg-slate-50 dark:bg-slate-800/50 text-slate-400'">
                                <span class="text-[9.5px] font-bold block" :class="emp.missing_outs > 0 ? 'text-violet-700 dark:text-violet-400' : 'text-slate-400'">NO-OUT</span>
                                <span class="font-bold">{{ emp.missing_outs }}x</span>
                            </div>

                            <!-- Pulang Cepat (Tampil jika > 0) -->
                            <div v-if="emp.early_leaves > 0" class="px-2.5 py-1 rounded-lg bg-indigo-50 dark:bg-indigo-500/15 text-indigo-800 dark:text-indigo-300 border border-indigo-200/60">
                                <span class="text-[9.5px] font-bold block text-indigo-700 dark:text-indigo-400">CEPAT</span>
                                <span class="font-bold">{{ emp.early_leaves }}x</span>
                            </div>

                            <!-- Sakit Tanpa Surat Dokter (Tampil jika > 0) -->
                            <div v-if="emp.sick_no_cert > 0" class="px-2.5 py-1 rounded-lg bg-orange-50 dark:bg-orange-500/15 text-orange-800 dark:text-orange-300 border border-orange-200/60">
                                <span class="text-[9.5px] font-bold block text-orange-700 dark:text-orange-400">SAKIT (TANPA SURAT)</span>
                                <span class="font-bold">{{ emp.sick_no_cert }} Hari</span>
                            </div>

                            <!-- Izin Tidak Masuk (Tampil jika > 0) -->
                            <div v-if="emp.permits > 0" class="px-2.5 py-1 rounded-lg bg-sky-50 dark:bg-sky-500/15 text-sky-800 dark:text-sky-300 border border-sky-200/60">
                                <span class="text-[9.5px] font-bold block text-sky-700 dark:text-sky-400">IZIN</span>
                                <span class="font-bold">{{ emp.permits }} Hari</span>
                            </div>

                            <!-- Alpha -->
                            <div class="px-2.5 py-1 rounded-lg" :class="emp.alphas > 0 ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-800 dark:text-rose-300 border border-rose-200/60 dark:border-rose-500/20' : 'bg-slate-50 dark:bg-slate-800/50 text-slate-400'">
                                <span class="text-[9.5px] font-bold block" :class="emp.alphas > 0 ? 'text-rose-700 dark:text-rose-400' : 'text-slate-400'">ALPHA</span>
                                <span class="font-bold">{{ emp.alphas }} Hari</span>
                            </div>

                            <!-- Skor Kehadiran -->
                            <div class="px-2.5 py-1 rounded-lg bg-slate-100/90 dark:bg-slate-800 text-slate-700 dark:text-slate-200">
                                <span class="text-[9.5px] text-slate-400 font-bold block">SKOR</span>
                                <span class="font-black" :class="emp.score < 70 ? 'text-rose-600 dark:text-rose-400' : 'text-amber-600 dark:text-amber-400'">{{ emp.score }}%</span>
                            </div>
                        </div>

                        <!-- Right: Total Denda & WhatsApp Action -->
                        <div class="flex items-center justify-between md:justify-end gap-3 shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-slate-100 dark:border-slate-800">
                            <div class="text-right">
                                <span class="text-[10px] font-bold text-rose-500 uppercase tracking-wider block">Potongan Denda</span>
                                <span class="text-base font-black text-rose-700 dark:text-rose-400 font-mono tabular-nums">
                                    {{ formatRupiah(emp.total_deduction) }}
                                </span>
                            </div>

                            <a 
                                v-if="canSendTeguran && emp.phone && emp.phone !== '-' && !isCurrentUser(emp)"
                                :href="getWhatsAppTeguranLink(emp)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-500/25 border border-emerald-200/80 dark:border-emerald-500/30 transition inline-flex items-center gap-1.5"
                                title="Kirim Pesan Teguran Sopan via WhatsApp"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                                <span>Teguran WA</span>
                            </a>
                        </div>
                    </div>
                </div>

                <nav v-if="hasInfractions" aria-label="Halaman peringkat absensi" class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-500 dark:text-slate-400 pt-1">
                    <span>Menampilkan <strong class="text-slate-700 dark:text-slate-200">{{ rankOffset + 1 }}–{{ rankOffset + paginatedEmployees.length }}</strong> dari <strong class="text-slate-700 dark:text-slate-200">{{ worstEmployeesWithInfractions.length }}</strong> karyawan</span>
                    <div v-if="totalPages > 1" class="flex items-center gap-2">
                        <button type="button" class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer transition" :disabled="currentPage <= 1" @click="currentPage--">Sebelumnya</button>
                        <span class="font-medium">Hal {{ currentPage }} / {{ totalPages }}</span>
                        <button type="button" class="rounded-lg border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:bg-slate-50 px-3 py-1.5 font-bold disabled:opacity-40 cursor-pointer transition" :disabled="currentPage >= totalPages" @click="currentPage++">Berikutnya</button>
                    </div>
                </nav>

                <!-- Empty State (Jika Semua Karyawan Tertib Presensi) -->
                <div v-if="!hasInfractions" class="p-8 text-center rounded-2xl border border-dashed border-emerald-200 dark:border-emerald-500/30 bg-emerald-50/40 dark:bg-emerald-500/10 text-emerald-800 dark:text-emerald-200 space-y-2">
                    <div class="w-12 h-12 rounded-2xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-600 dark:text-emerald-300 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h5 class="text-sm font-extrabold text-emerald-900 dark:text-emerald-200">
                        Seluruh Karyawan Tertib Presensi!
                    </h5>
                    <p class="text-xs text-emerald-700 dark:text-emerald-300/80 max-w-md mx-auto">
                        Tidak ditemukan pelanggaran keterlambatan, alpha, atau lupa absen pulang untuk periode {{ data?.summary?.month_name || 'ini' }}. Disiplin kerja berjalan dengan sangat baik.
                    </p>
                </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { paginateAttendanceRanking } from './attendanceRankingPagination';

const props = defineProps({
    data: {
        type: Object,
        default: () => ({
            summary: {},
            worst_employees: [],
            my_infraction_stat: null,
            all_infractions_count: 0
        })
    },
    worstMonth: {
        type: String,
        default: ''
    },
    selectedAreaId: {
        type: [String, Number],
        default: 'all'
    },
    availableAreas: {
        type: Array,
        default: () => []
    }
});

const page = usePage();
const currentUser = computed(() => page.props.auth?.user || {});
const showWorstFilters = ref(false);
const showWorstRanking = ref(false);

const currentMonthValue = computed(() => {
    return props.worstMonth || props.data?.summary?.month || props.data?.selectedMonth || (new Date()).toISOString().slice(0, 7);
});

const worstActiveFiltersCount = computed(() => {
    let count = 0;
    if (props.selectedAreaId && String(props.selectedAreaId) !== 'all') count++;
    const defaultYm = (new Date()).toISOString().slice(0, 7);
    if (currentMonthValue.value && currentMonthValue.value !== defaultYm) count++;
    return count;
});

const onMonthChange = (val) => {
    if (!val) return;
    const url = new URL(window.location.href);
    url.searchParams.set('worst_month', val);
    router.get(url.pathname + url.search, {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const onAreaChange = (val) => {
    try {
        if (val === 'all') {
            localStorage.removeItem('dashboard_selected_area');
        } else {
            localStorage.setItem('dashboard_selected_area', String(val));
        }
    } catch (e) {}
    const url = new URL(window.location.href);
    url.searchParams.set('area_id', val);
    router.get(url.pathname + url.search, {}, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const myStat = computed(() => props.data?.my_infraction_stat || null);

const canSendTeguran = computed(() => {
    const user = currentUser.value;
    if (!user) return false;
    const roles = Array.isArray(user.roles) ? user.roles : (user.role ? [user.role] : []);
    const allowedRoles = ['admin', 'super admin', 'hrd', 'hrd & finance', 'finance', 'manager', 'kepala teknisi'];
    const hasRole = roles.some(r => typeof r === 'string' && allowedRoles.includes(r.toLowerCase()));
    const hasPerm = (user.permissions || []).includes('attendances_manage') || (user.permissions || []).includes('attendances_sync_payroll');
    return hasRole || hasPerm;
});

// Mode tampilan 4 kartu atas:
// - Jika user tidak memiliki data karyawan (contoh: Super Admin) -> selalu 'team' (Total Seluruh Karyawan)
// - Jika user adalah staf biasa -> 'personal' (Presensi Anda)
// - Jika user adalah Admin/HRD/Manager yang juga terdaftar di tabel karyawan -> default 'team' (bisa toggle ke 'personal')
const viewMode = ref(canSendTeguran.value ? 'team' : 'personal');
const isPersonalView = computed(() => Boolean(myStat.value) && viewMode.value === 'personal');

const isCurrentUser = (emp) => {
    if (!currentUser.value) return false;
    if (emp.email && currentUser.value.email && emp.email.toLowerCase() === currentUser.value.email.toLowerCase()) return true;
    if (emp.name && currentUser.value.name && emp.name.trim().toLowerCase() === currentUser.value.name.trim().toLowerCase()) return true;
    return false;
};

const formatRupiah = (val) => {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
};

const hasInfractions = computed(() => {
    return (props.data?.worst_employees || []).some(e => e.infractions_count > 0 || e.total_deduction > 0);
});

const worstEmployeesWithInfractions = computed(() => {
    const list = props.data?.worst_employees || [];
    const withViolations = list.filter(e => e.infractions_count > 0 || e.total_deduction > 0);
    return withViolations.length > 0 ? withViolations : list.slice(0, 5);
});

const currentPage = ref(1);
const pagination = computed(() => paginateAttendanceRanking(worstEmployeesWithInfractions.value, currentPage.value));
const paginatedEmployees = computed(() => pagination.value.items);
const totalPages = computed(() => pagination.value.totalPages);
const rankOffset = computed(() => pagination.value.offset);

watch([currentMonthValue, () => props.selectedAreaId], () => { currentPage.value = 1; });
watch(totalPages, (pages) => { if (currentPage.value > pages) currentPage.value = pages; });

const getWhatsAppTeguranLink = (emp) => {
    let clean = (emp.phone || '').replace(/[^0-9]/g, '');
    if (clean.startsWith('0')) {
        clean = '62' + clean.substring(1);
    }
    const lines = [
        `Halo rekan ${emp.name},`,
        ``,
        `Kami menginformasikan catatan evaluasi presensi Anda periode ${props.data?.summary?.month_name || 'bulan ini'}:`,
        `- Kehadiran: ${emp.presents}/${emp.target_days} hari kerja`,
        `- Keterlambatan: ${emp.lates}x (${emp.late_minutes} menit)`,
        `- Lupa Absen Pulang: ${emp.missing_outs}x`,
    ];
    if (emp.early_leaves > 0) {
        lines.push(`- Pulang Cepat: ${emp.early_leaves}x`);
    }
    if (emp.sick_no_cert > 0) {
        lines.push(`- Sakit Tanpa Surat Dokter: ${emp.sick_no_cert} hari`);
    }
    if (emp.permits > 0) {
        lines.push(`- Izin Tidak Masuk: ${emp.permits} hari`);
    }
    lines.push(`- Alpha / Mangkir: ${emp.alphas} hari`);
    lines.push(`- Estimasi Potongan Denda: ${formatRupiah(emp.total_deduction)}`);
    lines.push(``);
    lines.push(`Mohon untuk lebih memperhatikan kedisiplinan jadwal kerja. Semangat bertugas!`);
    return `https://wa.me/${clean}?text=${encodeURIComponent(lines.join('\n'))}`;
};
</script>
