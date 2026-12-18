import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AlertTriangle, CheckCircle, Clock, Search, XCircle } from 'react-feather';
import KartuTab from '../../Components/KartuTab';
import PageHeader from '../../Components/PageHeader';
import Pagination from '../../Components/Pagination';
import { TahapanMini } from '../../Components/TimelineApproval';
import { EmptyState, StatCard } from '../../Components/ui';
import { lamaWaktu, rupiah, waktu } from '../../lib/format';
import { notify } from '../../lib/ui';

// Warna badge per jenis dokumen (tetap, agar jenis mudah dikenali di daftar)
const WARNA_JENIS = { po: 'primary', pengajuan: 'info', insentif: 'success', perubahan: 'warning' };

/** Keputusan Direktur terbaru di tab Riwayat: ikon + label, warna tidak berdiri sendiri. */
function Keputusan({ d }) {
    const setuju = d.keputusan_terakhir === 'disetujui';
    const Ikon = setuju ? CheckCircle : XCircle;
    return (
        <>
            <span className={`badge badge-light-${setuju ? 'success' : 'danger'}`}><Ikon size={12} className="me-1" />{setuju ? 'Disetujui' : 'Ditolak'}</span>
            <small className="d-block f-light mt-1">{d.keputusan_terakhir_nama ?? '-'} · {waktu(d.keputusan_terakhir_at)}</small>
        </>
    );
}

/**
 * Approval: dokumen dari aplikasi Marketing yang menunggu keputusan Direktur (Purchase Order, Pengajuan, Insentif,
 * Perubahan Layanan) dalam satu daftar, terlama menunggu di atas. Tab Riwayat berisi keputusan Direktur sebelumnya,
 * baik yang diambil di aplikasi ini maupun lewat tombol di Marketing. Data diambil otomatis setiap halaman dibuka.
 */
export default function Index({ daftar, filter, jenisPilihan, jumlahTab, ringkasan, branchPilihan, batasHari, sinkron }) {
    const { flash } = usePage().props;
    const [q, setQ] = useState(filter.q);
    const menunggu = filter.tab === 'menunggu';
    const totalJenis = jenisPilihan.reduce((n, j) => n + j.jumlah, 0);

    useEffect(() => {
        if (flash?.sukses) notify(flash.sukses, 'success');
        if (flash?.gagal) notify(flash.gagal, 'danger', 6000);
    }, [flash]);

    const terapkan = (ubah) => router.get('/approval', { ...filter, q, ...ubah }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <>
            <PageHeader title="Approval" />
            <div className="container-fluid">
                {!sinkron.ok && (
                    <div className="alert alert-light-warning d-flex gap-2" role="alert">
                        <AlertTriangle size={18} className="flex-shrink-0" />
                        <div><strong>Data terbaru dari Marketing belum bisa diambil.</strong> {sinkron.pesan} Daftar di bawah adalah data yang sudah tersimpan.</div>
                    </div>
                )}

                <div className="row">
                    <div className="col-sm-6 col-xl-4"><StatCard title="Menunggu Keputusan" value={`${ringkasan.menunggu} dokumen`} sub="Dari semua jenis dokumen" icon={Clock} color="warning" /></div>
                    <div className="col-sm-6 col-xl-4"><StatCard title={`Menunggu > ${batasHari} Hari`} value={`${ringkasan.lama} dokumen`} sub="Perlu segera diputuskan" icon={AlertTriangle} color="danger" /></div>
                    <div className="col-sm-6 col-xl-4"><StatCard title="Diputuskan Bulan Ini" value={`${ringkasan.bulan_ini} dokumen`} sub="Disetujui maupun ditolak" icon={CheckCircle} color="success" /></div>
                </div>

                <KartuTab
                    label="Daftar"
                    tabs={[['menunggu', 'Menunggu Keputusan', jumlahTab.menunggu], ['riwayat', 'Riwayat Keputusan', jumlahTab.riwayat]]}
                    aktif={filter.tab}
                    onPilih={(tab) => terapkan({ tab, jenis: 'semua' })}
                >
                    <div className="d-flex flex-wrap gap-2 mb-3">
                        <div className="btn-group btn-group-sm flex-wrap" role="group" aria-label="Jenis dokumen">
                            {[{ value: 'semua', label: 'Semua', jumlah: totalJenis }, ...jenisPilihan].map((j) => (
                                <button key={j.value} type="button" className={`btn ${filter.jenis === j.value ? 'btn-primary' : 'btn-outline-primary'}`}
                                    aria-pressed={filter.jenis === j.value} onClick={() => terapkan({ jenis: j.value })}>
                                    {j.label} <span className="ms-1 opacity-75">{j.jumlah}</span>
                                </button>
                            ))}
                        </div>
                        <select className="form-select form-select-sm w-auto ms-md-auto" value={filter.branch} onChange={(e) => terapkan({ branch: e.target.value })} aria-label="Branch">
                            <option value="">Semua branch</option>
                            {branchPilihan.map((b) => <option key={b} value={b}>{b}</option>)}
                        </select>
                        <form className="d-flex gap-2" onSubmit={(e) => { e.preventDefault(); terapkan({}); }}>
                            <input className="form-control form-control-sm" style={{ minWidth: 220 }} placeholder="Cari nomor, judul, pengaju…" value={q} onChange={(e) => setQ(e.target.value)} />
                            <button type="submit" className="btn btn-sm btn-outline-primary" aria-label="Cari"><Search size={14} /></button>
                        </form>
                    </div>

                    {daftar.data.length === 0 ? (
                        <EmptyState text={menunggu ? (filter.q || filter.branch || filter.jenis !== 'semua' ? 'Tidak ada dokumen untuk filter ini.' : 'Tidak ada dokumen yang menunggu keputusan Direktur. Semua beres.') : 'Belum ada riwayat keputusan.'} />
                    ) : (
                        <div className="table-responsive">
                            <table className="table table-hover align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th>Dokumen</th>
                                        <th>Perihal</th>
                                        <th>Pengaju</th>
                                        <th className="text-end">Nilai</th>
                                        <th>Posisi Approval</th>
                                        <th>{menunggu ? 'Menunggu' : 'Keputusan Direktur'}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {daftar.data.map((d) => (
                                        <tr key={d.id} role="button" onClick={() => router.visit(`/approval/${d.id}`)}>
                                            <td className="text-nowrap">
                                                <span className={`badge badge-light-${WARNA_JENIS[d.jenis] ?? 'secondary'} mb-1`}>{d.jenis_label}</span>
                                                <Link href={`/approval/${d.id}`} className="d-block f-w-600" onClick={(e) => e.stopPropagation()}>{d.nomor}</Link>
                                            </td>
                                            <td style={{ minWidth: 200 }}>
                                                <span className="f-w-500">{d.judul}</span>
                                                {d.subjudul && <small className="d-block f-light">{d.subjudul}</small>}
                                            </td>
                                            <td>
                                                {d.pengaju ?? '-'}
                                                {d.branch && <small className="d-block f-light">Branch {d.branch}</small>}
                                            </td>
                                            <td className="text-end text-nowrap">
                                                <span className="f-w-600">{rupiah(d.nilai)}</span>
                                                {d.nilai_label && <small className="d-block f-light">{d.nilai_label}</small>}
                                            </td>
                                            <td className="text-nowrap"><TahapanMini tahapan={d.tahapan} /></td>
                                            <td className="text-nowrap">
                                                {menunggu ? (
                                                    <>
                                                        <span className={`badge badge-light-${d.lama ? 'danger' : 'warning'}`}>
                                                            {d.lama ? <AlertTriangle size={12} className="me-1" /> : <Clock size={12} className="me-1" />}
                                                            {lamaWaktu(d.menunggu_sejak)}
                                                        </span>
                                                        <small className="d-block f-light mt-1">sejak {waktu(d.menunggu_sejak)}</small>
                                                    </>
                                                ) : <Keputusan d={d} />}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}

                    <Pagination meta={daftar} />
                </KartuTab>
            </div>
        </>
    );
}
