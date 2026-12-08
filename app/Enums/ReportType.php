<?php

namespace App\Enums;

enum ReportType: string
{
    case PENYEWAAN = 'PENYEWAAN';
    case PEMBAYARAN = 'PEMBAYARAN';
    case PENGEMBALIAN = 'PENGEMBALIAN';

    public function label(): string
    {
        return match ($this) {
            self::PENYEWAAN => 'Laporan Penyewaan',
            self::PEMBAYARAN => 'Laporan Pembayaran',
            self::PENGEMBALIAN => 'Laporan Pengembalian',
        };
    }
}
