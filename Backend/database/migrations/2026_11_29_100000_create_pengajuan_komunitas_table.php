<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-01 — Pengajuan Komunitas (PDM: pengajuan_komunitas).
 * nama_komunitas sengaja TIDAK unique: nama boleh dipakai lagi setelah
 * pengajuan ditolak atau komunitasnya tidak aktif (R11.03 dicek di model).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_komunitas', function (Blueprint $table) {
            $table->id('id_pengajuan_komunitas');
            $table->unsignedBigInteger('id_player');
            $table->unsignedBigInteger('id_admin')->nullable();
            $table->string('nama_komunitas', 150);
            $table->text('tujuan_komunitas');
            $table->enum('status_pengajuan_komunitas', ['Menunggu', 'Disetujui', 'Ditolak'])->default('Menunggu');
            $table->text('alasan_penolakan')->nullable();
            $table->timestamp('tanggal_pengajuan')->useCurrent();
            $table->timestamp('tanggal_verifikasi')->nullable();
            $table->timestamps();

            $table->foreign('id_player')->references('id_player')->on('players')->cascadeOnDelete();
            $table->foreign('id_admin')->references('id_admin')->on('admins')->nullOnDelete();

            // Daftar Admin (status Menunggu, urut tanggal_pengajuan) & cek nama yang sudah digunakan
            $table->index(['status_pengajuan_komunitas', 'tanggal_pengajuan'], 'pengajuan_komunitas_status_tanggal_index');
            $table->index('nama_komunitas', 'pengajuan_komunitas_nama_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_komunitas');
    }
};