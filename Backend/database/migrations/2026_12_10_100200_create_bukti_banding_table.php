<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-14 — Bukti Banding (PDM: bukti_banding). Opsional, maks 3 gambar JPG/PNG @2 MB (R18.02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bukti_banding', function (Blueprint $table) {
            $table->id('id_bukti_banding');
            $table->unsignedBigInteger('id_banding');
            $table->string('path_bukti', 255);
            $table->timestamp('created_at')->nullable();

            $table->foreign('id_banding')->references('id_banding')->on('banding')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bukti_banding');
    }
};