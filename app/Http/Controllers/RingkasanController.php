<?php

namespace App\Http\Controllers;

use App\Support\RingkasanDivisi;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Ringkasan Divisi: angka utama Marketing, Finance, dan HR. Halaman tampil lebih dulu, angkanya dimuat menyusul
 * (deferred prop) karena diambil dari aplikasi lain. Tombol Segarkan (?segarkan=1) mengabaikan cache, dibatasi agar
 * tidak membebani aplikasi divisi.
 */
class RingkasanController extends Controller
{
    /** Segarkan paling banyak sekian kali per menit per user; lebihnya memakai cache. */
    private const BATAS_SEGARKAN = 3;

    public function index(Request $request, RingkasanDivisi $ringkasan): Response
    {
        return Inertia::render('Ringkasan/Index', [
            'divisi' => Inertia::defer(fn () => $ringkasan->semua($this->bolehSegarkan($request))),
            'simpanMenit' => RingkasanDivisi::SIMPAN_MENIT,
        ]);
    }

    private function bolehSegarkan(Request $request): bool
    {
        return $request->boolean('segarkan')
            && RateLimiter::attempt('segarkan-ringkasan:'.$request->user()->id, self::BATAS_SEGARKAN, fn () => true, 60);
    }
}
