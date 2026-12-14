<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

if (!is_post()) {
    redirect('modules/sesi/index.php');
}

require_csrf('modules/sesi/index.php');

$pdo = get_db();
$me = current_user();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create') {
    $idUnit = filter_var($_POST['id_unit'] ?? 0, FILTER_VALIDATE_INT);
    $idTarif = filter_var($_POST['id_tarif'] ?? 0, FILTER_VALIDATE_INT);
    $durasiAwal = filter_var($_POST['durasi_awal'] ?? 0, FILTER_VALIDATE_INT);
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? ''));

    $idAntrianRaw = filter_var($_POST['id_antrian'] ?? 0, FILTER_VALIDATE_INT);
    $idAntrian = ($idAntrianRaw !== false && $idAntrianRaw > 0) ? (int) $idAntrianRaw : 0;
    $registerAntrianPelanggan = ($idAntrian > 0 && (string) ($_POST['register_antrian_pelanggan'] ?? '') === '1');
    $createBackPath = $idAntrian > 0 ? 'modules/sesi/create.php?antrian_id=' . $idAntrian : 'modules/sesi/create.php';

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

    $pelangganBaruList = [];
    $seenNewNames = [];
    $rawPelangganBaru = $_POST['pelanggan_baru'] ?? [];
    $candidatesBaru = is_array($rawPelangganBaru) ? $rawPelangganBaru : [];
    $inlineInput = trim((string) ($_POST['pelanggan_baru_input'] ?? ''));
    if ($inlineInput !== '') {
        $candidatesBaru[] = $inlineInput;
    }

    foreach ($candidatesBaru as $rawNama) {
        $namaBaru = trim((string) $rawNama);
        if ($namaBaru === '') {
            continue;
        }
        if (mb_strlen($namaBaru) > 50) {
            set_flash('danger', 'Nama panggilan pelanggan baru maksimal 50 karakter.');
            redirect($createBackPath);
        }
        $key = mb_strtolower($namaBaru);
        if (!isset($seenNewNames[$key])) {
            $seenNewNames[$key] = true;
            $pelangganBaruList[] = $namaBaru;
        }
    }

    if ($idUnit === false || $idUnit <= 0) {
        set_flash('danger', 'Unit PS wajib dipilih.');
        redirect($createBackPath);
    }
    if ($idTarif === false || $idTarif <= 0) {
        set_flash('danger', 'Tarif sewa wajib dipilih.');
        redirect($createBackPath);
    }
    if ($durasiAwal === false || $durasiAwal < 1 || $durasiAwal > 24) {
        set_flash('danger', 'Durasi awal harus berupa bilangan bulat antara 1 sampai 24 jam.');
        redirect($createBackPath);
    }
    if ($metode === '' || mb_strlen($metode) > 30) {
        set_flash('danger', 'Metode pembayaran wajib diisi (maksimal 30 karakter).');
        redirect($createBackPath);
    }
    if (empty($pelangganIds) && empty($pelangganBaruList) && !$registerAntrianPelanggan) {
        set_flash('danger', 'Setiap sesi rental wajib memiliki minimal satu pelanggan. Rental anonim tidak diperbolehkan.');
        redirect($createBackPath);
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
            redirect($createBackPath);
        }
        if ($unit['status_unit'] !== 'Tersedia') {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' tidak tersedia (status saat ini: ' . $unit['status_unit'] . ').');
            redirect($createBackPath);
        }

        $stmtActive = $pdo->prepare(
            "SELECT COUNT(*) FROM Sesi WHERE id_unit = :id AND status_sesi = 'Aktif' FOR UPDATE"
        );
        $stmtActive->execute(['id' => $idUnit]);
        if ((int) $stmtActive->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' masih memiliki sesi aktif.');
            redirect($createBackPath);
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
            'id_unit'    => (int) $unit['id_unit'],
            'id_antrian' => $idAntrian,
        ]);
        if ((int) $stmtReserved->fetchColumn() > 0) {
            $pdo->rollBack();
            set_flash('danger', 'Unit ' . $unit['kode_unit'] . ' sedang dialokasikan untuk antrean lain.');
            redirect($createBackPath);
        }

        $antrian = null;
        if ($idAntrian > 0) {
            $stmtAnt = $pdo->prepare('SELECT * FROM Antrian WHERE id_antrian = :id FOR UPDATE');
            $stmtAnt->execute(['id' => $idAntrian]);
            $antrian = $stmtAnt->fetch();

            if (!$antrian || $antrian['status_antrian'] !== 'Diterima') {
                $pdo->rollBack();
                set_flash('danger', 'Antrean tidak valid atau belum berstatus Diterima.');
                redirect('modules/antrian/index.php');
            }
            if ((int) $antrian['id_unit'] !== (int) $unit['id_unit']) {
                $pdo->rollBack();
                set_flash('danger', 'Unit yang dipilih harus sesuai dengan unit antrean.');
                redirect($createBackPath);
            }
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
            redirect($createBackPath);
        }
        if ((int) $tarif['id_jenis'] !== (int) $unit['id_jenis']) {
            $pdo->rollBack();
            set_flash('danger', 'Tarif yang dipilih tidak sesuai dengan jenis konsol unit.');
            redirect($createBackPath);
        }

        if (!empty($pelangganIds)) {
            $placeholders = implode(',', array_fill(0, count($pelangganIds), '?'));
            $stmtPelChk = $pdo->prepare("SELECT COUNT(*) FROM Pelanggan WHERE id_pelanggan IN ($placeholders)");
            $stmtPelChk->execute($pelangganIds);
            if ((int) $stmtPelChk->fetchColumn() !== count($pelangganIds)) {
                $pdo->rollBack();
                set_flash('danger', 'Sebagian pelanggan yang dipilih tidak valid atau sudah terhapus.');
                redirect($createBackPath);
            }
        }

        $antrianNameKey = '';
        if ($idAntrian > 0 && $registerAntrianPelanggan) {
            $antrianNama = trim((string) $antrian['nama_panggilan']);
            $antrianNameKey = mb_strtolower($antrianNama);
            $stmtNewPel = $pdo->prepare('INSERT INTO Pelanggan (nama_panggilan) VALUES (:nama)');
            $stmtNewPel->execute(['nama' => $antrianNama]);
            $pelangganIds[] = (int) $pdo->lastInsertId();
            $pelangganIds = array_values(array_unique($pelangganIds));
        }

        if (!empty($pelangganBaruList)) {
            $stmtNewInline = $pdo->prepare('INSERT INTO Pelanggan (nama_panggilan) VALUES (:nama)');
            foreach ($pelangganBaruList as $namaBaru) {
                if ($antrianNameKey !== '' && mb_strtolower($namaBaru) === $antrianNameKey) {
                    continue;
                }
                $stmtNewInline->execute(['nama' => $namaBaru]);
                $pelangganIds[] = (int) $pdo->lastInsertId();
            }
            $pelangganIds = array_values(array_unique($pelangganIds));
        }

        if (empty($pelangganIds)) {
            $pdo->rollBack();
            set_flash('danger', 'Setiap sesi rental wajib memiliki minimal satu pelanggan.');
            redirect($createBackPath);
        }

        $now = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
        $waktuMulai = $now->format('Y-m-d H:i:s');
        $waktuRencanaSelesai = $now->modify('+' . (int) $durasiAwal . ' hours')->format('Y-m-d H:i:s');
        $biayaAwal = round((float) $tarif['harga_per_jam'] * (int) $durasiAwal, 2);

        $stmtSesi = $pdo->prepare(
            "INSERT INTO Sesi (
                id_unit, id_tarif,
                waktu_mulai, waktu_rencana_selesai, waktu_selesai,
                durasi_awal, total_biaya, status_sesi
             ) VALUES (
                :id_unit, :id_tarif,
                :waktu_mulai, :waktu_rencana_selesai, NULL,
                :durasi_awal, :total_biaya, 'Aktif'
             )"
        );
        $stmtSesi->execute([
            'id_unit'               => (int) $unit['id_unit'],
            'id_tarif'              => (int) $tarif['id_tarif'],
            'waktu_mulai'           => $waktuMulai,
            'waktu_rencana_selesai' => $waktuRencanaSelesai,
            'durasi_awal'           => (int) $durasiAwal,
            'total_biaya'           => $biayaAwal,
        ]);
        $idSesi = (int) $pdo->lastInsertId();

        $stmtSp = $pdo->prepare(
            'INSERT INTO Sesi_Pelanggan (id_sesi, id_pelanggan)
             VALUES (:id_sesi, :id_pelanggan)'
        );
        foreach ($pelangganIds as $idPelanggan) {
            $stmtSp->execute([
                'id_sesi'      => $idSesi,
                'id_pelanggan' => $idPelanggan,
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

        if ($idAntrian > 0) {
            $stmtUpdAnt = $pdo->prepare(
                "UPDATE Antrian
                 SET status_antrian = 'Selesai'
                 WHERE id_antrian = :id_antrian"
            );
            $stmtUpdAnt->execute([
                'id_antrian' => $idAntrian,
            ]);
        }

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
        redirect($createBackPath);
    }
}

if ($action === 'extend') {
    $idSesi = filter_var($_POST['id_sesi'] ?? 0, FILTER_VALIDATE_INT);
    $durasiTambahan = filter_var($_POST['durasi_tambahan'] ?? 0, FILTER_VALIDATE_INT);
    $metode = trim((string) ($_POST['metode_pembayaran'] ?? ''));

    if ($idSesi === false || $idSesi <= 0) {
        set_flash('danger', 'ID sesi tidak valid.');
        redirect('modules/sesi/index.php');
    }
    if ($durasiTambahan === false || $durasiTambahan < 1 || $durasiTambahan > 24) {
        set_flash('danger', 'Durasi tambahan harus berupa bilangan bulat antara 1 sampai 24 jam.');
        redirect('modules/sesi/extend.php?id=' . (int) $idSesi);
    }
    if ($metode === '' || mb_strlen($metode) > 30) {
        set_flash('danger', 'Metode pembayaran wajib diisi (maksimal 30 karakter).');
        redirect('modules/sesi/extend.php?id=' . (int) $idSesi);
    }

    try {
        $pdo->beginTransaction();

        $stmtSesi = $pdo->prepare(
            'SELECT s.id_sesi, s.id_unit, s.id_tarif, s.waktu_rencana_selesai, s.total_biaya, s.status_sesi, u.kode_unit, t.harga_per_jam
             FROM Sesi s
             JOIN Unit_PS u ON s.id_unit = u.id_unit
             JOIN Tarif t ON s.id_tarif = t.id_tarif
             WHERE s.id_sesi = :id
             FOR UPDATE'
        );
        $stmtSesi->execute(['id' => (int) $idSesi]);
        $sesi = $stmtSesi->fetch();

        if (!$sesi) {
            $pdo->rollBack();
            set_flash('danger', 'Data sesi tidak ditemukan.');
            redirect('modules/sesi/index.php');
        }
        if ($sesi['status_sesi'] !== 'Aktif') {
            $pdo->rollBack();
            set_flash('danger', 'Perpanjangan hanya dapat dilakukan pada sesi yang masih aktif.');
            redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
        }

        $tz = new DateTimeZone('Asia/Jakarta');
        $now = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
        $newRencana = (new DateTimeImmutable($sesi['waktu_rencana_selesai'], $tz))
            ->modify('+' . (int) $durasiTambahan . ' hours')
            ->format('Y-m-d H:i:s');
        $biayaTambahan = round((float) $sesi['harga_per_jam'] * (int) $durasiTambahan, 2);
        $newTotal = round((float) $sesi['total_biaya'] + $biayaTambahan, 2);

        $stmtExt = $pdo->prepare(
            'INSERT INTO Perpanjangan (id_sesi, durasi_tambahan, biaya_tambahan, waktu_perpanjangan)
             VALUES (:id_sesi, :durasi_tambahan, :biaya_tambahan, :waktu_perpanjangan)'
        );
        $stmtExt->execute([
            'id_sesi'            => (int) $idSesi,
            'durasi_tambahan'    => (int) $durasiTambahan,
            'biaya_tambahan'     => $biayaTambahan,
            'waktu_perpanjangan' => $now,
        ]);

        $stmtPay = $pdo->prepare(
            "INSERT INTO Pembayaran (
                id_sesi, id_pengguna, tanggal_pembayaran,
                jenis_pembayaran, jumlah_bayar, metode_pembayaran
             ) VALUES (
                :id_sesi, :id_pengguna, :tanggal_pembayaran,
                'Perpanjangan', :jumlah_bayar, :metode_pembayaran
             )"
        );
        $stmtPay->execute([
            'id_sesi'            => (int) $idSesi,
            'id_pengguna'        => (int) $me['id_pengguna'],
            'tanggal_pembayaran' => $now,
            'jumlah_bayar'       => $biayaTambahan,
            'metode_pembayaran'  => $metode,
        ]);

        $stmtUpdSesi = $pdo->prepare(
            'UPDATE Sesi
             SET waktu_rencana_selesai = :new_rencana, total_biaya = :new_total
             WHERE id_sesi = :id_sesi'
        );
        $stmtUpdSesi->execute([
            'new_rencana' => $newRencana,
            'new_total'   => $newTotal,
            'id_sesi'     => (int) $idSesi,
        ]);

        $pdo->commit();

        set_flash(
            'success',
            'Perpanjangan +' . (int) $durasiTambahan . ' jam untuk unit ' . $sesi['kode_unit'] . ' berhasil dicatat (Biaya tambahan ' . format_rupiah($biayaTambahan) . ').'
        );
        redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Sesi extend error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal mencatat perpanjangan sesi. Semua perubahan dibatalkan.');
        redirect('modules/sesi/extend.php?id=' . (int) $idSesi);
    }
}

if ($action === 'finish') {
    $idSesi = filter_var($_POST['id_sesi'] ?? 0, FILTER_VALIDATE_INT);
    $statusUnitAkhir = (string) ($_POST['status_unit_akhir'] ?? 'Tersedia');

    if ($idSesi === false || $idSesi <= 0) {
        set_flash('danger', 'ID sesi tidak valid.');
        redirect('modules/sesi/index.php');
    }
    if (!in_array($statusUnitAkhir, ['Tersedia', 'Maintenance'], true)) {
        set_flash('danger', 'Status unit akhir tidak valid.');
        redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
    }
    if (!has_role(['Admin'])) {
        if ($statusUnitAkhir === 'Maintenance') {
            set_flash('danger', 'Hanya Admin yang dapat mengubah status unit menjadi Maintenance.');
            redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
        }
        $statusUnitAkhir = 'Tersedia';
    }

    try {
        $pdo->beginTransaction();

        $stmtSesi = $pdo->prepare(
            'SELECT s.id_sesi, s.id_unit, s.status_sesi, u.kode_unit
             FROM Sesi s
             JOIN Unit_PS u ON s.id_unit = u.id_unit
             WHERE s.id_sesi = :id
             FOR UPDATE'
        );
        $stmtSesi->execute(['id' => (int) $idSesi]);
        $sesi = $stmtSesi->fetch();

        if (!$sesi) {
            $pdo->rollBack();
            set_flash('danger', 'Data sesi tidak ditemukan.');
            redirect('modules/sesi/index.php');
        }
        if ($sesi['status_sesi'] !== 'Aktif') {
            $pdo->rollBack();
            set_flash('danger', 'Sesi ini sudah selesai dan tidak dapat diselesaikan lagi.');
            redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
        }

        $stmtPayChk = $pdo->prepare('SELECT COUNT(*) FROM Pembayaran WHERE id_sesi = :id');
        $stmtPayChk->execute(['id' => (int) $idSesi]);
        if ((int) $stmtPayChk->fetchColumn() < 1) {
            $pdo->rollBack();
            set_flash('danger', 'Sesi tidak dapat diselesaikan karena belum memiliki catatan pembayaran.');
            redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
        }

        $waktuSelesai = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d H:i:s');

        $stmtFinish = $pdo->prepare(
            "UPDATE Sesi
             SET waktu_selesai = :waktu_selesai, status_sesi = 'Selesai'
             WHERE id_sesi = :id_sesi"
        );
        $stmtFinish->execute([
            'waktu_selesai' => $waktuSelesai,
            'id_sesi'       => (int) $idSesi,
        ]);

        $stmtUnit = $pdo->prepare('UPDATE Unit_PS SET status_unit = :status_unit WHERE id_unit = :id_unit');
        $stmtUnit->execute([
            'status_unit' => $statusUnitAkhir,
            'id_unit'     => (int) $sesi['id_unit'],
        ]);

        $pdo->commit();

        set_flash(
            'success',
            'Sesi #' . (int) $idSesi . ' selesai. Status unit ' . $sesi['kode_unit'] . ' diperbarui menjadi ' . $statusUnitAkhir . '.'
        );
        redirect('modules/sesi/detail.php?id=' . (int) $idSesi);
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Sesi finish error: ' . $ex->getMessage());
        set_flash('danger', 'Gagal menyelesaikan sesi. Semua perubahan dibatalkan.');
        redirect('modules/sesi/finish.php?id=' . (int) $idSesi);
    }
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/sesi/index.php');