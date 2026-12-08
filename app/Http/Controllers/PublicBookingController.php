<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Equipment;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\PricingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Halaman untuk Pelanggan (tanpa akun). Pelanggan dikenali lewat kode_booking.
 */
class PublicBookingController extends Controller
{
    public function create(PricingService $pricing): View
    {
        return view('pemesanan.create', [
            'mode' => 'publik',
            'equipments' => Equipment::where('aktif', true)->orderBy('kategori')->orderBy('harga_sewa_per_hari')->get(),
            'dpPersen' => $pricing->dpPersen(),
            'actionUrl' => route('publik.pesan.store'),
        ]);
    }

    public function store(BookingRequest $request, BookingService $service): RedirectResponse
    {
        $booking = $service->buat($request->validated(), 'APLIKASI');

        return redirect()->route('publik.booking', $booking)
            ->with('success', 'Pemesanan berhasil! Simpan kode booking '.$booking->kode_booking.' untuk pembayaran dan pengambilan.');
    }

    public function cari(Request $request): View|RedirectResponse
    {
        $kode = strtoupper(trim((string) $request->query('kode')));
        if ($kode === '') {
            return view('publik.cari');
        }
        if (! str_starts_with($kode, 'CR-')) {
            $kode = 'CR-'.$kode;
        }
        $booking = Booking::where('kode_booking', $kode)->first();

        return $booking
            ? redirect()->route('publik.booking', $booking)
            : back()->withInput()->with('error', 'Kode booking '.$kode.' tidak ditemukan.');
    }

    public function show(Booking $booking, PaymentService $payments): View
    {
        $booking->load('items.equipment', 'payments', 'equipmentReturn');
        $qrAktif = $booking->payments
            ->where('status', PaymentStatus::MENUNGGU)
            ->filter(fn ($p) => ! $p->isExpired())
            ->sortByDesc('id')->first();

        return view('publik.booking', [
            'booking' => $booking,
            'tagihan' => $payments->tagihanAktif($booking),
            'qrAktif' => $qrAktif,
            'demo' => (bool) config('camprent.demo_mode'),
        ]);
    }

    /** Tombol cadangan "Tandai DP Berhasil" untuk Pelanggan (hanya pada mode demo). */
    public function cadanganDp(Booking $booking, PaymentService $payments): RedirectResponse
    {
        abort_unless(config('camprent.demo_mode'), 403, 'Tombol cadangan hanya tersedia pada mode demo.');

        $hasil = $payments->tandaiDpBerhasil($booking, 'Pelanggan '.$booking->nama_pelanggan);

        return back()->with('success', $hasil['sudah']
            ? 'DP pesanan ini sudah terverifikasi sebelumnya. Tidak ada perubahan.'
            : 'DP ditandai berhasil (simulasi). Status pesanan: '.$hasil['booking']->status->label().'.');
    }
}
