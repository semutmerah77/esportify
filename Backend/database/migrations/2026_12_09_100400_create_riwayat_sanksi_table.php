<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-12 — Riwayat Sanksi (PDM: riwayat_sanksi).
 * Setiap sanksi, termasuk Peringatan, dicatat (R17.09).
 * tanggal_berakhir NULL: Peringatan atau Suspend Selamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_sanksi', function (Blueprint $table) {
            $table->id('id_riwayat_sanksi');
            $table->unsignedBigInteger('id_user');
            $table->enum('tingkat_sanksi', ['Peringatan', 'Suspend 7 Hari', 'Suspend 30 Hari', 'Suspend Selamanya']);
            $table->text('alasan');
            $table->timestamp('tanggal_mulai');
            $table->timestamp('tanggal_berakhir')->nullable();
            $table->timestamps();

            $table->foreign('id_user')->references('id_user')->on('users')->cascadeOnDelete();
            $table->index(['id_user', 'tanggal_mulai'], 'riwayat_sanksi_user_mulai_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_sanksi');
    }
};