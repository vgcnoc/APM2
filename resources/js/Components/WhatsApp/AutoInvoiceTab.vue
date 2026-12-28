<template>
    <div class="space-y-5 animate-fade-in">
        <!-- Sub-Mode Switcher: Tagihan Terbit vs Notifikasi Pelunasan (Lunas) -->
        <div class="inline-flex p-1 rounded-2xl bg-slate-100 dark:bg-slate-800/90 border border-slate-200/80 dark:border-slate-700/80 shadow-2xs flex-wrap gap-1">
            <button
                type="button"
                @click="subTab = 'issued'"
                class="px-4 py-2 rounded-xl text-xs font-extrabold transition-all flex items-center gap-2 cursor-pointer"
                :class="subTab === 'issued'
                    ? 'bg-slate-900 text-white dark:bg-emerald-600 shadow-xs'
                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
            >
                <span>📄</span>
                <span>Tagihan Terbit Otomatis</span>
                <span
                    class="px-1.5 py-0.5 rounded-full text-[9px] font-black uppercase"
                    :class="form.enabled
                        ? 'bg-emerald-400/25 text-emerald-200 border border-emerald-400/40'
                        : 'bg-slate-200 dark:bg-slate-700 text-slate-500 dark:text-slate-300'"
                >{{ form.enabled ? 'ON' : 'OFF' }}</span>
            </button>
            <button
                type="button"
                @click="subTab = 'paid'"
                class="px-4 py-2 rounded-xl text-xs font-extrabold transition-all flex items-center gap-2 cursor-pointer"
                :class="subTab === 'paid'
                    ? 'bg-slate-900 text-white dark:bg-emerald-600 shadow-xs'
                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white'"
            >
                <span>✅</span>
                <span>Notifikasi Pelunasan (Lunas)</span>
                <span
                    class="px-1.5 py-0.5 rounded-full text-[9px] font-black uppercase"
                    :class="paidForm.enabled
                        ? 'bg-emerald-400/25 text-emerald-200 border border-emerald-400/40'
                        : 'bg-slate-200 dark:bg-slate-700 text-slate-500 dark:text-slate-300'"
                >{{ paidForm.enabled ? 'ON' : 'OFF' }}</span>
            </button>
        </div>

        <!-- Flash Notice -->
        <div
            v-if="notice.text"
            class="px-4 py-3 rounded-2xl border text-xs font-bold flex items-center justify-between gap-3 shadow-2xs"
            :class="notice.type === 'error'
                ? 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800/60 text-rose-800 dark:text-rose-200'
                : 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800/60 text-emerald-800 dark:text-emerald-200'"
        >
            <span>{{ notice.text }}</span>
            <button type="button" @click="notice.text = ''" class="text-base leading-none opacity-70 hover:opacity-100 cursor-pointer">&times;</button>
        </div>

        <template v-if="subTab === 'issued'">
        <!-- 1. Executive Billing-Sync Banner -->
        <div class="rounded-2xl border border-slate-200/90 dark:border-slate-800 bg-gradient-to-r from-[#0d1118] via-[#131a29] to-[#0f172a] p-4 sm:p-5 text-white shadow-md relative overflow-hidden">
            <div class="pointer-events-none absolute -right-12 -top-12 w-52 h-52 rounded-full bg-emerald-500/15 blur-3xl"></div>
            <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div class="space-y-1.5 min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span
                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider border"
                            :class="form.enabled
                                ? 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40'
                                : 'bg-slate-500/20 text-slate-300 border-slate-500/40'"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="form.enabled ? 'bg-emerald-400 animate-pulse' : 'bg-slate-400'"></span>
                            {{ form.enabled ? 'OTOMATIS AKTIF 24/7' : 'BELUM DIAKTIFKAN' }}
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-indigo-500/20 text-indigo-200 border border-indigo-400/30">
                            Sinkron Pengaturan Billing
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-bold border"
                            :class="billingSync.within_send_window
                                ? 'bg-sky-500/20 text-sky-200 border-sky-400/30'
                                : 'bg-amber-500/20 text-amber-200 border-amber-400/30'"
                        >
                            {{ billingSync.within_send_window ? 'Dalam Jam Kirim' : 'Di Luar Jam Kirim' }} ({{ billingSync.current_time_wib || '-' }})
                        </span>
                    </div>

                    <h2 class="text-base sm:text-lg font-black tracking-tight text-white">
                        Kirim Tagihan Invoice Otomatis Sesuai Tanggal Terbit
                    </h2>
                    <p class="text-xs text-slate-300 leading-relaxed max-w-3xl">
                        Jadwal terbit saat ini: <strong class="text-emerald-300">{{ billingSync.schedule_label || 'Mengikuti Pengaturan Billing' }}</strong>
                        · Jatuh tempo: <strong class="text-white">{{ billingSync.due_summary || '-' }}</strong>
                        <span v-if="billingSync.billing_cycle === 'calendar'">
                            · Terbit berikutnya: <strong class="text-amber-300">{{ billingSync.next_issue_date_formatted }}</strong>
                        </span>
                    </p>
                </div>

                <div class="flex items-center gap-2 shrink-0 flex-wrap">
                    <Link
                        href="/settings/billing"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-xs font-bold text-white transition-colors"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        Ubah Tanggal Terbit →
                    </Link>
                    <button
                        type="button"
                        @click="refreshQueue"
                        :disabled="isRefreshing"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/35 text-xs font-bold text-emerald-100 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': isRefreshing }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Segarkan
                    </button>
                </div>
            </div>
        </div>

        <!-- 2. Compact 4-Tile Live Queue Monitor -->
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Terbit ({{ windowLabel }})</p>
                    <p class="mt-0.5 text-xl font-black font-mono text-slate-900 dark:text-white tabular-nums">{{ queue.total_issued }}</p>
                </div>
                <span class="w-9 h-9 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 flex items-center justify-center text-sm shrink-0">🧾</span>
            </div>

            <div class="rounded-2xl border border-emerald-200/80 dark:border-emerald-500/25 bg-emerald-50/40 dark:bg-emerald-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Sudah Terkirim</p>
                    <p class="mt-0.5 text-xl font-black font-mono text-emerald-700 dark:text-emerald-300 tabular-nums">{{ queue.sent_count }}</p>
                </div>
                <span class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 flex items-center justify-center text-sm shrink-0">✓</span>
            </div>

            <div class="rounded-2xl border border-indigo-200/80 dark:border-indigo-500/25 bg-indigo-50/40 dark:bg-indigo-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">Menunggu Antrean</p>
                    <p class="mt-0.5 text-xl font-black font-mono text-indigo-700 dark:text-indigo-300 tabular-nums">{{ queue.pending_count }}</p>
                </div>
                <span class="w-9 h-9 rounded-xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 flex items-center justify-center text-sm shrink-0">⏳</span>
            </div>

            <div class="rounded-2xl border border-rose-200/80 dark:border-rose-500/25 bg-rose-50/40 dark:bg-rose-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                <div class="min-w-0">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400">Gagal / Tanpa WA</p>
                    <p class="mt-0.5 text-xl font-black font-mono text-rose-700 dark:text-rose-300 tabular-nums">
                        {{ queue.failed_count }}
                        <span v-if="queue.no_phone_count > 0" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400">(+{{ queue.no_phone_count }} no HP)</span>
                    </p>
                </div>
                <span class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 flex items-center justify-center text-sm shrink-0">!</span>
            </div>
        </div>

        <!-- 3. Main Configuration (Left 7) + Live WhatsApp Preview (Right 5) -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- Left: Configuration Form -->
            <form @submit.prevent="saveConfig" class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-3xl p-5 sm:p-6 shadow-xs border border-slate-200/80 dark:border-slate-800 space-y-5">
                <!-- Master Toggle -->
                <div
                    class="rounded-2xl p-4 border flex items-center justify-between gap-4 transition-colors"
                    :class="form.enabled
                        ? 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-500/35'
                        : 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700'"
                >
                    <div class="min-w-0">
                        <p class="text-sm font-extrabold text-slate-900 dark:text-white">
                            Aktifkan Kirim Tagihan Invoice Otomatis
                        </p>
                        <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                            Setiap invoice yang terbit sesuai Pengaturan Billing otomatis dikirim ke WA pelanggan di dalam jam kirim (anti-dobel &amp; anti-banned, tanpa buka browser).
                        </p>
                    </div>
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="form.enabled"
                        @click="form.enabled = !form.enabled"
                        class="relative inline-flex h-7 w-12 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-hidden"
                        :class="form.enabled ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-600'"
                    >
                        <span
                            class="pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow-sm transition duration-200"
                            :class="form.enabled ? 'translate-x-5' : 'translate-x-0'"
                        ></span>
                    </button>
                </div>

                <!-- Schedule & Anti-Ban Settings Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Jam Mulai Kirim (WIB)
                        </label>
                        <input
                            v-model="form.send_start"
                            type="time"
                            required
                            class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        />
                        <p class="text-[10.5px] text-slate-400 mt-1">Agar pelanggan tidak terganggu saat invoice terbit 00:00.</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Jam Berhenti Kirim (WIB)
                        </label>
                        <input
                            v-model="form.send_end"
                            type="time"
                            required
                            class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        />
                        <p class="text-[10.5px] text-slate-400 mt-1">Antrean sisa otomatis berhenti rapi setelah jam ini.</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Kecepatan Anti-Ban (Pesan / Menit)
                        </label>
                        <input
                            v-model.number="form.per_minute"
                            type="number"
                            min="1"
                            max="15"
                            required
                            class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        />
                        <p class="text-[10.5px] text-slate-400 mt-1">
                            Estimasi aman: <strong>±{{ (Number(form.per_minute) || 5) * 60 }} pesan/jam</strong> (jeda acak otomatis).
                        </p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Susulan Jika WA Sempat Offline
                        </label>
                        <select
                            v-model.number="form.catchup_days"
                            class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        >
                            <option :value="0">Hanya Invoice Terbit Hari Ini (Tepat Tanggal Terbit)</option>
                            <option :value="1">Susul Hingga 1 Hari Sebelumnya</option>
                            <option :value="2">Susul Hingga 2 Hari Sebelumnya</option>
                            <option :value="3">Susul Hingga 3 Hari Sebelumnya</option>
                        </select>
                        <p class="text-[10.5px] text-slate-400 mt-1">Tetap anti-dobel (invoice yang sudah dikirim tidak dikirim ulang).</p>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            Filter Area / Wilayah (Opsional)
                        </label>
                        <select
                            v-model="form.area_id"
                            class="w-full text-xs font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        >
                            <option :value="null">Semua Area (Global)</option>
                            <option v-for="a in areas" :key="a.id" :value="a.id">{{ a.name }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            No. WA Konfirmasi Bukti Transfer
                        </label>
                        <input
                            v-model="form.confirm_phone"
                            type="text"
                            placeholder="Contoh: 0858 4637 6400"
                            class="w-full text-xs font-mono font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        />
                        <p class="text-[10.5px] text-slate-400 mt-1">Ditampilkan di <code>{no_konfirmasi}</code> &amp; tombol klik WA kirim bukti transfer.</p>
                    </div>

                    <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <label class="inline-flex items-start gap-2.5 p-3 rounded-xl border border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/40 cursor-pointer select-none">
                            <input
                                v-model="form.auto_create_portal"
                                type="checkbox"
                                class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            />
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 leading-snug">
                                Otomatis buatkan akun login Portal Pelanggan jika belum punya (agar <code>{user_login}</code> &amp; <code>{pass_login}</code> selalu terisi aktif)
                            </span>
                        </label>
                        <label class="inline-flex items-start gap-2.5 p-3 rounded-xl border border-slate-200/80 dark:border-slate-700/80 bg-slate-50/70 dark:bg-slate-800/40 cursor-pointer select-none">
                            <input
                                v-model="form.include_prorata"
                                type="checkbox"
                                class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500"
                            />
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 leading-snug">
                                Sertakan tagihan prorata yang dijadwalkan terbit sesuai tanggal terbit
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Template Editor -->
                <div class="space-y-2.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <label class="text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                            Template Pesan Tagihan Otomatis (Spintax &amp; Variabel)
                        </label>
                        <button
                            type="button"
                            @click="resetDefaultTemplate"
                            class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                        >
                            ↺ Reset Template Standar
                        </button>
                    </div>

                    <!-- Variable Chips -->
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="v in templateVars"
                            :key="v.tag"
                            type="button"
                            @click="insertVariable(v.tag)"
                            :title="v.desc"
                            class="px-2 py-1 rounded-lg text-[10.5px] font-mono font-bold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 transition-colors cursor-pointer"
                        >
                            {{ v.tag }}
                        </button>
                    </div>

                    <textarea
                        ref="templateRef"
                        v-model="form.template"
                        rows="10"
                        required
                        class="w-full text-xs font-mono leading-relaxed rounded-2xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 text-slate-800 dark:text-slate-100 p-3.5 focus:ring-emerald-500/30 focus:border-emerald-500"
                    ></textarea>
                    <p class="text-[10.5px] text-slate-400">
                        Tip Anti-Ban: gunakan spintax seperti <code>{Halo|Hai|Selamat {salam}}</code> agar variasi kata setiap pelanggan unik alami.
                    </p>
                </div>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center justify-between gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex items-center gap-2 flex-wrap">
                        <button
                            type="button"
                            @click="runNowBatch"
                            :disabled="isRunningNow || queue.pending_count === 0"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border border-indigo-200 dark:border-indigo-500/40 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 transition-colors cursor-pointer disabled:opacity-45 disabled:cursor-not-allowed"
                            title="Kirim 1 batch (maks 5 tagihan) dari antrean hari ini sekarang juga"
                        >
                            <span>▶</span>
                            <span>{{ isRunningNow ? 'Mengirim Batch...' : 'Kirim 1 Batch Sekarang' }}</span>
                        </button>

                        <button
                            v-if="queue.failed_count > 0"
                            type="button"
                            @click="resetFailed"
                            :disabled="isResettingFailed"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border border-amber-200 dark:border-amber-500/40 bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <span>↺</span>
                            <span>{{ isResettingFailed ? 'Mereset...' : `Reset ${queue.failed_count} Gagal` }}</span>
                        </button>
                    </div>

                    <button
                        type="submit"
                        :disabled="isSaving"
                        class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-extrabold shadow-sm transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <span>💾</span>
                        <span>{{ isSaving ? 'Menyimpan...' : 'Simpan Pengaturan' }}</span>
                    </button>
                </div>
            </form>

            <!-- Right: Live WhatsApp Preview & Quick Test Send -->
            <div class="lg:col-span-5 space-y-4">
                <div class="rounded-3xl bg-[#0b101a] border border-slate-800 p-4 sm:p-5 text-white shadow-xl space-y-3.5">
                    <div class="flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-200">Pratinjau Tagihan WhatsApp</span>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                            Simulasi Live
                        </span>
                    </div>

                    <!-- WhatsApp Chat Header -->
                    <div class="rounded-2xl bg-[#075e54] px-3.5 py-2.5 flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-full bg-emerald-400/25 text-white font-black text-xs flex items-center justify-center shrink-0">
                            {{ (sampleData.name || 'P').charAt(0).toUpperCase() }}
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs font-extrabold text-white truncate">{{ sampleData.name || 'Pelanggan' }}</p>
                            <p class="text-[10px] text-emerald-100/80 truncate">{{ sampleData.customer_id }} · {{ sampleData.package_name }}</p>
                        </div>
                    </div>

                    <!-- Chat Bubble -->
                    <div class="rounded-2xl bg-[#dcf8c6] text-slate-900 p-3.5 text-xs leading-relaxed whitespace-pre-wrap break-words shadow-inner max-h-[340px] overflow-y-auto">
                        {{ livePreviewText }}
                        <div class="mt-1.5 text-right text-[10px] text-slate-500 font-mono">
                            {{ form.send_start }} <span class="text-sky-600 font-bold">✓✓</span>
                        </div>
                    </div>

                    <!-- Compact Test Send Box -->
                    <div class="pt-2 border-t border-white/10 space-y-2">
                        <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-300">
                            Uji Coba Kirim Contoh Tagihan ke WA Anda
                        </label>
                        <div class="flex items-center gap-2">
                            <input
                                v-model="testPhone"
                                type="text"
                                placeholder="08xxxxxxxxxx"
                                class="flex-1 min-w-0 text-xs font-mono rounded-xl border-slate-700 bg-slate-900 text-white placeholder:text-slate-500 py-2 px-3"
                            />
                            <button
                                type="button"
                                @click="sendTest"
                                :disabled="isSendingTest || !testPhone.trim()"
                                class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-extrabold transition-colors shrink-0 cursor-pointer disabled:opacity-45"
                            >
                                {{ isSendingTest ? 'Mengirim...' : 'Tes Kirim' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Smart Safeguards Info -->
                <div class="rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-white dark:bg-slate-900 p-4 space-y-2 text-[11px] text-slate-600 dark:text-slate-400">
                    <p class="text-xs font-extrabold text-slate-900 dark:text-slate-100">🛡️ Proteksi Cerdas Aktif Otomatis</p>
                    <ul class="space-y-1 list-disc pl-4">
                        <li><strong>Anti-Dobel 100%:</strong> setiap invoice dikunci atomik &amp; dicatat <code>wa_invoice_sent_at</code> — tidak pernah terkirim dua kali.</li>
                        <li><strong>Skip Lunas Otomatis:</strong> jika pelanggan sudah melunasi sebelum giliran kirim, sistem otomatis melewati tagihan tersebut.</li>
                        <li><strong>Anti-Ban Baileys:</strong> pengiriman dibagi micro-batch tiap menit dengan jeda acak &amp; otomatis berhenti halus jika WA terputus.</li>
                        <li><strong>Terisolasi Per Perusahaan:</strong> Holding &amp; tiap Mitra memakai tanggal terbit, template, dan tautan bayar masing-masing.</li>
                    </ul>
                </div>
            </div>
        </div>

        <!-- 4. Recent Auto-Invoice Delivery Log -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl p-5 shadow-xs border border-slate-200/80 dark:border-slate-800">
            <div class="flex items-center justify-between gap-2 mb-3.5">
                <div>
                    <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Riwayat Pengiriman Tagihan Otomatis Terbaru</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">15 aktivitas pengiriman invoice otomatis terakhir untuk perusahaan aktif.</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-400 uppercase text-[10px] font-bold tracking-wider border-b border-slate-100 dark:border-slate-800">
                            <th class="px-3.5 py-2.5">Invoice &amp; Terbit</th>
                            <th class="px-3.5 py-2.5">Pelanggan</th>
                            <th class="px-3.5 py-2.5 text-right">Nominal</th>
                            <th class="px-3.5 py-2.5 text-center">Status WA</th>
                            <th class="px-3.5 py-2.5">Waktu / Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                        <tr v-for="log in queue.recent_logs" :key="log.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                            <td class="px-3.5 py-2.5">
                                <div class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ log.invoice_number }}</div>
                                <div class="text-[10.5px] text-slate-400">Terbit {{ log.issued_date }}</div>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="font-bold text-slate-800 dark:text-slate-200">{{ log.customer_name }}</div>
                                <div class="text-[10.5px] font-mono text-indigo-600 dark:text-indigo-400">{{ log.phone }}</div>
                            </td>
                            <td class="px-3.5 py-2.5 text-right font-mono font-bold text-slate-800 dark:text-slate-200">
                                Rp {{ formatRupiah(log.amount) }}
                            </td>
                            <td class="px-3.5 py-2.5 text-center">
                                <span
                                    class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase border"
                                    :class="log.status === 'sent'
                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                                        : (log.status === 'failed'
                                            ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'
                                            : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30')"
                                >
                                    {{ log.status === 'sent' ? '✓ Terkirim' : (log.status === 'failed' ? `✗ Gagal (${log.attempts}x)` : `↻ Coba Ulang (${log.attempts}x)`) }}
                                </span>
                            </td>
                            <td class="px-3.5 py-2.5">
                                <div class="text-[11px] font-mono text-slate-600 dark:text-slate-300">{{ log.time_formatted }}</div>
                                <div v-if="log.last_error" class="text-[10.5px] text-rose-600 dark:text-rose-400 truncate max-w-xs" :title="log.last_error">
                                    {{ log.last_error }}
                                </div>
                            </td>
                        </tr>
                        <tr v-if="!queue.recent_logs || queue.recent_logs.length === 0">
                            <td colspan="5" class="px-4 py-7 text-center text-slate-400 text-xs italic">
                                Belum ada riwayat pengiriman tagihan invoice otomatis. Pengiriman otomatis akan berjalan sesuai tanggal terbit di Pengaturan Billing.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
        </template>

        <!-- ══════════════════════════════════════════════════════════════════════════ -->
        <!-- SUB-TAB 2: NOTIFIKASI WHATSAPP PELUNASAN PEMBAYARAN (KWITANSI DIGITAL)     -->
        <!-- ══════════════════════════════════════════════════════════════════════════ -->
        <template v-else>
            <!-- Executive Paid-Receipt Hero Banner -->
            <div class="rounded-2xl border border-slate-200/90 dark:border-slate-800 bg-gradient-to-r from-[#0b1310] via-[#0f1f1a] to-[#0f172a] p-4 sm:p-5 text-white shadow-md relative overflow-hidden">
                <div class="pointer-events-none absolute -right-12 -top-12 w-52 h-52 rounded-full bg-emerald-500/20 blur-3xl"></div>
                <div class="relative z-10 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="space-y-1.5 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span
                                class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider border"
                                :class="paidForm.enabled
                                    ? 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40'
                                    : 'bg-slate-500/20 text-slate-300 border-slate-500/40'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="paidForm.enabled ? 'bg-emerald-400 animate-pulse' : 'bg-slate-400'"></span>
                                {{ paidForm.enabled ? 'AKTIF OTOMATIS REALTIME' : 'NONAKTIF' }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-teal-500/20 text-teal-200 border border-teal-400/30">
                                Semua Kanal Bayar (Kasir · Validasi Setoran · QRIS/VA · Biller)
                            </span>
                        </div>
                        <h2 class="text-base sm:text-lg font-black tracking-tight text-white">
                            Pemberitahuan WhatsApp Otomatis Saat Tagihan Dilunaskan
                        </h2>
                        <p class="text-xs text-slate-300 leading-relaxed max-w-3xl">
                            Setiap kali invoice pelanggan berubah status menjadi <strong class="text-emerald-300">LUNAS</strong>, sistem langsung mengirim kwitansi digital yang ramah &amp; profesional ke WA pelanggan (anti-dobel &amp; non-blocking).
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="refreshQueue"
                        :disabled="isRefreshing"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/35 text-xs font-bold text-emerald-100 transition-colors cursor-pointer shrink-0 self-start lg:self-auto disabled:opacity-50"
                    >
                        <svg class="w-3.5 h-3.5" :class="{ 'animate-spin': isRefreshing }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Segarkan
                    </button>
                </div>
            </div>

            <!-- 3 Compact Paid-Receipt Stat Tiles -->
            <div class="grid grid-cols-3 gap-3">
                <div class="rounded-2xl border border-emerald-200/80 dark:border-emerald-500/25 bg-emerald-50/40 dark:bg-emerald-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Lunas Terkirim Hari Ini</p>
                        <p class="mt-0.5 text-xl font-black font-mono text-emerald-700 dark:text-emerald-300 tabular-nums">{{ paidQueue.sent_today }}</p>
                    </div>
                    <span class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 flex items-center justify-center text-sm shrink-0">✅</span>
                </div>
                <div class="rounded-2xl border border-indigo-200/80 dark:border-indigo-500/25 bg-indigo-50/40 dark:bg-indigo-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-indigo-700 dark:text-indigo-400">Antrean Susulan</p>
                        <p class="mt-0.5 text-xl font-black font-mono text-indigo-700 dark:text-indigo-300 tabular-nums">{{ paidQueue.pending_count }}</p>
                    </div>
                    <span class="w-9 h-9 rounded-xl bg-indigo-100 dark:bg-indigo-500/20 text-indigo-700 dark:text-indigo-300 flex items-center justify-center text-sm shrink-0">⏳</span>
                </div>
                <div class="rounded-2xl border border-rose-200/80 dark:border-rose-500/25 bg-rose-50/40 dark:bg-rose-950/20 p-3.5 shadow-2xs flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[10px] font-bold uppercase tracking-wider text-rose-700 dark:text-rose-400">Gagal Kirim</p>
                        <p class="mt-0.5 text-xl font-black font-mono text-rose-700 dark:text-rose-300 tabular-nums">{{ paidQueue.failed_count }}</p>
                    </div>
                    <span class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 flex items-center justify-center text-sm shrink-0">!</span>
                </div>
            </div>

            <!-- Paid Config Form + Live WhatsApp Preview -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <form @submit.prevent="savePaidConfig" class="lg:col-span-7 bg-white dark:bg-slate-900 rounded-3xl p-5 sm:p-6 shadow-xs border border-slate-200/80 dark:border-slate-800 space-y-5">
                    <!-- Master Toggle -->
                    <div
                        class="rounded-2xl p-4 border flex items-center justify-between gap-4 transition-colors"
                        :class="paidForm.enabled
                            ? 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-500/35'
                            : 'bg-slate-50 dark:bg-slate-800/50 border-slate-200 dark:border-slate-700'"
                    >
                        <div class="min-w-0">
                            <p class="text-sm font-extrabold text-slate-900 dark:text-white">
                                Aktifkan Notifikasi WA Otomatis Saat Pelunasan
                            </p>
                            <p class="text-[11px] text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                                Otomatis terkirim saat tagihan dilunaskan lewat kasir, validasi setoran, loket biller, maupun QRIS/VA. Hanya berlaku untuk pelunasan baru (invoice lama tidak tersentuh).
                            </p>
                        </div>
                        <button
                            type="button"
                            role="switch"
                            :aria-checked="paidForm.enabled"
                            @click="paidForm.enabled = !paidForm.enabled"
                            class="relative inline-flex h-7 w-12 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-hidden"
                            :class="paidForm.enabled ? 'bg-emerald-600' : 'bg-slate-300 dark:bg-slate-600'"
                        >
                            <span
                                class="pointer-events-none inline-block h-6 w-6 transform rounded-full bg-white shadow-sm transition duration-200"
                                :class="paidForm.enabled ? 'translate-x-5' : 'translate-x-0'"
                            ></span>
                        </button>
                    </div>

                    <!-- CS Phone Input -->
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">
                            No. WhatsApp Layanan CS / Bantuan
                        </label>
                        <input
                            v-model="paidForm.confirm_phone"
                            type="text"
                            placeholder="Contoh: 0858 4637 6400"
                            class="w-full sm:max-w-xs text-xs font-mono font-bold rounded-xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800 text-slate-800 dark:text-slate-100"
                        />
                    </div>

                    <!-- Paid Template Editor -->
                    <div class="space-y-2.5 pt-2 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <label class="text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                Template Pesan Konfirmasi Pelunasan (Kwitansi Digital)
                            </label>
                            <button
                                type="button"
                                @click="resetDefaultPaidTemplate"
                                class="text-[11px] font-bold text-indigo-600 dark:text-indigo-400 hover:underline cursor-pointer"
                            >
                                ↺ Reset Template Standar
                            </button>
                        </div>

                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="v in paidTemplateVars"
                                :key="v.tag"
                                type="button"
                                @click="insertPaidVariable(v.tag)"
                                :title="v.desc"
                                class="px-2 py-1 rounded-lg text-[10.5px] font-mono font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30 transition-colors cursor-pointer"
                            >
                                {{ v.tag }}
                            </button>
                        </div>

                        <textarea
                            ref="paidTemplateRef"
                            v-model="paidForm.template"
                            rows="12"
                            required
                            class="w-full text-xs font-mono leading-relaxed rounded-2xl border-slate-200 dark:border-slate-700 bg-slate-50 dark:bg-slate-800/80 text-slate-800 dark:text-slate-100 p-3.5 focus:ring-emerald-500/30 focus:border-emerald-500"
                        ></textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2.5 pt-3 border-t border-slate-100 dark:border-slate-800">
                        <button
                            v-if="paidQueue.failed_count > 0"
                            type="button"
                            @click="resetPaidFailed"
                            :disabled="isResettingPaidFailed"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-bold border border-amber-200 dark:border-amber-500/40 bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <span>↺</span>
                            <span>{{ isResettingPaidFailed ? 'Mereset...' : `Reset ${paidQueue.failed_count} Gagal` }}</span>
                        </button>
                        <button
                            type="submit"
                            :disabled="isSavingPaid"
                            class="ml-auto inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-extrabold shadow-sm transition-colors cursor-pointer disabled:opacity-50"
                        >
                            <span>💾</span>
                            <span>{{ isSavingPaid ? 'Menyimpan...' : 'Simpan Pengaturan Lunas' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Right: Live Paid Receipt WhatsApp Preview -->
                <div class="lg:col-span-5 space-y-4">
                    <div class="rounded-3xl bg-[#0b101a] border border-slate-800 p-4 sm:p-5 text-white shadow-xl space-y-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-200">Pratinjau Kwitansi Lunas WA</span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                Simulasi Live
                            </span>
                        </div>

                        <div class="rounded-2xl bg-[#075e54] px-3.5 py-2.5 flex items-center gap-2.5">
                            <div class="w-8 h-8 rounded-full bg-emerald-400/25 text-white font-black text-xs flex items-center justify-center shrink-0">
                                {{ (paidSampleData.name || 'P').charAt(0).toUpperCase() }}
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-white truncate">{{ paidSampleData.name || 'Pelanggan' }}</p>
                                <p class="text-[10px] text-emerald-100/80 truncate">{{ paidSampleData.customer_id }} · LUNAS ✅</p>
                            </div>
                        </div>

                        <div class="rounded-2xl bg-[#dcf8c6] text-slate-900 p-3.5 text-xs leading-relaxed whitespace-pre-wrap break-words shadow-inner max-h-[360px] overflow-y-auto">
                            {{ livePaidPreviewText }}
                            <div class="mt-1.5 text-right text-[10px] text-slate-500 font-mono">
                                Baru saja <span class="text-sky-600 font-bold">✓✓</span>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-white/10 space-y-2">
                            <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-300">
                                Uji Coba Kirim Contoh Kwitansi Lunas ke WA Anda
                            </label>
                            <div class="flex items-center gap-2">
                                <input
                                    v-model="testPhone"
                                    type="text"
                                    placeholder="08xxxxxxxxxx"
                                    class="flex-1 min-w-0 text-xs font-mono rounded-xl border-slate-700 bg-slate-900 text-white placeholder:text-slate-500 py-2 px-3"
                                />
                                <button
                                    type="button"
                                    @click="sendPaidTest"
                                    :disabled="isSendingPaidTest || !testPhone.trim()"
                                    class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-extrabold transition-colors shrink-0 cursor-pointer disabled:opacity-45"
                                >
                                    {{ isSendingPaidTest ? 'Mengirim...' : 'Tes Kirim' }}
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Paid Receipts Log -->
            <div class="bg-white dark:bg-slate-900 rounded-3xl p-5 shadow-xs border border-slate-200/80 dark:border-slate-800">
                <h3 class="text-sm font-extrabold text-slate-900 dark:text-white mb-1">Riwayat Notifikasi Pelunasan Terkirim</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mb-3.5">15 bukti pelunasan WhatsApp terbaru yang dikirim otomatis ke pelanggan.</p>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[640px] text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 dark:bg-slate-800/80 text-slate-500 dark:text-slate-400 uppercase text-[10px] font-bold tracking-wider border-b border-slate-100 dark:border-slate-800">
                                <th class="px-3.5 py-2.5">Invoice &amp; Metode</th>
                                <th class="px-3.5 py-2.5">Pelanggan</th>
                                <th class="px-3.5 py-2.5 text-right">Dibayar</th>
                                <th class="px-3.5 py-2.5 text-center">Status WA</th>
                                <th class="px-3.5 py-2.5">Waktu / Catatan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800/80">
                            <tr v-for="log in paidQueue.recent_logs" :key="log.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                                <td class="px-3.5 py-2.5">
                                    <div class="font-mono font-bold text-slate-900 dark:text-slate-100">{{ log.invoice_number }}</div>
                                    <div class="text-[10.5px] text-slate-400">{{ log.method }}</div>
                                </td>
                                <td class="px-3.5 py-2.5">
                                    <div class="font-bold text-slate-800 dark:text-slate-200">{{ log.customer_name }}</div>
                                    <div class="text-[10.5px] font-mono text-indigo-600 dark:text-indigo-400">{{ log.phone }}</div>
                                </td>
                                <td class="px-3.5 py-2.5 text-right font-mono font-bold text-emerald-700 dark:text-emerald-400">
                                    Rp {{ formatRupiah(log.amount) }}
                                </td>
                                <td class="px-3.5 py-2.5 text-center">
                                    <span
                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase border"
                                        :class="log.status === 'sent'
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30'
                                            : (log.status === 'failed'
                                                ? 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-500/15 dark:text-rose-300 dark:border-rose-500/30'
                                                : 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/15 dark:text-amber-300 dark:border-amber-500/30')"
                                    >
                                        {{ log.status === 'sent' ? '✓ Terkirim' : (log.status === 'failed' ? `✗ Gagal (${log.attempts}x)` : `↻ Coba Ulang (${log.attempts}x)`) }}
                                    </span>
                                </td>
                                <td class="px-3.5 py-2.5">
                                    <div class="text-[11px] font-mono text-slate-600 dark:text-slate-300">{{ log.time_formatted }}</div>
                                    <div v-if="log.last_error" class="text-[10.5px] text-rose-600 dark:text-rose-400 truncate max-w-xs" :title="log.last_error">
                                        {{ log.last_error }}
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="!paidQueue.recent_logs || paidQueue.recent_logs.length === 0">
                                <td colspan="5" class="px-4 py-7 text-center text-slate-400 text-xs italic">
                                    Belum ada riwayat notifikasi pelunasan. Notifikasi akan langsung terkirim otomatis begitu tagihan pelanggan dilunaskan.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, reactive, computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { buildCompanyPortalUrl } from '@/Utils/companyPortalUrl';

const page = usePage();

const props = defineProps({
    initialConfig: {
        type: Object,
        default: () => ({}),
    },
    initialQueue: {
        type: Object,
        default: () => ({}),
    },
    sampleRecipient: {
        type: Object,
        default: () => ({}),
    },
    initialPaidConfig: {
        type: Object,
        default: () => ({}),
    },
    initialPaidQueue: {
        type: Object,
        default: () => ({}),
    },
    paidSampleRecipient: {
        type: Object,
        default: () => ({}),
    },
    areas: {
        type: Array,
        default: () => [],
    },
    defaultTestPhone: {
        type: String,
        default: '',
    },
});

const emit = defineEmits(['status-changed']);

const subTab = ref('issued'); // 'issued' | 'paid'
const configState = ref({ ...(props.initialConfig || {}) });
const paidConfigState = ref({ ...(props.initialPaidConfig || {}) });
const paidQueue = ref({
    sent_today: 0,
    pending_count: 0,
    failed_count: 0,
    recent_logs: [],
    ...(props.initialPaidQueue || {}),
});
const paidForm = reactive({
    enabled: Boolean(props.initialPaidConfig?.enabled),
    confirm_phone: props.initialPaidConfig?.confirm_phone || props.initialConfig?.confirm_phone || '',
    template: props.initialPaidConfig?.template || props.initialPaidConfig?.default_template || '',
});
const paidSampleData = computed(() => props.paidSampleRecipient || {});
const paidTemplateRef = ref(null);
const isSavingPaid = ref(false);
const isSendingPaidTest = ref(false);
const isResettingPaidFailed = ref(false);

const paidTemplateVars = [
    { tag: '{nama}', desc: 'Nama Pelanggan' },
    { tag: '{id_pelanggan}', desc: 'ID Pelanggan' },
    { tag: '{nomor_invoice}', desc: 'Nomor Invoice' },
    { tag: '{periode}', desc: 'Periode Tagihan' },
    { tag: '{paket}', desc: 'Paket Internet' },
    { tag: '{nominal_bayar}', desc: 'Nominal Total Dibayar (Rp)' },
    { tag: '{metode_bayar}', desc: 'Metode Pembayaran (QRIS / Transfer / Tunai)' },
    { tag: '{waktu_bayar}', desc: 'Tanggal & Jam Lunas (WIB)' },
    { tag: '{link_portal}', desc: 'Link Portal Pelanggan' },
    { tag: '{link_kwitansi}', desc: 'Link Cetak Kwitansi' },
    { tag: '{no_konfirmasi}', desc: 'Nomor WA CS' },
    { tag: '{link_konfirmasi_wa}', desc: 'Link Chat WA CS' },
    { tag: '{salam}', desc: 'Salam Pagi/Siang/Sore/Malam' },
    { tag: '{perusahaan}', desc: 'Nama Perusahaan / Mitra' },
];

const livePaidPreviewText = computed(() => {
    const raw = paidForm.template || '';
    if (!raw) return '';
    const s = paidSampleData.value || {};
    const compId = s.company_id || null;
    const portalUrl = buildCompanyPortalUrl(page.props, compId, '/login?portal=customer');
    const kwitansiUrl = s.invoice_id
        ? buildCompanyPortalUrl(page.props, compId, `/my/billing/${s.invoice_id}/print`)
        : portalUrl;
    const confirmPhoneVal = (paidForm.confirm_phone || s.confirm_phone || '0858 4637 6400').trim();
    const confirmDigits = confirmPhoneVal.replace(/[^0-9]/g, '').replace(/^0/, '62').replace(/^8/, '628');
    const confirmWaUrl = confirmDigits
        ? `https://wa.me/${confirmDigits}?text=${encodeURIComponent(`Halo Admin, saya ${s.name || 'Budi Santoso'} (${s.customer_id || 'CUS-001234'})`)}`
        : portalUrl;

    const vars = {
        '{nama}': s.name || 'Budi Santoso',
        '{id_pelanggan}': s.customer_id || 'CUS-001234',
        '{telepon}': s.phone || '081234567890',
        '{paket}': s.package_name || 'INTERNET HEBAT 20 MBPS',
        '{periode}': s.period_label || 'Desember 2026',
        '{nomor_invoice}': s.invoice_number || 'INV-202612-0001',
        '{nominal_bayar}': 'Rp ' + formatRupiah(s.paid_amount || s.unpaid_amount || 166500),
        '{tagihan}': 'Rp ' + formatRupiah(s.paid_amount || s.unpaid_amount || 166500),
        '{metode_bayar}': s.payment_method_label || 'Transfer Bank (BRI)',
        '{waktu_bayar}': s.paid_at_formatted || '29 Des 2026, 08:45 WIB',
        '{salam}': 'Pagi',
        '{perusahaan}': page.props?.current_company?.brand_name || page.props?.current_company?.name || 'VIRUZS',
        '{link_portal}': portalUrl,
        '{link_kwitansi}': kwitansiUrl,
        '{no_konfirmasi}': confirmPhoneVal,
        '{link_konfirmasi_wa}': confirmWaUrl,
    };

    let out = raw;
    for (const [k, v] of Object.entries(vars)) {
        out = out.replaceAll(k, String(v ?? ''));
    }
    out = out.replace(/\{([^{}]*\|[^{}]*)\}/g, (_, group) => group.split('|')[0]);
    return out;
});

const insertPaidVariable = (tag) => {
    const el = paidTemplateRef.value;
    if (el && typeof el.selectionStart === 'number') {
        const start = el.selectionStart;
        const end = el.selectionEnd;
        paidForm.template = paidForm.template.slice(0, start) + tag + paidForm.template.slice(end);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + tag.length, start + tag.length);
        });
    } else {
        paidForm.template += ` ${tag}`;
    }
};

const resetDefaultPaidTemplate = () => {
    if (paidConfigState.value?.default_template) {
        paidForm.template = paidConfigState.value.default_template;
    }
};

const savePaidConfig = async () => {
    isSavingPaid.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-paid.settings'), {
            enabled: Boolean(paidForm.enabled),
            confirm_phone: paidForm.confirm_phone || '',
            template: paidForm.template,
        });
        if (data.paid_config) paidConfigState.value = data.paid_config;
        if (data.paid_queue) paidQueue.value = data.paid_queue;
        showNotice('success', data.message || 'Pengaturan Notifikasi Pelunasan berhasil disimpan.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal menyimpan pengaturan Notifikasi Pelunasan.');
    } finally {
        isSavingPaid.value = false;
    }
};

const sendPaidTest = async () => {
    isSendingPaidTest.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-paid.test-send'), {
            phone: testPhone.value,
            template: paidForm.template,
            confirm_phone: paidForm.confirm_phone || '',
        });
        showNotice(data.success ? 'success' : 'error', data.message || 'Selesai.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal mengirim pesan uji coba pelunasan.');
    } finally {
        isSendingPaidTest.value = false;
    }
};

const resetPaidFailed = async () => {
    isResettingPaidFailed.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-paid.reset-failed'));
        if (data.paid_queue) paidQueue.value = data.paid_queue;
        showNotice('success', data.message || 'Antrean gagal pelunasan di-reset.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal mereset antrean gagal.');
    } finally {
        isResettingPaidFailed.value = false;
    }
};
const queue = ref({
    window_start: '',
    window_end: '',
    total_issued: 0,
    sent_count: 0,
    pending_count: 0,
    failed_count: 0,
    no_phone_count: 0,
    recent_logs: [],
    ...(props.initialQueue || {}),
});

const form = reactive({
    enabled: Boolean(props.initialConfig?.enabled),
    send_start: props.initialConfig?.send_start || '08:00',
    send_end: props.initialConfig?.send_end || '20:00',
    per_minute: Number(props.initialConfig?.per_minute) || 5,
    catchup_days: Number(props.initialConfig?.catchup_days ?? 0),
    include_prorata: props.initialConfig?.include_prorata !== false,
    area_id: props.initialConfig?.area_id ?? null,
    auto_create_portal: props.initialConfig?.auto_create_portal !== false,
    confirm_phone: props.initialConfig?.confirm_phone || props.initialConfig?.confirm_phone_default || '',
    template: props.initialConfig?.template || props.initialConfig?.default_template || '',
});

const billingSync = computed(() => configState.value?.billing_sync || {});
const sampleData = computed(() => props.sampleRecipient || {});

const windowLabel = computed(() => {
    if (!queue.value.window_start || queue.value.window_start === queue.value.window_end) {
        return 'Hari Ini';
    }
    return `${queue.value.window_start} s/d ${queue.value.window_end}`;
});

const notice = reactive({ type: 'success', text: '' });
const isSaving = ref(false);
const isRefreshing = ref(false);
const isRunningNow = ref(false);
const isResettingFailed = ref(false);
const isSendingTest = ref(false);
const testPhone = ref(props.defaultTestPhone || '');
const templateRef = ref(null);

const templateVars = [
    { tag: '{nama}', desc: 'Nama Pelanggan' },
    { tag: '{id_pelanggan}', desc: 'Kode / ID Pelanggan' },
    { tag: '{paket}', desc: 'Nama Paket Internet' },
    { tag: '{periode}', desc: 'Periode Tagihan (mis. Januari 2027)' },
    { tag: '{nomor_invoice}', desc: 'Nomor Invoice' },
    { tag: '{tanggal_terbit}', desc: 'Tanggal Terbit Invoice' },
    { tag: '{tagihan}', desc: 'Nominal Tagihan Invoice' },
    { tag: '{total_tunggakan}', desc: 'Total Seluruh Tunggakan Aktif' },
    { tag: '{jatuh_tempo}', desc: 'Tanggal Jatuh Tempo' },
    { tag: '{area}', desc: 'Area / Wilayah' },
    { tag: '{salam}', desc: 'Salam Otomatis (Pagi/Siang/Sore/Malam)' },
    { tag: '{perusahaan}', desc: 'Nama Perusahaan / Mitra' },
    { tag: '{user_login}', desc: 'Username / Email Login Portal Pelanggan' },
    { tag: '{pass_login}', desc: 'Password Login Portal Pelanggan' },
    { tag: '{link_portal}', desc: 'Link Login Portal Pelanggan' },
    { tag: '{link_bayar}', desc: 'Link Bayar Online (QRIS/VA)' },
    { tag: '{rekening_bank}', desc: 'Daftar Rekening Transfer Bank Resmi' },
    { tag: '{no_konfirmasi}', desc: 'Nomor WA Konfirmasi Bukti Transfer' },
    { tag: '{link_konfirmasi_wa}', desc: 'Link Klik Langsung WA Kirim Bukti Transfer' },
];

const formatRupiah = (num) => new Intl.NumberFormat('id-ID').format(Math.round(Number(num) || 0));

const livePreviewText = computed(() => {
    const raw = form.template || '';
    if (!raw) return '';
    const s = sampleData.value || {};
    const compId = s.company_id || null;
    const payUrl = s.invoice_id
        ? buildCompanyPortalUrl(page.props, compId, `/payment-gateway/pay/${s.invoice_id}`)
        : buildCompanyPortalUrl(page.props, compId, '/login');
    const portalUrl = buildCompanyPortalUrl(page.props, compId, '/login?portal=customer');
    const isolirUrl = buildCompanyPortalUrl(page.props, compId, s.customer_id ? `/isolir?q=${encodeURIComponent(s.customer_id)}` : '/isolir');

    const confirmPhoneVal = (form.confirm_phone || s.confirm_phone || configState.value?.confirm_phone_default || '0858 4637 6400').trim();
    const confirmDigits = confirmPhoneVal.replace(/[^0-9]/g, '').replace(/^0/, '62').replace(/^8/, '628');
    const confirmWaUrl = confirmDigits
        ? `https://wa.me/${confirmDigits}?text=${encodeURIComponent(`Halo Admin, saya ${s.name || 'Budi Santoso'} (${s.customer_id || 'CUS-001234'}) ingin mengirim bukti transfer pembayaran tagihan ${s.invoice_number || 'INV-202701-0001'}.`)}`
        : portalUrl;

    const vars = {
        '{nama}': s.name || 'Budi Santoso',
        '{id_pelanggan}': s.customer_id || 'CUS-001234',
        '{telepon}': s.phone || '081234567890',
        '{paket}': s.package_name || 'INTERNET HEBAT 20 MBPS',
        '{periode}': s.period_label || 'Januari 2027',
        '{nomor_invoice}': s.invoice_number || 'INV-202701-0001',
        '{tanggal_terbit}': s.issued_date || '01 Jan 2027',
        '{tagihan}': 'Rp ' + formatRupiah(s.unpaid_amount || 166500),
        '{total_tunggakan}': 'Rp ' + formatRupiah(s.total_unpaid_amount || s.unpaid_amount || 166500),
        '{jatuh_tempo}': s.due_date || '15 Jan 2027',
        '{alamat}': s.address || 'Kp. Cilandak RT 01/02',
        '{area}': s.area_name || 'BC 1',
        '{salam}': 'Pagi',
        '{perusahaan}': page.props?.current_company?.brand_name || page.props?.current_company?.name || 'PT VIRUZS GLOBAL CONNECTION',
        '{link_portal}': portalUrl,
        '{link_bayar}': payUrl,
        '{link_isolir}': isolirUrl,
        '{user_login}': s.portal_username || 'cus001234@pelanggan.viruzs.net',
        '{pass_login}': s.portal_password || 'vz482916',
        '{rekening_bank}': s.bank_accounts_text || configState.value?.bank_accounts_text || '• 💳 *BRI*: `410101025028534` (a/n Deri Gantinayasa)',
        '{no_konfirmasi}': confirmPhoneVal,
        '{link_konfirmasi_wa}': confirmWaUrl,
    };

    let out = raw;
    for (const [k, v] of Object.entries(vars)) {
        out = out.replaceAll(k, String(v ?? ''));
    }
    out = out.replace(/\{([^{}]*\|[^{}]*)\}/g, (_, group) => group.split('|')[0]);
    return out;
});

const insertVariable = (tag) => {
    const el = templateRef.value;
    if (el && typeof el.selectionStart === 'number') {
        const start = el.selectionStart;
        const end = el.selectionEnd;
        form.template = form.template.slice(0, start) + tag + form.template.slice(end);
        requestAnimationFrame(() => {
            el.focus();
            el.setSelectionRange(start + tag.length, start + tag.length);
        });
    } else {
        form.template += ` ${tag}`;
    }
};

const resetDefaultTemplate = () => {
    if (configState.value?.default_template) {
        form.template = configState.value.default_template;
    }
};

const showNotice = (type, text) => {
    notice.type = type;
    notice.text = text;
};

const saveConfig = async () => {
    isSaving.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-invoice.settings'), {
            enabled: Boolean(form.enabled),
            send_start: form.send_start,
            send_end: form.send_end,
            per_minute: Number(form.per_minute),
            catchup_days: Number(form.catchup_days),
            include_prorata: Boolean(form.include_prorata),
            area_id: form.area_id || null,
            auto_create_portal: Boolean(form.auto_create_portal),
            confirm_phone: form.confirm_phone || '',
            template: form.template,
        });
        if (data.config) {
            configState.value = data.config;
            emit('status-changed', Boolean(data.config.enabled));
        }
        if (data.queue) {
            queue.value = data.queue;
        }
        showNotice('success', data.message || 'Pengaturan Tagihan Otomatis berhasil disimpan.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal menyimpan pengaturan Tagihan Otomatis.');
    } finally {
        isSaving.value = false;
    }
};

const refreshQueue = async () => {
    isRefreshing.value = true;
    try {
        const { data } = await axios.get(route('whatsapp-blast.auto-invoice.status'));
        if (data.config) configState.value = data.config;
        if (data.queue) queue.value = data.queue;
        if (data.paid_config) paidConfigState.value = data.paid_config;
        if (data.paid_queue) paidQueue.value = data.paid_queue;
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal memuat ulang status antrean.');
    } finally {
        isRefreshing.value = false;
    }
};

const runNowBatch = async () => {
    isRunningNow.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-invoice.run-now'));
        if (data.queue) queue.value = data.queue;
        showNotice(data.success ? 'success' : 'error', data.message || 'Batch selesai diproses.');
    } catch (e) {
        if (e.response?.data?.queue) queue.value = e.response.data.queue;
        showNotice('error', e.response?.data?.message || 'Gagal menjalankan batch pengiriman.');
    } finally {
        isRunningNow.value = false;
    }
};

const resetFailed = async () => {
    isResettingFailed.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-invoice.reset-failed'));
        if (data.queue) queue.value = data.queue;
        showNotice('success', data.message || 'Antrean gagal di-reset.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal mereset antrean gagal.');
    } finally {
        isResettingFailed.value = false;
    }
};

const sendTest = async () => {
    isSendingTest.value = true;
    notice.text = '';
    try {
        const { data } = await axios.post(route('whatsapp-blast.auto-invoice.test-send'), {
            phone: testPhone.value,
            template: form.template,
            confirm_phone: form.confirm_phone || '',
        });
        showNotice(data.success ? 'success' : 'error', data.message || 'Selesai.');
    } catch (e) {
        showNotice('error', e.response?.data?.message || 'Gagal mengirim pesan uji coba.');
    } finally {
        isSendingTest.value = false;
    }
};
</script>
