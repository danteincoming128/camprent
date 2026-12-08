<?php

namespace App\Enums;

/**
 * Siklus hidup pemesanan:
 * MENUNGGU_DP -> DP_TERVERIFIKASI -> LUNAS -> SEDANG_DISEWA -> SELESAI
 * (DIBATALKAN bila pemesanan tidak dilanjutkan.)
 */
enum BookingStatus: string
{
    case MENUNGGU_DP = 'MENUNGGU_DP';
    case DP_TERVERIFIKASI = 'DP_TERVERIFIKASI';
    case LUNAS = 'LUNAS';
    case SEDANG_DISEWA = 'SEDANG_DISEWA';
    case SELESAI = 'SELESAI';
    case DIBATALKAN = 'DIBATALKAN';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU_DP => 'Menunggu DP',
            self::DP_TERVERIFIKASI => 'DP Terverifikasi',
            self::LUNAS => 'Lunas',
            self::SEDANG_DISEWA => 'Sedang Disewa',
            self::SELESAI => 'Selesai',
            self::DIBATALKAN => 'Dibatalkan',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::MENUNGGU_DP => 'badge-warn',
            self::DP_TERVERIFIKASI => 'badge-info',
            self::LUNAS => 'badge-ok',
            self::SEDANG_DISEWA => 'badge-amber',
            self::SELESAI => 'badge-muted',
            self::DIBATALKAN => 'badge-danger',
        };
    }

    /** Status yang masih "memegang" stok peralatan (dipakai perhitungan ketersediaan). */
    public static function aktif(): array
    {
        return [
            self::MENUNGGU_DP->value,
            self::DP_TERVERIFIKASI->value,
            self::LUNAS->value,
            self::SEDANG_DISEWA->value,
        ];
    }
}
