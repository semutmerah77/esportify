<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Revisi PB-19 (R18.09) — bukti pendukung banding komunitas (maks 3 gambar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bukti_banding_komunitas', function (Blueprint $table) {
            $table->id('id_bukti_banding_komunitas');
            $table->unsignedBigInteger('id_banding_komunitas');
            $table->string('path_bukti', 255);
            $table->timestamp('created_at')->nullable();

            $table->foreign('id_banding_komunitas')->references('id_banding_komunitas')->on('banding_komunitas')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bukti_banding_komunitas');
    }
};