<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi Sprint 3 Fase 3 — PB-17: riwayat alasan revisi per pengajuan komunitas (R11.10).
 * Alasan revisi sebelumnya tetap dapat dilihat Admin Platform dan pengaju.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_revisi_pengajuan_komunitas', function (Blueprint $table) {
            $table->id('id_riwayat_revisi');
            $table->unsignedBigInteger('id_pengajuan_komunitas');
            $table->unsignedTinyInteger('revisi_ke');
            $table->string('alasan_revisi', 500);
            $table->timestamp('tanggal_diminta');
            $table->timestamps();

            $table->foreign('id_pengajuan_komunitas', 'riwayat_revisi_pengajuan_fk')
                ->references('id_pengajuan_komunitas')->on('pengajuan_komunitas')->cascadeOnDelete();
            $table->unique(['id_pengajuan_komunitas', 'revisi_ke'], 'riwayat_revisi_pengajuan_ke_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('riwayat_revisi_pengajuan_komunitas');
    }
};