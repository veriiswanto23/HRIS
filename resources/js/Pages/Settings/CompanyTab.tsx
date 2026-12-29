import { useState, type ChangeEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Building2, Image, Save, Trash2, Upload } from 'lucide-react';
import { Button, Card, CardHeader, Field, inputClass } from '@/Components/UI';

export interface CompanySettingForm {
    name: string;
    tagline: string;
    address: string;
    city: string;
    province: string;
    postal_code: string;
    phone: string;
    email: string;
    website: string;
    npwp: string;
    signatory_name: string;
    signatory_title: string;
    footer_note: string;
    logo_url: string | null;
    favicon_url: string | null;
}

export function CompanyTab({ initial }: { initial: CompanySettingForm }) {
    const [logoPreview, setLogoPreview] = useState<string | null>(initial.logo_url);
    const [faviconPreview, setFaviconPreview] = useState<string | null>(initial.favicon_url);

    const form = useForm<{
        name: string;
        tagline: string;
        address: string;
        city: string;
        province: string;
        postal_code: string;
        phone: string;
        email: string;
        website: string;
        npwp: string;
        signatory_name: string;
        signatory_title: string;
        footer_note: string;
        logo: File | null;
        favicon: File | null;
        remove_logo: boolean;
        remove_favicon: boolean;
    }>({
        name: initial.name,
        tagline: initial.tagline,
        address: initial.address,
        city: initial.city,
        province: initial.province,
        postal_code: initial.postal_code,
        phone: initial.phone,
        email: initial.email,
        website: initial.website,
        npwp: initial.npwp,
        signatory_name: initial.signatory_name,
        signatory_title: initial.signatory_title,
        footer_note: initial.footer_note,
        logo: null,
        favicon: null,
        remove_logo: false,
        remove_favicon: false,
    });

    const handleLogoSelect = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        form.setData({ ...form.data, logo: file, remove_logo: false });
        setLogoPreview(URL.createObjectURL(file));
    };

    const handleFaviconSelect = (e: ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        form.setData({ ...form.data, favicon: file, remove_favicon: false });
        setFaviconPreview(URL.createObjectURL(file));
    };

    const clearLogo = () => {
        form.setData({ ...form.data, logo: null, remove_logo: true });
        setLogoPreview(null);
    };

    const clearFavicon = () => {
        form.setData({ ...form.data, favicon: null, remove_favicon: true });
        setFaviconPreview(null);
    };

    const fullAddressPreview = [
        form.data.address.trim(),
        [form.data.city, form.data.province, form.data.postal_code].filter(Boolean).join(' '),
    ]
        .filter(Boolean)
        .join(', ');

    const contactPreview = [
        form.data.phone ? `Telp. ${form.data.phone}` : '',
        form.data.email,
        form.data.website,
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                form.post(route('settings.company.update'), {
                    forceFormData: true,
                    preserveScroll: true,
                });
            }}
            className="grid grid-cols-1 gap-5 xl:grid-cols-3"
        >
            {/* Kolom Utama: Identitas & Alamat */}
            <div className="space-y-5 xl:col-span-2">
                <Card>
                    <CardHeader
                        title="Identitas &amp; Alamat Perusahaan"
                        description="Digunakan otomatis pada Kop Surat Slip Gaji PDF, Laporan PDF, Surat Keterangan Kerja, halaman Login, dan Sidebar."
                    />
                    <div className="space-y-4 p-5">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Nama Perusahaan" error={form.errors.name} required>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.name}
                                    onChange={(e) => form.setData('name', e.target.value)}
                                    placeholder="PT Nusantara Karya Mandiri"
                                    required
                                />
                            </Field>
                            <Field label="Tagline / Subjudul" error={form.errors.tagline}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.tagline}
                                    onChange={(e) => form.setData('tagline', e.target.value)}
                                    placeholder="Solusi Operasional & Layanan Terpadu"
                                />
                            </Field>
                        </div>

                        <Field label="Alamat Lengkap Kantor Pusat" error={form.errors.address}>
                            <textarea
                                rows={2}
                                className={inputClass}
                                value={form.data.address}
                                onChange={(e) => form.setData('address', e.target.value)}
                                placeholder="Jl. Jend. Sudirman Kav. 45, Gedung Lt. 12"
                            />
                        </Field>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <Field label="Kota / Kabupaten" error={form.errors.city}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.city}
                                    onChange={(e) => form.setData('city', e.target.value)}
                                    placeholder="Jakarta Selatan"
                                />
                            </Field>
                            <Field label="Provinsi" error={form.errors.province}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.province}
                                    onChange={(e) => form.setData('province', e.target.value)}
                                    placeholder="DKI Jakarta"
                                />
                            </Field>
                            <Field label="Kode Pos" error={form.errors.postal_code}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.postal_code}
                                    onChange={(e) => form.setData('postal_code', e.target.value)}
                                    placeholder="12930"
                                />
                            </Field>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Nomor Telepon" error={form.errors.phone}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.phone}
                                    onChange={(e) => form.setData('phone', e.target.value)}
                                    placeholder="(021) 5550-1234"
                                />
                            </Field>
                            <Field label="Email Resmi Perusahaan" error={form.errors.email}>
                                <input
                                    type="email"
                                    className={inputClass}
                                    value={form.data.email}
                                    onChange={(e) => form.setData('email', e.target.value)}
                                    placeholder="hr@perusahaan.co.id"
                                />
                            </Field>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Website" error={form.errors.website}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.website}
                                    onChange={(e) => form.setData('website', e.target.value)}
                                    placeholder="https://perusahaan.co.id"
                                />
                            </Field>
                            <Field label="NPWP Perusahaan" error={form.errors.npwp}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.npwp}
                                    onChange={(e) => form.setData('npwp', e.target.value)}
                                    placeholder="01.234.567.8-012.000"
                                />
                            </Field>
                        </div>
                    </div>
                </Card>

                <Card>
                    <CardHeader
                        title="Penandatangan &amp; Catatan Kaki Dokumen Cetak"
                        description="Muncul otomatis di bagian tanda tangan Slip Gaji PDF dan Surat Keterangan Kerja."
                    />
                    <div className="space-y-4 p-5">
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Field label="Nama Penandatangan" error={form.errors.signatory_name}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.signatory_name}
                                    onChange={(e) => form.setData('signatory_name', e.target.value)}
                                    placeholder="Rina Wulandari"
                                />
                            </Field>
                            <Field label="Jabatan Penandatangan" error={form.errors.signatory_title}>
                                <input
                                    type="text"
                                    className={inputClass}
                                    value={form.data.signatory_title}
                                    onChange={(e) => form.setData('signatory_title', e.target.value)}
                                    placeholder="HR & Payroll Manager"
                                />
                            </Field>
                        </div>
                        <Field label="Catatan Kaki (Footer Dokumen)" error={form.errors.footer_note}>
                            <input
                                type="text"
                                className={inputClass}
                                value={form.data.footer_note}
                                onChange={(e) => form.setData('footer_note', e.target.value)}
                                placeholder="Dokumen resmi dicetak otomatis melalui sistem HRIS Internal."
                            />
                        </Field>
                        <div className="flex justify-end pt-2">
                            <Button type="submit" disabled={form.processing}>
                                <Save className="h-4 w-4" />
                                <span>{form.processing ? 'Menyimpan...' : 'Simpan Pengaturan Perusahaan'}</span>
                            </Button>
                        </div>
                    </div>
                </Card>
            </div>

            {/* Kolom Kanan: Upload Logo, Favicon & Pratinjau Kop Surat */}
            <div className="space-y-5">
                <Card>
                    <CardHeader
                        title="Logo &amp; Favicon"
                        description="Logo dipakai di kop surat, slip gaji, login, dan sidebar. Favicon dipakai di tab browser."
                    />
                    <div className="space-y-5 p-5">
                        {/* Logo */}
                        <div>
                            <p className="mb-2 text-[13px] font-medium text-slate-700">
                                Logo Perusahaan (PNG/JPG/WEBP, maks. 2 MB)
                            </p>
                            <div className="flex items-center gap-3.5 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5">
                                {logoPreview ? (
                                    <img
                                        src={logoPreview}
                                        alt="Preview logo perusahaan"
                                        className="h-16 w-16 shrink-0 rounded-lg border border-slate-200 bg-white object-contain p-1"
                                    />
                                ) : (
                                    <div className="flex h-16 w-16 shrink-0 items-center justify-center rounded-lg bg-slate-200/70 text-slate-400">
                                        <Building2 className="h-7 w-7" />
                                    </div>
                                )}
                                <div className="flex flex-1 flex-wrap gap-2">
                                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50">
                                        <Upload className="h-3.5 w-3.5" />
                                        <span>Pilih Logo</span>
                                        <input
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            onChange={handleLogoSelect}
                                            className="hidden"
                                        />
                                    </label>
                                    {logoPreview && (
                                        <button
                                            type="button"
                                            onClick={clearLogo}
                                            className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[12px] font-medium text-rose-600 hover:bg-rose-50"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                            Hapus
                                        </button>
                                    )}
                                </div>
                            </div>
                            {form.errors.logo && (
                                <p className="mt-1 text-[12px] font-medium text-rose-600">{form.errors.logo}</p>
                            )}
                        </div>

                        {/* Favicon */}
                        <div>
                            <p className="mb-2 text-[13px] font-medium text-slate-700">
                                Favicon Browser (PNG/ICO, maks. 1 MB)
                            </p>
                            <div className="flex items-center gap-3.5 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-3.5">
                                {faviconPreview ? (
                                    <img
                                        src={faviconPreview}
                                        alt="Preview favicon"
                                        className="h-12 w-12 shrink-0 rounded-lg border border-slate-200 bg-white object-contain p-1"
                                    />
                                ) : (
                                    <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-slate-200/70 text-slate-400">
                                        <Image className="h-5 w-5" />
                                    </div>
                                )}
                                <div className="flex flex-1 flex-wrap gap-2">
                                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50">
                                        <Upload className="h-3.5 w-3.5" />
                                        <span>Pilih Favicon</span>
                                        <input
                                            type="file"
                                            accept=".png,.ico,.jpg,.jpeg,.webp"
                                            onChange={handleFaviconSelect}
                                            className="hidden"
                                        />
                                    </label>
                                    {faviconPreview && (
                                        <button
                                            type="button"
                                            onClick={clearFavicon}
                                            className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1.5 text-[12px] font-medium text-rose-600 hover:bg-rose-50"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                            Hapus
                                        </button>
                                    )}
                                </div>
                            </div>
                            <p className="mt-1.5 text-[11.5px] text-slate-500">
                                Jika favicon dikosongkan, tab browser otomatis memakai logo perusahaan.
                            </p>
                            {form.errors.favicon && (
                                <p className="mt-1 text-[12px] font-medium text-rose-600">{form.errors.favicon}</p>
                            )}
                        </div>
                    </div>
                </Card>

                {/* Pratinjau Kop Surat Langsung */}
                <Card>
                    <CardHeader title="Pratinjau Kop Surat Cetak" />
                    <div className="p-4">
                        <div className="rounded-lg border border-slate-200 bg-white p-3.5 shadow-xs">
                            <div className="flex items-center gap-3 border-b-2 border-[#0f2d3e] pb-2.5">
                                {logoPreview ? (
                                    <img
                                        src={logoPreview}
                                        alt="Logo kop surat"
                                        className="h-11 w-11 shrink-0 object-contain"
                                    />
                                ) : (
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded bg-slate-100 text-slate-400">
                                        <Building2 className="h-5 w-5" />
                                    </div>
                                )}
                                <div className="min-w-0 leading-snug">
                                    <p className="truncate text-[12px] font-bold tracking-wide text-[#0f2d3e] uppercase">
                                        {form.data.name || 'NAMA PERUSAHAAN'}
                                    </p>
                                    {form.data.tagline && (
                                        <p className="truncate text-[9.5px] font-semibold text-[#0d9488]">
                                            {form.data.tagline}
                                        </p>
                                    )}
                                    {fullAddressPreview && (
                                        <p className="text-[9.5px] text-slate-600">{fullAddressPreview}</p>
                                    )}
                                    {(contactPreview || form.data.npwp) && (
                                        <p className="text-[9px] text-slate-500">
                                            {contactPreview}
                                            {contactPreview && form.data.npwp ? ' · ' : ''}
                                            {form.data.npwp ? `NPWP: ${form.data.npwp}` : ''}
                                        </p>
                                    )}
                                </div>
                            </div>
                            <p className="mt-2.5 text-center text-[10px] font-semibold text-slate-400 uppercase tracking-wider">
                                Area Isi Slip Gaji / Laporan / Surat Resmi
                            </p>
                        </div>
                    </div>
                </Card>
            </div>
        </form>
    );
}
