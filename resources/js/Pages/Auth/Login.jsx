import { Head, usePage } from '@inertiajs/react';
import { AlertCircle, Shield } from 'react-feather';

/**
 * Login Direksi hanya lewat PT MSS SSO Induk (mss-integrated-system): satu akun untuk semua aplikasi MSS,
 * hak akses Direksi diatur per role di SSO.
 */
export default function Login({ ssoSiap }) {
    const { errors } = usePage().props;
    const error = errors.sso ?? (!ssoSiap ? 'Konfigurasi PT MSS SSO belum lengkap. Hubungi Super Admin.' : null);

    return (
        <>
            <Head title="Login" />
            <div className="auth-page">
                <header className="auth-topbar">
                    <span className="auth-brand">
                        <img src="/cuba/images/logo/logo.png" alt="MSS" />
                        <span>Direksi</span>
                    </span>
                </header>

                <main className="auth-main">
                    <div className="auth-heading">
                        <h1>Selamat Datang</h1>
                        <p>Masuk untuk mengelola pengadaan PT Media Solusi Sukses</p>
                    </div>

                    <div className="auth-card">
                        {error && <div className="auth-error" role="alert"><AlertCircle size={18} /><span>{error}</span></div>}
                        <p className="auth-sso-info">Gunakan akun <strong>PT MSS SSO</strong> yang sama dengan aplikasi MSS lainnya.</p>
                        <a href="/sso/redirect" className="auth-btn-primary auth-btn-sso" aria-disabled={!ssoSiap}>
                            <Shield size={18} />
                            <span>Masuk dengan PT MSS SSO</span>
                        </a>
                    </div>
                </main>

                <footer className="auth-footer">
                    <span>© {new Date().getFullYear()} PT Media Solusi Sukses</span>
                </footer>
            </div>
        </>
    );
}

Login.layout = null;
