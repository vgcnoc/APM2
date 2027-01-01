<template>
    <AppLayout title="Master Data Produk">
        <div class="min-h-screen bg-slate-50/50 pb-20">
            <!-- Header Section with Glassmorphism -->
            <div class="relative bg-white/70 backdrop-blur-xl border-b border-gray-100 shadow-sm z-20">
                <div class="absolute inset-0 overflow-hidden pointer-events-none">
                    <div class="absolute -top-24 -right-24 w-96 h-96 bg-gradient-to-br from-emerald-100/40 to-teal-100/40 rounded-full blur-3xl"></div>
                    <div class="absolute -bottom-24 -left-24 w-72 h-72 bg-gradient-to-tr from-blue-100/40 to-cyan-100/40 rounded-full blur-3xl"></div>
                </div>

                <div class="relative max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
                    <div class="flex flex-col md:flex-row md:items-end justify-between gap-6">
                        <div>
                            <div class="inline-flex items-center justify-center p-2 bg-gradient-to-br from-emerald-500 to-teal-600 rounded-xl mb-4 shadow-lg shadow-emerald-500/20">
                                <svg class="w-6 h-6 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                                </svg>
                            </div>
                            <h1 class="text-3xl font-black text-gray-900 tracking-tight">Katalog Produk & Satuan</h1>
                            <p class="mt-2 text-sm text-gray-500 max-w-xl">
                                Master Data Produk & Satuan berfungsi sebagai <strong>Gudang Pusat</strong>. Ketika Order Toko (Restock) dilakukan, stok di Gudang Pusat berkurang dan dialokasikan ke Area tujuan.
                            </p>
                        </div>

                        <div class="flex items-center gap-3">
                            <button v-can="['products_create', 'materials_create']" @click="openModal()" class="group relative inline-flex items-center justify-center px-6 py-3 text-sm font-bold text-white transition-all duration-200 bg-gradient-to-r from-emerald-600 to-teal-500 border border-transparent rounded-xl shadow-md hover:shadow-lg hover:from-emerald-500 hover:to-teal-400 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 overflow-hidden cursor-pointer">
                                <span class="absolute inset-0 w-full h-full -mt-1 rounded-lg opacity-30 bg-gradient-to-b from-transparent via-transparent to-black"></span>
                                <svg class="w-5 h-5 mr-2 -ml-1 transition-transform group-hover:rotate-90" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                                </svg>
                                Tambah Produk Baru
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Main Content Area -->
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 relative z-10">
                <!-- Filters -->
                <div class="bg-white p-4 rounded-2xl shadow-sm border border-gray-100 flex flex-col sm:flex-row gap-4 items-center justify-between mb-8">
                    <div class="relative w-full sm:w-96 group">
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400 group-focus-within:text-emerald-500 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                            </svg>
                        </div>
                        <input type="text" v-model="search" @input="debouncedSearch" class="block w-full pl-10 pr-3 py-2.5 border border-gray-200 rounded-xl leading-5 bg-gray-50 placeholder-gray-400 focus:outline-none focus:bg-white focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 sm:text-sm transition-all" placeholder="Cari nama barang, kategori, atau supplier..." />
                    </div>

                    <div class="flex items-center gap-3 w-full sm:w-auto overflow-x-auto pb-1 sm:pb-0">
                        <button @click="setCategory('all')" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition-all whitespace-nowrap', category === 'all' ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600 hover:bg-gray-200']">
                            Semua Kategori
                        </button>
                        <button v-for="cat in categories" :key="cat" @click="setCategory(cat)" :class="['px-4 py-2 rounded-lg text-sm font-semibold transition-all whitespace-nowrap', category === cat ? 'bg-emerald-100 text-emerald-800' : 'bg-gray-100 text-gray-600 hover:bg-gray-200']">
                            {{ cat }}
                        </button>
                    </div>
                </div>

                <!-- Products List -->
                <div v-if="products.data.length > 0" class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="bg-slate-50 border-b border-gray-100">
                                    <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">Nama & Kategori</th>
                                    <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase tracking-wider text-right whitespace-nowrap">Stok Gudang Pusat</th>
                                    <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase tracking-wider whitespace-nowrap">Smart Unit</th>
                                    <th class="px-6 py-4 text-xs font-bold text-slate-500 uppercase tracking-wider text-center whitespace-nowrap">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200">
                                <tr v-for="product in products.data" :key="product.id" class="border-b border-gray-200 last:border-0 hover:bg-slate-50/50 transition-colors group">
                                    <td class="px-6 py-4">
                                        <div class="flex flex-col">
                                            <span class="text-sm font-bold text-gray-900 group-hover:text-emerald-600 transition-colors">{{ product.name }}</span>
                                            <div class="flex items-center gap-2 mt-1.5">
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-100 uppercase tracking-wider">
                                                    {{ product.category || 'Uncategorized' }}
                                                </span>
                                                <span class="text-xs text-gray-500 flex items-center gap-1">
                                                    <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" /></svg>
                                                    {{ product.supplier || '-' }}
                                                </span>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-right">
                                        <div class="flex flex-col items-end justify-center">
                                            <div class="flex items-baseline gap-1">
                                                <span class="text-base font-black text-slate-800">{{ formatNum(Number(product.stock)) }}</span>
                                                <span class="text-[10px] font-bold text-slate-500 uppercase tracking-wider">{{ product.unit }}</span>
                                                <span v-if="formatSecondaryUnit(product, product.stock)" class="text-xs font-semibold text-slate-500 normal-case">
                                                    {{ formatSecondaryUnit(product, product.stock) }}
                                                </span>
                                                <span v-if="getStockStatus(product) === 'empty'" class="text-[9px] font-bold text-rose-700 bg-rose-50 border border-rose-200/60 px-1.5 py-0.2 rounded ml-1">Habis</span>
                                                <span v-else-if="getStockStatus(product) === 'low'" class="text-[9px] font-bold text-amber-700 bg-amber-50 border border-amber-200/60 px-1.5 py-0.2 rounded ml-1">Menipis</span>
                                                <span v-else class="text-[9px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200/60 px-1.5 py-0.2 rounded ml-1">Tersedia</span>
                                            </div>
                                            <div class="flex items-center gap-1.5 mt-1 flex-wrap justify-end">
                                                <div v-if="getOrderedTotal(product) > 0" class="inline-flex items-center gap-1 text-[11px] font-bold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded-md border border-indigo-200/60 shadow-[0_1px_2px_rgba(0,0,0,0.02)] cursor-help" :title="getOrderedTooltip(product)">
                                                    <span class="text-indigo-500 font-normal">Di-Order:</span>
                                                    <span>{{ formatNum(getOrderedTotal(product)) }}</span>
                                                    <span class="text-[9px] uppercase font-bold text-indigo-400">{{ product.unit }}</span>
                                                    <span v-if="formatSecondaryUnit(product, getOrderedTotal(product))" class="text-[10px] font-normal text-indigo-500">
                                                        {{ formatSecondaryUnit(product, getOrderedTotal(product)) }}
                                                    </span>
                                                </div>
                                                <div v-if="getAreaStockTotal(product) > 0" class="inline-flex items-center gap-1 text-[11px] font-bold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-md border border-blue-200/60 shadow-[0_1px_2px_rgba(0,0,0,0.02)] cursor-help" :title="getAreaStockTooltip(product)">
                                                    <span class="text-blue-500 font-normal">Sisa Cabang:</span>
                                                    <span>{{ formatNum(getAreaStockTotal(product)) }}</span>
                                                    <span class="text-[9px] uppercase font-bold text-blue-400">{{ product.unit }}</span>
                                                    <span v-if="formatSecondaryUnit(product, getAreaStockTotal(product))" class="text-[10px] font-normal text-blue-500">
                                                        {{ formatSecondaryUnit(product, getAreaStockTotal(product)) }}
                                                    </span>
                                                </div>
                                                <div class="inline-flex items-center gap-1 text-[11px] text-slate-500 bg-slate-50 px-2 py-0.5 rounded-md border border-slate-200/60 shadow-[0_1px_2px_rgba(0,0,0,0.02)]" :title="'Stok Masuk Awal Katalog: ' + formatNum(getInitialStock(product)) + ' ' + product.unit + ' | Sisa Pusat = Awal (' + formatNum(getInitialStock(product)) + ') - Di-Order (' + formatNum(getOrderedTotal(product)) + ')'">
                                                    <span class="text-slate-400 font-normal">Awal:</span>
                                                    <span class="font-bold text-slate-700">{{ formatNum(getInitialStock(product)) }}</span>
                                                    <span class="text-[9px] uppercase font-bold text-slate-400">{{ product.unit }}</span>
                                                    <span v-if="formatSecondaryUnit(product, getInitialStock(product))" class="text-[10px] font-normal text-slate-400">
                                                        {{ formatSecondaryUnit(product, getInitialStock(product)) }}
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        <div class="flex items-center gap-1.5" :class="formatSmartUnit(product).includes('Standar') ? 'text-slate-400' : 'text-emerald-600'">
                                            <svg v-if="!formatSmartUnit(product).includes('Standar')" class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                            <span class="text-xs font-medium leading-snug" :class="formatSmartUnit(product).includes('Standar') ? 'text-slate-400' : 'text-slate-600'" v-html="formatSmartUnit(product)"></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <button @click="viewProduct(product)" class="p-2 text-gray-400 hover:text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors inline-flex items-center justify-center cursor-pointer" title="Lihat Produk">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                                            </button>
                                            <button v-can="['products_edit', 'materials_edit']" @click="openModal(product)" class="p-2 text-gray-400 hover:text-blue-600 hover:bg-blue-50 rounded-lg transition-colors inline-flex items-center justify-center cursor-pointer" title="Edit Produk">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" /></svg>
                                            </button>
                                            <button v-can="['products_delete', 'materials_delete']" @click="deleteProductDirect(product)" class="p-2 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors inline-flex items-center justify-center cursor-pointer" title="Hapus Produk">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Empty State -->
                <div v-else class="text-center py-24 px-6 bg-white rounded-3xl border border-gray-100 border-dashed shadow-sm">
                    <div class="inline-flex items-center justify-center w-20 h-20 rounded-full bg-slate-50 mb-6 border border-slate-100">
                        <svg class="w-10 h-10 text-slate-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                        </svg>
                    </div>
                    <h3 class="text-xl font-bold text-gray-900 mb-2">Belum ada data produk</h3>
                    <p class="text-gray-500 max-w-sm mx-auto mb-8">Katalog Anda masih kosong atau tidak ada produk yang cocok dengan pencarian.</p>
                    <button v-can="['products_create', 'materials_create']" @click="openModal()" class="inline-flex items-center justify-center px-6 py-3 text-sm font-bold text-emerald-700 bg-emerald-100 rounded-xl hover:bg-emerald-200 transition-colors cursor-pointer">
                        <svg class="w-5 h-5 mr-2 -ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" />
                        </svg>
                        Buat Produk Pertama
                    </button>
                </div>

                <!-- Pagination -->
                <div v-if="products.links && products.links.length > 3" class="mt-8 flex justify-center">
                    <div class="inline-flex bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                        <template v-for="(link, k) in products.links" :key="k">
                            <div v-if="link.url === null" class="px-4 py-2 text-sm text-gray-400 border-r border-gray-100 last:border-0 bg-gray-50" v-html="link.label"></div>
                            <Link v-else :href="link.url" :class="['px-4 py-2 text-sm border-r border-gray-100 last:border-0 transition-colors hover:bg-emerald-50 hover:text-emerald-600', link.active ? 'bg-emerald-50 text-emerald-700 font-bold' : 'text-gray-600']" v-html="link.label" preserve-state preserve-scroll></Link>
                        </template>
                    </div>
                </div>
            </div>
        </div>

        <!-- Create/Edit Modal -->
        <Dialog :open="isModalOpen" @close="closeModal" class="relative z-50">
            <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-sm" aria-hidden="true" />
            <div class="fixed inset-0 flex items-center justify-center p-4">
                <DialogPanel class="w-full max-w-2xl bg-white rounded-3xl shadow-2xl overflow-hidden transform transition-all">
                    <!-- Modal Header -->
                    <div class="px-6 py-4 border-b border-gray-100 bg-gray-50/50 flex items-center justify-between">
                        <DialogTitle class="text-lg font-black text-gray-900 flex items-center gap-2">
                            <div class="p-1.5 bg-emerald-100 rounded-lg text-emerald-600">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v6m0 0v6m0-6h6m-6 0H6" v-if="!form.id" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" v-else />
                                </svg>
                            </div>
                            {{ form.id ? 'Edit Data Produk' : 'Tambah Produk Baru' }}
                        </DialogTitle>
                        <button @click="closeModal" class="p-2 text-gray-400 hover:text-red-500 hover:bg-red-50 rounded-xl transition-colors">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <form @submit.prevent="submitForm">
                        <div class="p-6 max-h-[70vh] overflow-y-auto">
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Basic Info -->
                                <div class="col-span-1 md:col-span-2">
                                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4 border-b border-slate-100 pb-2">Informasi Dasar</h4>
                                    <div class="space-y-4">
                                        <div>
                                            <label class="block text-sm font-bold text-gray-700 mb-1">Nama Barang / Material <span class="text-red-500">*</span></label>
                                            <div class="relative">
                                                <input 
                                                    type="text" 
                                                    v-model="form.name" 
                                                    @input="handleNameInput"
                                                    class="w-full px-4 py-2 border rounded-xl focus:ring-2 transition-all" 
                                                    :class="existingProductMatch ? 'border-amber-400 bg-amber-50/20 focus:ring-amber-500' : 'border-gray-200 focus:ring-emerald-500 bg-white'"
                                                    placeholder="Contoh: Kabel Drop Core 1 Core" 
                                                    required
                                                />
                                                <span v-if="isCheckingDuplicate" class="absolute right-3 top-2.5 text-xs text-gray-400 flex items-center gap-1">
                                                    <svg class="animate-spin h-4 w-4 text-amber-500" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                                </span>
                                            </div>
                                            <p v-if="form.id" class="text-[11px] text-emerald-700 font-medium mt-1 flex items-center gap-1">
                                                <span>✓</span>
                                                <span>Jika nama diubah sama persis dengan material yang sudah ada, sistem akan otomatis menimpa dan menyatukan riwayat stoknya.</span>
                                            </p>
                                            <div v-if="form.errors.name" class="text-xs text-red-500 mt-1">{{ form.errors.name }}</div>

                                            <!-- CARD DETEKSI CERDAS PRODUK SAMA & PERBEDAAN HARGA -->
                                            <div v-if="existingProductMatch && !form.id" class="mt-3 p-4 bg-gradient-to-br from-amber-50/90 via-orange-50/40 to-white border-2 border-amber-300 rounded-2xl shadow-sm text-xs space-y-3 animate-fade-in">
                                                <div class="flex items-start justify-between gap-2">
                                                    <div class="flex items-center gap-2">
                                                        <span class="w-6 h-6 rounded-lg bg-amber-500 text-white flex items-center justify-center font-bold text-xs shrink-0 shadow-xs">💡</span>
                                                        <div>
                                                            <strong class="text-amber-950 font-bold text-xs">Produk dengan nama ini sudah terdaftar di sistem!</strong>
                                                            <p class="text-[11px] text-amber-800">Sistem mendeteksi data produk lama dengan rincian harga &amp; stok berikut:</p>
                                                        </div>
                                                    </div>
                                                    <span class="px-2 py-0.5 rounded-full bg-amber-200/80 text-amber-900 font-mono text-[10px] font-bold">
                                                        ID: #{{ existingProductMatch.id }}
                                                    </span>
                                                </div>

                                                <!-- Data Bandingan Lama -->
                                                <div class="grid grid-cols-3 gap-2 p-2.5 rounded-xl bg-white/95 border border-amber-200 text-[11px] shadow-2xs">
                                                    <div>
                                                        <span class="text-gray-500 block text-[10px]">Stok Saat Ini:</span>
                                                        <strong class="text-gray-900 font-bold">{{ formatNum(existingProductMatch.stock) }} {{ existingProductMatch.unit }}</strong>
                                                    </div>
                                                    <div>
                                                        <span class="text-gray-500 block text-[10px]">Harga Modal Lama:</span>
                                                        <strong class="text-gray-900 font-bold">Rp {{ formatNum(existingProductDisplayPrice) }}</strong>
                                                    </div>
                                                    <div>
                                                        <span class="text-gray-500 block text-[10px]">Harga Jual Lama:</span>
                                                        <strong class="text-gray-900 font-bold">Rp {{ formatNum(existingProductDisplaySelling) }}</strong>
                                                    </div>
                                                </div>

                                                <!-- Pilihan Penanganan Cerdas -->
                                                <div class="space-y-1.5 pt-1">
                                                    <label class="block text-[11px] font-bold uppercase tracking-wider text-amber-900">Pilih Cara Penanganan Harga &amp; Stok:</label>
                                                    
                                                    <div class="space-y-2">
                                                        <!-- Opsi 1: Update Harga Terbaru -->
                                                        <label class="p-2.5 rounded-xl border flex items-start gap-2.5 cursor-pointer transition"
                                                            :class="form.duplicate_action === 'merge_update_price' ? 'border-amber-500 bg-amber-100/40 ring-2 ring-amber-400/30' : 'border-gray-200 bg-white hover:border-amber-300'">
                                                            <input type="radio" v-model="form.duplicate_action" value="merge_update_price" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                                                            <div class="flex-1">
                                                                <div class="font-bold text-gray-900 flex items-center justify-between">
                                                                    <span>1. Gabungkan Stok &amp; Gunakan Harga Baru</span>
                                                                    <span class="text-[10px] text-emerald-700 bg-emerald-50 px-1.5 py-0.2 rounded font-semibold border border-emerald-200">Harga Terkini</span>
                                                                </div>
                                                                <p class="text-[11px] text-gray-600 mt-0.5 leading-snug">
                                                                    Stok lama ({{ formatNum(existingProductMatch.stock) }}) + stok baru ({{ formatNum(form.stock || 0) }}) akan disatukan. Harga modal di katalog otomatis diperbarui ke <strong>Rp {{ formatNum(form.price_per_unit) }}</strong>.
                                                                </p>
                                                            </div>
                                                        </label>

                                                        <!-- Opsi 2: Hitung Harga Rata-Rata (Moving Average Cost) -->
                                                        <label class="p-2.5 rounded-xl border flex items-start gap-2.5 cursor-pointer transition"
                                                            :class="form.duplicate_action === 'merge_average_price' ? 'border-amber-500 bg-amber-100/40 ring-2 ring-amber-400/30' : 'border-gray-200 bg-white hover:border-amber-300'">
                                                            <input type="radio" v-model="form.duplicate_action" value="merge_average_price" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                                                            <div class="flex-1">
                                                                <div class="font-bold text-gray-900 flex items-center justify-between">
                                                                    <span>2. Gabungkan Stok &amp; Hitung Harga Rata-Rata (Moving Average)</span>
                                                                    <span class="text-[10px] text-indigo-700 bg-indigo-50 px-1.5 py-0.2 rounded font-semibold border border-indigo-200">&asymp; Rp {{ formatNum(calculatedAveragePrice) }}</span>
                                                                </div>
                                                                <p class="text-[11px] text-gray-600 mt-0.5 leading-snug">
                                                                    Sistem menghitung rata-rata HPP modal berdasarkan bobot stok lama dan stok baru. HPP modal otomatis menjadi <strong>Rp {{ formatNum(calculatedAveragePrice) }} / {{ existingPriceUnitLabel }}</strong>.
                                                                </p>
                                                            </div>
                                                        </label>

                                                        <!-- Opsi 3: Buat Varian / Batch Baru -->
                                                        <label class="p-2.5 rounded-xl border flex items-start gap-2.5 cursor-pointer transition"
                                                            :class="form.duplicate_action === 'create_variant' ? 'border-amber-500 bg-amber-100/40 ring-2 ring-amber-400/30' : 'border-gray-200 bg-white hover:border-amber-300'">
                                                            <input type="radio" v-model="form.duplicate_action" value="create_variant" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                                                            <div class="flex-1">
                                                                <div class="font-bold text-gray-900 flex items-center justify-between">
                                                                    <span>3. Simpan Sebagai Varian / Batch Baru (Pisah Produk)</span>
                                                                    <span class="text-[10px] text-blue-700 bg-blue-50 px-1.5 py-0.2 rounded font-semibold border border-blue-200">SKU Terpisah</span>
                                                                </div>
                                                                <p class="text-[11px] text-gray-600 mt-0.5 leading-snug">
                                                                    Jika merk, kualitas, atau batch berbeda dan ingin dicatat terpisah tanpa mencampur stok lama.
                                                                </p>

                                                                <!-- Input Pembeda Varian jika opsi 3 dipilih -->
                                                                <div v-if="form.duplicate_action === 'create_variant'" class="mt-2.5 pt-2 border-t border-amber-200/80">
                                                                    <label class="block text-[11px] font-bold text-gray-700 mb-1">Keterangan Varian / Batch Pembeda:</label>
                                                                    <div class="flex gap-2">
                                                                        <input 
                                                                            type="text" 
                                                                            v-model="form.variant_suffix" 
                                                                            class="w-full px-3 py-1.5 text-xs border border-gray-300 rounded-lg focus:ring-2 focus:ring-amber-500 bg-white font-medium" 
                                                                            placeholder="Contoh: Batch 2 / Merk B / Import"
                                                                            required
                                                                        />
                                                                    </div>
                                                                    <div class="mt-1 text-[10px] text-gray-500">
                                                                        Nama produk akan disimpan sebagai: <strong class="text-gray-800">{{ form.name }} ({{ form.variant_suffix || 'Nama Varian' }})</strong>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </label>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="grid grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-sm font-bold text-gray-700 mb-1">Kategori <span class="text-red-500">*</span></label>
                                                <div v-if="!isNewCategory">
                                                    <select v-model="form.category" @change="checkNewCategory" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all" required>
                                                        <option value="" disabled>Pilih Kategori...</option>
                                                        <option v-for="cat in categoriesWithSpecial" :key="cat" :value="cat">{{ cat }}</option>
                                                        <option value="new_category_option" class="font-bold text-emerald-600">+ Tambah Kategori Baru...</option>
                                                    </select>
                                                </div>
                                                <div v-else class="flex gap-2">
                                                    <input type="text" v-model="form.category" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all" placeholder="Ketik kategori baru..." required autofocus />
                                                    <button type="button" @click="cancelNewCategory" class="px-3 py-2 bg-gray-100 border border-gray-300 text-gray-600 rounded-xl text-sm font-medium hover:bg-gray-200 transition-colors">
                                                        Batal
                                                    </button>
                                                </div>
                                                <div v-if="form.errors.category" class="text-xs text-red-500 mt-1">{{ form.errors.category }}</div>
                                            </div>
                                            <div>
                                                <label class="block text-sm font-bold text-gray-700 mb-1">Supplier / Merk</label>
                                                <input type="text" v-model="form.supplier" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 transition-all" placeholder="Contoh: ZTE / FiberStar">
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Specialized Unit Configs based on Category -->
                                <div class="col-span-1 md:col-span-2">
                                    
                                    <!-- Kalkulator Kabel (Khusus Kabel & Patchcord) -->
                                    <div v-if="['Kabel', 'Patchcord'].includes(form.category)" class="bg-blue-50/50 rounded-2xl border border-blue-200 overflow-hidden shadow-sm">
                                        <div class="bg-blue-100/50 px-5 py-3 border-b border-blue-200 flex items-center gap-2">
                                            <svg class="w-4 h-4 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                            <h4 class="text-sm font-bold text-blue-800">Kalkulator Kabel (Roll ↔ Meter)</h4>
                                        </div>
                                        <div class="p-5">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Meter per Roll</label>
                                                    <input type="number" step="0.01" v-model="form.meter_per_roll" @input="recalcCableFromRolls" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">{{ form.id ? 'Jumlah Roll Saat Ini' : 'Jumlah Roll (Stok Awal)' }}</label>
                                                    <input type="number" step="0.01" v-model="initialRolls" @input="recalcCableFromRolls" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 bg-white" placeholder="0">
                                                    <p class="text-[10px] text-gray-400 mt-1">Masukkan jumlah <b>Roll</b> (bukan meter).</p>
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Modal (per roll)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.price_per_unit" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Jual (per roll)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.selling_price" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-blue-500 bg-white" placeholder="0">
                                                </div>
                                            </div>

                                            <div class="mt-4 pt-3 border-t border-blue-100 flex items-center justify-between">
                                                <label class="text-xs font-bold text-gray-700">Atau Langsung Input Total Meter:</label>
                                                <div class="relative w-44">
                                                    <input type="number" step="0.01" min="0" v-model="form.stock" @input="recalcCableFromMeters" class="w-full pl-3 pr-10 py-1.5 text-xs font-bold border border-blue-300 rounded-lg focus:ring-2 focus:ring-blue-500 bg-white" placeholder="Contoh: 500">
                                                    <span class="absolute inset-y-0 right-0 pr-2 flex items-center text-[10px] font-bold text-blue-500 pointer-events-none">Meter</span>
                                                </div>
                                            </div>

                                            <div v-if="(Number(form.meter_per_roll) || 0) * (Number(initialRolls) || 0) >= 10000" class="mt-3 p-3 bg-amber-50 border border-amber-300 rounded-xl text-xs text-amber-800 font-medium flex items-start gap-2">
                                                <span class="text-base leading-none">⚠️</span>
                                                <div>
                                                    <strong class="text-amber-900">Perhatian Angka Stok Sangat Besar:</strong>
                                                    <p class="text-[11px] mt-0.5">Total stok terhitung <b>{{ formatNum((Number(form.meter_per_roll) || 0) * (Number(initialRolls) || 0)) }} Meter</b> (setara <b>{{ initialRolls }} Roll</b>). Pastikan Anda tidak salah memasukkan panjang meter ke kolom "Jumlah Roll".</p>
                                                </div>
                                            </div>

                                            <div class="flex items-center justify-between rounded-xl bg-white border border-blue-200 px-4 py-2.5 mt-5">
                                                <span class="text-sm text-gray-600">Total Stok:</span>
                                                <div class="text-right">
                                                    <span class="text-base font-black text-blue-700">{{ formatNum(form.stock) }} Meter</span>
                                                    <span class="text-xs text-blue-500 font-bold ml-1.5">({{ formatNum(initialRolls) }} Roll)</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Kalkulator Isolasi (Pcs ↔ CM) -->
                                    <div v-else-if="isIsolasi" class="bg-amber-50/50 rounded-2xl border border-amber-200 overflow-hidden shadow-sm">
                                        <div class="bg-amber-100/50 px-5 py-3 border-b border-amber-200 flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <svg class="w-4 h-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                                <h4 class="text-sm font-bold text-amber-800">Kalkulator Isolasi (Pcs ↔ Cm)</h4>
                                            </div>
                                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-white text-amber-700 border border-amber-200">Satuan stok: CM</span>
                                        </div>
                                        <div class="p-5 space-y-4">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Cm per Pcs</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.cm_per_pcs" @input="recalcIsolasiStock" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">{{ form.id ? 'Jumlah Pcs Saat Ini' : 'Jumlah Pcs (Stok Awal)' }}</label>
                                                    <input type="number" step="0.01" min="0" v-model="initialPacks" @input="recalcIsolasiStock" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Modal (per pcs)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.price_per_unit" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Jual (per pcs)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.selling_price" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-amber-500 bg-white" placeholder="0">
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between rounded-xl bg-white border border-amber-200 px-4 py-2.5">
                                                <span class="text-sm text-gray-600">Total Stok:</span>
                                                <span class="text-base font-black text-amber-700">{{ formatNum((Number(initialPacks) || 0) * (Number(form.cm_per_pcs) || 0)) }} CM</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Kalkulator Klem (Bungkus ↔ Pcs) -->
                                    <div v-else-if="isKlem" class="bg-indigo-50/50 rounded-2xl border border-indigo-200 overflow-hidden shadow-sm">
                                        <div class="bg-indigo-100/50 px-5 py-3 border-b border-indigo-200 flex items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/></svg>
                                                <h4 class="text-sm font-bold text-indigo-800">Kalkulator Klem (Bungkus ↔ Pcs)</h4>
                                            </div>
                                            <span class="text-[11px] font-bold px-2 py-0.5 rounded-full bg-white text-indigo-700 border border-indigo-200">Satuan stok: PCS</span>
                                        </div>
                                        <div class="p-5 space-y-4">
                                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Isi Pcs per Bungkus <span class="text-red-500">*</span></label>
                                                    <input type="number" step="1" min="1" v-model="form.pcs_per_pack" @input="recalcKlemStock" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white" placeholder="Cth: 50" required>
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">{{ form.id ? 'Jumlah Bungkus Saat Ini' : 'Jumlah Bungkus (Stok Awal)' }}</label>
                                                    <input type="number" step="0.01" min="0" v-model="initialBungkus" @input="recalcKlemStock" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white" placeholder="0">
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Modal (per bungkus)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.price_per_unit" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white" placeholder="0">
                                                    <p v-if="Number(form.pcs_per_pack) > 0 && Number(form.price_per_unit) > 0" class="text-[11px] text-gray-400 mt-1">
                                                        &asymp; Rp {{ formatNum(Math.round(Number(form.price_per_unit) / Number(form.pcs_per_pack))) }} / pcs
                                                    </p>
                                                </div>
                                                <div>
                                                    <label class="block text-sm font-bold text-gray-700 mb-1">Harga Jual (per bungkus)</label>
                                                    <input type="number" step="0.01" min="0" v-model="form.selling_price" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-indigo-500 bg-white" placeholder="0">
                                                    <p v-if="Number(form.pcs_per_pack) > 0 && Number(form.selling_price) > 0" class="text-[11px] text-gray-400 mt-1">
                                                        &asymp; Rp {{ formatNum(Math.round(Number(form.selling_price) / Number(form.pcs_per_pack))) }} / pcs
                                                    </p>
                                                </div>
                                            </div>
                                            <div class="flex items-center justify-between rounded-xl bg-white border border-indigo-200 px-4 py-2.5">
                                                <span class="text-sm text-gray-600">Total Stok:</span>
                                                <span class="text-base font-black text-indigo-700">{{ formatNum((Number(initialBungkus) || 0) * (Number(form.pcs_per_pack) || 0)) }} PCS</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Konfigurasi Satuan Generik (Untuk kategori lain) -->
                                    <div v-else>
                                        <div class="flex flex-col md:flex-row gap-4 mb-4">
                                            <div class="w-full md:w-1/3">
                                                <label class="block text-sm font-bold text-gray-700 mb-1">Satuan Pemakaian <span class="text-red-500">*</span></label>
                                                <select v-model="form.unit" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 bg-white" required>
                                                    <option value="pcs">Pcs (Satuan utuh)</option>
                                                    <option value="meter">Meter</option>
                                                    <option value="cm">Centimeter (CM)</option>
                                                    <option value="pack">Pack</option>
                                                    <option value="roll">Roll</option>
                                                </select>
                                            </div>
                                            <div v-if="form.id" class="w-full md:w-1/3">
                                                <label class="block text-sm font-bold text-gray-700 mb-1">Stok Awal ({{ form.unit }})</label>
                                                <input type="number" step="0.01" v-model="form.initial_stock" @input="syncStockFromInitial" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 bg-white" placeholder="0">
                                            </div>
                                            <div :class="['w-full', form.id ? 'md:w-1/3' : 'md:w-2/3']">
                                                <label class="block text-sm font-bold text-gray-700 mb-1">{{ form.id ? 'Sisa Stok Saat Ini' : 'Stok Awal' }} ({{ form.unit }})</label>
                                                <input type="number" step="0.01" v-model="form.stock" @input="syncInitialFromStock" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 bg-white" placeholder="0">
                                            </div>
                                        </div>

                                        <!-- Konfigurasi Pack Khusus Aksesoris/Klem/Konektor dll -->
                                        <div v-if="isPackCategory">
                                            <h4 class="text-xs font-bold text-emerald-600 uppercase tracking-wider mb-4 border-b border-emerald-100 pb-2 flex items-center gap-1">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z" /></svg>
                                                Konfigurasi Satuan Cerdas (Smart Unit)
                                            </h4>
                                            
                                            <div class="bg-emerald-50/50 rounded-2xl p-5 border border-emerald-100 space-y-4">
                                                <p class="text-xs text-emerald-700 font-medium">Jika barang ini dibeli dalam bentuk paketan besar (Pack), tentukan nilai konversinya agar saat Order Toko, sistem otomatis memecahnya menjadi Base Unit.</p>
                                                
                                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mt-2">
                                                    <div>
                                                        <label class="block text-xs font-bold text-gray-600 mb-1">Jika beli per PACK</label>
                                                        <div class="relative">
                                                            <input type="number" step="0.01" v-model="form.pcs_per_pack" class="w-full pl-3 pr-16 py-2 text-sm border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 bg-white" placeholder="Cth: 50">
                                                            <div class="absolute inset-y-0 right-0 flex items-center pr-3 pointer-events-none">
                                                                <span class="text-xs font-bold text-gray-400">Pcs</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <!-- Pricing & Status -->
                                <div class="col-span-1 md:col-span-2 mt-4">
                                    <h4 class="text-xs font-bold text-slate-400 uppercase tracking-wider mb-4 border-b border-slate-100 pb-2">Manajemen Harga & Status</h4>
                                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                                        <div v-if="!isIsolasi && !isKlem && !['Kabel', 'Patchcord'].includes(form.category)">
                                            <label class="block text-sm font-bold text-gray-700 mb-1">Harga Modal / Beli</label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">Rp</span>
                                                </div>
                                                <input type="number" step="0.01" v-model="form.price_per_unit" class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 transition-all bg-white" placeholder="0">
                                            </div>
                                        </div>
                                        <div v-if="!isIsolasi && !isKlem && !['Kabel', 'Patchcord'].includes(form.category)">
                                            <label class="block text-sm font-bold text-gray-700 mb-1">Harga Jual</label>
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none">
                                                    <span class="text-gray-500 sm:text-sm">Rp</span>
                                                </div>
                                                <input type="number" step="0.01" v-model="form.selling_price" class="w-full pl-10 pr-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 transition-all bg-white" placeholder="0">
                                            </div>
                                        </div>
                                        <div class="flex items-end pb-2">
                                            <label class="flex items-center cursor-pointer">
                                                <div class="relative">
                                                    <input type="checkbox" v-model="form.is_active" class="sr-only">
                                                    <div :class="['block w-10 h-6 rounded-full transition-colors', form.is_active ? 'bg-emerald-500' : 'bg-gray-300']"></div>
                                                    <div :class="['dot absolute left-1 top-1 bg-white w-4 h-4 rounded-full transition-transform', form.is_active ? 'transform translate-x-4' : '']"></div>
                                                </div>
                                                <div class="ml-3 text-sm font-bold text-gray-700">
                                                    Produk Aktif
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                <!-- Device Configuration (Tampil jika kategori berkaitan dengan perangkat) -->
                                <div v-if="['ONT', 'Router', 'Switch', 'OLT'].includes(form.category)" class="col-span-1 md:col-span-2 mt-4">
                                    <h4 class="text-xs font-bold text-blue-600 uppercase tracking-wider mb-4 border-b border-blue-100 pb-2 flex items-center gap-1">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 3v2m6-2v2M9 19v2m6-2v2M5 9H3m2 6H3m18-6h-2m2 6h-2M7 19h10a2 2 0 002-2V7a2 2 0 00-2-2H7a2 2 0 00-2 2v10a2 2 0 002 2zM9 9h6v6H9V9z" /></svg>
                                        Konfigurasi Perangkat Lanjutan
                                    </h4>
                                    
                                    <div class="bg-blue-50/50 rounded-2xl p-5 border border-blue-100">
                                        <p class="text-xs text-blue-700 leading-relaxed mb-4">
                                            Aktifkan fitur ini jika perangkat memerlukan pencatatan Serial Number (S/N) atau MAC Address saat transaksi (stok masuk/keluar) maupun saat instalasi pelanggan.
                                        </p>
                                        
                                        <div class="flex flex-col sm:flex-row gap-6">
                                            <label class="flex items-center cursor-pointer group">
                                                <div class="relative">
                                                    <input type="checkbox" v-model="form.requires_sn" class="sr-only">
                                                    <div :class="['block w-12 h-7 rounded-full transition-colors', form.requires_sn ? 'bg-blue-600' : 'bg-gray-300']"></div>
                                                    <div :class="['dot absolute left-1 top-1 bg-white w-5 h-5 rounded-full transition-transform', form.requires_sn ? 'transform translate-x-5' : '']"></div>
                                                </div>
                                                <div class="ml-3">
                                                    <span class="block text-sm font-bold text-gray-800">Wajib Serial Number (S/N)</span>
                                                    <span class="block text-xs text-gray-500">Lacak SN tiap unit</span>
                                                </div>
                                            </label>

                                            <label class="flex items-center cursor-pointer group">
                                                <div class="relative">
                                                    <input type="checkbox" v-model="form.requires_mac" class="sr-only">
                                                    <div :class="['block w-12 h-7 rounded-full transition-colors', form.requires_mac ? 'bg-blue-600' : 'bg-gray-300']"></div>
                                                    <div :class="['dot absolute left-1 top-1 bg-white w-5 h-5 rounded-full transition-transform', form.requires_mac ? 'transform translate-x-5' : '']"></div>
                                                </div>
                                                <div class="ml-3">
                                                    <span class="block text-sm font-bold text-gray-800">Wajib MAC Address</span>
                                                    <span class="block text-xs text-gray-500">Lacak MAC tiap unit</span>
                                                </div>
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="col-span-1 md:col-span-2 mt-4">
                                    <label class="block text-sm font-bold text-gray-700 mb-1">Keterangan / Catatan Tambahan</label>
                                    <textarea v-model="form.description" rows="2" class="w-full px-4 py-2 border border-gray-200 rounded-xl focus:ring-2 focus:ring-emerald-500 transition-all"></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 bg-gray-50/80 border-t border-gray-100 flex items-center justify-between rounded-b-3xl">
                            <button v-if="form.id" v-can="['products_delete', 'materials_delete']" type="button" @click="confirmDelete" class="text-sm font-bold text-red-600 hover:text-red-700 hover:bg-red-50 px-4 py-2 rounded-xl transition-colors cursor-pointer">
                                Hapus Produk
                            </button>
                            <div v-else></div>
                            
                            <div class="flex items-center gap-3">
                                <button type="button" @click="closeModal" class="px-5 py-2.5 text-sm font-bold text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-gray-200 transition-colors">
                                    Batal
                                </button>
                                <button type="submit" :disabled="form.processing" class="inline-flex items-center justify-center px-6 py-2.5 text-sm font-bold text-white transition-all bg-emerald-600 border border-transparent rounded-xl shadow-sm hover:bg-emerald-700 focus:outline-none focus:ring-2 focus:ring-offset-2 focus:ring-emerald-500 disabled:opacity-50 disabled:cursor-not-allowed">
                                    <svg v-if="form.processing" class="w-4 h-4 mr-2 -ml-1 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                    {{ form.id ? 'Simpan Perubahan' : 'Tambahkan Produk' }}
                                </button>
                            </div>
                        </div>
                    </form>
                </DialogPanel>
            </div>
        </Dialog>
    </AppLayout>
</template>

<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import { Dialog, DialogPanel, DialogTitle } from '@headlessui/vue';
import axios from 'axios';

import { debounce } from 'lodash';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    products: Object,
    categories: Array,
    areas: {
        type: Array,
        default: () => []
    },
    filters: Object,
});

const search = ref(props.filters.search || '');
const category = ref(props.filters.category || 'all');
const isNewCategory = ref(false);
const initialRolls = ref(0);
const initialPacks = ref(0);
const initialBungkus = ref(0);
const editingOrderedTotal = ref(0);

const syncInitialFromStock = () => {
    if (form.id) {
        const curStock = Math.max(0, Number(form.stock) || 0);
        form.initial_stock = parseFloat((curStock + editingOrderedTotal.value).toFixed(2));
    }
};

const syncStockFromInitial = () => {
    if (form.id) {
        const curInit = Math.max(0, Number(form.initial_stock) || 0);
        form.stock = parseFloat(Math.max(0, curInit - editingOrderedTotal.value).toFixed(2));
    }
};

const recalcCableFromRolls = () => {
    const mpr = Number(form.meter_per_roll) || 0;
    const rolls = Number(initialRolls.value) || 0;
    form.stock = parseFloat((mpr * rolls).toFixed(2));
    syncInitialFromStock();
};

const recalcCableFromMeters = () => {
    const mpr = Number(form.meter_per_roll) || 0;
    const meters = Number(form.stock) || 0;
    if (mpr > 0) {
        initialRolls.value = parseFloat((meters / mpr).toFixed(2));
    }
    syncInitialFromStock();
};

const recalcIsolasiStock = () => {
    const cpp = Number(form.cm_per_pcs) || 0;
    const pcs = Number(initialPacks.value) || 0;
    if (cpp > 0) {
        form.stock = parseFloat((pcs * cpp).toFixed(2));
        syncInitialFromStock();
    }
};

const recalcKlemStock = () => {
    const ppp = Number(form.pcs_per_pack) || 0;
    const bks = Number(initialBungkus.value) || 0;
    form.stock = ppp > 0 ? parseFloat((bks * ppp).toFixed(2)) : parseFloat(bks.toFixed(2));
    syncInitialFromStock();
};

const categoriesWithSpecial = computed(() => {
    let cats = [...props.categories];
    if (!cats.includes('Isolasi')) cats.push('Isolasi');
    if (!cats.includes('Klem')) cats.push('Klem');
    return cats.sort();
});

const isIsolasiProduct = (cat = '', name = '') => {
    const c = String(cat || '').toLowerCase();
    const n = String(name || '').toLowerCase();
    return c.includes('isolasi') || c.includes('solasi') || n.includes('isolasi') || n.includes('solasi');
};

const isKlemProduct = (cat = '', name = '') => {
    const c = String(cat || '').toLowerCase();
    const n = String(name || '').toLowerCase();
    return c === 'klem' || c === 'paku klem' || c.includes('klem') || n.includes('klem');
};

const isIsolasi = computed(() => isIsolasiProduct(form.category, form.name));

const isKlem = computed(() => isKlemProduct(form.category, form.name));

const getStockStatus = (product) => {
    const stock = Number(product?.stock) || 0;
    if (stock <= 0) return 'empty';

    if (isIsolasiProduct(product?.category, product?.name) && Number(product?.cm_per_pcs) > 0) {
        return (stock / Number(product.cm_per_pcs)) <= 2 ? 'low' : 'ok';
    }
    if (Number(product?.meter_per_roll) > 1 && String(product?.unit || '').toLowerCase() === 'meter') {
        return (stock / Number(product.meter_per_roll)) <= 2 ? 'low' : 'ok';
    }
    if (Number(product?.pcs_per_pack) > 1 && String(product?.unit || '').toLowerCase() === 'pcs') {
        return (stock / Number(product.pcs_per_pack)) <= 2 ? 'low' : 'ok';
    }
    return stock <= 5 ? 'low' : 'ok';
};

const cmPerPack = computed(() => {
    const ppp = Number(form.pcs_per_pack) > 0 ? Number(form.pcs_per_pack) : 1;
    const cpp = Number(form.cm_per_pcs) > 0 ? Number(form.cm_per_pcs) : 0;
    return ppp * cpp;
});

const formatNum = (n) => new Intl.NumberFormat('id-ID').format(n || 0);

const isPackCategory = computed(() => {
    if (!form.category || isKlem.value) return false;
    if (isNewCategory.value) return true;
    const cat = form.category.toLowerCase();
    return ['aksesoris', 'konektor', 'splitter', 'fast', 'adapter'].some(k => cat.includes(k));
});

const checkNewCategory = (e) => {
    if (e.target.value === 'new_category_option') {
        isNewCategory.value = true;
        form.category = '';
    }
};

const cancelNewCategory = () => {
    isNewCategory.value = false;
    form.category = '';
};

const debouncedSearch = debounce(() => {
    router.get('/produk', { search: search.value, category: category.value !== 'all' ? category.value : null }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}, 300);

const setCategory = (cat) => {
    category.value = cat;
    debouncedSearch();
};

const isModalOpen = ref(false);
const isCheckingDuplicate = ref(false);
const existingProductMatch = ref(null);
let checkDebounceTimer = null;

const form = useForm({
    id: null,
    name: '',
    category: '',
    supplier: '',
    unit: 'pcs',
    area_id: '',
    meter_per_roll: null,
    pcs_per_pack: null,
    cm_per_pcs: null,
    stock: null,
    initial_stock: null,
    price_per_unit: 0,
    selling_price: 0,
    is_active: true,
    requires_sn: false,
    requires_mac: false,
    description: '',
    duplicate_action: 'merge_update_price',
    variant_suffix: '',
});

const existingIsIsolasi = computed(() => {
    if (!existingProductMatch.value) return false;
    return isIsolasiProduct(existingProductMatch.value.category, existingProductMatch.value.name)
        && Number(existingProductMatch.value.cm_per_pcs) > 0;
});

const existingProductDisplayPrice = computed(() => {
    if (!existingProductMatch.value) return 0;
    const raw = Number(existingProductMatch.value.price_per_unit) || 0;
    return existingIsIsolasi.value ? Math.round(raw * Number(existingProductMatch.value.cm_per_pcs)) : raw;
});

const existingProductDisplaySelling = computed(() => {
    if (!existingProductMatch.value) return 0;
    const raw = Number(existingProductMatch.value.selling_price) || 0;
    return existingIsIsolasi.value ? Math.round(raw * Number(existingProductMatch.value.cm_per_pcs)) : raw;
});

const existingPriceUnitLabel = computed(() => {
    if (!existingProductMatch.value) return '';
    if (existingIsIsolasi.value) return 'Pcs';
    if (Number(existingProductMatch.value.meter_per_roll) > 1 && String(existingProductMatch.value.unit || '').toLowerCase() === 'meter') return 'Roll';
    if (isKlemProduct(existingProductMatch.value.category, existingProductMatch.value.name) && Number(existingProductMatch.value.pcs_per_pack) > 1) return 'Bungkus';
    return existingProductMatch.value.unit || 'Unit';
});

const calculatedAveragePrice = computed(() => {
    if (!existingProductMatch.value) return 0;
    const oldStock = Math.max(0, Number(existingProductMatch.value.stock) || 0);
    const oldPrice = existingProductDisplayPrice.value;
    const newStock = Math.max(0, Number(form.stock) || 0);
    const newPrice = Number(form.price_per_unit) || 0;

    const totalStock = oldStock + newStock;
    if (totalStock <= 0) return newPrice || oldPrice;
    const totalVal = (oldStock * oldPrice) + (newStock * newPrice);
    return Math.round(totalVal / totalStock);
});

const handleNameInput = () => {
    if (form.id) {
        existingProductMatch.value = null;
        return;
    }
    clearTimeout(checkDebounceTimer);
    const name = (form.name || '').trim();
    if (name.length < 2) {
        existingProductMatch.value = null;
        isCheckingDuplicate.value = false;
        return;
    }

    isCheckingDuplicate.value = true;
    checkDebounceTimer = setTimeout(async () => {
        try {
            const res = await axios.get(route('produk.check-duplicate'), {
                params: { name: form.name.trim(), exclude_id: form.id }
            });
            if (res.data.exists && res.data.product) {
                existingProductMatch.value = res.data.product;
                if (!form.variant_suffix) {
                    form.variant_suffix = 'Batch ' + new Date().toLocaleDateString('id-ID');
                }
            } else {
                existingProductMatch.value = null;
            }
        } catch (e) {
            console.error('Failed to check duplicate product', e);
        } finally {
            isCheckingDuplicate.value = false;
        }
    }, 350);
};

const getInitialStock = (product) => {
    if (product.initial_stock !== null && product.initial_stock !== undefined && product.initial_stock !== '') {
        return Number(product.initial_stock);
    }
    return Number(product.stock) || 0;
};

const getOrderedTotal = (product) => {
    return Number(product.ordered_total) || 0;
};

const getOrderedTooltip = (product) => {
    const ordered = getOrderedTotal(product);
    const poCount = Number(product.po_count) || 0;
    const awal = getInitialStock(product);
    const sisa = Number(product.stock) || 0;
    return `Total eksak keluar via ${poCount} transaksi Order Toko (PO): ${formatNum(ordered)} ${product.unit}. Perhitungan murni: Awal (${formatNum(awal)}) - Di-Order (${formatNum(ordered)}) = Sisa Pusat (${formatNum(sisa)}).`;
};

const getAreaStockTotal = (product) => {
    if (!product.stocks || !Array.isArray(product.stocks)) return 0;
    return product.stocks.reduce((acc, s) => acc + (Number(s.stock) || 0), 0);
};

const getAreaAllocatedTotal = (product) => {
    if (!product.stocks || !Array.isArray(product.stocks)) return 0;
    return product.stocks.reduce((acc, s) => acc + (Number(s.initial_stock) || 0), 0);
};

const getAreaUsedTotal = (product) => {
    const allocated = getAreaAllocatedTotal(product);
    const current = getAreaStockTotal(product);
    return Math.max(0, allocated - current);
};

const getTotalPhysicalStock = (product) => {
    const areaTotal = getAreaStockTotal(product);
    const masterStock = Number(product.stock) || 0;
    return masterStock + areaTotal;
};

const getAreaStockTooltip = (product) => {
    if (!product.stocks || !Array.isArray(product.stocks)) return '';
    const activeStocks = product.stocks.filter(s => Number(s.stock) > 0);
    return activeStocks.length > 0
        ? 'Sisa stok fisik di cabang: ' + activeStocks.map(s => `${s.area?.name || 'Cabang'}: ${formatNum(s.stock)} ${product.unit}`).join(', ')
        : 'Stok fisik di cabang saat ini habis (0 ' + product.unit + ')';
};

const formatSecondaryUnit = (material, stockQty) => {
    stockQty = Number(stockQty) || 0;
    if (stockQty <= 0) return '';

    const formatExactOrApprox = (val, label) => {
        const isExact = Math.abs(val - Math.round(val)) < 0.0001;
        if (isExact) {
            return ` (${formatNum(Math.round(val))} ${label})`;
        }
        return ` (~${formatNum(parseFloat(val.toFixed(2)))} ${label})`;
    };

    if (isIsolasiProduct(material.category, material.name)) {
        const cpp = material.cm_per_pcs > 0 ? Number(material.cm_per_pcs) : 0;
        if (cpp > 0 && stockQty >= cpp) {
            return formatExactOrApprox(stockQty / cpp, 'Pcs');
        }
    } else if (Number(material.meter_per_roll) > 1 && (material.unit || '').toLowerCase() === 'meter') {
        const mpr = Number(material.meter_per_roll);
        if (stockQty >= mpr) {
            return formatExactOrApprox(stockQty / mpr, 'Roll');
        }
    } else if (Number(material.pcs_per_pack) > 1 && (material.unit || '').toLowerCase() === 'pcs') {
        const ppp = Number(material.pcs_per_pack);
        if (stockQty >= ppp) {
            const unitLabel = isKlemProduct(material.category, material.name) ? 'Bungkus' : 'Pack';
            return formatExactOrApprox(stockQty / ppp, unitLabel);
        }
    }
    return '';
};

const formatSmartUnit = (product) => {
    let html = [];

    if (isIsolasiProduct(product.category, product.name)) {
        const cpp = product.cm_per_pcs > 0 ? Number(product.cm_per_pcs) : 0;
        return `1 Pcs = <b>${formatNum(cpp)} CM</b>`;
    }
    if (isKlemProduct(product.category, product.name)) {
        const ppp = product.pcs_per_pack > 0 ? Number(product.pcs_per_pack) : 0;
        if (ppp > 0) return `1 Bungkus = <b>${formatNum(ppp)} Pcs</b>`;
    }
    if (Number(product.meter_per_roll) > 1) html.push(`1 Roll = <b>${formatNum(product.meter_per_roll)} M</b>`);
    if (Number(product.pcs_per_pack) > 1) html.push(`1 Pack = <b>${formatNum(product.pcs_per_pack)} Pcs</b>`);
    if (Number(product.cm_per_pcs) > 1) html.push(`1 Pcs = <b>${formatNum(product.cm_per_pcs)} CM</b>`);
    
    if (html.length === 0) return '<span class="text-slate-400">Standar</span>';
    return html.join(' <span class="mx-1 text-slate-300">|</span> ');
};

const openModal = (product = null) => {
    if (product) {
        editingOrderedTotal.value = getOrderedTotal(product);
        form.id = product.id;
        form.name = product.name;
        form.category = product.category;
        form.supplier = product.supplier;
        form.unit = product.unit;
        form.meter_per_roll = product.meter_per_roll ? Number(product.meter_per_roll) : null;
        form.pcs_per_pack = product.pcs_per_pack ? Number(product.pcs_per_pack) : null;
        form.cm_per_pcs = product.cm_per_pcs ? Number(product.cm_per_pcs) : null;
        form.stock = product.stock ? Number(product.stock) : 0;
        form.initial_stock = (product.initial_stock !== null && product.initial_stock !== undefined && Number(product.initial_stock) > 0) 
            ? Number(product.initial_stock) 
            : (product.stock ? Number(product.stock) : 0);
        
        let price = product.price_per_unit ? Number(product.price_per_unit) : 0;
        let selling = product.selling_price ? Number(product.selling_price) : 0;
        
        if (isIsolasiProduct(product.category, product.name)) {
            if (form.cm_per_pcs > 0) {
                price = Math.round(price * form.cm_per_pcs);
                selling = Math.round(selling * form.cm_per_pcs);
                initialPacks.value = product.stock ? (Number(product.stock) / form.cm_per_pcs) : 0;
            } else {
                initialPacks.value = 0;
            }
        } else {
            initialPacks.value = 0;
        }

        if (['Kabel', 'Patchcord'].includes(product.category)) {
            initialRolls.value = (product.stock && form.meter_per_roll > 0) ? (Number(product.stock) / form.meter_per_roll) : 0;
        } else {
            initialRolls.value = 0;
        }

        if (isKlemProduct(product.category, product.name)) {
            if (form.pcs_per_pack > 0) {
                initialBungkus.value = product.stock ? (Number(product.stock) / form.pcs_per_pack) : 0;
            } else {
                initialBungkus.value = product.stock ? Number(product.stock) : 0;
            }
        } else {
            initialBungkus.value = 0;
        }
        
        form.price_per_unit = price;
        form.selling_price = selling;
        
        form.is_active = product.is_active ?? true;
        form.requires_sn = product.requires_sn || false;
        form.requires_mac = product.requires_mac || false;
        form.description = product.description;
        form.area_id = '';
        isNewCategory.value = !props.categories.includes(product.category);
    } else {
        editingOrderedTotal.value = 0;
        form.id = null;
        form.name = '';
        form.category = '';
        form.supplier = '';
        form.unit = 'pcs';
        form.area_id = '';
        form.meter_per_roll = null;
        form.pcs_per_pack = null;
        form.cm_per_pcs = null;
        form.stock = null;
        form.initial_stock = null;
        form.price_per_unit = 0;
        form.selling_price = 0;
        form.is_active = true;
        form.requires_sn = false;
        form.requires_mac = false;
        form.description = '';
        form.clearErrors();
        
        isNewCategory.value = false;
        existingProductMatch.value = null;
        form.duplicate_action = 'merge_update_price';
        form.variant_suffix = '';
        initialRolls.value = 0;
        initialPacks.value = 0;
        initialBungkus.value = 0;
    }
    existingProductMatch.value = null;
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    existingProductMatch.value = null;
    setTimeout(() => {
        form.reset();
        existingProductMatch.value = null;
        form.duplicate_action = 'merge_update_price';
        form.variant_suffix = '';
        initialRolls.value = 0;
        initialPacks.value = 0;
        initialBungkus.value = 0;
    }, 200);
};

const submitForm = () => {
    // If it's a cable and we are setting initial rolls, calculate the stock
    if (['Kabel', 'Patchcord'].includes(form.category)) {
        form.unit = 'meter';
        if (Number(form.stock) >= 0 && Number(form.meter_per_roll) > 0) {
            // Sudah tersinkronisasi via input meter / rolls
        } else if (Number(initialRolls.value) >= 0 && Number(form.meter_per_roll) > 0) {
            form.stock = parseFloat(initialRolls.value) * parseFloat(form.meter_per_roll);
        }
    }

    // Isolasi: satuan stok selalu CM, stok awal dihitung dari jumlah Pcs
    if (isIsolasi.value) {
        form.unit = 'cm';
        form.pcs_per_pack = 1; // Pcs is the highest unit for Isolasi now
        if (Number(initialPacks.value) >= 0 && Number(form.cm_per_pcs) > 0) {
            form.stock = Number(initialPacks.value) * Number(form.cm_per_pcs);
        }
    }

    // Klem: satuan stok selalu PCS, stok awal dihitung dari jumlah Bungkus * Pcs per bungkus
    if (isKlem.value) {
        form.unit = 'pcs';
        if (Number(initialBungkus.value) >= 0 && Number(form.pcs_per_pack) > 0) {
            form.stock = Number(initialBungkus.value) * Number(form.pcs_per_pack);
        } else if (Number(initialBungkus.value) >= 0) {
            form.stock = Number(initialBungkus.value);
        }
    }

    if (!form.id && (form.initial_stock === null || form.initial_stock === undefined || form.initial_stock === '')) {
        form.initial_stock = form.stock;
    }

    if (form.id) {
        form.transform((data) => {
            let transformed = { ...data };
            if (isIsolasi.value && Number(transformed.cm_per_pcs) > 0) {
                transformed.price_per_unit = Number(transformed.price_per_unit) / Number(transformed.cm_per_pcs);
                transformed.selling_price = Number(transformed.selling_price) / Number(transformed.cm_per_pcs);
            }
            return transformed;
        }).put(`/produk/${form.id}`, {
            onSuccess: () => closeModal(),
        });
    } else {
        form.transform((data) => {
            let transformed = { ...data };
            if (isIsolasi.value && Number(transformed.cm_per_pcs) > 0) {
                transformed.price_per_unit = Number(transformed.price_per_unit) / Number(transformed.cm_per_pcs);
                transformed.selling_price = Number(transformed.selling_price) / Number(transformed.cm_per_pcs);
            }
            return transformed;
        }).post('/produk', {
            onSuccess: () => closeModal(),
        });
    }
};

const confirmDelete = () => {
    if (confirm('Yakin ingin menghapus produk ini? Semua histori transaksi terkait produk ini mungkin akan terdampak!')) {
        form.delete(`/produk/${form.id}`, {
            onSuccess: () => closeModal(),
        });
    }
};

const viewProduct = (product) => {
    router.get(`/produk/${product.id}`);
};

const deleteProductDirect = (product) => {
    if (confirm(`Yakin ingin menghapus produk "${product.name}"? Semua histori transaksi terkait produk ini mungkin akan terdampak!`)) {
        router.delete(`/produk/${product.id}`, {
            preserveScroll: true,
        });
    }
};
</script>
