<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

if (!is_post()) {
    redirect('modules/antrian/index.php');
}

require_csrf('modules/antrian/index.php');

$pdo = get_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'add') {
    $nama = trim((string) ($_POST['nama_panggilan'] ?? ''));
    $idUnit = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);

    if ($nama === '' || mb_strlen($nama) > 50) {
        set_flash('danger', 'Nama panggilan wajib diisi (maksimal 50 karakter).');
        redirect('modules/antrian/index.php');
    }
    if ($idUnit === false || $idUnit <= 0) {
        set_flash('danger', 'Unit PS tujuan wajib dipilih.');
        redirect('modules/antrian/index.php');
    }

    $chkUnit = $pdo->prepare(
        'SELECT u.kode_unit, jk.nama_jenis
         FROM Unit_PS u
         JOIN Jenis_Konsol jk ON u.id_jenis = jk.id_jenis
         WHERE u.id_unit = :id
         LIMIT 1'
    );
    $chkUnit->execute(['id' => (int) $idUnit]);
    $unit = $chkUnit->fetch();
    if (!$unit) {
        set_flash('danger', 'Unit PS tidak valid.');
        redirect('modules/antrian/index.php');
    }

    $waktuMasuk = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');
    $stmt = $pdo->prepare(
        "INSERT INTO Antrian (id_unit, nama_panggilan, waktu_masuk, status_antrian)
         VALUES (:id_unit, :nama, :waktu_masuk, 'Menunggu')"
    );
    $stmt->execute([
        'id_unit'     => (int) $idUnit,
        'nama'        => $nama,
        'waktu_masuk' => $waktuMasuk,
    ]);

    set_flash('success', 'Pelanggan ' . $nama . ' berhasil masuk antrean untuk unit ' . $unit['kode_unit'] . ' (' . $unit['nama_jenis'] . ').');
    redirect('modules/antrian/index.php');
}

if ($action === 'offer') {
    $idAntrian = filter_var($_POST['id_antrian'] ?? 0, FILTER_VALIDATE_INT);

    if ($idAntrian === false || $idAntrian <= 0) {
        set_flash('danger', 'Data antrean tidak valid.');
        redirect('modules/antrian/index.php');
    }

    try {
        $pdo->beginTransaction();

        $stmtAnt = $pdo->prepare('SELECT * FROM Antrian WHERE id_antrian = :id FOR UPDATE');
        $stmtAnt->execute(['id' => (int) $idAntrian]);
        $antrian = $stmtAnt->fetch();

        if (!$antrian || $antrian['status_antrian'] !== 'Menunggu') {
            $pdo->rollBack();
            set_flash('danger', 'Hanya antrean berstatus Menunggu yang dapat ditawarkan unit.');
            redirect('modules/antrian/index.php');
        }

        $idUnit = (int) $antrian['id_unit'];

        $stmtFifo = $pdo->prepare(
            "SELECT COUNT(*)
             FROM Antrian
             WHERE id_unit = :id_unit
               AND status_antrian = 'Menunggu'
               AND (waktu_masuk < :wm1 OR (waktu_masuk = :wm2 AND id_antrian < :id_antrian))
             FOR UPDATE"
        );
        $stmtFifo->execute([
            'id_unit'    => $idUnit,
            'wm1'        => $antrian['waktu_masuk'],
            'wm2'        => $antrian['waktu_masuk'],
            'id_antrian' => (int) $idAntrian,
        ]);
        if ((int) $stmtFifo->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Harus melayani antrean terdepan (FIFO) untuk unit PS ini terlebih dahulu.');
            redirect('modules/antrian/index.php');
        }

        $stmtUnit = $pdo->prepare('SELECT id_unit, kode_unit, status_unit FROM Unit_PS WHERE id_unit = :id FOR UPDATE');
        $stmtUnit->execute(['id' => $idUnit]);
        $unit = $stmtUnit->fetch();

        if (!$unit) {
            $pdo->rollBack();
            set_flash('danger', 'Unit PS tidak ditemukan.');
            redirect('modules/antrian/index.php');
        }
        if ($unit['status_unit'] !== 'Tersedia') {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' sedang tidak tersedia (' . $unit['status_unit'] . ').');
            redirect('modules/antrian/index.php');
        }

        $stmtActiveSesi = $pdo->prepare(
            "SELECT COUNT(*) FROM Sesi WHERE id_unit = :id_unit AND status_sesi = 'Aktif' FOR UPDATE"
        );
        $stmtActiveSesi->execute(['id_unit' => $idUnit]);
        if ((int) $stmtActiveSesi->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' masih dipakai oleh sesi aktif.');
            redirect('modules/antrian/index.php');
        }

        $stmtReserved = $pdo->prepare(
            "SELECT COUNT(*)
             FROM Antrian
             WHERE id_unit = :id_unit
               AND status_antrian IN ('Ditawarkan', 'Diterima')
               AND id_antrian <> :id_antrian
             FOR UPDATE"
        );
        $stmtReserved->execute([
            'id_unit'    => $idUnit,
            'id_antrian' => (int) $idAntrian,
        ]);
        if ((int) $stmtReserved->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' sedang ditawarkan ke antrean lain.');
            redirect('modules/antrian/index.php');
        }

        $stmtUpd = $pdo->prepare(
            "UPDATE Antrian
             SET status_antrian = 'Ditawarkan'
             WHERE id_antrian = :id_antrian"
        );
        $stmtUpd->execute([
            'id_antrian' => (int) $idAntrian,
        ]);

        $pdo->commit();
        set_flash('success', 'Unit ' . $unit['kode_unit'] . ' berhasil ditawarkan kepada ' . $antrian['nama_panggilan'] . '.');
        redirect('modules/antrian/index.php');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Antrian offer error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal menawarkan unit ke antrean.');
        redirect('modules/antrian/index.php');
    }
}

if ($action === 'accept') {
    $idAntrian = filter_var($_POST['id_antrian'] ?? 0, FILTER_VALIDATE_INT);
    if ($idAntrian === false || $idAntrian <= 0) {
        set_flash('danger', 'ID antrean tidak valid.');
        redirect('modules/antrian/index.php');
    }

    try {
        $pdo->beginTransaction();

        $stmtAnt = $pdo->prepare('SELECT * FROM Antrian WHERE id_antrian = :id FOR UPDATE');
        $stmtAnt->execute(['id' => (int) $idAntrian]);
        $antrian = $stmtAnt->fetch();

        if (!$antrian || $antrian['status_antrian'] !== 'Ditawarkan' || empty($antrian['id_unit'])) {
            $pdo->rollBack();
            set_flash('danger', 'Hanya antrean berstatus Ditawarkan dengan unit teralokasi yang dapat diterima.');
            redirect('modules/antrian/index.php');
        }

        $stmtUnit = $pdo->prepare('SELECT id_unit, kode_unit, status_unit FROM Unit_PS WHERE id_unit = :id FOR UPDATE');
        $stmtUnit->execute(['id' => (int) $antrian['id_unit']]);
        $unit = $stmtUnit->fetch();

        if (!$unit || $unit['status_unit'] !== 'Tersedia') {
            $pdo->rollBack();
            set_flash('danger', 'Unit yang ditawarkan tidak lagi tersedia. Silakan lewati atau tawarkan unit lain.');
            redirect('modules/antrian/index.php');
        }

        $stmtActiveSesi = $pdo->prepare(
            "SELECT COUNT(*) FROM Sesi WHERE id_unit = :id_unit AND status_sesi = 'Aktif' FOR UPDATE"
        );
        $stmtActiveSesi->execute(['id_unit' => (int) $unit['id_unit']]);
        if ((int) $stmtActiveSesi->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit sedang dipakai sesi aktif.');
            redirect('modules/antrian/index.php');
        }

        $stmtUpd = $pdo->prepare("UPDATE Antrian SET status_antrian = 'Diterima' WHERE id_antrian = :id");
        $stmtUpd->execute(['id' => (int) $idAntrian]);

        $pdo->commit();
        set_flash('info', 'Antrean ' . $antrian['nama_panggilan'] . ' diterima untuk unit ' . $unit['kode_unit'] . '. Selesaikan pembayaran awal untuk memulai sesi.');
        redirect('modules/sesi/create.php?antrian_id=' . (int) $idAntrian);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Antrian accept error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal memproses penerimaan antrean.');
        redirect('modules/antrian/index.php');
    }
}

if ($action === 'skip' || $action === 'cancel') {
    $idAntrian = filter_var($_POST['id_antrian'] ?? 0, FILTER_VALIDATE_INT);
    if ($idAntrian === false || $idAntrian <= 0) {
        set_flash('danger', 'ID antrean tidak valid.');
        redirect('modules/antrian/index.php');
    }

    $targetStatus = $action === 'skip' ? 'Dilewati' : 'Dibatalkan';

    try {
        $pdo->beginTransaction();

        $stmtAnt = $pdo->prepare('SELECT * FROM Antrian WHERE id_antrian = :id FOR UPDATE');
        $stmtAnt->execute(['id' => (int) $idAntrian]);
        $antrian = $stmtAnt->fetch();

        if (!$antrian) {
            $pdo->rollBack();
            set_flash('danger', 'Data antrean tidak ditemukan.');
            redirect('modules/antrian/index.php');
        }
        if (!in_array($antrian['status_antrian'], ['Menunggu', 'Ditawarkan', 'Diterima'], true)) {
            $pdo->rollBack();
            set_flash('danger', 'Antrean ini sudah selesai atau tidak dapat diubah lagi.');
            redirect('modules/antrian/index.php');
        }

        $stmtUpd = $pdo->prepare(
            'UPDATE Antrian
             SET status_antrian = :status_antrian
             WHERE id_antrian = :id'
        );
        $stmtUpd->execute([
            'status_antrian' => $targetStatus,
            'id'             => (int) $idAntrian,
        ]);

        $pdo->commit();
        set_flash('success', 'Antrean atas nama ' . $antrian['nama_panggilan'] . ' ditandai ' . $targetStatus . '.');
        redirect('modules/antrian/index.php');
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Antrian status change error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal memperbarui status antrean.');
        redirect('modules/antrian/index.php');
    }
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/antrian/index.php');