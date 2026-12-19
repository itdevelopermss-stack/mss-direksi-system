<?php

namespace App\Support;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Tanda tangan & foto profil user. Keduanya tersimpan sekali di PT MSS SSO dan dipakai semua aplikasi MSS: diunggah atau
 * diganti di satu aplikasi, berlaku di aplikasi lain. Aplikasi ini hanya menyimpan versinya (ttd_versi & foto_versi, dari
 * claims SSO) dan salinan file-nya di disk local, yang diambil ulang dari SSO bila versinya berubah.
 */
final class ProfilSso
{
    public const TTD = 'ttd';

    public const FOTO = 'foto';

    private const DISK = 'local';

    private const EKSTENSI = [self::TTD => 'png', self::FOTO => 'jpg'];

    private const LABEL = [self::TTD => 'Tanda tangan', self::FOTO => 'Foto profil'];

    /**
     * Samakan versi dengan claims SSO (belum disimpan). Claims tanpa kunci ini berarti SSO belum versi terbaru: biarkan.
     *
     * @param  array<string, mixed>  $claims
     */
    public static function isiDariClaims(User $user, array $claims): void
    {
        foreach (array_keys(self::EKSTENSI) as $jenis) {
            if (array_key_exists($jenis, $claims)) {
                $user->setAttribute("{$jenis}_versi", self::versiValid($claims[$jenis]));
            }
        }
    }

    /**
     * Path file di disk local, diambil dulu dari SSO bila salinannya belum ada. Null bila belum diunggah atau SSO tidak
     * bisa dihubungi.
     */
    public static function berkas(User $user, string $jenis): ?string
    {
        $versi = $user->getAttribute("{$jenis}_versi");
        if (! $versi) {
            return null;
        }

        $disk = Storage::disk(self::DISK);
        $path = self::path($user, $jenis, $versi);
        if ($disk->exists($path)) {
            return $path;
        }

        $respons = self::kirim('unduh', $user, ['jenis' => $jenis]);
        $isi = $respons?->ok() ? $respons->body() : '';
        // Bisa sudah diganti lagi di aplikasi lain sejak sinkron terakhir: ikuti versi yang benar-benar diterima
        $versi = self::versiValid($respons?->header('X-Versi'));
        if ($versi === null || @getimagesizefromstring($isi) === false) {
            return null;
        }

        $path = self::path($user, $jenis, $versi);
        $lama = array_filter($disk->files("profil/{$user->id}"), fn (string $file) => str_starts_with(basename($file), "{$jenis}-") && $file !== $path);
        $disk->put($path, $isi);
        $disk->delete($lama);
        $user->forceFill(["{$jenis}_versi" => $versi])->save();

        return $path;
    }

    /**
     * Simpan file ke SSO. SSO yang memeriksa isinya (mis. latar tanda tangan transparan) agar aturannya sama di semua
     * aplikasi.
     *
     * @param  string  $isi  isi file
     * @return string|null pesan galat untuk user, atau null bila tersimpan
     */
    public static function unggah(User $user, string $jenis, string $isi, bool $hanyaBilaKosong = false): ?string
    {
        $respons = self::kirim('unggah', $user, ['jenis' => $jenis, 'hanya_bila_kosong' => $hanyaBilaKosong ? '1' : '0'], $isi);
        if ($respons?->status() === 422) {
            return (string) ($respons->json('errors.berkas.0') ?? self::LABEL[$jenis].' tidak bisa disimpan.');
        }

        $versi = $respons?->ok() ? self::versiValid($respons->json('versi')) : null;
        if ($versi === null) {
            return self::pesanGagal($jenis, 'tersimpan');
        }

        $user->forceFill(["{$jenis}_versi" => $versi])->save();
        self::berkas($user, $jenis);

        return null;
    }

    /** @return string|null pesan galat untuk user, atau null bila terhapus */
    public static function hapusFoto(User $user): ?string
    {
        if (! self::kirim('hapus-foto', $user)?->ok()) {
            return self::pesanGagal(self::FOTO, 'terhapus');
        }

        $disk = Storage::disk(self::DISK);
        $disk->delete(array_filter($disk->files("profil/{$user->id}"), fn (string $file) => str_starts_with(basename($file), self::FOTO.'-')));
        $user->forceFill(['foto_versi' => null])->save();

        return null;
    }

    /** Ambil data akun terbaru dari SSO, mis. tanda tangan baru saja diunggah di aplikasi lain. SSO mati: data lama tetap. */
    public static function segarkan(User $user): void
    {
        $claims = self::kirim('claims', $user)?->json('claims');
        if (is_array($claims) && is_string($claims['email'] ?? null)) {
            app(SsoController::class)->sinkronkanUser($claims['email'], $claims);
            $user->refresh();
        }
    }

    /**
     * POST ke API SSO dengan kredensial aplikasi ini; null bila SSO tidak bisa dihubungi.
     *
     * @param  array<string, string>  $data
     */
    private static function kirim(string $aksi, User $user, array $data = [], ?string $isiBerkas = null): ?Response
    {
        if (! $user->sso_id || ! SsoController::terkonfigurasi()) {
            return null;
        }

        try {
            $permintaan = Http::connectTimeout((int) config('services.sso.connect_timeout', 3))->timeout((int) config('services.sso.timeout', 10))->acceptJson();
            if ($isiBerkas !== null) {
                $permintaan = $permintaan->attach('berkas', $isiBerkas, $data['jenis'].'.'.self::EKSTENSI[$data['jenis']]);
            }
            $respons = $permintaan->post(config('services.sso.url').'/api/sso/'.($aksi === 'claims' ? $aksi : "profil/{$aksi}"), [
                ...$data,
                'sub' => $user->sso_id,
                'system_slug' => config('services.sso.system_slug'),
                'secret' => config('services.sso.secret'),
            ]);
        } catch (Throwable $e) {
            Log::warning("Profil SSO: gagal menghubungi SSO ({$aksi})", ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $respons->successful()) {
            Log::warning("Profil SSO: permintaan {$aksi} ditolak", ['user_id' => $user->id, 'status' => $respons->status()]);
        }

        return $respons;
    }

    private static function pesanGagal(string $jenis, string $aksi): string
    {
        return self::LABEL[$jenis]." belum {$aksi} karena PT MSS SSO tidak bisa dihubungi. Coba lagi beberapa saat lagi.";
    }

    /** Versi dipakai sebagai nama file, jadi hanya huruf & angka yang diterima. */
    private static function versiValid(mixed $versi): ?string
    {
        return is_string($versi) && preg_match('/^[a-z0-9]{1,32}$/', $versi) ? $versi : null;
    }

    private static function path(User $user, string $jenis, string $versi): string
    {
        return "profil/{$user->id}/{$jenis}-{$versi}.".self::EKSTENSI[$jenis];
    }
}
