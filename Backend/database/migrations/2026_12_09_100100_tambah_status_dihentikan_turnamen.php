<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-11 / PB-12 — status turnamen "dihentikan" (PDM terbaru).
 * Diset saat Admin Platform menghentikan turnamen dari laporan (R17.05)
 * atau saat penyelenggaranya di-suspend (R17.11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->enum('status', ['pendaftaran', 'berlangsung', 'selesai', 'dibatalkan', 'dihentikan'])->change();
        });
    }

    public function down(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->enum('status', ['pendaftaran', 'berlangsung', 'selesai', 'dibatalkan'])->change();
        });
    }
};