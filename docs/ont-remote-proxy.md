# Remote ONT melalui VPS, dilindungi login VIZBILL

Proxy ini adalah opsi baru, terpisah dari link IP langsung. Origin yang disetujui: `https://remote.viruzs.net`. Jangan menaruh HTML/JavaScript ONT di origin admin VIZBILL: halaman perangkat tidak boleh memperoleh akses same-origin ke sesi admin.

## Alur dan batas keamanan

1. Admin menyiapkan remote dari **RADIUS → Pengguna Online**. Semua validasi sesi, kepemilikan satu tujuan/NAS, mutex, dan watchdog lama tetap berlaku.
2. Jika proxy aktif, NAT `Vizbill ONT` dibatasi dengan `src-address=<IP sumber VPS>/32`. Untuk VPN, IP diambil dari socket API VPS yang sebenarnya. Untuk NAS publik wajib konfigurasi IP keluar eksplisit; tidak ditebak atau dibuka ke seluruh internet. Rule dengan ACL sumber khusus yang berbeda ditolak, bukan ditimpa.
3. **Buka Remote ONT** menuju broker pada domain aplikasi, tetap memakai login, menu permission, scope perusahaan, dan kepemilikan remote. Broker membuat tiket acak satu kali (30 detik), bukan mengirim cookie/session ID login ke browser atau perangkat.
4. Tiket dipertukarkan pada host terpisah menjadi cookie opaque `__Host-vizbill_ont_proxy` (Secure, HttpOnly, SameSite=Strict, host-only). Grant hanya berlaku sampai lima menit dari pembukaan remote. Link handoff bukan URL untuk dibagikan.
5. Setiap permintaan membaca ulang sesi login server, status/izin pengguna, perusahaan/workspace, password fingerprint, lease, dan accounting segar. Logout, perubahan password/izin/perusahaan, penutupan/penggantian lease, atau expiry mencabut akses. Di bawah mutex NAS, target/source ACL NAT dan watchdog diperiksa lagi sebelum HTTP diteruskan. Tujuan selalu IP NAS tersimpan pada port 8088, tidak pernah parameter URL dari browser.
6. Request Cookie VIZBILL, CSRF, remember cookie, dan token proxy tidak diteruskan ke ONT. Cookie perangkat dipisahkan per grant, domain/path dinormalisasi ke host proxy, dan umur dibatasi ke umur grant. Pengalihan ke host lain ditolak; HTTP client tidak mengikuti redirect. Proxy tidak menerima URL target, CONNECT, WebSocket, atau service worker.
7. Fetch Metadata + Origin menolak permintaan cross-origin, termasuk cross-site GET yang bisa memicu aksi firmware lama. CSP membatasi form, skrip eksternal, dan koneksi ke origin proxy. Halaman ONT tetap membutuhkan login perangkatnya sendiri; VIZBILL tidak menyimpan atau menebak password ONT.

HTTP body/respons maksimum 8 MiB, koneksi tiga detik, keseluruhan dibatasi, dan tidak ada retry otomatis pada POST. Multipart/file upload (termasuk firmware) belum didukung: gunakan VPN admin untuk itu. Cookie yang hanya dibuat JavaScript dan belum pernah diterbitkan ONT tidak dikirim; beberapa firmware legacy mungkin memerlukan penyesuaian. Pengujian autentikasi VIZBILL bukan bukti bahwa seluruh menu setiap model ONT sudah kompatibel.

## Aktivasi pada satu VPS utama

- DNS A `remote.viruzs.net` → IP VPS utama. HTTPS harus valid; jangan menonaktifkan verifikasi sertifikat.
- Sediakan HTTP ACME challenge lalu terbitkan sertifikat untuk hostname ini menggunakan akun Certbot yang sudah ada. Gunakan vhost khusus dari `deploy/ont-proxy.nginx`, sesuaikan root/socket hanya bila memang berbeda. `nginx -t` harus lulus sebelum reload.
- Vhost tidak boleh memakai `try_files`/static alias aplikasi, tidak boleh melayani file `.php` selain front controller tetap, serta tidak boleh meneruskan upstream URL dari query. Host ini tidak melayani login admin biasa. Akses tanpa grant harus 401; host utama tetap meminta login.
- Access/error request logging pada vhost proxy sengaja dimatikan: tiket sekali pakai, URL perangkat, form login dan cookie tidak boleh masuk log. Bila menambah audit, log hanya ID pengguna/NAS, status, waktu; jangan body/query/header/token.
- Atur `ONT_REMOTE_PROXY_ENABLED=true`, `ONT_REMOTE_PROXY_ORIGIN=https://remote.viruzs.net`. Untuk NAS publik juga `ONT_REMOTE_PROXY_PUBLIC_SOURCE_IP=<IPv4 keluar VPS yang terlihat MikroTik>`; bila egress melalui NAT cloud, jangan pakai IP lokal VM. `RADIUS_ONT_REMOTE_ENABLED=true` tetap hanya pada satu node aktif.
- Wajib sesi server (file/database/Redis), `SESSION_DOMAIN` kosong/host-only, bukan parent `.viruzs.net`. Cookie-based session storage ditolak. Cache dan sesi harus terbaca worker PHP pada node aktif. Jangan menjalankan pengendali remote di standby.
- Deploy kode/aset, jalankan cache config/route ulang (domain route dibaca saat cache dibuat), reload FPM/Nginx sesuai prosedur. Tidak ada migration database baru untuk proxy.
- Tutup remote langsung yang lama lebih dahulu dan siapkan ulang supaya ACL sumber serta lease bertanda proxy dibuat. Jangan mengambil alih rule aktif tanpa reservasi. Browser komputer tidak perlu VPN lagi; VPS tetap harus dapat menjangkau NAT dan HTTP ONT.

## Verifikasi dan rollback

Periksa HTTPS, akses anonymous 401, broker tanpa login 302/401, serta host utama/Dania tetap normal. Uji satu ONT: login VIZBILL → Siapkan Remote → Buka Remote → login ONT. Konfirmasi aset, redirect, form biasa, Tutup Remote, expiry dan logout; jangan reboot atau mengubah konfigurasi pelanggan untuk pengujian. Aksi login ONT menunggu kredensial pengguna, tidak diuji dengan menebak password.

Rollback: tutup semua sesi, set proxy disabled dan rebuild config/routes. Domain proxy harus tetap menolak akses, bukan diarahkan ke login admin atau membuka upstream tanpa autentikasi. ACL `/32` yang sudah terpasang pada NAT sengaja tidak dihapus diam-diam; sebelum kembali ke link IP langsung, periksa rule dalam keadaan disabled dan ubah ACL secara sadar melalui Winbox. Jangan menghapus rule lain, conntrack global, VPN atau RADIUS.
