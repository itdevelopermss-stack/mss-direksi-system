import { router, socketId, usePage } from '@inertiajs/react';
import { createContext, useContext, useEffect, useRef, useState } from 'react';
import { MENU } from '../lib/menu';
import { kirimJson, putuskan, sambungkan, socketIdSaatIni } from '../lib/realtime';
import { notify } from '../lib/ui';
import { inisial } from '../lib/format';

/*
 * Realtime (Laravel Reverb) untuk semua menu, dipasang sekali di AppLayout:
 * - "{aplikasi}.data": data aplikasi ini berubah -> halaman yang terbuka memuat ulang datanya (tanpa refresh manual).
 * - "sumber" (mis. marketing.data): data aplikasi sumber berubah -> muat ulang dengan header X-Realtime-Sinkron agar
 *   server menarik perubahannya dulu (App\Http\Middleware\SinkronRealtime).
 * - "sso.akses.{id}": hak akses diubah di SSO -> ambil claims terbaru (POST /realtime/akses), menu langsung berubah.
 * - "{aplikasi}.online": siapa saja yang sedang membuka aplikasi (avatar + titik hijau di header).
 * Muat ulang ditunda selama user mengisi form, membuka modal, atau tab sedang tidak dilihat.
 */

const RealtimeContext = createContext({ status: null, online: [], saya: null });

export const useRealtime = () => useContext(RealtimeContext);

// Perubahan dari tab ini sendiri tidak perlu memuat ulang tab ini (server memakai X-Socket-Id untuk toOthers)
socketId.resolveUsing(socketIdSaatIni);

/** href menu => judul menu, untuk teks toast notifikasi baru. */
const JUDUL_MENU = Object.fromEntries(
    MENU.flatMap((grup) => grup.items).flatMap((item) => item.children ?? [item]).filter((item) => item.href).map((item) => [item.href, item.title]),
);

const ISIAN = 'input:not([type=checkbox]):not([type=radio]):not([type=search]):not([type=button]):not([type=submit]), textarea, select, [contenteditable="true"]';

/** Halaman induk untuk data yang sudah dihapus orang lain, mis. /purchase-order/12/edit -> /purchase-order. */
const halamanInduk = (path) => path.replace(/\/(edit|ubah)$/, '').replace(/\/[^/]+$/, '') || '/';

function beritahuNotifikasiBaru(lama, baru) {
    const naik = Object.entries(baru ?? {}).filter(([href, jumlah]) => jumlah > (lama?.[href] ?? 0));
    if (naik.length === 0) return;
    notify(`Ada yang menunggu tindakan Anda: ${naik.map(([href, jumlah]) => `${JUDUL_MENU[href] ?? href} (${jumlah})`).join(', ')}`, 'info', 6000);
}

/**
 * Antrean muat ulang: sinyal yang datang beruntun digabung, lalu halaman dimuat ulang (partial, state & posisi gulir
 * tetap) begitu aman.
 */
function buatPemuatUlang(ambilProps) {
    let menunggu = false;
    let sinkron = new Set();
    // Kapan sinyal terakhir tiap sumber diterima (performance.now): umurnya dikirim agar server bisa melewati sinkron
    // yang sudah dijalankan tab lain setelah sinyal yang sama (App\Support\SinyalRealtime)
    const sinyal = new Map();
    let jeda = null;
    let mengisi = false;
    let sudahDiberitahu = false;
    let kunjunganBerjalan = 0;

    const tandaiMengisi = (e) => {
        if (e.target instanceof Element && e.target.matches(ISIAN) && !e.target.closest('[data-realtime-abaikan]')) mengisi = true;
    };
    document.addEventListener('input', tandaiMengisi, true);
    document.addEventListener('change', tandaiMengisi, true);

    const lepas = [
        router.on('start', (e) => { if (!e.detail.visit.async) kunjunganBerjalan += 1; }),
        router.on('finish', (e) => { if (!e.detail.visit.async) kunjunganBerjalan = Math.max(0, kunjunganBerjalan - 1); }),
        // Pindah halaman / form terkirim: isian sebelumnya sudah selesai
        router.on('navigate', () => { mengisi = false; sudahDiberitahu = false; }),
    ];

    const aman = () => !document.hidden
        && kunjunganBerjalan === 0
        && !mengisi
        && !document.activeElement?.matches?.(ISIAN)
        && !document.querySelector('.modal.show, .offcanvas.show');

    const coba = () => {
        if (!menunggu) return;
        if (!aman()) {
            if (mengisi && !sudahDiberitahu) {
                sudahDiberitahu = true;
                notify('Ada data baru. Halaman diperbarui otomatis setelah Anda selesai mengisi form.', 'info', 5000);
            }
            jeda = setTimeout(coba, 1500);
            return;
        }

        const sekarang = performance.now();
        const headers = sinkron.size ? {
            'X-Realtime-Sinkron': [...sinkron].join(','),
            'X-Realtime-Umur': [...sinkron].map((nama) => `${nama}=${Math.max(0, Math.floor(sekarang - (sinyal.get(nama) ?? sekarang)))}`).join(','),
        } : {};
        const notifikasiLama = ambilProps().notifikasi;
        menunggu = false;
        sinkron = new Set();
        sinyal.clear();

        router.reload({
            headers,
            onSuccess: (page) => beritahuNotifikasiBaru(notifikasiLama, page.props.notifikasi),
            onHttpException: (response) => {
                if (response.status === 403) {
                    notify('Anda tidak lagi punya akses ke halaman ini.', 'warning', 6000);
                    router.visit('/');
                } else if (response.status === 404) {
                    notify('Data yang sedang Anda buka sudah dihapus.', 'warning', 6000);
                    router.visit(halamanInduk(window.location.pathname));
                }

                // Galat lain saat muat ulang di latar belakang: biarkan halaman yang sedang tampil
                return false;
            },
        });
    };

    const tampilLagi = () => { if (!document.hidden && menunggu) coba(); };
    document.addEventListener('visibilitychange', tampilLagi);

    return {
        /** @param {string[]} namaSinkron sumber yang perlu ditarik dulu oleh server */
        jadwalkan(namaSinkron = []) {
            namaSinkron.forEach((nama) => {
                sinkron.add(nama);
                sinyal.set(nama, performance.now());
            });
            menunggu = true;
            clearTimeout(jeda);
            jeda = setTimeout(coba, 400);
        },
        hentikan() {
            clearTimeout(jeda);
            lepas.forEach((off) => off());
            document.removeEventListener('input', tandaiMengisi, true);
            document.removeEventListener('change', tandaiMengisi, true);
            document.removeEventListener('visibilitychange', tampilLagi);
        },
    };
}

export function RealtimeProvider({ children }) {
    const props = usePage().props;
    const propsRef = useRef(props);
    propsRef.current = props;

    const kunci = props.realtime ? JSON.stringify(props.realtime) : null;
    const [status, setStatus] = useState(null);
    const [online, setOnline] = useState([]);

    useEffect(() => {
        if (!kunci) {
            setStatus(null);
            setOnline([]);
            return undefined;
        }

        const konfigurasi = JSON.parse(kunci);
        const echo = sambungkan(konfigurasi);
        const pemuat = buatPemuatUlang(() => propsRef.current);
        const semuaSumber = Object.values(konfigurasi.sumber ?? {});
        const saluran = [konfigurasi.data, ...Object.keys(konfigurasi.sumber ?? {}), konfigurasi.akses, konfigurasi.online].filter(Boolean);

        echo.private(konfigurasi.data).listen('.data.berubah', () => pemuat.jadwalkan());
        Object.entries(konfigurasi.sumber ?? {}).forEach(([nama, sinkron]) => {
            echo.private(nama).listen('.data.berubah', () => pemuat.jadwalkan([sinkron]));
        });

        let jedaAkses = null;
        if (konfigurasi.akses) {
            echo.private(konfigurasi.akses).listen('.akses.berubah', () => {
                clearTimeout(jedaAkses);
                jedaAkses = setTimeout(async () => {
                    try {
                        const hasil = await (await kirimJson('/realtime/akses')).json();
                        if (hasil.status === 'keluar') {
                            notify(hasil.pesan ?? 'Akses Anda ke aplikasi ini sudah dicabut.', 'danger', 6000);
                            setTimeout(() => window.location.reload(), 2500);
                        } else if (hasil.status === 'diperbarui') {
                            notify('Hak akses Anda baru saja diperbarui.', 'info', 5000);
                            pemuat.jadwalkan();
                        }
                    } catch {
                        // SSO tidak terjangkau: hak akses diperbarui pada sinyal / login berikutnya
                    }
                }, 300);
            });
        }

        echo.join(konfigurasi.online)
            .here((anggota) => setOnline(anggota))
            .joining((anggota) => setOnline((daftar) => [...daftar.filter((a) => a.id !== anggota.id), anggota]))
            .leaving((anggota) => setOnline((daftar) => daftar.filter((a) => a.id !== anggota.id)));

        const koneksi = echo.connector.pusher.connection;
        let statusLama = null;
        let pernahTersambung = false;
        const perbaruiStatus = () => {
            const baru = koneksi.state === 'connected' ? 'tersambung' : ['connecting', 'initialized'].includes(koneksi.state) ? 'menyambung' : 'terputus';
            // Tersambung lagi setelah terputus: mungkin ada perubahan yang terlewat
            if (baru === 'tersambung' && statusLama !== 'tersambung' && pernahTersambung) pemuat.jadwalkan(semuaSumber);
            if (baru === 'tersambung') pernahTersambung = true;
            statusLama = baru;
            setStatus(baru);
        };
        koneksi.bind('state_change', perbaruiStatus);
        perbaruiStatus();

        return () => {
            clearTimeout(jedaAkses);
            koneksi.unbind('state_change', perbaruiStatus);
            saluran.forEach((nama) => echo.leave(nama));
            pemuat.hentikan();
        };
    }, [kunci]);

    // Keluar dari layout (mis. logout ke halaman Login): tutup koneksi
    useEffect(() => () => putuskan(), []);

    const saya = props.realtime?.saya ?? null;

    return <RealtimeContext.Provider value={{ status, online, saya }}>{children}</RealtimeContext.Provider>;
}

const LABEL_STATUS = {
    tersambung: 'Realtime tersambung: data diperbarui otomatis',
    menyambung: 'Menyambungkan realtime…',
    terputus: 'Realtime terputus, mencoba lagi… (muat ulang halaman untuk data terbaru)',
};

/** Avatar di daftar "Sedang online": foto profil bila ada, inisial nama bila belum ada atau gagal dimuat. */
function AvatarOnline({ anggota, saya }) {
    const [gagal, setGagal] = useState(null);
    const foto = anggota.foto && gagal !== anggota.foto ? anggota.foto : null;
    return (
        <span className={`rt-online-avatar ${saya ? 'rt-online-saya' : ''} ${foto ? 'rt-online-foto' : ''}`}>
            {foto ? <img src={foto} alt="" loading="lazy" onError={() => setGagal(foto)} /> : inisial(anggota.nama)}
            <i />
        </span>
    );
}

/** Header: titik status koneksi realtime + avatar user yang sedang membuka aplikasi ini (titik hijau = online). */
export function IndikatorRealtime() {
    const { status, online, saya } = useRealtime();
    const [buka, setBuka] = useState(false);
    const wadah = useRef(null);

    useEffect(() => {
        if (!buka) return undefined;
        const tutup = (e) => { if (!wadah.current?.contains(e.target)) setBuka(false); };
        document.addEventListener('click', tutup);
        return () => document.removeEventListener('click', tutup);
    }, [buka]);

    if (!status) return null;

    // Orang lain dulu (urut nama), Anda paling akhir
    const daftar = [...online].sort((a, b) => (a.id === saya) - (b.id === saya) || a.nama.localeCompare(b.nama));
    const tampil = daftar.slice(0, 4);
    const sisa = daftar.length - tampil.length;

    return (
        <li className="rt-indikator" ref={wadah}>
            <span className={`rt-status rt-status-${status}`} title={LABEL_STATUS[status]} aria-label={LABEL_STATUS[status]} role="status" />
            {daftar.length > 0 && (
                <button type="button" className="rt-online-tumpuk" onClick={() => setBuka((b) => !b)} aria-expanded={buka}
                    title={`${daftar.length} orang sedang membuka aplikasi ini`}>
                    {tampil.map((a) => (
                        <AvatarOnline key={a.id} anggota={a} saya={a.id === saya} />
                    ))}
                    {sisa > 0 && <span className="rt-online-avatar rt-online-sisa">+{sisa}</span>}
                </button>
            )}
            {buka && (
                <div className="rt-online-menu">
                    <div className="rt-online-judul">Sedang online ({daftar.length})</div>
                    {daftar.map((a) => (
                        <div key={a.id} className="rt-online-baris">
                            <AvatarOnline anggota={a} saya={a.id === saya} />
                            <span className="rt-online-nama">
                                <span>{a.nama}{a.id === saya && <em> (Anda)</em>}</span>
                                {a.jabatan && <small>{a.jabatan}</small>}
                            </span>
                        </div>
                    ))}
                </div>
            )}
        </li>
    );
}
