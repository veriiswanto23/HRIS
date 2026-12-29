# Panduan Pengguna & Rencana Go-Live HRIS Internal

Dokumen ini berisi panduan singkat penggunaan aplikasi **HRIS Internal (Tahap 1–5)** untuk setiap peran pengguna, prosedur backup/restore, serta rencana **go-live** menggunakan *parallel payroll*.

---

## 1. Panduan Pengguna per Peran

### A. Karyawan
1. **Login & Ganti Password**: Login menggunakan email perusahaan. Pada login pertama, sistem mewajibkan penggantian password.
2. **Absensi Mandiri (`/absensi`)**:
   - Izinkan akses lokasi (GPS) dan kamera pada peramban ponsel.
   - Tekan **Absen Masuk / Pulang** dengan swafoto. Jika koneksi terputus, data disimpan sementara di antrean offline dan dapat disinkronkan saat online kembali.
   - Absensi di luar radius site tetap tersimpan namun ditandai `di_luar_radius` dan masuk antrean tinjauan Supervisor/HR.
3. **Jadwal, Koreksi & Tukar Shift (`/absensi/jadwal`, `/absensi/koreksi`, `/absensi/tukar-shift`)**:
   - Pantau jadwal mingguan, ajukan koreksi absensi bila lupa check-in/out (wajib melampirkan alasan/bukti), atau ajukan tukar shift dengan rekan satu site.
4. **Cuti, Izin, Sakit & Lembur (`/cuti`, `/lembur`)**:
   - Cuti tahunan diajukan minimal **H-3** (tidak dapat retroaktif). Izin sakit/darurat dapat retroaktif maksimal **H+3**; sakit lebih dari 1 hari wajib melampirkan surat dokter.
   - Pengajuan lembur **wajib dibuat sebelum jam mulai**, maksimal **4 jam/hari** dan **18 jam/minggu** (PP 35/2021), dengan pilihan kompensasi `uang` atau `ganti_libur` (TOIL).
5. **Slip Gaji Saya (`/slip-gaji`)**:
   - Slip gaji digital PDF hanya muncul setelah HR/Finance mengunci periode payroll. Karyawan hanya dapat mengunduh slip miliknya sendiri.
6. **Koreksi Data Pribadi (`/koreksi-profil`) & Pengumuman (`/pengumuman`)**:
   - Ajukan perubahan nomor HP atau alamat (berlaku setelah disetujui HR).
   - Baca pengumuman resmi dan unduh dokumen SOP/peraturan perusahaan.

### B. Supervisor (Per Wilayah / Site)
1. **Cakupan Data**: Supervisor hanya dapat melihat karyawan, absensi, cuti, lembur, dan laporan headcount di wilayah/site tanggung jawabnya. **Menu Payroll disembunyikan dan diblokir di sisi server (403).**
2. **Monitoring Kehadiran (`/absensi/monitoring`)**: Tinjau absensi `di_luar_radius` beserta foto selfie dan koordinat GPS.
3. **Persetujuan Tingkat 1 (`/cuti`, `/lembur`, `/absensi/koreksi`, `/absensi/tukar-shift`)**:
   - Berikan keputusan setuju/tolak beserta catatan. Persetujuan cuti/lembur berjenjang dari **Supervisor → HR**.
4. **Jadwal/Roster & Rekap (`/absensi/jadwal`, `/absensi/rekap`)**: Susun roster atau salin jadwal minggu lalu, serta unduh rekap kehadiran Excel untuk tim Anda.

### C. HR (Human Resources)
1. **Master Organisasi & Karyawan**: Kelola Kantor, Wilayah, Site (termasuk titik GPS & radius absensi), Departemen, Jabatan, dan Data Karyawan beserta riwayat kontrak & mutasi penempatan.
2. **Data Sensitif**: Hanya `super_admin` dan `hr` yang dapat melihat nilai mentah `NIK KTP`, `NPWP`, nomor BPJS, dan nomor rekening pada detail karyawan.
3. **Impor Excel Karyawan (`/impor`)**: Unduh template resmi, unggah file `.xlsx`/`.csv`, dan tinjau laporan baris gagal. Data eksisting tidak ditimpa tanpa konfirmasi eksplisit.
4. **Persetujuan Tingkat 2 & Koreksi Profil**: Finalisasi cuti, lembur, kunci periode lembur, dan setujui/tolak pengajuan koreksi data pribadi karyawan.
5. **Pengumuman & Dokumen (`/pengumuman`)**: Publikasikan pengumuman (dapat disematkan) dan unggah dokumen perusahaan ke penyimpanan privat.
6. **Keamanan 2FA (`/keamanan/2fa`)**: Wajib aktifkan autentikasi dua faktor (TOTP) sebelum go-live produksi.

### D. Finance & Super Admin
1. **Parameter Bertanggal (`/payroll` → Tab Parameter & PTKP)**: Pastikan nilai batas upah BPJS Kesehatan, BPJS JP, tarif JKK, pembagi prorata (`25`), pembagi lembur (`173`), denda terlambat (`0`), dan tabel PTKP/TER selalu sesuai regulasi yang berlaku pada tanggal efektif.
2. **Siklus Payroll Bulanan (`/payroll`)**:
   - Buat periode baru (`1` s/d akhir bulan, tanggal bayar `25`).
   - Klik **Hitung Ulang** untuk menarik absensi sah, lembur dibayar, prorata tunjangan daerah per site, kasbon aktif, BPJS, dan PPh 21 (TER PP 58/2023 bulanan / rekalkulasi Pasal 17 pada Desember atau masa pajak terakhir).
   - Periksa seluruh penanda **Anomali** (BPJS belum aktif lengkap, nomor rekening kosong, gaji bersih ≤ 0, atau perubahan > 30% dibanding periode lalu).
   - Alur status: **`draft` → `dihitung` → `ditinjau` → `disetujui` → `terkunci`**.
3. **Periode Terkunci & Penyesuaian**:
   - Setelah dikunci permanen, angka payroll tidak dapat diubah lagi; saldo kasbon otomatis dipotong dan dicatat pada `loan_payments`.
   - Jika ditemukan selisih setelah dikunci, catat lewat **Tab Penyesuaian** agar otomatis diterapkan pada periode berikutnya.
4. **File Transfer Bank (`/payroll/{id}/transfer-bank`)**:
   - Hanya dapat diunduh oleh `finance` / `super_admin` dari periode **terkunci**.
   - Format: **CSV Universal / BCA KlikBisnis Payroll** lengkap dengan baris `HEADER` berisi checksum jumlah penerima dan total nominal bersih. Setiap unduhan tercatat di **Audit Log**.
5. **Laporan & Analitik (`/laporan`)**: Lihat biaya payroll per site, kewajiban setor BPJS & PPh 21, kontrak akan habis (60 hari), BPJS belum aktif lengkap, dan turnover per wilayah.

---

## 2. Rencana Go-Live (Parallel Payroll 1 Periode)

### Tahap Persiapan (H-14 s/d H-7)
1. **Lingkungan Produksi**: Set `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY` unik, aktifkan HTTPS, dan matikan `RUN_SEEDERS=false` (hanya `SEED_REGULATORY_PARAMS=true` yang memuat tarif resmi PP 58/2023 & BPJS).
2. **Verifikasi Master Data**: Impor seluruh karyawan aktif via `/impor`, lengkapi penempatan aktif, titik GPS + radius site, riwayat gaji (`employee_salaries`), status PTKP, kepesertaan BPJS, serta rekening bank.
3. **Keamanan Akun**: Ganti seluruh password sementara dan aktifkan **2FA TOTP** (`/keamanan/2fa`) untuk seluruh akun `super_admin`, `hr`, dan `finance`.
4. **Jadwal Backup Harian**: Daftarkan cron job harian untuk menjalankan `./docker/backup.sh` dan uji pemulihan ke database terpisah minimal 1× sebelum go-live.

### Uji Coba Parallel Payroll (1 Periode Penuh)
Jalankan **1 siklus payroll penuh secara paralel** antara metode lama (spreadsheet/sistem lama) dan HRIS Internal pada periode yang sama (tanpa mengubah pembayaran aktual sebelum lulus verifikasi).

#### Kriteria Lulus (Exit Criteria)
| Indikator | Target Lulus |
|---|---|
| Selisih Gaji Pokok & Tunjangan per karyawan | **Rp 0** |
| Selisih Potongan Alpha, Kasbon & Lembur | **Rp 0** |
| Selisih Iuran BPJS (Karyawan & Perusahaan) | **Rp 0** (sesuai pembulatan `HALF_UP` ke Rupiah terdekat) |
| Selisih PPh 21 (TER bulanan / Pasal 17 Desember) | **Rp 0** |
| Checksum File Transfer Bank CSV vs Total THP | **100% identik** (jumlah penerima & total Rupiah) |
| Uji Anti-IDOR Slip Gaji & RBAC Supervisor | **100% ditolak (403)** untuk akses tidak sah |
| Uji Restore Backup PostgreSQL | **100% jumlah baris cocok** di database terpisah |

### Hari Go-Live (Cutover)
1. Ambil backup penuh sebelum cutover: `./docker/backup.sh`.
2. Buka akses absensi, cuti, dan lembur kepada seluruh karyawan; sosialisasikan panduan singkat di atas.
3. Lakukan pemantauan harian selama 1 minggu pertama pada log error (`storage/logs/laravel.log`), antrean notifikasi, dan temuan absensi `di_luar_radius`.

### Rencana Rollback (Jika Ditemukan Kendala Kritis)
Pemicu rollback: selisih perhitungan payroll yang tidak dapat dijelaskan sebelum tanggal bayar `25`, kegagalan keamanan/kebocoran akses lintas peran, atau gangguan layanan > 4 jam.
1. Hentikan sementara proses kunci payroll / unduhan transfer bank pada HRIS Internal.
2. Kembalikan eksekusi pembayaran gaji periode berjalan ke metode lama yang telah terverifikasi.
3. Jika terjadi kerusakan data, pulihkan snapshot terakhir menggunakan:
   ```bash
   ALLOW_OVERWRITE_PROD=true ./docker/restore.sh ./docker/backups/<nama_file>.dump hris_internal
   ```
4. Catat akar masalah, perbaiki di lingkungan staging, ulangi pengujian otomatis PHPUnit, dan verifikasi ulang selisih menjadi Rp 0 sebelum melanjutkan periode berikutnya.

---

## 3. Bukti Uji Restore Backup Terbaru (29 Des 2026)

Pengujian dilakukan menggunakan `./docker/backup.sh` dan `./docker/restore.sh` pada PostgreSQL 16 ke database terpisah `hris_restore_test`:
- Ukuran dump terkompresi (`pg_dump -Fc`): **208K**
- Perbandingan jumlah baris sumber vs hasil restore:
  - `employees`: 12 / 12
  - `employee_placements`: 12 / 12
  - `attendance_records`: 2 / 2
  - `leave_requests`: 2 / 2
  - `overtime_requests`: 1 / 1
  - `payroll_periods`: 1 / 1
  - `payroll_items`: 11 / 11
  - `ter_brackets`: 125 / 125
  - `ptkp_rates`: 8 / 8
