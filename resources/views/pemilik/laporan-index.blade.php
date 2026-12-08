@extends('layouts.app')
@section('title', 'Laporan Masuk')
@section('body_class', 'uc-pelaporan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pelaporan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Pemilik · kotak masuk</div>
        <h1>Laporan masuk</h1>
        <p>A8 — buka dan periksa laporan yang diserahkan Petugas untuk mengevaluasi kegiatan penyewaan. Laporan bersifat <strong>read-only</strong>.</p>
    </div>
    <div class="page-actions">
        @if ($baru)<span class="badge badge-warn">{{ $baru }} laporan baru</span>@endif
        @include('partials.tombol-diagram', ['slug' => 'pelaporan', 'alur' => ['A7', 'A8']])
    </div>
</div>

<div class="stack">
    @forelse ($reports as $r)
        <a class="inbox-item {{ $r->status->value === 'DISERAHKAN' ? 'baru' : '' }}" href="{{ route('pemilik.laporan.show', $r) }}">
            <span class="inbox-ikon">{{ ['PENYEWAAN' => '🧾', 'PEMBAYARAN' => '💳', 'PENGEMBALIAN' => '↩️'][$r->jenis->value] }}</span>
            <span>
                <strong>{{ $r->jenis->label() }}</strong> · {{ tgl($r->periode_mulai, 'd M') }} – {{ tgl($r->periode_selesai, 'd M Y') }}
                <div class="small muted">dari {{ $r->pembuat?->name ?? 'Petugas' }} · {{ tgl_jam($r->diserahkan_at) }}@if($r->catatan) · “{{ \Illuminate\Support\Str::limit($r->catatan, 60) }}”@endif</div>
            </span>
            <span class="badge {{ $r->status->value === 'DISERAHKAN' ? 'badge-warn' : 'badge-ok' }}">{{ $r->status->label() }}</span>
        </a>
    @empty
        <div class="empty"><span class="ikon">📭</span>Belum ada laporan yang diserahkan Petugas.</div>
    @endforelse
</div>
{{ $reports->links('partials.pager') }}
@endsection
