<?php
/**
 * Template konfigurasi koneksi database lokal.
 * Salin file ini menjadi config/database.local.php dan sesuaikan kredensial MySQL Anda.
 * File database.local.php diabaikan oleh Git (.gitignore) agar kredensial tidak ter-commit.
 */
return [
    'host'     => '127.0.0.1',
    'port'     => 3306,
    'dbname'   => 'rental_ps',
    'username' => 'root',
    'password' => '',
    'charset'  => 'utf8mb4',
];