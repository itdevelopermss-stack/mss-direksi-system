<?php

namespace App\Support;

use App\Models\ApprovalDirektur;
use App\Models\User;

/**
 * Titik merah di sidebar: jumlah item yang menunggu tindakan user ini, per menu (href). Approval: dokumen yang
 * menunggu keputusan Direktur (hanya untuk user yang berhak memutuskan).
 */
final class Notifikasi
{
    /** @return array<string, int> href menu => jumlah item (hanya yang > 0) */
    public static function untuk(User $user): array
    {
        return array_filter([
            '/approval' => $user->punyaIzinEksplisit(HakAkses::APPROVAL_PROSES)
                ? ApprovalDirektur::query()->where('status', ApprovalDirektur::MENUNGGU)->count() : 0,
        ]);
    }
}
