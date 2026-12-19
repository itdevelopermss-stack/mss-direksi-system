import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AppLayout from './Layouts/AppLayout';
import { pasangTabelHp } from './lib/tabelHp';
import '../css/app.css';

// Tiap halaman jadi chunk terpisah agar muatan awal ringan
const pages = import.meta.glob('./Pages/**/*.jsx');

// Aplikasi terpasang (PWA): daftarkan service worker, dan simpan tawaran instal dari browser sedini mungkin
// (event bisa datang sebelum React tampil) agar tombol "Pasang" di banner bisa memakainya.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    window.__tawaranPasang = event;
    window.dispatchEvent(new Event('mss:bisa-pasang'));
});

createInertiaApp({
    title: (title) => (title ? `${title} · MSS Direksi` : 'MSS Direksi'),
    resolve: async (name) => {
        const page = await pages[`./Pages/${name}.jsx`]();
        // Semua halaman memakai layout Cuba, kecuali yang menulis Page.layout = null (mis. Login)
        if (page.default.layout === undefined) page.default.layout = (p) => <AppLayout>{p}</AppLayout>;
        return page;
    },
    setup({ el, App, props }) {
        createRoot(el).render(<App {...props} />);
        // Tabel biasa tampil sebagai kartu di HP
        pasangTabelHp();
    },
    progress: {
        color: '#7366ff',
    },
});
