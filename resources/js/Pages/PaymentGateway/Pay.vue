<template>
    <Head title="Pembayaran Online" />

    <div class="min-h-screen bg-slate-50 flex flex-col justify-between">
        <!-- Header -->
        <header class="bg-white border-b border-gray-100 shadow-2xs sticky top-0 z-40">
            <div class="max-w-4xl mx-auto px-4 h-16 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <button @click="goBack" class="p-2 -ml-2 rounded-xl text-gray-500 hover:text-gray-800 hover:bg-gray-100 transition-colors cursor-pointer" title="Kembali">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    </button>
                    <div>
                        <h1 class="text-base font-bold text-gray-900 leading-tight">Pembayaran Online</h1>
                        <p class="text-xs text-gray-500 flex items-center gap-1.5">
                            <span>Sistem Pembayaran Otomatis</span>
                            <span v-if="activeProviderName" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 uppercase border border-indigo-100">
                                {{ activeProviderName }}
                            </span>
                            <span v-if="!isProduction" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 uppercase border border-amber-200">
                                Sandbox
                            </span>
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span
                        class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-bold"
                        :class="invoice.status === 'paid'
                            ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                            : invoice.status === 'cancelled'
                                ? 'bg-rose-50 text-rose-700 border border-rose-200'
                                : 'bg-amber-50 text-amber-700 border border-amber-200'"
                    >
                        <span
                            class="w-2 h-2 rounded-full"
                            :class="invoice.status === 'paid'
                                ? 'bg-emerald-500'
                                : invoice.status === 'cancelled'
                                    ? 'bg-rose-500'
                                    : 'bg-amber-500 animate-pulse'"
                        ></span>
                        {{ invoice.status === 'paid' ? 'Lunas' : (invoice.status === 'cancelled' ? 'Dibatalkan' : (invoice.status === 'partial' ? 'Sisa Tagihan' : 'Menunggu Pembayaran')) }}
                    </span>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-4xl mx-auto px-4 py-6 w-full flex-1 space-y-6">

            <!-- Jika Sudah Lunas -->
            <div v-if="invoice.status === 'paid'" class="bg-white rounded-3xl p-8 border border-emerald-100 shadow-xl text-center space-y-4">
                <div class="w-20 h-20 bg-emerald-100 text-emerald-600 rounded-full flex items-center justify-center mx-auto shadow-lg shadow-emerald-500/20">
                    <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                </div>
                <div>
                    <h2 class="text-2xl font-black text-gray-900">Pembayaran Berhasil!</h2>
                    <p class="text-sm text-gray-500 mt-1">Invoice {{ invoice.invoice_number }} telah lunas dan terverifikasi otomatis.</p>
                </div>
                <div class="p-4 bg-emerald-50/60 rounded-2xl border border-emerald-100 max-w-sm mx-auto text-xs text-emerald-800 space-y-1.5 text-left">
                    <div class="flex justify-between">
                        <span>Nominal:</span>
                        <strong class="font-bold">{{ formatRupiah(invoice.amount) }}</strong>
                    </div>
                    <div class="flex justify-between">
                        <span>Metode:</span>
                        <strong class="font-bold uppercase">{{ invoice.payment_channel || 'Payment Gateway' }}</strong>
                    </div>
                    <div v-if="invoice.payment_ref" class="flex justify-between">
                        <span>Referensi:</span>
                        <strong class="font-mono font-bold">{{ invoice.payment_ref }}</strong>
                    </div>
                </div>
                <div class="pt-2 flex items-center justify-center gap-2.5 flex-wrap">
                    <a
                        v-if="!isPublicGuest && !invoice.is_reseller_balance"
                        :href="`/my/billing/${invoice.id}/print`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-sm font-bold shadow-md transition inline-flex items-center gap-1.5"
                    >
                        Cetak Kwitansi Resmi
                    </a>
                    <a
                        v-if="!isPublicGuest && !invoice.is_reseller_balance"
                        :href="`/my/billing/${invoice.id}/print?mode=pdf`"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="px-5 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-sm font-bold shadow-md transition inline-flex items-center gap-1.5"
                    >
                        Download PDF
                    </a>
                    <button @click="goBack" class="px-6 py-2.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-sm font-bold shadow-md transition cursor-pointer">
                        {{ isPublicGuest ? 'Kembali' : 'Kembali ke Dashboard' }}
                    </button>
                </div>
            </div>

            <!-- Jika Tagihan Dibatalkan -->
            <div v-else-if="invoice.status === 'cancelled'" class="bg-white rounded-3xl p-8 border border-rose-100 shadow-xl text-center space-y-4">
                <div class="w-20 h-20 bg-rose-100 text-rose-600 rounded-full flex items-center justify-center mx-auto">
                    <svg class="w-10 h-10" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </div>
                <div>
                    <h2 class="text-2xl font-black text-gray-900">Tagihan Dibatalkan</h2>
                    <p class="text-sm text-gray-500 mt-1">Invoice {{ invoice.invoice_number }} telah dibatalkan sehingga tidak memerlukan pembayaran.</p>
                </div>
                <div class="pt-2">
                    <button @click="goBack" class="px-6 py-2.5 bg-gray-900 hover:bg-gray-800 text-white rounded-xl text-sm font-bold shadow-md transition cursor-pointer">
                        Kembali
                    </button>
                </div>
            </div>

            <!-- Jika Belum Lunas -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- Kolom Kiri: Rincian Tagihan & Pilihan Channel -->
                <div class="lg:col-span-7 space-y-5">
                    <!-- Kartu Ringkasan Tagihan -->
                    <div class="bg-white rounded-3xl p-6 border border-gray-100 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-gray-100 pb-4">
                            <div>
                                <span class="text-[11px] font-bold uppercase tracking-wider text-gray-400">
                                    {{ isPartialPayment ? 'Sisa Tagihan yang Harus Dibayar' : 'Total Tagihan' }}
                                </span>
                                <div class="text-3xl font-black text-indigo-700 tracking-tight mt-0.5">
                                    {{ formatRupiah(payableAmount) }}
                                </div>
                                <div v-if="isPartialPayment" class="mt-1.5 flex flex-wrap items-center gap-2 text-[11px] text-gray-500">
                                    <span>Total Awal: <strong class="text-gray-700">{{ formatRupiah(invoice.amount) }}</strong></span>
                                    <span>&bull;</span>
                                    <span class="text-emerald-700">Sudah Dibayar: <strong>{{ formatRupiah(invoice.total_paid) }}</strong></span>
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-xs font-bold text-gray-800 block font-mono">{{ invoice.invoice_number }}</span>
                                <span class="text-[11px] text-gray-400 block">{{ formatDate(invoice.issued_date) }}</span>
                            </div>
                        </div>

                        <!-- Info Customer / Reseller -->
                        <div class="space-y-2 text-xs">
                            <div class="flex justify-between gap-4 text-gray-600">
                                <span class="shrink-0">Tujuan Pembayaran:</span>
                                <strong class="font-bold text-gray-900 text-right">{{ invoice.notes || (invoice.is_reseller_balance ? 'Saldo Reseller' : 'Tagihan Internet Bulanan') }}</strong>
                            </div>
                            <div class="flex justify-between gap-4 text-gray-600">
                                <span class="shrink-0">Nama Pembayar:</span>
                                <strong class="font-bold text-gray-900 text-right">{{ invoice.customer?.name || invoice.reseller?.outlet_name || invoice.reseller?.user?.name || 'Mitra / Pelanggan' }}</strong>
                            </div>
                            <div class="flex justify-between gap-4 text-gray-600">
                                <span class="shrink-0">No. WhatsApp:</span>
                                <span class="font-medium text-gray-700 font-mono">{{ formatPhone(invoice.customer?.phone || invoice.reseller?.user?.phone) }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Pilihan Metode Pembayaran (Channels Aktif) -->
                    <div class="bg-white rounded-3xl p-6 border border-gray-100 shadow-sm space-y-4">
                        <div class="flex items-center justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-gray-900">Pilih Saluran Pembayaran</h3>
                                <p class="text-[11px] text-gray-400">Klik metode pembayaran untuk membuat kode / Virtual Account otomatis.</p>
                            </div>
                            <span class="text-[11px] font-bold text-indigo-600 bg-indigo-50 px-2.5 py-0.5 rounded-full border border-indigo-100 shrink-0">
                                {{ channels.length }} Aktif
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <button
                                v-for="ch in channels"
                                :key="ch.code"
                                @click="switchChannel(ch.code)"
                                :disabled="switchingChannel !== null"
                                type="button"
                                class="p-3 rounded-2xl border text-left transition-all flex items-center justify-between gap-2.5 cursor-pointer group disabled:opacity-60"
                                :class="selectedChannel === ch.code
                                    ? 'border-indigo-600 bg-indigo-50/50 ring-2 ring-indigo-500/20 shadow-xs'
                                    : 'border-gray-100 hover:border-gray-300 hover:bg-gray-50/70'"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div v-if="ch.image" class="w-9 h-7 rounded-lg bg-white border border-gray-100 p-1 flex items-center justify-center shrink-0">
                                        <img :src="ch.image" :alt="ch.name" class="max-w-full max-h-full object-contain" />
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold text-gray-900 truncate">{{ ch.name }}</div>
                                        <div class="text-[10px] text-gray-500 truncate mt-0.5">
                                            {{ ch.fee > 0 ? ('Biaya admin: ' + formatRupiah(ch.fee)) : ch.description }}
                                        </div>
                                    </div>
                                </div>

                                <div class="shrink-0">
                                    <svg v-if="switchingChannel === ch.code" class="animate-spin w-4 h-4 text-indigo-600" fill="none" viewBox="0 0 24 24">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                    </svg>
                                    <div v-else class="w-5 h-5 rounded-full border flex items-center justify-center transition-colors" :class="selectedChannel === ch.code ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-300 group-hover:border-gray-400'">
                                        <svg v-if="selectedChannel === ch.code" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                </div>
                            </button>
                        </div>
                    </div>

                    <!-- Alternatif Transfer Bank / E-Wallet Manual (Selain Payment Gateway) -->
                    <CustomerBankTransferCard
                        v-if="!invoice.is_reseller_balance && paymentBanks && paymentBanks.length > 0"
                        :banks="paymentBanks"
                        :customer-name="invoice.customer?.name || ''"
                        :customer-code="invoice.customer?.customer_code || ''"
                        :invoice-number="invoice.invoice_number || ''"
                        :amount="payableAmount"
                        :unpaid-invoices="isPublicGuest ? [] : [invoice]"
                        :allow-upload="!isPublicGuest"
                        :company-name="companyName"
                        :company-phone="companyPhone"
                        compact
                    />
                </div>

                <!-- Kolom Kanan: Instruksi & Kode Pembayaran -->
                <div class="lg:col-span-5 space-y-5">
                    <div class="bg-white rounded-3xl p-6 border border-gray-100 shadow-sm space-y-5 text-center relative overflow-hidden">

                        <!-- Header Status Card -->
                        <div class="flex items-center justify-between pb-3 border-b border-gray-100 text-xs">
                            <span class="font-bold text-gray-600 flex items-center gap-1.5">
                                <span class="w-2 h-2 rounded-full bg-indigo-500 animate-pulse"></span>
                                Instan &amp; Otomatis
                            </span>
                            <span v-if="activeProviderName" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded-full border border-indigo-100 uppercase">
                                {{ activeProviderName }}
                            </span>
                        </div>

                        <!-- Error Alert (Jika gateway menolak / gagal buat transaksi di mode production) -->
                        <div v-if="paymentError" class="p-4 rounded-2xl bg-rose-50 border border-rose-200 text-left space-y-2">
                            <div class="flex items-start gap-2 text-rose-800">
                                <svg class="w-4 h-4 shrink-0 mt-0.5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                                <div>
                                    <p class="text-xs font-bold">Gagal Membuat Kode Pembayaran</p>
                                    <p class="text-[11px] text-rose-700 mt-0.5 leading-relaxed">{{ paymentError }}</p>
                                </div>
                            </div>
                            <button
                                v-if="channels.length > 0"
                                @click="switchChannel(selectedChannel || channels[0].code)"
                                :disabled="switchingChannel !== null"
                                type="button"
                                class="w-full py-2 px-3 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition cursor-pointer disabled:opacity-50"
                            >
                                Coba Buat Ulang Kode Pembayaran
                            </button>
                        </div>

                        <!-- Konten Pembayaran Valid -->
                        <template v-else-if="hasValidPaymentData">
                            <!-- Tombol Portal Resmi Duitku / Gateway -->
                            <div v-if="isExternalCheckoutUrl" class="p-3.5 bg-gradient-to-r from-indigo-50 via-purple-50 to-sky-50 rounded-2xl border border-indigo-100 text-left space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-indigo-900">Halaman Pembayaran Resmi</span>
                                    <span class="text-[10px] text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full font-bold border border-emerald-200">Aman &amp; Terverifikasi</span>
                                </div>
                                <p class="text-[11px] text-gray-600 leading-relaxed">
                                    Buka halaman pembayaran resmi {{ activeProviderName || 'Gateway' }} untuk melihat panduan lengkap sesuai bank pilihan Anda:
                                </p>
                                <a :href="paymentData.checkout_url" target="_blank" rel="noopener noreferrer" class="w-full py-2.5 px-3 bg-indigo-600 hover:bg-indigo-700 text-white rounded-xl text-xs font-bold flex items-center justify-center gap-1.5 shadow-sm transition">
                                    <span>Buka Portal Pembayaran {{ activeProviderName || '' }}</span>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                            </div>

                            <!-- Mode QRIS -->
                            <div v-if="isQrisMode && (paymentData.qr_string || paymentData.qr_url)" class="space-y-4">
                                <div class="flex items-center justify-center gap-2">
                                    <span class="px-2.5 py-1 bg-red-50 text-red-700 rounded-lg text-xs font-black tracking-widest border border-red-200">
                                        QRIS
                                    </span>
                                    <span class="text-xs font-bold text-gray-700">Scan untuk Bayar</span>
                                </div>

                                <div class="p-4 bg-white rounded-2xl border-2 border-gray-200/80 inline-block shadow-inner mx-auto">
                                    <img
                                        :src="paymentData.qr_url || ('https://api.qrserver.com/v1/create-qr-code/?size=230x230&margin=10&data=' + encodeURIComponent(paymentData.qr_string))"
                                        alt="QRIS Pembayaran"
                                        class="w-52 h-52 sm:w-56 sm:h-56 mx-auto object-contain rounded-lg"
                                    />
                                </div>

                                <p class="text-[11px] text-gray-500 max-w-xs mx-auto leading-relaxed">
                                    Scan kode QR di atas menggunakan <strong>BCA, BRImo, Livin, GoPay, OVO, DANA, ShopeePay, LinkAja</strong> atau m-Banking lain.
                                </p>
                            </div>

                            <!-- Mode Gerai Retail (Alfamart / Indomaret) -->
                            <div v-else-if="isRetailMode && paymentData.pay_code" class="space-y-3 text-left">
                                <div class="flex items-center justify-between border-b border-gray-100 pb-2.5">
                                    <span class="text-xs font-bold text-gray-700">{{ activeChannelLabel }}</span>
                                    <span class="text-[10px] bg-amber-50 text-amber-700 px-2 py-0.5 rounded-full font-bold">Bayar di Kasir</span>
                                </div>

                                <div class="p-4 bg-gray-50 rounded-2xl border border-gray-200 text-center space-y-1">
                                    <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Kode Pembayaran Kasir</span>
                                    <div class="text-2xl font-black text-gray-900 font-mono tracking-wider flex items-center justify-center gap-2 break-all">
                                        <span>{{ paymentData.pay_code }}</span>
                                        <button @click="copyToClipboard(paymentData.pay_code)" type="button" class="text-xs text-indigo-600 hover:text-indigo-800 p-1.5 rounded-lg hover:bg-white transition cursor-pointer shrink-0" title="Salin Kode">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                    <span v-if="copied" class="text-[10px] text-emerald-600 font-bold block">✓ Kode berhasil disalin!</span>
                                </div>
                            </div>

                            <!-- Mode Virtual Account -->
                            <div v-else-if="paymentData.pay_code" class="space-y-3 text-left">
                                <div class="flex items-center justify-between border-b border-gray-100 pb-2.5">
                                    <span class="text-xs font-bold text-gray-700">{{ activeChannelLabel }}</span>
                                    <span class="text-[10px] bg-blue-50 text-blue-700 px-2 py-0.5 rounded-full font-bold">Otomatis Terverifikasi</span>
                                </div>

                                <div class="p-4 bg-gray-50 rounded-2xl border border-gray-200 text-center space-y-1">
                                    <span class="text-[10px] uppercase font-bold text-gray-400 block tracking-wider">Nomor Rekening Virtual Account</span>
                                    <div class="text-xl sm:text-2xl font-black text-gray-900 font-mono tracking-wider flex items-center justify-center gap-2 break-all">
                                        <span>{{ paymentData.pay_code }}</span>
                                        <button @click="copyToClipboard(paymentData.pay_code)" type="button" class="text-xs text-indigo-600 hover:text-indigo-800 p-1.5 rounded-lg hover:bg-white transition cursor-pointer shrink-0" title="Salin Nomor VA">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                                        </button>
                                    </div>
                                    <span v-if="copied" class="text-[10px] text-emerald-600 font-bold block">✓ Nomor VA berhasil disalin!</span>
                                    <div v-if="paymentData.reference" class="text-[10px] text-gray-400 font-mono pt-1">
                                        Ref: {{ paymentData.reference }}
                                    </div>
                                </div>
                            </div>

                            <!-- Petunjuk Singkat Pembayaran -->
                            <div v-if="paymentData.instructions && paymentData.instructions.length > 0" class="text-left bg-gray-50 p-3.5 rounded-xl border border-gray-200/60 text-[11px] space-y-1.5 text-gray-600">
                                <span class="font-bold text-gray-800 block text-xs mb-1">Panduan Pembayaran:</span>
                                <div v-for="(step, idx) in paymentData.instructions" :key="idx" class="flex items-start gap-1.5">
                                    <span class="text-indigo-600 font-bold text-[10px] mt-0.5">{{ idx + 1 }}.</span>
                                    <span class="leading-relaxed">{{ step }}</span>
                                </div>
                            </div>
                        </template>

                        <!-- Feedback Cek Status -->
                        <div v-if="statusNotice" class="p-3 rounded-xl text-xs font-semibold text-left border" :class="statusNotice.type === 'success' ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-amber-50 text-amber-800 border-amber-200'">
                            {{ statusNotice.message }}
                        </div>

                        <!-- Aksi Verifikasi Status (Production) vs Simulasi (Sandbox Only) -->
                        <div v-if="!paymentError && (hasValidPaymentData || !isProduction)" class="pt-3 border-t border-gray-100 space-y-2">
                            <!-- Mode Production: Tombol Cek Status Real-Time ke API Duitku -->
                            <button
                                v-if="isProduction"
                                @click="checkPaymentStatus(false)"
                                :disabled="checkingStatus"
                                type="button"
                                class="w-full py-3 px-4 bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 text-white rounded-xl text-xs sm:text-sm font-bold shadow-md shadow-emerald-500/20 transition-all flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                            >
                                <svg v-if="!checkingStatus" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                <svg v-else class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
                                <span>{{ checkingStatus ? 'Mengecek ke Duitku...' : 'Saya Sudah Bayar — Cek Status' }}</span>
                            </button>

                            <!-- Mode Sandbox / Simulator Saja (hanya untuk user terautentikasi) -->
                            <button
                                v-else-if="!isPublicGuest"
                                @click="simulatePayment"
                                :disabled="processing"
                                type="button"
                                class="w-full py-3 px-4 bg-gradient-to-r from-amber-500 to-orange-500 hover:from-amber-600 hover:to-orange-600 text-white rounded-xl text-xs sm:text-sm font-bold shadow-md transition-all flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                            >
                                <svg v-if="!processing" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                <svg v-else class="animate-spin w-4 h-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"/></svg>
                                <span>{{ processing ? 'Memproses Simulasi...' : 'Simulasi Pembayaran Sukses (Sandbox)' }}</span>
                            </button>

                            <p class="text-[10px] text-gray-400 leading-relaxed">
                                {{ isProduction
                                    ? 'Status pembayaran otomatis terupdate real-time via Webhook Duitku. Klik tombol di atas jika ingin mengecek status secara instan setelah transfer.'
                                    : 'Mode Sandbox / Testing aktif. Tombol simulasi tidak muncul pada mode Production.' }}
                            </p>
                        </div>

                    </div>
                </div>

            </div>
        </main>
    </div>
</template>

<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import CustomerBankTransferCard from '@/Components/CustomerBankTransferCard.vue';

const props = defineProps({
    invoice: Object,
    channels: {
        type: Array,
        default: () => [],
    },
    paymentData: {
        type: Object,
        default: () => ({}),
    },
    config: {
        type: Object,
        default: () => ({}),
    },
    isPublicGuest: {
        type: Boolean,
        default: false,
    },
    checkoutUrl: {
        type: String,
        default: null,
    },
    checkStatusUrl: {
        type: String,
        default: null,
    },
    backUrl: {
        type: String,
        default: null,
    },
    paymentBanks: {
        type: Array,
        default: () => [],
    },
    companyName: {
        type: String,
        default: '',
    },
    companyPhone: {
        type: String,
        default: '',
    },
});

const resolveInitialChannel = () => {
    return props.paymentData?.channel_code
        || props.invoice?.payment_channel
        || props.channels?.[0]?.code
        || 'BRIVA';
};

const selectedChannel = ref(resolveInitialChannel());
const switchingChannel = ref(null);
const copied = ref(false);
const processing = ref(false);
const checkingStatus = ref(false);
const statusNotice = ref(null);

watch(
    () => [props.paymentData?.channel_code, props.invoice?.payment_channel],
    () => {
        const next = resolveInitialChannel();
        if (next) selectedChannel.value = next;
    }
);

const payableAmount = computed(() => {
    const rem = Number(props.invoice?.remaining ?? 0);
    return rem > 0 ? rem : Number(props.invoice?.amount || 0);
});

const isPartialPayment = computed(() => {
    const paid = Number(props.invoice?.total_paid ?? 0);
    return paid > 0 && payableAmount.value < Number(props.invoice?.amount || 0);
});

const isProduction = computed(() => Boolean(props.config?.is_production));

const paymentError = computed(() => {
    if (props.paymentData?.error) return props.paymentData.error;
    if (props.paymentData?.success === false) return 'Transaksi pembayaran gagal dibuat. Silakan pilih saluran lain.';
    return null;
});

const hasValidPaymentData = computed(() => {
    const pd = props.paymentData || {};
    return Boolean(pd.pay_code || pd.qr_string || pd.qr_url || isExternalCheckoutUrl.value);
});

const activeChannelObj = computed(() => {
    return (props.channels || []).find((c) => c.code === selectedChannel.value) || null;
});

const activeChannelLabel = computed(() => {
    return props.paymentData?.payment_method || activeChannelObj.value?.name || selectedChannel.value;
});

const isQrisMode = computed(() => {
    return selectedChannel.value === 'QRIS' || props.paymentData?.group === 'E-Wallet & QR';
});

const isRetailMode = computed(() => {
    return ['ALFAMART', 'INDOMARET'].includes(selectedChannel.value)
        || props.paymentData?.group === 'Convenience Store';
});

const formatRupiah = (val) => {
    return 'Rp ' + Math.round(Number(val) || 0).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    });
};

const formatDate = (dateStr) => {
    if (!dateStr) return '-';
    try {
        return new Date(dateStr).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    } catch {
        return dateStr;
    }
};

const formatPhone = (raw) => {
    if (!raw) return '-';
    const digits = String(raw).replace(/[^0-9]/g, '');
    if (!digits) return String(raw);
    if (digits.startsWith('62')) return '0' + digits.slice(2);
    if (digits.startsWith('8')) return '0' + digits;
    return digits;
};

const activeProviderName = computed(() => {
    const p = props.paymentData?.provider || props.config?.provider;
    const map = {
        tripay: 'Tripay',
        midtrans: 'Midtrans',
        xendit: 'Xendit',
        duitku: 'Duitku',
        ipaymu: 'iPaymu',
        paydisini: 'Paydisini',
        mayar: 'Mayar',
        simulator: 'Sandbox Simulator',
    };
    return map[p] || (p && p !== 'none' ? p.toUpperCase() : null);
});

const isExternalCheckoutUrl = computed(() => {
    const url = props.paymentData?.checkout_url;
    if (!url) return false;
    return url.startsWith('http') && !url.includes('/payment-gateway/pay/' + props.invoice.id);
});

const switchChannel = (code) => {
    if (switchingChannel.value) return;
    selectedChannel.value = code;
    switchingChannel.value = code;
    statusNotice.value = null;

    if (props.isPublicGuest && props.checkoutUrl) {
        router.post(props.checkoutUrl, {
            channel: code,
        }, {
            preserveScroll: true,
            onFinish: () => {
                switchingChannel.value = null;
            },
        });
        return;
    }

    router.post(route('payment-gateway.checkout'), {
        invoice_id: props.invoice.id,
        channel: code,
    }, {
        preserveScroll: true,
        onFinish: () => {
            switchingChannel.value = null;
        },
    });
};

const copyToClipboard = (text) => {
    if (!text) return;
    navigator.clipboard.writeText(String(text));
    copied.value = true;
    setTimeout(() => {
        copied.value = false;
    }, 2500);
};

const checkPaymentStatus = async (silent = false) => {
    if (checkingStatus.value || props.invoice?.status === 'paid') return;
    checkingStatus.value = true;
    if (!silent) statusNotice.value = null;

    try {
        const statusEndpoint = (props.isPublicGuest && props.checkStatusUrl)
            ? props.checkStatusUrl
            : route('payment-gateway.check-status', props.invoice.id);
        const { data } = await axios.post(statusEndpoint, {}, {
            headers: { Accept: 'application/json' },
        });
        if (data?.paid) {
            statusNotice.value = { type: 'success', message: data.message || 'Pembayaran terverifikasi LUNAS!' };
            router.reload({ only: ['invoice', 'paymentData'] });
        } else if (data?.expired) {
            statusNotice.value = { type: 'info', message: data.message };
            router.reload({ only: ['invoice', 'paymentData'] });
        } else if (!silent) {
            statusNotice.value = { type: 'info', message: data?.message || 'Pembayaran masih menunggu konfirmasi.' };
        }
    } catch (e) {
        if (!silent) {
            statusNotice.value = { type: 'info', message: 'Gagal memeriksa status saat ini. Silakan coba lagi sebentar.' };
        }
    } finally {
        checkingStatus.value = false;
    }
};

const simulatePayment = () => {
    if (isProduction.value) return;
    processing.value = true;
    router.post(route('payment-gateway.simulate', props.invoice.id), {
        channel: selectedChannel.value,
    }, {
        onFinish: () => {
            processing.value = false;
        },
    });
};

const handleVisibilityChange = () => {
    if (!document.hidden && isProduction.value && props.invoice?.status !== 'paid' && hasValidPaymentData.value) {
        checkPaymentStatus(true);
    }
};

onMounted(() => {
    if (typeof document !== 'undefined') {
        document.addEventListener('visibilitychange', handleVisibilityChange);
    }
});

onUnmounted(() => {
    if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', handleVisibilityChange);
    }
});

const goBack = () => {
    if (props.isPublicGuest) {
        router.visit(props.backUrl || '/isolir');
        return;
    }
    if (props.invoice.is_reseller_balance) {
        router.visit(route('client-area.dashboard'));
    } else {
        router.visit(route('customer-area.billing'));
    }
};
</script>
