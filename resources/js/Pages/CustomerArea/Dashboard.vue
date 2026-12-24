<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import axios from 'axios';
import CustomerLayout from '@/Layouts/CustomerLayout.vue';
import CustomerIsolatedBanner from '@/Components/CustomerIsolatedBanner.vue';
import CustomerBankTransferCard from '@/Components/CustomerBankTransferCard.vue';
import RegisterAffiliateDownlineModal from '@/Components/RegisterAffiliateDownlineModal.vue';

const showAffiliateDownlineModal = ref(false);

const props = defineProps({
    customer: Object,
    latestInvoice: Object,
    unpaidInvoices: {
        type: Array,
        default: () => [],
    },
    totalUnpaidAmount: {
        type: Number,
        default: 0,
    },
    unpaidCount: {
        type: Number,
        default: 0,
    },
    paymentBanks: {
        type: Array,
        default: () => [],
    },
    isReseller: Boolean,
    isIsolated: Boolean,
    isolationData: Object,
    hotspotAccount: Object,
    affiliateSummary: Object,
});

const invoiceStatusLabel = (status) => {
    const map = {
        paid: 'LUNAS',
        unpaid: 'BELUM BAYAR',
        overdue: 'JATUH TEMPO',
        partial: 'BAYAR SEBAGIAN',
        cancelled: 'DIBATALKAN',
    };
    return map[(status || '').toLowerCase()] || (status || '-').toUpperCase();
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

const formatDateTime = (dateStr) => {
    if (!dateStr) return '-';
    try {
        return new Date(dateStr).toLocaleString('id-ID', {
            day: 'numeric',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return dateStr;
    }
};

// ── State Akun Hotspot / Member Self-Service ─────────────────────────────
const isFreeHotspotAccount = computed(() => props.hotspotAccount?.account_type === 'free_hotspot');

const hsState = ref({
    username: props.hotspotAccount?.username || '',
    password: props.hotspotAccount?.password || '',
    onlineCount: props.hotspotAccount?.online_count || 0,
    onlineSessions: props.hotspotAccount?.online_sessions || [],
});

watch(
    () => props.hotspotAccount,
    (val) => {
        if (!val) return;
        hsState.value.username = val.username || '';
        hsState.value.password = val.password || '';
        hsState.value.onlineCount = val.online_count || 0;
        hsState.value.onlineSessions = val.online_sessions || [];
    },
    { deep: true }
);

const showCurrentPassword = ref(false);
const showOnlineDevices = ref(false);
const copiedField = ref('');

const copyCredential = async (value, key) => {
    if (!value) return;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(value);
        } else {
            const ta = document.createElement('textarea');
            ta.value = value;
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
        }
        copiedField.value = key;
        setTimeout(() => {
            if (copiedField.value === key) copiedField.value = '';
        }, 1800);
    } catch {
        // ignore clipboard failure
    }
};

const shareAffiliateWhatsappHref = computed(() => {
    const code = props.affiliateSummary?.referral_code || '';
    const link = props.affiliateSummary?.register_affiliate_url || '';
    if (!code) return '';
    const msg = `Halo! Yuk daftar jadi partner tim Affiliate WiFi kami dan dapatkan penghasilan pasif tiap bulan. Daftar pakai link saya: ${link} (Kode Referral: ${code})`;
    return `https://wa.me/?text=${encodeURIComponent(msg)}`;
});

const bookingStatusBadge = (status) => {
    const s = (status || '').toLowerCase();
    if (s === 'active') return 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800';
    if (['booking', 'survey', 'approved_survey', 'installed'].includes(s)) return 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800';
    if (s === 'suspended') return 'bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800';
    return 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700';
};

// Form edit kredensial
const isEditingHotspot = ref(false);
const formUser = ref('');
const formPass = ref('');
const showNewPassword = ref(true);
const submittingHotspot = ref(false);
const submitError = ref('');
const fieldErrors = ref({ hotspot_user: '', hotspot_password: '' });
const updateSuccess = ref(null);

// Real-time username availability check
const usernameCheck = ref({
    checking: false,
    available: true,
    isCurrent: true,
    message: '',
});
let checkTimer = null;
let checkSeq = 0;

const openEditHotspot = () => {
    formUser.value = hsState.value.username || '';
    formPass.value = hsState.value.password || '';
    showNewPassword.value = true;
    submitError.value = '';
    fieldErrors.value = { hotspot_user: '', hotspot_password: '' };
    usernameCheck.value = {
        checking: false,
        available: true,
        isCurrent: true,
        message: formUser.value ? 'Menggunakan username aktif Anda saat ini.' : '',
    };
    isEditingHotspot.value = true;
};

const closeEditHotspot = () => {
    if (submittingHotspot.value) return;
    isEditingHotspot.value = false;
    submitError.value = '';
    fieldErrors.value = { hotspot_user: '', hotspot_password: '' };
    if (checkTimer) {
        clearTimeout(checkTimer);
        checkTimer = null;
    }
};

const validateUsernameLocal = (val) => {
    const trimmed = String(val || '').trim();
    if (!trimmed) return 'Username Hotspot wajib diisi.';
    if (trimmed.length < 4 || trimmed.length > 64) return 'Username harus 4 hingga 64 karakter.';
    if (/[\x00-\x1F\x7F"'\\]/.test(trimmed)) return 'Username mengandung karakter yang tidak diizinkan.';
    if (trimmed !== hsState.value.username && !/^[A-Za-z0-9._@-]+$/.test(trimmed)) {
        return 'Hanya boleh huruf, angka, titik (.), garis bawah (_), strip (-), atau @ tanpa spasi.';
    }
    return '';
};

const validatePasswordLocal = (val) => {
    const raw = String(val || '');
    if (!raw) return 'Password Hotspot wajib diisi.';
    if (raw.length < 4 || raw.length > 64) return 'Password harus 4 hingga 64 karakter.';
    if (!/^[\x21-\x7E]+$/.test(raw) || /["'\\]/.test(raw)) {
        return 'Password hanya boleh huruf, angka, dan simbol standar tanpa spasi atau tanda kutip.';
    }
    return '';
};

const scheduleUsernameCheck = () => {
    fieldErrors.value.hotspot_user = '';
    submitError.value = '';
    if (checkTimer) clearTimeout(checkTimer);

    const trimmed = String(formUser.value || '').trim();
    const localErr = validateUsernameLocal(trimmed);
    if (localErr) {
        usernameCheck.value = { checking: false, available: false, isCurrent: false, message: localErr };
        return;
    }

    if (hsState.value.username && trimmed === hsState.value.username) {
        usernameCheck.value = {
            checking: false,
            available: true,
            isCurrent: true,
            message: 'Menggunakan username aktif Anda saat ini.',
        };
        return;
    }

    usernameCheck.value = { checking: true, available: false, isCurrent: false, message: 'Memeriksa ketersediaan username...' };
    const seq = ++checkSeq;

    checkTimer = setTimeout(async () => {
        try {
            const res = await axios.get('/my/hotspot-credentials/check', {
                params: { username: trimmed },
                headers: { Accept: 'application/json' },
            });
            if (seq !== checkSeq) return;
            usernameCheck.value = {
                checking: false,
                available: Boolean(res.data?.available),
                isCurrent: Boolean(res.data?.is_current),
                message: res.data?.message || '',
            };
        } catch (err) {
            if (seq !== checkSeq) return;
            const msg = err?.response?.data?.message || 'Gagal memeriksa ketersediaan username.';
            usernameCheck.value = { checking: false, available: false, isCurrent: false, message: msg };
        }
    }, 350);
};

const generateRandomPassword = () => {
    const alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
    let pass = '';
    const avoid = String(formUser.value || '').trim().toLowerCase();
    for (let attempt = 0; attempt < 5; attempt++) {
        pass = '';
        for (let i = 0; i < 8; i++) {
            pass += alphabet.charAt(Math.floor(Math.random() * alphabet.length));
        }
        if (pass.toLowerCase() !== avoid) break;
    }
    formPass.value = pass;
    showNewPassword.value = true;
    fieldErrors.value.hotspot_password = '';
    submitError.value = '';
};

const passwordLocalError = computed(() => {
    if (!isEditingHotspot.value) return '';
    return validatePasswordLocal(formPass.value);
});

const isCredentialUnchanged = computed(() => {
    return String(formUser.value || '').trim() === hsState.value.username
        && String(formPass.value || '') === hsState.value.password;
});

const canSubmitHotspot = computed(() => {
    if (submittingHotspot.value || usernameCheck.value.checking) return false;
    if (!usernameCheck.value.available) return false;
    if (validateUsernameLocal(formUser.value)) return false;
    if (validatePasswordLocal(formPass.value)) return false;
    if (isCredentialUnchanged.value) return false;
    return true;
});

const submitHotspotCredentials = async () => {
    if (!canSubmitHotspot.value) return;

    submittingHotspot.value = true;
    submitError.value = '';
    fieldErrors.value = { hotspot_user: '', hotspot_password: '' };

    try {
        const res = await axios.post(
            '/my/hotspot-credentials',
            {
                hotspot_user: String(formUser.value || '').trim(),
                hotspot_password: String(formPass.value || ''),
            },
            {
                headers: { Accept: 'application/json' },
            }
        );

        const data = res.data || {};
        if (data.success) {
            hsState.value.username = data.username || String(formUser.value || '').trim();
            hsState.value.password = data.password || String(formPass.value || '');
            hsState.value.onlineCount = 0;
            hsState.value.onlineSessions = [];
            showCurrentPassword.value = true;
            isEditingHotspot.value = false;
            updateSuccess.value = {
                message: data.message || 'Username & password Hotspot berhasil diperbarui! Semua sesi online sebelumnya otomatis diputus.',
                username: hsState.value.username,
                password: hsState.value.password,
            };
        } else {
            submitError.value = data.message || 'Gagal memperbarui kredensial Hotspot.';
        }
    } catch (err) {
        const status = err?.response?.status;
        const data = err?.response?.data || {};
        if (status === 419) {
            submitError.value = 'Sesi halaman telah kedaluwarsa. Silakan muat ulang (refresh) halaman lalu coba lagi.';
        } else if (status === 429) {
            submitError.value = data.message || 'Terlalu banyak percobaan. Mohon tunggu 1 menit lalu coba kembali.';
        } else {
            fieldErrors.value.hotspot_user = data.errors?.hotspot_user?.[0] || '';
            fieldErrors.value.hotspot_password = data.errors?.hotspot_password?.[0] || '';
            submitError.value = data.message || 'Gagal memperbarui username & password Hotspot.';
        }
        submitError.value = '';
        fieldErrors.value = { hotspot_user: '', hotspot_password: '' };
    } finally {
        submittingHotspot.value = false;
    }
};

// Video Tutorial Modal Portal Pelanggan (2 Video Terpisah: Umum & Khusus Booking)
const TUTORIAL_VIDEOS = {
    general: {
        title: 'Video Tutorial Lengkap Portal Pelanggan',
        subtitle: 'Panduan 8 Bab: Tagihan QRIS, Hotspot Gratis, Paket 5 Device & Affiliate (06:03)',
        url: '/tutorials/tutorial-portal-pelanggan-vizbill.mp4?v=2',
        downloadUrl: '/my/tutorial/download',
        downloadFilename: 'Tutorial-Lengkap-Portal-Pelanggan-VizBill.mp4',
        chapters: [
            { stamp: '00:28', time: 27.97, label: '1. Login & Navigasi' },
            { stamp: '01:09', time: 68.69, label: '2. Paket & Tagihan' },
            { stamp: '01:49', time: 109.24, label: '3. Bayar QRIS & Bank' },
            { stamp: '02:26', time: 146.05, label: '4. Gratis 1 User Hotspot' },
            { stamp: '02:57', time: 176.59, label: '5. Paket 5 Device + Auto-Kick' },
            { stamp: '04:03', time: 242.96, label: '6. Booking Affiliate' },
            { stamp: '04:38', time: 277.96, label: '7. Komisi & Pasif Income' },
            { stamp: '05:21', time: 320.70, label: '8. Support & Keamanan' },
        ],
    },
    booking: {
        title: 'Video Tutorial Cara Booking Lengkap (Affiliate)',
        subtitle: 'Panduan Khusus 7 Bab: Buka Form, Personal & KTP, Area BC, Auto GPS, PSB s.d. Cair Komisi (05:23)',
        url: '/tutorials/tutorial-booking-portal-pelanggan-vizbill.mp4?v=1',
        downloadUrl: '/my/tutorial-booking/download',
        downloadFilename: 'Tutorial-Cara-Booking-Portal-Pelanggan-VizBill.mp4',
        chapters: [
            { stamp: '00:23', time: 23.10, label: '1. 3 Pintasan Buka Booking' },
            { stamp: '01:07', time: 67.10, label: '2. Personal & KTP' },
            { stamp: '01:45', time: 104.51, label: '3. Lokasi, BC & Auto GPS' },
            { stamp: '02:37', time: 157.42, label: '4. Paket, PPN & PSB' },
            { stamp: '03:25', time: 204.55, label: '5. Lacak Status Pasang' },
            { stamp: '03:53', time: 232.63, label: '6. Komisi & Prorata' },
            { stamp: '04:40', time: 280.33, label: '7. Tim & Tarik Saldo' },
        ],
    },
};

const showTutorialModal = ref(false);
const activeTutorialKey = ref('general');
const tutorialVideoRef = ref(null);
const currentTutorial = computed(() => TUTORIAL_VIDEOS[activeTutorialKey.value] || TUTORIAL_VIDEOS.general);

const switchTutorial = (key) => {
    if (!TUTORIAL_VIDEOS[key]) return;
    if (tutorialVideoRef.value) {
        tutorialVideoRef.value.pause();
    }
    activeTutorialKey.value = key;
};

const openTutorialModal = (startTime = null, key = 'general') => {
    activeTutorialKey.value = TUTORIAL_VIDEOS[key] ? key : 'general';
    showTutorialModal.value = true;
    if (typeof startTime === 'number' && !Number.isNaN(startTime)) {
        setTimeout(() => seekTutorial(startTime), 180);
    }
};

const closeTutorialModal = () => {
    if (tutorialVideoRef.value) {
        tutorialVideoRef.value.pause();
    }
    showTutorialModal.value = false;
};

const seekTutorial = (seconds) => {
    const vid = tutorialVideoRef.value;
    if (!vid) return;
    vid.currentTime = seconds;
    vid.play().catch(() => {});
};
</script>

<template>
    <Head title="Area Pelanggan — Beranda" />

    <CustomerLayout>
        <!-- Banner Isolir Modern jika status pelanggan adalah suspended / terisolir -->
        <CustomerIsolatedBanner
            v-if="isIsolated && isolationData"
            :customer="isolationData.customer"
            :invoices="isolationData.invoices"
            :total-unpaid="isolationData.total_unpaid"
            :banks="isolationData.banks"
            :company-phone="isolationData.company_phone"
            :company-name="isolationData.company_name"
            :prefer-auth-pay-url="true"
            mode="compact"
            class="mb-8"
        />

        <!-- Top Profile Welcome Banner -->
        <div class="relative overflow-hidden bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 rounded-3xl p-6 sm:p-8 text-white shadow-xl mb-8 border border-slate-800">
            <div class="absolute -right-16 -top-16 w-64 h-64 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
            <div class="absolute -left-16 -bottom-16 w-64 h-64 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

            <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-6">
                <div class="flex items-center gap-4">
                    <div class="w-14 h-14 sm:w-16 sm:h-16 rounded-2xl bg-gradient-to-br from-indigo-500 to-indigo-700 flex items-center justify-center text-white text-xl sm:text-2xl font-black shadow-lg shadow-indigo-600/30">
                        {{ (customer?.name || 'P').charAt(0).toUpperCase() }}
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-white">{{ customer?.name || 'Pelanggan' }}</h1>
                            <span
                                v-if="isIsolated || customer?.status === 'suspended'"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/20 text-rose-300 border border-rose-500/40"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-ping"></span>
                                DIISOLIR
                            </span>
                            <span
                                v-else-if="customer?.status === 'active'"
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-500/30"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                AKTIF
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-500/20 text-slate-300 border border-slate-500/30 capitalize"
                            >
                                {{ customer?.status || 'Pelanggan' }}
                            </span>
                        </div>
                        <p class="text-xs sm:text-sm text-slate-400 mt-1 flex items-center gap-2">
                            <span>ID Pelanggan:</span>
                            <span class="font-mono font-bold text-indigo-300 bg-indigo-950/60 px-2 py-0.5 rounded border border-indigo-800/50">
                                {{ customer?.customer_code || '-' }}
                            </span>
                        </p>
                    </div>
                </div>

                <!-- Quick Action Buttons -->
                <div class="flex items-center gap-2.5 flex-wrap">
                    <Link
                        v-if="affiliateSummary && affiliateSummary.is_profile_active"
                        href="/affiliate/booking/create"
                        class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white text-xs font-extrabold border border-violet-400/30 flex items-center gap-1.5 transition-all shadow-md shadow-violet-600/25"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                        <span>Booking Pelanggan Baru</span>
                    </Link>
                    <button
                        type="button"
                        @click="openTutorialModal()"
                        class="px-4 py-2.5 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-200 border border-emerald-400/40 text-xs font-extrabold flex items-center gap-1.5 transition-colors shadow-xs cursor-pointer"
                        title="Tonton atau download video tutorial lengkap Portal Pelanggan"
                    >
                        <svg class="w-4 h-4 text-emerald-300 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        <span>Video Tutorial</span>
                    </button>
                    <Link
                        href="/my/billing"
                        class="px-4 py-2.5 rounded-xl bg-slate-800/80 hover:bg-slate-700 text-white text-xs font-bold border border-slate-700 flex items-center gap-2 transition-colors shadow-xs"
                    >
                        <svg class="w-4 h-4 text-indigo-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                        Lihat Tagihan
                    </Link>
                </div>
            </div>
        </div>

        <!-- 3 Feature Summary Cards -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <!-- 1. Paket Info Card -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-6 flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <div class="w-10 h-10 rounded-2xl bg-indigo-50 dark:bg-indigo-950/60 text-indigo-600 dark:text-indigo-400 flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        </div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Layanan Internet</span>
                    </div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 font-medium">Paket Langganan</p>
                    <h3 class="text-xl font-black text-slate-900 dark:text-slate-100 mt-0.5">
                        {{ customer?.package?.name || 'Paket Standar' }}
                    </h3>
                    <p class="text-xs text-indigo-600 dark:text-indigo-400 font-semibold mt-1">
                        Kecepatan: {{ customer?.package?.speed_mbps ? customer.package.speed_mbps + ' Mbps' : (customer?.package?.speed || 'Akses Penuh') }} Unlimited
                    </p>
                </div>
                <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-xs">
                    <span class="text-slate-500 dark:text-slate-400">Tarif Bulanan</span>
                    <span class="font-bold text-slate-900 dark:text-slate-100 font-mono">
                        {{ formatRupiah(customer?.base_amount ?? customer?.package?.price) }} / bln
                    </span>
                </div>
            </div>

            <!-- 2. Tagihan Card -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-6 flex flex-col justify-between md:col-span-2 relative overflow-hidden">
                <div class="absolute -right-8 -top-8 w-36 h-36 bg-rose-50 dark:bg-rose-950/30 rounded-full pointer-events-none"></div>

                <div>
                    <div class="flex items-center justify-between mb-4 relative z-10">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl flex items-center justify-center" :class="latestInvoice ? 'bg-rose-50 dark:bg-rose-950/60 text-rose-600 dark:text-rose-400' : 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400'">
                                <svg v-if="latestInvoice" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </div>
                            <div>
                                <h3 class="font-bold text-slate-900 dark:text-slate-100 text-sm">Status Tagihan Pelanggan</h3>
                                <p class="text-xs text-slate-500 dark:text-slate-400">
                                    {{ latestInvoice ? 'Tagihan menunggu pembayaran' : 'Semua tagihan Anda lunas' }}
                                </p>
                            </div>
                        </div>

                        <span
                            v-if="latestInvoice"
                            class="px-2.5 py-1 text-[11px] font-bold rounded-full border uppercase"
                            :class="latestInvoice.status === 'partial'
                                ? 'bg-cyan-50 dark:bg-cyan-950/50 text-cyan-700 dark:text-cyan-300 border-cyan-200 dark:border-cyan-800'
                                : 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800'"
                        >
                            {{ invoiceStatusLabel(latestInvoice.status) }}
                        </span>
                        <span
                            v-else
                            class="px-2.5 py-1 text-[11px] font-bold rounded-full bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 uppercase"
                        >
                            LUNAS
                        </span>
                    </div>

                    <!-- Jika ada tagihan belum lunas -->
                    <div v-if="latestInvoice" class="mt-4 space-y-2.5 relative z-10">
                        <div class="flex flex-col sm:flex-row sm:items-baseline gap-2">
                            <p class="text-2xl sm:text-3xl font-black text-rose-600 dark:text-rose-400 font-mono tracking-tight">
                                {{ formatRupiah(latestInvoice.remaining !== undefined && latestInvoice.remaining !== null ? latestInvoice.remaining : latestInvoice.amount) }}
                            </p>
                            <span class="text-xs text-slate-500 dark:text-slate-400 font-medium">
                                Invoice: <strong class="text-slate-700 dark:text-slate-200 font-mono">{{ latestInvoice.invoice_number }}</strong>
                                <span v-if="latestInvoice.period_label" class="ml-1 text-slate-400 dark:text-slate-500">({{ latestInvoice.period_label }})</span>
                            </span>
                        </div>
                        <div v-if="latestInvoice.status === 'partial' && latestInvoice.paid_amount > 0" class="text-[11px] text-slate-500 dark:text-slate-400 flex flex-wrap items-center gap-2">
                            <span>Total Awal: <strong class="text-slate-700 dark:text-slate-200">{{ formatRupiah(latestInvoice.amount) }}</strong></span>
                            <span>&bull;</span>
                            <span class="text-emerald-700 dark:text-emerald-400">Sudah Dibayar: <strong>{{ formatRupiah(latestInvoice.paid_amount) }}</strong></span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-rose-500 dark:text-rose-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            Jatuh Tempo: <strong class="text-rose-700 dark:text-rose-400">{{ formatDate(latestInvoice.due_date) }}</strong>
                        </p>
                        <!-- Status jika pelanggan sudah mengunggah bukti transfer manual yang menunggu verifikasi Admin -->
                        <div v-if="latestInvoice.pending_amount > 0" class="p-3 rounded-2xl bg-sky-50 dark:bg-sky-950/50 border border-sky-200 dark:border-sky-800 text-xs text-sky-900 dark:text-sky-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-sky-500 animate-pulse shrink-0"></span>
                                <span>
                                    Bukti transfer <strong class="font-mono">{{ formatRupiah(latestInvoice.pending_amount) }}</strong> sedang <strong>Menunggu Verifikasi Admin</strong>.
                                </span>
                            </div>
                            <a
                                v-if="latestInvoice.latest_pending?.proof_url"
                                :href="latestInvoice.latest_pending.proof_url"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="font-bold text-indigo-700 dark:text-indigo-300 hover:underline shrink-0"
                            >
                                Lihat Bukti &rarr;
                            </a>
                        </div>
                        <!-- Peringatan jika ada lebih dari 1 bulan tunggakan -->
                        <div v-if="unpaidCount > 1" class="p-3 rounded-2xl bg-amber-50/90 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/70 text-xs text-amber-900 dark:text-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <span>
                                Anda memiliki <strong>{{ unpaidCount }} tagihan belum lunas</strong> dengan total tunggakan <strong class="font-mono text-rose-700 dark:text-rose-400">{{ formatRupiah(totalUnpaidAmount) }}</strong>.
                            </span>
                            <Link href="/my/billing?status=unpaid" class="font-bold text-indigo-700 dark:text-indigo-300 hover:underline shrink-0">
                                Lihat {{ unpaidCount }} Tagihan &rarr;
                            </Link>
                        </div>
                    </div>

                    <!-- Jika tidak ada tagihan / lunas -->
                    <div v-else class="mt-4 py-3 flex items-center gap-3 text-emerald-700 dark:text-emerald-300">
                        <p class="text-sm font-semibold">Tidak ada tagihan tertunggak saat ini. Terima kasih atas ketepatan pembayaran Anda!</p>
                    </div>
                </div>

                <div class="mt-6 pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between gap-3 flex-wrap">
                    <Link href="/my/billing" class="text-xs font-bold text-slate-600 dark:text-slate-300 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors">
                        Lihat Riwayat Semua Invoice &rarr;
                    </Link>

                    <div v-if="latestInvoice" class="flex items-center gap-2 flex-wrap">
                        <a
                            :href="`/my/billing/${latestInvoice.id}/print`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition-colors flex items-center gap-1.5 border border-slate-200 dark:border-slate-700"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                            Cetak Invoice
                        </a>
                        <Link
                            :href="route('payment-gateway.pay', latestInvoice.id)"
                            class="px-5 py-2.5 bg-rose-600 hover:bg-rose-500 text-white rounded-xl text-xs font-bold transition-all shadow-md shadow-rose-600/30 flex items-center gap-2"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            Bayar Online Sekarang (QRIS)
                        </Link>
                    </div>
                </div>
            </div>
        </div>

        <!-- Khusus Paket Hotspot / Member: Kelola Username & Password Mandiri -->
        <div
            v-if="hotspotAccount?.eligible"
            class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-indigo-200/80 dark:border-slate-800 p-6 sm:p-7 mb-8 relative overflow-hidden"
        >
            <div class="absolute -right-12 -top-12 w-44 h-44 bg-indigo-50 dark:bg-indigo-950/30 rounded-full pointer-events-none"></div>

            <!-- Header -->
            <div class="relative z-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-5 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-center gap-3.5">
                    <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-indigo-500 to-cyan-500 text-white flex items-center justify-center shadow-md shadow-indigo-500/20 shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.111 16.404a5.5 5.5 0 017.778 0M12 20h.01m-7.08-7.071c3.904-3.905 10.236-3.905 14.141 0M1.394 9.393c5.857-5.857 15.355-5.857 21.213 0" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-slate-100">
                                {{ isFreeHotspotAccount ? 'Gratis 1 User Hotspot' : 'Akun Login Hotspot / Member' }}
                            </h2>
                            <span
                                class="px-2.5 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider border"
                                :class="isFreeHotspotAccount
                                    ? 'bg-amber-50 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800'
                                    : 'bg-indigo-50 dark:bg-indigo-950/50 text-indigo-700 dark:text-indigo-300 border-indigo-200 dark:border-indigo-800'"
                            >
                                {{ isFreeHotspotAccount ? 'Gratis 1 User Hotspot' : 'Hotspot Member' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            {{ isFreeHotspotAccount
                                ? 'Kelola sendiri username & password Hotspot Gratis Anda. Hanya mengubah akun Hotspot — koneksi internet utama (PPPoE) Anda tidak tersentuh.'
                                : 'Kelola sendiri username & password login WiFi Hotspot Anda. Perubahan otomatis memutus sesi online sebelumnya.' }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-2.5 flex-wrap">
                    <button
                        type="button"
                        @click="openTutorialModal(isFreeHotspotAccount ? 146.05 : 176.59)"
                        class="px-3 py-1.5 rounded-xl text-[11px] font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/70 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 inline-flex items-center gap-1 transition-colors cursor-pointer"
                        title="Lihat video panduan ubah user & password Hotspot"
                    >
                        <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        <span>Panduan Ubah Hotspot</span>
                    </button>
                    <span
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold border"
                        :class="hsState.onlineCount > 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-50 text-slate-600 border-slate-200'"
                    >
                        <span
                            class="w-2 h-2 rounded-full"
                            :class="hsState.onlineCount > 0 ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'"
                        ></span>
                        {{ hsState.onlineCount }} / {{ hotspotAccount.shared_device || 1 }} Perangkat Online
                    </span>

                    <button
                        v-if="hotspotAccount.can_edit && !isEditingHotspot"
                        type="button"
                        @click="openEditHotspot"
                        class="px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-sm shadow-indigo-600/20 inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                        </svg>
                        Ubah User & Password
                    </button>
                </div>
            </div>

            <!-- Banner Sukses setelah perubahan -->
            <div
                v-if="updateSuccess"
                class="relative z-10 mt-5 p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800 text-emerald-900 dark:text-emerald-200"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-start gap-2.5">
                        <div class="w-6 h-6 rounded-full bg-emerald-600 text-white flex items-center justify-center shrink-0 mt-0.5">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        </div>
                        <div class="text-xs leading-relaxed">
                            <p class="font-bold text-emerald-900 dark:text-emerald-100">{{ updateSuccess.message }}</p>
                            <p class="mt-1 text-emerald-800 dark:text-emerald-200">
                                Akun baru Anda:
                                <span class="font-mono font-bold bg-white dark:bg-slate-900 dark:text-emerald-300 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800 mx-1">{{ updateSuccess.username }}</span>
                                /
                                <span class="font-mono font-bold bg-white dark:bg-slate-900 dark:text-emerald-300 px-2 py-0.5 rounded border border-emerald-200 dark:border-emerald-800 mx-1">{{ updateSuccess.password }}</span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="updateSuccess = null"
                        class="text-emerald-600 dark:text-emerald-400 hover:text-emerald-900 dark:hover:text-emerald-200 text-lg leading-none px-1 cursor-pointer"
                        aria-label="Tutup pemberitahuan"
                    >&times;</button>
                </div>
            </div>

            <!-- Info jika mode read-only / tidak bisa edit -->
            <div
                v-if="!hotspotAccount.can_edit && hotspotAccount.disabled_reason"
                class="relative z-10 mt-5 p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs font-medium flex items-center gap-2"
            >
                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{{ hotspotAccount.disabled_reason }}</span>
            </div>

            <!-- Peringatan jika akun sedang terisolir -->
            <div
                v-if="hotspotAccount.is_isolated && hotspotAccount.can_edit"
                class="relative z-10 mt-5 p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/50 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs font-medium flex items-center gap-2"
            >
                <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Layanan internet Anda sedang dalam masa <strong>isolir sementara</strong>. Perubahan akun hotspot tetap tersimpan, namun akses internet baru aktif kembali setelah tagihan lunas.</span>
            </div>

            <!-- Peringatan jika akun free_hotspot sebelumnya bentrok dengan PPPoE sehingga perlu diatur ulang -->
            <div
                v-if="hotspotAccount.needs_reset && hotspotAccount.can_edit && !updateSuccess"
                class="relative z-10 mt-5 p-3.5 rounded-2xl bg-indigo-50 dark:bg-indigo-950/50 border border-indigo-200 dark:border-indigo-800 text-indigo-900 dark:text-indigo-200 text-xs font-medium flex items-center gap-2"
            >
                <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>Akun Hotspot Gratis Anda perlu diatur ulang dengan username baru (terpisah dari koneksi utama router). Klik <strong>Ubah User &amp; Password</strong> untuk membuat username &amp; password hotspot Anda.</span>
            </div>

            <!-- Tampilan Kredensial Saat Ini -->
            <div v-if="!isEditingHotspot" class="relative z-10 mt-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Username Box -->
                    <div class="rounded-2xl bg-slate-50/90 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700 p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">Username Hotspot</p>
                            <p class="text-base font-mono font-extrabold text-slate-900 dark:text-slate-100 mt-1 truncate">
                                {{ hsState.username || '-' }}
                            </p>
                        </div>
                        <button
                            v-if="hsState.username"
                            type="button"
                            @click="copyCredential(hsState.username, 'user')"
                            class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors shrink-0 cursor-pointer"
                            :class="copiedField === 'user' ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 hover:text-indigo-700 dark:hover:text-indigo-300 hover:border-indigo-200 dark:hover:border-indigo-800'"
                        >
                            {{ copiedField === 'user' ? 'Tersalin!' : 'Salin' }}
                        </button>
                    </div>

                    <!-- Password Box -->
                    <div class="rounded-2xl bg-slate-50/90 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700 p-4 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400">Password Hotspot</p>
                            <p class="text-base font-mono font-extrabold text-slate-900 dark:text-slate-100 mt-1 truncate">
                                {{ hsState.password ? (showCurrentPassword ? hsState.password : '••••••••') : '-' }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button
                                v-if="hsState.password"
                                type="button"
                                @click="showCurrentPassword = !showCurrentPassword"
                                class="p-2 rounded-xl bg-white dark:bg-slate-900 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                                :title="showCurrentPassword ? 'Sembunyikan Password' : 'Lihat Password'"
                            >
                                <svg v-if="showCurrentPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                            <button
                                v-if="hsState.password"
                                type="button"
                                @click="copyCredential(hsState.password, 'pass')"
                                class="px-3 py-1.5 rounded-xl text-xs font-bold border transition-colors cursor-pointer"
                                :class="copiedField === 'pass' ? 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 dark:hover:bg-indigo-950/50 hover:text-indigo-700 dark:hover:text-indigo-300 hover:border-indigo-200 dark:hover:border-indigo-800'"
                            >
                                {{ copiedField === 'pass' ? 'Tersalin!' : 'Salin' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Daftar Perangkat Online (opsional jika ada sesi aktif) -->
                <div v-if="hsState.onlineSessions.length > 0" class="mt-4">
                    <button
                        type="button"
                        @click="showOnlineDevices = !showOnlineDevices"
                        class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 inline-flex items-center gap-1 cursor-pointer"
                    >
                        <span>{{ showOnlineDevices ? 'Sembunyikan' : 'Lihat' }} {{ hsState.onlineSessions.length }} perangkat yang sedang terhubung</span>
                        <svg class="w-3.5 h-3.5 transition-transform" :class="{ 'rotate-180': showOnlineDevices }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                    </button>

                    <div v-if="showOnlineDevices" class="mt-2.5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                        <div
                            v-for="(sess, idx) in hsState.onlineSessions"
                            :key="idx"
                            class="px-3.5 py-2.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/40 border border-emerald-200/80 dark:border-emerald-800/70 text-xs flex items-center justify-between gap-2"
                        >
                            <div>
                                <p class="font-mono font-bold text-slate-800 dark:text-slate-100">{{ sess.ip }}</p>
                                <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400">MAC: {{ sess.mac }}</p>
                            </div>
                            <span class="text-[10px] font-semibold text-emerald-700 dark:text-emerald-300 bg-white dark:bg-slate-900 px-2 py-0.5 rounded-lg border border-emerald-200 dark:border-emerald-800">
                                {{ formatDateTime(sess.started_at) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form Ubah Username & Password -->
            <form v-else @submit.prevent="submitHotspotCredentials" class="relative z-10 mt-5 space-y-4">
                <!-- Peringatan Auto-Kick -->
                <div class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-xs flex items-start gap-2.5">
                    <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <p class="leading-relaxed">
                        <strong>Auto-Kick Sesi Online:</strong>
                        {{ isFreeHotspotAccount
                            ? 'Saat disimpan, sesi Hotspot Gratis yang sedang online akan otomatis terputus dan harus login ulang dengan akun baru. Koneksi PPPoE utama rumah Anda tetap aman dan tidak terputus.'
                            : 'Saat Anda menekan simpan, semua perangkat yang sedang terhubung dengan akun ini akan otomatis terputus dan harus login ulang menggunakan username & password baru.' }}
                    </p>
                </div>

                <!-- Error Global -->
                <div
                    v-if="submitError"
                    class="p-3.5 rounded-2xl bg-rose-50 dark:bg-rose-950/50 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-semibold flex items-center gap-2"
                >
                    <svg class="w-4 h-4 text-rose-600 dark:text-rose-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span>{{ submitError }}</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <!-- Input Username Baru -->
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1.5">Username Hotspot Baru</label>
                        <input
                            v-model="formUser"
                            @input="scheduleUsernameCheck"
                            type="text"
                            autocomplete="off"
                            autocapitalize="off"
                            spellcheck="false"
                            maxlength="64"
                            placeholder="Contoh: budi2026"
                            class="w-full px-3.5 py-2.5 rounded-xl border text-sm font-mono font-semibold text-slate-900 focus:outline-hidden focus:ring-2 transition-colors"
                            :class="fieldErrors.hotspot_user || (!usernameCheck.checking && !usernameCheck.available)
                                ? 'border-rose-300 bg-rose-50/30 focus:ring-rose-500/20 focus:border-rose-500'
                                : 'border-slate-300 bg-white focus:ring-indigo-500/20 focus:border-indigo-500'"
                            required
                        />
                        <div class="mt-1.5 min-h-[18px] text-[11px] font-semibold">
                            <span v-if="fieldErrors.hotspot_user" class="text-rose-600">{{ fieldErrors.hotspot_user }}</span>
                            <span v-else-if="usernameCheck.checking" class="text-slate-500 inline-flex items-center gap-1">
                                <svg class="animate-spin w-3 h-3" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                {{ usernameCheck.message }}
                            </span>
                            <span v-else-if="usernameCheck.message && usernameCheck.available" class="text-emerald-600">
                                &#10003; {{ usernameCheck.message }}
                            </span>
                            <span v-else-if="usernameCheck.message && !usernameCheck.available" class="text-rose-600">
                                {{ usernameCheck.message }}
                            </span>
                        </div>
                    </div>

                    <!-- Input Password Baru -->
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">Password Hotspot Baru</label>
                            <button
                                type="button"
                                @click="generateRandomPassword"
                                class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:text-indigo-800 dark:hover:text-indigo-300 cursor-pointer"
                            >
                                Acak Password
                            </button>
                        </div>
                        <div class="relative">
                            <input
                                v-model="formPass"
                                @input="fieldErrors.hotspot_password = ''; submitError = ''"
                                :type="showNewPassword ? 'text' : 'password'"
                                autocomplete="new-password"
                                spellcheck="false"
                                maxlength="64"
                                placeholder="Minimal 4 karakter tanpa spasi"
                                class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border text-sm font-mono font-semibold text-slate-900 dark:text-slate-100 focus:outline-hidden focus:ring-2 transition-colors"
                                :class="fieldErrors.hotspot_password || passwordLocalError
                                    ? 'border-rose-300 dark:border-rose-700 bg-rose-50/30 dark:bg-rose-950/30 focus:ring-rose-500/20 focus:border-rose-500'
                                    : 'border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 focus:ring-indigo-500/20 focus:border-indigo-500'"
                                required
                            />
                            <button
                                type="button"
                                @click="showNewPassword = !showNewPassword"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer"
                                :title="showNewPassword ? 'Sembunyikan' : 'Tampilkan'"
                            >
                                <svg v-if="showNewPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/></svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </button>
                        </div>
                        <div class="mt-1.5 min-h-[18px] text-[11px] font-semibold">
                            <span v-if="fieldErrors.hotspot_password" class="text-rose-600 dark:text-rose-400">{{ fieldErrors.hotspot_password }}</span>
                            <span v-else-if="passwordLocalError" class="text-rose-600 dark:text-rose-400">{{ passwordLocalError }}</span>
                            <span v-else class="text-slate-400">Minimal 4 karakter (huruf, angka, atau simbol tanpa spasi).</span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-slate-100 dark:border-slate-800 flex-wrap">
                    <button
                        type="button"
                        @click="closeEditHotspot"
                        :disabled="submittingHotspot"
                        class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="!canSubmitHotspot"
                        class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm shadow-indigo-600/20 inline-flex items-center gap-2 transition-colors disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer"
                    >
                        <svg v-if="submittingHotspot" class="animate-spin w-3.5 h-3.5" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        <span>{{ submittingHotspot ? 'Menyimpan & Memutus Sesi...' : 'Simpan & Putuskan Sesi Online' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- Program Mitra Affiliate & Booking Pelanggan Baru untuk Pelanggan -->
        <div
            v-if="affiliateSummary"
            class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-violet-200/80 dark:border-violet-800/60 p-6 sm:p-7 mb-8 relative overflow-hidden"
        >
            <div class="absolute -right-14 -top-14 w-52 h-52 bg-violet-100/70 dark:bg-violet-950/40 rounded-full pointer-events-none"></div>

            <!-- Header -->
            <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-5 border-b border-slate-100 dark:border-slate-800">
                <div class="flex items-start gap-3.5">
                    <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-violet-600 to-indigo-600 text-white flex items-center justify-center text-xl shadow-md shadow-violet-600/25 shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                        </svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-base sm:text-lg font-extrabold text-slate-900 dark:text-white tracking-tight">
                                Program Affiliate &amp; Booking Pelanggan Baru
                            </h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                Booking +{{ formatRupiah(affiliateSummary.booking_commission_rate) }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-violet-50 dark:bg-violet-950/60 text-violet-700 dark:text-violet-300 border border-violet-200 dark:border-violet-800">
                                Pasif +{{ formatRupiah(affiliateSummary.monthly_commission_rate) }}/bln
                            </span>
                            <span v-if="affiliateSummary.upline_name" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800">
                                Upline: {{ affiliateSummary.upline_name }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-1 leading-relaxed max-w-2xl">
                            Ajak tetangga, keluarga, atau teman berlangganan internet melalui booking akun Anda. Komisi otomatis masuk ke Dompet Affiliate setelah pemasangan aktif &amp; dapat dicairkan ke rekening Anda setiap tanggal <strong>{{ affiliateSummary.payout_day }}</strong>.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <button
                        type="button"
                        @click="openTutorialModal(null, 'booking')"
                        class="px-3.5 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 dark:hover:bg-emerald-900/70 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-xs font-extrabold inline-flex items-center gap-1.5 transition-colors cursor-pointer"
                        title="Tonton video tutorial cara booking lengkap pelanggan baru"
                    >
                        <svg class="w-4 h-4 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        <span>Tutorial Booking</span>
                    </button>
                    <button
                        v-if="affiliateSummary.is_profile_active"
                        type="button"
                        @click="showAffiliateDownlineModal = true"
                        class="px-4 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white rounded-xl text-xs font-extrabold shadow-md shadow-emerald-600/20 transition-all inline-flex items-center gap-1.5 cursor-pointer"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                        <span>+ Daftarkan Downline Affiliate</span>
                    </button>
                    <Link
                        v-if="affiliateSummary.is_profile_active"
                        href="/affiliate/booking/create"
                        class="px-4 py-2.5 bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white rounded-xl text-xs font-extrabold shadow-md shadow-violet-600/25 transition-all inline-flex items-center gap-1.5"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Booking Pelanggan Baru</span>
                    </Link>
                    <span
                        v-else
                        class="px-3.5 py-2 rounded-xl text-xs font-bold bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800"
                    >
                        Profil Affiliate Ditangguhkan
                    </span>
                    <Link
                        href="/affiliate/dashboard"
                        class="px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold transition-colors inline-flex items-center gap-1.5"
                    >
                        <span>Portal &amp; Tarik Komisi</span>
                        <span>&rarr;</span>
                    </Link>
                </div>
            </div>

            <!-- 4 KPI Cards -->
            <div class="relative z-10 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mt-5">
                <!-- Saldo Dompet Komisi -->
                <div class="p-4 rounded-2xl bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 flex flex-col justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Saldo Dompet Komisi</span>
                    <p class="text-2xl font-black font-mono text-emerald-600 dark:text-emerald-400 my-1 tracking-tight">
                        {{ formatRupiah(affiliateSummary.balance) }}
                    </p>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Total komisi terkumpul: <strong class="text-slate-700 dark:text-slate-200">{{ formatRupiah(affiliateSummary.total_earned) }}</strong>
                    </p>
                </div>

                <!-- Pelanggan Hasil Booking -->
                <div class="p-4 rounded-2xl bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 flex flex-col justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Pelanggan Hasil Booking</span>
                    <div class="flex items-baseline gap-2 my-1">
                        <span class="text-2xl font-black text-slate-900 dark:text-white">{{ affiliateSummary.booked_count }}</span>
                        <span class="text-xs font-bold text-indigo-600 dark:text-indigo-400">({{ affiliateSummary.active_count }} Aktif)</span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        <Link v-if="affiliateSummary.overdue_count > 0" href="/affiliate/dashboard?tab=customers&subtab=overdue" class="text-rose-600 dark:text-rose-400 font-semibold hover:underline">
                            {{ affiliateSummary.overdue_count }} pelanggan menunggak jatuh tempo &rarr;
                        </Link>
                        <template v-else>
                            Terhubung otomatis ke akun referral Anda
                        </template>
                    </p>
                </div>

                <!-- Tim Downline Affiliate -->
                <div class="p-4 rounded-2xl bg-slate-50/90 dark:bg-slate-800/70 border border-violet-200/80 dark:border-violet-800/60 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-violet-700 dark:text-violet-300">Tim Downline Affiliate</span>
                        <Link href="/affiliate/dashboard?tab=downlines" class="text-[10.5px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                            Lihat Tim &rarr;
                        </Link>
                    </div>
                    <div class="flex items-baseline gap-2 my-1">
                        <span class="text-2xl font-black text-slate-900 dark:text-white">{{ affiliateSummary.total_downlines || 0 }}</span>
                        <span class="text-xs font-bold text-emerald-600 dark:text-emerald-400">Mitra (L1: {{ affiliateSummary.downlines_l1_count || 0 }} &bull; L2: {{ affiliateSummary.downlines_l2_count || 0 }})</span>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Pasif L1 +{{ formatRupiah(affiliateSummary.upline_1_rate) }}/plg/bln
                    </p>
                </div>

                <!-- Kode Referral & Share -->
                <div class="p-4 rounded-2xl bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/80 flex flex-col justify-between">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300">Kode Referral Anda</span>
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                @click="copyCredential(affiliateSummary.referral_code, 'aff_code')"
                                class="px-2 py-0.5 rounded-lg bg-amber-100 hover:bg-amber-200 dark:bg-amber-950/70 dark:hover:bg-amber-900/80 text-amber-800 dark:text-amber-200 border border-amber-200 dark:border-amber-800 text-[10px] font-bold transition-colors cursor-pointer"
                            >
                                {{ copiedField === 'aff_code' ? 'Tersalin!' : 'Salin Kode' }}
                            </button>
                            <a
                                v-if="shareAffiliateWhatsappHref"
                                :href="shareAffiliateWhatsappHref"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="px-2 py-0.5 rounded-lg bg-emerald-100 hover:bg-emerald-200 dark:bg-emerald-950/70 dark:hover:bg-emerald-900/80 text-emerald-800 dark:text-emerald-200 border border-emerald-200 dark:border-emerald-800 text-[10px] font-bold transition-colors"
                            >
                                Share WA
                            </a>
                        </div>
                    </div>
                    <p class="font-mono text-lg font-black tracking-wider text-amber-600 dark:text-amber-300 my-1">
                        {{ affiliateSummary.referral_code || '-' }}
                    </p>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Bonus pasif tim: L1 {{ formatRupiah(affiliateSummary.upline_1_rate) }} &bull; L2 {{ formatRupiah(affiliateSummary.upline_2_rate) }}/bln
                    </p>
                </div>
            </div>

            <!-- Tim Downline Affiliate Terbaru -->
            <div v-if="affiliateSummary.recent_downlines && affiliateSummary.recent_downlines.length > 0" class="relative z-10 mt-5 pt-4 border-t border-slate-100 dark:border-slate-800">
                <div class="flex items-center justify-between mb-2.5">
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                        Downline Affiliate Level 1 Terbaru Anda
                    </h4>
                    <Link href="/affiliate/dashboard?tab=downlines" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                        Lihat Jaringan &rarr;
                    </Link>
                </div>
                <div class="flex flex-wrap gap-2">
                    <div
                        v-for="dl in affiliateSummary.recent_downlines"
                        :key="dl.id"
                        class="px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs flex items-center gap-2"
                    >
                        <span class="font-bold text-slate-800 dark:text-slate-100">{{ dl.name }}</span>
                        <span class="font-mono text-[10.5px] text-amber-600 dark:text-amber-300 font-bold">{{ dl.referral_code }}</span>
                        <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 font-bold">{{ dl.active_customers }} plg</span>
                    </div>
                </div>
            </div>

            <!-- Riwayat Booking Terbaru -->
            <div v-if="affiliateSummary.recent_bookings && affiliateSummary.recent_bookings.length > 0" class="relative z-10 mt-5 pt-4 border-t border-slate-100 dark:border-slate-800">
                <div class="flex items-center justify-between mb-3">
                    <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                        Riwayat Booking Terbaru Anda
                    </h4>
                    <Link href="/affiliate/dashboard?tab=customers" class="text-xs font-bold text-indigo-600 dark:text-indigo-400 hover:underline">
                        Lihat Semua &rarr;
                    </Link>
                </div>
                <div class="divide-y divide-slate-100 dark:divide-slate-800 rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-800/40 overflow-hidden">
                    <div
                        v-for="item in affiliateSummary.recent_bookings"
                        :key="item.id"
                        class="px-4 py-3 flex items-center justify-between gap-3 flex-wrap"
                    >
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-slate-900 dark:text-slate-100 truncate">{{ item.name }}</p>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                {{ item.package_name }} &bull; {{ item.date_label }}
                            </p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border uppercase tracking-wide shrink-0" :class="bookingStatusBadge(item.status)">
                            {{ item.status_label }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Technical & Location Detail Grid -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-8">
            <!-- Lokasi Pemasangan -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-6 space-y-3">
                <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
                    <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/></svg>
                    <span>Lokasi & Area</span>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Wilayah / Area</p>
                    <p class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ customer?.area_model?.name || customer?.areaModel?.name || customer?.area || '-' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Alamat Terdaftar</p>
                    <p class="text-xs text-slate-700 dark:text-slate-300 leading-relaxed">{{ customer?.address || '-' }}</p>
                </div>
            </div>

            <!-- Sambungan / ONT -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-6 space-y-3">
                <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
                    <svg class="w-4 h-4 text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z"/></svg>
                    <span>Perangkat Jaringan</span>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Perangkat ONT / Router</p>
                    <p class="text-sm font-bold text-slate-900 dark:text-slate-100">{{ customer?.ont?.merk_type || [customer?.ont?.brand, customer?.ont?.model].filter(Boolean).join(' ') || 'Optical Network Terminal' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Serial Number (SN)</p>
                    <p class="text-xs font-mono font-semibold text-slate-700 dark:text-slate-300">{{ customer?.ont?.serial_number || customer?.ont?.sn || 'Terkonfigurasi Otomatis' }}</p>
                </div>
            </div>

            <!-- Informasi kontak milik pelanggan -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl shadow-xs border border-slate-200/80 dark:border-slate-800 p-6 space-y-3">
                <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-400">
                    <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>
                    <span>Kontak Pelanggan</span>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">No. WhatsApp Pelanggan</p>
                    <p class="text-sm font-bold text-slate-900 dark:text-slate-100 font-mono">{{ customer?.phone ? (String(customer.phone).startsWith('62') ? '0' + String(customer.phone).slice(2) : (String(customer.phone).startsWith('8') ? '0' + customer.phone : customer.phone)) : '-' }}</p>
                </div>
                <div>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Tanggal Mulai Berlangganan</p>
                    <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">{{ formatDate(customer?.activation_date) }}</p>
                </div>
            </div>
        </div>

        <!-- Rekening Transfer Manual & E-Wallet Resmi (Alternatif Selain Payment Gateway) -->
        <CustomerBankTransferCard
            v-if="paymentBanks && paymentBanks.length > 0"
            :banks="paymentBanks"
            :customer-name="customer?.name || ''"
            :customer-code="customer?.customer_code || ''"
            :invoice-number="latestInvoice?.invoice_number || ''"
            :amount="totalUnpaidAmount > 0 ? totalUnpaidAmount : (latestInvoice?.remaining ?? latestInvoice?.amount ?? 0)"
            :unpaid-invoices="unpaidInvoices"
            class="mb-2"
        />

        <!-- Modal Pemutar & Download Video Tutorial Portal Pelanggan -->
        <div v-if="showTutorialModal" class="fixed inset-0 z-[120] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="closeTutorialModal"></div>
            <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10">
                <!-- Header -->
                <div class="px-5 sm:px-6 py-4 bg-gradient-to-r from-indigo-950 via-slate-900 to-emerald-950 text-white flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-sm sm:text-base font-extrabold tracking-tight text-white truncate">
                                {{ currentTutorial.title }}
                            </h3>
                            <p class="text-[11px] sm:text-xs text-slate-300 truncate">
                                {{ currentTutorial.subtitle }}
                            </p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            type="button"
                            @click="switchTutorial('general')"
                            class="hidden sm:inline-flex items-center px-3 py-1.5 rounded-xl text-[11px] font-bold transition-colors cursor-pointer border"
                            :class="activeTutorialKey === 'general' ? 'bg-indigo-500 text-white border-indigo-400' : 'bg-white/10 text-slate-200 border-white/15 hover:bg-white/20'"
                        >
                            1. Portal Umum
                        </button>
                        <button
                            type="button"
                            @click="switchTutorial('booking')"
                            class="hidden sm:inline-flex items-center px-3 py-1.5 rounded-xl text-[11px] font-bold transition-colors cursor-pointer border"
                            :class="activeTutorialKey === 'booking' ? 'bg-violet-600 text-white border-violet-400' : 'bg-white/10 text-slate-200 border-white/15 hover:bg-white/20'"
                        >
                            2. Cara Booking
                        </button>
                        <button
                            type="button"
                            @click="closeTutorialModal"
                            class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                            aria-label="Tutup modal tutorial"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Video Switcher (Mobile) -->
                <div class="sm:hidden px-4 pt-3 bg-slate-50 dark:bg-slate-950 flex gap-2">
                    <button
                        type="button"
                        @click="switchTutorial('general')"
                        class="flex-1 py-2 rounded-xl text-xs font-bold border transition-colors"
                        :class="activeTutorialKey === 'general' ? 'bg-indigo-600 text-white border-indigo-500' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-800'"
                    >
                        1. Portal Umum
                    </button>
                    <button
                        type="button"
                        @click="switchTutorial('booking')"
                        class="flex-1 py-2 rounded-xl text-xs font-bold border transition-colors"
                        :class="activeTutorialKey === 'booking' ? 'bg-violet-600 text-white border-violet-500' : 'bg-white dark:bg-slate-900 text-slate-700 dark:text-slate-200 border-slate-200 dark:border-slate-800'"
                    >
                        2. Cara Booking
                    </button>
                </div>

                <!-- Video Player & Chapters -->
                <div class="p-4 sm:p-5 overflow-y-auto space-y-4 bg-slate-50 dark:bg-slate-950">
                    <div class="rounded-2xl overflow-hidden bg-black shadow-lg border border-slate-200 dark:border-slate-800 aspect-video">
                        <video
                            ref="tutorialVideoRef"
                            :key="currentTutorial.url"
                            :src="currentTutorial.url"
                            controls
                            playsinline
                            preload="metadata"
                            class="w-full h-full object-contain bg-black"
                        >
                            Browser Anda tidak mendukung pemutar video HTML5. Silakan klik tombol Download Video di bawah.
                        </video>
                    </div>

                    <!-- Quick Chapter Navigation -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-3.5">
                        <div class="flex items-center justify-between gap-2 mb-2.5">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                Lompat Cepat ke Bagian Tutorial
                            </span>
                            <span class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400">
                                Klik untuk langsung memutar
                            </span>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="ch in currentTutorial.chapters"
                                :key="ch.time"
                                type="button"
                                @click="seekTutorial(ch.time)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 dark:bg-slate-800 dark:hover:bg-indigo-950 dark:text-slate-200 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 transition-colors cursor-pointer"
                            >
                                <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-900/70 text-indigo-700 dark:text-indigo-300">{{ ch.stamp }}</span>
                                <span>{{ ch.label }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Footer with Download Button -->
                <div class="px-5 sm:px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 shrink-0">
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Video format <strong>MP4 HD (suara narasi Indonesia + teks)</strong> — dapat diputar ulang atau diunduh ke HP Anda.
                    </p>
                    <div class="flex items-center gap-2.5 shrink-0">
                        <button
                            type="button"
                            @click="closeTutorialModal"
                            class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl text-xs font-bold border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                        <a
                            :href="currentTutorial.downloadUrl"
                            :download="currentTutorial.downloadFilename"
                            class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white shadow-sm shadow-emerald-500/25 transition-all cursor-pointer"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                            <span>Download Video (MP4)</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <RegisterAffiliateDownlineModal
            v-if="affiliateSummary"
            :show="showAffiliateDownlineModal"
            :sponsor-name="customer?.name || $page.props.auth?.user?.name || ''"
            :referral-code="affiliateSummary.referral_code || ''"
            :booking-rate="Number(affiliateSummary.booking_commission_rate || 35000)"
            :monthly-rate="Number(affiliateSummary.monthly_commission_rate || 5000)"
            :upline1-rate="Number(affiliateSummary.upline_1_rate || 2000)"
            :upline2-rate="Number(affiliateSummary.upline_2_rate || 1000)"
            @close="showAffiliateDownlineModal = false"
        />
    </CustomerLayout>
</template>
