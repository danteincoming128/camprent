<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DiagramController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InventarisController;
use App\Http\Controllers\JaringanController;
use App\Http\Controllers\PelaporanController;
use App\Http\Controllers\PemesananController;
use App\Http\Controllers\PembayaranController;
use App\Http\Controllers\PemilikController;
use App\Http\Controllers\PengambilanController;
use App\Http\Controllers\PengembalianController;
use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\QrisController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Halaman publik (Pelanggan tanpa akun, dikenali lewat kode booking)
|--------------------------------------------------------------------------
*/
Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('/alur', [DiagramController::class, 'index'])->name('alur');
Route::get('/alur/xml/{slug}', [DiagramController::class, 'xml'])
    ->where('slug', '[a-z]+')
    ->name('alur.xml');

Route::get('/pesan', [PublicBookingController::class, 'create'])->name('publik.pesan');
Route::post('/pesan', [PublicBookingController::class, 'store'])->name('publik.pesan.store');
Route::post('/pesan/cek', [PemesananController::class, 'cek'])->name('pesan.cek');
Route::get('/ketersediaan', [PemesananController::class, 'ketersediaan'])->name('ketersediaan');

Route::get('/cek-booking', [PublicBookingController::class, 'cari'])->name('publik.cari');
Route::get('/booking/{booking}', [PublicBookingController::class, 'show'])->name('publik.booking');
Route::post('/booking/{booking}/cadangan-dp', [PublicBookingController::class, 'cadanganDp'])
    ->middleware('throttle:20,1')
    ->name('publik.cadangan');

// Simulasi QRIS (dibuka di ponsel pelanggan setelah scan QR).
Route::get('/qris/{token}', [QrisController::class, 'show'])->name('qris.show');
Route::post('/qris/{token}', [QrisController::class, 'bayar'])->middleware('throttle:30,1')->name('qris.bayar');
Route::get('/qris/{token}/status', [QrisController::class, 'status'])->name('qris.status');

// Uji koneksi dari ponsel (QR di halaman Cek Jaringan).
Route::get('/ping', [JaringanController::class, 'ping'])->name('jaringan.ping');

/*
|--------------------------------------------------------------------------
| Login (satu form untuk PETUGAS dan PEMILIK)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.attempt');
});
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/dashboard', [DashboardController::class, 'redirect'])->middleware('auth')->name('dashboard');

/*
|--------------------------------------------------------------------------
| Petugas — aktor utama kelima use case
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:PETUGAS'])->group(function () {
    Route::get('/petugas', [DashboardController::class, 'petugas'])->name('petugas.dashboard');

    // 1. Pemesanan
    Route::get('/pemesanan', [PemesananController::class, 'index'])->name('pemesanan.index');
    Route::get('/pemesanan/baru', [PemesananController::class, 'create'])->name('pemesanan.create');
    Route::post('/pemesanan', [PemesananController::class, 'store'])->name('pemesanan.store');
    Route::get('/pemesanan/{booking}', [PemesananController::class, 'show'])->name('pemesanan.show');
    Route::post('/pemesanan/{booking}/batal', [PemesananController::class, 'batal'])->name('pemesanan.batal');

    // 2. Pembayaran
    Route::get('/pembayaran', [PembayaranController::class, 'index'])->name('pembayaran.index');
    Route::get('/pembayaran/status/{payment}', [PembayaranController::class, 'status'])->name('pembayaran.status');
    Route::post('/pembayaran/transaksi/{payment}/koreksi', [PembayaranController::class, 'koreksi'])->name('pembayaran.koreksi');
    Route::post('/pembayaran/transaksi/{payment}/tolak', [PembayaranController::class, 'tolak'])->name('pembayaran.tolak');
    Route::get('/pembayaran/{booking}', [PembayaranController::class, 'kasir'])->name('pembayaran.kasir');
    Route::post('/pembayaran/{booking}/qris', [PembayaranController::class, 'buatQris'])->name('pembayaran.qris');
    Route::post('/pembayaran/{booking}/tunai', [PembayaranController::class, 'tunai'])->name('pembayaran.tunai');
    Route::post('/pembayaran/{booking}/cadangan-dp', [PembayaranController::class, 'cadangan'])->name('pembayaran.cadangan');
    Route::get('/cek-jaringan', [JaringanController::class, 'index'])->name('jaringan.index');
    Route::post('/cek-jaringan', [JaringanController::class, 'simpan'])->name('jaringan.simpan');

    // 3. Pengambilan
    Route::get('/pengambilan', [PengambilanController::class, 'index'])->name('pengambilan.index');
    Route::get('/pengambilan/{booking}', [PengambilanController::class, 'show'])->name('pengambilan.show');
    Route::post('/pengambilan/{booking}/tunda', [PengambilanController::class, 'tunda'])->name('pengambilan.tunda');
    Route::post('/pengambilan/{booking}/siapkan', [PengambilanController::class, 'siapkan'])->name('pengambilan.siapkan');
    Route::post('/pengambilan/{booking}/sesuaikan', [PengambilanController::class, 'sesuaikan'])->name('pengambilan.sesuaikan');
    Route::post('/pengambilan/{booking}/tidak-datang', [PengambilanController::class, 'tidakDatang'])->name('pengambilan.tidak-datang');
    Route::post('/pengambilan/{booking}/datang', [PengambilanController::class, 'datang'])->name('pengambilan.datang');
    Route::post('/pengambilan/{booking}/pelunasan', [PengambilanController::class, 'pelunasan'])->name('pengambilan.pelunasan');
    Route::post('/pengambilan/{booking}/serahkan', [PengambilanController::class, 'serahkan'])->name('pengambilan.serahkan');

    // 4. Pengembalian
    Route::get('/pengembalian', [PengembalianController::class, 'index'])->name('pengembalian.index');
    Route::get('/pengembalian/{booking}', [PengembalianController::class, 'show'])->name('pengembalian.show');
    Route::post('/pengembalian/{booking}', [PengembalianController::class, 'store'])->name('pengembalian.store');
    Route::post('/pengembalian/{booking}/bayar', [PengembalianController::class, 'bayar'])->name('pengembalian.bayar');

    // 5. Pelaporan
    Route::get('/pelaporan', [PelaporanController::class, 'index'])->name('pelaporan.index');
    Route::post('/pelaporan/serahkan', [PelaporanController::class, 'serahkan'])->name('pelaporan.serahkan');
    Route::get('/pelaporan/csv', [PelaporanController::class, 'csv'])->name('pelaporan.csv');
    Route::get('/pelaporan/riwayat', [PelaporanController::class, 'riwayat'])->name('pelaporan.riwayat');

    // Status peralatan
    Route::get('/inventaris', [InventarisController::class, 'index'])->name('inventaris.index');
    Route::post('/inventaris/{equipment}/perbaiki', [InventarisController::class, 'perbaiki'])->name('inventaris.perbaiki');
});

/*
|--------------------------------------------------------------------------
| Pemilik — memeriksa laporan (read-only) + tombol cadangan DP
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'role:PEMILIK'])->prefix('pemilik')->name('pemilik.')->group(function () {
    Route::get('/laporan', [PemilikController::class, 'laporan'])->name('laporan.index');
    Route::get('/laporan/{report}', [PemilikController::class, 'laporanShow'])->name('laporan.show');
    Route::get('/laporan/{report}/csv', [PemilikController::class, 'laporanCsv'])->name('laporan.csv');
    Route::get('/cadangan-dp', [PemilikController::class, 'cadangan'])->name('cadangan.index');
    Route::post('/cadangan-dp/{booking}', [PemilikController::class, 'cadanganStore'])->name('cadangan.store');
});
