{{-- Tombol lanjut ke use case berikutnya sesuai status pesanan --}}
@php $s = $booking->status; @endphp
@if (in_array($s, [\App\Enums\BookingStatus::MENUNGGU_DP, \App\Enums\BookingStatus::DP_TERVERIFIKASI]))
    <a class="btn btn-sm" style="--b:#0f766e;color:#0f766e" href="{{ route('pembayaran.kasir', $booking) }}">💳 Kasir</a>
@endif
@if (in_array($s, [\App\Enums\BookingStatus::MENUNGGU_DP, \App\Enums\BookingStatus::DP_TERVERIFIKASI, \App\Enums\BookingStatus::LUNAS]))
    <a class="btn btn-sm" style="--b:#b45309;color:#b45309" href="{{ route('pengambilan.show', $booking) }}">📦 Pengambilan</a>
@endif
@if ($s === \App\Enums\BookingStatus::SEDANG_DISEWA || ($s === \App\Enums\BookingStatus::SELESAI && $booking->relationLoaded('equipmentReturn') && $booking->equipmentReturn))
    <a class="btn btn-sm" style="--b:#be123c;color:#be123c" href="{{ route('pengembalian.show', $booking) }}">↩️ Pengembalian</a>
@endif
