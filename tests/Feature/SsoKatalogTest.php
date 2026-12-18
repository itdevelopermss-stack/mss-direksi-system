<?php

namespace Tests\Feature;

use App\Support\HakAkses;
use ReflectionClass;
use Tests\TestCase;

class SsoKatalogTest extends TestCase
{
    private const SECRET = 'rahasia-uji-katalog';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.sso.system_slug' => 'direksi', 'services.sso.secret' => self::SECRET]);
    }

    /** @return array<string, string> */
    private function header(?int $waktu = null, string $secret = self::SECRET, string $slug = 'direksi'): array
    {
        $waktu ??= time();

        return [
            'X-SSO-Timestamp' => (string) $waktu,
            'X-SSO-Signature' => hash_hmac('sha256', "catalog|{$slug}|{$waktu}", $secret),
        ];
    }

    public function test_sso_membaca_katalog_dengan_tanda_tangan_sah(): void
    {
        $this->getJson('/sso/permissions', $this->header())
            ->assertOk()
            ->assertJsonPath('system', 'direksi')
            ->assertJsonPath('type', 'permissions')
            ->assertJsonFragment(['key' => 'dashboard.view', 'label' => 'Lihat dashboard', 'group' => 'Dashboard']);
    }

    public function test_permintaan_tanpa_atau_dengan_tanda_tangan_salah_ditolak(): void
    {
        $this->getJson('/sso/permissions')->assertUnauthorized();
        $this->getJson('/sso/permissions', $this->header(secret: 'secret-lain'))->assertUnauthorized();
        $this->getJson('/sso/permissions', $this->header(slug: 'aplikasi-lain'))->assertUnauthorized();
        $this->getJson('/sso/permissions', $this->header(time() - 301))->assertUnauthorized();
        $this->getJson('/sso/permissions', ['X-SSO-Timestamp' => 'abc', 'X-SSO-Signature' => 'x'])->assertUnauthorized();
    }

    public function test_ditolak_bila_sso_secret_belum_diatur(): void
    {
        config(['services.sso.secret' => null]);

        $this->getJson('/sso/permissions', $this->header(secret: ''))->assertUnauthorized();
    }

    public function test_katalog_memuat_semua_konstanta_permission_tanpa_duplikat(): void
    {
        $konstanta = array_filter((new ReflectionClass(HakAkses::class))->getConstants(), 'is_string');
        $katalog = array_column(HakAkses::katalog(), 'key');

        $this->assertSame(array_values(array_unique($konstanta)), $katalog);
        foreach (HakAkses::katalog() as $item) {
            $this->assertNotSame('', $item['label']);
            $this->assertNotSame('', $item['group']);
        }
    }
}
