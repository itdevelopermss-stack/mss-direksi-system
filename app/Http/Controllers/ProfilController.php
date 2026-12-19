<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\HakAkses;
use App\Support\ProfilSso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Lengkapi Profil: halaman wajib setelah login pertama. Data akun dari SSO ditampilkan, user mengunggah tanda tangan; bila
 * tanda tangannya sudah diunggah di aplikasi MSS lain, halaman ini dilewati.
 *
 * Pengaturan Akun: data akun hanya ditampilkan (dikelola di SSO), yang bisa diubah hanya tanda tangan & foto profil.
 * Penyimpanannya terpusat di SSO, lihat App\Support\ProfilSso.
 */
class ProfilController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user->profilLengkap()) {
            ProfilSso::segarkan($user);
        }
        if ($user->profilLengkap()) {
            return redirect(HakAkses::halamanAwal($user) ?? '/');
        }

        return Inertia::render('Profil/Lengkapi', ['akun' => $this->akun($request)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->simpanTtd($request);

        return redirect(HakAkses::halamanAwal($request->user()) ?? '/');
    }

    public function pengaturan(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Profil/PengaturanAkun', [
            'akun' => $this->akun($request),
            'ttdUrl' => $user->profilLengkap() ? route('profil.ttd', ['v' => $user->ttd_versi], false) : null,
        ]);
    }

    public function ubahTtd(Request $request): RedirectResponse
    {
        $this->simpanTtd($request);

        return back();
    }

    public function ubahFoto(Request $request): RedirectResponse
    {
        $data = $request->validate(['foto' => ['bail', 'required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120']], [
            'foto.required' => 'Pilih foto profil dulu.',
            'foto.uploaded' => 'Foto profil gagal diunggah. Ukuran maksimal 5 MB.',
            'foto.mimes' => 'Foto profil harus JPG, PNG, atau WEBP.',
            'foto.max' => 'Ukuran foto profil maksimal 5 MB.',
        ]);
        $this->galatBilaAda('foto', ProfilSso::unggah($request->user(), ProfilSso::FOTO, (string) $data['foto']->get()));

        return back();
    }

    public function hapusFoto(Request $request): RedirectResponse
    {
        $this->galatBilaAda('foto', ProfilSso::hapusFoto($request->user()));

        return back();
    }

    /** Gambar tanda tangan milik user yang sedang login. */
    public function ttd(Request $request): SymfonyResponse
    {
        return $this->gambar($request->user()->pathTtd(), 'image/png', 'private, no-store');
    }

    /** Foto profil milik user yang sedang login; alamatnya memuat versi, jadi aman disimpan lama oleh browser. */
    public function foto(Request $request): SymfonyResponse
    {
        return $this->gambar(ProfilSso::berkas($request->user(), ProfilSso::FOTO), 'image/jpeg', 'private, max-age=31536000, immutable');
    }

    /** Foto profil user lain, untuk daftar "Sedang online" di header; hanya bisa dibuka user yang sudah login. */
    public function fotoUser(User $user): SymfonyResponse
    {
        return $this->gambar(ProfilSso::berkas($user, ProfilSso::FOTO), 'image/jpeg', 'private, max-age=31536000, immutable');
    }

    private function simpanTtd(Request $request): void
    {
        $data = $request->validate(['ttd' => ['bail', 'required', 'file', 'mimes:png', 'mimetypes:image/png', 'max:2048']], [
            'ttd.required' => 'Tanda tangan wajib diunggah.',
            'ttd.uploaded' => 'Tanda tangan gagal diunggah. Ukuran maksimal 2 MB.',
            'ttd.mimes' => 'Tanda tangan harus file PNG.',
            'ttd.mimetypes' => 'Tanda tangan harus file PNG.',
            'ttd.max' => 'Ukuran tanda tangan maksimal 2 MB.',
        ]);
        $this->galatBilaAda('ttd', ProfilSso::unggah($request->user(), ProfilSso::TTD, (string) $data['ttd']->get()));
    }

    private function galatBilaAda(string $kolom, ?string $pesan): void
    {
        if ($pesan !== null) {
            throw ValidationException::withMessages([$kolom => $pesan]);
        }
    }

    private function gambar(?string $path, string $mime, string $cache): SymfonyResponse
    {
        abort_if($path === null, 404);

        return Storage::disk('local')->response($path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => $cache,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array<string, ?string> */
    private function akun(Request $request): array
    {
        $user = $request->user();

        return [
            'username' => $user->name,
            'email' => $user->email,
            'divisi' => $user->division,
            'jabatan' => $user->position,
            'branch' => $user->branch,
        ];
    }
}
