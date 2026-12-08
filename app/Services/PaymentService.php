<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\ReturnPaymentStatus;
use App\Exceptions\AlurException;
use App\Models\Booking;
use App\Models\EquipmentReturn;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Use case 2 — Pembayaran Penyewaan.
 *
 * Diagram: A1 tampilkan tagihan -> A2 pelanggan bayar -> A3/D1 diterima? -> A4/D2 sesuai?
 *          -> A5 input data -> A6 simpan -> D3 nominal sama? -> A7 update status -> A8/A9 informasi.
 *
 * Pembayaran QRIS adalah SIMULASI: QR berisi URL halaman /qris/{token} yang dibuka
 * di ponsel pelanggan. Tidak ada payment gateway nyata.
 */
class PaymentService
{
    /**
     * Tagihan yang sedang aktif untuk sebuah pesanan (node A1).
     *
     * @return array{jenis: PaymentType, nominal: int, return: ?EquipmentReturn}|null
     */
    public function tagihanAktif(Booking $booking): ?array
    {
        $booking->loadMissing('equipmentReturn');

        return match ($booking->status) {
            BookingStatus::MENUNGGU_DP => [
                'jenis' => PaymentType::DP,
                'nominal' => max(0, $booking->dp - $booking->total_dibayar),
                'return' => null,
            ],
            BookingStatus::DP_TERVERIFIKASI => $booking->sisa_tagihan > 0 ? [
                'jenis' => PaymentType::PELUNASAN,
                'nominal' => $booking->sisa_tagihan,
                'return' => null,
            ] : null,
            BookingStatus::SELESAI => ($r = $booking->equipmentReturn)
                && $r->status_bayar === ReturnPaymentStatus::BELUM_LUNAS
                && $r->sisa_biaya > 0 ? [
                    'jenis' => PaymentType::BIAYA_TAMBAHAN,
                    'nominal' => $r->sisa_biaya,
                    'return' => $r,
                ] : null,
            default => null,
        };
    }

    /** Membuat QR simulasi QRIS untuk tagihan aktif. QR lama (jenis sama) dikedaluwarsakan. */
    public function buatQris(Booking $booking, ?User $petugas): Payment
    {
        return DB::transaction(function () use ($booking, $petugas) {
            $booking = $this->kunciBooking($booking->id);
            $tagihan = $this->tagihanAktif($booking)
                ?? throw new AlurException('Tidak ada tagihan aktif untuk pesanan ini.', 'A1');

            $this->pastikanTidakAdaVerifikasiTertunda($booking, $tagihan['jenis']);
            $this->kedaluwarsakanQrLama($booking, $tagihan['jenis']);

            return Payment::create([
                'booking_id' => $booking->id,
                'equipment_return_id' => $tagihan['return']?->id,
                'jenis' => $tagihan['jenis'],
                'metode' => PaymentMethod::QRIS,
                'nominal_tagihan' => $tagihan['nominal'],
                'nominal_dibayar' => 0,
                'status' => PaymentStatus::MENUNGGU,
                'qris_token' => $this->tokenBaru(),
                'expires_at' => now()->addSeconds((int) config('camprent.qris.ttl', 600)),
                'user_id' => $petugas?->id,
            ]);
        });
    }

    /** Dipanggil polling layar Petugas tiap 2 detik. QR yang lewat waktu ditandai KEDALUWARSA. */
    public function segarkanStatus(Payment $payment): Payment
    {
        if ($payment->isExpired()) {
            Payment::whereKey($payment->id)
                ->where('status', PaymentStatus::MENUNGGU->value)
                ->update(['status' => PaymentStatus::KEDALUWARSA->value, 'updated_at' => now()]);
        }

        return $payment->fresh(['booking.equipmentReturn']);
    }

    /**
     * Pelanggan menekan "Konfirmasi Pembayaran" di halaman /qris/{token} (simulasi).
     * Idempotent: konfirmasi kedua untuk QR yang sudah BERHASIL tidak mengubah apa pun.
     */
    public function konfirmasiQris(string $token, string $oleh = 'Pelanggan (scan QRIS)'): Payment
    {
        return DB::transaction(function () use ($token, $oleh) {
            $payment = Payment::where('qris_token', $token)->lockForUpdate()->first()
                ?? throw new AlurException('Kode QR tidak dikenal.');

            if ($payment->status === PaymentStatus::BERHASIL) {
                return $payment;
            }
            if ($payment->isExpired()) {
                throw new AlurException('QR sudah kedaluwarsa. Minta Petugas membuat QR baru.', 'R1');
            }
            if ($payment->status !== PaymentStatus::MENUNGGU) {
                throw new AlurException('QR ini sudah tidak berlaku ('.$payment->status->label().').', 'R1');
            }

            $booking = $this->kunciBooking($payment->booking_id);
            $tagihan = $this->tagihanAktif($booking);
            if ($tagihan === null || $tagihan['jenis'] !== $payment->jenis) {
                throw new AlurException('Tagihan ini sudah diselesaikan dengan cara lain.', 'A8');
            }

            $this->tandaiBerhasil($payment, $payment->nominal_tagihan, $oleh);
            $this->terapkan($booking, $payment);

            return $payment->fresh();
        });
    }

    /**
     * Pembayaran tunai dicatat Petugas (node A3 -> D2).
     * Nominal sama dengan tagihan  -> BERHASIL.
     * Nominal berbeda              -> MENUNGGU_VERIFIKASI (cabang [Tidak Sesuai], R2).
     */
    public function bayarTunai(Booking $booking, int $nominal, ?User $petugas, ?string $catatan = null): Payment
    {
        return DB::transaction(function () use ($booking, $nominal, $petugas, $catatan) {
            $booking = $this->kunciBooking($booking->id);
            $tagihan = $this->tagihanAktif($booking)
                ?? throw new AlurException('Tidak ada tagihan aktif untuk pesanan ini.', 'A1');

            $this->pastikanTidakAdaVerifikasiTertunda($booking, $tagihan['jenis']);
            $this->kedaluwarsakanQrLama($booking, $tagihan['jenis']);

            $sesuai = $nominal === $tagihan['nominal'];
            $payment = Payment::create([
                'booking_id' => $booking->id,
                'equipment_return_id' => $tagihan['return']?->id,
                'jenis' => $tagihan['jenis'],
                'metode' => PaymentMethod::TUNAI,
                'nominal_tagihan' => $tagihan['nominal'],
                'nominal_dibayar' => $nominal,
                'status' => $sesuai ? PaymentStatus::BERHASIL : PaymentStatus::MENUNGGU_VERIFIKASI,
                'paid_at' => $sesuai ? now() : null,
                'dikonfirmasi_oleh' => $sesuai ? 'Petugas: '.($petugas?->name ?? '-') : null,
                'catatan' => $sesuai
                    ? $catatan
                    : trim('Nominal diterima '.rupiah($nominal).' tidak sama dengan tagihan '.rupiah($tagihan['nominal']).'. '.($catatan ?? '')),
                'user_id' => $petugas?->id,
            ]);

            if ($sesuai) {
                $this->terapkan($booking, $payment);
            }

            return $payment;
        });
    }

    /**
     * Cabang [Tidak Sama] (D3 -> R3): Petugas memeriksa kembali transaksi dan memperbaiki pencatatan.
     */
    public function koreksi(Payment $payment, int $nominalBenar, ?User $petugas, ?string $catatan = null): Payment
    {
        return DB::transaction(function () use ($payment, $nominalBenar, $petugas, $catatan) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== PaymentStatus::MENUNGGU_VERIFIKASI) {
                throw new AlurException('Hanya pembayaran berstatus "Menunggu verifikasi" yang dapat dikoreksi.');
            }

            $booking = $this->kunciBooking($payment->booking_id);
            $payment->nominal_dibayar = $nominalBenar;
            $payment->catatan = trim(($payment->catatan ?? '')."\nKoreksi oleh ".($petugas?->name ?? '-').': '.rupiah($nominalBenar).($catatan ? ' — '.$catatan : ''));

            if ($nominalBenar === $payment->nominal_tagihan) {
                $tagihan = $this->tagihanAktif($booking);
                if ($tagihan === null || $tagihan['jenis'] !== $payment->jenis || $tagihan['nominal'] !== $payment->nominal_tagihan) {
                    throw new AlurException('Tagihan sudah berubah. Tolak pembayaran ini lalu catat ulang.');
                }
                $this->tandaiBerhasil($payment, $nominalBenar, 'Petugas: '.($petugas?->name ?? '-').' (setelah koreksi)');
                $this->terapkan($booking, $payment);
            } else {
                $payment->save();
            }

            return $payment->fresh();
        });
    }

    /** Petugas tidak mengonfirmasi pembayaran (node R2) dan menolaknya. */
    public function tolak(Payment $payment, ?User $petugas, ?string $alasan = null): Payment
    {
        return DB::transaction(function () use ($payment, $petugas, $alasan) {
            $payment = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status !== PaymentStatus::MENUNGGU_VERIFIKASI) {
                throw new AlurException('Hanya pembayaran berstatus "Menunggu verifikasi" yang dapat ditolak.');
            }
            $payment->status = PaymentStatus::DITOLAK;
            $payment->catatan = trim(($payment->catatan ?? '')."\nDitolak oleh ".($petugas?->name ?? '-').($alasan ? ': '.$alasan : '').'. Uang dikembalikan ke pelanggan.');
            $payment->save();

            return $payment;
        });
    }

    /**
     * Tombol cadangan "Tandai DP Berhasil" — dipakai Petugas, Pemilik, atau Pelanggan
     * jika QR/jaringan gagal. Idempotent: bila DP sudah terverifikasi, tidak ada perubahan.
     *
     * @return array{sudah: bool, payment: ?Payment, booking: Booking}
     */
    public function tandaiDpBerhasil(Booking $booking, string $oleh, ?User $user = null): array
    {
        return DB::transaction(function () use ($booking, $oleh, $user) {
            $booking = $this->kunciBooking($booking->id);

            if ($booking->status !== BookingStatus::MENUNGGU_DP) {
                $dp = Payment::where('booking_id', $booking->id)
                    ->where('jenis', PaymentType::DP->value)
                    ->where('status', PaymentStatus::BERHASIL->value)
                    ->latest('id')->first();

                if ($booking->status === BookingStatus::DIBATALKAN) {
                    throw new AlurException('Pesanan sudah dibatalkan.');
                }

                return ['sudah' => true, 'payment' => $dp, 'booking' => $booking];
            }

            $this->pastikanTidakAdaVerifikasiTertunda($booking, PaymentType::DP);

            $nominal = max(0, $booking->dp - $booking->total_dibayar);
            $pending = Payment::where('booking_id', $booking->id)
                ->where('jenis', PaymentType::DP->value)
                ->where('status', PaymentStatus::MENUNGGU->value)
                ->latest('id')->lockForUpdate()->first();

            if ($pending) {
                $pending->catatan = 'Ditandai berhasil lewat tombol cadangan.';
                $pending->nominal_tagihan = $nominal;
                $this->tandaiBerhasil($pending, $nominal, 'Cadangan: '.$oleh);
                $payment = $pending;
            } else {
                $payment = Payment::create([
                    'booking_id' => $booking->id,
                    'jenis' => PaymentType::DP,
                    'metode' => PaymentMethod::CADANGAN,
                    'nominal_tagihan' => $nominal,
                    'nominal_dibayar' => $nominal,
                    'status' => PaymentStatus::BERHASIL,
                    'paid_at' => now(),
                    'dikonfirmasi_oleh' => 'Cadangan: '.$oleh,
                    'catatan' => 'Simulasi/mode demo — QR atau jaringan tidak dapat dipakai.',
                    'user_id' => $user?->id,
                ]);
            }

            $this->terapkan($booking, $payment);

            return ['sudah' => false, 'payment' => $payment, 'booking' => $booking->fresh()];
        });
    }

    /** Data JSON untuk polling layar kasir. */
    public function payload(Payment $payment): array
    {
        $payment->loadMissing('booking.equipmentReturn');
        $booking = $payment->booking;

        return [
            'id' => $payment->id,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'berhasil' => $payment->status === PaymentStatus::BERHASIL,
            'sisa_detik' => $payment->sisaDetik(),
            'paid_at' => $payment->paid_at?->format('H:i:s'),
            'dikonfirmasi_oleh' => $payment->dikonfirmasi_oleh,
            'booking_status' => $booking->status->value,
            'booking_status_label' => $booking->status->label(),
            'total_dibayar' => $booking->total_dibayar,
            'sisa_tagihan' => $booking->sisa_tagihan,
        ];
    }

    /**
     * Hitung ulang total dibayar & status pesanan dari catatan pembayaran (node A6 + A7).
     * Dipakai juga oleh PickupService setelah rincian pesanan diubah.
     */
    public function hitungUlangBooking(Booking $booking): Booking
    {
        $dibayar = (int) Payment::where('booking_id', $booking->id)
            ->whereIn('jenis', [PaymentType::DP->value, PaymentType::PELUNASAN->value])
            ->where('status', PaymentStatus::BERHASIL->value)
            ->sum('nominal_dibayar');

        $booking->total_dibayar = $dibayar;

        if ($booking->isStatus(BookingStatus::MENUNGGU_DP, BookingStatus::DP_TERVERIFIKASI, BookingStatus::LUNAS)) {
            $booking->status = match (true) {
                $dibayar >= $booking->total_biaya => BookingStatus::LUNAS,
                $dibayar >= $booking->dp && $dibayar > 0 => BookingStatus::DP_TERVERIFIKASI,
                default => BookingStatus::MENUNGGU_DP,
            };
        }

        $booking->save();

        return $booking;
    }

    private function terapkan(Booking $booking, Payment $payment): void
    {
        if ($payment->jenis === PaymentType::BIAYA_TAMBAHAN) {
            $returnId = $payment->equipment_return_id ?? $booking->equipmentReturn?->id;
            $return = $returnId ? EquipmentReturn::whereKey($returnId)->lockForUpdate()->first() : null;
            if ($return) {
                $dibayar = (int) Payment::where('equipment_return_id', $return->id)
                    ->where('jenis', PaymentType::BIAYA_TAMBAHAN->value)
                    ->where('status', PaymentStatus::BERHASIL->value)
                    ->sum('nominal_dibayar');
                $return->biaya_dibayar = $dibayar;
                $return->status_bayar = $dibayar >= $return->biaya_tambahan
                    ? ReturnPaymentStatus::LUNAS
                    : ReturnPaymentStatus::BELUM_LUNAS;
                $return->save();
            }

            return;
        }

        $this->hitungUlangBooking($booking);
    }

    private function tandaiBerhasil(Payment $payment, int $nominal, string $oleh): void
    {
        $payment->status = PaymentStatus::BERHASIL;
        $payment->nominal_dibayar = $nominal;
        $payment->paid_at = now();
        $payment->dikonfirmasi_oleh = $oleh;
        $payment->save();
    }

    private function kunciBooking(int $id): Booking
    {
        return Booking::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function kedaluwarsakanQrLama(Booking $booking, PaymentType $jenis): void
    {
        Payment::where('booking_id', $booking->id)
            ->where('jenis', $jenis->value)
            ->where('status', PaymentStatus::MENUNGGU->value)
            ->update([
                'status' => PaymentStatus::KEDALUWARSA->value,
                'catatan' => 'Digantikan oleh transaksi yang lebih baru.',
                'updated_at' => now(),
            ]);
    }

    private function pastikanTidakAdaVerifikasiTertunda(Booking $booking, PaymentType $jenis): void
    {
        $ada = Payment::where('booking_id', $booking->id)
            ->where('jenis', $jenis->value)
            ->where('status', PaymentStatus::MENUNGGU_VERIFIKASI->value)
            ->exists();

        if ($ada) {
            throw new AlurException('Masih ada pembayaran '.strtolower($jenis->label()).' yang menunggu verifikasi. Koreksi atau tolak dulu pembayaran tersebut.', 'R2');
        }
    }

    private function tokenBaru(): string
    {
        do {
            $token = Str::lower(Str::random(32));
        } while (Payment::where('qris_token', $token)->exists());

        return $token;
    }
}
