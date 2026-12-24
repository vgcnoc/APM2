# SNMPv3 untuk Monitor Koneksi Mitra (MRTG NOC)

Implementasi bersifat opt-in per router. Router lama tetap `noc_protocol=api`. Memilih SNMP di aplikasi **tidak mengaktifkan atau mengubah konfigurasi MikroTik**. Fitur API lain (billing, remote, pelanggan online, dan warm cache) tetap dapat melakukan login API; perubahan ini menghilangkan polling API dari halaman NOC dan indeks port NOC untuk router yang dipilih saja.

## Persiapan deployment

1. Backup kode/database dan pastikan tidak ada pembaruan operator lain yang sedang berjalan.
2. Pasang ekstensi PHP SNMP pada PHP CLI yang menjalankan scheduler. Gunakan Net-SNMP dengan dukungan algoritma yang dipilih. Verifikasi `php --ri snmp`; SHA256 tidak tersedia pada semua kombinasi versi library.
3. Jalankan migrasi `2026_12_23_130000_add_noc_snmp_settings_to_routers_table.php`, build frontend, dan perbarui cache Laravel sesuai prosedur deployment aplikasi.
4. Pastikan scheduler Laravel aktif sebagai pengguna aplikasi dan menggunakan cache bersama antarproses (file/Redis/database; bukan `array`). Jadwal baru `noc:poll-snmp` setiap 10 detik membuat `schedule:run` tetap bekerja sepanjang menit; jangan tambahkan cron kedua untuk command yang sama. Untuk scheduler lama yang masih berjalan saat deploy, lakukan `php artisan schedule:interrupt` setelah kode baru siap.
5. Jangan aktifkan scheduler standby/read-only atau mengubah peran database untuk menguji fitur ini.

## Konfigurasi satu router percobaan

- Gunakan VPN yang sudah ada. SNMP mengikuti alamat `nas.apiHost()` (IP VPN diutamakan, kemudian IP NAS publik).
- Aktifkan SNMPv3 `authPriv`, AES, `read-access=yes`, `write-access=no` di MikroTik. Batasi community dan firewall UDP 161 ke alamat sumber kolektor VPS; jangan membuka SNMP ke seluruh internet. Alamat sumber yang benar harus mengikuti routing aktual, bukan sekadar IP tujuan router.
- Pada RouterOS v6 dan v7.0–v7.24 gunakan SHA/SHA1 dengan AES. SHA256 baru tersedia mulai RouterOS v7.25, dan library kolektor juga harus mendukungnya. Cocokkan nama pengguna dan kedua password; ini berbeda dari akun API dan secret RADIUS.
- Buka **Data Router → Edit → Monitoring NOC → SNMPv3**. Isi port, nama user, algoritma autentikasi, dua password, dan **nama persis interface uplink**. Jangan menjumlahkan interface bridge, VLAN, dan port anggotanya untuk trafik total yang sama.
- Password tersimpan dengan enkripsi Laravel dan tidak dikirim pada daftar router atau form edit. Kolom password kosong saat edit berarti mempertahankan nilai lama. Penggantian kredensial/host/interface menghasilkan namespace cache baru.
- Tunggu dua sampel valid. Poll manual satu kali melalui `php artisan noc:poll-snmp` hanya memberi baseline; sampel berikutnya setelah interval diperlukan agar Mbps dapat dihitung.

## SNMP dalam script MikroTik

- Setelah pengaturan SNMP disimpan, tombol **Script** di Data Router memuat kredensial melalui endpoint berizin edit, dengan respons `private, no-store`. Di halaman NAS, pilih router/tombol Script atau **Muat Script + SNMPv3**. Kredensial tidak dimuat otomatis saat halaman NAS dibuka, tidak disimpan pada localStorage, dan dibersihkan saat ganti router/tutup modal.
- Script normal dan Force menyertakan community SNMPv3 `security=private`, AES, read-only. Mode **Failover VPN saja** dan **Watchdog Backup Secret** tidak mengubah SNMP. Tidak ada konfigurasi yang dieksekusi lewat API oleh tombol generator; tetap paste manual via Winbox lokal/MAC.
- Script SNMP normal/Force memakai perintah langsung dalam blok `{ ... }`, bukan fragmen teks berpetik yang digabungkan melalui installer `:parse`. Paste **seluruh** script baru via Winbox lokal/MAC agar variabel lokal tetap dalam satu blok. Hentikan pada error pertama; jangan melanjutkan sisa baris secara manual. Ini bukan transaksi/rollback: perubahan yang sudah berhasil sebelum kegagalan runtime tetap perlu pemeriksaan operator.
- Jika paste terminal lambat, gunakan **Unduh Script .rsc** pada Data Router atau NAS. Unggah file ke Winbox → Files, lalu jalankan perintah `/import file-name=...` yang ditampilkan. File mengandung kredensial; simpan secara pribadi dan hapus dari router setelah selesai. Nama file tidak memakai `.auto.rsc`, sehingga unggahan tidak menjalankan konfigurasi otomatis. Normal/Force memakai isi yang sama dengan preview masing-masing.
- Force menjalankan pemeriksaan SNMP/ONT sekali, dalam satu blok bersama konfigurasi. Force dengan IP publik tidak menghapus VPN, route VPN, atau scheduler VPN yang sudah ada. VPN/RADIUS tetap dapat terputus sementara bila menjalankan pemasangan ulang mode VPN; gunakan koneksi lokal/MAC.
- Rule `Vizbill ONT` duplikat atau berbeda dari standar menghasilkan peringatan pada script Normal/Force dan **hanya persiapan ONT yang dilewati**. Rule lama beserta tujuan/statusnya tetap utuh; hasil akhir menyatakan remote ONT belum siap. Periksa dan rapikan NAT secara terpisah. Script **NAT Remote ONT Saja** tetap berhenti pada konflik, agar tidak memberi kesan remote siap.
- Pemeriksaan versi memakai regex dengan dolar akhir yang di-escape untuk RouterOS (`\$`). Pada ROS 7.20.x gunakan SHA/SHA1; SHA256 tetap dibatasi oleh pemeriksaan versi 7.25+, tanpa penurunan algoritma diam-diam.
- Script memeriksa nama interface, versi SHA256, kepemilikan community, serta nama address-list sebelum mengubah konfigurasi (termasuk sebelum penghapusan Force). Community milik konfigurasi lain tidak ditimpa. Entri SNMP VIZBILL diperbarui di tempat; community lain tidak dihapus.
- Generator membutuhkan RouterOS 6.46+ atau v7, karena penanda comment/disabled community baru tersedia pada ROS 6.46. Untuk ROS 6 yang lebih tua, upgrade atau konfigurasi SNMP manual; mode API tanpa SNMP tidak berubah.
- Agent RouterOS memakai UDP 161. Generator menolak port khusus; NAT port khusus perlu konfigurasi manual. Firewall IPv4 mengizinkan UDP 161 **hanya** dari daftar kolektor; IPv6 SNMP diblokir karena kolektor generator saat ini IPv4 saja. Pembatasan ini juga berlaku bagi community lain: daftarkan semua kolektor tepercaya lebih dahulu bila sudah memakai monitoring lain.
- Atur `NOC_SNMP_COLLECTOR_IPS=10.9.0.1,192.0.2.10,192.0.2.20` di VPS dengan **alamat sumber aktual** dari seluruh kolektor utama/cadangan, bukan subnet/hostname. Daftar eksplisit mengganti hasil deteksi konfigurasi. Tanpa override, generator mengambil alamat IPv4 dari server RADIUS, gateway VPN, serta endpoint VPN utama/cadangan. Periksa hasilnya terhadap routing/SNAT aktual sebelum paste, lalu perbarui cache konfigurasi Laravel. Tidak ada `0.0.0.0/0` atau hostname yang diizinkan.
- Firewall dipasang sebelum agent diaktifkan. Script berisi password SNMP/API/VPN; jangan dibagikan atau ditempel pada tiket publik. Memilih SHA256 pada versi lama menghentikan script; algoritma tidak diturunkan otomatis karena harus tetap cocok dengan collector.

## Perilaku pemantauan

- Hanya operasi SNMP GET/WALK; tidak ada SET. Worker dibatasi timeout 10 detik, timeout per permintaan 0,5 detik tanpa retry, dan kelompok maksimal delapan router paralel. Daftar port dibatasi 64 entri ditambah uplink terpilih; bukan inventaris seluruh interface dinamis pada router besar.
- Trafik memakai selisih IF-MIB Counter64 dan waktu antarsampel. Sampel pertama, counter menurun, uptime menurun, perubahan ifIndex/discontinuity, interface tidak running/disabled, dan jeda sampel terlalu lama tidak menghasilkan nilai Mbps palsu. Tidak ada fallback Counter32 atau nilai nol buatan.
- CPU menggunakan HOST-RESOURCES processor load; RAM memakai storage bertipe RAM. OID opsional yang tidak tersedia ditampilkan sebagai tidak tersedia, bukan nol. Uptime berasal dari sysUpTime SNMP (uptime agent).
- NOC/indeks port hanya membaca cache, termasuk tombol refresh. Cache melewati 40 detik dianggap tidak tersedia; tidak otomatis dialihkan ke API. Grafik NAS juga direkam oleh collector tanpa menunggu browser terbuka.
- SNMP tidak merespons bukan bukti internet mati. NOC menampilkan status belum terverifikasi/peringatan, atau RADIUS masih aktif bila accounting segar tersedia. Kegagalan SNMP **tidak ditulis sebagai insiden router offline/API putus**. Riwayat downtime lama tidak dihapus; perpindahan protokol perlu dicatat operator.
- Sesi router SNMP memakai estimasi accounting RADIUS segar. Total sesi ditampilkan, tetapi rincian PPPoE/Hotspot ditandai tidak tersedia karena sumber ini tidak mengklasifikasikan jenis sesi secara pasti.
- CPU/RAM yang tidak didukung dan cache kosong tidak memakai kembali angka API lama. Status API pada router SNMP adalah `not_polled`, bukan klaim bahwa API mati.

## Uji dan rollback

Uji satu router terlebih dahulu: bandingkan interface, arah Rx/Tx, CPU/RAM, counter, dan interval grafik terhadap Winbox; pastikan port scan dan refresh NOC tidak menambah login API. Uji reboot/counter reset hanya dengan koordinasi teknisi. Tidak perlu memutus VPN/RADIUS untuk pengujian awal.

Untuk kembali, ubah sumber Monitoring NOC menjadi API. Kredensial API/RADIUS dan layanan pelanggan tidak diubah oleh pengaturan SNMP. Jangan menghapus credential/community yang masih dipakai kolektor lain.

Dokumentasi protokol: [MikroTik SNMP](https://manual.mikrotik.com/docs/diagnostics-monitoring-and-troubleshooting/snmp/), [SHA-2 mulai RouterOS 7.25](https://forum.mikrotik.com/t/7-25-stable-is-released/273987), [PHP SNMP](https://www.php.net/manual/en/class.snmp.php).
