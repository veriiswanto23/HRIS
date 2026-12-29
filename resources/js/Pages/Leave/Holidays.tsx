import React, { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Calendar, Plus, Trash2 } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Field, Modal, inputClass } from '@/Components/UI';
import { formatDateId } from '@/lib/format';
import { confirmDelete } from '@/lib/swal';

interface HolidayItem {
    id: number;
    date: string;
    name: string;
    type: 'libur_nasional' | 'cuti_bersama';
    deducts_annual_leave: boolean;
    notes: string | null;
}

export default function HolidaysPage({
    year,
    holidays,
    canManage,
}: {
    year: number;
    holidays: HolidayItem[];
    canManage: boolean;
}) {
    const [open, setOpen] = useState(false);
    const form = useForm({
        date: `${year}-01-01`,
        name: '',
        type: 'libur_nasional' as 'libur_nasional' | 'cuti_bersama',
        deducts_annual_leave: false,
        notes: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('holidays.store'), {
            onSuccess: () => {
                setOpen(false);
                form.reset('name', 'notes');
            },
        });
    };

    return (
        <AppLayout
            title={`Hari Libur Nasional & Cuti Bersama (${year})`}
            subtitle="Data master bertanggal yang digunakan untuk perhitungan cuti dan kategori lembur."
            actions={
                canManage ? (
                    <Button size="sm" onClick={() => setOpen(true)}>
                        <Plus className="h-4 w-4" />
                        Tambah Tanggal
                    </Button>
                ) : undefined
            }
        >
            <Card>
                {holidays.length === 0 ? (
                    <EmptyState icon={Calendar} title="Belum ada hari libur terdaftar" description={`Tambahkan hari libur nasional dan cuti bersama tahun ${year}.`} />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Tanggal</th>
                                    <th className="px-5 py-3">Keterangan</th>
                                    <th className="px-5 py-3">Jenis</th>
                                    <th className="px-5 py-3">Potong Cuti?</th>
                                    {canManage && <th className="px-5 py-3 text-right">Aksi</th>}
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {holidays.map((h) => (
                                    <tr key={h.id}>
                                        <td className="px-5 py-3.5 font-mono text-[12.5px] tabular-nums">{formatDateId(h.date)}</td>
                                        <td className="px-5 py-3.5 font-semibold text-slate-900">{h.name}</td>
                                        <td className="px-5 py-3.5">
                                            <Badge tone={h.type === 'libur_nasional' ? 'danger' : 'warning'}>
                                                {h.type === 'libur_nasional' ? 'Libur Nasional' : 'Cuti Bersama'}
                                            </Badge>
                                        </td>
                                        <td className="px-5 py-3.5">{h.deducts_annual_leave ? 'Ya' : 'Tidak'}</td>
                                        {canManage && (
                                            <td className="px-5 py-3.5 text-right">
                                                <button
                                                    type="button"
                                                    onClick={async () => {
                                                        const ok = await confirmDelete({
                                                            itemName: h.name,
                                                            actionLabel: 'Hapus hari libur',
                                                            text: 'Tanggal ini tidak lagi ditandai sebagai hari libur pada kalender & perhitungan cuti.',
                                                        });
                                                        if (ok) router.delete(route('holidays.destroy', h.id));
                                                    }}
                                                    className="rounded-lg p-1.5 text-slate-500 hover:bg-rose-50 hover:text-rose-600"
                                                >
                                                    <Trash2 className="h-4 w-4" />
                                                </button>
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>

            <Modal open={open} onClose={() => setOpen(false)} title="Tambah Hari Libur / Cuti Bersama">
                <form onSubmit={submit} className="space-y-4">
                    <Field label="Tanggal" error={form.errors.date} required>
                        <input type="date" value={form.data.date} onChange={(e) => form.setData('date', e.target.value)} className={inputClass} />
                    </Field>
                    <Field label="Nama Hari Libur" error={form.errors.name} required>
                        <input value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} className={inputClass} />
                    </Field>
                    <Field label="Jenis" required>
                        <select value={form.data.type} onChange={(e) => form.setData('type', e.target.value as 'libur_nasional' | 'cuti_bersama')} className={inputClass}>
                            <option value="libur_nasional">Libur Nasional</option>
                            <option value="cuti_bersama">Cuti Bersama</option>
                        </select>
                    </Field>
                    <label className="flex items-center gap-2 text-[13px] text-slate-700">
                        <input type="checkbox" checked={form.data.deducts_annual_leave} onChange={(e) => form.setData('deducts_annual_leave', e.target.checked)} className="h-4 w-4 rounded border-slate-300 text-[#0d9488]" />
                        Potong saldo cuti tahunan
                    </label>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setOpen(false)}>Batal</Button>
                        <Button type="submit" disabled={form.processing}>Simpan</Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
