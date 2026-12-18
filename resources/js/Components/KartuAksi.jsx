import { useEffect, useRef } from 'react';
import { Zap } from 'react-feather';

/**
 * Kartu tindakan: dipasang tepat di bawah kartu Timeline saat dokumen menunggu tindakan pengguna (approve, isi form,
 * unggah). Ditandai "Perlu tindakan Anda", dan halaman bergulir ke kartu ini saat dibuka bila letaknya jauh di bawah
 * layar (mis. timeline vertikal di HP). Isi kartu (children) memuat .card-body sendiri.
 * aktif=false: kartu biasa berjudul sama, untuk kartu tahap yang hanya kadang butuh tindakan.
 */
export default function KartuAksi({ judul, keterangan, kanan, aktif = true, label = 'Perlu tindakan Anda', id, children }) {
    const ref = useRef(null);

    useEffect(() => {
        if (!aktif) return undefined;
        const jeda = setTimeout(() => {
            const el = ref.current;
            if (el && el.getBoundingClientRect().top > window.innerHeight * 0.75) el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 300);
        return () => clearTimeout(jeda);
    }, [aktif]);

    if (!aktif) {
        return (
            <div className="card" id={id}>
                <div className="card-header pb-0 d-flex flex-wrap align-items-center gap-2">
                    <div className="me-auto">
                        <h5 className="mb-0">{judul}</h5>
                        {keterangan && <p className="f-light mb-0 mt-1">{keterangan}</p>}
                    </div>
                    {kanan}
                </div>
                {children}
            </div>
        );
    }

    return (
        <section ref={ref} id={id} className="card kartu-aksi" aria-label={`${label}: ${judul}`}>
            <div className="card-header kartu-aksi-kepala">
                <div className="kartu-aksi-ikon" aria-hidden="true"><Zap size={18} /></div>
                <div className="kartu-aksi-judul">
                    <div className="kartu-aksi-label">{label}</div>
                    <h5 className="mb-0">{judul}</h5>
                    {keterangan && <div className="kartu-aksi-keterangan">{keterangan}</div>}
                </div>
                {kanan && <div className="kartu-aksi-kanan">{kanan}</div>}
            </div>
            {children}
        </section>
    );
}
