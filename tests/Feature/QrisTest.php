<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class QrisTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    public function test_alur_qris_dp_dari_kasir_sampai_ponsel(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas());

        $this->post(route('pembayaran.qris', $b))->assertRedirect();
        $p = Payment::firstOrFail();
        $this->assertSame(PaymentStatus::MENUNGGU, $p->status);
        $this->assertSame(PaymentMethod::QRIS, $p->metode);
        $this->assertSame($b->dp, $p->nominal_tagihan);
        $this->assertSame(32, strlen($p->qris_token));

        // Layar kasir menampilkan QR SVG berisi URL LAN (bukan 127.0.0.1).
        $this->get(route('pembayaran.kasir', $b))->assertOk()
            ->assertSee('<svg', false)
            ->assertSee('http://192.168.1.50:8000/qris/'.$p->qris_token, false);

        // Polling: masih menunggu
        $this->getJson(route('pembayaran.status', $p))->assertOk()->assertJsonPath('berhasil', false)->assertJsonPath('status', 'MENUNGGU');

        // Ponsel pelanggan (tanpa login)
        auth()->logout();
        $this->get(route('qris.show', $p->qris_token))->assertOk()->assertSee('Konfirmasi Pembayaran')->assertSee('SIMULASI');
        $this->post(route('qris.bayar', $p->qris_token))->assertRedirect(route('qris.show', $p->qris_token));

        $this->assertSame(PaymentStatus::BERHASIL, $p->fresh()->status);
        $this->assertSame(BookingStatus::DP_TERVERIFIKASI, $b->fresh()->status);
        $this->assertSame($b->dp, $b->fresh()->total_dibayar);

        // Polling Petugas mendeteksi berhasil
        $this->actingAs($this->petugas())->getJson(route('pembayaran.status', $p))
            ->assertJsonPath('berhasil', true)->assertJsonPath('booking_status', 'DP_TERVERIFIKASI');
    }

    public function test_konfirmasi_ganda_idempotent(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.qris', $b));
        $token = Payment::firstOrFail()->qris_token;
        $this->post(route('qris.bayar', $token));
        $this->post(route('qris.bayar', $token));
        $this->assertSame(1, Payment::where('status', PaymentStatus::BERHASIL->value)->count());
        $this->assertSame($b->dp, $b->fresh()->total_dibayar);
    }

    public function test_qr_kedaluwarsa_tidak_bisa_dibayar(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas())->post(route('pembayaran.qris', $b));
        $p = Payment::firstOrFail();

        $this->travel(config('camprent.qris.ttl') + 60)->seconds();

        $this->post(route('qris.bayar', $p->qris_token))->assertSessionHas('error');
        $this->getJson(route('pembayaran.status', $p))->assertJsonPath('status', 'KEDALUWARSA');
        $this->assertSame(BookingStatus::MENUNGGU_DP, $b->fresh()->status);
    }

    public function test_qr_pelunasan_membuat_status_lunas(): void
    {
        $b = $this->bayarDp($this->pesan());
        $this->actingAs($this->petugas())->post(route('pembayaran.qris', $b));
        $p = Payment::where('jenis', 'PELUNASAN')->firstOrFail();
        $this->assertSame($b->total_biaya - $b->dp, $p->nominal_tagihan);
        $this->post(route('qris.bayar', $p->qris_token));
        $this->assertSame(BookingStatus::LUNAS, $b->fresh()->status);
    }

    public function test_qr_baru_mengedaluwarsakan_qr_lama(): void
    {
        $b = $this->pesan();
        $this->actingAs($this->petugas());
        $this->post(route('pembayaran.qris', $b));
        $this->post(route('pembayaran.qris', $b));
        $this->assertSame(1, Payment::where('status', 'MENUNGGU')->count());
        $this->assertSame(1, Payment::where('status', 'KEDALUWARSA')->count());
    }

    public function test_halaman_cek_jaringan(): void
    {
        $this->actingAs($this->petugas())->get(route('jaringan.index'))->assertOk()->assertSee('192.168.1.50:8000');
        $this->get(route('jaringan.ping'))->assertOk()->assertSee('Ponsel terhubung');
    }
}
