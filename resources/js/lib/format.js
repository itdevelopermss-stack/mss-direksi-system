// Format angka & tanggal gaya Indonesia (disalin dari aplikasi MSS Finance agar tampilan seragam)
const fmtTanggal = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
const fmtWaktu = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

export const rupiah = (n) => `Rp ${Number(n || 0).toLocaleString('id-ID')}`;

export const angka = (n) => Number(n || 0).toLocaleString('id-ID');

export const persen = (n) => `${Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 2 })}%`;

export const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

// Angka 0–9999 dalam kata, mis. 2025 → "Dua Ribu Dua Puluh Lima" (tanggal & tahun di surat)
export const terbilang = (n) => {
    const SATUAN = ['', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];
    const kata = (x) => {
        if (x < 12) return SATUAN[x];
        if (x < 20) return `${SATUAN[x - 10]} Belas`;
        if (x < 100) return `${SATUAN[Math.floor(x / 10)]} Puluh ${kata(x % 10)}`;
        if (x < 200) return `Seratus ${kata(x - 100)}`;
        if (x < 1000) return `${SATUAN[Math.floor(x / 100)]} Ratus ${kata(x % 100)}`;
        if (x < 2000) return `Seribu ${kata(x - 1000)}`;
        return `${kata(Math.floor(x / 1000))} Ribu ${kata(x % 1000)}`;
    };
    return kata(Number(n)).trim() || 'Nol';
};

export const waktu = (s) => (s ? fmtWaktu.format(new Date(s)) : '-');

// "2026-12-20" → 20 Des 2026 (tanpa geser zona waktu)
export const tanggal = (s) => {
    if (!s) return '-';
    const [y, m, d] = String(s).slice(0, 10).split('-').map(Number);
    return fmtTanggal.format(new Date(y, m - 1, d));
};

export const teks = (v) => (v === null || v === undefined || v === '' ? '-' : v);

// Ukuran file, mis. 1,2 MB / 350 KB
export const ukuranFile = (byte) => {
    const n = Number(byte) || 0;
    if (n >= 1048576) return `${(n / 1048576).toLocaleString('id-ID', { maximumFractionDigits: 1 })} MB`;
    return `${Math.max(1, Math.round(n / 1024))} KB`;
};

// Lama waktu sejak s sampai sekarang, mis. "2 hari 3 jam"
export const lamaWaktu = (s) => {
    if (!s) return '-';
    const menit = Math.max(0, Math.floor((Date.now() - new Date(s).getTime()) / 60000));
    const hari = Math.floor(menit / 1440);
    const jam = Math.floor((menit % 1440) / 60);
    if (hari > 0) return `${hari} hari${jam ? ` ${jam} jam` : ''}`;
    if (jam > 0) return `${jam} jam`;
    return `${menit} menit`;
};

/**
 * Inisial avatar dari nama: huruf pertama dua kata pertama.
 * Teks dalam kurung dan tanda baca diabaikan, mis. "Joko (Sales Metro Bekasi)" -> "J".
 */
export function inisial(nama = '') {
    const teks = String(nama ?? '');
    const huruf = (kata) => kata.match(/[\p{L}\p{N}]/u)?.[0] ?? '';
    const hasil = teks.replace(/[([][^)\]]*[)\]]?/g, ' ').split(/\s+/).map(huruf).filter(Boolean).slice(0, 2).join('');
    return (hasil || huruf(teks)).toUpperCase();
}
