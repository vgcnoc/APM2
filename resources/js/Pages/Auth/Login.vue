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

const pillars = [
    { icon: SignalIcon, title: 'Operasional & NOC', desc: 'Monitoring jaringan terorganisasi', tone: 'sky' },
    { icon: ServerStackIcon, title: 'Billing & RADIUS', desc: 'Tagihan & autentikasi otomatis', tone: 'mint' },
    { icon: UserGroupIcon, title: 'Kemitraan', desc: 'Loket biller, voucher, & afiliasi', tone: 'amber' },
    { icon: SparklesIcon, title: 'Layanan Mandiri', desc: 'Akses cepat & transparan', tone: 'violet' },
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
        <!-- Architectural Background Layers -->
        <div class="bg-grid" aria-hidden="true"></div>
        <div class="bg-glow bg-glow-1" aria-hidden="true"></div>
        <div class="bg-glow bg-glow-2" aria-hidden="true"></div>

        <!-- Top Navigation Bar -->
        <header class="auth-header">
            <AppLogo context="login" align="left" white />
            <div class="header-pill">
                <span class="live-dot" aria-hidden="true"></span>
                <span>PORTAL TERPADU</span>
            </div>
        </header>

        <!-- Main Split Architecture -->
        <main class="auth-main">
            <!-- Left Editorial Hero -->
            <section class="hero-section" aria-labelledby="welcome-title">
                <div class="hero-kicker">
                    <span class="kicker-rule" aria-hidden="true"></span>
                    <span>SATU PLATFORM &middot; LEBIH TERHUBUNG</span>
                </div>

                <h1 id="welcome-title" class="hero-title">
                    Akses lebih mudah.<br />
                    <span class="hero-title-accent">Kendali lebih presisi.</span>
                </h1>

                <p class="hero-lead">
                    Kelola operasional jaringan, tagihan otomatis, kemitraan, dan layanan pelanggan dalam satu ruang kerja yang cepat dan sederhana.
                </p>

                <!-- Unique Minimalist Bento Architecture -->
                <div class="ecosystem-card" aria-hidden="true">
                    <div class="ecosystem-top">
                        <span class="eco-label">EKOSISTEM LAYANAN</span>
                        <span class="eco-badge">
                            <span class="eco-badge-dot"></span>
                            Aktif &amp; Terintegrasi
                        </span>
                    </div>
                    <div class="pillar-grid">
                        <div
                            v-for="item in pillars"
                            :key="item.title"
                            class="pillar-tile"
                            :class="`tone-${item.tone}`"
                        >
                            <span class="pillar-icon">
                                <component :is="item.icon" />
                            </span>
                            <div class="pillar-copy">
                                <strong>{{ item.title }}</strong>
                                <span>{{ item.desc }}</span>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Right Compact Executive Access Dock -->
            <section class="access-dock" aria-labelledby="portal-title">
                <div class="dock-rim" aria-hidden="true"></div>

                <div class="dock-header">
                    <div class="dock-title-group">
                        <span class="dock-eyebrow">AKSES PORTAL</span>
                        <h2 id="portal-title">Selamat datang.</h2>
                    </div>
                    <span class="dock-shield" title="Akses terenkripsi & terverifikasi sesuai peran akun Anda">
                        <ShieldCheckIcon />
                        <span>Aman</span>
                    </span>
                </div>

                <p v-if="status" role="status" class="notice notice-success dock-notice">{{ status }}</p>
                <p v-if="flashError" role="alert" class="notice notice-error dock-notice">{{ flashError }}</p>

                <!-- Sleek 2x2 Compact Portal Matrix -->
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
                        <span class="portal-tile-glow" aria-hidden="true"></span>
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

                <!-- Ultra-Compact Inline Public Utility Bar -->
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
            </section>
        </main>

        <!-- Minimalist Footer -->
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
/* ── Obsidian Fiber Executive Shell ─────────────────────────── */
.auth-shell {
    --ink: #f4f7fb;
    --ink-soft: #94a3b8;
    --ink-muted: #64748b;
    --surface: #070b12;
    --card: rgba(15, 22, 34, 0.78);
    --hairline: rgba(148, 163, 184, 0.14);
    --hairline-strong: rgba(148, 163, 184, 0.24);
    min-height: 100svh;
    display: flex;
    flex-direction: column;
    position: relative;
    z-index: 0;
    isolation: isolate;
    overflow: hidden;
    color: var(--ink);
    background: var(--surface);
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, sans-serif;
    -webkit-font-smoothing: antialiased;
}

/* Subtle Architectural Fiber Grid + Soft Ambient Glows */
.bg-grid {
    position: absolute;
    inset: 0;
    pointer-events: none;
    background-image:
        linear-gradient(to right, rgba(148, 163, 184, 0.045) 1px, transparent 1px),
        linear-gradient(to bottom, rgba(148, 163, 184, 0.045) 1px, transparent 1px);
    background-size: 56px 56px;
    mask-image: radial-gradient(ellipse 80% 70% at 35% 40%, #000 30%, transparent 100%);
    -webkit-mask-image: radial-gradient(ellipse 80% 70% at 35% 40%, #000 30%, transparent 100%);
}
.bg-glow {
    position: absolute;
    border-radius: 9999px;
    pointer-events: none;
    filter: blur(110px);
}
.bg-glow-1 {
    width: 520px;
    height: 420px;
    top: -120px;
    left: -100px;
    background: radial-gradient(circle, rgba(20, 184, 166, 0.16), rgba(56, 189, 248, 0.06) 55%, transparent 75%);
}
.bg-glow-2 {
    width: 480px;
    height: 420px;
    bottom: -140px;
    right: -100px;
    background: radial-gradient(circle, rgba(99, 102, 241, 0.14), rgba(14, 165, 233, 0.05) 55%, transparent 75%);
}

/* Header & Footer */
.auth-header,
.auth-footer {
    width: min(1240px, 100%);
    margin: 0 auto;
    padding: 26px 44px;
    position: relative;
    z-index: 2;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.header-pill {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 6px 13px;
    border-radius: 9999px;
    background: rgba(15, 23, 42, 0.72);
    border: 1px solid var(--hairline);
    color: #cbd5e1;
    font-size: 10px;
    font-weight: 600;
    letter-spacing: 0.16em;
    backdrop-filter: blur(10px);
}
.live-dot {
    width: 7px;
    height: 7px;
    border-radius: 9999px;
    background: #34d399;
    box-shadow: 0 0 10px rgba(52, 211, 153, 0.75);
    animation: live-pulse 2.4s ease-in-out infinite;
}

/* Main Split Grid */
.auth-main {
    width: min(1220px, 100%);
    margin: auto;
    padding: 12px 44px 28px;
    position: relative;
    z-index: 2;
    display: grid;
    grid-template-columns: minmax(0, 1fr) 412px;
    align-items: center;
    gap: 64px;
}

/* Left Editorial Hero */
.hero-kicker {
    display: inline-flex;
    align-items: center;
    gap: 10px;
    font-size: 9.5px;
    font-weight: 650;
    letter-spacing: 0.16em;
    color: #5eead4;
}
.kicker-rule {
    width: 22px;
    height: 1.5px;
    background: linear-gradient(90deg, #2dd4bf, rgba(45, 212, 191, 0.15));
    border-radius: 2px;
}
.hero-title {
    margin: 12px 0 11px;
    font-size: clamp(26px, 2.5vw, 35px);
    line-height: 1.16;
    letter-spacing: -0.035em;
    font-weight: 700;
    color: #f8fafc;
}
.hero-title-accent {
    background: linear-gradient(100deg, #e2e8f0 0%, #7dd3fc 52%, #5eead4 100%);
    -webkit-background-clip: text;
    background-clip: text;
    color: transparent;
}
.hero-lead {
    margin: 0;
    max-width: 430px;
    font-size: 12.5px;
    line-height: 1.65;
    color: var(--ink-soft);
}

/* Minimalist Ecosystem Bento Card */
.ecosystem-card {
    margin-top: 22px;
    max-width: 472px;
    padding: 14px;
    border-radius: 18px;
    background: linear-gradient(160deg, rgba(15, 23, 42, 0.72), rgba(9, 14, 24, 0.85));
    border: 1px solid var(--hairline);
    box-shadow: 0 18px 44px rgba(0, 0, 0, 0.28), inset 0 1px 0 rgba(255, 255, 255, 0.04);
    backdrop-filter: blur(12px);
}
.ecosystem-top {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    padding-bottom: 13px;
    margin-bottom: 14px;
    border-bottom: 1px solid rgba(148, 163, 184, 0.1);
}
.eco-label {
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: 0.16em;
    color: #64748b;
}
.eco-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border-radius: 9999px;
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(52, 211, 153, 0.22);
    color: #6ee7b7;
    font-size: 10px;
    font-weight: 600;
}
.eco-badge-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: #34d399;
}
.pillar-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px;
}
.pillar-tile {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    padding: 12px;
    border-radius: 13px;
    background: rgba(7, 11, 18, 0.62);
    border: 1px solid rgba(148, 163, 184, 0.1);
    transition: border-color 0.2s ease, background 0.2s ease;
}
.pillar-tile:hover {
    border-color: var(--portal-edge);
    background: rgba(15, 23, 42, 0.85);
}
.pillar-icon {
    width: 32px;
    height: 32px;
    border-radius: 9px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--portal-tint);
    border: 1px solid var(--portal-edge);
    color: var(--portal-accent);
}
.pillar-icon svg {
    width: 16px;
    height: 16px;
    stroke-width: 1.75;
}
.pillar-copy {
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 0;
}
.pillar-copy strong {
    font-size: 12px;
    font-weight: 650;
    color: #e2e8f0;
    line-height: 1.3;
}
.pillar-copy span {
    font-size: 10.5px;
    color: #7c8ea6;
    line-height: 1.45;
}

/* Tone Tokens */
.tone-sky    { --portal-accent: #7dd3fc; --portal-tint: rgba(56, 189, 248, 0.11); --portal-edge: rgba(125, 211, 252, 0.26); }
.tone-mint   { --portal-accent: #6ee7b7; --portal-tint: rgba(16, 185, 129, 0.11); --portal-edge: rgba(110, 231, 183, 0.26); }
.tone-amber  { --portal-accent: #fcd34d; --portal-tint: rgba(245, 158, 11, 0.11); --portal-edge: rgba(252, 211, 77, 0.26); }
.tone-violet { --portal-accent: #c4b5fd; --portal-tint: rgba(139, 92, 246, 0.12); --portal-edge: rgba(196, 181, 253, 0.28); }

/* Right Compact Executive Access Dock */
.access-dock {
    position: relative;
    border-radius: 22px;
    padding: 20px;
    background: linear-gradient(160deg, rgba(15, 23, 37, 0.92), rgba(9, 14, 24, 0.96));
    border: 1px solid var(--hairline);
    box-shadow: 0 26px 70px rgba(0, 0, 0, 0.45), inset 0 1px 0 rgba(255, 255, 255, 0.06);
    backdrop-filter: blur(18px);
    overflow: hidden;
}
.dock-rim {
    position: absolute;
    top: 0;
    left: 24px;
    right: 24px;
    height: 1px;
    background: linear-gradient(90deg, transparent, rgba(125, 211, 252, 0.5), rgba(94, 234, 212, 0.5), transparent);
}
.dock-header {
    display: flex;
    align-items: flex-start;
    justify-content: space-between;
    gap: 12px;
    margin-bottom: 14px;
}
.dock-title-group {
    min-width: 0;
}
.dock-eyebrow {
    display: inline-block;
    font-size: 9px;
    font-weight: 700;
    letter-spacing: 0.18em;
    color: #5eead4;
}
.dock-header h2 {
    margin: 4px 0 0;
    font-size: 21px;
    font-weight: 700;
    letter-spacing: -0.03em;
    color: #f8fafc;
    line-height: 1.18;
}
.dock-shield {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 4px 9px;
    border-radius: 9999px;
    background: rgba(16, 185, 129, 0.1);
    border: 1px solid rgba(52, 211, 153, 0.22);
    color: #6ee7b7;
    font-size: 10px;
    font-weight: 600;
    flex-shrink: 0;
    margin-top: 2px;
}
.dock-shield svg {
    width: 12px;
    height: 12px;
}
.dock-notice {
    margin-top: 0;
    margin-bottom: 12px;
}

/* Compact 2x2 Portal Matrix */
.portal-matrix {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 9px;
}
.portal-tile {
    position: relative;
    display: flex;
    flex-direction: column;
    justify-content: space-between;
    gap: 12px;
    width: 100%;
    padding: 13px;
    text-align: left;
    border-radius: 14px;
    background: rgba(7, 11, 20, 0.64);
    border: 1px solid rgba(148, 163, 184, 0.13);
    cursor: pointer;
    overflow: hidden;
    transition: transform 0.18s ease, background 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
}
.portal-tile-glow {
    position: absolute;
    top: -28px;
    left: -28px;
    width: 92px;
    height: 92px;
    border-radius: 50%;
    background: var(--portal-accent);
    opacity: 0;
    filter: blur(34px);
    pointer-events: none;
    transition: opacity 0.25s ease;
}
.portal-tile:hover {
    background: rgba(18, 28, 44, 0.94);
    border-color: var(--portal-edge);
    transform: translateY(-2px);
    box-shadow: 0 12px 26px rgba(0, 0, 0, 0.3);
}
.portal-tile:hover .portal-tile-glow {
    opacity: 0.2;
}
.portal-tile-top {
    position: relative;
    z-index: 1;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
.portal-icon {
    width: 34px;
    height: 34px;
    border-radius: 10px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--portal-tint);
    border: 1px solid var(--portal-edge);
    color: var(--portal-accent);
    transition: transform 0.18s ease;
}
.portal-tile:hover .portal-icon {
    transform: scale(1.05);
}
.portal-icon svg {
    width: 17px;
    height: 17px;
    stroke-width: 1.75;
}
.portal-arrow-wrap {
    width: 24px;
    height: 24px;
    border-radius: 7px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    color: #64748b;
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
    position: relative;
    z-index: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.portal-name {
    font-size: 12.5px;
    font-weight: 650;
    color: #f1f5f9;
    line-height: 1.25;
}
.portal-desc {
    font-size: 10px;
    color: #7c8ea6;
    line-height: 1.35;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Ultra-Compact Inline Public Utility Bar */
.public-bar {
    margin-top: 12px;
    padding: 4px;
    border-radius: 12px;
    background: rgba(6, 10, 18, 0.72);
    border: 1px solid rgba(148, 163, 184, 0.13);
    display: flex;
    align-items: center;
}
.bar-action {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 8px 10px;
    border-radius: 8px;
    color: #cbd5e1;
    text-decoration: none;
    cursor: pointer;
    transition: background 0.18s ease, color 0.18s ease;
}
.bar-action:hover {
    background: rgba(30, 41, 59, 0.65);
    color: #f8fafc;
}
.bar-icon {
    width: 22px;
    height: 22px;
    border-radius: 6px;
    display: grid;
    place-items: center;
    flex-shrink: 0;
    background: var(--portal-tint);
    color: var(--portal-accent);
}
.bar-icon svg {
    width: 13px;
    height: 13px;
}
.bar-label {
    font-size: 11px;
    font-weight: 600;
    white-space: nowrap;
}
.bar-arrow {
    width: 12px;
    height: 12px;
    color: #64748b;
    flex-shrink: 0;
    transition: transform 0.18s ease, color 0.18s ease;
}
.bar-action:hover .bar-arrow {
    color: #e2e8f0;
    transform: translateX(2px);
}
.bar-divider {
    width: 1px;
    height: 20px;
    background: rgba(148, 163, 184, 0.14);
    flex-shrink: 0;
}

/* Footer */
.auth-footer {
    justify-content: center;
    padding-top: 14px;
    padding-bottom: 22px;
    font-size: 10.5px;
    color: #64748b;
}
.auth-footer strong {
    color: #cbd5e1;
    font-weight: 700;
}

/* Focus Accessibility */
.auth-shell :is(button, a):focus-visible,
.dialog-viewport :is(button, a):focus-visible {
    outline: 2px solid #7dd3fc;
    outline-offset: 3px;
}

/* ── Executive Modal Dialog ─────────────────────────────────── */
.dialog-backdrop {
    position: fixed;
    inset: 0;
    z-index: 9998;
    background: rgba(3, 7, 14, 0.8);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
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
    color: #f1f5f9;
    font-family: 'Inter', ui-sans-serif, system-ui, -apple-system, sans-serif;
    color-scheme: dark;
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
    background: linear-gradient(160deg, #131d2e, #0a101b 75%);
    border: 1px solid rgba(148, 163, 184, 0.22);
    border-radius: 22px;
    padding: 26px 26px 22px;
    box-shadow: 0 32px 100px rgba(0, 0, 0, 0.72), inset 0 1px 0 rgba(255, 255, 255, 0.06);
    animation: dialog-enter 0.2s ease-out;
}
.dialog-top-accent {
    position: absolute;
    top: 0;
    left: 0;
    right: 0;
    height: 3px;
    background: linear-gradient(90deg, transparent, var(--portal-accent), transparent);
}
.close-button {
    position: absolute;
    top: 16px;
    right: 16px;
    border-radius: 9px;
    padding: 7px;
    color: #94a3b8;
    cursor: pointer;
    transition: background 0.15s ease, color 0.15s ease;
}
.close-button:hover {
    background: rgba(255, 255, 255, 0.08);
    color: #f8fafc;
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
    font-weight: 700;
    letter-spacing: 0.16em;
    color: var(--portal-accent);
}
.dialog-panel .dialog-title {
    color: #f8fafc;
    font-size: 22px;
    font-weight: 700;
    line-height: 1.25;
    letter-spacing: -0.03em;
    margin: 0 0 5px;
}
.dialog-description {
    color: #94a3b8;
    font-size: 12.5px;
    line-height: 1.65;
    margin: 0;
}

/* Form Controls */
.login-form {
    margin-top: 22px;
    display: grid;
    gap: 16px;
}
.field {
    display: flex;
    flex-direction: column;
    gap: 7px;
}
.field > label {
    color: #cbd5e1;
    font-size: 12px;
    font-weight: 600;
}
.field input {
    width: 100%;
    min-height: 45px;
    border: 1px solid rgba(148, 163, 184, 0.22);
    background: rgba(6, 10, 18, 0.85);
    border-radius: 11px;
    padding: 10px 13px;
    font-size: 13px;
    color: #f8fafc;
    box-shadow: none;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.field input::placeholder {
    color: #64748b;
}
.field input:focus {
    outline: none;
    border-color: var(--portal-accent);
    box-shadow: 0 0 0 3px var(--portal-tint);
}
.field input[aria-invalid="true"] {
    border-color: #fb7185;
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
    color: #94a3b8;
    cursor: pointer;
    transition: color 0.15s ease, background 0.15s ease;
}
.password-field > button:hover {
    color: #f8fafc;
    background: rgba(255, 255, 255, 0.06);
}
.password-field svg {
    width: 19px;
    height: 19px;
}
.field-error {
    color: #fda4af;
    font-size: 11px;
    line-height: 1.5;
    margin: 0;
}
.remember-field {
    display: flex;
    align-items: center;
    gap: 9px;
    color: #94a3b8;
    font-size: 11.5px;
    cursor: pointer;
}
.remember-field input {
    width: 16px;
    height: 16px;
    background-color: #09101d;
    border-color: #475569;
    border-radius: 4px;
    color: #0ea5e9;
    cursor: pointer;
}
.primary-button {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    width: 100%;
    min-height: 46px;
    padding: 12px 16px;
    border: 1px solid rgba(255, 255, 255, 0.16);
    border-radius: 11px;
    background: #f8fafc;
    color: #090e1a;
    font-size: 12.5px;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.18s ease, transform 0.15s ease, box-shadow 0.18s ease;
}
.primary-button:hover:not(:disabled) {
    background: #ffffff;
    box-shadow: 0 10px 26px rgba(248, 250, 252, 0.18);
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
    color: #8b9db5;
    font-size: 10.5px;
    line-height: 1.65;
    margin: 18px 0 0;
}
.portal-hint svg {
    width: 14px;
    height: 14px;
    flex-shrink: 0;
    margin-top: 2px;
}
.registration-note {
    text-align: center;
    font-size: 11.5px;
    color: #94a3b8;
    margin-top: 16px;
    padding-top: 16px;
    border-top: 1px solid rgba(148, 163, 184, 0.12);
}
.registration-note a {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    color: var(--portal-accent);
    font-weight: 650;
}
.registration-note svg {
    width: 13px;
    height: 13px;
}
.back-button {
    display: block;
    margin: 16px auto 0;
    color: #94a3b8;
    font-size: 11.5px;
    padding: 6px 10px;
    border-radius: 6px;
    cursor: pointer;
    transition: color 0.15s ease;
}
.back-button:hover {
    color: #f8fafc;
}

/* Check Bill Section */
.bill-form {
    margin-top: 20px;
}
.bill-form .primary-button {
    margin-top: 4px;
}
.notice {
    padding: 11px 13px;
    border-radius: 11px;
    font-size: 11.5px;
    line-height: 1.6;
    margin-top: 14px;
    overflow-wrap: anywhere;
}
.notice-success {
    background: rgba(16, 185, 129, 0.1);
    color: #a7f3d0;
    border: 1px solid rgba(52, 211, 153, 0.28);
}
.notice-error {
    background: rgba(244, 63, 94, 0.1);
    color: #fecdd3;
    border: 1px solid rgba(251, 113, 133, 0.3);
}
.bill-results {
    margin-top: 20px;
    font-size: 12px;
}
.customer-summary {
    background: rgba(6, 10, 18, 0.78);
    border: 1px solid rgba(148, 163, 184, 0.16);
    padding: 14px;
    border-radius: 12px;
}
.customer-summary-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    align-items: center;
    margin-bottom: 6px;
}
.customer-summary-heading strong {
    overflow-wrap: anywhere;
}
.customer-summary > span {
    color: #7dd3fc;
    font-size: 11px;
    font-family: ui-monospace, SFMono-Regular, monospace;
}
.customer-summary p {
    color: #94a3b8;
    line-height: 1.55;
    margin-top: 5px;
    font-size: 11px;
}
.service-badge {
    color: #bae6fd;
    background: rgba(56, 189, 248, 0.14);
    border: 1px solid rgba(125, 211, 252, 0.25);
    padding: 2px 8px;
    border-radius: 6px;
    font-size: 10px;
    font-weight: 600;
    flex-shrink: 0;
}
.invoice-heading {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    margin: 18px 0 10px;
    font-size: 11.5px;
    color: #cbd5e1;
}
.invoice-heading strong {
    color: #fcd34d;
}
.invoice-list {
    display: grid;
    gap: 9px;
}
.invoice-item {
    display: flex;
    justify-content: space-between;
    gap: 12px;
    padding: 13px;
    border: 1px solid rgba(148, 163, 184, 0.16);
    background: rgba(6, 10, 18, 0.55);
    border-radius: 11px;
}
.invoice-item > div:first-child {
    min-width: 0;
}
.invoice-item strong {
    font-size: 11.5px;
    overflow-wrap: anywhere;
}
.invoice-item p {
    color: #94a3b8;
    font-size: 10.5px;
    line-height: 1.5;
    margin-top: 3px;
}
.invoice-status {
    font-size: 9px;
    color: #fcd34d;
    text-transform: uppercase;
    font-weight: 700;
    display: block;
    margin-top: 4px;
}
.invoice-payment {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 9px;
    flex-shrink: 0;
}
.invoice-payment a {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    padding: 6px 10px;
    border-radius: 7px;
    background: #f8fafc;
    color: #090e1a;
    font-size: 10.5px;
    font-weight: 700;
}
.invoice-payment svg {
    width: 12px;
    height: 12px;
}
.bill-guidance {
    font-size: 10.5px;
    line-height: 1.7;
    color: #8b9db5;
    margin: 14px 0 0;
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
    margin: 16px 0 2px;
    background: rgba(244, 63, 94, 0.1);
    border: 1px solid rgba(244, 63, 94, 0.28);
    border-radius: 12px;
}
.isolated-alert-prompt .pulse-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #fb7185;
    flex-shrink: 0;
    box-shadow: 0 0 10px #f43f5e;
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
    color: #fecdd3;
    font-weight: 700;
}
.isolated-alert-prompt .prompt-text span {
    font-size: 10px;
    color: #fda4af;
}
.isolated-alert-prompt .prompt-link {
    font-size: 11px;
    font-weight: 700;
    color: #fff;
    background: rgba(244, 63, 94, 0.3);
    border: 1px solid rgba(244, 63, 94, 0.45);
    padding: 6px 10px;
    border-radius: 8px;
    cursor: pointer;
    white-space: nowrap;
    transition: background 0.18s ease, transform 0.18s ease;
}
.isolated-alert-prompt .prompt-link:hover {
    background: rgba(244, 63, 94, 0.5);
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
    border: 2px solid rgba(9, 14, 26, 0.25);
    border-top-color: #090e1a;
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

/* Responsive Breakpoints */
@media (max-width: 1080px) {
    .auth-header,
    .auth-footer {
        padding-left: 32px;
        padding-right: 32px;
    }
    .auth-main {
        grid-template-columns: minmax(0, 1fr) 388px;
        gap: 40px;
        padding-left: 32px;
        padding-right: 32px;
    }
}
@media (max-width: 860px) {
    .auth-header {
        padding: 22px 24px 10px;
    }
    .auth-main {
        grid-template-columns: 1fr;
        max-width: 500px;
        gap: 28px;
        padding: 20px 24px 32px;
    }
    .hero-section {
        text-align: center;
    }
    .hero-kicker {
        justify-content: center;
    }
    .kicker-rule {
        display: none;
    }
    .hero-title {
        margin: 10px 0 10px;
        font-size: 28px;
    }
    .hero-lead {
        margin: 0 auto;
        font-size: 12px;
    }
    .ecosystem-card {
        display: none;
    }
    .auth-footer {
        padding: 16px 24px 24px;
        text-align: center;
    }
}
@media (max-width: 480px) {
    .auth-header {
        padding: 18px 18px 10px;
    }
    .header-pill {
        font-size: 8.5px;
        padding: 5px 10px;
        letter-spacing: 0.12em;
    }
    .auth-main {
        padding: 16px 16px 28px;
        gap: 22px;
    }
    .hero-title {
        font-size: 24px;
    }
    .access-dock {
        padding: 16px;
        border-radius: 20px;
    }
    .dock-header h2 {
        font-size: 19px;
    }
    .portal-tile {
        padding: 11px;
        gap: 10px;
    }
    .portal-name {
        font-size: 12px;
    }
    .bar-action {
        padding: 8px 6px;
        gap: 5px;
    }
    .bar-label {
        font-size: 10.5px;
    }
    .dialog-panel {
        padding: 24px 20px;
        border-radius: 20px;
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
