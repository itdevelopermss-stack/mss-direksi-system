<?php

namespace Tests\Feature;

use App\Http\Controllers\SsoController;
use App\Models\User;
use App\Support\StateSso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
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
        $this->get('/sso/redirect')->assertRedirectContains(self::SSO_URL.'/launch/direksi?state=');
    }

    public function test_redirect_sso_ditolak_bila_konfigurasi_belum_lengkap(): void
    {
        config(['services.sso.secret' => '']);

        $this->get('/sso/redirect')->assertRedirect('/login')->assertSessionHasErrors('sso');
    }

    public function test_callback_membuat_user_menyimpan_hak_akses_dan_login(): void
    {
        $this->fakeExchange();

        $this->callbackSso('/sso/callback?code='.$this->kode())->assertRedirect('/dashboard');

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

        $this->callbackSso('/sso/callback?code='.$this->kode())->assertRedirect('/dashboard');

        $user = User::where('email', 'dimas@contoh.test')->sole();
        $this->assertSame('Viewer', $user->role);
        $this->assertSame(['dashboard.view'], $user->permissions);
        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_callback_ditolak_bila_kode_tidak_valid_di_server_sso(): void
    {
        $this->fakeExchange(status: 401);

        $this->callbackSso('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_callback_ditolak_bila_token_untuk_aplikasi_lain(): void
    {
        $this->fakeExchange(['aud' => 'billing']);

        $this->callbackSso('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
    }

    public function test_callback_ditolak_bila_role_tidak_punya_permission_direksi(): void
    {
        $this->fakeExchange(['permissions' => ['pengeluaran.view']]);

        $this->callbackSso('/sso/callback?code='.$this->kode())->assertRedirect('/login')->assertSessionHasErrors('sso');
        $this->assertGuest();
    }

    public function test_callback_tanpa_kode_maupun_token_ditolak(): void
    {
        Http::fake();

        $this->callbackSso('/sso/callback')->assertRedirect('/login')->assertSessionHasErrors('sso');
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

    public function test_callback_tanpa_state_dari_browser_ini_tidak_menukar_kode_dan_memulai_login_ulang(): void
    {
        Http::fake();

        // Tautan berisi kode milik orang lain (login CSRF): kode tidak ditukar, browser diarahkan ke SSO dengan state baru
        $lokasi = $this->get('/sso/callback?code='.str_repeat('a', 48).'&state=stateMilikPenyerang123')
            ->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith(config('services.sso.url').'/launch/'.config('services.sso.system_slug').'?state=', $lokasi);
        $this->assertGuest();

        // SSO kembali tanpa state yang cocok sesaat setelah itu: ditolak tanpa memantul berulang
        $this->get('/sso/callback?code='.str_repeat('a', 48))->assertRedirect();
        $this->assertGuest();
        $this->assertNull(session(StateSso::SESI));
        Http::assertNothingSent();
    }

    public function test_tombol_login_sso_membawa_state_baru(): void
    {
        $lokasi = $this->get('/sso/redirect')->assertRedirect()->headers->get('Location');

        $this->assertMatchesRegularExpression('/\/launch\/'.preg_quote(config('services.sso.system_slug'), '/').'\?state=[A-Za-z0-9]{40}$/', $lokasi);
        $this->assertSame(substr($lokasi, -40), session(StateSso::SESI)['nilai']);
    }

    /**
     * Callback SSO dari login yang dimulai browser ini sendiri: state di sesi sama dengan state di URL.
     */
    private function callbackSso(string $uri): TestResponse
    {
        return $this->withSession([StateSso::SESI => ['nilai' => 'stateUji1234567890', 'waktu' => time()]])
            ->get($uri.(str_contains($uri, '?') ? '&' : '?').'state=stateUji1234567890');
    }
}
