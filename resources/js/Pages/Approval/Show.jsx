import { useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AlertCircle, Check, CheckCircle, Clock, ExternalLink, File as IkonFile, Info, Lock, X, XCircle } from 'react-feather';
import { Modal, ModalBody, ModalFooter, ModalHeader } from 'reactstrap';
import KartuAksi from '../../Components/KartuAksi';
import PageHeader from '../../Components/PageHeader';
import TimelineApproval from '../../Components/TimelineApproval';
import { lamaWaktu, rupiah, teks, ukuranFile, waktu } from '../../lib/format';
import { notify } from '../../lib/ui';

function Kartu({ judul, children, col = 'col-xl-6', kanan = null }) {
    return (
        <div className={col}>
            <div className="card">
                <div className="card-header pb-0 d-flex align-items-center gap-2">
                    <h5 className="mb-0 me-auto">{judul}</h5>
                    {kanan}
                </div>
                <div className="card-body">{children}</div>
            </div>
        </div>
    );
}

/** Modal Setujui / Tolak. Keputusan dikirim ke Marketing dan tercatat di timeline dokumen di sana. */
function ModalKeputusan({ dokumen, keputusan, onTutup }) {
    const form = useForm({ keputusan: keputusan ?? '', catatan: '' });
    const tolak = keputusan === 'ditolak';
    useEffect(() => {
        form.setData({ keputusan: keputusan ?? '', catatan: '' });
        form.clearErrors();
    }, [keputusan]); // eslint-disable-line react-hooks/exhaustive-deps

    const kirim = (e) => {
        e.preventDefault();
        form.post(`/approval/${dokumen.id}/keputusan`, { preserveScroll: true, onSuccess: onTutup });
    };

    return (
        <Modal isOpen={!!keputusan} toggle={form.processing ? undefined : onTutup} centered className="dialog-konfirmasi">
            <form onSubmit={kirim} noValidate>
                <ModalHeader toggle={form.processing ? undefined : onTutup}>{tolak ? 'Tolak Dokumen' : 'Setujui Dokumen'}</ModalHeader>
                <ModalBody>
                    <p className="mb-3">
                        {tolak
                            ? <><strong>{dokumen.nomor}</strong> ({dokumen.jenis_label}) dikembalikan ke pengaju di aplikasi Marketing untuk direvisi.</>
                            : <>Setujui <strong>{dokumen.nomor}</strong> ({dokumen.jenis_label}) · {dokumen.judul}, {dokumen.nilai_label?.toLowerCase() ?? 'nilai'} <strong>{rupiah(dokumen.nilai)}</strong>?</>}
                    </p>
                    <label className="form-label" htmlFor="catatan">{tolak ? <>Alasan penolakan <span className="text-danger">*</span></> : 'Catatan (opsional)'}</label>
                    <textarea
                        id="catatan"
                        rows={3}
                        className={`form-control ${form.errors.catatan ? 'is-invalid' : ''}`}
                        value={form.data.catatan}
                        onChange={(e) => form.setData('catatan', e.target.value)}
                        placeholder={tolak ? 'Mis. harga di bawah ketentuan, mohon dinegosiasi ulang' : 'Mis. disetujui, pastikan jadwal RFS terpenuhi'}
                        autoFocus={tolak}
                    />
                    {form.errors.catatan && <div className="invalid-feedback d-block">{form.errors.catatan}</div>}
                </ModalBody>
                <ModalFooter>
                    <button type="button" className="btn btn-light" onClick={onTutup} disabled={form.processing}>Batal</button>
                    <button type="submit" className={`btn ${tolak ? 'btn-danger' : 'btn-success'}`} disabled={form.processing}>
                        {form.processing ? 'Mengirim ke Marketing…' : tolak ? 'Tolak Dokumen' : 'Setujui'}
                    </button>
                </ModalFooter>
            </form>
        </Modal>
    );
}

/** Posisi dokumen bila tidak sedang menunggu keputusan user ini. */
function StatusPosisi({ d, butuhIzin }) {
    const terakhir = d.keputusan_direktur[0];
    const isi = butuhIzin
        ? { warna: 'warning', Ikon: Lock, judul: 'Menunggu keputusan Direktur', teks: 'Akun Anda hanya bisa melihat. Keputusan diambil oleh pejabat dengan hak "Setujui / tolak dokumen tahap Direktur".' }
        : {
            proses: { warna: 'info', Ikon: Clock, judul: `Belum sampai tahap Direktur${d.tahap_sekarang ? ` · sedang di ${d.tahap_sekarang}` : ''}`, teks: null },
            disetujui: { warna: 'success', Ikon: CheckCircle, judul: `Disetujui Direktur${terakhir ? ` oleh ${terakhir.nama} · ${waktu(terakhir.waktu)}` : ''}`, teks: [terakhir?.catatan, d.status_dokumen && `Posisi sekarang: ${d.status_dokumen}`].filter(Boolean).join('\n') },
            ditolak: { warna: 'danger', Ikon: XCircle, judul: `Ditolak Direktur${terakhir ? ` oleh ${terakhir.nama} · ${waktu(terakhir.waktu)}` : ''}`, teks: d.alasan_ditolak ? `Alasan: ${d.alasan_ditolak}\nDikembalikan ke pengaju untuk direvisi di aplikasi Marketing.` : null },
            berhenti: { warna: 'secondary', Ikon: Info, judul: `Berhenti sebelum tahap Direktur${d.status_dokumen ? ` (${d.status_dokumen})` : ''}`, teks: d.alasan_ditolak ? `Alasan: ${d.alasan_ditolak}` : null },
        }[d.status];
    if (!isi) return null;
    const { warna, Ikon, judul, teks: keterangan } = isi;

    return (
        <div className={`alert alert-light-${warna} d-flex gap-2`} role="status">
            <Ikon size={18} className="flex-shrink-0" />
            <div>
                <strong>{judul}</strong>
                {keterangan && <div style={{ whiteSpace: 'pre-line' }}>{keterangan}</div>}
            </div>
        </div>
    );
}

export default function Show({ dokumen: d, bisaProses, butuhIzin }) {
    const { flash } = usePage().props;
    const [keputusan, setKeputusan] = useState(null);

    useEffect(() => {
        if (flash?.sukses) notify(flash.sukses, 'success');
        if (flash?.gagal) notify(flash.gagal, 'danger', 6000);
    }, [flash]);

    return (
        <>
            <PageHeader title={d.nomor} crumbs={[{ label: 'Approval', href: '/approval' }]} />
            <div className="container-fluid">
                <div className="card">
                    <div className="card-body d-flex flex-wrap align-items-center gap-3">
                        <div className="me-auto">
                            <span className="badge badge-light-primary mb-1">{d.jenis_label}</span>
                            <h4 className="mb-1">{d.judul}</h4>
                            <p className="f-light mb-0">
                                {[d.subjudul, d.pengaju && `Diajukan ${d.pengaju}${d.pengaju_jabatan ? ` (${d.pengaju_jabatan})` : ''}`, d.branch && `Branch ${d.branch}`].filter(Boolean).join(' · ')}
                            </p>
                        </div>
                        <div className="text-end">
                            <small className="f-light d-block">{d.nilai_label ?? 'Nilai'}</small>
                            <h4 className="mb-1">{rupiah(d.nilai)}</h4>
                            <span className={`badge badge-light-${d.status_warna}`}>{d.status_label}</span>
                        </div>
                    </div>
                </div>

                {bisaProses ? (
                    <KartuAksi
                        judul="Keputusan Direktur"
                        keterangan={`Semua tahap sebelumnya sudah menyetujui. Menunggu Anda sejak ${waktu(d.menunggu_sejak)} (${lamaWaktu(d.menunggu_sejak)}). Periksa ringkasan dan timeline di bawah, lalu setujui atau tolak.`}
                        kanan={<span className="f-w-600 text-nowrap">{rupiah(d.nilai)}</span>}
                    >
                        <div className="card-body kartu-aksi-tombol">
                            <button type="button" className="btn btn-outline-danger" onClick={() => setKeputusan('ditolak')}><X size={16} />Tolak</button>
                            <button type="button" className="btn btn-success" onClick={() => setKeputusan('disetujui')}><Check size={16} />Setujui</button>
                        </div>
                    </KartuAksi>
                ) : <StatusPosisi d={d} butuhIzin={butuhIzin} />}

                <div className="card">
                    <div className="card-header pb-0 d-flex flex-wrap align-items-center gap-2">
                        <h5 className="mb-0 me-auto">Timeline Approval</h5>
                        <span className="f-light small">Klik titik untuk melihat detail</span>
                    </div>
                    <div className="card-body">
                        <TimelineApproval timeline={d.timeline} />
                        {d.putaran > 1 && <small className="d-block f-light mt-3">Pengajuan ke-{d.putaran}: sudah direvisi setelah ditolak. Keputusan sebelumnya ada di detail tiap titik.</small>}
                    </div>
                </div>

                <div className="row">
                    <Kartu
                        judul={`Ringkasan ${d.jenis_label}`}
                        col={d.keputusan_direktur.length > 0 ? 'col-xl-7' : 'col-12'}
                        kanan={d.url && <a href={d.url} target="_blank" rel="noreferrer" className="btn btn-sm btn-light" title="Butuh akses ke aplikasi Marketing"><ExternalLink size={13} className="me-1" />Buka di Marketing</a>}
                    >
                        <dl className="row mb-0">
                            {d.ringkasan.map((r, i) => (
                                <div className="col-sm-6 mb-3" key={`${r.label}-${i}`}>
                                    <dt className="f-light fw-normal small">{r.label}</dt>
                                    <dd className="mb-0 f-w-500" style={{ whiteSpace: 'pre-line' }}>{teks(r.nilai)}</dd>
                                </div>
                            ))}
                        </dl>
                    </Kartu>

                    {d.keputusan_direktur.length > 0 && (
                        <Kartu judul="Riwayat Keputusan Direktur" col="col-xl-5">
                            <ul className="list-unstyled mb-0">
                                {d.keputusan_direktur.map((k, i) => {
                                    const setuju = k.keputusan === 'disetujui';
                                    const Ikon = setuju ? CheckCircle : XCircle;
                                    return (
                                        <li key={i} className={i > 0 ? 'border-top pt-2 mt-2' : ''}>
                                            <div className="d-flex align-items-center gap-2">
                                                <Ikon size={15} className={setuju ? 'font-success' : 'font-danger'} />
                                                <span className="f-w-600">{setuju ? 'Disetujui' : 'Ditolak'}</span>
                                                <small className="f-light ms-auto">Pengajuan ke-{k.putaran}</small>
                                            </div>
                                            <small className="d-block f-light">{k.nama ?? '-'}{k.jabatan ? ` · ${k.jabatan}` : ''} · {waktu(k.waktu)}</small>
                                            {k.catatan && <div className="small mt-1" style={{ whiteSpace: 'pre-line' }}>{k.catatan}</div>}
                                        </li>
                                    );
                                })}
                            </ul>
                        </Kartu>
                    )}

                    {d.lampiran.length > 0 && (
                        <Kartu judul={`Lampiran (${d.lampiran.length})`} col="col-12">
                            <div className="lampiran-galeri">
                                {d.lampiran.map((l) => (
                                    <a key={l.id} href={l.url} target="_blank" rel="noreferrer" className="lampiran-kartu" title={l.nama}>
                                        {l.gambar ? <img src={l.url} alt={l.nama} loading="lazy" /> : <span className="lampiran-ikon-besar"><IkonFile size={28} /></span>}
                                        <span className="small text-truncate d-block">{l.label ?? l.nama}</span>
                                        <small className="f-light d-block text-truncate">{l.label ? `${l.nama} · ` : ''}{ukuranFile(l.ukuran)}</small>
                                    </a>
                                ))}
                            </div>
                        </Kartu>
                    )}
                </div>
                <small className="f-light d-block mb-4">
                    <AlertCircle size={12} className="me-1" />Diajukan {waktu(d.diajukan_at)} · Data Marketing diperbarui {waktu(d.disinkron_at)}
                </small>
            </div>

            <ModalKeputusan dokumen={d} keputusan={keputusan} onTutup={() => setKeputusan(null)} />
        </>
    );
}
