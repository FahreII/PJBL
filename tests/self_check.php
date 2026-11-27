<?php
declare(strict_types=1);

// Jalankan lewat CLI: php tests/self_check.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya untuk CLI.');
}

require_once __DIR__ . '/../inc/functions.php';

$passed = 0;
function check(bool $cond, string $label): void
{
    global $passed;
    if (!$cond) {
        fwrite(STDERR, "[GAGAL] {$label}\n");
        exit(1);
    }
    $passed++;
}

// 1. Validasi wilayah DIY
foreach (WILAYAH_DIY as $w) {
    check(wilayah_diy_sah($w), "Wilayah DIY sah: {$w}");
}
check(!wilayah_diy_sah('LUAR_DIY'), 'Tolak LUAR_DIY');
check(!wilayah_diy_sah('Kota Semarang'), 'Tolak luar DIY');
check(!wilayah_diy_sah(''), 'Tolak wilayah kosong');

// 2. Validasi input pesanan
$okOrder = validasi_input_pesanan([
    'nama_pelanggan' => 'Budi',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas Bunga Tanah Liat Klasik',
    'jumlah'         => 2,
    'wilayah'        => 'Kabupaten Bantul',
    'alamat'         => 'Jl. Bantul KM 7 Kasongan',
    'catatan'        => '',
]);
check($okOrder['ok'] === true, 'Pesanan tersedia valid di Bantul');

$badDiy = validasi_input_pesanan([
    'nama_pelanggan' => 'Ani',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas',
    'jumlah'         => 1,
    'wilayah'        => 'Kota Bandung',
    'alamat'         => 'Jl. Braga No 10 Bandung',
]);
check($badDiy['ok'] === false, 'Tolak pesanan luar DIY');

$badCustom = validasi_input_pesanan([
    'nama_pelanggan' => 'Rina',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'custom',
    'nama_produk'    => 'Tungku Pizza',
    'jumlah'         => 1,
    'wilayah'        => 'Kabupaten Sleman',
    'alamat'         => 'Jl. Kaliurang KM 9 Sleman',
    'catatan'        => '',
]);
check($badCustom['ok'] === false, 'Tolak pesanan custom tanpa catatan');

// 3. Validasi input kas (termasuk format ribuan bertitik) & kalkulasi ringkasan
$okKas = validasi_input_kas([
    'jenis'       => 'keluar',
    'nominal'     => '125.000',
    'keterangan'  => 'Beli tanah liat',
    'tanggal'     => '2026-11-26',
    'jumlah_unit' => 5,
]);
check($okKas['ok'] === true && $okKas['data']['nominal'] === 125000 && $okKas['data']['jumlah_unit'] === 0, 'Kas keluar masked ribuan valid & unit dipaksa 0');

$badKas = validasi_input_kas([
    'jenis'      => 'masuk',
    'nominal'    => '0',
    'keterangan' => 'Salah nominal',
    'tanggal'    => '2026-11-26',
]);
check($badKas['ok'] === false, 'Tolak nominal kas <= 0');

$ringkas = hitung_ringkasan_kas([
    ['jenis' => 'masuk', 'nominal' => 450000, 'jumlah_unit' => 10],
    ['jenis' => 'masuk', 'nominal' => 250000, 'jumlah_unit' => 5],
    ['jenis' => 'keluar', 'nominal' => 180000, 'jumlah_unit' => 0],
]);
check($ringkas['pemasukan'] === 700000, 'Total pemasukan akurat');
check($ringkas['pengeluaran'] === 180000, 'Total pengeluaran akurat');
check($ringkas['saldo'] === 520000, 'Saldo bersih akurat');
check($ringkas['unit_kas'] === 15, 'Total unit kas akurat');

// 4. Normalisasi HP & link WA
check(normalisasi_no_hp('0812-3456-7890') === '6281234567890', 'Normalisasi HP 08 -> 628');
$wa = buat_link_wa_pesanan([
    'kode_pesanan'   => 'ORD-261126-ABCD',
    'nama_pelanggan' => 'Budi',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'custom',
    'nama_produk'    => 'Tungku Pizza',
    'jumlah'         => 1,
    'wilayah'        => 'Kabupaten Bantul',
    'alamat'         => 'Kasongan Bantul',
    'catatan'        => 'Diameter 80 cm',
    'total_estimasi' => 650000,
]);
check(str_starts_with($wa, 'https://wa.me/' . UMKM_WHATSAPP . '?text='), 'Format link wa.me benar');
check(str_contains($wa, rawurlencode('ORD-261126-ABCD')), 'Kode pesanan ada di link WA');

$waUlas = buat_link_wa_ulasan([
    'kode_pesanan'   => 'ORD-261126-ABCD',
    'nama_pelanggan' => 'Budi',
    'no_hp'          => '0812-3456-7890',
    'nama_produk'    => 'Vas Klasik',
], 'http://localhost:8000/ulas.php?token=abcdef1234567890');
check(str_starts_with($waUlas, 'https://wa.me/6281234567890?text='), 'Link WA ulasan terverifikasi benar');
check(str_contains($waUlas, rawurlencode('ulas.php?token=abcdef1234567890')), 'URL token ulasan ada di pesan WA');

// 5. Keamanan path foto, auto-upgrade .svg -> .jpg, inisial nama & hash seed admin
check(path_foto_aman('../config.php') === 'assets/img/vas-klasik.jpg', 'Blokir path traversal foto');
check(path_foto_aman('assets/img/vas-klasik.svg') === 'assets/img/vas-klasik.jpg', 'Auto-upgrade seed .svg ke foto .jpg');
check(path_foto_aman('uploads/produk_test.jpg') === 'uploads/produk_test.jpg', 'Izinkan foto dari uploads/');
check(inisial_nama('Pak Darno') === 'P', 'Inisial nama avatar benar');

$sql = file_get_contents(__DIR__ . '/../database.sql');
check($sql !== false && preg_match('/\$2y\$10\$[A-Za-z0-9.\/]{53}/', $sql, $m) === 1, 'Hash admin ditemukan di database.sql');
check(password_verify('darno2026', $m[0]), 'Password default admin cocok dengan hash di database.sql');

echo "SEMUA SELF-CHECK LULUS ({$passed} pemeriksaan).\n";
