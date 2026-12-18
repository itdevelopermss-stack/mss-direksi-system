<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Dokumen dari aplikasi Marketing yang punya tahap Direktur (menu Approval): Purchase Order, Pengajuan, Insentif, dan
 * Perubahan Layanan. Salinan data Marketing; diisi lewat isiDariMarketing(). Direktur hanya bisa memutuskan saat status
 * menunggu. Keputusan yang diambil lewat tombol di Marketing juga ikut tersalin (keputusan_direktur).
 */
#[Fillable([
    'jenis', 'ref_id', 'nomor', 'jenis_label', 'judul', 'subjudul', 'nilai', 'nilai_label', 'putaran', 'status',
    'status_dokumen', 'tahap_sekarang', 'branch', 'pengaju_nama', 'pengaju_jabatan', 'alasan_ditolak',
    'ringkasan', 'lampiran', 'timeline', 'keputusan_direktur', 'keputusan_terakhir', 'keputusan_terakhir_nama',
    'keputusan_terakhir_at', 'menunggu_sejak', 'diajukan_at', 'url', 'disinkron_at', 'diperbarui_asal_at',
])]
class ApprovalDirektur extends Model
{
    protected $table = 'approval_direktur';

    public const PROSES = 'proses';

    public const MENUNGGU = 'menunggu';

    public const DISETUJUI = 'disetujui';

    public const DITOLAK = 'ditolak';

    public const BERHENTI = 'berhenti';

    /** @var array<string, array{string, string}> status => [label, warna badge] */
    public const STATUS = [
        self::PROSES => ['Belum sampai Direktur', 'info'],
        self::MENUNGGU => ['Menunggu Keputusan', 'warning'],
        self::DISETUJUI => ['Disetujui', 'success'],
        self::DITOLAK => ['Ditolak', 'danger'],
        self::BERHENTI => ['Berhenti sebelum Direktur', 'secondary'],
    ];

    /** @var array<string, string> jenis => label tab */
    public const JENIS = [
        'po' => 'Purchase Order',
        'pengajuan' => 'Pengajuan',
        'insentif' => 'Insentif',
        'perubahan' => 'Perubahan Layanan',
    ];

    /** Menunggu lebih lama dari ini (hari) ditandai di daftar. */
    public const BATAS_HARI_MENUNGGU = 2;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'nilai' => 'integer',
            'putaran' => 'integer',
            'ringkasan' => 'array',
            'lampiran' => 'array',
            'timeline' => 'array',
            'keputusan_direktur' => 'array',
            'keputusan_terakhir_at' => 'datetime',
            'menunggu_sejak' => 'datetime',
            'diajukan_at' => 'datetime',
            'disinkron_at' => 'datetime',
            'diperbarui_asal_at' => 'datetime',
        ];
    }

    public function pemutus(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diputuskan_oleh');
    }

    public function menunggu(): bool
    {
        return $this->status === self::MENUNGGU;
    }

    /**
     * Status tiap tahap approval untuk timeline ringkas di daftar (tanpa titik "Diajukan").
     *
     * @return list<array{judul: string, status: string}>
     */
    public function tahapan(): array
    {
        return collect($this->timeline ?? [])
            ->reject(fn (array $t) => ($t['kunci'] ?? null) === 'diajukan')
            ->map(fn (array $t) => ['judul' => (string) ($t['judul'] ?? ''), 'status' => (string) ($t['status'] ?? 'belum')])
            ->values()->all();
    }

    /**
     * Kursor sinkron bertahap per jenis: data Marketing terakhir yang sudah diterima (urut updated_at lalu id).
     *
     * @return array{sejak: ?Carbon, sejak_id: int}
     */
    public static function kursor(string $jenis): array
    {
        $terakhir = self::query()->where('jenis', $jenis)->whereNotNull('diperbarui_asal_at')
            ->orderByDesc('diperbarui_asal_at')->orderByDesc('ref_id')->first(['ref_id', 'diperbarui_asal_at']);

        return ['sejak' => $terakhir?->diperbarui_asal_at, 'sejak_id' => (int) $terakhir?->ref_id];
    }

    /**
     * Simpan (atau perbarui) salinan dari data API Marketing. Pengajuan ulang setelah revisi (putaran baru) melepas
     * catatan pemutus dari aplikasi ini. $dariSinkron = false untuk data dari respons keputusan: kursor sinkron tidak
     * dimajukan agar perubahan dokumen lain di antaranya tidak terlewat.
     *
     * @param  array<string, mixed>  $data
     */
    public static function isiDariMarketing(string $jenis, array $data, bool $dariSinkron = true): self
    {
        $baris = self::firstOrNew(['jenis' => $jenis, 'ref_id' => (int) $data['id']]);
        $waktu = fn (?string $nilai) => $nilai ? Carbon::parse($nilai)->setTimezone(config('app.timezone')) : null;

        if ($baris->exists && (int) $data['putaran'] > $baris->putaran) {
            $baris->diputuskan_oleh = null;
        }

        $keputusan = array_values((array) ($data['keputusan_direktur'] ?? []));
        $terakhir = $keputusan[0] ?? null;
        $status = $data['status_direktur'] ?? null;

        $baris->fill([
            'nomor' => (string) $data['nomor'],
            'jenis_label' => (string) $data['jenis_label'],
            'judul' => (string) ($data['judul'] ?: '-'),
            'subjudul' => $data['subjudul'] ?? null,
            'nilai' => (int) ($data['nilai'] ?? 0),
            'nilai_label' => $data['nilai_label'] ?? null,
            'putaran' => (int) $data['putaran'],
            'status' => array_key_exists((string) $status, self::STATUS) ? $status : self::PROSES,
            'status_dokumen' => $data['status_dokumen'] ?? null,
            'tahap_sekarang' => $data['tahap_sekarang']['label'] ?? null,
            'branch' => $data['branch'] ?? null,
            'pengaju_nama' => $data['pengaju']['nama'] ?? null,
            'pengaju_jabatan' => $data['pengaju']['jabatan'] ?? null,
            'alasan_ditolak' => $data['alasan_ditolak'] ?? null,
            'ringkasan' => $data['ringkasan'] ?? [],
            'lampiran' => $data['lampiran'] ?? [],
            'timeline' => $data['timeline'] ?? [],
            'keputusan_direktur' => $keputusan,
            'keputusan_terakhir' => $terakhir['keputusan'] ?? null,
            'keputusan_terakhir_nama' => $terakhir['nama'] ?? null,
            'keputusan_terakhir_at' => $waktu($terakhir['waktu'] ?? null),
            'menunggu_sejak' => $waktu($data['menunggu_sejak'] ?? null),
            'diajukan_at' => $waktu($data['diajukan_at'] ?? null),
            'url' => $data['url'] ?? null,
            'disinkron_at' => now(),
        ]);
        if ($dariSinkron || ! $baris->exists) {
            $baris->diperbarui_asal_at = $waktu($data['diperbarui_at'] ?? null);
        }
        $baris->save();

        return $baris;
    }
}
