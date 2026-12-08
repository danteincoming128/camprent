<?php

namespace App\Support;

use App\Enums\BookingStatus;
use App\Enums\PickupStatus;
use App\Enums\ReturnPaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\Pickup;

/**
 * Memetakan keadaan layar operasional ke node activity diagram (id mxCell di file .drawio).
 * Node ini di-highlight saat tombol "Lihat Diagram Alur" dibuka.
 */
class AlurPosisi
{
    public static function pembayaran(Booking $booking, ?array $tagihan, ?Payment $qrAktif, ?Payment $tertunda): array
    {
        return match (true) {
            $tertunda !== null => ['D2', 'R2', 'R1'],
            $qrAktif !== null => ['A2', 'A3', 'D1'],
            $tagihan !== null => ['A1', 'M1'],
            default => ['A7', 'A8', 'A9'],
        };
    }

    public static function pengambilan(Booking $booking, ?Pickup $pickup): array
    {
        if (! $booking->isStatus(BookingStatus::DP_TERVERIFIKASI, BookingStatus::LUNAS, BookingStatus::SEDANG_DISEWA, BookingStatus::SELESAI)) {
            return ['A2', 'D1', 'R1'];
        }

        return match ($pickup?->status) {
            PickupStatus::PERSIAPAN => $pickup->masalah ? ['D2', 'R2', 'R3'] : ['M2', 'A3', 'D2'],
            PickupStatus::SIAP => $pickup->jadwal_ulang ? ['D3', 'R4', 'M3'] : ['A4', 'M3', 'D3'],
            PickupStatus::PELANGGAN_DATANG => $booking->sisa_tagihan > 0 ? ['A5', 'A6', 'A7'] : ['A7', 'A8', 'A9'],
            PickupStatus::DISERAHKAN => ['A10', 'A11'],
            default => ['A1', 'A2', 'D1'],
        };
    }

    public static function pengembalian(Booking $booking): array
    {
        $r = $booking->equipmentReturn;
        if ($r === null) {
            return ['A1', 'A2', 'D1'];
        }

        return $r->status_bayar === ReturnPaymentStatus::BELUM_LUNAS ? ['D3', 'R2', 'A9'] : ['M3', 'A9'];
    }

    public static function pelaporan(?array $data): array
    {
        return match (true) {
            $data === null => ['A2', 'A3'],
            $data['kosong'] => ['D1', 'R1'],
            ! $data['lengkap'] => ['A6', 'D2', 'R2'],
            default => ['A5', 'A6', 'D2', 'A7'],
        };
    }
}
