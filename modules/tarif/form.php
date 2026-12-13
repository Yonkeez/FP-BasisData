<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$isEdit = ($id !== false && $id !== null && $id > 0);

$data = [
    'id_tarif'      => 0,
    'id_jenis'      => $jenisList[0]['id_jenis'] ?? 0,
    'harga_per_jam' => '',
    'berlaku_mulai' => date('Y-m-d'),
];

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id_tarif, id_jenis, harga_per_jam, berlaku_mulai FROM Tarif WHERE id_tarif = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data tarif tidak ditemukan.');
        redirect('modules/tarif/index.php');
    }
    $data = $row;
}

$pageTitle = $isEdit ? 'Ubah Tarif' : 'Tambah Tarif';
$activeMenu = 'tarif';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-0">Atur tarif per jam penuh untuk jenis konsol tertentu.</p>
    </div>
    <a href="<?= e(url('modules/tarif/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<?php if (empty($jenisList)): ?>
    <div class="alert alert-warning">
        Belum ada data Jenis Konsol. Tambahkan Jenis Konsol terlebih dahulu sebelum membuat Tarif.
    </div>
<?php else: ?>
<div class="card border-0 shadow-sm" style="max-width: 560px;">
    <div class="card-body p-4">
        <form method="post" action="<?= e(url('modules/tarif/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_tarif" value="<?= e((int) $data['id_tarif']) ?>">
            <?php endif; ?>

            <div class="mb-3">
                <label for="id_jenis" class="form-label">Jenis Konsol <span class="text-danger">*</span></label>
                <select class="form-select" id="id_jenis" name="id_jenis" required>
                    <?php foreach ($jenisList as $jk): ?>
                        <option value="<?= e((int) $jk['id_jenis']) ?>" <?= (int) $data['id_jenis'] === (int) $jk['id_jenis'] ? 'selected' : '' ?>>
                            <?= e($jk['nama_jenis']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="harga_per_jam" class="form-label">Harga per Jam (Rp) <span class="text-danger">*</span></label>
                <input type="number" class="form-control" id="harga_per_jam" name="harga_per_jam" min="1" step="any" required value="<?= e($data['harga_per_jam'] !== '' ? (string) (float) $data['harga_per_jam'] : '') ?>">
                <div class="form-text">Harus lebih besar dari 0.</div>
            </div>

            <div class="mb-4">
                <label for="berlaku_mulai" class="form-label">Berlaku Mulai <span class="text-danger">*</span></label>
                <input type="date" class="form-control" id="berlaku_mulai" name="berlaku_mulai" required value="<?= e($data['berlaku_mulai']) ?>">
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Simpan
                </button>
                <a href="<?= e(url('modules/tarif/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>