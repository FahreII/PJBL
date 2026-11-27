<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';

function mulai_sesi(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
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
    if (!admin_sedang_login()) {
        header('Location: ' . $redirect);
        exit;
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
    if (!empty($pesanan['total_estimasi']) && (int) $pesanan['total_estimasi'] > 0) {
        $baris[] = 'Estimasi Total: ' . rupiah((int) $pesanan['total_estimasi']);
    }
    $baris[] = '';
    $baris[] = 'Mohon info ketersediaan dan total ongkirnya. Terima kasih.';

    return 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode(implode("\n", $baris));
}

function hitung_ringkasan_kas(array $transaksi): array
{
    $masuk = 0;
    $keluar = 0;
    $unit = 0;
    foreach ($transaksi as $row) {
        $nominal = (int) ($row['nominal'] ?? 0);
        if (($row['jenis'] ?? '') === 'masuk') {
            $masuk += $nominal;
            $unit += (int) ($row['jumlah_unit'] ?? 0);
        } elseif (($row['jenis'] ?? '') === 'keluar') {
            $keluar += $nominal;
        }
    }
    return [
        'pemasukan'   => $masuk,
        'pengeluaran' => $keluar,
        'saldo'       => $masuk - $keluar,
        'unit_kas'    => $unit,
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
        $errors[] = 'Pengiriman hanya melayani wilayah D.I. Yogyakarta karena gerabah mudah pecah.';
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
 * Mengunggah foto produk secara aman (validasi MIME asli & ukuran).
 * Mengembalikan ['ok' => bool, 'path' => ?string, 'error' => ?string]
 */
function simpan_foto_upload(array $file): array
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

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0755, true)) {
        return ['ok' => false, 'path' => null, 'error' => 'Folder penyimpanan foto gagal dibuat.'];
    }

    $namaFile = 'produk_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
    $tujuan = UPLOAD_DIR . '/' . $namaFile;
    if (!move_uploaded_file($tmp, $tujuan)) {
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

function buat_url_ulasan(string $token): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost:8000';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    if (str_ends_with($dir, '/admin')) {
        $dir = substr($dir, 0, -6);
    }
    return $scheme . '://' . $host . $dir . '/ulas.php?token=' . urlencode($token);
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
