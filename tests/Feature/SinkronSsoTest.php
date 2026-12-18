<?php

namespace Tests\Feature;

use App\Http\Controllers\SsoController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use App\Support\SinkronSso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Nama, email, divisi, jabatan, dan branch user selalu mengikuti PT MSS SSO. */
class SinkronSsoTest extends TestCase
{
    use RefreshDatabase;

    private const SSO_URL = 'https://sso.contoh.test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.sso.url' => self::SSO_URL,
            'services.sso.system_slug' => (string) config('realtime.aplikasi'),
            'services.sso.secret' => 'rahasia-uji',
        ]);
    }

    /** @param  list<array<string, mixed>>  $users */
    private function fakeSso(array $users, int $status = 200): void
    {
        Http::fake([
            self::SSO_URL.'/api/sso/users' => Http::response(['data' => $users], $status),
            self::SSO_URL.'/api/sso/master' => Http::response(['divisi' => [], 'jabatan' => [], 'branch' => []], $status),
        ]);
    }

    /** @return array<string, mixed> */
    private function claims(array $ubah = []): array
    {
        return [
            'sub' => '42', 'name' => 'Rina Baru', 'email' => 'rina.baru@contoh.test', 'division' => 'Divisi Baru',
            'position' => 'Jabatan Baru', 'branch' => 'Karawang', 'role' => 'Role Baru', 'permissions' => ['dashboard.view'],
            ...$ubah,
        ];
    }

    public function test_data_user_disamakan_dengan_sso(): void
    {
        $rina = User::factory()->create(['sso_id' => '42', 'name' => 'Rina Lama', 'email' => 'rina@contoh.test', 'position' => null, 'branch' => null]);
        $this->fakeSso([$this->claims(), $this->claims(['sub' => '77', 'email' => 'belum.login@contoh.test'])]);

        $this->assertSame(1, app(SinkronSso::class)->jalankan());

        $rina->refresh();
        $this->assertSame('Rina Baru', $rina->name);
        $this->assertSame('rina.baru@contoh.test', $rina->email);
        $this->assertSame('Divisi Baru', $rina->division);
        $this->assertSame('Jabatan Baru', $rina->position);
        $this->assertSame('Karawang', $rina->branch);
        $this->assertSame('Role Baru', $rina->role);
        // User yang belum pernah login tidak dibuat; dibuat saat login pertama
        $this->assertDatabaseMissing('users', ['email' => 'belum.login@contoh.test']);
        Http::assertSent(fn ($request) => $request->url() === self::SSO_URL.'/api/sso/users' && $request['secret'] === 'rahasia-uji');
    }

    public function test_user_yang_aksesnya_dicabut_di_sso_kehilangan_role_dan_permission(): void
    {
        $rina = User::factory()->create(['sso_id' => '42', 'role' => 'Role Lama', 'permissions' => ['dashboard.view']]);
        $dicabut = User::factory()->create(['sso_id' => '99', 'role' => 'Staff', 'permissions' => ['dashboard.view']]);
        $lokal = User::factory()->create(['sso_id' => null, 'role' => 'Admin Lokal', 'permissions' => ['dashboard.view']]);
        $this->fakeSso([$this->claims()]);

        $this->assertSame(2, app(SinkronSso::class)->jalankan());

        $this->assertSame('Role Baru', $rina->refresh()->role);
        $dicabut->refresh();
        $this->assertNull($dicabut->role);
        $this->assertSame([], $dicabut->permissions);
        $this->assertFalse($dicabut->punyaAkses());
        // User tanpa id SSO (bukan dari SSO) tidak disentuh
        $this->assertSame('Admin Lokal', $lokal->refresh()->role);

        // Sinkron berikutnya tidak menyimpan ulang user yang sudah dicabut
        $this->assertSame(1, app(SinkronSso::class)->jalankan());
    }

    public function test_respons_sso_tanpa_daftar_users_tidak_mencabut_akses_siapa_pun(): void
    {
        $rina = User::factory()->create(['sso_id' => '42', 'role' => 'Role Lama', 'permissions' => ['dashboard.view']]);
        Http::fake([self::SSO_URL.'/api/sso/users' => Http::response(['pesan' => 'bukan daftar'])]);

        try {
            app(SinkronSso::class)->jalankan();
            $this->fail('Respons tanpa daftar users seharusnya ditolak.');
        } catch (\RuntimeException) {
            // diharapkan
        }

        $this->assertSame('Role Lama', $rina->refresh()->role);
    }

    public function test_login_mencari_user_berdasarkan_id_sso_sehingga_ganti_email_tidak_membuat_akun_baru(): void
    {
        $rina = User::factory()->create(['sso_id' => '42', 'email' => 'rina@contoh.test']);

        $user = app(SsoController::class)->sinkronkanUser('Rina.Baru@contoh.test', $this->claims());

        $this->assertTrue($user->is($rina));
        $this->assertSame('rina.baru@contoh.test', $user->email);
        $this->assertSame(1, User::count());
    }

    public function test_email_tidak_diganti_bila_sudah_dipakai_user_lain(): void
    {
        $rina = User::factory()->create(['sso_id' => '42', 'email' => 'rina@contoh.test']);
        User::factory()->create(['sso_id' => '43', 'email' => 'rina.baru@contoh.test']);

        app(SsoController::class)->sinkronkanUser('rina.baru@contoh.test', $this->claims());

        $this->assertSame('rina@contoh.test', $rina->fresh()->email);
        $this->assertSame('Rina Baru', $rina->fresh()->name);
    }

    public function test_perintah_sso_sinkron(): void
    {
        $rina = User::factory()->create(['sso_id' => '42']);
        $this->fakeSso([$this->claims()]);

        $this->artisan('sso:sinkron')->expectsOutputToContain('User disamakan dengan SSO: 1')->assertSuccessful();
        $this->assertSame('Rina Baru', $rina->fresh()->name);
    }

    public function test_perintah_sso_sinkron_gagal_bila_sso_menolak(): void
    {
        $this->fakeSso([], 500);

        $this->artisan('sso:sinkron')->assertFailed();
    }

    public function test_sinyal_realtime_dari_sso_menyamakan_data_sebelum_halaman_dimuat_ulang(): void
    {
        $this->assertSame('sso', config('realtime.sumber')['sso.master'] ?? null);
        $rina = User::factory()->create(['sso_id' => '42', 'name' => 'Rina Lama']);
        $this->fakeSso([$this->claims()]);
        Route::middleware(['web', 'auth'])->get('/uji-sinkron-sso', fn () => 'ok');

        $this->actingAs($rina)->withHeader('X-Realtime-Sinkron', 'sso')->get('/uji-sinkron-sso')->assertOk();

        $this->assertSame('Rina Baru', $rina->fresh()->name);
    }

    public function test_jabatan_dan_branch_dari_sso_dibagikan_ke_halaman(): void
    {
        $user = User::factory()->create(['position' => 'Staff', 'branch' => 'Bekasi']);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);

        $auth = value(app(HandleInertiaRequests::class)->share($request)['auth']['user']);

        $this->assertSame('Staff', $auth['jabatan']);
        $this->assertSame('Bekasi', $auth['branch']);
    }
}
