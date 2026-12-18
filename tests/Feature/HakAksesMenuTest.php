<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class HakAksesMenuTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string, string}> */
    public static function menu(): array
    {
        return [
            'dashboard' => ['/dashboard', 'dashboard.view', 'Dashboard'],
            'approval' => ['/approval', 'approval.view', 'Approval/Index'],
        ];
    }

    #[DataProvider('menu')]
    public function test_menu_terbuka_untuk_user_dengan_permission(string $url, string $izin, string $komponen): void
    {
        $user = User::factory()->denganIzin([$izin])->create();

        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component($komponen)->where('auth.permissions', [$izin]));
    }

    #[DataProvider('menu')]
    public function test_menu_ditolak_403_tanpa_permission(string $url, string $izin, string $komponen): void
    {
        $user = User::factory()->denganIzin(['permission.lain'])->create();

        $this->actingAs($user)->get($url)->assertForbidden();
    }

    #[DataProvider('menu')]
    public function test_super_admin_membuka_semua_menu(string $url, string $izin, string $komponen): void
    {
        $this->actingAs(User::factory()->superAdmin()->create())->get($url)->assertOk();
    }

    public function test_beranda_mengarah_ke_halaman_pertama_yang_boleh_diakses(): void
    {
        $user = User::factory()->denganIzin(['dashboard.view'])->create();

        $this->actingAs($user)->get('/')->assertRedirect('/dashboard');
    }

    public function test_user_yang_sudah_login_dialihkan_dari_halaman_login(): void
    {
        $this->actingAs(User::factory()->create())->get('/login')->assertRedirect('/');
    }
}
