<?php

/**
 * Mengembalikan instance koneksi PDO tunggal ke database rental_ps.
 */
function get_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $configPath = __DIR__ . '/../config/database.local.php';
    if (!is_file($configPath)) {
        error_log('Database config missing: config/database.local.php');
        render_db_error('Konfigurasi database lokal belum tersedia. Salin config/database.example.php menjadi config/database.local.php.');
    }

    $cfg = require $configPath;
    $host = $cfg['host'] ?? '127.0.0.1';
    $port = (int) ($cfg['port'] ?? 3306);
    $dbname = $cfg['dbname'] ?? 'rental_ps';
    $charset = $cfg['charset'] ?? 'utf8mb4';
    $username = $cfg['username'] ?? 'root';
    $password = $cfg['password'] ?? '';

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);

    try {
        $pdo = new PDO($dsn, $username, $password, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        error_log('Database connection failed: ' . $ex->getMessage());
        render_db_error('Tidak dapat terhubung ke database saat ini. Pastikan layanan MySQL Laragon aktif dan konfigurasi sudah benar.');
    }

    return $pdo;
}

/**
 * Menampilkan pesan error database yang ramah tanpa stack trace atau kredensial.
 */
function render_db_error(string $message): void
{
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">';
    echo '<title>Kesalahan Database - ' . e(APP_NAME) . '</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '</head><body class="bg-light d-flex align-items-center min-vh-100"><div class="container"><div class="row justify-content-center"><div class="col-md-6">';
    echo '<div class="card shadow-sm border-danger"><div class="card-body p-4">';
    echo '<h5 class="text-danger mb-2">Gangguan Koneksi Database</h5>';
    echo '<p class="mb-0 text-secondary">' . e($message) . '</p>';
    echo '</div></div></div></div></div></body></html>';
    exit;
}