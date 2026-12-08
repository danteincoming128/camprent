@extends('layouts.app')
@section('title', 'Diagram Alur')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Activity Diagram · 5 System Use Case</div>
        <h1>Diagram Alur CampRent</h1>
        <p>Diagram dirender langsung dari file <code>.drawio</code> di <code>resources/diagrams</code> memakai parser JavaScript buatan sendiri — bukan gambar statis. Tabel komponen di bawah dihitung otomatis dari XML.</p>
    </div>
    <div class="page-actions">
        <span class="badge badge-muted">Tanpa library eksternal · jalan offline</span>
    </div>
</div>

<div class="card" style="margin-bottom:1rem">
    <div class="card-title"><h2>Ringkasan jumlah komponen per diagram</h2><span class="small muted">klik baris untuk membuka diagram</span></div>
    <div class="table-wrap">
        <table class="table ringkasan-tabel" data-ringkasan>
            <thead><tr><th>Diagram</th><th>Initial</th><th>Action</th><th>Decision</th><th>Merge</th><th>Control Flow</th><th>Guard</th><th>Swimlane</th><th>Activity Final</th><th>Flow Final</th><th>Fork/Join</th></tr></thead>
            <tbody><tr><td colspan="11" class="muted">Memuat 5 file .drawio…</td></tr></tbody>
        </table>
    </div>
</div>

<div class="alur-tabs" role="tablist" data-tabs>
    @foreach ($diagram as $i => $d)
        <button type="button" class="alur-tab" role="tab" data-slug="{{ $d['slug'] }}" aria-selected="false">
            <span class="no">UC{{ $i + 1 }}</span> {{ $d['judul'] }}
        </button>
    @endforeach
</div>

<div class="row between" style="margin-bottom:.5rem">
    <div class="small muted" data-info-diagram>—</div>
    <div class="small muted">Tips: pilih <strong>Pilih cabang manual</strong> lalu <strong>▶ Putar Alur</strong> untuk presentasi tiap guard condition.</div>
</div>
<div class="alur-canvas"><div class="dv-host" data-alur-host style="height:100%"></div></div>

<div class="card" style="margin-top:1rem">
    <div class="card-title">
        <h2>Tabel komponen — <span data-judul-tabel>…</span></h2>
        <span class="small muted">dihitung otomatis dari XML</span>
    </div>
    <div class="table-wrap">
        <table class="table komponen-tabel">
            <thead><tr><th>Simbol</th><th>Komponen</th><th class="center">Jumlah</th><th>Fungsi</th><th>Contoh dari diagram</th></tr></thead>
            <tbody data-tabel-komponen><tr><td colspan="5" class="muted">Memuat…</td></tr></tbody>
        </table>
    </div>
</div>

<script type="application/json" id="alur-data">@json($diagram)</script>
@endsection

@push('scripts')
<script src="{{ aset('js/alur.js') }}"></script>
@endpush
