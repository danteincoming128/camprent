# Skema Database CampRent

MySQL (utf8mb4). Migrasi ada di `database/migrations`. Semua perubahan status/stok dilakukan di service class dalam `DB::transaction` dengan `lockForUpdate`.

## Diagram relasi

```mermaid
erDiagram
    users ||--o{ bookings : "dibuat_oleh"
    users ||--o{ payments : "user_id"
    users ||--o{ reports : "dibuat_oleh"
    equipments ||--o{ booking_items : ""
    bookings ||--|{ booking_items : ""
    bookings ||--o{ payments : ""
    bookings ||--o| pickups : ""
    pickups ||--o{ pickup_items : ""
    pickups ||--o{ pickup_events : ""
    bookings ||--o| equipment_returns : ""
    equipment_returns ||--o{ return_items : ""
    equipment_returns ||--o{ payments : "biaya tambahan"
```

## Tabel

### `users`
| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | bigint PK | |
| name | varchar | |
| username | varchar(50) unik | dipakai login |
| role | varchar(20) | `PETUGAS` \| `PEMILIK` |
| password | varchar | hash bcrypt |
| remember_token, timestamps | | |

Pelanggan **tidak** disimpan di `users` (tanpa akun).

### `equipments`
| Kolom | Tipe | Keterangan |
|-------|------|------------|
| nama, kategori, deskripsi | varchar/text | |
| harga_sewa_per_hari | int | rupiah |
| stok_total | int | unit milik toko |
| stok_rusak | int | unit **Perlu Diperbaiki** (tidak bisa disewa) |
| emoji | varchar(16) | ikon |
| aktif | bool | |

**Stok tersedia (rentang tanggal)** = `stok_total − stok_rusak − reserved`, dengan *reserved* = Σ `booking_items.jumlah` dari pesanan berstatus `MENUNGGU_DP / DP_TERVERIFIKASI / LUNAS / SEDANG_DISEWA` yang `tanggal_ambil ≤ selesai` dan `tanggal_kembali ≥ mulai`.

### `bookings`
| Kolom | Tipe | Keterangan |
|-------|------|------------|
| kode_booking | varchar(20) unik | `CR-XXXXXX`, identitas pelanggan |
| nama_pelanggan, no_hp, email, catatan | | data pelanggan |
| tanggal_ambil, tanggal_kembali | date | |
| lama_sewa | smallint | hari, min 1 |
| total_biaya, dp, total_dibayar | int | `dp` = 30% total (config) |
| status | varchar(30) | lihat siklus di bawah |
| sumber | varchar(20) | `PETUGAS` \| `APLIKASI` |
| dibuat_oleh | FK users null | |
| alasan_batal, dibatalkan_at | | |

```
MENUNGGU_DP ──DP──▶ DP_TERVERIFIKASI ──pelunasan──▶ LUNAS ──serah──▶ SEDANG_DISEWA ──kembali──▶ SELESAI
     └──────────── dibatalkan ────────▶ DIBATALKAN
```

### `booking_items`
`booking_id` (cascade), `equipment_id`, `jumlah`, `harga_per_hari` (harga saat pesan), `subtotal` = jumlah × harga × lama_sewa.

### `payments`
| Kolom | Keterangan |
|-------|------------|
| booking_id, equipment_return_id | return diisi untuk biaya tambahan |
| jenis | `DP` \| `PELUNASAN` \| `BIAYA_TAMBAHAN` |
| metode | `QRIS` (simulasi) \| `TUNAI` \| `CADANGAN` |
| nominal_tagihan, nominal_dibayar | |
| status | `MENUNGGU` (QR aktif) \| `BERHASIL` \| `MENUNGGU_VERIFIKASI` (tunai ≠ tagihan) \| `DITOLAK` \| `KEDALUWARSA` |
| qris_token (unik), expires_at | URL QR `/qris/{token}` |
| paid_at, dikonfirmasi_oleh, catatan, user_id | jejak verifikasi |

### `pickups`, `pickup_items`, `pickup_events`
- `pickups`: satu per pesanan; `status` `DITUNDA | PERSIAPAN | SIAP | PELANGGAN_DATANG | DISERAHKAN`, `jadwal_ulang`, `masalah` (JSON item tidak layak menunggu penyesuaian), `pelanggan_diperiksa`, `diserahkan_at`, `petugas_id`.
- `pickup_items`: `kondisi_awal` (`BAIK | LECET | KOTOR`) per item yang diserahkan.
- `pickup_events`: jejak node activity diagram yang dilalui (`node` = id di file .drawio, mis. `R1`, `A11`).

### `equipment_returns`, `return_items`
- `equipment_returns`: `jumlah_sesuai`, `catatan_selisih`, `biaya_tambahan`, `biaya_dibayar`, `status_bayar` (`TIDAK_ADA | LUNAS | BELUM_LUNAS`), `dikembalikan_at`.
- `return_items`: `jumlah_disewa`, `jumlah_kembali`, `jumlah_baik`, `jumlah_rusak`, `jumlah_hilang` (= disewa − kembali), `kondisi_awal`, `biaya`.
- Efek stok: rusak → `equipments.stok_rusak += n`; hilang → `equipments.stok_total −= n`.

### `reports`
`jenis` (`PENYEWAAN | PEMBAYARAN | PENGEMBALIAN`), `periode_mulai`, `periode_selesai`, `ringkasan` (JSON snapshot KPI/grafik/tabel saat diserahkan — dibaca Pemilik apa adanya), `catatan`, `status` (`DISERAHKAN | DIBACA`), `dibuat_oleh`, `diserahkan_at`, `dibaca_at`.

### Tabel bawaan Laravel
`sessions`, `cache`, `cache_locks` (dipakai bila `SESSION_DRIVER`/`CACHE_STORE` = `database`), `migrations`.
