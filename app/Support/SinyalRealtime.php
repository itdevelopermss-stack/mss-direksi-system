<?php

namespace App\Support;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

/**
 * Sinkron karena sinyal realtime (muat ulang dengan header X-Realtime-Sinkron). Satu perubahan di aplikasi sumber
 * memicu muat ulang di SEMUA tab yang sedang terbuka; tanpa penyaring, tiap tab menarik ulang data yang sama satu per
 * satu. Klien mengirim umur sinyal (header X-Realtime-Umur, mis. "marketing=850": ms sejak sinyal diterima), server
 * menghitung waktu sinyal dengan jamnya sendiri (tidak bergantung pada jam server lain), lalu melewati sinkron bila
 * sinkron kelas yang sama yang DIMULAI setelah sinyal itu sudah berhasil: perubahan yang memicu sinyal pasti sudah
 * ikut tertarik. Klien lama (tanpa umur), sinyal yang tidak berkaitan dengan kelas ini, dan sinkron yang gagal tetap
 * membuat sinkron berjalan seperti sebelumnya.
 */
final class SinyalRealtime
{
    /**
     * @param  object  $sinkron  kelas sinkron dengan method jalankan(); galatnya diteruskan ke pemanggil
     * @return bool true bila data sudah terbaru (sinkron berhasil di sini atau oleh tab lain setelah sinyal),
     *              false bila sinkron lain masih berjalan terlalu lama (halaman memakai data yang ada)
     */
    public static function jalankan(object $sinkron): bool
    {
        $kelas = $sinkron::class;
        $sinyal = self::waktuSinyal($kelas);
        $sudah = fn (): bool => $sinyal !== null && (int) Cache::get(self::kunciMulai($kelas), 0) >= $sinyal;
        if ($sudah()) {
            return true;
        }

        try {
            // Tab lain dengan sinyal yang sama menunggu giliran, lalu cukup memakai hasil sinkron tab pertama
            Cache::lock("realtime-sinkron:{$kelas}", 30)->block(10, function () use ($sinkron, $sudah): void {
                if (! $sudah()) {
                    self::jalankanDanCatat($sinkron);
                }
            });
        } catch (LockTimeoutException) {
            return false;
        }

        return true;
    }

    /** Jalankan sinkron; bila berhasil, catat waktu mulainya sebagai patokan sinyal berikutnya. */
    public static function jalankanDanCatat(object $sinkron): void
    {
        $mulai = now()->getTimestampMs();
        $sinkron->jalankan();
        Cache::put(self::kunciMulai($sinkron::class), $mulai, now()->addHour());
    }

    /**
     * Waktu sinyal terbaru (ms, jam server ini) dari sumber di header X-Realtime-Sinkron yang memuat kelas ini.
     * null = tidak diketahui (klien lama / sinyal dari sumber lain): sinkron selalu dijalankan.
     */
    private static function waktuSinyal(string $kelas): ?int
    {
        $request = request();
        $umur = [];
        foreach (explode(',', (string) $request->header('X-Realtime-Umur', '')) as $bagian) {
            [$nama, $ms] = array_pad(explode('=', trim($bagian), 2), 2, '');
            if ($nama !== '' && ctype_digit($ms)) {
                $umur[$nama] = (int) $ms;
            }
        }

        $sekarang = now()->getTimestampMs();
        $waktu = null;
        foreach (array_filter(array_map('trim', explode(',', (string) $request->header('X-Realtime-Sinkron', '')))) as $sumber) {
            if (! in_array($kelas, (array) config("realtime.sinkron.{$sumber}", []), true)) {
                continue;
            }
            if (! isset($umur[$sumber])) {
                return null;
            }
            $waktu = max($waktu ?? 0, $sekarang - $umur[$sumber]);
        }

        return $waktu;
    }

    private static function kunciMulai(string $kelas): string
    {
        return "realtime-sinkron-mulai:{$kelas}";
    }
}
