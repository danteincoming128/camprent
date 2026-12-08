{{-- Modal "Lihat Diagram Alur": merender file .drawio langsung memakai parser JS sendiri. --}}
<dialog class="modal" id="modal-diagram" aria-labelledby="modal-diagram-judul">
    <div class="modal-head">
        <div>
            <div class="eyebrow" style="margin:0">Activity Diagram</div>
            <h2 id="modal-diagram-judul">Diagram Alur</h2>
        </div>
        <div class="row">
            <a class="btn btn-sm btn-ghost" href="{{ route('alur') }}" data-modal-link>Buka halaman Alur ↗</a>
            <button type="button" class="btn btn-sm" data-modal-close>Tutup ✕</button>
        </div>
    </div>
    <div class="modal-body">
        <div class="dv-host" data-modal-host style="height: min(68vh, 680px)"></div>
    </div>
    <div class="modal-foot">
        <span><span class="dv-legend-active"></span> Node bersinar = posisi layar saat ini di diagram</span>
        <span>· Seret untuk menggeser · Roda mouse / cubit untuk zoom</span>
    </div>
</dialog>
