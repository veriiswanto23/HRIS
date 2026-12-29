import React from 'react';
import { useForm } from '@inertiajs/react';
import { KeyRound, ShieldAlert } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button, Card, CardHeader, Field, inputClass } from '@/Components/UI';

export default function ChangePassword({ forced }: { forced: boolean }) {
    const { data, setData, put, processing, errors, reset } = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(route('password.update'), {
            onFinish: () => reset('current_password', 'password', 'password_confirmation'),
        });
    };

    return (
        <AppLayout
            title="Ganti Password"
            subtitle="Perbarui kata sandi akun Anda secara berkala demi keamanan data."
        >
            <div className="mx-auto max-w-lg">
                {forced && (
                    <div className="mb-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 p-4 text-[13.5px] text-amber-900">
                        <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                        <p>
                            Anda wajib mengganti password bawaan sebelum mengakses fitur aplikasi lainnya.
                        </p>
                    </div>
                )}

                <Card>
                    <CardHeader
                        title="Keamanan Akun"
                        description="Password minimal 8 karakter dan mengandung huruf besar, huruf kecil, serta angka."
                    />
                    <form onSubmit={handleSubmit} className="space-y-4 p-5 sm:p-6">
                        <Field
                            label="Password Saat Ini"
                            htmlFor="current_password"
                            error={errors.current_password}
                            required
                        >
                            <input
                                id="current_password"
                                type="password"
                                autoComplete="current-password"
                                value={data.current_password}
                                onChange={(e) => setData('current_password', e.target.value)}
                                className={inputClass}
                            />
                        </Field>

                        <Field label="Password Baru" htmlFor="password" error={errors.password} required>
                            <input
                                id="password"
                                type="password"
                                autoComplete="new-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                className={inputClass}
                            />
                        </Field>

                        <Field
                            label="Konfirmasi Password Baru"
                            htmlFor="password_confirmation"
                            error={errors.password_confirmation}
                            required
                        >
                            <input
                                id="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                value={data.password_confirmation}
                                onChange={(e) => setData('password_confirmation', e.target.value)}
                                className={inputClass}
                            />
                        </Field>

                        <div className="flex justify-end pt-2">
                            <Button type="submit" disabled={processing}>
                                <KeyRound className="h-4 w-4" />
                                {processing ? 'Menyimpan...' : 'Simpan Password Baru'}
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
        </AppLayout>
    );
}
