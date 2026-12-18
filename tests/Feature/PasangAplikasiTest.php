<?php

namespace Tests\Feature;

use App\Http\Controllers\SsoController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasangAplikasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_mengirim_penanda_login_untuk_banner(): void
    {
        $this->actingAs(User::factory()->create())
            ->withSession([SsoController::SESI_ID_LOGIN => 'login-uji'])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('href="/manifest.webmanifest"', false)
            ->assertInertia(fn (Assert $page) => $page->where('pasangAplikasi', ['login' => 'login-uji', 'ios_terpasang' => false]));
    }

    public function test_pemasangan_di_ios_dicatat_di_akun_sendiri(): void
    {
        $this->post('/aplikasi-ios-terpasang')->assertRedirect('/login');

        $user = User::factory()->create();
        $lain = User::factory()->create();
        $this->freezeSecond();
        $this->actingAs($user)->post('/aplikasi-ios-terpasang')->assertNoContent();
        $waktu = $user->fresh()->ios_terpasang_at;
        $this->assertTrue($waktu->equalTo(now()));
        $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('pasangAplikasi.ios_terpasang', true));

        // Dibuka lagi dari aplikasi: waktu pertama tidak berubah, dan akun lain tidak ikut ditandai
        $this->travel(1)->days();
        $this->post('/aplikasi-ios-terpasang')->assertNoContent();
        $this->assertTrue($user->fresh()->ios_terpasang_at->equalTo($waktu));
        $this->assertNull($lain->fresh()->ios_terpasang_at);
    }

    public function test_manifest_aplikasi_valid_dan_ikonnya_ada(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('MSS Direksi', $manifest['short_name']);
        $this->assertNotEmpty($manifest['icons']);
        foreach ($manifest['icons'] as $ikon) {
            [$lebar, $tinggi] = getimagesize(public_path($ikon['src']));
            $this->assertSame($ikon['sizes'], "{$lebar}x{$tinggi}");
        }
    }
}
