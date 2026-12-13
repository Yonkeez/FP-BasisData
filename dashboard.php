<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = get_db();

$unitCounts = [
    'Tersedia'    => 0,
    'Digunakan'   => 0,
    'Maintenance' => 0,
];
$totalUnits = 0;

$stmtUnits = $pdo->query(
    'SELECT status_unit, COUNT(*) AS jumlah
     FROM Unit_PS
     GROUP BY status_unit'
);
foreach ($stmtUnits->fetchAll() as $row) {
    $status = $row['status_unit'];
    if (array_key_exists($status, $unitCounts)) {
        $unitCounts[$status] = (int) $row['jumlah'];
    }
    $totalUnits += (int) $row['jumlah'];
}

$activeSessionsCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM Sesi WHERE status_sesi = 'Aktif'"
)->fetchColumn();

$waitingQueueCount = (int) $pdo->query(
    "SELECT COUNT(*) FROM Antrian WHERE status_antrian IN ('Menunggu', 'Ditawarkan', 'Diterima')"
)->fetchColumn();

$stmtRevenue = $pdo->query(
    'SELECT
        COALESCE(SUM(jumlah_bayar), 0) AS total_semua,
        COALESCE(SUM(CASE WHEN DATE(tanggal_pembayaran) = CURDATE() THEN jumlah_bayar ELSE 0 END), 0) AS total_hari_ini
     FROM Pembayaran'
);
$revenueSummary = $stmtRevenue->fetch() ?: ['total_semua' => 0, 'total_hari_ini' => 0];

$stmtActiveSessions = $pdo->query(
    "SELECT
        s.id_sesi,
        u.kode_unit,
        jk.nama_jenis,
        GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan,
        pg.nama_pengguna AS pegawai_pencatat,
        s.waktu_mulai,
        s.waktu_rencana_selesai,
        s.total_biaya
     FROM Sesi s
     JOIN Unit_PS u ON s.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     JOIN Pengguna pg ON s.id_pengguna = pg.id_pengguna
     JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
     JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan
     WHERE s.status_sesi = 'Aktif'
     GROUP BY
        s.id_sesi, u.kode_unit, jk.nama_jenis, pg.nama_pengguna,
        s.waktu_mulai, s.waktu_rencana_selesai, s.total_biaya
     ORDER BY s.waktu_mulai DESC"
);
$activeSessions = $stmtActiveSessions->fetchAll();

$stmtQueues = $pdo->query(
    "SELECT
        a.id_antrian,
        jk.nama_jenis,
        a.nama_panggilan,
        a.waktu_masuk,
        a.status_antrian,
        u.kode_unit
     FROM Antrian a
     JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
     LEFT JOIN Unit_PS u ON a.id_unit = u.id_unit
     WHERE a.status_antrian IN ('Menunggu', 'Ditawarkan', 'Diterima')
     ORDER BY jk.nama_jenis ASC, a.waktu_masuk ASC"
);
$activeQueues = $stmtQueues->fetchAll();

$pageTitle = 'Dashboard';
$activeMenu = 'dashboard';
require __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Dashboard Operasional</h1>
        <p class="text-secondary small mb-0">Ringkasan status unit, sesi aktif, antrean, dan pendapatan langsung dari database.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <?php if (has_role(['Admin', 'Pegawai'])): ?>
            <a href="<?= e(url('modules/sesi/create.php')) ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Mulai Rental
            </a>
        <?php endif; ?>
        <span class="badge text-bg-light border text-secondary">
            <i class="bi bi-clock me-1"></i><?= e(date('d/m/Y H:i')) ?> WIB
        </span>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Unit Tersedia</span>
                    <span class="badge text-bg-success">Tersedia</span>
                </div>
                <div class="stat-value text-success"><?= e($unitCounts['Tersedia']) ?> <span class="fs-6 fw-normal text-secondary">/ <?= e($totalUnits) ?></span></div>
                <div class="small text-secondary mt-2">
                    Digunakan: <strong><?= e($unitCounts['Digunakan']) ?></strong> &bull;
                    Maintenance: <strong><?= e($unitCounts['Maintenance']) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Sesi Aktif</span>
                    <span class="badge text-bg-primary">Berjalan</span>
                </div>
                <div class="stat-value text-primary"><?= e($activeSessionsCount) ?></div>
                <div class="small text-secondary mt-2">Unit berstatus Digunakan: <strong><?= e($unitCounts['Digunakan']) ?></strong></div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Antrean Aktif</span>
                    <span class="badge text-bg-warning">FIFO</span>
                </div>
                <div class="stat-value text-warning-emphasis"><?= e($waitingQueueCount) ?></div>
                <div class="small text-secondary mt-2">Menunggu / Ditawarkan / Diterima</div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card border-0 shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Total Pendapatan</span>
                    <span class="badge text-bg-info">Pembayaran</span>
                </div>
                <div class="stat-value text-dark"><?= e(format_rupiah($revenueSummary['total_semua'])) ?></div>
                <div class="small text-secondary mt-2">Hari ini: <strong><?= e(format_rupiah($revenueSummary['total_hari_ini'])) ?></strong></div>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-play-circle me-2 text-primary"></i>Sesi Rental Aktif</h2>
                <span class="badge text-bg-primary"><?= e(count($activeSessions)) ?> sesi</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Unit</th>
                            <th>Pelanggan</th>
                            <th>Mulai</th>
                            <th>Rencana Selesai</th>
                            <th class="text-end">Total Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($activeSessions)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-secondary py-4">Tidak ada sesi rental yang sedang aktif.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activeSessions as $sesi): ?>
                            <tr>
                                <td>
                                    <?php if (has_role(['Admin', 'Pegawai'])): ?>
                                        <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi'])) ?>" class="fw-semibold text-decoration-none">
                                            <?= e($sesi['kode_unit']) ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="fw-semibold"><?= e($sesi['kode_unit']) ?></span>
                                    <?php endif; ?>
                                    <div class="small text-secondary"><?= e($sesi['nama_jenis']) ?></div>
                                </td>
                                <td>
                                    <div><?= e($sesi['daftar_pelanggan']) ?></div>
                                    <div class="small text-secondary">Oleh: <?= e($sesi['pegawai_pencatat']) ?></div>
                                </td>
                                <td class="small"><?= e(format_datetime($sesi['waktu_mulai'])) ?></td>
                                <td class="small"><?= e(format_datetime($sesi['waktu_rencana_selesai'])) ?></td>
                                <td class="text-end fw-semibold"><?= e(format_rupiah($sesi['total_biaya'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-list-ol me-2 text-warning"></i>Antrean Berjalan (FIFO)</h2>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge text-bg-warning"><?= e(count($activeQueues)) ?> antrean</span>
                    <?php if (has_role(['Admin', 'Pegawai'])): ?>
                        <a href="<?= e(url('modules/antrian/index.php')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Kelola Antrean</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Konsol</th>
                            <th>Pelanggan</th>
                            <th>Waktu Masuk</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($activeQueues)): ?>
                        <tr>
                            <td colspan="4" class="text-center text-secondary py-4">Tidak ada antrean yang sedang menunggu.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($activeQueues as $q): ?>
                            <tr>
                                <td><span class="badge text-bg-secondary"><?= e($q['nama_jenis']) ?></span></td>
                                <td>
                                    <div class="fw-semibold"><?= e($q['nama_panggilan']) ?></div>
                                    <?php if (!empty($q['kode_unit'])): ?>
                                        <div class="small text-secondary">Unit: <?= e($q['kode_unit']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small"><?= e(format_datetime($q['waktu_masuk'])) ?></td>
                                <td><span class="badge text-bg-warning"><?= e($q['status_antrian']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>