# Pemutusan sesi MikroTik

`Radius disconnect with no ip provided` muncul saat Hotspot menerima Disconnect-Request tanpa IP perangkat pelanggan. IP ini berbeda dari alamat publik/VPN NAS.

Pengiriman CoA VIZBILL mensyaratkan username dan `Framed-IP-Address` IPv4 valid. Tujuan harus merupakan alamat NAS yang terdaftar. Paket yang gagal tidak diulang dengan menghilangkan IP. Parameter lama `allowFallbackWithoutIp` tetap diterima untuk kompatibilitas pemanggil, tetapi tidak mengaktifkan kembali fallback tersebut.

`disconnect()` hanya memproses sesi accounting aktif dan segar dalam lingkup mitra yang berlaku. Tanpa sesi, tidak ada broadcast username ke seluruh NAS. Pemutusan satu perangkat tanpa accounting membutuhkan IP perangkat dan NAS tujuan yang eksplisit. ID accounting tidak boleh memilih username lain.

Pemutusan paksa tetap mengutamakan API MikroTik: cookie, sesi aktif, host, dan pemeriksaan ulang. Pencarian roaming melalui API tetap tersedia di NAS mitra terkait. CoA hanya dikirim untuk sesi accounting yang diketahui; fallback CoA tanpa IP dihapus. Accounting ditutup hanya untuk baris dengan Disconnect-ACK atau kombinasi username, IP perangkat, dan NAS yang berhasil diputus lewat API. Audit batas sesi juga tidak mengklaim sukses saat pengiriman gagal.

Saat memeriksa spam log, periksa `/system logging print detail`. Aturan Hotspot yang sama dapat tercatat berulang pada disk dan memory. Pertahankan satu aturan per tujuan yang diperlukan, cadangkan konfigurasinya, dan nonaktifkan duplikat yang benar-benar identik. Jangan menonaktifkan RADIUS incoming atau menghapus histori log untuk menyembunyikan kesalahan.

Regresi utama: `tests/Feature/RadiusDisconnectSafetyTest.php`, `BillingKnownSessionDisconnectTest.php`, dan `PerformanceOptimizationRegressionTest.php`. Uji memakai SQLite in-memory dan proses CoA palsu; tidak memutus pelanggan produksi.
