# Domain khusus perusahaan mitra

Domain tambahan memakai instalasi, versi aplikasi, dan database VIZBILL yang sama.
Ini bukan replika database atau server cadangan. Domain utama dan webhook gateway
tetap menggunakan `APP_URL`; jangan mengganti `APP_URL` dengan domain mitra.

## Pengaturan operator

1. Arahkan DNS A domain mitra ke IP aplikasi. Jika ada AAAA, pastikan IPv6 juga benar.
2. Tambahkan virtual host Nginx **terpisah**, document root sama dengan aplikasi,
   dan sertifikat HTTPS yang mencakup domain mitra. Uji `nginx -t` sebelum reload.
3. Daftarkan hostname persis ke **code** perusahaan yang sudah ada:

   ```dotenv
   COMPANY_DOMAINS='{"dania.viruzs.net":"KHD"}'
   SESSION_DOMAIN=null
   SESSION_SECURE_COOKIE=true
   ```

4. Jalankan `php artisan config:cache` sebagai pemilik cache aplikasi. Tidak perlu
   migrasi database, instalasi aplikasi kedua, atau restart VPN/RADIUS.
5. Verifikasi HTTPS, halaman login dan identitas mitra, login akun mitra, penolakan
   akun perusahaan lain, serta domain utama yang tetap berfungsi.

## Perilaku

- Pemetaan hanya dari konfigurasi operator, bukan parameter URL/form.
- Perusahaan harus aktif, bukan holding, dan tidak dihapus. Pemetaan yang tidak
  valid ditolak, bukan dialihkan diam-diam ke holding.
- Domain terdaftar menetapkan konteks company sebelum sesi, autentikasi dan model
  binding. Akun login wajib milik company domain tersebut; sesi lintas company dan
  pergantian company ditolak. Holding tetap mengelola mitra dari domain utama.
- Sesi dan remember-cookie menggunakan cookie **host-only**, bukan `.viruzs.net`.
  Login di satu hostname tidak otomatis login di hostname lain. Konfigurasi cookie
  parent-domain ditolak pada domain mitra.
- Nama dan logo login mengikuti data perusahaan. Jika mitra belum memiliki logo,
  gunakan fallback teks aplikasi, bukan logo holding. Kontak kosong tidak diisi
  dengan kontak holding pada shared branding.
- Pencarian tagihan publik, invoice pembayaran publik, referral pendaftaran dan
  pilihan company pembelian voucher juga dibatasi pada company domain.
- Domain ini tidak membuat direktori `public/storage` menjadi penyimpanan privat.
  Dokumen sensitif tetap harus dilayani melalui endpoint berizin, bukan URL publik.
- Ini menambah konteks host ke kontrol tenant/RBAC yang sudah ada, bukan audit
  menyeluruh seluruh endpoint multi-company.

## Pemulihan

Simpan backup private `.env`, konfigurasi cache dan virtual host sebelum penerapan.
Untuk menonaktifkan, nonaktifkan virtual host Dania terlebih dahulu (atau kembalikan
503) sebelum menghapus pemetaannya dan membangun ulang config cache. Jangan biarkan
hostname mitra mengarah ke aplikasi setelah pemetaan dihapus: host yang tidak
terdaftar mengikuti perilaku domain utama.

Uji otomatis: `tests/Feature/CompanyDomainTest.php` memakai SQLite terisolasi,
tanpa menghubungi MikroTik, payment gateway, atau database produksi.

```sh
php vendor/phpunit/phpunit/phpunit --no-configuration --bootstrap tests/isolated-bootstrap.php --do-not-cache-result tests/Feature/CompanyDomainTest.php
```
