<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { usePermission } from '@/Composables/usePermission';

const page = usePage();
const { can, hasRole } = usePermission();

const isSuperOrAdmin = computed(() => hasRole(['admin', 'super admin', 'superadmin', 'super-admin']));

const isPaidMasked = computed(() => {
    const dm = page.props?.dataMasking;
    if (!dm || !dm.is_masked || !dm.hide_sidebar_menu || !Array.isArray(dm.masked_modules)) {
        return false;
    }
    if (!dm.preview_mode && dm.scope === 'all_except_super_admin') {
        return false;
    }
    return dm.masked_modules.includes('customers');
});

const hasPerm = (perm) => {
    if (!perm) return true;
    if (isSuperOrAdmin.value) return true;
    return can(perm);
};

const ALL_TABS = [
    {
        id: 'paid',
        href: '/customers/paid',
        label: 'Pelanggan Berbayar',
        icon: '⭐',
        match: (url) => url.startsWith('/customers/paid') || url.startsWith('/customers/berbayar'),
        permission: 'menu_customers_active',
        checkMasked: true,
    },
    {
        id: 'gratis',
        href: '/customers/gratis',
        label: 'Pelanggan Gratis & CSR',
        icon: '🎁',
        match: (url) => url.startsWith('/customers/gratis'),
        permission: 'menu_customers_gratis',
        checkMasked: false,
    },
    {
        id: 'free-home',
        href: '/customers/free-home',
        label: 'Pelanggan Free Home',
        icon: '🏠',
        match: (url) => url.startsWith('/customers/free-home'),
        permission: 'menu_customers_free_home',
        checkMasked: false,
    },
];

const currentUrl = computed(() => (page.url || '').split('?')[0]);

const visibleTabs = computed(() =>
    ALL_TABS.filter((tab) => {
        if (tab.checkMasked && isPaidMasked.value) return false;
        return hasPerm(tab.permission);
    })
);
</script>

<template>
    <div
        v-if="visibleTabs.length > 0"
        class="rounded-2xl border p-2 shadow-2xs transition-colors"
        :style="{
            backgroundColor: 'var(--ws-surface)',
            borderColor: 'var(--ws-border)',
        }"
    >
        <div
            class="flex items-center gap-1.5 overflow-x-auto pb-0.5"
            style="scrollbar-width: thin;"
            role="tablist"
            aria-label="Kategori Layanan Pelanggan"
        >
            <Link
                v-for="tab in visibleTabs"
                :key="tab.id"
                :href="tab.href"
                role="tab"
                :aria-selected="tab.match(currentUrl)"
                class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl text-xs font-bold whitespace-nowrap transition-all shrink-0 border"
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
