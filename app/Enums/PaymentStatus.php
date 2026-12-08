<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case MENUNGGU = 'MENUNGGU';
    case BERHASIL = 'BERHASIL';
    case MENUNGGU_VERIFIKASI = 'MENUNGGU_VERIFIKASI';
    case DITOLAK = 'DITOLAK';
    case KEDALUWARSA = 'KEDALUWARSA';

    public function label(): string
    {
        return match ($this) {
            self::MENUNGGU => 'Menunggu pembayaran',
            self::BERHASIL => 'Berhasil',
            self::MENUNGGU_VERIFIKASI => 'Menunggu verifikasi',
            self::DITOLAK => 'Ditolak',
            self::KEDALUWARSA => 'Kedaluwarsa',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::MENUNGGU => 'badge-info',
            self::BERHASIL => 'badge-ok',
            self::MENUNGGU_VERIFIKASI => 'badge-warn',
            self::DITOLAK => 'badge-danger',
            self::KEDALUWARSA => 'badge-muted',
        };
    }
}
