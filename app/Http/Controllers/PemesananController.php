<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\BookingRequest;
use App\Models\Booking;
use App\Models\Equipment;
use App\Services\AvailabilityService;
use App\Services\BookingService;
use App\Services\PaymentService;
use App\Services\PricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Use case 1 — Pemesanan Penyewaan (sisi Petugas). */
class PemesananController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q'));
        $status = $request->query('status');

        $bookings = Booking::with('items.equipment')
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('kode_booking', 'like', "%{$q}%")
                ->orWhere('nama_pelanggan', 'like', "%{$q}%")
                ->orWhere('no_hp', 'like', "%{$q}%")))
            ->when(is_string($status) && BookingStatus::tryFrom($status), fn ($query) => $query->where('status', $status))
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('pemesanan.index', compact('bookings', 'q', 'status'));
    }

    public function create(PricingService $pricing): View
    {
        return view('pemesanan.create', [
            'mode' => 'petugas',
            'equipments' => Equipment::where('aktif', true)->orderBy('kategori')->orderBy('harga_sewa_per_hari')->get(),
            'dpPersen' => $pricing->dpPersen(),
            'actionUrl' => route('pemesanan.store'),
        ]);
    }

    /** Langkah "Cek & Rincian" wizard (AJAX). D1 lewat validasi, D2 + A9 di service. */
    public function cek(BookingRequest $request, BookingService $service): JsonResponse
    {
        return response()->json($service->pratinjau($request->validated()));
    }

    /** Stok tersedia per peralatan untuk rentang tanggal (AJAX, untuk kartu peralatan). */
    public function ketersediaan(Request $request, AvailabilityService $availability): JsonResponse
    {
        $data = $request->validate([
            'mulai' => ['required', 'date_format:Y-m-d'],
            'selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:mulai'],
        ]);

        $equipments = Equipment::where('aktif', true)->get();

        return response()->json([
            'tersedia' => $availability->tersediaMap($equipments, $data['mulai'], $data['selesai']),
        ]);
    }

    public function store(BookingRequest $request, BookingService $service): RedirectResponse
    {
        $booking = $service->buat($request->validated(), 'PETUGAS', $request->user());

        return redirect()->route('pemesanan.show', $booking)
            ->with('success', 'Pemesanan '.$booking->kode_booking.' tersimpan. Sampaikan konfirmasi dan info DP kepada pelanggan.');
    }

    public function show(Booking $booking, PaymentService $payments): View
    {
        $booking->load('items.equipment', 'pickup', 'equipmentReturn', 'pembuat', 'payments');

        return view('pemesanan.show', [
            'booking' => $booking,
            'tagihan' => $payments->tagihanAktif($booking),
            'alur' => $booking->status === BookingStatus::MENUNGGU_DP ? ['A13', 'A14'] : ['A14'],
        ]);
    }

    public function batal(Request $request, Booking $booking, BookingService $service): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:200']]);
        $service->batalkan($booking, $data['alasan']);

        return back()->with('success', 'Pemesanan '.$booking->kode_booking.' dibatalkan (tidak dilanjutkan).');
    }
}
