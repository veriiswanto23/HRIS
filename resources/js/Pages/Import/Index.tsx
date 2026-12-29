import { useForm } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Download, Upload } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, CardHeader, Field, inputClass } from '@/Components/UI';

interface FailedRow {
    row: number;
    identifier: string;
    reason: string;
}

export default function ImportIndex({
    lastReport,
}: {
    lastReport?: { imported: number; failed: FailedRow[] } | null;
}) {
    const form = useForm<{
        file: File | null;
        overwrite_existing: boolean;
    }>({
        file: null,
        overwrite_existing: false,
    });

    return (
        <AppLayout
            title="Impor Data Karyawan (Excel)"
            subtitle="Unggah file .xlsx/.csv sesuai template resmi dengan validasi per baris dan laporan kesalahan."
            actions={
                <a
                    href={route('imports.template')}
                    className="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-[12.5px] font-medium text-slate-700 hover:bg-slate-50"
                >
                    <Download className="h-3.5 w-3.5" />
                    <span>Unduh Template Excel</span>
                </a>
            }
        >
            <div className="space-y-5">
                <Card>
                    <CardHeader
                        title="Unggah File Impor Karyawan"
                        description="Data yang sudah ada tidak akan ditimpa tanpa mencentang konfirmasi di bawah ini."
                    />
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post(route('imports.employees'), { forceFormData: true });
                        }}
                        className="space-y-4 p-5"
                    >
                        <Field
                            label="File Excel / CSV (maks. 5 MB)"
                            error={form.errors.file}
                            hint="Kolom wajib: nomor_induk, nama_lengkap, email, no_hp, tanggal_bergabung (YYYY-MM-DD), jenis_kontrak (PKWT/PKWTT), kode_departemen, kode_jabatan."
                            required
                        >
                            <input
                                type="file"
                                className={inputClass}
                                accept=".xlsx,.xls,.csv"
                                onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)}
                                required
                            />
                        </Field>

                        <label className="flex items-start gap-2.5 text-[13.5px] text-slate-700">
                            <input
                                type="checkbox"
                                className="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                                checked={form.data.overwrite_existing}
                                onChange={(e) =>
                                    form.setData('overwrite_existing', e.target.checked)
                                }
                            />
                            <span>
                                Izinkan menimpa data karyawan jika <span className="font-mono">nomor_induk</span> sudah ada di sistem.
                            </span>
                        </label>

                        <Button type="submit" disabled={form.processing}>
                            <Upload className="h-4 w-4" />
                            <span>Proses Impor</span>
                        </Button>
                    </form>
                </Card>

                {lastReport && (
                    <Card>
                        <CardHeader
                            title="Laporan Hasil Impor Terakhir"
                            action={
                                <div className="flex gap-2">
                                    <Badge tone="success">
                                        <CheckCircle2 className="h-3 w-3" />
                                        {lastReport.imported} berhasil
                                    </Badge>
                                    <Badge tone={lastReport.failed.length > 0 ? 'danger' : 'neutral'}>
                                        <AlertCircle className="h-3 w-3" />
                                        {lastReport.failed.length} ditolak
                                    </Badge>
                                </div>
                            }
                        />
                        {lastReport.failed.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-[13px]">
                                    <thead className="border-b border-slate-100 bg-slate-50/70 text-[11.5px] font-semibold tracking-wide text-slate-500 uppercase">
                                        <tr>
                                            <th className="px-5 py-3">Baris</th>
                                            <th className="px-4 py-3">Nomor Induk</th>
                                            <th className="px-5 py-3">Alasan Ditolak</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {lastReport.failed.map((f, idx) => (
                                            <tr key={idx}>
                                                <td className="px-5 py-2.5 font-mono tabular-nums text-slate-600">
                                                    #{f.row}
                                                </td>
                                                <td className="px-4 py-2.5 font-mono font-medium text-slate-800">
                                                    {f.identifier}
                                                </td>
                                                <td className="px-5 py-2.5 text-rose-700">{f.reason}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : (
                            <p className="p-5 text-[13.5px] text-emerald-700">
                                Seluruh baris pada file berhasil diimpor tanpa kesalahan.
                            </p>
                        )}
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
