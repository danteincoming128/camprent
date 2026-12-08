@extends('layouts.app')
@section('title', 'Riwayat Laporan')
@section('body_class', 'uc-pelaporan')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Use case 5 · Pelaporan</div>
        <h1>Laporan yang sudah diserahkan</h1>
        <p>Pemilik membuka laporan dari menu <strong>Laporan Masuk</strong> (read-only).</p>
    </div>
    <div class="page-actions"><a class="btn btn-primary" href="{{ route('pelaporan.index') }}">＋ Buat laporan</a></div>
</div>
@if ($reports->isEmpty())
    <div class="empty"><span class="ikon">📭</span>Belum ada laporan yang diserahkan.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>#</th><th>Jenis</th><th>Periode</th><th>Diserahkan</th><th>Oleh</th><th>Status Pemilik</th></tr></thead>
            <tbody>
            @foreach ($reports as $r)
                <tr>
                    <td class="mono">{{ $r->id }}</td>
                    <td>{{ $r->jenis->label() }}</td>
                    <td>{{ tgl($r->periode_mulai, 'd M') }} – {{ tgl($r->periode_selesai, 'd M Y') }}</td>
                    <td>{{ tgl_jam($r->diserahkan_at) }}</td>
                    <td>{{ $r->pembuat?->name ?? '-' }}</td>
                    <td>@if ($r->dibaca_at)<span class="badge badge-ok">Dibaca {{ tgl_jam($r->dibaca_at) }}</span>@else<span class="badge badge-info">Belum dibaca</span>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $reports->links('partials.pager') }}
@endif
@endsection
