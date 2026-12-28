<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 bg-slate-950/65 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4"
        @click.self="$emit('close')"
    >
        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-2xl w-full max-w-4xl max-h-[92vh] overflow-hidden flex flex-col">
            <!-- Header -->
            <div class="px-5 py-4 border-b border-slate-200 dark:border-slate-800 bg-gradient-to-r from-slate-900 via-slate-800 to-indigo-950 text-white flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-xl bg-white/10 border border-white/15 flex items-center justify-center text-lg shrink-0">
                        📡
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-sm sm:text-base font-black tracking-tight">
                                Notifikasi Otomatis NOC — WhatsApp &amp; Telegram
                            </h3>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border"
                                :class="form.enabled
                                    ? 'bg-emerald-500/20 text-emerald-300 border-emerald-400/40'
                                    : 'bg-slate-700/70 text-slate-300 border-slate-600'"
                            >
                                {{ form.enabled ? 'AKTIF 24/7' : 'NONAKTIF' }}
                            </span>
                        </div>
                        <p class="text-[11px] text-slate-300 mt-0.5 truncate">
                            Kirim alarm otomatis ke WA &amp; Telegram saat router Pusat/Mitra DOWN atau PULIH tanpa perlu buka browser.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="$emit('close')"
                    class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold text-sm cursor-pointer shrink-0"
                >
                    ✕
                </button>
            </div>

            <!-- Tabs -->
            <div class="px-5 pt-3 border-b border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-900 flex items-center gap-2 overflow-x-auto">
                <button
                    v-for="tab in tabs"
                    :key="tab.id"
                    type="button"
                    @click="activeTab = tab.id"
                    class="px-3.5 py-2 text-xs font-extrabold border-b-2 transition whitespace-nowrap cursor-pointer"
                    :class="activeTab === tab.id
                        ? 'border-indigo-600 text-indigo-700 dark:text-indigo-300'
                        : 'border-transparent text-slate-500 hover:text-slate-800 dark:hover:text-slate-200'"
                >
                    {{ tab.label }}
                    <span
                        v-if="tab.id === 'mitra' && configuredMitraCount"
                        class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-emerald-100 dark:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300"
                    >
                        {{ configuredMitraCount }}
                    </span>
                    <span
                        v-if="tab.id === 'logs' && logs.length"
                        class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300"
                    >
                        {{ logs.length }}
                    </span>
                </button>
            </div>

            <!-- Body -->
            <div class="p-5 overflow-y-auto flex-1 space-y-4">
                <div v-if="isLoading" class="py-12 text-center text-xs font-semibold text-slate-400">
                    Memuat konfigurasi notifikasi NOC...
                </div>

                <template v-else>
                    <!-- Feedback Banner -->
                    <div
                        v-if="feedback"
                        class="rounded-xl px-4 py-3 text-xs font-semibold border flex items-start justify-between gap-3"
                        :class="feedback.type === 'success'
                            ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-700 text-emerald-800 dark:text-emerald-200'
                            : 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-700 text-rose-800 dark:text-rose-200'"
                    >
                        <div class="space-y-1">
                            <p class="font-extrabold">{{ feedback.text }}</p>
                            <ul v-if="feedback.details && feedback.details.length" class="space-y-0.5 text-[11px] font-mono">
                                <li v-for="(d, idx) in feedback.details" :key="idx">
                                    {{ d.success ? '✅' : '❌' }} [{{ d.channel.toUpperCase() }}] {{ d.target }} — {{ d.message }}
                                </li>
                            </ul>
                        </div>
                        <button type="button" @click="feedback = null" class="opacity-60 hover:opacity-100 cursor-pointer">✕</button>
                    </div>

                    <!-- TAB 1: KANAL & TUJUAN -->
                    <div v-show="activeTab === 'channels'" class="space-y-4">
                        <!-- Master Switch + Scope -->
                        <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/70 dark:bg-slate-800/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <label class="flex items-center gap-3 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    v-model="form.enabled"
                                    class="w-5 h-5 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500"
                                />
                                <div>
                                    <p class="text-xs sm:text-sm font-black text-slate-900 dark:text-white">
                                        Aktifkan Pengiriman Alarm Otomatis 24/7
                                    </p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                        Dievaluasi otomatis tiap 30 detik di server (background scheduler).
                                    </p>
                                </div>
                            </label>

                            <div class="flex items-center gap-2">
                                <span class="text-[11px] font-bold text-slate-500 uppercase">Pantau:</span>
                                <select
                                    v-model="form.scope"
                                    class="px-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-800 dark:text-slate-100"
                                >
                                    <option value="all">Pusat + Semua Mitra</option>
                                    <option value="mitra">Hanya Router Mitra</option>
                                    <option value="holding">Hanya Router Pusat</option>
                                </select>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <!-- Card WhatsApp -->
                            <div class="p-4 rounded-2xl border border-emerald-200/80 dark:border-emerald-800/60 bg-white dark:bg-slate-900 space-y-3 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="form.wa_enabled"
                                            class="w-4 h-4 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500"
                                        />
                                        <span class="text-sm font-black text-slate-900 dark:text-white">WhatsApp Gateway</span>
                                    </label>
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border"
                                        :class="waStatus.connected
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-rose-50 text-rose-700 border-rose-200'"
                                    >
                                        {{ waStatus.connected ? `🟢 Terhubung (${waStatus.user?.phone || 'WA'})` : '🔴 WA Offline' }}
                                    </span>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <label class="text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase">
                                            Nomor HP / ID Grup WA Tujuan (1 per baris)
                                        </label>
                                        <button
                                            type="button"
                                            @click="loadWaGroups"
                                            :disabled="isLoadingWaGroups"
                                            class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer disabled:opacity-50"
                                        >
                                            {{ isLoadingWaGroups ? 'Memuat Grup...' : '📋 Ambil Daftar Grup WA' }}
                                        </button>
                                    </div>
                                    <textarea
                                        v-model="form.wa_targets_raw"
                                        rows="4"
                                        placeholder="081234567890&#10;120363123456789012@g.us&#10;https://chat.whatsapp.com/..."
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/60 text-xs font-mono text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                    ></textarea>
                                    <p class="text-[10.5px] text-slate-500 mt-1">
                                        Mendukung nomor pribadi (<code>08xxx</code>/<code>628xxx</code>), ID Grup (<code>...@g.us</code>), &amp; link grup (<code>chat.whatsapp.com/...</code> — otomatis dikonversi).
                                    </p>
                                </div>

                                <!-- Picker Grup WA -->
                                <div v-if="waGroups.length > 0" class="p-2.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-800 space-y-1.5 max-h-36 overflow-y-auto">
                                    <p class="text-[10.5px] font-extrabold text-emerald-800 dark:text-emerald-300">
                                        Klik grup untuk menambahkan ke daftar tujuan:
                                    </p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="g in waGroups"
                                            :key="g.id"
                                            type="button"
                                            @click="appendTarget('wa', g.id)"
                                            class="px-2 py-1 rounded-lg bg-white dark:bg-slate-900 hover:bg-emerald-100 dark:hover:bg-emerald-900/50 border border-emerald-200 dark:border-emerald-700 text-[11px] font-bold text-slate-800 dark:text-slate-200 cursor-pointer"
                                            :title="g.id"
                                        >
                                            + {{ g.subject }} ({{ g.participants }})
                                        </button>
                                    </div>
                                </div>

                                <div class="pt-1 flex items-center justify-between gap-2">
                                    <button
                                        type="button"
                                        @click="sendTest('whatsapp')"
                                        :disabled="testingChannel !== null"
                                        class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-60 text-white text-xs font-extrabold cursor-pointer"
                                    >
                                        {{ testingChannel === 'whatsapp' ? 'Mengirim Tes...' : '📲 Tes Kirim WA' }}
                                    </button>
                                    <span class="text-[10.5px] text-slate-400">Baileys Gateway lokal</span>
                                </div>
                            </div>

                            <!-- Card Telegram -->
                            <div class="p-4 rounded-2xl border border-sky-200/80 dark:border-sky-800/60 bg-white dark:bg-slate-900 space-y-3 shadow-2xs">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2.5 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="form.tg_enabled"
                                            class="w-4 h-4 rounded text-sky-600 border-slate-300 focus:ring-sky-500"
                                        />
                                        <span class="text-sm font-black text-slate-900 dark:text-white">Telegram Bot API</span>
                                    </label>
                                    <span
                                        class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border"
                                        :class="tgTokenConfigured || form.tg_bot_token
                                            ? 'bg-sky-50 text-sky-700 border-sky-200'
                                            : 'bg-slate-100 text-slate-500 border-slate-200'"
                                    >
                                        {{ tgBotInfo ? `🤖 @${tgBotInfo.username}` : (tgTokenConfigured ? '🔐 Token Tersimpan' : 'Belum Diatur') }}
                                    </span>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <label class="text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase">
                                            Bot Token (dari @BotFather)
                                        </label>
                                        <button
                                            v-if="tgTokenConfigured"
                                            type="button"
                                            @click="clearTgToken"
                                            class="text-[10.5px] font-bold text-rose-600 hover:underline cursor-pointer"
                                        >
                                            Hapus Token
                                        </button>
                                    </div>
                                    <div class="flex gap-1.5">
                                        <input
                                            v-model="form.tg_bot_token"
                                            type="text"
                                            name="noc_telegram_bot_api_key"
                                            autocomplete="off"
                                            autocorrect="off"
                                            autocapitalize="off"
                                            spellcheck="false"
                                            data-lpignore="true"
                                            data-1p-ignore="true"
                                            :style="!showTgToken ? { WebkitTextSecurity: 'disc' } : {}"
                                            :placeholder="tgTokenConfigured ? `Tersimpan (${tgTokenMasked}) — kosongkan jika tetap` : '1234567890:AAHxxxxxxx...'"
                                            class="flex-1 px-3 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/60 text-xs font-mono text-slate-800 dark:text-slate-100"
                                        />
                                        <button
                                            type="button"
                                            @click="showTgToken = !showTgToken"
                                            class="px-2.5 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 cursor-pointer"
                                            title="Tampilkan / sembunyikan token"
                                        >
                                            {{ showTgToken ? '🙈' : '👁' }}
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1">
                                        <label class="text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase">
                                            Chat ID Tujuan (1 per baris)
                                        </label>
                                        <button
                                            type="button"
                                            @click="discoverTgChats"
                                            :disabled="isDiscoveringTg"
                                            class="text-[11px] font-bold text-sky-700 dark:text-sky-400 hover:underline cursor-pointer disabled:opacity-50"
                                        >
                                            {{ isDiscoveringTg ? 'Mendeteksi...' : '🔍 Cek Bot & Cari Chat ID' }}
                                        </button>
                                    </div>
                                    <textarea
                                        v-model="form.tg_chat_ids_raw"
                                        rows="3"
                                        placeholder="-1001234567890&#10;-1001234567890:42"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/60 text-xs font-mono text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-sky-500/20 focus:border-sky-500"
                                    ></textarea>
                                    <p class="text-[10.5px] text-slate-500 mt-1">
                                        Support Chat pribadi, Grup (<code>-100...</code>), Channel, &amp; Forum Topic (<code>-100...:topic_id</code>).
                                    </p>
                                </div>

                                <!-- Picker Chat ID Telegram -->
                                <div v-if="tgDiscoveredChats.length > 0" class="p-2.5 rounded-xl bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800 space-y-1.5 max-h-36 overflow-y-auto">
                                    <p class="text-[10.5px] font-extrabold text-sky-800 dark:text-sky-300">
                                        Chat terdeteksi — klik untuk menambahkan:
                                    </p>
                                    <div class="flex flex-wrap gap-1.5">
                                        <button
                                            v-for="c in tgDiscoveredChats"
                                            :key="c.id"
                                            type="button"
                                            @click="appendTarget('tg', c.id)"
                                            class="px-2 py-1 rounded-lg bg-white dark:bg-slate-900 hover:bg-sky-100 dark:hover:bg-sky-900/50 border border-sky-200 dark:border-sky-700 text-[11px] font-bold text-slate-800 dark:text-slate-200 cursor-pointer"
                                        >
                                            + {{ c.title }} ({{ c.id }})
                                        </button>
                                    </div>
                                </div>

                                <div class="pt-1 flex items-center justify-between gap-2">
                                    <button
                                        type="button"
                                        @click="sendTest('telegram')"
                                        :disabled="testingChannel !== null"
                                        class="px-3 py-1.5 rounded-xl bg-sky-600 hover:bg-sky-700 disabled:opacity-60 text-white text-xs font-extrabold cursor-pointer"
                                    >
                                        {{ testingChannel === 'telegram' ? 'Mengirim Tes...' : '✈️ Tes Kirim Telegram' }}
                                    </button>
                                    <span class="text-[10.5px] text-slate-400">Gratis · Instan · Stabil</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: GRUP WA MASING-MASING MITRA -->
                    <div v-show="activeTab === 'mitra'" class="space-y-4">
                        <!-- Master Switch Grup WA Mitra -->
                        <div class="p-4 rounded-2xl border border-emerald-200/80 dark:border-emerald-800/60 bg-emerald-50/50 dark:bg-emerald-950/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <label class="flex items-start gap-3 cursor-pointer select-none">
                                <input
                                    type="checkbox"
                                    v-model="form.mitra_alerts_enabled"
                                    class="mt-0.5 w-5 h-5 rounded text-emerald-600 border-slate-300 focus:ring-emerald-500"
                                />
                                <div>
                                    <p class="text-xs sm:text-sm font-black text-slate-900 dark:text-white">
                                        Aktifkan Notifikasi Otomatis ke Grup WA Masing-Masing Mitra
                                    </p>
                                    <p class="text-[11px] text-slate-600 dark:text-slate-300">
                                        Saat router milik suatu Mitra terdeteksi <strong>DOWN</strong>, pesan resmi <strong>NOC Team PT VIRUZS GLOBAL CONNECTION</strong> otomatis terkirim khusus ke Grup WA Mitra tersebut saja (terisolasi per Mitra).
                                    </p>
                                </div>
                            </label>

                            <button
                                type="button"
                                @click="loadWaGroups"
                                :disabled="isLoadingWaGroups"
                                class="px-3 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-extrabold whitespace-nowrap cursor-pointer shrink-0"
                            >
                                {{ isLoadingWaGroups ? 'Memuat Grup...' : '📋 Muat Daftar Grup WA' }}
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                            <label class="flex items-center gap-2 text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer select-none">
                                <input type="checkbox" v-model="form.mitra_send_recovery" class="w-4 h-4 rounded text-emerald-600 border-slate-300" />
                                <span>Kirim juga notifikasi <strong>LINK NORMAL (UP)</strong> ke Grup WA Mitra saat koneksi pulih</span>
                            </label>
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-extrabold border"
                                :class="waStatus.connected
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                    : 'bg-rose-50 text-rose-700 border-rose-200'"
                            >
                                {{ waStatus.connected ? `🟢 WA Terhubung (${waStatus.user?.phone || 'Aktif'})` : '🔴 WA Belum Terhubung (Scan QR dulu)' }}
                            </span>
                        </div>

                        <!-- Daftar Kartu Routing Per Mitra -->
                        <div v-if="mitras.length === 0" class="py-8 text-center text-xs text-slate-400 border border-dashed border-slate-200 dark:border-slate-800 rounded-2xl">
                            Belum ada data Mitra terdaftar.
                        </div>

                        <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                            <div
                                v-for="m in mitras"
                                :key="`mitra-route-${m.id}`"
                                class="p-3.5 rounded-2xl border bg-white dark:bg-slate-900 space-y-2.5 transition"
                                :class="getMitraRoute(m.id).enabled
                                    ? 'border-emerald-300 dark:border-emerald-700/70 shadow-2xs'
                                    : 'border-slate-200 dark:border-slate-800 opacity-85'"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <label class="flex items-center gap-2 cursor-pointer select-none min-w-0">
                                        <input
                                            type="checkbox"
                                            v-model="getMitraRoute(m.id).enabled"
                                            class="w-4 h-4 rounded text-emerald-600 border-slate-300"
                                        />
                                        <div class="min-w-0">
                                            <p class="text-xs font-black text-slate-900 dark:text-white truncate">{{ m.name }}</p>
                                            <p class="text-[10.5px] text-slate-500 truncate" :title="(m.router_names || []).join(', ')">
                                                📡 {{ m.router_count }} Router<span v-if="m.router_names?.length">: {{ m.router_names.join(', ') }}</span>
                                            </p>
                                        </div>
                                    </label>
                                    <button
                                        type="button"
                                        @click="sendTestMitra(m.id, 'down')"
                                        :disabled="testingMitraId !== null"
                                        class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 text-[10.5px] font-extrabold cursor-pointer disabled:opacity-50 shrink-0"
                                        title="Kirim pesan uji coba template DOWN langsung ke Grup WA Mitra ini"
                                    >
                                        {{ testingMitraId === m.id ? 'Mengirim...' : '📲 Tes Kirim' }}
                                    </button>
                                </div>

                                <!-- Quick Pick Grup WA jika daftar grup sudah dimuat -->
                                <div v-if="waGroups.length > 0" class="flex items-center gap-1.5">
                                    <select
                                        @change="onPickMitraWaGroup(m.id, $event)"
                                        class="flex-1 px-2.5 py-1.5 rounded-xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50/40 dark:bg-slate-800 text-[11px] font-bold text-slate-700 dark:text-slate-200"
                                    >
                                        <option value="">+ Pilih cepat dari Daftar Grup WA...</option>
                                        <option v-for="g in waGroups" :key="g.id" :value="g.id">
                                            {{ g.subject }} ({{ g.participants }} anggota)
                                        </option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">
                                        Grup WA Mitra (ID @g.us atau Link chat.whatsapp.com/...)
                                    </label>
                                    <textarea
                                        v-model="getMitraRoute(m.id).wa_targets_raw"
                                        rows="2"
                                        placeholder="Tempel link https://chat.whatsapp.com/... atau pilih dari Daftar Grup WA"
                                        class="w-full px-2.5 py-1.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-slate-50/50 dark:bg-slate-800/60 text-[11px] font-mono text-slate-800 dark:text-slate-100 focus:ring-2 focus:ring-emerald-500/20 focus:border-emerald-500"
                                    ></textarea>
                                </div>

                                <div class="flex items-center justify-between gap-2 text-[10.5px] text-slate-500">
                                    <label v-if="m.phone" class="flex items-center gap-1.5 cursor-pointer select-none">
                                        <input
                                            type="checkbox"
                                            v-model="getMitraRoute(m.id).use_owner_phone"
                                            class="w-3.5 h-3.5 rounded text-emerald-600 border-slate-300"
                                        />
                                        <span>Juga kirim ke HP pemilik (<code>{{ m.phone }}</code>)</span>
                                    </label>
                                    <span v-else class="italic text-slate-400">HP pemilik belum diisi</span>
                                </div>
                            </div>
                        </div>

                        <!-- Editor Template Pesan Resmi Khusus Mitra -->
                        <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/30 space-y-3">
                            <div class="flex items-center justify-between gap-2 flex-wrap">
                                <div>
                                    <p class="text-xs font-black text-slate-800 dark:text-slate-100">
                                        📝 Template Pesan Resmi ke Grup WA Mitra
                                    </p>
                                    <p class="text-[11px] text-slate-500">
                                        Gunakan <code>*teks*</code> untuk huruf tebal di WhatsApp. Variabel opsional:
                                        <code class="px-1 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">{mitra}</code>
                                        <code class="px-1 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">{router}</code>
                                        <code class="px-1 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">{waktu}</code>
                                        <code class="px-1 rounded bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700">{durasi}</code>
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    @click="resetMitraTemplates"
                                    class="px-2.5 py-1 rounded-lg border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-100 text-[11px] font-bold text-slate-600 dark:text-slate-300 cursor-pointer"
                                >
                                    ↺ Reset Template Standar
                                </button>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-extrabold text-rose-700 dark:text-rose-400 mb-1">
                                        ⚠️ Template Saat Link DOWN
                                    </label>
                                    <textarea
                                        v-model="form.mitra_template_down"
                                        rows="9"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-sans text-slate-800 dark:text-slate-100 leading-relaxed"
                                    ></textarea>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-extrabold text-emerald-700 dark:text-emerald-400 mb-1">
                                        ✅ Template Saat Link PULIH (UP)
                                    </label>
                                    <textarea
                                        v-model="form.mitra_template_recovery"
                                        rows="9"
                                        class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-sans text-slate-800 dark:text-slate-100 leading-relaxed"
                                    ></textarea>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: ATURAN CERDAS & ANTI-SPAM -->
                    <div v-show="activeTab === 'rules'" class="space-y-4">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 space-y-2">
                                <label class="block text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                    ⏱ Waktu Konfirmasi Down (Anti False-Alarm)
                                </label>
                                <select
                                    v-model.number="form.confirm_seconds"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-800 dark:text-slate-100"
                                >
                                    <option :value="0">Langsung kirim (0 detik)</option>
                                    <option :value="30">Konfirmasi 30 detik</option>
                                    <option :value="60">Konfirmasi 60 detik (Disarankan)</option>
                                    <option :value="120">Konfirmasi 2 menit</option>
                                    <option :value="300">Konfirmasi 5 menit</option>
                                </select>
                                <p class="text-[11px] text-slate-500">
                                    Router harus tetap offline selama durasi ini sebelum alarm dikirim — mencegah spam saat ping putus sesaat.
                                </p>
                            </div>

                            <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50/60 dark:bg-slate-800/40 space-y-2">
                                <label class="block text-xs font-extrabold text-slate-800 dark:text-slate-100">
                                    🔁 Pengingat Ulang Jika Masih Down
                                </label>
                                <select
                                    v-model.number="form.reminder_minutes"
                                    class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-900 text-xs font-bold text-slate-800 dark:text-slate-100"
                                >
                                    <option :value="0">Tidak kirim pengingat ulang (1x saat DOWN)</option>
                                    <option :value="30">Ingatkan ulang tiap 30 menit</option>
                                    <option :value="60">Ingatkan ulang tiap 1 jam</option>
                                    <option :value="120">Ingatkan ulang tiap 2 jam</option>
                                    <option :value="180">Ingatkan ulang tiap 3 jam</option>
                                </select>
                                <p class="text-[11px] text-slate-500">
                                    Mengirim pesan pengingat berkala jika gangguan belum kunjung pulih.
                                </p>
                            </div>
                        </div>

                        <div class="p-4 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-3">
                            <label class="flex items-start gap-3 cursor-pointer select-none">
                                <input type="checkbox" v-model="form.send_recovery" class="mt-0.5 w-4 h-4 rounded text-emerald-600 border-slate-300" />
                                <div>
                                    <p class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Kirim Notifikasi Otomatis Saat PULIH (UP)</p>
                                    <p class="text-[11px] text-slate-500">Otomatis mengirim pesan "✅ ROUTER KEMBALI ONLINE" beserta total durasi downtime (hanya jika sebelumnya alarm DOWN terkirim).</p>
                                </div>
                            </label>

                            <label class="flex items-start gap-3 cursor-pointer select-none">
                                <input type="checkbox" v-model="form.include_radius_only" class="mt-0.5 w-4 h-4 rounded text-amber-600 border-slate-300" />
                                <div>
                                    <p class="text-xs font-extrabold text-slate-800 dark:text-slate-100">Sertakan Alert "API Putus tapi RADIUS Aktif"</p>
                                    <p class="text-[11px] text-slate-500">Jika dimatikan (default), alarm hanya dikirim saat router benar-benar OFFLINE total.</p>
                                </div>
                            </label>

                            <label class="flex items-start gap-3 cursor-pointer select-none">
                                <input type="checkbox" v-model="form.notify_mitra_owner" class="mt-0.5 w-4 h-4 rounded text-indigo-600 border-slate-300" />
                                <div>
                                    <p class="text-xs font-extrabold text-slate-800 dark:text-slate-100">CC WhatsApp Otomatis ke Nomor Pemilik Mitra</p>
                                    <p class="text-[11px] text-slate-500">Bila router milik Mitra down/pulih dan WA aktif, otomatis kirim salinan notifikasi ke nomor HP Mitra yang terdaftar.</p>
                                </div>
                            </label>
                        </div>

                        <!-- Mode Maintenance / Mute Router -->
                        <div class="p-4 rounded-2xl border border-amber-200/80 dark:border-amber-800/60 bg-amber-50/40 dark:bg-amber-950/20 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <p class="text-xs font-extrabold text-amber-900 dark:text-amber-200">
                                        🛠 Mode Maintenance — Senyapkan Alert Router Sementara
                                    </p>
                                    <p class="text-[11px] text-amber-800/80 dark:text-amber-300/80">
                                        Router yang dicentang tidak akan memicu notifikasi WA/Telegram selama sedang perbaikan terjadwal.
                                    </p>
                                </div>
                                <button
                                    v-if="form.muted_nas_ids.length"
                                    type="button"
                                    @click="form.muted_nas_ids = []"
                                    class="text-[11px] font-bold text-amber-800 hover:underline cursor-pointer shrink-0"
                                >
                                    Reset Mute ({{ form.muted_nas_ids.length }})
                                </button>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 max-h-44 overflow-y-auto pt-1">
                                <label
                                    v-for="r in routers"
                                    :key="`mute-${r.nas_id}`"
                                    class="flex items-center gap-2 p-2 rounded-xl bg-white dark:bg-slate-900 border cursor-pointer text-xs"
                                    :class="form.muted_nas_ids.includes(r.nas_id) ? 'border-amber-400 ring-1 ring-amber-300' : 'border-slate-200 dark:border-slate-800'"
                                >
                                    <input
                                        type="checkbox"
                                        :value="r.nas_id"
                                        v-model="form.muted_nas_ids"
                                        class="rounded text-amber-600 border-slate-300"
                                    />
                                    <div class="min-w-0">
                                        <p class="font-bold text-slate-800 dark:text-slate-100 truncate">{{ r.router_name }}</p>
                                        <p class="text-[10px] text-slate-500 truncate">{{ r.company_name }} · {{ r.ip }}</p>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: RIWAYAT PENGIRIMAN -->
                    <div v-show="activeTab === 'logs'" class="space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold text-slate-600 dark:text-slate-300">
                                50 riwayat pengiriman notifikasi NOC terakhir (WA &amp; Telegram)
                            </p>
                            <button
                                type="button"
                                @click="loadSettings"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-slate-700 text-[11px] font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                            >
                                ↻ Refresh Log
                            </button>
                        </div>

                        <div v-if="logs.length === 0" class="py-10 text-center text-xs text-slate-400 border border-dashed border-slate-200 dark:border-slate-800 rounded-2xl">
                            Belum ada riwayat pengiriman notifikasi NOC. Klik "Tes Kirim WA" atau "Tes Kirim Telegram" untuk menguji.
                        </div>

                        <div v-else class="overflow-x-auto border border-slate-200 dark:border-slate-800 rounded-xl">
                            <table class="w-full text-left text-[11px]">
                                <thead class="bg-slate-50 dark:bg-slate-800/70 text-slate-500 uppercase text-[10px]">
                                    <tr>
                                        <th class="py-2 px-3">Waktu</th>
                                        <th class="py-2 px-3">Event</th>
                                        <th class="py-2 px-3">Mitra / Router</th>
                                        <th class="py-2 px-3">Kanal &amp; Tujuan</th>
                                        <th class="py-2 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    <tr v-for="(log, i) in logs" :key="i" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                                        <td class="py-2 px-3 font-mono whitespace-nowrap text-slate-500">{{ log.time }}</td>
                                        <td class="py-2 px-3">
                                            <div class="flex items-center gap-1 flex-wrap">
                                                <span
                                                    class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase"
                                                    :class="{
                                                        'bg-rose-100 text-rose-700': log.event === 'down',
                                                        'bg-amber-100 text-amber-700': log.event === 'reminder',
                                                        'bg-emerald-100 text-emerald-700': log.event === 'recovery',
                                                        'bg-indigo-100 text-indigo-700': log.event === 'test',
                                                    }"
                                                >
                                                    {{ log.event }}
                                                </span>
                                                <span
                                                    class="px-1.5 py-0.5 rounded text-[9.5px] font-black uppercase"
                                                    :class="log.audience === 'mitra' ? 'bg-teal-100 text-teal-800' : 'bg-slate-200 text-slate-700'"
                                                >
                                                    {{ log.audience === 'mitra' ? 'MITRA' : 'NOC' }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="py-2 px-3">
                                            <p class="font-bold text-slate-800 dark:text-slate-100">{{ log.company_name }}</p>
                                            <p class="text-[10px] font-mono text-slate-500">{{ log.router_name }} ({{ log.ip }})</p>
                                        </td>
                                        <td class="py-2 px-3 font-mono">
                                            <span class="font-bold uppercase">{{ log.channel }}</span>
                                            <span class="block text-[10px] text-slate-500">{{ log.target }}</span>
                                        </td>
                                        <td class="py-2 px-3">
                                            <span :class="log.success ? 'text-emerald-600 font-bold' : 'text-rose-600 font-bold'">
                                                {{ log.success ? '✅ Terkirim' : '❌ Gagal' }}
                                            </span>
                                            <p class="text-[10px] text-slate-500 max-w-xs truncate" :title="log.message">{{ log.message }}</p>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>

            <!-- Footer -->
            <div class="px-5 py-3.5 border-t border-slate-200 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-900 flex flex-wrap items-center justify-between gap-2">
                <button
                    type="button"
                    @click="sendTest('both')"
                    :disabled="isLoading || testingChannel !== null"
                    class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-900 disabled:opacity-60 text-white text-xs font-extrabold cursor-pointer"
                >
                    {{ testingChannel === 'both' ? 'Mengirim Tes...' : '🚀 Tes Kirim WA + Telegram' }}
                </button>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="$emit('close')"
                        class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-700 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800 cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        @click="saveSettings"
                        :disabled="isSaving || isLoading"
                        class="px-5 py-2 rounded-xl bg-gradient-to-r from-indigo-600 to-violet-600 hover:from-indigo-700 hover:to-violet-700 disabled:opacity-60 text-white text-xs font-extrabold shadow-xs cursor-pointer"
                    >
                        {{ isSaving ? 'Menyimpan...' : '💾 Simpan Pengaturan' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import axios from 'axios';

const props = defineProps({
    open: {
        type: Boolean,
        default: false,
    },
});

const emit = defineEmits(['close', 'updated']);

const tabs = [
    { id: 'channels', label: '📲 Kanal Internal NOC' },
    { id: 'mitra', label: '🏢 Grup WA Mitra' },
    { id: 'rules', label: '🛡️ Aturan Anti-Spam & Maintenance' },
    { id: 'logs', label: '📜 Riwayat Pengiriman' },
];

const activeTab = ref('channels');
const isLoading = ref(false);
const isSaving = ref(false);
const testingChannel = ref(null);
const testingMitraId = ref(null);
const isLoadingWaGroups = ref(false);
const isDiscoveringTg = ref(false);
const showTgToken = ref(false);

const waStatus = ref({ connected: false, status: 'offline', user: null, message: null });
const waGroups = ref([]);
const tgTokenConfigured = ref(false);
const tgTokenMasked = ref('');
const tgBotInfo = ref(null);
const tgDiscoveredChats = ref([]);
const routers = ref([]);
const mitras = ref([]);
const defaultMitraTemplates = ref({ down: '', recovery: '' });
const logs = ref([]);
const feedback = ref(null);

const form = reactive({
    enabled: false,
    scope: 'all',
    wa_enabled: false,
    wa_targets_raw: '',
    tg_enabled: false,
    tg_bot_token: '',
    clear_tg_bot_token: false,
    tg_chat_ids_raw: '',
    confirm_seconds: 60,
    reminder_minutes: 0,
    send_recovery: true,
    include_radius_only: false,
    notify_mitra_owner: false,
    muted_nas_ids: [],
    mitra_alerts_enabled: false,
    mitra_send_recovery: true,
    mitra_template_down: '',
    mitra_template_recovery: '',
    mitra_routes: {},
});

const getMitraRoute = (companyId) => {
    const key = String(companyId);
    if (!form.mitra_routes[key]) {
        form.mitra_routes[key] = {
            enabled: false,
            wa_targets_raw: '',
            use_owner_phone: false,
            tg_chat_ids_raw: '',
        };
    }
    return form.mitra_routes[key];
};

const configuredMitraCount = computed(() => {
    return Object.values(form.mitra_routes || {}).filter(
        (r) => r && r.enabled && (String(r.wa_targets_raw || '').trim() !== '' || r.use_owner_phone)
    ).length;
});

const hydrateForm = (cfg, mitraList = null) => {
    form.enabled = Boolean(cfg.enabled);
    form.scope = cfg.scope || 'all';
    form.wa_enabled = Boolean(cfg.wa_enabled);
    form.wa_targets_raw = cfg.wa_targets_raw || '';
    form.tg_enabled = Boolean(cfg.tg_enabled);
    form.tg_bot_token = '';
    form.clear_tg_bot_token = false;
    form.tg_chat_ids_raw = cfg.tg_chat_ids_raw || '';
    form.confirm_seconds = Number(cfg.confirm_seconds ?? 60);
    form.reminder_minutes = Number(cfg.reminder_minutes ?? 0);
    form.send_recovery = cfg.send_recovery !== false;
    form.include_radius_only = Boolean(cfg.include_radius_only);
    form.notify_mitra_owner = Boolean(cfg.notify_mitra_owner);
    form.muted_nas_ids = Array.isArray(cfg.muted_nas_ids) ? cfg.muted_nas_ids.map(Number) : [];
    form.mitra_alerts_enabled = Boolean(cfg.mitra_alerts_enabled);
    form.mitra_send_recovery = cfg.mitra_send_recovery !== false;
    form.mitra_template_down = cfg.mitra_template_down || defaultMitraTemplates.value.down || '';
    form.mitra_template_recovery = cfg.mitra_template_recovery || defaultMitraTemplates.value.recovery || '';

    const incomingRoutes = cfg.mitra_routes && typeof cfg.mitra_routes === 'object' ? cfg.mitra_routes : {};
    const nextRoutes = {};
    const listToSeed = Array.isArray(mitraList) ? mitraList : mitras.value;
    for (const m of listToSeed) {
        const key = String(m.id);
        const saved = incomingRoutes[key] || {};
        nextRoutes[key] = {
            enabled: Boolean(saved.enabled),
            wa_targets_raw: saved.wa_targets_raw || '',
            use_owner_phone: Boolean(saved.use_owner_phone),
            tg_chat_ids_raw: saved.tg_chat_ids_raw || '',
        };
    }
    for (const [k, saved] of Object.entries(incomingRoutes)) {
        if (!nextRoutes[k] && saved && typeof saved === 'object') {
            nextRoutes[k] = {
                enabled: Boolean(saved.enabled),
                wa_targets_raw: saved.wa_targets_raw || '',
                use_owner_phone: Boolean(saved.use_owner_phone),
                tg_chat_ids_raw: saved.tg_chat_ids_raw || '',
            };
        }
    }
    form.mitra_routes = nextRoutes;

    tgTokenConfigured.value = Boolean(cfg.tg_bot_token_configured);
    tgTokenMasked.value = cfg.tg_bot_token_masked || '';
};

const loadSettings = async () => {
    isLoading.value = true;
    try {
        const { data } = await axios.get('/mitra-monitoring/alert-settings');
        mitras.value = data.mitras || [];
        if (data.default_mitra_templates) {
            defaultMitraTemplates.value = data.default_mitra_templates;
        }
        if (data.config) hydrateForm(data.config, mitras.value);
        waStatus.value = data.wa_status || { connected: false, status: 'offline' };
        routers.value = data.routers || [];
        logs.value = data.logs || [];
    } catch (err) {
        feedback.value = {
            type: 'error',
            text: err?.response?.data?.message || 'Gagal memuat pengaturan notifikasi NOC.',
        };
    } finally {
        isLoading.value = false;
    }
};

const saveSettings = async () => {
    isSaving.value = true;
    feedback.value = null;
    try {
        const { data } = await axios.post('/mitra-monitoring/alert-settings', { ...form });
        if (data.config) {
            hydrateForm(data.config);
            emit('updated', {
                enabled: Boolean(data.config.enabled),
                wa_enabled: Boolean(data.config.wa_enabled),
                tg_enabled: Boolean(data.config.tg_enabled),
                mitra_alerts_enabled: Boolean(data.config.mitra_alerts_enabled),
            });
        }
        feedback.value = {
            type: 'success',
            text: data.message || 'Pengaturan berhasil disimpan.',
        };
    } catch (err) {
        feedback.value = {
            type: 'error',
            text: err?.response?.data?.message || 'Gagal menyimpan pengaturan notifikasi NOC.',
        };
    } finally {
        isSaving.value = false;
    }
};

const onPickMitraWaGroup = (companyId, event) => {
    const val = event?.target?.value;
    if (!val) return;
    const route = getMitraRoute(companyId);
    const existing = String(route.wa_targets_raw || '')
        .split(/[\r\n,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);
    if (!existing.includes(val)) {
        existing.push(val);
        route.wa_targets_raw = existing.join('\n');
    }
    route.enabled = true;
    event.target.value = '';
};

const resetMitraTemplates = () => {
    if (defaultMitraTemplates.value.down) {
        form.mitra_template_down = defaultMitraTemplates.value.down;
    }
    if (defaultMitraTemplates.value.recovery) {
        form.mitra_template_recovery = defaultMitraTemplates.value.recovery;
    }
};

const sendTestMitra = async (companyId, eventType = 'down') => {
    testingMitraId.value = companyId;
    feedback.value = null;
    try {
        const route = getMitraRoute(companyId);
        const { data } = await axios.post('/mitra-monitoring/alert-test-mitra', {
            company_id: companyId,
            event_type: eventType,
            wa_targets_raw: route.wa_targets_raw,
            use_owner_phone: route.use_owner_phone,
            tg_chat_ids_raw: route.tg_chat_ids_raw,
            mitra_template_down: form.mitra_template_down,
            mitra_template_recovery: form.mitra_template_recovery,
        });
        if (Array.isArray(data.logs)) logs.value = data.logs;
        feedback.value = {
            type: data.success ? 'success' : 'error',
            text: data.success
                ? 'Pesan uji coba resmi NOC berhasil dikirim ke Grup WA Mitra!'
                : 'Pengiriman uji coba ke Grup WA Mitra gagal. Periksa detail:',
            details: data.deliveries || [],
        };
    } catch (err) {
        feedback.value = {
            type: 'error',
            text: err?.response?.data?.message || 'Gagal mengirim pesan uji coba ke Grup WA Mitra.',
        };
    } finally {
        testingMitraId.value = null;
    }
};

const sendTest = async (channel) => {
    testingChannel.value = channel;
    feedback.value = null;
    try {
        const { data } = await axios.post('/mitra-monitoring/alert-test', {
            channel,
            wa_targets_raw: form.wa_targets_raw,
            tg_bot_token: form.tg_bot_token || undefined,
            tg_chat_ids_raw: form.tg_chat_ids_raw,
        });
        if (Array.isArray(data.logs)) logs.value = data.logs;
        feedback.value = {
            type: data.success ? 'success' : 'error',
            text: data.success
                ? 'Pesan uji coba berhasil dikirim!'
                : 'Pengiriman uji coba gagal. Periksa detail di bawah:',
            details: data.deliveries || [],
        };
    } catch (err) {
        feedback.value = {
            type: 'error',
            text: err?.response?.data?.message || 'Gagal menjalankan tes pengiriman notifikasi.',
        };
    } finally {
        testingChannel.value = null;
    }
};

const loadWaGroups = async () => {
    isLoadingWaGroups.value = true;
    feedback.value = null;
    try {
        const { data } = await axios.get('/mitra-monitoring/alert-wa-groups');
        if (data.success) {
            waGroups.value = data.groups || [];
            if (waGroups.value.length === 0) {
                feedback.value = { type: 'error', text: 'Akun WhatsApp Gateway belum tergabung di grup mana pun.' };
            }
        } else {
            feedback.value = { type: 'error', text: data.message || 'Gagal mengambil daftar grup WA.' };
        }
    } catch (err) {
        feedback.value = { type: 'error', text: err?.response?.data?.message || 'Gagal menghubungi WA Gateway.' };
    } finally {
        isLoadingWaGroups.value = false;
    }
};

const discoverTgChats = async () => {
    isDiscoveringTg.value = true;
    feedback.value = null;
    try {
        const { data } = await axios.post('/mitra-monitoring/alert-tg-discover', {
            tg_bot_token: form.tg_bot_token || '',
        });
        tgBotInfo.value = data.bot || null;
        tgDiscoveredChats.value = data.chats || [];
        if (data.warning) {
            feedback.value = { type: 'error', text: `Bot @${data.bot?.username || 'OK'} terhubung, namun: ${data.warning}` };
        } else if (tgDiscoveredChats.value.length === 0) {
            feedback.value = {
                type: 'success',
                text: `Bot @${data.bot?.username || 'Telegram'} valid! Kirim pesan "/start" ke bot atau tambahkan bot ke grup lalu kirim 1 pesan, kemudian klik tombol ini lagi agar Chat ID muncul otomatis.`,
            };
        } else {
            feedback.value = {
                type: 'success',
                text: `Bot @${data.bot?.username || 'Telegram'} terhubung! Ditemukan ${tgDiscoveredChats.value.length} chat/grup.`,
            };
        }
    } catch (err) {
        feedback.value = {
            type: 'error',
            text: err?.response?.data?.message || 'Gagal memverifikasi Bot Telegram.',
        };
    } finally {
        isDiscoveringTg.value = false;
    }
};

const appendTarget = (kind, value) => {
    const key = kind === 'wa' ? 'wa_targets_raw' : 'tg_chat_ids_raw';
    const existing = String(form[key] || '')
        .split(/[\r\n,;]+/)
        .map((s) => s.trim())
        .filter(Boolean);
    if (!existing.includes(value)) {
        existing.push(value);
        form[key] = existing.join('\n');
    }
};

const clearTgToken = () => {
    form.tg_bot_token = '';
    form.clear_tg_bot_token = true;
    tgTokenConfigured.value = false;
    tgTokenMasked.value = '';
    tgBotInfo.value = null;
};

watch(
    () => props.open,
    (val) => {
        if (val) {
            feedback.value = null;
            loadSettings();
        }
    }
);
</script>
