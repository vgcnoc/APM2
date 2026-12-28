<template>
    <!-- Ultra-Compact Collapsible Executive Legal Dock (Default: Tersembunyi / 1 Baris Ramping) -->
    <section
        id="syarat-ketentuan"
        aria-labelledby="syarat-ketentuan-heading"
        class="mt-6 scroll-mt-24 print:hidden"
    >
        <div
            class="rounded-2xl border transition-all duration-300 overflow-hidden"
            :class="isExpanded
                ? 'border-indigo-300/80 dark:border-indigo-500/40 bg-white dark:bg-[#0d1118] shadow-lg shadow-indigo-950/5 dark:shadow-black/40'
                : 'border-slate-200/90 dark:border-slate-800/90 bg-white/90 dark:bg-[#0f131a]/90 hover:border-indigo-300/80 dark:hover:border-indigo-500/40 shadow-xs'"
        >
            <!-- Slim Capsule Trigger Bar (Selalu ringkas saat tertutup) -->
            <div class="flex flex-wrap sm:flex-nowrap items-center justify-between gap-2.5 px-3.5 sm:px-5 py-3">
                <button
                    type="button"
                    @click="toggleExpand"
                    :aria-expanded="isExpanded"
                    aria-controls="syarat-ketentuan-panel"
                    class="flex items-center gap-3 min-w-0 flex-1 text-left group cursor-pointer focus:outline-hidden"
                >
                    <span class="w-1 h-7 rounded-full bg-gradient-to-b from-indigo-500 via-violet-500 to-emerald-500 shrink-0 transition-transform duration-300 group-hover:scale-y-110"></span>
                    <span
                        class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 transition-colors"
                        :class="isExpanded
                            ? 'bg-indigo-600 text-white shadow-sm shadow-indigo-600/30'
                            : 'bg-slate-900 text-indigo-300 dark:bg-indigo-500/15 dark:text-indigo-300 group-hover:bg-indigo-600 group-hover:text-white'"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                        </svg>
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 id="syarat-ketentuan-heading" class="text-xs sm:text-sm font-extrabold tracking-tight text-slate-900 dark:text-slate-100 truncate">
                                Syarat &amp; Ketentuan Berlangganan
                            </h2>
                            <span
                                v-if="termsData?.agreement"
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200/80 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30 shrink-0"
                            >
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                Ditandatangani
                            </span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 text-indigo-700 border border-indigo-200/70 dark:bg-indigo-500/15 dark:text-indigo-300 dark:border-indigo-500/30 shrink-0"
                            >
                                Dokumen Resmi
                            </span>
                        </div>
                        <p class="hidden sm:block text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                            Ketentuan layanan internet, hak &amp; kewajiban pelanggan {{ companyName }} — klik untuk {{ isExpanded ? 'menyembunyikan' : 'membaca' }}.
                        </p>
                    </div>
                </button>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button
                        type="button"
                        @click="openModal"
                        title="Buka dalam mode baca layar penuh"
                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-xl text-[11px] font-bold text-slate-600 dark:text-slate-300 bg-slate-100 hover:bg-slate-200/80 dark:bg-slate-800/80 dark:hover:bg-slate-700/80 transition-colors cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 8V4m0 0h4M4 4l5 5m11-1V4m0 0h-4m4 0l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4" />
                        </svg>
                        <span class="hidden sm:inline">Layar Penuh</span>
                    </button>

                    <button
                        type="button"
                        @click="toggleExpand"
                        :aria-expanded="isExpanded"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-[11px] font-extrabold transition-all cursor-pointer"
                        :class="isExpanded
                            ? 'bg-slate-900 text-white hover:bg-slate-800 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700'
                            : 'bg-indigo-600 text-white hover:bg-indigo-500 shadow-xs shadow-indigo-600/25'"
                    >
                        <span>{{ isExpanded ? 'Sembunyikan' : 'Baca S&K' }}</span>
                        <svg
                            class="w-3.5 h-3.5 transition-transform duration-300"
                            :class="isExpanded ? 'rotate-180' : ''"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Collapsible Inline Legal Drawer -->
            <Transition
                enter-active-class="transition-all duration-300 ease-out"
                enter-from-class="opacity-0 max-h-0"
                enter-to-class="opacity-100 max-h-[1200px]"
                leave-active-class="transition-all duration-200 ease-in"
                leave-from-class="opacity-100 max-h-[1200px]"
                leave-to-class="opacity-0 max-h-0"
            >
                <div v-if="isExpanded" id="syarat-ketentuan-panel" class="border-t border-slate-200/80 dark:border-slate-800/80 overflow-hidden">
                    <!-- Executive Obsidian Hero Strip -->
                    <div class="relative overflow-hidden bg-gradient-to-r from-[#0b0f17] via-[#131a29] to-[#0d121d] px-4 sm:px-6 py-4 text-white">
                        <div class="pointer-events-none absolute -right-12 -top-12 w-48 h-48 rounded-full bg-indigo-500/20 blur-3xl"></div>
                        <div class="pointer-events-none absolute -left-10 -bottom-14 w-44 h-44 rounded-full bg-emerald-500/15 blur-3xl"></div>

                        <div class="relative z-10 flex flex-col md:flex-row md:items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-white/10 border border-white/15 text-[10px] font-bold tracking-wide uppercase text-indigo-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                        Ketentuan Resmi Layanan
                                    </span>
                                    <span v-if="termsData?.updated_at_formatted" class="text-[11px] text-slate-300/90 font-medium">
                                        Diperbarui {{ termsData.updated_at_formatted }}
                                    </span>
                                </div>
                                <h3 class="mt-1.5 text-sm sm:text-base font-black tracking-tight text-white leading-snug">
                                    {{ termsData?.title || 'Syarat & Ketentuan Berlangganan Layanan Internet' }}
                                </h3>
                            </div>

                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                <a
                                    v-if="termsData?.agreement?.print_url"
                                    :href="termsData.agreement.print_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/35 text-emerald-100 text-[11px] font-bold transition-colors"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Cetak Perjanjian Resmi
                                </a>
                                <button
                                    v-else-if="termsData"
                                    type="button"
                                    @click="printTermsDocument"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/15 text-white text-[11px] font-bold transition-colors cursor-pointer"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Cetak S&amp;K
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Body Content -->
                    <div class="p-4 sm:p-5 space-y-4">
                        <!-- Loading Skeleton -->
                        <div v-if="loading" class="space-y-3 py-2" aria-busy="true">
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                <div v-for="i in 4" :key="i" class="h-14 rounded-xl bg-slate-100 dark:bg-slate-800/80 animate-pulse"></div>
                            </div>
                            <div class="h-4 w-1/3 rounded-lg bg-slate-100 dark:bg-slate-800/80 animate-pulse"></div>
                            <div class="h-3 w-full rounded-lg bg-slate-100 dark:bg-slate-800/80 animate-pulse"></div>
                            <div class="h-3 w-5/6 rounded-lg bg-slate-100 dark:bg-slate-800/80 animate-pulse"></div>
                            <div class="h-3 w-4/6 rounded-lg bg-slate-100 dark:bg-slate-800/80 animate-pulse"></div>
                        </div>

                        <!-- Error State -->
                        <div v-else-if="errorMessage" class="rounded-xl border border-rose-200 dark:border-rose-800/60 bg-rose-50/70 dark:bg-rose-950/30 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div class="flex items-center gap-2.5 text-xs font-semibold text-rose-700 dark:text-rose-300">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                </svg>
                                <span>{{ errorMessage }}</span>
                            </div>
                            <button
                                type="button"
                                @click="fetchTerms(true)"
                                class="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold transition-colors cursor-pointer shrink-0"
                            >
                                Muat Ulang
                            </button>
                        </div>

                        <!-- Loaded Document Content -->
                        <template v-else-if="termsData">
                            <!-- Compact Customer Contract Bento Strip -->
                            <div v-if="termsData.customer" class="grid grid-cols-2 lg:grid-cols-4 gap-2.5">
                                <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-900/70 px-3 py-2.5">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Pelanggan</p>
                                    <p class="mt-0.5 text-xs font-extrabold text-slate-900 dark:text-slate-100 truncate">{{ termsData.customer.name }}</p>
                                    <p class="text-[11px] font-mono text-indigo-600 dark:text-indigo-400 truncate">{{ termsData.customer.customer_code }}</p>
                                </div>
                                <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-900/70 px-3 py-2.5">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Paket Layanan</p>
                                    <p class="mt-0.5 text-xs font-extrabold text-slate-900 dark:text-slate-100 truncate">{{ termsData.customer.package_name }}</p>
                                    <p class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 truncate">{{ termsData.customer.monthly_fee_formatted }}/bln</p>
                                </div>
                                <div class="rounded-xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/80 dark:bg-slate-900/70 px-3 py-2.5">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500">Penyedia Jasa</p>
                                    <p class="mt-0.5 text-xs font-extrabold text-slate-900 dark:text-slate-100 truncate">{{ termsData.company?.name || companyName }}</p>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Area: {{ termsData.customer.area }}</p>
                                </div>
                                <div class="rounded-xl border px-3 py-2.5" :class="termsData.agreement ? 'border-emerald-200/80 dark:border-emerald-500/30 bg-emerald-50/60 dark:bg-emerald-950/25' : 'border-indigo-200/70 dark:border-indigo-500/30 bg-indigo-50/50 dark:bg-indigo-950/25'">
                                    <p class="text-[10px] font-bold uppercase tracking-wider" :class="termsData.agreement ? 'text-emerald-700 dark:text-emerald-400' : 'text-indigo-700 dark:text-indigo-400'">Status Persetujuan</p>
                                    <template v-if="termsData.agreement">
                                        <p class="mt-0.5 text-xs font-extrabold text-emerald-800 dark:text-emerald-200 truncate">✓ {{ termsData.agreement.agreement_number }}</p>
                                        <p class="text-[11px] text-emerald-700/80 dark:text-emerald-300/80 truncate">{{ termsData.agreement.signed_at_formatted || termsData.agreement.stage_label }}</p>
                                    </template>
                                    <template v-else>
                                        <p class="mt-0.5 text-xs font-extrabold text-indigo-800 dark:text-indigo-200 truncate">Berlaku Aktif</p>
                                        <p class="text-[11px] text-indigo-700/80 dark:text-indigo-300/80 truncate">Ketentuan standar layanan</p>
                                    </template>
                                </div>
                            </div>

                            <!-- Toolbar: Source Tabs + Instant Clause Search + Section Jump Pills -->
                            <div class="flex flex-col gap-2.5">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                    <!-- Switch between Current Terms & Signed Copy (only if signed snapshot exists) -->
                                    <div v-if="hasSignedSnapshot" class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-slate-800/90 self-start">
                                        <button
                                            type="button"
                                            @click="activeSource = 'current'"
                                            class="px-3 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer"
                                            :class="activeSource === 'current'
                                                ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-2xs'
                                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200'"
                                        >
                                            Ketentuan Berlaku
                                        </button>
                                        <button
                                            type="button"
                                            @click="activeSource = 'signed'"
                                            class="px-3 py-1 rounded-lg text-[11px] font-bold transition-all cursor-pointer"
                                            :class="activeSource === 'signed'
                                                ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-300 shadow-2xs'
                                                : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-slate-200'"
                                        >
                                            Arsip Ditandatangani
                                        </button>
                                    </div>

                                    <!-- Instant Clause Search -->
                                    <div class="relative flex-1 sm:max-w-xs ml-auto w-full">
                                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                        </svg>
                                        <input
                                            v-model="searchQuery"
                                            type="text"
                                            placeholder="Cari klausul (kontrak, isolir, perangkat...)"
                                            class="w-full pl-8 pr-16 py-1.5 rounded-xl text-xs bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:outline-hidden focus:ring-2 focus:ring-indigo-500/40 focus:border-indigo-500 transition-all"
                                        />
                                        <div v-if="searchQuery.trim()" class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-1">
                                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold" :class="matchCount > 0 ? 'bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200' : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400'">
                                                {{ matchCount }}
                                            </span>
                                            <button
                                                type="button"
                                                @click="searchQuery = ''"
                                                class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 px-1 text-sm leading-none cursor-pointer"
                                                aria-label="Hapus pencarian"
                                            >&times;</button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Quick Section Jump Pills -->
                                <div v-if="activeSource === 'current' && termsData.sections?.length" class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 dark:text-slate-500 mr-1">Lompat ke:</span>
                                    <button
                                        v-for="sec in termsData.sections"
                                        :key="sec.index"
                                        type="button"
                                        @click="scrollToSection(sec.index, inlineCanvasRef)"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 border border-slate-200/70 hover:border-indigo-300 dark:bg-slate-800/80 dark:hover:bg-indigo-500/20 dark:text-slate-300 dark:hover:text-indigo-200 dark:border-slate-700/70 transition-colors cursor-pointer"
                                    >
                                        {{ sec.label }}
                                    </button>
                                </div>
                            </div>

                            <!-- Scrollable Sanitized Terms Canvas -->
                            <div
                                ref="inlineCanvasRef"
                                class="terms-prose max-h-[420px] overflow-y-auto rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/50 dark:bg-[#090c12] p-4 sm:p-6 text-xs sm:text-[13px] leading-relaxed text-slate-700 dark:text-slate-200"
                                v-html="highlightedHtml"
                            ></div>

                            <!-- Compact Footer Strip inside Inline Drawer -->
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Dokumen ini berlaku sah selama layanan internet aktif bersama <span class="font-bold text-slate-700 dark:text-slate-200">{{ termsData.company?.name || companyName }}</span>.
                                </p>
                                <div class="flex items-center gap-2">
                                    <button
                                        type="button"
                                        @click="openModal"
                                        class="px-3 py-1.5 rounded-xl text-[11px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 transition-colors cursor-pointer"
                                    >
                                        Perbesar Tampilan
                                    </button>
                                    <button
                                        type="button"
                                        @click="isExpanded = false"
                                        class="inline-flex items-center gap-1 px-3 py-1.5 rounded-xl text-[11px] font-bold text-slate-700 dark:text-slate-200 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 transition-colors cursor-pointer"
                                    >
                                        Sembunyikan
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 15l7-7 7 7" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </Transition>
        </div>
    </section>

    <!-- Executive Focus Reader Modal (Teleported to body, zero page shift) -->
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="showModal"
                class="fixed inset-0 z-[90] flex items-center justify-center p-3 sm:p-5 bg-slate-950/75 backdrop-blur-sm print:hidden"
                role="dialog"
                aria-modal="true"
                aria-labelledby="terms-modal-title"
                @click.self="closeModal"
            >
                <div class="w-full max-w-4xl max-h-[90vh] flex flex-col rounded-3xl overflow-hidden border border-slate-200/80 dark:border-slate-700/80 bg-white dark:bg-[#0d1118] shadow-2xl">
                    <!-- Executive Dark Hero Modal Header -->
                    <div class="relative overflow-hidden bg-gradient-to-r from-[#090c12] via-[#131a29] to-[#0b0f17] px-5 sm:px-7 py-5 text-white shrink-0 border-b border-white/10">
                        <div class="pointer-events-none absolute -right-14 -top-14 w-56 h-56 rounded-full bg-indigo-500/20 blur-3xl"></div>
                        <div class="relative z-10 flex items-start justify-between gap-4">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-indigo-500/25 border border-indigo-400/35 text-[10px] font-bold uppercase tracking-wider text-indigo-200">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                        Dokumen Hukum &amp; Layanan
                                    </span>
                                    <span v-if="termsData?.agreement" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/35 text-[10px] font-bold text-emerald-200">
                                        ✓ Ditandatangani • {{ termsData.agreement.agreement_number }}
                                    </span>
                                </div>
                                <h2 id="terms-modal-title" class="mt-2 text-base sm:text-lg font-black tracking-tight text-white leading-snug">
                                    {{ termsData?.title || 'Syarat & Ketentuan Berlangganan' }}
                                </h2>
                                <p class="mt-1 text-xs text-slate-300/90">
                                    {{ termsData?.company?.name || companyName }}
                                    <span v-if="termsData?.updated_at_formatted"> • Pembaruan terakhir {{ termsData.updated_at_formatted }}</span>
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="closeModal"
                                aria-label="Tutup jendela Syarat dan Ketentuan"
                                class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-slate-200 hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <!-- Modal Scrollable Body -->
                    <div class="flex-1 overflow-y-auto p-5 sm:p-6 space-y-4">
                        <div v-if="loading" class="space-y-3 py-6">
                            <div class="h-5 w-2/5 rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                            <div class="h-3.5 w-full rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                            <div class="h-3.5 w-11/12 rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                            <div class="h-3.5 w-3/4 rounded-lg bg-slate-100 dark:bg-slate-800 animate-pulse"></div>
                        </div>

                        <div v-else-if="errorMessage" class="rounded-2xl border border-rose-200 dark:border-rose-800/60 bg-rose-50 dark:bg-rose-950/30 p-4 flex items-center justify-between gap-3">
                            <span class="text-xs font-semibold text-rose-700 dark:text-rose-300">{{ errorMessage }}</span>
                            <button type="button" @click="fetchTerms(true)" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-bold cursor-pointer">Coba Lagi</button>
                        </div>

                        <template v-else-if="termsData">
                            <!-- Modal Toolbar -->
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                                <div v-if="hasSignedSnapshot" class="inline-flex p-1 rounded-xl bg-slate-100 dark:bg-slate-800/90 self-start">
                                    <button
                                        type="button"
                                        @click="activeSource = 'current'"
                                        class="px-3 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer"
                                        :class="activeSource === 'current'
                                            ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-2xs'
                                            : 'text-slate-600 dark:text-slate-400'"
                                    >
                                        Ketentuan Berlaku
                                    </button>
                                    <button
                                        type="button"
                                        @click="activeSource = 'signed'"
                                        class="px-3 py-1 rounded-lg text-xs font-bold transition-all cursor-pointer"
                                        :class="activeSource === 'signed'
                                            ? 'bg-white dark:bg-slate-900 text-emerald-700 dark:text-emerald-300 shadow-2xs'
                                            : 'text-slate-600 dark:text-slate-400'"
                                    >
                                        Arsip Ditandatangani
                                    </button>
                                </div>

                                <div class="relative flex-1 sm:max-w-xs ml-auto w-full">
                                    <svg class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                                    </svg>
                                    <input
                                        v-model="searchQuery"
                                        type="text"
                                        placeholder="Cari pasal / kata kunci..."
                                        class="w-full pl-8 pr-16 py-2 rounded-xl text-xs bg-slate-50 dark:bg-slate-900 border border-slate-200 dark:border-slate-700/80 text-slate-800 dark:text-slate-100 placeholder:text-slate-400 focus:outline-hidden focus:ring-2 focus:ring-indigo-500/40"
                                    />
                                    <div v-if="searchQuery.trim()" class="absolute right-2 top-1/2 -translate-y-1/2 flex items-center gap-1">
                                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-200">{{ matchCount }}</span>
                                        <button type="button" @click="searchQuery = ''" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 px-1 text-sm leading-none cursor-pointer">&times;</button>
                                    </div>
                                </div>
                            </div>

                            <!-- Quick Jump Pills inside Modal -->
                            <div v-if="activeSource === 'current' && termsData.sections?.length" class="flex items-center gap-1.5 flex-wrap">
                                <button
                                    v-for="sec in termsData.sections"
                                    :key="sec.index"
                                    type="button"
                                    @click="scrollToSection(sec.index, modalCanvasRef)"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 border border-slate-200/70 hover:border-indigo-300 dark:bg-slate-800/80 dark:hover:bg-indigo-500/20 dark:text-slate-300 dark:hover:text-indigo-200 dark:border-slate-700/70 transition-colors cursor-pointer"
                                >
                                    {{ sec.label }}
                                </button>
                            </div>

                            <!-- Document Reading Canvas -->
                            <div
                                ref="modalCanvasRef"
                                class="terms-prose rounded-2xl border border-slate-200/80 dark:border-slate-800 bg-slate-50/50 dark:bg-[#090c12] p-5 sm:p-7 text-xs sm:text-sm leading-relaxed text-slate-700 dark:text-slate-200"
                                v-html="highlightedHtml"
                            ></div>

                            <!-- Digital Agreement Verification Card (when signed) -->
                            <div v-if="termsData.agreement" class="rounded-2xl border border-emerald-200/80 dark:border-emerald-500/30 bg-emerald-50/60 dark:bg-emerald-950/20 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="space-y-0.5">
                                    <p class="text-xs font-extrabold text-emerald-800 dark:text-emerald-200 flex items-center gap-1.5">
                                        <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        Perjanjian Digital Terverifikasi ({{ termsData.agreement.agreement_number }})
                                    </p>
                                    <p class="text-[11px] text-emerald-700/90 dark:text-emerald-300/85">
                                        Ditandatangani oleh <strong>{{ termsData.agreement.customer_name }}</strong>
                                        <span v-if="termsData.agreement.employee_name"> &amp; Petugas <strong>{{ termsData.agreement.employee_name }}</strong></span>
                                        <span v-if="termsData.agreement.signed_at_formatted"> pada {{ termsData.agreement.signed_at_formatted }}</span>.
                                    </p>
                                </div>
                                <a
                                    :href="termsData.agreement.print_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold shadow-xs transition-colors shrink-0"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                                    </svg>
                                    Cetak Salinan Resmi
                                </a>
                            </div>
                        </template>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-5 sm:px-7 py-3.5 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/80 dark:bg-[#090c12] flex items-center justify-between gap-3 shrink-0">
                        <button
                            v-if="termsData && !termsData.agreement"
                            type="button"
                            @click="printTermsDocument"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 dark:border-slate-700 bg-white dark:bg-slate-900 hover:bg-slate-100 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                            Cetak / Simpan PDF
                        </button>
                        <span v-else class="text-[11px] text-slate-500 dark:text-slate-400 hidden sm:inline">
                            Tekan <kbd class="px-1.5 py-0.5 rounded bg-slate-200 dark:bg-slate-800 text-[10px] font-bold">Esc</kbd> untuk menutup
                        </span>

                        <button
                            type="button"
                            @click="closeModal"
                            class="ml-auto px-5 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 dark:bg-indigo-600 dark:hover:bg-indigo-500 text-white text-xs font-extrabold transition-colors cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>

<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import axios from 'axios';

const props = defineProps({
    companyName: {
        type: String,
        default: 'VIRUZS',
    },
});

const isExpanded = ref(false);
const showModal = ref(false);
const loading = ref(false);
const errorMessage = ref('');
const termsData = ref(null);
const activeSource = ref('current');
const searchQuery = ref('');
const inlineCanvasRef = ref(null);
const modalCanvasRef = ref(null);

const hasSignedSnapshot = computed(() => Boolean(termsData.value?.agreement?.content_snapshot_html));

const rawActiveHtml = computed(() => {
    if (!termsData.value) return '';
    if (activeSource.value === 'signed' && termsData.value.agreement?.content_snapshot_html) {
        return termsData.value.agreement.content_snapshot_html;
    }
    return termsData.value.content_html || '';
});

const escapeRegExp = (str) => str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');

const highlightedResult = computed(() => {
    const html = rawActiveHtml.value;
    const query = searchQuery.value.trim();
    if (!html || !query || typeof window === 'undefined' || typeof DOMParser === 'undefined') {
        return { html, count: 0 };
    }

    try {
        const parser = new DOMParser();
        const doc = parser.parseFromString(`<div>${html}</div>`, 'text/html');
        const root = doc.body.firstElementChild;
        if (!root) return { html, count: 0 };

        const regex = new RegExp(`(${escapeRegExp(query)})`, 'gi');
        const walker = doc.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        const textNodes = [];
        let node;
        while ((node = walker.nextNode())) {
            if (node.nodeValue && regex.test(node.nodeValue)) {
                textNodes.push(node);
            }
            regex.lastIndex = 0;
        }

        let totalMatches = 0;
        for (const textNode of textNodes) {
            const parts = textNode.nodeValue.split(regex);
            if (parts.length <= 1) continue;
            const frag = doc.createDocumentFragment();
            for (const part of parts) {
                if (!part) continue;
                if (part.toLowerCase() === query.toLowerCase()) {
                    const mark = doc.createElement('mark');
                    mark.className = 'terms-hl';
                    mark.textContent = part;
                    frag.appendChild(mark);
                    totalMatches += 1;
                } else {
                    frag.appendChild(doc.createTextNode(part));
                }
            }
            textNode.parentNode?.replaceChild(frag, textNode);
        }

        return { html: root.innerHTML, count: totalMatches };
    } catch {
        return { html, count: 0 };
    }
});

const highlightedHtml = computed(() => highlightedResult.value.html);
const matchCount = computed(() => highlightedResult.value.count);

const fetchTerms = async (force = false) => {
    if (loading.value) return;
    if (termsData.value && !force) return;

    loading.value = true;
    errorMessage.value = '';
    try {
        const { data } = await axios.get('/my/subscription-terms', {
            headers: { Accept: 'application/json' },
        });
        termsData.value = data;
    } catch (err) {
        errorMessage.value = err?.response?.data?.message || 'Gagal memuat dokumen Syarat & Ketentuan. Silakan coba lagi.';
    } finally {
        loading.value = false;
    }
};

const toggleExpand = () => {
    isExpanded.value = !isExpanded.value;
    if (isExpanded.value) {
        fetchTerms();
    }
};

const openModal = () => {
    showModal.value = true;
    fetchTerms();
};

const closeModal = () => {
    showModal.value = false;
};

const scrollToSection = (index, containerEl) => {
    if (!containerEl) return;
    const headings = containerEl.querySelectorAll('h1, h2, h3, h4');
    const target = headings[index];
    if (target) {
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};

const escapeHtmlText = (val) => String(val ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

const printTermsDocument = () => {
    if (!termsData.value || typeof window === 'undefined') return;
    const win = window.open('', '_blank', 'width=900,height=720');
    if (!win) return;

    const title = escapeHtmlText(termsData.value.title || 'Syarat & Ketentuan Berlangganan');
    const compName = escapeHtmlText(termsData.value.company?.name || props.companyName);
    const compAddr = escapeHtmlText(termsData.value.company?.address || '');
    const updated = escapeHtmlText(termsData.value.updated_at_formatted || '');
    const content = rawActiveHtml.value;

    win.document.open();
    win.document.write(`<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8" />
<title>${title}</title>
<style>
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; color: #0f172a; margin: 28px 34px; line-height: 1.65; font-size: 13px; }
    .doc-head { border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px; }
    .doc-company { font-size: 16px; font-weight: 800; letter-spacing: 0.02em; }
    .doc-sub { font-size: 11px; color: #475569; margin-top: 2px; }
    .doc-title { font-size: 15px; font-weight: 800; margin: 14px 0 6px; text-transform: uppercase; }
    h3 { font-size: 13.5px; margin: 16px 0 6px; color: #1e293b; border-left: 3px solid #4f46e5; padding-left: 8px; }
    ol, ul { padding-left: 20px; margin: 6px 0 12px; }
    li { margin-bottom: 6px; }
    table { width: 100%; border-collapse: collapse; margin: 8px 0 12px; }
    td, th { padding: 4px 6px; vertical-align: top; }
    a { color: #4f46e5; text-decoration: underline; }
    @media print { body { margin: 14mm; } }
</style>
</head>
<body>
    <div class="doc-head">
        <div class="doc-company">${compName}</div>
        ${compAddr ? `<div class="doc-sub">${compAddr}</div>` : ''}
        <div class="doc-title">${title}</div>
        ${updated ? `<div class="doc-sub">Dokumen resmi • Pembaruan ${updated}</div>` : ''}
    </div>
    <div class="doc-body">${content}</div>
</body>
</html>`);
    win.document.close();
    setTimeout(() => {
        win.focus();
        win.print();
    }, 250);
};

const handleKeydown = (event) => {
    if (event.key === 'Escape' && showModal.value) {
        closeModal();
    }
};

onMounted(() => {
    if (typeof window !== 'undefined') {
        document.addEventListener('keydown', handleKeydown);
    }
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        document.removeEventListener('keydown', handleKeydown);
    }
});

defineExpose({
    openModal,
    toggleExpand,
});
</script>

<style scoped>
.terms-prose :deep(p) {
    margin-bottom: 0.65rem;
}
.terms-prose :deep(h1),
.terms-prose :deep(h2),
.terms-prose :deep(h3),
.terms-prose :deep(h4) {
    font-weight: 800;
    font-size: 0.875rem;
    margin-top: 1.15rem;
    margin-bottom: 0.55rem;
    padding-left: 0.65rem;
    border-left: 3px solid #6366f1;
    color: #0f172a;
    scroll-margin-top: 0.75rem;
}
:global(html.dark) .terms-prose :deep(h1),
:global(html.dark) .terms-prose :deep(h2),
:global(html.dark) .terms-prose :deep(h3),
:global(html.dark) .terms-prose :deep(h4) {
    color: #f8fafc;
    border-left-color: #818cf8;
}
.terms-prose :deep(ol) {
    list-style-type: decimal;
    padding-left: 1.35rem;
    margin-bottom: 0.85rem;
}
.terms-prose :deep(ul) {
    list-style-type: disc;
    padding-left: 1.35rem;
    margin-bottom: 0.85rem;
}
.terms-prose :deep(li) {
    margin-bottom: 0.45rem;
}
.terms-prose :deep(table) {
    width: 100%;
    border-collapse: collapse;
    margin: 0.6rem 0 0.9rem;
    border-radius: 0.75rem;
    overflow: hidden;
}
.terms-prose :deep(td),
.terms-prose :deep(th) {
    padding: 0.3rem 0.45rem;
    vertical-align: top;
}
.terms-prose :deep(a) {
    color: #4f46e5;
    font-weight: 600;
    text-decoration: underline;
    word-break: break-all;
}
:global(html.dark) .terms-prose :deep(a) {
    color: #818cf8;
}
.terms-prose :deep(strong),
.terms-prose :deep(b) {
    font-weight: 700;
    color: #0f172a;
}
:global(html.dark) .terms-prose :deep(strong),
:global(html.dark) .terms-prose :deep(b) {
    color: #f1f5f9;
}
.terms-prose :deep(mark.terms-hl) {
    background-color: #fde68a;
    color: #78350f;
    padding: 0.05rem 0.25rem;
    border-radius: 0.3rem;
    font-weight: 700;
}
:global(html.dark) .terms-prose :deep(mark.terms-hl) {
    background-color: rgba(245, 158, 11, 0.32);
    color: #fef3c7;
}
</style>
