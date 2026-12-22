# ASR Agrinas KDMP: Daily Close Shift & Sales Reporting

Aplikasi web untuk pelaporan tutup shift harian KDMP dan pemantauan keuangannya oleh ASR Agrinas di Kabupaten Pati.
Laravel 13, Vue 3 (Inertia), MySQL/MariaDB.

## Memasang

Kebutuhan: PHP 8.3+ (ekstensi `pdo_mysql`, `mbstring`, `gd`, `zip`, `xml`, `fileinfo`), Composer, MySQL 8 atau MariaDB 10.6+. Node 22 hanya diperlukan bila tampilan diubah; hasil build sudah disertakan di `public/build`.

```bash
cp .env.example .env          # isi DB_DATABASE, DB_USERNAME, DB_PASSWORD
composer install
php artisan key:generate
php artisan migrate --seed    # tabel dan 21 kecamatan; tanpa data transaksi
php artisan asr:create-admin  # akun admin pertama
php artisan serve
```

Batas unggah PHP harus di atas batas aplikasi (5 MB). Di `php.ini`: `upload_max_filesize = 6M`, `post_max_size = 8M`. Bila tidak, aplikasi otomatis memakai batas PHP yang lebih kecil.

### Mencoba dengan data contoh (hanya komputer lokal)

```bash
php artisan migrate:fresh && php artisan db:seed --class=DemoSeeder
```

Akun: `admin@contoh.test`, `verifikator@contoh.test`, `manajer1@contoh.test` sampai `manajer8@contoh.test`; sandi `password123`. Semua nama berawalan CONTOH. Seeder menolak berjalan bila `APP_ENV` bukan `local` atau bila database sudah berisi KDMP. `migrate:fresh` menghapus seluruh isi database.

## Urutan pengaturan awal

1. **Shift**: jam, hari operasional, batas lapor.
2. **KDMP**: impor CSV `kode,nama,desa,kecamatan,mulai_lapor`.
3. **Pengguna**: satu akun Manajer per KDMP. Kata sandi sementara tampil sekali dan wajib diganti.
4. **Kebijakan setoran**: persentase, dasar perhitungan, kas yang ditahan, tenggat, toleransi, masa berlaku. Selama belum diisi, sistem tidak menetapkan kewajiban setor atau transfer.

## Di server produksi

- `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`; arahkan web server ke folder `public`.
- Cron, wajib agar pengingat dan pengecekan tenggat berjalan: `* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1`
- Cadangkan database **dan** `storage/app/private` (bukti transaksi).

## Aturan bisnis

| Hal | Perilaku |
|---|---|
| Omzet | Selalu bruto. Harus sama dengan tunai + QRIS + EDC + lainnya sebelum bisa dikirim. Draft boleh belum cocok. |
| Settlement | Bruto, biaya, dan bersih dicatat terpisah. Pembanding bruto dengan bruto; biaya bukan selisih. |
| Setoran dan transfer | Kewajiban = dasar x persentase - kas ditahan, dari kebijakan yang berlaku pada tanggal operasional. Kebijakan khusus KDMP mengalahkan kebijakan umum. |
| Belum jatuh tempo | Kekurangan sebelum tenggat berstatus "Belum jatuh tempo", lalu menjadi "Selisih" setelah lewat. |
| Selisih | Laporan dengan selisih hanya bisa dikirim bila catatan selisih diisi. |
| Bukti | Close shift POS selalu wajib. Lainnya wajib bila transaksinya ada. Bukti settlement boleh menyusul, tetapi wajib sebelum disetujui. |
| Persetujuan | Ditolak sistem bila bukti kurang atau masih ada yang belum jatuh tempo. Selisih yang sudah dijelaskan boleh disetujui dengan catatan ASR. |
| Setelah dikirim | Manajer hanya bisa menambah setoran, transfer, settlement, dan bukti. |
| Setelah terverifikasi | Terkunci. Manajer mengajukan koreksi; bila disetujui, laporan dibuka lagi dan diverifikasi ulang. Isi lama tersimpan di `close_shift_corrections.snapshot`. |
| Total dashboard | Tanpa filter status, menghitung laporan menunggu verifikasi dan terverifikasi. |
| Sudah close shift | KDMP yang semua shift wajibnya (yang sudah selesai) telah dilaporkan. |

## Peran

| Peran | Akses |
|---|---|
| Manajer KDMP | Hanya data KDMP miliknya |
| Verifikator ASR | Dashboard, semua laporan yang sudah dikirim, verifikasi, koreksi, rekap |
| Admin ASR | Semua akses verifikator, ditambah pengaturan dan jejak audit |

## Peta kode

- `app/Services/ReconciliationService.php`: perhitungan selisih dan status tenggat
- `app/Services/CloseShiftService.php`, `VerificationService.php`: perubahan status, dalam transaksi database
- `app/Services/DocumentChecklist.php`: bukti yang wajib
- `app/Policies/DailyCloseShiftPolicy.php`, `app/Support/ReportFilter.php`: pembatasan per KDMP
- `app/Services/ReportBuilder.php`: sepuluh rekap
- `resources/js/Pages`: tampilan

Pengujian: `php artisan test`.
