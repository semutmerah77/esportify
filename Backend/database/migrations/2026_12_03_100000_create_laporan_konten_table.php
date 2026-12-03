<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-08 — Laporan Konten (PDM: laporan_konten).
 * Laporan posting & komentar oleh anggota komunitas, ditinjau Admin Komunitas (R15.01–R15.09).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_konten', function (Blueprint $table) {
            $table->id('id_laporan_konten');
            $table->unsignedBigInteger('id_komunitas');
            $table->unsignedBigInteger('id_pelapor');
            $table->enum('jenis_konten', ['posting', 'komentar']);
            $table->unsignedBigInteger('id_konten');
            $table->enum('kategori_laporan', [
                'Spam',
                'Kata kasar/pelecehan',
                'Ujaran kebencian/SARA',
                'Konten tidak pantas',
                'Penipuan',
                'Lainnya',
            ]);
            $table->string('keterangan', 500)->nullable();
            $table->enum('status_laporan', ['Menunggu', 'Ditindaklanjuti', 'Ditolak'])->default('Menunggu');
            $table->timestamp('tanggal_tindakan')->nullable();
            $table->timestamps();

            $table->foreign('id_komunitas')->references('id_komunitas')->on('komunitas')->cascadeOnDelete();
            $table->foreign('id_pelapor')->references('id_player')->on('players')->cascadeOnDelete();

            // R15.05: satu pelapor hanya dapat melaporkan konten yang sama satu kali
            $table->unique(['id_pelapor', 'jenis_konten', 'id_konten'], 'laporan_konten_pelapor_konten_unique');
            // Tab Laporan (per komunitas, status Menunggu) & tindakan per konten
            $table->index(['id_komunitas', 'status_laporan'], 'laporan_konten_komunitas_status_index');
            $table->index(['jenis_konten', 'id_konten', 'status_laporan'], 'laporan_konten_konten_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_konten');
    }
};