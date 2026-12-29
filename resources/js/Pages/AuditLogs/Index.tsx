import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Eye, Search, ShieldCheck } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    EmptyState,
    Modal,
    Pagination,
    inputClass,
} from '@/Components/UI';
import type { AuditLogEntry, Paginated } from '@/types';

export default function AuditLogsIndex({
    logs,
    filters,
    options,
}: {
    logs: Paginated<AuditLogEntry>;
    filters: { action: string; type: string; search: string };
    options: { actions: string[]; types: string[] };
}) {
    const [search, setSearch] = useState(filters.search);
    const [action, setAction] = useState(filters.action);
    const [type, setType] = useState(filters.type);
    const [selected, setSelected] = useState<AuditLogEntry | null>(null);

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('audit-logs.index'),
            {
                search: search || undefined,
                action: action || undefined,
                type: type || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const actionTone = (act: string): 'success' | 'info' | 'warning' | 'danger' | 'brand' | 'neutral' => {
        if (act === 'deleted') return 'danger';
        if (act === 'mutated' || act === 'role_changed') return 'warning';
        if (act === 'created' || act === 'contract_added' || act === 'placement_created') return 'success';
        if (act === 'sensitive_viewed') return 'brand';
        if (act === 'updated') return 'info';
        return 'neutral';
    };

    return (
        <AppLayout
            title="Audit Log"
            subtitle="Rekam jejak append-only seluruh perubahan penting (tanpa nilai data sensitif mentah)."
        >
            <Card>
                <div className="border-b border-slate-100 p-4">
                    <form onSubmit={applyFilter} className="flex flex-col gap-2 sm:flex-row">
                        <div className="relative flex-1 sm:max-w-sm">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari deskripsi atau pelaku..."
                                className={`${inputClass} pl-9`}
                            />
                        </div>
                        <select value={action} onChange={(e) => setAction(e.target.value)} className={`${inputClass} sm:w-48`}>
                            <option value="">Semua Aksi</option>
                            {options.actions.map((a) => (
                                <option key={a} value={a}>
                                    {a}
                                </option>
                            ))}
                        </select>
                        <select value={type} onChange={(e) => setType(e.target.value)} className={`${inputClass} sm:w-48`}>
                            <option value="">Semua Modul</option>
                            {options.types.map((t) => (
                                <option key={t} value={t}>
                                    {t}
                                </option>
                            ))}
                        </select>
                        <Button type="submit" variant="secondary" size="sm">
                            Filter
                        </Button>
                    </form>
                </div>

                {logs.data.length === 0 ? (
                    <EmptyState
                        icon={ShieldCheck}
                        title="Tidak ada catatan audit"
                        description="Belum ada aktivitas yang cocok dengan filter yang dipilih."
                    />
                ) : (
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Waktu (WIB)</th>
                                    <th className="px-5 py-3">Pelaku</th>
                                    <th className="px-5 py-3">Aksi</th>
                                    <th className="px-5 py-3">Modul</th>
                                    <th className="px-5 py-3">Deskripsi</th>
                                    <th className="px-5 py-3 text-right">Rincian</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {logs.data.map((log) => (
                                    <tr key={log.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5 font-mono text-[12px] whitespace-nowrap text-slate-600 tabular-nums">
                                            {log.created_at}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <p className="font-medium text-slate-900">{log.user_name}</p>
                                            <p className="text-[11.5px] text-slate-500">{log.user_role ?? '—'}</p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <Badge tone={actionTone(log.action)}>{log.action}</Badge>
                                        </td>
                                        <td className="px-5 py-3.5 font-mono text-[12px] whitespace-nowrap text-slate-600">
                                            {log.auditable_type}
                                            {log.auditable_id ? `#${log.auditable_id}` : ''}
                                        </td>
                                        <td className="max-w-md px-5 py-3.5 text-slate-700">
                                            <p className="truncate">{log.description || '—'}</p>
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            {log.old_values || log.new_values ? (
                                                <button
                                                    type="button"
                                                    onClick={() => setSelected(log)}
                                                    className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[12px] font-medium text-[#0f766e] hover:bg-teal-50"
                                                >
                                                    <Eye className="h-3.5 w-3.5" />
                                                    Detail
                                                </button>
                                            ) : (
                                                <span className="text-[12px] text-slate-300">—</span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                <Pagination links={logs.links} from={logs.from} to={logs.to} total={logs.total} />
            </Card>

            <Modal
                open={selected !== null}
                onClose={() => setSelected(null)}
                title={selected ? `Rincian Audit #${selected.id}` : ''}
                description={selected?.description ?? undefined}
                maxWidth="2xl"
            >
                {selected && (
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3.5 text-[12.5px]">
                            <div>
                                <p className="text-slate-500">Pelaku</p>
                                <p className="font-semibold text-slate-900">
                                    {selected.user_name} ({selected.user_role})
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-500">Waktu &amp; IP</p>
                                <p className="font-mono text-slate-900">
                                    {selected.created_at} · {selected.ip_address ?? 'CLI'}
                                </p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <p className="mb-1.5 text-[12px] font-semibold tracking-wider text-slate-500 uppercase">
                                    Nilai Lama
                                </p>
                                <pre className="max-h-80 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-[11.5px] text-slate-800">
                                    {selected.old_values ? JSON.stringify(selected.old_values, null, 2) : '—'}
                                </pre>
                            </div>
                            <div>
                                <p className="mb-1.5 text-[12px] font-semibold tracking-wider text-slate-500 uppercase">
                                    Nilai Baru
                                </p>
                                <pre className="max-h-80 overflow-auto rounded-lg border border-slate-200 bg-slate-50 p-3 font-mono text-[11.5px] text-slate-800">
                                    {selected.new_values ? JSON.stringify(selected.new_values, null, 2) : '—'}
                                </pre>
                            </div>
                        </div>
                    </div>
                )}
            </Modal>
        </AppLayout>
    );
}
