import { useEffect, useState } from 'react';
import { Link } from '@inertiajs/react';
import { CheckCircle2, FileText, RotateCcw, X } from 'lucide-react';

const BARCODE_WEIGHTS = [
    2, 1, 1, 3, 1, 2, 1, 1, 2, 3, 1, 1, 2, 1, 3, 1, 2, 1, 1, 2, 1, 3, 1, 2, 2, 1, 1, 2, 1, 3, 1,
    1, 2, 1, 2,
];

/**
 * Komponen mesin cetak struk thermal bergaya POS hardware taktil (mobile-first, pure CSS).
 * Terdiri dari bodi mesin dengan layar OLED status transaksi, tombol fisik cetak ulang/invoice,
 * celah keluar kertas, dan kertas thermal bergerigi yang meluncur via GPU transform.
 */
export function ReceiptPrinter({
    orderReference = '',
    eventTitle = '',
    eventDate = '',
    eventLocation = '',
    buyerName = '',
    paymentMethod = 'Terverifikasi',
    paidAt = '',
    items = [],
    totalFormatted = 'Rp0',
    totalTickets = 1,
    invoiceHref = null,
    onDismiss = null,
    className = '',
}) {
    const [printRun, setPrintRun] = useState(1);
    const [isPrinting, setIsPrinting] = useState(true);

    useEffect(() => {
        setIsPrinting(true);
        const timer = window.setTimeout(() => {
            setIsPrinting(false);
        }, 1250);

        return () => window.clearTimeout(timer);
    }, [printRun]);

    const handleReplay = () => {
        setPrintRun((prev) => prev + 1);
    };

    const primaryItem = items[0];
    const screenSubtitle =
        items.length > 1
            ? `${totalTickets} tiket (${items.length} kategori)`
            : primaryItem
              ? `${primaryItem.quantity}x ${primaryItem.label}`
              : `${totalTickets} tiket`;

    return (
        <section
            aria-label="Struk Pembayaran Resmi"
            className={`mx-auto w-full max-w-[400px] ${className}`}
        >
            {/* Bodi Mesin Terminal POS (disembunyikan saat mode cetak kertas A4) */}
            <div className="print:hidden hajirin-printer-chassis relative z-10 rounded-[24px] p-4 pb-3.5 text-white ring-1 ring-slate-900/60">
                {/* Dek Atas: Monogram Hardware & Tombol Fisik */}
                <div className="flex items-center justify-between gap-2 pb-3.5">
                    <div className="flex items-center gap-2.5 min-w-0">
                        <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-white/[0.07] ring-1 ring-white/10">
                            <img
                                src="/hajirin_icon.svg"
                                alt=""
                                aria-hidden="true"
                                className="size-4.5 brightness-0 invert opacity-90"
                            />
                        </div>
                        <span className="font-mono text-[11px] font-semibold tracking-[0.14em] text-slate-300 uppercase truncate">
                            HAJIRIN POS
                        </span>
                    </div>

                    <div className="flex items-center gap-1.5 shrink-0">
                        <button
                            type="button"
                            onClick={handleReplay}
                            title="Cetak ulang animasi struk"
                            className="hajirin-printer-key inline-flex h-8 items-center gap-1.5 rounded-lg border border-white/10 px-2.5 text-[11px] font-medium text-slate-100 transition cursor-pointer"
                        >
                            <RotateCcw className="size-3.5 text-slate-300" aria-hidden="true" />
                            <span>Cetak Ulang</span>
                        </button>

                        {invoiceHref && (
                            <Link
                                href={invoiceHref}
                                title="Buka invoice resmi"
                                className="hajirin-printer-key inline-flex h-8 items-center gap-1.5 rounded-lg border border-white/10 px-2.5 text-[11px] font-medium text-slate-100 transition"
                            >
                                <FileText className="size-3.5 text-slate-300" aria-hidden="true" />
                                <span className="hidden xs:inline sm:inline">Invoice</span>
                            </Link>
                        )}

                        {onDismiss && (
                            <button
                                type="button"
                                onClick={onDismiss}
                                aria-label="Tutup struk pembayaran"
                                title="Tutup struk"
                                className="hajirin-printer-key inline-flex size-8 items-center justify-center rounded-lg border border-white/10 text-slate-300 hover:text-white transition cursor-pointer"
                            >
                                <X className="size-3.5" aria-hidden="true" />
                            </button>
                        )}
                    </div>
                </div>

                {/* Layar OLED Status Transaksi */}
                <div className="hajirin-printer-screen rounded-[14px] border border-white/[0.07] px-4 py-3.5 space-y-3.5">
                    <div className="flex items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="text-[13px] font-semibold text-white leading-snug line-clamp-1">
                                {eventTitle}
                            </p>
                            <p className="mt-0.5 text-[11px] text-slate-400 truncate">
                                {screenSubtitle}
                            </p>
                        </div>

                        <div className="shrink-0 text-right">
                            <p className="text-[10px] font-medium text-slate-400">Total</p>
                            <p className="text-base font-bold tracking-tight text-white tabular-nums leading-tight mt-0.5">
                                {totalFormatted}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center justify-between gap-2 pt-2.5 border-t border-white/[0.07]">
                        <div className="flex items-center gap-2">
                            {isPrinting ? (
                                <>
                                    <span
                                        aria-hidden="true"
                                        className="inline-block size-2 rounded-full bg-blue-400 animate-pulse shadow-[0_0_8px_rgba(96,165,250,0.9)]"
                                    />
                                    <span className="text-xs font-medium text-slate-200">
                                        Mencetak struk...
                                    </span>
                                </>
                            ) : (
                                <>
                                    <CheckCircle2
                                        className="size-4 text-emerald-400 shrink-0"
                                        aria-hidden="true"
                                    />
                                    <span className="text-xs font-medium text-slate-100">
                                        Pembayaran selesai
                                    </span>
                                </>
                            )}
                        </div>

                        <span className="font-mono text-[10px] text-slate-400 truncate max-w-[140px]">
                            {paymentMethod}
                        </span>
                    </div>
                </div>

                {/* Celah Keluar Kertas Thermal */}
                <div className="pt-3.5 px-1">
                    <div
                        aria-hidden="true"
                        className="hajirin-printer-slot h-2.5 w-full rounded-full"
                    />
                </div>
            </div>

            {/* Jalur Keluar Kertas Thermal (di bawah bibir celah mesin) */}
            <div className="-mt-[13px] mx-5 sm:mx-6 overflow-hidden pb-6 print:m-0 print:overflow-visible print:pb-0">
                <div
                    key={printRun}
                    className="hajirin-receipt-paper border-x border-slate-200/70 print:border print:shadow-none"
                >
                    {/* Bayangan realistis bibir celah printer menimpa bagian atas kertas */}
                    <div
                        aria-hidden="true"
                        className="h-6 w-full bg-gradient-to-b from-slate-950/22 via-slate-900/6 to-transparent print:hidden"
                    />

                    <div className="px-6 pt-1 pb-6 space-y-4">
                        {/* Identitas Minimalis Struk (tanpa pill/badge) */}
                        <div className="flex flex-col items-center text-center space-y-1.5">
                            <div className="flex size-10 items-center justify-center rounded-lg bg-navy text-white shadow-xs">
                                <img
                                    src="/hajirin_icon.svg"
                                    alt="Hajirin"
                                    className="size-5 brightness-0 invert"
                                />
                            </div>
                            <p className="font-mono text-[10px] tracking-[0.2em] text-slate-400 uppercase pt-0.5">
                                Bukti Pembayaran Resmi
                            </p>
                        </div>

                        <div className="border-t border-dashed border-slate-300/90" />

                        {/* Item & Detail Acara */}
                        <div className="space-y-2.5">
                            <div className="space-y-1.5 font-mono text-[11px]">
                                {items.map((item, idx) => (
                                    <div
                                        key={`${item.label}-${idx}`}
                                        className="flex items-start justify-between gap-3"
                                    >
                                        <span className="font-semibold uppercase tracking-tight text-slate-900 min-w-0">
                                            {item.quantity}x {item.label}
                                        </span>
                                        <span className="shrink-0 font-medium text-slate-900 tabular-nums">
                                            {item.amount}
                                        </span>
                                    </div>
                                ))}
                            </div>

                            <div className="space-y-0.5">
                                <p className="font-mono text-[11px] text-slate-600 leading-snug">
                                    {eventTitle}
                                </p>
                                {(eventDate || eventLocation) && (
                                    <p className="font-mono text-[10px] text-slate-400 leading-relaxed">
                                        {[eventDate, eventLocation].filter(Boolean).join(' • ')}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="border-t border-dashed border-slate-300/90" />

                        {/* Rincian Subtotal & Total Bayar */}
                        <div className="space-y-1.5 font-mono text-[11px]">
                            <div className="flex items-center justify-between text-slate-500">
                                <span>Subtotal ({totalTickets} tiket)</span>
                                <span className="tabular-nums">{totalFormatted}</span>
                            </div>
                            <div className="flex items-center justify-between text-slate-500">
                                <span>Biaya Layanan</span>
                                <span className="tabular-nums">Rp0</span>
                            </div>
                            <div className="flex items-baseline justify-between gap-2 pt-2.5 text-slate-900">
                                <span className="text-xs font-bold uppercase tracking-wider">
                                    Total Bayar
                                </span>
                                <span className="text-[17px] font-bold tracking-tight tabular-nums">
                                    {totalFormatted}
                                </span>
                            </div>
                        </div>

                        <div className="border-t border-dashed border-slate-200 pt-3.5" />

                        {/* Metadata Transaksi */}
                        <dl className="space-y-1.5 font-mono text-[10.5px]">
                            <div className="flex items-start justify-between gap-3">
                                <dt className="text-slate-400 shrink-0">Order</dt>
                                <dd className="font-medium text-slate-700 text-right break-all">
                                    {orderReference}
                                </dd>
                            </div>
                            {paymentMethod && (
                                <div className="flex items-start justify-between gap-3">
                                    <dt className="text-slate-400 shrink-0">Metode</dt>
                                    <dd className="text-slate-700 text-right">{paymentMethod}</dd>
                                </div>
                            )}
                            {buyerName && (
                                <div className="flex items-start justify-between gap-3">
                                    <dt className="text-slate-400 shrink-0">Pemesan</dt>
                                    <dd className="text-slate-700 text-right truncate max-w-[190px]">
                                        {buyerName}
                                    </dd>
                                </div>
                            )}
                            {paidAt && paidAt !== '-' && (
                                <div className="flex items-start justify-between gap-3">
                                    <dt className="text-slate-400 shrink-0">Tanggal</dt>
                                    <dd className="text-slate-700 text-right tabular-nums">
                                        {paidAt}
                                    </dd>
                                </div>
                            )}
                        </dl>

                        {/* Barcode Thermal */}
                        <div className="pt-3 flex flex-col items-center gap-1.5">
                            <div
                                aria-hidden="true"
                                className="flex items-stretch justify-center gap-[2px] h-8"
                            >
                                {BARCODE_WEIGHTS.map((weight, i) => (
                                    <span
                                        key={i}
                                        className="bg-slate-900"
                                        style={{ width: `${weight}px` }}
                                    />
                                ))}
                            </div>
                            <p className="font-mono text-[9.5px] tracking-[0.22em] text-slate-400 uppercase text-center">
                                {orderReference}
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    );
}
