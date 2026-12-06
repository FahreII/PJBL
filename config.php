<?php
declare(strict_types=1);

// Konfigurasi Database MySQL / MariaDB (Default Laragon 6.0)
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'gerabah_darno');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');

// Profil UMKM Rumah Gerabah Darno Production (Sentra Gerabah Kasongan)
define('UMKM_NAMA', 'Rumah Gerabah Darno Production');
define('UMKM_LOKASI', 'Sentra Gerabah Kasongan');
define('UMKM_TAGLINE', 'Sentra Gerabah Kasongan — Semua Bentuk & Desain Gerabah Tanah Liat');
define('UMKM_ALAMAT', 'Sentra Gerabah Kasongan — Jl. Ngledok RT 01, Kalipucang, Bangunjiwo, Kec. Kasihan, Kabupaten Bantul, D.I. Yogyakarta');
define('UMKM_JAM_KERJA', 'Senin – Sabtu, 08.00 – 17.00 WIB');
// Ganti nomor WA dengan nomor resmi Pak Darno (format 628xxx tanpa tanda + atau spasi)
define('UMKM_WHATSAPP', '6285743445286');
define('UMKM_INSTAGRAM', 'https://www.instagram.com/gerabah_kasongan1/');
define('UMKM_INSTAGRAM_HANDLE', '@gerabah_kasongan1');

// Titik lokasi Rumah Gerabah Pak Darno (Kalipucang/Kasongan, Bangunjiwo, Kasihan, Bantul) & batas radius kirim
define('UMKM_LAT', -7.8453);
define('UMKM_LNG', 110.3358);
define('RADIUS_MAKS_KM', 45.0);

// Estimasi Ongkir Zona Radius (khusus produk tersedia muatan kecil <= ONGKIR_MAKS_UNIT_RINGAN)
// Sesuaikan angka tarif di bawah setelah disepakati bersama Pak Darno.
define('ONGKIR_MAKS_UNIT_RINGAN', 5);
const ONGKIR_ZONA_DIY = [
    ['maks_km' => 5.0,  'tarif' => 10000, 'label' => 'Zona 1 (0–5 km)'],
    ['maks_km' => 15.0, 'tarif' => 20000, 'label' => 'Zona 2 (5–15 km)'],
    ['maks_km' => 30.0, 'tarif' => 35000, 'label' => 'Zona 3 (15–30 km)'],
];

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
