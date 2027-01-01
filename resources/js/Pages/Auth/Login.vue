<script setup>
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { Dialog, DialogPanel, DialogTitle, DialogDescription } from '@headlessui/vue';
import {
    ArrowRightIcon, ArrowUpRightIcon, BuildingOffice2Icon, CheckIcon,
    CreditCardIcon, EyeIcon, EyeSlashIcon, LockClosedIcon,
    ReceiptPercentIcon, ServerStackIcon, ShieldCheckIcon, SignalIcon,
    SparklesIcon, UserGroupIcon, UserIcon, XMarkIcon,
} from '@heroicons/vue/24/outline';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import axios from 'axios';
import AppLogo from '@/Components/AppLogo.vue';
import CustomerIsolatedBanner from '@/Components/CustomerIsolatedBanner.vue';

const props = defineProps({
    status: String,
    portal: String,
    isolatedCustomer: Object,
    allowResellerRegistration: {
        type: Boolean,
        default: true,
    },
});
const page = usePage();
const brandName = computed(() => page.props.company_name || page.props.app_name || 'VIRUZS');

const portals = computed(() => [
    {
        id: 'staff', label: 'Staf & Tim', icon: BuildingOffice2Icon, tone: 'sky',
        shortDesc: 'Operasional & NOC',
        description: 'Operasional, billing, dan manajemen jaringan.',
        hint: 'Gunakan akun staf yang telah terdaftar di perusahaan.',
    },
    {
        id: 'reseller', label: 'Mitra Biller & Master', icon: CreditCardIcon, tone: 'mint',
        shortDesc: 'Loket, voucher & saldo',
        description: 'Loket pembayaran, voucher hotspot, & distribusi saldo Master.',
        hint: 'Masuk menggunakan akun mitra atau reseller yang telah diverifikasi.',
        registration: props.allowResellerRegistration !== false ? '/register-reseller' : null,
    },
    {
        id: 'affiliate', label: 'Afiliasi & Sales', icon: UserGroupIcon, tone: 'amber',
        shortDesc: 'Booking & komisi',
        description: 'Booking, jaringan afiliasi, dan komisi Anda.',
        hint: 'Semua karyawan dapat menggunakan akun yang sama di portal ini, termasuk jabatan selain sales.',
        registration: '/register-affiliate',
    },
    {
        id: 'customer', label: 'Pelanggan', icon: UserIcon, tone: 'violet',
        shortDesc: 'Paket & tagihan',
        description: 'Paket internet, tagihan, dan layanan Anda.',
        hint: 'Gunakan email yang terdaftar pada akun langganan Anda.',
    },
]);

const highlights = [
    { icon: SignalIcon, title: 'Operasional & NOC', tag: 'Realtime', tone: 'sky' },
    { icon: ServerStackIcon, title: 'Billing & RADIUS', tag: 'Otomatis', tone: 'mint' },
    { icon: UserGroupIcon, title: 'Kemitraan & Loket', tag: 'Terpadu', tone: 'amber' },
    { icon: SparklesIcon, title: 'Layanan Mandiri', tag: '24/7', tone: 'violet' },
];

const selectedPortal = ref(portals.value.find(portal => portal.id === props.portal) || portals.value[0]);
const activeDialog = ref(null);
const emailInput = ref(null);
const billInput = ref(null);
const showPassword = ref(false);
const form = useForm({ email: '', password: '', remember: false });
const showIsolatedModal = ref(false);
const activeIsolationData = computed(() => props.isolatedCustomer || page.props.flash?.isolated_customer);
const flashError = computed(() => page.props.flash?.error || '');

watch(
    activeIsolationData,
    (val) => {
        if (val) {
            activeDialog.value = null;
            showIsolatedModal.value = true;
        }
    },
    { immediate: true }
);

const openLogin = (portal) => {
    selectedPortal.value = portal;
    form.clearErrors();
    showPassword.value = false;
    activeDialog.value = 'login';
};

const closeDialog = () => {
    if (form.processing) return;
    billRequest?.abort();
    activeDialog.value = null;
    form.reset('password');
    showPassword.value = false;
};

const submit = () => {
    form.transform(data => ({
        ...data,
        email: String(data.email || '').trim(),
        portal: selectedPortal.value.id,
    }));
    form.post('/login', {
        onError: () => { activeDialog.value = 'login'; },
        onFinish: () => form.reset('password'),
    });
};

const searchQuery = ref('');
const isSearching = ref(false);
const searchError = ref('');
const billResult = ref(null);
let billRequest = null;

const openCheckBill = () => {
    searchQuery.value = '';
    searchError.value = '';
    billResult.value = null;
    isSearching.value = false;
    activeDialog.value = 'bill';
};

const formatRupiah = value => new Intl.NumberFormat('id-ID', {
    style: 'currency', currency: 'IDR', maximumFractionDigits: 0,
}).format(value || 0);

const handleCheckBill = async () => {
    const q = searchQuery.value.trim();
    searchError.value = '';
    billResult.value = null;
    if (q.length < 4) {
        searchError.value = 'Masukkan ID pelanggan lengkap (mis. CUS-001900) atau nomor WhatsApp lengkap (min. 8 digit).';
        return;
    }
    billRequest?.abort();
    const request = new AbortController();
    billRequest = request;
    isSearching.value = true;
    try {
        const { data } = await axios.get('/public/check-bill', { params: { q }, signal: request.signal });
        if (data.success) billResult.value = data;
        else searchError.value = data.message || 'Data pelanggan tidak ditemukan.';
    } catch (error) {
        if (!axios.isCancel(error)) searchError.value = 'Gagal menghubungi server. Silakan coba kembali.';
    } finally {
        if (billRequest === request) isSearching.value = false;
    }
};

onMounted(() => {
    document.body.classList.add('auth-device-scale');
    document.body.classList.remove('auth-app-scale');
    document.body.style.removeProperty('zoom');
    if (activeIsolationData.value) {
        showIsolatedModal.value = true;
    } else if (typeof window !== 'undefined') {
        const queryPortal = new URLSearchParams(window.location.search).get('portal');
        const matchedPortal = queryPortal ? portals.value.find(portal => portal.id === queryPortal) : null;
        if (matchedPortal) {
            openLogin(matchedPortal);
        }
    }
});

onUnmounted(() => {
    billRequest?.abort();
    document.body.classList.remove('auth-device-scale');
    document.body.style.removeProperty('zoom');
});
</script>

<template>
    <Head title="Selamat Datang — Portal Layanan" />

    <div class="auth-shell">
        <!-- Fresh Daylight Architectural Backdrop -->
        <div class="bg-dots" aria-hidden="true"></div>
        <div class="bg-aura bg-aura-1" aria-hidden="true"></div>
        <div class="bg-aura bg-aura-2" aria-hidden="true"></div>

        <!-- Centered Dual-Surface Executive Showcase -->
        <main class="auth-stage">
            <div class="showcase-frame">
                <!-- Left Wing: Executive Obsidian Showcase -->
                <section class="brand-wing" aria-labelledby="welcome-title">
                    <div class="wing-mesh" aria-hidden="true"></div>
                    <div class="wing-glow" aria-hidden="true"></div>

                    <div class="wing-top">
                        <AppLogo context="login" align="left" white />
                        <span class="wing-status">
                            <span class="live-dot" aria-hidden="true"></span>
                            <span>ONLINE</span>
                        </span>
                    </div>

                    <div class="wing-hero">
                        <span class="hero-kicker">SATU EKOSISTEM TERPADU</span>
                        <h1 id="welcome-title" class="hero-title">
                            Akses lebih mudah.<br />
                            <span class="hero-title-accent">Kendali lebih presisi.</span>
                        </h1>
                        <p class="hero-lead">
                            Kelola jaringan, tagihan otomatis, kemitraan, dan layanan pelanggan dalam satu ruang kerja modern.
                        </p>
                    </div>

                    <!-- Sleek Vertical Telemetry Strip -->
                    <ul class="highlight-list" aria-hidden="true">
                        <li
                            v-for="item in highlights"
                            :key="item.title"
                            class="highlight-row"
                            :class="`tone-${item.tone}`"
                        >
                            <span class="hl-icon"><component :is="item.icon" /></span>
                            <span class="hl-title">{{ item.title }}</span>
                            <span class="hl-tag">{{ item.tag }}</span>
                        </li>
                    </ul>
                </section>

                <!-- Right Wing: Fresh Pearl White Access Workspace -->
                <section class="portal-wing" aria-labelledby="portal-title">
                    <div class="dock-header">
                        <div class="dock-title-group">
                            <span class="dock-eyebrow">PORTAL AKSES</span>
                            <h2 id="portal-title">Selamat datang.</h2>
                            <p class="dock-sub">Pilih portal sesuai peran akun Anda untuk masuk.</p>
                        </div>
                        <span class="dock-shield" title="Koneksi terenkripsi & akses terverifikasi">
                            <ShieldCheckIcon />
                            <span>Aman</span>
                        </span>
                    </div>

                    <p v-if="status" role="status" class="notice notice-success dock-notice">{{ status }}</p>
                    <p v-if="flashError" role="alert" class="notice notice-error dock-notice">{{ flashError }}</p>

                    <!-- Tactile 2x2 Light Executive Portal Matrix -->
                    <div class="portal-matrix">
                        <button
                            v-for="portal in portals"
                            :key="portal.id"
                            type="button"
                            class="portal-tile"
                            :class="`tone-${portal.tone}`"
                            :aria-label="`Masuk sebagai ${portal.label}`"
                            aria-haspopup="dialog"
                            @click="openLogin(portal)"
                        >
                            <span class="portal-tile-top">
                                <span class="portal-icon">
                                    <component :is="portal.icon" />
                                </span>
                                <span class="portal-arrow-wrap">
                                    <ArrowUpRightIcon class="portal-arrow" />
                                </span>
                            </span>
                            <span class="portal-copy">
                                <span class="portal-name">{{ portal.label }}</span>
                                <span class="portal-desc">{{ portal.shortDesc }}</span>
                            </span>
                        </button>
                    </div>

                    <!-- Segmented Quick Public Actions Bar -->
                    <div class="public-section">
                        <span class="public-caption">Tanpa masuk akun</span>
                        <div class="public-bar" role="group" aria-label="Layanan cepat tanpa masuk akun">
                            <button type="button" class="bar-action" aria-haspopup="dialog" @click="openCheckBill">
                                <span class="bar-icon tone-sky"><ReceiptPercentIcon /></span>
                                <span class="bar-label">Cek Tagihan</span>
                                <ArrowRightIcon class="bar-arrow" />
                            </button>
                            <span class="bar-divider" aria-hidden="true"></span>
                            <Link href="/paket-internet" class="bar-action">
                                <span class="bar-icon tone-mint"><SignalIcon /></span>
                                <span class="bar-label">Paket Internet</span>
                                <ArrowRightIcon class="bar-arrow" />
                            </Link>
                        </div>
                    </div>
                </section>
            </div>
        </main>

        <!-- Clean Minimalist Footer -->
        <footer class="auth-footer">
            <span>Copyright {{ new Date().getFullYear() }} &copy; <strong>{{ brandName }}</strong> &mdash; Smart Billing, Smarter Business.</span>
        </footer>
    </div>

    <!-- Login & Check Bill Modal -->
    <Dialog
        v-if="activeDialog"
        :open="true"
        class="access-dialog fixed inset-0 z-[9999]"
        :initial-focus="activeDialog === 'login' ? emailInput : billInput"
        @close="closeDialog"
    >
        <div class="dialog-backdrop" aria-hidden="true"></div>
        <div class="dialog-viewport">
            <DialogPanel class="dialog-panel" :class="activeDialog === 'login' ? `tone-${selectedPortal.tone}` : 'tone-sky'">
                <div class="dialog-top-accent" aria-hidden="true"></div>
                <button type="button" class="close-button" aria-label="Tutup dialog" :disabled="form.processing" @click="closeDialog">
                    <XMarkIcon />
                </button>

                <template v-if="activeDialog === 'login'">
                    <div class="dialog-badge-row">
                        <span class="dialog-icon portal-icon"><component :is="selectedPortal.icon" /></span>
                        <span class="dialog-portal-tag">PORTAL {{ selectedPortal.label.toUpperCase() }}</span>
                    </div>

                    <DialogTitle as="h2" class="dialog-title">Masuk ke akun Anda.</DialogTitle>
                    <DialogDescription class="dialog-description">{{ selectedPortal.description }}</DialogDescription>

                    <p v-if="flashError" class="notice notice-error" role="alert">{{ flashError }}</p>

                    <form class="login-form" @submit.prevent="submit">
                        <div class="field">
                            <label for="login-email">Email</label>
                            <input
                                id="login-email"
                                ref="emailInput"
                                v-model="form.email"
                                type="email"
                                name="email"
                                autocomplete="username"
                                placeholder="nama@perusahaan.com"
                                required
                                :aria-invalid="Boolean(form.errors.email)"
                                :aria-describedby="form.errors.email ? 'email-error' : undefined"
                                :disabled="form.processing"
                            />
                            <p v-if="form.errors.email" id="email-error" class="field-error" role="alert">{{ form.errors.email }}</p>
                        </div>

                        <div class="field">
                            <label for="login-password">Password</label>
                            <div class="password-field">
                                <input
                                    id="login-password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    name="password"
                                    autocomplete="current-password"
                                    placeholder="Masukkan password"
                                    required
                                    :aria-invalid="Boolean(form.errors.password)"
                                    :aria-describedby="form.errors.password ? 'password-error' : undefined"
                                    :disabled="form.processing"
                                />
                                <button
                                    type="button"
                                    :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                                    :aria-pressed="showPassword"
                                    @click="showPassword = !showPassword"
                                >
                                    <component :is="showPassword ? EyeSlashIcon : EyeIcon" />
                                </button>
                            </div>
                            <p v-if="form.errors.password" id="password-error" class="field-error" role="alert">{{ form.errors.password }}</p>
                        </div>

                        <p v-if="form.errors.portal" class="field-error" role="alert">{{ form.errors.portal }}</p>

                        <label class="remember-field">
                            <input v-model="form.remember" type="checkbox" name="remember" :disabled="form.processing" />
                            <span>Ingat saya di perangkat ini</span>
                        </label>

                        <button type="submit" class="primary-button" :disabled="form.processing">
                            <span v-if="form.processing" class="spinner" aria-hidden="true"></span>
                            <span>{{ form.processing ? 'Sedang masuk…' : 'Masuk sekarang' }}</span>
                            <ArrowRightIcon v-if="!form.processing" />
                        </button>
                    </form>

                    <div v-if="selectedPortal.id === 'customer'" class="isolated-alert-prompt">
                        <span class="pulse-dot"></span>
                        <div class="prompt-text">
                            <strong>Layanan internet Anda terputus / diisolir?</strong>
                            <span>Periksa tagihan tertunggak atau lakukan pembayaran cepat.</span>
                        </div>
                        <button type="button" class="prompt-link" @click="openCheckBill">
                            Cek Isolir &rarr;
                        </button>
                    </div>

                    <p class="portal-hint"><LockClosedIcon /><span>{{ selectedPortal.hint }}</span></p>
                    <p v-if="selectedPortal.registration" class="registration-note">
                        Belum menjadi mitra?
                        <Link :href="selectedPortal.registration">Daftar sekarang <ArrowUpRightIcon /></Link>
                    </p>
                    <button type="button" class="back-button" :disabled="form.processing" @click="closeDialog">
                        Kembali ke pilihan portal
                    </button>
                </template>

                <template v-else>
                    <div class="dialog-badge-row">
                        <span class="dialog-icon portal-icon"><ReceiptPercentIcon /></span>
                        <span class="dialog-portal-tag">LAYANAN PELANGGAN</span>
                    </div>

                    <DialogTitle as="h2" class="dialog-title">Cek tagihan Anda.</DialogTitle>
                    <DialogDescription class="dialog-description">Lihat tagihan aktif dan lanjutkan pembayaran tanpa perlu masuk akun.</DialogDescription>

                    <form class="bill-form field" @submit.prevent="handleCheckBill">
                        <label for="bill-query">ID pelanggan atau nomor WhatsApp lengkap</label>
                        <input
                            id="bill-query"
                            ref="billInput"
                            v-model="searchQuery"
                            type="text"
                            autocomplete="off"
                            placeholder="CUS-001900 atau 081234567890"
                            required
                            :disabled="isSearching"
                            :aria-invalid="Boolean(searchError)"
                            :aria-describedby="searchError ? 'bill-error' : undefined"
                        />
                        <button type="submit" class="primary-button" :disabled="isSearching">
                            <span v-if="isSearching" class="spinner" aria-hidden="true"></span>
                            <span>{{ isSearching ? 'Memeriksa…' : 'Periksa tagihan' }}</span>
                            <ArrowRightIcon v-if="!isSearching" />
                        </button>
                    </form>

                    <p v-if="searchError" id="bill-error" class="notice notice-error" role="alert">{{ searchError }}</p>

                    <div v-if="billResult" class="bill-results" aria-live="polite">
                        <div v-if="billResult.is_isolated || billResult.customer?.status === 'suspended'" class="mb-5">
                            <CustomerIsolatedBanner
                                :customer="billResult.customer"
                                :invoices="billResult.invoices"
                                :total-unpaid="billResult.total_unpaid"
                                :banks="billResult.banks"
                                :company-phone="billResult.company_phone"
                                :company-name="billResult.company_name"
                                mode="compact"
                            />
                        </div>

                        <div class="customer-summary">
                            <div class="customer-summary-heading">
                                <strong>{{ billResult.customer.name }}</strong>
                                <span class="service-badge">{{ billResult.customer.status === 'active' ? 'Aktif' : billResult.customer.status }}</span>
                            </div>
                            <span>{{ billResult.customer.customer_code }}</span>
                            <p>{{ billResult.customer.package_name }} <span aria-hidden="true">&middot;</span> {{ billResult.customer.area }}</p>
                        </div>

                        <template v-if="billResult.invoices?.length">
                            <div class="invoice-heading">
                                <span>Belum lunas ({{ billResult.invoices.length }})</span>
                                <strong>{{ formatRupiah(billResult.total_unpaid) }}</strong>
                            </div>
                            <div class="invoice-list">
                                <article v-for="invoice in billResult.invoices" :key="invoice.id || invoice.invoice_number" class="invoice-item">
                                    <div>
                                        <strong>{{ invoice.invoice_number }}</strong>
                                        <p>{{ invoice.period_label || 'Tagihan layanan' }}</p>
                                        <p>Jatuh tempo: {{ invoice.due_date }}</p>
                                        <span class="invoice-status">{{ invoice.status }}</span>
                                    </div>
                                    <div class="invoice-payment">
                                        <strong>{{ formatRupiah(invoice.remaining) }}</strong>
                                        <a v-if="invoice.pay_url || invoice.id" :href="invoice.pay_url || `/payment-gateway/pay/${invoice.id}`">
                                            Bayar <ArrowUpRightIcon />
                                        </a>
                                    </div>
                                </article>
                            </div>
                            <p class="bill-guidance">Bayar melalui kanal resmi perusahaan atau loket mitra terdekat. Periksa rincian sebelum mengonfirmasi pembayaran.</p>
                        </template>

                        <div v-else class="notice notice-success paid-notice">
                            <CheckIcon />
                            <span>Tidak ada tagihan tertunggak. Terima kasih!</span>
                        </div>
                    </div>
                </template>
            </DialogPanel>
        </div>
    </Dialog>

    <!-- Dialog Banner Isolir Modern Saat Pelanggan Terisolir Mau Login -->
    <Dialog
        v-if="showIsolatedModal && activeIsolationData"
        :open="true"
        class="access-dialog isolation-dialog-wrapper fixed inset-0 z-[9999]"
        @close="showIsolatedModal = false"
    >
        <div class="dialog-backdrop" aria-hidden="true"></div>
        <div class="dialog-viewport">
            <div class="w-full max-w-4xl my-4 sm:my-8 px-2 sm:px-4">
                <CustomerIsolatedBanner
                    :customer="activeIsolationData.customer"
                    :invoices="activeIsolationData.invoices"
                    :total-unpaid="activeIsolationData.total_unpaid"
                    :banks="activeIsolationData.banks"
                    :company-phone="activeIsolationData.company_phone"
                    :company-name="activeIsolationData.company_name"
                    mode="full"
                    :can-continue-to-dashboard="Boolean(activeIsolationData.user_id)"
                    :show-close-button="true"
                    @close="showIsolatedModal = false"
                />
            </div>
        </div>
    </Dialog>
</template>

<style scoped>
/* ── Luminous Pearl & Executive Obsidian Shell ──────────────── */
.auth-shell {
    --ink: #0f172a;
    --ink-soft: #475569;
    --ink-muted: #64748b;
    --canvas: #eef3f9;
    --hairline: rgba(15, 23, 42, 0.08);
    min-height: 100svh;
    display: flex;
    flex-direction: column;
    position: relative;
    z-index: 0;
    isolation: isolate;
    overflow: hidden;
    color: var(--ink);
    background: linear-gradient(145deg, #f6f9fd 0%, #edf3fa 52%, #e8f1f8 100%);
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, sans-serif;
    -webkit-font-smoothing: antialiased;
}

/* Fresh Daylight Architectural Dots + Soft Pastel Auras */
.bg-dots {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image: radial-gradient(rgba(15, 23, 42, 0.085) 1px, transparent 1px);
    background-size: 26px 26px;
    mask-image: radial-gradient(ellipse 85% 75% at 50% 45%, #000 35%, transparent 100%);
    -webkit-mask-image: radial-gradient(ellipse 85% 75% at 50% 45%, #000 35%, transparent 100%);
}
.bg-aura {
    position: absolute;
    border-radius: 9999px;
    pointer-events: none;
    filter: blur(95px);
}
.bg-aura-1 {
    width: 540px;
    height: 440px;
    top: -150px;
    left: -120px;
    background: radial-gradient(circle, rgba(56, 189, 248, 0.24), rgba(16, 185, 129, 0.12) 55%, transparent 75%);
}
.bg-aura-2 {
    width: 520px;
    height: 440px;
    bottom: -160px;
    right: -120px;
    background: radial-gradient(circle, rgba(16, 185, 129, 0.2), rgba(99, 102, 241, 0.12) 55%, transparent 75%);
}

/* Centered Showcase Stage */
.auth-stage {
    flex: 1;
    width: 100%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 28px 24px 12px;
    position: relative;
    z-index: 2;
}

/* Unified Dual-Surface Architectural Chassis */
.showcase-frame {
    width: min(948px, 100%);
    display: grid;
    grid-template-columns: 404px minmax(0, 1fr);
    padding: 10px;
    gap: 10px;
    border-radius: 28px;
    background: rgba(255, 255, 255, 0.86);
    border: 1px solid rgba(255, 255, 255, 0.95);
    box-shadow:
        0 28px 70px rgba(15, 23, 42, 0.1),
        0 6px 20px rgba(15, 23, 42, 0.05),
        0 0 0 1px rgba(15, 23, 42, 0.05);
    backdrop-filter: blur(18px);
    -webkit-backdrop-filter: blur(18px);
}

/* ── Left Wing: Executive Obsidian Showcase ─────────────────── */
.brand-wing {
    position: relative;
    border-radius: 20px;
    padding: 26px 26px 22px;
    background: linear-gradient(155deg, #0d1626 0%, #090f1b 55%, #070b14 100%);
    color: #f8fafc;
    overflow: hidden;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 24px;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
}
.wing-mesh {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image:
        linear-gradient(to right, rgba(148, 163, 184, 0.055) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(148, 163, 184, 0.055) 1px, transparent 1px);
    background-size: 36px 36px;
    mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.85) 0%, transparent 90%);
    -webkit-mask-image: linear-gradient(180deg, rgba(0, 0, 0, 0.85) 0%, transparent 90%);
}
.wing-glow {
    position: absolute;
    width: 300px;
    height: 300px;
    top: -110px;
    right: -90px;
    border-radius: 50%;
    background: radial-gradient(circle, rgba(20, 184, 166, 0.28), rgba(56, 189, 248, 0.12) 48%, transparent 72%);
    filter: blur(42px);
    pointer-events: none;
}

.wing-top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
}
.wing-status {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 4px 10px;
    border-radius: 9999px;
    background: rgba(16, 185, 129, 0.14);
    border: 1px solid rgba(52, 211, 153, 0.28);
    color: #6ee7b7;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.14em;
    flex-shrink: 0;
}
.live-dot {
    width: 6px;
    height: 6px;
    border-radius: 9999px;
    background: #34d399;
    box-shadow: 0 0 8px rgba(52, 211, 153, 0.9);
    animation: live-pulse 2.2s ease-in-out infinite;
}

.wing-hero {
    position: relative;
    z-index: 1;
}
.hero-kicker {
    display: inline-block;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.18em;
    color: #5eead4;
}
.hero-title {
    margin: 9px 0 10px;
    font-size: 27px;
    line-height: 1.18;
    letter-spacing: -0.035em;
    font-weight: 700;
    color: #ffffff;
}
.hero-title-accent {
    background: linear-gradient(95deg, #a5f3fc 0%, #5eead4 55%, #34d399 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}
.hero-lead {
    margin: 0;
    font-size: 12px;
    line-height: 1.65;
    color: #94a3b8;
}

/* Sleek Vertical Telemetry Strip */
.highlight-list {
    position: relative;
    z-index: 1;
    list-style: none;
    margin: 0;
    padding: 6px 12px;
    border-radius: 14px;
    background: rgba(255, 255, 255, 0.04);
    border: 1px solid rgba(148, 163, 184, 0.14);
}
.highlight-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 2px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.1);
}
.highlight-row:last-child {
    border-bottom: none;
}
.hl-icon {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--dark-tint);
    color: var(--dark-accent);
}
.hl-icon svg {
    width: 13px;
    height: 13px;
    stroke-width: 1.85;
}
.hl-title {
    flex: 1;
    font-size: 11.5px;
    font-weight: 550;
    color: #e2e8f0;
}
.hl-tag {
    font-size: 9.5px;
    font-weight: 600;
    color: #94a3b8;
    padding: 2px 7px;
    border-radius: 6px;
    background: rgba(15, 23, 42, 0.65);
    border: 1px solid rgba(148, 163, 184, 0.14);
}

/* ── Tone Tokens (Light Surface + Dark Surface) ─────────────── */
.tone-sky {
    --portal-accent: #0284c7;
    --portal-tint: #e0f2fe;
    --portal-edge: #7dd3fc;
    --portal-glow: rgba(2, 132, 199, 0.12);
    --dark-accent: #7dd3fc;
    --dark-tint: rgba(56, 189, 248, 0.14);
}
.tone-mint {
    --portal-accent: #059669;
    --portal-tint: #d1fae5;
    --portal-edge: #6ee7b7;
    --portal-glow: rgba(5, 150, 105, 0.12);
    --dark-accent: #6ee7b7;
    --dark-tint: rgba(16, 185, 129, 0.14);
}
.tone-amber {
    --portal-accent: #d97706;
    --portal-tint: #fef3c7;
    --portal-edge: #fcd34d;
    --portal-glow: rgba(217, 119, 6, 0.12);
    --dark-accent: #fcd34d;
    --dark-tint: rgba(245, 158, 11, 0.14);
}
.tone-violet {
    --portal-accent: #7c3aed;
    --portal-tint: #ede9fe;
    --portal-edge: #c4b5fd;
    --portal-glow: rgba(124, 58, 237, 0.12);
    --dark-accent: #c4b5fd;
    --dark-tint: rgba(139, 92, 246, 0.15);
}

/* ── Right Wing: Fresh Pearl White Workspace ────────────────── */
.portal-wing {
    padding: 24px 24px 20px;
    border-radius: 20px;
    background: #ffffff;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
}
.dock-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 18px;
}
.dock-title-group {
    min-width: 0;
}
.dock-eyebrow {
    display: inline-block;
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.16em;
    color: #0d9488;
}
.dock-header h2 {
    margin: 4px 0 3px;
    font-size: 22px;
    font-weight: 750;
    letter-spacing: -0.03em;
    color: #0f172a;
    line-height: 1.2;
}
.dock-sub {
    margin: 0;
    font-size: 12px;
    color: #64748b;
}
.dock-shield {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 5px 10px;
    border-radius: 9999px;
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    color: #047857;
    font-size: 10px;
    font-weight: 650;
    flex-shrink: 0;
    margin-top: 2px;
}
.dock-shield svg {
    width: 13px;
    height: 13px;
}
.dock-notice {
    margin-top: 0;
    margin-bottom: 14px;
}

/* Tactile 2x2 Portal Matrix */
.portal-matrix {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.portal-tile {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 14px;
    width: 100%;
    padding: 15px;
    text-align: left;
    border-radius: 15px;
    background: #f8fafc;
    border: 1px solid rgba(15, 23, 42, 0.08);
    cursor: pointer;
    transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
}
.portal-tile:hover {
    background: #ffffff;
    border-color: var(--portal-edge);
    transform: translateY(-2px);
    box-shadow: 0 12px 26px var(--portal-glow), 0 2px 6px rgba(15, 23, 42, 0.04);
}
.portal-tile-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.portal-icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--portal-tint);
    color: var(--portal-accent);
    transition: transform 0.18s ease;
}
.portal-tile:hover .portal-icon {
    transform: scale(1.06);
}
.portal-icon svg {
    width: 19px;
    height: 19px;
    stroke-width: 1.8;
}
.portal-arrow-wrap {
    width: 26px;
    height: 26px;
    border-radius: 8px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    color: #94a3b8;
    background: rgba(15, 23, 42, 0.03);
    transition: background 0.18s ease, color 0.18s ease, transform 0.18s ease;
}
.portal-arrow {
    width: 13px;
    height: 13px;
}
.portal-tile:hover .portal-arrow-wrap {
    background: var(--portal-tint);
    color: var(--portal-accent);
    transform: translate(1px, -1px);
}
.portal-copy {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.portal-name {
    font-size: 13px;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.25;
}
.portal-desc {
    font-size: 11px;
    color: #64748b;
    line-height: 1.35;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Segmented Quick Public Actions */
.public-section {
    margin-top: 18px;
    padding-top: 15px;
    border-top: 1px solid var(--hairline);
}
.public-caption {
    display: block;
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: #94a3b8;
    margin-bottom: 8px;
}
.public-bar {
    padding: 4px;
    border-radius: 13px;
    background: #f1f5f9;
    border: 1px solid rgba(15, 23, 42, 0.06);
    display: flex;
    align-items: center;
}
.bar-action {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 9px 10px;
    border-radius: 9px;
    color: #334155;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
}
.bar-action:hover {
    background: #ffffff;
    color: #0f172a;
    box-shadow: 0 2px 8px rgba(15, 23, 42, 0.07);
}
.bar-icon {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--portal-tint);
    color: var(--portal-accent);
}
.bar-icon svg {
    width: 14px;
    height: 14px;
}
.bar-label {
    font-size: 11.5px;
    font-weight: 650;
    white-space: nowrap;
}
.bar-arrow {
    width: 13px;
    height: 13px;
    color: #94a3b8;
    flex-shrink: 0;
    transition: transform 0.18s ease, color 0.18s ease;
}
.bar-action:hover .bar-arrow {
    color: #0f172a;
    transform: translateX(2px);
}
.bar-divider {
    width: 1px;
    height: 22px;
    background: rgba(15, 23, 42, 0.09);
    flex-shrink: 0;
}

/* Footer */
.auth-footer {
    width: 100%;
    padding: 12px 24px 20px;
    position: relative;
    z-index: 2;
    text-align: center;
    font-size: 11px;
    color: #64748b;
}
.auth-footer strong {
    color: #0f172a;
    font-weight: 700;
}

/* Focus Accessibility */
.auth-shell :is(button, a):focus-visible,
.dialog-viewport :is(button, a):focus-visible {
    outline: 2px solid #0ea5e9;
    outline-offset: 3px;
}

/* ── Crisp Pearl Executive Modal Dialog ─────────────────────── */
.dialog-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9998;
    background: rgba(15, 23, 42, 0.56);
    backdrop-filter: blur(10px);
    -webkit-backdrop-filter: blur(10px);
}
.dialog-viewport {
    position: fixed;
    inset: 0;
    z-index: 9999;
    overflow-y: auto;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 24px 16px;
    color: #0f172a;
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, sans-serif;
    color-scheme: light;
    -webkit-font-smoothing: antialiased;
}
.dialog-panel {
    width: 100%;
    max-width: 432px;
    margin: auto;
    flex-shrink: 0;
    position: relative;
    z-index: 1;
    overflow: hidden;
    background: #ffffff;
    border: 1px solid rgba(15, 23, 42, 0.08);
    border-radius: 22px;
    padding: 26px 26px 22px;
    box-shadow: 0 32px 90px rgba(15, 23, 42, 0.28);
    animation: dialog-enter 0.2s ease-out;
}
.dialog-top-accent {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3.5px;
    background: linear-gradient(90deg, transparent, var(--portal-accent), transparent);
}
.close-button {
    position: absolute;
    top: 16px;
    right: 16px;
    border-radius: 9px;
    padding: 7px;
    color: #64748b;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.close-button:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.close-button svg {
    width: 19px;
    height: 19px;
}
.dialog-badge-row {
    display: flex;
    align-items: center;
    gap: 11px;
    margin-bottom: 14px;
}
.dialog-icon {
    width: 38px;
    height: 38px;
    border-radius: 11px;
}
.dialog-portal-tag {
    font-size: 9.5px;
    font-weight: 750;
    letter-spacing: 0.15em;
    color: var(--portal-accent);
}
.dialog-panel .dialog-title {
    color: #0f172a;
    font-size: 22px;
    font-weight: 750;
    line-height: 1.25;
    letter-spacing: -0.03em;
    margin: 0 0 5px;
}
.dialog-description {
    color: #64748b;
    font-size: 12.5px;
    line-height: 1.6;
    margin: 0;
}

/* Form Controls */
.login-form {
    margin-top: 20px;
    display: grid;
    gap: 15px;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.field > label {
    color: #334155;
    font-size: 12px;
    font-weight: 650;
}
.field input {
    width: 100%;
    min-height: 44px;
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    border-radius: 11px;
    padding: 10px 13px;
    font-size: 13px;
    color: #0f172a;
    box-shadow: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease, background 0.15s ease;
}
.field input::placeholder {
    color: #94a3b8;
}
.field input:focus {
    outline: none;
    background: #ffffff;
    border-color: var(--portal-accent);
    box-shadow: 0 0 0 3px var(--portal-glow);
}
.field input[aria-invalid="true"] {
    border-color: #e11d48;
}
.password-field {
    position: relative;
}
.password-field input {
    padding-right: 46px;
}
.password-field > button {
    position: absolute;
    right: 6px;
    top: 5px;
    padding: 7px;
    border-radius: 7px;
    color: #64748b;
    cursor: pointer;
    transition: color 0.15s ease, background 0.15s ease;
}
.password-field > button:hover {
    color: #0f172a;
    background: #e2e8f0;
}
.password-field svg {
    width: 18px;
    height: 18px;
}
.field-error {
    color: #e11d48;
    font-size: 11px;
    line-height: 1.5;
    margin: 0;
}
.remember-field {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #475569;
    font-size: 12px;
    cursor: pointer;
}
.remember-field input {
    width: 16px;
    height: 16px;
    background-color: #ffffff;
    border-color: #cbd5e1;
    border-radius: 4px;
    color: #0f172a;
    accent-color: #0f172a;
    cursor: pointer;
}
.primary-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    width: 100%;
    min-height: 45px;
    padding: 12px 16px;
    border: 1px solid #0f172a;
    border-radius: 11px;
    background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
    color: #ffffff;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.18s ease, transform 0.15s ease, box-shadow 0.18s ease;
}
.primary-button:hover:not(:disabled) {
    background: #020617;
    box-shadow: 0 10px 24px rgba(15, 23, 42, 0.22);
    transform: translateY(-1px);
}
.primary-button svg {
    width: 16px;
    height: 16px;
}
.dialog-viewport button:disabled {
    opacity: 0.6;
    cursor: wait;
}

.portal-hint {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    color: #64748b;
    font-size: 11px;
    line-height: 1.6;
    margin: 16px 0 0;
}
.portal-hint svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    margin-top: 2px;
    color: #94a3b8;
}
.registration-note {
    text-align: center;
    font-size: 11.5px;
    color: #64748b;
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid #e2e8f0;
}
.registration-note a {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    color: var(--portal-accent);
    font-weight: 700;
}
.registration-note svg {
    width: 13px;
    height: 13px;
}
.back-button {
    display: block;
    margin: 14px auto 0;
    color: #64748b;
    font-size: 11.5px;
    font-weight: 500;
    padding: 6px 10px;
    border-radius: 7px;
    cursor: pointer;
    transition: color 0.15s ease, background 0.15s ease;
}
.back-button:hover {
    color: #0f172a;
    background: #f1f5f9;
}

/* Check Bill Section */
.bill-form {
    margin-top: 18px;
}
.bill-form .primary-button {
    margin-top: 4px;
}
.notice {
    padding: 10px 13px;
    border-radius: 11px;
    font-size: 11.5px;
    line-height: 1.55;
    margin-top: 14px;
    overflow-wrap: anywhere;
}
.notice-success {
    background: #ecfdf5;
    color: #065f46;
    border: 1px solid #a7f3d0;
}
.notice-error {
    background: #fff1f2;
    color: #be123c;
    border: 1px solid #fecdd3;
}
.bill-results {
    margin-top: 18px;
    font-size: 12px;
}
.customer-summary {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 14px;
    border-radius: 12px;
}
.customer-summary-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    margin-bottom: 5px;
}
.customer-summary-heading strong {
    color: #0f172a;
    overflow-wrap: anywhere;
}
.customer-summary > span {
    color: #0284c7;
    font-size: 11px;
    font-weight: 600;
    font-family: ui-monospace, SFMono-Regular, monospace;
}
.customer-summary p {
    color: #64748b;
    line-height: 1.55;
    margin-top: 5px;
    font-size: 11px;
}
.service-badge {
    color: #0369a1;
    background: #e0f2fe;
    border: 1px solid #bae6fd;
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 700;
    flex-shrink: 0;
}
.invoice-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin: 16px 0 9px;
    font-size: 11.5px;
    color: #475569;
}
.invoice-heading strong {
    color: #b45309;
}
.invoice-list {
    display: grid;
    gap: 9px;
}
.invoice-item {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 12px 13px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    border-radius: 11px;
}
.invoice-item > div:first-child {
    min-width: 0;
}
.invoice-item strong {
    font-size: 11.5px;
    color: #0f172a;
    overflow-wrap: anywhere;
}
.invoice-item p {
    color: #64748b;
    font-size: 10.5px;
    line-height: 1.5;
    margin-top: 3px;
}
.invoice-status {
    font-size: 9px;
    color: #b45309;
    text-transform: uppercase;
    font-weight: 700;
    display: block;
    margin-top: 4px;
}
.invoice-payment {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 8px;
    flex-shrink: 0;
}
.invoice-payment a {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 10px;
    border-radius: 7px;
    background: #0f172a;
    color: #ffffff;
    font-size: 10.5px;
    font-weight: 700;
}
.invoice-payment svg {
    width: 12px;
    height: 12px;
}
.bill-guidance {
    font-size: 10.5px;
    line-height: 1.65;
    color: #64748b;
    margin: 12px 0 0;
}
.paid-notice {
    display: flex;
    align-items: center;
    gap: 10px;
}
.paid-notice svg {
    width: 20px;
    height: 20px;
    flex-shrink: 0;
}

/* Customer Isolated Alert Prompt inside Customer Login Modal */
.isolated-alert-prompt {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 11px 13px;
    margin: 14px 0 2px;
    background: #fff1f2;
    border: 1px solid #fecdd3;
    border-radius: 12px;
}
.isolated-alert-prompt .pulse-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #f43f5e;
    flex-shrink: 0;
    box-shadow: 0 0 8px rgba(244, 63, 94, 0.65);
    animation: live-pulse 2s infinite;
}
.isolated-alert-prompt .prompt-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.isolated-alert-prompt .prompt-text strong {
    font-size: 11px;
    color: #9f1239;
    font-weight: 700;
}
.isolated-alert-prompt .prompt-text span {
    font-size: 10px;
    color: #be123c;
}
.isolated-alert-prompt .prompt-link {
    font-size: 11px;
    font-weight: 700;
    color: #ffffff;
    background: #e11d48;
    border: 1px solid #be123c;
    padding: 6px 10px;
    border-radius: 8px;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.18s ease, transform 0.18s ease;
}
.isolated-alert-prompt .prompt-link:hover {
    background: #be123c;
    transform: translateX(2px);
}
.isolation-dialog-wrapper .dialog-viewport {
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 1rem;
    overflow-y: auto;
}

.spinner {
    width: 15px;
    height: 15px;
    border: 2px solid rgba(255, 255, 255, 0.3);
    border-top-color: #ffffff;
    border-radius: 50%;
    animation: spin 0.7s linear infinite;
}

@keyframes spin {
    to { transform: rotate(360deg); }
}
@keyframes live-pulse {
    0%, 100% { opacity: 1; transform: scale(1); }
    50% { opacity: 0.45; transform: scale(0.85); }
}
@keyframes dialog-enter {
    from { opacity: 0; transform: translateY(8px) scale(0.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

/* ── Responsive Breakpoints ─────────────────────────────────── */
@media (max-width: 900px) {
    .showcase-frame {
        grid-template-columns: 1fr;
        max-width: 500px;
        gap: 8px;
        padding: 8px;
    }
    .brand-wing {
        padding: 20px 20px 18px;
        gap: 16px;
    }
    .hero-title {
        font-size: 23px;
        margin: 6px 0 8px;
    }
    .highlight-list {
        display: none;
    }
    .portal-wing {
        padding: 18px 18px 16px;
    }
}
@media (max-width: 480px) {
    .auth-stage {
        padding: 16px 14px 8px;
    }
    .showcase-frame {
        border-radius: 22px;
    }
    .brand-wing,
    .portal-wing {
        border-radius: 16px;
    }
    .dock-header h2 {
        font-size: 19px;
    }
    .portal-tile {
        padding: 12px;
        gap: 11px;
    }
    .portal-icon {
        width: 34px;
        height: 34px;
    }
    .portal-name {
        font-size: 12px;
    }
    .bar-action {
        padding: 8px 6px;
        gap: 6px;
    }
    .bar-label {
        font-size: 10.5px;
    }
    .dialog-panel {
        padding: 22px 18px 18px;
        border-radius: 18px;
    }
}
@media (max-width: 360px) {
    .portal-matrix {
        grid-template-columns: 1fr;
    }
    .public-bar {
        flex-direction: column;
    }
    .bar-divider {
        width: 100%;
        height: 1px;
    }
    .bar-action {
        width: 100%;
    }
}
@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation-duration: 0.01ms !important;
        transition-duration: 0.01ms !important;
    }
}
</style>
