<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();

$q = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status_sesi'] ?? ''));
$tanggalFilter = trim((string) ($_GET['tanggal'] ?? ''));

$where = [];
$params = [];

if ($q !== '') {
    $where[] = '(u.kode_unit LIKE :q1 OR CAST(s.id_sesi AS CHAR) = :q2 OR EXISTS (
        SELECT 1
        FROM Sesi_Pelanggan sp2
        JOIN Pelanggan p2 ON sp2.id_pelanggan = p2.id_pelanggan
        WHERE sp2.id_sesi = s.id_sesi AND p2.nama_panggilan LIKE :q3
    ))';
    $params['q1'] = '%' . $q . '%';
    $params['q2'] = $q;
    $params['q3'] = '%' . $q . '%';
}

if (in_array($statusFilter, ['Aktif', 'Selesai'], true)) {
    $where[] = 's.status_sesi = :status_sesi';
    $params['status_sesi'] = $statusFilter;
} else {
    $statusFilter = '';
}

if ($tanggalFilter !== '') {
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $tanggalFilter);
    if ($dt !== false && $dt->format('Y-m-d') === $tanggalFilter) {
        $where[] = 'DATE(s.waktu_mulai) = :tanggal';
        $params['tanggal'] = $tanggalFilter;
    } else {
        $tanggalFilter = '';
    }
}

$sql = "SELECT
            s.id_sesi,
            u.kode_unit,
            jk.nama_jenis,
            GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan,
            COALESCE(pg.nama_pengguna, '-') AS pegawai_pencatat,
            s.waktu_mulai,
            s.waktu_rencana_selesai,
            s.waktu_selesai,
            s.durasi_awal,
            s.total_biaya,
            s.status_sesi
        FROM Sesi s
        JOIN Unit_PS u ON s.id_unit = u.id_unit
        JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
        LEFT JOIN Pembayaran pb ON pb.id_sesi = s.id_sesi AND pb.jenis_pembayaran = 'Awal'
        LEFT JOIN Pengguna pg ON pb.id_pengguna = pg.id_pengguna
        JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
        JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan";
if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= " GROUP BY
            s.id_sesi, u.kode_unit, jk.nama_jenis, pg.nama_pengguna,
            s.waktu_mulai, s.waktu_rencana_selesai, s.waktu_selesai,
            s.durasi_awal, s.total_biaya, s.status_sesi
          ORDER BY FIELD(s.status_sesi, 'Aktif', 'Selesai'), s.waktu_mulai DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sessions = $stmt->fetchAll();

$pageTitle = 'Sesi Rental';
$activeMenu = 'sesi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Sesi Rental PlayStation</h1>
        <p class="text-secondary small mb-0">Daftar transaksi sesi rental yang sedang aktif maupun sudah selesai.</p>
    </div>
    <a href="<?= e(url('modules/sesi/create.php')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg me-1"></i>Mulai Rental Baru
    </a>
</div>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <form method="get" action="<?= e(url('modules/sesi/index.php')) ?>" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label for="q" class="form-label small text-secondary mb-1">Cari ID Sesi / Kode Unit / Pelanggan</label>
                <input type="text" class="form-control form-control-sm" id="q" name="q" value="<?= e($q) ?>" placeholder="Contoh: PS4-01, Andi, atau ID...">
            </div>
            <div class="col-md-3">
                <label for="status_sesi" class="form-label small text-secondary mb-1">Status Sesi</label>
                <select class="form-select form-select-sm" id="status_sesi" name="status_sesi">
                    <option value="">Semua Status</option>
                    <?php foreach (['Aktif', 'Selesai'] as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label for="tanggal" class="form-label small text-secondary mb-1">Tanggal Mulai</label>
                <input type="date" class="form-control form-control-sm" id="tanggal" name="tanggal" value="<?= e($tanggalFilter) ?>">
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-search me-1"></i>Filter
                </button>
                <?php if ($q !== '' || $statusFilter !== '' || $tanggalFilter !== ''): ?>
                    <a href="<?= e(url('modules/sesi/index.php')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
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
                    <th>Unit</th>
                    <th>Pelanggan</th>
                    <th>Waktu Mulai</th>
                    <th>Rencana Selesai</th>
                    <th>Durasi Awal</th>
                    <th class="text-end">Total Biaya</th>
                    <th>Status</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($sessions)): ?>
                <tr>
                    <td colspan="9" class="text-center text-secondary py-4">Tidak ada data sesi rental yang sesuai.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($sessions as $s): ?>
                    <?php
                    $badgeClass = $s['status_sesi'] === 'Aktif' ? 'badge-soft-primary' : 'badge-soft-secondary';
                    $timeInfo = get_session_time_status($s['waktu_rencana_selesai'], $s['status_sesi']);
                    ?>
                    <tr>
                        <td class="text-secondary tabular-nums">#<?= e($s['id_sesi']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= e($s['kode_unit']) ?></div>
                            <div class="small text-secondary"><?= e($s['nama_jenis']) ?></div>
                        </td>
                        <td>
                            <div><?= e($s['daftar_pelanggan']) ?></div>
                            <div class="small text-secondary">Pencatat: <?= e($s['pegawai_pencatat']) ?></div>
                        </td>
                        <td class="small tabular-nums"><?= e(format_datetime($s['waktu_mulai'])) ?></td>
                        <td class="small tabular-nums">
                            <div><?= e(format_datetime($s['waktu_rencana_selesai'])) ?></div>
                            <?php if ($timeInfo['label'] !== ''): ?>
                                <?php if ($timeInfo['is_overtime']): ?>
                                    <span class="badge rounded-pill badge-soft-danger mt-1">
                                        <i class="bi bi-exclamation-triangle me-1"></i><?= e($timeInfo['label']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="text-success small"><?= e($timeInfo['label']) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="tabular-nums"><?= e((int) $s['durasi_awal']) ?> jam</td>
                        <td class="text-end fw-semibold tabular-nums"><?= e(format_rupiah($s['total_biaya'])) ?></td>
                        <td><span class="badge rounded-pill <?= e($badgeClass) ?>"><?= e($s['status_sesi']) ?></span></td>
                        <td class="text-end text-nowrap">
                            <?php if ($s['status_sesi'] === 'Aktif'): ?>
                                <a href="<?= e(url('modules/sesi/extend.php?id=' . (int) $s['id_sesi'])) ?>" class="btn btn-outline-info btn-sm" title="Perpanjang">
                                    <i class="bi bi-plus-circle"></i> Perpanjang
                                </a>
                                <button
                                    type="button"
                                    class="btn btn-outline-success btn-sm"
                                    title="Selesaikan"
                                    data-bs-toggle="modal"
                                    data-bs-target="#finishSesiModal"
                                    data-id="<?= e((int) $s['id_sesi']) ?>"
                                    data-unit="<?= e($s['kode_unit']) ?> (<?= e($s['nama_jenis']) ?>)"
                                    data-pelanggan="<?= e($s['daftar_pelanggan']) ?>"
                                >
                                    <i class="bi bi-check-circle"></i> Selesai
                                </button>
                            <?php endif; ?>
                            <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $s['id_sesi'])) ?>" class="btn btn-outline-primary btn-sm">
                                <i class="bi bi-eye"></i> Detail
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="finishSesiModal" tabindex="-1" aria-labelledby="finishSesiModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="post" action="<?= e(url('modules/sesi/action.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="finish">
                <input type="hidden" name="id_sesi" id="finishModalIdSesi" value="">

                <div class="modal-header">
                    <h2 class="modal-title h6 fw-bold" id="finishSesiModalLabel">
                        <i class="bi bi-check-circle text-success me-2"></i>Konfirmasi Selesaikan Sesi <span id="finishModalSesiLabel"></span>
                    </h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Pastikan pelanggan sudah selesai bermain sebelum menutup sesi ini.
                    </p>
                    <div class="bg-body-tertiary border rounded p-3 mb-3 small">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-secondary">Unit PS</span>
                            <strong id="finishModalUnit">-</strong>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-secondary">Pelanggan</span>
                            <strong id="finishModalPelanggan">-</strong>
                        </div>
                    </div>

                    <?php if (has_role(['Admin'])): ?>
                        <label class="form-label small fw-semibold">Status Unit Setelah Selesai</label>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="radio" name="status_unit_akhir" id="idxStatusTersedia" value="Tersedia" checked>
                            <label class="form-check-label small" for="idxStatusTersedia">
                                <strong>Tersedia</strong> — Unit siap disewakan kembali.
                            </label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="status_unit_akhir" id="idxStatusMaintenance" value="Maintenance">
                            <label class="form-check-label small" for="idxStatusMaintenance">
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

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('finishSesiModal');
    if (!modalEl) return;
    modalEl.addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        if (!btn) return;
        document.getElementById('finishModalIdSesi').value = btn.getAttribute('data-id') || '';
        document.getElementById('finishModalSesiLabel').textContent = '#' + (btn.getAttribute('data-id') || '');
        document.getElementById('finishModalUnit').textContent = btn.getAttribute('data-unit') || '-';
        document.getElementById('finishModalPelanggan').textContent = btn.getAttribute('data-pelanggan') || '-';
    });
});
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>