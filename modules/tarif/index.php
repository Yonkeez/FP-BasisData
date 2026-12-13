<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$isAdmin = has_role(['Admin']);
$jenisFilter = filter_input(INPUT_GET, 'id_jenis', FILTER_VALIDATE_INT);
$jenisFilter = ($jenisFilter !== false && $jenisFilter !== null && $jenisFilter > 0) ? $jenisFilter : 0;

$jenisList = $pdo->query('SELECT id_jenis, nama_jenis FROM Jenis_Konsol ORDER BY nama_jenis ASC')->fetchAll();

$sql = 'SELECT
            t.id_tarif,
            t.id_jenis,
            jk.nama_jenis,
            t.harga_per_jam,
            t.berlaku_mulai,
            COUNT(s.id_sesi) AS jumlah_sesi
        FROM Tarif t
        JOIN Jenis_Konsol jk ON t.id_jenis = jk.id_jenis
        LEFT JOIN Sesi s ON t.id_tarif = s.id_tarif';
$params = [];
if ($jenisFilter > 0) {
    $sql .= ' WHERE t.id_jenis = :id_jenis';
    $params['id_jenis'] = $jenisFilter;
}
$sql .= ' GROUP BY t.id_tarif, t.id_jenis, jk.nama_jenis, t.harga_per_jam, t.berlaku_mulai
          ORDER BY jk.nama_jenis ASC, t.berlaku_mulai DESC, t.id_tarif DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$tariffs = $stmt->fetchAll();

$pageTitle = 'Data Tarif';
$activeMenu = 'tarif';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Data Tarif Sewa</h1>
        <p class="text-secondary small mb-0">Daftar tarif per jam berdasarkan jenis konsol dan tanggal berlaku.</p>
    </div>
    <?php if ($isAdmin): ?>
        <a href="<?= e(url('modules/tarif/form.php')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i>Tambah Tarif
        </a>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/tarif/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="id_jenis" class="form-label small text-secondary mb-1">Filter Jenis Konsol</label>
                <select class="form-select form-select-sm" id="id_jenis" name="id_jenis">
                    <option value="">Semua Jenis Konsol</option>
                    <?php foreach ($jenisList as $jk): ?>
                        <option value="<?= e((int) $jk['id_jenis']) ?>" <?= $jenisFilter === (int) $jk['id_jenis'] ? 'selected' : '' ?>>
                            <?= e($jk['nama_jenis']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-funnel me-1"></i>Filter
                </button>
                <?php if ($jenisFilter > 0): ?>
                    <a href="<?= e(url('modules/tarif/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                    <th>Jenis Konsol</th>
                    <th>Harga per Jam</th>
                    <th>Berlaku Mulai</th>
                    <th>Dipakai di Sesi</th>
                    <?php if ($isAdmin): ?>
                        <th class="text-end" style="width: 170px;">Aksi</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($tariffs)): ?>
                <tr>
                    <td colspan="<?= $isAdmin ? '6' : '5' ?>" class="text-center text-secondary py-4">Tidak ada data tarif.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($tariffs as $t): ?>
                    <tr>
                        <td class="text-secondary"><?= e($t['id_tarif']) ?></td>
                        <td><span class="badge text-bg-secondary"><?= e($t['nama_jenis']) ?></span></td>
                        <td class="fw-semibold"><?= e(format_rupiah($t['harga_per_jam'])) ?></td>
                        <td><?= e(format_date($t['berlaku_mulai'])) ?></td>
                        <td><span class="badge rounded-pill badge-soft-secondary"><?= e((int) $t['jumlah_sesi']) ?> sesi</span></td>
                        <?php if ($isAdmin): ?>
                            <td class="text-end">
                                <a href="<?= e(url('modules/tarif/form.php?id=' . (int) $t['id_tarif'])) ?>" class="btn btn-outline-secondary btn-sm">
                                    <i class="bi bi-pencil"></i> Ubah
                                </a>
                                <form method="post" action="<?= e(url('modules/tarif/action.php')) ?>" class="d-inline" data-confirm="Hapus tarif <?= e($t['nama_jenis']) ?> (<?= e(format_rupiah($t['harga_per_jam'])) ?>)?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="id_tarif" value="<?= e((int) $t['id_tarif']) ?>">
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