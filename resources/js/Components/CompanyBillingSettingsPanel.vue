<template>
    <div class="p-4 rounded-2xl bg-slate-50/80 dark:bg-gray-800 border border-slate-200 dark:border-gray-700 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                <span>📅 Siklus Penagihan, Jadwal Isolir & Pajak (Sesuai Pengaturan Invoice)</span>
            </h4>
            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">
                {{ summaryBadge }}
            </span>
        </div>

        <!-- 1. Siklus Penagihan & Cara Pembayaran -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Siklus Penagihan</label>
                <select
                    :value="form.billing_cycle"
                    @change="handleCycleChange($event.target.value)"
                    class="input-text w-full text-xs"
                >
                    <option value="anniversary">Sesuai Tanggal Aktivasi (Anniversary)</option>
                    <option value="calendar">Tanggal Serentak (Kalender Bulanan)</option>
                </select>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 leading-snug">
                    <span v-if="form.billing_cycle === 'anniversary'">
                        Tagihan otomatis terbit tiap bulan sesuai tanggal aktivasi masing-masing pelanggan (tanpa prorata).
                    </span>
                    <span v-else>
                        Semua tagihan diterbitkan serentak pada satu tanggal kalender tetap tiap bulan.
                    </span>
                </p>
            </div>

            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tipe Tagihan (Cara Bayar)</label>
                <select v-model="form.billing_type" class="input-text w-full text-xs">
                    <option value="prabayar">Prabayar (Bayar Dulu Baru Pakai)</option>
                    <option value="pascabayar">Pascabayar (Pakai Dulu Baru Bayar)</option>
                </select>
                <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1 leading-snug">
                    <span v-if="form.billing_type === 'prabayar'">
                        Pelanggan membayar invoice saat aktivasi sebelum layanan berjalan (tanpa prorata).
                    </span>
                    <span v-else>
                        Pelanggan memakai layanan dulu, tagihan ditagihkan pada siklus bulan berjalan/berikutnya.
                    </span>
                </p>
            </div>
        </div>

        <!-- Tanggal Terbit Serentak: HANYA tampil bila mode Calendar dipilih (sama seperti Pengaturan Invoice) -->
        <div
            v-if="form.billing_cycle === 'calendar'"
            class="p-3 rounded-xl bg-white dark:bg-gray-900/60 border border-slate-200 dark:border-gray-700 space-y-3"
        >
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start">
                <div>
                    <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tanggal Terbit Invoice Serentak</label>
                    <div class="flex items-center gap-2">
                        <input
                            v-model.number="form.invoice_issue_date"
                            type="number"
                            min="1"
                            max="28"
                            class="input-text w-24 text-xs"
                        />
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Setiap bulan (tgl 1–28)</span>
                    </div>
                </div>

                <!-- Prorata: tampil untuk Kalender Serentak (Prabayar maupun Pascabayar) -->
                <div class="space-y-2">
                    <label class="flex items-center justify-between gap-2 cursor-pointer">
                        <span class="text-xs font-bold text-gray-700 dark:text-gray-300">Hitung Prorata Bulan Pertama</span>
                        <input
                            v-model="form.prorata_first_month"
                            type="checkbox"
                            class="rounded text-indigo-600 focus:ring-indigo-500"
                        />
                    </label>
                    <div v-if="form.prorata_first_month">
                        <select v-model="form.prorata_formula" class="input-text w-full text-xs">
                            <option value="exact_days">Sangat Akurat (Hari Pemakaian / Hari Bulan)</option>
                            <option value="fixed_30">Konstan 30 Hari (Harga ÷ 30 × Hari)</option>
                            <option value="mid_month">Paruh Bulan (Cut-Off Tengah Bulan)</option>
                        </select>
                    </div>
                </div>
            </div>
        </div>
        <div
            v-else
            class="p-2.5 rounded-xl bg-indigo-50/80 dark:bg-indigo-950/30 border border-indigo-200 dark:border-indigo-800/70 flex items-start gap-2"
        >
            <span class="text-sm leading-none mt-0.5">ℹ️</span>
            <p class="text-[11px] text-indigo-800 dark:text-indigo-200 leading-snug">
                Mode <strong>Sesuai Tanggal Aktivasi (Anniversary)</strong> aktif &mdash; kolom <em>Tanggal Terbit Serentak</em> &amp; <em>Prorata</em> disembunyikan karena tagihan mengikuti tanggal aktivasi masing-masing pelanggan.
            </p>
        </div>

        <!-- 2. Mode Jatuh Tempo & Jadwal Isolir Otomatis (WIB) -->
        <div class="p-3 rounded-xl bg-rose-50/50 dark:bg-rose-950/20 border border-rose-200/80 dark:border-rose-900/50 space-y-2.5">
            <label class="block text-xs font-bold text-rose-900 dark:text-rose-200">
                Mode Jatuh Tempo &amp; Jadwal Isolir (WIB)
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 mb-1">Mode Jatuh Tempo</label>
                    <select v-model="form.isolate_mode" class="input-text w-full text-xs">
                        <option v-if="!isPrabayarKalender" value="due_days">H+Hari dari Terbit / Aktivasi</option>
                        <option value="fixed_date">Tanggal Tetap Setiap Bulan</option>
                    </select>
                </div>

                <!-- H+Hari (hanya tampil jika due_days) -->
                <div v-if="form.isolate_mode === 'due_days'">
                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 mb-1">Masa Tenggang (H+Hari)</label>
                    <div class="flex items-center gap-1.5">
                        <input
                            v-model.number="form.isolate_days"
                            type="number"
                            min="0"
                            max="90"
                            class="input-text w-full text-xs"
                        />
                        <span class="text-[11px] font-semibold text-gray-500 shrink-0">Hari</span>
                    </div>
                </div>

                <!-- Tanggal Tetap (hanya tampil jika fixed_date) -->
                <div v-else>
                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 mb-1">Tanggal Isolir (1–31)</label>
                    <input
                        v-model.number="form.isolate_day"
                        type="number"
                        min="1"
                        max="31"
                        class="input-text w-full text-xs"
                    />
                </div>

                <div>
                    <label class="block text-[10px] font-bold text-gray-600 dark:text-gray-300 mb-1">Jam Eksekusi Isolir (WIB)</label>
                    <input
                        v-model="form.isolate_time"
                        type="time"
                        class="input-text w-full text-xs"
                    />
                </div>
            </div>
            <p class="text-[10px] text-rose-700/90 dark:text-rose-300 leading-snug">
                <span v-if="form.isolate_mode === 'due_days'">
                    <span v-if="Number(form.isolate_days || 0) === 0">
                        Jatuh tempo di <strong>hari yang sama (H+0)</strong> dengan tanggal terbit/aktivasi pukul <strong>{{ form.isolate_time || '00:00' }} WIB</strong>.
                    </span>
                    <span v-else>
                        Isolir otomatis <strong>H+{{ Number(form.isolate_days || 0) }} hari</strong> setelah terbit invoice pada pukul <strong>{{ form.isolate_time || '00:00' }} WIB</strong>.
                    </span>
                </span>
                <span v-else>
                    Semua tagihan jatuh tempo setiap <strong>tanggal {{ form.isolate_day || 1 }}</strong> pukul <strong>{{ form.isolate_time || '00:00' }} WIB</strong>.
                </span>
            </p>
        </div>

        <!-- 3. Pajak & Regulasi (PPN, BHP, USO) -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tarif PPN (%)</label>
                <input v-model="form.tax_ppn" type="number" step="0.01" min="0" max="100" class="input-text w-full text-xs" />
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tarif BHP (%)</label>
                <input v-model="form.tax_bhp" type="number" step="0.01" min="0" max="100" class="input-text w-full text-xs" />
            </div>
            <div>
                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 mb-1">Tarif USO (%)</label>
                <input v-model="form.tax_uso" type="number" step="0.01" min="0" max="100" class="input-text w-full text-xs" />
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed, watch } from 'vue';

const props = defineProps({
    form: {
        type: Object,
        required: true,
    },
});

const isPrabayarKalender = computed(() =>
    props.form.billing_type === 'prabayar' && props.form.billing_cycle === 'calendar'
);

watch(isPrabayarKalender, (val) => {
    if (val && props.form.isolate_mode === 'due_days') {
        props.form.isolate_mode = 'fixed_date';
    }
}, { immediate: true });

const summaryBadge = computed(() => {
    const typeLabel = props.form.billing_type === 'pascabayar' ? 'Pascabayar' : 'Prabayar';
    const cycleLabel = props.form.billing_cycle === 'calendar' ? 'Kalender' : 'Anniversary';
    return `${typeLabel} • ${cycleLabel}`;
});

function handleCycleChange(nextCycle) {
    props.form.billing_cycle = nextCycle;
    props.form.isolate_mode = nextCycle === 'anniversary' ? 'due_days' : 'fixed_date';
}
</script>
