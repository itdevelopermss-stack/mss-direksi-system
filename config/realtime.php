<?php

use App\Support\SinkronApprovalMarketing;
use App\Support\SinkronSso;

return [

    /*
    |--------------------------------------------------------------------------
    | Realtime (Laravel Reverb)
    |--------------------------------------------------------------------------
    |
    | Server Reverb berjalan di aplikasi SSO dan dipakai bersama semua aplikasi MSS. "aplikasi" menjadi awalan
    | saluran: direksi.data (data berubah), direksi.online (siapa yang sedang membuka). "klien" adalah alamat Reverb yang
    | dihubungi browser; bila kosong memakai REVERB_HOST / REVERB_PORT / REVERB_SCHEME.
    |
    | "sumber": saluran data aplikasi lain yang ikut didengar => nama sinkron. Saat sinyalnya datang, halaman dimuat
    | ulang dengan header X-Realtime-Sinkron dan kelas di "sinkron" dijalankan dulu (App\Http\Middleware\SinkronRealtime).
    | marketing: PO, pengajuan, insentif, dan perubahan layanan (approval tahap Direktur) dikelola aplikasi Marketing.
    | sso: data user (nama, divisi, jabatan, branch) & master Divisi / Jabatan / Branch dikelola di PT MSS SSO.
    |
    */

    'aplikasi' => 'direksi',

    'klien' => [
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST', 'localhost')),
        'port' => env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 8080)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'http')),
    ],

    'sumber' => [
        // Data user & master Divisi / Jabatan / Branch diubah di PT MSS SSO
        'sso.master' => 'sso',
        'marketing.data' => 'marketing',
    ],

    'sinkron' => [
        'sso' => [SinkronSso::class],
        'marketing' => [SinkronApprovalMarketing::class],
    ],

];
