<?php

namespace Tests\Feature;

use App\Events\DataBerubah;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Realtime lewat Laravel Reverb: sinyal DataBerubah setelah data berubah, otorisasi saluran, pembaruan hak akses dari
 * SSO, sinkron aplikasi sumber saat muat ulang, dan konfigurasi koneksi untuk browser.
 */
class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    private const SSO_URL = 'https://sso.contoh.test';

    private string $aplikasi;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aplikasi = (string) config('realtime.aplikasi');

        config([
            'services.sso.url' => self::SSO_URL,
            'services.sso.system_slug' => $this->aplikasi,
            'services.sso.secret' => 'rahasia-uji',
        ]);

        Schema::create('uji_realtime', function (Blueprint $table): void {
            $table->id();
            $table->string('nama');
        });

        Route::middleware('web')->group(function (): void {
            Route::post('/uji-realtime', fn () => tap('ok', fn () => DB::table('uji_realtime')->insert(['nama' => 'baru'])));
            Route::get('/uji-realtime', fn () => tap('ok', fn () => DB::table('uji_realtime')->insert(['nama' => 'baca'])));
            Route::post('/uji-realtime/akun', fn () => tap('ok', fn () => User::factory()->create()));
            Route::middleware('auth')->get('/uji-realtime/sinkron', fn () => 'ok');
        });
    }

    /** Aktifkan driver Reverb (tanpa server sungguhan) lalu daftarkan ulang saluran di routes/channels.php. */
    private function aktifkanReverb(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'kunci-uji',
            'broadcasting.connections.reverb.secret' => 'rahasia-uji',
            'broadcasting.connections.reverb.app_id' => '123456',
        ]);
        Broadcast::purge();
        require base_path('routes/channels.php');
    }

    public function test_perubahan_data_lewat_post_mengirim_sinyal_ke_saluran_aplikasi(): void
    {
        Event::fake([DataBerubah::class]);

        $this->withHeader('X-Socket-ID', '111.222')->post('/uji-realtime')->assertOk();

        Event::assertDispatched(DataBerubah::class, function (DataBerubah $event): bool {
            $saluran = $event->broadcastOn();

            return in_array('uji_realtime', $event->tabel, true)
                && $event->aplikasi === $this->aplikasi
                && $event->socket === '111.222'
                && $saluran instanceof PrivateChannel
                && $saluran->name === "private-{$this->aplikasi}.data";
        });
    }

    public function test_get_dan_perubahan_salinan_akun_tidak_mengirim_sinyal(): void
    {
        Event::fake([DataBerubah::class]);

        $this->get('/uji-realtime')->assertOk();
        $this->post('/uji-realtime/akun')->assertOk();

        Event::assertNotDispatched(DataBerubah::class);
    }

    public function test_otorisasi_saluran_realtime(): void
    {
        $this->aktifkanReverb();
        $user = User::factory()->create(['sso_id' => '42']);

        $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-{$this->aplikasi}.data"])->assertUnauthorized();

        $this->actingAs($user);
        $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-{$this->aplikasi}.data"])->assertOk();
        foreach (array_keys(config('realtime.sumber')) as $saluran) {
            $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "private-{$saluran}"])->assertOk();
        }
        $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sso.akses.42'])->assertOk();
        $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-sso.akses.43'])->assertForbidden();

        $presence = $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "presence-{$this->aplikasi}.online"])->assertOk();
        $anggota = json_decode($presence->json('channel_data'), true);
        $this->assertSame('42', $anggota['user_info']['id']);
        $this->assertSame($user->name, $anggota['user_info']['nama']);
        $this->assertNull($anggota['user_info']['foto']);

        // Foto profil ikut dikirim agar daftar "Sedang online" menampilkan foto, bukan hanya inisial
        $user->forceFill(['foto_versi' => 'foto1'])->save();
        $presence = $this->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => "presence-{$this->aplikasi}.online"])->assertOk();
        $this->assertSame("/profil/foto/{$user->id}?v=foto1", json_decode($presence->json('channel_data'), true)['user_info']['foto']);
    }

    public function test_hak_akses_diperbarui_dari_sso_tanpa_login_ulang(): void
    {
        $user = User::factory()->create(['sso_id' => '42', 'permissions' => ['dashboard.view']]);
        Http::fake([self::SSO_URL.'/api/sso/claims' => Http::response([
            'aktif' => true,
            'claims' => ['sub' => 42, 'name' => 'Nama Baru', 'email' => $user->email, 'role' => 'Role Baru', 'permissions' => ['dashboard.view', 'izin.baru']],
        ])]);

        $this->actingAs($user)->postJson('/realtime/akses')->assertOk()->assertJson(['status' => 'diperbarui']);

        $user->refresh();
        $this->assertSame('Nama Baru', $user->name);
        $this->assertSame('Role Baru', $user->role);
        $this->assertSame(['dashboard.view', 'izin.baru'], $user->permissions);
        $this->assertAuthenticatedAs($user);
        Http::assertSent(fn ($request) => $request['sub'] === '42' && $request['system_slug'] === $this->aplikasi && $request['secret'] === 'rahasia-uji');
    }

    public function test_akses_dicabut_di_sso_langsung_logout(): void
    {
        $user = User::factory()->create(['sso_id' => '42']);
        Http::fake([self::SSO_URL.'/api/sso/claims' => Http::response(['aktif' => false, 'claims' => null])]);

        $this->actingAs($user)->postJson('/realtime/akses')->assertOk()->assertJson(['status' => 'keluar']);

        $this->assertGuest();
    }

    public function test_akses_tetap_bila_sso_tidak_terjangkau_atau_akun_lokal(): void
    {
        Http::fake([self::SSO_URL.'/api/sso/claims' => Http::response([], 500)]);

        $this->actingAs(User::factory()->create(['sso_id' => '42']))->postJson('/realtime/akses')->assertStatus(503);
        $this->assertAuthenticated();

        $this->actingAs(User::factory()->create(['sso_id' => null]))->postJson('/realtime/akses')->assertOk()->assertJson(['status' => 'tetap']);
        Http::assertSentCount(1);
    }

    public function test_muat_ulang_karena_sinyal_aplikasi_sumber_menarik_perubahan_dulu(): void
    {
        $sinkron = new class
        {
            public int $jalan = 0;

            public function jalankan(): int
            {
                return ++$this->jalan;
            }
        };
        $this->app->instance('sinkron-uji', $sinkron);
        config(['realtime.sinkron.uji' => ['sinkron-uji']]);
        $this->actingAs(User::factory()->create());

        $this->get('/uji-realtime/sinkron')->assertOk();
        $this->assertSame(0, $sinkron->jalan);

        $this->withHeader('X-Realtime-Sinkron', 'uji')->get('/uji-realtime/sinkron')->assertOk();
        $this->assertSame(1, $sinkron->jalan);

        // Sumber tak dikenal diabaikan
        $this->withHeader('X-Realtime-Sinkron', 'lain')->get('/uji-realtime/sinkron')->assertOk();
        $this->assertSame(1, $sinkron->jalan);
    }

    public function test_sinkron_tidak_diulang_bila_controller_sudah_menyinkronkan_sendiri(): void
    {
        config(['realtime.sinkron.uji' => [SinkronUjiRealtime::class]]);
        SinkronUjiRealtime::$jalan = 0;
        Route::middleware(['web', 'auth'])->get('/uji-realtime/sinkron-sendiri', fn (SinkronUjiRealtime $sinkron) => $sinkron->jalankan());
        $this->actingAs(User::factory()->create());

        $this->withHeader('X-Realtime-Sinkron', 'uji')->get('/uji-realtime/sinkron-sendiri')->assertOk();
        $this->assertSame(1, SinkronUjiRealtime::$jalan);

        $this->withHeader('X-Realtime-Sinkron', 'uji')->get('/uji-realtime/sinkron')->assertOk();
        $this->assertSame(2, SinkronUjiRealtime::$jalan);
    }

    public function test_konfigurasi_koneksi_dibagikan_ke_browser(): void
    {
        $user = User::factory()->create(['sso_id' => '42']);
        $request = Request::create('/');
        $request->setUserResolver(fn () => $user);
        $bagikan = fn () => value(app(HandleInertiaRequests::class)->share($request)['realtime']);

        // Broadcast tidak aktif (BROADCAST_CONNECTION=null): browser tidak menyambung
        $this->assertNull($bagikan());

        $this->aktifkanReverb();
        $konfigurasi = $bagikan();

        $this->assertSame('kunci-uji', $konfigurasi['key']);
        $this->assertSame("{$this->aplikasi}.data", $konfigurasi['data']);
        $this->assertSame("{$this->aplikasi}.online", $konfigurasi['online']);
        $this->assertSame('sso.akses.42', $konfigurasi['akses']);
        $this->assertSame('42', $konfigurasi['saya']);
        $this->assertEquals((object) config('realtime.sumber'), $konfigurasi['sumber']);
    }
}

/** Kelas sinkron palsu untuk RealtimeTest. */
class SinkronUjiRealtime
{
    public static int $jalan = 0;

    public function jalankan(): int
    {
        return ++self::$jalan;
    }
}
