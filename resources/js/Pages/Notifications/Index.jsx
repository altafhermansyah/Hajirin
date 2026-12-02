import React, { useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import UserLayout from '../../Layouts/UserLayout';
import EoLayout from '../../Layouts/EoLayout';
import AdminLayout from '../../Layouts/AdminLayout';
import { Pagination } from '../../Components/ui/Pagination';
import { buttonClass } from '../../Components/ui/Button';
import {
    AlertTriangle,
    ArrowUpRight,
    Bell,
    Building2,
    Check,
    CheckCheck,
    CheckCircle2,
    Clock,
    Megaphone,
    RotateCcw,
    Ticket,
    XCircle,
} from 'lucide-react';

const NOTIFICATION_TYPE_META = {
    PAYMENT_SUCCESS: {
        label: 'Pembayaran Berhasil',
        icon: Ticket,
        tone: 'bg-emerald-50 text-emerald-600',
    },
    PAYMENT_FAILED: {
        label: 'Pembayaran Gagal',
        icon: XCircle,
        tone: 'bg-rose-50 text-rose-600',
    },
    TICKET_AVAILABLE: {
        label: 'E-Tiket Tersedia',
        icon: Ticket,
        tone: 'bg-emerald-50 text-emerald-600',
    },
    EVENT_UPDATED: {
        label: 'Pengumuman Event',
        icon: Megaphone,
        tone: 'bg-blue-50 text-blue-600',
    },
    EO_APPLICATION_UPDATED: {
        label: 'Status Pengajuan EO',
        icon: Building2,
        tone: 'bg-blue-50 text-blue-600',
    },
    EVENT_APPROVED: {
        label: 'Event Disetujui',
        icon: CheckCircle2,
        tone: 'bg-emerald-50 text-emerald-600',
    },
    EVENT_REJECTED: {
        label: 'Event Ditolak',
        icon: XCircle,
        tone: 'bg-rose-50 text-rose-600',
    },
    EVENT_CANCELLED: {
        label: 'Event Dibatalkan',
        icon: AlertTriangle,
        tone: 'bg-amber-50 text-amber-600',
    },
    REFUND_UPDATED: {
        label: 'Status Refund',
        icon: RotateCcw,
        tone: 'bg-indigo-50 text-indigo-600',
    },
};

const DEFAULT_META = {
    label: 'Notifikasi',
    icon: Bell,
    tone: 'bg-slate-100 text-slate-600',
};

function isSafeActionUrl(url) {
    return typeof url === 'string' && url.startsWith('/') && !url.startsWith('//');
}

function RoleShell({ role, children }) {
    if (role === 'ADMIN') {
        return <AdminLayout title="Notifikasi">{children}</AdminLayout>;
    }
    if (role === 'EO') {
        return <EoLayout title="Notifikasi">{children}</EoLayout>;
    }
    return (
        <UserLayout>
            <Head title="Notifikasi | Hajirin" />
            <main className="mx-auto max-w-4xl px-4 py-6 sm:px-6 sm:py-8 space-y-5">
                {children}
            </main>
        </UserLayout>
    );
}

export default function NotificationsIndex({
    notificationsPage = { data: [], links: [], from: 0, to: 0, total: 0 },
    filter = 'all',
    stats = { total: 0, unread: 0 },
}) {
    const { auth } = usePage().props;
    const role = auth?.user?.role || 'USER';
    const [isMarkingAll, setIsMarkingAll] = useState(false);
    const [markingId, setMarkingId] = useState(null);

    const rows = notificationsPage?.data ?? [];

    const handleFilterChange = (nextFilter) => {
        if (nextFilter === filter) return;
        router.get(
            '/notifications',
            nextFilter === 'unread' ? { filter: 'unread' } : {},
            { preserveState: true, preserveScroll: true, replace: true }
        );
    };

    const handleMarkAllAsRead = () => {
        if (stats.unread === 0 || isMarkingAll) return;
        setIsMarkingAll(true);
        router.post(
            '/notifications/read-all',
            {},
            {
                preserveScroll: true,
                onFinish: () => setIsMarkingAll(false),
            }
        );
    };

    const handleMarkSingleAsRead = (id) => {
        if (markingId) return;
        setMarkingId(id);
        router.post(
            `/notifications/${id}/read`,
            { stay: true },
            {
                preserveScroll: true,
                onFinish: () => setMarkingId(null),
            }
        );
    };

    return (
        <RoleShell role={role}>
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 className="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                        Riwayat Notifikasi
                    </h1>
                    <p className="text-sm text-slate-500 mt-1">
                        Baca seluruh pembaruan transaksi, pengumuman event, dan status pengajuan secara lengkap.
                    </p>
                </div>

                {stats.unread > 0 && (
                    <button
                        type="button"
                        onClick={handleMarkAllAsRead}
                        disabled={isMarkingAll}
                        className={buttonClass('outline', 'md', 'shrink-0 self-start sm:self-auto')}
                    >
                        <CheckCheck className="size-4 text-brand-blue" aria-hidden="true" />
                        <span>{isMarkingAll ? 'Memproses...' : 'Tandai Semua Dibaca'}</span>
                    </button>
                )}
            </div>

            <div className="rounded-2xl border border-slate-200 bg-white overflow-hidden">
                <div className="flex items-center justify-between gap-3 border-b border-slate-200 px-5 pt-3">
                    <div className="flex items-center gap-5" role="tablist" aria-label="Filter notifikasi">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={filter === 'all'}
                            onClick={() => handleFilterChange('all')}
                            className={`pb-3 border-b-2 text-sm font-semibold transition cursor-pointer ${
                                filter === 'all'
                                    ? 'border-brand-blue text-brand-blue'
                                    : 'border-transparent text-slate-500 hover:text-slate-800'
                            }`}
                        >
                            Semua ({stats.total})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={filter === 'unread'}
                            onClick={() => handleFilterChange('unread')}
                            className={`pb-3 border-b-2 text-sm font-semibold transition cursor-pointer ${
                                filter === 'unread'
                                    ? 'border-brand-blue text-brand-blue'
                                    : 'border-transparent text-slate-500 hover:text-slate-800'
                            }`}
                        >
                            Belum Dibaca ({stats.unread})
                        </button>
                    </div>
                </div>

                {rows.length === 0 ? (
                    <div className="px-6 py-14 text-center">
                        <div className="mx-auto mb-3 flex size-12 items-center justify-center rounded-full bg-slate-100 text-slate-400">
                            <Bell className="size-5" aria-hidden="true" />
                        </div>
                        <p className="text-sm font-semibold text-slate-800">
                            {filter === 'unread'
                                ? 'Semua notifikasi sudah dibaca'
                                : 'Belum ada riwayat notifikasi'}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">
                            Pembaruan tiket, event, dan status pengajuan akun akan tercatat di sini.
                        </p>
                    </div>
                ) : (
                    <ul className="divide-y divide-slate-100">
                        {rows.map((item) => {
                            const meta = NOTIFICATION_TYPE_META[item.type] || DEFAULT_META;
                            const TypeIcon = meta.icon;
                            const hasLink = isSafeActionUrl(item.actionUrl);

                            return (
                                <li
                                    key={item.id}
                                    className={`px-5 py-4 transition ${
                                        item.isRead ? 'bg-white' : 'bg-blue-50/35'
                                    }`}
                                >
                                    <div className="flex items-start gap-3.5">
                                        <div
                                            className={`mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl ${meta.tone}`}
                                        >
                                            <TypeIcon className="size-4.5" aria-hidden="true" />
                                        </div>

                                        <div className="min-w-0 flex-1 space-y-1.5">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div className="flex items-center gap-2 min-w-0">
                                                    <span className="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                                        {meta.label}
                                                    </span>
                                                    {!item.isRead && (
                                                        <span className="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-blue-700">
                                                            Baru
                                                        </span>
                                                    )}
                                                </div>
                                                <span className="inline-flex items-center gap-1 text-xs text-slate-400">
                                                    <Clock className="size-3" aria-hidden="true" />
                                                    <span>{item.createdAtFormatted}</span>
                                                </span>
                                            </div>

                                            <h2 className="text-sm font-bold text-slate-900 leading-snug break-words">
                                                {item.title}
                                            </h2>

                                            <p className="text-sm text-slate-700 leading-relaxed whitespace-pre-line break-words">
                                                {item.message}
                                            </p>

                                            {(hasLink || !item.isRead) && (
                                                <div className="flex flex-wrap items-center gap-2 pt-1.5">
                                                    {hasLink && (
                                                        <Link
                                                            href={item.actionUrl}
                                                            onClick={() => {
                                                                if (!item.isRead) {
                                                                    router.post(
                                                                        `/notifications/${item.id}/read`,
                                                                        { stay: true },
                                                                        { preserveState: true, preserveScroll: true }
                                                                    );
                                                                }
                                                            }}
                                                            className={buttonClass('outline', 'sm')}
                                                        >
                                                            <span>Buka Halaman Terkait</span>
                                                            <ArrowUpRight className="size-3.5" aria-hidden="true" />
                                                        </Link>
                                                    )}
                                                    {!item.isRead && (
                                                        <button
                                                            type="button"
                                                            onClick={() => handleMarkSingleAsRead(item.id)}
                                                            disabled={markingId === item.id}
                                                            className="inline-flex h-8 items-center gap-1 rounded-lg px-2.5 text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 disabled:opacity-50 transition cursor-pointer"
                                                        >
                                                            <Check className="size-3.5" aria-hidden="true" />
                                                            <span>
                                                                {markingId === item.id ? 'Menyimpan...' : 'Tandai dibaca'}
                                                            </span>
                                                        </button>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                )}

                <Pagination
                    links={notificationsPage?.links}
                    from={notificationsPage?.from}
                    to={notificationsPage?.to}
                    total={notificationsPage?.total}
                    itemLabel="notifikasi"
                />
            </div>
        </RoleShell>
    );
}
