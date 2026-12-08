<?php

namespace App\Services\Demo;

use App\Models\Equipment;

/**
 * Katalog peralatan bawaan. Dipakai EquipmentSeeder dan perintah camprent:demo
 * (stok dikembalikan ke angka di bawah setiap kali data demo disiapkan).
 */
class Katalog
{
    public const DATA = [
        ['nama' => 'Tenda Dome 2 Orang', 'kategori' => 'Tenda', 'harga_sewa_per_hari' => 35000, 'stok_total' => 8, 'emoji' => '⛺', 'deskripsi' => 'Double layer, frame fiber, cocok untuk pendakian.'],
        ['nama' => 'Tenda Dome 4 Orang', 'kategori' => 'Tenda', 'harga_sewa_per_hari' => 55000, 'stok_total' => 6, 'emoji' => '⛺', 'deskripsi' => 'Muat 4 orang + vestibule untuk carrier.'],
        ['nama' => 'Tenda Family 6 Orang', 'kategori' => 'Tenda', 'harga_sewa_per_hari' => 85000, 'stok_total' => 3, 'emoji' => '🏕️', 'deskripsi' => 'Tenda keluarga dua ruang, tinggi bisa berdiri.'],
        ['nama' => 'Sleeping Bag Polar', 'kategori' => 'Perlengkapan Tidur', 'harga_sewa_per_hari' => 15000, 'stok_total' => 15, 'emoji' => '🛌', 'deskripsi' => 'Lapisan polar, nyaman hingga suhu 10°C.'],
        ['nama' => 'Matras Gulung', 'kategori' => 'Perlengkapan Tidur', 'harga_sewa_per_hari' => 8000, 'stok_total' => 20, 'emoji' => '🧻', 'deskripsi' => 'Matras busa EVA, ringan.'],
        ['nama' => 'Carrier 60L', 'kategori' => 'Tas', 'harga_sewa_per_hari' => 40000, 'stok_total' => 8, 'emoji' => '🎒', 'deskripsi' => 'Backsystem adjustable + raincover.'],
        ['nama' => 'Kompor Portable', 'kategori' => 'Alat Masak', 'harga_sewa_per_hari' => 15000, 'stok_total' => 10, 'emoji' => '🔥', 'deskripsi' => 'Kompor lipat gas kaleng (gas tidak termasuk).'],
        ['nama' => 'Nesting Set', 'kategori' => 'Alat Masak', 'harga_sewa_per_hari' => 12000, 'stok_total' => 10, 'emoji' => '🍳', 'deskripsi' => 'Panci + wajan + mangkuk untuk 2–3 orang.'],
        ['nama' => 'Lampu Tenda LED', 'kategori' => 'Penerangan', 'harga_sewa_per_hari' => 7000, 'stok_total' => 15, 'emoji' => '💡', 'deskripsi' => 'Lampu gantung USB rechargeable.'],
        ['nama' => 'Headlamp', 'kategori' => 'Penerangan', 'harga_sewa_per_hari' => 6000, 'stok_total' => 12, 'emoji' => '🔦', 'deskripsi' => 'Headlamp 3 mode, baterai AAA.'],
        ['nama' => 'Kursi Lipat', 'kategori' => 'Perabot Camp', 'harga_sewa_per_hari' => 10000, 'stok_total' => 10, 'emoji' => '🪑', 'deskripsi' => 'Kursi lipat aluminium dengan tas.'],
        ['nama' => 'Hammock', 'kategori' => 'Perabot Camp', 'harga_sewa_per_hari' => 12000, 'stok_total' => 6, 'emoji' => '🪢', 'deskripsi' => 'Hammock parasut + webbing.'],
    ];

    /** Buat/perbarui katalog dan kembalikan stok ke angka awal. */
    public static function sinkron(): void
    {
        foreach (self::DATA as $baris) {
            Equipment::updateOrCreate(
                ['nama' => $baris['nama']],
                $baris + ['stok_rusak' => 0, 'aktif' => true],
            );
        }
    }
}
