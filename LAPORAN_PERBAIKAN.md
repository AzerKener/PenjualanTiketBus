# Laporan Perbaikan — Sistem Pemesanan Tiket Bus (BusTicket)

Tanggal eksekusi: 30 Desember 2026
Repo: `https://github.com/AzerKener/PenjualanTiketBus` (branch `main`, commit perbaikan `2dcfa62`)
Lokasi project: `C:\Users\user\Downloads\Laravel Bus\PenjualanTiketBus`

---

## 1. Ringkasan

Berdasarkan `LAPORAN_FINAL_TestingDariKelompokLain.docx` (pengujian 62 kasus: 60 PASS, 1 FAIL, 1 BLOCKED), perbaikan yang dilakukan:

| Saran Kelompok Penguji | Tindakan | Status |
|---|---|---|
| **BUG-01 / TC-43 (High)** — Tolak pesanan pending gagal, status tidak berubah menjadi `batal` | Perbaiki skema database (`status_pembayaran` sebelumnya hanya `pending`,`lunas`) + perbaiki tampilan status `batal` di halaman terkait | **FIXED & TERVERIFIKASI** |
| **TC-38** — Pembayaran Transfer Bank sebelumnya BLOCKED karena Midtrans server key tidak tersedia | Aktifkan Midtrans Sandbox (key di `.env` lokal), verifikasi Snap Token, pembayaran BCA VA di simulator, dan webhook otomatis ke status `lunas` | **PASS & TERVERIFIKASI** |
| Temuan tambahan: `Sales\LaporanController` tidak ada padahal route `/sales/laporan` terdaftar | Tambahkan controller laporan khusus Sales (data dibatasi pool sales) + route export CSV | **FIXED & TERVERIFIKASI** |

Tema/desain tidak diubah. Perubahan tampilan hanya penambahan kondisi untuk status `batal` memakai komponen/warna badge yang sudah ada.

---

## 2. Akar Masalah BUG-01

Kode controller sebenarnya sudah mengirim status `batal`:

- `app/Http/Controllers/Admin/TransaksiController.php` → `tolak()`
- `app/Http/Controllers/Sales/TransaksiController.php` → `tolak()`

Namun kolom database didefinisikan di migration `2026_01_01_000060_create_pemesanans_table.php`:

```php
$table->enum('status_pembayaran', ['pending', 'lunas'])->default('pending');
```

Tidak ada migration yang menambahkan nilai `batal`. Akibatnya query `update pemesanans set status_pembayaran = 'batal'` ditolak MySQL.

### Bukti sebelum perbaikan (reproduksi TC-43)

- Login admin (`admin@busticket.id`) → `GET /admin/transaksi` → 200.
- `PATCH /admin/transaksi/3/tolak` (pesanan pending) → **HTTP 500 Internal Server Error**.
- Isi `storage/logs/laravel.log`:

```
SQLSTATE[01000]: Warning: 1265 Data truncated for column 'status_pembayaran' at row 1
SQL: update `pemesanans` set `status_pembayaran` = batal, ... where `id` = 3
```

- Kondisi database setelah request gagal:
  - `pemesanans.id=3` → `status_pembayaran = pending` (tidak berubah)
  - `penumpangs` untuk pemesanan 3 → masih 1 baris (kursi belum dilepas)

---

## 3. Perubahan yang Dilakukan

### 3.1 BUG-01 — Migration baru

File baru: `database/migrations/2026_07_02_000000_add_batal_to_status_pembayaran_on_pemesanans.php`

- `up()`: mengubah kolom `status_pembayaran` menjadi `enum('pending','lunas','batal')` default `pending`.
- `down()`: mengembalikan transaksi `batal` menjadi `pending` lalu mengembalikan enum ke `('pending','lunas')`.

Dijalankan dengan `php artisan migrate` → sukses. Struktur kolom setelah migrate:

```
status_pembayaran | enum('pending','lunas','batal') | NO | | pending |
```

### 3.2 BUG-01 — Tampilan status `batal`

Tanpa perubahan tema, hanya menambahkan kondisi `batal` pada komponen yang sudah ada:

- `resources/views/admin/transaksi/index.blade.php`
  - Opsi filter status **Batal**.
  - Badge merah **Batal** (sebelumnya kondisi `else` menampilkan badge Pending untuk semua status selain `lunas`).
- `resources/views/user/riwayat.blade.php` — badge merah **DIBATALKAN**.
- `resources/views/user/etiket.blade.php` — badge merah **BATAL**.

Halaman Sales (`sales/transaksi`, `sales/dashboard`) sudah memiliki penanganan `batal`, tidak diubah.

### 3.3 Midtrans (TC-38)

- `.env.example` ditambah placeholder kosong:

```env
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false
```

- `.env` lokal diisi **Server Key / Signature Secret Key** dan **Client Key** dari akun Midtrans Sandbox. Key tidak di-commit karena `.env` sudah di-`.gitignore`; `.env.example` tetap kosong.
- Webhook Midtrans tidak bisa menjangkau `127.0.0.1`, sehingga saat pengujian dipakai **tunnel publik sementara** (SSH reverse tunnel). URL `https://<tunnel>/webhook/midtrans` dipasang sebagai **Payment Notification URL** di dashboard Midtrans Sandbox.
- Lingkungan PHP lokal sebelumnya belum punya CA bundle, sehingga request Snap gagal dengan `SSL certificate ... unable to get local issuer certificate`. Diperbaiki dengan mengisi `curl.cainfo` dan `openssl.cafile` di `php.ini` ke `C:\laragon\etc\ssl\cacert.pem` (backup: `C:\Users\user\AppData\Local\Temp\opencode\php.ini.before-cainfo`). Ini konfigurasi lingkungan, bukan perubahan kode aplikasi.

### 3.4 Temuan tambahan — `/sales/laporan`

Masalah: `routes/web.php` mendaftarkan `Sales\LaporanController@index`, tetapi file controller tidak ada dan belum ada route export.

Perbaikan:

- File baru: `app/Http/Controllers/Sales/LaporanController.php`
  - `index()` dan `exportCsv()` selalu membatasi data ke `pool_id` milik Sales yang login.
  - Memakai ulang tampilan `resources/views/admin/laporan/index.blade.php` dengan parameter `layout` dan `routePrefix`.
- `resources/views/admin/laporan/index.blade.php`
  - `@extends($layout ?? 'layouts.admin')`
  - Form action, tombol Reset, dan Export CSV mengikuti `routePrefix` (`admin` / `sales`).
  - Tampilan/markup laporan tidak diubah.
- `routes/web.php` — tambah route `sales.laporan.exportCsv`.

Catatan: sidebar Sales belum memiliki menu "Laporan" (tidak ditambahkan agar tidak mengubah navigasi/desain); halaman diakses lewat `/sales/laporan`.

---

## 4. Bukti Setelah Perbaikan

### 4.1 TC-43 (BUG-01) — ulang dengan pesanan pending id=3

- `PATCH /admin/transaksi/3/tolak` → redirect ke `/admin/transaksi` → **HTTP 200**, flash: `Transaksi #3 berhasil ditolak/dibatalkan.`
- Database:

| Kolom | Sebelum | Sesudah |
|---|---|---|
| `pemesanans.status_pembayaran` (id=3) | `pending` | **`batal`** |
| `penumpangs` untuk pemesanan 3 | 1 baris | **0 baris (kursi kembali tersedia)** |

- `GET /admin/transaksi` menampilkan badge **Batal** untuk transaksi tersebut; filter `?status_pembayaran=batal` mengembalikan transaksi "Uji BUG-01".
- `GET /tiket/riwayat` dan `GET /tiket/tiket/4` untuk user uji menampilkan badge **DIBATALKAN** / **BATAL**.
- Tidak ada error baru di `laravel.log` setelah perbaikan.

### 4.2 `/sales/laporan`

Login `sales@busticket.id` (pool 1 — Pool Utara):

| Pengujian | Hasil |
|---|---|
| `GET /sales/laporan` | 200; hanya **Pool Utara** yang tampil (Pool Timur/Barat tidak tampil) |
| `GET /sales/laporan?pool_id=2` | 200; Pool Timur tetap tidak tampil, data tetap Pool Utara |
| `GET /sales/laporan/export-csv` | 200 `text/csv`, hanya berisi jadwal pool sales |
| Halaman memakai layout Sales (bukan tautan/route admin) | Ya |

### 4.3 Admin laporan (regresi)

- `GET /admin/laporan` → 200, semua pool tampil (Utara, Timur, Barat), link export tetap ke route admin.
- `php artisan view:cache` → semua Blade berhasil dikompilasi.

### 4.4 `php artisan test`

- Unit `ExampleTest`: PASS.
- Feature `ExampleTest` bawaan Laravel: FAIL karena `GET /` mengembalikan 302 (redirect ke `/tiket`), sedangkan test bawaan mengharapkan 200. **Sudah demikian sebelum perubahan** dan tidak berkaitan dengan perbaikan ini.

### 4.5 TC-38 — Pembayaran Transfer via Midtrans Sandbox

Pesanan uji: id 6 "Uji Midtrans", metode Transfer, total Rp250.000 (user `uji.batal@example.com`).

| Tahap | Hasil |
|---|---|
| Pembuatan Snap Token | `snap_token` terisi (36 karakter) |
| Halaman sukses user | HTTP 200; tombol **Bayar Sekarang**, `snap.js`, dan Client Key sandbox tampil |
| Halaman Snap | Order ID `6-1798605433`, Rp250.000, metode **Bank Transfer → BCA Virtual Account** |
| Nomor VA | `73987745597488252221837` |
| Pembayaran di Midtrans Sandbox Simulator | "Simulated payment is successful." |
| Status transaksi Midtrans | `settlement` (`payment_type: bank_transfer`) |
| Webhook → database | `pemesanans.status_pembayaran` id 6 berubah otomatis dari `pending` menjadi **`lunas`** |
| Notifikasi & e-tiket | notifikasi user tercatat; halaman sukses menampilkan **PEMBAYARAN BERHASIL** + tautan **Lihat E-Ticket**; halaman e-tiket menampilkan **LUNAS** |
| Admin | transaksi "Uji Midtrans" tampil di `/admin/transaksi` |
| Log | tidak ada error baru setelah perbaikan CA |

---

## 5. Kondisi Lingkungan saat Pengerjaan

- PHP 8.4.25, Composer 2.10.3, Node v24.22.1, Laravel 12.
- Database: MySQL Laragon 8.4.9, database `penjualan_tiket_bus`.
  - **Catatan:** di mesin ini user `root` ternyata memakai password `root` (bukan kosong), sehingga `.env` diisi `DB_PASSWORD=root`.
  - Database sebelumnya sudah ada dan termigrasi penuh (5 user, 2 pemesanan); **backup sebelum perbaikan** disimpan di `C:\Users\user\AppData\Local\Temp\opencode\penjualan_tiket_bus_backup_before_fix.sql`.
  - MySQL tidak otomatis berjalan. Saat pengerjaan dijalankan manual dengan `mysqld --datadir=C:/laragon/data/mysql`.
  - `C:\laragon\bin\mysql\mysql-8.4.9-winx64\my.ini` sebelumnya menunjuk ke `C:/laragon/data/mysql-8.4` (data rusak/tidak bisa start); sudah diarahkan ke `C:/laragon/data/mysql` (backup: `C:\Users\user\AppData\Local\Temp\opencode\laragon-my.ini.before-fix`).
- `.env` lokal berisi: `APP_URL=http://127.0.0.1:8000`, `DB_CONNECTION=mysql`, `DB_DATABASE=penjualan_tiket_bus`, `DB_USERNAME=root`, `DB_PASSWORD=root`, serta key Midtrans Sandbox (`MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=false`).
- Akun uji dari seeder: `admin@busticket.id` / `sales@busticket.id` / `supir@busticket.id`, password `password123`.
- Data uji yang ditambahkan ke database:
  - Pemesanan id 3 "Uji BUG-01" (status `batal`, 0 penumpang).
  - User `uji.batal@example.com` dan pemesanan id 4 (status `batal`) untuk uji tampilan riwayat.
  - Pemesanan id 5 dan id 6 "Uji Midtrans" (metode Transfer). Id 6 terbayar via Sandbox dan berstatus `lunas`.
- `npm install` menghasilkan `package-lock.json` (sebelumnya tidak ada di repo).
- `public/storage` sudah di-link via `php artisan storage:link`.

---

## 6. Skills yang Dipasang (skills.sh → OpenCode)

Dipasang di scope project (folder `.agents/skills`, terbaca OpenCode pada sesi baru):

- `obra/superpowers`: `systematic-debugging`, `verification-before-completion`, `writing-plans`, `test-driven-development`
- `microsoft/playwright-cli`: `playwright-cli`, `dev`

Perintah yang digunakan (dari root project):

```bash
npx skills add obra/superpowers -s systematic-debugging -s verification-before-completion -s writing-plans -s test-driven-development -a opencode -y
npx skills add microsoft/playwright-cli -a opencode -y
```

---

## 7. Daftar File yang Berubah / Baru

Diubah:
- `.env.example`
- `routes/web.php`
- `resources/views/admin/laporan/index.blade.php`
- `resources/views/admin/transaksi/index.blade.php`
- `resources/views/user/etiket.blade.php`
- `resources/views/user/riwayat.blade.php`
- `LAPORAN_PERBAIKAN.md` (laporan ini)

Baru:
- `app/Http/Controllers/Sales/LaporanController.php`
- `database/migrations/2026_07_02_000000_add_batal_to_status_pembayaran_on_pemesanans.php`
- `.agents/skills/*` dan `skills-lock.json` (skills)

Semua file di atas sudah di-commit dan di-push ke `origin/main` (commit `2dcfa62`). Yang **tidak** di-commit: `.env` (berisi kredensial lokal) dan `package-lock.json` (hasil `npm install` lokal).

---

## 8. Cara Menjalankan Ulang

1. Pastikan MySQL Laragon menyala (atau `mysqld --defaults-file=C:\laragon\bin\mysql\mysql-8.4.9-winx64\my.ini`).
2. Dari `PenjualanTiketBus`:
   ```bash
   php artisan serve --host=127.0.0.1 --port=8000
   ```
3. Buka `http://127.0.0.1:8000/login`, login admin, buka **Transaksi**, klik **Tolak** pada pesanan pending → status menjadi `Batal` dan kursi kembali tersedia.
4. Untuk laporan Sales: login `sales@busticket.id`, buka `http://127.0.0.1:8000/sales/laporan`.
5. Untuk TC-38 (Transfer/Midtrans) di lokal:
   - Isi `MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, `MIDTRANS_IS_PRODUCTION=false` di `.env` dengan key Sandbox, lalu `php artisan config:clear`.
   - Jalankan tunnel publik ke port 8000 (mis. `ssh -T -R 80:127.0.0.1:8000 serveo.net` atau `cloudflared tunnel --url http://127.0.0.1:8000`), lalu pasang `https://<url-tunnel>/webhook/midtrans` sebagai **Payment Notification URL** di dashboard Midtrans Sandbox.
   - Pesan tiket dengan metode Transfer, klik **Bayar Sekarang**, bayar via VA di simulator Sandbox, dan pastikan status berubah menjadi `lunas`.
