<?php

namespace Tests\Feature;

use App\Support\JedaSinkron;
use App\Support\SinyalRealtime;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class SinyalRealtimeTest extends TestCase
{
    private function sinkron(bool $gagal = false): object
    {
        return new class($gagal)
        {
            public int $jumlah = 0;

            public function __construct(public bool $gagal) {}

            public function jalankan(): void
            {
                $this->jumlah++;
                if ($this->gagal) {
                    throw new RuntimeException('Aplikasi sumber tidak bisa dihubungi.');
                }
            }
        };
    }

    /** Muat ulang realtime dari sumber "uji" (memuat kelas $sinkron); $umur = ms sejak klien menerima sinyal. */
    private function muatUlang(object $sinkron, ?int $umur, string $sumber = 'uji'): void
    {
        config(['realtime.sinkron.uji' => [$sinkron::class]]);
        $request = Request::create('/halaman');
        $request->headers->set('X-Realtime-Sinkron', $sumber);
        if ($umur !== null) {
            $request->headers->set('X-Realtime-Umur', "{$sumber}={$umur}");
        }
        $this->app->instance('request', $request);
    }

    public function test_tab_lain_dengan_sinyal_yang_sama_tidak_menarik_ulang(): void
    {
        $this->freezeTime();
        $sinkron = $this->sinkron();

        // Tab pertama baru menerima sinyal -> sinkron
        $this->muatUlang($sinkron, 0);
        $this->assertTrue(SinyalRealtime::jalankan($sinkron));

        // Tab kedua & ketiga menerima sinyal yang sama (sebelum sinkron tab pertama dimulai) -> cukup memakai hasilnya
        $this->travel(300)->milliseconds();
        $this->muatUlang($sinkron, 300);
        $this->assertTrue(SinyalRealtime::jalankan($sinkron));
        $this->muatUlang($sinkron, 1200);
        $this->assertTrue(SinyalRealtime::jalankan($sinkron));

        $this->assertSame(1, $sinkron->jumlah);
    }

    public function test_sinyal_yang_datang_setelah_sinkron_dimulai_tetap_menarik_ulang(): void
    {
        $sinkron = $this->sinkron();
        $this->muatUlang($sinkron, 0);
        SinyalRealtime::jalankan($sinkron);

        // Sinyal baru diterima 1,5 dtk setelah sinkron pertama dimulai: perubahannya belum tentu ikut tertarik
        $this->travel(2)->seconds();
        $this->muatUlang($sinkron, 500);
        SinyalRealtime::jalankan($sinkron);

        $this->assertSame(2, $sinkron->jumlah);
    }

    public function test_klien_lama_tanpa_umur_sinyal_selalu_sinkron(): void
    {
        $sinkron = $this->sinkron();
        foreach ([1, 2] as $ke) {
            $this->muatUlang($sinkron, null);
            SinyalRealtime::jalankan($sinkron);
        }

        $this->assertSame(2, $sinkron->jumlah);
    }

    public function test_sinyal_dari_sumber_lain_tetap_sinkron(): void
    {
        $sinkron = $this->sinkron();
        $this->muatUlang($sinkron, 0);
        SinyalRealtime::jalankan($sinkron);

        // Sumber "sso" tidak memuat kelas ini: waktu sinyalnya tidak bisa dipakai sebagai patokan
        $this->muatUlang($sinkron, 60_000, 'sso');
        SinyalRealtime::jalankan($sinkron);

        $this->assertSame(2, $sinkron->jumlah);
    }

    public function test_sinkron_gagal_tidak_dijadikan_patokan_dan_galat_diteruskan(): void
    {
        $gagal = $this->sinkron(gagal: true);

        foreach ([1, 2] as $ke) {
            $this->muatUlang($gagal, 5_000);
            try {
                SinyalRealtime::jalankan($gagal);
                $this->fail('Galat sinkron harus diteruskan ke pemanggil');
            } catch (RuntimeException) {
                $this->assertSame($ke, $gagal->jumlah);
            }
        }
    }

    public function test_sinkron_halaman_dan_middleware_berbagi_patokan(): void
    {
        $this->freezeTime();
        $sinkron = $this->sinkron();

        // Controller (JedaSinkron) menjalankan sinkron saat muat ulang tab pertama; tab kedua dengan sinyal yang sama tidak
        $this->muatUlang($sinkron, 0);
        JedaSinkron::jalankan($sinkron);
        $this->muatUlang($sinkron, 1_000);
        JedaSinkron::jalankan($sinkron);
        $this->assertSame(1, $sinkron->jumlah);

        // Pembukaan halaman biasa sesudahnya masih dalam jeda 15 dtk -> tidak sinkron ulang
        $this->app->instance('request', Request::create('/halaman'));
        JedaSinkron::jalankan($sinkron);
        $this->assertSame(1, $sinkron->jumlah);
    }
}
