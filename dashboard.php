<?php
require_once __DIR__ . '/includes/init.php';
require_login();

$pdo = get_db();
$canManageSesi = has_role(['Admin', 'Pegawai']);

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

$consoleTypes = $pdo->query(
    'SELECT id_jenis, nama_jenis, keterangan
     FROM Jenis_Konsol
     ORDER BY nama_jenis ASC'
)->fetchAll();

$unitRows = $pdo->query(
    "SELECT
        u.id_unit,
        u.id_jenis,
        u.kode_unit,
        u.status_unit,
        s.id_sesi,
        s.waktu_rencana_selesai
     FROM Unit_PS u
     LEFT JOIN Sesi s ON u.id_unit = s.id_unit AND s.status_sesi = 'Aktif'
     ORDER BY u.kode_unit ASC"
)->fetchAll();

$unitsByJenis = [];
foreach ($unitRows as $ur) {
    $unitsByJenis[(int) $ur['id_jenis']][] = $ur;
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
        COALESCE(pg.nama_pengguna, '-') AS pegawai_pencatat,
        s.waktu_mulai,
        s.waktu_rencana_selesai,
        s.total_biaya
     FROM Sesi s
     JOIN Unit_PS u ON s.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     LEFT JOIN Pembayaran pb ON pb.id_sesi = s.id_sesi AND pb.jenis_pembayaran = 'Awal'
     LEFT JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna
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
     JOIN Unit_PS u ON a.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     WHERE a.status_antrian IN ('Menunggu', 'Ditawarkan', 'Diterima')
     ORDER BY u.kode_unit ASC, a.waktu_masuk ASC"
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
        <?php if ($canManageSesi): ?>
            <a href="<?= e(url('modules/sesi/create.php')) ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Mulai Rental
            </a>
        <?php endif; ?>
        <span class="badge rounded-pill badge-soft-secondary">
            <i class="bi bi-clock me-1"></i><?= e(date('d/m/Y H:i')) ?> WIB
        </span>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Unit Tersedia</span>
                    <span class="badge rounded-pill badge-soft-success">Tersedia</span>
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
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Sesi Aktif</span>
                    <span class="badge rounded-pill badge-soft-primary">Berjalan</span>
                </div>
                <div class="stat-value text-primary"><?= e($activeSessionsCount) ?></div>
                <div class="small text-secondary mt-2">Unit berstatus Digunakan: <strong><?= e($unitCounts['Digunakan']) ?></strong></div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Antrean Aktif</span>
                    <span class="badge rounded-pill badge-soft-warning">FIFO</span>
                </div>
                <div class="stat-value text-warning-emphasis"><?= e($waitingQueueCount) ?></div>
                <div class="small text-secondary mt-2">Menunggu / Ditawarkan / Diterima</div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Total Pendapatan</span>
                    <span class="badge rounded-pill badge-soft-info">Pembayaran</span>
                </div>
                <div class="stat-value text-body"><?= e(format_rupiah($revenueSummary['total_semua'])) ?></div>
                <div class="small text-secondary mt-2 tabular-nums">Hari ini: <strong><?= e(format_rupiah($revenueSummary['total_hari_ini'])) ?></strong></div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-header app-card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-pc-display me-2 text-primary"></i>Status Unit PS Sekilas</h2>
        <span class="small text-secondary"><?= e($totalUnits) ?> unit terdaftar</span>
    </div>
    <div class="card-body">
        <?php if (empty($consoleTypes)): ?>
            <p class="text-secondary small mb-0">Belum ada data jenis konsol.</p>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($consoleTypes as $ct): ?>
                    <?php
                    $cUnits = $unitsByJenis[(int) $ct['id_jenis']] ?? [];
                    $cAvail = 0;
                    foreach ($cUnits as $cu) {
                        if ($cu['status_unit'] === 'Tersedia') {
                            $cAvail++;
                        }
                    }
                    $imgUrl = get_console_image_url($ct['nama_jenis']);
                    ?>
                    <div class="col-md-4">
                        <div class="console-showcase-card h-100 d-flex flex-column">
                            <div class="console-media-box">
                                <?php if ($imgUrl !== null): ?>
                                    <img src="<?= e($imgUrl) ?>" alt="<?= e($ct['nama_jenis']) ?>" class="console-thumb">
                                <?php else: ?>
                                    <i class="bi bi-controller fs-1 text-primary"></i>
                                <?php endif; ?>
                            </div>
                            <div class="p-3 flex-grow-1 d-flex flex-column">
                                <div class="d-flex justify-content-between align-items-start mb-2 gap-2">
                                    <div>
                                        <h3 class="h6 fw-bold mb-0"><?= e($ct['nama_jenis']) ?></h3>
                                        <?php if (!empty($ct['keterangan'])): ?>
                                            <div class="small text-secondary"><?= e($ct['keterangan']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge rounded-pill <?= $cAvail > 0 ? 'badge-soft-success' : 'badge-soft-secondary' ?> tabular-nums">
                                        <?= e($cAvail) ?> / <?= e(count($cUnits)) ?> Tersedia
                                    </span>
                                </div>

                                <?php if (empty($cUnits)): ?>
                                    <div class="small text-secondary mt-auto">Belum ada unit pada kategori ini.</div>
                                <?php else: ?>
                                    <div class="d-flex flex-column gap-2 mt-2">
                                        <?php foreach ($cUnits as $ug): ?>
                                            <?php
                                            $st = $ug['status_unit'];
                                            $tileBadge = $st === 'Tersedia'
                                                ? 'badge-soft-success'
                                                : ($st === 'Digunakan' ? 'badge-soft-primary' : 'badge-soft-warning');
                                            $tileTime = !empty($ug['id_sesi'])
                                                ? get_session_time_status($ug['waktu_rencana_selesai'], 'Aktif')
                                                : ['is_overtime' => false, 'label' => ''];
                                            ?>
                                            <div class="unit-chip d-flex justify-content-between align-items-center gap-2">
                                                <div>
                                                    <?php if ($canManageSesi && !empty($ug['id_sesi'])): ?>
                                                        <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $ug['id_sesi'])) ?>" class="fw-semibold text-decoration-none">
                                                            <?= e($ug['kode_unit']) ?>
                                                        </a>
                                                    <?php elseif ($canManageSesi && $st === 'Tersedia'): ?>
                                                        <a href="<?= e(url('modules/sesi/create.php')) ?>" class="fw-semibold text-decoration-none text-body">
                                                            <?= e($ug['kode_unit']) ?>
                                                        </a>
                                                    <?php else: ?>
                                                        <span class="fw-semibold"><?= e($ug['kode_unit']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="d-flex align-items-center gap-1 flex-wrap justify-content-end">
                                                    <span class="badge rounded-pill <?= e($tileBadge) ?>"><?= e($st) ?></span>
                                                    <?php if ($tileTime['is_overtime']): ?>
                                                        <span class="badge rounded-pill badge-soft-danger">Lewat Waktu</span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm h-100">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-play-circle me-2 text-primary"></i>Sesi Rental Aktif</h2>
                <span class="badge rounded-pill badge-soft-primary"><?= e(count($activeSessions)) ?> sesi</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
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
                            <?php $timeInfo = get_session_time_status($sesi['waktu_rencana_selesai'], 'Aktif'); ?>
                            <tr>
                                <td>
                                    <?php if ($canManageSesi): ?>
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
                                <td class="small tabular-nums"><?= e(format_datetime($sesi['waktu_mulai'])) ?></td>
                                <td class="small tabular-nums">
                                    <div><?= e(format_datetime($sesi['waktu_rencana_selesai'])) ?></div>
                                    <?php if ($timeInfo['label'] !== ''): ?>
                                        <?php if ($timeInfo['is_overtime']): ?>
                                            <span class="badge rounded-pill badge-soft-danger mt-1">
                                                <i class="bi bi-exclamation-triangle me-1"></i><?= e($timeInfo['label']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-success small"><?= e($timeInfo['label']) ?></span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($sesi['total_biaya'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card shadow-sm h-100">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-list-ol me-2 text-warning"></i>Antrean Berjalan (FIFO)</h2>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge rounded-pill badge-soft-warning"><?= e(count($activeQueues)) ?> antrean</span>
                    <?php if ($canManageSesi): ?>
                        <a href="<?= e(url('modules/antrian/index.php')) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Kelola Antrean</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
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
                                <td><span class="badge rounded-pill badge-soft-secondary"><?= e($q['nama_jenis']) ?></span></td>
                                <td>
                                    <div class="fw-semibold"><?= e($q['nama_panggilan']) ?></div>
                                    <?php if (!empty($q['kode_unit'])): ?>
                                        <div class="small text-secondary">Unit: <?= e($q['kode_unit']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="small tabular-nums"><?= e(format_datetime($q['waktu_masuk'])) ?></td>
                                <td><span class="badge rounded-pill badge-soft-warning"><?= e($q['status_antrian']) ?></span></td>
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
