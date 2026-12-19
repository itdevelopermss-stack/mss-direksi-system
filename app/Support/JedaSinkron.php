<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Sinkron dari aplikasi lain yang dijalankan saat halaman dibuka (index / detail / form). Tanpa jeda, sinkron ini
 * berjalan di setiap pembukaan halaman, prefetch menu (hover), ganti filter atau halaman, dan muat ulang realtime;
 * karena aplikasi berada di VPS berbeda, tiap sinkron menambah waktu tunggu halaman. Sinkron yang sudah berhasil dalam
 * DETIK terakhir tidak diulang. Data tetap terbaru karena:
 * - muat ulang realtime (header X-Realtime-Sinkron) selalu sinkron, kecuali sinkron yang dimulai setelah sinyal yang
 *   sama sudah berhasil (mis. oleh tab lain), lihat SinyalRealtime dan Middleware\SinkronRealtime;
 * - jadwal tiap 5 menit (routes/console.php) dan aksi yang butuh data terbaru tidak memakai jeda ini;
 * - sinkron yang gagal tidak dicatat, jadi pembukaan berikutnya langsung mencoba lagi.
 */
final class JedaSinkron
{
    /** Cukup untuk menggabungkan hover + klik menu, ganti filter beruntun, dan beberapa tab yang dibuka bersamaan. */
    public const DETIK = 15;

    /** @param  object  $sinkron  kelas sinkron dengan method jalankan(); galatnya diteruskan ke pemanggil */
    public static function jalankan(object $sinkron): void
    {
        $kunci = 'jeda-sinkron:'.$sinkron::class;
        if (request()->hasHeader('X-Realtime-Sinkron')) {
            // Muat ulang realtime: sinkron, kecuali sudah ditarik oleh tab lain setelah sinyal yang sama (SinyalRealtime)
            if (SinyalRealtime::jalankan($sinkron)) {
                Cache::put($kunci, true, self::DETIK);
            }

            return;
        }
        if (Cache::has($kunci)) {
            return;
        }

        SinyalRealtime::jalankanDanCatat($sinkron);
        Cache::put($kunci, true, self::DETIK);
    }
}
