<?php

namespace App\Providers;

use App\Models\User;
use App\Support\Realtime;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Deteksi N+1: di tes langsung gagal, di lokal hanya dicatat ke log; di produksi tidak aktif sama sekali
        Model::preventLazyLoading(! $this->app->isProduction());
        if (! $this->app->runningUnitTests()) {
            Model::handleLazyLoadingViolationUsing(fn (Model $model, string $relasi) => logger()->warning('Lazy loading (N+1): '.$model::class.'::'.$relasi));
        }

        // Sinyal realtime (Laravel Reverb) setiap kali data berubah
        Realtime::pasang($this->app);

        // Permission berasal dari claims PT MSS SSO (kolom users.permissions), sehingga middleware
        // can:dashboard.view dan $user->can('...') langsung memakainya. null = lanjut ke policy/gate lain.
        Gate::before(fn (User $user, string $ability) => $user->punyaIzin($ability) ?: null);
    }
}
