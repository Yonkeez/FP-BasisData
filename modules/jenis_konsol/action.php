<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

if (!is_post()) {
    redirect('modules/jenis_konsol/index.php');
}

require_csrf('modules/jenis_konsol/index.php');

$pdo = get_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id_jenis'] ?? 0);
    $nama = trim((string) ($_POST['nama_jenis'] ?? ''));
    $keterangan = trim((string) ($_POST['keterangan'] ?? ''));

    $backPath = $action === 'update' && $id > 0
        ? 'modules/jenis_konsol/form.php?id=' . $id
        : 'modules/jenis_konsol/form.php';

    if ($nama === '' || mb_strlen($nama) > 10) {
        set_flash('danger', 'Nama jenis konsol wajib diisi (maksimal 10 karakter).');
        redirect($backPath);
    }
    if ($keterangan !== '' && mb_strlen($keterangan) > 255) {
        set_flash('danger', 'Keterangan maksimal 255 karakter.');
        redirect($backPath);
    }

    $ketVal = $keterangan === '' ? null : $keterangan;

    try {
        if ($action === 'create') {
            $chk = $pdo->prepare('SELECT COUNT(*) FROM Jenis_Konsol WHERE nama_jenis = :nama');
            $chk->execute(['nama' => $nama]);
            if ((int) $chk->fetchColumn() > 0) {
                set_flash('danger', 'Nama jenis konsol sudah terdaftar.');
                redirect($backPath);
            }

            $stmt = $pdo->prepare('INSERT INTO Jenis_Konsol (nama_jenis, keterangan) VALUES (:nama, :ket)');
            $stmt->execute(['nama' => $nama, 'ket' => $ketVal]);
            set_flash('success', 'Jenis konsol baru berhasil ditambahkan.');
            redirect('modules/jenis_konsol/index.php');
        }

        if ($id <= 0) {
            set_flash('danger', 'ID jenis konsol tidak valid.');
            redirect('modules/jenis_konsol/index.php');
        }

        $chk = $pdo->prepare('SELECT COUNT(*) FROM Jenis_Konsol WHERE nama_jenis = :nama AND id_jenis <> :id');
        $chk->execute(['nama' => $nama, 'id' => $id]);
        if ((int) $chk->fetchColumn() > 0) {
            set_flash('danger', 'Nama jenis konsol sudah digunakan oleh data lain.');
            redirect($backPath);
        }

        $stmt = $pdo->prepare('UPDATE Jenis_Konsol SET nama_jenis = :nama, keterangan = :ket WHERE id_jenis = :id');
        $stmt->execute(['nama' => $nama, 'ket' => $ketVal, 'id' => $id]);
        set_flash('success', 'Data jenis konsol berhasil diperbarui.');
        redirect('modules/jenis_konsol/index.php');
    } catch (PDOException $ex) {
        if (is_duplicate_entry_error($ex)) {
            set_flash('danger', 'Nama jenis konsol sudah ada.');
            redirect($backPath);
        }
        error_log('Jenis_Konsol save error: ' . $ex->getMessage());
        set_flash('danger', 'Terjadi kesalahan saat menyimpan jenis konsol.');
        redirect($backPath);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id_jenis'] ?? 0);
    if ($id <= 0) {
        set_flash('danger', 'ID jenis konsol tidak valid.');
        redirect('modules/jenis_konsol/index.php');
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM Jenis_Konsol WHERE id_jenis = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            set_flash('warning', 'Data jenis konsol tidak ditemukan.');
        } else {
            set_flash('success', 'Jenis konsol berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if (is_fk_constraint_error($ex)) {
            set_flash('danger', 'Jenis konsol tidak dapat dihapus karena masih digunakan oleh data Tarif, Unit PS, atau Antrean.');
        } else {
            error_log('Jenis_Konsol delete error: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus data jenis konsol.');
        }
    }
    redirect('modules/jenis_konsol/index.php');
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/jenis_konsol/index.php');