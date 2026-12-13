<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$isAdmin = has_role(['Admin']);

$q = trim((string) ($_GET['q'] ?? ''));
$jenisFilter = filter_input(INPUT_GET, 'id_jenis', FILTER_VALIDATE_INT);
$jenisFilter = ($jenisFilter !== false && $jenisFilter !== null && $jenisFilter > 0) ? $jenisFilter : 0;
$statusFilter = trim((string) ($_GET['status_unit'] ?? ''));

$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

$where = [];
$params = [];

if ($q !== '') {
    $where[] = 'u.kode_unit LIKE :q';
    $params['q'] = '%' . $q . '%';
}
if ($jenisFilter > 0) {
    $where[] = 'u.id_jenis = :id_jenis';
    $params['id_jenis'] = $jenisFilter;
}
if (in_array($statusFilter, ['Tersedia', 'Digunakan', 'Maintenance'], true)) {
    $where[] = 'u.status_unit = :status_unit';
    $params['status_unit'] = $statusFilter;
} else {
    $statusFilter = '';
}

$sql = "SELECT
            u.id_unit,
            u.id_jenis,
            u.kode_unit,
            u.status_unit,
            jk.nama_jenis,
            EXISTS (
                SELECT 1 FROM Sesi s
                WHERE s.id_unit = u.id_unit AND s.status_sesi = 'Aktif'
            ) AS ada_sesi_aktif
        FROM Unit_PS u
        JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis";
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY jk.nama_jenis ASC, u.kode_unit ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$units = $stmt->fetchAll();

$pageTitle = 'Data Unit PS';
$activeMenu = 'unit_ps';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Data Unit PlayStation</h1>
        <p class="text-secondary small mb-0">Daftar unit fisik PlayStation beserta jenis konsol dan status ketersediaan.</p>
    </div>
    <?php if ($isAdmin): ?>
        <a href="<?= e(url('modules/unit_ps/form.php')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Tambah Unit PS
        </a>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/unit_ps/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small text-secondary mb-1">Cari Kode Unit</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Contoh: PS4-01...">
            </div>
            <div class="col-md-3">
                <label for="id_jenis" class="form-label small text-secondary mb-1">Jenis Konsol</label>
                <select class="form-select form-select-sm" id="id_jenis" name="id_jenis">
                    <option value="">Semua Jenis</option>
                    <?php foreach ($jenisList as $jk): ?>
                        <option value="<?= e((int) $jk['id_jenis']) ?>" <?= $jenisFilter === (int) $jk['id_jenis'] ? 'selected' : '' ?>>
                            <?= e($jk['nama_jenis']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="status_unit" class="form-label small text-secondary mb-1">Status</label>
                <select class="form-select form-select-sm" id="status_unit" name="status_unit">
                    <option value="">Semua</option>
                    <?php foreach (['Tersedia', 'Digunakan', 'Maintenance'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $jenisFilter > 0 || $statusFilter !== ''): ?>
                    <a href="<?= e(url('modules/unit_ps/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="app-table-head">
                <tr>
                    <th style="width: 70px;">ID</th>
                    <th>Kode Unit</th>
                    <th>Jenis Konsol</th>
                    <th>Status Unit</th>
                    <th>Sesi Aktif</th>
                    <?php if ($isAdmin): ?>
                        <th class="text-end" style="width: 170px;">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($units)): ?>
                <tr>
                    <td colspan="<?= $isAdmin ? '6' : '5' ?>" class="text-center text-secondary py-4">Tidak ada data unit PS yang sesuai.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($units as $u): ?>
                    <?php
                    $statusBadge = $u['status_unit'] === 'Tersedia'
                        ? 'text-bg-success'
                        : ($u['status_unit'] === 'Digunakan' ? 'text-bg-primary' : 'text-bg-warning');
                    $hasActive = ((int) $u['ada_sesi_aktif']) > 0;
                    ?>
                    <tr>
                        <td class="text-secondary"><?= e($u['id_unit']) ?></td>
                        <td class="fw-semibold"><?= e($u['kode_unit']) ?></td>
                        <td><span class="badge text-bg-secondary"><?= e($u['nama_jenis']) ?></span></td>
                        <td><span class="badge <?= e($statusBadge) ?>"><?= e($u['status_unit']) ?></span></td>
                        <td>
                            <?php if ($hasActive): ?>
                                <span class="badge text-bg-light border text-primary">Sedang dipakai sesi</span>
                            <?php else: ?>
                                <span class="text-secondary small">-</span>
                            <?php endif; ?>
                        </td>
                        <?php if ($isAdmin): ?>
                            <td class="text-end">
                                <a href="<?= e(url('modules/unit_ps/form.php?id=' . (int) $u['id_unit'])) ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-pencil"></i> Ubah
                                </a>
                                <form method="post" action="<?= e(url('modules/unit_ps/action.php')) ?>" class="d-inline" data-confirm="Hapus unit <?= e($u['kode_unit']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_unit" value="<?= e((int) $u['id_unit']) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>