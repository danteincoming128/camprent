<?php

namespace App\Services\Demo;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\PickupStatus;
use App\Enums\ReturnPaymentStatus;
use App\Models\Booking;
use App\Models\Equipment;
use App\Models\EquipmentReturn;
use App\Models\Payment;
use App\Models\Pickup;
use App\Models\Report;
use App\Models\User;
use App\Services\PricingService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Menyiapkan data demo per use case. Setiap skenario memakai prefiks kode booking
 * sendiri sehingga bisa disiapkan ulang tanpa mengganggu skenario lain.
 *
 *   php artisan camprent:demo pembayaran
 */
class DemoScenarioService
{
    public const PREFIX = [
        'pemesanan' => 'CR-PSN',
        'pembayaran' => 'CR-BYR',
        'pengambilan' => 'CR-AMB',
        'pengembalian' => 'CR-KMB',
        'pelaporan' => 'CR-LAP',
    ];

    private ?User $petugas = null;

    public function __construct(private readonly PricingService $pricing) {}

    public static function skenario(): array
    {
        return array_keys(self::PREFIX);
    }

    /**
     * @return list<array{0:string,1:string}> daftar [kode, panduan singkat]
     */
    public function jalankan(string $skenario): array
    {
        if (! array_key_exists($skenario, self::PREFIX)) {
            throw new InvalidArgumentException("Skenario tidak dikenal: {$skenario}");
        }

        return DB::transaction(function () use ($skenario) {
            Katalog::sinkron();
            $this->petugas = User::where('username', 'petugas')->first();
            Booking::where('kode_booking', 'like', self::PREFIX[$skenario].'%')->delete();

            return match ($skenario) {
                'pemesanan' => $this->pemesanan(),
                'pembayaran' => $this->pembayaran(),
                'pengambilan' => $this->pengambilan(),
                'pengembalian' => $this->pengembalian(),
                'pelaporan' => $this->pelaporan(),
            };
        });
    }

    /** @return array<string, list<array{0:string,1:string}>> */
    public function jalankanSemua(): array
    {
        $hasil = [];
        foreach (self::skenario() as $s) {
            $hasil[$s] = $this->jalankan($s);
        }

        return $hasil;
    }

    // ------------------------------------------------------------------ skenario

    private function pemesanan(): array
    {
        $ambil = today()->addDays(5);
        $kembali = today()->addDays(7);
        $b = $this->pesanan('CR-PSN01', 'Bagus Pratama', '081234500101', $ambil, $kembali,
            ['Tenda Family 6 Orang' => 3], BookingStatus::DP_TERVERIFIKASI, now()->subDay());
        $this->bayar($b, PaymentType::DP, PaymentMethod::QRIS, $b->dp, now()->subDay()->addHour());
        $this->sinkronDibayar($b);

        return [
            ['(baru)', 'Optimistic: Pemesanan → isi data, pilih Tenda Dome 2 Orang ×1 untuk besok, cek & konfirmasi.'],
            ['(baru)', 'Pessimistic [Tidak Lengkap/Tidak Valid]: kosongkan No. HP atau isi tanggal kembali < tanggal ambil.'],
            ['CR-PSN01', 'Pessimistic [Tidak Tersedia]: pesan 1× Tenda Family 6 Orang tgl '.$ambil->format('d/m').'–'.$kembali->format('d/m').' (semua stok sudah dipesan CR-PSN01) → pilih alternatif atau "Tidak ada kesepakatan".'],
        ];
    }

    private function pembayaran(): array
    {
        $b1 = $this->pesanan('CR-BYR01', 'Rina Kartika', '081234500201', today()->addDays(2), today()->addDays(4),
            ['Tenda Dome 2 Orang' => 1, 'Sleeping Bag Polar' => 2, 'Matras Gulung' => 2], BookingStatus::MENUNGGU_DP, now()->subHours(2));

        $b2 = $this->pesanan('CR-BYR02', 'Dimas Saputra', '081234500202', today()->addDays(3), today()->addDays(5),
            ['Tenda Dome 4 Orang' => 1, 'Kompor Portable' => 1, 'Nesting Set' => 1], BookingStatus::DP_TERVERIFIKASI, now()->subDay());
        $this->bayar($b2, PaymentType::DP, PaymentMethod::QRIS, $b2->dp, now()->subDay()->addMinutes(20), oleh: 'Pelanggan (scan QRIS)');
        $this->sinkronDibayar($b2);

        $b3 = $this->pesanan('CR-BYR03', 'Sari Wulandari', '081234500203', today()->addDay(), today()->addDays(3),
            ['Carrier 60L' => 2, 'Headlamp' => 2], BookingStatus::MENUNGGU_DP, now()->subHours(3));
        $this->bayar($b3, PaymentType::DP, PaymentMethod::TUNAI, $b3->dp, now()->subHours(2), PaymentStatus::MENUNGGU_VERIFIKASI,
            dibayar: $b3->dp - 5000, oleh: null,
            catatan: 'Nominal diterima '.rupiah($b3->dp - 5000).' tidak sama dengan tagihan '.rupiah($b3->dp).'.');

        $b4 = $this->pesanan('CR-BYR04', 'Yoga Prasetyo', '081234500204', today()->addDays(4), today()->addDays(6),
            ['Hammock' => 2, 'Kursi Lipat' => 2], BookingStatus::MENUNGGU_DP, now()->subHour(), 'APLIKASI');

        return [
            [$b1->kode_booking, 'QRIS DP: Pembayaran → kasir → tab QRIS → "Buat QR DP" → scan dengan ponsel → Konfirmasi.'],
            [$b2->kode_booking, 'Pelunasan: DP sudah terverifikasi, buat QR pelunasan atau bayar tunai pas '.rupiah($b2->sisa_tagihan).'.'],
            [$b3->kode_booking, 'Pessimistic [Tidak Sesuai]: tunai kurang Rp 5.000 → "Menunggu verifikasi" → koreksi nominal / tolak.'],
            [$b4->kode_booking, 'Tombol cadangan: buka /booking/'.$b4->kode_booking.' (Pelanggan) atau menu Pemilik → Cadangan DP.'],
        ];
    }

    private function pengambilan(): array
    {
        $b1 = $this->pesanan('CR-AMB01', 'Andi Wijaya', '081234500301', today(), today()->addDays(2),
            ['Tenda Dome 4 Orang' => 1, 'Sleeping Bag Polar' => 4, 'Matras Gulung' => 4, 'Lampu Tenda LED' => 1], BookingStatus::DP_TERVERIFIKASI, now()->subDays(3));
        $this->bayar($b1, PaymentType::DP, PaymentMethod::QRIS, $b1->dp, now()->subDays(3)->addHour(), oleh: 'Pelanggan (scan QRIS)');
        $this->sinkronDibayar($b1);

        $b2 = $this->pesanan('CR-AMB02', 'Maya Lestari', '081234500302', today(), today()->addDay(),
            ['Carrier 60L' => 1, 'Headlamp' => 1], BookingStatus::MENUNGGU_DP, now()->subDays(2));

        $b3 = $this->pesanan('CR-AMB03', 'Fajar Nugroho', '081234500303', today(), today()->addDay(),
            ['Tenda Dome 2 Orang' => 2, 'Kompor Portable' => 1], BookingStatus::LUNAS, now()->subDays(2));
        $this->bayar($b3, PaymentType::DP, PaymentMethod::TUNAI, $b3->dp, now()->subDays(2)->addHour());
        $this->bayar($b3, PaymentType::PELUNASAN, PaymentMethod::QRIS, $b3->total_biaya - $b3->dp, now()->subDay(), oleh: 'Pelanggan (scan QRIS)');
        $this->sinkronDibayar($b3);

        return [
            [$b1->kode_booking, 'Optimistic: siapkan & catat kondisi awal → pelanggan datang → lunasi '.rupiah($b1->sisa_tagihan).' → serahkan.'],
            [$b2->kode_booking, 'Pessimistic [Belum Memenuhi]: DP belum dibayar → penyerahan ditunda.'],
            [$b3->kode_booking, 'Pessimistic [Tidak Layak] (isi jumlah layak 1 untuk tenda → ganti unit/alat) dan [Tidak Datang] (jadwal ulang).'],
        ];
    }

    private function pengembalian(): array
    {
        $b1 = $this->pesanan('CR-KMB01', 'Putri Ananda', '081234500401', today()->subDays(2), today(),
            ['Tenda Dome 2 Orang' => 1, 'Sleeping Bag Polar' => 2, 'Lampu Tenda LED' => 1], BookingStatus::SEDANG_DISEWA, now()->subDays(5));
        $this->lunasDanDiambil($b1, today()->subDays(2)->setTime(9, 15));

        $b2 = $this->pesanan('CR-KMB02', 'Reza Mahendra', '081234500402', today()->subDays(3), today(),
            ['Tenda Dome 4 Orang' => 2, 'Kursi Lipat' => 4, 'Nesting Set' => 1, 'Headlamp' => 2], BookingStatus::SEDANG_DISEWA, now()->subDays(6));
        $this->lunasDanDiambil($b2, today()->subDays(3)->setTime(8, 40));

        return [
            [$b1->kode_booking, 'Optimistic: semua kembali lengkap & baik → [Tidak Ada] kerusakan → simpan → pesanan Selesai.'],
            [$b2->kode_booking, 'Pessimistic: isi 1 kursi kurang (hilang) + 1 tenda rusak → konfirmasi selisih → biaya tambahan (bisa diedit) → bayar / catat belum lunas.'],
        ];
    }

    private function pelaporan(): array
    {
        Report::query()->delete();

        $pelanggan = ['Hendra Gunawan', 'Lukman Hakim', 'Nadia Paramita', 'Galih Saputro', 'Intan Permata', 'Wahyu Kurniawan',
            'Citra Maharani', 'Bima Sakti', 'Tiara Anjani', 'Arif Rahman', 'Melati Suci', 'Rizky Febrian', 'Dewi Sartika',
            'Satria Nugraha', 'Laras Ayu', 'Eko Prasetyo'];
        $paket = [
            ['Tenda Dome 2 Orang' => 1, 'Sleeping Bag Polar' => 2, 'Matras Gulung' => 2],
            ['Tenda Dome 4 Orang' => 1, 'Kompor Portable' => 1, 'Nesting Set' => 1, 'Lampu Tenda LED' => 1],
            ['Carrier 60L' => 2, 'Headlamp' => 2],
            ['Tenda Family 6 Orang' => 1, 'Kursi Lipat' => 4, 'Lampu Tenda LED' => 2],
            ['Hammock' => 2, 'Kursi Lipat' => 2],
            ['Tenda Dome 2 Orang' => 2, 'Sleeping Bag Polar' => 4, 'Kompor Portable' => 1],
        ];
        $metodeDp = [PaymentMethod::QRIS, PaymentMethod::TUNAI, PaymentMethod::QRIS, PaymentMethod::CADANGAN];
        // [hari lalu dibuat, lama sewa, hasil]
        $rencana = [
            [29, 2, 'selesai'], [27, 1, 'selesai'], [26, 3, 'rusak_lunas'], [24, 2, 'selesai'], [22, 1, 'batal'],
            [21, 2, 'selesai'], [19, 3, 'hilang_lunas'], [17, 2, 'selesai'], [16, 1, 'selesai'], [14, 2, 'batal'],
            [12, 2, 'selesai'], [11, 1, 'rusak_belum_lunas'], [9, 2, 'selesai'], [8, 1, 'selesai'], [7, 1, 'selesai'],
        ];

        foreach ($rencana as $i => [$hariLalu, $lama, $hasil]) {
            $dibuat = now()->subDays($hariLalu)->setTime(9 + ($i % 6), 10 * ($i % 5));
            $ambil = $dibuat->copy()->addDays(2)->startOfDay();
            $kembali = $ambil->copy()->addDays($lama);
            $kode = sprintf('CR-LAP%02d', $i + 1);
            $b = $this->pesanan($kode, $pelanggan[$i], '0812345006'.sprintf('%02d', $i + 1), $ambil, $kembali,
                $paket[$i % count($paket)], $hasil === 'batal' ? BookingStatus::DIBATALKAN : BookingStatus::SELESAI, $dibuat, $i % 3 === 0 ? 'APLIKASI' : 'PETUGAS');

            if ($hasil === 'batal') {
                $b->update(['alasan_batal' => 'Pelanggan tidak jadi berangkat.', 'dibatalkan_at' => $dibuat->copy()->addDay()]);

                continue;
            }

            $this->bayar($b, PaymentType::DP, $metodeDp[$i % 4], $b->dp, $dibuat->copy()->addHour(),
                oleh: $metodeDp[$i % 4] === PaymentMethod::QRIS ? 'Pelanggan (scan QRIS)' : 'Petugas: Petugas Demo');
            $this->bayar($b, PaymentType::PELUNASAN, $i % 2 ? PaymentMethod::TUNAI : PaymentMethod::QRIS, $b->total_biaya - $b->dp, $ambil->copy()->setTime(9, 0));
            $this->sinkronDibayar($b);
            $this->catatPengambilan($b, $ambil->copy()->setTime(9, 20));

            $this->catatPengembalian($b, $kembali->copy()->setTime(16, 0), match ($hasil) {
                'rusak_lunas' => ['rusak' => 1, 'hilang' => 0, 'bayar' => PaymentMethod::TUNAI],
                'hilang_lunas' => ['rusak' => 0, 'hilang' => 1, 'bayar' => PaymentMethod::QRIS],
                'rusak_belum_lunas' => ['rusak' => 1, 'hilang' => 0, 'bayar' => null],
                default => ['rusak' => 0, 'hilang' => 0, 'bayar' => null],
            });
        }

        // Data "belum lengkap" untuk mendemokan cabang [Belum Lengkap] (D2).
        $t = $this->pesanan('CR-LAP90', 'Joko Susilo', '081234500690', today()->subDays(4), today()->subDays(2),
            ['Tenda Dome 2 Orang' => 1, 'Headlamp' => 1], BookingStatus::SEDANG_DISEWA, now()->subDays(6));
        $this->lunasDanDiambil($t, today()->subDays(4)->setTime(10, 0));

        $v = $this->pesanan('CR-LAP91', 'Ani Rahmawati', '081234500691', today()->addDays(2), today()->addDays(3),
            ['Kursi Lipat' => 2], BookingStatus::MENUNGGU_DP, now()->subDays(1));
        $this->bayar($v, PaymentType::DP, PaymentMethod::TUNAI, $v->dp, now()->subDays(1)->addHour(), PaymentStatus::MENUNGGU_VERIFIKASI,
            dibayar: $v->dp + 2000, oleh: null, catatan: 'Nominal diterima '.rupiah($v->dp + 2000).' tidak sama dengan tagihan '.rupiah($v->dp).'.');

        return [
            ['CR-LAP01..15', 'Riwayat 30 hari: penyewaan, pembayaran (QRIS/tunai/cadangan), pengembalian (ada rusak & hilang).'],
            ['CR-LAP90', '[Belum Lengkap]: lewat jadwal kembali, belum dicatat → klik "Catat pengembalian", lalu proses ulang laporan.'],
            ['CR-LAP91', '[Belum Lengkap] laporan pembayaran: tunai menunggu verifikasi → koreksi di kasir, lalu proses ulang.'],
            ['(periode)', 'Pilih periode tanpa transaksi (mis. tahun lalu) untuk cabang [Tidak Tersedia].'],
        ];
    }

    // ------------------------------------------------------------------ pembantu

    private function pesanan(string $kode, string $nama, string $hp, Carbon $ambil, Carbon $kembali, array $items, BookingStatus $status, ?Carbon $dibuat = null, string $sumber = 'PETUGAS'): Booking
    {
        $alat = Equipment::whereIn('nama', array_keys($items))->get();
        $perNama = $alat->keyBy('nama');
        $jumlah = [];
        foreach ($items as $namaAlat => $qty) {
            $jumlah[$perNama[$namaAlat]->id] = $qty;
        }
        $r = $this->pricing->rincian($jumlah, $alat->keyBy('id'), $ambil, $kembali);

        $b = new Booking([
            'kode_booking' => $kode,
            'nama_pelanggan' => $nama,
            'no_hp' => $hp,
            'tanggal_ambil' => $ambil->toDateString(),
            'tanggal_kembali' => $kembali->toDateString(),
            'lama_sewa' => $r['lama_sewa'],
            'total_biaya' => $r['total'],
            'dp' => $r['dp'],
            'total_dibayar' => 0,
            'status' => $status,
            'sumber' => $sumber,
            'dibuat_oleh' => $sumber === 'PETUGAS' ? $this->petugas?->id : null,
        ]);
        $waktu = $dibuat ?? now();
        $b->created_at = $waktu;
        $b->updated_at = $waktu;
        $b->save();

        foreach ($r['items'] as $row) {
            $b->items()->create([
                'equipment_id' => $row['equipment_id'],
                'jumlah' => $row['jumlah'],
                'harga_per_hari' => $row['harga_per_hari'],
                'subtotal' => $row['subtotal'],
            ]);
        }

        return $b->load('items.equipment');
    }

    private function bayar(
        Booking $b,
        PaymentType $jenis,
        PaymentMethod $metode,
        int $nominal,
        Carbon $waktu,
        PaymentStatus $status = PaymentStatus::BERHASIL,
        ?int $dibayar = null,
        ?string $oleh = 'Petugas: Petugas Demo',
        ?string $catatan = null,
        ?EquipmentReturn $pengembalian = null,
    ): Payment {
        $p = new Payment([
            'booking_id' => $b->id,
            'equipment_return_id' => $pengembalian?->id,
            'jenis' => $jenis,
            'metode' => $metode,
            'nominal_tagihan' => $nominal,
            'nominal_dibayar' => $dibayar ?? ($status === PaymentStatus::BERHASIL ? $nominal : 0),
            'status' => $status,
            'paid_at' => $status === PaymentStatus::BERHASIL ? $waktu : null,
            'dikonfirmasi_oleh' => $status === PaymentStatus::BERHASIL ? ($metode === PaymentMethod::CADANGAN ? 'Cadangan: Petugas Demo' : $oleh) : null,
            'catatan' => $catatan,
            'user_id' => $this->petugas?->id,
        ]);
        $p->created_at = $waktu;
        $p->updated_at = $waktu;
        $p->save();

        return $p;
    }

    private function sinkronDibayar(Booking $b): void
    {
        $b->total_dibayar = (int) $b->payments()
            ->whereIn('jenis', [PaymentType::DP->value, PaymentType::PELUNASAN->value])
            ->where('status', PaymentStatus::BERHASIL->value)
            ->sum('nominal_dibayar');
        $b->saveQuietly();
    }

    private function lunasDanDiambil(Booking $b, Carbon $diambil): void
    {
        $this->bayar($b, PaymentType::DP, PaymentMethod::QRIS, $b->dp, $b->created_at->copy()->addHour(), oleh: 'Pelanggan (scan QRIS)');
        $this->bayar($b, PaymentType::PELUNASAN, PaymentMethod::TUNAI, $b->total_biaya - $b->dp, $diambil->copy()->subMinutes(10));
        $this->sinkronDibayar($b);
        $this->catatPengambilan($b, $diambil);
    }

    private function catatPengambilan(Booking $b, Carbon $waktu): Pickup
    {
        $pickup = new Pickup([
            'booking_id' => $b->id,
            'status' => PickupStatus::DISERAHKAN,
            'pelanggan_diperiksa' => true,
            'diserahkan_at' => $waktu,
            'petugas_id' => $this->petugas?->id,
        ]);
        $pickup->created_at = $waktu->copy()->subMinutes(30);
        $pickup->updated_at = $waktu;
        $pickup->save();

        foreach ($b->items as $i => $item) {
            $pickup->items()->create([
                'booking_item_id' => $item->id,
                'equipment_id' => $item->equipment_id,
                'jumlah' => $item->jumlah,
                'kondisi_awal' => $i === 0 && $b->id % 2 === 0 ? 'LECET' : 'BAIK',
            ]);
        }
        foreach ([['A4', 'KONDISI_AWAL', 'Kondisi awal dicatat.'], ['A8', 'DISERAHKAN', 'Peralatan diserahkan.'], ['A11', 'SEDANG_DISEWA', 'Status: sedang disewa.']] as $k => [$node, $tipe, $ket]) {
            $e = $pickup->events()->make(['node' => $node, 'tipe' => $tipe, 'keterangan' => $ket, 'user_id' => $this->petugas?->id]);
            $e->created_at = $waktu->copy()->addMinutes($k);
            $e->save();
        }

        return $pickup;
    }

    /**
     * Riwayat pengembalian. Stok tidak diubah (unit rusak/hilang di masa lalu dianggap sudah diperbaiki/diganti).
     */
    private function catatPengembalian(Booking $b, Carbon $waktu, array $opsi): void
    {
        $biaya = 0;
        $baris = [];
        foreach ($b->items as $idx => $item) {
            $rusak = $idx === 0 ? $opsi['rusak'] : 0;
            $hilang = $idx === count($b->items) - 1 ? $opsi['hilang'] : 0;
            $cfg = config('camprent.biaya_tambahan');
            $nilai = $item->harga_per_hari * ($rusak * $cfg['rusak_kali_harga_harian'] + $hilang * $cfg['hilang_kali_harga_harian']);
            $biaya += $nilai;
            $baris[] = [$item, $rusak, $hilang, $nilai];
        }

        $r = new EquipmentReturn([
            'booking_id' => $b->id,
            'petugas_id' => $this->petugas?->id,
            'jumlah_sesuai' => $opsi['hilang'] === 0,
            'catatan_selisih' => $opsi['hilang'] > 0 ? 'Kekurangan 1 unit dikonfirmasi ke pelanggan.' : null,
            'biaya_tambahan' => $biaya,
            'biaya_dibayar' => $opsi['bayar'] ? $biaya : 0,
            'status_bayar' => $biaya === 0 ? ReturnPaymentStatus::TIDAK_ADA : ($opsi['bayar'] ? ReturnPaymentStatus::LUNAS : ReturnPaymentStatus::BELUM_LUNAS),
            'dikembalikan_at' => $waktu,
        ]);
        $r->created_at = $waktu;
        $r->updated_at = $waktu;
        $r->save();

        foreach ($baris as [$item, $rusak, $hilang, $nilai]) {
            $r->items()->create([
                'booking_item_id' => $item->id,
                'equipment_id' => $item->equipment_id,
                'jumlah_disewa' => $item->jumlah,
                'jumlah_kembali' => $item->jumlah - $hilang,
                'jumlah_baik' => $item->jumlah - $hilang - $rusak,
                'jumlah_rusak' => $rusak,
                'jumlah_hilang' => $hilang,
                'kondisi_awal' => 'BAIK',
                'biaya' => $nilai,
                'catatan' => $rusak ? 'Frame patah / sobek' : ($hilang ? 'Tidak dikembalikan' : null),
            ]);
        }

        if ($biaya > 0 && $opsi['bayar']) {
            $this->bayar($b, PaymentType::BIAYA_TAMBAHAN, $opsi['bayar'], $biaya, $waktu->copy()->addMinutes(15),
                oleh: $opsi['bayar'] === PaymentMethod::QRIS ? 'Pelanggan (scan QRIS)' : 'Petugas: Petugas Demo', pengembalian: $r);
        }
    }
}
