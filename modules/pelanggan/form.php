<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$isEdit = ($id !== false && $id !== null && $id > 0);

$data = [
    'id_pelanggan'   => 0,
    'nama_panggilan' => '',
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id_pelanggan, nama_panggilan FROM Pelanggan WHERE id_pelanggan = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data pelanggan tidak ditemukan.');
        redirect('modules/pelanggan/index.php');
    }
    $data = $row;
}

$pageTitle = $isEdit ? 'Ubah Pelanggan' : 'Tambah Pelanggan';
$activeMenu = 'pelanggan';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-0">Cukup catat nama panggilan pelanggan sesuai aturan sistem.</p>
    </div>
    <a href="<?= e(url('modules/pelanggan/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<div class="card border-0 shadow-sm" style="max-width: 520px;">
    <div class="card-body p-4">
        <form method="post" action="<?= e(url('modules/pelanggan/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_pelanggan" value="<?= e((int) $data['id_pelanggan']) ?>">
            <?php endif; ?>

            <div class="mb-4">
                <label for="nama_panggilan" class="form-label">Nama Panggilan <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="nama_panggilan" name="nama_panggilan" maxlength="50" required autofocus value="<?= e($data['nama_panggilan']) ?>">
                <div class="form-text">Maksimal 50 karakter.</div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Simpan
                </button>
                <a href="<?= e(url('modules/pelanggan/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>