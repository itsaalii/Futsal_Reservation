<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('potongan_absen')->default(50000)->after('tarif_per_shift');
        });

        Schema::table('penggajians', function (Blueprint $table) {
            $table->unsignedInteger('total_tidak_masuk')->default(0)->after('total_kehadiran');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('penggajians', function (Blueprint $table) {
            $table->dropColumn('total_tidak_masuk');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('potongan_absen');
        });
    }
};
