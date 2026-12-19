<?php

use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardKaryawanController;
use App\Http\Controllers\HalamanController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\RealtimeController;
use App\Http\Controllers\RingkasanController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\SsoKatalogController;
use App\Support\HakAkses;
use Illuminate\Support\Facades\Route;

/*
 * Login & permission dikelola PT MSS SSO Induk (mss-integrated-system). Tiap route menu dijaga
 * permission dari claims SSO lewat middleware can:..., daftarnya di App\Support\HakAkses.
 */
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::get('/sso/redirect', [SsoController::class, 'redirect'])->middleware('throttle:30,1')->name('sso.redirect');
});
Route::get('/sso/callback', [SsoController::class, 'callback'])->middleware('throttle:30,1')->name('sso.callback');
// Katalog permission untuk SSO Induk (form Role); dilindungi tanda tangan SSO_SECRET, bukan login
Route::get('/sso/permissions', SsoKatalogController::class)->middleware('throttle:30,1')->name('sso.permissions');

Route::middleware('auth')->group(function () {
    // Hak akses diubah di SSO (sinyal realtime): ambil claims terbaru tanpa login ulang
    Route::post('/realtime/akses', [RealtimeController::class, 'akses'])->middleware('throttle:30,1')->name('realtime.akses');

    Route::get('/', fn () => redirect(HakAkses::halamanAwal(auth()->user()) ?? '/login'))->name('home');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::post('/aplikasi-ios-terpasang', [AuthController::class, 'iosTerpasang'])->name('aplikasi-ios-terpasang');

    // Wajib saat login pertama: periksa data akun dari SSO & unggah tanda tangan (dilewati bila sudah diunggah di aplikasi lain)
    Route::controller(ProfilController::class)->group(function () {
        Route::get('/lengkapi-profil', 'create')->name('profil.lengkapi');
        Route::post('/lengkapi-profil', 'store')->middleware('throttle:20,1,profil')->name('profil.simpan');
        Route::get('/profil/ttd', 'ttd')->name('profil.ttd');
        Route::get('/profil/foto', 'foto')->name('profil.foto');
        Route::get('/profil/foto/{user}', 'fotoUser')->whereNumber('user')->name('profil.foto.user');
    });
});

// Semua menu: hanya setelah profil lengkap (tanda tangan sudah diunggah)
Route::middleware(['auth', 'profil.lengkap'])->group(function () {
    // Pengaturan Akun: data akun hanya ditampilkan, yang bisa diubah tanda tangan & foto profil (tersimpan di SSO)
    Route::prefix('pengaturan-akun')->name('pengaturan-akun')->controller(ProfilController::class)->group(function () {
        Route::get('/', 'pengaturan');
        Route::middleware('throttle:20,1,profil')->group(function () {
            Route::post('/ttd', 'ubahTtd')->name('.ttd');
            Route::post('/foto', 'ubahFoto')->name('.foto');
            Route::delete('/foto', 'hapusFoto')->name('.foto.hapus');
        });
    });

    Route::get('/dashboard', [HalamanController::class, 'dashboard'])->middleware('can:'.HakAkses::DASHBOARD)->name('dashboard');
    // Data diri, moto hidup & saldo koperasi user yang login (dari aplikasi HR lewat SSO): semua user, tanpa permission khusus
    Route::get('/dashboard-karyawan', DashboardKaryawanController::class)->name('dashboard-karyawan');

    // Approval: dokumen Marketing (PO, pengajuan, insentif, perubahan layanan) yang menunggu keputusan Direktur
    Route::middleware('can:'.HakAkses::APPROVAL)->prefix('approval')->name('approval.')->controller(ApprovalController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{approval}', 'show')->whereNumber('approval')->name('show');
        Route::post('/{approval}/keputusan', 'keputusan')->whereNumber('approval')->middleware('throttle:30,1')->name('keputusan');
        Route::get('/{approval}/lampiran/{lampiran}', 'lampiran')->whereNumber(['approval', 'lampiran'])->name('lampiran');
    });

    // Ringkasan Divisi: angka utama Marketing, Finance, HR langsung dari aplikasinya
    Route::get('/ringkasan-divisi', [RingkasanController::class, 'index'])->middleware('can:'.HakAkses::RINGKASAN)->name('ringkasan.index');
});
