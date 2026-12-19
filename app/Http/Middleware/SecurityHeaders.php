<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan browser: cegah halaman dibingkai situs lain (clickjacking), tebak tipe file, dan bocor referrer.
 * Content-Security-Policy hanya mengizinkan script dari server sendiri ber-nonce, sehingga script sisipan (XSS) tidak
 * dijalankan. CSP dilewati saat Vite dev server berjalan, dan bisa dimatikan lewat APP_CSP=false.
 */
class SecurityHeaders
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $csp = config('app.csp') && ! Vite::isRunningHot();
        if ($csp) {
            // Nonce dipasang @vite ke tag script; script inline di layout memakai Vite::cspNonce()
            Vite::useCspNonce();
        }

        $response = $next($request);

        // Versi PHP tidak perlu diketahui pengunjung (di server produksi set juga expose_php = Off)
        header_remove('X-Powered-By');
        $response->headers->remove('X-Powered-By');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        // Situs ber-APP_URL https (mis. di balik Cloudflare) tetap mendapat HSTS walau koneksi ke server terlihat http
        if ($request->isSecure() || str_starts_with((string) config('app.url'), 'https://')) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($csp) {
            $response->headers->set('Content-Security-Policy', self::kebijakan());
        }

        return $response;
    }

    private static function kebijakan(): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-".Vite::cspNonce()."'",
            // Komponen UI (chart, modal, progress bar) menyisipkan <style> / atribut style
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            // Foto profil & tanda tangan bisa dimuat dari server SSO
            trim("img-src 'self' data: blob: ".self::origin((string) config('services.sso.url'))),
            // WebSocket ke server Reverb (realtime)
            trim("connect-src 'self' ".self::sumberRealtime()),
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
        ]);
    }

    /** Alamat WebSocket Reverb yang dihubungi browser (config realtime.klien), atau kosong bila belum diatur. */
    private static function sumberRealtime(): string
    {
        $host = (string) config('realtime.klien.host');
        if ($host === '') {
            return '';
        }
        $aman = config('realtime.klien.scheme') === 'https';
        $port = (int) config('realtime.klien.port');

        return ($aman ? 'wss' : 'ws').'://'.$host.($port === 0 || $port === ($aman ? 443 : 80) ? '' : ":{$port}");
    }

    /** Bagian scheme://host[:port] dari URL, atau kosong bila tidak valid. */
    private static function origin(string $url): string
    {
        $bagian = parse_url($url);
        if (! isset($bagian['scheme'], $bagian['host'])) {
            return '';
        }

        return $bagian['scheme'].'://'.$bagian['host'].(isset($bagian['port']) ? ':'.$bagian['port'] : '');
    }
}
