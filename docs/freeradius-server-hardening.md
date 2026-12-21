# FreeRADIUS Server Hardening & Accounting Sync (VPS)

Dokumentasi dan skrip konfigurasi OS server VPS untuk menjaga keamanan port RADIUS (`UDP 1812/1813`) sekaligus mendukung router **VPN (`vizvpn0 10.9.0.0/24`)** maupun router **IP Publik statis** (seperti mitra non-VPN) tanpa `radius timeout` dan tanpa sesi online palsu-offline akibat `Accounting-On`.

## 1. Auto-Whitelist Firewall NAS (`VIZBILL_RADIUS_VPN`)

Skrip [vizbill-radius-firewall.sh](../scripts/vizbill-radius-firewall.sh) membangun chain iptables `VIZBILL_RADIUS_VPN` secara atomik (`iptables-restore --noflush`):
- Mengizinkan `lo` (`127.0.0.1`)
- Mengizinkan interface VPN `vizvpn0` (`10.9.0.0/24`)
- Otomatis membaca seluruh IPv4 non-VPN yang terdaftar resmi pada tabel SQL `nas` dan mengizinkannya (`-s <ip>/32 -j RETURN`)
- Men-`DROP` seluruh trafik UDP `1812,1813` dari IP publik asing lainnya

### Instalasi di VPS
```bash
sudo cp scripts/vizbill-radius-firewall.sh /usr/local/sbin/vizbill-radius-firewall
sudo chmod 755 /usr/local/sbin/vizbill-radius-firewall
```

Pastikan drop-in systemd `/etc/systemd/system/freeradius.service.d/vizbill-radius-firewall.conf` memuat:
```ini
[Unit]
Requires=vizbill-radius-firewall.service
After=vizbill-radius-firewall.service mysql.service mariadb.service

[Service]
ExecStartPre=+/usr/local/sbin/vizbill-radius-firewall
```

Terapkan:
```bash
sudo systemctl daemon-reload
sudo systemctl restart freeradius
sudo iptables -L VIZBILL_RADIUS_VPN -n -v --line-numbers
```

Setiap kali router ditambah/diubah/dihapus di Vizbill (`NasConfigurationService::apply()`), restart FreeRADIUS akan otomatis menyinkronkan ulang daftar whitelist IP NAS di firewall.

## 2. Patch Accounting FreeRADIUS (`queries.conf`)

Skrip [patch-freeradius-accounting-queries.php](../scripts/patch-freeradius-accounting-queries.php) mencegah dua kasus klasik MikroTik + FreeRADIUS:
1. **`Accounting-On` menutup sesi baru pada detik yang sama (`NAS-Reboot`)** — mengubah kondisi `acctstarttime <= event_timestamp` menjadi `acctstarttime < FROM_UNIXTIME(event_timestamp_epoch - 5)`.
2. **Sesi aktif tetap berstatus `Offline` walau mengirim `Interim-Update`** — mengosongkan kembali `acctstoptime = NULL` dan `acctterminatecause = ''` pada query `interim-update`.

### Penerapan di VPS
```bash
sudo php scripts/patch-freeradius-accounting-queries.php
sudo freeradius -C -l stdout
sudo systemctl restart freeradius
```
