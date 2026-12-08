<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->cascadeOnDelete();
            // DITUNDA | PERSIAPAN | SIAP | PELANGGAN_DATANG | DISERAHKAN
            $table->string('status', 30)->index();
            $table->dateTime('jadwal_ulang')->nullable();
            $table->json('masalah')->nullable(); // item tidak layak yang menunggu penyesuaian
            $table->boolean('pelanggan_diperiksa')->default(false);
            $table->timestamp('diserahkan_at')->nullable();
            $table->foreignId('petugas_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamps();
        });

        Schema::create('pickup_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('equipment_id')->constrained('equipments')->restrictOnDelete();
            $table->unsignedInteger('jumlah');
            $table->string('kondisi_awal', 20)->default('BAIK');
            $table->string('catatan')->nullable();
            $table->timestamps();
        });

        // Jejak alur (node activity diagram) yang dilalui saat pengambilan.
        Schema::create('pickup_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pickup_id')->constrained()->cascadeOnDelete();
            $table->string('node', 10);
            $table->string('tipe', 40);
            $table->text('keterangan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_events');
        Schema::dropIfExists('pickup_items');
        Schema::dropIfExists('pickups');
    }
};
