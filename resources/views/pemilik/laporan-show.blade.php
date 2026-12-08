@extends('layouts.app')
@section('title', $report->jenis->label())
@section('body_class', 'uc-pelaporan')

@push('styles')
<link rel="stylesheet" href="{{ aset('css/uc-pelaporan.css') }}">
@endpush

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Pemilik · laporan #{{ $report->id }}</div>
        <h1>{{ $report->jenis->label() }}</h1>
        <p>{{ $data['periode_label'] }} · diserahkan {{ tgl_jam($report->diserahkan_at) }} oleh {{ $report->pembuat?->name ?? 'Petugas' }}</p>
    </div>
    <div class="page-actions">
        <a class="btn" href="{{ route('pemilik.laporan.index') }}">← Kotak masuk</a>
        <a class="btn" href="{{ route('pemilik.laporan.csv', $report) }}">⬇ CSV</a>
        <button type="button" class="btn" onclick="window.print()">🖨 Cetak</button>
    </div>
</div>

@if ($report->catatan)
    <div class="alert alert-info"><span class="alert-icon">💬</span><div><strong>Catatan Petugas:</strong> {{ $report->catatan }}</div></div>
@endif

<div class="dash">
    <div class="dash-bar">
        <span class="readonly-tag">READ-ONLY SNAPSHOT</span>
        <span class="small" style="color:#a5abee">Data dibekukan saat diserahkan ({{ tgl_jam($data['dibuat']) }}). Pemilik hanya dapat membaca, mengunduh, dan mencetak.</span>
    </div>
    <div class="dash-body">
        @include('pelaporan.partials.isi', ['data' => $data])
    </div>
</div>
@endsection

@push('scripts')
<script src="{{ aset('js/mini-chart.js') }}"></script>
@endpush
