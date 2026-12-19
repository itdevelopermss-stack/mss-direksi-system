<?php

namespace App\Http\Controllers;

use App\Models\ApprovalDirektur;
use App\Models\User;
use App\Support\HakAkses;
use App\Support\JedaSinkron;
use App\Support\MarketingApi;
use App\Support\MarketingApiException;
use App\Support\SinkronApprovalMarketing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Menu Approval: dokumen yang menunggu keputusan Direktur dari aplikasi Marketing (Purchase Order, Pengajuan, Insentif,
 * Perubahan Layanan) dalam satu daftar, beserta riwayat keputusannya. Keputusan dikirim ke Marketing lebih dulu dan baru
 * dicatat di sini setelah diterima, agar kedua aplikasi selalu sama. Tombol approve Direktur di Marketing tetap berlaku.
 */
class ApprovalController extends Controller
{
    private const TAB = ['menunggu', 'riwayat'];

    public function index(Request $request, SinkronApprovalMarketing $sinkron): Response
    {
        $filter = $request->validate([
            'tab' => ['nullable', Rule::in(self::TAB)],
            'jenis' => ['nullable', Rule::in(['semua', ...array_keys(ApprovalDirektur::JENIS)])],
            'branch' => ['nullable', 'string', 'max:100'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $tab = $filter['tab'] ?? 'menunggu';
        $jenis = $filter['jenis'] ?? 'semua';

        // Ambil perubahan terbaru dari Marketing; bila gagal, data yang sudah tersimpan tetap ditampilkan
        $infoSinkron = $this->sinkron($sinkron);

        $dasar = fn (string $tab) => ApprovalDirektur::query()->when(
            $tab === 'menunggu',
            fn (Builder $q) => $q->where('status', ApprovalDirektur::MENUNGGU),
            fn (Builder $q) => $q->whereNotNull('keputusan_terakhir_at'),
        );
        $saring = fn (Builder $q) => $q
            ->when($filter['branch'] ?? null, fn (Builder $q, string $branch) => $q->where('branch', $branch))
            ->when($filter['q'] ?? null, fn (Builder $q, string $cari) => $q->where(fn (Builder $q) => $q
                ->where('nomor', 'like', "%{$cari}%")
                ->orWhere('judul', 'like', "%{$cari}%")
                ->orWhere('pengaju_nama', 'like', "%{$cari}%")));

        $daftar = $dasar($tab)->tap($saring)
            ->when($jenis !== 'semua', fn (Builder $q) => $q->where('jenis', $jenis))
            ->when(
                $tab === 'menunggu',
                fn (Builder $q) => $q->orderBy('menunggu_sejak')->orderBy('id'),
                fn (Builder $q) => $q->orderByDesc('keputusan_terakhir_at')->orderByDesc('id'),
            )
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ApprovalDirektur $a) => $this->ringkas($a));

        $perJenis = $dasar($tab)->tap($saring)->selectRaw('jenis, COUNT(*) as jumlah')->groupBy('jenis')->pluck('jumlah', 'jenis');
        $batasLama = now()->subDays(ApprovalDirektur::BATAS_HARI_MENUNGGU);

        return Inertia::render('Approval/Index', [
            'daftar' => $daftar,
            'filter' => ['tab' => $tab, 'jenis' => $jenis, 'branch' => $filter['branch'] ?? '', 'q' => $filter['q'] ?? ''],
            'jenisPilihan' => collect(ApprovalDirektur::JENIS)->map(fn (string $label, string $kunci) => [
                'value' => $kunci, 'label' => $label, 'jumlah' => (int) ($perJenis[$kunci] ?? 0),
            ])->values(),
            'jumlahTab' => [
                'menunggu' => $dasar('menunggu')->count(),
                'riwayat' => $dasar('riwayat')->count(),
            ],
            'ringkasan' => [
                'menunggu' => $dasar('menunggu')->count(),
                'lama' => $dasar('menunggu')->where('menunggu_sejak', '<', $batasLama)->count(),
                'bulan_ini' => ApprovalDirektur::query()->where('keputusan_terakhir_at', '>=', now('Asia/Jakarta')->startOfMonth()->setTimezone(config('app.timezone')))->count(),
            ],
            'branchPilihan' => ApprovalDirektur::query()->whereNotNull('branch')->distinct()->orderBy('branch')->pluck('branch'),
            'batasHari' => ApprovalDirektur::BATAS_HARI_MENUNGGU,
            'sinkron' => $infoSinkron,
        ]);
    }

    /** @return array{ok: bool, pesan: ?string} */
    private function sinkron(SinkronApprovalMarketing $sinkron): array
    {
        try {
            // Tidak diulang bila sudah berhasil dalam 15 detik terakhir; muat ulang realtime tetap sinkron (lihat JedaSinkron)
            JedaSinkron::jalankan($sinkron);

            return ['ok' => true, 'pesan' => null];
        } catch (MarketingApiException $e) {
            Log::warning('Sinkron approval Marketing gagal', ['error' => $e->getMessage()]);

            return ['ok' => false, 'pesan' => $e->getMessage()];
        }
    }

    public function show(Request $request, ApprovalDirektur $approval): Response
    {
        $a = $approval;

        return Inertia::render('Approval/Show', [
            'dokumen' => [
                ...$this->ringkas($a),
                'putaran' => $a->putaran,
                'pengaju_jabatan' => $a->pengaju_jabatan,
                'status_dokumen' => $a->status_dokumen,
                'tahap_sekarang' => $a->tahap_sekarang,
                'alasan_ditolak' => $a->alasan_ditolak,
                'ringkasan' => $a->ringkasan ?? [],
                'timeline' => $a->timeline ?? [],
                'keputusan_direktur' => $a->keputusan_direktur ?? [],
                'lampiran' => collect($a->lampiran ?? [])->map(fn (array $l) => [
                    ...$l,
                    'gambar' => str_starts_with((string) ($l['mime'] ?? ''), 'image/'),
                    'url' => route('approval.lampiran', [$a, $l['id']]),
                ])->all(),
                'url' => $a->url,
                'disinkron_at' => $a->disinkron_at?->toIso8601String(),
            ],
            'bisaProses' => $a->menunggu() && $request->user()->punyaIzinEksplisit(HakAkses::APPROVAL_PROSES),
            'butuhIzin' => $a->menunggu() && ! $request->user()->punyaIzinEksplisit(HakAkses::APPROVAL_PROSES),
        ]);
    }

    /** Setujui / tolak. Keputusan dikirim ke Marketing; bila ditolak atau tidak bisa dihubungi, tidak ada yang tercatat. */
    public function keputusan(Request $request, ApprovalDirektur $approval): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->punyaIzinEksplisit(HakAkses::APPROVAL_PROSES), 403, 'Keputusan tahap Direktur hanya oleh pejabat yang berwenang.');

        $a = $approval;
        if (! $a->menunggu()) {
            return back()->with('gagal', "{$a->nomor} tidak sedang menunggu keputusan Direktur.");
        }

        $data = $request->validate([
            'keputusan' => ['required', Rule::in([ApprovalDirektur::DISETUJUI, ApprovalDirektur::DITOLAK])],
            'catatan' => ['nullable', 'string', 'max:1000', Rule::requiredIf($request->input('keputusan') === ApprovalDirektur::DITOLAK)],
        ], ['catatan.required' => 'Alasan penolakan wajib diisi agar pengaju tahu apa yang perlu direvisi.']);

        try {
            $hasil = app(MarketingApi::class)->putuskan($a->jenis, $a->ref_id, [
                'putaran' => $a->putaran,
                'keputusan' => $data['keputusan'],
                'catatan' => $data['catatan'] ?? null,
                'nama' => $user->name,
                'jabatan' => $user->position ?: 'Direktur',
            ]);
        } catch (MarketingApiException $e) {
            return back()->with('gagal', $e->getMessage().' Keputusan belum tersimpan.');
        }

        if ($hasil['data']) {
            $a = ApprovalDirektur::isiDariMarketing($a->jenis, $hasil['data'], dariSinkron: false);
        }
        if (! $hasil['ok']) {
            return $hasil['konflik']
                ? back()->with('gagal', "{$a->nomor} sudah berubah di aplikasi Marketing, data sudah diperbarui. {$hasil['pesan']}")
                : back()->withErrors(['catatan' => $hasil['galat']['catatan'] ?? $hasil['pesan']]);
        }

        $a->forceFill(['diputuskan_oleh' => $user->id])->save();

        return back()->with('sukses', $data['keputusan'] === ApprovalDirektur::DISETUJUI
            ? "{$a->nomor} disetujui. {$a->status_dokumen}."
            : "{$a->nomor} ditolak dan dikembalikan ke pengaju untuk direvisi.");
    }

    /** Lampiran dibuka langsung dari Marketing (tidak disalin ke aplikasi ini). */
    public function lampiran(ApprovalDirektur $approval, int $lampiran): HttpResponse
    {
        $info = collect($approval->lampiran ?? [])->firstWhere('id', $lampiran);
        abort_unless($info !== null, 404);

        try {
            $respon = app(MarketingApi::class)->lampiran($approval->jenis, $approval->ref_id, $lampiran);
        } catch (MarketingApiException $e) {
            abort(502, $e->getMessage());
        }
        abort_unless($respon->ok(), $respon->status() === 404 ? 404 : 502, 'Lampiran tidak bisa diambil dari aplikasi Marketing.');

        $mime = (string) ($info['mime'] ?? 'application/octet-stream');
        $tampil = str_starts_with($mime, 'image/') || $mime === 'application/pdf';
        $nama = str_replace(['"', "\r", "\n"], '', (string) ($info['nama'] ?? 'lampiran'));

        return response($respon->body(), 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => ($tampil ? 'inline' : 'attachment').'; filename="'.$nama.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    private function ringkas(ApprovalDirektur $a): array
    {
        [$label, $warna] = ApprovalDirektur::STATUS[$a->status] ?? [$a->status, 'secondary'];

        return [
            'id' => $a->id,
            'jenis' => $a->jenis,
            'jenis_label' => $a->jenis_label,
            'nomor' => $a->nomor,
            'judul' => $a->judul,
            'subjudul' => $a->subjudul,
            'nilai' => $a->nilai,
            'nilai_label' => $a->nilai_label,
            'pengaju' => $a->pengaju_nama,
            'branch' => $a->branch,
            'tahapan' => $a->tahapan(),
            'status' => $a->status,
            'status_label' => $label,
            'status_warna' => $warna,
            'menunggu_sejak' => $a->menunggu_sejak?->toIso8601String(),
            'lama' => $a->menunggu() && $a->menunggu_sejak?->lt(now()->subDays(ApprovalDirektur::BATAS_HARI_MENUNGGU)),
            'keputusan_terakhir' => $a->keputusan_terakhir,
            'keputusan_terakhir_nama' => $a->keputusan_terakhir_nama,
            'keputusan_terakhir_at' => $a->keputusan_terakhir_at?->toIso8601String(),
            'diajukan_at' => $a->diajukan_at?->toIso8601String(),
        ];
    }
}
