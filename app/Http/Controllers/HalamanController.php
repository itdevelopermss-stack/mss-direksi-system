<?php

namespace App\Http\Controllers;

use App\Models\ApprovalDirektur;
use App\Support\HakAkses;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Halaman menu Direksi. Dashboard: ringkasan Approval (dokumen yang menunggu keputusan Direktur); ringkasan divisi menyusul.
 */
class HalamanController extends Controller
{
    public function dashboard(Request $request): Response
    {
        $approval = $request->user()->punyaIzin(HakAkses::APPROVAL) ? [
            'menunggu' => ApprovalDirektur::query()->where('status', ApprovalDirektur::MENUNGGU)->count(),
            'lama' => ApprovalDirektur::query()->where('status', ApprovalDirektur::MENUNGGU)
                ->where('menunggu_sejak', '<', now()->subDays(ApprovalDirektur::BATAS_HARI_MENUNGGU))->count(),
        ] : null;

        return Inertia::render('Dashboard', ['approval' => $approval]);
    }
}
