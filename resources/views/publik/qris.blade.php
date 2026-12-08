@php
    $b = $payment->booking;
    $status = $payment->status->value;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#042f2e">
    <title>Bayar {{ rupiah($payment->nominal_tagihan) }} · QRIS Simulasi</title>
    <link rel="icon" href="{{ asset('img/favicon.svg') }}" type="image/svg+xml">
    <link rel="stylesheet" href="{{ aset('css/app.css') }}">
    <link rel="stylesheet" href="{{ aset('css/uc-pembayaran.css') }}">
</head>
<body class="uc-pembayaran hp-body">
<div class="hp">
    <div class="hp-top">
        <span class="badge badge-demo">SIMULASI · MODE DEMO</span>
        <span class="tiny" style="opacity:.8">Bukan transaksi nyata</span>
    </div>
    <div class="hp-merchant">
        <div class="hp-logo">⛺</div>
        <div>
            <strong>{{ config('camprent.qris.merchant') }}</strong>
            <div class="tiny" style="opacity:.75">NMID {{ config('camprent.qris.nmid') }}</div>
        </div>
    </div>

    <div class="hp-card">
        @if (session('error'))
            <div class="alert alert-error"><span class="alert-icon">⛔</span><div>{{ session('error') }}</div></div>
        @endif

        <div class="tiny muted">{{ $payment->jenis->label() }} · {{ $b->kode_booking }}</div>
        <div class="hp-nominal">{{ rupiah($payment->nominal_tagihan) }}</div>
        <div class="small muted">a.n. {{ $b->nama_pelanggan }}</div>
        <ul class="hp-items">
            @foreach ($b->items as $i)
                <li><span>{{ $i->equipment->emoji }} {{ $i->jumlah }}× {{ $i->equipment->nama }}</span></li>
            @endforeach
        </ul>

        @if ($status === 'BERHASIL')
            <div class="hp-sukses">
                <div class="centang">✓</div>
                <h2>Pembayaran berhasil</h2>
                <p class="small muted">{{ tgl_jam($payment->paid_at) }} · Layar Petugas akan diperbarui otomatis.</p>
            </div>
        @elseif ($status === 'MENUNGGU')
            <div class="small muted" style="margin:.75rem 0">Berlaku <strong data-countdown="{{ $payment->sisaDetik() }}">--:--</strong></div>
            <form method="POST" action="{{ route('qris.bayar', $payment->qris_token) }}">
                @csrf
                <button class="btn btn-primary btn-lg btn-block" type="submit">Konfirmasi Pembayaran</button>
            </form>
            <p class="tiny muted" style="margin-top:.75rem">Menekan tombol ini mensimulasikan pelanggan menyelesaikan pembayaran di aplikasi e-wallet/m-banking.</p>
        @else
            <div class="alert alert-warning" style="margin-top:1rem"><span class="alert-icon">⌛</span><div>QR ini {{ strtolower($payment->status->label()) }}. Minta Petugas membuat QR baru.</div></div>
        @endif
    </div>
    <p class="tiny" style="text-align:center;opacity:.7;margin-top:1rem">CampRent · halaman simulasi QRIS untuk tugas PSBO</p>
</div>
<script>
(function () {
    var el = document.querySelector('[data-countdown]');
    if (!el) return;
    var s = +el.dataset.countdown;
    var tick = function () {
        if (s <= 0) { el.textContent = 'kedaluwarsa'; setTimeout(function () { location.reload(); }, 800); return; }
        el.textContent = String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
        s--; setTimeout(tick, 1000);
    };
    tick();
})();
</script>
</body>
</html>
