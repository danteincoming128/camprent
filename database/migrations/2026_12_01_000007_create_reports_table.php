<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20); // PENYEWAAN | PEMBAYARAN | PENGEMBALIAN
            $table->date('periode_mulai');
            $table->date('periode_selesai');
            $table->json('ringkasan'); // snapshot KPI, grafik, tabel saat diserahkan
            $table->text('catatan')->nullable();
            $table->string('status', 20)->index(); // DISERAHKAN | DIBACA
            $table->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('diserahkan_at')->nullable();
            $table->timestamp('dibaca_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
