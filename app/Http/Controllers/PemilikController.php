<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Enums\ReportStatus;
use App\Models\Booking;
use App\Models\Report;
use App\Services\PaymentService;
use App\Services\ReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Aktor Pemilik: kotak masuk laporan (read-only) + tombol cadangan DP. */
class PemilikController extends Controller
{
    public function laporan(): View
    {
        return view('pemilik.laporan-index', [
            'reports' => Report::with('pembuat')->latest('diserahkan_at')->paginate(15),
            'baru' => Report::where('status', ReportStatus::DISERAHKAN->value)->count(),
        ]);
    }

    /** A8: Pemilik membuka dan memeriksa laporan. */
    public function laporanShow(Report $report): View
    {
        if ($report->status === ReportStatus::DISERAHKAN) {
            $report->update(['status' => ReportStatus::DIBACA, 'dibaca_at' => now()]);
        }

        return view('pemilik.laporan-show', ['report' => $report->load('pembuat'), 'data' => $report->ringkasan]);
    }

    public function laporanCsv(Report $report, ReportService $service): Response
    {
        return PelaporanController::unduh($service->csv($report->ringkasan), $report->ringkasan);
    }

    public function cadangan(Request $request): View
    {
        $q = trim((string) $request->query('q'));

        return view('pemilik.cadangan', [
            'q' => $q,
            'bookings' => Booking::with('items.equipment')
                ->where('status', BookingStatus::MENUNGGU_DP->value)
                ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('kode_booking', 'like', "%{$q}%")->orWhere('nama_pelanggan', 'like', "%{$q}%")))
                ->orderBy('tanggal_ambil')->get(),
        ]);
    }

    public function cadanganStore(Request $request, Booking $booking, PaymentService $payments): RedirectResponse
    {
        $hasil = $payments->tandaiDpBerhasil($booking, 'Pemilik '.$request->user()->name, $request->user());

        return back()->with('success', $hasil['sudah']
            ? 'DP '.$booking->kode_booking.' sudah terverifikasi sebelumnya — tidak ada perubahan.'
            : 'DP '.$booking->kode_booking.' ditandai berhasil (cadangan).');
    }
}
