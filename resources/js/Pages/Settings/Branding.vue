<template>
    <AppLayout title="Branding & Tampilan" subtitle="Pengaturan galeri tema tampilan aplikasi, identitas, dan informasi kontak perusahaan">
        <div class="max-w-[1600px] w-full mx-auto space-y-6 font-sans">
            <!-- Success message -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800/70 text-emerald-800 dark:text-emerald-200 px-4 py-3 rounded-2xl text-xs font-bold flex items-center gap-2">
                <span>✅</span>
                <span>{{ $page.props.flash.success }}</span>
            </div>

            <!-- ══ GALERI TEMA TAMPILAN APLIKASI (12 TEMA PREMIUM) ══ -->
            <section
                class="rounded-3xl border shadow-sm overflow-hidden transition-colors"
                :style="{
                    backgroundColor: 'var(--ws-surface)',
                    borderColor: 'var(--ws-border)',
                }"
            >
                <!-- Header Galeri Tema -->
                <div
                    class="p-5 sm:p-6 border-b flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4"
                    :style="{
                        borderColor: 'var(--ws-border)',
                        backgroundColor: 'var(--ws-subtle)',
                    }"
                >
                    <div class="space-y-1">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <span class="text-lg leading-none select-none">🎨</span>
                            <h3 class="text-base sm:text-lg font-extrabold tracking-tight" :style="{ color: 'var(--ws-heading)' }">
                                Galeri Tema Tampilan Aplikasi ({{ themes.length }} Tema Premium)
                            </h3>
                            <span
                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                                :style="{
                                    backgroundColor: 'var(--ws-accent-soft)',
                                    color: 'var(--ws-accent-text)',
                                }"
                            >
                                Aktif: {{ activeTheme.name }}
                            </span>
                        </div>
                        <p class="text-xs leading-relaxed" :style="{ color: 'var(--ws-muted)' }">
                            {{ darkThemesCount }} Mode Gelap + {{ lightThemesCount }} Mode Terang — klik kartu untuk pratinjau instan, lalu tetapkan sebagai default perusahaan &amp; portal.
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                        <button
                            v-if="activeThemeId !== savedDefaultTheme"
                            type="button"
                            @click="revertPreviewToDefault"
                            :disabled="isSavingTheme"
                            class="px-3.5 py-2.5 rounded-xl text-xs font-bold border transition-all cursor-pointer disabled:opacity-50"
                            :style="{
                                backgroundColor: 'var(--ws-surface)',
                                borderColor: 'var(--ws-border)',
                                color: 'var(--ws-text)',
                            }"
                        >
                            Kembali ke Default
                        </button>

                        <button
                            type="button"
                            @click="saveCompanyDefaultTheme"
                            :disabled="isSavingTheme || activeThemeId === savedDefaultTheme"
                            class="px-4 sm:px-5 py-2.5 rounded-xl text-xs font-extrabold transition-all flex items-center justify-center gap-2 shadow-md cursor-pointer disabled:cursor-default"
                            :style="activeThemeId === savedDefaultTheme
                                ? {
                                    backgroundColor: 'rgba(16, 185, 129, 0.14)',
                                    color: '#10b981',
                                    border: '1px solid rgba(16, 185, 129, 0.35)',
                                    boxShadow: 'none',
                                }
                                : {
                                    background: 'linear-gradient(135deg, var(--ws-accent) 0%, var(--ws-accent-2, var(--ws-accent)) 100%)',
                                    color: '#ffffff',
                                    boxShadow: '0 6px 20px -4px var(--ws-accent-glow)',
                                }"
                        >
                            <svg v-if="isSavingTheme" class="animate-spin h-4 w-4 text-current" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                            </svg>
                            <span v-else-if="activeThemeId === savedDefaultTheme">✓</span>
                            <span v-else>★</span>
                            <span v-if="isSavingTheme">Menyimpan Tema Default...</span>
                            <span v-else-if="activeThemeId === savedDefaultTheme">Sudah Default Perusahaan</span>
                            <span v-else>Jadikan Tema Aktif Default Perusahaan</span>
                        </button>
                    </div>
                </div>

                <!-- Filter Mode Gelap / Terang -->
                <div class="px-5 sm:px-6 pt-4 flex items-center justify-between gap-3 flex-wrap">
                    <div class="inline-flex items-center gap-1.5 p-1 rounded-xl border" :style="{ backgroundColor: 'var(--ws-subtle)', borderColor: 'var(--ws-border)' }">
                        <button
                            v-for="tab in themeFilterTabs"
                            :key="tab.id"
                            type="button"
                            @click="themeFilter = tab.id"
                            class="px-3 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer"
                            :style="themeFilter === tab.id
                                ? {
                                    backgroundColor: 'var(--ws-accent)',
                                    color: '#ffffff',
                                }
                                : {
                                    backgroundColor: 'transparent',
                                    color: 'var(--ws-muted)',
                                }"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <div class="text-[11px] font-medium" :style="{ color: 'var(--ws-muted)' }">
                        Default Perusahaan Saat Ini:
                        <strong class="font-bold" :style="{ color: 'var(--ws-heading)' }">{{ savedDefaultThemeObj.name }}</strong>
                    </div>
                </div>

                <!-- Grid Kartu Tema -->
                <div class="p-5 sm:p-6 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
                    <button
                        v-for="theme in filteredThemes"
                        :key="theme.id"
                        type="button"
                        @click="previewThemeCard(theme.id)"
                        class="group relative rounded-2xl p-3.5 text-left transition-all duration-200 flex flex-col cursor-pointer focus:outline-none"
                        :style="{
                            backgroundColor: activeThemeId === theme.id ? 'var(--ws-raised)' : 'var(--ws-subtle)',
                            border: activeThemeId === theme.id
                                ? '2px solid var(--ws-accent)'
                                : '1.5px solid var(--ws-border)',
                            boxShadow: activeThemeId === theme.id
                                ? '0 0 0 3px var(--ws-accent-glow)'
                                : 'none',
                        }"
                    >
                        <!-- Mini Dashboard Wireframe Preview -->
                        <div
                            class="w-full h-[88px] rounded-xl p-2 flex gap-2 border overflow-hidden transition-transform duration-200 group-hover:scale-[1.015]"
                            :style="{
                                backgroundColor: theme.preview.canvas,
                                borderColor: theme.preview.border,
                            }"
                        >
                            <!-- Mini Sidebar -->
                            <div
                                class="w-[27%] rounded-lg p-1.5 flex flex-col gap-1.5 border"
                                :style="{
                                    backgroundColor: theme.preview.sidebar,
                                    borderColor: theme.preview.border,
                                }"
                            >
                                <span class="h-1.5 w-4/5 rounded-full" :style="{ backgroundColor: theme.preview.pill1 }"></span>
                                <span class="h-1.5 w-3/5 rounded-full opacity-75" :style="{ backgroundColor: theme.preview.pill2 }"></span>
                                <span class="h-1.5 w-2/3 rounded-full opacity-55" :style="{ backgroundColor: theme.preview.pill3 }"></span>
                            </div>

                            <!-- Mini Content Area -->
                            <div class="flex-1 flex flex-col gap-1.5 min-w-0">
                                <!-- Mini Topbar -->
                                <div
                                    class="h-4 rounded-md px-1.5 flex items-center justify-between border"
                                    :style="{
                                        backgroundColor: theme.preview.topbar,
                                        borderColor: theme.preview.border,
                                    }"
                                >
                                    <span class="h-1 w-8 rounded-full opacity-40" :style="{ backgroundColor: theme.preview.pill2 }"></span>
                                    <span class="h-1.5 w-3.5 rounded-full" :style="{ backgroundColor: theme.preview.accent }"></span>
                                </div>

                                <!-- Mini Two Cards -->
                                <div class="flex-1 grid grid-cols-2 gap-1.5">
                                    <div
                                        class="rounded-md border p-1.5 flex flex-col justify-between"
                                        :style="{
                                            backgroundColor: theme.preview.card,
                                            borderColor: theme.preview.border,
                                            borderTop: '2px solid ' + theme.preview.accent,
                                        }"
                                    >
                                        <span class="h-1 w-2/3 rounded-full opacity-50" :style="{ backgroundColor: theme.preview.pill2 }"></span>
                                        <span class="h-1.5 w-1/2 rounded-full opacity-80" :style="{ backgroundColor: theme.preview.accent }"></span>
                                    </div>
                                    <div
                                        class="rounded-md border p-1.5 flex flex-col justify-between"
                                        :style="{
                                            backgroundColor: theme.preview.card,
                                            borderColor: theme.preview.border,
                                            borderTop: '2px solid ' + theme.preview.accent2,
                                        }"
                                    >
                                        <span class="h-1 w-3/4 rounded-full opacity-50" :style="{ backgroundColor: theme.preview.pill2 }"></span>
                                        <span class="h-1.5 w-2/5 rounded-full opacity-80" :style="{ backgroundColor: theme.preview.accent2 }"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Theme Info -->
                        <div class="mt-3 flex items-center justify-between gap-2">
                            <span class="text-xs sm:text-[13px] font-extrabold truncate" :style="{ color: 'var(--ws-heading)' }">
                                {{ theme.name }}
                            </span>
                            <span
                                class="text-[10px] font-bold px-2 py-0.5 rounded-md shrink-0"
                                :style="theme.mode === 'dark'
                                    ? {
                                        backgroundColor: isDarkMode ? 'rgba(255, 255, 255, 0.11)' : 'rgba(24, 24, 27, 0.10)',
                                        color: isDarkMode ? '#f4f4f5' : '#18181b',
                                    }
                                    : {
                                        backgroundColor: 'rgba(245, 158, 11, 0.18)',
                                        color: isDarkMode ? '#fcd34d' : '#b45309',
                                    }"
                            >
                                {{ theme.modeLabel }}
                            </span>
                        </div>

                        <p class="mt-1 text-[11px] leading-snug line-clamp-2" :style="{ color: 'var(--ws-muted)' }">
                            {{ theme.description }}
                        </p>

                        <!-- Status Badges -->
                        <div class="mt-auto pt-2.5 flex items-center justify-between gap-2 min-h-[24px]">
                            <span
                                v-if="theme.id === savedDefaultTheme"
                                class="inline-flex items-center gap-1 text-[10px] font-extrabold text-emerald-600 dark:text-emerald-400"
                            >
                                <span>★</span>
                                <span>Default Perusahaan</span>
                            </span>
                            <span
                                v-else-if="theme.id === activeThemeId"
                                class="inline-flex items-center gap-1 text-[10px] font-extrabold"
                                :style="{ color: 'var(--ws-accent-text)' }"
                            >
                                <span>●</span>
                                <span>Pratinjau Aktif</span>
                            </span>
                            <span v-else class="text-[10px] font-medium opacity-0 group-hover:opacity-100 transition-opacity" :style="{ color: 'var(--ws-muted)' }">
                                Klik untuk pratinjau
                            </span>

                            <!-- Color Swatch Dots -->
                            <div class="flex items-center gap-1 shrink-0">
                                <span
                                    class="w-2.5 h-2.5 rounded-full border border-white/40"
                                    :style="{ backgroundColor: theme.preview.accent }"
                                ></span>
                                <span
                                    class="w-2.5 h-2.5 rounded-full border border-white/40"
                                    :style="{ backgroundColor: theme.preview.accent2 }"
                                ></span>
                            </div>
                        </div>
                    </button>
                </div>
            </section>
            
            <form @submit.prevent="submitForm" enctype="multipart/form-data">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Kolom 1: Profil & Logo Aplikasi -->
                    <div class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden flex flex-col">
                        <div class="p-6 border-b border-gray-100 bg-gray-50/50 flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-indigo-50 flex items-center justify-center text-indigo-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Logo &amp; Nama Aplikasi</h3>
                                <p class="text-xs text-gray-400 mt-0.5">Identitas utama aplikasi di sidebar dan menu.</p>
                            </div>
                        </div>
                        <div class="p-6 space-y-5 flex-1">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Nama Aplikasi <span class="text-red-500">*</span></label>
                                <input type="text" v-model="form.appName" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-semibold py-2.5 px-3 transition-all" placeholder="Contoh: VIZBILL" required />
                                <p class="text-[11px] text-gray-400 mt-1.5">Nama ini akan ditampilkan di sidebar jika logo belum diupload.</p>
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <label class="block text-xs font-bold text-gray-700">Preview Logo Aplikasi Saat Ini</label>
                                    <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded-md bg-indigo-50 text-indigo-700 border border-indigo-200/80">
                                        {{ form.appLogoScale }}% • {{ form.appLogoPosition === 'left' ? 'Kiri' : (form.appLogoPosition === 'right' ? 'Kanan' : 'Tengah') }}
                                    </span>
                                </div>
                                <div
                                    class="bg-gray-50/60 rounded-2xl p-6 flex items-center border-2 border-dashed border-gray-200 relative min-h-[160px] group transition-all hover:bg-gray-50 hover:border-indigo-300 overflow-hidden"
                                    :class="form.appLogoPosition === 'left' ? 'justify-start' : (form.appLogoPosition === 'right' ? 'justify-end' : 'justify-center')"
                                >
                                    <img
                                        v-if="appLogoPreview"
                                        :src="appLogoPreview"
                                        class="w-auto max-w-full object-contain drop-shadow-xs transition-all duration-200"
                                        :style="{ height: `${Math.round(52 * form.appLogoScale / 100)}px` }"
                                        @error="onAppImgError"
                                    />
                                    <div v-else class="w-full text-center text-gray-400">
                                        <svg class="w-12 h-12 mx-auto mb-2 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                                        <span class="text-xs font-bold block text-gray-600">Belum ada logo aplikasi</span>
                                        <span class="text-[11px] mt-0.5 block text-gray-400">Sistem menggunakan teks nama aplikasi</span>
                                    </div>
                                </div>
                            </div>

                            <!-- Kontrol Ukuran (Perbesar / Perkecil) & Posisi Logo -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-50/90 border border-slate-200/80">
                                <div>
                                    <div class="flex items-center justify-between mb-1.5">
                                        <label class="text-xs font-bold text-gray-700">Ukuran Logo</label>
                                        <button
                                            type="button"
                                            @click="form.appLogoScale = 100"
                                            class="text-[10.5px] font-bold text-indigo-600 hover:underline cursor-pointer"
                                        >
                                            Reset 100%
                                        </button>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button
                                            type="button"
                                            @click="adjustLogoScale(-10)"
                                            :disabled="form.appLogoScale <= 50"
                                            class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-indigo-50 border border-gray-200 text-xs font-black text-gray-700 disabled:opacity-40 cursor-pointer transition"
                                            title="Perkecil Logo (-10%)"
                                        >
                                            − Perkecil
                                        </button>
                                        <input
                                            type="range"
                                            min="50"
                                            max="200"
                                            step="5"
                                            v-model.number="form.appLogoScale"
                                            class="flex-1 accent-indigo-600 cursor-pointer"
                                            aria-label="Skala ukuran logo"
                                        />
                                        <button
                                            type="button"
                                            @click="adjustLogoScale(10)"
                                            :disabled="form.appLogoScale >= 200"
                                            class="px-2.5 py-1.5 rounded-xl bg-white hover:bg-indigo-50 border border-gray-200 text-xs font-black text-gray-700 disabled:opacity-40 cursor-pointer transition"
                                            title="Perbesar Logo (+10%)"
                                        >
                                            + Perbesar
                                        </button>
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Posisi Logo</label>
                                    <div class="grid grid-cols-3 gap-1.5">
                                        <button
                                            type="button"
                                            @click="form.appLogoPosition = 'left'"
                                            class="py-1.5 px-2 rounded-xl text-xs font-bold border transition cursor-pointer flex items-center justify-center gap-1"
                                            :class="form.appLogoPosition === 'left'
                                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                                : 'bg-white text-gray-700 border-gray-200 hover:bg-indigo-50'"
                                        >
                                            <span>Kiri</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="form.appLogoPosition = 'center'"
                                            class="py-1.5 px-2 rounded-xl text-xs font-bold border transition cursor-pointer flex items-center justify-center gap-1"
                                            :class="form.appLogoPosition === 'center'
                                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                                : 'bg-white text-gray-700 border-gray-200 hover:bg-indigo-50'"
                                        >
                                            <span>Tengah</span>
                                        </button>
                                        <button
                                            type="button"
                                            @click="form.appLogoPosition = 'right'"
                                            class="py-1.5 px-2 rounded-xl text-xs font-bold border transition cursor-pointer flex items-center justify-center gap-1"
                                            :class="form.appLogoPosition === 'right'
                                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs'
                                                : 'bg-white text-gray-700 border-gray-200 hover:bg-indigo-50'"
                                        >
                                            <span>Kanan</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Upload Logo Aplikasi Baru</label>
                                <input type="file" ref="appFileInput" @change="handleAppFileChange" accept="image/*" class="block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer transition-colors" />
                                <p class="text-[11px] text-gray-400 mt-1">Format: PNG transparan (Landscape disarankan). Maks. 2MB.</p>
                            </div>
                            
                            <div class="pt-1">
                                <button type="button" v-if="props.current_app_logo" @click="removeAppLogo" :disabled="isSubmitting" class="text-xs font-bold text-red-500 hover:text-red-700 transition-colors cursor-pointer">
                                    Hapus Logo Aplikasi
                                </button>
                            </div>
                            
                            <hr class="border-gray-100 my-2">
                            
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-2">Preview Favicon (Icon Tab)</label>
                                <div class="bg-gray-50/60 rounded-2xl p-4 flex items-center justify-center border-2 border-dashed border-gray-200 relative min-h-[90px] group transition-all hover:bg-gray-50 hover:border-indigo-300">
                                    <img v-if="appFaviconPreview" :src="appFaviconPreview" class="max-h-[40px] w-auto object-contain drop-shadow-xs transition-transform group-hover:scale-110" @error="onFaviconError" />
                                    <div v-else class="text-center text-gray-400">
                                        <svg class="w-7 h-7 mx-auto mb-1 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"></path></svg>
                                        <span class="text-[11px] font-bold block text-gray-500">Belum ada favicon khusus</span>
                                    </div>
                                </div>
                            </div>
                            
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Upload Favicon Baru</label>
                                <input type="file" ref="faviconInput" @change="handleFaviconChange" accept="image/png, image/x-icon, image/jpeg, image/gif, image/svg+xml" class="block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer transition-colors" />
                                <p class="text-[11px] text-gray-400 mt-1">Format: PNG, ICO, SVG. Disarankan rasio kotak (32x32 atau 64x64).</p>
                            </div>
                            
                            <div class="pt-1">
                                <button type="button" v-if="props.current_app_favicon" @click="removeFavicon" :disabled="isSubmitting" class="text-xs font-bold text-red-500 hover:text-red-700 transition-colors cursor-pointer">
                                    Hapus Favicon
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Kolom 2: Info Perusahaan & Logo Perusahaan -->
                    <div class="bg-white rounded-3xl shadow-sm border border-gray-100 overflow-hidden flex flex-col">
                        <div class="p-6 border-b border-gray-100 bg-gray-50/50 flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-blue-50 flex items-center justify-center text-blue-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-gray-900">Data &amp; Logo Perusahaan</h3>
                                <p class="text-xs text-gray-400 mt-0.5">Digunakan untuk kop surat, invoice, dan kwitansi.</p>
                            </div>
                        </div>
                        <div class="p-6 space-y-5 flex-1">
                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Nama Perusahaan / PT</label>
                                <input type="text" v-model="form.companyName" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-semibold py-2.5 px-3 transition-all" placeholder="Contoh: PT. Maju Bersama Internet" />
                            </div>
                            
                            <!-- Logo Perusahaan -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-center">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Logo Perusahaan (Untuk Invoice)</label>
                                    <div class="bg-gray-50/60 rounded-2xl p-4 flex items-center justify-center border-2 border-dashed border-gray-200 relative min-h-[100px] group transition-all hover:bg-gray-50 hover:border-blue-300">
                                        <img v-if="compLogoPreview" :src="compLogoPreview" class="max-h-[60px] w-auto object-contain drop-shadow-xs transition-transform group-hover:scale-105" @error="onCompImgError" />
                                        <div v-else class="text-center text-gray-400">
                                            <svg class="w-8 h-8 mx-auto mb-1 opacity-40" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                                            <span class="text-[11px] font-bold block text-gray-500">Tanpa Logo Invoice</span>
                                        </div>
                                    </div>
                                    <div class="pt-2 flex justify-between items-center">
                                        <input type="file" ref="compFileInput" @change="handleCompFileChange" accept="image/*" class="block w-full text-xs text-gray-500 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:font-bold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer transition-colors" />
                                    </div>
                                    <button type="button" v-if="props.current_company_logo" @click="removeCompLogo" :disabled="isSubmitting" class="text-xs font-bold text-red-500 hover:text-red-700 transition-colors mt-1 block cursor-pointer">
                                        Hapus Logo Invoice
                                    </button>
                                </div>
                                <div class="text-[11px] text-gray-600 dark:text-slate-300 bg-blue-50/60 dark:bg-blue-950/30 p-4 rounded-2xl border border-blue-100/80 dark:border-blue-800/50 leading-relaxed">
                                    <p class="font-bold text-blue-900 dark:text-blue-200 mb-1">💡 Tips Logo Invoice:</p>
                                    <p>Logo perusahaan biasanya berbentuk kotak atau horizontal dan akan dicetak pada kop surat invoice PDF, kwitansi, serta bukti pembayaran pelanggan.</p>
                                </div>
                            </div>
                            
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Nomor Telepon / WA</label>
                                    <input type="text" v-model="form.companyPhone" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-semibold py-2.5 px-3 transition-all" placeholder="08123456789" />
                                </div>
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 mb-1.5">Email Perusahaan</label>
                                    <input type="email" v-model="form.companyEmail" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-semibold py-2.5 px-3 transition-all" placeholder="cs@perusahaan.com" />
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Website</label>
                                <input type="text" v-model="form.companyWebsite" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-semibold py-2.5 px-3 transition-all" placeholder="https://www.perusahaan.com" />
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Link / DNS Login Hotspot (QR Voucher)</label>
                                <input type="text" v-model="form.hotspotDnsName" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-mono font-semibold py-2.5 px-3 transition-all" placeholder="http://hotspot.viruzs.net atau http://login.wifi.id" />
                                <p class="text-[11px] text-gray-400 mt-1">Sesuaikan dengan DNS Name pada MikroTik Hotspot Server Profile. Dipakai untuk QR Login otomatis di cetak voucher.</p>
                            </div>

                            <div>
                                <label class="block text-xs font-bold text-gray-700 mb-1.5">Alamat Lengkap</label>
                                <textarea v-model="form.companyAddress" rows="3" class="block w-full rounded-xl border-gray-200 bg-gray-50/50 focus:bg-white shadow-xs focus:border-indigo-500 focus:ring-indigo-500 text-xs font-medium py-2.5 px-3 transition-all resize-none" placeholder="Alamat lengkap perusahaan..."></textarea>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="mt-6 flex flex-col-reverse sm:flex-row items-center justify-end gap-3 p-5 bg-white rounded-3xl shadow-sm border border-gray-100">
                    <button type="submit" :disabled="isSubmitting" class="w-full sm:w-auto px-7 py-3 text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 rounded-xl transition-all shadow-sm shadow-indigo-200 flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50">
                        <svg v-if="isSubmitting" class="animate-spin h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                        <span v-if="isSubmitting">Menyimpan Perubahan...</span>
                        <span v-else>Simpan Semua Pengaturan</span>
                    </button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>

<script setup>
import { ref, reactive, computed, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useTheme, getThemeById } from '@/Composables/useTheme';
import Swal from 'sweetalert2';

const props = defineProps({
    current_app_logo: String,
    current_app_favicon: String,
    current_company_logo: String,
    current_app_name: String,
    app_logo_scale: {
        type: Number,
        default: 100,
    },
    app_logo_position: {
        type: String,
        default: 'center',
    },
    company_name: String,
    company_address: String,
    company_phone: String,
    company_email: String,
    company_website: String,
    hotspot_dns_name: String,
    default_theme: {
        type: String,
        default: 'arctic-clean',
    },
});

const {
    themes,
    activeThemeId,
    activeTheme,
    isDarkMode,
    setTheme,
    commitCompanyDefaultTheme,
} = useTheme();

const savedDefaultTheme = ref(props.default_theme || 'arctic-clean');
const themeFilter = ref('all');
const isSavingTheme = ref(false);

watch(() => props.default_theme, (val) => {
    if (val) savedDefaultTheme.value = val;
});

const darkThemesCount = computed(() => themes.filter((t) => t.mode === 'dark').length);
const lightThemesCount = computed(() => themes.filter((t) => t.mode === 'light').length);
const savedDefaultThemeObj = computed(() => getThemeById(savedDefaultTheme.value));

const themeFilterTabs = computed(() => [
    { id: 'all', label: `Semua (${themes.length})` },
    { id: 'dark', label: `Mode Gelap (${darkThemesCount.value})` },
    { id: 'light', label: `Mode Terang (${lightThemesCount.value})` },
]);

const filteredThemes = computed(() => {
    if (themeFilter.value === 'all') return themes;
    return themes.filter((t) => t.mode === themeFilter.value);
});

const previewThemeCard = (themeId) => {
    setTheme(themeId, { persist: true });
};

const revertPreviewToDefault = () => {
    commitCompanyDefaultTheme(savedDefaultTheme.value);
};

const saveCompanyDefaultTheme = () => {
    const targetThemeId = activeThemeId.value;
    if (!targetThemeId || targetThemeId === savedDefaultTheme.value) return;

    isSavingTheme.value = true;
    router.post(route('settings.branding.update'), { app_theme: targetThemeId }, {
        preserveScroll: true,
        onSuccess: () => {
            isSavingTheme.value = false;
            savedDefaultTheme.value = targetThemeId;
            commitCompanyDefaultTheme(targetThemeId);
            const picked = getThemeById(targetThemeId);
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Tema Default Disimpan!',
                text: `Tema "${picked.name}" kini menjadi default perusahaan & portal.`,
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true,
            });
        },
        onError: (errors) => {
            isSavingTheme.value = false;
            const msg = Object.values(errors || {})[0] || 'Gagal menyimpan tema default perusahaan.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan Tema',
                text: msg,
                confirmButtonColor: '#dc2626',
            });
        },
    });
};

const appFileInput = ref(null);
const faviconInput = ref(null);
const compFileInput = ref(null);

const selectedAppFile = ref(null);
const selectedFaviconFile = ref(null);
const selectedCompFile = ref(null);

const isSubmitting = ref(false);

const form = reactive({
    appName: props.current_app_name || '',
    appLogoScale: props.app_logo_scale || 100,
    appLogoPosition: props.app_logo_position || 'center',
    companyName: props.company_name || '',
    companyAddress: props.company_address || '',
    companyPhone: props.company_phone || '',
    companyEmail: props.company_email || '',
    companyWebsite: props.company_website || '',
    hotspotDnsName: props.hotspot_dns_name || '',
});

const appLogoPreview = ref(props.current_app_logo || null);
const appFaviconPreview = ref(props.current_app_favicon || null);
const compLogoPreview = ref(props.current_company_logo || null);

watch(() => props.current_app_logo, (val) => { appLogoPreview.value = val; });
watch(() => props.current_app_favicon, (val) => { appFaviconPreview.value = val; });
watch(() => props.current_company_logo, (val) => { compLogoPreview.value = val; });
watch(() => props.current_app_name, (val) => { form.appName = val || ''; });
watch(() => props.app_logo_scale, (val) => { form.appLogoScale = val || 100; });
watch(() => props.app_logo_position, (val) => { form.appLogoPosition = val || 'center'; });
watch(() => props.company_name, (val) => { form.companyName = val || ''; });
watch(() => props.company_address, (val) => { form.companyAddress = val || ''; });
watch(() => props.company_phone, (val) => { form.companyPhone = val || ''; });
watch(() => props.company_email, (val) => { form.companyEmail = val || ''; });
watch(() => props.company_website, (val) => { form.companyWebsite = val || ''; });
watch(() => props.hotspot_dns_name, (val) => { form.hotspotDnsName = val || ''; });

const onAppImgError = () => { appLogoPreview.value = null; };
const onFaviconError = () => { appFaviconPreview.value = null; };
const onCompImgError = () => { compLogoPreview.value = null; };

const handleAppFileChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        selectedAppFile.value = file;
        appLogoPreview.value = URL.createObjectURL(file);
    }
};

const handleFaviconChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        selectedFaviconFile.value = file;
        appFaviconPreview.value = URL.createObjectURL(file);
    }
};

const handleCompFileChange = (e) => {
    const file = e.target.files[0];
    if (file) {
        selectedCompFile.value = file;
        compLogoPreview.value = URL.createObjectURL(file);
    }
};

const adjustLogoScale = (delta) => {
    const next = Math.max(50, Math.min(200, Number(form.appLogoScale || 100) + delta));
    form.appLogoScale = next;
};

const submitForm = () => {
    isSubmitting.value = true;
    
    const formData = new FormData();
    formData.append('app_name', form.appName);
    formData.append('app_logo_scale', String(form.appLogoScale || 100));
    formData.append('app_logo_position', form.appLogoPosition || 'center');
    formData.append('company_name', form.companyName);
    formData.append('company_address', form.companyAddress);
    formData.append('company_phone', form.companyPhone);
    formData.append('company_email', form.companyEmail);
    formData.append('company_website', form.companyWebsite);
    formData.append('hotspot_dns_name', form.hotspotDnsName);
    
    if (selectedAppFile.value) formData.append('app_logo', selectedAppFile.value);
    if (selectedFaviconFile.value) formData.append('app_favicon', selectedFaviconFile.value);
    if (selectedCompFile.value) formData.append('company_logo', selectedCompFile.value);

    router.post(route('settings.branding.update'), formData, {
        preserveScroll: true,
        onSuccess: () => {
            isSubmitting.value = false;
            selectedAppFile.value = null;
            selectedFaviconFile.value = null;
            selectedCompFile.value = null;
            if (appFileInput.value) appFileInput.value.value = '';
            if (faviconInput.value) faviconInput.value.value = '';
            if (compFileInput.value) compFileInput.value.value = '';
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Berhasil Disimpan!',
                text: 'Profil dan logo aplikasi berhasil diperbarui.',
                showConfirmButton: false,
                timer: 3000,
                timerProgressBar: true
            });
        },
        onError: (errors) => {
            isSubmitting.value = false;
            const msg = Object.values(errors || {})[0] || 'Gagal menyimpan pengaturan.';
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: msg,
                confirmButtonColor: '#dc2626'
            });
        }
    });
};

const removeAppLogo = () => {
    Swal.fire({
        title: 'Hapus Logo Aplikasi?',
        text: 'Logo aplikasi pada sidebar akan dihapus dan kembali menampilkan teks nama aplikasi.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus Logo',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b'
    }).then((res) => {
        if (res.isConfirmed) {
            isSubmitting.value = true;
            router.post(route('settings.branding.update'), { remove_app_logo: '1' }, {
                preserveScroll: true,
                onSuccess: () => {
                    isSubmitting.value = false;
                    appLogoPreview.value = null;
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Logo Aplikasi Dihapus',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                },
                onError: () => {
                    isSubmitting.value = false;
                }
            });
        }
    });
};

const removeFavicon = () => {
    Swal.fire({
        title: 'Hapus Favicon?',
        text: 'Favicon tab browser akan dihapus dan kembali menggunakan favicon default.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus Favicon',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b'
    }).then((res) => {
        if (res.isConfirmed) {
            isSubmitting.value = true;
            router.post(route('settings.branding.update'), { remove_app_favicon: '1' }, {
                preserveScroll: true,
                onSuccess: () => {
                    isSubmitting.value = false;
                    appFaviconPreview.value = null;
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Favicon Dihapus',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                },
                onError: () => {
                    isSubmitting.value = false;
                }
            });
        }
    });
};

const removeCompLogo = () => {
    Swal.fire({
        title: 'Hapus Logo Perusahaan?',
        text: 'Logo perusahaan untuk invoice dan kop surat akan dihapus.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Ya, Hapus Logo',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b'
    }).then((res) => {
        if (res.isConfirmed) {
            isSubmitting.value = true;
            router.post(route('settings.branding.update'), { remove_company_logo: '1' }, {
                preserveScroll: true,
                onSuccess: () => {
                    isSubmitting.value = false;
                    compLogoPreview.value = null;
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Logo Perusahaan Dihapus',
                        showConfirmButton: false,
                        timer: 2000,
                        timerProgressBar: true
                    });
                },
                onError: () => {
                    isSubmitting.value = false;
                }
            });
        }
    });
};
</script>
