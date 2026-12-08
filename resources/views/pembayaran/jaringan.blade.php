@extends('layouts.app')
@section('title', 'Cek Jaringan')
@section('body_class', 'uc-pembayaran')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pembayaran.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Pembayaran · persiapan demo QRIS</div>
        <h1>Cek jaringan untuk QR</h1>
        <p>Ponsel pelanggan harus bisa membuka alamat di dalam QR. Alamat 127.0.0.1, localhost, atau *.test hanya berlaku di laptop ini.</p>
    </div>
</div>

@foreach ($info['peringatan'] as $w)
    <div class="alert alert-warning"><span class="alert-icon">⚠️</span><div>{{ $w }}</div></div>
@endforeach

<div class="grid grid-2">
    <div class="card">
        <h2>Alamat yang dipakai QR</h2>
        <div class="kode-url">{{ $info['dipakai'] }}</div>
        <dl class="kv" style="margin-top:.75rem">
            <dt>Sumber</dt><dd>{{ $info['sumber'] }}</dd>
            <dt>Dibuka dari</dt><dd class="mono">{{ $info['host_sekarang'] }}</dd>
            <dt>.env</dt><dd class="mono">CAMPRENT_PUBLIC_URL={{ $info['env'] ?: '(kosong)' }}</dd>
        </dl>
        <hr>
        <h3>Pilih IP LAN laptop</h3>
        @if (count($info['kandidat']))
            <form method="POST" action="{{ route('jaringan.simpan') }}" class="stack">
                @csrf
                @foreach ($info['kandidat'] as $k)
                    <label class="check"><input type="radio" name="url" value="{{ $k['url'] }}" @checked($info['dipakai'] === $k['url'])> <span class="mono">{{ $k['url'] }}</span></label>
                @endforeach
                <label class="check"><input type="radio" name="url" value="" @checked($info['pilihan'] === '')> <span>Otomatis (hapus pilihan)</span></label>
                <button class="btn btn-primary">Simpan pilihan</button>
            </form>
        @else
            <p class="muted">Tidak ada IP LAN terdeteksi.</p>
        @endif
        <form method="POST" action="{{ route('jaringan.simpan') }}" class="row" style="margin-top:.75rem">
            @csrf
            <input class="input mono" style="flex:1" name="url" placeholder="http://192.168.43.10:8000">
            <button class="btn">Pakai alamat manual</button>
        </form>
    </div>

    <div class="card center">
        <h2>Tes dari ponsel</h2>
        <p class="muted small">Sambungkan ponsel ke Wi-Fi/hotspot yang sama, lalu pindai QR ini. Jika muncul “Ponsel terhubung”, QR pembayaran pasti bisa dibuka.</p>
        <div class="qr-test">{!! $pingSvg !!}</div>
        <code class="small">{{ $pingUrl }}</code>
        <hr>
        <div class="left small" style="text-align:left">
            <strong>Tips demo di kampus</strong>
            <ol style="padding-left:1.1rem;margin:.4rem 0 0">
                <li>Jalankan <code>php artisan serve --host=0.0.0.0 --port=8000</code>.</li>
                <li>Wi-Fi kampus sering memblokir antar-perangkat (client isolation) → pakai <b>hotspot ponsel</b>, laptop ikut tersambung.</li>
                <li>Izinkan PHP di Windows Firewall (jaringan Private).</li>
                <li>Masih gagal? Pakai tombol <b>Tandai DP Berhasil</b> (cadangan).</li>
            </ol>
        </div>
    </div>
</div>
@endsection
