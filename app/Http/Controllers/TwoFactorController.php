<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Services\AuditLogger;
use App\Services\TotpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('two_factor'), 403);

        $pendingSecret = session('pending_2fa_secret');
        $otpAuthUrl = $pendingSecret
            ? TotpService::getOtpAuthUrl('HRIS Internal', $user->email, $pendingSecret)
            : null;

        return Inertia::render('Auth/TwoFactor', [
            'enabled' => (bool) $user->two_factor_enabled,
            'confirmedAt' => $user->two_factor_confirmed_at?->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
            'pendingSecret' => $pendingSecret,
            'otpAuthUrl' => $otpAuthUrl,
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('two_factor'), 403);

        session(['pending_2fa_secret' => TotpService::generateSecret()]);

        return back()->with('success', 'Kunci rahasia 2FA dibuat. Masukkan ke aplikasi Authenticator lalu konfirmasi dengan kode 6 digit.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->canAccessModule('two_factor'), 403);

        $request->validate(['code' => ['required', 'string']]);
        $secret = session('pending_2fa_secret');
        if (! $secret || ! TotpService::verifyCode($secret, $request->string('code')->toString())) {
            return back()->with('error', 'Kode 2FA tidak valid atau sudah kedaluwarsa.');
        }

        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_enabled' => true,
            'two_factor_confirmed_at' => now(),
        ])->save();

        session()->forget('pending_2fa_secret');
        AuditLogger::log('2fa_enabled', $user, null, ['two_factor_enabled' => true], "Mengaktifkan 2FA TOTP untuk {$user->email}");

        return back()->with('success', 'Two-Factor Authentication (2FA) berhasil diaktifkan.');
    }

    public function disable(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->validate(['current_password' => ['required', 'current_password']]);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_enabled' => false,
            'two_factor_confirmed_at' => null,
        ])->save();

        AuditLogger::log('2fa_disabled', $user, null, ['two_factor_enabled' => false], "Menonaktifkan 2FA TOTP untuk {$user->email}");

        return back()->with('success', '2FA berhasil dinonaktifkan.');
    }
}
