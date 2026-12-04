import React from 'react';
import { createRoot } from 'react-dom/client';
import { createInertiaApp, router } from '@inertiajs/react';

const pages = import.meta.glob('./Pages/**/*.jsx');

function getPrimaryTabIndex(pathname) {
    if (pathname === '/') return 0;
    if (pathname.startsWith('/kategori') || pathname.startsWith('/event-terdekat')) return 1;
    if (pathname === '/my-tickets') return 2;
    if (pathname === '/dashboard') return 3;
    return -1;
}

if (typeof window !== 'undefined') {
    router.on('before', (event) => {
        const visit = event.detail?.visit;
        if (!visit || visit.method !== 'get') return;

        const currentIdx = getPrimaryTabIndex(window.location.pathname);
        const targetPath = visit.url?.pathname || '/';
        const targetIdx = getPrimaryTabIndex(targetPath);

        if (currentIdx !== -1 && targetIdx !== -1 && currentIdx !== targetIdx) {
            document.documentElement.dataset.navDir =
                targetIdx > currentIdx ? 'forward' : 'backward';
        } else {
            document.documentElement.dataset.navDir = 'fade';
        }
    });
}

createInertiaApp({
    resolve: (name) => pages[`./Pages/${name}.jsx`](),
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
});
