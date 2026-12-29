import { router } from '@inertiajs/react';
import { Bell, CheckCheck } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Badge, Button, Card, EmptyState, Pagination } from '@/Components/UI';
import type { Paginated } from '@/types';

interface NotificationItem {
    id: number;
    type: string;
    title: string;
    message: string;
    read_at: string | null;
    created_at: string;
}

export default function NotificationsIndex({
    notifications,
}: {
    notifications: Paginated<NotificationItem>;
}) {
    const hasUnread = notifications.data.some((n) => !n.read_at);

    return (
        <AppLayout
            title="Notifikasi In-App"
            subtitle="Pengingat absen, tinjauan lokasi, dan pemberitahuan persetujuan."
            actions={
                hasUnread ? (
                    <Button
                        size="sm"
                        variant="secondary"
                        onClick={() => router.post(route('notifications.read-all'))}
                    >
                        <CheckCheck className="h-4 w-4" />
                        Tandai Semua Dibaca
                    </Button>
                ) : undefined
            }
        >
            <Card>
                {notifications.data.length === 0 ? (
                    <EmptyState
                        icon={Bell}
                        title="Belum ada notifikasi"
                        description="Pengingat absen dan pemberitahuan persetujuan akan tampil di sini."
                    />
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {notifications.data.map((n) => (
                            <li
                                key={n.id}
                                className={`flex flex-col gap-2 px-5 py-4 sm:flex-row sm:items-center sm:justify-between ${
                                    n.read_at ? 'bg-white' : 'bg-teal-50/40'
                                }`}
                            >
                                <div className="min-w-0">
                                    <div className="flex items-center gap-2">
                                        {!n.read_at && <Badge tone="info">Baru</Badge>}
                                        <p className="text-[14px] font-semibold text-slate-900">{n.title}</p>
                                    </div>
                                    <p className="mt-1 text-[13px] text-slate-600">{n.message}</p>
                                    <p className="mt-1 font-mono text-[11.5px] text-slate-400">{n.created_at} WIB</p>
                                </div>
                                {!n.read_at && (
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        onClick={() => router.post(route('notifications.read', n.id))}
                                    >
                                        Tandai Dibaca
                                    </Button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination
                    links={notifications.links}
                    from={notifications.from}
                    to={notifications.to}
                    total={notifications.total}
                />
            </Card>
        </AppLayout>
    );
}
