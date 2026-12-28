<template>
    <component :is="layoutComponent" title="Voucher Offline" subtitle="Daftar voucher yang sedang tidak terhubung / offline">
        <div v-if="layoutComponent === ClientAreaLayout" class="ws-hero-compact relative overflow-hidden rounded-2xl bg-white dark:bg-slate-900/85 border border-slate-200/80 dark:border-slate-700/70 px-5 py-3.5 mb-4 shadow-xs">
            <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-slate-500 via-indigo-500 to-violet-500 opacity-85"></div>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700">
                            <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                            Monitoring Sesi Offline
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">Voucher Offline</h1>
                    <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-0.5">Daftar voucher yang sedang tidak terhubung atau terputus dari jaringan hotspot.</p>
                </div>
                <Link href="/client-area/dashboard" class="px-4 py-2.5 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/80 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap self-start sm:self-auto">
                    <svg class="w-4 h-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    <span>Dashboard</span>
                </Link>
            </div>
        </div>
        <!-- Summary (Compact Telemetry Tile) -->
        <div class="flex flex-wrap items-center gap-2 mb-2.5">
            <div class="relative overflow-hidden group bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-800 rounded-xl px-3 py-2 shadow-2xs flex items-center gap-2.5">
                <span class="w-1 h-7 group-hover:h-9 rounded-full bg-gradient-to-b from-slate-500 to-indigo-500 shrink-0 transition-all"></span>
                <div class="w-8 h-8 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/70 dark:border-slate-700 flex items-center justify-center shrink-0">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728M5.636 18.364a9 9 0 010-12.728M12 12h.01"/></svg>
                </div>
                <div>
                    <p class="text-[9.5px] uppercase tracking-wider text-slate-400 font-bold leading-none">Voucher Offline</p>
                    <p class="text-base sm:text-[17px] font-black text-slate-900 dark:text-white leading-none tabular-nums mt-1">{{ offlineUsers.length }}</p>
                </div>
            </div>
        </div>

        <DataTable
            :columns="columns"
            :data="paginatedData.data"
            :pagination="paginatedData"
            searchPlaceholder="Cari kode, profile, reseller..."
            @search="handleSearch"
            :collapsibleFilters="true"
            :clientSidePagination="true"
        >
            <template #actions>
                <button id="btn-refresh-offline" @click="refresh" class="bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs py-1.5 px-3.5 rounded-xl shadow-2xs flex items-center gap-1.5 transition cursor-pointer">
                    <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': refreshing }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    Refresh
                </button>
            </template>

            <template #row="{ row, index }">
                <td class="text-gray-500 text-xs text-center">
                    {{ (paginatedData.current_page - 1) * paginatedData.per_page + index + 1 }}
                </td>
                <td>
                    <span class="inline-flex px-2 py-1 bg-gray-50 text-gray-700 border border-gray-200 rounded text-xs font-mono font-bold tracking-widest">{{ row.code }}</span>
                </td>
                <td>
                    <span class="inline-flex px-2 py-1 bg-indigo-50 text-indigo-700 border border-indigo-200 rounded text-[10px] font-bold uppercase whitespace-nowrap">{{ row.profile || '-' }}</span>
                </td>
                <td>
                    <span class="text-sm font-semibold text-gray-900">{{ row.reseller }}</span>
                </td>
                <td>
                    <div class="flex flex-col">
                        <span class="font-mono text-xs text-gray-700">{{ row.ip_address || '-' }}</span>
                        <span class="font-mono text-[10px] text-gray-400">{{ row.mac_address || '-' }}</span>
                    </div>
                </td>
                <td>
                    <div class="flex flex-col">
                        <span class="text-xs text-red-500 font-medium whitespace-nowrap">Last Logout:</span>
                        <span class="text-[10px] text-gray-600">{{ formatDate(row.last_logout) || 'Belum Login' }}</span>
                    </div>
                </td>
            </template>
            <template #rowActions="{ row }">
                <div class="flex items-center justify-end">
                    <button
                        :id="`btn-toggle-${row.id}`"
                        @click="toggleStatus(row)"
                        :disabled="toggling === row.id"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md text-xs font-bold transition-colors disabled:opacity-50"
                        :class="row.is_active ? 'text-orange-600 bg-orange-50 hover:bg-orange-500 hover:text-white' : 'text-emerald-600 bg-emerald-50 hover:bg-emerald-500 hover:text-white'"
                        :title="row.is_active ? 'Nonaktifkan Voucher' : 'Aktifkan Voucher'"
                    >
                        <svg v-if="toggling === row.id" class="w-3.5 h-3.5 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        <svg v-else-if="row.is_active" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 5.636a9 9 0 010 12.728m0 0l-2.829-2.829m2.829 2.829L21 21M15.536 8.464a5 5 0 010 7.072m0 0l-2.829-2.829m-4.243-4.242a9 9 0 00-12.728 0m0 0l2.829 2.829M5.636 5.636l12.728 12.728"/></svg>
                        <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        {{ row.is_active ? 'DISABLE' : 'ENABLE' }}
                    </button>
                </div>
            </template>
        </DataTable>
    </component>
</template>

<script setup>
import { ref, computed } from 'vue';
import { router, Link, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import ClientAreaLayout from '@/Layouts/ClientAreaLayout.vue';

const page = usePage();
const layoutComponent = computed(() => {
    const user = page.props.auth?.user;
    const role = String(user?.role || '').toLowerCase();
    const portal = String(user?.login_portal || '').toLowerCase();
    const spatieRoles = Array.isArray(user?.roles) ? user.roles : [];
    const hasResellerRole = spatieRoles.some(r => ['reseller', 'biller'].includes(String(typeof r === 'string' ? r : (r?.name || '')).toLowerCase()));
    const hasAdmin = ['admin', 'super admin', 'superadmin', 'super-admin'].includes(role)
        || spatieRoles.some(r => ['admin', 'super admin', 'superadmin', 'super-admin'].includes(String(typeof r === 'string' ? r : (r?.name || '')).toLowerCase()));

    if (hasAdmin && portal !== 'reseller') return AppLayout;

    return ['reseller', 'biller', 'customer'].includes(role) || hasResellerRole || portal === 'reseller'
        ? ClientAreaLayout
        : AppLayout;
});
import DataTable from '@/Components/DataTable.vue';

const props = defineProps({
    offlineUsers: { type: Array, default: () => [] },
});

const columns = [
    { key: 'index', label: '#' },
    { key: 'code', label: 'KODE VOUCHER' },
    { key: 'profile', label: 'PROFIL' },
    { key: 'reseller', label: 'RESELLER' },
    { key: 'ip_mac', label: 'IP / MAC ADDRESS' },
    { key: 'last_logout', label: 'STATUS' },
];

const refreshing = ref(false);
const toggling = ref(null);
const search = ref('');
const currentPage = ref(1);
const perPage = 15;

const filteredData = computed(() => {
    let result = props.offlineUsers;
    if (search.value) {
        const query = search.value.toLowerCase();
        result = result.filter(v => 
            (v.code && v.code.toLowerCase().includes(query)) ||
            (v.profile && v.profile.toLowerCase().includes(query)) ||
            (v.reseller && v.reseller.toLowerCase().includes(query)) ||
            (v.ip_address && v.ip_address.toLowerCase().includes(query)) ||
            (v.mac_address && v.mac_address.toLowerCase().includes(query))
        );
    }
    return result;
});

const paginatedData = computed(() => {
    const start = (currentPage.value - 1) * perPage;
    const end = start + perPage;
    return {
        data: filteredData.value.slice(start, end),
        current_page: currentPage.value,
        last_page: Math.ceil(filteredData.value.length / perPage),
        per_page: perPage,
        total: filteredData.value.length,
        links: [] // Simplified for client side
    };
});

function handleSearch(val) {
    search.value = val;
    currentPage.value = 1; // Reset page
}

function refresh() {
    refreshing.value = true;
    router.reload({
        only: ['offlineUsers'],
        onFinish: () => (refreshing.value = false),
    });
}

function toggleStatus(row) {
    const action = row.is_active ? 'Nonaktifkan' : 'Aktifkan';
    if (!confirm(`${action} voucher ${row.code}?`)) return;
    toggling.value = row.id;
    router.post(`/vouchers/${row.id}/toggle-status`, {}, {
        preserveScroll: true,
        onFinish: () => (toggling.value = null),
    });
}

function formatDate(isoString) {
    if (!isoString) return '-';
    const date = new Date(isoString);
    return date.toLocaleString('id-ID', {
        day: '2-digit', month: 'short', hour: '2-digit', minute: '2-digit'
    });
}
</script>
