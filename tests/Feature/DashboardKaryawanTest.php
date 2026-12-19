<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as PermintaanHttp;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Menu Dashboard Karyawan: data diri, moto hidup & saldo koperasi dari aplikasi HR, diambil lewat PT MSS SSO. */
class DashboardKaryawanTest extends TestCase
{
    use RefreshDatabase;

    private const URL_SSO = 'http://sso.test/api/sso/karyawan';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.sso.url' => 'http://sso.test', 'services.sso.system_slug' => 'aplikasi-uji', 'services.sso.secret' => 'rahasia-uji']);
        Http::preventStrayRequests();
    }

    private function user(): User
    {
        // Tanpa permission apa pun: menu ini untuk semua user
        return User::factory()->denganIzin([])->create(['sso_id' => 77]);
    }

    public function test_menampilkan_data_karyawan_dari_sso(): void
    {
        Http::fake([self::URL_SSO => Http::response([
            'status' => 'ok',
            'versi' => 1,
            'karyawan' => ['nip' => 'MSS-101', 'nama' => 'Rina Marlina', 'masa_kerja' => '2 tahun'],
            'moto' => 'Pantang menyerah!',
            'sensitif' => ['nik' => '3215010101900001'],
            'koperasi' => ['saldo' => 400000],
            'lain' => 'tidak diteruskan',
        ])]);

        $this->actingAs($this->user())->get('/dashboard-karyawan')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('DashboardKaryawan')
            ->where('dashboard.status', 'ok')
            ->where('dashboard.karyawan.nama', 'Rina Marlina')
            ->where('dashboard.moto', 'Pantang menyerah!')
            ->where('dashboard.sensitif.nik', '3215010101900001')
            ->where('dashboard.koperasi.saldo', 400000)
            ->missing('dashboard.lain'));

        Http::assertSent(fn (PermintaanHttp $p) => $p->url() === self::URL_SSO
            && $p['sub'] === 77 && $p['system_slug'] === 'aplikasi-uji' && $p['secret'] === 'rahasia-uji');
    }

    public function test_akun_belum_terhubung_dengan_data_karyawan(): void
    {
        Http::fake([self::URL_SSO => Http::response(['status' => 'belum_terhubung', 'message' => 'x'], 404)]);

        $this->actingAs($this->user())->get('/dashboard-karyawan')
            ->assertInertia(fn (Assert $page) => $page->where('dashboard', ['status' => 'belum_terhubung']));
    }

    public function test_sso_atau_hr_gagal(): void
    {
        $user = $this->user();

        Http::fake([self::URL_SSO => Http::response(['status' => 'gagal', 'message' => 'Aplikasi HR sedang tidak bisa dihubungi.'], 503)]);
        $this->actingAs($user)->get('/dashboard-karyawan')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('dashboard', ['status' => 'gagal', 'pesan' => 'Aplikasi HR sedang tidak bisa dihubungi.']));

        Http::fake([self::URL_SSO => Http::failedConnection()]);
        $this->get('/dashboard-karyawan')->assertInertia(fn (Assert $page) => $page
            ->where('dashboard.status', 'gagal')
            ->where('dashboard.pesan', 'PT MSS SSO sedang tidak bisa dihubungi. Coba lagi beberapa saat lagi.'));
    }

    public function test_sso_belum_diatur_dan_tamu(): void
    {
        Http::fake();
        config(['services.sso.secret' => '']);

        $this->actingAs($this->user())->get('/dashboard-karyawan')->assertInertia(fn (Assert $page) => $page->where('dashboard.status', 'gagal'));
        Http::assertNothingSent();

        auth()->logout();
        $this->get('/dashboard-karyawan')->assertRedirect('/login');
    }
}
