import React, { useEffect, useRef, useState } from 'react';
import { Head, useForm, usePage } from '@inertiajs/react';
import { Building2, Eye, EyeOff, Lock, MapPin, ShieldCheck, Users } from 'lucide-react';
import { Button, Field, FlashBanner, inputClass } from '@/Components/UI';
import { toastError, toastSuccess, toastWarning } from '@/lib/swal';
import type { SharedProps } from '@/types';

export default function Login() {
    const { flash, company } = usePage<SharedProps>().props;
    const [showPassword, setShowPassword] = useState(false);
    const lastFlashKeyRef = useRef<string>('');

    useEffect(() => {
        const key = `${flash.success ?? ''}|${flash.error ?? ''}|${flash.warning ?? ''}`;
        if (!flash.success && !flash.error && !flash.warning) {
            lastFlashKeyRef.current = '';
            return;
        }
        if (lastFlashKeyRef.current === key) return;
        lastFlashKeyRef.current = key;
        if (flash.success) toastSuccess(flash.success);
        else if (flash.error) toastError(flash.error);
        else if (flash.warning) toastWarning(flash.warning);
    }, [flash.success, flash.error, flash.warning]);

    const { data, setData, post, processing, errors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(route('login.store'));
    };

    return (
        <>
            <Head title="Masuk" />
            <div className="flex min-h-screen flex-col bg-[#f4f6f8] lg:flex-row">
                {/* Left Brand Panel */}
                <div className="relative flex flex-col justify-between bg-[#0f2d3e] px-8 py-10 text-white lg:w-[46%] lg:px-14 lg:py-14">
                    <div>
                        <div className="flex items-center gap-3">
                            {company?.logo_url ? (
                                <img
                                    src={company.logo_url}
                                    alt={company.name}
                                    className="h-11 w-11 shrink-0 rounded-xl bg-white object-contain p-1 shadow-sm"
                                />
                            ) : (
                                <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-[#0d9488] text-white shadow-sm">
                                    <Building2 className="h-5 w-5" />
                                </div>
                            )}
                            <div className="min-w-0">
                                <p className="truncate text-[16px] font-bold tracking-tight">
                                    {company?.name || 'HRIS Internal'}
                                </p>
                                <p className="truncate text-[11px] font-medium tracking-widest text-teal-300 uppercase">
                                    {company?.tagline || 'Sistem Manajemen SDM'}
                                </p>
                            </div>
                        </div>

                        <div className="mt-12 max-w-md lg:mt-20">
                            <div className="mb-5 h-1 w-12 rounded-full bg-[#14b8a6]" />
                            <h1 className="text-[28px] leading-[1.2] font-bold tracking-tight text-white lg:text-[34px]">
                                Fondasi data karyawan lintas kantor &amp; site daerah.
                            </h1>
                            <p className="mt-4 text-[14.5px] leading-relaxed text-slate-300">
                                Kelola struktur Kantor, Wilayah, dan Site beserta riwayat penempatan karyawan dengan pembatasan akses berbasis peran yang ketat.
                            </p>
                        </div>
                    </div>

                    <div className="mt-10 hidden grid-cols-1 gap-4 border-t border-white/10 pt-8 sm:grid-cols-3 lg:grid">
                        <div className="space-y-1.5">
                            <MapPin className="h-4 w-4 text-teal-300" />
                            <p className="text-[12.5px] font-semibold text-white">Struktur Berjenjang</p>
                            <p className="text-[11.5px] text-slate-400">Kantor → Wilayah → Site</p>
                        </div>
                        <div className="space-y-1.5">
                            <Users className="h-4 w-4 text-teal-300" />
                            <p className="text-[12.5px] font-semibold text-white">Riwayat Utuh</p>
                            <p className="text-[11.5px] text-slate-400">Mutasi &amp; kontrak tidak ditimpa</p>
                        </div>
                        <div className="space-y-1.5">
                            <ShieldCheck className="h-4 w-4 text-teal-300" />
                            <p className="text-[12.5px] font-semibold text-white">Akses Terkontrol</p>
                            <p className="text-[11.5px] text-slate-400">Data sensitif terenkripsi</p>
                        </div>
                    </div>
                </div>

                {/* Right Login Form Panel */}
                <div className="flex flex-1 items-center justify-center px-6 py-12 lg:px-14">
                    <div className="w-full max-w-[400px]">
                        <div className="mb-8">
                            <h2 className="text-[22px] font-bold tracking-tight text-slate-900">
                                Masuk ke akun Anda
                            </h2>
                            <p className="mt-1.5 text-[13.5px] text-slate-500">
                                Gunakan email perusahaan yang telah terdaftar oleh Super Admin.
                            </p>
                        </div>

                        {(flash.error || flash.success || flash.warning) && (
                            <div className="mb-5 space-y-2">
                                {flash.error && <FlashBanner type="error" message={flash.error} onDismiss={() => {}} />}
                                {flash.success && <FlashBanner type="success" message={flash.success} onDismiss={() => {}} />}
                                {flash.warning && <FlashBanner type="warning" message={flash.warning} onDismiss={() => {}} />}
                            </div>
                        )}

                        <form
                            onSubmit={handleSubmit}
                            className="space-y-5 rounded-2xl border border-slate-200/90 bg-white p-6 shadow-[0_2px_12px_rgba(15,23,42,0.05)] sm:p-7"
                        >
                            <Field label="Alamat Email" htmlFor="email" error={errors.email} required>
                                <input
                                    id="email"
                                    type="email"
                                    autoComplete="email"
                                    autoFocus
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    placeholder="nama@perusahaan.internal"
                                    className={inputClass}
                                />
                            </Field>

                            <Field label="Password" htmlFor="password" error={errors.password} required>
                                <div className="relative">
                                    <input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        autoComplete="current-password"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        placeholder="Masukkan password"
                                        className={`${inputClass} pr-10`}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword(!showPassword)}
                                        className="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600"
                                        aria-label={showPassword ? 'Sembunyikan password' : 'Tampilkan password'}
                                    >
                                        {showPassword ? <EyeOff className="h-4 w-4" /> : <Eye className="h-4 w-4" />}
                                    </button>
                                </div>
                            </Field>

                            <label className="flex items-center gap-2 text-[13px] text-slate-600 select-none">
                                <input
                                    type="checkbox"
                                    checked={data.remember}
                                    onChange={(e) => setData('remember', e.target.checked)}
                                    className="h-4 w-4 rounded border-slate-300 text-[#0d9488] focus:ring-[#0d9488]"
                                />
                                Ingat sesi di perangkat ini
                            </label>

                            <Button type="submit" disabled={processing} className="w-full py-2.5">
                                <Lock className="h-4 w-4" />
                                {processing ? 'Memproses...' : 'Masuk'}
                            </Button>
                        </form>

                        <p className="mt-6 text-center text-[12px] text-slate-400">
                            Akses internal perusahaan · Zona waktu Asia/Jakarta
                        </p>
                    </div>
                </div>
            </div>
        </>
    );
}
