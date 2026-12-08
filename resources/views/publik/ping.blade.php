@extends('layouts.app')
@section('title', 'Tes Koneksi')
@section('content')
<div class="card" style="max-width:480px;margin:2rem auto;text-align:center">
    <div style="font-size:3rem">📶✅</div>
    <h1>Ponsel terhubung ke laptop!</h1>
    <p class="muted">Alamat QR sudah benar. QR pembayaran akan bisa dibuka dari perangkat ini.</p>
    <dl class="kv" style="justify-content:center;text-align:left">
        <dt>IP perangkat</dt><dd class="mono">{{ $ip }}</dd>
        <dt>Waktu server</dt><dd>{{ tgl_jam($waktu) }}</dd>
    </dl>
</div>
@endsection
