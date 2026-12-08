@extends('layouts.app')
@section('title', 'Cadangan DP')
@section('body_class', 'uc-pembayaran')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Pemilik · tombol cadangan pembayaran</div>
        <h1>Tandai DP berhasil (cadangan)</h1>
        <p>Dipakai jika QR/jaringan gagal saat demo. Aksi idempotent: menekan dua kali tidak mencatat DP ganda.</p>
    </div>
    <div class="page-actions"><span class="badge badge-demo">SIMULASI / MODE DEMO</span></div>
</div>

<form class="row card flat" method="GET" style="margin-bottom:1rem">
    <input class="input" style="flex:1" name="q" value="{{ $q }}" placeholder="Cari kode atau nama">
    <button class="btn btn-dark">Cari</button>
</form>

<div class="list">
    @forelse ($bookings as $b)
        <div class="list-item">
            <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}
                <div class="tiny muted">ambil {{ tgl($b->tanggal_ambil, 'd M Y') }} · {{ $b->ringkasanItem() }}</div></span>
            <span class="row">
                <strong class="num">DP {{ rupiah($b->dp) }}</strong>
                <form method="POST" action="{{ route('pemilik.cadangan.store', $b) }}" data-confirm="Tandai DP {{ $b->kode_booking }} berhasil?">
                    @csrf
                    <button class="btn btn-warn btn-sm">🛟 Tandai DP Berhasil</button>
                </form>
            </span>
        </div>
    @empty
        <div class="empty"><span class="ikon">✅</span>Tidak ada pesanan yang menunggu DP.</div>
    @endforelse
</div>
@endsection
