<?php
declare(strict_types=1);

// Konfigurasi Database MySQL / MariaDB (Default Laragon 6.0)
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'gerabah_darno');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');

// Profil UMKM Rumah Gerabah Pak Darno (Sesuai Bab 1 & Bab 3)
define('UMKM_NAMA', 'Rumah Gerabah Pak Darno');
define('UMKM_TAGLINE', 'Kerajinan Gerabah Tanah Liat Asli Kasongan — Vas Bunga & Pesanan Custom');
define('UMKM_ALAMAT', 'Jl. Ngledok RT 01, Kalipucang, Bangunjiwo, Kec. Kasihan, Kabupaten Bantul, D.I. Yogyakarta');
define('UMKM_JAM_KERJA', 'Senin – Sabtu, 08.00 – 17.00 WIB');
// Ganti nomor WA dengan nomor resmi Pak Darno (format 628xxx tanpa tanda + atau spasi)
define('UMKM_WHATSAPP', '6281234567890');
define('UMKM_INSTAGRAM', 'https://instagram.com/rumahgerabahdarno');
define('UMKM_INSTAGRAM_HANDLE', '@rumahgerabahdarno');

// Daftar wilayah pengiriman sah (khusus D.I. Yogyakarta)
const WILAYAH_DIY = [
    'Kabupaten Bantul',
    'Kota Yogyakarta',
    'Kabupaten Sleman',
    'Kabupaten Kulon Progo',
    'Kabupaten Gunungkidul',
];

const STATUS_PESANAN = [
    'baru'       => 'Baru',
    'diproses'   => 'Diproses',
    'dikirim'    => 'Dikirim',
    'selesai'    => 'Selesai',
    'dibatalkan' => 'Dibatalkan',
];

define('UPLOAD_DIR', __DIR__ . '/uploads');
define('UPLOAD_URL', 'uploads');
define('MAX_UPLOAD_BYTES', 2 * 1024 * 1024); // 2 MB

date_default_timezone_set('Asia/Jakarta');
