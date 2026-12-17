<template>
    <div class="min-h-screen bg-slate-950 text-slate-100 flex flex-col">
        <Head :title="`${portalTitle} - ${company?.name || 'WiFi Hotspot'}`" />

        <!-- Top Brand Banner -->
        <header class="bg-gradient-to-br from-slate-900 via-indigo-950 to-slate-900 border-b border-white/10">
            <div class="max-w-xl mx-auto px-4 py-5 flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <img
                        v-if="company?.logo_url"
                        :src="`/storage/${company.logo_url}`"
                        :alt="company?.name"
                        class="w-10 h-10 rounded-xl object-contain bg-white/95 p-1 shrink-0"
                    />
                    <div
                        v-else
                        class="w-10 h-10 rounded-xl bg-indigo-500/20 border border-indigo-400/30 flex items-center justify-center text-indigo-300 font-black text-lg shrink-0"
                    >
                        W
                    </div>
                    <div class="min-w-0">
                        <h1 class="text-base sm:text-lg font-extrabold text-white truncate">
                            {{ company?.name || 'WiFi Hotspot' }}
                        </h1>
                        <p class="text-xs text-indigo-200/80 truncate">
                            {{ portalTitle || 'Pembelian Voucher WiFi Mandiri 24 Jam' }}
                        </p>
                    </div>
                </div>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 shrink-0">
                    Otomatis 24 Jam
                </span>
            </div>
        </header>

        <main class="flex-1 w-full max-w-xl mx-auto px-4 py-5 space-y-5">
            <!-- Portal Disabled Notice -->
            <div
                v-if="!portalEnabled"
                class="bg-amber-500/10 border border-amber-500/30 rounded-2xl p-6 text-center space-y-2"
            >
                <p class="text-base font-bold text-amber-300">Pembelian Voucher Mandiri Dinonaktifkan</p>
                <p class="text-xs text-slate-300">
                    Silakan beli voucher WiFi melalui konter/reseller resmi terdekat atau hubungi admin
                    <span v-if="company?.phone">({{ company.phone }})</span>.
                </p>
            </div>

            <!-- Payment Gateway Not Configured -->
            <div
                v-else-if="!pgConfig?.is_configured"
                class="bg-rose-500/10 border border-rose-500/30 rounded-2xl p-6 text-center space-y-2"
            >
                <p class="text-base font-bold text-rose-300">Pembayaran Online Belum Aktif</p>
                <p class="text-xs text-slate-300">
                    Admin belum mengaktifkan metode pembayaran online. Silakan hubungi admin atau reseller WiFi terdekat.
                </p>
            </div>

            <!-- STATE A: PAID — VOUCHER READY -->
            <section v-else-if="activeOrder && activeOrder.status === 'paid'" class="space-y-4">
                <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-2xl p-5 text-center space-y-2">
                    <div class="w-12 h-12 mx-auto rounded-full bg-emerald-500/20 text-emerald-400 flex items-center justify-center text-2xl font-bold">
                        &#10003;
                    </div>
                    <h2 class="text-lg font-extrabold text-white">Pembayaran Berhasil!</h2>
                    <p class="text-xs text-emerald-200">
                        Order <span class="font-mono font-bold">{{ activeOrder.order_number }}</span> sudah lunas.
                        Voucher WiFi Anda aktif & siap digunakan sekarang.
                    </p>
                </div>

                <!-- Issued Vouchers -->
                <div class="space-y-3">
                    <div
                        v-for="(voucher, idx) in activeOrder.vouchers"
                        :key="voucher.id"
                        class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3 shadow-lg"
                    >
                        <div class="flex items-center justify-between text-xs text-slate-400">
                            <span class="font-semibold text-indigo-300">
                                {{ activeOrder.vouchers.length > 1 ? `Voucher #${idx + 1}` : 'Kode Voucher WiFi Anda' }}
                            </span>
                            <span>{{ voucher.profile_name }} &bull; {{ humanizeDuration(voucher.duration) }}</span>
                        </div>

                        <div class="bg-slate-950 border border-indigo-500/30 rounded-xl p-3.5 flex items-center justify-between gap-3">
                            <div>
                                <div class="text-[11px] uppercase tracking-wider text-slate-400">Username / Kode</div>
                                <div class="text-2xl font-mono font-black tracking-widest text-white select-all">
                                    {{ voucher.username }}
                                </div>
                                <div class="text-[11px] text-slate-400 mt-0.5">
                                    Password sama dengan kode (<span class="font-mono text-slate-200">{{ voucher.password }}</span>) &bull; Kecepatan: {{ voucher.limit_rate || 'Unlimited' }}
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="copyText(voucher.username, 'Kode voucher')"
                                class="px-3 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shrink-0 cursor-pointer"
                            >
                                Salin
                            </button>
                        </div>

                        <!-- 1-Click Auto-Login to MikroTik Hotspot -->
                        <form
                            v-if="idx === 0 && mikrotikLoginUrl"
                            :action="mikrotikLoginUrl"
                            method="post"
                            class="pt-1"
                        >
                            <input type="hidden" name="username" :value="voucher.username" />
                            <input type="hidden" name="password" :value="voucher.password" />
                            <input type="hidden" name="dst" :value="mikrotik?.link_orig || ''" />
                            <input type="hidden" name="popup" value="true" />
                            <button
                                type="submit"
                                class="w-full py-3 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-extrabold shadow-lg shadow-emerald-950/50 transition cursor-pointer"
                            >
                                Sambungkan Internet WiFi Sekarang &rarr;
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Summary Receipt -->
                <div class="bg-slate-900/80 border border-slate-800 rounded-2xl p-4 text-xs space-y-1.5 text-slate-300">
                    <div class="flex justify-between">
                        <span>Harga Paket ({{ activeOrder.quantity }}x)</span>
                        <span class="font-semibold">{{ formatRp(activeOrder.subtotal) }}</span>
                    </div>
                    <div class="flex justify-between text-slate-400">
                        <span>Biaya Layanan Payment Gateway (Ditanggung Pembeli)</span>
                        <span>{{ formatRp(activeOrder.gateway_fee) }}</span>
                    </div>
                    <div class="border-t border-slate-800 pt-1.5 flex justify-between font-bold text-white text-sm">
                        <span>Total Dibayar</span>
                        <span>{{ formatRp(activeOrder.total_amount) }}</span>
                    </div>
                </div>

                <div class="text-center pt-1">
                    <button
                        type="button"
                        @click="resetOrder"
                        class="text-xs font-semibold text-indigo-300 hover:text-indigo-200 underline cursor-pointer"
                    >
                        Beli Voucher Lagi
                    </button>
                </div>
            </section>

            <!-- STATE B: PENDING — PAYMENT INSTRUCTIONS -->
            <section v-else-if="activeOrder && activeOrder.status === 'pending'" class="space-y-4">
                <div class="bg-slate-900 border border-slate-800 rounded-2xl p-5 space-y-4 shadow-xl">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider px-2.5 py-0.5 rounded-full bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                                Menunggu Pembayaran
                            </span>
                            <h2 class="text-base font-extrabold text-white mt-2">
                                {{ activeOrder.profile_name }} &times; {{ activeOrder.quantity }} Voucher
                            </h2>
                            <p class="text-[11px] text-slate-400 font-mono">Order: {{ activeOrder.order_number }}</p>
                        </div>
                        <div class="text-right shrink-0">
                            <div class="text-[11px] text-slate-400">Batas Waktu</div>
                            <div class="text-sm font-mono font-bold text-amber-300">{{ remainingTimeLabel }}</div>
                        </div>
                    </div>

                    <!-- Amount Breakdown -->
                    <div class="bg-slate-950/90 border border-slate-800 rounded-xl p-3.5 text-xs space-y-1.5">
                        <div class="flex justify-between text-slate-300">
                            <span>Harga Voucher ({{ activeOrder.quantity }}x @ {{ formatRp(activeOrder.unit_price) }})</span>
                            <span>{{ formatRp(activeOrder.subtotal) }}</span>
                        </div>
                        <div class="flex justify-between text-slate-400">
                            <span>Biaya Layanan {{ activeOrder.payment_method_label || activeOrder.payment_channel }}</span>
                            <span>{{ formatRp(activeOrder.gateway_fee) }}</span>
                        </div>
                        <div class="border-t border-slate-800 pt-2 flex justify-between items-center">
                            <span class="font-bold text-slate-200">Total Bayar</span>
                            <span class="text-xl font-black text-emerald-400">{{ formatRp(activeOrder.total_amount) }}</span>
                        </div>
                    </div>

                    <!-- QR Code Section -->
                    <div v-if="qrDataUrl" class="bg-white rounded-2xl p-4 text-center space-y-2 max-w-[260px] mx-auto">
                        <img :src="qrDataUrl" alt="QRIS Pembayaran" class="w-48 h-48 mx-auto" />
                        <p class="text-[11px] font-bold text-slate-700">Scan QR di atas via m-Banking / E-Wallet</p>
                    </div>

                    <!-- VA / Retail Pay Code -->
                    <div v-if="activeOrder.pay_code" class="bg-indigo-950/50 border border-indigo-500/30 rounded-xl p-3.5 space-y-1.5">
                        <div class="text-[11px] font-semibold text-indigo-300">
                            Nomor Virtual Account / Kode Pembayaran ({{ activeOrder.payment_method_label || activeOrder.payment_channel }})
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-lg sm:text-xl font-mono font-black text-white tracking-wider select-all break-all">
                                {{ activeOrder.pay_code }}
                            </span>
                            <button
                                type="button"
                                @click="copyText(activeOrder.pay_code, 'Nomor VA / Kode Bayar')"
                                class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold shrink-0 cursor-pointer"
                            >
                                Salin
                            </button>
                        </div>
                    </div>

                    <!-- External Checkout URL (if provided by gateway) -->
                    <a
                        v-if="activeOrder.payment_url"
                        :href="activeOrder.payment_url"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="block w-full text-center py-2.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold transition"
                    >
                        Buka Halaman Pembayaran {{ (activeOrder.payment_provider || '').toUpperCase() }} &nearr;
                    </a>

                    <!-- Instructions -->
                    <div v-if="activeOrder.instructions?.length" class="space-y-1.5 text-xs text-slate-300">
                        <div class="font-bold text-slate-200">Cara Pembayaran:</div>
                        <ol class="list-decimal list-inside space-y-1 text-slate-400">
                            <li v-for="(step, i) in activeOrder.instructions" :key="i">{{ step }}</li>
                        </ol>
                    </div>

                    <!-- Action Buttons -->
                    <div class="pt-1 flex flex-col sm:flex-row gap-2.5">
                        <button
                            type="button"
                            @click="pollStatus(true)"
                            :disabled="checkingStatus"
                            class="flex-1 py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white text-xs font-bold cursor-pointer"
                        >
                            {{ checkingStatus ? 'Memeriksa...' : 'Saya Sudah Bayar &bull; Cek Status' }}
                        </button>
                        <button
                            type="button"
                            @click="resetOrder"
                            class="py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold cursor-pointer"
                        >
                            Ganti Paket / Metode
                        </button>
                    </div>

                    <!-- Sandbox-Only Simulator Helper -->
                    <div
                        v-if="!pgConfig?.is_production && activeOrder.payment_provider === 'simulator'"
                        class="pt-2 border-t border-slate-800 text-center"
                    >
                        <button
                            type="button"
                            @click="triggerSimulatePay"
                            :disabled="simulating"
                            class="w-full py-2 px-3 rounded-xl bg-amber-600/20 hover:bg-amber-600/30 border border-amber-500/40 text-amber-300 text-xs font-bold cursor-pointer"
                        >
                            {{ simulating ? 'Memproses...' : '[Sandbox Simulator] Simulasi Bayar Sukses' }}
                        </button>
                    </div>
                </div>
            </section>

            <!-- STATE C: EXPIRED -->
            <section v-else-if="activeOrder && activeOrder.status === 'expired'" class="bg-slate-900 border border-rose-500/30 rounded-2xl p-5 text-center space-y-3">
                <p class="text-sm font-bold text-rose-300">Pesanan {{ activeOrder.order_number }} Telah Kadaluarsa</p>
                <p class="text-xs text-slate-400">Silakan pilih paket kembali untuk membuat kode pembayaran baru.</p>
                <button
                    type="button"
                    @click="resetOrder"
                    class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold cursor-pointer"
                >
                    Buat Pesanan Baru
                </button>
            </section>

            <!-- STATE D: PACKAGE & PAYMENT SELECTION FORM -->
            <template v-else>
                <div v-if="!profiles.length" class="bg-slate-900 border border-slate-800 rounded-2xl p-6 text-center text-xs text-slate-400">
                    Belum ada paket voucher hotspot yang tersedia untuk pembelian mandiri.
                </div>

                <template v-else>
                    <!-- Step 1: Select Package -->
                    <section class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-extrabold text-white">1. Pilih Paket WiFi</h2>
                            <span class="text-[11px] text-slate-400">{{ profiles.length }} paket tersedia</span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <button
                                v-for="p in profiles"
                                :key="p.id"
                                type="button"
                                @click="selectProfile(p)"
                                class="text-left p-3.5 rounded-2xl border transition cursor-pointer"
                                :class="selectedProfileId === p.id
                                    ? 'bg-indigo-600/15 border-indigo-400 ring-2 ring-indigo-500/40'
                                    : 'bg-slate-900 border-slate-800 hover:border-slate-700'"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="font-extrabold text-sm text-white">{{ p.name }}</div>
                                    <div class="text-sm font-black text-emerald-400 shrink-0">{{ formatRp(p.price) }}</div>
                                </div>
                                <div class="mt-1.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-300">
                                    <span class="px-2 py-0.5 rounded-md bg-slate-800">{{ humanizeDuration(p.duration) }}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-slate-800">{{ p.limit_rate || 'Unlimited' }}</span>
                                    <span class="px-2 py-0.5 rounded-md bg-slate-800">{{ p.shared_users }} Perangkat</span>
                                </div>
                                <p v-if="p.description" class="text-[11px] text-slate-400 mt-1.5 line-clamp-2">{{ p.description }}</p>
                            </button>
                        </div>

                        <!-- Quantity selector -->
                        <div v-if="selectedProfile" class="bg-slate-900 border border-slate-800 rounded-2xl p-3.5 flex items-center justify-between gap-3">
                            <div>
                                <div class="text-xs font-bold text-white">Jumlah Voucher</div>
                                <div class="text-[11px] text-slate-400">Subtotal: {{ formatRp(subtotal) }}</div>
                            </div>
                            <div class="flex items-center gap-2">
                                <button
                                    type="button"
                                    @click="quantity = Math.max(1, quantity - 1)"
                                    class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-bold cursor-pointer"
                                >
                                    -
                                </button>
                                <span class="w-8 text-center font-mono font-bold text-sm text-white">{{ quantity }}</span>
                                <button
                                    type="button"
                                    @click="quantity = Math.min(20, quantity + 1)"
                                    class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-bold cursor-pointer"
                                >
                                    +
                                </button>
                            </div>
                        </div>
                    </section>

                    <!-- Step 2: Payment Channel -->
                    <section class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h2 class="text-sm font-extrabold text-white">2. Metode Pembayaran</h2>
                            <span class="text-[11px] text-amber-300 font-semibold">Biaya layanan ditanggung pembeli</span>
                        </div>

                        <div class="space-y-2">
                            <button
                                v-for="ch in computedChannels"
                                :key="ch.code"
                                type="button"
                                @click="selectedChannelCode = ch.code"
                                class="w-full text-left p-3 rounded-2xl border transition flex items-center justify-between gap-3 cursor-pointer"
                                :class="selectedChannelCode === ch.code
                                    ? 'bg-indigo-600/15 border-indigo-400 ring-2 ring-indigo-500/40'
                                    : 'bg-slate-900 border-slate-800 hover:border-slate-700'"
                            >
                                <div class="min-w-0">
                                    <div class="text-xs sm:text-sm font-bold text-white truncate">{{ ch.name }}</div>
                                    <div class="text-[11px] text-slate-400 truncate">{{ ch.group }} &bull; {{ ch.description }}</div>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="text-[11px] text-amber-300 font-semibold">+{{ formatRp(ch.buyer_fee) }}</div>
                                    <div class="text-xs font-extrabold text-white">{{ formatRp(ch.total_amount) }}</div>
                                </div>
                            </button>
                        </div>
                    </section>

                    <!-- Step 3: Optional Buyer Contact -->
                    <section class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3">
                        <h2 class="text-xs font-bold uppercase tracking-wider text-slate-300">
                            3. Data Pembeli (Opsional)
                        </h2>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">Nama / Panggilan</label>
                                <input
                                    v-model="buyerName"
                                    type="text"
                                    maxlength="80"
                                    placeholder="Contoh: Budi"
                                    class="w-full rounded-xl bg-slate-950 border border-slate-700 text-sm text-white px-3 py-2 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-400 mb-1">No. WhatsApp (Kirim Salinan Kode)</label>
                                <input
                                    v-model="buyerPhone"
                                    type="tel"
                                    maxlength="25"
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl bg-slate-950 border border-slate-700 text-sm text-white px-3 py-2 focus:border-indigo-500 focus:ring-indigo-500"
                                />
                            </div>
                        </div>
                    </section>

                    <!-- Step 4: Summary & Submit -->
                    <section class="bg-slate-900 border border-slate-800 rounded-2xl p-4 space-y-3">
                        <div class="space-y-1.5 text-xs">
                            <div class="flex justify-between text-slate-300">
                                <span>Harga Paket ({{ quantity }} &times; {{ formatRp(selectedProfile?.price || 0) }})</span>
                                <span class="font-semibold">{{ formatRp(subtotal) }}</span>
                            </div>
                            <div class="flex justify-between text-amber-300">
                                <span>Biaya Layanan Gateway (Ditanggung Pembeli)</span>
                                <span class="font-semibold">{{ formatRp(selectedChannelFee) }}</span>
                            </div>
                            <div class="border-t border-slate-800 pt-2 flex justify-between items-center">
                                <span class="font-bold text-white text-sm">Total Pembayaran</span>
                                <span class="text-xl font-black text-emerald-400">{{ formatRp(grandTotal) }}</span>
                            </div>
                        </div>

                        <!-- Minimum Gateway Warning (e.g., Duitku Rp 10.000) -->
                        <div
                            v-if="belowMinimumAmount"
                            class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 text-xs text-amber-200 space-y-2"
                        >
                            <div>
                                Minimal transaksi {{ (pgConfig?.provider || 'gateway').toUpperCase() }} adalah
                                <strong>{{ formatRp(minGatewayAmount) }}</strong>.
                                Total saat ini <strong>{{ formatRp(grandTotal) }}</strong>.
                            </div>
                            <button
                                v-if="suggestedMinQuantity > quantity && suggestedMinQuantity <= 20"
                                type="button"
                                @click="quantity = suggestedMinQuantity"
                                class="w-full py-2 px-3 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-extrabold text-xs cursor-pointer"
                            >
                                Ubah jadi {{ suggestedMinQuantity }} Voucher ({{ formatRp(suggestedMinTotal) }})
                            </button>
                        </div>

                        <div
                            v-if="errorMessage"
                            class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-200"
                        >
                            {{ errorMessage }}
                        </div>

                        <button
                            type="button"
                            @click="submitCheckout"
                            :disabled="submitting || !selectedProfile || !selectedChannelCode || belowMinimumAmount"
                            class="w-full py-3.5 px-4 rounded-xl bg-indigo-600 hover:bg-indigo-500 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-extrabold shadow-lg shadow-indigo-950/50 transition cursor-pointer"
                        >
                            {{ submitting ? 'Membuat Kode Pembayaran...' : `Bayar ${formatRp(grandTotal)} Sekarang` }}
                        </button>
                    </section>
                </template>
            </template>

            <!-- Copy Toast -->
            <div
                v-if="toastMessage"
                class="fixed bottom-5 left-1/2 -translate-x-1/2 bg-emerald-600 text-white text-xs font-bold px-4 py-2 rounded-full shadow-lg z-50"
            >
                {{ toastMessage }}
            </div>
        </main>

        <footer class="max-w-xl w-full mx-auto px-4 py-4 text-center text-[11px] text-slate-500 border-t border-slate-900">
            {{ company?.name || 'WiFi Hotspot' }} &bull; Layanan Pembelian Voucher Mandiri
        </footer>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import QRCode from 'qrcode';

const props = defineProps({
    portalEnabled: Boolean,
    portalTitle: String,
    company: Object,
    profiles: Array,
    channels: Array,
    feePolicy: Object,
    pgConfig: Object,
    mikrotik: Object,
    initialOrder: Object,
});

const selectedProfileId = ref(props.profiles?.[0]?.id ?? null);
const selectedChannelCode = ref(props.channels?.[0]?.code ?? '');
const quantity = ref(1);
const buyerName = ref('');
const buyerPhone = ref('');
const activeOrder = ref(props.initialOrder || null);
const qrDataUrl = ref('');
const submitting = ref(false);
const checkingStatus = ref(false);
const simulating = ref(false);
const errorMessage = ref('');
const toastMessage = ref('');
const nowTs = ref(Math.floor(Date.now() / 1000));

let pollTimer = null;
let countdownTimer = null;

const selectedProfile = computed(() =>
    (props.profiles || []).find((p) => p.id === selectedProfileId.value) || null
);

const subtotal = computed(() => {
    const unit = Number(selectedProfile.value?.price || 0);
    return Math.max(0, Math.round(unit * quantity.value));
});

const computeBuyerFee = (channelMeta, currentSubtotal) => {
    if (!channelMeta || currentSubtotal <= 0) return 0;
    const apiFee = Math.round(Number(channelMeta.fee || 0));
    const qrisPercent = Number(props.feePolicy?.qris_percent ?? 0.7);
    const vaFixed = Math.round(Number(props.feePolicy?.va_fixed ?? 3500));
    const retailFixed = Math.round(Number(props.feePolicy?.retail_fixed ?? 5000));
    const code = String(channelMeta.code || '').toUpperCase();
    const group = String(channelMeta.group || '');

    let configuredFee = vaFixed;
    if (group === 'E-Wallet & QR' || code === 'QRIS') {
        configuredFee = qrisPercent > 0 ? Math.ceil(currentSubtotal * (qrisPercent / 100)) : 0;
    } else if (group === 'Convenience Store' || code === 'ALFAMART' || code === 'INDOMARET') {
        configuredFee = retailFixed;
    }

    return Math.max(apiFee, configuredFee);
};

const computedChannels = computed(() =>
    (props.channels || []).map((ch) => {
        const buyerFee = computeBuyerFee(ch, subtotal.value);
        return {
            ...ch,
            buyer_fee: buyerFee,
            total_amount: subtotal.value + buyerFee,
        };
    })
);

const selectedChannelMeta = computed(() =>
    computedChannels.value.find((ch) => ch.code === selectedChannelCode.value) || null
);

const selectedChannelFee = computed(() => selectedChannelMeta.value?.buyer_fee ?? 0);
const grandTotal = computed(() => subtotal.value + selectedChannelFee.value);

const minGatewayAmount = computed(() => Number(props.pgConfig?.min_amount || 1000));
const belowMinimumAmount = computed(() => grandTotal.value < minGatewayAmount.value);

const suggestedMinQuantity = computed(() => {
    const unit = Number(selectedProfile.value?.price || 0);
    if (unit <= 0) return 1;
    for (let q = 1; q <= 20; q++) {
        const sub = unit * q;
        const fee = selectedChannelMeta.value ? computeBuyerFee(selectedChannelMeta.value, sub) : 0;
        if (sub + fee >= minGatewayAmount.value) return q;
    }
    return 20;
});

const suggestedMinTotal = computed(() => {
    const unit = Number(selectedProfile.value?.price || 0);
    const sub = unit * suggestedMinQuantity.value;
    const fee = selectedChannelMeta.value ? computeBuyerFee(selectedChannelMeta.value, sub) : 0;
    return sub + fee;
});

const mikrotikLoginUrl = computed(() =>
    props.mikrotik?.link_login || activeOrder.value?.mikrotik_login_url || ''
);

const remainingTimeLabel = computed(() => {
    if (!activeOrder.value?.expires_at) return '60:00';
    const target = Math.floor(new Date(activeOrder.value.expires_at).getTime() / 1000);
    const diff = Math.max(0, target - nowTs.value);
    const mins = Math.floor(diff / 60);
    const secs = diff % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
});

const selectProfile = (profile) => {
    selectedProfileId.value = profile.id;
    quantity.value = 1;
    errorMessage.value = '';
};

const formatRp = (val) => `Rp ${Math.round(Number(val || 0)).toLocaleString('id-ID')}`;

const humanizeDuration = (d) => {
    if (!d) return '-';
    const s = String(d).trim();
    const m = s.match(/^(\d+)\s*([mhdw])$/i);
    if (!m) return s;
    const n = m[1];
    const u = { m: 'Menit', h: 'Jam', d: 'Hari', w: 'Minggu' }[m[2].toLowerCase()] || m[2];
    return `${n} ${u}`;
};

const readXsrfToken = () => {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
};

const renderQr = async () => {
    const qrText = activeOrder.value?.qr_string;
    if (!qrText) {
        qrDataUrl.value = '';
        return;
    }
    try {
        qrDataUrl.value = await QRCode.toDataURL(qrText, { width: 240, margin: 2 });
    } catch {
        qrDataUrl.value = '';
    }
};

const updateUrlOrderParam = (orderNumber) => {
    try {
        const url = new URL(window.location.href);
        if (orderNumber) {
            url.searchParams.set('order', orderNumber);
        } else {
            url.searchParams.delete('order');
        }
        window.history.replaceState({}, '', url.toString());
    } catch {
        // ignore URL manipulation issues on restricted captive webviews
    }
};

const submitCheckout = async () => {
    if (!selectedProfile.value || !selectedChannelCode.value) return;
    errorMessage.value = '';
    submitting.value = true;

    try {
        const res = await fetch('/hotspot/beli/checkout', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readXsrfToken(),
            },
            body: JSON.stringify({
                voucher_profile_id: selectedProfile.value.id,
                quantity: quantity.value,
                channel: selectedChannelCode.value,
                buyer_name: buyerName.value.trim() || null,
                buyer_phone: buyerPhone.value.trim() || null,
                client_mac: props.mikrotik?.mac || null,
                client_ip: props.mikrotik?.ip || null,
                mikrotik_login_url: props.mikrotik?.link_login || null,
                company_id: props.mikrotik?.company_id || null,
            }),
        });

        const data = await res.json();
        if (!res.ok || !data.success) {
            errorMessage.value = data.message || 'Gagal membuat transaksi pembayaran.';
            return;
        }

        activeOrder.value = data.order;
        updateUrlOrderParam(data.order.order_number);
    } catch {
        errorMessage.value = 'Gagal menghubungi server. Pastikan WiFi masih terhubung.';
    } finally {
        submitting.value = false;
    }
};

const pollStatus = async (manual = false) => {
    if (!activeOrder.value?.order_number || activeOrder.value.status !== 'pending') return;
    if (manual) checkingStatus.value = true;

    try {
        const res = await fetch(`/hotspot/beli/status/${encodeURIComponent(activeOrder.value.order_number)}`, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (res.ok) {
            const data = await res.json();
            if (data.success && data.order) {
                activeOrder.value = data.order;
            }
        }
    } catch {
        // silent retry on next interval
    } finally {
        if (manual) checkingStatus.value = false;
    }
};

const triggerSimulatePay = async () => {
    if (!activeOrder.value?.order_number) return;
    simulating.value = true;
    try {
        const res = await fetch(`/hotspot/beli/simulate/${encodeURIComponent(activeOrder.value.order_number)}`, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': readXsrfToken(),
            },
        });
        const data = await res.json();
        if (data.success && data.order) {
            activeOrder.value = data.order;
        }
    } finally {
        simulating.value = false;
    }
};

const resetOrder = () => {
    activeOrder.value = null;
    qrDataUrl.value = '';
    errorMessage.value = '';
    updateUrlOrderParam(null);
};

const copyText = async (text, label) => {
    try {
        await navigator.clipboard.writeText(String(text || ''));
        toastMessage.value = `${label} disalin!`;
        setTimeout(() => {
            toastMessage.value = '';
        }, 2200);
    } catch {
        toastMessage.value = 'Tekan & tahan teks untuk menyalin.';
        setTimeout(() => {
            toastMessage.value = '';
        }, 2200);
    }
};

watch(
    () => activeOrder.value?.qr_string,
    () => {
        renderQr();
    },
    { immediate: true }
);

watch(
    () => activeOrder.value?.status,
    (newStatus) => {
        if (pollTimer) {
            clearInterval(pollTimer);
            pollTimer = null;
        }
        if (newStatus === 'pending') {
            pollTimer = setInterval(() => pollStatus(false), 4000);
        }
    },
    { immediate: true }
);

onMounted(() => {
    countdownTimer = setInterval(() => {
        nowTs.value = Math.floor(Date.now() / 1000);
    }, 1000);
});

onBeforeUnmount(() => {
    if (pollTimer) clearInterval(pollTimer);
    if (countdownTimer) clearInterval(countdownTimer);
});
</script>
