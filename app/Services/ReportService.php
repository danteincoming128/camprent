<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\ReportStatus;
use App\Enums\ReportType;
use App\Enums\ReturnPaymentStatus;
use App\Exceptions\AlurException;
use App\Models\Booking;
use App\Models\EquipmentReturn;
use App\Models\Payment;
use App\Models\Report;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Use case 5 — Pelaporan Penyewaan.
 *
 * Diagram:
 *  M1 -> A2 pilih jenis -> A3 tentukan periode -> M2 -> A4 ambil & olah data -> D1 data tersedia?
 *     [Tidak Tersedia] -> R1 pemberitahuan, periksa kembali jenis/periode -> M1
 *  [Tersedia] -> A5 tampilkan -> A6 periksa kelengkapan -> D2 lengkap & pencatatan diperbarui?
 *     [Belum Lengkap] -> R2 telusuri & perbaiki pencatatan -> M2 (olah ulang)
 *  [Lengkap] -> A7 serahkan ke Pemilik -> A8 Pemilik memeriksa -> D3 perlu disimpan/dicetak? -> R3 simpan/cetak.
 */
class ReportService
{
    /**
     * A4: ambil dan olah data sesuai jenis dan periode (Extract -> Transform -> Validate).
     */
    public function generate(ReportType $jenis, string $mulai, string $selesai): array
    {
        $m = Carbon::parse($mulai)->startOfDay();
        $s = Carbon::parse($selesai)->endOfDay();
        if ($s->lt($m)) {
            [$m, $s] = [$s->copy()->startOfDay(), $m->copy()->endOfDay()];
        }

        // Transform/cleansing: QR yang sudah lewat waktu tetapi belum ditandai -> KEDALUWARSA.
        $dibersihkan = Payment::where('status', PaymentStatus::MENUNGGU->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->update(['status' => PaymentStatus::KEDALUWARSA->value, 'updated_at' => now()]);

        $hari = collect(CarbonPeriod::create($m->copy()->startOfDay(), $s->copy()->startOfDay()))
            ->map(fn ($d) => $d->format('Y-m-d'))
            ->values();

        $data = match ($jenis) {
            ReportType::PENYEWAAN => $this->penyewaan($m, $s, $hari),
            ReportType::PEMBAYARAN => $this->pembayaran($m, $s, $hari),
            ReportType::PENGEMBALIAN => $this->pengembalian($m, $s, $hari),
        };

        $masalah = $this->periksaKelengkapan($jenis, $m, $s);
        $blokir = collect($masalah)->where('tingkat', 'blokir')->count();
        $kosong = count($data['rows']) === 0;

        return [
            'jenis' => $jenis->value,
            'jenis_label' => $jenis->label(),
            'mulai' => $m->toDateString(),
            'selesai' => $s->toDateString(),
            'periode_label' => tgl($m, 'd M Y').' – '.tgl($s, 'd M Y'),
            'dibuat' => now()->format('Y-m-d H:i:s'),
            'kosong' => $kosong,
            'kpi' => $data['kpi'],
            'grafik' => $data['grafik'],
            'rincian' => $data['rincian'],
            'kolom' => $data['kolom'],
            'rows' => $data['rows'],
            'masalah' => $masalah,
            'lengkap' => ! $kosong && $blokir === 0,
            'pipeline' => [
                ['tahap' => 'Extract', 'info' => count($data['rows']).' baris dari tabel '.$data['sumber']],
                ['tahap' => 'Transform', 'info' => $hari->count().' hari diagregasi'.($dibersihkan ? ", {$dibersihkan} QR kedaluwarsa dibersihkan" : '')],
                ['tahap' => 'Validate', 'info' => count($masalah).' temuan ('.$blokir.' menahan laporan)'],
                ['tahap' => 'Publish', 'info' => $kosong ? 'Tidak ada data' : ($blokir === 0 ? 'Siap diserahkan ke Pemilik' : 'Tertahan — lengkapi data')],
            ],
        ];
    }

    /** A7: menyerahkan laporan ke Pemilik. Data dihitung ulang di server lalu disimpan sebagai snapshot. */
    public function serahkan(ReportType $jenis, string $mulai, string $selesai, ?User $petugas, ?string $catatan = null): Report
    {
        $data = $this->generate($jenis, $mulai, $selesai);

        if ($data['kosong']) {
            throw new AlurException('Data untuk jenis dan periode ini belum tersedia. Periksa kembali pilihan jenis dan periode laporan.', 'R1');
        }
        if (! $data['lengkap']) {
            throw new AlurException('Laporan belum lengkap: masih ada pencatatan yang belum diperbarui. Telusuri dan perbaiki dulu, lalu proses ulang.', 'R2');
        }

        return Report::create([
            'jenis' => $jenis,
            'periode_mulai' => $data['mulai'],
            'periode_selesai' => $data['selesai'],
            'ringkasan' => $data,
            'catatan' => $catatan,
            'status' => ReportStatus::DISERAHKAN,
            'dibuat_oleh' => $petugas?->id,
            'diserahkan_at' => now(),
        ]);
    }

    /** R3: data CSV (pemisah titik koma agar rapi di Excel berbahasa Indonesia). */
    public function csv(array $data): string
    {
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, "\xEF\xBB\xBF");
        fputcsv($fh, [$data['jenis_label'].' — '.$data['periode_label']], ';', '"', '\\');
        fputcsv($fh, [], ';', '"', '\\');
        foreach ($data['kpi'] as $k) {
            fputcsv($fh, [$k['label'], $k['teks']], ';', '"', '\\');
        }
        fputcsv($fh, [], ';', '"', '\\');
        fputcsv($fh, $data['kolom'], ';', '"', '\\');
        foreach ($data['rows'] as $row) {
            fputcsv($fh, $row, ';', '"', '\\');
        }
        rewind($fh);
        $isi = stream_get_contents($fh);
        fclose($fh);

        return (string) $isi;
    }

    private function penyewaan(Carbon $m, Carbon $s, Collection $hari): array
    {
        $bookings = Booking::with('items.equipment')
            ->whereBetween('created_at', [$m, $s])
            ->orderBy('created_at')
            ->get();

        $aktif = $bookings->where('status', '!=', BookingStatus::DIBATALKAN);
        $batal = $bookings->count() - $aktif->count();
        $unit = $aktif->sum(fn (Booking $b) => $b->items->sum('jumlah'));

        $perHari = $bookings->groupBy(fn (Booking $b) => $b->created_at->toDateString());
        $nilaiPerHari = $aktif->groupBy(fn (Booking $b) => $b->created_at->toDateString());

        $terlaris = $aktif->flatMap->items
            ->groupBy(fn ($i) => $i->equipment->emoji.' '.$i->equipment->nama)
            ->map(fn ($g) => $g->sum('jumlah'))
            ->sortDesc()->take(8);

        return [
            'sumber' => 'bookings, booking_items',
            'kpi' => [
                $this->kpi('Pesanan masuk', $bookings->count(), 'angka'),
                $this->kpi('Nilai sewa', $aktif->sum('total_biaya'), 'rupiah', 'tanpa pesanan batal'),
                $this->kpi('Unit disewa', $unit, 'angka'),
                $this->kpi('Rata-rata lama sewa', round((float) $aktif->avg('lama_sewa'), 1), 'hari'),
                $this->kpi('Pembatalan', $batal, 'angka', $bookings->count() ? round($batal / $bookings->count() * 100).'% dari pesanan' : null),
            ],
            'grafik' => [
                $this->seri('Pesanan per hari', 'bar', 'angka', $hari, fn ($d) => $perHari->get($d)?->count() ?? 0),
                $this->seri('Nilai sewa per hari', 'line', 'rupiah', $hari, fn ($d) => (int) ($nilaiPerHari->get($d)?->sum('total_biaya') ?? 0)),
            ],
            'rincian' => [
                'judul' => 'Peralatan paling banyak disewa (unit)',
                'data' => $terlaris->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values()->all(),
                'format' => 'angka',
            ],
            'kolom' => ['Kode', 'Tgl pesan', 'Pelanggan', 'Periode sewa', 'Peralatan', 'Total', 'Status'],
            'rows' => $bookings->map(fn (Booking $b) => [
                $b->kode_booking,
                $b->created_at->format('d/m/Y H:i'),
                $b->nama_pelanggan,
                $b->tanggal_ambil->format('d/m').' – '.$b->tanggal_kembali->format('d/m/Y').' ('.$b->lama_sewa.' hr)',
                $b->ringkasanItem(),
                rupiah($b->total_biaya),
                $b->status->label(),
            ])->values()->all(),
        ];
    }

    private function pembayaran(Carbon $m, Carbon $s, Collection $hari): array
    {
        $payments = Payment::with('booking')
            ->whereBetween('created_at', [$m, $s])
            ->orderBy('created_at')
            ->get();

        $berhasil = $payments->where('status', PaymentStatus::BERHASIL);
        $total = $berhasil->sum('nominal_dibayar');
        $perMetode = fn (PaymentMethod $metode) => $berhasil->where('metode', $metode)->sum('nominal_dibayar');
        $tglBayar = fn (Payment $p) => ($p->paid_at ?? $p->created_at)->toDateString();
        $uangPerHari = $berhasil->groupBy($tglBayar);
        $trxPerHari = $payments->groupBy(fn (Payment $p) => $p->created_at->toDateString());
        $qris = $perMetode(PaymentMethod::QRIS);

        return [
            'sumber' => 'payments',
            'kpi' => [
                $this->kpi('Uang diterima', $total, 'rupiah'),
                $this->kpi('Transaksi berhasil', $berhasil->count(), 'angka', 'dari '.$payments->count().' transaksi'),
                $this->kpi('Via QRIS (simulasi)', $qris, 'rupiah', $total ? round($qris / $total * 100).'% dari total' : null),
                $this->kpi('Menunggu verifikasi', $payments->where('status', PaymentStatus::MENUNGGU_VERIFIKASI)->count(), 'angka'),
                $this->kpi('QR kedaluwarsa', $payments->where('status', PaymentStatus::KEDALUWARSA)->count(), 'angka'),
            ],
            'grafik' => [
                $this->seri('Uang diterima per hari', 'line', 'rupiah', $hari, fn ($d) => (int) ($uangPerHari->get($d)?->sum('nominal_dibayar') ?? 0)),
                $this->seri('Transaksi per hari', 'bar', 'angka', $hari, fn ($d) => $trxPerHari->get($d)?->count() ?? 0),
            ],
            'rincian' => [
                'judul' => 'Uang diterima per metode & jenis',
                'data' => [
                    ['label' => 'QRIS', 'value' => $qris],
                    ['label' => 'Tunai', 'value' => $perMetode(PaymentMethod::TUNAI)],
                    ['label' => 'Tombol cadangan', 'value' => $perMetode(PaymentMethod::CADANGAN)],
                    ['label' => 'DP', 'value' => $berhasil->where('jenis', PaymentType::DP)->sum('nominal_dibayar')],
                    ['label' => 'Pelunasan', 'value' => $berhasil->where('jenis', PaymentType::PELUNASAN)->sum('nominal_dibayar')],
                    ['label' => 'Biaya tambahan', 'value' => $berhasil->where('jenis', PaymentType::BIAYA_TAMBAHAN)->sum('nominal_dibayar')],
                ],
                'format' => 'rupiah',
            ],
            'kolom' => ['Waktu', 'Kode', 'Jenis', 'Metode', 'Tagihan', 'Dibayar', 'Status', 'Dikonfirmasi'],
            'rows' => $payments->map(fn (Payment $p) => [
                $p->created_at->format('d/m/Y H:i'),
                $p->booking?->kode_booking ?? '-',
                $p->jenis->label(),
                $p->metode->label(),
                rupiah($p->nominal_tagihan),
                rupiah($p->nominal_dibayar),
                $p->status->label(),
                $p->dikonfirmasi_oleh ?? '-',
            ])->values()->all(),
        ];
    }

    private function pengembalian(Carbon $m, Carbon $s, Collection $hari): array
    {
        $returns = EquipmentReturn::with(['booking', 'items.equipment'])
            ->whereBetween('dikembalikan_at', [$m, $s])
            ->orderBy('dikembalikan_at')
            ->get();

        $items = $returns->flatMap->items;
        $perHari = $returns->groupBy(fn (EquipmentReturn $r) => $r->dikembalikan_at->toDateString());
        $masalahPerAlat = $items->filter(fn ($i) => $i->jumlah_rusak + $i->jumlah_hilang > 0)
            ->groupBy(fn ($i) => $i->equipment->emoji.' '.$i->equipment->nama)
            ->map(fn ($g) => $g->sum('jumlah_rusak') + $g->sum('jumlah_hilang'))
            ->sortDesc()->take(8);

        return [
            'sumber' => 'equipment_returns, return_items',
            'kpi' => [
                $this->kpi('Pengembalian', $returns->count(), 'angka'),
                $this->kpi('Unit kembali baik', $items->sum('jumlah_baik'), 'angka'),
                $this->kpi('Unit rusak', $items->sum('jumlah_rusak'), 'angka', 'status: perlu diperbaiki'),
                $this->kpi('Unit hilang', $items->sum('jumlah_hilang'), 'angka'),
                $this->kpi('Biaya tambahan', $returns->sum('biaya_tambahan'), 'rupiah', 'belum lunas '.rupiah($returns->sum(fn ($r) => $r->sisa_biaya))),
            ],
            'grafik' => [
                $this->seri('Pengembalian per hari', 'bar', 'angka', $hari, fn ($d) => $perHari->get($d)?->count() ?? 0),
                $this->seri('Biaya tambahan per hari', 'line', 'rupiah', $hari, fn ($d) => (int) ($perHari->get($d)?->sum('biaya_tambahan') ?? 0)),
            ],
            'rincian' => [
                'judul' => 'Unit rusak + hilang per peralatan',
                'data' => $masalahPerAlat->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values()->all(),
                'format' => 'angka',
            ],
            'kolom' => ['Tgl kembali', 'Kode', 'Pelanggan', 'Baik', 'Rusak', 'Hilang', 'Biaya tambahan', 'Status bayar'],
            'rows' => $returns->map(fn (EquipmentReturn $r) => [
                $r->dikembalikan_at->format('d/m/Y H:i'),
                $r->booking->kode_booking,
                $r->booking->nama_pelanggan,
                $r->items->sum('jumlah_baik'),
                $r->items->sum('jumlah_rusak'),
                $r->items->sum('jumlah_hilang'),
                rupiah($r->biaya_tambahan),
                $r->status_bayar->label(),
            ])->values()->all(),
        ];
    }

    /**
     * A6 + D2: pemeriksaan kelengkapan. Temuan "blokir" menahan laporan (cabang [Belum Lengkap]);
     * temuan "info" hanya catatan (misal biaya tambahan yang sah tercatat belum lunas).
     *
     * @return list<array{tingkat:string, pesan:string, ref:string, route:string, aksi:string}>
     */
    public function periksaKelengkapan(ReportType $jenis, Carbon $m, Carbon $s): array
    {
        $hasil = [];
        $hariIni = today()->toDateString();

        $terlambatKembali = fn () => Booking::where('status', BookingStatus::SEDANG_DISEWA->value)
            ->whereDate('tanggal_kembali', '<', $hariIni)
            ->whereDate('tanggal_ambil', '<=', $s->toDateString())
            ->whereDate('tanggal_kembali', '>=', $m->toDateString())
            ->get()
            ->map(fn (Booking $b) => [
                'tingkat' => 'blokir',
                'pesan' => 'Lewat jadwal kembali ('.$b->tanggal_kembali->format('d/m').') tetapi pengembalian belum dicatat.',
                'ref' => $b->kode_booking,
                'route' => route('pengembalian.show', $b),
                'aksi' => 'Catat pengembalian',
            ]);

        $biayaBelumLunas = fn () => EquipmentReturn::with('booking')
            ->where('status_bayar', ReturnPaymentStatus::BELUM_LUNAS->value)
            ->whereBetween('dikembalikan_at', [$m, $s])
            ->get()
            ->map(fn (EquipmentReturn $r) => [
                'tingkat' => 'info',
                'pesan' => 'Biaya tambahan '.rupiah($r->sisa_biaya).' tercatat belum lunas.',
                'ref' => $r->booking->kode_booking,
                'route' => route('pembayaran.kasir', $r->booking),
                'aksi' => 'Tagih di kasir',
            ]);

        if ($jenis === ReportType::PENYEWAAN) {
            $hasil = $terlambatKembali()->all();

            $lewatTanpaDp = Booking::where('status', BookingStatus::MENUNGGU_DP->value)
                ->whereDate('tanggal_ambil', '<', $hariIni)
                ->whereBetween('created_at', [$m, $s])
                ->get();
            foreach ($lewatTanpaDp as $b) {
                $hasil[] = [
                    'tingkat' => 'blokir',
                    'pesan' => 'Tanggal ambil sudah lewat, DP belum dibayar, status belum diperbarui.',
                    'ref' => $b->kode_booking,
                    'route' => route('pemesanan.show', $b),
                    'aksi' => 'Batalkan / perbarui',
                ];
            }

            $tidakDiambil = Booking::whereIn('status', [BookingStatus::DP_TERVERIFIKASI->value, BookingStatus::LUNAS->value])
                ->whereDate('tanggal_kembali', '<', $hariIni)
                ->whereBetween('created_at', [$m, $s])
                ->get();
            foreach ($tidakDiambil as $b) {
                $hasil[] = [
                    'tingkat' => 'blokir',
                    'pesan' => 'Masa sewa sudah lewat tetapi pengambilan belum dicatat.',
                    'ref' => $b->kode_booking,
                    'route' => route('pengambilan.show', $b),
                    'aksi' => 'Telusuri pengambilan',
                ];
            }
        }

        if ($jenis === ReportType::PEMBAYARAN) {
            $verifikasi = Payment::with('booking')
                ->where('status', PaymentStatus::MENUNGGU_VERIFIKASI->value)
                ->whereBetween('created_at', [$m, $s])
                ->get();
            foreach ($verifikasi as $p) {
                $hasil[] = [
                    'tingkat' => 'blokir',
                    'pesan' => 'Pembayaran '.strtolower($p->jenis->label()).' '.rupiah($p->nominal_dibayar).' (tagihan '.rupiah($p->nominal_tagihan).') masih menunggu verifikasi.',
                    'ref' => $p->booking->kode_booking,
                    'route' => route('pembayaran.kasir', $p->booking),
                    'aksi' => 'Verifikasi di kasir',
                ];
            }
            $hasil = array_merge($hasil, $biayaBelumLunas()->all());
        }

        if ($jenis === ReportType::PENGEMBALIAN) {
            $hasil = array_merge($terlambatKembali()->all(), $biayaBelumLunas()->all());
        }

        return array_values($hasil);
    }

    private function kpi(string $label, int|float $nilai, string $format, ?string $hint = null): array
    {
        $teks = match ($format) {
            'rupiah' => rupiah($nilai),
            'hari' => str_replace('.', ',', (string) $nilai).' hari',
            default => number_format($nilai, 0, ',', '.'),
        };

        return ['label' => $label, 'nilai' => $nilai, 'format' => $format, 'teks' => $teks, 'hint' => $hint];
    }

    private function seri(string $judul, string $tipe, string $format, Collection $hari, callable $nilai): array
    {
        return [
            'judul' => $judul,
            'tipe' => $tipe,
            'format' => $format,
            'labels' => $hari->map(fn ($d) => Carbon::parse($d)->format('d/m'))->all(),
            'values' => $hari->map(fn ($d) => $nilai($d))->all(),
        ];
    }
}
