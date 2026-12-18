<?php

namespace Tests\Feature;

use App\Models\ApprovalDirektur;
use App\Models\User;
use App\Support\SinkronApprovalMarketing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApprovalTest extends TestCase
{
    use RefreshDatabase;

    private const MARKETING = 'http://marketing.test';

    private const SECRET = 'rahasia-direksi-marketing';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.marketing' => ['url' => self::MARKETING, 'secret' => self::SECRET, 'timeout' => 5]]);
    }

    private function direktur(array $izin = ['dashboard.view', 'approval.view', 'approval.proses']): User
    {
        return User::factory()->denganIzin($izin)->create(['name' => 'Hendra', 'position' => 'Direktur']);
    }

    /** Data dokumen seperti respons API /api/direksi/approval/{jenis} di Marketing. */
    private function dokumen(array $ubah = []): array
    {
        return array_replace([
            'id' => 7,
            'jenis' => 'po',
            'jenis_label' => 'Purchase Order',
            'nomor' => '007/PO.MSS/XII/2026',
            'judul' => 'PT Maju Jaya',
            'subjudul' => '50 Mbps · Local Link',
            'nilai' => 2500000,
            'nilai_label' => 'Biaya bulanan',
            'pengaju' => ['nama' => 'Andi', 'jabatan' => 'Account Manager'],
            'ringkasan' => [['label' => 'Kapasitas', 'nilai' => '50 Mbps']],
            'lampiran' => [['id' => 3, 'nama' => 'npwp.pdf', 'label' => 'NPWP', 'mime' => 'application/pdf', 'ukuran' => 2048]],
            'putaran' => 1,
            'status_direktur' => 'menunggu',
            'status_dokumen' => 'Menunggu Approval',
            'tahap_sekarang' => ['kunci' => 'direktur', 'label' => 'Direktur'],
            'branch' => 'Karawang',
            'alasan_ditolak' => null,
            'timeline' => [['kunci' => 'diajukan', 'judul' => 'Diajukan', 'status' => 'selesai'], ['kunci' => 'direktur', 'judul' => 'Direktur', 'status' => 'menunggu']],
            'keputusan_direktur' => [],
            'menunggu_sejak' => now()->subDays(3)->toIso8601String(),
            'diajukan_at' => now()->subDays(4)->toIso8601String(),
            'url' => 'http://localhost:8005/purchase-order/7',
            'diperbarui_at' => now()->subMinute()->toIso8601String(),
        ], $ubah);
    }

    /** Marketing palsu: daftar per jenis + respons keputusan. */
    private function fakeMarketing(array $perJenis = [], array $keputusan = [200, null]): void
    {
        Http::fake(function (Request $request) use ($perJenis, $keputusan) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (preg_match('#^/api/direksi/approval/([a-z]+)$#', $path, $m)) {
                return Http::response(['data' => $perJenis[$m[1]] ?? [], 'ada_lagi' => false]);
            }
            if (str_ends_with($path, '/keputusan')) {
                return Http::response($keputusan[1], $keputusan[0]);
            }
            if (str_contains($path, '/lampiran/')) {
                return Http::response('%PDF-isi', 200, ['Content-Type' => 'application/pdf']);
            }

            return Http::response([], 404);
        });
    }

    public function test_sinkron_mengambil_keempat_jenis_dan_menandatangani_permintaan(): void
    {
        $this->fakeMarketing([
            'po' => [$this->dokumen()],
            'pengajuan' => [$this->dokumen(['id' => 4, 'jenis' => 'pengajuan', 'nomor' => 'PGJ-4', 'status_direktur' => 'proses'])],
            'insentif' => [],
            'perubahan' => [$this->dokumen(['id' => 9, 'jenis' => 'perubahan', 'nomor' => 'UPG-9'])],
        ]);

        $this->assertSame(3, app(SinkronApprovalMarketing::class)->jalankan());

        $this->assertSame(['menunggu', 'proses', 'menunggu'], [
            ApprovalDirektur::where('jenis', 'po')->value('status'),
            ApprovalDirektur::where('jenis', 'pengajuan')->value('status'),
            ApprovalDirektur::where('jenis', 'perubahan')->value('status'),
        ]);
        Http::assertSent(function (Request $r) {
            $path = parse_url($r->url(), PHP_URL_PATH);
            $tanda = hash_hmac('sha256', "GET|{$path}|{$r->header('X-MSS-Timestamp')[0]}|".hash('sha256', ''), self::SECRET);

            return $path === '/api/direksi/approval/po' && $r->header('X-MSS-Signature')[0] === $tanda;
        });
    }

    public function test_daftar_menunggu_terlama_di_atas_dan_riwayat_berisi_keputusan_direktur(): void
    {
        $this->fakeMarketing([
            'po' => [
                $this->dokumen(['id' => 1, 'nomor' => 'PO-BARU', 'menunggu_sejak' => now()->subHour()->toIso8601String()]),
                $this->dokumen(['id' => 2, 'nomor' => 'PO-LAMA', 'menunggu_sejak' => now()->subDays(5)->toIso8601String()]),
                $this->dokumen(['id' => 3, 'nomor' => 'PO-SELESAI', 'status_direktur' => 'disetujui', 'menunggu_sejak' => null,
                    'keputusan_direktur' => [['putaran' => 1, 'keputusan' => 'disetujui', 'nama' => 'Fajar', 'jabatan' => 'Direktur', 'catatan' => null, 'waktu' => now()->subDay()->toIso8601String()]]]),
            ],
        ]);
        $user = $this->direktur();

        $this->actingAs($user)->get('/approval')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Approval/Index')
            ->where('sinkron.ok', true)
            ->has('daftar.data', 2)
            ->where('daftar.data.0.nomor', 'PO-LAMA')
            ->where('daftar.data.0.lama', true)
            ->where('daftar.data.1.lama', false)
            ->where('ringkasan', ['menunggu' => 2, 'lama' => 1, 'bulan_ini' => 1])
            ->where('jumlahTab', ['menunggu' => 2, 'riwayat' => 1]));

        $this->actingAs($user)->get('/approval?tab=riwayat')->assertInertia(fn (Assert $page) => $page
            ->has('daftar.data', 1)
            ->where('daftar.data.0.nomor', 'PO-SELESAI')
            ->where('daftar.data.0.keputusan_terakhir_nama', 'Fajar'));

        // Titik merah sidebar hanya untuk yang berhak memutuskan
        $this->actingAs($user)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
            ->where('notifikasi./approval', 2)
            ->where('approval', ['menunggu' => 2, 'lama' => 1]));
    }

    public function test_marketing_tidak_bisa_dihubungi_daftar_tersimpan_tetap_tampil(): void
    {
        ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        Http::fake(fn () => Http::response([], 500));

        $this->actingAs($this->direktur())->get('/approval')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('sinkron.ok', false)
            ->has('daftar.data', 1));
    }

    public function test_direktur_menyetujui_keputusan_dikirim_ke_marketing_lalu_salinan_diperbarui(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        $sesudah = $this->dokumen(['status_direktur' => 'disetujui', 'status_dokumen' => 'Menunggu OTC', 'tahap_sekarang' => null, 'menunggu_sejak' => null,
            'keputusan_direktur' => [['putaran' => 1, 'keputusan' => 'disetujui', 'nama' => 'Hendra', 'jabatan' => 'Direktur', 'catatan' => 'Lanjut', 'waktu' => now()->toIso8601String()]]]);
        $this->fakeMarketing(keputusan: [200, ['message' => 'Keputusan Direktur tersimpan.', 'data' => $sesudah]]);
        $user = $this->direktur();

        $this->actingAs($user)->post("/approval/{$a->id}/keputusan", ['keputusan' => 'disetujui', 'catatan' => 'Lanjut'])
            ->assertSessionHas('sukses', '007/PO.MSS/XII/2026 disetujui. Menunggu OTC.');

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/direksi/approval/po/7/keputusan')
            && $r['putaran'] === 1 && $r['keputusan'] === 'disetujui' && $r['nama'] === 'Hendra' && $r['jabatan'] === 'Direktur' && $r['catatan'] === 'Lanjut');
        $a->refresh();
        $this->assertSame(['disetujui', $user->id, 'disetujui'], [$a->status, $a->diputuskan_oleh, $a->keputusan_terakhir]);
    }

    public function test_menolak_wajib_alasan(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        $this->fakeMarketing();

        $this->actingAs($this->direktur())->post("/approval/{$a->id}/keputusan", ['keputusan' => 'ditolak'])->assertSessionHasErrors('catatan');
        Http::assertNothingSent();
    }

    public function test_konflik_karena_sudah_diputuskan_di_marketing_data_diperbarui_tanpa_mencatat_pemutus(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        $this->fakeMarketing(keputusan: [409, ['message' => 'PO 007 tidak sedang menunggu keputusan Direktur.', 'data' => $this->dokumen(['status_direktur' => 'disetujui', 'menunggu_sejak' => null])]]);

        $this->actingAs($this->direktur())->post("/approval/{$a->id}/keputusan", ['keputusan' => 'ditolak', 'catatan' => 'x'])->assertSessionHas('gagal');

        $a->refresh();
        $this->assertSame(['disetujui', null], [$a->status, $a->diputuskan_oleh]);
    }

    public function test_tanpa_izin_proses_eksplisit_tidak_bisa_memutuskan_termasuk_super_admin(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        $this->fakeMarketing();

        $lihat = $this->direktur(['approval.view']);
        $this->actingAs($lihat)->get("/approval/{$a->id}")->assertInertia(fn (Assert $page) => $page->where('bisaProses', false)->where('butuhIzin', true));
        $this->actingAs($lihat)->post("/approval/{$a->id}/keputusan", ['keputusan' => 'disetujui'])->assertForbidden();
        $this->actingAs(User::factory()->superAdmin()->create())->post("/approval/{$a->id}/keputusan", ['keputusan' => 'disetujui'])->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_detail_dan_lampiran_dibuka_lewat_marketing(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen());
        $this->fakeMarketing();
        $user = $this->direktur();

        $this->actingAs($user)->get("/approval/{$a->id}")->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Approval/Show')
            ->where('bisaProses', true)
            ->where('dokumen.lampiran.0.url', route('approval.lampiran', [$a, 3])));

        $this->actingAs($user)->get("/approval/{$a->id}/lampiran/3")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($user)->get("/approval/{$a->id}/lampiran/99")->assertNotFound();
    }

    public function test_revisi_putaran_baru_melepas_pemutus_dari_aplikasi_ini(): void
    {
        $a = ApprovalDirektur::isiDariMarketing('po', $this->dokumen(['status_direktur' => 'ditolak']));
        $a->forceFill(['diputuskan_oleh' => $this->direktur()->id])->save();

        ApprovalDirektur::isiDariMarketing('po', $this->dokumen(['putaran' => 2, 'status_direktur' => 'proses']));

        $this->assertNull($a->refresh()->diputuskan_oleh);
        $this->assertSame(2, $a->putaran);
    }
}
