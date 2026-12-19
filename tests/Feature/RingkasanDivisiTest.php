<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\RingkasanDivisi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RingkasanDivisiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = ['marketing' => 'http://marketing.test', 'finance' => 'http://finance.test', 'hr' => 'http://hr.test'];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (self::URL as $kunci => $url) {
            config(["services.{$kunci}" => ['url' => $url, 'secret' => "rahasia-{$kunci}", 'timeout' => 5, 'connect_timeout' => 1]]);
        }
        Cache::flush();
    }

    private function direktur(array $izin = ['dashboard.view', 'ringkasan.view']): User
    {
        return User::factory()->denganIzin($izin)->create(['name' => 'Hendra', 'position' => 'Direktur']);
    }

    /** Jawaban API /api/direksi/ringkasan seperti di aplikasi divisi. */
    private function jawaban(string $divisi, int $nilai = 24): array
    {
        return [
            'divisi' => $divisi,
            'periode' => 'Desember 2026',
            'dihitung_at' => now()->toIso8601String(),
            'url' => self::URL[$divisi].'/dashboard',
            'kpi' => [['kunci' => 'utama', 'label' => 'Angka utama', 'nilai' => $nilai, 'format' => 'angka', 'banding' => 20, 'naik_baik' => true, 'ket' => null]],
            'tren' => ['judul' => 'Tren', 'format' => 'angka', 'data' => [['bulan' => '2026-12', 'nilai' => $nilai]]],
            'rincian' => [],
            'peringatan' => [],
        ];
    }

    public function test_menampilkan_ringkasan_semua_divisi_dengan_permintaan_bertanda_tangan(): void
    {
        Http::fake([
            'marketing.test/*' => Http::response($this->jawaban('marketing')),
            'finance.test/*' => Http::response($this->jawaban('finance', 5)),
            'hr.test/*' => Http::response($this->jawaban('hr', 4)),
        ]);

        $this->actingAs($this->direktur())->get('/ringkasan-divisi')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Ringkasan/Index')
                ->missing('divisi')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->has('divisi', 3)
                    ->where('divisi.0.nama', 'Marketing')
                    ->where('divisi.0.status', 'ok')
                    ->where('divisi.0.data.kpi.0.nilai', 24)
                    ->where('divisi.1.data.kpi.0.nilai', 5)
                    ->where('divisi.2.nama', 'HR')));

        Http::assertSentCount(3);
        Http::assertSent(function (Request $r) {
            if ($r->url() !== 'http://finance.test/api/direksi/ringkasan') {
                return false;
            }
            $waktu = $r->header('X-MSS-Timestamp')[0];

            return $r->header('X-MSS-Signature')[0] === hash_hmac('sha256', "GET|/api/direksi/ringkasan|{$waktu}|".hash('sha256', ''), 'rahasia-finance');
        });
    }

    public function test_hasil_disimpan_di_cache_dan_segarkan_mengambil_ulang(): void
    {
        $ke = 0;
        Http::fake(function (Request $r) use (&$ke) {
            $divisi = array_search(rtrim(str_replace('/api/direksi/ringkasan', '', $r->url()), '/'), self::URL, true);
            if ($divisi === 'marketing') {
                $ke++;
            }

            return Http::response($this->jawaban($divisi, $divisi === 'marketing' && $ke > 1 ? 30 : 24));
        });
        $layanan = app(RingkasanDivisi::class);

        $layanan->semua();
        $kedua = $layanan->semua();
        Http::assertSentCount(3);
        $this->assertSame(24, $kedua[0]['data']['kpi'][0]['nilai']);

        $segar = $layanan->semua(segarkan: true);
        Http::assertSentCount(6);
        $this->assertSame(30, $segar[0]['data']['kpi'][0]['nilai']);
    }

    public function test_satu_aplikasi_gagal_tidak_mengganggu_divisi_lain(): void
    {
        config(['services.hr.url' => '']);
        Http::fake([
            'marketing.test/*' => Http::response($this->jawaban('marketing')),
            'finance.test/*' => Http::response(['message' => 'Permintaan dari aplikasi Direksi tidak sah.'], 401),
        ]);

        $hasil = app(RingkasanDivisi::class)->semua();

        $this->assertSame('ok', $hasil[0]['status']);
        $this->assertSame('gagal', $hasil[1]['status']);
        $this->assertStringContainsString('secret', $hasil[1]['pesan']);
        $this->assertSame('belum_diatur', $hasil[2]['status']);
        Http::assertSentCount(2);
    }

    public function test_aplikasi_tidak_terjangkau_menjadi_kartu_gagal(): void
    {
        Http::fake([
            'marketing.test/*' => Http::failedConnection(),
            '*' => Http::response($this->jawaban('finance')),
        ]);

        $hasil = app(RingkasanDivisi::class)->semua();

        $this->assertSame('gagal', $hasil[0]['status']);
        $this->assertStringContainsString('tidak bisa dihubungi', $hasil[0]['pesan']);
        $this->assertSame('ok', $hasil[1]['status']);
    }

    public function test_dashboard_menampilkan_ringkasan_hanya_untuk_yang_berizin(): void
    {
        Http::fake(['*' => Http::response($this->jawaban('marketing'))]);

        $this->actingAs($this->direktur())->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard')
                ->loadDeferredProps(fn (Assert $reload) => $reload->has('ringkasan', 3)));

        $this->actingAs($this->direktur(['dashboard.view']))->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->where('ringkasan', null));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/ringkasan-divisi')->assertRedirect();
    }

    public function test_tanpa_izin_ditolak(): void
    {
        $this->actingAs($this->direktur(['dashboard.view']))->get('/ringkasan-divisi')->assertForbidden();
    }
}
