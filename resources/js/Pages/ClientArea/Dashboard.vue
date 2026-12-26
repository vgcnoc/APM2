<template>
    <Head title="Reseller Dashboard" />

    <ClientAreaLayout>
        <div class="space-y-6 pb-10">
            <!-- Executive Partner Welcome Header -->
            <div class="relative overflow-hidden rounded-2xl bg-white dark:bg-slate-900/85 border border-slate-200/80 dark:border-slate-700/70 px-5 py-4 sm:px-6 sm:py-5 shadow-xs">
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-indigo-500 via-violet-500 to-emerald-500 opacity-80"></div>
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30">
                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Reseller Aktif
                            </span>
                            <span v-if="is_master" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-extrabold bg-gradient-to-r from-amber-500 to-yellow-500 text-slate-950 shadow-xs tracking-wide uppercase">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                {{ partnerDisplayLabel }}
                            </span>
                            <span v-else class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-200/80 dark:border-sky-500/30">
                                {{ partnerDisplayLabel }}
                            </span>
                            <span v-if="!is_master && reseller.master" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                Binaan: {{ reseller.master.customer?.name || reseller.master.user?.name }}
                            </span>
                            <span class="inline-flex items-center gap-1.5 text-[11px] font-bold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-500/15 px-2.5 py-0.5 rounded-full border border-indigo-200/70 dark:border-indigo-500/30">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18m-18 0v1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                {{ reseller.outlet_name || reseller.customer?.name || $page.props.auth.user.name }}
                            </span>
                            <span class="hidden sm:inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-500 dark:text-slate-300 bg-slate-50 dark:bg-slate-800/80 border border-slate-200/80 dark:border-slate-700/80 px-2.5 py-0.5 rounded-full">
                                <svg class="w-3.5 h-3.5 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                {{ new Date().toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) }}
                            </span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">
                            Selamat Datang, {{ reseller.customer?.name || $page.props.auth.user.name }}
                        </h1>
                        <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Kelola stok voucher, pantau saldo modal, transaksi loket, dan komisi mitra secara realtime.
                        </p>
                    </div>

                    <div class="flex flex-wrap sm:flex-nowrap items-center gap-2 shrink-0">
                        <Link
                            v-if="affiliate_summary"
                            href="/affiliate/booking/create"
                            class="bg-gradient-to-r from-violet-600 to-indigo-600 hover:from-violet-500 hover:to-indigo-500 text-white rounded-xl px-4 py-2.5 text-xs font-bold shadow-md shadow-violet-500/20 flex items-center gap-1.5 transition-all active:scale-95 cursor-pointer whitespace-nowrap"
                            title="Daftarkan atau booking pelanggan internet baru dan dapatkan komisi affiliate"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            <span>Booking Pelanggan</span>
                        </Link>
                        <button
                            v-if="official_credential"
                            type="button"
                            @click="openCredentialModal('idcard')"
                            class="bg-sky-50 hover:bg-sky-100 dark:bg-sky-500/15 dark:hover:bg-sky-500/25 border border-sky-200/80 dark:border-sky-500/30 text-sky-700 dark:text-sky-300 rounded-xl px-3.5 py-2.5 text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap"
                            title="Lihat & unduh ID Card Mitra Resmi serta Surat Penunjukan Mitra Resmi"
                        >
                            <svg class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2"/></svg>
                            <span>ID Card &amp; Surat Resmi</span>
                        </button>
                        <button
                            v-if="official_credential"
                            type="button"
                            @click="openCredentialModal('banner')"
                            class="bg-purple-50 hover:bg-purple-100 dark:bg-purple-500/15 dark:hover:bg-purple-500/25 border border-purple-200/80 dark:border-purple-500/30 text-purple-700 dark:text-purple-300 rounded-xl px-3.5 py-2.5 text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap"
                            title="Preview & unduh Banner Spanduk Cetak Ultra-HD otomatis sesuai status & produk Anda"
                        >
                            <svg class="w-4 h-4 text-purple-600 dark:text-purple-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                            <span>Banner Spanduk</span>
                        </button>
                        <button
                            v-if="voucher_policy_notice?.enabled"
                            type="button"
                            @click="openVoucherPolicyModal"
                            class="bg-amber-50 hover:bg-amber-100 dark:bg-amber-500/15 dark:hover:bg-amber-500/25 border border-amber-200/80 dark:border-amber-500/30 text-amber-800 dark:text-amber-300 rounded-xl px-3.5 py-2.5 text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap"
                            title="Baca pengumuman resmi kebijakan voucher & info upgrade level mitra"
                        >
                            <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                            <span>Pengumuman</span>
                        </button>
                        <button
                            type="button"
                            @click="openTutorialModal"
                            class="bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-500/15 dark:hover:bg-emerald-500/25 border border-emerald-200/80 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300 rounded-xl px-3.5 py-2.5 text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap"
                            title="Tonton atau download video tutorial lengkap menu, fitur & keuntungan Reseller/Biller"
                        >
                            <svg class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                            <span>Video Tutorial</span>
                        </button>
                        <button
                            type="button"
                            @click="openOutletModal"
                            class="bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/80 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl px-3.5 py-2.5 text-xs font-bold shadow-2xs flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap"
                            title="Atur nama konter/outlet yang tampil pada kartu voucher"
                        >
                            <svg class="w-4 h-4 text-indigo-500 dark:text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18m-18 0v1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                            <span>{{ reseller.outlet_name ? 'Ubah Nama Konter' : 'Atur Nama Konter' }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Alert Banner Jika Ada Kasbon Belum Lunas -->
            <div v-if="total_unpaid_kasbon > 0" class="bg-white dark:bg-slate-900 border border-rose-200/80 dark:border-rose-500/35 border-l-4 border-l-rose-500 rounded-2xl p-4 sm:p-5 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm animate-fade-in-up">
                <div class="flex items-start sm:items-center gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-rose-50 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border border-rose-200/70 dark:border-rose-500/30 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h4 class="text-sm font-extrabold text-slate-900 dark:text-white">Tagihan Kasbon Saldo Belum Lunas</h4>
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-rose-100 dark:bg-rose-500/20 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 uppercase tracking-wide">Perlu Disetor</span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-300 mt-0.5">
                            Total tagihan kasbon yang belum dibayar: <strong class="font-extrabold text-rose-600 dark:text-rose-400 tabular-nums">Rp {{ Number(total_unpaid_kasbon).toLocaleString('id-ID') }}</strong>. Mohon segera setorkan ke kolektor atau kasir kantor.
                        </p>
                    </div>
                </div>
                <button @click="showKasbonModal = true" class="px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition shadow-sm whitespace-nowrap cursor-pointer flex items-center gap-1.5 shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                    Lihat Rincian Kasbon
                </button>
            </div>

            <!-- MASTER BILLER & DISTRIBUTOR HUB (Khusus Master Reseller) -->
            <div v-if="is_master" class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-indigo-950 to-slate-900 rounded-3xl border border-amber-400/25 shadow-2xl text-white">
                <!-- Luminous Top Hairline & Ambient Glow -->
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-amber-400 via-yellow-300/70 to-indigo-400/30"></div>
                <div class="pointer-events-none absolute -top-24 -right-24 w-72 h-72 rounded-full bg-amber-400/10 blur-3xl"></div>
                <div class="pointer-events-none absolute -bottom-24 -left-24 w-72 h-72 rounded-full bg-indigo-500/15 blur-3xl"></div>

                <div class="relative p-5 sm:p-6">
                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-5 pb-5 border-b border-white/10">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-amber-400 via-yellow-400 to-amber-500 text-slate-950 flex items-center justify-center shadow-lg shadow-amber-500/25 ring-4 ring-amber-400/15 shrink-0">
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h2 class="text-base sm:text-lg font-extrabold tracking-tight text-white">Pusat Distributor &amp; {{ partnerDisplayLabel }}</h2>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-amber-400/15 text-amber-300 border border-amber-400/35">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-400"></span>
                                        Royalti +Rp {{ Number(override_fee_amount ?? 500).toLocaleString('id-ID') }}/Tagihan
                                    </span>
                                    <span v-if="masterTransferFeeActive" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-400/15 text-emerald-300 border border-emerald-400/35">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-400"></span>
                                        Fee Isi Saldo +{{ master_transfer_fee_config?.label }}
                                    </span>
                                </div>
                                <p class="text-xs sm:text-[13px] text-slate-300/90 mt-1 max-w-2xl leading-relaxed">
                                    Salurkan saldo modal ke reseller &amp; loket level bawah secara instan (P2P)<span v-if="masterTransferFeeActive"> dengan bonus fee isi saldo <strong class="text-emerald-300">{{ master_transfer_fee_config?.label }}</strong> langsung masuk dompet</span>, plus royalti pasif otomatis setiap kali downline melunasi tagihan pelanggan.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="openRegisterDownlineModal()"
                                class="px-4 py-2.5 bg-gradient-to-r from-emerald-400 to-teal-400 hover:from-emerald-300 hover:to-teal-300 text-slate-950 rounded-xl text-xs font-extrabold shadow-lg shadow-emerald-500/20 transition-all active:scale-95 flex items-center gap-2 cursor-pointer"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                <span>+ Daftarkan Mitra Binaan</span>
                            </button>
                            <button
                                type="button"
                                @click="openTransferModal()"
                                class="px-4 py-2.5 bg-gradient-to-r from-amber-400 to-yellow-400 hover:from-amber-300 hover:to-yellow-300 text-slate-950 rounded-xl text-xs font-extrabold shadow-lg shadow-amber-500/20 transition-all active:scale-95 flex items-center gap-2 cursor-pointer"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                <span>Transfer Saldo ke Sub-Reseller</span>
                            </button>
                            <Link
                                href="/client-area/billing?tab=mutations"
                                class="px-3.5 py-2.5 bg-white/[0.08] hover:bg-white/[0.14] border border-white/15 text-white rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer"
                            >
                                <svg class="w-4 h-4 text-sky-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                                <span>Mutasi &amp; Royalti</span>
                            </Link>
                            <button
                                type="button"
                                @click="showDownlinesPanel = !showDownlinesPanel"
                                class="px-3.5 py-2.5 bg-white/[0.08] hover:bg-white/[0.14] border border-white/15 text-white rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer"
                            >
                                <svg class="w-4 h-4 text-indigo-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>{{ showDownlinesPanel ? 'Tutup' : 'Daftar' }} Loket Binaan ({{ downlines.length }})</span>
                            </button>
                        </div>
                    </div>

                    <!-- 4 Master Grid Cards: Kode Referral + 3 Statistik Jaringan -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 mt-5">
                        <!-- Kode Referral Master -->
                        <div class="bg-white/[0.05] hover:bg-white/[0.08] backdrop-blur-md rounded-2xl p-4 border border-amber-400/30 transition-all flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-[10.5px] font-bold uppercase tracking-wider text-amber-300">Kode Referral Master</span>
                                <span class="w-7 h-7 rounded-lg bg-amber-400/15 text-amber-300 flex items-center justify-center">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                                </span>
                            </div>
                            <div class="font-mono text-xl font-black tracking-wider text-amber-300 my-1">
                                {{ reseller.referral_code || '-' }}
                            </div>
                            <div class="flex items-center gap-1.5 mt-2.5">
                                <button
                                    type="button"
                                    @click="copyReferralCode"
                                    class="flex-1 py-1.5 px-2 bg-amber-400/20 hover:bg-amber-400/30 border border-amber-400/35 rounded-lg text-[11px] font-bold text-amber-200 transition cursor-pointer text-center"
                                >
                                    Salin Kode
                                </button>
                                <button
                                    type="button"
                                    @click="copyRegistrationLink"
                                    class="flex-1 py-1.5 px-2 bg-white/10 hover:bg-white/20 border border-white/15 rounded-lg text-[11px] font-bold text-white transition cursor-pointer text-center"
                                >
                                    Link Daftar
                                </button>
                                <button
                                    type="button"
                                    @click="shareReferralWhatsApp"
                                    title="Bagikan undangan loket via WhatsApp"
                                    class="py-1.5 px-2.5 bg-emerald-500/25 hover:bg-emerald-500/40 border border-emerald-400/35 rounded-lg text-[11px] font-bold text-emerald-300 transition cursor-pointer"
                                >
                                    WA
                                </button>
                            </div>
                        </div>

                        <!-- Total Royalti & Fee Master -->
                        <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-white/10 transition-all flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-300">Total Royalti &amp; Fee</span>
                                <span class="w-8 h-8 rounded-xl bg-emerald-500/15 text-emerald-300 border border-emerald-400/20 flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                </span>
                            </div>
                            <div class="text-xl font-extrabold text-emerald-400 tracking-tight tabular-nums my-1">
                                Rp {{ Number((total_override_royalty || 0) + (total_transfer_fee || 0)).toLocaleString('id-ID') }}
                            </div>
                            <p class="text-[10.5px] text-slate-400 leading-snug">
                                Royalti: <span class="text-slate-200 font-mono">Rp {{ Number(total_override_royalty || 0).toLocaleString('id-ID') }}</span> • Fee Isi Saldo: <span class="text-emerald-300 font-mono">Rp {{ Number(total_transfer_fee || 0).toLocaleString('id-ID') }}</span>
                            </p>
                        </div>

                        <!-- Loket Binaan Aktif -->
                        <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-white/10 transition-all flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-300">Loket Binaan Aktif</span>
                                <span class="w-8 h-8 rounded-xl bg-indigo-500/15 text-indigo-300 border border-indigo-400/20 flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18m-18 0v1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1m0 1a3 3 0 006 0v-1M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                </span>
                            </div>
                            <div class="flex items-baseline gap-2 my-1">
                                <span class="text-2xl font-extrabold text-white tabular-nums">{{ downlines.length }}</span>
                                <span class="text-xs font-semibold text-indigo-300">Sub-Reseller</span>
                            </div>
                            <p class="text-[11px] text-slate-400">Terhubung ke kode referral Anda</p>
                        </div>

                        <!-- Total Saldo di Jaringan Loket -->
                        <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-white/10 transition-all flex flex-col justify-between">
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-300">Saldo Jaringan Binaan</span>
                                <span class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-300 border border-sky-400/20 flex items-center justify-center">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/></svg>
                                </span>
                            </div>
                            <div class="text-xl font-extrabold text-sky-300 tracking-tight tabular-nums my-1">
                                Rp {{ Number(total_downlines_balance || 0).toLocaleString('id-ID') }}
                            </div>
                            <p class="text-[11px] text-slate-400">Akumulasi sisa saldo seluruh downline</p>
                        </div>
                    </div>
                </div>

                <!-- Panel Tabel Jaringan Loket Binaan -->
                <div v-if="showDownlinesPanel" class="relative bg-slate-950/70 border-t border-white/10 p-5 sm:p-6">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
                        <div>
                            <h3 class="text-sm font-bold text-white flex items-center gap-2">
                                <svg class="w-4 h-4 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                <span>Jaringan Loket Binaan Saya</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/20 text-amber-300">{{ downlines.length }} Loket</span>
                            </h3>
                            <p class="text-xs text-slate-400 mt-0.5">Pantau tipe kemitraan &amp; sisa saldo loket warung binaan Anda agar tidak kehabisan modal transaksi.</p>
                        </div>
                        <button
                            type="button"
                            @click="openRegisterDownlineModal()"
                            class="px-3.5 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded-xl text-xs font-extrabold transition flex items-center gap-1.5 self-start sm:self-auto cursor-pointer"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.3" d="M12 4v16m8-8H4"/></svg>
                            <span>Daftarkan Mitra Baru</span>
                        </button>
                    </div>

                    <div v-if="downlines.length > 0" class="overflow-x-auto rounded-2xl border border-white/10">
                        <table class="min-w-full divide-y divide-white/10 text-left text-xs">
                            <thead class="bg-white/5 text-slate-300 uppercase font-bold tracking-wider text-[10px]">
                                <tr>
                                    <th class="px-4 py-3">Nama Loket / Sub-Mitra</th>
                                    <th class="px-4 py-3">Tipe Mitra</th>
                                    <th class="px-4 py-3">Kontak WA</th>
                                    <th class="px-4 py-3">Alamat Usaha</th>
                                    <th class="px-4 py-3">Sisa Saldo Loket</th>
                                    <th class="px-4 py-3">Terdaftar</th>
                                    <th class="px-4 py-3 text-right">Distribusi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                <tr v-for="dl in downlines" :key="dl.id" class="hover:bg-white/5 transition-colors">
                                    <td class="px-4 py-3 font-bold text-white whitespace-nowrap">
                                        <div class="flex items-center gap-2.5">
                                            <span class="w-7 h-7 rounded-lg bg-indigo-500/20 text-indigo-300 flex items-center justify-center shrink-0">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                            </span>
                                            <div>
                                                <div class="text-white font-bold">{{ dl.name }}</div>
                                                <div v-if="dl.email && dl.email !== '-'" class="text-[10.5px] font-normal text-slate-400">{{ dl.email }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <span
                                            v-if="dl.partner_type === 'biller_reseller'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-purple-500/20 text-purple-200 border border-purple-400/30"
                                        >
                                            🌟 Reseller + Biller
                                        </span>
                                        <span
                                            v-else-if="dl.partner_type === 'biller'"
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-sky-500/20 text-sky-200 border border-sky-400/30"
                                        >
                                            💳 Loket Biller
                                        </span>
                                        <span
                                            v-else
                                            class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-emerald-500/20 text-emerald-200 border border-emerald-400/30"
                                        >
                                            🎫 Reseller Voucher
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-300">
                                        <div class="flex items-center gap-2">
                                            <span class="tabular-nums">{{ dl.phone || '-' }}</span>
                                            <a
                                                v-if="dl.phone"
                                                :href="`https://wa.me/${formatWaPhone(dl.phone)}`"
                                                target="_blank"
                                                class="px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 hover:bg-emerald-500/30 font-bold text-[10px]"
                                            >
                                                Chat WA
                                            </a>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-slate-400 max-w-xs truncate">
                                        {{ dl.address || '-' }}
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap font-mono font-bold tabular-nums" :class="dl.balance < 50000 ? 'text-rose-400' : 'text-emerald-400'">
                                        Rp {{ Number(dl.balance || 0).toLocaleString('id-ID') }}
                                        <span v-if="dl.balance < 50000" class="ml-1 px-1.5 py-0.5 rounded bg-rose-500/20 text-rose-300 text-[9px] font-sans">Tipis</span>
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-slate-400">
                                        {{ dl.created_at }}
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap text-right">
                                        <button
                                            type="button"
                                            @click="openTransferModal(dl.id)"
                                            class="px-3 py-1.5 bg-amber-400 hover:bg-amber-300 text-slate-950 rounded-lg text-[11px] font-extrabold transition cursor-pointer"
                                        >
                                            + Kirim Saldo
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-else class="py-8 px-4 text-center rounded-2xl border border-dashed border-white/15 bg-white/[0.03]">
                        <div class="w-11 h-11 rounded-2xl bg-white/10 text-amber-300 flex items-center justify-center mx-auto mb-2.5">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                        </div>
                        <p class="text-xs font-bold text-white">Belum ada loket binaan terdaftar</p>
                        <p class="text-[11px] text-slate-400 mt-1 max-w-md mx-auto">
                            Daftarkan langsung akun Reseller, Reseller + Biller, atau Loket Biller secara mandiri (langsung aktif), atau bagikan kode referral <strong class="text-amber-300 font-mono">{{ reseller.referral_code }}</strong>.
                        </p>
                        <button
                            type="button"
                            @click="openRegisterDownlineModal()"
                            class="mt-3.5 inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded-xl text-xs font-extrabold transition cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                            <span>Daftarkan Mitra Binaan Pertama</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- BANNER AUTO KEUNTUNGAN MASING-MASING AKUN MITRA (100% Sinkron Pengaturan) -->
            <div
                id="partner-benefit-banner-section"
                v-if="benefit_banner?.enabled && benefitTiers.length > 0"
                class="relative overflow-hidden rounded-3xl bg-white dark:bg-slate-900/90 border border-slate-200/85 dark:border-slate-700/75 shadow-sm transition-all"
            >
                <!-- Dynamic Accent Top Hairline -->
                <div
                    class="absolute inset-x-0 top-0 h-[3px] transition-all duration-300"
                    :class="benefitAccentBarClass"
                ></div>

                <div class="p-4 sm:p-5 space-y-4">
                    <!-- Header Bar -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="flex items-start sm:items-center gap-3 min-w-0">
                            <div
                                class="w-10 h-10 rounded-2xl flex items-center justify-center shrink-0 border shadow-xs transition-colors"
                                :class="benefitHeaderIconClass"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-sm sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">
                                        Keuntungan &amp; Jenjang Akun Mitra
                                    </h3>
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
                                        Akun Anda: {{ currentBenefitTier?.label || partnerDisplayLabel }}
                                    </span>
                                </div>
                                <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug">
                                    Klik tiap jenjang untuk membandingkan keuntungan, minimal modal, fee loket, hingga bonus distribusi.
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <button
                                type="button"
                                @click="handleDownloadAllTiersBanner"
                                class="px-3.5 py-1.5 rounded-xl text-[11px] font-extrabold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition cursor-pointer flex items-center gap-1.5"
                                title="Download banner PNG HD lengkap berisi keuntungan semua 4 jenis akun mitra"
                            >
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                <span>Download Banner (4 Akun)</span>
                            </button>
                            <button
                                type="button"
                                @click="toggleBenefitBanner"
                                class="px-3 py-1.5 rounded-xl text-[11px] font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-600 dark:text-slate-300 transition cursor-pointer flex items-center gap-1.5"
                            >
                                <span>{{ benefitBannerCollapsed ? 'Tampilkan Detail' : 'Ringkas' }}</span>
                                <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="benefitBannerCollapsed ? '' : 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Optional Promo / Announcement Ribbon -->
                    <div
                        v-if="!benefitBannerCollapsed && benefit_banner?.promo_text"
                        class="px-3.5 py-2.5 rounded-2xl bg-gradient-to-r from-amber-50 via-yellow-50/70 to-emerald-50/60 dark:from-amber-500/15 dark:via-yellow-500/10 dark:to-emerald-500/10 border border-amber-200/80 dark:border-amber-500/30 flex items-center gap-2.5 text-xs text-amber-950 dark:text-amber-200"
                    >
                        <span class="px-2 py-0.5 rounded-md bg-amber-400 text-slate-950 text-[10px] font-black uppercase tracking-wider shrink-0">Promo</span>
                        <span class="font-semibold leading-snug">{{ benefit_banner.promo_text }}</span>
                    </div>

                    <!-- Body (Collapsible) -->
                    <template v-if="!benefitBannerCollapsed && selectedBenefitTier">
                        <!-- 4-Tier Interactive Switcher -->
                        <div class="grid grid-cols-2 lg:grid-cols-4 gap-2">
                            <button
                                v-for="tier in benefitTiers"
                                :key="tier.type"
                                type="button"
                                @click="selectedBenefitType = tier.type"
                                class="relative text-left p-3 rounded-2xl border-2 transition-all cursor-pointer group"
                                :class="getBenefitTabClass(tier)"
                            >
                                <div class="flex items-center justify-between gap-1.5 mb-1">
                                    <span class="text-[10px] font-extrabold uppercase tracking-wider opacity-75">Level {{ tier.rank }}</span>
                                    <span
                                        v-if="tier.type === currentBenefitType"
                                        class="px-1.5 py-0.5 rounded-md text-[9.5px] font-black uppercase tracking-wide bg-emerald-500 text-white shadow-2xs"
                                    >
                                        Aktif
                                    </span>
                                    <span
                                        v-else-if="tier.rank > (currentBenefitTier?.rank || 1)"
                                        class="px-1.5 py-0.5 rounded-md text-[9.5px] font-bold bg-slate-200/80 dark:bg-slate-700 text-slate-600 dark:text-slate-300"
                                    >
                                        Upgrade
                                    </span>
                                </div>
                                <div class="text-xs sm:text-[13px] font-black truncate text-slate-900 dark:text-white">
                                    {{ tier.label }}
                                </div>
                                <div class="text-[11px] font-bold font-mono mt-0.5 text-slate-600 dark:text-slate-300">
                                    Min. {{ tier.min_deposit_formatted }}
                                </div>
                                <div v-if="tier.repeat_min_deposit_formatted" class="text-[10px] font-semibold font-mono text-purple-700 dark:text-purple-300 mt-0.5">
                                    Lanjutan: {{ tier.repeat_min_deposit_formatted }}
                                </div>
                            </button>
                        </div>

                        <!-- Live Highlight Cards for Selected Tier (4 cols untuk 4 kartu, 3x2 untuk 6 kartu Master Biller) -->
                        <div
                            class="grid grid-cols-1 sm:grid-cols-2 gap-3"
                            :class="(selectedBenefitTier.highlights?.length || 0) > 4 ? 'lg:grid-cols-3' : 'lg:grid-cols-4'"
                        >
                            <div
                                v-for="item in selectedBenefitTier.highlights"
                                :key="item.key"
                                class="p-3.5 rounded-2xl bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700/70 hover:border-indigo-300 dark:hover:border-indigo-500/40 transition-all flex flex-col justify-between"
                            >
                                <div>
                                    <div class="flex items-center justify-between gap-2 mb-1.5">
                                        <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                            {{ item.title }}
                                        </span>
                                        <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0" :class="benefitCardIconClass">
                                            <svg v-if="item.icon === 'wallet'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                            <svg v-else-if="item.icon === 'refresh'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <svg v-else-if="item.icon === 'user-plus'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                                            <svg v-else-if="item.icon === 'badge'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                            <svg v-else-if="item.icon === 'ticket'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                            <svg v-else-if="item.icon === 'cash'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <svg v-else-if="item.icon === 'gift'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v13m0-13V6a2 2 0 112 2h-2zm0 0V5.5A2.5 2.5 0 109.5 8H12zm-7 4h14M5 12a2 2 0 110-4h14a2 2 0 110 4M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7"/></svg>
                                            <svg v-else-if="item.icon === 'crown'" class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm14 3c0 .6-.4 1-1 1H6c-.6 0-1-.4-1-1v-1h14v1z"/></svg>
                                            <svg v-else-if="item.icon === 'users'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <svg v-else-if="item.icon === 'bolt'" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                            <svg v-else class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z"/></svg>
                                        </span>
                                    </div>
                                    <div class="text-sm font-black text-slate-900 dark:text-white tracking-tight tabular-nums leading-snug">
                                        {{ item.value }}
                                    </div>
                                </div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1.5 leading-relaxed">
                                    {{ item.desc }}
                                </p>
                            </div>
                        </div>

                        <!-- Smart Context Footer & Upgrade CTA -->
                        <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <p class="text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                                <strong class="text-slate-900 dark:text-white">{{ selectedBenefitTier.label }}:</strong>
                                {{ selectedBenefitTier.tagline }}
                            </p>

                            <div class="flex flex-wrap items-center gap-2 shrink-0">
                                <!-- Jika sedang melihat level yang lebih tinggi dari level akun sekarang -->
                                <a
                                    v-if="selectedBenefitTier.rank > (currentBenefitTier?.rank || 1) && upgradeWaUrl"
                                    :href="upgradeWaUrl"
                                    target="_blank"
                                    rel="noopener"
                                    class="px-4 py-2 rounded-xl text-xs font-extrabold bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white shadow-sm transition-all active:scale-95 inline-flex items-center gap-1.5"
                                >
                                    <span>Ajukan Upgrade ke {{ selectedBenefitTier.label }} via WA</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </a>

                                <!-- Jika sedang melihat level aktifnya sendiri & masih ada level di atasnya -->
                                <button
                                    v-else-if="selectedBenefitTier.type === currentBenefitType && nextUpgradeTier"
                                    type="button"
                                    @click="selectedBenefitType = nextUpgradeTier.type"
                                    class="px-3.5 py-2 rounded-xl text-xs font-extrabold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition cursor-pointer inline-flex items-center gap-1.5"
                                >
                                    <span>Lihat Keuntungan {{ nextUpgradeTier.label }}</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </button>

                                <!-- Jika sudah Master Biller (Level Tertinggi) -->
                                <span
                                    v-else-if="selectedBenefitTier.type === currentBenefitType && !nextUpgradeTier"
                                    class="px-3 py-1.5 rounded-xl text-[11px] font-extrabold bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30 inline-flex items-center gap-1.5"
                                >
                                    <span>👑 Level Tertinggi — Seluruh Fasilitas &amp; Bonus Aktif</span>
                                </span>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <!-- 4 Executive Fintech KPI Cards -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-5">
                <!-- 1. Sisa Saldo Modal -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md hover:border-blue-300 dark:hover:border-blue-500/50 transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-sky-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sisa Saldo Modal</span>
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-baseline gap-1 min-w-0">
                                <span class="text-xs font-bold text-slate-400">Rp</span>
                                <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums truncate">{{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <button @click="openTopUpModal()" class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-[11px] font-bold shadow-xs transition-all active:scale-95 cursor-pointer flex items-center gap-1 shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Isi Saldo
                            </button>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                        <template v-if="canSellVouchers && canPayBills">
                            Saldo modal loket &amp; cetak voucher
                        </template>
                        <template v-else-if="canPayBills && !canSellVouchers">
                            Saldo modal loket pembayaran tagihan
                        </template>
                        <template v-else-if="canSellVouchers && !canPayBills">
                            Saldo aktif cetak voucher
                        </template>
                        <template v-else>
                            Saldo deposit mitra
                        </template>
                    </p>
                </div>

                <!-- 2. Tagihan Kasbon Saldo -->
                <div :class="total_unpaid_kasbon > 0 ? 'bg-rose-50/40 dark:bg-rose-950/25 border-rose-200/80 dark:border-rose-500/40 hover:border-rose-300' : 'bg-white dark:bg-slate-900/90 border-slate-200/80 dark:border-slate-700/70 hover:border-emerald-300 dark:hover:border-emerald-500/40'" class="relative overflow-hidden rounded-2xl border p-5 shadow-xs hover:shadow-md transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r" :class="total_unpaid_kasbon > 0 ? 'from-rose-500 via-red-500 to-amber-500' : 'from-emerald-500 via-teal-500 to-cyan-400'"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider" :class="total_unpaid_kasbon > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400'">Hutang Kasbon</span>
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center border group-hover:scale-105 transition-transform" :class="total_unpaid_kasbon > 0 ? 'bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-500/30' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-100 dark:border-emerald-500/25'">
                                <svg v-if="total_unpaid_kasbon > 0" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline justify-between gap-2">
                            <div class="flex items-baseline gap-1 min-w-0">
                                <span class="text-xs font-bold" :class="total_unpaid_kasbon > 0 ? 'text-rose-400' : 'text-slate-400'">Rp</span>
                                <span class="text-xl sm:text-2xl font-extrabold tracking-tight tabular-nums truncate" :class="total_unpaid_kasbon > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">{{ Number(total_unpaid_kasbon || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <button v-if="total_unpaid_kasbon > 0" @click="showKasbonModal = true" class="text-[11px] font-bold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer shrink-0">
                                Rincian &rarr;
                            </button>
                        </div>
                    </div>
                    <p class="text-[11.5px] mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5" :class="total_unpaid_kasbon > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400'">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="total_unpaid_kasbon > 0 ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500'"></span>
                        {{ total_unpaid_kasbon > 0 ? 'Belum lunas (wajib setor)' : 'Tidak ada tunggakan kasbon' }}
                    </p>
                </div>

                <!-- 3. Stok Voucher (Jika Jual Voucher Aktif) -->
                <div v-if="canSellVouchers" class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md hover:border-amber-300 dark:hover:border-amber-500/40 transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-amber-400 via-orange-400 to-yellow-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Stok Voucher</span>
                            <div class="w-10 h-10 rounded-xl bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center border border-amber-100 dark:border-amber-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums">{{ available_count || 0 }}</span>
                            <span class="text-[11px] font-bold text-amber-700 dark:text-amber-300 bg-amber-50 dark:bg-amber-500/15 px-2 py-0.5 rounded-md border border-amber-200/70 dark:border-amber-500/30">Keping</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500 shrink-0"></span>
                        Voucher siap dijual &amp; dicetak
                    </p>
                </div>

                <!-- Alternatif Card 3: Status Layanan Loket Bayar (Jika Voucher Belum Dibuka) -->
                <div v-else class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-emerald-200/80 dark:border-emerald-500/30 p-5 shadow-xs hover:shadow-md transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 to-teal-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Status Loket Bayar</span>
                            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-xl sm:text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight">{{ canPayBills ? 'AKTIF' : 'NONAKTIF' }}</span>
                            <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 px-2 py-0.5 rounded-md border border-emerald-200/80 dark:border-emerald-500/30">Resmi</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse shrink-0"></span>
                        Terima bayar tagihan pelanggan ISP
                    </p>
                </div>

                <!-- 4. Keuntungan Bersih Voucher (Laba) (Jika Jual Voucher Aktif) -->
                <div v-if="canSellVouchers" class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-emerald-200/80 dark:border-emerald-500/35 p-5 shadow-xs hover:shadow-md hover:border-emerald-400/60 transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-emerald-500 via-teal-400 to-emerald-400"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Keuntungan Bersih</span>
                            <div class="w-10 h-10 rounded-xl bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 flex items-center justify-center border border-emerald-100 dark:border-emerald-500/25 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-1">
                            <span class="text-xs font-bold text-slate-400">Rp</span>
                            <span class="text-xl sm:text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight tabular-nums">{{ Number(total_margin || 0).toLocaleString('id-ID') }}</span>
                        </div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center justify-between text-[11.5px]">
                        <span class="text-slate-500 dark:text-slate-400">Omzet Terjual:</span>
                        <span class="font-bold text-slate-800 dark:text-slate-200 font-mono tabular-nums">Rp {{ Number(income || 0).toLocaleString('id-ID') }}</span>
                    </div>
                </div>

                <!-- Alternatif Card 4: Fitur Penjualan Voucher (Jika Belum Dibuka) -->
                <div v-else class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 shadow-xs hover:shadow-md transition-all duration-200 group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-slate-300 to-slate-400 dark:from-slate-700 dark:to-slate-600"></div>
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jual Voucher Hotspot</span>
                            <div class="w-10 h-10 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-500 dark:text-slate-400 flex items-center justify-center border border-slate-200 dark:border-slate-700 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex items-baseline gap-2">
                            <span class="text-lg font-extrabold text-amber-600 dark:text-amber-400 tracking-tight">Belum Dibuka</span>
                            <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded border border-slate-200 dark:border-slate-700">Off</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800">
                        Hubungi admin ISP jika ingin jualan voucher
                    </p>
                </div>
            </div>

            <!-- HUB PROGRAM MITRA AFFILIATE & BOOKING PELANGGAN -->
            <div v-if="affiliate_summary" class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-violet-950/95 to-indigo-950 rounded-3xl border border-violet-400/25 shadow-xl text-white p-5 sm:p-6">
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-violet-400 via-fuchsia-400/70 to-emerald-400/40"></div>
                <div class="pointer-events-none absolute -top-24 -right-20 w-64 h-64 rounded-full bg-fuchsia-500/10 blur-3xl"></div>

                <div class="relative flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 pb-5 border-b border-white/10">
                    <div class="flex items-start gap-3.5">
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-violet-500 to-fuchsia-500 text-white flex items-center justify-center shadow-lg shadow-violet-500/25 ring-4 ring-violet-400/15 shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <h2 class="text-base sm:text-lg font-extrabold tracking-tight text-white">Program Mitra Affiliate &amp; Booking Pelanggan</h2>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-emerald-400/15 text-emerald-300 border border-emerald-400/30">
                                    Booking +Rp {{ Number(affiliate_summary.booking_commission_rate || 35000).toLocaleString('id-ID') }}
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-violet-400/15 text-violet-200 border border-violet-400/30">
                                    Bulanan +Rp {{ Number(affiliate_summary.monthly_commission_rate || 5000).toLocaleString('id-ID') }}/bln
                                </span>
                            </div>
                            <p class="text-xs sm:text-[13px] text-slate-300/90 mt-1 max-w-2xl leading-relaxed">
                                Daftarkan calon pelanggan pasang WiFi/internet rumah baru sebagai mitra affiliate. Komisi otomatis masuk ke dompet affiliate setelah pelanggan aktif &amp; dapat ditarik ke rekening Anda.
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <button
                            v-if="affiliate_summary.is_profile_active !== false"
                            type="button"
                            @click="showAffiliateDownlineModal = true"
                            class="px-4 py-2.5 bg-gradient-to-r from-emerald-400 to-teal-400 hover:from-emerald-300 hover:to-teal-300 text-slate-950 rounded-xl text-xs font-extrabold shadow-lg shadow-emerald-500/20 transition-all active:scale-95 flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            <span>+ Daftarkan Downline Affiliate</span>
                        </button>
                        <Link
                            href="/affiliate/booking/create"
                            class="px-4 py-2.5 bg-gradient-to-r from-violet-500 to-fuchsia-500 hover:from-violet-400 hover:to-fuchsia-400 text-white rounded-xl text-xs font-extrabold shadow-lg shadow-violet-500/25 transition-all active:scale-95 flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                            <span>Booking Pelanggan Baru</span>
                        </Link>
                        <Link
                            href="/affiliate/dashboard"
                            class="px-3.5 py-2.5 bg-white/[0.08] hover:bg-white/[0.14] border border-white/15 text-white rounded-xl text-xs font-bold transition-all flex items-center gap-1.5 cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-emerald-300 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Portal &amp; Komisi Affiliate</span>
                        </Link>
                    </div>
                </div>

                <div class="relative grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 mt-4">
                    <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-white/10 transition-all flex flex-col justify-between">
                        <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-300">Saldo Dompet Komisi Affiliate</span>
                        <div class="text-xl font-extrabold text-emerald-400 tracking-tight tabular-nums my-1">
                            Rp {{ Number(affiliate_summary.balance || 0).toLocaleString('id-ID') }}
                        </div>
                        <p class="text-[11px] text-slate-400 tabular-nums">
                            Akumulasi komisi: Rp {{ Number(affiliate_summary.total_earned || 0).toLocaleString('id-ID') }}
                        </p>
                    </div>

                    <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-white/10 transition-all flex flex-col justify-between">
                        <span class="text-[10.5px] font-bold uppercase tracking-wider text-slate-300">Pelanggan Hasil Booking Anda</span>
                        <div class="flex items-baseline gap-2 my-1">
                            <span class="text-xl font-extrabold text-white tabular-nums">{{ affiliate_summary.booked_count || 0 }}</span>
                            <span class="text-xs font-semibold text-violet-300">Pelanggan ({{ affiliate_summary.active_count || 0 }} Aktif)</span>
                        </div>
                        <p class="text-[11px] text-slate-400">Terhubung otomatis ke akun referral Anda</p>
                    </div>

                    <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-violet-400/25 transition-all flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10.5px] font-bold uppercase tracking-wider text-violet-200">Tim Downline Affiliate</span>
                            <Link href="/affiliate/dashboard?tab=downlines" class="text-[10px] font-bold text-emerald-300 hover:underline">
                                Lihat Tim &rarr;
                            </Link>
                        </div>
                        <div class="flex items-baseline gap-2 my-1">
                            <span class="text-xl font-extrabold text-white tabular-nums">{{ affiliate_summary.total_downlines || 0 }}</span>
                            <span class="text-xs font-semibold text-emerald-300">Mitra (L1: {{ affiliate_summary.downlines_l1_count || 0 }} &bull; L2: {{ affiliate_summary.downlines_l2_count || 0 }})</span>
                        </div>
                        <p class="text-[11px] text-slate-400">
                            Pasif L1 +Rp {{ Number(affiliate_summary.upline_1_rate || 2000).toLocaleString('id-ID') }}/plg/bln
                        </p>
                    </div>

                    <div class="bg-white/[0.04] hover:bg-white/[0.07] rounded-2xl p-4 border border-amber-400/25 transition-all flex flex-col justify-between">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[10.5px] font-bold uppercase tracking-wider text-amber-300">Kode Referral Affiliate</span>
                            <button
                                type="button"
                                @click="copyAffiliateCode"
                                class="px-2.5 py-0.5 rounded-lg bg-amber-400/20 hover:bg-amber-400/30 border border-amber-400/35 text-[10px] font-bold text-amber-200 transition cursor-pointer"
                            >
                                Salin Kode
                            </button>
                        </div>
                        <div class="font-mono text-lg font-black tracking-wider text-amber-300 my-1">
                            {{ affiliate_summary.referral_code || '-' }}
                        </div>
                        <p class="text-[11px] text-slate-400">
                            <span v-if="affiliate_summary.upline_name" class="text-sky-300 font-semibold">Upline: {{ affiliate_summary.upline_name }}</span>
                            <span v-else>Gunakan untuk booking &amp; undang mitra</span>
                        </p>
                    </div>
                </div>

                <div v-if="affiliate_summary.recent_downlines && affiliate_summary.recent_downlines.length > 0" class="relative mt-4 pt-3.5 border-t border-white/10">
                    <div class="flex items-center justify-between gap-2 mb-2.5">
                        <span class="text-[11px] font-extrabold uppercase tracking-wider text-violet-200">
                            Downline Affiliate Level 1 Terbaru Anda
                        </span>
                        <Link href="/affiliate/dashboard?tab=downlines" class="text-[11px] font-bold text-emerald-300 hover:underline">
                            Kelola Jaringan &rarr;
                        </Link>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <div
                            v-for="dl in affiliate_summary.recent_downlines"
                            :key="dl.id"
                            class="px-3 py-1.5 rounded-xl bg-white/[0.05] border border-white/10 text-xs flex items-center gap-2"
                        >
                            <span class="font-bold text-white">{{ dl.name }}</span>
                            <span class="font-mono text-[10.5px] text-amber-300">{{ dl.referral_code }}</span>
                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-400/15 text-emerald-300 font-bold">{{ dl.active_customers }} plg</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- HUB LOKET PEMBAYARAN TAGIHAN BULANAN (Tampil ketika Penjualan Voucher Belum Dibuka & Loket Bayar Aktif) -->
            <div v-if="!canSellVouchers && canPayBills" class="relative overflow-hidden bg-gradient-to-br from-slate-950 via-slate-900 to-indigo-950 rounded-3xl p-6 sm:p-7 text-white shadow-xl border border-emerald-400/25 animate-fade-in">
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-emerald-400 via-teal-400/70 to-indigo-500/30"></div>
                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6 pb-6 border-b border-white/10">
                    <div class="flex items-start gap-4">
                        <div class="w-12 h-12 rounded-2xl bg-gradient-to-br from-emerald-400 to-teal-500 text-slate-950 flex items-center justify-center shadow-lg shadow-emerald-500/20 ring-4 ring-emerald-400/15 shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                        </div>
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded-full text-[10.5px] font-extrabold uppercase tracking-wider bg-emerald-400/15 text-emerald-300 border border-emerald-400/30">
                                    Layanan Utama: Loket Bayar Resmi
                                </span>
                                <span class="px-2.5 py-0.5 rounded-full text-[10.5px] font-bold bg-amber-400/15 text-amber-300 border border-amber-400/30">
                                    Penjualan Voucher Hotspot Belum Dibuka
                                </span>
                            </div>
                            <h2 class="text-lg sm:text-xl font-extrabold tracking-tight text-white mt-1.5">
                                Loket Pembayaran Tagihan Internet Warga
                            </h2>
                            <p class="text-xs sm:text-[13px] text-slate-300 mt-1 max-w-2xl leading-relaxed">
                                Saat ini akun Anda difokuskan untuk melayani pembayaran tagihan bulanan pelanggan internet ISP. Anda dapat memeriksa tagihan dan melunasi invoice pelanggan secara instan menggunakan sisa saldo modal Anda.
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 shrink-0">
                        <Link
                            href="/client-area/biller"
                            class="px-5 py-3 bg-gradient-to-r from-emerald-400 to-teal-400 hover:from-emerald-300 hover:to-teal-300 text-slate-950 rounded-xl text-xs font-extrabold shadow-lg shadow-emerald-500/20 transition-all active:scale-95 flex items-center gap-2 cursor-pointer"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                            <span>Buka Loket Pembayaran Sekarang &rarr;</span>
                        </Link>
                    </div>
                </div>

                <!-- Quick Search Input / Shortcut into Biller -->
                <div class="mt-5 bg-white/[0.04] backdrop-blur-sm p-4 rounded-2xl border border-white/10 flex flex-col sm:flex-row items-center gap-3">
                    <div class="relative flex-1 w-full">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <input
                            v-model="billerQuickQuery"
                            @keyup.enter="goToBillerWithQuery"
                            type="text"
                            placeholder="Cari ID Pelanggan, Nama, No. HP, atau No. Invoice..."
                            class="w-full pl-10 pr-4 py-2.5 bg-white/10 border border-white/15 rounded-xl text-xs text-white placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-emerald-400 focus:bg-white/15"
                        />
                    </div>
                    <button
                        type="button"
                        @click="goToBillerWithQuery"
                        class="w-full sm:w-auto px-5 py-2.5 bg-emerald-400 hover:bg-emerald-300 text-slate-950 rounded-xl text-xs font-extrabold transition cursor-pointer flex items-center justify-center gap-2 shrink-0 shadow-md"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <span>Cek Tagihan</span>
                    </button>
                </div>
            </div>

            <!-- INFO JIKA KEDUA LAYANAN (VOUCHER & LOKET BAYAR) MASIH DITUTUP -->
            <div v-if="!canSellVouchers && !canPayBills" class="rounded-2xl border border-amber-200 dark:border-amber-500/35 border-l-4 border-l-amber-500 bg-amber-50/80 dark:bg-amber-500/10 p-5 sm:p-6 text-amber-950 dark:text-amber-100 shadow-xs">
                <div class="flex items-start gap-3.5">
                    <div class="w-10 h-10 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                    </div>
                    <div>
                        <h3 class="text-sm sm:text-base font-extrabold text-amber-950 dark:text-amber-200">Layanan Mitra Belum Diaktifkan</h3>
                        <p class="text-xs text-amber-800 dark:text-amber-300/90 mt-1 leading-relaxed">
                            Saat ini akses layanan <strong>Jual Voucher Hotspot</strong> maupun <strong>Loket Bayar Tagihan</strong> belum dibuka untuk akun Anda. Silakan hubungi Admin ISP untuk mengaktifkan hak akses layanan yang Anda butuhkan.
                        </p>
                    </div>
                </div>
            </div>

            <div v-if="canSellVouchers" class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-stretch">
                <!-- Generate Voucher Card -->
                <div class="xl:col-span-5 2xl:col-span-4">
                    <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-700/70 flex flex-col h-full">
                        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-violet-500 to-sky-400"></div>
                        <!-- Card Header -->
                        <div class="px-5 pt-5 pb-4 bg-gradient-to-r from-indigo-50/60 via-white to-white dark:from-indigo-950/35 dark:via-slate-900 dark:to-slate-900 border-b border-slate-100 dark:border-slate-800 flex items-start gap-3">
                            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-sm shadow-indigo-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <h2 class="text-[15px] font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">Generator Voucher Hotspot</h2>
                                    <div class="flex items-center gap-1.5 shrink-0">
                                        <button
                                            type="button"
                                            @click="openTutorialModal"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-300 rounded-full border border-emerald-200/80 dark:border-emerald-800 whitespace-nowrap transition-colors cursor-pointer"
                                            title="Tonton atau download video tutorial lengkap menu, fitur & keuntungan Reseller/Biller"
                                        >
                                            <svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                            <span>Video Panduan</span>
                                        </button>
                                        <span class="px-2 py-0.5 text-[10px] font-bold bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 rounded-full border border-indigo-200/80 dark:border-indigo-800 whitespace-nowrap">
                                            Mikrotik / RADIUS
                                        </span>
                                    </div>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">Buat voucher kustom satuan atau cetak massal otomatis</p>
                            </div>
                        </div>

                        <div class="p-5 flex-1 flex flex-col">
                            <!-- Tab Selector (Clean Segmented Control) -->
                            <div class="bg-slate-100 dark:bg-slate-800/80 p-1 rounded-xl grid grid-cols-2 gap-1 mb-5 border border-slate-200/70 dark:border-slate-700/70 shrink-0">
                                <button 
                                    type="button" 
                                    @click="activeGeneratorTab = 'single'"
                                    :class="activeGeneratorTab === 'single' ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-xs ring-1 ring-slate-200/80 dark:ring-slate-700' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'"
                                    class="py-2 px-2.5 rounded-lg flex items-center justify-center gap-2 transition-all cursor-pointer"
                                >
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                    <div class="text-left leading-tight">
                                        <span class="block text-xs font-bold">Single</span>
                                        <span class="block text-[10px] opacity-75">Satuan kustom</span>
                                    </div>
                                </button>
                                <button 
                                    type="button" 
                                    @click="activeGeneratorTab = 'bulk'"
                                    :class="activeGeneratorTab === 'bulk' ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 shadow-xs ring-1 ring-slate-200/80 dark:ring-slate-700' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200'"
                                    class="py-2 px-2.5 rounded-lg flex items-center justify-center gap-2 transition-all cursor-pointer"
                                >
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                    <div class="text-left leading-tight">
                                        <span class="block text-xs font-bold">Massal</span>
                                        <span class="block text-[10px] opacity-75">Batch otomatis</span>
                                    </div>
                                </button>
                            </div>

                            <!-- TAB 1: SINGLE VOUCHER FORM -->
                            <form v-if="activeGeneratorTab === 'single'" @submit.prevent="submitSingleForm" class="space-y-4 flex-1 flex flex-col">
                                <!-- 1. Pilih Profil -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                                        Pilih Profil Paket Hotspot <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <select v-model="singleForm.voucher_profile_id" class="w-full appearance-none bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm font-semibold text-slate-900 dark:text-white px-3.5 py-2.5 pr-10 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all cursor-pointer shadow-2xs" required>
                                            <option value="" disabled>-- Pilih Profil Paket --</option>
                                            <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                                {{ prof.name }} • Durasi: {{ prof.duration || '-' }} • Tarif: Rp{{ Number(prof.price).toLocaleString('id-ID') }}
                                            </option>
                                        </select>
                                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-400">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                        </div>
                                    </div>
                                    <div v-if="singleForm.errors.voucher_profile_id" class="text-rose-500 text-xs mt-1">{{ singleForm.errors.voucher_profile_id }}</div>
                                </div>

                                <!-- 2. Reseller Price Breakdown -->
                                <div v-if="selectedSingleProfile" class="p-3.5 bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 rounded-xl space-y-2 text-xs">
                                    <div class="flex justify-between items-center text-slate-500 dark:text-slate-400">
                                        <span>Tarif Jual Pelanggan</span>
                                        <span class="font-bold text-slate-900 dark:text-white">Rp {{ Number(selectedSingleProfile.price).toLocaleString('id-ID') }}</span>
                                    </div>
                                    <div class="flex justify-between items-center text-slate-500 dark:text-slate-400">
                                        <span>Keuntungan Reseller (Fee)</span>
                                        <span class="font-bold text-emerald-600 dark:text-emerald-400">+Rp {{ Number(selectedSingleProfile.fee_reseller || 0).toLocaleString('id-ID') }}</span>
                                    </div>
                                    <div class="h-px bg-slate-200/80 dark:bg-slate-700 w-full my-1"></div>
                                    <div class="flex justify-between items-center text-xs sm:text-sm">
                                        <span class="font-bold text-slate-700 dark:text-slate-200">Potong Saldo Modal</span>
                                        <span class="font-extrabold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950 border border-indigo-200/80 dark:border-indigo-800 px-2.5 py-0.5 rounded-lg">
                                            Rp {{ Number(getProfileResellerCost(selectedSingleProfile)).toLocaleString('id-ID') }}
                                        </span>
                                    </div>
                                    <div v-if="getProfileResellerCost(selectedSingleProfile) > (reseller.balance || 0)" class="bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 p-2 rounded-lg text-[11px] font-semibold flex items-center gap-1.5 border border-rose-200 dark:border-rose-800/50 mt-1">
                                        <svg class="w-3.5 h-3.5 shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        <span>Saldo tidak cukup (Saldo: Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }})</span>
                                    </div>
                                </div>

                                <!-- 3. Format Kredensial Login -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                                        Format Kredensial Login <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button 
                                            type="button" 
                                            @click="singleForm.login_type = 'username_only'"
                                            :class="singleForm.login_type === 'username_only' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                            class="py-2 px-2.5 rounded-xl border text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                            <span class="truncate">Hanya Username</span>
                                        </button>
                                        <button 
                                            type="button" 
                                            @click="singleForm.login_type = 'username_password'"
                                            :class="singleForm.login_type === 'username_password' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                            class="py-2 px-2.5 rounded-xl border text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                            <span class="truncate">User &amp; Password</span>
                                        </button>
                                    </div>
                                    <p class="mt-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                                        <span v-if="singleForm.login_type === 'username_only'">Mode satu kode: password otomatis sama dengan username.</span>
                                        <span v-else>Mode dua kode: login dengan username dan password terpisah.</span>
                                    </p>
                                </div>

                                <!-- 4. Username & Password Inputs -->
                                <div class="bg-slate-50/90 dark:bg-slate-800/60 p-3.5 rounded-xl border border-slate-200/80 dark:border-slate-700 space-y-3">
                                    <div>
                                        <div class="flex justify-between items-center mb-1">
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                                Username / Kode Login <span class="text-rose-500">*</span>
                                            </label>
                                            <button 
                                                type="button" 
                                                @click="generateRandomUsername"
                                                class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                <span>Acak</span>
                                            </button>
                                        </div>
                                        <input 
                                            v-model="singleForm.username" 
                                            type="text" 
                                            placeholder="VCDCY85" 
                                            class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono font-bold tracking-wider text-sm px-3.5 py-2.5 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 uppercase transition-all" 
                                            required
                                        />
                                        <div v-if="singleForm.errors.username" class="text-rose-500 text-xs mt-1">{{ singleForm.errors.username }}</div>
                                    </div>

                                    <div v-if="singleForm.login_type === 'username_password'">
                                        <div class="flex justify-between items-center mb-1">
                                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                                Password Login <span class="text-rose-500">*</span>
                                            </label>
                                            <button 
                                                type="button" 
                                                @click="generateRandomPassword"
                                                class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                <span>Acak</span>
                                            </button>
                                        </div>
                                        <div class="relative">
                                            <input 
                                                v-model="singleForm.password" 
                                                :type="showSinglePassword ? 'text' : 'password'" 
                                                placeholder="Ketik password..." 
                                                class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono text-sm px-3.5 py-2.5 pr-10 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all" 
                                                required
                                            />
                                            <button 
                                                type="button" 
                                                @click="showSinglePassword = !showSinglePassword"
                                                class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                            >
                                                <svg v-if="!showSinglePassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- 5. Data Pembeli (Opsional) -->
                                <div class="bg-emerald-50/50 dark:bg-emerald-950/20 p-3 rounded-xl border border-emerald-200/70 dark:border-emerald-900/50 space-y-2">
                                    <span class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 flex items-center gap-1.5">
                                        <svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                        Data Pembeli (Opsional)
                                    </span>
                                    <div class="grid grid-cols-2 gap-2">
                                        <input 
                                            v-model="singleForm.buyer_name" 
                                            type="text" 
                                            placeholder="Nama Pembeli" 
                                            class="w-full bg-white dark:bg-slate-900 border border-emerald-200/80 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs px-3 py-2 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500" 
                                        />
                                        <input 
                                            v-model="singleForm.buyer_phone" 
                                            type="text" 
                                            placeholder="No. WhatsApp" 
                                            class="w-full bg-white dark:bg-slate-900 border border-emerald-200/80 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs px-3 py-2 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500" 
                                        />
                                    </div>
                                </div>

                                <!-- Submit Single Button -->
                                <button 
                                    type="submit" 
                                    class="w-full py-3 bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white rounded-xl font-bold text-sm transition-all shadow-sm shadow-indigo-500/20 disabled:opacity-50 disabled:cursor-not-allowed mt-auto flex justify-center items-center gap-2 cursor-pointer"
                                    :disabled="singleForm.processing || !singleForm.voucher_profile_id || !singleForm.username || (getProfileResellerCost(selectedSingleProfile) > (reseller.balance || 0))"
                                >
                                    <svg v-if="singleForm.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    {{ singleForm.processing ? 'Memproses...' : 'Buat 1 Voucher' }}
                                </button>
                            </form>

                            <!-- TAB 2: BULK / MASSAL FORM -->
                            <form v-else @submit.prevent="submitBulkForm" class="space-y-4 flex-1 flex flex-col">
                                <!-- 1. Pilih Profil -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">
                                        Pilih Profil Paket Hotspot <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="relative">
                                        <select v-model="bulkForm.voucher_profile_id" class="w-full appearance-none bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm font-semibold text-slate-900 dark:text-white px-3.5 py-2.5 pr-10 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all cursor-pointer shadow-2xs" required>
                                            <option value="" disabled>-- Pilih Profil Paket --</option>
                                            <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                                {{ prof.name }} • Modal: Rp{{ Number(getProfileResellerCost(prof)).toLocaleString('id-ID') }}
                                            </option>
                                        </select>
                                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-400">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                        </div>
                                    </div>
                                </div>

                                <!-- 2. Jumlah Generate & Quick Picks -->
                                <div>
                                    <div class="flex justify-between items-center gap-2 mb-1.5">
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                                            Jumlah Voucher (Qty) <span class="text-rose-500">*</span>
                                        </label>
                                        <div class="flex items-center gap-1">
                                            <button 
                                                v-for="amt in [10, 25, 50, 100]" 
                                                :key="amt"
                                                type="button" 
                                                @click="bulkForm.amount = amt"
                                                :class="bulkForm.amount === amt ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-indigo-50 hover:text-indigo-700 font-semibold'"
                                                class="px-2 py-0.5 rounded-md text-[11px] border transition-colors cursor-pointer"
                                            >
                                                {{ amt }}
                                            </button>
                                        </div>
                                    </div>
                                    <input 
                                        v-model.number="bulkForm.amount" 
                                        type="number" 
                                        min="1" 
                                        max="500" 
                                        class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-bold text-sm px-3.5 py-2.5 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 shadow-2xs" 
                                        required 
                                    />
                                </div>

                                <!-- 3. Tipe Login (Clean Segmented Toggle) -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">Tipe Login</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <button
                                            type="button"
                                            @click="bulkForm.type = 'vc'"
                                            :class="bulkForm.type === 'vc' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                            class="py-2 px-3 rounded-xl border text-xs transition-all cursor-pointer text-center"
                                        >
                                            Satu Kode (vc)
                                        </button>
                                        <button
                                            type="button"
                                            @click="bulkForm.type = 'up'"
                                            :class="bulkForm.type === 'up' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                            class="py-2 px-3 rounded-xl border text-xs transition-all cursor-pointer text-center"
                                        >
                                            User &amp; Pass (up)
                                        </button>
                                    </div>
                                </div>

                                <!-- 4. Kombinasi Karakter (Full Width — Zero Truncation) -->
                                <div>
                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">Kombinasi Karakter</label>
                                    <div class="relative">
                                        <select v-model="bulkForm.combination" class="w-full appearance-none bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs font-medium px-3.5 py-2.5 pr-9 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 shadow-2xs cursor-pointer">
                                            <optgroup label="── Populer &amp; Standar ──">
                                                <option value="alphanumeric">Huruf Besar &amp; Angka (A1B2C)</option>
                                                <option value="alphanumeric_lower">Huruf Kecil &amp; Angka (a1b2c)</option>
                                                <option value="alphanumeric_mixed">Campur Huruf Besar, Kecil &amp; Angka (aB1c2)</option>
                                                <option value="numeric">Hanya Angka (12345)</option>
                                            </optgroup>
                                            <optgroup label="── Anti Salah Ketik (Hotspot) ──">
                                                <option value="clean_readable">Mudah Dibaca Kapital (Tanpa 0, O, 1, I, L)</option>
                                                <option value="clean_readable_lower">Mudah Dibaca Kecil (Tanpa 0, o, 1, i, l)</option>
                                            </optgroup>
                                            <optgroup label="── Hanya Huruf ──">
                                                <option value="alpha">Hanya Huruf Besar (ABCDE)</option>
                                                <option value="alpha_lower">Hanya Huruf Kecil (abcdef)</option>
                                            </optgroup>
                                            <optgroup label="── Pola Unik &amp; Mudah Diingat ──">
                                                <option value="consonant_vowel">Mudah Dieja: Konsonan-Vokal (BADE84)</option>
                                                <option value="words_numeric">Kata Indonesia + Angka (KOPI25, CERIA78)</option>
                                            </optgroup>
                                        </select>
                                        <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3 text-slate-400">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                        </div>
                                    </div>
                                </div>

                                <!-- 5. Prefix & Panjang -->
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">Prefix (Opsional)</label>
                                        <input v-model="bulkForm.prefix" type="text" maxlength="4" placeholder="VC" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs px-3 py-2.5 uppercase font-mono font-semibold focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 shadow-2xs">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300 mb-1.5">Panjang Karakter</label>
                                        <input v-model.number="bulkForm.length" type="number" min="4" max="12" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs px-3 py-2.5 font-bold focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 shadow-2xs">
                                    </div>
                                </div>

                                <!-- 6. Total Biaya Modal & Estimasi Keuntungan -->
                                <div v-if="selectedBulkProfile" class="p-3.5 bg-slate-50/90 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 rounded-xl space-y-2 text-xs">
                                    <div class="flex justify-between items-center text-xs sm:text-sm">
                                        <span class="font-bold text-slate-700 dark:text-slate-200">Total Potong Modal</span>
                                        <span class="font-extrabold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950 border border-indigo-200/80 dark:border-indigo-800 px-2.5 py-0.5 rounded-lg">
                                            Rp {{ Number(getTotalBulkCost).toLocaleString('id-ID') }}
                                        </span>
                                    </div>
                                    <div class="flex justify-between items-center text-emerald-700 dark:text-emerald-400 font-semibold bg-emerald-50/80 dark:bg-emerald-950/30 px-2.5 py-1.5 rounded-lg border border-emerald-200/70 dark:border-emerald-900/40">
                                        <span>Estimasi Keuntungan</span>
                                        <span class="font-bold">+Rp {{ Number(getTotalBulkProfit).toLocaleString('id-ID') }}</span>
                                    </div>
                                    <div v-if="getTotalBulkCost > (reseller.balance || 0)" class="bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 p-2 rounded-lg text-[11px] font-semibold flex items-center gap-1.5 border border-rose-200 dark:border-rose-800/50 mt-1">
                                        <svg class="w-3.5 h-3.5 shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        <span>Saldo tidak cukup (Saldo: Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }})</span>
                                    </div>
                                </div>

                                <!-- Submit Bulk Button -->
                                <button 
                                    type="submit" 
                                    class="w-full py-3 bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white rounded-xl font-bold text-sm transition-all shadow-sm shadow-indigo-500/20 disabled:opacity-50 disabled:cursor-not-allowed mt-auto flex justify-center items-center gap-2 cursor-pointer"
                                    :disabled="bulkForm.processing || !bulkForm.voucher_profile_id || !bulkForm.amount || (getTotalBulkCost > (reseller.balance || 0))"
                                >
                                    <svg v-if="bulkForm.processing" class="animate-spin -ml-1 mr-2 h-4 w-4 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    {{ bulkForm.processing ? 'Sedang Memproses...' : `Generate ${bulkForm.amount} Voucher` }}
                                </button>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- History / Table -->
                <div class="xl:col-span-7 2xl:col-span-8">
                    <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-700/70 flex flex-col h-full">
                        <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-sky-500 via-indigo-500 to-emerald-400"></div>
                        <div class="px-5 pt-5 pb-4 border-b border-slate-100 dark:border-slate-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5 bg-white dark:bg-slate-900">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h2 class="text-[15px] sm:text-base font-extrabold text-slate-900 dark:text-white tracking-tight">Riwayat Voucher</h2>
                                    <button
                                        type="button"
                                        @click="openOutletModal"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition cursor-pointer whitespace-nowrap"
                                        title="Klik untuk mengubah nama konter/outlet di kartu voucher"
                                    >
                                        <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                        <span>{{ reseller.outlet_name || 'Set Nama Konter' }}</span>
                                    </button>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar voucher yang telah Anda generate. Cetak voucher menampilkan nama konter/outlet Anda.</p>
                            </div>
                            <div class="flex items-center gap-2 shrink-0 flex-wrap">
                                <button 
                                    type="button"
                                    @click="openGenerateModal"
                                    class="h-9 px-3.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition-all shadow-xs cursor-pointer whitespace-nowrap"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                    <span>Generate</span>
                                </button>
                                <button 
                                    @click="printSelected" 
                                    class="h-9 px-3.5 bg-slate-800 hover:bg-slate-900 dark:bg-slate-700 dark:hover:bg-slate-600 text-white rounded-xl text-xs font-bold inline-flex items-center gap-1.5 transition-all shadow-xs disabled:opacity-45 disabled:cursor-not-allowed cursor-pointer whitespace-nowrap"
                                    :disabled="(vouchers?.data?.length ?? 0) === 0"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    <span>{{ selectedVouchers.length > 0 ? `Print (${selectedVouchers.length})` : 'Print Semua' }}</span>
                                </button>
                                <Link 
                                    :href="route('vouchers.index')" 
                                    class="h-9 px-3.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200/70 dark:border-slate-700 rounded-xl text-xs font-bold inline-flex items-center gap-1 transition-all whitespace-nowrap"
                                >
                                    <span>Semua &rarr;</span>
                                </Link>
                            </div>
                        </div>
                        
                        <div class="overflow-x-auto flex-1">
                            <table class="min-w-full divide-y divide-gray-200 text-left text-[13px]">
                                <thead class="bg-gray-50/75">
                                    <tr>
                                        <th scope="col" class="py-3 pl-4 pr-3 text-center sm:pl-6 w-12">
                                            <input 
                                                type="checkbox" 
                                                :checked="isAllSelected" 
                                                @change="toggleSelectAll"
                                                class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 cursor-pointer"
                                                :disabled="(vouchers?.data?.length ?? 0) === 0"
                                            />
                                        </th>
                                        <th scope="col" class="px-3 py-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Kode</th>
                                        <th scope="col" class="px-3 py-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Paket</th>
                                        <th scope="col" class="px-3 py-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Harga Jual</th>
                                        <th scope="col" class="px-3 py-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Status</th>
                                        <th scope="col" class="px-3 py-3 text-[11px] font-bold uppercase tracking-wider text-gray-500">Tanggal</th>
                                        <th scope="col" class="py-3 pl-3 pr-4 sm:pr-6 text-right text-[11px] font-bold uppercase tracking-wider text-gray-500">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-slate-800 bg-white dark:bg-slate-900">
                                    <tr v-for="voucher in (vouchers?.data || [])" :key="voucher.id" class="hover:bg-slate-50/70 transition-colors" :class="{ 'bg-indigo-50/30': selectedVouchers.includes(voucher.id) }">
                                        <td class="py-3 pl-4 pr-3 text-center sm:pl-6">
                                            <input 
                                                type="checkbox" 
                                                :value="voucher.id" 
                                                v-model="selectedVouchers"
                                                class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 cursor-pointer"
                                            />
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-[13px] font-bold font-mono text-gray-900 tracking-wider">
                                            <div class="flex items-center gap-2">
                                                <div class="w-6 h-6 rounded-md bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                                </div>
                                                <div>
                                                    <div>{{ voucher.code }}</div>
                                                    <div v-if="voucher.buyer_name" class="text-[11px] font-sans font-semibold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 px-1.5 py-0.5 rounded border border-emerald-200/80 dark:border-emerald-500/30 w-fit mt-0.5 flex items-center gap-1">
                                                        <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                                        <span>{{ voucher.buyer_name }}</span>
                                                        <span v-if="voucher.buyer_phone" class="text-slate-500 dark:text-slate-400 font-mono text-[10px]">({{ voucher.buyer_phone }})</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-[13px] font-medium text-gray-700">
                                            {{ voucher.profile ? voucher.profile.name : '-' }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-[13px] font-bold text-gray-900 tabular-nums">
                                            Rp {{ Number(voucher.sell_price ?? voucher.profile?.price ?? 0).toLocaleString('id-ID') }}
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span v-if="voucher.status === 'available'" class="inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-semibold rounded-lg bg-emerald-50 text-emerald-700 border border-emerald-200/60">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                                    Tersedia
                                                </span>
                                                <span v-else-if="voucher.status === 'used'" class="inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-semibold rounded-lg bg-amber-50 text-amber-700 border border-amber-200/60">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                                    Terpakai
                                                </span>
                                                <span v-else-if="voucher.status === 'expired'" class="inline-flex items-center gap-1.5 px-2 py-0.5 text-[11px] font-semibold rounded-lg bg-rose-50 text-rose-700 border border-rose-200/70">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                                    Expired
                                                </span>
                                                <span v-else class="inline-flex items-center px-2 py-0.5 text-[11px] font-semibold rounded-lg bg-gray-100 text-gray-700 border border-gray-200">
                                                    {{ voucher.status }}
                                                </span>
                                                <span v-if="voucher.is_renewal_archive" class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    Diperpanjang
                                                </span>
                                                <span v-else-if="voucher.renewed_from_id" class="inline-flex items-center px-1.5 py-0.5 text-[10px] font-bold rounded bg-teal-50 text-teal-700 border border-teal-200">
                                                    Perpanjangan
                                                </span>
                                                <span v-if="voucher.is_online" class="inline-flex items-center gap-1 px-2 py-0.5 text-[10px] font-bold rounded-full bg-emerald-100 text-emerald-800 border border-emerald-300">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                                    Online
                                                </span>
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-3 text-xs font-medium text-gray-500">
                                            {{ new Date(voucher.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) }}
                                        </td>
                                        <td class="whitespace-nowrap py-3.5 pl-3 pr-4 sm:pr-6 text-right text-xs font-medium">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <button
                                                    v-if="voucher.status === 'expired' && !voucher.is_renewal_archive"
                                                    type="button"
                                                    @click="openRenewModal(voucher)"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-500/15 hover:bg-emerald-600 hover:text-white border border-emerald-300/80 dark:border-emerald-500/30 shadow-2xs transition-all cursor-pointer"
                                                    title="Perpanjang masa aktif tanpa mengubah kode voucher & password"
                                                >
                                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                                    <span>Perpanjang</span>
                                                </button>
                                                <button
                                                    v-if="voucher.is_active !== false && (voucher.is_online || voucher.status === 'used')"
                                                    type="button"
                                                    @click="kickVoucher(voucher)"
                                                    :disabled="kickingVoucherId === voucher.id"
                                                    :class="voucher.is_online ? 'text-rose-700 bg-rose-50 hover:bg-rose-600 hover:text-white border-rose-300' : 'text-amber-700 bg-amber-50 hover:bg-amber-500 hover:text-white border-amber-300'"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold border shadow-2xs transition-all disabled:opacity-50 cursor-pointer"
                                                    title="Kick / putus sesi aktif di perangkat lain agar bisa login ulang"
                                                >
                                                    <svg class="w-3.5 h-3.5" :class="{'animate-spin': kickingVoucherId === voucher.id}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" />
                                                    </svg>
                                                    <span>{{ kickingVoucherId === voucher.id ? '...' : 'Kick' }}</span>
                                                </button>
                                                <button 
                                                    type="button"
                                                    @click="openBuyerModal(voucher)" 
                                                    :class="voucher.buyer_name ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border-emerald-300' : 'text-gray-700 bg-gray-50 hover:bg-gray-100 border-gray-300'"
                                                    class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-bold border shadow-2xs transition-all cursor-pointer"
                                                    title="Kirim ke WhatsApp & Beri Nama Pembeli"
                                                >
                                                    <svg class="w-3.5 h-3.5 text-emerald-600" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                                    <span>{{ voucher.buyer_name ? 'Kirim WA' : '+ Nama/WA' }}</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="(vouchers?.data?.length ?? 0) === 0">
                                        <td colspan="7" class="px-6 py-16 text-center">
                                            <div class="flex flex-col items-center justify-center max-w-xs mx-auto">
                                                <div class="w-14 h-14 rounded-2xl bg-slate-100 dark:bg-slate-800 text-slate-400 flex items-center justify-center mb-3.5">
                                                    <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                                                </div>
                                                <p class="text-sm font-extrabold text-slate-800 dark:text-slate-200">Belum ada voucher</p>
                                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 leading-relaxed">
                                                    Voucher yang Anda generate melalui formulir di sebelah kiri akan langsung muncul di daftar ini.
                                                </p>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Pagination -->
                        <div v-if="vouchers?.links && vouchers.links.length > 3" class="px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800">
                            <div class="flex flex-wrap gap-1.5 justify-center sm:justify-start">
                                <template v-for="(link, p) in vouchers.links" :key="p">
                                    <div v-if="link.url === null" class="px-3 py-1.5 text-xs font-medium text-slate-300 dark:text-slate-600 border border-slate-100 dark:border-slate-800 rounded-lg bg-slate-50 dark:bg-slate-800/50" v-html="link.label" />
                                    <Link v-else :href="link.url" class="px-3 py-1.5 text-xs font-semibold border rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-500/20 focus:border-indigo-500 focus:text-indigo-600 transition-colors shadow-2xs" :class="{ 'bg-indigo-600 border-indigo-600 text-white hover:bg-indigo-700': link.active, 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800/80': !link.active }" v-html="link.label" />
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal Rincian Tagihan Kasbon Saldo -->
        <Teleport to="body">
            <div v-if="showKasbonModal" class="fixed inset-0 z-[110] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showKasbonModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 border border-gray-100 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-2xl max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10">
                    
                    <!-- Header Modal -->
                    <div class="p-5 sm:p-6 border-b border-gray-100 dark:border-slate-800 bg-gradient-to-r from-rose-50/70 via-amber-50/50 to-white dark:from-rose-950/40 dark:via-slate-900 dark:to-slate-900 flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-rose-600 text-white flex items-center justify-center shadow-md shadow-rose-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Rincian Tagihan Kasbon Saldo</h3>
                                <p class="text-xs text-gray-500">Daftar invoice kasbon yang belum lunas atau masih memiliki sisa tagihan</p>
                            </div>
                        </div>
                        <button @click="showKasbonModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Body Modal -->
                    <div class="p-5 sm:p-6 overflow-y-auto space-y-4 flex-1">
                        <!-- Summary Ringkasan -->
                        <div class="p-4 bg-rose-50/80 rounded-2xl border border-rose-100 flex items-center justify-between">
                            <div>
                                <span class="text-xs font-bold text-rose-800 uppercase tracking-wider block">Total Tagihan Kasbon Belum Lunas</span>
                                <span class="text-2xl font-black text-rose-600 font-mono">Rp {{ Number(total_unpaid_kasbon || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <span class="px-3 py-1 rounded-full text-xs font-bold bg-rose-100 text-rose-800 border border-rose-200">
                                {{ unpaid_kasbon_invoices?.length || 0 }} Invoice
                            </span>
                        </div>

                        <!-- Petunjuk Penyetoran -->
                        <div class="p-3.5 bg-blue-50/70 rounded-xl border border-blue-100 text-xs text-blue-800 flex items-start gap-2.5">
                            <svg class="w-4 h-4 text-blue-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>
                                Penyetoran dapat dilakukan secara tunai kepada <strong>petugas kolektor lapangan</strong> atau langsung di kasir kantor APM. Pembayaran akan otomatis mengurangi tagihan ini setelah diverifikasi.
                            </span>
                        </div>

                        <!-- Tabel Invoice Kasbon -->
                        <div class="border border-gray-100 dark:border-slate-800 rounded-2xl overflow-x-auto shadow-2xs">
                            <table class="min-w-full divide-y divide-gray-100 dark:divide-slate-800">
                                <thead class="bg-gray-50/80 dark:bg-slate-800/80">
                                    <tr>
                                        <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-500 uppercase">No. Invoice & Tanggal</th>
                                        <th class="px-4 py-3 text-left text-[11px] font-bold text-gray-500 uppercase">Jatuh Tempo</th>
                                        <th class="px-4 py-3 text-right text-[11px] font-bold text-gray-500 uppercase">Total Kasbon</th>
                                        <th class="px-4 py-3 text-right text-[11px] font-bold text-gray-500 uppercase">Sisa Tagihan</th>
                                        <th class="px-4 py-3 text-center text-[11px] font-bold text-gray-500 uppercase">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white dark:bg-slate-900 divide-y divide-gray-100 dark:divide-slate-800 text-xs">
                                    <tr v-for="inv in unpaid_kasbon_invoices" :key="inv.id" class="hover:bg-gray-50/50">
                                        <td class="px-4 py-3">
                                            <div class="font-bold text-gray-900 font-mono">{{ inv.invoice_number }}</div>
                                            <div class="text-[10px] text-gray-400 mt-0.5">{{ inv.issued_date }}</div>
                                            <div v-if="inv.notes" class="text-[10px] text-gray-500 italic mt-0.5 line-clamp-1">{{ inv.notes }}</div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-block px-2 py-0.5 bg-amber-50 text-amber-700 font-bold rounded text-[11px] border border-amber-200/60">
                                                {{ inv.due_date }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3 text-right text-gray-600 font-mono">
                                            Rp {{ Number(inv.amount).toLocaleString('id-ID') }}
                                        </td>
                                        <td class="px-4 py-3 text-right font-black text-rose-600 font-mono">
                                            Rp {{ Number(inv.remaining).toLocaleString('id-ID') }}
                                        </td>
                                        <td class="px-4 py-3 text-center">
                                            <Link :href="route('payment-gateway.pay', inv.id)" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 active:bg-indigo-800 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer">
                                                <span>Bayar</span>
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                            </Link>
                                        </td>
                                    </tr>
                                    <tr v-if="!unpaid_kasbon_invoices || unpaid_kasbon_invoices.length === 0">
                                        <td colspan="5" class="px-4 py-8 text-center text-gray-400 italic">
                                            Tidak ada tagihan kasbon yang belum lunas.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Footer Modal -->
                    <div class="p-4 bg-gray-50 border-t border-gray-100 flex items-center justify-between gap-3 shrink-0">
                        <span class="text-xs text-gray-500">Status kasbon diperbarui secara otomatis.</span>
                        <button @click="showKasbonModal = false" class="px-5 py-2.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-xs font-bold transition shadow-xs cursor-pointer">
                            Tutup
                        </button>
                    </div>

                </div>
            </div>
        </Teleport>

        <!-- Modal Transfer Saldo P2P Master -> Sub-Reseller -->
        <Teleport to="body">
            <div v-if="showTransferModal" class="fixed inset-0 z-[115] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/65 backdrop-blur-sm" @click="showTransferModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 border border-gray-100 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10">
                    <!-- Header -->
                    <div class="p-5 sm:p-6 border-b border-amber-100 dark:border-slate-800 bg-gradient-to-r from-amber-50 via-yellow-50/50 to-white dark:from-amber-950/40 dark:via-slate-900 dark:to-slate-900 flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-gradient-to-tr from-amber-500 to-yellow-500 text-slate-950 flex items-center justify-center text-lg font-black shadow-md shadow-amber-500/20 shrink-0">
                                💸
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Transfer Saldo ke Sub-Reseller</h3>
                                <p class="text-xs text-gray-500">Distribusi modal instan P2P ke loket binaan Anda</p>
                            </div>
                        </div>
                        <button @click="showTransferModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Form -->
                    <form @submit.prevent="submitTransferBalance" class="flex flex-col flex-1 overflow-hidden min-h-0">
                        <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
                            <!-- Saldo Master Saat Ini -->
                            <div class="p-3.5 bg-amber-50/70 border border-amber-200/80 rounded-2xl flex items-center justify-between">
                                <span class="text-xs font-bold text-amber-900">Saldo Modal Master Anda</span>
                                <span class="text-sm font-black text-amber-950 font-mono">Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>

                            <!-- Pilih Sub-Reseller Tujuan -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                                    Pilih Loket Sub-Reseller Tujuan <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    v-model="transferForm.target_reseller_id"
                                    required
                                    class="w-full rounded-xl border-gray-300 text-sm font-semibold text-gray-900 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 py-2.5"
                                >
                                    <option value="" disabled>-- Pilih Loket Tujuan Transfer --</option>
                                    <option v-if="(all_resellers_for_transfer || []).length === 0" value="" disabled>
                                        (Belum ada loket sub-reseller binaan yang terdaftar)
                                    </option>
                                    <optgroup v-if="myDownlineOptions.length > 0" label="── Loket Binaan Saya (Dapat Fee Isi Saldo &amp; Royalti) ──">
                                        <option v-for="r in myDownlineOptions" :key="r.id" :value="r.id">
                                            🏪 {{ r.name }} [{{ r.partner_label || 'Reseller' }}] {{ r.phone ? `(${r.phone})` : '' }} • Saldo: Rp {{ Number(r.balance || 0).toLocaleString('id-ID') }}
                                        </option>
                                    </optgroup>
                                    <optgroup v-if="freeResellerOptions.length > 0" label="── Mitra Level Bawah Lainnya (Tetap Dapat Fee Isi Saldo) ──">
                                        <option v-for="r in freeResellerOptions" :key="r.id" :value="r.id">
                                            🏪 {{ r.name }} [{{ r.partner_label || 'Reseller' }}] {{ r.phone ? `(${r.phone})` : '' }} • Saldo: Rp {{ Number(r.balance || 0).toLocaleString('id-ID') }}
                                        </option>
                                    </optgroup>
                                </select>
                                <div v-if="transferForm.errors.target_reseller_id" class="text-xs text-rose-600 mt-1">{{ transferForm.errors.target_reseller_id }}</div>

                                <!-- Notifikasi jika belum ada sub-reseller -->
                                <div v-if="(all_resellers_for_transfer || []).length === 0" class="mt-2.5 p-3.5 bg-amber-50/90 border border-amber-200 rounded-2xl text-xs text-amber-900 space-y-2">
                                    <div class="font-bold flex items-center gap-1.5 text-amber-950">
                                        <span>ℹ️</span>
                                        <span>Belum Ada Loket Sub-Reseller Tersedia</span>
                                    </div>
                                    <p class="text-[11px] text-amber-800 leading-relaxed">
                                        Daftarkan konter / warung binaan Anda secara langsung (langsung aktif beserta saldo modal awal), atau bagikan kode referral <strong class="font-mono text-amber-950 font-black">{{ reseller?.referral_code || 'MSTR-...' }}</strong>.
                                    </p>
                                    <button
                                        type="button"
                                        @click="showTransferModal = false; openRegisterDownlineModal()"
                                        class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-[11px] font-extrabold transition cursor-pointer"
                                    >
                                        + Daftarkan Mitra Binaan Sekarang
                                    </button>
                                </div>
                            </div>

                            <!-- Pilihan Nominal Cepat Transfer -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Nominal Cepat</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <button
                                        v-for="amt in transferPresetAmounts"
                                        :key="amt"
                                        type="button"
                                        @click="transferForm.amount = amt"
                                        :class="transferForm.amount == amt ? 'bg-amber-500 text-slate-950 border-amber-500 ring-2 ring-amber-400/40' : 'bg-white text-gray-700 border-gray-200 hover:border-amber-300 hover:bg-amber-50/50'"
                                        class="py-2 px-3 rounded-xl border text-xs font-black transition cursor-pointer text-center"
                                    >
                                        {{ formatPresetLabel(amt) }}
                                    </button>
                                </div>
                            </div>

                            <!-- Input Nominal Custom -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                                    Nominal Transfer Saldo <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative rounded-2xl">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-gray-500 font-bold text-sm">Rp</div>
                                    <input
                                        v-model.number="transferForm.amount"
                                        type="number"
                                        min="10000"
                                        step="5000"
                                        required
                                        class="w-full bg-gray-50/70 border border-gray-300 text-gray-900 text-base font-extrabold rounded-xl focus:ring-2 focus:ring-amber-500 focus:border-amber-500 focus:bg-white block pl-11 pr-4 py-2.5 shadow-xs transition"
                                        placeholder="100000"
                                    />
                                </div>
                                <span class="text-[11px] text-gray-400 mt-1 block">Minimal transfer P2P ke loket binaan: Rp 10.000</span>
                            </div>

                            <!-- Catatan -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">Catatan Transaksi (Opsional)</label>
                                <input
                                    v-model="transferForm.notes"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Contoh: Setoran tunai modal loket"
                                    class="w-full rounded-xl border-gray-300 text-xs focus:ring-amber-500 focus:border-amber-500"
                                />
                            </div>

                            <!-- Ringkasan Kalkulasi -->
                            <div class="p-3.5 bg-slate-50 border border-slate-200 rounded-2xl space-y-2 text-xs">
                                <div v-if="estimatedTransferFee > 0" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between gap-2">
                                    <div>
                                        <span class="font-extrabold text-emerald-900 block">🎁 Bonus Fee Isi Saldo ({{ master_transfer_fee_config?.label }})</span>
                                        <span class="text-[10.5px] text-emerald-700">Subsidi perusahaan — otomatis masuk ke saldo Anda!</span>
                                    </div>
                                    <span class="font-black font-mono text-sm text-emerald-700 shrink-0">
                                        +Rp {{ Number(estimatedTransferFee).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div class="flex justify-between text-gray-600">
                                    <span>Estimasi Sisa Saldo Anda{{ estimatedTransferFee > 0 ? ' (Setelah + Bonus Fee)' : '' }}:</span>
                                    <span class="font-bold font-mono" :class="(Number(reseller.balance || 0) - Number(transferForm.amount || 0)) < 0 ? 'text-rose-600' : 'text-gray-900'">
                                        Rp {{ Number(Math.max(0, Number(reseller.balance || 0) - Number(transferForm.amount || 0) + estimatedTransferFee)).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div v-if="selectedTransferTarget" class="flex justify-between text-emerald-700 pt-1.5 border-t border-slate-200">
                                    <span>Saldo {{ selectedTransferTarget.name }} Setelah Terima (Utuh 100%):</span>
                                    <span class="font-black font-mono">
                                        Rp {{ Number(Number(selectedTransferTarget.balance || 0) + Number(transferForm.amount || 0)).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div v-if="Number(transferForm.amount || 0) > Number(reseller.balance || 0)" class="text-rose-600 font-bold text-[11px] pt-1">
                                    ⚠️ Saldo modal Anda tidak mencukupi untuk nominal ini. Silakan isi saldo terlebih dahulu.
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="p-4 sm:p-5 border-t border-gray-100 bg-gray-50/90 flex items-center justify-end gap-3 shrink-0">
                            <button
                                type="button"
                                @click="showTransferModal = false"
                                class="px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 hover:bg-gray-100 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="transferForm.processing || !transferForm.target_reseller_id || !transferForm.amount || transferForm.amount < 10000 || Number(transferForm.amount) > Number(reseller.balance || 0)"
                                class="px-6 py-2.5 bg-amber-500 hover:bg-amber-600 text-slate-950 rounded-xl text-xs font-black transition shadow-sm flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <span>{{ transferForm.processing ? 'Memproses Transfer...' : 'Kirim Saldo Sekarang' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Daftarkan Mitra Binaan Baru (Khusus Master Biller - Langsung Aktif) -->
        <Teleport to="body">
            <div v-if="showRegisterDownlineModal && is_master" class="fixed inset-0 z-[135] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="showRegisterDownlineModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 rounded-3xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10 border border-emerald-200/80 dark:border-slate-700">
                    <!-- Header -->
                    <div class="p-5 sm:p-6 border-b border-gray-100 dark:border-slate-800 bg-gradient-to-r from-slate-900 via-emerald-950 to-slate-900 text-white flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-emerald-400 text-slate-950 flex items-center justify-center shadow-md shadow-emerald-400/25 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-base font-black text-white">Daftarkan Mitra Binaan Baru</h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-400/20 text-emerald-300 border border-emerald-400/30 uppercase tracking-wider">Langsung Aktif</span>
                                </div>
                                <p class="text-xs text-slate-300 mt-0.5">Terdaftar otomatis di bawah jaringan Master Biller Anda tanpa menunggu persetujuan Admin</p>
                            </div>
                        </div>
                        <button @click="showRegisterDownlineModal = false" class="text-slate-400 hover:text-white p-1.5 rounded-xl hover:bg-white/10 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitRegisterDownline" class="flex flex-col flex-1 overflow-hidden min-h-0">
                        <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1">
                            <!-- 1. Pilih Tipe Kemitraan Binaan -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-2">
                                    Pilih Tipe Mitra Binaan <span class="text-rose-500">*</span>
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <button
                                        v-for="opt in downlinePartnerOptions"
                                        :key="opt.value"
                                        type="button"
                                        :disabled="opt.disabled"
                                        @click="!opt.disabled && (downlineForm.partner_type = opt.value)"
                                        :class="[
                                            downlineForm.partner_type === opt.value
                                                ? 'border-emerald-500 bg-emerald-50/90 dark:bg-emerald-950/40 ring-2 ring-emerald-500/30'
                                                : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800/70 hover:border-emerald-300',
                                            opt.disabled ? 'opacity-45 cursor-not-allowed' : 'cursor-pointer'
                                        ]"
                                        class="p-3 rounded-2xl border text-left transition-all flex flex-col justify-between"
                                    >
                                        <div class="flex items-center justify-between gap-2 mb-1">
                                            <span class="text-base">{{ opt.icon }}</span>
                                            <span
                                                v-if="downlineForm.partner_type === opt.value"
                                                class="px-1.5 py-0.5 rounded-full text-[9.5px] font-extrabold bg-emerald-600 text-white"
                                            >
                                                Dipilih
                                            </span>
                                        </div>
                                        <div class="text-xs font-black text-gray-900 dark:text-white">{{ opt.title }}</div>
                                        <div class="text-[10.5px] text-gray-500 dark:text-slate-400 leading-snug mt-0.5">{{ opt.desc }}</div>
                                    </button>
                                </div>
                                <div v-if="downlineForm.errors.partner_type" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.partner_type }}</div>
                            </div>

                            <!-- Info Sinkronisasi Otomatis Profil Voucher Master Biller -->
                            <div
                                v-if="downlineForm.partner_type === 'reseller' || downlineForm.partner_type === 'biller_reseller'"
                                class="p-3.5 rounded-2xl bg-emerald-50/90 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/60 space-y-2"
                            >
                                <div class="flex items-start gap-2.5">
                                    <span class="text-base leading-none mt-0.5">🎫</span>
                                    <div class="text-xs text-emerald-950 dark:text-emerald-100">
                                        <div class="font-extrabold">Profil Voucher Disamakan 100% dengan Master Biller</div>
                                        <p class="text-[11px] text-emerald-800 dark:text-emerald-300 mt-0.5 leading-relaxed">
                                            Mitra ini otomatis mewarisi <strong>{{ sellableProfiles.length }} paket voucher</strong> yang aktif pada akun Master Biller Anda &amp; langsung siap cetak voucher.
                                        </p>
                                    </div>
                                </div>
                                <div v-if="sellableProfiles.length > 0" class="flex flex-wrap gap-1.5 pt-0.5">
                                    <span
                                        v-for="prof in sellableProfiles.slice(0, 6)"
                                        :key="prof.id"
                                        class="px-2 py-0.5 rounded-lg bg-white dark:bg-slate-800 border border-emerald-200 dark:border-emerald-800 text-[10.5px] font-bold text-emerald-900 dark:text-emerald-200"
                                    >
                                        {{ prof.name }} • Rp {{ Number(prof.price || 0).toLocaleString('id-ID') }}
                                    </span>
                                    <span
                                        v-if="sellableProfiles.length > 6"
                                        class="px-2 py-0.5 rounded-lg bg-emerald-100 dark:bg-emerald-900/50 text-[10.5px] font-bold text-emerald-800 dark:text-emerald-200"
                                    >
                                        +{{ sellableProfiles.length - 6 }} paket lainnya
                                    </span>
                                </div>
                            </div>
                            <div
                                v-else
                                class="p-3.5 rounded-2xl bg-sky-50/90 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800/60 flex items-start gap-2.5 text-xs"
                            >
                                <span class="text-base leading-none mt-0.5">💳</span>
                                <div class="text-sky-950 dark:text-sky-100">
                                    <div class="font-extrabold">Akun Loket Biller Langsung Aktif</div>
                                    <p class="text-[11px] text-sky-800 dark:text-sky-300 mt-0.5">
                                        Begitu disimpan, loket binaan langsung dapat login dan melayani pembayaran tagihan internet bulanan warga.
                                    </p>
                                </div>
                            </div>

                            <!-- 2. Identitas Pemilik & Konter -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                        Nama Pemilik <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="downlineForm.name"
                                        type="text"
                                        required
                                        maxlength="120"
                                        placeholder="Contoh: Budi Santoso"
                                        class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                    <div v-if="downlineForm.errors.name" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.name }}</div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                        Nama Konter / Warung
                                    </label>
                                    <input
                                        v-model="downlineForm.store_name"
                                        type="text"
                                        maxlength="120"
                                        placeholder="Contoh: Berkah Cell"
                                        class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                    <div v-if="downlineForm.errors.store_name" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.store_name }}</div>
                                </div>
                            </div>

                            <!-- 3. Kontak WA & Area -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                        No. WhatsApp Aktif <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="downlineForm.phone"
                                        type="tel"
                                        required
                                        maxlength="25"
                                        placeholder="Contoh: 081234567890"
                                        class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                    <div v-if="downlineForm.errors.phone" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.phone }}</div>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                        Wilayah / Area (Opsional)
                                    </label>
                                    <select
                                        v-model="downlineForm.area_id"
                                        class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                    >
                                        <option value="">-- Pilih Area / Wilayah --</option>
                                        <option v-for="ar in (areas || [])" :key="ar.id" :value="ar.id">{{ ar.name }}</option>
                                    </select>
                                    <div v-if="downlineForm.errors.area_id" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.area_id }}</div>
                                </div>
                            </div>

                            <!-- 4. Kredensial Login (Email & Password) -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                <div>
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                        Email Login Mitra <span class="text-rose-500">*</span>
                                    </label>
                                    <input
                                        v-model="downlineForm.email"
                                        type="email"
                                        required
                                        maxlength="255"
                                        placeholder="berkahcell@gmail.com"
                                        class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                    />
                                    <div v-if="downlineForm.errors.email" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.email }}</div>
                                </div>

                                <div>
                                    <div class="flex items-center justify-between mb-1">
                                        <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300">
                                            Password Login <span class="text-rose-500">*</span>
                                        </label>
                                        <button
                                            type="button"
                                            @click="generateRandomDownlinePassword"
                                            class="text-[11px] font-extrabold text-emerald-600 hover:text-emerald-700 cursor-pointer"
                                        >
                                            🎲 Acak Password
                                        </button>
                                    </div>
                                    <div class="relative">
                                        <input
                                            v-model="downlineForm.password"
                                            :type="showDownlinePassword ? 'text' : 'password'"
                                            required
                                            minlength="6"
                                            maxlength="100"
                                            placeholder="Minimal 6 karakter"
                                            class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold pr-16 focus:ring-emerald-500 focus:border-emerald-500"
                                        />
                                        <button
                                            type="button"
                                            @click="showDownlinePassword = !showDownlinePassword"
                                            class="absolute inset-y-0 right-2 my-auto px-2 text-[11px] font-bold text-gray-500 hover:text-gray-800 cursor-pointer"
                                        >
                                            {{ showDownlinePassword ? 'Tutup' : 'Lihat' }}
                                        </button>
                                    </div>
                                    <div v-if="downlineForm.errors.password" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.password }}</div>
                                </div>
                            </div>

                            <!-- 5. Alamat Konter -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-1">
                                    Alamat Konter / Lokasi Usaha <span class="text-rose-500">*</span>
                                </label>
                                <input
                                    v-model="downlineForm.address"
                                    type="text"
                                    required
                                    maxlength="500"
                                    placeholder="Contoh: Jl. Raya Desa Sirnajaya RT 02/01"
                                    class="w-full rounded-xl border-gray-300 dark:border-slate-700 dark:bg-slate-800 text-sm font-semibold focus:ring-emerald-500 focus:border-emerald-500"
                                />
                                <div v-if="downlineForm.errors.address" class="text-xs text-rose-600 mt-1">{{ downlineForm.errors.address }}</div>
                            </div>

                            <!-- 6. Saldo Modal Awal dari Dompet Master (Opsional) -->
                            <div class="p-3.5 rounded-2xl bg-amber-50/70 dark:bg-slate-800/80 border border-amber-200/80 dark:border-slate-700 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <label class="block text-xs font-extrabold uppercase tracking-wider text-amber-950 dark:text-amber-300">
                                            Saldo Modal Awal (Opsional)
                                        </label>
                                        <span class="text-[11px] text-amber-800 dark:text-slate-400">Dipotong dari saldo Master Anda (Tersedia: <strong class="font-mono">Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</strong>)</span>
                                    </div>
                                </div>

                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        v-for="preset in [0, 50000, 100000, 200000, 300000, 500000]"
                                        :key="preset"
                                        type="button"
                                        @click="downlineForm.initial_balance = preset"
                                        :class="Number(downlineForm.initial_balance || 0) === preset
                                            ? 'bg-amber-500 text-slate-950 border-amber-500'
                                            : 'bg-white dark:bg-slate-900 text-gray-700 dark:text-slate-300 border-gray-200 dark:border-slate-700 hover:border-amber-400'"
                                        class="px-2.5 py-1.5 rounded-xl border text-[11px] font-extrabold transition cursor-pointer"
                                    >
                                        {{ preset === 0 ? 'Tanpa Saldo (Rp 0)' : formatPresetLabel(preset) }}
                                    </button>
                                </div>

                                <div class="relative">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-gray-500 font-bold text-xs">Rp</div>
                                    <input
                                        v-model.number="downlineForm.initial_balance"
                                        type="number"
                                        min="0"
                                        step="5000"
                                        placeholder="0"
                                        class="w-full bg-white dark:bg-slate-900 border border-gray-300 dark:border-slate-700 text-gray-900 dark:text-white text-sm font-extrabold rounded-xl focus:ring-emerald-500 focus:border-emerald-500 pl-10 pr-4 py-2"
                                    />
                                </div>
                                <div v-if="downlineForm.errors.initial_balance" class="text-xs text-rose-600">{{ downlineForm.errors.initial_balance }}</div>
                                <div v-else-if="Number(downlineForm.initial_balance || 0) > 0 && Number(downlineForm.initial_balance || 0) < 10000" class="text-[11px] font-bold text-rose-600">
                                    ⚠️ Jika mengisi saldo awal, minimal Rp 10.000 (atau pilih Rp 0 untuk tanpa saldo awal).
                                </div>
                                <div v-else-if="Number(downlineForm.initial_balance || 0) > Number(reseller.balance || 0)" class="text-[11px] font-bold text-rose-600">
                                    ⚠️ Saldo modal Master Anda tidak mencukupi untuk nominal saldo awal ini.
                                </div>
                                <div v-else-if="estimatedDownlineInitFee > 0" class="p-2.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 flex items-center justify-between text-xs">
                                    <span class="font-bold text-emerald-900 dark:text-emerald-200">🎁 Bonus Fee Isi Saldo ({{ master_transfer_fee_config?.label }}) masuk ke dompet Anda:</span>
                                    <span class="font-black font-mono text-emerald-700 dark:text-emerald-300">+Rp {{ Number(estimatedDownlineInitFee).toLocaleString('id-ID') }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="p-4 sm:p-5 border-t border-gray-100 dark:border-slate-800 bg-gray-50/90 dark:bg-slate-900 flex items-center justify-end gap-3 shrink-0">
                            <button
                                type="button"
                                @click="showRegisterDownlineModal = false"
                                class="px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-800 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="downlineForm.processing || (Number(downlineForm.initial_balance || 0) > 0 && Number(downlineForm.initial_balance || 0) < 10000) || Number(downlineForm.initial_balance || 0) > Number(reseller.balance || 0)"
                                class="px-6 py-2.5 bg-emerald-500 hover:bg-emerald-600 text-slate-950 rounded-xl text-xs font-black transition shadow-sm flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <span>{{ downlineForm.processing ? 'Mendaftarkan & Mengaktifkan...' : '✓ Daftarkan & Aktifkan Sekarang' }}</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- Modal Sukses Akun Mitra Binaan Aktif (Kirim Kredensial Login via WA) -->
        <Teleport to="body">
            <div v-if="createdDownlineInfo" class="fixed inset-0 z-[140] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="createdDownlineInfo = null"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 rounded-3xl shadow-2xl w-full max-w-md overflow-hidden animate-fade-in-up my-auto z-10 border border-emerald-200 dark:border-slate-700">
                    <div class="p-5 sm:p-6 bg-gradient-to-br from-emerald-600 via-emerald-700 to-teal-800 text-white text-center">
                        <div class="w-12 h-12 rounded-2xl bg-white/20 text-white flex items-center justify-center mx-auto mb-3 text-2xl shadow-inner">
                            ✅
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-white/20 text-emerald-50">
                            Akun Mitra Langsung Aktif
                        </span>
                        <h3 class="text-lg font-black mt-2">{{ createdDownlineInfo.store_name || createdDownlineInfo.name }}</h3>
                        <p class="text-xs text-emerald-100 mt-0.5">{{ createdDownlineInfo.partner_label }} • Binaan {{ createdDownlineInfo.master_name }}</p>
                    </div>

                    <div class="p-5 sm:p-6 space-y-3.5 text-xs">
                        <div class="p-3.5 rounded-2xl bg-slate-50 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-gray-500 dark:text-slate-400">Link Login</span>
                                <span class="font-bold text-gray-900 dark:text-white truncate max-w-[220px]">{{ createdDownlineInfo.login_url }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-gray-500 dark:text-slate-400">Email Login</span>
                                <span class="font-mono font-extrabold text-gray-900 dark:text-white select-all">{{ createdDownlineInfo.email }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-gray-500 dark:text-slate-400">Password</span>
                                <span class="font-mono font-extrabold text-emerald-700 dark:text-emerald-300 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded select-all">{{ createdDownlineInfo.plain_password }}</span>
                            </div>
                            <div v-if="createdDownlineInfo.partner_type !== 'biller'" class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200 dark:border-slate-700">
                                <span class="text-gray-500 dark:text-slate-400">Profil Voucher</span>
                                <span class="font-bold text-emerald-700 dark:text-emerald-300 text-right">{{ createdDownlineInfo.inherited_profiles_label }}</span>
                            </div>
                            <div v-if="Number(createdDownlineInfo.initial_balance || 0) > 0" class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200 dark:border-slate-700">
                                <span class="text-gray-500 dark:text-slate-400">Saldo Modal Awal</span>
                                <span class="font-mono font-black text-amber-600 dark:text-amber-300">Rp {{ Number(createdDownlineInfo.initial_balance).toLocaleString('id-ID') }}</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-2">
                            <button
                                type="button"
                                @click="sendCreatedDownlineWhatsApp"
                                class="w-full py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold text-xs transition flex items-center justify-center gap-2 shadow-sm cursor-pointer"
                            >
                                <span>📲 Kirim Akses Login ke WhatsApp Mitra</span>
                            </button>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="copyCreatedDownlineCredentials"
                                    class="py-2.5 px-3 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-gray-800 dark:text-slate-200 font-bold text-xs transition cursor-pointer"
                                >
                                    📋 Salin Info Login
                                </button>
                                <button
                                    type="button"
                                    @click="createdDownlineInfo = null"
                                    class="py-2.5 px-3 rounded-xl border border-gray-200 dark:border-slate-700 hover:bg-gray-50 dark:hover:bg-slate-800 text-gray-600 dark:text-slate-300 font-bold text-xs transition cursor-pointer"
                                >
                                    Selesai
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Top Up Saldo Mandiri Reseller -->
        <Teleport to="body">
            <div v-if="showTopUpModal" class="fixed inset-0 z-[130] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showTopUpModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 rounded-3xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10 border border-gray-100 dark:border-slate-800">
                    <div class="p-5 sm:p-6 border-b border-gray-100 dark:border-slate-800 bg-gradient-to-r from-blue-50/80 via-indigo-50/50 to-white dark:from-blue-950/40 dark:via-slate-900 dark:to-slate-900 flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-blue-600 text-white flex items-center justify-center shadow-md shadow-blue-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Isi Saldo Dompet Modal</h3>
                                <p class="text-xs text-gray-500">Top up instan otomatis via QRIS &amp; Virtual Account</p>
                            </div>
                        </div>
                        <button @click="showTopUpModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitTopUp" class="flex flex-col flex-1 overflow-hidden min-h-0">
                        <!-- Scrollable Body Content -->
                        <div class="p-5 sm:p-6 space-y-4 sm:space-y-5 overflow-y-auto flex-1">
                            <!-- Saldo Saat Ini -->
                            <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-2xl flex items-center justify-between">
                                <span class="text-xs font-semibold text-gray-500">Saldo Dompet Saat Ini</span>
                                <span class="text-sm font-black text-gray-900 font-mono">Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>

                            <!-- Pilihan Nominal Cepat -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Pilih Nominal Cepat</label>
                                <div class="grid grid-cols-3 gap-2">
                                    <button 
                                        v-for="amt in presetAmounts" 
                                        :key="amt"
                                        type="button"
                                        @click="topUpForm.amount = amt"
                                        :class="topUpForm.amount == amt ? 'bg-blue-600 text-white border-blue-600 ring-2 ring-blue-500/30' : 'bg-white text-gray-700 border-gray-200 hover:border-blue-300 hover:bg-blue-50/50'"
                                        class="py-2.5 px-3 rounded-xl border text-xs font-black transition cursor-pointer text-center"
                                    >
                                        {{ formatPresetLabel(amt) }}
                                    </button>
                                </div>
                            </div>

                            <!-- Atau Masukkan Nominal Sendiri (Dengan Proteksi Tolak di Bawah 2.000.000) -->
                            <div>
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-xs font-bold uppercase tracking-wider text-gray-700">Atau Masukkan Nominal Sendiri</label>
                                    <span class="text-[11px] font-bold" :class="isAmountBelowMin ? 'text-rose-600 font-extrabold' : 'text-gray-400'">
                                        Min: Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div class="relative rounded-2xl">
                                    <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 font-black text-sm" :class="isAmountBelowMin ? 'text-rose-600' : 'text-gray-500'">
                                        Rp
                                    </div>
                                    <input 
                                        v-model.number="topUpForm.amount" 
                                        type="number" 
                                        :min="effectiveMinDeposit" 
                                        :max="effectiveMaxDeposit" 
                                        step="5000"
                                        required
                                        :placeholder="effectiveMinDeposit.toString()"
                                        class="w-full text-base font-extrabold rounded-2xl block pl-11 pr-4 py-3 shadow-xs transition" 
                                        :class="isAmountBelowMin 
                                            ? 'bg-rose-50/60 border-2 border-rose-500 text-rose-950 ring-2 ring-rose-400/30 focus:border-rose-600 focus:ring-rose-500' 
                                            : 'bg-gray-50/70 border border-gray-300 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:bg-white'"
                                    />
                                </div>

                                <!-- Pesan Peringatan Nyata Tolak Nominal di Bawah Batas Minimum -->
                                <div v-if="isAmountBelowMin" class="mt-2.5 p-3.5 bg-rose-50 border border-rose-200/90 rounded-2xl flex items-start gap-3 text-xs text-rose-900 animate-fade-in shadow-2xs">
                                    <div class="w-6 h-6 rounded-lg bg-rose-600 text-white flex items-center justify-center font-black text-xs shrink-0 shadow-xs">
                                        ✕
                                    </div>
                                    <div class="flex-1">
                                        <div class="flex items-center justify-between flex-wrap gap-1">
                                            <strong class="font-black text-rose-950">Nominal Ditolak (Kurang dari Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }})</strong>
                                            <button 
                                                type="button" 
                                                @click="topUpForm.amount = effectiveMinDeposit" 
                                                class="px-2 py-0.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-black text-[10px] shadow-2xs cursor-pointer transition active:scale-95"
                                            >
                                                Pasang Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}
                                            </button>
                                        </div>
                                        <p class="text-[11px] text-rose-800 mt-1 leading-snug">
                                            Sistem menolak pengisian di bawah batas minimum. Syarat minimal pengisian saldo modal untuk <strong>{{ partnerDisplayLabel }}</strong> adalah <strong>Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>.
                                        </p>
                                    </div>
                                </div>
                                <span v-else class="text-[11px] text-gray-500 mt-1 block">
                                    Minimal pengisian saldo ({{ partnerDisplayLabel }}): <strong class="text-gray-800">Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>
                                    <span v-if="is_master && master_deposit_meta" class="block text-[10px] text-indigo-700 font-semibold mt-0.5">
                                        {{ master_deposit_meta.has_completed_initial_deposit
                                            ? 'Saldo awal Rp ' + Number(master_deposit_meta.initial_min_deposit).toLocaleString('id-ID') + ' sudah terpenuhi — isi saldo selanjutnya minimal Rp ' + Number(effectiveMinDeposit).toLocaleString('id-ID') + '.'
                                            : 'Ketentuan Master Biller: isi saldo pertama min. Rp ' + Number(master_deposit_meta.initial_min_deposit).toLocaleString('id-ID') + ', isi saldo selanjutnya min. Rp ' + Number(master_deposit_meta.repeat_min_deposit).toLocaleString('id-ID') + '.' }}
                                    </span>
                                </span>
                            </div>

                            <!-- Metode Pembayaran -->
                            <div>
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 dark:text-slate-300 mb-2">Metode Pembayaran</label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <label 
                                        v-for="ch in paymentChannels" 
                                        :key="ch.id"
                                        :class="topUpForm.channel === ch.id ? 'border-blue-600 bg-blue-50/60 dark:bg-blue-950/40 ring-2 ring-blue-500/30' : 'border-gray-200 dark:border-slate-700 bg-white dark:bg-slate-800 hover:border-gray-300'"
                                        class="p-3 rounded-xl border flex items-center gap-2.5 cursor-pointer transition"
                                    >
                                        <input 
                                            type="radio" 
                                            v-model="topUpForm.channel" 
                                            :value="ch.id" 
                                            class="text-blue-600 focus:ring-blue-500 h-4 w-4 border-gray-300 shrink-0"
                                        />
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-1">
                                                <div class="text-xs font-bold text-gray-900 dark:text-slate-100 truncate">{{ ch.name }}</div>
                                                <span v-if="ch.fee !== null && ch.fee !== undefined" class="text-[10px] font-mono font-semibold text-slate-500 dark:text-slate-400 shrink-0">+Rp {{ Number(ch.fee).toLocaleString('id-ID') }}</span>
                                            </div>
                                            <div class="text-[10px] text-gray-500 dark:text-slate-400">{{ ch.desc }}</div>
                                        </div>
                                    </label>
                                </div>
                                <p v-if="topUpForm.errors.channel" class="text-[11px] font-semibold text-rose-600 mt-1">{{ topUpForm.errors.channel }}</p>
                            </div>

                            <!-- PANDUAN PENGISIAN, SYARAT & KETENTUAN LENGKAP -->
                            <div class="rounded-2xl border border-indigo-100 bg-gradient-to-br from-indigo-50/70 via-sky-50/40 to-blue-50/50 overflow-hidden shadow-2xs">
                                <button
                                    type="button"
                                    @click="showGuideAccordion = !showGuideAccordion"
                                    class="w-full px-4 py-3 flex items-center justify-between text-left text-xs font-black text-indigo-950 hover:bg-indigo-100/40 transition cursor-pointer"
                                >
                                    <span class="flex items-center gap-2">
                                        <span class="p-1 rounded-lg bg-indigo-600 text-white text-[10px]">📘</span>
                                        <span>Panduan Pengisian, Syarat &amp; Ketentuan Lengkap</span>
                                    </span>
                                    <span class="flex items-center gap-1 text-[11px] text-indigo-600 font-bold">
                                        <span>{{ showGuideAccordion ? 'Tutup' : 'Lihat S&amp;K' }}</span>
                                        <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="showGuideAccordion ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </span>
                                </button>

                                <div v-show="showGuideAccordion" class="px-4 pb-4 pt-1 text-xs text-slate-700 space-y-3.5 border-t border-indigo-100/80 animate-fade-in">
                                    <!-- 1. Ketentuan Minimal Saldo Modal -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>1.</span>
                                            <span>Ketentuan Minimal Saldo Modal:</span>
                                        </div>
                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 pt-1 text-[11px]">
                                            <div v-for="pt in partnerTypesList" :key="pt.type" class="p-2.5 rounded-xl bg-white border shadow-2xs" :class="pt.type === activePartnerType ? 'border-indigo-400 ring-1 ring-indigo-200' : 'border-indigo-100'">
                                                <div class="font-bold text-slate-800 flex items-center justify-between gap-1">
                                                    <span class="truncate">{{ pt.label }}</span>
                                                    <span v-if="pt.type === activePartnerType" class="px-1.5 py-0.5 rounded bg-indigo-100 text-indigo-700 text-[9px] font-black uppercase shrink-0">Akun Anda</span>
                                                </div>
                                                <div class="font-black text-indigo-700 font-mono mt-0.5">Min: Rp {{ Number(pt.min_deposit || 0).toLocaleString('id-ID') }}</div>
                                                <p class="text-[10px] text-slate-500 mt-0.5">{{ pt.description }}</p>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- 2. Alur Pembayaran & Konfirmasi Otomatis -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>2.</span>
                                            <span>Langkah Pengisian Saldo Instan (4 Langkah):</span>
                                        </div>
                                        <ol class="list-decimal list-inside space-y-1 text-[11px] text-slate-600 pl-1 leading-relaxed">
                                            <li>Pilih tombol nominal cepat atau ketik nominal sendiri (<strong>wajib &ge; Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>).</li>
                                            <li>Pilih metode pembayaran (<strong>QRIS</strong> untuk semua e-wallet/m-banking atau <strong>Virtual Account</strong> BCA, BRI, BNI, Mandiri).</li>
                                            <li>Klik <strong>Lanjut ke Pembayaran</strong> untuk membuka invoice resmi dengan QRIS / No. VA unik.</li>
                                            <li>Lakukan transfer tepat sesuai tagihan invoice. Saldo otomatis masuk ke akun Anda secara <strong>100% instan realtime (5-30 detik)</strong> tanpa perlu konfirmasi manual ke admin.</li>
                                        </ol>
                                    </div>

                                    <!-- 3. Syarat & Kebijakan Transaksi -->
                                    <div class="space-y-1">
                                        <div class="font-extrabold text-indigo-950 flex items-center gap-1.5 text-xs">
                                            <span>3.</span>
                                            <span>Syarat &amp; Kebijakan Transaksi:</span>
                                        </div>
                                        <ul class="list-disc list-inside space-y-0.5 text-[11px] text-slate-600 pl-1 leading-relaxed">
                                            <li><strong>Saldo Tanpa Kadaluarsa:</strong> Saldo modal aktif selamanya tanpa ada masa hangus.</li>
                                            <li><strong>Bebas Potongan Bulanan:</strong> Bebas dari biaya administrasi bulanan akun kemitraan.</li>
                                            <li><strong>Batas Waktu Invoice:</strong> Invoice pembayaran berlaku selama 30 menit. Jangan mentransfer jika invoice telah kedaluwarsa.</li>
                                            <li><strong>Bantuan 24/7:</strong> Jika saldo belum bertambah dalam 3 menit setelah pembayaran sukses, hubungi Admin ISP dengan menyertakan Nomor Invoice pembayaran.</li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Modal Footer -->
                        <div class="p-5 sm:p-6 border-t border-gray-100 bg-gray-50/70 flex items-center justify-end gap-3 shrink-0">
                            <button type="button" @click="showTopUpModal = false" class="px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 hover:bg-gray-100 transition cursor-pointer">
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="topUpForm.processing || !topUpForm.amount || isAmountBelowMin || isAmountAboveMax" 
                                class="px-6 py-2.5 rounded-xl text-xs font-black transition shadow-sm flex items-center gap-2 cursor-pointer"
                                :class="(!topUpForm.amount || isAmountBelowMin || isAmountAboveMax) 
                                    ? 'bg-gray-300 text-gray-500 cursor-not-allowed opacity-60' 
                                    : 'bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white shadow-blue-500/25'"
                            >
                                <svg v-if="topUpForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ topUpForm.processing ? 'Memproses...' : 'Lanjut ke Pembayaran' }}</span>
                                <svg v-if="!topUpForm.processing" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- MODAL BERI NAMA & KIRIM WHATSAPP -->
        <Teleport to="body">
            <div v-if="showBuyerModal" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 backdrop-blur-sm p-4 overflow-y-auto">
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 border border-gray-200 dark:border-slate-700 rounded-2xl shadow-2xl w-full max-w-lg max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- HEADER -->
                    <div class="px-6 py-4 bg-gradient-to-r from-emerald-800 to-teal-900 text-white flex justify-between items-center shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-white/10 backdrop-blur-md flex items-center justify-center border border-white/20 text-emerald-300">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-white flex items-center gap-2">
                                    Kirim Voucher via WhatsApp
                                </h2>
                                <p class="text-xs text-emerald-100">Beri nama pembeli & kirim rincian login ke WhatsApp</p>
                            </div>
                        </div>
                        <button type="button" @click="closeBuyerModal" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- BODY & FOOTER IN FORM -->
                    <form @submit.prevent="sendViaWhatsApp" class="flex flex-col flex-1 overflow-hidden min-h-0">
                        <div class="p-6 overflow-y-auto space-y-4 flex-1">
                            <!-- Info Voucher Card -->
                            <div class="bg-gray-50 dark:bg-slate-800/80 rounded-xl p-3.5 border border-gray-200 dark:border-slate-700">
                                <div class="flex justify-between items-start">
                                    <div>
                                        <span class="text-[11px] font-semibold text-gray-500 dark:text-slate-400 uppercase tracking-wider">Voucher Dipilih</span>
                                        <div class="text-lg font-mono font-extrabold text-gray-900 dark:text-white mt-0.5">{{ selectedVoucherForBuyer?.code }}</div>
                                        <div v-if="selectedVoucherForBuyer?.password && selectedVoucherForBuyer?.password !== selectedVoucherForBuyer?.code" class="text-xs text-gray-600 dark:text-slate-300 font-mono">
                                            Password: <strong class="text-indigo-600 dark:text-indigo-400">{{ selectedVoucherForBuyer?.password }}</strong>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-indigo-100 text-indigo-700 dark:bg-indigo-950 dark:text-indigo-300">
                                            {{ selectedVoucherForBuyer?.profile?.name || '-' }}
                                        </span>
                                        <div class="text-xs font-semibold text-gray-600 dark:text-slate-300 mt-1">
                                            {{ selectedVoucherForBuyer?.profile?.duration || '-' }}
                                        </div>
                                        <div class="text-xs font-bold text-emerald-600 dark:text-emerald-400 mt-0.5">
                                            Rp {{ Number(selectedVoucherForBuyer?.sell_price ?? selectedVoucherForBuyer?.profile?.price ?? 0).toLocaleString('id-ID') }}
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Input Nama & WhatsApp -->
                            <div class="space-y-3">
                                <div>
                                    <label class="block text-xs font-bold text-gray-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                        Nama Pembeli <span class="text-red-500">*</span>
                                    </label>
                                    <input 
                                        v-model="buyerForm.buyer_name" 
                                        type="text" 
                                        placeholder="Contoh: Budi Santoso" 
                                        class="w-full border-gray-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" 
                                        required
                                    />
                                    <p v-if="buyerForm.errors.buyer_name" class="text-[11px] font-semibold text-rose-600 mt-1">{{ buyerForm.errors.buyer_name }}</p>
                                    <p class="text-[11px] text-gray-400 mt-1">Jika pembeli lupa kodenya, Anda bisa mencari langsung dengan nama ini di menu Semua Voucher.</p>
                                </div>

                                <div>
                                    <label class="block text-xs font-bold text-gray-700 dark:text-slate-300 uppercase tracking-wider mb-1">
                                        No. WhatsApp Pembeli
                                    </label>
                                    <div class="relative">
                                        <input 
                                            v-model="buyerForm.buyer_phone" 
                                            type="text" 
                                            placeholder="Contoh: 081234567890 atau 6281234567890" 
                                            class="w-full border-gray-300 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 rounded-xl text-sm focus:ring-emerald-500 focus:border-emerald-500" 
                                        />
                                    </div>
                                    <p v-if="buyerForm.errors.buyer_phone" class="text-[11px] font-semibold text-rose-600 mt-1">{{ buyerForm.errors.buyer_phone }}</p>
                                    <p class="text-[11px] text-gray-400 mt-1">Jika diisi, WhatsApp akan langsung terbuka ke nomor pembeli.</p>
                                </div>
                            </div>

                            <!-- Preview Pesan WhatsApp -->
                            <div class="bg-emerald-50/60 dark:bg-emerald-950/30 rounded-xl p-3.5 border border-emerald-200 dark:border-emerald-900/50">
                                <div class="flex justify-between items-center mb-1.5">
                                    <span class="text-xs font-bold text-emerald-900 dark:text-emerald-200 flex items-center gap-1.5">
                                        <span>💬 Preview Pesan WhatsApp</span>
                                    </span>
                                    <button 
                                        type="button" 
                                        @click="copyWaMessage" 
                                        class="text-[11px] font-bold text-emerald-700 dark:text-emerald-300 hover:text-emerald-900 flex items-center gap-1 bg-white dark:bg-slate-800 px-2 py-0.5 rounded border border-emerald-300 dark:border-emerald-700 transition-colors cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                                        <span>Salin Teks</span>
                                    </button>
                                </div>
                                <pre class="text-[11px] text-gray-700 dark:text-slate-200 font-sans whitespace-pre-wrap bg-white/80 dark:bg-slate-900/80 p-2.5 rounded-lg border border-emerald-100 dark:border-emerald-900/40 max-h-40 overflow-y-auto leading-relaxed">{{ previewWaMessage }}</pre>
                            </div>
                        </div>

                        <!-- FOOTER -->
                        <div class="px-6 py-4 border-t border-gray-200 dark:border-slate-800 bg-gray-50 dark:bg-slate-900 flex flex-col sm:flex-row justify-between items-center gap-2 shrink-0">
                            <button type="button" @click="closeBuyerModal" class="w-full sm:w-auto px-4 py-2 border border-gray-300 dark:border-slate-700 rounded-xl text-xs font-bold text-gray-700 dark:text-slate-300 hover:bg-gray-100 dark:hover:bg-slate-800 transition-colors cursor-pointer">
                                Tutup
                            </button>
                            <div class="flex items-center gap-2 w-full sm:w-auto">
                                <button 
                                    type="button" 
                                    @click="saveBuyerOnly" 
                                    :disabled="buyerForm.processing"
                                    class="flex-1 sm:flex-initial px-4 py-2.5 bg-gray-100 dark:bg-slate-800 hover:bg-gray-200 dark:hover:bg-slate-700 text-gray-700 dark:text-slate-200 rounded-xl text-xs font-bold transition-all disabled:opacity-50 cursor-pointer"
                                >
                                    {{ buyerForm.processing ? 'Menyimpan...' : 'Hanya Simpan Nama' }}
                                </button>
                                <button 
                                    type="submit" 
                                    :disabled="buyerForm.processing"
                                    class="flex-1 sm:flex-initial px-5 py-2.5 bg-gradient-to-r from-emerald-600 to-teal-700 hover:from-emerald-700 hover:to-teal-800 text-white rounded-xl text-xs font-bold shadow-md shadow-emerald-200 dark:shadow-none hover:shadow-lg transition-all flex items-center justify-center gap-2 disabled:opacity-50 cursor-pointer"
                                >
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                    <span>Kirim ke WhatsApp</span>
                                </button>
                            </div>
                        </div>
                    </form>

                </div>
            </div>
        </Teleport>

        <!-- MODAL GENERATOR VOUCHER HOTSPOT (ARCTIC CLEAN & DARK MODE COMPATIBLE) -->
        <Teleport to="body">
            <div v-if="showGenerateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-sm p-4 overflow-y-auto" @click.self="closeGenerateModal">
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl shadow-2xl w-full max-w-2xl max-h-[92vh] flex flex-col overflow-hidden animate-fade-in-up text-slate-800 dark:text-slate-100">
                    
                    <!-- MODAL HEADER -->
                    <div class="px-6 py-4 bg-gradient-to-r from-indigo-50/80 via-white to-white dark:from-indigo-950/40 dark:via-slate-900 dark:to-slate-900 border-b border-slate-200/80 dark:border-slate-800 flex justify-between items-center shrink-0">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shadow-sm shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 5v2m0 4v2m0 4v2M5 5a2 2 0 00-2 2v3a2 2 0 110 4v3a2 2 0 002 2h14a2 2 0 002-2v-3a2 2 0 110-4V7a2 2 0 00-2-2H5z"/></svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h2 class="text-base font-extrabold tracking-tight text-slate-900 dark:text-white">Generator Voucher Hotspot</h2>
                                    <span class="px-2.5 py-0.5 text-[10px] font-bold bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 rounded-full border border-indigo-200/80 dark:border-indigo-800 whitespace-nowrap">Mikrotik / RADIUS</span>
                                </div>
                                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Buat voucher kustom satuan atau cetak voucher massal otomatis</p>
                            </div>
                        </div>
                        <button @click="closeGenerateModal" class="w-9 h-9 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white flex items-center justify-center transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- POLICY REMINDER STRIP -->
                    <div
                        v-if="voucher_policy_notice?.enabled"
                        class="px-5 py-2.5 bg-amber-50/90 dark:bg-amber-950/35 border-b border-amber-200/80 dark:border-amber-500/25 flex items-start gap-2 text-[11px] text-amber-950 dark:text-amber-200 leading-relaxed shrink-0"
                    >
                        <svg class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>
                            <strong>Info Kebijakan Voucher:</strong> Voucher yang telah digunakan tidak dapat diganti/refund apabila terjadi pemadaman listrik maupun gangguan massal (putus jalur utama/sistem). Mohon sampaikan ke pelanggan sebelum transaksi.
                        </span>
                    </div>

                    <!-- TAB SELECTOR -->
                    <div class="bg-slate-50 dark:bg-slate-800/60 border-b border-slate-200/80 dark:border-slate-800 px-6 pt-2.5 flex gap-2 shrink-0">
                        <button 
                            type="button" 
                            @click="activeGeneratorTab = 'single'"
                            :class="activeGeneratorTab === 'single' ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 border-b-2 border-indigo-600 shadow-2xs font-bold' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 border-b-2 border-transparent font-medium'"
                            class="px-4 py-2.5 text-xs rounded-t-xl flex items-center gap-2 transition-all cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            <span>Single Voucher (Satuan)</span>
                            <span class="px-1.5 py-0.5 bg-indigo-50 dark:bg-indigo-950 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-800 text-[10px] rounded-full font-semibold">Kustom</span>
                        </button>
                        <button 
                            type="button" 
                            @click="activeGeneratorTab = 'bulk'"
                            :class="activeGeneratorTab === 'bulk' ? 'bg-white dark:bg-slate-900 text-indigo-700 dark:text-indigo-300 border-b-2 border-indigo-600 shadow-2xs font-bold' : 'text-slate-500 dark:text-slate-400 hover:text-slate-800 dark:hover:text-slate-200 border-b-2 border-transparent font-medium'"
                            class="px-4 py-2.5 text-xs rounded-t-xl flex items-center gap-2 transition-all cursor-pointer"
                        >
                            <svg class="w-4 h-4 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                            <span>Generate Massal (Batch)</span>
                            <span class="px-1.5 py-0.5 bg-slate-200/80 dark:bg-slate-700 text-slate-700 dark:text-slate-300 text-[10px] rounded-full font-semibold">Otomatis</span>
                        </button>
                    </div>

                    <!-- MODAL BODY -->
                    <div class="p-6 overflow-y-auto space-y-5 bg-white dark:bg-slate-900">
                        
                        <!-- TAB 1: SINGLE VOUCHER -->
                        <form id="reseller-single-gen-form" v-if="activeGeneratorTab === 'single'" @submit.prevent="submitSingleForm" class="space-y-4">
                            <!-- 1. PILIH PROFIL -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Pilih Profil Paket Hotspot <span class="text-rose-500">*</span>
                                </label>
                                <div class="relative">
                                    <select v-model="singleForm.voucher_profile_id" class="w-full appearance-none bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm font-semibold text-slate-900 dark:text-white px-3.5 py-3 pr-10 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all cursor-pointer" required>
                                        <option value="" disabled>-- Pilih Profil Paket --</option>
                                        <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                            {{ prof.name }} • Durasi: {{ prof.duration || '-' }} • Tarif: Rp{{ Number(prof.price).toLocaleString('id-ID') }}
                                        </option>
                                    </select>
                                    <div class="pointer-events-none absolute inset-y-0 right-0 flex items-center px-3.5 text-slate-400">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                    </div>
                                </div>
                                <div v-if="singleForm.errors.voucher_profile_id" class="text-rose-500 text-xs mt-1">{{ singleForm.errors.voucher_profile_id }}</div>
                            </div>

                            <!-- 2. RESELLER FINANCIAL BREAKDOWN -->
                            <div v-if="selectedSingleProfile" class="p-4 bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 rounded-xl space-y-2 text-xs">
                                <div class="flex justify-between items-center text-slate-500 dark:text-slate-400">
                                    <span>Tarif Jual ke Pelanggan</span>
                                    <span class="font-bold text-slate-900 dark:text-white text-sm">Rp {{ Number(selectedSingleProfile.price).toLocaleString('id-ID') }}</span>
                                </div>
                                <div class="flex justify-between items-center text-slate-500 dark:text-slate-400">
                                    <span>Keuntungan Reseller (Fee)</span>
                                    <span class="font-bold text-emerald-600 dark:text-emerald-400">+Rp {{ Number(selectedSingleProfile.fee_reseller || 0).toLocaleString('id-ID') }}</span>
                                </div>
                                <div class="h-px bg-slate-200 dark:bg-slate-700 w-full my-1"></div>
                                <div class="flex justify-between items-center text-sm">
                                    <span class="font-bold text-slate-700 dark:text-slate-200">Potong Saldo Modal</span>
                                    <span class="font-extrabold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950 border border-indigo-200/80 dark:border-indigo-800 px-2.5 py-0.5 rounded-lg">
                                        Rp {{ Number(getProfileResellerCost(selectedSingleProfile)).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div v-if="getProfileResellerCost(selectedSingleProfile) > (reseller.balance || 0)" class="bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 p-2.5 rounded-lg text-xs font-semibold flex items-center gap-2 border border-rose-200 dark:border-rose-800/50 mt-1">
                                    <svg class="w-4 h-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span>Saldo tidak mencukupi! Butuh Rp {{ Number(getProfileResellerCost(selectedSingleProfile)).toLocaleString('id-ID') }} (Saldo Anda: Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}).</span>
                                </div>
                            </div>

                            <!-- 3. FORMAT KREDENSIAL LOGIN -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Format Kredensial Login <span class="text-rose-500">*</span>
                                </label>
                                <div class="grid grid-cols-2 gap-3">
                                    <button 
                                        type="button" 
                                        @click="singleForm.login_type = 'username_only'"
                                        :class="singleForm.login_type === 'username_only' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                        class="py-2.5 px-4 rounded-xl border text-xs flex items-center justify-center gap-2 transition-all cursor-pointer"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                        <span>Hanya Username</span>
                                    </button>
                                    <button 
                                        type="button" 
                                        @click="singleForm.login_type = 'username_password'"
                                        :class="singleForm.login_type === 'username_password' ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold' : 'bg-white dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-slate-50 font-semibold'"
                                        class="py-2.5 px-4 rounded-xl border text-xs flex items-center justify-center gap-2 transition-all cursor-pointer"
                                    >
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                                        <span>Username &amp; Password</span>
                                    </button>
                                </div>
                                <p class="mt-1.5 text-xs text-slate-500 dark:text-slate-400">
                                    <span v-if="singleForm.login_type === 'username_only'">Mode Satu Kode: Pengguna login cukup mengetik Username (Password otomatis sama dengan Username).</span>
                                    <span v-else>Mode Dua Kode: Pengguna login memasukkan Username dan Password secara terpisah.</span>
                                </p>
                            </div>

                            <!-- 4. USERNAME / KODE LOGIN -->
                            <div class="bg-slate-50 dark:bg-slate-800/60 p-4 rounded-xl border border-slate-200/80 dark:border-slate-700 space-y-3.5">
                                <div>
                                    <div class="flex justify-between items-center mb-1.5">
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                            Username / Kode Login <span class="text-rose-500">*</span>
                                        </label>
                                        <button 
                                            type="button" 
                                            @click="generateRandomUsername"
                                            class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>Acak Username</span>
                                        </button>
                                    </div>
                                    <input 
                                        v-model="singleForm.username" 
                                        type="text" 
                                        placeholder="VCDCY85" 
                                        class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono font-bold tracking-wider text-base px-3.5 py-2.5 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 uppercase transition-all" 
                                        required
                                    />
                                    <div v-if="singleForm.errors.username" class="text-rose-500 text-xs mt-1">{{ singleForm.errors.username }}</div>
                                </div>

                                <div v-if="singleForm.login_type === 'username_password'">
                                    <div class="flex justify-between items-center mb-1.5">
                                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200">
                                            Password Login <span class="text-rose-500">*</span>
                                        </label>
                                        <button 
                                            type="button" 
                                            @click="generateRandomPassword"
                                            class="text-xs text-indigo-600 dark:text-indigo-400 hover:text-indigo-700 font-bold flex items-center gap-1 transition-colors cursor-pointer"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                            <span>Acak Password</span>
                                        </button>
                                    </div>
                                    <div class="relative">
                                        <input 
                                            v-model="singleForm.password" 
                                            :type="showSinglePassword ? 'text' : 'password'" 
                                            placeholder="Ketik password..." 
                                            class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-mono text-base px-3.5 py-2.5 pr-10 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500 transition-all" 
                                            required
                                        />
                                        <button 
                                            type="button" 
                                            @click="showSinglePassword = !showSinglePassword"
                                            class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-600 cursor-pointer"
                                        >
                                            <svg v-if="!showSinglePassword" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- 5. DATA PEMBELI (OPSIONAL) -->
                            <div class="bg-emerald-50/50 dark:bg-emerald-950/20 p-3.5 rounded-xl border border-emerald-200/80 dark:border-emerald-900/50 space-y-2.5">
                                <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-700 dark:text-emerald-400">
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M.057 24l1.687-6.163c-1.041-1.804-1.588-3.849-1.587-5.946.003-6.556 5.338-11.891 11.893-11.891 3.181.001 6.167 1.24 8.413 3.488 2.245 2.248 3.481 5.236 3.48 8.414-.003 6.557-5.338 11.892-11.893 11.892-1.99-.001-3.951-.5-5.688-1.448l-6.305 1.654zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884-.001 2.225.651 3.891 1.746 5.634l-.999 3.648 3.742-.981z"/></svg>
                                    <span>Data Pembeli (Opsional — untuk cari nama &amp; kirim WA)</span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">Nama Pembeli</label>
                                        <input v-model="singleForm.buyer_name" type="text" placeholder="Contoh: Budi Santoso" class="w-full bg-white dark:bg-slate-900 border border-emerald-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-sm px-3 py-2 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500" />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 mb-1">No. WhatsApp</label>
                                        <input v-model="singleForm.buyer_phone" type="text" placeholder="081234567890" class="w-full bg-white dark:bg-slate-900 border border-emerald-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-sm px-3 py-2 focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500" />
                                    </div>
                                </div>
                            </div>

                            <!-- LIVE PREVIEW VOUCHER CARD -->
                            <div v-if="singleForm.username" class="p-3.5 bg-gradient-to-br from-indigo-600 to-indigo-700 rounded-xl text-white shadow-md border border-indigo-500/40">
                                <div class="flex justify-between items-start mb-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full bg-emerald-300 animate-pulse"></span>
                                        <span class="text-[10px] uppercase font-bold tracking-wider text-indigo-100">Live Preview Voucher</span>
                                    </div>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-extrabold bg-white/15 text-white">
                                        Tarif: Rp {{ Number(selectedSingleProfile?.price || 0).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div class="bg-white/10 backdrop-blur-sm p-3 rounded-lg border border-white/15 flex justify-between items-center">
                                    <div>
                                        <p class="text-xs text-indigo-100">Username: <span class="font-mono font-bold text-white text-sm">{{ singleForm.username }}</span></p>
                                        <p v-if="singleForm.login_type === 'username_password'" class="text-xs text-indigo-100">
                                            Password: <span class="font-mono font-bold text-amber-200">{{ singleForm.password || '-' }}</span>
                                        </p>
                                        <p v-else class="text-[11px] text-indigo-100/80 italic">User = Password</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-xs font-bold text-white">{{ selectedSingleProfile?.name || '-' }}</p>
                                        <p class="text-[10px] text-indigo-100">{{ selectedSingleProfile?.duration || '-' }}</p>
                                    </div>
                                </div>
                            </div>
                        </form>

                        <!-- TAB 2: BULK VOUCHER -->
                        <form id="reseller-bulk-gen-form" v-else @submit.prevent="submitBulkForm" class="space-y-4">
                            <!-- 1. PILIH PROFIL -->
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1.5">
                                    Pilih Profil Paket Hotspot <span class="text-rose-500">*</span>
                                </label>
                                <select v-model="bulkForm.voucher_profile_id" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-sm font-semibold text-slate-900 dark:text-white px-3.5 py-2.5 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500" required>
                                    <option value="" disabled>-- Pilih Profil --</option>
                                    <option v-for="prof in sellableProfiles" :key="prof.id" :value="prof.id">
                                        {{ prof.name }} (Modal: Rp{{ Number(getProfileResellerCost(prof)).toLocaleString('id-ID') }})
                                    </option>
                                </select>
                            </div>

                            <!-- 2. JUMLAH GENERATE & QUICK PICKS -->
                            <div>
                                <div class="flex justify-between items-center mb-1.5">
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider">
                                        Jumlah Voucher (Qty) <span class="text-rose-500">*</span>
                                    </label>
                                    <div class="flex gap-1.5">
                                        <button 
                                            v-for="amt in [10, 25, 50, 100]" 
                                            :key="amt"
                                            type="button" 
                                            @click="bulkForm.amount = amt"
                                            :class="bulkForm.amount === amt ? 'bg-indigo-600 text-white border-indigo-600 font-bold' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-slate-700 hover:bg-indigo-50'"
                                            class="px-2.5 py-0.5 rounded-md text-[11px] border transition-colors cursor-pointer"
                                        >
                                            {{ amt }}
                                        </button>
                                    </div>
                                </div>
                                <input v-model.number="bulkForm.amount" type="number" min="1" max="500" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white font-bold text-sm px-3.5 py-2.5 focus:ring-2 focus:ring-indigo-500/25 focus:border-indigo-500" required />
                            </div>

                            <!-- 3. PANJANG KARAKTER & PREFIX -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">Panjang Karakter <span class="text-rose-500">*</span></label>
                                    <input v-model.number="bulkForm.length" type="number" min="4" max="12" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-sm px-3 py-2.5 font-bold" required />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">Prefix (Opsional)</label>
                                    <input v-model="bulkForm.prefix" type="text" maxlength="4" placeholder="Contoh: VC" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-sm px-3 py-2.5 uppercase font-mono" />
                                </div>
                            </div>

                            <!-- 4. KOMBINASI & FORMAT KREDENSIAL -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">Kombinasi Karakter <span class="text-rose-500">*</span></label>
                                    <select v-model="bulkForm.combination" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm px-3 py-2.5" required>
                                        <optgroup label="── Populer &amp; Standar ──">
                                            <option value="alphanumeric">Huruf Besar &amp; Angka (A1B2C)</option>
                                            <option value="alphanumeric_lower">Huruf Kecil &amp; Angka (a1b2c)</option>
                                            <option value="alphanumeric_mixed">Campur Huruf Besar, Kecil &amp; Angka (aB1c2)</option>
                                            <option value="numeric">Hanya Angka (12345)</option>
                                        </optgroup>
                                        <optgroup label="── Anti Salah Ketik (Hotspot) ──">
                                            <option value="clean_readable">Mudah Dibaca Kapital (Tanpa 0, O, 1, I, L)</option>
                                            <option value="clean_readable_lower">Mudah Dibaca Kecil (Tanpa 0, o, 1, i, l)</option>
                                        </optgroup>
                                        <optgroup label="── Hanya Huruf ──">
                                            <option value="alpha">Hanya Huruf Besar (ABCDE)</option>
                                            <option value="alpha_lower">Hanya Huruf Kecil (abcdef)</option>
                                        </optgroup>
                                        <optgroup label="── Pola Unik &amp; Mudah Diingat ──">
                                            <option value="consonant_vowel">Mudah Dieja: Konsonan-Vokal (BADE84)</option>
                                            <option value="words_numeric">Kata Indonesia + Angka (KOPI25, CERIA78)</option>
                                        </optgroup>
                                    </select>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-600 dark:text-slate-300 uppercase tracking-wider mb-1">Format Kredensial <span class="text-rose-500">*</span></label>
                                    <select v-model="bulkForm.type" class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-xl text-slate-900 dark:text-white text-xs sm:text-sm px-3 py-2.5" required>
                                        <option value="vc">Satu Kode (User = Pass)</option>
                                        <option value="up">Username &amp; Password Beda</option>
                                    </select>
                                </div>
                            </div>

                            <!-- 5. RINCIAN MODAL & ESTIMASI KEUNTUNGAN BULK -->
                            <div v-if="selectedBulkProfile" class="p-4 bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 rounded-xl space-y-2 text-xs">
                                <div class="flex justify-between items-center text-sm">
                                    <span class="font-bold text-slate-700 dark:text-slate-200">Total Potong Saldo Modal</span>
                                    <span class="font-extrabold text-indigo-700 dark:text-indigo-300 bg-indigo-50 dark:bg-indigo-950 border border-indigo-200/80 dark:border-indigo-800 px-2.5 py-0.5 rounded-lg">
                                        Rp {{ Number(getTotalBulkCost).toLocaleString('id-ID') }}
                                    </span>
                                </div>
                                <div class="flex justify-between items-center text-emerald-700 dark:text-emerald-400 font-semibold bg-emerald-50/80 dark:bg-emerald-950/40 px-2.5 py-1.5 rounded-lg border border-emerald-200/70 dark:border-emerald-900/40">
                                    <span>Estimasi Keuntungan Reseller</span>
                                    <span class="font-bold">+Rp {{ Number(getTotalBulkProfit).toLocaleString('id-ID') }}</span>
                                </div>
                                <div v-if="getTotalBulkCost > (reseller.balance || 0)" class="bg-rose-50 dark:bg-rose-950/60 text-rose-700 dark:text-rose-300 p-2.5 rounded-lg text-xs font-semibold flex items-center gap-2 border border-rose-200 dark:border-rose-800/50 mt-1">
                                    <svg class="w-4 h-4 shrink-0 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span>Saldo Anda tidak mencukupi! Butuh Rp {{ Number(getTotalBulkCost).toLocaleString('id-ID') }} (Saldo Anda: Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}).</span>
                                </div>
                            </div>
                        </form>
                    </div>

                    <!-- MODAL FOOTER -->
                    <div class="px-6 py-4 border-t border-slate-200/80 dark:border-slate-800 bg-slate-50/90 dark:bg-slate-900 flex justify-between items-center shrink-0">
                        <button 
                            type="button" 
                            @click="closeGenerateModal" 
                            class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-700 bg-white dark:bg-slate-800 text-xs font-bold text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition-colors cursor-pointer"
                        >
                            Batal
                        </button>
                        <div>
                            <button 
                                v-if="activeGeneratorTab === 'single'"
                                type="submit" 
                                form="reseller-single-gen-form"
                                :disabled="singleForm.processing || !singleForm.voucher_profile_id || !singleForm.username || (getProfileResellerCost(selectedSingleProfile) > (reseller.balance || 0))"
                                class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <svg v-if="singleForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ singleForm.processing ? 'Menyimpan...' : 'Buat 1 Voucher' }}</span>
                            </button>

                            <button 
                                v-else
                                type="submit" 
                                form="reseller-bulk-gen-form"
                                :disabled="bulkForm.processing || !bulkForm.voucher_profile_id || !bulkForm.amount || (getTotalBulkCost > (reseller.balance || 0))"
                                class="px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold shadow-sm transition-all flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                            >
                                <svg v-if="bulkForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ bulkForm.processing ? 'Generating...' : `Generate ${bulkForm.amount} Voucher` }}</span>
                            </button>
                        </div>
                    </div>

                </div>
            </div>
        </Teleport>
        <!-- Modal Atur Nama Konter / Outlet -->
        <Teleport to="body">
            <div v-if="showOutletModal" class="fixed inset-0 z-[120] flex items-center justify-center p-4">
                <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showOutletModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 border border-gray-100 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-md overflow-hidden z-10 animate-fade-in-up">
                    <div class="p-5 border-b border-gray-100 dark:border-slate-800 bg-gradient-to-r from-indigo-50/80 to-white dark:from-indigo-950/40 dark:to-slate-900 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-2xl bg-indigo-600 text-white flex items-center justify-center text-lg shadow-sm">
                                🏪
                            </div>
                            <div>
                                <h3 class="text-base font-black text-gray-900">Nama Konter / Outlet</h3>
                                <p class="text-xs text-gray-500">Tampil otomatis di bagian bawah kartu voucher</p>
                            </div>
                        </div>
                        <button type="button" @click="showOutletModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <form @submit.prevent="saveOutletName" class="p-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-1.5">
                                Nama Konter / Outlet Anda
                            </label>
                            <input
                                v-model="outletForm.outlet_name"
                                type="text"
                                maxlength="120"
                                placeholder="Contoh: Berkah Cell / Warung WiFi Pak Budi"
                                class="w-full rounded-xl border-gray-300 text-sm font-semibold text-gray-900 focus:border-indigo-500 focus:ring-indigo-500"
                            />
                            <p v-if="outletForm.errors.outlet_name" class="text-xs text-rose-600 font-semibold mt-1">{{ outletForm.errors.outlet_name }}</p>
                            <p class="text-[11px] text-gray-500 mt-1.5 leading-relaxed">
                                Nama konter ini akan tercetak di semua voucher yang Anda cetak. Logo perusahaan dan link login hotspot tetap mengikuti pengaturan resmi perusahaan.
                            </p>
                        </div>
                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
                            <button
                                type="button"
                                @click="showOutletModal = false"
                                class="px-4 py-2 rounded-xl bg-gray-100 hover:bg-gray-200 text-gray-700 text-xs font-bold cursor-pointer"
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                :disabled="outletForm.processing"
                                class="px-5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-sm disabled:opacity-50 cursor-pointer"
                            >
                                {{ outletForm.processing ? 'Menyimpan...' : 'Simpan Nama Konter' }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Teleport>

        <!-- MODAL VIDEO TUTORIAL GENERATE VOUCHER -->
        <Teleport to="body">
            <div v-if="showTutorialModal" class="fixed inset-0 z-[120] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="closeTutorialModal"></div>
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden animate-fade-in-up my-auto z-10">
                    <!-- Header -->
                    <div class="px-5 sm:px-6 py-4 bg-gradient-to-r from-indigo-950 via-slate-900 to-emerald-950 text-white flex items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-sm sm:text-base font-extrabold tracking-tight text-white truncate">
                                    Video Tutorial Lengkap Akun Reseller &amp; Biller
                                </h3>
                                <p class="text-[11px] sm:text-xs text-slate-300 truncate">
                                    Panduan 10 Bab Lengkap Menu, Fitur, Fungsi &amp; Tim Affiliate (Suara &amp; Teks • 05:09)
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeTutorialModal"
                            class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white/80 hover:text-white flex items-center justify-center transition-colors shrink-0 cursor-pointer"
                            aria-label="Tutup modal tutorial"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Video Player & Chapters -->
                    <div class="p-4 sm:p-5 overflow-y-auto space-y-4 bg-slate-50 dark:bg-slate-950">
                        <div class="rounded-2xl overflow-hidden bg-black shadow-lg border border-slate-200 dark:border-slate-800 aspect-video">
                            <video
                                ref="tutorialVideoRef"
                                :src="tutorialVideoUrl"
                                controls
                                playsinline
                                preload="metadata"
                                class="w-full h-full object-contain bg-black"
                            >
                                Browser Anda tidak mendukung pemutar video HTML5. Silakan klik tombol Download Video di bawah.
                            </video>
                        </div>

                        <!-- Quick Chapter Navigation -->
                        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-3.5">
                            <div class="flex items-center justify-between gap-2 mb-2.5">
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                    Lompat Cepat ke Bagian Tutorial
                                </span>
                                <span class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400">
                                    Klik untuk langsung memutar
                                </span>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="ch in tutorialChapters"
                                    :key="ch.time"
                                    type="button"
                                    @click="seekTutorial(ch.time)"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-indigo-50 text-slate-700 hover:text-indigo-700 dark:bg-slate-800 dark:hover:bg-indigo-950 dark:text-slate-200 dark:hover:text-indigo-300 border border-slate-200/80 dark:border-slate-700 transition-colors cursor-pointer"
                                >
                                    <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-indigo-100 dark:bg-indigo-900/70 text-indigo-700 dark:text-indigo-300">{{ ch.stamp }}</span>
                                    <span>{{ ch.label }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Footer with Download Button -->
                    <div class="px-5 sm:px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-200/80 dark:border-slate-800 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 shrink-0">
                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Video format <strong>MP4 HD (suara narasi Indonesia + teks)</strong> — bisa disimpan di HP atau dibagikan ke loket binaan via WhatsApp.
                        </p>
                        <div class="flex items-center gap-2.5 shrink-0">
                            <button
                                type="button"
                                @click="closeTutorialModal"
                                class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl text-xs font-bold border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-slate-800 transition-colors cursor-pointer"
                            >
                                Tutup
                            </button>
                            <a
                                :href="tutorialDownloadUrl"
                                download="Tutorial-Lengkap-Reseller-Biller-VizBill.mp4"
                                class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-700 active:bg-emerald-800 text-white shadow-sm shadow-emerald-500/25 transition-all cursor-pointer"
                            >
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                <span>Download Video (MP4)</span>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>
        <!-- Modal ID Card Mitra Resmi & Surat Penunjukan Mitra Resmi -->
        <Teleport to="body">
            <div
                v-if="showCredentialModal && official_credential"
                class="fixed inset-0 z-[150] flex items-center justify-center p-3 sm:p-5 overflow-y-auto"
                role="dialog"
                aria-modal="true"
                aria-label="ID Card & Surat Penunjukan Mitra Resmi"
            >
                <div
                    class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm transition-opacity"
                    @click="showCredentialModal = false"
                ></div>

                <div
                    class="relative w-full max-h-[93vh] bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200/90 dark:border-slate-700/80 flex flex-col overflow-hidden my-auto z-10 animate-fade-in-up transition-all"
                    :class="credentialActiveTab === 'banner' ? 'max-w-6xl' : 'max-w-4xl'"
                >
                    <!-- Top Accent Hairline -->
                    <div class="h-1.5 w-full bg-gradient-to-r from-purple-700 via-fuchsia-500 to-indigo-500 shrink-0"></div>

                    <!-- Modal Header -->
                    <div class="px-5 py-4 sm:px-6 bg-gradient-to-r from-purple-950 via-indigo-950 to-slate-950 text-white flex flex-col sm:flex-row sm:items-center justify-between gap-3 shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-gradient-to-br from-sky-400 to-indigo-500 text-slate-950 flex items-center justify-center shadow-lg shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h2 class="text-sm sm:text-base font-extrabold tracking-tight text-white">Identitas &amp; Legalitas Mitra Resmi</h2>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-emerald-500/20 text-emerald-300 border border-emerald-400/35">
                                        ✓ Terverifikasi QR
                                    </span>
                                </div>
                                <p class="text-[11px] text-slate-300 truncate mt-0.5">
                                    {{ official_credential.partner_code }} • {{ official_credential.partner_label }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center justify-between sm:justify-end gap-2 shrink-0">
                            <!-- Tab Switcher -->
                            <div class="inline-flex flex-wrap p-1 rounded-xl bg-white/10 border border-white/10 gap-1">
                                <button
                                    type="button"
                                    @click="credentialActiveTab = 'idcard'"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-extrabold transition cursor-pointer"
                                    :class="credentialActiveTab === 'idcard' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-200 hover:text-white'"
                                >
                                    🪪 ID Card Resmi
                                </button>
                                <button
                                    type="button"
                                    @click="credentialActiveTab = 'letter'"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-extrabold transition cursor-pointer"
                                    :class="credentialActiveTab === 'letter' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-200 hover:text-white'"
                                >
                                    📜 Surat Penunjukan
                                </button>
                                <button
                                    type="button"
                                    @click="switchCredentialTab('banner')"
                                    class="px-3 py-1.5 rounded-lg text-[11px] font-extrabold transition cursor-pointer"
                                    :class="credentialActiveTab === 'banner' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-200 hover:text-white'"
                                >
                                    🪧 Banner Spanduk
                                </button>
                            </div>

                            <button
                                type="button"
                                @click="showCredentialModal = false"
                                class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-slate-300 hover:text-white flex items-center justify-center transition cursor-pointer shrink-0"
                            >
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Scrollable Content -->
                    <div class="p-5 sm:p-6 overflow-y-auto flex-1 bg-slate-100/80 dark:bg-slate-950/60">
                        <!-- TAB 1: ID CARD MITRA RESMI -->
                        <div v-if="credentialActiveTab === 'idcard'" class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                            <!-- Visual PVC ID Card Preview (Official Purple-Pearl Corporate Design) -->
                            <div class="lg:col-span-6 flex justify-center">
                                <div
                                    class="relative w-full max-w-[356px] rounded-[28px] overflow-hidden shadow-2xl border border-purple-300/70 select-none bg-[#f8f6fd]"
                                    style="background-image: url('/images/partner-id-card-bg.jpg'); background-size: 100% 100%; background-position: center; background-repeat: no-repeat;"
                                >
                                    <!-- Lanyard Punch Slot Visual -->
                                    <div class="flex justify-center pt-2.5">
                                        <div class="w-14 h-2 rounded-full bg-white/75 border border-purple-900/20 shadow-inner"></div>
                                    </div>

                                    <!-- Centered Corporate Brand Lockup -->
                                    <div class="px-6 pt-5 pb-2 text-center">
                                        <div v-if="official_credential.company?.logo_url" class="inline-flex items-center justify-center max-w-[180px] h-12 mx-auto">
                                            <img :src="official_credential.company.logo_url" :alt="official_credential.company.name" class="max-h-10 max-w-full object-contain drop-shadow-sm" />
                                        </div>
                                        <div v-else class="w-12 h-12 mx-auto rounded-2xl bg-gradient-to-br from-purple-800 to-fuchsia-600 text-white font-black text-sm flex items-center justify-center shadow-md shadow-purple-900/20">
                                            VGC
                                        </div>
                                        <div class="text-[13px] font-black uppercase tracking-wide text-purple-950 mt-2 truncate">
                                            {{ official_credential.company?.name }}
                                        </div>
                                        <div class="flex items-center justify-center gap-2 mt-0.5">
                                            <span class="h-px w-5 bg-purple-400/60"></span>
                                            <span class="text-[9px] font-extrabold uppercase tracking-[0.18em] text-purple-700">Kartu Identitas Mitra Resmi</span>
                                            <span class="h-px w-5 bg-purple-400/60"></span>
                                        </div>
                                    </div>

                                    <!-- Executive Avatar Emblem + Verified Checkmark Seal -->
                                    <div class="px-5 pt-2 pb-3 text-center">
                                        <div class="relative inline-flex items-center justify-center">
                                            <div class="p-1.5 rounded-full bg-purple-500/10">
                                                <div class="p-1 rounded-full bg-white shadow-lg shadow-purple-900/15 ring-2" :class="credentialCardRingClass">
                                                    <div class="w-16 h-16 rounded-full bg-gradient-to-br from-purple-950 via-purple-700 to-fuchsia-600 text-white font-black text-xl flex items-center justify-center">
                                                        {{ credentialInitials }}
                                                    </div>
                                                </div>
                                            </div>
                                            <span
                                                class="absolute bottom-1 right-1 w-6 h-6 rounded-full border-2 border-white flex items-center justify-center text-[11px] font-black text-white shadow-md"
                                                :class="official_credential.is_verified_active ? 'bg-emerald-500' : 'bg-rose-500'"
                                            >
                                                {{ official_credential.is_verified_active ? '✓' : '✕' }}
                                            </span>
                                        </div>

                                        <div class="mt-2.5">
                                            <div class="text-[17px] font-black text-purple-950 leading-tight">{{ official_credential.full_name }}</div>
                                            <div class="text-[11px] text-purple-800/75 font-semibold mt-0.5 truncate">
                                                Konter / Loket: {{ official_credential.outlet_name }}
                                            </div>
                                        </div>

                                        <div class="mt-2 flex flex-col items-center gap-1.5">
                                            <span class="inline-flex items-center gap-1 px-4 py-1 rounded-full text-[10px] font-black uppercase tracking-wider shadow-md shadow-purple-900/15" :class="credentialTierPillClass">
                                                <span>★</span>
                                                <span>{{ official_credential.partner_label }}</span>
                                            </span>
                                            <span
                                                class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[9px] font-extrabold uppercase tracking-wider border"
                                                :class="official_credential.is_verified_active ? 'bg-emerald-500/10 text-emerald-700 border-emerald-500/30' : 'bg-rose-500/10 text-rose-700 border-rose-500/30'"
                                            >
                                                <span class="w-1.5 h-1.5 rounded-full" :class="official_credential.is_verified_active ? 'bg-emerald-500' : 'bg-rose-500'"></span>
                                                <span>{{ official_credential.is_verified_active ? 'Terverifikasi & Aktif Resmi' : 'Status Nonaktif' }}</span>
                                            </span>
                                        </div>
                                    </div>

                                    <!-- Smart Frosted Glass Identity Grid -->
                                    <div class="mx-4 rounded-2xl bg-white/90 backdrop-blur-sm border border-purple-200/80 shadow-md shadow-purple-900/10 overflow-hidden">
                                        <div class="px-3.5 py-2 bg-purple-600/[0.06] border-b border-purple-200/60 flex items-center justify-between gap-2">
                                            <span class="text-[9.5px] font-extrabold uppercase tracking-wider text-purple-900/65">ID Registrasi Mitra</span>
                                            <span class="font-mono text-xs font-black text-purple-800">{{ official_credential.partner_code }}</span>
                                        </div>
                                        <div class="grid grid-cols-2 divide-x divide-purple-200/60 text-[10.5px]">
                                            <div class="p-2.5 border-b border-purple-200/50 min-w-0">
                                                <div class="text-[8.5px] font-extrabold uppercase tracking-wider text-purple-900/55">Wilayah Layanan</div>
                                                <div class="font-extrabold text-purple-950 truncate mt-0.5">{{ official_credential.area_name }}</div>
                                            </div>
                                            <div class="p-2.5 border-b border-purple-200/50 min-w-0">
                                                <div class="text-[8.5px] font-extrabold uppercase tracking-wider text-purple-900/55">Kontak WhatsApp</div>
                                                <div class="font-mono font-extrabold text-purple-950 truncate mt-0.5">{{ official_credential.phone }}</div>
                                            </div>
                                            <div class="p-2.5 min-w-0">
                                                <div class="text-[8.5px] font-extrabold uppercase tracking-wider text-purple-900/55">Terdaftar Sejak</div>
                                                <div class="font-extrabold text-purple-950 truncate mt-0.5">{{ official_credential.joined_date }}</div>
                                            </div>
                                            <div class="p-2.5 min-w-0">
                                                <div class="text-[8.5px] font-extrabold uppercase tracking-wider text-purple-900/55">No. Surat Resmi</div>
                                                <div class="font-mono font-extrabold text-purple-950 truncate mt-0.5">{{ official_credential.letter_number }}</div>
                                            </div>
                                        </div>
                                        <div v-if="official_credential.referral_code" class="mx-2.5 mb-2.5 px-3 py-1.5 rounded-xl bg-amber-500/15 border border-amber-500/30 flex items-center justify-between gap-2">
                                            <span class="text-[9px] font-extrabold uppercase tracking-wider text-amber-900">Kode Referral Master</span>
                                            <span class="font-mono text-[11px] font-black text-amber-700">{{ official_credential.referral_code }}</span>
                                        </div>
                                    </div>

                                    <!-- Smart QR Verification Dock -->
                                    <div class="mx-4 mt-3 mb-7 p-3 rounded-2xl bg-white/95 backdrop-blur-sm border border-purple-200/90 shadow-lg shadow-purple-950/15 flex items-center gap-3">
                                        <div class="relative w-16 h-16 rounded-xl bg-white p-1.5 border border-purple-200/80 flex items-center justify-center shrink-0">
                                            <span class="absolute top-0.5 left-0.5 w-2.5 h-2.5 border-t-2 border-l-2 border-purple-600 rounded-tl-sm"></span>
                                            <span class="absolute top-0.5 right-0.5 w-2.5 h-2.5 border-t-2 border-r-2 border-purple-600 rounded-tr-sm"></span>
                                            <span class="absolute bottom-0.5 left-0.5 w-2.5 h-2.5 border-b-2 border-l-2 border-purple-600 rounded-bl-sm"></span>
                                            <span class="absolute bottom-0.5 right-0.5 w-2.5 h-2.5 border-b-2 border-r-2 border-purple-600 rounded-br-sm"></span>
                                            <img v-if="credentialQrDataUrl" :src="credentialQrDataUrl" alt="QR Verifikasi Mitra" class="w-full h-full object-contain" />
                                            <div v-else class="text-[9px] text-purple-400 font-bold text-center">QR</div>
                                        </div>
                                        <div class="min-w-0">
                                            <span class="inline-block px-2 py-0.5 rounded-full bg-purple-100 text-purple-700 text-[8.5px] font-extrabold uppercase tracking-wider">
                                                Digital Verified QR
                                            </span>
                                            <div class="text-[11.5px] font-black text-purple-950 mt-0.5">Verifikasi Keaslian Mitra</div>
                                            <p class="text-[9.5px] text-slate-600 leading-snug mt-0.5">
                                                Scan QR dengan kamera HP untuk cek status aktif &amp; legalitas mitra secara real-time.
                                            </p>
                                            <div class="text-[9px] font-mono font-bold text-purple-700 mt-1 truncate">
                                                Hotline: {{ official_credential.company?.phone }}
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Micro-caption nestled on the bottom royal purple wave -->
                                    <div class="px-4 pb-2.5 text-right">
                                        <span class="text-[8px] font-extrabold uppercase tracking-widest text-white/90 drop-shadow-sm">
                                            Authorized Partner • {{ official_credential.company?.website || 'vizbill.viruzs.net' }}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Right Column: Authorities & Download Controls -->
                            <div class="lg:col-span-6 space-y-4">
                                <div class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/85 dark:border-slate-700/80 space-y-3 shadow-2xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                                            Wewenang Resmi Mitra
                                        </h3>
                                        <span class="text-[10.5px] font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                            {{ official_credential.letter_number }}
                                        </span>
                                    </div>
                                    <ul class="space-y-2">
                                        <li
                                            v-for="(authText, aIdx) in official_credential.authorities"
                                            :key="'auth-' + aIdx"
                                            class="p-2.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-500/10 border border-emerald-200/70 dark:border-emerald-500/25 text-xs text-slate-700 dark:text-slate-200 flex items-start gap-2 leading-relaxed font-medium"
                                        >
                                            <span class="text-emerald-600 dark:text-emerald-400 font-black mt-0.5">✓</span>
                                            <span>{{ authText }}</span>
                                        </li>
                                    </ul>
                                </div>

                                <div class="p-4 rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/85 dark:border-slate-700/80 space-y-3 shadow-2xs">
                                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 dark:text-slate-200">
                                        Unduh &amp; Verifikasi Kredensial
                                    </h3>
                                    <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                                        Unduh ID Card resolusi HD (`1024×1536 px`, rasio 2:3 standar kartu PVC/lanyard resmi) untuk dicetak, dipasang di konter, atau dikirim ke pelanggan sebagai bukti mitra resmi.
                                    </p>

                                    <div class="space-y-2">
                                        <button
                                            type="button"
                                            @click="handleDownloadIdCard"
                                            :disabled="downloadingIdCard"
                                            class="w-full py-2.5 px-4 rounded-xl text-xs font-extrabold bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white shadow-sm transition active:scale-[0.99] cursor-pointer flex items-center justify-center gap-2 disabled:opacity-60"
                                        >
                                            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                            <span>{{ downloadingIdCard ? 'Menyiapkan ID Card HD...' : 'Download ID Card Mitra (PNG HD)' }}</span>
                                        </button>

                                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                            <button
                                                type="button"
                                                @click="copyVerifyUrl"
                                                class="py-2 px-3 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:hover:bg-indigo-500/25 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30 transition cursor-pointer flex items-center justify-center gap-1.5"
                                            >
                                                <span>🔗 Salin Link Verifikasi</span>
                                            </button>
                                            <a
                                                :href="official_credential.verify_url"
                                                target="_blank"
                                                rel="noopener"
                                                class="py-2 px-3 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 transition flex items-center justify-center gap-1.5"
                                            >
                                                <span>🔍 Cek Halaman Publik</span>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 2: SURAT PENUNJUKAN MITRA RESMI (KOP SURAT ASLI A4) -->
                        <div v-else-if="credentialActiveTab === 'letter'" class="overflow-x-auto pb-2">
                            <div class="relative w-[700px] h-[990px] mx-auto bg-white text-slate-900 rounded-xl border border-slate-300 shadow-xl overflow-hidden font-serif">
                                <!-- Kop Surat Resmi Asli PT VIRUZS GLOBAL CONNECTION (Utuh Tanpa Perubahan) -->
                                <img
                                    src="/images/kop-surat-viruzs-a4.png?v=2"
                                    alt="Kop Surat Resmi PT VIRUZS GLOBAL CONNECTION"
                                    class="absolute inset-0 w-full h-full object-fill pointer-events-none select-none"
                                />

                                <!-- Logo Aktif Aplikasi (Otomatis Mengikuti Pengaturan Aplikasi) -->
                                <div
                                    class="absolute z-20 flex items-center justify-center pointer-events-none select-none"
                                    style="left: 7.5%; top: 3.2%; width: 38.5%; height: 6.8%;"
                                >
                                    <img
                                        :src="official_credential.company?.logo_url || '/images/logo-viruzs-app.png'"
                                        :alt="official_credential.company?.name || 'PT VIRUZS GLOBAL CONNECTION'"
                                        class="max-w-full max-h-full w-auto h-auto object-contain block"
                                    />
                                </div>

                                <!-- Zona Isi Surat Presisi A4 (Aman dari Kop Atas & Footer Bawah) -->
                                <div class="relative z-10 w-full h-full pt-[156px] pb-[146px] px-[66px] flex flex-col">
                                    <!-- Judul Surat -->
                                    <div class="text-center font-sans mb-2.5">
                                        <div class="inline-block text-[14px] font-black uppercase tracking-wider text-purple-950 border-b-2 border-purple-800 pb-0.5">
                                            SURAT PENUNJUKAN MITRA RESMI
                                        </div>
                                        <div class="text-[10.5px] font-mono font-bold text-slate-600 mt-0.5">
                                            Nomor: {{ official_credential.letter_number }}
                                        </div>
                                    </div>

                                    <p class="text-[11px] leading-snug text-justify mb-2">
                                        Yang bertanda tangan di bawah ini, Manajemen <strong>PT VIRUZS GLOBAL CONNECTION</strong>, dengan ini menerangkan dan menunjuk secara resmi pihak di bawah ini sebagai Mitra Usaha Resmi kami:
                                    </p>

                                    <!-- Tabel Identitas -->
                                    <div class="rounded-lg border border-purple-900/15 bg-white/80 mb-2 overflow-hidden">
                                        <table class="w-full text-[10.5px] border-collapse">
                                            <tbody class="divide-y divide-purple-900/10">
                                                <tr><td class="py-0.5 px-2.5 font-bold w-44 text-slate-800">Nama Lengkap Mitra</td><td class="py-0.5 w-3 text-center font-bold">:</td><td class="py-0.5 px-2 font-bold text-slate-950">{{ official_credential.full_name }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Nama Konter / Loket Usaha</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2 font-bold text-slate-950">{{ official_credential.outlet_name }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">ID Registrasi Mitra</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2 font-mono font-bold text-purple-900">{{ official_credential.partner_code }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Status / Jenjang Kemitraan</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2"><span class="px-2 py-0.5 rounded bg-purple-100 text-purple-900 border border-purple-300 font-sans text-[9.5px] font-extrabold">{{ official_credential.partner_label }}</span></td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Nomor Telepon / WhatsApp</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2">{{ official_credential.phone }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Wilayah / Area Layanan</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2">{{ official_credential.area_name }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Alamat Usaha / Domisili</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2">{{ official_credential.address }}</td></tr>
                                                <tr v-if="official_credential.referral_code"><td class="py-0.5 px-2.5 font-bold text-slate-800">Kode Referral Distributor</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2 font-mono font-bold text-purple-900">{{ official_credential.referral_code }}</td></tr>
                                                <tr><td class="py-0.5 px-2.5 font-bold text-slate-800">Terdaftar Resmi Sejak</td><td class="py-0.5 text-center font-bold">:</td><td class="py-0.5 px-2">{{ official_credential.joined_date }}</td></tr>
                                            </tbody>
                                        </table>
                                    </div>

                                    <p class="text-[11px] leading-snug text-justify mb-1">
                                        Sehubungan dengan penunjukan tersebut, Mitra yang bersangkutan diberikan hak dan wewenang resmi untuk menjalankan operasional layanan sebagai berikut:
                                    </p>

                                    <ol class="list-decimal pl-5 space-y-0.5 text-[10.5px] leading-snug mb-2">
                                        <li v-for="(authItem, idx) in official_credential.authorities" :key="'l-auth-' + idx" class="text-justify">{{ authItem }}</li>
                                    </ol>

                                    <div class="p-2 bg-purple-50/90 border border-purple-200/80 border-l-4 border-l-purple-900 rounded-md text-[9.8px] leading-snug text-slate-800 font-sans text-justify mb-1.5">
                                        <strong>Ketentuan &amp; Keabsahan Dokumen:</strong> Surat Penunjukan ini berlaku selama status akun Mitra tercatat <strong>AKTIF</strong> pada sistem resmi PT VIRUZS GLOBAL CONNECTION. Keaslian dokumen dapat diverifikasi langsung (<em>real-time</em>) dengan memindai QR Code di bawah ini.
                                    </div>

                                    <p class="text-[10.8px] leading-snug text-justify">
                                        Demikian Surat Penunjukan Mitra Resmi ini diterbitkan untuk dipergunakan sebagaimana mestinya sebagai bukti legalitas kemitraan yang sah.
                                    </p>

                                    <!-- QR & Digital Signature -->
                                    <div class="mt-auto pt-1.5 flex items-end justify-between gap-4">
                                        <div class="p-2 rounded-xl border border-purple-300/80 bg-white/95 text-center font-sans w-32 shrink-0 shadow-xs">
                                            <img v-if="credentialQrDataUrl" :src="credentialQrDataUrl" alt="QR Verifikasi Surat" class="w-[74px] h-[74px] mx-auto mb-1" />
                                            <div class="text-[7.5px] font-bold text-purple-900 uppercase leading-tight">
                                                Scan QR Verifikasi Resmi<br />
                                                <span class="font-mono text-slate-900 font-extrabold">{{ official_credential.partner_code }}</span>
                                            </div>
                                        </div>

                                        <div class="text-center w-60 bg-white/80 rounded-lg py-1 px-2 space-y-0.5">
                                            <div class="text-[10.5px]">Sukabumi, {{ official_credential.issued_date }}</div>
                                            <div class="text-[10.5px] font-bold text-purple-950 whitespace-nowrap">PT VIRUZS GLOBAL CONNECTION</div>
                                            <div class="py-1.5 flex justify-center">
                                                <span class="inline-block border-2 border-purple-800 text-purple-800 bg-purple-50/85 rounded-lg px-2.5 py-0.5 font-sans text-[8px] font-black uppercase tracking-wider -rotate-3 leading-tight">
                                                    ✓ Terverifikasi Digital<br />{{ official_credential.partner_code }}
                                                </span>
                                            </div>
                                            <div class="text-[11px] font-bold underline underline-offset-2">{{ official_credential.company?.signer_name }}</div>
                                            <div class="text-[9.5px] text-slate-600">{{ official_credential.company?.signer_title }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- TAB 3: BANNER SPANDUK CETAK TOKO/KONTER OTOMATIS -->
                        <div v-else class="space-y-4">
                            <!-- Banner Specs & Auto-Sync Highlights -->
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <div class="p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-purple-200/80 dark:border-purple-500/30 shadow-2xs flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-purple-100 dark:bg-purple-500/20 text-purple-700 dark:text-purple-300 flex items-center justify-center font-black text-base shrink-0">
                                        🏪
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Identitas &amp; Status Auto</div>
                                        <div class="text-xs font-extrabold text-slate-900 dark:text-white truncate">
                                            {{ official_credential.outlet_name }} • {{ official_credential.partner_label }}
                                        </div>
                                    </div>
                                </div>
                                <div class="p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-purple-200/80 dark:border-purple-500/30 shadow-2xs flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300 flex items-center justify-center font-black text-base shrink-0">
                                        🛍️
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Layanan Otomatis Sesuai Level</div>
                                        <div class="text-xs font-extrabold text-slate-900 dark:text-white truncate">
                                            {{ bannerProductSummary }}
                                        </div>
                                    </div>
                                </div>
                                <div class="p-3.5 rounded-2xl bg-white dark:bg-slate-900 border border-purple-200/80 dark:border-purple-500/30 shadow-2xs flex items-center gap-3">
                                    <div class="w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-500/20 text-emerald-700 dark:text-emerald-300 flex items-center justify-center font-black text-base shrink-0">
                                        🖨️
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Kualitas Siap Percetakan</div>
                                        <div class="text-xs font-extrabold text-slate-900 dark:text-white truncate">
                                            9000 × 3000 px (Rasio 3:1 • 300×100 cm)
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Live High-Res Banner Preview Frame -->
                            <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200/90 dark:border-slate-700/80 p-3 sm:p-4 shadow-md">
                                <div v-if="renderingPromoBanner && !promoBannerPreviewUrl" class="aspect-[3/1] w-full rounded-xl bg-purple-950/90 flex flex-col items-center justify-center text-white gap-2">
                                    <svg class="w-7 h-7 animate-spin text-amber-400" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                    </svg>
                                    <span class="text-xs font-bold text-purple-200">Merender preview banner resmi beresolusi tinggi...</span>
                                </div>
                                <img
                                    v-else-if="promoBannerPreviewUrl"
                                    :src="promoBannerPreviewUrl"
                                    alt="Preview Banner Spanduk Mitra Resmi"
                                    class="w-full h-auto rounded-xl shadow-lg border border-purple-200/60 dark:border-purple-700/50"
                                />
                            </div>

                            <div class="p-3.5 rounded-2xl bg-purple-50/80 dark:bg-purple-950/40 border border-purple-200/80 dark:border-purple-500/30 text-xs text-purple-950 dark:text-purple-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <span>
                                    <strong>Tips Cetak Percetakan:</strong> Gunakan tombol <strong>Download Cetak Ultra-HD (9000×3000 px JPG)</strong> untuk cetak spanduk ukuran <strong>3×1 meter</strong>, <strong>2×0,67 meter</strong>, atau <strong>1,5×0,5 meter</strong> tanpa pecah. Logo putih bersih, nama konter, layanan resmi sesuai status akun, dan QR verifikasi sudah terpasang otomatis.
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-5 py-3.5 sm:px-6 bg-white dark:bg-slate-900 border-t border-slate-200/85 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2.5 shrink-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-if="credentialActiveTab === 'idcard'"
                                type="button"
                                @click="handleDownloadIdCard"
                                :disabled="downloadingIdCard"
                                class="px-4 py-2 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60"
                            >
                                <span>📥 {{ downloadingIdCard ? 'Memproses...' : 'Download ID Card (PNG)' }}</span>
                            </button>
                            <a
                                v-else-if="credentialActiveTab === 'letter'"
                                :href="official_credential.print_letter_url"
                                target="_blank"
                                rel="noopener"
                                class="px-4 py-2 rounded-xl text-xs font-extrabold bg-indigo-600 hover:bg-indigo-500 text-white shadow-xs transition inline-flex items-center gap-1.5"
                            >
                                <span>🖨️ Cetak / Simpan PDF (A4 Resmi)</span>
                            </a>
                            <template v-else>
                                <button
                                    type="button"
                                    @click="handleDownloadPromoBanner(2.5, 'image/jpeg')"
                                    :disabled="downloadingPromoBanner"
                                    class="px-4 py-2 rounded-xl text-xs font-extrabold bg-gradient-to-r from-purple-700 to-fuchsia-600 hover:from-purple-600 hover:to-fuchsia-500 text-white shadow-xs transition cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60"
                                >
                                    <span>🖨️ {{ downloadingPromoBanner ? 'Merender 9000×3000 px...' : 'Download Cetak Ultra-HD (9000×3000 JPG)' }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="handleDownloadPromoBanner(1.5, 'image/png')"
                                    :disabled="downloadingPromoBanner"
                                    class="px-3.5 py-2 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-500 text-white shadow-xs transition cursor-pointer inline-flex items-center gap-1.5 disabled:opacity-60"
                                >
                                    <span>📥 HD PNG (5400×1800)</span>
                                </button>
                            </template>
                            <button
                                type="button"
                                @click="copyVerifyUrl"
                                class="px-3.5 py-2 rounded-xl text-xs font-bold bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 transition cursor-pointer"
                            >
                                🔗 Salin Link Verifikasi
                            </button>
                        </div>
                        <button
                            type="button"
                            @click="showCredentialModal = false"
                            class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-200 hover:bg-slate-300 dark:bg-slate-700 dark:hover:bg-slate-600 text-slate-800 dark:text-slate-100 transition cursor-pointer"
                        >
                            Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Popup Pengumuman Resmi Kebijakan Voucher & Upgrade Level (Otomatis Setelah Login) -->
        <Teleport to="body">
            <div
                v-if="showVoucherPolicyModal && voucher_policy_notice?.enabled"
                class="fixed inset-0 z-[145] flex items-center justify-center p-3 sm:p-5 overflow-y-auto"
                role="dialog"
                aria-modal="true"
                :aria-label="voucher_policy_notice.title"
            >
                <!-- Backdrop Blur -->
                <div
                    class="fixed inset-0 bg-slate-950/70 backdrop-blur-sm transition-opacity"
                    @click="dismissVoucherPolicyForSession"
                ></div>

                <!-- Modal Container -->
                <div class="relative w-full max-w-2xl max-h-[92vh] bg-white dark:bg-slate-900 rounded-3xl shadow-2xl border border-slate-200/90 dark:border-slate-700/80 flex flex-col overflow-hidden my-auto z-10 animate-fade-in-up">
                    <!-- Luminous Top Accent Line -->
                    <div class="h-1.5 w-full bg-gradient-to-r from-amber-400 via-rose-500 to-indigo-600 shrink-0"></div>

                    <!-- Executive Modal Header -->
                    <div class="relative overflow-hidden px-5 py-4 sm:px-6 sm:py-5 bg-gradient-to-r from-slate-950 via-indigo-950 to-slate-900 text-white flex items-start justify-between gap-3 shrink-0">
                        <div class="pointer-events-none absolute -top-12 -right-12 w-40 h-40 rounded-full bg-amber-400/15 blur-2xl"></div>
                        <div class="relative flex items-start gap-3.5 min-w-0">
                            <div class="w-11 h-11 rounded-2xl bg-gradient-to-br from-rose-500 via-orange-500 to-amber-400 text-white flex items-center justify-center shadow-lg shadow-rose-500/25 ring-4 ring-white/10 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/></svg>
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap mb-1">
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wider bg-rose-500/25 text-rose-200 border border-rose-400/35">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-pulse"></span>
                                        Pengumuman Resmi
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-400/15 text-amber-200 border border-amber-400/30">
                                        Portal {{ partnerDisplayLabel }}
                                    </span>
                                </div>
                                <h2 class="text-base sm:text-lg font-extrabold tracking-tight text-white leading-snug">
                                    {{ voucher_policy_notice.title }}
                                </h2>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="dismissVoucherPolicyForSession"
                            class="relative w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-slate-300 hover:text-white flex items-center justify-center transition cursor-pointer shrink-0"
                            title="Tutup"
                        >
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Scrollable Modal Body -->
                    <div class="p-5 sm:p-6 space-y-5 overflow-y-auto flex-1 bg-slate-50/50 dark:bg-slate-900">
                        <!-- SECTION 1: Kebijakan Resmi Layanan & Garansi Voucher -->
                        <div class="rounded-2xl bg-gradient-to-br from-rose-50/90 via-rose-50/60 to-amber-50/70 dark:from-rose-950/40 dark:via-slate-800/80 dark:to-amber-950/30 border border-rose-200/85 dark:border-rose-500/30 p-4 sm:p-5 space-y-3.5 shadow-2xs">
                            <div class="space-y-2 text-xs sm:text-[13px] text-rose-950/90 dark:text-slate-200 leading-relaxed">
                                <p
                                    v-for="(para, pIdx) in voucherPolicyLeadParagraphs"
                                    :key="'m-lead-' + pIdx"
                                    :class="pIdx === 0 ? 'font-extrabold text-rose-900 dark:text-white text-[13.5px]' : ''"
                                >
                                    {{ para }}
                                </p>
                            </div>

                            <!-- 2 Visual Exception Cards -->
                            <div
                                v-if="(voucher_policy_notice.bullets || []).length > 0"
                                class="grid grid-cols-1 sm:grid-cols-2 gap-2.5"
                            >
                                <div
                                    v-for="(bullet, bIdx) in voucher_policy_notice.bullets"
                                    :key="'m-bullet-' + bIdx"
                                    class="p-3.5 rounded-2xl bg-white/95 dark:bg-slate-900/85 border border-rose-200/80 dark:border-rose-500/25 flex items-start gap-3 shadow-2xs"
                                >
                                    <div
                                        class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 mt-0.5"
                                        :class="bIdx === 0 ? 'bg-amber-100 dark:bg-amber-500/20 text-amber-700 dark:text-amber-300' : 'bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-300'"
                                    >
                                        <svg v-if="bIdx === 0" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    </div>
                                    <p class="text-[11.5px] sm:text-xs text-slate-700 dark:text-slate-200 leading-relaxed font-semibold">
                                        {{ bullet }}
                                    </p>
                                </div>
                            </div>

                            <!-- Closing Note + Copy Button -->
                            <div class="pt-2 border-t border-rose-200/70 dark:border-rose-500/20 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <p
                                    v-if="voucherPolicyClosingParagraph"
                                    class="text-[11.5px] text-rose-900/85 dark:text-slate-300 leading-relaxed"
                                >
                                    {{ voucherPolicyClosingParagraph }}
                                </p>
                                <button
                                    type="button"
                                    @click="copyVoucherPolicyNotice"
                                    class="px-3.5 py-2 rounded-xl text-[11px] font-extrabold bg-rose-100 hover:bg-rose-200/90 dark:bg-rose-500/20 dark:hover:bg-rose-500/30 text-rose-800 dark:text-rose-200 border border-rose-200/90 dark:border-rose-500/30 transition cursor-pointer inline-flex items-center justify-center gap-1.5 shrink-0"
                                >
                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                    <span>Salin Info ke Pelanggan</span>
                                </button>
                            </div>
                        </div>

                        <!-- SECTION 2: Upgrade Level untuk Keuntungan Lebih Besar (Visual Showcase) -->
                        <div
                            v-if="benefitTiers.length > 0"
                            class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-indigo-950 via-violet-950 to-slate-900 border border-indigo-400/30 p-4 sm:p-5 text-white shadow-lg"
                        >
                            <div class="pointer-events-none absolute -top-16 -right-16 w-48 h-48 rounded-full bg-amber-400/15 blur-3xl"></div>
                            <div class="pointer-events-none absolute -bottom-16 -left-16 w-44 h-44 rounded-full bg-emerald-400/15 blur-3xl"></div>

                            <div class="relative space-y-3.5">
                                <!-- For Levels 1-3: Upgrade Opportunity -->
                                <template v-if="higherBenefitTiers.length > 0">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div>
                                            <div class="flex items-center gap-2 flex-wrap mb-1">
                                                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-400 text-slate-950">
                                                    🚀 Raih Cuan Lebih Besar
                                                </span>
                                                <span class="text-[11px] font-semibold text-indigo-200">
                                                    Level Saat Ini: <strong class="text-white">{{ currentBenefitTier?.label || partnerDisplayLabel }}</strong>
                                                </span>
                                            </div>
                                            <h3 class="text-sm sm:text-base font-black text-white tracking-tight">
                                                Upgrade Level Akun Mitra Anda Sekarang!
                                            </h3>
                                        </div>
                                        <button
                                            type="button"
                                            @click="scrollToBenefitBannerFromModal"
                                            class="self-start sm:self-center px-3 py-1.5 rounded-xl text-[11px] font-bold bg-white/10 hover:bg-white/20 text-indigo-100 border border-white/15 transition cursor-pointer shrink-0"
                                        >
                                            Lihat 4 Jenjang ↓
                                        </button>
                                    </div>

                                    <!-- Higher Tier Cards -->
                                    <div
                                        class="grid grid-cols-1 gap-2.5"
                                        :class="higherBenefitTiers.length >= 2 ? 'sm:grid-cols-2' : ''"
                                    >
                                        <div
                                            v-for="tier in higherBenefitTiers"
                                            :key="'up-' + tier.type"
                                            class="p-3.5 rounded-2xl bg-white/[0.07] hover:bg-white/[0.11] border transition-all flex flex-col justify-between gap-3"
                                            :class="tier.type === 'master_biller' ? 'border-amber-400/45 sm:col-span-full' : 'border-white/15'"
                                        >
                                            <div class="space-y-2">
                                                <div class="flex items-center justify-between gap-2">
                                                    <div class="flex items-center gap-2 min-w-0">
                                                        <span
                                                            class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase tracking-wider shrink-0"
                                                            :class="tier.type === 'master_biller' ? 'bg-amber-400 text-slate-950' : 'bg-indigo-400/25 text-indigo-200'"
                                                        >
                                                            Level {{ tier.rank }}
                                                        </span>
                                                        <span class="font-black text-sm text-white truncate">{{ tier.label }}</span>
                                                    </div>
                                                    <span class="text-[11px] font-extrabold font-mono text-emerald-300 shrink-0">
                                                        Min. {{ tier.min_deposit_formatted }}
                                                    </span>
                                                </div>

                                                <div class="flex flex-wrap gap-1.5">
                                                    <span
                                                        v-for="h in (tier.highlights || []).filter(x => x.key !== 'min_deposit').slice(0, tier.type === 'master_biller' ? 5 : 3)"
                                                        :key="'tag-' + tier.type + '-' + h.key"
                                                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10.5px] font-bold bg-slate-950/45 border border-white/10 text-slate-200"
                                                    >
                                                        <span class="text-amber-300">✦</span>
                                                        <span>{{ h.title }}: <strong class="text-white">{{ h.value }}</strong></span>
                                                    </span>
                                                </div>
                                            </div>

                                            <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-white/10">
                                                <span class="text-[11px] text-slate-300 leading-snug line-clamp-1">{{ tier.tagline }}</span>
                                                <a
                                                    v-if="getUpgradeWaUrlForTier(tier)"
                                                    :href="getUpgradeWaUrlForTier(tier)"
                                                    target="_blank"
                                                    rel="noopener"
                                                    class="px-3 py-1.5 rounded-xl text-[11px] font-black transition active:scale-95 shrink-0 inline-flex items-center gap-1"
                                                    :class="tier.type === 'master_biller' ? 'bg-gradient-to-r from-amber-400 to-yellow-400 hover:from-amber-300 hover:to-yellow-300 text-slate-950 shadow-sm' : 'bg-emerald-500 hover:bg-emerald-400 text-slate-950'"
                                                >
                                                    <span>Upgrade WA</span>
                                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </template>

                                <!-- For Level 4 (Master Biller): Top Tier Appreciation Card -->
                                <template v-else>
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div class="space-y-1">
                                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-400 text-slate-950">
                                                👑 Level Tertinggi Aktif
                                            </span>
                                            <h3 class="text-sm sm:text-base font-black text-white">
                                                Anda Berada di Jenjang Puncak — {{ currentBenefitTier?.label || partnerDisplayLabel }}
                                            </h3>
                                            <p class="text-xs text-slate-300 leading-relaxed">
                                                Nikmati seluruh fasilitas puncak: Isi Saldo Lanjutan Lebih Ringan, Bonus Isi Saldo P2P, Royalti Pasif Downline, Rekrut Mitra Instan, Kit Resmi QR, Fee Loket, Margin Voucher, &amp; Bonus Affiliate.
                                            </p>
                                        </div>
                                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                                            <button
                                                type="button"
                                                @click="handleDownloadAllTiersBanner"
                                                class="px-3.5 py-2 rounded-xl text-[11px] font-black bg-amber-400 hover:bg-amber-300 text-slate-950 transition cursor-pointer inline-flex items-center gap-1.5"
                                            >
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                                                <span>Download Banner 4 Akun</span>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Clean Footer -->
                    <div class="px-5 py-3.5 sm:px-6 bg-white dark:bg-slate-900 border-t border-slate-200/85 dark:border-slate-800 flex items-center justify-end gap-2.5 shrink-0">
                        <button
                            type="button"
                            @click="dismissVoucherPolicyForSession"
                            class="px-5 py-2 rounded-xl text-xs font-extrabold bg-rose-600 hover:bg-rose-700 text-white shadow-xs transition active:scale-95 cursor-pointer"
                        >
                            Mengerti &amp; Tutup
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Modal Perpanjang Voucher -->
        <VoucherRenewModal
            :show="showRenewModal"
            :voucher="selectedRenewVoucher"
            :profiles="profiles"
            :is-reseller-portal="true"
            :current-reseller="reseller"
            @close="closeRenewModal"
        />

        <RegisterAffiliateDownlineModal
            v-if="affiliate_summary"
            :show="showAffiliateDownlineModal"
            :sponsor-name="reseller?.outlet_name || reseller?.user?.name || $page.props.auth?.user?.name || ''"
            :referral-code="affiliate_summary.referral_code || ''"
            :booking-rate="Number(affiliate_summary.booking_commission_rate || 35000)"
            :monthly-rate="Number(affiliate_summary.monthly_commission_rate || 5000)"
            :upline1-rate="Number(affiliate_summary.upline_1_rate || 2000)"
            :upline2-rate="Number(affiliate_summary.upline_2_rate || 1000)"
            @close="showAffiliateDownlineModal = false"
        />
    </ClientAreaLayout>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue';
import { Head, useForm, Link, router, usePage } from '@inertiajs/vue3';
import ClientAreaLayout from '@/Layouts/ClientAreaLayout.vue';
import { downloadAllTiersPoster } from '@/Utils/partnerBenefitPoster';
import { downloadPartnerIdCardPng, generateQrDataUrl } from '@/Utils/partnerCredentialCard';
import { downloadPartnerPromoBanner, renderPartnerPromoBanner } from '@/Utils/partnerPromoBanner';
import VoucherRenewModal from '@/Components/VoucherRenewModal.vue';
import RegisterAffiliateDownlineModal from '@/Components/RegisterAffiliateDownlineModal.vue';
import Swal from 'sweetalert2';

const page = usePage();

const props = defineProps({
    reseller: Object,
    is_master: {
        type: Boolean,
        default: false
    },
    can_sell_vouchers: {
        type: Boolean,
        default: false
    },
    can_pay_bills: {
        type: Boolean,
        default: true
    },
    vouchers_module_allowed: {
        type: Boolean,
        default: true
    },
    areas: {
        type: Array,
        default: () => []
    },
    downlines: {
        type: Array,
        default: () => []
    },
    total_downlines_balance: {
        type: Number,
        default: 0
    },
    total_override_royalty: {
        type: Number,
        default: 0
    },
    total_transfer_fee: {
        type: Number,
        default: 0
    },
    master_transfer_fee_config: {
        type: Object,
        default: () => ({ enabled: true, mode: 'percent', percent: 1, fixed: 1000, max_fee: 0, label: '1%' })
    },
    all_resellers_for_transfer: {
        type: Array,
        default: () => []
    },
    payment_channels: {
        type: Array,
        default: () => []
    },
    min_deposit: {
        type: Number,
        default: 20000
    },
    max_deposit: {
        type: Number,
        default: null
    },
    reseller_min_deposit: {
        type: Number,
        default: 20000
    },
    biller_min_deposit: {
        type: Number,
        default: 1000000
    },
    master_biller_repeat_min_deposit: {
        type: Number,
        default: 700000
    },
    master_deposit_meta: {
        type: Object,
        default: null
    },
    topup_presets: {
        type: Array,
        default: () => []
    },
    partner_type: {
        type: String,
        default: ''
    },
    partner_label: {
        type: String,
        default: ''
    },
    partner_types: {
        type: Object,
        default: () => ({})
    },
    benefit_banner: {
        type: Object,
        default: null
    },
    voucher_policy_notice: {
        type: Object,
        default: null
    },
    official_credential: {
        type: Object,
        default: null
    },
    override_fee_amount: {
        type: Number,
        default: 500
    },
    vouchers: Object,
    profiles: Array,
    income: Number,
    total_margin: Number,
    available_count: Number,
    total_unpaid_kasbon: {
        type: Number,
        default: 0
    },
    unpaid_kasbon_invoices: {
        type: Array,
        default: () => []
    },
    affiliate_summary: {
        type: Object,
        default: null
    }
});

const canSellVouchers = computed(() => {
    if (props.can_sell_vouchers !== undefined) return Boolean(props.can_sell_vouchers);
    return Boolean(page.props.auth?.user?.reseller_features?.can_sell_vouchers ?? false);
});

const canPayBills = computed(() => {
    if (props.can_pay_bills !== undefined) return Boolean(props.can_pay_bills);
    return Boolean(page.props.auth?.user?.reseller_features?.can_pay_bills ?? true);
});

const billerQuickQuery = ref('');
const goToBillerWithQuery = () => {
    if (billerQuickQuery.value && billerQuickQuery.value.trim()) {
        router.visit('/client-area/biller?search=' + encodeURIComponent(billerQuickQuery.value.trim()));
    } else {
        router.visit('/client-area/biller');
    }
};

const showKasbonModal = ref(false);
const showTopUpModal = ref(false);
const showGuideAccordion = ref(false);
const showOutletModal = ref(false);
const showAffiliateDownlineModal = ref(false);

const outletForm = useForm({
    outlet_name: props.reseller?.outlet_name || '',
});

const openOutletModal = () => {
    outletForm.outlet_name = props.reseller?.outlet_name || '';
    outletForm.clearErrors();
    showOutletModal.value = true;
};

const saveOutletName = () => {
    outletForm.post(route('client-area.update-outlet'), {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashError = respPage?.props?.flash?.error;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan Outlet',
                    text: flashError,
                });
                return;
            }
            showOutletModal.value = false;
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: respPage?.props?.flash?.success || 'Nama Konter / Outlet berhasil disimpan!',
                showConfirmButton: false,
                timer: 2500,
                timerProgressBar: true,
            });
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan Outlet',
                text: firstErr || 'Periksa kembali nama konter / outlet yang Anda masukkan.',
            });
        },
    });
};

const effectiveMinDeposit = computed(() => {
    if (props.min_deposit !== undefined && props.min_deposit !== null) {
        return Math.max(1000, Number(props.min_deposit));
    }
    return props.is_master
        ? Math.max(1000, Number(props.biller_min_deposit ?? 1000000))
        : Math.max(1000, Number(props.reseller_min_deposit ?? 20000));
});

const activePartnerType = computed(() => {
    if (props.partner_type) return props.partner_type;
    if (props.is_master) return 'master_biller';
    if (props.can_pay_bills && props.can_sell_vouchers) return 'biller_reseller';
    if (props.can_pay_bills) return 'biller';
    return 'reseller';
});

const partnerDisplayLabel = computed(() => {
    if (props.partner_label) return props.partner_label;
    const fromMap = props.partner_types?.[activePartnerType.value]?.label;
    if (fromMap) return fromMap;
    return props.is_master ? 'Master Biller' : 'Mitra Reseller';
});

// ── Auto-Synced Partner Benefits Banner ────────────────────────
const benefitTiers = computed(() => props.benefit_banner?.tiers || []);
const currentBenefitType = computed(() => props.benefit_banner?.current_type || activePartnerType.value);
const selectedBenefitType = ref(props.benefit_banner?.current_type || activePartnerType.value);
const benefitBannerCollapsed = ref(
    typeof window !== 'undefined' && window.localStorage.getItem('vizbill_partner_benefit_banner_collapsed') === '1'
);

const toggleBenefitBanner = () => {
    benefitBannerCollapsed.value = !benefitBannerCollapsed.value;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem('vizbill_partner_benefit_banner_collapsed', benefitBannerCollapsed.value ? '1' : '0');
    }
};

// ── ID Card Mitra Resmi, Surat Penunjukan & Banner Spanduk Cetak ─
const showCredentialModal = ref(false);
const credentialActiveTab = ref('idcard');
const credentialQrDataUrl = ref('');
const downloadingIdCard = ref(false);
const promoBannerPreviewUrl = ref('');
const renderingPromoBanner = ref(false);
const downloadingPromoBanner = ref(false);

const bannerProductSummary = computed(() => {
    const promo = props.official_credential?.promo_banner || {};
    const parts = [];
    if (promo.can_sell_vouchers) parts.push('Voucher WiFi Hotspot');
    if (promo.can_pay_bills) parts.push('Loket Bayar Tagihan & Buka Isolir');
    parts.push('Pasang WiFi & Daftar Jadi Sales Affiliate');
    if (promo.is_master) parts.push('Isi Saldo & Daftar Sub-Reseller');
    return parts.join(' • ');
});

const ensurePromoBannerPreview = async () => {
    if (promoBannerPreviewUrl.value || !props.official_credential || renderingPromoBanner.value) return;
    renderingPromoBanner.value = true;
    try {
        const canvas = await renderPartnerPromoBanner(props.official_credential, 0.6);
        promoBannerPreviewUrl.value = canvas.toDataURL('image/png');
    } finally {
        renderingPromoBanner.value = false;
    }
};

const switchCredentialTab = async (tab) => {
    credentialActiveTab.value = tab;
    if (tab === 'banner') {
        await ensurePromoBannerPreview();
    }
};

const credentialInitials = computed(() => {
    const raw = String(props.official_credential?.full_name || 'M').trim();
    const parts = raw.split(/\s+/).filter(Boolean);
    if (parts.length <= 1) return raw.slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
});

const credentialCardRingClass = computed(() => {
    const acc = props.official_credential?.accent || 'indigo';
    if (acc === 'amber') return 'ring-amber-500';
    if (acc === 'emerald') return 'ring-emerald-500';
    if (acc === 'sky') return 'ring-sky-500';
    return 'ring-purple-600';
});

const credentialTierPillClass = computed(() => {
    const acc = props.official_credential?.accent || 'indigo';
    if (acc === 'amber') return 'bg-gradient-to-r from-amber-700 to-amber-500 text-amber-50';
    if (acc === 'emerald') return 'bg-gradient-to-r from-emerald-600 to-teal-500 text-white';
    if (acc === 'sky') return 'bg-gradient-to-r from-sky-600 to-blue-600 text-white';
    return 'bg-gradient-to-r from-purple-700 to-indigo-600 text-white';
});

const openCredentialModal = async (tab = 'idcard') => {
    credentialActiveTab.value = tab;
    showCredentialModal.value = true;
    if (!credentialQrDataUrl.value && props.official_credential?.verify_url) {
        credentialQrDataUrl.value = await generateQrDataUrl(props.official_credential.verify_url, 220);
    }
    if (tab === 'banner') {
        await ensurePromoBannerPreview();
    }
};

const handleDownloadPromoBanner = async (scale = 2.5, format = 'image/jpeg') => {
    if (!props.official_credential || downloadingPromoBanner.value) return;
    downloadingPromoBanner.value = true;
    try {
        await downloadPartnerPromoBanner(props.official_credential, scale, format);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: scale >= 2.5
                ? 'Banner Spanduk Ultra-HD (9000×3000 px) siap cetak berhasil diunduh!'
                : 'Banner Spanduk HD PNG (5400×1800 px) berhasil diunduh!',
            showConfirmButton: false,
            timer: 3000,
        });
    } finally {
        downloadingPromoBanner.value = false;
    }
};

const handleDownloadIdCard = async () => {
    if (!props.official_credential || downloadingIdCard.value) return;
    downloadingIdCard.value = true;
    try {
        await downloadPartnerIdCardPng(props.official_credential);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'ID Card Mitra Resmi (PNG HD) berhasil diunduh!',
            showConfirmButton: false,
            timer: 2600,
        });
    } finally {
        downloadingIdCard.value = false;
    }
};

const copyVerifyUrl = () => {
    const url = props.official_credential?.verify_url || '';
    if (!url || typeof navigator === 'undefined' || !navigator.clipboard) return;
    navigator.clipboard.writeText(url).then(() => {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Link Verifikasi Resmi Mitra berhasil disalin!',
            showConfirmButton: false,
            timer: 2600,
        });
    });
};

// ── Pengumuman Resmi Kebijakan Voucher & Popup Pasca-Login ─────
const showVoucherPolicyModal = ref(false);

const getPolicyStorageSuffix = () => {
    const uid = page.props?.auth?.user?.id || props.reseller?.id || 'guest';
    return String(uid);
};

const openVoucherPolicyModal = () => {
    showVoucherPolicyModal.value = true;
};

const dismissVoucherPolicyForSession = () => {
    showVoucherPolicyModal.value = false;
    if (typeof window !== 'undefined') {
        const nonce = props.voucher_policy_notice?.login_nonce || 'session';
        window.sessionStorage.setItem(`vizbill_voucher_policy_seen_${getPolicyStorageSuffix()}`, nonce);
    }
};

const higherBenefitTiers = computed(() => {
    const curRank = currentBenefitTier.value?.rank || 1;
    return benefitTiers.value.filter((t) => Number(t.rank || 0) > curRank);
});

const getUpgradeWaUrlForTier = (tier) => {
    const wa = props.benefit_banner?.admin_wa;
    if (!wa || !tier) return '';
    const myName = props.reseller?.outlet_name || props.reseller?.customer?.name || 'Mitra';
    const curLabel = currentBenefitTier.value?.label || partnerDisplayLabel.value;
    const msg = `Halo Admin, saya ${myName} (akun saat ini: ${curLabel}) ingin mengajukan upgrade akun kemitraan ke level *${tier.label}* (minimal modal ${tier.min_deposit_formatted}) untuk mendapatkan keuntungan lebih besar. Mohon bantuannya ya, terima kasih.`;
    return `https://wa.me/${wa}?text=${encodeURIComponent(msg)}`;
};

const scrollToBenefitBannerFromModal = () => {
    dismissVoucherPolicyForSession();
    benefitBannerCollapsed.value = false;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem('vizbill_partner_benefit_banner_collapsed', '0');
        setTimeout(() => {
            const el = document.getElementById('partner-benefit-banner-section');
            if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 120);
    }
};

onMounted(() => {
    if (!props.voucher_policy_notice?.enabled || typeof window === 'undefined') return;
    const suffix = getPolicyStorageSuffix();
    const nonce = props.voucher_policy_notice?.login_nonce || 'session';

    // Cek apakah sudah ditutup di sesi login saat ini
    const seenNonce = window.sessionStorage.getItem(`vizbill_voucher_policy_seen_${suffix}`);
    if (seenNonce === nonce) {
        return;
    }

    // Otomatis tampilkan popup visual pengumuman resmi & info upgrade level setelah login
    setTimeout(() => {
        showVoucherPolicyModal.value = true;
    }, 350);
});

const voucherPolicyLeadParagraphs = computed(() => {
    const paras = props.voucher_policy_notice?.paragraphs || [];
    const hasBullets = (props.voucher_policy_notice?.bullets || []).length > 0;
    if (hasBullets && paras.length > 1) {
        return paras.slice(0, paras.length - 1);
    }
    return paras;
});

const voucherPolicyClosingParagraph = computed(() => {
    const paras = props.voucher_policy_notice?.paragraphs || [];
    const hasBullets = (props.voucher_policy_notice?.bullets || []).length > 0;
    if (hasBullets && paras.length > 1) {
        return paras[paras.length - 1];
    }
    return '';
});

const copyVoucherPolicyNotice = () => {
    const title = props.voucher_policy_notice?.title || 'Pengumuman Resmi Kebijakan Voucher';
    const body = props.voucher_policy_notice?.body || '';
    const fullText = `*${title}*\n\n${body}`;
    if (typeof navigator !== 'undefined' && navigator.clipboard) {
        navigator.clipboard.writeText(fullText).then(() => {
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Teks pengumuman resmi disalin — siap dikirim ke pelanggan!',
                showConfirmButton: false,
                timer: 2600,
            });
        });
    }
};

const currentBenefitTier = computed(() => {
    return benefitTiers.value.find((t) => t.type === currentBenefitType.value) || benefitTiers.value[0] || null;
});

const selectedBenefitTier = computed(() => {
    return benefitTiers.value.find((t) => t.type === selectedBenefitType.value) || currentBenefitTier.value;
});

const nextUpgradeTier = computed(() => {
    const curRank = currentBenefitTier.value?.rank || 1;
    return benefitTiers.value.find((t) => t.rank === curRank + 1) || null;
});

const benefitAccentBarClass = computed(() => {
    const accent = selectedBenefitTier.value?.accent || 'indigo';
    if (accent === 'emerald') return 'bg-gradient-to-r from-emerald-500 via-teal-400 to-emerald-500';
    if (accent === 'sky') return 'bg-gradient-to-r from-sky-500 via-cyan-400 to-blue-500';
    if (accent === 'amber') return 'bg-gradient-to-r from-amber-400 via-yellow-400 to-orange-500';
    return 'bg-gradient-to-r from-indigo-500 via-violet-500 to-purple-500';
});

const benefitHeaderIconClass = computed(() => {
    const accent = selectedBenefitTier.value?.accent || 'indigo';
    if (accent === 'emerald') return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-300 border-emerald-200/80 dark:border-emerald-500/30';
    if (accent === 'sky') return 'bg-sky-50 dark:bg-sky-500/15 text-sky-600 dark:text-sky-300 border-sky-200/80 dark:border-sky-500/30';
    if (accent === 'amber') return 'bg-amber-50 dark:bg-amber-500/15 text-amber-600 dark:text-amber-300 border-amber-200/80 dark:border-amber-500/30';
    return 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-600 dark:text-indigo-300 border-indigo-200/80 dark:border-indigo-500/30';
});

const benefitCardIconClass = computed(() => benefitHeaderIconClass.value);

const getBenefitTabClass = (tier) => {
    const isSelected = tier.type === selectedBenefitType.value;
    if (!isSelected) {
        return 'border-slate-200/80 dark:border-slate-700/80 bg-slate-50/60 dark:bg-slate-800/40 hover:border-slate-300 dark:hover:border-slate-600 hover:bg-white dark:hover:bg-slate-800';
    }
    if (tier.accent === 'emerald') return 'border-emerald-500 bg-emerald-50/70 dark:bg-emerald-500/15 ring-1 ring-emerald-400/40 shadow-xs';
    if (tier.accent === 'sky') return 'border-sky-500 bg-sky-50/70 dark:bg-sky-500/15 ring-1 ring-sky-400/40 shadow-xs';
    if (tier.accent === 'amber') return 'border-amber-500 bg-amber-50/75 dark:bg-amber-500/15 ring-1 ring-amber-400/40 shadow-xs';
    return 'border-indigo-500 bg-indigo-50/70 dark:bg-indigo-500/15 ring-1 ring-indigo-400/40 shadow-xs';
};

const upgradeWaUrl = computed(() => {
    const wa = props.benefit_banner?.admin_wa;
    const target = selectedBenefitTier.value;
    if (!wa || !target) return '';
    const myName = props.reseller?.outlet_name || props.reseller?.customer?.name || 'Mitra';
    const curLabel = currentBenefitTier.value?.label || partnerDisplayLabel.value;
    const msg = `Halo Admin, saya ${myName} (akun saat ini: ${curLabel}) ingin mengajukan upgrade akun kemitraan ke level *${target.label}* (minimal modal ${target.min_deposit_formatted}). Mohon bantuannya ya, terima kasih.`;
    return `https://wa.me/${wa}?text=${encodeURIComponent(msg)}`;
});

const getPosterIdentityMeta = () => {
    const partnerName = props.reseller?.outlet_name || props.reseller?.customer?.name || props.reseller?.user?.name || '';
    const referralCode = props.is_master ? (props.reseller?.referral_code || '') : '';
    const contactWa = props.reseller?.customer?.phone || props.reseller?.user?.phone || props.benefit_banner?.admin_wa || '';
    return {
        brandName: 'VIRUZS GLOBAL CONNECTION',
        promoText: props.benefit_banner?.promo_text || '',
        partnerName,
        referralCode,
        contactWa,
    };
};

const handleDownloadAllTiersBanner = () => {
    if (!benefitTiers.value || benefitTiers.value.length === 0) return;
    downloadAllTiersPoster({
        tiers: benefitTiers.value,
        ...getPosterIdentityMeta(),
    });
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: 'Banner Lengkap 4 Jenis Akun (PNG HD) berhasil diunduh!',
        showConfirmButton: false,
        timer: 2600,
    });
};

const partnerTypesList = computed(() => {
    const order = ['reseller', 'biller', 'biller_reseller', 'master_biller'];
    if (props.partner_types && Object.keys(props.partner_types).length > 0) {
        return order.map((k) => props.partner_types[k]).filter(Boolean);
    }
    return [
        { type: 'reseller', label: 'Reseller Voucher', min_deposit: Math.max(1000, Number(props.reseller_min_deposit ?? 20000)), description: 'Penjualan voucher hotspot eceran.' },
        { type: 'biller', label: 'Loket Biller', min_deposit: 200000, description: 'Loket pembayaran tagihan bulanan.' },
        { type: 'biller_reseller', label: 'Biller + Reseller', min_deposit: 300000, description: 'Loket tagihan bulanan + voucher.' },
        { type: 'master_biller', label: 'Master Biller', min_deposit: Math.max(1000, Number(props.biller_min_deposit ?? 1000000)), description: 'Distributor P2P & royalti pasif.' },
    ];
});

const topUpForm = useForm({
    amount: effectiveMinDeposit.value,
    channel: 'QRIS',
});

const effectiveMaxDeposit = computed(() => {
    if (props.max_deposit && Number(props.max_deposit) >= effectiveMinDeposit.value) {
        return Number(props.max_deposit);
    }
    return Math.max(props.is_master ? 50000000 : 10000000, effectiveMinDeposit.value * 5);
});

const isAmountBelowMin = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) < effectiveMinDeposit.value;
});

const isAmountAboveMax = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) > effectiveMaxDeposit.value;
});

const openTopUpModal = () => {
    topUpForm.clearErrors();
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        topUpForm.amount = effectiveMinDeposit.value;
    }
    const availableIds = paymentChannels.value.map((ch) => ch.id);
    if (availableIds.length > 0 && !availableIds.includes(topUpForm.channel)) {
        topUpForm.channel = availableIds[0];
    }
    showTopUpModal.value = true;
};

const presetAmounts = computed(() => {
    if (Array.isArray(props.topup_presets) && props.topup_presets.length > 0) {
        return props.topup_presets.map((n) => Number(n)).filter((n) => n >= effectiveMinDeposit.value && n <= effectiveMaxDeposit.value);
    }
    const min = effectiveMinDeposit.value;
    const max = effectiveMaxDeposit.value;
    const ladder = props.is_master
        ? [100000, 250000, 500000, 1000000, 1500000, 2000000, 3000000, 5000000, 10000000, 15000000, 25000000, 50000000]
        : [10000, 20000, 50000, 100000, 200000, 500000, 1000000, 2000000, 5000000, 10000000];
    const items = [min];
    for (const c of ladder) {
        if (c > min && c <= max && items.length < 6) items.push(c);
    }
    return items;
});

const formatPresetLabel = (amt) => {
    if (amt >= 1000000) {
        return 'Rp ' + (amt / 1000000).toLocaleString('id-ID') + ' Jt';
    }
    return 'Rp ' + (amt / 1000).toLocaleString('id-ID') + 'k';
};

// ── Master Biller / Distributor Logic ──────────────────────────
const showDownlinesPanel = ref(props.is_master && (props.downlines?.length || 0) > 0);
const showTransferModal = ref(false);
const showRegisterDownlineModal = ref(false);
const showDownlinePassword = ref(true);
const createdDownlineInfo = ref(page.props.flash?.created_downline || null);

const downlinePartnerOptions = computed(() => {
    const voucherOk = Boolean(props.vouchers_module_allowed ?? true);
    return [
        {
            value: 'reseller',
            icon: '🎫',
            title: 'Reseller Voucher',
            desc: voucherOk ? 'Cetak & jual voucher hotspot WiFi sesuai profil Master.' : 'Modul voucher tidak aktif.',
            disabled: !voucherOk,
        },
        {
            value: 'biller_reseller',
            icon: '🌟',
            title: 'Reseller + Biller',
            desc: voucherOk ? 'Paket lengkap! Jual voucher WiFi & loket bayar tagihan warga.' : 'Modul voucher tidak aktif.',
            disabled: !voucherOk,
        },
        {
            value: 'biller',
            icon: '💳',
            title: 'Loket Biller',
            desc: 'Khusus loket pembayaran tagihan internet bulanan pelanggan.',
            disabled: false,
        },
    ];
});

const defaultDownlinePartnerType = () => {
    return Boolean(props.vouchers_module_allowed ?? true) ? 'biller_reseller' : 'biller';
};

const downlineForm = useForm({
    partner_type: defaultDownlinePartnerType(),
    name: '',
    store_name: '',
    phone: '',
    area_id: '',
    email: '',
    password: '',
    address: '',
    initial_balance: 0,
});

const generateRandomDownlinePassword = () => {
    const digits = Math.floor(1000 + Math.random() * 9000);
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    const suffix = chars[Math.floor(Math.random() * chars.length)] + chars[Math.floor(Math.random() * chars.length)];
    downlineForm.password = `Mitra${digits}${suffix}`;
    showDownlinePassword.value = true;
};

const estimatedDownlineInitFee = computed(() => {
    const cfg = props.master_transfer_fee_config;
    const amt = Math.max(0, Number(downlineForm.initial_balance || 0));
    if (!cfg || !cfg.enabled || amt < 10000) return 0;
    let fee = 0;
    if (cfg.mode === 'fixed') {
        fee = Math.max(0, Number(cfg.fixed || 0));
    } else {
        const pct = Math.max(0, Math.min(50, Number(cfg.percent || 0)));
        fee = Math.round(amt * (pct / 100));
    }
    const maxCap = Math.max(0, Number(cfg.max_fee || 0));
    if (maxCap > 0) fee = Math.min(fee, maxCap);
    return Math.max(0, Math.min(fee, amt));
});

const openRegisterDownlineModal = () => {
    downlineForm.clearErrors();
    if (!downlineForm.partner_type) {
        downlineForm.partner_type = defaultDownlinePartnerType();
    }
    if (!downlineForm.password) {
        generateRandomDownlinePassword();
    }
    showRegisterDownlineModal.value = true;
};

const buildCreatedDownlineText = (info) => {
    if (!info) return '';
    const lines = [
        `Halo *${info.name}* (${info.store_name || 'Mitra Loket'}),`,
        `Selamat bergabung! Akun *${info.partner_label}* Anda di jaringan *${info.master_name}* sudah *AKTIF* dan siap digunakan.`,
        '',
        `🔐 *DETAIL AKSES LOGIN:*`,
        `• Link Login: ${info.login_url}`,
        `• Email: ${info.email}`,
        `• Password: ${info.plain_password}`,
    ];
    if (info.partner_type !== 'biller' && info.inherited_profiles_label) {
        lines.push(`• Paket Voucher: ${info.inherited_profiles_label}`);
    }
    if (Number(info.initial_balance || 0) > 0) {
        lines.push(`• Saldo Modal Awal: Rp ${Number(info.initial_balance).toLocaleString('id-ID')}`);
    }
    lines.push('', `Terima kasih & selamat bertransaksi!`, `— *${info.master_name}*`);
    return lines.join('\n');
};

const sendCreatedDownlineWhatsApp = () => {
    const info = createdDownlineInfo.value;
    if (!info) return;
    const phone = formatWaPhone(info.phone || '');
    const text = buildCreatedDownlineText(info);
    const url = phone
        ? `https://api.whatsapp.com/send?phone=${encodeURIComponent(phone)}&text=${encodeURIComponent(text)}`
        : `https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`;
    window.open(url, '_blank');
};

const copyCreatedDownlineCredentials = async () => {
    const info = createdDownlineInfo.value;
    if (!info) return;
    const text = buildCreatedDownlineText(info);
    try {
        await navigator.clipboard.writeText(text);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Detail akses login mitra berhasil disalin!',
            timer: 2200,
            showConfirmButton: false,
        });
    } catch (e) {
        Swal.fire('Detail Login Mitra', text, 'info');
    }
};

const submitRegisterDownline = () => {
    downlineForm.post(route('client-area.register-downline'), {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashError = respPage?.props?.flash?.error;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Pendaftaran Mitra Gagal',
                    text: flashError,
                });
                return;
            }
            showRegisterDownlineModal.value = false;
            showDownlinesPanel.value = true;
            const created = respPage?.props?.flash?.created_downline;
            downlineForm.reset('name', 'store_name', 'phone', 'email', 'password', 'address', 'initial_balance');
            downlineForm.partner_type = defaultDownlinePartnerType();
            if (created) {
                createdDownlineInfo.value = created;
            } else {
                Swal.fire({
                    icon: 'success',
                    title: 'Mitra Binaan Aktif!',
                    text: respPage?.props?.flash?.success || 'Akun mitra binaan berhasil didaftarkan dan langsung aktif.',
                    timer: 3200,
                    showConfirmButton: false,
                });
            }
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Periksa Data Pendaftaran',
                text: firstErr || 'Mohon periksa kembali isian formulir mitra binaan.',
            });
        },
    });
};
const transferPresetAmounts = [50000, 100000, 200000, 300000, 500000, 1000000];

const transferForm = useForm({
    target_reseller_id: '',
    amount: 100000,
    notes: '',
});

const myDownlineOptions = computed(() => {
    return (props.all_resellers_for_transfer || []).filter(r => r.is_downline);
});

const freeResellerOptions = computed(() => {
    return (props.all_resellers_for_transfer || []).filter(r => !r.is_downline);
});

const selectedTransferTarget = computed(() => {
    if (!transferForm.target_reseller_id) return null;
    return (props.all_resellers_for_transfer || []).find(r => r.id == transferForm.target_reseller_id) || null;
});

const masterTransferFeeActive = computed(() => {
    const cfg = props.master_transfer_fee_config;
    if (!cfg || !cfg.enabled) return false;
    return cfg.mode === 'fixed' ? Number(cfg.fixed || 0) > 0 : Number(cfg.percent || 0) > 0;
});

const estimatedTransferFee = computed(() => {
    const cfg = props.master_transfer_fee_config;
    const amt = Math.max(0, Number(transferForm.amount || 0));
    if (!cfg || !cfg.enabled || amt < 10000) return 0;
    let fee = 0;
    if (cfg.mode === 'fixed') {
        fee = Math.max(0, Number(cfg.fixed || 0));
    } else {
        const pct = Math.max(0, Math.min(50, Number(cfg.percent || 0)));
        fee = Math.round(amt * (pct / 100));
    }
    const maxCap = Math.max(0, Number(cfg.max_fee || 0));
    if (maxCap > 0) fee = Math.min(fee, maxCap);
    return Math.max(0, Math.min(fee, amt));
});

const openTransferModal = (targetId = '') => {
    transferForm.clearErrors();
    if (targetId) {
        transferForm.target_reseller_id = targetId;
    } else if (!transferForm.target_reseller_id && myDownlineOptions.value.length > 0) {
        transferForm.target_reseller_id = myDownlineOptions.value[0].id;
    }
    showTransferModal.value = true;
};

const submitTransferBalance = () => {
    transferForm.post(route('client-area.transfer-balance'), {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashError = respPage?.props?.flash?.error;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Transfer Gagal',
                    text: flashError,
                });
                return;
            }
            showTransferModal.value = false;
            const targetName = selectedTransferTarget.value?.name || 'Sub-Reseller';
            const sentAmt = Number(transferForm.amount || 0).toLocaleString('id-ID');
            transferForm.reset('notes');
            Swal.fire({
                icon: 'success',
                title: 'Transfer Saldo Berhasil!',
                text: respPage?.props?.flash?.success || `Saldo modal Rp ${sentAmt} berhasil dikirim ke loket ${targetName}.`,
                timer: 3800,
                showConfirmButton: false,
            });
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Transfer Gagal',
                text: errors.target_reseller_id || errors.amount || errors.error || 'Gagal memproses transfer saldo.',
            });
        }
    });
};

const getRegistrationUrl = () => {
    const code = props.reseller?.referral_code || '';
    const origin = typeof window !== 'undefined' ? window.location.origin : '';
    return code ? `${origin}/register-reseller?ref=${encodeURIComponent(code)}` : `${origin}/register-reseller`;
};

const copyReferralCode = async () => {
    const code = props.reseller?.referral_code || '';
    if (!code) return;
    try {
        await navigator.clipboard.writeText(code);
        Swal.fire({
            icon: 'success',
            title: 'Kode Tersalin!',
            text: `Kode referral ${code} berhasil disalin.`,
            timer: 1600,
            showConfirmButton: false,
        });
    } catch (e) {
        Swal.fire('Kode Referral Anda', code, 'info');
    }
};

const copyAffiliateCode = async () => {
    const code = props.affiliate_summary?.referral_code || '';
    if (!code) return;
    try {
        await navigator.clipboard.writeText(code);
        Swal.fire({
            icon: 'success',
            title: 'Kode Affiliate Tersalin!',
            text: `Kode referral affiliate ${code} berhasil disalin.`,
            timer: 1600,
            showConfirmButton: false,
        });
    } catch (e) {
        Swal.fire('Kode Referral Affiliate', code, 'info');
    }
};

const copyRegistrationLink = async () => {
    const url = getRegistrationUrl();
    try {
        await navigator.clipboard.writeText(url);
        Swal.fire({
            icon: 'success',
            title: 'Link Pendaftaran Tersalin!',
            text: 'Kirimkan link ini ke calon pemilik konter/warung binaan Anda.',
            timer: 2000,
            showConfirmButton: false,
        });
    } catch (e) {
        Swal.fire('Link Pendaftaran Loket', url, 'info');
    }
};

const shareReferralWhatsApp = () => {
    const code = props.reseller?.referral_code || '-';
    const url = getRegistrationUrl();
    const masterName = props.reseller?.outlet_name || props.reseller?.customer?.name || props.reseller?.user?.name || page.props.auth?.user?.name || 'Master Biller';
    const text = `Halo! Mari bergabung menjadi *Mitra Loket Pembayaran WiFi & Reseller Voucher* binaan *${masterName}*.\n\n✅ Daftar gratis 100% bebas iuran\n✅ Dapatkan komisi setiap bayar tagihan warga & jual voucher WiFi\n✅ Top-up modal mudah bisa langsung lewat kami\n\n🔑 *Kode Sponsor Master:* ${code}\n📝 *Daftar langsung di sini:*\n${url}`;
    window.open(`https://api.whatsapp.com/send?text=${encodeURIComponent(text)}`, '_blank');
};

const defaultPaymentChannels = [
    { id: 'QRIS', name: 'QRIS', desc: 'GoPay, OVO, Dana, ShopeePay, BCA/BRI/Mandiri QR' },
    { id: 'BCAVA', name: 'BCA Virtual Account', desc: 'Transfer Otomatis Bank BCA' },
    { id: 'BRIVA', name: 'BRI Virtual Account', desc: 'Transfer Otomatis Bank BRI' },
    { id: 'BNIVA', name: 'BNI Virtual Account', desc: 'Transfer Otomatis Bank BNI' },
    { id: 'MANDIRIVA', name: 'Mandiri Virtual Account', desc: 'Transfer Otomatis Bank Mandiri' },
];

const paymentChannels = computed(() => {
    return (props.payment_channels && props.payment_channels.length > 0)
        ? props.payment_channels
        : defaultPaymentChannels;
});

if (paymentChannels.value.length > 0 && !paymentChannels.value.some(c => c.id === topUpForm.channel)) {
    topUpForm.channel = paymentChannels.value[0].id;
}

const submitTopUp = () => {
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Nominal Ditolak',
            html: `<div class="text-sm">Nominal pengisian saldo Anda <b>Rp ${(Number(topUpForm.amount) || 0).toLocaleString('id-ID')}</b> berada di bawah batas minimum.<br><br>Batas minimum pengisian saldo modal untuk <b>${partnerDisplayLabel.value}</b> adalah <b>Rp ${effectiveMinDeposit.value.toLocaleString('id-ID')}</b>.</div>`,
            confirmButtonText: `Pasang Rp ${effectiveMinDeposit.value.toLocaleString('id-ID')}`,
            showCancelButton: true,
            cancelButtonText: 'Batal',
            confirmButtonColor: '#2563eb',
        }).then((res) => {
            if (res.isConfirmed) {
                topUpForm.amount = effectiveMinDeposit.value;
            }
        });
        return;
    }

    if (Number(topUpForm.amount) > effectiveMaxDeposit.value) {
        Swal.fire({
            icon: 'error',
            title: 'Nominal Melebihi Batas',
            text: `Nominal pengisian saldo maksimal adalah Rp ${effectiveMaxDeposit.value.toLocaleString('id-ID')}.`,
        });
        return;
    }

    topUpForm.post(route('client-area.top-up-balance'), {
        preserveScroll: true,
        onSuccess: (respPage) => {
            const flashError = respPage?.props?.flash?.error;
            if (flashError) {
                Swal.fire({
                    icon: 'error',
                    title: 'Top Up Gagal',
                    text: flashError,
                });
            }
        },
        onError: (errors) => {
            const firstErr = Object.values(errors || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: errors.amount || errors.channel || errors.error || firstErr || 'Terjadi kesalahan saat memproses top up.',
            });
        }
    });
};

const activeGeneratorTab = ref('single');
const showGenerateModal = ref(false);
const showSinglePassword = ref(false);

const sellableProfiles = computed(() => {
    return (props.profiles || []).filter(p => (
        !p.is_customer_free
        && Number(p.price || 0) > 0
        && p.duration !== 'Mengikuti Pelanggan'
        && p.name !== 'Hotspot Gratis Pelanggan'
    ));
});

const singleForm = useForm({
    mode: 'single',
    voucher_profile_id: sellableProfiles.value[0]?.id || '',
    login_type: 'username_only',
    username: '',
    password: '',
    buyer_name: '',
    buyer_phone: '',
    cost_type: 'paid',
});

const bulkForm = useForm({
    mode: 'bulk',
    voucher_profile_id: sellableProfiles.value[0]?.id || '',
    amount: 10,
    length: 6,
    prefix: '',
    type: 'vc',
    combination: 'alphanumeric',
    cost_type: 'paid',
});

const selectedSingleProfile = computed(() => {
    if (!singleForm.voucher_profile_id) return null;
    return props.profiles?.find(p => p.id === singleForm.voucher_profile_id) || null;
});

const selectedBulkProfile = computed(() => {
    if (!bulkForm.voucher_profile_id) return null;
    return props.profiles?.find(p => p.id === bulkForm.voucher_profile_id) || null;
});

const getProfileResellerCost = (profile) => {
    if (!profile) return 0;
    const price = Number(profile.price || 0);
    const fee = Number(profile.fee_reseller || 0);
    return Math.max(0, price - fee);
};

const getTotalBulkCost = computed(() => {
    if (!selectedBulkProfile.value) return 0;
    return getProfileResellerCost(selectedBulkProfile.value) * Number(bulkForm.amount || 0);
});

const getTotalBulkProfit = computed(() => {
    if (!selectedBulkProfile.value) return 0;
    return Number(selectedBulkProfile.value.fee_reseller || 0) * Number(bulkForm.amount || 0);
});

const generateRandomUsername = () => {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let res = 'VC';
    for (let i = 0; i < 5; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    singleForm.username = res;
    if (singleForm.login_type === 'username_only') {
        singleForm.password = res;
    }
};

const generateRandomPassword = () => {
    const chars = 'abcdefghjkmnpqrstuvwxyz23456789';
    let res = '';
    for (let i = 0; i < 6; i++) {
        res += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    singleForm.password = res;
};

// Auto generate username if empty
if (!singleForm.username) {
    generateRandomUsername();
}

const openGenerateModal = () => {
    if (!singleForm.username) {
        generateRandomUsername();
    }
    showGenerateModal.value = true;
};

const closeGenerateModal = () => {
    showGenerateModal.value = false;
};

const submitSingleForm = () => {
    singleForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showGenerateModal.value = false;
            const createdCode = singleForm.username;
            singleForm.reset('buyer_name', 'buyer_phone');
            generateRandomUsername();
            if (singleForm.login_type === 'username_password') {
                generateRandomPassword();
            }
            Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: `Voucher ${createdCode} berhasil dibuat.`,
                timer: 2500,
                showConfirmButton: false
            });
        },
        onError: (errs) => {
            const firstErr = Object.values(errs || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: errs.voucher_profile_id || errs.reseller_id || errs.username || errs.password || errs.buyer_name || errs.buyer_phone || errs.error || firstErr || 'Terjadi kesalahan saat membuat voucher.',
            });
        }
    });
};

const submitBulkForm = () => {
    bulkForm.post(route('vouchers.store'), {
        preserveScroll: true,
        onSuccess: () => {
            showGenerateModal.value = false;
            Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: `${bulkForm.amount} Voucher berhasil digenerate.`,
                timer: 2500,
                showConfirmButton: false
            });
        },
        onError: (errs) => {
            const firstErr = Object.values(errs || {}).flat()[0];
            Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: errs.voucher_profile_id || errs.reseller_id || errs.amount || errs.length || errs.prefix || errs.type || errs.combination || errs.error || firstErr || 'Terjadi kesalahan saat generate massal.',
            });
        }
    });
};

const selectedVouchers = ref([]);

const isAllSelected = computed(() => {
    const list = props.vouchers?.data || [];
    return list.length > 0 && selectedVouchers.value.length === list.length;
});

const toggleSelectAll = (e) => {
    if (e.target.checked) {
        selectedVouchers.value = (props.vouchers?.data || []).map(v => v.id);
    } else {
        selectedVouchers.value = [];
    }
};

const printSelected = () => {
    let idsToPrint = [];
    const list = props.vouchers?.data || [];
    if (selectedVouchers.value.length > 0) {
        idsToPrint = selectedVouchers.value;
    } else if (list.length > 0) {
        idsToPrint = list.map(v => v.id);
    } else {
        Swal.fire('Info', 'Belum ada voucher untuk dicetak.', 'info');
        return;
    }

    const queryParams = new URLSearchParams();
    idsToPrint.forEach(id => {
        queryParams.append('ids[]', id);
    });

    const url = '/vouchers/print?' + queryParams.toString();
    window.open(url, '_blank');
};

// WhatsApp & Buyer Modal Logic
const showBuyerModal = ref(false);
const selectedVoucherForBuyer = ref(null);

const buyerForm = useForm({
    buyer_name: '',
    buyer_phone: '',
});

const openBuyerModal = (voucher) => {
    selectedVoucherForBuyer.value = voucher;
    buyerForm.buyer_name = voucher.buyer_name || '';
    buyerForm.buyer_phone = voucher.buyer_phone || '';
    showBuyerModal.value = true;
};

const closeBuyerModal = () => {
    showBuyerModal.value = false;
    selectedVoucherForBuyer.value = null;
};

const formatWaPhone = (phone) => {
    if (!phone) return '';
    let cleaned = phone.toString().replace(/\D/g, '');
    if (cleaned.startsWith('0')) {
        cleaned = '62' + cleaned.substring(1);
    } else if (cleaned.startsWith('8')) {
        cleaned = '62' + cleaned;
    }
    return cleaned;
};

const previewWaMessage = computed(() => {
    const v = selectedVoucherForBuyer.value;
    if (!v) return '';
    const buyerName = buyerForm.buyer_name ? buyerForm.buyer_name.trim() : 'Kak';
    const profileName = v.profile?.name || 'Paket Hotspot';
    const duration = v.profile?.duration ? ` (${v.profile.duration})` : '';
    const price = Number(v.sell_price ?? v.profile?.price ?? 0).toLocaleString('id-ID');

    let credText = '';
    if (v.password && v.password !== v.username && v.password !== v.code) {
        credText = `🔑 *Username:* ${v.username}\n🔒 *Password:* ${v.password}`;
    } else {
        credText = `🔑 *Kode Voucher:* ${v.code}\n_(Username dan Password sama)_`;
    }

    return `Halo Kak *${buyerName}*,\nBerikut detail voucher internet WiFi Anda:\n\n📶 *Paket:* ${profileName}${duration}\n💰 *Harga:* Rp ${price}\n\n${credText}\n\n🌐 *Cara Login:*\n1. Hubungkan HP/Laptop ke sinyal WiFi Hotspot\n2. Buka browser (Chrome/Safari)\n3. Masukkan Username & Password di atas lalu klik Login\n\n⚠️ *Penting:* Simpan pesan WhatsApp ini agar kode voucher tidak hilang jika perangkat Anda terputus.\n\nTerima kasih! 🙏`;
});

const copyWaMessage = async () => {
    try {
        await navigator.clipboard.writeText(previewWaMessage.value);
        Swal.fire({
            icon: 'success',
            title: 'Tersalin!',
            text: 'Teks pesan voucher berhasil disalin ke clipboard.',
            timer: 1500,
            showConfirmButton: false
        });
    } catch (e) {
        Swal.fire('Info', 'Silakan salin teks pesan secara manual.', 'info');
    }
};

const saveBuyerOnly = () => {
    if (!selectedVoucherForBuyer.value) return;
    buyerForm.post(route('vouchers.assign-buyer', selectedVoucherForBuyer.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeBuyerModal();
            Swal.fire({
                icon: 'success',
                title: 'Tersimpan',
                text: 'Data nama pembeli voucher berhasil diperbarui.',
                timer: 1500,
                showConfirmButton: false
            });
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Menyimpan',
                text: Object.values(errors || {})[0] || 'Gagal menyimpan data pembeli voucher.',
            });
        }
    });
};

const sendViaWhatsApp = () => {
    if (!selectedVoucherForBuyer.value) return;
    if (!String(buyerForm.buyer_name || '').trim()) {
        buyerForm.setError('buyer_name', 'Nama pembeli wajib diisi.');
        return;
    }
    const v = selectedVoucherForBuyer.value;
    const cleanPhone = formatWaPhone(buyerForm.buyer_phone);
    const message = previewWaMessage.value;
    const waUrl = cleanPhone 
        ? `https://api.whatsapp.com/send?phone=${cleanPhone}&text=${encodeURIComponent(message)}`
        : `https://api.whatsapp.com/send?text=${encodeURIComponent(message)}`;

    // Save buyer name & phone first, then open WhatsApp in new tab
    buyerForm.post(route('vouchers.assign-buyer', v.id), {
        preserveScroll: true,
        onSuccess: () => {
            closeBuyerModal();
            window.open(waUrl, '_blank');
        },
        onError: (errors) => {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Mengirim',
                text: Object.values(errors || {})[0] || 'Gagal menyimpan data pembeli sebelum mengirim WhatsApp.',
            });
        }
    });
};

// Video Tutorial Modal
const showTutorialModal = ref(false);
const tutorialVideoRef = ref(null);
const tutorialVideoUrl = '/tutorials/tutorial-generate-voucher-reseller-vizbill.mp4?v=5';
const tutorialDownloadUrl = '/client-area/tutorial-voucher/download';
const tutorialChapters = [
    { stamp: '00:18', time: 18.28, label: '1. Login & Navigasi' },
    { stamp: '00:45', time: 45.35, label: '2. Saldo & Konter' },
    { stamp: '01:15', time: 75.51, label: '3. Keuangan & Kasbon' },
    { stamp: '01:39', time: 99.42, label: '4. Loket Bayar & Fee' },
    { stamp: '02:04', time: 124.09, label: '5. Master Biller' },
    { stamp: '02:28', time: 148.68, label: '6. Generate Voucher' },
    { stamp: '02:57', time: 177.78, label: '7. Cetak, WA & Kick' },
    { stamp: '03:22', time: 202.66, label: '8. Katalog & Live' },
    { stamp: '03:49', time: 229.13, label: '9. Affiliate & Tim Multi-Tier' },
    { stamp: '04:43', time: 283.07, label: '10. 4 Sumber Cuan' },
];

const openTutorialModal = () => {
    showTutorialModal.value = true;
};

const closeTutorialModal = () => {
    if (tutorialVideoRef.value) {
        tutorialVideoRef.value.pause();
    }
    showTutorialModal.value = false;
};

const seekTutorial = (seconds) => {
    const vid = tutorialVideoRef.value;
    if (!vid) return;
    vid.currentTime = seconds;
    vid.play().catch(() => {});
};

// Kick Voucher Session (untuk voucher yang nyangkut di perangkat lain)
const kickingVoucherId = ref(null);

// Perpanjang Voucher Modal (untuk kode tetap sama setelah expired)
const showRenewModal = ref(false);
const selectedRenewVoucher = ref(null);
const openRenewModal = (voucher) => {
    selectedRenewVoucher.value = voucher;
    showRenewModal.value = true;
};
const closeRenewModal = () => {
    showRenewModal.value = false;
    selectedRenewVoucher.value = null;
};
const kickVoucher = (voucher) => {
    Swal.fire({
        title: 'Kick Sesi Voucher?',
        text: `Putus paksa koneksi aktif & bersihkan sesi nyangkut untuk voucher ${voucher.code} agar bisa login ulang di perangkat baru?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        confirmButtonText: 'Ya, Kick Sekarang!',
        cancelButtonText: 'Batal',
    }).then((res) => {
        if (!res.isConfirmed) return;
        kickingVoucherId.value = voucher.id;
        router.post(`/vouchers/${voucher.id}/kick`, {}, {
            preserveScroll: true,
            onFinish: () => { kickingVoucherId.value = null; },
            onSuccess: (pageRes) => {
                const flash = pageRes.props?.flash;
                if (flash?.error) {
                    Swal.fire('Gagal', flash.error, 'error');
                } else if (flash?.info) {
                    Swal.fire('Informasi', flash.info, 'info');
                } else {
                    Swal.fire('Berhasil di-Kick', flash?.success || `Sesi voucher ${voucher.code} berhasil diputuskan.`, 'success');
                }
            },
        });
    });
};
</script>

<style scoped>
@media print {
    * {
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    nav, form, button, .no-print {
        display: none !important;
    }
    .shadow-sm, .shadow-2xl, .shadow-\[0_8px_30px_rgb\(0\,0\,0\,0\.04\)\] {
        box-shadow: none !important;
        border: none !important;
    }
    .overflow-x-auto {
        overflow: visible !important;
    }
    main {
        padding: 0 !important;
        margin: 0 !important;
    }
}
</style>
