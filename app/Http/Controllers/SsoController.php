<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\HakAkses;
use App\Support\ProfilSso;
use App\Support\StateSso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Login terpusat lewat PT MSS SSO Induk (mss-integrated-system), Authorization Code Flow.
 * Portal SSO mengarahkan user ke /sso/callback?code=..., lalu kode sekali pakai itu ditukar
 * server-to-server lewat POST {SSO_URL}/api/sso/exchange (fallback: ?token=... lewat /api/sso/verify).
 * Role & permission aplikasi Direksi diambil dari claims dan disimpan ulang setiap login.
 */
class SsoController extends Controller
{
    /** Penanda sesi: user masuk lewat SSO, sehingga logout dikembalikan ke launcher SSO. */
    public const SESI_SSO = 'login_via_sso';

    /** Penanda sesi: ID acak per login, dipakai banner "Pasang aplikasi" agar tampil lagi pada login berikutnya. */
    public const SESI_ID_LOGIN = 'id_login';

    public static function terkonfigurasi(): bool
    {
        return config('services.sso.url') !== ''
            && (string) config('services.sso.system_slug') !== ''
            && (string) config('services.sso.secret') !== '';
    }

    /**
     * Arahkan pengguna ke halaman launch aplikasi Direksi di SSO Induk.
     */
    public function redirect(Request $request): RedirectResponse
    {
        if (! self::terkonfigurasi()) {
            return $this->tolakLogin('Konfigurasi PT MSS SSO belum lengkap. Hubungi Super Admin.');
        }

        return redirect()->away(StateSso::urlLaunch($request));
    }

    /**
     * Terima callback dari SSO Induk, verifikasi di backend, sinkronkan user & hak akses, lalu login.
     */
    public function callback(Request $request): RedirectResponse
    {
        if (! self::terkonfigurasi()) {
            return $this->tolakLogin('Konfigurasi PT MSS SSO belum lengkap. Hubungi Super Admin.');
        }

        $code = $request->query('code');
        $token = $request->query('token');

        if ((! is_string($code) || $code === '') && (! is_string($token) || $token === '')) {
            return $this->tolakLogin('Parameter autentikasi SSO tidak ditemukan.');
        }

        // Cegah login CSRF: kode / token hanya dipakai bila login ini dimulai oleh browser ini sendiri (state cocok).
        // Tautan callback dari orang lain membuat browser memulai login sendiri ke SSO, bukan masuk ke akun pengirim.
        $hasilState = StateSso::periksa($request);
        if ($hasilState === StateSso::MULAI) {
            return redirect()->away(StateSso::urlLaunch($request));
        }
        if ($hasilState === StateSso::TOLAK) {
            return $this->tolakLogin('Sesi login SSO tidak cocok atau sudah kedaluwarsa. Silakan login ulang.');
        }

        if (is_string($code) && $code !== '') {
            $claims = $this->mintaClaims('exchange', ['code' => $code]);
        } elseif (is_string($token) && $token !== '') {
            $claims = $this->mintaClaims('verify', ['token' => $token]);
        } else {
            return $this->tolakLogin('Parameter autentikasi SSO tidak ditemukan.');
        }

        if ($claims === null) {
            return $this->tolakLogin('Autentikasi SSO gagal atau kode sudah kedaluwarsa. Silakan login ulang.');
        }

        // Token harus ditujukan untuk aplikasi ini
        if (($claims['aud'] ?? null) !== config('services.sso.system_slug')) {
            Log::warning('Login SSO ditolak: audience token tidak cocok', ['aud' => $claims['aud'] ?? null]);

            return $this->tolakLogin('Token SSO bukan untuk aplikasi Direksi.');
        }

        $email = is_string($claims['email'] ?? null) ? Str::lower(trim($claims['email'])) : '';
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->tolakLogin('Data email dari SSO tidak valid.');
        }

        $user = $this->sinkronkanUser($email, $claims);

        if (! $user->punyaAkses() || HakAkses::halamanAwal($user) === null) {
            Log::warning('Login SSO ditolak: role tanpa permission Direksi', ['user_id' => $user->id, 'role' => $user->role]);

            return $this->tolakLogin('Role Anda belum memiliki hak akses di aplikasi Direksi. Hubungi Super Admin.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put([self::SESI_SSO => true, self::SESI_ID_LOGIN => Str::random(16)]);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();

        return redirect()->intended(HakAkses::halamanAwal($user));
    }

    /**
     * Panggil API SSO Induk (exchange / verify) dan kembalikan claims, atau null bila ditolak / gagal.
     *
     * @param  array<string, string>  $data
     * @return array<string, mixed>|null
     */
    private function mintaClaims(string $endpoint, array $data): ?array
    {
        try {
            $response = Http::connectTimeout((int) config('services.sso.connect_timeout', 3))->timeout((int) config('services.sso.timeout', 10))
                ->acceptJson()
                ->post(config('services.sso.url')."/api/sso/{$endpoint}", [
                    ...$data,
                    'system_slug' => config('services.sso.system_slug'),
                    'secret' => config('services.sso.secret'),
                ]);
        } catch (Throwable $e) {
            Log::error("Gagal menghubungi server SSO ({$endpoint})", ['error' => $e->getMessage()]);

            return null;
        }

        if (! $response->ok() || ($endpoint === 'verify' && ! $response->json('valid'))) {
            Log::warning("Permintaan SSO {$endpoint} ditolak", ['status' => $response->status()]);

            return null;
        }

        $claims = $response->json('claims');

        return is_array($claims) ? $claims : null;
    }

    /**
     * Cari user lokal (berdasarkan id SSO, lalu email) atau buat baru, lalu samakan nama, email, divisi, jabatan, branch,
     * role, dan permission dengan claims PT MSS SSO. Data akun selalu mengikuti SSO.
     *
     * @param  array<string, mixed>  $claims
     */
    public function sinkronkanUser(string $email, array $claims): User
    {
        $email = Str::lower(trim($email));
        $ssoId = isset($claims['sub']) ? (string) $claims['sub'] : null;
        $permissions = array_values(array_filter((array) ($claims['permissions'] ?? []), 'is_string'));

        $user = ($ssoId !== null ? User::where('sso_id', $ssoId)->first() : null) ?? User::firstOrNew(['email' => $email]);
        // Email diganti di SSO: ikut diganti, kecuali sudah dipakai user lokal lain
        if ($user->email !== $email && ! User::where('email', $email)->whereKeyNot($user->getKey())->exists()) {
            $user->email = $email;
        }
        $user->fill([
            'sso_id' => $ssoId ?? $user->sso_id,
            'name' => $this->teksClaim($claims, 'name') ?? Str::before($email, '@'),
            'division' => $this->teksClaim($claims, 'division'),
            'position' => $this->teksClaim($claims, 'position'),
            'branch' => $this->teksClaim($claims, 'branch'),
            'role' => $this->teksClaim($claims, 'role'),
            'permissions' => $permissions,
        ]);
        ProfilSso::isiDariClaims($user, $claims);
        $user->email_verified_at ??= now();
        $user->save();

        return $user;
    }

    /**
     * Ambil claim teks (nama, divisi, jabatan, branch, role); kosong atau bukan teks menjadi null.
     *
     * @param  array<string, mixed>  $claims
     */
    private function teksClaim(array $claims, string $kunci): ?string
    {
        $nilai = $claims[$kunci] ?? null;

        return is_string($nilai) && trim($nilai) !== '' ? trim($nilai) : null;
    }

    private function tolakLogin(string $pesan): RedirectResponse
    {
        return redirect('/login')->withErrors(['sso' => $pesan]);
    }
}
