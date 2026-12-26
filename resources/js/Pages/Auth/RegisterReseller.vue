<script setup>
import { Head, useForm, Link } from '@inertiajs/vue3';
import AppLogo from '@/Components/AppLogo.vue';
import { onMounted, onUnmounted, computed } from 'vue';

const props = defineProps({
    areas: {
        type: Array,
        default: () => [],
    },
    defaultRefCode: {
        type: String,
        default: '',
    },
    resellerRegistrationEnabled: {
        type: Boolean,
        default: true,
    },
    billerRegistrationEnabled: {
        type: Boolean,
        default: true,
    },
    featureVouchersEnabled: {
        type: Boolean,
        default: true,
    },
    featureBillingEnabled: {
        type: Boolean,
        default: true,
    },
    minDepositRegular: {
        type: Number,
        default: 20000,
    },
    minDepositMaster: {
        type: Number,
        default: 1000000,
    },
    minDepositMasterRepeat: {
        type: Number,
        default: 700000,
    },
    partnerTypes: {
        type: Object,
        default: () => ({}),
    },
    requireApproval: {
        type: Boolean,
        default: true,
    },
    termsText: {
        type: String,
        default: '',
    },
    companyPhone: {
        type: String,
        default: '',
    },
});

const availablePartnerOptions = computed(() => {
    const pt = props.partnerTypes || {};
    const options = [];
    if (props.resellerRegistrationEnabled) {
        if (props.featureVouchersEnabled) {
            options.push({
                partner_type: 'reseller',
                tier: 'regular',
                icon: '🎫',
                label: pt.reseller?.label || 'Reseller Voucher',
                description: pt.reseller?.description || 'Fokus melayani penjualan & cetak voucher WiFi hotspot eceran.',
                min_deposit: Number(pt.reseller?.min_deposit ?? props.minDepositRegular ?? 20000),
                accent: 'emerald',
                badge: null,
            });
        }
        if (props.featureBillingEnabled) {
            options.push({
                partner_type: 'biller',
                tier: 'regular',
                icon: '💳',
                label: pt.biller?.label || 'Loket Biller',
                description: pt.biller?.description || 'Loket resmi pembayaran tagihan internet bulanan warga.',
                min_deposit: Number(pt.biller?.min_deposit ?? 200000),
                accent: 'sky',
                badge: null,
            });
        }
        if (props.featureBillingEnabled && props.featureVouchersEnabled) {
            options.push({
                partner_type: 'biller_reseller',
                tier: 'regular',
                icon: '🌟',
                label: pt.biller_reseller?.label || 'Biller + Reseller',
                description: pt.biller_reseller?.description || 'Layanan lengkap: loket bayar tagihan bulanan + jual voucher hotspot.',
                min_deposit: Number(pt.biller_reseller?.min_deposit ?? 300000),
                accent: 'indigo',
                badge: 'Komplit',
            });
        }
    }
    if (props.billerRegistrationEnabled) {
        options.push({
            partner_type: 'master_biller',
            tier: 'master',
            icon: '👑',
            label: pt.master_biller?.label || 'Master Biller',
            description: pt.master_biller?.description || 'Bina warung loket binaan, transfer saldo downline, & nikmati royalti pasif tiap transaksi.',
            min_deposit: Number(pt.master_biller?.min_deposit ?? props.minDepositMaster ?? 1000000),
            repeat_min_deposit: Number(pt.master_biller?.repeat_min_deposit ?? props.minDepositMasterRepeat ?? 700000),
            accent: 'purple',
            badge: 'Distributor',
        });
    }
    return options;
});

// Tentukan default pilihan pertama yang tersedia
const initialOption = computed(() => availablePartnerOptions.value[0] || { partner_type: 'reseller', tier: 'regular' });

const isAnyRegistrationEnabled = computed(() => {
    return availablePartnerOptions.value.length > 0;
});

const form = useForm({
    tier: initialOption.value.tier,
    partner_type: initialOption.value.partner_type,
    master_referral_code: props.defaultRefCode || '',
    name: '',
    store_name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
    address: '',
    area_id: '',
    terms: false,
});

const selectedPartnerOption = computed(() => {
    return availablePartnerOptions.value.find((o) => o.partner_type === form.partner_type) || initialOption.value;
});

const selectPartnerOption = (opt) => {
    form.partner_type = opt.partner_type;
    form.tier = opt.tier;
};

onMounted(() => {
    if (typeof document !== 'undefined') {
        document.body.classList.add('auth-device-scale');
        document.body.classList.remove('auth-app-scale');
        document.body.style.removeProperty('zoom');
    }
});

onUnmounted(() => {
    if (typeof document !== 'undefined') {
        document.body.classList.remove('auth-device-scale');
        document.body.style.removeProperty('zoom');
    }
});

const formatRupiah = (val) => {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
};

const submit = () => {
    form.post(route('register-reseller.store'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <Head title="Pendaftaran Mitra Reseller & Master Biller" />

    <div class="min-h-screen bg-slate-50 flex flex-col justify-center py-10 px-4 sm:px-6 lg:px-8 relative overflow-hidden font-sans">
        <!-- Abstract Background Glowing Elements -->
        <div class="absolute -top-40 -right-40 w-96 h-96 bg-emerald-200/60 rounded-full mix-blend-multiply filter blur-3xl opacity-60 animate-blob pointer-events-none"></div>
        <div class="absolute -bottom-40 -left-40 w-96 h-96 bg-teal-200/60 rounded-full mix-blend-multiply filter blur-3xl opacity-60 animate-blob animation-delay-2000 pointer-events-none"></div>
        <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-96 h-96 bg-cyan-200/40 rounded-full mix-blend-multiply filter blur-3xl opacity-40 pointer-events-none"></div>

        <div class="max-w-3xl mx-auto w-full relative z-10 space-y-6">
            
            <!-- Logo & Brand Header -->
            <div class="text-center flex flex-col items-center">
                <Link :href="route('login', { portal: 'reseller' })" class="group inline-flex items-center justify-center p-3 rounded-2xl bg-white/95 backdrop-blur-md border border-slate-200/90 shadow-sm hover:shadow-md hover:border-emerald-300 transition-all duration-200" title="Klik untuk kembali ke halaman login">
                    <AppLogo context="register" :force-light="true" align="center" />
                </Link>
                <div class="mt-4 inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-emerald-100/90 border border-emerald-300 text-emerald-800 text-xs font-black uppercase tracking-wider shadow-xs">
                    <span>🏪</span> Program Kemitraan Loket &amp; Biller Resmi
                </div>
                <h1 class="mt-2.5 text-2xl sm:text-3xl font-black text-gray-900 tracking-tight">
                    Pendaftaran Mitra Reseller &amp; Master Biller
                </h1>
                <p class="mt-1.5 text-xs sm:text-sm text-gray-600 max-w-xl">
                    Pilih tipe kemitraan sesuai skala usaha Anda. Dapatkan penghasilan dari biaya admin pembayaran tagihan internet dan royalti distribusi saldo.
                </p>
            </div>

            <!-- Jika seluruh pendaftaran mandiri dinonaktifkan di pengaturan -->
            <div v-if="!isAnyRegistrationEnabled" class="bg-white/95 backdrop-blur-xl shadow-2xl rounded-3xl border border-white/60 p-8 text-center space-y-4">
                <div class="w-16 h-16 rounded-3xl bg-amber-100 text-amber-700 flex items-center justify-center text-3xl mx-auto">
                    🔒
                </div>
                <h2 class="text-xl font-black text-gray-900">Pendaftaran Mandiri Sedang Ditutup</h2>
                <p class="text-xs sm:text-sm text-gray-600 max-w-md mx-auto leading-relaxed">
                    Mohon maaf, saat ini pendaftaran mandiri untuk Mitra Reseller dan Master Biller sedang ditutup sementara oleh pihak manajemen. Silakan hubungi Admin / CS perusahaan untuk informasi kemitraan.
                </p>
                <div class="pt-2">
                    <Link :href="route('login', { portal: 'reseller' })" class="inline-flex items-center gap-1.5 px-5 py-2.5 bg-emerald-600 text-white font-bold text-xs rounded-xl shadow-md hover:bg-emerald-700 transition">
                        <span>Kembali ke Halaman Login</span>
                        <span>&rarr;</span>
                    </Link>
                </div>
            </div>

            <!-- Formulir Pendaftaran Jika Aktif -->
            <template v-else>
                <!-- 4 Keuntungan Kemitraan (Cards) -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="bg-white/80 backdrop-blur-md p-3.5 rounded-2xl border border-emerald-100 shadow-sm text-center">
                        <div class="w-8 h-8 rounded-xl bg-emerald-500 text-white flex items-center justify-center mx-auto text-sm shadow-sm mb-2">
                            💳
                        </div>
                        <h2 class="text-xs font-bold text-gray-900">Loket Biller</h2>
                        <p class="text-[10px] text-gray-500 mt-0.5">Terima bayar tagihan warga &amp; dapatkan fee</p>
                    </div>
                    <div class="bg-white/80 backdrop-blur-md p-3.5 rounded-2xl border border-teal-100 shadow-sm text-center">
                        <div class="w-8 h-8 rounded-xl bg-teal-500 text-white flex items-center justify-center mx-auto text-sm shadow-sm mb-2">
                            👑
                        </div>
                        <h2 class="text-xs font-bold text-gray-900">Master Biller</h2>
                        <p class="text-[10px] text-gray-500 mt-0.5">Bina downline &amp; nikmati royalti pasif</p>
                    </div>
                    <div class="bg-white/80 backdrop-blur-md p-3.5 rounded-2xl border border-cyan-100 shadow-sm text-center">
                        <div class="w-8 h-8 rounded-xl bg-cyan-500 text-white flex items-center justify-center mx-auto text-sm shadow-sm mb-2">
                            ⚡
                        </div>
                        <h2 class="text-xs font-bold text-gray-900">Top Up Instan</h2>
                        <p class="text-[10px] text-gray-500 mt-0.5">Isi saldo otomatis via QRIS &amp; Virtual Account</p>
                    </div>
                    <div class="bg-white/80 backdrop-blur-md p-3.5 rounded-2xl border border-indigo-100 shadow-sm text-center">
                        <div class="w-8 h-8 rounded-xl bg-indigo-500 text-white flex items-center justify-center mx-auto text-sm shadow-sm mb-2">
                            🎟️
                        </div>
                        <h2 class="text-xs font-bold text-gray-900">Jual Voucher</h2>
                        <p class="text-[10px] text-gray-500 mt-0.5">Cetak &amp; jual voucher hotspot langsung dari HP</p>
                    </div>
                </div>

                <!-- Registration Card -->
                <div class="bg-white/95 backdrop-blur-xl shadow-2xl rounded-3xl border border-white/60 overflow-hidden">
                    <div class="bg-gradient-to-r from-emerald-600 via-teal-600 to-emerald-700 px-6 py-5 text-white flex items-center justify-between">
                        <div>
                            <h2 class="text-base sm:text-lg font-bold flex items-center gap-2">
                                <span>📝</span> Formulir Pendaftaran Mitra
                            </h2>
                            <p class="text-xs text-emerald-100 mt-0.5">Lengkapi data di bawah ini untuk mengajukan akun kemitraan loket Anda</p>
                        </div>
                        <span v-if="requireApproval" class="text-[11px] font-extrabold bg-amber-400 text-amber-950 px-3 py-1 rounded-full uppercase tracking-wider shadow-xs hidden sm:inline-block">
                            Verifikasi Admin
                        </span>
                        <span v-else class="text-[11px] font-extrabold bg-white/20 px-3 py-1 rounded-full uppercase tracking-wider border border-white/20 hidden sm:inline-block">
                            Aktivasi Cepat
                        </span>
                    </div>

                    <form @submit.prevent="submit" class="p-6 sm:p-8 space-y-6">
                        
                        <!-- Pilihan Tipe Kemitraan (Tier Selection) -->
                        <div>
                            <label class="block text-xs font-extrabold uppercase tracking-wider text-gray-700 mb-2">
                                Pilih Tipe Kemitraan <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div
                                    v-for="opt in availablePartnerOptions"
                                    :key="opt.partner_type"
                                    @click="selectPartnerOption(opt)"
                                    :class="[
                                        'p-4 rounded-2xl border-2 cursor-pointer transition-all relative flex flex-col justify-between',
                                        form.partner_type === opt.partner_type
                                            ? (opt.accent === 'purple'
                                                ? 'border-purple-600 bg-purple-50/50 ring-2 ring-purple-200'
                                                : opt.accent === 'indigo'
                                                    ? 'border-indigo-500 bg-indigo-50/50 ring-2 ring-indigo-200'
                                                    : opt.accent === 'sky'
                                                        ? 'border-sky-500 bg-sky-50/50 ring-2 ring-sky-200'
                                                        : 'border-emerald-500 bg-emerald-50/50 ring-2 ring-emerald-200')
                                            : 'border-gray-200 bg-white hover:border-gray-300'
                                    ]"
                                >
                                    <div class="flex items-start justify-between mb-2">
                                        <div
                                            class="w-9 h-9 rounded-xl flex items-center justify-center text-lg font-bold"
                                            :class="opt.accent === 'purple' ? 'bg-purple-100 text-purple-700' : opt.accent === 'indigo' ? 'bg-indigo-100 text-indigo-700' : opt.accent === 'sky' ? 'bg-sky-100 text-sky-700' : 'bg-emerald-100 text-emerald-700'"
                                        >
                                            {{ opt.icon }}
                                        </div>
                                        <span
                                            v-if="form.partner_type === opt.partner_type"
                                            class="w-5 h-5 rounded-full text-white flex items-center justify-center text-xs"
                                            :class="opt.accent === 'purple' ? 'bg-purple-600' : opt.accent === 'indigo' ? 'bg-indigo-600' : opt.accent === 'sky' ? 'bg-sky-600' : 'bg-emerald-600'"
                                        >
                                            ✓
                                        </span>
                                    </div>
                                    <div>
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            <h3 class="text-sm font-bold text-gray-900">{{ opt.label }}</h3>
                                            <span
                                                v-if="opt.badge"
                                                class="px-1.5 py-0.5 rounded text-[9px] font-black uppercase"
                                                :class="opt.accent === 'purple' ? 'bg-purple-200 text-purple-900' : 'bg-indigo-100 text-indigo-800'"
                                            >
                                                {{ opt.badge }}
                                            </span>
                                        </div>
                                        <p class="text-[11px] text-gray-500 mt-1 leading-relaxed">
                                            {{ opt.description }}
                                        </p>
                                    </div>
                                    <div class="mt-3 pt-2.5 border-t border-gray-200/70 flex items-center justify-between text-[11px]">
                                        <span class="text-gray-500 font-medium">{{ opt.tier === 'master' ? 'Min. Saldo Awal:' : 'Min. Isi Saldo:' }}</span>
                                        <div class="text-right">
                                            <strong
                                                class="font-bold font-mono text-xs block"
                                                :class="opt.accent === 'purple' ? 'text-purple-900' : opt.accent === 'indigo' ? 'text-indigo-700' : opt.accent === 'sky' ? 'text-sky-700' : 'text-emerald-700'"
                                            >
                                                {{ formatRupiah(opt.min_deposit) }}
                                            </strong>
                                            <span v-if="opt.tier === 'master' && opt.repeat_min_deposit" class="text-[10px] font-semibold text-purple-700 block">
                                                Selanjutnya: {{ formatRupiah(opt.repeat_min_deposit) }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <p v-if="form.errors.tier" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.tier }}</p>
                        </div>

                        <!-- Kode Sponsor / Master Referral (Hanya jika memilih Mitra Reseller) -->
                        <div v-if="form.tier === 'regular'" class="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl animate-fade-in">
                            <label for="master_referral_code" class="block text-xs font-semibold text-gray-700 mb-1 flex items-center justify-between">
                                <span class="flex items-center gap-1">
                                    <span>🔗</span> Kode Master / Sponsor
                                </span>
                                <span class="text-[10px] text-gray-400 font-normal">Opsional (Jika Diajak Master Biller)</span>
                            </label>
                            <input
                                id="master_referral_code"
                                v-model="form.master_referral_code"
                                type="text"
                                placeholder="Contoh: MSTR-A1B2C"
                                class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2 uppercase font-mono transition"
                            />
                            <p v-if="form.errors.master_referral_code" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.master_referral_code }}</p>
                            <p class="text-[10.5px] text-gray-500 mt-1">
                                Masukkan kode ini jika Anda diajak bergabung oleh Master Biller wilayah Anda.
                            </p>
                        </div>

                        <!-- Section 1: Profil Agen & Toko -->
                        <div>
                            <h2 class="text-xs font-extrabold uppercase tracking-wider text-emerald-800 mb-3 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                Informasi Pemilik &amp; Usaha
                            </h2>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label for="name" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Nama Lengkap Pemilik <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        id="name"
                                        v-model="form.name"
                                        type="text"
                                        required
                                        placeholder="Contoh: Ahmad Fauzi"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition"
                                    />
                                    <p v-if="form.errors.name" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.name }}</p>
                                </div>

                                <div>
                                    <label for="store_name" class="block text-xs font-semibold text-gray-700 mb-1 flex items-center justify-between">
                                        <span>Nama Toko / Loket Usaha</span>
                                        <span class="text-[10px] text-gray-400 font-normal">Opsional</span>
                                    </label>
                                    <input
                                        id="store_name"
                                        v-model="form.store_name"
                                        type="text"
                                        placeholder="Contoh: Berkah Cell / Loket Pembayaran RT 03"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition"
                                    />
                                    <p v-if="form.errors.store_name" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.store_name }}</p>
                                </div>

                                <div>
                                    <label for="phone" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Nomor WhatsApp Aktif <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400 text-xs font-bold">
                                            +62 /
                                        </div>
                                        <input
                                            id="phone"
                                            v-model="form.phone"
                                            type="tel"
                                            required
                                            placeholder="081234567890"
                                            class="w-full pl-12 text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 pr-3.5 py-2.5 transition"
                                        />
                                    </div>
                                    <p v-if="form.errors.phone" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.phone }}</p>
                                </div>

                                <div>
                                    <label for="area_id" class="block text-xs font-semibold text-gray-700 mb-1 flex items-center justify-between">
                                        <span>Wilayah / Area Operasional</span>
                                        <span class="text-[10px] text-gray-400 font-normal">Opsional</span>
                                    </label>
                                    <select
                                        id="area_id"
                                        v-model="form.area_id"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition cursor-pointer"
                                    >
                                        <option value="">-- Pilih Wilayah Operasional --</option>
                                        <option v-for="area in areas" :key="area.id" :value="area.id">
                                            {{ area.name }}
                                        </option>
                                    </select>
                                    <p v-if="form.errors.area_id" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.area_id }}</p>
                                </div>

                                <div class="sm:col-span-2">
                                    <label for="address" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Alamat Lengkap Toko / Loket <span class="text-rose-500">*</span>
                                    </label>
                                    <textarea
                                        id="address"
                                        v-model="form.address"
                                        rows="2"
                                        required
                                        placeholder="Contoh: Jl. Melati No. 15 RT 02/04, Depan Pos Ronda"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition resize-none"
                                    ></textarea>
                                    <p v-if="form.errors.address" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.address }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Section 2: Kredensial Login Client Area -->
                        <div class="pt-4 border-t border-gray-100">
                            <h2 class="text-xs font-extrabold uppercase tracking-wider text-emerald-800 mb-3 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                Akun Login Portal Mitra
                            </h2>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div class="sm:col-span-2">
                                    <label for="email" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Alamat Email (Username Login) <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        id="email"
                                        v-model="form.email"
                                        type="email"
                                        required
                                        placeholder="nama.konter@gmail.com"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition"
                                    />
                                    <p v-if="form.errors.email" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.email }}</p>
                                </div>

                                <div>
                                    <label for="password" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Password <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        id="password"
                                        v-model="form.password"
                                        type="password"
                                        required
                                        placeholder="Minimal 6 karakter"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition"
                                    />
                                    <p v-if="form.errors.password" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.password }}</p>
                                </div>

                                <div>
                                    <label for="password_confirmation" class="block text-xs font-semibold text-gray-700 mb-1">
                                        Ulangi Password <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        id="password_confirmation"
                                        v-model="form.password_confirmation"
                                        type="password"
                                        required
                                        placeholder="Ketik ulang password"
                                        class="w-full text-xs sm:text-sm rounded-xl border-gray-300 bg-gray-50/50 focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 px-3.5 py-2.5 transition"
                                    />
                                    <p v-if="form.errors.password_confirmation" class="text-xs text-rose-500 mt-1 font-medium">{{ form.errors.password_confirmation }}</p>
                                </div>
                            </div>
                        </div>

                        <!-- Syarat & Ketentuan Kemitraan (Terms & Agreement) -->
                        <div class="p-4 bg-slate-50 border border-slate-200 rounded-2xl text-xs space-y-3">
                            <div class="font-bold flex items-center justify-between text-slate-900 border-b border-slate-200/80 pb-2">
                                <span class="flex items-center gap-1.5">
                                    <span>🛡️</span> Syarat &amp; Ketentuan Kemitraan Resmi
                                </span>
                                <span v-if="requireApproval" class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-100 text-amber-800">
                                    Wajib Approve Admin
                                </span>
                            </div>

                            <!-- Isi Teks Ketentuan -->
                            <div class="p-3 bg-white rounded-xl border border-slate-200/70 text-[11px] text-slate-700 leading-relaxed max-h-36 overflow-y-auto whitespace-pre-line font-mono font-medium">
                                {{ termsText }}
                            </div>

                            <!-- Checkbox Persetujuan -->
                            <label class="flex items-start gap-2.5 cursor-pointer pt-1">
                                <input
                                    type="checkbox"
                                    v-model="form.terms"
                                    required
                                    class="w-4 h-4 text-emerald-600 rounded border-gray-300 focus:ring-emerald-500 mt-0.5 cursor-pointer"
                                />
                                <span class="text-[11.5px] text-gray-800 leading-snug">
                                    Saya telah membaca, memahami, dan menyetujui seluruh <strong>Syarat &amp; Ketentuan Kemitraan</strong> di atas. Saya bersedia memenuhi ketentuan <strong>minimal saldo awal ({{ formatRupiah(selectedPartnerOption?.min_deposit || minDepositRegular) }})</strong> untuk jenis <strong>{{ selectedPartnerOption?.label || 'Mitra' }}</strong> dan mengikuti prosedur verifikasi / persetujuan Administrator.
                                </span>
                            </label>
                            <p v-if="form.errors.terms" class="text-xs text-rose-500 mt-1 font-semibold">{{ form.errors.terms }}</p>
                        </div>

                        <!-- Submit Button -->
                        <div>
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full py-3.5 px-6 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white font-bold text-sm rounded-xl shadow-lg shadow-emerald-500/25 transition-all transform hover:-translate-y-0.5 focus:ring-4 focus:ring-emerald-300 flex items-center justify-center gap-2 cursor-pointer disabled:opacity-75 disabled:cursor-not-allowed"
                            >
                                <svg v-if="form.processing" class="animate-spin w-4 h-4 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>
                                    {{ form.processing 
                                        ? 'Memproses Pendaftaran...' 
                                        : `Daftar ${selectedPartnerOption?.label || 'Mitra'} (Min. Saldo ${formatRupiah(selectedPartnerOption?.min_deposit || minDepositRegular)})`
                                    }}
                                </span>
                                <span v-if="!form.processing">&rarr;</span>
                            </button>
                        </div>

                        <!-- Back to Login Link -->
                        <div class="text-center pt-2">
                            <p class="text-xs text-gray-500">
                                Sudah memiliki akun kemitraan?
                                <Link :href="route('login', { portal: 'reseller' })" class="font-bold text-emerald-600 hover:text-emerald-800 hover:underline">
                                    Masuk ke Portal Mitra Di Sini
                                </Link>
                            </p>
                        </div>

                    </form>
                </div>
            </template>

            <!-- Footer Note -->
            <p class="text-center text-xs text-gray-400">
                &copy; {{ new Date().getFullYear() }} VIRUZS.ISP Billing &amp; Reseller Infrastructure. All rights reserved.
            </p>

        </div>
    </div>
</template>
