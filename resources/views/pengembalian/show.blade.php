@extends('layouts.app')
@section('title', 'Pengembalian '.$booking->kode_booking)
@section('body_class', 'uc-pengembalian')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pengembalian.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 4 · Pengembalian Peralatan</div>
        <h1>Pengembalian <span class="mono">{{ $booking->kode_booking }}</span></h1>
        <p>{{ $booking->nama_pelanggan }} · disewa {{ tgl($booking->tanggal_ambil, 'd M') }} – {{ tgl($booking->tanggal_kembali, 'd M Y') }}
            @if (! $return && $booking->tanggal_kembali->lt(today())) <span class="badge badge-danger">lewat jadwal</span>@endif</p>
    </div>
    <div class="page-actions">
        @include('partials.tombol-diagram', ['slug' => 'pengembalian', 'alur' => $alur])
    </div>
</div>

@if ($return)
    {{-- HASIL (A9) --}}
    <div class="split">
        <div class="card inspeksi-hasil">
            <div class="row between"><h2>Hasil pemeriksaan</h2><span class="badge badge-muted">{{ tgl_jam($return->dikembalikan_at) }}</span></div>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Peralatan</th><th>Kondisi awal</th><th class="num">Disewa</th><th class="num">Baik</th><th class="num">Rusak</th><th class="num">Hilang</th><th class="num">Biaya</th></tr></thead>
                    <tbody>
                    @foreach ($return->items as $ri)
                        <tr>
                            <td>{{ $ri->equipment->emoji }} {{ $ri->equipment->nama }}@if($ri->catatan)<div class="tiny muted">{{ $ri->catatan }}</div>@endif</td>
                            <td><span class="badge badge-muted">{{ $kondisiLabel[$ri->kondisi_awal] ?? '-' }}</span></td>
                            <td class="num">{{ $ri->jumlah_disewa }}</td>
                            <td class="num"><span class="pill ok">{{ $ri->jumlah_baik }}</span></td>
                            <td class="num"><span class="pill {{ $ri->jumlah_rusak ? 'rusak' : '' }}">{{ $ri->jumlah_rusak }}</span></td>
                            <td class="num"><span class="pill {{ $ri->jumlah_hilang ? 'hilang' : '' }}">{{ $ri->jumlah_hilang }}</span></td>
                            <td class="num">{{ rupiah($ri->biaya) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if (! $return->jumlah_sesuai)
                <div class="alert alert-warning" style="margin-top:1rem"><span class="alert-icon">📋</span><div><strong>[Tidak Sesuai]</strong> {{ $return->catatan_selisih }}</div></div>
            @endif
            <p class="small muted" style="margin-top:.75rem">Status peralatan: unit rusak → <strong>Perlu Diperbaiki</strong> (lihat <a href="{{ route('inventaris.index') }}">Inventaris</a>), unit hilang mengurangi stok total, unit baik kembali <strong>Tersedia</strong>.</p>
        </div>
        <aside class="stack sticky">
            <div class="struk-rose">
                <div class="row between"><strong>Biaya tambahan</strong><span class="badge {{ $return->status_bayar->badge() }}">{{ $return->status_bayar->label() }}</span></div>
                <div class="total-rose">{{ rupiah($return->biaya_tambahan) }}</div>
                <div class="small">Dibayar {{ rupiah($return->biaya_dibayar) }} · sisa {{ rupiah($return->sisa_biaya) }}</div>
                @if ($tagihan && $tagihan['jenis'] === \App\Enums\PaymentType::BIAYA_TAMBAHAN)
                    <hr>
                    <form method="POST" action="{{ route('pengembalian.bayar', $booking) }}" class="stack">
                        @csrf
                        <label class="label">A7 · Pelunasan tunai</label>
                        <div class="input-rp"><input class="input" name="nominal" data-rupiah inputmode="numeric" value="{{ $return->sisa_biaya }}" required></div>
                        <button class="btn btn-primary">Catat pembayaran</button>
                    </form>
                    <a class="btn btn-block" style="margin-top:.5rem" href="{{ route('pembayaran.kasir', [$booking, 'tab' => 'qris']) }}">▦ Bayar via QRIS di kasir</a>
                @endif
            </div>
            <div class="card center">
                <div style="font-size:2rem">🏁</div>
                <strong>Pesanan {{ $booking->status->label() }}</strong>
                <p class="small muted">A9 — data pengembalian, pemeriksaan, biaya, pembayaran, dan status akhir peralatan tersimpan.</p>
            </div>
        </aside>
    </div>
@elseif ($booking->status !== \App\Enums\BookingStatus::SEDANG_DISEWA)
    <div class="empty"><span class="ikon">🧭</span>Pesanan ini berstatus <strong>{{ $booking->status->label() }}</strong>. Pengembalian hanya untuk pesanan yang sedang disewa.
        <div style="margin-top:.75rem">@include('partials.aksi-booking', ['booking' => $booking])</div></div>
@else
    {{-- FORM INSPEKSI --}}
    @php
        $tarifJs = ['rusak' => $tarif['rusak_kali_harga_harian'], 'hilang' => $tarif['hilang_kali_harga_harian']];
    @endphp
    <form method="POST" action="{{ route('pengembalian.store', $booking) }}" class="split" data-inspeksi data-tarif='@json($tarifJs)'>
        @csrf
        <div class="stack">
            <div class="card">
                <div class="row between">
                    <h2>A2 · Periksa jumlah & A3–A4 · kondisi</h2>
                    <button type="button" class="btn btn-sm btn-ghost" data-semua-baik>Semua lengkap & baik</button>
                </div>
                <div class="inspeksi">
                    @foreach ($booking->items as $i)
                        @php $ka = $kondisiAwal->get($i->id); @endphp
                        <div class="ins-row" data-item data-id="{{ $i->id }}" data-disewa="{{ $i->jumlah }}" data-harga="{{ $i->harga_per_hari }}">
                            <div class="ins-alat">
                                <span class="ins-emoji">{{ $i->equipment->emoji }}</span>
                                <div>
                                    <strong>{{ $i->equipment->nama }}</strong>
                                    <div class="tiny muted">disewa <b>{{ $i->jumlah }}</b> · awal: {{ $ka ? ($kondisiLabel[$ka->kondisi_awal] ?? $ka->kondisi_awal) : '-' }}</div>
                                </div>
                            </div>
                            <div class="ins-ctl">
                                <label>Kembali</label>
                                <div class="step"><button type="button" data-dec="kembali">−</button><input name="items[{{ $i->id }}][kembali]" value="{{ old("items.$i->id.kembali", $i->jumlah) }}" inputmode="numeric" data-f="kembali"><button type="button" data-inc="kembali">+</button></div>
                            </div>
                            <div class="ins-ctl">
                                <label>Rusak</label>
                                <div class="step rusak"><button type="button" data-dec="rusak">−</button><input name="items[{{ $i->id }}][rusak]" value="{{ old("items.$i->id.rusak", 0) }}" inputmode="numeric" data-f="rusak"><button type="button" data-inc="rusak">+</button></div>
                            </div>
                            <div class="ins-out">
                                <span class="pill ok" title="baik">✓ <b data-o="baik">{{ $i->jumlah }}</b></span>
                                <span class="pill hilang" title="hilang">? <b data-o="hilang">0</b></span>
                            </div>
                            <div class="ins-biaya" data-biaya-wrap hidden>
                                <label>Biaya (bisa diedit)</label>
                                <div class="input-rp"><input class="input" name="items[{{ $i->id }}][biaya]" data-f="biaya" inputmode="numeric" placeholder="otomatis"></div>
                                <input class="input input-mini" name="items[{{ $i->id }}][catatan]" placeholder="catatan kerusakan">
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="tiny muted" style="margin-top:.6rem">Biaya default: rusak = {{ $tarif['rusak_kali_harga_harian'] }}× harga sewa/hari per unit, hilang = {{ $tarif['hilang_kali_harga_harian'] }}× harga sewa/hari per unit. Petugas boleh mengubah nominal.</p>
            </div>
            <div class="card">
                <label class="label" for="catatan">Catatan pengembalian</label>
                <textarea class="input" id="catatan" name="catatan" rows="2" placeholder="opsional">{{ old('catatan') }}</textarea>
            </div>
        </div>

        <aside class="struk-rose sticky">
            <div class="d-step" data-d1>
                <span class="node-chip">D1</span>
                <div><strong>Jumlah sesuai daftar?</strong><div class="small" data-d1-teks>[Sesuai]</div></div>
            </div>
            <div class="selisih" data-selisih hidden>
                <div class="small"><span class="node-chip">R1</span> Catat kekurangan & konfirmasi ke pelanggan</div>
                <textarea class="input" name="catatan_selisih" rows="2" placeholder="mis. 1 kursi tidak dibawa, pelanggan mengakui">{{ old('catatan_selisih') }}</textarea>
                <label class="check"><input type="checkbox" name="konfirmasi_selisih" value="1" @checked(old('konfirmasi_selisih'))> <span>Perbedaan sudah dikonfirmasi ke pelanggan</span></label>
            </div>
            <div class="d-step" data-d2>
                <span class="node-chip">D2</span>
                <div><strong>Ada kerusakan / kehilangan?</strong><div class="small" data-d2-teks>[Tidak Ada]</div></div>
            </div>
            <div class="ringkas">
                <div><span>Baik</span><b data-t="baik">0</b></div>
                <div><span>Rusak</span><b data-t="rusak">0</b></div>
                <div><span>Hilang</span><b data-t="hilang">0</b></div>
            </div>
            <div class="row between" style="margin-top:.6rem"><strong>A5 · Biaya tambahan</strong><span class="total-rose" data-t="biaya">Rp 0</span></div>

            <div class="bayar" data-bayar hidden>
                <div class="small" style="margin:.4rem 0"><span class="node-chip">D3</span> Biaya tambahan sudah dibayar?</div>
                <label class="check"><input type="radio" name="pembayaran" value="TUNAI" checked> <span>[Sudah Dibayar] tunai sekarang (A6–A7)</span></label>
                <div class="input-rp" data-nominal-wrap style="margin:.35rem 0 .5rem 1.6rem"><input class="input" name="nominal_bayar" data-rupiah inputmode="numeric" data-nominal></div>
                <label class="check"><input type="radio" name="pembayaran" value="QRIS"> <span>Bayar via QRIS di kasir (lanjut setelah simpan)</span></label>
                <label class="check"><input type="radio" name="pembayaran" value="BELUM"> <span>[Belum Dibayar] catat belum lunas (R2)</span></label>
            </div>

            <div class="d-step" style="margin-top:.75rem">
                <span class="node-chip">D4</span>
                <div class="small">Unit rusak → <b>Perlu Diperbaiki</b> (R3). Unit baik → <b>Tersedia</b> (A8).</div>
            </div>
            <button class="btn btn-primary btn-lg btn-block" style="margin-top:1rem">A9 · Simpan pengembalian</button>
        </aside>
    </form>
@endif
@endsection

@push('scripts')
<script src="{{ aset('js/uc-pengembalian.js') }}"></script>
@endpush
