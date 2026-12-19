<?php

namespace App\Support;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Menu Ringkasan Divisi: angka utama tiap divisi diambil langsung dari aplikasinya (GET /api/direksi/ringkasan,
 * ditandatangani HMAC seperti App\Support\MarketingApi). Tidak disimpan di database; hasilnya disimpan di cache
 * SIMPAN_MENIT menit per divisi, dan divisi yang perlu diambil ulang diminta bersamaan (paralel). Satu aplikasi yang mati
 * hanya membuat kartu divisinya gagal; divisi lain tetap tampil.
 *
 * Jawaban tiap aplikasi berbentuk sama:
 * - kpi: [{kunci, label, nilai, format: angka|rupiah|persen, banding (nilai bulan lalu atau null), naik_baik, ket}]
 * - tren: {judul, format, data: [{bulan: Y-m, nilai}]} 6 bulan terakhir
 * - rincian: [{judul, baris: [{label, nilai, format, ket}]}]
 * - peringatan: [{teks, tingkat: danger|warning|info}]
 * - periode, dihitung_at, url (dashboard aplikasi asal)
 */
final class RingkasanDivisi
{
    /** Kunci config services => nama divisi, sesuai urutan tampil. */
    public const DIVISI = ['marketing' => 'Marketing', 'finance' => 'Finance', 'hr' => 'HR'];

    public const SIMPAN_MENIT = 5;

    /** Kegagalan disimpan sebentar agar aplikasi yang mati tidak memperlambat setiap pembukaan halaman. */
    private const SIMPAN_GAGAL_DETIK = 60;

    private const PATH = '/api/direksi/ringkasan';

    /**
     * Ringkasan semua divisi sesuai urutan DIVISI.
     *
     * @param  bool  $segarkan  abaikan cache dan ambil ulang dari semua aplikasi
     * @return list<array{kunci: string, nama: string, status: string, data: ?array, pesan: ?string, diambil_at: ?string}>
     */
    public function semua(bool $segarkan = false): array
    {
        $hasil = [];
        $ambil = [];
        foreach (self::DIVISI as $kunci => $nama) {
            $tersimpan = $segarkan ? null : Cache::get(self::kunciCache($kunci));
            if ($tersimpan !== null) {
                $hasil[$kunci] = $tersimpan;
            } elseif (! $this->siap($kunci)) {
                $hasil[$kunci] = $this->hasil($kunci, 'belum_diatur', pesan: "Koneksi ke aplikasi {$nama} belum diatur (".strtoupper($kunci).'_API_URL & '.strtoupper($kunci).'_API_SECRET di .env).');
            } else {
                $ambil[] = $kunci;
            }
        }

        foreach ($this->ambil($ambil) as $kunci => $baru) {
            Cache::put(self::kunciCache($kunci), $baru, $baru['status'] === 'ok' ? now()->addMinutes(self::SIMPAN_MENIT) : now()->addSeconds(self::SIMPAN_GAGAL_DETIK));
            $hasil[$kunci] = $baru;
        }

        return array_map(fn (string $kunci) => $hasil[$kunci], array_keys(self::DIVISI));
    }

    public static function kunciCache(string $kunci): string
    {
        return "ringkasan-divisi:{$kunci}";
    }

    /**
     * @param  list<string>  $daftar
     * @return array<string, array<string, mixed>>
     */
    private function ambil(array $daftar): array
    {
        if ($daftar === []) {
            return [];
        }

        $respons = Http::pool(fn (Pool $pool) => array_map(function (string $kunci) use ($pool) {
            $c = config("services.{$kunci}");
            $waktu = (string) time();

            return $pool->as($kunci)
                ->timeout((int) ($c['timeout'] ?? 10))
                ->connectTimeout((int) ($c['connect_timeout'] ?? 3))
                ->acceptJson()
                ->withHeaders([
                    'X-MSS-Timestamp' => $waktu,
                    'X-MSS-Signature' => hash_hmac('sha256', 'GET|'.self::PATH."|{$waktu}|".hash('sha256', ''), (string) $c['secret']),
                ])
                ->get($c['url'].self::PATH);
        }, $daftar));

        $hasil = [];
        foreach ($daftar as $kunci) {
            $hasil[$kunci] = $this->olah($kunci, $respons[$kunci] ?? null);
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    private function olah(string $kunci, mixed $respons): array
    {
        $nama = self::DIVISI[$kunci];
        if (! $respons instanceof Response) {
            if ($respons instanceof Throwable) {
                Log::warning("Ringkasan Divisi: aplikasi {$nama} tidak bisa dihubungi", ['error' => $respons->getMessage()]);
            }

            return $this->hasil($kunci, 'gagal', pesan: "Aplikasi {$nama} tidak bisa dihubungi. Coba segarkan beberapa saat lagi.");
        }

        if ($respons->ok() && is_array($respons->json('kpi'))) {
            return $this->hasil($kunci, 'ok', data: $respons->json());
        }

        Log::warning("Ringkasan Divisi: aplikasi {$nama} menolak permintaan", ['status' => $respons->status()]);

        return $this->hasil($kunci, 'gagal', pesan: match ($respons->status()) {
            401 => "Aplikasi {$nama} menolak permintaan: secret di .env Direksi dan {$nama} tidak sama. Hubungi IT.",
            404 => "Aplikasi {$nama} belum punya fitur Ringkasan Divisi (perlu update aplikasinya).",
            default => "Aplikasi {$nama} sedang bermasalah (HTTP {$respons->status()}). Coba segarkan beberapa saat lagi.",
        });
    }

    private function siap(string $kunci): bool
    {
        return filled(config("services.{$kunci}.url")) && filled(config("services.{$kunci}.secret"));
    }

    /** @return array{kunci: string, nama: string, status: string, data: ?array, pesan: ?string, diambil_at: ?string} */
    private function hasil(string $kunci, string $status, ?array $data = null, ?string $pesan = null): array
    {
        return [
            'kunci' => $kunci,
            'nama' => self::DIVISI[$kunci],
            'status' => $status,
            'data' => $data,
            'pesan' => $pesan,
            'diambil_at' => now()->toIso8601String(),
        ];
    }
}
