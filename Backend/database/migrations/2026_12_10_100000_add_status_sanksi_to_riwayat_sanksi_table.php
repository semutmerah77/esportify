<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-14 — status_sanksi pada riwayat_sanksi (PDM: riwayat_sanksi.status_sanksi).
 * Sanksi yang bandingnya diterima ditandai Dibatalkan, tidak dihapus (R17.09, R18.05).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_sanksi', function (Blueprint $table) {
            $table->enum('status_sanksi', ['Berlaku', 'Dibatalkan'])->default('Berlaku')->after('tanggal_berakhir');
        });
    }

    public function down(): void
    {
        Schema::table('riwayat_sanksi', function (Blueprint $table) {
            $table->dropColumn('status_sanksi');
        });
    }
};