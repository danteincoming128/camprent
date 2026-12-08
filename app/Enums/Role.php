<?php

namespace App\Enums;

enum Role: string
{
    case PETUGAS = 'PETUGAS';
    case PEMILIK = 'PEMILIK';

    public function label(): string
    {
        return match ($this) {
            self::PETUGAS => 'Petugas',
            self::PEMILIK => 'Pemilik',
        };
    }
}
