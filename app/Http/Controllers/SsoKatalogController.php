<?php

namespace App\Http\Controllers;

use App\Support\HakAkses;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Katalog permission aplikasi untuk PT MSS SSO Induk (GET /sso/permissions), dipakai form Role di SSO.
 * Hanya SSO yang bisa membacanya: permintaan wajib membawa X-SSO-Signature =
 * HMAC-SHA256("catalog|{slug}|{timestamp}", SSO_SECRET) dengan timestamp maksimal 5 menit. Isinya hanya nama permission.
 */
class SsoKatalogController extends Controller
{
    private const BATAS_DETIK = 300;

    public function __invoke(Request $request): JsonResponse
    {
        if (! $this->tandaTanganSah($request)) {
            return response()->json(['message' => 'Permintaan katalog tidak sah.'], 401);
        }

        return response()->json([
            'system' => (string) config('services.sso.system_slug'),
            'type' => 'permissions',
            'items' => HakAkses::katalog(),
        ]);
    }

    private function tandaTanganSah(Request $request): bool
    {
        $secret = (string) config('services.sso.secret');
        $slug = (string) config('services.sso.system_slug');
        $waktu = (string) $request->header('X-SSO-Timestamp', '');
        $tanda = (string) $request->header('X-SSO-Signature', '');

        if ($secret === '' || $tanda === '' || ! ctype_digit($waktu) || abs(time() - (int) $waktu) > self::BATAS_DETIK) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', "catalog|{$slug}|{$waktu}", $secret), $tanda);
    }
}
