<script setup>
import { computed, onMounted, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { usePermission } from '@/Composables/usePermission';

const page = usePage();
const { can, hasRole } = usePermission();
const tabsContainerRef = ref(null);

const isSuperOrAdmin = computed(() => hasRole(['admin', 'super admin', 'superadmin', 'super-admin']));

const isModuleAllowed = (moduleKey) => {
    if (!moduleKey) return true;
    const company = page.props?.current_company;
    if (!company || company.is_holding) return true;
    if (!Array.isArray(company.allowed_modules)) return false;
    return company.allowed_modules.includes(moduleKey);
};

const hasPerm = (perm) => {
    if (!perm) return true;
    if (isSuperOrAdmin.value) return true;
    if (Array.isArray(perm)) return perm.some((p) => can(p));
    return can(perm);
};

const ALL_TABS = [
    {
        id: 'internet-packages',
        href: '/internet-packages',
        label: 'Paket Langganan',
        icon: '📦',
        match: (url) => url.startsWith('/internet-packages'),
        permission: 'menu_internet_packages',
    },
    {
        id: 'voucher-profiles',
        href: '/vouchers/profiles',
        label: 'Profil Voucher',
        icon: '🎫',
        match: (url) => url.startsWith('/vouchers/profiles'),
        permission: 'menu_vouchers_profiles',
        module: 'vouchers',
    },
    {
        id: 'areas',
        href: '/settings/areas',
        label: 'Master Area',
        icon: '🗺️',
        match: (url) => url.startsWith('/settings/areas'),
        permission: 'menu_settings_areas',
    },
    {
        id: 'income-categories',
        href: '/settings/income-categories',
        label: 'Kategori Pemasukan',
        icon: '💰',
        match: (url) => url.startsWith('/settings/income-categories'),
        permission: ['menu_income_categories', 'menu_settings_areas', 'menu_financial_reports'],
    },
    {
        id: 'expense-categories',
        href: '/settings/expense-categories',
        label: 'Kategori Pengeluaran',
        icon: '🏷️',
        match: (url) => url.startsWith('/settings/expense-categories'),
        permission: ['menu_expense_categories', 'menu_settings_areas', 'menu_financial_reports'],
    },
    {
        id: 'positions',
        href: '/positions',
        label: 'Posisi / Jabatan',
        icon: '🪪',
        match: (url) => url.startsWith('/positions'),
        permission: 'menu_hr_positions',
    },
    {
        id: 'shifts',
        href: '/shifts',
        label: 'Shift Kerja',
        icon: '🕒',
        match: (url) => url.startsWith('/shifts'),
        permission: 'menu_shifts',
    },
    {
        id: 'master-fees',
        href: '/settings/master-fees',
        label: 'Master Fee',
        icon: '💼',
        match: (url) => url.startsWith('/settings/master-fees'),
        permission: 'menu_master_fees',
    },
    {
        id: 'payroll-categories',
        href: '/settings/payroll-categories',
        label: 'Insentif & Potongan',
        icon: '🧾',
        match: (url) => url.startsWith('/settings/payroll-categories'),
        permission: 'menu_payroll_categories',
    },
];

const currentUrl = computed(() => (page.url || '').split('?')[0]);

const visibleTabs = computed(() =>
    ALL_TABS.filter((tab) => isModuleAllowed(tab.module) && hasPerm(tab.permission))
);

onMounted(() => {
    const el = tabsContainerRef.value?.querySelector('[data-active-tab="true"]');
    if (el && typeof el.scrollIntoView === 'function') {
        el.scrollIntoView({ behavior: 'auto', block: 'nearest', inline: 'center' });
    }
});
</script>

<template>
    <div
        v-if="visibleTabs.length > 0"
        class="mb-5 rounded-2xl border p-2 shadow-2xs transition-colors"
        :style="{
            backgroundColor: 'var(--ws-surface)',
            borderColor: 'var(--ws-border)',
        }"
    >
        <div
            ref="tabsContainerRef"
            class="flex items-center gap-1.5 overflow-x-auto pb-0.5"
            style="scrollbar-width: thin;"
            role="tablist"
            aria-label="Navigasi Master Data"
        >
            <Link
                v-for="tab in visibleTabs"
                :key="tab.id"
                :href="tab.href"
                role="tab"
                :aria-selected="tab.match(currentUrl)"
                :data-active-tab="tab.match(currentUrl) ? 'true' : 'false'"
                class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition-all shrink-0 border"
                :style="tab.match(currentUrl)
                    ? {
                        background: 'var(--ws-accent-gradient, var(--ws-accent))',
                        color: '#ffffff',
                        borderColor: 'transparent',
                        boxShadow: '0 4px 14px -3px var(--ws-accent-glow)',
                    }
                    : {
                        backgroundColor: 'transparent',
                        color: 'var(--ws-text)',
                        borderColor: 'transparent',
                    }"
            >
                <span class="text-sm leading-none select-none">{{ tab.icon }}</span>
                <span>{{ tab.label }}</span>
            </Link>
        </div>
    </div>
</template>
