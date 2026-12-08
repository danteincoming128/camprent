<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\ReturnPaymentStatus;
use App\Http\Requests\NominalRequest;
use App\Http\Requests\PengembalianRequest;
use App\Models\Booking;
use App\Services\PaymentService;
use App\Services\ReturnService;
use App\Support\AlurPosisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Use case 4 — Pengembalian Peralatan. */
class PengembalianController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $q = strtoupper(trim((string) $request->query('q')));
        if ($q !== '') {
            $booking = Booking::where('kode_booking', str_starts_with($q, 'CR-') ? $q : 'CR-'.$q)->first();
            if ($booking) {
                return redirect()->route('pengembalian.show', $booking);
            }
        }

        $hariIni = today()->toDateString();
        $disewa = fn () => Booking::with('items.equipment')->where('status', BookingStatus::SEDANG_DISEWA->value);

        return view('pengembalian.index', [
            'q' => $q,
            'terlambat' => $disewa()->whereDate('tanggal_kembali', '<', $hariIni)->orderBy('tanggal_kembali')->get(),
            'hariIni' => $disewa()->whereDate('tanggal_kembali', $hariIni)->orderBy('kode_booking')->get(),
            'mendatang' => $disewa()->whereDate('tanggal_kembali', '>', $hariIni)->orderBy('tanggal_kembali')->get(),
            'belumLunas' => Booking::with('equipmentReturn')
                ->whereHas('equipmentReturn', fn ($r) => $r->where('status_bayar', ReturnPaymentStatus::BELUM_LUNAS->value))
                ->get(),
        ]);
    }

    public function show(Booking $booking, ReturnService $service, PaymentService $payments): View
    {
        $booking->load('items.equipment', 'pickup.items', 'equipmentReturn.items.equipment', 'payments');
        $kondisiAwal = $booking->pickup?->items->keyBy('booking_item_id') ?? collect();

        return view('pengembalian.show', [
            'booking' => $booking,
            'return' => $booking->equipmentReturn,
            'kondisiAwal' => $kondisiAwal,
            'kondisiLabel' => config('camprent.kondisi_awal'),
            'tarif' => config('camprent.biaya_tambahan'),
            'tagihan' => $payments->tagihanAktif($booking),
            'alur' => AlurPosisi::pengembalian($booking),
        ]);
    }

    public function store(PengembalianRequest $request, Booking $booking, ReturnService $service): RedirectResponse
    {
        $return = $service->proses($booking, $request->validated(), $request->user());

        if ($return->biaya_tambahan > 0 && $request->input('pembayaran') === 'QRIS' && $return->fresh()->status_bayar === ReturnPaymentStatus::BELUM_LUNAS) {
            return redirect()->route('pembayaran.kasir', [$booking, 'tab' => 'qris'])
                ->with('success', 'Pengembalian tersimpan. Lanjutkan pembayaran biaya tambahan '.rupiah($return->biaya_tambahan).' lewat QRIS.');
        }

        return redirect()->route('pengembalian.show', $booking)->with('success', 'Pengembalian tersimpan. Pesanan '.$booking->kode_booking.' selesai.');
    }

    public function bayar(NominalRequest $request, Booking $booking, ReturnService $service): RedirectResponse
    {
        $service->bayarBiayaTunai($booking, (int) $request->validated('nominal'), $request->user());

        return back()->with('success', 'Pembayaran biaya tambahan dicatat.');
    }
}
