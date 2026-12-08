@extends('layouts.app')
@section('title', 'Pengembalian')
@section('body_class', 'uc-pengembalian')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pengembalian.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 4 · Pengembalian Peralatan</div>
        <h1>Meja pengembalian</h1>
        <p>A1 — pelanggan mengembalikan peralatan. Buka data penyewaan untuk memeriksa jumlah dan kondisi.</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pengembalian', 'alur' => ['A1', 'A2']])
    </div>
</div>

<form class="row card flat" method="GET" style="margin-bottom:1rem">
    <input class="input mono" style="flex:1" name="q" value="{{ $q }}" placeholder="Kode booking, mis. KMB01">
    <button class="btn btn-primary">Buka data penyewaan</button>
</form>

<div class="grid grid-3">
    @foreach ([['⏰ Terlambat', $terlambat, 'badge-danger'], ['📅 Jatuh tempo hari ini', $hariIni, 'badge-warn'], ['🗓️ Masih disewa', $mendatang, 'badge-muted']] as [$judul, $daftar, $badge])
        <div class="card">
            <div class="card-title"><h2>{{ $judul }}</h2><span class="badge {{ $badge }}">{{ $daftar->count() }}</span></div>
            <div class="list">
                @forelse ($daftar as $b)
                    <a class="list-item" href="{{ route('pengembalian.show', $b) }}">
                        <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}<div class="tiny muted">kembali {{ tgl($b->tanggal_kembali, 'd M') }} · {{ $b->items->sum('jumlah') }} unit</div></span>
                        <span>›</span>
                    </a>
                @empty
                    <div class="empty small">Kosong.</div>
                @endforelse
            </div>
        </div>
    @endforeach
</div>

@if ($belumLunas->count())
    <div class="card" style="margin-top:1rem">
        <h2>💸 Biaya tambahan belum lunas</h2>
        <div class="list">
            @foreach ($belumLunas as $b)
                <a class="list-item" href="{{ route('pengembalian.show', $b) }}"><span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}</span><strong>{{ rupiah($b->equipmentReturn->sisa_biaya) }}</strong></a>
            @endforeach
        </div>
    </div>
@endif
@endsection
