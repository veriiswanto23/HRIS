import { useCallback, useEffect, useRef, useState } from 'react';
import { Camera, RefreshCw, SwitchCamera, Upload, X } from 'lucide-react';
import { Button } from '@/Components/UI';

/**
 * Komponen kamera selfie langsung berbasis WebRTC (getUserMedia).
 * Tidak membuka galeri saat tombol "Ambil Foto Selfie" ditekan.
 * Fallback unggah file hanya muncul sebagai tautan alternatif bila kamera
 * diblokir / perangkat tidak mendukung / halaman dibuka tanpa HTTPS.
 */
export function SelfieCamera({
    preview,
    onCapture,
    onClear,
}: {
    preview: string | null;
    onCapture: (file: File, previewUrl: string) => void;
    onClear: () => void;
}) {
    const videoRef = useRef<HTMLVideoElement>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const fallbackInputRef = useRef<HTMLInputElement>(null);

    const [cameraOpen, setCameraOpen] = useState(false);
    const [starting, setStarting] = useState(false);
    const [facingMode, setFacingMode] = useState<'user' | 'environment'>('user');
    const [error, setError] = useState<string | null>(null);
    const [showFallbackUpload, setShowFallbackUpload] = useState(false);

    const stopStream = useCallback(() => {
        if (streamRef.current) {
            streamRef.current.getTracks().forEach((track) => track.stop());
            streamRef.current = null;
        }
        if (videoRef.current) {
            videoRef.current.srcObject = null;
        }
    }, []);

    useEffect(() => {
        return () => {
            stopStream();
        };
    }, [stopStream]);

    const startCamera = useCallback(
        async (mode: 'user' | 'environment' = facingMode) => {
            setError(null);
            setShowFallbackUpload(false);

            const isLocal =
                typeof window !== 'undefined' &&
                (window.location.hostname === 'localhost' ||
                    window.location.hostname === '127.0.0.1' ||
                    window.location.hostname === '[::1]');

            if (typeof window !== 'undefined' && !window.isSecureContext && !isLocal) {
                setError(
                    'Akses kamera langsung membutuhkan koneksi HTTPS atau localhost. Buka lewat HTTPS agar kamera depan bisa aktif langsung.',
                );
                setShowFallbackUpload(true);
                return;
            }

            if (typeof navigator === 'undefined' || !navigator.mediaDevices?.getUserMedia) {
                setError('Browser ini tidak mendukung akses kamera langsung.');
                setShowFallbackUpload(true);
                return;
            }

            stopStream();
            setStarting(true);
            setCameraOpen(true);

            try {
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: {
                        facingMode: { ideal: mode },
                        width: { ideal: 960 },
                        height: { ideal: 1280 },
                    },
                    audio: false,
                });

                streamRef.current = stream;
                setFacingMode(mode);

                if (videoRef.current) {
                    videoRef.current.srcObject = stream;
                    await videoRef.current.play().catch(() => {});
                }
            } catch (err) {
                stopStream();
                setCameraOpen(false);
                const name = (err as { name?: string })?.name ?? '';

                if (name === 'NotAllowedError' || name === 'PermissionDeniedError') {
                    setError(
                        'Izin kamera ditolak. Izinkan akses kamera pada ikon gembok / pengaturan browser Anda lalu coba lagi.',
                    );
                } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
                    setError('Kamera tidak ditemukan pada perangkat ini.');
                } else if (name === 'NotReadableError' || name === 'TrackStartError') {
                    setError('Kamera sedang dipakai oleh aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.');
                } else {
                    setError('Gagal membuka kamera. Pastikan perangkat memiliki kamera dan izin aktif.');
                }
                setShowFallbackUpload(true);
            } finally {
                setStarting(false);
            }
        },
        [facingMode, stopStream],
    );

    const handleCloseCamera = () => {
        stopStream();
        setCameraOpen(false);
    };

    const handleSwitchCamera = () => {
        const nextMode = facingMode === 'user' ? 'environment' : 'user';
        startCamera(nextMode);
    };

    const takeSnapshot = () => {
        const video = videoRef.current;
        if (!video || video.videoWidth === 0 || video.videoHeight === 0) {
            setError('Kamera belum siap. Tunggu sebentar lalu jepret lagi.');
            return;
        }

        const maxDim = 1280;
        const scale = Math.min(1, maxDim / Math.max(video.videoWidth, video.videoHeight));
        const width = Math.round(video.videoWidth * scale);
        const height = Math.round(video.videoHeight * scale);

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        // Cerminkan gambar kamera depan agar hasil foto natural seperti cermin
        if (facingMode === 'user') {
            ctx.translate(width, 0);
            ctx.scale(-1, 1);
        }
        ctx.drawImage(video, 0, 0, width, height);

        canvas.toBlob(
            (blob) => {
                if (!blob) {
                    setError('Gagal memproses foto dari kamera.');
                    return;
                }
                const file = new File([blob], `selfie-${Date.now()}.jpg`, {
                    type: 'image/jpeg',
                });
                const url = URL.createObjectURL(blob);
                stopStream();
                setCameraOpen(false);
                onCapture(file, url);
            },
            'image/jpeg',
            0.85,
        );
    };

    const handleFallbackFile = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];
        if (!file) return;
        const url = URL.createObjectURL(file);
        setError(null);
        onCapture(file, url);
        e.target.value = '';
    };

    return (
        <div className="space-y-3">
            {/* Hidden fallback file input — hanya dipanggil dari tautan alternatif saat kamera gagal */}
            <input
                ref={fallbackInputRef}
                type="file"
                accept="image/jpeg,image/png,image/webp"
                capture="user"
                onChange={handleFallbackFile}
                className="hidden"
            />

            {/* State 1: Live Camera Viewfinder */}
            {cameraOpen && (
                <div className="overflow-hidden rounded-2xl border border-slate-800 bg-slate-950 shadow-lg">
                    <div className="relative aspect-[3/4] w-full overflow-hidden bg-slate-950 sm:aspect-[4/3]">
                        <video
                            ref={videoRef}
                            autoPlay
                            playsInline
                            muted
                            className={`h-full w-full object-cover ${facingMode === 'user' ? '-scale-x-100' : ''}`}
                        />

                        {/* Panduan oval wajah */}
                        <div className="pointer-events-none absolute inset-0 flex items-center justify-center">
                            <div className="h-[62%] w-[58%] max-w-[240px] rounded-[50%] border-2 border-dashed border-white/65 shadow-[0_0_0_9999px_rgba(2,6,23,0.32)]" />
                        </div>

                        {/* Top bar kamera */}
                        <div className="absolute inset-x-0 top-0 flex items-center justify-between p-3">
                            <span className="rounded-full bg-slate-900/70 px-3 py-1 text-[11.5px] font-medium text-white backdrop-blur-sm">
                                {starting ? 'Membuka kamera...' : facingMode === 'user' ? 'Kamera Depan' : 'Kamera Belakang'}
                            </span>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={handleSwitchCamera}
                                    disabled={starting}
                                    className="flex h-9 w-9 items-center justify-center rounded-full bg-slate-900/70 text-white backdrop-blur-sm transition hover:bg-slate-900"
                                    title="Ganti kamera depan/belakang"
                                    aria-label="Ganti kamera"
                                >
                                    <SwitchCamera className="h-4 w-4" />
                                </button>
                                <button
                                    type="button"
                                    onClick={handleCloseCamera}
                                    className="flex h-9 w-9 items-center justify-center rounded-full bg-slate-900/70 text-white backdrop-blur-sm transition hover:bg-rose-600"
                                    title="Tutup kamera"
                                    aria-label="Tutup kamera"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        {/* Bottom shutter bar */}
                        <div className="absolute inset-x-0 bottom-0 flex flex-col items-center gap-2 bg-gradient-to-t from-slate-950/90 via-slate-950/40 to-transparent px-4 pt-8 pb-5">
                            <p className="text-[11.5px] font-medium text-white/90">
                                Posisikan wajah di dalam bingkai oval
                            </p>
                            <button
                                type="button"
                                onClick={takeSnapshot}
                                disabled={starting}
                                className="flex h-16 w-16 items-center justify-center rounded-full border-4 border-white bg-[#0d9488] text-white shadow-xl transition active:scale-95 disabled:opacity-50"
                                aria-label="Jepret foto selfie"
                            >
                                <Camera className="h-6 w-6" />
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* State 2: Hasil Pratinjau Foto */}
            {!cameraOpen && preview && (
                <div className="relative overflow-hidden rounded-2xl border border-slate-200 bg-slate-900">
                    <img
                        src={preview}
                        alt="Pratinjau selfie absensi"
                        className="mx-auto max-h-72 w-full object-cover"
                    />
                    <div className="absolute inset-x-0 bottom-0 flex items-center justify-between bg-gradient-to-t from-slate-950/85 to-transparent px-3 pt-6 pb-3">
                        <span className="text-[12px] font-medium text-emerald-300">
                            Foto siap dikirim
                        </span>
                        <div className="flex gap-2">
                            <button
                                type="button"
                                onClick={onClear}
                                className="inline-flex items-center gap-1 rounded-lg bg-slate-900/75 px-3 py-1.5 text-[12px] font-medium text-white backdrop-blur-sm hover:bg-slate-900"
                            >
                                <X className="h-3.5 w-3.5" />
                                Hapus
                            </button>
                            <button
                                type="button"
                                onClick={() => startCamera('user')}
                                className="inline-flex items-center gap-1 rounded-lg bg-[#0d9488] px-3 py-1.5 text-[12px] font-medium text-white shadow hover:bg-teal-700"
                            >
                                <RefreshCw className="h-3.5 w-3.5" />
                                Foto Ulang
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* State 3: Tombol Buka Kamera Langsung */}
            {!cameraOpen && !preview && (
                <button
                    type="button"
                    onClick={() => startCamera('user')}
                    className="flex w-full flex-col items-center justify-center rounded-2xl border-2 border-dashed border-teal-300 bg-teal-50/40 px-6 py-9 text-center transition-colors hover:border-[#0d9488] hover:bg-teal-50 active:scale-[0.99]"
                >
                    <div className="flex h-14 w-14 items-center justify-center rounded-full bg-[#0f2d3e] text-white shadow-md">
                        <Camera className="h-6 w-6" />
                    </div>
                    <span className="mt-3 text-[15px] font-bold text-slate-900">
                        Buka Kamera Selfie
                    </span>
                    <span className="mt-1 text-[12.5px] text-slate-500">
                        Mengaktifkan kamera depan langsung (bukan galeri)
                    </span>
                </button>
            )}

            {/* Pesan error kamera & opsi alternatif */}
            {error && (
                <div className="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-3 text-[12.5px] text-amber-900">
                    <p>{error}</p>
                    {showFallbackUpload && (
                        <div className="mt-2.5 flex flex-wrap gap-2">
                            <Button
                                size="sm"
                                variant="secondary"
                                onClick={() => startCamera(facingMode)}
                            >
                                <RefreshCw className="h-3.5 w-3.5" />
                                Coba Kamera Lagi
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => fallbackInputRef.current?.click()}
                            >
                                <Upload className="h-3.5 w-3.5" />
                                Gunakan Alternatif File
                            </Button>
                        </div>
                    )}
                </div>
            )}
        </div>
    );
}
