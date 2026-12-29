import { router, useForm } from '@inertiajs/react';
import { Lock, ShieldCheck, ShieldOff } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, CardHeader, Field, inputClass } from '@/Components/UI';

export default function TwoFactorPage({
    enabled,
    confirmedAt,
    pendingSecret,
    otpAuthUrl,
}: {
    enabled: boolean;
    confirmedAt: string | null;
    pendingSecret: string | null;
    otpAuthUrl: string | null;
}) {
    const confirmForm = useForm({ code: '' });
    const disableForm = useForm({ current_password: '' });

    return (
        <AppLayout
            title="Keamanan 2FA (TOTP)"
            subtitle="Perlindungan autentikasi dua faktor berbasis RFC 6238 untuk akun Admin, HR, dan Finance."
        >
            <div className="max-w-2xl space-y-5">
                <Card className="p-6">
                    <div className="flex items-start justify-between gap-4">
                        <div className="flex items-start gap-3">
                            <div
                                className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${
                                    enabled
                                        ? 'bg-emerald-50 text-emerald-700'
                                        : 'bg-slate-100 text-slate-600'
                                }`}
                            >
                                {enabled ? (
                                    <ShieldCheck className="h-5 w-5" />
                                ) : (
                                    <Lock className="h-5 w-5" />
                                )}
                            </div>
                            <div>
                                <h2 className="text-[16px] font-semibold text-slate-900">
                                    Status Two-Factor Authentication
                                </h2>
                                <p className="mt-1 text-[13px] text-slate-500">
                                    {enabled
                                        ? `Aktif sejak ${confirmedAt ?? '—'} WIB.`
                                        : 'Belum diaktifkan. Sangat disarankan untuk akun dengan akses data sensitif dan payroll.'}
                                </p>
                            </div>
                        </div>
                        <Badge tone={enabled ? 'success' : 'warning'}>
                            {enabled ? 'Aktif' : 'Nonaktif'}
                        </Badge>
                    </div>

                    {!enabled && !pendingSecret && (
                        <div className="mt-5">
                            <Button onClick={() => router.post(route('2fa.enable'))}>
                                <ShieldCheck className="h-4 w-4" />
                                Mulai Aktivasi 2FA
                            </Button>
                        </div>
                    )}
                </Card>

                {!enabled && pendingSecret && (
                    <Card>
                        <CardHeader
                            title="Konfigurasi Aplikasi Authenticator"
                            description="Masukkan kunci rahasia di bawah ke Google Authenticator, Authy, atau aplikasi TOTP lainnya."
                        />
                        <div className="space-y-4 p-5">
                            <div className="rounded-xl border border-slate-200 bg-slate-50 p-4">
                                <p className="text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                    Kunci Rahasia (Base32)
                                </p>
                                <p className="mt-1 font-mono text-[16px] font-bold tracking-widest text-[#0f2d3e] select-all">
                                    {pendingSecret}
                                </p>
                                {otpAuthUrl && (
                                    <p className="mt-2 break-all font-mono text-[11px] text-slate-500">
                                        {otpAuthUrl}
                                    </p>
                                )}
                            </div>

                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    confirmForm.post(route('2fa.confirm'));
                                }}
                                className="flex flex-col gap-3 sm:flex-row sm:items-end"
                            >
                                <div className="flex-1">
                                    <Field
                                        label="Kode Verifikasi 6 Digit"
                                        error={confirmForm.errors.code}
                                        required
                                    >
                                        <input
                                            type="text"
                                            inputMode="numeric"
                                            maxLength={6}
                                            className={`${inputClass} font-mono tracking-widest`}
                                            value={confirmForm.data.code}
                                            onChange={(e) =>
                                                confirmForm.setData('code', e.target.value)
                                            }
                                            placeholder="123456"
                                            required
                                        />
                                    </Field>
                                </div>
                                <Button type="submit" disabled={confirmForm.processing}>
                                    Verifikasi &amp; Aktifkan
                                </Button>
                            </form>
                        </div>
                    </Card>
                )}

                {enabled && (
                    <Card>
                        <CardHeader
                            title="Nonaktifkan 2FA"
                            description="Masukkan password akun Anda saat ini untuk menonaktifkan 2FA."
                        />
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                disableForm.post(route('2fa.disable'), {
                                    onSuccess: () => disableForm.reset(),
                                });
                            }}
                            className="space-y-4 p-5"
                        >
                            <Field
                                label="Password Saat Ini"
                                error={disableForm.errors.current_password}
                                required
                            >
                                <input
                                    type="password"
                                    className={inputClass}
                                    value={disableForm.data.current_password}
                                    onChange={(e) =>
                                        disableForm.setData('current_password', e.target.value)
                                    }
                                    required
                                />
                            </Field>
                            <Button
                                type="submit"
                                variant="danger"
                                disabled={disableForm.processing}
                            >
                                <ShieldOff className="h-4 w-4" />
                                Nonaktifkan 2FA
                            </Button>
                        </form>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
