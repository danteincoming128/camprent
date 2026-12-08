{{-- @include('partials.tombol-diagram', ['slug' => 'pembayaran', 'alur' => ['A1','D1']]) --}}
@php $alur = $alur ?? []; $judulDiagram = config('camprent.diagrams.'.$slug.'.judul', $slug); @endphp
<div class="row" style="gap:.5rem">
    @if (count($alur))
        <span class="posisi-alur" title="Node activity diagram untuk keadaan layar ini">
            Posisi di diagram:
            @foreach ($alur as $node)<span class="node-chip">{{ $node }}</span>@endforeach
        </span>
    @endif
    <button type="button" class="btn btn-outline btn-sm"
            data-diagram-open
            data-url="{{ route('alur.xml', $slug) }}"
            data-judul="{{ $judulDiagram }}"
            data-highlight="{{ implode(',', $alur) }}">
        🗺️ Lihat Diagram Alur
    </button>
</div>
