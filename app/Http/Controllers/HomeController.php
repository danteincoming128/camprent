<?php

namespace App\Http\Controllers;

use App\Models\Equipment;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'equipments' => Equipment::where('aktif', true)->orderBy('kategori')->orderBy('harga_sewa_per_hari')->get(),
        ]);
    }
}
