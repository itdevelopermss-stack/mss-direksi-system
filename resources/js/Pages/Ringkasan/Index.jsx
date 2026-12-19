import { Deferred, router } from '@inertiajs/react';
import { useState } from 'react';
import { RefreshCw } from 'react-feather';
import PageHeader from '../../Components/PageHeader';
import { KartuDivisi } from '../../Components/Ringkasan';

// Kerangka kartu selama angka divisi dimuat dari aplikasinya
function KerangkaDivisi() {
    return [1, 2, 3].map((i) => (
        <div className="card ringkasan-kartu" key={i} aria-hidden="true">
            <div className="card-body">
                <div className="ringkasan-kerangka ringkasan-kerangka-judul mb-3" />
                <div className="row g-3">
                    {[1, 2, 3, 4].map((j) => <div className="col-6 col-xl-3" key={j}><div className="ringkasan-kerangka ringkasan-kerangka-kpi" /></div>)}
                </div>
            </div>
        </div>
    ));
}

export default function RingkasanIndex({ divisi, simpanMenit }) {
    const [memuat, setMemuat] = useState(false);

    // Ambil ulang dari semua aplikasi divisi (melewati cache); URL tetap tanpa ?segarkan
    const segarkan = () => router.reload({
        only: ['divisi'],
        data: { segarkan: 1 },
        preserveUrl: true,
        onStart: () => setMemuat(true),
        onFinish: () => setMemuat(false),
    });

    return (
        <>
            <PageHeader
                title="Ringkasan Divisi"
                actions={(
                    <>
                        <button type="button" className="btn btn-primary btn-sm" onClick={segarkan} disabled={memuat || !divisi}>
                            <RefreshCw size={14} className={memuat ? 'ringkasan-putar' : ''} /> {memuat ? 'Mengambil data…' : 'Segarkan'}
                        </button>
                        <span className="small text-muted align-self-center">
                            Angka diambil langsung dari aplikasi tiap divisi dan disimpan {simpanMenit} menit.
                        </span>
                    </>
                )}
            />
            <div className="container-fluid">
                <Deferred data="divisi" fallback={<KerangkaDivisi />} rescue={<div className="card"><div className="card-body text-center text-muted">Ringkasan divisi gagal dimuat. Coba Segarkan.</div></div>}>
                    {() => divisi.map((d) => <KartuDivisi key={d.kunci} divisi={d} />)}
                </Deferred>
            </div>
        </>
    );
}
