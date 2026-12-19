// Kartu Ringkasan Divisi (menu Ringkasan Divisi & Dashboard). Data dari App\Support\RingkasanDivisi: bentuknya sama untuk
// semua divisi (kpi, tren, rincian, peringatan), jadi divisi baru cukup ditambahkan di server.
import { AlertCircle, AlertTriangle, ArrowDownRight, ArrowUpRight, ExternalLink, Info, Minus, WifiOff } from 'react-feather';
import { angka, rupiah, waktu } from '../lib/format';

const BULAN_SINGKAT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// Rupiah ringkas untuk angka besar di kartu, mis. Rp 28,5 jt; nilai lengkap tetap di tooltip
export const rupiahSingkat = (n) => {
    const x = Number(n || 0);
    const abs = Math.abs(x);
    const satu = (v, s) => `Rp ${v.toLocaleString('id-ID', { maximumFractionDigits: 1 })} ${s}`;
    if (abs >= 1e9) return satu(x / 1e9, 'M');
    if (abs >= 1e6) return satu(x / 1e6, 'jt');
    return rupiah(x);
};

export const formatNilai = (nilai, format, singkat = false) => {
    if (nilai === null || nilai === undefined) return '-';
    if (format === 'rupiah') return singkat ? rupiahSingkat(nilai) : rupiah(nilai);
    if (format === 'persen') return `${angka(nilai)}%`;
    return angka(nilai);
};

/** Perubahan dibanding bulan lalu; hijau bila arahnya baik (naik_baik), merah bila sebaliknya. */
export function Banding({ kpi }) {
    const { nilai, banding, format, naik_baik: naikBaik } = kpi;
    if (banding === null || banding === undefined || nilai === null) return null;
    const selisih = nilai - banding;
    if (selisih === 0) {
        return <span className="ringkasan-banding text-muted"><Minus size={12} /> sama dengan bulan lalu</span>;
    }
    const baik = selisih > 0 === naikBaik;
    const Panah = selisih > 0 ? ArrowUpRight : ArrowDownRight;
    const besar = banding > 0 && format !== 'persen'
        ? `${Math.abs(Math.round((selisih / banding) * 100)).toLocaleString('id-ID')}%`
        : formatNilai(Math.abs(selisih), format, true);
    return (
        <span className={`ringkasan-banding ${baik ? 'font-success' : 'font-danger'}`} title={`Bulan lalu: ${formatNilai(banding, format)}`}>
            <Panah size={13} /> {besar} <span className="text-muted">vs bulan lalu</span>
        </span>
    );
}

/** Tren 6 bulan: batang satu warna, bulan berjalan lebih tegas. Nilai tiap bulan muncul saat kursor di atas batang. */
export function TrenBatang({ tren }) {
    const data = tren?.data ?? [];
    if (data.length === 0) return null;
    const maks = Math.max(...data.map((d) => d.nilai), 1);
    const lebar = 100 / data.length;
    return (
        <div className="ringkasan-tren">
            <div className="d-flex justify-content-between align-items-baseline mb-1">
                <span className="small f-w-600">{tren.judul}</span>
                <span className="small text-muted">6 bulan terakhir</span>
            </div>
            <svg viewBox="0 0 100 44" preserveAspectRatio="none" className="ringkasan-tren-svg" role="img" aria-label={`Grafik ${tren.judul} 6 bulan terakhir`}>
                {data.map((d, i) => {
                    const tinggi = d.nilai > 0 ? Math.max((d.nilai / maks) * 40, 1.5) : 0.6;
                    return (
                        <g key={d.bulan} className={i === data.length - 1 ? 'ringkasan-batang-ini' : 'ringkasan-batang'}>
                            <rect x={i * lebar} y="0" width={lebar} height="44" fill="transparent" />
                            <rect x={i * lebar + lebar * 0.18} y={44 - tinggi} width={lebar * 0.64} height={tinggi} rx="1.2" />
                            <title>{`${BULAN_SINGKAT[Number(d.bulan.slice(5, 7)) - 1]} ${d.bulan.slice(0, 4)}: ${formatNilai(d.nilai, tren.format)}`}</title>
                        </g>
                    );
                })}
            </svg>
            <div className="d-flex ringkasan-tren-bulan">
                {data.map((d) => <span key={d.bulan} style={{ width: `${lebar}%` }}>{BULAN_SINGKAT[Number(d.bulan.slice(5, 7)) - 1]}</span>)}
            </div>
        </div>
    );
}

const IKON_PERINGATAN = { danger: AlertCircle, warning: AlertTriangle, info: Info };

export function Peringatan({ daftar }) {
    if (!daftar?.length) return null;
    return (
        <div className="ringkasan-peringatan-daftar">
            {daftar.map((p) => {
                const Ikon = IKON_PERINGATAN[p.tingkat] ?? Info;
                return (
                    <div key={p.teks} className={`ringkasan-peringatan ringkasan-peringatan-${p.tingkat}`}>
                        <Ikon size={14} /> <span>{p.teks}</span>
                    </div>
                );
            })}
        </div>
    );
}

/** Kartu divisi yang gagal diambil / belum diatur. */
export function KartuGagal({ divisi }) {
    return (
        <div className="ringkasan-gagal">
            <WifiOff size={22} />
            <p className="mb-0 mt-2 small">{divisi.pesan}</p>
        </div>
    );
}

/** Kartu lengkap satu divisi (menu Ringkasan Divisi). */
export function KartuDivisi({ divisi }) {
    const d = divisi.data;
    return (
        <div className="card ringkasan-kartu">
            <div className="card-header ringkasan-kepala">
                <div>
                    <h5 className="mb-0">{divisi.nama}</h5>
                    <span className="small text-muted">{d ? `${d.periode} · data per ${waktu(d.dihitung_at)}` : 'Tidak tersedia'}</span>
                </div>
                {d?.url && (
                    <a href={d.url} target="_blank" rel="noreferrer" className="btn btn-sm btn-outline-primary">
                        Buka {divisi.nama} <ExternalLink size={12} />
                    </a>
                )}
            </div>
            <div className="card-body">
                {divisi.status !== 'ok' ? <KartuGagal divisi={divisi} /> : (
                    <>
                        <Peringatan daftar={d.peringatan} />
                        <div className="row g-3 mb-3">
                            {d.kpi.map((k) => (
                                <div className="col-6 col-xl-3" key={k.kunci}>
                                    <div className="ringkasan-kpi">
                                        <span className="ringkasan-kpi-label">{k.label}</span>
                                        <span className="ringkasan-kpi-nilai" title={formatNilai(k.nilai, k.format)}>{formatNilai(k.nilai, k.format, true)}</span>
                                        {k.ket && <span className="ringkasan-kpi-ket">{k.ket}</span>}
                                        <Banding kpi={k} />
                                    </div>
                                </div>
                            ))}
                        </div>
                        <div className="row g-3">
                            <div className="col-lg-4">
                                <TrenBatang tren={d.tren} />
                            </div>
                            {d.rincian.map((r) => (
                                <div className="col-md-6 col-lg-4" key={r.judul}>
                                    <div className="ringkasan-rincian">
                                        <span className="small f-w-600 d-block mb-2">{r.judul}</span>
                                        {r.baris.length === 0 ? <span className="small text-muted">Belum ada data</span> : r.baris.map((b) => (
                                            <div className="ringkasan-baris" key={b.label}>
                                                <span className="ringkasan-baris-label">
                                                    {b.label}
                                                    {b.ket && <span className="d-block text-muted">{b.ket}</span>}
                                                </span>
                                                <span className={`ringkasan-baris-nilai ${b.nilai ? '' : 'text-muted'}`}>{formatNilai(b.nilai, b.format, true)}</span>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </>
                )}
            </div>
        </div>
    );
}
