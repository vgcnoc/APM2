<template>
    <Teleport to="body">
        <div
            v-if="show && voucher"
            class="fixed inset-0 z-[120] flex items-center justify-center p-3 sm:p-4 overflow-y-auto"
            role="dialog"
            aria-modal="true"
        >
            <div class="fixed inset-0 bg-slate-900/65 backdrop-blur-sm transition-opacity" @click="emit('close')"></div>

            <div class="relative bg-white dark:bg-slate-900 rounded-3xl w-full max-w-lg shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden flex flex-col max-h-[92vh] z-10">
                <!-- Header -->
                <div class="px-5 sm:px-6 py-4 bg-gradient-to-r from-emerald-600 to-teal-600 text-white flex items-center justify-between shrink-0">
                    <div class="min-w-0 pr-2">
                        <h3 class="text-base sm:text-lg font-black tracking-tight flex items-center gap-2">
                            <span>🔄</span>
                            <span>Perpanjang Masa Aktif Voucher</span>
                        </h3>
                        <p class="text-xs text-emerald-100 mt-0.5">
                            Kode login &amp; password tetap sama agar tidak perlu ganti di perangkat.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="emit('close')"
                        class="p-1.5 rounded-xl text-white/80 hover:text-white hover:bg-white/15 transition cursor-pointer shrink-0"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <!-- Body -->
                <form @submit.prevent="submitRenew" class="p-5 sm:p-6 overflow-y-auto flex-1 space-y-4 text-xs">
                    <!-- Voucher Info Card -->
                    <div class="p-3.5 rounded-2xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/70 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300 block">
                                Kode / Username Dipertahankan
                            </span>
                            <div class="text-base font-black font-mono text-slate-900 dark:text-white tracking-wider mt-0.5">
                                {{ voucher.code }}
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">
                                Password: <strong class="font-mono">{{ voucher.password || voucher.code }}</strong>
                            </div>
                        </div>
                        <span class="px-2.5 py-1 rounded-xl text-[10px] font-black bg-white dark:bg-slate-800 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-700 shrink-0 shadow-2xs">
                            ✓ Timer Reset 0
                        </span>
                    </div>

                    <!-- Pilih Profil Paket Baru / Sama -->
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                            Pilih Profil Paket Voucher <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="form.voucher_profile_id"
                            required
                            class="w-full px-3.5 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                        >
                            <option v-for="p in availableProfiles" :key="p.id" :value="p.id">
                                {{ p.name }} ({{ p.duration || '-' }}) - {{ isResellerPortal ? ('Modal Rp ' + formatRupiah(Math.max(0, Number(p.price || 0) - Number(p.fee_reseller || 0)))) : ('Rp ' + formatRupiah(p.price)) }}
                            </option>
                        </select>
                        <p v-if="form.errors.voucher_profile_id" class="text-[11px] text-rose-500 font-semibold mt-1">
                            {{ form.errors.voucher_profile_id }}
                        </p>
                    </div>

                    <!-- Pengaturan Khusus Admin: Reseller, Metode Bayar, Harga Khusus -->
                    <template v-if="!isResellerPortal">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                                    Pemilik / Reseller
                                </label>
                                <select
                                    v-model="form.reseller_id"
                                    @change="onResellerChange"
                                    class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs font-semibold text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                >
                                    <option value="">🏢 Kantor / System</option>
                                    <option v-for="r in resellers" :key="r.id" :value="r.id">
                                        👤 {{ getResellerLabel(r) }} (Saldo: Rp {{ formatRupiah(r.balance) }})
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-300 mb-1.5">
                                    Metode Pembayaran
                                </label>
                                <select
                                    v-model="form.payment_mode"
                                    class="w-full px-3 py-2.5 bg-slate-50 dark:bg-slate-800 border border-slate-300 dark:border-slate-700 rounded-xl text-xs font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                                >
                                    <option value="balance" :disabled="!form.reseller_id || isForceSystemKasbon">💳 Potong Saldo Reseller</option>
                                    <option value="kasbon">⏳ Kasbon / Belum Bayar (Piutang)</option>
                                    <option value="cash" :disabled="isForceSystemKasbon">💵 Tunai / Cash ke Kantor</option>
                                    <option value="free">🎁 Gratis Kantor (Rp 0)</option>
                                </select>
                                <p v-if="isForceSystemKasbon" class="text-[10px] font-bold text-rose-700 dark:text-rose-300 mt-1">
                                    🔒 Paket bertanda Wajib Kasbon: wajib masuk Penagihan Kasbon &amp; Validasi.
                                </p>
                            </div>
                        </div>

                        <!-- Harga Khusus Kantor (Opsional) -->
                        <div v-if="form.payment_mode !== 'free'" class="p-3.5 rounded-2xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/70 space-y-1.5">
                            <div class="flex items-center justify-between gap-2">
                                <label class="text-[11px] font-extrabold uppercase tracking-wider text-amber-900 dark:text-amber-300">
                                    🏷️ Harga Khusus Kantor (Opsional)
                                </label>
                                <span class="text-[10px] font-mono text-amber-700 dark:text-amber-400">
                                    Normal: Rp {{ formatRupiah(selectedProfile?.price || 0) }}
                                </span>
                            </div>
                            <input
                                type="number"
                                min="0"
                                step="500"
                                v-model="form.custom_price"
                                placeholder="Kosongkan untuk ikut harga paket normal..."
                                class="w-full px-3.5 py-2 bg-white dark:bg-slate-900 border border-amber-300 dark:border-amber-700 rounded-xl text-xs font-mono font-bold text-slate-900 dark:text-white focus:ring-2 focus:ring-amber-500 focus:border-amber-500"
                            />
                            <p class="text-[10.5px] text-amber-800 dark:text-amber-300/90 leading-snug">
                                Isi jika reseller membeli langsung ke kantor dengan harga spesial (misal paket 30 hari khusus reseller Rp 25.000). Jika kosong, otomatis memakai tarif normal paket.
                            </p>
                        </div>

                        <!-- Pengaturan Kasbon / Belum Bayar -->
                        <div v-if="form.payment_mode === 'kasbon'" class="p-3.5 rounded-2xl bg-rose-50/70 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/70 space-y-2.5">
                            <div class="text-[11px] font-extrabold uppercase tracking-wider text-rose-900 dark:text-rose-300">
                                ⏳ Jadwal Tagihan &amp; Jatuh Tempo Kasbon
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-rose-800 dark:text-rose-300 mb-1">
                                        Tanggal Order
                                    </label>
                                    <input
                                        type="date"
                                        v-model="form.order_date"
                                        required
                                        class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-xl text-xs font-mono text-slate-900 dark:text-white"
                                    />
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold uppercase text-rose-800 dark:text-rose-300 mb-1">
                                        Tanggal Jatuh Tempo
                                    </label>
                                    <input
                                        type="date"
                                        v-model="form.due_date"
                                        :min="form.order_date"
                                        required
                                        class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-xl text-xs font-mono text-slate-900 dark:text-white"
                                    />
                                </div>
                            </div>
                            <div>
                                <label class="block text-[10px] font-bold uppercase text-rose-800 dark:text-rose-300 mb-1">
                                    Catatan Kasbon / Janji Bayar (Opsional)
                                </label>
                                <input
                                    type="text"
                                    v-model="form.kasbon_notes"
                                    placeholder="Contoh: Pembeli bayar besok / Transfer akhir minggu"
                                    class="w-full px-3 py-2 bg-white dark:bg-slate-900 border border-rose-300 dark:border-rose-700 rounded-xl text-xs text-slate-900 dark:text-white"
                                />
                            </div>
                            <p class="text-[10.5px] text-rose-800 dark:text-rose-300/90 leading-snug">
                                <template v-if="form.reseller_id">
                                    💡 Saldo reseller <strong>tidak terpotong</strong> sekarang. Sistem otomatis menerbitkan <strong>Invoice Kasbon</strong> di menu <em>Penagihan Kasbon</em> &amp; <em>Tagihan Reseller</em>.
                                </template>
                                <template v-else-if="isForceSystemKasbon">
                                    🔒 Paket bertanda <strong>Wajib Kasbon</strong>: Invoice tagihan otomatis masuk ke menu <em>Penagihan Kasbon</em> dan pelunasannya wajib melalui <strong>Penagihan Kasbon + Validasi Finance</strong>.
                                </template>
                                <template v-else>
                                    💡 Voucher langsung aktif dan ditandai <strong>Belum Lunas (Kasbon)</strong> di daftar voucher beserta tombol <strong>Lunasi</strong> saat pembayaran diterima nanti.
                                </template>
                            </p>
                        </div>
                    </template>

                    <!-- Ringkasan Biaya -->
                    <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 dark:text-slate-400">Paket &amp; Durasi Baru:</span>
                            <strong class="text-slate-900 dark:text-white">{{ selectedProfile?.name || '-' }} ({{ selectedProfile?.duration || '-' }})</strong>
                        </div>
                        <div v-if="form.payment_mode !== 'free' && !hasCustomPrice" class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 dark:text-slate-400">Harga Jual Paket:</span>
                            <span class="font-mono font-bold text-slate-800 dark:text-slate-200">Rp {{ formatRupiah(selectedProfile?.price || 0) }}</span>
                        </div>
                        <div v-if="(form.payment_mode === 'balance' || (form.payment_mode === 'kasbon' && form.reseller_id)) && !hasCustomPrice && Number(selectedProfile?.fee_reseller || 0) > 0" class="flex items-center justify-between text-xs">
                            <span class="text-slate-500 dark:text-slate-400">Komisi / Margin Reseller:</span>
                            <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400">- Rp {{ formatRupiah(selectedProfile?.fee_reseller || 0) }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs pt-1.5 border-t border-slate-200 dark:border-slate-700">
                            <span class="font-extrabold text-slate-700 dark:text-slate-200">
                                {{ form.payment_mode === 'free' ? 'Total Biaya:' : (form.payment_mode === 'cash' ? 'Total Bayar Tunai:' : (form.payment_mode === 'kasbon' ? 'Total Tagihan Kasbon (Belum Bayar):' : 'Total Potong Saldo Reseller:')) }}
                            </span>
                            <span class="text-sm font-black font-mono" :class="form.payment_mode === 'kasbon' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">
                                Rp {{ formatRupiah(effectiveCost) }}
                            </span>
                        </div>
                        <div v-if="isResellerPortal && currentReseller" class="flex items-center justify-between text-[11px] pt-1">
                            <span class="text-slate-500 dark:text-slate-400">Sisa Saldo Anda Saat Ini:</span>
                            <span class="font-mono font-bold" :class="Number(currentReseller.balance || 0) < effectiveCost ? 'text-rose-600' : 'text-indigo-600 dark:text-indigo-400'">
                                Rp {{ formatRupiah(currentReseller.balance || 0) }}
                            </span>
                        </div>
                    </div>

                    <!-- Opsional: Password & Data Pemakai -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                                Ubah Password (Opsional)
                            </label>
                            <input
                                type="text"
                                v-model="form.password"
                                placeholder="Kosongkan = tetap sama"
                                class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs font-mono text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">
                                Nama Pemakai (Opsional)
                            </label>
                            <input
                                type="text"
                                v-model="form.buyer_name"
                                placeholder="Misal: HP Reseller / Budi"
                                class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
                            />
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 flex items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="emit('close')"
                            class="px-4 py-2.5 rounded-xl border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="form.processing || insufficientBalance"
                            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-md shadow-emerald-600/20 flex items-center gap-1.5 cursor-pointer disabled:opacity-50"
                        >
                            <svg v-if="form.processing" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span>{{ form.processing ? 'Memperpanjang...' : '✓ Perpanjang Sekarang' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { computed, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Swal from 'sweetalert2';

const props = defineProps({
    show: { type: Boolean, default: false },
    voucher: { type: Object, default: null },
    profiles: { type: Array, default: () => [] },
    resellers: { type: Array, default: () => [] },
    isResellerPortal: { type: Boolean, default: false },
    currentReseller: { type: Object, default: null },
});

const emit = defineEmits(['close', 'renewed']);

const availableProfiles = computed(() => {
    const list = (props.profiles || []).filter(p => !p.is_customer_free);
    if (props.isResellerPortal) {
        return list.filter(p => Number(p.price || 0) > 0);
    }
    return list;
});

const todayDateStr = () => new Date().toISOString().slice(0, 10);
const tomorrowDateStr = () => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return d.toISOString().slice(0, 10);
};

const form = useForm({
    voucher_profile_id: '',
    payment_mode: 'balance',
    custom_price: '',
    reseller_id: '',
    order_date: todayDateStr(),
    due_date: tomorrowDateStr(),
    kasbon_notes: '',
    password: '',
    buyer_name: '',
    buyer_phone: '',
});

const resetFromVoucher = () => {
    if (!props.voucher) return;
    const prevProfileId = props.voucher.voucher_profile_id || props.voucher.profile_id || availableProfiles.value[0]?.id || '';
    const prevResellerId = props.voucher.reseller_id || props.currentReseller?.id || '';

    form.voucher_profile_id = prevProfileId;
    form.reseller_id = prevResellerId || '';
    form.payment_mode = props.isResellerPortal
        ? 'balance'
        : (prevResellerId ? 'balance' : 'cash');
    form.custom_price = '';
    form.order_date = todayDateStr();
    form.due_date = tomorrowDateStr();
    form.kasbon_notes = '';
    form.password = '';
    form.buyer_name = props.voucher.buyer_name || '';
    form.buyer_phone = props.voucher.buyer_phone || '';
    form.clearErrors();
};

watch(
    () => [props.show, props.voucher?.id],
    ([isOpen]) => {
        if (isOpen && props.voucher) {
            resetFromVoucher();
        }
    },
    { immediate: true }
);

const onResellerChange = () => {
    if (!form.reseller_id && form.payment_mode === 'balance') {
        form.payment_mode = 'cash';
    } else if (form.reseller_id && form.payment_mode === 'cash' && !props.voucher?.payment_method) {
        form.payment_mode = 'balance';
    }
};

const selectedProfile = computed(() => {
    return availableProfiles.value.find(p => String(p.id) === String(form.voucher_profile_id)) || null;
});

const isForceSystemKasbon = computed(() => {
    return !props.isResellerPortal && form.payment_mode !== 'free' && !form.reseller_id && Boolean(selectedProfile.value?.require_kasbon);
});

watch(isForceSystemKasbon, (forced) => {
    if (forced) {
        form.payment_mode = 'kasbon';
    }
}, { immediate: true });

const hasCustomPrice = computed(() => {
    return !props.isResellerPortal && form.custom_price !== '' && form.custom_price !== null && !isNaN(Number(form.custom_price));
});

const effectiveCost = computed(() => {
    if (form.payment_mode === 'free') return 0;
    if (hasCustomPrice.value) return Math.max(0, Number(form.custom_price));
    const sellPrice = Number(selectedProfile.value?.price || 0);
    if (form.payment_mode === 'cash' || (form.payment_mode === 'kasbon' && !form.reseller_id)) {
        return Math.max(0, sellPrice);
    }
    const margin = Number(selectedProfile.value?.fee_reseller || 0);
    return Math.max(0, sellPrice - margin);
});

const insufficientBalance = computed(() => {
    if (!props.isResellerPortal || !props.currentReseller) return false;
    return Number(props.currentReseller.balance || 0) < effectiveCost.value;
});

const formatRupiah = (n) => new Intl.NumberFormat('id-ID').format(Number(n || 0));

const getResellerLabel = (r) => {
    return r?.customer?.name || r?.user?.name || r?.name || r?.outlet_name || (`Reseller #${r?.id}`);
};

const submitRenew = () => {
    if (!props.voucher) return;
    form.post(route('vouchers.renew', props.voucher.id), {
        preserveScroll: true,
        onSuccess: (pageRes) => {
            const flashErr = pageRes?.props?.flash?.error;
            if (flashErr) {
                Swal.fire('Gagal Memperpanjang', flashErr, 'error');
                return;
            }
            const msg = pageRes?.props?.flash?.success || `Voucher ${props.voucher.code} berhasil diperpanjang!`;
            emit('renewed');
            emit('close');
            Swal.fire({
                icon: 'success',
                title: 'Berhasil Diperpanjang!',
                text: msg,
                confirmButtonColor: '#059669',
            });
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {}).flat()[0] || 'Gagal memperpanjang voucher.';
            Swal.fire('Gagal Memperpanjang', firstErr, 'error');
        },
    });
};
</script>
