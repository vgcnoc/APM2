<template>
    <AppLayout title="Presensi & Absensi Karyawan">
        <div class="space-y-6 max-w-7xl mx-auto pb-12">
            <!-- 1. HEADER SECTION & REALTIME HUD -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 bg-white/80 backdrop-blur-md rounded-2xl border border-slate-200/80 p-5 shadow-2xs">
                <div>
                    <div class="flex items-center gap-2.5">
                        <span class="px-2.5 py-1 bg-blue-50 text-blue-600 rounded-lg text-[11px] font-bold tracking-wider uppercase border border-blue-100 flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                            Smart Attendance
                        </span>
                        <span class="text-xs text-slate-400">•</span>
                        <span class="text-xs font-semibold text-slate-600">{{ todayDateStr }}</span>
                    </div>
                    <h1 class="text-2xl font-black tracking-tight text-slate-900 mt-1">Presensi & Kehadiran Staf</h1>
                    <p class="text-xs text-slate-500 font-medium">Verifikasi presensi berbasis AI Face Guide, Geofencing GPS & Sinkronisasi Payroll.</p>
                </div>

                <!-- HUD Digital Clock & Switcher -->
                <div class="flex flex-wrap items-center gap-3">
                    <!-- Neon Digital Clock -->
                    <div class="bg-slate-900 text-white px-4 py-2 rounded-xl border border-slate-800 shadow-inner flex items-center gap-3">
                        <div class="text-right">
                            <div class="text-[10px] text-slate-400 font-bold uppercase tracking-widest leading-none">Waktu Server</div>
                            <div class="text-[11px] text-emerald-400 font-semibold leading-tight">WIB (GMT+7)</div>
                        </div>
                        <div class="h-6 w-px bg-slate-700"></div>
                        <div class="font-mono text-xl font-bold tracking-wider text-emerald-400">
                            {{ currentTimeStr || '--:--:--' }}
                        </div>
                    </div>

                    <!-- Switcher Karyawan untuk Admin -->
                    <div v-if="allEmployees && allEmployees.length > 1" class="relative">
                        <select
                            :value="currentEmployee?.id"
                            @change="switchEmployee($event.target.value)"
                            class="text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-xl px-3.5 py-2.5 pr-8 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 cursor-pointer shadow-2xs"
                        >
                            <option v-for="emp in allEmployees" :key="emp.id" :value="emp.id">
                                Staf: {{ emp.name }} ({{ emp.position || 'Staf' }})
                            </option>
                        </select>
                    </div>
                </div>
            </div>

            <!-- 2. MODERN TAB NAVIGATOR -->
            <div class="flex items-center gap-2 border-b border-slate-200/80 pb-3 overflow-x-auto">
                <button
                    v-if="can('attendance_tab_reguler')"
                    type="button"
                    @click="activeTab = 'self'"
                    :class="[
                        activeTab === 'self'
                            ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                            : 'bg-white text-slate-600 hover:text-slate-900 border border-slate-200/80 hover:bg-slate-50',
                        'px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shrink-0'
                    ]"
                >
                    <span>📸</span>
                    <span>Presensi Saya</span>
                </button>
                <button
                    v-if="can('attendances_tab_monitoring')"
                    type="button"
                    @click="activeTab = 'monitoring'"
                    :class="[
                        activeTab === 'monitoring'
                            ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                            : 'bg-white text-slate-600 hover:text-slate-900 border border-slate-200/80 hover:bg-slate-50',
                        'px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shrink-0'
                    ]"
                >
                    <span>⚡</span>
                    <span>Live Monitoring Hari Ini</span>
                    <span v-if="monitoring?.presentCount > 0" class="px-1.5 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-100 text-emerald-800">
                        {{ monitoring.presentCount }}
                    </span>
                </button>
                <button
                    v-if="can('attendances_tab_recap')"
                    type="button"
                    @click="activeTab = 'recap'"
                    :class="[
                        activeTab === 'recap'
                            ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                            : 'bg-white text-slate-600 hover:text-slate-900 border border-slate-200/80 hover:bg-slate-50',
                        'px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shrink-0'
                    ]"
                >
                    <span>📊</span>
                    <span>Rekap & Sinkronisasi Gaji</span>
                </button>
                <button
                    v-if="can('attendances_tab_geofence')"
                    type="button"
                    @click="activeTab = 'settings'"
                    :class="[
                        activeTab === 'settings'
                            ? 'bg-blue-600 text-white shadow-sm shadow-blue-500/20'
                            : 'bg-white text-slate-600 hover:text-slate-900 border border-slate-200/80 hover:bg-slate-50',
                        'px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shrink-0'
                    ]"
                >
                    <span>🗺️</span>
                    <span>Pengaturan Geofence Area</span>
                </button>

                <Link
                    v-if="can('attendances_btn_rules_link')"
                    href="/settings/attendance"
                    class="bg-white hover:bg-slate-50 text-slate-700 hover:text-slate-900 border border-slate-200/80 px-4 py-2 rounded-xl text-xs font-bold transition flex items-center gap-2 shrink-0 ml-auto"
                >
                    <span>⚙️</span>
                    <span>Aturan Potongan & Cron</span>
                </Link>
            </div>

            <!-- ============================================================== -->
            <!-- TAB 1: PRESENSI SAYA (SMART ATTENDANCE PORTAL)                -->
            <!-- ============================================================== -->
            <div v-if="activeTab === 'self'" class="space-y-5">
                <!-- BANNER NOTIFIKASI KHUSUS TIM KHUSUS -->
                <div v-if="isCurrentEmployeeSpecialTeam" class="bg-gradient-to-r from-purple-900 via-indigo-950 to-slate-900 rounded-2xl p-5 text-white shadow-md border border-purple-500/30 flex flex-col md:flex-row md:items-center justify-between gap-4">
                    <div class="flex items-start gap-3.5">
                        <div class="w-10 h-10 rounded-xl bg-purple-500/20 border border-purple-400/40 flex items-center justify-center text-xl shrink-0">
                            ⚡
                        </div>
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-xs font-bold uppercase tracking-wider text-purple-300">Penugasan Tim Khusus</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black bg-purple-500/30 text-purple-200 border border-purple-400/40">{{ currentEmployeeSpecialTeam?.name || 'TIM KHUSUS' }}</span>
                            </div>
                            <h3 class="text-base font-black text-white mt-0.5">Karyawan Ini Menggunakan Absensi Tim Khusus</h3>
                            <p class="text-xs text-purple-200/80 mt-1 max-w-2xl leading-relaxed">
                                Staf ini terdaftar dalam grup <strong>{{ currentEmployeeSpecialTeam?.name }}</strong> dengan sistem absensi operasional tanpa batasan radius kantor dan jam kerja <strong>{{ currentEmployeeSpecialTeam?.start_time?.slice(0, 5) }} - {{ currentEmployeeSpecialTeam?.end_time?.slice(0, 5) }} WIB</strong>.
                            </p>
                        </div>
                    </div>
                    <div class="shrink-0 flex items-center gap-2.5">
                        <Link
                            :href="`/absen-khusus?team_id=${currentEmployeeSpecialTeam?.id}&employee_id=${currentEmployee?.id}`"
                            class="px-4 py-2.5 bg-purple-600 hover:bg-purple-700 text-white rounded-xl text-xs font-bold shadow-md shadow-purple-500/30 transition flex items-center gap-2"
                        >
                            <span>⚡ Buka Absen Tim Khusus</span>
                        </Link>
                    </div>
                </div>

                <!-- 1. BANNER STATUS SHIFT DENGAN SMART SELECTOR -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-2xs">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="flex items-center gap-3.5">
                            <div
                                :class="[
                                    shiftToday ? 'bg-blue-50 text-blue-600 border-blue-200' : (todaySchedule?.status === 'off' ? 'bg-rose-50 text-rose-600 border-rose-200' : 'bg-amber-50 text-amber-600 border-amber-200'),
                                    'w-11 h-11 rounded-2xl border flex items-center justify-center shrink-0 shadow-2xs text-lg'
                                ]"
                            >
                                <span v-if="shiftToday">⏱️</span>
                                <span v-else-if="todaySchedule?.status === 'off'">🏖️</span>
                                <span v-else>⚠️</span>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-sm font-bold text-slate-900">
                                        <template v-if="shiftToday">
                                            Shift: {{ shiftToday.name }} ({{ shiftToday.formatted_time || shiftToday.start_time + ' - ' + shiftToday.end_time }})
                                        </template>
                                        <template v-else-if="todaySchedule && todaySchedule.status === 'off'">
                                            Hari Libur Terjadwal (OFF)
                                        </template>
                                        <template v-else>
                                            Belum Ada Shift Terjadwal Hari Ini
                                        </template>
                                    </h3>
                                    <span v-if="shiftToday" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        Aktif
                                    </span>
                                    <span v-else-if="todaySchedule && todaySchedule.status === 'off'" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                        Libur
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    {{ todayDateStr }} • 
                                    <span v-if="shiftToday">
                                        Jadwal kerja resmi Anda
                                        <span v-if="checkoutDeadlineInfo?.is_cross_midnight_session" class="font-bold text-indigo-700">
                                            (Sesi Shift {{ checkoutDeadlineInfo.session_date_label }})
                                        </span>
                                        <span v-if="checkoutDeadlineInfo?.deadline_full_label" class="text-slate-600 font-semibold">
                                            • Batas pulang: {{ checkoutDeadlineInfo.deadline_full_label }}
                                        </span>
                                    </span>
                                    <span v-else-if="todaySchedule && todaySchedule.status === 'off'">
                                        Hari libur terjadwal (OFF). <span v-if="can('attendance_select_shift')">Anda dapat memilih shift di sebelah kanan jika bertugas lembur/pengganti.</span>
                                    </span>
                                    <span v-else>
                                        <template v-if="can('attendance_select_shift')">
                                            Sistem siap: Anda dapat memilih shift di sebelah kanan untuk langsung presensi masuk.
                                        </template>
                                        <template v-else>
                                            Silakan hubungi admin atau atasan untuk penetapan jadwal shift kerja Anda hari ini.
                                        </template>
                                    </span>
                                </p>
                            </div>
                        </div>

                        <!-- Shift Quick Selector jika diizinkan dalam role akses -->
                        <div v-if="can('attendance_select_shift')" class="flex items-center gap-2">
                            <div class="text-xs font-semibold text-slate-500 hidden sm:block">Pilih Shift:</div>
                            <select
                                v-model="selectedShiftId"
                                class="text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 cursor-pointer focus:ring-2 focus:ring-blue-500/20"
                            >
                                <option :value="null">-- Gunakan Shift Standar --</option>
                                <option v-for="s in allShifts" :key="s.id" :value="s.id">
                                    {{ s.name }} ({{ s.start_time }} - {{ s.end_time }})
                                </option>
                            </select>
                            <button
                                v-if="selectedShiftId && selectedShiftId !== shiftToday?.id"
                                type="button"
                                @click="applyQuickShift"
                                class="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-xs"
                            >
                                Terapkan
                            </button>
                        </div>
                    </div>
                </div>

                <!-- 2. CARD UTAMA PRESENSI (2 KOLOM: FORM & SMART CAMERA/MAP) -->
                <div class="bg-white rounded-3xl border border-slate-200/80 p-6 shadow-sm">
                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                        <!-- KOLOM KIRI: FORM & KONTROL (5 COLS) -->
                        <div class="lg:col-span-5 space-y-5">
                            <!-- Profil Karyawan Aktif -->
                            <div class="flex items-center gap-3.5 pb-4 border-b border-slate-100">
                                <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-blue-600 to-indigo-600 text-white font-extrabold text-xl flex items-center justify-center shrink-0 shadow-md shadow-blue-500/20">
                                    {{ (currentEmployee?.name || 'K').charAt(0).toUpperCase() }}
                                </div>
                                <div>
                                    <div class="text-base font-extrabold text-slate-900 tracking-tight uppercase">
                                        {{ currentEmployee?.name || 'Karyawan' }}
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-xs text-slate-400 mt-0.5">
                                        <span class="font-semibold text-slate-700">{{ currentEmployee?.position || 'Staf' }}</span>
                                        <span class="text-slate-300">•</span>
                                        <span class="text-slate-500">{{ currentEmployee?.area?.name || currentEmployee?.branch || 'Kantor Pusat' }}</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Status Jam Masuk & Pulang Badges -->
                            <div class="grid grid-cols-2 gap-3">
                                <!-- Badge Masuk -->
                                <div
                                    :class="[
                                        todayAttendance?.clock_in
                                            ? 'bg-emerald-50/80 border-emerald-200 text-emerald-800'
                                            : 'bg-slate-50 border-slate-200 text-slate-600',
                                        'p-3 rounded-2xl border shadow-2xs'
                                    ]"
                                >
                                    <div class="text-[10px] font-bold uppercase tracking-wider opacity-70">Absen Masuk</div>
                                    <div class="text-base font-extrabold mt-0.5">
                                        {{ todayAttendance?.clock_in || 'Belum Masuk' }}
                                    </div>
                                    <div v-if="todayAttendance?.status === 'late'" class="mt-1">
                                        <span class="px-1.5 py-0.5 bg-rose-100 text-rose-700 rounded-md text-[10px] font-bold">
                                            Telat {{ todayAttendance.late_minutes }}m
                                        </span>
                                    </div>
                                    <div v-if="checkoutDeadlineInfo?.is_cross_midnight_session && todayAttendance?.clock_in" class="mt-1 text-[10px] text-indigo-700 font-bold">
                                        Shift {{ checkoutDeadlineInfo.session_date_label }}
                                    </div>
                                </div>

                                <!-- Badge Pulang -->
                                <div
                                    :class="[
                                        todayAttendance?.clock_out
                                            ? 'bg-blue-50/80 border-blue-200 text-blue-800'
                                            : 'bg-slate-50 border-slate-200 text-slate-600',
                                        'p-3 rounded-2xl border shadow-2xs'
                                    ]"
                                >
                                    <div class="text-[10px] font-bold uppercase tracking-wider opacity-70">Absen Pulang</div>
                                    <div class="text-base font-extrabold mt-0.5">
                                        {{ todayAttendance?.clock_out || 'Belum Pulang' }}
                                    </div>
                                    <div v-if="todayAttendance?.clock_out" class="mt-1 text-[10px] text-blue-600 font-semibold">
                                        Selesai Bertugas
                                    </div>
                                    <div v-else-if="checkoutDeadlineInfo?.deadline_full_label" class="mt-1 text-[10px] text-amber-700 font-semibold">
                                        Maks: {{ checkoutDeadlineInfo.deadline_full_label }}
                                    </div>
                                </div>
                            </div>

                            <!-- Pilihan Tipe Kehadiran (Smart Modes) -->
                            <div v-if="can('attendance_select_type')" class="space-y-1.5">
                                <label class="text-xs font-bold text-slate-700">Tipe Kehadiran Hari Ini:</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="attendanceType = 'wfo'"
                                        :class="[
                                            attendanceType === 'wfo'
                                                ? 'bg-blue-50 border-blue-500 text-blue-700 font-bold ring-2 ring-blue-500/20'
                                                : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                            'p-2.5 rounded-xl border text-left text-xs transition flex items-center gap-2'
                                        ]"
                                    >
                                        <span class="text-base">🏢</span>
                                        <div>
                                            <div class="font-bold">Di Kantor (WFO)</div>
                                            <div class="text-[10px] opacity-75">Validasi Radius Kantor</div>
                                        </div>
                                    </button>

                                    <button
                                        type="button"
                                        @click="attendanceType = 'dinas_luar'"
                                        :class="[
                                            attendanceType === 'dinas_luar'
                                                ? 'bg-indigo-50 border-indigo-500 text-indigo-700 font-bold ring-2 ring-indigo-500/20'
                                                : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50',
                                            'p-2.5 rounded-xl border text-left text-xs transition flex items-center gap-2'
                                        ]"
                                    >
                                        <span class="text-base">🚗</span>
                                        <div>
                                            <div class="font-bold">Dinas Lapangan</div>
                                            <div class="text-[10px] opacity-75">Bypass Radius Kantor</div>
                                        </div>
                                    </button>
                                </div>
                            </div>

                            <!-- Input Keterangan Penugasan jika Dinas Lapangan -->
                            <div v-if="can('attendance_select_type') && attendanceType === 'dinas_luar'" class="space-y-1">
                                <label class="text-xs font-bold text-indigo-700">Lokasi / Tugas Lapangan:</label>
                                <input
                                    type="text"
                                    v-model="dutyLocation"
                                    placeholder="Contoh: Perbaikan ODP-01 / PSB Pelanggan / Maintenance"
                                    class="w-full text-xs rounded-xl border-indigo-200 focus:border-indigo-500 focus:ring-indigo-500/20"
                                />
                            </div>

                            <!-- PILIHAN AREA / KANTOR CABANG PRESENSI REGULER (WFO) -->
                            <div v-if="attendanceType === 'wfo'" class="space-y-2 p-3.5 bg-gradient-to-br from-blue-50/70 via-indigo-50/30 to-white rounded-2xl border border-blue-200/80 shadow-2xs">
                                <div class="flex items-center justify-between">
                                    <label class="text-xs font-bold text-blue-900 flex items-center gap-1.5">
                                        <span>🏢</span>
                                        <span>Lokasi Kantor Presensi:</span>
                                    </label>
                                    <span v-if="isEmployeeAreaLocked" class="px-2 py-0.5 rounded-md text-[10px] font-black bg-amber-600 text-white shadow-2xs flex items-center gap-1">
                                        <span>🔒</span>
                                        <span>Kunci Area: {{ currentEmployee?.allowed_attendance_areas_text || 'Khusus' }}</span>
                                    </span>
                                    <span v-else-if="settings?.allow_any_area" class="px-2 py-0.5 rounded-md text-[10px] font-black bg-blue-600 text-white shadow-2xs">
                                        Bebas Pilih Cabang
                                    </span>
                                    <span v-else class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                        Area Cabang Asal
                                    </span>
                                </div>

                                <!-- Dropdown Pemilihan Area jika settings.allow_any_area aktif -->
                                <div v-if="settings?.allow_any_area || isEmployeeAreaLocked" class="space-y-1.5">
                                    <div class="relative">
                                        <select
                                            v-model="selectedAreaId"
                                            :disabled="!!todayAttendance?.clock_in || (isEmployeeAreaLocked && selectableAreas.length <= 1)"
                                            class="w-full text-xs font-bold text-slate-800 bg-white border border-blue-300 rounded-xl px-3 py-2.5 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 disabled:bg-slate-100 disabled:text-slate-500 cursor-pointer shadow-2xs transition"
                                        >
                                            <option v-for="ar in selectableAreas" :key="ar.id" :value="ar.id">
                                                {{ formatAreaDistanceOption(ar) }}
                                            </option>
                                        </select>
                                    </div>

                                    <div class="flex items-center justify-between text-[11px] pt-0.5">
                                        <div v-if="autoDetectedAreaInfo" class="text-emerald-700 font-semibold flex items-center gap-1 truncate">
                                            <span>🎯</span>
                                            <span>Otomatis terdeteksi: <strong>{{ autoDetectedAreaInfo.name }}</strong> ({{ formatDistance(autoDetectedAreaInfo.distance) }})</span>
                                        </div>
                                        <div v-else class="text-slate-500 truncate">
                                            Pilih kantor tempat Anda hadir saat ini
                                        </div>
                                        <button
                                            v-if="!todayAttendance?.clock_in"
                                            type="button"
                                            @click="autoSelectNearestArea"
                                            class="text-blue-700 hover:text-blue-900 font-bold text-[11px] flex items-center gap-1 shrink-0 ml-2 hover:underline"
                                            title="Deteksi kantor cabang terdekat dari lokasi GPS Anda"
                                        >
                                            <span>🎯</span>
                                            <span>Cari Terdekat</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Tampilan Kantor Statis jika allow_any_area dinonaktifkan -->
                                <div v-else class="text-xs text-slate-700 bg-white p-2.5 rounded-xl border border-slate-200">
                                    <div class="font-bold text-slate-900">{{ currentTargetOffice?.name || currentEmployee?.area?.name || 'Kantor Pusat' }}</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">{{ currentTargetOffice?.address || currentEmployee?.area?.address || 'Lokasi kantor cabang penugasan' }}</div>
                                </div>
                            </div>

                            <!-- Status Lokasi & GPS Engine -->
                            <div class="p-3.5 bg-slate-50 rounded-2xl border border-slate-200/80 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="w-2.5 h-2.5 rounded-full" :class="userCoordinates ? 'bg-emerald-500 animate-pulse' : 'bg-rose-500'"></span>
                                        <span class="text-xs font-bold text-slate-800">
                                            {{ userCoordinates ? 'GPS Terhubung' : 'Mencari Sinyal GPS...' }}
                                        </span>
                                    </div>
                                    <button
                                        type="button"
                                        @click="initGeolocation"
                                        class="text-[11px] font-bold text-blue-600 hover:underline flex items-center gap-1"
                                    >
                                        🔄 Refresh GPS
                                    </button>
                                </div>

                                <div v-if="userCoordinates" class="text-xs text-slate-600 space-y-1">
                                    <div class="flex items-center justify-between">
                                        <span>Akurasi Sinyal:</span>
                                        <span class="font-bold">±{{ Math.round(gpsAccuracy) }} meter</span>
                                    </div>
                                    <div v-if="attendanceType === 'wfo'" class="flex items-center justify-between">
                                        <span>Jarak ke Kantor Cabang:</span>
                                        <span class="font-bold" :class="isWithinRadius ? 'text-emerald-600' : 'text-rose-600'">
                                            {{ formatDistance(distanceToOffice) }}
                                            ({{ isWithinRadius ? 'Dalam Radius' : 'Luar Radius' }})
                                        </span>
                                    </div>
                                    <div v-else class="text-indigo-600 font-semibold text-[11px]">
                                        ✓ Mode Dinas Luar: Radius kantor tidak diwajibkan.
                                    </div>

                                    <!-- Warning box jika di luar radius area -->
                                    <div v-if="attendanceType === 'wfo' && !isWithinRadius && !bypassRadiusMode" class="mt-2 p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-[11px] leading-relaxed">
                                        <div class="font-bold flex items-center gap-1 text-rose-900 mb-0.5">
                                            <span>📍</span>
                                            <span>Di Luar Radius Kantor Cabang</span>
                                        </div>
                                        Jarak Anda saat ini <strong>{{ formatDistance(distanceToOffice) }}</strong> dari titik kantor <strong>{{ currentTargetOffice?.name || officeLocation?.name || 'Area' }}</strong> (Batas toleransi radius: {{ currentTargetOffice?.radius_meters || 200 }}m). Presensi reguler WFO wajib berada di dalam radius kantor cabang ini.
                                    </div>
                                </div>

                                <!-- Opsi Toleransi Desktop / Bypass GPS (hanya tampil jika strict_radius nonaktif atau user berhak bypass) -->
                                <div v-if="(!(settings?.strict_radius ?? true) || canBypassAreaLock) && (gpsAccuracy > 1000 || !isWithinRadius)" class="pt-2 border-t border-slate-200">
                                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                        <input
                                            type="checkbox"
                                            v-model="bypassRadiusMode"
                                            class="rounded text-blue-600 focus:ring-blue-500 border-slate-300"
                                        />
                                        <span class="font-medium">
                                            Aktifkan toleransi lokasi (Mode PC / Lapangan)
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <!-- Catatan Presensi Opsional -->
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700">Catatan Presensi (Opsional):</label>
                                <input
                                    type="text"
                                    v-model="attendanceNotes"
                                    placeholder="Tulis catatan jika ada..."
                                    class="w-full text-xs rounded-xl border-slate-200 focus:border-blue-500 focus:ring-blue-500/20"
                                />
                            </div>

                            <!-- TOMBOL UTAMA ABSENSI -->
                            <div class="pt-2">
                                <!-- State: Karyawan Tim Khusus -->
                                <div v-if="isCurrentEmployeeSpecialTeam" class="p-5 bg-purple-50/90 border border-purple-200 rounded-2xl text-center space-y-3">
                                    <div class="w-10 h-10 rounded-full bg-purple-600 text-white flex items-center justify-center mx-auto shadow-xs font-black text-lg">
                                        ⚡
                                    </div>
                                    <div>
                                        <div class="text-xs font-black text-purple-900 uppercase tracking-wide">
                                            Karyawan Ini Masuk Absen Tim Khusus
                                        </div>
                                        <p class="text-[11px] text-purple-700 mt-1">
                                            Grup: <strong>{{ currentEmployeeSpecialTeam?.name || 'TIM KHUSUS' }}</strong>. Presensi reguler dinonaktifkan untuk staf ini agar tidak terkena validasi radius kantor.
                                        </p>
                                    </div>
                                    <Link
                                        :href="`/absen-khusus?team_id=${currentEmployeeSpecialTeam?.id}&employee_id=${currentEmployee?.id}`"
                                        class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold text-xs shadow-md shadow-purple-500/20 transition-all w-full"
                                    >
                                        <span>⚡ Buka Absen Tim Khusus Sekarang</span>
                                    </Link>
                                </div>

                                <!-- State: Selesai Hari Ini -->
                                <div v-else-if="todayAttendance?.clock_in && todayAttendance?.clock_out" class="p-4 bg-emerald-50 border border-emerald-200 rounded-2xl text-center">
                                    <div class="w-10 h-10 rounded-full bg-emerald-500 text-white flex items-center justify-center mx-auto mb-2 shadow-xs font-bold text-lg">
                                        ✓
                                    </div>
                                    <div class="text-sm font-bold text-emerald-800">Presensi Hari Ini Selesai</div>
                                    <div class="text-xs text-emerald-600 mt-0.5">Terima kasih atas dedikasi dan kerja keras Anda hari ini!</div>
                                </div>

                                <!-- State: Belum Masuk -->
                                <div v-else-if="!todayAttendance?.clock_in" class="space-y-2.5">
                                    <!-- Banner Notifikasi Jika Absen Masuk Belum Dibuka (Terlalu Awal) -->
                                    <div
                                        v-if="isEarlyClockInRestricted"
                                        class="p-4 rounded-2xl bg-amber-50/90 border border-amber-300 text-amber-950 flex items-start gap-3 shadow-2xs"
                                    >
                                        <div class="w-9 h-9 rounded-xl bg-amber-200/80 border border-amber-300 text-amber-800 flex items-center justify-center text-lg shrink-0">
                                            ⏳
                                        </div>
                                        <div class="min-w-0 flex-1 leading-relaxed">
                                            <div class="text-xs font-black uppercase tracking-wide text-amber-900 flex items-center gap-1.5">
                                                <span>Absen Masuk Belum Dibuka</span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-200 text-amber-800">
                                                    Maks {{ clockInWindowInfo?.early_limit_minutes || 60 }} Menit Awal
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-amber-800 mt-1">
                                                Kamera menolak absensi sebelum jam yang ditentukan. Shift kerja Anda (<strong>{{ clockInWindowInfo?.shift_name || shiftToday?.name }}</strong>: {{ clockInWindowInfo?.shift_start || shiftToday?.start_time?.slice(0, 5) }} WIB) baru dapat diabsen mulai pukul <strong>{{ clockInWindowInfo?.earliest_full_label }}</strong>.
                                                Tersisa <strong>{{ formatEarlyLimitCountdown(liveClockInMinutesUntilOpen) }}</strong>.
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="submitClockIn"
                                        :disabled="!canSubmitClockIn || isSubmitting"
                                        :class="[
                                            canSubmitClockIn
                                                ? 'bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white shadow-lg shadow-blue-500/25 active:scale-95'
                                                : 'bg-slate-300 text-slate-500 cursor-not-allowed',
                                            'w-full py-4 px-5 rounded-2xl font-black text-sm flex items-center justify-center gap-2.5 transition-all'
                                        ]"
                                    >
                                        <svg v-if="!isSubmitting" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                                        </svg>
                                        <span v-if="isSubmitting">Memproses Presensi...</span>
                                        <span v-else-if="isEarlyClockInRestricted">🔒 Dibuka Pukul {{ clockInWindowInfo?.earliest_full_label }}</span>
                                        <span v-else-if="!capturedPhoto && (settings?.require_photo ?? true)">Ambil Foto Selfie Dulu</span>
                                        <span v-else-if="isOutOfRadius">❌ Di Luar Radius Area ({{ formatDistance(distanceToOffice) }})</span>
                                        <span v-else>📷 Absen Masuk Sekarang</span>
                                    </button>
                                </div>

                                <!-- State: Mau Pulang -->
                                <div v-else class="space-y-2.5">
                                    <!-- Banner Notifikasi Jika Absen Pulang Belum Dibuka (Terlalu Awal) -->
                                    <div
                                        v-if="isEarlyClockOutRestricted"
                                        class="p-4 rounded-2xl bg-amber-50/90 border border-amber-300 text-amber-950 flex items-start gap-3 shadow-2xs"
                                    >
                                        <div class="w-9 h-9 rounded-xl bg-amber-200/80 border border-amber-300 text-amber-800 flex items-center justify-center text-lg shrink-0">
                                            ⏳
                                        </div>
                                        <div class="min-w-0 flex-1 leading-relaxed">
                                            <div class="text-xs font-black uppercase tracking-wide text-amber-900 flex items-center gap-1.5">
                                                <span>Absen Pulang Belum Dibuka</span>
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-amber-200 text-amber-800">
                                                    Shift Selesai {{ clockOutWindowInfo?.shift_end || shiftToday?.end_time?.slice(0, 5) }} WIB
                                                </span>
                                            </div>
                                            <p class="text-[11px] text-amber-800 mt-1">
                                                Kamera menolak absensi pulang sebelum jam selesai shift. Shift kerja Anda (<strong>{{ clockOutWindowInfo?.shift_name || shiftToday?.name }}</strong>: selesai pukul {{ clockOutWindowInfo?.shift_end || shiftToday?.end_time?.slice(0, 5) }} WIB) baru dapat diabsen mulai pukul <strong>{{ clockOutWindowInfo?.earliest_full_label }}</strong>.
                                                Tersisa <strong>{{ formatEarlyLimitCountdown(liveClockOutMinutesUntilOpen) }}</strong>.
                                            </p>
                                        </div>
                                    </div>

                                    <button
                                        type="button"
                                        @click="submitClockOut"
                                        :disabled="!canSubmitClockOut || isSubmitting"
                                        :class="[
                                            canSubmitClockOut
                                                ? 'bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white shadow-lg shadow-emerald-500/25 active:scale-95'
                                                : 'bg-slate-300 text-slate-500 cursor-not-allowed',
                                            'w-full py-4 px-5 rounded-2xl font-black text-sm flex items-center justify-center gap-2.5 transition-all'
                                        ]"
                                    >
                                        <svg v-if="!isSubmitting" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                                        </svg>
                                        <span v-if="isSubmitting">Memproses Presensi Pulang...</span>
                                        <span v-else-if="isEarlyClockOutRestricted">🔒 Pulang Dibuka Pukul {{ clockOutWindowInfo?.earliest_full_label }}</span>
                                        <span v-else-if="!capturedPhoto && (settings?.require_photo ?? true)">Ambil Foto Selfie Dulu</span>
                                        <span v-else-if="isOutOfRadius">❌ Di Luar Radius Area ({{ formatDistance(distanceToOffice) }})</span>
                                        <span v-else>📷 Absen Pulang Sekarang</span>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- KOLOM KANAN: SMART CAMERA FEED & LEAFLET MAP (7 COLS) -->
                        <div class="lg:col-span-7 space-y-4">
                            <!-- Toggle View: Kamera Selfie vs Peta Interaktif -->
                            <div class="flex items-center justify-between bg-slate-100 p-1 rounded-xl">
                                <div class="flex items-center gap-1">
                                    <button
                                        type="button"
                                        @click="mediaView = 'camera'"
                                        :class="[
                                            mediaView === 'camera' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-600 font-semibold',
                                            'px-3.5 py-1.5 rounded-lg text-xs transition'
                                        ]"
                                    >
                                        📷 Kamera Live & AI Face Guide
                                    </button>
                                    <button
                                        type="button"
                                        @click="toggleMapView"
                                        :class="[
                                            mediaView === 'map' ? 'bg-white text-slate-900 shadow-2xs font-bold' : 'text-slate-600 font-semibold',
                                            'px-3.5 py-1.5 rounded-lg text-xs transition'
                                        ]"
                                    >
                                        🗺️ Peta Lokasi & Geofence
                                    </button>
                                </div>

                                <div v-if="mediaView === 'camera' && isCameraOpen" class="flex items-center gap-2 pr-2">
                                    <button
                                        type="button"
                                        @click="switchCameraFacing"
                                        class="text-[11px] font-bold text-slate-600 hover:text-slate-900 flex items-center gap-1"
                                    >
                                        🔄 Ganti Kamera
                                    </button>
                                </div>
                            </div>

                            <!-- VIEW 1: KAMERA FEED DENGAN FACE SCANNER OVERLAY -->
                            <div v-show="mediaView === 'camera'" class="space-y-3">
                                <div class="relative w-full aspect-4/3 bg-slate-950 rounded-3xl overflow-hidden border border-slate-300 shadow-inner flex items-center justify-center">
                                    <!-- Overlay Kamera Masuk Ditolak Jika Belum Waktunya -->
                                    <div
                                        v-if="isEarlyClockInRestricted"
                                        class="absolute inset-0 z-30 bg-slate-950/95 flex flex-col items-center justify-center p-6 text-center space-y-3"
                                    >
                                        <div class="w-16 h-16 rounded-2xl bg-amber-500/20 text-amber-400 flex items-center justify-center text-3xl border border-amber-500/30">
                                            ⛔
                                        </div>
                                        <div class="text-base font-bold text-amber-400">Kamera Masuk Ditolak</div>
                                        <p class="text-xs text-slate-300 max-w-xs leading-relaxed">
                                            Presensi Masuk belum dibuka. Shift kerja <strong>{{ clockInWindowInfo?.shift_name || shiftToday?.name }}</strong> ({{ clockInWindowInfo?.shift_start || shiftToday?.start_time?.slice(0, 5) }} WIB) baru dapat diabsen mulai pukul <strong class="text-amber-300 font-mono">{{ clockInWindowInfo?.earliest_full_label }}</strong>.
                                        </p>
                                        <div class="px-3.5 py-1.5 rounded-xl bg-amber-900/60 border border-amber-600/40 text-xs text-amber-200 font-mono font-bold">
                                            ⏳ Sisa Waktu Buka: {{ formatEarlyLimitCountdown(clockInWindowInfo?.minutes_until_open) }}
                                        </div>
                                    </div>

                                    <!-- Overlay Kamera Pulang Ditolak Jika Belum Waktunya -->
                                    <div
                                        v-else-if="isEarlyClockOutRestricted"
                                        class="absolute inset-0 z-30 bg-slate-950/95 flex flex-col items-center justify-center p-6 text-center space-y-3"
                                    >
                                        <div class="w-16 h-16 rounded-2xl bg-rose-500/20 text-rose-400 flex items-center justify-center text-3xl border border-rose-500/30">
                                            ⛔
                                        </div>
                                        <div class="text-base font-bold text-rose-400">Kamera Pulang Ditolak</div>
                                        <p class="text-xs text-slate-300 max-w-xs leading-relaxed">
                                            Presensi Pulang belum dibuka. Shift kerja <strong>{{ clockOutWindowInfo?.shift_name || shiftToday?.name }}</strong> belum selesai (selesai pukul {{ clockOutWindowInfo?.shift_end || shiftToday?.end_time?.slice(0, 5) }} WIB). Absen pulang baru dapat dilakukan mulai pukul <strong class="text-rose-300 font-mono">{{ clockOutWindowInfo?.earliest_full_label }}</strong>.
                                        </p>
                                        <div class="px-3.5 py-1.5 rounded-xl bg-rose-950/80 border border-rose-600/40 text-xs text-rose-200 font-mono font-bold">
                                            ⏳ Sisa Waktu Buka: {{ formatEarlyLimitCountdown(clockOutWindowInfo?.minutes_until_open) }}
                                        </div>
                                    </div>

                                    <!-- Hidden File Input for Native Camera Fallback -->
                                    <input
                                        type="file"
                                        ref="fileInputRef"
                                        accept="image/*"
                                        capture="user"
                                        @change="handleFileInput"
                                        class="hidden"
                                    />

                                    <!-- Camera Error Notice if any -->
                                    <div v-if="cameraError" class="p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 space-y-1">
                                        <div class="font-bold flex items-center gap-1">
                                            <span>⚠️</span>
                                            <span>Kendala Akses Kamera</span>
                                        </div>
                                        <p class="text-[11px] leading-relaxed">{{ cameraError }}</p>
                                        <button
                                            v-if="can('attendance_btn_camera_hp')"
                                            type="button"
                                            @click="triggerNativeCamera"
                                            class="mt-1 px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-bold transition flex items-center gap-1"
                                        >
                                            <span>📸</span>
                                            <span>Buka Kamera HP Langsung</span>
                                        </button>
                                    </div>

                                    <!-- Video Live Feed -->
                                    <video
                                        v-show="isCameraOpen && !capturedPhoto"
                                        ref="videoRef"
                                        autoplay
                                        playsinline
                                        muted
                                        :class="['w-full h-full object-cover', cameraFacing === 'user' ? 'transform -scale-x-100' : '']"
                                    ></video>

                                    <!-- AI Face Guide Overlay (Oval Scan Frame) -->
                                    <div
                                        v-if="isCameraOpen && !capturedPhoto"
                                        class="absolute inset-0 pointer-events-none flex flex-col items-center justify-center"
                                    >
                                        <div class="relative w-48 h-64 border-2 border-emerald-400/80 rounded-full shadow-[0_0_20px_rgba(52,211,153,0.3)] flex items-center justify-center overflow-hidden">
                                            <!-- Vertical Animated Scanner Line -->
                                            <div class="absolute inset-x-0 h-1 bg-gradient-to-r from-transparent via-emerald-400 to-transparent animate-bounce"></div>
                                        </div>
                                        <div class="mt-3 px-3 py-1 bg-black/60 backdrop-blur-md rounded-full text-[11px] font-bold text-white tracking-wide border border-white/20">
                                            Posisikan Wajah di Dalam Lingkaran
                                        </div>
                                    </div>

                                    <!-- Captured Snapshot Image -->
                                    <img
                                        v-if="capturedPhoto"
                                        :src="capturedPhoto"
                                        alt="Selfie"
                                        class="w-full h-full object-cover"
                                    />

                                    <!-- Placeholder Kamera Mati -->
                                    <div
                                        v-if="!isCameraOpen && !capturedPhoto"
                                        class="flex flex-col items-center justify-center text-slate-400 p-8 text-center space-y-4"
                                    >
                                        <div class="w-16 h-16 rounded-3xl bg-slate-900 border border-slate-800 flex items-center justify-center text-blue-400 text-2xl shadow-md">
                                            📷
                                        </div>
                                        <div>
                                            <div class="text-sm font-bold text-slate-200">Kamera Belum Aktif</div>
                                            <div class="text-xs text-slate-400 mt-1 max-w-xs">
                                                Nyalakan kamera live atau gunakan kamera bawaan ponsel untuk merekam kehadiran Anda.
                                            </div>
                                        </div>
                                        <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
                                            <button
                                                type="button"
                                                @click="startCamera"
                                                :disabled="isEarlyClockInRestricted || isEarlyClockOutRestricted"
                                                class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white rounded-xl text-xs font-bold transition shadow-md shadow-blue-500/20 flex items-center gap-1.5"
                                            >
                                                <span v-if="isEarlyClockInRestricted || isEarlyClockOutRestricted">🔒 Kamera Ditolak</span>
                                                <span v-else>Aktifkan Live Kamera</span>
                                            </button>
                                            <button
                                                v-if="can('attendance_btn_camera_hp')"
                                                type="button"
                                                @click="triggerNativeCamera"
                                                :disabled="isEarlyClockInRestricted || isEarlyClockOutRestricted"
                                                class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white rounded-xl text-xs font-bold transition shadow-md shadow-emerald-500/20 flex items-center gap-1.5"
                                            >
                                                <span>📸</span>
                                                <span>Buka Kamera HP</span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Action Buttons Kamera -->
                                <div class="flex items-center justify-center gap-3">
                                    <button
                                        v-if="!isCameraOpen && !capturedPhoto"
                                        type="button"
                                        @click="startCamera"
                                        :disabled="isEarlyClockInRestricted || isEarlyClockOutRestricted"
                                        class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 disabled:bg-slate-300 disabled:text-slate-500 disabled:cursor-not-allowed text-white rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                                    >
                                        <span v-if="isEarlyClockInRestricted || isEarlyClockOutRestricted">🔒 Kamera Ditolak</span>
                                        <span v-else>Nyalakan Kamera</span>
                                    </button>
                                    <button
                                        v-if="!isCameraOpen && !capturedPhoto && can('attendance_btn_camera_hp')"
                                        type="button"
                                        @click="triggerNativeCamera"
                                        :disabled="isEarlyClockInRestricted || isEarlyClockOutRestricted"
                                        class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 disabled:opacity-50 text-slate-700 rounded-xl text-xs font-bold transition flex items-center gap-1.5"
                                    >
                                        📱 Kamera HP
                                    </button>

                                    <button
                                        v-if="isCameraOpen && !capturedPhoto && can('attendance_btn_camera_hp')"
                                        type="button"
                                        @click="triggerNativeCamera"
                                        class="px-4 py-3 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-2xl text-xs font-bold transition flex items-center gap-1.5"
                                        title="Jika live video macet, ambil foto langsung dari kamera HP"
                                    >
                                        📱 Kamera HP
                                    </button>

                                    <button
                                        v-if="isCameraOpen && !capturedPhoto"
                                        type="button"
                                        @click="captureSnapshot"
                                        :disabled="isEarlyClockInRestricted || isEarlyClockOutRestricted"
                                        :class="[
                                            (isEarlyClockInRestricted || isEarlyClockOutRestricted) ? 'bg-slate-400 hover:bg-slate-400 cursor-not-allowed opacity-60 shadow-none' : 'bg-emerald-600 hover:bg-emerald-700 shadow-lg shadow-emerald-500/25 active:scale-95',
                                            'px-6 py-3 text-white rounded-2xl text-xs font-black transition flex items-center gap-2'
                                        ]"
                                    >
                                        <span v-if="isEarlyClockInRestricted || isEarlyClockOutRestricted">🔒</span>
                                        <span v-else>📸</span>
                                        <span v-if="isEarlyClockInRestricted || isEarlyClockOutRestricted">Kamera Ditolak (Belum Waktunya)</span>
                                        <span v-else>Ambil Foto Selfie</span>
                                    </button>

                                    <button
                                        v-if="capturedPhoto"
                                        type="button"
                                        @click="retakePhoto"
                                        class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition"
                                    >
                                        Ambil Ulang Foto
                                    </button>

                                    <button
                                        v-if="isCameraOpen"
                                        type="button"
                                        @click="stopCamera"
                                        class="px-4 py-2 text-slate-400 hover:text-slate-600 text-xs font-medium"
                                    >
                                        Tutup Kamera
                                    </button>
                                </div>
                            </div>

                            <!-- VIEW 2: INTERACTIVE LEAFLET GEOFENCE MAP -->
                            <div v-show="mediaView === 'map'" class="space-y-2">
                                <div id="attendance-map" class="w-full aspect-4/3 rounded-3xl overflow-hidden border border-slate-300 shadow-inner z-0"></div>
                                <div class="flex items-center justify-between text-[11px] text-slate-500 px-1">
                                    <span>🔵 Titik Kantor • 🟢 Geofence Radius • 🟡 Posisi Anda</span>
                                    <button type="button" @click="refreshMap" class="text-blue-600 font-bold hover:underline">
                                        Pusatkan Peta
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. JADWAL SHIFT MINGGU INI (7-HARI MATRIX) -->
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-3">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-base">📅</span>
                            <h3 class="text-sm font-bold text-slate-900">Jadwal Shift Minggu Ini</h3>
                        </div>
                        <span class="text-xs text-slate-400">Senin s/d Minggu</span>
                    </div>

                    <div class="grid grid-cols-7 gap-2 overflow-x-auto">
                        <div
                            v-for="d in weeklySchedules"
                            :key="d.date"
                            :class="[
                                d.is_today
                                    ? 'bg-blue-50/80 border-blue-400 ring-2 ring-blue-500/20'
                                    : 'bg-slate-50 border-slate-200',
                                'p-3 rounded-2xl border text-center flex flex-col justify-between min-w-[70px]'
                            ]"
                        >
                            <div>
                                <div class="text-[11px] font-bold uppercase" :class="d.is_today ? 'text-blue-700' : 'text-slate-500'">
                                    {{ d.day_name }}
                                </div>
                                <div class="text-base font-extrabold mt-0.5" :class="d.is_today ? 'text-blue-900' : 'text-slate-800'">
                                    {{ d.day_number }}
                                </div>
                            </div>

                            <div class="mt-2">
                                <span
                                    :class="[
                                        d.shift_label === 'LIBUR'
                                            ? 'bg-rose-50 text-rose-700 border-rose-200'
                                            : 'bg-white text-slate-700 border-slate-200',
                                        'px-2 py-0.5 rounded-lg text-[10px] font-bold border inline-block max-w-full truncate'
                                    ]"
                                >
                                    {{ d.shift_label }}
                                </span>
                                <div v-if="d.has_attended" class="mt-1 text-[10px] font-bold text-emerald-600">
                                    ✓ Hadir
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- TAB 2: LIVE MONITORING HARI INI (ADMIN / HR DASHBOARD)        -->
            <!-- ============================================================== -->
            <div v-if="activeTab === 'monitoring'" class="space-y-5">
                <!-- KPI CARDS -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3.5">
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                        <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Total Karyawan</div>
                        <div class="text-2xl font-black text-slate-900 mt-1">{{ monitoring.totalEmployees }}</div>
                        <div class="text-[11px] text-slate-400 mt-0.5">Pegawai terdaftar</div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                        <div class="text-[11px] font-bold text-emerald-600 uppercase tracking-wider">Hadir Hari Ini</div>
                        <div class="text-2xl font-black text-emerald-700 mt-1">{{ monitoring.presentCount }}</div>
                        <div class="text-[11px] text-emerald-600 mt-0.5">{{ Math.round((monitoring.presentCount / (monitoring.totalEmployees || 1)) * 100) }}% kehadiran</div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                        <div class="text-[11px] font-bold text-blue-600 uppercase tracking-wider">Tepat Waktu</div>
                        <div class="text-2xl font-black text-blue-700 mt-1">{{ monitoring.onTimeCount }}</div>
                        <div class="text-[11px] text-blue-600 mt-0.5">Sesuai jam shift</div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                        <div class="text-[11px] font-bold text-amber-600 uppercase tracking-wider">Terlambat</div>
                        <div class="text-2xl font-black text-amber-700 mt-1">{{ monitoring.lateCount }}</div>
                        <div class="text-[11px] text-amber-600 mt-0.5">Melebihi toleransi</div>
                    </div>

                    <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-2xs">
                        <div class="text-[11px] font-bold text-indigo-600 uppercase tracking-wider">Dinas Lapangan</div>
                        <div class="text-2xl font-black text-indigo-700 mt-1">{{ monitoring.fieldDutyCount }}</div>
                        <div class="text-[11px] text-indigo-600 mt-0.5">Teknisi / On-Site</div>
                    </div>
                </div>

                <!-- DAFTAR MONITORING TABEL REAL-TIME -->
                <div class="bg-white rounded-2xl border border-slate-200/80 overflow-hidden shadow-2xs space-y-4 p-5">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-center gap-2">
                            <span class="text-base">⚡</span>
                            <h3 class="text-sm font-bold text-slate-900">Daftar Kehadiran Hari Ini ({{ todayDateStr }})</h3>
                        </div>

                        <!-- Filter Area -->
                        <div class="flex items-center gap-2">
                            <select
                                v-model="filterAreaMonitoring"
                                @change="applyMonitoringFilter"
                                class="text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 rounded-xl px-3 py-1.5 cursor-pointer"
                            >
                                <option value="">🏢 Semua Area/Wilayah</option>
                                <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider text-[11px] border-b border-slate-200">
                                    <th class="px-4 py-3">Karyawan</th>
                                    <th class="px-4 py-3">Shift & Tipe</th>
                                    <th class="px-4 py-3">Foto Masuk</th>
                                    <th class="px-4 py-3">Jam Masuk</th>
                                    <th class="px-4 py-3">Foto Pulang</th>
                                    <th class="px-4 py-3">Jam Pulang</th>
                                    <th class="px-4 py-3">Status</th>
                                    <th class="px-4 py-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="att in monitoring.attendances" :key="att.id" class="hover:bg-slate-50 transition">
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-slate-800">{{ att.employee?.name }}</div>
                                        <div class="text-[11px] text-slate-400">
                                            {{ att.employee?.position || 'Staf' }} • Home: {{ att.employee?.area?.name || 'Area' }}
                                        </div>
                                        <div v-if="att.area || att.duty_location" class="mt-0.5 text-[10px] font-bold text-blue-700 flex items-center gap-1">
                                            <span>📍</span>
                                            <span>Absen di: {{ att.area?.name || att.duty_location }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-semibold text-slate-700">{{ att.shift?.name || 'Reguler' }}</div>
                                        <span
                                            :class="[
                                                att.attendance_type === 'dinas_luar'
                                                    ? 'bg-indigo-50 text-indigo-700 border-indigo-200'
                                                    : (att.attendance_type === 'special_team'
                                                        ? 'bg-purple-50 text-purple-700 border-purple-200'
                                                        : 'bg-slate-100 text-slate-600 border-slate-200'),
                                                'px-1.5 py-0.5 rounded text-[10px] font-bold border inline-block mt-0.5'
                                            ]"
                                        >
                                            {{ att.attendance_type === 'dinas_luar' ? '🚗 Dinas Luar' : (att.attendance_type === 'special_team' ? '⭐ ' + (att.shift?.name || 'Tim Khusus') : '🏢 Kantor (WFO)') }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <img
                                            v-if="att.photo_in"
                                            :src="'/storage/' + att.photo_in"
                                            alt="In"
                                            @click="viewPhotoModal = '/storage/' + att.photo_in"
                                            class="w-10 h-10 rounded-xl object-cover border border-slate-200 cursor-pointer hover:opacity-80 transition shadow-2xs"
                                        />
                                        <span v-else class="text-slate-300">-</span>
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-slate-700">
                                        {{ att.clock_in || '-' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <img
                                            v-if="att.photo_out"
                                            :src="'/storage/' + att.photo_out"
                                            alt="Out"
                                            @click="viewPhotoModal = '/storage/' + att.photo_out"
                                            class="w-10 h-10 rounded-xl object-cover border border-slate-200 cursor-pointer hover:opacity-80 transition shadow-2xs"
                                        />
                                        <span v-else class="text-slate-300">-</span>
                                    </td>
                                    <td class="px-4 py-3 font-semibold text-slate-700">
                                        {{ att.clock_out || '-' }}
                                    </td>
                                    <td class="px-4 py-3">
                                        <span
                                            v-if="att.status === 'late'"
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                        >
                                            Terlambat ({{ att.late_minutes }}m)
                                        </span>
                                        <span
                                            v-else
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        >
                                            Tepat Waktu
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <button
                                            v-if="['admin', 'super admin', 'superadmin', 'hrd', 'finance'].includes(($page.props.auth?.user?.role || '').toLowerCase()) || can('attendance_report_btn_delete') || can('attendances_manage')"
                                            type="button"
                                            @click="deleteTodayAttendance(att)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-lg transition cursor-pointer"
                                            title="Hapus data presensi karyawan ini hari ini"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            <span>Hapus</span>
                                        </button>
                                        <span v-else class="text-slate-400 text-[10px]">-</span>
                                    </td>
                                </tr>
                                <tr v-if="monitoring.attendances.length === 0">
                                    <td colspan="8" class="py-10 text-center text-slate-400 italic">
                                        Belum ada staf yang melakukan presensi hari ini.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- TAB 3: REKAPITULASI & SINKRONISASI GAJI (PAYROLL)              -->
            <!-- ============================================================== -->
            <div v-if="activeTab === 'recap'" class="space-y-5">
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-base">📊</span>
                                <h3 class="text-sm font-bold text-slate-900">Rekapitulasi Kehadiran & Sinkronisasi Gaji</h3>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Periode: <span class="font-bold text-slate-800">{{ monthlyRecap.monthLabel }}</span>
                            </p>
                        </div>

                        <!-- Kontrol Periode Bulan & Tombol Sinkronisasi -->
                        <div class="flex flex-wrap items-center gap-2.5">
                            <input
                                type="month"
                                v-model="selectedRecapMonth"
                                @change="changeRecapMonth"
                                class="text-xs font-bold text-slate-700 bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 cursor-pointer"
                            />

                            <button
                                v-if="['admin', 'super admin', 'superadmin', 'hrd', 'finance'].includes(($page.props.auth?.user?.role || '').toLowerCase()) || can('attendances_manage')"
                                type="button"
                                @click="openManualAttendanceModal = true"
                                class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm shadow-indigo-500/20 cursor-pointer"
                            >
                                <span>+ Input / Koreksi Absen</span>
                            </button>

                            <button
                                v-if="can('attendances_sync_payroll')"
                                type="button"
                                @click="openSyncPayrollModal = true"
                                class="px-4 py-2 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white rounded-xl text-xs font-bold transition flex items-center gap-2 shadow-sm shadow-emerald-500/20"
                            >
                                <span>⚡</span>
                                <span>Sinkronkan ke Modul Gaji</span>
                            </button>
                        </div>
                    </div>

                    <!-- TABEL REKAP BULANAN -->
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-slate-50 text-slate-500 font-bold uppercase tracking-wider text-[11px] border-b border-slate-200">
                                    <th class="px-4 py-3">Nama Karyawan</th>
                                    <th class="px-4 py-3">Jabatan & Area</th>
                                    <th class="px-4 py-3 text-center">Hadir</th>
                                    <th class="px-4 py-3 text-center">Dinas Luar</th>
                                    <th class="px-4 py-3 text-center">Terlambat (Kali)</th>
                                    <th class="px-4 py-3 text-center">Total Menit Telat</th>
                                    <th class="px-4 py-3 text-center">Status Payroll</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <tr v-for="rec in monthlyRecap.records" :key="rec.employee_id" class="hover:bg-slate-50 transition">
                                    <td class="px-4 py-3 font-bold text-slate-800">
                                        {{ rec.name }}
                                        <div class="text-[10px] text-slate-400 font-normal">NIK: {{ rec.iak_number || '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3 text-slate-600">
                                        {{ rec.position || 'Staf' }} • {{ rec.area_name }}
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-emerald-700">
                                        {{ rec.total_present }} Hari
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold text-indigo-700">
                                        {{ rec.total_field_duty }}x
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold" :class="rec.total_late > 0 ? 'text-amber-700' : 'text-slate-400'">
                                        {{ rec.total_late }}x
                                    </td>
                                    <td class="px-4 py-3 text-center font-bold" :class="rec.total_late_minutes > 0 ? 'text-rose-700' : 'text-slate-400'">
                                        {{ rec.total_late_minutes }} mnt
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        <span
                                            v-if="!rec.has_user"
                                            class="px-2 py-0.5 rounded-md text-[10px] font-semibold bg-slate-100 text-slate-500 border"
                                        >
                                            Belum Terhubung User
                                        </span>
                                        <span
                                            v-else-if="rec.is_all_synced"
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200"
                                        >
                                            ✓ Tersinkron
                                        </span>
                                        <span
                                            v-else
                                            class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200"
                                        >
                                            Perlu Sinkron
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- ============================================================== -->
            <!-- TAB 4: PENGATURAN GEOFENCE KANTOR CABANG                       -->
            <!-- ============================================================== -->
            <div v-if="activeTab === 'settings'" class="space-y-5">
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-2xs space-y-4">
                    <div class="flex items-center justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="text-base">🗺️</span>
                                <h3 class="text-sm font-bold text-slate-900">Pengaturan Koordinat & Radius Geofence Area</h3>
                            </div>
                            <p class="text-xs text-slate-500 mt-0.5">
                                Tentukan titik koordinat kantor cabang dan radius toleransi presensi presisi.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                        <div
                            v-for="area in areas"
                            :key="area.id"
                            class="p-4 rounded-2xl border border-slate-200 bg-slate-50/60 space-y-3"
                        >
                            <div class="flex items-center justify-between">
                                <div class="font-bold text-slate-800 text-sm">🏢 {{ area.name }}</div>
                                <span class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-blue-100 text-blue-800">
                                    Radius: {{ area.radius_meters || 200 }}m
                                </span>
                            </div>

                            <div class="text-xs text-slate-500 space-y-1">
                                <div><span class="font-semibold text-slate-700">Alamat:</span> {{ area.address || '-' }}</div>
                                <div><span class="font-semibold text-slate-700">Latitude:</span> {{ area.latitude || '-' }}</div>
                                <div><span class="font-semibold text-slate-700">Longitude:</span> {{ area.longitude || '-' }}</div>
                            </div>

                            <button
                                v-if="can('attendances_geofence_edit')"
                                type="button"
                                @click="openEditArea(area)"
                                class="w-full py-2 bg-white hover:bg-slate-100 text-slate-700 border border-slate-200 rounded-xl text-xs font-bold transition shadow-2xs"
                            >
                                ✏️ Atur Titik Koordinat & Radius
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- MODAL SINKRONISASI PAYROLL -->
            <div v-if="openSyncPayrollModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="openSyncPayrollModal = false"></div>
                <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">⚡ Sinkronisasi ke Modul Gaji</h3>
                            <p class="text-xs text-slate-500">Periode: {{ monthlyRecap.monthLabel }}</p>
                        </div>
                        <button @click="openSyncPayrollModal = false" class="text-slate-400 hover:text-slate-600">✕</button>
                    </div>

                    <div class="space-y-3 text-xs">
                        <div class="p-3.5 bg-blue-50 border border-blue-200 rounded-2xl text-blue-900 space-y-1.5 leading-relaxed">
                            <div class="font-bold flex items-center gap-1.5 text-blue-950">
                                <span>⚡</span>
                                <span>Sinkronisasi Otomatis Gaji (Payroll)</span>
                            </div>
                            <p class="text-[11px] text-blue-800">
                                Sistem secara otomatis mencocokkan jadwal kerja dengan absensi dan menyinkronkan:
                            </p>
                            <ul class="text-[11px] text-blue-700 list-disc list-inside space-y-0.5">
                                <li>Potongan Keterlambatan (Reguler & Tim Khusus)</li>
                                <li>Potongan Lupa Absen Pulang (Missing Clock-out)</li>
                                <li>Potongan Pulang Cepat (Early Leave)</li>
                                <li>Potongan Alpha / Mangkir Jadwal Kerja</li>
                                <li>Reward Otomatis Top 3 (Cabang, Global, Maintenance, Tim Khusus)</li>
                            </ul>
                        </div>

                        <div class="space-y-1">
                            <label class="font-bold text-slate-700">Denda Keterlambatan per Menit (Rp):</label>
                            <input
                                type="number"
                                v-model="syncForm.penalty_per_minute"
                                class="w-full text-xs rounded-xl border-slate-200 focus:ring-blue-500"
                                placeholder="1000"
                            />
                            <p class="text-[10px] text-slate-400">Default: Rp 1.000 / menit keterlambatan</p>
                        </div>

                        <div class="space-y-1">
                            <label class="font-bold text-slate-700">Denda Tetap per Kejadian Telat (Rp):</label>
                            <input
                                type="number"
                                v-model="syncForm.fixed_penalty_per_late"
                                class="w-full text-xs rounded-xl border-slate-200 focus:ring-blue-500"
                                placeholder="0"
                            />
                            <p class="text-[10px] text-slate-400">Opsional biaya tetap per kedatangan telat</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="openSyncPayrollModal = false"
                            class="px-4 py-2 text-slate-500 text-xs font-bold hover:bg-slate-100 rounded-xl"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="executeSyncPayroll"
                            class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition shadow-xs"
                        >
                            Lakukan Sinkronisasi
                        </button>
                    </div>
                </div>
            </div>

            <!-- MODAL EDIT AREA GEOFENCE -->
            <div v-if="editAreaModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="editAreaModal = null"></div>
                <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-sm font-bold text-slate-900">Atur Geofence Area: {{ editAreaModal.name }}</h3>
                            <p class="text-xs text-slate-500">Koordinat titik kantor cabang & radius presensi</p>
                        </div>
                        <button @click="editAreaModal = null" class="text-slate-400 hover:text-slate-600">✕</button>
                    </div>

                    <div class="space-y-3 text-xs">
                        <button
                            type="button"
                            @click="useCurrentLocationForArea"
                            class="w-full py-2.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-xl text-xs font-bold transition flex items-center justify-center gap-1.5"
                        >
                            📍 Gunakan Lokasi GPS Saya Saat Ini
                        </button>

                        <div class="grid grid-cols-2 gap-2">
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700">Latitude:</label>
                                <input
                                    type="number"
                                    step="any"
                                    v-model="editAreaModal.latitude"
                                    class="w-full text-xs rounded-xl border-slate-200"
                                />
                            </div>
                            <div class="space-y-1">
                                <label class="font-bold text-slate-700">Longitude:</label>
                                <input
                                    type="number"
                                    step="any"
                                    v-model="editAreaModal.longitude"
                                    class="w-full text-xs rounded-xl border-slate-200"
                                />
                            </div>
                        </div>

                        <div class="space-y-1">
                            <label class="font-bold text-slate-700">Radius Toleransi (Meter):</label>
                            <input
                                type="number"
                                v-model="editAreaModal.radius_meters"
                                class="w-full text-xs rounded-xl border-slate-200"
                                placeholder="200"
                            />
                            <p class="text-[10px] text-slate-400">Rekomendasi: 100 - 300 meter</p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            @click="editAreaModal = null"
                            class="px-4 py-2 text-slate-500 text-xs font-bold hover:bg-slate-100 rounded-xl"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            @click="saveAreaLocation"
                            class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold transition shadow-xs"
                        >
                            Simpan Pengaturan
                        </button>
                    </div>
                </div>
            </div>

            <!-- MODAL INPUT / KOREKSI ABSEN MANUAL ADMIN -->
            <div v-if="openManualAttendanceModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="openManualAttendanceModal = false"></div>
                <div class="relative bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                        <div>
                            <h3 class="text-sm font-black text-slate-900">Input / Koreksi Absen Manual</h3>
                            <p class="text-[11px] text-slate-500">Buat absen susulan atau lengkapi jam pulang karyawan</p>
                        </div>
                        <button @click="openManualAttendanceModal = false" class="text-slate-400 hover:text-slate-600">✕</button>
                    </div>

                    <div class="space-y-3 text-xs">
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Karyawan</label>
                            <select v-model="manualAttForm.employee_id" class="w-full text-xs rounded-xl border-slate-200">
                                <option v-for="emp in allEmployees" :key="emp.id" :value="emp.id">{{ emp.name }} ({{ emp.position || 'Staf' }})</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="font-bold text-slate-700 block mb-1">Tanggal</label>
                                <input type="date" v-model="manualAttForm.date" class="w-full text-xs rounded-xl border-slate-200" />
                            </div>
                            <div>
                                <label class="font-bold text-slate-700 block mb-1">Status</label>
                                <select v-model="manualAttForm.status" class="w-full text-xs rounded-xl border-slate-200">
                                    <option value="present">Hadir (Tepat Waktu)</option>
                                    <option value="late">Terlambat</option>
                                    <option value="early_leave">Pulang Cepat</option>
                                    <option value="excused">Izin / Sakit</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Shift (Opsional)</label>
                            <select v-model="manualAttForm.shift_id" class="w-full text-xs rounded-xl border-slate-200">
                                <option value="">Otomatis dari Jadwal Kerja</option>
                                <option v-for="sh in allShifts" :key="sh.id" :value="sh.id">{{ sh.name }} ({{ sh.start_time }} - {{ sh.end_time }})</option>
                            </select>
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="font-bold text-slate-700 block mb-1">Jam Masuk</label>
                                <input type="time" v-model="manualAttForm.clock_in" class="w-full text-xs rounded-xl border-slate-200" />
                            </div>
                            <div>
                                <label class="font-bold text-slate-700 block mb-1">Jam Pulang</label>
                                <input type="time" v-model="manualAttForm.clock_out" class="w-full text-xs rounded-xl border-slate-200" />
                            </div>
                        </div>
                        <div>
                            <label class="font-bold text-slate-700 block mb-1">Catatan</label>
                            <input type="text" v-model="manualAttForm.notes" placeholder="Contoh: Input Susulan Aplikasi Error" class="w-full text-xs rounded-xl border-slate-200" />
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="openManualAttendanceModal = false" class="px-4 py-2 text-slate-500 text-xs font-bold hover:bg-slate-100 rounded-xl">Batal</button>
                        <button type="button" @click="submitManualAttendance" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">Simpan Absensi</button>
                    </div>
                </div>
            </div>

            <!-- MODAL PREVIEW FOTO SELFIE -->
            <div v-if="viewPhotoModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="viewPhotoModal = null"></div>
                <div class="relative bg-white rounded-3xl max-w-sm w-full p-4 shadow-2xl space-y-3">
                    <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                        <div class="font-bold text-slate-800 text-xs">Foto Verifikasi Selfie</div>
                        <button @click="viewPhotoModal = null" class="text-slate-400 hover:text-slate-600 text-sm">✕</button>
                    </div>
                    <img :src="viewPhotoModal" class="w-full aspect-4/3 object-cover rounded-2xl border" alt="Verifikasi">
                </div>
            </div>

            <!-- Canvas tersembunyi untuk Watermark & Snapshot Processing -->
            <canvas ref="canvasRef" class="hidden"></canvas>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/Composables/usePermission';

const { can, hasRole } = usePermission();

const props = defineProps({
    todayDateStr: String,
    todayIso: String,
    serverNowMs: Number,
    currentEmployee: Object,
    isCurrentEmployeeSpecialTeam: Boolean,
    currentEmployeeSpecialTeam: Object,
    allEmployees: Array,
    allShifts: Array,
    todaySchedule: Object,
    shiftToday: Object,
    todayAttendance: Object,
    weeklySchedules: Array,
    officeLocation: Object,
    monitoring: Object,
    monthlyRecap: Object,
    areas: Array,
    positions: Array,
    canBypassAreaLock: Boolean,
    checkoutDeadlineInfo: Object,
    clockInWindowInfo: Object,
    clockOutWindowInfo: Object,
    settings: Object,
    filters: Object,
});

// Otorisasi & Kunci Area Absensi Reguler Karyawan (Strict Employee Area Lock)
const allowedAttendanceAreaIds = computed(() => {
    return props.currentEmployee?.allowed_attendance_area_ids || [];
});

const isEmployeeAreaLocked = computed(() => {
    if (props.canBypassAreaLock) return false;
    if (props.settings?.restrict_employee_area === false) return false;
    return allowedAttendanceAreaIds.value.length > 0;
});

const selectableAreas = computed(() => {
    if (!props.areas) return [];
    if (!isEmployeeAreaLocked.value) return props.areas;
    const filtered = props.areas.filter(a => allowedAttendanceAreaIds.value.includes(a.id));
    return filtered.length > 0 ? filtered : props.areas;
});

const getDefaultTab = () => {
    if (props.filters?.tab) return props.filters.tab;
    if (can('attendance_tab_reguler')) return 'self';
    if (can('attendances_tab_monitoring')) return 'monitoring';
    if (can('attendances_tab_recap')) return 'recap';
    if (can('attendances_tab_geofence')) return 'settings';
    return 'self';
};

const activeTab = ref(getDefaultTab());
const mediaView = ref('camera');
const viewPhotoModal = ref(null);
const openSyncPayrollModal = ref(false);
const openManualAttendanceModal = ref(false);
const editAreaModal = ref(null);

const filterAreaMonitoring = ref(props.filters?.area_id || '');
const selectedRecapMonth = ref(props.monthlyRecap?.month || '');

// Form Presensi State
const selectedShiftId = ref(props.shiftToday?.id || null);

// Area Kantor Presensi State
const getInitialSelectedAreaId = () => {
    if (props.todayAttendance?.area_id) return props.todayAttendance.area_id;
    if (isEmployeeAreaLocked.value) {
        if (props.currentEmployee?.area_id && allowedAttendanceAreaIds.value.includes(props.currentEmployee.area_id)) {
            return props.currentEmployee.area_id;
        }
        if (allowedAttendanceAreaIds.value.length > 0) {
            return allowedAttendanceAreaIds.value[0];
        }
    }
    return props.currentEmployee?.area_id || props.officeLocation?.id || (props.areas && props.areas.length > 0 ? props.areas[0].id : null);
};

const selectedAreaId = ref(getInitialSelectedAreaId());
const autoDetectedAreaInfo = ref(null);

// Kantor Acuan yang Aktif (Bisa Berpindah jika Multi-Cabang Aktif)
const currentTargetOffice = computed(() => {
    if ((props.settings?.allow_any_area || isEmployeeAreaLocked.value) && selectedAreaId.value && props.areas) {
        const found = props.areas.find(a => a.id === selectedAreaId.value);
        if (found && found.latitude && found.longitude) {
            return {
                id: found.id,
                name: found.name,
                address: found.address,
                latitude: Number(found.latitude),
                longitude: Number(found.longitude),
                radius_meters: Number(found.radius_meters || props.settings?.default_radius || 200),
            };
        }
    }
    return props.officeLocation;
});

// Sinkronisasi otomatis saat staf diganti atau jadwal shift berubah
watch(() => props.shiftToday, (newShift) => {
    selectedShiftId.value = newShift?.id || null;
}, { immediate: true });

watch(() => props.currentEmployee?.id, () => {
    capturedPhoto.value = null;
    stopCamera();
    if (!props.todayAttendance?.clock_in) {
        selectedAreaId.value = props.currentEmployee?.area_id || props.officeLocation?.id || (props.areas && props.areas.length > 0 ? props.areas[0].id : null);
        calculateDistanceToOffice();
    }
});

const attendanceType = ref('wfo'); // 'wfo', 'dinas_luar', 'wfh', 'lembur'
const dutyLocation = ref('');
const attendanceNotes = ref('');
const bypassRadiusMode = ref(false);

// Realtime Server WIB Clock HUD (sinkronisasi offset waktu server, tidak bergantung jam perangkat)
const serverOffsetMs = ref(props.serverNowMs ? (props.serverNowMs - Date.now()) : 0);
const nowMs = ref(Date.now() + serverOffsetMs.value);
const currentTimeStr = ref('');
let timerInterval = null;

watch(() => props.serverNowMs, (val) => {
    if (val) {
        serverOffsetMs.value = val - Date.now();
        nowMs.value = Date.now() + serverOffsetMs.value;
    }
});

const updateClock = () => {
    nowMs.value = Date.now() + serverOffsetMs.value;
    const d = new Date(nowMs.value);
    try {
        currentTimeStr.value = d.toLocaleTimeString('id-ID', {
            timeZone: 'Asia/Jakarta',
            hour: '2-digit',
            minute: '2-digit',
            second: '2-digit',
            hour12: false,
        });
    } catch {
        currentTimeStr.value = d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }
};

// Geolocation GPS State
const userCoordinates = ref(null);
const gpsAccuracy = ref(20);
const distanceToOffice = ref(null);
const isWithinRadius = ref(true);

// Hitung Jarak ke Area Tertentu Menggunakan Haversine
const getDistanceToSpecificArea = (area) => {
    if (!userCoordinates.value || !area?.latitude || !area?.longitude) return null;
    const lat1 = userCoordinates.value.latitude;
    const lon1 = userCoordinates.value.longitude;
    const lat2 = Number(area.latitude);
    const lon2 = Number(area.longitude);

    const R = 6371e3; // metres
    const φ1 = (lat1 * Math.PI) / 180;
    const φ2 = (lat2 * Math.PI) / 180;
    const Δφ = ((lat2 - lat1) * Math.PI) / 180;
    const Δλ = ((lon2 - lon1) * Math.PI) / 180;

    const a =
        Math.sin(Δφ / 2) * Math.sin(Δφ / 2) +
        Math.cos(φ1) * Math.cos(φ2) * Math.sin(Δλ / 2) * Math.sin(Δλ / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return Math.round(R * c);
};

const formatAreaDistanceOption = (area) => {
    if (!area) return '';
    if (!userCoordinates.value || !area.latitude || !area.longitude) {
        return area.name;
    }
    const dist = getDistanceToSpecificArea(area);
    if (dist === null) return area.name;
    const rad = Number(area.radius_meters || props.settings?.default_radius || 200);
    const distStr = dist < 1000 ? `${dist}m` : `${(dist / 1000).toFixed(1)}km`;
    if (dist <= rad) {
        return `🏢 ${area.name} (✓ Dalam Radius - ${distStr})`;
    }
    return `🏢 ${area.name} (${distStr})`;
};

// Smart Auto-Select Kantor Cabang Terdekat jika Dalam Radius
const autoSelectNearestArea = () => {
    if (!props.settings?.allow_any_area && !isEmployeeAreaLocked.value) return;
    if (!userCoordinates.value || !selectableAreas.value || selectableAreas.value.length === 0) return;
    if (props.todayAttendance?.clock_in) return;

    let matchedInRadius = null;
    let closestArea = null;
    let minDistance = Infinity;

    for (const a of selectableAreas.value) {
        if (a.latitude && a.longitude) {
            const dist = getDistanceToSpecificArea(a);
            if (dist !== null) {
                const maxRad = Number(a.radius_meters || props.settings?.default_radius || 200);
                if (dist <= maxRad) {
                    matchedInRadius = a;
                    break;
                }
                if (dist < minDistance) {
                    minDistance = dist;
                    closestArea = a;
                }
            }
        }
    }

    if (matchedInRadius) {
        selectedAreaId.value = matchedInRadius.id;
        const d = getDistanceToSpecificArea(matchedInRadius);
        autoDetectedAreaInfo.value = {
            name: matchedInRadius.name,
            distance: d,
            inRadius: true,
        };
    } else if (closestArea && !selectedAreaId.value) {
        selectedAreaId.value = closestArea.id;
    }
};

const initGeolocation = () => {
    if (!navigator.geolocation) {
        console.warn('Geolocation tidak didukung browser ini.');
        return;
    }

    navigator.geolocation.getCurrentPosition(
        (pos) => {
            userCoordinates.value = {
                latitude: pos.coords.latitude,
                longitude: pos.coords.longitude,
            };
            gpsAccuracy.value = pos.coords.accuracy || 20;
            autoSelectNearestArea();
            calculateDistanceToOffice();
            if (mapInstance && userMarker) {
                userMarker.setLatLng([pos.coords.latitude, pos.coords.longitude]);
            }
        },
        (err) => {
            console.warn('Error geolocation:', err.message);
        },
        { enableHighAccuracy: true, timeout: 10000, maximumAge: 5000 }
    );
};

// Hitung Jarak Menggunakan Formula Haversine ke Kantor Target
const calculateDistanceToOffice = () => {
    const office = currentTargetOffice.value;
    if (!userCoordinates.value || !office?.latitude || !office?.longitude) {
        isWithinRadius.value = true;
        distanceToOffice.value = 15;
        return;
    }

    const lat1 = userCoordinates.value.latitude;
    const lon1 = userCoordinates.value.longitude;
    const lat2 = office.latitude;
    const lon2 = office.longitude;

    const R = 6371e3; // metres
    const φ1 = (lat1 * Math.PI) / 180;
    const φ2 = (lat2 * Math.PI) / 180;
    const Δφ = ((lat2 - lat1) * Math.PI) / 180;
    const Δλ = ((lon2 - lon1) * Math.PI) / 180;

    const a =
        Math.sin(Δφ / 2) * Math.sin(Δφ / 2) +
        Math.cos(φ1) * Math.cos(φ2) * Math.sin(Δλ / 2) * Math.sin(Δλ / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));

    const dist = Math.round(R * c);
    distanceToOffice.value = dist;
    const allowedRadius = office.radius_meters || props.settings?.default_radius || 200;
    isWithinRadius.value = dist <= allowedRadius;
};

// Sinkronisasi Marker Peta saat Area Terpilih Berubah
watch(() => selectedAreaId.value, () => {
    calculateDistanceToOffice();
    const office = currentTargetOffice.value;
    if (mapInstance && office?.latitude && office?.longitude) {
        if (officeMarker) {
            officeMarker.setLatLng([office.latitude, office.longitude]);
            officeMarker.setPopupContent(`<b>${office.name}</b><br>${office.address || 'Kantor Cabang'}`);
        }
        if (radiusCircle) {
            radiusCircle.setLatLng([office.latitude, office.longitude]);
            radiusCircle.setRadius(office.radius_meters || 200);
        }
        mapInstance.panTo([office.latitude, office.longitude]);
    }
});

const formatDistance = (meters) => {
    if (meters === null || meters === undefined) return '-';
    if (meters < 1000) return `${meters}m`;
    return `${(meters / 1000).toFixed(1)}km`;
};

// Webcam State & Fallback
const isCameraOpen = ref(false);
const videoRef = ref(null);
const canvasRef = ref(null);
const capturedPhoto = ref(null);
const cameraFacing = ref('user'); // 'user' or 'environment'
const cameraError = ref('');
const fileInputRef = ref(null);
let mediaStream = null;

const triggerNativeCamera = () => {
    if (!can('attendance_btn_camera_hp')) return;
    if (fileInputRef.value) {
        fileInputRef.value.click();
    }
};

const handleFileInput = (e) => {
    const file = e.target.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (event) => {
        const img = new Image();
        img.onload = () => {
            const canvas = document.createElement('canvas');
            const maxDim = 960;
            let width = img.width;
            let height = img.height;
            if (width > maxDim || height > maxDim) {
                if (width > height) {
                    height = Math.round((height * maxDim) / width);
                    width = maxDim;
                } else {
                    width = Math.round((width * maxDim) / height);
                    height = maxDim;
                }
            }
            canvas.width = width;
            canvas.height = height;
            const ctx = canvas.getContext('2d');
            ctx.drawImage(img, 0, 0, width, height);
            drawWatermark(ctx, width, height);
            capturedPhoto.value = canvas.toDataURL('image/jpeg', 0.88);
            stopCamera();
            cameraError.value = '';
        };
        img.src = event.target.result;
    };
    reader.readAsDataURL(file);
    e.target.value = '';
};

const startCamera = async () => {
    if (isEarlyClockInRestricted.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Kamera Masuk Ditolak',
            html: `
                <div class="text-left text-xs space-y-2.5">
                    <p class="text-slate-700">Presensi Masuk belum dibuka untuk shift <strong>${props.clockInWindowInfo?.shift_name || props.shiftToday?.name || 'Reguler'}</strong>.</p>
                    <div class="p-3 bg-amber-50 rounded-xl border border-amber-200 text-amber-900 space-y-1">
                        <div class="flex justify-between font-bold">
                            <span>Jam Buka Presensi:</span>
                            <span class="font-mono text-blue-700">${props.clockInWindowInfo?.earliest_full_label || '--:--'}</span>
                        </div>
                        <div class="flex justify-between text-slate-500 text-[11px]">
                            <span>Jam Shift Dimulai:</span>
                            <span class="font-mono">${props.clockInWindowInfo?.shift_start || props.shiftToday?.start_time?.slice(0, 5) || '--:--'} WIB</span>
                        </div>
                        <div class="flex justify-between text-slate-500 text-[11px]">
                            <span>Batas Awal:</span>
                            <span>Maksimal ${props.clockInWindowInfo?.early_limit_minutes || 60} menit</span>
                        </div>
                    </div>
                    <p class="text-[11px] text-amber-800 text-center pt-1 font-semibold">
                        ⏳ Kamera ditolak. Silakan kembali dalam <strong>${formatEarlyLimitCountdown(liveClockInMinutesUntilOpen.value)}</strong>.
                    </p>
                </div>
            `,
            confirmButtonText: 'Mengerti',
            confirmButtonColor: '#1e3a8a',
        });
        return;
    }
    if (isEarlyClockOutRestricted.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Kamera Pulang Ditolak',
            html: `
                <div class="text-left text-xs space-y-2.5">
                    <p class="text-slate-700">Presensi Pulang belum dibuka untuk shift <strong>${props.clockOutWindowInfo?.shift_name || props.shiftToday?.name || 'Reguler'}</strong>.</p>
                    <div class="p-3 bg-rose-50 rounded-xl border border-rose-200 text-rose-900 space-y-1">
                        <div class="flex justify-between font-bold">
                            <span>Jam Buka Presensi Pulang:</span>
                            <span class="font-mono text-blue-700">${props.clockOutWindowInfo?.earliest_full_label || '--:--'}</span>
                        </div>
                        <div class="flex justify-between text-slate-500 text-[11px]">
                            <span>Jam Shift Selesai:</span>
                            <span class="font-mono">${props.clockOutWindowInfo?.shift_end || props.shiftToday?.end_time?.slice(0, 5) || '--:--'} WIB</span>
                        </div>
                    </div>
                    <p class="text-[11px] text-rose-800 text-center pt-1 font-semibold">
                        ⏳ Kamera ditolak. Silakan kembali dalam <strong>${formatEarlyLimitCountdown(liveClockOutMinutesUntilOpen.value)}</strong>.
                    </p>
                </div>
            `,
            confirmButtonText: 'Mengerti',
            confirmButtonColor: '#1e3a8a',
        });
        return;
    }
    try {
        cameraError.value = '';
        isCameraOpen.value = true;
        capturedPhoto.value = null;

        if (mediaStream) {
            mediaStream.getTracks().forEach((t) => t.stop());
            mediaStream = null;
        }

        if (!navigator?.mediaDevices?.getUserMedia) {
            cameraError.value = 'Browser tidak mendukung live stream kamera. Silakan gunakan tombol Buka Kamera HP di bawah.';
            isCameraOpen.value = false;
            return;
        }

        // Coba bertahap: (1) facingMode + ideal resolution -> (2) facingMode saja -> (3) video generic
        const constraintAttempts = [
            { video: { width: { ideal: 640 }, height: { ideal: 480 }, facingMode: cameraFacing.value }, audio: false },
            { video: { facingMode: cameraFacing.value }, audio: false },
            { video: true, audio: false },
        ];

        let stream = null;
        let lastError = null;

        for (const constraints of constraintAttempts) {
            try {
                stream = await navigator.mediaDevices.getUserMedia(constraints);
                if (stream) break;
            } catch (err) {
                lastError = err;
            }
        }

        if (!stream) {
            const errMsg = lastError?.message || 'Izin kamera ditolak atau sedang digunakan aplikasi lain.';
            cameraError.value = `Gagal membuka live kamera: ${errMsg}`;
            isCameraOpen.value = false;
            return;
        }

        mediaStream = stream;
        await nextTick();
        if (videoRef.value) {
            videoRef.value.srcObject = mediaStream;
            videoRef.value.muted = true;
            try {
                await videoRef.value.play();
            } catch (playErr) {
                console.warn('Autoplay video error:', playErr);
            }
        }
    } catch (e) {
        cameraError.value = 'Gagal mengakses kamera: ' + (e.message || e);
        isCameraOpen.value = false;
    }
};

const switchCameraFacing = () => {
    cameraFacing.value = cameraFacing.value === 'user' ? 'environment' : 'user';
    startCamera();
};

const captureSnapshot = () => {
    if (isEarlyClockInRestricted.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Kamera Masuk Ditolak',
            text: `Presensi Masuk baru dibuka pukul ${props.clockInWindowInfo?.earliest_full_label}.`,
            confirmButtonColor: '#1e3a8a',
        });
        return;
    }
    if (isEarlyClockOutRestricted.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Kamera Pulang Ditolak',
            text: `Presensi Pulang baru dibuka pukul ${props.clockOutWindowInfo?.earliest_full_label}. Jam shift Anda belum selesai.`,
            confirmButtonColor: '#1e3a8a',
        });
        return;
    }
    if (!videoRef.value || !canvasRef.value) return;

    const video = videoRef.value;
    if (video.readyState < 2 || !video.videoWidth || !video.videoHeight) {
        Swal.fire({
            icon: 'info',
            title: 'Kamera Sedang Memuat',
            text: 'Gambar kamera belum siap. Tunggu 1 detik hingga wajah terlihat jelas, lalu ambil foto lagi.',
            confirmButtonColor: '#1e3a8a',
        });
        return;
    }

    const canvas = canvasRef.value;
    const maxDim = 960;
    let width = video.videoWidth;
    let height = video.videoHeight;
    if (width > maxDim || height > maxDim) {
        if (width > height) {
            height = Math.round((height * maxDim) / width);
            width = maxDim;
        } else {
            width = Math.round((width * maxDim) / height);
            height = maxDim;
        }
    }
    canvas.width = width;
    canvas.height = height;

    const ctx = canvas.getContext('2d');
    // Mirror snapshot jika kamera depan
    if (cameraFacing.value === 'user') {
        ctx.translate(canvas.width, 0);
        ctx.scale(-1, 1);
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
        ctx.setTransform(1, 0, 0, 1, 0, 0); // reset transform
    } else {
        ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
    }

    // Bubuhkan Watermark Otentikasi Canggih
    drawWatermark(ctx, canvas.width, canvas.height);

    capturedPhoto.value = canvas.toDataURL('image/jpeg', 0.88);
    stopCamera();
};

const drawWatermark = (ctx, w, h) => {
    ctx.save();
    const barHeight = 44;
    ctx.fillStyle = 'rgba(15, 23, 42, 0.75)';
    ctx.fillRect(0, h - barHeight, w, barHeight);

    ctx.fillStyle = '#ffffff';
    ctx.font = 'bold 12px sans-serif';
    const empName = props.currentEmployee?.name || 'Karyawan';
    const serverDate = new Date(nowMs.value);
    const timeStr = `${serverDate.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta' })} ${serverDate.toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour12: false })} WIB`;
    ctx.fillText(`${empName} • ${timeStr}`, 12, h - 24);

    ctx.font = '10px sans-serif';
    ctx.fillStyle = '#38bdf8';
    const geoStr = userCoordinates.value
        ? `GPS: ${userCoordinates.value.latitude.toFixed(6)}, ${userCoordinates.value.longitude.toFixed(6)} (${attendanceType.value.toUpperCase()})`
        : `Mode: ${attendanceType.value.toUpperCase()}`;
    ctx.fillText(geoStr, 12, h - 10);
    ctx.restore();
};

const retakePhoto = () => {
    capturedPhoto.value = null;
    startCamera();
};

const stopCamera = () => {
    if (mediaStream) {
        mediaStream.getTracks().forEach((track) => track.stop());
        mediaStream = null;
    }
    isCameraOpen.value = false;
};

// Interactive Leaflet Map Instance
let mapInstance = null;
let officeMarker = null;
let userMarker = null;
let radiusCircle = null;

const toggleMapView = async () => {
    mediaView.value = 'map';
    await nextTick();
    initMap();
};

const refreshMap = () => {
    if (mapInstance && userCoordinates.value) {
        mapInstance.setView([userCoordinates.value.latitude, userCoordinates.value.longitude], 16);
    }
};

const initMap = async () => {
    const mapContainer = document.getElementById('attendance-map');
    if (!mapContainer || mapInstance) return;

    const L = await import('leaflet');
    await import('leaflet/dist/leaflet.css');

    const office = currentTargetOffice.value || props.officeLocation;
    const defaultLat = office?.latitude || -6.2088;
    const defaultLng = office?.longitude || 106.8456;

    mapInstance = L.map('attendance-map').setView([defaultLat, defaultLng], 15);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap',
        maxZoom: 19,
    }).addTo(mapInstance);

    // Marker Kantor
    if (office?.latitude && office?.longitude) {
        const officeIcon = L.divIcon({
            className: 'custom-office-pin',
            html: '<div style="background-color:#2563eb; color:white; width:28px; height:28px; border-radius:50%; display:flex; align-items:center; justify-content:center; border:2px solid white; box-shadow:0 2px 6px rgba(0,0,0,0.3); font-size:14px;">🏢</div>',
            iconSize: [28, 28],
            iconAnchor: [14, 14],
        });

        officeMarker = L.marker([office.latitude, office.longitude], { icon: officeIcon })
            .addTo(mapInstance)
            .bindPopup(`<b>${office.name}</b><br>${office.address || 'Kantor Cabang'}`);

        // Geofence Circle
        const radius = office.radius_meters || 200;
        radiusCircle = L.circle([office.latitude, office.longitude], {
            radius: radius,
            color: '#10b981',
            fillColor: '#10b981',
            fillOpacity: 0.15,
            weight: 2,
        }).addTo(mapInstance);
    }

    // Marker User
    if (userCoordinates.value) {
        const userIcon = L.divIcon({
            className: 'custom-user-pin',
            html: '<div style="background-color:#f59e0b; color:white; width:24px; height:24px; border-radius:50%; display:flex; align-items:center; justify-content:center; border:2px solid white; box-shadow:0 0 10px rgba(245,158,11,0.6); font-size:12px;">📍</div>',
            iconSize: [24, 24],
            iconAnchor: [12, 12],
        });

        userMarker = L.marker([userCoordinates.value.latitude, userCoordinates.value.longitude], { icon: userIcon })
            .addTo(mapInstance)
            .bindPopup('<b>Posisi Anda Saat Ini</b>')
            .openPopup();
    }
};

// Submitting state & validation
const isSubmitting = ref(false);

const isOutOfRadius = computed(() => {
    if (attendanceType.value !== 'wfo') return false;
    const office = currentTargetOffice.value || props.officeLocation;
    if (!office?.latitude || !office?.longitude) return false;
    if (!userCoordinates.value) return false;
    const isStrict = props.settings?.strict_radius ?? true;
    if (!isStrict) return false;
    return !isWithinRadius.value && !bypassRadiusMode.value;
});

const formatEarlyLimitCountdown = (mins) => {
    const m = Math.max(1, Number(mins || 0));
    if (m >= 60) {
        const h = Math.floor(m / 60);
        const r = m % 60;
        return r > 0 ? `${h} jam ${r} menit` : `${h} jam`;
    }
    return `${m} menit`;
};

const liveClockInMinutesUntilOpen = computed(() => {
    const earliest = props.clockInWindowInfo?.earliest_ts_ms;
    if (earliest) {
        return Math.max(0, Math.ceil((earliest - nowMs.value) / 60000));
    }
    return Math.max(0, Number(props.clockInWindowInfo?.minutes_until_open || 0));
});

const liveClockOutMinutesUntilOpen = computed(() => {
    const earliest = props.clockOutWindowInfo?.earliest_ts_ms;
    if (earliest) {
        return Math.max(0, Math.ceil((earliest - nowMs.value) / 60000));
    }
    return Math.max(0, Number(props.clockOutWindowInfo?.minutes_until_open || 0));
});

const isEarlyClockInRestricted = computed(() => {
    if (props.todayAttendance?.clock_in) return false;
    if (props.todaySchedule?.status === 'off' || attendanceType.value === 'lembur') return false;
    if (can('attendance_bypass_early_restriction') || hasRole('admin') || hasRole('super admin') || hasRole('superadmin') || can('attendances_manage')) return false;
    if (props.clockInWindowInfo && props.clockInWindowInfo.enabled && !props.clockInWindowInfo.is_open) {
        if (props.clockInWindowInfo.earliest_ts_ms && nowMs.value >= props.clockInWindowInfo.earliest_ts_ms) {
            return false;
        }
        return true;
    }
    return false;
});

const isEarlyClockOutRestricted = computed(() => {
    if (!props.todayAttendance?.clock_in || props.todayAttendance?.clock_out) return false;
    if (attendanceType.value === 'lembur' || attendanceType.value === 'dinas_luar') return false;
    if (can('attendance_bypass_early_restriction') || hasRole('admin') || hasRole('super admin') || hasRole('superadmin') || can('attendances_manage')) return false;
    if (props.clockOutWindowInfo && props.clockOutWindowInfo.enabled && !props.clockOutWindowInfo.is_open) {
        if (props.clockOutWindowInfo.earliest_ts_ms && nowMs.value >= props.clockOutWindowInfo.earliest_ts_ms) {
            return false;
        }
        return true;
    }
    return false;
});

const canSubmitClockIn = computed(() => {
    const needPhoto = props.settings?.require_photo ?? true;
    if (needPhoto && !capturedPhoto.value) return false;
    if (props.todayAttendance?.clock_in) return false;
    if (isOutOfRadius.value) return false;
    if (isEarlyClockInRestricted.value) return false;
    return true;
});

const canSubmitClockOut = computed(() => {
    const needPhoto = props.settings?.require_photo ?? true;
    if (needPhoto && !capturedPhoto.value) return false;
    if (!props.todayAttendance?.clock_in || props.todayAttendance?.clock_out) return false;
    if (isOutOfRadius.value) return false;
    if (isEarlyClockOutRestricted.value) return false;
    return true;
});

const submitClockIn = () => {
    if (!canSubmitClockIn.value) return;
    isSubmitting.value = true;

    router.post(route('attendances.clock-in'), {
        employee_id: props.currentEmployee.id,
        photo: capturedPhoto.value,
        shift_id: can('attendance_select_shift') ? (selectedShiftId.value || props.shiftToday?.id || undefined) : (props.shiftToday?.id || undefined),
        area_id: selectedAreaId.value || undefined,
        attendance_type: can('attendance_select_type') ? attendanceType.value : 'wfo',
        duty_location: can('attendance_select_type') && attendanceType.value === 'dinas_luar' ? (dutyLocation.value || undefined) : undefined,
        latitude: userCoordinates.value?.latitude || null,
        longitude: userCoordinates.value?.longitude || null,
        distance: distanceToOffice.value || 0,
        notes: attendanceNotes.value || null,
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            if (!page?.props?.flash?.error) {
                capturedPhoto.value = null;
            }
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {})[0] || 'Gagal mengirim absen masuk. Pastikan foto selfie sudah diambil.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Absen Masuk',
                text: firstErr,
                confirmButtonColor: '#e11d48',
            });
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};

const submitClockOut = () => {
    if (!canSubmitClockOut.value) return;
    isSubmitting.value = true;

    router.post(route('attendances.clock-out'), {
        employee_id: props.currentEmployee.id,
        attendance_id: props.todayAttendance?.id || undefined,
        photo: capturedPhoto.value,
        area_id: selectedAreaId.value || undefined,
        latitude: userCoordinates.value?.latitude || null,
        longitude: userCoordinates.value?.longitude || null,
        distance: distanceToOffice.value || 0,
        notes: attendanceNotes.value || null,
    }, {
        preserveScroll: true,
        onSuccess: (page) => {
            if (!page?.props?.flash?.error) {
                capturedPhoto.value = null;
            }
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {})[0] || 'Gagal mengirim absen pulang. Pastikan foto selfie sudah diambil.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Absen Pulang',
                text: firstErr,
                confirmButtonColor: '#e11d48',
            });
        },
        onFinish: () => {
            isSubmitting.value = false;
        },
    });
};

const applyQuickShift = () => {
    if (!can('attendance_select_shift')) return;
    if (!selectedShiftId.value) return;
    router.post(route('attendances.quick-assign-shift'), {
        employee_id: props.currentEmployee.id,
        shift_id: selectedShiftId.value,
    }, { preserveScroll: true });
};

const switchEmployee = (empId) => {
    router.get(route('attendances.index'), { employee_id: empId, tab: activeTab.value }, { preserveScroll: true });
};

const applyMonitoringFilter = () => {
    router.get(route('attendances.index'), { area_id: filterAreaMonitoring.value, tab: 'monitoring' }, { preserveScroll: true });
};

const changeRecapMonth = () => {
    router.get(route('attendances.index'), { month: selectedRecapMonth.value, tab: 'recap' }, { preserveScroll: true });
};

// Sinkronisasi Payroll
const syncForm = ref({
    penalty_per_minute: 1000,
    fixed_penalty_per_late: 0,
});

const executeSyncPayroll = () => {
    router.post(route('attendances.sync-payroll'), {
        month: selectedRecapMonth.value || props.monthlyRecap?.month,
        penalty_per_minute: syncForm.value.penalty_per_minute,
        fixed_penalty_per_late: syncForm.value.fixed_penalty_per_late,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            openSyncPayrollModal.value = false;
        }
    });
};

const manualAttForm = ref({
    employee_id: props.allEmployees?.[0]?.id || '',
    date: props.todayIso || '',
    shift_id: '',
    status: 'present',
    clock_in: '08:30',
    clock_out: '17:10',
    notes: 'Input / Koreksi Absen Manual Admin',
});

const submitManualAttendance = () => {
    router.post(route('attendances.admin.store'), manualAttForm.value, {
        preserveScroll: true,
        onSuccess: () => {
            openManualAttendanceModal.value = false;
        },
    });
};

// Edit Area Modal
const openEditArea = (area) => {
    editAreaModal.value = {
        id: area.id,
        name: area.name,
        latitude: area.latitude || (userCoordinates.value?.latitude || -6.2),
        longitude: area.longitude || (userCoordinates.value?.longitude || 106.8),
        radius_meters: area.radius_meters || 200,
    };
};

const useCurrentLocationForArea = () => {
    if (userCoordinates.value && editAreaModal.value) {
        editAreaModal.value.latitude = userCoordinates.value.latitude;
        editAreaModal.value.longitude = userCoordinates.value.longitude;
    } else {
        alert('Lokasi GPS belum tersedia. Nyalakan GPS terlebih dahulu.');
    }
};

const saveAreaLocation = () => {
    if (!editAreaModal.value) return;
    router.post(route('attendances.update-location'), {
        area_id: editAreaModal.value.id,
        latitude: editAreaModal.value.latitude,
        longitude: editAreaModal.value.longitude,
        radius_meters: editAreaModal.value.radius_meters,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            editAreaModal.value = null;
        }
    });
};

const deleteTodayAttendance = (att) => {
    const isSpecial = att.attendance_type === 'special_team' || String(att.id || '').startsWith('special_');
    const deleteUrl = isSpecial
        ? `/absen-khusus/attendances/${att.special_attendance_id || String(att.id).replace('special_', '')}`
        : `/attendances/${att.id}`;

    Swal.fire({
        title: 'Hapus Absen Hari Ini?',
        html: `Apakah Anda yakin ingin menghapus data presensi <b>${att.employee?.name}</b> hari ini?<br><br><span class="text-xs text-rose-600 font-semibold">Karyawan akan kembali ke status belum absen hari ini.</span>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus Data',
        cancelButtonText: 'Batal',
    }).then((res) => {
        if (res.isConfirmed) {
            router.delete(deleteUrl, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        icon: 'success',
                        title: 'Berhasil Dihapus',
                        text: 'Catatan presensi hari ini berhasil dihapus.',
                        timer: 2000,
                        showConfirmButton: false,
                    });
                },
                onError: (err) => {
                    Swal.fire('Gagal!', err?.message || 'Gagal menghapus absensi.', 'error');
                }
            });
        }
    });
};

onMounted(() => {
    updateClock();
    timerInterval = setInterval(updateClock, 1000);
    initGeolocation();
});

onUnmounted(() => {
    if (timerInterval) clearInterval(timerInterval);
    stopCamera();
    if (mapInstance) {
        mapInstance.remove();
        mapInstance = null;
    }
});
</script>
