<?php

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Mengembalikan data pengguna yang sedang login atau null jika belum login.
 */
function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

/**
 * Memeriksa apakah pengguna sudah login.
 */
function is_logged_in(): bool
{
    return current_user() !== null;
}

/**
 * Menyimpan identitas pengguna ke session setelah regenerasi session ID.
 */
function login_user(array $userRow): void
{
    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id_pengguna'   => (int) $userRow['id_pengguna'],
        'nama_pengguna' => (string) $userRow['nama_pengguna'],
        'username'      => (string) $userRow['username'],
        'role'          => (string) $userRow['role'],
    ];
    unset($_SESSION['csrf_token']);
}

/**
 * Menghapus seluruh data autentikasi dan mengakhiri session.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool) $params['secure'],
            (bool) $params['httponly']
        );
    }
    session_destroy();
}

/**
 * Memeriksa apakah role pengguna saat ini termasuk dalam daftar role yang diizinkan.
 */
function has_role(array $roles): bool
{
    $user = current_user();
    if ($user === null) {
        return false;
    }
    return in_array($user['role'], $roles, true);
}

/**
 * Mewajibkan pengguna sudah login sebelum mengakses halaman.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman ini.');
        redirect('login.php');
    }
}

/**
 * Mewajibkan pengguna memiliki salah satu role tertentu di backend.
 */
function require_role(array $roles): void
{
    require_login();
    if (!has_role($roles)) {
        http_response_code(403);
        $pageTitle = 'Akses Ditolak';
        require __DIR__ . '/header.php';
        echo '<div class="card border-danger shadow-sm"><div class="card-body">';
        echo '<h5 class="text-danger mb-2"><i class="bi bi-shield-exclamation me-2"></i>Akses Ditolak (403)</h5>';
        echo '<p class="mb-3">Anda tidak memiliki hak akses untuk membuka halaman ini.</p>';
        echo '<a href="' . e(url('dashboard.php')) . '" class="btn btn-primary btn-sm">Kembali ke Dashboard</a>';
        echo '</div></div>';
        require __DIR__ . '/footer.php';
        exit;
    }
}