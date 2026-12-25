<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 — Posting Komunitas (PDM: posting_komunitas).
 * Dibuat lebih awal (PB-03) karena Komunitas Populer menghitung posting 7 hari terakhir (R12.04).
 * Fitur buat posting & beranda dikerjakan di PB-05.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('posting_komunitas', function (Blueprint $table) {
            $table->id('id_posting');
            $table->unsignedBigInteger('id_komunitas');
            $table->unsignedBigInteger('id_player');
            $table->text('isi_posting')->nullable();
            $table->string('foto_posting', 255)->nullable();
            $table->enum('status_posting', ['Aktif', 'Dihapus'])->default('Aktif');
            $table->string('kategori_pelanggaran', 100)->nullable();
            $table->timestamp('tanggal_dihapus')->nullable();
            $table->timestamps();

            $table->foreign('id_komunitas')->references('id_komunitas')->on('komunitas')->cascadeOnDelete();
            $table->foreign('id_player')->references('id_player')->on('players')->cascadeOnDelete();

            // Beranda (terbaru di atas) & hitung posting 7 hari terakhir
            $table->index(['id_komunitas', 'created_at'], 'posting_komunitas_komunitas_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('posting_komunitas');
    }
};