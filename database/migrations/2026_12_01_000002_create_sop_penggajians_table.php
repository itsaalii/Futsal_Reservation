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
        Schema::create('sop_penggajians', function (Blueprint $table) {
            $table->id();
            $table->string('judul')->default('SOP Penggajian & Ketentuan Absensi Pegawai');
            $table->text('aturan_absensi');
            $table->text('aturan_komponen_gaji');
            $table->text('aturan_potongan');
            $table->text('jadwal_pembayaran');
            $table->text('catatan_tambahan')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sop_penggajians');
    }
};
