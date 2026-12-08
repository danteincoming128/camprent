<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Membuat QR dalam format SVG di server (package bacon/bacon-qr-code).
 * Tidak memakai layanan/CDN luar, sehingga tetap jalan tanpa internet.
 */
class QrCodeService
{
    public function svg(string $isi, int $ukuran = 260): string
    {
        $renderer = new ImageRenderer(new RendererStyle($ukuran, 1), new SvgImageBackEnd);
        $svg = (new Writer($renderer))->writeString($isi);

        // Buang deklarasi XML agar bisa disisipkan langsung di HTML.
        return trim((string) preg_replace('/^<\?xml[^>]*\?>\s*/', '', $svg));
    }
}
