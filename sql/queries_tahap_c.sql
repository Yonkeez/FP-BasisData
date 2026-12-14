-- ============================================================================
-- Sistem Manajemen Rental PlayStation
-- File: sql/queries_tahap_c.sql
-- Tujuan: Kumpulan query pengambilan informasi Tahap C
--         (4 JOIN, 4 GROUP BY/Agregasi, 4 Subquery — memadai untuk 2 anggota)
-- ============================================================================

USE rental_ps;

-- ============================================================================
-- BAGIAN A: QUERY JOIN (Minimal 2 per anggota)
-- ============================================================================

-- [Anggota 1 - JOIN 1]
-- Tujuan: Menampilkan riwayat seluruh sesi rental lengkap dengan kode unit,
--         jenis konsol, daftar nama panggilan pelanggan yang terlibat,
--         pegawai pencatat (diperoleh dari pembayaran Awal), serta total biaya dan status sesi.
SELECT
    s.id_sesi,
    u.kode_unit,
    jk.nama_jenis,
    GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan,
    COALESCE(pg.nama_pengguna, '-') AS pegawai_pencatat,
    s.waktu_mulai,
    s.waktu_rencana_selesai,
    s.waktu_selesai,
    s.durasi_awal,
    s.total_biaya,
    s.status_sesi
FROM Sesi s
JOIN Unit_PS u ON s.id_unit = u.id_unit
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
LEFT JOIN Pembayaran pb ON pb.id_sesi = s.id_sesi AND pb.jenis_pembayaran = 'Awal'
LEFT JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna
JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan
GROUP BY
    s.id_sesi, u.kode_unit, jk.nama_jenis, pg.nama_pengguna,
    s.waktu_mulai, s.waktu_rencana_selesai, s.waktu_selesai,
    s.durasi_awal, s.total_biaya, s.status_sesi
ORDER BY s.waktu_mulai DESC;

-- [Anggota 1 - JOIN 2]
-- Tujuan: Menampilkan riwayat transaksi pembayaran beserta informasi sesi,
--         unit PS, jenis konsol, dan pegawai yang menerima pembayaran.
SELECT
    pb.id_pembayaran,
    pb.tanggal_pembayaran,
    pb.jenis_pembayaran,
    pb.jumlah_bayar,
    pb.metode_pembayaran,
    s.id_sesi,
    u.kode_unit,
    jk.nama_jenis,
    pg.nama_pengguna AS pegawai_pencatat
FROM Pembayaran pb
JOIN Sesi s ON pb.id_sesi = s.id_sesi
JOIN Unit_PS u ON s.id_unit = u.id_unit
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna
ORDER BY pb.tanggal_pembayaran DESC;

-- [Anggota 2 - JOIN 3]
-- Tujuan: Menampilkan riwayat perpanjangan durasi bermain beserta tarif per jam
--         yang berlaku pada sesi, kode unit, dan jenis konsol.
SELECT
    pr.id_perpanjangan,
    pr.waktu_perpanjangan,
    s.id_sesi,
    u.kode_unit,
    jk.nama_jenis,
    t.harga_per_jam,
    pr.durasi_tambahan,
    pr.biaya_tambahan
FROM Perpanjangan pr
JOIN Sesi s ON pr.id_sesi = s.id_sesi
JOIN Unit_PS u ON s.id_unit = u.id_unit
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
JOIN Tarif t ON s.id_tarif = t.id_tarif
ORDER BY pr.waktu_perpanjangan DESC;

-- [Anggota 2 - JOIN 4]
-- Tujuan: Menampilkan daftar antrean pelanggan berdasarkan urutan FIFO
--         (waktu_masuk) untuk masing-masing unit PS beserta jenis konsolnya.
SELECT
    a.id_antrian,
    u.kode_unit AS unit_antrean,
    jk.nama_jenis,
    a.nama_panggilan,
    a.waktu_masuk,
    a.status_antrian
FROM Antrian a
JOIN Unit_PS u ON a.id_unit = u.id_unit
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
ORDER BY u.kode_unit ASC, a.waktu_masuk ASC;

-- ============================================================================
-- BAGIAN B: QUERY AGREGASI / GROUP BY (Minimal 2 per anggota)
-- ============================================================================

-- [Anggota 1 - GROUP BY 1]
-- Tujuan: Menghitung total pendapatan dan jumlah transaksi berdasarkan jenis
--         pembayaran (Awal vs Perpanjangan).
SELECT
    pb.jenis_pembayaran,
    COUNT(pb.id_pembayaran) AS jumlah_transaksi,
    SUM(pb.jumlah_bayar) AS total_pendapatan,
    AVG(pb.jumlah_bayar) AS rata_rata_transaksi
FROM Pembayaran pb
GROUP BY pb.jenis_pembayaran
ORDER BY total_pendapatan DESC;

-- [Anggota 1 - GROUP BY 2]
-- Tujuan: Menghitung jumlah sesi rental dan total nilai pendapatan sesi untuk
--         setiap jenis konsol (PS3, PS4, PS5).
SELECT
    jk.nama_jenis,
    COUNT(s.id_sesi) AS jumlah_sesi,
    COALESCE(SUM(s.total_biaya), 0) AS total_pendapatan_sesi
FROM Jenis_Konsol jk
LEFT JOIN Unit_PS u ON jk.id_jenis = u.id_jenis
LEFT JOIN Sesi s ON u.id_unit = s.id_unit
GROUP BY jk.id_jenis, jk.nama_jenis
ORDER BY total_pendapatan_sesi DESC;

-- [Anggota 2 - GROUP BY 3]
-- Tujuan: Rekapitulasi pendapatan harian berdasarkan tanggal pembayaran untuk
--         pemantauan kas oleh pemilik.
SELECT
    DATE(pb.tanggal_pembayaran) AS tanggal,
    COUNT(pb.id_pembayaran) AS jumlah_pembayaran,
    SUM(pb.jumlah_bayar) AS pendapatan_harian
FROM Pembayaran pb
GROUP BY DATE(pb.tanggal_pembayaran)
ORDER BY tanggal DESC;

-- [Anggota 2 - GROUP BY 4]
-- Tujuan: Memantau distribusi status unit (Tersedia, Digunakan, Maintenance)
--         per jenis konsol.
SELECT
    jk.nama_jenis,
    u.status_unit,
    COUNT(u.id_unit) AS jumlah_unit
FROM Unit_PS u
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
GROUP BY jk.id_jenis, jk.nama_jenis, u.status_unit
ORDER BY jk.nama_jenis ASC, u.status_unit ASC;

-- ============================================================================
-- BAGIAN C: QUERY SUBQUERY (Minimal 2 per anggota)
-- ============================================================================

-- [Anggota 1 - SUBQUERY 1]
-- Tujuan: Menemukan sesi rental dengan total biaya di atas rata-rata biaya
--         seluruh sesi yang tercatat.
SELECT
    s.id_sesi,
    u.kode_unit,
    s.waktu_mulai,
    s.durasi_awal,
    s.total_biaya,
    s.status_sesi
FROM Sesi s
JOIN Unit_PS u ON s.id_unit = u.id_unit
WHERE s.total_biaya > (
    SELECT AVG(total_biaya)
    FROM Sesi
)
ORDER BY s.total_biaya DESC;

-- [Anggota 1 - SUBQUERY 2]
-- Tujuan: Menampilkan unit PS yang pernah dipakai dalam transaksi sesi rental
--         (berguna untuk audit penggunaan unit fisik).
SELECT
    u.id_unit,
    u.kode_unit,
    jk.nama_jenis,
    u.status_unit
FROM Unit_PS u
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
WHERE u.id_unit IN (
    SELECT DISTINCT id_unit
    FROM Sesi
)
ORDER BY u.kode_unit ASC;

-- [Anggota 2 - SUBQUERY 3]
-- Tujuan: Mengambil tarif aktif terbaru untuk setiap jenis konsol berdasarkan
--         tanggal berlaku_mulai paling mutakhir (<= hari ini).
SELECT
    jk.id_jenis,
    jk.nama_jenis,
    t.id_tarif,
    t.harga_per_jam,
    t.berlaku_mulai
FROM Tarif t
JOIN Jenis_Konsol jk ON t.id_jenis = jk.id_jenis
WHERE t.berlaku_mulai = (
    SELECT MAX(t2.berlaku_mulai)
    FROM Tarif t2
    WHERE t2.id_jenis = t.id_jenis
      AND t2.berlaku_mulai <= CURDATE()
)
ORDER BY jk.nama_jenis ASC;

-- [Anggota 2 - SUBQUERY 4]
-- Tujuan: Menampilkan unit PS berstatus Tersedia yang dipastikan tidak sedang
--         memiliki sesi Aktif (validasi ganda ketersediaan unit sebelum sewa).
SELECT
    u.id_unit,
    u.kode_unit,
    jk.nama_jenis,
    u.status_unit
FROM Unit_PS u
JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
WHERE u.status_unit = 'Tersedia'
  AND NOT EXISTS (
      SELECT 1
      FROM Sesi s
      WHERE s.id_unit = u.id_unit
        AND s.status_sesi = 'Aktif'
  )
ORDER BY jk.nama_jenis ASC, u.kode_unit ASC;