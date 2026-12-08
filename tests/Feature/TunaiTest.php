<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class TunaiTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    public function test_tunai_pas_langsung_terverifikasi(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => number_format($b->dp, 0, ',', '.')])
            ->assertSessionHas('success');
        $this->assertSame(PaymentStatus::BERHASIL, Payment::first()->status);
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
    }

    public function test_nominal_tidak_sama_menjadi_menunggu_verifikasi(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => $b->dp - 5000])
            ->assertSessionHas('warning');
        $p = Payment::firstOrFail();
        $this->assertSame(PaymentStatus::MENUNGGU_VERIFIKASI, $p->status);
        $this->assertSame(BookingStatus::MENUNGGU_DP, $b->fresh()->status);
        $this->assertSame(0, $b->fresh()->total_dibayar);

        // Pembayaran baru ditahan sampai verifikasi selesai.
        $this->post(route('pembayaran.tunai', $b), ['nominal' => $b->dp])->assertSessionHas('error');
        $this->assertSame(1, Payment::count());
    }

    public function test_koreksi_pencatatan_memverifikasi_pembayaran(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => $b->dp + 1000]);
        $p = Payment::firstOrFail();

        $this->post(route('pembayaran.koreksi', $p), ['nominal' => $b->dp + 500])->assertSessionHas('warning');
        $this->assertSame(PaymentStatus::MENUNGGU_VERIFIKASI, $p->fresh()->status);

        $this->post(route('pembayaran.koreksi', $p), ['nominal' => $b->dp])->assertSessionHas('success');
        $this->assertSame(PaymentStatus::BERHASIL, $p->fresh()->status);
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
    }

    public function test_tolak_pembayaran(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => 1000]);
        $p = Payment::firstOrFail();
        $this->post(route('pembayaran.tolak', $p), ['alasan' => 'uang kurang']);
        $this->assertSame(PaymentStatus::DITOLAK, $p->fresh()->status);
        $this->post(route('pembayaran.tunai', $b), ['nominal' => $b->dp])->assertSessionHas('success');
    }

    public function test_pelunasan_tunai(): void
    {
        $b = $this->bayarDp($this->pesan());
        $this->actingAs($this->petugas())->post(route('pembayaran.tunai', $b), ['nominal' => $b->sisa_tagihan]);
        $this->assertSame(BookingStatus::LUNAS, $b->fresh()->status);
        $this->assertSame(0, $b->fresh()->sisa_tagihan);
        $this->get(route('pembayaran.kasir', $b))->assertOk()->assertSee('Tidak ada tagihan aktif');
    }

    public function test_daftar_kasir(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->get(route('pembayaran.index'))->assertOk()->assertSee($b->kode_booking);
        $this->get(route('pembayaran.index', ['q' => $b->kode_booking]))->assertRedirect(route('pembayaran.kasir', $b));
    }
}
