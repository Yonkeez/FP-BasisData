<?php
require_once __DIR__ . '/includes/init.php';

if (is_post()) {
    $token = $_POST['csrf_token'] ?? null;
    if (verify_csrf_token(is_string($token) ? $token : null)) {
        logout_user();
        session_start();
        session_regenerate_id(true);
        set_flash('success', 'Anda telah berhasil logout.');
        redirect('login.php');
    }
    set_flash('danger', 'Permintaan logout tidak valid.');
    redirect(is_logged_in() ? 'dashboard.php' : 'login.php');
}

if (is_logged_in()) {
    set_flash('warning', 'Gunakan tombol Logout untuk keluar dari sistem.');
    redirect('dashboard.php');
}

redirect('login.php');