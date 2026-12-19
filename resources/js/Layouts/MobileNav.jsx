import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { Grid, LogOut, Menu, Settings, X } from 'react-feather';
import { menuUntuk } from '../lib/menu';
import { useBisa } from '../lib/ui';
import useGeserTutup from './useGeserTutup';
import TitikNotif, { useNotif } from '../Components/TitikNotif';

// Navbar bawah (mobile): semua menu Direksi yang boleh diakses, maksimal 4; tombol Menu berisi akun
const MAKS_UTAMA = 4;

export default function MobileNav() {
    const { url, props } = usePage();
    const notif = useNotif();
    const bisa = useBisa();
    const items = useMemo(() => menuUntuk(bisa).flatMap((g) => g.items), [props.auth]); // eslint-disable-line react-hooks/exhaustive-deps
    const primary = items.slice(0, MAKS_UTAMA);
    const lainnya = items.slice(MAKS_UTAMA);
    // Menu lainnya dikelompokkan per kategori sidebar (Keuangan, Approval, Laporan, ...); kategori tanpa menu tersisa disembunyikan
    const grupLainnya = useMemo(() => {
        const sisa = new Set(lainnya.map((i) => i.href));
        return menuUntuk(bisa)
            .map((g) => ({ title: g.title, items: g.items.flatMap((i) => i.children ?? [i]).filter((i) => sisa.has(i.href)) }))
            .filter((g) => g.items.length > 0);
    }, [props.auth]); // eslint-disable-line react-hooks/exhaustive-deps
    const path = url.split('?')[0];
    const isActive = (href) => path === href || path.startsWith(`${href}/`);
    const [open, setOpen] = useState(false);
    // Panel menu bisa ditutup dengan menggeser ke bawah
    const { panelRef, backdropRef, sentuh } = useGeserTutup(() => setOpen(false));

    // Tutup panel saat pindah halaman, tombol Esc, dan kunci scroll halaman selama terbuka
    useEffect(() => router.on('navigate', () => setOpen(false)), []);
    useEffect(() => {
        if (!open) return undefined;
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        document.addEventListener('keydown', onKey);
        document.body.style.overflow = 'hidden';
        return () => { document.removeEventListener('keydown', onKey); document.body.style.overflow = ''; };
    }, [open]);

    return (
        <>
            <nav className="mnav" aria-label="Navigasi utama">
                <div className="mnav-pill">
                    {primary.map((item) => (
                        <Link key={item.href} href={item.href} prefetch className={`mnav-item ${isActive(item.href) ? 'active' : ''}`} aria-label={item.title} aria-current={isActive(item.href) ? 'page' : undefined}>
                            <svg><use href={`/cuba/svg/sprite.svg#stroke-${item.icon}`} /></svg>
                            <span>{item.label}</span>
                            <TitikNotif jumlah={notif(item)} className="notif-dot-mnav" />
                        </Link>
                    ))}
                </div>
                <button type="button" className={`mnav-menu ${open ? 'active' : ''}`} onClick={() => setOpen(true)} aria-haspopup="dialog" aria-expanded={open}>
                    {/* Titik merah: ada item yang menunggu tindakan di menu lainnya */}
                    <TitikNotif jumlah={lainnya.reduce((n, i) => n + notif(i), 0)} className="notif-dot-menu" />
                    <Menu />
                    <span>Menu</span>
                </button>
            </nav>

            <div ref={backdropRef} className={`msheet-backdrop ${open ? 'show' : ''}`} onClick={() => setOpen(false)} aria-hidden="true" />
            <div ref={panelRef} className={`msheet ${open ? 'show' : ''}`} role="dialog" aria-modal="true" aria-label="Menu lainnya" aria-hidden={!open} {...sentuh}>
                <div className="msheet-handle" />
                <div className="msheet-head">
                    <h6>Menu Lainnya</h6>
                    <button type="button" className="msheet-close" onClick={() => setOpen(false)} aria-label="Tutup menu"><X size={18} /></button>
                </div>
                <div className="msheet-body">
                    {/* Dikelompokkan sesuai kategori di sidebar */}
                    {grupLainnya.map((grup) => (
                        <section key={grup.title}>
                            <div className="msheet-title">{grup.title}</div>
                            <div className="msheet-grid">
                                {grup.items.map((item) => (
                                    <Link key={item.href} href={item.href} prefetch className={`msheet-item ${isActive(item.href) ? 'active' : ''}`} tabIndex={open ? 0 : -1}>
                                        <span className="msheet-icon"><svg width="20" height="20"><use href={`/cuba/svg/sprite.svg#stroke-${item.icon}`} /></svg></span>
                                        <span>{item.title}</span>
                                        <TitikNotif jumlah={notif(item)} className="notif-dot-sheet" />
                                    </Link>
                                ))}
                            </div>
                        </section>
                    ))}
                    {/* Dropdown profil di header hanya terbuka lewat hover, jadi tidak terjangkau di layar sentuh */}
                    <section>
                        <div className="msheet-title">Akun</div>
                        <div className="msheet-grid">
                            <Link href="/pengaturan-akun" className={`msheet-item ${path === '/pengaturan-akun' ? 'active' : ''}`} tabIndex={open ? 0 : -1}>
                                <span className="msheet-icon"><Settings size={20} /></span>
                                <span>Pengaturan Akun</span>
                            </Link>
                            {props.ssoLauncher && (
                                <a href={props.ssoLauncher} className="msheet-item" tabIndex={open ? 0 : -1}>
                                    <span className="msheet-icon"><Grid size={20} /></span>
                                    <span>Aplikasi Lain</span>
                                </a>
                            )}
                            <Link href="/logout" method="post" as="button" className="msheet-item msheet-logout" tabIndex={open ? 0 : -1}>
                                <span className="msheet-icon"><LogOut size={20} /></span>
                                <span>Logout</span>
                            </Link>
                        </div>
                    </section>
                </div>
            </div>
        </>
    );
}
