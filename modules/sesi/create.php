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
        'SELECT a.id_antrian, a.id_unit, a.nama_panggilan, a.status_antrian,
                u.id_jenis, u.kode_unit, jk.nama_jenis
         FROM Antrian a
         JOIN Unit_PS u ON a.id_unit = u.id_unit
         JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
         WHERE a.id_antrian = :id
         LIMIT 1'
    );
    $stmtAnt->execute(['id' => (int) $antrianId]);
    $antrian = $stmtAnt->fetch();

    if (!$antrian || $antrian['status_antrian'] !== 'Diterima' || empty($antrian['id_unit'])) {
        set_flash('danger', 'Antrean harus berstatus Diterima sebelum membuat sesi.');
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
                <div class="card-header app-card-header py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-people me-2 text-primary"></i>2. Pelanggan Terlibat <span class="text-danger">*</span></h2>
                    <span class="small text-secondary">Pilih pelanggan lama atau tambah baru</span>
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

                    <div class="mb-3">
                        <label for="newCustomerNameInput" class="form-label small fw-semibold mb-1">Tambah Pelanggan Baru (Langsung)</label>
                        <div class="input-group input-group-sm">
                            <input
                                type="text"
                                class="form-control"
                                id="newCustomerNameInput"
                                name="pelanggan_baru_input"
                                maxlength="50"
                                placeholder="Ketik nama panggilan pelanggan baru..."
                            >
                            <button type="button" class="btn btn-outline-primary" id="addNewCustomerBtn">
                                <i class="bi bi-person-plus me-1"></i>Tambah
                            </button>
                        </div>
                        <div class="small mt-1 d-none" id="newCustomerFeedback"></div>
                        <div class="border rounded p-2 mt-2 d-none" id="newCustomersContainer"></div>
                    </div>

                    <div class="mb-2">
                        <input type="text" class="form-control form-control-sm" id="customerSearch" placeholder="Cari nama panggilan pelanggan terdaftar...">
                    </div>
                    <div class="border rounded p-2" style="max-height: 240px; overflow-y: auto;" id="customerList">
                        <?php if (empty($customers)): ?>
                            <div class="text-secondary small py-2 text-center">
                                Belum ada pelanggan terdaftar; silakan tambahkan pelanggan baru di atas.
                            </div>
                        <?php else: ?>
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
                        <?php endif; ?>
                    </div>
                    <div class="form-text mt-2">
                        Wajib memilih atau menambahkan minimal 1 pelanggan (boleh lebih dari 1 untuk main bersama).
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
    const form = document.getElementById('rentalCreateForm');
    const unitSelect = document.getElementById('id_unit');
    const tarifSelect = document.getElementById('id_tarif');
    const durasiInput = document.getElementById('durasi_awal');
    const searchInput = document.getElementById('customerSearch');
    const newNameInput = document.getElementById('newCustomerNameInput');
    const addNewBtn = document.getElementById('addNewCustomerBtn');
    const newFeedback = document.getElementById('newCustomerFeedback');
    const newContainer = document.getElementById('newCustomersContainer');

    const summaryUnit = document.getElementById('summaryUnit');
    const summaryHarga = document.getElementById('summaryHarga');
    const summaryDurasi = document.getElementById('summaryDurasi');
    const summaryPelanggan = document.getElementById('summaryPelanggan');
    const summaryTotal = document.getElementById('summaryTotal');

    let newCustomerSeq = 0;

    function formatRupiahJs(num) {
        return 'Rp ' + Math.round(num).toLocaleString('id-ID');
    }

    function showNewFeedback(message, isError) {
        if (!newFeedback) return;
        if (!message) {
            newFeedback.classList.add('d-none');
            newFeedback.textContent = '';
            return;
        }
        newFeedback.classList.remove('d-none', 'text-danger', 'text-success');
        newFeedback.classList.add(isError ? 'text-danger' : 'text-success');
        newFeedback.textContent = message;
    }

    function hasNewCustomerNamed(lowerName) {
        if (!newContainer) return false;
        const inputs = newContainer.querySelectorAll('input[name="pelanggan_baru[]"]');
        for (let i = 0; i < inputs.length; i++) {
            if (inputs[i].value.trim().toLowerCase() === lowerName) {
                return true;
            }
        }
        return false;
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
        document.querySelectorAll('.customer-checkbox').forEach(function (cb) {
            if (cb.checked) checkedCount++;
        });

        if (newNameInput) {
            const pendingName = newNameInput.value.trim();
            if (pendingName !== '' && pendingName.length <= 50 && !hasNewCustomerNamed(pendingName.toLowerCase())) {
                checkedCount++;
            }
        }

        summaryUnit.textContent = selectedUnit ? selectedUnit.textContent.trim() : '-';
        summaryHarga.textContent = harga > 0 ? formatRupiahJs(harga) : '-';
        summaryDurasi.textContent = durasi + ' jam';
        summaryPelanggan.textContent = checkedCount + ' dipilih';
        summaryTotal.textContent = formatRupiahJs(harga * durasi);
    }

    function addNewCustomerItem(rawName) {
        const nama = rawName.trim();
        if (nama === '') {
            showNewFeedback('Masukkan nama panggilan pelanggan baru terlebih dahulu.', true);
            return false;
        }
        if (nama.length > 50) {
            showNewFeedback('Nama panggilan pelanggan maksimal 50 karakter.', true);
            return false;
        }
        if (hasNewCustomerNamed(nama.toLowerCase())) {
            showNewFeedback('Nama "' + nama + '" sudah ada pada daftar pelanggan baru.', true);
            return false;
        }

        newCustomerSeq++;
        const itemId = 'pel_baru_' + newCustomerSeq;

        const row = document.createElement('div');
        row.className = 'd-flex align-items-center justify-content-between py-1 gap-2';

        const checkWrap = document.createElement('div');
        checkWrap.className = 'form-check mb-0';

        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.className = 'form-check-input customer-checkbox';
        cb.name = 'pelanggan_baru[]';
        cb.value = nama;
        cb.id = itemId;
        cb.checked = true;
        cb.addEventListener('change', updateSummary);

        const lbl = document.createElement('label');
        lbl.className = 'form-check-label';
        lbl.setAttribute('for', itemId);
        lbl.textContent = nama + ' ';

        const badge = document.createElement('span');
        badge.className = 'badge text-bg-success ms-1';
        badge.textContent = 'Baru';
        lbl.appendChild(badge);

        checkWrap.appendChild(cb);
        checkWrap.appendChild(lbl);

        const removeBtn = document.createElement('button');
        removeBtn.type = 'button';
        removeBtn.className = 'btn btn-link btn-sm text-danger p-0 text-decoration-none';
        removeBtn.title = 'Hapus dari daftar';
        removeBtn.textContent = '×';
        removeBtn.style.fontSize = '1.15rem';
        removeBtn.style.lineHeight = '1';
        removeBtn.addEventListener('click', function () {
            row.remove();
            if (newContainer.children.length === 0) {
                newContainer.classList.add('d-none');
            }
            updateSummary();
        });

        row.appendChild(checkWrap);
        row.appendChild(removeBtn);
        newContainer.appendChild(row);
        newContainer.classList.remove('d-none');

        newNameInput.value = '';
        showNewFeedback('', false);
        updateSummary();
        return true;
    }

    unitSelect.addEventListener('change', filterTariffsByUnit);
    tarifSelect.addEventListener('change', updateSummary);
    durasiInput.addEventListener('input', updateSummary);
    document.querySelectorAll('.customer-checkbox').forEach(function (cb) {
        cb.addEventListener('change', updateSummary);
    });

    if (addNewBtn && newNameInput) {
        addNewBtn.addEventListener('click', function () {
            addNewCustomerItem(newNameInput.value);
            newNameInput.focus();
        });
        newNameInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                addNewCustomerItem(newNameInput.value);
            }
        });
        newNameInput.addEventListener('input', function () {
            showNewFeedback('', false);
            updateSummary();
        });
    }

    if (form && newNameInput) {
        form.addEventListener('submit', function (e) {
            const pending = newNameInput.value.trim();
            if (pending !== '') {
                const ok = addNewCustomerItem(pending);
                if (!ok) {
                    e.preventDefault();
                }
            }
        });
    }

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