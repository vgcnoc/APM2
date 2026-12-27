<template>
    <div :class="['stat-card', color, '!p-3.5 sm:!p-4 !rounded-xl']">
        <div class="flex items-start justify-between gap-2.5">
            <div class="min-w-0">
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-0.5 truncate">{{ title }}</p>
                <p class="text-xl sm:text-2xl font-black text-slate-900 dark:text-white tracking-tight tabular-nums leading-tight">{{ formattedValue }}</p>
                <p v-if="subtitle" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">{{ subtitle }}</p>
            </div>
            <div :class="['w-8 h-8 rounded-lg flex items-center justify-center shrink-0', iconBgClass]">
                <slot name="icon">
                    <svg class="w-4 h-4" :class="iconColorClass" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="iconPath"/>
                    </svg>
                </slot>
            </div>
        </div>

        <!-- Optional Trend -->
        <div v-if="trend" class="flex items-center gap-1 mt-2 pt-1.5 border-t border-slate-100 dark:border-slate-800/80">
            <svg v-if="trend > 0" class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/>
            </svg>
            <svg v-else class="w-3.5 h-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 17h8m0 0V9m0 8l-8-8-4 4-6-6"/>
            </svg>
            <span :class="trend > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'" class="text-[11px] font-bold">
                {{ Math.abs(trend) }}%
            </span>
            <span class="text-[11px] text-slate-400">dari bulan lalu</span>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue';

const props = defineProps({
    title: { type: String, required: true },
    value: { type: [Number, String], required: true },
    subtitle: { type: String, default: '' },
    color: { type: String, default: 'blue' },
    icon: { type: String, default: 'chart' },
    trend: { type: Number, default: null },
    isCurrency: { type: Boolean, default: false },
});

const formattedValue = computed(() => {
    if (props.isCurrency) {
        return 'Rp ' + Number(props.value).toLocaleString('id-ID');
    }
    return Number(props.value).toLocaleString('id-ID');
});

const iconPaths = {
    users: 'M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z',
    chart: 'M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z',
    network: 'M13 10V3L4 14h7v7l9-11h-7z',
    ticket: 'M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    money: 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
    server: 'M5 12H3l9-9 9 9h-2M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7',
};

const iconPath = computed(() => {
    if (props.icon && (props.icon.startsWith('M') || props.icon.includes(' '))) {
        return props.icon;
    }
    return iconPaths[props.icon] || iconPaths.chart;
});

const bgColors = {
    blue: 'bg-blue-500/10 dark:bg-blue-500/20',
    indigo: 'bg-indigo-500/10 dark:bg-indigo-500/20',
    green: 'bg-emerald-500/10 dark:bg-emerald-500/20',
    emerald: 'bg-emerald-500/10 dark:bg-emerald-500/20',
    teal: 'bg-teal-500/10 dark:bg-teal-500/20',
    cyan: 'bg-cyan-500/10 dark:bg-cyan-500/20',
    yellow: 'bg-yellow-500/10 dark:bg-yellow-500/20',
    amber: 'bg-amber-500/10 dark:bg-amber-500/20',
    orange: 'bg-orange-500/10 dark:bg-orange-500/20',
    red: 'bg-red-500/10 dark:bg-red-500/20',
    rose: 'bg-rose-500/10 dark:bg-rose-500/20',
    purple: 'bg-purple-500/10 dark:bg-purple-500/20',
    slate: 'bg-slate-500/10 dark:bg-slate-500/20',
    gray: 'bg-gray-500/10 dark:bg-gray-500/20',
};

const textColors = {
    blue: 'text-blue-500 dark:text-blue-400',
    indigo: 'text-indigo-500 dark:text-indigo-400',
    green: 'text-emerald-500 dark:text-emerald-400',
    emerald: 'text-emerald-500 dark:text-emerald-400',
    teal: 'text-teal-500 dark:text-teal-400',
    cyan: 'text-cyan-500 dark:text-cyan-400',
    yellow: 'text-yellow-600 dark:text-yellow-400',
    amber: 'text-amber-500 dark:text-amber-400',
    orange: 'text-orange-500 dark:text-orange-400',
    red: 'text-red-500 dark:text-red-400',
    rose: 'text-rose-500 dark:text-rose-400',
    purple: 'text-purple-500 dark:text-purple-400',
    slate: 'text-slate-500 dark:text-slate-400',
    gray: 'text-gray-500 dark:text-gray-400',
};

const iconBgClass = computed(() => bgColors[props.color] || bgColors.blue);
const iconColorClass = computed(() => textColors[props.color] || textColors.blue);
</script>
