<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-18 (R17.16, R17.17) — banding turnamen oleh penyelenggara selama masa banding.
 * Satu banding per sanksi (id_riwayat_sanksi unik); penolakan bersifat final.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banding_turnamen', function (Blueprint $table) {
            $table->id('id_banding_turnamen');
            $table->unsignedBigInteger('id_riwayat_sanksi')->unique();
            $table->unsignedBigInteger('id_user');
            $table->text('keterangan');
            $table->enum('status_banding', ['Menunggu', 'Diterima', 'Ditolak'])->default('Menunggu');
            $table->string('alasan_penolakan', 500)->nullable();
            $table->timestamp('tanggal_tinjau')->nullable();
            $table->timestamps();

            $table->foreign('id_riwayat_sanksi')->references('id_riwayat_sanksi')->on('riwayat_sanksi')->cascadeOnDelete();
            $table->foreign('id_user')->references('id_user')->on('users')->cascadeOnDelete();
            $table->index(['status_banding', 'created_at'], 'banding_turnamen_status_tanggal_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banding_turnamen');
    }
};