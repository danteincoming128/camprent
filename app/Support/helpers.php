<?php

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

if (! function_exists('rupiah')) {
    /** Format angka menjadi "Rp 150.000". */
    function rupiah(int|float|null $nominal): string
    {
        return 'Rp '.number_format((float) ($nominal ?? 0), 0, ',', '.');
    }
}

if (! function_exists('tgl')) {
    /** Format tanggal Indonesia, contoh "Sen, 07 Des 2026". */
    function tgl(CarbonInterface|string|null $tanggal, string $format = 'D, d M Y'): string
    {
        if ($tanggal === null || $tanggal === '') {
            return '-';
        }
        $c = $tanggal instanceof CarbonInterface ? $tanggal : Carbon::parse($tanggal);

        return $c->locale('id')->translatedFormat($format);
    }
}

if (! function_exists('tgl_jam')) {
    function tgl_jam(CarbonInterface|string|null $tanggal): string
    {
        return tgl($tanggal, 'd M Y, H:i');
    }
}

if (! function_exists('aset')) {
    /** asset() + versi berdasarkan waktu ubah file agar cache browser selalu segar. */
    function aset(string $path): string
    {
        $file = public_path($path);

        return asset($path).(is_file($file) ? '?v='.filemtime($file) : '');
    }
}
