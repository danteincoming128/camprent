<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi bisnis CampRent
|--------------------------------------------------------------------------
| Nilai-nilai di sini dipakai oleh service class (PricingService,
| PaymentService, ReturnService, NetworkService). Ubah lewat .env bila perlu.
*/

return [

    // Uang muka (DP) dalam persen dari total biaya sewa.
    'dp_persen' => (int) env('CAMPRENT_DP_PERSEN', 30),

    'qris' => [
        // Masa berlaku QR simulasi (detik).
        'ttl' => (int) env('CAMPRENT_QRIS_TTL', 600),
        // Interval polling layar Petugas (milidetik).
        'polling_ms' => 2000,
        'merchant' => 'CAMPRENT OUTDOOR (SIMULASI)',
        'nmid' => 'ID10DEMO0000001',
    ],

    // URL dasar untuk isi QR. Kosong = deteksi otomatis IP LAN.
    'public_url' => env('CAMPRENT_PUBLIC_URL'),

    // Mode demo: label "Simulasi" + tombol cadangan untuk Pelanggan.
    'demo_mode' => (bool) env('CAMPRENT_DEMO_MODE', true),

    // Biaya tambahan pengembalian (default, tetap bisa diedit Petugas).
    // Nominal = jumlah unit x harga sewa per hari x pengali.
    'biaya_tambahan' => [
        'rusak_kali_harga_harian' => 4,
        'hilang_kali_harga_harian' => 20,
    ],

    // Kondisi awal yang bisa dicatat saat pengambilan.
    'kondisi_awal' => [
        'BAIK' => 'Baik / lengkap',
        'LECET' => 'Lecet ringan (masih layak)',
        'KOTOR' => 'Kotor ringan (masih layak)',
    ],

    // Peta slug -> file activity diagram di resources/diagrams.
    // Hanya slug di daftar ini yang bisa diminta (mencegah path traversal).
    'diagrams' => [
        'pemesanan' => [
            'file' => 'Activity_Diagram_Pemesanan_Penyewaan_Revisi.drawio',
            'judul' => 'Pemesanan Penyewaan',
            'aktor' => 'Petugas (utama), Pelanggan',
        ],
        'pembayaran' => [
            'file' => 'Activity_Diagram_Pembayaran_Penyewaan.drawio',
            'judul' => 'Pembayaran Penyewaan',
            'aktor' => 'Petugas (utama), Pelanggan',
        ],
        'pengambilan' => [
            'file' => 'Activity_Diagram_Pengambilan_Peralatan.drawio',
            'judul' => 'Pengambilan Peralatan',
            'aktor' => 'Petugas (utama), Pelanggan',
        ],
        'pengembalian' => [
            'file' => 'Activity_Diagram_Pengembalian_Peralatan.drawio',
            'judul' => 'Pengembalian Peralatan',
            'aktor' => 'Petugas (utama), Pelanggan',
        ],
        'pelaporan' => [
            'file' => 'Activity_Diagram_Pelaporan_Penyewaan.drawio',
            'judul' => 'Pelaporan Penyewaan',
            'aktor' => 'Petugas (utama), Pemilik',
        ],
    ],

];
