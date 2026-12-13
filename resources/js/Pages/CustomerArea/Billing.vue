<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import CustomerIsolatedBanner from '@/Components/CustomerIsolatedBanner.vue';
import CustomerBankTransferCard from '@/Components/CustomerBankTransferCard.vue';

const props = defineProps({
    customer: Object,
    invoices: Object,
    unpaidInvoices: {
        type: Array,
        default: () => [],
    },
    billingSummary: {
        type: Object,
        default: () => ({
            total_unpaid: 0,
            unpaid_count: 0,
            paid_count: 0,
            total_count: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({ status: 'all' }),
    },
    paymentBanks: {
        type: Array,
        default: () => [],
    },
    isIsolated: Boolean,
    isolationData: Object,
    isReseller: Boolean,
});

const page = usePage();
const companyName = computed(() => page.props.current_company?.brand_name || page.props.company_name || page.props.app_name || 'VIRUZS');

const activeStatus = computed(() => props.filters?.status || 'all');
const receiptInvoice = ref(null);
const bankTransferRef = ref(null);

const openUploadForInvoice = (invoiceId) => {
    bankTransferRef.value?.openUploadModal(invoiceId);
};

const formatRupiah = (amount) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        minimumFractionDigits: 0,
        maximumFractionDigits: 0
    }).format(Math.round(Number(amount) || 0));
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    try {
        return new Date(dateStr).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric'
        });
    } catch {
        return dateStr;
    }
};

const formatPeriod = (invoice) => {
    if (invoice.period_label) return invoice.period_label;
    const months = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return `${months[Number(invoice.period_month)] || invoice.period_month} ${invoice.period_year}`;
};

const totalUnpaidAmount = computed(() => Number(props.billingSummary?.total_unpaid ?? 0));
const unpaidCount = computed(() => Number(props.billingSummary?.unpaid_count ?? 0));

const setStatusFilter = (status) => {
    router.get('/my/billing', status === 'all' ? {} : { status }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const openReceipt = (invoice) => {
    receiptInvoice.value = invoice;
};

const printReceipt = () => {
    if (typeof window !== 'undefined') {
        window.print();
    }
};
</script>

<template>
    <Head title="Tagihan Saya — Area Pelanggan" />

    <CustomerLayout>
        <!-- Banner Isolir jika pelanggan sedang terisolir -->
        <CustomerIsolatedBanner
            v-if="isIsolated && isolationData"
            :customer="isolationData.customer"
            :invoices="isolationData.invoices"
            :total-unpaid="isolationData.total_unpaid"
            :banks="isolationData.banks"
            :company-phone="isolationData.company_phone"
            :company-name="isolationData.company_name"
            mode="compact"
            class="mb-8 print:hidden"
        />

        <!-- Header -->
        <div class="mb-8 print:hidden">
            <h1 class="text-2xl font-bold text-slate-900 dark:text-slate-100 tracking-tight">Tagihan &amp; Pembayaran</h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-500 dark:text-slate-400">Pantau seluruh riwayat tagihan bulanan dan status pembayaran internet Anda.</p>
        </div>

        <!-- Summary Metric Cards -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-6 mb-8 print:hidden">
            <!-- 1. Total Belum Dibayar (Akurat Seluruh Halaman) -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Total Tagihan Belum Dibayar</p>
                    <p class="text-2xl font-black mt-1 font-mono" :class="totalUnpaidAmount > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-slate-100'">
                        {{ formatRupiah(totalUnpaidAmount) }}
                    </p>
                    <p class="text-[11px] text-slate-400 mt-1">
                        {{ unpaidCount > 0 ? unpaidCount + ' tagihan belum lunas' : 'Semua tagihan lunas' }}
                    </p>
                </div>
                <div class="w-12 h-12 rounded-2xl flex items-center justify-center shrink-0" :class="totalUnpaidAmount > 0 ? 'bg-rose-50 dark:bg-rose-950/50 text-rose-600 dark:text-rose-400' : 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400'">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
            </div>

            <!-- 2. Paket Aktif -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Paket Langganan</p>
                    <p class="text-lg sm:text-xl font-black text-slate-900 dark:text-slate-100 mt-1 leading-snug break-words" :title="customer?.package?.name || 'Paket Standar'">
                        {{ customer?.package?.name || 'Paket Standar' }}
                    </p>
                    <p class="text-[11px] text-indigo-600 dark:text-indigo-400 font-semibold mt-1">
                        {{ customer?.package?.speed || 'Akses Penuh' }} Unlimited
                    </p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </div>
            </div>

            <!-- 3. Metode Pembayaran -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-6 border border-slate-200/80 dark:border-slate-800 shadow-xs flex items-center justify-between">
                <div>
                    <p class="text-xs font-semibold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Metode Pembayaran</p>
                    <p class="text-base font-bold text-slate-900 dark:text-slate-100 mt-1">QRIS, Transfer Bank &amp; Loket</p>
                    <p class="text-[11px] text-slate-400 mt-1">Bayar online otomatis atau transfer manual</p>
                </div>
                <div class="w-12 h-12 rounded-2xl bg-cyan-50 dark:bg-cyan-950/50 text-cyan-600 dark:text-cyan-400 flex items-center justify-center shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                </div>
            </div>
        </div>

        <!-- Invoices Table -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 overflow-hidden print:hidden">
            <div class="px-6 py-4 border-b border-slate-100 dark:border-slate-800 flex items-center justify-between flex-wrap gap-3">
                <div>
                    <h3 class="font-bold text-slate-900 dark:text-slate-100 text-sm">Daftar Riwayat Invoice</h3>
                    <span class="text-xs text-slate-500 dark:text-slate-400">Menampilkan {{ invoices?.data?.length || 0 }} dari {{ invoices?.total || 0 }} tagihan</span>
                </div>
                <!-- Filter Status -->
                <div class="inline-flex items-center p-1 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700 text-xs font-semibold">
                    <button
                        type="button"
                        @click="setStatusFilter('all')"
                        class="px-3 py-1.5 rounded-lg transition-colors cursor-pointer"
                        :class="activeStatus === 'all' ? 'bg-white dark:bg-slate-700 text-indigo-700 dark:text-indigo-300 shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900'"
                    >
                        Semua ({{ billingSummary?.total_count || 0 }})
                    </button>
                    <button
                        type="button"
                        @click="setStatusFilter('unpaid')"
                        class="px-3 py-1.5 rounded-lg transition-colors cursor-pointer"
                        :class="activeStatus === 'unpaid' ? 'bg-white dark:bg-slate-700 text-rose-700 dark:text-rose-300 shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900'"
                    >
                        Belum Lunas ({{ unpaidCount }})
                    </button>
                    <button
                        type="button"
                        @click="setStatusFilter('paid')"
                        class="px-3 py-1.5 rounded-lg transition-colors cursor-pointer"
                        :class="activeStatus === 'paid' ? 'bg-white dark:bg-slate-700 text-emerald-700 dark:text-emerald-300 shadow-2xs' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900'"
                    >
                        Lunas ({{ billingSummary?.paid_count || 0 }})
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200/70 dark:divide-slate-800 text-left">
                    <thead class="bg-slate-50/70 dark:bg-slate-800/60 text-slate-600 dark:text-slate-300">
                        <tr>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">No. Invoice</th>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">Periode</th>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">Tgl Terbit</th>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">Jatuh Tempo</th>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">Tagihan / Sisa</th>
                            <th class="px-6 py-3.5 text-xs font-bold uppercase tracking-wider">Status</th>
                            <th class="px-6 py-3.5 text-right text-xs font-bold uppercase tracking-wider">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800 text-xs">
                        <tr v-for="invoice in (invoices?.data || [])" :key="invoice.id" class="hover:bg-slate-50/60 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="px-6 py-4 font-mono font-bold text-slate-900 dark:text-slate-100">
                                {{ invoice.invoice_number }}
                            </td>
                            <td class="px-6 py-4 text-slate-600 dark:text-slate-300 font-medium">
                                {{ formatPeriod(invoice) }}
                            </td>
                            <td class="px-6 py-4 text-slate-500 dark:text-slate-400">
                                {{ formatDate(invoice.issued_date) }}
                            </td>
                            <td class="px-6 py-4 font-medium" :class="invoice.status === 'paid' ? 'text-slate-500 dark:text-slate-400' : 'text-rose-600 dark:text-rose-400'">
                                {{ formatDate(invoice.due_date) }}
                            </td>
                            <td class="px-6 py-4 font-mono">
                                <div v-if="invoice.status === 'partial' && invoice.paid_amount > 0">
                                    <span class="font-bold text-rose-600 dark:text-rose-400 block">
                                        Sisa: {{ formatRupiah(invoice.remaining) }}
                                    </span>
                                    <span class="text-[10px] text-slate-400 font-sans">
                                        Total {{ formatRupiah(invoice.amount) }} &bull; Terbayar {{ formatRupiah(invoice.paid_amount) }}
                                    </span>
                                </div>
                                <span v-else class="font-bold text-slate-900 dark:text-slate-100">
                                    {{ formatRupiah(invoice.amount) }}
                                </span>
                            </td>
                            <td class="px-6 py-4">
                                <span v-if="invoice.status === 'paid'" class="px-2.5 py-1 inline-flex text-[11px] font-bold rounded-full bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                    LUNAS
                                </span>
                                <span v-else-if="invoice.pending_amount > 0 && invoice.pending_amount >= invoice.remaining" class="px-2.5 py-1 inline-flex items-center gap-1 text-[11px] font-bold rounded-full bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span>
                                    MENUNGGU VERIFIKASI
                                </span>
                                <span v-else-if="invoice.status === 'unpaid'" class="px-2.5 py-1 inline-flex text-[11px] font-bold rounded-full bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800">
                                    BELUM BAYAR
                                </span>
                                <span v-else-if="invoice.status === 'overdue'" class="px-2.5 py-1 inline-flex text-[11px] font-bold rounded-full bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800">
                                    JATUH TEMPO
                                </span>
                                <span v-else-if="invoice.status === 'partial'" class="px-2.5 py-1 inline-flex text-[11px] font-bold rounded-full bg-cyan-50 dark:bg-cyan-950/50 text-cyan-700 dark:text-cyan-300 border border-cyan-200 dark:border-cyan-800">
                                    BAYAR SEBAGIAN
                                </span>
                                <span v-else class="px-2.5 py-1 inline-flex text-[11px] font-bold rounded-full bg-slate-100 text-slate-700 border border-slate-200 uppercase">
                                    {{ invoice.status }}
                                </span>
                            </td>
                            <td class="px-6 py-4 text-right">
                                <div v-if="invoice.status !== 'paid'" class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                    <a
                                        v-if="invoice.pending_amount > 0 && invoice.latest_pending?.proof_url"
                                        :href="invoice.latest_pending.proof_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800 rounded-xl text-xs font-bold transition-colors"
                                    >
                                        Lihat Bukti
                                    </a>
                                    <button
                                        v-if="paymentBanks && paymentBanks.length > 0 && (invoice.remaining - (invoice.pending_amount || 0)) > 0"
                                        type="button"
                                        @click="openUploadForInvoice(invoice.id)"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 rounded-xl text-xs font-bold transition-colors cursor-pointer"
                                    >
                                        Upload Bukti
                                    </button>
                                    <Link
                                        :href="route('payment-gateway.pay', invoice.id)"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-rose-600 hover:bg-rose-500 text-white rounded-xl text-xs font-bold transition-all shadow-xs hover:shadow-rose-600/30"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        Bayar QRIS
                                    </Link>
                                </div>
                                <button
                                    v-else
                                    type="button"
                                    @click="openReceipt(invoice)"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 rounded-xl text-xs font-bold transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    Bukti Bayar
                                </button>
                            </td>
                        </tr>

                        <tr v-if="!invoices?.data || invoices.data.length === 0">
                            <td colspan="7" class="px-6 py-12 text-center text-slate-500 dark:text-slate-400">
                                Tidak ada data tagihan pada kategori ini.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination -->
            <div v-if="invoices?.links && invoices.links.length > 3" class="px-6 py-4 bg-slate-50/70 dark:bg-slate-800/50 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between flex-wrap gap-2">
                <div class="flex flex-wrap gap-1">
                    <template v-for="(link, p) in invoices.links" :key="p">
                        <div v-if="link.url === null" class="mr-1 mb-1 px-3 py-1 text-xs text-slate-400 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50 dark:bg-slate-800" v-html="link.label" />
                        <Link v-else :href="link.url" class="mr-1 mb-1 px-3 py-1 text-xs border rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors" :class="{ 'bg-indigo-600 border-indigo-600 text-white font-bold': link.active, 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-900': !link.active }" v-html="link.label" />
                    </template>
                </div>
            </div>
        </div>

        <!-- Rekening Transfer Bank & E-Wallet Resmi (Alternatif Selain Payment Gateway) -->
        <CustomerBankTransferCard
            ref="bankTransferRef"
            v-if="paymentBanks && paymentBanks.length > 0"
            :banks="paymentBanks"
            :customer-name="customer?.name || ''"
            :customer-code="customer?.customer_code || ''"
            :amount="totalUnpaidAmount"
            :unpaid-invoices="unpaidInvoices"
            class="mt-8 print:hidden"
        />

        <!-- Modal Bukti Pembayaran (Cetak Struk) -->
        <div v-if="receiptInvoice" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs print:static print:bg-white print:p-0">
            <div class="bg-white dark:bg-slate-900 rounded-3xl max-w-md w-full border border-slate-200 dark:border-slate-800 shadow-2xl overflow-hidden print:shadow-none print:border-slate-300">
                <div class="px-6 py-5 bg-emerald-600 text-white text-center relative">
                    <button type="button" @click="receiptInvoice = null" class="absolute right-4 top-4 text-white/80 hover:text-white text-xl leading-none cursor-pointer print:hidden">&times;</button>
                    <p class="text-[11px] font-bold uppercase tracking-widest opacity-90">{{ companyName }}</p>
                    <h3 class="text-lg font-black mt-0.5">BUKTI PEMBAYARAN LUNAS</h3>
                    <p class="text-xs font-mono opacity-90 mt-1">{{ receiptInvoice.invoice_number }}</p>
                </div>
                <div class="p-6 space-y-3 text-xs text-slate-700 dark:text-slate-200">
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Nama Pelanggan</span>
                        <strong class="font-bold text-right">{{ customer?.name || '-' }}</strong>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">ID Pelanggan</span>
                        <strong class="font-mono font-bold">{{ customer?.customer_code || '-' }}</strong>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Paket Layanan</span>
                        <strong class="font-bold text-right">{{ customer?.package?.name || 'Internet Rumah' }}</strong>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Periode Tagihan</span>
                        <strong class="font-bold">{{ formatPeriod(receiptInvoice) }}</strong>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Tanggal Bayar</span>
                        <strong class="font-bold">{{ receiptInvoice.latest_payment?.payment_date || formatDate(receiptInvoice.issued_date) }}</strong>
                    </div>
                    <div class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Metode Bayar</span>
                        <strong class="font-bold uppercase">{{ receiptInvoice.latest_payment?.method || receiptInvoice.payment_channel || 'Terverifikasi' }}</strong>
                    </div>
                    <div v-if="receiptInvoice.latest_payment?.reference || receiptInvoice.payment_ref" class="flex justify-between gap-4 border-b border-dashed border-slate-200 dark:border-slate-700 pb-2.5">
                        <span class="text-slate-500 dark:text-slate-400">Referensi</span>
                        <strong class="font-mono font-bold">{{ receiptInvoice.latest_payment?.reference || receiptInvoice.payment_ref }}</strong>
                    </div>
                    <div class="flex justify-between items-center pt-1">
                        <span class="font-bold text-slate-900 dark:text-slate-100">Total Dibayar</span>
                        <span class="text-lg font-black font-mono text-emerald-600 dark:text-emerald-400">{{ formatRupiah(receiptInvoice.paid_amount || receiptInvoice.amount) }}</span>
                    </div>
                </div>
                <div class="px-6 py-4 bg-slate-50 dark:bg-slate-800/70 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2.5 print:hidden">
                    <button type="button" @click="receiptInvoice = null" class="px-4 py-2 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer">
                        Tutup
                    </button>
                    <button type="button" @click="printReceipt" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shadow-xs cursor-pointer">
                        Cetak / Simpan PDF
                    </button>
                </div>
            </div>
        </div>
    </CustomerLayout>
</template>
