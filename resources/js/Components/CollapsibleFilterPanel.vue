<template>
    <div
        :class="[
            'ws-filter-panel bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-800 shadow-2xs transition-colors',
            dense ? 'p-2.5 sm:px-3.5 sm:py-2.5' : 'p-3 sm:px-4 sm:py-3',
            containerClass,
        ]"
    >
        <!-- Primary Always-Visible Compact Toolbar -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-2.5 min-w-0">
            <div class="flex flex-wrap items-center gap-2 flex-1 min-w-0">
                <slot name="toolbar" />
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    v-if="$slots.filters"
                    type="button"
                    @click="toggle"
                    :aria-expanded="isOpen"
                    :class="[
                        'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border transition-all cursor-pointer select-none whitespace-nowrap',
                        isOpen || activeCount > 0
                            ? 'bg-indigo-50/90 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-500/35 shadow-2xs'
                            : 'bg-slate-50/90 dark:bg-slate-800/70 text-slate-700 dark:text-slate-200 border-slate-200/90 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800'
                    ]"
                    :title="isOpen ? 'Sembunyikan panel filter' : 'Tampilkan panel filter'"
                >
                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"/>
                    </svg>
                    <span>{{ title }}</span>
                    <span
                        v-if="activeCount > 0"
                        class="px-1.5 py-0.2 rounded-full text-[10px] font-extrabold bg-indigo-600 text-white tabular-nums leading-tight"
                    >
                        {{ activeCount }}
                    </span>
                    <svg
                        class="w-3.5 h-3.5 transition-transform duration-200 opacity-75"
                        :class="isOpen ? 'rotate-180' : ''"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                </button>

                <button
                    v-if="showReset && activeCount > 0"
                    type="button"
                    @click="$emit('reset')"
                    class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-xl text-[11px] font-bold bg-rose-50 hover:bg-rose-100 text-rose-700 dark:bg-rose-500/15 dark:text-rose-300 dark:hover:bg-rose-500/25 border border-rose-200 dark:border-rose-500/30 transition cursor-pointer whitespace-nowrap"
                    title="Reset semua filter aktif"
                >
                    <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                    <span>Reset</span>
                </button>

                <slot name="actions" />
            </div>
        </div>

        <!-- Collapsible Filters Drawer -->
        <div
            v-if="$slots.filters"
            v-show="isOpen"
            class="mt-2.5 pt-2.5 border-t border-slate-200/75 dark:border-slate-800/80"
        >
            <slot name="filters" />
        </div>
    </div>
</template>

<script setup>
import { ref } from 'vue';

const props = defineProps({
    title: { type: String, default: 'Filter' },
    activeCount: { type: Number, default: 0 },
    defaultOpen: { type: Boolean, default: false },
    showReset: { type: Boolean, default: true },
    dense: { type: Boolean, default: false },
    containerClass: { type: String, default: '' },
});

defineEmits(['reset', 'toggle']);

const isOpen = ref(Boolean(props.defaultOpen));

const toggle = () => {
    isOpen.value = !isOpen.value;
};

defineExpose({
    isOpen,
    toggle,
    open: () => { isOpen.value = true; },
    close: () => { isOpen.value = false; },
});
</script>
