<template>
    <Head title="Tagihan & Kasbon Reseller" />

    <ClientAreaLayout>
        <div class="w-full min-w-0 space-y-5 sm:space-y-6 pb-10">
            <!-- Executive Finance Header -->
            <div class="relative overflow-hidden rounded-2xl bg-white dark:bg-slate-900/85 border border-slate-200/80 dark:border-slate-700/70 px-5 py-4 sm:px-6 sm:py-5 shadow-xs">
                <div class="absolute inset-x-0 top-0 h-[2px] bg-gradient-to-r from-sky-500 via-indigo-500 to-violet-500 opacity-85"></div>
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2 mb-2">
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-sky-500/15 text-sky-700 dark:text-sky-300 border border-sky-200/70 dark:border-sky-500/30 shrink-0">
                                <span class="w-1.5 h-1.5 rounded-full bg-sky-500 animate-pulse"></span>
                                Keuangan &amp; Dompet Mitra
                            </span>
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-500/30 truncate">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10l1.5-5h15L21 10m-18 0h18M5 14v5a1 1 0 001 1h12a1 1 0 001-1v-5"/></svg>
                                {{ reseller.outlet_name || reseller.customer?.name || $page.props.auth?.user?.name || 'Mitra Reseller' }}
                            </span>
                        </div>
                        <h1 class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight leading-snug">
                            Tagihan Kasbon, Top Up &amp; Mutasi Saldo
                        </h1>
                        <p class="text-xs sm:text-[13px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Pantau rincian faktur top up/kasbon serta buku mutasi saldo &amp; royalti dompet mitra Anda secara transparan.
                        </p>
                    </div>

                    <div class="flex items-center gap-2 shrink-0">
                        <Link href="/client-area/dashboard" class="w-full sm:w-auto justify-center px-4 py-2.5 bg-slate-50 hover:bg-slate-100 dark:bg-slate-800/80 dark:hover:bg-slate-800 border border-slate-200/80 dark:border-slate-700 text-slate-700 dark:text-slate-200 rounded-xl text-xs font-bold transition shadow-2xs inline-flex items-center gap-1.5 whitespace-nowrap">
                            <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                            <span>Kembali ke Dashboard</span>
                        </Link>
                    </div>
                </div>
            </div>

            <!-- 3 Executive Fintech KPI Cards -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 sm:gap-5">
                <!-- 1. Total Kasbon Belum Lunas -->
                <div :class="total_unpaid_kasbon > 0 ? 'bg-rose-50/40 dark:bg-rose-950/25 border-rose-200/80 dark:border-rose-500/40' : 'bg-white dark:bg-slate-900/90 border-slate-200/80 dark:border-slate-700/70'" class="relative overflow-hidden rounded-2xl border p-5 min-w-0 shadow-xs hover:shadow-md transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r" :class="total_unpaid_kasbon > 0 ? 'from-rose-500 via-red-500 to-amber-500' : 'from-emerald-500 via-teal-400 to-cyan-400'"></div>
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider truncate" :class="total_unpaid_kasbon > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400'">Hutang Kasbon Saldo</span>
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center border shrink-0 group-hover:scale-105 transition-transform" :class="total_unpaid_kasbon > 0 ? 'bg-rose-100 dark:bg-rose-500/20 text-rose-600 dark:text-rose-400 border-rose-200 dark:border-rose-500/30' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 border-emerald-100 dark:border-emerald-500/25'">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-baseline gap-1 min-w-0">
                            <span class="text-xs font-bold" :class="total_unpaid_kasbon > 0 ? 'text-rose-400' : 'text-slate-400'">Rp</span>
                            <span class="text-xl sm:text-2xl font-extrabold tracking-tight tabular-nums break-words leading-tight" :class="total_unpaid_kasbon > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'">{{ Number(total_unpaid_kasbon || 0).toLocaleString('id-ID') }}</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5" :class="total_unpaid_kasbon > 0 ? 'text-rose-600 dark:text-rose-400 font-semibold' : 'text-slate-500 dark:text-slate-400'">
                        <span class="w-1.5 h-1.5 rounded-full shrink-0" :class="total_unpaid_kasbon > 0 ? 'bg-rose-500 animate-pulse' : 'bg-emerald-500'"></span>
                        <span>{{ total_unpaid_kasbon > 0 ? 'Wajib disetor / dilunasi' : 'Tidak ada tunggakan kasbon' }}</span>
                    </p>
                </div>

                <!-- 2. Sisa Saldo Modal Aktif -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 min-w-0 shadow-xs hover:shadow-md hover:border-blue-300 dark:hover:border-blue-500/50 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-sky-400"></div>
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">Sisa Saldo Dompet</span>
                            <div class="w-10 h-10 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-400 flex items-center justify-center border border-blue-100 dark:border-blue-500/25 shrink-0 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
                            <div class="flex items-baseline gap-1 min-w-0">
                                <span class="text-xs font-bold text-slate-400">Rp</span>
                                <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums break-words leading-tight">{{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                            </div>
                            <button @click="openTopUpModal()" class="px-2.5 py-1.5 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-[11px] font-bold shadow-xs transition active:scale-95 cursor-pointer flex items-center gap-1 whitespace-nowrap shrink-0">
                                <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                                Isi Saldo
                            </button>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-blue-500 shrink-0"></span>
                        <span>Saldo modal aktif loket &amp; voucher</span>
                    </p>
                </div>

                <!-- 3. Total Mutasi & Faktur / Royalti -->
                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-5 min-w-0 shadow-xs hover:shadow-md hover:border-violet-300 dark:hover:border-violet-500/50 transition-all group flex flex-col justify-between">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-violet-500 via-purple-500 to-amber-400"></div>
                    <div>
                        <div class="flex items-center justify-between gap-2 mb-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">{{ is_master ? 'Total Royalti & Fee Master' : 'Total Aktivitas Mutasi' }}</span>
                            <div class="w-10 h-10 rounded-xl bg-violet-50 dark:bg-violet-500/15 text-violet-600 dark:text-violet-400 flex items-center justify-center border border-violet-100 dark:border-violet-500/25 shrink-0 group-hover:scale-105 transition-transform">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                            </div>
                        </div>
                        <div v-if="is_master" class="flex flex-wrap items-baseline gap-1 min-w-0">
                            <span class="text-xs font-bold text-slate-400">Rp</span>
                            <span class="text-xl sm:text-2xl font-extrabold text-emerald-600 dark:text-emerald-400 tracking-tight tabular-nums">{{ Number(tx_summary?.total_master_bonus ?? ((tx_summary?.total_royalty || total_override_royalty || 0) + (tx_summary?.total_transfer_fee || total_transfer_fee || 0))).toLocaleString('id-ID') }}</span>
                        </div>
                        <div v-else class="flex items-baseline gap-2">
                            <span class="text-xl sm:text-2xl font-extrabold text-slate-900 dark:text-white tracking-tight tabular-nums">{{ tx_summary?.total_count || 0 }}</span>
                            <span class="text-[11px] font-bold text-violet-700 dark:text-violet-300 bg-violet-50 dark:bg-violet-500/15 px-2 py-0.5 rounded-md border border-violet-200/70 dark:border-violet-500/30">Mutasi</span>
                        </div>
                    </div>
                    <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-3 pt-2.5 border-t border-slate-100 dark:border-slate-800 flex items-center gap-1.5">
                        <span class="w-1.5 h-1.5 rounded-full bg-violet-500 shrink-0"></span>
                        <span v-if="is_master">Royalti: Rp {{ Number(tx_summary?.total_royalty || total_override_royalty || 0).toLocaleString('id-ID') }} • Fee Isi Saldo: Rp {{ Number(tx_summary?.total_transfer_fee || total_transfer_fee || 0).toLocaleString('id-ID') }}</span>
                        <span v-else>{{ invoices.total || invoices.data.length }} faktur • {{ tx_summary?.total_count || 0 }} catatan mutasi</span>
                    </p>
                </div>
            </div>

            <!-- Main Section Switcher: Segmented Pill Bar -->
            <div class="inline-flex flex-wrap items-center gap-1.5 p-1.5 rounded-2xl bg-slate-100/90 dark:bg-slate-900/90 border border-slate-200/80 dark:border-slate-700/70 shadow-inner">
                <button
                    type="button"
                    @click="switchMainTab('mutations')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'mutations' ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white shadow-xs ring-1 ring-slate-200/80 dark:ring-indigo-400/40' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-white/60 dark:hover:bg-slate-800/70'"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                    <span>Mutasi Saldo &amp; Royalti</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-extrabold tabular-nums" :class="activeTab === 'mutations' ? 'bg-indigo-50 dark:bg-white/20 text-indigo-700 dark:text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">
                        {{ tx_summary?.total_count || 0 }}
                    </span>
                </button>
                <button
                    type="button"
                    @click="switchMainTab('invoices')"
                    class="px-4 py-2 rounded-xl text-xs font-bold transition-all cursor-pointer flex items-center gap-2"
                    :class="activeTab === 'invoices' ? 'bg-white dark:bg-indigo-600 text-indigo-700 dark:text-white shadow-xs ring-1 ring-slate-200/80 dark:ring-indigo-400/40' : 'text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white hover:bg-white/60 dark:hover:bg-slate-800/70'"
                >
                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Faktur Top Up &amp; Kasbon</span>
                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-extrabold tabular-nums" :class="activeTab === 'invoices' ? 'bg-indigo-50 dark:bg-white/20 text-indigo-700 dark:text-white' : 'bg-slate-200/80 dark:bg-slate-800 text-slate-600 dark:text-slate-300'">
                        {{ invoices.total || invoices.data.length }}
                    </span>
                </button>
            </div>

            <!-- TAB 1: RIWAYAT MUTASI SALDO & ROYALTI -->
            <template v-if="activeTab === 'mutations'">
                <div class="bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-3.5 sm:p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button type="button" @click="filterTxType('')" class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer" :class="!filters?.tx_type ? 'bg-indigo-600 text-white shadow-xs' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'">Semua Mutasi</button>
                        <button type="button" @click="filterTxType('credit')" class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer" :class="filters?.tx_type === 'credit' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 border border-emerald-200/70 dark:border-emerald-500/30'">+ Saldo Masuk</button>
                        <button type="button" @click="filterTxType('debit')" class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer" :class="filters?.tx_type === 'debit' ? 'bg-rose-600 text-white shadow-xs' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 hover:bg-rose-100 border border-rose-200/70 dark:border-rose-500/30'">- Saldo Keluar</button>
                        <button v-if="is_master" type="button" @click="filterTxType('royalty')" class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer inline-flex items-center gap-1" :class="filters?.tx_type === 'royalty' ? 'bg-amber-400 text-slate-950 shadow-xs' : 'bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 hover:bg-amber-100 border border-amber-200/70 dark:border-amber-500/30'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Royalti &amp; Fee</span>
                        </button>
                        <button type="button" @click="filterTxType('transfer')" class="px-3 py-1.5 rounded-xl text-xs font-bold transition cursor-pointer inline-flex items-center gap-1" :class="filters?.tx_type === 'transfer' ? 'bg-indigo-600 text-white shadow-xs' : 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-100 border border-indigo-200/70 dark:border-indigo-500/30'">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                            <span>Transfer P2P</span>
                        </button>
                    </div>
                    <div class="flex items-center gap-3 text-xs tabular-nums">
                        <span class="text-slate-500 dark:text-slate-400">Masuk: <strong class="text-emerald-600 dark:text-emerald-400 font-mono">+Rp {{ Number(tx_summary?.total_credit || 0).toLocaleString('id-ID') }}</strong></span>
                        <span class="text-slate-300 dark:text-slate-700">|</span>
                        <span class="text-slate-500 dark:text-slate-400">Keluar: <strong class="text-rose-600 dark:text-rose-400 font-mono">-Rp {{ Number(tx_summary?.total_debit || 0).toLocaleString('id-ID') }}</strong></span>
                    </div>
                </div>

                <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-700/70 flex flex-col min-w-0">
                    <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-indigo-500 via-sky-500 to-emerald-400"></div>
                    <div class="overflow-x-auto w-full overscroll-x-contain flex-1">
                        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-left text-sm">
                            <thead class="bg-slate-50/80 dark:bg-slate-800/60">
                                <tr>
                                    <th class="px-5 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Waktu &amp; Referensi</th>
                                    <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jenis</th>
                                    <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Keterangan Transaksi</th>
                                    <th class="px-5 py-3.5 text-right text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Nominal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900 text-xs">
                                <tr v-for="tx in (transactions?.data || [])" :key="tx.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors">
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <div class="font-mono font-bold text-slate-900 dark:text-white">{{ tx.reference_id || ('TRX-' + tx.id) }}</div>
                                        <div class="text-[11px] text-slate-400 mt-0.5">{{ tx.created_at ? new Date(tx.created_at).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-' }}</div>
                                    </td>
                                    <td class="px-4 py-3.5 whitespace-nowrap">
                                        <span v-if="(tx.reference_id || '').startsWith('OVR-')" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-200/80 dark:border-amber-500/30">Royalti</span>
                                        <span v-else-if="(tx.reference_id || '').startsWith('TRF-FEE-')" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">🎁 Fee Isi Saldo</span>
                                        <span v-else-if="(tx.reference_id || '').startsWith('TRF-')" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200/80 dark:border-indigo-500/30">Transfer P2P</span>
                                        <span v-else-if="tx.type === 'credit'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-500/30">+ Kredit</span>
                                        <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[11px] font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-500/30">- Debit</span>
                                    </td>
                                    <td class="px-4 py-3.5 text-slate-700 dark:text-slate-300 leading-relaxed max-w-md">
                                        {{ tx.description }}
                                    </td>
                                    <td class="px-5 py-3.5 whitespace-nowrap text-right font-mono text-sm font-extrabold tabular-nums" :class="tx.type === 'credit' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400'">
                                        {{ tx.type === 'credit' ? '+' : '-' }}Rp {{ Number(tx.amount || 0).toLocaleString('id-ID') }}
                                    </td>
                                </tr>
                                <tr v-if="!transactions?.data || transactions.data.length === 0">
                                    <td colspan="4" class="px-6 py-12 text-center text-slate-400">
                                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Belum ada catatan mutasi saldo</p>
                                        <p class="text-xs text-slate-400 mt-0.5">Semua transaksi isi saldo, transfer P2P, pemotongan loket/voucher, dan royalti override akan tampil otomatis di sini.</p>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="transactions?.links && transactions.links.length > 3" class="px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex flex-wrap gap-1.5 justify-center sm:justify-start">
                            <template v-for="(link, p) in transactions.links" :key="p">
                                <div v-if="link.url === null" class="px-3 py-1.5 text-xs font-medium text-slate-300 dark:text-slate-600 border border-slate-100 dark:border-slate-800 rounded-lg bg-slate-50 dark:bg-slate-800/50" v-html="link.label" />
                                <Link v-else :href="link.url" class="px-3 py-1.5 text-xs font-semibold border rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-500/20 focus:border-indigo-500 focus:text-indigo-600 transition-colors shadow-2xs" :class="{ 'bg-indigo-600 border-indigo-600 text-white hover:bg-indigo-700': link.active, 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800/80': !link.active }" v-html="link.label" />
                            </template>
                        </div>
                    </div>
                </div>
            </template>

            <!-- TAB 2: FAKTUR TOP UP & KASBON -->
            <template v-if="activeTab === 'invoices'">
            <!-- Filter Tabs Bar -->
            <div class="bg-white dark:bg-slate-900/90 rounded-2xl border border-slate-200/80 dark:border-slate-700/70 p-3.5 sm:p-4 shadow-xs flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3 min-w-0">
                <!-- Tipe Tagihan Tabs -->
                <div class="flex items-center gap-1.5 overflow-x-auto max-w-full overscroll-x-contain pb-1 lg:pb-0">
                    <button 
                        @click="filterType('')" 
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap shrink-0 cursor-pointer"
                        :class="!filters.type ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
                    >
                        Semua Faktur Saldo
                    </button>
                    <button 
                        @click="filterType('kasbon')" 
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap shrink-0 cursor-pointer flex items-center gap-1.5"
                        :class="filters.type === 'kasbon' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
                    >
                        <span>Kasbon Saldo</span>
                        <span v-if="total_unpaid_kasbon > 0" class="w-2 h-2 rounded-full bg-rose-500"></span>
                    </button>
                    <button 
                        @click="filterType('topup')" 
                        class="px-3.5 py-2 rounded-xl text-xs font-bold transition whitespace-nowrap shrink-0 cursor-pointer"
                        :class="filters.type === 'topup' ? 'bg-indigo-600 text-white shadow-xs' : 'text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-800'"
                    >
                        Top Up Mandiri
                    </button>
                </div>

                <!-- Status Filter -->
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-xs font-semibold text-slate-500 dark:text-slate-400 hidden sm:inline">Status:</span>
                    <button 
                        @click="filterStatus('')" 
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer whitespace-nowrap"
                        :class="!filters.status ? 'bg-slate-900 dark:bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-700'"
                    >
                        Semua
                    </button>
                    <button 
                        @click="filterStatus('unpaid')" 
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer flex items-center gap-1 whitespace-nowrap"
                        :class="filters.status === 'unpaid' ? 'bg-rose-600 text-white' : 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 hover:bg-rose-100 border border-rose-200/70 dark:border-rose-500/30'"
                    >
                        Belum Lunas
                    </button>
                    <button 
                        @click="filterStatus('paid')" 
                        class="px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer whitespace-nowrap"
                        :class="filters.status === 'paid' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 hover:bg-emerald-100 border border-emerald-200/70 dark:border-emerald-500/30'"
                    >
                        Lunas
                    </button>
                </div>
            </div>

            <!-- Tabel Riwayat Tagihan & Kasbon -->
            <div class="relative overflow-hidden bg-white dark:bg-slate-900/90 rounded-2xl shadow-xs border border-slate-200/80 dark:border-slate-700/70 flex flex-col min-w-0">
                <div class="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-sky-500 via-indigo-500 to-violet-500"></div>
                <div class="overflow-x-auto w-full overscroll-x-contain flex-1">
                    <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-800 text-left text-sm">
                        <thead class="bg-slate-50/80 dark:bg-slate-800/60">
                            <tr>
                                <th class="px-5 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">No. Invoice &amp; Tanggal</th>
                                <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jenis Faktur</th>
                                <th class="px-4 py-3.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Jatuh Tempo</th>
                                <th class="px-4 py-3.5 text-right text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total Tagihan</th>
                                <th class="px-4 py-3.5 text-right text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Sisa Tagihan</th>
                                <th class="px-4 py-3.5 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Status</th>
                                <th class="px-5 py-3.5 text-center text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800 bg-white dark:bg-slate-900 text-xs">
                            <tr v-for="inv in invoices.data" :key="inv.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50 transition-colors">
                                <!-- No. Invoice -->
                                <td class="px-5 py-4 whitespace-nowrap">
                                    <div class="font-bold text-slate-900 dark:text-white font-mono text-sm">{{ inv.invoice_number }}</div>
                                    <div class="text-[11px] text-slate-400 mt-0.5">
                                        Terbit: {{ inv.issued_date ? new Date(inv.issued_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-' }}
                                    </div>
                                    <div v-if="inv.notes" class="text-[11px] text-slate-500 dark:text-slate-400 italic mt-0.5 max-w-xs truncate">{{ inv.notes }}</div>
                                </td>

                                <!-- Jenis Tagihan -->
                                <td class="px-4 py-4 whitespace-nowrap">
                                    <span v-if="(inv.notes || '').toLowerCase().includes('top up') || (inv.notes || '').toLowerCase().includes('isi saldo') || (inv.notes || '').toLowerCase().includes('pembelian saldo')" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                        Top Up Mandiri
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-xs font-bold bg-purple-50 dark:bg-purple-500/15 text-purple-700 dark:text-purple-300 border border-purple-200/70 dark:border-purple-500/30">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        Kasbon Saldo Modal
                                    </span>
                                </td>

                                <!-- Jatuh Tempo -->
                                <td class="px-4 py-4 whitespace-nowrap font-medium text-slate-600 dark:text-slate-300">
                                    <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-50 dark:bg-slate-800 border border-slate-200/70 dark:border-slate-700 font-mono text-[11px]">
                                        {{ inv.due_date ? new Date(inv.due_date).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : '-' }}
                                    </span>
                                </td>

                                <!-- Total Tagihan -->
                                <td class="px-4 py-4 whitespace-nowrap text-right font-bold text-slate-900 dark:text-white font-mono text-sm tabular-nums">
                                    Rp {{ Number(inv.amount || 0).toLocaleString('id-ID') }}
                                </td>

                                <!-- Sisa Tagihan -->
                                <td class="px-4 py-4 whitespace-nowrap text-right font-mono text-sm tabular-nums">
                                    <span :class="getRemaining(inv) > 0 ? 'text-rose-600 dark:text-rose-400 font-extrabold' : 'text-emerald-600 dark:text-emerald-400 font-bold'">
                                        Rp {{ Number(getRemaining(inv)).toLocaleString('id-ID') }}
                                    </span>
                                </td>

                                <!-- Status -->
                                <td class="px-4 py-4 whitespace-nowrap text-center">
                                    <span v-if="inv.status === 'paid'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200/70 dark:border-emerald-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                        Lunas
                                    </span>
                                    <span v-else-if="inv.status === 'cancelled'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-slate-700">
                                        <span class="w-1.5 h-1.5 rounded-full bg-slate-400"></span>
                                        Dibatalkan
                                    </span>
                                    <span v-else-if="inv.status === 'partial'" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-amber-50 dark:bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-200/70 dark:border-amber-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                        Sebagian
                                    </span>
                                    <span v-else class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200/70 dark:border-rose-500/30">
                                        <span class="w-1.5 h-1.5 rounded-full bg-rose-500 animate-pulse"></span>
                                        Belum Lunas
                                    </span>
                                </td>

                                <!-- Aksi -->
                                <td class="px-5 py-4 whitespace-nowrap text-center">
                                    <Link 
                                        v-if="inv.status !== 'paid' && inv.status !== 'cancelled'" 
                                        :href="route('payment-gateway.pay', inv.id)" 
                                        class="inline-flex items-center gap-1.5 px-3.5 py-1.5 bg-indigo-600 hover:bg-indigo-500 active:scale-95 text-white rounded-xl font-bold text-xs shadow-xs transition cursor-pointer"
                                    >
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                                        <span>Bayar Online</span>
                                    </Link>
                                    <span v-else-if="inv.status === 'cancelled'" class="text-xs font-semibold text-slate-400">
                                        Dibatalkan
                                    </span>
                                    <span v-else class="text-xs font-bold text-emerald-600 dark:text-emerald-400 inline-flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Lunas
                                    </span>
                                </td>
                            </tr>

                            <!-- Empty State -->
                            <tr v-if="!invoices.data || invoices.data.length === 0">
                                <td colspan="7" class="px-6 py-12 text-center">
                                    <div class="flex flex-col items-center justify-center text-slate-400">
                                        <svg class="w-12 h-12 mb-3 text-slate-300 dark:text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <p class="text-sm font-bold text-slate-700 dark:text-slate-200">Tidak ada riwayat tagihan atau kasbon</p>
                                        <p class="text-xs text-slate-400 mt-0.5">Semua transaksi faktur Anda akan ditampilkan di halaman ini.</p>
                                        <div v-if="filters.type === 'topup'" class="mt-4">
                                            <button @click="openTopUpModal()" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-500 text-white rounded-xl text-xs font-bold shadow-xs transition inline-flex items-center gap-2 cursor-pointer">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                                                <span>Top Up Saldo Mandiri Sekarang</span>
                                            </button>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div v-if="invoices.links && invoices.links.length > 3" class="px-6 py-4 bg-white dark:bg-slate-900 border-t border-slate-100 dark:border-slate-800">
                    <div class="flex flex-wrap gap-1.5 justify-center sm:justify-start">
                        <template v-for="(link, p) in invoices.links" :key="p">
                            <div v-if="link.url === null" class="px-3 py-1.5 text-xs font-medium text-slate-300 dark:text-slate-600 border border-slate-100 dark:border-slate-800 rounded-lg bg-slate-50 dark:bg-slate-800/50" v-html="link.label" />
                            <Link v-else :href="link.url" class="px-3 py-1.5 text-xs font-semibold border rounded-lg hover:bg-indigo-50 dark:hover:bg-indigo-500/20 focus:border-indigo-500 focus:text-indigo-600 transition-colors shadow-2xs" :class="{ 'bg-indigo-600 border-indigo-600 text-white hover:bg-indigo-700': link.active, 'border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 bg-white dark:bg-slate-800/80': !link.active }" v-html="link.label" />
                        </template>
                    </div>
                </div>
            </div>
            </template>

        </div>

        <!-- Modal Top Up Saldo Mandiri Reseller -->
        <Teleport to="body">
            <div v-if="showTopUpModal" class="fixed inset-0 z-[110] flex items-center justify-center p-3 sm:p-4">
                <div class="absolute inset-0 bg-gray-900/60 backdrop-blur-sm" @click="showTopUpModal = false"></div>
                <div class="relative bg-white dark:bg-slate-900 dark:text-slate-100 border border-gray-100 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-lg max-h-[90vh] flex flex-col overflow-hidden animate-fade-in-up">
                    
                    <!-- Header Modal Top Up -->
                    <div class="p-4 sm:p-6 border-b border-gray-100 dark:border-slate-800 bg-gradient-to-r from-blue-50/80 via-indigo-50/50 to-white dark:from-blue-950/40 dark:via-slate-900 dark:to-slate-900 flex items-center justify-between shrink-0">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-2xl bg-blue-600 text-white flex items-center justify-center shadow-md shadow-blue-500/20 shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base font-black text-gray-900">Isi Saldo Dompet Modal</h3>
                                <p class="text-xs text-gray-500">Top up instan otomatis via QRIS & Virtual Account</p>
                            </div>
                        </div>
                        <button @click="showTopUpModal = false" class="text-gray-400 hover:text-gray-600 p-1.5 rounded-xl hover:bg-gray-100 transition-colors cursor-pointer shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <form @submit.prevent="submitTopUp" class="p-4 sm:p-6 space-y-5 overflow-y-auto flex-1">
                        <!-- Saldo Saat Ini -->
                        <div class="p-3.5 bg-slate-50 border border-slate-200/80 rounded-2xl flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-semibold text-gray-500">Saldo Dompet Saat Ini</span>
                            <span class="text-sm font-black text-gray-900 font-mono">Rp {{ Number(reseller.balance || 0).toLocaleString('id-ID') }}</span>
                        </div>

                        <!-- Pilihan Nominal Cepat -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Pilih Nominal Cepat</label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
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

                        <!-- Nominal Custom -->
                        <div>
                            <div class="flex items-center justify-between mb-1.5">
                                <label class="block text-xs font-bold uppercase tracking-wider text-gray-700">Atau Masukkan Nominal Sendiri</label>
                                <span class="text-[11px] font-bold" :class="isAmountBelowMin ? 'text-rose-600 font-extrabold' : 'text-gray-400'">
                                    Min: Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}
                                </span>
                            </div>
                            <div class="relative rounded-2xl">
                                <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 font-bold text-sm" :class="isAmountBelowMin ? 'text-rose-600' : 'text-gray-500'">
                                    Rp
                                </div>
                                <input 
                                    v-model.number="topUpForm.amount" 
                                    type="number" 
                                    :min="effectiveMinDeposit" 
                                    :max="effectiveMaxDeposit" 
                                    step="5000"
                                    required
                                    class="w-full text-base font-extrabold rounded-xl block pl-11 pr-4 py-3 shadow-xs transition" 
                                    :class="isAmountBelowMin ? 'bg-rose-50/60 border-2 border-rose-500 text-rose-950' : 'bg-gray-50/70 border border-gray-300 text-gray-900 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 focus:bg-white'"
                                    :placeholder="String(effectiveMinDeposit)"
                                />
                            </div>
                            <div v-if="isAmountBelowMin" class="mt-2 p-2.5 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-800 flex items-center justify-between gap-2">
                                <span>Minimal pengisian untuk <strong>{{ partnerDisplayLabel }}</strong> adalah <strong>Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>.</span>
                                <button type="button" @click="topUpForm.amount = effectiveMinDeposit" class="px-2 py-0.5 rounded-lg bg-rose-600 text-white font-bold text-[10px] shrink-0 cursor-pointer">Pasang Min</button>
                            </div>
                            <span v-else class="text-[11px] text-gray-500 mt-1 block">
                                Minimal pengisian saldo ({{ partnerDisplayLabel }}): <strong>Rp {{ Number(effectiveMinDeposit).toLocaleString('id-ID') }}</strong>
                                <span v-if="is_master && master_deposit_meta" class="block text-[10px] text-indigo-700 font-semibold mt-0.5">
                                    {{ master_deposit_meta.has_completed_initial_deposit
                                        ? 'Saldo awal Rp ' + Number(master_deposit_meta.initial_min_deposit).toLocaleString('id-ID') + ' sudah terpenuhi — selanjutnya minimal Rp ' + Number(effectiveMinDeposit).toLocaleString('id-ID') + '.'
                                        : 'Isi saldo pertama min. Rp ' + Number(master_deposit_meta.initial_min_deposit).toLocaleString('id-ID') + '; selanjutnya min. Rp ' + Number(master_deposit_meta.repeat_min_deposit).toLocaleString('id-ID') + '.' }}
                                </span>
                            </span>
                        </div>

                        <!-- Pilihan Saluran Pembayaran -->
                        <div>
                            <label class="block text-xs font-bold uppercase tracking-wider text-gray-700 mb-2">Metode Pembayaran</label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                <label 
                                    v-for="ch in paymentChannels" 
                                    :key="ch.id"
                                    :class="topUpForm.channel === ch.id ? 'border-blue-600 bg-blue-50/60 ring-2 ring-blue-500/30' : 'border-gray-200 bg-white hover:border-gray-300'"
                                    class="p-3 rounded-xl border flex items-center gap-2.5 cursor-pointer transition"
                                >
                                    <input 
                                        type="radio" 
                                        v-model="topUpForm.channel" 
                                        :value="ch.id" 
                                        class="text-blue-600 focus:ring-blue-500 h-4 w-4 border-gray-300 shrink-0"
                                    />
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-gray-900">{{ ch.name }}</div>
                                        <div class="text-[10px] text-gray-500">{{ ch.desc }}</div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Info Otomatisasi -->
                        <div class="p-3 bg-emerald-50/80 border border-emerald-200/70 rounded-xl text-xs text-emerald-800 flex items-start gap-2 leading-relaxed">
                            <svg class="w-4 h-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Setelah Anda menyelesaikan pembayaran, <strong>saldo dompet akan langsung otomatis bertambah</strong> secara real-time tanpa perlu konfirmasi manual admin.</span>
                        </div>

                        <!-- Action Buttons -->
                        <div class="flex flex-wrap items-center justify-end gap-2.5 pt-2">
                            <button 
                                type="button" 
                                @click="showTopUpModal = false" 
                                class="flex-1 sm:flex-initial px-4 py-2.5 rounded-xl text-xs font-bold text-gray-600 hover:bg-gray-100 transition cursor-pointer"
                            >
                                Batal
                            </button>
                            <button 
                                type="submit" 
                                :disabled="topUpForm.processing || !topUpForm.amount || isAmountBelowMin || isAmountAboveMax"
                                class="flex-1 sm:flex-initial justify-center px-6 py-2.5 bg-blue-600 hover:bg-blue-700 active:bg-blue-800 text-white rounded-xl text-xs font-bold transition shadow-sm flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer whitespace-nowrap"
                            >
                                <svg v-if="topUpForm.processing" class="animate-spin -ml-1 mr-1 h-3.5 w-3.5 text-white shrink-0" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>{{ topUpForm.processing ? 'Memproses...' : 'Lanjut ke Pembayaran' }}</span>
                                <svg v-if="!topUpForm.processing" class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>
                    </form>

                </div>
            </div>
        </Teleport>
    </ClientAreaLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import ClientAreaLayout from '@/Layouts/ClientAreaLayout.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    reseller: Object,
    is_master: {
        type: Boolean,
        default: false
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
    payment_channels: {
        type: Array,
        default: () => []
    },
    invoices: Object,
    transactions: {
        type: Object,
        default: () => ({ data: [], links: [] })
    },
    tx_summary: {
        type: Object,
        default: () => ({ total_credit: 0, total_debit: 0, total_royalty: 0, total_transfer_fee: 0, total_master_bonus: 0, total_count: 0 })
    },
    total_unpaid_kasbon: Number,
    filters: {
        type: Object,
        default: () => ({})
    },
});

const activeTab = ref(
    props.filters?.tab === 'invoices'
        ? 'invoices'
        : (props.filters?.tab === 'mutations'
            ? 'mutations'
            : ((props.filters?.type || props.filters?.status) ? 'invoices' : 'mutations'))
);

const switchMainTab = (tabName) => {
    activeTab.value = tabName;
    router.get(route('client-area.billing'), {
        ...props.filters,
        tab: tabName,
    }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

const filterTxType = (txType) => {
    activeTab.value = 'mutations';
    router.get(route('client-area.billing'), {
        ...props.filters,
        tab: 'mutations',
        tx_type: txType || undefined,
        tx_page: undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const showTopUpModal = ref(false);

const partnerDisplayLabel = computed(() => {
    if (props.partner_label) return props.partner_label;
    if (props.partner_type && props.partner_types?.[props.partner_type]?.label) {
        return props.partner_types[props.partner_type].label;
    }
    return props.is_master ? 'Master Biller' : 'Mitra Reseller';
});

const effectiveMinDeposit = computed(() => {
    if (props.min_deposit !== undefined && props.min_deposit !== null) {
        return Math.max(1000, Number(props.min_deposit));
    }
    return props.is_master
        ? Math.max(1000, Number(props.biller_min_deposit ?? 1000000))
        : Math.max(1000, Number(props.reseller_min_deposit ?? 20000));
});

const effectiveMaxDeposit = computed(() => {
    if (props.max_deposit && Number(props.max_deposit) >= effectiveMinDeposit.value) {
        return Number(props.max_deposit);
    }
    return Math.max(props.is_master ? 50000000 : 10000000, effectiveMinDeposit.value * 5);
});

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

const topUpForm = useForm({
    amount: effectiveMinDeposit.value,
    channel: paymentChannels.value[0]?.id || 'QRIS',
});

const isAmountBelowMin = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) < effectiveMinDeposit.value;
});

const isAmountAboveMax = computed(() => {
    return topUpForm.amount !== null && topUpForm.amount !== '' && Number(topUpForm.amount) > effectiveMaxDeposit.value;
});

const openTopUpModal = () => {
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        topUpForm.amount = effectiveMinDeposit.value;
    }
    if (paymentChannels.value.length > 0 && !paymentChannels.value.some(c => c.id === topUpForm.channel)) {
        topUpForm.channel = paymentChannels.value[0].id;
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

const submitTopUp = () => {
    if (!topUpForm.amount || Number(topUpForm.amount) < effectiveMinDeposit.value) {
        Swal.fire({
            icon: 'warning',
            title: 'Nominal Ditolak',
            text: `Minimal pengisian saldo untuk ${partnerDisplayLabel.value} adalah Rp ${effectiveMinDeposit.value.toLocaleString('id-ID')}.`,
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
            Swal.fire({
                icon: 'error',
                title: 'Gagal',
                text: errors.amount || errors.channel || errors.error || 'Terjadi kesalahan saat memproses top up.',
            });
        }
    });
};

const getRemaining = (inv) => {
    if (inv?.status === 'cancelled') {
        return 0;
    }
    if (inv.remaining_calc !== undefined) {
        return inv.remaining_calc;
    }
    const verifiedPaid = (inv.payments || [])
        .filter(p => p.status === 'verified')
        .reduce((sum, p) => sum + Number(p.amount || 0), 0);
    return Math.max(0, Number(inv.amount || 0) - verifiedPaid);
};

const filterType = (type) => {
    activeTab.value = 'invoices';
    router.get(route('client-area.billing'), {
        ...props.filters,
        tab: 'invoices',
        type: type || undefined,
        page: undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};

const filterStatus = (status) => {
    activeTab.value = 'invoices';
    router.get(route('client-area.billing'), {
        ...props.filters,
        tab: 'invoices',
        status: status || undefined,
        page: undefined,
    }, {
        preserveState: true,
        preserveScroll: true,
    });
};
</script>
