<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin', 'Pegawai']);

if (!is_post()) {
    redirect('modules/pelanggan/index.php');
}

require_csrf('modules/pelanggan/index.php');

$pdo = get_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id_pelanggan'] ?? 0);
    $nama = trim((string) ($_POST['nama_panggilan'] ?? ''));

    $backPath = $action === 'update' && $id > 0
        ? 'modules/pelanggan/form.php?id=' . $id
        : 'modules/pelanggan/form.php';

    if ($nama === '' || mb_strlen($nama) > 50) {
        set_flash('danger', 'Nama panggilan wajib diisi (maksimal 50 karakter).');
        redirect($backPath);
    }

    try {
        if ($action === 'create') {
            $stmt = $pdo->prepare('INSERT INTO Pelanggan (nama_panggilan) VALUES (:nama)');
            $stmt->execute(['nama' => $nama]);
            set_flash('success', 'Pelanggan baru berhasil ditambahkan.');
            redirect('modules/pelanggan/index.php');
        }

        if ($id <= 0) {
            set_flash('danger', 'ID pelanggan tidak valid.');
            redirect('modules/pelanggan/index.php');
        }

        $stmt = $pdo->prepare('UPDATE Pelanggan SET nama_panggilan = :nama WHERE id_pelanggan = :id');
        $stmt->execute(['nama' => $nama, 'id' => $id]);
        set_flash('success', 'Data pelanggan berhasil diperbarui.');
        redirect('modules/pelanggan/index.php');
    } catch (PDOException $ex) {
        error_log('Pelanggan save error: ' . $ex->getMessage());
        set_flash('danger', 'Terjadi kesalahan saat menyimpan data pelanggan.');
        redirect($backPath);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id_pelanggan'] ?? 0);
    if ($id <= 0) {
        set_flash('danger', 'ID pelanggan tidak valid.');
        redirect('modules/pelanggan/index.php');
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM Pelanggan WHERE id_pelanggan = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            set_flash('warning', 'Data pelanggan tidak ditemukan.');
        } else {
            set_flash('success', 'Pelanggan berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if (is_fk_constraint_error($ex)) {
            set_flash('danger', 'Pelanggan tidak dapat dihapus karena masih tercatat pada riwayat sesi rental.');
        } else {
            error_log('Pelanggan delete error: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus data pelanggan.');
        }
    }
    redirect('modules/pelanggan/index.php');
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/pelanggan/index.php');