<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

/**
 * Mengembalikan koneksi PDO tunggal ke MySQL/MariaDB.
 */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        DB_HOST,
        DB_PORT,
        DB_NAME
    );

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $e) {
        http_response_code(500);
        $pesan = 'Gagal terhubung ke database "' . htmlspecialchars(DB_NAME, ENT_QUOTES, 'UTF-8')
            . '". Pastikan MySQL di Laragon aktif dan file database.sql sudah diimpor.';
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Koneksi Database Gagal</title></head>'
            . '<body style="font-family:system-ui,sans-serif;max-width:600px;margin:48px auto;padding:24px;border:1px solid #fca5a5;background:#fef2f2;border-radius:12px;color:#7f1d1d">'
            . '<h2>Koneksi Database Gagal</h2><p>' . $pesan . '</p>'
            . '<p style="font-size:13px;color:#991b1b">Detail: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p>'
            . '</body></html>');
    }

    return $pdo;
}

/**
 * Memastikan kolom review_token & pesanan_id ada pada database yang sudah terlanjur diimpor sebelumnya.
 */
function pastikan_kolom_ulasan(PDO $pdo): void
{
    static $sudahCek = false;
    if ($sudahCek) {
        return;
    }
    $sudahCek = true;

    $cek = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );

    $cek->execute([DB_NAME, 'pesanan', 'review_token']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN review_token VARCHAR(64) DEFAULT NULL UNIQUE AFTER sudah_dicatat_kas');
    }

    $cek->execute([DB_NAME, 'ulasan', 'pesanan_id']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE ulasan ADD COLUMN pesanan_id INT DEFAULT NULL UNIQUE AFTER id');
    }
}

