<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentType;
use App\Enums\PickupStatus;
use App\Exceptions\AlurException;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Equipment;
use App\Models\Payment;
use App\Models\Pickup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Use case 3 — Pengambilan Peralatan.
 *
 * Diagram:
 *  M1 -> A1 buka pesanan -> A2 periksa -> D1 pembayaran memenuhi?
 *        [Belum Memenuhi] -> R1 tunda -> M1
 *  [Memenuhi] -> M2 -> A3 siapkan -> D2 lengkap & layak?
 *        [Tidak Layak] -> R2 beri tahu + pilihan pengganti -> [Pelanggan Setuju] -> R3 perbarui pesanan -> M2
 *  [Lengkap dan Layak] -> A4 catat kondisi awal -> M3 -> D3 pelanggan datang?
 *        [Tidak Datang] -> R4 catat + jadwal baru -> M3
 *  [Datang] -> A5 pelanggan memeriksa -> A6/A7 pelunasan -> A8 serahkan -> A9 diterima
 *        -> A10 catat waktu & jumlah -> A11 simpan, status "sedang disewa".
 */
class PickupService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly PaymentService $payments,
    ) {}

    /** Decision D1: apakah status pembayaran memenuhi ketentuan pengambilan? */
    public function pembayaranMemenuhi(Booking $booking): bool
    {
        return $booking->isStatus(BookingStatus::DP_TERVERIFIKASI, BookingStatus::LUNAS);
    }

    /**
     * A1 + A2: membuka pesanan. Jika D1 terpenuhi, pengambilan masuk tahap persiapan (M2).
     */
    public function buka(Booking $booking, ?User $petugas): ?Pickup
    {
        $pickup = $booking->pickup;

        if (! $this->pembayaranMemenuhi($booking)) {
            return $pickup;
        }

        return DB::transaction(function () use ($booking, $pickup, $petugas) {
            if ($pickup === null) {
                $pickup = Pickup::create([
                    'booking_id' => $booking->id,
                    'status' => PickupStatus::PERSIAPAN,
                    'petugas_id' => $petugas?->id,
                ]);
                $this->catat($pickup, 'D1', 'PEMBAYARAN_MEMENUHI', 'Status pembayaran: '.$booking->status->label().'. Lanjut menyiapkan peralatan.', $petugas);
            } elseif ($pickup->status === PickupStatus::DITUNDA) {
                $pickup->update(['status' => PickupStatus::PERSIAPAN]);
                $this->catat($pickup, 'D1', 'PEMBAYARAN_MEMENUHI', 'Pembayaran sudah diverifikasi. Penundaan dicabut.', $petugas);
            }

            return $pickup->fresh();
        });
    }

    /** R1: menunda penyerahan sampai pembayaran yang diwajibkan diverifikasi. */
    public function tunda(Booking $booking, ?User $petugas, ?string $catatan = null): Pickup
    {
        if ($this->pembayaranMemenuhi($booking)) {
            throw new AlurException('Pembayaran pesanan ini sudah memenuhi ketentuan, tidak perlu ditunda.');
        }
        if ($booking->status !== BookingStatus::MENUNGGU_DP) {
            throw new AlurException('Pesanan berstatus "'.$booking->status->label().'" tidak dapat diproses pengambilannya.');
        }

        return DB::transaction(function () use ($booking, $petugas, $catatan) {
            $pickup = Pickup::firstOrCreate(
                ['booking_id' => $booking->id],
                ['status' => PickupStatus::DITUNDA, 'petugas_id' => $petugas?->id],
            );
            $pickup->update(['status' => PickupStatus::DITUNDA]);
            $this->catat($pickup, 'R1', 'DITUNDA', trim('DP belum terverifikasi — penyerahan ditunda. '.($catatan ?? '')), $petugas);

            return $pickup;
        });
    }

    /**
     * A3 + D2 (+ A4 bila layak).
     *
     * @param  array<int, array{layak:int|string, kondisi?:string, catatan?:string}>  $input  [booking_item_id => ...]
     * @return array{layak: bool, masalah: array}
     */
    public function siapkan(Booking $booking, array $input, ?User $petugas): array
    {
        return DB::transaction(function () use ($booking, $input, $petugas) {
            $pickup = $this->kunciPickup($booking, PickupStatus::PERSIAPAN);
            $booking->load('items.equipment');

            $masalah = [];
            foreach ($booking->items as $item) {
                $layak = (int) ($input[$item->id]['layak'] ?? $item->jumlah);
                if ($layak < 0 || $layak > $item->jumlah) {
                    throw new AlurException('Jumlah layak untuk '.$item->equipment->nama.' harus antara 0 dan '.$item->jumlah.'.');
                }
                if ($layak < $item->jumlah) {
                    $masalah[] = [
                        'booking_item_id' => $item->id,
                        'equipment_id' => $item->equipment_id,
                        'nama' => $item->equipment->nama,
                        'tidak_layak' => $item->jumlah - $layak,
                    ];
                }
            }

            $this->catat($pickup, 'A3', 'DISIAPKAN', 'Peralatan disiapkan sesuai daftar pesanan.', $petugas);

            if ($masalah !== []) {
                $pickup->update(['masalah' => $masalah]);
                $daftar = collect($masalah)->map(fn ($m) => $m['tidak_layak'].'× '.$m['nama'])->implode(', ');
                $this->catat($pickup, 'R2', 'TIDAK_LAYAK', 'Tidak lengkap/tidak layak: '.$daftar.'. Pelanggan diberi tahu dan pilihan pengganti diperiksa.', $petugas);

                return ['layak' => false, 'masalah' => $masalah];
            }

            // A4: catat kondisi awal.
            $kondisiValid = array_keys(config('camprent.kondisi_awal'));
            $pickup->items()->delete();
            foreach ($booking->items as $item) {
                $kondisi = $input[$item->id]['kondisi'] ?? 'BAIK';
                $pickup->items()->create([
                    'booking_item_id' => $item->id,
                    'equipment_id' => $item->equipment_id,
                    'jumlah' => $item->jumlah,
                    'kondisi_awal' => in_array($kondisi, $kondisiValid, true) ? $kondisi : 'BAIK',
                    'catatan' => $input[$item->id]['catatan'] ?? null,
                ]);
            }
            $pickup->update(['status' => PickupStatus::SIAP, 'masalah' => null]);
            $this->catat($pickup, 'A4', 'KONDISI_AWAL', 'Semua peralatan lengkap & layak. Kondisi awal dicatat.', $petugas);

            return ['layak' => true, 'masalah' => []];
        });
    }

    /**
     * R2 [Pelanggan Setuju] -> R3: memperbarui rincian pesanan, lalu kembali ke M2 (siapkan ulang).
     *
     * @param  array<int, array{aksi:string, equipment_id?:int|string}>  $penyesuaian  [booking_item_id => ...]
     *         aksi: ganti_unit | ganti_alat | kurangi
     */
    public function sesuaikan(Booking $booking, array $penyesuaian, ?User $petugas): Booking
    {
        return DB::transaction(function () use ($booking, $penyesuaian, $petugas) {
            $pickup = $this->kunciPickup($booking, PickupStatus::PERSIAPAN);
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            $masalah = $pickup->masalah ?? [];
            if ($masalah === []) {
                throw new AlurException('Tidak ada peralatan tidak layak yang perlu disesuaikan.');
            }

            $mulai = $booking->tanggal_ambil->toDateString();
            $selesai = $booking->tanggal_kembali->toDateString();
            $catatan = [];

            foreach ($masalah as $m) {
                $item = BookingItem::whereKey($m['booking_item_id'])->where('booking_id', $booking->id)->first();
                if (! $item) {
                    continue;
                }
                $n = (int) $m['tidak_layak'];
                $aksi = $penyesuaian[$item->id]['aksi'] ?? 'kurangi';
                $asal = Equipment::whereKey($item->equipment_id)->lockForUpdate()->firstOrFail();

                // Unit yang tidak layak dipindahkan ke status "Perlu Diperbaiki".
                $asal->stok_rusak = min($asal->stok_total, $asal->stok_rusak + $n);
                $asal->save();

                if ($aksi === 'ganti_unit') {
                    $tersediaLain = $this->availability->tersedia($asal, $mulai, $selesai, $booking->id);
                    if ($tersediaLain < $item->jumlah) {
                        throw new AlurException('Unit pengganti '.$asal->nama.' tidak cukup (tersedia '.$tersediaLain.'). Pilih alat lain atau kurangi jumlah.', 'R2');
                    }
                    $catatan[] = $n.'× '.$asal->nama.' diganti unit lain yang layak';
                } elseif ($aksi === 'ganti_alat') {
                    $tujuan = Equipment::whereKey((int) ($penyesuaian[$item->id]['equipment_id'] ?? 0))->lockForUpdate()->first();
                    if (! $tujuan || $tujuan->id === $asal->id) {
                        throw new AlurException('Pilih peralatan pengganti untuk '.$asal->nama.'.', 'R2');
                    }
                    $sudahDipesan = (int) $booking->items()->where('equipment_id', $tujuan->id)->sum('jumlah');
                    $tersedia = $this->availability->tersedia($tujuan, $mulai, $selesai, $booking->id);
                    if ($tersedia - $sudahDipesan < $n) {
                        throw new AlurException($tujuan->nama.' hanya tersedia '.max(0, $tersedia - $sudahDipesan).' unit.', 'R2');
                    }
                    $this->kurangiItem($item, $n);
                    $target = $booking->items()->firstOrNew(['equipment_id' => $tujuan->id], [
                        'harga_per_hari' => $tujuan->harga_sewa_per_hari,
                        'jumlah' => 0,
                        'subtotal' => 0,
                    ]);
                    $target->jumlah += $n;
                    $target->subtotal = $target->jumlah * $target->harga_per_hari * $booking->lama_sewa;
                    $target->save();
                    $catatan[] = $n.'× '.$asal->nama.' diganti '.$tujuan->nama;
                } else {
                    $this->kurangiItem($item, $n);
                    $catatan[] = $asal->nama.' dikurangi '.$n.' unit';
                }
            }

            if ($booking->items()->count() === 0) {
                throw new AlurException('Pesanan tidak boleh kosong. Pilih pengganti untuk minimal satu peralatan.', 'R2');
            }

            $totalLama = $booking->total_biaya;
            $booking->total_biaya = (int) $booking->items()->sum('subtotal');
            $booking->save();
            $this->payments->hitungUlangBooking($booking);

            $selisih = $booking->total_biaya - $totalLama;
            $info = implode('; ', $catatan).'. Total '.rupiah($totalLama).' → '.rupiah($booking->total_biaya).'.';
            if ($booking->total_dibayar > $booking->total_biaya) {
                $info .= ' Kelebihan bayar '.rupiah($booking->total_dibayar - $booking->total_biaya).' dikembalikan ke pelanggan.';
            } elseif ($selisih > 0) {
                $info .= ' Ada tambahan biaya '.rupiah($selisih).' yang dilunasi saat pengambilan.';
            }

            $pickup->update(['masalah' => null]);
            $this->catat($pickup, 'R3', 'PESANAN_DIPERBARUI', 'Pelanggan setuju. '.$info, $petugas);

            return $booking->fresh('items.equipment');
        });
    }

    /** D3 [Tidak Datang] -> R4: catat dan atur jadwal baru. */
    public function tidakDatang(Booking $booking, string $jadwalBaru, ?User $petugas, ?string $catatan = null): Pickup
    {
        return DB::transaction(function () use ($booking, $jadwalBaru, $petugas, $catatan) {
            $pickup = $this->kunciPickup($booking, PickupStatus::SIAP);
            $jadwal = \Illuminate\Support\Carbon::parse($jadwalBaru);
            if ($jadwal->toDateString() > $booking->tanggal_kembali->toDateString()) {
                throw new AlurException('Jadwal baru tidak boleh melewati tanggal kembali ('.tgl($booking->tanggal_kembali).').', 'R4');
            }
            $pickup->update(['jadwal_ulang' => $jadwal]);
            $this->catat($pickup, 'R4', 'TIDAK_DATANG', trim('Pelanggan tidak datang sesuai jadwal. Dihubungi; jadwal baru '.tgl_jam($jadwal).'. '.($catatan ?? '')), $petugas);

            return $pickup;
        });
    }

    /** D3 [Datang] -> A5: pelanggan datang dan memeriksa kesesuaian peralatan. */
    public function datang(Booking $booking, ?User $petugas): Pickup
    {
        return DB::transaction(function () use ($booking, $petugas) {
            $pickup = $this->kunciPickup($booking, PickupStatus::SIAP);
            $pickup->update(['status' => PickupStatus::PELANGGAN_DATANG, 'pelanggan_diperiksa' => true]);
            $this->catat($pickup, 'A5', 'PELANGGAN_DATANG', 'Pelanggan datang dan memeriksa kesesuaian peralatan.', $petugas);

            return $pickup;
        });
    }

    /** A6 + A7: pelunasan sisa pembayaran secara tunai di loket pengambilan. */
    public function pelunasanTunai(Booking $booking, int $nominal, ?User $petugas): Payment
    {
        $pickup = $booking->pickup;
        if (! $pickup || $pickup->status !== PickupStatus::PELANGGAN_DATANG) {
            throw new AlurException('Pelunasan dicatat setelah pelanggan datang dan memeriksa peralatan.', 'A6');
        }
        $payment = $this->payments->bayarTunai($booking, $nominal, $petugas, 'Pelunasan saat pengambilan.');
        $this->catat(
            $pickup,
            'A7',
            'PELUNASAN',
            'Pelunasan tunai '.rupiah($nominal).' — '.$payment->status->label().'.',
            $petugas,
        );

        return $payment;
    }

    /** A8 -> A9 -> A10 -> A11: serahkan peralatan; status pesanan menjadi SEDANG_DISEWA. */
    public function serahkan(Booking $booking, ?User $petugas): Booking
    {
        return DB::transaction(function () use ($booking, $petugas) {
            $pickup = $this->kunciPickup($booking, PickupStatus::PELANGGAN_DATANG);
            $booking = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            if ($booking->status !== BookingStatus::LUNAS || $booking->sisa_tagihan > 0) {
                throw new AlurException('Sisa pembayaran '.rupiah($booking->sisa_tagihan).' harus dilunasi dan diverifikasi sebelum peralatan diserahkan.', 'A6');
            }
            $tertunda = $booking->payments()->where('jenis', PaymentType::PELUNASAN->value)
                ->where('status', \App\Enums\PaymentStatus::MENUNGGU_VERIFIKASI->value)->exists();
            if ($tertunda) {
                throw new AlurException('Masih ada pelunasan yang menunggu verifikasi.', 'A7');
            }

            $booking->load('items.equipment');
            $daftar = $booking->items->map(fn ($i) => $i->jumlah.'× '.$i->equipment->nama)->implode(', ');
            $unit = $booking->items->sum('jumlah');

            $pickup->update([
                'status' => PickupStatus::DISERAHKAN,
                'diserahkan_at' => now(),
                'petugas_id' => $petugas?->id ?? $pickup->petugas_id,
            ]);
            $booking->update(['status' => BookingStatus::SEDANG_DISEWA]);

            $this->catat($pickup, 'A8', 'DISERAHKAN', 'Peralatan diserahkan kepada pelanggan.', $petugas);
            $this->catat($pickup, 'A10', 'DICATAT', 'Waktu pengambilan '.now()->format('d/m/Y H:i').'; '.$unit.' unit keluar: '.$daftar.'.', $petugas);
            $this->catat($pickup, 'A11', 'SEDANG_DISEWA', 'Catatan pengambilan disimpan. Status peralatan: sedang disewa / keluar.', $petugas);

            return $booking->fresh(['items.equipment', 'pickup.items', 'pickup.events']);
        });
    }

    public function catat(Pickup $pickup, string $node, string $tipe, ?string $keterangan, ?User $user): void
    {
        $pickup->events()->create([
            'node' => $node,
            'tipe' => $tipe,
            'keterangan' => $keterangan,
            'user_id' => $user?->id,
        ]);
    }

    private function kunciPickup(Booking $booking, PickupStatus $harus): Pickup
    {
        $pickup = Pickup::where('booking_id', $booking->id)->lockForUpdate()->first();
        if (! $pickup) {
            throw new AlurException('Data pengambilan belum dibuka. Buka pesanan terlebih dahulu.', 'A1');
        }
        if ($pickup->status !== $harus) {
            throw new AlurException('Langkah ini hanya bisa dilakukan saat status pengambilan "'.$harus->label().'" (sekarang: '.$pickup->status->label().').');
        }

        return $pickup;
    }

    private function kurangiItem(BookingItem $item, int $n): void
    {
        $item->jumlah -= $n;
        if ($item->jumlah <= 0) {
            $item->delete();

            return;
        }
        $lama = (int) $item->booking()->value('lama_sewa');
        $item->subtotal = $item->jumlah * $item->harga_per_hari * $lama;
        $item->save();
    }
}
