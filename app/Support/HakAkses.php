<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Str;
use ReflectionClass;

/**
 * Daftar permission aplikasi Direksi (sistem "direksi" di SSO), untuk Direktur & jajaran direksi. Nilainya diatur per
 * role di PT MSS SSO Induk (Admin › Roles, sistem Direksi) dan dikirim lewat claims "permissions" saat login.
 * Permission "*" berarti semua akses.
 */
final class HakAkses
{
    public const DASHBOARD = 'dashboard.view';

    /** Menu Approval: dokumen dari aplikasi lain yang punya tahap Direktur (saat ini Marketing). */
    public const APPROVAL = 'approval.view';

    /**
     * Menyetujui / menolak dokumen tahap Direktur. Harus dimiliki secara eksplisit ("*" Super Admin tidak dihitung),
     * sama dengan aturan approval di Marketing: keputusan Direktur harus oleh pejabatnya.
     */
    public const APPROVAL_PROSES = 'approval.proses';

    /** Menu Ringkasan Divisi: angka utama tiap divisi (Marketing, Finance, HR) diambil langsung dari aplikasinya. */
    public const RINGKASAN = 'ringkasan.view';

    /**
     * Kelompok & label permission di katalog SSO Induk (form Role). Permission yang tidak tercantum diberi label otomatis.
     *
     * @var array<string, array{string, string}> permission => [kelompok, label]
     */
    public const KATALOG = [
        self::DASHBOARD => ['Dashboard', 'Lihat dashboard'],
        self::APPROVAL => ['Approval', 'Lihat dokumen yang menunggu keputusan Direktur'],
        self::APPROVAL_PROSES => ['Approval', 'Setujui / tolak dokumen tahap Direktur'],
        self::RINGKASAN => ['Ringkasan Divisi', 'Lihat angka utama tiap divisi'],
    ];

    /** Label otomatis untuk aksi di akhir nama permission (mis. petty_cash.create → Tambah). */
    private const AKSI = [
        'view' => 'Lihat',
        'read' => 'Lihat',
        'create' => 'Tambah',
        'update' => 'Ubah',
        'write' => 'Ubah',
        'delete' => 'Hapus',
        'export' => 'Export',
        'manage' => 'Kelola',
    ];

    /**
     * Katalog permission untuk PT MSS SSO Induk (GET /sso/permissions, dibaca otomatis tiap jam): semua konstanta
     * permission di kelas ini sesuai urutan penulisan. Permission baru cukup ditambahkan sebagai konstanta; kelompok
     * & labelnya diambil dari KATALOG, atau dibuat otomatis dari namanya bila belum tercantum.
     *
     * @return list<array{key: string, label: string, group: string}>
     */
    public static function katalog(): array
    {
        $izin = array_values(array_unique(array_filter(
            (new ReflectionClass(self::class))->getConstants(),
            fn (mixed $nilai): bool => is_string($nilai) && preg_match('/^[a-z0-9_]+(\.[a-z0-9_]+)+$/', $nilai) === 1,
        )));

        return array_map(function (string $key): array {
            [$kelompok, $label] = self::KATALOG[$key] ?? [
                Str::headline(str_replace('.', ' ', Str::beforeLast($key, '.'))),
                self::AKSI[Str::afterLast($key, '.')] ?? Str::headline(Str::afterLast($key, '.')),
            ];

            return ['key' => $key, 'label' => $label, 'group' => $kelompok];
        }, $izin);
    }

    /**
     * Halaman yang dibuka setelah login, sesuai urutan menu: halaman pertama yang boleh diakses user.
     */
    public static function halamanAwal(User $user): ?string
    {
        $urutan = [
            self::DASHBOARD => '/dashboard',
            self::APPROVAL => '/approval',
            self::RINGKASAN => '/ringkasan-divisi',
        ];

        foreach ($urutan as $izin => $url) {
            if ($user->punyaIzin($izin)) {
                return $url;
            }
        }

        return null;
    }
}
