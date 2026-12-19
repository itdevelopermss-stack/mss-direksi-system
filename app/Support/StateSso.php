<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Parameter "state" login SSO, pencegah login CSRF: kode dari SSO hanya ditukar bila login dimulai oleh browser ini
 * sendiri. Tanpa state yang cocok, callback memantul sekali ke /launch SSO dengan state baru (user yang sudah login di
 * SSO tidak perlu mengetik apa pun), sehingga kode milik orang lain yang dikirim lewat tautan tidak pernah dipakai.
 */
class StateSso
{
    public const SESI = 'sso_state';

    public const COCOK = 'cocok';

    public const MULAI = 'mulai';

    public const TOLAK = 'tolak';

    /** Umur maksimal state (detik): cukup untuk login ulang di halaman SSO. */
    private const BERLAKU = 600;

    /** Bila SSO kembali tanpa state yang cocok sesaat setelah state dikirim, jangan memantul lagi (cegah redirect berulang). */
    private const BARU_DIKIRIM = 30;

    /**
     * URL halaman launch aplikasi ini di SSO, membawa state baru yang disimpan di sesi.
     */
    public static function urlLaunch(Request $request): string
    {
        $state = Str::random(40);
        $request->session()->put(self::SESI, ['nilai' => $state, 'waktu' => time()]);

        return rtrim((string) config('services.sso.url'), '/').'/launch/'.config('services.sso.system_slug').'?state='.$state;
    }

    /**
     * Bandingkan state di URL callback dengan state di sesi (sekali pakai): COCOK, MULAI (perlu memulai login dari sini),
     * atau TOLAK (state baru saja dikirim tetapi SSO tidak mengembalikannya dengan benar).
     */
    public static function periksa(Request $request): string
    {
        $tersimpan = $request->session()->pull(self::SESI);
        $nilai = is_array($tersimpan) && is_string($tersimpan['nilai'] ?? null) ? $tersimpan['nilai'] : null;
        $umur = is_array($tersimpan) && is_int($tersimpan['waktu'] ?? null) ? time() - $tersimpan['waktu'] : PHP_INT_MAX;
        $state = $request->query('state');

        if ($nilai !== null && $umur <= self::BERLAKU && is_string($state) && hash_equals($nilai, $state)) {
            return self::COCOK;
        }

        return $umur <= self::BARU_DIKIRIM ? self::TOLAK : self::MULAI;
    }
}
