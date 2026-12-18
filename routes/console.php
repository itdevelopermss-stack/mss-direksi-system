<?php

use App\Support\MarketingApiException;
use App\Support\SinkronApprovalMarketing;
use App\Support\SinkronSso;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Dokumen tahap Direktur dari aplikasi Marketing (juga dijalankan saat menu Approval dibuka & sinyal realtime)
Artisan::command('approval:sinkron-marketing', function (SinkronApprovalMarketing $sinkron) {
    try {
        $this->info('Dokumen diperbarui dari Marketing: '.$sinkron->jalankan());
    } catch (MarketingApiException $e) {
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Sinkronkan dokumen tahap Direktur dari aplikasi Marketing');

Schedule::command('approval:sinkron-marketing')->everyFiveMinutes()->withoutOverlapping();

// Data user (nama, email, divisi, jabatan, branch, role, permission) selalu mengikuti PT MSS SSO; juga dijalankan
// saat sinyal realtime sso.master datang
Artisan::command('sso:sinkron', function (SinkronSso $sinkron) {
    try {
        $this->info('User disamakan dengan SSO: '.$sinkron->jalankan());
    } catch (Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }

    return 0;
})->purpose('Samakan data user dengan PT MSS SSO');

Schedule::command('sso:sinkron')->everyFiveMinutes()->withoutOverlapping();
