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

// 2b. Jarak Haversine & batas radius pengiriman DIY
$jarakMalioboro = hitung_jarak_km(UMKM_LAT, UMKM_LNG, -7.7926, 110.3658);
check($jarakMalioboro > 4.0 && $jarakMalioboro < 10.0, "Jarak Kasongan-Malioboro masuk akal ({$jarakMalioboro} km)");
$jarakSemarang = hitung_jarak_km(UMKM_LAT, UMKM_LNG, -6.9667, 110.4167);
check($jarakSemarang > 80.0, "Jarak Kasongan-Semarang > 80 km ({$jarakSemarang} km)");

$okRadius = validasi_input_pesanan([
    'nama_pelanggan' => 'Dina',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas Klasik',
    'jumlah'         => 1,
    'wilayah'        => 'Kota Yogyakarta',
    'alamat'         => 'Jl. Malioboro No 1 Yogyakarta',
    'latitude'       => '-7.7926',
    'longitude'      => '110.3658',
]);
check($okRadius['ok'] === true && $okRadius['data']['jarak_km'] !== null && $okRadius['data']['jarak_km'] < 10.0, 'Koordinat dalam radius DIY diterima');

$badRadius = validasi_input_pesanan([
    'nama_pelanggan' => 'Tono',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas Klasik',
    'jumlah'         => 1,
    'wilayah'        => 'Kabupaten Sleman',
    'alamat'         => 'Titik jauh di luar radius',
    'latitude'       => '-6.9667',
    'longitude'      => '110.4167',
]);
check($badRadius['ok'] === false, 'Koordinat di luar radius 45 km ditolak server');

// 2c. Estimasi ongkir zona radius
$z1 = hitung_estimasi_ongkir(3.2, 'tersedia', 2);
check($z1['mode'] === 'zona' && $z1['ongkir'] === 10000, 'Zona 1 (0–5 km) tersedia <=5 unit bernilai Rp 10.000');
$z2 = hitung_estimasi_ongkir(12.0, 'tersedia', 5);
check($z2['mode'] === 'zona' && $z2['ongkir'] === 20000, 'Zona 2 (5–15 km) tersedia 5 unit bernilai Rp 20.000');
$z3 = hitung_estimasi_ongkir(24.5, 'tersedia', 1);
check($z3['mode'] === 'zona' && $z3['ongkir'] === 35000, 'Zona 3 (15–30 km) tersedia 1 unit bernilai Rp 35.000');
$zJauh = hitung_estimasi_ongkir(36.0, 'tersedia', 2);
check($zJauh['mode'] === 'wa_jauh' && $zJauh['ongkir'] === null, 'Jarak >30 km diarahkan konfirmasi WA');
$zCustom = hitung_estimasi_ongkir(4.0, 'custom', 1);
check($zCustom['mode'] === 'wa_volume' && $zCustom['ongkir'] === null, 'Produk custom selalu dihitung via WA sesuai volume/armada');
$zBanyak = hitung_estimasi_ongkir(4.0, 'tersedia', 8);
check($zBanyak['mode'] === 'wa_volume' && $zBanyak['ongkir'] === null, 'Pesanan tersedia >5 unit dihitung via WA sesuai volume/armada');
$zGratis = hitung_estimasi_ongkir(2.5, 'tersedia', 3, [
    'maks_unit' => 10,
    'zona'      => [
        ['maks_km' => 5.0, 'tarif' => 0, 'label' => 'Zona 1 (0–5 km)'],
        ['maks_km' => 15.0, 'tarif' => 15000, 'label' => 'Zona 2 (5–15 km)'],
        ['maks_km' => 30.0, 'tarif' => 30000, 'label' => 'Zona 3 (15–30 km)'],
    ],
]);
check($zGratis['mode'] === 'zona' && $zGratis['ongkir'] === 0 && str_contains($zGratis['label'], 'Gratis Ongkir'), 'Tarif ongkir kustom Rp 0 menghasilkan label Gratis Ongkir');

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
    ['jenis' => 'masuk', 'nominal' => 450000, 'jumlah_unit' => 10, 'pesanan_id' => 12],
    ['jenis' => 'masuk', 'nominal' => 250000, 'jumlah_unit' => 5, 'pesanan_id' => null],
    ['jenis' => 'keluar', 'nominal' => 180000, 'jumlah_unit' => 0, 'pesanan_id' => null],
]);
check($ringkas['pemasukan'] === 700000, 'Total pemasukan akurat');
check($ringkas['pemasukan_web'] === 450000, 'Total pemasukan dari Web akurat');
check($ringkas['pemasukan_offline'] === 250000, 'Total pemasukan Offline/Manual akurat');
check($ringkas['pengeluaran'] === 180000, 'Total pengeluaran akurat');
check($ringkas['saldo'] === 520000, 'Saldo bersih akurat');
check($ringkas['unit_kas'] === 15, 'Total unit kas akurat');
check(sumber_kas_kode(['pesanan_id' => 9]) === 'web' && sumber_kas_label(['pesanan_id' => 9]) === 'Pesanan Web', 'Label sumber Web benar');
check(sumber_kas_kode(['pesanan_id' => null]) === 'offline' && sumber_kas_label(['pesanan_id' => null]) === 'Offline / Manual', 'Label sumber Offline benar');
check(format_dimensi_produk(['tinggi_cm' => '30', 'lebar_cm' => '18', 'diameter_cm' => '16']) === 'T 30 cm · Ø 16 cm', 'Format dimensi produk hanya Tinggi & Diameter (tanpa Lebar)');
check(format_dimensi_produk(['tinggi_cm' => 'Custom', 'lebar_cm' => '', 'diameter_cm' => '40 cm']) === 'T Custom · Ø 40 cm', 'Format dimensi produk sebagian & teks custom benar');
check(format_label_varian('8') === 'Ø 8 cm', 'Format label varian diameter angka saja benar');
check(format_label_varian('10', '12') === 'Ø 10 cm · T 12 cm', 'Format label varian diameter + tinggi benar');
check(format_label_varian('8 cm', '10 cm') === 'Ø 8 cm · T 10 cm', 'Format label varian tanpa duplikasi satuan cm');
check(format_label_varian('', '30') === 'T 30 cm', 'Format label varian tinggi saja benar');
check(format_label_varian('Kecil (Ø 8 cm)', '') === 'Kecil (Ø 8 cm)', 'Format label varian teks bebas tetap utuh');

$ringkasVarTest = ringkas_varian_produk([
    ['label' => 'Ø 8 cm', 'diameter_cm' => '8', 'tinggi_cm' => '10', 'harga' => 15000, 'stok' => 5],
    ['label' => 'Ø 10 cm', 'diameter_cm' => '10', 'tinggi_cm' => '12', 'harga' => 25000, 'stok' => 8],
]);
check($ringkasVarTest['punya_varian'] === true && $ringkasVarTest['jumlah'] === 2, 'Ringkasan varian mendeteksi 2 ukuran');
check($ringkasVarTest['harga_min'] === 15000 && $ringkasVarTest['harga_max'] === 25000, 'Ringkasan harga min/max varian benar');
check($ringkasVarTest['stok_total'] === 13, 'Ringkasan stok total varian benar');
check($ringkasVarTest['ringkasan_ukuran'] === '2 ukuran · Ø 8 / 10 cm', 'Ringkasan teks ukuran varian benar');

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
    'foto_referensi' => 'uploads/custom_20261202_demo.jpg',
    'latitude'       => -7.7926,
    'longitude'      => 110.3658,
    'jarak_km'       => 6.7,
    'total_estimasi' => 650000,
    'metode_bayar'   => 'qris',
    'bukti_bayar'    => 'uploads/bukti_20261206_demo.jpg',
]);
check(str_starts_with($wa, 'https://wa.me/' . UMKM_WHATSAPP . '?text='), 'Format link wa.me benar');
check(str_contains($wa, rawurlencode('ORD-261126-ABCD')), 'Kode pesanan ada di link WA');
check(str_contains($wa, rawurlencode('Foto Desain Custom')), 'Info foto desain custom ikut di pesan WA');
check(str_contains($wa, rawurlencode('Bukti Transfer QRIS')), 'Info bukti transfer QRIS ikut di pesan WA');
check(str_contains($wa, rawurlencode('https://www.google.com/maps?q=-7.7926,110.3658')), 'Link Google Maps koordinat ikut di pesan WA');

$waTanpaFoto = buat_link_wa_pesanan([
    'kode_pesanan'   => 'ORD-261126-EFGH',
    'nama_pelanggan' => 'Ani',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas Klasik',
    'jumlah'         => 1,
    'wilayah'        => 'Kabupaten Bantul',
    'alamat'         => 'Kasongan Bantul',
]);
check(!str_contains($waTanpaFoto, rawurlencode('Foto Desain Custom')), 'Pesanan biasa tidak mencantumkan info foto custom');

$waUlas = buat_link_wa_ulasan([
    'kode_pesanan'   => 'ORD-261126-ABCD',
    'nama_pelanggan' => 'Budi',
    'no_hp'          => '0812-3456-7890',
    'nama_produk'    => 'Vas Klasik',
], 'http://localhost:8000/ulas.php?token=abcdef1234567890');
check(str_starts_with($waUlas, 'https://wa.me/6281234567890?text='), 'Link WA ulasan terverifikasi benar');
check(str_contains($waUlas, rawurlencode('ulas.php?token=abcdef1234567890')), 'URL token ulasan ada di pesan WA');

$urlPantau = buat_url_pantau('abcdef1234567890');
check(str_ends_with($urlPantau, '/pantau.php?token=abcdef1234567890'), 'Format URL pantau pesanan benar');
$waStatus = buat_link_wa_status([
    'kode_pesanan'    => 'ORD-261202-ABCD',
    'nama_pelanggan'  => 'Budi',
    'no_hp'           => '0812-3456-7890',
    'nama_produk'     => 'Vas Klasik',
    'jumlah'          => 2,
    'status'          => 'dikirim',
    'estimasi_sampai' => 'Kamis, 14.00 WIB',
], $urlPantau);
check(str_starts_with($waStatus, 'https://wa.me/6281234567890?text='), 'Format link WA update status benar');
check(str_contains($waStatus, rawurlencode('Kamis, 14.00 WIB')), 'Estimasi sampai masuk di pesan WA status');
check(str_contains($waStatus, rawurlencode($urlPantau)), 'Link pantau masuk di pesan WA status');

// 5. Keamanan path foto, auto-upgrade .svg -> .jpg, inisial nama & hash seed admin
check(path_foto_aman('../config.php') === 'assets/img/vas-klasik.jpg', 'Blokir path traversal foto');
check(path_foto_aman('assets/img/vas-klasik.svg') === 'assets/img/vas-klasik.jpg', 'Auto-upgrade seed .svg ke foto .jpg');
check(path_foto_aman('uploads/produk_test.jpg') === 'uploads/produk_test.jpg', 'Izinkan foto dari uploads/');
check(inisial_nama('Pak Darno') === 'P', 'Inisial nama avatar benar');

$sql = file_get_contents(__DIR__ . '/../database.sql');
check($sql !== false && str_contains($sql, 'foto_referensi'), 'Kolom foto_referensi ada di database.sql');
check($sql !== false && str_contains($sql, 'metode_bayar') && str_contains($sql, 'bukti_bayar'), 'Kolom metode_bayar & bukti_bayar ada di database.sql');
check($sql !== false && str_contains($sql, 'estimasi_sampai'), 'Kolom estimasi_sampai ada di database.sql');
check($sql !== false && str_contains($sql, 'jarak_km'), 'Kolom koordinat & jarak_km ada di database.sql');
check($sql !== false && str_contains($sql, 'ongkir_estimasi'), 'Kolom ongkir_estimasi ada di database.sql');
check($sql !== false && str_contains($sql, 'stok INT UNSIGNED'), 'Kolom stok produk ada di database.sql');
check($sql !== false && str_contains($sql, 'tinggi_cm') && str_contains($sql, 'diameter_cm'), 'Kolom dimensi produk ada di database.sql');
check($sql !== false && str_contains($sql, 'CREATE TABLE IF NOT EXISTS produk_varian') && str_contains($sql, 'varian_id'), 'Tabel produk_varian & kolom pesanan.varian_id ada di database.sql');
check(is_file(__DIR__ . '/../assets/img/qris-pak-darno.png'), 'File QRIS resmi tersedia di assets/img/qris-pak-darno.png');
check(is_file(__DIR__ . '/../assets/img/qris-darno-download.jpg'), 'File kartu QRIS unduhan tersedia di assets/img/qris-darno-download.jpg');
check($sql !== false && str_contains($sql, 'CREATE TABLE IF NOT EXISTS pengaturan'), 'Tabel pengaturan ongkir tersedia di database.sql');
check(UMKM_NAMA === 'Rumah Gerabah Darno Production', 'Nama tempat sesuai: Rumah Gerabah Darno Production');
check(UMKM_LOKASI === 'Sentra Gerabah Kasongan', 'Nama lokasi sesuai: Sentra Gerabah Kasongan');
check(is_file(__DIR__ . '/../admin/sandi.php'), 'Halaman pengaturan kata sandi admin tersedia');
check($sql !== false && preg_match('/\$2y\$10\$[A-Za-z0-9.\/]{53}/', $sql, $m) === 1, 'Hash admin ditemukan di database.sql');
check(password_verify('darno2026', $m[0]), 'Password default admin cocok dengan hash di database.sql');

$css = file_get_contents(__DIR__ . '/../assets/app.css');
check($css !== false && str_contains($css, '@layer theme, base, components, utilities;'), 'Urutan @layer Tailwind v4 terdefinisi di assets/app.css');
check($css !== false && preg_match('/^\s*\.hidden\s*[,{]/m', $css) === 0, 'Tidak ada override .hidden unlayered yang mematikan md:flex/sm:inline-flex');

// 6. Pemeriksaan hardening keamanan (.htaccess, rate limit, host header guard)
check($sql !== false && str_contains($sql, 'tracking_token') && str_contains($sql, 'review_token'), 'Kolom tracking_token & review_token terpisah di database.sql');
$pantauSrc = file_get_contents(__DIR__ . '/../pantau.php');
check($pantauSrc !== false && str_contains($pantauSrc, 'WHERE tracking_token = ?') && str_contains($pantauSrc, "pesanan['status'] === 'selesai'") && str_contains($pantauSrc, 'ulas.php?token='), 'pantau.php memakai tracking_token dan hanya menampilkan tombol ulasan saat pesanan selesai');
$rootHt = file_get_contents(__DIR__ . '/../.htaccess');
check($rootHt !== false && str_contains($rootHt, 'Options -Indexes') && str_contains($rootHt, 'database\.sql'), 'Root .htaccess memblokir listing & file sensitif');
$upHt = file_get_contents(__DIR__ . '/../uploads/.htaccess');
check($upHt !== false && str_contains($upHt, 'Require all denied') && str_contains($upHt, 'jpe?g|png|webp'), 'uploads/.htaccess menerapkan allowlist ekstensi gambar');

$_SERVER['HTTP_HOST'] = 'evil.example/../../x';
check(str_starts_with(base_url_aplikasi(), 'http://localhost:8000'), 'Host Header Injection ditolak oleh base_url_aplikasi()');
unset($_SERVER['HTTP_HOST']);

$rlKey = 'self_check_' . bin2hex(random_bytes(4));
reset_rate_limit($rlKey);
check(cek_rate_limit($rlKey, 2, 60)['diizinkan'] === true, 'Rate limit mengizinkan percobaan awal');
catat_rate_limit($rlKey, 60);
catat_rate_limit($rlKey, 60);
check(cek_rate_limit($rlKey, 2, 60)['diizinkan'] === false, 'Rate limit memblokir setelah mencapai batas');
reset_rate_limit($rlKey);
check(cek_rate_limit($rlKey, 2, 60)['diizinkan'] === true, 'Rate limit pulih setelah reset');

// 7. Kesiapan Hosting (Proxy HTTPS, SQL Hosting, Auto-Deploy FTP, Kompresi Aset)
unset($_SERVER['HTTPS'], $_SERVER['SERVER_PORT'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
check(permintaan_https() === false, 'permintaan_https() bernilai false pada HTTP biasa');
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
$_SERVER['HTTP_HOST'] = 'gerabah-darno.rf.gd';
check(permintaan_https() === true, 'permintaan_https() mengenali HTTPS di balik reverse proxy (Cloudflare/InfinityFree)');
check(str_starts_with(base_url_aplikasi(), 'https://gerabah-darno.rf.gd'), 'base_url_aplikasi() menghasilkan URL https:// saat di balik proxy');
unset($_SERVER['HTTP_X_FORWARDED_PROTO'], $_SERVER['HTTP_HOST']);

$sqlHost = file_get_contents(__DIR__ . '/../database_hosting.sql');
check($sqlHost !== false, 'database_hosting.sql tersedia');
check($sqlHost !== false && !preg_match('/^\s*(CREATE\s+DATABASE|USE)\s+/mi', $sqlHost), 'database_hosting.sql bebas statement CREATE DATABASE / USE agar aman di phpMyAdmin shared hosting');
check($sqlHost !== false && str_contains($sqlHost, "'schema_version', '2026-12-10-v7'"), 'database_hosting.sql sudah menanamkan schema_version terbaru');
check($sqlHost !== false && str_contains($sqlHost, 'CREATE TABLE IF NOT EXISTS produk_varian') && str_contains($sqlHost, 'varian_id'), 'database_hosting.sql memuat tabel produk_varian & kolom varian_id');
check($sql !== false && str_contains($sql, 'CREATE TABLE IF NOT EXISTS admin_recovery_code'), 'database.sql memuat tabel admin_recovery_code');
check($sqlHost !== false && str_contains($sqlHost, 'CREATE TABLE IF NOT EXISTS admin_recovery_code'), 'database_hosting.sql memuat tabel admin_recovery_code');

// 8. Pemulihan kata sandi (Recovery Code ber-hash bcrypt) & kebijakan sandi/username kuat
$kodeUji = buat_kode_pemulihan(3);
check(count($kodeUji) === 3, 'buat_kode_pemulihan(3) menghasilkan 3 kode');
check(count(array_unique($kodeUji)) === 3, 'Seluruh kode pemulihan unik');
foreach ($kodeUji as $ku) {
    check(preg_match('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/', $ku) === 1, 'Format kode pemulihan 4x4 tanpa karakter ambigu (0/O/1/I)');
}
check(normalisasi_kode_pemulihan(' abcd-2345 efgh-6789 ') === 'ABCD2345EFGH6789', 'Normalisasi kode pemulihan menghapus spasi/tanda hubung dan kapitalisasi');
$hashKode = password_hash(normalisasi_kode_pemulihan($kodeUji[0]), PASSWORD_DEFAULT);
check(password_verify(normalisasi_kode_pemulihan(strtolower(str_replace('-', ' ', $kodeUji[0]))), $hashKode), 'Verifikasi bcrypt kode pemulihan toleran terhadap spasi/huruf kecil');
check(validasi_sandi_kuat('abc123') !== null, 'validasi_sandi_kuat menolak sandi < 8 karakter');
check(validasi_sandi_kuat('abcdefgh') !== null, 'validasi_sandi_kuat menolak sandi tanpa angka');
check(validasi_sandi_kuat('12345678') !== null, 'validasi_sandi_kuat menolak sandi tanpa huruf');
check(validasi_sandi_kuat('darno2026') !== null, 'validasi_sandi_kuat menolak sandi bawaan darno2026');
check(validasi_sandi_kuat('GerabahKasongan26') === null, 'validasi_sandi_kuat menerima sandi kuat >= 8 karakter huruf+angka');
check(validasi_username_admin('ab') !== null && validasi_username_admin('Admin Besar') !== null, 'validasi_username_admin menolak username terlalu pendek/spasi/kapital');
check(validasi_username_admin('owner.darno') === null, 'validasi_username_admin menerima username valid');
$lupaSrc = file_get_contents(__DIR__ . '/../lupa-sandi.php');
check($lupaSrc !== false && str_contains($lupaSrc, "cek_rate_limit('admin_recovery'") && str_contains($lupaSrc, 'wajib_csrf()') && str_contains($lupaSrc, 'dipakai_pada = NOW()'), 'lupa-sandi.php memiliki CSRF, rate limit, dan konsumsi sekali pakai');

$admProdSrc = file_get_contents(__DIR__ . '/../admin/produk.php');
check($admProdSrc !== false && !str_contains($admProdSrc, 'name="lebar_cm"') && str_contains($admProdSrc, 'name="varian_diameter[]"'), 'Form admin/produk.php bebas input lebar_cm dan punya editor pilihan ukuran');
$idxSrc = file_get_contents(__DIR__ . '/../index.php');
check($idxSrc !== false && str_contains($idxSrc, 'id="d_varian_list"') && str_contains($idxSrc, 'id="m_varian_id"'), 'Storefront index.php memiliki pemilih ukuran varian ala Shopee');
check(preg_match('/^assets\/app\.css\?v=[0-9a-f]+-[0-9a-f]+$/', url_aset('assets/app.css')) === 1, 'url_aset() menghasilkan cache-busting ?v= berbasis filemtime dan filesize');
check(preg_match('/^\.\.\/assets\/app\.css\?v=[0-9a-f]+-[0-9a-f]+$/', url_aset('assets/app.css', '../')) === 1, 'url_aset() mendukung prefix direktori admin (../)');
check($idxSrc !== false && str_contains($idxSrc, "url_aset('assets/app.css')"), 'index.php memuat app.css dengan cache-busting otomatis');

// 9. Optimasi foto upload (auto-resize) & Skeleton Shimmer
$rzKecil = hitung_ukuran_resize(800, 600, 1000);
check($rzKecil['perlu'] === false && $rzKecil['w'] === 800 && $rzKecil['h'] === 600, 'hitung_ukuran_resize tidak mengubah gambar yang sudah <= 1000 px');
$rzLand = hitung_ukuran_resize(4000, 3000, 1000);
check($rzLand['perlu'] === true && $rzLand['w'] === 1000 && $rzLand['h'] === 750, 'hitung_ukuran_resize mengecilkan lanskap 4000x3000 ke 1000x750');
$rzPort = hitung_ukuran_resize(3000, 4000, 1000);
check($rzPort['perlu'] === true && $rzPort['w'] === 750 && $rzPort['h'] === 1000, 'hitung_ukuran_resize mengecilkan potret 3000x4000 ke 750x1000');
check($css !== false && str_contains($css, '@keyframes shimmerSweep') && str_contains($css, 'prefers-reduced-motion'), 'assets/app.css memuat animasi shimmerSweep dengan dukungan prefers-reduced-motion');
check($idxSrc !== false && str_contains($idxSrc, 'photo-frame is-loading') && str_contains($idxSrc, 'fetchpriority="high"'), 'index.php memasang skeleton shimmer dan prioritas gambar hero');
check($admProdSrc !== false && str_contains($admProdSrc, 'photo-frame is-loading'), 'admin/produk.php memasang skeleton shimmer pada kartu produk');
check($sqlHost !== false && !str_contains($sqlHost, 'INSERT INTO kas') && !str_contains($sqlHost, 'INSERT INTO ulasan'), 'database_hosting.sql bersih dari data dummy kas & ulasan');

$wf = file_get_contents(__DIR__ . '/../.github/workflows/deploy-ftp.yml');
check($wf !== false && str_contains($wf, 'server-dir: /htdocs/'), 'Workflow deploy-ftp.yml menargetkan /htdocs/');
check($wf !== false && str_contains($wf, 'config.php') && str_contains($wf, 'uploads/**'), 'Workflow deploy-ftp.yml mengecualikan config.php dan uploads/**');

check($rootHt !== false && str_contains($rootHt, 'database_hosting\.sql') && str_contains($rootHt, '\.ftp-deploy-sync-state\.json') && str_contains($rootHt, '\.git(hub)?'), 'Root .htaccess memblokir database_hosting.sql, .github, dan manifest FTP');

$asetJpg = ['hero-workshop.jpg', 'vas-klasik.jpg', 'pot-minimalis.jpg', 'guci-ukir.jpg', 'tungku-pizza.jpg', 'tungku-bbq.jpg'];
foreach ($asetJpg as $imgName) {
    $imgPath = __DIR__ . '/../assets/img/' . $imgName;
    $sz = is_file($imgPath) ? filesize($imgPath) : false;
    check($sz !== false && $sz > 0 && $sz < 204800, "Aset {$imgName} terkompresi di bawah 200 KB (" . ($sz !== false ? round($sz / 1024, 1) : 0) . ' KB)');
}

// 10. Metode pembayaran Transfer Bank / m-Banking + panduan transfer, serta fitur SOLD & Arsip produk
check($sql !== false && str_contains($sql, "'transfer_bank'") && str_contains($sql, 'is_sold TINYINT(1)'), 'database.sql mendukung metode transfer_bank dan kolom produk.is_sold');
check($sqlHost !== false && str_contains($sqlHost, "'transfer_bank'") && str_contains($sqlHost, 'is_sold TINYINT(1)'), 'database_hosting.sql mendukung metode transfer_bank dan kolom produk.is_sold');
check($sql !== false && str_contains($sql, "'bank_nama'") && str_contains($sql, "'bank_rekening'") && str_contains($sql, "'bank_atas_nama'"), 'database.sql memuat kunci pengaturan rekening bank');
$dbSrc = file_get_contents(__DIR__ . '/../inc/db.php');
check($dbSrc !== false && str_contains($dbSrc, '2026-12-10-v7') && str_contains($dbSrc, "'transfer_bank'") && str_contains($dbSrc, 'is_sold') && str_contains($dbSrc, 'CREATE TABLE IF NOT EXISTS produk_foto'), 'inc/db.php memiliki auto-migrasi v7 untuk transfer_bank, is_sold, dan produk_foto');

check(label_metode_bayar('qris') === 'QRIS Resmi', 'label_metode_bayar untuk qris benar');
check(label_metode_bayar('transfer_bank') === 'Transfer Bank / m-Banking', 'label_metode_bayar untuk transfer_bank benar');
check(label_metode_bayar('konfirmasi_wa') === 'Konfirmasi WA Dulu', 'label_metode_bayar untuk konfirmasi_wa benar');

$rekFallback = ambil_rekening_bank(null);
check($rekFallback['aktif'] === false && $rekFallback['bank'] === '' && $rekFallback['rekening'] === '', 'ambil_rekening_bank(null) mengembalikan fallback kosong aman');

$waTransfer = buat_link_wa_pesanan([
    'kode_pesanan'   => 'ORD-261210-MB01',
    'nama_pelanggan' => 'Siti',
    'no_hp'          => '08123456789',
    'tipe_pesanan'   => 'tersedia',
    'nama_produk'    => 'Vas Klasik',
    'jumlah'         => 1,
    'wilayah'        => 'Kabupaten Bantul',
    'alamat'         => 'Jl. Bantul KM 8',
    'total_estimasi' => 45000,
    'metode_bayar'   => 'transfer_bank',
    'bukti_bayar'    => 'uploads/bukti_mb_demo.jpg',
]);
check(str_contains($waTransfer, rawurlencode('Transfer Bank / m-Banking')), 'Pesan WA mencantumkan metode Transfer Bank / m-Banking');
check(str_contains($waTransfer, rawurlencode('Bukti Transfer m-Banking')), 'Pesan WA mencantumkan info Bukti Transfer m-Banking');

check($idxSrc !== false && str_contains($idxSrc, 'id="metode_transfer"') && str_contains($idxSrc, 'panelInfoTransfer') && str_contains($idxSrc, 'Petunjuk Transfer m-Banking') && str_contains($idxSrc, 'salinNoRekening'), 'index.php memiliki opsi Transfer m-Banking, tombol salin, dan panduan transfer');
check($idxSrc !== false && str_contains($idxSrc, 'is_sold') && str_contains($idxSrc, "isSold ? 'SOLD'"), 'index.php menampilkan status SOLD dan memblokir pemesanan produk SOLD');
check($pantauSrc !== false && str_contains($pantauSrc, 'Transfer Bank / m-Banking') && str_contains($pantauSrc, 'Petunjuk Transfer m-Banking') && str_contains($pantauSrc, 'salinRekeningPantau'), 'pantau.php menampilkan metode bayar dan panduan transfer m-Banking');
$admSandiSrc = file_get_contents(__DIR__ . '/../admin/sandi.php');
check($admSandiSrc !== false && str_contains($admSandiSrc, 'simpan_rekening') && str_contains($admSandiSrc, 'detail-rekening') && str_contains($admSandiSrc, 'bank_rekening'), 'admin/sandi.php menyediakan pengaturan Rekening Transfer / m-Banking');
check($admProdSrc !== false && str_contains($admProdSrc, 'toggle_sold') && str_contains($admProdSrc, 'toggle_arsip') && str_contains($admProdSrc, 'p_is_sold') && str_contains($admProdSrc, 'pilihStatusProduk'), 'admin/produk.php menyediakan toggle 1-klik SOLD, Arsip, dan filter status');
$admPesananSrc = file_get_contents(__DIR__ . '/../admin/pesanan.php');
check($admPesananSrc !== false && str_contains($admPesananSrc, "'transfer_bank'") && str_contains($admPesananSrc, 'Bukti m-Banking'), 'admin/pesanan.php menampilkan badge & label Bukti m-Banking');

// 11. Nota / Struk Siap Cetak & Kirim WA, serta Multi-Foto per Produk (maks. 5 foto)
check($sql !== false && str_contains($sql, 'CREATE TABLE IF NOT EXISTS produk_foto'), 'database.sql memuat tabel produk_foto');
check($sqlHost !== false && str_contains($sqlHost, 'CREATE TABLE IF NOT EXISTS produk_foto'), 'database_hosting.sql memuat tabel produk_foto');

$gabungFoto = gabung_daftar_foto_produk('uploads/p1.jpg', [
    ['path' => 'uploads/p1.jpg'],
    ['path' => 'uploads/p2.jpg'],
    ['path' => 'uploads/p3.jpg'],
    ['path' => 'uploads/p4.jpg'],
    ['path' => 'uploads/p5.jpg'],
    ['path' => 'uploads/p6.jpg'],
], 5);
check(count($gabungFoto) === 5 && $gabungFoto[0] === 'uploads/p1.jpg' && $gabungFoto[4] === 'uploads/p5.jpg', 'gabung_daftar_foto_produk menduplikasi-filter dan membatasi tepat 5 foto');

$multiNorm = normalisasi_multi_upload([
    'name'     => ['a.jpg', '', 'b.png'],
    'type'     => ['image/jpeg', '', 'image/png'],
    'tmp_name' => ['/tmp/a', '', '/tmp/b'],
    'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_OK],
    'size'     => [1234, 0, 5678],
]);
check(count($multiNorm) === 2 && $multiNorm[0]['name'] === 'a.jpg' && $multiNorm[1]['name'] === 'b.png', 'normalisasi_multi_upload meratakan $_FILES dan melewati slot kosong');

$notaSrc = file_get_contents(__DIR__ . '/../admin/nota.php');
check($notaSrc !== false && str_contains($notaSrc, 'wajib_login()') && str_contains($notaSrc, '@media print') && str_contains($notaSrc, 'kirimNotaWa') && str_contains($notaSrc, 'inOngkir'), 'admin/nota.php terproteksi login, siap cetak/PDF, mendukung edit nominal & kirim WA');
check($admPesananSrc !== false && str_contains($admPesananSrc, 'nota.php?id='), 'admin/pesanan.php memiliki tombol menuju halaman Nota');
check($admProdSrc !== false && str_contains($admProdSrc, 'foto_galeri[]') && str_contains($admProdSrc, 'hapus_foto_galeri[]') && str_contains($admProdSrc, 'MAKS_GALERI_TAMBAHAN = 4'), 'admin/produk.php mendukung kelola hingga 5 foto per produk (1 utama + 4 tambahan)');
check($idxSrc !== false && str_contains($idxSrc, 'ambil_galeri_produk_map') && str_contains($idxSrc, 'd_thumbs_list') && str_contains($idxSrc, 'geserFotoDetail'), 'index.php menampilkan galeri geser & thumbnail multi-foto pada detail produk');

echo "SEMUA SELF-CHECK LULUS ({$passed} pemeriksaan).\n";
