<?php

namespace App\Http\Controllers;

use App\Enums\ReportType;
use App\Http\Requests\LaporanRequest;
use App\Models\Report;
use App\Services\ReportService;
use App\Support\AlurPosisi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/** Use case 5 — Pelaporan Penyewaan (sisi Petugas). */
class PelaporanController extends Controller
{
    public function index(Request $request, ReportService $service): View
    {
        $data = null;
        $errors = null;
        $input = [
            'jenis' => $request->query('jenis', ReportType::PENYEWAAN->value),
            'mulai' => $request->query('mulai', today()->subDays(29)->toDateString()),
            'selesai' => $request->query('selesai', today()->toDateString()),
        ];

        if ($request->filled('jenis')) {
            $v = Validator::make($input, (new LaporanRequest)->rules());
            if ($v->fails()) {
                $errors = $v->errors();
            } else {
                $data = $service->generate(ReportType::from($input['jenis']), $input['mulai'], $input['selesai']);
            }
        }

        return view('pelaporan.index', [
            'data' => $data,
            'input' => $input,
            'jenisOpsi' => ReportType::cases(),
            'validasi' => $errors,
            'alur' => AlurPosisi::pelaporan($data),
            'terkirim' => Report::latest('id')->limit(5)->get(),
        ]);
    }

    public function serahkan(LaporanRequest $request, ReportService $service): RedirectResponse
    {
        $report = $service->serahkan($request->jenis(), $request->validated('mulai'), $request->validated('selesai'), $request->user(), $request->validated('catatan'));

        return redirect()->route('pelaporan.riwayat')
            ->with('success', $report->jenis->label().' periode '.$report->ringkasan['periode_label'].' sudah diserahkan ke Pemilik.');
    }

    public function csv(LaporanRequest $request, ReportService $service): Response
    {
        $data = $service->generate($request->jenis(), $request->validated('mulai'), $request->validated('selesai'));

        return $this->unduh($service->csv($data), $data);
    }

    public function riwayat(): View
    {
        return view('pelaporan.riwayat', ['reports' => Report::with('pembuat')->latest('id')->paginate(15)]);
    }

    public static function unduh(string $csv, array $data): Response
    {
        $nama = 'laporan-'.strtolower($data['jenis']).'-'.$data['mulai'].'_'.$data['selesai'].'.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$nama.'"',
        ]);
    }
}
