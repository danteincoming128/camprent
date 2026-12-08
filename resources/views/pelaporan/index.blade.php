@extends('layouts.app')
@section('title', 'Pelaporan')
@section('body_class', 'uc-pelaporan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pelaporan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 5 · Pelaporan Penyewaan</div>
        <h1>Laporan & analitik</h1>
        <p>Pilih jenis laporan dan periode. Sistem mengambil, mengolah, dan memvalidasi data sebelum laporan bisa diserahkan ke Pemilik.</p>
    </div>
    <div class="page-actions">
        <a class="btn" href="{{ route('pelaporan.riwayat') }}">📤 Riwayat terkirim</a>
        @include('partials.tombol-diagram', ['slug' => 'pelaporan', 'alur' => $alur])
    </div>
</div>

<div class="dash">
    <form class="dash-bar" method="GET" action="{{ route('pelaporan.index') }}" data-filter-laporan>
        <div class="seg" role="radiogroup" aria-label="Jenis laporan">
            <span class="seg-label">A2 · jenis</span>
            @foreach ($jenisOpsi as $j)
                <label><input type="radio" name="jenis" value="{{ $j->value }}" @checked($input['jenis'] === $j->value)><span>{{ ucfirst(strtolower($j->value)) }}</span></label>
            @endforeach
        </div>
        <div class="periode">
            <span class="seg-label">A3 · periode</span>
            <input type="date" name="mulai" value="{{ $input['mulai'] }}" class="dash-input">
            <span>→</span>
            <input type="date" name="selesai" value="{{ $input['selesai'] }}" class="dash-input">
            <div class="preset">
                <button type="button" data-preset="7">7h</button>
                <button type="button" data-preset="30">30h</button>
                <button type="button" data-preset="bulan">Bulan ini</button>
                <button type="button" data-preset="tahunlalu">Tahun lalu</button>
            </div>
        </div>
        <button class="btn btn-run">▶ Proses (A4)</button>
    </form>

    @if ($validasi)
        <div class="alert alert-error" style="margin:1rem"><span class="alert-icon">✍️</span><div>@foreach ($validasi->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>
    @endif

    @php
        $tahap = $data['pipeline'] ?? [
            ['tahap' => 'Extract', 'info' => 'menunggu'], ['tahap' => 'Transform', 'info' => 'menunggu'],
            ['tahap' => 'Validate', 'info' => 'menunggu'], ['tahap' => 'Publish', 'info' => 'menunggu'],
        ];
        $statusTahap = function ($i) use ($data) {
            if (! $data) return 'idle';
            if ($data['kosong']) return $i === 0 ? 'warn' : 'idle';
            if ($i === 2) return $data['lengkap'] ? 'ok' : 'warn';
            if ($i === 3) return $data['lengkap'] ? 'ok' : 'block';
            return 'ok';
        };
    @endphp
    <div class="pipeline">
        @foreach ($tahap as $i => $t)
            <div class="stage {{ $statusTahap($i) }}">
                <span class="lamp"></span>
                <div><strong>{{ $t['tahap'] }}</strong><small>{{ $t['info'] }}</small></div>
            </div>
            @if (! $loop->last)<span class="pipe-arrow">→</span>@endif
        @endforeach
    </div>

    <div class="dash-body">
        @if (! $data)
            <div class="dash-empty">
                <div class="big">⌁</div>
                <h2>Pilih jenis & periode, lalu tekan Proses</h2>
                <p>Contoh: <a href="{{ route('pelaporan.index', ['jenis' => 'PENYEWAAN', 'mulai' => today()->subDays(29)->toDateString(), 'selesai' => today()->toDateString()]) }}">penyewaan 30 hari terakhir</a>.</p>
            </div>
        @elseif ($data['kosong'])
            <div class="dash-empty warn">
                <div class="big">∅</div>
                <h2>[Tidak Tersedia] Data laporan belum tersedia</h2>
                <p><span class="node-chip">R1</span> Tidak ada {{ strtolower($data['jenis_label']) }} pada {{ $data['periode_label'] }}. Periksa kembali jenis dan periode laporan.</p>
            </div>
        @else
            <div class="laporan-judul">
                <div>
                    <div class="mono tiny" style="color:var(--accent-2)">A5 · REPORT</div>
                    <h2>{{ $data['jenis_label'] }}</h2>
                    <div class="small">{{ $data['periode_label'] }} · diproses {{ tgl_jam($data['dibuat']) }}</div>
                </div>
            </div>
            @include('pelaporan.partials.isi', ['data' => $data])
        @endif
    </div>
</div>

@if ($data && ! $data['kosong'])
    <div class="grid grid-2" style="margin-top:1rem">
        <div class="card qc">
            <div class="card-title">
                <h2>A6 · Pemeriksaan kelengkapan</h2>
                @if ($data['lengkap'])<span class="badge badge-ok">[Lengkap]</span>@else<span class="badge badge-danger">[Belum Lengkap]</span>@endif
            </div>
            @if (count($data['masalah']))
                <ul class="qc-list">
                    @foreach ($data['masalah'] as $m)
                        <li class="{{ $m['tingkat'] }}">
                            <span class="qc-ikon">{{ $m['tingkat'] === 'blokir' ? '✕' : 'i' }}</span>
                            <div><strong class="mono">{{ $m['ref'] }}</strong> — {{ $m['pesan'] }}</div>
                            <a class="btn btn-sm" href="{{ $m['route'] }}">{{ $m['aksi'] }} →</a>
                        </li>
                    @endforeach
                </ul>
                @unless ($data['lengkap'])
                    <p class="small muted"><span class="node-chip">R2</span> Telusuri dan perbaiki pencatatan di atas, lalu tekan <strong>Proses</strong> lagi (kembali ke M2).</p>
                @endunless
            @else
                <p class="ck">✓ Semua pencatatan pada periode ini sudah diperbarui.</p>
            @endif
        </div>

        <div class="card">
            <h2>A7 · Serahkan ke Pemilik</h2>
            <form method="POST" action="{{ route('pelaporan.serahkan') }}" class="stack">
                @csrf
                <input type="hidden" name="jenis" value="{{ $data['jenis'] }}">
                <input type="hidden" name="mulai" value="{{ $data['mulai'] }}">
                <input type="hidden" name="selesai" value="{{ $data['selesai'] }}">
                <textarea class="input" name="catatan" rows="2" placeholder="Catatan untuk Pemilik (opsional)"></textarea>
                <button class="btn btn-primary btn-lg" @disabled(! $data['lengkap'])>📤 Serahkan laporan</button>
                @unless ($data['lengkap'])<span class="small muted">Tombol aktif setelah laporan lengkap.</span>@endunless
            </form>
            <hr>
            <div class="label">D3 · Perlu disimpan / dicetak? <span class="node-chip">R3</span></div>
            <div class="row" style="margin-top:.4rem">
                <a class="btn" href="{{ route('pelaporan.csv', ['jenis' => $data['jenis'], 'mulai' => $data['mulai'], 'selesai' => $data['selesai']]) }}">⬇ Unduh CSV</a>
                <button type="button" class="btn" onclick="window.print()">🖨 Cetak</button>
            </div>
        </div>
    </div>
@endif

@if ($terkirim->count())
    <div class="card" style="margin-top:1rem">
        <div class="card-title"><h2>Terakhir diserahkan</h2><a href="{{ route('pelaporan.riwayat') }}">Semua →</a></div>
        <div class="list">
            @foreach ($terkirim as $r)
                <div class="list-item"><span>{{ $r->jenis->label() }} · {{ tgl($r->periode_mulai, 'd M') }} – {{ tgl($r->periode_selesai, 'd M Y') }}</span><span class="badge {{ $r->status->value === 'DIBACA' ? 'badge-ok' : 'badge-info' }}">{{ $r->status->value === 'DIBACA' ? 'Dibaca Pemilik' : 'Terkirim' }}</span></div>
            @endforeach
        </div>
    </div>
@endif
@endsection

@push('scripts')
<script src="{{ aset('js/mini-chart.js') }}"></script>
<script src="{{ aset('js/uc-pelaporan.js') }}"></script>
@endpush
