import { useCallback, useEffect, useRef } from 'react';
import { cn } from '../../lib/utils';

const ACCENT_BAR = {
    active: 'bg-brand-blue',
    warning: 'bg-amber-500',
    muted: 'bg-slate-300',
};

/**
 * Kartu e-tiket taktil dengan siluet sobekan perforasi (mobile vertikal, desktop horizontal)
 * serta efek 3D parallax tilt halus khusus desktop pointer (aman untuk scan QR di HP & cetak).
 */
export function TicketCard({
    tone = 'active',
    tiltEnabled = true,
    main,
    stub,
    className = '',
}) {
    const cardRef = useRef(null);
    const rafRef = useRef(null);
    const canTiltRef = useRef(false);

    useEffect(() => {
        if (typeof window === 'undefined' || !tiltEnabled) {
            canTiltRef.current = false;
            return undefined;
        }

        const pointerQuery = window.matchMedia('(hover: hover) and (pointer: fine)');
        const motionQuery = window.matchMedia('(prefers-reduced-motion: reduce)');

        const updateCapability = () => {
            canTiltRef.current = pointerQuery.matches && !motionQuery.matches;
        };

        updateCapability();
        pointerQuery.addEventListener?.('change', updateCapability);
        motionQuery.addEventListener?.('change', updateCapability);

        return () => {
            pointerQuery.removeEventListener?.('change', updateCapability);
            motionQuery.removeEventListener?.('change', updateCapability);
            if (rafRef.current) {
                cancelAnimationFrame(rafRef.current);
            }
        };
    }, [tiltEnabled]);

    const handlePointerMove = useCallback((event) => {
        if (!canTiltRef.current || !cardRef.current) return;

        const el = cardRef.current;
        const rect = el.getBoundingClientRect();
        if (rect.width === 0 || rect.height === 0) return;

        const px = Math.min(1, Math.max(0, (event.clientX - rect.left) / rect.width));
        const py = Math.min(1, Math.max(0, (event.clientY - rect.top) / rect.height));
        const rotateY = ((px - 0.5) * 6.2).toFixed(2);
        const rotateX = ((0.5 - py) * 4.4).toFixed(2);
        const sheenX = `${(px * 100).toFixed(1)}%`;
        const sheenY = `${(py * 100).toFixed(1)}%`;

        if (rafRef.current) cancelAnimationFrame(rafRef.current);
        rafRef.current = requestAnimationFrame(() => {
            el.dataset.tilting = 'true';
            el.style.setProperty('--rx', `${rotateX}deg`);
            el.style.setProperty('--ry', `${rotateY}deg`);
            el.style.setProperty('--sx', sheenX);
            el.style.setProperty('--sy', sheenY);
            el.style.setProperty('--sheen', '1');
        });
    }, []);

    const handlePointerLeave = useCallback(() => {
        if (!cardRef.current) return;
        if (rafRef.current) cancelAnimationFrame(rafRef.current);

        const el = cardRef.current;
        delete el.dataset.tilting;
        el.style.setProperty('--rx', '0deg');
        el.style.setProperty('--ry', '0deg');
        el.style.setProperty('--sheen', '0');
    }, []);

    const accentClass = ACCENT_BAR[tone] || ACCENT_BAR.active;

    return (
        <div className={cn('hajirin-ticket-stage break-inside-avoid', className)}>
            <article
                ref={cardRef}
                onPointerMove={handlePointerMove}
                onPointerLeave={handlePointerLeave}
                className="hajirin-ticket relative overflow-hidden rounded-2xl border border-slate-200/90 bg-white shadow-xs hover:border-slate-300 hover:shadow-md print:rounded-xl print:border-slate-300 print:shadow-none"
            >
                {/* Strip aksen atas khas tiket fisik */}
                <div className={cn('h-1.5 w-full', accentClass)} aria-hidden="true" />

                {/* Lapisan pantulan cahaya lembut saat hover di desktop */}
                <div
                    className="hajirin-ticket-sheen pointer-events-none absolute inset-0 z-10"
                    aria-hidden="true"
                />

                <div className="relative z-0 flex flex-col md:flex-row print:flex-row">
                    {/* Bagian Utama Tiket */}
                    <div className="flex-1 p-5 sm:p-6 print:p-5 flex flex-col justify-between space-y-5">
                        {main}
                    </div>

                    {/* Garis Perforasi + Lekukan Sobekan (Mobile: kiri/kanan, Desktop & Print: atas/bawah) */}
                    <div
                        className="relative flex items-center justify-center md:w-0 print:w-0"
                        aria-hidden="true"
                    >
                        {/* Garis putus-putus horizontal (mobile) & vertikal (desktop + print) */}
                        <div className="w-full border-t-2 border-dashed border-slate-200 md:h-full md:w-0 md:border-t-0 md:border-l-2 print:h-full print:w-0 print:border-t-0 print:border-l-2 print:border-slate-300" />

                        {/* Lekukan kiri & kanan untuk mobile */}
                        <span className="md:hidden print:hidden absolute -left-3.5 top-1/2 -translate-y-1/2 size-7 rounded-full bg-slate-50 border border-slate-200 shadow-inner" />
                        <span className="md:hidden print:hidden absolute -right-3.5 top-1/2 -translate-y-1/2 size-7 rounded-full bg-slate-50 border border-slate-200 shadow-inner" />

                        {/* Lekukan atas & bawah untuk desktop & print */}
                        <span className="hidden md:block print:block absolute -top-3.5 left-1/2 -translate-x-1/2 size-7 rounded-full bg-slate-50 border border-slate-200 shadow-inner print:bg-white print:border-slate-300 print:shadow-none" />
                        <span className="hidden md:block print:block absolute -bottom-3.5 left-1/2 -translate-x-1/2 size-7 rounded-full bg-slate-50 border border-slate-200 shadow-inner print:bg-white print:border-slate-300 print:shadow-none" />
                    </div>

                    {/* Stub Kanan / Bawah (QR Code & Kode Tiket) */}
                    <div className="w-full md:w-72 print:w-64 bg-slate-50/75 print:bg-slate-50 p-5 sm:p-6 print:p-5 flex flex-col items-center justify-center text-center space-y-3.5">
                        {stub}
                    </div>
                </div>
            </article>
        </div>
    );
}
