<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-10 / PB-11 — Laporan Objek (PDM: laporan_objek).
 * Laporan komunitas, turnamen, dan akun oleh Player, ditinjau Admin Platform (R15.01–R15.07, R17.01–R17.09).
 * id_objek: id_komunitas / id_turnamen / id_user (akun).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laporan_objek', function (Blueprint $table) {
            $table->id('id_laporan_objek');
            $table->unsignedBigInteger('id_pelapor');
            $table->enum('jenis_objek', ['komunitas', 'turnamen', 'akun']);
            $table->unsignedBigInteger('id_objek');
            $table->string('kategori_laporan', 50);
            $table->string('keterangan', 500)->nullable();
            $table->enum('status_laporan', ['Menunggu', 'Ditindaklanjuti', 'Ditolak'])->default('Menunggu');
            $table->timestamp('tanggal_tindakan')->nullable();
            $table->timestamps();

            $table->foreign('id_pelapor')->references('id_player')->on('players')->cascadeOnDelete();

            // R15.05: satu pelapor hanya dapat melaporkan objek yang sama satu kali
            $table->unique(['id_pelapor', 'jenis_objek', 'id_objek'], 'laporan_objek_pelapor_objek_unique');
            // Daftar tinjauan per jenis & status, dan tindakan per objek
            $table->index(['jenis_objek', 'status_laporan', 'id_objek'], 'laporan_objek_jenis_status_objek_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laporan_objek');
    }
};