<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$q = trim((string) ($_GET['q'] ?? ''));

$sql = 'SELECT
            jk.id_jenis,
            jk.nama_jenis,
            jk.keterangan,
            COUNT(u.id_unit) AS jumlah_unit
        FROM Jenis_Konsol jk
        LEFT JOIN Unit_PS u ON jk.id_jenis = u.id_jenis';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE (jk.nama_jenis LIKE :q1 OR jk.keterangan LIKE :q2)';
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = '%' . $q . '%';
}
$sql .= ' GROUP BY jk.id_jenis, jk.nama_jenis, jk.keterangan
          ORDER BY jk.nama_jenis ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$consoles = $stmt->fetchAll();

$pageTitle = 'Jenis Konsol';
$activeMenu = 'jenis_konsol';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Data Jenis Konsol</h1>
        <p class="text-secondary small mb-0">Kelola kategori konsol PlayStation beserta keterangannya.</p>
    </div>
    <a href="<?= e(url('modules/jenis_konsol/form.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Tambah Jenis Konsol
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/jenis_konsol/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small text-secondary mb-1">Cari Nama / Keterangan</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Contoh: PS4...">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-search me-1"></i>Cari
                </button>
                <?php if ($q !== ''): ?>
                    <a href="<?= e(url('modules/jenis_konsol/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                    <th style="width: 150px;">Nama Jenis</th>
                    <th>Keterangan</th>
                    <th style="width: 140px;">Jumlah Unit</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($consoles)): ?>
                <tr>
                    <td colspan="5" class="text-center text-secondary py-4">Tidak ada data jenis konsol.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($consoles as $jk): ?>
                    <tr>
                        <td class="text-secondary"><?= e($jk['id_jenis']) ?></td>
                        <td class="fw-semibold"><?= e($jk['nama_jenis']) ?></td>
                        <td><?= $jk['keterangan'] !== null && $jk['keterangan'] !== '' ? e($jk['keterangan']) : '<span class="text-secondary">-</span>' ?></td>
                        <td><span class="badge rounded-pill badge-soft-secondary"><?= e((int) $jk['jumlah_unit']) ?> unit</span></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/jenis_konsol/form.php?id=' . (int) $jk['id_jenis'])) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-pencil"></i> Ubah
                            </a>
                            <form method="post" action="<?= e(url('modules/jenis_konsol/action.php')) ?>" class="d-inline" data-confirm="Hapus jenis konsol <?= e($jk['nama_jenis']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id_jenis" value="<?= e((int) $jk['id_jenis']) ?>">
                                <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>