<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class PemesananTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    private function data(array $ubah = []): array
    {
        return array_merge([
            'nama_pelanggan' => 'Rina Kartika',
            'no_hp' => '081234567890',
            'tanggal_ambil' => today()->addDay()->toDateString(),
            'tanggal_kembali' => today()->addDays(3)->toDateString(),
            'items' => [['equipment_id' => $this->alat('Tenda Dome 2 Orang')->id, 'jumlah' => 2]],
        ], $ubah);
    }

    public function test_petugas_menyimpan_pemesanan_dengan_dp_30_persen(): void
    {
        $res = $this->actingAs($this->petugas())->post(route('pemesanan.store'), $this->data());
        $b = Booking::firstOrFail();
        $res->assertRedirect(route('pemesanan.show', $b));
        $this->assertSame(BookingStatus::MENUNGGU_DP, $b->status);
        $this->assertSame(2, $b->lama_sewa);
        $this->assertSame(35000 * 2 * 2, $b->total_biaya);
        $this->assertSame(42000, $b->dp);
        $this->assertSame('PETUGAS', $b->sumber);
        $this->get(route('pemesanan.show', $b))->assertOk()->assertSee($b->kode_booking);
    }

    public function test_data_tidak_lengkap_atau_tanggal_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->petugas())
            ->post(route('pemesanan.store'), $this->data(['no_hp' => '', 'tanggal_kembali' => today()->toDateString()]))
            ->assertSessionHasErrors(['no_hp', 'tanggal_kembali']);
        $this->assertSame(0, Booking::count());
    }

    public function test_cek_ketersediaan_memberi_saran_saat_tidak_tersedia(): void
    {
        $family = $this->alat('Tenda Family 6 Orang');
        $this->pesan(['Tenda Family 6 Orang' => 3], 1, 2);

        $this->postJson(route('pesan.cek'), $this->data(['items' => [['equipment_id' => $family->id, 'jumlah' => 1]]]))
            ->assertOk()
            ->assertJsonPath('tersedia', false)
            ->assertJsonPath('kekurangan.0.tersedia', 0)
            ->assertJsonStructure(['saran' => ['jumlah', 'alat', 'tanggal']]);

        $this->postJson(route('pesan.cek'), $this->data(['nama_pelanggan' => '']))->assertStatus(422)->assertJsonValidationErrors('nama_pelanggan');
    }

    public function test_stok_tidak_cukup_tidak_disimpan(): void
    {
        $this->pesan(['Tenda Family 6 Orang' => 3], 1, 2);
        $this->actingAs($this->petugas())
            ->post(route('pemesanan.store'), $this->data(['items' => [['equipment_id' => $this->alat('Tenda Family 6 Orang')->id, 'jumlah' => 1]]]))
            ->assertSessionHas('error');
        $this->assertSame(1, Booking::count());
    }

    public function test_pelanggan_memesan_tanpa_akun_dan_dikenali_lewat_kode(): void
    {
        $this->post(route('publik.pesan.store'), $this->data());
        $b = Booking::firstOrFail();
        $this->assertSame('APLIKASI', $b->sumber);
        $this->get(route('publik.booking', $b))->assertOk()->assertSee($b->kode_booking);
        $this->get(route('publik.cari', ['kode' => $b->kode_booking]))->assertRedirect(route('publik.booking', $b));
    }

    public function test_ketersediaan_memperhitungkan_pesanan_yang_beririsan(): void
    {
        $this->pesan(['Tenda Dome 2 Orang' => 5], 1, 2);
        $id = $this->alat('Tenda Dome 2 Orang')->id;
        $this->getJson(route('ketersediaan', ['mulai' => today()->addDay()->toDateString(), 'selesai' => today()->addDays(2)->toDateString()]))
            ->assertOk()->assertJsonPath('tersedia.'.$id, 3);
        $this->getJson(route('ketersediaan', ['mulai' => today()->addDays(10)->toDateString(), 'selesai' => today()->addDays(11)->toDateString()]))
            ->assertJsonPath('tersedia.'.$id, 8);
    }
}
