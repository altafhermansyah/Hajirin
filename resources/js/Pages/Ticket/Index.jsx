import { Head, Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import UserLayout from '../../Layouts/UserLayout';
import { ArrowRight, ChevronRight, QrCode, Send, Ticket } from 'lucide-react';
import { Card } from '../../Components/ui/Card';
import { UnderlineTabs } from '../../Components/ui/UnderlineTabs';
import { FlashBanner } from '../../Components/ui/FlashBanner';
import { buttonClass } from '../../Components/ui/Button';

function getTicketStyle(ticket) {
    if (ticket.status === 'CANCELLED') {
        return {
            stubBg: 'bg-slate-400 text-white',
            ribbonBg: 'bg-rose-600 text-white',
            ribbonLabel: 'DIBATALKAN',
            muted: true,
        };
    }

    if (ticket.status === 'USED') {
        return {
            stubBg: 'bg-slate-500 text-white',
            ribbonBg: 'bg-slate-600 text-white',
            ribbonLabel: 'CHECK-IN',
            muted: true,
        };
    }

    if (ticket.isHistory) {
        return {
            stubBg: 'bg-slate-400 text-white',
            ribbonBg: 'bg-slate-500 text-white',
            ribbonLabel: 'SELESAI',
            muted: true,
        };
    }

    if (ticket.hasPendingTransfer) {
        return {
            stubBg: 'bg-amber-500 text-white',
            ribbonBg: 'bg-amber-500 text-white',
            ribbonLabel: 'TRANSFER',
            muted: false,
        };
    }

    return {
        stubBg: 'bg-brand-blue text-white',
        ribbonBg: 'bg-emerald-600 text-white',
        ribbonLabel: 'AKTIF',
        muted: false,
    };
}

function TicketListStub({ ticket }) {
    const style = getTicketStyle(ticket);

    return (
        <Link
            href={`/my-tickets/${ticket.orderReference}`}
            prefetch
            viewTransition
            className={`group relative flex overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-xs transition-[transform,box-shadow,border-color] duration-200 hover:border-slate-300 hover:shadow-md active:scale-[0.985] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-blue ${
                style.muted ? 'opacity-85 hover:opacity-100' : ''
            }`}
        >
            {/* Stub Kiri Berwarna (tanpa foto event, ringkas & cepat ala boarding pass) */}
            <div
                className={`relative flex w-[74px] sm:w-[84px] shrink-0 flex-col items-center justify-center gap-1 px-2 py-4 text-center select-none ${style.stubBg}`}
            >
                <QrCode className="size-5 opacity-90" aria-hidden="true" />
                <span className="text-base sm:text-lg font-bold leading-none tabular-nums">
                    {ticket.quantity}x
                </span>
                <span className="font-mono text-[9px] font-semibold tracking-widest uppercase opacity-85">
                    TIKET
                </span>
            </div>

            {/* Garis Perforasi Vertikal + Lekukan Sobekan Atas & Bawah */}
            <div className="relative flex w-0 items-center justify-center" aria-hidden="true">
                <div className="h-full border-l-2 border-dashed border-slate-200" />
                <span className="absolute -top-2.5 left-1/2 -translate-x-1/2 size-5 rounded-full bg-slate-50 border border-slate-200" />
                <span className="absolute -bottom-2.5 left-1/2 -translate-x-1/2 size-5 rounded-full bg-slate-50 border border-slate-200" />
            </div>

            {/* Area Utama Informasi Tiket */}
            <div className="relative flex flex-1 min-w-0 flex-col justify-between px-4 py-3.5 sm:px-5 sm:py-4">
                {/* Corner Status Tag di pojok kanan atas */}
                <span
                    className={`absolute top-0 right-0 rounded-bl-lg px-2.5 py-0.5 font-mono text-[10px] font-bold tracking-wider uppercase ${style.ribbonBg}`}
                >
                    {style.ribbonLabel}
                </span>

                <div className="space-y-1 pr-16 sm:pr-20">
                    <p className="text-[11px] font-medium text-slate-500 truncate tabular-nums">
                        {ticket.eventLocation} • {ticket.eventDateShort}
                    </p>
                    <h2 className="text-sm sm:text-base font-bold text-slate-900 leading-snug line-clamp-2 group-hover:text-brand-blue transition-colors">
                        {ticket.eventTitle}
                    </h2>
                </div>

                <div className="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                    <p className="text-slate-600 truncate min-w-0">
                        <span className="font-medium text-slate-800">{ticket.ticketType}</span>
                        {ticket.isTransferredIn && (
                            <span className="text-brand-blue font-medium"> • Transfer</span>
                        )}
                    </p>

                    <span className="inline-flex items-center gap-1 shrink-0 font-mono text-[11px] font-medium text-slate-500 group-hover:text-brand-blue transition-colors">
                        <span className="hidden xs:inline sm:inline">{ticket.orderReference}</span>
                        <ChevronRight
                            className="size-4 text-slate-400 group-hover:text-brand-blue group-hover:translate-x-0.5 transition-all"
                            aria-hidden="true"
                        />
                    </span>
                </div>
            </div>
        </Link>
    );
}

export default function TicketIndex({ auth, tickets = [], incomingTransfers = [] }) {
    const { flash } = usePage().props;
    const [activeTab, setActiveTab] = useState('aktif');

    const activeTickets = useMemo(() => tickets.filter((t) => !t.isHistory), [tickets]);
    const historyTickets = useMemo(() => tickets.filter((t) => t.isHistory), [tickets]);
    const visibleTickets = activeTab === 'aktif' ? activeTickets : historyTickets;

    const tabs = [
        { key: 'aktif', label: 'Tiket Aktif', shortLabel: 'Tiket Aktif', count: activeTickets.length },
        { key: 'riwayat', label: 'Riwayat Tiket', shortLabel: 'Riwayat', count: historyTickets.length },
    ];

    return (
        <>
            <Head title="Tiket Saya - Hajirin" />

            <UserLayout auth={auth} activeLink="tiket" className="bg-slate-50 text-slate-900">
                <main
                    id="main-content"
                    tabIndex={-1}
                    className="flex-1 max-w-4xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-8 space-y-6"
                >
                    {flash?.success && <FlashBanner tone="success" message={flash.success} />}
                    {flash?.error && <FlashBanner tone="error" message={flash.error} />}

                    {/* Header */}
                    <div>
                        <h1 className="text-xl sm:text-2xl font-semibold text-slate-900 tracking-tight">
                            Tiket Saya
                        </h1>
                        <p className="text-sm text-slate-500 mt-1">
                            Ketuk kartu tiket untuk menampilkan QR code siap pindai di gerbang masuk.
                        </p>
                    </div>

                    {/* Undangan Transfer Tiket Masuk */}
                    {incomingTransfers.length > 0 && (
                        <Card className="p-4 sm:p-5 border-blue-200 bg-blue-50/60 space-y-3">
                            <div className="flex items-center gap-2 text-sm font-semibold text-slate-900">
                                <Send className="size-4 text-brand-blue" aria-hidden="true" />
                                <span>
                                    Ada {incomingTransfers.length} Transfer E-Tiket Menunggu Klaim
                                </span>
                            </div>
                            <div className="space-y-2.5">
                                {incomingTransfers.map((tr) => (
                                    <div
                                        key={tr.id}
                                        className="rounded-xl border border-blue-200/80 bg-white p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
                                    >
                                        <div className="text-xs space-y-0.5">
                                            <p className="font-semibold text-slate-900">
                                                {tr.eventTitle}
                                            </p>
                                            <p className="text-slate-500">
                                                Dari <strong>{tr.senderName}</strong> · Berlaku hingga{' '}
                                                {tr.expiresAtFormatted}
                                            </p>
                                        </div>
                                        <Link
                                            href={`/ticket-transfers/${tr.token}`}
                                            className={buttonClass('primary', 'sm', 'shrink-0')}
                                        >
                                            <span>Klaim Tiket</span>
                                            <ArrowRight className="size-3.5" aria-hidden="true" />
                                        </Link>
                                    </div>
                                ))}
                            </div>
                        </Card>
                    )}

                    {/* Tab Tiket Aktif / Riwayat */}
                    <div className="border-b border-slate-200">
                        <UnderlineTabs
                            items={tabs}
                            activeKey={activeTab}
                            onChange={setActiveTab}
                            mobileGrid
                            className="border-b-0 sm:px-0"
                        />
                    </div>

                    {/* Daftar Kartu Tiket Perforasi */}
                    {visibleTickets.length > 0 ? (
                        <div key={activeTab} className="tab-enter grid grid-cols-1 gap-3.5 sm:gap-4">
                            {visibleTickets.map((ticket) => (
                                <TicketListStub
                                    key={ticket.id || ticket.orderReference}
                                    ticket={ticket}
                                />
                            ))}
                        </div>
                    ) : (
                        <Card className="p-10 text-center border-dashed">
                            <div className="mx-auto mb-3 flex size-12 items-center justify-center rounded-xl border border-slate-200 bg-slate-50 text-slate-500">
                                <Ticket className="size-6" aria-hidden="true" />
                            </div>
                            <h2 className="text-base font-semibold text-slate-900">
                                {activeTab === 'aktif'
                                    ? 'Belum Ada E-Tiket Aktif'
                                    : 'Belum Ada Riwayat Tiket'}
                            </h2>
                            <p className="text-xs text-slate-500 mt-1 max-w-sm mx-auto leading-relaxed">
                                {activeTab === 'aktif'
                                    ? 'Tiket dari acara yang berhasil kamu pesan atau terima via transfer akan tersimpan dan siap dipindai di sini.'
                                    : 'Tiket dari acara yang sudah selesai, sudah check-in, atau dibatalkan akan muncul di sini.'}
                            </p>
                            {activeTab === 'aktif' && (
                                <Link
                                    href="/kategori"
                                    viewTransition
                                    className={buttonClass('primary', 'md', 'mt-5')}
                                >
                                    <span>Jelajahi Event</span>
                                    <ArrowRight className="size-4" aria-hidden="true" />
                                </Link>
                            )}
                        </Card>
                    )}
                </main>
            </UserLayout>
        </>
    );
}
