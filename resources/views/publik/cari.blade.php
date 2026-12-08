@extends('layouts.app')
@section('title', 'Cek Booking')

@section('content')
<div class="card" style="max-width:520px;margin:2rem auto">
    <div class="eyebrow">Pelanggan tanpa akun</div>
    <h1>Cek pesanan Anda</h1>
    <p class="muted">Masukkan kode booking yang Anda terima saat memesan.</p>
    <form method="GET" action="{{ route('publik.cari') }}" class="row">
        <input class="input mono" style="flex:1;text-transform:uppercase" name="kode" value="{{ old('kode', request('kode')) }}" placeholder="CR-XXXXXX" required autofocus>
        <button class="btn btn-dark">Cek</button>
    </form>
</div>
@endsection
