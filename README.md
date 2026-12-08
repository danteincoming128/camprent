# ⛺ CampRent — Sistem Informasi Penyewaan Peralatan Camping

Tugas mata kuliah **PSBO (Perancangan Sistem Berorientasi Objek)** — Program Studi Sistem Informasi, Universitas Muria Kudus.
Aplikasi Laravel 12 yang mengimplementasikan **5 system use case** sesuai dokumen *System Use Case* dan **5 activity diagram** (`.drawio`) kelompok.

| # | Use case | Aktor utama | Aktor tambahan | Aksen UI |
|---|----------|-------------|----------------|----------|
| 1 | Pemesanan Penyewaan | Petugas | Pelanggan | hijau/lime · wizard 4 langkah + struk |
| 2 | Pembayaran Penyewaan | Petugas | Pelanggan | teal · kasir split-screen + QRIS simulasi |
| 3 | Pengambilan Peralatan | Petugas | Pelanggan | amber · checklist vertikal |
| 4 | Pengembalian Peralatan | Petugas | Pelanggan | rose · tabel inspeksi + struk |
| 5 | Pelaporan Penyewaan | Petugas | Pemilik | indigo · dashboard data-engineering |

---

## 1. Kebutuhan

- **Laragon** (Windows) dengan **PHP 8.3** dan **MySQL** (atau PHP 8.2+ di OS lain)
- Composer (sudah ada di Laragon)
- Ekstensi PHP: `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `tokenizer`, `xml`, `ctype`
- Untuk `php artisan test`: ekstensi `pdo_sqlite` + `sqlite3` (Laragon → *Menu → PHP → Extensions*)
- Tidak perlu Node.js/Vite. Tidak ada CDN — semua CSS/JS ada di `public/`, aplikasi jalan **offline**.

Package tambahan hanya **`bacon/bacon-qr-code`** (membuat QR SVG di server).

## 2. Instalasi di Laragon

```bat
:: 1. Ekstrak folder "camprent" ke C:\laragon\www\camprent, lalu buka Terminal Laragon di folder itu
cd C:\laragon\www\camprent

:: 2. Pasang dependensi (butuh internet sekali saja)
composer install

:: 3. Konfigurasi
copy .env.example .env
php artisan key:generate

:: 4. Buat database "camprent" (Laragon → Database → HeidiSQL, atau:)
mysql -u root -e "CREATE DATABASE IF NOT EXISTS camprent CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

:: 5. Tabel + data demo kelima use case
php artisan migrate:fresh --seed

:: 6. Jalankan (0.0.0.0 agar ponsel di jaringan yang sama bisa membuka QR)
php artisan serve --host=0.0.0.0 --port=8000
```

Atau jalankan **`setup.bat`** (langkah 2–5) lalu **`serve-lan.bat`** (langkah 6).

Buka `http://localhost:8000` di laptop. Untuk demo QRIS buka lewat IP LAN, misal `http://192.168.1.5:8000` (lihat menu **Cek jaringan**).

> Ingin tanpa MySQL? Ubah `.env`: `DB_CONNECTION=sqlite`, hapus baris `DB_DATABASE`, buat file kosong `database/database.sqlite`, lalu `php artisan migrate:fresh --seed`.

## 3. Akun demo

| Role | Username | Password | Setelah login |
|------|----------|----------|---------------|
| PETUGAS | `petugas` | `petugas123` | Dashboard operasional |
| PEMILIK | `pemilik` | `pemilik123` | Laporan Masuk |

Pelanggan **tidak punya akun** — dikenali lewat **kode booking** (`/cek-booking`, `/booking/{kode}`).

## 4. Data demo per use case

`php artisan migrate:fresh --seed` sudah mengisi data untuk semua use case. Untuk menyiapkan ulang **satu** use case (misal setelah dipakai demo):

```bat
php artisan camprent:demo pemesanan
php artisan camprent:demo pembayaran
php artisan camprent:demo pengambilan
php artisan camprent:demo pengembalian
php artisan camprent:demo pelaporan
php artisan camprent:demo semua
php artisan camprent:demo reset      :: = migrate:fresh --seed
```

| Kode | Use case | Untuk mendemokan |
|------|----------|------------------|
| `CR-PSN01` | Pemesanan | Semua Tenda Family 6 Orang sudah dipesan → cabang **[Tidak Tersedia]** + alternatif |
| `CR-BYR01` | Pembayaran | QRIS DP (optimistic) |
| `CR-BYR02` | Pembayaran | Pelunasan (QRIS / tunai) |
| `CR-BYR03` | Pembayaran | Tunai kurang → **[Tidak Sesuai]** menunggu verifikasi → koreksi |
| `CR-BYR04` | Pembayaran | Tombol cadangan (Pelanggan / Pemilik) |
| `CR-AMB01` | Pengambilan | Optimistic: siapkan → datang → lunasi → serahkan |
| `CR-AMB02` | Pengambilan | **[Belum Memenuhi]** DP belum dibayar |
| `CR-AMB03` | Pengambilan | **[Tidak Layak]** (ganti unit/alat) & **[Tidak Datang]** (jadwal ulang) |
| `CR-KMB01` | Pengembalian | Semua kembali baik |
| `CR-KMB02` | Pengembalian | Rusak + hilang, biaya tambahan, belum lunas |
| `CR-LAP01..15` | Pelaporan | Riwayat 30 hari |
| `CR-LAP90/91` | Pelaporan | Data **[Belum Lengkap]** (lewat jadwal kembali, tunai menunggu verifikasi) |

Panduan langkah demi langkah: **[docs/PANDUAN_DEMO.md](docs/PANDUAN_DEMO.md)**.

## 5. Keputusan desain

1. **Diagram** — halaman `/alur` merender 5 diagram **langsung dari file `.drawio`** di `resources/diagrams/` memakai parser JS buatan sendiri (`public/js/drawio-parser.js`, tanpa library). Mendukung vertex rounded/rhombus/ellipse/endState/sumEllipse, edge ortogonal + waypoint, label guard, swimlane, zoom/pan/fit/pinch, highlight node, dan mode **Putar Alur** (optimistic / pessimistic / pilih cabang manual). **Tabel komponen** (Initial Node, Action, Decision, Merge, Control Flow, Guard Condition, Swimlane, Activity Final, Flow Final, Fork & Join) dihitung otomatis dari XML. XML disajikan oleh route `/alur/xml/{slug}` dengan whitelist slug (`config/camprent.php`) + `basename()` sehingga aman dari path traversal.
2. **Pembayaran** — **simulasi QRIS**, bukan payment gateway. QR (SVG dari server) berisi URL `/qris/{token}`; pelanggan membukanya di ponsel lalu menekan *Konfirmasi*; layar Petugas mendeteksi lewat **polling 2 detik**.
3. **Tombol cadangan “Tandai DP Berhasil”** untuk **Petugas** (kasir), **Pemilik** (menu *Cadangan DP*), dan **Pelanggan** (`/booking/{kode}`, hanya bila `CAMPRENT_DEMO_MODE=true`). Aksi **idempotent** dan diberi label *Simulasi / Mode Demo*.
4. **Tampilan berbeda per use case** — layout, aksen warna, dan pola interaksi berbeda; CSS/JS terpisah (`uc-*.css`, `uc-*.js`). Sentuhan 3D ringan murni CSS (`.tilt`).
5. **Role** PETUGAS dan PEMILIK dengan satu form login; middleware `role:`.
6. Setiap layar operasional punya tombol **Lihat Diagram Alur** (modal) yang menyorot node diagram sesuai keadaan layar, dan pesan error alur menyebut node cabang (mis. `R2`).
7. **Controller tipis** — logika di service class (`app/Services`). Semua perubahan status/stok dalam `DB::transaction` + `lockForUpdate`.
8. **Alamat QR** tidak memakai 127.0.0.1: prioritas `CAMPRENT_PUBLIC_URL` → pilihan di halaman *Cek jaringan* → host yang dibuka → deteksi IP LAN otomatis.

### Aturan bisnis

- Stok tersedia = `stok_total − stok_rusak − reserved`; *reserved* = unit pada pesanan non-DIBATALKAN & non-SELESAI yang tanggalnya beririsan.
- Lama sewa = selisih hari (min. 1, maks. 30). DP = **30%** total (`CAMPRENT_DP_PERSEN`).
- Status pesanan: `MENUNGGU_DP → DP_TERVERIFIKASI → LUNAS → SEDANG_DISEWA → SELESAI | DIBATALKAN`.
- Tunai ≠ tagihan → `MENUNGGU_VERIFIKASI` (bisa dikoreksi / ditolak).
- Peralatan diserahkan hanya setelah **lunas**.
- Pengembalian: unit rusak → `stok_rusak` (Perlu Diperbaiki), unit hilang → `stok_total` berkurang. Biaya tambahan default rusak = 4× harga/hari, hilang = 20× harga/hari (bisa diedit Petugas). Tidak ada denda keterlambatan (sesuai dokumen use case).
- Laporan hanya bisa diserahkan bila data tersedia **dan** tidak ada pencatatan yang tertahan (pembayaran menunggu verifikasi, pesanan lewat jadwal yang belum diperbarui).

## 6. Struktur penting

```
app/
  Console/Commands/CampRentDemo.php     perintah camprent:demo
  Enums/                                status (BookingStatus, PaymentStatus, ...)
  Exceptions/AlurException.php          langkah yang ditolak aturan diagram
  Http/Controllers/                     controller tipis per use case
  Http/Requests/                        validasi (D1 pemesanan, nominal, laporan)
  Models/                               Booking, Equipment, Payment, Pickup, ...
  Services/                             BookingService, AvailabilityService, PricingService,
                                        PaymentService, QrCodeService, NetworkService,
                                        PickupService, ReturnService, ReportService
  Services/Demo/                        data demo per use case
  Support/AlurPosisi.php                peta keadaan layar → node diagram
config/camprent.php                     DP, QRIS, tarif biaya tambahan, whitelist diagram
resources/diagrams/*.drawio             5 activity diagram (sumber /alur)
resources/views/                        Blade per use case
public/css/  app.css, diagram.css, uc-pemesanan.css, uc-pembayaran.css, uc-pengambilan.css,
             uc-pengembalian.css, uc-pelaporan.css
public/js/   drawio-parser.js, alur.js, app.js, mini-chart.js, uc-*.js
tests/       Unit + Feature (QRIS, cadangan, tunai, pengambilan, pengembalian, pelaporan, diagram, demo)
docs/        PANDUAN_DEMO.md, SKEMA_DATABASE.md, PDF System Use Case
```

## 7. Pengujian

```bat
php artisan test
```

Test memakai SQLite in-memory (lihat `phpunit.xml`), jadi tidak menyentuh database MySQL Anda. Cakupan: login & role, endpoint diagram (whitelist/path traversal), pemesanan & ketersediaan, QRIS (buat QR, scan, polling, kedaluwarsa, idempotent), tombol cadangan 3 pihak, tunai/koreksi/tolak, pengambilan (semua cabang), pengembalian & stok, pelaporan & inbox Pemilik, CSV, perintah demo.

## 8. Dokumentasi lain

- [Panduan demo per use case](docs/PANDUAN_DEMO.md) — termasuk Wi-Fi kampus, hotspot, dan tombol cadangan
- [Skema database](docs/SKEMA_DATABASE.md)
- `docs/Sistem Use Case Penyewaan Peralatan Camping.pdf`
