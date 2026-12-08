@extends('layouts.app')
@section('title', 'Inventaris')

@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Status peralatan</div>
        <h1>Inventaris</h1>
        <p>Stok tersedia = stok total − perlu diperbaiki − dipesan/disewa pada tanggal tersebut. Unit rusak dari pengembalian masuk kolom <strong>Perlu diperbaiki</strong>.</p>
    </div>
</div>
<div class="table-wrap">
    <table class="table">
        <thead><tr><th>Peralatan</th><th>Kategori</th><th class="num">Harga/hari</th><th class="num">Stok total</th><th class="num">Sedang disewa</th><th class="num">Perlu diperbaiki</th><th class="num">Tersedia hari ini</th><th></th></tr></thead>
        <tbody>
        @foreach ($equipments as $e)
            <tr>
                <td>{{ $e->emoji }} <strong>{{ $e->nama }}</strong></td>
                <td>{{ $e->kategori }}</td>
                <td class="num">{{ rupiah($e->harga_sewa_per_hari) }}</td>
                <td class="num">{{ $e->stok_total }}</td>
                <td class="num">@if ($disewa[$e->id] ?? 0)<span class="badge badge-amber">{{ $disewa[$e->id] }}</span>@else 0 @endif</td>
                <td class="num">@if ($e->stok_rusak)<span class="badge badge-danger">{{ $e->stok_rusak }}</span>@else 0 @endif</td>
                <td class="num"><strong>{{ $tersedia[$e->id] ?? 0 }}</strong></td>
                <td>
                    @if ($e->stok_rusak)
                        <form method="POST" action="{{ route('inventaris.perbaiki', $e) }}" class="row" style="gap:.3rem;flex-wrap:nowrap">
                            @csrf
                            <input class="input" style="width:64px;padding:.35rem" type="number" name="jumlah" min="1" max="{{ $e->stok_rusak }}" value="1">
                            <button class="btn btn-sm">🔧 Selesai diperbaiki</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection
