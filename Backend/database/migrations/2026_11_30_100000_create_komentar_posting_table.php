<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-05 — Komentar Posting (R14.05, R14.07).
 * Sesuai PDM komentar_posting. Komentar hanya satu tingkat (tanpa kolom induk/parent).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('komentar_posting', function (Blueprint $table) {
            $table->id('id_komentar');
            $table->unsignedBigInteger('id_posting');
            $table->unsignedBigInteger('id_player');
            $table->string('isi_komentar', 500);
            $table->enum('status_komentar', ['Aktif', 'Dihapus'])->default('Aktif');
            $table->string('kategori_pelanggaran', 100)->nullable();
            $table->timestamp('tanggal_dihapus')->nullable();
            $table->timestamps();

            $table->foreign('id_posting')->references('id_posting')->on('posting_komunitas')->cascadeOnDelete();
            $table->foreign('id_player')->references('id_player')->on('players')->cascadeOnDelete();

            // Detail posting: komentar urut paling lama, 20 per halaman (R14.05)
            $table->index(['id_posting', 'created_at'], 'komentar_posting_posting_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('komentar_posting');
    }
};