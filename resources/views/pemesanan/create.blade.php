@extends('layouts.app')
@section('title', $mode === 'publik' ? 'Pesan Peralatan' : 'Pemesanan Baru')
@section('body_class', 'uc-pemesanan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pemesanan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 1 · Pemesanan Penyewaan</div>
        <h1>{{ $mode === 'publik' ? 'Pesan peralatan camping' : 'Pemesanan baru' }}</h1>
        <p>{{ $mode === 'publik'
            ? 'Isi data, pilih peralatan, lalu cek ketersediaan. Setelah konfirmasi Anda mendapat kode booking dan info DP.'
            : 'Masukkan permintaan pelanggan (langsung/WhatsApp). Sistem memeriksa ketersediaan dan menghitung biaya.' }}</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pemesanan', 'alur' => ['M1', 'A1']])
    </div>
</div>

<ol class="wz-rail" data-rail>
    <li data-step-dot="1"><span class="wz-no">1</span><span><strong>Data & tanggal</strong><small>A1–A3 · D1</small></span></li>
    <li data-step-dot="2"><span class="wz-no">2</span><span><strong>Pilih peralatan</strong><small>jenis & jumlah</small></span></li>
    <li data-step-dot="3"><span class="wz-no">3</span><span><strong>Cek & rincian</strong><small>A6 · D2 · A9</small></span></li>
    <li data-step-dot="4"><span class="wz-no">4</span><span><strong>Konfirmasi</strong><small>A11–A14</small></span></li>
</ol>

<form method="POST" action="{{ $actionUrl }}" class="split" data-wizard novalidate>
    @csrf
    <div class="wz-panel card accent-top">
        {{-- LANGKAH 1 --}}
        <section data-step="1">
            <h2>1 · Data pelanggan & tanggal sewa</h2>
            <div class="alert alert-error hidden" data-d1-alert>
                <span class="alert-icon">✍️</span>
                <div><strong>[Tidak Lengkap / Tidak Valid]</strong> — data perlu dilengkapi atau diperbaiki (A4 → A5).<ul data-d1-list></ul></div>
            </div>
            <div class="grid grid-2" style="gap:0 1rem">
                <div class="field">
                    <label for="nama_pelanggan">Nama pelanggan *</label>
                    <input class="input" id="nama_pelanggan" name="nama_pelanggan" maxlength="100" value="{{ old('nama_pelanggan') }}" autocomplete="name">
                    <span class="error-text" data-err="nama_pelanggan"></span>
                </div>
                <div class="field">
                    <label for="no_hp">No. HP / WhatsApp *</label>
                    <input class="input" id="no_hp" name="no_hp" inputmode="tel" maxlength="20" value="{{ old('no_hp') }}" placeholder="08xxxxxxxxxx">
                    <span class="error-text" data-err="no_hp"></span>
                </div>
                <div class="field">
                    <label for="tanggal_ambil">Tanggal ambil *</label>
                    <input class="input" type="date" id="tanggal_ambil" name="tanggal_ambil" min="{{ today()->toDateString() }}" value="{{ old('tanggal_ambil', today()->addDay()->toDateString()) }}">
                    <span class="error-text" data-err="tanggal_ambil"></span>
                </div>
                <div class="field">
                    <label for="tanggal_kembali">Tanggal kembali *</label>
                    <input class="input" type="date" id="tanggal_kembali" name="tanggal_kembali" min="{{ today()->toDateString() }}" value="{{ old('tanggal_kembali', today()->addDays(3)->toDateString()) }}">
                    <span class="error-text" data-err="tanggal_kembali"></span>
                </div>
                <div class="field">
                    <label for="email">Email <span class="muted">(opsional)</span></label>
                    <input class="input" type="email" id="email" name="email" value="{{ old('email') }}">
                    <span class="error-text" data-err="email"></span>
                </div>
                <div class="field">
                    <label for="catatan">Catatan <span class="muted">(opsional)</span></label>
                    <input class="input" id="catatan" name="catatan" maxlength="500" value="{{ old('catatan') }}" placeholder="mis. untuk pendakian Gunung Muria">
                </div>
            </div>
            <div class="wz-nav"><span></span><button type="button" class="btn btn-primary btn-lg" data-next>Lanjut pilih peralatan →</button></div>
        </section>

        {{-- LANGKAH 2 --}}
        <section data-step="2" hidden>
            <div class="row between">
                <h2>2 · Pilih peralatan</h2>
                <span class="small muted" data-periode-info></span>
            </div>
            <div class="wz-filter" data-filter>
                <button type="button" class="chip aktif" data-kat="">Semua</button>
                @foreach ($equipments->pluck('kategori')->unique() as $kat)
                    <button type="button" class="chip" data-kat="{{ $kat }}">{{ $kat }}</button>
                @endforeach
            </div>
            <div class="alat-grid tilt-scene" data-alat-grid>
                @foreach ($equipments as $e)
                    <article class="alat tilt" data-alat="{{ $e->id }}" data-kategori="{{ $e->kategori }}">
                        <div class="alat-emoji pop">{{ $e->emoji }}</div>
                        <div class="alat-body pop-lo">
                            <h3>{{ $e->nama }}</h3>
                            <div class="small muted">{{ $e->kategori }}</div>
                            <div class="alat-harga">{{ rupiah($e->harga_sewa_per_hari) }}<small>/hari</small></div>
                            <span class="badge badge-muted" data-stok>stok {{ $e->stok_layak }}</span>
                        </div>
                        <div class="qty">
                            <button type="button" data-min aria-label="Kurangi">−</button>
                            <output data-qty>0</output>
                            <button type="button" data-plus aria-label="Tambah">+</button>
                        </div>
                    </article>
                @endforeach
            </div>
            <span class="error-text" data-err="items"></span>
            <div class="wz-nav">
                <button type="button" class="btn btn-ghost" data-prev>← Kembali</button>
                <button type="button" class="btn btn-primary btn-lg" data-next>Cek ketersediaan & biaya →</button>
            </div>
        </section>

        {{-- LANGKAH 3 --}}
        <section data-step="3" hidden>
            <h2>3 · Ketersediaan & rincian biaya</h2>
            <div data-hasil><div class="empty"><span class="ikon">⏳</span>Memeriksa ketersediaan…</div></div>
            <div class="wz-nav">
                <button type="button" class="btn btn-ghost" data-prev>← Ubah peralatan</button>
                <button type="button" class="btn btn-primary btn-lg" data-next data-next-3 disabled>Lanjut konfirmasi →</button>
            </div>
        </section>

        {{-- LANGKAH 4 --}}
        <section data-step="4" hidden>
            <h2>4 · Konfirmasi pemesanan</h2>
            <p class="muted">A11 — {{ $mode === 'publik' ? 'Periksa' : 'Pelanggan memeriksa' }} rincian peralatan, tanggal, dan biaya sebelum disimpan.</p>
            <div data-konfirmasi></div>
            <label class="check" style="margin:1rem 0">
                <input type="checkbox" data-setuju>
                <span>{{ $mode === 'publik' ? 'Saya sudah memeriksa rincian dan menyetujui pemesanan ini.' : 'Pelanggan sudah memeriksa rincian dan mengonfirmasi pemesanan.' }}</span>
            </label>
            <div data-hidden-items></div>
            <div class="wz-nav">
                <button type="button" class="btn btn-ghost" data-prev>← Kembali</button>
                <button type="submit" class="btn btn-lime btn-lg" data-simpan disabled>✓ Konfirmasi & simpan pemesanan</button>
            </div>
        </section>

        {{-- FLOW FINAL --}}
        <section data-step="final" hidden>
            <div class="flow-final">
                <div class="ff-ikon" aria-hidden="true">⊗</div>
                <h2>Pemesanan tidak dilanjutkan</h2>
                <p>Tidak ada kesepakatan tanggal, jumlah, atau peralatan alternatif — sesuai cabang <strong>[Tidak]</strong> pada decision <em>“Alternatif disepakati?”</em> yang berakhir di <strong>Flow Final</strong>. Tidak ada data yang disimpan.</p>
                <div class="row" style="justify-content:center">
                    <button type="button" class="btn" data-ulang>Mulai ulang pemesanan</button>
                    <a class="btn btn-ghost" href="{{ $mode === 'publik' ? route('home') : route('pemesanan.index') }}">Kembali</a>
                </div>
            </div>
        </section>
    </div>

    {{-- STRUK RINGKASAN --}}
    <aside class="struk sticky" data-struk>
        <div class="struk-head">
            <span>🧾 Ringkasan</span>
            <span class="badge badge-muted" data-struk-lama>– hari</span>
        </div>
        <div class="struk-periode" data-struk-periode>Pilih tanggal</div>
        <ul class="struk-list" data-struk-list><li class="muted">Belum ada peralatan.</li></ul>
        <div class="struk-total">
            <div class="row between"><span>Perkiraan total</span><strong data-struk-total>Rp 0</strong></div>
            <div class="row between small"><span>DP {{ $dpPersen }}%</span><span data-struk-dp>Rp 0</span></div>
        </div>
        <p class="tiny muted" style="margin:.5rem 0 0">Angka final dihitung server di langkah 3.</p>
    </aside>
</form>

@php
    $cfgPemesanan = [
        'mode' => $mode,
        'dpPersen' => $dpPersen,
        'cekUrl' => route('pesan.cek'),
        'stokUrl' => route('ketersediaan'),
        'alat' => $equipments->map(fn ($e) => ['id' => $e->id, 'nama' => $e->nama, 'emoji' => $e->emoji, 'harga' => $e->harga_sewa_per_hari, 'kategori' => $e->kategori, 'stok' => $e->stok_layak])->values(),
        'old' => (object) collect(old('items', []))->mapWithKeys(fn ($i) => [(int) ($i['equipment_id'] ?? 0) => (int) ($i['jumlah'] ?? 0)])->all(),
    ];
@endphp
<script type="application/json" id="pemesanan-data">{!! json_encode($cfgPemesanan, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) !!}</script>
@endsection

@push('scripts')
<script src="{{ aset('js/uc-pemesanan.js') }}"></script>
@endpush
