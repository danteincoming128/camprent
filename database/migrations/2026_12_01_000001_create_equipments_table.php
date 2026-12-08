<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipments', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100);
            $table->string('kategori', 50)->index();
            $table->text('deskripsi')->nullable();
            $table->unsignedInteger('harga_sewa_per_hari');
            $table->unsignedInteger('stok_total');
            $table->unsignedInteger('stok_rusak')->default(0); // "Perlu Diperbaiki"
            $table->string('emoji', 16)->default('⛺');
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipments');
    }
};
