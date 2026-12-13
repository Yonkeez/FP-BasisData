<?php
$user = current_user();
$role = $user['role'] ?? '';
$activeMenu = $activeMenu ?? 'dashboard';
$isMobileNav = $isMobileNav ?? false;
?>
<div class="py-3">
    <div class="nav-heading">Utama</div>
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link <?= $activeMenu === 'dashboard' ? 'active' : '' ?>" href="<?= e(url('dashboard.php')) ?>">
                <span><i class="bi bi-speedometer2 me-2"></i>Dashboard</span>
            </a>
        </li>
    </ul>

    <?php if (in_array($role, ['Admin', 'Pegawai'], true)): ?>
        <div class="nav-heading mt-2">Data Master</div>
        <ul class="nav flex-column">
            <?php if ($role === 'Admin'): ?>
                <li class="nav-item">
                    <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                        <span><i class="bi bi-people me-2"></i>Pengguna</span>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 2</span>
                    </a>
                </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                    <span><i class="bi bi-person-badge me-2"></i>Pelanggan</span>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 2</span>
                </a>
            </li>
            <?php if ($role === 'Admin'): ?>
                <li class="nav-item">
                    <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                        <span><i class="bi bi-controller me-2"></i>Jenis Konsol</span>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 2</span>
                    </a>
                </li>
            <?php endif; ?>
            <li class="nav-item">
                <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                    <span><i class="bi bi-tags me-2"></i>Tarif</span>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 2</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                    <span><i class="bi bi-pc-display me-2"></i>Unit PS</span>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 2</span>
                </a>
            </li>
        </ul>

        <div class="nav-heading mt-2">Transaksi</div>
        <ul class="nav flex-column">
            <li class="nav-item">
                <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                    <span><i class="bi bi-play-circle me-2"></i>Sesi Rental</span>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 3</span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                    <span><i class="bi bi-list-ol me-2"></i>Antrean</span>
                    <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 5</span>
                </a>
            </li>
        </ul>
    <?php endif; ?>

    <div class="nav-heading mt-2">Laporan</div>
    <ul class="nav flex-column">
        <li class="nav-item">
            <a class="nav-link disabled" href="#" tabindex="-1" aria-disabled="true">
                <span><i class="bi bi-bar-chart-line me-2"></i>Laporan</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">Tahap 6</span>
            </a>
        </li>
    </ul>
</div>