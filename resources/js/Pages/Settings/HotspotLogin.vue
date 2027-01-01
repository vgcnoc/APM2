<template>
    <AppLayout title="Template Login Hotspot MikroTik" subtitle="Desain login Voucher & Member berdiri sendiri (standalone) lengkap dengan Banner Iklan Berjalan">
        <div class="space-y-5 max-w-7xl mx-auto">
            <!-- Executive Hero Bar -->
            <div class="relative overflow-hidden rounded-2xl bg-gradient-to-r from-slate-950 via-slate-900 to-slate-950 text-white p-5 sm:p-6 border border-slate-800 shadow-lg">
                <div class="pointer-events-none absolute -top-20 -right-16 w-72 h-72 rounded-full bg-emerald-500/20 blur-3xl"></div>
                <div class="relative flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-1.5">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-emerald-300 text-[10px] font-bold uppercase tracking-wider">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                                Standalone &bull; Tanpa Beli Online
                            </span>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-sky-500/15 border border-sky-400/30 text-sky-300 text-[10px] font-bold">
                                Banner Slide Live Auto-Sync
                            </span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">
                            Template Login Page Hotspot MikroTik
                        </h1>
                        <p class="text-xs sm:text-sm text-slate-300 mt-1 max-w-2xl">
                            Khusus login <strong>Kode Voucher &amp; Member</strong> yang berdiri sendiri tanpa fitur beli voucher online, lengkap dengan <strong>Banner Iklan Produk Berjalan (Slide)</strong> yang gambarnya bisa diganti kapan saja di sini.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a
                            :href="downloadLoginUrl"
                            class="px-3.5 py-2.5 rounded-xl bg-white/10 hover:bg-white/15 border border-white/15 text-white text-xs font-bold transition-colors"
                        >
                            Unduh login.html
                        </a>
                        <a
                            :href="downloadZipUrl"
                            class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 text-xs font-extrabold shadow-md transition-colors inline-flex items-center gap-2"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            <span>Download Paket ZIP MikroTik</span>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Main Grid: Left Configuration & Banner Manager, Right Live Preview -->
            <div class="grid grid-cols-1 xl:grid-cols-12 gap-5 items-start">
                <!-- Left Column (7 cols): Template Selector + Banner Slide Manager + Walled Garden -->
                <div class="xl:col-span-7 space-y-5">
                    <!-- Card 1: Pilih Desain & Pengaturan Slide -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-4">
                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">1. Pilih Desain Template (5 Pilihan)</h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Semua desain mendukung Voucher (huruf besar/kecil), Member, logo offline, &amp; Banner Slide.</p>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                            <label
                                v-for="tpl in templates"
                                :key="tpl.id"
                                class="cursor-pointer rounded-xl border p-2.5 transition-all bg-white dark:bg-slate-800/80"
                                :class="settingsForm.hotspot_login_template === tpl.id
                                    ? 'border-slate-900 dark:border-emerald-400 ring-2 ring-slate-900/15 dark:ring-emerald-400/25 shadow-sm'
                                    : 'border-slate-200 dark:border-slate-700 hover:border-slate-300'"
                            >
                                <input type="radio" name="hotspot_login_template" :value="tpl.id" v-model="settingsForm.hotspot_login_template" class="sr-only">
                                <div class="h-14 rounded-lg p-2 flex flex-col justify-between mb-2 border" :style="{ background: tpl.previewBg, borderColor: tpl.previewBorder }">
                                    <div class="h-4 rounded flex items-center px-1.5" :style="{ background: tpl.previewHero }">
                                        <span class="w-2 h-2 rounded-full mr-1" :style="{ background: tpl.previewAccent }"></span>
                                        <span class="h-1.5 w-10 rounded" :style="{ background: tpl.previewTitleBar }"></span>
                                    </div>
                                    <div class="grid grid-cols-2 gap-1">
                                        <div class="h-2.5 rounded" :style="{ background: tpl.previewBtn1 }"></div>
                                        <div class="h-2.5 rounded" :style="{ background: tpl.previewBtn2 }"></div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-extrabold text-slate-900 dark:text-white">{{ tpl.name }}</span>
                                    <span class="text-[9px] font-bold px-1.5 py-0.5 rounded-full" :class="tpl.badgeClass">{{ tpl.badge }}</span>
                                </div>
                                <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug">{{ tpl.desc }}</p>
                            </label>
                        </div>

                        <!-- Banner Slide Behavior Controls -->
                        <div class="pt-3 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex flex-wrap items-center gap-4">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input
                                        type="checkbox"
                                        v-model="settingsForm.banner_enabled"
                                        class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500 w-4 h-4"
                                    >
                                    <span class="text-xs font-bold text-slate-700 dark:text-slate-200">Aktifkan Banner Slide Iklan</span>
                                </label>
                                <div class="inline-flex items-center gap-2">
                                    <label for="banner-interval" class="text-xs font-semibold text-slate-500 dark:text-slate-400">Durasi Slide:</label>
                                    <input
                                        id="banner-interval"
                                        type="number"
                                        min="2"
                                        max="15"
                                        v-model.number="settingsForm.banner_interval"
                                        class="w-16 rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs font-bold text-center py-1"
                                    >
                                    <span class="text-xs text-slate-500">detik</span>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="saveSettings"
                                :disabled="settingsForm.processing"
                                class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-emerald-600 dark:hover:bg-emerald-500 text-white text-xs font-bold shadow-sm disabled:opacity-50 transition-colors cursor-pointer"
                            >
                                {{ settingsForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                            </button>
                        </div>
                    </div>

                    <!-- Card 2: Manajemen Banner Iklan Produk Berjalan -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-4">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white flex items-center gap-2">
                                    <span>2. Ruang Banner Iklan Produk (Slide Berjalan)</span>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">
                                        {{ banners.length }} / {{ max_banners }}
                                    </span>
                                </h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    Upload, ganti gambar, atur urutan, atau nonaktifkan banner kapan saja. Otomatis tampil di halaman login MikroTik.
                                </p>
                            </div>
                        </div>

                        <!-- Keterangan Spesifikasi Ukuran Gambar Banner -->
                        <div class="p-3.5 rounded-xl bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/60 space-y-2">
                            <div class="flex items-center gap-2 text-xs font-extrabold text-sky-950 dark:text-sky-200">
                                <svg class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                </svg>
                                <span>Panduan Ukuran Gambar Banner Slide</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <div class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900/80 border border-sky-100 dark:border-sky-900/60">
                                    <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Ukuran Ideal</div>
                                    <div class="text-xs font-extrabold text-slate-900 dark:text-white font-mono">960 &times; 420 px</div>
                                    <div class="text-[9.5px] text-slate-500">atau 1280 &times; 560 px</div>
                                </div>
                                <div class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900/80 border border-sky-100 dark:border-sky-900/60">
                                    <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Rasio Layar</div>
                                    <div class="text-xs font-extrabold text-sky-700 dark:text-sky-300 font-mono">16 : 7</div>
                                    <div class="text-[9.5px] text-slate-500">Landscape melebar</div>
                                </div>
                                <div class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900/80 border border-sky-100 dark:border-sky-900/60">
                                    <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Format File</div>
                                    <div class="text-xs font-extrabold text-slate-900 dark:text-white">WebP / JPG / PNG</div>
                                    <div class="text-[9.5px] text-emerald-600 dark:text-emerald-400 font-semibold">WebP paling ringan</div>
                                </div>
                                <div class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-900/80 border border-sky-100 dark:border-sky-900/60">
                                    <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">Batas File</div>
                                    <div class="text-xs font-extrabold text-slate-900 dark:text-white">Maks. 2 MB</div>
                                    <div class="text-[9.5px] text-slate-500">Ideal &lt; 300 KB</div>
                                </div>
                            </div>
                            <p class="text-[10.5px] text-sky-900/80 dark:text-sky-300/90 leading-relaxed">
                                <strong>Tips Area Aman:</strong> Tempatkan tulisan/produk utama di area tengah gambar. Hindari teks penting di pojok kiri atas (badge <em>Promo</em>), pojok kanan atas (titik slide), dan sisi paling bawah bila mengisi <em>Teks Promo</em>.
                            </p>
                        </div>

                        <!-- Upload New Banner Form -->
                        <form
                            v-if="banners.length < max_banners"
                            @submit.prevent="uploadNewBanner"
                            class="p-3.5 rounded-xl bg-slate-50 dark:bg-slate-800/60 border border-dashed border-slate-300 dark:border-slate-700 grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end"
                        >
                            <div class="sm:col-span-5">
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Gambar Banner Baru *</label>
                                <input
                                    ref="uploadFileInput"
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,image/gif"
                                    @change="onNewFileChange"
                                    required
                                    class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-900 file:text-white hover:file:bg-slate-700 cursor-pointer"
                                >
                            </div>
                            <div class="sm:col-span-4">
                                <label class="block text-[10.5px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 mb-1">Teks Promo (Opsional)</label>
                                <input
                                    type="text"
                                    v-model="uploadForm.title"
                                    maxlength="80"
                                    placeholder="Mis. Promo Pasang WiFi 20 Mbps!"
                                    class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-900 text-xs py-2"
                                >
                            </div>
                            <div class="sm:col-span-3">
                                <button
                                    type="submit"
                                    :disabled="uploadForm.processing || !uploadForm.image"
                                    class="w-full py-2 px-3 rounded-lg bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-extrabold transition-colors cursor-pointer"
                                >
                                    {{ uploadForm.processing ? 'Mengunggah...' : '+ Tambah Banner' }}
                                </button>
                            </div>
                            <p v-if="uploadForm.errors.image" class="sm:col-span-12 text-xs text-rose-600 font-semibold">{{ uploadForm.errors.image }}</p>
                        </form>

                        <!-- Banner List -->
                        <div v-if="banners.length" class="space-y-2.5">
                            <div
                                v-for="(banner, index) in banners"
                                :key="banner.id"
                                class="p-3 rounded-xl border transition-all flex flex-col sm:flex-row sm:items-center gap-3"
                                :class="banner.is_active
                                    ? 'bg-white dark:bg-slate-800/80 border-slate-200 dark:border-slate-700'
                                    : 'bg-slate-50 dark:bg-slate-900/60 border-slate-200/70 dark:border-slate-800 opacity-70'"
                            >
                                <!-- Preview Thumbnail -->
                                <div class="w-full sm:w-36 h-20 rounded-lg overflow-hidden bg-slate-900 border border-slate-200 dark:border-slate-700 shrink-0 relative">
                                    <img :src="banner.url" :alt="banner.title || 'Banner'" class="w-full h-full object-cover" />
                                    <span class="absolute top-1 left-1 px-1.5 py-0.5 rounded bg-slate-950/75 text-white text-[9px] font-bold">
                                        #{{ index + 1 }}
                                    </span>
                                </div>

                                <!-- Info & Quick Caption Edit -->
                                <div class="flex-1 min-w-0 space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span
                                            class="px-2 py-0.5 rounded-full text-[9.5px] font-bold"
                                            :class="banner.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                                        >
                                            {{ banner.is_active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                        <span class="text-xs font-bold text-slate-800 dark:text-slate-100 truncate">
                                            {{ banner.title || 'Tanpa teks caption (gambar penuh)' }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 pt-1">
                                        <button
                                            type="button"
                                            @click="triggerReplaceBanner(banner)"
                                            class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 dark:bg-sky-900/40 text-sky-700 dark:text-sky-300 text-[11px] font-bold cursor-pointer transition-colors"
                                        >
                                            Ganti Gambar / Teks
                                        </button>
                                        <button
                                            type="button"
                                            @click="toggleBanner(banner)"
                                            class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-bold cursor-pointer transition-colors"
                                        >
                                            {{ banner.is_active ? 'Sembunyikan' : 'Tampilkan' }}
                                        </button>
                                        <button
                                            v-if="index > 0"
                                            type="button"
                                            @click="moveBanner(index, -1)"
                                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-bold cursor-pointer"
                                            title="Pindah ke atas"
                                        >
                                            &uarr;
                                        </button>
                                        <button
                                            v-if="index < banners.length - 1"
                                            type="button"
                                            @click="moveBanner(index, 1)"
                                            class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[11px] font-bold cursor-pointer"
                                            title="Pindah ke bawah"
                                        >
                                            &darr;
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteBanner(banner)"
                                            class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 dark:bg-rose-900/30 text-rose-700 dark:text-rose-300 text-[11px] font-bold cursor-pointer transition-colors"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-else class="p-6 text-center rounded-xl bg-slate-50 dark:bg-slate-800/40 border border-slate-200 dark:border-slate-800">
                            <div class="text-xs font-bold text-slate-700 dark:text-slate-200">Belum ada gambar banner iklan yang diunggah</div>
                            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                Upload 1 atau lebih gambar banner promo di atas. Ruang slide akan otomatis aktif dan berjalan di halaman login Hotspot MikroTik.
                            </p>
                        </div>
                    </div>

                    <!-- Card 3: Panduan Pemasangan & Live Auto-Sync MikroTik -->
                    <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm p-5 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-extrabold text-slate-900 dark:text-white">3. Cara Pasang &amp; Auto-Update Banner di MikroTik</h2>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">Pasang 1 baris Walled Garden ini agar setiap pergantian banner di sini langsung tampil otomatis di MikroTik tanpa upload ulang ZIP.</p>
                            </div>
                            <button
                                type="button"
                                @click="copyWalledGarden"
                                class="px-3 py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-900/40 text-emerald-700 dark:text-emerald-300 text-xs font-bold cursor-pointer shrink-0"
                            >
                                {{ copied ? 'Tersalin!' : 'Salin Script' }}
                            </button>
                        </div>
                        <ol class="text-xs text-slate-600 dark:text-slate-300 space-y-1 list-decimal list-inside leading-relaxed">
                            <li>Unduh <strong>Paket ZIP MikroTik</strong>, ekstrak hingga muncul folder <span class="font-mono font-bold">hotspot/</span>.</li>
                            <li>Buka <strong>Winbox &rarr; Files</strong>, drag &amp; drop folder <span class="font-mono font-bold">hotspot/</span> (logo &amp; banner cadangan offline sudah ikut di dalamnya).</li>
                            <li>Di <strong>IP &rarr; Hotspot &rarr; Server Profiles &rarr; tab Login</strong>, centang <strong>HTTP CHAP</strong> (dan <strong>Use RADIUS</strong> di tab RADIUS).</li>
                            <li>Tempel 1 perintah berikut di <strong>New Terminal</strong> MikroTik untuk mengaktifkan ganti banner otomatis secara realtime:</li>
                        </ol>
                        <pre class="text-[11px] font-mono bg-slate-950 text-emerald-300 p-3 rounded-xl overflow-x-auto select-all">{{ walledGardenScript }}</pre>
                    </div>
                </div>

                <!-- Right Column (5 cols): Sticky Live Interactive Preview -->
                <div class="xl:col-span-5 xl:sticky xl:top-20 bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm overflow-hidden flex flex-col">
                    <div class="px-4 py-3 border-b border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70 dark:bg-slate-900">
                        <div class="flex items-center gap-1 bg-slate-200/70 dark:bg-slate-800 p-1 rounded-lg">
                            <button
                                v-for="pg in previewPages"
                                :key="pg.id"
                                type="button"
                                @click="activePage = pg.id"
                                class="px-2 py-1 rounded-md text-[11px] font-bold transition-all cursor-pointer"
                                :class="activePage === pg.id
                                    ? 'bg-slate-900 dark:bg-emerald-600 text-white shadow-sm'
                                    : 'text-slate-600 dark:text-slate-300 hover:text-slate-900'"
                            >
                                {{ pg.label }}
                            </button>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <div class="flex items-center gap-1 bg-slate-200/70 dark:bg-slate-800 p-1 rounded-lg">
                                <button
                                    type="button"
                                    @click="viewport = 'mobile'"
                                    class="px-2 py-1 rounded-md text-[11px] font-bold cursor-pointer"
                                    :class="viewport === 'mobile' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'"
                                >
                                    HP
                                </button>
                                <button
                                    type="button"
                                    @click="viewport = 'desktop'"
                                    class="px-2 py-1 rounded-md text-[11px] font-bold cursor-pointer"
                                    :class="viewport === 'desktop' ? 'bg-white dark:bg-slate-700 text-slate-900 dark:text-white shadow-sm' : 'text-slate-500'"
                                >
                                    Full
                                </button>
                            </div>
                            <a
                                :href="previewUrl"
                                target="_blank"
                                rel="noopener"
                                class="px-2.5 py-1.5 rounded-lg bg-slate-900 text-white text-[11px] font-bold hover:bg-slate-800"
                                title="Buka pratinjau di tab baru"
                            >
                                &nearr;
                            </a>
                        </div>
                    </div>

                    <div class="p-3 sm:p-4 bg-slate-200/60 dark:bg-slate-950 flex justify-center">
                        <div
                            class="bg-white rounded-2xl shadow-lg border border-slate-300/80 dark:border-slate-700 overflow-hidden transition-all duration-200"
                            :class="viewport === 'mobile' ? 'w-[385px] max-w-full' : 'w-full'"
                        >
                            <iframe
                                :key="previewUrl"
                                :src="previewUrl"
                                class="w-full h-[640px] border-0"
                                title="Pratinjau Live Login Page Hotspot MikroTik"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Ganti Gambar / Teks Banner -->
        <Teleport to="body">
            <div
                v-if="editingBanner"
                class="fixed inset-0 z-[9999] flex items-center justify-center p-4 bg-slate-950/70 backdrop-blur-sm"
                @click.self="editingBanner = null"
            >
                <div class="w-full max-w-md rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 shadow-2xl p-5 space-y-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-sm font-extrabold text-slate-900 dark:text-white">Ganti Gambar / Teks Banner</h3>
                        <button type="button" @click="editingBanner = null" class="text-slate-400 hover:text-slate-700 cursor-pointer">&times;</button>
                    </div>
                    <div class="w-full h-36 rounded-xl overflow-hidden bg-slate-900 border border-slate-200 dark:border-slate-700">
                        <img :src="replacePreviewUrl || editingBanner.url" class="w-full h-full object-cover" alt="Preview banner" />
                    </div>
                    <form @submit.prevent="submitReplaceBanner" class="space-y-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Upload Gambar Pengganti (opsional)</label>
                            <input
                                type="file"
                                accept="image/jpeg,image/png,image/webp,image/gif"
                                @change="onReplaceFileChange"
                                class="block w-full text-xs text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-900 file:text-white cursor-pointer"
                            >
                            <p class="text-[10px] text-slate-500 dark:text-slate-400 mt-1">
                                Ukuran ideal: <strong class="font-mono text-slate-700 dark:text-slate-200">960 &times; 420 px</strong> (rasio <strong>16:7</strong>, atau 1280 &times; 560 px) &bull; WebP/JPG/PNG maks. 2 MB (disarankan &lt; 300 KB).
                            </p>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-1">Teks Promo (opsional)</label>
                            <input
                                type="text"
                                v-model="replaceForm.title"
                                maxlength="80"
                                placeholder="Kosongkan jika ingin gambar penuh tanpa teks"
                                class="w-full rounded-lg border-slate-300 dark:border-slate-700 dark:bg-slate-800 text-xs py-2"
                            >
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="editingBanner = null" class="px-3.5 py-2 rounded-lg bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-xs font-bold cursor-pointer">
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="replaceForm.processing"
                                class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold disabled:opacity-50 cursor-pointer"
                            >
                                {{ replaceForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>
    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    hotspot_login_template: { type: String, default: 'luminous_obsidian' },
    banner_enabled: { type: Boolean, default: true },
    banner_interval: { type: Number, default: 4 },
    banners: { type: Array, default: () => [] },
    max_banners: { type: Number, default: 8 },
    company_id: { type: Number, default: 1 },
});

const settingsForm = useForm({
    hotspot_login_template: props.hotspot_login_template || 'luminous_obsidian',
    banner_enabled: props.banner_enabled !== false,
    banner_interval: props.banner_interval || 4,
});

watch(() => props.hotspot_login_template, (v) => { if (v) settingsForm.hotspot_login_template = v; });
watch(() => props.banner_enabled, (v) => { settingsForm.banner_enabled = v !== false; });
watch(() => props.banner_interval, (v) => { if (v) settingsForm.banner_interval = v; });

const previewRevision = ref(Date.now());
const activePage = ref('login');
const viewport = ref('mobile');
const copied = ref(false);

const previewPages = [
    { id: 'login', label: 'Login' },
    { id: 'status', label: 'Status' },
    { id: 'alogin', label: 'Terhubung' },
    { id: 'logout', label: 'Logout' },
    { id: 'error', label: 'Error' },
];

const templates = [
    {
        id: 'luminous_obsidian',
        name: 'Luminous Obsidian',
        badge: 'Unggulan',
        badgeClass: 'bg-emerald-100 text-emerald-800',
        desc: 'Dual-surface Pearl White & Obsidian senada portal utama, segar & presisi.',
        previewBg: '#eef3f9',
        previewBorder: '#cbd5e1',
        previewHero: 'linear-gradient(145deg,#0d1626,#070b14)',
        previewAccent: '#34d399',
        previewTitleBar: '#ffffff',
        previewBtn1: '#0f172a',
        previewBtn2: '#059669',
    },
    {
        id: 'carbon_gold',
        name: 'Carbon Gold',
        badge: 'Eksekutif',
        badgeClass: 'bg-amber-100 text-amber-800',
        desc: 'Hitam matte karbon mewah beraksen garis emas sampanye yang berkelas.',
        previewBg: '#09090b',
        previewBorder: '#3f3524',
        previewHero: 'linear-gradient(145deg,#18181c,#0c0c0f)',
        previewAccent: '#e5b869',
        previewTitleBar: '#fef0c7',
        previewBtn1: 'linear-gradient(135deg,#e5b869,#c69138)',
        previewBtn2: '#27272a',
    },
    {
        id: 'nordic_slate',
        name: 'Nordic Glass',
        badge: 'Minimalis',
        badgeClass: 'bg-sky-100 text-sky-800',
        desc: 'Gaya Swiss minimalis alabaster terang beraksen cobalt & kapsul logo tajam.',
        previewBg: '#f1f4f8',
        previewBorder: '#cbd5e1',
        previewHero: '#ffffff',
        previewAccent: '#0284c7',
        previewTitleBar: '#0f172a',
        previewBtn1: '#0284c7',
        previewBtn2: '#e2e8f0',
    },
    {
        id: 'jade_monolith',
        name: 'Jade Monolith',
        badge: 'Modern',
        badgeClass: 'bg-teal-100 text-teal-800',
        desc: 'Pine slate gelap futuristik dengan fiber-grid halus & aksen jade bercahaya.',
        previewBg: '#041210',
        previewBorder: '#134e4a',
        previewHero: 'linear-gradient(145deg,#07221d,#041512)',
        previewAccent: '#34d399',
        previewTitleBar: '#ecfdf5',
        previewBtn1: 'linear-gradient(135deg,#10b981,#06b6d4)',
        previewBtn2: '#0b2a25',
    },
    {
        id: 'titanium_noir',
        name: 'Titanium Pass',
        badge: 'Premium',
        badgeClass: 'bg-indigo-100 text-indigo-800',
        desc: 'Gaya Executive Pass berkepala Brushed Titanium & badan Ivory Pearl beraksen indigo.',
        previewBg: '#e8eaef',
        previewBorder: '#94a3b8',
        previewHero: 'linear-gradient(145deg,#1f222a,#14161b)',
        previewAccent: '#818cf8',
        previewTitleBar: '#ffffff',
        previewBtn1: '#4f46e5',
        previewBtn2: '#181a20',
    },
];

const previewUrl = computed(() =>
    `/settings/hotspot-template/preview?template=${encodeURIComponent(settingsForm.hotspot_login_template)}&page=${encodeURIComponent(activePage.value)}&v=${previewRevision.value}`
);
const downloadZipUrl = computed(() =>
    `/settings/hotspot-template/download?template=${encodeURIComponent(settingsForm.hotspot_login_template)}`
);
const downloadLoginUrl = computed(() =>
    `/settings/hotspot-template/download?file=login&template=${encodeURIComponent(settingsForm.hotspot_login_template)}`
);

const portalHost = typeof window !== 'undefined' ? window.location.hostname : 'vizbill.viruzs.net';
const walledGardenScript = `/ip hotspot walled-garden\nadd dst-host=${portalHost} comment="Banner Iklan Hotspot"`;

const saveSettings = () => {
    settingsForm.post('/settings/hotspot-login/settings', {
        preserveScroll: true,
        onSuccess: () => {
            previewRevision.value = Date.now();
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Pengaturan template tersimpan!', showConfirmButton: false, timer: 2000 });
        },
    });
};

// Upload Banner Baru
const uploadFileInput = ref(null);
const uploadForm = useForm({ image: null, title: '' });

const onNewFileChange = (e) => {
    uploadForm.image = e.target.files?.[0] || null;
};

const uploadNewBanner = () => {
    if (!uploadForm.image) return;
    uploadForm.post('/settings/hotspot-login/banners', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            uploadForm.reset();
            if (uploadFileInput.value) uploadFileInput.value.value = '';
            previewRevision.value = Date.now();
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Banner iklan ditambahkan!', showConfirmButton: false, timer: 2200 });
        },
    });
};

// Replace Banner
const editingBanner = ref(null);
const replacePreviewUrl = ref(null);
const replaceForm = useForm({ image: null, title: '' });

const triggerReplaceBanner = (banner) => {
    editingBanner.value = banner;
    replacePreviewUrl.value = null;
    replaceForm.image = null;
    replaceForm.title = banner.title || '';
};

const onReplaceFileChange = (e) => {
    const file = e.target.files?.[0] || null;
    replaceForm.image = file;
    if (file) {
        replacePreviewUrl.value = URL.createObjectURL(file);
    }
};

const submitReplaceBanner = () => {
    if (!editingBanner.value) return;
    replaceForm.post(`/settings/hotspot-login/banners/${encodeURIComponent(editingBanner.value.id)}/replace`, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            editingBanner.value = null;
            replacePreviewUrl.value = null;
            replaceForm.reset();
            previewRevision.value = Date.now();
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Banner diperbarui!', showConfirmButton: false, timer: 2000 });
        },
    });
};

const toggleBanner = (banner) => {
    router.post(`/settings/hotspot-login/banners/${encodeURIComponent(banner.id)}/toggle`, {}, {
        preserveScroll: true,
        onSuccess: () => { previewRevision.value = Date.now(); },
    });
};

const moveBanner = (index, delta) => {
    const ids = props.banners.map((b) => b.id);
    const target = index + delta;
    if (target < 0 || target >= ids.length) return;
    [ids[index], ids[target]] = [ids[target], ids[index]];
    router.post('/settings/hotspot-login/banners/reorder', { order: ids }, {
        preserveScroll: true,
        onSuccess: () => { previewRevision.value = Date.now(); },
    });
};

const deleteBanner = (banner) => {
    Swal.fire({
        title: 'Hapus Banner Iklan?',
        text: 'Gambar banner akan dihapus dari server dan langsung hilang dari halaman login MikroTik.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal',
    }).then((res) => {
        if (res.isConfirmed) {
            router.post(`/settings/hotspot-login/banners/${encodeURIComponent(banner.id)}/delete`, {}, {
                preserveScroll: true,
                onSuccess: () => {
                    previewRevision.value = Date.now();
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Banner dihapus!', showConfirmButton: false, timer: 2000 });
                },
            });
        }
    });
};

const copyWalledGarden = async () => {
    try {
        await navigator.clipboard.writeText(walledGardenScript);
        copied.value = true;
        setTimeout(() => { copied.value = false; }, 2000);
    } catch {
        Swal.fire({ icon: 'info', title: 'Salin Manual', text: walledGardenScript });
    }
};
</script>
