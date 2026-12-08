<?php

namespace App\Services;

use App\Models\Equipment;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Perhitungan biaya sewa (diagram Pemesanan, node A9:
 * "Menghitung total biaya berdasarkan jenis, jumlah, harga sewa, dan lama sewa").
 */
class PricingService
{
    public static function tanggal(CarbonInterface|string $tanggal): Carbon
    {
        return Carbon::parse($tanggal instanceof CarbonInterface ? $tanggal->format('Y-m-d') : $tanggal)->startOfDay();
    }

    /** Lama sewa dalam hari (minimal 1 hari). Ambil 10, kembali 12 = 2 hari. */
    public function lamaSewa(CarbonInterface|string $ambil, CarbonInterface|string $kembali): int
    {
        return max(1, (int) self::tanggal($ambil)->diffInDays(self::tanggal($kembali), false));
    }

    public function dpPersen(): int
    {
        return (int) config('camprent.dp_persen', 30);
    }

    public function dp(int $total): int
    {
        return (int) round($total * $this->dpPersen() / 100);
    }

    /**
     * @param  array<int,int>  $jumlahPerAlat  [equipment_id => jumlah]
     * @param  Collection<int,Equipment>  $equipments  di-key berdasarkan id
     */
    public function rincian(array $jumlahPerAlat, Collection $equipments, CarbonInterface|string $ambil, CarbonInterface|string $kembali): array
    {
        $lama = $this->lamaSewa($ambil, $kembali);
        $baris = [];
        $total = 0;

        foreach ($jumlahPerAlat as $id => $jumlah) {
            /** @var Equipment $alat */
            $alat = $equipments->get($id);
            $subtotal = $alat->harga_sewa_per_hari * $jumlah * $lama;
            $total += $subtotal;
            $baris[] = [
                'equipment_id' => $alat->id,
                'nama' => $alat->nama,
                'emoji' => $alat->emoji,
                'jumlah' => $jumlah,
                'harga_per_hari' => $alat->harga_sewa_per_hari,
                'subtotal' => $subtotal,
            ];
        }

        $dp = $this->dp($total);

        return [
            'lama_sewa' => $lama,
            'items' => $baris,
            'total' => $total,
            'dp' => $dp,
            'dp_persen' => $this->dpPersen(),
            'sisa' => $total - $dp,
        ];
    }
}
