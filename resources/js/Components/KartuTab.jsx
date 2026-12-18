import { Link } from '@inertiajs/react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'react-feather';

// Tepi kanan tab terakhir; scrollWidth tidak dipakai karena ikut menghitung lengkungan di luar tab
const ujungTab = (pita) => pita.lastElementChild.offsetLeft + pita.lastElementChild.offsetWidth;

/**
 * Kartu dengan tab gaya map folder: tab aktif menyatu dengan isi kartu, tab lain di pita abu-abu di belakangnya (gaya
 * .kartu-tab di mss.css). Dipakai sama persis di semua aplikasi MSS.
 *
 * tabs = [[nilai, label, jumlah?], ...]; kurang dari dua tab: kartu biasa. Dengan `tautan`, nilai tab adalah alamat
 * halaman dan tabnya berupa link. Tab yang tidak muat bisa digeser.
 */
export default function KartuTab({ tabs = [], aktif, onPilih, tautan = false, label = 'Filter', children }) {
    const pita = useRef(null);
    const sudahTampil = useRef(false);
    // geser*: masih ada tab di luar layar; rapat*: tab aktif menempel di tepi kartu, sudut isinya harus lurus
    const [posisi, setPosisi] = useState({ geserKiri: false, geserKanan: false, rapatKiri: tabs[0]?.[0] === aktif, rapatKanan: false });

    const ukur = () => {
        const el = pita.current;
        if (!el) return;
        const kiri = el.scrollLeft;
        const kanan = kiri + el.clientWidth;
        const tombol = el.querySelector('.aktif');
        const awal = tombol?.offsetLeft;
        const akhir = awal + tombol?.offsetWidth;
        const baru = {
            geserKiri: kiri > 1,
            geserKanan: kanan < ujungTab(el) - 1,
            rapatKiri: awal <= kiri + 1 && akhir > kiri,
            rapatKanan: akhir >= kanan - 1 && awal < kanan,
        };
        setPosisi((lama) => (Object.keys(baru).every((k) => lama[k] === baru[k]) ? lama : baru));
    };

    // Tab aktif selalu terlihat, di tengah pita bila tabnya banyak
    const pusatkan = (behavior) => {
        const el = pita.current;
        const tombol = el?.querySelector('.aktif');
        if (tombol) el.scrollTo({ left: Math.min(tombol.offsetLeft - (el.clientWidth - tombol.offsetWidth) / 2, ujungTab(el) - el.clientWidth), behavior });
        ukur();
    };

    useLayoutEffect(() => {
        pusatkan(sudahTampil.current ? 'smooth' : 'instant');
        sudahTampil.current = true;
    }, [aktif]);

    // Lebar berubah: jendela, sidebar, huruf selesai dimuat, atau angka jumlah
    useEffect(() => {
        if (!pita.current) return undefined;
        const pengamat = new ResizeObserver(() => pusatkan('smooth'));
        [pita.current, ...pita.current.children].forEach((el) => pengamat.observe(el));
        return () => pengamat.disconnect();
    }, [tabs.length]);

    if (tabs.length < 2) return <div className="card"><div className="card-body">{children}</div></div>;

    const geser = (arah) => pita.current.scrollBy({ left: arah * pita.current.clientWidth * 0.7, behavior: 'smooth' });
    const isi = (teks, jumlah) => <span>{teks}{jumlah !== undefined && <small className="kartu-tab-jumlah">{jumlah}</small>}</span>;
    const kelas = (nilai) => `kartu-tab-tombol ${nilai === aktif ? 'aktif' : ''}`;

    return (
        <div className="card kartu-tab">
            <div className="kartu-tab-atas">
                <div className={`kartu-tab-pita ${tabs.length > 4 ? 'banyak' : ''}`} ref={pita} role="group" aria-label={label} onScroll={ukur}>
                    {tabs.map(([nilai, teks, jumlah]) => (tautan
                        ? <Link key={nilai} href={nilai} className={kelas(nilai)} aria-current={nilai === aktif ? 'page' : undefined}>{isi(teks, jumlah)}</Link>
                        : <button type="button" key={nilai ?? ''} className={kelas(nilai)} aria-pressed={nilai === aktif} onClick={() => onPilih(nilai)}>{isi(teks, jumlah)}</button>
                    ))}
                </div>
                {posisi.geserKiri && <button type="button" className="kartu-tab-geser kiri" aria-label="Geser tab ke kiri" onClick={() => geser(-1)}><ChevronLeft size={18} /></button>}
                {posisi.geserKanan && <button type="button" className="kartu-tab-geser kanan" aria-label="Geser tab ke kanan" onClick={() => geser(1)}><ChevronRight size={18} /></button>}
            </div>
            <div className={`card-body kartu-tab-isi ${posisi.rapatKiri ? 'rapat-kiri' : ''} ${posisi.rapatKanan ? 'rapat-kanan' : ''}`}>{children}</div>
        </div>
    );
}
