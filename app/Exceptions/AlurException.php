<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Dilempar service class saat sebuah langkah tidak boleh dijalankan
 * menurut activity diagram (misal: DP belum terverifikasi saat pengambilan).
 * Pesan ditampilkan apa adanya kepada pengguna.
 */
class AlurException extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $node = null)
    {
        parent::__construct($message);
    }
}
