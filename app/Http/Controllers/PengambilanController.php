<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Http\Requests\NominalRequest;
use App\Models\Booking;
use App\Models\Equipment;
use App\Services\AvailabilityService;
use App\Services\PickupService;
use App\Support\AlurPosisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Use case 3 — Pengambilan Peralatan. */
class PengambilanController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $q = strtoupper(trim((string) $request->query('q')));
        if ($q !== '') {
            $booking = Booking::where('kode_booking', str_starts_with($q, 'CR-') ? $q : 'CR-'.$q)->first();
            if ($booking) {
                return redirect()->route('pengambilan.show', $booking);
            }
        }

        $hariIni = today()->toDateString();
        $belumDiambil = [BookingStatus::MENUNGGU_DP->value, BookingStatus::DP_TERVERIFIKASI->value, BookingStatus::LUNAS->value];
        $basis = fn () => Booking::with('items.equipment', 'pickup')->whereIn('status', $belumDiambil);

        return view('pengambilan.index', [
            'q' => $q,
            'hariIni' => $basis()->whereDate('tanggal_ambil', $hariIni)->orderBy('kode_booking')->get(),
            'terlambat' => $basis()->whereDate('tanggal_ambil', '<', $hariIni)->orderBy('tanggal_ambil')->get(),
            'mendatang' => $basis()->whereDate('tanggal_ambil', '>', $hariIni)->orderBy('tanggal_ambil')->limit(20)->get(),
            'diserahkan' => Booking::with('pickup')->where('status', BookingStatus::SEDANG_DISEWA->value)
                ->whereHas('pickup', fn ($p) => $p->whereDate('diserahkan_at', $hariIni))->get(),
        ]);
    }

    public function show(Request $request, Booking $booking, PickupService $service, AvailabilityService $availability): View
    {
        $pickup = $service->buka($booking, $request->user());
        $booking->load('items.equipment', 'payments', 'pickup.items.equipment', 'pickup.events.user');
        $pickup = $booking->pickup;

        // Pilihan pengganti untuk item tidak layak (R2).
        $pengganti = [];
        foreach ($pickup?->masalah ?? [] as $m) {
            $asal = Equipment::find($m['equipment_id']);
            if (! $asal) {
                continue;
            }
            $kandidat = Equipment::where('kategori', $asal->kategori)->where('aktif', true)->where('id', '!=', $asal->id)->get();
            $map = $availability->tersediaMap($kandidat, $booking->tanggal_ambil->toDateString(), $booking->tanggal_kembali->toDateString(), $booking->id);
            $pengganti[$m['booking_item_id']] = [
                'unit_lain' => max(0, $availability->tersedia($asal, $booking->tanggal_ambil->toDateString(), $booking->tanggal_kembali->toDateString(), $booking->id) - $m['tidak_layak']),
                'alat' => $kandidat->map(fn ($e) => ['id' => $e->id, 'nama' => $e->emoji.' '.$e->nama, 'harga' => $e->harga_sewa_per_hari, 'tersedia' => $map[$e->id] ?? 0])
                    ->filter(fn ($e) => $e['tersedia'] >= $m['tidak_layak'])->values()->all(),
            ];
        }

        return view('pengambilan.show', [
            'booking' => $booking,
            'pickup' => $pickup,
            'memenuhi' => $service->pembayaranMemenuhi($booking),
            'pengganti' => $pengganti,
            'kondisiOpsi' => config('camprent.kondisi_awal'),
            'alur' => AlurPosisi::pengambilan($booking, $pickup),
        ]);
    }

    public function tunda(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:300']]);
        $service->tunda($booking, $request->user(), $data['catatan'] ?? null);

        return back()->with('warning', 'Penyerahan ditunda sampai DP diverifikasi. Arahkan pelanggan ke kasir pembayaran.');
    }

    public function siapkan(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $data = $request->validate([
            'items' => ['required', 'array'],
            'items.*.layak' => ['required', 'integer', 'min:0'],
            'items.*.kondisi' => ['nullable', 'string', 'in:'.implode(',', array_keys(config('camprent.kondisi_awal')))],
            'items.*.catatan' => ['nullable', 'string', 'max:200'],
        ]);
        $hasil = $service->siapkan($booking, $data['items'], $request->user());

        return back()->with(
            $hasil['layak'] ? 'success' : 'warning',
            $hasil['layak']
                ? 'Peralatan lengkap & layak. Kondisi awal tercatat — menunggu pelanggan datang.'
                : 'Ada peralatan tidak layak. Beri tahu pelanggan dan pilih pengganti/penyesuaian.'
        );
    }

    public function sesuaikan(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $data = $request->validate([
            'setuju' => ['accepted'],
            'penyesuaian' => ['required', 'array'],
            'penyesuaian.*.aksi' => ['required', 'in:ganti_unit,ganti_alat,kurangi'],
            'penyesuaian.*.equipment_id' => ['nullable', 'integer'],
        ], ['setuju.accepted' => 'Centang bahwa pelanggan setuju dengan perubahan pesanan.']);

        $service->sesuaikan($booking, $data['penyesuaian'], $request->user());

        return back()->with('success', 'Rincian pesanan diperbarui. Siapkan ulang peralatan sesuai daftar baru.');
    }

    public function tidakDatang(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $data = $request->validate([
            'jadwal_baru' => ['required', 'date', 'after:now'],
            'catatan' => ['nullable', 'string', 'max:300'],
        ]);
        $service->tidakDatang($booking, $data['jadwal_baru'], $request->user(), $data['catatan'] ?? null);

        return back()->with('warning', 'Ketidakhadiran dicatat dan jadwal baru disimpan.');
    }

    public function datang(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $request->validate(['diperiksa' => ['accepted']], ['diperiksa.accepted' => 'Centang bahwa pelanggan sudah memeriksa kesesuaian peralatan.']);
        $service->datang($booking, $request->user());

        return back()->with('success', 'Pelanggan datang dan sudah memeriksa peralatan.');
    }

    public function pelunasan(NominalRequest $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $payment = $service->pelunasanTunai($booking, (int) $request->validated('nominal'), $request->user());

        return back()->with(
            $payment->status->value === 'BERHASIL' ? 'success' : 'warning',
            $payment->status->value === 'BERHASIL'
                ? 'Pelunasan '.rupiah($payment->nominal_dibayar).' terverifikasi.'
                : 'Nominal tidak sama dengan sisa tagihan — menunggu verifikasi di kasir.'
        );
    }

    public function serahkan(Request $request, Booking $booking, PickupService $service): RedirectResponse
    {
        $request->validate(['diterima' => ['accepted']], ['diterima.accepted' => 'Centang bahwa pelanggan sudah menerima peralatan.']);
        $service->serahkan($booking, $request->user());

        return back()->with('success', 'Peralatan diserahkan. Status pesanan: Sedang Disewa.');
    }
}
