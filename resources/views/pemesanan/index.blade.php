@extends('layouts.app')
@section('title', 'Pemesanan')
@section('body_class', 'uc-pemesanan')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 1 · Pemesanan Penyewaan</div>
        <h1>Daftar pemesanan</h1>
        <p>Pesanan dari Petugas (WhatsApp/langsung) dan dari aplikasi pelanggan.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="{{ route('pemesanan.create') }}">＋ Pemesanan baru</a>
        @include('partials.tombol-diagram', ['slug' => 'pemesanan', 'alur' => []])
    </div>
</div>

<form class="card flat row" method="GET" style="margin-bottom:1rem">
    <input class="input" style="flex:1;min-width:200px" name="q" value="{{ $q }}" placeholder="Cari kode, nama, atau no. HP">
    <select class="input" name="status" style="width:auto">
        <option value="">Semua status</option>
        @foreach (\App\Enums\BookingStatus::cases() as $st)
            <option value="{{ $st->value }}" @selected($status === $st->value)>{{ $st->label() }}</option>
        @endforeach
    </select>
    <button class="btn btn-dark">Cari</button>
</form>

@if ($bookings->isEmpty())
    <div class="empty"><span class="ikon">🏕️</span>Belum ada pesanan yang cocok.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Kode</th><th>Pelanggan</th><th>Periode</th><th>Peralatan</th><th class="num">Total</th><th>Status</th><th></th></tr></thead>
            <tbody>
            @foreach ($bookings as $b)
                <tr>
                    <td><a class="mono" href="{{ route('pemesanan.show', $b) }}"><strong>{{ $b->kode_booking }}</strong></a><div class="tiny muted">{{ $b->sumber === 'APLIKASI' ? '📱 aplikasi' : '🧑‍💼 petugas' }}</div></td>
                    <td>{{ $b->nama_pelanggan }}<div class="tiny muted">{{ $b->no_hp }}</div></td>
                    <td class="nowrap">{{ tgl($b->tanggal_ambil, 'd M') }} – {{ tgl($b->tanggal_kembali, 'd M Y') }}<div class="tiny muted">{{ $b->lama_sewa }} hari</div></td>
                    <td class="small">{{ $b->ringkasanItem() }}</td>
                    <td class="num">{{ rupiah($b->total_biaya) }}</td>
                    <td>@include('partials.status-booking', ['booking' => $b])</td>
                    <td class="nowrap"><a class="btn btn-sm" href="{{ route('pemesanan.show', $b) }}">Detail</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $bookings->links('partials.pager') }}
@endif
@endsection
