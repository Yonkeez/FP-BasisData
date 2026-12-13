<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

if (!is_post()) {
    redirect('modules/pengguna/index.php');
}

require_csrf('modules/pengguna/index.php');

$pdo = get_db();
$me = current_user();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id_pengguna'] ?? 0);
    $nama = trim((string) ($_POST['nama_pengguna'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $role = (string) ($_POST['role'] ?? '');
    $noTelepon = trim((string) ($_POST['no_telepon'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    $backPath = $action === 'update' && $id > 0
        ? 'modules/pengguna/form.php?id=' . $id
        : 'modules/pengguna/form.php';

    if ($nama === '' || mb_strlen($nama) > 100) {
        set_flash('danger', 'Nama pengguna wajib diisi (maksimal 100 karakter).');
        redirect($backPath);
    }
    if ($username === '' || mb_strlen($username) > 50 || preg_match('/\s/', $username)) {
        set_flash('danger', 'Username wajib diisi, tanpa spasi, maksimal 50 karakter.');
        redirect($backPath);
    }
    if (!in_array($role, ['Admin', 'Pegawai', 'Pemilik'], true)) {
        set_flash('danger', 'Role pengguna tidak valid.');
        redirect($backPath);
    }
    if ($noTelepon !== '' && mb_strlen($noTelepon) > 20) {
        set_flash('danger', 'No. telepon maksimal 20 karakter.');
        redirect($backPath);
    }

    $teleponVal = $noTelepon === '' ? null : $noTelepon;

    try {
        if ($action === 'create') {
            if (mb_strlen($password) < 6) {
                set_flash('danger', 'Password wajib diisi minimal 6 karakter.');
                redirect($backPath);
            }

            $chk = $pdo->prepare('SELECT COUNT(*) FROM Pengguna WHERE username = :username');
            $chk->execute(['username' => $username]);
            if ((int) $chk->fetchColumn() > 0) {
                set_flash('danger', 'Username sudah digunakan. Pilih username lain.');
                redirect($backPath);
            }

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'INSERT INTO Pengguna (nama_pengguna, username, password, role, no_telepon)
                 VALUES (:nama, :username, :password, :role, :no_telepon)'
            );
            $stmt->execute([
                'nama'       => $nama,
                'username'   => $username,
                'password'   => $hash,
                'role'       => $role,
                'no_telepon' => $teleponVal,
            ]);

            set_flash('success', 'Pengguna baru berhasil ditambahkan.');
            redirect('modules/pengguna/index.php');
        }

        if ($id <= 0) {
            set_flash('danger', 'ID pengguna tidak valid.');
            redirect('modules/pengguna/index.php');
        }

        if ($id === (int) $me['id_pengguna'] && $role !== 'Admin') {
            set_flash('danger', 'Role akun yang sedang login tidak dapat diubah dari Admin.');
            redirect($backPath);
        }

        if ($password !== '' && mb_strlen($password) < 6) {
            set_flash('danger', 'Password baru minimal 6 karakter.');
            redirect($backPath);
        }

        $chk = $pdo->prepare('SELECT COUNT(*) FROM Pengguna WHERE username = :username AND id_pengguna <> :id');
        $chk->execute(['username' => $username, 'id' => $id]);
        if ((int) $chk->fetchColumn() > 0) {
            set_flash('danger', 'Username sudah digunakan oleh akun lain.');
            redirect($backPath);
        }

        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare(
                'UPDATE Pengguna
                 SET nama_pengguna = :nama, username = :username, password = :password, role = :role, no_telepon = :no_telepon
                 WHERE id_pengguna = :id'
            );
            $stmt->execute([
                'nama'       => $nama,
                'username'   => $username,
                'password'   => $hash,
                'role'       => $role,
                'no_telepon' => $teleponVal,
                'id'         => $id,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE Pengguna
                 SET nama_pengguna = :nama, username = :username, role = :role, no_telepon = :no_telepon
                 WHERE id_pengguna = :id'
            );
            $stmt->execute([
                'nama'       => $nama,
                'username'   => $username,
                'role'       => $role,
                'no_telepon' => $teleponVal,
                'id'         => $id,
            ]);
        }

        if ($id === (int) $me['id_pengguna']) {
            $_SESSION['user']['nama_pengguna'] = $nama;
            $_SESSION['user']['username'] = $username;
        }

        set_flash('success', 'Data pengguna berhasil diperbarui.');
        redirect('modules/pengguna/index.php');
    } catch (PDOException $ex) {
        if (is_duplicate_entry_error($ex)) {
            set_flash('danger', 'Username sudah terdaftar.');
            redirect($backPath);
        }
        error_log('Pengguna save error: ' . $ex->getMessage());
        set_flash('danger', 'Terjadi kesalahan saat menyimpan data pengguna.');
        redirect($backPath);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id_pengguna'] ?? 0);
    if ($id <= 0) {
        set_flash('danger', 'ID pengguna tidak valid.');
        redirect('modules/pengguna/index.php');
    }

    if ($id === (int) $me['id_pengguna']) {
        set_flash('danger', 'Anda tidak dapat menghapus akun yang sedang digunakan untuk login.');
        redirect('modules/pengguna/index.php');
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM Pengguna WHERE id_pengguna = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            set_flash('warning', 'Data pengguna tidak ditemukan.');
        } else {
            set_flash('success', 'Pengguna berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if (is_fk_constraint_error($ex)) {
            set_flash('danger', 'Pengguna tidak dapat dihapus karena masih direferensikan oleh data sesi, keterlibatan pelanggan, atau pembayaran.');
        } else {
            error_log('Pengguna delete error: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus data pengguna.');
        }
    }
    redirect('modules/pengguna/index.php');
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/pengguna/index.php');