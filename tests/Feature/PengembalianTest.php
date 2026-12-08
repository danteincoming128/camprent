<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\ReturnPaymentStatus;
use App\Models\EquipmentReturn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class PengembalianTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
        $this->actingAs($this->petugas());
    }

    private function input($b, array $per = [], array $lain = []): array
    {
        $items = [];
        foreach ($b->items as $i) {
            $items[$i->id] = ($per[$i->equipment->nama] ?? []) + ['kembali' => $i->jumlah, 'rusak' => 0];
        }

        return ['items' => $items] + $lain;
    }

    public function test_semua_kembali_baik_pesanan_selesai(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $this->get(route('pengembalian.show', $b))->assertOk()->assertSee('Simpan pengembalian');

        $this->post(route('pengembalian.store', $b), $this->input($b))->assertRedirect(route('pengembalian.show', $b));
        $r = EquipmentReturn::firstOrFail();
        $this->assertTrue($r->jumlah_sesuai);
        $this->assertSame(0, $r->biaya_tambahan);
        $this->assertSame(ReturnPaymentStatus::TIDAK_ADA, $r->status_bayar);
        $this->assertSame(BookingStatus::SELESAI, $b->fresh()->status);
        $this->assertSame(6, $this->alat('Tenda Dome 4 Orang')->stok_total);
        $this->assertSame(0, $this->alat('Tenda Dome 4 Orang')->stok_rusak);
    }

    public function test_rusak_dan_hilang_memperbarui_stok_dan_biaya(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $data = $this->input($b, [
            'Tenda Dome 4 Orang' => ['kembali' => 2, 'rusak' => 1],
            'Kursi Lipat' => ['kembali' => 1, 'rusak' => 0],
        ], ['konfirmasi_selisih' => 1, 'catatan_selisih' => '1 kursi hilang', 'pembayaran' => 'BELUM']);

        $this->post(route('pengembalian.store', $b), $data)->assertSessionHas('success');

        $r = EquipmentReturn::firstOrFail();
        $this->assertFalse($r->jumlah_sesuai);
        // rusak: 1 x 55.000 x 4 ; hilang: 1 x 10.000 x 20
        $this->assertSame(220000 + 200000, $r->biaya_tambahan);
        $this->assertSame(ReturnPaymentStatus::BELUM_LUNAS, $r->status_bayar);
        $this->assertSame(1, $this->alat('Tenda Dome 4 Orang')->stok_rusak);
        $this->assertSame(9, $this->alat('Kursi Lipat')->stok_total);
        $this->assertSame(BookingStatus::SELESAI, $b->fresh()->status);

        // Pelunasan biaya tambahan (D3 -> A7)
        $this->post(route('pengembalian.bayar', $b), ['nominal' => 420000])->assertSessionHas('success');
        $this->assertSame(ReturnPaymentStatus::LUNAS, $r->fresh()->status_bayar);
    }

    public function test_jumlah_tidak_sesuai_wajib_dikonfirmasi(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $this->post(route('pengembalian.store', $b), $this->input($b, ['Kursi Lipat' => ['kembali' => 1, 'rusak' => 0]]))
            ->assertSessionHas('error');
        $this->assertSame(0, EquipmentReturn::count());
        $this->assertSame(BookingStatus::SEDANG_DISEWA, $b->fresh()->status);
    }

    public function test_biaya_bisa_diedit_dan_dibayar_tunai_saat_itu(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $data = $this->input($b, ['Tenda Dome 4 Orang' => ['kembali' => 2, 'rusak' => 1, 'biaya' => '75.000']], ['pembayaran' => 'TUNAI', 'nominal_bayar' => '75.000']);
        $this->post(route('pengembalian.store', $b), $data);
        $r = EquipmentReturn::firstOrFail();
        $this->assertSame(75000, $r->biaya_tambahan);
        $this->assertSame(ReturnPaymentStatus::LUNAS, $r->status_bayar);
        $this->assertSame(75000, $r->biaya_dibayar);
    }

    public function test_pilih_qris_diarahkan_ke_kasir(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $data = $this->input($b, ['Tenda Dome 4 Orang' => ['kembali' => 2, 'rusak' => 1]], ['pembayaran' => 'QRIS']);
        $this->post(route('pengembalian.store', $b), $data)->assertRedirect(route('pembayaran.kasir', [$b, 'tab' => 'qris']));
        $this->get(route('pembayaran.kasir', $b))->assertOk()->assertSee('Biaya Tambahan');
    }

    public function test_hanya_pesanan_sedang_disewa(): void
    {
        $b = $this->pesan()->load('items.equipment');
        $this->post(route('pengembalian.store', $b), $this->input($b))->assertSessionHas('error');
    }

    public function test_unit_rusak_bisa_diperbaiki_di_inventaris(): void
    {
        $b = $this->sedangDisewa()->load('items.equipment');
        $this->post(route('pengembalian.store', $b), $this->input($b, ['Tenda Dome 4 Orang' => ['kembali' => 2, 'rusak' => 2]], ['pembayaran' => 'BELUM']));
        $tenda = $this->alat('Tenda Dome 4 Orang');
        $this->assertSame(2, $tenda->stok_rusak);
        $this->get(route('inventaris.index'))->assertOk();
        $this->post(route('inventaris.perbaiki', $tenda), ['jumlah' => 2])->assertSessionHas('success');
        $this->assertSame(0, $tenda->fresh()->stok_rusak);
    }
}
