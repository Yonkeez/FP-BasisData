<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$me = current_user();

$q = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? ''));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(nama_pengguna LIKE :q1 OR username LIKE :q2)';
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = '%' . $q . '%';
}

if (in_array($roleFilter, ['Admin', 'Pegawai', 'Pemilik'], true)) {
    $where[] = 'role = :role';
    $params['role'] = $roleFilter;
} else {
    $roleFilter = '';
}

$sql = 'SELECT id_pengguna, nama_pengguna, username, role, no_telepon FROM Pengguna';
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY id_pengguna ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$pageTitle = 'Data Pengguna';
$activeMenu = 'pengguna';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Data Pengguna</h1>
        <p class="text-secondary small mb-0">Kelola akun Admin, Pegawai, dan Pemilik.</p>
    </div>
    <a href="<?= e(url('modules/pengguna/form.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Tambah Pengguna
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/pengguna/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-5">
                <label for="q" class="form-label small text-secondary mb-1">Cari Nama / Username</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Masukkan nama atau username...">
            </div>
            <div class="col-md-3">
                <label for="role" class="form-label small text-secondary mb-1">Role</label>
                <select class="form-select form-select-sm" id="role" name="role">
                    <option value="">Semua Role</option>
                    <?php foreach (['Admin', 'Pegawai', 'Pemilik'] as $r): ?>
                        <option value="<?= e($r) ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $roleFilter !== ''): ?>
                    <a href="<?= e(url('modules/pengguna/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                    <th>Nama Pengguna</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>No. Telepon</th>
                    <th class="text-end" style="width: 170px;">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($users)): ?>
                <tr>
                    <td colspan="6" class="text-center text-secondary py-4">Tidak ada data pengguna yang sesuai.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($users as $u): ?>
                    <?php
                    $badgeClass = $u['role'] === 'Admin'
                        ? 'text-bg-primary'
                        : ($u['role'] === 'Pegawai' ? 'text-bg-success' : 'text-bg-info');
                    $isSelf = ((int) $u['id_pengguna'] === (int) $me['id_pengguna']);
                    ?>
                    <tr>
                        <td class="text-secondary"><?= e($u['id_pengguna']) ?></td>
                        <td class="fw-semibold">
                            <?= e($u['nama_pengguna']) ?>
                            <?php if ($isSelf): ?>
                                <span class="badge rounded-pill badge-soft-secondary ms-1">Anda</span>
                            <?php endif; ?>
                        </td>
                        <td><code><?= e($u['username']) ?></code></td>
                        <td><span class="badge <?= e($badgeClass) ?>"><?= e($u['role']) ?></span></td>
                        <td><?= $u['no_telepon'] !== null && $u['no_telepon'] !== '' ? e($u['no_telepon']) : '<span class="text-secondary">-</span>' ?></td>
                        <td class="text-end">
                            <a href="<?= e(url('modules/pengguna/form.php?id=' . (int) $u['id_pengguna'])) ?>" class="btn btn-outline-secondary btn-sm">
                                <i class="bi bi-pencil"></i> Ubah
                            </a>
                            <?php if ($isSelf): ?>
                                <button type="button" class="btn btn-outline-danger btn-sm" disabled title="Tidak dapat menghapus akun sendiri">
                                    <i class="bi bi-trash"></i>
                                </button>
                            <?php else: ?>
                                <form method="post" action="<?= e(url('modules/pengguna/action.php')) ?>" class="d-inline" data-confirm="Hapus pengguna <?= e($u['nama_pengguna']) ?>?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_pengguna" value="<?= e((int) $u['id_pengguna']) ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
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