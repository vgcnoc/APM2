<template>
    <Teleport to="body">
        <div v-if="show" class="fixed inset-0 z-[105] flex items-center justify-center p-2.5 sm:p-4">
            <div class="fixed inset-0 bg-slate-950/65 backdrop-blur-xs transition-opacity" @click="handleClose"></div>

            <div class="relative z-10 w-full max-w-5xl bg-white rounded-3xl shadow-2xl border border-slate-200/90 overflow-hidden flex flex-col max-h-[92vh] animate-fade-in-up">
                <!-- Executive Header -->
                <div class="bg-gradient-to-r from-slate-950 via-slate-900 to-slate-800 px-5 sm:px-6 py-4 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                    <div class="flex items-start gap-3">
                        <div class="w-10 h-10 rounded-2xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 flex items-center justify-center text-lg shrink-0 shadow-inner">
                            ⚡
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h3 class="text-base sm:text-lg font-black tracking-tight text-white">Terbit Invoice Cerdas</h3>
                                <span v-if="diagnostic?.billing_config" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-white/10 text-slate-200 border border-white/15">
                                    {{ diagnostic.billing_config.cycle === 'calendar' ? `Kalender (Tgl ${diagnostic.billing_config.issue_day})` : 'Anniversary' }} &bull; {{ diagnostic.billing_config.due_summary }}
                                </span>
                            </div>
                            <p class="text-[11px] text-slate-300 mt-0.5">
                                Audit otomatis pelanggan yang belum terbit invoice beserta alasannya &mdash; terbit massal atau satuan kustom (100% anti-dobel).
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-2 self-end sm:self-center">
                        <select v-model.number="selectedMonth" @change="loadPreview" class="bg-slate-800/90 border border-slate-700 text-white text-xs font-bold rounded-xl px-2.5 py-1.5 focus:ring-2 focus:ring-emerald-400 focus:outline-none cursor-pointer">
                            <option v-for="(m, idx) in months" :key="idx" :value="idx + 1">{{ m }}</option>
                        </select>
                        <select v-model.number="selectedYear" @change="loadPreview" class="bg-slate-800/90 border border-slate-700 text-white text-xs font-bold rounded-xl px-2.5 py-1.5 focus:ring-2 focus:ring-emerald-400 focus:outline-none cursor-pointer">
                            <option v-for="y in yearOptions" :key="y" :value="y">{{ y }}</option>
                        </select>
                        <button
                            type="button"
                            @click="loadPreview"
                            :disabled="isLoading"
                            class="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white border border-white/10 transition cursor-pointer disabled:opacity-50"
                            title="Pindai Ulang Data"
                        >
                            <svg class="w-4 h-4" :class="{ 'animate-spin': isLoading }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        </button>
                        <button
                            type="button"
                            @click="handleClose"
                            :disabled="isIssuing"
                            class="p-2 rounded-xl bg-white/10 hover:bg-rose-500/80 text-white border border-white/10 transition cursor-pointer disabled:opacity-50"
                            title="Tutup"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Diagnostic Summary Strip (Clickable Pills) -->
                <div class="px-5 sm:px-6 py-3 bg-slate-50 border-b border-slate-200/80 shrink-0">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
                            <span>✅ Sudah Terbit:</span>
                            <span class="font-mono font-black">{{ summary.already_issued ?? 0 }}</span>
                            <span class="text-emerald-600/80 font-normal">/ {{ summary.total_customers ?? 0 }}</span>
                        </span>

                        <button
                            type="button"
                            @click="selectReasonTab('ready')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'ready' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-indigo-700 border-indigo-200 hover:bg-indigo-50'"
                        >
                            <span>⚡ Siap Terbit</span>
                            <span class="font-mono font-black">{{ summary.ready ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('scheduled_later')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'scheduled_later' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-violet-700 border-violet-200 hover:bg-violet-50'"
                        >
                            <span>📅 Jadwal Nanti</span>
                            <span class="font-mono font-black">{{ summary.scheduled_later ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('arrears_2plus')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'arrears_2plus' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-rose-700 border-rose-200 hover:bg-rose-50'"
                        >
                            <span>⚠️ Tunggakan &ge;2</span>
                            <span class="font-mono font-black">{{ summary.arrears_2plus ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('suspended_no_arrears')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'suspended_no_arrears' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-amber-800 border-amber-200 hover:bg-amber-50'"
                        >
                            <span>🔒 Isolir Manual</span>
                            <span class="font-mono font-black">{{ summary.suspended_no_arrears ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('on_cuti')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'on_cuti' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-sky-700 border-sky-200 hover:bg-sky-50'"
                        >
                            <span>🗓️ Cuti</span>
                            <span class="font-mono font-black">{{ summary.on_cuti ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('already_billed_first_cycle')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'already_billed_first_cycle' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-teal-700 border-teal-200 hover:bg-teal-50'"
                        >
                            <span>📄 Tgh. Pertama</span>
                            <span class="font-mono font-black">{{ summary.already_billed_first_cycle ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('gratis_or_free')"
                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                            :class="reasonFilter === 'gratis_or_free' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-100'"
                        >
                            <span>🎁 Gratis/Rp 0</span>
                            <span class="font-mono font-black">{{ summary.gratis_or_free ?? 0 }}</span>
                        </button>

                        <button
                            type="button"
                            @click="selectReasonTab('all')"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-xl text-[11px] font-bold border transition cursor-pointer ml-auto"
                            :class="reasonFilter === 'all' ? 'bg-slate-900 text-white border-slate-900 shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100'"
                        >
                            <span>Semua ({{ summary.unissued_total ?? 0 }})</span>
                        </button>
                    </div>

                    <!-- Mode Switcher Tabs -->
                    <div class="mt-3 flex items-center gap-2 border-t border-slate-200/70 pt-2.5">
                        <button
                            type="button"
                            @click="activeMode = 'batch'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition cursor-pointer flex items-center gap-1.5"
                            :class="activeMode === 'batch' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100'"
                        >
                            <span>⚡</span>
                            <span>Deteksi &amp; Terbit Massal</span>
                        </button>
                        <button
                            type="button"
                            @click="activeMode = 'custom'"
                            class="px-3.5 py-1.5 rounded-xl text-xs font-extrabold transition cursor-pointer flex items-center gap-1.5"
                            :class="activeMode === 'custom' ? 'bg-slate-900 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100'"
                        >
                            <span>🎯</span>
                            <span>Terbit Satuan Kustom / Prorata</span>
                        </button>
                    </div>
                </div>

                <!-- BODY CONTENT -->
                <div class="flex-1 overflow-y-auto px-5 sm:px-6 py-4 space-y-3.5">
                    <!-- Error Banner -->
                    <div v-if="errorMsg" class="p-3 rounded-2xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-bold flex items-center gap-2">
                        <span>⚠️</span>
                        <span>{{ errorMsg }}</span>
                    </div>

                    <!-- ═══ MODE A: DETEKSI & TERBIT MASSAL ═══ -->
                    <template v-if="activeMode === 'batch'">
                        <!-- Filter & Search Controls -->
                        <div class="flex flex-wrap items-center gap-2.5">
                            <div class="relative flex-1 min-w-[200px]">
                                <input
                                    type="text"
                                    v-model="searchQuery"
                                    placeholder="Cari nama pelanggan, kode CUS, HP, atau paket..."
                                    class="w-full pl-9 pr-8 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs font-semibold text-slate-800 focus:bg-white focus:ring-2 focus:ring-slate-900 focus:border-transparent"
                                />
                                <svg class="w-4 h-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                <button v-if="searchQuery" type="button" @click="searchQuery = ''" class="absolute right-2.5 top-2 text-slate-400 hover:text-slate-700 text-xs font-bold cursor-pointer">✕</button>
                            </div>

                            <select v-model="selectedAreaId" @change="loadPreview" class="bg-slate-50 border border-slate-200 rounded-xl text-xs font-bold text-slate-700 px-3 py-2 focus:ring-2 focus:ring-slate-900 cursor-pointer">
                                <option value="">Semua Area</option>
                                <option v-for="a in (areas || [])" :key="a.id" :value="a.id">{{ a.name }}</option>
                            </select>

                            <label class="inline-flex items-center gap-2 px-3 py-2 rounded-xl border text-xs font-bold cursor-pointer select-none transition"
                                :class="allowOverride ? 'bg-amber-50 border-amber-300 text-amber-900' : 'bg-white border-slate-200 text-slate-600 hover:bg-slate-50'"
                                title="Aktifkan jika ingin tetap menerbitkan invoice untuk pelanggan yang tertahan karena Tunggakan >= 2, Isolir Manual, atau Cuti">
                                <input type="checkbox" v-model="allowOverride" class="rounded text-amber-600 focus:ring-amber-500 border-slate-300" />
                                <span>Mode Override (Paksa Terbit)</span>
                            </label>
                        </div>

                        <!-- Loading State -->
                        <div v-if="isLoading" class="py-12 flex flex-col items-center justify-center gap-2.5 text-slate-500">
                            <svg class="w-8 h-8 animate-spin text-slate-800" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                            </svg>
                            <span class="text-xs font-bold">Memindai seluruh pelanggan periode {{ periodLabel }}...</span>
                        </div>

                        <!-- Table of Unissued Customers -->
                        <div v-else class="border border-slate-200 rounded-2xl overflow-hidden">
                            <div class="overflow-x-auto max-h-[42vh]">
                                <table class="w-full text-left text-xs divide-y divide-slate-100 min-w-[760px]">
                                    <thead class="bg-slate-50 text-[10px] font-extrabold text-slate-500 uppercase tracking-wider sticky top-0 z-10">
                                        <tr>
                                            <th class="w-10 px-3 py-2.5 text-center">
                                                <input
                                                    type="checkbox"
                                                    :checked="isAllSelectableChecked"
                                                    :disabled="selectableCandidates.length === 0"
                                                    @change="toggleSelectAll"
                                                    class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer disabled:opacity-40"
                                                />
                                            </th>
                                            <th class="px-3 py-2.5">Pelanggan &amp; Area</th>
                                            <th class="px-3 py-2.5">Paket &amp; Status</th>
                                            <th class="px-3 py-2.5">Diagnosis Alasan Belum Terbit</th>
                                            <th class="px-3 py-2.5 text-right">Estimasi Tagihan</th>
                                            <th class="px-3 py-2.5 text-center">Aksi Cepat</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 bg-white">
                                        <tr
                                            v-for="c in filteredCandidates"
                                            :key="c.id"
                                            class="transition-colors"
                                            :class="selectedIds.includes(c.id) ? 'bg-emerald-50/50' : 'hover:bg-slate-50/80'"
                                        >
                                            <td class="px-3 py-2.5 text-center">
                                                <input
                                                    v-if="canSelectCandidate(c)"
                                                    type="checkbox"
                                                    :value="c.id"
                                                    v-model="selectedIds"
                                                    class="w-4 h-4 rounded text-emerald-600 focus:ring-emerald-500 border-slate-300 cursor-pointer"
                                                />
                                                <span v-else class="text-slate-300">—</span>
                                            </td>
                                            <td class="px-3 py-2.5">
                                                <div class="font-extrabold text-slate-900 uppercase text-xs">{{ c.name }}</div>
                                                <div class="text-[10px] text-slate-500 flex items-center gap-1.5 mt-0.5 font-mono">
                                                    <span>{{ c.customer_code || '-' }}</span>
                                                    <span>&bull;</span>
                                                    <span class="font-sans font-semibold text-slate-600">📍 {{ c.area_name }}</span>
                                                </div>
                                            </td>
                                            <td class="px-3 py-2.5">
                                                <div class="font-bold text-slate-800 text-[11px] uppercase">{{ c.package_name }}</div>
                                                <div class="flex items-center gap-1 mt-0.5">
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase"
                                                        :class="c.status === 'active' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200'">
                                                        {{ c.status === 'active' ? 'Aktif' : 'Terisolir' }}
                                                    </span>
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-semibold uppercase bg-slate-100 text-slate-600">
                                                        {{ c.billing_cycle === 'anniversary' ? 'Anniv' : 'Kalender' }}
                                                    </span>
                                                </div>
                                            </td>
                                            <td class="px-3 py-2.5">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10.5px] font-bold border" :class="reasonBadgeClass(c.reason_code)">
                                                    {{ c.reason_label }}
                                                </span>
                                                <div v-if="c.unpaid_count > 0" class="text-[10px] text-rose-600 font-semibold mt-0.5">
                                                    Total Tunggakan: {{ formatCurrency(c.unpaid_amount) }}
                                                </div>
                                                <div v-else-if="c.is_prorata_cuti" class="text-[10px] text-sky-700 font-semibold mt-0.5">
                                                    Prorata Cuti: {{ c.cuti_days_used }}/{{ c.days_in_month }} hari aktif
                                                </div>
                                            </td>
                                            <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                                <div class="font-mono font-extrabold text-slate-900 text-xs">
                                                    {{ c.suggested_amount > 0 ? formatCurrency(c.suggested_amount) : 'Rp 0' }}
                                                </div>
                                                <div class="text-[9.5px] text-slate-400">
                                                    Tempo: {{ c.suggested_due_date }}
                                                </div>
                                            </td>
                                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        v-if="canSelectCandidate(c)"
                                                        type="button"
                                                        @click="issueSingleQuick(c)"
                                                        :disabled="isIssuing"
                                                        class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[10.5px] font-bold transition shadow-2xs cursor-pointer disabled:opacity-50"
                                                    >
                                                        ⚡ Terbit
                                                    </button>
                                                    <button
                                                        v-if="c.reason_code !== 'already_billed_first_cycle'"
                                                        type="button"
                                                        @click="openCustomForCustomer(c)"
                                                        :disabled="isIssuing"
                                                        class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10.5px] font-bold transition cursor-pointer"
                                                        title="Terbitkan dengan nominal / prorata / jatuh tempo kustom"
                                                    >
                                                        Kustom
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Empty State -->
                                        <tr v-if="filteredCandidates.length === 0">
                                            <td colspan="6" class="px-6 py-10 text-center">
                                                <div class="max-w-md mx-auto space-y-1.5">
                                                    <div class="text-2xl">{{ reasonFilter === 'ready' ? '🎉' : '🔍' }}</div>
                                                    <div class="text-sm font-extrabold text-slate-800">
                                                        {{ reasonFilter === 'ready'
                                                            ? `Semua Pelanggan Reguler ${periodLabel} Sudah Terbit!`
                                                            : 'Tidak Ada Pelanggan pada Filter Ini' }}
                                                    </div>
                                                    <p class="text-[11px] text-slate-500">
                                                        {{ reasonFilter === 'ready'
                                                            ? 'Jika ada nama pelanggan yang belum muncul di daftar tagihan, klik kategori Tunggakan ≥2, Cuti, Tgh. Pertama, atau Semua di atas untuk melihat alasan pastinya.'
                                                            : 'Coba ubah kata kunci pencarian atau pilih kategori lain di atas.' }}
                                                    </p>
                                                </div>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>

                    <!-- ═══ MODE B: TERBIT SATUAN KUSTOM / PRORATA ═══ -->
                    <template v-else>
                        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                            <!-- Left Form -->
                            <div class="lg:col-span-7 space-y-3.5 bg-slate-50/70 p-4 rounded-2xl border border-slate-200">
                                <div>
                                    <label class="block text-[11px] font-extrabold text-slate-700 uppercase tracking-wider mb-1">1. Cari &amp; Pilih Pelanggan Belum Terbit ({{ periodLabel }})</label>
                                    <input
                                        type="text"
                                        v-model="customSearch"
                                        placeholder="Ketik nama atau kode CUS pelanggan..."
                                        class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-semibold mb-2 focus:ring-2 focus:ring-slate-900"
                                    />
                                    <select v-model.number="customForm.customer_id" @change="onCustomCustomerChange" class="w-full px-3 py-2.5 bg-white border border-slate-300 rounded-xl text-xs font-bold text-slate-800 focus:ring-2 focus:ring-slate-900">
                                        <option :value="null" disabled>-- Pilih Pelanggan ({{ customEligibleList.length }} tersedia) --</option>
                                        <option v-for="c in customEligibleList" :key="c.id" :value="c.id">
                                            {{ c.name }} ({{ c.customer_code || '-' }}) &bull; {{ c.area_name }} &bull; [{{ c.reason_label }}]
                                        </option>
                                    </select>
                                </div>

                                <div v-if="selectedCustomCustomer">
                                    <label class="block text-[11px] font-extrabold text-slate-700 uppercase tracking-wider mb-1.5">2. Mode Perhitungan Tagihan</label>
                                    <div class="grid grid-cols-3 p-1 bg-slate-200/70 rounded-xl gap-1">
                                        <button type="button" @click="customForm.pricing_mode = 'auto'"
                                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                            :class="customForm.pricing_mode === 'auto' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600'">
                                            Otomatis Paket
                                        </button>
                                        <button type="button" @click="customForm.pricing_mode = 'prorata'"
                                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                            :class="customForm.pricing_mode === 'prorata' ? 'bg-white text-sky-700 shadow-xs' : 'text-slate-600'">
                                            Prorata Hari
                                        </button>
                                        <button type="button" @click="customForm.pricing_mode = 'custom'"
                                            class="py-1.5 px-2 rounded-lg text-[11px] font-bold transition cursor-pointer"
                                            :class="customForm.pricing_mode === 'custom' ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-600'">
                                            Nominal Kustom
                                        </button>
                                    </div>

                                    <!-- Prorata Days Input -->
                                    <div v-if="customForm.pricing_mode === 'prorata'" class="mt-2.5 p-3 rounded-xl bg-sky-50 border border-sky-200 space-y-1.5">
                                        <div class="flex items-center justify-between text-xs font-bold text-sky-900">
                                            <span>Jumlah Hari Pemakaian Aktif:</span>
                                            <span class="font-mono">{{ customForm.prorata_days }} / {{ diagnostic?.days_in_month || 30 }} hari</span>
                                        </div>
                                        <input type="number" v-model.number="customForm.prorata_days" min="1" :max="diagnostic?.days_in_month || 31"
                                            class="w-full px-3 py-2 bg-white border border-sky-300 rounded-xl text-sm font-bold text-sky-900" />
                                    </div>

                                    <!-- Custom Nominal Input -->
                                    <div v-if="customForm.pricing_mode === 'custom'" class="mt-2.5">
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Nominal Tagihan Kustom (Rp)</label>
                                        <input type="number" v-model.number="customForm.custom_amount" min="1" step="1000"
                                            class="w-full px-3 py-2 bg-white border border-emerald-300 rounded-xl text-sm font-extrabold font-mono text-emerald-800" placeholder="Contoh: 150000" />
                                    </div>

                                    <!-- Dates -->
                                    <div class="grid grid-cols-2 gap-2.5 mt-3">
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Tanggal Terbit</label>
                                            <input type="date" v-model="customForm.issued_date" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800" />
                                        </div>
                                        <div>
                                            <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Tanggal Jatuh Tempo</label>
                                            <input type="date" v-model="customForm.due_date" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs font-bold text-slate-800" />
                                        </div>
                                    </div>

                                    <!-- Notes -->
                                    <div class="mt-3">
                                        <label class="block text-[10px] font-bold text-slate-600 uppercase mb-1">Catatan Invoice (Opsional)</label>
                                        <input type="text" v-model="customForm.notes" maxlength="255" placeholder="Cth: Terbit susulan setelah aktivasi ulang..." class="w-full px-3 py-2 bg-white border border-slate-200 rounded-xl text-xs text-slate-800" />
                                    </div>
                                </div>
                            </div>

                            <!-- Right Preview Card -->
                            <div class="lg:col-span-5 bg-slate-900 text-white rounded-2xl p-4 space-y-3 shadow-lg">
                                <div class="flex items-center justify-between border-b border-white/10 pb-2.5">
                                    <span class="text-[11px] font-black uppercase tracking-wider text-emerald-300">Pratinjau Invoice Baru</span>
                                    <span class="text-[10px] font-mono bg-white/10 px-2 py-0.5 rounded-full">{{ periodLabel }}</span>
                                </div>

                                <div v-if="selectedCustomCustomer" class="space-y-2 text-xs">
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-400">Pelanggan</span>
                                        <span class="font-extrabold text-right uppercase">{{ selectedCustomCustomer.name }}</span>
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-400">Paket</span>
                                        <span class="font-bold text-right">{{ selectedCustomCustomer.package_name }}</span>
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-400">Status Saat Ini</span>
                                        <span class="text-amber-300 font-bold text-right">{{ selectedCustomCustomer.reason_label }}</span>
                                    </div>
                                    <div class="flex justify-between gap-2">
                                        <span class="text-slate-400">Terbit / Tempo</span>
                                        <span class="font-mono text-right">{{ customForm.issued_date }} &rarr; {{ customForm.due_date }}</span>
                                    </div>
                                    <div class="pt-2.5 border-t border-white/10 flex items-center justify-between">
                                        <span class="text-slate-300 font-bold">Total Tagihan</span>
                                        <span class="text-xl font-black font-mono text-emerald-400">{{ formatCurrency(customPreviewAmount) }}</span>
                                    </div>
                                    <button
                                        type="button"
                                        @click="submitCustomSingle"
                                        :disabled="isIssuing || customPreviewAmount <= 0"
                                        class="w-full mt-2 py-2.5 px-4 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-slate-950 font-black text-xs transition cursor-pointer disabled:opacity-40 flex items-center justify-center gap-1.5"
                                    >
                                        <span>⚡</span>
                                        <span>{{ isIssuing ? 'Menerbitkan Invoice...' : 'Terbitkan Invoice Pelanggan Ini' }}</span>
                                    </button>
                                </div>
                                <div v-else class="py-10 text-center text-xs text-slate-400">
                                    Pilih salah satu pelanggan di sebelah kiri untuk melihat pratinjau nominal &amp; jatuh tempo invoice.
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Sticky Footer (Batch Mode) -->
                <div v-if="activeMode === 'batch'" class="px-5 sm:px-6 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3 shrink-0">
                    <div class="text-xs text-slate-600">
                        <template v-if="selectedIds.length > 0">
                            Terpilih <b class="text-slate-900">{{ selectedIds.length }} pelanggan</b> &bull; Estimasi total <b class="font-mono text-emerald-700">{{ formatCurrency(selectedEstimatedTotal) }}</b>
                        </template>
                        <template v-else>
                            Siap terbit otomatis: <b class="text-indigo-700">{{ summary.ready ?? 0 }} pelanggan</b> pada periode <b>{{ periodLabel }}</b>.
                        </template>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" @click="handleClose" :disabled="isIssuing" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-100 text-xs font-bold transition cursor-pointer">
                            Tutup
                        </button>
                        <button
                            v-if="selectedIds.length > 0"
                            type="button"
                            @click="submitBatchIssue(selectedIds)"
                            :disabled="isIssuing"
                            class="px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-extrabold shadow-sm transition cursor-pointer disabled:opacity-50 flex items-center gap-1.5"
                        >
                            <span>⚡</span>
                            <span>{{ isIssuing ? 'Menerbitkan...' : `Terbitkan ${selectedIds.length} Invoice Terpilih` }}</span>
                        </button>
                        <button
                            v-else-if="(summary.ready || 0) > 0"
                            type="button"
                            @click="submitAllReady"
                            :disabled="isIssuing"
                            class="px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold shadow-sm transition cursor-pointer disabled:opacity-50 flex items-center gap-1.5"
                        >
                            <span>⚡</span>
                            <span>{{ isIssuing ? 'Menerbitkan...' : `Terbitkan Semua Siap Terbit (${summary.ready})` }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </Teleport>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    show: { type: Boolean, default: false },
    areas: { type: Array, default: () => [] },
    initialPeriod: { type: String, default: '' }, // YYYY-MM
});

const emit = defineEmits(['close', 'issued']);

const months = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const nowDate = new Date();
const selectedMonth = ref(nowDate.getMonth() + 1);
const selectedYear = ref(nowDate.getFullYear());
const yearOptions = computed(() => {
    const base = new Date().getFullYear();
    return [base - 1, base, base + 1, base + 2];
});

const activeMode = ref('batch'); // 'batch' | 'custom'
const isLoading = ref(false);
const isIssuing = ref(false);
const errorMsg = ref('');
const diagnostic = ref(null);
const searchQuery = ref('');
const selectedAreaId = ref('');
const reasonFilter = ref('ready');
const allowOverride = ref(false);
const selectedIds = ref([]);

const customSearch = ref('');
const customForm = reactive({
    customer_id: null,
    pricing_mode: 'auto', // 'auto' | 'prorata' | 'custom'
    prorata_days: 15,
    custom_amount: 0,
    issued_date: '',
    due_date: '',
    notes: '',
});

const periodLabel = computed(() => `${months[selectedMonth.value - 1] || ''} ${selectedYear.value}`);
const summary = computed(() => diagnostic.value?.summary || {});
const allCandidates = computed(() => diagnostic.value?.candidates || []);

const filteredCandidates = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    return allCandidates.value.filter((c) => {
        if (reasonFilter.value !== 'all' && c.reason_code !== reasonFilter.value) {
            return false;
        }
        if (q) {
            const hay = `${c.name || ''} ${c.customer_code || ''} ${c.phone || ''} ${c.area_name || ''} ${c.package_name || ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

function canSelectCandidate(c) {
    if (!c || c.suggested_amount <= 0) return false;
    if (c.can_auto_issue) return true;
    return allowOverride.value && c.can_override_issue;
}

const selectableCandidates = computed(() => filteredCandidates.value.filter((c) => canSelectCandidate(c)));

const isAllSelectableChecked = computed(() => {
    return selectableCandidates.value.length > 0
        && selectableCandidates.value.every((c) => selectedIds.value.includes(c.id));
});

const selectedEstimatedTotal = computed(() => {
    const set = new Set(selectedIds.value);
    return allCandidates.value
        .filter((c) => set.has(c.id))
        .reduce((sum, c) => sum + (Number(c.suggested_amount) || 0), 0);
});

const customEligibleList = computed(() => {
    const q = customSearch.value.trim().toLowerCase();
    return allCandidates.value.filter((c) => {
        if (c.reason_code === 'already_billed_first_cycle') return false;
        if (q) {
            const hay = `${c.name || ''} ${c.customer_code || ''} ${c.area_name || ''} ${c.package_name || ''}`.toLowerCase();
            if (!hay.includes(q)) return false;
        }
        return true;
    });
});

const selectedCustomCustomer = computed(() => {
    return allCandidates.value.find((c) => Number(c.id) === Number(customForm.customer_id)) || null;
});

const customPreviewAmount = computed(() => {
    const c = selectedCustomCustomer.value;
    if (!c) return 0;
    if (customForm.pricing_mode === 'custom') {
        return Math.max(0, Math.round(Number(customForm.custom_amount) || 0));
    }
    if (customForm.pricing_mode === 'prorata') {
        const totalDays = Number(diagnostic.value?.days_in_month || 30);
        const days = Math.min(totalDays, Math.max(1, Number(customForm.prorata_days) || 1));
        const base = Number(c.full_amount_with_tax || c.suggested_amount || 0);
        return Math.round((base * days) / totalDays);
    }
    return Number(c.suggested_amount || 0);
});

function formatCurrency(val) {
    return 'Rp ' + new Intl.NumberFormat('id-ID').format(Math.round(Number(val) || 0));
}

function reasonBadgeClass(code) {
    switch (code) {
        case 'ready':
            return 'bg-indigo-50 text-indigo-700 border-indigo-200';
        case 'scheduled_later':
            return 'bg-violet-50 text-violet-700 border-violet-200';
        case 'arrears_2plus':
            return 'bg-rose-50 text-rose-700 border-rose-200';
        case 'suspended_no_arrears':
            return 'bg-amber-50 text-amber-800 border-amber-200';
        case 'on_cuti':
            return 'bg-sky-50 text-sky-700 border-sky-200';
        case 'already_billed_first_cycle':
            return 'bg-teal-50 text-teal-700 border-teal-200';
        default:
            return 'bg-slate-100 text-slate-600 border-slate-200';
    }
}

function selectReasonTab(code) {
    reasonFilter.value = code;
    selectedIds.value = [];
    if (['arrears_2plus', 'suspended_no_arrears', 'on_cuti', 'scheduled_later'].includes(code)) {
        allowOverride.value = true;
    }
}

function toggleSelectAll() {
    if (isAllSelectableChecked.value) {
        selectedIds.value = [];
    } else {
        selectedIds.value = selectableCandidates.value.map((c) => c.id);
    }
}

function onCustomCustomerChange() {
    const c = selectedCustomCustomer.value;
    if (!c) return;
    customForm.issued_date = c.suggested_issued_date || '';
    customForm.due_date = c.suggested_due_date || '';
    customForm.custom_amount = Number(c.suggested_amount || c.full_amount_with_tax || 0);
    customForm.pricing_mode = c.suggested_amount > 0 ? 'auto' : 'custom';
    customForm.notes = '';
}

function openCustomForCustomer(c) {
    activeMode.value = 'custom';
    customForm.customer_id = c.id;
    onCustomCustomerChange();
}

async function loadPreview() {
    isLoading.value = true;
    errorMsg.value = '';
    selectedIds.value = [];
    try {
        const res = await axios.get('/invoices/smart-issue/preview', {
            params: {
                month: selectedMonth.value,
                year: selectedYear.value,
                area_id: selectedAreaId.value || undefined,
            },
        });
        diagnostic.value = res.data?.data || null;
        // Jika tidak ada 'ready', otomatis tampilkan 'all' agar admin langsung lihat semua alasan
        if (diagnostic.value && (diagnostic.value.summary?.ready ?? 0) === 0 && reasonFilter.value === 'ready' && (diagnostic.value.summary?.unissued_total ?? 0) > 0) {
            reasonFilter.value = 'all';
        }
    } catch (e) {
        errorMsg.value = e.response?.data?.message || 'Gagal memuat audit pelanggan yang belum terbit invoice.';
    } finally {
        isLoading.value = false;
    }
}

async function executeIssue(payload, confirmText) {
    const conf = await Swal.fire({
        title: 'Konfirmasi Terbit Invoice',
        html: `<div class="text-xs text-slate-600 leading-relaxed">${confirmText}</div>`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: '⚡ Ya, Terbitkan Sekarang',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748b',
    });
    if (!conf.isConfirmed) return;

    isIssuing.value = true;
    errorMsg.value = '';
    try {
        const res = await axios.post('/invoices/smart-issue/store', payload);
        const result = res.data?.result || {};
        const issuedCount = Number(result.issued_count || 0);
        const skippedCount = Number(result.skipped_count || 0);
        const totalAmt = Number(result.total_amount || 0);

        const skippedHtml = skippedCount > 0
            ? `<div class="mt-2 p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-left text-[11px] text-amber-900 max-h-32 overflow-y-auto">
                <div class="font-bold mb-1">Dilewati (${skippedCount}):</div>
                ${(result.skipped_items || []).slice(0, 8).map((s) => `<div>&bull; <b>${s.customer_name}</b>: ${s.reason}</div>`).join('')}
               </div>`
            : '';

        await Swal.fire({
            icon: issuedCount > 0 ? 'success' : 'info',
            title: issuedCount > 0 ? `${issuedCount} Invoice Berhasil Diterbitkan!` : 'Tidak Ada Invoice Baru',
            html: `<div class="text-xs text-slate-600">
                ${issuedCount > 0 ? `Total nominal diterbitkan: <b class="font-mono text-emerald-700">${formatCurrency(totalAmt)}</b> untuk periode <b>${periodLabel.value}</b>.` : (res.data?.message || 'Semua target dilewati.')}
                ${skippedHtml}
            </div>`,
            confirmButtonColor: '#0f172a',
        });

        if (issuedCount > 0) {
            emit('issued', result);
        }
        await loadPreview();
    } catch (e) {
        const msg = e.response?.data?.message || Object.values(e.response?.data?.errors || {})[0]?.[0] || 'Gagal menerbitkan invoice.';
        errorMsg.value = msg;
        Swal.fire({
            icon: 'error',
            title: 'Gagal Menerbitkan',
            text: msg,
            confirmButtonColor: '#dc2626',
        });
    } finally {
        isIssuing.value = false;
    }
}

function issueSingleQuick(c) {
    const needsOverride = !c.can_auto_issue && c.can_override_issue;
    executeIssue(
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            customer_ids: [c.id],
            allow_override: allowOverride.value || needsOverride,
        },
        `Terbitkan invoice periode <b>${periodLabel.value}</b> untuk <b>${c.name}</b> sebesar <b class="font-mono text-emerald-700">${formatCurrency(c.suggested_amount)}</b>?`
    );
}

function submitBatchIssue(ids) {
    executeIssue(
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            customer_ids: ids,
            allow_override: allowOverride.value,
        },
        `Terbitkan <b>${ids.length} invoice</b> untuk periode <b>${periodLabel.value}</b> (estimasi total <b class="font-mono text-emerald-700">${formatCurrency(selectedEstimatedTotal.value)}</b>)? Sistem otomatis mencegah duplikasi.`
    );
}

function submitAllReady() {
    const readyIds = allCandidates.value.filter((c) => c.can_auto_issue && c.suggested_amount > 0).map((c) => c.id);
    if (readyIds.length === 0) return;
    const readyTotal = allCandidates.value
        .filter((c) => c.can_auto_issue && c.suggested_amount > 0)
        .reduce((sum, c) => sum + (Number(c.suggested_amount) || 0), 0);
    executeIssue(
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            customer_ids: readyIds,
            allow_override: false,
        },
        `Terbitkan seluruh <b>${readyIds.length} pelanggan Siap Terbit</b> untuk periode <b>${periodLabel.value}</b> (estimasi total <b class="font-mono text-emerald-700">${formatCurrency(readyTotal)}</b>)?`
    );
}

function submitCustomSingle() {
    const c = selectedCustomCustomer.value;
    if (!c || customPreviewAmount.value <= 0) return;
    executeIssue(
        {
            month: selectedMonth.value,
            year: selectedYear.value,
            customer_ids: [c.id],
            allow_override: true,
            custom_mode: true,
            custom_amount: customForm.pricing_mode === 'custom' ? Number(customForm.custom_amount) : null,
            prorata_days: customForm.pricing_mode === 'prorata' ? Number(customForm.prorata_days) : null,
            issued_date: customForm.issued_date || null,
            due_date: customForm.due_date || null,
            notes: customForm.notes || '',
        },
        `Terbitkan invoice satuan kustom periode <b>${periodLabel.value}</b> untuk <b>${c.name}</b> sebesar <b class="font-mono text-emerald-700">${formatCurrency(customPreviewAmount.value)}</b>?`
    );
}

function handleClose() {
    if (isIssuing.value) return;
    emit('close');
}

watch(() => props.show, (isOpen) => {
    if (isOpen) {
        const match = String(props.initialPeriod || '').match(/^(\d{4})-(\d{2})$/);
        if (match) {
            selectedYear.value = parseInt(match[1], 10);
            selectedMonth.value = parseInt(match[2], 10);
        } else {
            const now = new Date();
            selectedMonth.value = now.getMonth() + 1;
            selectedYear.value = now.getFullYear();
        }
        activeMode.value = 'batch';
        reasonFilter.value = 'ready';
        allowOverride.value = false;
        searchQuery.value = '';
        customSearch.value = '';
        customForm.customer_id = null;
        loadPreview();
    }
});
</script>
