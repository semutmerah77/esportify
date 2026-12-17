<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Revisi PB-18 (R17.16) — bukti pendukung banding turnamen (maks 3 gambar). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bukti_banding_turnamen', function (Blueprint $table) {
            $table->id('id_bukti_banding_turnamen');
            $table->unsignedBigInteger('id_banding_turnamen');
            $table->string('path_bukti', 255);
            $table->timestamp('created_at')->nullable();

            $table->foreign('id_banding_turnamen')->references('id_banding_turnamen')->on('banding_turnamen')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bukti_banding_turnamen');
    }
};