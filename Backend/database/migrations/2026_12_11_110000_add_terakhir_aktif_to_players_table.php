<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi Asprak — Status Online / Terakhir dilihat di Chat (PB-27/PB-28).
 * PDM: players.terakhir_aktif DATETIME NULL. Data lama bernilai NULL (tampil tanpa status).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dateTime('terakhir_aktif')->nullable()->after('bio');
        });
    }

    public function down(): void
    {
        Schema::table('players', function (Blueprint $table) {
            $table->dropColumn('terakhir_aktif');
        });
    }
};