import { useEffect, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    CheckCircle2,
    Clock as ClockIcon,
    CloudOff,
    Loader2,
    MapPin,
    RefreshCw,
    Upload,
    Wifi,
    WifiOff,
} from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { SelfieCamera } from '@/Components/SelfieCamera';
import { Badge, Button, Card, CardHeader } from '@/Components/UI';
import {
    enqueueAttendance,
    listQueuedAttendance,
    syncQueuedAttendances,
    type QueuedAttendance,
} from '@/lib/offlineQueue';
import { formatDateId } from '@/lib/format';

interface SiteInfo {
    id: number;
    code: string;
    name: string;
    address: string;
    latitude: number;
    longitude: number;
    attendance_radius_meters: number;
}

interface RecordItem {
    id: number;
    work_date: string;
    type: 'clock_in' | 'clock_out';
    client_recorded_at: string;
    recorded_offline: boolean;
    distance_meters: number | null;
    is_within_radius: boolean;
    status: string;
    late_minutes: number;
    fake_gps_suspected: boolean;
    review_status: string;
    selfie_url: string;
}

function calcDistanceMeters(lat1: number, lon1: number, lat2: number, lon2: number): number {
    const R = 6371000;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) ** 2 +
        Math.cos((lat1 * Math.PI) / 180) *
            Math.cos((lat2 * Math.PI) / 180) *
            Math.sin(dLon / 2) ** 2;
    return Math.round(2 * R * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
}

function statusBadgeTone(status: string): 'success' | 'warning' | 'danger' | 'neutral' {
    if (status === 'tepat_waktu') return 'success';
    if (status === 'terlambat') return 'warning';
    if (status === 'di_luar_radius' || status === 'ditolak') return 'danger';
    return 'neutral';
}

export default function AttendanceClock({
    today,
    employee,
    activeSite,
    todayRoster,
    openOvernightClockIn,
    todayRecords,
    recentRecords,
}: {
    today: string;
    employee: { id: number; employee_number: string; full_name: string; position_name: string | null } | null;
    activeSite: SiteInfo | null;
    todayRoster: {
        id: number;
        is_day_off: boolean;
        shift_name: string | null;
        shift_code: string | null;
        start_time: string | null;
        end_time: string | null;
        late_tolerance_minutes: number | null;
        is_overnight: boolean;
    } | null;
    openOvernightClockIn: { work_date: string; clock_in_at: string; shift_name: string } | null;
    todayRecords: RecordItem[];
    recentRecords: RecordItem[];
}) {
    const [online, setOnline] = useState(typeof navigator !== 'undefined' ? navigator.onLine : true);
    const [nowClock, setNowClock] = useState('');
    const [gps, setGps] = useState<{ lat: number; lon: number; acc: number | null } | null>(null);
    const [gpsLoading, setGpsLoading] = useState(false);
    const [gpsError, setGpsError] = useState<string | null>(null);
    const [selfieFile, setSelfieFile] = useState<File | null>(null);
    const [selfiePreview, setSelfiePreview] = useState<string | null>(null);
    const [submitting, setSubmitting] = useState(false);
    const [feedback, setFeedback] = useState<{ tone: 'success' | 'warning' | 'error'; text: string } | null>(null);
    const [queue, setQueue] = useState<QueuedAttendance[]>([]);
    const [syncing, setSyncing] = useState(false);

    const hasClockInToday = todayRecords.some((r) => r.type === 'clock_in');
    const hasClockOutToday = todayRecords.some((r) => r.type === 'clock_out');

    const csrfToken = () =>
        document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const loadQueue = async () => {
        const items = await listQueuedAttendance().catch(() => []);
        setQueue(items);
    };

    const runSync = async () => {
        if (!navigator.onLine) return;
        const items = await listQueuedAttendance().catch(() => []);
        if (items.length === 0) return;

        setSyncing(true);
        const result = await syncQueuedAttendances(csrfToken(), route('attendance.store'));
        setSyncing(false);
        await loadQueue();

        if (result.synced > 0) {
            setFeedback({
                tone: 'success',
                text: `${result.synced} data absensi offline berhasil disinkronkan ke server.`,
            });
            router.reload({ only: ['todayRecords', 'recentRecords', 'openOvernightClockIn'] });
        } else if (result.failed > 0) {
            setFeedback({
                tone: 'warning',
                text: `${result.failed} data absensi belum berhasil disinkronkan.`,
            });
        }
    };

    useEffect(() => {
        const tick = () => {
            const d = new Date();
            setNowClock(
                d.toLocaleTimeString('id-ID', {
                    timeZone: 'Asia/Jakarta',
                    hour: '2-digit',
                    minute: '2-digit',
                    second: '2-digit',
                }),
            );
        };
        tick();
        const timer = setInterval(tick, 1000);

        const handleOnline = () => {
            setOnline(true);
            runSync();
        };
        const handleOffline = () => setOnline(false);

        window.addEventListener('online', handleOnline);
        window.addEventListener('offline', handleOffline);
        loadQueue();

        return () => {
            clearInterval(timer);
            window.removeEventListener('online', handleOnline);
            window.removeEventListener('offline', handleOffline);
        };
    }, []);

    const captureGps = () => {
        if (!navigator.geolocation) {
            setGpsError('Browser ini tidak mendukung GPS / geolokasi.');
            return;
        }
        setGpsLoading(true);
        setGpsError(null);
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                setGps({
                    lat: pos.coords.latitude,
                    lon: pos.coords.longitude,
                    acc: Number.isFinite(pos.coords.accuracy) ? pos.coords.accuracy : null,
                });
                setGpsLoading(false);
            },
            (err) => {
                setGpsError(
                    err.code === 1
                        ? 'Izin lokasi ditolak. Aktifkan izin GPS di browser HP Anda.'
                        : 'Gagal mengambil lokasi GPS. Pastikan sinyal GPS aktif.',
                );
                setGpsLoading(false);
            },
            { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 },
        );
    };

    const handleCameraCapture = (file: File, previewUrl: string) => {
        if (selfiePreview) {
            URL.revokeObjectURL(selfiePreview);
        }
        setSelfieFile(file);
        setSelfiePreview(previewUrl);
    };

    const handleClearSelfie = () => {
        if (selfiePreview) {
            URL.revokeObjectURL(selfiePreview);
        }
        setSelfieFile(null);
        setSelfiePreview(null);
    };

    const liveDistance =
        gps && activeSite
            ? calcDistanceMeters(gps.lat, gps.lon, activeSite.latitude, activeSite.longitude)
            : null;
    const isInsidePreview =
        liveDistance !== null && activeSite
            ? liveDistance <= activeSite.attendance_radius_meters
            : false;

    const submitAttendance = async (type: 'clock_in' | 'clock_out') => {
        setFeedback(null);

        if (!selfieFile) {
            setFeedback({ tone: 'error', text: 'Ambil foto selfie terlebih dahulu sebelum absen.' });
            return;
        }
        if (!gps) {
            setFeedback({ tone: 'error', text: 'Ambil koordinat GPS terlebih dahulu sebelum absen.' });
            return;
        }

        const uuid = crypto.randomUUID
            ? crypto.randomUUID()
            : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                  const r = (Math.random() * 16) | 0;
                  return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16);
              });

        const recordedAtIso = new Date().toISOString();

        // Jika offline, simpan langsung ke IndexedDB queue
        if (!navigator.onLine) {
            await enqueueAttendance({
                client_uuid: uuid,
                type,
                client_recorded_at: recordedAtIso,
                latitude: gps.lat,
                longitude: gps.lon,
                accuracy_meters: gps.acc,
                is_mock_location: false,
                device_info: navigator.userAgent.slice(0, 200),
                selfie_blob: selfieFile,
                selfie_name: selfieFile.name || 'selfie.jpg',
                site_name: activeSite?.name ?? null,
                sync_status: 'menunggu_sinkronisasi',
            });
            setSelfieFile(null);
            setSelfiePreview(null);
            await loadQueue();
            setFeedback({
                tone: 'warning',
                text: 'Sinyal offline: absensi disimpan di perangkat dengan status "Menunggu sinkronisasi".',
            });
            return;
        }

        setSubmitting(true);
        try {
            const form = new FormData();
            form.append('type', type);
            form.append('client_uuid', uuid);
            form.append('client_recorded_at', recordedAtIso);
            form.append('recorded_offline', '0');
            form.append('latitude', String(gps.lat));
            form.append('longitude', String(gps.lon));
            if (gps.acc !== null) form.append('accuracy_meters', String(gps.acc));
            form.append('is_mock_location', '0');
            form.append('device_info', navigator.userAgent.slice(0, 200));
            form.append('selfie', selfieFile);

            const res = await fetch(route('attendance.store'), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: form,
                credentials: 'same-origin',
            });

            const json = await res.json().catch(() => ({}));
            if (res.ok) {
                setFeedback({
                    tone: json.record?.review_status === 'menunggu_tinjauan' ? 'warning' : 'success',
                    text: json.message || 'Absensi berhasil dicatat.',
                });
                setSelfieFile(null);
                setSelfiePreview(null);
                router.reload({ only: ['todayRecords', 'recentRecords', 'openOvernightClockIn'] });
            } else {
                setFeedback({
                    tone: 'error',
                    text: json.message || 'Absensi gagal disimpan. Periksa kembali data Anda.',
                });
            }
        } catch {
            // Jaringan putus saat submit -> masukkan ke antrean offline!
            await enqueueAttendance({
                client_uuid: uuid,
                type,
                client_recorded_at: recordedAtIso,
                latitude: gps.lat,
                longitude: gps.lon,
                accuracy_meters: gps.acc,
                is_mock_location: false,
                device_info: navigator.userAgent.slice(0, 200),
                selfie_blob: selfieFile,
                selfie_name: selfieFile.name || 'selfie.jpg',
                site_name: activeSite?.name ?? null,
                sync_status: 'menunggu_sinkronisasi',
            });
            setSelfieFile(null);
            setSelfiePreview(null);
            await loadQueue();
            setFeedback({
                tone: 'warning',
                text: 'Koneksi terputus: absensi diamankan ke antrean lokal ("Menunggu sinkronisasi").',
            });
        } finally {
            setSubmitting(false);
        }
    };

    if (!employee) {
        return (
            <AppLayout title="Absensi Mandiri">
                <Card className="p-8 text-center text-[14px] text-slate-600">
                    Akun Anda belum terhubung dengan data kepegawaian.
                </Card>
            </AppLayout>
        );
    }

    return (
        <AppLayout
            title="Absensi"
            subtitle="Absen masuk dan pulang dengan selfie wajib, GPS geofencing, dan dukungan mode offline."
            actions={
                <Badge tone={online ? 'success' : 'warning'}>
                    {online ? <Wifi className="h-3 w-3" /> : <WifiOff className="h-3 w-3" />}
                    {online ? 'Online' : 'Offline'}
                </Badge>
            }
        >
            <div className="mx-auto max-w-2xl space-y-5">
                {/* Clock & Shift Card */}
                <Card className="overflow-hidden">
                    <div className="bg-[#0f2d3e] px-5 py-5 text-white">
                        <div className="flex items-start justify-between gap-3">
                            <div>
                                <p className="text-[12px] text-teal-300">{formatDateId(today)} · WIB</p>
                                <p className="mt-1 font-mono text-3xl font-bold tracking-tight tabular-nums">
                                    {nowClock || '--:--:--'}
                                </p>
                                <p className="mt-1 text-[13px] text-slate-300">
                                    {employee.full_name} ({employee.employee_number})
                                </p>
                            </div>
                            <div className="text-right">
                                {todayRoster ? (
                                    todayRoster.is_day_off ? (
                                        <Badge tone="neutral">Hari Libur</Badge>
                                    ) : (
                                        <>
                                            <Badge tone="brand" className="bg-teal-500/25 text-teal-100 ring-teal-400/30">
                                                {todayRoster.shift_code}
                                                {todayRoster.is_overnight ? ' (Malam)' : ''}
                                            </Badge>
                                            <p className="mt-1.5 font-mono text-[12.5px] text-slate-200 tabular-nums">
                                                {todayRoster.start_time} – {todayRoster.end_time}
                                            </p>
                                        </>
                                    )
                                ) : (
                                    <Badge tone="neutral">Tanpa Jadwal</Badge>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="flex items-start gap-3 px-5 py-4 text-[13px]">
                        <MapPin className="mt-0.5 h-4 w-4 shrink-0 text-[#0d9488]" />
                        <div className="min-w-0">
                            <p className="font-semibold text-slate-900">
                                {activeSite ? activeSite.name : 'Penempatan Kantor Pusat (tanpa titik GPS site)'}
                            </p>
                            {activeSite && (
                                <p className="text-[12px] text-slate-500">
                                    {activeSite.address} · Radius geofence:{' '}
                                    <span className="font-semibold text-slate-700">
                                        {activeSite.attendance_radius_meters} m
                                    </span>
                                </p>
                            )}
                        </div>
                    </div>
                </Card>

                {openOvernightClockIn && (
                    <div className="rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-[13px] text-sky-900">
                        Shift malam <strong>{openOvernightClockIn.shift_name}</strong> tanggal{' '}
                        <strong>{formatDateId(openOvernightClockIn.work_date)}</strong> (masuk {openOvernightClockIn.clock_in_at}) belum memiliki absen pulang. Tekan <strong>Absen Pulang</strong> untuk menutup shift malam tersebut sebagai 1 hari kerja.
                    </div>
                )}

                {feedback && (
                    <div
                        className={`rounded-xl border px-4 py-3 text-[13.5px] font-medium ${
                            feedback.tone === 'success'
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-900'
                                : feedback.tone === 'warning'
                                  ? 'border-amber-200 bg-amber-50 text-amber-900'
                                  : 'border-rose-200 bg-rose-50 text-rose-900'
                        }`}
                    >
                        {feedback.text}
                    </div>
                )}

                {/* Offline Queue Banner */}
                {queue.length > 0 && (
                    <Card className="border-amber-200 bg-amber-50/70">
                        <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                            <div className="flex items-center gap-2.5 text-[13px] text-amber-900">
                                <CloudOff className="h-4 w-4 text-amber-700" />
                                <span>
                                    <strong>{queue.length}</strong> absensi berada di antrean perangkat (
                                    <em>Menunggu sinkronisasi</em>).
                                </span>
                            </div>
                            <Button size="sm" variant="secondary" onClick={runSync} disabled={syncing || !online}>
                                <RefreshCw className={`h-3.5 w-3.5 ${syncing ? 'animate-spin' : ''}`} />
                                {syncing ? 'Menyinkronkan...' : 'Sinkronkan Sekarang'}
                            </Button>
                        </div>
                    </Card>
                )}

                {/* Form Absen */}
                <Card>
                    <CardHeader
                        title="Ambil Selfie &amp; Lokasi GPS"
                        description="Wajib mengambil foto selfie dan koordinat lokasi saat ini sebelum menekan tombol absen."
                    />
                    <div className="space-y-5 p-5">
                        {/* Live Camera Selfie */}
                        <SelfieCamera
                            preview={selfiePreview}
                            onCapture={handleCameraCapture}
                            onClear={handleClearSelfie}
                        />

                        {/* GPS Capture */}
                        <div className="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="min-w-0">
                                    <p className="text-[13px] font-semibold text-slate-800">Lokasi GPS Saat Ini</p>
                                    {gps ? (
                                        <p className="mt-0.5 font-mono text-[12px] text-slate-600 tabular-nums">
                                            {gps.lat.toFixed(6)}, {gps.lon.toFixed(6)}
                                            {gps.acc !== null ? ` (±${Math.round(gps.acc)} m)` : ''}
                                        </p>
                                    ) : (
                                        <p className="mt-0.5 text-[12px] text-slate-500">
                                            Belum diambil. Ketuk tombol untuk mendeteksi posisi.
                                        </p>
                                    )}
                                </div>
                                <Button
                                    size="sm"
                                    variant="secondary"
                                    className="w-full py-2.5 sm:w-auto sm:py-1.5"
                                    onClick={captureGps}
                                    disabled={gpsLoading}
                                >
                                    {gpsLoading ? (
                                        <Loader2 className="h-3.5 w-3.5 animate-spin" />
                                    ) : (
                                        <MapPin className="h-3.5 w-3.5" />
                                    )}
                                    {gps ? 'Perbarui GPS' : 'Ambil Lokasi GPS'}
                                </Button>
                            </div>
                            {gpsError && <p className="mt-2 text-[12px] font-medium text-rose-600">{gpsError}</p>}
                            {liveDistance !== null && activeSite && (
                                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-2.5 text-[12.5px]">
                                    <span className="text-slate-600">
                                        Jarak ke <strong>{activeSite.name}</strong>
                                    </span>
                                    <Badge tone={isInsidePreview ? 'success' : 'danger'}>
                                        {liveDistance} m · {isInsidePreview ? 'Dalam Radius' : 'Di Luar Radius'}
                                    </Badge>
                                </div>
                            )}
                        </div>

                        {/* Action Buttons */}
                        <div className="grid grid-cols-2 gap-3">
                            <Button
                                className="min-h-[50px] rounded-xl px-2.5 py-3 text-[13.5px] whitespace-nowrap sm:px-4 sm:text-[14.5px]"
                                disabled={submitting || hasClockInToday}
                                onClick={() => submitAttendance('clock_in')}
                            >
                                <CheckCircle2 className="h-4 w-4 shrink-0 sm:h-4.5 sm:w-4.5" />
                                {hasClockInToday ? 'Sudah Masuk' : submitting ? 'Mengirim...' : 'Absen Masuk'}
                            </Button>
                            <Button
                                variant="secondary"
                                className="min-h-[50px] rounded-xl px-2.5 py-3 text-[13.5px] whitespace-nowrap sm:px-4 sm:text-[14.5px]"
                                disabled={submitting || (!hasClockInToday && !openOvernightClockIn) || hasClockOutToday}
                                onClick={() => submitAttendance('clock_out')}
                            >
                                <Upload className="h-4 w-4 shrink-0 sm:h-4.5 sm:w-4.5" />
                                {hasClockOutToday ? 'Sudah Pulang' : 'Absen Pulang'}
                            </Button>
                        </div>
                    </div>
                </Card>

                {/* Riwayat Absensi Saya */}
                <Card>
                    <CardHeader title="Riwayat Absensi Terakhir" description="Catatan waktu asli (WIB) dan status validasi geofencing." />
                    {recentRecords.length === 0 ? (
                        <div className="px-5 py-8 text-center text-[13px] text-slate-500">
                            Belum ada riwayat absensi tercatat.
                        </div>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {recentRecords.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5 text-[13px]">
                                    <div>
                                        <p className="font-semibold text-slate-900">
                                            {r.type === 'clock_in' ? 'Absen Masuk' : 'Absen Pulang'} ·{' '}
                                            <span className="font-mono text-[12px] text-slate-600 tabular-nums">
                                                {r.client_recorded_at}
                                            </span>
                                        </p>
                                        <p className="mt-0.5 flex flex-wrap items-center gap-2 text-[12px] text-slate-500">
                                            <span>Tanggal kerja: {formatDateId(r.work_date)}</span>
                                            {r.distance_meters !== null && <span>· {r.distance_meters} m</span>}
                                            {r.recorded_offline && (
                                                <Badge tone="info">Offline Sync</Badge>
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        {r.review_status === 'menunggu_tinjauan' && (
                                            <Badge tone="warning">
                                                <ClockIcon className="h-3 w-3" />
                                                Ditinjau
                                            </Badge>
                                        )}
                                        <Badge tone={statusBadgeTone(r.status)}>
                                            {r.status.replace(/_/g, ' ')}
                                        </Badge>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
