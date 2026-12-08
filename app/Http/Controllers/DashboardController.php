<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        return $request->user()->isPemilik()
            ? redirect()->route('pemilik.laporan.index')
            : redirect()->route('petugas.dashboard');
    }

    public function petugas(): View
    {
        $hariIni = today()->toDateString();

        $ambilHariIni = Booking::with('items.equipment')
            ->whereDate('tanggal_ambil', $hariIni)
            ->whereIn('status', [BookingStatus::MENUNGGU_DP->value, BookingStatus::DP_TERVERIFIKASI->value, BookingStatus::LUNAS->value])
            ->orderBy('kode_booking')->get();

        $kembaliHariIni = Booking::with('items.equipment')
            ->where('status', BookingStatus::SEDANG_DISEWA->value)
            ->whereDate('tanggal_kembali', '<=', $hariIni)
            ->orderBy('tanggal_kembali')->get();

        return view('petugas.dashboard', [
            'statistik' => [
                'menunggu_dp' => Booking::where('status', BookingStatus::MENUNGGU_DP->value)->count(),
                'verifikasi' => Payment::where('status', PaymentStatus::MENUNGGU_VERIFIKASI->value)->count(),
                'ambil' => $ambilHariIni->count(),
                'disewa' => Booking::where('status', BookingStatus::SEDANG_DISEWA->value)->count(),
                'pesanan_hari_ini' => Booking::whereDate('created_at', $hariIni)->count(),
            ],
            'ambilHariIni' => $ambilHariIni,
            'kembaliHariIni' => $kembaliHariIni,
            'terbaru' => Booking::latest('id')->limit(6)->get(),
        ]);
    }
}
