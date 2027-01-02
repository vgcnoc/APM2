<template>
    <component :is="affiliatePortal ? AffiliateLayout : AppLayout" title="Tambah Pelanggan Baru" subtitle="Pendaftaran pelanggan ISP baru (Booking)">
        <div class="max-w-3xl mx-auto py-8">
            <!-- Modal Card Replica -->
            <div class="bg-white rounded-2xl shadow-xl overflow-hidden animate-fade-in-up">
                
                <!-- Header -->
                <div class="p-4 sm:p-6 flex items-start justify-between border-b border-gray-100">
                    <div class="flex items-start gap-3 sm:gap-4">
                        <div class="w-10 h-10 sm:w-12 sm:h-12 rounded-xl bg-indigo-50 flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5 sm:w-6 sm:h-6 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/>
                            </svg>
                        </div>
                        <div>
                            <h3 class="text-lg sm:text-xl font-bold text-gray-800">Tambah Booking Baru</h3>
                            <p class="text-xs sm:text-sm text-gray-500 mt-1">Masukkan data master pelanggan baru ke dalam sistem.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button
                            v-if="affiliatePortal"
                            type="button"
                            @click="showBookingTutorialModal = true"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-xs font-extrabold transition-colors cursor-pointer"
                            title="Tonton panduan cara mengisi form booking ini"
                        >
                            <svg class="w-3.5 h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                            <span>Tutorial Booking</span>
                        </button>
                        <Link :href="affiliatePortal ? '/affiliate/dashboard' : '/customers/booking'" class="p-1 sm:p-2 text-gray-500 hover:text-gray-600 transition-colors">
                            <svg class="w-5 h-5 sm:w-6 sm:h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </Link>
                    </div>
                </div>

                <!-- Error Summary -->
                <div v-if="Object.keys(form.errors).length > 0" class="p-4 mx-4 sm:mx-6 mt-4 sm:mt-6 bg-red-50 border border-red-200 rounded-lg text-red-600">
                    <p class="font-bold text-sm mb-2">Terjadi kesalahan pada data yang Anda masukkan:</p>
                    <ul class="list-disc pl-5 text-xs space-y-1">
                        <li v-for="(error, key) in form.errors" :key="key">{{ error }}</li>
                    </ul>
                </div>

                <!-- Form Body -->
                <form @submit.prevent="submit" class="bg-gray-50/30">
                    <div class="p-4 sm:p-6 space-y-8">
                        
                        <!-- Section 1: Data Pelanggan -->
                        <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                            <h4 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2 pb-2 border-b border-gray-50">
                                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                Informasi Personal
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Nama Pelanggan <span class="text-red-500">*</span></label>
                                    <input v-model="form.name" type="text" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" placeholder="Contoh: Budi Santoso" required />
                                    <p v-if="form.errors.name" class="text-red-400 text-xs mt-1">{{ form.errors.name }}</p>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">No WA <span class="text-red-500">*</span></label>
                                    <input v-model="form.phone" type="text" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" placeholder="Contoh: 08123456789" required />
                                    <p v-if="form.errors.phone" class="text-red-400 text-xs mt-1">{{ form.errors.phone }}</p>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Email (Opsional)</label>
                                    <input v-model="form.email" type="email" :class="['w-full px-4 py-2.5 bg-gray-50 border rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none transition-all', form.errors.email ? 'border-red-400 bg-red-50/20 ring-2 ring-red-100' : 'border-gray-200 focus:ring-2 focus:ring-indigo-500']" placeholder="Contoh: budi@gmail.com" />
                                    <p v-if="form.errors.email" class="text-red-500 font-medium text-xs mt-1.5 flex items-center gap-1">
                                        <span>⚠️</span> {{ form.errors.email }}
                                    </p>
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Foto KTP (Opsional)</label>
                                    <div class="flex flex-col sm:flex-row items-start sm:items-center w-full px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg gap-4">
                                        <label class="cursor-pointer bg-white border border-indigo-200 text-indigo-600 px-4 py-2 sm:py-1.5 rounded-md text-sm sm:text-xs font-semibold hover:bg-indigo-50 transition-colors w-full sm:w-auto text-center shrink-0 shadow-sm">
                                            Pilih File KTP
                                            <input type="file" @change="handleKtpUpload" accept="image/*" class="hidden" />
                                        </label>
                                        <div v-if="ktpPreviewUrl" class="flex flex-col gap-1 w-full mt-0.5">
                                            <div class="flex items-center gap-3">
                                                <img :src="ktpPreviewUrl" class="h-12 w-12 sm:h-10 sm:w-10 object-cover rounded border border-gray-200 cursor-pointer hover:opacity-80 transition-opacity" @click="showPreviewModal = true" />
                                                <span class="text-sm text-gray-500 truncate flex-1">{{ form.identity_photo ? form.identity_photo.name : '' }}</span>
                                            </div>
                                            <a :href="ktpPreviewUrl" download="Foto_KTP.jpg" class="text-[10px] sm:text-xs text-blue-600 hover:underline w-fit ml-0 sm:ml-1 mt-1 sm:mt-0">Download Foto KTP</a>
                                        </div>
                                        <span v-else class="text-sm text-gray-400 truncate mt-1.5 hidden sm:block">Belum ada file KTP yang dipilih</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Section 2: Lokasi Pemasangan -->
                        <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                            <h4 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2 pb-2 border-b border-gray-50">
                                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                                Lokasi Pemasangan
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider">Area / Wilayah <span class="text-red-500">*</span></label>
                                        <button 
                                            type="button" 
                                            @click="showAreaGuideModal = true"
                                            class="inline-flex items-center gap-1.5 text-[11px] font-bold text-indigo-600 hover:text-indigo-800 bg-indigo-50 hover:bg-indigo-100 px-2.5 py-1 rounded-lg border border-indigo-200 transition-all cursor-pointer shadow-2xs"
                                            title="Lihat panduan cakupan desa per area"
                                        >
                                            <span>🧭</span>
                                            <span>Panduan Wilayah BC</span>
                                        </button>
                                    </div>
                                    <select v-if="!isNewArea" v-model="form.area" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" @change="checkNewArea" required>
                                        <option value="">-- Pilih Area --</option>
                                        <option v-for="area in areas" :key="area" :value="area">{{ area }}</option>
                                        <option v-if="!affiliatePortal" value="new">+ Tambah Area Baru...</option>
                                    </select>
                                    <div v-else class="flex gap-2">
                                        <input v-model="form.area" type="text" class="flex-1 px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" placeholder="Ketik area baru..." required />
                                        <button v-if="areas.length > 0" type="button" @click="cancelNewArea" class="px-3 py-2.5 bg-gray-100 border border-gray-300 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-200 transition-colors">
                                            Batal
                                        </button>
                                    </div>

                                    <!-- Panduan Interaktif Cakupan Desa (hanya tampil setelah Area/Wilayah dipilih) -->
                                    <div v-if="form.area && form.area !== 'new' && selectedAreaVillages.length > 0" class="mt-2.5 p-3 bg-gradient-to-br from-indigo-50/90 via-blue-50/60 to-slate-50 border border-indigo-200/90 rounded-xl shadow-2xs">
                                        <div class="flex items-center justify-between text-xs font-bold text-indigo-950 mb-1.5">
                                            <span class="flex items-center gap-1.5">
                                                <span class="text-indigo-600">📍</span>
                                                <span>Cakupan Desa {{ form.area }}:</span>
                                            </span>
                                            <span class="text-[10px] font-bold text-indigo-600 bg-white px-2 py-0.5 rounded-full border border-indigo-200 shadow-2xs">
                                                {{ selectedAreaVillages.length }} Desa
                                            </span>
                                        </div>
                                        <div class="flex flex-wrap gap-1.5 mt-1.5">
                                            <button
                                                type="button"
                                                v-for="v in selectedAreaVillages"
                                                :key="v"
                                                @click="applyVillageSuggestion(v)"
                                                :class="[
                                                    'px-2.5 py-1 text-xs font-medium rounded-lg border transition-all flex items-center gap-1 cursor-pointer active:scale-95',
                                                    form.village && form.village.toLowerCase() === v.toLowerCase()
                                                        ? 'bg-indigo-600 text-white border-indigo-600 shadow-xs font-bold'
                                                        : 'bg-white hover:bg-indigo-50 text-indigo-700 border-indigo-200 hover:border-indigo-300'
                                                ]"
                                                :title="`Klik untuk memilih ${v}`"
                                            >
                                                <span>✓</span>
                                                <span>{{ v }}</span>
                                            </button>
                                        </div>
                                        <p class="text-[10px] text-slate-500 mt-2 flex items-center gap-1">
                                            <span>💡</span> Klik salah satu desa di atas untuk mengisi kolom Desa otomatis.
                                        </p>
                                    </div>

                                    <!-- Peringatan Deteksi Cerdas Salah Pilih Area -->
                                    <div v-if="mismatchedAreaWarning" class="mt-2.5 p-3 bg-amber-50 border border-amber-300 rounded-xl text-amber-900 text-xs shadow-xs animate-shake">
                                        <div class="flex items-start gap-2">
                                            <span class="text-base leading-none">⚠️</span>
                                            <div class="flex-1">
                                                <div class="font-bold">Potensi Salah Pilih Area!</div>
                                                <p class="mt-0.5 leading-relaxed text-[11px] text-amber-800">
                                                    Desa <strong>{{ mismatchedAreaWarning.village }}</strong> tercatat dalam cakupan wilayah <strong>{{ mismatchedAreaWarning.correctArea }}</strong>, sedangkan area yang Anda pilih saat ini adalah <strong>{{ form.area }}</strong>.
                                                </p>
                                                <button
                                                    type="button"
                                                    @click="switchArea(mismatchedAreaWarning.correctArea)"
                                                    class="mt-2 inline-flex items-center gap-1 px-3 py-1 bg-amber-600 hover:bg-amber-700 text-white text-[11px] font-bold rounded-lg shadow-2xs transition-colors cursor-pointer"
                                                >
                                                    <span>🔄</span>
                                                    <span>Ganti ke Area {{ mismatchedAreaWarning.correctArea }}</span>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider">Kecamatan</label>
                                        <span v-if="isOfficialDistrict" class="text-[9px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 shadow-2xs">
                                            ✓ Terverifikasi
                                        </span>
                                    </div>
                                    <div class="relative">
                                        <input 
                                            v-model="form.district" 
                                            list="district-suggestions" 
                                            @change="handleDistrictChange"
                                            @blur="handleDistrictBlur"
                                            type="text" 
                                            class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" 
                                            placeholder="Pilih atau ketik kecamatan (cth: Warungkiara)" 
                                        />
                                        <datalist id="district-suggestions">
                                            <option v-for="d in availableDistricts" :key="d" :value="d" />
                                        </datalist>
                                    </div>
                                    <!-- Quick selection pills for Kecamatan -->
                                    <div class="flex flex-wrap gap-1 mt-1.5">
                                        <button 
                                            type="button"
                                            v-for="d in quickDistricts" 
                                            :key="d"
                                            @click="selectDistrict(d)"
                                            :class="[
                                                'px-2 py-0.5 text-[10px] rounded-md border transition-all cursor-pointer select-none active:scale-95',
                                                form.district && form.district.toLowerCase() === d.toLowerCase()
                                                    ? 'bg-indigo-600 text-white border-indigo-600 font-bold shadow-2xs'
                                                    : 'bg-white hover:bg-indigo-50 text-slate-700 border-slate-200 hover:border-indigo-300'
                                            ]"
                                        >
                                            {{ d }}
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider">Desa / Kelurahan</label>
                                        <span v-if="isOfficialVillage" class="text-[9px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200 shadow-2xs">
                                            ✓ Terverifikasi
                                        </span>
                                        <span v-else-if="suggestedVillages.length > 0" class="text-[9px] font-semibold text-indigo-600 bg-indigo-50 px-1.5 py-0.5 rounded border border-indigo-200">
                                            {{ suggestedVillages.length }} Sesuai Wilayah
                                        </span>
                                    </div>
                                    <div class="relative">
                                        <input 
                                            v-model="form.village" 
                                            list="village-suggestions" 
                                            @change="handleVillageChange"
                                            @blur="handleVillageBlur"
                                            type="text" 
                                            class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" 
                                            placeholder="Pilih atau ketik desa (cth: Sirnajaya)" 
                                        />
                                        <datalist id="village-suggestions">
                                            <option v-for="v in suggestedVillages" :key="v" :value="v" />
                                        </datalist>
                                    </div>
                                    <!-- Quick selection pills for Desa -->
                                    <div v-if="suggestedVillages.length > 0" class="flex flex-wrap gap-1 mt-1.5 max-h-16 overflow-y-auto">
                                        <button 
                                            type="button"
                                            v-for="v in suggestedVillages.slice(0, 8)" 
                                            :key="v"
                                            @click="applyVillageSuggestion(v)"
                                            :class="[
                                                'px-2 py-0.5 text-[10px] rounded-md border transition-all cursor-pointer select-none active:scale-95',
                                                form.village && form.village.toLowerCase() === v.toLowerCase()
                                                    ? 'bg-indigo-600 text-white border-indigo-600 font-bold shadow-2xs'
                                                    : 'bg-white hover:bg-indigo-50 text-slate-700 border-slate-200 hover:border-indigo-300'
                                            ]"
                                        >
                                            {{ v }}
                                        </button>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">RT / RW</label>
                                    <input v-model="form.rt_rw" type="text" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" placeholder="Contoh: 02/04" />
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Detail Jalan / Nomor Rumah</label>
                                    <textarea v-model="form.address_detail" rows="2" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all resize-y" placeholder="Jl. Melati No. 12..."></textarea>
                                </div>
                                <div class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Titik Koordinat Lokasi (Opsional)</label>
                                    <div class="flex flex-col sm:flex-row gap-3">
                                        <div class="flex-1">
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                    <span class="text-[10px] font-bold text-gray-400">LAT</span>
                                                </div>
                                                <input v-model="form.latitude" @input="handleCoordinatePaste('lat')" type="text" class="w-full pl-10 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all font-mono" placeholder="-6.200000" />
                                            </div>
                                        </div>
                                        <div class="flex-1">
                                            <div class="relative">
                                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                                                    <span class="text-[10px] font-bold text-gray-400">LNG</span>
                                                </div>
                                                <input v-model="form.longitude" @input="handleCoordinatePaste('lng')" type="text" class="w-full pl-10 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 placeholder-gray-400 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all font-mono" placeholder="106.816666" />
                                            </div>
                                        </div>
                                        <button type="button" @click="getLocation" class="w-full sm:w-auto px-4 py-2.5 bg-blue-50 border border-blue-200 text-blue-700 rounded-lg text-sm font-semibold hover:bg-blue-100 transition-colors flex justify-center items-center gap-2 shadow-sm shrink-0">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            <span class="hidden sm:inline">Auto GPS</span>
                                            <span class="sm:hidden">Ambil GPS Otomatis</span>
                                        </button>
                                        <a v-if="!affiliatePortal && form.latitude && form.longitude" :href="`/network-radar?lat=${form.latitude}&lng=${form.longitude}`" target="_blank" class="w-full sm:w-auto px-4 py-2.5 bg-indigo-50 border border-indigo-200 text-indigo-700 rounded-lg text-sm font-semibold hover:bg-indigo-100 transition-colors flex justify-center items-center gap-2 shadow-sm shrink-0">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                            <span class="hidden sm:inline">Radar ODP</span>
                                            <span class="sm:hidden">Cek ODP Terdekat</span>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Section 3: Layanan & Biaya -->
                        <div class="bg-white p-5 rounded-xl border border-gray-100 shadow-sm">
                            <h4 class="text-sm font-bold text-gray-800 mb-4 flex items-center gap-2 pb-2 border-b border-gray-50">
                                <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                                Detail Layanan & Tagihan
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div v-if="!affiliatePortal && canRegisterReseller" class="md:col-span-2">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Tipe Pendaftaran / Layanan <span class="text-red-500">*</span></label>
                                    <select v-model="registration_type" class="w-full px-4 py-2.5 bg-indigo-50 border border-indigo-200 rounded-lg text-sm text-indigo-900 font-bold focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
                                        <option value="customer">🌐 Pelanggan Internet Biasa</option>
                                        <option value="both">🌐+🎟️ Pelanggan Internet + Reseller Voucher</option>
                                        <option value="reseller">🎟️ Khusus Reseller Voucher (Tanpa Internet)</option>
                                    </select>
                                </div>
                                
                                <div v-if="registration_type === 'reseller' || registration_type === 'both'" class="md:col-span-2 space-y-4">
                                    <div v-if="registration_type === 'reseller'" class="px-4 py-3 bg-gradient-to-r from-amber-50 via-orange-50 to-amber-50 border border-amber-200 rounded-xl text-sm text-amber-900 font-semibold flex items-start gap-3 shadow-sm">
                                        <div class="w-9 h-9 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm text-base">
                                            🎟️
                                        </div>
                                        <div>
                                            <p class="font-bold text-amber-950 flex items-center gap-2">
                                                Pendaftaran Khusus Reseller Voucher (Melalui Alur PSB &amp; Pemasangan ONT)
                                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-amber-200 text-amber-900 uppercase font-black tracking-wider">Pasang ONT</span>
                                            </p>
                                            <p class="text-xs text-amber-800 mt-1 leading-relaxed">
                                                Mitra Reseller ini akan dipasangkan perangkat <strong>ONT Hotspot</strong> di rumah/lokasi reseller. Pendaftaran akan diproses melalui alur PSB resmi: 
                                                <strong>📋 Booking ➔ 🔍 Survey ➔ 📅 Jadwal Penugasan ➔ 🔧 Instalasi ONT ➔ ⚡ Aktivasi</strong>.
                                            </p>
                                        </div>
                                    </div>
                                    <div v-else class="px-4 py-3 bg-gradient-to-r from-indigo-50 via-purple-50 to-amber-50 border border-indigo-200 rounded-xl text-sm text-indigo-950 font-semibold flex items-start gap-3 shadow-sm">
                                        <div class="w-9 h-9 rounded-lg bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-sm text-base">
                                            🌐+🎟️
                                        </div>
                                        <div>
                                            <p class="font-bold text-indigo-950 flex items-center gap-2">
                                                Mode Hybrid: Pelanggan Internet + Mitra Reseller Voucher
                                                <span class="text-[10px] px-2 py-0.5 rounded-full bg-indigo-200 text-indigo-900 uppercase font-black tracking-wider">Internet &amp; Reseller</span>
                                            </p>
                                            <p class="text-xs text-indigo-800 mt-1 leading-relaxed">
                                                Pelanggan berlangganan <strong>Paket Internet Bulanan</strong> (terdata di Data Pelanggan &amp; diterbitkan Invoice bulanan) sekaligus terdaftar sebagai <strong>Mitra Reseller Voucher</strong> (otomatis aktif di Data Reseller saat ONT diaktivasi).
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Konfigurasi Akun & Kemitraan Reseller -->
                                    <div class="p-4 bg-gradient-to-br from-indigo-50/50 via-blue-50/40 to-slate-50 border border-indigo-100 rounded-xl space-y-4">
                                        <h5 class="text-xs font-bold text-indigo-950 uppercase tracking-wider flex items-center gap-2">
                                            <span>⚙️</span> Konfigurasi Kemitraan & Akun Login Reseller
                                        </h5>
                                        
                                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                                            <div>
                                                <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                                    Tingkatan (Tier) Mitra <span class="text-red-500">*</span>
                                                </label>
                                                <select v-model="form.reseller_tier" class="w-full px-3 py-2 bg-white border border-gray-200 rounded-lg text-sm text-gray-800 font-medium focus:ring-2 focus:ring-indigo-500 transition-all">
                                                    <option value="regular">Regular Reseller</option>
                                                    <option value="master">Master Reseller (Sub-Agent)</option>
                                                </select>
                                                <p class="text-[10px] text-gray-400 mt-1">Master Reseller berhak merekrut downline dan memiliki kode referral.</p>
                                            </div>

                                            <div>
                                                <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                                    Password Akun Client Area
                                                </label>
                                                <div class="relative">
                                                    <input 
                                                        :type="showResellerPass ? 'text' : 'password'" 
                                                        v-model="form.reseller_password" 
                                                        placeholder="Minimal 6 karakter"
                                                        class="w-full pl-3 pr-9 py-2 bg-white border border-gray-200 rounded-lg text-sm text-gray-800 focus:ring-2 focus:ring-indigo-500 transition-all font-mono"
                                                    />
                                                    <button 
                                                        type="button" 
                                                        @click="showResellerPass = !showResellerPass" 
                                                        class="absolute right-2.5 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600 text-xs"
                                                    >
                                                        {{ showResellerPass ? '🙈' : '👁️' }}
                                                    </button>
                                                </div>
                                                <p class="text-[10px] text-gray-400 mt-1">Digunakan untuk login di Client Area melihat saldo & cetak voucher.</p>
                                            </div>

                                            <div>
                                                <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider mb-1.5">
                                                    Saldo Awal Modal (Rp)
                                                </label>
                                                <div class="relative">
                                                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-gray-400">Rp</span>
                                                    <input 
                                                        type="number" 
                                                        v-model="form.reseller_balance" 
                                                        min="0"
                                                        step="1000"
                                                        class="w-full pl-9 pr-3 py-2 bg-white border border-gray-200 rounded-lg text-sm text-gray-800 font-semibold focus:ring-2 focus:ring-indigo-500 transition-all"
                                                        placeholder="0"
                                                    />
                                                </div>
                                                <p class="text-[10px] text-gray-400 mt-1">Saldo awal instan saat registrasi (opsional, default 0).</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <template v-if="registration_type !== 'reseller'">
                                    <!-- Pilih Paket Langganan (Ditiadakan jika Free Home) -->
                                    <div v-if="form.service_status !== 'free_home'">
                                        <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Pilih Paket Langganan <span class="text-red-500">*</span></label>
                                        <select v-model="form.package_id" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" :required="form.service_status !== 'free_home'">
                                            <option value="">-- Pilih Paket Langganan --</option>
                                            <option v-for="pkg in packages" :key="pkg.id" :value="pkg.id">
                                                <template v-if="canViewNominal">{{ pkg.name }} - Rp {{ formatCurrency(packageMonthlyTariff(pkg)) }}/bln{{ packageMonthlyTariff(pkg) > 0 && ppnPercent > 0 ? ` (+ PPN ${ppnPercent}%: Rp ${formatCurrency(Math.round(packageMonthlyTariff(pkg) * (1 + ppnPercent / 100)))})` : '' }}</template>
                                                <template v-else>{{ pkg.name }}{{ pkg.speed_mbps ? ` (${pkg.speed_mbps} Mbps)` : '' }}</template>
                                            </option>
                                        </select>
                                        <p class="mt-1.5 text-[10px] text-slate-500">Hanya paket aktif yang disediakan di Master Data yang dapat dipilih.</p>
                                    </div>
                                    <div :class="form.service_status === 'free_home' ? 'md:col-span-2' : ''">
                                        <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Status Layanan <span class="text-red-500">*</span></label>
                                        <select 
                                            v-model="form.service_status" 
                                            :disabled="isAffiliateAccount"
                                            class="w-full px-4 py-2.5 border rounded-lg text-sm font-semibold transition-all disabled:bg-gray-100 disabled:text-gray-600 disabled:cursor-not-allowed" 
                                            :class="{
                                                'bg-emerald-50 border-emerald-300 text-emerald-800 focus:ring-emerald-500': form.service_status === 'gratis',
                                                'bg-amber-50 border-amber-300 text-amber-900 focus:ring-amber-500': form.service_status === 'free_home',
                                                'bg-gray-50 border-gray-200 text-gray-800 focus:ring-indigo-500': form.service_status === 'berbayar'
                                            }" 
                                            required
                                        >
                                            <option value="berbayar">💳 Berbayar (Dikenakan Tagihan Bulanan)</option>
                                            <option v-if="!isAffiliateAccount" value="gratis">🎁 Gratis (Bebas Tagihan / Non-Invoice)</option>
                                            <option v-if="!isAffiliateAccount" value="free_home">🏠 Free Home (Voucher Rumahan ONT - Bebas Tagihan)</option>
                                        </select>
                                    </div>
                                    
                                    <!-- Smart Banner Pelanggan Gratis -->
                                    <div v-if="form.service_status === 'gratis' && !isAffiliateAccount" class="md:col-span-2 p-3.5 bg-gradient-to-r from-emerald-50 via-teal-50 to-green-50 border border-emerald-200 rounded-xl flex items-start gap-3 shadow-sm animate-fade-in">
                                        <div class="w-8 h-8 rounded-lg bg-emerald-500 text-white flex items-center justify-center shrink-0 shadow-sm text-sm">
                                            🎁
                                        </div>
                                        <div class="text-xs">
                                            <p class="font-bold text-emerald-900 flex items-center gap-1.5">
                                                Mode Pelanggan Gratis Aktif
                                                <span class="text-[9px] px-2 py-0.5 rounded-full bg-emerald-200/80 text-emerald-900 font-extrabold uppercase tracking-wide">Otomatis Bebas Tagihan</span>
                                            </p>
                                            <p class="text-emerald-700 mt-0.5 leading-relaxed">
                                                Pelanggan ini <strong>tidak akan pernah diterbitkan invoice</strong> (baik aktivasi maupun tagihan bulanan). Tarif diatur otomatis Rp 0 dan terdata di menu khusus <strong>Pelanggan Gratis</strong>.
                                            </p>
                                        </div>
                                    </div>

                                    <!-- Smart Banner Pelanggan Free Home -->
                                    <div v-if="form.service_status === 'free_home' && !isAffiliateAccount" class="md:col-span-2 p-3.5 bg-gradient-to-r from-amber-50 via-orange-50 to-yellow-50 border border-amber-200 rounded-xl flex items-start gap-3 shadow-sm animate-fade-in">
                                        <div class="w-8 h-8 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm text-sm">
                                            🏠
                                        </div>
                                        <div class="text-xs">
                                            <p class="font-bold text-amber-900 flex items-center gap-1.5">
                                                Mode Layanan Free Home Aktif (Voucher Rumahan ONT)
                                                <span class="text-[9px] px-2 py-0.5 rounded-full bg-amber-200/85 text-amber-950 font-extrabold uppercase tracking-wide">Tanpa Paket & Bebas Tagihan</span>
                                            </p>
                                            <p class="text-amber-800 mt-0.5 leading-relaxed">
                                                Pelanggan dipasang perangkat ONT di rumah khusus untuk voucher hotspot agar sinyal stabil. <strong>Paket langganan ditiadakan, tarif bulanan Rp 0, dan bebas biaya invoice</strong>. Tetap melewati alur PSB resmi (Survey, Tarik Dropcore, Pasang ONT, Aktivasi).
                                            </p>
                                        </div>
                                    </div>
                                </template>

                                <div v-if="canViewNominal">
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2 flex items-center justify-between">
                                        <span>Tarif Bulanan (Rp) <span class="text-red-500">*</span></span>
                                        <span v-if="form.service_status === 'gratis' && !isAffiliateAccount" class="text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded">Otomatis Rp 0 (Gratis)</span>
                                        <span v-else-if="form.service_status === 'free_home' && !isAffiliateAccount" class="text-[10px] text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded">Otomatis Rp 0 (Free Home)</span>
                                        <span v-else-if="registration_type === 'reseller'" class="text-[10px] text-amber-700 font-bold bg-amber-50 px-2 py-0.5 rounded">Otomatis Rp 0 (Reseller Voucher)</span>
                                        <span v-else-if="form.package_id && Number(form.base_amount) > 0 && form.enable_tax && ppnPercent > 0" class="text-[10px] font-bold px-2 py-0.5 rounded-md border bg-indigo-50 text-indigo-700 border-indigo-200">
                                            Total + PPN ({{ ppnPercent }}%): Rp {{ formatCurrency(totalWithPpn) }} / bln
                                        </span>
                                    </label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <span class="text-gray-500 text-sm font-semibold">Rp</span>
                                        </div>
                                        <input v-model="form.base_amount" type="number" readonly aria-readonly="true" class="w-full pl-11 pr-4 py-2.5 border rounded-lg text-sm text-gray-600 bg-gray-100 border-gray-200 font-mono font-bold cursor-not-allowed" required />
                                    </div>

                                    <!-- Rincian Lengkap Harga Pokok + PPN Sesuai Permintaan User -->
                                    <div v-if="form.package_id && Number(form.base_amount) > 0 && form.service_status === 'berbayar'" class="mt-2.5 p-3.5 rounded-xl border transition-all text-xs"
                                        :class="form.enable_tax && ppnPercent > 0 
                                            ? 'bg-gradient-to-br from-indigo-50/80 via-blue-50/50 to-slate-50 border-indigo-200/90' 
                                            : 'bg-slate-50 border-slate-200'">
                                        
                                        <div class="flex items-center justify-between font-bold text-[11px] uppercase tracking-wider text-indigo-900 pb-2 border-b border-indigo-100">
                                            <span class="flex items-center gap-1.5">
                                                <svg class="w-3.5 h-3.5 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                                Rincian Tarif &amp; PPN
                                            </span>
                                            <span class="text-[10px] px-2 py-0.5 rounded-full font-bold"
                                                :class="form.enable_tax && ppnPercent > 0 
                                                    ? 'bg-indigo-100 text-indigo-700' 
                                                    : 'bg-emerald-100 text-emerald-700'">
                                                {{ form.enable_tax && ppnPercent > 0 ? `PPN ${ppnPercent}% Aktif` : 'Bebas PPN (0%)' }}
                                            </span>
                                        </div>

                                        <div class="space-y-1.5 py-2 border-b border-indigo-100/70">
                                            <div class="flex items-center justify-between text-slate-600 text-xs">
                                                <span>Harga Dasar Paket (DPP)</span>
                                                <span class="font-mono font-semibold text-slate-800">Rp {{ formatCurrency(form.base_amount) }}</span>
                                            </div>
                                            
                                            <div v-if="form.enable_tax && ppnPercent > 0" class="flex items-center justify-between text-xs">
                                                <span class="text-slate-600 flex items-center gap-1.5">
                                                    <span>PPN ({{ ppnPercent }}%)</span>
                                                    <span class="text-[9px] bg-indigo-100 text-indigo-700 font-semibold px-1.5 py-0.2 rounded">Pajak Pertambahan Nilai</span>
                                                </span>
                                                <span class="font-mono font-bold text-indigo-600">+ Rp {{ formatCurrency(ppnAmount) }}</span>
                                            </div>
                                            <div v-else class="flex items-center justify-between text-xs text-slate-500">
                                                <span>PPN (0%)</span>
                                                <span class="font-mono font-medium text-emerald-600">Rp 0 (Non-PPN)</span>
                                            </div>
                                        </div>

                                        <div class="flex items-center justify-between pt-2">
                                            <div>
                                                <span class="font-bold text-slate-900 block text-xs">Total Tagihan Pelanggan</span>
                                                <span class="text-[10px] text-slate-500">Harga Pokok + PPN per bulan</span>
                                            </div>
                                            <div class="text-right">
                                                <span class="font-mono font-extrabold text-base" :class="form.enable_tax && ppnPercent > 0 ? 'text-indigo-600' : 'text-slate-900'">
                                                    Rp {{ formatCurrency(totalWithPpn) }}
                                                </span>
                                                <span class="text-[10px] text-slate-500 block -mt-0.5">/ bulan</span>
                                            </div>
                                        </div>

                                        <!-- Keterangan Lengkap -->
                                        <div class="mt-2.5 pt-2 border-t border-indigo-100/70 text-[11px] leading-relaxed text-slate-600">
                                            <div class="flex items-start gap-1.5">
                                                <span class="text-indigo-500 font-bold shrink-0">ℹ️</span>
                                                <p v-if="form.enable_tax && ppnPercent > 0">
                                                    <strong>Keterangan Lengkap:</strong> Paket langganan yang dipilih adalah <strong>{{ selectedPackage?.name || 'Paket Internet' }}</strong> dengan harga dasar tarif <strong>Rp {{ formatCurrency(form.base_amount) }}</strong>. Tagihan dikenakan PPN sebesar <strong>{{ ppnPercent }}% (Rp {{ formatCurrency(ppnAmount) }})</strong>. Total tagihan invoice bulanan yang dibebankan kepada pelanggan adalah <strong>Rp {{ formatCurrency(totalWithPpn) }} / bulan</strong> (sudah termasuk PPN).
                                                </p>
                                                <p v-else>
                                                    <strong>Keterangan Lengkap:</strong> Pelanggan ini bebas pajak (Non-PPN). Total tagihan bulanan pada invoice pelanggan adalah tarif normal <strong>Rp {{ formatCurrency(form.base_amount) }} / bulan</strong> tanpa tambahan pajak.
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div v-if="canViewNominal">
                                    <div class="flex items-center justify-between mb-2">
                                        <label class="block text-[11px] font-bold text-gray-700 uppercase tracking-wider">
                                            Biaya Pasang Baru (PSB)
                                        </label>
                                        <span v-if="form.package_id && form.area" class="text-[10px] font-bold px-2 py-0.5 rounded-md border"
                                            :class="standardAreaInstallationFee === 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-indigo-50 text-indigo-700 border-indigo-200'">
                                            {{ standardAreaInstallationFee === 0 ? '🎁 Promo Rp 0' : `Standar ${form.area}: Rp ${formatCurrency(standardAreaInstallationFee)}` }}
                                        </span>
                                    </div>

                                    <!-- Opsi Pilihan HANYA untuk Portal Sales jika diperbolehkan pada paket -->
                                    <div v-if="isSalesPortal && availableInstallationOptions.length > 1 && form.service_status === 'berbayar'" class="space-y-1.5 mb-2">
                                        <span class="text-[10px] font-bold text-indigo-700 uppercase tracking-wider block">Pilih Opsi Pasang Baru (Portal Sales):</span>
                                        <div class="grid grid-cols-2 gap-2">
                                            <button 
                                                v-for="opt in availableInstallationOptions" 
                                                :key="opt.value"
                                                type="button"
                                                @click="selectInstallationFee(opt.value)"
                                                class="p-2.5 rounded-xl border text-left transition-all cursor-pointer flex flex-col justify-between"
                                                :class="Number(form.installation_fee) === Number(opt.value) 
                                                    ? 'border-indigo-600 bg-indigo-50/80 ring-2 ring-indigo-500/30 shadow-xs' 
                                                    : 'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50'"
                                            >
                                                <div class="flex items-center justify-between gap-1 mb-1">
                                                    <span class="text-[10px] font-bold uppercase tracking-wider" :class="opt.isPromo ? 'text-emerald-700' : 'text-indigo-700'">
                                                        {{ opt.tag }}
                                                    </span>
                                                    <span v-if="Number(form.installation_fee) === Number(opt.value)" class="w-2 h-2 rounded-full bg-indigo-600"></span>
                                                </div>
                                                <div class="text-sm font-black" :class="Number(form.installation_fee) === Number(opt.value) ? 'text-indigo-950' : 'text-gray-900'">
                                                    {{ opt.label }}
                                                </div>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Input Nominal: Readonly & Terkunci Sesuai Master Paket Internet -->
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <span class="text-gray-500 text-sm font-semibold">Rp</span>
                                        </div>
                                        <input 
                                            :value="form.installation_fee" 
                                            type="number" 
                                            readonly 
                                            aria-readonly="true"
                                            class="w-full pl-11 pr-4 py-2.5 border rounded-lg text-sm text-gray-700 bg-gray-100 border-gray-200 font-mono font-bold cursor-not-allowed" 
                                            required 
                                        />
                                    </div>

                                    <!-- Keterangan Otomatis & Cerdas -->
                                    <div class="mt-1.5 text-xs">
                                        <div v-if="form.service_status === 'gratis' || form.service_status === 'free_home'" class="flex items-center gap-1.5 text-emerald-700 font-semibold text-[11px]">
                                            <span>🎁</span>
                                            <span>Bebas biaya pasang baru untuk status layanan <b>{{ form.service_status === 'free_home' ? 'Free Home' : 'Gratis' }}</b>.</span>
                                        </div>
                                        <div v-else-if="form.package_id" class="flex flex-col gap-0.5">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-bold border"
                                                    :class="standardAreaInstallationFee === 0 ? 'bg-emerald-50 text-emerald-800 border-emerald-200' : 'bg-indigo-50 text-indigo-800 border-indigo-200'">
                                                    <span>{{ standardAreaInstallationFee === 0 ? '🎁 Bebas Biaya (Rp 0)' : `Biaya Pasang: Rp ${formatCurrency(standardAreaInstallationFee)}` }}</span>
                                                </span>
                                                <span class="text-[11px] text-gray-600 font-medium">
                                                    Ditentukan otomatis dari Paket <b>{{ selectedPackage?.name }}</b>{{ form.area ? ` untuk Wilayah ${form.area}` : '' }}.
                                                </span>
                                            </div>
                                            <span class="text-[10px] text-gray-400">
                                                * Ditetapkan dan dikelola pada Master Data Paket Internet.
                                            </span>
                                        </div>
                                        <div v-else class="text-[11px] text-gray-400">
                                            Pilih Paket Langganan untuk menentukan Biaya Pasang Baru secara otomatis.
                                        </div>
                                    </div>
                                </div>

                                <div v-if="!affiliatePortal && registration_type !== 'reseller' && form.service_status === 'berbayar'" class="md:col-span-2 pt-2 border-t border-gray-100 space-y-3">
                                    <!-- Jika user berwenang (Admin/Finance/customers_tax_toggle): Tampilkan kontrol aktif -->
                                    <template v-if="canToggleTax">
                                        <div class="flex items-center justify-between">
                                            <label for="create_enable_tax" class="flex items-center gap-2 cursor-pointer select-none">
                                                <input 
                                                    type="checkbox" 
                                                    id="create_enable_tax" 
                                                    v-model="form.enable_tax" 
                                                    class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500 h-4 w-4 cursor-pointer" 
                                                />
                                                <span class="text-[11px] font-bold text-gray-700 uppercase tracking-wider">
                                                    Pengaturan Pajak Pelanggan (PPN)
                                                </span>
                                            </label>
                                            <span 
                                                class="text-[10px] font-bold px-2 py-0.5 rounded-full border transition-all"
                                                :class="form.enable_tax 
                                                    ? 'bg-indigo-50 text-indigo-700 border-indigo-200' 
                                                    : 'bg-gray-100 text-gray-500 border-gray-200'"
                                            >
                                                {{ form.enable_tax ? 'PPN Aktif (' + ppnPercent + '%)' : 'Bebas PPN (Nonaktif)' }}
                                            </span>
                                        </div>
                                        <div v-if="form.enable_tax" class="max-w-xs pt-1">
                                            <label class="block text-[10px] font-bold text-gray-500 mb-1">PPN (%)</label>
                                            <div class="relative">
                                                <input 
                                                    v-model="form.tax_ppn" 
                                                    type="number" 
                                                    step="0.01" 
                                                    class="w-full pr-8 pl-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 focus:bg-white focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all font-semibold" 
                                                    placeholder="11" 
                                                />
                                                <span class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 text-sm">%</span>
                                            </div>
                                        </div>
                                        <div v-else class="text-xs text-gray-500 flex items-center gap-1.5 bg-gray-50 p-2.5 rounded-lg border border-gray-100">
                                            <svg class="w-4 h-4 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            <span>Pelanggan ini bebas pajak (tagihan tanpa PPN / 0%).</span>
                                        </div>
                                    </template>

                                    <!-- Jika user NON-Admin / NON-Finance (CS, Teknisi, Sales): SELALU CENTANG, TERKUNCI & TIDAK BISA DIUBAH -->
                                    <template v-else>
                                        <div class="flex items-center justify-between p-3 bg-gradient-to-r from-indigo-50/80 via-blue-50/40 to-slate-50 border border-indigo-200/80 rounded-xl">
                                            <div class="flex items-center gap-2.5 select-none">
                                                <div class="w-5 h-5 rounded-md bg-indigo-600 text-white flex items-center justify-center text-xs font-bold shadow-xs">
                                                    ✓
                                                </div>
                                                <div>
                                                    <span class="text-xs font-bold text-gray-800 uppercase tracking-wider flex items-center gap-1.5">
                                                        Pengaturan Pajak Pelanggan (PPN)
                                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200 flex items-center gap-1">
                                                            🔒 Selalu Aktif &amp; Terkunci
                                                        </span>
                                                    </span>
                                                    <p class="text-[11px] text-gray-500 mt-0.5">
                                                        Pajak PPN ({{ ppnPercent }}%) wajib dikenakan untuk seluruh pelanggan baru.
                                                    </p>
                                                </div>
                                            </div>
                                            <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-indigo-100 text-indigo-700 border border-indigo-200 shadow-2xs">
                                                PPN Aktif ({{ ppnPercent }}%)
                                            </span>
                                        </div>
                                    </template>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2">Tanggal Registrasi</label>
                                    <input v-model="form.registration_date" type="date" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all" />
                                </div>
                                
                                <div>
                                    <label class="block text-[11px] font-bold text-gray-600 uppercase tracking-wider mb-2 flex items-center justify-between">
                                        <span>Petugas Sales / Karyawan Referral</span>
                                        <span v-if="registration_type === 'reseller'" class="text-[10px] font-bold text-indigo-700 bg-indigo-50 px-2 py-0.5 rounded border border-indigo-200">Bebas Fee</span>
                                    </label>
                                    <div v-if="canChangeSales">
                                        <select v-model="form.sales_id" class="w-full px-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-800 focus:bg-white focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent transition-all">
                                            <option value="">-- Tanpa Sales / Referral --</option>
                                            <option v-for="person in sales" :key="person.id" :value="person.id">
                                                {{ person.display_name || person.name }}
                                            </option>
                                        </select>
                                    </div>
                                    <div v-else>
                                        <input 
                                            type="text" 
                                            :value="currentSalesName" 
                                            readonly 
                                            disabled 
                                            class="w-full px-4 py-2.5 bg-gray-100 border border-gray-200 rounded-lg text-sm font-semibold text-gray-700 cursor-not-allowed select-none" 
                                            title="Terkunci atas nama akun Anda sendiri"
                                        />
                                        <p class="mt-1.5 flex items-center gap-1.5 text-[10px] font-medium text-gray-500">
                                            <span aria-hidden="true">🔒</span>
                                            <span>Petugas dikunci ke akun Anda.</span>
                                        </p>
                                    </div>
                                    <p v-if="registration_type === 'reseller'" class="text-[10px] text-indigo-700 mt-1 leading-relaxed">
                                        * Pendaftaran khusus reseller voucher tidak menghasilkan insentif/fee untuk karyawan (Booking, Survey, Pasang) karena kemitraan voucher difasilitasi gratis oleh perusahaan.
                                    </p>
                                </div>
                            </div>
                        </div>

                        <!-- Pilihan Tindak Lanjut PSB Mitra (Tanpa Survey Wajib) -->
                        <div v-if="canDirectActivate && registration_type !== 'reseller'" class="p-4 sm:p-5 rounded-xl border border-sky-200 bg-sky-50/60 space-y-3">
                            <template v-if="isPsbInstallEnabled">
                                <div>
                                    <p class="text-xs font-extrabold text-sky-900">🔧 Alur Pemasangan Pelanggan Baru (Sederhana)</p>
                                    <p class="text-[11px] text-sky-700 leading-snug mt-0.5">Pilih langkah selanjutnya setelah pendaftaran disimpan:</p>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                    <button
                                        type="button"
                                        @click="setSimplePsbTarget('install')"
                                        :class="[
                                            'text-left p-3 rounded-xl border transition cursor-pointer',
                                            !form.direct_activate && form.send_to_install
                                                ? 'bg-indigo-600 text-white border-indigo-600 shadow-sm'
                                                : 'bg-white text-slate-700 border-sky-200 hover:border-indigo-300'
                                        ]"
                                    >
                                        <p class="text-xs font-extrabold">🔧 Pasang Teknisi</p>
                                        <p :class="['text-[10px] mt-0.5 leading-tight', !form.direct_activate && form.send_to_install ? 'text-indigo-100' : 'text-slate-500']">
                                            Masuk antrean jadwal teknisi sebelum aktivasi
                                        </p>
                                    </button>
                                    <button
                                        type="button"
                                        @click="setSimplePsbTarget('booking')"
                                        :class="[
                                            'text-left p-3 rounded-xl border transition cursor-pointer',
                                            !form.direct_activate && !form.send_to_install
                                                ? 'bg-amber-500 text-white border-amber-500 shadow-sm'
                                                : 'bg-white text-slate-700 border-sky-200 hover:border-amber-300'
                                        ]"
                                    >
                                        <p class="text-xs font-extrabold">📋 Simpan Booking</p>
                                        <p :class="['text-[10px] mt-0.5 leading-tight', !form.direct_activate && !form.send_to_install ? 'text-amber-50' : 'text-slate-500']">
                                            Tampung di daftar booking terlebih dahulu
                                        </p>
                                    </button>
                                    <button
                                        type="button"
                                        @click="setSimplePsbTarget('direct')"
                                        :class="[
                                            'text-left p-3 rounded-xl border transition cursor-pointer',
                                            form.direct_activate
                                                ? 'bg-sky-600 text-white border-sky-600 shadow-sm'
                                                : 'bg-white text-slate-700 border-sky-200 hover:border-sky-400'
                                        ]"
                                    >
                                        <p class="text-xs font-extrabold">⚡ Langsung Aktif</p>
                                        <p :class="['text-[10px] mt-0.5 leading-tight', form.direct_activate ? 'text-sky-100' : 'text-slate-500']">
                                            Aktifkan sekarang tanpa penugasan teknisi
                                        </p>
                                    </button>
                                </div>
                            </template>
                            <div v-else class="flex items-start justify-between gap-3">
                                <label class="flex items-start gap-2.5 cursor-pointer">
                                    <input type="checkbox" v-model="form.direct_activate" class="mt-0.5 rounded text-sky-600 focus:ring-sky-500" />
                                    <div>
                                        <p class="text-xs font-extrabold text-sky-900">⚡ Langsung Aktifkan Pelanggan (Tanpa Survey & Jadwal Pasang)</p>
                                        <p class="text-[11px] text-sky-700 leading-snug">Aktif sesuai pengaturan mitra ini. Centang agar pelanggan langsung masuk status Aktif tanpa antrean PSB bertahap.</p>
                                    </div>
                                </label>
                            </div>
                            <div v-if="form.direct_activate" class="space-y-3 pt-1">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Username PPPoE / Hotspot (Opsional)</label>
                                        <input v-model="form.pppoe_user" type="text" placeholder="Contoh: budi@net" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-lg text-xs" />
                                        <p v-if="form.errors.pppoe_user" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.pppoe_user }}</p>
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Password PPPoE / Hotspot (Opsional)</label>
                                        <input v-model="form.pppoe_password" type="text" placeholder="Default: 123456 jika dikosongkan" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-lg text-xs" />
                                    </div>
                                </div>

                                <div v-if="showDirectNetworkFields" class="p-3 bg-white/90 rounded-xl border border-sky-200 space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-extrabold text-sky-900">📡 Data Jaringan (ONT, ODP &amp; Port ODP)</span>
                                        <span
                                            class="text-[10px] font-bold px-2 py-0.5 rounded-full border"
                                            :class="props.networkConfig?.ftth_required ? 'bg-rose-100 text-rose-800 border-rose-200' : 'bg-sky-50 text-sky-700 border-sky-200'"
                                        >
                                            {{ props.networkConfig?.ftth_required ? 'Wajib FTTH' : 'Opsional' }}
                                        </span>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                                Pilih ODP <span v-if="props.networkConfig?.ftth_required" class="text-rose-500">*</span>
                                            </label>
                                            <select
                                                v-model="form.odp_id"
                                                :required="Boolean(form.direct_activate && props.networkConfig?.ftth_required)"
                                                class="w-full px-3 py-2 bg-white border border-sky-200 rounded-lg text-xs"
                                            >
                                                <option value="">-- Pilih ODP --</option>
                                                <option
                                                    v-for="odp in directFilteredOdps"
                                                    :key="'dir-odp-' + odp.id"
                                                    :value="String(odp.id)"
                                                    :disabled="(odp.total_ports - odp.used_ports) <= 0"
                                                >
                                                    {{ odp.name }} ({{ Math.max(0, (odp.total_ports || 0) - (odp.used_ports || 0)) }}/{{ odp.total_ports || 0 }} kosong)
                                                </option>
                                            </select>
                                            <p v-if="form.errors.odp_id" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.odp_id }}</p>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                                Port ODP <span v-if="props.networkConfig?.ftth_required" class="text-rose-500">*</span>
                                            </label>
                                            <select
                                                v-model="form.port_number"
                                                :disabled="!form.odp_id"
                                                :required="Boolean(form.direct_activate && (props.networkConfig?.ftth_required || form.odp_id))"
                                                class="w-full px-3 py-2 bg-white border border-sky-200 rounded-lg text-xs disabled:bg-gray-100"
                                            >
                                                <option value="">-- Pilih Port --</option>
                                                <option
                                                    v-for="p in Number(selectedDirectOdp?.total_ports || 0)"
                                                    :key="'dir-port-' + p"
                                                    :value="String(p)"
                                                    :disabled="isDirectPortUsed(selectedDirectOdp, p)"
                                                >
                                                    Port {{ p }} {{ getDirectPortStatus(selectedDirectOdp, p) }}
                                                </option>
                                            </select>
                                            <p v-if="form.errors.port_number" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.port_number }}</p>
                                        </div>

                                        <div>
                                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Stok ONT Gudang (Opsional)</label>
                                            <select v-model="form.ont_id" class="w-full px-3 py-2 bg-white border border-sky-200 rounded-lg text-xs">
                                                <option value="">-- Buat Otomatis / Input SN Manual --</option>
                                                <option v-for="ontOpt in directFilteredOnts" :key="'dir-ont-' + ontOpt.id" :value="String(ontOpt.id)">
                                                    {{ ontOpt.brand || 'ONT' }} {{ ontOpt.model || '' }} - SN: {{ ontOpt.serial_number }}
                                                </option>
                                            </select>
                                            <p v-if="form.errors.ont_id" class="mt-1 text-[11px] font-semibold text-rose-600">{{ form.errors.ont_id }}</p>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2">
                                            <div>
                                                <label class="block text-[11px] font-bold text-slate-700 mb-1">SN ONT</label>
                                                <input v-model="form.ont_serial_number" type="text" placeholder="Opsional SN" class="w-full px-2.5 py-2 bg-white border border-sky-200 rounded-lg text-xs font-mono" />
                                                <p v-if="form.errors.ont_serial_number" class="mt-1 text-[10px] font-semibold text-rose-600">{{ form.errors.ont_serial_number }}</p>
                                            </div>
                                            <div>
                                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Redaman (dBm)</label>
                                                <input v-model="form.rx_power" type="text" placeholder="-18.50" class="w-full px-2.5 py-2 bg-white border border-sky-200 rounded-lg text-xs font-mono" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                    </div>
                    
                    <!-- Footer Actions -->
                    <div class="px-6 py-4 bg-gray-50 border-t border-gray-100 flex flex-col-reverse sm:flex-row justify-end gap-3 rounded-b-2xl">
                        <Link :href="affiliatePortal ? '/affiliate/dashboard' : '/customers/booking'" class="w-full sm:w-auto text-center px-5 py-2.5 border border-gray-300 rounded-lg text-sm font-bold text-gray-600 bg-white hover:bg-gray-50 transition-colors shadow-sm">
                            Batal
                        </Link>
                        <button type="submit" :disabled="form.processing" class="w-full sm:w-auto justify-center px-6 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-bold transition-all flex items-center gap-2 shadow-sm hover:shadow focus:ring-4 focus:ring-indigo-100">
                            <svg v-if="form.processing" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                            </svg>
                            <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Pelanggan' }}
                        </button>
                    </div>
                </form>

            </div>
        </div>
        <!-- Image Preview Modal -->
        <Teleport to="body">
            <div v-if="showPreviewModal && ktpPreviewUrl" class="fixed inset-0 z-[110] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/90 backdrop-blur-sm cursor-pointer" @click="showPreviewModal = false"></div>
                <div class="relative max-w-4xl w-full max-h-[90vh] overflow-y-auto h-full flex flex-col items-center justify-center animate-fade-in-up">
                    <button type="button" @click="showPreviewModal = false" class="absolute top-4 right-4 text-white hover:text-red-500 bg-white/20 hover:bg-white/30 p-2 rounded-full z-10 transition-colors">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                    </button>
                    <img :src="ktpPreviewUrl" class="max-h-[85vh] max-w-full object-contain rounded-lg shadow-2xl" />
                    <p class="mt-4 text-white font-medium text-lg">Foto KTP</p>
                </div>
            </div>

            <!-- Modal Panduan Cakupan Wilayah BC -->
            <div v-if="showAreaGuideModal" class="affiliate-workspace fixed inset-0 z-[120] overflow-y-auto bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
                <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl border border-slate-100 max-h-[90vh] flex flex-col animate-scale-in">
                    <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                        <div class="flex items-center gap-2.5">
                            <div class="w-10 h-10 rounded-xl bg-indigo-50 border border-indigo-100 flex items-center justify-center text-lg">
                                🧭
                            </div>
                            <div>
                                <h3 class="text-base font-extrabold text-slate-900">Panduan Cakupan Wilayah &amp; Desa</h3>
                                <p class="text-xs text-slate-500">Panduan resmi agar karyawan &amp; mitra affiliate tidak salah memilih area saat booking.</p>
                            </div>
                        </div>
                        <button type="button" @click="showAreaGuideModal = false" class="text-slate-400 hover:text-slate-600 p-1.5 rounded-lg hover:bg-slate-100 transition-colors cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        </button>
                    </div>

                    <div class="overflow-y-auto py-4 space-y-3.5 flex-1 pr-1">
                        <div v-for="item in guideAreaCoverageList" :key="item.name" class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-indigo-50/30 hover:border-indigo-200 transition-all">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="w-2.5 h-2.5 rounded-full bg-indigo-600"></span>
                                    <h4 class="text-sm font-extrabold text-slate-900">{{ item.name }}</h4>
                                    <span v-if="item.description" class="text-xs text-slate-500 font-medium">({{ item.description }})</span>
                                </div>
                                <button 
                                    v-if="form.area !== item.name"
                                    type="button" 
                                    @click="selectAreaFromGuide(item.name)" 
                                    class="px-3 py-1 text-xs font-bold text-indigo-600 hover:text-white bg-indigo-50 hover:bg-indigo-600 rounded-lg border border-indigo-200 transition-all cursor-pointer shadow-2xs active:scale-95"
                                >
                                    Pilih Area Ini
                                </button>
                                <span v-else class="text-xs font-bold text-emerald-700 bg-emerald-50 px-2.5 py-1 rounded-lg border border-emerald-200 flex items-center gap-1 shadow-2xs">
                                    <span>✓</span> Terpilih
                                </span>
                            </div>
                            <div class="mt-2.5">
                                <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider mb-1.5">Cakupan Desa / Kelurahan:</div>
                                <div v-if="item.villages && item.villages.length > 0" class="flex flex-wrap gap-1.5">
                                    <span v-for="v in item.villages" :key="v" class="px-2.5 py-1 bg-white text-slate-800 text-xs font-medium rounded-lg border border-slate-200 shadow-2xs">
                                        🏘️ {{ v }}
                                    </span>
                                </div>
                                <span v-else class="text-xs text-slate-400 italic">Belum diatur</span>
                            </div>
                        </div>
                    </div>

                    <div class="pt-4 border-t border-slate-100 flex justify-end">
                        <button type="button" @click="showAreaGuideModal = false" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                            Tutup Panduan
                        </button>
                    </div>
                </div>
            </div>

            <!-- Modal Video Tutorial Cara Booking Lengkap -->
            <div v-if="showBookingTutorialModal" class="fixed inset-0 z-[125] flex items-center justify-center p-3 sm:p-4 overflow-y-auto">
                <div class="fixed inset-0 bg-slate-950/75 backdrop-blur-sm" @click="closeBookingTutorialModal"></div>
                <div class="relative bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-2xl w-full max-w-4xl max-h-[94vh] flex flex-col overflow-hidden my-auto z-10">
                    <div class="px-5 py-4 bg-gradient-to-r from-violet-950 via-slate-900 to-emerald-950 text-white flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="text-sm sm:text-base font-extrabold text-white truncate">Video Tutorial Cara Booking Lengkap (Affiliate)</h3>
                            <p class="text-[11px] sm:text-xs text-slate-300 truncate">Panduan 7 Bab: Isi Data, Foto KTP, Area BC, GPS, Paket &amp; Komisi (05:23)</p>
                        </div>
                        <button type="button" @click="closeBookingTutorialModal" class="w-9 h-9 rounded-xl bg-white/10 hover:bg-white/20 text-white flex items-center justify-center cursor-pointer">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="p-4 sm:p-5 overflow-y-auto space-y-4 bg-slate-50 dark:bg-slate-950">
                        <div class="rounded-2xl overflow-hidden bg-black shadow-lg aspect-video">
                            <video ref="bookingVideoRef" src="/tutorials/tutorial-booking-portal-pelanggan-vizbill.mp4?v=1" controls playsinline preload="metadata" class="w-full h-full object-contain bg-black"></video>
                        </div>
                        <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200/80 dark:border-slate-800 p-3 flex flex-wrap gap-2">
                            <button
                                v-for="ch in bookingChapters"
                                :key="ch.time"
                                type="button"
                                @click="seekBookingTutorial(ch.time)"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-bold bg-slate-100 hover:bg-violet-50 text-slate-700 hover:text-violet-700 dark:bg-slate-800 dark:text-slate-200 border border-slate-200/80 dark:border-slate-700 cursor-pointer"
                            >
                                <span class="font-mono text-[10px] px-1.5 py-0.5 rounded bg-violet-100 dark:bg-violet-900/70 text-violet-700 dark:text-violet-300">{{ ch.stamp }}</span>
                                <span>{{ ch.label }}</span>
                            </button>
                        </div>
                    </div>
                    <div class="px-5 py-3.5 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-800 flex items-center justify-between gap-3">
                        <button type="button" @click="closeBookingTutorialModal" class="px-4 py-2 rounded-xl text-xs font-bold border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 cursor-pointer">Tutup</button>
                        <a href="/my/tutorial-booking/download" download="Tutorial-Cara-Booking-Portal-Pelanggan-VizBill.mp4" class="inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-extrabold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm">Download Video (MP4)</a>
                    </div>
                </div>
            </div>
        </Teleport>
    </component>
</template>

<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import AffiliateLayout from '@/Layouts/AffiliateLayout.vue';
import { watch, ref, onMounted, computed } from 'vue';
import Swal from 'sweetalert2';
import { usePermission } from '@/Composables/usePermission';

const { can } = usePermission();

const props = defineProps({
    canViewNominal: { type: Boolean, default: null },
    packages: Array,
    sales: Array,
    areas: Array,
    affiliatePortal: Boolean,
    area_coverage: {
        type: Array,
        default: () => ([]),
    },
    area_villages: {
        type: Object,
        default: () => ({}),
    },
    isAffiliate: {
        type: Boolean,
        default: false,
    },
    taxSettings: {
        type: Object,
        default: () => ({}),
    },
    availableOdps: {
        type: Array,
        default: () => [],
    },
    availableOnts: {
        type: Array,
        default: () => [],
    },
    networkConfig: {
        type: Object,
        default: () => ({ has_network_module: true, ftth_required: true, psb_survey_required: true, psb_install_enabled: true, network_data_enabled: true }),
    },
});

const isNewArea = ref(false);
const showAreaGuideModal = ref(false);
const showResellerPass = ref(false);
const page = usePage();

const canToggleTax = computed(() => {
    try {
        const user = page.props.auth?.user;
        if (!user) return false;
        const r = String(user.role || '').toLowerCase().trim();
        if (['admin', 'super admin', 'superadmin', 'finance'].includes(r) || user.id === 1) return true;
        let roles = [];
        if (Array.isArray(user.roles)) roles = user.roles.map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
        else if (user.roles) roles = Object.values(user.roles).map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
        if (roles.some(rl => ['admin', 'super admin', 'superadmin', 'finance'].includes(rl))) return true;
        let perms = [];
        if (Array.isArray(user.permissions)) perms = user.permissions;
        else if (user.permissions) perms = Object.values(user.permissions);
        return perms.includes('customers_tax_toggle');
    } catch (e) {
        return false;
    }
});
const isAdmin = computed(() => {
    const user = page.props.auth?.user;
    if (!user) return false;
    const r = String(user.role || '').toLowerCase().trim();
    if (['admin', 'super admin', 'superadmin', 'super-admin'].includes(r) || user.id === 1) return true;
    let roles = [];
    if (Array.isArray(user.roles)) roles = user.roles.map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
    else if (user.roles) roles = Object.values(user.roles).map(x => String(typeof x === 'string' ? x : x.name).toLowerCase().trim());
    return roles.includes('admin') || roles.includes('super admin') || roles.includes('superadmin') || roles.includes('super-admin');
});

// Hanya Super Admin yang dapat memilih / mengubah Petugas Sales/Referral
const canChangeSales = computed(() => {
    if (props.affiliatePortal) return false;
    return isAdmin.value;
});

const currentSalesName = computed(() => {
    const user = page.props.auth?.user;
    if (!user) return '-';
    const sId = form.sales_id || user.id;
    const found = props.sales?.find(s => s.id === sId);
    return found ? (found.display_name || found.name) : user.name;
});

const canViewNominal = computed(() => {
    if (typeof props.canViewNominal === 'boolean') {
        return props.canViewNominal && can('customers_field_nominal');
    }
    return can('customers_field_nominal');
});

const isAffiliateAccount = computed(() => {
    if (props.affiliatePortal) return true;
    const user = page.props.auth?.user;
    if (!user) return false;
    const r = String(user.role || '').toLowerCase();
    
    // Internal staff are NEVER restricted affiliate accounts
    if (['admin', 'super admin', 'superadmin', 'super-admin', 'admin cs', 'cs', 'manager', 'noc', 'kepala teknisi', 'teknisi', 'maintenance', 'dispatcher', 'finance', 'hrd'].includes(r)) {
        return false;
    }

    const hasPartnerRole = user.roles?.some(roleItem => {
        const name = typeof roleItem === 'string' ? roleItem : (roleItem?.name || '');
        return ['affiliate', 'reseller', 'biller', 'customer', 'pelanggan'].includes(String(name).toLowerCase());
    });
    const hasResellerFeatures = Boolean(user.reseller_features && (user.reseller_features.is_active === undefined || user.reseller_features.is_active));
    const partnerRoles = ['affiliate', 'reseller', 'biller', 'customer', 'pelanggan'];

    if (props.isAffiliate && (partnerRoles.includes(r) || hasPartnerRole || hasResellerFeatures || Boolean(user.customer))) return true;
    if (partnerRoles.includes(r) || hasPartnerRole || hasResellerFeatures) return true;
    return false;
});

const isSalesPortal = computed(() => Boolean(props.affiliatePortal));

const registration_type = ref('customer');

// Daftar area & cakupan desa untuk modal panduan
const guideAreaCoverageList = computed(() => {
    if (props.area_coverage && props.area_coverage.length > 0) {
        return props.area_coverage;
    }
    return (props.areas || []).map(a => ({
        name: a,
        description: '',
        villages: (props.area_villages && props.area_villages[a]) || [],
    }));
});

// ── MASTER DIREKTORI KECAMATAN & DESA/KELURAHAN RESMI (KAB. SUKABUMI) ──
const defaultMasterDistricts = {
    'Warungkiara': {
        name: 'Warungkiara',
        default_area: 'BC 3',
        villages: ['Sirnajaya', 'Bantarkalong', 'Hegarmanah', 'Warungkiara', 'Tarisi', 'Ubrug', 'Damarraja', 'Kertamukti', 'Sukaharja', 'Bojongkerta', 'Girijaya', 'Mekarjaya'],
    },
    'Cikembar': {
        name: 'Cikembar',
        default_area: 'BC 2',
        villages: ['Cikembar', 'Cimanggu', 'Bojongkembar', 'Bojongraharja', 'Kertaraharja', 'Cibatu', 'Parakanlima', 'Sukamaju', 'Sukamulya', 'Bojong'],
    },
    'Bantargadung': {
        name: 'Bantargadung',
        default_area: 'BC 3',
        villages: ['Bantargadung', 'Boyongsari', 'Mangunjaya', 'Buanajaya', 'Bantargebang', 'Limusnunggal'],
    },
    'Cibadak': {
        name: 'Cibadak',
        default_area: 'BC 4',
        villages: ['Cibadak', 'Karangtengah', 'Sukasirna', 'Sekarwangi', 'Batununggal', 'Ciheulang Tonggoh', 'Neglasari', 'Pamuruyan', 'Tenjojaya', 'Warnajati'],
    },
    'Cicantayan': {
        name: 'Cicantayan',
        default_area: 'BC 2',
        villages: ['Cicantayan', 'Cimanggis', 'Cijalingan', 'Cimahi', 'Cisande', 'Lembursawah', 'Sikareumbi', 'Sukadamai'],
    },
    'Parungkuda': {
        name: 'Parungkuda',
        default_area: 'BC 4',
        villages: ['Parungkuda', 'Bojongkokosan', 'Kompa', 'Langkensari', 'Palasarihilir', 'Sundawenang'],
    },
    'Nagrak': {
        name: 'Nagrak',
        default_area: 'BC 4',
        villages: ['Nagrak Selatan', 'Nagrak Utara', 'Cihanjawar', 'Cisarua'],
    },
};

const defaultVillageLookup = {
    'Sirnajaya': { district: 'Warungkiara', area: 'BC 1' },
    'Bantarkalong': { district: 'Warungkiara', area: 'BC 1' },
    'Hegarmanah': { district: 'Warungkiara', area: 'BC 1' },
    'Warungkiara': { district: 'Warungkiara', area: 'BC 3' },
    'Tarisi': { district: 'Warungkiara', area: 'BC 3' },
    'Ubrug': { district: 'Warungkiara', area: 'BC 3' },
    'Damarraja': { district: 'Warungkiara', area: 'BC 3' },
    'Kertamukti': { district: 'Warungkiara', area: 'BC 3' },
    'Sukaharja': { district: 'Warungkiara', area: 'BC 3' },
    'Bojongkerta': { district: 'Warungkiara', area: 'BC 3' },
    'Girijaya': { district: 'Warungkiara', area: 'BC 3' },
    'Mekarjaya': { district: 'Warungkiara', area: 'BC 3' },
    'Cikembar': { district: 'Cikembar', area: 'BC 2' },
    'Cimanggu': { district: 'Cikembar', area: 'BC 2' },
    'Bojongkembar': { district: 'Cikembar', area: 'BC 2' },
    'Bojongraharja': { district: 'Cikembar', area: 'BC 2' },
    'Kertaraharja': { district: 'Cikembar', area: 'BC 2' },
    'Cibatu': { district: 'Cikembar', area: 'BC 2' },
    'Parakanlima': { district: 'Cikembar', area: 'BC 2' },
    'Sukamaju': { district: 'Cikembar', area: 'BC 2' },
    'Sukamulya': { district: 'Cikembar', area: 'BC 2' },
    'Bojong': { district: 'Cikembar', area: 'BC 2' },
    'Bantargadung': { district: 'Bantargadung', area: 'BC 3' },
    'Boyongsari': { district: 'Bantargadung', area: 'BC 3' },
    'Mangunjaya': { district: 'Bantargadung', area: 'BC 3' },
    'Buanajaya': { district: 'Bantargadung', area: 'BC 3' },
    'Bantargebang': { district: 'Bantargadung', area: 'BC 3' },
    'Limusnunggal': { district: 'Bantargadung', area: 'BC 3' },
    'Cibadak': { district: 'Cibadak', area: 'BC 4' },
    'Karangtengah': { district: 'Cibadak', area: 'BC 4' },
    'Sukasirna': { district: 'Cibadak', area: 'BC 4' },
    'Sekarwangi': { district: 'Cibadak', area: 'BC 4' },
    'Batununggal': { district: 'Cibadak', area: 'BC 4' },
    'Ciheulang Tonggoh': { district: 'Cibadak', area: 'BC 4' },
    'Neglasari': { district: 'Cibadak', area: 'BC 4' },
    'Pamuruyan': { district: 'Cibadak', area: 'BC 4' },
    'Tenjojaya': { district: 'Cibadak', area: 'BC 4' },
    'Warnajati': { district: 'Cibadak', area: 'BC 4' },
    'Cicantayan': { district: 'Cicantayan', area: 'BC 2' },
    'Cimanggis': { district: 'Cicantayan', area: 'BC 2' },
    'Cijalingan': { district: 'Cicantayan', area: 'BC 2' },
    'Cimahi': { district: 'Cicantayan', area: 'BC 2' },
    'Cisande': { district: 'Cicantayan', area: 'BC 2' },
    'Lembursawah': { district: 'Cicantayan', area: 'BC 2' },
    'Sikareumbi': { district: 'Cicantayan', area: 'BC 2' },
    'Sukadamai': { district: 'Cicantayan', area: 'BC 2' },
    'Parungkuda': { district: 'Parungkuda', area: 'BC 4' },
    'Bojongkokosan': { district: 'Parungkuda', area: 'BC 4' },
    'Kompa': { district: 'Parungkuda', area: 'BC 4' },
    'Nagrak Selatan': { district: 'Nagrak', area: 'BC 4' },
    'Nagrak Utara': { district: 'Nagrak', area: 'BC 4' },
};

// Fungsi Normalisasi Cerdas Typo Kecamatan & Desa
const normalizeDistrictName = (raw) => {
    if (!raw) return '';
    const clean = raw.toLowerCase().replace(/^(?:kecamatan|kec\.?|matan)\s*/i, '').replace(/[^a-z0-9]/g, '');
    if (['warungkiara', 'warkir', 'waeungkiara', 'wwarungkiara', 'wrkiara', 'warubgkiara', 'warungnyakiara', 'warungkir', 'wr'].includes(clean)) {
        return 'Warungkiara';
    }
    if (['cikembar', 'cikemba', 'cikrmbar', 'cikembang', 'ckembar'].includes(clean)) {
        return 'Cikembar';
    }
    if (['bantargadung', 'bantargadug', 'bantar'].includes(clean)) {
        return 'Bantargadung';
    }
    if (['cibadak', 'cbadak'].includes(clean)) {
        return 'Cibadak';
    }
    if (['cicantayan', 'cantayan'].includes(clean)) {
        return 'Cicantayan';
    }
    if (['parungkuda', 'pkuda'].includes(clean)) {
        return 'Parungkuda';
    }
    if (['nagrak'].includes(clean)) {
        return 'Nagrak';
    }
    for (const d of Object.keys(defaultMasterDistricts)) {
        const dClean = d.toLowerCase().replace(/[^a-z0-9]/g, '');
        if (clean === dClean || clean.includes(dClean) || dClean.includes(clean)) return d;
    }
    return raw.trim().replace(/\b\w/g, l => l.toUpperCase());
};

const normalizeVillageName = (raw) => {
    if (!raw) return '';
    const clean = raw.toLowerCase().replace(/^(?:desa|kelurahan|kel\.?)\s*/i, '').replace(/[^a-z0-9]/g, '');
    const map = {
        'sinarjaya': 'Sirnajaya',
        'sirnjaya': 'Sirnajaya',
        'sirnajaya': 'Sirnajaya',
        'bantarkalong': 'Bantarkalong',
        'hegarmanah': 'Hegarmanah',
        'damaraja': 'Damarraja',
        'damarraja': 'Damarraja',
        'warungkiara': 'Warungkiara',
        'tarisi': 'Tarisi',
        'ubrug': 'Ubrug',
        'kertamukti': 'Kertamukti',
        'sukaharja': 'Sukaharja',
        'cikembar': 'Cikembar',
        'cimanggu': 'Cimanggu',
        'bojongkembar': 'Bojongkembar',
        'bojongraharja': 'Bojongraharja',
        'kertaraharja': 'Kertaraharja',
        'bantargadung': 'Bantargadung',
        'boyongsari': 'Boyongsari',
        'mangunjaya': 'Mangunjaya',
        'cibadak': 'Cibadak',
        'karangtengah': 'Karangtengah',
        'sukasirna': 'Sukasirna',
        'sekarwangi': 'Sekarwangi',
        'cimanggis': 'Cimanggis',
        'cicantayan': 'Cicantayan',
    };
    if (map[clean]) return map[clean];
    for (const v of Object.keys(defaultVillageLookup)) {
        const vClean = v.toLowerCase().replace(/[^a-z0-9]/g, '');
        if (clean === vClean) return v;
    }
    return raw.trim().replace(/\b\w/g, l => l.toUpperCase());
};

const availableDistricts = computed(() => {
    return Object.keys(defaultMasterDistricts);
});

const quickDistricts = ['Warungkiara', 'Cikembar', 'Bantargadung', 'Cibadak', 'Cicantayan'];

const isOfficialDistrict = computed(() => {
    if (!form.district) return false;
    const clean = form.district.toLowerCase().trim();
    return availableDistricts.value.some(d => d.toLowerCase().trim() === clean);
});

const isOfficialVillage = computed(() => {
    if (!form.village) return false;
    const clean = form.village.toLowerCase().trim();
    return Object.keys(defaultVillageLookup).some(v => v.toLowerCase().trim() === clean);
});

// Rekomendasi desa sesuai area dan kecamatan yang dipilih
const selectedAreaVillages = computed(() => {
    let result = [];

    // 1. Jika ada kecamatan yang dipilih, ambil desa dari kecamatan tersebut
    const curDistrict = normalizeDistrictName(form.district);
    if (curDistrict && defaultMasterDistricts[curDistrict]) {
        result = [...defaultMasterDistricts[curDistrict].villages];
    }

    // 2. Jika ada area yang dipilih, sesuaikan prioritas desa untuk area tersebut
    if (form.area) {
        const clean = form.area.toLowerCase().trim();
        const found = (props.area_coverage || []).find(a => (a.name || '').toLowerCase().trim() === clean);
        if (found) {
            const vOfficial = found.villages || found.coverage_villages_list || [];
            if (Array.isArray(vOfficial) && vOfficial.length > 0) {
                // Taruh desa resmi area di depan
                result = [...vOfficial, ...result.filter(x => !vOfficial.some(v => v.toLowerCase() === x.toLowerCase()))];
            }
        }
    }

    // Fallback jika belum memilih kecamatan maupun area
    if (result.length === 0) {
        result = Object.keys(defaultVillageLookup);
    }

    return Array.from(new Set(result));
});

const suggestedVillages = computed(() => {
    return selectedAreaVillages.value;
});

// Auto-sync: Ketika Area dipilih, auto-pilih Kecamatan utama
watch(() => form.area, (newArea) => {
    if (!newArea || newArea === 'new') return;
    const clean = newArea.toUpperCase().trim();
    if (clean.includes('BC 1') || clean.includes('BC-1') || clean.includes('SIRNAJAYA')) {
        form.district = 'Warungkiara';
    } else if (clean.includes('BC 2') || clean.includes('BC-2') || clean.includes('CIKEMBAR')) {
        form.district = 'Cikembar';
    } else if (clean.includes('BC 3') || clean.includes('BC-3') || clean.includes('WARUNGKIARA')) {
        form.district = 'Warungkiara';
    } else if (clean.includes('BC 4') || clean.includes('BC-4') || clean.includes('CIBADAK')) {
        form.district = 'Cibadak';
    }
});

function selectDistrict(d) {
    form.district = d;
}

function handleDistrictChange() {
    form.district = normalizeDistrictName(form.district);
}

function handleDistrictBlur() {
    form.district = normalizeDistrictName(form.district);
}

function handleVillageChange() {
    handleVillageSelection(form.village);
}

function handleVillageBlur() {
    handleVillageSelection(form.village);
}

function handleVillageSelection(rawVillage) {
    if (!rawVillage) return;
    const clean = normalizeVillageName(rawVillage);
    form.village = clean;

    // Deteksi cerdas Kecamatan & Area untuk desa ini
    const info = defaultVillageLookup[clean];
    if (info) {
        if (!form.district || form.district !== info.district) {
            form.district = info.district;
        }
        if (!form.area && info.area) {
            form.area = info.area;
        }
    }
}

function applyVillageSuggestion(villageName) {
    handleVillageSelection(villageName);
}

// Deteksi cerdas jika desa/alamat yang diketik termasuk dalam cakupan BC lain
const mismatchedAreaWarning = computed(() => {
    if (!form.area) return null;
    const vInput = (form.village || '').toLowerCase().trim();
    const addrInput = (form.address_detail || '').toLowerCase().trim();
    if (!vInput && !addrInput) return null;

    const currentAreaClean = form.area.toLowerCase().trim();

    for (const ac of guideAreaCoverageList.value) {
        const otherAreaClean = (ac.name || '').toLowerCase().trim();
        if (otherAreaClean === currentAreaClean) continue;

        const villages = ac.villages || ac.coverage_villages_list || [];
        for (const v of villages) {
            const vClean = v.toLowerCase().trim();
            if (vClean.length < 3) continue;

            const matchesVillage = vInput && (vInput.includes(vClean) || vClean.includes(vInput));
            const matchesAddr = addrInput && addrInput.includes(vClean);

            if (matchesVillage || matchesAddr) {
                return {
                    village: v,
                    correctArea: ac.name,
                };
            }
        }
    }
    return null;
});

function switchArea(areaName) {
    form.area = areaName;
    if (typeof checkNewArea === 'function') {
        checkNewArea();
    }
}

function selectAreaFromGuide(areaName) {
    form.area = areaName;
    if (typeof checkNewArea === 'function') {
        checkNewArea();
    }
    showAreaGuideModal.value = false;
}

onMounted(() => {
    if (!props.affiliatePortal && (!props.areas || props.areas.length === 0)) {
        isNewArea.value = true;
    }
    
    // Penentuan Petugas Sales / Referral:
    // Selain Super Admin: Terkunci otomatis ke akun sendiri
    // Super Admin: Default ke kosong (-- Tanpa Sales / Referral --) agar tidak otomatis membebani Super Admin
    const user = page.props.auth?.user;
    if (!isAdmin.value && user) {
        form.sales_id = user.id;
    } else if (isAdmin.value) {
        form.sales_id = '';
    }

    // Auto default ke gratis atau free_home jika dibuka dari menu terkait (?service_status=...)
    try {
        const urlParams = new URLSearchParams(window.location.search);
        const reqStatus = urlParams.get('service_status') || urlParams.get('status');
        if (!isAffiliateAccount.value && reqStatus === 'gratis') {
            form.service_status = 'gratis';
            form.base_amount = 0;
        } else if (!isAffiliateAccount.value && (reqStatus === 'free_home' || reqStatus === 'free-home')) {
            form.service_status = 'free_home';
            form.package_id = '';
            form.base_amount = 0;
        } else if (isAffiliateAccount.value) {
            form.service_status = 'berbayar';
        }
    } catch (e) {}
});

function checkNewArea(e) {
    if (e.target.value === 'new') {
        isNewArea.value = true;
        form.area = '';
    }
}

function cancelNewArea() {
    isNewArea.value = false;
    form.area = '';
}

const ktpPreviewUrl = ref(null);
const showPreviewModal = ref(false);

function handleKtpUpload(e) {
    const file = e.target.files[0];
    form.identity_photo = file;
    if (file) {
        if (ktpPreviewUrl.value) URL.revokeObjectURL(ktpPreviewUrl.value);
        ktpPreviewUrl.value = URL.createObjectURL(file);
    } else {
        ktpPreviewUrl.value = null;
    }
}

const canDirectActivate = computed(() => {
    if (props.affiliatePortal) return false;
    const company = page.props?.current_company;
    if (!company || company.is_holding) return false;
    return company.features?.psb_survey_required === false;
});

const isPsbInstallEnabled = computed(() => {
    const company = page.props?.current_company;
    if (!company || company.is_holding) return true;
    return company.features?.psb_install_enabled !== false;
});

const setSimplePsbTarget = (mode) => {
    if (mode === 'direct') {
        form.direct_activate = true;
        form.send_to_install = false;
    } else if (mode === 'install') {
        form.direct_activate = false;
        form.send_to_install = true;
    } else {
        form.direct_activate = false;
        form.send_to_install = false;
    }
};

const canRegisterReseller = computed(() => {
    const company = page.props?.current_company;
    if (!company || company.is_holding) return true;
    if (!Array.isArray(company.allowed_modules)) return true;
    return company.allowed_modules.includes('resellers');
});

const form = useForm({
    name: '',
    email: '',
    phone: '',
    area: '',
    package_id: '',
    service_status: 'berbayar',
    district: '',
    village: '',
    rt_rw: '',
    address_detail: '',
    identity_photo: null,
    latitude: '',
    longitude: '',
    base_amount: 0,
    registration_date: new Date().toISOString().split('T')[0],
    installation_fee: 0,
    sales_id: '',
    is_reseller: false,
    reseller_tier: 'regular',
    reseller_password: '',
    reseller_balance: 0,
    billing_type: (page.props.billingSettings?.billing_type === 'pascabayar') ? 'pascabayar' : 'prabayar',
    billing_cycle: 'default',
    billing_day: null,
    enable_tax: true,
    tax_ppn: Number(props.taxSettings?.tax_ppn ?? page.props.billingSettings?.tax_ppn ?? 11),
    tax_bhp: Number(props.taxSettings?.tax_bhp ?? page.props.billingSettings?.tax_bhp ?? 0),
    tax_uso: Number(props.taxSettings?.tax_uso ?? page.props.billingSettings?.tax_uso ?? 0),
    direct_activate: !props.affiliatePortal && page.props?.current_company?.is_holding === false && page.props?.current_company?.features?.psb_survey_required === false && page.props?.current_company?.features?.psb_install_enabled === false,
    send_to_install: !props.affiliatePortal && page.props?.current_company?.is_holding === false && page.props?.current_company?.features?.psb_survey_required === false && page.props?.current_company?.features?.psb_install_enabled !== false,
    pppoe_user: '',
    pppoe_password: '',
    ont_id: '',
    ont_serial_number: '',
    odp_id: '',
    port_number: '',
    rx_power: '',
});

const showDirectNetworkFields = computed(() => {
    return Boolean(props.networkConfig?.has_network_module || props.networkConfig?.ftth_required);
});

const directFilteredOdps = computed(() => {
    const allOdps = props.availableOdps || [];
    const areaName = String(form.area || '').trim().toLowerCase();
    if (!areaName || areaName === 'new') return allOdps;
    const matched = allOdps.filter((odp) => String(odp.area?.name || '').trim().toLowerCase() === areaName);
    return matched.length > 0 ? matched : allOdps;
});

const selectedDirectOdp = computed(() => {
    if (!form.odp_id) return null;
    return (props.availableOdps || []).find((o) => String(o.id) === String(form.odp_id)) || null;
});

const directFilteredOnts = computed(() => {
    const allOnts = props.availableOnts || [];
    const areaName = String(form.area || '').trim().toLowerCase();
    if (!areaName || areaName === 'new') return allOnts;
    const matchedArea = (props.area_coverage || []).find((a) => String(a.name || '').trim().toLowerCase() === areaName);
    if (!matchedArea?.id) return allOnts;
    return allOnts.filter((o) => !o.area_id || String(o.area_id) === String(matchedArea.id));
});

const isDirectPortUsed = (odp, portNumber) => {
    if (!odp) return false;
    const inventoryStatuses = ['in_stock', 'damaged', 'maintenance', 'returned'];
    if (Array.isArray(odp.onts) && odp.onts.some((ont) => Number(ont.port_number) === Number(portNumber) && !inventoryStatuses.includes(ont.status))) {
        return true;
    }
    if (Array.isArray(odp.ports)) {
        const port = odp.ports.find((p) => Number(p.port_number) === Number(portNumber));
        if (port && ['fault', 'stop'].includes(port.status)) return true;
    }
    return false;
};

const getDirectPortStatus = (odp, portNumber) => {
    if (!odp) return '';
    if (Array.isArray(odp.onts)) {
        const ont = odp.onts.find((o) => Number(o.port_number) === Number(portNumber));
        if (ont) {
            return ont.customer ? `(Terpakai - ${ont.customer.name || ont.customer.customer_code})` : '(Terpakai)';
        }
    }
    if (Array.isArray(odp.ports)) {
        const port = odp.ports.find((p) => Number(p.port_number) === Number(portNumber));
        if (port) {
            if (port.status === 'fault') return '(Rusak)';
            if (port.status === 'stop') return '(Stop)';
            if (port.status === 'reserved') return '(Reservasi Survey)';
        }
    }
    return '(Tersedia)';
};

watch(() => form.odp_id, () => {
    const maxPort = Number(selectedDirectOdp.value?.total_ports || 0);
    if (!form.odp_id || Number(form.port_number || 0) > maxPort || isDirectPortUsed(selectedDirectOdp.value, form.port_number)) {
        form.port_number = '';
    }
});

watch(() => form.ont_id, (newId) => {
    if (!newId) return;
    const found = (props.availableOnts || []).find((o) => String(o.id) === String(newId));
    if (found?.serial_number) {
        form.ont_serial_number = found.serial_number;
    }
});

const ppnPercent = computed(() => {
    if (!form.enable_tax) return 0;
    if (form.tax_ppn !== undefined && form.tax_ppn !== null && form.tax_ppn !== '') {
        return Number(form.tax_ppn);
    }
    if (props.taxSettings?.tax_ppn !== undefined && props.taxSettings?.tax_ppn !== null) {
        return Number(props.taxSettings.tax_ppn);
    }
    const globalPpn = page.props.billingSettings?.tax_ppn ?? page.props.taxSettings?.tax_ppn;
    return Number(globalPpn !== undefined && globalPpn !== null ? globalPpn : 11);
});

const ppnAmount = computed(() => {
    if (form.service_status === 'gratis' || form.service_status === 'free_home') return 0;
    const base = Number(form.base_amount || 0);
    if (base <= 0 || !form.enable_tax || ppnPercent.value <= 0) return 0;
    return Math.round(base * (ppnPercent.value / 100));
});

const totalWithPpn = computed(() => {
    if (form.service_status === 'gratis' || form.service_status === 'free_home') return 0;
    const base = Number(form.base_amount || 0);
    return base + ppnAmount.value;
});

watch(() => form.enable_tax, (val) => {
    if (!canToggleTax.value && !val) {
        form.enable_tax = true;
    }
});

watch(isAffiliateAccount, (val) => {
    if (val && (form.service_status === 'gratis' || form.service_status === 'free_home')) {
        form.service_status = 'berbayar';
    }
}, { immediate: true });

watch(() => form.service_status, (newStatus) => {
    if (newStatus === 'gratis') {
        form.base_amount = 0;
        form.installation_fee = 0;
    } else if (newStatus === 'free_home') {
        form.package_id = '';
        form.base_amount = 0;
        form.installation_fee = 0;
    } else {
        applyPackagePricing();
    }
});

watch(() => form.package_id, (newId) => {
    if (registration_type.value === 'reseller') return;
    if (form.service_status === 'gratis' || form.service_status === 'free_home') {
        form.base_amount = 0;
        form.installation_fee = 0;
        return;
    }
    applyPackagePricing(newId);
});

watch(registration_type, (type) => {
    if (type === 'reseller') {
        form.is_reseller = true;
        form.package_id = '';
        form.base_amount = 0;
        form.installation_fee = 0;
    } else if (type === 'both') {
        form.is_reseller = true;
    } else {
        form.is_reseller = false;
    }
});

const selectedPackage = computed(() => {
    return props.packages?.find(p => String(p.id) === String(form.package_id)) || null;
});

// Poin 1: Tarif Standar Wilayah
const standardAreaInstallationFee = computed(() => {
    if (!selectedPackage.value) return 0;

    const areaFees = selectedPackage.value.area_installation_fees;
    if (areaFees && form.area) {
        const areaNameClean = form.area.toLowerCase().trim();
        if (Array.isArray(areaFees)) {
            const found = areaFees.find(item => 
                (item.area_name && item.area_name.toLowerCase().trim() === areaNameClean) ||
                (item.name && item.name.toLowerCase().trim() === areaNameClean)
            );
            if (found && found.fee !== undefined && found.fee !== null) {
                return Number(found.fee);
            }
        } else if (typeof areaFees === 'object') {
            for (const [key, val] of Object.entries(areaFees)) {
                if (key.toLowerCase().trim() === areaNameClean && val && val.fee !== undefined) {
                    return Number(val.fee);
                }
            }
        }
    }

    return Number(selectedPackage.value.installation_fee || 0);
});

// Poin 2: Opsi Pilihan Biaya Pasang Baru untuk Portal Sales
const availableInstallationOptions = computed(() => {
    if (!isSalesPortal.value || !selectedPackage.value || form.service_status !== 'berbayar') return [];

    let rawOptions = [];
    const areaFees = selectedPackage.value.area_installation_fees;
    if (areaFees && form.area) {
        const areaNameClean = form.area.toLowerCase().trim();
        if (Array.isArray(areaFees)) {
            const found = areaFees.find(item => 
                (item.area_name && item.area_name.toLowerCase().trim() === areaNameClean) ||
                (item.name && item.name.toLowerCase().trim() === areaNameClean)
            );
            if (found && Array.isArray(found.allowed_options) && found.allowed_options.length) {
                rawOptions = [...found.allowed_options];
            }
        }
    }

    // Pastikan standar area masuk dalam opsi jika opsi sales belum didefinisikan secara khusus
    const standardFee = standardAreaInstallationFee.value;
    if (!rawOptions.includes(standardFee)) {
        rawOptions.push(standardFee);
    }

    const uniqueVals = [...new Set(rawOptions.map(Number))].sort((a, b) => a - b);

    return uniqueVals.map(val => {
        let label = `Rp ${Number(val).toLocaleString('id-ID')}`;
        let tag = 'Opsi PSB';
        let isPromo = val === 0;
        const pkgStandardFee = Number(selectedPackage.value?.installation_fee || 120000);
        if (isPromo) {
            tag = '🎁 Promo Gratis';
            label = 'Rp 0 (Bebas Biaya)';
        } else if (val === standardFee && standardFee > 0) {
            tag = `🏷️ Standar ${form.area || 'Area'}`;
        } else if (val === pkgStandardFee || val === 120000) {
            tag = 'Biaya Normal Standar';
        }
        return {
            value: val,
            label,
            tag,
            isStandard: val === standardFee,
            isPromo,
        };
    });
});

function selectInstallationFee(fee) {
    form.installation_fee = Number(fee);
}

watch(() => form.area, (newArea) => {
    if (form.package_id && form.service_status === 'berbayar') {
        if (!isSalesPortal.value) {
            form.installation_fee = standardAreaInstallationFee.value;
        } else {
            const allowed = availableInstallationOptions.value.map(o => Number(o.value));
            if (!allowed.includes(Number(form.installation_fee))) {
                form.installation_fee = standardAreaInstallationFee.value;
            }
        }
    }
});

function packageMonthlyTariff(pkg) {
    return Number(pkg?.current_price ?? (pkg?.is_promo && pkg?.promo_price != null ? pkg.promo_price : pkg?.price) ?? 0);
}

function formatCurrency(value) {
    return Number(value || 0).toLocaleString('id-ID');
}

function applyPackagePricing(packageId = form.package_id) {
    const pkg = props.packages.find(p => String(p.id) === String(packageId));
    form.base_amount = pkg ? packageMonthlyTariff(pkg) : 0;
    if (form.service_status !== 'berbayar') {
        form.installation_fee = 0;
        return;
    }
    form.installation_fee = standardAreaInstallationFee.value;
}

function handleCoordinatePaste(field) {
    const raw = String(field === 'lat' ? form.latitude : form.longitude).trim();
    if (!raw) return;

    // Check Google Maps URL
    const urlMatch = raw.match(/@(-?\d+(?:[.,]\d+)?),(-?\d+(?:[.,]\d+)?)/) ||
                     raw.match(/[?&]q=(-?\d+(?:[.,]\d+)?),(-?\d+(?:[.,]\d+)?)/);
    if (urlMatch) {
        let lat = parseFloat(urlMatch[1].replace(',', '.'));
        let lng = parseFloat(urlMatch[2].replace(',', '.'));
        if (Math.abs(lat) > 90 || (lat > 20 && lng <= 20)) { const t = lat; lat = lng; lng = t; }
        if (lat > 5.0 && lat < 12.0 && lng >= 95.0 && lng <= 145.0) lat = -Math.abs(lat);
        if (lng < 0 && Math.abs(lng) >= 95.0 && Math.abs(lng) <= 145.0) lng = Math.abs(lng);
        form.latitude = lat.toFixed(6);
        form.longitude = lng.toFixed(6);
        return;
    }

    // Check paired coordinates
    const pairMatch = raw.match(/^(-?\d+(?:[.,]\d+)?)\s*[,/ ;|]\s*(-?\d+(?:[.,]\d+)?)$/);
    if (pairMatch) {
        let lat = parseFloat(pairMatch[1].replace(',', '.'));
        let lng = parseFloat(pairMatch[2].replace(',', '.'));
        if (!isNaN(lat) && !isNaN(lng)) {
            if (Math.abs(lat) > 90 || (lat > 20 && lng <= 20)) { const t = lat; lat = lng; lng = t; }
            if (lat > 5.0 && lat < 12.0 && lng >= 95.0 && lng <= 145.0) lat = -Math.abs(lat);
            if (lng < 0 && Math.abs(lng) >= 95.0 && Math.abs(lng) <= 145.0) lng = Math.abs(lng);
            form.latitude = lat.toFixed(6);
            form.longitude = lng.toFixed(6);
            return;
        }
    }

    // Single number comma normalization
    if (raw.includes(',')) {
        if (field === 'lat') form.latitude = raw.replace(',', '.');
        else form.longitude = raw.replace(',', '.');
    }
}

function getLocation() {
    if (navigator.geolocation) {
        navigator.geolocation.getCurrentPosition(
            (position) => {
                form.latitude = position.coords.latitude.toFixed(6);
                form.longitude = position.coords.longitude.toFixed(6);
            },
            (error) => {
                alert('Gagal mendapatkan lokasi: ' + error.message);
            }
        );
    } else {
        alert('Geolocation tidak didukung oleh browser Anda.');
    }
}

function submit() {
    // Combine address parts into one string to match the backend expectation
    const addressParts = [
        form.address_detail,
        form.rt_rw ? `RT/RW: ${form.rt_rw}` : '',
        form.village ? `Kel. ${form.village}` : '',
        form.district ? `Kec. ${form.district}` : ''
    ].filter(Boolean).join(', ');
    
    form.transform((data) => ({
        ...data,
        address: addressParts || '-',
    })).post(props.affiliatePortal ? '/affiliate/booking' : '/customers', {
        onSuccess: () => {
            // Sukses diarahkan oleh controller
        },
        onError: (errors) => {
            const firstErr = errors.email || errors.odp_id || errors.port_number || errors.ont_id || errors.ont_serial_number || errors.pppoe_user;
            if (firstErr) {
                Swal.fire({
                    icon: 'error',
                    title: errors.email ? 'Email Sudah Terdaftar' : 'Periksa Kembali Isian Data',
                    text: firstErr,
                });
            }
        }
    });
}

const showBookingTutorialModal = ref(false);
const bookingVideoRef = ref(null);
const bookingChapters = [
    { stamp: '00:23', time: 23.10, label: '1. 3 Pintasan Buka Booking' },
    { stamp: '01:07', time: 67.10, label: '2. Personal & KTP' },
    { stamp: '01:45', time: 104.51, label: '3. Lokasi, BC & Auto GPS' },
    { stamp: '02:37', time: 157.42, label: '4. Paket, PPN & PSB' },
    { stamp: '03:25', time: 204.55, label: '5. Lacak Status Pasang' },
    { stamp: '03:53', time: 232.63, label: '6. Komisi & Prorata' },
    { stamp: '04:40', time: 280.33, label: '7. Tim & Tarik Saldo' },
];
const closeBookingTutorialModal = () => {
    if (bookingVideoRef.value) bookingVideoRef.value.pause();
    showBookingTutorialModal.value = false;
};
const seekBookingTutorial = (seconds) => {
    if (!bookingVideoRef.value) return;
    bookingVideoRef.value.currentTime = seconds;
    bookingVideoRef.value.play().catch(() => {});
};
</script>

<style>
html.dark .affiliate-workspace .bg-white {
    background-color: var(--sales-surface, #0d172a) !important;
    border-color: var(--sales-line, #1d3252) !important;
}
html.dark .affiliate-workspace .bg-gray-50,
html.dark .affiliate-workspace .bg-gray-100,
html.dark .affiliate-workspace .bg-slate-50 {
    background-color: var(--sales-subtle, #091120) !important;
    border-color: var(--sales-line, #1d3252) !important;
}
html.dark .affiliate-workspace :is(.text-gray-900, .text-gray-800, .text-slate-900, .text-slate-800, .text-indigo-950, .text-indigo-900) {
    color: var(--sales-text, #f1f7ff) !important;
}
html.dark .affiliate-workspace :is(.text-gray-700, .text-gray-600, .text-slate-700, .text-slate-600) {
    color: #cbd8eb !important;
}
html.dark .affiliate-workspace :is(.text-gray-500, .text-gray-400, .text-slate-500, .text-slate-400) {
    color: #7c96b8 !important;
}
html.dark .affiliate-workspace :is(input, select, textarea) {
    background-color: var(--sales-subtle, #091120) !important;
    color: var(--sales-text, #f1f7ff) !important;
    border-color: var(--sales-line, #1d3252) !important;
}
html.dark .affiliate-workspace .border-gray-100,
html.dark .affiliate-workspace .border-gray-200,
html.dark .affiliate-workspace .border-gray-300,
html.dark .affiliate-workspace .border-slate-200 {
    border-color: var(--sales-line, #1d3252) !important;
}
</style>
