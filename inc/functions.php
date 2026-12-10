<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function kirim_header_keamanan(bool $noindex = false): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=()');
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://unpkg.com; font-src 'self' https://fonts.gstatic.com data:; img-src 'self' data: blob: https://*.tile.openstreetmap.org https://unpkg.com; connect-src 'self' https://nominatim.openstreetmap.org https://cdn.jsdelivr.net https://unpkg.com; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
    if ($noindex) {
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    }
}

function permintaan_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
        return true;
    }
    $proto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
    return $proto === 'https';
}

/**
 * Mengembalikan URL aset statis dengan versi filemtime + filesize agar cache browser otomatis diperbarui saat deploy.
 */
function url_aset(string $pathRelatif, string $prefix = ''): string
{
    $bersih = ltrim($pathRelatif, '/');
    $fullPath = dirname(__DIR__) . '/' . $bersih;
    $st = @stat($fullPath);
    if (is_array($st)) {
        return $prefix . $bersih . '?v=' . dechex((int) $st['mtime']) . '-' . dechex((int) $st['size']);
    }
    return $prefix . $bersih;
}

/**
 * Menghasilkan daftar kode pemulihan sekali pakai berentropi tinggi (format XXXX-XXXX-XXXX-XXXX)
 * menggunakan alfabet tanpa karakter ambigu (tanpa 0, O, 1, I).
 *
 * @return string[]
 */
function buat_kode_pemulihan(int $jumlah = 3): array
{
    $alfabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $maksIdx = strlen($alfabet) - 1;
    $jumlah = max(1, min(10, $jumlah));
    $hasil = [];

    for ($n = 0; $n < $jumlah; $n++) {
        $raw = '';
        for ($i = 0; $i < 16; $i++) {
            $raw .= $alfabet[random_int(0, $maksIdx)];
        }
        $hasil[] = implode('-', str_split($raw, 4));
    }

    return $hasil;
}

/**
 * Menormalkan input kode pemulihan sebelum di-hash atau diverifikasi (abaikan spasi/tanda hubung & huruf kecil).
 */
function normalisasi_kode_pemulihan(string $kode): string
{
    $bersih = preg_replace('/[^A-Za-z0-9]/', '', strtoupper(trim($kode))) ?? '';
    return $bersih;
}

/**
 * Memvalidasi kekuatan kata sandi baru admin. Mengembalikan null jika sah, atau pesan error.
 */
function validasi_sandi_kuat(string $sandi): ?string
{
    if (mb_strlen($sandi) < 8) {
        return 'Kata sandi baru minimal 8 karakter.';
    }
    if (preg_match('/[A-Za-z]/', $sandi) !== 1 || preg_match('/[0-9]/', $sandi) !== 1) {
        return 'Kata sandi baru wajib menggabungkan huruf dan angka.';
    }
    if (strtolower(trim($sandi)) === 'darno2026') {
        return 'Jangan gunakan kata sandi bawaan (darno2026).';
    }
    return null;
}

/**
 * Memvalidasi format nama pengguna admin (4-32 karakter huruf kecil, angka, titik, garis bawah, atau strip).
 */
function validasi_username_admin(string $username): ?string
{
    if (preg_match('/^[a-z0-9._-]{4,32}$/', $username) !== 1) {
        return 'Nama pengguna harus 4–32 karakter (huruf kecil, angka, titik, _, atau - tanpa spasi).';
    }
    return null;
}

function mulai_sesi(): void
{
    kirim_header_keamanan(false);
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = permintaan_https();
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function rupiah(int|float|string $angka): string
{
    return 'Rp ' . number_format((float) $angka, 0, ',', '.');
}

function csrf_token(): string
{
    mulai_sesi();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifikasi_csrf(?string $token): bool
{
    mulai_sesi();
    return is_string($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function wajib_csrf(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!verifikasi_csrf(is_string($token) ? $token : null)) {
        http_response_code(403);
        exit('Permintaan tidak valid (CSRF token tidak cocok). Muat ulang halaman lalu coba lagi.');
    }
}

function admin_sedang_login(): bool
{
    mulai_sesi();
    return !empty($_SESSION['admin_id']);
}

/**
 * Lapisan proteksi panel admin (auth guard sesuai Gambar 6 Bab 3).
 */
function wajib_login(string $redirect = '../login.php'): void
{
    kirim_header_keamanan(true);
    if (!admin_sedang_login()) {
        header('Location: ' . $redirect);
        exit;
    }
}

/**
 * Pembatas percobaan berbasis IP untuk mencegah brute-force login dan spam pesanan/stok.
 */
function _path_rate_limit(string $aksi): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    $baseTmp = rtrim(sys_get_temp_dir(), '/\\');
    $dir = $baseTmp . DIRECTORY_SEPARATOR . 'gerabah_rl';
    if (@is_dir($dir) && @is_writable($dir)) {
        return $dir . DIRECTORY_SEPARATOR . hash('sha256', $aksi . '|' . $ip) . '.json';
    }
    if (@is_writable($baseTmp) && @mkdir($dir, 0700, true)) {
        return $dir . DIRECTORY_SEPARATOR . hash('sha256', $aksi . '|' . $ip) . '.json';
    }
    // Fallback aman untuk shared hosting dengan pembatasan open_basedir pada /tmp (diblokir web oleh uploads/.htaccess)
    $fallbackDir = UPLOAD_DIR . DIRECTORY_SEPARATOR . '.ratelimit';
    if (!@is_dir($fallbackDir)) {
        @mkdir($fallbackDir, 0700, true);
    }
    return $fallbackDir . DIRECTORY_SEPARATOR . hash('sha256', $aksi . '|' . $ip) . '.json';
}

function cek_rate_limit(string $aksi, int $maks, int $jendelaDetik): array
{
    $file = _path_rate_limit($aksi);
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $hits = array_values(array_filter($decoded, fn($ts) => is_int($ts) && ($now - $ts) < $jendelaDetik));
        }
    }
    if (count($hits) >= $maks) {
        $sisa = max(1, $jendelaDetik - ($now - (int) min($hits)));
        return ['diizinkan' => false, 'sisa_detik' => $sisa];
    }
    return ['diizinkan' => true, 'sisa_detik' => 0];
}

function catat_rate_limit(string $aksi, int $jendelaDetik): void
{
    $file = _path_rate_limit($aksi);
    $now = time();
    $hits = [];
    if (is_file($file)) {
        $raw = @file_get_contents($file);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (is_array($decoded)) {
            $hits = array_values(array_filter($decoded, fn($ts) => is_int($ts) && ($now - $ts) < $jendelaDetik));
        }
    }
    $hits[] = $now;
    @file_put_contents($file, json_encode($hits), LOCK_EX);
}

function reset_rate_limit(string $aksi): void
{
    $file = _path_rate_limit($aksi);
    if (is_file($file)) {
        @unlink($file);
    }
}

function set_flash(string $tipe, string $judul, string $pesan = ''): void
{
    mulai_sesi();
    $_SESSION['flash'] = [
        'tipe'  => $tipe,
        'judul' => $judul,
        'pesan' => $pesan,
    ];
}

function ambil_flash(): ?array
{
    mulai_sesi();
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function wilayah_diy_sah(string $wilayah): bool
{
    return in_array($wilayah, WILAYAH_DIY, true);
}

/**
 * Menghitung jarak garis lurus (km) antara dua titik koordinat dengan rumus Haversine.
 */
function hitung_jarak_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return round(2 * $r * asin(min(1.0, sqrt($a))), 2);
}

/**
 * Mengambil konfigurasi tarif estimasi ongkir dari database (atau fallback default config.php).
 */
function ambil_tarif_ongkir(?PDO $pdo = null): array
{
    $zona = ONGKIR_ZONA_DIY;
    $maksUnit = ONGKIR_MAKS_UNIT_RINGAN;

    if ($pdo instanceof PDO) {
        try {
            $rows = $pdo->query("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ('ongkir_zona_1', 'ongkir_zona_2', 'ongkir_zona_3', 'ongkir_maks_unit')")->fetchAll(PDO::FETCH_KEY_PAIR);
            if (isset($rows['ongkir_zona_1']) && is_numeric($rows['ongkir_zona_1'])) {
                $zona[0]['tarif'] = max(0, (int) $rows['ongkir_zona_1']);
            }
            if (isset($rows['ongkir_zona_2']) && is_numeric($rows['ongkir_zona_2'])) {
                $zona[1]['tarif'] = max(0, (int) $rows['ongkir_zona_2']);
            }
            if (isset($rows['ongkir_zona_3']) && is_numeric($rows['ongkir_zona_3'])) {
                $zona[2]['tarif'] = max(0, (int) $rows['ongkir_zona_3']);
            }
            if (isset($rows['ongkir_maks_unit']) && is_numeric($rows['ongkir_maks_unit'])) {
                $maksUnit = max(1, min(100, (int) $rows['ongkir_maks_unit']));
            }
        } catch (Throwable $e) {
            // Fallback aman ke nilai default config.php bila tabel pengaturan belum tersedia
        }
    }

    return [
        'maks_unit' => $maksUnit,
        'zona'      => $zona,
    ];
}

/**
 * Mengambil konfigurasi rekening transfer bank / m-Banking toko dari tabel pengaturan.
 */
function ambil_rekening_bank(?PDO $pdo = null): array
{
    $bank = '';
    $rekening = '';
    $atasNama = '';

    if ($pdo instanceof PDO) {
        try {
            $rows = $pdo->query("SELECT kunci, nilai FROM pengaturan WHERE kunci IN ('bank_nama', 'bank_rekening', 'bank_atas_nama')")->fetchAll(PDO::FETCH_KEY_PAIR);
            $bank = trim((string) ($rows['bank_nama'] ?? ''));
            $rekening = trim((string) ($rows['bank_rekening'] ?? ''));
            $atasNama = trim((string) ($rows['bank_atas_nama'] ?? ''));
        } catch (Throwable $e) {
            // Fallback aman bila tabel pengaturan belum tersedia
        }
    }

    return [
        'bank'      => $bank,
        'rekening'  => $rekening,
        'atas_nama' => $atasNama,
        'aktif'     => ($bank !== '' && $rekening !== ''),
    ];
}

function label_metode_bayar(string $metode): string
{
    return match ($metode) {
        'qris'          => 'QRIS Resmi',
        'transfer_bank' => 'Transfer Bank / m-Banking',
        default         => 'Konfirmasi WA Dulu',
    };
}

/**
 * Menghitung estimasi ongkir zona radius (khusus produk tersedia muatan kecil <= maks_unit).
 * Pesanan custom, jumlah banyak, atau jarak > 30 km selalu diarahkan ke konfirmasi WA.
 */
function hitung_estimasi_ongkir(?float $jarakKm, string $tipePesanan, int $jumlah, ?array $tarifCfg = null): array
{
    $maksUnit = (int) ($tarifCfg['maks_unit'] ?? ONGKIR_MAKS_UNIT_RINGAN);
    $zonaList = $tarifCfg['zona'] ?? ONGKIR_ZONA_DIY;

    if ($tipePesanan === 'custom' || $jumlah > $maksUnit) {
        return [
            'ongkir' => null,
            'mode'   => 'wa_volume',
            'zona'   => null,
            'label'  => 'Dihitung via WA sesuai volume/armada',
        ];
    }
    if ($jarakKm === null) {
        return [
            'ongkir' => null,
            'mode'   => 'belum_pin',
            'zona'   => null,
            'label'  => 'Tandai lokasi di peta untuk estimasi ongkir',
        ];
    }
    if ($jarakKm > RADIUS_MAKS_KM) {
        return [
            'ongkir' => null,
            'mode'   => 'luar_radius',
            'zona'   => null,
            'label'  => 'Di luar jangkauan pengiriman DIY',
        ];
    }
    foreach ($zonaList as $z) {
        if ($jarakKm <= (float) $z['maks_km']) {
            $tarif = max(0, (int) $z['tarif']);
            $teksTarif = $tarif === 0 ? 'Gratis Ongkir' : rupiah($tarif);
            return [
                'ongkir' => $tarif,
                'mode'   => 'zona',
                'zona'   => (string) $z['label'],
                'label'  => $teksTarif . ' (' . $z['label'] . ' · final via WA)',
            ];
        }
    }
    return [
        'ongkir' => null,
        'mode'   => 'wa_jauh',
        'zona'   => '> 30 km',
        'label'  => 'Konfirmasi via WA (>30 km)',
    ];
}

function normalisasi_no_hp(string $hp): string
{
    $digits = preg_replace('/[^0-9]/', '', $hp) ?? '';
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    return $digits;
}

function buat_link_wa_pesanan(array $pesanan): string
{
    $baris = [
        'Halo Pak Darno, saya ingin memesan gerabah melalui website:',
        '',
        'Kode Pesanan: ' . ($pesanan['kode_pesanan'] ?? '-'),
        'Nama: ' . ($pesanan['nama_pelanggan'] ?? '-'),
        'No. HP: ' . ($pesanan['no_hp'] ?? '-'),
        'Jenis: ' . (($pesanan['tipe_pesanan'] ?? 'tersedia') === 'custom' ? 'Produk Custom' : 'Produk Tersedia'),
        'Produk: ' . ($pesanan['nama_produk'] ?? '-'),
        'Jumlah: ' . (int) ($pesanan['jumlah'] ?? 1) . ' unit',
        'Wilayah Kirim: ' . ($pesanan['wilayah'] ?? '-'),
        'Alamat: ' . ($pesanan['alamat'] ?? '-'),
    ];
    if (!empty($pesanan['catatan'])) {
        $baris[] = 'Catatan/Detail Custom: ' . $pesanan['catatan'];
    }
    if (!empty($pesanan['foto_referensi'])) {
        $baris[] = 'Foto Desain Custom: Sudah diunggah di website (cek menu Pesanan di Panel Owner).';
    }
    if (isset($pesanan['latitude'], $pesanan['longitude']) && $pesanan['latitude'] !== null && $pesanan['longitude'] !== null) {
        $jarakTeks = isset($pesanan['jarak_km']) ? ' (~' . number_format((float) $pesanan['jarak_km'], 1, ',', '.') . ' km)' : '';
        $baris[] = 'Titik Lokasi Maps' . $jarakTeks . ': https://www.google.com/maps?q=' . $pesanan['latitude'] . ',' . $pesanan['longitude'];
    }
    if (!empty($pesanan['total_estimasi']) && (int) $pesanan['total_estimasi'] > 0) {
        $baris[] = 'Estimasi Total Barang: ' . rupiah((int) $pesanan['total_estimasi']);
    }
    if (isset($pesanan['ongkir_estimasi']) && $pesanan['ongkir_estimasi'] !== null) {
        $baris[] = 'Estimasi Ongkir: ' . rupiah((int) $pesanan['ongkir_estimasi']) . ' (estimasi zona radius, final dikonfirmasi via WA)';
    } elseif (($pesanan['tipe_pesanan'] ?? 'tersedia') === 'custom' || (int) ($pesanan['jumlah'] ?? 1) > ONGKIR_MAKS_UNIT_RINGAN) {
        $baris[] = 'Ongkir: Dihitung via WA sesuai volume/armada';
    } else {
        $baris[] = 'Ongkir: Konfirmasi via WA';
    }
    $metodeKode = (string) ($pesanan['metode_bayar'] ?? 'konfirmasi_wa');
    $metode = match ($metodeKode) {
        'qris'          => 'QRIS Resmi (RUMAH GERABAH DARNO PRODU)',
        'transfer_bank' => 'Transfer Bank / m-Banking',
        default         => 'Bayar setelah Konfirmasi WA',
    };
    $baris[] = 'Metode Pembayaran: ' . $metode;
    if (!empty($pesanan['bukti_bayar'])) {
        $labelBukti = $metodeKode === 'transfer_bank' ? 'Bukti Transfer m-Banking' : 'Bukti Transfer QRIS';
        $baris[] = $labelBukti . ': Sudah diunggah di website (cek menu Pesanan di Panel Owner).';
    }
    $baris[] = '';
    $baris[] = 'Mohon konfirmasi ketersediaan dan total ongkirnya. Terima kasih.';

    return 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode(implode("\n", $baris));
}

function format_dimensi_produk(array $p): string
{
    $bagian = [];
    $kolom = [
        'tinggi_cm'   => 'T',
        'diameter_cm' => 'Ø',
    ];
    foreach ($kolom as $key => $label) {
        $val = trim((string) ($p[$key] ?? ''));
        if ($val === '') {
            continue;
        }
        $sudahSatuan = preg_match('/(cm|mm|m|custom|request)/i', $val) === 1;
        $bagian[] = $label . ' ' . $val . ($sudahSatuan ? '' : ' cm');
    }
    return implode(' · ', $bagian);
}

/**
 * Membentuk label chip ukuran varian (mis. "Ø 8 cm" atau "Ø 8 cm · T 10 cm").
 */
function format_label_varian(?string $diameterCm, ?string $tinggiCm = null, ?string $labelManual = null): string
{
    $manual = trim((string) ($labelManual ?? ''));
    if ($manual !== '') {
        return mb_substr($manual, 0, 80);
    }

    $d = trim((string) ($diameterCm ?? ''));
    $t = trim((string) ($tinggiCm ?? ''));
    $bagian = [];

    $tambahSatuan = static function (string $val): string {
        $sudah = preg_match('/(cm|mm|m|custom|request)/i', $val) === 1;
        return $val . ($sudah ? '' : ' cm');
    };

    if ($d !== '') {
        if (preg_match('/^Ø/u', $d) === 1) {
            $bagian[] = $tambahSatuan($d);
        } elseif (preg_match('/^[0-9]/', $d) === 1) {
            $bagian[] = 'Ø ' . $tambahSatuan($d);
        } elseif (preg_match('/^(custom|request)/i', $d) === 1) {
            $bagian[] = 'Ø ' . $d;
        } else {
            $bagian[] = $d;
        }
    }

    if ($t !== '') {
        if (preg_match('/^T\s/i', $t) === 1) {
            $bagian[] = $tambahSatuan($t);
        } else {
            $bagian[] = 'T ' . $tambahSatuan($t);
        }
    }

    return mb_substr(implode(' · ', $bagian), 0, 80);
}

/**
 * Mengambil peta daftar varian terurut berdasarkan produk_id.
 *
 * @param int[] $produkIds
 * @return array<int, array<int, array<string, mixed>>>
 */
function ambil_varian_produk_map(PDO $pdo, array $produkIds = []): array
{
    try {
        if (!empty($produkIds)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $produkIds), static fn(int $x): bool => $x > 0)));
            if (empty($ids)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, produk_id, label, tinggi_cm, diameter_cm, harga, stok, urutan FROM produk_varian WHERE produk_id IN ({$placeholders}) ORDER BY urutan ASC, id ASC");
            $stmt->execute($ids);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $pdo->query('SELECT id, produk_id, label, tinggi_cm, diameter_cm, harga, stok, urutan FROM produk_varian ORDER BY produk_id ASC, urutan ASC, id ASC')->fetchAll();
        }
    } catch (Throwable $e) {
        return [];
    }

    $map = [];
    foreach ($rows as $r) {
        $pid = (int) $r['produk_id'];
        $map[$pid][] = [
            'id'          => (int) $r['id'],
            'produk_id'   => $pid,
            'label'       => (string) $r['label'],
            'tinggi_cm'   => (string) ($r['tinggi_cm'] ?? ''),
            'diameter_cm' => (string) ($r['diameter_cm'] ?? ''),
            'harga'       => (int) $r['harga'],
            'stok'        => (int) $r['stok'],
            'urutan'      => (int) $r['urutan'],
        ];
    }
    return $map;
}

/**
 * Mengambil peta galeri foto tambahan produk terurut berdasarkan produk_id (maks. 4 foto tambahan).
 *
 * @param int[] $produkIds
 * @return array<int, array<int, array{id: int, path: string, urutan: int}>>
 */
function ambil_galeri_produk_map(PDO $pdo, array $produkIds = []): array
{
    try {
        if (!empty($produkIds)) {
            $ids = array_values(array_unique(array_filter(array_map('intval', $produkIds), static fn(int $x): bool => $x > 0)));
            if (empty($ids)) {
                return [];
            }
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $pdo->prepare("SELECT id, produk_id, path, urutan FROM produk_foto WHERE produk_id IN ({$placeholders}) ORDER BY urutan ASC, id ASC");
            $stmt->execute($ids);
            $rows = $stmt->fetchAll();
        } else {
            $rows = $pdo->query('SELECT id, produk_id, path, urutan FROM produk_foto ORDER BY produk_id ASC, urutan ASC, id ASC')->fetchAll();
        }
    } catch (Throwable $e) {
        return [];
    }

    $map = [];
    foreach ($rows as $r) {
        $pid = (int) $r['produk_id'];
        $rawPath = trim((string) ($r['path'] ?? ''));
        if ($rawPath === '' || str_contains($rawPath, '..')) {
            continue;
        }
        $map[$pid][] = [
            'id'     => (int) $r['id'],
            'path'   => path_foto_aman($rawPath),
            'urutan' => (int) ($r['urutan'] ?? 0),
        ];
    }
    return $map;
}

/**
 * Menggabungkan foto utama + foto galeri tambahan menjadi daftar URL bersih (maksimal 5 foto/produk).
 *
 * @param array<int, array{id?: int, path: string}> $galeriRows
 * @return string[]
 */
function gabung_daftar_foto_produk(string $fotoUtama, array $galeriRows, int $maksTotal = 5): array
{
    $maksTotal = max(1, min(10, $maksTotal));
    $hasil = [];
    $utama = path_foto_aman($fotoUtama);
    $hasil[] = $utama;

    foreach ($galeriRows as $row) {
        if (count($hasil) >= $maksTotal) {
            break;
        }
        $p = path_foto_aman((string) ($row['path'] ?? ''));
        if ($p !== '' && !in_array($p, $hasil, true)) {
            $hasil[] = $p;
        }
    }
    return $hasil;
}

/**
 * Menormalkan struktur array $_FILES multi-upload menjadi daftar entri file tunggal yang kompatibel dengan simpan_foto_upload().
 *
 * @return array<int, array{name: string, type: string, tmp_name: string, error: int, size: int}>
 */
function normalisasi_multi_upload(array $files): array
{
    if (!isset($files['name']) || !is_array($files['name'])) {
        return [];
    }
    $hasil = [];
    $jumlah = count($files['name']);
    for ($i = 0; $i < $jumlah; $i++) {
        $err = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $hasil[] = [
            'name'     => (string) ($files['name'][$i] ?? ''),
            'type'     => (string) ($files['type'][$i] ?? ''),
            'tmp_name' => (string) ($files['tmp_name'][$i] ?? ''),
            'error'    => $err,
            'size'     => (int) ($files['size'][$i] ?? 0),
        ];
    }
    return $hasil;
}

/**
 * Menghitung ringkasan harga, stok total, dan teks ukuran dari daftar varian produk.
 */
function ringkas_varian_produk(array $varianList): array
{
    $jumlah = count($varianList);
    if ($jumlah === 0) {
        return [
            'punya_varian'       => false,
            'jumlah'             => 0,
            'harga_min'          => 0,
            'harga_max'          => 0,
            'stok_total'         => 0,
            'ringkasan_ukuran'   => '',
            'ringkasan_diameter' => '',
            'ringkasan_tinggi'   => '',
        ];
    }

    $hargaPositif = [];
    $stokTotal = 0;
    $diamList = [];
    $tinggiList = [];
    $labelList = [];

    foreach ($varianList as $v) {
        $h = max(0, (int) ($v['harga'] ?? 0));
        if ($h > 0) {
            $hargaPositif[] = $h;
        }
        $stokTotal += max(0, (int) ($v['stok'] ?? 0));

        $d = trim((string) ($v['diameter_cm'] ?? ''));
        $t = trim((string) ($v['tinggi_cm'] ?? ''));
        $lbl = trim((string) ($v['label'] ?? ''));

        if ($d !== '' && !in_array($d, $diamList, true)) {
            $diamList[] = $d;
        }
        if ($t !== '' && !in_array($t, $tinggiList, true)) {
            $tinggiList[] = $t;
        }
        if ($lbl !== '' && !in_array($lbl, $labelList, true)) {
            $labelList[] = $lbl;
        }
    }

    $hargaMin = !empty($hargaPositif) ? min($hargaPositif) : 0;
    $hargaMax = !empty($hargaPositif) ? max($hargaPositif) : 0;

    $ringkasanDiameter = !empty($diamList) ? mb_substr(implode(' / ', $diamList), 0, 30) : '';
    $ringkasanTinggi = !empty($tinggiList) ? mb_substr(implode(' / ', $tinggiList), 0, 30) : '';

    if (!empty($diamList)) {
        $semuaAngka = true;
        foreach ($diamList as $dv) {
            if (preg_match('/^[0-9.,-]+$/', $dv) !== 1) {
                $semuaAngka = false;
                break;
            }
        }
        $teksDiam = $semuaAngka
            ? 'Ø ' . implode(' / ', $diamList) . ' cm'
            : implode(' · ', array_slice($labelList, 0, 3));
        $ringkasanUkuran = $jumlah . ' ukuran · ' . $teksDiam;
    } else {
        $ringkasanUkuran = $jumlah . ' ukuran · ' . implode(' · ', array_slice($labelList, 0, 3));
    }

    return [
        'punya_varian'       => true,
        'jumlah'             => $jumlah,
        'harga_min'          => $hargaMin,
        'harga_max'          => $hargaMax,
        'stok_total'         => $stokTotal,
        'ringkasan_ukuran'   => $ringkasanUkuran,
        'ringkasan_diameter' => $ringkasanDiameter,
        'ringkasan_tinggi'   => $ringkasanTinggi,
    ];
}

function sumber_kas_kode(array $row): string
{
    return !empty($row['pesanan_id']) ? 'web' : 'offline';
}

function sumber_kas_label(array $row): string
{
    return !empty($row['pesanan_id']) ? 'Pesanan Web' : 'Offline / Manual';
}

function hitung_ringkasan_kas(array $transaksi): array
{
    $masuk = 0;
    $masukWeb = 0;
    $masukOffline = 0;
    $jumlahWeb = 0;
    $jumlahOffline = 0;
    $keluar = 0;
    $unit = 0;
    foreach ($transaksi as $row) {
        $nominal = (int) ($row['nominal'] ?? 0);
        if (($row['jenis'] ?? '') === 'masuk') {
            $masuk += $nominal;
            $unit += (int) ($row['jumlah_unit'] ?? 0);
            if (!empty($row['pesanan_id'])) {
                $masukWeb += $nominal;
                $jumlahWeb++;
            } else {
                $masukOffline += $nominal;
                $jumlahOffline++;
            }
        } elseif (($row['jenis'] ?? '') === 'keluar') {
            $keluar += $nominal;
        }
    }
    return [
        'pemasukan'         => $masuk,
        'pemasukan_web'     => $masukWeb,
        'pemasukan_offline' => $masukOffline,
        'jumlah_web'        => $jumlahWeb,
        'jumlah_offline'    => $jumlahOffline,
        'pengeluaran'       => $keluar,
        'saldo'             => $masuk - $keluar,
        'unit_kas'          => $unit,
    ];
}

function validasi_input_pesanan(array $data): array
{
    $errors = [];
    $nama = trim((string) ($data['nama_pelanggan'] ?? ''));
    $hp = trim((string) ($data['no_hp'] ?? ''));
    $tipe = ($data['tipe_pesanan'] ?? 'tersedia') === 'custom' ? 'custom' : 'tersedia';
    $namaProduk = trim((string) ($data['nama_produk'] ?? ''));
    $jumlah = (int) ($data['jumlah'] ?? 0);
    $wilayah = trim((string) ($data['wilayah'] ?? ''));
    $alamat = trim((string) ($data['alamat'] ?? ''));
    $catatan = trim((string) ($data['catatan'] ?? ''));
    $latRaw = trim((string) ($data['latitude'] ?? ''));
    $lngRaw = trim((string) ($data['longitude'] ?? ''));
    $lat = ($latRaw !== '' && is_numeric($latRaw)) ? (float) $latRaw : null;
    $lng = ($lngRaw !== '' && is_numeric($lngRaw)) ? (float) $lngRaw : null;
    $jarakKm = null;

    if ($nama === '' || mb_strlen($nama) < 2) {
        $errors[] = 'Nama pemesan wajib diisi minimal 2 huruf.';
    }
    $hpBersih = preg_replace('/[^0-9]/', '', $hp) ?? '';
    if (strlen($hpBersih) < 9 || strlen($hpBersih) > 15) {
        $errors[] = 'Nomor WhatsApp/HP tidak valid (9–15 digit angka).';
    }
    if ($namaProduk === '') {
        $errors[] = 'Produk yang dipesan wajib dipilih atau diisi.';
    }
    if ($jumlah < 1 || $jumlah > 1000) {
        $errors[] = 'Jumlah pesanan harus antara 1 sampai 1000 unit.';
    }
    if (!wilayah_diy_sah($wilayah)) {
        $errors[] = 'Form web khusus area D.I. Yogyakarta. Untuk pengiriman ke seluruh kota lain di Indonesia, silakan pesan khusus via WhatsApp.';
    }
    if ($lat !== null && $lng !== null) {
        if ($lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            $errors[] = 'Titik koordinat lokasi tidak valid.';
        } else {
            $jarakKm = hitung_jarak_km(UMKM_LAT, UMKM_LNG, $lat, $lng);
            if ($jarakKm > RADIUS_MAKS_KM) {
                $errors[] = sprintf(
                    'Lokasi yang ditandai berjarak %.1f km dari %s (melebihi radius %.0f km area DIY). Untuk luar DIY, silakan pesan khusus lewat WhatsApp.',
                    $jarakKm,
                    UMKM_NAMA,
                    RADIUS_MAKS_KM
                );
            }
        }
    }
    if ($alamat === '' || mb_strlen($alamat) < 8) {
        $errors[] = 'Alamat pengiriman lengkap wajib diisi.';
    }
    if ($tipe === 'custom' && $catatan === '') {
        $errors[] = 'Untuk pesanan custom, wajib menuliskan ukuran/bentuk yang diinginkan pada kolom catatan.';
    }

    return [
        'ok'     => empty($errors),
        'errors' => $errors,
        'data'   => [
            'nama_pelanggan' => $nama,
            'no_hp'          => $hp,
            'tipe_pesanan'   => $tipe,
            'nama_produk'    => $namaProduk,
            'jumlah'         => $jumlah,
            'wilayah'        => $wilayah,
            'alamat'         => $alamat,
            'latitude'       => $lat,
            'longitude'      => $lng,
            'jarak_km'       => $jarakKm,
            'catatan'        => $catatan,
        ],
    ];
}

function validasi_input_kas(array $data): array
{
    $errors = [];
    $jenis = (string) ($data['jenis'] ?? '');
    $nominalRaw = preg_replace('/[^0-9]/', '', (string) ($data['nominal'] ?? '')) ?? '';
    $nominal = $nominalRaw === '' ? 0 : (int) $nominalRaw;
    $keterangan = trim((string) ($data['keterangan'] ?? ''));
    $tanggal = trim((string) ($data['tanggal'] ?? date('Y-m-d')));
    $jumlahUnit = max(0, (int) ($data['jumlah_unit'] ?? 0));

    if (!in_array($jenis, ['masuk', 'keluar'], true)) {
        $errors[] = 'Pilih jenis transaksi (Uang Masuk atau Uang Keluar).';
    }
    if ($nominal <= 0) {
        $errors[] = 'Nominal harus lebih dari Rp 0.';
    }
    if ($keterangan === '') {
        $errors[] = 'Keterangan transaksi wajib diisi.';
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $errors[] = 'Format tanggal tidak valid.';
    }

    return [
        'ok'     => empty($errors),
        'errors' => $errors,
        'data'   => [
            'jenis'       => $jenis,
            'nominal'     => $nominal,
            'keterangan'  => $keterangan,
            'tanggal'     => $tanggal,
            'jumlah_unit' => $jenis === 'masuk' ? $jumlahUnit : 0,
        ],
    ];
}

/**
 * Menghitung dimensi baru gambar agar sisi terpanjang tidak melebihi $maksSisi (mempertahankan rasio aspek).
 *
 * @return array{w: int, h: int, perlu: bool}
 */
function hitung_ukuran_resize(int $lebar, int $tinggi, int $maksSisi = 1000): array
{
    $lebar = max(1, $lebar);
    $tinggi = max(1, $tinggi);
    $maksSisi = max(100, $maksSisi);

    if ($lebar <= $maksSisi && $tinggi <= $maksSisi) {
        return ['w' => $lebar, 'h' => $tinggi, 'perlu' => false];
    }

    $skala = $maksSisi / max($lebar, $tinggi);
    return [
        'w'     => max(1, (int) round($lebar * $skala)),
        'h'     => max(1, (int) round($tinggi * $skala)),
        'perlu' => true,
    ];
}

/**
 * Mengunggah foto produk atau referensi custom secara aman (validasi MIME asli, auto-resize maks 1000 px, & bersihkan EXIF).
 * Mengembalikan ['ok' => bool, 'path' => ?string, 'error' => ?string]
 */
function simpan_foto_upload(array $file, string $prefix = 'produk'): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'path' => null, 'error' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal mengunggah foto (kode error ' . (int) $file['error'] . ').'];
    }
    if (($file['size'] ?? 0) > MAX_UPLOAD_BYTES) {
        return ['ok' => false, 'path' => null, 'error' => 'Ukuran foto maksimal 2 MB.'];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'path' => null, 'error' => 'File unggahan tidak sah.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmp);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'path' => null, 'error' => 'Format foto harus JPG, PNG, atau WebP.'];
    }

    // Verifikasi dimensi gambar asli untuk mencegah file palsu/polyglot & decompression bomb
    $infoImg = @getimagesize($tmp);
    if ($infoImg === false || ($infoImg[0] ?? 0) < 1 || ($infoImg[1] ?? 0) < 1 || ($infoImg[0] ?? 0) > 6000 || ($infoImg[1] ?? 0) > 6000) {
        return ['ok' => false, 'path' => null, 'error' => 'File bukan gambar yang valid atau dimensi terlalu besar (maks 6000x6000 px).'];
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Folder penyimpanan foto gagal dibuat.'];
    }

    $safePrefix = preg_replace('/[^a-z0-9_-]/i', '', $prefix) ?: 'produk';
    $namaFile = $safePrefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $tujuan = UPLOAD_DIR . '/' . $namaFile;

    // Re-encode & perkecil via GD (maks 1000 px) agar katalog ringan diunduh sekaligus membuang metadata EXIF/GPS
    $berhasilSimpan = false;
    if (extension_loaded('gd')) {
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($tmp),
            'image/png'  => @imagecreatefrompng($tmp),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($tmp) : false,
            default      => false,
        };
        if ($img !== false) {
            // Perbaiki orientasi foto potret kamera HP sebelum metadata EXIF dibuang
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $exif = @exif_read_data($tmp);
                $orient = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
                $sudut = match ($orient) {
                    3 => 180,
                    6 => -90,
                    8 => 90,
                    default => 0,
                };
                if ($sudut !== 0) {
                    $diputar = @imagerotate($img, $sudut, 0);
                    if ($diputar !== false) {
                        imagedestroy($img);
                        $img = $diputar;
                    }
                }
            }

            $lebarAsli = imagesx($img);
            $tinggiAsli = imagesy($img);
            $target = hitung_ukuran_resize($lebarAsli, $tinggiAsli, 1000);
            if ($target['perlu']) {
                $kanvas = imagecreatetruecolor($target['w'], $target['h']);
                if ($kanvas !== false) {
                    if ($mime === 'image/png' || $mime === 'image/webp') {
                        imagealphablending($kanvas, false);
                        imagesavealpha($kanvas, true);
                        $trans = imagecolorallocatealpha($kanvas, 0, 0, 0, 127);
                        imagefilledrectangle($kanvas, 0, 0, $target['w'], $target['h'], $trans);
                    }
                    if (imagecopyresampled($kanvas, $img, 0, 0, 0, 0, $target['w'], $target['h'], $lebarAsli, $tinggiAsli)) {
                        imagedestroy($img);
                        $img = $kanvas;
                    } else {
                        imagedestroy($kanvas);
                    }
                }
            }

            if ($mime === 'image/png' || $mime === 'image/webp') {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            $berhasilSimpan = match ($mime) {
                'image/jpeg' => imagejpeg($img, $tujuan, 84),
                'image/png'  => imagepng($img, $tujuan, 6),
                'image/webp' => function_exists('imagewebp') ? imagewebp($img, $tujuan, 82) : false,
                default      => false,
            };
            imagedestroy($img);
        }
    }

    if (!$berhasilSimpan && !move_uploaded_file($tmp, $tujuan)) {
        return ['ok' => false, 'path' => null, 'error' => 'Gagal menyimpan file foto ke server.'];
    }

    return ['ok' => true, 'path' => UPLOAD_URL . '/' . $namaFile, 'error' => null];
}

function path_foto_aman(?string $path): string
{
    $fallback = is_file(dirname(__DIR__) . '/assets/img/vas-klasik.jpg')
        ? 'assets/img/vas-klasik.jpg'
        : 'assets/img/vas-klasik.svg';

    if (!$path) {
        return $fallback;
    }
    // Cegah path traversal; hanya izinkan dari assets/img/ atau uploads/
    $clean = ltrim(str_replace('\\', '/', $path), '/');
    if (str_contains($clean, '..')) {
        return $fallback;
    }
    // Otomatis pakai foto studio .jpg/.png jika tersedia untuk menggantikan seed .svg lama tanpa wajib re-import SQL
    if (str_starts_with($clean, 'assets/img/') && str_ends_with($clean, '.svg')) {
        $base = substr($clean, 0, -4);
        foreach (['.jpg', '.png'] as $ext) {
            if (is_file(dirname(__DIR__) . '/' . $base . $ext)) {
                return $base . $ext;
            }
        }
    }
    if (str_starts_with($clean, 'uploads/') || str_starts_with($clean, 'assets/img/')) {
        return $clean;
    }
    return $fallback;
}

function inisial_nama(string $nama): string
{
    $bersih = trim($nama);
    if ($bersih === '') {
        return 'P';
    }
    return mb_strtoupper(mb_substr($bersih, 0, 1));
}

function base_url_aplikasi(): string
{
    $scheme = permintaan_https() ? 'https' : 'http';
    $rawHost = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost:8000');
    $host = preg_match('/^[a-z0-9.-]+(:\d{1,5})?$/i', $rawHost) === 1 ? $rawHost : 'localhost:8000';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($dir, '/admin')) {
        $dir = substr($dir, 0, -6);
    }
    return $scheme . '://' . $host . $dir;
}

function buat_url_ulasan(string $token): string
{
    return base_url_aplikasi() . '/ulas.php?token=' . urlencode($token);
}

function buat_url_pantau(string $token): string
{
    return base_url_aplikasi() . '/pantau.php?token=' . urlencode($token);
}

function buat_link_wa_status(array $pesanan, string $urlPantau): string
{
    $statusKey = (string) ($pesanan['status'] ?? 'baru');
    $statusLabel = STATUS_PESANAN[$statusKey] ?? $statusKey;
    $statusDesc = match ($statusKey) {
        'diproses'   => 'sedang kami kerjakan/siapkan',
        'dikirim'    => 'sedang dalam pengiriman ke alamat Anda',
        'selesai'    => 'telah selesai dan sampai di tujuan',
        'dibatalkan' => 'dibatalkan sesuai konfirmasi',
        default      => 'sudah kami terima',
    };

    $baris = [
        'Halo Kak ' . ($pesanan['nama_pelanggan'] ?? '') . '! 👋',
        '',
        'Pesanan gerabah Anda (' . ($pesanan['kode_pesanan'] ?? '-') . ') ' . $statusDesc . ':',
        '• Produk: ' . ($pesanan['nama_produk'] ?? '-') . ' x ' . (int) ($pesanan['jumlah'] ?? 1),
        '• Status: ' . $statusLabel,
    ];
    if (!empty($pesanan['estimasi_sampai'])) {
        $baris[] = '• Estimasi sampai: ' . $pesanan['estimasi_sampai'];
    }
    $baris[] = '';
    $baris[] = 'Pantau perkembangan pesanan Anda kapan saja lewat link berikut:';
    $baris[] = '👉 ' . $urlPantau;
    $baris[] = '';
    $baris[] = 'Terima kasih!';
    $baris[] = '— ' . UMKM_NAMA;

    return 'https://wa.me/' . normalisasi_no_hp((string) ($pesanan['no_hp'] ?? '')) . '?text=' . rawurlencode(implode("\n", $baris));
}

function buat_link_wa_ulasan(array $pesanan, string $urlUlasan): string
{
    $pesan = sprintf(
        "Halo Kak %s, terima kasih sudah memesan %s (%s) di %s.\n\nKarena barang sudah sampai, silakan berikan ulasan Anda melalui link berikut:\n%s",
        $pesanan['nama_pelanggan'] ?? '',
        $pesanan['nama_produk'] ?? 'gerabah',
        $pesanan['kode_pesanan'] ?? '',
        UMKM_NAMA,
        $urlUlasan
    );
    return 'https://wa.me/' . normalisasi_no_hp((string) ($pesanan['no_hp'] ?? '')) . '?text=' . rawurlencode($pesan);
}

function nama_bulan_id(string $ym): string
{
    $bulan = [
        '01' => 'Januari', '02' => 'Februari', '03' => 'Maret',
        '04' => 'April',   '05' => 'Mei',      '06' => 'Juni',
        '07' => 'Juli',    '08' => 'Agustus',  '09' => 'September',
        '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
    ];
    [$tahun, $bln] = explode('-', $ym) + ['', ''];
    return ($bulan[$bln] ?? $bln) . ' ' . $tahun;
}
