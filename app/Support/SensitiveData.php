<?php

namespace App\Support;

final class SensitiveData
{
    /**
     * Daftar nama field sensitif yang tidak boleh muncul mentah di log,
     * audit trail, maupun response untuk role non-berwenang.
     */
    public const FIELDS = [
        'nik_ktp',
        'npwp',
        'bpjs_number',
        'bank_account_number',
        'password',
        'remember_token',
        'current_password',
        'password_confirmation',
    ];

    public const MASKED_PLACEHOLDER = '[DISAMARKAN]';

    public static function extractLast4(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $digitsOnly = preg_replace('/\D+/', '', trim($value)) ?? '';
        $normalized = $digitsOnly !== '' ? $digitsOnly : (preg_replace('/\s+/', '', trim($value)) ?? '');

        return mb_strlen($normalized) <= 4
            ? $normalized
            : mb_substr($normalized, -4);
    }

    public static function mask(?string $last4, string $prefix = '•••• •••• '): ?string
    {
        if ($last4 === null || $last4 === '') {
            return null;
        }

        return $prefix.$last4;
    }

    public static function maskRaw(?string $value): ?string
    {
        $last4 = self::extractLast4($value);

        return self::mask($last4);
    }

    /**
     * Menyaring array nilai sebelum disimpan ke audit_logs.
     * Nilai sensitif diganti penanda tersamar atau hanya menampilkan 4 digit terakhir.
     */
    public static function sanitizeForAudit(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $sanitized = [];

        foreach ($values as $key => $value) {
            if (in_array($key, ['password', 'remember_token', 'current_password', 'password_confirmation'], true)) {
                $sanitized[$key] = self::MASKED_PLACEHOLDER;
                continue;
            }

            if (in_array($key, ['nik_ktp', 'npwp', 'bpjs_number', 'bank_account_number'], true)) {
                $sanitized[$key] = $value !== null && $value !== ''
                    ? self::MASKED_PLACEHOLDER.' (akhiran '.self::extractLast4((string) $value).')'
                    : null;
                continue;
            }

            $sanitized[$key] = is_array($value) ? self::sanitizeForAudit($value) : $value;
        }

        return $sanitized;
    }
}
