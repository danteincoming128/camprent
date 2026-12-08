@extends('layouts.app')
@section('title', $booking->kode_booking)
@section('body_class', 'uc-pemesanan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pemesanan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 1 · Konfirmasi pemesanan</div>
        <h1>Pesanan <span class="mono">{{ $booking->kode_booking }}</span></h1>
        <p>A14 — sampaikan konfirmasi pemesanan dan informasi pembayaran DP kepada pelanggan.</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pemesanan', 'alur' => $alur])
    </div>
</div>

<div class="split">
    <div class="stack">
        <div class="card accent-top">
            <div class="row between" style="align-items:flex-start">
                <div>
                    <div class="label">Kode booking</div>
                    <div class="kode-besar">{{ $booking->kode_booking }}</div>
                </div>
                @include('partials.status-booking', ['booking' => $booking])
            </div>
            <hr>
            <dl class="kv">
                <dt>Pelanggan</dt><dd>{{ $booking->nama_pelanggan }} · {{ $booking->no_hp }}@if($booking->email) · {{ $booking->email }}@endif</dd>
                <dt>Ambil</dt><dd>{{ tgl($booking->tanggal_ambil) }}</dd>
                <dt>Kembali</dt><dd>{{ tgl($booking->tanggal_kembali) }} ({{ $booking->lama_sewa }} hari)</dd>
                <dt>Sumber</dt><dd>{{ $booking->sumber === 'APLIKASI' ? 'Aplikasi (pelanggan)' : 'Petugas'.($booking->pembuat ? ' — '.$booking->pembuat->name : '') }}</dd>
                @if ($booking->catatan)<dt>Catatan</dt><dd>{{ $booking->catatan }}</dd>@endif
                @if ($booking->alasan_batal)<dt>Alasan batal</dt><dd>{{ $booking->alasan_batal }}</dd>@endif
            </dl>
        </div>

        <div class="card">
            <h2>Rincian peralatan</h2>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Peralatan</th><th class="num">Jumlah</th><th class="num">Harga/hari</th><th class="num">Subtotal</th></tr></thead>
                    <tbody>
                    @foreach ($booking->items as $i)
                        <tr><td>{{ $i->equipment->emoji }} {{ $i->equipment->nama }}</td><td class="num">{{ $i->jumlah }}</td><td class="num">{{ rupiah($i->harga_per_hari) }}</td><td class="num">{{ rupiah($i->subtotal) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="rincian-total">
                <div><small>Total</small><strong>{{ rupiah($booking->total_biaya) }}</strong></div>
                <div><small>DP {{ config('camprent.dp_persen') }}%</small><strong>{{ rupiah($booking->dp) }}</strong></div>
                <div><small>Sudah dibayar</small><strong>{{ rupiah($booking->total_dibayar) }}</strong></div>
            </div>
        </div>
    </div>

    <aside class="stack sticky">
        <div class="card">
            <h3>Informasi pembayaran DP</h3>
            @if ($tagihan)
                <p>Tagihan aktif: <strong>{{ $tagihan['jenis']->label() }}</strong></p>
                <div class="kode-besar" style="font-size:1.6rem">{{ rupiah($tagihan['nominal']) }}</div>
                <p class="small muted" style="margin-top:.5rem">Pembayaran via QRIS (simulasi) atau tunai di kasir.</p>
            @else
                <p class="muted">Tidak ada tagihan aktif.</p>
            @endif
            <div class="row">@include('partials.aksi-booking', ['booking' => $booking])</div>
            <hr>
            <div class="label">Pesan untuk pelanggan</div>
            @php $pesan = 'Halo '.$booking->nama_pelanggan.', pemesanan CampRent '.$booking->kode_booking.' tersimpan: '.$booking->ringkasanItem().', '.tgl($booking->tanggal_ambil, 'd M').' – '.tgl($booking->tanggal_kembali, 'd M Y').'. Total '.rupiah($booking->total_biaya).', DP '.rupiah($booking->dp).'. Cek status: '.route('publik.booking', $booking); @endphp
            <p class="small" style="background:var(--pasir-100);padding:.6rem;border-radius:10px">{{ $pesan }}</p>
            <button type="button" class="btn btn-sm" data-copy="{{ $pesan }}">📋 Salin pesan</button>
        </div>

        @if ($booking->status === \App\Enums\BookingStatus::MENUNGGU_DP)
            <form class="card" method="POST" action="{{ route('pemesanan.batal', $booking) }}" data-confirm="Batalkan pesanan ini?">
                @csrf
                <h3>Pemesanan tidak dilanjutkan?</h3>
                <div class="field"><input class="input" name="alasan" placeholder="Alasan pembatalan" required></div>
                <button class="btn btn-danger btn-sm">Batalkan pesanan</button>
            </form>
        @endif
    </aside>
</div>
@endsection
