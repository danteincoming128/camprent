<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case QRIS = 'QRIS';
    case TUNAI = 'TUNAI';
    case CADANGAN = 'CADANGAN';

    public function label(): string
    {
        return match ($this) {
            self::QRIS => 'QRIS (simulasi)',
            self::TUNAI => 'Tunai',
            self::CADANGAN => 'Tombol cadangan',
        };
    }
}
