@extends('layouts.app')
@section('title', 'Pengambilan '.$booking->kode_booking)
@section('body_class', 'uc-pengambilan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pengambilan.css') }}">
@endpush

@php
    $st = $pickup?->status;
    $urutan = [null => 0, 'DITUNDA' => 0, 'PERSIAPAN' => 1, 'SIAP' => 2, 'PELANGGAN_DATANG' => 3, 'DISERAHKAN' => 5];
    $pos = $urutan[$st?->value] ?? 0;
    if ($st === \App\Enums\PickupStatus::PELANGGAN_DATANG && $booking->sisa_tagihan <= 0) { $pos = 4; }
    $kelas = fn ($n) => $pos > $n ? 'done' : ($pos === $n ? 'active' : 'locked');
    $selesai = in_array($booking->status, [\App\Enums\BookingStatus::SEDANG_DISEWA, \App\Enums\BookingStatus::SELESAI], true);
@endphp

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 3 · Pengambilan Peralatan</div>
        <h1>Pengambilan <span class="mono">{{ $booking->kode_booking }}</span></h1>
        <p>{{ $booking->nama_pelanggan }} · jadwal ambil {{ tgl($booking->tanggal_ambil) }} · kembali {{ tgl($booking->tanggal_kembali, 'd M Y') }}</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pengambilan', 'alur' => $alur])
    </div>
</div>

<div class="split">
    <ol class="checklist">
        {{-- 1. A1-A2-D1 --}}
        <li class="ck {{ $memenuhi || $selesai ? 'done' : 'blocked' }}">
            <div class="ck-dot">1</div>
            <div class="ck-body">
                <div class="ck-head"><h3>Buka pesanan & periksa pembayaran</h3><span><span class="node-chip">A1</span><span class="node-chip">A2</span><span class="node-chip">D1</span></span></div>
                <div class="ck-grid">
                    <div><span class="label">Status</span>@include('partials.status-booking', ['booking' => $booking])</div>
                    <div><span class="label">Dibayar</span><strong>{{ rupiah($booking->total_dibayar) }}</strong> / {{ rupiah($booking->total_biaya) }}</div>
                    <div><span class="label">Sisa</span><strong>{{ rupiah($booking->sisa_tagihan) }}</strong></div>
                </div>
                @if (! $memenuhi && ! $selesai)
                    <div class="ck-block">
                        <strong>[Belum Memenuhi]</strong> DP belum terverifikasi. <span class="node-chip">R1</span> Tunda penyerahan sampai pembayaran diverifikasi.
                        <form method="POST" action="{{ route('pengambilan.tunda', $booking) }}" class="row" style="margin-top:.6rem">
                            @csrf
                            <input class="input" name="catatan" placeholder="Catatan (opsional)" style="flex:1;min-width:180px">
                            <button class="btn btn-warn btn-sm">Catat penundaan</button>
                            <a class="btn btn-sm" href="{{ route('pembayaran.kasir', $booking) }}">💳 Ke kasir pembayaran</a>
                        </form>
                    </div>
                @else
                    <p class="ck-ok">[Memenuhi] Pembayaran sesuai ketentuan — lanjut menyiapkan peralatan.</p>
                @endif
            </div>
        </li>

        {{-- 2. A3-D2-(R2-R3)-A4 --}}
        <li class="ck {{ $memenuhi || $selesai ? $kelas(1) : 'locked' }}">
            <div class="ck-dot">2</div>
            <div class="ck-body">
                <div class="ck-head"><h3>Siapkan peralatan & catat kondisi awal</h3><span><span class="node-chip">A3</span><span class="node-chip">D2</span><span class="node-chip">A4</span></span></div>
                @if ($st === \App\Enums\PickupStatus::PERSIAPAN && ! $pickup->masalah)
                    <form method="POST" action="{{ route('pengambilan.siapkan', $booking) }}">
                        @csrf
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>Peralatan</th><th class="num">Dipesan</th><th>Jumlah layak</th><th>Kondisi awal</th><th>Catatan</th></tr></thead>
                                <tbody>
                                @foreach ($booking->items as $i)
                                    <tr>
                                        <td>{{ $i->equipment->emoji }} {{ $i->equipment->nama }}</td>
                                        <td class="num"><strong>{{ $i->jumlah }}</strong></td>
                                        <td><input class="input input-sm" type="number" name="items[{{ $i->id }}][layak]" min="0" max="{{ $i->jumlah }}" value="{{ $i->jumlah }}" data-layak="{{ $i->jumlah }}"></td>
                                        <td><select class="input input-sm" name="items[{{ $i->id }}][kondisi]">@foreach ($kondisiOpsi as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></td>
                                        <td><input class="input input-sm" name="items[{{ $i->id }}][catatan]" placeholder="opsional"></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="small muted" style="margin:.6rem 0" data-layak-info>Isi jumlah layak lebih kecil dari pesanan bila ada unit rusak/tidak lengkap → cabang <b>[Tidak Layak]</b>.</p>
                        <button class="btn btn-primary">Simpan hasil persiapan</button>
                    </form>
                @elseif ($st === \App\Enums\PickupStatus::PERSIAPAN && $pickup->masalah)
                    <div class="ck-block">
                        <strong>[Tidak Layak]</strong> <span class="node-chip">R2</span> Beri tahu pelanggan dan periksa pilihan pengganti / penyesuaian pesanan.
                    </div>
                    <form method="POST" action="{{ route('pengambilan.sesuaikan', $booking) }}" class="stack" style="margin-top:.75rem">
                        @csrf
                        @foreach ($pickup->masalah as $m)
                            @php $opsi = $pengganti[$m['booking_item_id']] ?? ['unit_lain' => 0, 'alat' => []]; @endphp
                            <fieldset class="opsi-ganti">
                                <legend>{{ $m['tidak_layak'] }}× {{ $m['nama'] }} tidak layak</legend>
                                <label class="check"><input type="radio" name="penyesuaian[{{ $m['booking_item_id'] }}][aksi]" value="ganti_unit" @disabled($opsi['unit_lain'] < 0) @checked($opsi['unit_lain'] >= 0)>
                                    <span>Ganti dengan unit lain yang layak <span class="muted small">(cadangan tersisa {{ max(0, $opsi['unit_lain']) }})</span></span></label>
                                <label class="check"><input type="radio" name="penyesuaian[{{ $m['booking_item_id'] }}][aksi]" value="ganti_alat" @disabled(! count($opsi['alat']))>
                                    <span>Ganti peralatan lain:
                                        <select class="input input-sm" name="penyesuaian[{{ $m['booking_item_id'] }}][equipment_id]" @disabled(! count($opsi['alat']))>
                                            @forelse ($opsi['alat'] as $a)<option value="{{ $a['id'] }}">{{ $a['nama'] }} — {{ rupiah($a['harga']) }}/hr (tersedia {{ $a['tersedia'] }})</option>@empty<option>Tidak ada pengganti</option>@endforelse
                                        </select></span></label>
                                <label class="check"><input type="radio" name="penyesuaian[{{ $m['booking_item_id'] }}][aksi]" value="kurangi"> <span>Kurangi jumlah pesanan ({{ $m['tidak_layak'] }} unit)</span></label>
                            </fieldset>
                        @endforeach
                        <label class="check"><input type="checkbox" name="setuju" value="1"> <span><b>[Pelanggan Setuju]</b> dengan perubahan ini</span></label>
                        <button class="btn btn-primary">R3 · Perbarui rincian pesanan</button>
                        <p class="tiny muted">Unit tidak layak otomatis berstatus “Perlu Diperbaiki”. Setelah diperbarui, peralatan disiapkan ulang (kembali ke M2).</p>
                    </form>
                @elseif ($pos > 1)
                    <div class="kondisi-list">
                        @foreach ($pickup->items as $pi)
                            <span class="badge {{ $pi->kondisi_awal === 'BAIK' ? 'badge-ok' : 'badge-amber' }}">{{ $pi->equipment->emoji }} {{ $pi->jumlah }}× {{ $pi->equipment->nama }} · {{ $kondisiOpsi[$pi->kondisi_awal] ?? $pi->kondisi_awal }}</span>
                        @endforeach
                    </div>
                    <p class="ck-ok">[Lengkap dan Layak] Kondisi awal tercatat.</p>
                @else
                    <p class="muted small">Terbuka setelah pembayaran memenuhi ketentuan.</p>
                @endif
            </div>
        </li>

        {{-- 3. M3-D3-R4 --}}
        <li class="ck {{ $kelas(2) }}">
            <div class="ck-dot">3</div>
            <div class="ck-body">
                <div class="ck-head"><h3>Kedatangan pelanggan</h3><span><span class="node-chip">D3</span><span class="node-chip">A5</span></span></div>
                @if ($pickup?->jadwal_ulang)
                    <p class="small">📅 Jadwal ulang: <strong>{{ tgl_jam($pickup->jadwal_ulang) }}</strong></p>
                @endif
                @if ($st === \App\Enums\PickupStatus::SIAP)
                    <div class="grid grid-2">
                        <form method="POST" action="{{ route('pengambilan.datang', $booking) }}" class="sub-card ok">
                            @csrf
                            <strong>[Datang]</strong>
                            <label class="check" style="margin:.5rem 0"><input type="checkbox" name="diperiksa" value="1"> <span>A5 · Pelanggan sudah memeriksa kesesuaian peralatan</span></label>
                            <button class="btn btn-primary btn-sm">Pelanggan datang</button>
                        </form>
                        <form method="POST" action="{{ route('pengambilan.tidak-datang', $booking) }}" class="sub-card no">
                            @csrf
                            <strong>[Tidak Datang]</strong> <span class="node-chip">R4</span>
                            <div class="field" style="margin:.5rem 0"><label class="tiny">Jadwal baru (setelah menghubungi pelanggan)</label>
                                <input class="input input-sm" type="datetime-local" name="jadwal_baru" value="{{ now()->addHours(3)->format('Y-m-d\TH:00') }}" required></div>
                            <input class="input input-sm" name="catatan" placeholder="Catatan tindak lanjut" style="margin-bottom:.5rem">
                            <button class="btn btn-sm">Catat & jadwal ulang</button>
                        </form>
                    </div>
                @elseif ($pos > 2)
                    <p class="ck-ok">[Datang] Pelanggan hadir dan memeriksa peralatan.</p>
                @else
                    <p class="muted small">Terbuka setelah peralatan siap.</p>
                @endif
            </div>
        </li>

        {{-- 4. A6-A7 --}}
        <li class="ck {{ $kelas(3) }}">
            <div class="ck-dot">4</div>
            <div class="ck-body">
                <div class="ck-head"><h3>Pelunasan sisa pembayaran</h3><span><span class="node-chip">A6</span><span class="node-chip">A7</span></span></div>
                @if ($st === \App\Enums\PickupStatus::PELANGGAN_DATANG && $booking->sisa_tagihan > 0)
                    <p>Sisa yang harus dilunasi: <strong class="besar">{{ rupiah($booking->sisa_tagihan) }}</strong></p>
                    <div class="row" style="align-items:flex-end">
                        <form method="POST" action="{{ route('pengambilan.pelunasan', $booking) }}" class="row" style="align-items:flex-end">
                            @csrf
                            <div class="field" style="margin:0"><label class="tiny">Tunai diterima</label>
                                <div class="input-rp"><input class="input" name="nominal" data-rupiah inputmode="numeric" value="{{ $booking->sisa_tagihan }}" required></div></div>
                            <button class="btn btn-primary">Catat & verifikasi</button>
                        </form>
                        <a class="btn" href="{{ route('pembayaran.kasir', [$booking, 'tab' => 'qris']) }}">▦ Lunasi via QRIS di kasir</a>
                    </div>
                @elseif ($pos > 3)
                    <p class="ck-ok">Pembayaran lunas & terverifikasi ({{ rupiah($booking->total_dibayar) }}).</p>
                @else
                    <p class="muted small">Dilakukan setelah pelanggan datang.</p>
                @endif
            </div>
        </li>

        {{-- 5. A8-A11 --}}
        <li class="ck {{ $kelas(4) }}">
            <div class="ck-dot">5</div>
            <div class="ck-body">
                <div class="ck-head"><h3>Serahkan peralatan</h3><span><span class="node-chip">A8</span><span class="node-chip">A9</span><span class="node-chip">A10</span><span class="node-chip">A11</span></span></div>
                @if ($pos === 4)
                    <form method="POST" action="{{ route('pengambilan.serahkan', $booking) }}">
                        @csrf
                        <label class="check" style="margin-bottom:.75rem"><input type="checkbox" name="diterima" value="1"> <span>A9 · Pelanggan sudah menerima {{ $booking->items->sum('jumlah') }} unit peralatan</span></label>
                        <button class="btn btn-primary btn-lg">📦 Serahkan & catat pengambilan</button>
                    </form>
                @elseif ($pos === 5)
                    <div class="serah-ok">
                        <div class="cap">DISERAHKAN</div>
                        <p>Waktu pengambilan <strong>{{ tgl_jam($pickup->diserahkan_at) }}</strong> · status peralatan <strong>sedang disewa / keluar</strong>.</p>
                        <a class="btn btn-sm" href="{{ route('pengembalian.show', $booking) }}">↩️ Nanti: pengembalian</a>
                    </div>
                @else
                    <p class="muted small">Terbuka setelah pembayaran lunas.</p>
                @endif
            </div>
        </li>
    </ol>

    <aside class="stack sticky">
        <div class="card">
            <h3>Daftar peralatan</h3>
            <ul class="tag-list">
                @foreach ($booking->items as $i)
                    <li><span>{{ $i->equipment->emoji }} {{ $i->equipment->nama }}</span><strong>×{{ $i->jumlah }}</strong></li>
                @endforeach
            </ul>
        </div>
        <div class="card">
            <h3>Jejak alur</h3>
            @if ($pickup && $pickup->events->count())
                <ol class="jejak">
                    @foreach ($pickup->events as $ev)
                        <li><span class="node-chip">{{ $ev->node }}</span><div><div class="small">{{ $ev->keterangan }}</div><div class="tiny muted">{{ tgl_jam($ev->created_at) }}@if($ev->user) · {{ $ev->user->name }}@endif</div></div></li>
                    @endforeach
                </ol>
            @else
                <p class="muted small">Belum ada catatan.</p>
            @endif
        </div>
    </aside>
</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-layak]').forEach(function (inp) {
    inp.addEventListener('input', function () {
        var kurang = Array.prototype.some.call(document.querySelectorAll('[data-layak]'), function (i) { return +i.value < +i.dataset.layak; });
        inp.closest('tr').classList.toggle('kurang', +inp.value < +inp.dataset.layak);
        var info = document.querySelector('[data-layak-info]');
        if (info) info.innerHTML = kurang ? '⚠️ Ada unit tidak layak → simpan untuk masuk cabang <b>[Tidak Layak]</b> (R2).' : 'Semua unit layak → cabang <b>[Lengkap dan Layak]</b> (A4).';
    });
});
</script>
@endpush
