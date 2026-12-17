<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-19 (R18.08–R18.10) — banding penghentian komunitas oleh Admin Komunitas yang tidak disuspend.
 * Satu banding per penghentian (dicek di kode berdasarkan komunitas.tanggal_dihentikan); penolakan final.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('banding_komunitas', function (Blueprint $table) {
            $table->id('id_banding_komunitas');
            $table->unsignedBigInteger('id_komunitas');
            $table->unsignedBigInteger('id_player');
            $table->text('keterangan');
            $table->enum('status_banding', ['Menunggu', 'Diterima', 'Ditolak'])->default('Menunggu');
            $table->string('alasan_penolakan', 500)->nullable();
            $table->timestamp('tanggal_tinjau')->nullable();
            $table->timestamps();

            $table->foreign('id_komunitas')->references('id_komunitas')->on('komunitas')->cascadeOnDelete();
            $table->foreign('id_player')->references('id_player')->on('players')->cascadeOnDelete();
            $table->index(['status_banding', 'created_at'], 'banding_komunitas_status_tanggal_index');
            $table->index(['id_komunitas', 'created_at'], 'banding_komunitas_komunitas_tanggal_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('banding_komunitas');
    }
};