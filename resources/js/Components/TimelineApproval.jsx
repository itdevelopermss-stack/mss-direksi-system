import { Fragment, useState } from 'react';
import { Check, Clock, Minus, Send, X } from 'react-feather';
import { Modal, ModalBody, ModalFooter, ModalHeader } from 'reactstrap';
import { lamaWaktu, waktu } from '../lib/format';

// Tampilan tiap status titik timeline (dari timeline approval pengajuan di aplikasi Marketing)
export const GAYA_TAHAP = {
    selesai: { warna: 'primary', Ikon: Send },
    disetujui: { warna: 'success', Ikon: Check },
    ditolak: { warna: 'danger', Ikon: X },
    menunggu: { warna: 'warning', Ikon: Clock },
    belum: { warna: 'secondary', Ikon: null },
    dilewati: { warna: 'secondary', Ikon: Minus },
};

// Judul riwayat di detail titik; titik approval lain = pengajuan sebelum revisi
const JUDUL_RIWAYAT = { verifikasi_otc: 'Riwayat verifikasi bukti', pengecekan_baa: 'Riwayat pengecekan BAA', pengecekan_jadwal: 'Riwayat reschedule' };

function Baris({ label, children }) {
    return (
        <div className="row mb-2">
            <dt className="col-sm-4 f-light fw-normal small">{label}</dt>
            <dd className="col-sm-8 mb-0 f-w-500" style={{ whiteSpace: 'pre-line' }}>{children}</dd>
        </div>
    );
}

/**
 * Timeline approval (hanya baca): Diajukan → Branch Manager → Marketing Manager → Direktur → Finance (pengajuan),
 * atau → Bukti OTC → Verifikasi Finance → Instalasi Metro (jalur Metro) → Pengecekan Jadwal → Menunggu Perangkat (bila ada perangkat) → Instalasi Teknis (Local Link, dan Metro dengan perangkat) → Aktivasi NOC → BAA Terbit → Pengecekan BAA → Internet Sudah
 * Aktif (PO).
 * Setiap titik bisa diklik untuk melihat detail: siapa yang memutuskan, kapan, catatan / alasan ditolak,
 * dan keputusan di pengajuan sebelumnya (sebelum revisi).
 */
export default function TimelineApproval({ timeline }) {
    const [kunciDibuka, setKunciDibuka] = useState(null);
    const dibuka = timeline.find((t) => t.kunci === kunciDibuka);
    const tutup = () => setKunciDibuka(null);

    if (!timeline.length) return null;

    return (
        <>
            <div className="ta-wadah">
                <ol className={`timeline-approval ${timeline.length > 6 ? 'ta-panjang' : ''} ${timeline.length > 12 ? 'ta-tujuh' : ''}`}>
                    {timeline.map((t, i) => {
                        const { warna, Ikon } = GAYA_TAHAP[t.status] ?? GAYA_TAHAP.belum;
                        const lanjut = ['selesai', 'disetujui'].includes(t.status);
                        return (
                            <li key={t.kunci} className={`ta-item ta-${t.status} ${lanjut ? 'ta-lanjut' : ''}`}>
                                <button type="button" className="ta-titik" onClick={() => setKunciDibuka(t.kunci)} aria-label={`Detail ${t.judul}: ${t.status_label}`}>
                                    <span className={`ta-lingkaran bg-${warna}`}>
                                        {Ikon ? <Ikon size={16} /> : <span className="small fw-bold">{i}</span>}
                                    </span>
                                    <span className="ta-teks">
                                        <span className="d-block f-w-600">{t.judul}</span>
                                        <span className={`d-block small ${warna === 'secondary' ? 'f-light' : `font-${warna}`}`}>{t.status_label}</span>
                                        {t.nama && <span className="d-block small f-light text-truncate">{t.nama}</span>}
                                        {t.waktu && <span className="d-block small f-light">{waktu(t.waktu)}</span>}
                                        {t.status === 'menunggu' && t.menunggu_sejak && <span className="d-block small f-light">Sudah {lamaWaktu(t.menunggu_sejak)}</span>}
                                    </span>
                                </button>
                            </li>
                        );
                    })}
                </ol>
            </div>

            <Modal isOpen={!!dibuka} toggle={tutup} centered>
                {dibuka && (
                    <>
                        <ModalHeader toggle={tutup}>{dibuka.judul}</ModalHeader>
                        <ModalBody>
                            <div className="mb-3">
                                <span className={`badge badge-light-${(GAYA_TAHAP[dibuka.status] ?? GAYA_TAHAP.belum).warna}`}>{dibuka.status_label}</span>
                            </div>
                            <dl className="mb-0">
                                <Baris label="Penanggung jawab">{['finance', 'verifikasi_otc'].includes(dibuka.kunci) ? 'Tim Finance' : dibuka.penanggung}</Baris>
                                {dibuka.tugas && <Baris label="Proses">{dibuka.tugas}</Baris>}
                                {dibuka.nama && <Baris label={dibuka.kunci === 'diajukan' ? 'Diajukan oleh' : dibuka.status === 'selesai' ? 'Diproses oleh' : 'Diputuskan oleh'}>{dibuka.nama}{dibuka.jabatan ? ` · ${dibuka.jabatan}` : ''}</Baris>}
                                {dibuka.waktu && <Baris label="Waktu">{waktu(dibuka.waktu)}</Baris>}
                                {dibuka.status === 'menunggu' && dibuka.menunggu_sejak && (
                                    <Baris label="Menunggu sejak">{waktu(dibuka.menunggu_sejak)} ({lamaWaktu(dibuka.menunggu_sejak)})</Baris>
                                )}
                                {dibuka.catatan && <Baris label={dibuka.status === 'ditolak' ? 'Alasan ditolak' : 'Catatan'}>{dibuka.catatan}</Baris>}
                                {dibuka.keterangan && <Baris label="Keterangan">{dibuka.keterangan}</Baris>}
                                {!dibuka.keterangan && dibuka.status === 'belum' && <Baris label="Keterangan">Tahap ini diproses setelah tahap sebelumnya disetujui.</Baris>}
                                {!dibuka.keterangan && dibuka.status === 'dilewati' && <Baris label="Keterangan">Ditolak di tahap sebelumnya, jadi tahap ini tidak diproses.</Baris>}
                            </dl>

                            {dibuka.riwayat?.length > 0 && (
                                <div className="mt-3">
                                    <h6 className="mb-2">{JUDUL_RIWAYAT[dibuka.kunci] ?? 'Riwayat pengajuan sebelumnya'}</h6>
                                    <ul className="list-group">
                                        {dibuka.riwayat.map((r) => (
                                            <li key={r.putaran} className="list-group-item">
                                                <div className="d-flex justify-content-between gap-2">
                                                    <span className="small f-light">{r.label ?? `Pengajuan ke-${r.putaran}`}</span>
                                                    <span className={`badge badge-light-${r.keputusan === 'ditolak' ? 'danger' : 'success'}`}>{r.keputusan_label}</span>
                                                </div>
                                                <div className="small f-w-500">{r.nama}{r.jabatan ? ` · ${r.jabatan}` : ''} · {waktu(r.waktu)}</div>
                                                {r.catatan && <div className="small f-light" style={{ whiteSpace: 'pre-line' }}>{r.catatan}</div>}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </ModalBody>
                        <ModalFooter>
                            <button type="button" className="btn btn-light" onClick={tutup}>Tutup</button>
                        </ModalFooter>
                    </>
                )}
            </Modal>
        </>
    );
}

const LABEL_MINI = { disetujui: 'disetujui', ditolak: 'ditolak', menunggu: 'sedang diproses', belum: 'belum', dilewati: 'tidak diproses' };

/** Timeline ringkas untuk baris tabel: satu titik per tahap, dengan judul tahap sebagai tooltip. */
export function TahapanMini({ tahapan }) {
    return (
        <div className="tahapan-mini" aria-hidden="true">
            {tahapan.map((t, i) => (
                <Fragment key={t.judul}>
                    {i > 0 && <span className="tm-garis" />}
                    <span className={`tm-titik tm-${t.status}`} title={`${t.judul}: ${LABEL_MINI[t.status] ?? t.status}`} />
                </Fragment>
            ))}
        </div>
    );
}
