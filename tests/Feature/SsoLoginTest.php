<?php

namespace Tests\Feature;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SsoLoginTest extends TestCase
{
    use RefreshDatabase;

    private const SSO_URL = 'https://sso.contoh.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sso.url' => self::SSO_URL,
            'services.sso.system_slug' => 'direksi',
            'services.sso.secret' => 'rahasia-uji',
        ]);
    }

    /** @param  array<string, mixed>  $claims */
    private function fakeExchange(array $claims = [], int $status = 200): void
    {
        Http::fake([
            self::SSO_URL.'/api/sso/exchange' => Http::response([
                'token' => 'x.y.z',
                'claims' => [
                    'aud' => 'direksi',
                    'sub' => '42',
                    'name' => 'Dimas Pratama',
                    'email' => 'dimas@contoh.test',
                    'division' => 'Direksi',
                    'role' => 'Direktur',
                    'permissions' => ['dashboard.view'],
                    ...$claims,
                ],
            ], $status),
        ]);
    }

    private function kode(): string
    {
        return str_repeat('a', 48);
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_halaman_login_merender_tombol_sso(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('ssoSiap', true));
    }

    public function test_redirect_sso_menuju_halaman_launch_aplikasi_direksi(): void
    {
        $this->get('/sso/redirect')->assertRedirect(self::SSO_URL.'/launch/direksi');
    }

    public function test_redirect_sso_ditolak_bila_konfigurasi_belum_lengkap(): void
    {
        config(['services.sso.secret' => '']);

        $this->get('/sso/redirect')->assertRedirect('/login')->assertSessionHasErrors('sso');
    }

    public function test_callback_membuat_user_menyimpan_hak_akses_dan_login(): void
    {
        $this->fakeExchange();

        $this->get('/sso/callback?code='.$this->kode())->assertRedirect('/dashboard');

        $user = User::where('email', 'dimas@contoh.test')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('42', $user->sso_id);
        $this->assertSame('Direktur', $user->role);
        $this->assertSame(['dashboard.view'], $user->permissions);
        $this->assertTrue(session(SsoController::SESI_SSO));
        $this->assertNotEmpty(session(SsoController::SESI_ID_LOGIN));

        Http::assertSent(fn ($request) => $request->url() === self::SSO_URL.'/api/sso/exchange'
            && $request['system_slug'] === 'direksi'
            && $request['secret'] === 'rahasia-uji'
            && $request['code'] === $this->kode());
    }

    public function test_login_ulang_memperbarui_role_dan_mencabut_permission_lama(): void
    {
        User::factory()->create([
            'email' => 'dimas@contoh.test',
            'role' => 'Super Admin',
            'permissions' => [User::SEMUA_AKSES],
        ]);
        $this->fakeExchange(['role' => 'Viewer', 'permissions' => ['dashboard.view']]);

        $this->get('/sso/callback?code='.$this->kode())->assertRedirect('/dashboard');

        $user = User::where('email', 'dimas@contoh.test')->sole();
        $this->assertSame('Viewer', $user->role);
        $this->assertSame(['dashboard.view'], $user->permissions);
        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_callback_ditolak_bila_kode_tidak_valid_di_server_sso(): void
    {
        $this->fakeExchange(status: 401);

        $this->get('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_callback_ditolak_bila_token_untuk_aplikasi_lain(): void
    {
        $this->fakeExchange(['aud' => 'billing']);

        $this->get('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
    }

    public function test_callback_ditolak_bila_role_tidak_punya_permission_direksi(): void
    {
        $this->fakeExchange(['permissions' => ['pengeluaran.view']]);

        $this->get('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
    }

    public function test_callback_tanpa_kode_maupun_token_ditolak(): void
    {
        Http::fake();

        $this->get('/sso/callback')->assertRedirect('/login')->assertSessionHasErrors('sso');
        Http::assertNothingSent();
    }

    public function test_logout_user_sso_kembali_ke_launcher(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withSession([SsoController::SESI_SSO => true])
            ->post('/logout')
            ->assertRedirect(self::SSO_URL.'/launcher?stay=1');

        $this->assertGuest();
    }
}
