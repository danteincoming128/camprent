<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Models\BookingItem;
use App\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pemeriksaan ketersediaan peralatan (diagram Pemesanan, node A6 + decision D2).
 *
 * Stok tersedia = stok_total - stok_rusak - reserved
 * reserved = jumlah unit pada pemesanan yang belum DIBATALKAN/SELESAI dan
 *            rentang tanggalnya beririsan dengan rentang yang diminta.
 */
class AvailabilityService
{
    /** @return array<int,int> [equipment_id => unit yang sudah dipesan] */
    public function reservedMap(array $equipmentIds, string $mulai, string $selesai, ?int $kecualiBookingId = null): array
    {
        if ($equipmentIds === []) {
            return [];
        }

        return BookingItem::query()
            ->selectRaw('equipment_id, SUM(jumlah) as total')
            ->whereIn('equipment_id', $equipmentIds)
            ->whereHas('booking', fn (Builder $q) => $this->beririsan($q, $mulai, $selesai, $kecualiBookingId))
            ->groupBy('equipment_id')
            ->pluck('total', 'equipment_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * @param  Collection<int,Equipment>  $equipments
     * @return array<int,int> [equipment_id => unit tersedia]
     */
    public function tersediaMap(Collection $equipments, string $mulai, string $selesai, ?int $kecualiBookingId = null): array
    {
        $reserved = $this->reservedMap($equipments->pluck('id')->all(), $mulai, $selesai, $kecualiBookingId);

        return $equipments->mapWithKeys(fn (Equipment $e) => [
            $e->id => $e->aktif ? max(0, $e->stok_total - $e->stok_rusak - ($reserved[$e->id] ?? 0)) : 0,
        ])->all();
    }

    public function tersedia(Equipment $alat, string $mulai, string $selesai, ?int $kecualiBookingId = null): int
    {
        return $this->tersediaMap(collect([$alat]), $mulai, $selesai, $kecualiBookingId)[$alat->id] ?? 0;
    }

    /**
     * Periksa permintaan. Mengembalikan hasil per item + saran alternatif (node A8)
     * jika ada yang tidak cukup.
     *
     * @param  array<int,int>  $jumlahPerAlat  [equipment_id => jumlah]
     */
    public function periksa(array $jumlahPerAlat, string $mulai, string $selesai, ?int $kecualiBookingId = null): array
    {
        $equipments = Equipment::whereIn('id', array_keys($jumlahPerAlat))->get()->keyBy('id');
        $map = $this->tersediaMap($equipments, $mulai, $selesai, $kecualiBookingId);

        $items = [];
        $kekurangan = [];
        foreach ($jumlahPerAlat as $id => $jumlah) {
            $alat = $equipments->get($id);
            $tersedia = $map[$id] ?? 0;
            $cukup = $alat !== null && $tersedia >= $jumlah;
            $baris = [
                'equipment_id' => (int) $id,
                'nama' => $alat?->nama ?? 'Peralatan #'.$id,
                'emoji' => $alat?->emoji ?? '❔',
                'kategori' => $alat?->kategori,
                'diminta' => $jumlah,
                'tersedia' => $tersedia,
                'cukup' => $cukup,
            ];
            $items[] = $baris;
            if (! $cukup) {
                $kekurangan[] = $baris;
            }
        }

        return [
            'tersedia' => $kekurangan === [],
            'items' => $items,
            'kekurangan' => $kekurangan,
            'saran' => $kekurangan === [] ? null : $this->saran($kekurangan, $jumlahPerAlat, $mulai, $selesai, $kecualiBookingId),
        ];
    }

    /**
     * Node A8: "Memilih tanggal / jumlah / peralatan alternatif".
     */
    public function saran(array $kekurangan, array $jumlahPerAlat, string $mulai, string $selesai, ?int $kecualiBookingId = null): array
    {
        $saran = ['jumlah' => [], 'alat' => [], 'tanggal' => null];

        foreach ($kekurangan as $k) {
            if ($k['tersedia'] > 0) {
                $saran['jumlah'][] = [
                    'equipment_id' => $k['equipment_id'],
                    'nama' => $k['nama'],
                    'jumlah' => $k['tersedia'],
                ];
            }

            if ($k['kategori'] !== null) {
                $alternatif = Equipment::where('kategori', $k['kategori'])
                    ->where('id', '!=', $k['equipment_id'])
                    ->where('aktif', true)
                    ->orderBy('harga_sewa_per_hari')
                    ->get();
                $map = $this->tersediaMap($alternatif, $mulai, $selesai, $kecualiBookingId);
                foreach ($alternatif as $alt) {
                    $sudahDiminta = $jumlahPerAlat[$alt->id] ?? 0;
                    if (($map[$alt->id] ?? 0) - $sudahDiminta >= $k['diminta']) {
                        $saran['alat'][] = [
                            'ganti_dari' => $k['equipment_id'],
                            'ganti_dari_nama' => $k['nama'],
                            'equipment_id' => $alt->id,
                            'nama' => $alt->nama,
                            'emoji' => $alt->emoji,
                            'harga' => $alt->harga_sewa_per_hari,
                            'jumlah' => $k['diminta'],
                        ];
                    }
                }
            }
        }

        // Geser rentang tanggal (durasi sama) maksimal 30 hari ke depan.
        $awal = PricingService::tanggal($mulai);
        $akhir = PricingService::tanggal($selesai);
        $equipments = Equipment::whereIn('id', array_keys($jumlahPerAlat))->get();
        for ($geser = 1; $geser <= 30; $geser++) {
            $m = $awal->copy()->addDays($geser)->toDateString();
            $s = $akhir->copy()->addDays($geser)->toDateString();
            $map = $this->tersediaMap($equipments, $m, $s, $kecualiBookingId);
            $semuaCukup = collect($jumlahPerAlat)->every(fn ($jml, $id) => ($map[$id] ?? 0) >= $jml);
            if ($semuaCukup) {
                $saran['tanggal'] = ['mulai' => $m, 'selesai' => $s, 'geser_hari' => $geser];
                break;
            }
        }

        return $saran;
    }

    private function beririsan(Builder $q, string $mulai, string $selesai, ?int $kecualiBookingId): void
    {
        $q->whereIn('status', BookingStatus::aktif())
            ->whereDate('tanggal_ambil', '<=', $selesai)
            ->whereDate('tanggal_kembali', '>=', $mulai);

        if ($kecualiBookingId !== null) {
            $q->where('bookings.id', '!=', $kecualiBookingId);
        }
    }
}
