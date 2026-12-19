import { router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Briefcase, Calendar, CreditCard, Eye, EyeOff, Lock, RefreshCw, Star, User } from 'react-feather';
import PageHeader from '../Components/PageHeader';
import { Avatar } from '../Components/ui';

/*
 * Dashboard Karyawan: ucapan selamat datang, moto hidup, saldo koperasi, dan data diri user yang login. Datanya dari
 * Data Karyawan aplikasi HR (di aplikasi lain diteruskan lewat PT MSS SSO). Halaman ini sama persis di semua aplikasi
 * MSS: ubah di satu aplikasi, salin ke aplikasi lain. Saldo & data sensitif tersembunyi sampai dibuka dengan tombol mata.
 */

const ZONA = 'Asia/Jakarta';
const TERSAMAR = '••••••';

const rupiah = (n) => `Rp ${Number(n || 0).toLocaleString('id-ID')}`;
const tanggal = (s) => (s ? new Date(`${s}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }) : null);
const samarkan = (v) => (v ? `${'•'.repeat(Math.max(4, v.length - 4))}${v.slice(-4)}` : null);

function salamWaktu() {
    const jam = Number(new Intl.DateTimeFormat('en-GB', { hour: 'numeric', hourCycle: 'h23', timeZone: ZONA }).format(new Date()));
    if (jam < 11) return 'Selamat pagi';
    if (jam < 15) return 'Selamat siang';
    if (jam < 18) return 'Selamat sore';
    return 'Selamat malam';
}

const hariIni = () => new Intl.DateTimeFormat('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', timeZone: ZONA }).format(new Date());

function TombolMata({ terbuka, onClick, label }) {
    return (
        <button type="button" className="btn btn-sm btn-light d-inline-flex align-items-center gap-1" onClick={onClick} aria-pressed={terbuka} aria-label={`${terbuka ? 'Sembunyikan' : 'Tampilkan'} ${label}`}>
            {terbuka ? <EyeOff size={14} /> : <Eye size={14} />}
            <span>{terbuka ? 'Sembunyikan' : 'Tampilkan'}</span>
        </button>
    );
}

function KartuData({ judul, ikon: Ikon, isi, aksi, catatan }) {
    return (
        <div className="card h-100 mb-0">
            <div className="card-header pb-0 d-flex align-items-center justify-content-between gap-2">
                <h5 className="mb-0 d-flex align-items-center gap-2"><Ikon size={18} className="text-primary" />{judul}</h5>
                {aksi}
            </div>
            <div className="card-body">
                <dl className="row mb-0">
                    {isi.map(([label, nilai, lebar]) => (
                        <div className={`${lebar ? 'col-12' : 'col-sm-6'} mb-3`} key={label}>
                            <dt className="f-light fw-normal small">{label}</dt>
                            <dd className="mb-0 f-w-500 text-break" style={{ whiteSpace: 'pre-line' }}>{nilai || '-'}</dd>
                        </div>
                    ))}
                </dl>
                {catatan && <p className="small f-light d-flex gap-2 align-items-start mb-0"><Lock size={13} className="flex-shrink-0 mt-1" /><span>{catatan}</span></p>}
            </div>
        </div>
    );
}

function Sambutan({ nama, foto, detail, moto, adaData }) {
    return (
        <div className="card overflow-hidden" style={{ background: 'linear-gradient(135deg, var(--theme-default, #7366ff) 0%, #4f46e5 100%)', color: '#fff' }}>
            <div className="card-body p-4">
                <div className="d-flex flex-wrap align-items-center gap-3">
                    <div className="rounded-circle p-1 flex-shrink-0" style={{ background: 'rgba(255,255,255,.25)' }}>
                        <Avatar name={nama} src={foto} size={64} />
                    </div>
                    <div style={{ flex: '1 1 240px', minWidth: 0 }}>
                        <small style={{ opacity: 0.85 }}>{hariIni()}</small>
                        <h3 className="mb-1 mt-1 text-white">{salamWaktu()}, {nama}!</h3>
                        <p className="mb-0" style={{ opacity: 0.9 }}>
                            Selamat datang di Dashboard Karyawan PT MSS{detail ? ` · ${detail}` : ''}. Semoga hari ini menyenangkan dan penuh semangat.
                        </p>
                    </div>
                </div>
                {adaData && (
                    <div className="mt-4 p-3 rounded-3 d-flex gap-3 align-items-start" style={{ background: 'rgba(255,255,255,.15)' }}>
                        <Star size={22} className="flex-shrink-0 mt-1" />
                        <div>
                            <small className="text-uppercase fw-semibold" style={{ opacity: 0.85, letterSpacing: '.05em' }}>Moto hidup saya</small>
                            {moto ? (
                                <p className="mb-0 mt-1 fs-5 fst-italic">“{moto}”</p>
                            ) : (
                                <p className="mb-0 mt-1" style={{ opacity: 0.9 }}>Belum ada moto hidup. Minta HR menambahkannya di data karyawan Anda.</p>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </div>
    );
}

function Ringkasan({ judul, ikon: Ikon, nilai, keterangan, aksi }) {
    return (
        <div className="col-md-4">
            <div className="card h-100 mb-0">
                <div className="card-body d-flex gap-3 align-items-start">
                    <span className="d-inline-flex align-items-center justify-content-center rounded-3 bg-light-primary text-primary flex-shrink-0" style={{ width: 44, height: 44 }}>
                        <Ikon size={20} />
                    </span>
                    <div className="flex-grow-1 min-w-0">
                        <div className="d-flex align-items-center justify-content-between gap-2">
                            <span className="f-light small">{judul}</span>
                            {aksi}
                        </div>
                        <h4 className="mb-1 mt-1 text-break">{nilai}</h4>
                        {keterangan && <small className="f-light">{keterangan}</small>}
                    </div>
                </div>
            </div>
        </div>
    );
}

export default function DashboardKaryawan({ dashboard }) {
    const { auth } = usePage().props;
    const [lihatSaldo, setLihatSaldo] = useState(false);
    const [lihatSensitif, setLihatSensitif] = useState(false);
    const [memuat, setMemuat] = useState(false);

    const muatUlang = () => router.reload({ only: ['dashboard'], onStart: () => setMemuat(true), onFinish: () => setMemuat(false) });

    if (dashboard.status !== 'ok') {
        const gagal = dashboard.status === 'gagal';
        return (
            <>
                <PageHeader title="Dashboard Karyawan" />
                <div className="container-fluid">
                    <Sambutan nama={auth.user.nama} foto={auth.user.foto} detail={auth.user.jabatan} />
                    <div className="card">
                        <div className="card-body text-center py-5">
                            <User size={40} className="text-primary mb-3" />
                            <h5>{gagal ? 'Data karyawan belum bisa dimuat' : 'Akun Anda belum terhubung dengan Data Karyawan HR'}</h5>
                            <p className="f-light mb-0 mx-auto" style={{ maxWidth: 520 }}>
                                {gagal
                                    ? (dashboard.pesan ?? 'Aplikasi HR atau SSO sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.')
                                    : <>Pastikan email akun Anda (<strong>{auth.user.email}</strong>) sama dengan email di Data Karyawan HR. Hubungi HR untuk memperbaikinya.</>}
                            </p>
                            {gagal && (
                                <button type="button" className="btn btn-primary mt-3" onClick={muatUlang} disabled={memuat}>
                                    <RefreshCw size={14} className="me-1" />{memuat ? 'Memuat…' : 'Coba lagi'}
                                </button>
                            )}
                        </div>
                    </div>
                </div>
            </>
        );
    }

    const { karyawan: k, sensitif: s, koperasi } = dashboard;
    const tampil = (v) => (lihatSensitif ? v : samarkan(v));
    const ttl = [k.tempat_lahir, tanggal(k.tanggal_lahir)].filter(Boolean).join(', ');

    return (
        <>
            <PageHeader title="Dashboard Karyawan" />
            <div className="container-fluid">
                <Sambutan nama={k.nama} foto={auth.user.foto} detail={[k.jabatan, k.divisi].filter(Boolean).join(', ')} moto={dashboard.moto} adaData />

                <div className="row g-3 mb-4">
                    <Ringkasan
                        judul="Saldo Koperasi"
                        ikon={CreditCard}
                        nilai={lihatSaldo ? rupiah(koperasi.saldo) : `Rp ${TERSAMAR}`}
                        keterangan={lihatSaldo
                            ? (koperasi.setoran_terakhir ? `${koperasi.jumlah_setoran} kali setoran · terakhir ${tanggal(koperasi.setoran_terakhir)}` : 'Belum ada setoran')
                            : 'Tekan ikon mata untuk melihat saldo'}
                        aksi={(
                            <button type="button" className="btn btn-link p-0 text-primary" onClick={() => setLihatSaldo((v) => !v)} aria-pressed={lihatSaldo} aria-label={lihatSaldo ? 'Sembunyikan saldo koperasi' : 'Tampilkan saldo koperasi'}>
                                {lihatSaldo ? <EyeOff size={18} /> : <Eye size={18} />}
                            </button>
                        )}
                    />
                    <Ringkasan judul="Masa Kerja" ikon={Calendar} nilai={k.masa_kerja} keterangan={`Sejak ${tanggal(k.tanggal_masuk)}`} />
                    <Ringkasan
                        judul="Status Kerja"
                        ikon={Briefcase}
                        nilai={k.status_kerja}
                        keterangan={<span className={`badge badge-light-${k.aktif ? 'success' : 'secondary'}`}>{k.status}</span>}
                    />
                </div>

                <div className="row g-3 mb-4">
                    <div className="col-xl-6">
                        <KartuData judul="Data Pekerjaan" ikon={Briefcase} isi={[
                            ['No. karyawan (NIP)', k.nip],
                            ['Divisi', k.divisi],
                            ['Jabatan', k.jabatan],
                            ['Branch / lokasi kerja', k.branch],
                            ['Atasan langsung', k.atasan],
                            ['Tanggal masuk', tanggal(k.tanggal_masuk)],
                        ]} />
                    </div>
                    <div className="col-xl-6">
                        <KartuData judul="Data Pribadi" ikon={User} isi={[
                            ['Email', k.email],
                            ['No. HP', k.hp],
                            ['Tempat, tanggal lahir', ttl],
                            ['Jenis kelamin', k.jenis_kelamin],
                            ['Agama', k.agama],
                            ['Status perkawinan', k.status_perkawinan],
                            ['Pendidikan terakhir', k.pendidikan],
                            ['Alamat', k.alamat, true],
                        ]} />
                    </div>
                    <div className="col-12">
                        <KartuData
                            judul="Data Sensitif"
                            ikon={Lock}
                            aksi={<TombolMata terbuka={lihatSensitif} onClick={() => setLihatSensitif((v) => !v)} label="data sensitif" />}
                            isi={[
                                ['NIK (KTP)', tampil(s.nik)],
                                ['NPWP', tampil(s.npwp)],
                                ['Gaji', lihatSensitif ? 'Belum tersedia' : TERSAMAR],
                                ['Bank', s.bank],
                                ['No. rekening', tampil(s.no_rekening)],
                                ['Nama pemilik rekening', s.nama_rekening],
                            ]}
                            catatan="Disembunyikan agar tidak terbaca orang di sekitar Anda. Data gaji tampil di sini setelah modul Penggajian HR aktif. Bila ada data yang salah, hubungi HR."
                        />
                    </div>
                </div>
            </div>
        </>
    );
}
