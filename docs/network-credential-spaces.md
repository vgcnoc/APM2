# Spasi pada kredensial jaringan

## Perilaku aplikasi

- Username PPPoE/member/hotspot mempertahankan spasi di tengah. Spasi awal/akhir dirapikan pada input HTTP dan impor.
- Password PPPoE/member/hotspot disimpan persis, termasuk spasi awal/akhir. Jangan gunakan `.trim()` atau `.trim` pada kolom password.
- Alias password impor didefinisikan di `App\Support\NetworkCredentials::PASSWORD_FIELDS`; semua alias itu dikecualikan dari middleware `TrimStrings`.
- Password yang dulu sudah terpotong/dirapikan tidak dapat dipulihkan otomatis. Masukkan ulang dari sumber aslinya bila diperlukan.
- Username dengan satu spasi, dua spasi, atau tanpa spasi adalah akun berbeda. Tidak ada penggabungan/rename otomatis.

## FreeRADIUS (perubahan server terpisah)

Kode aplikasi saja belum cukup: policy bawaan `filter_username` menolak semua spasi pada `User-Name`. Modul `scripts/freeradius-spaced-usernames.mjs` menyiapkan patch terbatas untuk policy tersebut, bukan menjalankan deployment.

Patch mengizinkan spasi ASCII di tengah; karakter kontrol dan spasi awal/akhir tetap ditolak pada request RADIUS mentah. Password, autentikasi SQL, batas sesi, pemeriksaan realm, dan pengecualian legacy `@VIR<angka>` tidak diubah. Tidak ada `Auth-Type := Accept`.

Saat menerapkan di server:

1. Cadangkan policy aktif dan verifikasi host tujuan. Terapkan patch hanya pada format yang dikenali; format tak terduga harus gagal tanpa perubahan.
2. Jalankan `freeradius -XC` sebelum reload/restart FreeRADIUS. Jika validasi gagal, pulihkan policy semula.
3. Uji PAP dan CHAP dengan akun uji ber-spasi dan password ber-spasi, lalu password salah, username tidak terdaftar, spasi tepi, karakter kontrol, serta akun lama. Jangan mencetak password atau shared secret ke log.
4. Pastikan satu/dua/tanpa spasi tidak mengautentikasi sebagai akun lain. Uji batas sesi dan akun terblokir seperti sebelumnya.
5. Hapus fixture uji dan pulihkan policy bila hasil tidak sesuai. Tidak perlu restart seluruh VPS atau mengubah akun pelanggan.

Pengujian lokal atas patch tidak membuktikan autentikasi router produksi; uji end-to-end harus dilakukan saat deployment server.
