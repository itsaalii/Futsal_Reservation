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
        Schema::table('reservasis', function (Blueprint $table) {
            $table->foreignId('id_user')->nullable()->change();
            $table->string('kode_booking', 32)->nullable()->unique()->after('id');
            $table->string('nama_pemesan')->nullable()->after('id_user');
            $table->string('no_hp_pemesan', 20)->nullable()->after('nama_pemesan');
            $table->unsignedBigInteger('biaya_admin')->default(0)->after('discount_amount');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('reservasis', function (Blueprint $table) {
            $table->dropUnique(['kode_booking']);
            $table->dropColumn(['kode_booking', 'nama_pemesan', 'no_hp_pemesan', 'biaya_admin']);
            $table->foreignId('id_user')->nullable(false)->change();
        });
    }
};
