@extends('layouts.app')
@section('title', 'Kasir '.$booking->kode_booking)
@section('body_class', 'uc-pembayaran')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pembayaran.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 2 · Pembayaran Penyewaan</div>
        <h1>Kasir <span class="mono">{{ $booking->kode_booking }}</span></h1>
        <p>{{ $booking->nama_pelanggan }} · {{ tgl($booking->tanggal_ambil, 'd M') }} – {{ tgl($booking->tanggal_kembali, 'd M Y') }}</p>
    </div>
    <div class="page-actions">
        <span class="badge badge-demo">Simulasi / Mode Demo</span>
        @include('partials.tombol-diagram', ['slug' => 'pembayaran', 'alur' => $alur])
    </div>
</div>

<div class="kasir">
    {{-- KIRI: tagihan --}}
    <section class="kasir-bill">
        <div class="bill-head">
            <div>
                <div class="tiny muted">A1 · Tagihan</div>
                <strong class="mono">{{ $booking->kode_booking }}</strong>
            </div>
            @include('partials.status-booking', ['booking' => $booking])
        </div>
        <ul class="bill-items">
            @foreach ($booking->items as $i)
                <li><span>{{ $i->equipment->emoji }} {{ $i->jumlah }}× {{ $i->equipment->nama }} <small>× {{ $booking->lama_sewa }} hr</small></span><span class="num">{{ rupiah($i->subtotal) }}</span></li>
            @endforeach
        </ul>
        <dl class="bill-sum">
            <div><dt>Total biaya</dt><dd>{{ rupiah($booking->total_biaya) }}</dd></div>
            <div><dt>DP {{ config('camprent.dp_persen') }}%</dt><dd>{{ rupiah($booking->dp) }}</dd></div>
            <div><dt>Sudah dibayar</dt><dd data-live-dibayar>{{ rupiah($booking->total_dibayar) }}</dd></div>
            <div class="besar"><dt>Sisa</dt><dd data-live-sisa>{{ rupiah($booking->sisa_tagihan) }}</dd></div>
            @if ($booking->equipmentReturn && $booking->equipmentReturn->biaya_tambahan > 0)
                <div><dt>Biaya tambahan</dt><dd>{{ rupiah($booking->equipmentReturn->biaya_tambahan) }} <span class="badge {{ $booking->equipmentReturn->status_bayar->badge() }}">{{ $booking->equipmentReturn->status_bayar->label() }}</span></dd></div>
            @endif
        </dl>

        @if ($tertunda)
            <div class="verifikasi">
                <div class="row between"><strong>⚠️ [Tidak Sesuai] Menunggu verifikasi</strong><span class="node-chip">R2</span></div>
                <p class="small" style="margin:.4rem 0">{{ $tertunda->jenis->label() }} tunai: diterima <strong>{{ rupiah($tertunda->nominal_dibayar) }}</strong>, tagihan <strong>{{ rupiah($tertunda->nominal_tagihan) }}</strong>. Pembayaran tidak dikonfirmasi sampai dapat dipastikan.</p>
                <form method="POST" action="{{ route('pembayaran.koreksi', $tertunda) }}" class="row" style="align-items:flex-end">
                    @csrf
                    <div class="field" style="flex:1;margin:0">
                        <label class="tiny">R3 · Nominal benar setelah dicek ulang</label>
                        <div class="input-rp"><input class="input" name="nominal" data-rupiah inputmode="numeric" value="{{ $tertunda->nominal_tagihan }}" required></div>
                    </div>
                    <button class="btn btn-primary btn-sm">Perbaiki & verifikasi</button>
                </form>
                <form method="POST" action="{{ route('pembayaran.tolak', $tertunda) }}" class="row" style="margin-top:.5rem" data-confirm="Tolak pembayaran ini dan kembalikan uang ke pelanggan?">
                    @csrf
                    <input class="input" name="alasan" placeholder="Alasan (opsional)" style="flex:1">
                    <button class="btn btn-sm btn-danger">Tolak</button>
                </form>
            </div>
        @endif

        <h3 style="margin-top:1rem">Riwayat transaksi</h3>
        <div class="trx-list">
            @forelse ($riwayat as $p)
                <div class="trx">
                    <div>
                        <strong>{{ $p->jenis->label() }}</strong> <span class="muted small">· {{ $p->metode->label() }}</span>
                        <div class="tiny muted">{{ tgl_jam($p->paid_at ?? $p->created_at) }}@if($p->dikonfirmasi_oleh) · {{ $p->dikonfirmasi_oleh }}@endif</div>
                        @if ($p->catatan)<div class="tiny muted" style="white-space:pre-line">{{ $p->catatan }}</div>@endif
                    </div>
                    <div class="right">
                        <div class="num"><strong>{{ rupiah($p->status->value === 'BERHASIL' || $p->status->value === 'MENUNGGU_VERIFIKASI' ? $p->nominal_dibayar : $p->nominal_tagihan) }}</strong></div>
                        <span class="badge {{ $p->status->badge() }}">{{ $p->status->label() }}</span>
                    </div>
                </div>
            @empty
                <div class="empty small">Belum ada transaksi.</div>
            @endforelse
        </div>
        <div class="row" style="margin-top:1rem">@include('partials.aksi-booking', ['booking' => $booking])</div>
    </section>

    {{-- KANAN: terminal pembayaran --}}
    <section class="kasir-term" data-kasir data-tab-awal="{{ $tab }}">
        @if ($tagihan)
            <div class="term-tagihan">
                <span>{{ $tagihan['jenis']->label() }}</span>
                <strong class="num">{{ rupiah($tagihan['nominal']) }}</strong>
            </div>
            <div class="term-tabs" role="tablist">
                <button type="button" role="tab" data-tab="qris">▦ QRIS</button>
                <button type="button" role="tab" data-tab="tunai">💵 Tunai</button>
                <button type="button" role="tab" data-tab="cadangan">🛟 Cadangan</button>
            </div>

            {{-- QRIS --}}
            <div class="term-pane" data-pane="qris">
                @if ($qrAktif)
                    <div class="qr-wrap" data-qr data-status-url="{{ route('pembayaran.status', $qrAktif) }}" data-poll="{{ config('camprent.qris.polling_ms') }}" data-sisa="{{ $qrAktif->sisaDetik() }}">
                        <div class="qr-device">
                            <div class="qr-brand"><span>QRIS</span><small>SIMULASI</small></div>
                            <div class="qr-img">{!! $qrSvg !!}</div>
                            <div class="qr-nominal num">{{ rupiah($qrAktif->nominal_tagihan) }}</div>
                            <div class="qr-merchant">{{ config('camprent.qris.merchant') }}</div>
                        </div>
                        <div class="qr-status" data-qr-status>
                            <span class="pulse"></span>
                            <span><strong>A2 · Menunggu pelanggan membayar…</strong><br><small>Polling status tiap {{ config('camprent.qris.polling_ms') / 1000 }} detik · berlaku <b data-countdown>--:--</b></small></span>
                        </div>
                        <div class="qr-url">
                            <code>{{ $qrUrl }}</code>
                            <button type="button" class="btn btn-sm" data-copy="{{ $qrUrl }}">Salin</button>
                        </div>
                        @if (! empty($jaringan['peringatan']))
                            <div class="term-warn">⚠️ {{ $jaringan['peringatan'][0] }} <a href="{{ route('jaringan.index') }}">Cek jaringan →</a></div>
                        @else
                            <div class="tiny term-muted">Alamat QR: {{ $jaringan['sumber'] }} · <a href="{{ route('jaringan.index') }}">cek jaringan</a></div>
                        @endif
                    </div>
                    <div class="qr-berhasil" data-qr-berhasil hidden>
                        <div class="centang">✓</div>
                        <h2>Pembayaran diterima</h2>
                        <p data-qr-info>Status diperbarui.</p>
                    </div>
                    <div class="qr-gagal" data-qr-gagal hidden>
                        <h3>⌛ [Belum Diterima] QR kedaluwarsa</h3>
                        <p class="small">R1 — ingatkan pelanggan menyelesaikan pembayaran, lalu buat QR baru.</p>
                    </div>
                @else
                    <div class="term-kosong">
                        <div class="qr-ghost" aria-hidden="true"></div>
                        <p>Buat QR untuk <strong>{{ strtolower($tagihan['jenis']->label()) }}</strong> sebesar <strong>{{ rupiah($tagihan['nominal']) }}</strong>. Pelanggan memindai dengan kamera ponsel lalu menekan <em>Konfirmasi</em>.</p>
                    </div>
                @endif
                <form method="POST" action="{{ route('pembayaran.qris', $booking) }}" class="term-actions">
                    @csrf
                    <button class="btn btn-lime btn-lg btn-block" @disabled($tertunda && $tertunda->jenis === $tagihan['jenis'])>
                        {{ $qrAktif ? '↻ Buat QR baru' : '▦ Buat QR '.$tagihan['jenis']->label() }}
                    </button>
                </form>
                @php $ingat = 'Halo '.$booking->nama_pelanggan.', mohon selesaikan pembayaran '.strtolower($tagihan['jenis']->label()).' CampRent '.$booking->kode_booking.' sebesar '.rupiah($tagihan['nominal']).'. Terima kasih.'; @endphp
                <button type="button" class="btn btn-sm btn-ghost term-link" data-copy="{{ $ingat }}">📋 Salin pesan pengingat (R1)</button>
            </div>

            {{-- TUNAI --}}
            <div class="term-pane" data-pane="tunai" hidden>
                <form method="POST" action="{{ route('pembayaran.tunai', $booking) }}" class="stack">
                    @csrf
                    <p class="term-muted small">A3 → D2: nominal sama dengan tagihan → <b>Berhasil</b>. Berbeda → <b>Menunggu verifikasi</b>.</p>
                    <div class="field">
                        <label for="nominal-tunai" style="color:#ccfbf1">Uang diterima</label>
                        <div class="input-rp"><input class="input input-xl" id="nominal-tunai" name="nominal" data-rupiah inputmode="numeric" required placeholder="0"></div>
                    </div>
                    <div class="row">
                        <button type="button" class="btn btn-sm" data-isi-nominal="{{ $tagihan['nominal'] }}" data-target="#nominal-tunai">Uang pas {{ rupiah($tagihan['nominal']) }}</button>
                        <button type="button" class="btn btn-sm" data-isi-nominal="{{ max(0, $tagihan['nominal'] - 5000) }}" data-target="#nominal-tunai">Simulasi kurang Rp 5.000</button>
                    </div>
                    <input class="input" name="catatan" placeholder="Catatan (opsional)">
                    <button class="btn btn-lime btn-lg" @disabled($tertunda && $tertunda->jenis === $tagihan['jenis'])>A5 · Catat pembayaran tunai</button>
                    @if ($tertunda && $tertunda->jenis === $tagihan['jenis'])
                        <p class="term-warn small">Selesaikan dulu pembayaran yang menunggu verifikasi (panel kiri).</p>
                    @endif
                </form>
            </div>

            {{-- CADANGAN --}}
            <div class="term-pane" data-pane="cadangan" hidden>
                <span class="badge badge-demo">SIMULASI / MODE DEMO</span>
                <h3 style="color:#fff;margin-top:.6rem">Tombol cadangan “Tandai DP Berhasil”</h3>
                <p class="term-muted small">Dipakai jika QR tidak bisa dipindai atau jaringan kampus/hotspot gagal. Tersedia juga untuk <b>Pemilik</b> (menu Cadangan DP) dan <b>Pelanggan</b> (halaman <code>/booking/{{ $booking->kode_booking }}</code>). Aksi idempotent — menekan berkali-kali tidak mencatat DP ganda.</p>
                @if ($tagihan['jenis'] === \App\Enums\PaymentType::DP)
                    <form method="POST" action="{{ route('pembayaran.cadangan', $booking) }}" data-confirm="Tandai DP {{ $booking->kode_booking }} berhasil?">
                        @csrf
                        <button class="btn btn-warn btn-lg btn-block">🛟 Tandai DP Berhasil</button>
                    </form>
                @else
                    <p class="term-warn">DP sudah terverifikasi. Tombol cadangan hanya untuk DP.</p>
                @endif
            </div>
        @else
            <div class="term-lunas">
                <div class="centang">✓</div>
                <h2>Tidak ada tagihan aktif</h2>
                <p class="term-muted">A7 → A8 → A9: status pembayaran <strong>{{ $booking->status->label() }}</strong> sudah diinformasikan kepada pelanggan.</p>
                @php $info = 'Halo '.$booking->nama_pelanggan.', status pembayaran CampRent '.$booking->kode_booking.': '.$booking->status->label().'. Dibayar '.rupiah($booking->total_dibayar).' dari '.rupiah($booking->total_biaya).'.'; @endphp
                <button type="button" class="btn" data-copy="{{ $info }}">📋 Salin info status (A8)</button>
            </div>
        @endif
    </section>
</div>
@endsection

@push('scripts')
<script src="{{ aset('js/uc-pembayaran.js') }}"></script>
@endpush
