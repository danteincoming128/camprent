<?php

namespace App\Http\Controllers;

use App\Services\NetworkService;
use App\Services\QrCodeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Halaman cek jaringan: memastikan QR berisi alamat yang bisa dibuka dari ponsel. */
class JaringanController extends Controller
{
    public function index(Request $request, NetworkService $network, QrCodeService $qr): View
    {
        $info = $network->analisis($request);
        $pingUrl = $network->urlUntukPath($request, route('jaringan.ping', [], false));

        return view('pembayaran.jaringan', [
            'info' => $info,
            'pingUrl' => $pingUrl,
            'pingSvg' => $qr->svg($pingUrl, 220),
        ]);
    }

    public function simpan(Request $request, NetworkService $network): RedirectResponse
    {
        $data = $request->validate(['url' => ['nullable', 'url', 'max:200']]);
        $network->simpanPilihan($data['url'] ?? null);

        return back()->with('success', empty($data['url'])
            ? 'Pilihan dihapus. Alamat QR kembali dideteksi otomatis.'
            : 'Alamat QR disetel ke '.$data['url'].'.');
    }

    public function ping(Request $request): View
    {
        return view('publik.ping', ['ip' => $request->ip(), 'waktu' => now()]);
    }
}
