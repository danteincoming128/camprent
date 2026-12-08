<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /** Akun demo (ditulis juga di halaman login). */
    public function run(): void
    {
        User::updateOrCreate(['username' => 'petugas'], [
            'name' => 'Petugas Demo',
            'role' => Role::PETUGAS,
            'password' => 'petugas123',
        ]);

        User::updateOrCreate(['username' => 'pemilik'], [
            'name' => 'Pemilik CampRent',
            'role' => Role::PEMILIK,
            'password' => 'pemilik123',
        ]);
    }
}
