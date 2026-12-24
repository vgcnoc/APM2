<template>
    <AppLayout title="Data Migration Center">
        <div class="py-8 bg-slate-50 min-h-screen">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
                
                <!-- HEADER & STATUS BAR -->
                <div class="bg-gradient-to-r from-slate-900 via-indigo-950 to-slate-900 rounded-2xl shadow-xl p-6 lg:p-8 text-white relative overflow-hidden border border-indigo-900/50">
                    <div class="absolute -right-10 -bottom-10 w-64 h-64 bg-indigo-500/10 rounded-full blur-3xl pointer-events-none"></div>
                    <div class="absolute -left-10 -top-10 w-64 h-64 bg-cyan-500/10 rounded-full blur-3xl pointer-events-none"></div>

                    <div class="relative z-10 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-6">
                        <div>
                            <div class="flex flex-wrap items-center gap-3">
                                <span class="px-3 py-1 rounded-full text-xs font-semibold bg-indigo-500/30 text-indigo-300 border border-indigo-500/40 tracking-wide uppercase">
                                    Enterprise Data Center
                                </span>
                                <span class="flex items-center gap-1.5 text-xs text-emerald-400 font-medium">
                                    <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                                    Multi-Company &amp; Instant Sync Ready
                                </span>
                                <span
                                    v-if="presetProfile.label"
                                    class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-cyan-500/20 text-cyan-200 border border-cyan-400/40"
                                >
                                    ⚙️ Preset: {{ presetProfile.label }}
                                </span>
                                <button
                                    type="button"
                                    @click="showMigrationGuide = !showMigrationGuide"
                                    class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold transition cursor-pointer border"
                                    :class="showMigrationGuide ? 'bg-amber-400 text-slate-950 border-amber-300 shadow-sm' : 'bg-white/10 hover:bg-white/20 !text-white border-white/25'"
                                >
                                    <span>📖</span>
                                    <span>{{ showMigrationGuide ? 'Tutup Panduan Migrasi' : 'Panduan Lengkap Migrasi & Cutover' }}</span>
                                </button>
                            </div>
                            <h1 class="text-2xl sm:text-3xl font-black tracking-tight mt-2 !text-white drop-shadow-sm">
                                ⚡ Data Migration Center
                            </h1>
                            <p class="text-sm sm:text-base !text-indigo-100/90 mt-1 max-w-3xl leading-relaxed">
                                Pusat migrasi massal lintas perusahaan: impor Excel/CSV (dengan <span class="!text-indigo-200 font-bold">Smart Column Mapper</span>),
                                tarik langsung 1-klik dari <span class="!text-indigo-200 font-bold">Router MikroTik</span>, hingga migrasi <span class="!text-indigo-200 font-bold">FreeRADIUS Billing Sebelah</span>.
                            </p>
                        </div>

                        <!-- System Reference Chips -->
                        <div class="grid gap-2.5 text-xs" :class="presetProfile.network ? 'grid-cols-2 sm:grid-cols-4' : 'grid-cols-3'">
                            <div class="bg-slate-800/80 backdrop-blur rounded-xl p-3 border border-slate-700/60 shadow-sm">
                                <span class="!text-slate-300 block text-[11px] font-medium">Master Area</span>
                                <span class="text-base font-extrabold text-indigo-400">{{ references?.areas?.length || 0 }}</span>
                                <span class="!text-slate-400 ml-1">wilayah</span>
                            </div>
                            <div class="bg-slate-800/80 backdrop-blur rounded-xl p-3 border border-slate-700/60 shadow-sm">
                                <span class="!text-slate-300 block text-[11px] font-medium">Paket Aktif</span>
                                <span class="text-base font-extrabold text-cyan-400">{{ references?.packages?.length || 0 }}</span>
                                <span class="!text-slate-400 ml-1">layanan</span>
                            </div>
                            <div v-if="presetProfile.network" class="bg-slate-800/80 backdrop-blur rounded-xl p-3 border border-slate-700/60 shadow-sm">
                                <span class="!text-slate-300 block text-[11px] font-medium">Perangkat FTTH</span>
                                <span class="text-base font-extrabold text-emerald-400">
                                    {{ references?.olts?.length || 0 }} OLT / {{ references?.odps?.length || 0 }} ODP
                                </span>
                            </div>
                            <div class="bg-slate-800/80 backdrop-blur rounded-xl p-3 border border-slate-700/60 shadow-sm">
                                <span class="!text-slate-300 block text-[11px] font-medium">Karyawan & SDM</span>
                                <span class="text-base font-extrabold text-amber-400">{{ references?.employees_count || 0 }}</span>
                                <span class="!text-slate-400 ml-1">orang</span>
                            </div>
                        </div>
                    </div>

                    <!-- TARGET COMPANY & MIGRATION MODE BAR -->
                    <div class="relative z-10 mt-6 pt-5 border-t border-indigo-800/60 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-indigo-200">🏢 Perusahaan / Mitra Tujuan:</span>
                            <select
                                v-if="is_holding_super_admin && companies.length > 1"
                                v-model="selectedTargetCompanyId"
                                @change="switchTargetCompany"
                                class="rounded-xl bg-slate-900/90 border border-indigo-500/60 text-white text-xs sm:text-sm font-bold px-3.5 py-2 focus:ring-2 focus:ring-cyan-400"
                            >
                                <option v-for="comp in companies" :key="comp.id" :value="comp.id">
                                    {{ comp.name }} ({{ comp.code || 'ID ' + comp.id }}) {{ comp.is_holding ? '— PUSAT' : '— MITRA' }}
                                </option>
                            </select>
                            <span
                                v-else
                                class="inline-flex items-center gap-1.5 rounded-xl bg-slate-900/90 border border-cyan-500/50 text-cyan-200 text-xs sm:text-sm font-bold px-3.5 py-2"
                            >
                                <span>🔒</span>
                                <span>{{ targetCompanyLabel }} — Mode Mandiri</span>
                            </span>
                            <span class="text-[11px] text-indigo-200/90">
                                Seluruh data migrasi akan otomatis terisolasi ke perusahaan ini.
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-2">
                            <button
                                type="button"
                                @click="activeMigrationMode = 'file'"
                                :class="activeMigrationMode === 'file' ? 'bg-white text-indigo-900 shadow-md' : 'bg-slate-800/80 text-indigo-100 hover:bg-slate-800 border border-indigo-700/60'"
                                class="px-3.5 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                            >
                                📊 Impor Excel / CSV
                            </button>
                            <button
                                v-if="presetProfile.customers || presetProfile.vouchers"
                                type="button"
                                @click="activeMigrationMode = 'mikrotik'"
                                :class="activeMigrationMode === 'mikrotik' ? 'bg-amber-400 text-slate-900 shadow-md' : 'bg-slate-800/80 text-indigo-100 hover:bg-slate-800 border border-indigo-700/60'"
                                class="px-3.5 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                            >
                                ⚡ 1-Klik Tarik MikroTik
                            </button>
                            <button
                                v-if="presetProfile.customers"
                                type="button"
                                @click="activeMigrationMode = 'freeradius'"
                                :class="activeMigrationMode === 'freeradius' ? 'bg-cyan-400 text-slate-900 shadow-md' : 'bg-slate-800/80 text-indigo-100 hover:bg-slate-800 border border-indigo-700/60'"
                                class="px-3.5 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer"
                            >
                                🗄️ Billing RADIUS Sebelah
                            </button>
                            <button
                                type="button"
                                @click="syncMigrationToRadius"
                                :disabled="isSyncingRadiusMigration"
                                class="px-3.5 py-2 rounded-xl text-xs font-extrabold transition cursor-pointer bg-emerald-500 hover:bg-emerald-400 text-slate-950 shadow-md disabled:opacity-50"
                                title="Sinkronkan seluruh pelanggan & paket perusahaan terpilih ke database RADIUS VizBill sebelum/saat cutover"
                            >
                                {{ isSyncingRadiusMigration ? '⏳ Sync RADIUS...' : '🔄 Sync Akun → RADIUS' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- PANDUAN INTERAKTIF MIGRASI & CUTOVER ZERO-DOWNTIME             -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div v-if="showMigrationGuide" class="bg-white rounded-2xl shadow-sm border border-indigo-200 overflow-hidden">
                    <div class="bg-gradient-to-r from-indigo-50 via-cyan-50/70 to-emerald-50 px-6 py-4 border-b border-indigo-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <h2 class="text-base sm:text-lg font-black text-slate-900 flex items-center gap-2">
                                <span>📖</span>
                                <span>Panduan Lengkap Migrasi ke VizBill (Zero-Downtime)</span>
                            </h2>
                            <p class="text-xs text-slate-600 mt-0.5">
                                Ikuti 5 tahap di bawah untuk pindah dari <strong>RLRadius, MSRadius, MixRADIUS, Router MikroTik, atau Excel/CSV</strong> ke <strong>{{ targetCompanyLabel }}</strong> tanpa memutus pelanggan.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="showMigrationGuide = false"
                            class="self-start sm:self-center px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-200 text-xs font-bold text-slate-700 cursor-pointer"
                        >
                            ✕ Tutup
                        </button>
                    </div>

                    <div class="p-6 space-y-6">
                        <!-- Ringkasan 5 Tahap Alur -->
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="font-black text-indigo-700 mb-1">1. Pilih Target Perusahaan</div>
                                <p class="text-slate-600 leading-relaxed">Pastikan dropdown tujuan (Pusat / Mitra seperti <strong>{{ targetCompanyLabel }}</strong>) &amp; Area sudah sesuai.</p>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="font-black text-cyan-700 mb-1">2. Tarik Data Sistem Lama</div>
                                <p class="text-slate-600 leading-relaxed">Impor lewat <strong>Billing RADIUS Sebelah</strong>, <strong>Excel/CSV</strong>, atau <strong>1-Klik MikroTik</strong>. Router lama tetap menyala.</p>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="font-black text-emerald-700 mb-1">3. Sync Akun → RADIUS</div>
                                <p class="text-slate-600 leading-relaxed">Klik <strong>🔄 Sync Akun → RADIUS</strong> agar seluruh paket &amp; user masuk ke database RADIUS VizBill.</p>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="font-black text-amber-700 mb-1">4. Daftarkan NAS / Router</div>
                                <p class="text-slate-600 leading-relaxed">Tambah router di <strong>MikroTik &amp; RADIUS → NAS / Router</strong>, klik <strong>Terapkan NAS</strong> &amp; salin script.</p>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                                <div class="font-black text-rose-700 mb-1">5. Cutover &amp; Uji 1-2 User</div>
                                <p class="text-slate-600 leading-relaxed">Arahkan IP RADIUS MikroTik ke VizBill, disable RLRadius lama, lalu tes reconnect &amp; isolir.</p>
                            </div>
                        </div>

                        <!-- Pilih Skenario Sumber Data -->
                        <div class="border border-slate-200 rounded-2xl overflow-hidden">
                            <div class="bg-slate-50 px-4 py-3 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
                                <span class="text-xs font-extrabold text-slate-800 uppercase tracking-wider">Pilih Jalur Sesuai Sistem Lama Anda:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    <button
                                        type="button"
                                        @click="activeGuideTab = 'radius'"
                                        :class="activeGuideTab === 'radius' ? 'bg-cyan-600 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer transition"
                                    >
                                        🗄️ RLRadius / MSRadius / MixRADIUS
                                    </button>
                                    <button
                                        type="button"
                                        @click="activeGuideTab = 'excel'"
                                        :class="activeGuideTab === 'excel' ? 'bg-indigo-600 text-white' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer transition"
                                    >
                                        📊 Excel / CSV Lengkap
                                    </button>
                                    <button
                                        type="button"
                                        @click="activeGuideTab = 'mikrotik'"
                                        :class="activeGuideTab === 'mikrotik' ? 'bg-amber-500 text-slate-950' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-100'"
                                        class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer transition"
                                    >
                                        ⚡ Langsung dari MikroTik
                                    </button>
                                </div>
                            </div>

                            <!-- Tab Detail: RLRadius / MSRadius / MixRADIUS -->
                            <div v-if="activeGuideTab === 'radius'" class="p-5 space-y-3 text-xs text-slate-700">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="font-extrabold text-sm text-slate-900">Jalur A: Dari RLRadius / MSRadius / MixRADIUS (FreeRADIUS + Export Excel)</div>
                                    <button
                                        type="button"
                                        @click="activeMigrationMode = 'freeradius'"
                                        class="px-3 py-1.5 rounded-lg bg-cyan-600 hover:bg-cyan-700 text-white font-bold cursor-pointer shrink-0"
                                    >
                                        Buka Tab Billing RADIUS Sebelah →
                                    </button>
                                </div>
                                <ol class="list-decimal pl-5 space-y-1.5 leading-relaxed">
                                    <li><strong>Jika punya Backup SQL / Akses MySQL FreeRADIUS</strong>: buka tab <strong>🗄️ Billing RADIUS Sebelah</strong>, upload file <code class="px-1 py-0.5 bg-slate-100 rounded">.sql</code> (tabel <code class="px-1 py-0.5 bg-slate-100 rounded">radcheck</code>, <code class="px-1 py-0.5 bg-slate-100 rounded">radusergroup</code>, <code class="px-1 py-0.5 bg-slate-100 rounded">radgroupreply</code>) atau masukkan host MySQL Read-Only, lalu cocokkan <em>Groupname</em> ke Paket Layanan.</li>
                                    <li><strong>Jika sistem lama Cloud SaaS penuh</strong> (tidak punya akses SQL): export <strong>Excel/CSV Pelanggan</strong> dari panel RLRadius/MSRadius/MixRADIUS, lalu impor di tab <strong>📊 Impor Excel / CSV</strong> (kategori <strong>{{ categories.customers?.title || 'Data Pelanggan' }}</strong>) memakai <em>Smart Column Mapper</em>.</li>
                                    <li><strong>Kombinasi terbaik</strong>: impor PPPoE &amp; Paket dari SQL/MySQL dulu (atau langsung dari Excel bila sudah ada kolom PPPoE), lalu bila nama/No. WA masih placeholder dari FreeRADIUS, lengkapi lewat impor Excel/CSV mode duplikat <strong>Update</strong>.</li>
                                    <li>Terakhir, klik <strong>🔄 Sync Akun → RADIUS</strong> agar seluruh akun masuk ke tabel RADIUS VizBill tanpa menyentuh router lama.</li>
                                </ol>
                            </div>

                            <!-- Tab Detail: Excel / CSV Lengkap -->
                            <div v-else-if="activeGuideTab === 'excel'" class="p-5 space-y-3 text-xs text-slate-700">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="font-extrabold text-sm text-slate-900">Jalur B: Impor Excel / CSV Lengkap (Smart Column Mapper)</div>
                                    <button
                                        type="button"
                                        @click="activeMigrationMode = 'file'"
                                        class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold cursor-pointer shrink-0"
                                    >
                                        Buka Tab Impor Excel / CSV →
                                    </button>
                                </div>
                                <ol class="list-decimal pl-5 space-y-1.5 leading-relaxed">
                                    <li>Urutan impor yang disarankan untuk preset <strong>{{ presetProfile.label }}</strong>: <strong>{{ recommendedImportOrderText }}</strong>.</li>
                                    <li>Upload file <code class="px-1 py-0.5 bg-slate-100 rounded">.xlsx</code> / <code class="px-1 py-0.5 bg-slate-100 rounded">.csv</code>, cocokan kolom sumber ke target di <strong>Smart Column Mapper</strong> (tidak perlu ubah format kolom asli).</li>
                                    <li>Jalankan <strong>Dry-Run Validasi</strong> terlebih dahulu. Jika ada baris invalid, unduh Laporan Error CSV, perbaiki, lalu klik <strong>Eksekusi Impor</strong>.</li>
                                </ol>
                            </div>

                            <!-- Tab Detail: MikroTik -->
                            <div v-else class="p-5 space-y-3 text-xs text-slate-700">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                    <div class="font-extrabold text-sm text-slate-900">Jalur C: Tarik Langsung dari Router MikroTik (/ppp/secret &amp; /ip/hotspot/user)</div>
                                    <button
                                        type="button"
                                        @click="activeMigrationMode = 'mikrotik'"
                                        class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold cursor-pointer shrink-0"
                                    >
                                        Buka Tab 1-Klik Tarik MikroTik →
                                    </button>
                                </div>
                                <ol class="list-decimal pl-5 space-y-1.5 leading-relaxed">
                                    <li>Pilih mode <strong>PPPoE Secrets</strong> atau <strong>Hotspot Users</strong>, pilih router atau isi IP + Port API (<code class="px-1 py-0.5 bg-slate-100 rounded">8728</code>) + kredensial RouterOS, lalu klik <strong>🔍 Scan Router MikroTik Sekarang</strong>.</li>
                                    <li>Nama &amp; No. WA di <em>comment</em> MikroTik otomatis diekstrak, dan profil dicocokkan dengan Paket / Profil Voucher VizBill.</li>
                                    <li>Centang <strong>Mode Zero-Downtime</strong> jika router belum siap pindah ke RADIUS VizBill, eksekusi impor, lalu klik <strong>🔄 Sync Akun → RADIUS</strong> saat siap cutover.</li>
                                </ol>
                            </div>
                        </div>

                        <!-- Tahap Cutover MikroTik & Checklist Interaktif -->
                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 text-xs">
                            <div class="p-4 rounded-xl bg-amber-50/70 border border-amber-200 space-y-2">
                                <div class="font-black text-amber-950 text-sm">⚡ Langkah Cutover di MikroTik (Lakukan saat jam sepi)</div>
                                <ul class="list-disc pl-4 space-y-1 text-amber-950/90 leading-relaxed">
                                    <li>Pastikan sudah klik <strong>🔄 Sync Akun → RADIUS</strong> (untuk <strong>{{ targetCompanyLabel }}</strong>).</li>
                                    <li>Di menu <strong>MikroTik &amp; RADIUS → NAS / Router</strong>, daftarkan router, klik <strong>Validasi &amp; Terapkan NAS</strong> hingga status <em>Live Synced</em>, lalu salin script RouterOS.</li>
                                    <li>Di Winbox: pastikan OpenVPN tunnel (jika pakai VPN NAS) sudah <em>Running</em>, tambahkan/arahkan <code class="px-1 py-0.5 bg-amber-100 rounded">/radius</code> ke IP VizBill + Secret yang sama, aktifkan <code class="px-1 py-0.5 bg-amber-100 rounded">/ppp aaa use-radius=yes</code> &amp; <strong>RADIUS Incoming (CoA port 3799)</strong>, lalu <strong>Disable</strong> (jangan hapus dulu) entry RLRadius lama.</li>
                                    <li>Uji <strong>1–2 user PPPoE</strong> (kick session di Winbox agar reconnect), lalu cek <strong>Access-Accept</strong> di Log Autentikasi &amp; tes Isolir/Buka Isolir.</li>
                                </ul>
                            </div>

                            <div class="p-4 rounded-xl bg-emerald-50/70 border border-emerald-200 space-y-3">
                                <div class="font-black text-emerald-950 text-sm">✅ Checklist Kesiapan Cutover</div>
                                <div class="space-y-2 text-emerald-950">
                                    <label v-for="(item, idx) in guideChecklist" :key="idx" class="flex items-start gap-2 cursor-pointer">
                                        <input type="checkbox" v-model="item.done" class="mt-0.5 rounded text-emerald-600" />
                                        <span :class="item.done ? 'line-through text-emerald-700/70' : 'font-medium'">{{ item.label }}</span>
                                    </label>
                                </div>
                                <div class="pt-2 border-t border-emerald-200/80 flex flex-wrap gap-2">
                                    <button type="button" @click="syncMigrationToRadius" :disabled="isSyncingRadiusMigration" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer disabled:opacity-50">
                                        {{ isSyncingRadiusMigration ? '⏳ Sync RADIUS...' : '🔄 Sync Akun → RADIUS' }}
                                    </button>
                                    <Link href="/radius/nas" class="px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-100 text-emerald-900 border border-emerald-300 font-bold">
                                        🌐 NAS / Router
                                    </Link>
                                    <Link href="/radius/auth-logs" class="px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-100 text-emerald-900 border border-emerald-300 font-bold">
                                        📜 Log Autentikasi
                                    </Link>
                                    <Link href="/radius/online-users" class="px-3 py-1.5 rounded-lg bg-white hover:bg-emerald-100 text-emerald-900 border border-emerald-300 font-bold">
                                        🟢 Pengguna Online
                                    </Link>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- MODE 2: 1-KLIK TARIK INSTAN DARI ROUTER MIKROTIK               -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div v-if="activeMigrationMode === 'mikrotik'" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <h2 class="text-lg font-black text-slate-900">⚡ 1-Klik Tarik Data Pelanggan & Voucher dari MikroTik</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Terhubung langsung ke API RouterOS (`/ppp/secret` & `/ip/hotspot/user`) lalu impor ke <strong>{{ targetCompanyLabel }}</strong>.</p>
                        </div>
                        <div class="flex gap-2">
                            <button v-if="presetProfile.customers" type="button" @click="mikrotikForm.mode = 'pppoe'; mikrotikScanResult = null" :class="mikrotikForm.mode === 'pppoe' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">PPPoE Secrets</button>
                            <button v-if="presetProfile.vouchers" type="button" @click="mikrotikForm.mode = 'hotspot'; mikrotikScanResult = null" :class="mikrotikForm.mode === 'hotspot' ? 'bg-indigo-600 text-white' : 'bg-slate-100 text-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">Hotspot Users</button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-5 gap-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">Pilih Router Terdaftar (Opsional)</label>
                            <select v-model="mikrotikForm.router_id" class="w-full rounded-lg border-slate-300 text-xs">
                                <option value="">— Input IP & Kredensial Manual —</option>
                                <option v-for="rt in (references?.routers || [])" :key="rt.id" :value="rt.id">
                                    {{ rt.name }} ({{ rt.nas?.vpn_ip || rt.nas?.nasname || 'No IP' }}:{{ rt.api_port || 8728 }})
                                </option>
                            </select>
                        </div>
                        <template v-if="!mikrotikForm.router_id">
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">IP / Host Router</label>
                                <input v-model="mikrotikForm.host" type="text" placeholder="103.x.x.x / 10.8.0.x" class="w-full rounded-lg border-slate-300 text-xs" />
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Port API</label>
                                <input v-model="mikrotikForm.port" type="number" placeholder="8728" class="w-full rounded-lg border-slate-300 text-xs" />
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Username</label>
                                    <input v-model="mikrotikForm.username" type="text" placeholder="admin" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Password</label>
                                    <input v-model="mikrotikForm.password" type="password" placeholder="••••••" class="w-full rounded-lg border-slate-300 text-xs" />
                                </div>
                            </div>
                        </template>
                        <div class="md:col-span-5 flex items-center justify-end pt-1">
                            <button type="button" @click="scanMikrotikRouter" :disabled="isScanningMikrotik" class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-extrabold shadow-sm cursor-pointer disabled:opacity-50">
                                {{ isScanningMikrotik ? '⏳ Menghubungi Router MikroTik...' : '🔍 Scan Router MikroTik Sekarang' }}
                            </button>
                        </div>
                    </div>

                    <div v-if="mikrotikScanResult" class="space-y-5">
                        <!-- PERINGATAN KERAS: PASSWORD TERSENSOR (*****) OLEH MIKROTIK -->
                        <div
                            v-if="(mikrotikScanResult.masked_passwords_count || 0) > 0"
                            class="p-4 rounded-xl bg-rose-50 border-2 border-rose-300 text-rose-950 space-y-2.5 shadow-sm"
                        >
                            <div class="flex items-start gap-2.5">
                                <span class="text-lg leading-none">⛔</span>
                                <div class="text-xs space-y-1 flex-1">
                                    <div class="font-black text-sm text-rose-900">
                                        Terdeteksi {{ mikrotikScanResult.masked_passwords_count }} Akun dengan Password Tersensor (*****) dari MikroTik!
                                    </div>
                                    <p class="leading-relaxed">
                                        User API MikroTik (grup <strong>{{ mikrotikScanResult.api_user_group || 'VIZBILL-API' }}</strong>) belum memiliki izin policy <code class="px-1 py-0.5 bg-rose-100 rounded font-bold">sensitive</code>, sehingga RouterOS menyensor semua password PPPoE/Hotspot menjadi <code class="px-1 py-0.5 bg-rose-100 rounded font-bold">*****</code>. Tombol impor dikunci otomatis agar tidak merusak autentikasi RADIUS pelanggan.
                                    </p>
                                    <p class="font-bold text-rose-900 pt-1">Langkah perbaikan (10 detik):</p>
                                    <ol class="list-decimal pl-4 space-y-1">
                                        <li>Buka <strong>Winbox → New Terminal</strong> pada router <strong>{{ mikrotikScanResult.router_label }}</strong> lalu jalankan perintah ini:</li>
                                    </ol>
                                    <div class="flex flex-col sm:flex-row sm:items-center gap-2 bg-slate-900 text-emerald-300 font-mono text-[11px] px-3 py-2 rounded-lg">
                                        <code class="break-all flex-1">{{ mikrotikScanResult.fix_command }}</code>
                                        <button
                                            type="button"
                                            @click="copyMikrotikFixCommand(mikrotikScanResult.fix_command)"
                                            class="px-2.5 py-1 rounded bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-sans font-extrabold text-[11px] shrink-0 cursor-pointer"
                                        >
                                            📋 Salin Perintah
                                        </button>
                                    </div>
                                    <p class="pt-0.5">
                                        Setelah dijalankan, klik kembali <strong>🔍 Scan Router MikroTik Sekarang</strong> (jika sebelumnya sudah terlanjur mengimpor, pilih <strong>Duplikat: Timpa (Update)</strong> lalu klik <strong>🔄 Sync Akun → RADIUS</strong>).
                                    </p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-200"><span class="text-slate-500 block">Total Ditemukan</span><strong class="text-lg text-indigo-800">{{ mikrotikScanResult.stats?.total || 0 }}</strong></div>
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200"><span class="text-slate-500 block">Status Aktif</span><strong class="text-lg text-emerald-700">{{ mikrotikScanResult.stats?.active || 0 }}</strong></div>
                            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200"><span class="text-slate-500 block">Disabled / Isolir</span><strong class="text-lg text-amber-700">{{ mikrotikScanResult.stats?.disabled || 0 }}</strong></div>
                            <div class="p-3 rounded-xl bg-cyan-50 border border-cyan-200"><span class="text-slate-500 block">Profil Paket</span><strong class="text-lg text-cyan-800">{{ mikrotikScanResult.profiles?.length || 0 }}</strong></div>
                        </div>

                        <!-- Pemetaan Harga & Paket per Profil MikroTik -->
                        <div class="border border-slate-200 rounded-xl overflow-hidden">
                            <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 text-xs font-extrabold text-slate-800">
                                Mapping Profil MikroTik → Paket Layanan ({{ targetCompanyLabel }})
                            </div>
                            <div class="overflow-x-auto w-full">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Profil MikroTik</th>
                                        <th class="px-3 py-2 text-left">Rate-Limit</th>
                                        <th class="px-3 py-2 text-center">Jumlah User</th>
                                        <th class="px-3 py-2 text-left">Cocokkan ke Paket Ada (Opsional)</th>
                                        <th class="px-3 py-2 text-left">Harga (Jika Buat Baru)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="prof in mikrotikScanResult.profiles" :key="prof.name">
                                        <td class="px-3 py-2 font-bold text-slate-800">{{ prof.name }}</td>
                                        <td class="px-3 py-2 font-mono text-slate-600">{{ prof.rate_limit || '-' }}</td>
                                        <td class="px-3 py-2 text-center font-bold">{{ prof.count }}</td>
                                        <td class="px-3 py-2">
                                            <select v-if="mikrotikScanResult.mode === 'pppoe'" v-model="prof.matched_id" class="rounded-lg border-slate-300 text-xs w-full">
                                                <option :value="null">+ Buat Paket Baru "{{ prof.name }}"</option>
                                                <option v-for="pkg in (references?.packages || [])" :key="pkg.id" :value="pkg.id">{{ pkg.name }} (Rp {{ Number(pkg.price || 0).toLocaleString('id-ID') }})</option>
                                            </select>
                                            <span v-else class="text-slate-500 italic">Auto-sinkron Profil Voucher</span>
                                        </td>
                                        <td class="px-3 py-2">
                                            <input v-model.number="prof.price" type="number" min="0" class="rounded-lg border-slate-300 text-xs w-32" />
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                        </div>

                        <!-- Pratinjau User/Secret -->
                        <div class="border border-slate-200 rounded-xl overflow-x-auto max-h-64">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50 sticky top-0">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Username</th>
                                        <th class="px-3 py-2 text-left">Password</th>
                                        <th class="px-3 py-2 text-left">Nama / Komentar</th>
                                        <th class="px-3 py-2 text-left">No. WA Terdeteksi</th>
                                        <th class="px-3 py-2 text-left">Profil</th>
                                        <th class="px-3 py-2 text-left">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="(r, idx) in mikrotikScanResult.rows.slice(0, 50)" :key="idx">
                                        <td class="px-3 py-1.5 font-mono font-bold">{{ r.username }}</td>
                                        <td class="px-3 py-1.5">
                                            <span v-if="r.password_masked" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700">⚠️ Tersensor (*****)</span>
                                            <span v-else-if="r.password" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">✓ Terbaca ({{ r.password_length || String(r.password).length }} kar.)</span>
                                            <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700">Kosong</span>
                                        </td>
                                        <td class="px-3 py-1.5">{{ r.name || r.comment || '-' }}</td>
                                        <td class="px-3 py-1.5 font-mono">{{ r.phone || '-' }}</td>
                                        <td class="px-3 py-1.5">{{ r.profile }}</td>
                                        <td class="px-3 py-1.5">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold" :class="r.status === 'active' || r.status === 'unused' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'">{{ r.status }}</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <!-- Opsi Impor & Tombol Eksekusi -->
                        <div class="flex flex-wrap items-center justify-between gap-4 bg-indigo-50/70 p-4 rounded-xl border border-indigo-200">
                            <div class="flex flex-wrap items-center gap-4 text-xs">
                                <div>
                                    <label class="font-bold text-slate-700 mr-1.5">Area Default:</label>
                                    <input v-model="instantImportOptions.default_area" type="text" class="rounded-lg border-slate-300 text-xs w-32" />
                                </div>
                                <div>
                                    <label class="font-bold text-slate-700 mr-1.5">Duplikat:</label>
                                    <select v-model="instantImportOptions.duplicate_mode" class="rounded-lg border-slate-300 text-xs">
                                        <option value="skip">Lewati (Skip)</option>
                                        <option value="update">Timpa (Update)</option>
                                    </select>
                                </div>
                                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                                    <input type="checkbox" v-model="instantImportOptions.bypass_radius" class="rounded text-indigo-600" />
                                    <span>Mode Zero-Downtime (Jangan sentuh RADIUS dulu)</span>
                                </label>
                            </div>
                            <button
                                type="button"
                                @click="executeMikrotikImport"
                                :disabled="isImportingInstant || (mikrotikScanResult.masked_passwords_count || 0) > 0"
                                class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold shadow-sm cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {{
                                    (mikrotikScanResult.masked_passwords_count || 0) > 0
                                        ? '⛔ Aktifkan Policy sensitive & Scan Ulang'
                                        : (isImportingInstant ? '⏳ Mengimpor...' : `🚀 Impor ${mikrotikScanResult.rows.length} Data ke ${targetCompanyLabel}`)
                                }}
                            </button>
                        </div>
                    </div>
                </div>


                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- MODE 3: IMPOR INSTAN BILLING RADIUS DEVELOPER SEBELAH         -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <div v-else-if="activeMigrationMode === 'freeradius'" class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 space-y-6">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <h2 class="text-lg font-black text-slate-900">🗄️ Migrasi Instan Billing RADIUS Developer Sebelah (FreeRADIUS)</h2>
                            <p class="text-xs text-slate-500 mt-0.5">Ekstrak langsung tabel `radcheck`, `radusergroup`, & `radgroupreply` dari backup `.sql` atau MySQL Read-Only ke <strong>{{ targetCompanyLabel }}</strong>.</p>
                        </div>
                        <div class="flex gap-2">
                            <button type="button" @click="freeRadiusForm.source = 'sql'; freeRadiusScanResult = null" :class="freeRadiusForm.source === 'sql' ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">Upload File SQL Dump (.sql)</button>
                            <button type="button" @click="freeRadiusForm.source = 'mysql'; freeRadiusScanResult = null" :class="freeRadiusForm.source === 'mysql' ? 'bg-cyan-600 text-white' : 'bg-slate-100 text-slate-700'" class="px-3 py-1.5 rounded-lg text-xs font-bold cursor-pointer">Koneksi MySQL Read-Only</button>
                        </div>
                    </div>

                    <div v-if="freeRadiusForm.source === 'sql'" class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
                        <label class="block text-xs font-bold text-slate-700">Pilih berkas backup `.sql` database FreeRADIUS lama (atau tempel isi INSERT radcheck/radusergroup/radgroupreply):</label>
                        <input type="file" accept=".sql,.txt" @change="(e) => freeRadiusSqlFile = e.target.files?.[0] || null" class="text-xs block w-full" />
                        <textarea v-model="freeRadiusForm.sql_content" rows="4" placeholder="Opsional: tempel potongan INSERT INTO radcheck / radusergroup / radgroupreply di sini jika tidak upload file..." class="w-full rounded-xl border-slate-300 text-xs font-mono"></textarea>
                    </div>
                    <div v-else class="grid grid-cols-1 sm:grid-cols-5 gap-3 bg-slate-50 p-4 rounded-xl border border-slate-200">
                        <div><label class="block text-[11px] font-bold text-slate-700 mb-1">Host MySQL</label><input v-model="freeRadiusForm.db_host" type="text" placeholder="103.x.x.x" class="w-full rounded-lg border-slate-300 text-xs" /></div>
                        <div><label class="block text-[11px] font-bold text-slate-700 mb-1">Port</label><input v-model="freeRadiusForm.db_port" type="number" class="w-full rounded-lg border-slate-300 text-xs" /></div>
                        <div><label class="block text-[11px] font-bold text-slate-700 mb-1">Nama Database</label><input v-model="freeRadiusForm.db_name" type="text" placeholder="radius" class="w-full rounded-lg border-slate-300 text-xs" /></div>
                        <div><label class="block text-[11px] font-bold text-slate-700 mb-1">User MySQL</label><input v-model="freeRadiusForm.db_user" type="text" placeholder="radius_ro" class="w-full rounded-lg border-slate-300 text-xs" /></div>
                        <div><label class="block text-[11px] font-bold text-slate-700 mb-1">Password</label><input v-model="freeRadiusForm.db_pass" type="password" class="w-full rounded-lg border-slate-300 text-xs" /></div>
                    </div>

                    <div class="flex justify-end">
                        <button type="button" @click="scanFreeRadiusSource" :disabled="isScanningFreeRadius" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-700 text-white text-xs font-extrabold shadow-sm cursor-pointer disabled:opacity-50">
                            {{ isScanningFreeRadius ? '⏳ Membaca Tabel FreeRADIUS...' : '🔍 Ekstrak & Preview Data FreeRADIUS' }}
                        </button>
                    </div>

                    <div v-if="freeRadiusScanResult" class="space-y-5">
                        <div class="grid grid-cols-3 gap-3 text-xs">
                            <div class="p-3 rounded-xl bg-indigo-50 border border-indigo-200"><span class="text-slate-500 block">Total User PPPoE</span><strong class="text-lg text-indigo-800">{{ freeRadiusScanResult.stats?.total || 0 }}</strong></div>
                            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200"><span class="text-slate-500 block">Dengan Cleartext Password</span><strong class="text-lg text-emerald-700">{{ freeRadiusScanResult.stats?.with_password || 0 }}</strong></div>
                            <div class="p-3 rounded-xl bg-cyan-50 border border-cyan-200"><span class="text-slate-500 block">Grup Paket Terdeteksi</span><strong class="text-lg text-cyan-800">{{ freeRadiusScanResult.groups?.length || 0 }}</strong></div>
                        </div>

                        <div class="border border-slate-200 rounded-xl overflow-hidden">
                            <div class="bg-slate-50 px-4 py-2.5 border-b border-slate-200 text-xs font-extrabold text-slate-800">
                                Mapping Group FreeRADIUS → Paket Layanan ({{ targetCompanyLabel }})
                            </div>
                            <div class="overflow-x-auto w-full">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50">
                                    <tr>
                                        <th class="px-3 py-2 text-left">Groupname Lama</th>
                                        <th class="px-3 py-2 text-left">Mikrotik-Rate-Limit</th>
                                        <th class="px-3 py-2 text-center">User</th>
                                        <th class="px-3 py-2 text-left">Cocokkan Paket Ada</th>
                                        <th class="px-3 py-2 text-left">Harga Paket Baru</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="grp in freeRadiusScanResult.groups" :key="grp.name">
                                        <td class="px-3 py-2 font-bold text-slate-800">{{ grp.name }}</td>
                                        <td class="px-3 py-2 font-mono text-slate-600">{{ grp.rate_limit || '-' }}</td>
                                        <td class="px-3 py-2 text-center font-bold">{{ grp.count }}</td>
                                        <td class="px-3 py-2">
                                            <select v-model="grp.matched_id" class="rounded-lg border-slate-300 text-xs w-full">
                                                <option :value="null">+ Buat Paket Baru "{{ grp.name }}"</option>
                                                <option v-for="pkg in (references?.packages || [])" :key="pkg.id" :value="pkg.id">{{ pkg.name }} (Rp {{ Number(pkg.price || 0).toLocaleString('id-ID') }})</option>
                                            </select>
                                        </td>
                                        <td class="px-3 py-2"><input v-model.number="grp.price" type="number" min="0" class="rounded-lg border-slate-300 text-xs w-32" /></td>
                                    </tr>
                                </tbody>
                            </table>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-4 bg-cyan-50/70 p-4 rounded-xl border border-cyan-200">
                            <div class="flex flex-wrap items-center gap-4 text-xs">
                                <div>
                                    <label class="font-bold text-slate-700 mr-1.5">Area Default:</label>
                                    <input v-model="instantImportOptions.default_area" type="text" class="rounded-lg border-slate-300 text-xs w-32" />
                                </div>
                                <label class="inline-flex items-center gap-1.5 font-bold text-slate-700 cursor-pointer">
                                    <input type="checkbox" v-model="instantImportOptions.bypass_radius" class="rounded text-cyan-600" />
                                    <span>Tunda Sync RADIUS VizBill (centang jika belum cutover IP RADIUS)</span>
                                </label>
                            </div>
                            <button type="button" @click="executeFreeRadiusImport" :disabled="isImportingInstant" class="px-5 py-2.5 rounded-xl bg-cyan-600 hover:bg-cyan-700 text-white text-xs font-extrabold shadow-sm cursor-pointer disabled:opacity-50">
                                {{ isImportingInstant ? '⏳ Mengimpor...' : `🚀 Impor ${freeRadiusScanResult.rows.length} Akun ke ${targetCompanyLabel}` }}
                            </button>
                        </div>
                    </div>
                </div>


                <!-- ══════════════════════════════════════════════════════════════ -->
                <!-- MODE 1: IMPOR EXCEL / CSV + SMART COLUMN MAPPER                -->
                <!-- ══════════════════════════════════════════════════════════════ -->
                <template v-else>
                <!-- CATEGORY SELECTION TABS -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-2 sm:p-3">
                    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                        <button
                            v-for="(cat, key) in categories"
                            :key="key"
                            @click="selectCategory(key)"
                            :class="[
                                'relative flex flex-col items-center text-center p-3 sm:p-4 rounded-xl transition-all duration-200 text-xs sm:text-sm font-semibold',
                                selectedCategoryKey === key
                                    ? 'bg-indigo-600 text-white shadow-md shadow-indigo-600/25 ring-2 ring-indigo-600'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
                            ]"
                        >
                            <span v-if="key === 'customers'" class="absolute -top-1.5 -right-1 px-1.5 py-0.5 rounded-full text-[9px] font-black bg-amber-400 text-amber-950 shadow-sm animate-pulse z-10">
                                {{ cat.badge || 'MASTER' }}
                            </span>
                            <!-- Tab Icon -->
                            <div class="w-8 h-8 rounded-lg flex items-center justify-center mb-2"
                                :class="selectedCategoryKey === key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600'">
                                <svg v-if="key === 'customers'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                                <svg v-else-if="key === 'network'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                                </svg>
                                <svg v-else-if="key === 'booking_survey'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01"/>
                                </svg>
                                <svg v-else-if="key === 'installation_activation'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                                </svg>
                                <svg v-else-if="key === 'invoices'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <svg v-else-if="key === 'payments'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                                </svg>
                                <svg v-else-if="key === 'employees'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z" />
                                </svg>
                                <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/>
                                </svg>
                            </div>

                            <span class="leading-tight text-center text-[11px] sm:text-xs line-clamp-2 max-w-full" :title="cat.title">{{ cat.short_label || getCategoryShortLabel(key, cat.title) }}</span>
                            <span class="text-[10px] opacity-80 mt-1 font-normal">
                                {{ Object.keys(cat.headers).length }} Kolom
                            </span>
                        </button>
                    </div>
                </div>


                <!-- MAIN WORKFLOW CARD -->
                <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 overflow-hidden">
                    
                    <!-- CATEGORY BANNER & TEMPLATE DOWNLOAD -->
                    <div class="p-6 border-b border-slate-100 bg-gradient-to-r from-slate-50 via-white to-indigo-50/30 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-bold bg-indigo-100 text-indigo-700 uppercase">
                                    Modul {{ currentCategory.title }}
                                </span>
                                <span v-if="selectedCategoryKey === 'customers'" class="px-2 py-0.5 rounded-md text-[10px] font-extrabold bg-amber-100 text-amber-800 border border-amber-300 flex items-center gap-1">
                                    ⭐ {{ currentCategory.badge || 'MASTER' }} ({{ (currentCategory.stages || ['Booking', 'Aktivasi']).join(' → ') }})
                                </span>
                                <span class="text-xs text-slate-400">Tabel: <code class="text-indigo-600 bg-indigo-50 px-1 py-0.5 rounded">{{ currentCategory.target_table }}</code></span>
                            </div>
                            <h2 class="text-lg sm:text-xl font-bold text-slate-800 mt-1">
                                {{ currentCategory.title }}
                            </h2>
                            <p class="text-xs sm:text-sm text-slate-500 mt-0.5">
                                {{ currentCategory.description }}
                            </p>
                        </div>

                        <div class="flex items-center gap-3">
                            <!-- Toggle Guide Modal -->
                            <button
                                @click="showGuideModal = true"
                                type="button"
                                class="px-3.5 py-2 text-xs font-medium text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition flex items-center gap-2 shadow-sm"
                            >
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                Panduan Kolom
                            </button>

                            <!-- Download Template Excel Button -->
                            <button
                                @click="downloadExcelTemplate"
                                type="button"
                                class="px-3.5 py-2 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl transition flex items-center gap-2 shadow-sm shadow-emerald-600/20"
                                title="Unduh berkas Microsoft Excel (.xlsx) dengan kolom yang otomatis terpisah rapi"
                            >
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                Unduh Template Excel (.xlsx)
                            </button>

                            <!-- Download Template CSV Button -->
                            <a
                                :href="`/settings/data-migration/template/${selectedCategoryKey}?company_id=${selectedTargetCompanyId}`"
                                target="_blank"
                                class="px-3 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-xl transition flex items-center gap-1.5 shadow-sm"
                                title="Unduh berkas format teks CSV"
                            >
                                <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                </svg>
                                Unduh CSV (.csv)
                            </a>
                        </div>
                    </div>

                    <div class="p-6 space-y-8">

                        <!-- STEP 1: FILE INGESTION (DRAG & DROP) -->
                        <div>
                            <div class="flex items-center justify-between mb-3">
                                <label class="text-xs sm:text-sm font-bold text-slate-800 flex items-center gap-2">
                                    <span class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-700 text-xs flex items-center justify-center font-bold">1</span>
                                    Unggah Berkas Migrasi (.xlsx, .xls, .csv)
                                </label>
                                <span v-if="uploadedFile" class="text-xs text-slate-500">
                                    Ukuran: {{ (uploadedFile.size / 1024).toFixed(1) }} KB
                                </span>
                            </div>

                            <!-- Dropzone Container -->
                            <div
                                @dragover.prevent="isDragging = true"
                                @dragleave.prevent="isDragging = false"
                                @drop.prevent="handleFileDrop"
                                :class="[
                                    'border-2 border-dashed rounded-2xl p-6 sm:p-8 text-center transition-all cursor-pointer',
                                    isDragging ? 'border-indigo-500 bg-indigo-50/50 scale-[0.99]' : 'border-slate-300 hover:border-indigo-400 bg-slate-50/60 hover:bg-slate-50'
                                ]"
                                @click="triggerFileInput"
                            >
                                <input
                                    ref="fileInputRef"
                                    type="file"
                                    accept=".csv, .xlsx, .xls, .txt, text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
                                    class="hidden"
                                    @change="handleFileInput"
                                />

                                <div v-if="!uploadedFile && !isParsing" class="flex flex-col items-center justify-center space-y-3">
                                    <div class="w-12 h-12 rounded-2xl bg-indigo-100/80 text-indigo-600 flex items-center justify-center shadow-inner">
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                                        </svg>
                                    </div>
                                    <div>
                                        <p class="text-sm font-semibold text-slate-700">
                                            Tarik & lepas file Excel/CSV di sini, atau <span class="text-indigo-600 underline">pilih dari komputer</span>
                                        </p>
                                        <p class="text-xs text-slate-400 mt-1">
                                            Mendukung Microsoft Excel (.xlsx, .xls) dan CSV ber-BOM UTF-8 (Maksimal 15 MB)
                                        </p>
                                    </div>
                                </div>

                                <div v-else-if="isParsing" class="flex flex-col items-center justify-center py-4 space-y-3">
                                    <div class="animate-spin w-8 h-8 border-3 border-indigo-600 border-t-transparent rounded-full"></div>
                                    <p class="text-xs sm:text-sm font-medium text-slate-600">
                                        Membedah dan memvalidasi struktur file...
                                    </p>
                                </div>

                                <div v-else class="flex flex-col sm:flex-row items-center justify-between gap-4 p-2">
                                    <div class="flex items-center gap-3">
                                        <div class="w-10 h-10 rounded-xl bg-emerald-100 text-emerald-700 flex items-center justify-center flex-shrink-0">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                            </svg>
                                        </div>
                                        <div class="text-left">
                                            <p class="text-sm font-bold text-slate-800 break-all">{{ uploadedFile.name }}</p>
                                            <p class="text-xs text-slate-500">
                                                Terdeteksi <span class="font-semibold text-indigo-600">{{ parsedRows.length }} baris</span> data siap diproses.
                                            </p>
                                        </div>
                                    </div>
                                    <button
                                        @click.stop="resetFile"
                                        type="button"
                                        class="px-3 py-1.5 text-xs text-rose-600 hover:text-rose-700 hover:bg-rose-50 rounded-lg transition font-medium border border-rose-200"
                                    >
                                        Ganti Berkas
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- STEP 2: SMART COLUMN MAPPER + PREVIEW -->
                        <div v-if="parsedRows.length > 0" class="space-y-4">
                            <!-- Smart Column Mapper untuk File Export Billing Developer Sebelah -->
                            <div class="rounded-2xl border border-indigo-200 bg-indigo-50/50 p-4 space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p class="text-xs sm:text-sm font-extrabold text-indigo-950 flex items-center gap-2">
                                            <span>🧠 Smart Column Mapper (Khusus File Export Billing Lain / Custom Excel)</span>
                                            <span v-if="hasUnmatchedHeaders" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-300">Perlu Cek Mapping</span>
                                            <span v-else class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 border border-emerald-300">Kolom Cocok</span>
                                        </p>
                                        <p class="text-[11px] text-indigo-700">Pasangkan nama kolom dari file Excel/CSV asal ke kolom standar VizBill tanpa perlu mengedit ulang file Excel Anda.</p>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="autoMapColumns" class="px-2.5 py-1 rounded-lg bg-white border border-indigo-200 text-indigo-700 text-[11px] font-bold hover:bg-indigo-100 cursor-pointer">
                                            ↻ Auto-Cocokkan
                                        </button>
                                        <button type="button" @click="showColumnMapper = !showColumnMapper" class="px-2.5 py-1 rounded-lg bg-indigo-600 text-white text-[11px] font-bold hover:bg-indigo-700 cursor-pointer">
                                            {{ showColumnMapper ? 'Tutup Mapper' : 'Atur Mapping Kolom' }}
                                        </button>
                                    </div>
                                </div>

                                <div v-if="showColumnMapper" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5 pt-2 border-t border-indigo-200/70 max-h-72 overflow-y-auto pr-1">
                                    <div v-for="(meta, targetKey) in (currentCategory.headers || {})" :key="targetKey" class="bg-white p-2.5 rounded-xl border border-indigo-100 space-y-1">
                                        <label class="block text-[11px] font-bold text-slate-700 truncate" :title="meta.label">
                                            {{ targetKey }} <span v-if="meta.required" class="text-rose-600">*</span>
                                            <span class="block text-[10px] font-normal text-slate-400 truncate">{{ meta.label }}</span>
                                        </label>
                                        <select v-model="columnMapping[targetKey]" class="w-full rounded-lg border-slate-300 text-xs py-1">
                                            <option value="">— Kosong / Tidak Dipetakan —</option>
                                            <option v-for="srcCol in detectedHeaders" :key="srcCol" :value="srcCol">{{ srcCol }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div class="flex items-center justify-between">
                                <label class="text-xs sm:text-sm font-bold text-slate-800 flex items-center gap-2">
                                    <span class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-700 text-xs flex items-center justify-center font-bold">2</span>
                                    Pratinjau Data Setelah Mapping (5 Baris Pertama)
                                </label>
                                <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-slate-100 text-slate-600">
                                    {{ detectedHeaders.length }} Kolom Terbaca
                                </span>
                            </div>

                            <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white shadow-inner max-h-64">
                                <table class="min-w-full divide-y divide-slate-200 text-xs">
                                    <thead class="bg-slate-50 sticky top-0 z-10">
                                        <tr>
                                            <th class="px-3 py-2 text-left font-bold text-slate-500 uppercase tracking-wider w-12">#</th>
                                            <th
                                                v-for="h in previewDisplayHeaders"
                                                :key="h"
                                                class="px-3 py-2 text-left font-bold text-slate-700 whitespace-nowrap"
                                            >
                                                {{ h }}
                                                <span
                                                    v-if="currentCategory.headers[h]?.required"
                                                    class="text-rose-500 ml-0.5"
                                                    title="Wajib"
                                                >*</span>
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        <tr v-for="(row, idx) in getMappedRowsForUpload().slice(0, 5)" :key="idx" class="hover:bg-slate-50/70">
                                            <td class="px-3 py-2 text-slate-400 font-mono text-[11px]">{{ idx + 1 }}</td>
                                            <td
                                                v-for="h in previewDisplayHeaders"
                                                :key="h"
                                                class="px-3 py-2 text-slate-700 whitespace-nowrap font-mono text-[11px]"
                                            >
                                                {{ formatDisplayValue(h, row[h]) }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <!-- STEP 3: SAFETY & HISTORICAL BYPASS CONFIGURATION -->
                        <div class="bg-slate-50/80 rounded-2xl p-5 border border-slate-200/90 space-y-4">
                            <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                                <div>
                                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 flex items-center gap-2">
                                        <span class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-700 text-xs flex items-center justify-center font-bold">3</span>
                                        Konfigurasi Perlindungan Sistem (Safe Mode Bypass)
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        Opsi keselamatan untuk mencegah pemicu otomatis (efek samping) saat mengimpor data lampau.
                                    </p>
                                </div>
                                <span class="px-2 py-0.5 text-[11px] font-bold rounded-md bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    Shield Aktif
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <!-- Mode Duplikasi -->
                                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm space-y-2">
                                    <label class="text-xs font-bold text-slate-700 block">Strategi Data Duplikat</label>
                                    <div class="flex flex-col gap-2">
                                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                            <input
                                                type="radio"
                                                v-model="migrationOptions.duplicate_mode"
                                                value="skip"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                            <span><strong>Lewati (Skip):</strong> Jangan ubah data jika sudah ada di database. (Rekomendasi)</span>
                                        </label>
                                        <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                                            <input
                                                type="radio"
                                                v-model="migrationOptions.duplicate_mode"
                                                value="update"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                            <span><strong>Perbarui (Update):</strong> Timpa atribut data existing dengan data baru dari file.</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Bypass Toggles -->
                                <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm space-y-2.5">
                                    <label class="text-xs font-bold text-slate-700 block">Pelindung Efek Samping (Historical Bypass)</label>
                                    
                                    <div class="space-y-2 text-xs">
                                        <label v-if="presetProfile.commission" class="flex items-center justify-between text-slate-700 cursor-pointer">
                                            <span>🛡️ Bypass Komisi & Insentif Payroll</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.bypass_commission"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label v-if="presetProfile.materials" class="flex items-center justify-between text-slate-700 cursor-pointer">
                                            <span>📦 Bypass Pemotongan Stok Gudang Material</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.bypass_material_stock"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label class="flex items-center justify-between text-slate-700 cursor-pointer">
                                            <span>💬 Bypass Notifikasi Otomatis WhatsApp</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.bypass_whatsapp"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label class="flex items-center justify-between text-slate-700 cursor-pointer">
                                            <span>📡 Bypass Mikrotik / VizBillRadius Disconnect</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.bypass_radius"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label class="flex items-center justify-between text-slate-700 cursor-pointer border-t border-slate-100 pt-2">
                                            <span class="text-indigo-700 font-medium">📍 Buat Area Otomatis jika belum terdaftar</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.auto_create_areas"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label class="flex items-center justify-between text-slate-700 cursor-pointer pt-1.5">
                                            <span class="text-indigo-700 font-medium">
                                                {{ presetProfile.network ? '⚡ Pencocokan Cerdas ODP (Slash/Ganda) & Toleransi Typo Nama Petugas' : '⚡ Pencocokan Cerdas Nama Area & Toleransi Typo Nama Petugas' }}
                                            </span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.smart_matching"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label v-if="presetProfile.network" class="flex items-center justify-between text-slate-700 cursor-pointer pt-1.5">
                                            <span class="text-indigo-700 font-medium">📡 Buat ODP Otomatis jika belum terdaftar di Master ODP</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.auto_create_odps"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                        <label v-if="presetProfile.is_holding" class="flex items-center justify-between text-slate-700 cursor-pointer pt-1.5">
                                            <span class="text-indigo-700 font-medium">👤 Buat Akun Sales / Karyawan Otomatis jika belum ada di sistem</span>
                                            <input
                                                type="checkbox"
                                                v-model="migrationOptions.auto_create_sales"
                                                class="text-indigo-600 focus:ring-indigo-500 rounded border-slate-300"
                                            />
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- STEP 4: DRY-RUN SIMULATION & VALIDATION RESULTS -->
                        <div class="space-y-4">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div>
                                    <h3 class="text-xs sm:text-sm font-bold text-slate-800 flex items-center gap-2">
                                        <span class="w-5 h-5 rounded-full bg-indigo-100 text-indigo-700 text-xs flex items-center justify-center font-bold">4</span>
                                        Simulasi & Validasi Data (Dry-Run)
                                    </h3>
                                    <p class="text-xs text-slate-500 mt-0.5">
                                        Uji coba validasi foreign key, format, dan duplikasi data tanpa menyentuh database.
                                    </p>
                                </div>

                                <div class="flex items-center gap-2">
                                    <button
                                        @click="runDryRun"
                                        :disabled="parsedRows.length === 0 || isDryRunning || isExecuting"
                                        type="button"
                                        class="px-4 py-2 text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 rounded-xl transition flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed shadow-sm"
                                    >
                                        <svg v-if="isDryRunning" class="animate-spin w-4 h-4 text-indigo-700" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                        </svg>
                                        <svg v-else class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                        </svg>
                                        {{ isDryRunning ? 'Sedang Memvalidasi...' : 'Jalankan Dry Run Sekarang' }}
                                    </button>

                                    <!-- Download Error Report Button -->
                                    <button
                                        v-if="dryRunSummary && dryRunSummary.error_count > 0"
                                        @click="downloadErrorReport"
                                        type="button"
                                        class="px-3.5 py-2 text-xs font-semibold text-rose-700 bg-rose-50 hover:bg-rose-100 border border-rose-200 rounded-xl transition flex items-center gap-1.5 shadow-sm"
                                    >
                                        <svg class="w-4 h-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                                        </svg>
                                        Unduh Laporan Error CSV
                                    </button>
                                </div>
                            </div>

                            <!-- DRY RUN SUMMARY STATS -->
                            <div v-if="dryRunSummary" class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                <div class="bg-indigo-50/70 border border-indigo-200/80 rounded-xl p-3.5">
                                    <span class="text-xs text-indigo-700 font-medium block">Total Diperiksa</span>
                                    <span class="text-xl sm:text-2xl font-black text-indigo-950">{{ dryRunSummary.total_rows }}</span>
                                    <span class="text-[11px] text-indigo-600 ml-1">baris data</span>
                                </div>
                                <div class="bg-emerald-50/70 border border-emerald-200/80 rounded-xl p-3.5">
                                    <span class="text-xs text-emerald-700 font-medium block">Valid (Siap Impor)</span>
                                    <span class="text-xl sm:text-2xl font-black text-emerald-950">{{ dryRunSummary.valid_count }}</span>
                                    <span class="text-[11px] text-emerald-600 ml-1">baris lolos</span>
                                </div>
                                <div class="bg-amber-50/70 border border-amber-200/80 rounded-xl p-3.5">
                                    <span class="text-xs text-amber-700 font-medium block">Peringatan (Warning)</span>
                                    <span class="text-xl sm:text-2xl font-black text-amber-950">{{ dryRunSummary.warning_count }}</span>
                                    <span class="text-[11px] text-amber-600 ml-1">catatan</span>
                                </div>
                                <div class="bg-rose-50/70 border border-rose-200/80 rounded-xl p-3.5">
                                    <span class="text-xs text-rose-700 font-medium block">Gagal / Error</span>
                                    <span class="text-xl sm:text-2xl font-black text-rose-950">{{ dryRunSummary.error_count }}</span>
                                    <span class="text-[11px] text-rose-600 ml-1">harus diperbaiki</span>
                                </div>
                            </div>

                            <!-- DRY RUN FILTER & DETAIL TABLE -->
                            <div v-if="dryRunRows.length > 0" class="border border-slate-200 rounded-2xl overflow-hidden bg-white shadow-sm space-y-3 p-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div class="flex items-center gap-1.5 overflow-x-auto text-xs">
                                        <button
                                            @click="activeStatusFilter = 'all'"
                                            :class="['px-3 py-1.5 rounded-lg font-medium transition', activeStatusFilter === 'all' ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200']"
                                        >
                                            Semua ({{ dryRunRows.length }})
                                        </button>
                                        <button
                                            @click="activeStatusFilter = 'valid'"
                                            :class="['px-3 py-1.5 rounded-lg font-medium transition', activeStatusFilter === 'valid' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100']"
                                        >
                                            Valid Saja ({{ dryRunSummary?.valid_count || 0 }})
                                        </button>
                                        <button
                                            @click="activeStatusFilter = 'warning'"
                                            :class="['px-3 py-1.5 rounded-lg font-medium transition', activeStatusFilter === 'warning' ? 'bg-amber-600 text-white' : 'bg-amber-50 text-amber-700 hover:bg-amber-100']"
                                        >
                                            Peringatan ({{ dryRunSummary?.warning_count || 0 }})
                                        </button>
                                        <button
                                            @click="activeStatusFilter = 'error'"
                                            :class="['px-3 py-1.5 rounded-lg font-medium transition', activeStatusFilter === 'error' ? 'bg-rose-600 text-white' : 'bg-rose-50 text-rose-700 hover:bg-rose-100']"
                                        >
                                            Error Saja ({{ dryRunSummary?.error_count || 0 }})
                                        </button>
                                    </div>

                                    <div class="relative w-full sm:w-64">
                                        <input
                                            type="text"
                                            v-model="dryRunSearch"
                                            placeholder="Cari baris data / nama / kode..."
                                            class="w-full text-xs pl-8 pr-3 py-1.5 border border-slate-200 rounded-lg focus:ring-1 focus:ring-indigo-500"
                                        />
                                        <svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                                        </svg>
                                    </div>
                                </div>

                                <div class="overflow-x-auto border border-slate-100 rounded-xl max-h-80">
                                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                                        <thead class="bg-slate-50 sticky top-0 z-10">
                                            <tr>
                                                <th class="px-3 py-2 text-left font-bold text-slate-500 w-16">Baris</th>
                                                <th class="px-3 py-2 text-left font-bold text-slate-500">Status</th>
                                                <th class="px-3 py-2 text-left font-bold text-slate-700">Identitas / Ringkasan Data</th>
                                                <th class="px-3 py-2 text-left font-bold text-slate-700">Detail Masalah / Catatan</th>
                                                <th class="px-3 py-2 text-right font-bold text-slate-500 w-24">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-100">
                                            <tr
                                                v-for="item in filteredDryRunRows"
                                                :key="item.row_index"
                                                :class="[
                                                    item.status === 'error' ? 'bg-rose-50/40' : item.status === 'warning' ? 'bg-amber-50/40' : 'hover:bg-slate-50/60'
                                                ]"
                                            >
                                                <td class="px-3 py-2 font-mono text-[11px] text-slate-500 font-semibold">
                                                    #{{ item.row_index }}
                                                </td>
                                                <td class="px-3 py-2 whitespace-nowrap">
                                                    <span
                                                        v-if="item.status === 'valid'"
                                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800"
                                                    >
                                                        ✓ Valid
                                                    </span>
                                                    <span
                                                        v-else-if="item.status === 'warning'"
                                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800"
                                                    >
                                                        ⚠ Warning
                                                    </span>
                                                    <span
                                                        v-else
                                                        class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800"
                                                    >
                                                        ✕ Error
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 text-slate-800 font-medium">
                                                    <div class="truncate max-w-xs font-mono text-[11px]">
                                                        {{ getRowIdentifier(item.raw) }}
                                                    </div>
                                                </td>
                                                <td class="px-3 py-2">
                                                    <div v-if="item.errors && item.errors.length > 0" class="space-y-1">
                                                        <span
                                                            v-for="(err, eIdx) in item.errors"
                                                            :key="eIdx"
                                                            class="inline-block px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 mr-1"
                                                        >
                                                            {{ err }}
                                                        </span>
                                                    </div>
                                                    <div v-if="item.warnings && item.warnings.length > 0" class="space-y-1 mt-0.5">
                                                        <span
                                                            v-for="(w, wIdx) in item.warnings"
                                                            :key="wIdx"
                                                            class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-amber-100 text-amber-800 mr-1"
                                                        >
                                                            {{ w }}
                                                        </span>
                                                    </div>
                                                    <div v-if="item.infos && item.infos.length > 0" class="space-y-1 mt-0.5">
                                                        <span
                                                            v-for="(inf, iIdx) in item.infos"
                                                            :key="iIdx"
                                                            class="inline-block px-1.5 py-0.5 rounded text-[10px] font-medium bg-blue-50 text-blue-700 border border-blue-200 mr-1"
                                                        >
                                                            {{ inf }}
                                                        </span>
                                                    </div>
                                                    <span v-if="item.status === 'valid' && (!item.warnings || item.warnings.length === 0) && (!item.infos || item.infos.length === 0)" class="text-slate-400 text-[11px]">
                                                        Siap diimpor
                                                    </span>
                                                </td>
                                                <td class="px-3 py-2 text-right whitespace-nowrap">
                                                    <button
                                                        @click="inspectRow(item)"
                                                        type="button"
                                                        class="text-indigo-600 hover:text-indigo-900 font-medium text-[11px] underline"
                                                    >
                                                        Lihat Raw
                                                    </button>
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <!-- STEP 5: FINAL DATABASE TRANSACTION EXECUTION -->
                        <div class="pt-6 border-t border-slate-200">
                            <div class="bg-gradient-to-r from-indigo-900 to-slate-900 rounded-2xl p-6 text-white flex flex-col md:flex-row md:items-center md:justify-between gap-6 shadow-lg">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <span class="w-5 h-5 rounded-full bg-emerald-400 text-slate-950 text-xs flex items-center justify-center font-bold">5</span>
                                        <h3 class="text-base sm:text-lg font-bold !text-white">
                                            Komitmen Data ke Database (Eksekusi Impor)
                                        </h3>
                                    </div>
                                    <p class="text-xs sm:text-sm !text-slate-200 mt-1 max-w-2xl">
                                        Semua data valid akan dimasukkan ke database dalam
                                        <span class="text-emerald-400 font-semibold">Database Transaction</span>
                                        (1 transaksi atomik untuk ≤300 baris, atau per batch 150 baris untuk file besar).
                                        Jika terjadi galat fatal pada suatu transaksi/batch, transaksi tersebut akan di-rollback otomatis.
                                    </p>
                                </div>

                                <div class="flex flex-col sm:flex-row items-center gap-3">
                                    <button
                                        @click="executeImport"
                                        :disabled="isExecuting || isDryRunning || parsedRows.length === 0"
                                        type="button"
                                        class="w-full sm:w-auto px-6 py-3.5 rounded-xl font-bold text-sm text-slate-950 bg-emerald-400 hover:bg-emerald-300 transition shadow-lg shadow-emerald-400/20 flex items-center justify-center gap-2.5 disabled:opacity-50 disabled:cursor-not-allowed cursor-pointer"
                                    >
                                        <svg v-if="isExecuting" class="animate-spin w-5 h-5 text-slate-950" fill="none" viewBox="0 0 24 24">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                        </svg>
                                        <svg v-else class="w-5 h-5 text-slate-950" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        {{ isExecuting ? 'Memproses Impor...' : 'Eksekusi Impor ke Database' }}
                                    </button>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                </template>

                <!-- SHORTCUTS & RECENT AUDIT LOGS -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    
                    <!-- Direct Verification Shortcuts -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 space-y-4">
                        <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                            <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                            </svg>
                            Verifikasi Data pada Menu Existing
                        </h3>
                        <p class="text-xs text-slate-500">
                            Buka modul terkait untuk langsung memastikan data hasil migrasi telah muncul secara normal:
                        </p>

                        <div class="space-y-2">
                            <a
                                v-if="presetProfile.customers"
                                href="/customers"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-indigo-500"></span>
                                    Menu Data Pelanggan
                                </span>
                                <span class="text-slate-400">/customers →</span>
                            </a>
                            <a
                                v-if="presetProfile.network"
                                href="/network-data"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-cyan-500"></span>
                                    Menu Data Jaringan FTTH
                                </span>
                                <span class="text-slate-400">/network-data →</span>
                            </a>
                            <a
                                v-if="presetProfile.billing"
                                href="/invoices"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                    Menu Invoice & Billing
                                </span>
                                <span class="text-slate-400">/invoices →</span>
                            </a>
                            <a
                                v-if="presetProfile.billing"
                                href="/customer-billing"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    Menu Pembayaran & Tagihan
                                </span>
                                <span class="text-slate-400">/customer-billing →</span>
                            </a>
                            <a
                                v-if="presetProfile.resellers"
                                href="/resellers"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-fuchsia-500"></span>
                                    Menu Mitra Reseller & Biller
                                </span>
                                <span class="text-slate-400">/resellers →</span>
                            </a>
                            <a
                                v-if="presetProfile.vouchers"
                                href="/vouchers"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-teal-500"></span>
                                    Menu Voucher Hotspot
                                </span>
                                <span class="text-slate-400">/vouchers →</span>
                            </a>
                            <a
                                href="/employees"
                                class="flex items-center justify-between p-2.5 rounded-xl hover:bg-slate-50 border border-slate-100 transition text-xs font-semibold text-slate-700"
                            >
                                <span class="flex items-center gap-2">
                                    <span class="w-2 h-2 rounded-full bg-violet-500"></span>
                                    Menu Data Karyawan (HR)
                                </span>
                                <span class="text-slate-400">/employees →</span>
                            </a>
                        </div>
                    </div>

                    <!-- Recent Audit Logs Table -->
                    <div class="bg-white rounded-2xl shadow-sm border border-slate-200/80 p-6 space-y-4 lg:col-span-2">
                        <div class="flex items-center justify-between">
                            <h3 class="text-sm font-bold text-slate-800 flex items-center gap-2">
                                <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                                Riwayat Log Migrasi Terakhir
                            </h3>
                            <span class="text-[11px] text-slate-400">AuditLog Eksekusi</span>
                        </div>

                        <div class="overflow-x-auto border border-slate-100 rounded-xl max-h-60">
                            <table class="min-w-full divide-y divide-slate-200 text-xs">
                                <thead class="bg-slate-50 sticky top-0 z-10">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-bold text-slate-500">Waktu</th>
                                        <th class="px-3 py-2 text-left font-bold text-slate-700">Aktivitas Migrasi</th>
                                        <th class="px-3 py-2 text-left font-bold text-slate-500">Operator</th>
                                        <th class="px-3 py-2 text-left font-bold text-slate-500">IP Address</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    <tr v-for="log in logs" :key="log.id" class="hover:bg-slate-50/60">
                                        <td class="px-3 py-2 text-slate-500 whitespace-nowrap text-[11px]">
                                            {{ formatDate(log.created_at) }}
                                        </td>
                                        <td class="px-3 py-2 text-slate-800 font-medium">
                                            <div>{{ log.action }}</div>
                                            <div class="text-[11px] text-slate-500">{{ log.notes || log.description || '-' }}</div>
                                        </td>
                                        <td class="px-3 py-2 text-slate-600 whitespace-nowrap">
                                            {{ log.user?.name || log.user_name || 'System' }}
                                        </td>
                                        <td class="px-3 py-2 text-slate-400 font-mono text-[11px]">
                                            {{ log.ip_address || '-' }}
                                        </td>
                                    </tr>
                                    <tr v-if="!logs || logs.length === 0">
                                        <td colspan="4" class="px-3 py-8 text-center text-slate-400">
                                            Belum ada riwayat aktivitas migrasi data tercatat.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>

            </div>
        </div>

        <!-- MODAL: PANDUAN KOLOM -->
        <div v-if="showGuideModal" class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-3xl w-full max-h-[85vh] flex flex-col overflow-hidden border border-slate-200">
                <div class="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <div>
                        <h3 class="text-base font-bold text-slate-800">
                            Struktur & Format Kolom: {{ currentCategory.title }}
                        </h3>
                        <p class="text-xs text-slate-500 mt-0.5">
                            Gunakan nama kolom di bawah pada header Excel atau CSV Anda.
                        </p>
                    </div>
                    <button @click="showGuideModal = false" class="text-slate-400 hover:text-slate-600 text-lg font-bold p-1">
                        ✕
                    </button>
                </div>

                <div class="p-4 sm:p-5 overflow-y-auto overflow-x-auto space-y-4">
                    <table class="min-w-full divide-y divide-slate-200 text-xs">
                        <thead class="bg-slate-50">
                            <tr>
                                <th class="px-3 py-2 text-left font-bold text-slate-600">Nama Header (CSV)</th>
                                <th class="px-3 py-2 text-left font-bold text-slate-600">Keterangan</th>
                                <th class="px-3 py-2 text-left font-bold text-slate-600">Wajib?</th>
                                <th class="px-3 py-2 text-left font-bold text-slate-600">Kolom Database</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 font-mono">
                            <tr v-for="(col, key) in currentCategory.headers" :key="key" class="hover:bg-slate-50/60">
                                <td class="px-3 py-2 font-bold text-indigo-700">{{ key }}</td>
                                <td class="px-3 py-2 font-sans text-slate-700">{{ col.label }}</td>
                                <td class="px-3 py-2">
                                    <span v-if="col.required" class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-rose-100 text-rose-700">Wajib</span>
                                    <span v-else class="px-1.5 py-0.5 rounded text-[10px] font-medium bg-slate-100 text-slate-600">Opsional</span>
                                </td>
                                <td class="px-3 py-2 text-slate-500 font-mono text-[11px]">{{ col.db }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="p-4 border-t border-slate-100 bg-slate-50 flex justify-end">
                    <button
                        @click="showGuideModal = false"
                        type="button"
                        class="px-4 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-xl hover:bg-slate-100"
                    >
                        Tutup Panduan
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: INSPECT RAW ROW DATA -->
        <div v-if="inspectedRow" class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl max-w-xl w-full max-h-[85vh] flex flex-col overflow-hidden border border-slate-200">
                <div class="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
                    <h4 class="text-sm font-bold text-slate-800">
                        Detail Data Baris #{{ inspectedRow.row_index }}
                    </h4>
                    <button @click="inspectedRow = null" class="text-slate-400 hover:text-slate-600 font-bold p-1">
                        ✕
                    </button>
                </div>
                <div class="p-4 overflow-y-auto">
                    <pre class="bg-slate-900 text-slate-100 p-3 rounded-xl text-xs overflow-x-auto font-mono">{{ JSON.stringify(inspectedRow.raw, null, 2) }}</pre>
                </div>
                <div class="p-3 border-t border-slate-100 bg-slate-50 flex justify-end">
                    <button @click="inspectedRow = null" class="px-3.5 py-1.5 text-xs font-semibold text-slate-700 bg-white border border-slate-300 rounded-lg">
                        Tutup
                    </button>
                </div>
            </div>
        </div>

    </AppLayout>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import { usePage, router, Link } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';
import AppLayout from '@/Layouts/AppLayout.vue';

const props = defineProps({
    categories: { type: Object, required: true },
    preset_profile: { type: Object, default: () => ({}) },
    references: { type: Object, default: () => ({}) },
    logs: { type: Array, default: () => [] },
    companies: { type: Array, default: () => [] },
    target_company_id: { type: Number, default: 1 },
    is_holding_super_admin: { type: Boolean, default: false },
});

const presetProfile = computed(() => ({
    is_holding: true,
    preset_key: 'holding',
    label: 'Standar Pusat (Holding)',
    customers: true,
    network: true,
    survey: true,
    install: true,
    materials: true,
    billing: true,
    resellers: true,
    vouchers: true,
    commission: true,
    employees: true,
    ...(props.preset_profile || {}),
}));

const recommendedImportOrderText = computed(() => {
    const steps = [];
    if (presetProfile.value.network) steps.push('Data Jaringan (OLT/ODC/ODP)');
    if (presetProfile.value.customers) steps.push(props.categories?.customers?.title || 'Data Pelanggan');
    if (presetProfile.value.resellers) steps.push('Mitra Reseller & Biller');
    if (presetProfile.value.vouchers) steps.push('Voucher Hotspot');
    if (presetProfile.value.billing) steps.push('Tagihan & Pembayaran Historis');
    return steps.map((s, idx) => `${idx + 1}) ${s}`).join(' → ');
});

const activeMigrationMode = ref('file');
const showMigrationGuide = ref(false);
const activeGuideTab = ref('radius');
const guideChecklist = ref([
    { label: 'Data pelanggan, paket, reseller & voucher sudah masuk dan dicek di perusahaan target.', done: false },
    { label: 'Tombol Sync Akun → RADIUS sudah dijalankan tanpa error.', done: false },
    { label: 'Router NAS sudah terdaftar di MikroTik & RADIUS → NAS / Router dan berstatus Live Synced.', done: false },
    { label: 'Entry /radius baru di Winbox mengarah ke IP & Secret VizBill, dan RLRadius lama sudah di-disable.', done: false },
    { label: 'Uji coba 1-2 pelanggan reconnect tampil Access-Accept di Log Autentikasi & Pengguna Online.', done: false },
]);
const selectedTargetCompanyId = ref(props.target_company_id || 1);
const targetCompanyLabel = computed(() => {
    const found = props.companies.find(c => Number(c.id) === Number(selectedTargetCompanyId.value));
    return found ? `${found.name} (${found.code || 'ID ' + found.id})` : `Company #${selectedTargetCompanyId.value}`;
});

function switchTargetCompany() {
    router.get('/settings/data-migration', { company_id: selectedTargetCompanyId.value }, {
        preserveScroll: true,
    });
}

// Instant MikroTik & FreeRADIUS State
const isScanningMikrotik = ref(false);
const isScanningFreeRadius = ref(false);
const isImportingInstant = ref(false);
const mikrotikForm = ref({
    mode: 'pppoe',
    router_id: '',
    host: '',
    port: 8728,
    username: 'admin',
    password: '',
});
const mikrotikScanResult = ref(null);
const freeRadiusForm = ref({
    source: 'sql',
    sql_content: '',
    db_host: '',
    db_port: 3306,
    db_name: 'radius',
    db_user: '',
    db_pass: '',
});
const freeRadiusSqlFile = ref(null);
const freeRadiusScanResult = ref(null);
const instantImportOptions = ref({
    default_area: 'Pusat',
    duplicate_mode: 'skip',
    bypass_radius: true,
});

// Smart Column Mapper State
const showColumnMapper = ref(false);
const columnMapping = ref({});

const COLUMN_ALIASES = {
    kode_pelanggan: ['kode_pelanggan', 'customer_code', 'id_pelanggan', 'cid', 'no_pelanggan', 'kode'],
    nama_lengkap: ['nama_lengkap', 'nama', 'nama_pelanggan', 'customer_name', 'full_name', 'pelanggan'],
    nomor_wa: ['nomor_wa', 'no_wa', 'no_hp', 'hp', 'wa', 'whatsapp', 'phone', 'no_telp', 'telepon', 'telp'],
    email: ['email', 'alamat_email', 'mail'],
    nama_area: ['nama_area', 'area', 'wilayah', 'lokasi', 'cabang', 'site', 'pop'],
    alamat_jalan: ['alamat_jalan', 'alamat', 'address', 'alamat_lengkap', 'jalan'],
    nama_paket: ['nama_paket', 'paket', 'profile', 'profil', 'package', 'plan', 'layanan', 'bandwidth'],
    tarif_bulanan: ['tarif_bulanan', 'harga', 'tarif', 'price', 'nominal', 'tagihan', 'biaya'],
    username_pppoe: ['username_pppoe', 'pppoe_user', 'user_pppoe', 'ppp_user', 'akun_pppoe', 'username', 'user', 'id_pppoe'],
    password_pppoe: ['password_pppoe', 'pppoe_password', 'pass_pppoe', 'ppp_pass', 'password', 'pass'],
    sn_ont: ['sn_ont', 'sn', 'serial_number', 'serial', 'modem_sn', 'ont_sn'],
    nama_odp: ['nama_odp', 'odp', 'odp_name'],
    tgl_aktivasi: ['tgl_aktivasi', 'activation_date', 'tgl_pasang', 'tanggal_aktivasi', 'register_date', 'tgl_daftar'],
    status_pelanggan: ['status_pelanggan', 'status', 'state'],
    nama_outlet: ['nama_outlet', 'outlet_name', 'nama_konter', 'konter', 'loket', 'mitra', 'nama_reseller'],
    nama_pemilik: ['nama_pemilik', 'owner_name', 'pemilik', 'pic', 'nama'],
    saldo_awal: ['saldo_awal', 'balance', 'saldo', 'deposit'],
    kode_voucher: ['kode_voucher', 'voucher', 'kode', 'username', 'code'],
    nama_profil: ['nama_profil', 'profile_name', 'profil', 'profile', 'paket'],
    harga_jual: ['harga_jual', 'sell_price', 'harga', 'price'],
    durasi: ['durasi', 'duration', 'uptime', 'masa_aktif'],
    limit_kecepatan: ['limit_kecepatan', 'limit_rate', 'rate_limit', 'speed'],
};

function autoMapColumns() {
    const targetHeaders = Object.keys(currentCategory.value?.headers || {});
    const srcHeaders = detectedHeaders.value || [];
    const nextMap = {};

    targetHeaders.forEach((tKey) => {
        if (srcHeaders.includes(tKey)) {
            nextMap[tKey] = tKey;
            return;
        }
        const aliases = COLUMN_ALIASES[tKey] || [tKey];
        const matched = srcHeaders.find((sh) => aliases.includes(sh) || sh === tKey);
        nextMap[tKey] = matched || '';
    });

    columnMapping.value = nextMap;
}

const hasUnmatchedHeaders = computed(() => {
    const headers = currentCategory.value?.headers || {};
    return Object.entries(headers).some(([key, meta]) => meta?.required && !columnMapping.value[key]);
});

const previewDisplayHeaders = computed(() => {
    const targetKeys = Object.keys(currentCategory.value?.headers || {});
    const mapped = targetKeys.filter(k => Boolean(columnMapping.value[k]));
    return mapped.length > 0 ? mapped : detectedHeaders.value;
});

function getMappedRowsForUpload() {
    if (!parsedRows.value.length) return [];
    const mapEntries = Object.entries(columnMapping.value || {}).filter(([, src]) => Boolean(src));
    if (mapEntries.length === 0) return parsedRows.value;

    return parsedRows.value.map((raw) => {
        const out = { ...raw };
        for (const [targetKey, srcKey] of mapEntries) {
            if (raw[srcKey] !== undefined && raw[srcKey] !== '') {
                out[targetKey] = raw[srcKey];
            }
        }
        return out;
    });
}

// Category State
const urlParams = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : null;
const initialCategory = urlParams?.get('category');
const availableCategoryKeys = computed(() => Object.keys(props.categories || {}));
const selectedCategoryKey = ref(
    initialCategory && props.categories[initialCategory]
        ? initialCategory
        : (props.categories['customers'] ? 'customers' : (availableCategoryKeys.value[0] || 'customers'))
);
const currentCategory = computed(() => props.categories[selectedCategoryKey.value] || {});

// Safety & Bypass Options
const migrationOptions = ref({
    duplicate_mode: 'skip',
    bypass_commission: true,
    bypass_material_stock: true,
    bypass_whatsapp: true,
    bypass_radius: true,
    auto_create_areas: true,
    auto_create_odps: Boolean(props.preset_profile?.network ?? true),
    auto_create_sales: Boolean(props.preset_profile?.is_holding ?? true),
    smart_matching: true,
});

watch(
    () => [props.target_company_id, props.categories, props.preset_profile],
    () => {
        selectedTargetCompanyId.value = props.target_company_id || 1;
        if (!props.categories?.[selectedCategoryKey.value]) {
            selectedCategoryKey.value = props.categories?.['customers']
                ? 'customers'
                : (availableCategoryKeys.value[0] || 'customers');
            resetFile();
        }
        migrationOptions.value.auto_create_odps = Boolean(presetProfile.value.network);
        migrationOptions.value.auto_create_sales = Boolean(presetProfile.value.is_holding);
        if (!presetProfile.value.customers && mikrotikForm.value.mode === 'pppoe' && presetProfile.value.vouchers) {
            mikrotikForm.value.mode = 'hotspot';
        }
        if (!presetProfile.value.vouchers && mikrotikForm.value.mode === 'hotspot' && presetProfile.value.customers) {
            mikrotikForm.value.mode = 'pppoe';
        }
    }
);

// File State
const fileInputRef = ref(null);
const uploadedFile = ref(null);
const isDragging = ref(false);
const isParsing = ref(false);
const parsedRows = ref([]);
const detectedHeaders = ref([]);

// Modal State
const showGuideModal = ref(false);
const inspectedRow = ref(null);

// Dry Run State
const isDryRunning = ref(false);
const dryRunSummary = ref(null);
const dryRunRows = ref([]);
const dryRunSearch = ref('');
const activeStatusFilter = ref('all');

// Execution State
const isExecuting = ref(false);

const categoryShortLabels = {
    customers: 'Pelanggan (6 Tahap)',
    network: 'Jaringan FTTH',
    booking_survey: 'Booking & Survey',
    installation_activation: 'Instalasi & ONT',
    invoices: 'Tagihan / Invoice',
    payments: 'Pembayaran',
    employees: 'Karyawan & SDM',
    resellers: 'Reseller & Biller',
    vouchers: 'Voucher Hotspot',
};

function getCategoryShortLabel(key, fallback) {
    return categoryShortLabels[key] || fallback || key;
}

// Methods
function selectCategory(key) {
    if (parsedRows.value.length > 0) {
        if (!confirm('Mengganti kategori akan mereset data file yang sedang terbuka. Lanjutkan?')) {
            return;
        }
    }
    selectedCategoryKey.value = key;
    resetFile();
}

function triggerFileInput() {
    if (fileInputRef.value) {
        fileInputRef.value.click();
    }
}

function handleFileInput(e) {
    const file = e.target.files?.[0];
    if (file) {
        processFile(file);
    }
}

function handleFileDrop(e) {
    isDragging.value = false;
    const file = e.dataTransfer.files?.[0];
    if (file) {
        processFile(file);
    }
}

function resetFile() {
    uploadedFile.value = null;
    parsedRows.value = [];
    detectedHeaders.value = [];
    dryRunSummary.value = null;
    dryRunRows.value = [];
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

async function processFile(file) {
    resetFile();
    uploadedFile.value = file;
    isParsing.value = true;

    try {
        const ext = file.name.split('.').pop().toLowerCase();

        if (ext === 'xlsx' || ext === 'xls') {
            await parseExcelFile(file);
        } else {
            await parseCsvFile(file);
        }

        if (parsedRows.value.length > 0) {
            autoMapColumns();
            showColumnMapper.value = hasUnmatchedHeaders.value || Object.keys(columnMapping.value).some(k => columnMapping.value[k] && columnMapping.value[k] !== k);
        }

        if (parsedRows.value.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Berkas Kosong',
                text: 'Tidak ada baris data yang ditemukan di dalam berkas ini.',
            });
        }
    } catch (err) {
        console.error('Error parsing file:', err);
        Swal.fire({
            icon: 'error',
            title: 'Gagal Membaca Berkas',
            text: err.message || 'Format berkas tidak didukung atau rusak.',
        });
        resetFile();
    } finally {
        isParsing.value = false;
    }
}

// Download native Excel template (.xlsx) using SheetJS
async function downloadExcelTemplate() {
    try {
        const XLSX = await loadSheetJs();
        const def = currentCategory.value;
        if (!def) return;

        const headers = Object.keys(def.headers || {});
        const sampleRows = (def.sample && def.sample.length > 0) ? def.sample : [{}];

        // Build data: row 1 headers, subsequent rows sample rows
        const data = [
            headers,
            ...sampleRows.map(row => headers.map(h => row[h] !== undefined ? row[h] : ''))
        ];

        const ws = XLSX.utils.aoa_to_sheet(data);

        // Auto column widths
        ws['!cols'] = headers.map(h => ({
            wch: Math.max(h.length + 4, 16)
        }));

        const wb = XLSX.utils.book_new();
        XLSX.utils.book_append_sheet(wb, ws, 'Template ' + (def.title || 'Data').slice(0, 20));

        const fileName = `template_migrasi_${selectedCategoryKey.value}_${new Date().toISOString().slice(0, 10)}.xlsx`;
        XLSX.writeFile(wb, fileName);
    } catch (err) {
        console.error('Error downloading Excel template:', err);
        // Fallback to CSV
        window.open(`/settings/data-migration/template/${selectedCategoryKey.value}?company_id=${selectedTargetCompanyId.value}`, '_blank');
    }
}

// Client-side CSV Parser
function parseCsvFile(file) {
    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = (e) => {
            try {
                let text = e.target.result;
                const rows = parseCsvText(text);
                parsedRows.value = rows;
                if (rows.length > 0) {
                    detectedHeaders.value = Object.keys(rows[0]);
                }
                resolve();
            } catch (err) {
                reject(err);
            }
        };
        reader.onerror = () => reject(new Error('Gagal membaca file dari disk.'));
        reader.readAsText(file, 'UTF-8');
    });
}

function parseCsvText(text) {
    const lines = [];
    let row = [''];
    let inQuotes = false;
    let i = 0;

    // Strip BOM
    if (text.charCodeAt(0) === 0xFEFF) {
        text = text.slice(1);
    }

    // Strip sep= directive if present at the top
    if (text.startsWith('sep=')) {
        const nlIdx = text.indexOf('\n');
        if (nlIdx !== -1) {
            text = text.slice(nlIdx + 1);
        }
    }

    // Detect delimiter: check first line
    let delimiter = ',';
    const firstLineEnd = text.indexOf('\n');
    const sampleLine = firstLineEnd !== -1 ? text.slice(0, firstLineEnd) : text;
    if ((sampleLine.match(/;/g) || []).length > (sampleLine.match(/,/g) || []).length) {
        delimiter = ';';
    } else if ((sampleLine.match(/\t/g) || []).length > (sampleLine.match(/,/g) || []).length) {
        delimiter = '\t';
    }

    while (i < text.length) {
        const char = text[i];
        const next = text[i + 1];

        if (char === '"') {
            if (inQuotes && next === '"') {
                row[row.length - 1] += '"';
                i += 2;
                continue;
            } else {
                inQuotes = !inQuotes;
                i++;
                continue;
            }
        }

        if (char === delimiter && !inQuotes) {
            row.push('');
            i++;
            continue;
        }

        if ((char === '\r' || char === '\n') && !inQuotes) {
            if (char === '\r' && next === '\n') {
                i++;
            }
            if (row.length > 1 || row[0].trim() !== '') {
                lines.push(row);
            }
            row = [''];
            i++;
            continue;
        }

        row[row.length - 1] += char;
        i++;
    }

    if (row.length > 1 || row[0].trim() !== '') {
        lines.push(row);
    }

    if (lines.length < 2) return [];

    const rawHeaders = lines[0].map(h => normalizeKey(h));
    const results = [];

    for (let r = 1; r < lines.length; r++) {
        const line = lines[r];
        const obj = {};
        let hasValue = false;

        for (let c = 0; c < rawHeaders.length; c++) {
            const key = rawHeaders[c];
            const rawVal = (line[c] !== undefined ? line[c] : '').trim();
            const val = formatCellDateIfSerial(key, rawVal);
            obj[key] = val;
            if (val !== '') hasValue = true;
        }

        if (hasValue) {
            results.push(obj);
        }
    }

    return results;
}

// Smart auto-formatter for date values (including Excel serial numbers like 43770 -> 2019-11-01)
function formatCellDateIfSerial(key, val) {
    if (val === null || val === undefined || val === '') return '';

    // If SheetJS parsed it directly into a JavaScript Date object
    if (val instanceof Date) {
        const y = val.getUTCFullYear();
        const m = String(val.getUTCMonth() + 1).padStart(2, '0');
        const d = String(val.getUTCDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    // NEVER convert currency, fee, quantity, phone, ID, port, or code columns into dates
    const isNonDateNumericField = /(?:nominal|jumlah|total|gaji|tarif|biaya|amount|price|tagihan|diskon|port|meter|jarak|rx|power|redaman|telepon|phone|hp|wa|rek|rekening|nip|iak|kode|sn|vlan|metode|status|bulan|tahun|lat|lng|long)/i.test(key);
    if (isNonDateNumericField) {
        return typeof val === 'string' ? val.trim() : String(val);
    }

    // Strict date column detection (e.g. tgl_bayar, tgl_registrasi, tgl_aktivasi, tgl_jatuh_tempo, tgl_bergabung, tgl_survey, join_date)
    const isStrictDateField = /(?:^|_)(?:tgl|tanggal|date|jatuh_tempo|jadwal_survey|jadwal_pasang)(?:$|_)/i.test(key);
    const num = Number(val);

    if (isStrictDateField && !isNaN(num) && num >= 10000 && num <= 75000) {
        // Convert Excel serial days to UTC date (accounting for 1900 leap year bug offset: 25569)
        const date = new Date(Math.round((num - 25569) * 86400 * 1000));
        if (!isNaN(date.getTime())) {
            const y = date.getUTCFullYear();
            const m = String(date.getUTCMonth() + 1).padStart(2, '0');
            const d = String(date.getUTCDate()).padStart(2, '0');
            return `${y}-${m}-${d}`;
        }
    }

    return typeof val === 'string' ? val.trim() : String(val);
}

function formatDisplayValue(header, val) {
    if (val === undefined || val === null || val === '') return '-';
    return formatCellDateIfSerial(header, val);
}

// Client-side Excel Parser with Dynamic SheetJS CDN
async function parseExcelFile(file) {
    const XLSX = await loadSheetJs();
    const data = await file.arrayBuffer();
    const workbook = XLSX.read(data, { type: 'array', cellDates: true, dateNF: 'yyyy-mm-dd' });
    const firstSheetName = workbook.SheetNames[0];
    const worksheet = workbook.Sheets[firstSheetName];
    // Gunakan raw: true agar nominal angka & objek Date tidak rusak oleh format ribuan/locale Excel
    const rawJson = XLSX.utils.sheet_to_json(worksheet, { defval: '', raw: true });

    if (!rawJson || rawJson.length === 0) {
        parsedRows.value = [];
        return;
    }

    const normalized = rawJson.map(row => {
        const item = {};
        for (const [k, v] of Object.entries(row)) {
            const cleanKey = normalizeKey(k);
            item[cleanKey] = formatCellDateIfSerial(cleanKey, v);
        }
        return item;
    });

    parsedRows.value = normalized;
    if (normalized.length > 0) {
        detectedHeaders.value = Object.keys(normalized[0]);
    }
}

function loadSheetJs() {
    if (window.XLSX) return Promise.resolve(window.XLSX);
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://cdn.sheetjs.com/xlsx-latest/package/dist/xlsx.full.min.js';
        script.onload = () => resolve(window.XLSX);
        script.onerror = () => {
            const fallback = document.createElement('script');
            fallback.src = 'https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js';
            fallback.onload = () => resolve(window.XLSX);
            fallback.onerror = () => reject(new Error('Gagal memuat Excel parser. Anda dapat menyimpan file Excel Anda sebagai CSV (.csv) untuk melanjutkan secara langsung.'));
            document.head.appendChild(fallback);
        };
        document.head.appendChild(script);
    });
}

function normalizeKey(str) {
    return String(str || '')
        .trim()
        .toLowerCase()
        .replace(/[\s\-_/\\()]+/g, '_')
        .replace(/^_+|_+$/g, '');
}

function getRowIdentifier(raw) {
    if (!raw) return '-';
    return raw.kode_pelanggan || raw.customer_code || raw.nama_lengkap || raw.email || raw.nomor_iak || raw.nama_odp || raw.sn_ont || raw.nomor_invoice || raw.nomor_referensi || Object.values(raw).find(v => v) || '-';
}

function inspectRow(item) {
    inspectedRow.value = item;
}

// Dry Run Call (chunked otomatis untuk file besar >500 baris agar bebas timeout/payload limit)
async function runDryRun() {
    if (parsedRows.value.length === 0) return;

    isDryRunning.value = true;
    try {
        const sourceRows = getMappedRowsForUpload();
        const chunkSize = 500;
        const totalInput = sourceRows.length;
        const totalChunks = Math.ceil(totalInput / chunkSize);

        let mergedRows = [];
        let errorCount = 0;
        let validCount = 0;
        let warningCount = 0;

        for (let c = 0; c < totalChunks; c++) {
            const offset = c * chunkSize;
            const chunk = sourceRows.slice(offset, offset + chunkSize);

            const payload = {
                category: selectedCategoryKey.value,
                target_company_id: selectedTargetCompanyId.value,
                rows: chunk,
                options: migrationOptions.value,
            };

            const res = await axios.post('/settings/data-migration/dry-run', payload);
            if (!res.data || !res.data.success) {
                throw new Error(res.data?.message || 'Gagal menjalankan validasi.');
            }

            const summary = res.data.summary || {};
            errorCount += Number(summary.error_count ?? summary.errors ?? 0);
            validCount += Number(summary.valid_count ?? summary.valid ?? 0);
            warningCount += Number(summary.warning_count ?? summary.warnings ?? 0);

            const chunkRows = (res.data.rows || []).map((r, idx) => ({
                ...r,
                row_index: offset + idx + 1,
            }));
            mergedRows = mergedRows.concat(chunkRows);
        }

        const totalRows = mergedRows.length;
        const readyCount = validCount + warningCount;

        dryRunSummary.value = {
            total: totalRows,
            valid: validCount,
            warnings: warningCount,
            errors: errorCount,
            error_count: errorCount,
            valid_count: validCount,
            warning_count: warningCount,
            total_rows: totalRows,
        };
        dryRunRows.value = mergedRows;
        activeStatusFilter.value = 'all';

        if (errorCount === 0) {
            const warnNote = warningCount > 0 ? ` (${warningCount} baris memiliki catatan peringatan/warning)` : '';
            Swal.fire({
                icon: 'success',
                title: 'Dry-Run Berhasil!',
                text: `Seluruh ${readyCount} baris data lolos validasi${warnNote} dan siap diimpor ke database.`,
                timer: 3000,
                showConfirmButton: false,
            });
        } else {
            Swal.fire({
                icon: 'warning',
                title: 'Ditemukan Kesalahan Validasi',
                text: `Terdapat ${errorCount} baris yang bermasalah dari ${totalRows} baris. Teliti rincian di tabel bawah atau unduh laporan error.`,
            });
        }
    } catch (err) {
        console.error('Dry-run error:', err);
        Swal.fire({
            icon: 'error',
            title: 'Gagal Validasi',
            text: err.response?.data?.message || err.message || 'Terjadi kesalahan sistem saat dry-run.',
        });
    } finally {
        isDryRunning.value = false;
    }
}

// Filtered Dry Run Rows
const filteredDryRunRows = computed(() => {
    let rows = dryRunRows.value;

    if (activeStatusFilter.value !== 'all') {
        rows = rows.filter(r => r.status === activeStatusFilter.value);
    }

    if (dryRunSearch.value.trim() !== '') {
        const q = dryRunSearch.value.toLowerCase();
        rows = rows.filter(r => {
            const ident = String(getRowIdentifier(r.raw)).toLowerCase();
            const errors = (r.errors || []).join(' ').toLowerCase();
            const warnings = (r.warnings || []).join(' ').toLowerCase();
            const rowIdx = String(r.row_index);
            return ident.includes(q) || errors.includes(q) || warnings.includes(q) || rowIdx.includes(q);
        });
    }

    return rows;
});

// Download Error Report CSV
async function downloadErrorReport() {
    if (!dryRunRows.value || dryRunRows.value.length === 0) return;

    const errorRows = dryRunRows.value.filter(r => r.status === 'error' || r.status === 'warning');

    try {
        const response = await axios.post(
            '/settings/data-migration/error-report',
            {
                category: selectedCategoryKey.value,
                errors: errorRows,
            },
            { responseType: 'blob' }
        );

        const url = window.URL.createObjectURL(new Blob([response.data]));
        const link = document.createElement('a');
        link.href = url;
        link.setAttribute('download', `laporan_error_migrasi_${selectedCategoryKey.value}_${Date.now()}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(() => window.URL.revokeObjectURL(url), 1000);
    } catch (err) {
        console.error('Download error report failed:', err);
        Swal.fire({
            icon: 'error',
            title: 'Gagal Mengunduh',
            text: 'Tidak dapat mengunduh laporan kesalahan.',
        });
    }
}

// Final Execution Call with Chunked Batching & Real-time Progress Bar
async function executeImport() {
    if (parsedRows.value.length === 0) return;

    const sourceRows = getMappedRowsForUpload();
    const totalRows = sourceRows.length;

    const activeBypasses = [];
    if (migrationOptions.value.bypass_commission) activeBypasses.push('Komisi');
    if (migrationOptions.value.bypass_material_stock) activeBypasses.push('Stok Gudang');
    if (migrationOptions.value.bypass_whatsapp) activeBypasses.push('WhatsApp');
    if (migrationOptions.value.bypass_radius) activeBypasses.push('RADIUS/MikroTik');
    const bypassLabel = activeBypasses.length > 0
        ? `Aktif (${activeBypasses.join(', ')})`
        : '<span class="text-rose-600 font-bold">NONAKTIF (Semua efek operasional berjalan live!)</span>';

    const confirmResult = await Swal.fire({
        title: 'Konfirmasi Eksekusi Migrasi',
        html: `
            <div class="text-left text-xs space-y-2 text-slate-700">
                <p>Anda akan melakukan migrasi data secara permanen ke database:</p>
                <div class="bg-slate-100 p-3 rounded-lg space-y-1">
                    <div><strong>Modul:</strong> ${currentCategory.value.title}</div>
                    <div><strong>Total Baris:</strong> ${totalRows} baris</div>
                    <div><strong>Mode Duplikat:</strong> ${migrationOptions.value.duplicate_mode.toUpperCase()}</div>
                    <div><strong>Bypass Protections:</strong> ${bypassLabel}</div>
                </div>
                <p class="text-rose-600 font-semibold">Tindakan ini akan mencatat log resmi ke AuditLog sistem.</p>
            </div>
        `,
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#10b981',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Ya, Jalankan Impor Sekarang',
        cancelButtonText: 'Batal',
    });

    if (!confirmResult.isConfirmed) return;

    isExecuting.value = true;

    // Show Progress Modal
    Swal.fire({
        title: 'Memproses Migrasi Data...',
        html: `
            <div class="text-left text-xs space-y-3 py-2 text-slate-700">
                <div class="flex justify-between items-center text-xs font-semibold text-slate-700">
                    <span id="batch-progress-status">Menyiapkan batch pengiriman...</span>
                    <span id="batch-progress-percent" class="text-indigo-600 font-bold">0%</span>
                </div>
                <div class="w-full bg-slate-200 rounded-full h-3 overflow-hidden shadow-inner">
                    <div id="batch-progress-bar" class="bg-gradient-to-r from-indigo-500 to-emerald-500 h-3 rounded-full transition-all duration-300" style="width: 0%"></div>
                </div>
                <div class="bg-slate-50 border border-slate-200 rounded-lg p-3 text-xs grid grid-cols-2 gap-2 text-slate-600">
                    <div>Progress: <strong id="batch-progress-count" class="text-slate-900">0</strong> / ${totalRows} baris</div>
                    <div>Baris Baru: <strong id="batch-progress-created" class="text-emerald-600 font-bold">0</strong></div>
                    <div>Diperbarui: <strong id="batch-progress-updated" class="text-blue-600 font-bold">0</strong></div>
                    <div>Dilewati/Skip: <strong id="batch-progress-skipped" class="text-amber-600 font-bold">0</strong></div>
                </div>
                <p class="text-[11px] text-slate-400 italic text-center">Mohon jangan menutup jendela browser selama proses berjalan...</p>
            </div>
        `,
        allowOutsideClick: false,
        allowEscapeKey: false,
        showConfirmButton: false,
        didOpen: () => {
            Swal.showLoading();
        }
    });

    // Gunakan 1 transaksi atomik penuh untuk <= 300 baris; chunk 150 baris untuk file sangat besar
    const batchSize = totalRows <= 300 ? totalRows : 150;
    const totalBatches = Math.ceil(totalRows / batchSize);

    let totalCreated = 0;
    let totalUpdated = 0;
    let totalSkipped = 0;
    let totalFailed = 0;
    let batchErrors = [];

    try {
        for (let b = 0; b < totalBatches; b++) {
            const start = b * batchSize;
            const end = Math.min(start + batchSize, totalRows);
            const chunk = sourceRows.slice(start, end);

            // Update UI Elements
            const currentPercent = Math.round((start / totalRows) * 100);
            const statusElem = document.getElementById('batch-progress-status');
            const percentElem = document.getElementById('batch-progress-percent');
            const barElem = document.getElementById('batch-progress-bar');
            const countElem = document.getElementById('batch-progress-count');
            const createdElem = document.getElementById('batch-progress-created');
            const updatedElem = document.getElementById('batch-progress-updated');
            const skippedElem = document.getElementById('batch-progress-skipped');

            if (statusElem) statusElem.textContent = `Memproses batch ${b + 1} dari ${totalBatches} (${start + 1}-${end})...`;
            if (percentElem) percentElem.textContent = `${currentPercent}%`;
            if (barElem) barElem.style.width = `${currentPercent}%`;
            if (countElem) countElem.textContent = `${start}`;
            if (createdElem) createdElem.textContent = `${totalCreated}`;
            if (updatedElem) updatedElem.textContent = `${totalUpdated}`;
            if (skippedElem) skippedElem.textContent = `${totalSkipped}`;

            const payload = {
                category: selectedCategoryKey.value,
                target_company_id: selectedTargetCompanyId.value,
                rows: chunk,
                options: {
                    ...migrationOptions.value,
                    ...(totalBatches > 1 ? { batch_label: `Batch ${b + 1}/${totalBatches}` } : {}),
                },
            };

            try {
                const res = await axios.post('/settings/data-migration/execute', payload);
                if (res.data && res.data.success) {
                    totalCreated += res.data.created_count || 0;
                    totalUpdated += res.data.updated_count || 0;
                    totalSkipped += res.data.skipped_count || 0;
                    totalFailed += res.data.failed_count || 0;
                } else {
                    totalFailed += chunk.length;
                    batchErrors.push(`Batch ${b + 1} (${start + 1}-${end}): ${res.data?.message || 'Gagal memproses batch'}`);
                }
            } catch (chunkErr) {
                totalFailed += chunk.length;
                const errDetail = chunkErr.response?.data?.message || chunkErr.message || 'Galat jaringan / server';
                batchErrors.push(`Batch ${b + 1} (${start + 1}-${end}): ${errDetail}`);
                console.error(`Error in batch ${b + 1}:`, chunkErr);
            }
        }

        // Final UI update to 100%
        const percentElem = document.getElementById('batch-progress-percent');
        const barElem = document.getElementById('batch-progress-bar');
        const countElem = document.getElementById('batch-progress-count');
        const createdElem = document.getElementById('batch-progress-created');
        const updatedElem = document.getElementById('batch-progress-updated');
        const skippedElem = document.getElementById('batch-progress-skipped');
        if (percentElem) percentElem.textContent = '100%';
        if (barElem) barElem.style.width = '100%';
        if (countElem) countElem.textContent = `${totalRows}`;
        if (createdElem) createdElem.textContent = `${totalCreated}`;
        if (updatedElem) updatedElem.textContent = `${totalUpdated}`;
        if (skippedElem) skippedElem.textContent = `${totalSkipped}`;

        // Give a slight delay so user sees 100% completion
        await new Promise(r => setTimeout(r, 600));

        if (batchErrors.length === 0) {
            Swal.fire({
                icon: 'success',
                title: 'Migrasi Selesai!',
                html: `
                    <div class="text-left text-xs space-y-2 text-slate-700">
                        <p class="text-emerald-700 font-bold text-sm">Semua data (${totalRows} baris) telah berhasil diproses:</p>
                        <div class="bg-emerald-50 border border-emerald-200 p-3 rounded-lg space-y-1">
                            <div>✓ Berhasil Dibuat: <strong>${totalCreated}</strong> baris</div>
                            <div>✓ Berhasil Diperbarui: <strong>${totalUpdated}</strong> baris</div>
                            <div>- Dilewati (Skip): <strong>${totalSkipped}</strong> baris</div>
                            <div>✕ Gagal: <strong>${totalFailed}</strong> baris</div>
                        </div>
                    </div>
                `,
                confirmButtonText: 'Selesai & Muat Ulang',
            }).then(() => {
                router.reload();
            });
        } else {
            Swal.fire({
                icon: 'warning',
                title: 'Migrasi Selesai dengan Catatan',
                html: `
                    <div class="text-left text-xs space-y-2 text-slate-700">
                        <div class="bg-amber-50 border border-amber-200 p-3 rounded-lg space-y-1">
                            <div>✓ Berhasil Dibuat: <strong>${totalCreated}</strong> baris</div>
                            <div>✓ Berhasil Diperbarui: <strong>${totalUpdated}</strong> baris</div>
                            <div>- Dilewati (Skip): <strong>${totalSkipped}</strong> baris</div>
                            <div>✕ Gagal: <strong>${totalFailed}</strong> baris</div>
                        </div>
                        <div class="text-rose-600 font-semibold mt-2">Daftar Kesalahan Batch:</div>
                        <div class="max-h-32 overflow-y-auto text-[11px] bg-rose-50 border border-rose-200 p-2 rounded text-rose-700">
                            ${batchErrors.map(e => `<div>• ${e}</div>`).join('')}
                        </div>
                    </div>
                `,
                confirmButtonText: 'Tutup & Muat Ulang',
            }).then(() => {
                router.reload();
            });
        }
    } catch (err) {
        console.error('Execution error:', err);
        Swal.fire({
            icon: 'error',
            title: 'Galat Eksekusi Impor',
            text: err.response?.data?.message || err.message || 'Terjadi kesalahan saat menyimpan data.',
        });
    } finally {
        isExecuting.value = false;
    }
}

function formatDate(dateStr) {
    if (!dateStr) return '-';
    try {
        const d = new Date(dateStr);
        return d.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch (e) {
        return dateStr;
    }
}

const isSyncingRadiusMigration = ref(false);
async function syncMigrationToRadius() {
    const confirm = await Swal.fire({
        icon: 'question',
        title: `Sync Data ${targetCompanyLabel.value} ke RADIUS VizBill?`,
        text: 'Seluruh Paket Layanan, Profil Voucher, Pelanggan (PPPoE/Hotspot), dan Voucher milik perusahaan target akan ditulis ke server RADIUS VizBill sebagai persiapan cutover dari MikroTik/RLRadius.',
        showCancelButton: true,
        confirmButtonText: 'Ya, Sync Sekarang',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
    });
    if (!confirm.isConfirmed) return;

    isSyncingRadiusMigration.value = true;
    try {
        const res = await axios.post('/settings/data-migration/sync-radius', {
            target_company_id: selectedTargetCompanyId.value,
        });
        if (res.data?.success) {
            await Swal.fire({
                icon: 'success',
                title: 'RADIUS Siap untuk Cutover!',
                text: res.data.message + ' Langkah berikutnya: daftarkan router di menu MikroTik & RADIUS → NAS / Router.',
                confirmButtonColor: '#059669',
            });
        } else {
            throw new Error(res.data?.message || 'Gagal menyinkronkan data ke RADIUS.');
        }
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Sync RADIUS',
            text: err.response?.data?.message || err.message,
        });
    } finally {
        isSyncingRadiusMigration.value = false;
    }
}

// ── 1-KLIK MIKROTIK SCAN & IMPORT ──────────────────────────────────────
async function copyMikrotikFixCommand(cmd) {
    if (!cmd) return;
    try {
        await navigator.clipboard.writeText(cmd);
        Swal.fire({
            icon: 'success',
            title: 'Perintah Winbox Disalin!',
            text: 'Tempel di Winbox → New Terminal, lalu klik Scan Router MikroTik lagi.',
            timer: 2500,
            showConfirmButton: false,
        });
    } catch {
        Swal.fire({
            icon: 'info',
            title: 'Salin Manual Perintah Ini',
            text: cmd,
        });
    }
}

async function scanMikrotikRouter() {
    isScanningMikrotik.value = true;
    mikrotikScanResult.value = null;
    try {
        const res = await axios.post('/settings/data-migration/mikrotik/scan', {
            target_company_id: selectedTargetCompanyId.value,
            ...mikrotikForm.value,
        });
        if (!res.data?.success) {
            throw new Error(res.data?.message || 'Gagal memindai router MikroTik.');
        }
        mikrotikScanResult.value = res.data.data;
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Scan MikroTik',
            text: err.response?.data?.message || err.message || 'Pastikan IP, Port API, dan kredensial benar.',
        });
    } finally {
        isScanningMikrotik.value = false;
    }
}

async function executeMikrotikImport() {
    if (!mikrotikScanResult.value || !mikrotikScanResult.value.rows?.length) return;
    isImportingInstant.value = true;
    try {
        const res = await axios.post('/settings/data-migration/mikrotik/import', {
            target_company_id: selectedTargetCompanyId.value,
            mode: mikrotikScanResult.value.mode,
            profiles: mikrotikScanResult.value.profiles,
            rows: mikrotikScanResult.value.rows,
            options: instantImportOptions.value,
        });
        if (res.data?.success) {
            await Swal.fire({
                icon: 'success',
                title: 'Impor MikroTik Berhasil!',
                text: res.data.message,
            });
            router.reload();
        } else {
            throw new Error(res.data?.message || 'Gagal mengimpor data MikroTik.');
        }
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Impor MikroTik',
            text: err.response?.data?.message || err.message,
        });
    } finally {
        isImportingInstant.value = false;
    }
}

// ── 1-KLIK FREERADIUS SCAN & IMPORT ────────────────────────────────────
async function scanFreeRadiusSource() {
    isScanningFreeRadius.value = true;
    freeRadiusScanResult.value = null;
    try {
        const fd = new FormData();
        fd.append('target_company_id', String(selectedTargetCompanyId.value));
        fd.append('source', freeRadiusForm.value.source);
        if (freeRadiusForm.value.source === 'sql') {
            if (freeRadiusSqlFile.value) {
                fd.append('sql_file', freeRadiusSqlFile.value);
            } else {
                fd.append('sql_content', freeRadiusForm.value.sql_content || '');
            }
        } else {
            fd.append('db_host', freeRadiusForm.value.db_host || '');
            fd.append('db_port', String(freeRadiusForm.value.db_port || 3306));
            fd.append('db_name', freeRadiusForm.value.db_name || '');
            fd.append('db_user', freeRadiusForm.value.db_user || '');
            fd.append('db_pass', freeRadiusForm.value.db_pass || '');
        }
        const res = await axios.post('/settings/data-migration/freeradius/parse', fd);
        if (!res.data?.success) {
            throw new Error(res.data?.message || 'Gagal membaca data FreeRADIUS.');
        }
        freeRadiusScanResult.value = res.data.data;
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Ekstrak FreeRADIUS',
            text: err.response?.data?.message || err.message,
        });
    } finally {
        isScanningFreeRadius.value = false;
    }
}

async function executeFreeRadiusImport() {
    if (!freeRadiusScanResult.value || !freeRadiusScanResult.value.rows?.length) return;
    isImportingInstant.value = true;
    try {
        const res = await axios.post('/settings/data-migration/freeradius/import', {
            target_company_id: selectedTargetCompanyId.value,
            groups: freeRadiusScanResult.value.groups,
            rows: freeRadiusScanResult.value.rows,
            options: instantImportOptions.value,
        });
        if (res.data?.success) {
            await Swal.fire({
                icon: 'success',
                title: 'Migrasi FreeRADIUS Berhasil!',
                text: res.data.message,
            });
            router.reload();
        } else {
            throw new Error(res.data?.message || 'Gagal mengimpor data FreeRADIUS.');
        }
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Impor FreeRADIUS',
            text: err.response?.data?.message || err.message,
        });
    } finally {
        isImportingInstant.value = false;
    }
}
</script>
