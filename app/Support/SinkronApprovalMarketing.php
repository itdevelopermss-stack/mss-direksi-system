<?php

namespace App\Support;

use App\Models\ApprovalDirektur;
use Illuminate\Support\Carbon;

/**
 * Ambil dokumen yang punya tahap Direktur dari aplikasi Marketing (PO, pengajuan, insentif, perubahan layanan) dan
 * simpan salinannya. Sinkron bertahap per jenis: hanya dokumen yang berubah sejak sinkron terakhir (kursor updated_at
 * + id), per halaman. Dijalankan saat menu Approval dibuka, saat sinyal realtime marketing.data datang, dan terjadwal
 * tiap 5 menit (perintah approval:sinkron-marketing).
 */
class SinkronApprovalMarketing
{
    /** Batas halaman per jenis per sinkron, agar satu sinkron tidak berjalan terlalu lama. */
    private const MAKS_HALAMAN = 50;

    /** Sinkron diulang mundur sedikit dari kursor, untuk perubahan yang tersimpan di detik yang sama / terlambat. */
    private const TUMPANG_DETIK = 60;

    public function __construct(private MarketingApi $api) {}

    /**
     * @return int jumlah dokumen yang diterima dari Marketing
     *
     * @throws MarketingApiException
     */
    public function jalankan(): int
    {
        $jumlah = 0;
        foreach (MarketingApi::JENIS as $jenis) {
            $sejak = ApprovalDirektur::kursor($jenis)['sejak']?->copy()->subSeconds(self::TUMPANG_DETIK);
            $sejakId = 0;

            for ($halaman = 0; $halaman < self::MAKS_HALAMAN; $halaman++) {
                $hasil = $this->api->daftarApproval($jenis, $sejak, $sejakId);
                foreach ($hasil['data'] as $data) {
                    ApprovalDirektur::isiDariMarketing($jenis, $data);
                }
                $jumlah += count($hasil['data']);

                $terakhir = end($hasil['data']);
                if (! $hasil['ada_lagi'] || ! $terakhir || empty($terakhir['diperbarui_at'])) {
                    break;
                }
                $sejak = Carbon::parse($terakhir['diperbarui_at']);
                $sejakId = (int) $terakhir['id'];
            }
        }

        return $jumlah;
    }
}
