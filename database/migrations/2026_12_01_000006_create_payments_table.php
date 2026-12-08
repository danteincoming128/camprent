<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_return_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('jenis', 20);   // DP | PELUNASAN | BIAYA_TAMBAHAN
            $table->string('metode', 20);  // QRIS | TUNAI | CADANGAN
            $table->unsignedInteger('nominal_tagihan');
            $table->unsignedInteger('nominal_dibayar')->default(0);
            // MENUNGGU | BERHASIL | MENUNGGU_VERIFIKASI | DITOLAK | KEDALUWARSA
            $table->string('status', 30)->index();
            $table->string('qris_token', 64)->nullable()->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('dikonfirmasi_oleh', 100)->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
