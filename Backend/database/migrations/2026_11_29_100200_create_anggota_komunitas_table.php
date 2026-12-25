<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-02/PB-04 — Anggota Komunitas (PDM: anggota_komunitas).
 * Satu baris per (komunitas, player): gabung lagi setelah Keluar memakai baris lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anggota_komunitas', function (Blueprint $table) {
            $table->id('id_anggota_komunitas');
            $table->unsignedBigInteger('id_komunitas');
            $table->unsignedBigInteger('id_player');
            $table->enum('role_komunitas', ['Admin', 'Anggota'])->default('Anggota');
            $table->enum('status_anggota', ['Aktif', 'Keluar', 'Dikeluarkan'])->default('Aktif');
            $table->timestamp('tanggal_bergabung')->useCurrent();
            $table->timestamp('tanggal_keluar')->nullable();
            $table->timestamps();

            $table->foreign('id_komunitas')->references('id_komunitas')->on('komunitas')->cascadeOnDelete();
            $table->foreign('id_player')->references('id_player')->on('players')->cascadeOnDelete();

            $table->unique(['id_komunitas', 'id_player'], 'anggota_komunitas_komunitas_player_unique');
            // Jumlah anggota aktif, daftar Admin Komunitas, dan Komunitas Diikuti
            $table->index(['id_komunitas', 'status_anggota', 'role_komunitas'], 'anggota_komunitas_status_role_index');
            $table->index(['id_player', 'status_anggota'], 'anggota_komunitas_player_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anggota_komunitas');
    }
};