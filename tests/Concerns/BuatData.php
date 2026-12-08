<?php

namespace Tests\Concerns;

use App\Models\Booking;
use App\Models\Equipment;
use App\Models\User;
use App\Services\BookingService;
use App\Services\Demo\Katalog;
use App\Services\PaymentService;
use App\Services\PickupService;
use Database\Seeders\UserSeeder;

trait BuatData
{
    protected function siapkanDataDasar(): void
    {
        (new UserSeeder)->run();
        Katalog::sinkron();
    }

    protected function petugas(): User
    {
        return User::where('username', 'petugas')->firstOrFail();
    }

    protected function pemilik(): User
    {
        return User::where('username', 'pemilik')->firstOrFail();
    }

    protected function alat(string $nama): Equipment
    {
        return Equipment::where('nama', $nama)->firstOrFail();
    }

    /** @param array<string,int> $items */
    protected function pesan(array $items = ['Tenda Dome 2 Orang' => 1], int $mulaiHari = 1, int $lama = 2): Booking
    {
        return app(BookingService::class)->buat([
            'nama_pelanggan' => 'Pelanggan Uji',
            'no_hp' => '081200000000',
            'tanggal_ambil' => today()->addDays($mulaiHari)->toDateString(),
            'tanggal_kembali' => today()->addDays($mulaiHari + $lama)->toDateString(),
            'items' => collect($items)->map(fn ($q, $n) => ['equipment_id' => $this->alat($n)->id, 'jumlah' => $q])->values()->all(),
        ], 'PETUGAS', $this->petugas());
    }

    protected function bayarDp(Booking $b): Booking
    {
        $b = $b->fresh();
        app(PaymentService::class)->bayarTunai($b, $b->dp, $this->petugas());

        return $b->fresh();
    }

    protected function lunasi(Booking $b): Booking
    {
        $b = $b->fresh();
        app(PaymentService::class)->bayarTunai($b, $b->sisa_tagihan, $this->petugas());

        return $b->fresh();
    }

    /** Pesanan sampai status SEDANG_DISEWA lewat service resmi. */
    protected function sedangDisewa(array $items = ['Tenda Dome 4 Orang' => 2, 'Kursi Lipat' => 2]): Booking
    {
        $b = $this->lunasi($this->bayarDp($this->pesan($items, 0, 2)));
        $svc = app(PickupService::class);
        $svc->buka($b, $this->petugas());
        $svc->siapkan($b, [], $this->petugas());
        $svc->datang($b, $this->petugas());
        $svc->serahkan($b->fresh(), $this->petugas());

        return $b->fresh('items');
    }
}
