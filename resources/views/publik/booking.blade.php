@extends('layouts.app')
@section('title', 'Pesanan '.$booking->kode_booking)
@section('body_class', 'uc-pembayaran')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pemesanan.css') }}">
@endpush

@section('content')
<div style="max-width:720px;margin:0 auto" class="stack">
    <div class="card accent-top">
        <div class="row between" style="align-items:flex-start">
            <div>
                <div class="eyebrow">Status pesanan</div>
                <div class="kode-besar">{{ $booking->kode_booking }}</div>
            </div>
            @include('partials.status-booking', ['booking' => $booking])
        </div>
        <hr>
        <dl class="kv">
            <dt>Nama</dt><dd>{{ $booking->nama_pelanggan }} · {{ $booking->no_hp_samar }}</dd>
            <dt>Ambil</dt><dd>{{ tgl($booking->tanggal_ambil) }}</dd>
            <dt>Kembali</dt><dd>{{ tgl($booking->tanggal_kembali) }} ({{ $booking->lama_sewa }} hari)</dd>
            <dt>Peralatan</dt><dd>{{ $booking->ringkasanItem() }}</dd>
            <dt>Total</dt><dd>{{ rupiah($booking->total_biaya) }}</dd>
            <dt>Sudah dibayar</dt><dd>{{ rupiah($booking->total_dibayar) }}</dd>
        </dl>
    </div>

    @if ($tagihan)
        <div class="card">
            <h2>Tagihan: {{ $tagihan['jenis']->label() }}</h2>
            <div class="kode-besar" style="font-size:1.8rem">{{ rupiah($tagihan['nominal']) }}</div>
            <p class="muted" style="margin-top:.75rem">Bayar di kasir CampRent: Petugas menampilkan QR QRIS, pindai dengan ponsel Anda, atau bayar tunai.</p>
            @if ($qrAktif)
                <a class="btn btn-primary" href="{{ route('qris.show', $qrAktif->qris_token) }}">Buka halaman pembayaran QRIS aktif →</a>
            @endif
        </div>
    @endif

    @if ($demo && $booking->status === \App\Enums\BookingStatus::MENUNGGU_DP)
        <form class="card" method="POST" action="{{ route('publik.cadangan', $booking) }}" style="border:2px dashed #ca8a04;background:#fffbeb"
              data-confirm="Tandai DP berhasil? (hanya untuk simulasi/demo)">
            @csrf
            <span class="badge badge-demo">SIMULASI / MODE DEMO</span>
            <h3 style="margin-top:.5rem">QR tidak bisa dipindai atau jaringan gagal?</h3>
            <p class="small muted">Tombol cadangan ini menandai DP sebagai berhasil tanpa QR. Aman ditekan berkali-kali (idempotent).</p>
            <button class="btn btn-warn">Tandai DP Berhasil (cadangan)</button>
        </form>
    @endif

    @if ($booking->payments->isNotEmpty())
        <div class="card">
            <h3>Riwayat pembayaran</h3>
            <div class="list">
                @foreach ($booking->payments->sortByDesc('id') as $p)
                    <div class="list-item">
                        <span>{{ $p->jenis->label() }} · {{ $p->metode->label() }}<div class="tiny muted">{{ tgl_jam($p->paid_at ?? $p->created_at) }}</div></span>
                        <span class="row"><strong class="num">{{ rupiah($p->status->value === 'BERHASIL' ? $p->nominal_dibayar : $p->nominal_tagihan) }}</strong><span class="badge {{ $p->status->badge() }}">{{ $p->status->label() }}</span></span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
@endsection
