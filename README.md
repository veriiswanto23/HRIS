# HRIS Internal — Tahap 1–5 (Siap Go-Live & Docker Ready)

Aplikasi HRIS internal perusahaan (bukan SaaS / multi-tenant) dengan struktur:
`Perusahaan → Kantor → Wilayah → Site → Karyawan`.

Cakupan lengkap (Tahap 1–5):
- **Tahap 1 — Fondasi**: autentikasi, RBAC 5 role (`super_admin`, `hr`, `finance`, `supervisor`, `karyawan`), master Kantor/Wilayah/Site/Departemen/Jabatan, data karyawan dengan enkripsi & masking data sensitif, riwayat penempatan & mutasi, riwayat kontrak, dashboard ringkas, dan audit log *append-only*.
- **Tahap 2 — Absensi & Shift**: master shift (termasuk shift malam lintas hari), roster mingguan (+ salin minggu lalu), tukar shift ber-approval, absensi selfie privat + GPS geofencing, deteksi fake GPS, mode offline PWA/IndexedDB idempotent, koreksi absensi tanpa menimpa data asli, monitoring real-time, rekap `.xlsx`, dan notifikasi in-app.
- **Tahap 3 — Cuti, Izin, Sakit & Lembur**: hari libur nasional/cuti bersama, saldo cuti penuh 12 hari setelah 12 bulan kerja, carry-over tanpa batas hangus 30 Juni, surat dokter mulai hari ke-2, batas H-3 / retroaktif sakit & izin maks. H+3, approval 2 lapis (Supervisor → HR), kalender tim tanpa alasan sakit, lembur wajib sebelum kejadian (PP 35/2021, maks. 4 jam/hari & 18 jam/minggu, pilihan `uang` atau `ganti_libur`/TOIL), dan kunci periode lembur.
- **Tahap 4 — Payroll, Pajak & Bank**: mesin hitung murni integer Rupiah (`PayrollCalculator` dengan BCMath, pembulatan `HALF_UP`, tanpa `float`), seluruh tarif/batas upah/PTKP/TER disimpan pada tabel parameter bertanggal, prorata gaji & tunjangan daerah per site, lembur PP 35/2021, THR prorata, kasbon/pinjaman & pemotongan otomatis saat dikunci, BPJS (dasar `Gaji Pokok + Tunjangan Tetap`), PPh 21 TER PP 58/2023 + rekalkulasi tahunan Pasal 17 UU HPP (Desember/resign), alur `draft → dihitung → ditinjau → disetujui → terkunci`, transaksi penyesuaian untuk koreksi periode terkunci, slip gaji PDF anti-IDOR, serta file transfer bank CSV Universal / BCA KlikBisnis Payroll dengan checksum.
- **Tahap 5 — ESS, Laporan, Impor & Keamanan**: layanan mandiri koreksi data pribadi (dengan approval HR), pengumuman resmi & dokumen perusahaan privat, laporan & ekspor Excel/PDF (headcount per site, biaya payroll per site, BPJS & PPh 21, kontrak akan habis 60 hari, BPJS belum aktif lengkap, turnover wilayah), impor Excel karyawan dengan validasi per baris & proteksi timpa data, autentikasi 2FA TOTP (RFC 6238) untuk Admin/HR/Finance, serta script backup & restore PostgreSQL teruji.

> Panduan pengguna per peran dan rencana go-live *parallel payroll* tersedia di [`docs/PANDUAN_DAN_GOLIVE.md`](docs/PANDUAN_DAN_GOLIVE.md).

---

## Menjalankan dengan Docker (Disarankan)

Pastikan **Docker** dan **Docker Compose** sudah terpasang di komputer Anda.

```bash
# 1. Masuk ke folder project
cd hris-internal

# 2. Build dan jalankan seluruh service (PostgreSQL 16 + PHP-FPM + Nginx + Scheduler)
docker compose up -d --build
```

Tunggu beberapa detik hingga migrasi dan seeder selesai, lalu buka:
- **http://localhost:8080**

Perintah Docker berguna lainnya:
```bash
# Lihat log aplikasi
docker compose logs -f app

# Jalankan seluruh automated test di dalam container
docker compose exec app php artisan test

# Backup PostgreSQL terkompresi (tersimpan di ./docker/backups)
./docker/backup.sh

# Uji restore ke database terpisah (aman, tidak menimpa database utama)
./docker/restore.sh ./docker/backups/<nama_file>.dump hris_restore_test

# Hentikan semua service
docker compose down

# Hentikan & reset database dari nol
docker compose down -v
```

> Untuk **produksi**, set `APP_ENV=production`, `APP_DEBUG=false`, `RUN_SEEDERS=false`, `SEED_REGULATORY_PARAMS=true`, `DB_PASSWORD`, dan isi `APP_KEY` yang kuat pada file `.env` / environment Compose. Aktifkan HTTPS dan **2FA TOTP** (`/keamanan/2fa`) untuk seluruh akun `super_admin`, `hr`, dan `finance`.

---

## Menjalankan Lokal Tanpa Docker

Prasyarat: PHP 8.3+ (`pdo_pgsql`, `pgsql`, `gd`, `zip`, `intl`, `bcmath`, `mbstring`), Composer, Node.js 20+, PostgreSQL 16+.

```bash
cp .env.example .env
composer install
php artisan key:generate
npm install
npm run build
php artisan migrate --seed
php artisan db:seed --class=Stage2Seeder
php artisan db:seed --class=Stage3Seeder
php artisan db:seed --class=Stage4And5Seeder
php artisan serve --port=8000
```

Menjalankan automated test:
```bash
php artisan test
```

---

## Akun Contoh Development (`[CONTOH]`)

Password awal seluruh akun contoh: `Password123!`

| Role | Email | Cakupan |
| :--- | :--- | :--- |
| Super Admin | `admin@contoh.internal` | Semua data, payroll, transfer bank, user, audit log, 2FA |
| HR | `hr@contoh.internal` | Organisasi, karyawan, cuti/lembur, payroll, impor Excel, pengumuman, 2FA |
| Finance | `finance@contoh.internal` | Payroll, parameter tarif, transfer bank CSV, laporan, 2FA (data KTP/NPWP tersamar di detail karyawan) |
| Supervisor (Wilayah) | `spv.jabodetabek@contoh.internal` | Hanya Wilayah Jabodetabek & Banten (menu payroll diblokir) |
| Supervisor (Site) | `spv.perak@contoh.internal` | Hanya Site Pelabuhan Perak (menu payroll diblokir) |
| Karyawan | `karyawan@contoh.internal` | Profil sendiri, absensi, cuti, lembur, slip gaji sendiri, koreksi profil |
