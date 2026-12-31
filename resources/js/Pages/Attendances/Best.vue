<template>
    <AppLayout title="Absen Terbaik" subtitle="Papan Peringkat Kedisiplinan & Penghargaan Absensi Karyawan">
        <div class="space-y-4 pb-10">
            <!-- ========================================================= -->
            <!-- 1. COMPACT HEADER + COLLAPSIBLE FILTER PERIODE & KATEGORI -->
            <!-- ========================================================= -->
            <div class="bg-white rounded-2xl border border-gray-200/80 p-3.5 sm:p-4 shadow-2xs space-y-3">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <!-- Title & Subtitle -->
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-emerald-600 flex items-center justify-center text-white shrink-0 shadow-sm text-lg">
                            🏆
                        </div>
                        <div class="min-w-0">
                            <h1 class="text-base sm:text-lg font-black text-slate-900 tracking-tight flex items-center gap-2 flex-wrap">
                                <span>Absen Terbaik</span>
                                <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 border border-slate-200">
                                    {{ monthNames[selectedMonth - 1] }} {{ selectedYear }}
                                </span>
                                <span v-if="!props.filters?.is_month_completed" class="text-[10.5px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-300 flex items-center gap-1">
                                    <span>⏳</span>
                                    <span>Sementara</span>
                                </span>
                            </h1>
                            <p class="text-xs text-slate-500 font-medium truncate">
                                <span v-if="currentScope === 'global'">
                                    Nominasi global: Juara 1 tiap cabang berkompetisi — Top 3 mendapat reward perusahaan
                                </span>
                                <span v-else-if="currentScope === 'branch'">
                                    Peringkat kedisiplinan dan absensi terbaik tingkat cabang — Top 3 mendapat reward cabang
                                </span>
                                <span v-else-if="currentScope === 'maintenance'">
                                    Nominasi khusus seluruh karyawan Maintenance (All Cabang) — Top 3 mendapat reward maintenance
                                </span>
                            </p>
                        </div>
                    </div>

                    <!-- Primary Action Buttons -->
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <!-- Action: Print / Cetak Pengumuman -->
                        <button
                            v-if="can('attendance_best_btn_print')"
                            type="button"
                            @click="handlePrintClick"
                            class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition flex items-center gap-1.5 cursor-pointer"
                            title="Cetak Pengumuman Juara"
                        >
                            <span>🖨️</span>
                            <span class="hidden sm:inline">Cetak</span>
                        </button>

                        <!-- Action: Sinkronkan ke Payroll -->
                        <button
                            v-if="can('attendance_best_btn_sync')"
                            type="button"
                            @click="syncToPayroll"
                            :class="[
                                'px-3.5 py-1.5 font-bold text-xs rounded-xl transition shadow-xs flex items-center gap-1.5 active:scale-95',
                                props.filters?.is_month_completed
                                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer'
                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-500 border border-slate-200 cursor-not-allowed'
                            ]"
                            :title="props.filters?.is_month_completed ? 'Kirim bonus reward ke modul penggajian' : 'Reward baru dapat disinkronkan setelah 1 bulan penuh selesai'"
                        >
                            <span>⚡</span>
                            <span>Sinkron ke Payroll</span>
                            <span v-if="!props.filters?.is_month_completed" class="text-[10px] bg-amber-100 text-amber-800 px-1.5 py-0.5 rounded font-semibold">1 Bln</span>
                        </button>
                    </div>
                </div>

                <!-- Scope Switcher + Collapsible Period & Branch Filter -->
                <CollapsibleFilterPanel
                    :title="`Filter Periode (${monthNames[selectedMonth - 1]} ${selectedYear})`"
                    :active-count="bestDrawerFiltersCount"
                    :default-open="false"
                    :dense="true"
                    container-class="border-slate-100 shadow-none bg-slate-50/50"
                    @reset="resetBestFilters"
                >
                    <template #toolbar>
                        <div class="flex items-center gap-1 bg-slate-100/90 p-0.5 rounded-xl flex-wrap">
                            <button
                                type="button"
                                @click="setScope('global')"
                                :class="[
                                    'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer',
                                    currentScope === 'global'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                ]"
                            >
                                <span>🏆</span>
                                <span>Global</span>
                            </button>
                            <button
                                type="button"
                                @click="setScope('branch')"
                                :class="[
                                    'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer',
                                    currentScope === 'branch'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                ]"
                            >
                                <span>🏢</span>
                                <span>Per Cabang</span>
                            </button>
                            <button
                                v-if="rewardsConfig.maintenance_enabled"
                                type="button"
                                @click="setScope('maintenance')"
                                :class="[
                                    'px-3 py-1.5 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer',
                                    currentScope === 'maintenance'
                                        ? 'bg-white text-slate-900 shadow-xs'
                                        : 'text-slate-600 hover:text-slate-900'
                                ]"
                            >
                                <span>🛠️</span>
                                <span>Juara Maintenance (All)</span>
                            </button>
                        </div>
                    </template>

                    <template #filters>
                        <div class="flex flex-wrap items-end gap-2.5">
                            <!-- Dropdown Bulan -->
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Bulan</label>
                                <select
                                    v-model="selectedMonth"
                                    @change="applyFilters"
                                    class="bg-white border border-slate-200 text-slate-800 text-xs font-bold rounded-xl pl-3 pr-8 py-1.5 hover:bg-slate-50 transition focus:ring-2 focus:ring-emerald-500 focus:outline-none cursor-pointer"
                                >
                                    <option v-for="(mName, mIdx) in monthNames" :key="mIdx" :value="mIdx + 1">
                                        {{ mName }}
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Tahun -->
                            <div>
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Tahun</label>
                                <select
                                    v-model="selectedYear"
                                    @change="applyFilters"
                                    class="bg-white border border-slate-200 text-slate-800 text-xs font-bold rounded-xl pl-3 pr-8 py-1.5 hover:bg-slate-50 transition focus:ring-2 focus:ring-emerald-500 focus:outline-none cursor-pointer"
                                >
                                    <option v-for="y in yearOptions" :key="y" :value="y">
                                        {{ y }}
                                    </option>
                                </select>
                            </div>

                            <!-- Dropdown Cabang hanya saat scope branch aktif -->
                            <div v-if="currentScope === 'branch'">
                                <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-1">Cabang / Area</label>
                                <select
                                    v-model="selectedAreaId"
                                    @change="applyFilters"
                                    class="bg-white border border-slate-200 text-slate-800 text-xs font-bold rounded-xl pl-3 pr-8 py-1.5 hover:bg-slate-50 transition focus:ring-2 focus:ring-emerald-500 focus:outline-none cursor-pointer"
                                >
                                    <option :value="null">Semua Cabang</option>
                                    <option v-for="area in areas" :key="area.id" :value="area.id">
                                        {{ area.name }}
                                    </option>
                                </select>
                            </div>
                        </div>
                    </template>
                </CollapsibleFilterPanel>

                <!-- Inline Branch Pill Switcher saat tab Per Cabang aktif -->
                <div
                    v-if="currentScope === 'branch' && areas && areas.length > 0"
                    class="flex items-center gap-1.5 flex-wrap pt-0.5"
                >
                    <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-400 mr-1">Pilih Cabang:</span>
                    <button
                        type="button"
                        @click="selectBranch(null)"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer border',
                            !selectedAreaId
                                ? 'bg-slate-900 text-white border-slate-900 shadow-2xs'
                                : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300 hover:text-slate-900'
                        ]"
                    >
                        Semua Cabang
                    </button>
                    <button
                        v-for="area in areas"
                        :key="area.id"
                        type="button"
                        @click="selectBranch(area.id)"
                        :class="[
                            'px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer border',
                            Number(selectedAreaId) === Number(area.id)
                                ? 'bg-slate-900 text-white border-slate-900 shadow-2xs'
                                : 'bg-white text-slate-600 border-slate-200 hover:border-slate-300 hover:text-slate-900'
                        ]"
                    >
                        🏢 {{ area.name }}
                    </button>
                </div>

                <!-- Banner Info: Periode Bulan Berjalan -->
                <div v-if="!props.filters?.is_month_completed" class="px-3.5 py-2.5 bg-amber-50/80 border border-amber-200/90 rounded-xl flex items-center gap-2.5 text-xs text-amber-900">
                    <span class="text-sm flex-shrink-0">⏳</span>
                    <div>
                        <strong class="font-bold">Periode {{ monthNames[selectedMonth - 1] }} {{ selectedYear }} masih berjalan:</strong>
                        <span class="text-amber-800 ml-1">Klasemen bersifat sementara dan reward baru dapat disinkronkan ke payroll setelah akhir bulan.</span>
                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 3. ACCORDION CARA PERHITUNGAN SKOR & PERINGKAT           -->
            <!-- ========================================================= -->
            <div class="bg-blue-50/60 border border-blue-200/70 rounded-2xl overflow-hidden transition-all duration-200">
                <button
                    type="button"
                    @click="showFormulaInfo = !showFormulaInfo"
                    class="w-full px-5 py-3.5 flex items-center justify-between text-left hover:bg-blue-100/40 transition"
                >
                    <div class="flex items-center gap-2 text-blue-900 text-xs sm:text-sm font-bold">
                        <svg class="w-4 h-4 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>Cara Perhitungan Skor & Peringkat</span>
                    </div>
                    <svg
                        class="w-4 h-4 text-blue-600 transition-transform duration-200"
                        :class="showFormulaInfo ? 'rotate-180' : ''"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <div v-show="showFormulaInfo" class="px-5 pb-5 pt-2 text-xs text-blue-950/80 border-t border-blue-100 space-y-3">
                    <p class="leading-relaxed">
                        Sistem penilaian kedisiplinan dihitung secara otomatis, adil, dan transparan dari data presensi harian karyawan dengan memperhitungkan perbedaan jam kerja (shift) dan hari kerja (roster) masing-masing karyawan:
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                        <div class="bg-white/80 p-3 rounded-xl border border-blue-100">
                            <span class="font-bold text-blue-900 block mb-1">1. Kehadiran Jadwal Divisi (95%):</span>
                            <code class="text-[11px] bg-blue-50 text-blue-700 px-1.5 py-0.5 rounded font-mono">
                                (Hadir ÷ Target Divisi) × 95
                            </code>
                            <p class="text-[11px] text-slate-500 mt-1">100% adil antar divisi: Admin (26h), Teknisi (25h), CS (20–21h), & Maintenance (18–21h) semua setara di 95 poin jika hadir penuh. OFF, Cuti, & Sakit Surat Dokter tidak dihitung alpha.</p>
                        </div>
                        <div class="bg-white/80 p-3 rounded-xl border border-blue-100">
                            <span class="font-bold text-blue-900 block mb-1">2. Kedisiplinan Shift (5%) + Libur:</span>
                            <code class="text-[11px] bg-emerald-50 text-emerald-700 px-1.5 py-0.5 rounded font-mono">
                                Awal Shift 0–5 Poin • Libur +0.5/h
                            </code>
                            <p class="text-[11px] text-slate-500 mt-1">Datang lebih awal sebelum jam shift masing-masing memberi poin hingga +5.00 (total normal 100.00). Masuk hari OFF +0.5 poin (maks +5).</p>
                        </div>
                        <div class="bg-white/80 p-3 rounded-xl border border-blue-100">
                            <span class="font-bold text-blue-900 block mb-1">3. Penalti Jam Shift:</span>
                            <code class="text-[11px] bg-rose-50 text-rose-700 px-1.5 py-0.5 rounded font-mono">
                                Telat -1.5/x -0.02/m • No-Out/Cepat -1.5/x
                            </code>
                            <p class="text-[11px] text-slate-500 mt-1">Dievaluasi presisi terhadap shift masing-masing. Tugas Luar (Dinas Luar) dan Dispensasi admin tidak dihitung terlambat.</p>
                        </div>
                        <div class="bg-white/80 p-3 rounded-xl border border-blue-100">
                            <span class="font-bold text-blue-900 block mb-1">4. Penalti Ketidakhadiran:</span>
                            <code class="text-[11px] bg-rose-50 text-rose-700 px-1.5 py-0.5 rounded font-mono">
                                Alpha -5.0 • Izin/Sakit Tanpa Surat -2.5
                            </code>
                            <p class="text-[11px] text-slate-500 mt-1">Menjamin staf nihil pelanggaran selalu unggul di atas staf yang memiliki Izin, Sakit Tanpa Surat Dokter, atau Alpha.</p>
                        </div>
                        <div class="bg-white/80 p-3 rounded-xl border border-blue-100">
                            <span class="font-bold text-blue-900 block mb-1">5. Reward ({{ currentScopeLabel }}):</span>
                            <p class="text-[11px] text-emerald-700 font-bold mt-1">
                                🥇 Juara 1: Rp {{ formatRupiah(currentRewards[1] || 200000) }}<br>
                                🥈 Juara 2: Rp {{ formatRupiah(currentRewards[2] || 150000) }}<br>
                                🥉 Juara 3: Rp {{ formatRupiah(currentRewards[3] || 100000) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 4. KPI STAT CARDS (5 KARTU STATISTIK DARI GAMBAR)         -->
            <!-- ========================================================= -->
            <div class="ws-kpi-compact grid grid-cols-2 lg:grid-cols-5 gap-3">
                <!-- Card 1: Total Karyawan -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 flex items-center gap-3.5 shadow-sm">
                    <div class="w-11 h-11 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="text-xl sm:text-2xl font-black text-slate-900 leading-none">
                            {{ kpi.total_employees }}
                        </div>
                        <div class="text-xs text-slate-500 font-semibold mt-1">Total Karyawan</div>
                    </div>
                </div>

                <!-- Card 2: Rata-rata Skor -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 flex items-center gap-3.5 shadow-sm">
                    <div class="w-11 h-11 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
                        </svg>
                    </div>
                    <div>
                        <div class="text-xl sm:text-2xl font-black text-slate-900 leading-none">
                            {{ kpi.avg_score }}
                        </div>
                        <div class="text-xs text-slate-500 font-semibold mt-1">Rata-rata Skor</div>
                    </div>
                </div>

                <!-- Card 3: Skor Sempurna -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 flex items-center gap-3.5 shadow-sm">
                    <div class="w-11 h-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="text-xl sm:text-2xl font-black text-slate-900 leading-none">
                            {{ kpi.perfect_score_count }}
                        </div>
                        <div class="text-xs text-slate-500 font-semibold mt-1">Nihil Pelanggaran</div>
                    </div>
                </div>

                <!-- Card 4: Total Keterlambatan -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 flex items-center gap-3.5 shadow-sm">
                    <div class="w-11 h-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="text-xl sm:text-2xl font-black text-slate-900 leading-none">
                            {{ kpi.total_lates }}
                        </div>
                        <div class="text-xs text-slate-500 font-semibold mt-1">Total Keterlambatan</div>
                    </div>
                </div>

                <!-- Card 5: Total Alpha -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 flex items-center gap-3.5 shadow-sm col-span-2 lg:col-span-1">
                    <div class="w-11 h-11 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                        </svg>
                    </div>
                    <div>
                        <div class="text-xl sm:text-2xl font-black text-slate-900 leading-none">
                            {{ kpi.total_alphas }}
                        </div>
                        <div class="text-xs text-slate-500 font-semibold mt-1">Total Alpha</div>
                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 5. PODIUM TOP 3 CARDS (EXECUTIVE COMPACT CORPORATE)       -->
            <!-- ========================================================= -->
            <!-- 5A. MODE PER CABANG (SEMUA CABANG): PODIUM TERPISAH PER CABANG -->
            <div v-if="isAllBranchesView && branchPodiums.length > 0" class="space-y-3.5">
                <div
                    v-for="group in branchPodiums"
                    :key="group.area_id"
                    class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs overflow-hidden"
                >
                    <div class="px-4 py-2.5 bg-slate-50/90 border-b border-slate-100 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="w-6 h-6 rounded-lg bg-slate-900 text-white text-xs font-black inline-flex items-center justify-center shrink-0">🏢</span>
                            <h3 class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">
                                Cabang {{ group.branch_name }}
                            </h3>
                            <span class="text-[10.5px] font-semibold text-slate-500 bg-white border border-slate-200 px-2 py-0.5 rounded-full">
                                {{ group.total_employees }} karyawan
                            </span>
                        </div>
                        <button
                            v-if="group.area_id > 0"
                            type="button"
                            @click="selectBranch(group.area_id)"
                            class="text-[11px] font-bold text-slate-700 hover:text-slate-950 bg-white hover:bg-slate-100 border border-slate-200 px-2.5 py-1 rounded-lg transition cursor-pointer shrink-0"
                        >
                            Fokus Cabang →
                        </button>
                    </div>

                    <div v-if="group.podium && group.podium.length > 0" class="p-3 grid grid-cols-1 lg:grid-cols-3 gap-3">
                        <div
                            v-for="(w, wIdx) in group.podium"
                            :key="w.id"
                            :class="[
                                'rounded-xl border p-3 flex flex-col justify-between gap-2.5 transition',
                                wIdx === 0 ? 'bg-amber-50/35 border-amber-200/90' :
                                wIdx === 1 ? 'bg-slate-50/60 border-slate-200/90' :
                                'bg-orange-50/25 border-orange-200/80'
                            ]"
                        >
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <span
                                        :class="[
                                            'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10.5px] font-bold border',
                                            wIdx === 0 ? 'bg-amber-50 text-amber-900 border-amber-200' :
                                            wIdx === 1 ? 'bg-slate-100 text-slate-800 border-slate-200' :
                                            'bg-orange-50 text-orange-900 border-orange-200'
                                        ]"
                                    >
                                        <span>{{ wIdx === 0 ? '🥇' : (wIdx === 1 ? '🥈' : '🥉') }}</span>
                                        <span>Juara #{{ w.rank }}</span>
                                    </span>
                                    <span class="text-[10.5px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/70 px-2 py-0.5 rounded-md tabular-nums">
                                        Rp {{ formatRupiah(w.reward_amount) }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="text-xs sm:text-sm font-extrabold text-slate-900 truncate">{{ w.name }}</div>
                                        <div class="text-[11px] font-medium text-slate-500 truncate">{{ w.position }}</div>
                                    </div>
                                    <div class="text-right shrink-0 pl-2 border-l border-slate-200/70">
                                        <div class="text-[9px] font-bold uppercase text-slate-400">Skor</div>
                                        <div class="text-base font-black text-emerald-600 tabular-nums leading-none">{{ w.score }}</div>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-2 border-t border-slate-200/60 flex items-center justify-between gap-2 text-[11px]">
                                <div class="flex items-center gap-2 text-slate-600 font-semibold tabular-nums">
                                    <span>Hadir {{ w.presents }}/{{ w.target_days }}</span>
                                    <span class="text-slate-300">·</span>
                                    <span :class="w.lates > 0 ? 'text-amber-600' : 'text-emerald-700'">Telat {{ w.lates }}</span>
                                    <span class="text-slate-300">·</span>
                                    <span :class="w.alphas > 0 ? 'text-rose-600' : 'text-slate-600'">Alpha {{ w.alphas }}</span>
                                </div>
                                <button
                                    type="button"
                                    @click="openDetail(w)"
                                    class="px-2.5 py-1 rounded-lg bg-white hover:bg-slate-900 hover:text-white text-slate-700 border border-slate-200 text-[10.5px] font-bold transition cursor-pointer shrink-0"
                                >
                                    Detail ›
                                </button>
                            </div>
                        </div>
                    </div>
                    <div v-else class="px-4 py-4 text-center text-xs text-slate-400">
                        Belum ada karyawan berkualifikasi di cabang {{ group.branch_name }} pada periode ini.
                    </div>
                </div>
            </div>

            <!-- 5B. MODE STANDAR (GLOBAL / MAINTENANCE / CABANG TERTENTU): PODIUM TOP 3 -->
            <div v-else-if="podium && podium.length > 0" class="grid grid-cols-1 lg:grid-cols-3 gap-3.5 items-stretch">
                <!-- JUARA #1 (GOLD EXECUTIVE) -->
                <div
                    v-if="podium[0]"
                    class="group bg-white rounded-2xl border border-amber-200/90 hover:border-amber-300 shadow-2xs hover:shadow-md transition-all overflow-hidden flex flex-col justify-between"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-amber-400 via-yellow-400 to-amber-500"></div>

                        <!-- Top Rank & Reward Strip -->
                        <div class="px-4 py-2.5 border-b border-slate-100 flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-amber-50 text-amber-900 border border-amber-200/80 text-[11px] font-bold truncate">
                                <span class="w-4 h-4 rounded-full bg-gradient-to-br from-amber-400 to-amber-600 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">1</span>
                                <span class="truncate">{{ podium[0].reward_title || 'Juara #1' }}</span>
                            </span>
                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-[11px] font-bold tabular-nums">
                                Rp {{ formatRupiah(podium[0].reward_amount) }}
                            </span>
                        </div>

                        <!-- Profile & Score Row -->
                        <div class="px-4 py-3 flex items-center gap-3">
                            <img
                                v-if="podium[0].photo"
                                :src="getPhotoUrl(podium[0].photo)"
                                :alt="podium[0].name"
                                class="w-11 h-11 rounded-xl object-cover ring-2 ring-amber-300/80 shrink-0"
                            />
                            <div
                                v-else
                                class="w-11 h-11 rounded-xl bg-amber-50 text-amber-800 border border-amber-200/90 flex items-center justify-center font-black text-sm shrink-0"
                            >
                                {{ getInitials(podium[0].name) }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <h2 class="text-sm font-extrabold text-slate-900 truncate leading-tight" :title="podium[0].name">
                                    {{ podium[0].name }}
                                </h2>
                                <p class="text-[11px] font-semibold text-slate-500 truncate mt-0.5">
                                    <span>{{ podium[0].position }}</span>
                                    <span class="mx-1 text-slate-300">·</span>
                                    <span class="text-slate-700 font-bold">{{ podium[0].branch }}</span>
                                </p>
                                <p v-if="podium[0].shift_name" class="text-[10px] font-medium text-slate-400 truncate mt-0.5 flex items-center gap-1" :title="podium[0].shift_name">
                                    <svg class="w-3 h-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span class="truncate">{{ podium[0].shift_name }}</span>
                                </p>
                            </div>

                            <div class="shrink-0 text-right pl-3 border-l border-slate-100">
                                <div class="text-[9px] font-bold uppercase tracking-wider text-slate-400">Skor</div>
                                <div class="text-lg font-black text-emerald-600 tabular-nums leading-none mt-0.5">
                                    {{ podium[0].score }}
                                </div>
                            </div>
                        </div>

                        <!-- 4-Cell Attendance Micro-Grid -->
                        <div class="mx-4 mb-2.5 rounded-xl bg-slate-50/90 border border-slate-100 grid grid-cols-4 divide-x divide-slate-200/70 py-1.5 text-center">
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Hadir</div>
                                <div class="text-xs font-extrabold text-slate-900 tabular-nums mt-0.5">{{ podium[0].presents }}/{{ podium[0].target_days }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Telat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[0].lates > 0 ? 'text-amber-600' : 'text-slate-900'">{{ podium[0].lates }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Alpha</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[0].alphas > 0 ? 'text-rose-600' : 'text-slate-900'">{{ podium[0].alphas }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Cepat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[0].early_leaves > 0 ? 'text-orange-600' : 'text-slate-900'">{{ podium[0].early_leaves }}</div>
                            </div>
                        </div>

                        <!-- Conditional Extra Flags -->
                        <div v-if="(podium[0].missing_outs || 0) > 0 || ((podium[0].permits || 0) + (podium[0].sick_no_cert || 0)) > 0" class="px-4 pb-2.5 flex items-center gap-1.5 flex-wrap">
                            <span v-if="(podium[0].missing_outs || 0) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200/70">
                                No-Out {{ podium[0].missing_outs }}x
                            </span>
                            <span v-if="((podium[0].permits || 0) + (podium[0].sick_no_cert || 0)) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200/70">
                                Izin/Sakit {{ (podium[0].permits || 0) + (podium[0].sick_no_cert || 0) }}h
                            </span>
                        </div>
                    </div>

                    <!-- Footer Strip: Avg Clock + Punctuality + Detail CTA -->
                    <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="text-[11px] text-slate-500 truncate">
                                <span class="font-semibold text-slate-700">{{ podium[0].avg_clock_in_formatted || '-' }}</span>
                                <span class="mx-1 text-slate-300">–</span>
                                <span class="font-semibold text-slate-700">{{ podium[0].avg_clock_out_formatted || '-' }}</span>
                            </div>
                            <div v-if="(podium[0].punctuality_label && podium[0].punctuality_label !== '-') || podium[0].extra_off_day_presents > 0" class="flex items-center gap-1.5 flex-wrap">
                                <span v-if="podium[0].punctuality_label && podium[0].punctuality_label !== '-'" class="text-[10px] font-semibold text-emerald-700 truncate">
                                    {{ podium[0].punctuality_label }}
                                </span>
                                <span v-if="podium[0].extra_off_day_presents > 0" class="text-[10px] font-semibold text-amber-700 bg-amber-100/80 px-1.5 py-0.5 rounded">
                                    +{{ podium[0].extra_off_day_presents }} Libur
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="openDetail(podium[0])"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold transition inline-flex items-center gap-1 cursor-pointer"
                        >
                            <span>Detail</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Empty placeholder if no Juara 1 -->
                <div v-else class="bg-white rounded-2xl border border-dashed border-slate-200 p-5 text-center flex flex-col items-center justify-center text-slate-400">
                    <span class="w-7 h-7 rounded-full bg-amber-50 text-amber-600 font-black text-xs inline-flex items-center justify-center mb-1.5">1</span>
                    <span class="text-xs font-semibold">Belum ada kandidat Juara #1 ({{ currentScopeShortLabel }})</span>
                </div>

                <!-- JUARA #2 (PLATINUM / SILVER EXECUTIVE) -->
                <div
                    v-if="podium[1]"
                    class="group bg-white rounded-2xl border border-slate-200/90 hover:border-slate-300 shadow-2xs hover:shadow-md transition-all overflow-hidden flex flex-col justify-between"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-slate-400 via-slate-300 to-slate-500"></div>

                        <!-- Top Rank & Reward Strip -->
                        <div class="px-4 py-2.5 border-b border-slate-100 flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-800 border border-slate-200/90 text-[11px] font-bold truncate">
                                <span class="w-4 h-4 rounded-full bg-gradient-to-br from-slate-400 to-slate-600 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">2</span>
                                <span class="truncate">{{ podium[1].reward_title || 'Juara #2' }}</span>
                            </span>
                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-[11px] font-bold tabular-nums">
                                Rp {{ formatRupiah(podium[1].reward_amount) }}
                            </span>
                        </div>

                        <!-- Profile & Score Row -->
                        <div class="px-4 py-3 flex items-center gap-3">
                            <img
                                v-if="podium[1].photo"
                                :src="getPhotoUrl(podium[1].photo)"
                                :alt="podium[1].name"
                                class="w-11 h-11 rounded-xl object-cover ring-2 ring-slate-300/80 shrink-0"
                            />
                            <div
                                v-else
                                class="w-11 h-11 rounded-xl bg-slate-100 text-slate-700 border border-slate-200/90 flex items-center justify-center font-black text-sm shrink-0"
                            >
                                {{ getInitials(podium[1].name) }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <h2 class="text-sm font-extrabold text-slate-900 truncate leading-tight" :title="podium[1].name">
                                    {{ podium[1].name }}
                                </h2>
                                <p class="text-[11px] font-semibold text-slate-500 truncate mt-0.5">
                                    <span>{{ podium[1].position }}</span>
                                    <span class="mx-1 text-slate-300">·</span>
                                    <span class="text-slate-700 font-bold">{{ podium[1].branch }}</span>
                                </p>
                                <p v-if="podium[1].shift_name" class="text-[10px] font-medium text-slate-400 truncate mt-0.5 flex items-center gap-1" :title="podium[1].shift_name">
                                    <svg class="w-3 h-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span class="truncate">{{ podium[1].shift_name }}</span>
                                </p>
                            </div>

                            <div class="shrink-0 text-right pl-3 border-l border-slate-100">
                                <div class="text-[9px] font-bold uppercase tracking-wider text-slate-400">Skor</div>
                                <div class="text-lg font-black text-emerald-600 tabular-nums leading-none mt-0.5">
                                    {{ podium[1].score }}
                                </div>
                            </div>
                        </div>

                        <!-- 4-Cell Attendance Micro-Grid -->
                        <div class="mx-4 mb-2.5 rounded-xl bg-slate-50/90 border border-slate-100 grid grid-cols-4 divide-x divide-slate-200/70 py-1.5 text-center">
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Hadir</div>
                                <div class="text-xs font-extrabold text-slate-900 tabular-nums mt-0.5">{{ podium[1].presents }}/{{ podium[1].target_days }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Telat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[1].lates > 0 ? 'text-amber-600' : 'text-slate-900'">{{ podium[1].lates }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Alpha</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[1].alphas > 0 ? 'text-rose-600' : 'text-slate-900'">{{ podium[1].alphas }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Cepat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[1].early_leaves > 0 ? 'text-orange-600' : 'text-slate-900'">{{ podium[1].early_leaves }}</div>
                            </div>
                        </div>

                        <!-- Conditional Extra Flags -->
                        <div v-if="(podium[1].missing_outs || 0) > 0 || ((podium[1].permits || 0) + (podium[1].sick_no_cert || 0)) > 0" class="px-4 pb-2.5 flex items-center gap-1.5 flex-wrap">
                            <span v-if="(podium[1].missing_outs || 0) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200/70">
                                No-Out {{ podium[1].missing_outs }}x
                            </span>
                            <span v-if="((podium[1].permits || 0) + (podium[1].sick_no_cert || 0)) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200/70">
                                Izin/Sakit {{ (podium[1].permits || 0) + (podium[1].sick_no_cert || 0) }}h
                            </span>
                        </div>
                    </div>

                    <!-- Footer Strip: Avg Clock + Punctuality + Detail CTA -->
                    <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="text-[11px] text-slate-500 truncate">
                                <span class="font-semibold text-slate-700">{{ podium[1].avg_clock_in_formatted || '-' }}</span>
                                <span class="mx-1 text-slate-300">–</span>
                                <span class="font-semibold text-slate-700">{{ podium[1].avg_clock_out_formatted || '-' }}</span>
                            </div>
                            <div v-if="(podium[1].punctuality_label && podium[1].punctuality_label !== '-') || podium[1].extra_off_day_presents > 0" class="flex items-center gap-1.5 flex-wrap">
                                <span v-if="podium[1].punctuality_label && podium[1].punctuality_label !== '-'" class="text-[10px] font-semibold text-emerald-700 truncate">
                                    {{ podium[1].punctuality_label }}
                                </span>
                                <span v-if="podium[1].extra_off_day_presents > 0" class="text-[10px] font-semibold text-amber-700 bg-amber-100/80 px-1.5 py-0.5 rounded">
                                    +{{ podium[1].extra_off_day_presents }} Libur
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="openDetail(podium[1])"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold transition inline-flex items-center gap-1 cursor-pointer"
                        >
                            <span>Detail</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Empty placeholder if no Juara 2 -->
                <div v-else class="bg-white rounded-2xl border border-dashed border-slate-200 p-5 text-center flex flex-col items-center justify-center text-slate-400">
                    <span class="w-7 h-7 rounded-full bg-slate-100 text-slate-600 font-black text-xs inline-flex items-center justify-center mb-1.5">2</span>
                    <span class="text-xs font-semibold">Belum ada kandidat Juara #2 ({{ currentScopeShortLabel }})</span>
                </div>

                <!-- JUARA #3 (BRONZE EXECUTIVE) -->
                <div
                    v-if="podium[2]"
                    class="group bg-white rounded-2xl border border-orange-200/80 hover:border-orange-300 shadow-2xs hover:shadow-md transition-all overflow-hidden flex flex-col justify-between"
                >
                    <div>
                        <div class="h-1 w-full bg-gradient-to-r from-orange-400 via-amber-500 to-orange-500"></div>

                        <!-- Top Rank & Reward Strip -->
                        <div class="px-4 py-2.5 border-b border-slate-100 flex items-center justify-between gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-orange-50 text-orange-900 border border-orange-200/80 text-[11px] font-bold truncate">
                                <span class="w-4 h-4 rounded-full bg-gradient-to-br from-orange-400 to-amber-600 text-white text-[10px] font-black inline-flex items-center justify-center shrink-0">3</span>
                                <span class="truncate">{{ podium[2].reward_title || 'Juara #3' }}</span>
                            </span>
                            <span class="shrink-0 inline-flex items-center px-2 py-0.5 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200/70 text-[11px] font-bold tabular-nums">
                                Rp {{ formatRupiah(podium[2].reward_amount) }}
                            </span>
                        </div>

                        <!-- Profile & Score Row -->
                        <div class="px-4 py-3 flex items-center gap-3">
                            <img
                                v-if="podium[2].photo"
                                :src="getPhotoUrl(podium[2].photo)"
                                :alt="podium[2].name"
                                class="w-11 h-11 rounded-xl object-cover ring-2 ring-orange-300/80 shrink-0"
                            />
                            <div
                                v-else
                                class="w-11 h-11 rounded-xl bg-orange-50 text-orange-800 border border-orange-200/90 flex items-center justify-center font-black text-sm shrink-0"
                            >
                                {{ getInitials(podium[2].name) }}
                            </div>

                            <div class="min-w-0 flex-1">
                                <h2 class="text-sm font-extrabold text-slate-900 truncate leading-tight" :title="podium[2].name">
                                    {{ podium[2].name }}
                                </h2>
                                <p class="text-[11px] font-semibold text-slate-500 truncate mt-0.5">
                                    <span>{{ podium[2].position }}</span>
                                    <span class="mx-1 text-slate-300">·</span>
                                    <span class="text-slate-700 font-bold">{{ podium[2].branch }}</span>
                                </p>
                                <p v-if="podium[2].shift_name" class="text-[10px] font-medium text-slate-400 truncate mt-0.5 flex items-center gap-1" :title="podium[2].shift_name">
                                    <svg class="w-3 h-3 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <span class="truncate">{{ podium[2].shift_name }}</span>
                                </p>
                            </div>

                            <div class="shrink-0 text-right pl-3 border-l border-slate-100">
                                <div class="text-[9px] font-bold uppercase tracking-wider text-slate-400">Skor</div>
                                <div class="text-lg font-black text-emerald-600 tabular-nums leading-none mt-0.5">
                                    {{ podium[2].score }}
                                </div>
                            </div>
                        </div>

                        <!-- 4-Cell Attendance Micro-Grid -->
                        <div class="mx-4 mb-2.5 rounded-xl bg-slate-50/90 border border-slate-100 grid grid-cols-4 divide-x divide-slate-200/70 py-1.5 text-center">
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Hadir</div>
                                <div class="text-xs font-extrabold text-slate-900 tabular-nums mt-0.5">{{ podium[2].presents }}/{{ podium[2].target_days }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Telat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[2].lates > 0 ? 'text-amber-600' : 'text-slate-900'">{{ podium[2].lates }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Alpha</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[2].alphas > 0 ? 'text-rose-600' : 'text-slate-900'">{{ podium[2].alphas }}</div>
                            </div>
                            <div class="px-1">
                                <div class="text-[9px] font-semibold uppercase tracking-wide text-slate-400">Cepat</div>
                                <div class="text-xs font-extrabold tabular-nums mt-0.5" :class="podium[2].early_leaves > 0 ? 'text-orange-600' : 'text-slate-900'">{{ podium[2].early_leaves }}</div>
                            </div>
                        </div>

                        <!-- Conditional Extra Flags -->
                        <div v-if="(podium[2].missing_outs || 0) > 0 || ((podium[2].permits || 0) + (podium[2].sick_no_cert || 0)) > 0" class="px-4 pb-2.5 flex items-center gap-1.5 flex-wrap">
                            <span v-if="(podium[2].missing_outs || 0) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-purple-50 text-purple-700 border border-purple-200/70">
                                No-Out {{ podium[2].missing_outs }}x
                            </span>
                            <span v-if="((podium[2].permits || 0) + (podium[2].sick_no_cert || 0)) > 0" class="text-[10px] font-semibold px-2 py-0.5 rounded-md bg-sky-50 text-sky-700 border border-sky-200/70">
                                Izin/Sakit {{ (podium[2].permits || 0) + (podium[2].sick_no_cert || 0) }}h
                            </span>
                        </div>
                    </div>

                    <!-- Footer Strip: Avg Clock + Punctuality + Detail CTA -->
                    <div class="px-4 py-2.5 bg-slate-50/70 border-t border-slate-100 flex items-center justify-between gap-2">
                        <div class="min-w-0 flex-1 space-y-0.5">
                            <div class="text-[11px] text-slate-500 truncate">
                                <span class="font-semibold text-slate-700">{{ podium[2].avg_clock_in_formatted || '-' }}</span>
                                <span class="mx-1 text-slate-300">–</span>
                                <span class="font-semibold text-slate-700">{{ podium[2].avg_clock_out_formatted || '-' }}</span>
                            </div>
                            <div v-if="(podium[2].punctuality_label && podium[2].punctuality_label !== '-') || podium[2].extra_off_day_presents > 0" class="flex items-center gap-1.5 flex-wrap">
                                <span v-if="podium[2].punctuality_label && podium[2].punctuality_label !== '-'" class="text-[10px] font-semibold text-emerald-700 truncate">
                                    {{ podium[2].punctuality_label }}
                                </span>
                                <span v-if="podium[2].extra_off_day_presents > 0" class="text-[10px] font-semibold text-amber-700 bg-amber-100/80 px-1.5 py-0.5 rounded">
                                    +{{ podium[2].extra_off_day_presents }} Libur
                                </span>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="openDetail(podium[2])"
                            class="shrink-0 px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 text-[11px] font-bold transition inline-flex items-center gap-1 cursor-pointer"
                        >
                            <span>Detail</span>
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Empty placeholder if no Juara 3 -->
                <div v-else class="bg-white rounded-2xl border border-dashed border-slate-200 p-5 text-center flex flex-col items-center justify-center text-slate-400">
                    <span class="w-7 h-7 rounded-full bg-orange-50 text-orange-600 font-black text-xs inline-flex items-center justify-center mb-1.5">3</span>
                    <span class="text-xs font-semibold">Belum ada kandidat Juara #3 ({{ currentScopeShortLabel }})</span>
                </div>
            </div>

            <!-- EMPTY PODIUM STATE JIKA BELUM ADA DATA PRESENSI -->
            <div v-else class="bg-white rounded-2xl border border-slate-200/80 p-6 sm:p-8 text-center shadow-2xs">
                <div class="w-12 h-12 rounded-xl bg-amber-50 border border-amber-200/80 text-amber-600 flex items-center justify-center mx-auto">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4M7.835 4.697a3.42 3.42 0 001.946-.806 3.42 3.42 0 014.438 0 3.42 3.42 0 001.946.806 3.42 3.42 0 013.138 3.138 3.42 3.42 0 00.806 1.946 3.42 3.42 0 010 4.438 3.42 3.42 0 00-.806 1.946 3.42 3.42 0 01-3.138 3.138 3.42 3.42 0 00-1.946.806 3.42 3.42 0 01-4.438 0 3.42 3.42 0 00-1.946-.806 3.42 3.42 0 01-3.138-3.138 3.42 3.42 0 00-.806-1.946 3.42 3.42 0 010-4.438 3.42 3.42 0 00.806-1.946 3.42 3.42 0 013.138-3.138z"/>
                    </svg>
                </div>
                <h3 class="text-sm sm:text-base font-extrabold text-slate-800 mt-3">
                    Belum Ada Nominasi Juara Periode {{ monthNames[selectedMonth - 1] }} {{ selectedYear }}
                </h3>
                <p class="text-xs text-slate-500 max-w-md mx-auto mt-1 leading-relaxed">
                    Peringkat podium dan bonus reward akan otomatis dihitung setelah staf memiliki catatan presensi masuk terverifikasi pada periode ini.
                </p>
                <div class="mt-4 flex items-center justify-center">
                    <Link
                        href="/attendances"
                        class="px-3.5 py-2 bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs rounded-xl shadow-2xs transition inline-flex items-center gap-1.5"
                    >
                        <span>Buka Menu Presensi & Absensi</span>
                    </Link>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 6. LEADERBOARD LENGKAP (TABEL SELURUH KARYAWAN)            -->
            <!-- ========================================================= -->
            <div class="bg-white rounded-2xl border border-slate-200/85 shadow-2xs overflow-hidden">
                <!-- Table Header & Search -->
                <div class="px-4 py-3 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div>
                        <h3 class="text-sm font-extrabold text-slate-900 flex items-center gap-2">
                            <span>Klasemen Seluruh Karyawan</span>
                            <span class="text-[11px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md tabular-nums">{{ filteredLeaderboard.length }}</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Peringkat kedisiplinan periode {{ monthNames[selectedMonth - 1] }} {{ selectedYear }}
                        </p>
                    </div>

                    <!-- Search Input -->
                    <div class="relative w-full sm:w-64">
                        <input
                            type="text"
                            v-model="searchQuery"
                            placeholder="Cari nama, jabatan..."
                            class="w-full text-xs pl-9 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-slate-900/10 focus:border-slate-400 focus:bg-white transition"
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                    </div>
                </div>

                <!-- Table Content -->
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50/80 text-slate-500 text-[11px] font-bold uppercase tracking-wider border-b border-slate-200/80">
                            <tr>
                                <th class="px-4 py-2.5 w-14 text-center">Rank</th>
                                <th class="px-4 py-2.5">Karyawan</th>
                                <th class="px-4 py-2.5">Cabang / Divisi</th>
                                <th class="px-4 py-2.5 text-center">Kehadiran</th>
                                <th class="px-4 py-2.5 text-center">Jam Kerja</th>
                                <th class="px-4 py-2.5 text-center">Kedisiplinan</th>
                                <th class="px-4 py-2.5 text-center">Skor</th>
                                <th class="px-4 py-2.5 text-center">Reward</th>
                                <th class="px-4 py-2.5 text-center w-20">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-medium">
                            <tr
                                v-for="emp in filteredLeaderboard"
                                :key="emp.id"
                                :class="[
                                    'hover:bg-slate-50/80 transition',
                                    emp.rank === 1 ? 'bg-amber-50/30 font-bold' : '',
                                    emp.rank === 2 ? 'bg-slate-50/50' : '',
                                    emp.rank === 3 ? 'bg-orange-50/20' : ''
                                ]"
                            >
                                <!-- Rank -->
                                <td class="px-5 py-4 text-center">
                                    <span v-if="emp.rank === 1" class="text-xl" title="Juara 1">🥇</span>
                                    <span v-else-if="emp.rank === 2" class="text-xl" title="Juara 2">🥈</span>
                                    <span v-else-if="emp.rank === 3" class="text-xl" title="Juara 3">🥉</span>
                                    <span v-else-if="emp.rank && emp.rank !== '-'" class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-slate-100 text-slate-700 font-bold text-xs">
                                        #{{ emp.rank }}
                                    </span>
                                    <span v-else class="text-slate-400 font-bold text-xs">
                                        -
                                    </span>
                                </td>

                                <!-- Karyawan -->
                                <td class="px-5 py-4">
                                    <div class="flex items-center gap-3">
                                        <img
                                            v-if="emp.photo"
                                            :src="getPhotoUrl(emp.photo)"
                                            :alt="emp.name"
                                            class="w-10 h-10 rounded-full object-cover shrink-0 border border-slate-200"
                                        />
                                        <div
                                            v-else
                                            class="w-10 h-10 rounded-full bg-slate-200 flex items-center justify-center text-slate-700 font-bold text-sm shrink-0"
                                        >
                                            {{ getInitials(emp.name) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-slate-900 font-bold truncate">{{ emp.name }}</div>
                                            <div class="text-slate-500 text-[11px] truncate">{{ emp.position }}</div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Cabang / Divisi -->
                                <td class="px-5 py-4">
                                    <div class="font-bold text-slate-800">🏢 {{ emp.branch }}</div>
                                    <span
                                        v-if="emp.is_maintenance"
                                        class="inline-block px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold mt-0.5"
                                    >
                                        Maintenance
                                    </span>
                                </td>

                                <!-- Kehadiran -->
                                <td class="px-5 py-4 text-center">
                                    <div class="text-slate-900 font-bold">{{ emp.presents }} / {{ emp.target_days }} hari</div>
                                    <div class="w-24 bg-slate-200 h-1.5 rounded-full mx-auto mt-1.5 overflow-hidden">
                                        <div
                                            class="bg-emerald-500 h-full rounded-full transition-all duration-300"
                                            :style="{ width: Math.min(100, Math.round((emp.presents / Math.max(1, emp.target_days)) * 100)) + '%' }"
                                        ></div>
                                    </div>
                                    <div v-if="emp.extra_off_day_presents > 0" class="text-[10px] text-amber-700 font-bold mt-1">
                                        ⭐ +{{ emp.extra_off_day_presents }}x Hadir Hari Libur
                                    </div>
                                </td>

                                <!-- Jam Kerja (Masuk / Pulang) -->
                                <td class="px-5 py-4 text-center">
                                    <div v-if="emp.presents === 0" class="text-slate-400 text-[11px] italic">
                                        -
                                    </div>
                                    <div v-else class="inline-flex flex-col items-center gap-1">
                                        <div class="text-[10px] font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded-md truncate max-w-[190px]" :title="emp.shift_name">
                                            🕒 {{ emp.shift_name }}
                                        </div>
                                        <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200/60 shadow-2xs whitespace-nowrap">
                                            <svg class="w-3.5 h-3.5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                                            </svg>
                                            <span>Masuk: {{ emp.avg_clock_in_formatted || '-' }}</span>
                                        </div>
                                        <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-blue-50 text-blue-700 text-[11px] font-bold border border-blue-200/60 shadow-2xs whitespace-nowrap">
                                            <svg class="w-3.5 h-3.5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                            </svg>
                                            <span>Pulang: {{ emp.avg_clock_out_formatted || '-' }}</span>
                                        </div>
                                        <div v-if="emp.punctuality_label && emp.punctuality_label !== '-'" class="text-[10px] font-bold px-2 py-0.5 rounded-full" :class="emp.avg_early_minutes > 0 ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' : (emp.avg_early_minutes === 0 ? 'bg-slate-100 text-slate-700 border border-slate-200' : 'bg-amber-100 text-amber-800 border border-amber-300')">
                                            ⚡ {{ emp.punctuality_label }}
                                        </div>
                                    </div>
                                </td>

                                <!-- Kedisiplinan -->
                                <td class="px-5 py-4 text-center">
                                    <div v-if="emp.presents === 0" class="text-slate-400 text-[11px] italic">
                                        Belum Ada Presensi
                                    </div>
                                    <div v-else class="space-y-0.5 text-[11px]">
                                        <div v-if="emp.lates > 0" class="text-amber-700 font-semibold">
                                            ⚠️ Telat: {{ emp.lates }}x ({{ emp.late_minutes }}m)
                                        </div>
                                        <div v-if="(emp.missing_outs || 0) > 0" class="text-purple-700 font-semibold">
                                            🔔 No-Out: {{ emp.missing_outs }}x
                                        </div>
                                        <div v-if="(emp.early_leaves || 0) > 0" class="text-orange-700 font-semibold">
                                            🏃 Pulang Cepat: {{ emp.early_leaves }}x
                                        </div>
                                        <div v-if="(emp.permits || 0) > 0" class="text-sky-700 font-semibold">
                                            📝 Izin: {{ emp.permits }} hari
                                        </div>
                                        <div v-if="(emp.sick_no_cert || 0) > 0" class="text-orange-700 font-semibold">
                                            🩺 Sakit Tanpa Surat: {{ emp.sick_no_cert }} hari
                                        </div>
                                        <div v-if="emp.alphas > 0" class="text-rose-600 font-bold">
                                            ✕ Alpha: {{ emp.alphas }} hari
                                        </div>
                                        <div
                                            v-if="emp.lates === 0 && (emp.missing_outs || 0) === 0 && (emp.early_leaves || 0) === 0 && (emp.permits || 0) === 0 && (emp.sick_no_cert || 0) === 0 && emp.alphas === 0"
                                            class="text-emerald-600 font-semibold"
                                        >
                                            ✓ Sempurna (Nihil Pelanggaran)
                                        </div>
                                        <div v-if="(emp.sick_with_cert || 0) > 0" class="text-[10px] text-slate-500">
                                            🏥 Sakit Surat: {{ emp.sick_with_cert }}h (0 penalti)
                                        </div>
                                    </div>
                                </td>

                                <!-- Skor Akhir -->
                                <td class="px-5 py-4 text-center">
                                    <span
                                        :class="[
                                            'px-3 py-1 rounded-full font-black text-xs inline-block shadow-sm',
                                            emp.score >= 80 ? 'bg-emerald-100 text-emerald-800 border border-emerald-300' :
                                            emp.score >= 50 ? 'bg-amber-100 text-amber-800 border border-amber-300' :
                                            emp.score > 0 ? 'bg-rose-100 text-rose-800 border border-rose-300' :
                                            'bg-slate-100 text-slate-500 border border-slate-200'
                                        ]"
                                    >
                                        {{ emp.score }}
                                    </span>
                                </td>

                                <!-- Status Reward -->
                                <td class="px-5 py-4 text-center">
                                    <div v-if="emp.reward_amount > 0">
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full bg-emerald-600 text-white text-[11px] font-black shadow-sm">
                                            <span>💵</span>
                                            <span>Rp {{ formatRupiah(emp.reward_amount) }}</span>
                                        </span>
                                        <div v-if="emp.reward_title" class="text-[10px] text-emerald-800 font-bold mt-0.5">
                                            {{ emp.reward_title }}
                                        </div>
                                    </div>
                                    <span v-else-if="emp.is_branch_winner" class="text-amber-700 font-bold text-[11px]">
                                        Nominasi Cabang
                                    </span>
                                    <span v-else-if="emp.is_maintenance_winner" class="text-orange-700 font-bold text-[11px]">
                                        Top Maintenance
                                    </span>
                                    <span v-else class="text-slate-400 text-[11px]">
                                        -
                                    </span>
                                </td>

                                <!-- Aksi -->
                                <td class="px-5 py-4 text-center">
                                    <button
                                        type="button"
                                        @click="openDetail(emp)"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition"
                                        title="Rincian Skor & Log Presensi"
                                    >
                                        <span>👁️ Detail</span>
                                    </button>
                                </td>
                            </tr>

                            <tr v-if="filteredLeaderboard.length === 0">
                                <td colspan="9" class="text-center py-12 text-slate-400">
                                    Tidak ada data karyawan yang cocok dengan filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 7. MODAL DETAIL LOG PRESENSI KARYAWAN                     -->
            <!-- ========================================================= -->
            <div
                v-if="showDetailModal"
                class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4"
                @click.self="showDetailModal = false"
            >
                <div class="bg-white rounded-3xl max-w-2xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden animate-fade-in-up">
                    <!-- Modal Header -->
                    <div class="p-5 sm:p-6 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                        <div class="flex items-center gap-3.5">
                            <div class="w-12 h-12 rounded-full bg-emerald-100 border-2 border-emerald-400 flex items-center justify-center font-bold text-emerald-800 text-lg">
                                {{ getInitials(detailEmployee?.name) }}
                            </div>
                            <div>
                                <h3 class="text-base sm:text-lg font-black text-slate-900">{{ detailEmployee?.name }}</h3>
                                <p class="text-xs text-slate-500 font-medium">
                                    {{ detailEmployee?.position }} • 🏢 {{ detailEmployee?.branch }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="showDetailModal = false"
                            class="text-slate-400 hover:text-slate-700 p-2 rounded-xl hover:bg-slate-200/60 transition"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="p-5 sm:p-6 overflow-y-auto space-y-5">
                        <!-- Score Breakdown Box -->
                        <div class="bg-slate-50 rounded-2xl p-4 border border-slate-200 space-y-3">
                            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-3 text-center">
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Kehadiran</div>
                                    <div class="text-sm font-black text-slate-900 mt-0.5">
                                        {{ detailEmployee?.presents }} / {{ detailEmployee?.target_days }} hari
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Jam Masuk (Avg)</div>
                                    <div class="text-sm font-black text-emerald-700 mt-0.5">
                                        {{ detailEmployee?.avg_clock_in_formatted || '-' }}
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Jam Pulang (Avg)</div>
                                    <div class="text-sm font-black text-blue-700 mt-0.5">
                                        {{ detailEmployee?.avg_clock_out_formatted || '-' }}
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Keterlambatan</div>
                                    <div class="text-sm font-black text-amber-700 mt-0.5">
                                        {{ detailEmployee?.lates }}x ({{ detailEmployee?.late_minutes }}m)
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Alpha</div>
                                    <div class="text-sm font-black text-rose-600 mt-0.5">
                                        {{ detailEmployee?.alphas }} hari
                                    </div>
                                </div>
                                <div>
                                    <div class="text-[11px] text-slate-500 font-medium">Skor Akhir</div>
                                    <div class="text-base font-black text-emerald-700 mt-0.5">
                                        {{ detailEmployee?.score }}
                                    </div>
                                </div>
                            </div>

                            <!-- Rincian Faktor Tambahan (Poin Ketepatan Waktu, No-Out, Pulang Cepat, Izin, Sakit, Bonus Libur) -->
                            <div
                                v-if="(detailEmployee?.punctuality_score || 0) > 0 || (detailEmployee?.missing_outs || 0) > 0 || (detailEmployee?.early_leaves || 0) > 0 || (detailEmployee?.permits || 0) > 0 || (detailEmployee?.sick_no_cert || 0) > 0 || (detailEmployee?.sick_with_cert || 0) > 0 || (detailEmployee?.leaves || 0) > 0 || (detailEmployee?.extra_off_day_presents || 0) > 0"
                                class="pt-2.5 border-t border-slate-200/80 flex flex-wrap items-center justify-center gap-1.5 text-[11px]"
                            >
                                <span v-if="(detailEmployee?.punctuality_score || 0) > 0" class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold border border-emerald-300">
                                    ⚡ Poin Disiplin Shift: +{{ Number(detailEmployee.punctuality_score).toFixed(2) }}
                                </span>
                                <span v-if="(detailEmployee?.extra_off_day_presents || 0) > 0" class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900 font-bold border border-amber-300">
                                    ⭐ Hadir Libur: {{ detailEmployee.extra_off_day_presents }}x (+{{ (Math.min(5, detailEmployee.extra_off_day_presents * 0.5)).toFixed(1) }})
                                </span>
                                <span v-if="(detailEmployee?.missing_outs || 0) > 0" class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 font-bold border border-purple-200">
                                    🔔 No-Out: {{ detailEmployee.missing_outs }}x (-{{ (detailEmployee.missing_outs * 1.5).toFixed(1) }})
                                </span>
                                <span v-if="(detailEmployee?.early_leaves || 0) > 0" class="px-2 py-0.5 rounded-full bg-orange-100 text-orange-800 font-bold border border-orange-200">
                                    🏃 Pulang Cepat: {{ detailEmployee.early_leaves }}x (-{{ (detailEmployee.early_leaves * 1.5).toFixed(1) }})
                                </span>
                                <span v-if="(detailEmployee?.permits || 0) > 0" class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold border border-sky-200">
                                    📝 Izin: {{ detailEmployee.permits }}h (-{{ (detailEmployee.permits * 2.5).toFixed(1) }})
                                </span>
                                <span v-if="(detailEmployee?.sick_no_cert || 0) > 0" class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold border border-rose-200">
                                    🩺 Sakit Tanpa Surat: {{ detailEmployee.sick_no_cert }}h (-{{ (detailEmployee.sick_no_cert * 2.5).toFixed(1) }})
                                </span>
                                <span v-if="(detailEmployee?.sick_with_cert || 0) > 0" class="px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 font-bold border border-teal-200">
                                    🏥 Sakit Surat Dokter: {{ detailEmployee.sick_with_cert }}h (0 penalti)
                                </span>
                                <span v-if="(detailEmployee?.leaves || 0) > 0" class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-bold">
                                    🌴 Cuti: {{ detailEmployee.leaves }}h (0 penalti)
                                </span>
                            </div>
                        </div>

                        <!-- Riwayat Tanggal Kehadiran -->
                        <div>
                            <h4 class="text-xs font-black uppercase text-slate-400 tracking-wider mb-2.5">
                                Log Kehadiran Periode Ini ({{ monthNames[selectedMonth - 1] }} {{ selectedYear }})
                            </h4>

                            <div v-if="loadingDetail" class="text-center py-8 text-slate-400 text-xs">
                                Memuat riwayat presensi...
                            </div>
                            <div v-else-if="employeeHistory.length === 0" class="text-center py-8 text-slate-400 text-xs bg-slate-50 rounded-xl">
                                Belum ada data absensi tercatat pada bulan ini.
                            </div>
                            <div v-else class="space-y-2 max-h-64 overflow-y-auto pr-1">
                                <div
                                    v-for="(hist, hIdx) in employeeHistory"
                                    :key="hIdx"
                                    class="p-3 bg-white border border-slate-100 rounded-xl flex items-center justify-between gap-2 text-xs hover:border-slate-200 transition"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2 flex-wrap">
                                            <span class="font-bold text-slate-800">{{ hist.formatted_date || hist.date }}</span>
                                            <span v-if="hist.shift" class="text-[10px] font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                                                🕒 {{ hist.shift.name }} ({{ hist.shift.formatted_time || (hist.shift.start_time + ' - ' + hist.shift.end_time) }})
                                            </span>
                                            <span v-if="hist.is_dinas_luar" class="text-[10px] font-bold px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200/70">
                                                🧭 {{ hist.attendance_type === 'lembur' ? 'Lembur' : 'Tugas Luar' }}
                                            </span>
                                        </div>
                                        <div v-if="hist.record_type !== 'absence'" class="text-slate-500 text-[11px] mt-1 flex items-center gap-2 flex-wrap">
                                            <span class="inline-flex items-center gap-1 text-emerald-700 font-semibold">
                                                <span>Masuk:</span>
                                                <strong class="text-slate-800">{{ hist.formatted_clock_in || formatTime(hist.clock_in) }}</strong>
                                            </span>
                                            <span class="text-slate-300">•</span>
                                            <span class="inline-flex items-center gap-1 text-blue-700 font-semibold">
                                                <span>Pulang:</span>
                                                <strong class="text-slate-800">{{ hist.formatted_clock_out || formatTime(hist.clock_out) }}</strong>
                                            </span>
                                            <span
                                                v-if="hist.punctuality_label"
                                                :class="[
                                                    'text-[10px] font-bold px-1.5 py-0.5 rounded border ml-1',
                                                    hist.is_late
                                                        ? 'text-amber-800 bg-amber-50 border-amber-200/80'
                                                        : hist.is_dinas_luar
                                                            ? 'text-indigo-800 bg-indigo-50 border-indigo-200/80'
                                                            : 'text-emerald-800 bg-emerald-50 border-emerald-200/60'
                                                ]"
                                            >
                                                ⚡ {{ hist.punctuality_label }}
                                            </span>
                                        </div>
                                        <div v-if="hist.record_type !== 'absence' && hist.notes" class="text-slate-500 text-[10.5px] mt-0.5 truncate" :title="hist.notes">
                                            {{ hist.notes }}
                                        </div>
                                        <div v-if="hist.record_type === 'absence'" class="text-slate-500 text-[11px] mt-1">
                                            <span>{{ hist.notes || hist.punctuality_label }}</span>
                                        </div>
                                    </div>
                                    <div class="text-right flex flex-col items-end gap-1 shrink-0">
                                        <span
                                            v-if="hist.record_type === 'absence' && hist.status === 'alpha'"
                                            class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]"
                                        >
                                            Alpha (-5.0)
                                        </span>
                                        <span
                                            v-else-if="hist.record_type === 'absence' && hist.status === 'permit'"
                                            class="px-2 py-0.5 rounded-full bg-sky-100 text-sky-800 font-bold text-[10px]"
                                        >
                                            Izin (-2.5)
                                        </span>
                                        <span
                                            v-else-if="hist.record_type === 'absence' && hist.status === 'sick_no_cert'"
                                            class="px-2 py-0.5 rounded-full bg-orange-100 text-orange-800 font-bold text-[10px]"
                                        >
                                            Sakit Tanpa Surat (-2.5)
                                        </span>
                                        <span
                                            v-else-if="hist.record_type === 'absence' && hist.status === 'sick'"
                                            class="px-2 py-0.5 rounded-full bg-teal-100 text-teal-800 font-bold text-[10px]"
                                        >
                                            Sakit (Surat Dokter)
                                        </span>
                                        <span
                                            v-else-if="hist.record_type === 'absence' && hist.status === 'leave'"
                                            class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 font-bold text-[10px]"
                                        >
                                            Cuti Resmi
                                        </span>
                                        <span
                                            v-else-if="hist.is_late"
                                            class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]"
                                        >
                                            Telat {{ hist.late_minutes }}m
                                        </span>
                                        <span
                                            v-else-if="hist.is_dinas_luar"
                                            class="px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-800 font-bold text-[10px]"
                                        >
                                            {{ hist.attendance_type === 'lembur' ? 'Lembur' : 'Tugas Luar' }}
                                        </span>
                                        <span
                                            v-else-if="hist.clock_in"
                                            class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px]"
                                        >
                                            {{ hist.is_dispensated ? 'Dispensasi' : 'Tepat Waktu' }}
                                        </span>
                                        <span
                                            v-else
                                            class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 font-bold text-[10px]"
                                        >
                                            Alpha
                                        </span>

                                        <span
                                            v-if="hist.is_missing_out"
                                            class="px-2 py-0.5 rounded-full bg-purple-100 text-purple-800 font-bold text-[10px]"
                                        >
                                            No-Out (-1.5)
                                        </span>
                                        <span
                                            v-if="hist.is_early_leave"
                                            class="px-2 py-0.5 rounded-full bg-orange-100 text-orange-800 font-bold text-[10px]"
                                        >
                                            Pulang Cepat {{ hist.early_leave_minutes > 0 ? hist.early_leave_minutes + 'm' : '' }}
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="p-4 bg-slate-50 border-t border-slate-100 text-right">
                        <button
                            type="button"
                            @click="showDetailModal = false"
                            class="px-5 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 font-bold text-xs rounded-xl transition"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>

            <!-- ========================================================= -->
            <!-- 8. MODAL CETAK / PENGUMUMAN JUARA (PRINT-READY)          -->
            <!-- ========================================================= -->
            <div
                v-if="showPrintModal"
                class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 print:p-0 print:bg-white"
                @click.self="showPrintModal = false"
            >
                <div class="bg-white rounded-3xl max-w-3xl w-full p-6 sm:p-8 shadow-2xl print:shadow-none print:border-none print:w-full space-y-6">
                    <!-- Print Top Bar -->
                    <div class="flex items-center justify-between pb-4 border-b border-slate-200 print:hidden">
                        <span class="text-sm font-bold text-slate-700">Pratinjau Pengumuman Juara Absensi</span>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="printWindow"
                                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-xl transition flex items-center gap-1.5 shadow"
                            >
                                <span>🖨️</span>
                                <span>Cetak Sekarang</span>
                            </button>
                            <button
                                type="button"
                                @click="showPrintModal = false"
                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition"
                            >
                                Tutup
                            </button>
                        </div>
                    </div>

                    <!-- Certificate / Official Poster Content -->
                    <div class="border-4 border-double border-amber-300 p-6 sm:p-8 rounded-2xl bg-gradient-to-b from-amber-50/30 to-white text-center space-y-6">
                        <div>
                            <span class="text-xs font-black tracking-widest uppercase text-amber-700">
                                PENGUMUMAN RESMI PERUSAHAAN
                            </span>
                            <h2 class="text-2xl sm:text-3xl font-black text-slate-900 mt-1">
                                KARYAWAN ABSEN TERBAIK
                            </h2>
                            <p class="text-xs sm:text-sm font-bold text-amber-800 tracking-wide mt-0.5">
                                {{ printScopeSubtitle }}
                            </p>
                            <p class="text-sm text-slate-600 font-medium mt-1">
                                Periode: <strong>{{ monthNames[selectedMonth - 1] }} {{ selectedYear }}</strong>
                            </p>
                        </div>

                        <!-- Top 3 Winners in Print (Per Cabang - Semua Cabang) -->
                        <div v-if="isAllBranchesView && branchPodiums.length > 0" class="space-y-4 pt-2 text-left max-h-[55vh] overflow-y-auto print:max-h-none print:overflow-visible">
                            <div
                                v-for="group in branchPodiums"
                                :key="group.area_id"
                                class="border border-amber-200/80 rounded-xl p-3 bg-white/90 space-y-2"
                            >
                                <div class="text-xs font-black text-slate-900 uppercase tracking-wide flex items-center justify-between border-b border-slate-100 pb-1.5">
                                    <span>🏢 Cabang {{ group.branch_name }}</span>
                                    <span class="text-[10px] font-semibold text-slate-500">{{ group.podium?.length || 0 }} Juara</span>
                                </div>
                                <div v-if="group.podium && group.podium.length > 0" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-center">
                                    <div
                                        v-for="(w, wIdx) in group.podium"
                                        :key="w.id"
                                        class="border border-slate-200 bg-slate-50/70 p-2.5 rounded-lg space-y-1"
                                    >
                                        <div class="text-sm">{{ wIdx === 0 ? '🥇' : (wIdx === 1 ? '🥈' : '🥉') }}</div>
                                        <div class="text-[10px] font-black text-amber-800 uppercase">Juara #{{ w.rank }}</div>
                                        <div class="font-black text-xs text-slate-900 truncate">{{ w.name }}</div>
                                        <div class="text-[10px] text-slate-500 truncate">{{ w.position }}</div>
                                        <div class="text-[11px] font-black text-emerald-700">Rp {{ formatRupiah(w.reward_amount || 0) }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Top 3 Winners in Print (Standard) -->
                        <div v-else-if="podium && podium.length > 0" :class="['grid gap-4 pt-2', podium.length === 1 ? 'grid-cols-1 max-w-sm mx-auto' : (podium.length === 2 ? 'grid-cols-2 max-w-xl mx-auto' : 'grid-cols-3')]">
                            <!-- Juara 1 -->
                            <div v-if="podium[0]" class="border-2 border-amber-400 bg-amber-50/50 p-4 rounded-xl space-y-2">
                                <span class="text-2xl">🥇</span>
                                <div class="text-xs font-black text-amber-800">{{ podium[0]?.reward_title ? podium[0]?.reward_title.toUpperCase() : 'JUARA 1' }}</div>
                                <div class="font-black text-sm text-slate-900 truncate">{{ podium[0]?.name || '-' }}</div>
                                <div class="text-[11px] text-slate-500 truncate">{{ podium[0]?.position || '-' }}</div>
                                <div class="text-xs font-black text-emerald-700">Rp {{ formatRupiah(podium[0]?.reward_amount || 0) }}</div>
                                <div class="pt-1.5 border-t border-amber-200/60 flex items-center justify-between text-[10px] text-slate-600 font-medium">
                                    <span>Masuk: <strong class="text-slate-900">{{ podium[0]?.avg_clock_in_formatted || '-' }}</strong></span>
                                    <span>Pulang: <strong class="text-slate-900">{{ podium[0]?.avg_clock_out_formatted || '-' }}</strong></span>
                                </div>
                            </div>
                            <!-- Juara 2 -->
                            <div v-if="podium[1]" class="border-2 border-slate-300 bg-slate-50 p-4 rounded-xl space-y-2">
                                <span class="text-2xl">🥈</span>
                                <div class="text-xs font-black text-slate-800">{{ podium[1]?.reward_title ? podium[1]?.reward_title.toUpperCase() : 'JUARA 2' }}</div>
                                <div class="font-black text-sm text-slate-900 truncate">{{ podium[1]?.name || '-' }}</div>
                                <div class="text-[11px] text-slate-500 truncate">{{ podium[1]?.position || '-' }}</div>
                                <div class="text-xs font-black text-emerald-700">Rp {{ formatRupiah(podium[1]?.reward_amount || 0) }}</div>
                                <div class="pt-1.5 border-t border-slate-200 flex items-center justify-between text-[10px] text-slate-600 font-medium">
                                    <span>Masuk: <strong class="text-slate-900">{{ podium[1]?.avg_clock_in_formatted || '-' }}</strong></span>
                                    <span>Pulang: <strong class="text-slate-900">{{ podium[1]?.avg_clock_out_formatted || '-' }}</strong></span>
                                </div>
                            </div>
                            <!-- Juara 3 -->
                            <div v-if="podium[2]" class="border-2 border-amber-500/60 bg-orange-50/30 p-4 rounded-xl space-y-2">
                                <span class="text-2xl">🥉</span>
                                <div class="text-xs font-black text-amber-900">{{ podium[2]?.reward_title ? podium[2]?.reward_title.toUpperCase() : 'JUARA 3' }}</div>
                                <div class="font-black text-sm text-slate-900 truncate">{{ podium[2]?.name || '-' }}</div>
                                <div class="text-[11px] text-slate-500 truncate">{{ podium[2]?.position || '-' }}</div>
                                <div class="text-xs font-black text-emerald-700">Rp {{ formatRupiah(podium[2]?.reward_amount || 0) }}</div>
                                <div class="pt-1.5 border-t border-amber-200/60 flex items-center justify-between text-[10px] text-slate-600 font-medium">
                                    <span>Masuk: <strong class="text-slate-900">{{ podium[2]?.avg_clock_in_formatted || '-' }}</strong></span>
                                    <span>Pulang: <strong class="text-slate-900">{{ podium[2]?.avg_clock_out_formatted || '-' }}</strong></span>
                                </div>
                            </div>
                        </div>

                        <div v-else class="py-8 text-center text-slate-500">
                            <div class="text-3xl mb-2">📋</div>
                            <div class="font-bold text-sm text-slate-700">Belum Ada Juara yang Berkualifikasi</div>
                            <p class="text-xs text-slate-400 mt-1">Belum ada karyawan yang memiliki catatan presensi masuk terverifikasi pada periode {{ monthNames[selectedMonth - 1] }} {{ selectedYear }}.</p>
                        </div>

                        <p class="text-xs text-slate-500 italic max-w-lg mx-auto pt-2">
                            Selamat kepada para pemenang atas dedikasi kedisiplinan dan ketepatan waktu. Terus tingkatkan performa kerja dan jadilah teladan bagi seluruh rekan kerja.
                        </p>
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
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import Swal from 'sweetalert2';
import { usePermission } from '@/Composables/usePermission';

const { can, hasRole } = usePermission();
const page = usePage();

const props = defineProps({
    filters: {
        type: Object,
        default: () => ({}),
    },
    kpi: {
        type: Object,
        default: () => ({
            total_employees: 0,
            avg_score: 0,
            perfect_score_count: 0,
            total_lates: 0,
            total_alphas: 0,
        }),
    },
    podium: {
        type: Array,
        default: () => [],
    },
    branchPodiums: {
        type: Array,
        default: () => [],
    },
    leaderboard: {
        type: Array,
        default: () => [],
    },
    areas: {
        type: Array,
        default: () => [],
    },
    positions: {
        type: Array,
        default: () => [],
    },
    rewardsConfig: {
        type: Object,
        default: () => ({
            global_enabled: true,
            branch_enabled: true,
            maintenance_enabled: true,
            global: { 1: 200000, 2: 150000, 3: 100000 },
            branch: { 1: 200000, 2: 150000, 3: 100000 },
            maintenance: { 1: 200000, 2: 150000, 3: 100000 },
        }),
    },
});

// Month & Year state
const now = new Date();
const selectedMonth = ref(Number(props.filters.month) || (now.getMonth() + 1));
const selectedYear = ref(Number(props.filters.year) || now.getFullYear());
const currentScope = ref(props.filters.scope || 'global');
const selectedAreaId = ref(props.filters.area_id ? Number(props.filters.area_id) : null);

const bestDrawerFiltersCount = computed(() => {
    let count = 0;
    const cur = new Date();
    if (Number(selectedMonth.value) !== (cur.getMonth() + 1) || Number(selectedYear.value) !== cur.getFullYear()) count++;
    if (currentScope.value === 'branch' && selectedAreaId.value) count++;
    return count;
});

const resetBestFilters = () => {
    const cur = new Date();
    selectedMonth.value = cur.getMonth() + 1;
    selectedYear.value = cur.getFullYear();
    selectedAreaId.value = null;
    applyFilters();
};

watch(
    () => props.filters,
    (newFilters) => {
        if (!newFilters) return;
        if (newFilters.month) selectedMonth.value = Number(newFilters.month);
        if (newFilters.year) selectedYear.value = Number(newFilters.year);
        if (newFilters.scope) currentScope.value = newFilters.scope;
        selectedAreaId.value = newFilters.area_id ? Number(newFilters.area_id) : null;
    },
    { deep: true }
);

const getPhotoUrl = (photo) => {
    if (!photo) return '';
    const str = String(photo).trim();
    if (str.startsWith('http://') || str.startsWith('https://') || str.startsWith('/')) {
        return str;
    }
    return '/storage/' + str;
};

const currentScopeLabel = computed(() => {
    if (currentScope.value === 'maintenance') return 'Maintenance (All)';
    if (currentScope.value === 'branch') return 'Per Cabang';
    return 'Global';
});

const currentScopeShortLabel = computed(() => {
    if (currentScope.value === 'maintenance') return 'Maintenance (All)';
    if (currentScope.value === 'branch') return 'Cabang';
    return 'Global';
});

const currentRewards = computed(() => {
    if (currentScope.value === 'maintenance') {
        return props.rewardsConfig.maintenance || { 1: 200000, 2: 150000, 3: 100000 };
    }
    if (currentScope.value === 'branch') {
        return props.rewardsConfig.branch || { 1: 200000, 2: 150000, 3: 100000 };
    }
    return props.rewardsConfig.global || { 1: 200000, 2: 150000, 3: 100000 };
});

const printScopeSubtitle = computed(() => {
    if (currentScope.value === 'maintenance') return 'KATEGORI KHUSUS DIVISI MAINTENANCE (ALL CABANG)';
    if (currentScope.value === 'branch') {
        const area = props.areas.find(a => Number(a.id) === Number(selectedAreaId.value));
        return area ? `TINGKAT CABANG: ${area.name.toUpperCase()}` : 'TINGKAT PER CABANG';
    }
    return 'TINGKAT GLOBAL PERUSAHAAN';
});


const monthNames = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
];

const yearOptions = computed(() => {
    const curYear = new Date().getFullYear();
    return [curYear - 2, curYear - 1, curYear, curYear + 1, curYear + 2];
});

const showFormulaInfo = ref(false);
const searchQuery = ref('');

// Modals
const showDetailModal = ref(false);
const detailEmployee = ref(null);
const loadingDetail = ref(false);
const employeeHistory = ref([]);
const showPrintModal = ref(false);

const applyFilters = () => {
    router.get(
        '/absen-terbaik',
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            scope: currentScope.value,
            area_id: selectedAreaId.value,
        },
        { preserveState: true, replace: true }
    );
};

const isAllBranchesView = computed(() => {
    return currentScope.value === 'branch' && !selectedAreaId.value;
});

const selectBranch = (areaId) => {
    selectedAreaId.value = areaId ? Number(areaId) : null;
    applyFilters();
};

const setScope = (scope) => {
    currentScope.value = scope;
    if (scope === 'global' || scope === 'maintenance') {
        selectedAreaId.value = null;
    }
    applyFilters();
};

const filteredLeaderboard = computed(() => {
    if (!searchQuery.value) return props.leaderboard;
    const q = searchQuery.value.toLowerCase();
    return props.leaderboard.filter(
        (emp) =>
            emp.name.toLowerCase().includes(q) ||
            (emp.position && emp.position.toLowerCase().includes(q)) ||
            (emp.branch && emp.branch.toLowerCase().includes(q))
    );
});

const getInitials = (name) => {
    if (!name) return 'A';
    return name
        .split(' ')
        .map((n) => n[0])
        .slice(0, 2)
        .join('')
        .toUpperCase();
};

const formatRupiah = (val) => {
    if (!val) return '0';
    return Number(val).toLocaleString('id-ID');
};

const formatTime = (val) => {
    if (!val) return '-';
    const str = String(val).trim();
    if (str.includes(' ') || str.includes('T')) {
        const parts = str.split(/[ T]/);
        return parts[1] ? parts[1].substring(0, 5) + ' WIB' : str;
    }
    return str.substring(0, 5) + ' WIB';
};

const openDetail = async (emp) => {
    detailEmployee.value = emp;
    showDetailModal.value = true;
    loadingDetail.value = true;
    employeeHistory.value = [];

    try {
        const res = await fetch(`/absen-terbaik/employee-detail/${emp.id}?month=${selectedMonth.value}&year=${selectedYear.value}`);
        const data = await res.json();
        employeeHistory.value = data.attendances || [];
    } catch (e) {
        console.error('Error fetching employee detail:', e);
    } finally {
        loadingDetail.value = false;
    }
};

const handlePrintClick = () => {
    if (!props.podium || props.podium.length === 0) {
        Swal.fire({
            icon: 'info',
            title: 'Belum Ada Juara',
            text: `Belum ada nominasi juara pada periode ${monthNames[selectedMonth.value - 1]} ${selectedYear.value} untuk dicetak karena belum ada data presensi terverifikasi.`,
            confirmButtonColor: '#2563eb',
        });
        return;
    }
    showPrintModal.value = true;
};

const syncToPayroll = async () => {
    if (!props.filters?.is_month_completed) {
        Swal.fire({
            icon: 'warning',
            title: 'Periode Belum Berakhir',
            text: `Reward Absen Terbaik untuk periode ${monthNames[selectedMonth.value - 1]} ${selectedYear.value} baru dapat disinkronkan ke payroll setelah 1 bulan penuh selesai (akhir bulan).`,
            confirmButtonColor: '#2563eb',
        });
        return;
    }

    if (!props.podium || props.podium.length === 0) {
        Swal.fire({
            icon: 'info',
            title: 'Belum Ada Pemenang',
            text: 'Tidak ada data juara dengan presensi valid untuk disinkronkan ke payroll pada periode ini.',
            confirmButtonColor: '#2563eb',
        });
        return;
    }

    const monthName = monthNames[selectedMonth.value - 1];
    const winnerSummaryText = isAllBranchesView.value && props.branchPodiums.length > 0
        ? `${props.podium.length} pemenang dari ${props.branchPodiums.length} cabang`
        : `${props.podium.length} pemenang`;
    const confirmResult = await Swal.fire({
        title: 'Sinkron ke Payroll?',
        text: `Sinkronkan seluruh reward juara (${winnerSummaryText}) periode ${monthName} ${selectedYear.value} langsung ke modul Payroll?`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Sinkronkan!',
        cancelButtonText: 'Batal'
    });

    if (!confirmResult.isConfirmed) return;

    router.post(
        '/absen-terbaik/sync-payroll',
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            scope: currentScope.value,
            area_id: currentScope.value === 'branch' ? selectedAreaId.value : null,
        },
        {
            preserveScroll: true,
            onSuccess: (responsePage) => {
                const flash = responsePage?.props?.flash || page.props?.flash || {};
                if (flash.error) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Perhatian',
                        text: flash.error,
                        confirmButtonColor: '#2563eb',
                    });
                } else {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil!',
                        text: flash.success || 'Reward juara absensi berhasil disinkronkan ke modul Penggajian (Payroll).',
                        timer: 2500,
                        showConfirmButton: false,
                    });
                }
            },
            onError: () => {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal',
                    text: 'Terjadi kesalahan saat menyinkronkan reward ke Payroll.',
                    confirmButtonColor: '#dc2626',
                });
            },
        }
    );
};

const printWindow = () => {
    window.print();
};
</script>
