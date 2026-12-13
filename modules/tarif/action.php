<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

if (!is_post()) {
    redirect('modules/tarif/index.php');
}

require_csrf('modules/tarif/index.php');

$pdo = get_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id_tarif'] ?? 0);
    $idJenis = (int) ($_POST['id_jenis'] ?? 0);
    $hargaRaw = trim((string) ($_POST['harga_per_jam'] ?? ''));
    $berlaku = trim((string) ($_POST['berlaku_mulai'] ?? ''));

    $backPath = $action === 'update' && $id > 0
        ? 'modules/tarif/form.php?id=' . $id
        : 'modules/tarif/form.php';

    if ($idJenis <= 0) {
        set_flash('danger', 'Jenis konsol wajib dipilih.');
        redirect($backPath);
    }

    $chkJenis = $pdo->prepare('SELECT COUNT(*) FROM Jenis_Konsol WHERE id_jenis = :id');
    $chkJenis->execute(['id' => $idJenis]);
    if ((int) $chkJenis->fetchColumn() === 0) {
        set_flash('danger', 'Jenis konsol yang dipilih tidak valid.');
        redirect($backPath);
    }

    if ($hargaRaw === '' || !is_numeric($hargaRaw) || (float) $hargaRaw <= 0) {
        set_flash('danger', 'Harga per jam harus berupa angka lebih besar dari 0.');
        redirect($backPath);
    }
    $harga = round((float) $hargaRaw, 2);

    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $berlaku);
    if ($dt === false || $dt->format('Y-m-d') !== $berlaku) {
        set_flash('danger', 'Tanggal berlaku mulai tidak valid.');
        redirect($backPath);
    }

    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare(
                'INSERT INTO Tarif (id_jenis, harga_per_jam, berlaku_mulai)
                 VALUES (:id_jenis, :harga, :berlaku)'
            );
            $stmt->execute([
                'id_jenis' => $idJenis,
                'harga'    => $harga,
                'berlaku'  => $berlaku,
            ]);
            set_flash('success', 'Tarif baru berhasil ditambahkan.');
            redirect('modules/tarif/index.php');
        }

        if ($id <= 0) {
            set_flash('danger', 'ID tarif tidak valid.');
            redirect('modules/tarif/index.php');
        }

        $stmt = $pdo->prepare(
            'UPDATE Tarif
             SET id_jenis = :id_jenis, harga_per_jam = :harga, berlaku_mulai = :berlaku
             WHERE id_tarif = :id'
        );
        $stmt->execute([
            'id_jenis' => $idJenis,
            'harga'    => $harga,
            'berlaku'  => $berlaku,
            'id'       => $id,
        ]);
        set_flash('success', 'Data tarif berhasil diperbarui.');
        redirect('modules/tarif/index.php');
    } catch (PDOException $ex) {
        error_log('Tarif save error: ' . $ex->getMessage());
        set_flash('danger', 'Terjadi kesalahan saat menyimpan data tarif.');
        redirect($backPath);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id_tarif'] ?? 0);
    if ($id <= 0) {
        set_flash('danger', 'ID tarif tidak valid.');
        redirect('modules/tarif/index.php');
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM Tarif WHERE id_tarif = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            set_flash('warning', 'Data tarif tidak ditemukan.');
        } else {
            set_flash('success', 'Tarif berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if (is_fk_constraint_error($ex)) {
            set_flash('danger', 'Tarif tidak dapat dihapus karena masih direferensikan oleh riwayat sesi rental.');
        } else {
            error_log('Tarif delete error: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus data tarif.');
        }
    }
    redirect('modules/tarif/index.php');
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/tarif/index.php');