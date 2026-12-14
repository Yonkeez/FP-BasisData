<?php

/**
 * Escape string untuk output HTML yang aman dari XSS.
 */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Membentuk URL aplikasi relatif terhadap BASE_URL.
 */
function url(string $path = ''): string
{
    $clean = ltrim($path, '/');
    return $clean === '' ? BASE_URL . '/' : BASE_URL . '/' . $clean;
}

/**
 * Mengarahkan browser ke path aplikasi lalu menghentikan eksekusi.
 */
function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

/**
 * Menyimpan pesan notifikasi sementara (flash message) di session.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flashes'][] = [
        'type'    => $type,
        'message' => $message,
    ];
}

/**
 * Mengambil dan menghapus seluruh flash message dari session.
 */
function get_flashes(): array
{
    $flashes = $_SESSION['flashes'] ?? [];
    unset($_SESSION['flashes']);
    return is_array($flashes) ? $flashes : [];
}

/**
 * Memformat angka menjadi tampilan mata uang Rupiah.
 */
function format_rupiah($amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

/**
 * Memformat string DATETIME MySQL menjadi tampilan ringkas.
 */
function format_datetime(?string $dt): string
{
    if ($dt === null || trim($dt) === '') {
        return '-';
    }
    $ts = strtotime($dt);
    return $ts === false ? e($dt) : date('d/m/Y H:i', $ts);
}

/**
 * Memformat string DATE MySQL (YYYY-MM-DD) menjadi d/m/Y.
 */
function format_date(?string $d): string
{
    if ($d === null || trim($d) === '') {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('Y-m-d', $d);
    if ($dt !== false) {
        return $dt->format('d/m/Y');
    }
    $ts = strtotime($d);
    return $ts === false ? e($d) : date('d/m/Y', $ts);
}

/**
 * Memeriksa apakah PDOException disebabkan oleh constraint Foreign Key (MySQL 1451).
 */
function is_fk_constraint_error(PDOException $ex): bool
{
    return $ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1451;
}

/**
 * Memeriksa apakah PDOException disebabkan oleh duplikasi nilai UNIQUE (MySQL 1062).
 */
function is_duplicate_entry_error(PDOException $ex): bool
{
    return $ex->getCode() === '23000' && (int) ($ex->errorInfo[1] ?? 0) === 1062;
}

/**
 * Memeriksa apakah request saat ini menggunakan metode POST.
 */
function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/**
 * Menghitung status waktu sesi aktif (apakah sudah melewati waktu_rencana_selesai atau masih tersisa).
 */
function get_session_time_status(?string $waktuRencanaSelesai, string $statusSesi): array
{
    if ($statusSesi !== 'Aktif' || $waktuRencanaSelesai === null || trim($waktuRencanaSelesai) === '') {
        return ['is_overtime' => false, 'label' => ''];
    }

    $tz = new DateTimeZone('Asia/Jakarta');
    try {
        $now = new DateTimeImmutable('now', $tz);
        $planned = new DateTimeImmutable($waktuRencanaSelesai, $tz);
    } catch (Throwable $ex) {
        return ['is_overtime' => false, 'label' => ''];
    }

    $diffSec = $now->getTimestamp() - $planned->getTimestamp();
    $absMin = (int) floor(abs($diffSec) / 60);
    $hours = intdiv($absMin, 60);
    $mins = $absMin % 60;

    if ($hours > 0 && $mins > 0) {
        $durText = "{$hours} jam {$mins} mnt";
    } elseif ($hours > 0) {
        $durText = "{$hours} jam";
    } else {
        $durText = max(1, $mins) . ' mnt';
    }

    if ($diffSec > 0) {
        return [
            'is_overtime' => true,
            'label'       => 'Lewat ' . $durText,
        ];
    }

    return [
        'is_overtime' => false,
        'label'       => 'Sisa ' . $durText,
    ];
}

/**
 * Mengembalikan URL gambar konsol dari assets/img/{slug}.{png|jpg|jpeg|webp|svg} bila tersedia.
 */
function get_console_image_url(string $namaJenis): ?string
{
    $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $namaJenis));
    if ($slug === '') {
        return null;
    }

    $baseDir = __DIR__ . '/../assets/img/';
    foreach (['png', 'jpg', 'jpeg', 'webp', 'svg'] as $ext) {
        $fileName = $slug . '.' . $ext;
        if (is_file($baseDir . $fileName)) {
            return url('assets/img/' . $fileName);
        }
    }

    return null;
}