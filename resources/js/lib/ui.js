import { usePage } from '@inertiajs/react';

// Toast global sederhana: notify('Pesan', 'success' | 'danger' | 'info' | 'warning', durasiMs)
export const notify = (message, type = 'success', duration = 3500) => window.dispatchEvent(new CustomEvent('app:toast', { detail: { message, type, duration } }));

/**
 * Dialog konfirmasi di tengah layar (Components/DialogKonfirmasi), pengganti window.confirm. Hasil: Promise<boolean>.
 * Contoh: if (!(await konfirmasi({ judul: 'Hapus data?', pesan: '…', label: 'Ya, Hapus', warna: 'danger' }))) return;
 * warna: primary (bawaan) | success | warning | danger.
 */
export const konfirmasi = (opsi) => new Promise((resolve) => window.dispatchEvent(new CustomEvent('app:konfirmasi', {
    detail: { ...(typeof opsi === 'string' ? { pesan: opsi } : opsi), resolve },
})));

/**
 * Cek permission user (dari PT MSS SSO) untuk menampilkan menu/tombol, mis. bisa('dashboard.view').
 * Hanya untuk tampilan: server tetap memeriksa permission di setiap route.
 */
export function useBisa() {
    const { auth } = usePage().props;
    return (izin) => !!auth.user?.super_admin || (auth.permissions ?? []).includes(izin);
}
