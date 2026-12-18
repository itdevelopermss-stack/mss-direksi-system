import { Head, router, useForm } from '@inertiajs/react';
import { LogOut } from 'react-feather';
import DataAkun from '../../Components/DataAkun';
import UnggahTtd from '../../Components/UnggahTtd';
import '../../../css/profil.css';

/**
 * Wajib diisi saat pertama kali login, sebelum masuk ke aplikasi: user memeriksa data akunnya lalu mengunggah tanda tangan.
 * Tanda tangan tersimpan di PT MSS SSO, jadi cukup sekali untuk semua aplikasi MSS.
 */
export default function Lengkapi({ akun }) {
    const form = useForm({ ttd: null });

    const simpan = (e) => {
        e.preventDefault();
        form.post('/lengkapi-profil', { forceFormData: true });
    };

    return (
        <>
            <Head title="Lengkapi Profil" />
            <div className="profil-page">
                <header className="profil-topbar">
                    <span className="profil-merek"><img src="/cuba/images/logo/logo.png" alt="MSS" /> Direksi</span>
                    <button type="button" className="profil-keluar" onClick={() => router.post('/logout')}><LogOut size={16} /> Keluar</button>
                </header>

                <main className="profil-main">
                    <div className="profil-judul">
                        <h1>Lengkapi Profil</h1>
                        <p>Periksa data Anda dan unggah tanda tangan asli. Cukup sekali, berlaku di semua aplikasi MSS.</p>
                    </div>

                    <form className="profil-card" onSubmit={simpan} noValidate>
                        <DataAkun akun={akun} />
                        <small className="profil-hint">Data ini dari akun PT MSS SSO. Jika ada yang salah, hubungi Admin SSO.</small>

                        <span className="profil-label">Tanda Tangan <span className="text-danger">*</span></span>
                        <UnggahTtd form={form} />

                        <button type="submit" className="profil-simpan" disabled={form.processing || !form.data.ttd}>
                            {form.processing ? 'Menyimpan…' : 'Simpan & Masuk'}
                        </button>
                    </form>
                </main>

                <footer className="profil-footer">© {new Date().getFullYear()} PT Media Solusi Sukses</footer>
            </div>
        </>
    );
}

Lengkapi.layout = null;
