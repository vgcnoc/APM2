# Remote ONT melalui VPS, dilindungi login VIZBILL

Proxy ini adalah opsi baru, terpisah dari link IP langsung. Origin yang disetujui: `https://remote.viruzs.net`. Jangan menaruh HTML/JavaScript ONT di origin admin VIZBILL: halaman perangkat tidak boleh memperoleh akses same-origin ke sesi admin.

## Pemisahan VPN dan IP publik (23 Desember 2026)

`ONT_REMOTE_PROXY_ENABLED=true` berlaku untuk NAS dengan `vpn_ip` terisi saja. NAS tanpa VPN tetap mengembalikan `http://<IP publik NAS>:8088` seperti sebelum proxy; tidak membuat tiket/grant proxy baru. VPN yang salah atau terputus tidak dialihkan diam-diam ke publik. Satu tujuan per NAS, pemilik sesi, scope mitra, validasi sesi pelanggan dan watchdog sekitar lima menit tetap sama pada kedua mode.

Link publik langsung **tidak dilindungi login VIZBILL**: login aplikasi hanya mengizinkan penyiapan/penutupan NAT, bukan HTTP yang masuk langsung ke router. Selama NAT aktif, siapa pun yang dapat mencapai port tersebut dapat mencapai login ONT bila tidak dibatasi firewall/ACL. Login ONT tetap diperlukan. Pembatasan sumber khusus tidak dihapus otomatis.

Sesi public-proxy yang dibuat versi sebelumnya harus ditutup oleh pemiliknya sebelum menyiapkan ulang. Setelah NAT dinonaktifkan dan flow lama dibersihkan, penutupan hanya menghapus `src-address` yang persis cocok dengan `source_address` pada lease public-proxy milik aplikasi. ACL VPN, ACL yang berubah/custom, rule lain, dan sesi pelanggan tidak disentuh. Bila lease lama sudah hilang tetapi ACL sumber VPS masih ada, pembukaan ditolak dan meminta pemeriksaan Winbox; tidak menebak kepemilikan rule.

## Alur dan batas keamanan

Pemilihan IP baru pada NAS/router yang sama mengganti remote **milik akun pembuka yang sama** secara otomatis, setelah konfirmasi. Tujuan baru harus lolos accounting/live API dan validasi router lebih dahulu. Di bawah satu mutex NAS: validasi lease/NAT/watchdog lama → nonaktifkan NAT → hentikan watchdog lama → bersihkan conntrack remote lama yang spesifik → hapus lease lama → validasi ulang sesi baru → buat lease/watchdog baru → aktifkan NAT baru. Tidak ada disconnect PPP/Hotspot atau penghapusan conntrack global. Kegagalan cleanup tidak mengaktifkan tujuan baru dan menyisakan reservasi untuk pemulihan. Perubahan konfigurasi di luar aplikasi tetap ditolak; router/mitra berbeda tetap independen. Grant proxy lama tidak cocok lagi dengan fingerprint lease baru.

Jika remote masih milik **akun lain**, request biasa tidak mengubah router dan mengembalikan error validasi `takeover_confirmation`. UI meminta konfirmasi kedua **Ambil Alih Remote**; hanya setelah pengguna menyetujui, request baru membawa `take_over=true`. Membatalkan tidak mengirim request kedua. Timeout/502 tidak pernah diulang sebagai pengambilalihan. Aktor harus login, aktif, memiliki izin remote (`menu_routers`/`menu_radius_nas`), cocok dengan ID pengaju, dan berasal dari perusahaan NAS yang sama; holding Super Admin tetap mengikuti scope/workspace yang diizinkan. Relasi NAS/router dan company lease diverifikasi. Flag ini tidak mengambil alih NAT manual tanpa lease, tidak melintasi mitra, dan tidak mengendurkan pemeriksaan source ACL, watchdog, live session, mutex, atau opt-in satu node aktif.

Pengambilalihan menutup/menyelesaikan cleanup lease lama terlebih dahulu, lalu membuat lease milik aktor baru; termasuk bila target IP sama. Akun lama tidak dapat menutup lease baru atau memakai grant proxy lamanya. Audit `ONT remote takeover` hanya menyimpan ID NAS/perusahaan, ID pengguna lama/baru dan tahap requested/old_remote_closed/completed; bukan password, cookie, URL tiket atau body form. Request lama tanpa flag tidak diam-diam diubah menjadi pengambilalihan.

Yang ditutup otomatis adalah **koneksi/reservasi remote**, bukan tab browser atau login ONT. Tutup tab ONT lama sebelum membuka tujuan baru, dan minta petugas sebelumnya melakukan hal yang sama saat pengambilalihan: satu browser memakai cookie proxy yang sama, dan URL IP publik langsung memakai port router yang sama. Jangan terus memakai halaman ONT lama setelah mengganti tujuan. Akses IP publik langsung tetap tidak diautentikasi VIZBILL dan dapat dihubungi ulang oleh pihak yang dapat mencapai portnya; pemutusan flow bukan pencabutan akses HTTP publik. Perubahan mode VPN/publik/proxy tetap memerlukan penutupan eksplisit seperti panduan migrasi di atas.

1. Admin menyiapkan remote dari **RADIUS → Pengguna Online**. Semua validasi sesi, kepemilikan satu tujuan/NAS, mutex, dan watchdog lama tetap berlaku.
2. Untuk NAS VPN ketika proxy aktif, NAT `Vizbill ONT` dibatasi dengan `src-address=<IP sumber VPN VPS>/32`, diambil dari socket API VPS yang sebenarnya. Rule dengan ACL sumber khusus yang berbeda ditolak, bukan ditimpa. NAS IP publik menggunakan mode langsung di atas, bukan alur proxy berikut ini.
3. **Buka Remote ONT** menuju broker pada domain aplikasi, tetap memakai login, menu permission, scope perusahaan, dan kepemilikan remote. Broker membuat tiket acak satu kali (30 detik), bukan mengirim cookie/session ID login ke browser atau perangkat.
4. Tiket dipertukarkan pada host terpisah menjadi cookie opaque `__Host-vizbill_ont_proxy` (Secure, HttpOnly, SameSite=Strict, host-only). Grant hanya berlaku sampai lima menit dari pembukaan remote. Link handoff bukan URL untuk dibagikan.
5. Setiap permintaan membaca ulang sesi login server, status/izin pengguna, perusahaan/workspace, password fingerprint, lease, dan accounting segar. Logout, perubahan password/izin/perusahaan, penutupan/penggantian lease, atau expiry mencabut akses. Di bawah mutex NAS, target/source ACL NAT dan watchdog diperiksa lagi sebelum HTTP diteruskan. Tujuan selalu IP NAS tersimpan pada port 8088, tidak pernah parameter URL dari browser.
6. Request Cookie VIZBILL, CSRF, remember cookie, dan token proxy tidak diteruskan ke ONT. Cookie perangkat dipisahkan per grant, domain/path dinormalisasi ke host proxy, dan umur dibatasi ke umur grant. Pengalihan ke host lain ditolak; HTTP client tidak mengikuti redirect. Proxy tidak menerima URL target, CONNECT, WebSocket, atau service worker.
7. Fetch Metadata + Origin menolak permintaan cross-origin, termasuk cross-site GET yang bisa memicu aksi firmware lama. CSP membatasi form, skrip eksternal, dan koneksi ke origin proxy. Halaman ONT tetap membutuhkan login perangkatnya sendiri; VIZBILL tidak menyimpan atau menebak password ONT.

HTTP body/respons maksimum 8 MiB, koneksi tiga detik, keseluruhan dibatasi, dan tidak ada retry otomatis pada POST. Multipart/file upload (termasuk firmware) belum didukung: gunakan VPN admin untuk itu. Cookie yang hanya dibuat JavaScript dan belum pernah diterbitkan ONT tidak dikirim; beberapa firmware legacy mungkin memerlukan penyesuaian. Pengujian autentikasi VIZBILL bukan bukti bahwa seluruh menu setiap model ONT sudah kompatibel.

### Form login dan Referrer-Policy

Halaman perangkat memakai `Referrer-Policy: same-origin`: form POST biasa tetap mengirim Origin HTTPS proxy, sedangkan Referer ke origin lain tidak dikirim. Kebijakan `no-referrer` pada halaman perangkat membuat browser mengirim `Origin: null` untuk form POST non-CORS, sehingga validasi asal menolak login dengan 403. Lihat [algoritme Origin pada Fetch Standard](https://fetch.spec.whatwg.org/#append-a-request-origin-header). Pemeriksaan Origin tetap ketat; nilai null, absen, origin lain atau Fetch Metadata cross-origin tetap ditolak. Broker dan halaman pertukaran tiket tetap `no-referrer` agar URL tiket tidak ikut diteruskan ke ONT. Perbaikan ini tidak melonggarkan pemeriksaan login/lease/mitra atau mengubah password ONT.

## Aktivasi pada satu VPS utama

- DNS A `remote.viruzs.net` → IP VPS utama. HTTPS harus valid; jangan menonaktifkan verifikasi sertifikat.
- Sediakan HTTP ACME challenge lalu terbitkan sertifikat untuk hostname ini menggunakan akun Certbot yang sudah ada. Gunakan vhost khusus dari `deploy/ont-proxy.nginx`, sesuaikan root/socket hanya bila memang berbeda. `nginx -t` harus lulus sebelum reload.
- Vhost tidak boleh memakai `try_files`/static alias aplikasi, tidak boleh melayani file `.php` selain front controller tetap, serta tidak boleh meneruskan upstream URL dari query. Host ini tidak melayani login admin biasa. Akses tanpa grant harus 401; host utama tetap meminta login.
- Access/error request logging pada vhost proxy sengaja dimatikan: tiket sekali pakai, URL perangkat, form login dan cookie tidak boleh masuk log. Bila menambah audit, log hanya ID pengguna/NAS, status, waktu; jangan body/query/header/token.
- Atur `ONT_REMOTE_PROXY_ENABLED=true`, `ONT_REMOTE_PROXY_ORIGIN=https://remote.viruzs.net`. `ONT_REMOTE_PROXY_PUBLIC_SOURCE_IP` hanya dipertahankan untuk mendeteksi ACL public-proxy versi lama; bukan syarat remote publik langsung yang baru. `RADIUS_ONT_REMOTE_ENABLED=true` tetap hanya pada satu node aktif.
- Wajib sesi server (file/database/Redis), `SESSION_DOMAIN` kosong/host-only, bukan parent `.viruzs.net`. Cookie-based session storage ditolak. Cache dan sesi harus terbaca worker PHP pada node aktif. Jangan menjalankan pengendali remote di standby.
- Deploy kode/aset, jalankan cache config/route ulang (domain route dibaca saat cache dibuat), reload FPM/Nginx sesuai prosedur. Tidak ada migration database baru untuk proxy.
- Tutup remote langsung yang lama lebih dahulu dan siapkan ulang supaya ACL sumber serta lease bertanda proxy dibuat. Jangan mengambil alih rule aktif tanpa reservasi. Browser komputer tidak perlu VPN lagi; VPS tetap harus dapat menjangkau NAT dan HTTP ONT.

## Verifikasi dan rollback

Periksa HTTPS, akses anonymous 401, broker tanpa login 302/401, serta host utama/Dania tetap normal. Uji satu ONT: login VIZBILL → Siapkan Remote → Buka Remote → login ONT. Konfirmasi aset, redirect, form biasa, Tutup Remote, expiry dan logout; jangan reboot atau mengubah konfigurasi pelanggan untuk pengujian. Aksi login ONT menunggu kredensial pengguna, tidak diuji dengan menebak password.

Rollback: tutup semua sesi, set proxy disabled dan rebuild config/routes. Domain proxy harus tetap menolak akses, bukan diarahkan ke login admin atau membuka upstream tanpa autentikasi. ACL `/32` yang sudah terpasang pada NAT sengaja tidak dihapus diam-diam; sebelum kembali ke link IP langsung, periksa rule dalam keadaan disabled dan ubah ACL secara sadar melalui Winbox. Jangan menghapus rule lain, conntrack global, VPN atau RADIUS.
