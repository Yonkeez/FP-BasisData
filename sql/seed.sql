-- ============================================================================
-- Sistem Manajemen Rental PlayStation
-- File: sql/seed.sql (Data Demo Terpisah untuk Pengembangan & Pengujian)
-- Jalankan setelah sql/database.sql diimport pada database kosong.
--
-- Akun Demo Lokal (Password di-hash dengan PHP 8.3 password_hash PASSWORD_DEFAULT):
--   1. username: admin    | password: admin123   | role: Admin
--   2. username: pegawai  | password: pegawai123 | role: Pegawai
--   3. username: pegawai2 | password: pegawai123 | role: Pegawai
--   4. username: pemilik  | password: pemilik123 | role: Pemilik
-- ============================================================================

USE rental_ps;

-- 1. Pengguna
INSERT INTO Pengguna (id_pengguna, nama_pengguna, username, password, role, no_telepon) VALUES
(1, 'Administrator Rental', 'admin', '$2y$10$BgKNnTjNwv4t2lnSgUQiteIZG18MRwj1Sij/lDidIIeLUpLddj6g2', 'Admin', '081234567890'),
(2, 'Budi Santoso', 'pegawai', '$2y$10$rnRuc4y75id8u6n.JK9pLOcItuDMAzWpJ.esh/k13Oa7OGh/SacVO', 'Pegawai', '081298765432'),
(3, 'Siti Aminah', 'pegawai2', '$2y$10$zIGfE5zWTsRe9l6VWMDgLeUqJhcwBi81/JctxXzpSTKPqdQWXf/0K', 'Pegawai', '081355556666'),
(4, 'Hendra Wijaya', 'pemilik', '$2y$10$RgRKr7FE0tzJ41KmI.Gvy.KouOHnhHJbahEV5gmThCH0mal4N5qTa', 'Pemilik', NULL);

-- 2. Jenis_Konsol
INSERT INTO Jenis_Konsol (id_jenis, nama_jenis, keterangan) VALUES
(1, 'PS3', 'Kategori standar'),
(2, 'PS4', 'Kategori menengah'),
(3, 'PS5', 'Kategori generasi baru');

-- 3. Tarif (mencakup riwayat perubahan tarif PS4 untuk uji id_tarif historis)
INSERT INTO Tarif (id_tarif, id_jenis, harga_per_jam, berlaku_mulai) VALUES
(1, 1, 5000.00, '2026-01-01'),
(2, 2, 8000.00, '2026-01-01'),
(3, 2, 10000.00, '2026-06-01'),
(4, 3, 15000.00, '2026-01-01');

-- 4. Unit_PS (kombinasi Tersedia, Digunakan, dan Maintenance)
INSERT INTO Unit_PS (id_unit, id_jenis, kode_unit, status_unit) VALUES
(1, 1, 'PS3-01', 'Tersedia'),
(2, 1, 'PS3-02', 'Digunakan'),
(3, 2, 'PS4-01', 'Tersedia'),
(4, 2, 'PS4-02', 'Digunakan'),
(5, 2, 'PS4-03', 'Maintenance'),
(6, 3, 'PS5-01', 'Tersedia'),
(7, 3, 'PS5-02', 'Tersedia');

-- 5. Pelanggan (UjiHapus belum terkait sesi apa pun, aman untuk uji DELETE)
INSERT INTO Pelanggan (id_pelanggan, nama_panggilan) VALUES
(1, 'Andi'),
(2, 'Raka'),
(3, 'Dina'),
(4, 'Fajar'),
(5, 'Bagas'),
(6, 'Nadia'),
(7, 'Tono'),
(8, 'UjiHapus');

-- 6. Sesi (3 Selesai, 2 Aktif; total_biaya = biaya awal + perpanjangan)
INSERT INTO Sesi (id_sesi, id_unit, id_tarif, id_pengguna, waktu_mulai, waktu_rencana_selesai, waktu_selesai, durasi_awal, total_biaya, status_sesi) VALUES
(1, 1, 1, 2, '2026-12-10 10:00:00', '2026-12-10 12:00:00', '2026-12-10 12:00:00', 2, 10000.00, 'Selesai'),
(2, 3, 3, 2, '2026-12-11 14:00:00', '2026-12-11 17:00:00', '2026-12-11 17:00:00', 2, 30000.00, 'Selesai'),
(3, 6, 4, 3, '2026-12-12 16:00:00', '2026-12-12 19:00:00', '2026-12-12 18:55:00', 1, 45000.00, 'Selesai'),
(4, 2, 1, 2, '2026-12-13 11:00:00', '2026-12-13 14:00:00', NULL, 3, 15000.00, 'Aktif'),
(5, 4, 3, 3, '2026-12-13 12:00:00', '2026-12-13 15:00:00', NULL, 2, 30000.00, 'Aktif');

-- 7. Sesi_Pelanggan (Sesi 2 dan 4 melibatkan 2 pelanggan sekaligus)
INSERT INTO Sesi_Pelanggan (id_sesi_pelanggan, id_sesi, id_pelanggan, id_pengguna) VALUES
(1, 1, 1, 2),
(2, 2, 2, 2),
(3, 2, 3, 2),
(4, 3, 4, 3),
(5, 4, 5, 2),
(6, 4, 6, 2),
(7, 5, 7, 3);

-- 8. Pembayaran (jumlah per sesi konsisten dengan Sesi.total_biaya)
INSERT INTO Pembayaran (id_pembayaran, id_sesi, id_pengguna, tanggal_pembayaran, jenis_pembayaran, jumlah_bayar, metode_pembayaran) VALUES
(1, 1, 2, '2026-12-10 10:00:00', 'Awal', 10000.00, 'Tunai'),
(2, 2, 2, '2026-12-11 14:00:00', 'Awal', 20000.00, 'QRIS'),
(3, 2, 2, '2026-12-11 15:50:00', 'Perpanjangan', 10000.00, 'Tunai'),
(4, 3, 3, '2026-12-12 16:00:00', 'Awal', 15000.00, 'Transfer'),
(5, 3, 3, '2026-12-12 16:55:00', 'Perpanjangan', 30000.00, 'QRIS'),
(6, 4, 2, '2026-12-13 11:00:00', 'Awal', 15000.00, 'Tunai'),
(7, 5, 3, '2026-12-13 12:00:00', 'Awal', 20000.00, 'Tunai'),
(8, 5, 3, '2026-12-13 13:45:00', 'Perpanjangan', 10000.00, 'QRIS');

-- 9. Perpanjangan (menggunakan harga_per_jam dari Sesi.id_tarif)
INSERT INTO Perpanjangan (id_perpanjangan, id_sesi, durasi_tambahan, biaya_tambahan, waktu_perpanjangan) VALUES
(1, 2, 1, 10000.00, '2026-12-11 15:50:00'),
(2, 3, 2, 30000.00, '2026-12-12 16:55:00'),
(3, 5, 1, 10000.00, '2026-12-13 13:45:00');

-- 10. Antrian (Selesai terhubung ke unit & sesi; Menunggu & Dibatalkan masih NULL)
INSERT INTO Antrian (id_antrian, id_jenis, nama_panggilan, waktu_masuk, status_antrian, id_unit, id_sesi) VALUES
(1, 3, 'Fajar', '2026-12-12 15:30:00', 'Selesai', 6, 3),
(2, 2, 'Gilang', '2026-12-13 13:05:00', 'Menunggu', NULL, NULL),
(3, 2, 'Hendra', '2026-12-13 13:20:00', 'Menunggu', NULL, NULL),
(4, 3, 'Iqbal', '2026-12-13 12:40:00', 'Dibatalkan', NULL, NULL);