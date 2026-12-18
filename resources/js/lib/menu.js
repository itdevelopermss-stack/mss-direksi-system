// Menu sidebar Direksi. izin = permission dari PT MSS SSO (App\Support\HakAkses); menu tanpa izin disembunyikan.
export const MENU = [
    {
        title: 'Umum',
        items: [
            { title: 'Dashboard', icon: 'home', href: '/dashboard', izin: 'dashboard.view', label: 'Dash' },
            { title: 'Approval', icon: 'task', href: '/approval', izin: 'approval.view', label: 'Approval' },
        ],
    },
];

// Menu yang permission lihat-nya tidak dimiliki user disembunyikan; server tetap menolak aksesnya.
export const menuUntuk = (bisa) => MENU.map((group) => ({
    ...group,
    items: group.items.filter((item) => bisa(item.izin)),
})).filter((group) => group.items.length > 0);
