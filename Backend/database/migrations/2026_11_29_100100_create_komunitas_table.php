<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-02/PB-03 — Komunitas (PDM: komunitas).
 * Nama & tujuan diambil dari pengajuan_komunitas (tidak diduplikasi di sini).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('komunitas', function (Blueprint $table) {
            $table->id('id_komunitas');
            $table->unsignedBigInteger('id_pengajuan_komunitas')->unique();
            $table->string('logo_komunitas', 255)->nullable();
            $table->string('deskripsi', 500)->nullable();
            $table->enum('status_komunitas', ['Aktif', 'Dihentikan', 'Diarsipkan'])->default('Aktif');
            $table->timestamp('tanggal_publikasi')->useCurrent();
            $table->timestamps();

            $table->foreign('id_pengajuan_komunitas')->references('id_pengajuan_komunitas')->on('pengajuan_komunitas')->cascadeOnDelete();
            $table->index(['status_komunitas', 'tanggal_publikasi'], 'komunitas_status_publikasi_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('komunitas');
    }
};