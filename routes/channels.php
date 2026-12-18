<?php

use App\Models\User;
use App\Support\Realtime;
use Illuminate\Support\Facades\Broadcast;

/*
| Saluran realtime (otorisasi untuk server Reverb bersama di aplikasi SSO). Lihat App\Support\Realtime dan
| config/realtime.php.
*/

$aplikasi = Realtime::aplikasi();

// Data aplikasi ini berubah: halaman yang terbuka memuat ulang datanya
Broadcast::channel("{$aplikasi}.data", fn (User $user) => true);

// Data aplikasi sumber berubah (mis. PO di Marketing): tarik perubahannya lalu muat ulang
foreach (array_keys(config('realtime.sumber', [])) as $saluran) {
    Broadcast::channel($saluran, fn (User $user) => true);
}

// Akun / role / permission user ini diubah di SSO: hak akses langsung diperbarui
Broadcast::channel('sso.akses.{ssoId}', fn (User $user, string $ssoId) => $user->sso_id !== null && (string) $user->sso_id === $ssoId);

// Siapa saja yang sedang membuka aplikasi ini (avatar + titik hijau di header)
Broadcast::channel("{$aplikasi}.online", fn (User $user) => Realtime::anggota($user));
