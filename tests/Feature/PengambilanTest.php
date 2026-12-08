<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PickupStatus;
use App\Models\Pickup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class PengambilanTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
        $this->actingAs($this->petugas());
    }

    public function test_dp_belum_terverifikasi_penyerahan_ditunda(): void
    {
        $b = $this->pesan(['Carrier 60L' => 1], 0);
        $this->get(route('pengambilan.show', $b))->assertOk()->assertSee('[Belum Memenuhi]');
        $this->assertNull($b->fresh()->pickup);

        $this->post(route('pengambilan.tunda', $b), ['catatan' => 'belum bayar'])->assertSessionHas('warning');
        $pickup = Pickup::where('booking_id', $b->id)->firstOrFail();
        $this->assertSame(PickupStatus::DITUNDA, $pickup->status);
        $this->assertSame('R1', $pickup->events()->first()->node);

        $this->post(route('pengambilan.serahkan', $b), ['diterima' => 1])->assertSessionHas('error');
        $this->assertSame(BookingStatus::MENUNGGU_DP, $b->fresh()->status);
    }

    public function test_alur_optimistic_sampai_sedang_disewa(): void
    {
        $b = $this->bayarDp($this->pesan(['Tenda Dome 4 Orang' => 1, 'Matras Gulung' => 2], 0, 2));
        $b->load('items');

        $this->get(route('pengambilan.show', $b))->assertOk()->assertSee('Siapkan peralatan');
        $this->assertSame(PickupStatus::PERSIAPAN, $b->fresh()->pickup->status);

        $items = $b->items->mapWithKeys(fn ($i) => [$i->id => ['layak' => $i->jumlah, 'kondisi' => 'BAIK']])->all();
        $this->post(route('pengambilan.siapkan', $b), ['items' => $items])->assertSessionHas('success');
        $this->assertSame(PickupStatus::SIAP, $b->fresh()->pickup->status);
        $this->assertSame(2, $b->fresh()->pickup->items()->count());

        $this->post(route('pengambilan.datang', $b), ['diperiksa' => 1])->assertSessionHas('success');

        // Sisa belum lunas: tidak boleh diserahkan.
        $this->post(route('pengambilan.serahkan', $b), ['diterima' => 1])->assertSessionHas('error');

        $this->post(route('pengambilan.pelunasan', $b), ['nominal' => $b->fresh()->sisa_tagihan])->assertSessionHas('success');
        $this->assertSame(BookingStatus::LUNAS, $b->fresh()->status);

        $this->post(route('pengambilan.serahkan', $b), ['diterima' => 1])->assertSessionHas('success');
        $b = $b->fresh();
        $this->assertSame(BookingStatus::SEDANG_DISEWA, $b->status);
        $this->assertSame(PickupStatus::DISERAHKAN, $b->pickup->status);
        $this->assertNotNull($b->pickup->diserahkan_at);
        $this->assertContains('A11', $b->pickup->events->pluck('node')->all());
    }

    public function test_peralatan_tidak_layak_lalu_pesanan_disesuaikan(): void
    {
        $b = $this->lunasi($this->bayarDp($this->pesan(['Tenda Dome 2 Orang' => 2, 'Kompor Portable' => 1], 0, 1)));
        $b->load('items.equipment');
        $tenda = $b->items->firstWhere('equipment.nama', 'Tenda Dome 2 Orang');
        $kompor = $b->items->firstWhere('equipment.nama', 'Kompor Portable');
        $this->get(route('pengambilan.show', $b));

        $this->post(route('pengambilan.siapkan', $b), ['items' => [
            $tenda->id => ['layak' => 1], $kompor->id => ['layak' => 1],
        ]])->assertSessionHas('warning');
        $this->assertNotEmpty($b->fresh()->pickup->masalah);
        $this->get(route('pengambilan.show', $b))->assertSee('[Tidak Layak]');

        // Tanpa persetujuan pelanggan ditolak.
        $this->post(route('pengambilan.sesuaikan', $b), ['penyesuaian' => [$tenda->id => ['aksi' => 'kurangi']]])->assertSessionHasErrors('setuju');

        $this->post(route('pengambilan.sesuaikan', $b), ['setuju' => 1, 'penyesuaian' => [$tenda->id => ['aksi' => 'kurangi']]])->assertSessionHas('success');
        $b = $b->fresh('items');
        $this->assertSame(1, $b->items->firstWhere('id', $tenda->id)->jumlah);
        $this->assertSame((35000 * 1 + 15000) * 1, $b->total_biaya);
        $this->assertSame(1, $this->alat('Tenda Dome 2 Orang')->stok_rusak);
        $this->assertSame(PickupStatus::PERSIAPAN, $b->pickup->status);
        $this->assertNull($b->pickup->masalah);
        $this->assertContains('R3', $b->pickup->events->pluck('node')->all());
    }

    public function test_ganti_dengan_peralatan_lain(): void
    {
        $b = $this->lunasi($this->bayarDp($this->pesan(['Tenda Dome 2 Orang' => 1], 0, 1)));
        $item = $b->items()->first();
        $this->get(route('pengambilan.show', $b));
        $this->post(route('pengambilan.siapkan', $b), ['items' => [$item->id => ['layak' => 0]]]);
        $empat = $this->alat('Tenda Dome 4 Orang');
        $this->post(route('pengambilan.sesuaikan', $b), ['setuju' => 1, 'penyesuaian' => [$item->id => ['aksi' => 'ganti_alat', 'equipment_id' => $empat->id]]])
            ->assertSessionHas('success');
        $b = $b->fresh('items');
        $this->assertSame([$empat->id], $b->items->pluck('equipment_id')->all());
        $this->assertSame(55000, $b->total_biaya);
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->status); // ada tambahan biaya
    }

    public function test_pelanggan_tidak_datang_dijadwal_ulang(): void
    {
        $b = $this->lunasi($this->bayarDp($this->pesan(['Headlamp' => 1], 0, 2)));
        $item = $b->items()->first();
        $this->get(route('pengambilan.show', $b));
        $this->post(route('pengambilan.siapkan', $b), ['items' => [$item->id => ['layak' => 1]]]);
        $jadwal = now()->addDay()->format('Y-m-d\TH:i');
        $this->post(route('pengambilan.tidak-datang', $b), ['jadwal_baru' => $jadwal, 'catatan' => 'ditelepon'])->assertSessionHas('warning');
        $p = $b->fresh()->pickup;
        $this->assertSame(PickupStatus::SIAP, $p->status);
        $this->assertNotNull($p->jadwal_ulang);
        $this->assertContains('R4', $p->events->pluck('node')->all());
    }
}
