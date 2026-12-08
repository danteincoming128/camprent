<?php

namespace App\Enums;

enum ReturnPaymentStatus: string
{
    case TIDAK_ADA = 'TIDAK_ADA';
    case LUNAS = 'LUNAS';
    case BELUM_LUNAS = 'BELUM_LUNAS';

    public function label(): string
    {
        return match ($this) {
            self::TIDAK_ADA => 'Tidak ada biaya',
            self::LUNAS => 'Lunas',
            self::BELUM_LUNAS => 'Belum lunas',
        };
    }

    public function badge(): string
    {
        return match ($this) {
            self::TIDAK_ADA => 'badge-muted',
            self::LUNAS => 'badge-ok',
            self::BELUM_LUNAS => 'badge-danger',
        };
    }
}
