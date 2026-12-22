<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

const props = defineProps({
    show: {
        type: Boolean,
        default: false,
    },
    sponsorName: {
        type: String,
        default: '',
    },
    referralCode: {
        type: String,
        default: '',
    },
    bookingRate: {
        type: Number,
        default: 35000,
    },
    monthlyRate: {
        type: Number,
        default: 5000,
    },
    upline1Rate: {
        type: Number,
        default: 2000,
    },
    upline2Rate: {
        type: Number,
        default: 1000,
    },
    isEmployeeSponsor: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close']);
const page = usePage();

const bankOptions = [
    'BCA',
    'BRI',
    'Bank Mandiri',
    'BNI',
    'Bank Syariah Indonesia (BSI)',
    'SeaBank',
    'Bank Jago',
    'DANA',
    'GoPay',
    'OVO',
    'ShopeePay',
];

const showPassword = ref(true);
const showBankSection = ref(false);
const createdInfo = ref(page.props.flash?.created_affiliate_downline || null);

watch(
    () => page.props.flash?.created_affiliate_downline,
    (val) => {
        if (val) {
            createdInfo.value = val;
        }
    }
);

const form = useForm({
    name: '',
    phone: '',
    email: '',
    password: '',
    address: '',
    bank_name: '',
    bank_account_number: '',
    bank_account_holder: '',
});

const generateRandomPassword = () => {
    const digits = Math.floor(1000 + Math.random() * 9000);
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    const suffix = chars[Math.floor(Math.random() * chars.length)] + chars[Math.floor(Math.random() * chars.length)];
    form.password = `Mitra${digits}${suffix}`;
    showPassword.value = true;
};

watch(
    () => props.show,
    (opened) => {
        if (opened) {
            form.clearErrors();
            if (!form.password) {
                generateRandomPassword();
            }
        }
    },
    { immediate: true }
);

const resolvedSponsorName = computed(() => {
    return props.sponsorName || page.props.auth?.user?.name || 'Sponsor Resmi';
});

const formatRupiah = (val) => {
    return 'Rp ' + Number(val || 0).toLocaleString('id-ID');
};

const formatWaNumber = (raw) => {
    const digits = String(raw || '').replace(/[^0-9]/g, '');
    if (!digits) return '';
    if (digits.startsWith('0')) return '62' + digits.slice(1);
    if (digits.startsWith('8')) return '62' + digits;
    return digits;
};

const closeFormModal = () => {
    if (!form.processing) {
        emit('close');
    }
};

const submitDownline = () => {
    if (form.bank_name && !form.bank_account_holder && form.name) {
        form.bank_account_holder = form.name.trim();
    }

    form.post('/affiliate/register-downline', {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashErr = respPage?.props?.flash?.error;
            if (flashErr) {
                Swal.fire({
                    icon: 'error',
                    title: 'Pendaftaran Downline Gagal',
                    text: flashErr,
                });
                return;
            }
            const created = respPage?.props?.flash?.created_affiliate_downline;
            form.reset('name', 'phone', 'email', 'password', 'address', 'bank_name', 'bank_account_number', 'bank_account_holder');
            showBankSection.value = false;
            emit('close');
            if (created) {
                createdInfo.value = created;
            } else {
                Swal.fire({
                    icon: 'success',
                    title: 'Downline Affiliate Aktif!',
                    text: respPage?.props?.flash?.success || 'Akun downline affiliate berhasil didaftarkan dan langsung aktif.',
                    timer: 3200,
                    showConfirmButton: false,
                });
            }
        },
        onError: (errors) => {
            if (errors.bank_name || errors.bank_account_number || errors.bank_account_holder) {
                showBankSection.value = true;
            }
            const firstErr = Object.values(errors || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Periksa Data Downline',
                text: firstErr || 'Mohon periksa kembali formulir pendaftaran downline affiliate.',
            });
        },
    });
};

const buildCredentialText = (info) => {
    if (!info) return '';
    const lines = [
        `Halo *${info.name}*,`,
        `Selamat bergabung! Akun *Mitra Sales & Affiliate* Anda di jaringan *${info.sponsor_name}* sudah *AKTIF* dan siap digunakan.`,
        '',
        `🔐 *DETAIL AKSES PORTAL AFFILIATE:*`,
        `• Link Login: ${info.login_url}`,
        `• Email Login: ${info.email}`,
        `• Password: ${info.plain_password}`,
        `• Kode Referral Anda: *${info.referral_code}*`,
        '',
        `💰 *HAK KOMISI ANDA:*`,
        `• Komisi Booking Aktif: ${formatRupiah(info.booking_commission_rate)} / pelanggan`,
        `• Komisi Pasif Bulanan: ${formatRupiah(info.monthly_commission_rate)} / pelanggan / bulan`,
        `• Bonus Tim Downline L1: ${formatRupiah(info.upline_1_rate)} / pelanggan / bulan`,
    ];
    if (info.bank_summary) {
        lines.push(`• Rekening Pencairan: ${info.bank_summary}`);
    }
    lines.push('', `Selamat beraktivitas & raih penghasilan pasif setiap bulan!`, `— *${info.sponsor_name}*`);
    return lines.join('\n');
};

const sendCredentialsWhatsApp = () => {
    const info = createdInfo.value;
    if (!info) return;
    const phone = formatWaNumber(info.phone);
    const text = buildCredentialText(info);
    const url = phone
        ? `https://api.whatsapp.com/send?phone=${encodeURIComponent(phone)}&text=${encodeURIComponent(text)}`
        : `https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
};

const copyCredentials = async () => {
    const info = createdInfo.value;
    if (!info) return;
    const text = buildCredentialText(info);
    try {
        await navigator.clipboard.writeText(text);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Detail akses login downline berhasil disalin!',
            timer: 2200,
            showConfirmButton: false,
        });
    } catch (e) {
        Swal.fire('Detail Login Downline Affiliate', text, 'info');
    }
};
</script>

<template>
    <!-- Modal Form Pendaftaran Mandiri Downline Affiliate -->
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-[150] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="closeFormModal"></div>
            <div class="relative bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 rounded-3xl shadow-2xl w-full max-w-xl max-h-[92vh] flex flex-col overflow-hidden my-auto z-10 border border-violet-200/80 dark:border-slate-700">
                <!-- Header -->
                <div class="p-5 sm:p-6 border-b border-slate-100 dark:border-slate-800 bg-gradient-to-r from-slate-950 via-violet-950 to-indigo-950 text-white flex items-center justify-between shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-violet-400 to-fuchsia-500 text-white flex items-center justify-center shadow-md shadow-violet-500/30 shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                            </svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-base font-black text-white">Daftarkan Downline Affiliate</h3>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30 uppercase tracking-wider">
                                    Langsung Aktif
                                </span>
                            </div>
                            <p class="text-xs text-violet-200/90 mt-0.5">
                                Otomatis terhubung sebagai Downline Level 1 di bawah jaringan Anda
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeFormModal"
                        class="text-slate-400 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors cursor-pointer"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <form @submit.prevent="submitDownline" class="flex flex-col flex-1 overflow-hidden min-h-0">
                    <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
                        <!-- Banner Sponsor & Skema Komisi Multi-Tier -->
                        <div class="p-3.5 rounded-2xl bg-violet-50/90 dark:bg-violet-950/35 border border-violet-200/80 dark:border-violet-800/60 space-y-2">
                            <div class="flex items-center justify-between gap-2 flex-wrap text-xs">
                                <span class="text-violet-900 dark:text-violet-200 font-bold">
                                    👑 Sponsor Upline: <strong>{{ resolvedSponsorName }}</strong>
                                </span>
                                <span v-if="referralCode" class="px-2 py-0.5 rounded-lg bg-white dark:bg-slate-800 border border-violet-200 dark:border-violet-700 font-mono font-extrabold text-[11px] text-violet-700 dark:text-violet-300">
                                    {{ referralCode }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1 text-[11px]">
                                <div class="p-2.5 rounded-xl bg-white/90 dark:bg-slate-800/80 border border-violet-100 dark:border-slate-700">
                                    <span class="text-slate-500 dark:text-slate-400 block font-semibold">Bonus Pasif Upline Anda</span>
                                    <span class="font-extrabold text-emerald-600 dark:text-emerald-400">
                                        L1 +{{ formatRupiah(upline1Rate) }} &bull; L2 +{{ formatRupiah(upline2Rate) }}/plg/bln
                                    </span>
                                    <span class="block text-[10px] text-slate-400 mt-0.5">
                                        {{ isEmployeeSponsor ? 'Otomatis masuk Insentif Payroll' : 'Otomatis masuk Dompet Affiliate' }}
                                    </span>
                                </div>
                                <div class="p-2.5 rounded-xl bg-white/90 dark:bg-slate-800/80 border border-violet-100 dark:border-slate-700">
                                    <span class="text-slate-500 dark:text-slate-400 block font-semibold">Hak Komisi Downline</span>
                                    <span class="font-extrabold text-violet-700 dark:text-violet-300">
                                        Booking {{ formatRupiah(bookingRate) }} &bull; +{{ formatRupiah(monthlyRate) }}/bln
                                    </span>
                                    <span class="block text-[10px] text-slate-400 mt-0.5">Siap booking pelanggan WiFi rumah</span>
                                </div>
                            </div>
                        </div>

                        <!-- Nama Lengkap & WhatsApp -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">
                                    Nama Lengkap Downline <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.name"
                                    type="text"
                                    required
                                    maxlength="120"
                                    placeholder="Contoh: Rina Marlina"
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                />
                                <div v-if="form.errors.name" class="text-xs text-rose-600 mt-1">{{ form.errors.name }}</div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">
                                    No. WhatsApp Aktif <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.phone"
                                    type="tel"
                                    required
                                    maxlength="25"
                                    placeholder="Contoh: 081234567890"
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                />
                                <div v-if="form.errors.phone" class="text-xs text-rose-600 mt-1">{{ form.errors.phone }}</div>
                            </div>
                        </div>

                        <!-- Email Login & Password Login -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">
                                    Email Login Downline <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="form.email"
                                    type="email"
                                    required
                                    maxlength="255"
                                    placeholder="rina.sales@gmail.com"
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                />
                                <div v-if="form.errors.email" class="text-xs text-rose-600 mt-1">{{ form.errors.email }}</div>
                            </div>

                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300">
                                        Password Login <span class="text-rose-500">*</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="generateRandomPassword"
                                        class="text-[11px] font-extrabold text-violet-600 dark:text-violet-400 hover:underline cursor-pointer"
                                    >
                                        🎲 Acak Password
                                    </button>
                                </div>
                                <div class="relative">
                                    <input
                                        v-model="form.password"
                                        :type="showPassword ? 'text' : 'password'"
                                        required
                                        minlength="6"
                                        maxlength="100"
                                        placeholder="Minimal 6 karakter"
                                        class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold pr-16 focus:ring-violet-500 focus:border-violet-500"
                                    />
                                    <button
                                        type="button"
                                        @click="showPassword = !showPassword"
                                        class="absolute inset-y-0 right-2 my-auto px-2 text-[11px] font-bold text-slate-500 hover:text-slate-800 dark:hover:text-slate-200 cursor-pointer"
                                    >
                                        {{ showPassword ? 'Tutup' : 'Lihat' }}
                                    </button>
                                </div>
                                <div v-if="form.errors.password" class="text-xs text-rose-600 mt-1">{{ form.errors.password }}</div>
                            </div>
                        </div>

                        <!-- Alamat / Domisili (Opsional) -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1">
                                Alamat / Area Domisili (Opsional)
                            </label>
                            <input
                                v-model="form.address"
                                type="text"
                                maxlength="500"
                                placeholder="Contoh: Desa Sirnajaya RT 03/02"
                                class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                            />
                            <div v-if="form.errors.address" class="text-xs text-rose-600 mt-1">{{ form.errors.address }}</div>
                        </div>

                        <!-- Rekening / E-Wallet Pencairan Komisi (Opsional / Bisa Dilengkapi Nanti) -->
                        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                            <button
                                type="button"
                                @click="showBankSection = !showBankSection"
                                class="w-full px-4 py-3 bg-slate-50 dark:bg-slate-800/80 hover:bg-slate-100 dark:hover:bg-slate-800 flex items-center justify-between text-left transition cursor-pointer"
                            >
                                <div>
                                    <span class="text-xs font-extrabold text-slate-800 dark:text-slate-100 block">
                                        🏦 Rekening / E-Wallet Pencairan Komisi (Opsional)
                                    </span>
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Bisa diisi sekarang atau dilengkapi sendiri oleh downline di Portal Affiliate
                                    </span>
                                </div>
                                <span class="text-xs font-bold text-violet-600 dark:text-violet-400 shrink-0 ml-2">
                                    {{ showBankSection ? 'Tutup ▲' : 'Isi Rekening ▼' }}
                                </span>
                            </button>

                            <div v-if="showBankSection" class="p-4 space-y-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-700">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Bank / E-Wallet</label>
                                        <select
                                            v-model="form.bank_name"
                                            class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                        >
                                            <option value="">-- Pilih Bank / E-Wallet --</option>
                                            <option v-for="b in bankOptions" :key="b" :value="b">{{ b }}</option>
                                        </select>
                                        <div v-if="form.errors.bank_name" class="text-xs text-rose-600 mt-1">{{ form.errors.bank_name }}</div>
                                    </div>

                                    <div>
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            No. Rekening / E-Wallet <span v-if="form.bank_name" class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            v-model="form.bank_account_number"
                                            type="text"
                                            inputmode="numeric"
                                            maxlength="50"
                                            :required="Boolean(form.bank_name)"
                                            placeholder="Nomor rekening atau HP"
                                            class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                        />
                                        <div v-if="form.errors.bank_account_number" class="text-xs text-rose-600 mt-1">{{ form.errors.bank_account_number }}</div>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Nama Pemilik Rekening</label>
                                    <input
                                        v-model="form.bank_account_holder"
                                        type="text"
                                        maxlength="100"
                                        :placeholder="form.name || 'Sesuai buku tabungan / aplikasi e-wallet'"
                                        class="w-full rounded-xl border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-violet-500 focus:border-violet-500"
                                    />
                                    <div v-if="form.errors.bank_account_holder" class="text-xs text-rose-600 mt-1">{{ form.errors.bank_account_holder }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div class="p-4 sm:p-5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-900 flex items-center justify-end gap-3 shrink-0">
                        <button
                            type="button"
                            @click="closeFormModal"
                            class="px-4 py-2.5 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 transition cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-6 py-2.5 bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white rounded-xl text-xs font-black transition shadow-md shadow-violet-600/20 flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                        >
                            <span>{{ form.processing ? 'Mendaftarkan Downline...' : '✓ Daftarkan & Aktifkan Downline' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>

    <!-- Modal Sukses Akun Downline Affiliate Langsung Aktif -->
    <Teleport to="body">
        <div v-if="createdInfo" class="fixed inset-0 z-[155] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
            <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="createdInfo = null"></div>
            <div class="relative bg-white dark:bg-slate-900 text-slate-900 dark:text-slate-100 rounded-3xl shadow-2xl w-full max-w-md overflow-hidden my-auto z-10 border border-violet-200 dark:border-slate-700">
                <div class="p-5 sm:p-6 bg-gradient-to-br from-violet-600 via-indigo-700 to-slate-900 text-white text-center">
                    <div class="w-12 h-12 rounded-2xl bg-white/20 text-white flex items-center justify-center mx-auto mb-3 text-2xl shadow-inner">
                        🎉
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-400/25 text-emerald-200 border border-emerald-300/30">
                        Downline Affiliate Langsung Aktif
                    </span>
                    <h3 class="text-lg font-black mt-2">{{ createdInfo.name }}</h3>
                    <p class="text-xs text-violet-200 mt-0.5">
                        Kode Referral: <strong class="font-mono text-amber-300">{{ createdInfo.referral_code }}</strong> &bull; Downline L1 {{ createdInfo.sponsor_name }}
                    </p>
                </div>

                <div class="p-5 sm:p-6 space-y-3.5 text-xs">
                    <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Link Login</span>
                            <span class="font-bold text-slate-900 dark:text-white truncate max-w-[220px]">{{ createdInfo.login_url }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Email Login</span>
                            <span class="font-mono font-extrabold text-slate-900 dark:text-white select-all">{{ createdInfo.email }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-500 dark:text-slate-400">Password</span>
                            <span class="font-mono font-extrabold text-violet-700 dark:text-violet-300 bg-violet-50 dark:bg-violet-950/60 px-2 py-0.5 rounded select-all">{{ createdInfo.plain_password }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200 dark:border-slate-700">
                            <span class="text-slate-500 dark:text-slate-400">Kode Referral Mitra</span>
                            <span class="font-mono font-black text-amber-600 dark:text-amber-300 select-all">{{ createdInfo.referral_code }}</span>
                        </div>
                        <div v-if="createdInfo.bank_summary" class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200 dark:border-slate-700">
                            <span class="text-slate-500 dark:text-slate-400">Rekening</span>
                            <span class="font-semibold text-slate-800 dark:text-slate-200 text-right">{{ createdInfo.bank_summary }}</span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2">
                        <button
                            type="button"
                            @click="sendCredentialsWhatsApp"
                            class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs transition flex items-center justify-center gap-2 shadow-sm cursor-pointer"
                        >
                            <span>📲 Kirim Akses Login ke WhatsApp Downline</span>
                        </button>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="copyCredentials"
                                class="py-2.5 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 font-bold text-xs transition cursor-pointer"
                            >
                                📋 Salin Info Login
                            </button>
                            <button
                                type="button"
                                @click="createdInfo = null"
                                class="py-2.5 px-3 rounded-xl border border-slate-200 dark:border-slate-700 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-600 dark:text-slate-300 font-bold text-xs transition cursor-pointer"
                            >
                                Selesai
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>
