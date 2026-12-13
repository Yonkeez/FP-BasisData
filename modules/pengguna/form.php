<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$me = current_user();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$isEdit = ($id !== false && $id !== null && $id > 0);

$data = [
    'id_pengguna'   => 0,
    'nama_pengguna' => '',
    'username'      => '',
    'role'          => 'Pegawai',
    'no_telepon'    => '',
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id_pengguna, nama_pengguna, username, role, no_telepon FROM Pengguna WHERE id_pengguna = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data pengguna tidak ditemukan.');
        redirect('modules/pengguna/index.php');
    }
    $data = $row;
}

$isSelf = $isEdit && ((int) $data['id_pengguna'] === (int) $me['id_pengguna']);

$pageTitle = $isEdit ? 'Ubah Pengguna' : 'Tambah Pengguna';
$activeMenu = 'pengguna';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-0">Lengkapi informasi akun pengguna internal sistem.</p>
    </div>
    <a href="<?= e(url('modules/pengguna/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<div class="card border-0 shadow-sm" style="max-width: 640px;">
    <div class="card-body p-4">
        <form method="post" action="<?= e(url('modules/pengguna/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_pengguna" value="<?= e((int) $data['id_pengguna']) ?>">
            <?php endif; ?>

            <div class="mb-3">
                <label for="nama_pengguna" class="form-label">Nama Pengguna <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="nama_pengguna" name="nama_pengguna" maxlength="100" required value="<?= e($data['nama_pengguna']) ?>">
            </div>

            <div class="mb-3">
                <label for="username" class="form-label">Username <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="username" name="username" maxlength="50" required value="<?= e($data['username']) ?>">
            </div>

            <div class="mb-3">
                <label for="role" class="form-label">Role <span class="text-danger">*</span></label>
                <?php if ($isSelf): ?>
                    <input type="hidden" name="role" value="Admin">
                    <select class="form-select" id="role" disabled>
                        <option value="Admin" selected>Admin</option>
                    </select>
                    <div class="form-text">Role akun yang sedang aktif login tidak dapat diturunkan.</div>
                <?php else: ?>
                    <select class="form-select" id="role" name="role" required>
                        <?php foreach (['Admin', 'Pegawai', 'Pemilik'] as $r): ?>
                            <option value="<?= e($r) ?>" <?= $data['role'] === $r ? 'selected' : '' ?>><?= e($r) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php endif; ?>
            </div>

            <div class="mb-3">
                <label for="no_telepon" class="form-label">No. Telepon <span class="text-secondary small">(Opsional)</span></label>
                <input type="text" class="form-control" id="no_telepon" name="no_telepon" maxlength="20" value="<?= e($data['no_telepon'] ?? '') ?>">
            </div>

            <div class="mb-4">
                <label for="password" class="form-label">
                    Password
                    <?php if ($isEdit): ?>
                        <span class="text-secondary small">(Kosongkan jika tidak ingin mengubah)</span>
                    <?php else: ?>
                        <span class="text-danger">*</span>
                    <?php endif; ?>
                </label>
                <input type="password" class="form-control" id="password" name="password" minlength="6" <?= $isEdit ? '' : 'required' ?> autocomplete="new-password">
                <div class="form-text">Minimal 6 karakter. Disimpan aman dengan hash bcrypt.</div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Simpan
                </button>
                <a href="<?= e(url('modules/pengguna/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>