<?php

namespace App\Enums;

enum ReportStatus: string
{
    case DISERAHKAN = 'DISERAHKAN';
    case DIBACA = 'DIBACA';

    public function label(): string
    {
        return match ($this) {
            self::DISERAHKAN => 'Baru',
            self::DIBACA => 'Sudah dibaca',
        };
    }
}
