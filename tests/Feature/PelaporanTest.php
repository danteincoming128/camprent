<?php

namespace Tests\Feature;

use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class PelaporanTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    private function param(string $jenis, int $mundur = 7): array
    {
        return ['jenis' => $jenis, 'mulai' => today()->subDays($mundur)->toDateString(), 'selesai' => today()->toDateString()];
    }

    public function test_halaman_awal_dan_data_kosong(): void
    {
        $this->actingAs($this->petugas())->get(route('pelaporan.index'))->assertOk()->assertSee('Pilih jenis');
        $this->get(route('pelaporan.index', ['jenis' => 'PENYEWAAN', 'mulai' => today()->subYear()->startOfYear()->toDateString(), 'selesai' => today()->subYear()->endOfYear()->toDateString()]))
            ->assertOk()->assertSee('Data laporan belum tersedia');
        $this->post(route('pelaporan.serahkan'), $this->param('PENYEWAAN'))->assertSessionHas('error');
    }

    public function test_laporan_penyewaan_lalu_diserahkan_dan_dibaca_pemilik(): void
    {
        $b = $this->bayarDp($this->pesan());
        $this->actingAs($this->petugas())->get(route('pelaporan.index', $this->param('PENYEWAAN')))
            ->assertOk()->assertSee($b->kode_booking)->assertSee('Pesanan masuk')->assertSee('[Lengkap]', false);

        $this->post(route('pelaporan.serahkan', $this->param('PENYEWAAN') + ['catatan' => 'Minggu ini']))
            ->assertRedirect(route('pelaporan.riwayat'));
        $report = Report::firstOrFail();
        $this->assertSame(ReportStatus::DISERAHKAN, $report->status);
        $this->assertSame(1, $report->ringkasan['kpi'][0]['nilai']);

        $this->actingAs($this->pemilik())->get(route('pemilik.laporan.index'))->assertOk()->assertSee('Laporan Penyewaan');
        $this->get(route('pemilik.laporan.show', $report))->assertOk()->assertSee('READ-ONLY')->assertSee($b->kode_booking);
        $this->assertSame(ReportStatus::DIBACA, $report->fresh()->status);
        $this->get(route('pemilik.laporan.csv', $report))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_data_belum_lengkap_menahan_laporan(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => 1000]);

        $this->get(route('pelaporan.index', $this->param('PEMBAYARAN')))->assertOk()->assertSee('[Belum Lengkap]', false)->assertSee('menunggu verifikasi');
        $this->post(route('pelaporan.serahkan'), $this->param('PEMBAYARAN'))->assertSessionHas('error');
        $this->assertSame(0, Report::count());

        // R2: perbaiki pencatatan lalu proses ulang -> lengkap
        $p = $b->payments()->first();
        $this->post(route('pembayaran.koreksi', $p), ['nominal' => $b->dp]);
        $this->post(route('pelaporan.serahkan'), $this->param('PEMBAYARAN'))->assertRedirect(route('pelaporan.riwayat'));
        $this->assertSame(1, Report::count());
    }

    public function test_laporan_pengembalian_dan_csv(): void
    {
        $b = $this->sedangDisewa(['Headlamp' => 2])->load('items.equipment');
        $item = $b->items->first();
        $this->actingAs($this->petugas())->post(route('pengembalian.store', $b), ['items' => [$item->id => ['kembali' => 2, 'rusak' => 1]], 'pembayaran' => 'BELUM']);

        $this->get(route('pelaporan.index', $this->param('PENGEMBALIAN')))->assertOk()->assertSee('Unit rusak')->assertSee($b->kode_booking);
        $res = $this->get(route('pelaporan.csv', $this->param('PENGEMBALIAN')))->assertOk();
        $this->assertStringContainsString($b->kode_booking, $res->getContent());
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
    }
}
