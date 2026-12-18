<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Jabatan & branch user dari PT MSS SSO (claims "position" & "branch"), disamakan setiap login dan setiap kali data
     * user diubah di SSO (App\Support\SinkronSso).
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('position')->nullable()->after('division');
            $table->string('branch')->nullable()->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['position', 'branch']);
        });
    }
};
