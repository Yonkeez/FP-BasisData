<?php
$user = current_user();
$pageTitle = $pageTitle ?? APP_NAME;
$flashes = get_flashes();
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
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
<nav class="navbar navbar-expand-lg navbar-dark app-navbar sticky-top shadow-sm">
    <div class="container-fluid">
        <button class="btn btn-outline-light btn-sm d-lg-none me-2" type="button" data-bs-toggle="offcanvas" data-bs-target="#mobileSidebar" aria-controls="mobileSidebar" aria-label="Toggle navigasi">
            <i class="bi bi-list"></i>
        </button>
        <a class="navbar-brand fw-semibold" href="<?= e(url('dashboard.php')) ?>">
            <i class="bi bi-controller me-2 text-primary"></i><?= e(APP_NAME) ?>
        </a>
        <div class="d-flex align-items-center ms-auto gap-2 gap-sm-3">
            <button type="button" class="btn btn-outline-light btn-sm" id="themeToggleBtn" aria-label="Ubah tema">
                <i class="bi bi-moon-stars-fill"></i>
                <span class="theme-label d-none d-md-inline ms-1">Dark</span>
            </button>
            <?php if ($user !== null): ?>
                <div class="text-light small text-end d-none d-sm-block">
                    <div class="fw-semibold"><?= e($user['nama_pengguna']) ?></div>
                    <span class="badge text-bg-primary"><?= e($user['role']) ?></span>
                </div>
                <form action="<?= e(url('logout.php')) ?>" method="post" class="m-0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn-outline-light btn-sm">
                        <i class="bi bi-box-arrow-right me-1"></i>Logout
                    </button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</nav>

<div class="offcanvas offcanvas-start bg-dark text-light d-lg-none" tabindex="-1" id="mobileSidebar" aria-labelledby="mobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-secondary">
        <h5 class="offcanvas-title" id="mobileSidebarLabel"><?= e(APP_NAME) ?></h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Tutup"></button>
    </div>
    <div class="offcanvas-body p-0 app-sidebar w-100 d-block">
        <?php $isMobileNav = true; require __DIR__ . '/sidebar.php'; ?>
    </div>
</div>

<div class="app-wrapper">
    <aside class="app-sidebar d-none d-lg-block">
        <?php $isMobileNav = false; require __DIR__ . '/sidebar.php'; ?>
    </aside>

    <main class="app-main">
        <?php foreach ($flashes as $flash): ?>
            <?php
            $alertType = in_array($flash['type'], ['success', 'danger', 'warning', 'info'], true)
                ? $flash['type']
                : 'info';
            $autoDismiss = $alertType !== 'danger' ? 'true' : 'false';
            ?>
            <div class="alert alert-<?= e($alertType) ?> alert-dismissible fade show" role="alert" data-auto-dismiss="<?= e($autoDismiss) ?>">
                <?= e($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endforeach; ?>