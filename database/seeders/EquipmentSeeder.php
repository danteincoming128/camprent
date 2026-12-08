<?php

namespace Database\Seeders;

use App\Services\Demo\Katalog;
use Illuminate\Database\Seeder;

class EquipmentSeeder extends Seeder
{
    public function run(): void
    {
        Katalog::sinkron();
    }
}
