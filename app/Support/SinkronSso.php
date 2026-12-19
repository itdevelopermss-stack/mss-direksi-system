<?php

namespace App\Support;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Samakan data user lokal (nama, email, divisi, jabatan, branch, role, permission) dengan PT MSS SSO, karena data akun
 * selalu dikelola di SSO. Dijalankan saat sinyal realtime "sso.master" datang (data user / master diubah di SSO, lihat
 * config/realtime.php) dan terjadwal tiap 5 menit (perintah sso:sinkron). Hanya user yang pernah login (sudah punya id
 * SSO) yang diperbarui; user baru dibuat saat login pertama.
 */
class SinkronSso
{
    public function __construct(private SsoController $sso) {}

    /**
     * @return int jumlah user yang disamakan
     *
     * @throws RuntimeException
     */
    public function jalankan(): int
    {
        if (! SsoController::terkonfigurasi()) {
            return 0;
        }

        $daftar = self::minta('users')['data'] ?? null;
        if (! is_array($daftar)) {
            throw new RuntimeException('Respons data users dari SSO tidak valid.');
        }

        $sudahLogin = User::whereNotNull('sso_id')->pluck('sso_id')->map(fn ($id) => (string) $id)->flip();
        $masihPunyaAkses = [];
        $jumlah = 0;
        foreach ($daftar as $claims) {
            if (! is_array($claims) || ! isset($claims['sub']) || ! is_string($claims['email'] ?? null)) {
                continue;
            }
            $masihPunyaAkses[] = (string) $claims['sub'];
            if ($sudahLogin->has((string) $claims['sub'])) {
                $this->sso->sinkronkanUser($claims['email'], $claims);
                $jumlah++;
            }
        }

        return $jumlah + $this->cabutAksesYangHilang($masihPunyaAkses);
    }

    /**
     * User yang aksesnya ke aplikasi ini dicabut di SSO (atau akunnya dinonaktifkan) tidak lagi ada di daftar users SSO:
     * kosongkan role & permission-nya, agar sesi yang masih terbuka tidak bisa dipakai lagi walau sinyal realtime
     * "akses.berubah" terlewat (Reverb mati atau browser tertutup).
     *
     * @param  list<string>  $masihPunyaAkses  id SSO yang masih punya akses
     * @return int jumlah user yang dicabut aksesnya
     */
    private function cabutAksesYangHilang(array $masihPunyaAkses): int
    {
        $dicabut = User::whereNotNull('sso_id')
            ->whereNotIn('sso_id', $masihPunyaAkses)
            ->get()
            ->filter(fn (User $user) => $user->role !== null || $user->daftarIzin() !== []);

        $dicabut->each(fn (User $user) => $user->forceFill(['role' => null, 'permissions' => []])->save());

        return $dicabut->count();
    }

    /**
     * POST {SSO_URL}/api/sso/{endpoint} dengan kredensial aplikasi ini (users, master).
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    public static function minta(string $endpoint): array
    {
        $response = Http::connectTimeout((int) config('services.sso.connect_timeout', 3))->timeout((int) config('services.sso.timeout', 10))
            ->acceptJson()
            ->post(config('services.sso.url')."/api/sso/{$endpoint}", [
                'system_slug' => config('services.sso.system_slug'),
                'secret' => config('services.sso.secret'),
            ]);

        if (! $response->ok()) {
            throw new RuntimeException("Permintaan data {$endpoint} ke SSO gagal (HTTP {$response->status()}).");
        }

        return (array) $response->json();
    }
}
