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
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(url('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="bg-light">
<div class="login-wrapper">
    <div class="card shadow-sm border-0 login-card">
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
</body>
</html>