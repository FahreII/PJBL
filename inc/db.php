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
        error_log('[DB Error] ' . $e->getMessage());
        http_response_code(500);
        $pesan = 'Layanan sedang mengalami gangguan koneksi database. Pastikan MySQL di Laragon aktif dan database sudah siap.';
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>Koneksi Database Gagal</title></head>'
            . '<body style="font-family:system-ui,sans-serif;max-width:600px;margin:48px auto;padding:24px;border:1px solid #fca5a5;background:#fef2f2;border-radius:12px;color:#7f1d1d">'
            . '<h2>Koneksi Database Gagal</h2><p>' . htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') . '</p>'
            . '</body></html>');
    }

    return $pdo;
}

/**
 * Memastikan kolom tambahan (review_token, foto_referensi, ulasan.pesanan_id) ada pada database lama.
 */
function pastikan_kolom_ulasan(PDO $pdo): void
{
    static $sudahCek = false;
    if ($sudahCek) {
        return;
    }
    $sudahCek = true;

    $versiTarget = '2026-12-10-v7';
    try {
        $stmtVer = $pdo->prepare("SELECT nilai FROM pengaturan WHERE kunci = 'schema_version' LIMIT 1");
        $stmtVer->execute();
        if ($stmtVer->fetchColumn() === $versiTarget) {
            return;
        }
    } catch (Throwable $e) {
        // Tabel pengaturan belum ada di DB lama; lanjutkan migrasi sekali saja.
    }

    $cek = $pdo->prepare(
        'SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?'
    );

    $cek->execute([DB_NAME, 'pesanan', 'tracking_token']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN tracking_token VARCHAR(64) DEFAULT NULL UNIQUE AFTER sudah_dicatat_kas');
    }
    $tanpaTrack = $pdo->query('SELECT id FROM pesanan WHERE tracking_token IS NULL')->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($tanpaTrack)) {
        $updTrack = $pdo->prepare('UPDATE pesanan SET tracking_token = ? WHERE id = ?');
        foreach ($tanpaTrack as $oid) {
            $updTrack->execute([bin2hex(random_bytes(16)), (int) $oid]);
        }
    }

    $cek->execute([DB_NAME, 'pesanan', 'review_token']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN review_token VARCHAR(64) DEFAULT NULL UNIQUE AFTER sudah_dicatat_kas');
    }

    $cek->execute([DB_NAME, 'pesanan', 'foto_referensi']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN foto_referensi VARCHAR(255) DEFAULT NULL AFTER catatan');
    }

    $cek->execute([DB_NAME, 'pesanan', 'metode_bayar']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec("ALTER TABLE pesanan ADD COLUMN metode_bayar ENUM('qris', 'transfer_bank', 'konfirmasi_wa') NOT NULL DEFAULT 'konfirmasi_wa' AFTER foto_referensi, ADD COLUMN bukti_bayar VARCHAR(255) DEFAULT NULL AFTER metode_bayar");
    } else {
        $stmtColType = $pdo->prepare('SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
        $stmtColType->execute([DB_NAME, 'pesanan', 'metode_bayar']);
        $colType = (string) ($stmtColType->fetchColumn() ?: '');
        if ($colType !== '' && !str_contains($colType, 'transfer_bank')) {
            $pdo->exec("ALTER TABLE pesanan MODIFY COLUMN metode_bayar ENUM('qris', 'transfer_bank', 'konfirmasi_wa') NOT NULL DEFAULT 'konfirmasi_wa'");
        }
    }

    $cek->execute([DB_NAME, 'pesanan', 'estimasi_sampai']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN estimasi_sampai VARCHAR(120) DEFAULT NULL AFTER foto_referensi');
    }

    $cek->execute([DB_NAME, 'pesanan', 'latitude']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN latitude DECIMAL(10, 7) DEFAULT NULL AFTER alamat, ADD COLUMN longitude DECIMAL(10, 7) DEFAULT NULL AFTER latitude, ADD COLUMN jarak_km DECIMAL(6, 2) DEFAULT NULL AFTER longitude');
    }

    $cek->execute([DB_NAME, 'pesanan', 'ongkir_estimasi']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN ongkir_estimasi INT UNSIGNED DEFAULT NULL AFTER jarak_km');
    }

    $cek->execute([DB_NAME, 'ulasan', 'pesanan_id']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE ulasan ADD COLUMN pesanan_id INT DEFAULT NULL UNIQUE AFTER id');
    }

    $cek->execute([DB_NAME, 'produk', 'stok']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE produk ADD COLUMN stok INT UNSIGNED NOT NULL DEFAULT 10 AFTER satuan');
    }

    $cek->execute([DB_NAME, 'produk', 'tinggi_cm']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE produk ADD COLUMN tinggi_cm VARCHAR(30) DEFAULT NULL AFTER stok, ADD COLUMN lebar_cm VARCHAR(30) DEFAULT NULL AFTER tinggi_cm, ADD COLUMN diameter_cm VARCHAR(30) DEFAULT NULL AFTER lebar_cm');
    }

    $cek->execute([DB_NAME, 'produk', 'is_sold']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE produk ADD COLUMN is_sold TINYINT(1) NOT NULL DEFAULT 0 AFTER aktif');
    }

    // Tabel varian ukuran produk (opsi diameter/tinggi dengan harga & stok masing-masing)
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS produk_varian (
            id INT AUTO_INCREMENT PRIMARY KEY,
            produk_id INT NOT NULL,
            label VARCHAR(80) NOT NULL,
            tinggi_cm VARCHAR(30) DEFAULT NULL,
            diameter_cm VARCHAR(30) DEFAULT NULL,
            harga INT UNSIGNED NOT NULL DEFAULT 0,
            stok INT UNSIGNED NOT NULL DEFAULT 0,
            urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_varian_produk (produk_id, urutan),
            CONSTRAINT fk_varian_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $cek->execute([DB_NAME, 'pesanan', 'varian_id']);
    if ((int) $cek->fetchColumn() === 0) {
        $pdo->exec('ALTER TABLE pesanan ADD COLUMN varian_id INT DEFAULT NULL AFTER produk_id, ADD INDEX idx_pesanan_varian (varian_id)');
    }

    // Tabel galeri multi-foto produk (hingga 4 foto tambahan + 1 foto utama = maks. 5 foto per produk)
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS produk_foto (
            id INT AUTO_INCREMENT PRIMARY KEY,
            produk_id INT NOT NULL,
            path VARCHAR(255) NOT NULL,
            urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_foto_produk (produk_id, urutan),
            CONSTRAINT fk_foto_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Tabel kode pemulihan sekali pakai (di-hash bcrypt) untuk reset kata sandi admin
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS admin_recovery_code (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            dipakai_pada TIMESTAMP NULL DEFAULT NULL,
            dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_recovery_admin (admin_id, dipakai_pada),
            CONSTRAINT fk_recovery_admin FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    // Lengkapi dimensi bawaan untuk 5 produk contoh lama yang kolom ukurannya masih kosong (NULL)
    $dimSeed = [
        'Vas Bunga Tanah Liat Klasik'      => ['30', '18', '16'],
        'Pot Kecil Minimalis'              => ['14', '15', '15'],
        'Guci Hias Ukir Kasongan'          => ['50', '28', '24'],
        'Tungku Pizza Tanah Liat (Custom)' => ['Custom', 'Custom', 'Custom'],
        'Tungku BBQ Gerabah (Custom)'      => ['Custom', 'Custom', 'Custom'],
    ];
    $updDim = $pdo->prepare(
        'UPDATE produk SET tinggi_cm = ?, lebar_cm = ?, diameter_cm = ?
         WHERE nama = ? AND tinggi_cm IS NULL AND lebar_cm IS NULL AND diameter_cm IS NULL'
    );
    foreach ($dimSeed as $namaSeed => [$t, $l, $d]) {
        $updDim->execute([$t, $l, $d, $namaSeed]);
    }

    // Pastikan tabel pengaturan tarif ongkir tersedia di database lama
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS pengaturan (
            kunci VARCHAR(50) PRIMARY KEY,
            nilai VARCHAR(255) NOT NULL,
            diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB'
    );
    $pdo->exec(
        "INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
        ('ongkir_zona_1', '10000'),
        ('ongkir_zona_2', '20000'),
        ('ongkir_zona_3', '35000'),
        ('ongkir_maks_unit', '5'),
        ('bank_nama', ''),
        ('bank_rekening', ''),
        ('bank_atas_nama', '')"
    );
    $pdo->prepare("INSERT INTO pengaturan (kunci, nilai) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)")
        ->execute([$versiTarget]);
}

