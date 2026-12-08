@extends('layouts.app')
@section('title', 'Masuk')

@push('styles')
<style>
    .login-wrap { display: grid; grid-template-columns: 1.1fr .9fr; gap: 0; max-width: 940px; margin: 1.5rem auto; border-radius: 22px; overflow: hidden; box-shadow: var(--shadow-lg); border: 1px solid var(--pasir-200); }
    .login-art { position: relative; color: #e9f5ea; padding: 2.25rem; min-height: 420px;
        background:
            repeating-radial-gradient(circle at 30% 120%, transparent 0 18px, rgba(190,242,100,.09) 18px 19px),
            linear-gradient(160deg, var(--hutan-900), var(--hutan-700)); }
    .login-art h1 { color: #fff; font-size: 2rem; }
    .login-art p { color: #cfe3d1; max-width: 34ch; }
    .gunung { position: absolute; left: 0; right: 0; bottom: 0; height: 150px; }
    .login-form { background: var(--kartu); padding: 2.25rem; }
    .akun-demo { display: grid; gap: .5rem; margin-top: 1rem; }
    .akun-demo button { text-align: left; justify-content: space-between; }
    @media (max-width: 760px) { .login-wrap { grid-template-columns: 1fr; } .login-art { min-height: 260px; } }
</style>
@endpush

@section('content')
<div class="login-wrap">
    <div class="login-art">
        <div class="eyebrow" style="color: var(--lime-300)">Satu pintu masuk</div>
        <h1>Masuk sebagai Petugas atau Pemilik</h1>
        <p>Petugas menjalankan pemesanan, pembayaran, pengambilan, pengembalian, dan pelaporan. Pemilik memeriksa laporan yang diserahkan.</p>
        <p class="small">Pelanggan tidak perlu akun — cukup <a href="{{ route('publik.cari') }}" style="color:var(--lime-300)">kode booking</a>.</p>
        <svg class="gunung" viewBox="0 0 400 150" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 150 L70 60 L120 110 L190 30 L270 120 L320 70 L400 140 L400 150 Z" fill="rgba(10,28,18,.55)"/>
            <path d="M0 150 L60 110 L130 140 L210 80 L290 140 L350 105 L400 150 Z" fill="rgba(163,230,53,.25)"/>
            <path d="M190 30 L178 46 L190 42 L202 47 Z" fill="#ecfccb"/>
        </svg>
    </div>

    <form class="login-form" method="POST" action="{{ route('login.attempt') }}">
        @csrf
        <h2>Masuk</h2>
        <div class="field">
            <label for="username">Username</label>
            <input class="input @error('username') is-invalid @enderror" id="username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus>
        </div>
        <div class="field">
            <label for="password">Password</label>
            <input class="input" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <label class="check" style="margin-bottom:1rem"><input type="checkbox" name="ingat" value="1"> Ingat saya</label>
        <button class="btn btn-dark btn-lg btn-block" type="submit">Masuk →</button>

        <div class="akun-demo">
            <div class="label">Akun demo (klik untuk mengisi):</div>
            <button type="button" class="btn btn-sm" data-isi-login="petugas|petugas123">
                <span><strong>petugas</strong> / <code>petugas123</code></span><span class="badge badge-ok">PETUGAS</span>
            </button>
            <button type="button" class="btn btn-sm" data-isi-login="pemilik|pemilik123">
                <span><strong>pemilik</strong> / <code>pemilik123</code></span><span class="badge badge-info">PEMILIK</span>
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-isi-login]').forEach(function (b) {
    b.addEventListener('click', function () {
        var p = b.dataset.isiLogin.split('|');
        document.getElementById('username').value = p[0];
        document.getElementById('password').value = p[1];
    });
});
</script>
@endpush
