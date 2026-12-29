<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ekspor Rekap Absensi, Cuti & Jam Lembur Sah format .xlsx stabil untuk input Payroll Tahap 4.
 *
 * Sheet "Rekap per Karyawan":
 * A..T (Tahap 2) + U: lembur_hari_kerja_jam | V: lembur_libur_mingguan_jam | W: lembur_libur_nasional_jam | X: lembur_total_jam
 */
class AttendanceExportService
{
    public function downloadExcel(
        string $startDate,
        string $endDate,
        array $employeeRows,
        array $siteRows,
    ): StreamedResponse {
        $spreadsheet = new Spreadsheet;

        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Rekap per Karyawan');

        $headers1 = [
            'periode_awal', 'periode_akhir', 'nomor_induk', 'nama_karyawan',
            'kantor', 'wilayah', 'site', 'total_hari_terjadwal',
            'hadir', 'terlambat', 'total_menit_terlambat', 'alpha',
            'libur', 'cuti', 'izin', 'sakit', 'tanpa_jadwal',
            'total_jam_kerja', 'jumlah_koreksi', 'perlu_tinjauan',
            'lembur_hari_kerja_jam', 'lembur_libur_mingguan_jam', 'lembur_libur_nasional_jam', 'lembur_total_jam',
        ];
        $sheet1->fromArray($headers1, null, 'A1');
        $this->styleHeader($sheet1, 'A1:X1');

        $rowNum = 2;
        foreach ($employeeRows as $r) {
            $otWk = round(((int) ($r['ot_weekday_minutes'] ?? 0)) / 60, 2);
            $otOff = round(((int) ($r['ot_weekend_minutes'] ?? 0)) / 60, 2);
            $otHol = round(((int) ($r['ot_holiday_minutes'] ?? 0)) / 60, 2);

            $sheet1->fromArray([
                $startDate,
                $endDate,
                $r['employee_number'],
                $r['full_name'],
                $r['office_name'] ?? '',
                $r['region_name'] ?? '',
                $r['site_name'] ?? 'Kantor Pusat',
                (int) $r['scheduled_days'],
                (int) $r['hadir'],
                (int) $r['terlambat'],
                (int) $r['total_late_minutes'],
                (int) $r['alpha'],
                (int) $r['libur'],
                (int) $r['cuti'],
                (int) $r['izin'],
                (int) $r['sakit'],
                (int) $r['tanpa_jadwal'],
                round(((int) $r['total_worked_minutes']) / 60, 2),
                (int) $r['corrected_days'],
                (int) $r['needs_review_days'],
                $otWk,
                $otOff,
                $otHol,
                round($otWk + $otOff + $otHol, 2),
            ], null, 'A'.$rowNum);
            $rowNum++;
        }

        foreach (range('A', 'X') as $col) {
            $sheet1->getColumnDimension($col)->setAutoSize(true);
        }

        $sheet2 = $spreadsheet->createSheet();
        $sheet2->setTitle('Rekap per Site');

        $headers2 = [
            'periode_awal', 'periode_akhir', 'kode_site', 'nama_site',
            'wilayah', 'kantor', 'jumlah_karyawan', 'hadir', 'terlambat',
            'alpha', 'libur', 'cuti_izin_sakit', 'total_jam_kerja', 'lembur_total_jam', 'perlu_tinjauan',
        ];
        $sheet2->fromArray($headers2, null, 'A1');
        $this->styleHeader($sheet2, 'A1:O1');

        $rowNum = 2;
        foreach ($siteRows as $s) {
            $sheet2->fromArray([
                $startDate,
                $endDate,
                $s['site_code'] ?? '-',
                $s['site_name'] ?? 'Kantor Pusat',
                $s['region_name'] ?? '',
                $s['office_name'] ?? '',
                (int) $s['employee_count'],
                (int) $s['hadir'],
                (int) $s['terlambat'],
                (int) $s['alpha'],
                (int) $s['libur'],
                (int) $s['leave_count'],
                round(((int) $s['total_worked_minutes']) / 60, 2),
                round(((int) ($s['total_ot_minutes'] ?? 0)) / 60, 2),
                (int) $s['needs_review_days'],
            ], null, 'A'.$rowNum);
            $rowNum++;
        }

        foreach (range('A', 'O') as $col) {
            $sheet2->getColumnDimension($col)->setAutoSize(true);
        }

        $filename = sprintf('rekap-absensi-lembur-%s-sd-%s.xlsx', $startDate, $endDate);

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function styleHeader($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '0F2D3E'],
            ],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(22);
    }
}
