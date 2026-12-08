<?php

namespace App\Enums;

enum PickupStatus: string
{
    case DITUNDA = 'DITUNDA';
    case PERSIAPAN = 'PERSIAPAN';
    case SIAP = 'SIAP';
    case PELANGGAN_DATANG = 'PELANGGAN_DATANG';
    case DISERAHKAN = 'DISERAHKAN';

    public function label(): string
    {
        return match ($this) {
            self::DITUNDA => 'Ditunda (pembayaran belum memenuhi)',
            self::PERSIAPAN => 'Persiapan peralatan',
            self::SIAP => 'Siap diambil',
            self::PELANGGAN_DATANG => 'Pelanggan datang',
            self::DISERAHKAN => 'Diserahkan',
        };
    }
}
