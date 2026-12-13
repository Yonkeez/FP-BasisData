-- ============================================================================
-- Sistem Manajemen Rental PlayStation
-- File: sql/database.sql
-- Acuan: DATABASE_DESIGN.md (10 Tabel PDM)
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

CREATE DATABASE IF NOT EXISTS rental_ps
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE rental_ps;

-- ----------------------------------------------------------------------------
-- 1. Tabel Pengguna (Admin, Pegawai, Pemilik)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Pengguna (
    id_pengguna INT AUTO_INCREMENT PRIMARY KEY,
    nama_pengguna VARCHAR(100) NOT NULL,
    username VARCHAR(50) NOT NULL,
    password VARCHAR(255) NOT NULL,
    role ENUM('Admin', 'Pegawai', 'Pemilik') NOT NULL,
    no_telepon VARCHAR(20) NULL,
    CONSTRAINT uq_pengguna_username UNIQUE (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel Pelanggan (Identitas sederhana berupa nama panggilan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Pelanggan (
    id_pelanggan INT AUTO_INCREMENT PRIMARY KEY,
    nama_panggilan VARCHAR(50) NOT NULL,
    INDEX idx_pelanggan_nama (nama_panggilan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel Jenis_Konsol
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Jenis_Konsol (
    id_jenis INT AUTO_INCREMENT PRIMARY KEY,
    nama_jenis VARCHAR(10) NOT NULL,
    keterangan VARCHAR(255) NULL,
    CONSTRAINT uq_jenis_konsol_nama UNIQUE (nama_jenis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel Tarif (Tarif per jam penuh per jenis konsol & histori berlaku)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Tarif (
    id_tarif INT AUTO_INCREMENT PRIMARY KEY,
    id_jenis INT NOT NULL,
    harga_per_jam DECIMAL(12,2) NOT NULL,
    berlaku_mulai DATE NOT NULL,
    CONSTRAINT chk_tarif_harga CHECK (harga_per_jam > 0),
    CONSTRAINT fk_tarif_jenis FOREIGN KEY (id_jenis)
        REFERENCES Jenis_Konsol(id_jenis)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_tarif_jenis_berlaku (id_jenis, berlaku_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel Unit_PS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Unit_PS (
    id_unit INT AUTO_INCREMENT PRIMARY KEY,
    id_jenis INT NOT NULL,
    kode_unit VARCHAR(20) NOT NULL,
    status_unit ENUM('Tersedia', 'Digunakan', 'Maintenance') NOT NULL DEFAULT 'Tersedia',
    CONSTRAINT uq_unit_kode UNIQUE (kode_unit),
    CONSTRAINT fk_unit_jenis FOREIGN KEY (id_jenis)
        REFERENCES Jenis_Konsol(id_jenis)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_unit_jenis_status (id_jenis, status_unit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel Sesi (Pusat transaksi rental; durasi_awal dalam jam penuh)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Sesi (
    id_sesi INT AUTO_INCREMENT PRIMARY KEY,
    id_unit INT NOT NULL,
    id_tarif INT NOT NULL,
    id_pengguna INT NOT NULL,
    waktu_mulai DATETIME NOT NULL,
    waktu_rencana_selesai DATETIME NOT NULL,
    waktu_selesai DATETIME NULL,
    durasi_awal INT NOT NULL,
    total_biaya DECIMAL(12,2) NOT NULL,
    status_sesi ENUM('Aktif', 'Selesai') NOT NULL DEFAULT 'Aktif',
    CONSTRAINT chk_sesi_durasi_awal CHECK (durasi_awal > 0),
    CONSTRAINT chk_sesi_total_biaya CHECK (total_biaya >= 0),
    CONSTRAINT chk_sesi_waktu_rencana CHECK (waktu_rencana_selesai > waktu_mulai),
    CONSTRAINT fk_sesi_unit FOREIGN KEY (id_unit)
        REFERENCES Unit_PS(id_unit)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_sesi_tarif FOREIGN KEY (id_tarif)
        REFERENCES Tarif(id_tarif)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_sesi_pengguna FOREIGN KEY (id_pengguna)
        REFERENCES Pengguna(id_pengguna)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_sesi_unit_status (id_unit, status_sesi),
    INDEX idx_sesi_waktu_mulai (waktu_mulai)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Tabel Sesi_Pelanggan (Relasi M:N Pelanggan-Sesi, tepat 4 kolom)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Sesi_Pelanggan (
    id_sesi_pelanggan INT AUTO_INCREMENT PRIMARY KEY,
    id_sesi INT NOT NULL,
    id_pelanggan INT NOT NULL,
    id_pengguna INT NOT NULL,
    CONSTRAINT uq_sesi_pelanggan UNIQUE (id_sesi, id_pelanggan),
    CONSTRAINT fk_sp_sesi FOREIGN KEY (id_sesi)
        REFERENCES Sesi(id_sesi)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_sp_pelanggan FOREIGN KEY (id_pelanggan)
        REFERENCES Pelanggan(id_pelanggan)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_sp_pengguna FOREIGN KEY (id_pengguna)
        REFERENCES Pengguna(id_pengguna)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Tabel Pembayaran (Terhubung ke Sesi, tidak terhubung langsung ke Perpanjangan)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Pembayaran (
    id_pembayaran INT AUTO_INCREMENT PRIMARY KEY,
    id_sesi INT NOT NULL,
    id_pengguna INT NOT NULL,
    tanggal_pembayaran DATETIME NOT NULL,
    jenis_pembayaran ENUM('Awal', 'Perpanjangan') NOT NULL,
    jumlah_bayar DECIMAL(12,2) NOT NULL,
    metode_pembayaran VARCHAR(30) NOT NULL,
    CONSTRAINT chk_pembayaran_jumlah CHECK (jumlah_bayar >= 0),
    CONSTRAINT fk_pembayaran_sesi FOREIGN KEY (id_sesi)
        REFERENCES Sesi(id_sesi)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_pembayaran_pengguna FOREIGN KEY (id_pengguna)
        REFERENCES Pengguna(id_pengguna)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_pembayaran_tanggal (tanggal_pembayaran),
    INDEX idx_pembayaran_sesi_jenis (id_sesi, jenis_pembayaran)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Tabel Perpanjangan (durasi_tambahan dalam jam penuh; tanpa FK ke Pembayaran)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Perpanjangan (
    id_perpanjangan INT AUTO_INCREMENT PRIMARY KEY,
    id_sesi INT NOT NULL,
    durasi_tambahan INT NOT NULL,
    biaya_tambahan DECIMAL(12,2) NOT NULL,
    waktu_perpanjangan DATETIME NOT NULL,
    CONSTRAINT chk_perpanjangan_durasi CHECK (durasi_tambahan > 0),
    CONSTRAINT chk_perpanjangan_biaya CHECK (biaya_tambahan >= 0),
    CONSTRAINT fk_perpanjangan_sesi FOREIGN KEY (id_sesi)
        REFERENCES Sesi(id_sesi)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_perpanjangan_sesi_waktu (id_sesi, waktu_perpanjangan)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Tabel Antrian (FIFO per Jenis_Konsol; id_unit & id_sesi nullable)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS Antrian (
    id_antrian INT AUTO_INCREMENT PRIMARY KEY,
    id_jenis INT NOT NULL,
    nama_panggilan VARCHAR(50) NOT NULL,
    waktu_masuk DATETIME NOT NULL,
    status_antrian ENUM('Menunggu', 'Ditawarkan', 'Diterima', 'Dilewati', 'Dibatalkan', 'Selesai') NOT NULL DEFAULT 'Menunggu',
    id_unit INT NULL,
    id_sesi INT NULL,
    CONSTRAINT uq_antrian_sesi UNIQUE (id_sesi),
    CONSTRAINT fk_antrian_jenis FOREIGN KEY (id_jenis)
        REFERENCES Jenis_Konsol(id_jenis)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_antrian_unit FOREIGN KEY (id_unit)
        REFERENCES Unit_PS(id_unit)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT fk_antrian_sesi FOREIGN KEY (id_sesi)
        REFERENCES Sesi(id_sesi)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_antrian_fifo (id_jenis, status_antrian, waktu_masuk)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;