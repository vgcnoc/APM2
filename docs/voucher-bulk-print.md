# Cetak voucher lintas halaman

Di **Data Voucher**, pilih kanal/status/pemilik/area atau lakukan pencarian, lalu
klik **Cetak Semua Hasil Filter (jumlah)**. Studio cetak memuat seluruh hasil
filter yang sudah diterapkan, bukan hanya halaman tabel aktif. Browser membagi
kertas otomatis; pengguna cukup melakukan satu proses cetak di Studio.

**Cetak Halaman Ini** dan **Cetak (jumlah pilihan)** tetap memakai voucher yang
terlihat atau dicentang. Tombol cetak semua tidak memakai pilihan checkbox.

Endpoint `GET /vouchers/print?scope=filtered` memakai filter daftar yang sama:
`category`, `search`, `status`, `profile_id`, `reseller_id`, `area_id`, `start_date`,
dan `end_date`. Pagination, ID pilihan, dan override perusahaan bukan bagian dari
filter cetak semua. Perubahan kolom pencarian yang belum diterapkan tidak ikut
tercetak. `ids` dan `customer_ids` tidak boleh digabung dengan `scope=filtered`.

Data tetap mengikuti company scope, kepemilikan reseller, dan hak cetak yang
sudah berlaku. Mode ini hanya untuk daftar voucher berbayar; cetak voucher gratis
dan kartu pelanggan melalui pilihan ID tetap tidak berubah. Cetak tidak membuat
voucher baru, mengubah status, membuat tagihan, atau menjalankan perintah router.

Batas satu proses adalah 5.000 voucher. Jika hasil lebih banyak, persempit filter;
server menolak secara eksplisit, tidak memotong hasil cetak diam-diam.

Pengujian terisolasi:

```sh
php vendor/phpunit/phpunit/phpunit --no-configuration --bootstrap tests/isolated-bootstrap.php --do-not-cache-result tests/Feature/VoucherBulkPrintTest.php
node --test tests/js/voucher-print.test.mjs
```
