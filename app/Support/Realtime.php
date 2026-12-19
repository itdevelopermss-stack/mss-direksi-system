<?php

namespace App\Support;

use App\Events\DataBerubah;
use App\Models\User;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Realtime lewat Laravel Reverb (server Reverb berjalan di aplikasi SSO dan dipakai bersama semua aplikasi MSS).
 *
 * Tabel yang berubah selama permintaan POST/PUT/PATCH/DELETE (termasuk API dari aplikasi lain) atau perintah artisan
 * (mis. sinkron terjadwal) maupun job antrean dicatat, lalu setelah respons selesai dikirim satu sinyal DataBerubah ke saluran
 * "{aplikasi}.data". Halaman yang sedang terbuka menerimanya lalu memuat ulang datanya (Components/Realtime.jsx).
 * Permintaan GET tidak mengirim sinyal agar muat ulang halaman tidak saling memicu. Reverb yang mati tidak
 * menggagalkan penyimpanan data.
 */
final class Realtime
{
    /** Tabel teknis (dan salinan akun dari SSO) yang perubahannya tidak perlu disiarkan. */
    private const ABAIKAN = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'password_reset_tokens', 'users'];

    /** @var array<string, true> */
    private array $tabel = [];

    private bool $siarkanSetelahSelesai = false;

    private ?string $socket = null;

    public static function aplikasi(): string
    {
        return (string) config('realtime.aplikasi');
    }

    /** Dipanggil sekali dari AppServiceProvider. */
    public static function pasang(Application $app): void
    {
        $app->singleton(self::class);

        // Sinyal realtime tidak boleh membuat simpan data lambat: batasi waktu tunggu ke server Reverb
        config(['broadcasting.connections.reverb.client_options' => ['timeout' => 3, 'connect_timeout' => 2]]);

        DB::listen(fn (QueryExecuted $query) => $app->make(self::class)->catat($query->sql));

        Event::listen(function (RequestHandled $event) use ($app): void {
            $realtime = $app->make(self::class);
            $realtime->siarkanSetelahSelesai = ! in_array($event->request->method(), ['GET', 'HEAD', 'OPTIONS'], true)
                && ! $event->request->is('broadcasting/*', 'realtime/*');
            $realtime->socket = $event->request->header('X-Socket-ID');
        });
        $app->terminating(fn () => $app->make(self::class)->siarkanBilaPerlu());

        Event::listen(fn (CommandFinished $event) => $app->make(self::class)->siarkan());

        // Worker antrean berjalan lama: siarkan setelah tiap job, bukan saat worker berhenti
        Event::listen(fn (JobProcessed $event) => $app->make(self::class)->siarkan());
        Event::listen(fn (JobFailed $event) => $app->make(self::class)->siarkan());
    }

    /** Catat tabel yang diubah oleh satu query (INSERT / UPDATE / DELETE / REPLACE). */
    public function catat(string $sql): void
    {
        if (! preg_match('/^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+from)\s+[`"\[]?(\w+)/i', $sql, $cocok)) {
            return;
        }

        $tabel = strtolower($cocok[1]);
        // __temp__*: tabel sementara saat SQLite membangun ulang tabel (migrasi)
        if (! in_array($tabel, self::ABAIKAN, true) && ! str_starts_with($tabel, '__temp__')) {
            $this->tabel[$tabel] = true;
        }
    }

    public function siarkanBilaPerlu(): void
    {
        if ($this->siarkanSetelahSelesai) {
            $this->siarkan();
        }

        $this->reset();
    }

    public function siarkan(): void
    {
        $tabel = array_keys($this->tabel);
        $socket = $this->socket;
        $this->reset();

        if ($tabel === []) {
            return;
        }

        try {
            $event = new DataBerubah(self::aplikasi(), $tabel);
            $event->socket = $socket;
            broadcast($event);
        } catch (Throwable $e) {
            Log::warning('Sinyal realtime gagal dikirim ke Reverb', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Data anggota saluran presence "{aplikasi}.online": siapa saja yang sedang membuka aplikasi. id = id user di SSO
     * agar sama di semua aplikasi.
     *
     * @return array{id: string, nama: string, jabatan: ?string}
     */
    public static function anggota(User $user): array
    {
        return [
            'id' => $user->sso_id ? (string) $user->sso_id : "lokal-{$user->id}",
            'nama' => $user->name,
            // Jabatan dari SSO; user tanpa jabatan memakai nama role aplikasi
            'jabatan' => $user->position ?: $user->role,
            // Alamat foto profil (dengan versi agar ikut berganti), null bila belum ada: avatar memakai inisial
            'foto' => $user->foto_versi ? route('profil.foto.user', ['user' => $user->id, 'v' => $user->foto_versi], false) : null,
        ];
    }

    /**
     * Konfigurasi koneksi untuk browser (Components/Realtime.jsx); null bila realtime tidak aktif.
     *
     * @return array<string, mixed>|null
     */
    public static function konfigurasi(?User $user): ?array
    {
        if (! $user || config('broadcasting.default') !== 'reverb' || ! config('broadcasting.connections.reverb.key')) {
            return null;
        }

        return [
            'key' => config('broadcasting.connections.reverb.key'),
            'host' => config('realtime.klien.host'),
            'port' => (int) config('realtime.klien.port'),
            'scheme' => config('realtime.klien.scheme'),
            'aplikasi' => self::aplikasi(),
            'data' => self::aplikasi().'.data',
            'sumber' => (object) config('realtime.sumber', []),
            'akses' => $user->sso_id ? "sso.akses.{$user->sso_id}" : null,
            'online' => self::aplikasi().'.online',
            'saya' => self::anggota($user)['id'],
        ];
    }

    private function reset(): void
    {
        $this->tabel = [];
        $this->siarkanSetelahSelesai = false;
        $this->socket = null;
    }
}
