// Pemeriksaan & persiapan gambar di browser. Batasnya sama dengan PT MSS SSO (TandaTangan & SsoProfilController), yang tetap
// memeriksa ulang setiap file sebelum disimpan.
const MIN_TRANSPARAN = 0.3;
const MIN_GORESAN = 0.002;
const MAKS_SISI = 4000;
const SISI_FOTO = 512;

const muatGambar = (file) => new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const img = new Image();
    img.onload = () => { URL.revokeObjectURL(url); resolve(img); };
    img.onerror = () => { URL.revokeObjectURL(url); reject(new Error('gambar tidak terbaca')); };
    img.src = url;
});

/** Pesan galat bila file bukan PNG tanda tangan berlatar transparan (sudah remove bg), atau null bila sesuai. */
export async function periksaTtd(file) {
    if (file.type !== 'image/png') return 'Tanda tangan harus file PNG.';
    if (file.size > 2 * 1024 * 1024) return 'Ukuran tanda tangan maksimal 2 MB.';

    let img;
    try {
        img = await muatGambar(file);
    } catch {
        return 'File tanda tangan bukan PNG yang valid.';
    }

    const { naturalWidth: w, naturalHeight: h } = img;
    if (w < 100 || h < 40 || w > MAKS_SISI || h > MAKS_SISI) {
        return `Ukuran gambar tanda tangan minimal 100×40 dan maksimal ${MAKS_SISI}×${MAKS_SISI} piksel.`;
    }

    const skala = Math.min(1, Math.sqrt(40000 / (w * h)));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(w * skala));
    canvas.height = Math.max(1, Math.round(h * skala));
    const ctx = canvas.getContext('2d');
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    const { data } = ctx.getImageData(0, 0, canvas.width, canvas.height);

    let transparan = 0;
    let goresan = 0;
    for (let i = 3; i < data.length; i += 4) {
        if (data[i] <= 15) transparan += 1;
        else if (data[i] >= 128) goresan += 1;
    }
    const total = data.length / 4;
    if (transparan / total < MIN_TRANSPARAN) return 'Latar tanda tangan belum transparan. Hapus background-nya dulu (remove bg), lalu unggah ulang PNG-nya.';
    if (goresan / total < MIN_GORESAN) return 'Tanda tangan tidak terlihat: gambar hampir seluruhnya transparan.';

    return null;
}

/**
 * Potong foto menjadi persegi dari tengah dan kecilkan ke 512 piksel, jadi foto kamera HP yang besar tetap ringan diunggah dan
 * arahnya sudah benar. Melempar galat bila browser tidak bisa membaca filenya.
 */
export async function siapkanFoto(file) {
    const img = await muatGambar(file);
    const sisi = Math.min(img.naturalWidth, img.naturalHeight);
    const canvas = document.createElement('canvas');
    canvas.width = SISI_FOTO;
    canvas.height = SISI_FOTO;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, SISI_FOTO, SISI_FOTO);
    ctx.drawImage(img, (img.naturalWidth - sisi) / 2, (img.naturalHeight - sisi) / 2, sisi, sisi, 0, 0, SISI_FOTO, SISI_FOTO);

    const blob = await new Promise((resolve) => { canvas.toBlob(resolve, 'image/jpeg', 0.9); });
    if (!blob) throw new Error('foto tidak bisa diproses');

    return new File([blob], 'foto.jpg', { type: 'image/jpeg' });
}
