# Panduan Demo CampRent

Urutan yang disarankan untuk presentasi: **Diagram Alur → UC1 → UC2 → UC3 → UC4 → UC5**.
Setiap use case bisa juga didemokan sendiri-sendiri — siapkan datanya dengan `php artisan camprent:demo <use-case>`.

Tip: di setiap layar operasional klik **🗺️ Lihat Diagram Alur** — node yang sedang dikerjakan akan bersinar di diagram, jadi penguji bisa melihat bahwa aplikasi mengikuti activity diagram.

---

## 0. Persiapan (5 menit sebelum presentasi)

1. `php artisan migrate:fresh --seed` (atau `php artisan camprent:demo reset`).
2. Jalankan `serve-lan.bat` atau `php artisan serve --host=0.0.0.0 --port=8000`.
3. Login **petugas / petugas123** → menu **Operasional → Pembayaran → 📶 Cek jaringan**.
4. Pindai QR uji dengan ponsel. Jika muncul **“Ponsel terhubung ke laptop!”**, QR pembayaran pasti bisa dibuka.

### Pilihan jaringan

| Kondisi | Yang dilakukan |
|---------|----------------|
| **Wi-Fi rumah/lab** (laptop & ponsel satu jaringan) | Biasanya langsung berhasil. Pilih IP LAN yang benar di halaman *Cek jaringan* jika ada lebih dari satu. |
| **Wi-Fi kampus** | Sering mengaktifkan *client isolation* (antar-perangkat diblokir). Jika tes ping gagal, pindah ke hotspot. |
| **Hotspot ponsel** (paling andal) | Nyalakan hotspot di ponsel A, sambungkan laptop ke hotspot itu. Ponsel A (atau ponsel B yang ikut tersambung) bisa memindai QR. IP laptop biasanya `192.168.43.x` (Android) atau `172.20.10.x` (iPhone). |
| **Windows Firewall** bertanya | Pilih *Allow* untuk jaringan **Private**. Jika terlanjur ditolak: *Windows Security → Firewall → Allow an app* → centang `php.exe`. |
| **Laragon `camprent.test`** | Nama `.test` tidak dikenal ponsel. Untuk demo QR gunakan `php artisan serve --host=0.0.0.0`. |
| **Semua gagal / tanpa jaringan** | Pakai **tombol cadangan “Tandai DP Berhasil”** (tab *Cadangan* di kasir, menu *Cadangan DP* Pemilik, atau halaman `/booking/{kode}` Pelanggan). |

Alamat QR juga bisa dipaksa lewat `.env`: `CAMPRENT_PUBLIC_URL=http://192.168.43.10:8000`.

---

## Diagram Alur (`/alur`, bisa tanpa login)

1. Tunjukkan **ringkasan jumlah komponen** per diagram (dihitung dari XML file `.drawio`).
2. Klik tab **UC1–UC5**. Tunjukkan zoom (roda mouse), geser (drag), **Fit**, **↔**.
3. Pilih **Jalur optimistic** → **▶ Putar Alur**: token bergerak dari Initial Node sampai Activity Final; jejak langkah tampil di panel kiri bawah.
4. Pilih **Jalur pessimistic** → semua cabang alternatif dilewati satu kali.
5. Pilih **Pilih cabang manual** → di setiap Decision muncul tombol guard, misal `[Belum Diterima]` / `[Sudah Diterima]`.
6. Gulir ke **Tabel komponen**: kolom Simbol, Komponen, Jumlah, Fungsi, Contoh dari diagram.

---

## UC1 — Pemesanan Penyewaan (`camprent:demo pemesanan`)

**Optimistic**
1. Petugas → **Pemesanan → ＋ Pemesanan baru** (atau Pelanggan → **Pesan Peralatan** tanpa login).
2. Langkah 1: isi nama, HP, tanggal ambil besok, kembali lusa → *Lanjut*.
3. Langkah 2: pilih *Tenda Dome 2 Orang* ×1, *Sleeping Bag* ×2. Badge stok menunjukkan ketersediaan untuk tanggal tersebut; struk di kanan menghitung perkiraan.
4. Langkah 3: sistem memeriksa ketersediaan (**A6 → D2 [Tersedia]**) dan menghitung biaya (**A9/A10**): total, DP 30%, sisa.
5. Langkah 4: centang konfirmasi pelanggan (**A11**) → *Konfirmasi & simpan* (**A12/A13**).
6. Halaman detail menampilkan **kode booking + info DP** (**A14**) dan tombol *Salin pesan* untuk WhatsApp.

**Pessimistic**
- **[Tidak Lengkap / Tidak Valid]**: kosongkan No. HP atau set tanggal kembali sebelum tanggal ambil → kembali ke langkah 1 dengan daftar perbaikan (A4/A5 → M1).
- **[Tidak Tersedia]**: pesan **Tenda Family 6 Orang ×1** pada tanggal yang dipakai `CR-PSN01` (lihat output perintah demo, ±5–7 hari lagi). Muncul **A7** + **A8** alternatif: kurangi jumlah / ganti Tenda Dome 4 Orang / geser tanggal.
  - **D3 [Ya]** → klik salah satu alternatif → cek ulang.
  - **D3 [Tidak]** → *Tidak ada kesepakatan* → layar **Flow Final** (tidak ada data tersimpan).

---

## UC2 — Pembayaran Penyewaan (`camprent:demo pembayaran`)

**Optimistic — QRIS DP (`CR-BYR01`)**
1. **Operasional → Pembayaran**, ketik `BYR01` → kasir split-screen.
2. Tab **QRIS** → **Buat QR Uang Muka (DP)**. QR SVG muncul dengan hitung mundur & indikator polling.
3. Pindai QR dengan ponsel → halaman **Simulasi QRIS** (label *SIMULASI · MODE DEMO*) → **Konfirmasi Pembayaran**.
4. Dalam ≤2 detik layar kasir berubah menjadi **✓ Pembayaran diterima** dan status **DP Terverifikasi** (**A5–A9**).

**Pelunasan (`CR-BYR02`)** — tab QRIS membuat QR pelunasan, atau tab **Tunai** → *Uang pas* → status **Lunas**.

**Pessimistic**
- **[Belum Diterima]**: biarkan QR kedaluwarsa (atau ubah `CAMPRENT_QRIS_TTL=30` untuk demo cepat) → muncul **R1** + tombol *Salin pesan pengingat* → buat QR baru.
- **[Tidak Sesuai]** (`CR-BYR03`): panel kiri menampilkan tunai menunggu verifikasi (**R2**). Isi nominal yang benar → *Perbaiki & verifikasi* (**R3 → D3 [Sama] → A7**), atau *Tolak*.
- Coba sendiri: tab Tunai → *Simulasi kurang Rp 5.000* → status *Menunggu verifikasi*.

**Tombol cadangan (`CR-BYR04`)**
- Petugas: kasir → tab **Cadangan** → *Tandai DP Berhasil*.
- Pemilik: login *pemilik* → **Cadangan DP** → tombol pada `CR-BYR04`.
- Pelanggan: buka `/booking/CR-BYR04` → *Tandai DP Berhasil (cadangan)*.
- Tekan dua kali / dari pihak lain → pesan “sudah terverifikasi sebelumnya” (idempotent; DP tidak tercatat ganda).

---

## UC3 — Pengambilan Peralatan (`camprent:demo pengambilan`)

**Optimistic (`CR-AMB01`)** — **Operasional → Pengambilan** → `AMB01`:
1. Langkah 1: **D1 [Memenuhi]** (DP terverifikasi).
2. Langkah 2: semua jumlah layak, pilih kondisi awal → *Simpan hasil persiapan* (**A3 → D2 [Lengkap dan Layak] → A4**).
3. Langkah 3: centang pelanggan sudah memeriksa → *Pelanggan datang* (**D3 [Datang] → A5**).
4. Langkah 4: pelunasan tunai sisa tagihan (**A6/A7**) — atau tombol *Lunasi via QRIS di kasir*.
5. Langkah 5: centang diterima → *Serahkan* (**A8–A11**) → status **Sedang Disewa**. Panel *Jejak alur* mencatat node yang dilalui.

**Pessimistic**
- **[Belum Memenuhi]** (`CR-AMB02`): langkah 1 merah → *Catat penundaan* (**R1**) → arahkan ke kasir.
- **[Tidak Layak]** (`CR-AMB03`): isi jumlah layak tenda = 1 → **R2** pilihan: ganti unit lain / ganti alat lain / kurangi jumlah → centang **[Pelanggan Setuju]** → **R3** pesanan diperbarui → siapkan ulang (kembali ke M2). Unit tidak layak masuk *Perlu Diperbaiki* di Inventaris.
- **[Tidak Datang]**: di langkah 3 isi jadwal baru → **R4** tercatat → kembali ke M3.

---

## UC4 — Pengembalian Peralatan (`camprent:demo pengembalian`)

**Optimistic (`CR-KMB01`)** — **Operasional → Pengembalian** → `KMB01` → biarkan semua *Kembali* = jumlah sewa, *Rusak* = 0 → **D1 [Sesuai]**, **D2 [Tidak Ada]** → *Simpan pengembalian* (**A9**) → pesanan **Selesai**.

**Pessimistic (`CR-KMB02`)**
1. Kursi Lipat: *Kembali* 3 dari 4 → struk menampilkan **[Tidak Sesuai] → R1**: isi catatan + centang konfirmasi ke pelanggan.
2. Tenda Dome 4 Orang: *Rusak* 1 → **D2 [Ada Kerusakan / Kehilangan] → A5**: biaya terisi otomatis dan **bisa diedit**.
3. Pilih pembayaran:
   - *Tunai sekarang* → **D3 [Sudah Dibayar] → A7** (status Lunas), atau
   - *QRIS* → diarahkan ke kasir dengan tagihan *Biaya Tambahan*, atau
   - *Belum dibayar* → **R2** tercatat *Belum lunas* (bisa dilunasi nanti dari halaman pengembalian / kasir).
4. Buka **Inventaris**: tenda rusak di kolom *Perlu diperbaiki* (**D4 [Tidak Layak] → R3**), stok total kursi berkurang 1. Tombol *Selesai diperbaiki* mengembalikan unit menjadi *Tersedia*.

---

## UC5 — Pelaporan Penyewaan (`camprent:demo pelaporan`)

1. **Operasional → Pelaporan**. Pilih jenis (**A2**) *Penyewaan*, preset **30h** (**A3**) → **▶ Proses (A4)**.
2. Pipeline **Extract → Transform → Validate → Publish** menyala; tampil KPI, grafik SVG buatan sendiri, peringkat peralatan, tabel data (**A5**).
3. **A6 / D2**: panel *Pemeriksaan kelengkapan* menunjukkan **[Belum Lengkap]** — `CR-LAP90` lewat jadwal kembali tetapi belum dicatat. Klik *Catat pengembalian* (**R2**), simpan, kembali ke Pelaporan → **Proses** lagi → **[Lengkap]**.
4. **A7**: isi catatan → *Serahkan laporan*.
5. **A8**: logout → login **pemilik / pemilik123** → **Laporan Masuk** → buka laporan (snapshot **read-only**, status berubah *Sudah dibaca*).
6. **D3 / R3**: *Unduh CSV* atau *Cetak* (Petugas maupun Pemilik).

Variasi:
- **[Tidak Tersedia]** (**D1 → R1**): preset *Tahun lalu* → “Data laporan belum tersedia”.
- Jenis *Pembayaran* → `CR-LAP91` (tunai menunggu verifikasi) menahan laporan sampai dikoreksi di kasir.
- Jenis *Pengembalian* → biaya tambahan yang belum lunas ditampilkan sebagai catatan (tidak menahan laporan, karena memang tercatat sah).

---

## Reset cepat di tengah demo

```bat
php artisan camprent:demo pembayaran     :: menyiapkan ulang data CR-BYR..
php artisan camprent:demo reset          :: semua kembali ke awal
```
