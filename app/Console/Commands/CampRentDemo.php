<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Demo\DemoScenarioService;
use Database\Seeders\UserSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class CampRentDemo extends Command
{
    protected $signature = 'camprent:demo
        {skenario : pemesanan | pembayaran | pengambilan | pengembalian | pelaporan | semua | reset}';

    protected $description = 'Menyiapkan data siap demo per use case CampRent';

    public function handle(DemoScenarioService $demo): int
    {
        $skenario = strtolower((string) $this->argument('skenario'));

        if ($skenario === 'reset') {
            $this->components->warn('Menghapus semua data dan menjalankan migrate:fresh --seed ...');
            Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
            $this->components->info('Database kembali ke kondisi awal + data demo semua use case.');
            $this->tampilkanAkun();

            return self::SUCCESS;
        }

        $daftar = $skenario === 'semua' ? DemoScenarioService::skenario() : [$skenario];
        foreach ($daftar as $s) {
            if (! in_array($s, DemoScenarioService::skenario(), true)) {
                $this->components->error("Skenario \"{$s}\" tidak dikenal. Pilih: ".implode(', ', DemoScenarioService::skenario()).', semua, reset.');

                return self::FAILURE;
            }
        }

        if (! User::where('username', 'petugas')->exists()) {
            (new UserSeeder)->run();
        }

        foreach ($daftar as $s) {
            $baris = $demo->jalankan($s);
            $this->newLine();
            $this->components->info('Data demo '.strtoupper($s).' siap.');
            $this->table(['Kode booking', 'Cara demo'], $baris);
        }

        $this->tampilkanAkun();

        return self::SUCCESS;
    }

    private function tampilkanAkun(): void
    {
        $this->newLine();
        $this->line('  Akun demo: <info>petugas / petugas123</info>  ·  <info>pemilik / pemilik123</info>');
    }
}
