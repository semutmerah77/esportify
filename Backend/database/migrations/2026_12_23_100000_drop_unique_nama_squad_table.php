<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi UAT (SD Edit Squad) — nama Squad yang sudah diarsipkan (status_squad = 'disable')
 * boleh dipakai lagi. Keunikan nama dicek di aplikasi hanya terhadap Squad yang belum diarsipkan,
 * jadi unique index nama_squad dilepas (di PDM nama_squad memang tidak UQ).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('squad', 'squad_nama_squad_unique')) {
            Schema::table('squad', function (Blueprint $table) {
                $table->dropUnique('squad_nama_squad_unique');
            });
        }
        if (!Schema::hasIndex('squad', 'squad_nama_squad_index')) {
            Schema::table('squad', function (Blueprint $table) {
                $table->index('nama_squad', 'squad_nama_squad_index');
            });
        }
    }

    public function down(): void
    {
        Schema::table('squad', function (Blueprint $table) {
            $table->dropIndex('squad_nama_squad_index');
            $table->unique('nama_squad', 'squad_nama_squad_unique');
        });
    }
};