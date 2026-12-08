<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class CadanganTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    private function dpBerhasil(): int
    {
        return Payment::where('jenis', 'DP')->where('status', PaymentStatus::BERHASIL->value)->count();
    }

    public function test_petugas_bisa_menandai_dp_berhasil(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.cadangan', $b))->assertSessionHas('success');
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
        $this->assertSame(PaymentMethod::CADANGAN, Payment::first()->metode);
    }

    public function test_pemilik_bisa_menandai_dp_berhasil(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->pemilik())->get(route('pemilik.cadangan.index'))->assertOk()->assertSee($b->kode_booking);
        $this->post(route('pemilik.cadangan.store', $b))->assertSessionHas('success');
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
    }

    public function test_pelanggan_bisa_menandai_dp_berhasil_dari_halaman_booking(): void
    {
        $b = $this->pesan();
        $this->get(route('publik.booking', $b))->assertOk()->assertSee('Tandai DP Berhasil');
        $this->post(route('publik.cadangan', $b))->assertSessionHas('success');
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
    }

    public function test_aksi_cadangan_idempotent_dari_tiga_pihak(): void
    {
        $b = $this->pesan();
        $this->post(route('publik.cadangan', $b));
        $this->actingAs($this->petugas())->post(route('pembayaran.cadangan', $b));
        $this->actingAs($this->pemilik())->post(route('pemilik.cadangan.store', $b));

        $this->assertSame(1, $this->dpBerhasil());
        $this->assertSame($b->dp, $b->fresh()->total_dibayar);
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
    }

    public function test_cadangan_memakai_qr_yang_sedang_menunggu(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.qris', $b));
        $p = Payment::firstOrFail();

        $this->post(route('pembayaran.cadangan', $b));
        $this->assertSame(PaymentStatus::BERHASIL, $p->fresh()->status);
        $this->assertStringContainsString('Cadangan', $p->fresh()->dikonfirmasi_oleh);

        // Ponsel menekan konfirmasi belakangan: tidak menggandakan DP.
        $this->post(route('qris.bayar', $p->qris_token));
        $this->assertSame(1, $this->dpBerhasil());
        $this->assertSame($b->dp, $b->fresh()->total_dibayar);
    }

    public function test_tombol_pelanggan_hanya_pada_mode_demo(): void
    {
        config(['camprent.demo_mode' => false]);
        $b = $this->pesan();
        $this->post(route('publik.cadangan', $b))->assertForbidden();
        $this->assertSame(BookingStatus::MENUNGGU_DP, $b->fresh()->status);
    }
}
