<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanDataDasar();
    }

    public function test_halaman_login_menampilkan_akun_demo(): void
    {
        $this->get('/login')->assertOk()->assertSee('petugas123')->assertSee('pemilik123');
    }

    public function test_petugas_diarahkan_ke_dashboard_operasional(): void
    {
        $this->post('/login', ['username' => 'petugas', 'password' => 'petugas123'])
            ->assertRedirect(route('petugas.dashboard'));
        $this->get(route('petugas.dashboard'))->assertOk()->assertSee('Operasional');
    }

    public function test_pemilik_diarahkan_ke_laporan_masuk(): void
    {
        $this->post('/login', ['username' => 'pemilik', 'password' => 'pemilik123'])
            ->assertRedirect(route('pemilik.laporan.index'));
    }

    public function test_password_salah_ditolak(): void
    {
        $this->post('/login', ['username' => 'petugas', 'password' => 'salah'])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_role_dibatasi(): void
    {
        $this->actingAs($this->petugas())->get(route('pemilik.laporan.index'))->assertForbidden();
        $this->actingAs($this->pemilik())->get(route('pembayaran.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('pemesanan.index'))->assertRedirect(route('login'));
    }

    public function test_halaman_publik_bisa_dibuka(): void
    {
        $this->get('/')->assertOk()->assertSee('Katalog peralatan');
        $this->get('/pesan')->assertOk()->assertSee('Pilih peralatan');
        $this->get('/cek-booking')->assertOk();
    }
}
