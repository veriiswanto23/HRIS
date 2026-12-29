import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Download, FileText, Megaphone, Pin, Plus, Upload } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import {
    Badge,
    Button,
    Card,
    CardHeader,
    EmptyState,
    Field,
    Modal,
    inputClass,
} from '@/Components/UI';
import { formatDateId } from '@/lib/format';

interface AnnouncementRow {
    id: number;
    title: string;
    content: string;
    category: string;
    is_pinned: boolean;
    published_at: string;
    publisher?: { id: number; name: string };
}

interface CompanyDocumentRow {
    id: number;
    title: string;
    category: string;
    description?: string | null;
    file_name: string;
    file_size: number;
    created_at: string;
    uploader?: { id: number; name: string };
}

export default function AnnouncementsPage({
    announcements,
    documents,
    canManage,
}: {
    announcements: AnnouncementRow[];
    documents: CompanyDocumentRow[];
    canManage: boolean;
}) {
    const [annModal, setAnnModal] = useState(false);
    const [docModal, setDocModal] = useState(false);

    const annForm = useForm({
        title: '',
        category: 'pengumuman' as 'pengumuman' | 'peraturan' | 'kebijakan',
        content: '',
        is_pinned: false,
    });

    const docForm = useForm<{
        title: string;
        category: 'peraturan' | 'template_surat' | 'sop';
        description: string;
        file: File | null;
    }>({
        title: '',
        category: 'peraturan',
        description: '',
        file: null,
    });

    const formatBytes = (bytes: number) => {
        if (bytes < 1024) return `${bytes} B`;
        if (bytes < 1048576) return `${Math.round(bytes / 1024)} KB`;
        return `${(bytes / 1048576).toFixed(1)} MB`;
    };

    return (
        <AppLayout
            title="Pengumuman & Dokumen"
            subtitle="Informasi resmi HR, peraturan perusahaan, SOP, dan template surat internal."
            actions={
                canManage ? (
                    <div className="flex gap-2">
                        <Button size="sm" variant="secondary" onClick={() => setDocModal(true)}>
                            <Upload className="h-4 w-4" />
                            <span>Unggah Dokumen</span>
                        </Button>
                        <Button size="sm" onClick={() => setAnnModal(true)}>
                            <Plus className="h-4 w-4" />
                            <span>Buat Pengumuman</span>
                        </Button>
                    </div>
                ) : undefined
            }
        >
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
                {/* Daftar Pengumuman */}
                <div className="space-y-4 lg:col-span-2">
                    {announcements.length === 0 ? (
                        <Card>
                            <EmptyState
                                icon={Megaphone}
                                title="Belum ada pengumuman"
                                description="Pengumuman HR dan kebijakan terbaru akan tampil di sini."
                            />
                        </Card>
                    ) : (
                        announcements.map((ann) => (
                            <Card key={ann.id} className="p-5">
                                <div className="flex flex-wrap items-start justify-between gap-2">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            {ann.is_pinned && (
                                                <Pin className="h-3.5 w-3.5 text-teal-600" />
                                            )}
                                            <h3 className="text-[15.5px] font-bold text-slate-900">
                                                {ann.title}
                                            </h3>
                                        </div>
                                        <p className="mt-0.5 text-[12px] text-slate-500">
                                            Dipublikasikan {formatDateId(ann.published_at)} oleh{' '}
                                            {ann.publisher?.name || 'HR'}
                                        </p>
                                    </div>
                                    <Badge tone={ann.category === 'peraturan' ? 'brand' : 'info'}>
                                        {ann.category}
                                    </Badge>
                                </div>
                                <p className="mt-3 whitespace-pre-line text-[13.5px] leading-relaxed text-slate-700">
                                    {ann.content}
                                </p>
                            </Card>
                        ))
                    )}
                </div>

                {/* Dokumen Perusahaan */}
                <div>
                    <Card>
                        <CardHeader
                            title="Dokumen Perusahaan"
                            description="Disimpan di penyimpanan privat."
                        />
                        {documents.length === 0 ? (
                            <EmptyState
                                icon={FileText}
                                title="Belum ada dokumen"
                                description="SOP dan peraturan perusahaan yang diunggah HR akan tersedia di sini."
                            />
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {documents.map((doc) => (
                                    <li key={doc.id} className="p-4">
                                        <div className="flex items-start justify-between gap-2">
                                            <div className="min-w-0">
                                                <p className="truncate text-[13.5px] font-semibold text-slate-900">
                                                    {doc.title}
                                                </p>
                                                <p className="mt-0.5 text-[11.5px] text-slate-500">
                                                    {doc.category} · {formatBytes(doc.file_size)}
                                                </p>
                                                {doc.description && (
                                                    <p className="mt-1 text-[12px] text-slate-600">
                                                        {doc.description}
                                                    </p>
                                                )}
                                            </div>
                                            <a
                                                href={route('ess.documents.download', doc.id)}
                                                className="shrink-0 rounded-lg border border-slate-200 p-2 text-slate-600 hover:bg-slate-50 hover:text-[#0f2d3e]"
                                                title={`Unduh ${doc.file_name}`}
                                                aria-label={`Unduh ${doc.file_name}`}
                                            >
                                                <Download className="h-4 w-4" />
                                            </a>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                </div>
            </div>

            {/* Modal: Pengumuman */}
            <Modal open={annModal} onClose={() => setAnnModal(false)} title="Buat Pengumuman Baru">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        annForm.post(route('ess.announcements.store'), {
                            onSuccess: () => {
                                annForm.reset();
                                setAnnModal(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Judul" error={annForm.errors.title} required>
                        <input
                            type="text"
                            className={inputClass}
                            value={annForm.data.title}
                            onChange={(e) => annForm.setData('title', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Kategori" error={annForm.errors.category} required>
                        <select
                            className={inputClass}
                            value={annForm.data.category}
                            onChange={(e) =>
                                annForm.setData(
                                    'category',
                                    e.target.value as 'pengumuman' | 'peraturan' | 'kebijakan',
                                )
                            }
                        >
                            <option value="pengumuman">Pengumuman</option>
                            <option value="peraturan">Peraturan</option>
                            <option value="kebijakan">Kebijakan</option>
                        </select>
                    </Field>
                    <Field label="Isi Pengumuman" error={annForm.errors.content} required>
                        <textarea
                            rows={4}
                            className={inputClass}
                            value={annForm.data.content}
                            onChange={(e) => annForm.setData('content', e.target.value)}
                            required
                        />
                    </Field>
                    <label className="flex items-center gap-2 text-[13px] text-slate-700">
                        <input
                            type="checkbox"
                            className="h-4 w-4 rounded border-slate-300 text-[#0d9488]"
                            checked={annForm.data.is_pinned}
                            onChange={(e) => annForm.setData('is_pinned', e.target.checked)}
                        />
                        <span>Sematkan di bagian paling atas</span>
                    </label>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setAnnModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={annForm.processing}>
                            Publikasikan
                        </Button>
                    </div>
                </form>
            </Modal>

            {/* Modal: Dokumen */}
            <Modal open={docModal} onClose={() => setDocModal(false)} title="Unggah Dokumen Perusahaan">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        docForm.post(route('ess.documents.store'), {
                            forceFormData: true,
                            onSuccess: () => {
                                docForm.reset();
                                setDocModal(false);
                            },
                        });
                    }}
                    className="space-y-4"
                >
                    <Field label="Judul Dokumen" error={docForm.errors.title} required>
                        <input
                            type="text"
                            className={inputClass}
                            value={docForm.data.title}
                            onChange={(e) => docForm.setData('title', e.target.value)}
                            required
                        />
                    </Field>
                    <Field label="Kategori" error={docForm.errors.category} required>
                        <select
                            className={inputClass}
                            value={docForm.data.category}
                            onChange={(e) =>
                                docForm.setData(
                                    'category',
                                    e.target.value as 'peraturan' | 'template_surat' | 'sop',
                                )
                            }
                        >
                            <option value="peraturan">Peraturan Perusahaan</option>
                            <option value="sop">SOP Internal</option>
                            <option value="template_surat">Template Surat</option>
                        </select>
                    </Field>
                    <Field label="Deskripsi Singkat" error={docForm.errors.description}>
                        <input
                            type="text"
                            className={inputClass}
                            value={docForm.data.description}
                            onChange={(e) => docForm.setData('description', e.target.value)}
                        />
                    </Field>
                    <Field
                        label="File (PDF/DOCX/XLSX/PNG/JPG, maks 8 MB)"
                        error={docForm.errors.file}
                        required
                    >
                        <input
                            type="file"
                            className={inputClass}
                            accept=".pdf,.doc,.docx,.xlsx,.png,.jpg"
                            onChange={(e) => docForm.setData('file', e.target.files?.[0] ?? null)}
                            required
                        />
                    </Field>
                    <div className="flex justify-end gap-2 pt-2">
                        <Button variant="secondary" onClick={() => setDocModal(false)}>
                            Batal
                        </Button>
                        <Button type="submit" disabled={docForm.processing}>
                            Unggah
                        </Button>
                    </div>
                </form>
            </Modal>
        </AppLayout>
    );
}
