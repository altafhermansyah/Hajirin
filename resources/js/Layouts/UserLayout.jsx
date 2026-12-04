import { useState } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Compass, Home, Ticket, UserRound } from 'lucide-react';
import Navbar from '../Components/Navbar';
import AuthModal from '../Components/Auth/AuthModal';
import CookieNotice from '../Components/CookieNotice';

export default function UserLayout({
    auth: authProp,
    activeLink = '',
    initialSearchQuery = '',
    onSearch = null,
    onOpenAuthModal = null,
    showBottomNav = true,
    showFooter = false,
    className = 'bg-white text-slate-900',
    children,
}) {
    const { url, props } = usePage();
    const auth = authProp ?? props.auth;
    const user = auth?.user;

    const [internalAuthOpen, setInternalAuthOpen] = useState(false);
    const [internalAuthView, setInternalAuthView] = useState('login');

    const openAuth = (view = 'login') => {
        if (onOpenAuthModal) {
            onOpenAuthModal(view);
            return;
        }
        setInternalAuthView(view);
        setInternalAuthOpen(true);
    };

    const currentPath = (url || '/').split('?')[0].split('#')[0];

    const userAccountUrl = user
        ? user.role === 'ADMIN'
            ? '/admin/dashboard'
            : user.role === 'EO'
              ? '/eo/dashboard'
              : '/dashboard'
        : '/dashboard';

    const isHomeActive = currentPath === '/';
    const isExploreActive =
        currentPath.startsWith('/kategori') ||
        currentPath.startsWith('/event-terdekat') ||
        currentPath.startsWith('/event/');
    const isTicketsActive = currentPath.startsWith('/my-tickets');
    const isAccountActive =
        currentPath === '/dashboard' ||
        currentPath.startsWith('/profile') ||
        currentPath.startsWith('/eo') ||
        currentPath.startsWith('/admin');

    const navItemClass = (active) =>
        `relative flex flex-col items-center justify-center gap-1 min-h-12 py-1.5 text-[11px] leading-none transition-[color,transform] duration-200 ease-out active:scale-92 focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand-blue cursor-pointer select-none ${
            active ? 'font-semibold text-brand-blue' : 'font-medium text-slate-500 hover:text-slate-900'
        }`;

    return (
        <div
            className={`min-h-dvh font-sans flex flex-col ${
                showBottomNav ? 'pb-16 sm:pb-0' : ''
            } ${className}`}
        >
            <div className="print:hidden">
                <Navbar
                    auth={auth}
                    activeLink={activeLink}
                    initialSearchQuery={initialSearchQuery}
                    onSearch={onSearch}
                    onOpenAuthModal={openAuth}
                />
            </div>

            <div key={currentPath} className="hajirin-page-enter flex-1 flex flex-col">
                {children}
            </div>

            {showFooter && (
                <footer className="print:hidden border-t border-slate-200 bg-white py-6 px-4 sm:px-8 text-xs text-slate-500 mt-auto">
                    <div className="max-w-7xl mx-auto flex flex-col sm:flex-row items-center justify-between gap-3">
                        <div className="flex items-center gap-2">
                            <img
                                src="/hajirin_icon.svg"
                                alt="Hajirin"
                                loading="lazy"
                                decoding="async"
                                className="h-5 w-auto"
                            />
                            <span className="font-semibold text-navy">HAJIRIN</span>
                            <span>- Platform Event &amp; Tiket Terpercaya</span>
                        </div>
                        <p>© 2026 Hajirin Indonesia. Seluruh hak cipta dilindungi.</p>
                    </div>
                </footer>
            )}

            {showBottomNav && (
                <nav
                    aria-label="Navigasi utama mobile"
                    className="hajirin-mobile-bottom-nav sm:hidden print:hidden fixed inset-x-0 bottom-0 z-30 border-t border-slate-200/90 bg-white/95 backdrop-blur-md pb-safe shadow-[0_-4px_16px_rgba(15,23,42,0.04)]"
                >
                    <div className="grid grid-cols-4">
                        <Link
                            href="/"
                            prefetch
                            viewTransition
                            aria-current={isHomeActive ? 'page' : undefined}
                            className={navItemClass(isHomeActive)}
                        >
                            {isHomeActive && (
                                <span
                                    aria-hidden="true"
                                    className="hajirin-nav-indicator absolute top-0 h-0.5 w-8 rounded-full bg-brand-blue"
                                />
                            )}
                            <span
                                className={`inline-flex items-center justify-center rounded-full px-3 py-0.5 transition-colors duration-200 ${
                                    isHomeActive ? 'bg-brand-blue/10' : ''
                                }`}
                            >
                                <Home className="size-5" aria-hidden="true" />
                            </span>
                            <span>Beranda</span>
                        </Link>

                        <Link
                            href="/kategori"
                            prefetch
                            viewTransition
                            aria-current={isExploreActive ? 'page' : undefined}
                            className={navItemClass(isExploreActive)}
                        >
                            {isExploreActive && (
                                <span
                                    aria-hidden="true"
                                    className="hajirin-nav-indicator absolute top-0 h-0.5 w-8 rounded-full bg-brand-blue"
                                />
                            )}
                            <span
                                className={`inline-flex items-center justify-center rounded-full px-3 py-0.5 transition-colors duration-200 ${
                                    isExploreActive ? 'bg-brand-blue/10' : ''
                                }`}
                            >
                                <Compass className="size-5" aria-hidden="true" />
                            </span>
                            <span>Jelajah</span>
                        </Link>

                        {user ? (
                            <Link
                                href="/my-tickets"
                                prefetch
                                viewTransition
                                aria-current={isTicketsActive ? 'page' : undefined}
                                className={navItemClass(isTicketsActive)}
                            >
                                {isTicketsActive && (
                                    <span
                                        aria-hidden="true"
                                        className="hajirin-nav-indicator absolute top-0 h-0.5 w-8 rounded-full bg-brand-blue"
                                    />
                                )}
                                <span
                                    className={`inline-flex items-center justify-center rounded-full px-3 py-0.5 transition-colors duration-200 ${
                                        isTicketsActive ? 'bg-brand-blue/10' : ''
                                    }`}
                                >
                                    <Ticket className="size-5" aria-hidden="true" />
                                </span>
                                <span>Tiket</span>
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={() => openAuth('login')}
                                className={navItemClass(false)}
                            >
                                <span
                                    className={`inline-flex items-center justify-center rounded-full px-3 py-0.5 transition-colors duration-200 ${
                                        isTicketsActive ? 'bg-brand-blue/10' : ''
                                    }`}
                                >
                                    <Ticket className="size-5" aria-hidden="true" />
                                </span>
                                <span>Tiket</span>
                            </button>
                        )}

                        {user ? (
                            <Link
                                href={userAccountUrl}
                                prefetch
                                viewTransition
                                aria-current={isAccountActive ? 'page' : undefined}
                                className={navItemClass(isAccountActive)}
                            >
                                {isAccountActive && (
                                    <span
                                        aria-hidden="true"
                                        className="hajirin-nav-indicator absolute top-0 h-0.5 w-8 rounded-full bg-brand-blue"
                                    />
                                )}
                                <span
                                    className={`inline-flex items-center justify-center rounded-full px-3 py-0.5 transition-colors duration-200 ${
                                        isAccountActive ? 'bg-brand-blue/10' : ''
                                    }`}
                                >
                                    <UserRound className="size-5" aria-hidden="true" />
                                </span>
                                <span>Akun</span>
                            </Link>
                        ) : (
                            <button
                                type="button"
                                onClick={() => openAuth('login')}
                                className={navItemClass(false)}
                            >
                                <UserRound className="size-5" aria-hidden="true" />
                                <span>Masuk</span>
                            </button>
                        )}
                    </div>
                </nav>
            )}

            <CookieNotice />

            {!user && !onOpenAuthModal && (
                <AuthModal
                    isOpen={internalAuthOpen}
                    onClose={() => setInternalAuthOpen(false)}
                    initialView={internalAuthView}
                />
            )}
        </div>
    );
}
