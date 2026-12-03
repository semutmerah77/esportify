<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-08 (revisi SA) — keterangan untuk kategori "Lainnya" saat Admin Komunitas menghapus langsung (R16.04).
 * PDM: keterangan_pelanggaran VARCHAR(500) NULL setelah kategori_pelanggaran.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posting_komunitas', function (Blueprint $table) {
            $table->string('keterangan_pelanggaran', 500)->nullable()->after('kategori_pelanggaran');
        });

        Schema::table('komentar_posting', function (Blueprint $table) {
            $table->string('keterangan_pelanggaran', 500)->nullable()->after('kategori_pelanggaran');
        });
    }

    public function down(): void
    {
        Schema::table('posting_komunitas', function (Blueprint $table) {
            $table->dropColumn('keterangan_pelanggaran');
        });

        Schema::table('komentar_posting', function (Blueprint $table) {
            $table->dropColumn('keterangan_pelanggaran');
        });
    }
};