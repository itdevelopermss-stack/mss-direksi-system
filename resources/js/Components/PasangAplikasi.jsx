import { usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Download, Share, X } from 'react-feather';

const KUNCI_TUTUP = 'pasangAplikasiDitutup';
const KUNCI_TERPASANG = 'pasangAplikasiTerpasang';

const baca = (kunci) => { try { return localStorage.getItem(kunci); } catch (e) { return null; } };
const simpan = (kunci, nilai) => {
    try {
        if (nilai === null) localStorage.removeItem(kunci);
        else localStorage.setItem(kunci, nilai);
    } catch (e) { /* abaikan */ }
};

const dibukaDariAplikasi = () => window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true;
// iPhone/iPad (termasuk iPadOS yang mengaku Mac) tidak punya tombol instal otomatis: harus lewat menu Bagikan Safari
const perangkatIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

/**
 * Banner ajakan memasang aplikasi (PWA) setelah login, tampilannya sama dengan mss-billing. Tampil di setiap halaman sampai
 * ditutup (X); login berikutnya menampilkannya lagi selama aplikasi belum terpasang. "Pasang" memakai dialog instal bawaan
 * browser; di iPhone dan browser tanpa dialog instal, ditampilkan langkah manualnya.
 */
export default function PasangAplikasi() {
    const { login, ios_terpasang: iosTercatat } = usePage().props.pasangAplikasi;
    const ios = perangkatIos();
    const [terpasang, setTerpasang] = useState(() => dibukaDariAplikasi() || baca(KUNCI_TERPASANG) === '1' || (ios && iosTercatat));
    const [ditutup, setDitutup] = useState(() => baca(KUNCI_TUTUP) === login);
    const [panduan, setPanduan] = useState(false);

    useEffect(() => {
        const tandaiTerpasang = () => { simpan(KUNCI_TERPASANG, '1'); setTerpasang(true); };
        // Browser hanya mengirim tawaran instal bila aplikasi belum terpasang (atau sudah dihapus lagi)
        const adaTawaran = () => {
            if (!window.__tawaranPasang || dibukaDariAplikasi()) return;
            simpan(KUNCI_TERPASANG, null);
            setTerpasang(false);
        };

        if (dibukaDariAplikasi()) {
            tandaiTerpasang();
            // Safari tidak bisa mengetahui aplikasinya sudah terpasang, jadi dicatat di akun user
            if (ios && !iosTercatat) {
                fetch('/aplikasi-ios-terpasang', {
                    method: 'POST',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' },
                }).catch(() => {});
            }
        }
        adaTawaran();
        // Chrome: tanyakan langsung apakah aplikasi sudah terpasang (mis. setelah data browser dihapus)
        navigator.getInstalledRelatedApps?.().then((daftar) => daftar.length > 0 && tandaiTerpasang()).catch(() => {});

        window.addEventListener('mss:bisa-pasang', adaTawaran);
        window.addEventListener('appinstalled', tandaiTerpasang);
        return () => {
            window.removeEventListener('mss:bisa-pasang', adaTawaran);
            window.removeEventListener('appinstalled', tandaiTerpasang);
        };
    }, []); // eslint-disable-line react-hooks/exhaustive-deps

    if (terpasang || ditutup) return null;

    const tutup = () => {
        simpan(KUNCI_TUTUP, login);
        setDitutup(true);
    };

    const pasang = async () => {
        const tawaran = window.__tawaranPasang;
        if (!tawaran) {
            setPanduan(true);
            return;
        }
        // Tawaran hanya bisa dipakai sekali; browser mengirim tawaran baru bila pengguna membatalkan
        window.__tawaranPasang = null;
        tawaran.prompt();
        const { outcome } = await tawaran.userChoice;
        if (outcome === 'accepted') {
            simpan(KUNCI_TERPASANG, '1');
            setTerpasang(true);
        }
    };

    return (
        <div className="pasang-aplikasi no-print" role="region" aria-label="Pasang aplikasi">
            <div className="pasang-aplikasi-baris">
                <img src="/pwa/icon-192.png" alt="" className="pasang-aplikasi-ikon" />
                <div className="pasang-aplikasi-teks">
                    <strong>Pasang MSS Direksi</strong>
                    <span>Akses lebih cepat</span>
                </div>
                <button type="button" className="pasang-aplikasi-tombol" onClick={pasang}>
                    {ios ? <Share size={16} /> : <Download size={16} />}<span>Pasang</span>
                </button>
                <button type="button" className="pasang-aplikasi-tutup" onClick={tutup} aria-label="Tutup ajakan pasang aplikasi" title="Tutup"><X size={18} /></button>
            </div>
            {panduan && (
                <div className="pasang-aplikasi-panduan">
                    {ios ? (
                        <>Di <strong>Safari</strong>, ketuk ikon <strong>Bagikan</strong> <Share size={13} className="align-baseline" />, lalu pilih <strong>Tambah ke Layar Utama</strong>.</>
                    ) : (
                        <>Buka menu browser (<strong>⋮</strong> di kanan atas), lalu pilih <strong>Instal aplikasi</strong> atau <strong>Tambahkan ke layar utama</strong>. Bila pilihan itu tidak ada, buka halaman ini di <strong>Google Chrome</strong> atau <strong>Microsoft Edge</strong>.</>
                    )}
                </div>
            )}
        </div>
    );
}
