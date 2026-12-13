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
        t.harga_per_jam,
        GROUP_CONCAT(p.nama_panggilan ORDER BY sp.id_sesi_pelanggan SEPARATOR ', ') AS daftar_pelanggan
     FROM Sesi s
     JOIN Unit_PS u ON s.id_unit = u.id_unit
     JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
     JOIN Tarif t ON s.id_tarif = t.id_tarif
     JOIN Sesi_Pelanggan sp ON s.id_sesi = sp.id_sesi
     JOIN Pelanggan p ON sp.id_pelanggan = p.id_pelanggan
     WHERE s.id_sesi = :id
     GROUP BY
        s.id_sesi, s.waktu_mulai, s.waktu_rencana_selesai, s.durasi_awal,
        s.total_biaya, s.status_sesi, u.kode_unit, jk.nama_jenis, t.harga_per_jam
     LIMIT 1"
);
$stmt->execute(['id' => $id]);
$sesi = $stmt->fetch();

if (!$sesi) {
    set_flash('danger', 'Data sesi tidak ditemukan.');
    redirect('modules/sesi/index.php');
}

if ($sesi['status_sesi'] !== 'Aktif') {
    set_flash('danger', 'Perpanjangan hanya dapat dilakukan pada sesi yang masih aktif.');
    redirect('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi']);
}

$pageTitle = 'Perpanjang Sesi #' . (int) $sesi['id_sesi'];
$activeMenu = 'sesi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Perpanjang Sesi #<?= e((int) $sesi['id_sesi']) ?></h1>
        <p class="text-secondary small mb-0">Pembayaran perpanjangan dicatat di muka menggunakan tarif yang melekat pada sesi.</p>
    </div>
    <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi'])) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali ke Detail
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header app-card-header py-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Ringkasan Sesi Saat Ini</h2>
            </div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5 text-secondary">Unit</dt>
                    <dd class="col-sm-7 fw-semibold"><?= e($sesi['kode_unit']) ?> (<?= e($sesi['nama_jenis']) ?>)</dd>

                    <dt class="col-sm-5 text-secondary">Pelanggan</dt>
                    <dd class="col-sm-7"><?= e($sesi['daftar_pelanggan']) ?></dd>

                    <dt class="col-sm-5 text-secondary">Tarif Sesi</dt>
                    <dd class="col-sm-7"><?= e(format_rupiah($sesi['harga_per_jam'])) ?> / jam</dd>

                    <dt class="col-sm-5 text-secondary">Rencana Selesai</dt>
                    <dd class="col-sm-7"><?= e(format_datetime($sesi['waktu_rencana_selesai'])) ?></dd>

                    <dt class="col-sm-5 text-secondary">Total Biaya Saat Ini</dt>
                    <dd class="col-sm-7 fw-bold mb-0"><?= e(format_rupiah($sesi['total_biaya'])) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card border-0 shadow-sm">
            <div class="card-header app-card-header py-3">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-plus-circle me-2 text-info"></i>Form Perpanjangan</h2>
            </div>
            <div class="card-body p-4">
                <form method="post" action="<?= e(url('modules/sesi/action.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="extend">
                    <input type="hidden" name="id_sesi" value="<?= e((int) $sesi['id_sesi']) ?>">

                    <div class="mb-3">
                        <label for="durasi_tambahan" class="form-label">Durasi Tambahan (Jam Penuh) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="durasi_tambahan" name="durasi_tambahan" min="1" max="24" step="1" value="1" required>
                    </div>

                    <div class="mb-3">
                        <label for="metode_pembayaran" class="form-label">Metode Pembayaran <span class="text-danger">*</span></label>
                        <select class="form-select" id="metode_pembayaran" name="metode_pembayaran" required>
                            <option value="Tunai">Tunai</option>
                            <option value="QRIS">QRIS</option>
                            <option value="Transfer">Transfer</option>
                        </select>
                    </div>

                    <div class="bg-body-tertiary border rounded p-3 mb-4">
                        <div class="d-flex justify-content-between mb-1">
                            <span class="text-secondary small">Biaya Tambahan</span>
                            <span class="fw-bold text-primary" id="previewTambahan"><?= e(format_rupiah($sesi['harga_per_jam'])) ?></span>
                        </div>
                        <div class="d-flex justify-content-between">
                            <span class="text-secondary small">Proyeksi Total Biaya Sesi</span>
                            <span class="fw-bold" id="previewTotal"><?= e(format_rupiah((float) $sesi['total_biaya'] + (float) $sesi['harga_per_jam'])) ?></span>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-check2-circle me-1"></i>Bayar &amp; Perpanjang
                        </button>
                        <a href="<?= e(url('modules/sesi/detail.php?id=' . (int) $sesi['id_sesi'])) ?>" class="btn btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const durasiEl = document.getElementById('durasi_tambahan');
    const previewTambahan = document.getElementById('previewTambahan');
    const previewTotal = document.getElementById('previewTotal');
    const hargaPerJam = <?= json_encode((float) $sesi['harga_per_jam']) ?>;
    const biayaSaatIni = <?= json_encode((float) $sesi['total_biaya']) ?>;

    function fmt(n) {
        return 'Rp ' + Math.round(n).toLocaleString('id-ID');
    }

    function updatePreview() {
        const jam = Math.max(1, parseInt(durasiEl.value || '1', 10) || 1);
        const tambahan = jam * hargaPerJam;
        previewTambahan.textContent = fmt(tambahan);
        previewTotal.textContent = fmt(biayaSaatIni + tambahan);
    }

    durasiEl.addEventListener('input', updatePreview);
    updatePreview();
});
</script>

<?php require __DIR__ . '/../../includes/footer.php'; ?>