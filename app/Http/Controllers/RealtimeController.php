<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Hak akses langsung berlaku: dipanggil browser saat menerima sinyal realtime "akses.berubah" dari SSO (role,
 * permission, atau data akun user ini diubah). Claims terbaru diambil server-to-server dari SSO, bukan dari browser.
 */
class RealtimeController extends Controller
{
    public function akses(Request $request, SsoController $sso): JsonResponse
    {
        $user = $request->user();
        if (! $user->sso_id || ! SsoController::terkonfigurasi()) {
            return response()->json(['status' => 'tetap']);
        }

        try {
            $response = Http::connectTimeout((int) config('services.sso.connect_timeout', 3))->timeout((int) config('services.sso.timeout', 10))->acceptJson()
                ->post(config('services.sso.url').'/api/sso/claims', [
                    'sub' => $user->sso_id,
                    'system_slug' => config('services.sso.system_slug'),
                    'secret' => config('services.sso.secret'),
                ]);
        } catch (Throwable $e) {
            Log::warning('Gagal mengambil hak akses terbaru dari SSO', ['error' => $e->getMessage()]);

            return response()->json(['status' => 'gagal'], 503);
        }

        if (! $response->ok()) {
            return response()->json(['status' => 'gagal'], 503);
        }

        if (! $response->json('aktif')) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return response()->json(['status' => 'keluar', 'pesan' => 'Akses Anda ke aplikasi ini sudah dicabut atau akun dinonaktifkan.']);
        }

        $claims = (array) $response->json('claims');
        $sso->sinkronkanUser(is_string($claims['email'] ?? null) ? $claims['email'] : $user->email, $claims);

        return response()->json(['status' => 'diperbarui']);
    }
}
