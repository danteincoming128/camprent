<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\AlurException;
use App\Exceptions\StokTidakCukupException;
use App\Models\Booking;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Use case 1 — Pemesanan Penyewaan.
 * Diagram: A6 periksa ketersediaan -> D2 -> A9 hitung biaya -> A12/A13 simpan -> A14 konfirmasi + info DP.
 */
class BookingService
{
    private const ALFABET_KODE = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PricingService $pricing,
    ) {}

    /**
     * Gabungkan baris item (equipment_id yang sama dijumlahkan, jumlah <= 0 dibuang).
     *
     * @param  array<int, array{equipment_id:int|string, jumlah:int|string}>  $items
     * @return array<int,int>
     */
    public static function normalisasiItem(array $items): array
    {
        $hasil = [];
        foreach ($items as $item) {
            $id = (int) ($item['equipment_id'] ?? 0);
            $jumlah = (int) ($item['jumlah'] ?? 0);
            if ($id > 0 && $jumlah > 0) {
                $hasil[$id] = ($hasil[$id] ?? 0) + $jumlah;
            }
        }
        ksort($hasil);

        return $hasil;
    }

    /**
     * Cek ketersediaan + hitung biaya tanpa menyimpan (dipakai wizard langkah "Cek & Rincian").
     */
    public function pratinjau(array $data): array
    {
        $jumlah = self::normalisasiItem($data['items'] ?? []);
        $mulai = PricingService::tanggal($data['tanggal_ambil'])->toDateString();
        $selesai = PricingService::tanggal($data['tanggal_kembali'])->toDateString();

        $cek = $this->availability->periksa($jumlah, $mulai, $selesai);
        $equipments = Equipment::whereIn('id', array_keys($jumlah))->get()->keyBy('id');
        $rincian = $this->pricing->rincian($jumlah, $equipments, $mulai, $selesai);

        return $cek + ['rincian' => $rincian];
    }

    public function buat(array $data, string $sumber, ?User $petugas = null): Booking
    {
        $jumlah = self::normalisasiItem($data['items'] ?? []);
        if ($jumlah === []) {
            throw new AlurException('Pilih minimal satu peralatan.', 'A4');
        }

        $mulai = PricingService::tanggal($data['tanggal_ambil'])->toDateString();
        $selesai = PricingService::tanggal($data['tanggal_kembali'])->toDateString();

        return DB::transaction(function () use ($data, $jumlah, $mulai, $selesai, $sumber, $petugas) {
            // Kunci baris peralatan agar dua pemesanan bersamaan tidak mengambil stok yang sama.
            $equipments = Equipment::whereIn('id', array_keys($jumlah))->lockForUpdate()->get()->keyBy('id');

            $cek = $this->availability->periksa($jumlah, $mulai, $selesai);
            if (! $cek['tersedia']) {
                throw new StokTidakCukupException($cek['kekurangan']);
            }

            $rincian = $this->pricing->rincian($jumlah, $equipments, $mulai, $selesai);

            $booking = Booking::create([
                'kode_booking' => $this->kodeBaru(),
                'nama_pelanggan' => trim($data['nama_pelanggan']),
                'no_hp' => trim($data['no_hp']),
                'email' => $data['email'] ?? null,
                'catatan' => $data['catatan'] ?? null,
                'tanggal_ambil' => $mulai,
                'tanggal_kembali' => $selesai,
                'lama_sewa' => $rincian['lama_sewa'],
                'total_biaya' => $rincian['total'],
                'dp' => $rincian['dp'],
                'total_dibayar' => 0,
                'status' => BookingStatus::MENUNGGU_DP,
                'sumber' => $sumber,
                'dibuat_oleh' => $petugas?->id,
            ]);

            foreach ($rincian['items'] as $baris) {
                $booking->items()->create([
                    'equipment_id' => $baris['equipment_id'],
                    'jumlah' => $baris['jumlah'],
                    'harga_per_hari' => $baris['harga_per_hari'],
                    'subtotal' => $baris['subtotal'],
                ]);
            }

            return $booking->load('items.equipment');
        });
    }

    /** Pemesanan tidak dilanjutkan (hanya sebelum DP dibayar). */
    public function batalkan(Booking $booking, string $alasan): Booking
    {
        return DB::transaction(function () use ($booking, $alasan) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== BookingStatus::MENUNGGU_DP) {
                throw new AlurException('Hanya pesanan berstatus "Menunggu DP" yang dapat dibatalkan.');
            }
            $booking->update([
                'status' => BookingStatus::DIBATALKAN,
                'alasan_batal' => $alasan,
                'dibatalkan_at' => now(),
            ]);

            return $booking;
        });
    }

    public function kodeBaru(): string
    {
        do {
            $acak = '';
            for ($i = 0; $i < 6; $i++) {
                $acak .= self::ALFABET_KODE[random_int(0, strlen(self::ALFABET_KODE) - 1)];
            }
            $kode = 'CR-'.$acak;
        } while (Booking::where('kode_booking', $kode)->exists());

        return $kode;
    }
}
