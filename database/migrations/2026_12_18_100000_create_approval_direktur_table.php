<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menu Approval: salinan dokumen dari aplikasi Marketing yang punya tahap Direktur (Purchase Order, Pengajuan, Insentif,
     * Perubahan Layanan) beserta timeline approval-nya. Marketing tetap sumber data; baris diperbarui setiap sinkron
     * (App\Support\SinkronApprovalMarketing) dan setelah Direktur memutuskan dari aplikasi ini.
     */
    public function up(): void
    {
        Schema::create('approval_direktur', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20)->comment('po | pengajuan | insentif | perubahan');
            $table->unsignedBigInteger('ref_id')->comment('ID dokumen di aplikasi Marketing');
            $table->string('nomor', 60);
            $table->string('jenis_label', 100);
            $table->string('judul');
            $table->string('subjudul')->nullable();
            $table->bigInteger('nilai')->default(0);
            $table->string('nilai_label', 60)->nullable()->comment('Mis. Biaya bulanan / Nominal / Total insentif');
            $table->unsignedSmallInteger('putaran')->default(1)->comment('Pengajuan ke-n di Marketing (bertambah setelah revisi)');
            $table->string('status', 20)->default('proses')->index()->comment('proses | menunggu | disetujui | ditolak | berhenti (posisi terhadap tahap Direktur)');
            $table->string('status_dokumen', 100)->nullable()->comment('Status dokumen di Marketing, mis. Menunggu OTC');
            $table->string('tahap_sekarang', 100)->nullable();
            $table->string('branch')->nullable()->index();
            $table->string('pengaju_nama')->nullable();
            $table->string('pengaju_jabatan')->nullable();
            $table->string('alasan_ditolak', 1000)->nullable();
            $table->json('ringkasan')->nullable()->comment('[{label, nilai}]');
            $table->json('lampiran')->nullable()->comment('[{id, nama, label, mime, ukuran}], file dibuka lewat API Marketing');
            $table->json('timeline')->nullable();
            $table->json('keputusan_direktur')->nullable()->comment('Semua keputusan Direktur (semua pengajuan ke-n), terbaru dulu');
            $table->string('keputusan_terakhir', 20)->nullable()->comment('disetujui | ditolak: keputusan Direktur terbaru, untuk tab Riwayat');
            $table->string('keputusan_terakhir_nama')->nullable();
            $table->timestamp('keputusan_terakhir_at')->nullable()->index();
            $table->timestamp('menunggu_sejak')->nullable()->comment('Mulai menunggu Direktur (tahap sebelumnya disetujui)');
            $table->timestamp('diajukan_at')->nullable();
            $table->string('url', 500)->nullable()->comment('Halaman detail di aplikasi Marketing');

            // Diputuskan dari aplikasi Direksi (bukan dari tombol di Marketing)
            $table->foreignId('diputuskan_oleh')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamp('disinkron_at')->nullable();
            $table->timestamp('diperbarui_asal_at')->nullable()->comment('updated_at di Marketing: kursor sinkron bertahap');
            $table->timestamps();

            $table->unique(['jenis', 'ref_id']);
            $table->index(['jenis', 'diperbarui_asal_at', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_direktur');
    }
};
