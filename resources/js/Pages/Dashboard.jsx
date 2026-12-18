import { Link, usePage } from '@inertiajs/react';
import { ArrowRight, BarChart2, CheckSquare, Layers } from 'react-feather';
import PageHeader from '../Components/PageHeader';

/** Rencana isi aplikasi Direksi; kartu ini diganti fitur sungguhan saat dibangun. */
const RENCANA = [
    { ikon: BarChart2, judul: 'Ringkasan Divisi', ket: 'Angka utama Marketing, Finance, Billing, NOC, HR, dan Purchasing dalam satu dashboard.' },
    { ikon: Layers, judul: 'Detail di Aplikasi Asal', ket: 'Buka detail dokumen langsung di aplikasi divisinya, tanpa login ulang.' },
];

function salam() {
    const jam = new Date().getHours();
    if (jam < 11) return 'Selamat pagi';
    if (jam < 15) return 'Selamat siang';
    if (jam < 18) return 'Selamat sore';
    return 'Selamat malam';
}

export default function Dashboard({ approval }) {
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
            </div>
        </>
    );
}
