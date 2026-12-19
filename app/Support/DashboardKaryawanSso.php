<?php

namespace App\Support;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Data menu Dashboard Karyawan (data diri, moto hidup, saldo koperasi) milik user yang login. Sumbernya Data Karyawan di
 * aplikasi HR; aplikasi ini memintanya ke PT MSS SSO (POST /api/sso/karyawan) dengan kredensial SSO yang sama seperti
 * login, lalu SSO mengambilnya dari HR. Tidak disimpan di aplikasi ini karena berisi NIK, rekening, dan saldo.
 */
final class DashboardKaryawanSso
{
    /** @return array<string, mixed> status: ok (dengan data) | belum_terhubung | gagal (dengan pesan) */
    public static function ambil(User $user): array
    {
        if (! $user->sso_id || ! SsoController::terkonfigurasi()) {
            return ['status' => 'gagal', 'pesan' => 'Koneksi ke PT MSS SSO belum diatur di aplikasi ini. Hubungi IT.'];
        }

        try {
            $respons = Http::connectTimeout((int) config('services.sso.connect_timeout', 3))->timeout((int) config('services.sso.timeout', 10))->acceptJson()->post(config('services.sso.url').'/api/sso/karyawan', [
                'sub' => $user->sso_id,
                'system_slug' => config('services.sso.system_slug'),
                'secret' => config('services.sso.secret'),
            ]);
        } catch (Throwable $e) {
            Log::warning('Dashboard Karyawan: SSO tidak bisa dihubungi', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return ['status' => 'gagal', 'pesan' => 'PT MSS SSO sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.'];
        }

        $status = $respons->json('status');
        if ($respons->ok() && $status === 'ok' && is_array($respons->json('karyawan'))) {
            return ['status' => 'ok', ...Arr::only($respons->json(), ['versi', 'karyawan', 'moto', 'sensitif', 'koperasi'])];
        }
        if ($respons->status() === 404 && $status === 'belum_terhubung') {
            return ['status' => 'belum_terhubung'];
        }

        Log::warning('Dashboard Karyawan: SSO menolak permintaan', ['user_id' => $user->id, 'status' => $respons->status()]);
        $pesan = $respons->json('message');

        return [
            'status' => 'gagal',
            'pesan' => $status === 'gagal' && is_string($pesan) ? $pesan : 'Data karyawan belum bisa dimuat. Coba lagi beberapa saat lagi.',
        ];
    }
}
