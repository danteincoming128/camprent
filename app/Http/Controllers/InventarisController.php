<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Exceptions\AlurException;
use App\Models\BookingItem;
use App\Models\Equipment;
use App\Services\AvailabilityService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Status peralatan: tersedia, sedang disewa, perlu diperbaiki. */
class InventarisController extends Controller
{
    public function index(AvailabilityService $availability): View
    {
        $equipments = Equipment::orderBy('kategori')->orderBy('nama')->get();
        $hariIni = today()->toDateString();
        $tersedia = $availability->tersediaMap($equipments, $hariIni, $hariIni);
        $disewa = BookingItem::selectRaw('equipment_id, SUM(jumlah) as total')
            ->whereHas('booking', fn ($q) => $q->where('status', BookingStatus::SEDANG_DISEWA->value))
            ->groupBy('equipment_id')->pluck('total', 'equipment_id');

        return view('inventaris.index', compact('equipments', 'tersedia', 'disewa'));
    }

    /** Unit "Perlu Diperbaiki" selesai diperbaiki -> kembali "Tersedia". */
    public function perbaiki(Request $request, Equipment $equipment): RedirectResponse
    {
        $data = $request->validate(['jumlah' => ['required', 'integer', 'min:1']]);

        DB::transaction(function () use ($equipment, $data) {
            $alat = Equipment::whereKey($equipment->id)->lockForUpdate()->firstOrFail();
            if ($data['jumlah'] > $alat->stok_rusak) {
                throw new AlurException('Jumlah melebihi unit yang perlu diperbaiki ('.$alat->stok_rusak.').');
            }
            $alat->decrement('stok_rusak', $data['jumlah']);
        });

        return back()->with('success', $data['jumlah'].' unit '.$equipment->nama.' kembali tersedia.');
    }
}
