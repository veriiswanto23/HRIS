import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import {
    AlertTriangle,
    CheckCircle2,
    Clock,
    Eye,
    ShieldAlert,
    UserCheck,
    UserX,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    Field,
    Modal,
    StatCard,
    inputClass,
} from '@/Components/UI';
import { formatDateId } from '@/lib/format';

interface MonitoringRecord {
    id: number;
    type: string;
    client_recorded_at: string;
    recorded_offline: boolean;
    distance_meters: number | null;
    geofence_radius_meters: number | null;
    status: string;
    late_minutes: number;
    fake_gps_suspected: boolean;
    fake_gps_reasons: string[];
    review_status: string;
    selfie_url: string;
    employee_number?: string;
    employee_name?: string;
    site_name?: string;
    latitude: number;
    longitude: number;
}

interface MonitoringRow {
    employee_id: number;
    employee_number: string;
    full_name: string;
    position_name: string | null;
    office_name: string | null;
    region_name: string | null;
    site_name: string;
    shift_label: string;
    daily_status: string;
    needs_review: boolean;
    clock_in: MonitoringRecord | null;
    clock_out: MonitoringRecord | null;
}

export default function Monitoring({
    date,
    counters,
    rows,
    pendingReviews,
    canReview,
    filters,
    options,
}: {
    date: string;
    counters: {
        sudah_absen: number;
        belum_absen: number;
        terlambat: number;
        alpha: number;
        perlu_tinjauan: number;
    };
    rows: MonitoringRow[];
    pendingReviews: MonitoringRecord[];
    canReview: boolean;
    filters: {
        date: string;
        office_id: number | null;
        region_id: number | null;
        site_id: number | null;
        review_only: boolean;
    };
    options: {
        offices: Array<{ id: number; name: string }>;
        regions: Array<{ id: number; office_id: number; name: string }>;
        sites: Array<{ id: number; region_id: number; name: string }>;
    };
}) {
    const [selectedDate, setSelectedDate] = useState(filters.date);
    const [officeId, setOfficeId] = useState(filters.office_id ? String(filters.office_id) : '');
    const [regionId, setRegionId] = useState(filters.region_id ? String(filters.region_id) : '');
    const [siteId, setSiteId] = useState(filters.site_id ? String(filters.site_id) : '');
    const [reviewTarget, setReviewTarget] = useState<MonitoringRecord | null>(null);
    const [reviewNotes, setReviewNotes] = useState('');
    const [processingReview, setProcessingReview] = useState(false);

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(
            route('attendance.monitoring'),
            {
                date: selectedDate || undefined,
                office_id: officeId || undefined,
                region_id: regionId || undefined,
                site_id: siteId || undefined,
            },
            { preserveState: true, replace: true },
        );
    };

    const submitReview = (decision: 'diterima' | 'ditolak') => {
        if (!reviewTarget) return;
        setProcessingReview(true);
        router.post(
            route('attendance.review', reviewTarget.id),
            { decision, review_notes: reviewNotes },
            {
                onFinish: () => {
                    setProcessingReview(false);
                    setReviewTarget(null);
                    setReviewNotes('');
                },
            },
        );
    };

    const dailyTone = (st: string): 'success' | 'warning' | 'danger' | 'info' | 'neutral' => {
        if (st === 'hadir') return 'success';
        if (st === 'terlambat') return 'warning';
        if (st === 'alpha') return 'danger';
        if (st === 'belum_absen') return 'info';
        return 'neutral';
    };

    return (
        <AppLayout
            title="Monitoring Kehadiran"
            subtitle={`Pemantauan real-time per kantor, wilayah, dan site — ${formatDateId(date)}.`}
        >
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <StatCard label="Sudah Absen" value={counters.sudah_absen} icon={UserCheck} tone="accent" />
                <StatCard label="Belum Absen" value={counters.belum_absen} icon={Clock} tone="default" />
                <StatCard label="Terlambat" value={counters.terlambat} icon={AlertTriangle} tone={counters.terlambat > 0 ? 'warning' : 'default'} />
                <StatCard label="Alpha" value={counters.alpha} icon={UserX} tone={counters.alpha > 0 ? 'danger' : 'default'} />
                <StatCard label="Perlu Tinjauan" value={counters.perlu_tinjauan} icon={ShieldAlert} tone={counters.perlu_tinjauan > 0 ? 'warning' : 'default'} />
            </div>

            {/* Antrean Tinjauan Lokasi / Fake GPS */}
            {pendingReviews.length > 0 && (
                <Card className="mt-6 border-amber-200">
                    <CardHeader
                        title="Antrean Tinjauan Absensi (Di Luar Radius / Indikasi Lokasi Palsu)"
                        description="Periksa foto selfie, koordinat GPS, dan jarak sebelum menerima atau menolak absensi."
                        action={<Badge tone="warning">{pendingReviews.length} menunggu</Badge>}
                    />
                    <div className="overflow-x-auto">
                        <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                            <thead className="bg-amber-50/50 text-left text-[11.5px] font-semibold tracking-wider text-slate-600 uppercase">
                                <tr>
                                    <th className="px-5 py-3">Karyawan</th>
                                    <th className="px-5 py-3">Site &amp; Jarak</th>
                                    <th className="px-5 py-3">Waktu Asli (WIB)</th>
                                    <th className="px-5 py-3">Alasan Tinjauan</th>
                                    <th className="px-5 py-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100 bg-white">
                                {pendingReviews.map((r) => (
                                    <tr key={r.id} className="hover:bg-slate-50/60">
                                        <td className="px-5 py-3.5">
                                            <p className="font-semibold text-slate-900">{r.employee_name}</p>
                                            <p className="font-mono text-[11.5px] text-slate-500">{r.employee_number}</p>
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <p className="font-medium text-slate-800">{r.site_name}</p>
                                            <p className="text-[12px] text-rose-600 tabular-nums">
                                                {r.distance_meters !== null
                                                    ? `${r.distance_meters} m (batas ${r.geofence_radius_meters} m)`
                                                    : 'Tanpa titik site'}
                                            </p>
                                        </td>
                                        <td className="px-5 py-3.5 whitespace-nowrap">
                                            <p className="font-mono text-[12px] text-slate-800 tabular-nums">
                                                {r.client_recorded_at}
                                            </p>
                                            {r.recorded_offline && <Badge tone="info">Offline Sync</Badge>}
                                        </td>
                                        <td className="px-5 py-3.5">
                                            <div className="flex flex-wrap gap-1">
                                                {r.status === 'di_luar_radius' && (
                                                    <Badge tone="danger">Di Luar Radius</Badge>
                                                )}
                                                {r.fake_gps_suspected && (
                                                    <Badge tone="danger">Indikasi Fake GPS</Badge>
                                                )}
                                            </div>
                                        </td>
                                        <td className="px-5 py-3.5 text-right whitespace-nowrap">
                                            <Button
                                                size="sm"
                                                variant="secondary"
                                                onClick={() => {
                                                    setReviewTarget(r);
                                                    setReviewNotes('');
                                                }}
                                            >
                                                <Eye className="h-3.5 w-3.5" />
                                                Tinjau
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </Card>
            )}

            {/* Filter & Status Harian */}
            <Card className="mt-6">
                <form onSubmit={applyFilter} className="grid grid-cols-1 gap-2.5 border-b border-slate-100 p-4 sm:grid-cols-2 lg:grid-cols-5">
                    <input
                        type="date"
                        value={selectedDate}
                        onChange={(e) => setSelectedDate(e.target.value)}
                        className={inputClass}
                    />
                    <select value={officeId} onChange={(e) => setOfficeId(e.target.value)} className={inputClass}>
                        <option value="">Semua Kantor</option>
                        {options.offices.map((o) => (
                            <option key={o.id} value={o.id}>{o.name}</option>
                        ))}
                    </select>
                    <select value={regionId} onChange={(e) => setRegionId(e.target.value)} className={inputClass}>
                        <option value="">Semua Wilayah</option>
                        {options.regions.map((r) => (
                            <option key={r.id} value={r.id}>{r.name}</option>
                        ))}
                    </select>
                    <select value={siteId} onChange={(e) => setSiteId(e.target.value)} className={inputClass}>
                        <option value="">Semua Site</option>
                        {options.sites.map((s) => (
                            <option key={s.id} value={s.id}>{s.name}</option>
                        ))}
                    </select>
                    <Button type="submit" variant="secondary">Terapkan Filter</Button>
                </form>

                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-slate-100 text-[13px]">
                        <thead className="bg-slate-50/70 text-left text-[11.5px] font-semibold tracking-wider text-slate-500 uppercase">
                            <tr>
                                <th className="px-5 py-3">Karyawan</th>
                                <th className="px-5 py-3">Site / Wilayah</th>
                                <th className="px-5 py-3">Jadwal Shift</th>
                                <th className="px-5 py-3">Masuk</th>
                                <th className="px-5 py-3">Pulang</th>
                                <th className="px-5 py-3">Status Harian</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100 bg-white">
                            {rows.map((row) => (
                                <tr key={row.employee_id} className="hover:bg-slate-50/60">
                                    <td className="px-5 py-3.5">
                                        <p className="font-semibold text-slate-900">{row.full_name}</p>
                                        <p className="font-mono text-[11.5px] text-slate-500">{row.employee_number}</p>
                                    </td>
                                    <td className="px-5 py-3.5">
                                        <p className="font-medium text-slate-800">{row.site_name}</p>
                                        <p className="text-[11.5px] text-slate-500">{row.region_name}</p>
                                    </td>
                                    <td className="px-5 py-3.5 whitespace-nowrap text-slate-600">{row.shift_label}</td>
                                    <td className="px-5 py-3.5 whitespace-nowrap font-mono text-[12px] tabular-nums">
                                        {row.clock_in ? (
                                            <div className="flex items-center gap-1.5">
                                                <span>{row.clock_in.client_recorded_at.slice(11, 16)}</span>
                                                <button
                                                    type="button"
                                                    onClick={() => setReviewTarget({ ...row.clock_in!, employee_name: row.full_name, employee_number: row.employee_number, site_name: row.site_name })}
                                                    className="text-[#0f766e] hover:underline"
                                                >
                                                    Selfie
                                                </button>
                                            </div>
                                        ) : (
                                            <span className="text-slate-300">—</span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3.5 whitespace-nowrap font-mono text-[12px] tabular-nums">
                                        {row.clock_out ? (
                                            <span>{row.clock_out.client_recorded_at.slice(11, 16)}</span>
                                        ) : (
                                            <span className="text-slate-300">—</span>
                                        )}
                                    </td>
                                    <td className="px-5 py-3.5 whitespace-nowrap">
                                        <div className="flex items-center gap-1.5">
                                            <Badge tone={dailyTone(row.daily_status)}>
                                                {row.daily_status.replace(/_/g, ' ')}
                                            </Badge>
                                            {row.needs_review && (
                                                <Badge tone="warning">Tinjau</Badge>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </Card>

            <Modal
                open={reviewTarget !== null}
                onClose={() => setReviewTarget(null)}
                title={reviewTarget ? `Tinjauan Absensi — ${reviewTarget.employee_name ?? ''}` : ''}
                description={reviewTarget ? `${reviewTarget.site_name ?? ''} · ${reviewTarget.client_recorded_at}` : undefined}
                maxWidth="xl"
            >
                {reviewTarget && (
                    <div className="space-y-4">
                        <div className="flex min-h-[180px] items-center justify-center overflow-hidden rounded-xl border border-slate-200 bg-slate-900">
                            <img
                                src={reviewTarget.selfie_url}
                                alt="Foto selfie absensi privat"
                                className="mx-auto max-h-72 object-contain"
                            />
                        </div>

                        <div className="grid grid-cols-2 gap-3 rounded-xl bg-slate-50 p-3.5 text-[12.5px]">
                            <div>
                                <p className="text-slate-500">Koordinat GPS</p>
                                <p className="font-mono text-slate-900">
                                    {reviewTarget.latitude.toFixed(6)}, {reviewTarget.longitude.toFixed(6)}
                                </p>
                            </div>
                            <div>
                                <p className="text-slate-500">Jarak vs Radius</p>
                                <p className="font-semibold text-slate-900 tabular-nums">
                                    {reviewTarget.distance_meters ?? '—'} m / {reviewTarget.geofence_radius_meters ?? '—'} m
                                </p>
                            </div>
                        </div>

                        {reviewTarget.fake_gps_reasons?.length > 0 && (
                            <div className="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-[12.5px] text-rose-900">
                                <p className="font-semibold">Indikasi Lokasi Palsu:</p>
                                <ul className="mt-1 list-inside list-disc space-y-0.5">
                                    {reviewTarget.fake_gps_reasons.map((reason, i) => (
                                        <li key={i}>{reason}</li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {canReview && reviewTarget.review_status === 'menunggu_tinjauan' && (
                            <>
                                <Field label="Catatan Tinjauan">
                                    <textarea
                                        rows={2}
                                        value={reviewNotes}
                                        onChange={(e) => setReviewNotes(e.target.value)}
                                        placeholder="Tuliskan hasil verifikasi..."
                                        className={inputClass}
                                    />
                                </Field>
                                <div className="flex justify-end gap-2 pt-2">
                                    <Button variant="danger" disabled={processingReview} onClick={() => submitReview('ditolak')}>
                                        Tolak Absensi
                                    </Button>
                                    <Button disabled={processingReview} onClick={() => submitReview('diterima')}>
                                        <CheckCircle2 className="h-4 w-4" />
                                        Terima Absensi
                                    </Button>
                                </div>
                            </>
                        )}
                    </div>
                )}
            </Modal>
        </AppLayout>
    );
}
