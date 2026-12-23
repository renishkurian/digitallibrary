import './bootstrap';
import '../css/app.css';

import { createRoot } from 'react-dom/client';
import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import AppLayout from '@/Layouts/AppLayout';
import AdminLayout from '@/Layouts/AdminLayout';
import AuthLayout from '@/Layouts/AuthLayout';

const layoutFor = (name) => {
    if (name.startsWith('Auth/')) return (page) => <AuthLayout>{page}</AuthLayout>;
    if (name.startsWith('Admin/')) return (page) => <AppLayout><AdminLayout>{page}</AdminLayout></AppLayout>;
    return (page) => <AppLayout>{page}</AppLayout>;
};

createInertiaApp({
    title: (title) => (title ? `${title} · ComicVault` : 'ComicVault'),
    resolve: async (name) => {
        const page = await resolvePageComponent(`./Pages/${name}.jsx`, import.meta.glob('./Pages/**/*.jsx'));
        page.default.layout ??= layoutFor(name);
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#ffc527', delay: 150 },
});
