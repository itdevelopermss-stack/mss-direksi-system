<?php

namespace App\Http\Middleware;

use App\Http\Controllers\SsoController;
use App\Support\Notifikasi;
use App\Support\Realtime;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $ssoUrl = (string) config('services.sso.url');

        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn () => $request->user() ? [
                    'nama' => $request->user()->name,
                    'email' => $request->user()->email,
                    'role' => $request->user()->role,
                    'divisi' => $request->user()->division,
                    'jabatan' => $request->user()->position,
                    'branch' => $request->user()->branch,
                    // Alamat foto profil; versinya ikut agar browser memuat ulang begitu fotonya diganti
                    'foto' => $request->user()->foto_versi ? route('profil.foto', ['v' => $request->user()->foto_versi], false) : null,
                    'super_admin' => $request->user()->isSuperAdmin(),
                ] : null,
                // Untuk menyembunyikan menu & tombol; server tetap memeriksa permission di setiap route
                'permissions' => fn () => $request->user()?->daftarIzin() ?? [],
            ],
            // Banner "Pasang aplikasi" (Components/PasangAplikasi.jsx)
            'pasangAplikasi' => fn () => $request->user() ? [
                'login' => (string) $request->session()->get(SsoController::SESI_ID_LOGIN, ''),
                'ios_terpasang' => $request->user()->ios_terpasang_at !== null,
            ] : null,
            // Titik merah di sidebar: jumlah item yang menunggu tindakan user ini per menu (App\Support\Notifikasi)
            'notifikasi' => fn () => $request->user() ? Notifikasi::untuk($request->user()) : [],
            // Koneksi realtime (Laravel Reverb) untuk Components/Realtime.jsx; null bila realtime tidak aktif
            'realtime' => fn () => Realtime::konfigurasi($request->user()),
            // Tombol "Aplikasi Lain" di header: kembali ke launcher SSO untuk membuka Billing, dll.
            'ssoLauncher' => $ssoUrl !== '' ? "{$ssoUrl}/launcher?stay=1" : null,
        ];
    }
}
