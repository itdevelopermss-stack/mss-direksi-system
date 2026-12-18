import { Link, router, usePage } from '@inertiajs/react';
import { useMemo } from 'react';
import { Grid as GridIcon, LogOut, Settings, X } from 'react-feather';
import { menuUntuk } from '../lib/menu';
import { useBisa } from '../lib/ui';
import Icon from '../Components/Icon';
import TitikNotif, { useNotif } from '../Components/TitikNotif';

export default function Sidebar({ closed, onToggle }) {
    const { url, props } = usePage();
    const notif = useNotif();
    const bisa = useBisa();
    const menu = useMemo(() => menuUntuk(bisa), [props.auth]); // eslint-disable-line react-hooks/exhaustive-deps
    const path = url.split('?')[0];
    const isActive = (href) => path === href || path.startsWith(`${href}/`);
    const closeOnMobile = () => window.innerWidth <= 991 && !closed && onToggle();

    return (
        <div className={`sidebar-wrapper ${closed ? 'close_icon' : ''}`} sidebar-layout="stroke-svg">
            <div>
                <div className="logo-wrapper">
                    <Link href="/" prefetch>
                        <img className="img-fluid for-light" src="/cuba/images/logo/logo.png" alt="MSS" />
                        <img className="img-fluid for-dark" src="/cuba/images/logo/logo_dark.png" alt="MSS" />
                    </Link>
                    <button type="button" className="back-btn sidebar-close" onClick={onToggle} aria-label="Tutup menu" title="Tutup menu"><X /></button>
                    <div className="toggle-sidebar" onClick={onToggle}><GridIcon className="status_toggle middle sidebar-toggle" /></div>
                </div>
                <div className="logo-icon-wrapper">
                    <Link href="/" prefetch><img className="img-fluid" src="/cuba/images/logo/logo-icon.png" alt="" /></Link>
                </div>
                <nav className="sidebar-main">
                    <div id="sidebar-menu">
                        <ul className="sidebar-links custom-scrollbar">
                            <li className="back-btn">
                                <div className="mobile-back text-end" onClick={onToggle}><span>Kembali</span><i className="fa fa-angle-right ps-2" /></div>
                            </li>
                            {menu.map((group) => [
                                <li className="sidebar-main-title" key={group.title}><div><h6>{group.title}</h6></div></li>,
                                ...group.items.map((item) => (
                                    <li className="sidebar-list" key={item.href}>
                                        <Link href={item.href} prefetch="hover" onClick={closeOnMobile} className={`sidebar-link sidebar-title link-nav ${isActive(item.href) ? 'active' : ''}`}>
                                            <Icon id={item.icon} />
                                            <span>{item.title}</span>
                                            <TitikNotif jumlah={notif(item)} />
                                        </Link>
                                    </li>
                                )),
                            ])}
                            <li className="sidebar-main-title"><div><h6>Akun</h6></div></li>
                            <li className="sidebar-list">
                                <Link href="/pengaturan-akun" prefetch="hover" onClick={closeOnMobile} className={`sidebar-link sidebar-title link-nav ${path === '/pengaturan-akun' ? 'active' : ''}`}>
                                    <Settings className="stroke-icon" /><span>Pengaturan Akun</span>
                                </Link>
                            </li>
                            {/* Layar kecil: dropdown profil di header hanya terbuka lewat hover, jadi tidak terjangkau di layar sentuh */}
                            {props.ssoLauncher && (
                                <li className="sidebar-list d-lg-none">
                                    <a href={props.ssoLauncher} className="sidebar-link sidebar-title link-nav"><GridIcon className="stroke-icon" /><span>Aplikasi Lain</span></a>
                                </li>
                            )}
                            <li className="sidebar-list d-lg-none">
                                {/* Berupa <a> agar mendapat gaya menu sidebar tema (yang hanya berlaku untuk <a>); logout tetap lewat POST */}
                                <a href="/logout" role="button" className="sidebar-link sidebar-title link-nav"
                                    onClick={(e) => { e.preventDefault(); router.post('/logout'); }}>
                                    <LogOut className="stroke-icon" /><span>Logout</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </nav>
            </div>
        </div>
    );
}
