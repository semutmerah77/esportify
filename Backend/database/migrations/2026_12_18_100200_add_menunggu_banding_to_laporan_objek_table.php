<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-18/PB-19 (R17.14) — laporan yang tindakannya sedang dalam masa banding turnamen
 * berstatus 'Menunggu Banding' sehingga tidak tampil lagi pada daftar tinjauan laporan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laporan_objek', function (Blueprint $table) {
            $table->enum('status_laporan', ['Menunggu', 'Menunggu Banding', 'Ditindaklanjuti', 'Ditolak'])->default('Menunggu')->change();
        });
    }

    public function down(): void
    {
        Schema::table('laporan_objek', function (Blueprint $table) {
            $table->enum('status_laporan', ['Menunggu', 'Ditindaklanjuti', 'Ditolak'])->default('Menunggu')->change();
        });
    }
};