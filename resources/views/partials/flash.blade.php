@if (session('success'))
    <div class="alert alert-success" role="status"><span class="alert-icon">✅</span><div>{{ session('success') }}</div></div>
@endif
@if (session('warning'))
    <div class="alert alert-warning" role="status"><span class="alert-icon">⚠️</span><div>{{ session('warning') }}</div></div>
@endif
@if (session('error'))
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">⛔</span>
        <div>
            {{ session('error') }}
            @if (session('error_node'))
                <div class="small" style="margin-top:.25rem">Cabang diagram: <span class="node-chip">{{ session('error_node') }}</span></div>
            @endif
        </div>
    </div>
@endif
@if ($errors->any())
    <div class="alert alert-error" role="alert">
        <span class="alert-icon">✍️</span>
        <div>
            <strong>Periksa kembali isian berikut:</strong>
            <ul>
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
