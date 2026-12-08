@extends('layouts.app')
@section('title', 'Pengambilan')
@section('body_class', 'uc-pengambilan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pengambilan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 3 · Pengambilan Peralatan</div>
        <h1>Loket pengambilan</h1>
        <p>Hanya pesanan dengan DP terverifikasi yang bisa diserahkan.</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pengambilan', 'alur' => ['M1', 'A1']])
    </div>
</div>

<form class="row card flat" method="GET" style="margin-bottom:1rem">
    <input class="input mono" style="flex:1" name="q" value="{{ $q }}" placeholder="Kode booking, mis. AMB01">
    <button class="btn btn-primary">Buka pesanan</button>
</form>

@php
    $kolom = [
        ['Hari ini', $hariIni, '📅'],
        ['Terlambat diambil', $terlambat, '⏰'],
        ['Mendatang', $mendatang, '🗓️'],
    ];
@endphp
<div class="grid grid-3">
    @foreach ($kolom as [$judul, $daftar, $ikon])
        <div class="card">
            <div class="card-title"><h2>{{ $ikon }} {{ $judul }}</h2><span class="badge badge-amber">{{ $daftar->count() }}</span></div>
            <div class="list">
                @forelse ($daftar as $b)
                    <a class="list-item tiket" href="{{ route('pengambilan.show', $b) }}">
                        <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}
                            <div class="tiny muted">{{ tgl($b->tanggal_ambil, 'd M') }} · {{ $b->ringkasanItem() }}</div></span>
                        <span>@if ($b->status === \App\Enums\BookingStatus::MENUNGGU_DP)<span class="badge badge-danger">DP belum</span>@else<span class="badge badge-ok">Siap</span>@endif</span>
                    </a>
                @empty
                    <div class="empty small">Kosong.</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>

@if ($diserahkan->count())
    <div class="card" style="margin-top:1rem">
        <h2>✅ Sudah diserahkan hari ini</h2>
        <div class="row">@foreach ($diserahkan as $b)<a class="badge badge-amber" href="{{ route('pengambilan.show', $b) }}">{{ $b->kode_booking }} · {{ $b->nama_pelanggan }}</a>@endforeach</div>
    </div>
@endif
@endsection
