<template>
    <Teleport to="body">
        <div
            v-if="show"
            class="fixed inset-0 z-[9999] flex items-center justify-center p-3 sm:p-5 bg-slate-950/70 backdrop-blur-sm"
            @click.self="$emit('close')"
        >
            <div class="w-full max-w-6xl max-h-[92vh] flex flex-col rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 shadow-2xl overflow-hidden">
                <!-- Executive Header -->
                <div class="px-5 py-4 bg-gradient-to-r from-slate-950 via-slate-900 to-slate-950 text-white flex items-center justify-between gap-3 shrink-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 text-[10px] font-bold uppercase tracking-wider">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                Standalone &bull; Tanpa Beli Online
                            </span>
                            <span class="text-[10px] font-semibold text-slate-400 hidden sm:inline">Voucher &amp; Member &bull; Banner Slide Live &bull; Logo Offline</span>
                        </div>
                        <h3 class="text-base sm:text-lg font-extrabold tracking-tight mt-1">
                            Template Login Page Hotspot MikroTik
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="$emit('close')"
                        class="p-2 rounded-xl text-slate-400 hover:text-white hover:bg-white/10 transition-colors cursor-pointer shrink-0"
                        aria-label="Tutup modal"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Body Split: Left Controls + Right Live Preview -->
                <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 overflow-y-auto lg:overflow-hidden">
                    <!-- Left Panel: Template Selection & Download -->
                    <div class="lg:col-span-5 p-4 sm:p-5 border-b lg:border-b-0 lg:border-r border-slate-200 dark:border-slate-800 space-y-4 lg:overflow-y-auto bg-slate-50/70 dark:bg-slate-900/50">
                        <div>
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-2">
                                1. Pilih Desain Template (5 Pilihan)
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-1 gap-2">
                                <button
                                    v-for="tpl in templates"
                                    :key="tpl.id"
                                    type="button"
                                    @click="selectTemplate(tpl.id)"
                                    class="w-full text-left p-2.5 rounded-xl border transition-all flex items-center gap-3 cursor-pointer bg-white dark:bg-slate-800"
                                    :class="activeTemplate === tpl.id
                                        ? 'border-slate-900 dark:border-emerald-400 ring-2 ring-slate-900/15 dark:ring-emerald-400/25 shadow-sm'
                                        : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600'"
                                >
                                    <!-- Mini Visual Swatch -->
                                    <div
                                        class="w-14 h-11 rounded-lg p-1.5 flex flex-col justify-between shrink-0 border"
                                        :style="{ background: tpl.previewBg, borderColor: tpl.previewBorder }"
                                    >
                                        <div class="h-3.5 rounded flex items-center px-1" :style="{ background: tpl.previewHero }">
                                            <span class="w-1.5 h-1.5 rounded-full mr-1" :style="{ background: tpl.previewAccent }"></span>
                                            <span class="h-1 w-6 rounded" :style="{ background: tpl.previewTitleBar }"></span>
                                        </div>
                                        <div class="grid grid-cols-2 gap-1">
                                            <div class="h-2.5 rounded" :style="{ background: tpl.previewBtn1 }"></div>
                                            <div class="h-2.5 rounded" :style="{ background: tpl.previewBtn2 }"></div>
                                        </div>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-1.5">
                                            <span class="text-xs font-extrabold text-slate-900 dark:text-white truncate">{{ tpl.name }}</span>
                                            <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full shrink-0" :class="tpl.badgeClass">{{ tpl.badge }}</span>
                                        </div>
                                        <p class="text-[10.5px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug line-clamp-2">{{ tpl.desc }}</p>
                                    </div>
                                </button>
                            </div>
                        </div>

                        <!-- Download Action Box -->
                        <div class="p-3.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2.5">
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                2. Unduh File Siap Pasang di MikroTik
                            </div>
                            <a
                                :href="downloadZipUrl"
                                class="w-full py-2.5 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white text-xs font-extrabold shadow-sm flex items-center justify-center gap-2 transition-colors"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                </svg>
                                <span>Download Paket Lengkap (.ZIP)</span>
                            </a>
                            <div class="grid grid-cols-2 gap-2">
                                <a
                                    :href="downloadLoginUrl"
                                    class="py-2 px-3 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 text-[11px] font-bold text-center transition-colors"
                                >
                                    Unduh login.html
                                </a>
                                <a
                                    href="/settings/hotspot-login"
                                    class="py-2 px-3 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold text-center transition-colors"
                                >
                                    Atur Banner Iklan &rarr;
                                </a>
                            </div>
                            <p class="text-[10px] text-slate-500 dark:text-slate-400 leading-relaxed">
                                Isi paket ZIP: <span class="font-mono text-slate-700 dark:text-slate-300">login.html, alogin.html, status.html, logout.html, error.html, redirect.html, rlogin.html, md5.js, logo, banners/, PANDUAN_UPLOAD.txt</span>.
                            </p>
                        </div>

                        <!-- Quick Guide & Walled Garden -->
                        <div class="p-3.5 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                    3. Auto-Update Banner (1 Baris Walled Garden)
                                </span>
                                <button
                                    type="button"
                                    @click="copyWalledGarden"
                                    class="px-2.5 py-1 rounded-md bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-[10px] font-bold cursor-pointer transition-colors"
                                >
                                    {{ copied ? 'Tersalin!' : 'Salin Script' }}
                                </button>
                            </div>
                            <ol class="text-[10.5px] text-slate-600 dark:text-slate-300 space-y-1 list-decimal list-inside leading-relaxed">
                                <li>Ekstrak ZIP, lalu drag &amp; drop folder <span class="font-mono font-bold">hotspot/</span> ke <strong>Winbox &rarr; Files</strong>.</li>
                                <li>Di <strong>IP &rarr; Hotspot &rarr; Server Profiles &rarr; Login</strong>, centang <strong>HTTP CHAP</strong>.</li>
                                <li>Tempel 1 perintah berikut di <strong>New Terminal</strong> agar ganti gambar banner di Pengaturan langsung tampil otomatis di MikroTik:</li>
                            </ol>
                            <pre class="text-[10px] font-mono bg-slate-950 text-emerald-300 p-2.5 rounded-lg overflow-x-auto select-all">{{ walledGardenScript }}</pre>
                        </div>
                    </div>

                    <!-- Right Panel: Live Interactive Preview -->
                    <div class="lg:col-span-7 flex flex-col bg-slate-200/70 dark:bg-slate-950 min-h-[520px] lg:min-h-0">
                        <!-- Preview Toolbar -->
                        <div class="px-4 py-2.5 bg-white dark:bg-slate-900 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 shrink-0">
                            <!-- Page Tabs -->
                            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-1 rounded-lg">
                                <button
                                    v-for="pg in previewPages"
                                    :key="pg.id"
                                    type="button"
                                    @click="activePage = pg.id"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer"
                                    :class="activePage === pg.id
                                        ? 'bg-slate-900 dark:bg-emerald-600 text-white shadow-sm'
                                        : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
                                >
                                    {{ pg.label }}
                                </button>
                            </div>

                            <!-- Viewport Switcher -->
                            <div class="flex items-center gap-1 bg-slate-100 dark:bg-slate-800 p-1 rounded-lg">
                                <button
                                    type="button"
                                    @click="viewport = 'mobile'"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer"
                                    :class="viewport === 'mobile'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm'
                                        : 'text-slate-500 dark:text-slate-400'"
                                >
                                    HP
                                </button>
                                <button
                                    type="button"
                                    @click="viewport = 'desktop'"
                                    class="px-2.5 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer"
                                    :class="viewport === 'desktop'
                                        ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm'
                                        : 'text-slate-500 dark:text-slate-400'"
                                >
                                    Desktop
                                </button>
                            </div>
                        </div>

                        <!-- Live Iframe Canvas -->
                        <div class="flex-1 p-3 sm:p-4 flex items-center justify-center overflow-auto">
                            <div
                                class="h-full min-h-[540px] bg-white rounded-2xl shadow-xl border border-slate-300/80 dark:border-slate-700 overflow-hidden transition-all duration-200"
                                :class="viewport === 'mobile' ? 'w-[390px] max-w-full' : 'w-full'"
                            >
                                <iframe
                                    :key="previewUrl"
                                    :src="previewUrl"
                                    class="w-full h-full min-h-[540px] border-0"
                                    title="Pratinjau Login Page Hotspot MikroTik"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
    show: { type: Boolean, default: false },
    initialTemplate: { type: String, default: 'luminous_obsidian' },
});

const emit = defineEmits(['close', 'select']);

const activeTemplate = ref(props.initialTemplate || 'luminous_obsidian');
const activePage = ref('login');
const viewport = ref('mobile');
const copied = ref(false);

watch(() => props.initialTemplate, (val) => {
    if (val) activeTemplate.value = val;
});

watch(() => props.show, (open) => {
    if (open) {
        activePage.value = 'login';
    }
});

const selectTemplate = (id) => {
    activeTemplate.value = id;
    emit('select', id);
};

const previewPages = [
    { id: 'login', label: 'Login' },
    { id: 'status', label: 'Status' },
    { id: 'alogin', label: 'Terhubung' },
    { id: 'logout', label: 'Logout' },
    { id: 'error', label: 'Error' },
];

const templates = [
    {
        id: 'luminous_obsidian',
        name: 'Luminous Obsidian',
        badge: 'Unggulan',
        badgeClass: 'bg-emerald-100 text-emerald-800',
        desc: 'Dual-surface Pearl White & Obsidian senada portal utama, segar & presisi.',
        previewBg: '#eef3f9',
        previewBorder: '#cbd5e1',
        previewHero: 'linear-gradient(145deg,#0d1626,#070b14)',
        previewAccent: '#34d399',
        previewTitleBar: '#ffffff',
        previewBtn1: '#0f172a',
        previewBtn2: '#059669',
    },
    {
        id: 'carbon_gold',
        name: 'Carbon Gold',
        badge: 'Eksekutif',
        badgeClass: 'bg-amber-100 text-amber-800',
        desc: 'Hitam matte karbon mewah beraksen garis emas sampanye yang berkelas.',
        previewBg: '#09090b',
        previewBorder: '#3f3524',
        previewHero: 'linear-gradient(145deg,#18181c,#0c0c0f)',
        previewAccent: '#e5b869',
        previewTitleBar: '#fef0c7',
        previewBtn1: 'linear-gradient(135deg,#e5b869,#c69138)',
        previewBtn2: '#27272a',
    },
    {
        id: 'nordic_slate',
        name: 'Nordic Glass',
        badge: 'Minimalis',
        badgeClass: 'bg-sky-100 text-sky-800',
        desc: 'Gaya Swiss minimalis alabaster terang beraksen cobalt & kapsul logo tajam.',
        previewBg: '#f1f4f8',
        previewBorder: '#cbd5e1',
        previewHero: '#ffffff',
        previewAccent: '#0284c7',
        previewTitleBar: '#0f172a',
        previewBtn1: '#0284c7',
        previewBtn2: '#e2e8f0',
    },
    {
        id: 'jade_monolith',
        name: 'Jade Monolith',
        badge: 'Modern',
        badgeClass: 'bg-teal-100 text-teal-800',
        desc: 'Pine slate gelap futuristik dengan fiber-grid halus & aksen jade bercahaya.',
        previewBg: '#041210',
        previewBorder: '#134e4a',
        previewHero: 'linear-gradient(145deg,#07221d,#041512)',
        previewAccent: '#34d399',
        previewTitleBar: '#ecfdf5',
        previewBtn1: 'linear-gradient(135deg,#10b981,#06b6d4)',
        previewBtn2: '#0b2a25',
    },
    {
        id: 'titanium_noir',
        name: 'Titanium Pass',
        badge: 'Premium',
        badgeClass: 'bg-indigo-100 text-indigo-800',
        desc: 'Gaya Executive Pass berkepala Brushed Titanium & badan Ivory Pearl beraksen indigo.',
        previewBg: '#e8eaef',
        previewBorder: '#94a3b8',
        previewHero: 'linear-gradient(145deg,#1f222a,#14161b)',
        previewAccent: '#818cf8',
        previewTitleBar: '#ffffff',
        previewBtn1: '#4f46e5',
        previewBtn2: '#181a20',
    },
];

const previewUrl = computed(() =>
    `/settings/hotspot-template/preview?template=${encodeURIComponent(activeTemplate.value)}&page=${encodeURIComponent(activePage.value)}`
);
const downloadZipUrl = computed(() =>
    `/settings/hotspot-template/download?template=${encodeURIComponent(activeTemplate.value)}`
);
const downloadLoginUrl = computed(() =>
    `/settings/hotspot-template/download?file=login&template=${encodeURIComponent(activeTemplate.value)}`
);

const portalHost = typeof window !== 'undefined' ? window.location.hostname : 'vizbill.viruzs.net';
const walledGardenScript = `/ip hotspot walled-garden\nadd dst-host=${portalHost} comment="Banner Iklan Hotspot"`;

const copyWalledGarden = async () => {
    try {
        await navigator.clipboard.writeText(walledGardenScript);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2000);
    } catch {
        // Fallback: user can select-all in <pre>
    }
};
</script>
