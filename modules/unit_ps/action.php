<?php
require_once __DIR__ . '/../../includes/init.php';
require_role(['Admin']);

if (!is_post()) {
    redirect('modules/unit_ps/index.php');
}

require_csrf('modules/unit_ps/index.php');

$pdo = get_db();
$action = (string) ($_POST['action'] ?? '');

if ($action === 'create' || $action === 'update') {
    $id = (int) ($_POST['id_unit'] ?? 0);
    $idJenis = (int) ($_POST['id_jenis'] ?? 0);
    $kodeUnit = trim((string) ($_POST['kode_unit'] ?? ''));
    $statusUnit = (string) ($_POST['status_unit'] ?? '');

    $backPath = $action === 'update' && $id > 0
        ? 'modules/unit_ps/form.php?id=' . $id
        : 'modules/unit_ps/form.php';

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

    if ($kodeUnit === '' || mb_strlen($kodeUnit) > 20) {
        set_flash('danger', 'Kode unit wajib diisi (maksimal 20 karakter).');
        redirect($backPath);
    }

    if (!in_array($statusUnit, ['Tersedia', 'Digunakan', 'Maintenance'], true)) {
        set_flash('danger', 'Status unit tidak valid.');
        redirect($backPath);
    }

    try {
        if ($action === 'create') {
            if ($statusUnit === 'Digunakan') {
                set_flash('danger', 'Unit baru tidak dapat langsung berstatus Digunakan tanpa sesi aktif.');
                redirect($backPath);
            }

            $chkKode = $pdo->prepare('SELECT COUNT(*) FROM Unit_PS WHERE kode_unit = :kode');
            $chkKode->execute(['kode' => $kodeUnit]);
            if ((int) $chkKode->fetchColumn() > 0) {
                set_flash('danger', 'Kode unit sudah digunakan.');
                redirect($backPath);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO Unit_PS (id_jenis, kode_unit, status_unit)
                 VALUES (:id_jenis, :kode_unit, :status_unit)'
            );
            $stmt->execute([
                'id_jenis'    => $idJenis,
                'kode_unit'   => $kodeUnit,
                'status_unit' => $statusUnit,
            ]);
            set_flash('success', 'Unit PS baru berhasil ditambahkan.');
            redirect('modules/unit_ps/index.php');
        }

        if ($id <= 0) {
            set_flash('danger', 'ID unit tidak valid.');
            redirect('modules/unit_ps/index.php');
        }

        $chkActive = $pdo->prepare("SELECT COUNT(*) FROM Sesi WHERE id_unit = :id AND status_sesi = 'Aktif'");
        $chkActive->execute(['id' => $id]);
        $activeCount = (int) $chkActive->fetchColumn();

        if ($activeCount > 0 && $statusUnit !== 'Digunakan') {
            set_flash('danger', 'Status unit tidak dapat diubah selama masih memiliki sesi aktif.');
            redirect($backPath);
        }
        if ($activeCount === 0 && $statusUnit === 'Digunakan') {
            set_flash('danger', 'Status Digunakan diatur otomatis saat sesi rental aktif.');
            redirect($backPath);
        }

        $chkKode = $pdo->prepare('SELECT COUNT(*) FROM Unit_PS WHERE kode_unit = :kode AND id_unit <> :id');
        $chkKode->execute(['kode' => $kodeUnit, 'id' => $id]);
        if ((int) $chkKode->fetchColumn() > 0) {
            set_flash('danger', 'Kode unit sudah digunakan oleh unit lain.');
            redirect($backPath);
        }

        $stmt = $pdo->prepare(
            'UPDATE Unit_PS
             SET id_jenis = :id_jenis, kode_unit = :kode_unit, status_unit = :status_unit
             WHERE id_unit = :id'
        );
        $stmt->execute([
            'id_jenis'    => $idJenis,
            'kode_unit'   => $kodeUnit,
            'status_unit' => $statusUnit,
            'id'          => $id,
        ]);
        set_flash('success', 'Data unit PS berhasil diperbarui.');
        redirect('modules/unit_ps/index.php');
    } catch (PDOException $ex) {
        if (is_duplicate_entry_error($ex)) {
            set_flash('danger', 'Kode unit sudah terdaftar.');
            redirect($backPath);
        }
        error_log('Unit_PS save error: ' . $ex->getMessage());
        set_flash('danger', 'Terjadi kesalahan saat menyimpan data unit PS.');
        redirect($backPath);
    }
}

if ($action === 'delete') {
    $id = (int) ($_POST['id_unit'] ?? 0);
    if ($id <= 0) {
        set_flash('danger', 'ID unit tidak valid.');
        redirect('modules/unit_ps/index.php');
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM Unit_PS WHERE id_unit = :id');
        $stmt->execute(['id' => $id]);
        if ($stmt->rowCount() === 0) {
            set_flash('warning', 'Data unit PS tidak ditemukan.');
        } else {
            set_flash('success', 'Unit PS berhasil dihapus.');
        }
    } catch (PDOException $ex) {
        if (is_fk_constraint_error($ex)) {
            set_flash('danger', 'Unit PS tidak dapat dihapus karena masih direferensikan oleh riwayat sesi atau antrean.');
        } else {
            error_log('Unit_PS delete error: ' . $ex->getMessage());
            set_flash('danger', 'Gagal menghapus data unit PS.');
        }
    }
    redirect('modules/unit_ps/index.php');
}

set_flash('danger', 'Aksi tidak dikenali.');
redirect('modules/unit_ps/index.php');