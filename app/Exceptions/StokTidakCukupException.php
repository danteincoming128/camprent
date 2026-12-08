<?php

namespace App\Exceptions;

/**
 * Cabang [Tidak Tersedia] pada diagram Pemesanan (D2 -> A7).
 */
class StokTidakCukupException extends AlurException
{
    /** @param array<int, array{equipment_id:int,nama:string,diminta:int,tersedia:int}> $kekurangan */
    public function __construct(public readonly array $kekurangan)
    {
        $daftar = collect($kekurangan)
            ->map(fn ($k) => "{$k['nama']} (diminta {$k['diminta']}, tersedia {$k['tersedia']})")
            ->implode('; ');

        parent::__construct('Peralatan tidak tersedia untuk jumlah/tanggal yang dipilih: '.$daftar, 'A7');
    }
}
