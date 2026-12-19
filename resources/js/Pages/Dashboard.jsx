import { Deferred, Link, usePage } from '@inertiajs/react';
import { ArrowRight, CheckSquare, Layers } from 'react-feather';
import PageHeader from '../Components/PageHeader';
import { Banding, formatNilai } from '../Components/Ringkasan';

/** Rencana isi aplikasi Direksi; kartu ini diganti fitur sungguhan saat dibangun. */
const RENCANA = [
    { ikon: Layers, judul: 'Detail di Aplikasi Asal', ket: 'Buka detail dokumen langsung di aplikasi divisinya, tanpa login ulang.' },
];

function salam() {
    const jam = new Date().getHours();
    if (jam < 11) return 'Selamat pagi';
    if (jam < 15) return 'Selamat siang';
    if (jam < 18) return 'Selamat sore';
    return 'Selamat malam';
}

/** Angka utama tiap divisi (dua KPI pertama), dari cache menu Ringkasan Divisi. */
function RingkasanSingkat({ ringkasan }) {
    return (
        <div className="row">
            {ringkasan.map((d) => (
                <div className="col-md-4" key={d.kunci}>
                    <Link href="/ringkasan-divisi" className="card dash-rencana dash-rencana-aktif d-block">
                        <div className="card-body">
                            <div className="d-flex justify-content-between align-items-center mb-2">
                                <h6 className="mb-0">{d.nama}</h6>
                                {d.status === 'ok' && d.data.peringatan.length > 0 && (
                                    <span className="badge badge-light-warning">{d.data.peringatan.length} perlu perhatian</span>
                                )}
                            </div>
                            {d.status !== 'ok' ? <p className="small text-muted mb-0">{d.pesan}</p> : d.data.kpi.slice(0, 2).map((k) => (
                                <div className="mb-2" key={k.kunci}>
                                    <span className="small text-muted d-block">{k.label}</span>
                                    <span className="f-w-700 f-18" title={formatNilai(k.nilai, k.format)}>{formatNilai(k.nilai, k.format, true)}</span>{' '}
                                    <Banding kpi={k} />
                                </div>
                            ))}
                        </div>
                    </Link>
                </div>
            ))}
        </div>
    );
}

export default function Dashboard({ approval, ringkasan }) {
    const { auth } = usePage().props;
    const hariIni = new Date().toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

    return (
        <>
            <PageHeader title="Dashboard" />
            <div className="container-fluid">
                <div className="card dash-sambutan">
                    <div className="card-body">
                        <p className="dash-sambutan-tanggal mb-1">{hariIni}</p>
                        <h3 className="mb-1">{salam()}, {auth.user.nama}</h3>
                        <p className="mb-0 dash-sambutan-ket">
                            {[auth.user.jabatan || auth.user.role, auth.user.divisi && `Divisi ${auth.user.divisi}`].filter(Boolean).join(' · ')}
                        </p>
                    </div>
                </div>

                <div className="row">
                    {approval && (
                        <div className="col-md-6 col-xl-4">
                            <Link href="/approval" className="card dash-rencana dash-rencana-aktif d-block">
                                <div className="card-body">
                                    <span className="dash-rencana-ikon"><CheckSquare size={20} /></span>
                                    <h6 className="mt-3 mb-1">Approval Terpadu</h6>
                                    <p className="mb-1"><span className="dash-angka">{approval.menunggu}</span> <span className="f-light small">dokumen menunggu keputusan</span></p>
                                    <p className="small mb-2">{approval.lama > 0 ? <span className="font-danger">{approval.lama} sudah menunggu lebih dari 2 hari</span> : <span className="f-light">PO, pengajuan, insentif & perubahan layanan</span>}</p>
                                    <span className="small f-w-600">Buka Approval <ArrowRight size={13} /></span>
                                </div>
                            </Link>
                        </div>
                    )}
                    {RENCANA.map(({ ikon: Ikon, judul, ket }) => (
                        <div className="col-md-6 col-xl-4" key={judul}>
                            <div className="card dash-rencana">
                                <div className="card-body">
                                    <span className="dash-rencana-ikon"><Ikon size={20} /></span>
                                    <h6 className="mt-3 mb-1">{judul}</h6>
                                    <p className="f-light small mb-2">{ket}</p>
                                    <span className="badge badge-light-primary">Segera hadir</span>
                                </div>
                            </div>
                        </div>
                    ))}
                </div>

                {ringkasan !== null && (
                    <>
                        <div className="d-flex justify-content-between align-items-center mb-3">
                            <h5 className="mb-0">Ringkasan Divisi</h5>
                            <Link href="/ringkasan-divisi" className="small f-w-600">Lihat semua <ArrowRight size={13} /></Link>
                        </div>
                        <Deferred data="ringkasan" fallback={<div className="row">{[1, 2, 3].map((i) => <div className="col-md-4" key={i}><div className="card"><div className="card-body"><div className="ringkasan-kerangka ringkasan-kerangka-kpi" /></div></div></div>)}</div>}>
                            {() => <RingkasanSingkat ringkasan={ringkasan} />}
                        </Deferred>
                    </>
                )}
            </div>
        </>
    );
}
