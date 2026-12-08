@extends('layouts.app')
@section('title', 'Beranda')

@push('styles')
<style>
    .hero { position: relative; overflow: hidden; border-radius: 26px; padding: clamp(1.5rem, 4vw, 3rem); color: #eef8ee; margin-bottom: 1.5rem;
        background: repeating-radial-gradient(circle at 85% 120%, transparent 0 22px, rgba(190,242,100,.08) 22px 23px), linear-gradient(135deg, var(--hutan-950), var(--hutan-700)); }
    .hero h1 { color: #fff; font-size: clamp(2rem, 4vw, 3.1rem); max-width: 16ch; letter-spacing: -.035em; }
    .hero p { color: #cfe3d1; max-width: 52ch; font-size: 1.05rem; }
    .hero .gunung { position: absolute; right: -10px; bottom: -4px; width: min(560px, 60%); opacity: .9; }
    .hero-cta { display: flex; gap: .6rem; flex-wrap: wrap; margin-top: 1.25rem; position: relative; z-index: 1; }
    .cari-booking { display: flex; gap: .5rem; max-width: 420px; margin-top: 1rem; position: relative; z-index: 1; }
    .katalog { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: .85rem; }
    .katalog .item { padding: 1rem; border-radius: 16px; background: var(--kartu); border: 1px solid var(--pasir-200); }
    .katalog .emoji { font-size: 2.2rem; }
</style>
@endpush

@section('content')
<section class="hero">
    <div class="eyebrow" style="color:var(--lime-300)">Sewa alat camping · Kudus & sekitarnya</div>
    <h1>Siap naik gunung tanpa beli alat.</h1>
    <p>Pesan tenda, sleeping bag, carrier, dan alat masak. Cek ketersediaan per tanggal, bayar DP lewat QRIS (simulasi) atau tunai, lalu ambil di toko.</p>
    <div class="hero-cta">
        <a class="btn btn-lime btn-lg" href="{{ route('publik.pesan') }}">⛺ Pesan peralatan</a>
        <a class="btn btn-lg" style="background:transparent;color:#fff;--b:rgba(255,255,255,.35)" href="{{ route('alur') }}">🗺️ Lihat diagram alur</a>
        <a class="btn btn-lg" style="background:transparent;color:#fff;--b:rgba(255,255,255,.35)" href="{{ route('login') }}">Masuk Petugas/Pemilik</a>
    </div>
    <form class="cari-booking" action="{{ route('publik.cari') }}" method="GET">
        <input class="input" name="kode" placeholder="Punya kode booking? mis. CR-BYR04" aria-label="Kode booking">
        <button class="btn btn-dark">Cek</button>
    </form>
    <svg class="gunung" viewBox="0 0 560 220" aria-hidden="true">
        <path d="M0 220 L120 70 L190 150 L300 20 L420 170 L480 110 L560 200 L560 220Z" fill="rgba(5,15,9,.55)"/>
        <path d="M300 20 L282 46 L300 40 L318 48Z" fill="#ecfccb"/>
        <path d="M0 220 L90 160 L200 205 L330 120 L450 210 L520 170 L560 220Z" fill="rgba(163,230,53,.28)"/>
        <path d="M380 220 L420 160 L460 220Z" fill="#a3e635"/><path d="M420 160 L408 220 L432 220Z" fill="#0f2a1b"/>
    </svg>
</section>

<div class="grid grid-4 tilt-scene" style="margin-bottom:1.5rem">
    @foreach ([
        ['1', '🧾', 'Pemesanan', 'Cek stok per tanggal, hitung biaya & DP otomatis.', '#3f6212'],
        ['2', '💳', 'Pembayaran', 'QRIS simulasi + polling, tunai, tombol cadangan.', '#0f766e'],
        ['3', '📦', 'Pengambilan', 'Kondisi awal, pelunasan, serah terima.', '#b45309'],
        ['4', '↩️', 'Pengembalian', 'Inspeksi baik/rusak/hilang & biaya tambahan.', '#be123c'],
    ] as [$no, $ikon, $judul, $ket, $warna])
        <div class="uc-card tilt" style="--c: {{ $warna }}">
            <span class="nomor pop-lo">UC {{ $no }}</span>
            <span class="ikon pop">{{ $ikon }}</span>
            <h3 class="pop-lo">{{ $judul }}</h3>
            <p>{{ $ket }}</p>
        </div>
    @endforeach
</div>

<div class="card">
    <div class="card-title"><h2>Katalog peralatan</h2><a href="{{ route('publik.pesan') }}">Pesan sekarang →</a></div>
    <div class="katalog tilt-scene">
        @foreach ($equipments as $e)
            <div class="item tilt">
                <div class="emoji pop">{{ $e->emoji }}</div>
                <strong>{{ $e->nama }}</strong>
                <div class="small muted">{{ $e->kategori }}</div>
                <div style="font-weight:800;margin-top:.3rem">{{ rupiah($e->harga_sewa_per_hari) }}<span class="small muted">/hari</span></div>
            </div>
        @endforeach
    </div>
</div>
@endsection
