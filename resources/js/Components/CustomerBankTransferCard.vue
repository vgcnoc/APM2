<script setup>
import { computed, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';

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
    unpaidInvoices: {
        type: Array,
        default: () => [],
    },
    allowUpload: {
        type: Boolean,
        default: true,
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
const showUploadModal = ref(false);
const previewUrl = ref(null);
const previewIsPdf = ref(false);
const fileName = ref('');
const clientFileError = ref('');

const todayString = () => {
    const d = new Date();
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
};

const submittableInvoices = computed(() => {
    return (props.unpaidInvoices || [])
        .map((inv) => {
            const remaining = Math.max(0, Math.round(Number(inv.remaining ?? inv.amount ?? 0)));
            const pending = Math.max(0, Math.round(Number(inv.pending_amount ?? 0)));
            const available = Math.max(0, remaining - pending);
            return { ...inv, _remaining: remaining, _pending: pending, _available: available };
        })
        .filter((inv) => inv._remaining > 0);
});

const hasSubmittableInvoice = computed(() =>
    props.allowUpload && submittableInvoices.value.some((inv) => inv._available > 0)
);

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

const bankOptions = computed(() =>
    (props.banks || []).map((b) => ({
        ...b,
        label: `${b.bank_name} - ${b.account_number}${b.account_name ? ` (a.n. ${b.account_name})` : ''}`,
    }))
);

const form = useForm({
    invoice_id: '',
    bank_destination: '',
    sender_name: '',
    amount: '',
    transfer_date: todayString(),
    reference_number: '',
    notes: '',
    proof_image: null,
});

const selectedInvoiceObj = computed(() =>
    submittableInvoices.value.find((inv) => Number(inv.id) === Number(form.invoice_id)) || null
);

watch(
    () => form.invoice_id,
    () => {
        if (selectedInvoiceObj.value && selectedInvoiceObj.value._available > 0) {
            form.amount = selectedInvoiceObj.value._available;
        }
    }
);

const clearPreview = () => {
    if (previewUrl.value && previewUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(previewUrl.value);
    }
    previewUrl.value = null;
    previewIsPdf.value = false;
    fileName.value = '';
    clientFileError.value = '';
    form.proof_image = null;
};

const openUploadModal = (targetInvoiceId = null, preselectedBankLabel = null) => {
    form.clearErrors();
    clearPreview();

    const firstAvailable = targetInvoiceId
        ? submittableInvoices.value.find((i) => Number(i.id) === Number(targetInvoiceId))
        : (submittableInvoices.value.find((i) => i._available > 0) || submittableInvoices.value[0]);

    form.invoice_id = firstAvailable ? firstAvailable.id : '';
    form.amount = firstAvailable ? firstAvailable._available : Math.round(Number(props.amount) || 0);
    form.bank_destination = preselectedBankLabel || (bankOptions.value[0]?.label || '');
    form.sender_name = props.customerName || '';
    form.transfer_date = todayString();
    form.reference_number = '';
    form.notes = '';
    showUploadModal.value = true;
};

defineExpose({ openUploadModal });

const closeUploadModal = () => {
    if (form.processing) return;
    showUploadModal.value = false;
    clearPreview();
};

const handleFileChange = (event) => {
    clientFileError.value = '';
    form.clearErrors('proof_image');
    const file = event.target?.files?.[0];
    if (!file) {
        clearPreview();
        return;
    }

    const allowed = ['image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'application/pdf'];
    if (!allowed.includes(file.type)) {
        clientFileError.value = 'Format file harus JPG, PNG, WEBP, atau PDF.';
        event.target.value = '';
        return;
    }
    if (file.size > 5 * 1024 * 1024) {
        clientFileError.value = 'Ukuran file terlalu besar (maksimal 5 MB).';
        event.target.value = '';
        return;
    }

    if (previewUrl.value && previewUrl.value.startsWith('blob:')) {
        URL.revokeObjectURL(previewUrl.value);
    }

    form.proof_image = file;
    fileName.value = file.name;
    previewIsPdf.value = file.type === 'application/pdf';
    previewUrl.value = previewIsPdf.value ? null : URL.createObjectURL(file);
};

const submitTransferProof = () => {
    if (!form.proof_image) {
        clientFileError.value = 'Silakan pilih foto atau file bukti transfer terlebih dahulu.';
        return;
    }
    form.post(route('customer-area.transfer-proof.store'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            showUploadModal.value = false;
            clearPreview();
        },
    });
};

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
                        {{ hasSubmittableInvoice
                            ? 'Transfer ke rekening resmi di bawah ini, lalu unggah bukti transfer di portal ini atau kirim ke WhatsApp CS untuk verifikasi.'
                            : 'Transfer ke rekening resmi di bawah ini, lalu kirim bukti transfer ke WhatsApp CS untuk verifikasi.' }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap shrink-0">
                <button
                    v-if="hasSubmittableInvoice"
                    type="button"
                    @click="openUploadModal()"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-xs transition-colors cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                    </svg>
                    Upload Bukti Transfer
                </button>
                <a
                    v-if="waConfirmHref"
                    :href="waConfirmHref"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-xs transition-colors"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                    </svg>
                    Konfirmasi via WA
                </a>
            </div>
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
                            : 'bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 dark:hover:bg-indigo-950/60 hover:text-indigo-700 dark:hover:text-indigo-300 hover:border-indigo-200 dark:hover:border-indigo-800'"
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

        <!-- Panduan Kriteria Bukti Transfer yang Sah -->
        <div class="mt-4 rounded-2xl bg-indigo-50/60 dark:bg-indigo-950/30 border border-indigo-100 dark:border-indigo-900/60 p-3.5 text-[11px] text-slate-600 dark:text-slate-300 space-y-1.5">
            <p class="font-bold text-indigo-900 dark:text-indigo-200 flex items-center gap-1.5">
                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                Syarat Bukti Transfer yang Sah:
            </p>
            <ul class="grid grid-cols-1 sm:grid-cols-3 gap-1.5 sm:gap-3 pl-5 list-disc text-slate-600 dark:text-slate-300">
                <li>Foto/screenshot struk m-Banking, ATM, atau e-Wallet <strong>utuh &amp; tidak terpotong</strong>.</li>
                <li>Terlihat jelas <strong>Tanggal/Jam, Nominal, Rekening Tujuan, &amp; Status Berhasil</strong>.</li>
                <li>Format <strong>JPG, PNG, WEBP, atau PDF</strong> (maks. 5 MB) dan cantumkan ID <strong class="font-mono text-slate-800 dark:text-slate-100">{{ customerCode || '-' }}</strong>.</li>
            </ul>
        </div>

        <!-- Modal Upload Bukti Transfer -->
        <Teleport to="body">
        <div
            v-if="showUploadModal"
            class="fixed inset-0 z-[100] flex items-center justify-center p-4 bg-slate-950/65 backdrop-blur-xs overflow-y-auto"
            @click.self="closeUploadModal"
        >
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-lg w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden my-auto">
                <!-- Modal Header -->
                <div class="px-6 py-4 bg-gradient-to-r from-indigo-600 to-blue-600 text-white flex items-center justify-between">
                    <div>
                        <h4 class="text-base font-extrabold leading-tight">Upload Bukti Transfer Manual</h4>
                        <p class="text-[11px] text-indigo-100 mt-0.5">Bukti akan segera diverifikasi oleh Admin Keuangan</p>
                    </div>
                    <button
                        type="button"
                        @click="closeUploadModal"
                        :disabled="form.processing"
                        class="text-white/80 hover:text-white text-2xl leading-none px-1 cursor-pointer disabled:opacity-40"
                    >
                        &times;
                    </button>
                </div>

                <!-- Modal Form -->
                <form @submit.prevent="submitTransferProof" class="p-6 space-y-4 max-h-[80vh] overflow-y-auto">
                    <!-- Pilih Invoice -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Tagihan (Invoice) yang Dibayar <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="form.invoice_id"
                            required
                            class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option
                                v-for="inv in submittableInvoices"
                                :key="inv.id"
                                :value="inv.id"
                                :disabled="inv._available <= 0"
                            >
                                {{ inv.invoice_number }} ({{ inv.period_label || 'Bulanan' }}) — Sisa {{ formatRupiah(inv._available) }}{{ inv._pending > 0 ? ' (Ada pending verifikasi)' : '' }}
                            </option>
                        </select>
                        <p v-if="form.errors.invoice_id" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.invoice_id }}</p>
                    </div>

                    <!-- Pilih Rekening Tujuan -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Rekening Tujuan Transfer <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="form.bank_destination"
                            required
                            class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                        >
                            <option v-for="(b, idx) in bankOptions" :key="idx" :value="b.label">
                                {{ b.label }}
                            </option>
                        </select>
                        <p v-if="form.errors.bank_destination" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.bank_destination }}</p>
                    </div>

                    <!-- Nominal & Tanggal Transfer -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                                Nominal Transfer (Rp) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model.number="form.amount"
                                type="number"
                                :min="selectedInvoiceObj?._available ? Math.min(1000, selectedInvoiceObj._available) : 1"
                                :max="selectedInvoiceObj?._available || undefined"
                                step="1"
                                required
                                placeholder="Contoh: 150000"
                                class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs font-mono font-bold focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="selectedInvoiceObj" class="mt-1 text-[10px] text-slate-500 dark:text-slate-400">
                                Maksimal: <strong class="font-mono">{{ formatRupiah(selectedInvoiceObj._available) }}</strong>
                            </p>
                            <p v-if="form.errors.amount" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.amount }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                                Tanggal Transfer <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.transfer_date"
                                type="date"
                                :max="todayString()"
                                required
                                class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs font-semibold focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="form.errors.transfer_date" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.transfer_date }}</p>
                        </div>
                    </div>

                    <!-- Nama Pengirim & No Referensi -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                                Nama Pengirim / Pemilik Rekening <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model="form.sender_name"
                                type="text"
                                required
                                maxlength="100"
                                placeholder="Nama sesuai m-Banking / e-Wallet"
                                class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="form.errors.sender_name" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.sender_name }}</p>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                                No. Referensi Transaksi <span class="text-slate-400 font-normal">(Opsional)</span>
                            </label>
                            <input
                                v-model="form.reference_number"
                                type="text"
                                maxlength="80"
                                placeholder="No. Ref di struk transfer"
                                class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs font-mono focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="form.errors.reference_number" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ form.errors.reference_number }}</p>
                        </div>
                    </div>

                    <!-- Upload Bukti Transfer -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Foto / Screenshot Struk Transfer <span class="text-rose-500">*</span>
                        </label>
                        <div class="rounded-2xl border-2 border-dashed border-slate-300 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-800/60 p-4 text-center">
                            <input
                                id="transfer-proof-input"
                                type="file"
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                @change="handleFileChange"
                                class="hidden"
                            />

                            <!-- Preview Gambar -->
                            <div v-if="previewUrl" class="space-y-2.5">
                                <img :src="previewUrl" alt="Preview Bukti Transfer" class="max-h-52 mx-auto rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs object-contain" />
                                <p class="text-[11px] font-mono text-slate-600 dark:text-slate-300 truncate">{{ fileName }}</p>
                                <div class="flex items-center justify-center gap-2">
                                    <label for="transfer-proof-input" class="px-3 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-[11px] font-bold text-slate-700 dark:text-slate-200 hover:bg-slate-100 cursor-pointer">
                                        Ganti Foto
                                    </label>
                                    <button type="button" @click="clearPreview" class="px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-[11px] font-bold hover:bg-rose-100 dark:hover:bg-rose-900/60 cursor-pointer">
                                        Hapus
                                    </button>
                                </div>
                            </div>

                            <!-- Preview PDF -->
                            <div v-else-if="previewIsPdf && fileName" class="space-y-2">
                                <div class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 text-xs font-bold">
                                    <span>📄</span>
                                    <span class="truncate max-w-[240px]">{{ fileName }}</span>
                                </div>
                                <div class="flex items-center justify-center gap-2">
                                    <label for="transfer-proof-input" class="px-3 py-1.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 text-[11px] font-bold text-slate-700 dark:text-slate-200 cursor-pointer">Ganti File</label>
                                    <button type="button" @click="clearPreview" class="px-3 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-300 border border-rose-200 dark:border-rose-800 text-[11px] font-bold cursor-pointer">Hapus</button>
                                </div>
                            </div>

                            <!-- Empty Upload Prompt -->
                            <label v-else for="transfer-proof-input" class="block cursor-pointer py-2 space-y-1.5">
                                <svg class="w-8 h-8 mx-auto text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <p class="text-xs font-bold text-indigo-600 dark:text-indigo-400">Klik untuk pilih foto / screenshot struk transfer</p>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Format JPG, PNG, WEBP, atau PDF (Maks. 5 MB)</p>
                            </label>
                        </div>
                        <p v-if="clientFileError || form.errors.proof_image" class="mt-1 text-[11px] font-semibold text-rose-600">
                            {{ clientFileError || form.errors.proof_image }}
                        </p>
                    </div>

                    <!-- Catatan Opsional -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 mb-1">
                            Catatan Tambahan <span class="text-slate-400 font-normal">(Opsional)</span>
                        </label>
                        <input
                            v-model="form.notes"
                            type="text"
                            maxlength="250"
                            placeholder="Contoh: Transfer dari rekening istri a.n. Siti"
                            class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 text-xs focus:border-indigo-500 focus:ring-indigo-500"
                        />
                        <p v-if="form.errors.notes" class="mt-1 text-[11px] font-semibold text-rose-600 dark:text-rose-400">{{ form.errors.notes }}</p>
                    </div>

                    <!-- Tombol Aksi Modal -->
                    <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2.5">
                        <button
                            type="button"
                            @click="closeUploadModal"
                            :disabled="form.processing"
                            class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || !form.proof_image"
                            class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-sm transition-colors inline-flex items-center gap-2 cursor-pointer disabled:opacity-50"
                        >
                            <svg v-if="form.processing" class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                            <span>{{ form.processing ? 'Mengunggah Bukti...' : 'Kirim Bukti Transfer' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
        </Teleport>
    </section>
</template>
