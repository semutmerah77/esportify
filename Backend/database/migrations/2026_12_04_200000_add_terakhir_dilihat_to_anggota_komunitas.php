<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-04 (revisi) — R12.10: badge posting baru dihitung sejak anggota terakhir membuka beranda.
 * PDM: anggota_komunitas.terakhir_dilihat TIMESTAMP NULL setelah tanggal_keluar.
 * Anggota lama diisi waktu migration dijalankan supaya tidak mendapat badge dari posting lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('anggota_komunitas', function (Blueprint $table) {
            $table->timestamp('terakhir_dilihat')->nullable()->after('tanggal_keluar');
        });

        DB::table('anggota_komunitas')->update(['terakhir_dilihat' => now()]);
    }

    public function down(): void
    {
        Schema::table('anggota_komunitas', function (Blueprint $table) {
            $table->dropColumn('terakhir_dilihat');
        });
    }
};