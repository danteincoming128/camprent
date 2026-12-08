@extends('layouts.app')
@section('title', 'Pembayaran')
@section('body_class', 'uc-pembayaran')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pembayaran.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 2 · Pembayaran Penyewaan</div>
        <h1>Kasir pembayaran</h1>
        <p>Buka kasir per kode booking untuk DP, pelunasan, atau biaya tambahan.</p>
    </div>
    <div class="page-actions">
        <a class="btn" href="{{ route('jaringan.index') }}">📶 Cek jaringan</a>
        @include('partials.tombol-diagram', ['slug' => 'pembayaran', 'alur' => ['A1']])
    </div>
</div>

<form class="kasir-cari" method="GET">
    <span>▦</span>
    <input name="q" value="{{ $q }}" placeholder="Ketik / scan kode booking, mis. BYR01" autofocus>
    <button class="btn btn-lime">Buka kasir</button>
</form>

<div class="grid grid-2" style="margin-top:1rem">
    <div class="card">
        <div class="card-title"><h2>Tagihan terbuka</h2><span class="badge badge-info">{{ $tagihan->count() }}</span></div>
        <div class="list">
            @forelse ($tagihan as $b)
                <a class="list-item" href="{{ route('pembayaran.kasir', $b) }}">
                    <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}
                        <div class="tiny muted">ambil {{ tgl($b->tanggal_ambil, 'd M') }} · {{ $b->ringkasanItem() }}</div></span>
                    <span class="right">
                        <strong class="num">{{ rupiah($b->status === \App\Enums\BookingStatus::MENUNGGU_DP ? $b->dp : ($b->status === \App\Enums\BookingStatus::SELESAI ? $b->equipmentReturn?->sisa_biaya : $b->sisa_tagihan)) }}</strong>
                        <div>@if ($b->status === \App\Enums\BookingStatus::SELESAI)<span class="badge badge-danger">Biaya tambahan</span>@else @include('partials.status-booking', ['booking' => $b]) @endif</div>
                    </span>
                </a>
            @empty
                <div class="empty">Tidak ada tagihan terbuka.</div>
            @endforelse
        </div>
    </div>
    <div class="stack">
        <div class="card">
            <div class="card-title"><h2>⚠️ Menunggu verifikasi</h2><span class="badge badge-warn">{{ $verifikasi->count() }}</span></div>
            <div class="list">
                @forelse ($verifikasi as $p)
                    <a class="list-item" href="{{ route('pembayaran.kasir', $p->booking) }}">
                        <span><span class="kode">{{ $p->booking->kode_booking }}</span> · {{ $p->jenis->label() }}<div class="tiny muted">diterima {{ rupiah($p->nominal_dibayar) }} / tagihan {{ rupiah($p->nominal_tagihan) }}</div></span>
                        <span class="badge badge-warn">Verifikasi</span>
                    </a>
                @empty
                    <div class="empty small">Semua pembayaran sudah terverifikasi.</div>
                @endforelse
            </div>
        </div>
        <div class="card">
            <h2>Pembayaran terakhir</h2>
            <div class="list">
                @foreach ($terakhir as $p)
                    <div class="list-item">
                        <span><span class="kode">{{ $p->booking->kode_booking }}</span> · {{ $p->jenis->label() }}<div class="tiny muted">{{ $p->metode->label() }} · {{ tgl_jam($p->paid_at) }}</div></span>
                        <strong class="num">{{ rupiah($p->nominal_dibayar) }}</strong>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection
