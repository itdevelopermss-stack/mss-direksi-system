// Menu sidebar Direksi. izin = permission dari PT MSS SSO (App\Support\HakAkses); menu tanpa izin disembunyikan.
export const MENU = [
    {
        title: 'Umum',
        items: [
            { title: 'Dashboard', icon: 'home', href: '/dashboard', izin: 'dashboard.view', label: 'Dash' },
            // Semua user (izin: null): ucapan selamat datang, moto hidup, saldo koperasi & data diri dari aplikasi HR
            { title: 'Dashboard Karyawan', icon: 'social', href: '/dashboard-karyawan', izin: null, label: 'Saya' },
            { title: 'Approval', icon: 'task', href: '/approval', izin: 'approval.view', label: 'Approval' },
            { title: 'Ringkasan Divisi', icon: 'charts', href: '/ringkasan-divisi', izin: 'ringkasan.view', label: 'Divisi' },
        ],
    },
];

// Menu yang permission lihat-nya tidak dimiliki user disembunyikan; server tetap menolak aksesnya.
export const menuUntuk = (bisa) => MENU.map((group) => ({
    ...group,
    items: group.items.filter((item) => !item.izin || bisa(item.izin)),
})).filter((group) => group.items.length > 0);
