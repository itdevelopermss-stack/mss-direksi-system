<?php

namespace Tests\Feature;

use App\Support\JedaSinkron;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

class JedaSinkronTest extends TestCase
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

    private function permintaan(array $header = []): void
    {
        $request = Request::create('/halaman');
        $request->headers->add($header);
        $this->app->instance('request', $request);
    }

    public function test_sinkron_yang_baru_berhasil_tidak_diulang_sampai_jeda_lewat(): void
    {
        $this->permintaan();
        $sinkron = $this->sinkron();

        JedaSinkron::jalankan($sinkron);
        JedaSinkron::jalankan($sinkron);
        $this->assertSame(1, $sinkron->jumlah);

        $this->travel(JedaSinkron::DETIK + 1)->seconds();
        JedaSinkron::jalankan($sinkron);
        $this->assertSame(2, $sinkron->jumlah);
    }

    public function test_muat_ulang_realtime_selalu_sinkron(): void
    {
        $sinkron = $this->sinkron();
        $this->permintaan();
        JedaSinkron::jalankan($sinkron);

        $this->permintaan(['X-Realtime-Sinkron' => 'marketing']);
        JedaSinkron::jalankan($sinkron);

        $this->assertSame(2, $sinkron->jumlah);
    }

    public function test_sinkron_gagal_tidak_dicatat_dan_galat_diteruskan(): void
    {
        $this->permintaan();
        $gagal = $this->sinkron(gagal: true);

        foreach ([1, 2] as $ke) {
            try {
                JedaSinkron::jalankan($gagal);
                $this->fail('Galat sinkron harus diteruskan ke pemanggil');
            } catch (RuntimeException) {
                $this->assertSame($ke, $gagal->jumlah);
            }
        }
    }

    public function test_jeda_terpisah_per_kelas_sinkron(): void
    {
        $this->permintaan();
        $satu = $this->sinkron();
        $dua = new class
        {
            public int $jumlah = 0;

            public function jalankan(): void
            {
                $this->jumlah++;
            }
        };

        JedaSinkron::jalankan($satu);
        JedaSinkron::jalankan($dua);

        $this->assertSame([1, 1], [$satu->jumlah, $dua->jumlah]);
    }
}
