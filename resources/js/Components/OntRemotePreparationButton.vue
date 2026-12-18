<template>
    <button type="button" @click="showPreparation" class="px-4 py-2 text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-xl hover:bg-indigo-100">
        NAT Remote ONT Saja
    </button>
</template>

<script setup>
import Swal from 'sweetalert2';
import { buildOntRemoteNatScript } from '@/Utils/routeros-script.mjs';

async function showPreparation() {
    const script = buildOntRemoteNatScript();
    const result = await Swal.fire({
        title: 'Persiapan NAT Remote ONT',
        text: 'Script ini hanya menyiapkan rule NONAKTIF TCP 8088 ke ONT 80. Tidak memasang ulang VPN/RADIUS. Pada mode publik, akses tidak dibatasi IP sumber saat remote dibuka.',
        input: 'textarea', inputValue: script,
        inputAttributes: { readonly: 'readonly', rows: '12', spellcheck: 'false' },
        width: 780, showCancelButton: true, confirmButtonText: 'Salin Script', cancelButtonText: 'Tutup',
    });
    if (!result.isConfirmed) return;
    try {
        await navigator.clipboard.writeText(script);
        await Swal.fire({ icon: 'success', title: 'Script tersalin', text: 'Paste ke Terminal MikroTik yang sesuai, lalu buka RADIUS → Pengguna Online untuk memilih IP pelanggan. Rule tidak diaktifkan oleh script persiapan ini.' });
    } catch {
        await Swal.fire({ icon: 'info', title: 'Salin manual', text: 'Browser tidak mengizinkan clipboard. Buka kembali persiapan NAT dan salin teks script secara manual.' });
    }
}
</script>
