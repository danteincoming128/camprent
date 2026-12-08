<?php

namespace Database\Seeders;

use App\Services\Demo\DemoScenarioService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UserSeeder::class,
            EquipmentSeeder::class,
        ]);

        // Data demo untuk kelima use case (bisa disiapkan ulang per use case
        // dengan: php artisan camprent:demo {skenario}).
        app(DemoScenarioService::class)->jalankanSemua();
    }
}
