<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai', 'Pemilik']);

$pdo = get_db();
$canManageSesi = has_role(['Admin', 'Pegawai']);

$activeTab = trim((string) ($_GET['tab'] ?? 'ringkasan'));
if (!in_array($activeTab, ['ringkasan', 'sesi', 'pembayaran', 'unit', 'antrian'], true)) {
    $activeTab = 'ringkasan';
}

$startDate = trim((string) ($_GET['start_date'] ?? ''));
$endDate = trim((string) ($_GET['end_date'] ?? ''));
$jenisFilter = filter_input(INPUT_GET, 'id_jenis', FILTER_VALIDATE_INT);
$jenisFilter = ($jenisFilter !== false && $jenisFilter !== null && $jenisFilter > 0) ? (int) $jenisFilter : 0;
$statusSesiFilter = trim((string) ($_GET['status_sesi'] ?? ''));
$jenisBayarFilter = trim((string) ($_GET['jenis_pembayaran'] ?? ''));
$q = trim((string) ($_GET['q'] ?? ''));

$parseDate = static function (string $val): string {
    if ($val === '') {
        return '';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $val);
    return ($dt !== false && $dt->format('Y-m-d') === $val) ? $val : '';
};

$startDate = $parseDate($startDate);
$endDate = $parseDate($endDate);
$swappedNotice = false;
if ($startDate !== '' && $endDate !== '' && $startDate > $endDate) {
    [$startDate, $endDate] = [$endDate, $startDate];
    $swappedNotice = true;
}

if (!in_array($statusSesiFilter, ['Aktif', 'Selesai'], true)) {
    $statusSesiFilter = '';
}
if (!in_array($jenisBayarFilter, ['Awal', 'Perpanjangan'], true)) {
    $jenisBayarFilter = '';
}

$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

// Helper builder untuk filter Pembayaran (Query 1, 3, 8)
$buildPayFilters = static function (string $prefix) use ($startDate, $endDate, $jenisFilter, $statusSesiFilter, $jenisBayarFilter, $q): array {
    $where = [];
    $params = [];
    if ($startDate !== '') {
        $where[] = "DATE(pb.tanggal_pembayaran) >= :{$prefix}_start";
        $params["{$prefix}_start"] = $startDate;
    }
    if ($endDate !== '') {
        $where[] = "DATE(pb.tanggal_pembayaran) <= :{$prefix}_end";
        $params["{$prefix}_end"] = $endDate;
    }
    if ($jenisFilter > 0) {
        $where[] = "u.id_jenis = :{$prefix}_jenis";
        $params["{$prefix}_jenis"] = $jenisFilter;
    }
    if ($statusSesiFilter !== '') {
        $where[] = "s.status_sesi = :{$prefix}_status";
        $params["{$prefix}_status"] = $statusSesiFilter;
    }
    if ($jenisBayarFilter !== '') {
        $where[] = "pb.jenis_pembayaran = :{$prefix}_jbayar";
        $params["{$prefix}_jbayar"] = $jenisBayarFilter;
    }
    if ($q !== '') {
        $where[] = "(u.kode_unit LIKE :{$prefix}_q1 OR EXISTS (
            SELECT 1 FROM Sesi_Pelanggan sp_f
            JOIN Pelanggan p_f ON sp_f.id_pelanggan = p_f.id_pelanggan
            WHERE sp_f.id_sesi = s.id_sesi AND p_f.nama_panggilan LIKE :{$prefix}_q2
        ))";
        $params["{$prefix}_q1"] = '%' . $q . '%';
        $params["{$prefix}_q2"] = '%' . $q . '%';
    }
    return [$where, $params];
};

// Helper builder untuk filter Sesi (Query 4, 5, 6, 7)
$buildSesiFilters = static function (string $prefix, bool $includeJenisInWhere = true) use ($startDate, $endDate, $jenisFilter, $statusSesiFilter, $q): array {
    $conds = [];
    $params = [];
    if ($startDate !== '') {
        $conds[] = "DATE(s.waktu_mulai) >= :{$prefix}_start";
        $params["{$prefix}_start"] = $startDate;
    }
    if ($endDate !== '') {
        $conds[] = "DATE(s.waktu_mulai) <= :{$prefix}_end";
        $params["{$prefix}_end"] = $endDate;
    }
    if ($includeJenisInWhere && $jenisFilter > 0) {
        $conds[] = "u.id_jenis = :{$prefix}_jenis";
        $params["{$prefix}_jenis"] = $jenisFilter;
    }
    if ($statusSesiFilter !== '') {
        $conds[] = "s.status_sesi = :{$prefix}_status";
        $params["{$prefix}_status"] = $statusSesiFilter;
    }
    if ($q !== '') {
        $conds[] = "(u.kode_unit LIKE :{$prefix}_q1 OR EXISTS (
            SELECT 1 FROM Sesi_Pelanggan sp_s
            JOIN Pelanggan p_s ON sp_s.id_pelanggan = p_s.id_pelanggan
            WHERE sp_s.id_sesi = s.id_sesi AND p_s.nama_panggilan LIKE :{$prefix}_q2
        ))";
        $params["{$prefix}_q1"] = '%' . $q . '%';
        $params["{$prefix}_q2"] = '%' . $q . '%';
    }
    return [$conds, $params];
};

// 1. KPI Pembayaran
[$wKpi, $pKpi] = $buildPayFilters('kpi');
$sqlKpi = "SELECT
             COUNT(pb.id_pembayaran) AS jumlah_transaksi,
             COALESCE(SUM(pb.jumlah_bayar), 0) AS total_pendapatan,
             COALESCE(SUM(CASE WHEN pb.jenis_pembayaran = 'Awal' THEN pb.jumlah_bayar ELSE 0 END), 0) AS total_awal,
             COALESCE(SUM(CASE WHEN pb.jenis_pembayaran = 'Perpanjangan' THEN pb.jumlah_bayar ELSE 0 END), 0) AS total_perpanjangan
           FROM Pembayaran pb
           JOIN Sesi s ON pb.id_sesi = s.id_sesi
           JOIN Unit_PS u ON s.id_unit = u.id_unit";
if (!empty($wKpi)) {
    $sqlKpi .= ' WHERE ' . implode(' AND ', $wKpi);
}
$stmtKpi = $pdo->prepare($sqlKpi);
$stmtKpi->execute($pKpi);
$kpiPay = $stmtKpi->fetch() ?: [
    'jumlah_transaksi'   => 0,
    'total_pendapatan'   => 0,
    'total_awal'         => 0,
    'total_perpanjangan' => 0,
];

// 2. Ringkasan Status Unit
$unitCounts = ['Tersedia' => 0, 'Digunakan' => 0, 'Maintenance' => 0];
$totalUnits = 0;
$sqlUnitStat = 'SELECT status_unit, COUNT(*) AS jumlah FROM Unit_PS';
$pUnitStat = [];
if ($jenisFilter > 0) {
    $sqlUnitStat .= ' WHERE id_jenis = :id_jenis';
    $pUnitStat['id_jenis'] = $jenisFilter;
}
$sqlUnitStat .= ' GROUP BY status_unit';
$stmtUnitStat = $pdo->prepare($sqlUnitStat);
$stmtUnitStat->execute($pUnitStat);
foreach ($stmtUnitStat->fetchAll() as $row) {
    if (isset($unitCounts[$row['status_unit']])) {
        $unitCounts[$row['status_unit']] = (int) $row['jumlah'];
    }
    $totalUnits += (int) $row['jumlah'];
}

// 3. Pendapatan Harian (GROUP BY tanggal)
[$wDaily, $pDaily] = $buildPayFilters('daily');
$sqlDaily = "SELECT
               DATE(pb.tanggal_pembayaran) AS tanggal,
               COUNT(pb.id_pembayaran) AS jumlah_transaksi,
               COALESCE(SUM(CASE WHEN pb.jenis_pembayaran = 'Awal' THEN pb.jumlah_bayar ELSE 0 END), 0) AS pendapatan_awal,
               COALESCE(SUM(CASE WHEN pb.jenis_pembayaran = 'Perpanjangan' THEN pb.jumlah_bayar ELSE 0 END), 0) AS pendapatan_perpanjangan,
               COALESCE(SUM(pb.jumlah_bayar), 0) AS total_harian
             FROM Pembayaran pb
             JOIN Sesi s ON pb.id_sesi = s.id_sesi
             JOIN Unit_PS u ON s.id_unit = u.id_unit";
if (!empty($wDaily)) {
    $sqlDaily .= ' WHERE ' . implode(' AND ', $wDaily);
}
$sqlDaily .= ' GROUP BY DATE(pb.tanggal_pembayaran) ORDER BY tanggal DESC';
$stmtDaily = $pdo->prepare($sqlDaily);
$stmtDaily->execute($pDaily);
$dailyRevenue = $stmtDaily->fetchAll();

// 4. Pendapatan & Sesi per Jenis Konsol (JOIN + GROUP BY)
[$cJenis, $pJenis] = $buildSesiFilters('jkf', false);
$joinSesiCond = 'u.id_unit = s.id_unit';
if (!empty($cJenis)) {
    $joinSesiCond .= ' AND ' . implode(' AND ', $cJenis);
}
$sqlByJenis = "SELECT
                 jk.id_jenis,
                 jk.nama_jenis,
                 COUNT(s.id_sesi) AS jumlah_sesi,
                 COALESCE(SUM(s.total_biaya), 0) AS total_biaya_sesi,
                 COALESCE(AVG(s.total_biaya), 0) AS rata_biaya_sesi
               FROM Jenis_Konsol jk
               LEFT JOIN Unit_PS u ON jk.id_jenis = u.id_jenis
               LEFT JOIN Sesi s ON ($joinSesiCond)";
if ($jenisFilter > 0) {
    $sqlByJenis .= ' WHERE jk.id_jenis = :jk_only';
    $pJenis['jk_only'] = $jenisFilter;
}
$sqlByJenis .= ' GROUP BY jk.id_jenis, jk.nama_jenis ORDER BY total_biaya_sesi DESC, jk.nama_jenis ASC';
$stmtByJenis = $pdo->prepare($sqlByJenis);
$stmtByJenis->execute($pJenis);
$konsolSummary = $stmtByJenis->fetchAll();

$totalKonsolBiaya = 0.0;
foreach ($konsolSummary as $ks) {
    $totalKonsolBiaya += (float) $ks['total_biaya_sesi'];
}

// 5. Penggunaan Unit PS (JOIN + GROUP BY + Subquery EXISTS)
[$cUnitUse, $pUnitUse] = $buildSesiFilters('uuse', false);
$joinUnitSesi = 'u.id_unit = s.id_unit';
if (!empty($cUnitUse)) {
    $joinUnitSesi .= ' AND ' . implode(' AND ', $cUnitUse);
}
$whereUnitUse = [];
if ($jenisFilter > 0) {
    $whereUnitUse[] = 'u.id_jenis = :uuse_only_jenis';
    $pUnitUse['uuse_only_jenis'] = $jenisFilter;
}
if ($q !== '') {
    $whereUnitUse[] = 'u.kode_unit LIKE :uuse_kode';
    $pUnitUse['uuse_kode'] = '%' . $q . '%';
}
$sqlUnitUse = "SELECT
                 u.id_unit,
                 u.kode_unit,
                 jk.nama_jenis,
                 u.status_unit,
                 EXISTS (SELECT 1 FROM Sesi s_any WHERE s_any.id_unit = u.id_unit) AS pernah_dipakai,
                 COUNT(s.id_sesi) AS jumlah_sesi,
                 COALESCE(SUM(s.total_biaya), 0) AS total_biaya_unit
               FROM Unit_PS u
               JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
               LEFT JOIN Sesi s ON ($joinUnitSesi)";
if (!empty($whereUnitUse)) {
    $sqlUnitUse .= ' WHERE ' . implode(' AND ', $whereUnitUse);
}
$sqlUnitUse .= ' GROUP BY u.id_unit, u.kode_unit, jk.nama_jenis, u.status_unit
                 ORDER BY jumlah_sesi DESC, total_biaya_unit DESC, u.kode_unit ASC';
$stmtUnitUse = $pdo->prepare($sqlUnitUse);
$stmtUnitUse->execute($pUnitUse);
$unitUsage = $stmtUnitUse->fetchAll();

// 6. Sesi dengan Total Biaya di Atas Rata-Rata (Subquery)
$avgSessionCost = (float) $pdo->query('SELECT COALESCE(AVG(total_biaya), 0) FROM Sesi')->fetchColumn();
[$wAbove, $pAbove] = $buildSesiFilters('abv', true);
$sqlAbove = 'SELECT
               s.id_sesi,
               u.kode_unit,
               jk.nama_jenis,
               s.waktu_mulai,
               s.total_biaya,
               s.status_sesi
             FROM Sesi s
             JOIN Unit_PS u ON s.id_unit = u.id_unit
             JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
             WHERE s.total_biaya > (SELECT AVG(s2.total_biaya) FROM Sesi s2)';
if (!empty($wAbove)) {
    $sqlAbove .= ' AND ' . implode(' AND ', $wAbove);
}
$sqlAbove .= ' ORDER BY s.total_biaya DESC, s.waktu_mulai DESC';
$stmtAbove = $pdo->prepare($sqlAbove);
$stmtAbove->execute($pAbove);
$aboveAvgSessions = $stmtAbove->fetchAll();

// 7. Riwayat Sesi Rental (JOIN + GROUP_CONCAT)
[$wSesi, $pSesi] = $buildSesiFilters('rs', true);
$sqlSesi = "SELECT
              s.id_sesi,
              u.kode_unit,
              jk.nama_jenis,
              GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan,
              pg.nama_pengguna AS pegawai_pencatat,
              s.waktu_mulai,
              s.waktu_rencana_selesai,
              s.waktu_selesai,
              s.durasi_awal,
              s.total_biaya,
              s.status_sesi
            FROM Sesi s
            JOIN Unit_PS u ON s.id_unit = u.id_unit
            JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
            JOIN Pengguna pg ON s.id_pengguna = pg.id_pengguna
            JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
            JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan";
if (!empty($wSesi)) {
    $sqlSesi .= ' WHERE ' . implode(' AND ', $wSesi);
}
$sqlSesi .= ' GROUP BY
                s.id_sesi, u.kode_unit, jk.nama_jenis, pg.nama_pengguna,
                s.waktu_mulai, s.waktu_rencana_selesai, s.waktu_selesai,
                s.durasi_awal, s.total_biaya, s.status_sesi
              ORDER BY s.waktu_mulai DESC, s.id_sesi DESC';
$stmtSesi = $pdo->prepare($sqlSesi);
$stmtSesi->execute($pSesi);
$sessionHistory = $stmtSesi->fetchAll();

// 8. Riwayat Pembayaran (JOIN)
[$wPay, $pPay] = $buildPayFilters('rp');
$sqlPay = 'SELECT
             pb.id_pembayaran,
             pb.tanggal_pembayaran,
             pb.id_sesi,
             u.kode_unit,
             jk.nama_jenis,
             pb.jenis_pembayaran,
             pb.metode_pembayaran,
             pg.nama_pengguna AS pegawai_pencatat,
             pb.jumlah_bayar
           FROM Pembayaran pb
           JOIN Sesi s ON pb.id_sesi = s.id_sesi
           JOIN Unit_PS u ON s.id_unit = u.id_unit
           JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
           JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna';
if (!empty($wPay)) {
    $sqlPay .= ' WHERE ' . implode(' AND ', $wPay);
}
$sqlPay .= ' ORDER BY pb.tanggal_pembayaran DESC, pb.id_pembayaran DESC';
$stmtPay = $pdo->prepare($sqlPay);
$stmtPay->execute($pPay);
$paymentHistory = $stmtPay->fetchAll();

// 9. Ringkasan Riwayat Antrean (JOIN)
$wAnt = [];
$pAnt = [];
if ($startDate !== '') {
    $wAnt[] = 'DATE(a.waktu_masuk) >= :ant_start';
    $pAnt['ant_start'] = $startDate;
}
if ($endDate !== '') {
    $wAnt[] = 'DATE(a.waktu_masuk) <= :ant_end';
    $pAnt['ant_end'] = $endDate;
}
if ($jenisFilter > 0) {
    $wAnt[] = 'a.id_jenis = :ant_jenis';
    $pAnt['ant_jenis'] = $jenisFilter;
}
if ($q !== '') {
    $wAnt[] = "(a.nama_panggilan LIKE :ant_q1 OR COALESCE(u.kode_unit, '') LIKE :ant_q2)";
    $pAnt['ant_q1'] = '%' . $q . '%';
    $pAnt['ant_q2'] = '%' . $q . '%';
}
$sqlAnt = 'SELECT
             a.id_antrian,
             jk.nama_jenis,
             a.nama_panggilan,
             a.waktu_masuk,
             a.status_antrian,
             u.kode_unit,
             a.id_sesi
           FROM Antrian a
           JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
           LEFT JOIN Unit_PS u ON a.id_unit = u.id_unit';
if (!empty($wAnt)) {
    $sqlAnt .= ' WHERE ' . implode(' AND ', $wAnt);
}
$sqlAnt .= ' ORDER BY a.waktu_masuk DESC, a.id_antrian DESC';
$stmtAnt = $pdo->prepare($sqlAnt);
$stmtAnt->execute($pAnt);
$antrianHistory = $stmtAnt->fetchAll();

$todayStr = date('Y-m-d');
$sevenDaysAgoStr = date('Y-m-d', strtotime('-6 days'));
$hasFilters = ($startDate !== '' || $endDate !== '' || $jenisFilter > 0 || $statusSesiFilter !== '' || $jenisBayarFilter !== '' || $q !== '');

$pageTitle = 'Laporan Operasional';
$activeMenu = 'laporan';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Laporan &amp; Rekapitulasi</h1>
        <p class="text-secondary small mb-0">Pantau pendapatan, riwayat sesi, pembayaran, penggunaan unit, dan antrean secara terpisah per tab.</p>
    </div>
    <button type="button" class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Cetak Laporan
    </button>
</div>

<?php if ($swappedNotice): ?>
    <div class="alert alert-info py-2 small no-print">
        Tanggal mulai lebih besar dari tanggal selesai; rentang tanggal otomatis disesuaikan.
    </div>
<?php endif; ?>

<div class="card shadow-sm mb-4 no-print">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/laporan/index.php')) ?>" class="row g-2 align-items-end">
            <input type="hidden" name="tab" id="activeTabInput" value="<?= e($activeTab) ?>">
            <div class="col-sm-6 col-md-2">
                <label for="start_date" class="form-label small text-secondary mb-1">Tanggal Mulai</label>
                <input type="date" class="form-control form-control-sm" id="start_date" name="start_date" value="<?= e($startDate) ?>">
            </div>
            <div class="col-sm-6 col-md-2">
                <label for="end_date" class="form-label small text-secondary mb-1">Tanggal Selesai</label>
                <input type="date" class="form-control form-control-sm" id="end_date" name="end_date" value="<?= e($endDate) ?>">
            </div>
            <div class="col-sm-4 col-md-2">
                <label for="id_jenis" class="form-label small text-secondary mb-1">Jenis Konsol</label>
                <select class="form-select form-select-sm" id="id_jenis" name="id_jenis">
                    <option value="">Semua</option>
                    <?php foreach ($jenisList as $jk): ?>
                        <option value="<?= e((int) $jk['id_jenis']) ?>" <?= $jenisFilter === (int) $jk['id_jenis'] ? 'selected' : '' ?>>
                            <?= e($jk['nama_jenis']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-2">
                <label for="status_sesi" class="form-label small text-secondary mb-1">Status Sesi</label>
                <select class="form-select form-select-sm" id="status_sesi" name="status_sesi">
                    <option value="">Semua</option>
                    <?php foreach (['Aktif', 'Selesai'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusSesiFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-4 col-md-2">
                <label for="jenis_pembayaran" class="form-label small text-secondary mb-1">Jenis Bayar</label>
                <select class="form-select form-select-sm" id="jenis_pembayaran" name="jenis_pembayaran">
                    <option value="">Semua</option>
                    <?php foreach (['Awal', 'Perpanjangan'] as $jb): ?>
                        <option value="<?= e($jb) ?>" <?= $jenisBayarFilter === $jb ? 'selected' : '' ?>><?= e($jb) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="q" class="form-label small text-secondary mb-1">Cari Unit / Pelanggan</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Kode / nama...">
            </div>

            <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2 pt-2">
                <div class="d-flex flex-wrap gap-1">
                    <a href="<?= e(url('modules/laporan/index.php?tab=' . urlencode($activeTab) . '&start_date=' . $todayStr . '&end_date=' . $todayStr)) ?>" class="btn btn-outline-secondary btn-sm">Hari Ini</a>
                    <a href="<?= e(url('modules/laporan/index.php?tab=' . urlencode($activeTab) . '&start_date=' . $sevenDaysAgoStr . '&end_date=' . $todayStr)) ?>" class="btn btn-outline-secondary btn-sm">7 Hari Terakhir</a>
                    <a href="<?= e(url('modules/laporan/index.php?tab=' . urlencode($activeTab))) ?>" class="btn btn-outline-secondary btn-sm">Semua Data</a>
                </div>
                <div class="d-flex gap-2">
                    <?php if ($hasFilters): ?>
                        <a href="<?= e(url('modules/laporan/index.php?tab=' . urlencode($activeTab))) ?>" class="btn btn-outline-secondary btn-sm">Reset Filter</a>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-funnel me-1"></i>Terapkan Filter
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Total Pendapatan</span>
                    <span class="badge rounded-pill badge-soft-primary">Pembayaran</span>
                </div>
                <div class="stat-value text-primary"><?= e(format_rupiah($kpiPay['total_pendapatan'])) ?></div>
                <div class="small text-secondary mt-2"><?= e((int) $kpiPay['jumlah_transaksi']) ?> transaksi tercatat</div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Pembayaran Awal</span>
                    <span class="badge rounded-pill badge-soft-success">Awal</span>
                </div>
                <div class="stat-value text-success"><?= e(format_rupiah($kpiPay['total_awal'])) ?></div>
                <div class="small text-secondary mt-2">Pembayaran sesi baru</div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Pembayaran Perpanjangan</span>
                    <span class="badge rounded-pill badge-soft-info">Perpanjangan</span>
                </div>
                <div class="stat-value text-info-emphasis"><?= e(format_rupiah($kpiPay['total_perpanjangan'])) ?></div>
                <div class="small text-secondary mt-2">Tambahan durasi sesi</div>
            </div>
        </div>
    </div>

    <div class="col-sm-6 col-xl-3">
        <div class="card shadow-sm stat-card h-100">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <span class="text-secondary small">Status Unit PS</span>
                    <span class="badge rounded-pill badge-soft-secondary"><?= e($totalUnits) ?> unit</span>
                </div>
                <div class="stat-value text-body"><?= e($unitCounts['Tersedia']) ?> <span class="fs-6 fw-normal text-secondary">Tersedia</span></div>
                <div class="small text-secondary mt-2">
                    Digunakan: <strong><?= e($unitCounts['Digunakan']) ?></strong> &bull;
                    Maintenance: <strong><?= e($unitCounts['Maintenance']) ?></strong>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="card shadow-sm mb-3 no-print">
    <div class="card-body py-2 px-3">
        <ul class="nav nav-pills report-tabs flex-wrap gap-1" id="reportTabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'ringkasan' ? 'active' : '' ?>" id="tab-ringkasan" data-bs-toggle="pill" data-bs-target="#pane-ringkasan" data-tab-name="ringkasan" type="button" role="tab" aria-controls="pane-ringkasan" aria-selected="<?= $activeTab === 'ringkasan' ? 'true' : 'false' ?>">
                    <i class="bi bi-pie-chart me-1"></i>Ringkasan
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'sesi' ? 'active' : '' ?>" id="tab-sesi" data-bs-toggle="pill" data-bs-target="#pane-sesi" data-tab-name="sesi" type="button" role="tab" aria-controls="pane-sesi" aria-selected="<?= $activeTab === 'sesi' ? 'true' : 'false' ?>">
                    <i class="bi bi-play-circle me-1"></i>Riwayat Sesi
                    <span class="badge rounded-pill badge-soft-secondary ms-1"><?= e(count($sessionHistory)) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'pembayaran' ? 'active' : '' ?>" id="tab-pembayaran" data-bs-toggle="pill" data-bs-target="#pane-pembayaran" data-tab-name="pembayaran" type="button" role="tab" aria-controls="pane-pembayaran" aria-selected="<?= $activeTab === 'pembayaran' ? 'true' : 'false' ?>">
                    <i class="bi bi-cash-coin me-1"></i>Pembayaran
                    <span class="badge rounded-pill badge-soft-secondary ms-1"><?= e(count($paymentHistory)) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'unit' ? 'active' : '' ?>" id="tab-unit" data-bs-toggle="pill" data-bs-target="#pane-unit" data-tab-name="unit" type="button" role="tab" aria-controls="pane-unit" aria-selected="<?= $activeTab === 'unit' ? 'true' : 'false' ?>">
                    <i class="bi bi-pc-display me-1"></i>Unit &amp; Performa
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link <?= $activeTab === 'antrian' ? 'active' : '' ?>" id="tab-antrian" data-bs-toggle="pill" data-bs-target="#pane-antrian" data-tab-name="antrian" type="button" role="tab" aria-controls="pane-antrian" aria-selected="<?= $activeTab === 'antrian' ? 'true' : 'false' ?>">
                    <i class="bi bi-list-ol me-1"></i>Antrean
                    <span class="badge rounded-pill badge-soft-secondary ms-1"><?= e(count($antrianHistory)) ?></span>
                </button>
            </li>
        </ul>
    </div>
</div>

<div class="tab-content" id="reportTabsContent">
    <!-- Tab 1: Ringkasan -->
    <div class="tab-pane fade <?= $activeTab === 'ringkasan' ? 'show active' : '' ?>" id="pane-ringkasan" role="tabpanel" aria-labelledby="tab-ringkasan">
        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-calendar3 me-2 text-primary"></i>Rekap Pendapatan Harian</h2>
                        <span class="badge rounded-pill badge-soft-secondary"><?= e(count($dailyRevenue)) ?> hari</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="app-table-head">
                                <tr>
                                    <th>Tanggal</th>
                                    <th class="text-center">Transaksi</th>
                                    <th class="text-end">Awal</th>
                                    <th class="text-end">Perpanjangan</th>
                                    <th class="text-end">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($dailyRevenue)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-4">Tidak ada transaksi pada filter ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($dailyRevenue as $d): ?>
                                    <tr>
                                        <td class="fw-semibold tabular-nums"><?= e(format_date($d['tanggal'])) ?></td>
                                        <td class="text-center tabular-nums"><?= e((int) $d['jumlah_transaksi']) ?></td>
                                        <td class="text-end small tabular-nums"><?= e(format_rupiah($d['pendapatan_awal'])) ?></td>
                                        <td class="text-end small tabular-nums"><?= e(format_rupiah($d['pendapatan_perpanjangan'])) ?></td>
                                        <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($d['total_harian'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header app-card-header py-3">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-controller me-2 text-primary"></i>Sesi &amp; Nilai Transaksi per Jenis Konsol</h2>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="app-table-head">
                                <tr>
                                    <th>Jenis Konsol</th>
                                    <th class="text-center">Sesi</th>
                                    <th class="text-end">Rata-rata / Sesi</th>
                                    <th class="text-end">Total Biaya</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($konsolSummary)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-secondary py-4">Tidak ada data jenis konsol.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($konsolSummary as $ks): ?>
                                    <?php
                                    $pct = $totalKonsolBiaya > 0
                                        ? min(100, max(0, round(((float) $ks['total_biaya_sesi'] / $totalKonsolBiaya) * 100)))
                                        : 0;
                                    ?>
                                    <tr>
                                        <td style="min-width: 140px;">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="badge rounded-pill badge-soft-secondary"><?= e($ks['nama_jenis']) ?></span>
                                                <span class="small text-secondary tabular-nums"><?= e($pct) ?>%</span>
                                            </div>
                                            <div class="mini-bar">
                                                <div class="mini-bar-fill" style="width: <?= e($pct) ?>%;"></div>
                                            </div>
                                        </td>
                                        <td class="text-center tabular-nums"><?= e((int) $ks['jumlah_sesi']) ?></td>
                                        <td class="text-end small tabular-nums"><?= e(format_rupiah($ks['rata_biaya_sesi'])) ?></td>
                                        <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($ks['total_biaya_sesi'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 2: Riwayat Sesi -->
    <div class="tab-pane fade <?= $activeTab === 'sesi' ? 'show active' : '' ?>" id="pane-sesi" role="tabpanel" aria-labelledby="tab-sesi">
        <div class="card shadow-sm">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-play-circle me-2 text-primary"></i>Riwayat Sesi Rental</h2>
                <span class="badge rounded-pill badge-soft-secondary"><?= e(count($sessionHistory)) ?> sesi</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>ID</th>
                            <th>Unit</th>
                            <th>Pelanggan</th>
                            <th>Waktu Mulai</th>
                            <th>Selesai Aktual</th>
                            <th>Durasi Awal</th>
                            <th class="text-end">Total Biaya</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($sessionHistory)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-secondary py-4">Tidak ada riwayat sesi yang sesuai.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($sessionHistory as $sh): ?>
                            <?php $timeInfo = get_session_time_status($sh['waktu_rencana_selesai'], $sh['status_sesi']); ?>
                            <tr>
                                <td class="tabular-nums">
                                    <?php if ($canManageSesi): ?>
                                        <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sh['id_sesi'])) ?>" class="text-decoration-none fw-semibold">#<?= e((int) $sh['id_sesi']) ?></a>
                                    <?php else: ?>
                                        <span class="fw-semibold">#<?= e((int) $sh['id_sesi']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($sh['kode_unit']) ?></div>
                                    <div class="small text-secondary"><?= e($sh['nama_jenis']) ?></div>
                                </td>
                                <td>
                                    <div><?= e($sh['daftar_pelanggan']) ?></div>
                                    <div class="small text-secondary">Pencatat: <?= e($sh['pegawai_pencatat']) ?></div>
                                </td>
                                <td class="small tabular-nums"><?= e(format_datetime($sh['waktu_mulai'])) ?></td>
                                <td class="small tabular-nums">
                                    <div><?= e(format_datetime($sh['waktu_selesai'])) ?></div>
                                    <?php if ($timeInfo['is_overtime']): ?>
                                        <span class="badge rounded-pill badge-soft-danger mt-1"><?= e($timeInfo['label']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="tabular-nums"><?= e((int) $sh['durasi_awal']) ?> jam</td>
                                <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($sh['total_biaya'])) ?></td>
                                <td>
                                    <span class="badge rounded-pill <?= $sh['status_sesi'] === 'Aktif' ? 'badge-soft-primary' : 'badge-soft-secondary' ?>">
                                        <?= e($sh['status_sesi']) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 3: Pembayaran -->
    <div class="tab-pane fade <?= $activeTab === 'pembayaran' ? 'show active' : '' ?>" id="pane-pembayaran" role="tabpanel" aria-labelledby="tab-pembayaran">
        <div class="card shadow-sm">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-cash-coin me-2 text-success"></i>Riwayat Pembayaran</h2>
                <span class="badge rounded-pill badge-soft-secondary"><?= e(count($paymentHistory)) ?> transaksi</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>ID</th>
                            <th>Tanggal</th>
                            <th>Sesi</th>
                            <th>Unit</th>
                            <th>Jenis</th>
                            <th>Metode</th>
                            <th>Pencatat</th>
                            <th class="text-end">Jumlah Bayar</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($paymentHistory)): ?>
                        <tr>
                            <td colspan="8" class="text-center text-secondary py-4">Tidak ada riwayat pembayaran yang sesuai.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($paymentHistory as $ph): ?>
                            <tr>
                                <td class="text-secondary tabular-nums">#<?= e((int) $ph['id_pembayaran']) ?></td>
                                <td class="small tabular-nums"><?= e(format_datetime($ph['tanggal_pembayaran'])) ?></td>
                                <td class="tabular-nums">
                                    <?php if ($canManageSesi): ?>
                                        <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $ph['id_sesi'])) ?>" class="text-decoration-none">#<?= e((int) $ph['id_sesi']) ?></a>
                                    <?php else: ?>
                                        #<?= e((int) $ph['id_sesi']) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($ph['kode_unit']) ?> <span class="small text-secondary">(<?= e($ph['nama_jenis']) ?>)</span></td>
                                <td>
                                    <span class="badge rounded-pill <?= $ph['jenis_pembayaran'] === 'Awal' ? 'badge-soft-success' : 'badge-soft-info' ?>">
                                        <?= e($ph['jenis_pembayaran']) ?>
                                    </span>
                                </td>
                                <td><?= e($ph['metode_pembayaran']) ?></td>
                                <td class="small text-secondary"><?= e($ph['pegawai_pencatat']) ?></td>
                                <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($ph['jumlah_bayar'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                    <?php if (!empty($paymentHistory)): ?>
                        <tfoot>
                            <tr>
                                <th colspan="7" class="text-end">Total Pembayaran (Filter Aktif)</th>
                                <th class="text-end text-primary tabular-nums"><?= e(format_rupiah($kpiPay['total_pendapatan'])) ?></th>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <!-- Tab 4: Unit & Performa -->
    <div class="tab-pane fade <?= $activeTab === 'unit' ? 'show active' : '' ?>" id="pane-unit" role="tabpanel" aria-labelledby="tab-unit">
        <div class="row g-4">
            <div class="col-lg-7">
                <div class="card shadow-sm h-100">
                    <div class="card-header app-card-header py-3">
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-pc-display me-2 text-success"></i>Penggunaan Unit PS</h2>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="app-table-head">
                                <tr>
                                    <th>Kode Unit</th>
                                    <th>Konsol</th>
                                    <th>Status</th>
                                    <th>Riwayat</th>
                                    <th class="text-center">Sesi (Filter)</th>
                                    <th class="text-end">Total Biaya</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($unitUsage)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-secondary py-4">Tidak ada data unit.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($unitUsage as $uu): ?>
                                    <?php
                                    $stBadge = $uu['status_unit'] === 'Tersedia'
                                        ? 'badge-soft-success'
                                        : ($uu['status_unit'] === 'Digunakan' ? 'badge-soft-primary' : 'badge-soft-warning');
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($uu['kode_unit']) ?></td>
                                        <td><span class="badge rounded-pill badge-soft-secondary"><?= e($uu['nama_jenis']) ?></span></td>
                                        <td><span class="badge rounded-pill <?= e($stBadge) ?>"><?= e($uu['status_unit']) ?></span></td>
                                        <td class="small">
                                            <?= ((int) $uu['pernah_dipakai'] > 0) ? '<span class="text-success">Pernah dipakai</span>' : '<span class="text-secondary">Belum pernah</span>' ?>
                                        </td>
                                        <td class="text-center fw-semibold tabular-nums"><?= e((int) $uu['jumlah_sesi']) ?></td>
                                        <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($uu['total_biaya_unit'])) ?></td>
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
                        <h2 class="h6 fw-bold mb-0"><i class="bi bi-graph-up-arrow me-2 text-info"></i>Sesi Di Atas Rata-Rata</h2>
                        <span class="small text-secondary tabular-nums">Rata-rata: <?= e(format_rupiah($avgSessionCost)) ?></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="app-table-head">
                                <tr>
                                    <th>Sesi</th>
                                    <th>Unit</th>
                                    <th>Status</th>
                                    <th class="text-end">Total Biaya</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php if (empty($aboveAvgSessions)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-secondary py-4">Tidak ada sesi di atas rata-rata pada filter ini.</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($aboveAvgSessions as $ab): ?>
                                    <tr>
                                        <td class="tabular-nums">
                                            <?php if ($canManageSesi): ?>
                                                <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $ab['id_sesi'])) ?>" class="text-decoration-none fw-semibold">#<?= e((int) $ab['id_sesi']) ?></a>
                                            <?php else: ?>
                                                <span class="fw-semibold">#<?= e((int) $ab['id_sesi']) ?></span>
                                            <?php endif; ?>
                                            <div class="small text-secondary"><?= e(format_datetime($ab['waktu_mulai'])) ?></div>
                                        </td>
                                        <td><?= e($ab['kode_unit']) ?> <span class="small text-secondary">(<?= e($ab['nama_jenis']) ?>)</span></td>
                                        <td>
                                            <span class="badge rounded-pill <?= $ab['status_sesi'] === 'Aktif' ? 'badge-soft-primary' : 'badge-soft-secondary' ?>">
                                                <?= e($ab['status_sesi']) ?>
                                            </span>
                                        </td>
                                        <td class="text-end fw-bold text-primary tabular-nums"><?= e(format_rupiah($ab['total_biaya'])) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Tab 5: Antrean -->
    <div class="tab-pane fade <?= $activeTab === 'antrian' ? 'show active' : '' ?>" id="pane-antrian" role="tabpanel" aria-labelledby="tab-antrian">
        <div class="card shadow-sm">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-list-ol me-2 text-warning"></i>Riwayat Antrean</h2>
                <span class="badge rounded-pill badge-soft-secondary"><?= e(count($antrianHistory)) ?> antrean</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>ID</th>
                            <th>Konsol</th>
                            <th>Nama Panggilan</th>
                            <th>Waktu Masuk</th>
                            <th>Status</th>
                            <th>Unit</th>
                            <th>Sesi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($antrianHistory)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-4">Tidak ada riwayat antrean yang sesuai.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($antrianHistory as $ah): ?>
                            <?php
                            $st = $ah['status_antrian'];
                            $antBadge = $st === 'Selesai'
                                ? 'badge-soft-success'
                                : ($st === 'Menunggu' ? 'badge-soft-warning' : ($st === 'Ditawarkan' ? 'badge-soft-info' : ($st === 'Diterima' ? 'badge-soft-primary' : ($st === 'Dilewati' ? 'badge-soft-secondary' : 'badge-soft-danger'))));
                            ?>
                            <tr>
                                <td class="text-secondary tabular-nums">#<?= e((int) $ah['id_antrian']) ?></td>
                                <td><span class="badge rounded-pill badge-soft-secondary"><?= e($ah['nama_jenis']) ?></span></td>
                                <td class="fw-semibold"><?= e($ah['nama_panggilan']) ?></td>
                                <td class="small tabular-nums"><?= e(format_datetime($ah['waktu_masuk'])) ?></td>
                                <td><span class="badge rounded-pill <?= e($antBadge) ?>"><?= e($st) ?></span></td>
                                <td><?= !empty($ah['kode_unit']) ? e($ah['kode_unit']) : '<span class="text-secondary">-</span>' ?></td>
                                <td class="tabular-nums">
                                    <?php if (!empty($ah['id_sesi'])): ?>
                                        <?php if ($canManageSesi): ?>
                                            <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $ah['id_sesi'])) ?>" class="text-decoration-none">Sesi #<?= e((int) $ah['id_sesi']) ?></a>
                                        <?php else: ?>
                                            Sesi #<?= e((int) $ah['id_sesi']) ?>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <span class="text-secondary">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const activeTabInput = document.getElementById('activeTabInput');
    document.querySelectorAll('#reportTabs button[data-bs-toggle="pill"]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            const tabName = btn.getAttribute('data-tab-name');
            if (activeTabInput && tabName) {
                activeTabInput.value = tabName;
            }
        });
    });
});
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>
