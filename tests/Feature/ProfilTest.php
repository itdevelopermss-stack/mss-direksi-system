<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\SinkronSso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * Lengkapi Profil (wajib saat login pertama) & Pengaturan Akun. Tanda tangan dan foto profil tersimpan terpusat di PT MSS SSO:
 * diunggah di satu aplikasi, berlaku di semua aplikasi.
 */
class ProfilTest extends TestCase
{
    use RefreshDatabase;

    private const SSO_URL = 'https://sso.contoh.test';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::preventStrayRequests();
        config([
            'services.sso.url' => self::SSO_URL,
            'services.sso.system_slug' => (string) config('realtime.aplikasi'),
            'services.sso.secret' => 'rahasia-uji',
        ]);
    }

    private function png(): string
    {
        return (string) UploadedFile::fake()->image('ttd.png', 300, 120)->get();
    }

    /** SSO tiruan: $versi = versi yang dibalas saat unggah & unduh; $claims = data akun di SSO. */
    private function fakeSso(string $versi = 'versibaru', array $claims = []): void
    {
        Http::fake([
            self::SSO_URL.'/api/sso/claims' => Http::response(['aktif' => true, 'claims' => [
                'sub' => '42', 'name' => 'Budi', 'email' => 'budi@contoh.test', 'division' => 'Operasional', 'position' => 'Staff',
                'branch' => 'Karawang', 'ttd' => null, 'foto' => null, 'role' => 'Staff', 'permissions' => ['dashboard.view'], ...$claims,
            ]]),
            self::SSO_URL.'/api/sso/profil/unggah' => Http::response(['versi' => $versi]),
            self::SSO_URL.'/api/sso/profil/unduh' => Http::response($this->png(), 200, ['X-Versi' => $versi]),
            self::SSO_URL.'/api/sso/profil/hapus-foto' => Http::response(['versi' => null]),
        ]);
    }

    private function user(bool $lengkap = true): User
    {
        $pabrik = $lengkap ? User::factory() : User::factory()->belumLengkapiProfil();

        return $pabrik->create([
            'sso_id' => '42', 'name' => 'Budi', 'email' => 'budi@contoh.test', 'division' => 'Operasional', 'position' => 'Staff', 'branch' => 'Karawang',
        ]);
    }

    public function test_user_baru_melihat_data_akun_dan_wajib_unggah_ttd_sebelum_masuk(): void
    {
        $this->fakeSso();
        $user = $this->user(lengkap: false);

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/lengkapi-profil');
        $this->get('/pengaturan-akun')->assertRedirect('/lengkapi-profil');
        $this->getJson('/dashboard')->assertForbidden();
        $this->get('/lengkapi-profil')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profil/Lengkapi')
            ->where('akun', ['username' => 'Budi', 'email' => 'budi@contoh.test', 'divisi' => 'Operasional', 'jabatan' => 'Staff', 'branch' => 'Karawang']));
    }

    public function test_ttd_diteruskan_ke_sso_lalu_user_bisa_masuk(): void
    {
        $this->fakeSso();
        $user = $this->user(lengkap: false);

        $this->actingAs($user)
            ->post('/lengkapi-profil', ['ttd' => UploadedFile::fake()->image('ttd.png', 300, 120), 'name' => 'Nama Palsu'])
            ->assertSessionHasNoErrors()->assertRedirect('/dashboard');

        $this->assertSame('versibaru', $user->refresh()->ttd_versi);
        $this->assertSame('Budi', $user->name);
        Http::assertSent(fn (Request $r) => $r->url() === self::SSO_URL.'/api/sso/profil/unggah' && $r->hasFile('berkas')
            && str_contains($r->body(), 'rahasia-uji') && str_contains($r->body(), "\r\n\r\n42\r\n"));
        $this->get('/dashboard')->assertOk();
        $this->get('/lengkapi-profil')->assertRedirect('/dashboard');
    }

    public function test_ttd_yang_sudah_diunggah_di_aplikasi_lain_tidak_diminta_lagi(): void
    {
        $this->fakeSso('darifinance', ['ttd' => 'darifinance', 'foto' => 'fotolain']);
        $user = $this->user(lengkap: false);

        $this->actingAs($user)->get('/lengkapi-profil')->assertRedirect('/dashboard');

        $user->refresh();
        $this->assertSame(['darifinance', 'fotolain'], [$user->ttd_versi, $user->foto_versi]);
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->where('auth.user.foto', '/profil/foto?v=fotolain'));
        $this->get('/profil/ttd')->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_pesan_penolakan_dari_sso_tampil_dan_file_tidak_dianggap_tersimpan(): void
    {
        Http::fake([self::SSO_URL.'/api/sso/profil/unggah' => Http::response(['message' => 'x', 'errors' => ['berkas' => ['Latar tanda tangan belum transparan.']]], 422)]);
        $user = $this->user(lengkap: false);

        $this->actingAs($user)->post('/lengkapi-profil', ['ttd' => UploadedFile::fake()->image('ttd.png', 300, 120)])
            ->assertSessionHasErrors(['ttd' => 'Latar tanda tangan belum transparan.']);
        $this->post('/lengkapi-profil', [])->assertSessionHasErrors(['ttd' => 'Tanda tangan wajib diunggah.']);
        $this->post('/lengkapi-profil', ['ttd' => UploadedFile::fake()->image('ttd.jpg', 300, 120)])
            ->assertSessionHasErrors(['ttd' => 'Tanda tangan harus file PNG.']);

        $this->assertFalse($user->fresh()->profilLengkap());
    }

    public function test_sso_mati_memberi_pesan_jelas_dan_user_yang_sudah_lengkap_tetap_bisa_bekerja(): void
    {
        Http::fake(fn () => throw new ConnectionException('mati'));
        $baru = $this->user(lengkap: false);

        $this->actingAs($baru)->get('/lengkapi-profil')->assertOk();
        $this->post('/lengkapi-profil', ['ttd' => UploadedFile::fake()->image('ttd.png', 300, 120)])
            ->assertSessionHasErrors(['ttd' => 'Tanda tangan belum tersimpan karena PT MSS SSO tidak bisa dihubungi. Coba lagi beberapa saat lagi.']);

        $lama = User::factory()->create(['foto_versi' => 'foto1']);
        $this->actingAs($lama)->get('/dashboard')->assertOk();
        $this->get('/pengaturan-akun')->assertOk();
        $this->get('/profil/foto?v=foto1')->assertNotFound();
    }

    public function test_pengaturan_akun_hanya_mengubah_ttd_dan_foto(): void
    {
        $this->fakeSso();
        $user = $this->user();

        $this->actingAs($user)->get('/pengaturan-akun')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Profil/PengaturanAkun')
            ->where('akun', ['username' => 'Budi', 'email' => 'budi@contoh.test', 'divisi' => 'Operasional', 'jabatan' => 'Staff', 'branch' => 'Karawang'])
            ->where('ttdUrl', '/profil/ttd?v=contoh')
            ->where('auth.user.foto', null));

        $this->from('/pengaturan-akun')->post('/pengaturan-akun/ttd', ['ttd' => UploadedFile::fake()->image('ttd.png', 300, 120), 'name' => 'Palsu', 'email' => 'palsu@contoh.test'])
            ->assertSessionHasNoErrors()->assertRedirect('/pengaturan-akun');
        $this->from('/pengaturan-akun')->post('/pengaturan-akun/foto', ['foto' => UploadedFile::fake()->image('saya.jpg', 512, 512), 'branch' => 'Palsu'])
            ->assertSessionHasNoErrors()->assertRedirect('/pengaturan-akun');

        $user->refresh();
        $this->assertSame(['versibaru', 'versibaru'], [$user->ttd_versi, $user->foto_versi]);
        $this->assertSame(['Budi', 'budi@contoh.test', 'Karawang'], [$user->name, $user->email, $user->branch]);
        $this->get('/profil/foto?v=versibaru')->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->post('/pengaturan-akun/foto', ['foto' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors(['foto' => 'Foto profil harus JPG, PNG, atau WEBP.']);
        $this->delete('/pengaturan-akun/foto')->assertSessionHasNoErrors();
        $this->assertNull($user->refresh()->foto_versi);
        $this->assertSame(["profil/{$user->id}/ttd-versibaru.png"], Storage::disk('local')->allFiles());
    }

    public function test_perubahan_di_aplikasi_lain_ikut_tersinkron_dan_salinan_lama_diganti(): void
    {
        $user = $this->user();
        Storage::disk('local')->put("profil/{$user->id}/ttd-contoh.png", 'lama');
        $claims = [
            'sub' => '42', 'name' => 'Budi', 'email' => 'budi@contoh.test', 'division' => null, 'position' => null, 'branch' => null,
            'role' => 'Staff', 'permissions' => ['dashboard.view'],
        ];
        Http::fake([
            self::SSO_URL.'/api/sso/users' => Http::sequence()
                ->push(['data' => [[...$claims]]])
                ->push(['data' => [[...$claims, 'ttd' => 'versibaru', 'foto' => null]]]),
            self::SSO_URL.'/api/sso/master' => Http::response(['divisi' => [], 'jabatan' => [], 'branch' => []]),
            self::SSO_URL.'/api/sso/profil/unduh' => Http::response($this->png(), 200, ['X-Versi' => 'versibaru']),
        ]);

        // SSO yang belum diperbarui (claims tanpa "ttd") tidak menghapus tanda tangan
        app(SinkronSso::class)->jalankan();
        $this->assertSame('contoh', $user->refresh()->ttd_versi);

        app(SinkronSso::class)->jalankan();
        $this->assertSame('versibaru', $user->refresh()->ttd_versi);
        $this->actingAs($user)->get('/profil/ttd')->assertOk();
        $this->assertSame(["profil/{$user->id}/ttd-versibaru.png"], Storage::disk('local')->allFiles());
    }

    public function test_foto_yang_diganti_di_aplikasi_lain_langsung_tampil_saat_sinyal_realtime_datang(): void
    {
        $user = $this->user();
        Http::fake([
            self::SSO_URL.'/api/sso/users' => Http::response(['data' => [[
                'sub' => '42', 'name' => 'Budi Baru', 'email' => 'budi@contoh.test', 'ttd' => 'contoh', 'foto' => 'fotobaru', 'role' => 'Staff', 'permissions' => ['dashboard.view'],
            ]]]),
            self::SSO_URL.'/api/sso/master' => Http::response(['divisi' => [], 'jabatan' => [], 'branch' => []]),
        ]);

        $this->actingAs($user)->withHeader('X-Realtime-Sinkron', 'sso')->get('/pengaturan-akun')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.foto', '/profil/foto?v=fotobaru')->where('auth.user.nama', 'Budi Baru'));
    }

    public function test_foto_profil_user_lain_untuk_daftar_online(): void
    {
        $rekan = User::factory()->create(['foto_versi' => 'foto1']);
        Storage::disk('local')->put("profil/{$rekan->id}/foto-foto1.jpg", (string) UploadedFile::fake()->image('rekan.jpg', 64, 64)->get());
        $tanpaFoto = User::factory()->create(['foto_versi' => null]);

        $this->get("/profil/foto/{$rekan->id}?v=foto1")->assertRedirect('/login');

        $this->actingAs($this->user());
        $this->get("/profil/foto/{$rekan->id}?v=foto1")->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get("/profil/foto/{$tanpaFoto->id}")->assertNotFound();
        $this->get('/profil/foto/999999')->assertNotFound();
    }

    public function test_tamu_tidak_bisa_membuka_halaman_profil(): void
    {
        foreach (['/lengkapi-profil', '/pengaturan-akun', '/profil/ttd', '/profil/foto'] as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }
}
