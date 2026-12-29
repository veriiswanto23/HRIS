<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class CompanySetting extends Model
{
    protected $fillable = [
        'name',
        'tagline',
        'address',
        'city',
        'province',
        'postal_code',
        'phone',
        'email',
        'website',
        'npwp',
        'logo_path',
        'logo_mime',
        'favicon_path',
        'favicon_mime',
        'signatory_name',
        'signatory_title',
        'footer_note',
    ];

    /**
     * Mengambil profil perusahaan aktif (aman meski tabel belum dimigrasi/kosong).
     */
    public static function current(): self
    {
        try {
            if (! Schema::hasTable('company_settings')) {
                return new self(['name' => config('app.name', 'HRIS Internal')]);
            }

            return self::first() ?? new self(['name' => config('app.name', 'HRIS Internal')]);
        } catch (\Throwable) {
            return new self(['name' => config('app.name', 'HRIS Internal')]);
        }
    }

    public function fullAddress(): string
    {
        $parts = array_filter([
            trim((string) $this->address),
            trim(implode(' ', array_filter([$this->city, $this->province, $this->postal_code]))),
        ], fn ($p) => $p !== '');

        return implode(', ', $parts);
    }

    public function contactLine(): string
    {
        $parts = array_filter([
            $this->phone ? "Telp. {$this->phone}" : null,
            $this->email ?: null,
            $this->website ?: null,
        ]);

        return implode(' · ', $parts);
    }

    public function logoUrl(): ?string
    {
        if (! $this->logo_path || ! Storage::disk('local')->exists($this->logo_path)) {
            return null;
        }

        $v = $this->updated_at?->timestamp ?? 1;

        return url("/brand/logo?v={$v}");
    }

    public function faviconUrl(): ?string
    {
        if ($this->favicon_path && Storage::disk('local')->exists($this->favicon_path)) {
            $v = $this->updated_at?->timestamp ?? 1;

            return url("/brand/favicon?v={$v}");
        }

        return $this->logoUrl();
    }

    /**
     * Data URI Base64 untuk rendering gambar andal di DomPDF (slip gaji, laporan, surat resmi).
     */
    public function logoDataUri(): ?string
    {
        if (! $this->logo_path || ! Storage::disk('local')->exists($this->logo_path)) {
            return null;
        }

        $bytes = Storage::disk('local')->get($this->logo_path);
        $mime = $this->logo_mime ?: 'image/png';

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * @return array<string, mixed>
     */
    public function toSharedArray(): array
    {
        return [
            'name' => $this->name ?: config('app.name', 'HRIS Internal'),
            'tagline' => $this->tagline,
            'full_address' => $this->fullAddress(),
            'phone' => $this->phone,
            'email' => $this->email,
            'website' => $this->website,
            'logo_url' => $this->logoUrl(),
            'favicon_url' => $this->faviconUrl(),
        ];
    }
}
