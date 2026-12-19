<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PastikanProfilLengkap;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SinkronRealtime;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // Otorisasi saluran realtime (POST /broadcasting/auth) untuk server Reverb bersama di aplikasi SSO
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Belum login → /login; sudah login tapi membuka /login → halaman awal sesuai hak akses
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/');

        $middleware->alias(['profil.lengkap' => PastikanProfilLengkap::class]);

        $middleware->web(append: [
            // Muat ulang karena sinyal realtime aplikasi sumber: tarik perubahannya dulu
            SinkronRealtime::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
