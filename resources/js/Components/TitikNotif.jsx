import { usePage } from '@inertiajs/react';

// Jumlah item yang menunggu tindakan user pada satu menu (menu ber-submenu: jumlah semua submenunya), dari prop
// bersama notifikasi (App\Support\Notifikasi): { "/approval": 3, ... }
export function useNotif() {
    const notifikasi = usePage().props.notifikasi ?? {};
    return (item) => (item.children ?? [item]).reduce((n, c) => n + (notifikasi[c.href] ?? 0), 0);
}

// Badge merah berisi jumlah item yang menunggu tindakan di menu sidebar / navigasi HP (maks. 99+)
export default function TitikNotif({ jumlah, className = '' }) {
    if (!jumlah) return null;
    const teks = `${jumlah} perlu tindakan`;
    const angka = jumlah > 99 ? '99+' : String(jumlah);
    return (
        <span className={`notif-dot notif-dot-angka ${className}`} title={teks} role="img" aria-label={teks}>
            {angka}
        </span>
    );
}
