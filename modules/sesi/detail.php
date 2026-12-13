<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($id === false || $id === null || $id <= 0) {
    set_flash('danger', 'ID sesi tidak valid.');
    redirect('modules/sesi/index.php');
}

$stmtSesi = $pdo->prepare(
    'SELECT
        s.id_sesi,
        s.id_unit,
        s.id_tarif,
        s.id_pengguna,
        s.waktu_mulai,
        s.waktu_rencana_selesai,
        s.waktu_selesai,
        s.durasi_awal,
        s.total_biaya,
        s.status_sesi,
        u.kode_unit,
        u.status_unit,
        jk.nama_jenis,
        t.harga_per_jam,
        t.berlaku_mulai,
        pg.nama_pengguna AS pegawai_sesi
     FROM Sesi s
     JOIN Unit_PS u ON s.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     JOIN Tarif t ON s.id_tarif = t.id_tarif
     JOIN Pengguna pg ON s.id_pengguna = pg.id_pengguna
     WHERE s.id_sesi = :id
     LIMIT 1'
);
$stmtSesi->execute(['id' => $id]);
$sesi = $stmtSesi->fetch();

if (!$sesi) {
    set_flash('danger', 'Data sesi tidak ditemukan.');
    redirect('modules/sesi/index.php');
}

$stmtCust = $pdo->prepare(
    'SELECT
        sp.id_sesi_pelanggan,
        p.id_pelanggan,
        p.nama_panggilan,
        pg.nama_pengguna AS pegawai_pencatat
     FROM Sesi_Pelanggan sp
     JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan
     JOIN Pengguna pg ON sp.id_pengguna = pg.id_pengguna
     WHERE sp.id_sesi = :id
     ORDER BY sp.id_sesi_pelanggan ASC'
);
$stmtCust->execute(['id' => $id]);
$customers = $stmtCust->fetchAll();

$stmtPay = $pdo->prepare(
    'SELECT
        pb.id_pembayaran,
        pb.tanggal_pembayaran,
        pb.jenis_pembayaran,
        pb.jumlah_bayar,
        pb.metode_pembayaran,
        pg.nama_pengguna AS pegawai_pencatat
     FROM Pembayaran pb
     JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna
     WHERE pb.id_sesi = :id
     ORDER BY pb.tanggal_pembayaran ASC, pb.id_pembayaran ASC'
);
$stmtPay->execute(['id' => $id]);
$payments = $stmtPay->fetchAll();

$totalDibayar = 0.0;
foreach ($payments as $pay) {
    $totalDibayar += (float) $pay['jumlah_bayar'];
}

$stmtExt = $pdo->prepare(
    'SELECT
        id_perpanjangan,
        durasi_tambahan,
        biaya_tambahan,
        waktu_perpanjangan
     FROM Perpanjangan
     WHERE id_sesi = :id
     ORDER BY waktu_perpanjangan ASC, id_perpanjangan ASC'
);
$stmtExt->execute(['id' => $id]);
$extensions = $stmtExt->fetchAll();

$totalTambahanJam = 0;
foreach ($extensions as $ext) {
    $totalTambahanJam += (int) $ext['durasi_tambahan'];
}

$stmtAntrian = $pdo->prepare(
    'SELECT a.id_antrian, a.nama_panggilan, a.waktu_masuk, a.status_antrian, jk.nama_jenis
     FROM Antrian a
     JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
     WHERE a.id_sesi = :id
     LIMIT 1'
);
$stmtAntrian->execute(['id' => $id]);
$antrian = $stmtAntrian->fetch();

$timeInfo = get_session_time_status($sesi['waktu_rencana_selesai'], $sesi['status_sesi']);

$pageTitle = 'Detail Sesi #' . (int) $sesi['id_sesi'];
$activeMenu = 'sesi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">
            Detail Sesi #<?= e((int) $sesi['id_sesi']) ?>
            <span class="badge <?= $sesi['status_sesi'] === 'Aktif' ? 'text-bg-primary' : 'text-bg-secondary' ?> ms-2">
                <?= e($sesi['status_sesi']) ?>
            </span>
        </h1>
        <p class="text-secondary small mb-0">
            Unit <?= e($sesi['kode_unit']) ?> (<?= e($sesi['nama_jenis']) ?>) &bull; Dicatat oleh <?= e($sesi['pegawai_sesi']) ?>
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($sesi['status_sesi'] === 'Aktif'): ?>
            <a href="<?= e(url('modules/sesi/extend.php?id=' . (int) $sesi['id_sesi'])) ?>" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-circle me-1"></i>Perpanjang Sesi
            </a>
            <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#finishSesiModal">
                <i class="bi bi-check-circle me-1"></i>Selesaikan Sesi
            </button>
        <?php endif; ?>
        <a href="<?= e(url('modules/sesi/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar Sesi
        </a>
    </div>
</div>

<?php if ($timeInfo['is_overtime']): ?>
    <div class="alert alert-warning d-flex align-items-center gap-2 small">
        <i class="bi bi-exclamation-triangle-fill fs-5"></i>
        <div>
            Sesi ini telah <strong><?= e($timeInfo['label']) ?></strong> dari waktu rencana selesai. Silakan klik <strong>Perpanjang Sesi</strong> jika pelanggan menambah jam atau <strong>Selesaikan Sesi</strong> jika sudah selesai.
        </div>
    </div>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Informasi Sesi</h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5 text-secondary">Unit PS</dt>
                    <dd class="col-sm-7 fw-semibold">
                        <?= e($sesi['kode_unit']) ?>
                        <span class="badge text-bg-secondary ms-1"><?= e($sesi['nama_jenis']) ?></span>
                        <span class="badge rounded-pill badge-soft-secondary ms-1"><?= e($sesi['status_unit']) ?></span>
                    </dd>

                    <dt class="col-sm-5 text-secondary">Tarif Dipakai</dt>
                    <dd class="col-sm-7">
                        <?= e(format_rupiah($sesi['harga_per_jam'])) ?> / jam
                        <span class="small text-secondary">(berlaku <?= e(format_date($sesi['berlaku_mulai'])) ?>)</span>
                    </dd>

                    <dt class="col-sm-5 text-secondary">Waktu Mulai</dt>
                    <dd class="col-sm-7"><?= e(format_datetime($sesi['waktu_mulai'])) ?></dd>

                    <dt class="col-sm-5 text-secondary">Rencana Selesai</dt>
                    <dd class="col-sm-7 tabular-nums">
                        <?= e(format_datetime($sesi['waktu_rencana_selesai'])) ?>
                        <?php if ($timeInfo['label'] !== ''): ?>
                            <?php if ($timeInfo['is_overtime']): ?>
                                <span class="badge rounded-pill badge-soft-danger ms-1"><?= e($timeInfo['label']) ?></span>
                            <?php else: ?>
                                <span class="badge rounded-pill badge-soft-success ms-1"><?= e($timeInfo['label']) ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-5 text-secondary">Waktu Selesai Aktual</dt>
                    <dd class="col-sm-7"><?= e(format_datetime($sesi['waktu_selesai'])) ?></dd>

                    <dt class="col-sm-5 text-secondary">Durasi Total</dt>
                    <dd class="col-sm-7">
                        <?= e((int) $sesi['durasi_awal'] + $totalTambahanJam) ?> jam
                        <span class="small text-secondary">(Awal: <?= e((int) $sesi['durasi_awal']) ?> jam<?php if ($totalTambahanJam > 0): ?>, Perpanjangan: +<?= e($totalTambahanJam) ?> jam<?php endif; ?>)</span>
                    </dd>

                    <dt class="col-sm-5 text-secondary">Total Biaya Sesi</dt>
                    <dd class="col-sm-7 fw-bold text-primary fs-5 mb-0"><?= e(format_rupiah($sesi['total_biaya'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>Pelanggan Terlibat</h2>
                <span class="badge rounded-pill badge-soft-secondary"><?= e(count($customers)) ?> pelanggan</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>#</th>
                            <th>Nama Panggilan</th>
                            <th>Dicatat Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="3" class="text-center text-danger py-3">Belum ada pelanggan tercatat.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customers as $idx => $c): ?>
                            <tr>
                                <td class="text-secondary"><?= e($idx + 1) ?></td>
                                <td class="fw-semibold"><?= e($c['nama_panggilan']) ?></td>
                                <td class="small text-secondary"><?= e($c['pegawai_pencatat']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($antrian): ?>
                <div class="card-footer app-card-header small text-secondary">
                    <i class="bi bi-list-ol me-1"></i>
                    Berasal dari Antrean #<?= e((int) $antrian['id_antrian']) ?> (<?= e($antrian['nama_panggilan']) ?> &bull; Status: <strong><?= e($antrian['status_antrian']) ?></strong>)
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-cash-coin me-2 text-success"></i>Riwayat Pembayaran</h2>
                <span class="fw-semibold text-success small">Total Dibayar: <?= e(format_rupiah($totalDibayar)) ?></span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>Waktu</th>
                            <th>Jenis</th>
                            <th>Metode</th>
                            <th>Pencatat</th>
                            <th class="text-end">Jumlah</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($payments)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-secondary py-3">Belum ada catatan pembayaran.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($payments as $pay): ?>
                            <tr>
                                <td class="small"><?= e(format_datetime($pay['tanggal_pembayaran'])) ?></td>
                                <td>
                                    <span class="badge <?= $pay['jenis_pembayaran'] === 'Awal' ? 'text-bg-success' : 'text-bg-info' ?>">
                                        <?= e($pay['jenis_pembayaran']) ?>
                                    </span>
                                </td>
                                <td><?= e($pay['metode_pembayaran']) ?></td>
                                <td class="small text-secondary"><?= e($pay['pegawai_pencatat']) ?></td>
                                <td class="text-end fw-semibold"><?= e(format_rupiah($pay['jumlah_bayar'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-info"></i>Riwayat Perpanjangan</h2>
                <span class="badge rounded-pill badge-soft-secondary"><?= e(count($extensions)) ?> kali</span>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="app-table-head">
                        <tr>
                            <th>Waktu</th>
                            <th>Tambahan</th>
                            <th class="text-end">Biaya</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($extensions)): ?>
                        <tr>
                            <td colspan="3" class="text-center text-secondary py-3">Belum ada perpanjangan pada sesi ini.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($extensions as $ext): ?>
                            <tr>
                                <td class="small"><?= e(format_datetime($ext['waktu_perpanjangan'])) ?></td>
                                <td>+<?= e((int) $ext['durasi_tambahan']) ?> jam</td>
                                <td class="text-end fw-semibold"><?= e(format_rupiah($ext['biaya_tambahan'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php if ($sesi['status_sesi'] === 'Aktif'): ?>
<div class="modal fade" id="finishSesiModal" tabindex="-1" aria-labelledby="finishSesiModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e(url('modules/sesi/action.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="finish">
                <input type="hidden" name="id_sesi" value="<?= e((int) $sesi['id_sesi']) ?>">

                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="finishSesiModalLabel">
                        <i class="bi bi-check-circle text-success me-2"></i>Konfirmasi Selesaikan Sesi #<?= e((int) $sesi['id_sesi']) ?>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Sesi akan ditutup dengan waktu selesai saat ini.
                    </p>
                    <div class="bg-body-tertiary border rounded p-3 mb-3 small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-secondary">Unit PS</span>
                            <strong><?= e($sesi['kode_unit']) ?> (<?= e($sesi['nama_jenis']) ?>)</strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-secondary">Total Biaya</span>
                            <strong><?= e(format_rupiah($sesi['total_biaya'])) ?></strong>
                        </div>
                    </div>

                    <?php if (has_role(['Admin'])): ?>
                        <label class="form-label small fw-semibold">Status Unit Setelah Selesai</label>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="radio" name="status_unit_akhir" id="detStatusTersedia" value="Tersedia" checked>
                            <label class="form-check-label small" for="detStatusTersedia">
                                <strong>Tersedia</strong> — Unit siap disewakan kembali.
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="status_unit_akhir" id="detStatusMaintenance" value="Maintenance">
                            <label class="form-check-label small" for="detStatusMaintenance">
                                <strong>Maintenance</strong> — Unit perlu pemeriksaan/perbaikan.
                            </label>
                        </div>
                    <?php else: ?>
                        <input type="hidden" name="status_unit_akhir" value="Tersedia">
                        <div class="small text-secondary">
                            <i class="bi bi-info-circle me-1"></i>Status unit akan otomatis kembali menjadi <strong>Tersedia</strong>.
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success btn-sm">
                        <i class="bi bi-check2-circle me-1"></i>Ya, Selesaikan Sesi
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>