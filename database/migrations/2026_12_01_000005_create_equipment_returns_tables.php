<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('jumlah_sesuai')->default(true);
            $table->text('catatan_selisih')->nullable();
            $table->unsignedInteger('biaya_tambahan')->default(0);
            $table->unsignedInteger('biaya_dibayar')->default(0);
            $table->string('status_bayar', 20); // TIDAK_ADA | LUNAS | BELUM_LUNAS
            $table->text('catatan')->nullable();
            $table->timestamp('dikembalikan_at');
            $table->timestamps();
        });

        Schema::create('return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipments')->restrictOnDelete();
            $table->unsignedInteger('jumlah_disewa');
            $table->unsignedInteger('jumlah_kembali');
            $table->unsignedInteger('jumlah_baik');
            $table->unsignedInteger('jumlah_rusak');
            $table->unsignedInteger('jumlah_hilang');
            $table->string('kondisi_awal', 20)->nullable();
            $table->unsignedInteger('biaya')->default(0);
            $table->string('catatan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_items');
        Schema::dropIfExists('equipment_returns');
    }
};
