import { Link, usePage } from '@inertiajs/react';
import { AlignCenter, Grid, LogOut, Moon, Settings, Sidebar as SidebarIcon, Sun } from 'react-feather';
import { IndikatorRealtime } from '../Components/Realtime';
import { Avatar } from '../Components/ui';

export default function Header({ closed, onToggle, dark, onToggleTheme, navMode, onToggleNavMode }) {
    const { auth, ssoLauncher } = usePage().props;

    return (
        <div className={`page-header ${closed ? 'close_icon' : ''}`}>
            <div className="header-wrapper row m-0">
                <div className="header-logo-wrapper col-auto p-0">
                    <div className="logo-wrapper">
                        <Link href="/" prefetch><img className="img-fluid" src="/cuba/images/logo/logo.png" alt="MSS" /></Link>
                    </div>
                    <div className="toggle-sidebar" onClick={onToggle}><AlignCenter className="status_toggle middle sidebar-toggle" /></div>
                </div>
                <div className="left-header col-xxl-5 col-xl-6 col-lg-5 col-md-4 col-sm-3 p-0">
                    <h6 className="mb-0 d-none d-md-block f-w-600">MSS Direksi</h6>
                </div>
                <div className="nav-right col-xxl-7 col-xl-6 col-md-7 col-8 pull-right right-header p-0 ms-auto">
                    <ul className="nav-menus flex-row">
                        {/* Ganti mode navigasi (khusus mobile); ikon menunjukkan mode tujuan, seperti tombol tema */}
                        <li className="d-lg-none">
                            <button type="button" className="mode nav-mode-toggle" onClick={onToggleNavMode}
                                title={navMode === 'navbar' ? 'Ganti ke mode Sidebar' : 'Ganti ke mode Navbar bawah'}
                                aria-label={navMode === 'navbar' ? 'Ganti ke mode Sidebar' : 'Ganti ke mode Navbar bawah'}>
                                <SidebarIcon style={navMode === 'navbar' ? undefined : { transform: 'rotate(-90deg)' }} />
                            </button>
                        </li>
                        {/* Status realtime + siapa saja yang sedang membuka aplikasi ini */}
                        <IndikatorRealtime />
                        <li>
                            <div className="mode" onClick={onToggleTheme} title="Dark / Light">{dark ? <Sun /> : <Moon />}</div>
                        </li>
                        <li className="profile-nav onhover-dropdown pe-0 py-0">
                            <div className="media profile-media d-flex">
                                <Avatar name={auth.user.nama} src={auth.user.foto} size={37} />
                                {/* Nama, jabatan, dan branch dari akun PT MSS SSO */}
                                <div className="media-body">
                                    <span>{auth.user.nama}</span>
                                    <p className="mb-0 font-roboto">{[auth.user.jabatan, auth.user.branch].filter(Boolean).join(' · ') || auth.user.role} <i className="middle fa fa-angle-down" /></p>
                                </div>
                            </div>
                            <ul className="profile-dropdown onhover-show-div">
                                <li><Link href="/pengaturan-akun"><Settings /><span>Pengaturan Akun</span></Link></li>
                                {/* Data akun & password dikelola di PT MSS SSO; dari sana user bisa membuka aplikasi MSS lain */}
                                {ssoLauncher && <li><a href={ssoLauncher}><Grid /><span>Aplikasi Lain</span></a></li>}
                                <li><Link href="/logout" method="post" as="button" className="btn-logout"><LogOut /><span>Logout</span></Link></li>
                            </ul>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    );
}
