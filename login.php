<?php
require_once __DIR__ . '/includes/init.php';

if (is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$usernameInput = '';

if (is_post()) {
    $token = $_POST['csrf_token'] ?? null;
    $usernameInput = trim((string) ($_POST['username'] ?? ''));
    $passwordInput = (string) ($_POST['password'] ?? '');

    if (!verify_csrf_token(is_string($token) ? $token : null)) {
        $error = 'Sesi form tidak valid atau kedaluwarsa. Silakan coba lagi.';
    } elseif ($usernameInput === '' || $passwordInput === '') {
        $error = 'Username dan password wajib diisi.';
    } else {
        try {
            $pdo = get_db();
            $stmt = $pdo->prepare(
                'SELECT id_pengguna, nama_pengguna, username, password, role
                 FROM Pengguna
                 WHERE username = :username
                 LIMIT 1'
            );
            $stmt->execute(['username' => $usernameInput]);
            $user = $stmt->fetch();

            if ($user && password_verify($passwordInput, $user['password'])) {
                login_user($user);
                set_flash('success', 'Selamat datang, ' . $user['nama_pengguna'] . '.');
                redirect('dashboard.php');
            }

            $error = 'Username atau password salah.';
        } catch (PDOException $ex) {
            error_log('Login query failed: ' . $ex->getMessage());
            $error = 'Terjadi gangguan saat memproses login. Silakan coba beberapa saat lagi.';
        }
    }
}

$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(APP_NAME) ?></title>
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('rental_ps_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-bs-theme', saved);
                }
            } catch (e) {}
        })();
    </script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="position-fixed top-0 end-0 p-3">
    <button type="button" class="btn btn-outline-secondary btn-sm" id="themeToggleBtn" aria-label="Ubah tema">
        <i class="bi bi-moon-stars-fill"></i>
        <span class="theme-label ms-1">Dark</span>
    </button>
</div>

<div class="login-wrapper">
    <div class="card shadow-sm login-card">
        <div class="card-body p-4 p-md-5">
            <div class="text-center mb-4">
                <div class="display-6 text-primary mb-2">
                    <i class="bi bi-controller"></i>
                </div>
                <h1 class="h4 fw-bold mb-1"><?= e(APP_NAME) ?></h1>
                <p class="text-secondary small mb-0">Masuk untuk mengelola operasional rental PlayStation</p>
            </div>

            <?php foreach ($flashes as $flash): ?>
                <?php
                $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true)
                    ? $flash['type']
                    : 'info';
                ?>
                <div class="alert alert-<?= e($alertType) ?> py-2 small" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php endforeach; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger py-2 small" role="alert">
                    <i class="bi bi-exclamation-circle me-1"></i><?= e($error) ?>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('login.php')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label for="username" class="form-label">Username</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-person"></i></span>
                        <input
                            type="text"
                            class="form-control"
                            id="username"
                            name="username"
                            value="<?= e($usernameInput) ?>"
                            autocomplete="username"
                            required
                            autofocus
                        >
                    </div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock"></i></span>
                        <input
                            type="password"
                            class="form-control"
                            id="password"
                            name="password"
                            autocomplete="current-password"
                            required
                        >
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Masuk
                </button>
            </form>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(url('assets/js/app.js')) ?>"></script>
</body>
</html>