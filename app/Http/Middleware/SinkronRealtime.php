<?php

namespace App\Http\Middleware;

use App\Support\SinyalRealtime;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Reflector;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Muat ulang halaman karena sinyal realtime dari aplikasi lain (header X-Realtime-Sinkron: nama sumber dipisah koma, lihat
 * config/realtime.php): tarik dulu perubahan dari aplikasi sumber agar data yang tampil sudah yang terbaru.
 * Gagal sinkron tidak menggagalkan halaman; data tersimpan tetap tampil.
 */
class SinkronRealtime
{
    public function handle(Request $request, Closure $next): Response
    {
        $daftarSumber = array_filter(array_map('trim', explode(',', (string) $request->header('X-Realtime-Sinkron', ''))));

        if ($daftarSumber !== [] && $request->isMethod('GET') && $request->user()) {
            $sinkronSendiri = $this->sinkronOlehController($request);
            foreach ($daftarSumber as $sumber) {
                foreach ((array) config("realtime.sinkron.{$sumber}", []) as $kelas) {
                    if (! in_array($kelas, $sinkronSendiri, true)) {
                        $this->jalankan($kelas);
                    }
                }
            }
            // Data akun (nama, foto profil, dll.) bisa ikut berubah: halaman memakai yang terbaru
            $request->user()->refresh();
        }

        return $next($request);
    }

    /**
     * Kelas sinkron yang sudah diminta controller rute ini (mis. index(Request, SinkronPoMarketing)): controller
     * menjalankannya sendiri, jadi tidak perlu dijalankan dua kali.
     *
     * @return list<string>
     */
    private function sinkronOlehController(Request $request): array
    {
        $parameter = $request->route()?->signatureParameters() ?? [];

        return array_values(array_filter(array_map(fn ($p) => Reflector::getParameterClassName($p), $parameter)));
    }

    /** @param  class-string  $kelas  kelas sinkron dengan method jalankan() */
    private function jalankan(string $kelas): void
    {
        try {
            // Beberapa tab menerima sinyal yang sama bersamaan: sinkron bergiliran, dan tab yang datang setelah sinkron
            // tab lain berhasil tidak menarik ulang (SinyalRealtime)
            SinyalRealtime::jalankan(app($kelas));
        } catch (Throwable $e) {
            Log::warning('Sinkron realtime gagal', ['sinkron' => $kelas, 'error' => $e->getMessage()]);
        }
    }
}
