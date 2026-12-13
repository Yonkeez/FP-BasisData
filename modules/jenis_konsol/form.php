<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$isEdit = ($id !== false && $id !== null && $id > 0);

$data = [
    'id_jenis'   => 0,
    'nama_jenis' => '',
    'keterangan' => '',
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id_jenis, nama_jenis, keterangan FROM Jenis_Konsol WHERE id_jenis = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data jenis konsol tidak ditemukan.');
        redirect('modules/jenis_konsol/index.php');
    }
    $data = $row;
}

$pageTitle = $isEdit ? 'Ubah Jenis Konsol' : 'Tambah Jenis Konsol';
$activeMenu = 'jenis_konsol';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-0">Nama jenis konsol bersifat unik (contoh: PS3, PS4, PS5).</p>
    </div>
    <a href="<?= e(url('modules/jenis_konsol/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<div class="card border-0 shadow-sm" style="max-width: 560px;">
    <div class="card-body p-4">
        <form method="post" action="<?= e(url('modules/jenis_konsol/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_jenis" value="<?= e((int) $data['id_jenis']) ?>">
            <?php endif; ?>

            <div class="mb-3">
                <label for="nama_jenis" class="form-label">Nama Jenis <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="nama_jenis" name="nama_jenis" maxlength="10" required value="<?= e($data['nama_jenis']) ?>">
                <div class="form-text">Maksimal 10 karakter.</div>
            </div>

            <div class="mb-4">
                <label for="keterangan" class="form-label">Keterangan <span class="text-secondary small">(Opsional)</span></label>
                <input type="text" class="form-control" id="keterangan" name="keterangan" maxlength="255" value="<?= e($data['keterangan'] ?? '') ?>">
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Simpan
                </button>
                <a href="<?= e(url('modules/jenis_konsol/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>