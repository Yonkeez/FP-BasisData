<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();

$q = trim((string) ($_GET['q'] ?? ''));
$jenisFilter = filter_input(INPUT_GET, 'id_jenis', FILTER_VALIDATE_INT);
$jenisFilter = ($jenisFilter !== false && $jenisFilter !== null && $jenisFilter > 0) ? $jenisFilter : 0;
$statusFilter = trim((string) ($_GET['status_antrian'] ?? ''));
$allowedStatuses = ['Menunggu', 'Ditawarkan', 'Diterima', 'Dilewati', 'Dibatalkan', 'Selesai'];
if (!in_array($statusFilter, $allowedStatuses, true)) {
    $statusFilter = '';
}

$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

// Unit tersedia yang belum dipakai sesi aktif dan belum dialokasikan ke antrean aktif lain
$stmtAvail = $pdo->query(
    "SELECT u.id_unit, u.id_jenis, u.kode_unit
     FROM Unit_PS u
     WHERE u.status_unit = 'Tersedia'
       AND NOT EXISTS (
           SELECT 1 FROM Sesi s
           WHERE s.id_unit = u.id_unit AND s.status_sesi = 'Aktif'
       )
       AND NOT EXISTS (
           SELECT 1 FROM Antrian a2
           WHERE a2.id_unit = u.id_unit AND a2.status_antrian IN ('Ditawarkan', 'Diterima')
       )
     ORDER BY u.kode_unit ASC"
);
$unitsByJenis = [];
foreach ($stmtAvail->fetchAll() as $u) {
    $unitsByJenis[(int) $u['id_jenis']][] = $u;
}

// Kepala FIFO sejati per jenis konsol (tidak terpengaruh filter pencarian)
$fifoHeadByJenis = [];
$stmtFifoHeads = $pdo->query(
    "SELECT a1.id_jenis, a1.id_antrian
     FROM Antrian a1
     WHERE a1.status_antrian = 'Menunggu'
       AND NOT EXISTS (
           SELECT 1 FROM Antrian a2
           WHERE a2.id_jenis = a1.id_jenis
             AND a2.status_antrian = 'Menunggu'
             AND (a2.waktu_masuk < a1.waktu_masuk OR (a2.waktu_masuk = a1.waktu_masuk AND a2.id_antrian < a1.id_antrian))
       )"
);
foreach ($stmtFifoHeads->fetchAll() as $fh) {
    $fifoHeadByJenis[(int) $fh['id_jenis']] = (int) $fh['id_antrian'];
}

$whereActive = ["a.status_antrian IN ('Menunggu', 'Ditawarkan', 'Diterima')"];
$paramsActive = [];

$whereHistory = ["a.status_antrian IN ('Selesai', 'Dilewati', 'Dibatalkan')"];
$paramsHistory = [];

if ($q !== '') {
    $whereActive[] = 'a.nama_panggilan LIKE :q';
    $paramsActive['q'] = '%' . $q . '%';
    $whereHistory[] = 'a.nama_panggilan LIKE :q';
    $paramsHistory['q'] = '%' . $q . '%';
}
if ($jenisFilter > 0) {
    $whereActive[] = 'a.id_jenis = :id_jenis';
    $paramsActive['id_jenis'] = $jenisFilter;
    $whereHistory[] = 'a.id_jenis = :id_jenis';
    $paramsHistory['id_jenis'] = $jenisFilter;
}
if ($statusFilter !== '') {
    $whereActive[] = 'a.status_antrian = :status_antrian';
    $paramsActive['status_antrian'] = $statusFilter;
    $whereHistory[] = 'a.status_antrian = :status_antrian';
    $paramsHistory['status_antrian'] = $statusFilter;
}

$sqlActive = "SELECT
                a.id_antrian,
                a.id_jenis,
                a.nama_panggilan,
                a.waktu_masuk,
                a.status_antrian,
                a.id_unit,
                a.id_sesi,
                jk.nama_jenis,
                u.kode_unit
              FROM Antrian a
              JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
              LEFT JOIN Unit_PS u ON a.id_unit = u.id_unit
              WHERE " . implode(' AND ', $whereActive) . "
              ORDER BY jk.nama_jenis ASC, a.waktu_masuk ASC, a.id_antrian ASC";
$stmtActive = $pdo->prepare($sqlActive);
$stmtActive->execute($paramsActive);
$activeQueues = $stmtActive->fetchAll();

$sqlHistory = "SELECT
                a.id_antrian,
                a.id_jenis,
                a.nama_panggilan,
                a.waktu_masuk,
                a.status_antrian,
                a.id_unit,
                a.id_sesi,
                jk.nama_jenis,
                u.kode_unit
               FROM Antrian a
               JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
               LEFT JOIN Unit_PS u ON a.id_unit = u.id_unit
               WHERE " . implode(' AND ', $whereHistory) . "
               ORDER BY a.waktu_masuk DESC, a.id_antrian DESC";
$stmtHistory = $pdo->prepare($sqlHistory);
$stmtHistory->execute($paramsHistory);
$historyQueues = $stmtHistory->fetchAll();

$pageTitle = 'Manajemen Antrean';
$activeMenu = 'antrian';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Antrean Pelanggan (FIFO)</h1>
        <p class="text-secondary small mb-0">Urutan antrean berdasarkan waktu masuk pada jenis konsol yang sama.</p>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-person-plus me-2 text-primary"></i>Tambah Antrean Baru</h2>
            </div>
            <div class="card-body">
                <?php if (empty($jenisList)): ?>
                    <div class="alert alert-warning mb-0">Belum ada data jenis konsol.</div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="row g-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add">
                        <div class="col-sm-6">
                            <label for="nama_panggilan" class="form-label small fw-semibold">Nama Panggilan <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm" id="nama_panggilan" name="nama_panggilan" maxlength="50" required placeholder="Contoh: Bima">
                        </div>
                        <div class="col-sm-6">
                            <label for="add_id_jenis" class="form-label small fw-semibold">Jenis Konsol <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm" id="add_id_jenis" name="id_jenis" required>
                                <?php foreach ($jenisList as $jk): ?>
                                    <option value="<?= e((int) $jk['id_jenis']) ?>"><?= e($jk['nama_jenis']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-plus-lg me-1"></i>Masuk Antrean
                            </button>
                            <span class="small text-secondary ms-2">Unit dan sesi otomatis kosong sampai dialokasikan.</span>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-funnel me-2 text-secondary"></i>Filter Antrean</h2>
            </div>
            <div class="card-body d-flex align-items-center">
                <form method="get" action="<?= e(url('modules/antrian/index.php')) ?>" class="row g-2 w-100 align-items-end">
                    <div class="col-md-4">
                        <label for="q" class="form-label small text-secondary mb-1">Cari Nama Panggilan</label>
                        <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Nama pelanggan...">
                    </div>
                    <div class="col-md-3">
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
                    <div class="col-md-3">
                        <label for="status_antrian" class="form-label small text-secondary mb-1">Status</label>
                        <select class="form-select form-select-sm" id="status_antrian" name="status_antrian">
                            <option value="">Semua Status</option>
                            <?php foreach ($allowedStatuses as $st): ?>
                                <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-outline-primary btn-sm w-100">Filter</button>
                        <?php if ($q !== '' || $jenisFilter > 0 || $statusFilter !== ''): ?>
                            <a href="<?= e(url('modules/antrian/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-list-ol me-2 text-warning"></i>Antrean Aktif (Urutan FIFO per Konsol)</h2>
        <span class="badge text-bg-warning"><?= e(count($activeQueues)) ?> antrean</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="app-table-head">
                <tr>
                    <th style="width: 70px;">ID</th>
                    <th>Konsol</th>
                    <th>Nama Panggilan</th>
                    <th>Waktu Masuk</th>
                    <th>Status</th>
                    <th>Unit Dialokasikan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($activeQueues)): ?>
                <tr>
                    <td colspan="7" class="text-center text-secondary py-4">Tidak ada antrean aktif yang sesuai.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($activeQueues as $row): ?>
                    <?php
                    $idAntrian = (int) $row['id_antrian'];
                    $idJenis = (int) $row['id_jenis'];
                    $status = $row['status_antrian'];
                    $isFifoHead = ($status === 'Menunggu' && ($fifoHeadByJenis[$idJenis] ?? 0) === $idAntrian);
                    $availUnits = $unitsByJenis[$idJenis] ?? [];

                    $badgeClass = $status === 'Menunggu'
                        ? 'text-bg-warning'
                        : ($status === 'Ditawarkan' ? 'text-bg-info' : 'text-bg-primary');
                    ?>
                    <tr>
                        <td class="text-secondary">#<?= e($idAntrian) ?></td>
                        <td><span class="badge text-bg-secondary"><?= e($row['nama_jenis']) ?></span></td>
                        <td class="fw-semibold">
                            <?= e($row['nama_panggilan']) ?>
                            <?php if ($isFifoHead): ?>
                                <span class="badge text-bg-light border text-primary ms-1">Terdepan FIFO</span>
                            <?php endif; ?>
                        </td>
                        <td class="small"><?= e(format_datetime($row['waktu_masuk'])) ?></td>
                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($status) ?></span></td>
                        <td>
                            <?php if (!empty($row['kode_unit'])): ?>
                                <span class="badge rounded-pill badge-soft-secondary fw-semibold"><?= e($row['kode_unit']) ?></span>
                            <?php else: ?>
                                <span class="text-secondary small">-</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex flex-wrap justify-content-end align-items-center gap-1">
                                <?php if ($status === 'Menunggu'): ?>
                                    <?php if ($isFifoHead): ?>
                                        <?php if (!empty($availUnits)): ?>
                                            <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline-flex align-items-center gap-1">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="offer">
                                                <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                                <select name="id_unit" class="form-select form-select-sm" style="width: auto;" required aria-label="Pilih unit">
                                                    <?php foreach ($availUnits as $u): ?>
                                                        <option value="<?= e((int) $u['id_unit']) ?>"><?= e($u['kode_unit']) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <button type="submit" class="btn btn-info btn-sm text-dark">
                                                    <i class="bi bi-hand-index-thumb me-1"></i>Tawarkan
                                                </button>
                                            </form>
                                        <?php else: ?>
                                            <span class="badge rounded-pill badge-soft-secondary">Belum ada unit tersedia</span>
                                        <?php endif; ?>

                                        <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="skip">
                                            <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                            <button type="submit" class="btn btn-outline-warning btn-sm">Lewati</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge rounded-pill badge-soft-secondary">Menunggu giliran FIFO</span>
                                    <?php endif; ?>
                                <?php elseif ($status === 'Ditawarkan'): ?>
                                    <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="accept">
                                        <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                        <button type="submit" class="btn btn-success btn-sm">
                                            <i class="bi bi-check-lg me-1"></i>Terima
                                        </button>
                                    </form>
                                    <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="skip">
                                        <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                        <button type="submit" class="btn btn-outline-warning btn-sm">Lewati</button>
                                    </form>
                                <?php elseif ($status === 'Diterima'): ?>
                                    <a href="<?= e(url('modules/sesi/create.php?antrian_id=' . $idAntrian)) ?>" class="btn btn-primary btn-sm">
                                        <i class="bi bi-play-circle me-1"></i>Lanjut Buat Sesi
                                    </a>
                                    <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="skip">
                                        <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                        <button type="submit" class="btn btn-outline-warning btn-sm">Lewati</button>
                                    </form>
                                <?php endif; ?>

                                <form method="post" action="<?= e(url('modules/antrian/action.php')) ?>" class="d-inline" data-confirm="Batalkan antrean atas nama <?= e($row['nama_panggilan']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel">
                                    <input type="hidden" name="id_antrian" value="<?= e($idAntrian) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">Batal</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-secondary"></i>Riwayat Antrean</h2>
        <span class="badge rounded-pill badge-soft-secondary"><?= e(count($historyQueues)) ?> data</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="app-table-head">
                <tr>
                    <th style="width: 70px;">ID</th>
                    <th>Konsol</th>
                    <th>Nama Panggilan</th>
                    <th>Waktu Masuk</th>
                    <th>Status</th>
                    <th>Unit</th>
                    <th>Sesi Terkait</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($historyQueues)): ?>
                <tr>
                    <td colspan="7" class="text-center text-secondary py-4">Belum ada riwayat antrean.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($historyQueues as $row): ?>
                    <?php
                    $status = $row['status_antrian'];
                    $badgeClass = $status === 'Selesai'
                        ? 'text-bg-success'
                        : ($status === 'Dilewati' ? 'text-bg-secondary' : 'text-bg-danger');
                    ?>
                    <tr>
                        <td class="text-secondary">#<?= e((int) $row['id_antrian']) ?></td>
                        <td><span class="badge text-bg-secondary"><?= e($row['nama_jenis']) ?></span></td>
                        <td class="fw-semibold"><?= e($row['nama_panggilan']) ?></td>
                        <td class="small"><?= e(format_datetime($row['waktu_masuk'])) ?></td>
                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($status) ?></span></td>
                        <td><?= !empty($row['kode_unit']) ? e($row['kode_unit']) : '<span class="text-secondary">-</span>' ?></td>
                        <td>
                            <?php if (!empty($row['id_sesi'])): ?>
                                <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $row['id_sesi'])) ?>" class="btn btn-outline-primary btn-sm">
                                    Sesi #<?= e((int) $row['id_sesi']) ?>
                                </a>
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

<?php require __DIR__ . '/../../includes/footer.php'; ?>