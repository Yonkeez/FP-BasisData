<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

if (!is_post()) {
    redirect('modules/sesi/index.php');
}

require_csrf('modules/sesi/create.php');

$pdo = get_db();
$me = current_user();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create') {
    $idUnit = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
    $idTarif = filter_var($_POST['id_tarif'] ?? 0, FILTER_VALIDATE_INT);
    $durasiAwal = filter_var($_POST['durasi_awal'] ?? 0, FILTER_VALIDATE_INT);
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? ''));

    $rawPelanggan = $_POST['pelanggan_ids'] ?? [];
    $pelangganIds = [];
    if (is_array($rawPelanggan)) {
        foreach ($rawPelanggan as $pid) {
            $parsed = filter_var($pid, FILTER_VALIDATE_INT);
            if ($parsed !== false && $parsed > 0) {
                $pelangganIds[] = (int) $parsed;
            }
        }
    }
    $pelangganIds = array_values(array_unique($pelangganIds));

    if ($idUnit === false || $idUnit <= 0) {
        set_flash('danger', 'Unit PS wajib dipilih.');
        redirect('modules/sesi/create.php');
    }
    if ($idTarif === false || $idTarif <= 0) {
        set_flash('danger', 'Tarif sewa wajib dipilih.');
        redirect('modules/sesi/create.php');
    }
    if ($durasiAwal === false || $durasiAwal < 1 || $durasiAwal > 24) {
        set_flash('danger', 'Durasi awal harus berupa bilangan bulat antara 1 sampai 24 jam.');
        redirect('modules/sesi/create.php');
    }
    if ($metode === '' || mb_strlen($metode) > 30) {
        set_flash('danger', 'Metode pembayaran wajib diisi (maksimal 30 karakter).');
        redirect('modules/sesi/create.php');
    }
    if (empty($pelangganIds)) {
        set_flash('danger', 'Setiap sesi rental wajib memiliki minimal satu pelanggan. Rental anonim tidak diperbolehkan.');
        redirect('modules/sesi/create.php');
    }

    try {
        $pdo->beginTransaction();

        $stmtUnit = $pdo->prepare(
            'SELECT id_unit, id_jenis, kode_unit, status_unit
             FROM Unit_PS
             WHERE id_unit = :id
             FOR UPDATE'
        );
        $stmtUnit->execute(['id' => $idUnit]);
        $unit = $stmtUnit->fetch();

        if (!$unit) {
            $pdo->rollBack();
            set_flash('danger', 'Unit PS tidak ditemukan.');
            redirect('modules/sesi/create.php');
        }
        if ($unit['status_unit'] !== 'Tersedia') {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' tidak tersedia (status saat ini: ' . $unit['status_unit'] . ').');
            redirect('modules/sesi/create.php');
        }

        $stmtActive = $pdo->prepare(
            "SELECT COUNT(*) FROM Sesi WHERE id_unit = :id AND status_sesi = 'Aktif' FOR UPDATE"
        );
        $stmtActive->execute(['id' => $idUnit]);
        if ((int) $stmtActive->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' masih memiliki sesi aktif.');
            redirect('modules/sesi/create.php');
        }

        $stmtTarif = $pdo->prepare(
            'SELECT id_tarif, id_jenis, harga_per_jam
             FROM Tarif
             WHERE id_tarif = :id
             LIMIT 1'
        );
        $stmtTarif->execute(['id' => $idTarif]);
        $tarif = $stmtTarif->fetch();

        if (!$tarif) {
            $pdo->rollBack();
            set_flash('danger', 'Tarif tidak ditemukan.');
            redirect('modules/sesi/create.php');
        }
        if ((int) $tarif['id_jenis'] !== (int) $unit['id_jenis']) {
            $pdo->rollBack();
            set_flash('danger', 'Tarif yang dipilih tidak sesuai dengan jenis konsol unit.');
            redirect('modules/sesi/create.php');
        }

        $placeholders = implode(',', array_fill(0, count($pelangganIds), '?'));
        $stmtPelChk = $pdo->prepare("SELECT COUNT(*) FROM Pelanggan WHERE id_pelanggan IN ($placeholders)");
        $stmtPelChk->execute($pelangganIds);
        if ((int) $stmtPelChk->fetchColumn() !== count($pelangganIds)) {
            $pdo->rollBack();
            set_flash('danger', 'Sebagian pelanggan yang dipilih tidak valid atau sudah terhapus.');
            redirect('modules/sesi/create.php');
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $waktuMulai = $now->format('Y-m-d H:i:s');
        $waktuRencanaSelesai = $now->modify('+' . (int) $durasiAwal . ' hours')->format('Y-m-d H:i:s');
        $biayaAwal = round((float) $tarif['harga_per_jam'] * (int) $durasiAwal, 2);

        $stmtSesi = $pdo->prepare(
            "INSERT INTO Sesi (
                id_unit, id_tarif, id_pengguna,
                waktu_mulai, waktu_rencana_selesai, waktu_selesai,
                durasi_awal, total_biaya, status_sesi
             ) VALUES (
                :id_unit, :id_tarif, :id_pengguna,
                :waktu_mulai, :waktu_rencana_selesai, NULL,
                :durasi_awal, :total_biaya, 'Aktif'
             )"
        );
        $stmtSesi->execute([
            'id_unit'               => (int) $unit['id_unit'],
            'id_tarif'              => (int) $tarif['id_tarif'],
            'id_pengguna'           => (int) $me['id_pengguna'],
            'waktu_mulai'           => $waktuMulai,
            'waktu_rencana_selesai' => $waktuRencanaSelesai,
            'durasi_awal'           => (int) $durasiAwal,
            'total_biaya'           => $biayaAwal,
        ]);
        $idSesi = (int) $pdo->lastInsertId();

        $stmtSp = $pdo->prepare(
            'INSERT INTO Sesi_Pelanggan (id_sesi, id_pelanggan, id_pengguna)
             VALUES (:id_sesi, :id_pelanggan, :id_pengguna)'
        );
        foreach ($pelangganIds as $idPelanggan) {
            $stmtSp->execute([
                'id_sesi'      => $idSesi,
                'id_pelanggan' => $idPelanggan,
                'id_pengguna'  => (int) $me['id_pengguna'],
            ]);
        }

        $stmtPay = $pdo->prepare(
            "INSERT INTO Pembayaran (
                id_sesi, id_pengguna, tanggal_pembayaran,
                jenis_pembayaran, jumlah_bayar, metode_pembayaran
             ) VALUES (
                :id_sesi, :id_pengguna, :tanggal_pembayaran,
                'Awal', :jumlah_bayar, :metode_pembayaran
             )"
        );
        $stmtPay->execute([
            'id_sesi'            => $idSesi,
            'id_pengguna'        => (int) $me['id_pengguna'],
            'tanggal_pembayaran' => $waktuMulai,
            'jumlah_bayar'       => $biayaAwal,
            'metode_pembayaran'  => $metode,
        ]);

        $stmtUpdUnit = $pdo->prepare("UPDATE Unit_PS SET status_unit = 'Digunakan' WHERE id_unit = :id_unit");
        $stmtUpdUnit->execute(['id_unit' => (int) $unit['id_unit']]);

        $pdo->commit();

        set_flash(
            'success',
            'Sesi rental #' . $idSesi . ' pada unit ' . $unit['kode_unit'] . ' berhasil dimulai (Pembayaran awal ' . format_rupiah($biayaAwal) . ').'
        );
        redirect('modules/sesi/detail.php?id=' . $idSesi);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Sesi create error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal menyimpan sesi rental. Semua perubahan dibatalkan.');
        redirect('modules/sesi/create.php');
    }
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/sesi/index.php');