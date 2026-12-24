<template>
    <div v-if="script" class="rounded-xl border border-indigo-200 bg-indigo-50/70 p-3 text-xs text-indigo-900 space-y-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <strong>Paste lama? Pasang melalui file.</strong>
            <button type="button" @click="download" class="px-3 py-1.5 rounded-lg bg-white border border-indigo-300 font-bold hover:bg-indigo-100">
                Unduh Script .rsc
            </button>
        </div>
        <p>Unduh file, unggah ke <strong>Winbox → Files</strong>, lalu jalankan di Terminal melalui koneksi lokal/MAC:</p>
        <code class="block break-all select-all font-mono">/import file-name={{ filename }}</code>
        <p>File memuat password. Simpan secara pribadi dan hapus dari Files setelah selesai. Mengunggah file ini belum menjalankannya.</p>
    </div>
</template>

<script setup>
import { computed } from 'vue';
import { downloadRouterOsScript, routerOsScriptFilename } from '@/Utils/routeros-download.mjs';

const props = defineProps({
    script: { type: String, default: '' },
    routerId: { type: [String, Number], default: '' },
    mode: { type: String, default: 'normal' },
});
const filename = computed(() => routerOsScriptFilename(props.routerId, props.mode));
function download() {
    downloadRouterOsScript(props.script, props.routerId, props.mode);
}
</script>
