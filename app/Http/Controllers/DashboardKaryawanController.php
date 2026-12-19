<?php

namespace App\Http\Controllers;

use App\Support\DashboardKaryawanSso;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Dashboard Karyawan: ucapan selamat datang, moto hidup, saldo koperasi, dan data diri user yang login dari Data
 * Karyawan aplikasi HR (lewat PT MSS SSO). Terbuka untuk semua user tanpa permission khusus: hanya data miliknya sendiri.
 */
class DashboardKaryawanController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('DashboardKaryawan', ['dashboard' => DashboardKaryawanSso::ambil($request->user())]);
    }
}
