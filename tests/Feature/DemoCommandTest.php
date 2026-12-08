<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Equipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_lengkap_menyiapkan_semua_use_case(): void
    {
        $this->seed();
        $this->assertSame(2, User::count());
        $this->assertSame(12, Equipment::count());
        foreach (['CR-PSN', 'CR-BYR', 'CR-AMB', 'CR-KMB', 'CR-LAP'] as $prefix) {
            $this->assertTrue(Booking::where('kode_booking', 'like', $prefix.'%')->exists(), $prefix);
        }
    }

    public function test_perintah_demo_per_use_case_bisa_diulang(): void
    {
        foreach (['pemesanan', 'pembayaran', 'pengambilan', 'pengembalian', 'pelaporan'] as $s) {
            $this->artisan('camprent:demo', ['skenario' => $s])->assertSuccessful();
            $this->artisan('camprent:demo', ['skenario' => $s])->assertSuccessful();
        }
        $this->assertSame(1, Booking::where('kode_booking', 'CR-BYR01')->count());
        $this->assertSame(1, Booking::where('kode_booking', 'CR-KMB02')->count());
    }

    public function test_skenario_tidak_dikenal_ditolak(): void
    {
        $this->artisan('camprent:demo', ['skenario' => 'ngawur'])->assertFailed();
    }

    public function test_data_demo_bisa_dibuka_di_layar(): void
    {
        $this->seed();
        $petugas = User::where('username', 'petugas')->first();
        $this->actingAs($petugas);
        $this->get(route('petugas.dashboard'))->assertOk();
        $this->get(route('pembayaran.kasir', 'CR-BYR03'))->assertOk()->assertSee('Menunggu verifikasi');
        $this->get(route('pengambilan.show', 'CR-AMB01'))->assertOk();
        $this->get(route('pengambilan.show', 'CR-AMB02'))->assertOk()->assertSee('[Belum Memenuhi]');
        $this->get(route('pengembalian.show', 'CR-KMB02'))->assertOk();
        $this->get(route('pengembalian.show', 'CR-LAP03'))->assertOk()->assertSee('Hasil pemeriksaan');
        $this->get(route('pelaporan.index', ['jenis' => 'PENYEWAAN', 'mulai' => today()->subDays(29)->toDateString(), 'selesai' => today()->toDateString()]))
            ->assertOk()->assertSee('CR-LAP90');
        $this->get(route('pemesanan.index'))->assertOk();
        $this->get(route('inventaris.index'))->assertOk();
        $this->get(route('pemesanan.create'))->assertOk();
    }
}
