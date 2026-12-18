<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Versi tanda tangan & foto profil yang tersimpan terpusat di PT MSS SSO (App\Support\ProfilSso)
            $table->string('ttd_versi', 32)->nullable();
            $table->string('foto_versi', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['ttd_versi', 'foto_versi']);
        });
    }
};
