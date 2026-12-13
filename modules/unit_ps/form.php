<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

$pdo = get_db();
$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$isEdit = ($id !== false && $id !== null && $id > 0);

$data = [
    'id_unit'     => 0,
    'id_jenis'    => $jenisList[0]['id_jenis'] ?? 0,
    'kode_unit'   => '',
    'status_unit' => 'Tersedia',
];
$hasActiveSession = false;

if ($isEdit) {
    $stmt = $pdo->prepare('SELECT id_unit, id_jenis, kode_unit, status_unit FROM Unit_PS WHERE id_unit = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch();
    if (!$row) {
        set_flash('danger', 'Data unit PS tidak ditemukan.');
        redirect('modules/unit_ps/index.php');
    }
    $data = $row;

    $chkActive = $pdo->prepare("SELECT COUNT(*) FROM Sesi WHERE id_unit = :id AND status_sesi = 'Aktif'");
    $chkActive->execute(['id' => $id]);
    $hasActiveSession = ((int) $chkActive->fetchColumn()) > 0;
}

$pageTitle = $isEdit ? 'Ubah Unit PS' : 'Tambah Unit PS';
$activeMenu = 'unit_ps';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h1 class="h4 fw-bold mb-1"><?= e($pageTitle) ?></h1>
        <p class="text-secondary small mb-0">Kode unit bersifat unik (contoh: PS4-01, PS5-02).</p>
    </div>
    <a href="<?= e(url('modules/unit_ps/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<?php if (empty($jenisList)): ?>
    <div class="alert alert-warning">
        Belum ada data Jenis Konsol. Tambahkan Jenis Konsol terlebih dahulu sebelum menambah Unit PS.
    </div>
<?php else: ?>
<div class="card border-0 shadow-sm" style="max-width: 560px;">
    <div class="card-body p-4">
        <form method="post" action="<?= e(url('modules/unit_ps/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?>
                <input type="hidden" name="id_unit" value="<?= e((int) $data['id_unit']) ?>">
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
                <label for="kode_unit" class="form-label">Kode Unit <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="kode_unit" name="kode_unit" maxlength="20" required value="<?= e($data['kode_unit']) ?>">
                <div class="form-text">Maksimal 20 karakter.</div>
            </div>

            <div class="mb-4">
                <label for="status_unit" class="form-label">Status Unit <span class="text-danger">*</span></label>
                <?php if ($hasActiveSession): ?>
                    <input type="hidden" name="status_unit" value="Digunakan">
                    <select class="form-select" id="status_unit" disabled>
                        <option value="Digunakan" selected>Digunakan</option>
                    </select>
                    <div class="form-text text-primary">
                        Status terkunci menjadi Digunakan selama unit memiliki sesi rental aktif.
                    </div>
                <?php else: ?>
                    <select class="form-select" id="status_unit" name="status_unit" required>
                        <?php foreach (['Tersedia', 'Maintenance'] as $st): ?>
                            <option value="<?= e($st) ?>" <?= $data['status_unit'] === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Status Digunakan diatur otomatis oleh transaksi sesi rental.</div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1"></i>Simpan
                </button>
                <a href="<?= e(url('modules/unit_ps/index.php')) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>