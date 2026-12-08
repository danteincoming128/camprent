<?php

namespace App\Enums;

enum PaymentType: string
{
    case DP = 'DP';
    case PELUNASAN = 'PELUNASAN';
    case BIAYA_TAMBAHAN = 'BIAYA_TAMBAHAN';

    public function label(): string
    {
        return match ($this) {
            self::DP => 'Uang Muka (DP)',
            self::PELUNASAN => 'Pelunasan',
            self::BIAYA_TAMBAHAN => 'Biaya Tambahan',
        };
    }
}
