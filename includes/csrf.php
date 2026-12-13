<?php

/**
 * Menghasilkan atau mengembalikan CSRF token aktif dalam session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Mengembalikan tag input hidden berisi CSRF token.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Memvalidasi CSRF token yang dikirim dari form POST.
 */
function verify_csrf_token(?string $token): bool
{
    if (!is_string($token) || $token === '' || empty($_SESSION['csrf_token'])) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Menolak request POST dengan token CSRF yang tidak valid.
 */
function require_csrf(?string $redirectPath = null): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!verify_csrf_token(is_string($token) ? $token : null)) {
        if ($redirectPath !== null) {
            set_flash('danger', 'Permintaan tidak valid atau sesi form kedaluwarsa. Silakan coba lagi.');
            redirect($redirectPath);
        }
        http_response_code(400);
        exit('Permintaan tidak valid (CSRF token tidak cocok).');
    }
}