<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\ReturnPaymentStatus;
use App\Exceptions\AlurException;
use App\Models\Booking;
use App\Models\Equipment;
use App\Models\EquipmentReturn;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Use case 4 — Pengembalian Peralatan.
 *
 * Diagram:
 *  A1 pelanggan mengembalikan -> A2 buka data & periksa jumlah -> D1 jumlah sesuai?
 *     [Tidak Sesuai] -> R1 catat kekurangan & konfirmasi -> M1
 *  [Sesuai] -> M1 -> A3 periksa kondisi -> A4 catat baik/rusak/hilang -> D2 ada kerusakan/kehilangan?
 *     [Ada] -> A5 hitung biaya -> A6 pelanggan bayar -> D3 sudah dibayar?
 *          [Belum Dibayar] -> R2 catat belum lunas -> M2
 *          [Sudah Dibayar] -> A7 verifikasi & catat pembayaran -> M2
 *     [Tidak Ada] -> M2
 *  M2 -> D4 layak? [Tidak Layak] -> R3 status "Perlu Diperbaiki" ; [Layak] -> A8 "Tersedia" -> M3
 *  M3 -> A9 simpan data pengembalian & status akhir peralatan.
 */
class ReturnService
{
    public function __construct(private readonly PaymentService $payments) {}

    /** Biaya default (A5). Petugas tetap boleh mengubah nominalnya. */
    public function biayaDefault(Equipment $alat, int $rusak, int $hilang): int
    {
        $cfg = config('camprent.biaya_tambahan');

        return $alat->harga_sewa_per_hari * ($rusak * (int) $cfg['rusak_kali_harga_harian'] + $hilang * (int) $cfg['hilang_kali_harga_harian']);
    }

    /**
     * @param  array{
     *   items: array<int, array{kembali:int|string, rusak:int|string, biaya?:int|string|null, catatan?:string|null}>,
     *   konfirmasi_selisih?: bool|string|null,
     *   catatan_selisih?: string|null,
     *   pembayaran?: string|null,
     *   nominal_bayar?: int|string|null,
     *   catatan?: string|null
     * }  $input  items di-key booking_item_id
     */
    public function proses(Booking $booking, array $input, ?User $petugas): EquipmentReturn
    {
        return DB::transaction(function () use ($booking, $input, $petugas) {
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if ($booking->status !== BookingStatus::SEDANG_DISEWA) {
                throw new AlurException('Pengembalian hanya untuk pesanan berstatus "Sedang Disewa" (sekarang: '.$booking->status->label().').', 'A2');
            }
            if ($booking->equipmentReturn()->exists()) {
                throw new AlurException('Pengembalian untuk pesanan ini sudah dicatat.');
            }

            $booking->load('items.equipment', 'pickup.items');
            $kondisiAwal = $booking->pickup?->items->keyBy('booking_item_id') ?? collect();

            // A2 + D1: bandingkan jumlah kembali dengan daftar sewa.
            $baris = [];
            $jumlahSesuai = true;
            $adaMasalah = false;
            foreach ($booking->items as $item) {
                $in = $input['items'][$item->id] ?? [];
                $kembali = (int) ($in['kembali'] ?? $item->jumlah);
                $rusak = (int) ($in['rusak'] ?? 0);
                if ($kembali < 0 || $kembali > $item->jumlah) {
                    throw new AlurException('Jumlah kembali '.$item->equipment->nama.' harus 0 – '.$item->jumlah.'.', 'A2');
                }
                if ($rusak < 0 || $rusak > $kembali) {
                    throw new AlurException('Jumlah rusak '.$item->equipment->nama.' tidak boleh melebihi jumlah yang kembali.', 'A4');
                }
                $hilang = $item->jumlah - $kembali;
                if ($hilang > 0) {
                    $jumlahSesuai = false;
                }
                if ($rusak > 0 || $hilang > 0) {
                    $adaMasalah = true;
                }

                // A5: biaya bisa diedit Petugas; kosong = pakai rumus default.
                $biayaInput = $in['biaya'] ?? null;
                $biaya = ($rusak + $hilang) === 0
                    ? 0
                    : (($biayaInput === null || $biayaInput === '') ? $this->biayaDefault($item->equipment, $rusak, $hilang) : max(0, (int) $biayaInput));

                $baris[] = compact('item', 'kembali', 'rusak', 'hilang', 'biaya') + [
                    'catatan' => $in['catatan'] ?? null,
                    'kondisi_awal' => $kondisiAwal->get($item->id)?->kondisi_awal,
                ];
            }

            $konfirmasi = filter_var($input['konfirmasi_selisih'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (! $jumlahSesuai && ! $konfirmasi) {
                throw new AlurException('Jumlah peralatan tidak sesuai daftar sewa. Catat kekurangan dan centang konfirmasi bahwa perbedaan sudah disampaikan ke pelanggan.', 'R1');
            }

            $totalBiaya = array_sum(array_column($baris, 'biaya'));

            $return = EquipmentReturn::create([
                'booking_id' => $booking->id,
                'petugas_id' => $petugas?->id,
                'jumlah_sesuai' => $jumlahSesuai,
                'catatan_selisih' => $jumlahSesuai ? null : ($input['catatan_selisih'] ?? 'Kekurangan dikonfirmasi ke pelanggan.'),
                'biaya_tambahan' => $totalBiaya,
                'biaya_dibayar' => 0,
                'status_bayar' => $totalBiaya > 0 ? ReturnPaymentStatus::BELUM_LUNAS : ReturnPaymentStatus::TIDAK_ADA,
                'catatan' => $input['catatan'] ?? null,
                'dikembalikan_at' => now(),
            ]);

            foreach ($baris as $b) {
                $return->items()->create([
                    'booking_item_id' => $b['item']->id,
                    'equipment_id' => $b['item']->equipment_id,
                    'jumlah_disewa' => $b['item']->jumlah,
                    'jumlah_kembali' => $b['kembali'],
                    'jumlah_baik' => $b['kembali'] - $b['rusak'],
                    'jumlah_rusak' => $b['rusak'],
                    'jumlah_hilang' => $b['hilang'],
                    'kondisi_awal' => $b['kondisi_awal'],
                    'biaya' => $b['biaya'],
                    'catatan' => $b['catatan'],
                ]);

                // D4: unit rusak -> R3 "Perlu Diperbaiki" (stok_rusak); unit hilang -> stok_total berkurang.
                // Unit baik otomatis "Tersedia" (A8) karena pesanan menjadi SELESAI.
                if ($b['rusak'] > 0 || $b['hilang'] > 0) {
                    $alat = Equipment::whereKey($b['item']->equipment_id)->lockForUpdate()->firstOrFail();
                    $alat->stok_total = max(0, $alat->stok_total - $b['hilang']);
                    $alat->stok_rusak = min($alat->stok_total, $alat->stok_rusak + $b['rusak']);
                    $alat->save();
                }
            }

            $booking->update(['status' => BookingStatus::SELESAI]);

            // D3: pembayaran biaya tambahan.
            if ($totalBiaya > 0 && ($input['pembayaran'] ?? 'BELUM') === 'TUNAI') {
                $nominal = (int) ($input['nominal_bayar'] ?? $totalBiaya);
                $this->payments->bayarTunai($booking->fresh(), $nominal, $petugas, 'Biaya tambahan saat pengembalian.');
            }

            return $return->fresh(['items.equipment', 'booking']);
        });
    }

    /** Pelunasan biaya tambahan yang tertunda (dari cabang R2) secara tunai. */
    public function bayarBiayaTunai(Booking $booking, int $nominal, ?User $petugas): void
    {
        $this->payments->bayarTunai($booking, $nominal, $petugas, 'Pelunasan biaya tambahan.');
    }
}
