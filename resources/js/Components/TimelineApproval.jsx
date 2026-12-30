import { Fragment, useEffect, useState } from 'react';
import { Check, ChevronDown, ChevronUp, Clock, Minus, Send, X } from 'react-feather';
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

// Timeline lebih panjang dari ini bisa diringkas: hanya tahap di sekitar posisi saat ini yang tampil (sama dengan Marketing).
const BATAS_RINGKAS = 6;
const LEBAR_RINGKAS = 5;
const KUNCI_SIMPAN = 'timeline-ringkas';

/** Indeks titik yang sedang berjalan: menunggu / ditolak, lalu titik pertama yang belum, atau titik terakhir bila semua selesai. */
function posisiSaatIni(timeline) {
    const aktif = timeline.findIndex((t) => ['menunggu', 'ditolak'].includes(t.status));
    if (aktif >= 0) return aktif;
    const belum = timeline.findIndex((t) => t.status === 'belum');
    return belum >= 0 ? Math.max(belum - 1, 0) : timeline.length - 1;
}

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
 * Timeline lebih dari 6 tahap tampil ringkas (5 tahap di sekitar posisi saat ini + progres); tombol "Tampilkan semua" /
 * "Ringkas", pilihan terakhir diingat di browser.
 */
export default function TimelineApproval({ timeline }) {
    const [kunciDibuka, setKunciDibuka] = useState(null);
    const dibuka = timeline.find((t) => t.kunci === kunciDibuka);
    const tutup = () => setKunciDibuka(null);

    // Ringkas / tampilkan semua; pilihan terakhir diingat di browser
    const [ringkas, setRingkas] = useState(true);
    useEffect(() => {
        if (window.localStorage.getItem(KUNCI_SIMPAN) === '0') setRingkas(false);
    }, []);
    const ubahRingkas = () => {
        const nilai = !ringkas;
        setRingkas(nilai);
        window.localStorage.setItem(KUNCI_SIMPAN, nilai ? '1' : '0');
    };

    if (!timeline.length) return null;

    const bisaRingkas = timeline.length > BATAS_RINGKAS;
    const diringkas = bisaRingkas && ringkas;
    const posisi = posisiSaatIni(timeline);
    const awal = diringkas ? Math.max(0, Math.min(posisi - Math.floor(LEBAR_RINGKAS / 2), timeline.length - LEBAR_RINGKAS)) : 0;
    const tampil = diringkas ? timeline.slice(awal, awal + LEBAR_RINGKAS) : timeline;
    const jumlahSelesai = timeline.filter((t) => ['selesai', 'disetujui'].includes(t.status)).length;
    const sesudahnya = timeline.length - awal - tampil.length;

    return (
        <>
            {bisaRingkas && (
                <div className="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <div className="progress flex-grow-1" style={{ height: 6, minWidth: 120 }} role="progressbar" aria-label="Progres tahap" aria-valuenow={jumlahSelesai} aria-valuemin={0} aria-valuemax={timeline.length}>
                        <div className="progress-bar bg-success" style={{ width: `${(jumlahSelesai / timeline.length) * 100}%` }} />
                    </div>
                    <span className="small f-light text-nowrap">{jumlahSelesai} dari {timeline.length} tahap selesai</span>
                    <button type="button" className="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" onClick={ubahRingkas} aria-expanded={!diringkas}>
                        {diringkas ? <><ChevronDown size={14} />Tampilkan semua ({timeline.length})</> : <><ChevronUp size={14} />Ringkas</>}
                    </button>
                </div>
            )}
            {diringkas && awal > 0 && (
                <button type="button" className="btn btn-link btn-sm p-0 mb-2 small" onClick={ubahRingkas}>… {awal} tahap sebelumnya</button>
            )}
            <div className="ta-wadah">
                <ol className={`timeline-approval ${tampil.length > 6 ? 'ta-panjang' : ''} ${tampil.length > 12 ? 'ta-tujuh' : ''}`}>
                    {tampil.map((t, j) => {
                        const i = awal + j;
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
            {diringkas && sesudahnya > 0 && (
                <div className="text-end mt-2">
                    <button type="button" className="btn btn-link btn-sm p-0 small" onClick={ubahRingkas}>{sesudahnya} tahap berikutnya …</button>
                </div>
            )}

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
