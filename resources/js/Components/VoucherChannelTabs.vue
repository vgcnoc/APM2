<script setup>
import { computed } from 'vue';

const props = defineProps({
    modelValue: {
        type: String,
        default: '',
    },
    counts: {
        type: Object,
        default: () => ({ all: 0, consignment: 0, reseller: 0, office: 0 }),
    },
    isReseller: {
        type: Boolean,
        default: false,
    },
    subtitle: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['update:modelValue', 'select']);

const tabs = computed(() => {
    const list = [
        {
            key: '',
            icon: '📋',
            label: 'Semua Voucher',
            count: props.counts?.all ?? 0,
            activeBorder: 'border-indigo-600 dark:border-indigo-400',
            activeBg: 'bg-indigo-50/70 dark:bg-indigo-950/40',
            activeText: 'text-indigo-800 dark:text-indigo-200',
            badgeActive: 'bg-indigo-600 text-white',
        },
        {
            key: 'consignment',
            icon: '🤝',
            label: 'Konsinyasi',
            count: props.counts?.consignment ?? 0,
            activeBorder: 'border-teal-600 dark:border-teal-400',
            activeBg: 'bg-teal-50/70 dark:bg-teal-950/40',
            activeText: 'text-teal-800 dark:text-teal-200',
            badgeActive: 'bg-teal-600 text-white',
        },
        {
            key: 'reseller',
            icon: '📦',
            label: 'Dijual Reseller',
            count: props.counts?.reseller ?? 0,
            activeBorder: 'border-sky-600 dark:border-sky-400',
            activeBg: 'bg-sky-50/70 dark:bg-sky-950/40',
            activeText: 'text-sky-800 dark:text-sky-200',
            badgeActive: 'bg-sky-600 text-white',
        },
    ];

    if (!props.isReseller) {
        list.push({
            key: 'office',
            icon: '🏢',
            label: 'Dijual Kantor',
            count: props.counts?.office ?? 0,
            activeBorder: 'border-slate-800 dark:border-slate-300',
            activeBg: 'bg-slate-100/90 dark:bg-slate-800/80',
            activeText: 'text-slate-900 dark:text-white',
            badgeActive: 'bg-slate-800 dark:bg-slate-200 text-white dark:text-slate-900',
        });
    }

    return list;
});

const choose = (key) => {
    emit('update:modelValue', key);
    emit('select', key);
};
</script>

<template>
    <div class="mb-3 bg-white dark:bg-slate-900 border border-slate-200/85 dark:border-slate-800 rounded-2xl shadow-2xs overflow-hidden">
        <div
            class="flex items-center gap-1 p-1.5 overflow-x-auto"
            style="scrollbar-width: thin;"
            role="tablist"
            aria-label="Tab Pemisah Kanal Voucher"
        >
            <button
                v-for="tab in tabs"
                :key="tab.key || 'all'"
                type="button"
                role="tab"
                :aria-selected="modelValue === tab.key"
                @click="choose(tab.key)"
                :class="modelValue === tab.key
                    ? 'bg-slate-900 dark:bg-white text-white dark:text-slate-900 font-bold shadow-2xs'
                    : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200 hover:bg-slate-100/80 dark:hover:bg-slate-800/60 font-semibold'"
                class="flex items-center gap-2 px-3 py-1.5 text-xs whitespace-nowrap rounded-xl transition-all cursor-pointer shrink-0"
            >
                <span>{{ tab.label }}</span>
                <span
                    :class="modelValue === tab.key
                        ? 'bg-white/20 dark:bg-slate-900/15 text-white dark:text-slate-900'
                        : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300'"
                    class="px-1.5 py-0.5 rounded-md text-[10px] font-bold tabular-nums transition-colors"
                >
                    {{ Number(tab.count || 0).toLocaleString('id-ID') }}
                </span>
            </button>
        </div>
        <div v-if="subtitle" class="px-3.5 py-1.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900/60 text-[11px] text-slate-500 dark:text-slate-400 font-medium">
            {{ subtitle }}
        </div>
    </div>
</template>
