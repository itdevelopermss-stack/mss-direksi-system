<?php

namespace App\Models;

use App\Support\ProfilSso;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['sso_id', 'name', 'email', 'division', 'position', 'branch', 'role', 'permissions'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Permission khusus dari SSO Induk yang berarti semua akses. */
    public const SEMUA_AKSES = '*';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'ios_terpasang_at' => 'datetime',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    /** @return list<string> */
    public function daftarIzin(): array
    {
        return array_values(array_filter($this->permissions ?? [], 'is_string'));
    }

    public function isSuperAdmin(): bool
    {
        return in_array(self::SEMUA_AKSES, $this->daftarIzin(), true);
    }

    /** Dipakai Gate::before, jadi middleware can:... dan $user->can(...) membaca permission dari SSO. */
    public function punyaIzin(string $izin): bool
    {
        return $this->isSuperAdmin() || in_array($izin, $this->daftarIzin(), true);
    }

    /** Permission tertulis langsung di role (tanpa "*" Super Admin), untuk tindakan yang harus oleh pejabatnya. */
    public function punyaIzinEksplisit(string $izin): bool
    {
        return in_array($izin, $this->daftarIzin(), true);
    }

    /** Tanda tangan sudah diunggah, di aplikasi ini atau aplikasi MSS lain (syarat membuka menu, lihat PastikanProfilLengkap). */
    public function profilLengkap(): bool
    {
        return filled($this->ttd_versi);
    }

    /** File tanda tangan di disk local; null bila belum diunggah atau belum bisa diambil dari PT MSS SSO. */
    public function pathTtd(): ?string
    {
        return ProfilSso::berkas($this, ProfilSso::TTD);
    }

    public function punyaAkses(): bool
    {
        return $this->daftarIzin() !== [];
    }
}
