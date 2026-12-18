<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * User wajib mengunggah tanda tangan (halaman Lengkapi Profil) sebelum membuka menu apa pun. Cukup sekali untuk semua aplikasi
 * MSS, karena tanda tangan tersimpan di PT MSS SSO.
 */
class PastikanProfilLengkap
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $user->profilLengkap()) {
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                abort(403, 'Lengkapi profil terlebih dahulu.');
            }

            return redirect()->route('profil.lengkapi');
        }

        return $next($request);
    }
}
