<template>
    <AppLayout title="Manajemen User" subtitle="Kelola pengguna dan hak akses aplikasi">
        <div class="max-w-[1600px] w-full mx-auto space-y-6 font-sans py-2 px-4 sm:px-6 lg:px-8">
            <!-- Flash message banner -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-xs">
                <span>✅</span>
                <span>{{ $page.props.flash.success }}</span>
            </div>
            <div v-if="$page.props.flash?.error" class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-2xl text-xs font-bold flex items-center gap-2 shadow-xs">
                <span>⚠️</span>
                <span>{{ $page.props.flash.error }}</span>
            </div>

            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
                <div>
                    <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight flex items-center gap-2.5">
                        <span class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center border border-blue-100 shadow-xs text-xl">
                            👥
                        </span>
                        <span>Manajemen User</span>
                    </h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1 font-medium">Kelola akun staf, teknisi, hak akses sistem, dan parameter komisi payroll</p>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    <Link
                        v-if="can('menu_hr_mutations')"
                        href="/employee-mutations"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2.5 bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 font-extrabold text-xs rounded-xl shadow-xs transition-all"
                        title="Buka Halaman Surat Keputusan (SK) Mutasi Pegawai, Area & Gaji"
                    >
                        <span>📜</span>
                        <span>Surat Mutasi &amp; Gaji</span>
                    </Link>
                    <button 
                        @click="openCreateModal" 
                        class="inline-flex items-center px-4 py-2.5 bg-blue-600 hover:bg-blue-700 active:scale-95 text-white font-extrabold text-xs rounded-xl shadow-sm hover:shadow transition-all cursor-pointer"
                    >
                        <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Tambah User</span>
                    </button>
                </div>
            </div>

            <!-- KPI Cards Grid -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <!-- Total User -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 flex items-center justify-between hover:border-blue-300 transition-colors">
                    <div>
                        <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Total Pengguna</p>
                        <p class="mt-1 text-2xl font-black text-slate-900 font-mono">{{ stats.total || 0 }}</p>
                        <p class="text-[11px] text-slate-400 font-medium mt-0.5">Akun terdaftar di sistem</p>
                    </div>
                    <div class="w-11 h-11 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center text-xl shadow-xs border border-blue-100">
                        👥
                    </div>
                </div>

                <!-- User Aktif -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 flex items-center justify-between hover:border-emerald-300 transition-colors">
                    <div>
                        <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Pengguna Aktif</p>
                        <p class="mt-1 text-2xl font-black text-emerald-600 font-mono">{{ stats.active || 0 }}</p>
                        <p class="text-[11px] text-emerald-600 font-bold mt-0.5">Dapat login & beraktivitas</p>
                    </div>
                    <div class="w-11 h-11 bg-emerald-50 text-emerald-600 rounded-2xl flex items-center justify-center text-xl shadow-xs border border-emerald-100">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                </div>

                <!-- On Duty -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 flex items-center justify-between hover:border-green-300 transition-colors">
                    <div>
                        <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Sedang On Duty</p>
                        <p class="mt-1 text-2xl font-black text-green-600 font-mono">{{ stats.on_duty || 0 }}</p>
                        <p class="text-[11px] text-green-600 font-bold mt-0.5 flex items-center gap-1">
                            <span class="w-2 h-2 rounded-full bg-green-500 animate-pulse"></span>
                            <span>Siap menerima tiket & penugasan</span>
                        </p>
                    </div>
                    <div class="w-11 h-11 bg-green-50 text-green-600 rounded-2xl flex items-center justify-center text-xl shadow-xs border border-green-100">
                        ⚡
                    </div>
                </div>

                <!-- Teknisi & Lapangan -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-5 flex items-center justify-between hover:border-amber-300 transition-colors">
                    <div>
                        <p class="text-[11px] font-extrabold text-slate-400 uppercase tracking-wider">Tim Lapangan</p>
                        <p class="mt-1 text-2xl font-black text-amber-600 font-mono">{{ stats.teknisi || 0 }}</p>
                        <p class="text-[11px] text-slate-400 font-medium mt-0.5">Teknisi & Maintenance</p>
                    </div>
                    <div class="w-11 h-11 bg-amber-50 text-amber-600 rounded-2xl flex items-center justify-center text-xl shadow-xs border border-amber-100">
                        🛠️
                    </div>
                </div>
            </div>

            <!-- Filters & Actions Bar -->
            <div class="bg-white p-4 sm:p-5 rounded-2xl shadow-sm border border-slate-200/80 flex flex-col md:flex-row justify-between items-stretch md:items-center gap-3">
                <!-- Search -->
                <div class="relative flex-1 md:max-w-md">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input 
                        v-model="search" 
                        @input="onSearch"
                        type="text" 
                        placeholder="Cari nama, email, atau telepon..." 
                        class="w-full pl-10 pr-9 py-2 text-xs sm:text-sm bg-slate-50 border border-slate-200 rounded-xl focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 font-medium text-slate-800 placeholder-slate-400"
                    >
                    <button 
                        v-if="search" 
                        @click="resetSearch" 
                        type="button" 
                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer text-xs"
                    >
                        ✕
                    </button>
                </div>
                
                <!-- Filter Dropdowns & Reset -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Filter Role -->
                    <select 
                        v-model="filterRole" 
                        @change="performSearch"
                        class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 capitalize cursor-pointer"
                    >
                        <option value="">Semua Role</option>
                        <option v-for="role in roles" :key="role" :value="role">{{ role }}</option>
                    </select>

                    <!-- Filter Area -->
                    <select 
                        v-model="filterArea" 
                        @change="performSearch"
                        class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 cursor-pointer"
                    >
                        <option value="">Semua Area</option>
                        <option v-for="area in areas" :key="area.id" :value="area.id">{{ area.name }}</option>
                    </select>

                    <!-- Filter Status -->
                    <select 
                        v-model="filterStatus" 
                        @change="performSearch"
                        class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 cursor-pointer"
                    >
                        <option value="">Semua Status</option>
                        <option value="active">Aktif</option>
                        <option value="inactive">Nonaktif</option>
                        <option value="on_duty">Sedang On Duty</option>
                    </select>

                    <!-- Filter Tipe Akun -->
                    <select 
                        v-model="filterType" 
                        @change="performSearch"
                        class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 cursor-pointer"
                    >
                        <option value="">Semua Tipe Akun</option>
                        <option value="staff">Staf & Internal</option>
                        <option value="customer">Pelanggan Portal</option>
                    </select>

                    <button 
                        v-if="search || filterRole || filterStatus || filterArea || filterType" 
                        @click="resetAllFilters" 
                        class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Table Card -->
            <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full whitespace-nowrap divide-y divide-slate-200">
                        <thead class="bg-slate-50/80">
                            <tr>
                                <th scope="col" class="px-6 py-4 text-left text-[11px] font-black text-slate-500 uppercase tracking-wider">User</th>
                                <th scope="col" class="px-6 py-4 text-left text-[11px] font-black text-slate-500 uppercase tracking-wider">Role</th>
                                <th scope="col" class="px-6 py-4 text-left text-[11px] font-black text-slate-500 uppercase tracking-wider">Area Utama</th>
                                <th scope="col" class="px-6 py-4 text-center text-[11px] font-black text-slate-500 uppercase tracking-wider">Status On Duty</th>
                                <th scope="col" class="px-6 py-4 text-center text-[11px] font-black text-slate-500 uppercase tracking-wider">Status Akun</th>
                                <th scope="col" class="px-6 py-4 text-left text-[11px] font-black text-slate-500 uppercase tracking-wider">Bergabung</th>
                                <th scope="col" class="px-6 py-4 text-center text-[11px] font-black text-slate-500 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 bg-white">
                            <tr v-for="user in users.data" :key="user.id" class="hover:bg-slate-50/70 transition-colors">
                                <!-- User Info -->
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-700 font-extrabold flex items-center justify-center border border-blue-100 shadow-2xs text-base shrink-0">
                                            {{ (user.name && user.name !== '-' ? user.name : 'U').charAt(0).toUpperCase() }}
                                        </div>
                                        <div>
                                            <div class="text-sm font-extrabold text-slate-900 flex items-center gap-1.5">
                                                <span>{{ user.name || 'Pengguna Tanpa Nama' }}</span>
                                                <span v-if="user.id === $page.props.auth?.user?.id" class="px-1.5 py-0.5 text-[10px] font-black bg-blue-100 text-blue-700 rounded-md">
                                                    Anda
                                                </span>
                                            </div>
                                            <div class="text-xs text-slate-500 mt-0.5 font-mono">{{ user.email }}</div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Role -->
                                <td class="px-6 py-4">
                                    <div class="inline-flex items-center gap-1.5 flex-wrap">
                                        <span :class="getRoleBadgeClass(user.role)" class="px-3 py-1 rounded-xl text-xs font-black uppercase border tracking-wider">
                                            {{ user.role }}
                                        </span>
                                        <span
                                            v-if="isOwnerMitraUser(user)"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-extrabold bg-amber-50 text-amber-700 border border-amber-200"
                                            :title="isHoldingSuperAdmin ? 'Terkunci dari edit/hapus oleh seluruh akun Mitra (hanya dapat dikelola Super Admin Pusat)' : 'Akun terkunci oleh Holding Pusat'"
                                        >
                                            🔒 {{ isHoldingSuperAdmin ? 'Terkunci Mitra' : 'Terkunci' }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Area -->
                                <td class="px-6 py-4 text-xs font-semibold text-slate-700">
                                    <span v-if="user.area" class="px-2.5 py-1 bg-slate-100 rounded-lg text-slate-800 font-bold border border-slate-200">
                                        {{ user.area.name }}
                                    </span>
                                    <span v-else class="text-slate-400 italic">Semua Area</span>
                                </td>

                                <!-- Status On Duty (Interactive Button) -->
                                <td class="px-6 py-4 text-center">
                                    <button 
                                        type="button"
                                        :disabled="isLockedForActor(user)"
                                        @click="toggleUserDuty(user)"
                                        :class="[
                                            user.is_on_duty ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200',
                                            isLockedForActor(user)
                                                ? 'opacity-60 cursor-not-allowed'
                                                : (user.is_on_duty ? 'hover:bg-emerald-100 cursor-pointer active:scale-95' : 'hover:bg-slate-200 cursor-pointer active:scale-95')
                                        ]"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-black border transition-all shadow-2xs"
                                        :title="isLockedForActor(user) ? 'Akun Owner Mitra terkunci (hanya dapat dikelola Super Admin Pusat)' : (user.is_on_duty ? 'Klik untuk set OFF DUTY' : 'Klik untuk set ON DUTY')"
                                    >
                                        <span :class="user.is_on_duty ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'" class="w-1.5 h-1.5 rounded-full"></span>
                                        <span>{{ user.is_on_duty ? 'ON DUTY' : 'OFF DUTY' }}</span>
                                    </button>
                                </td>

                                <!-- Toggle Aktif Akun -->
                                <td class="px-6 py-4 text-center">
                                    <button 
                                        type="button"
                                        :disabled="user.id === $page.props.auth?.user?.id || user.id === 1 || isLockedForActor(user)"
                                        @click="toggleActive(user)" 
                                        :class="[
                                            user.is_active ? 'bg-blue-600' : 'bg-slate-200',
                                            user.id === $page.props.auth?.user?.id || user.id === 1 || isLockedForActor(user) ? 'opacity-60 cursor-not-allowed' : 'cursor-pointer active:scale-95',
                                            'relative inline-flex flex-shrink-0 h-6 w-11 border-2 border-transparent rounded-full transition-colors ease-in-out duration-200 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-blue-500 shadow-2xs'
                                        ]"
                                        :title="isLockedForActor(user) ? 'Akun Owner Mitra terkunci (hanya dapat dikelola Super Admin Pusat)' : (user.id === $page.props.auth?.user?.id || user.id === 1 ? 'Akun login/Superadmin tidak dapat dinonaktifkan' : (user.is_active ? 'Klik untuk nonaktifkan user' : 'Klik untuk aktifkan user'))"
                                    >
                                        <span class="sr-only">Toggle Status</span>
                                        <span 
                                            aria-hidden="true" 
                                            :class="[user.is_active ? 'translate-x-5' : 'translate-x-0', 'pointer-events-none inline-block h-5 w-5 rounded-full bg-white shadow transform ring-0 transition ease-in-out duration-200']"
                                        ></span>
                                    </button>
                                </td>

                                <!-- Bergabung -->
                                <td class="px-6 py-4 text-xs text-slate-500 font-medium">
                                    {{ new Date(user.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) }}
                                </td>

                                <!-- Aksi -->
                                <td class="px-6 py-4 text-center text-sm font-medium">
                                    <div v-if="isLockedForActor(user)" class="flex items-center justify-center">
                                        <span
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-slate-100 text-slate-500 border border-slate-200 text-[11px] font-extrabold cursor-not-allowed select-none"
                                            title="Akun Owner / Full Mitra terkunci. Hanya Super Admin Holding Pusat yang dapat mengedit atau menghapus akun ini."
                                        >
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            <span>Terkunci</span>
                                        </span>
                                    </div>
                                    <div v-else class="flex items-center justify-center gap-1">
                                        <!-- Pintasan Buat SK Mutasi (Khusus HRD & Finance) -->
                                        <Link
                                            v-if="user.employee_id && can('hr_mutations_create')"
                                            :href="`/employee-mutations?create_for=${user.employee_id}`"
                                            class="text-amber-700 hover:text-amber-900 p-2 bg-amber-50 hover:bg-amber-100 border border-amber-200 rounded-xl transition-all"
                                            title="Buat Surat Mutasi, Pindah Area, Role & Perubahan Gaji"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                        </Link>

                                        <button 
                                            @click="openEditModal(user)" 
                                            class="text-indigo-600 hover:text-indigo-900 p-2 hover:bg-indigo-50 rounded-xl transition-all cursor-pointer"
                                            title="Edit User"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        </button>
                                        
                                        <button 
                                            v-if="user.id !== $page.props.auth?.user?.id && user.id !== 1"
                                            @click="deleteUser(user)" 
                                            class="text-rose-600 hover:text-rose-900 p-2 hover:bg-rose-50 rounded-xl transition-all cursor-pointer"
                                            title="Hapus User"
                                        >
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                        <span v-else class="text-slate-300 p-2 cursor-not-allowed" title="Akun login/Superadmin tidak dapat dihapus">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                        </span>
                                    </div>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!users.data || users.data.length === 0">
                                <td colspan="7" class="px-6 py-16 text-center text-slate-500">
                                    <div class="max-w-xs mx-auto space-y-3">
                                        <div class="w-12 h-12 mx-auto rounded-2xl bg-slate-100 flex items-center justify-center text-2xl">
                                            🔍
                                        </div>
                                        <div class="font-extrabold text-slate-800 text-sm">Tidak ada data pengguna ditemukan</div>
                                        <p class="text-xs text-slate-400">
                                            {{ search || filterRole || filterStatus || filterArea || filterType ? 'Coba sesuaikan kata kunci pencarian atau filter role/area.' : 'Belum ada pengguna yang ditambahkan.' }}
                                        </p>
                                        <div class="pt-1">
                                            <button 
                                                v-if="search || filterRole || filterStatus || filterArea || filterType" 
                                                @click="resetAllFilters" 
                                                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs rounded-xl transition-all cursor-pointer"
                                            >
                                                Tampilkan Semua
                                            </button>
                                            <button 
                                                v-else 
                                                @click="openCreateModal" 
                                                class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs rounded-xl transition-all cursor-pointer"
                                            >
                                                + Tambah User Baru
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Pagination -->
                <div v-if="users.links?.length > 3" class="px-6 py-4 border-t border-slate-100 bg-slate-50/50 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <span class="text-xs font-semibold text-slate-600">
                        Menampilkan <span class="font-bold text-slate-900">{{ users.from || 0 }}</span> - <span class="font-bold text-slate-900">{{ users.to || 0 }}</span> dari <span class="font-bold text-slate-900">{{ users.total || 0 }}</span> user
                    </span>
                    <div class="flex gap-1 overflow-x-auto">
                        <Link 
                            v-for="(link, i) in users.links" 
                            :key="i" 
                            :href="link.url || '#'" 
                            class="px-3.5 py-1.5 text-xs rounded-xl transition-colors border"
                            :class="[
                                link.active ? 'bg-blue-600 border-blue-600 text-white font-bold shadow-xs' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-100',
                                !link.url ? 'opacity-40 cursor-not-allowed' : ''
                            ]"
                            v-html="link.label"
                        >
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Modal (Teleported to body) -->
        <Teleport to="body">
            <div 
                v-if="isModalOpen" 
                class="fixed inset-0 z-[100] overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4"
                role="dialog" 
                aria-modal="true"
            >
                <div class="fixed inset-0" @click="closeModal"></div>
                
                <div class="relative bg-white rounded-3xl shadow-2xl w-full max-w-2xl max-h-[92vh] overflow-y-auto border border-slate-100 z-10 animate-fade-in-up">
                    <!-- Modal Header -->
                    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/70 sticky top-0 z-20 backdrop-blur-md">
                        <div>
                            <h3 class="text-base font-extrabold text-slate-900">
                                {{ isEditing ? 'Edit Pengguna' : 'Tambah Pengguna Baru' }}
                            </h3>
                            <p class="text-[11px] text-slate-500 mt-0.5">
                                {{ isEditing ? 'Perbarui informasi akun, role akses, dan payroll' : 'Buat akun login baru dan atur hak akses pengguna' }}
                            </p>
                        </div>
                        <button 
                            @click="closeModal" 
                            class="text-slate-400 hover:text-slate-600 p-1.5 rounded-xl hover:bg-slate-100 transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submit" class="p-6 space-y-5">
                        <!-- Employee Quick Picker (Create mode - Tampil Konsisten di Pusat & Mitra) -->
                        <div v-if="!isEditing" class="p-3.5 bg-blue-50/70 border border-blue-200/80 rounded-2xl space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="block text-xs font-black text-blue-900 uppercase tracking-wider flex items-center gap-1.5">
                                    <span>👤</span>
                                    <span>Sinkron dari Data Karyawan (Opsional)</span>
                                </label>
                                <div class="flex items-center gap-2">
                                    <span class="text-[10px] text-blue-600 font-bold">Auto-fill otomatis</span>
                                    <Link
                                        v-if="can('menu_hr_employees')"
                                        href="/employees"
                                        class="text-[10px] font-extrabold text-indigo-700 hover:text-indigo-900 bg-white px-2 py-0.5 rounded-lg border border-blue-200 transition-colors"
                                    >
                                        + Data Karyawan
                                    </Link>
                                </div>
                            </div>
                            <select 
                                v-model="selectedEmployeeId" 
                                @change="onEmployeeSelect"
                                class="w-full text-xs font-semibold px-3 py-2 bg-white border border-blue-200 rounded-xl focus:ring-2 focus:ring-blue-500 text-slate-800"
                            >
                                <option value="">{{ employees && employees.length > 0 ? '-- Input Bebas / User Non-Karyawan --' : '-- Input Baru (Otomatis Tersinkron ke Data Karyawan) --' }}</option>
                                <option v-for="emp in (employees || [])" :key="emp.id" :value="emp.id">
                                    {{ emp.name }} ({{ emp.position || 'Staff' }} - {{ emp.email || 'tanpa email' }})
                                </option>
                            </select>
                        </div>

                        <!-- Basic Information -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    Nama Lengkap <span class="text-rose-500">*</span>
                                </label>
                                <input 
                                    v-model="form.name" 
                                    type="text" 
                                    required 
                                    placeholder="Contoh: Budi Prasetyo"
                                    class="w-full px-3.5 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm font-bold text-slate-800 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                                >
                                <p v-if="form.errors.name" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.name }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    Email Akun <span class="text-rose-500">*</span>
                                </label>
                                <input 
                                    v-model="form.email" 
                                    type="email" 
                                    required 
                                    placeholder="user@isp.local"
                                    class="w-full px-3.5 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm font-mono text-slate-800 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                                >
                                <p v-if="form.errors.email" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.email }}</p>
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    No. HP / WhatsApp <span class="text-slate-400 font-normal normal-case">(Untuk Notifikasi WA Tugas Teknisi / Staf)</span>
                                </label>
                                <input 
                                    v-model="form.phone" 
                                    type="text" 
                                    placeholder="Contoh: 081234567890"
                                    class="w-full px-3.5 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm font-semibold text-slate-800 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                                >
                                <p v-if="form.errors.phone" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.phone }}</p>
                            </div>
                        </div>

                        <!-- Role & Primary Area -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    Role / Hak Akses <span class="text-rose-500">*</span>
                                </label>
                                <select 
                                    v-model="form.role" 
                                    required
                                    class="w-full px-3.5 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm font-bold text-slate-800 capitalize focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                                >
                                    <option value="" disabled>-- Pilih Role --</option>
                                    <option v-for="r in roles" :key="r" :value="r">{{ r }}</option>
                                </select>
                                <p v-if="form.errors.role" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.role }}</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    Area Utama
                                </label>
                                <select 
                                    v-model="form.area_id" 
                                    class="w-full px-3.5 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm font-medium text-slate-800 focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500"
                                >
                                    <option :value="null">Semua Area (Global)</option>
                                    <option v-for="area in areas" :key="area.id" :value="area.id">{{ area.name }}</option>
                                </select>
                                <p v-if="form.errors.area_id" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.area_id }}</p>
                            </div>
                        </div>

                        <!-- Multi-Area Access -->
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider">Akses Data Multi-Area (Opsional)</label>
                                <span class="text-[10px] font-semibold px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 border border-blue-200">Khusus Akses Data, Bukan Lokasi Absen</span>
                            </div>
                            <p class="text-[11px] text-slate-500 mb-2">Pilih area tambahan yang datanya dapat diakses oleh user ini di aplikasi. <strong>Tidak memengaruhi lokasi/kunci absen karyawan</strong> (lokasi absen diatur terpisah di Data Karyawan).</p>
                            <div v-if="areas && areas.length > 0" class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-36 overflow-y-auto p-2.5 border border-slate-200 rounded-xl bg-slate-50/80">
                                <label v-for="area in areas" :key="area.id" class="flex items-center gap-2 cursor-pointer p-1.5 hover:bg-white rounded-lg transition-colors">
                                    <input 
                                        type="checkbox" 
                                        :value="area.id" 
                                        v-model="form.accessible_areas" 
                                        class="w-4 h-4 text-blue-600 rounded border-slate-300 focus:ring-blue-500"
                                    >
                                    <span class="text-xs font-medium text-slate-700">{{ area.name }}</span>
                                </label>
                            </div>
                            <div v-else class="p-3 border border-slate-200 rounded-xl bg-slate-50/80 text-xs text-slate-400 italic">
                                Belum ada data area wilayah yang dibuat.
                            </div>
                        </div>

                        <!-- Password & Active Switch -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                            <div>
                                <label class="block text-xs font-bold text-slate-700 uppercase tracking-wider mb-1">
                                    Password <span v-if="!isEditing" class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <input 
                                        v-model="form.password" 
                                        :type="showPassword ? 'text' : 'password'" 
                                        :required="!isEditing" 
                                        class="w-full pl-3.5 pr-10 py-2 border border-slate-300 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500" 
                                        placeholder="Minimal 8 karakter"
                                    >
                                    <button 
                                        type="button" 
                                        @click="showPassword = !showPassword" 
                                        class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                    >
                                        <svg v-if="showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>
                                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    </button>
                                </div>
                                <p v-if="isEditing" class="text-[11px] text-slate-400 mt-1">Biarkan kosong jika tidak ingin merubah password.</p>
                                <p v-if="form.errors.password" class="mt-1 text-xs text-rose-500 font-medium">{{ form.errors.password }}</p>
                            </div>

                            <div class="p-3 bg-slate-50 border border-slate-200 rounded-2xl flex items-center justify-between mt-2">
                                <div>
                                    <label for="modal_is_active" class="block text-xs font-bold text-slate-800 cursor-pointer">Status Aktif</label>
                                    <p class="text-[11px] text-slate-500">Izin login ke aplikasi</p>
                                </div>
                                <input 
                                    id="modal_is_active" 
                                    type="checkbox" 
                                    v-model="form.is_active" 
                                    class="h-4 w-4 text-blue-600 focus:ring-blue-500 border-slate-300 rounded cursor-pointer"
                                >
                            </div>
                        </div>

                        <!-- Modal Actions -->
                        <div class="pt-3 flex justify-end gap-2.5 border-t border-slate-100">
                            <button 
                                type="button" 
                                @click="closeModal" 
                                class="px-5 py-2.5 text-xs font-bold text-slate-700 bg-white border border-slate-300 rounded-xl hover:bg-slate-50 transition-all cursor-pointer"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="form.processing" 
                                class="px-5 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 active:scale-95 rounded-xl shadow-xs transition-all disabled:opacity-50 flex items-center gap-2 cursor-pointer"
                            >
                                <svg v-if="form.processing" class="animate-spin -ml-1 mr-2 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>{{ form.processing ? 'Menyimpan...' : (isEditing ? 'Simpan Perubahan' : 'Simpan User') }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<script setup>
import { ref } from 'vue';
import { useForm, router, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { usePermission } from '@/Composables/usePermission';
import Swal from 'sweetalert2';

const { can } = usePermission();

function debounce(func, timeout = 300) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => { func.apply(this, args); }, timeout);
    };
}

const props = defineProps({
    users: Object,
    stats: Object,
    areas: Array,
    roles: Array,
    employees: Array,
    filters: Object,
    isHoldingSuperAdmin: {
        type: Boolean,
        default: false,
    },
});

const isOwnerMitraUser = (user) => {
    if (!user) return false;
    if (user.is_owner_mitra === true) return true;
    return String(user.role || '').trim().toLowerCase() === 'owner mitra';
};

const isLockedForActor = (user) => {
    if (!user) return false;
    if (user.can_manage === false) return true;
    return (isOwnerMitraUser(user) || Number(user.id) === 1) && !props.isHoldingSuperAdmin;
};

const search = ref(props.filters?.search || '');
const filterRole = ref(props.filters?.role || '');
const filterArea = ref(props.filters?.area_id || '');
const filterStatus = ref(props.filters?.status || '');
const filterType = ref(props.filters?.type || '');
const isModalOpen = ref(false);
const isEditing = ref(false);
const showPassword = ref(false);
const selectedEmployeeId = ref('');

const form = useForm({
    id: null,
    name: '',
    email: '',
    phone: '',
    password: '',
    role: 'teknisi',
    area_id: null,
    accessible_areas: [],
    is_active: true,
});

const getRoleBadgeClass = (role) => {
    switch ((role || '').toLowerCase()) {
        case 'owner mitra':
            return 'bg-violet-50 text-violet-800 border-violet-300';
        case 'admin':
        case 'super admin':
        case 'manager':
            return 'bg-purple-50 text-purple-700 border-purple-200';
        case 'teknisi':
        case 'teknisi-2':
        case 'teknisi tim serbu':
        case 'kepala teknisi':
            return 'bg-blue-50 text-blue-700 border-blue-200';
        case 'maintenance':
        case 'maintenance-1':
            return 'bg-amber-50 text-amber-700 border-amber-200';
        case 'noc':
        case 'infrastruktur':
            return 'bg-teal-50 text-teal-700 border-teal-200';
        case 'cs':
        case 'customer care':
        case 'admin cs':
        case 'admin/cs':
        case 'admin / cs':
            return 'bg-pink-50 text-pink-700 border-pink-200';
        case 'sales':
        case 'collector':
        case 'kolektor & sales':
        case 'kolektor':
            return 'bg-emerald-50 text-emerald-700 border-emerald-200';
        case 'finance':
        case 'hrd':
        case 'hrd & finance':
        case 'staff administrasi':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        case 'reseller':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'affiliate':
            return 'bg-orange-50 text-orange-700 border-orange-200';
        case 'customer':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
};

const performSearch = () => {
    router.get('/users', {
        search: search.value || undefined,
        role: filterRole.value || undefined,
        area_id: filterArea.value || undefined,
        status: filterStatus.value || undefined,
        type: filterType.value || undefined,
    }, { preserveState: true, preserveScroll: true, replace: true });
};

const onSearch = debounce(() => {
    performSearch();
}, 300);

const resetSearch = () => {
    search.value = '';
    performSearch();
};

const resetAllFilters = () => {
    search.value = '';
    filterRole.value = '';
    filterArea.value = '';
    filterStatus.value = '';
    filterType.value = '';
    router.get('/users', {}, { preserveState: true, replace: true });
};

const mapPositionToRoleName = (position) => {
    const p = String(position || '').trim().toLowerCase();
    if (!p) return 'cs';
    if ((p.includes('admin') && (p.includes('cs') || p.includes('customer'))) || p === 'admin/cs' || p === 'admin / cs') return 'admin cs';
    if (p.includes('collector') || p.includes('kolektor')) return 'collector';
    if (p.includes('teknisi') || p.includes('tim serbu') || p.includes('infrastruktur')) return 'teknisi';
    if (p.includes('maintenance')) return 'maintenance';
    if (p.includes('hrd') && (p.includes('finance') || p.includes('keuangan'))) return 'hrd & finance';
    if (p.includes('finance') || p.includes('keuangan') || p.includes('kasir')) return 'finance';
    if (p.includes('hrd')) return 'hrd';
    if (p.includes('noc')) return 'noc';
    if (p.includes('sales') || p.includes('marketing')) return 'sales';
    if (p.includes('manajer') || p.includes('manager')) return 'manager';
    if (p.includes('customer care') || p === 'cs') return 'cs';
    if (p.includes('staff administrasi') || p.includes('administrasi')) return 'staff administrasi';
    if (p.includes('super admin') || p === 'admin') return 'admin';
    return p;
};

const onEmployeeSelect = () => {
    if (!selectedEmployeeId.value) return;
    const emp = (props.employees || []).find(e => e.id === Number(selectedEmployeeId.value));
    if (emp) {
        form.name = emp.name;
        if (emp.email) form.email = emp.email;
        if (emp.phone) form.phone = emp.phone;
        if (emp.position) {
            const availableRoles = (props.roles || []).map(r => String(r).toLowerCase());
            const mapped = mapPositionToRoleName(emp.position);
            const exact = String(emp.position).trim().toLowerCase();
            const mitraAliasFallback = {
                'cs': 'admin cs',
                'staff administrasi': 'admin cs',
                'maintenance': 'teknisi',
                'hrd & finance': 'finance',
                'hrd': 'admin cs',
            }[mapped] || mapped;

            if (availableRoles.includes(mapped)) {
                form.role = mapped;
            } else if (availableRoles.includes(exact)) {
                form.role = exact;
            } else if (availableRoles.includes(mitraAliasFallback)) {
                form.role = mitraAliasFallback;
            } else {
                form.role = mapped;
            }
        }
        if (emp.area_id) form.area_id = emp.area_id;
    }
};

function openCreateModal() {
    isEditing.value = false;
    showPassword.value = false;
    selectedEmployeeId.value = '';
    form.reset();
    form.clearErrors();
    form.id = null;
    form.role = 'teknisi';
    form.is_active = true;
    isModalOpen.value = true;
}

function openEditModal(user) {
    if (isLockedForActor(user)) return;
    isEditing.value = true;
    showPassword.value = false;
    selectedEmployeeId.value = '';
    form.reset();
    form.clearErrors();
    form.id = user.id;
    form.name = user.name;
    form.email = user.email;
    form.phone = user.phone || '';
    form.role = user.role;
    form.area_id = user.area_id;
    form.accessible_areas = Array.isArray(user.accessible_areas) ? user.accessible_areas.map(Number) : [];
    form.password = '';
    form.is_active = Boolean(user.is_active);
    isModalOpen.value = true;
}

function closeModal() {
    isModalOpen.value = false;
    setTimeout(() => {
        form.reset();
        form.clearErrors();
        isEditing.value = false;
        showPassword.value = false;
    }, 200);
}

function submit() {
    const url = isEditing.value && form.id
        ? `/users/${form.id}/update`
        : '/users';

    form.post(url, {
        preserveScroll: true,
        onSuccess: () => {
            closeModal();
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Berhasil!',
                text: isEditing.value ? 'Data user berhasil diperbarui.' : 'User baru berhasil ditambahkan.',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
        },
        onError: (err) => {
            const firstErr = Object.values(err || {})[0] || 'Periksa kembali formulir input.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: firstErr,
                confirmButtonColor: '#2563eb'
            });
        }
    });
}

function toggleActive(user) {
    if (isLockedForActor(user)) return;
    router.post(`/users/${user.id}/toggle`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Status Diperbarui',
                text: `Status user ${user.name} berhasil diperbarui.`,
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true
            });
        },
        onError: (err) => {
            const firstErr = Object.values(err || {})[0] || 'Gagal memperbarui status user.';
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'error',
                title: 'Gagal',
                text: firstErr,
                showConfirmButton: false,
                timer: 2500,
            });
        }
    });
}

function toggleUserDuty(user) {
    if (isLockedForActor(user)) return;
    router.post(`/users/${user.id}/toggle-duty`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Status Tugas Diperbarui',
                text: `Status On Duty user ${user.name} berhasil diubah.`,
                showConfirmButton: false,
                timer: 2000,
                timerProgressBar: true
            });
        },
        onError: (err) => {
            const firstErr = Object.values(err || {})[0] || 'Gagal mengubah status On Duty.';
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'error',
                title: 'Gagal',
                text: firstErr,
                showConfirmButton: false,
                timer: 2500,
            });
        }
    });
}

function deleteUser(user) {
    if (isLockedForActor(user)) return;
    Swal.fire({
        title: 'Hapus User?',
        html: `Apakah Anda yakin ingin menghapus akun <strong>"${user.name}"</strong> (${user.email})?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus User',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(`/users/${user.id}/delete`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Berhasil Dihapus',
                        text: `User ${user.name} berhasil dihapus.`,
                        showConfirmButton: false,
                        timer: 2500,
                        timerProgressBar: true
                    });
                },
                onError: (err) => {
                    const firstErr = Object.values(err || {})[0] || 'Tidak dapat menghapus user.';
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menghapus',
                        text: firstErr,
                        confirmButtonColor: '#e11d48'
                    });
                }
            });
        }
    });
}
</script>
