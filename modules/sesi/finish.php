<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id <= 0) {
    set_flash('danger', 'ID sesi tidak valid.');
    redirect('modules/sesi/index.php');
}

$stmt = $pdo->prepare(
    "SELECT
        s.id_sesi,
        s.waktu_mulai,
        s.waktu_rencana_selesai,
        s.durasi_awal,
        s.total_biaya,
        s.status_sesi,
        u.kode_unit,
        jk.nama_jenis,
        GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan
     FROM Sesi s
     JOIN Unit_PS u ON s.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
     JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan
     WHERE s.id_sesi = :id
     GROUP BY
        s.id_sesi, s.waktu_mulai, s.waktu_rencana_selesai, s.durasi_awal,
        s.total_biaya, s.status_sesi, u.kode_unit, jk.nama_jenis
     LIMIT 1"
);
$stmt->execute(['id' => $id]);
$sesi = $stmt->fetch();

if (!$sesi) {
    set_flash('danger', 'Data sesi tidak ditemukan.');
    redirect('modules/sesi/index.php');
}

if ($sesi['status_sesi'] !== 'Aktif') {
    set_flash('danger', 'Sesi ini sudah selesai.');
    redirect('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi']);
}

$stmtPay = $pdo->prepare(
    'SELECT COUNT(*) AS jumlah_pembayaran, COALESCE(SUM(jumlah_bayar), 0) AS total_dibayar
     FROM Pembayaran
     WHERE id_sesi = :id'
);
$stmtPay->execute(['id' => $id]);
$payInfo = $stmtPay->fetch() ?: ['jumlah_pembayaran' => 0, 'total_dibayar' => 0];

$pageTitle = 'Selesaikan Sesi #' . (int) $sesi['id_sesi'];
$activeMenu = 'sesi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Selesaikan Sesi #<?= e((int) $sesi['id_sesi']) ?></h1>
        <p class="text-secondary small mb-0">Menutup sesi akan mencatat waktu selesai aktual dan memperbarui status unit.</p>
    </div>
    <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi'])) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Detail
    </a>
</div>

<div class="card border-0 shadow-sm" style="max-width: 660px;">
    <div class="card-body p-4">
        <dl class="row mb-4">
            <dt class="col-sm-5 text-secondary">Unit PS</dt>
            <dd class="col-sm-7 fw-semibold"><?= e($sesi['kode_unit']) ?> (<?= e($sesi['nama_jenis']) ?>)</dd>

            <dt class="col-sm-5 text-secondary">Pelanggan</dt>
            <dd class="col-sm-7"><?= e($sesi['daftar_pelanggan']) ?></dd>

            <dt class="col-sm-5 text-secondary">Waktu Mulai</dt>
            <dd class="col-sm-7"><?= e(format_datetime($sesi['waktu_mulai'])) ?></dd>

            <dt class="col-sm-5 text-secondary">Rencana Selesai</dt>
            <dd class="col-sm-7"><?= e(format_datetime($sesi['waktu_rencana_selesai'])) ?></dd>

            <dt class="col-sm-5 text-secondary">Total Biaya Sesi</dt>
            <dd class="col-sm-7 fw-bold"><?= e(format_rupiah($sesi['total_biaya'])) ?></dd>

            <dt class="col-sm-5 text-secondary">Total Dibayar</dt>
            <dd class="col-sm-7 fw-bold text-success mb-0">
                <?= e(format_rupiah($payInfo['total_dibayar'])) ?>
                <span class="small fw-normal text-secondary">(<?= e((int) $payInfo['jumlah_pembayaran']) ?> transaksi)</span>
            </dd>
        </dl>

        <hr>

        <form method="post" action="<?= e(url('modules/sesi/action.php')) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="finish">
            <input type="hidden" name="id_sesi" value="<?= e((int) $sesi['id_sesi']) ?>">

            <?php if (has_role(['Admin'])): ?>
                <div class="mb-4">
                    <label class="form-label fw-semibold">Status Unit Setelah Sesi Berakhir <span class="text-danger">*</span></label>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="status_unit_akhir" id="statusTersedia" value="Tersedia" checked>
                        <label class="form-check-label" for="statusTersedia">
                            <strong>Tersedia</strong> — Unit siap disewakan ke pelanggan berikutnya.
                        </label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="status_unit_akhir" id="statusMaintenance" value="Maintenance">
                        <label class="form-check-label" for="statusMaintenance">
                            <strong>Maintenance</strong> — Unit perlu pemeriksaan atau perbaikan terlebih dahulu.
                        </label>
                    </div>
                </div>
            <?php else: ?>
                <input type="hidden" name="status_unit_akhir" value="Tersedia">
                <div class="alert alert-info small mb-4">
                    Status unit akan otomatis kembali menjadi <strong>Tersedia</strong> setelah sesi diselesaikan.
                </div>
            <?php endif; ?>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-success">
                    <i class="bi bi-check-circle me-1"></i>Selesaikan Sesi Sekarang
                </button>
                <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi'])) ?>" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>