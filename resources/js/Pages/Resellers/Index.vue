<script setup>
import { ref, watch, onMounted, onUnmounted, computed } from 'vue';
import { Head, router, useForm, Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';
import CollapsibleFilterPanel from '@/Components/CollapsibleFilterPanel.vue';
import { resolveCompanyOrigin, buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';

const page = usePage();

// Custom debounce
const debounce = (fn, delay) => {
    let timeoutId;
    return (...args) => {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => fn(...args), delay);
    };
};

const props = defineProps({
    resellers: {
        type: Object,
        required: true
    },
    stats: {
        type: Object,
        default: () => ({ total: 0, master: 0, regular: 0, active: 0, inactive: 0, total_balance: 0 })
    },
    masterOptions: {
        type: Array,
        default: () => []
    },
    areas: {
        type: Array,
        default: () => []
    },
    voucherProfiles: {
        type: Array,
        default: () => []
    },
    resellerSettings: {
        type: Object,
        default: () => ({
            reseller_feature_vouchers_enabled: false,
            reseller_feature_billing_enabled: true,
            reseller_min_deposit: 20000,
            biller_regular_min_deposit: 200000,
            biller_reseller_min_deposit: 300000,
            biller_min_deposit: 1000000,
            master_biller_repeat_min_deposit: 700000,
        })
    },
    canCreateReseller: {
        type: Boolean,
        default: true
    },
    partnerTypes: {
        type: Object,
        default: () => ({})
    },
    filters: {
        type: Object,
        default: () => ({})
    },
    portalConfig: {
        type: Object,
        default: () => ({
            login_url: '',
            company_name: 'VIRUZS',
            company_phone: ''
        })
    }
});

const search = ref(props.filters.search || '');
const tierFilter = ref(props.filters.tier || 'all');
const statusFilter = ref(props.filters.status || 'all');

const getPartnerTypeKey = (reseller) => {
    if (!reseller) return 'reseller';
    if (String(reseller.tier || '').toLowerCase() === 'master') return 'master_biller';
    const canPay = Boolean(reseller.can_pay_bills);
    const canVch = Boolean(reseller.can_sell_vouchers);
    if (canPay && canVch) return 'biller_reseller';
    if (canPay) return 'biller';
    return 'reseller';
};

const getPartnerStatusLabel = (reseller) => {
    const key = getPartnerTypeKey(reseller);
    if (props.partnerTypes?.[key]?.label) return props.partnerTypes[key].label;
    if (key === 'master_biller') return 'Master Biller';
    if (key === 'biller_reseller') return 'Biller + Reseller';
    if (key === 'biller') return 'Loket Biller';
    return 'Reseller Voucher';
};

const getPartnerBadgeClass = (reseller) => {
    const key = getPartnerTypeKey(reseller);
    if (key === 'master_biller') return 'bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-300 border-amber-300 dark:border-amber-700';
    if (key === 'biller_reseller') return 'bg-indigo-100 dark:bg-indigo-900/60 text-indigo-800 dark:text-indigo-300 border-indigo-300 dark:border-indigo-700';
    if (key === 'biller') return 'bg-sky-100 dark:bg-sky-900/60 text-sky-800 dark:text-sky-300 border-sky-300 dark:border-sky-700';
    return 'bg-emerald-100 dark:bg-emerald-900/60 text-emerald-800 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700';
};
const balanceFilter = ref(props.filters.balance_filter || 'all');
const areaFilter = ref(props.filters.area_id || 'all');

const isFilterActive = computed(() => {
    return !!search.value || tierFilter.value !== 'all' || statusFilter.value !== 'all' || balanceFilter.value !== 'all' || areaFilter.value !== 'all';
});

const applyFilter = () => {
    router.get(
        route('resellers.index'),
        { 
            search: search.value || undefined, 
            tier: tierFilter.value !== 'all' ? tierFilter.value : undefined,
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
            balance_filter: balanceFilter.value !== 'all' ? balanceFilter.value : undefined,
            area_id: areaFilter.value !== 'all' ? areaFilter.value : undefined,
        },
        { preserveState: true, replace: true }
    );
};

watch(search, debounce(() => {
    applyFilter();
}, 300));

const setTierFilter = (tier) => {
    tierFilter.value = tier;
    applyFilter();
};

const resetAllFilters = () => {
    search.value = '';
    tierFilter.value = 'all';
    statusFilter.value = 'all';
    balanceFilter.value = 'all';
    areaFilter.value = 'all';
    applyFilter();
};

// ==========================================
// Modal Atur Saldo & Kemitraan Reseller
// ==========================================
const showModal = ref(false);
const editingReseller = ref(null);

const form = useForm({
    outlet_name: '',
    balance: 0,
    is_active: true,
    tier: 'regular',
    parent_id: '',
    override_fee: '',
    can_sell_vouchers: true,
    voucher_payment_scheme: 'flexible',
    can_pay_bills: true,
    notes: '',
});

const openEditModal = (reseller) => {
    editingReseller.value = reseller;
    form.outlet_name = reseller.outlet_name || '';
    form.balance = Number(reseller.balance || 0);
    form.is_active = Boolean(reseller.is_active);
    form.tier = reseller.tier || 'regular';
    form.parent_id = reseller.parent_id || '';
    form.override_fee = reseller.override_fee !== null ? reseller.override_fee : '';
    form.can_sell_vouchers = reseller.can_sell_vouchers !== null ? Boolean(reseller.can_sell_vouchers) : true;
    form.voucher_payment_scheme = reseller.voucher_payment_scheme || 'flexible';
    form.can_pay_bills = reseller.can_pay_bills !== null ? Boolean(reseller.can_pay_bills) : true;
    form.notes = '';
    form.clearErrors();
    showModal.value = true;
};

const addQuickBalance = (nominal) => {
    form.balance = (Number(form.balance) || 0) + nominal;
};

const resetQuickBalance = () => {
    if (editingReseller.value) {
        form.balance = Number(editingReseller.value.balance || 0);
    }
};

const saveReseller = () => {
    if (editingReseller.value) {
        form.transform((data) => {
            const { balance, notes, ...rest } = data;
            return rest;
        }).put(route('resellers.update', editingReseller.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                closeModal();
                Swal.fire({
                    icon: 'success',
                    title: 'Berhasil!',
                    text: 'Data kemitraan Reseller berhasil diperbarui.',
                    timer: 2000,
                    showConfirmButton: false,
                });
            },
        });
    }
};

const closeModal = () => {
    showModal.value = false;
    form.reset();
    form.clearErrors();
};

// ==========================================
// Modal Share Link Pendaftaran Mandiri
// ==========================================
const showShareLinkModal = ref(false);
const selectedMasterReferral = ref('');

const currentAppOrigin = computed(() => {
    return resolveCompanyOrigin(page.props);
});

const regularRegisterUrl = computed(() => `${currentAppOrigin.value}/register-reseller?tier=regular`);
const masterRegisterUrl = computed(() => `${currentAppOrigin.value}/register-reseller?tier=master`);
const referralRegisterUrl = computed(() => {
    if (!selectedMasterReferral.value) return '';
    return `${currentAppOrigin.value}/register-reseller?ref=${selectedMasterReferral.value}`;
});

const openShareLinkModal = () => {
    if (props.masterOptions && props.masterOptions.length > 0) {
        selectedMasterReferral.value = props.masterOptions[0].referral_code || '';
    }
    showShareLinkModal.value = true;
};

const closeShareLinkModal = () => {
    showShareLinkModal.value = false;
};

const copyUrl = async (url, label = 'Tautan') => {
    if (!url) return;
    try {
        await navigator.clipboard.writeText(url);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `${label} berhasil disalin!`,
            showConfirmButton: false,
            timer: 2000,
            timerProgressBar: true
        });
    } catch (e) {
        // Fallback
        const textarea = document.createElement('textarea');
        textarea.value = url;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `${label} berhasil disalin!`,
            showConfirmButton: false,
            timer: 2000
        });
    }
};

const copyToClipboard = async (text, label = 'Teks') => {
    if (!text) return;
    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(text);
        } else {
            throw new Error('clipboard unavailable');
        }
    } catch (e) {
        const textarea = document.createElement('textarea');
        textarea.value = text;
        textarea.style.position = 'fixed';
        textarea.style.opacity = '0';
        document.body.appendChild(textarea);
        textarea.select();
        try { document.execCommand('copy'); } catch (err) {}
        document.body.removeChild(textarea);
    }
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: `${label} berhasil disalin!`,
        showConfirmButton: false,
        timer: 2000,
        timerProgressBar: true
    });
};

const shareWaMessage = (url, type = 'loket') => {
    let msg = '';
    if (type === 'master') {
        msg = `Halo Kak,\nYuk bergabung menjadi *Master Biller / Distributor Saldo Resmi* di jaringan kami!\n\n👑 *Keuntungan Master Biller:*\n- Distribusi saldo ke loket-loket binaan\n- Dapatkan komisi pasif override setiap kali loket binaan transaksi\n- Kode referral eksklusif\n\n📝 *Daftar mandiri di sini:*\n${url}\n\nTerima kasih! 🙏`;
    } else if (type === 'referral') {
        msg = `Halo Kak,\nAyo daftar menjadi *Mitra Loket Biller & Reseller Voucher* binaan resmi kami!\n\n🏪 *Keuntungan Loket:*\n- Bebas biaya internet bulanan\n- Layani penjualan voucher hotspot & pembayaran tagihan pelanggan\n- Margin keuntungan langsung\n\n📝 *Daftar langsung di sini:*\n${url}\n\nTerima kasih! 🙏`;
    } else {
        msg = `Halo Kak,\nBuka peluang usaha tambahan dengan menjadi *Mitra Loket Resmi & Reseller Hotspot* di wilayah Anda!\n\n🏪 *Fitur & Fasilitas:*\n- Cetak & jual voucher hotspot instan\n- Terima loket pembayaran tagihan internet warga\n- Gratis biaya langganan bulanan\n\n📝 *Daftar mandiri di sini:*\n${url}\n\nTerima kasih! 🙏`;
    }
    window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(msg)}`, '_blank');
};

// ==========================================
// Modal Buat & Reset Akun Login Portal
// ==========================================
const showCreateModal = ref(false);
const accountReseller = ref(null);
const createForm = useForm({
    email: '',
    password: ''
});

const openCreateAccountModal = (reseller) => {
    accountReseller.value = reseller;
    createForm.email = reseller.customer?.email || reseller.user?.email || (reseller.customer?.customer_code ? reseller.customer.customer_code.toLowerCase().replace(/[^a-z0-9]/g, '') + '@reseller.apm' : '');
    createForm.password = '';
    createForm.clearErrors();
    showCreateModal.value = true;
};

const closeCreateModal = () => {
    showCreateModal.value = false;
    createForm.reset();
    createForm.clearErrors();
};

const createAccount = () => {
    if (!accountReseller.value) return;
    
    createForm.post(route('resellers.create-account', accountReseller.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeCreateModal();
            Swal.fire('Berhasil!', 'Akun login reseller berhasil dibuat dan ditautkan.', 'success');
        },
        onError: (errors) => {
            const msg = Object.values(errors).flat().join('<br>');
            Swal.fire('Gagal!', msg || 'Gagal membuat akun reseller.', 'error');
        }
    });
};

const showResetModal = ref(false);
const resetReseller = ref(null);
const resetForm = useForm({
    email: '',
    password: '',
});

const openResetModal = (reseller) => {
    resetReseller.value = reseller;
    resetForm.email = reseller.user ? reseller.user.email : '';
    resetForm.password = '';
    resetForm.clearErrors();
    showResetModal.value = true;
};

const closeResetModal = () => {
    showResetModal.value = false;
    resetForm.reset();
    resetForm.clearErrors();
};

const resetPassword = () => {
    if (!resetReseller.value) return;
    
    resetForm.post(route('resellers.reset-password', resetReseller.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeResetModal();
            Swal.fire('Berhasil!', 'Data akun login berhasil diubah.', 'success');
        },
        onError: (errors) => {
            const msg = Object.values(errors).flat().join('<br>');
            Swal.fire('Gagal!', msg || 'Gagal mengubah password reseller.', 'error');
        }
    });
};

// ==========================================
// Modal Detail Downlines Master Reseller
// ==========================================
const showDownlinesModal = ref(false);
const selectedMasterForDownlines = ref(null);

const openDownlinesModal = (master) => {
    selectedMasterForDownlines.value = master;
    showDownlinesModal.value = true;
};

const closeDownlinesModal = () => {
    showDownlinesModal.value = false;
    selectedMasterForDownlines.value = null;
};

// ==========================================
// Toggle Tier (Master <-> Regular)
// ==========================================
const toggleTier = (reseller) => {
    const isPromote = reseller.tier !== 'master';
    const actionText = isPromote ? 'Promosikan menjadi Master Biller / Distributor?' : 'Kembalikan status menjadi Reseller Regular?';
    const confirmBtn = isPromote ? 'Ya, Promosikan' : 'Ya, Kembalikan Regular';

    Swal.fire({
        title: actionText,
        text: isPromote 
            ? `Mitra ${reseller.customer?.name || reseller.user?.name} akan mendapatkan Kode Referral unik, dapat merekrut loket binaan, mentransfer saldo P2P, serta menerima royalti pasif saat loket binaannya bertransaksi.`
            : `Status Master Biller ${reseller.customer?.name || reseller.user?.name} akan dicabut kembali menjadi Mitra Biasa.`,
        icon: isPromote ? 'info' : 'warning',
        showCancelButton: true,
        confirmButtonColor: isPromote ? '#d97706' : '#64748b',
        cancelButtonColor: '#94a3b8',
        confirmButtonText: confirmBtn,
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.post(route('resellers.toggle-tier', reseller.id), {}, {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire('Berhasil!', 'Status Tier kemitraan berhasil diperbarui.', 'success');
                },
                onError: () => {
                    Swal.fire('Gagal!', 'Terjadi kesalahan saat memproses perubahan tier.', 'error');
                }
            });
        }
    });
};

// ==========================================
// Cabut Akses Reseller (Delete)
// ==========================================
const deleteReseller = (reseller) => {
    const name = reseller.customer?.name || reseller.user?.name || ('Reseller #' + reseller.id);
    Swal.fire({
        title: `Cabut Akses Reseller ${name}?`,
        text: 'Akses portal, dompet saldo, mutasi, dan tagihan kasbon yang belum lunas akan dihapus. Tagihan yang sudah lunas tetap diarsipkan agar laporan keuangan tidak berubah. Data pelanggan master tidak akan dihapus.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Cabut Akses!',
        cancelButtonText: 'Batal'
    }).then((result) => {
        if (result.isConfirmed) {
            router.delete(route('resellers.destroy', reseller.id), {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire('Berhasil!', 'Akses kemitraan Reseller berhasil dicabut.', 'success');
                }
            });
        }
    });
};

// ==========================================
// Floating Action Dropdown Positioning
// ==========================================
const activeDropdownRow = ref(null);
const dropdownPos = ref({ top: 0, left: 0 });

function toggleDropdown(event, reseller) {
    if (activeDropdownRow.value && activeDropdownRow.value.id === reseller.id) {
        activeDropdownRow.value = null;
        return;
    }
    const rect = event.currentTarget.getBoundingClientRect();
    const dropdownHeight = 490;
    const dropdownWidth = 288;

    let top = rect.bottom + 6;
    if (top + dropdownHeight > window.innerHeight) {
        if (rect.top > dropdownHeight) {
            top = Math.max(10, rect.top - dropdownHeight - 6);
        } else {
            top = Math.max(10, window.innerHeight - dropdownHeight - 10);
        }
    }

    let left = rect.right - dropdownWidth;
    if (left + dropdownWidth > window.innerWidth - 10) {
        left = window.innerWidth - dropdownWidth - 10;
    }
    if (left < 10) {
        left = 10;
    }

    dropdownPos.value = { top, left };
    activeDropdownRow.value = reseller;
}

function closeDropdown() {
    activeDropdownRow.value = null;
}

function handleWindowChange() {
    if (activeDropdownRow.value) {
        activeDropdownRow.value = null;
    }
}

function getAvatarColor(name) {
    if (!name) return 'bg-blue-500';
    const colors = ['bg-indigo-500', 'bg-blue-500', 'bg-emerald-500', 'bg-purple-500', 'bg-pink-500', 'bg-amber-500', 'bg-teal-500'];
    let hash = 0;
    for (let i = 0; i < name.length; i++) hash = name.charCodeAt(i) + ((hash << 5) - hash);
    return colors[Math.abs(hash) % colors.length];
}

const cleanPhoneForWa = (phone) => {
    if (!phone) return '';
    let digits = phone.toString().replace(/\D/g, '');
    if (digits.startsWith('0062')) {
        digits = digits.substring(2);
    } else if (digits.startsWith('0')) {
        digits = '62' + digits.substring(1);
    } else if (digits.startsWith('8')) {
        digits = '62' + digits;
    }
    return digits;
};

// ==========================================
// Modal Kirim Akun Login Portal via WhatsApp
// ==========================================
const showWaPortalModal = ref(false);
const waPortalReseller = ref(null);
const waPortalSending = ref(false);
const waPortalDeliveryActive = ref('');
const waPortalShowPassword = ref(true);
const waPortalCustomEdited = ref(false);
const waPortalError = ref('');
const waPortalFeedback = ref(null); // { type: 'gateway_offline' | 'success', message, wa_url, account_action, activated }

const waPortalForm = ref({
    phone: '',
    mode: 'send_only', // 'send_only' | 'reset_and_send' | 'create_and_send'
    email: '',
    password: '',
    activate_reseller: false,
    message: '',
});

const generateReadablePassword = () => {
    const upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    const lower = 'abcdefghjkmnpqrstuvwxyz';
    const digits = '23456789';
    const all = upper + lower + digits;
    const pick = (str) => str[Math.floor(Math.random() * str.length)];
    const chars = [
        pick(upper),
        pick(upper),
        pick(lower),
        pick(lower),
        pick(digits),
        pick(digits),
        pick(all),
        pick(all),
    ];
    for (let i = chars.length - 1; i > 0; i--) {
        const j = Math.floor(Math.random() * (i + 1));
        [chars[i], chars[j]] = [chars[j], chars[i]];
    }
    return chars.join('');
};

const suggestResellerEmail = (reseller) => {
    if (!reseller) return '';
    if (reseller.user?.email) return reseller.user.email;
    if (reseller.customer?.email) return reseller.customer.email;
    const baseCode = reseller.customer?.customer_code
        ? reseller.customer.customer_code.toLowerCase().replace(/[^a-z0-9]/g, '')
        : '';
    if (baseCode) return `${baseCode}@reseller.apm`;
    const baseName = (reseller.customer?.name || reseller.outlet_name || `reseller${reseller.id}`)
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '')
        .slice(0, 20);
    return `${baseName || 'reseller'}${reseller.id}@reseller.apm`;
};

const getIndonesianGreeting = () => {
    const hour = new Date().getHours();
    if (hour >= 4 && hour < 11) return 'Pagi';
    if (hour >= 11 && hour < 15) return 'Siang';
    if (hour >= 15 && hour < 18) return 'Sore';
    return 'Malam';
};

const waPortalLoginUrl = computed(() => {
    const targetCompanyId = waPortalReseller.value?.company_id || waPortalReseller.value?.customer?.company_id || null;
    if (targetCompanyId) {
        return buildCompanyPortalUrl(page.props, targetCompanyId, '/login?portal=reseller');
    }
    if (props.portalConfig?.login_url) return props.portalConfig.login_url;
    return buildCompanyPortalUrl(page.props, null, '/login?portal=reseller');
});

const waPortalHasAccount = computed(() => {
    return !!(waPortalReseller.value && (waPortalReseller.value.user || waPortalReseller.value.user_id));
});

const waPortalNormalizedPhone = computed(() => cleanPhoneForWa(waPortalForm.value.phone));

const waPortalIsPhoneValid = computed(() => {
    const p = waPortalNormalizedPhone.value;
    return p.length >= 9 && p.length <= 15;
});

const buildWaPortalMessage = () => {
    const reseller = waPortalReseller.value;
    if (!reseller) return '';

    const companyName = props.portalConfig?.company_name || 'VIRUZS';
    const companyPhone = (props.portalConfig?.company_phone || '').trim();
    const loginUrl = waPortalLoginUrl.value;
    const greeting = getIndonesianGreeting();
    const resellerName = reseller.customer?.name || reseller.user?.name || `Mitra Reseller #${reseller.id}`;
    const outletName = (reseller.outlet_name || '').trim();
    const isMaster = reseller.tier === 'master';
    const tierLabel = isMaster ? 'Master Biller / Distributor' : 'Mitra Loket & Reseller';
    const email = (waPortalForm.value.email || reseller.user?.email || '').trim();
    const includePassword = waPortalForm.value.mode === 'create_and_send' || waPortalForm.value.mode === 'reset_and_send';
    const password = (waPortalForm.value.password || '').trim();

    let msg = `🔐 *INFORMASI AKUN PORTAL RESELLER*\n`;
    msg += `🏢 *${companyName}*\n`;
    msg += `━━━━━━━━━━━━━━━━━━━━\n`;
    msg += `Selamat ${greeting} *${resellerName}*,\n`;
    msg += `Berikut informasi akun login Anda untuk mengakses *Portal Mitra Biller & Reseller* *${companyName}*:\n\n`;

    msg += `👤 *DETAIL LOGIN PORTAL:*\n`;
    msg += `• Link Login: ${loginUrl}\n`;
    msg += `• Portal: *Mitra Biller & Master*\n`;
    msg += `• Email / Username: \`${email || '-'}\`\n`;
    if (includePassword && password) {
        msg += `• Password: \`${password}\`\n`;
    } else {
        msg += `• Password: _Gunakan password akun Anda sebelumnya (hubungi admin jika lupa untuk reset password)_\n`;
    }
    msg += `• Tingkatan Mitra: *${tierLabel}*\n`;
    if (outletName) {
        msg += `• Nama Loket: *${outletName}*\n`;
    }
    if (isMaster && reseller.referral_code) {
        msg += `• Kode Referral Master: \`${reseller.referral_code}\`\n`;
    }

    const features = [];
    if (reseller.can_sell_vouchers !== false) {
        features.push('✓ Generate & jual voucher hotspot instan');
    }
    if (reseller.can_pay_bills !== false) {
        features.push('✓ Layani pembayaran tagihan internet pelanggan (Loket Biller)');
    }
    features.push('✓ Pantau saldo dompet, riwayat mutasi & pengajuan top up');
    if (isMaster) {
        features.push('✓ Kelola jaringan loket binaan & transfer saldo P2P');
    }

    msg += `\n📱 *Fasilitas di Portal Reseller:*\n`;
    msg += `${features.join('\n')}\n`;

    msg += `\n📌 *Cara Masuk Portal:*\n`;
    msg += `1. Klik link login di atas\n`;
    msg += `2. Pilih menu *Mitra Biller & Master*\n`;
    msg += `3. Masukkan Email & Password di atas lalu klik *Masuk sekarang*\n`;

    msg += `\n━━━━━━━━━━━━━━━━━━━━\n`;
    msg += `🔒 *Keamanan Akun:* Simpan informasi login ini dengan baik dan jangan bagikan password kepada pihak lain.`;
    if (companyPhone) {
        msg += `\n📞 Bantuan / Admin: *${companyPhone}*`;
    }

    return msg;
};

const syncWaPortalTemplate = (force = false) => {
    if (!showWaPortalModal.value) return;
    if (force || !waPortalCustomEdited.value) {
        waPortalForm.value.message = buildWaPortalMessage();
        if (force) {
            waPortalCustomEdited.value = false;
        }
    }
};

watch(
    () => [waPortalForm.value.mode, waPortalForm.value.email, waPortalForm.value.password],
    () => {
        if (!showWaPortalModal.value) return;
        syncWaPortalTemplate(false);
    }
);

const openWaPortalModal = (reseller) => {
    waPortalReseller.value = reseller;
    waPortalError.value = '';
    waPortalFeedback.value = null;
    waPortalCustomEdited.value = false;
    waPortalShowPassword.value = true;

    const hasAcc = !!(reseller.user || reseller.user_id);
    const defaultPhone = reseller.customer?.phone || reseller.user?.phone || '';
    const isInactive = !reseller.is_active || reseller.status === 'pending';

    waPortalForm.value = {
        phone: defaultPhone,
        mode: hasAcc ? 'send_only' : 'create_and_send',
        email: suggestResellerEmail(reseller),
        password: hasAcc ? '' : generateReadablePassword(),
        activate_reseller: isInactive,
        message: '',
    };

    showWaPortalModal.value = true;
    syncWaPortalTemplate(true);
};

const closeWaPortalModal = () => {
    if (waPortalSending.value) return;
    showWaPortalModal.value = false;
    waPortalReseller.value = null;
    waPortalError.value = '';
    waPortalFeedback.value = null;
    waPortalCustomEdited.value = false;
};

const setWaPortalMode = (mode) => {
    waPortalForm.value.mode = mode;
    waPortalError.value = '';
    if (mode === 'reset_and_send' && !waPortalForm.value.password) {
        waPortalForm.value.password = generateReadablePassword();
    }
    syncWaPortalTemplate(false);
};

const regenerateWaPortalPassword = () => {
    waPortalForm.value.password = generateReadablePassword();
    waPortalShowPassword.value = true;
    syncWaPortalTemplate(false);
};

const submitWaPortal = async (delivery) => {
    if (!waPortalReseller.value || waPortalSending.value) return;

    waPortalError.value = '';
    waPortalFeedback.value = null;

    if (!waPortalIsPhoneValid.value) {
        waPortalError.value = 'Nomor WhatsApp reseller tidak valid. Masukkan nomor WA aktif (contoh: 081234567890).';
        return;
    }

    const mode = waPortalForm.value.mode;
    const trimmedEmail = (waPortalForm.value.email || '').trim();
    const trimmedPassword = (waPortalForm.value.password || '').trim();

    if (mode === 'create_and_send') {
        if (!trimmedEmail || !trimmedEmail.includes('@')) {
            waPortalError.value = 'Email login yang valid wajib diisi untuk membuat akun portal.';
            return;
        }
        if (trimmedPassword.length < 6) {
            waPortalError.value = 'Password baru minimal 6 karakter.';
            return;
        }
    } else if (mode === 'reset_and_send') {
        if (trimmedEmail && !trimmedEmail.includes('@')) {
            waPortalError.value = 'Format email login tidak valid.';
            return;
        }
        if (trimmedPassword.length < 6) {
            waPortalError.value = 'Password baru minimal 6 karakter untuk reset password.';
            return;
        }
    }

    let waPopup = null;
    if (delivery === 'wa_link' && typeof window !== 'undefined') {
        waPopup = window.open('', '_blank');
    }

    waPortalSending.value = true;
    waPortalDeliveryActive.value = delivery;

    try {
        const { data } = await axios.post(
            route('resellers.send-portal-wa', waPortalReseller.value.id),
            {
                phone: waPortalForm.value.phone,
                mode,
                delivery,
                email: trimmedEmail || null,
                password: (mode === 'create_and_send' || mode === 'reset_and_send') ? trimmedPassword : null,
                activate_reseller: !!waPortalForm.value.activate_reseller,
                custom_message: (waPortalForm.value.message || '').trim() || null,
            }
        );

        const didMutateDb = data.account_action !== 'none' || !!data.activated;
        if (didMutateDb && waPortalReseller.value) {
            if (data.has_account) {
                waPortalReseller.value = {
                    ...waPortalReseller.value,
                    user_id: waPortalReseller.value.user_id || 1,
                    is_active: data.reseller_is_active,
                    status: data.reseller_is_active ? 'active' : waPortalReseller.value.status,
                    user: {
                        ...(waPortalReseller.value.user || {}),
                        email: data.email,
                    },
                };
            } else if (data.activated) {
                waPortalReseller.value = {
                    ...waPortalReseller.value,
                    is_active: true,
                    status: 'active',
                };
            }
            if (data.account_action === 'created' || data.account_action === 'reset') {
                // Pertahankan isi pesan yang sudah berisi password baru agar tetap bisa disalin/dikirim ulang tanpa reset ulang DB
                waPortalCustomEdited.value = true;
                if (data.composed_message) {
                    waPortalForm.value.message = data.composed_message;
                }
                waPortalForm.value.mode = 'send_only';
            }
            waPortalForm.value.activate_reseller = false;
            router.reload({ only: ['resellers', 'stats'], preserveScroll: true });
        }

        if (delivery === 'wa_link') {
            if (data.wa_url) {
                if (waPopup && !waPopup.closed) {
                    waPopup.location.href = data.wa_url;
                } else {
                    window.open(data.wa_url, '_blank');
                }
            } else if (waPopup && !waPopup.closed) {
                waPopup.close();
            }

            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: data.message || 'WhatsApp dibuka dengan info akun portal!',
                showConfirmButton: false,
                timer: 3200,
            });

            waPortalFeedback.value = {
                type: 'success',
                message: data.message || 'Pesan WhatsApp akun portal berhasil disiapkan dan dibuka.',
                wa_url: data.wa_url,
                account_action: data.account_action,
                activated: data.activated,
            };
        } else if (data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Terkirim via WhatsApp!',
                text: data.message,
                confirmButtonColor: '#059669',
            });
            showWaPortalModal.value = false;
            waPortalReseller.value = null;
        } else if (data.gateway_offline) {
            waPortalFeedback.value = {
                type: 'gateway_offline',
                message: data.message || 'WA Gateway sedang offline. Klik tombol di bawah untuk mengirim via WhatsApp Web/App.',
                wa_url: data.wa_url,
                account_action: data.account_action,
                activated: data.activated,
            };
        } else {
            waPortalError.value = data.message || 'Gagal mengirim pesan WhatsApp.';
        }
    } catch (error) {
        if (waPopup && !waPopup.closed) {
            waPopup.close();
        }
        const resp = error?.response?.data;
        if (resp?.errors) {
            waPortalError.value = Object.values(resp.errors).flat().join(' ');
        } else {
            waPortalError.value = resp?.message || 'Terjadi kesalahan saat memproses pengiriman WhatsApp.';
        }
    } finally {
        waPortalSending.value = false;
        waPortalDeliveryActive.value = '';
    }
};

// ==========================================
// Modal Buat Akun Reseller / Master Biller Baru
// ==========================================
const showCreateResellerModal = ref(false);
const limitNewResellerVouchers = ref(false);

const createResellerForm = useForm({
    name: '',
    outlet_name: '',
    email: '',
    phone: '',
    password: '',
    tier: 'regular',
    parent_id: '',
    balance: 20000,
    defer_initial_deposit: false,
    override_fee: '',
    area_id: '',
    can_sell_vouchers: false,
    voucher_payment_scheme: 'flexible',
    can_pay_bills: true,
    voucher_profile_ids: [],
});

const formatRupiahNumber = (val) => Number(val || 0).toLocaleString('id-ID');

const generateRandomResellerPassword = () => {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    let res = '';
    for (let i = 0; i < 8; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    createResellerForm.password = res;
};

const getMinDepositByFlags = (tier, canPay, canVch) => {
    if (tier === 'master') return Number(props.resellerSettings?.biller_min_deposit ?? 1000000);
    if (canPay && canVch) return Number(props.resellerSettings?.biller_reseller_min_deposit ?? 300000);
    if (canPay) return Number(props.resellerSettings?.biller_regular_min_deposit ?? 200000);
    return Number(props.resellerSettings?.reseller_min_deposit ?? 20000);
};

const resolveCreatePartnerLabel = computed(() => {
    const key = getPartnerTypeKey({
        tier: createResellerForm.tier,
        can_pay_bills: createResellerForm.can_pay_bills,
        can_sell_vouchers: createResellerForm.can_sell_vouchers,
    });
    if (props.partnerTypes?.[key]?.label) return props.partnerTypes[key].label;
    if (key === 'master_biller') return 'Master Biller';
    if (key === 'biller_reseller') return 'Biller + Reseller';
    if (key === 'biller') return 'Loket Biller';
    return 'Reseller Voucher';
});

const resolveCreateMinDeposit = computed(() =>
    getMinDepositByFlags(createResellerForm.tier, createResellerForm.can_pay_bills, createResellerForm.can_sell_vouchers)
);

const createBalanceValidationMessage = computed(() => {
    if (createResellerForm.defer_initial_deposit) return '';
    const min = Number(resolveCreateMinDeposit.value || 0);
    const val = Number(createResellerForm.balance || 0);
    if (min <= 0) return '';
    if (createResellerForm.tier === 'master' && val < min) {
        return `Saldo modal awal ${resolveCreatePartnerLabel.value} minimal Rp ${formatRupiahNumber(min)} (atau centang opsi 'Isi saldo menyusul nanti').`;
    }
    if (createResellerForm.tier !== 'master' && val > 0 && val < min) {
        return `Saldo modal awal ${resolveCreatePartnerLabel.value} minimal Rp ${formatRupiahNumber(min)} (atau isi 0 / centang 'Isi saldo menyusul nanti').`;
    }
    return '';
});

const openCreateResellerModal = () => {
    createResellerForm.name = '';
    createResellerForm.outlet_name = '';
    createResellerForm.email = '';
    createResellerForm.phone = '';
    createResellerForm.password = 'reseller123';
    createResellerForm.tier = 'regular';
    createResellerForm.parent_id = '';
    createResellerForm.can_sell_vouchers = Boolean(props.resellerSettings?.reseller_feature_vouchers_enabled ?? false);
    createResellerForm.voucher_payment_scheme = 'flexible';
    createResellerForm.can_pay_bills = Boolean(props.resellerSettings?.reseller_feature_billing_enabled ?? true);
    createResellerForm.defer_initial_deposit = false;
    createResellerForm.balance = getMinDepositByFlags('regular', createResellerForm.can_pay_bills, createResellerForm.can_sell_vouchers);
    createResellerForm.override_fee = '';
    createResellerForm.area_id = '';
    createResellerForm.voucher_profile_ids = [];
    createResellerForm.clearErrors();
    limitNewResellerVouchers.value = false;
    showCreateResellerModal.value = true;
};

watch(
    () => [createResellerForm.tier, createResellerForm.can_pay_bills, createResellerForm.can_sell_vouchers],
    ([newTier, newPay, newVch], [oldTier, oldPay, oldVch]) => {
        if (!showCreateResellerModal.value) return;
        if (newTier === 'master') {
            createResellerForm.parent_id = '';
        }
        if (createResellerForm.defer_initial_deposit) return;
        const prevDefault = getMinDepositByFlags(oldTier, oldPay, oldVch);
        const nextDefault = getMinDepositByFlags(newTier, newPay, newVch);
        if (!createResellerForm.balance || Number(createResellerForm.balance) === prevDefault || (newTier === 'master' && Number(createResellerForm.balance) < nextDefault)) {
            createResellerForm.balance = nextDefault;
        }
    }
);

watch(
    () => createResellerForm.defer_initial_deposit,
    (deferred) => {
        if (!showCreateResellerModal.value) return;
        if (deferred) {
            createResellerForm.balance = 0;
        } else if (Number(createResellerForm.balance || 0) < Number(resolveCreateMinDeposit.value || 0)) {
            createResellerForm.balance = Number(resolveCreateMinDeposit.value || 0);
        }
    }
);

const toggleLimitNewResellerVouchers = () => {
    limitNewResellerVouchers.value = !limitNewResellerVouchers.value;
    if (!limitNewResellerVouchers.value) {
        createResellerForm.voucher_profile_ids = [];
    } else if (createResellerForm.voucher_profile_ids.length === 0) {
        createResellerForm.voucher_profile_ids = (props.voucherProfiles || []).map(p => p.id);
    }
};

const submitCreateReseller = () => {
    if (createBalanceValidationMessage.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Saldo Modal Awal Belum Memenuhi Syarat',
            text: createBalanceValidationMessage.value,
            confirmButtonColor: '#0f172a',
        });
        return;
    }

    const createdSnapshot = {
        name: createResellerForm.name,
        email: createResellerForm.email,
        password: createResellerForm.password,
        phone: createResellerForm.phone,
        tier: createResellerForm.tier,
        label: resolveCreatePartnerLabel.value,
    };

    createResellerForm.post(route('resellers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showCreateResellerModal.value = false;
            const loginUrl = props.portalConfig?.login_url || `${currentAppOrigin.value}/login?portal=reseller`;
            const credentialsText = `Halo ${createdSnapshot.name},\nAkun kemitraan *${createdSnapshot.label}* Anda telah aktif!\n\n🔗 Portal Login: ${loginUrl}\n📧 Email: ${createdSnapshot.email}\n🔑 Password: ${createdSnapshot.password}\n\nSilakan login & jaga kerahasiaan akun Anda. Terima kasih!`;
            const cleanWa = cleanPhoneForWa(createdSnapshot.phone);

            Swal.fire({
                icon: 'success',
                title: 'Akun Reseller Berhasil Dibuat!',
                html: `<div class="text-left text-xs bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1">
                    <div><span class="text-slate-500">Mitra:</span> <b class="text-slate-900">${createdSnapshot.name}</b> (${createdSnapshot.label})</div>
                    <div><span class="text-slate-500">Email:</span> <b class="font-mono text-slate-900">${createdSnapshot.email}</b></div>
                    <div><span class="text-slate-500">Password:</span> <b class="font-mono text-emerald-700">${createdSnapshot.password}</b></div>
                </div>
                <p class="text-[11px] text-slate-500 mt-2.5">Mitra dapat langsung login ke portal kemitraan loket/reseller.</p>`,
                showCancelButton: true,
                showDenyButton: Boolean(cleanWa),
                confirmButtonColor: '#0f172a',
                denyButtonColor: '#059669',
                cancelButtonColor: '#64748b',
                confirmButtonText: '📋 Salin Info Login',
                denyButtonText: '💬 Kirim ke WhatsApp',
                cancelButtonText: 'Tutup',
            }).then((result) => {
                if (result.isConfirmed) {
                    copyToClipboard(credentialsText, 'Info Login Reseller');
                } else if (result.isDenied && cleanWa) {
                    window.open(`https://api.whatsapp.com/send?phone=${cleanWa}&text=${encodeURIComponent(credentialsText)}`, '_blank');
                }
            });
        },
        onError: (err) => {
            const firstErr = Object.values(err || {})[0] || 'Gagal membuat akun reseller.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Membuat Akun',
                text: firstErr,
                confirmButtonColor: '#0f172a'
            });
        }
    });
};

onMounted(() => {
    window.addEventListener('scroll', handleWindowChange, { passive: true });
    window.addEventListener('resize', handleWindowChange);
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleWindowChange);
    window.removeEventListener('resize', handleWindowChange);
});
</script>

<template>
    <Head title="Kemitraan Reseller & Master Biller" />

    <AppLayout 
        title="Kemitraan Reseller & Master Biller" 
        subtitle="Kelola dompet saldo, distributor Master Biller, jaringan loket binaan, dan kredensial login"
    >
        <div class="w-full max-w-7xl mx-auto min-w-0 space-y-3.5 pb-10">
            <!-- Executive Compact Action Bar -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/85 dark:border-slate-700/80 px-4 py-2.5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-slate-900 dark:bg-indigo-600 text-amber-300 dark:text-white flex items-center justify-center text-sm shrink-0 shadow-2xs">
                        👑
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-sm font-extrabold text-slate-900 dark:text-white tracking-tight truncate">Ekosistem Multi-Tier Reseller</h2>
                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border border-slate-200/80 dark:border-slate-700">
                                <span class="text-emerald-600 dark:text-emerald-400">{{ stats.active || 0 }} Aktif</span>
                                <span class="text-slate-300 dark:text-slate-600">&bull;</span>
                                <span class="text-rose-500 dark:text-rose-400">{{ stats.inactive || 0 }} Nonaktif</span>
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Dompet saldo, distributor Master Biller, jaringan loket binaan &amp; akses portal.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap w-full sm:w-auto shrink-0">
                    <!-- Buat Akun Reseller Baru Langsung -->
                    <button
                        v-if="canCreateReseller"
                        type="button"
                        @click="openCreateResellerModal"
                        class="flex-1 sm:flex-initial justify-center px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold shadow-xs shadow-emerald-600/20 flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap active:scale-95"
                        title="Buat akun login mitra reseller atau Master Biller baru secara instan"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                        <span>Buat Akun Reseller Baru</span>
                    </button>

                    <!-- Tombol Modal Salin Link Pendaftaran Mandiri -->
                    <button 
                        type="button" 
                        @click="openShareLinkModal" 
                        class="flex-1 sm:flex-initial justify-center px-3 py-1.5 bg-emerald-50/90 hover:bg-emerald-100 dark:bg-emerald-950/50 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/90 dark:border-emerald-800 rounded-xl text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap active:scale-95"
                        title="Bagikan atau salin link pendaftaran mandiri calon mitra"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                        <span>Link Daftar Mandiri</span>
                    </button>

                    <!-- Tambah dari Booking Pelanggan -->
                    <Link 
                        href="/customers/booking" 
                        class="flex-1 sm:flex-initial justify-center px-3 py-1.5 bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white rounded-xl text-xs font-bold shadow-xs flex items-center gap-1.5 transition-all whitespace-nowrap cursor-pointer active:scale-95"
                        title="Daftarkan pelanggan aktif menjadi reseller dari menu Booking"
                    >
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                        <span>Tambah dari Booking</span>
                    </Link>
                </div>
            </div>

            <!-- 4 Horizontal Split-Rail Telemetry KPI Tiles -->
            <div class="ws-kpi-compact grid grid-cols-2 xl:grid-cols-4 gap-2.5">
                <!-- Total Mitra -->
                <button
                    type="button"
                    @click="setTierFilter('all')"
                    class="text-left cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5"
                    :class="tierFilter === 'all'
                        ? 'bg-indigo-50/75 dark:bg-indigo-950/35 border-indigo-300 dark:border-indigo-600 ring-1 ring-indigo-500/30 shadow-xs'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-indigo-300 dark:hover:border-indigo-600 shadow-2xs hover:shadow-sm'"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-indigo-500 to-blue-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400 leading-none truncate">Total Mitra</div>
                        <div class="text-[16px] sm:text-[18px] font-black text-slate-900 dark:text-white tracking-tight leading-tight tabular-nums mt-0.5">{{ stats.total || 0 }}</div>
                        <div class="text-[10px] font-semibold mt-0.5 flex items-center gap-1.5 truncate">
                            <span class="text-emerald-600 dark:text-emerald-400">{{ stats.active || 0 }} Aktif</span>
                            <span class="text-slate-300 dark:text-slate-600">&bull;</span>
                            <span class="text-rose-500 dark:text-rose-400">{{ stats.inactive || 0 }} Nonaktif</span>
                        </div>
                    </div>
                    <div class="w-7 h-7 rounded-lg bg-indigo-50 dark:bg-indigo-950/70 text-indigo-600 dark:text-indigo-400 flex items-center justify-center text-xs shrink-0">🏪</div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-indigo-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </button>

                <!-- Master Biller -->
                <button
                    type="button"
                    @click="setTierFilter('master')"
                    class="text-left cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5"
                    :class="tierFilter === 'master'
                        ? 'bg-amber-50/85 dark:bg-amber-950/40 border-amber-400 dark:border-amber-500 ring-1 ring-amber-500/30 shadow-xs'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-amber-300 dark:hover:border-amber-600 shadow-2xs hover:shadow-sm'"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-amber-400 to-orange-500 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-amber-700/80 dark:text-amber-400 leading-none truncate">Master Biller</div>
                        <div class="text-[16px] sm:text-[18px] font-black text-amber-700 dark:text-amber-300 tracking-tight leading-tight tabular-nums mt-0.5">{{ stats.master || 0 }}</div>
                        <div class="text-[10px] text-slate-400 dark:text-slate-400 font-medium mt-0.5 truncate">Distributor modal binaan</div>
                    </div>
                    <div class="w-7 h-7 rounded-lg bg-amber-50 dark:bg-amber-950/70 text-amber-600 dark:text-amber-300 flex items-center justify-center text-xs shrink-0">👑</div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-amber-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </button>

                <!-- Reseller Biasa -->
                <button
                    type="button"
                    @click="setTierFilter('regular')"
                    class="text-left cursor-pointer rounded-xl px-3 py-2 min-w-0 border transition-all duration-200 relative overflow-hidden group flex items-center gap-2.5"
                    :class="tierFilter === 'regular'
                        ? 'bg-violet-50/85 dark:bg-violet-950/40 border-violet-400 dark:border-violet-500 ring-1 ring-violet-500/30 shadow-xs'
                        : 'bg-white dark:bg-slate-900 border-slate-200/85 dark:border-slate-700/80 hover:border-violet-300 dark:hover:border-violet-600 shadow-2xs hover:shadow-sm'"
                >
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-violet-500 to-purple-600 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-400 leading-none truncate">Mitra Loket Biasa</div>
                        <div class="text-[16px] sm:text-[18px] font-black text-slate-900 dark:text-white tracking-tight leading-tight tabular-nums mt-0.5">{{ stats.regular || 0 }}</div>
                        <div class="text-[10px] text-slate-400 dark:text-slate-400 font-medium mt-0.5 truncate">Loket voucher &amp; tagihan</div>
                    </div>
                    <div class="w-7 h-7 rounded-lg bg-violet-50 dark:bg-violet-950/70 text-violet-600 dark:text-violet-300 flex items-center justify-center text-xs shrink-0">🎫</div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-11 h-11 rounded-full bg-violet-500 opacity-[0.06] group-hover:opacity-[0.12] transition-opacity"></span>
                </button>

                <!-- Total Saldo Beredar (Executive Dark Spotlight) -->
                <div class="rounded-xl px-3 py-2 min-w-0 border bg-slate-900 dark:bg-slate-950 border-slate-800 dark:border-slate-700/90 shadow-xs relative overflow-hidden group flex items-center gap-2.5">
                    <span class="w-1 h-8 group-hover:h-10 rounded-full bg-gradient-to-b from-emerald-400 to-teal-400 shrink-0 transition-all"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400 leading-none truncate">Total Saldo Beredar</div>
                        <div class="text-[15px] sm:text-[17px] font-black text-white tracking-tight leading-tight tabular-nums truncate mt-0.5">
                            Rp {{ Number(stats.total_balance || 0).toLocaleString('id-ID') }}
                        </div>
                        <div class="text-[10px] text-emerald-400/90 font-medium mt-0.5 truncate">Saldo aktif di dompet mitra</div>
                    </div>
                    <div class="w-7 h-7 rounded-lg bg-emerald-500/15 text-emerald-300 border border-emerald-400/20 flex items-center justify-center text-xs shrink-0">💰</div>
                    <span class="pointer-events-none absolute -right-3 -bottom-3 w-12 h-12 rounded-full bg-emerald-400 opacity-[0.12] group-hover:opacity-[0.2] transition-opacity"></span>
                </div>
            </div>

            <!-- Filter & Search Bar (Collapsible) -->
            <CollapsibleFilterPanel
                :active-count="(statusFilter !== 'all' ? 1 : 0) + (balanceFilter !== 'all' ? 1 : 0) + (areaFilter !== 'all' ? 1 : 0)"
                :show-reset="isFilterActive"
                @reset="resetAllFilters"
            >
                <template #toolbar>
                    <!-- Tier Filter Tabs -->
                    <div class="flex items-center p-1 bg-slate-100/90 dark:bg-slate-900/70 rounded-xl gap-1 overflow-x-auto max-w-full overscroll-x-contain border border-slate-200/70 dark:border-slate-700/80">
                        <button 
                            type="button" 
                            @click="setTierFilter('all')" 
                            :class="tierFilter === 'all' ? 'bg-slate-900 dark:bg-indigo-600 text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-semibold'"
                            class="px-2.5 py-1 rounded-lg text-[11.5px] transition-all cursor-pointer whitespace-nowrap shrink-0 flex items-center gap-1.5"
                        >
                            <span>Semua Mitra</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="tierFilter === 'all' ? 'bg-white/20 text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">{{ stats.total || 0 }}</span>
                        </button>
                        <button 
                            type="button" 
                            @click="setTierFilter('master')" 
                            :class="tierFilter === 'master' ? 'bg-amber-500 text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-semibold'"
                            class="px-2.5 py-1 rounded-lg text-[11.5px] transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap shrink-0"
                        >
                            <span>👑 Master Biller</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="tierFilter === 'master' ? 'bg-amber-600 text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">{{ stats.master || 0 }}</span>
                        </button>
                        <button 
                            type="button" 
                            @click="setTierFilter('regular')" 
                            :class="tierFilter === 'regular' ? 'bg-indigo-600 text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white font-semibold'"
                            class="px-2.5 py-1 rounded-lg text-[11.5px] transition-all flex items-center gap-1.5 cursor-pointer whitespace-nowrap shrink-0"
                        >
                            <span>🏪 Loket Biasa</span>
                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] leading-none tabular-nums" :class="tierFilter === 'regular' ? 'bg-indigo-700 text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">{{ stats.regular || 0 }}</span>
                        </button>
                    </div>

                    <!-- Search Input -->
                    <div class="relative flex-1 min-w-[200px] lg:max-w-xs">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-gray-400">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input 
                            v-model="search" 
                            type="text" 
                            class="block w-full pl-9 pr-3 py-1.5 border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 rounded-xl focus:ring-amber-500 focus:border-amber-500 text-xs text-gray-900 dark:text-white placeholder-gray-400 transition-colors" 
                            placeholder="Cari nama, konter/outlet, WA, referral..." 
                        />
                    </div>
                </template>

                <template #filters>
                    <div class="flex items-center gap-3 flex-wrap text-xs">
                        <!-- Status Filter -->
                        <div class="flex items-center gap-1.5">
                            <span class="text-gray-500 dark:text-gray-400 font-semibold text-[11px]">Status:</span>
                            <select 
                                v-model="statusFilter" 
                                @change="applyFilter" 
                                class="py-1.5 px-2.5 rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-800 dark:text-gray-200 text-xs focus:ring-amber-500 focus:border-amber-500"
                            >
                                <option value="all">Semua Status</option>
                                <option value="active">🟢 Aktif Saja</option>
                                <option value="inactive">🔴 Nonaktif</option>
                            </select>
                        </div>

                        <!-- Saldo Filter -->
                        <div class="flex items-center gap-1.5">
                            <span class="text-gray-500 dark:text-gray-400 font-semibold text-[11px]">Saldo:</span>
                            <select 
                                v-model="balanceFilter" 
                                @change="applyFilter" 
                                class="py-1.5 px-2.5 rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-800 dark:text-gray-200 text-xs focus:ring-amber-500 focus:border-amber-500"
                            >
                                <option value="all">Semua Saldo</option>
                                <option value="positive">💰 Memiliki Saldo (&gt; Rp 0)</option>
                                <option value="zero">⚪ Saldo Nol (Rp 0)</option>
                            </select>
                        </div>

                        <!-- Area Filter -->
                        <div v-if="areas && areas.length > 0" class="flex items-center gap-1.5">
                            <span class="text-gray-500 dark:text-gray-400 font-semibold text-[11px]">Area:</span>
                            <select 
                                v-model="areaFilter" 
                                @change="applyFilter" 
                                class="py-1.5 px-2.5 rounded-lg border border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-800 dark:text-gray-200 text-xs focus:ring-amber-500 focus:border-amber-500 max-w-[170px] truncate"
                            >
                                <option value="all">Semua Area</option>
                                <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>
                        </div>
                    </div>
                </template>
            </CollapsibleFilterPanel>

            <!-- Table of Resellers -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xs border border-slate-200/85 dark:border-slate-700/80 overflow-hidden min-w-0">
                <div class="overflow-x-auto w-full overscroll-x-contain">
                    <table class="min-w-full divide-y divide-slate-200/80 dark:divide-slate-700/80">
                        <thead class="bg-slate-50/85 dark:bg-slate-900/70">
                            <tr>
                                <th class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Mitra &amp; Tingkatan</th>
                                <th class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Sponsor / Master</th>
                                <th class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Loket Binaan</th>
                                <th class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Saldo Dompet</th>
                                <th class="px-4 py-2.5 text-left text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Status</th>
                                <th class="px-4 py-2.5 text-right text-[10.5px] font-bold text-slate-500 dark:text-slate-400 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="bg-white dark:bg-slate-900 divide-y divide-slate-100 dark:divide-slate-800">
                            <tr v-for="reseller in resellers.data" :key="reseller.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors">
                                <!-- Mitra & Tingkatan -->
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex items-start gap-3">
                                        <div :class="['w-9 h-9 rounded-xl flex items-center justify-center text-xs font-bold text-white shrink-0 shadow-2xs', reseller.tier === 'master' ? 'bg-gradient-to-tr from-amber-600 to-yellow-500' : getAvatarColor(reseller.customer?.name || reseller.user?.name || 'R')]">
                                            {{ reseller.tier === 'master' ? '👑' : (reseller.customer?.name || reseller.user?.name || 'R').charAt(0).toUpperCase() }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <Link v-if="reseller.customer" :href="`/customers/${reseller.customer.id}`" class="text-sm font-bold text-gray-900 dark:text-white hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                                                    {{ reseller.customer.name }}
                                                </Link>
                                                <span v-else-if="reseller.user" class="text-sm font-bold text-gray-900 dark:text-white">
                                                    {{ reseller.user.name }}
                                                </span>
                                                <span v-else class="text-sm text-red-500 font-bold">Tanpa Akun</span>

                                                <!-- Partner Type / Status Badge -->
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-black border shadow-2xs uppercase" :class="getPartnerBadgeClass(reseller)">
                                                    {{ reseller.tier === 'master' ? '👑 ' : '🏪 ' }}{{ getPartnerStatusLabel(reseller) }}
                                                </span>
                                                <span v-if="reseller.voucher_payment_scheme === 'consignment'" class="px-2 py-0.5 rounded-full text-[10px] font-black border shadow-2xs bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border-sky-200 dark:border-sky-800">
                                                    🤝 Wajib Konsinyasi
                                                </span>
                                            </div>

                                            <!-- Nama Konter / Outlet (Tampil di Voucher) -->
                                            <div v-if="reseller.outlet_name" class="mt-1 flex items-center gap-1">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md bg-indigo-50 dark:bg-indigo-950/70 text-indigo-700 dark:text-indigo-300 text-[11px] font-bold border border-indigo-200/80 dark:border-indigo-800">
                                                    🏪 {{ reseller.outlet_name }}
                                                </span>
                                            </div>

                                            <!-- Referral Code for Master -->
                                            <div v-if="reseller.tier === 'master' && reseller.referral_code" class="mt-1 flex items-center gap-1.5">
                                                <span class="text-[10px] font-semibold text-gray-500 dark:text-gray-400">Ref:</span>
                                                <code class="px-1.5 py-0.5 rounded bg-amber-50 dark:bg-amber-950/80 text-amber-900 dark:text-amber-300 font-mono text-[11px] font-bold border border-amber-200 dark:border-amber-800">{{ reseller.referral_code }}</code>
                                            </div>

                                            <div class="text-xs text-gray-500 dark:text-gray-400 mt-0.5 flex items-center gap-2 flex-wrap">
                                                <span v-if="reseller.customer?.areaModel?.name || reseller.customer?.area" class="text-[11px] font-medium text-slate-600 dark:text-slate-300 flex items-center gap-0.5">
                                                    📍 {{ reseller.customer?.areaModel?.name || reseller.customer?.area }}
                                                </span>
                                                <span v-if="reseller.customer?.phone || reseller.user?.phone" class="font-mono">{{ reseller.customer?.phone || reseller.user?.phone }}</span>
                                                <a 
                                                    v-if="reseller.customer?.phone || reseller.user?.phone" 
                                                    :href="`https://api.whatsapp.com/send?phone=${cleanPhoneForWa(reseller.customer?.phone || reseller.user?.phone)}`" 
                                                    target="_blank" 
                                                    class="inline-flex items-center gap-0.5 text-[10px] text-emerald-600 dark:text-emerald-400 font-bold hover:underline"
                                                >
                                                    <span>💬 WA</span>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </td>

                                <!-- Master / Sponsor -->
                                <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-600 dark:text-slate-300">
                                    <div v-if="reseller.master" class="flex flex-col">
                                        <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1">
                                            <span>👑</span>
                                            {{ reseller.master.customer?.name || reseller.master.user?.name || ('Master #' + reseller.master.id) }}
                                        </span>
                                        <span class="text-[10px] text-slate-400 font-mono">Ref: {{ reseller.master.referral_code || '-' }}</span>
                                    </div>
                                    <span v-else-if="reseller.tier === 'master'" class="text-[11px] font-semibold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 rounded border border-amber-200 dark:border-amber-800">
                                        Distributor Utama
                                    </span>
                                    <span v-else class="text-slate-400 italic">Mandiri (Tanpa Sponsor)</span>
                                </td>

                                <!-- Loket Binaan (Downlines) -->
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div v-if="reseller.tier === 'master'">
                                        <button 
                                            type="button" 
                                            @click="openDownlinesModal(reseller)"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 bg-amber-50 dark:bg-amber-950/50 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-800 dark:text-amber-300 rounded-lg text-xs font-bold border border-amber-200 dark:border-amber-800 transition-colors cursor-pointer"
                                            title="Klik untuk melihat daftar loket binaan"
                                        >
                                            <span>👥</span>
                                            <span>{{ reseller.downlines_count || 0 }} Loket</span>
                                            <span class="text-[10px] text-amber-600 dark:text-amber-400 underline">Lihat</span>
                                        </button>
                                    </div>
                                    <span v-else class="text-xs text-slate-400">-</span>
                                </td>

                                <!-- Saldo Dompet -->
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="text-[13px] font-extrabold text-slate-900 dark:text-white tabular-nums">
                                        Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}
                                    </div>
                                    <div v-if="Number(reseller.balance || 0) > 0" class="text-[10px] text-emerald-600 dark:text-emerald-400 font-semibold mt-0.5">
                                        &bull; Saldo Aktif
                                    </div>
                                </td>

                                <!-- Status Akses -->
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="flex flex-col gap-1">
                                        <span v-if="reseller.is_active" class="px-2 py-0.5 inline-flex text-[11px] leading-4 font-bold rounded-full bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800 w-fit">
                                            Aktif
                                        </span>
                                        <span v-else class="px-2 py-0.5 inline-flex text-[11px] leading-4 font-bold rounded-full bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800 w-fit">
                                            Nonaktif
                                        </span>
                                        <span v-if="reseller.customer && reseller.customer.status !== 'active'" class="text-[10px] text-amber-600 dark:text-amber-400 font-semibold">
                                            Pelanggan: {{ reseller.customer.status }}
                                        </span>
                                    </div>
                                </td>

                                <!-- Aksi -->
                                <td class="px-4 py-3 whitespace-nowrap text-right text-sm font-medium">
                                    <div class="flex items-center justify-end gap-2">
                                        <!-- Tombol Cepat Isi Saldo Resmi (Arahkan ke Permintaan Isi Saldo) -->
                                        <Link
                                            :href="route('reseller-requests.index')"
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 dark:hover:bg-emerald-900/60 border border-emerald-200 dark:border-emerald-800 rounded-lg text-xs font-bold transition-colors cursor-pointer"
                                            title="Isi Saldo Resmi (Tunai / Transfer / Kasbon) via Permintaan Isi Saldo"
                                        >
                                            <svg class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span>Isi Saldo</span>
                                        </Link>

                                        <!-- Tombol Dropdown Menu Aksi -->
                                        <button 
                                            type="button" 
                                            @click.stop="toggleDropdown($event, reseller)" 
                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 bg-white dark:bg-slate-700 hover:bg-slate-50 dark:hover:bg-slate-650 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-600 rounded-lg transition-all shadow-2xs text-xs font-bold cursor-pointer"
                                            :class="{ 'ring-2 ring-amber-500 bg-amber-50 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 border-amber-300': activeDropdownRow?.id === reseller.id }"
                                            title="Pilihan Aksi Lengkap"
                                        >
                                            <span>Aksi</span>
                                            <svg class="w-3.5 h-3.5 text-slate-400 transition-transform duration-200" :class="{ 'rotate-180 text-amber-600': activeDropdownRow?.id === reseller.id }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="resellers.data.length === 0">
                                <td colspan="6" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center justify-center">
                                        <div class="bg-gray-100 dark:bg-slate-700 rounded-full p-3 mb-3">
                                            <svg class="w-8 h-8 text-gray-400 dark:text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M12 4v16m8-8H4"/></svg>
                                        </div>
                                        <h3 class="text-sm font-bold text-gray-900 dark:text-white">Tidak ada data mitra</h3>
                                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Sesuaikan filter atau tambah mitra baru dari Booking Pelanggan / Form Pendaftaran.</p>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                
                <!-- Modern Inertia Pagination -->
                <div class="px-4 py-3 bg-slate-50/80 dark:bg-slate-900/70 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row items-center justify-between gap-2.5 text-xs">
                    <div class="text-slate-600 dark:text-slate-400 font-medium">
                        Menampilkan <span class="font-bold text-slate-900 dark:text-white">{{ resellers.from || 0 }}</span> - <span class="font-bold text-slate-900 dark:text-white">{{ resellers.to || 0 }}</span> dari <span class="font-bold text-slate-900 dark:text-white">{{ resellers.total || 0 }}</span> mitra
                    </div>
                    <div v-if="resellers.links && resellers.links.length > 3" class="flex flex-wrap gap-1">
                        <template v-for="(link, p) in resellers.links" :key="p">
                            <div 
                                v-if="link.url === null" 
                                class="px-2.5 py-1 text-xs text-slate-400 dark:text-slate-500 border border-slate-200 dark:border-slate-700 rounded-lg bg-slate-50 dark:bg-slate-800" 
                                v-html="link.label" 
                            />
                            <Link 
                                v-else 
                                :href="link.url" 
                                preserve-scroll 
                                preserve-state 
                                class="px-2.5 py-1 text-xs border rounded-lg hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors font-medium" 
                                :class="{ 'bg-slate-900 dark:bg-indigo-600 border-slate-900 dark:border-indigo-600 text-white font-bold': link.active, 'border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300': !link.active }" 
                                v-html="link.label" 
                            />
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- ========================================================================= -->
        <!-- FLOATING ACTION DROPDOWN MENU                                             -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div v-if="activeDropdownRow" class="fixed inset-0 z-[120]" @click="closeDropdown" @contextmenu.prevent="closeDropdown">
                <div 
                    :style="{ top: `${dropdownPos.top}px`, left: `${dropdownPos.left}px` }"
                    class="fixed w-72 max-w-[calc(100vw-20px)] max-h-[calc(100vh-20px)] overflow-y-auto bg-white/95 dark:bg-slate-800/95 backdrop-blur-md rounded-2xl shadow-2xl border border-slate-200/80 dark:border-slate-700 py-1.5 z-[121] text-xs divide-y divide-slate-100 dark:divide-slate-700 animate-fade-in-up"
                    @click.stop
                >
                    <!-- Header Info Reseller -->
                    <div class="px-3.5 py-2.5 bg-slate-50/90 dark:bg-slate-900/60 -mt-1.5 rounded-t-2xl border-b border-slate-100 dark:border-slate-700 mb-1">
                        <div class="flex items-center gap-2.5">
                            <div :class="['w-8 h-8 rounded-full flex items-center justify-center text-xs font-bold text-white shrink-0 shadow-2xs', activeDropdownRow.tier === 'master' ? 'bg-amber-500' : getAvatarColor(activeDropdownRow.customer?.name || activeDropdownRow.user?.name || 'R')]">
                                {{ activeDropdownRow.tier === 'master' ? '👑' : (activeDropdownRow.customer?.name || activeDropdownRow.user?.name || 'R').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-slate-900 dark:text-white truncate text-xs">{{ activeDropdownRow.customer?.name || activeDropdownRow.user?.name || 'Reseller' }}</div>
                                <div class="flex items-center gap-1.5 text-[10px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                    <span class="font-bold text-emerald-600 dark:text-emerald-400">Rp {{ Number(activeDropdownRow.balance || 0).toLocaleString('id-ID') }}</span>
                                    <span>&bull;</span>
                                    <span :class="activeDropdownRow.is_active ? 'text-green-600 dark:text-green-400 font-bold' : 'text-red-500 font-bold'">{{ activeDropdownRow.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Grup 1: Promosi Tier & Loket Binaan -->
                    <div class="py-1">
                        <!-- Toggle Master / Regular -->
                        <button 
                            type="button" 
                            @click="toggleTier(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-amber-50/80 dark:hover:bg-amber-950/40 hover:text-amber-800 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-amber-50 dark:bg-amber-950 group-hover:bg-amber-100 flex items-center justify-center shrink-0 text-amber-600">
                                👑
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-amber-800 dark:group-hover:text-amber-300">
                                    {{ activeDropdownRow.tier === 'master' ? 'Kembalikan ke Regular' : 'Jadikan Master Biller' }}
                                </span>
                                <p class="text-[10px] text-slate-400 group-hover:text-amber-600 font-normal leading-tight">
                                    {{ activeDropdownRow.tier === 'master' ? 'Ubah status jadi loket reguler biasa' : 'Beri hak distribusi saldo & kode referral' }}
                                </p>
                            </div>
                        </button>

                        <!-- Lihat Loket Binaan jika Master -->
                        <button 
                            v-if="activeDropdownRow.tier === 'master'"
                            type="button" 
                            @click="openDownlinesModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-blue-50/80 dark:hover:bg-blue-950/40 hover:text-blue-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 dark:bg-blue-950 group-hover:bg-blue-100 flex items-center justify-center shrink-0 text-blue-600">
                                👥
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-blue-700 dark:group-hover:text-blue-300">Lihat Loket Binaan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">{{ activeDropdownRow.downlines_count || 0 }} sub-reseller terdaftar</p>
                            </div>
                        </button>
                    </div>

                    <!-- Grup 2: Kelola Saldo & Profil -->
                    <div class="py-1">
                        <!-- Atur Saldo Dompet -->
                        <button 
                            type="button" 
                            @click="openEditModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-blue-50/80 dark:hover:bg-blue-950/40 hover:text-blue-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-blue-50 dark:bg-blue-950 group-hover:bg-blue-100 flex items-center justify-center shrink-0 text-blue-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-blue-700 dark:group-hover:text-blue-300">Atur Saldo & Kemitraan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-blue-500 font-normal leading-tight">Topup manual / atur sponsor & tier</p>
                            </div>
                        </button>

                        <!-- Riwayat Mutasi Saldo -->
                        <Link 
                            :href="`/reseller-requests?reseller_id=${activeDropdownRow.id}`"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-teal-50/80 dark:hover:bg-teal-950/40 hover:text-teal-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-teal-50 dark:bg-teal-950 group-hover:bg-teal-100 flex items-center justify-center shrink-0 text-teal-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-teal-700 dark:group-hover:text-teal-300">Riwayat Mutasi Saldo</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-teal-500 font-normal leading-tight">Lihat audit transaksi kredit/debit</p>
                            </div>
                        </Link>

                        <!-- Hubungi via WhatsApp -->
                        <a 
                            v-if="activeDropdownRow.customer?.phone || activeDropdownRow.user?.phone"
                            :href="`https://api.whatsapp.com/send?phone=${cleanPhoneForWa(activeDropdownRow.customer?.phone || activeDropdownRow.user?.phone)}`"
                            target="_blank"
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-emerald-50/80 dark:hover:bg-emerald-950/40 hover:text-emerald-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-50 dark:bg-emerald-950 group-hover:bg-emerald-100 flex items-center justify-center shrink-0 text-emerald-600">
                                💬
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-emerald-700 dark:group-hover:text-emerald-300">Hubungi via WhatsApp</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-emerald-500 font-normal leading-tight">{{ activeDropdownRow.customer?.phone || activeDropdownRow.user?.phone }}</p>
                            </div>
                        </a>

                        <!-- Lihat Profil Pelanggan -->
                        <Link 
                            v-if="activeDropdownRow.customer"
                            :href="`/customers/${activeDropdownRow.customer.id}`" 
                            @click="closeDropdown"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-indigo-50/80 dark:hover:bg-indigo-950/40 hover:text-indigo-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-indigo-50 dark:bg-indigo-950 group-hover:bg-indigo-100 flex items-center justify-center shrink-0 text-indigo-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-indigo-700 dark:group-hover:text-indigo-300">Lihat Profil Pelanggan</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-indigo-500 font-normal leading-tight">Detail akun pelanggan & riwayat paket</p>
                            </div>
                        </Link>
                    </div>

                    <!-- Grup 3: Akun Login Portal Reseller -->
                    <div class="py-1">
                        <!-- Kirim Informasi Akun Login Portal via WhatsApp -->
                        <button 
                            type="button" 
                            @click="openWaPortalModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-emerald-50/90 dark:hover:bg-emerald-950/50 hover:text-emerald-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-100 dark:bg-emerald-900/80 group-hover:bg-emerald-200 dark:group-hover:bg-emerald-800 flex items-center justify-center shrink-0 text-emerald-700 dark:text-emerald-300">
                                <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5.016L2 22l5.156-1.359c1.469.797 3.125 1.219 4.875 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.813 14.109c-.25.703-1.438 1.344-1.984 1.422-.5.078-1.156.109-1.859-.109-.438-.141-1-.328-1.719-.641-3.031-1.313-5.016-4.375-5.172-4.578-.156-.203-1.234-1.641-1.234-3.125 0-1.484.781-2.219 1.063-2.516.281-.297.609-.375.813-.375.203 0 .406.016.578.016.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.031.547-.094.203-.156.344-.313.516-.156.172-.313.391-.453.516-.156.141-.313.297-.141.594.172.297.781 1.281 1.672 2.078 1.156 1.031 2.125 1.344 2.422 1.5.297.156.469.125.641-.078.172-.203.75-.875.953-1.172.203-.297.406-.25.672-.156.266.094 1.703.813 2 .953.297.141.5.219.578.344.078.125.078.734-.172 1.438z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-emerald-700 dark:text-emerald-300 group-hover:text-emerald-800 dark:group-hover:text-emerald-200">Kirim Akun Portal via WA</span>
                                <p class="text-[10px] text-slate-500 dark:text-slate-400 group-hover:text-emerald-600 dark:group-hover:text-emerald-300 font-normal leading-tight">
                                    {{ (activeDropdownRow.user || activeDropdownRow.user_id) ? 'Kirim link login & kredensial ke WhatsApp' : 'Buat akun otomatis & kirim via WhatsApp' }}
                                </p>
                            </div>
                        </button>

                        <!-- Buat Akun Login -->
                        <button 
                            v-if="!activeDropdownRow.user && !activeDropdownRow.user_id"
                            type="button" 
                            @click="openCreateAccountModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-emerald-50/80 dark:hover:bg-emerald-950/40 hover:text-emerald-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-emerald-50 dark:bg-emerald-950 group-hover:bg-emerald-100 flex items-center justify-center shrink-0 text-emerald-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-emerald-700 dark:group-hover:text-emerald-300">Buat Akun Login Portal</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-emerald-500 font-normal leading-tight">Buat kredensial login client area</p>
                            </div>
                        </button>

                        <!-- Edit Akun / Password -->
                        <button 
                            v-if="activeDropdownRow.user || activeDropdownRow.user_id"
                            type="button" 
                            @click="openResetModal(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-amber-50/80 dark:hover:bg-amber-950/40 hover:text-amber-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-amber-50 dark:bg-amber-950 group-hover:bg-amber-100 flex items-center justify-center shrink-0 text-amber-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-slate-800 dark:text-slate-200 group-hover:text-amber-700 dark:group-hover:text-amber-300">Kelola Akun Login</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-amber-500 font-normal leading-tight">Ubah email atau reset password</p>
                            </div>
                        </button>
                    </div>

                    <!-- Grup 4: Cabut Akses (Danger) -->
                    <div class="py-1">
                        <button 
                            type="button" 
                            @click="deleteReseller(activeDropdownRow); closeDropdown()"
                            class="w-full px-3.5 py-2 text-left flex items-center gap-2.5 text-slate-700 dark:text-slate-200 hover:bg-rose-50/80 dark:hover:bg-rose-950/40 hover:text-rose-700 transition-colors font-medium group cursor-pointer"
                        >
                            <div class="w-6 h-6 rounded-lg bg-rose-50 dark:bg-rose-950 group-hover:bg-rose-100 flex items-center justify-center shrink-0 text-rose-600">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7a4 4 0 11-8 0 4 4 0 018 0zM9 14a6 6 0 00-6 6v1h12v-1a6 6 0 00-6-6zM21 12h-6"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <span class="font-bold text-xs block text-rose-600 group-hover:text-rose-700">Cabut Akses Reseller</span>
                                <p class="text-[10px] text-slate-400 group-hover:text-rose-500 font-normal leading-tight">Hapus kemitraan, saldo & kasbon belum lunas</p>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL BAGIKAN / SALIN LINK PENDAFTARAN MANDIRI                             -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showShareLinkModal" 
                class="fixed inset-0 z-[115] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeShareLinkModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-xl w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col max-h-[90vh]"
                    @click.stop
                >
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-emerald-50 dark:bg-emerald-950/60 text-emerald-600 dark:text-emerald-400 rounded-2xl border border-emerald-200 dark:border-emerald-800 shadow-2xs">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">Link Pendaftaran Mandiri Calon Mitra</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Salin URL atau kirimkan via WhatsApp ke calon mitra loket/distributor.</p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeShareLinkModal" 
                            class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="mt-4 space-y-4 overflow-y-auto pr-1">
                        <!-- Opsi 1: Pendaftaran Loket Reguler -->
                        <div class="bg-slate-50 dark:bg-slate-900/50 p-4 rounded-2xl border border-slate-200 dark:border-slate-700 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-slate-800 dark:text-slate-200 text-xs flex items-center gap-1.5">
                                    <span>🏪</span> Link Pendaftaran Loket Biasa (Reguler)
                                </span>
                                <span class="text-[10px] text-emerald-600 dark:text-emerald-400 font-bold bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded-full border border-emerald-200 dark:border-emerald-800">
                                    Reseller Standar
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400">Cocok untuk warung, konter pulsa, atau warga yang ingin jualan voucher hotspot & loket pembayaran.</p>
                            <div class="flex items-center gap-2 pt-1">
                                <input 
                                    type="text" 
                                    readonly 
                                    :value="regularRegisterUrl" 
                                    class="w-full text-xs font-mono bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl px-3 py-2 text-slate-800 dark:text-slate-200" 
                                />
                                <button 
                                    type="button" 
                                    @click="copyUrl(regularRegisterUrl, 'Link Loket Biasa')" 
                                    class="px-3 py-2 bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-200 rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                >
                                    Salin
                                </button>
                                <button 
                                    type="button" 
                                    @click="shareWaMessage(regularRegisterUrl, 'loket')" 
                                    class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                >
                                    💬 WA
                                </button>
                            </div>
                        </div>

                        <!-- Opsi 2: Pendaftaran Master Biller -->
                        <div class="bg-amber-50/60 dark:bg-amber-950/30 p-4 rounded-2xl border border-amber-200 dark:border-amber-800/60 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-amber-900 dark:text-amber-300 text-xs flex items-center gap-1.5">
                                    <span>👑</span> Link Pendaftaran Master Biller (Distributor)
                                </span>
                                <span class="text-[10px] text-amber-700 dark:text-amber-300 font-bold bg-amber-100 dark:bg-amber-900/60 px-2 py-0.5 rounded-full border border-amber-300 dark:border-amber-700">
                                    Distributor Multi-Tier
                                </span>
                            </div>
                            <p class="text-[11px] text-amber-800 dark:text-amber-400/80">Calon mitra langsung diarahkan ke pendaftaran tingkatan Master Biller.</p>
                            <div class="flex items-center gap-2 pt-1">
                                <input 
                                    type="text" 
                                    readonly 
                                    :value="masterRegisterUrl" 
                                    class="w-full text-xs font-mono bg-white dark:bg-slate-800 border border-amber-200 dark:border-amber-800 rounded-xl px-3 py-2 text-slate-800 dark:text-slate-200" 
                                />
                                <button 
                                    type="button" 
                                    @click="copyUrl(masterRegisterUrl, 'Link Master Biller')" 
                                    class="px-3 py-2 bg-amber-200 hover:bg-amber-300 dark:bg-amber-900 dark:hover:bg-amber-800 text-amber-900 dark:text-amber-200 rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                >
                                    Salin
                                </button>
                                <button 
                                    type="button" 
                                    @click="shareWaMessage(masterRegisterUrl, 'master')" 
                                    class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                >
                                    💬 WA
                                </button>
                            </div>
                        </div>

                        <!-- Opsi 3: Link Referral Master Biller Binaan -->
                        <div v-if="masterOptions && masterOptions.length > 0" class="bg-blue-50/60 dark:bg-blue-950/30 p-4 rounded-2xl border border-blue-200 dark:border-blue-800/60 space-y-2">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-blue-900 dark:text-blue-300 text-xs flex items-center gap-1.5">
                                    <span>🔗</span> Link Referral Loket Binaan Master
                                </span>
                            </div>
                            <p class="text-[11px] text-blue-800 dark:text-blue-400/80">Pilih Master Biller di bawah untuk membuat tautan pendaftaran dengan kode referral otomatis.</p>
                            <div class="space-y-2 pt-1">
                                <select 
                                    v-model="selectedMasterReferral" 
                                    class="w-full rounded-xl border-blue-200 dark:border-blue-800 bg-white dark:bg-slate-800 text-slate-800 dark:text-slate-200 text-xs"
                                >
                                    <option v-for="m in masterOptions" :key="m.id" :value="m.referral_code">
                                        👑 {{ m.name }} (Kode: {{ m.referral_code }})
                                    </option>
                                </select>
                                <div class="flex items-center gap-2">
                                    <input 
                                        type="text" 
                                        readonly 
                                        :value="referralRegisterUrl" 
                                        class="w-full text-xs font-mono bg-white dark:bg-slate-800 border border-blue-200 dark:border-blue-800 rounded-xl px-3 py-2 text-slate-800 dark:text-slate-200" 
                                    />
                                    <button 
                                        type="button" 
                                        @click="copyUrl(referralRegisterUrl, 'Link Referral Master')" 
                                        class="px-3 py-2 bg-blue-200 hover:bg-blue-300 dark:bg-blue-900 dark:hover:bg-blue-800 text-blue-900 dark:text-blue-200 rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                    >
                                        Salin
                                    </button>
                                    <button 
                                        type="button" 
                                        @click="shareWaMessage(referralRegisterUrl, 'referral')" 
                                        class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition-colors cursor-pointer shrink-0"
                                    >
                                        💬 WA
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="mt-5 pt-4 border-t border-gray-100 dark:border-slate-700 flex items-center justify-between gap-3">
                        <a 
                            :href="regularRegisterUrl" 
                            target="_blank" 
                            class="inline-flex items-center gap-1.5 px-4 py-2.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition-colors"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            <span>Buka di Tab Baru (Preview)</span>
                        </a>
                        <button 
                            type="button" 
                            @click="closeShareLinkModal" 
                            class="px-5 py-2.5 bg-gray-200 hover:bg-gray-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-gray-800 dark:text-gray-200 rounded-xl text-xs font-bold transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL ATUR SALDO & KEMITRAAN RESELLER                                     -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showModal && editingReseller" 
                class="fixed inset-0 z-[115] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-lg w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col max-h-[90vh]"
                    @click.stop
                >
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <div class="p-2.5 bg-blue-50 dark:bg-blue-950/60 text-blue-600 dark:text-blue-400 rounded-2xl border border-blue-200 dark:border-blue-800 shadow-2xs">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">Atur Saldo &amp; Kemitraan Reseller</h3>
                                <p class="text-xs text-gray-500 dark:text-gray-400">Kelola saldo modal, tingkatan tier, izin fitur, dan sponsor.</p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeModal" 
                            class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="p-1 overflow-y-auto max-h-[75vh] mt-4 space-y-4">
                        <!-- Mitra Info Header Card -->
                        <div class="p-3.5 bg-slate-50 dark:bg-slate-900/50 rounded-2xl border border-slate-200 dark:border-slate-700 flex items-center justify-between">
                            <div>
                                <p class="text-[10px] text-gray-400 uppercase font-black tracking-wider">Nama Mitra Reseller</p>
                                <p class="text-sm text-gray-900 dark:text-white font-bold mt-0.5">{{ editingReseller.customer?.name || editingReseller.user?.name }}</p>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 font-mono">Saldo Saat Ini: <b class="text-emerald-600 dark:text-emerald-400">Rp {{ Number(editingReseller.balance || 0).toLocaleString('id-ID') }}</b></p>
                            </div>
                            <span v-if="editingReseller.tier === 'master'" class="px-2.5 py-1 rounded-full text-xs font-black bg-amber-100 dark:bg-amber-900/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-700">
                                👑 Master Biller
                            </span>
                            <span v-else class="px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-600">
                                🏪 Loket Biasa
                            </span>
                        </div>

                        <form @submit.prevent="saveReseller" class="space-y-4">
                            <!-- Nama Konter / Outlet (Tampil di Voucher) -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 mb-1">
                                    Nama Konter / Outlet <span class="text-gray-400 font-normal">(Tampil di Voucher)</span>
                                </label>
                                <input 
                                    v-model="form.outlet_name" 
                                    type="text" 
                                    maxlength="120"
                                    class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-sm font-semibold shadow-2xs" 
                                    placeholder="Contoh: Konter Berkah Cell / Warung Pak Budi" 
                                />
                                <div v-if="form.errors.outlet_name" class="text-xs text-red-600 font-semibold mt-1">{{ form.errors.outlet_name }}</div>
                                <p class="text-[10px] text-gray-500 dark:text-gray-400 mt-1">Tercetak di bagian bawah voucher khusus reseller ini. Logo tetap milik perusahaan &amp; link login tetap terkunci.</p>
                            </div>

                            <!-- Saldo Dompet Terkunci (Read-Only agar Pembukuan & Penagihan Reseller 100% Akurat) -->
                            <div class="p-3.5 rounded-2xl border border-amber-200 dark:border-amber-800/70 bg-amber-50/70 dark:bg-amber-950/30 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-200 flex items-center gap-1.5">
                                            <span>🔒</span>
                                            <span>Saldo Dompet Terkunci (Read-Only)</span>
                                        </span>
                                        <p class="text-base font-extrabold font-mono text-emerald-700 dark:text-emerald-400 mt-0.5">
                                            Rp {{ Number(editingReseller.balance || 0).toLocaleString('id-ID') }}
                                        </p>
                                    </div>
                                    <Link
                                        :href="route('reseller-requests.index')"
                                        @click="closeModal"
                                        class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors shrink-0"
                                    >
                                        ➕ Isi Saldo / Kasbon
                                    </Link>
                                </div>
                                <p class="text-[11px] text-amber-900/90 dark:text-amber-200/90 leading-relaxed">
                                    Pengisian saldo tidak diperbolehkan dari Edit Data Reseller agar tidak terjadi selisih kas atau piutang tak tercatat. Gunakan menu <strong>Permintaan Isi Saldo</strong> (pilih <em>Tunai / Transfer</em> agar masuk Laporan Keuangan, atau <em>Kasbon</em> agar otomatis terbit tagihan di Penagihan Reseller).
                                </p>
                                <div v-if="form.errors.balance" class="text-xs text-red-600 font-semibold">{{ form.errors.balance }}</div>
                            </div>

                            <!-- Tingkatan Tier -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 mb-1">Tingkatan Kemitraan (Tier)</label>
                                <select v-model="form.tier" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-sm">
                                    <option value="regular">🏪 Loket Biasa (Mitra Reguler)</option>
                                    <option value="master">👑 Master Biller / Distributor Saldo</option>
                                </select>
                            </div>

                            <!-- Sponsor Master (Jika Regular) -->
                            <div v-if="form.tier === 'regular'">
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 mb-1">Sponsor / Master Biller Binaan</label>
                                <select v-model="form.parent_id" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-sm">
                                    <option value="">-- Mandiri (Tanpa Sponsor) --</option>
                                    <option v-for="m in masterOptions" :key="m.id" :value="m.id" :disabled="editingReseller && editingReseller.id === m.id">
                                        👑 {{ m.name }} (Ref: {{ m.referral_code }})
                                    </option>
                                </select>
                                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">Master Biller akan menerima royalti pasif saat loket ini melakukan pembayaran tagihan.</p>
                            </div>

                            <!-- Royalti Override Kustom (Opsional jika Master) -->
                            <div v-if="form.tier === 'master'">
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-gray-300 mb-1">Royalti Override Pasif per Tagihan (Rp)</label>
                                <input v-model="form.override_fee" type="number" min="0" placeholder="Biarkan kosong untuk default sistem (Rp 500)" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-sm" />
                                <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1">Royalti yang diterima Master setiap kali sub-reseller binaannya melunasi tagihan pelanggan.</p>
                            </div>

                            <!-- Izin Fitur & Status Akses -->
                            <div class="space-y-2.5 pt-2 border-t border-gray-100 dark:border-slate-700">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-500 dark:text-gray-400 block">Izin Fitur & Akses Portal</span>
                                
                                <div class="flex items-center gap-2">
                                    <input type="checkbox" id="modal_can_sell_vouchers" v-model="form.can_sell_vouchers" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500 w-4 h-4 cursor-pointer" />
                                    <label for="modal_can_sell_vouchers" class="text-xs font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">Boleh Generate & Jual Voucher Hotspot</label>
                                </div>

                                <div class="bg-slate-50 dark:bg-slate-900/60 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700">
                                    <label for="modal_voucher_payment_scheme" class="block text-[11px] font-bold text-gray-700 dark:text-gray-300 mb-1">Skema Pembayaran Generate Voucher</label>
                                    <select id="modal_voucher_payment_scheme" v-model="form.voucher_payment_scheme" class="w-full rounded-lg border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white text-xs font-semibold">
                                        <option value="flexible">Fleksibel (Bebas pilih Saldo / Tunai / Kasbon / Konsinyasi)</option>
                                        <option value="consignment">🤝 Wajib Konsinyasi / Titip Jual (Dilarang Kasbon)</option>
                                    </select>
                                    <p class="text-[10px] text-gray-500 dark:text-gray-400 mt-1">Jika diset <b>Wajib Konsinyasi</b>, saat cetak voucher untuk mitra ini otomatis masuk Konsinyasi dan tidak bisa dibuat Kasbon.</p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <input type="checkbox" id="modal_can_pay_bills" v-model="form.can_pay_bills" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500 w-4 h-4 cursor-pointer" />
                                    <label for="modal_can_pay_bills" class="text-xs font-semibold text-gray-700 dark:text-gray-300 cursor-pointer">Boleh Layani Pembayaran Tagihan Internet (Loket Biller)</label>
                                </div>

                                <div class="flex items-center gap-2">
                                    <input type="checkbox" id="modal_is_active" v-model="form.is_active" class="rounded border-gray-300 text-amber-600 focus:ring-amber-500 w-4 h-4 cursor-pointer" />
                                    <label for="modal_is_active" class="text-xs font-bold text-gray-800 dark:text-gray-200 cursor-pointer">Akses Kemitraan Aktif (Dapat Login ke Client Area)</label>
                                </div>
                            </div>
                            
                            <div class="pt-4 border-t border-gray-100 dark:border-slate-700 flex justify-end gap-2">
                                <button type="button" @click="closeModal" class="px-4 py-2 border border-gray-300 dark:border-slate-600 rounded-xl text-xs font-bold text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 cursor-pointer transition-colors">Batal</button>
                                <button type="submit" class="px-5 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold disabled:opacity-50 cursor-pointer transition-colors shadow-sm" :disabled="form.processing">
                                    {{ form.processing ? 'Menyimpan...' : 'Simpan Kemitraan' }}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL DETAIL DOWNLINES (LOKET BINAAN MASTER)                              -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showDownlinesModal && selectedMasterForDownlines" 
                class="fixed inset-0 z-[115] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeDownlinesModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-2xl w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col max-h-[85vh]"
                    @click.stop
                >
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-amber-500 text-white flex items-center justify-center font-bold text-lg shadow-sm">👑</div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900 dark:text-white">Jaringan Loket Binaan Master</h3>
                                <p class="text-xs text-amber-800 dark:text-amber-300 mt-0.5">
                                    Master: <strong class="font-bold">{{ selectedMasterForDownlines.customer?.name || selectedMasterForDownlines.user?.name }}</strong> 
                                    (Ref: <code class="font-mono font-bold">{{ selectedMasterForDownlines.referral_code }}</code>)
                                </p>
                            </div>
                        </div>
                        <button 
                            type="button" 
                            @click="closeDownlinesModal" 
                            class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="mt-4 p-1 overflow-y-auto flex-1">
                        <div v-if="selectedMasterForDownlines.downlines && selectedMasterForDownlines.downlines.length > 0" class="divide-y divide-gray-100 dark:divide-slate-700">
                            <div v-for="downline in selectedMasterForDownlines.downlines" :key="downline.id" class="py-3 flex items-center justify-between gap-4">
                                <div class="min-w-0">
                                    <div class="font-bold text-gray-900 dark:text-white text-xs truncate">
                                        {{ downline.customer?.name || downline.user?.name || ('Reseller #' + downline.id) }}
                                    </div>
                                    <div class="text-[11px] text-gray-500 dark:text-gray-400 flex items-center gap-2 mt-0.5 flex-wrap">
                                        <span>{{ downline.customer?.phone || downline.user?.phone || '-' }}</span>
                                        <a 
                                            v-if="downline.customer?.phone || downline.user?.phone" 
                                            :href="`https://api.whatsapp.com/send?phone=${cleanPhoneForWa(downline.customer?.phone || downline.user?.phone)}`" 
                                            target="_blank" 
                                            class="text-emerald-600 dark:text-emerald-400 font-bold hover:underline"
                                        >
                                            💬 WA
                                        </a>
                                        <span>&bull;</span>
                                        <span class="text-gray-400">{{ downline.customer?.address || '-' }}</span>
                                    </div>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-xs font-black text-emerald-600 dark:text-emerald-400">
                                        Rp {{ Number(downline.balance || 0).toLocaleString('id-ID') }}
                                    </div>
                                    <div class="text-[10px] text-gray-400 mt-0.5">
                                        {{ downline.is_active ? '✅ Aktif' : '❌ Nonaktif' }}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="py-10 text-center">
                            <div class="w-12 h-12 rounded-full bg-amber-50 dark:bg-amber-950/60 text-amber-600 dark:text-amber-400 flex items-center justify-center mx-auto mb-2 text-xl font-bold">🏪</div>
                            <h4 class="text-xs font-bold text-gray-800 dark:text-gray-200">Belum Ada Loket Binaan</h4>
                            <p class="text-[11px] text-gray-500 dark:text-gray-400 mt-1 max-w-sm mx-auto">
                                Master Biller ini belum memiliki sub-reseller yang mendaftar menggunakan kode referral 
                                <strong class="font-mono text-amber-700 dark:text-amber-400">{{ selectedMasterForDownlines.referral_code }}</strong>.
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 pt-3 border-t border-gray-100 dark:border-slate-700 flex justify-end">
                        <button type="button" @click="closeDownlinesModal" class="px-5 py-2 bg-gray-200 hover:bg-gray-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-gray-800 dark:text-gray-200 rounded-xl text-xs font-bold cursor-pointer transition-colors">
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- CREATE ACCOUNT MODAL                                                      -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showCreateModal && accountReseller" 
                class="fixed inset-0 z-[115] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeCreateModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col"
                    @click.stop
                >
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">Buat Akun Login Portal Reseller</h3>
                        <button @click="closeCreateModal" class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="mt-4 overflow-y-auto max-h-[70vh]">
                        <div v-if="accountReseller.customer" class="mb-4 pb-3 border-b border-gray-100 dark:border-slate-700">
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-wider mb-0.5">Nama Mitra</p>
                            <p class="text-sm text-gray-900 dark:text-white font-bold">{{ accountReseller.customer.name }}</p>
                        </div>

                        <form @submit.prevent="createAccount" class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">Username (Email) <span class="text-rose-500">*</span></label>
                                <input v-model="createForm.email" type="email" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-xs" placeholder="email@contoh.com" required />
                                <div v-if="createForm.errors.email" class="mt-1 text-xs text-red-600">{{ createForm.errors.email }}</div>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">Password <span class="text-rose-500">*</span></label>
                                <input v-model="createForm.password" type="password" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-xs" placeholder="Minimal 6 karakter" required minlength="6" />
                                <div v-if="createForm.errors.password" class="mt-1 text-xs text-red-600">{{ createForm.errors.password }}</div>
                            </div>

                            <div class="pt-4 border-t border-gray-100 dark:border-slate-700 flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    @click="const target = accountReseller; closeCreateModal(); openWaPortalModal(target)"
                                    class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer"
                                >
                                    Buat & Kirim via WA →
                                </button>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="closeCreateModal" class="px-4 py-2 border border-gray-300 dark:border-slate-600 rounded-xl text-xs font-bold text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 cursor-pointer">Batal</button>
                                    <button type="submit" class="px-5 py-2 bg-emerald-600 text-white rounded-xl text-xs font-bold hover:bg-emerald-700 disabled:opacity-50 cursor-pointer transition-colors" :disabled="createForm.processing">
                                        {{ createForm.processing ? 'Menyimpan...' : 'Buat Akun Portal' }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- RESET PASSWORD MODAL                                                      -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showResetModal && resetReseller" 
                class="fixed inset-0 z-[115] flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeResetModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-md w-full p-6 shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col"
                    @click.stop
                >
                    <div class="flex justify-between items-center pb-4 border-b border-gray-100 dark:border-slate-700">
                        <h3 class="text-base font-bold text-gray-900 dark:text-white">Edit Akun Login Reseller</h3>
                        <button @click="closeResetModal" class="p-2 text-gray-400 hover:text-gray-600 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="mt-4 overflow-y-auto max-h-[70vh]">
                        <div v-if="resetReseller.customer" class="mb-4 pb-3 border-b border-gray-100 dark:border-slate-700">
                            <p class="text-[10px] text-gray-400 uppercase font-bold tracking-wider mb-0.5">Nama Mitra</p>
                            <p class="text-sm text-gray-900 dark:text-white font-bold">{{ resetReseller.customer.name }}</p>
                        </div>

                        <form @submit.prevent="resetPassword" class="space-y-4">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">Username (Email)</label>
                                <input v-model="resetForm.email" type="email" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-xs" placeholder="email@contoh.com" />
                                <div v-if="resetForm.errors.email" class="mt-1 text-xs text-red-600">{{ resetForm.errors.email }}</div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 dark:text-gray-300 uppercase tracking-wider mb-1">Password Baru</label>
                                <input v-model="resetForm.password" type="password" class="w-full rounded-xl border-gray-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-gray-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-xs" placeholder="Kosongkan jika tidak ingin mengubah password (min. 6 karakter)" minlength="6" />
                                <div v-if="resetForm.errors.password" class="mt-1 text-xs text-red-600">{{ resetForm.errors.password }}</div>
                            </div>
                            
                            <div class="pt-4 border-t border-gray-100 dark:border-slate-700 flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    @click="const target = resetReseller; closeResetModal(); openWaPortalModal(target)"
                                    class="text-[11px] font-bold text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer"
                                >
                                    Kirim Akun via WA →
                                </button>
                                <div class="flex items-center gap-2">
                                    <button type="button" @click="closeResetModal" class="px-4 py-2 border border-gray-300 dark:border-slate-600 rounded-xl text-xs font-bold text-gray-700 dark:text-gray-300 hover:bg-gray-100 dark:hover:bg-slate-700 cursor-pointer">Batal</button>
                                    <button type="submit" class="px-5 py-2 bg-amber-600 text-white rounded-xl text-xs font-bold hover:bg-amber-700 disabled:opacity-50 flex items-center gap-2 cursor-pointer transition-colors" :disabled="resetForm.processing">
                                        {{ resetForm.processing ? 'Menyimpan...' : 'Ubah Akun' }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL KIRIM INFORMASI AKUN LOGIN PORTAL VIA WHATSAPP                      -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div 
                v-if="showWaPortalModal && waPortalReseller" 
                class="fixed inset-0 z-[125] flex items-center justify-center bg-gray-900/65 backdrop-blur-sm p-4 animate-fade-in"
                @click.self="closeWaPortalModal"
            >
                <div 
                    class="bg-white dark:bg-slate-800 rounded-3xl max-w-2xl w-full shadow-2xl border border-gray-100 dark:border-slate-700 overflow-hidden transform transition-all animate-scale-up flex flex-col max-h-[92vh]"
                    @click.stop
                >
                    <!-- Header -->
                    <div class="px-6 py-4 bg-gradient-to-r from-emerald-50 to-teal-50 dark:from-emerald-950/50 dark:to-teal-950/40 border-b border-emerald-100 dark:border-emerald-900/50 flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-emerald-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M12.031 2c-5.516 0-9.969 4.453-9.969 9.969 0 1.766.469 3.484 1.344 5.016L2 22l5.156-1.359c1.469.797 3.125 1.219 4.875 1.219 5.516 0 9.969-4.453 9.969-9.969S17.547 2 12.031 2zm5.813 14.109c-.25.703-1.438 1.344-1.984 1.422-.5.078-1.156.109-1.859-.109-.438-.141-1-.328-1.719-.641-3.031-1.313-5.016-4.375-5.172-4.578-.156-.203-1.234-1.641-1.234-3.125 0-1.484.781-2.219 1.063-2.516.281-.297.609-.375.813-.375.203 0 .406.016.578.016.188 0 .438-.078.688.516.25.609.859 2.094.938 2.25.078.156.125.344.031.547-.094.203-.156.344-.313.516-.156.172-.313.391-.453.516-.156.141-.313.297-.141.594.172.297.781 1.281 1.672 2.078 1.156 1.031 2.125 1.344 2.422 1.5.297.156.469.125.641-.078.172-.203.75-.875.953-1.172.203-.297.406-.25.672-.156.266.094 1.703.813 2 .953.297.141.5.219.578.344.078.125.078.734-.172 1.438z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-extrabold text-slate-900 dark:text-white truncate">
                                    Kirim Akun Login Portal via WhatsApp
                                </h3>
                                <div class="flex items-center gap-2 flex-wrap mt-0.5 text-xs">
                                    <span class="font-bold text-slate-700 dark:text-slate-200 truncate">
                                        {{ waPortalReseller.customer?.name || waPortalReseller.user?.name || ('Reseller #' + waPortalReseller.id) }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="waPortalReseller.tier === 'master' ? 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200' : 'bg-slate-200/80 text-slate-700 dark:bg-slate-700 dark:text-slate-200'">
                                        {{ waPortalReseller.tier === 'master' ? '👑 Master Biller' : '🏪 Regular' }}
                                    </span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="waPortalHasAccount ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/60 dark:text-emerald-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/60 dark:text-amber-200'">
                                        {{ waPortalHasAccount ? '✓ Akun Portal Terdaftar' : '⚡ Belum Punya Akun (Dibuat Otomatis)' }}
                                    </span>
                                </div>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeWaPortalModal"
                            :disabled="waPortalSending"
                            class="p-2 text-slate-400 hover:text-slate-600 dark:hover:text-slate-200 hover:bg-white/70 dark:hover:bg-slate-700 rounded-xl transition-colors cursor-pointer disabled:opacity-40"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body -->
                    <div class="p-6 overflow-y-auto flex-1 space-y-4">
                        <!-- Smart Alert jika status reseller masih Nonaktif / Pending -->
                        <div
                            v-if="!waPortalReseller.is_active || waPortalReseller.status === 'pending'"
                            class="rounded-2xl border border-amber-200 dark:border-amber-800/70 bg-amber-50/90 dark:bg-amber-950/40 p-3.5 space-y-2"
                        >
                            <div class="flex items-start gap-2.5">
                                <span class="text-base leading-none mt-0.5">⚠️</span>
                                <div class="text-xs text-amber-900 dark:text-amber-200 leading-relaxed">
                                    Status kemitraan reseller ini saat ini <strong>Nonaktif</strong>. Reseller belum dapat masuk ke portal sebelum akses kemitraannya diaktifkan.
                                </div>
                            </div>
                            <label class="flex items-center gap-2 pl-6 cursor-pointer select-none">
                                <input
                                    v-model="waPortalForm.activate_reseller"
                                    type="checkbox"
                                    class="rounded border-amber-400 text-emerald-600 focus:ring-emerald-500 w-4 h-4 cursor-pointer"
                                />
                                <span class="text-xs font-bold text-amber-950 dark:text-amber-100">
                                    Sekaligus aktifkan akses kemitraan reseller sekarang agar bisa langsung login
                                </span>
                            </label>
                        </div>

                        <!-- Nomor WhatsApp & Mode Pengiriman Kredensial -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">
                                    Nomor WhatsApp Tujuan <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="waPortalForm.phone"
                                    type="text"
                                    class="w-full rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:border-emerald-500 focus:ring-emerald-500 text-xs font-semibold"
                                    placeholder="081234567890"
                                />
                                <p class="text-[10px] mt-1" :class="waPortalIsPhoneValid ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-500'">
                                    <span v-if="waPortalIsPhoneValid">Format WA: <code class="font-mono font-bold">+{{ waPortalNormalizedPhone }}</code></span>
                                    <span v-else>Masukkan nomor WA aktif (9–15 digit)</span>
                                </p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1">
                                    Link Portal Login
                                </label>
                                <div class="flex items-center gap-1.5">
                                    <input
                                        :value="waPortalLoginUrl"
                                        type="text"
                                        readonly
                                        class="w-full rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-900/70 text-slate-600 dark:text-slate-300 text-xs font-mono"
                                    />
                                    <button
                                        type="button"
                                        @click="copyToClipboard(waPortalLoginUrl, 'Link Portal')"
                                        class="px-2.5 py-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 hover:bg-slate-50 dark:hover:bg-slate-600 text-slate-600 dark:text-slate-200 text-xs font-bold shrink-0 cursor-pointer"
                                        title="Salin Link Login"
                                    >
                                        📋
                                    </button>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1">Langsung mengarah ke Portal Mitra Biller & Master</p>
                            </div>
                        </div>

                        <!-- Pengaturan Akun Login (Otomatis menyesuaikan punya akun vs belum punya akun) -->
                        <div class="rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-50/70 dark:bg-slate-900/40 p-4 space-y-3">
                            <!-- Jika SUDAH punya akun: pilih mode Kirim Info Saja vs Reset Password Baru -->
                            <div v-if="waPortalHasAccount" class="space-y-3">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Mode Kredensial Login</span>
                                    <div class="inline-flex rounded-xl bg-white dark:bg-slate-800 p-1 border border-slate-200 dark:border-slate-700 gap-1">
                                        <button
                                            type="button"
                                            @click="setWaPortalMode('send_only')"
                                            class="px-3 py-1 rounded-lg text-[11px] font-bold transition-colors cursor-pointer"
                                            :class="waPortalForm.mode === 'send_only' ? 'bg-emerald-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                        >
                                            Kirim Info Saja
                                        </button>
                                        <button
                                            type="button"
                                            @click="setWaPortalMode('reset_and_send')"
                                            class="px-3 py-1 rounded-lg text-[11px] font-bold transition-colors cursor-pointer"
                                            :class="waPortalForm.mode === 'reset_and_send' ? 'bg-amber-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700'"
                                        >
                                            🔑 Reset Password & Kirim
                                        </button>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Email / Username Login</label>
                                        <input
                                            v-model="waPortalForm.email"
                                            type="email"
                                            :readonly="waPortalForm.mode === 'send_only'"
                                            class="w-full rounded-xl border-slate-300 dark:border-slate-600 text-xs font-mono"
                                            :class="waPortalForm.mode === 'send_only' ? 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300' : 'bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500'"
                                        />
                                    </div>

                                    <div v-if="waPortalForm.mode === 'reset_and_send'">
                                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Password Baru <span class="text-rose-500">*</span></label>
                                        <div class="flex items-center gap-1.5">
                                            <input
                                                v-model="waPortalForm.password"
                                                :type="waPortalShowPassword ? 'text' : 'password'"
                                                class="w-full rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500 text-xs font-mono font-bold"
                                                placeholder="Min. 6 karakter"
                                            />
                                            <button
                                                type="button"
                                                @click="waPortalShowPassword = !waPortalShowPassword"
                                                class="px-2.5 py-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs cursor-pointer"
                                                :title="waPortalShowPassword ? 'Sembunyikan' : 'Tampilkan'"
                                            >
                                                {{ waPortalShowPassword ? '🙈' : '👁️' }}
                                            </button>
                                            <button
                                                type="button"
                                                @click="regenerateWaPortalPassword"
                                                class="px-2.5 py-2 rounded-xl bg-amber-100 dark:bg-amber-900/60 hover:bg-amber-200 text-amber-800 dark:text-amber-200 text-[11px] font-bold shrink-0 cursor-pointer"
                                                title="Generate password acak baru"
                                            >
                                                Acak
                                            </button>
                                        </div>
                                    </div>

                                    <div v-else class="flex items-center">
                                        <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                                            Password lama terenkripsi di sistem dan tidak diubah. Pilih <strong>Reset Password & Kirim</strong> jika reseller lupa password atau butuh password baru.
                                        </p>
                                    </div>
                                </div>
                            </div>

                            <!-- Jika BELUM punya akun: buat akun otomatis & langsung kirim -->
                            <div v-else class="space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">
                                        ⚡ Buat Akun Portal Otomatis & Kirim via WA
                                    </span>
                                    <span class="text-[10px] text-slate-500 dark:text-slate-400">Tersimpan otomatis saat dikirim</span>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Email Login Baru <span class="text-rose-500">*</span></label>
                                        <input
                                            v-model="waPortalForm.email"
                                            type="email"
                                            class="w-full rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:border-emerald-500 focus:ring-emerald-500 text-xs font-mono"
                                            placeholder="nama@reseller.apm"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 mb-1">Password Baru <span class="text-rose-500">*</span></label>
                                        <div class="flex items-center gap-1.5">
                                            <input
                                                v-model="waPortalForm.password"
                                                :type="waPortalShowPassword ? 'text' : 'password'"
                                                class="w-full rounded-xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:border-emerald-500 focus:ring-emerald-500 text-xs font-mono font-bold"
                                                placeholder="Min. 6 karakter"
                                            />
                                            <button
                                                type="button"
                                                @click="waPortalShowPassword = !waPortalShowPassword"
                                                class="px-2.5 py-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 text-xs cursor-pointer"
                                            >
                                                {{ waPortalShowPassword ? '🙈' : '👁️' }}
                                            </button>
                                            <button
                                                type="button"
                                                @click="regenerateWaPortalPassword"
                                                class="px-2.5 py-2 rounded-xl bg-emerald-100 dark:bg-emerald-900/60 hover:bg-emerald-200 text-emerald-800 dark:text-emerald-200 text-[11px] font-bold shrink-0 cursor-pointer"
                                            >
                                                Acak
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Preview & Editor Pesan WhatsApp -->
                        <div>
                            <div class="flex items-center justify-between gap-2 mb-1">
                                <label class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                    Pratinjau & Edit Pesan WhatsApp
                                </label>
                                <div class="flex items-center gap-2">
                                    <button
                                        v-if="waPortalCustomEdited"
                                        type="button"
                                        @click="syncWaPortalTemplate(true)"
                                        class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                                    >
                                        ↺ Reset Template
                                    </button>
                                    <span class="text-[10px] text-slate-400">{{ (waPortalForm.message || '').length }} karakter</span>
                                </div>
                            </div>
                            <textarea
                                v-model="waPortalForm.message"
                                @input="waPortalCustomEdited = true"
                                rows="10"
                                class="w-full rounded-2xl border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 focus:border-emerald-500 focus:ring-emerald-500 text-xs leading-relaxed font-sans"
                            ></textarea>
                        </div>

                        <!-- Error Banner -->
                        <div
                            v-if="waPortalError"
                            class="rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-950/50 px-4 py-3 text-xs font-semibold text-rose-700 dark:text-rose-300"
                        >
                            ❌ {{ waPortalError }}
                        </div>

                        <!-- Gateway Offline Fallback / Status Feedback -->
                        <div
                            v-if="waPortalFeedback"
                            class="rounded-2xl border px-4 py-3.5 space-y-2.5"
                            :class="waPortalFeedback.type === 'gateway_offline' ? 'border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-950/50' : 'border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-950/50'"
                        >
                            <p class="text-xs font-semibold" :class="waPortalFeedback.type === 'gateway_offline' ? 'text-amber-900 dark:text-amber-200' : 'text-emerald-800 dark:text-emerald-200'">
                                {{ waPortalFeedback.type === 'gateway_offline' ? '⚠️ ' : '✅ ' }}{{ waPortalFeedback.message }}
                            </p>
                            <div v-if="waPortalFeedback.wa_url" class="flex items-center gap-2 flex-wrap">
                                <a
                                    :href="waPortalFeedback.wa_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition-colors"
                                >
                                    💬 Buka WhatsApp Web / App Sekarang →
                                </a>
                                <button
                                    type="button"
                                    @click="copyToClipboard(waPortalForm.message, 'Pesan WhatsApp')"
                                    class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold hover:bg-slate-50 cursor-pointer"
                                >
                                    📋 Salin Pesan
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="px-6 py-4 bg-slate-50/90 dark:bg-slate-900/60 border-t border-slate-100 dark:border-slate-700 flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="copyToClipboard(waPortalForm.message, 'Pesan WhatsApp')"
                                class="px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-700 text-xs font-bold transition-colors cursor-pointer"
                            >
                                📋 Salin Pesan
                            </button>
                            <button
                                type="button"
                                @click="closeWaPortalModal"
                                :disabled="waPortalSending"
                                class="px-3.5 py-2 rounded-xl text-slate-500 dark:text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-xs font-bold cursor-pointer disabled:opacity-40"
                            >
                                Tutup
                            </button>
                        </div>

                        <div class="flex items-center gap-2 flex-wrap">
                            <button
                                type="button"
                                @click="submitWaPortal('wa_link')"
                                :disabled="waPortalSending || !waPortalIsPhoneValid"
                                class="px-4 py-2.5 rounded-xl border border-emerald-600 text-emerald-700 dark:text-emerald-300 bg-white dark:bg-slate-800 hover:bg-emerald-50 dark:hover:bg-emerald-950/60 text-xs font-bold transition-colors disabled:opacity-50 cursor-pointer flex items-center gap-1.5"
                            >
                                <span v-if="waPortalSending && waPortalDeliveryActive === 'wa_link'" class="w-3.5 h-3.5 border-2 border-emerald-600 border-t-transparent rounded-full animate-spin"></span>
                                <span>💬 Buka di WhatsApp</span>
                            </button>

                            <button
                                type="button"
                                @click="submitWaPortal('gateway')"
                                :disabled="waPortalSending || !waPortalIsPhoneValid"
                                class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-sm transition-colors disabled:opacity-50 cursor-pointer flex items-center gap-1.5"
                            >
                                <span v-if="waPortalSending && waPortalDeliveryActive === 'gateway'" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                <span>{{ waPortalSending && waPortalDeliveryActive === 'gateway' ? 'Mengirim via Gateway...' : '🚀 Kirim via WA Gateway' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ========================================================================= -->
        <!-- MODAL: BUAT AKUN MITRA RESELLER / MASTER BILLER BARU                      -->
        <!-- ========================================================================= -->
        <Teleport to="body">
            <div v-if="showCreateResellerModal" class="fixed inset-0 z-[130] flex items-center justify-center bg-slate-900/65 backdrop-blur-sm p-4 animate-fade-in" @click.self="showCreateResellerModal = false">
                <div class="bg-white dark:bg-slate-900 rounded-2xl shadow-2xl w-full max-w-xl overflow-hidden flex flex-col max-h-[92vh] border border-slate-200/80 dark:border-slate-700">
                    <!-- Header -->
                    <div class="px-5 py-3.5 border-b border-slate-100 dark:border-slate-800 flex justify-between items-center bg-slate-50/90 dark:bg-slate-900/80">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span class="w-8 h-8 bg-emerald-600 text-white rounded-xl flex items-center justify-center text-sm shrink-0 shadow-2xs">🏪</span>
                            <div class="min-w-0">
                                <h2 class="text-sm sm:text-[15px] font-black text-slate-900 dark:text-white tracking-tight truncate">Buat Akun Reseller Baru</h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Daftarkan akun login mitra loket pembayaran / reseller voucher secara instan</p>
                            </div>
                        </div>
                        <button type="button" @click="showCreateResellerModal = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white text-base font-bold w-7 h-7 rounded-lg hover:bg-slate-200/70 dark:hover:bg-slate-800 flex items-center justify-center cursor-pointer transition-colors">
                            ✕
                        </button>
                    </div>

                    <form @submit.prevent="submitCreateReseller" class="flex flex-col flex-1 overflow-hidden">
                        <!-- Body -->
                        <div class="p-5 overflow-y-auto flex-1 space-y-4">
                            <!-- Pilihan Tipe Kemitraan -->
                            <div>
                                <label class="block text-[10.5px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Pilih Tipe Kemitraan <span class="text-rose-500">*</span>
                                </label>
                                <div class="grid grid-cols-2 gap-2.5">
                                    <label
                                        class="p-3 border-2 rounded-xl cursor-pointer transition-all flex items-center gap-2.5 select-none"
                                        :class="createResellerForm.tier === 'regular' ? 'border-emerald-500 bg-emerald-50/50 dark:bg-emerald-950/40 shadow-2xs' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600'"
                                    >
                                        <input type="radio" v-model="createResellerForm.tier" value="regular" class="sr-only" />
                                        <span class="w-8 h-8 rounded-lg bg-emerald-100 dark:bg-emerald-900/60 flex items-center justify-center text-base shrink-0">🏪</span>
                                        <div class="min-w-0">
                                            <span class="text-xs font-black text-slate-900 dark:text-white block">Mitra Reseller</span>
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400 block truncate">Voucher Hotspot &amp; Loket</span>
                                        </div>
                                    </label>

                                    <label
                                        class="p-3 border-2 rounded-xl cursor-pointer transition-all flex items-center gap-2.5 select-none"
                                        :class="createResellerForm.tier === 'master' ? 'border-amber-500 bg-amber-50/50 dark:bg-amber-950/40 shadow-2xs' : 'border-slate-200 dark:border-slate-700 hover:border-slate-300 dark:hover:border-slate-600'"
                                    >
                                        <input type="radio" v-model="createResellerForm.tier" value="master" class="sr-only" />
                                        <span class="w-8 h-8 rounded-lg bg-amber-100 dark:bg-amber-900/60 flex items-center justify-center text-base shrink-0">👑</span>
                                        <div class="min-w-0">
                                            <span class="text-xs font-black text-slate-900 dark:text-white block">Master Biller</span>
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400 block truncate">Distributor &amp; Downline</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Informasi Akun -->
                            <div class="space-y-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <h4 class="text-[10.5px] font-black uppercase tracking-wider text-slate-400">
                                    Data Login &amp; Kontak Mitra
                                </h4>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label for="dr_create_name" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            Nama Lengkap / Pemilik <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            id="dr_create_name"
                                            v-model="createResellerForm.name"
                                            type="text"
                                            required
                                            placeholder="Contoh: Budi Santoso"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                                        />
                                        <p v-if="createResellerForm.errors.name" class="text-rose-500 text-[11px] mt-1">{{ createResellerForm.errors.name }}</p>
                                    </div>

                                    <div>
                                        <label for="dr_create_outlet" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            Nama Konter / Outlet (Opsional)
                                        </label>
                                        <input
                                            id="dr_create_outlet"
                                            v-model="createResellerForm.outlet_name"
                                            type="text"
                                            placeholder="Tampil di cetakan voucher"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                                        />
                                        <p v-if="createResellerForm.errors.outlet_name" class="text-rose-500 text-[11px] mt-1">{{ createResellerForm.errors.outlet_name }}</p>
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label for="dr_create_email" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            Email Login <span class="text-rose-500">*</span>
                                        </label>
                                        <input
                                            id="dr_create_email"
                                            v-model="createResellerForm.email"
                                            type="email"
                                            required
                                            placeholder="reseller@contoh.com"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                                        />
                                        <p v-if="createResellerForm.errors.email" class="text-rose-500 text-[11px] mt-1">{{ createResellerForm.errors.email }}</p>
                                    </div>

                                    <div>
                                        <label for="dr_create_phone" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            No. WhatsApp / HP
                                        </label>
                                        <input
                                            id="dr_create_phone"
                                            v-model="createResellerForm.phone"
                                            type="text"
                                            placeholder="08xxxxxxxxxx"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-medium"
                                        />
                                    </div>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label for="dr_create_password" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300">
                                                Password Login <span class="text-rose-500">*</span>
                                            </label>
                                            <button
                                                type="button"
                                                @click="generateRandomResellerPassword"
                                                class="text-[10px] text-emerald-600 dark:text-emerald-400 hover:underline font-bold cursor-pointer"
                                            >
                                                🎲 Acak
                                            </button>
                                        </div>
                                        <input
                                            id="dr_create_password"
                                            v-model="createResellerForm.password"
                                            type="text"
                                            required
                                            placeholder="Minimal 6 karakter"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 font-mono font-medium"
                                        />
                                        <p v-if="createResellerForm.errors.password" class="text-rose-500 text-[11px] mt-1">{{ createResellerForm.errors.password }}</p>
                                    </div>

                                    <div>
                                        <label for="dr_create_area" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                            Wilayah / Area Usaha
                                        </label>
                                        <select
                                            id="dr_create_area"
                                            v-model="createResellerForm.area_id"
                                            class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl font-bold text-slate-800 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                        >
                                            <option value="">Semua Wilayah (Pusat)</option>
                                            <option v-for="area in areas" :key="area.id" :value="area.id">
                                                {{ area.name }}
                                            </option>
                                        </select>
                                    </div>
                                </div>

                                <!-- Sponsor / Master Biller (Opsional untuk Regular) -->
                                <div v-if="createResellerForm.tier === 'regular' && masterOptions && masterOptions.length > 0">
                                    <label for="dr_create_parent" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                                        Sponsor / Master Biller (Opsional)
                                    </label>
                                    <select
                                        id="dr_create_parent"
                                        v-model="createResellerForm.parent_id"
                                        class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl font-semibold text-slate-800 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                    >
                                        <option value="">Mandiri (Tanpa Sponsor Master)</option>
                                        <option v-for="m in masterOptions" :key="m.id" :value="m.id">
                                            👑 {{ m.name }} {{ m.referral_code ? `(${m.referral_code})` : '' }}
                                        </option>
                                    </select>
                                    <p v-if="createResellerForm.errors.parent_id" class="text-rose-500 text-[11px] mt-1">{{ createResellerForm.errors.parent_id }}</p>
                                </div>
                            </div>

                            <!-- Saldo Modal Awal -->
                            <div class="space-y-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <label for="dr_create_balance" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider">
                                        Saldo Modal Awal (Rp) <span v-if="createResellerForm.tier === 'master' && !createResellerForm.defer_initial_deposit" class="text-rose-500">*</span>
                                    </label>
                                    <span
                                        class="text-[11px] font-bold"
                                        :class="createResellerForm.tier === 'master' ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400'"
                                    >
                                        {{ createResellerForm.tier === 'master' ? 'Min wajib awal' : 'Min rekomendasi' }} ({{ resolveCreatePartnerLabel }}): Rp {{ formatRupiahNumber(resolveCreateMinDeposit) }}
                                    </span>
                                </div>
                                <input
                                    id="dr_create_balance"
                                    v-model.number="createResellerForm.balance"
                                    type="number"
                                    :min="createResellerForm.tier === 'master' && !createResellerForm.defer_initial_deposit ? resolveCreateMinDeposit : 0"
                                    step="1000"
                                    :disabled="createResellerForm.defer_initial_deposit"
                                    placeholder="0"
                                    class="w-full px-3 py-2 text-xs bg-slate-50 dark:bg-slate-800 border rounded-xl font-mono font-bold text-slate-900 dark:text-white focus:bg-white dark:focus:bg-slate-800 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 disabled:opacity-60 disabled:cursor-not-allowed"
                                    :class="createBalanceValidationMessage || createResellerForm.errors.balance ? 'border-rose-500 ring-2 ring-rose-500/20 bg-rose-50/30' : 'border-slate-300 dark:border-slate-700'"
                                />
                                <p v-if="createResellerForm.errors.balance" class="text-rose-600 text-[11px] font-bold">
                                    ⚠️ {{ createResellerForm.errors.balance }}
                                </p>
                                <p v-else-if="createBalanceValidationMessage" class="text-rose-600 text-[11px] font-bold">
                                    ⚠️ {{ createBalanceValidationMessage }}
                                </p>
                                <p v-else class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Nominal terbaca: <strong class="text-emerald-700 dark:text-emerald-400">Rp {{ formatRupiahNumber(createResellerForm.defer_initial_deposit ? 0 : createResellerForm.balance) }}</strong>.
                                    <span v-if="createResellerForm.defer_initial_deposit">Akun dibuat dengan saldo Rp 0; top-up pertama tetap wajib min. Rp {{ formatRupiahNumber(resolveCreateMinDeposit) }}.</span>
                                    <span v-else>Saldo ini langsung tersedia di dompet reseller.</span>
                                </p>

                                <label class="flex items-center gap-2 pt-0.5 cursor-pointer select-none text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                    <input
                                        type="checkbox"
                                        v-model="createResellerForm.defer_initial_deposit"
                                        class="w-3.5 h-3.5 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500"
                                    />
                                    <span>Isi saldo menyusul nanti (mulai Rp 0; top-up pertama tetap wajib min. Rp {{ formatRupiahNumber(resolveCreateMinDeposit) }})</span>
                                </label>
                            </div>

                            <!-- Royalti Override Pasif Khusus Master Biller -->
                            <div v-if="createResellerForm.tier === 'master'" class="p-3 bg-amber-50/75 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800 rounded-xl space-y-1.5">
                                <div class="flex items-center justify-between gap-2">
                                    <label for="dr_create_override_fee" class="block text-[11px] font-black text-amber-950 dark:text-amber-300 uppercase tracking-wider">
                                        👑 Royalti Override Pasif per Tagihan (Rp)
                                    </label>
                                    <span class="text-[10px] font-bold text-amber-800 dark:text-amber-300 bg-amber-100/90 dark:bg-amber-900/60 px-2 py-0.5 rounded-full border border-amber-200 dark:border-amber-700">
                                        Default: Rp 500
                                    </span>
                                </div>
                                <input
                                    id="dr_create_override_fee"
                                    v-model="createResellerForm.override_fee"
                                    type="number"
                                    min="0"
                                    step="100"
                                    placeholder="Kosongkan untuk default sistem (Rp 500)"
                                    class="w-full px-3 py-2 text-xs bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 rounded-xl font-mono font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                                />
                                <p class="text-[10.5px] text-amber-900/80 dark:text-amber-300/80 leading-relaxed">
                                    Bonus royalti pasif Master Biller setiap kali loket binaannya melunasi tagihan internet bulanan.
                                </p>
                            </div>

                            <!-- Layanan yang Diaktifkan -->
                            <div class="space-y-2 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <label class="block text-[10.5px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                    Layanan Kemitraan yang Diaktifkan
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                    <label class="p-2.5 border-2 rounded-xl flex items-center gap-2.5 cursor-pointer transition-all" :class="createResellerForm.can_pay_bills ? 'border-emerald-500 bg-emerald-50/40 dark:bg-emerald-950/35' : 'border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/40 opacity-65'">
                                        <input type="checkbox" v-model="createResellerForm.can_pay_bills" class="w-4 h-4 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500">
                                        <div>
                                            <span class="text-xs font-bold text-slate-900 dark:text-white block">💳 Bayar Tagihan Internet</span>
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Loket bayar bulanan warga</span>
                                        </div>
                                    </label>
                                    <label class="p-2.5 border-2 rounded-xl flex items-center gap-2.5 cursor-pointer transition-all" :class="createResellerForm.can_sell_vouchers ? 'border-indigo-500 bg-indigo-50/40 dark:bg-indigo-950/35' : 'border-slate-200 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/40 opacity-65'">
                                        <input type="checkbox" v-model="createResellerForm.can_sell_vouchers" class="w-4 h-4 rounded text-indigo-600 border-slate-300 focus:ring-indigo-500">
                                        <div>
                                            <span class="text-xs font-bold text-slate-900 dark:text-white block">🎫 Jual Voucher Hotspot</span>
                                            <span class="text-[10px] text-slate-500 dark:text-slate-400">Cetak &amp; generate voucher</span>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <!-- Skema Pembayaran & Hak Akses Profil Voucher -->
                            <div v-if="createResellerForm.can_sell_vouchers" class="space-y-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                                <div>
                                    <label class="block text-[10.5px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                        Skema Pembayaran Voucher
                                    </label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <label
                                            class="p-2.5 border rounded-xl cursor-pointer transition-all flex items-center gap-2 text-xs select-none"
                                            :class="createResellerForm.voucher_payment_scheme === 'flexible' ? 'border-indigo-500 bg-indigo-50/50 dark:bg-indigo-950/40 font-bold text-indigo-800 dark:text-indigo-200' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'"
                                        >
                                            <input type="radio" v-model="createResellerForm.voucher_payment_scheme" value="flexible" class="text-indigo-600 focus:ring-indigo-500" />
                                            <span>💳 Fleksibel (Saldo / Kasbon)</span>
                                        </label>
                                        <label
                                            class="p-2.5 border rounded-xl cursor-pointer transition-all flex items-center gap-2 text-xs select-none"
                                            :class="createResellerForm.voucher_payment_scheme === 'consignment' ? 'border-sky-500 bg-sky-50/60 dark:bg-sky-950/40 font-bold text-sky-800 dark:text-sky-200' : 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300'"
                                        >
                                            <input type="radio" v-model="createResellerForm.voucher_payment_scheme" value="consignment" class="text-sky-600 focus:ring-sky-500" />
                                            <span>🤝 Wajib Konsinyasi</span>
                                        </label>
                                    </div>
                                </div>

                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <label class="block text-[10.5px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                            Hak Akses Paket Voucher
                                        </label>
                                        <button
                                            type="button"
                                            @click="toggleLimitNewResellerVouchers"
                                            class="text-[11px] text-indigo-600 dark:text-indigo-400 font-bold hover:underline cursor-pointer"
                                        >
                                            {{ limitNewResellerVouchers ? '← Izinkan Semua Paket' : '🔒 Batasi Paket Tertentu' }}
                                        </button>
                                    </div>

                                    <div v-if="!limitNewResellerVouchers" class="p-2.5 bg-sky-50 dark:bg-sky-950/40 text-sky-800 dark:text-sky-300 rounded-xl text-[11px] border border-sky-200 dark:border-sky-800 flex items-center gap-2">
                                        <span>🌐</span>
                                        <span><strong>Bebas Semua Profil:</strong> Mitra dapat menjual seluruh paket voucher hotspot aktif tanpa pembatasan.</span>
                                    </div>

                                    <div v-else class="space-y-2">
                                        <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                            <span>Centang paket yang boleh dijual:</span>
                                            <div class="space-x-2">
                                                <button type="button" @click="createResellerForm.voucher_profile_ids = (voucherProfiles || []).map(p => p.id)" class="text-indigo-600 dark:text-indigo-400 font-bold hover:underline cursor-pointer">Pilih Semua</button>
                                                <span>&bull;</span>
                                                <button type="button" @click="createResellerForm.voucher_profile_ids = []" class="text-rose-600 dark:text-rose-400 font-bold hover:underline cursor-pointer">Hapus Semua</button>
                                            </div>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2 max-h-36 overflow-y-auto p-2 bg-slate-50 dark:bg-slate-800/60 rounded-xl border border-slate-200 dark:border-slate-700">
                                            <label
                                                v-for="profile in voucherProfiles"
                                                :key="profile.id"
                                                class="flex items-center gap-2 p-2 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 cursor-pointer text-xs select-none hover:bg-slate-50 dark:hover:bg-slate-800"
                                            >
                                                <input
                                                    type="checkbox"
                                                    :value="profile.id"
                                                    v-model="createResellerForm.voucher_profile_ids"
                                                    class="rounded text-emerald-600 focus:ring-emerald-500 border-slate-300"
                                                />
                                                <div class="truncate">
                                                    <div class="font-bold text-slate-800 dark:text-slate-100 truncate">{{ profile.name }}</div>
                                                    <div class="text-[10px] text-emerald-600 dark:text-emerald-400 font-mono">Rp {{ formatRupiahNumber(profile.price) }}</div>
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div v-else class="p-3 bg-amber-50 dark:bg-amber-950/35 rounded-xl border border-amber-200 dark:border-amber-800 text-[11px] text-amber-900 dark:text-amber-300 flex items-start gap-2">
                                <span class="text-sm">ℹ️</span>
                                <div class="leading-relaxed">
                                    <strong>Penjualan voucher dinonaktifkan:</strong> Akun ini dibuat khusus untuk loket pembayaran tagihan bulanan. Fitur voucher dapat diaktifkan kapan saja melalui menu <em>Edit Kemitraan</em>.
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-5 py-3.5 border-t border-slate-100 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-900/80 flex items-center justify-end gap-2">
                            <button
                                type="button"
                                @click="showCreateResellerModal = false"
                                class="px-3.5 py-2 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="createResellerForm.processing || Boolean(createBalanceValidationMessage)"
                                class="px-4 py-2 bg-slate-900 hover:bg-slate-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white font-extrabold text-xs rounded-xl shadow-xs transition flex items-center gap-1.5 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <svg v-if="createResellerForm.processing" class="animate-spin h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ createResellerForm.processing ? 'Membuat Akun...' : '✓ Buat & Aktifkan Akun' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>
