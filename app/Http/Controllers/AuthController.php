<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthController extends Controller
{
    /**
     * Halaman login: Direksi tidak punya login password sendiri, hanya tombol masuk lewat PT MSS SSO.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'ssoSiap' => SsoController::terkonfigurasi(),
        ]);
    }

    public function destroy(Request $request): RedirectResponse|SymfonyResponse
    {
        $viaSso = (bool) $request->session()->get(SsoController::SESI_SSO, false);

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Login terpusat: kembali ke launcher SSO (sesi di sana tetap aktif untuk membuka aplikasi lain)
        $ssoUrl = (string) config('services.sso.url');
        if ($viaSso && $ssoUrl !== '') {
            return Inertia::location("{$ssoUrl}/launcher?stay=1");
        }

        return redirect('/login');
    }

    /**
     * Dipanggil banner "Pasang aplikasi" saat dibuka dari aplikasi terpasang di iPhone/iPad, agar tidak tampil lagi di Safari.
     */
    public function iosTerpasang(Request $request): HttpResponse
    {
        $user = $request->user();
        if (! $user->ios_terpasang_at) {
            $user->forceFill(['ios_terpasang_at' => now()])->save();
        }

        return response()->noContent();
    }
}
