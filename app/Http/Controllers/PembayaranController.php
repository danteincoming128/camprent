<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnPaymentStatus;
use App\Http\Requests\NominalRequest;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\NetworkService;
use App\Services\PaymentService;
use App\Services\QrCodeService;
use App\Support\AlurPosisi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Use case 2 — Pembayaran Penyewaan (kasir Petugas). */
class PembayaranController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $q = strtoupper(trim((string) $request->query('q')));
        if ($q !== '') {
            $kode = str_starts_with($q, 'CR-') ? $q : 'CR-'.$q;
            $tepat = Booking::where('kode_booking', $kode)->first();
            if ($tepat) {
                return redirect()->route('pembayaran.kasir', $tepat);
            }
        }

        $tagihan = Booking::with('items.equipment', 'equipmentReturn')
            ->where(function ($w) {
                $w->whereIn('status', [BookingStatus::MENUNGGU_DP->value, BookingStatus::DP_TERVERIFIKASI->value])
                    ->orWhereHas('equipmentReturn', fn ($r) => $r->where('status_bayar', ReturnPaymentStatus::BELUM_LUNAS->value));
            })
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('kode_booking', 'like', "%{$q}%")
                ->orWhere('nama_pelanggan', 'like', "%{$q}%")))
            ->orderBy('tanggal_ambil')
            ->get();

        $verifikasi = Payment::with('booking')
            ->where('status', PaymentStatus::MENUNGGU_VERIFIKASI->value)
            ->latest('id')->get();

        $terakhir = Payment::with('booking')->where('status', PaymentStatus::BERHASIL->value)->latest('paid_at')->limit(8)->get();

        return view('pembayaran.index', compact('tagihan', 'verifikasi', 'terakhir', 'q'));
    }

    public function kasir(Request $request, Booking $booking, PaymentService $payments, NetworkService $network, QrCodeService $qr): View
    {
        $booking->load('items.equipment', 'payments.petugas', 'equipmentReturn', 'pickup');
        $tagihan = $payments->tagihanAktif($booking);

        $qrAktif = null;
        if ($tagihan) {
            $qrAktif = $booking->payments
                ->where('status', PaymentStatus::MENUNGGU)
                ->where('jenis', $tagihan['jenis'])
                ->filter(fn (Payment $p) => ! $p->isExpired())
                ->sortByDesc('id')->first();
        }
        $tertunda = $booking->payments->where('status', PaymentStatus::MENUNGGU_VERIFIKASI)->sortByDesc('id')->first();

        $qrUrl = $qrAktif ? $network->urlUntukPath($request, route('qris.show', $qrAktif->qris_token, false)) : null;

        return view('pembayaran.kasir', [
            'booking' => $booking,
            'tagihan' => $tagihan,
            'qrAktif' => $qrAktif,
            'qrUrl' => $qrUrl,
            'qrSvg' => $qrUrl ? $qr->svg($qrUrl) : null,
            'tertunda' => $tertunda,
            'riwayat' => $booking->payments->sortByDesc('id')->values(),
            'jaringan' => $network->analisis($request),
            'tab' => in_array($request->query('tab'), ['qris', 'tunai', 'cadangan'], true) ? $request->query('tab') : 'qris',
            'alur' => AlurPosisi::pembayaran($booking, $tagihan, $qrAktif, $tertunda),
        ]);
    }

    public function buatQris(Request $request, Booking $booking, PaymentService $payments): RedirectResponse
    {
        $payment = $payments->buatQris($booking, $request->user());

        return redirect()->route('pembayaran.kasir', [$booking, 'tab' => 'qris'])
            ->with('success', 'QR '.strtolower($payment->jenis->label()).' '.rupiah($payment->nominal_tagihan).' siap dipindai.');
    }

    /** Polling tiap 2 detik dari layar kasir. */
    public function status(Payment $payment, PaymentService $payments): JsonResponse
    {
        return response()->json($payments->payload($payments->segarkanStatus($payment)));
    }

    public function tunai(NominalRequest $request, Booking $booking, PaymentService $payments): RedirectResponse
    {
        $payment = $payments->bayarTunai($booking, (int) $request->validated('nominal'), $request->user(), $request->validated('catatan'));

        return redirect()->route('pembayaran.kasir', [$booking, 'tab' => 'tunai'])->with(
            $payment->status === PaymentStatus::BERHASIL ? 'success' : 'warning',
            $payment->status === PaymentStatus::BERHASIL
                ? 'Pembayaran tunai '.rupiah($payment->nominal_dibayar).' tercatat dan terverifikasi.'
                : 'Nominal '.rupiah($payment->nominal_dibayar).' tidak sama dengan tagihan '.rupiah($payment->nominal_tagihan).'. Status: Menunggu verifikasi.'
        );
    }

    public function koreksi(NominalRequest $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $hasil = $payments->koreksi($payment, (int) $request->validated('nominal'), $request->user(), $request->validated('catatan'));

        return redirect()->route('pembayaran.kasir', [$payment->booking, 'tab' => 'tunai'])->with(
            $hasil->status === PaymentStatus::BERHASIL ? 'success' : 'warning',
            $hasil->status === PaymentStatus::BERHASIL
                ? 'Pencatatan diperbaiki. Pembayaran terverifikasi.'
                : 'Nominal koreksi masih berbeda dari tagihan. Status tetap menunggu verifikasi.'
        );
    }

    public function tolak(Request $request, Payment $payment, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['nullable', 'string', 'max:200']]);
        $payments->tolak($payment, $request->user(), $data['alasan'] ?? null);

        return redirect()->route('pembayaran.kasir', [$payment->booking, 'tab' => 'tunai'])
            ->with('warning', 'Pembayaran ditolak. Minta pelanggan membayar ulang dengan nominal yang benar.');
    }

    public function cadangan(Request $request, Booking $booking, PaymentService $payments): RedirectResponse
    {
        $hasil = $payments->tandaiDpBerhasil($booking, 'Petugas '.$request->user()->name, $request->user());

        return redirect()->route('pembayaran.kasir', [$booking, 'tab' => 'cadangan'])->with('success', $hasil['sudah']
            ? 'DP sudah terverifikasi sebelumnya — tidak ada perubahan (aksi idempotent).'
            : 'DP ditandai berhasil lewat tombol cadangan.');
    }
}
