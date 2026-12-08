<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Halaman simulasi QRIS yang dibuka di ponsel pelanggan setelah scan QR.
 * BUKAN payment gateway — hanya tombol konfirmasi untuk keperluan demo.
 */
class QrisController extends Controller
{
    public function show(string $token, PaymentService $payments): View
    {
        $payment = Payment::with('booking.items.equipment')->where('qris_token', $token)->firstOrFail();

        return view('publik.qris', ['payment' => $payments->segarkanStatus($payment)]);
    }

    public function bayar(string $token, PaymentService $payments): RedirectResponse
    {
        $payments->konfirmasiQris($token);

        return redirect()->route('qris.show', $token)->with('success', 'Pembayaran berhasil dikirim (simulasi).');
    }

    public function status(string $token, PaymentService $payments): JsonResponse
    {
        $payment = Payment::where('qris_token', $token)->firstOrFail();

        return response()->json($payments->payload($payments->segarkanStatus($payment)));
    }
}
