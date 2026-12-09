import '../css/app.css';
import 'lenis/dist/lenis.css';
import './bootstrap';

import { createInertiaApp } from '@inertiajs/react';
import Lenis from 'lenis';
import { MotionConfig } from 'motion/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

/**
 * Smooth scroll global (Lenis). Dinonaktifkan otomatis bila pengguna memilih
 * "kurangi animasi" di sistem operasi. Area scroll bersarang (tabel, dropdown,
 * modal, sidebar) tetap memakai scroll bawaan browser (allowNestedScroll / data-lenis-prevent).
 */
if (typeof window !== 'undefined' && !window.__lenis) {
    const kurangiAnimasi = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    if (!kurangiAnimasi) {
        window.__lenis = new Lenis({
            autoRaf: true,
            duration: 1.05,
            easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
            smoothWheel: true,
            wheelMultiplier: 1,
            allowNestedScroll: true,
        });
    }
}

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <MotionConfig reducedMotion="user">
                <App {...props} />
            </MotionConfig>,
        );
    },
    progress: {
        color: '#4B5563',
    },
});
