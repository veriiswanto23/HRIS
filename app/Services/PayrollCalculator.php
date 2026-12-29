<?php

namespace App\Services;

/**
 * Mesin hitung Payroll MURNI (terpisah dari Controller/DB/UI).
 *
 * ATURAN KETAT:
 * - Seluruh nominal uang adalah INTEGER RUPIAH (int).
 * - Seluruh perhitungan perkalian/pembagian memakai BCMath (string decimal) — BUKAN float!
 * - Pembulatan eksplisit HALF_UP ke rupiah terdekat (Keputusan A6).
 * - Seluruh tarif & batas upah diterima lewat array $params (berasal dari tabel parameter bertanggal).
 */
final class PayrollCalculator
{
    /**
     * Pembulatan HALF_UP dari string decimal BCMath ke integer Rupiah.
     */
    public static function roundHalfUp(string $decimal): int
    {
        $negative = str_starts_with($decimal, '-');
        $abs = $negative ? substr($decimal, 1) : $decimal;

        if (! str_contains($abs, '.')) {
            return (int) $decimal;
        }

        $rounded = bcadd($abs, '0.5', 0);

        return $negative ? -1 * (int) $rounded : (int) $rounded;
    }

    /**
     * Mengalikan nominal integer Rupiah dengan persentase (string, mis. "3.70").
     */
    public static function percentOf(int $amountIdr, string $ratePercent): int
    {
        if ($amountIdr === 0) {
            return 0;
        }

        $raw = bcmul((string) $amountIdr, bcdiv($ratePercent, '100', 8), 8);

        return self::roundHalfUp($raw);
    }

    /**
     * Menghitung prorata gaji: amount * numerator / divisor (HALF_UP).
     */
    public static function prorate(int $amountIdr, int $numerator, int $divisor): int
    {
        if ($amountIdr <= 0 || $numerator <= 0 || $divisor <= 0) {
            return 0;
        }
        if ($numerator >= $divisor) {
            return $amountIdr;
        }

        $raw = bcdiv(bcmul((string) $amountIdr, (string) $numerator, 4), (string) $divisor, 6);

        return self::roundHalfUp($raw);
    }

    /**
     * Upah lembur PP 35/2021 memakai pembagi 173 (parameter).
     *
     * @return array{weekday: int, weekend: int, holiday: int, total: int, hourly_base: int}
     */
    public static function calculateOvertime(
        int $monthlyBasePlusFixedIdr,
        int $weekdayMinutes,
        int $weekendMinutes,
        int $holidayMinutes,
        string $hourlyDivisor = '173',
    ): array {
        $hourly = bcdiv((string) $monthlyBasePlusFixedIdr, $hourlyDivisor, 6);

        // Hari kerja: jam ke-1 = 1.5x, jam selanjutnya = 2.0x
        $wkHours = bcdiv((string) $weekdayMinutes, '60', 6);
        $wkMult = '0';
        if (bccomp($wkHours, '0', 6) > 0) {
            if (bccomp($wkHours, '1', 6) <= 0) {
                $wkMult = bcmul($wkHours, '1.5', 6);
            } else {
                $rem = bcsub($wkHours, '1', 6);
                $wkMult = bcadd('1.5', bcmul($rem, '2.0', 6), 6);
            }
        }
        $weekdayIdr = self::roundHalfUp(bcmul($hourly, $wkMult, 6));

        // Libur mingguan / nasional: jam 1-7 = 2x, jam 8 = 3x, jam 9+ = 4x
        $calcRest = function (int $minutes) use ($hourly): int {
            if ($minutes <= 0) {
                return 0;
            }
            $h = bcdiv((string) $minutes, '60', 6);
            if (bccomp($h, '7', 6) <= 0) {
                $mult = bcmul($h, '2.0', 6);
            } elseif (bccomp($h, '8', 6) <= 0) {
                $mult = bcadd('14.0', bcmul(bcsub($h, '7', 6), '3.0', 6), 6);
            } else {
                $mult = bcadd('17.0', bcmul(bcsub($h, '8', 6), '4.0', 6), 6);
            }

            return self::roundHalfUp(bcmul($hourly, $mult, 6));
        };

        $weekendIdr = $calcRest($weekendMinutes);
        $holidayIdr = $calcRest($holidayMinutes);

        return [
            'hourly_base' => self::roundHalfUp($hourly),
            'weekday' => $weekdayIdr,
            'weekend' => $weekendIdr,
            'holiday' => $holidayIdr,
            'total' => $weekdayIdr + $weekendIdr + $holidayIdr,
        ];
    }

    /**
     * Menghitung THR prorata (masa kerja >= 12 bln = penuh; 1-11 bln = bulan/12).
     */
    public static function calculateThr(int $monthlyFixedTotalIdr, int $tenureMonths): int
    {
        if ($tenureMonths < 1 || $monthlyFixedTotalIdr <= 0) {
            return 0;
        }
        if ($tenureMonths >= 12) {
            return $monthlyFixedTotalIdr;
        }

        return self::prorate($monthlyFixedTotalIdr, $tenureMonths, 12);
    }

    /**
     * Menghitung PPh 21 progresif Pasal 17 UU HPP untuk masa pajak terakhir (Desember / resign).
     */
    public static function calculateAnnualPasal17(int $pkpAnnualIdr): int
    {
        if ($pkpAnnualIdr <= 0) {
            return 0;
        }

        // PKP dibulatkan ke bawah ribuan penuh sesuai ketentuan DJP
        $pkp = intdiv($pkpAnnualIdr, 1000) * 1000;
        $tax = 0;

        $layers = [
            [60000000, '5'],
            [190000000, '15'],
            [250000000, '25'],
            [4500000000, '30'],
            [PHP_INT_MAX, '35'],
        ];

        $remaining = $pkp;
        foreach ($layers as [$width, $rate]) {
            if ($remaining <= 0) {
                break;
            }
            $slice = min($remaining, $width);
            $tax += self::percentOf($slice, $rate);
            $remaining -= $slice;
        }

        return $tax;
    }

    /**
     * Menghitung slip payroll satu karyawan secara lengkap dan deterministik.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $params
     * @param  array<int, array{min: int, max: int|null, rate: string}>  $terBrackets
     * @return array<string, mixed>
     */
    public function calculate(array $input, array $params, array $terBrackets): array
    {
        $divisor = max(1, (int) ($params['prorate_divisor_days'] ?? '25'));
        $baseSalary = (int) $input['base_salary_idr'];
        $eligibleDays = (int) ($input['eligible_work_days'] ?? $divisor);
        $workedDays = (int) ($input['worked_days'] ?? 0);
        $alphaDays = (int) ($input['alpha_days'] ?? 0);
        $lateMinutes = (int) ($input['late_minutes'] ?? 0);

        $proratedBase = $eligibleDays >= $divisor
            ? $baseSalary
            : self::prorate($baseSalary, $eligibleDays, $divisor);

        $fixedAllowanceTotal = 0;
        foreach (($input['fixed_allowances'] ?? []) as $val) {
            $fixedAllowanceTotal += (int) $val;
        }

        // Keputusan A2: tunjangan daerah diprorata berdasarkan jumlah hari kerja aktif per site
        $regionalTotal = 0;
        foreach (($input['regional_segments'] ?? []) as $seg) {
            $regionalTotal += self::prorate((int) $seg['amount_idr'], (int) $seg['days'], $divisor);
        }

        $mealTotal = (int) ($input['meal_allowance_per_day_idr'] ?? 0) * $workedDays;
        $transportTotal = (int) ($input['transport_allowance_per_day_idr'] ?? 0) * $workedDays;
        $bonusIdr = (int) ($input['bonus_idr'] ?? 0);
        $variableTotal = $mealTotal + $transportTotal + $bonusIdr;

        $ot = self::calculateOvertime(
            $baseSalary + $fixedAllowanceTotal,
            (int) ($input['overtime_weekday_minutes'] ?? 0),
            (int) ($input['overtime_weekend_minutes'] ?? 0),
            (int) ($input['overtime_holiday_minutes'] ?? 0),
            $params['overtime_hourly_divisor'] ?? '173',
        );

        $thrIdr = ! empty($input['include_thr'])
            ? self::calculateThr($baseSalary + $fixedAllowanceTotal, (int) ($input['tenure_months'] ?? 0))
            : 0;

        $adjustmentIdr = (int) ($input['adjustment_idr'] ?? 0);

        // Dasar upah BPJS (Keputusan A4: Gaji Pokok + Tunjangan Tetap)
        $bpjsBaseFull = $baseSalary + $fixedAllowanceTotal;
        $bpjsKesCap = (int) ($params['bpjs_kes_salary_cap_idr'] ?? '12000000');
        $bpjsJpCap = (int) ($params['bpjs_jp_salary_cap_idr'] ?? '10547400');

        $bpjsKesBase = min($bpjsBaseFull, $bpjsKesCap);
        $bpjsJpBase = min($bpjsBaseFull, $bpjsJpCap);

        $bpjsKesActive = (bool) ($input['bpjs_kes_active'] ?? false);
        $bpjsTkActive = (bool) ($input['bpjs_tk_active'] ?? false);
        $bpjsJpActive = (bool) ($input['bpjs_jp_active'] ?? true);
        $jkkRate = (string) ($input['bpjs_jkk_rate_percent'] ?? ($params['bpjs_jkk_default_rate_percent'] ?? '0.24'));

        $bpjsKesEmp = $bpjsKesActive ? self::percentOf($bpjsKesBase, $params['bpjs_kes_emp_rate_percent'] ?? '1.00') : 0;
        $bpjsKesComp = $bpjsKesActive ? self::percentOf($bpjsKesBase, $params['bpjs_kes_comp_rate_percent'] ?? '4.00') : 0;

        $bpjsJhtEmp = $bpjsTkActive ? self::percentOf($bpjsBaseFull, $params['bpjs_jht_emp_rate_percent'] ?? '2.00') : 0;
        $bpjsJhtComp = $bpjsTkActive ? self::percentOf($bpjsBaseFull, $params['bpjs_jht_comp_rate_percent'] ?? '3.70') : 0;

        $bpjsJpEmp = ($bpjsTkActive && $bpjsJpActive) ? self::percentOf($bpjsJpBase, $params['bpjs_jp_emp_rate_percent'] ?? '1.00') : 0;
        $bpjsJpComp = ($bpjsTkActive && $bpjsJpActive) ? self::percentOf($bpjsJpBase, $params['bpjs_jp_comp_rate_percent'] ?? '2.00') : 0;

        $bpjsJkkComp = $bpjsTkActive ? self::percentOf($bpjsBaseFull, $jkkRate) : 0;
        $bpjsJkmComp = $bpjsTkActive ? self::percentOf($bpjsBaseFull, $params['bpjs_jkm_comp_rate_percent'] ?? '0.30') : 0;

        // Potongan absensi (Keputusan A3: alpha = gaji pokok / 25 per hari; terlambat = parameter default 0)
        $alphaDeduction = self::prorate($baseSalary, $alphaDays, $divisor);
        $latePenaltyPerMin = (int) ($params['late_penalty_per_minute_idr'] ?? '0');
        $lateDeduction = $lateMinutes * $latePenaltyPerMin;
        $attendanceDeduction = $alphaDeduction + $lateDeduction;

        // Total penghasilan bruto
        $grossIncome = $proratedBase + $fixedAllowanceTotal + $regionalTotal + $variableTotal + $ot['total'] + $thrIdr + $adjustmentIdr;

        // Penghasilan bruto objek PPh 21 (gross + premi BPJS perusahaan Kes/JKK/JKM)
        $taxableGross = $grossIncome + $bpjsKesComp + $bpjsJkkComp + $bpjsJkmComp;

        $isLastTaxPeriod = (bool) ($input['is_last_tax_period'] ?? false);
        $terRate = '0.00';
        $pph21Idr = 0;

        if ($isLastTaxPeriod) {
            $priorGross = (int) ($input['prior_ytd_taxable_gross_idr'] ?? 0);
            $priorJhtJpEmp = (int) ($input['prior_ytd_jht_jp_emp_idr'] ?? 0);
            $priorPph21 = (int) ($input['prior_ytd_pph21_idr'] ?? 0);
            $monthsWorked = max(1, (int) ($input['ytd_months_worked'] ?? 12));
            $annualPtkp = (int) ($input['ptkp_annual_idr'] ?? 54000000);

            $annualGross = $priorGross + $taxableGross;
            $biayaJabatanMax = min(6000000, $monthsWorked * 500000);
            $biayaJabatan = min($biayaJabatanMax, self::percentOf($annualGross, '5.00'));
            $annualPension = $priorJhtJpEmp + $bpjsJhtEmp + $bpjsJpEmp;

            $nettoAnnual = max(0, $annualGross - $biayaJabatan - $annualPension);
            $pkp = max(0, $nettoAnnual - $annualPtkp);
            $annualTax = self::calculateAnnualPasal17($pkp);
            $pph21Idr = max(0, $annualTax - $priorPph21);
        } else {
            // Skema TER PP 58/2023 bulanan
            foreach ($terBrackets as $bracket) {
                $minOk = $taxableGross >= $bracket['min'];
                $maxOk = $bracket['max'] === null || $taxableGross <= $bracket['max'];
                if ($minOk && $maxOk) {
                    $terRate = $bracket['rate'];
                    break;
                }
            }
            $pph21Idr = self::percentOf($taxableGross, $terRate);
        }

        // Potongan kasbon (dibatasi sisa saldo pinjaman)
        $loanDeduction = 0;
        foreach (($input['active_loans'] ?? []) as $loan) {
            $loanDeduction += min((int) $loan['installment_idr'], (int) $loan['remaining_balance_idr']);
        }

        $otherDeduction = (int) ($input['other_deduction_idr'] ?? 0);
        $empBpjsTotal = $bpjsKesEmp + $bpjsJhtEmp + $bpjsJpEmp;
        $compBpjsTotal = $bpjsKesComp + $bpjsJhtComp + $bpjsJpComp + $bpjsJkkComp + $bpjsJkmComp;

        $totalDeduction = $empBpjsTotal + $pph21Idr + $attendanceDeduction + $loanDeduction + $otherDeduction;
        $netPay = $grossIncome - $totalDeduction;
        $totalCompanyCost = $grossIncome + $compBpjsTotal;

        // Penanda anomali peninjauan HR/Finance
        $anomalies = [];
        if (! $bpjsKesActive || ! $bpjsTkActive) {
            $anomalies[] = 'Kepesertaan BPJS belum aktif lengkap.';
        }
        if (empty($input['has_bank_account'])) {
            $anomalies[] = 'Nomor rekening bank kosong.';
        }
        if ($netPay <= 0) {
            $anomalies[] = 'Gaji bersih nol atau negatif.';
        }
        if (! empty($input['previous_net_pay_idr'])) {
            $prevNet = (int) $input['previous_net_pay_idr'];
            if ($prevNet > 0) {
                $diffPct = ltrim(bcdiv(bcmul((string) ($netPay - $prevNet), '100', 2), (string) $prevNet, 2), '-');
                if (bccomp($diffPct, '30', 2) > 0) {
                    $anomalies[] = "Gaji bersih berubah > 30% dibanding periode lalu ({$diffPct}%).";
                }
            }
        }

        return [
            'worked_days' => $workedDays,
            'alpha_days' => $alphaDays,
            'late_minutes' => $lateMinutes,
            'base_salary_idr' => $baseSalary,
            'prorated_base_idr' => $proratedBase,
            'fixed_allowance_idr' => $fixedAllowanceTotal,
            'regional_allowance_idr' => $regionalTotal,
            'variable_allowance_idr' => $variableTotal,
            'overtime_idr' => $ot['total'],
            'thr_bonus_idr' => $thrIdr,
            'adjustment_idr' => $adjustmentIdr,
            'gross_income_idr' => $grossIncome,
            'bpjs_kes_emp_idr' => $bpjsKesEmp,
            'bpjs_kes_comp_idr' => $bpjsKesComp,
            'bpjs_jht_emp_idr' => $bpjsJhtEmp,
            'bpjs_jht_comp_idr' => $bpjsJhtComp,
            'bpjs_jp_emp_idr' => $bpjsJpEmp,
            'bpjs_jp_comp_idr' => $bpjsJpComp,
            'bpjs_jkk_comp_idr' => $bpjsJkkComp,
            'bpjs_jkm_comp_idr' => $bpjsJkmComp,
            'ter_rate_percent' => $terRate,
            'is_last_tax_period' => $isLastTaxPeriod,
            'pph21_idr' => $pph21Idr,
            'attendance_deduction_idr' => $attendanceDeduction,
            'loan_deduction_idr' => $loanDeduction,
            'other_deduction_idr' => $otherDeduction,
            'total_deduction_idr' => $totalDeduction,
            'net_pay_idr' => $netPay,
            'total_company_cost_idr' => $totalCompanyCost,
            'component_breakdown' => [
                'pendapatan' => [
                    'gaji_pokok_prorata' => $proratedBase,
                    'tunjangan_tetap' => $fixedAllowanceTotal,
                    'tunjangan_daerah' => $regionalTotal,
                    'uang_makan' => $mealTotal,
                    'uang_transport' => $transportTotal,
                    'bonus_insentif' => $bonusIdr,
                    'lembur_hari_kerja' => $ot['weekday'],
                    'lembur_libur_mingguan' => $ot['weekend'],
                    'lembur_libur_nasional' => $ot['holiday'],
                    'thr' => $thrIdr,
                    'penyesuaian' => $adjustmentIdr,
                ],
                'potongan' => [
                    'bpjs_kesehatan_karyawan' => $bpjsKesEmp,
                    'bpjs_jht_karyawan' => $bpjsJhtEmp,
                    'bpjs_jp_karyawan' => $bpjsJpEmp,
                    'pph21' => $pph21Idr,
                    'potongan_alpha' => $alphaDeduction,
                    'potongan_terlambat' => $lateDeduction,
                    'kasbon_pinjaman' => $loanDeduction,
                    'potongan_lain' => $otherDeduction,
                ],
                'iuran_perusahaan' => [
                    'bpjs_kesehatan' => $bpjsKesComp,
                    'bpjs_jht' => $bpjsJhtComp,
                    'bpjs_jp' => $bpjsJpComp,
                    'bpjs_jkk' => $bpjsJkkComp,
                    'bpjs_jkm' => $bpjsJkmComp,
                ],
                'taxable_gross_idr' => $taxableGross,
            ],
            'anomalies' => $anomalies,
        ];
    }
}
