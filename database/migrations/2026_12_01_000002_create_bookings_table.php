<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->string('kode_booking', 20)->unique();
            $table->string('nama_pelanggan', 100);
            $table->string('no_hp', 25);
            $table->string('email', 120)->nullable();
            $table->text('catatan')->nullable();
            $table->date('tanggal_ambil');
            $table->date('tanggal_kembali');
            $table->unsignedSmallInteger('lama_sewa');
            $table->unsignedInteger('total_biaya');
            $table->unsignedInteger('dp');
            $table->unsignedInteger('total_dibayar')->default(0);
            // MENUNGGU_DP -> DP_TERVERIFIKASI -> LUNAS -> SEDANG_DISEWA -> SELESAI | DIBATALKAN
            $table->string('status', 30)->index();
            $table->string('sumber', 20)->default('PETUGAS'); // PETUGAS | APLIKASI
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->string('alasan_batal')->nullable();
            $table->timestamp('dibatalkan_at')->nullable();
            $table->timestamps();

            $table->index(['tanggal_ambil', 'tanggal_kembali']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
