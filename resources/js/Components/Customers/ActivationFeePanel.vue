<template>
    <div class="bg-gradient-to-br from-emerald-50/90 via-teal-50/50 to-slate-50 p-4 rounded-xl border border-emerald-200 shadow-xs space-y-3">
        <div class="flex items-center justify-between border-b border-emerald-100 pb-2.5 gap-2 flex-wrap">
            <div class="flex items-center gap-2">
                <div class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center text-sm shadow-xs font-bold">
                    ⚡
                </div>
                <div>
                    <h4 class="text-xs font-bold text-emerald-950 uppercase tracking-wider">
                        Modul Fee Booking, Survey &amp; Instalasi
                    </h4>
                    <p class="text-[10px] text-emerald-700">
                        {{ preview.booking?.destination === 'wallet'
                            ? 'Pilih Ikuti Master Fee, Sesuaikan Nominal, atau Nonaktifkan (Rp 0). Fee Booking masuk Dompet Afiliasi; Survey & Instalasi masuk Insentif.'
                            : 'Pilih Ikuti Master Fee untuk memakai standar Master Fee, Sesuaikan Nominal untuk ubah tarif, atau Nonaktifkan (Rp 0).' }}
                    </p>
                </div>
            </div>
            <div class="text-right">
                <span class="text-[11px] font-extrabold px-2.5 py-1 rounded-lg bg-emerald-600 text-white shadow-2xs">
                    Total: {{ formatRupiah(preview.totalAmount) }}
                </span>
            </div>
        </div>

        <div class="space-y-2.5 text-xs">
            <!-- 1. Fee Booking (Sales / Affiliate) -->
            <div class="p-3 rounded-lg bg-white/95 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                        <span class="text-[11px] font-bold text-emerald-950">
                            {{ preview.booking?.destination === 'wallet' ? 'Komisi Booking (Affiliate)' : 'Fee Booking (Sales / Referral)' }}
                        </span>
                        <span v-if="preview.bookingLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="isEditMode && customer?.recorded_fees?.booking?.has_record" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.booking.status || 'pending' }})
                        </span>
                        <span v-if="masterFeeConfig?.booking?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Master Fee: Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.booking && !masterFeeConfig.booking.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Master Fee: Nonaktif
                        </span>
                    </div>
                    <span v-if="preview.booking" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.booking.amount) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.bookingDisabledReason || 'Rp 0' }}
                    </span>
                </div>

                <!-- Mode Selector Fee Booking -->
                <div v-if="preview.canEditBooking && !preview.bookingLocked" class="grid grid-cols-3 gap-1.5 pt-0.5">
                    <button
                        type="button"
                        @click="setFeeMode('booking', 'master')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_booking_mode === 'master'
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✓ Ikuti Master Fee
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('booking', 'custom')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_booking_mode === 'custom'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✏️ Sesuaikan Nominal
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('booking', 'off')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_booking_mode === 'off'
                                ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ⊘ Nonaktifkan (Rp 0)
                    </button>
                </div>

                <div v-if="preview.canEditBooking && !preview.bookingLocked && form.fee_booking_mode === 'custom'" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center pt-1">
                    <div v-if="masterFeeConfig?.booking?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('booking', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] text-slate-700 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">— Pilih Master Fee Booking —</option>
                            <option v-for="opt in masterFeeConfig.booking.options" :key="'mb-' + opt.id" :value="opt.nominal">
                                {{ opt.name }} ({{ formatRupiah(opt.nominal) }} • {{ opt.mode }})
                            </option>
                        </select>
                    </div>
                    <div :class="masterFeeConfig?.booking?.options?.length ? 'sm:col-span-6' : 'sm:col-span-12'" class="flex items-center gap-1.5">
                        <span class="text-[10px] text-slate-500 font-semibold">Rp</span>
                        <input
                            type="number"
                            min="0"
                            step="1000"
                            v-model.number="form.fee_booking_amount"
                            placeholder="Nominal Fee Booking"
                            class="w-full bg-white border border-indigo-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-indigo-950 focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                </div>

                <div v-if="preview.booking" class="flex items-center justify-between text-[11px] text-slate-600 gap-2 flex-wrap">
                    <span>
                        {{ preview.booking.name }}
                        <span class="text-[10px] text-slate-400">({{ preview.booking.role || 'Sales' }})</span>
                        <span v-if="preview.booking.referralCode" class="ml-1 font-mono text-[10px] text-indigo-600 font-semibold">[{{ preview.booking.referralCode }}]</span>
                    </span>
                    <span v-if="preview.booking.destination === 'wallet'" class="text-[10px] text-indigo-700 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200 font-semibold">
                        Masuk Dompet Afiliasi
                    </span>
                    <span v-else class="text-[10px] text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded border border-emerald-200">
                        Masuk Insentif Payroll
                    </span>
                </div>
            </div>

            <!-- 2. Fee Survey (Surveyor) -->
            <div class="p-3 rounded-lg bg-white/95 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                        <span class="text-[11px] font-bold text-emerald-950">Fee Survey</span>
                        <span v-if="preview.surveyLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="isEditMode && customer?.recorded_fees?.survey?.has_record" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.survey.status || 'pending' }})
                        </span>
                        <span v-if="masterFeeConfig?.survey?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Master Fee: Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.survey && !masterFeeConfig.survey.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Master Fee: Nonaktif
                        </span>
                    </div>
                    <span v-if="preview.surveys.length > 0" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.surveys.reduce((sum, s) => sum + s.amount, 0)) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.surveyDisabledReason || 'Rp 0' }}
                    </span>
                </div>

                <!-- Mode Selector Fee Survey -->
                <div v-if="preview.canEditSurvey && !preview.surveyLocked" class="grid grid-cols-3 gap-1.5 pt-0.5">
                    <button
                        type="button"
                        @click="setFeeMode('survey', 'master')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_survey_mode === 'master'
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✓ Ikuti Master Fee
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('survey', 'custom')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_survey_mode === 'custom'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✏️ Sesuaikan Nominal
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('survey', 'off')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_survey_mode === 'off'
                                ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ⊘ Nonaktifkan (Rp 0)
                    </button>
                </div>

                <div v-if="preview.canEditSurvey && !preview.surveyLocked && form.fee_survey_mode === 'custom'" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center pt-1">
                    <div v-if="masterFeeConfig?.survey?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('survey', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] text-slate-700 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">— Pilih Master Fee Survey —</option>
                            <option v-for="opt in masterFeeConfig.survey.options" :key="'ms-' + opt.id" :value="opt.nominal">
                                {{ opt.name }} ({{ formatRupiah(opt.nominal) }} • {{ opt.mode }})
                            </option>
                        </select>
                    </div>
                    <div :class="masterFeeConfig?.survey?.options?.length ? 'sm:col-span-6' : 'sm:col-span-12'" class="flex items-center gap-1.5">
                        <span class="text-[10px] text-slate-500 font-semibold">Rp</span>
                        <input
                            type="number"
                            min="0"
                            step="1000"
                            v-model.number="form.fee_survey_amount"
                            placeholder="Nominal Fee Survey / surveyor"
                            class="w-full bg-white border border-indigo-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-indigo-950 focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                </div>

                <div v-if="preview.surveys.length > 0" class="space-y-1">
                    <div v-for="s in preview.surveys" :key="'srv-' + s.id" class="flex items-center justify-between text-[11px] text-slate-600">
                        <span>{{ s.name }} <span class="text-[10px] text-slate-400">({{ s.role || 'Surveyor' }})</span></span>
                        <span class="font-mono text-emerald-700 font-semibold">{{ formatRupiah(s.amount) }}</span>
                    </div>
                </div>
            </div>

            <!-- 3. Fee Instalasi / Pasang (Teknisi) -->
            <div class="p-3 rounded-lg bg-white/95 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <div class="flex items-center gap-1.5 flex-wrap">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span class="text-[11px] font-bold text-emerald-950">Fee Pasang / Instalasi (Teknisi)</span>
                        <span v-if="preview.pasangLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="isEditMode && customer?.recorded_fees?.pasang?.has_record" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.pasang.status || 'pending' }})
                        </span>
                        <span v-if="masterFeeConfig?.pasang?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Master Fee: Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.pasang && !masterFeeConfig.pasang.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Master Fee: Nonaktif
                        </span>
                    </div>
                    <span v-if="preview.installers.length > 0" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.installers.reduce((sum, i) => sum + i.amount, 0)) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.pasangDisabledReason || 'Rp 0' }}
                    </span>
                </div>

                <!-- Mode Selector Fee Pasang -->
                <div v-if="preview.canEditPasang && !preview.pasangLocked" class="grid grid-cols-3 gap-1.5 pt-0.5">
                    <button
                        type="button"
                        @click="setFeeMode('pasang', 'master')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_pasang_mode === 'master'
                                ? 'bg-emerald-600 text-white border-emerald-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✓ Ikuti Master Fee
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('pasang', 'custom')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_pasang_mode === 'custom'
                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ✏️ Sesuaikan Nominal
                    </button>
                    <button
                        type="button"
                        @click="setFeeMode('pasang', 'off')"
                        :class="[
                            'px-2 py-1.5 rounded-lg border text-[10.5px] font-bold transition-all text-center cursor-pointer',
                            form.fee_pasang_mode === 'off'
                                ? 'bg-rose-600 text-white border-rose-600 shadow-2xs'
                                : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'
                        ]"
                    >
                        ⊘ Nonaktifkan (Rp 0)
                    </button>
                </div>

                <div v-if="preview.canEditPasang && !preview.pasangLocked && form.fee_pasang_mode === 'custom'" class="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center pt-1">
                    <div v-if="masterFeeConfig?.pasang?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('pasang', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1.5 text-[11px] text-slate-700 focus:ring-1 focus:ring-indigo-500"
                        >
                            <option value="">— Pilih Master Fee Pasang —</option>
                            <option v-for="opt in masterFeeConfig.pasang.options" :key="'mp-' + opt.id" :value="opt.nominal">
                                {{ opt.name }} ({{ formatRupiah(opt.nominal) }} • {{ opt.mode }})
                            </option>
                        </select>
                    </div>
                    <div :class="masterFeeConfig?.pasang?.options?.length ? 'sm:col-span-6' : 'sm:col-span-12'" class="flex items-center gap-1.5">
                        <span class="text-[10px] text-slate-500 font-semibold">Rp</span>
                        <input
                            type="number"
                            min="0"
                            step="1000"
                            v-model="form.fee_pasang_amount"
                            placeholder="Nominal Fee Pasang / teknisi"
                            class="w-full bg-white border border-indigo-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-indigo-950 focus:ring-1 focus:ring-indigo-500"
                        />
                    </div>
                </div>

                <div v-if="preview.installers.length > 0" class="space-y-1">
                    <div v-for="t in preview.installers" :key="'inst-' + t.id" class="flex items-center justify-between text-[11px] text-slate-600">
                        <span>{{ t.name }} <span class="text-[10px] text-slate-400">({{ t.role || 'Teknisi' }})</span></span>
                        <span class="font-mono text-emerald-700 font-semibold">{{ formatRupiah(t.amount) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <p class="text-[10px] text-emerald-800 leading-tight">
            💡 <em>Default <strong>Ikuti Master Fee</strong> memakai tarif standar dari Master Data → Master Fee (atau tarif khusus sales/teknisi). Setiap teknisi instalasi menerima nominal penuh masing-masing (fee berstatus sudah dibayar payroll dikunci otomatis).</em>
        </p>
    </div>
</template>

<script setup>
const props = defineProps({
    preview: { type: Object, required: true },
    form: { type: Object, required: true },
    customer: { type: Object, default: null },
    masterFeeConfig: { type: Object, default: () => ({}) },
    masterFees: { type: Object, default: () => ({ booking: 35000, survey: 15000, pasang: 35000 }) },
    masterFeePasang: { type: Number, default: 35000 },
    isEditMode: { type: Boolean, default: false },
});

const formatRupiah = (val) => 'Rp ' + Number(val || 0).toLocaleString('id-ID');

const resolveDefaultFee = (feeKey) => {
    const cust = props.customer;
    if (feeKey === 'booking') {
        const cfg = props.masterFeeConfig?.booking || {};
        if (cust?.affiliate_info && Number(cust.affiliate_info.booking_commission_rate) > 0) {
            return Number(cust.affiliate_info.booking_commission_rate);
        }
        if (cust?.sales && Number(cust.sales.booking_fee) > 0) {
            return Number(cust.sales.booking_fee);
        }
        return Number(cfg.default ?? props.masterFees?.booking ?? 35000);
    }
    if (feeKey === 'survey') {
        const cfg = props.masterFeeConfig?.survey || {};
        return Number(cfg.default ?? props.masterFees?.survey ?? 15000);
    }
    if (feeKey === 'pasang') {
        const cfg = props.masterFeeConfig?.pasang || {};
        return Number(cfg.default ?? props.masterFees?.pasang ?? props.masterFeePasang ?? 35000);
    }
    return 0;
};

const setFeeMode = (feeKey, mode) => {
    const cfg = props.masterFeeConfig?.[feeKey] || {};
    props.form[`fee_${feeKey}_mode`] = mode;

    if (mode === 'master') {
        const isMasterAutoActive = cfg.feature_enabled !== false && cfg.default_apply !== false;
        props.form[`apply_fee_${feeKey}`] = Boolean(isMasterAutoActive);
        props.form[`fee_${feeKey}_amount`] = '';
    } else if (mode === 'custom') {
        props.form[`apply_fee_${feeKey}`] = true;
        const cur = props.form[`fee_${feeKey}_amount`];
        if (cur === '' || cur === null || cur === undefined || Number(cur) <= 0) {
            props.form[`fee_${feeKey}_amount`] = resolveDefaultFee(feeKey);
        }
    } else {
        props.form[`apply_fee_${feeKey}`] = false;
        props.form[`fee_${feeKey}_amount`] = 0;
    }
};

const applyPreset = (feeKey, event) => {
    const raw = event?.target?.value;
    if (raw === '' || raw === null || raw === undefined) return;
    const val = Math.max(0, Number(raw));
    props.form[`fee_${feeKey}_mode`] = 'custom';
    props.form[`apply_fee_${feeKey}`] = true;
    props.form[`fee_${feeKey}_amount`] = val;
    event.target.value = '';
};
</script>
