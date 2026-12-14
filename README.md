# Owen Rental — Sistem Manajemen Rental PlayStation

Aplikasi web lokal untuk operasional tempat rental PlayStation (tatap muka) yang dibangun menggunakan **PHP Native**, **PDO**, **MySQL/MariaDB**, **Bootstrap 5**, dan **Laragon**.

---

## Teknologi yang Digunakan

- **Backend:** PHP Native 8.3+ (tanpa framework) dengan koneksi **PDO** (`prepared statements`, `ATTR_EMULATE_PREPARES = false`)
- **Database:** MySQL 8.4+ / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`)
- **Frontend:** HTML, CSS, JavaScript, Bootstrap 5.3 & Bootstrap Icons (CDN)
- **Server Lokal:** Laragon (`http://localhost/rental-ps`)
- **Version Control:** Git

---

## Persyaratan Lingkungan

- Laragon terpasang (Apache/Nginx + MySQL aktif)
- PHP 8.x dengan ekstensi `pdo_mysql` aktif
- MySQL 8.x / MariaDB dengan dukungan transaksi `InnoDB` dan constraint `CHECK`

---

## Struktur Folder Aplikasi

```text
rental-ps/
├── .gitignore
├── README.md
├── index.php                    # Redirect ke login atau dashboard
├── login.php                    # Autentikasi (password_verify + session_regenerate_id)
├── logout.php                   # Logout aman (POST + CSRF)
├── dashboard.php                # Ringkasan unit, sesi aktif, antrean FIFO, & pendapatan nyata
├── config/
│   ├── app.php                  # Timezone Asia/Jakarta & konstanta aplikasi
│   ├── database.example.php     # Template konfigurasi DB (di-commit tanpa password)
│   └── database.local.php       # Konfigurasi DB lokal (diabaikan .gitignore)
├── includes/
│   ├── init.php                 # Bootstrap dependensi inti
│   ├── db.php                   # Koneksi PDO tunggal + penanganan error ramah
│   ├── auth.php                 # Session cookie aman, require_login(), require_role()
│   ├── csrf.php                 # Generator & validator CSRF token
│   ├── helpers.php              # e() htmlspecialchars, flash, format rupiah & tanggal
│   ├── header.php               # Navbar & pembuka layout Bootstrap 5
│   ├── sidebar.php              # Navigasi menu sesuai role pengguna
│   └── footer.php               # Penutup layout & script JS
├── assets/
│   ├── css/style.css            # Styling tambahan & aturan cetak (@media print)
│   └── js/app.js                # Auto-dismiss alert & konfirmasi hapus
├── sql/
│   ├── database.sql             # DDL 10 tabel PDM (10 PK, 10 FK, 4 UNIQUE, 7 CHECK, index)
│   ├── seed.sql                 # Data demo terpisah untuk pengujian lokal
│   └── queries_tahap_c.sql      # Kumpulan query JOIN, GROUP BY, & Subquery (Tahap C)
└── modules/
    ├── pengguna/                # CRUD Pengguna (Admin)
    ├── pelanggan/               # CRUD Pelanggan (Admin & Pegawai)
    ├── jenis_konsol/            # CRUD Jenis Konsol (Admin)
    ├── tarif/                   # CRUD Tarif (Admin kelola, Pegawai lihat)
    ├── unit_ps/                 # CRUD Unit PS (Admin kelola, Pegawai lihat)
    ├── sesi/                    # Daftar sesi, mulai rental, detail, perpanjangan, selesai
    ├── antrian/                 # Antrean FIFO per unit PS
    └── laporan/                 # Laporan pendapatan, sesi, pembayaran, unit, & antrean
```

---

## Rancangan Database (10 Tabel PDM — Bebas Loop Redundan) & Aturan Bisnis

1. `Pengguna` — akun `Admin`, `Pegawai`, dan `Pemilik` dalam satu tabel (`role`, `username` `UNIQUE`, `password` bcrypt, `no_telepon` nullable).
2. `Pelanggan` — identitas sederhana berupa `id_pelanggan` dan `nama_panggilan` (`NOT NULL`), tanpa akun login.
3. `Jenis_Konsol` — kategori konsol (`PS3`, `PS4`, `PS5`, `nama_jenis` `UNIQUE`).
4. `Tarif` — harga sewa per jam penuh (`harga_per_jam > 0`) dan `berlaku_mulai` per `Jenis_Konsol`.
5. `Unit_PS` — unit fisik (`kode_unit` `UNIQUE`, `status_unit`: `Tersedia`, `Digunakan`, `Maintenance`).
6. `Sesi` — pusat transaksi rental (`durasi_awal` dalam jam penuh, `total_biaya` mencakup perpanjangan, `status_sesi`: `Aktif`/`Selesai`; pencatat sesi dilacak lewat `Pembayaran`).
7. `Sesi_Pelanggan` — tabel asosiasi M:N murni `Pelanggan`–`Sesi` dengan tepat 3 kolom (`id_sesi_pelanggan`, `id_sesi`, `id_pelanggan`) dan `UNIQUE (id_sesi, id_pelanggan)`.
8. `Pembayaran` — pembayaran `Awal` dan `Perpanjangan` yang terhubung ke `Sesi` dan `Pengguna`.
9. `Perpanjangan` — catatan penambahan durasi jam penuh & biaya tambahan yang terhubung langsung ke `Sesi` (tanpa FK langsung ke `Pembayaran`).
10. `Antrian` — antrean FIFO per `Unit_PS` berdasarkan `waktu_masuk` (`id_unit` `NOT NULL`, tanpa FK langsung ke `Jenis_Konsol` maupun `Sesi`).

Aturan utama yang diterapkan sistem:
- Satu unit PS hanya dapat dipakai oleh satu sesi `Aktif` pada waktu bersamaan (dikunci dalam transaksi SQL `FOR UPDATE`).
- Setiap sesi wajib memiliki minimal satu pelanggan tercatat (rental anonim ditolak).
- Pembayaran awal dicatat bersamaan dengan dimulainya sesi; perpanjangan hanya berlaku pada sesi `Aktif` menggunakan tarif sesi yang melekat.
- Tidak ada fitur/tabel pengalihan/transfer sisa durasi (kebijakan operasional di luar sistem).

---

## Cara Menjalankan Secara Lokal di Laragon

1. Letakkan folder proyek di `D:\laragon\www\rental-ps` (atau di dalam `DocumentRoot` Laragon Anda).
2. Buka **Laragon** dan klik **Start All** (pastikan Apache/Nginx dan MySQL berjalan).
3. Import schema database menggunakan phpMyAdmin / HeidiSQL / terminal MySQL:
   - Jalankan [sql/database.sql](sql/database.sql) untuk membuat database `rental_ps` beserta 10 tabelnya.
   - *(Opsional untuk data demo/uji)* Jalankan [sql/seed.sql](sql/seed.sql) untuk mengisi data contoh dan 4 akun demo lokal.
4. Salin template konfigurasi database:
   - Salin `config/database.example.php` menjadi `config/database.local.php`.
   - Sesuaikan `host`, `port`, `dbname` (`rental_ps`), `username` (`root`), dan `password` lokal Anda (`config/database.local.php` diabaikan oleh `.gitignore`).
5. Buka browser dan akses:
   - `http://localhost/rental-ps`

---

## Akun Demo Lokal (`sql/seed.sql`)

Seluruh password akun demo di bawah ini disimpan dalam database menggunakan `password_hash(..., PASSWORD_DEFAULT)`:

| Username | Password | Role | Hak Akses Utama |
|---|---|---|---|
| `admin` | `admin123` | `Admin` | Akses penuh: Dashboard, seluruh Data Master, Transaksi Sesi & Antrean, Laporan |
| `pegawai` | `pegawai123` | `Pegawai` | Dashboard, CRUD Pelanggan, lihat Tarif & Unit PS, Transaksi Sesi & Antrean, Laporan |
| `pegawai2` | `pegawai123` | `Pegawai` | Sama seperti `pegawai` |
| `pemilik` | `pemilik123` | `Pemilik` | Read-only: Dashboard & Laporan |

---

## Ringkasan Pengujian yang Sudah Dijalankan

Pengujian berikut telah dijalankan dan lulus secara otomatis terhadap `http://localhost/rental-ps` dan MySQL `rental_ps` (`MySQL 8.4.3`, `PHP 8.3.36`):

- **PHP Syntax Lint (`php -l`):** Seluruh file `.php` aplikasi lulus tanpa syntax error.
- **Autentikasi & Otorisasi Role:** Login valid/invalid, proteksi halaman tanpa login (`302`), regenerasi session ID, logout (`POST` + CSRF), serta pembatasan akses backend `403` untuk `Pemilik` dan `Pegawai` pada menu terlarang.
- **CRUD Data Master & Proteksi FK:** Create, Read, Update, Delete pada `Pengguna`, `Pelanggan`, `Jenis_Konsol`, `Tarif`, `Unit_PS`, penolakan duplikasi (`UNIQUE`), penolakan hapus akun sendiri, penguncian status unit dengan sesi aktif, dan penolakan hapus data yang masih direferensikan Foreign Key.
- **Transaksi Sesi Rental:** Rental 1 pelanggan maupun banyak pelanggan (`Sesi_Pelanggan`), penolakan rental 0 pelanggan, penolakan sewa unit yang sedang `Digunakan`, penyimpanan atomik `Pembayaran` `Awal`, perpanjangan durasi (`Perpanjangan` + `Pembayaran` `Perpanjangan`), serta penyelesaian sesi dengan pembaruan status unit (`Tersedia` / `Maintenance`).
- **Antrean FIFO:** Penambahan antrean per `Unit_PS` (`id_unit` `NOT NULL`), penegakan urutan FIFO per unit, penolakan melompati antrean, transisi `Menunggu` → `Ditawarkan` → `Diterima` → `Selesai` saat memulai sesi, serta `Dilewati` / `Dibatalkan`.
- **Laporan & Filter:** Akurasi KPI, rekap harian, per jenis konsol, penggunaan unit, sesi di atas rata-rata, filter rentang tanggal, status sesi, jenis pembayaran, dan pencarian.
- **Constraint Database & Rollback (Tahap E):** Penolakan langsung oleh MySQL (`1062` UNIQUE, `3819` CHECK, `1452` FK) serta uji pembatalan transaksi `ROLLBACK` menjaga data tidak tersimpan sebagian.
- **Yang perlu dicek manual:** Verifikasi tampilan responsif dan hasil cetak (`Cetak Laporan`) langsung di browser pilihan Anda.
