/*
 * Tabel biasa menjadi kartu di HP (lebar ≤ 575px, gayanya di public/cuba/css/mss.css bagian "Tabel jadi kartu di HP").
 * Tiap sel diberi data-label dari judul kolomnya; sel pertama jadi judul kartu, kolom Aksi di bawah kartu. Tabel yang
 * sudah punya tampilan kartu sendiri (TabelData: .dt-has-cards) atau diberi class tabel-tetap tidak diubah.
 * Penanda memakai atribut data-* (bukan class) agar tidak tertimpa saat React merender ulang.
 * File ini sama di semua aplikasi MSS: ubah di satu aplikasi, salin ke aplikasi lain.
 */
const PILIH = '.table-responsive table.table';

const teks = (el) => (el?.textContent ?? '').replace(/\s+/g, ' ').trim();
const hanyaCentang = (td) => !!td.querySelector('input[type=checkbox], input[type=radio]') && teks(td) === '';
const berisiTombol = (td) => !!td.querySelector('button, a.btn, .btn, .action-group') && teks(td).length <= 40;

function judulKolom(tabel) {
    const baris = tabel.tHead?.rows;
    if (!baris?.length) return null;
    const judul = [];
    for (const th of baris[baris.length - 1].cells) {
        for (let i = 0; i < (th.colSpan || 1); i += 1) judul.push(teks(th));
    }
    return judul;
}

function tandai(el, atribut, nilai) {
    if (nilai === null) {
        if (el.hasAttribute(atribut)) el.removeAttribute(atribut);
    } else if (el.getAttribute(atribut) !== nilai) {
        el.setAttribute(atribut, nilai);
    }
}

function labeli(tabel) {
    if (tabel.closest('.dt-has-cards, .tabel-tetap') || tabel.classList.contains('tabel-tetap')) return;
    const judul = judulKolom(tabel);
    if (!judul || judul.length < 2) return;
    tandai(tabel, 'data-hp-tabel', '');

    for (const bagian of [...tabel.tBodies, ...(tabel.tFoot ? [tabel.tFoot] : [])]) {
        for (const tr of bagian.rows) {
            const sel = [...tr.cells];
            // Baris kosong / keterangan selebar tabel: tampil apa adanya
            if (sel.length === 1) {
                tandai(sel[0], 'data-hp', 'penuh');
                tandai(sel[0], 'data-label', null);
                continue;
            }
            let kolom = 0;
            let adaJudul = false;
            for (const td of sel) {
                const label = judul[kolom] ?? '';
                kolom += td.colSpan || 1;
                tandai(td, 'data-label', label || null);
                let jenis = null;
                if (hanyaCentang(td)) jenis = 'centang';
                else if (/^(aksi|action|actions)$/i.test(label) || (!label && berisiTombol(td))) jenis = 'aksi';
                else if (!adaJudul) { jenis = 'judul'; adaJudul = true; }
                else if (!label) jenis = 'penuh';
                tandai(td, 'data-hp', jenis);
            }
        }
    }
}

let antre = 0;
const jalankan = () => {
    antre = 0;
    document.querySelectorAll(PILIH).forEach(labeli);
};

export function pasangTabelHp() {
    if (typeof window === 'undefined' || typeof MutationObserver === 'undefined') return;
    jalankan();
    new MutationObserver(() => {
        if (!antre) antre = requestAnimationFrame(jalankan);
    }).observe(document.body, { childList: true, subtree: true, characterData: true });
}
