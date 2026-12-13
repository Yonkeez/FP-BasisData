<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$q = trim((string) ($_GET['q'] ?? ''));

$sql = 'SELECT
            p.id_pelanggan,
            p.nama_panggilan,
            COUNT(sp.id_sesi_pelanggan) AS jumlah_sesi
        FROM Pelanggan p
        LEFT JOIN Sesi_Pelanggan sp ON p.id_pelanggan = sp.id_pelanggan';
$params = [];
if ($q !== '') {
    $sql .= ' WHERE p.nama_panggilan LIKE :q';
    $params['q'] = '%' . $q . '%';
}
$sql .= ' GROUP BY p.id_pelanggan, p.nama_panggilan
          ORDER BY p.nama_panggilan ASC, p.id_pelanggan ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$customers = $stmt->fetchAll();

$pageTitle = 'Data Pelanggan';
$activeMenu = 'pelanggan';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Data Pelanggan</h1>
        <p class="text-secondary small mb-0">Identitas pelanggan menggunakan nama panggilan (tanpa akun login).</p>
    </div>
    <a href="<?= e(url('modules/pelanggan/form.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Tambah Pelanggan
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/pelanggan/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="q" class="form-label small text-secondary mb-1">Cari Nama Panggilan</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Masukkan nama panggilan...">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-search me-1"></i>Cari
                </button>
                <?php if ($q !== ''): ?>
                    <a href="<?= e(url('modules/pelanggan/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                    <th style="width: 80px;">ID</th>
                    <th>Nama Panggilan</th>
                    <th style="width: 160px;">Keterlibatan Sesi</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($customers)): ?>
                <tr>
                    <td colspan="4" class="text-center text-secondary py-4">Tidak ada data pelanggan yang sesuai.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td class="text-secondary"><?= e($c['id_pelanggan']) ?></td>
                        <td class="fw-semibold"><?= e($c['nama_panggilan']) ?></td>
                        <td><span class="badge rounded-pill badge-soft-secondary"><?= e((int) $c['jumlah_sesi']) ?> sesi</span></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/pelanggan/form.php?id=' . (int) $c['id_pelanggan'])) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-pencil"></i> Ubah
                            </a>
                            <form method="post" action="<?= e(url('modules/pelanggan/action.php')) ?>" class="d-inline" data-confirm="Hapus pelanggan <?= e($c['nama_panggilan']) ?>?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id_pelanggan" value="<?= e((int) $c['id_pelanggan']) ?>">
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