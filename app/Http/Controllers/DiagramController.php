<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Halaman /alur merender 5 activity diagram langsung dari file .drawio
 * memakai parser JavaScript buatan sendiri (public/js/drawio-parser.js).
 */
class DiagramController extends Controller
{
    public function index(): View
    {
        $diagram = collect(config('camprent.diagrams'))
            ->map(fn ($d, $slug) => $d + ['slug' => $slug, 'url' => route('alur.xml', $slug)])
            ->values();

        return view('alur.index', ['diagram' => $diagram]);
    }

    /** Menyajikan XML .drawio. Hanya slug di config('camprent.diagrams') yang diterima. */
    public function xml(string $slug): Response
    {
        $peta = config('camprent.diagrams');
        abort_unless(is_array($peta) && array_key_exists($slug, $peta), 404);

        // basename() mencegah path traversal walau isi config diubah.
        $path = resource_path('diagrams/'.basename($peta[$slug]['file']));
        abort_unless(is_file($path), 404);

        return response((string) file_get_contents($path), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
