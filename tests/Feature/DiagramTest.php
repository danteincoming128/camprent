<?php

namespace Tests\Feature;

use Tests\TestCase;

class DiagramTest extends TestCase
{
    public function test_halaman_alur_tampil_dengan_lima_diagram(): void
    {
        $res = $this->get('/alur')->assertOk()->assertSee('Diagram Alur CampRent')->assertSee('drawio-parser.js');
        foreach (['pemesanan', 'pembayaran', 'pengambilan', 'pengembalian', 'pelaporan'] as $slug) {
            $res->assertSee('/alur/xml/'.$slug, false);
        }
    }

    public function test_endpoint_xml_menyajikan_file_drawio(): void
    {
        $harap = [
            'pemesanan' => 'Peralatan tersedia?',
            'pembayaran' => 'Belum Diterima',
            'pengambilan' => 'Pelanggan datang sesuai jadwal?',
            'pengembalian' => 'Ada kerusakan atau kehilangan?',
            'pelaporan' => 'Belum Lengkap',
        ];
        foreach ($harap as $slug => $teks) {
            $res = $this->get('/alur/xml/'.$slug)->assertOk();
            $this->assertStringContainsString('xml', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('<mxfile', ltrim($res->getContent()));
            $this->assertStringContainsString($teks, $res->getContent());
        }
    }

    public function test_slug_di_luar_whitelist_dan_path_traversal_ditolak(): void
    {
        $this->get('/alur/xml/rahasia')->assertNotFound();
        $this->get('/alur/xml/..%2F..%2F.env')->assertNotFound();
        $this->get('/alur/xml/../../.env')->assertNotFound();
        $this->get('/alur/xml/PEMESANAN')->assertNotFound();
    }
}
