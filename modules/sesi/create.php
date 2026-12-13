<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

$pdo = get_db();

$antrian = null;
$antrianIdParam = $_GET['antrian_id'] ?? null;
if ($antrianIdParam !== null && $antrianIdParam !== '') {
    $antrianId = filter_var($antrianIdParam, FILTER_VALIDATE_INT);
    if ($antrianId === false || $antrianId <= 0) {
        set_flash('danger', 'ID antrean tidak valid.');
        redirect('modules/antrian/index.php');
    }

    $stmtAnt = $pdo->prepare(
        'SELECT a.id_antrian, a.id_jenis, a.nama_panggilan, a.status_antrian, a.id_unit, a.id_sesi,
                jk.nama_jenis, u.kode_unit
         FROM Antrian a
         JOIN Jenis_Konsol jk ON a.id_jenis = jk.id_jenis
         LEFT JOIN Unit_PS u ON a.id_unit = u.id_unit
         WHERE a.id_antrian = :id
         LIMIT 1'
    );
    $stmtAnt->execute(['id' => (int) $antrianId]);
    $antrian = $stmtAnt->fetch();

    if (!$antrian || $antrian['status_antrian'] !== 'Diterima' || !empty($antrian['id_sesi']) || empty($antrian['id_unit'])) {
        set_flash('danger', 'Antrean harus berstatus Diterima dengan unit teralokasi sebelum membuat sesi.');
        redirect('modules/antrian/index.php');
    }
}

$curAntrianId = $antrian ? (int) $antrian['id_antrian'] : 0;

if ($antrian !== null) {
    $stmtUnits = $pdo->prepare(
        "SELECT u.id_unit, u.id_jenis, u.kode_unit, jk.nama_jenis
         FROM Unit_PS u
         JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
         WHERE u.id_unit = :id_unit
           AND u.status_unit = 'Tersedia'
           AND NOT EXISTS (
               SELECT 1 FROM Sesi s
               WHERE s.id_unit = u.id_unit AND s.status_sesi = 'Aktif'
           )"
    );
    $stmtUnits->execute(['id_unit' => (int) $antrian['id_unit']]);
    $units = $stmtUnits->fetchAll();
} else {
    $units = $pdo->query(
        "SELECT u.id_unit, u.id_jenis, u.kode_unit, jk.nama_jenis
         FROM Unit_PS u
         JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
         WHERE u.status_unit = 'Tersedia'
           AND NOT EXISTS (
               SELECT 1 FROM Sesi s
               WHERE s.id_unit = u.id_unit AND s.status_sesi = 'Aktif'
           )
           AND NOT EXISTS (
               SELECT 1 FROM Antrian a2
               WHERE a2.id_unit = u.id_unit AND a2.status_antrian IN ('Ditawarkan', 'Diterima')
           )
         ORDER BY jk.nama_jenis ASC, u.kode_unit ASC"
    )->fetchAll();
}

$tariffs = $pdo->query(
    'SELECT t.id_tarif, t.id_jenis, t.harga_per_jam, t.berlaku_mulai, jk.nama_jenis
     FROM Tarif t
     JOIN Jenis_Konsol jk ON t.id_jenis = jk.id_jenis
     ORDER BY jk.nama_jenis ASC, t.berlaku_mulai DESC, t.id_tarif DESC'
)->fetchAll();

$customers = $pdo->query(
    'SELECT id_pelanggan, nama_panggilan
     FROM Pelanggan
     ORDER BY nama_panggilan ASC, id_pelanggan ASC'
)->fetchAll();

$matchedCustomerId = 0;
if ($antrian !== null) {
    $targetName = mb_strtolower(trim((string) $antrian['nama_panggilan']));
    foreach ($customers as $c) {
        if (mb_strtolower(trim((string) $c['nama_panggilan'])) === $targetName) {
            $matchedCustomerId = (int) $c['id_pelanggan'];
            break;
        }
    }
}

$pageTitle = 'Mulai Rental Baru';
$activeMenu = 'sesi';
require __DIR__ . '/../../includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h4 fw-bold mb-1">Mulai Sesi Rental Baru</h1>
        <p class="text-secondary small mb-0">Pembayaran awal dicatat bersamaan dengan pembuatan sesi dan penguncian status unit.</p>
    </div>
    <a href="<?= e(url($antrian ? 'modules/antrian/index.php' : 'modules/sesi/index.php')) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-arrow-left me-1"></i>Kembali
    </a>
</div>

<?php if ($antrian !== null): ?>
    <div class="alert alert-info d-flex align-items-center gap-2">
        <i class="bi bi-list-ol fs-5"></i>
        <div>
            Melanjutkan dari <strong>Antrean #<?= e($curAntrianId) ?></strong> atas nama
            <strong><?= e($antrian['nama_panggilan']) ?></strong> (<?= e($antrian['nama_jenis']) ?> &bull; Unit <strong><?= e($antrian['kode_unit']) ?></strong>).
            Status antrean akan otomatis menjadi <strong>Selesai</strong> setelah pembayaran awal disimpan.
        </div>
    </div>
<?php endif; ?>

<?php if (empty($units)): ?>
    <div class="alert alert-warning">
        Saat ini tidak ada unit PS yang tersedia untuk disewa. <a href="<?= e(url('modules/antrian/index.php')) ?>" class="alert-link">Catat ke antrean FIFO</a> atau tunggu unit selesai digunakan.
    </div>
<?php elseif (empty($tariffs)): ?>
    <div class="alert alert-warning">
        Belum ada data tarif. Hubungi Admin untuk menambahkan tarif terlebih dahulu.
    </div>
<?php elseif (empty($customers) && $antrian === null): ?>
    <div class="alert alert-warning">
        Belum ada pelanggan terdaftar. <a href="<?= e(url('modules/pelanggan/form.php')) ?>" class="alert-link">Tambah pelanggan</a> terlebih dahulu.
    </div>
<?php else: ?>
<form method="post" action="<?= e(url('modules/sesi/action.php')) ?>" id="rentalCreateForm">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <?php if ($curAntrianId > 0): ?>
        <input type="hidden" name="id_antrian" value="<?= e($curAntrianId) ?>">
    <?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header app-card-header py-3">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-controller me-2 text-primary"></i>1. Unit, Tarif &amp; Durasi</h2>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="id_unit" class="form-label">Unit PS Tersedia <span class="text-danger">*</span></label>
                        <select class="form-select" id="id_unit" name="id_unit" required>
                            <?php foreach ($units as $u): ?>
                                <option
                                    value="<?= e((int) $u['id_unit']) ?>"
                                    data-jenis="<?= e((int) $u['id_jenis']) ?>"
                                    data-kode="<?= e($u['kode_unit']) ?>"
                                    <?= ($antrian && (int) $antrian['id_unit'] === (int) $u['id_unit']) ? 'selected' : '' ?>
                                >
                                    <?= e($u['kode_unit']) ?> (<?= e($u['nama_jenis']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label for="id_tarif" class="form-label">Tarif Konsol <span class="text-danger">*</span></label>
                        <select class="form-select" id="id_tarif" name="id_tarif" required>
                            <?php foreach ($tariffs as $t): ?>
                                <option
                                    value="<?= e((int) $t['id_tarif']) ?>"
                                    data-jenis="<?= e((int) $t['id_jenis']) ?>"
                                    data-harga="<?= e((float) $t['harga_per_jam']) ?>"
                                >
                                    <?= e($t['nama_jenis']) ?> — <?= e(format_rupiah($t['harga_per_jam'])) ?>/jam (berlaku <?= e(format_date($t['berlaku_mulai'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Hanya tarif yang sesuai dengan jenis konsol unit terpilih yang dapat digunakan.</div>
                    </div>

                    <div class="row g-3">
                        <div class="col-sm-6">
                            <label for="durasi_awal" class="form-label">Durasi Awal (Jam Penuh) <span class="text-danger">*</span></label>
                            <input type="number" class="form-control" id="durasi_awal" name="durasi_awal" min="1" max="24" step="1" value="1" required>
                        </div>
                        <div class="col-sm-6">
                            <label for="metode_pembayaran" class="form-label">Metode Pembayaran Awal <span class="text-danger">*</span></label>
                            <select class="form-select" id="metode_pembayaran" name="metode_pembayaran" required>
                                <option value="Tunai">Tunai</option>
                                <option value="QRIS">QRIS</option>
                                <option value="Transfer">Transfer</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header app-card-header py-3 d-flex justify-content-between align-items-center">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>2. Pelanggan Terlibat <span class="text-danger">*</span></h2>
                    <a href="<?= e(url('modules/pelanggan/form.php')) ?>" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-person-plus me-1"></i>Pelanggan Baru
                    </a>
                </div>
                <div class="card-body">
                    <?php if ($antrian !== null && $matchedCustomerId === 0): ?>
                        <div class="form-check bg-primary-subtle border border-primary-subtle rounded px-3 py-2 mb-3">
                            <input
                                class="form-check-input customer-checkbox ms-0 me-2"
                                type="checkbox"
                                name="register_antrian_pelanggan"
                                value="1"
                                id="regAntrianPelanggan"
                                checked
                            >
                            <label class="form-check-label fw-semibold" for="regAntrianPelanggan">
                                Daftarkan &amp; sertakan "<?= e($antrian['nama_panggilan']) ?>" sebagai pelanggan baru
                            </label>
                        </div>
                    <?php endif; ?>

                    <div class="mb-2">
                        <input type="text" class="form-control form-control-sm" id="customerSearch" placeholder="Cari nama panggilan pelanggan...">
                    </div>
                    <div class="border rounded p-2" style="max-height: 240px; overflow-y: auto;" id="customerList">
                        <?php foreach ($customers as $c): ?>
                            <?php $isMatched = ($matchedCustomerId === (int) $c['id_pelanggan']); ?>
                            <div class="form-check py-1 customer-item" data-name="<?= e(mb_strtolower($c['nama_panggilan'])) ?>">
                                <input
                                    class="form-check-input customer-checkbox"
                                    type="checkbox"
                                    name="pelanggan_ids[]"
                                    value="<?= e((int) $c['id_pelanggan']) ?>"
                                    id="pel_<?= e((int) $c['id_pelanggan']) ?>"
                                    <?= $isMatched ? 'checked' : '' ?>
                                >
                                <label class="form-check-label" for="pel_<?= e((int) $c['id_pelanggan']) ?>">
                                    <?= e($c['nama_panggilan']) ?>
                                    <?php if ($isMatched): ?>
                                        <span class="badge text-bg-info ms-1">Sesuai antrean</span>
                                    <?php endif; ?>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text mt-2">
                        Wajib memilih minimal 1 pelanggan (boleh lebih dari 1 untuk main bersama).
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm sticky-top" style="top: 76px;">
                <div class="card-header app-card-header py-3">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-receipt me-2 text-success"></i>Ringkasan Pembayaran Awal</h2>
                </div>
                <div class="card-body">
                    <dl class="row mb-3">
                        <dt class="col-5 text-secondary">Unit Dipilih</dt>
                        <dd class="col-7 fw-semibold" id="summaryUnit">-</dd>

                        <dt class="col-5 text-secondary">Tarif / Jam</dt>
                        <dd class="col-7" id="summaryHarga">-</dd>

                        <dt class="col-5 text-secondary">Durasi Awal</dt>
                        <dd class="col-7" id="summaryDurasi">1 jam</dd>

                        <dt class="col-5 text-secondary">Pelanggan</dt>
                        <dd class="col-7" id="summaryPelanggan">0 dipilih</dd>
                    </dl>
                    <hr>
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="fw-semibold">Total Bayar Awal</span>
                        <span class="h4 fw-bold text-primary mb-0" id="summaryTotal">Rp 0</span>
                    </div>

                    <button type="submit" class="btn btn-primary w-100">
                        <i class="bi bi-check2-circle me-1"></i>Konfirmasi Pembayaran &amp; Mulai Sesi
                    </button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const unitSelect = document.getElementById('id_unit');
    const tarifSelect = document.getElementById('id_tarif');
    const durasiInput = document.getElementById('durasi_awal');
    const searchInput = document.getElementById('customerSearch');
    const checkboxes = document.querySelectorAll('.customer-checkbox');

    const summaryUnit = document.getElementById('summaryUnit');
    const summaryHarga = document.getElementById('summaryHarga');
    const summaryDurasi = document.getElementById('summaryDurasi');
    const summaryPelanggan = document.getElementById('summaryPelanggan');
    const summaryTotal = document.getElementById('summaryTotal');

    function formatRupiahJs(num) {
        return 'Rp ' + Math.round(num).toLocaleString('id-ID');
    }

    function filterTariffsByUnit() {
        const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
        const jenisId = selectedUnit ? selectedUnit.getAttribute('data-jenis') : '';
        let firstMatchingValue = null;

        Array.from(tarifSelect.options).forEach(function (opt) {
            const match = opt.getAttribute('data-jenis') === jenisId;
            opt.hidden = !match;
            opt.disabled = !match;
            if (match && firstMatchingValue === null) {
                firstMatchingValue = opt.value;
            }
        });

        const currentOpt = tarifSelect.options[tarifSelect.selectedIndex];
        if (!currentOpt || currentOpt.disabled) {
            if (firstMatchingValue !== null) {
                tarifSelect.value = firstMatchingValue;
            }
        }
        updateSummary();
    }

    function updateSummary() {
        const selectedUnit = unitSelect.options[unitSelect.selectedIndex];
        const selectedTarif = tarifSelect.options[tarifSelect.selectedIndex];
        const durasi = Math.max(1, parseInt(durasiInput.value || '1', 10) || 1);
        const harga = (selectedTarif && !selectedTarif.disabled)
            ? parseFloat(selectedTarif.getAttribute('data-harga') || '0')
            : 0;

        let checkedCount = 0;
        checkboxes.forEach(function (cb) {
            if (cb.checked) checkedCount++;
        });

        summaryUnit.textContent = selectedUnit ? selectedUnit.textContent.trim() : '-';
        summaryHarga.textContent = harga > 0 ? formatRupiahJs(harga) : '-';
        summaryDurasi.textContent = durasi + ' jam';
        summaryPelanggan.textContent = checkedCount + ' dipilih';
        summaryTotal.textContent = formatRupiahJs(harga * durasi);
    }

    unitSelect.addEventListener('change', filterTariffsByUnit);
    tarifSelect.addEventListener('change', updateSummary);
    durasiInput.addEventListener('input', updateSummary);
    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', updateSummary);
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const term = searchInput.value.trim().toLowerCase();
            document.querySelectorAll('.customer-item').forEach(function (item) {
                const name = item.getAttribute('data-name') || '';
                item.style.display = (term === '' || name.indexOf(term) !== -1) ? '' : 'none';
            });
        });
    }

    filterTariffsByUnit();
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../../includes/footer.php'; ?>