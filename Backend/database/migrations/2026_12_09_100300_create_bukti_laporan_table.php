<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-10 — Bukti Laporan (PDM: bukti_laporan).
 * Maksimal 3 gambar JPG/PNG per laporan, masing-masing maksimal 2 MB (R15.03).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bukti_laporan', function (Blueprint $table) {
            $table->id('id_bukti_laporan');
            $table->unsignedBigInteger('id_laporan_objek');
            $table->string('path_bukti', 255);
            $table->timestamp('created_at')->nullable();

            $table->foreign('id_laporan_objek')->references('id_laporan_objek')->on('laporan_objek')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bukti_laporan');
    }
};