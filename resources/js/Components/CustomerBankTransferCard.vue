<script setup>
import { computed, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({
    banks: {
        type: Array,
        default: () => [],
    },
    customerName: {
        type: String,
        default: '',
    },
    customerCode: {
        type: String,
        default: '',
    },
    invoiceNumber: {
        type: String,
        default: '',
    },
    amount: {
        type: [Number, String],
        default: 0,
    },
    companyName: {
        type: String,
        default: '',
    },
    companyPhone: {
        type: String,
        default: '',
    },
    compact: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const copiedIndex = ref(null);

const resolvedCompanyName = computed(() =>
    props.companyName
    || page.props.current_company?.brand_name
    || page.props.company_name
    || page.props.app_name
    || 'VIRUZS'
);

const resolvedCompanyPhone = computed(() =>
    props.companyPhone || page.props.company_phone || ''
);

const formatRupiah = (val) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(Math.round(Number(val) || 0));
};

const copyAccountNumber = async (accountNumber, idx) => {
    if (!accountNumber) return;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(String(accountNumber));
        } else {
            const ta = document.createElement('textarea');
            ta.value = String(accountNumber);
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
        }
        copiedIndex.value = idx;
        setTimeout(() => {
            if (copiedIndex.value === idx) copiedIndex.value = null;
        }, 2000);
    } catch {
        // ignore clipboard failure
    }
};

const bankBadgeClass = (bankName) => {
    const name = String(bankName || '').toUpperCase();
    if (name.includes('BRI')) return 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/60 dark:text-blue-300 dark:border-blue-800/70';
    if (name.includes('BNI')) return 'bg-orange-50 text-orange-700 border-orange-200 dark:bg-orange-950/60 dark:text-orange-300 dark:border-orange-800/70';
    if (name.includes('BCA')) return 'bg-sky-50 text-sky-700 border-sky-200 dark:bg-sky-950/60 dark:text-sky-300 dark:border-sky-800/70';
    if (name.includes('MANDIRI')) return 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-300 dark:border-amber-800/70';
    if (name.includes('DANA')) return 'bg-cyan-50 text-cyan-700 border-cyan-200 dark:bg-cyan-950/60 dark:text-cyan-300 dark:border-cyan-800/70';
    if (name.includes('SEABANK') || name.includes('SEA BANK')) return 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-300 dark:border-rose-800/70';
    return 'bg-indigo-50 text-indigo-700 border-indigo-200 dark:bg-indigo-950/60 dark:text-indigo-300 dark:border-indigo-800/70';
};

const waConfirmHref = computed(() => {
    let digits = (resolvedCompanyPhone.value || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) {
        digits = '62' + digits.slice(1);
    }

    const lines = [
        `Halo Customer Service ${resolvedCompanyName.value}, saya ingin konfirmasi pembayaran tagihan internet via Transfer Manual:`,
        '',
    ];
    if (props.customerName) lines.push(`• Nama: ${props.customerName}`);
    if (props.customerCode) lines.push(`• ID Pelanggan: ${props.customerCode}`);
    if (props.invoiceNumber) lines.push(`• No. Invoice: ${props.invoiceNumber}`);
    if (Number(props.amount) > 0) lines.push(`• Nominal Transfer: ${formatRupiah(props.amount)}`);
    lines.push('', 'Berikut saya lampirkan bukti transfernya. Terima kasih.');

    return `https://wa.me/${digits}?text=${encodeURIComponent(lines.join('\n'))}`;
});
</script>

<template>
    <section
        v-if="banks && banks.length > 0"
        aria-labelledby="rekening-transfer-title"
        class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200/80 dark:border-slate-800 shadow-xs overflow-hidden"
        :class="compact ? 'p-5' : 'p-6'"
    >
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100 dark:border-slate-800">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M5 6h14a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2zm4 8h2m4 0h2" />
                    </svg>
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h3 id="rekening-transfer-title" class="text-sm sm:text-base font-bold text-slate-900 dark:text-slate-100">
                            Rekening Transfer Bank &amp; E-Wallet Resmi
                        </h3>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60">
                            Alternatif Selain Payment Gateway
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Transfer ke salah satu rekening resmi di bawah ini, lalu kirim bukti transfer via WhatsApp CS untuk verifikasi.
                    </p>
                </div>
            </div>

            <a
                v-if="waConfirmHref"
                :href="waConfirmHref"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-xs transition-colors shrink-0"
            >
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                </svg>
                Konfirmasi Transfer (WA)
            </a>
        </div>

        <!-- Daftar Rekening -->
        <div
            class="mt-4 grid gap-3"
            :class="compact ? 'grid-cols-1 sm:grid-cols-2' : 'grid-cols-1 sm:grid-cols-2 lg:grid-cols-4'"
        >
            <div
                v-for="(bank, idx) in banks"
                :key="`${bank.bank_name}-${bank.account_number}-${idx}`"
                class="rounded-2xl border border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/60 p-4 flex flex-col justify-between gap-3 hover:border-indigo-300 dark:hover:border-indigo-700 transition-colors"
            >
                <div class="flex items-center justify-between gap-2">
                    <span
                        class="inline-flex items-center px-2.5 py-0.5 rounded-lg text-[11px] font-extrabold uppercase tracking-wide border"
                        :class="bankBadgeClass(bank.bank_name)"
                    >
                        {{ bank.bank_name }}
                    </span>

                    <button
                        type="button"
                        @click="copyAccountNumber(bank.account_number, idx)"
                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold border transition-colors cursor-pointer"
                        :class="copiedIndex === idx
                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300 dark:border-emerald-800'
                            : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 hover:text-indigo-700 hover:border-indigo-200'"
                    >
                        <svg v-if="copiedIndex === idx" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                        <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                        </svg>
                        <span>{{ copiedIndex === idx ? 'Tersalin!' : 'Salin' }}</span>
                    </button>
                </div>

                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        Nomor Rekening / Tujuan
                    </p>
                    <p class="font-mono text-base sm:text-lg font-black text-slate-900 dark:text-white tracking-wider mt-0.5 select-all break-all">
                        {{ bank.account_number }}
                    </p>
                    <p v-if="bank.account_name" class="text-xs text-slate-600 dark:text-slate-300 font-medium mt-1 truncate">
                        a.n. <strong class="text-slate-800 dark:text-slate-100">{{ bank.account_name }}</strong>
                    </p>
                </div>
            </div>
        </div>

        <!-- Catatan Verifikasi -->
        <p class="mt-4 text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-1.5">
            <svg class="w-4 h-4 text-indigo-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <span>
                Cantumkan ID Pelanggan <strong class="font-mono text-slate-700 dark:text-slate-200">{{ customerCode || '-' }}</strong> pada berita transfer (jika tersedia) agar proses verifikasi lebih cepat.
            </span>
        </p>
    </section>
</template>
