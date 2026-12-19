<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Klien API aplikasi MSS Marketing (/api/direksi/...): dokumen yang punya tahap Direktur dan keputusan Direktur. Setiap
 * permintaan ditandatangani: X-MSS-Signature = HMAC-SHA256("{METHOD}|{/path?query}|{timestamp}|{sha256(body)}",
 * MARKETING_API_SECRET), sama dengan middleware TandaTanganDireksi di Marketing. Gagal terhubung / belum diatur →
 * MarketingApiException.
 */
class MarketingApi
{
    /** Jenis dokumen yang punya tahap Direktur di Marketing. */
    public const JENIS = ['po', 'pengajuan', 'insentif', 'perubahan'];

    /**
     * Dokumen satu jenis yang berubah sesudah kursor $sejak / $sejakId, satu halaman. Tanpa kursor: dari awal.
     *
     * @return array{data: list<array<string, mixed>>, ada_lagi: bool}
     */
    public function daftarApproval(string $jenis, ?CarbonInterface $sejak = null, int $sejakId = 0): array
    {
        $query = $sejak ? '?'.http_build_query(['sejak' => $sejak->toIso8601String(), 'sejak_id' => $sejakId], '', '&', PHP_QUERY_RFC3986) : '';
        $respon = $this->kirim('GET', "/api/direksi/approval/{$jenis}{$query}");
        if (! $respon->ok()) {
            throw new MarketingApiException("Aplikasi Marketing menolak permintaan (HTTP {$respon->status()}).");
        }

        return ['data' => (array) $respon->json('data', []), 'ada_lagi' => (bool) $respon->json('ada_lagi', false)];
    }

    /**
     * Kirim keputusan Direktur. Hasil: ok (tersimpan), konflik (dokumen sudah berubah di Marketing), atau galat
     * validasi; data = data dokumen terbaru dari Marketing bila ada.
     *
     * @param  array{putaran: int, keputusan: string, catatan: ?string, nama: string, jabatan: ?string}  $keputusan
     * @return array{ok: bool, konflik: bool, pesan: string, galat: array<string, string>, data: ?array<string, mixed>}
     */
    public function putuskan(string $jenis, int $id, array $keputusan): array
    {
        $respon = $this->kirim('POST', "/api/direksi/approval/{$jenis}/{$id}/keputusan", $keputusan);
        if ($respon->ok() || in_array($respon->status(), [409, 422], true)) {
            return [
                'ok' => $respon->ok(),
                'konflik' => $respon->status() === 409,
                'pesan' => (string) ($respon->json('message') ?? ''),
                'galat' => collect($respon->json('errors', []))->map(fn ($pesan) => (string) collect($pesan)->first())->all(),
                'data' => $respon->json('data'),
            ];
        }

        throw new MarketingApiException("Aplikasi Marketing menolak permintaan (HTTP {$respon->status()}).");
    }

    /** File lampiran dokumen (dokumen pelanggan PO / lampiran pengajuan). */
    public function lampiran(string $jenis, int $id, int $lampiran): Response
    {
        return $this->kirim('GET', "/api/direksi/approval/{$jenis}/{$id}/lampiran/{$lampiran}");
    }

    public static function siap(): bool
    {
        return config('services.marketing.url') !== '' && filled(config('services.marketing.secret'));
    }

    /** @param  array<string, mixed>  $data */
    private function kirim(string $metode, string $path, array $data = []): Response
    {
        if (! static::siap()) {
            throw new MarketingApiException('Koneksi ke aplikasi Marketing belum diatur (MARKETING_API_URL & MARKETING_API_SECRET di .env).');
        }

        $isi = $metode === 'GET' ? '' : (string) json_encode($data);
        $waktu = (string) time();
        $tanda = hash_hmac('sha256', "{$metode}|{$path}|{$waktu}|".hash('sha256', $isi), (string) config('services.marketing.secret'));

        try {
            return $this->http()
                ->withHeaders(['X-MSS-Timestamp' => $waktu, 'X-MSS-Signature' => $tanda])
                ->withBody($isi, 'application/json')
                ->send($metode, config('services.marketing.url').$path);
        } catch (ConnectionException $e) {
            throw new MarketingApiException('Aplikasi Marketing tidak bisa dihubungi. Coba lagi beberapa saat lagi.', previous: $e);
        }
    }

    private function http(): PendingRequest
    {
        return Http::timeout((int) config('services.marketing.timeout', 10))
            ->connectTimeout((int) config('services.marketing.connect_timeout', 3))
            ->acceptJson();
    }
}
