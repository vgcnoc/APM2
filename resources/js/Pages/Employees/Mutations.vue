<template>
    <AppLayout
        title="Surat Mutasi, Wilayah, Jadwal & Gaji Pegawai"
        subtitle="Penerbitan SK Mutasi resmi sekaligus sinkronisasi otomatis Tanggal Mutasi, Area Kerja, Jadwal Roster Shift, Manajemen User & Gaji Pokok (Khusus HRD & Finance)"
    >
        <div class="space-y-6">
            <!-- Banner Informasi Sinkronisasi Cerdas -->
            <div class="p-4 rounded-2xl bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white shadow-lg border border-indigo-500/30 flex flex-col md:flex-row md:items-center justify-between gap-4">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 flex items-center justify-center text-xl shrink-0 shadow-inner">
                        📜
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-sm sm:text-base font-extrabold tracking-tight text-white">
                                Pusat Penerbitan SK Mutasi, Pemindahan Area, Jadwal Kerja &amp; Penyesuaian Gaji
                            </h3>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-400/20 text-amber-300 border border-amber-400/40">
                                Otoritas Khusus HRD &amp; Finance
                            </span>
                        </div>
                        <p class="text-xs text-indigo-200/90 mt-0.5 leading-relaxed">
                            Setiap SK Mutasi yang diterbitkan otomatis memperbarui <b>Tanggal Mutasi</b>, <b>Area &amp; Geofence Presensi</b>, <b>Shift &amp; Jadwal Kerja (Roster)</b>, <b>Role Manajemen User</b>, serta <b>Gaji Pokok Payroll</b> secara real-time.
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <Link
                        href="/employees"
                        class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/15 transition-all flex items-center gap-1.5"
                    >
                        <span>👥 Data Karyawan</span>
                    </Link>
                    <Link
                        v-if="can('menu_work_schedules')"
                        href="/work-schedules"
                        class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/15 transition-all flex items-center gap-1.5"
                    >
                        <span>🗓️ Jadwal Roster</span>
                    </Link>
                    <Link
                        v-if="can('menu_users')"
                        href="/users"
                        class="px-3 py-2 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold border border-white/15 transition-all flex items-center gap-1.5"
                    >
                        <span>🔑 Manajemen User</span>
                    </Link>
                    <button
                        v-if="can('hr_mutations_create')"
                        type="button"
                        @click="openCreateModal()"
                        class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-blue-500 to-indigo-600 hover:from-blue-600 hover:to-indigo-700 text-white text-xs sm:text-sm font-extrabold shadow-md shadow-indigo-500/30 transition-all flex items-center gap-2 cursor-pointer active:scale-95"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4" />
                        </svg>
                        <span>Buat SK Mutasi Baru</span>
                    </button>
                </div>
            </div>

            <!-- KPI Summary Cards -->
            <div v-if="can('hr_mutations_card_stats')" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4">
                <!-- 1. Total SK Mutasi -->
                <div
                    @click="setTypeFilter('')"
                    class="bg-white p-4 rounded-2xl border-2 transition-all cursor-pointer shadow-xs"
                    :class="!filterType ? 'border-blue-500 ring-2 ring-blue-500/15' : 'border-slate-200/80 hover:border-blue-400'"
                >
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-blue-100 text-blue-600 flex items-center justify-center font-bold text-lg shrink-0">
                            📄
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Total SK Mutasi</p>
                            <p class="text-2xl font-black text-slate-900">{{ stats?.total ?? 0 }}</p>
                        </div>
                    </div>
                </div>

                <!-- 2. Mutasi Pindah Wilayah -->
                <div
                    @click="setTypeFilter('area')"
                    class="bg-white p-4 rounded-2xl border-2 transition-all cursor-pointer shadow-xs"
                    :class="filterType === 'area' ? 'border-emerald-500 ring-2 ring-emerald-500/15' : 'border-slate-200/80 hover:border-emerald-400'"
                >
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center font-bold text-lg shrink-0">
                            🗺️
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pindah Area / Cabang</p>
                            <p class="text-2xl font-black text-emerald-700">{{ stats?.area_changed ?? 0 }}</p>
                        </div>
                    </div>
                </div>

                <!-- 3. Perubahan Gaji -->
                <div
                    @click="setTypeFilter('salary')"
                    class="bg-white p-4 rounded-2xl border-2 transition-all cursor-pointer shadow-xs"
                    :class="filterType === 'salary' ? 'border-amber-500 ring-2 ring-amber-500/15' : 'border-slate-200/80 hover:border-amber-400'"
                >
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-amber-100 text-amber-600 flex items-center justify-center font-bold text-lg shrink-0">
                            💰
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Penyesuaian Gaji</p>
                            <p class="text-2xl font-black text-amber-700">{{ stats?.salary_changed ?? 0 }}</p>
                        </div>
                    </div>
                </div>

                <!-- 4. Jabatan, Role & Jadwal Kerja -->
                <div
                    @click="setTypeFilter('position')"
                    class="bg-white p-4 rounded-2xl border-2 transition-all cursor-pointer shadow-xs"
                    :class="filterType === 'position' ? 'border-purple-500 ring-2 ring-purple-500/15' : 'border-slate-200/80 hover:border-purple-400'"
                >
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-purple-100 text-purple-600 flex items-center justify-center font-bold text-lg shrink-0">
                            🎖️
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Jabatan &amp; Role User</p>
                            <p class="text-2xl font-black text-purple-700">{{ stats?.position_changed ?? 0 }}</p>
                        </div>
                    </div>
                </div>

                <!-- 5. Akumulasi Selisih Gaji -->
                <div class="bg-white p-4 rounded-2xl border-2 border-slate-200/80 shadow-xs">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-indigo-100 text-indigo-600 flex items-center justify-center font-bold text-lg shrink-0">
                            📈
                        </div>
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Net Penyesuaian Gaji</p>
                            <p
                                class="text-base font-black font-mono truncate"
                                :class="(stats?.total_salary_delta ?? 0) >= 0 ? 'text-emerald-700' : 'text-rose-700'"
                            >
                                {{ (stats?.total_salary_delta ?? 0) >= 0 ? '+' : '-' }}Rp {{ formatNumber(Math.abs(stats?.total_salary_delta ?? 0)) }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Filter & Search Bar -->
            <div v-if="can('hr_mutations_filter')" class="bg-white p-4 sm:p-5 rounded-2xl shadow-xs border border-slate-200/80 space-y-3">
                <div class="flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3">
                    <!-- Search Input -->
                    <div class="relative flex-1 min-w-[240px]">
                        <input
                            v-model="search"
                            type="text"
                            @input="debouncedApplyFilters"
                            @keyup.enter="applyFiltersNow"
                            placeholder="Cari Nomor SK, nama pegawai, IAK, area, jabatan, role, shift, alasan..."
                            class="w-full pl-10 pr-9 py-2.5 rounded-xl border border-slate-200 bg-slate-50/70 text-xs sm:text-sm font-medium text-slate-900 focus:bg-white focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20"
                        />
                        <svg class="w-4 h-4 text-slate-400 absolute left-3.5 top-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                        </svg>
                        <button
                            v-if="search"
                            type="button"
                            @click="search = ''; applyFiltersNow()"
                            class="absolute right-3 top-2.5 text-slate-400 hover:text-slate-700 p-0.5"
                        >
                            ✕
                        </button>
                    </div>

                    <!-- Dropdown & Date Filters -->
                    <div class="flex flex-wrap items-center gap-2">
                        <select
                            v-model="filterType"
                            @change="applyFiltersNow"
                            class="rounded-xl border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800 py-2.5 pl-3 pr-8"
                        >
                            <option value="">Semua Jenis SK Mutasi</option>
                            <option value="combined">🔄 Mutasi Terpadu (Area, Jabatan, Jadwal &amp; Gaji)</option>
                            <option value="area">🗺️ Mutasi Wilayah / Cabang</option>
                            <option value="salary">💰 Penyesuaian Gaji Pokok</option>
                            <option value="position">🎖️ Mutasi Jabatan &amp; Role User</option>
                            <option value="schedule">🗓️ Perubahan Shift &amp; Jadwal Kerja</option>
                        </select>

                        <select
                            v-model="filterArea"
                            @change="applyFiltersNow"
                            class="rounded-xl border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800 py-2.5 pl-3 pr-8"
                        >
                            <option value="">Semua Wilayah / Area</option>
                            <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>

                        <select
                            v-model="filterEmployee"
                            @change="applyFiltersNow"
                            class="rounded-xl border-slate-200 bg-slate-50 text-xs font-semibold text-slate-800 py-2.5 pl-3 pr-8 max-w-[200px]"
                        >
                            <option value="">Semua Pegawai</option>
                            <option v-for="e in employees" :key="e.id" :value="e.id">{{ e.name }}</option>
                        </select>

                        <!-- Filter Rentang Tanggal Mutasi -->
                        <div class="flex items-center gap-1.5 bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5">
                            <span class="text-[10px] font-extrabold text-slate-500 uppercase">Tgl Mutasi:</span>
                            <input
                                v-model="filterDateFrom"
                                type="date"
                                @change="applyFiltersNow"
                                class="border-0 bg-transparent text-xs font-bold text-slate-800 p-0 focus:ring-0"
                                title="Dari Tanggal Mutasi"
                            />
                            <span class="text-slate-400 text-xs">-</span>
                            <input
                                v-model="filterDateTo"
                                type="date"
                                @change="applyFiltersNow"
                                class="border-0 bg-transparent text-xs font-bold text-slate-800 p-0 focus:ring-0"
                                title="Sampai Tanggal Mutasi"
                            />
                        </div>

                        <button
                            v-if="hasActiveFilter"
                            type="button"
                            @click="resetFilters"
                            class="px-3 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-xs font-bold transition-colors cursor-pointer"
                        >
                            ✕ Reset
                        </button>
                    </div>
                </div>
            </div>

            <!-- Tabel Riwayat SK Mutasi Pegawai -->
            <div class="bg-white rounded-2xl shadow-xs border border-slate-200/80 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-200/80 text-[11px] font-extrabold text-slate-700 uppercase tracking-wider">
                                <th class="py-3.5 px-4">Nomor SK &amp; Tanggal Mutasi</th>
                                <th class="py-3.5 px-4">Pegawai</th>
                                <th class="py-3.5 px-4">Perubahan Area / Wilayah</th>
                                <th class="py-3.5 px-4">Jabatan, Role &amp; Jadwal Kerja</th>
                                <th class="py-3.5 px-4 text-right">Perubahan Gaji Pokok</th>
                                <th class="py-3.5 px-4">Alasan &amp; Otorisasi</th>
                                <th class="py-3.5 px-4 text-right">Aksi &amp; Cetak SK</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs">
                            <tr
                                v-for="m in mutations.data"
                                :key="m.id"
                                class="hover:bg-slate-50/80 transition-colors"
                            >
                                <!-- 1. Nomor SK & Tanggal Mutasi -->
                                <td class="py-4 px-4 align-top">
                                    <div class="font-mono font-black text-blue-700 text-xs">
                                        {{ m.mutation_number }}
                                    </div>
                                    <div class="mt-1">
                                        <span :class="mutationTypeBadgeClass(m.mutation_type)" class="px-2 py-0.5 rounded-md text-[10px] font-extrabold border inline-block">
                                            {{ m.mutation_type_label }}
                                        </span>
                                    </div>
                                    <div class="mt-1.5 space-y-1">
                                        <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-blue-50 text-blue-900 border border-blue-200 text-[11px] font-extrabold">
                                            <span>📅 Tgl Mutasi: {{ formatDate(m.effective_date) }}</span>
                                        </div>
                                        <div class="text-[10px] text-slate-500">
                                            🖊️ Tgl Terbit SK: {{ formatDate(m.letter_date) }}
                                        </div>
                                    </div>
                                </td>

                                <!-- 2. Pegawai -->
                                <td class="py-4 px-4 align-top">
                                    <div class="flex items-start gap-2.5">
                                        <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-700 text-white font-bold text-xs flex items-center justify-center shrink-0 overflow-hidden shadow-xs">
                                            <img v-if="m.employee?.photo" :src="`/storage/${m.employee.photo}`" class="w-full h-full object-cover" alt="" />
                                            <span v-else>{{ m.employee?.name?.charAt(0)?.toUpperCase() || 'P' }}</span>
                                        </div>
                                        <div class="min-w-0">
                                            <p class="font-extrabold text-slate-900 text-xs sm:text-sm leading-tight">
                                                {{ m.employee?.name || 'Pegawai Terhapus' }}
                                            </p>
                                            <p v-if="m.employee?.iak_number" class="text-[11px] font-mono text-slate-500 mt-0.5">
                                                IAK: {{ m.employee.iak_number }}
                                            </p>
                                            <span class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                                ✓ Tersinkron Payroll, User &amp; Roster
                                            </span>
                                        </div>
                                    </div>
                                </td>

                                <!-- 3. Perubahan Area / Wilayah -->
                                <td class="py-4 px-4 align-top">
                                    <div v-if="m.is_area_changed" class="space-y-1">
                                        <div class="flex items-center gap-1.5 text-[11px] text-slate-500">
                                            <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 line-through">{{ m.old_area_name || 'Belum Diset' }}</span>
                                            <span class="text-slate-400 font-bold">→</span>
                                        </div>
                                        <div class="inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-emerald-50 text-emerald-800 border border-emerald-200 font-extrabold text-xs">
                                            <span>📍</span>
                                            <span>{{ m.new_area_name || 'Belum Diset' }}</span>
                                        </div>
                                        <div v-if="m.new_allowed_areas_names && m.new_allowed_areas_names.length > 0" class="text-[10px] text-slate-500 mt-0.5">
                                            🔒 Presensi: <b class="text-slate-700">{{ m.new_allowed_areas_names.join(', ') }}</b>
                                        </div>
                                    </div>
                                    <div v-else class="text-xs text-slate-600">
                                        <div class="font-semibold text-slate-800">📍 {{ m.new_area_name || m.old_area_name || '-' }}</div>
                                        <span class="text-[10px] text-slate-400 italic">Area tetap (tidak berubah)</span>
                                    </div>
                                </td>

                                <!-- 4. Perubahan Jabatan, Role User & Jadwal Kerja -->
                                <td class="py-4 px-4 align-top space-y-1.5">
                                    <div v-if="m.is_position_changed" class="space-y-0.5">
                                        <div class="text-[11px] text-slate-400 line-through">
                                            {{ m.old_position || '-' }} ({{ m.old_employee_type || 'Tetap' }})
                                        </div>
                                        <div class="font-extrabold text-purple-800 bg-purple-50 border border-purple-200 px-2 py-0.5 rounded-lg inline-block">
                                            🎖️ {{ m.new_position || '-' }} ({{ m.new_employee_type || 'Tetap' }})
                                        </div>
                                    </div>
                                    <div v-else class="text-xs">
                                        <span class="font-bold text-slate-800">{{ m.new_position || m.old_position || '-' }}</span>
                                        <span class="text-[10px] text-slate-500 ml-1">({{ m.new_employee_type || 'Tetap' }})</span>
                                    </div>

                                    <!-- Badge Role Manajemen User -->
                                    <div v-if="m.is_role_changed" class="pt-1 border-t border-slate-100 space-y-0.5">
                                        <div class="text-[10px] text-slate-400 line-through uppercase">
                                            Role Lama: {{ m.old_user_role || '-' }}
                                        </div>
                                        <div class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-800 border border-indigo-200 text-[10px] font-extrabold uppercase">
                                            <span>🔑 Role User: {{ m.new_user_role }}</span>
                                        </div>
                                    </div>
                                    <div v-else-if="m.new_user_role || m.old_user_role" class="text-[10px] text-slate-500">
                                        🔑 Role User: <b class="uppercase text-slate-700">{{ m.new_user_role || m.old_user_role }}</b>
                                    </div>

                                    <!-- Badge Shift & Jadwal Kerja -->
                                    <div v-if="m.new_shift_name || m.work_schedule_label" class="pt-1 border-t border-slate-100 space-y-0.5">
                                        <div v-if="m.is_shift_changed" class="text-[10px] text-slate-400 line-through">
                                            {{ m.old_shift_name }}
                                        </div>
                                        <div v-if="m.new_shift_name" class="text-[11px] font-extrabold text-sky-800 flex items-center gap-1">
                                            <span>⏰</span>
                                            <span>{{ m.new_shift_name }}</span>
                                        </div>
                                        <div v-if="m.work_schedule_label" class="text-[10px] text-slate-600 font-semibold">
                                            🗓️ {{ m.work_schedule_label }}
                                        </div>
                                    </div>
                                </td>

                                <!-- 5. Perubahan Gaji Pokok -->
                                <td class="py-4 px-4 align-top text-right font-mono">
                                    <div v-if="m.is_salary_changed" class="space-y-1">
                                        <div class="text-[11px] text-slate-400 line-through">
                                            Rp {{ formatNumber(m.old_base_salary) }}
                                        </div>
                                        <div class="text-xs sm:text-sm font-black text-slate-900">
                                            Rp {{ formatNumber(m.new_base_salary) }}
                                        </div>
                                        <div>
                                            <span
                                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border inline-block"
                                                :class="Number(m.salary_diff) >= 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                                            >
                                                {{ Number(m.salary_diff) >= 0 ? '▲ +' : '▼ -' }}Rp {{ formatNumber(Math.abs(m.salary_diff)) }}
                                            </span>
                                        </div>
                                    </div>
                                    <div v-else>
                                        <div class="text-xs font-bold text-slate-800">
                                            Rp {{ formatNumber(m.new_base_salary) }}
                                        </div>
                                        <div class="text-[10px] font-sans text-slate-400 italic">Gaji tetap</div>
                                    </div>
                                </td>

                                <!-- 6. Alasan & Status TTD -->
                                <td class="py-4 px-4 align-top max-w-[220px]">
                                    <p class="font-bold text-slate-800 line-clamp-2" :title="m.reason">
                                        {{ m.reason || '-' }}
                                    </p>
                                    <p v-if="m.decisions_notes" class="text-[11px] text-slate-500 mt-0.5 line-clamp-1" :title="m.decisions_notes">
                                        Catatan: {{ m.decisions_notes }}
                                    </p>
                                    <div class="flex flex-wrap items-center gap-1 mt-2">
                                        <span
                                            class="px-1.5 py-0.5 rounded text-[10px] font-bold border"
                                            :class="m.approver_signature ? 'bg-blue-50 text-blue-700 border-blue-200' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                        >
                                            {{ m.approver_signature ? '✍️ TTD HRD OK' : '⌛ Belum TTD HRD' }}
                                        </span>
                                        <span
                                            class="px-1.5 py-0.5 rounded text-[10px] font-bold border"
                                            :class="m.employee_signature ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200'"
                                        >
                                            {{ m.employee_signature ? '✍️ TTD Pegawai OK' : '⌛ Belum TTD Pegawai' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- 7. Aksi & Cetak SK -->
                                <td class="py-4 px-4 align-top text-right">
                                    <div class="flex items-center justify-end gap-1.5 flex-wrap">
                                        <!-- Cetak & TTD SK (Buka Halaman Print Resmi) -->
                                        <a
                                            v-if="can('hr_mutations_print')"
                                            :href="`/employee-mutations/${m.id}/print`"
                                            target="_blank"
                                            class="px-2.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs shadow-xs transition-all inline-flex items-center gap-1"
                                            title="Buka & Cetak Surat Keputusan (SK) Mutasi + Tanda Tangan Digital"
                                        >
                                            <span>🖨️ Cetak SK</span>
                                        </a>

                                        <!-- Download PDF -->
                                        <a
                                            v-if="can('hr_mutations_print')"
                                            :href="`/employee-mutations/${m.id}/print?mode=pdf`"
                                            class="p-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 font-bold text-xs transition-all"
                                            title="Download PDF SK Mutasi"
                                        >
                                            📥
                                        </a>

                                        <!-- Edit SK Mutasi -->
                                        <button
                                            v-if="can('hr_mutations_edit')"
                                            type="button"
                                            @click="openEditModal(m)"
                                            class="p-1.5 rounded-xl bg-amber-50 hover:bg-amber-100 text-amber-700 border border-amber-200 transition-colors cursor-pointer"
                                            title="Edit / Koreksi SK Mutasi"
                                        >
                                            ✏️
                                        </button>

                                        <!-- Hapus / Rollback SK Mutasi -->
                                        <button
                                            v-if="can('hr_mutations_delete')"
                                            type="button"
                                            @click="openDeleteModal(m)"
                                            class="p-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 transition-colors cursor-pointer"
                                            title="Hapus / Batalkan & Rollback SK Mutasi"
                                        >
                                            🗑️
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="!mutations.data || mutations.data.length === 0">
                                <td colspan="7" class="py-14 text-center">
                                    <div class="max-w-sm mx-auto space-y-2">
                                        <div class="text-4xl">📜</div>
                                        <h4 class="text-sm font-extrabold text-slate-800">
                                            Belum Ada Surat Keputusan (SK) Mutasi Pegawai
                                        </h4>
                                        <p class="text-xs text-slate-500">
                                            Klik tombol <b>"Buat SK Mutasi Baru"</b> di kanan atas untuk menerbitkan surat mutasi wilayah kerja, jadwal shift, promosi jabatan, atau penyesuaian gaji pokok.
                                        </p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="mutations.links && mutations.data?.length > 0" class="px-6 py-4 border-t border-slate-100 flex items-center justify-between">
                    <p class="text-xs text-slate-500">
                        Menampilkan {{ mutations.from }} - {{ mutations.to }} dari {{ mutations.total }} SK Mutasi
                    </p>
                    <div class="flex gap-1">
                        <Link
                            v-for="(link, i) in mutations.links"
                            :key="i"
                            :href="link.url || '#'"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-colors"
                            :class="[
                                link.active ? 'bg-blue-600 text-white' : 'text-slate-600 hover:bg-slate-100',
                                !link.url && 'opacity-40 pointer-events-none'
                            ]"
                            v-html="link.label"
                        />
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL BUAT / EDIT SURAT KEPUTUSAN (SK) MUTASI, AREA, JADWAL & GAJI        -->
        <!-- ========================================================================= -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-slate-900/65 backdrop-blur-xs" @click="closeModal"></div>

            <div class="relative bg-white text-slate-900 rounded-3xl shadow-2xl w-full max-w-4xl overflow-hidden border border-slate-200 my-6 z-10">
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 text-white flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-500/20 border border-indigo-400/30 flex items-center justify-center text-lg">
                            📜
                        </div>
                        <div>
                            <h3 class="text-base font-extrabold text-white">
                                {{ isEdit ? `Edit SK Mutasi (${form.mutation_number})` : 'Terbitkan Surat Keputusan (SK) Mutasi, Area, Jadwal & Gaji Pegawai' }}
                            </h3>
                            <p class="text-[11px] text-indigo-200">
                                Perubahan Tanggal Mutasi, Wilayah Kerja, Jadwal Roster Shift, Role User, dan Gaji Pokok akan otomatis disinkronkan.
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="closeModal" class="p-1.5 rounded-xl text-slate-300 hover:text-white hover:bg-white/10 cursor-pointer">
                        ✕
                    </button>
                </div>

                <!-- Modal Body Form -->
                <form @submit.prevent="submitForm" class="p-5 sm:p-6 space-y-5 max-h-[82vh] overflow-y-auto bg-white text-slate-900">
                    <!-- BARIS 1: PILIH PEGAWAI & NOMOR SK -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <!-- Pilih Pegawai -->
                        <div class="md:col-span-7">
                            <label class="block text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-1.5">
                                1. Pilih Pegawai Yang Dimutasi / Disesuaikan <span class="text-rose-600">*</span>
                            </label>
                            <select
                                v-model="form.employee_id"
                                @change="onEmployeeSelected"
                                :disabled="isEdit"
                                required
                                class="w-full rounded-xl border-slate-300 bg-white text-sm font-bold text-slate-900 py-2.5 px-3 focus:border-blue-500 focus:ring-2 focus:ring-blue-500/20 disabled:bg-slate-100"
                            >
                                <option value="" disabled>-- Pilih Nama Pegawai --</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">
                                    {{ emp.name }} — {{ emp.position || 'Tanpa Jabatan' }} ({{ emp.area_name }}) • Rp {{ formatNumber(emp.base_salary) }}
                                </option>
                            </select>
                            <p v-if="form.errors.employee_id" class="text-xs text-rose-600 mt-1">{{ form.errors.employee_id }}</p>
                        </div>

                        <!-- Nomor SK Resmi -->
                        <div class="md:col-span-5">
                            <label class="block text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-1.5">
                                Nomor Surat Keputusan (SK) <span class="text-rose-600">*</span>
                            </label>
                            <input
                                v-model="form.mutation_number"
                                type="text"
                                required
                                placeholder="Otomatis: SK-MUT/2026/XI/0001"
                                class="w-full rounded-xl border-slate-300 bg-emerald-50/60 text-sm font-mono font-bold text-slate-900 py-2.5 px-3"
                            />
                            <p v-if="form.errors.mutation_number" class="text-xs text-rose-600 mt-1">{{ form.errors.mutation_number }}</p>
                        </div>
                    </div>

                    <!-- SNAPSHOT CARD: KONDISI PEGAWAI SAAT INI (BEFORE) -->
                    <div v-if="currentEmployeeSnapshot" class="p-4 rounded-2xl bg-emerald-50/50 border border-emerald-200">
                        <div class="flex items-center justify-between mb-2.5 flex-wrap gap-2">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-700 flex items-center gap-1.5">
                                <span>📌 Snapshot Data Pegawai Sebelumnya (Kondisi Lama)</span>
                            </span>
                            <span v-if="currentEmployeeSnapshot.lama_bekerja" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">
                                Masa Kerja: {{ currentEmployeeSnapshot.lama_bekerja }}
                            </span>
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 text-xs">
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Wilayah Kerja Lama</span>
                                <span class="font-extrabold text-slate-900 mt-0.5 block">📍 {{ currentEmployeeSnapshot.area_name }}</span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Area Presensi Lama</span>
                                <span class="font-bold text-slate-800 mt-0.5 block truncate" :title="currentEmployeeSnapshot.allowed_attendance_areas_text">
                                    🔒 {{ currentEmployeeSnapshot.allowed_attendance_areas_text }}
                                </span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Jabatan &amp; Status Lama</span>
                                <span class="font-extrabold text-slate-900 mt-0.5 block">
                                    {{ currentEmployeeSnapshot.position || '-' }} ({{ currentEmployeeSnapshot.employee_type || 'Tetap' }})
                                </span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Role Manajemen User</span>
                                <span class="font-extrabold text-indigo-700 uppercase mt-0.5 block">
                                    🔑 {{ currentEmployeeSnapshot.user_role || '-' }}
                                </span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Shift Kerja Lama</span>
                                <span class="font-extrabold text-sky-800 mt-0.5 block truncate" :title="currentEmployeeSnapshot.shift_name">
                                    ⏰ {{ currentEmployeeSnapshot.shift_name || 'Reguler (08:00 - 17:00)' }}
                                </span>
                            </div>
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200/80">
                                <span class="text-[10px] text-slate-500 font-bold uppercase block">Gaji Pokok Lama</span>
                                <span class="font-black font-mono text-slate-900 mt-0.5 block">
                                    Rp {{ formatNumber(currentEmployeeSnapshot.base_salary) }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS 2: TANGGAL MUTASI, TANGGAL DITERBITKAN SK & KATEGORI MUTASI -->
                    <div class="p-4 rounded-2xl bg-blue-50/50 border-2 border-blue-200/80 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-base">📅</span>
                                <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                    Tanggal Mutasi &amp; Ketetapan Waktu Berlaku
                                </h4>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-[10px] font-bold text-slate-600 uppercase mr-1">Set Tgl Mutasi:</span>
                                <button
                                    type="button"
                                    @click="setMutationDatePreset('today')"
                                    class="px-2 py-0.5 rounded-lg bg-white hover:bg-blue-100 text-blue-700 border border-blue-200 text-[11px] font-bold cursor-pointer"
                                >
                                    Hari Ini
                                </button>
                                <button
                                    type="button"
                                    @click="setMutationDatePreset('tomorrow')"
                                    class="px-2 py-0.5 rounded-lg bg-white hover:bg-blue-100 text-blue-700 border border-blue-200 text-[11px] font-bold cursor-pointer"
                                >
                                    Besok
                                </button>
                                <button
                                    type="button"
                                    @click="setMutationDatePreset('next_month_first')"
                                    class="px-2 py-0.5 rounded-lg bg-white hover:bg-blue-100 text-blue-700 border border-blue-200 text-[11px] font-bold cursor-pointer"
                                >
                                    Tgl 1 Bulan Depan
                                </button>
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-blue-600 text-white">
                                    {{ mutationDateStatusLabel }}
                                </span>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-xs font-extrabold text-blue-950 uppercase tracking-wider mb-1">
                                    📅 Tanggal Mutasi (Mulai Berlaku) <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    v-model="form.effective_date"
                                    type="date"
                                    required
                                    class="w-full rounded-xl border-blue-400 bg-white text-xs sm:text-sm font-black text-slate-900 py-2.5 px-3 ring-2 ring-blue-500/15"
                                />
                                <p class="text-[10px] text-slate-600 mt-1">
                                    Tanggal resmi pegawai mulai bertugas di area, jadwal &amp; gaji baru.
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-1">
                                    🖊️ Tanggal Diterbitkan SK <span class="text-rose-600">*</span>
                                </label>
                                <input
                                    v-model="form.letter_date"
                                    type="date"
                                    required
                                    class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 py-2.5 px-3"
                                />
                                <p class="text-[10px] text-slate-500 mt-1">
                                    Tanggal pembuatan/penandatanganan dokumen SK.
                                </p>
                            </div>
                            <div>
                                <label class="block text-xs font-extrabold text-slate-800 uppercase tracking-wider mb-1">
                                    Kategori SK Mutasi <span class="text-rose-600">*</span>
                                </label>
                                <select
                                    v-model="form.mutation_type"
                                    class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 py-2.5 px-3"
                                >
                                    <option value="combined">🔄 Mutasi Terpadu (Area, Jabatan, Jadwal &amp; Gaji)</option>
                                    <option value="area">🗺️ Mutasi Pemindahan Area / Wilayah</option>
                                    <option value="salary">💰 Penyesuaian / Kenaikan Gaji Pokok</option>
                                    <option value="position">🎖️ Mutasi Jabatan &amp; Role User</option>
                                    <option value="schedule">🗓️ Perubahan Shift &amp; Jadwal Kerja</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS 3: PEMINDAHAN AREA / WILAYAH KERJA & GEOFENCE PRESENSI -->
                    <div class="p-4 rounded-2xl border-2 border-emerald-300 bg-emerald-50/40 space-y-3.5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-base">🗺️</span>
                                <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                    2. Pemindahan / Perubahan Area &amp; Wilayah Presensi
                                </h4>
                            </div>
                            <span
                                v-if="isModalAreaChanged"
                                class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-emerald-100 text-emerald-800 border border-emerald-300"
                            >
                                ⚡ Pindah Area: {{ currentEmployeeSnapshot?.area_name || '-' }} → {{ selectedNewAreaName }}
                            </span>
                            <span v-else class="text-[11px] text-slate-600 font-semibold">
                                Area kerja tetap (tidak berpindah cabang)
                            </span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                            <!-- Area Utama Baru -->
                            <div class="md:col-span-5">
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Area / Wilayah Penempatan Utama Baru
                                </label>
                                <select
                                    v-model="form.new_area_id"
                                    @change="onNewAreaChanged"
                                    class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 py-2.5 px-3"
                                >
                                    <option :value="null">-- Belum Ditempatkan --</option>
                                    <option v-for="a in areas" :key="a.id" :value="a.id">
                                        📍 {{ a.name }}
                                    </option>
                                </select>
                                <p class="text-[11px] text-slate-600 mt-1">
                                    Menentukan cabang utama pegawai pada Data Karyawan, Manajemen User &amp; titik Geofence Absensi.
                                </p>
                            </div>

                            <!-- Multi-Checkbox Area Presensi (allowed_attendance_areas) -->
                            <div class="md:col-span-7">
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-xs font-bold text-slate-800">
                                        Cakupan Wilayah Presensi &amp; Akses Cabang (Bisa Multi-Area)
                                    </label>
                                    <button
                                        type="button"
                                        @click="setOnlyPrimaryArea"
                                        class="text-[11px] font-bold text-blue-600 hover:underline cursor-pointer"
                                    >
                                        Hanya Area Utama
                                    </button>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 p-2.5 rounded-xl bg-white border border-slate-200 max-h-36 overflow-y-auto">
                                    <label
                                        v-for="area in areas"
                                        :key="area.id"
                                        class="flex items-center gap-2 p-1.5 rounded-lg hover:bg-slate-50 cursor-pointer text-xs"
                                        :class="form.new_allowed_areas.includes(area.id) ? 'bg-emerald-50 font-bold text-emerald-900 border border-emerald-200' : 'text-slate-700'"
                                    >
                                        <input
                                            type="checkbox"
                                            :value="area.id"
                                            v-model="form.new_allowed_areas"
                                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                        />
                                        <span class="truncate">{{ area.name }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS 4: JADWAL KERJA, SHIFT & ROSTER OTOMATIS -->
                    <div class="p-4 rounded-2xl border-2 border-sky-300 bg-sky-50/40 space-y-3.5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="text-base">🗓️</span>
                                <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                    3. Pengaturan Shift &amp; Jadwal Kerja (Roster Otomatis)
                                </h4>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-sky-100 text-sky-900 border border-sky-300">
                                ⏰ {{ computedWorkScheduleSummary }}
                            </span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-start">
                            <!-- Pilih Shift Utama & Pola Jadwal -->
                            <div class="md:col-span-6 space-y-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-800 mb-1">
                                        Shift Jam Kerja Pegawai
                                    </label>
                                    <select
                                        v-model="form.new_shift_id"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 py-2.5 px-3"
                                    >
                                        <option v-for="s in shifts" :key="s.id" :value="s.id">
                                            ⏰ {{ s.name }} ({{ s.formatted_time }}) — {{ s.duration_text }}
                                        </option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-800 mb-1">
                                        Pola Hari Kerja &amp; Libur Mingguan
                                    </label>
                                    <select
                                        v-model="form.work_schedule_pattern"
                                        @change="onSchedulePatternChange"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-bold text-slate-900 py-2.5 px-3"
                                    >
                                        <option value="weekly_6_1">📅 6 Hari Kerja : 1 Hari Libur (Standar Operasional)</option>
                                        <option value="weekly_5_2">📅 5 Hari Kerja : 2 Hari Libur (Sabtu &amp; Minggu Libur)</option>
                                        <option value="full_work">⚡ 7 Hari Kerja Penuh (Senin – Minggu Masuk)</option>
                                        <option value="custom_days">🎛️ Pilih Hari Kerja &amp; Hari Libur Custom</option>
                                        <option value="keep_existing">🔒 Pertahankan Kalender Roster Saat Ini</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Matriks Interaktif 7 Hari (Senin - Minggu) & Sync Roster -->
                            <div class="md:col-span-6 space-y-3">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-xs font-bold text-slate-800">
                                            Klik Hari untuk Atur Masuk (🟢) / Libur (🔴)
                                        </label>
                                        <span class="text-[11px] font-bold text-sky-800">
                                            {{ form.work_days.length }} Hari Kerja • {{ form.off_days.length }} Libur
                                        </span>
                                    </div>
                                    <div class="grid grid-cols-7 gap-1.5 p-2 rounded-xl bg-white border border-slate-200">
                                        <button
                                            v-for="d in weekDaysList"
                                            :key="d.day"
                                            type="button"
                                            @click="toggleWorkDay(d.day)"
                                            class="py-2 px-1 rounded-xl text-center transition-all cursor-pointer border select-none"
                                            :class="isDayWorking(d.day)
                                                ? 'bg-emerald-50 border-emerald-300 text-emerald-900 font-extrabold shadow-2xs'
                                                : 'bg-rose-50 border-rose-300 text-rose-800 font-extrabold'"
                                            :title="isDayWorking(d.day) ? `${d.full}: Masuk Shift` : `${d.full}: Hari Libur (OFF)`"
                                        >
                                            <span class="text-[10px] block uppercase">{{ d.short }}</span>
                                            <span class="text-[10px] block mt-0.5">
                                                {{ isDayWorking(d.day) ? '🟢 Masuk' : '🔴 Libur' }}
                                            </span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Auto-Generate Roster Toggle & Periode -->
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 p-2.5 rounded-xl bg-white border border-slate-200">
                                    <label class="flex items-center gap-2 cursor-pointer text-xs">
                                        <input
                                            type="checkbox"
                                            v-model="form.sync_work_schedule"
                                            class="rounded border-slate-300 text-sky-600 focus:ring-sky-500"
                                        />
                                        <span class="font-bold text-slate-800">
                                            Sinkronkan ke Kalender Jadwal Roster mulai Tgl Berlaku
                                        </span>
                                    </label>
                                    <select
                                        v-if="form.sync_work_schedule"
                                        v-model="form.schedule_end_mode"
                                        class="rounded-lg border-slate-300 bg-slate-50 text-[11px] font-bold text-slate-800 py-1 px-2"
                                    >
                                        <option value="current_month">s/d Akhir Bulan Mutasi</option>
                                        <option value="next_month">s/d Akhir Bulan Depan</option>
                                    </select>
                                </div>

                                <div class="p-2.5 rounded-xl bg-sky-100/70 border border-sky-200 text-[11px] text-sky-950 flex items-start gap-2">
                                    <span class="text-sm leading-none mt-0.5">🔒</span>
                                    <div>
                                        <span class="font-extrabold">Proteksi Jadwal Sebelumnya:</span>
                                        Jadwal kerja sebelum Tanggal Berlaku (<b>{{ formatDate(form.effective_date) }}</b>) dijamin <b>tetap utuh &amp; tidak terganggu</b>. Jadwal baru hanya diterapkan mulai <b>{{ formatDate(form.effective_date) }}</b>.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS 5: PERUBAHAN GAJI POKOK & JABATAN + MANAJEMEN USER -->
                    <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                        <!-- Panel Perubahan Gaji Pokok -->
                        <div class="md:col-span-7 p-4 rounded-2xl border-2 border-amber-300 bg-amber-50/40 space-y-3">
                            <div class="flex items-center justify-between flex-wrap gap-2">
                                <div class="flex items-center gap-2">
                                    <span class="text-base">💰</span>
                                    <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                        4. Perubahan / Penyesuaian Gaji Pokok
                                    </h4>
                                </div>
                                <span
                                    v-if="modalSalaryDiff !== 0"
                                    class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold border"
                                    :class="modalSalaryDiff > 0 ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-rose-100 text-rose-800 border-rose-300'"
                                >
                                    {{ modalSalaryDiff > 0 ? '▲ Kenaikan +' : '▼ Penyesuaian -' }}Rp {{ formatNumber(Math.abs(modalSalaryDiff)) }}
                                    <span v-if="modalSalaryPct">({{ modalSalaryDiff > 0 ? '+' : '' }}{{ modalSalaryPct }}%)</span>
                                </span>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Gaji Pokok Bulanan Baru (Rp) <span class="text-rose-600">*</span>
                                </label>
                                <div class="relative">
                                    <span class="absolute left-3.5 top-2.5 text-sm font-extrabold text-slate-500">Rp</span>
                                    <input
                                        v-model.number="form.new_base_salary"
                                        type="number"
                                        min="0"
                                        step="1000"
                                        required
                                        class="w-full pl-10 pr-4 py-2.5 rounded-xl border-slate-300 bg-white text-base font-black font-mono text-slate-900"
                                    />
                                </div>
                            </div>

                            <!-- Tombol Pintas Penyesuaian Gaji Cerdas -->
                            <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                <span class="text-[10px] font-bold text-slate-600 uppercase mr-1">Pintas:</span>
                                <button
                                    type="button"
                                    @click="adjustSalary(100000)"
                                    class="px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                                >
                                    +100 Rb
                                </button>
                                <button
                                    type="button"
                                    @click="adjustSalary(250000)"
                                    class="px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                                >
                                    +250 Rb
                                </button>
                                <button
                                    type="button"
                                    @click="adjustSalary(500000)"
                                    class="px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                                >
                                    +500 Rb
                                </button>
                                <button
                                    type="button"
                                    @click="adjustSalary(1000000)"
                                    class="px-2 py-1 rounded-lg bg-white hover:bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold cursor-pointer"
                                >
                                    +1 Juta
                                </button>
                                <button
                                    type="button"
                                    @click="resetSalaryToOld"
                                    class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold cursor-pointer ml-auto"
                                >
                                    ↺ Gaji Semula
                                </button>
                            </div>
                        </div>

                        <!-- Panel Perubahan Posisi / Jabatan & Manajemen User -->
                        <div class="md:col-span-5 p-4 rounded-2xl border-2 border-purple-300 bg-purple-50/40 space-y-3">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div class="flex items-center gap-2">
                                    <span class="text-base">🎖️</span>
                                    <h4 class="text-xs sm:text-sm font-extrabold text-slate-900 uppercase tracking-wide">
                                        5. Jabatan &amp; Role Manajemen User
                                    </h4>
                                </div>
                                <div class="flex items-center gap-1 flex-wrap">
                                    <span
                                        v-if="isModalPositionChanged"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-purple-100 text-purple-900 border border-purple-300"
                                    >
                                        🎖️ {{ currentEmployeeSnapshot?.position || '-' }} → {{ form.new_position }}
                                    </span>
                                    <span
                                        v-if="isModalRoleChanged"
                                        class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-indigo-100 text-indigo-800 border border-indigo-300 uppercase"
                                    >
                                        🔑 Role: {{ currentEmployeeSnapshot?.user_role || '-' }} → {{ form.new_user_role }}
                                    </span>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-xs font-bold text-slate-800">
                                            Posisi / Jabatan Baru
                                        </label>
                                        <button
                                            type="button"
                                            @click="toggleCustomPositionMode"
                                            class="text-[10px] font-bold text-purple-700 hover:underline cursor-pointer"
                                        >
                                            {{ isCustomPositionMode ? '📋 Pilih dari Daftar' : '➕ Jabatan Baru' }}
                                        </button>
                                    </div>

                                    <!-- Mode Input Tambah Jabatan Baru -->
                                    <div v-if="isCustomPositionMode" class="flex items-center gap-1">
                                        <input
                                            v-model="customPositionInput"
                                            @input="onCustomPositionTyping"
                                            type="text"
                                            placeholder="Ketik nama jabatan baru..."
                                            class="w-full rounded-xl border-purple-400 bg-white text-xs font-bold text-slate-900 py-2 px-3 ring-2 ring-purple-500/15"
                                        />
                                    </div>

                                    <!-- Mode Dropdown Cerdas Posisi / Jabatan -->
                                    <select
                                        v-else
                                        v-model="form.new_position"
                                        @change="onNewPositionSelectChange"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs font-bold text-slate-900 py-2 px-2.5 cursor-pointer"
                                    >
                                        <option value="" disabled>-- Pilih Posisi / Jabatan --</option>
                                        <option
                                            v-for="p in availablePositionsList"
                                            :key="p.name"
                                            :value="p.name"
                                        >
                                            🎖️ {{ p.name }}{{ isCurrentEmployeePosition(p.name) ? ' (Jabatan Saat Ini)' : '' }}
                                        </option>
                                        <option value="__ADD_NEW__">➕ Tambah Posisi / Jabatan Baru...</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-800 mb-1">
                                        Status Kepegawaian
                                    </label>
                                    <select
                                        v-model="form.new_employee_type"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs font-bold text-slate-900 py-2 px-3 cursor-pointer"
                                    >
                                        <option value="Tetap">Karyawan Tetap</option>
                                        <option value="Kontrak">Karyawan Kontrak</option>
                                        <option value="Freelance">Freelance / Mitra</option>
                                        <option value="Magang">Magang / Probation</option>
                                    </select>
                                </div>
                            </div>

                            <!-- Pengaturan Role & Status Akun Manajemen User -->
                            <div class="pt-2 border-t border-purple-200 space-y-2.5">
                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-xs font-extrabold text-indigo-950">
                                            🔑 Role &amp; Hak Akses Sistem (Manajemen User)
                                        </label>
                                        <button
                                            type="button"
                                            @click="autoMatchRoleFromPosition"
                                            class="text-[10px] font-bold text-indigo-700 hover:underline cursor-pointer"
                                            title="Sesuaikan otomatis Role Manajemen User dengan Posisi/Jabatan"
                                        >
                                            ⚡ Sesuaikan Jabatan
                                        </button>
                                    </div>
                                    <select
                                        v-model="form.new_user_role"
                                        class="w-full rounded-xl border-indigo-300 bg-white text-xs font-extrabold text-indigo-950 uppercase py-2 px-3"
                                    >
                                        <option v-for="r in roles" :key="r" :value="r">
                                            {{ r.toUpperCase() }}
                                        </option>
                                    </select>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 items-center">
                                    <label class="flex items-center gap-2 p-2 rounded-xl bg-white border border-slate-200 cursor-pointer text-xs">
                                        <input
                                            type="checkbox"
                                            v-model="form.new_user_is_active"
                                            class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                                        />
                                        <span class="font-bold text-slate-800">
                                            {{ form.new_user_is_active ? '🟢 Akun Login Aktif' : '🔴 Nonaktifkan Login' }}
                                        </span>
                                    </label>

                                    <input
                                        v-model="form.new_user_password"
                                        type="password"
                                        placeholder="Reset Password (Opsional)"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs text-slate-900 py-2 px-2.5"
                                        title="Isi hanya jika ingin sekalian mereset password login user pegawai"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS 6: DASAR / ALASAN MUTASI & CATATAN SK -->
                    <div class="space-y-3">
                        <div>
                            <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                                <label class="block text-xs font-extrabold text-slate-800 uppercase tracking-wider">
                                    6. Dasar Pertimbangan / Alasan Penerbitan SK Mutasi <span class="text-rose-600">*</span>
                                </label>
                                <div class="flex flex-wrap items-center gap-1">
                                    <button
                                        v-for="(tpl, idx) in reasonTemplates"
                                        :key="idx"
                                        type="button"
                                        @click="form.reason = tpl"
                                        class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-blue-50 text-slate-700 hover:text-blue-700 border border-slate-200 text-[10px] font-bold transition-colors cursor-pointer"
                                    >
                                        + {{ tpl }}
                                    </button>
                                </div>
                            </div>
                            <input
                                v-model="form.reason"
                                type="text"
                                required
                                placeholder="Contoh: Pemindahan Wilayah Kerja Operasional Cabang, Penyesuaian Jadwal Shift & Gaji Pokok"
                                class="w-full rounded-xl border-slate-300 bg-white text-xs sm:text-sm font-semibold text-slate-900 py-2.5 px-3"
                            />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-800 mb-1">
                                    Instruksi Serah Terima / Catatan Tambahan SK (Opsional)
                                </label>
                                <textarea
                                    v-model="form.decisions_notes"
                                    rows="2"
                                    placeholder="Contoh: Melakukan serah terima inventaris alat kerja kepada Kepala Teknisi cabang lama sebelum tanggal mutasi..."
                                    class="w-full rounded-xl border-slate-300 bg-white text-xs text-slate-900 p-2.5"
                                ></textarea>
                            </div>
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-xs font-bold text-slate-800 mb-1">
                                        Pejabat Penandatangan SK
                                    </label>
                                    <input
                                        v-model="form.approver_name"
                                        type="text"
                                        placeholder="Nama HRD & Finance"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs font-bold text-slate-900 py-2.5 px-3"
                                    />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-slate-800 mb-1">
                                        Jabatan Penandatangan
                                    </label>
                                    <input
                                        v-model="form.approver_title"
                                        type="text"
                                        placeholder="HRD & Finance"
                                        class="w-full rounded-xl border-slate-300 bg-white text-xs font-bold text-slate-900 py-2.5 px-3"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- AUTO-SYNC TOGGLE -->
                    <label class="flex items-start gap-3 p-3.5 rounded-2xl bg-blue-50 border border-blue-200 cursor-pointer">
                        <input
                            type="checkbox"
                            v-model="form.sync_to_employee"
                            class="mt-0.5 rounded border-blue-300 text-blue-600 focus:ring-blue-500 w-4 h-4"
                        />
                        <div class="text-xs">
                            <span class="font-extrabold text-blue-950 block">
                                ⚡ Sinkronkan Otomatis Tanggal Mutasi, Area Kerja, Jadwal Roster Shift, Role Manajemen User &amp; Gaji Pokok ke Sistem (Rekomendasi)
                            </span>
                            <span class="text-blue-800 text-[11px]">
                                Saat dicentang, seluruh perubahan pada SK ini langsung diterapkan ke Data Karyawan, Kalender Jadwal Roster, Akun Login Manajemen User, Radius Geofence Absensi, serta Slip Gaji (Payroll).
                            </span>
                        </div>
                    </label>

                    <!-- Modal Footer -->
                    <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-200">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-4 py-2.5 rounded-xl border border-slate-300 bg-white text-slate-700 text-xs font-bold hover:bg-slate-50 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white text-xs sm:text-sm font-extrabold shadow-md shadow-blue-500/25 transition-all cursor-pointer disabled:opacity-50"
                        >
                            {{ form.processing ? 'Menyimpan & Menyinkronkan...' : (isEdit ? '💾 Simpan Perubahan & Sinkronkan' : '📜 Terbitkan SK Mutasi & Sinkronkan') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- MODAL KONFIRMASI HAPUS & OPSI ROLLBACK DATA PEGAWAI                       -->
        <!-- ========================================================================= -->
        <div v-if="showDeleteModal && targetDeleteMutation" class="fixed inset-0 z-50 flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-slate-900/60 backdrop-blur-xs" @click="showDeleteModal = false"></div>
            <div class="relative bg-white text-slate-900 rounded-3xl shadow-2xl max-w-md w-full p-6 border border-slate-200 z-10 space-y-4">
                <div class="flex items-center gap-3">
                    <div class="w-12 h-12 rounded-2xl bg-rose-100 text-rose-600 flex items-center justify-center text-2xl shrink-0">
                        ⚠️
                    </div>
                    <div>
                        <h3 class="text-base font-extrabold text-slate-900">
                            Hapus / Batalkan SK Mutasi?
                        </h3>
                        <p class="text-xs font-mono font-bold text-rose-600">
                            {{ targetDeleteMutation.mutation_number }} — {{ targetDeleteMutation.employee?.name }}
                        </p>
                    </div>
                </div>

                <label class="flex items-start gap-2.5 p-3 rounded-xl bg-amber-50 border border-amber-200 cursor-pointer text-xs">
                    <input
                        type="checkbox"
                        v-model="rollbackOnDelete"
                        class="mt-0.5 rounded border-amber-400 text-amber-600 focus:ring-amber-500"
                    />
                    <div>
                        <span class="font-extrabold text-amber-950 block">
                            ↺ Kembalikan (Rollback) Area, Jadwal Shift, Role User &amp; Gaji Pegawai ke Kondisi Semula
                        </span>
                        <span class="text-[11px] text-amber-800 mt-0.5 block">
                            Area kembali ke <b>{{ targetDeleteMutation.old_area_name || '-' }}</b>, Shift ke <b>{{ targetDeleteMutation.old_shift_name || 'Reguler' }}</b>, dan Gaji Pokok kembali ke <b>Rp {{ formatNumber(targetDeleteMutation.old_base_salary) }}</b>.
                        </span>
                    </div>
                </label>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button
                        type="button"
                        @click="showDeleteModal = false"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="confirmDeleteMutation"
                        class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold shadow-sm cursor-pointer"
                    >
                        🗑️ Ya, Hapus SK Mutasi
                    </button>
                </div>
            </div>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/Composables/usePermission';

const props = defineProps({
    mutations: { type: Object, required: true },
    employees: { type: Array, default: () => [] },
    areas: { type: Array, default: () => [] },
    positions: { type: Array, default: () => [] },
    roles: { type: Array, default: () => [] },
    shifts: { type: Array, default: () => [] },
    next_mutation_number: { type: String, default: '' },
    default_approver: { type: Object, default: () => ({ name: 'Niken Kusumawati', title: 'HRD & Finance' }) },
    stats: { type: Object, default: () => ({}) },
    filters: { type: Object, default: () => ({}) },
});

const { can } = usePermission();

// Filter states
const search = ref(props.filters?.search || '');
const filterType = ref(props.filters?.mutation_type || '');
const filterArea = ref(props.filters?.area_id || '');
const filterEmployee = ref(props.filters?.employee_id || '');
const filterDateFrom = ref(props.filters?.date_from || '');
const filterDateTo = ref(props.filters?.date_to || '');

const hasActiveFilter = computed(() => {
    return Boolean(
        search.value ||
        filterType.value ||
        filterArea.value ||
        filterEmployee.value ||
        filterDateFrom.value ||
        filterDateTo.value
    );
});

let filterTimer = null;
const debouncedApplyFilters = () => {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(() => {
        applyFiltersNow();
    }, 350);
};

const applyFiltersNow = () => {
    clearTimeout(filterTimer);
    router.get(
        '/employee-mutations',
        {
            search: search.value || undefined,
            mutation_type: filterType.value || undefined,
            area_id: filterArea.value || undefined,
            employee_id: filterEmployee.value || undefined,
            date_from: filterDateFrom.value || undefined,
            date_to: filterDateTo.value || undefined,
        },
        { preserveState: true, preserveScroll: true, replace: true }
    );
};

const setTypeFilter = (type) => {
    filterType.value = filterType.value === type ? '' : type;
    applyFiltersNow();
};

const resetFilters = () => {
    search.value = '';
    filterType.value = '';
    filterArea.value = '';
    filterEmployee.value = '';
    filterDateFrom.value = '';
    filterDateTo.value = '';
    applyFiltersNow();
};

// Daftar Hari (Senin s/d Minggu)
const weekDaysList = [
    { day: 1, short: 'SEN', full: 'Senin' },
    { day: 2, short: 'SEL', full: 'Selasa' },
    { day: 3, short: 'RAB', full: 'Rabu' },
    { day: 4, short: 'KAM', full: 'Kamis' },
    { day: 5, short: 'JUM', full: 'Jumat' },
    { day: 6, short: 'SAB', full: 'Sabtu' },
    { day: 0, short: 'MIN', full: 'Minggu' },
];

// Templates alasan mutasi cerdas
const reasonTemplates = [
    'Rotasi & Pemerataan Wilayah Kerja Operasional',
    'Promosi Jabatan & Kenaikan Gaji Pokok Berkala',
    'Penyesuaian Jadwal Shift & Penempatan Area Baru',
    'Penyesuaian Gaji Pokok Hasil Evaluasi Kinerja',
];

// Modal Buat / Edit
const showModal = ref(false);
const isEdit = ref(false);
const editingId = ref(null);
const currentEmployeeSnapshot = ref(null);

const todayStr = () => new Date().toISOString().slice(0, 10);

const defaultShiftId = computed(() => {
    return props.shifts?.length ? props.shifts[0].id : null;
});

const form = useForm({
    employee_id: '',
    mutation_number: props.next_mutation_number || '',
    mutation_type: 'combined',
    letter_date: todayStr(),
    effective_date: todayStr(),
    new_area_id: null,
    new_allowed_areas: [],
    new_position: '',
    new_employee_type: 'Tetap',
    new_user_role: 'teknisi',
    new_user_is_active: true,
    new_user_password: '',
    new_shift_id: defaultShiftId.value,
    work_schedule_pattern: 'weekly_6_1',
    work_days: [1, 2, 3, 4, 5, 6],
    off_days: [0],
    sync_work_schedule: true,
    schedule_end_mode: 'current_month',
    new_base_salary: 0,
    reason: 'Rotasi & Pemerataan Wilayah Kerja Operasional',
    considerations: '',
    decisions_notes: '',
    approver_name: props.default_approver?.name || 'Niken Kusumawati',
    approver_title: props.default_approver?.title || 'HRD & Finance',
    sync_to_employee: true,
});

// Preset Tanggal Mutasi Cerdas
const setMutationDatePreset = (preset) => {
    const now = new Date();
    if (preset === 'today') {
        form.effective_date = now.toISOString().slice(0, 10);
    } else if (preset === 'tomorrow') {
        const tmr = new Date(now);
        tmr.setDate(tmr.getDate() + 1);
        form.effective_date = tmr.toISOString().slice(0, 10);
    } else if (preset === 'next_month_first') {
        const nextM = new Date(now.getFullYear(), now.getMonth() + 1, 1);
        const y = nextM.getFullYear();
        const m = String(nextM.getMonth() + 1).padStart(2, '0');
        form.effective_date = `${y}-${m}-01`;
    }
};

const mutationDateStatusLabel = computed(() => {
    if (!form.effective_date) return 'Pilih Tanggal';
    const today = new Date(todayStr());
    const target = new Date(form.effective_date);
    const diffDays = Math.round((target - today) / (1000 * 60 * 60 * 24));
    if (diffDays === 0) return '🟢 Berlaku Mulai Hari Ini';
    if (diffDays === 1) return '⏳ Berlaku Mulai Besok';
    if (diffDays > 1) return `⏳ Berlaku ${diffDays} Hari Lagi`;
    return `✅ Berlaku Sejak ${Math.abs(diffDays)} Hari Lalu`;
});

// Pengaturan Interaktif Pola Jadwal Kerja & Hari Libur
const onSchedulePatternChange = () => {
    const pat = form.work_schedule_pattern;
    if (pat === 'weekly_6_1') {
        form.work_days = [1, 2, 3, 4, 5, 6];
        form.off_days = [0];
    } else if (pat === 'weekly_5_2') {
        form.work_days = [1, 2, 3, 4, 5];
        form.off_days = [6, 0];
    } else if (pat === 'full_work') {
        form.work_days = [1, 2, 3, 4, 5, 6, 0];
        form.off_days = [];
    }
};

const isDayWorking = (dayNum) => {
    return Array.isArray(form.work_days) && form.work_days.includes(Number(dayNum));
};

const toggleWorkDay = (dayNum) => {
    const d = Number(dayNum);
    const allOrder = [1, 2, 3, 4, 5, 6, 0];
    let currentWork = Array.isArray(form.work_days) ? [...form.work_days] : [1, 2, 3, 4, 5, 6];

    if (currentWork.includes(d)) {
        // Cegah jika semua hari dibuat libur
        if (currentWork.length <= 1) return;
        currentWork = currentWork.filter((x) => x !== d);
    } else {
        currentWork.push(d);
    }

    form.work_days = allOrder.filter((x) => currentWork.includes(x));
    form.off_days = allOrder.filter((x) => !form.work_days.includes(x));

    // Sesuaikan label pattern secara cerdas
    if (form.work_days.length === 7) {
        form.work_schedule_pattern = 'full_work';
    } else if (form.work_days.length === 6) {
        form.work_schedule_pattern = 'weekly_6_1';
    } else if (form.work_days.length === 5 && form.off_days.includes(6) && form.off_days.includes(0)) {
        form.work_schedule_pattern = 'weekly_5_2';
    } else {
        form.work_schedule_pattern = 'custom_days';
    }
};

const computedWorkScheduleSummary = computed(() => {
    const shiftObj = props.shifts.find((s) => Number(s.id) === Number(form.new_shift_id));
    const shiftTxt = shiftObj ? `${shiftObj.name} (${shiftObj.formatted_time})` : 'Shift Reguler';
    if (form.work_schedule_pattern === 'keep_existing') {
        return `${shiftTxt} • Roster Tetap`;
    }
    const offNames = weekDaysList
        .filter((d) => form.off_days.includes(d.day))
        .map((d) => d.full);
    const offTxt = offNames.length > 0 ? `Libur: ${offNames.join(', ')}` : 'Tanpa Libur';
    return `${shiftTxt} • ${form.work_days.length} Hari Kerja (${offTxt})`;
});

const mapPositionToSystemRole = (pos) => {
    const p = String(pos || '').toLowerCase().trim();
    if (!p) return '';
    if (props.roles.includes(p)) return p;
    if (p.includes('hrd') && (p.includes('finance') || p.includes('keuangan'))) return 'hrd & finance';
    if (p.includes('kepala teknisi')) return 'kepala teknisi';
    if (p.includes('tim serbu')) return 'teknisi tim serbu';
    if (p.includes('maintenance-1')) return 'maintenance-1';
    if (p.includes('maintenance')) return 'maintenance';
    if (p.includes('infrastruktur')) return 'infrastruktur';
    if (p.includes('teknisi')) return 'teknisi';
    if (p.includes('noc')) return 'noc';
    if (p.includes('dispatcher')) return 'dispatcher';
    if (p.includes('admin cs') || p.includes('admin customer')) return 'admin cs';
    if (p.includes('customer care') || p === 'cs') return 'cs';
    if (p.includes('administrasi')) return 'staff administrasi';
    if (p.includes('kolektor') && p.includes('sales')) return 'kolektor & sales';
    if (p.includes('kolektor')) return 'kolektor';
    if (p.includes('sales')) return 'sales';
    if (p.includes('gudang') || p.includes('logistik')) return 'gudang';
    if (p.includes('marketing') || p.includes('marcom')) return 'marketing';
    if (p.includes('finance') || p.includes('keuangan')) return 'finance';
    if (p.includes('hrd')) return 'hrd';
    if (p.includes('manager') || p.includes('manajer')) return 'manager';
    return '';
};

// State Dropdown Cerdas Posisi / Jabatan Baru
const isCustomPositionMode = ref(false);
const customPositionInput = ref('');

const availablePositionsList = computed(() => {
    const map = new Map();
    (props.positions || []).forEach((p) => {
        const name = String(p?.name || '').trim();
        if (name) {
            map.set(name.toLowerCase(), { id: p.id || name, name });
        }
    });

    // Pastikan posisi pegawai saat ini dan form.new_position selalu tersedia di dropdown
    const curPos = String(currentEmployeeSnapshot.value?.position || '').trim();
    if (curPos && curPos !== '-' && !map.has(curPos.toLowerCase())) {
        map.set(curPos.toLowerCase(), { id: curPos, name: curPos });
    }
    const formPos = String(form.new_position || '').trim();
    if (formPos && formPos !== '__ADD_NEW__' && !map.has(formPos.toLowerCase())) {
        map.set(formPos.toLowerCase(), { id: formPos, name: formPos });
    }

    return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name, 'id-ID'));
});

const isCurrentEmployeePosition = (posName) => {
    const cur = String(currentEmployeeSnapshot.value?.position || '').trim().toLowerCase();
    return cur !== '' && cur === String(posName || '').trim().toLowerCase();
};

const isModalPositionChanged = computed(() => {
    if (!currentEmployeeSnapshot.value) return false;
    const oldP = String(currentEmployeeSnapshot.value.position || '').trim().toLowerCase();
    const newP = String(form.new_position || '').trim().toLowerCase();
    return newP !== '' && newP !== '__add_new__' && oldP !== newP;
});

const toggleCustomPositionMode = () => {
    isCustomPositionMode.value = !isCustomPositionMode.value;
    if (isCustomPositionMode.value) {
        customPositionInput.value = form.new_position !== '__ADD_NEW__' ? form.new_position : '';
    } else if (!form.new_position || form.new_position === '__ADD_NEW__') {
        form.new_position = currentEmployeeSnapshot.value?.position || (availablePositionsList.value[0]?.name || '');
    }
};

const onCustomPositionTyping = () => {
    form.new_position = customPositionInput.value.trim();
    onNewPositionInput();
};

const onNewPositionSelectChange = () => {
    if (form.new_position === '__ADD_NEW__') {
        isCustomPositionMode.value = true;
        customPositionInput.value = '';
        form.new_position = '';
        return;
    }
    onNewPositionInput();
};

const autoMatchRoleFromPosition = () => {
    const matched = mapPositionToSystemRole(form.new_position);
    if (matched) {
        form.new_user_role = matched;
    }
};

const onNewPositionInput = () => {
    const matched = mapPositionToSystemRole(form.new_position);
    if (matched) {
        form.new_user_role = matched;
    }
};

const onEmployeeSelected = () => {
    const emp = props.employees.find((e) => Number(e.id) === Number(form.employee_id));
    if (!emp) return;

    currentEmployeeSnapshot.value = { ...emp };
    form.new_area_id = emp.area_id || null;
    form.new_allowed_areas = Array.isArray(emp.allowed_attendance_areas) && emp.allowed_attendance_areas.length > 0
        ? [...emp.allowed_attendance_areas]
        : (emp.area_id ? [Number(emp.area_id)] : []);
    form.new_position = emp.position || '';
    form.new_employee_type = emp.employee_type || 'Tetap';
    form.new_user_role = emp.user_role || mapPositionToSystemRole(emp.position) || 'teknisi';
    form.new_user_is_active = emp.user_is_active !== undefined ? Boolean(emp.user_is_active) : true;
    form.new_user_password = '';
    form.new_shift_id = emp.shift_id || defaultShiftId.value;
    form.work_schedule_pattern = emp.work_schedule_pattern || 'weekly_6_1';
    form.work_days = Array.isArray(emp.work_days) && emp.work_days.length > 0 ? [...emp.work_days] : [1, 2, 3, 4, 5, 6];
    form.off_days = Array.isArray(emp.off_days) ? [...emp.off_days] : [0];
    form.new_base_salary = Number(emp.base_salary || 0);
};

const onNewAreaChanged = () => {
    const newId = form.new_area_id ? Number(form.new_area_id) : null;
    const oldId = currentEmployeeSnapshot.value?.area_id ? Number(currentEmployeeSnapshot.value.area_id) : null;

    if (!newId) return;

    let updated = Array.isArray(form.new_allowed_areas) ? [...form.new_allowed_areas] : [];
    if (oldId && updated.includes(oldId) && updated.length === 1) {
        updated = [newId];
    } else if (!updated.includes(newId)) {
        updated.push(newId);
    }
    form.new_allowed_areas = Array.from(new Set(updated));
};

const setOnlyPrimaryArea = () => {
    if (form.new_area_id) {
        form.new_allowed_areas = [Number(form.new_area_id)];
    } else {
        form.new_allowed_areas = [];
    }
};

const adjustSalary = (delta) => {
    form.new_base_salary = Math.max(0, Number(form.new_base_salary || 0) + Number(delta));
};

const resetSalaryToOld = () => {
    if (currentEmployeeSnapshot.value) {
        form.new_base_salary = Number(currentEmployeeSnapshot.value.base_salary || 0);
    }
};

const selectedNewAreaName = computed(() => {
    if (!form.new_area_id) return 'Belum Ditempatkan';
    const found = props.areas.find((a) => Number(a.id) === Number(form.new_area_id));
    return found ? found.name : 'Belum Ditempatkan';
});

const isModalAreaChanged = computed(() => {
    if (!currentEmployeeSnapshot.value) return false;
    return Number(currentEmployeeSnapshot.value.area_id || 0) !== Number(form.new_area_id || 0);
});

const isModalRoleChanged = computed(() => {
    if (!currentEmployeeSnapshot.value) return false;
    return String(currentEmployeeSnapshot.value.user_role || '').toLowerCase() !== String(form.new_user_role || '').toLowerCase();
});

const modalSalaryDiff = computed(() => {
    if (!currentEmployeeSnapshot.value) return 0;
    return Number(form.new_base_salary || 0) - Number(currentEmployeeSnapshot.value.base_salary || 0);
});

const modalSalaryPct = computed(() => {
    const oldSal = Number(currentEmployeeSnapshot.value?.base_salary || 0);
    if (oldSal <= 0 || modalSalaryDiff.value === 0) return null;
    return ((modalSalaryDiff.value / oldSal) * 100).toFixed(1);
});

const openCreateModal = (preselectedEmpId = null) => {
    isEdit.value = false;
    editingId.value = null;
    isCustomPositionMode.value = false;
    customPositionInput.value = '';
    form.reset();
    form.clearErrors();
    form.mutation_number = props.next_mutation_number || '';
    form.letter_date = todayStr();
    form.effective_date = todayStr();
    form.new_shift_id = defaultShiftId.value;
    form.work_schedule_pattern = 'weekly_6_1';
    form.work_days = [1, 2, 3, 4, 5, 6];
    form.off_days = [0];
    form.sync_work_schedule = true;
    form.schedule_end_mode = 'current_month';
    form.approver_name = props.default_approver?.name || 'Niken Kusumawati';
    form.approver_title = props.default_approver?.title || 'HRD & Finance';
    form.sync_to_employee = true;
    currentEmployeeSnapshot.value = null;

    if (preselectedEmpId) {
        form.employee_id = Number(preselectedEmpId);
        onEmployeeSelected();
    }

    showModal.value = true;
};

const openEditModal = (m) => {
    isEdit.value = true;
    editingId.value = m.id;
    isCustomPositionMode.value = false;
    customPositionInput.value = '';
    form.clearErrors();

    form.employee_id = m.employee_id;
    form.mutation_number = m.mutation_number;
    form.mutation_type = m.mutation_type || 'combined';
    form.letter_date = m.letter_date ? String(m.letter_date).slice(0, 10) : todayStr();
    form.effective_date = m.effective_date ? String(m.effective_date).slice(0, 10) : todayStr();
    form.new_area_id = m.new_area_id || null;
    form.new_allowed_areas = Array.isArray(m.new_allowed_areas) ? m.new_allowed_areas.map(Number) : [];
    form.new_position = m.new_position || '';
    form.new_employee_type = m.new_employee_type || 'Tetap';
    form.new_user_role = m.new_user_role || m.old_user_role || mapPositionToSystemRole(m.new_position) || 'teknisi';
    form.new_user_is_active = m.new_user_is_active !== undefined ? Boolean(m.new_user_is_active) : true;
    form.new_user_password = '';
    form.new_shift_id = m.new_shift_id || m.old_shift_id || defaultShiftId.value;
    form.work_schedule_pattern = m.work_schedule_pattern || 'weekly_6_1';
    form.work_days = Array.isArray(m.work_days) && m.work_days.length > 0 ? m.work_days.map(Number) : [1, 2, 3, 4, 5, 6];
    form.off_days = Array.isArray(m.off_days) ? m.off_days.map(Number) : [0];
    form.sync_work_schedule = Boolean(m.sync_work_schedule ?? true);
    form.schedule_end_mode = 'current_month';
    form.new_base_salary = Number(m.new_base_salary || 0);
    form.reason = m.reason || '';
    form.considerations = m.considerations || '';
    form.decisions_notes = m.decisions_notes || '';
    form.approver_name = m.approver_name || props.default_approver?.name || 'Niken Kusumawati';
    form.approver_title = m.approver_title || props.default_approver?.title || 'HRD & Finance';
    form.sync_to_employee = Boolean(m.sync_to_employee ?? true);

    currentEmployeeSnapshot.value = {
        id: m.employee_id,
        name: m.employee?.name || '',
        area_id: m.old_area_id,
        area_name: m.old_area_name || 'Belum Ditempatkan',
        allowed_attendance_areas_text: Array.isArray(m.old_allowed_areas_names) && m.old_allowed_areas_names.length
            ? m.old_allowed_areas_names.join(', ')
            : (m.old_area_name || 'Semua Area'),
        position: m.old_position || '-',
        employee_type: m.old_employee_type || 'Tetap',
        user_role: m.old_user_role || mapPositionToSystemRole(m.old_position) || '-',
        shift_id: m.old_shift_id,
        shift_name: m.old_shift_name || 'Reguler (08:00 - 17:00)',
        base_salary: Number(m.old_base_salary || 0),
        lama_bekerja: m.employee?.lama_bekerja || '',
    };

    showModal.value = true;
};

const closeModal = () => {
    showModal.value = false;
};

const submitForm = () => {
    if (isEdit.value && editingId.value) {
        form.post(`/employee-mutations/${editingId.value}/update`, {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
            },
        });
    } else {
        form.post('/employee-mutations', {
            preserveScroll: true,
            onSuccess: () => {
                showModal.value = false;
            },
        });
    }
};

// Delete & Rollback modal
const showDeleteModal = ref(false);
const targetDeleteMutation = ref(null);
const rollbackOnDelete = ref(true);

const openDeleteModal = (m) => {
    targetDeleteMutation.value = m;
    rollbackOnDelete.value = true;
    showDeleteModal.value = true;
};

const confirmDeleteMutation = () => {
    if (!targetDeleteMutation.value) return;
    router.post(
        `/employee-mutations/${targetDeleteMutation.value.id}/delete`,
        { rollback: rollbackOnDelete.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                showDeleteModal.value = false;
                targetDeleteMutation.value = null;
            },
        }
    );
};

// Auto-open modal jika ada query ?create_for=ID dari halaman Data Karyawan / Manajemen User
onMounted(() => {
    if (props.filters?.create_for && can('hr_mutations_create')) {
        openCreateModal(Number(props.filters.create_for));
    }
});

// Helpers
const formatNumber = (val) => {
    return Number(val || 0).toLocaleString('id-ID');
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return String(dateStr).slice(0, 10);
    return d.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' });
};

const mutationTypeBadgeClass = (type) => {
    switch (type) {
        case 'area':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'salary':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'position':
        case 'role':
            return 'bg-purple-50 text-purple-700 border-purple-200';
        case 'schedule':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        default:
            return 'bg-blue-50 text-blue-700 border-blue-200';
    }
};
</script>
