<template>
    <div class="bg-white rounded-3xl border border-slate-200/90 shadow-xs overflow-hidden transition-all duration-300 hover:shadow-md">
        <!-- TOP ACCENT HEADER -->
        <div class="px-5 py-4 bg-slate-900 text-white flex flex-col md:flex-row md:items-center justify-between gap-3 border-b border-slate-800">
            <div class="flex flex-wrap items-center gap-2.5">
                <span class="px-2.5 py-1 bg-rose-500/20 text-rose-300 rounded-lg text-[11px] font-black tracking-wider uppercase border border-rose-500/30 flex items-center gap-1.5 shadow-xs">
                    <span class="w-2 h-2 rounded-full bg-rose-400 animate-pulse"></span>
                    ⚠️ Evaluasi Pelanggaran & Denda Presensi
                </span>

                <span class="text-xs text-slate-500">•</span>
                <span class="text-xs font-semibold text-slate-300">
                    Periode {{ data?.summary?.month_name || 'Bulan Berjalan' }}
                </span>

                <span v-if="data?.summary?.total_employees_with_penalties > 0" class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-amber-500/20 text-amber-300 border border-amber-500/30">
                    {{ data.summary.total_employees_with_penalties }} Karyawan Perlu Evaluasi
                </span>
                <span v-else class="px-2 py-0.5 rounded-md text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                    Disiplin Normal
                </span>
            </div>

            <!-- Area & Month Selector -->
            <div class="flex flex-wrap items-center gap-2 self-start md:self-auto">
                <!-- Toggle Personal vs Team if Admin/Manager has own employee record -->
                <div v-if="myStat && canSendTeguran" class="inline-flex rounded-xl bg-slate-800 p-0.5 border border-slate-700">
                    <button
                        type="button"
                        @click="viewMode = 'team'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                        :class="viewMode === 'team' ? 'bg-rose-600 text-white shadow-2xs' : 'text-slate-400 hover:text-slate-200'"
                    >
                        👥 Total Tim
                    </button>
                    <button
                        type="button"
                        @click="viewMode = 'personal'"
                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold transition cursor-pointer"
                        :class="viewMode === 'personal' ? 'bg-blue-600 text-white shadow-2xs' : 'text-slate-400 hover:text-slate-200'"
                    >
                        👤 Presensi Saya
                    </button>
                </div>

                <!-- Area Filter Dropdown (if available) -->
                <div v-if="availableAreas && availableAreas.length > 0" class="flex items-center gap-1.5">
                    <select
                        :value="selectedAreaId"
                        @change="onAreaChange($event.target.value)"
                        class="bg-slate-800 text-slate-100 text-xs font-semibold rounded-xl px-3 py-1.5 border border-slate-700 hover:border-slate-600 focus:outline-hidden focus:ring-2 focus:ring-rose-500/50 focus:border-rose-500 transition shadow-inner cursor-pointer"
                        title="Filter Wilayah Evaluasi Presensi"
                    >
                        <option value="all">🌐 Semua Wilayah</option>
                        <option v-for="area in availableAreas" :key="area.id" :value="area.id">
                            📍 {{ area.name }}
                        </option>
                    </select>
                </div>

                <label class="text-[11px] text-slate-400 font-semibold uppercase tracking-wider hidden sm:inline">Pilih Bulan:</label>
                <input 
                    type="month" 
                    :value="currentMonthValue"
                    @change="onMonthChange($event.target.value)"
                    class="bg-slate-800 text-slate-100 text-xs font-semibold rounded-xl px-3 py-1.5 border border-slate-700 hover:border-slate-600 focus:outline-hidden focus:ring-2 focus:ring-rose-500/50 focus:border-rose-500 transition shadow-inner cursor-pointer"
                    title="Pilih Bulan Evaluasi Presensi"
                />
            </div>
        </div>

        <!-- MAIN BODY -->
        <div class="p-5 sm:p-6 space-y-6">
            <!-- 1. STAT CARDS ROW (4 METRICS: CERDAS MENYESUAIKAN AKUN STAF VS MANAJEMEN/SUPER ADMIN) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Card 1: Total Potongan Denda -->
                <div class="p-4 rounded-2xl bg-rose-50/60 border border-rose-100 dark:border-rose-900/40 relative overflow-hidden group hover:shadow-sm transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700">
                            {{ isPersonalView ? 'Potongan Denda Anda' : 'Total Potongan Denda' }}
                        </span>
                        <div class="w-8 h-8 rounded-xl bg-rose-100 text-rose-700 flex items-center justify-center font-bold text-sm">
                            {{ isPersonalView ? '👤' : '👥' }}
                        </div>
                    </div>
                    <div class="text-2xl font-black text-rose-900 mt-2 tracking-tight font-mono">
                        {{ formatRupiah(isPersonalView ? (myStat?.total_deduction || 0) : (data?.summary?.total_deductions_amount || 0)) }}
                    </div>
                    <div class="text-xs text-rose-600 font-semibold mt-1 flex items-center justify-between">
                        <span class="truncate max-w-[140px]">
                            {{ isPersonalView ? (myStat?.name || currentUser?.name || 'Karyawan') : `${data?.summary?.total_employees_with_penalties || 0} / ${data?.summary?.total_monitored_employees || 0} Karyawan` }}
                        </span>
                        <span :class="(isPersonalView ? (myStat?.total_deduction || 0) : (data?.summary?.total_deductions_amount || 0)) > 0 ? 'text-rose-700 font-bold' : 'text-emerald-700 font-bold'">
                            <template v-if="isPersonalView">
                                {{ (myStat?.total_deduction > 0 || myStat?.infractions_count > 0) ? `${myStat.infractions_count} Penalti` : 'Bebas Denda' }}
                            </template>
                            <template v-else>
                                {{ (data?.summary?.total_deductions_amount > 0 || data?.summary?.total_infractions_count > 0) ? `${data?.summary?.total_infractions_count || 0} Pelanggaran` : 'Bebas Denda' }}
                            </template>
                        </span>
                    </div>
                </div>

                <!-- Card 2: Keterlambatan -->
                <div class="p-4 rounded-2xl bg-amber-50/60 border border-amber-100 dark:border-amber-900/40 relative overflow-hidden group hover:shadow-sm transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">
                            {{ isPersonalView ? 'Keterlambatan Anda' : 'Total Keterlambatan' }}
                        </span>
                        <div class="w-8 h-8 rounded-xl bg-amber-100 text-amber-700 flex items-center justify-center font-bold text-sm">
                            ⏱️
                        </div>
                    </div>
                    <div class="text-2xl font-black text-amber-900 mt-2 tracking-tight">
                        {{ isPersonalView ? (myStat?.lates || 0) : (data?.summary?.total_lates_count || 0) }} <span class="text-sm font-bold text-amber-700">Kejadian</span>
                    </div>
                    <div class="text-xs text-amber-700 mt-1 flex items-center justify-between">
                        <span>Akumulasi: <b>{{ isPersonalView ? (myStat?.late_minutes || 0) : (data?.summary?.total_late_minutes || 0) }} mnt</b></span>
                        <span class="font-bold text-amber-800 font-mono">
                            {{ formatRupiah(isPersonalView ? (myStat?.late_deduction || 0) : (data?.summary?.total_late_deductions || 0)) }}
                        </span>
                    </div>
                </div>

                <!-- Card 3: Lupa Absen Pulang & Cepat -->
                <div class="p-4 rounded-2xl bg-purple-50/60 border border-purple-100 dark:border-purple-900/40 relative overflow-hidden group hover:shadow-sm transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-purple-700">Tanpa Pulang / Cepat</span>
                        <div class="w-8 h-8 rounded-xl bg-purple-100 text-purple-700 flex items-center justify-center font-bold text-sm">
                            🚪
                        </div>
                    </div>
                    <div class="text-2xl font-black text-purple-900 mt-2 tracking-tight">
                        {{ isPersonalView ? ((myStat?.missing_outs || 0) + (myStat?.early_leaves || 0)) : ((data?.summary?.total_missing_outs_count || 0) + (data?.summary?.total_early_leaves_count || 0)) }} <span class="text-sm font-bold text-purple-700">Kejadian</span>
                    </div>
                    <div class="text-xs text-purple-700 mt-1 flex items-center justify-between">
                        <span>{{ isPersonalView ? (myStat?.missing_outs || 0) : (data?.summary?.total_missing_outs_count || 0) }} No-Out · {{ isPersonalView ? (myStat?.early_leaves || 0) : (data?.summary?.total_early_leaves_count || 0) }} Cepat</span>
                        <span class="font-bold text-purple-800 font-mono">
                            {{ formatRupiah(isPersonalView ? ((myStat?.missing_out_deduction || 0) + (myStat?.early_leave_deduction || 0)) : ((data?.summary?.total_missing_out_deductions || 0) + (data?.summary?.total_early_leave_deductions || 0))) }}
                        </span>
                    </div>
                </div>

                <!-- Card 4: Alpha / Sakit Tanpa Surat / Izin -->
                <div class="p-4 rounded-2xl bg-slate-50 border border-slate-200/80 relative overflow-hidden group hover:shadow-sm transition">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-600">Alpha / Sakit / Izin</span>
                        <div class="w-8 h-8 rounded-xl bg-slate-200 text-slate-700 flex items-center justify-center font-bold text-sm">
                            ❌
                        </div>
                    </div>
                    <div class="text-2xl font-black text-slate-900 mt-2 tracking-tight">
                        {{ isPersonalView ? ((myStat?.alphas || 0) + (myStat?.sick_no_cert || 0) + (myStat?.permits || 0)) : ((data?.summary?.total_alphas_count || 0) + (data?.summary?.total_sick_no_cert_count || 0) + (data?.summary?.total_permits_count || 0)) }} <span class="text-sm font-bold text-slate-500">Hari</span>
                    </div>
                    <div class="text-xs text-slate-600 mt-1 flex items-center justify-between">
                        <span>
                            {{ isPersonalView ? (myStat?.alphas || 0) : (data?.summary?.total_alphas_count || 0) }} Alpha ·
                            {{ isPersonalView ? (myStat?.sick_no_cert || 0) : (data?.summary?.total_sick_no_cert_count || 0) }} Sakit ·
                            {{ isPersonalView ? (myStat?.permits || 0) : (data?.summary?.total_permits_count || 0) }} Izin
                        </span>
                        <span class="font-bold text-rose-700 font-mono">
                            {{ formatRupiah(isPersonalView ? ((myStat?.alpha_deduction || 0) + (myStat?.sick_no_cert_deduction || 0) + (myStat?.permit_deduction || 0)) : ((data?.summary?.total_alpha_deductions || 0) + (data?.summary?.total_sick_no_cert_deductions || 0) + (data?.summary?.total_permit_deductions || 0))) }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- 2. PAPAN PERINGKAT ABSEN TERBURUK (TABEL DAFTAR KARYAWAN) -->
            <div class="space-y-3">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <h4 class="text-sm font-black text-slate-900 uppercase tracking-tight flex items-center gap-1.5">
                            <span>📉</span>
                            <span>Papan Peringkat Absen Terburuk (Pelanggaran Tertinggi)</span>
                        </h4>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                            Evaluasi Disiplin
                        </span>
                    </div>
                    <span class="text-[11px] text-slate-400 font-medium hidden sm:inline">
                        Diurutkan dari total denda potongan & pelanggaran tertinggi
                    </span>
                </div>

                <!-- List/Table -->
                <div v-if="hasInfractions" class="space-y-2.5">
                    <div 
                        v-for="(emp, idx) in paginatedEmployees"
                        :key="emp.id"
                        class="p-4 rounded-2xl border transition-all duration-200 bg-white hover:bg-slate-50/80 shadow-2xs flex flex-col md:flex-row md:items-center justify-between gap-4"
                        :class="[
                            isCurrentUser(emp) ? 'ring-2 ring-blue-400 bg-blue-50/20' : '',
                            rankOffset + idx === 0 ? 'border-rose-300 ring-1 ring-rose-300/40 bg-rose-50/15' :
                            rankOffset + idx === 1 ? 'border-amber-300/80 bg-amber-50/10' :
                            'border-slate-200/80'
                        ]"
                    >
                        <!-- Left: Rank Badge + Avatar + Info -->
                        <div class="flex items-center gap-3.5 min-w-0 md:w-1/3">
                            <!-- Rank Number -->
                            <div 
                                class="w-8 h-8 rounded-xl font-black text-xs flex items-center justify-center shrink-0 shadow-2xs"
                                :class="[
                                    rankOffset + idx === 0 ? 'bg-rose-600 text-white shadow-rose-500/25 ring-2 ring-rose-200' :
                                    rankOffset + idx === 1 ? 'bg-amber-500 text-white shadow-amber-500/25' :
                                    rankOffset + idx === 2 ? 'bg-orange-500 text-white' :
                                    'bg-slate-100 text-slate-600'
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
                                <div class="flex items-center gap-2">
                                    <h5 class="text-sm font-bold text-slate-900 truncate">
                                        {{ emp.name }}
                                    </h5>
                                    <span v-if="isCurrentUser(emp)" class="px-1.5 py-0.5 rounded text-[9px] font-black bg-blue-100 text-blue-800 border border-blue-200 shrink-0">
                                        Anda
                                    </span>
                                    <span v-if="rankOffset + idx === 0" class="px-1.5 py-0.2 rounded text-[9px] font-black bg-rose-100 text-rose-800 border border-rose-200 shrink-0">
                                        TERBURUK #1
                                    </span>
                                </div>
                                <div class="text-xs text-slate-500 flex items-center gap-1.5 mt-0.5 truncate">
                                    <span class="font-semibold text-slate-700">{{ emp.position }}</span>
                                    <span>•</span>
                                    <span>{{ emp.branch }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Center: Breakdown Pelanggaran -->
                        <div class="flex flex-wrap items-center gap-2.5 text-xs md:flex-1">
                            <!-- Kehadiran -->
                            <div class="px-2.5 py-1 rounded-xl bg-slate-100 text-slate-700">
                                <span class="text-[10px] text-slate-400 font-bold block">HADIR</span>
                                <span class="font-bold">{{ emp.presents }}/{{ emp.target_days }} Hari</span>
                            </div>

                            <!-- Telat -->
                            <div class="px-2.5 py-1 rounded-xl" :class="emp.lates > 0 ? 'bg-amber-100/70 text-amber-800' : 'bg-slate-50 text-slate-400'">
                                <span class="text-[10px] font-bold block" :class="emp.lates > 0 ? 'text-amber-700' : 'text-slate-400'">TELAT</span>
                                <span class="font-bold">{{ emp.lates }}x ({{ emp.late_minutes }}m)</span>
                            </div>

                            <!-- Lupa Pulang -->
                            <div class="px-2.5 py-1 rounded-xl" :class="emp.missing_outs > 0 ? 'bg-purple-100/70 text-purple-800' : 'bg-slate-50 text-slate-400'">
                                <span class="text-[10px] font-bold block" :class="emp.missing_outs > 0 ? 'text-purple-700' : 'text-slate-400'">NO-OUT</span>
                                <span class="font-bold">{{ emp.missing_outs }}x</span>
                            </div>

                            <!-- Pulang Cepat (Tampil jika > 0) -->
                            <div v-if="emp.early_leaves > 0" class="px-2.5 py-1 rounded-xl bg-indigo-100/70 text-indigo-800">
                                <span class="text-[10px] font-bold block text-indigo-700">CEPAT</span>
                                <span class="font-bold">{{ emp.early_leaves }}x</span>
                            </div>

                            <!-- Sakit Tanpa Surat Dokter (Tampil jika > 0) -->
                            <div v-if="emp.sick_no_cert > 0" class="px-2.5 py-1 rounded-xl bg-orange-100/70 text-orange-800">
                                <span class="text-[10px] font-bold block text-orange-700">SAKIT (TANPA SURAT)</span>
                                <span class="font-bold">{{ emp.sick_no_cert }} Hari</span>
                            </div>

                            <!-- Izin Tidak Masuk (Tampil jika > 0) -->
                            <div v-if="emp.permits > 0" class="px-2.5 py-1 rounded-xl bg-blue-100/70 text-blue-800">
                                <span class="text-[10px] font-bold block text-blue-700">IZIN</span>
                                <span class="font-bold">{{ emp.permits }} Hari</span>
                            </div>

                            <!-- Alpha -->
                            <div class="px-2.5 py-1 rounded-xl" :class="emp.alphas > 0 ? 'bg-rose-100/70 text-rose-800' : 'bg-slate-50 text-slate-400'">
                                <span class="text-[10px] font-bold block" :class="emp.alphas > 0 ? 'text-rose-700' : 'text-slate-400'">ALPHA</span>
                                <span class="font-bold">{{ emp.alphas }} Hari</span>
                            </div>

                            <!-- Skor Kehadiran -->
                            <div class="px-2.5 py-1 rounded-xl bg-slate-100 text-slate-700">
                                <span class="text-[10px] text-slate-400 font-bold block">SKOR</span>
                                <span class="font-black" :class="emp.score < 70 ? 'text-rose-600' : 'text-amber-600'">{{ emp.score }}%</span>
                            </div>
                        </div>

                        <!-- Right: Total Denda & WhatsApp Action -->
                        <div class="flex items-center justify-between md:justify-end gap-3 shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-slate-100">
                            <div class="text-right">
                                <span class="text-[10px] font-bold text-rose-500 uppercase tracking-wider block">Potongan Denda</span>
                                <span class="text-base font-black text-rose-700 font-mono">
                                    {{ formatRupiah(emp.total_deduction) }}
                                </span>
                            </div>

                            <a 
                                v-if="canSendTeguran && emp.phone && emp.phone !== '-' && !isCurrentUser(emp)"
                                :href="getWhatsAppTeguranLink(emp)"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition flex items-center gap-1 shadow-2xs"
                                title="Kirim Pesan Teguran Sopan via WhatsApp"
                            >
                                <span>💬</span>
                                <span>Teguran WA</span>
                            </a>
                        </div>
                    </div>
                </div>

                <nav v-if="hasInfractions" aria-label="Halaman peringkat absensi" class="flex flex-wrap items-center justify-between gap-3 text-xs text-slate-600">
                    <span>Menampilkan {{ rankOffset + 1 }}–{{ rankOffset + paginatedEmployees.length }} dari {{ worstEmployeesWithInfractions.length }} karyawan</span>
                    <div v-if="totalPages > 1" class="flex items-center gap-2">
                        <button type="button" class="rounded-lg border border-slate-200 px-3 py-1.5 font-bold disabled:opacity-40" :disabled="currentPage <= 1" @click="currentPage--">Sebelumnya</button>
                        <span>Halaman {{ currentPage }} dari {{ totalPages }}</span>
                        <button type="button" class="rounded-lg border border-slate-200 px-3 py-1.5 font-bold disabled:opacity-40" :disabled="currentPage >= totalPages" @click="currentPage++">Berikutnya</button>
                    </div>
                </nav>

                <!-- Empty State (Jika Semua Karyawan Tertib Presensi) -->
                <div v-if="!hasInfractions" class="p-8 text-center rounded-2xl border border-dashed border-emerald-200 bg-emerald-50/40 text-emerald-800 space-y-2">
                    <div class="w-12 h-12 rounded-2xl bg-emerald-100 text-emerald-700 flex items-center justify-center mx-auto text-2xl">
                        🎖️
                    </div>
                    <h5 class="text-sm font-black text-emerald-900">
                        Seluruh Karyawan Tertib Presensi!
                    </h5>
                    <p class="text-xs text-emerald-700 max-w-md mx-auto">
                        Tidak ditemukan pelanggaran keterlambatan, alpha, atau lupa absen pulang untuk periode {{ data?.summary?.month_name || 'ini' }}. Disiplin kerja berjalan dengan sangat baik.
                    </p>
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

const currentMonthValue = computed(() => {
    return props.worstMonth || props.data?.summary?.month || props.data?.selectedMonth || (new Date()).toISOString().slice(0, 7);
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
