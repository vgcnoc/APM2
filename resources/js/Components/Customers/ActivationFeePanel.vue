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
                            ? 'Sesuaikan fee per pelanggan. Fee Booking masuk Dompet Afiliasi; Survey & Instalasi masuk Insentif.'
                            : 'Sesuaikan aktif/nominal Fee Booking, Fee Survey & Fee Instalasi (Master Fee) sesuai kebutuhan.' }}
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
            <div class="p-2.5 rounded-lg bg-white/90 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="form.apply_fee_booking"
                            :disabled="!preview.canEditBooking || preview.bookingLocked"
                            class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-50"
                        />
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>
                        <span class="text-[11px] font-bold text-emerald-900">
                            {{ preview.booking?.destination === 'wallet' ? 'Komisi Booking (Affiliate)' : 'Fee Booking (Sales / Referral)' }}
                        </span>
                        <span v-if="preview.bookingLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="masterFeeConfig?.booking?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Mode Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.booking && !masterFeeConfig.booking.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Nonaktif di Master Fee
                        </span>
                        <span v-if="isEditMode && customer?.recorded_fees?.booking?.has_record && !preview.bookingLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.booking.status || 'pending' }})
                        </span>
                    </label>
                    <span v-if="preview.booking" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.booking.amount) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.bookingDisabledReason || 'Rp 0 (Tidak Diterapkan)' }}
                    </span>
                </div>

                <div v-if="preview.canEditBooking && !preview.bookingLocked && form.apply_fee_booking" class="pl-5 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                    <div v-if="masterFeeConfig?.booking?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('booking', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-[11px] text-slate-700 focus:ring-1 focus:ring-emerald-500"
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
                            class="w-full bg-white border border-emerald-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-emerald-900 focus:ring-1 focus:ring-emerald-500"
                        />
                        <button
                            type="button"
                            @click="resetDefault('booking')"
                            title="Kembalikan ke tarif standar"
                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[10px] font-semibold text-slate-600 whitespace-nowrap"
                        >
                            Default
                        </button>
                    </div>
                </div>

                <div v-if="preview.booking" class="flex items-center justify-between text-[11px] text-slate-600 pl-5 gap-2 flex-wrap">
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
            <div class="p-2.5 rounded-lg bg-white/90 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="form.apply_fee_survey"
                            :disabled="!preview.canEditSurvey || preview.surveyLocked"
                            class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-50"
                        />
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                        <span class="text-[11px] font-bold text-emerald-900">Fee Survey</span>
                        <span v-if="preview.surveyLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="masterFeeConfig?.survey?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Mode Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.survey && !masterFeeConfig.survey.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Nonaktif di Master Fee
                        </span>
                        <span v-if="isEditMode && customer?.recorded_fees?.survey?.has_record && !preview.surveyLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.survey.status || 'pending' }})
                        </span>
                    </label>
                    <span v-if="preview.surveys.length > 0" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.surveys.reduce((sum, s) => sum + s.amount, 0)) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.surveyDisabledReason || 'Rp 0 (Tanpa Survey)' }}
                    </span>
                </div>

                <div v-if="preview.canEditSurvey && !preview.surveyLocked && form.apply_fee_survey" class="pl-5 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                    <div v-if="masterFeeConfig?.survey?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('survey', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-[11px] text-slate-700 focus:ring-1 focus:ring-emerald-500"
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
                            class="w-full bg-white border border-emerald-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-emerald-900 focus:ring-1 focus:ring-emerald-500"
                        />
                        <button
                            type="button"
                            @click="resetDefault('survey')"
                            title="Kembalikan ke tarif standar"
                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[10px] font-semibold text-slate-600 whitespace-nowrap"
                        >
                            Default
                        </button>
                    </div>
                </div>

                <div v-if="preview.surveys.length > 0" class="space-y-1 pl-5">
                    <div v-for="s in preview.surveys" :key="'srv-' + s.id" class="flex items-center justify-between text-[11px] text-slate-600">
                        <span>{{ s.name }} <span class="text-[10px] text-slate-400">({{ s.role || 'Surveyor' }})</span></span>
                        <span class="font-mono text-emerald-700 font-semibold">{{ formatRupiah(s.amount) }}</span>
                    </div>
                </div>
            </div>

            <!-- 3. Fee Instalasi / Pasang (Teknisi) -->
            <div class="p-2.5 rounded-lg bg-white/90 border border-emerald-100 space-y-2">
                <div class="flex items-center justify-between gap-2 flex-wrap">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="form.apply_fee_pasang"
                            :disabled="!preview.canEditPasang || preview.pasangLocked"
                            class="rounded border-emerald-300 text-emerald-600 focus:ring-emerald-500 disabled:opacity-50"
                        />
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                        <span class="text-[11px] font-bold text-emerald-900">Fee Pasang / Instalasi (Teknisi)</span>
                        <span v-if="preview.pasangLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold">
                            🔒 Sudah Dibayar Payroll
                        </span>
                        <span v-else-if="masterFeeConfig?.pasang?.mode === 'Manual'" class="text-[9px] px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                            Mode Manual
                        </span>
                        <span v-else-if="masterFeeConfig?.pasang && !masterFeeConfig.pasang.is_active" class="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold">
                            Nonaktif di Master Fee
                        </span>
                        <span v-if="isEditMode && customer?.recorded_fees?.pasang?.has_record && !preview.pasangLocked" class="text-[9px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold">
                            Tercatat ({{ customer.recorded_fees.pasang.status || 'pending' }})
                        </span>
                    </label>
                    <span v-if="preview.installers.length > 0" class="font-mono font-bold text-emerald-700">
                        {{ formatRupiah(preview.installers.reduce((sum, i) => sum + i.amount, 0)) }}
                    </span>
                    <span v-else class="text-[10px] text-slate-400 font-semibold italic">
                        {{ preview.pasangDisabledReason || 'Rp 0 (Belum ada Teknisi)' }}
                    </span>
                </div>

                <div v-if="preview.canEditPasang && !preview.pasangLocked && form.apply_fee_pasang" class="pl-5 grid grid-cols-1 sm:grid-cols-12 gap-2 items-center">
                    <div v-if="masterFeeConfig?.pasang?.options?.length" class="sm:col-span-6">
                        <select
                            @change="applyPreset('pasang', $event)"
                            class="w-full bg-slate-50 border border-slate-200 rounded-lg px-2 py-1 text-[11px] text-slate-700 focus:ring-1 focus:ring-emerald-500"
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
                            placeholder="Sesuai tarif teknisi / Master Fee"
                            class="w-full bg-white border border-emerald-200 rounded-lg px-2.5 py-1 text-[11px] font-mono font-bold text-emerald-900 focus:ring-1 focus:ring-emerald-500"
                        />
                        <button
                            type="button"
                            @click="resetDefault('pasang')"
                            title="Kembalikan ke tarif standar"
                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[10px] font-semibold text-slate-600 whitespace-nowrap"
                        >
                            Default
                        </button>
                    </div>
                </div>

                <div v-if="preview.installers.length > 0" class="space-y-1 pl-5">
                    <div v-for="t in preview.installers" :key="'inst-' + t.id" class="flex items-center justify-between text-[11px] text-slate-600">
                        <span>{{ t.name }} <span class="text-[10px] text-slate-400">({{ t.role || 'Teknisi' }})</span></span>
                        <span class="font-mono text-emerald-700 font-semibold">{{ formatRupiah(t.amount) }}</span>
                    </div>
                </div>
            </div>
        </div>

        <p class="text-[10px] text-emerald-800 leading-tight">
            💡 <em>Anda dapat mengaktifkan/menonaktifkan maupun menyesuaikan nominal setiap fee sesuai kebutuhan. Setiap teknisi instalasi menerima nominal penuh masing-masing (fee yang sudah berstatus dibayar pada payroll otomatis dikunci).</em>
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
        const masterPasang = Number(cfg.default ?? props.masterFees?.pasang ?? props.masterFeePasang ?? 35000);
        const installTechs = Array.isArray(cust?.technician_schedules)
            ? cust.technician_schedules.filter(s => s.type === 'installation' && s.technician).map(s => s.technician)
            : [];
        const hasCustomTechRate = installTechs.some(t => Number(t.installation_fee) > 0 && Number(t.installation_fee) !== masterPasang);
        return hasCustomTechRate ? '' : masterPasang;
    }
    return 0;
};

const applyPreset = (feeKey, event) => {
    const raw = event?.target?.value;
    if (raw === '' || raw === null || raw === undefined) return;
    const val = Math.max(0, Number(raw));
    if (feeKey === 'booking') {
        props.form.apply_fee_booking = true;
        props.form.fee_booking_amount = val;
    } else if (feeKey === 'survey') {
        props.form.apply_fee_survey = true;
        props.form.fee_survey_amount = val;
    } else if (feeKey === 'pasang') {
        props.form.apply_fee_pasang = true;
        props.form.fee_pasang_amount = val;
    }
    event.target.value = '';
};

const resetDefault = (feeKey) => {
    const defVal = resolveDefaultFee(feeKey);
    if (feeKey === 'booking') {
        props.form.fee_booking_amount = defVal;
    } else if (feeKey === 'survey') {
        props.form.fee_survey_amount = defVal;
    } else if (feeKey === 'pasang') {
        props.form.fee_pasang_amount = defVal;
    }
};
</script>
