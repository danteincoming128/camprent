@extends('layouts.app')
@section('title', 'Dashboard Petugas')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Petugas · {{ tgl(today(), 'l, d F Y') }}</div>
        <h1>Halo, {{ auth()->user()->name }} 👋</h1>
        <p>Pilih use case untuk dijalankan. Setiap layar operasional punya tombol <strong>Lihat Diagram Alur</strong>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="{{ route('pemesanan.create') }}">＋ Pemesanan baru</a>
        <a class="btn" href="{{ route('jaringan.index') }}">📶 Cek jaringan QR</a>
    </div>
</div>

<div class="grid grid-3 tilt-scene" style="margin-bottom:1.25rem">
    @foreach ([
        [route('pemesanan.create'), '1', '🧾', 'Pemesanan', 'Cek ketersediaan, biaya, simpan pesanan', $statistik['pesanan_hari_ini'], '#3f6212', 'pesanan hari ini'],
        [route('pembayaran.index'), '2', '💳', 'Pembayaran', 'QRIS simulasi · tunai · cadangan', $statistik['menunggu_dp'], '#0f766e', 'menunggu DP'],
        [route('pengambilan.index'), '3', '📦', 'Pengambilan', 'Siapkan, catat kondisi, serahkan', $statistik['ambil'], '#b45309', 'diambil hari ini'],
        [route('pengembalian.index'), '4', '↩️', 'Pengembalian', 'Inspeksi, biaya tambahan, stok', $statistik['disewa'], '#be123c', 'sedang disewa'],
        [route('pelaporan.index'), '5', '📊', 'Pelaporan', 'KPI, grafik, serahkan ke Pemilik', $statistik['verifikasi'], '#4338ca', 'perlu verifikasi'],
        [route('alur'), '★', '🗺️', 'Diagram Alur', '5 activity diagram dari file .drawio', null, '#1d4b30', ''],
    ] as [$url, $no, $ikon, $judul, $ket, $angka, $warna, $label])
        <a class="uc-card tilt" href="{{ $url }}" style="--c: {{ $warna }}">
            <span class="nomor pop-lo">USE CASE {{ $no }}</span>
            <span class="ikon pop">{{ $ikon }}</span>
            <h3 class="pop-lo">{{ $judul }}</h3>
            <p>{{ $ket }}</p>
            @if ($angka !== null)<span class="stat pop" title="{{ $label }}">{{ $angka }}</span>@endif
        </a>
    @endforeach
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-title"><h2>📦 Jadwal ambil hari ini</h2><a href="{{ route('pengambilan.index') }}">Semua →</a></div>
        <div class="list">
            @forelse ($ambilHariIni as $b)
                <a class="list-item" href="{{ route('pengambilan.show', $b) }}">
                    <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}<div class="tiny muted">{{ $b->ringkasanItem() }}</div></span>
                    @include('partials.status-booking', ['booking' => $b])
                </a>
            @empty
                <div class="empty">Tidak ada jadwal pengambilan hari ini.</div>
            @endforelse
        </div>
    </div>
    <div class="card">
        <div class="card-title"><h2>↩️ Harus kembali (hari ini/terlambat)</h2><a href="{{ route('pengembalian.index') }}">Semua →</a></div>
        <div class="list">
            @forelse ($kembaliHariIni as $b)
                <a class="list-item" href="{{ route('pengembalian.show', $b) }}">
                    <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}<div class="tiny muted">kembali {{ tgl($b->tanggal_kembali, 'd M') }}</div></span>
                    @if ($b->tanggal_kembali->lt(today()))<span class="badge badge-danger">Terlambat</span>@else<span class="badge badge-amber">Hari ini</span>@endif
                </a>
            @empty
                <div class="empty">Tidak ada pengembalian jatuh tempo.</div>
            @endforelse
        </div>
    </div>
</div>

<div class="card" style="margin-top:1rem">
    <div class="card-title"><h2>Pesanan terbaru</h2><a href="{{ route('pemesanan.index') }}">Semua →</a></div>
    <div class="list">
        @foreach ($terbaru as $b)
            <a class="list-item" href="{{ route('pemesanan.show', $b) }}">
                <span><span class="kode">{{ $b->kode_booking }}</span> · {{ $b->nama_pelanggan }}</span>
                <span class="row"><span class="num small">{{ rupiah($b->total_biaya) }}</span>@include('partials.status-booking', ['booking' => $b])</span>
            </a>
        @endforeach
    </div>
</div>
@endsection
