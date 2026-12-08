{{-- Isi laporan (dipakai Petugas & Pemilik). $data = hasil ReportService::generate / snapshot. --}}
<div class="kpi-grid">
    @foreach ($data['kpi'] as $k)
        <div class="kpi">
            <div class="kpi-label">{{ $k['label'] }}</div>
            <div class="kpi-value">{{ $k['teks'] }}</div>
            @if ($k['hint'])<div class="kpi-hint">{{ $k['hint'] }}</div>@endif
        </div>
    @endforeach
</div>

<div class="chart-grid">
    @foreach ($data['grafik'] as $g)
        <div class="panel">
            <div class="panel-head"><span>{{ $g['judul'] }}</span><span class="mono tiny">{{ $g['tipe'] === 'bar' ? 'bar' : 'line' }} · svg</span></div>
            <div class="chart" data-chart='@json($g)'></div>
        </div>
    @endforeach
    <div class="panel">
        <div class="panel-head"><span>{{ $data['rincian']['judul'] }}</span><span class="mono tiny">rank</span></div>
        @php $maks = max(1, collect($data['rincian']['data'])->max('value') ?? 1); @endphp
        <div class="hbar">
            @forelse ($data['rincian']['data'] as $r)
                <div class="hbar-row">
                    <span class="hbar-label">{{ $r['label'] }}</span>
                    <span class="hbar-track"><span class="hbar-fill" style="width: {{ round($r['value'] / $maks * 100) }}%"></span></span>
                    <span class="hbar-val">{{ $data['rincian']['format'] === 'rupiah' ? rupiah($r['value']) : number_format($r['value'], 0, ',', '.') }}</span>
                </div>
            @empty
                <div class="muted small">Tidak ada data.</div>
            @endforelse
        </div>
    </div>
</div>

<div class="panel" style="margin-top:1rem">
    <div class="panel-head"><span>Tabel data · {{ count($data['rows']) }} baris</span><span class="mono tiny">{{ $data['jenis'] }} · {{ $data['mulai'] }}..{{ $data['selesai'] }}</span></div>
    <div class="data-table-wrap">
        <table class="data-table">
            <thead><tr>@foreach ($data['kolom'] as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($data['rows'] as $row)
                    <tr>@foreach ($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
