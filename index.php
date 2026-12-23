<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();
$pdo = db();
pastikan_kolom_ulasan($pdo);
$tarifOngkir = ambil_tarif_ongkir($pdo);
$rekeningBank = ambil_rekening_bank($pdo);

$pesanSuksesOrder = null;
$errorForm = [];
$bukaModalOtomatis = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    if (($_POST['aksi'] ?? '') === 'buat_pesanan') {
        $rlOrder = cek_rate_limit('buat_pesanan', 5, 600);
        if (trim((string) ($_POST['website_hp'] ?? '')) !== '') {
            header('Location: index.php');
            exit;
        }
        if (!$rlOrder['diizinkan']) {
            $menitTunggu = (int) ceil($rlOrder['sisa_detik'] / 60);
            $errorForm[] = "Terlalu banyak pengiriman pesanan dalam waktu singkat. Coba lagi dalam {$menitTunggu} menit atau hubungi via WhatsApp.";
            $bukaModalOtomatis = true;
            $langkahReload = 3;
        } else {
        $produkId = (int) ($_POST['produk_id'] ?? 0);
        $varianId = max(0, (int) ($_POST['varian_id'] ?? 0));
        $tipe = ($_POST['tipe_pesanan'] ?? 'tersedia') === 'custom' ? 'custom' : 'tersedia';
        $namaCustom = trim((string) ($_POST['nama_produk_custom'] ?? ''));
        $namaProduk = $namaCustom;
        $hargaSatuan = 0;

        $stokTersedia = null;
        $varianTerpilih = null;
        $varianError = null;
        $produkSoldError = null;
        if ($produkId > 0) {
            $stmt = $pdo->prepare('SELECT id, nama, harga, kategori, stok, is_sold FROM produk WHERE id = ? AND aktif = 1');
            $stmt->execute([$produkId]);
            $p = $stmt->fetch();
            if ($p) {
                if ((int) ($p['is_sold'] ?? 0) === 1) {
                    $produkSoldError = 'Maaf, produk ini sedang berstatus SOLD dan belum dapat dipesan.';
                }
                $stmtVar = $pdo->prepare('SELECT id, label, tinggi_cm, diameter_cm, harga, stok FROM produk_varian WHERE produk_id = ? ORDER BY urutan ASC, id ASC');
                $stmtVar->execute([$produkId]);
                $daftarVarianDb = $stmtVar->fetchAll();

                if (!empty($daftarVarianDb)) {
                    foreach ($daftarVarianDb as $vRow) {
                        if ((int) $vRow['id'] === $varianId) {
                            $varianTerpilih = $vRow;
                            break;
                        }
                    }
                    if ($varianTerpilih !== null) {
                        $namaProduk = ($tipe === 'custom' && $namaCustom !== '')
                            ? $namaCustom
                            : mb_substr($p['nama'] . ' (' . $varianTerpilih['label'] . ')', 0, 150);
                        $hargaSatuan = ($tipe === 'custom' && $namaCustom !== '') ? 0 : (int) $varianTerpilih['harga'];
                        if ($p['kategori'] === 'tersedia') {
                            $stokTersedia = (int) $varianTerpilih['stok'];
                        }
                    } else {
                        $varianId = 0;
                        $namaProduk = $p['nama'];
                        $varianError = 'Silakan pilih ukuran produk terlebih dahulu.';
                    }
                } else {
                    $varianId = 0;
                    $namaProduk = ($tipe === 'custom' && $namaCustom !== '') ? $namaCustom : $p['nama'];
                    $hargaSatuan = ($tipe === 'custom' && $namaCustom !== '') ? 0 : (int) $p['harga'];
                    if ($p['kategori'] === 'tersedia') {
                        $stokTersedia = (int) $p['stok'];
                    }
                }
            } else {
                $produkId = 0;
                $varianId = 0;
            }
        } else {
            $varianId = 0;
        }

        $hasil = validasi_input_pesanan([
            'nama_pelanggan' => $_POST['nama_pelanggan'] ?? '',
            'no_hp'          => $_POST['no_hp'] ?? '',
            'tipe_pesanan'   => $tipe,
            'nama_produk'    => $namaProduk,
            'jumlah'         => $_POST['jumlah'] ?? 1,
            'wilayah'        => $_POST['wilayah'] ?? '',
            'alamat'         => $_POST['alamat'] ?? '',
            'latitude'       => $_POST['latitude'] ?? '',
            'longitude'      => $_POST['longitude'] ?? '',
            'catatan'        => $_POST['catatan'] ?? '',
        ]);

        $metodePost = (string) ($_POST['metode_bayar'] ?? 'konfirmasi_wa');
        $metodeBayar = in_array($metodePost, ['qris', 'transfer_bank', 'konfirmasi_wa'], true)
            ? $metodePost
            : 'konfirmasi_wa';
        $fotoReferensi = null;
        $buktiBayar = null;
        $gagalUpload = false;
        $langkahReload = 2;

        if ($hasil['ok'] && $tipe === 'custom') {
            $upload = simpan_foto_upload($_FILES['foto_referensi'] ?? [], 'custom');
            if (!$upload['ok']) {
                $errorForm[] = (string) $upload['error'];
                $bukaModalOtomatis = true;
                $gagalUpload = true;
                $langkahReload = 1;
            } else {
                $fotoReferensi = $upload['path'];
            }
        }

        if ($hasil['ok'] && !$gagalUpload && in_array($metodeBayar, ['qris', 'transfer_bank'], true)) {
            $uploadBukti = simpan_foto_upload($_FILES['bukti_bayar'] ?? [], 'bukti');
            if (!$uploadBukti['ok']) {
                $errorForm[] = 'Bukti pembayaran: ' . (string) $uploadBukti['error'];
                $bukaModalOtomatis = true;
                $gagalUpload = true;
                $langkahReload = 3;
            } elseif ($uploadBukti['path'] === null) {
                $namaMetodeErr = $metodeBayar === 'transfer_bank' ? 'transfer bank / m-Banking' : 'QRIS';
                $errorForm[] = "Bukti pembayaran {$namaMetodeErr} wajib diunggah sebelum mengirim pesanan (atau pilih metode Konfirmasi WA Dulu).";
                $bukaModalOtomatis = true;
                $gagalUpload = true;
                $langkahReload = 3;
            } else {
                $buktiBayar = $uploadBukti['path'];
            }
        }

        if ($produkSoldError !== null) {
            $errorForm[] = $produkSoldError;
            $bukaModalOtomatis = true;
            $gagalUpload = true;
            $langkahReload = 1;
        }

        if ($varianError !== null) {
            $errorForm[] = $varianError;
            $bukaModalOtomatis = true;
            $gagalUpload = true;
            $langkahReload = 1;
        }

        if (!$hasil['ok']) {
            $errorForm = array_merge($hasil['errors'], $errorForm);
            $bukaModalOtomatis = true;
        } elseif (!$gagalUpload) {
            $d = $hasil['data'];
            $kode = 'ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $trackingToken = bin2hex(random_bytes(16));
            $reviewToken = bin2hex(random_bytes(16));
            $totalEstimasi = $hargaSatuan * $d['jumlah'];
            $estOngkirInfo = hitung_estimasi_ongkir($d['jarak_km'], $d['tipe_pesanan'], $d['jumlah'], $tarifOngkir);
            $ongkirEstimasi = $estOngkirInfo['ongkir'];

            $pdo->beginTransaction();
            try {
                // Kurangi stok secara atomik khusus produk kategori tersedia (per varian bila ada)
                if ($produkId > 0 && $d['tipe_pesanan'] === 'tersedia') {
                    if ($varianTerpilih !== null) {
                        $updVar = $pdo->prepare('UPDATE produk_varian SET stok = stok - ? WHERE id = ? AND produk_id = ? AND stok >= ?');
                        $updVar->execute([$d['jumlah'], $varianId, $produkId, $d['jumlah']]);
                        if ($updVar->rowCount() === 0) {
                            $pdo->rollBack();
                            $stmtSisa = $pdo->prepare('SELECT stok FROM produk_varian WHERE id = ? AND produk_id = ? LIMIT 1');
                            $stmtSisa->execute([$varianId, $produkId]);
                            $sisaNow = (int) ($stmtSisa->fetchColumn() ?: 0);
                            $errorForm[] = $sisaNow > 0
                                ? "Stok ukuran {$varianTerpilih['label']} tidak mencukupi (tersisa {$sisaNow} unit)."
                                : "Maaf, stok ukuran {$varianTerpilih['label']} sedang habis.";
                            $bukaModalOtomatis = true;
                            $gagalUpload = true;
                            $langkahReload = 1;
                        } else {
                            $pdo->prepare('UPDATE produk SET stok = (SELECT COALESCE(SUM(stok), 0) FROM produk_varian WHERE produk_id = ?) WHERE id = ?')
                                ->execute([$produkId, $produkId]);
                        }
                    } else {
                        $updStok = $pdo->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND kategori = 'tersedia' AND is_sold = 0 AND stok >= ?");
                        $updStok->execute([$d['jumlah'], $produkId, $d['jumlah']]);
                        if ($updStok->rowCount() === 0) {
                            $pdo->rollBack();
                            $stmtSisa = $pdo->prepare('SELECT stok FROM produk WHERE id = ? LIMIT 1');
                            $stmtSisa->execute([$produkId]);
                            $sisaNow = (int) ($stmtSisa->fetchColumn() ?: 0);
                            $errorForm[] = $sisaNow > 0
                                ? "Stok produk tidak mencukupi (tersisa {$sisaNow} unit)."
                                : 'Maaf, stok produk ini sedang habis.';
                            $bukaModalOtomatis = true;
                            $gagalUpload = true;
                            $langkahReload = 1;
                        }
                    }
                }

                if (!$bukaModalOtomatis) {
                    $pdo->prepare(
                        'INSERT INTO pesanan (kode_pesanan, produk_id, varian_id, tipe_pesanan, nama_produk, harga_satuan, jumlah, total_estimasi, nama_pelanggan, no_hp, wilayah, alamat, latitude, longitude, jarak_km, ongkir_estimasi, catatan, foto_referensi, metode_bayar, bukti_bayar, tracking_token, review_token)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([
                        $kode,
                        $produkId > 0 ? $produkId : null,
                        $varianTerpilih !== null ? $varianId : null,
                        $d['tipe_pesanan'],
                        mb_substr($d['nama_produk'], 0, 150),
                        $hargaSatuan,
                        $d['jumlah'],
                        $totalEstimasi,
                        $d['nama_pelanggan'],
                        $d['no_hp'],
                        $d['wilayah'],
                        $d['alamat'],
                        $d['latitude'],
                        $d['longitude'],
                        $d['jarak_km'],
                        $ongkirEstimasi,
                        $d['catatan'] !== '' ? $d['catatan'] : null,
                        $fotoReferensi,
                        $metodeBayar,
                        $buktiBayar,
                        $trackingToken,
                        $reviewToken,
                    ]);
                    $pdo->commit();
                    catat_rate_limit('buat_pesanan', 600);

                    $pesananTersimpan = $d + [
                        'kode_pesanan'    => $kode,
                        'total_estimasi'  => $totalEstimasi,
                        'ongkir_estimasi' => $ongkirEstimasi,
                        'foto_referensi'  => $fotoReferensi,
                        'metode_bayar'    => $metodeBayar,
                        'bukti_bayar'     => $buktiBayar,
                    ];
                    $_SESSION['order_terakhir'] = [
                        'kode'       => $kode,
                        'tipe'       => $d['tipe_pesanan'],
                        'total'      => $totalEstimasi,
                        'wa_link'    => buat_link_wa_pesanan($pesananTersimpan),
                        'pantau_url' => 'pantau.php?token=' . urlencode($trackingToken),
                    ];
                    header('Location: index.php');
                    exit;
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errorForm[] = 'Gagal menyimpan pesanan. Silakan coba lagi.';
                $bukaModalOtomatis = true;
            }
        }
        }
    }
}

if (!empty($_SESSION['order_terakhir'])) {
    $pesanSuksesOrder = $_SESSION['order_terakhir'];
    unset($_SESSION['order_terakhir']);
}

$flash = ambil_flash();

$semuaProduk = $pdo->query('SELECT * FROM produk WHERE aktif = 1 ORDER BY kategori ASC, id ASC')->fetchAll();
$produkIdsPublik = array_map(static fn(array $r): int => (int) $r['id'], $semuaProduk);
$varianProdukMap = ambil_varian_produk_map($pdo, $produkIdsPublik);
$galeriProdukMap = ambil_galeri_produk_map($pdo, $produkIdsPublik);
$produkReloadData = null;
$ratingProdukRows = $pdo->query(
    'SELECT produk_id, ROUND(AVG(rating), 1) AS rata, COUNT(*) AS jumlah
     FROM ulasan
     WHERE produk_id IS NOT NULL
     GROUP BY produk_id'
)->fetchAll();
$ratingProdukMap = [];
foreach ($ratingProdukRows as $rr) {
    $ratingProdukMap[(int) $rr['produk_id']] = [
        'rata'   => number_format((float) $rr['rata'], 1),
        'jumlah' => (int) $rr['jumlah'],
    ];
}
$ulasanList = $pdo->query(
    'SELECT u.*, p.nama AS nama_produk
     FROM ulasan u
     LEFT JOIN produk p ON p.id = u.produk_id
     ORDER BY u.dibuat_pada DESC
     LIMIT 9'
)->fetchAll();

$jumlahUlasan = count($ulasanList);
$rataRating = $jumlahUlasan > 0
    ? number_format(array_sum(array_column($ulasanList, 'rating')) / $jumlahUlasan, 1)
    : '5.0';

$heroBgAda = is_file(__DIR__ . '/assets/img/hero-workshop.jpg');
$fotoTentangAda = is_file(__DIR__ . '/assets/img/tentang-gerabah.jpg');
$fotoPakDarnoAda = is_file(__DIR__ . '/assets/img/pak-darno.jpg');
$fotoProfilSrc = $fotoTentangAda
    ? 'assets/img/tentang-gerabah.jpg'
    : ($fotoPakDarnoAda ? 'assets/img/pak-darno.jpg' : 'assets/img/hero-workshop.jpg');
$qrisAda = is_file(__DIR__ . '/assets/img/qris-pak-darno.png');
$qrisDownloadSrc = is_file(__DIR__ . '/assets/img/qris-darno-download.jpg')
    ? 'assets/img/qris-darno-download.jpg'
    : 'assets/img/qris-pak-darno.png';
$waChatLangsung = 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode('Halo ' . UMKM_NAMA . ', saya ingin bertanya tentang produk dan pesanan gerabah.');
$waLuarDiy = 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode('Halo ' . UMKM_NAMA . ', saya ingin memesan gerabah untuk pengiriman ke luar D.I. Yogyakarta. Mohon info estimasi ongkir dan ketersediaannya.');
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css')) ?>">
</head>
<body>

  <!-- Navbar Terang Bersih + Logo Transparan Gelap (#422007) + Menu Mobile -->
  <header class="topbar-public">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 sm:h-[72px] flex items-center justify-between gap-3">
      <a href="#beranda" class="flex items-center gap-2.5 sm:gap-3 min-w-0">
        <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-8 sm:h-11 w-auto object-contain shrink-0">
        <div class="min-w-0">
          <p class="font-extrabold text-[#1C1917] text-[15px] sm:text-[17px] tracking-tight leading-none truncate">Rumah Gerabah</p>
          <p class="brand-sub mt-1">Darno Production</p>
        </div>
      </a>

      <nav class="hidden md:flex items-center gap-7" aria-label="Navigasi utama">
        <a href="#profil" class="nav-link">Profil</a>
        <a href="#katalog" class="nav-link">Katalog</a>
        <a href="#ulasan" class="nav-link">Ulasan</a>
        <a href="#kontak" class="nav-link">Kontak</a>
      </nav>

      <div class="flex items-center gap-2 shrink-0">
        <a href="<?= e($waChatLangsung) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm hidden sm:inline-flex">
          <svg class="w-3.5 h-3.5 text-emerald-700" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-12.5 7.3L3 20l1.3-5.2A8.4 8.4 0 1 1 21 11.5z"/></svg>
          <span>WhatsApp</span>
        </a>
        <button type="button" id="btnMenuMobile" onclick="toggleMenuMobile()"
                aria-label="Buka menu navigasi" aria-expanded="false" aria-controls="menuMobile"
                class="md:hidden w-9 h-9 rounded-lg border border-[#D8D0C3] bg-white/80 text-[#2D160B] inline-flex items-center justify-center cursor-pointer transition hover:bg-white">
          <svg id="icoMenuOpen" class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <line x1="4" y1="7" x2="20" y2="7"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="17" x2="20" y2="17"/>
          </svg>
          <svg id="icoMenuClose" class="w-5 h-5 hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round">
            <line x1="6" y1="6" x2="18" y2="18"/><line x1="18" y1="6" x2="6" y2="18"/>
          </svg>
        </button>
      </div>
    </div>

    <!-- Drawer Menu Mobile (< md) -->
    <div id="menuMobile" class="hidden md:hidden border-t border-[#E7E2D8] bg-[#F7F5F0]">
      <nav class="max-w-6xl mx-auto px-4 py-3 space-y-1" aria-label="Navigasi mobile">
        <a href="#profil" onclick="tutupMenuMobile()" class="mobile-nav-link">
          <span>Profil &amp; Gerabah</span>
          <span class="text-[#A8A29E] text-xs">&rarr;</span>
        </a>
        <a href="#katalog" onclick="tutupMenuMobile()" class="mobile-nav-link">
          <span>Katalog Produk</span>
          <span class="text-[#A8A29E] text-xs">&rarr;</span>
        </a>
        <a href="#ulasan" onclick="tutupMenuMobile()" class="mobile-nav-link">
          <span>Ulasan Pembeli</span>
          <span class="text-[#A8A29E] text-xs">&rarr;</span>
        </a>
        <a href="#kontak" onclick="tutupMenuMobile()" class="mobile-nav-link">
          <span>Kontak &amp; Lokasi</span>
          <span class="text-[#A8A29E] text-xs">&rarr;</span>
        </a>
        <div class="pt-2.5 mt-2 border-t border-[#E7E2D8] grid grid-cols-2 gap-2">
          <button type="button" onclick="tutupMenuMobile(); bukaModalCustom()" class="btn btn-brand btn-sm w-full">
            Pesan Custom
          </button>
          <a href="<?= e($waChatLangsung) ?>" target="_blank" rel="noopener" onclick="tutupMenuMobile()" class="btn btn-outline btn-sm w-full">
            Chat WhatsApp
          </a>
        </div>
      </nav>
    </div>
  </header>

  <!-- Hero Editorial (Full 1 Layar Penuh + Foto Asli Bengkel) -->
  <section id="beranda" class="hero-editorial">
    <?php if ($heroBgAda): ?>
      <img src="<?= e(url_aset('assets/img/hero-workshop.jpg')) ?>" alt="<?= e(UMKM_NAMA) ?>" fetchpriority="high" decoding="async" class="hero-bg-img">
    <?php endif; ?>
    <div class="hero-scrim"></div>

    <div class="relative z-10 w-full max-w-6xl mx-auto px-4 sm:px-6 py-16 sm:py-24">
      <div class="max-w-xl space-y-5 sm:space-y-6">
        <p class="inline-flex items-center gap-2.5 text-[11px] sm:text-xs font-semibold uppercase tracking-[0.18em] text-[#E8D5BE]">
          <span class="w-6 h-px bg-[#E8D5BE]/70 shrink-0" aria-hidden="true"></span>
          <span><?= e(UMKM_LOKASI) ?> &middot; Bantul, Yogyakarta</span>
        </p>

        <h1 class="font-display text-3xl sm:text-5xl lg:text-[56px] font-semibold tracking-tight leading-[1.08] text-white">
          Kerajinan Gerabah<br><span class="text-[#F2D3A8] italic font-normal">Asli Kasongan</span>
        </h1>

        <p class="text-stone-200/90 text-sm sm:text-base max-w-lg leading-relaxed">
          Melayani gerabah siap pakai maupun pesanan khusus (custom) dengan berbagai desain dalam partai kecil ataupun besar.
        </p>

        <div class="flex flex-wrap gap-2.5 sm:gap-3 pt-2">
          <a href="#katalog" class="btn btn-brand flex-1 sm:flex-none">Lihat Katalog</a>
          <button type="button" onclick="bukaModalCustom()" class="btn btn-glass flex-1 sm:flex-none">Pesan Custom</button>
        </div>
      </div>
    </div>
  </section>

  <!-- Section 2: Tentang Kami (Editorial + Foto Gerabah Asli Menyatu Gradien Kanan-Kiri) -->
  <section id="profil" class="about-section relative scroll-mt-20 border-b border-[#E7E2D8] overflow-hidden">
    <!-- Foto sisi kanan menyatu gradien ke kiri (tersembunyi di mobile < md) -->
    <div class="about-photo-stage hidden md:block md:absolute md:inset-y-0 md:right-0 md:w-[52%]">
      <img src="<?= e(url_aset($fotoProfilSrc)) ?>"
           alt="Koleksi gerabah asli <?= e(UMKM_NAMA) ?>"
           loading="lazy"
           class="w-full h-full object-cover"
           style="object-position: <?= $fotoTentangAda ? '44% 58%' : ($fotoPakDarnoAda ? '50% 45%' : '68% 52%') ?>">
    </div>

    <div class="relative z-10 max-w-6xl mx-auto px-4 sm:px-6 py-12 sm:py-20 lg:py-24">
      <div class="md:w-[50%] md:pr-10">
        <p class="eyebrow">Tentang Kami</p>
        <h2 class="font-display text-3xl sm:text-[42px] font-semibold tracking-tight text-[#1C1917] leading-[1.12] mt-2">
          Warisan Kasongan,<br>40+ Tahun Berkarya
        </h2>
        <div class="mt-4 h-[2px] w-12 bg-[#B83D12]"></div>

        <p class="mt-5 text-sm sm:text-[15.5px] text-[#44403C] leading-relaxed max-w-md">
          Lebih dari 40 tahun menggeluti produksi dan desain gerabah Kasongan, <strong><?= e(UMKM_NAMA) ?></strong> mewarisi teknik pembuatan gerabah dari generasi ke generasi dan terus mengembangkannya melalui inovasi teknik &mdash; termasuk penggunaan cetakan &mdash; serta desain yang mengikuti perkembangan zaman.
        </p>

        <dl class="mt-6 pt-5 border-t border-[#DFD5C8] grid grid-cols-3 gap-3 sm:gap-5 max-w-md">
          <div>
            <dt class="font-display text-base sm:text-xl font-semibold text-[#1C1917] leading-tight tabular">40+ Tahun</dt>
            <dd class="mt-1 text-[11px] sm:text-xs text-[#6B625A] leading-snug">Produksi &amp; desain</dd>
          </div>
          <div>
            <dt class="font-display text-base sm:text-xl font-semibold text-[#1C1917] leading-tight">Cetakan &amp; Tangan</dt>
            <dd class="mt-1 text-[11px] sm:text-xs text-[#6B625A] leading-snug">Warisan &amp; inovasi</dd>
          </div>
          <div>
            <dt class="font-display text-base sm:text-xl font-semibold text-[#1C1917] leading-tight">Ekspor &amp; Custom</dt>
            <dd class="mt-1 text-[11px] sm:text-xs text-[#6B625A] leading-snug">Partai kecil &amp; besar</dd>
          </div>
        </dl>

        <div class="mt-7">
          <a href="#katalog" class="btn btn-brand px-6">Lihat Katalog &rarr;</a>
        </div>
      </div>
    </div>
  </section>

  <!-- Katalog Produk (Gaya Marketplace Bersih & Terstruktur) -->
  <?php
    $jmlSemuaProduk = count($semuaProduk);
    $jmlTersediaProduk = count(array_filter($semuaProduk, static fn(array $r): bool => ($r['kategori'] ?? '') === 'tersedia'));
    $jmlCustomProduk = count(array_filter($semuaProduk, static fn(array $r): bool => ($r['kategori'] ?? '') === 'custom'));
  ?>
  <section id="katalog" class="scroll-mt-20 py-12 sm:py-20 bg-white border-b border-[#E7E2D8]">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-5 sm:space-y-7">
      <div class="flex flex-col md:flex-row md:items-end justify-between gap-3">
        <div class="space-y-1">
          <p class="eyebrow">Katalog</p>
          <h2 class="font-display text-2xl sm:text-3xl font-semibold tracking-tight text-[#1C1917]">Koleksi &amp; Pesanan Custom</h2>
          <p class="text-xs sm:text-sm text-[#78716C] max-w-xl">
            Melayani pesanan khusus (custom) dengan berbagai desain dalam partai kecil ataupun besar.
          </p>
        </div>
        <button type="button" onclick="bukaModalCustom()" class="btn btn-outline btn-sm self-start md:self-auto shrink-0">
          + Request Desain Custom
        </button>
      </div>

      <!-- Toolbar Marketplace: Pencarian, Urutkan & Filter Kategori -->
      <div class="p-3 sm:p-3.5 rounded-2xl bg-[#FAF9F6] border border-[#E7E2D8] space-y-2.5">
        <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
          <div class="relative flex-1">
            <input type="search" id="cariKatalog" oninput="terapkanFilterKatalog()"
                   placeholder="Cari pot, vas, guci, atau ukuran..." class="ui-input-sm ui-input-search w-full">
            <svg class="w-4 h-4 text-[#78716C] absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
            <button type="button" id="btnResetCari" onclick="resetCariKatalog()" aria-label="Hapus pencarian"
                    class="hidden absolute right-2 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full text-[#78716C] hover:text-[#1C1917] hover:bg-[#EFECE6] items-center justify-center cursor-pointer transition">
              <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <label for="urutKatalog" class="sr-only">Urutkan produk</label>
            <select id="urutKatalog" onchange="terapkanFilterKatalog()" class="ui-input-sm w-full sm:w-44 text-[#44403C] font-medium">
              <option value="default">Urutan Default</option>
              <option value="harga_asc">Harga Terendah</option>
              <option value="harga_desc">Harga Tertinggi</option>
            </select>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="seg-control w-full sm:w-auto">
            <button type="button" onclick="filterKatalog('semua', this)" class="tab-kat seg-btn active flex-1 sm:flex-none">
              Semua <span class="text-[11px] font-normal opacity-75 tabular">(<?= $jmlSemuaProduk ?>)</span>
            </button>
            <button type="button" onclick="filterKatalog('tersedia', this)" class="tab-kat seg-btn flex-1 sm:flex-none">
              Tersedia <span class="text-[11px] font-normal opacity-75 tabular">(<?= $jmlTersediaProduk ?>)</span>
            </button>
            <button type="button" onclick="filterKatalog('custom', this)" class="tab-kat seg-btn flex-1 sm:flex-none">
              Custom <span class="text-[11px] font-normal opacity-75 tabular">(<?= $jmlCustomProduk ?>)</span>
            </button>
          </div>
          <p id="infoJumlahKatalog" class="text-[11.5px] font-medium text-[#78716C] tabular">
            Menampilkan <?= $jmlSemuaProduk ?> produk
          </p>
        </div>
      </div>

      <div id="gridKatalog" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
        <?php foreach ($semuaProduk as $idxUrut => $p): ?>
          <?php
            $fotoSrc = path_foto_aman($p['foto']);
            $daftarFotoProduk = gabung_daftar_foto_produk($fotoSrc, $galeriProdukMap[(int) $p['id']] ?? [], 5);
            $isCustomKat = $p['kategori'] === 'custom';
            $varianProduk = $varianProdukMap[(int) $p['id']] ?? [];
            $ringkasVar = ringkas_varian_produk($varianProduk);
            $punyaVarian = $ringkasVar['punya_varian'];
            $stokVal = $punyaVarian ? $ringkasVar['stok_total'] : (int) ($p['stok'] ?? 0);
            $isSold = (int) ($p['is_sold'] ?? 0) === 1;
            $habis = $isSold || (!$isCustomKat && $stokVal <= 0);
            $dimensiProduk = $punyaVarian ? $ringkasVar['ringkasan_ukuran'] : format_dimensi_produk($p);
            $hargaKartuMin = $punyaVarian ? $ringkasVar['harga_min'] : (int) $p['harga'];
            $hargaKartuMax = $punyaVarian ? $ringkasVar['harga_max'] : (int) $p['harga'];
            $cariVarian = implode(' ', array_column($varianProduk, 'label'));
            $ratInfo = $ratingProdukMap[(int) $p['id']] ?? null;
            $teksStokRingkas = $isSold
                ? 'SOLD'
                : ($isCustomKat
                    ? 'Made to order'
                    : ($habis ? 'Habis' : ($stokVal <= 5 ? 'Sisa ' . $stokVal : 'Stok ' . $stokVal)));
            $produkObj = [
                'id'          => (int) $p['id'],
                'nama'        => $p['nama'],
                'kategori'    => $p['kategori'],
                'harga'       => $hargaKartuMin,
                'harga_max'   => $hargaKartuMax,
                'satuan'      => $p['satuan'],
                'stok'        => $stokVal,
                'is_sold'     => $isSold,
                'tinggi_cm'   => (string) ($p['tinggi_cm'] ?? ''),
                'diameter_cm' => (string) ($p['diameter_cm'] ?? ''),
                'dimensi'     => $dimensiProduk,
                'deskripsi'   => $p['deskripsi'],
                'rating'      => $ratInfo ? $ratInfo['rata'] : '',
                'ulasan'      => $ratInfo ? $ratInfo['jumlah'] : 0,
                'foto'        => $fotoSrc,
                'galeri'      => $daftarFotoProduk,
                'varian'      => $varianProduk,
            ];
            if ($bukaModalOtomatis && (int) ($_POST['produk_id'] ?? 0) === (int) $p['id']) {
                $produkReloadData = $produkObj;
            }
            $produkPayload = json_encode($produkObj, JSON_HEX_APOS | JSON_HEX_QUOT);
          ?>
          <article data-kat="<?= e($p['kategori']) ?>"
                   data-harga="<?= (int) $hargaKartuMin ?>"
                   data-urutan="<?= (int) $idxUrut ?>"
                   data-cari="<?= e(mb_strtolower($p['nama'] . ' ' . $p['deskripsi'] . ' ' . $dimensiProduk . ' ' . $cariVarian . ' ' . $p['kategori'])) ?>"
                   onclick='bukaDetailProduk(<?= $produkPayload ?>)'
                   class="kartu-produk craft-card overflow-hidden flex flex-col cursor-pointer <?= $habis ? 'opacity-75' : '' ?>">
            <div class="photo-frame is-loading aspect-square relative border-b border-[#F2EFE9]">
              <img src="<?= e($fotoSrc) ?>" alt="<?= e($p['nama']) ?>" loading="lazy" decoding="async"
                   onload="this.parentElement?.classList.remove('is-loading')"
                   onerror="this.parentElement?.classList.remove('is-loading')"
                   class="w-full h-full object-cover <?= $habis ? 'grayscale-[45%]' : '' ?>">
              <?php if ($isSold): ?>
                <span class="badge absolute top-2 left-2 bg-[#1C1917]/90 text-white tracking-wider">SOLD</span>
              <?php elseif ($isCustomKat): ?>
                <span class="badge absolute top-2 left-2 bg-[#2D160B]/88 text-white backdrop-blur-xs">Custom</span>
              <?php elseif ($habis): ?>
                <span class="badge absolute top-2 left-2 bg-rose-700/90 text-white">Habis</span>
              <?php endif; ?>
              <?php if (count($daftarFotoProduk) > 1): ?>
                <span class="absolute bottom-2 right-2 z-[2] px-1.5 py-0.5 rounded-md bg-black/55 text-white text-[10px] font-semibold tabular backdrop-blur-xs">
                  <?= count($daftarFotoProduk) ?> foto
                </span>
              <?php endif; ?>
            </div>

            <div class="p-2.5 sm:p-3.5 flex flex-col flex-1">
              <!-- 1. Judul (maks 2 baris, tinggi seragam) -->
              <h3 class="font-semibold text-[#1C1917] text-[13px] sm:text-[14.5px] leading-snug line-clamp-2 min-h-[2.6em]"><?= e($p['nama']) ?></h3>

              <!-- 2. Harga (jangkar utama 1 baris penuh, tidak pernah terpotong tombol) -->
              <div class="mt-1.5 leading-tight">
                <?php if ($hargaKartuMin > 0): ?>
                  <p class="product-price text-[14.5px] sm:text-[16px] truncate">
                    <?php if ($isCustomKat || $hargaKartuMax > $hargaKartuMin): ?>
                      <span class="text-[11px] font-semibold text-[#78716C] mr-0.5">Mulai</span>
                    <?php endif; ?>
                    <?= rupiah($hargaKartuMin) ?>
                  </p>
                <?php else: ?>
                  <p class="text-[13px] sm:text-[14px] font-bold text-[#44403C]">Sesuai desain</p>
                <?php endif; ?>
              </div>

              <!-- 3. Atribut Ukuran / Varian -->
              <?php if ($dimensiProduk !== ''): ?>
                <p class="mt-1 text-[11px] text-[#78716C] truncate tabular"><?= e($dimensiProduk) ?></p>
              <?php endif; ?>

              <!-- 4. Baris Bawah: Stok/Rating + Tombol Cepat -->
              <div class="pt-2.5 mt-auto border-t border-[#F2EFE9] flex items-center justify-between gap-1.5">
                <div class="flex items-center gap-1.5 min-w-0 text-[11px] sm:text-xs text-[#78716C]">
                  <?php if ($ratInfo): ?>
                    <span class="inline-flex items-center gap-0.5 font-semibold text-[#1C1917] shrink-0 tabular">
                      <span class="text-amber-500">&#9733;</span><?= e($ratInfo['rata']) ?>
                    </span>
                    <span class="text-[#D6CEC2]">&middot;</span>
                  <?php endif; ?>
                  <span class="truncate tabular <?= (!$isSold && !$isCustomKat && !$habis && $stokVal <= 5) ? 'text-[#B83D12] font-semibold' : '' ?>">
                    <?= e($teksStokRingkas) ?>
                  </span>
                </div>

                <?php if ($habis): ?>
                  <button type="button" disabled onclick="event.stopPropagation()" class="btn btn-neutral btn-sm px-2.5 py-1 text-[11px] shrink-0"><?= $isSold ? 'SOLD' : 'Habis' ?></button>
                <?php else: ?>
                  <button type="button"
                          onclick='event.stopPropagation(); bukaModalProduk(<?= $produkPayload ?>)'
                          class="btn btn-card-order btn-sm px-2.5 sm:px-3 py-1 text-[11.5px] sm:text-xs shrink-0">
                    Pesan
                  </button>
                <?php endif; ?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <div id="kosongKatalog" class="hidden craft-card p-8 text-center text-sm text-[#78716C] space-y-3">
        <p>Produk yang Anda cari belum ada di katalog siap pakai.</p>
        <button type="button" onclick="bukaModalCustom()" class="btn btn-brand btn-sm">Request Desain Custom &rarr;</button>
      </div>
    </div>
  </section>

  <!-- Ulasan Pembeli Terverifikasi -->
  <section id="ulasan" class="scroll-mt-20 py-10 sm:py-20 bg-[#F7F5F0] overflow-x-clip">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-5 sm:space-y-8">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="space-y-1">
          <p class="eyebrow">Ulasan</p>
          <h2 class="font-display text-2xl sm:text-3xl font-semibold tracking-tight text-[#1C1917]">Cerita Pembeli</h2>
        </div>

        <?php if ($jumlahUlasan > 0): ?>
          <div class="flex items-center gap-2">
            <div class="bg-white border border-[#E7E2D8] px-3 sm:px-4 py-1.5 sm:py-2 flex items-center gap-1.5 sm:gap-2 text-[11px] sm:text-xs rounded-full shadow-2xs">
              <span class="text-amber-500 text-xs sm:text-sm">&#9733;</span>
              <strong class="text-[#1C1917] tabular"><?= e($rataRating) ?> / 5.0</strong>
              <span class="text-[#78716C]">&middot; <?= $jumlahUlasan ?> ulasan</span>
            </div>
            <?php if ($jumlahUlasan > 1): ?>
              <span class="sm:hidden text-[11px] font-semibold text-[#78716C]">Geser &rarr;</span>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if (empty($ulasanList)): ?>
        <div class="rounded-xl border border-dashed border-[#D6CEC2] bg-white/60 px-5 py-6 text-center text-xs sm:text-sm text-[#78716C]">
          Belum ada ulasan pembeli. Ulasan terverifikasi tampil otomatis setelah pesanan selesai.
        </div>
      <?php else: ?>
        <div class="flex overflow-x-auto snap-x snap-mandatory no-scrollbar gap-3 pb-1 -mx-4 px-4 sm:mx-0 sm:px-0 sm:pb-0 sm:grid sm:grid-cols-2 lg:grid-cols-3 sm:gap-5">
          <?php foreach ($ulasanList as $u): ?>
            <article class="craft-card w-[78vw] max-w-[290px] shrink-0 snap-start sm:w-auto sm:max-w-none p-4 sm:p-5 flex flex-col gap-2.5 sm:gap-3">
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                  <span class="w-8 h-8 sm:w-9 sm:h-9 rounded-full bg-orange-50 text-[#B83D12] font-bold text-xs flex items-center justify-center shrink-0">
                    <?= e(inisial_nama($u['nama_pelanggan'])) ?>
                  </span>
                  <div class="min-w-0">
                    <p class="font-bold text-xs sm:text-sm text-[#1C1917] truncate"><?= e($u['nama_pelanggan']) ?></p>
                    <p class="text-[10px] sm:text-[11px] text-[#78716C] tabular"><?= date('d M Y', strtotime($u['dibuat_pada'])) ?></p>
                  </div>
                </div>
                <span class="text-amber-500 text-[11px] sm:text-xs shrink-0"><?= str_repeat('★', (int) $u['rating']) ?></span>
              </div>

              <p class="text-xs sm:text-sm text-[#44403C] flex-1 leading-relaxed line-clamp-3 sm:line-clamp-none">&ldquo;<?= e($u['komentar']) ?>&rdquo;</p>

              <div class="pt-2 border-t border-stone-100 flex items-center justify-between gap-2 text-[10px] sm:text-[11px]">
                <span class="text-[#78716C] truncate"><?= e($u['nama_produk'] ?? 'Produk Gerabah') ?></span>
                <span class="text-emerald-700 font-semibold shrink-0">&#10003; Terverifikasi</span>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Footer 3 Kolom Gelap Hangat (Ringkas di Mobile, 3 Kolom di Desktop) -->
  <?php
    $waTampil = preg_replace('/^62(\d{3})(\d{4})(\d+)$/', '+62 $1-$2-$3', UMKM_WHATSAPP) ?: ('+' . UMKM_WHATSAPP);
  ?>
  <footer id="kontak" class="scroll-mt-20 bg-gradient-to-b from-[#261209] to-[#160A04] text-stone-300 border-t border-amber-900/30">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-8 pb-6 sm:pt-12 sm:pb-8">
      <div class="grid md:grid-cols-12 gap-5 md:gap-9 pb-6 sm:pb-10">

        <!-- Kolom 1: Brand & Deskripsi -->
        <div class="md:col-span-4 space-y-2.5">
          <div class="flex items-center gap-2.5">
            <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>"
                 style="filter: brightness(0) invert(1);" class="h-8 sm:h-9 w-auto object-contain shrink-0">
            <p class="font-display font-semibold text-base sm:text-lg tracking-tight text-white leading-tight">
              Rumah Gerabah <span class="text-[#F2D3A8]">Darno Production</span>
            </p>
          </div>
          <p class="text-xs text-stone-400 leading-relaxed">
            Pengrajin gerabah tanah liat asli <?= e(UMKM_LOKASI) ?> &mdash; melayani semua bentuk &amp; desain gerabah.
          </p>
        </div>

        <!-- Kolom 2: Hubungi Kami -->
        <div class="md:col-span-4 pt-4 border-t border-white/10 md:pt-0 md:border-0 space-y-2.5">
          <h3 class="font-bold text-[11px] sm:text-xs uppercase tracking-widest text-amber-200/80">Kontak &amp; Lokasi</h3>
          <ul class="space-y-2 text-xs text-stone-300">
            <li class="flex items-start gap-2">
              <svg class="w-3.5 h-3.5 sm:w-4 sm:h-4 text-amber-400 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M12 21s7-6.2 7-11a7 7 0 1 0-14 0c0 4.8 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>
              </svg>
              <span class="leading-snug"><?= e(UMKM_ALAMAT) ?></span>
            </li>
            <li class="flex flex-wrap items-center gap-x-4 gap-y-2">
              <a href="<?= e($waChatLangsung) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 hover:text-white transition">
                <svg class="w-3.5 h-3.5 text-amber-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 3.1 5.2 2 2 0 0 1 5.1 3h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.8a2 2 0 0 1-.5 2.1L9 10.9a16 16 0 0 0 4.1 4.1l1.3-1.3a2 2 0 0 1 2.1-.5c.8.3 1.8.6 2.8.7A2 2 0 0 1 22 16.9z"/>
                </svg>
                <span class="tabular"><?= e($waTampil) ?></span>
              </a>
              <a href="<?= e(UMKM_INSTAGRAM) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 hover:text-white transition">
                <svg class="w-3.5 h-3.5 text-amber-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                  <rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="0.8" fill="currentColor"/>
                </svg>
                <span><?= e(UMKM_INSTAGRAM_HANDLE) ?></span>
              </a>
            </li>
            <li class="flex items-center gap-2 text-stone-400">
              <svg class="w-3.5 h-3.5 text-amber-400 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>
              </svg>
              <span><?= e(UMKM_JAM_KERJA) ?></span>
            </li>
          </ul>
        </div>

        <!-- Kolom 3: Layanan Pesanan -->
        <div class="md:col-span-4 pt-4 border-t border-white/10 md:pt-0 md:border-0 space-y-2.5">
          <h3 class="font-bold text-[11px] sm:text-xs uppercase tracking-widest text-amber-200/80">Layanan Pesanan</h3>
          <p class="text-xs text-stone-400 leading-relaxed">
            Melayani pesanan khusus (custom) dengan berbagai desain dalam partai kecil ataupun besar.
          </p>
          <div class="flex flex-wrap gap-2 pt-0.5">
            <button type="button" onclick="bukaModalCustom()"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-[#B83D12] text-white hover:bg-[#962F0B] transition cursor-pointer">
              <span>Pesan Custom</span>
              <span>&rarr;</span>
            </button>
            <a href="<?= e($waLuarDiy) ?>" target="_blank" rel="noopener"
               class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold bg-white/10 text-stone-200 border border-white/15 hover:bg-white/20 hover:text-white transition">
              <span>Luar DIY via WA</span>
            </a>
          </div>
        </div>

      </div>

      <div class="border-t border-white/10 pt-4 sm:pt-6 text-center text-[11px] sm:text-xs text-stone-400">
        &copy; <?= date('Y') ?> <?= e(UMKM_NAMA) ?> &middot; <?= e(UMKM_LOKASI) ?>, Bantul.
      </div>
    </div>
  </footer>

  <!-- Modal Detail Produk (Editorial 2-Kolom pada Desktop, Ringkas & Tanpa Duplikasi di Mobile) -->
  <div id="modalDetailProduk" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="d_nama">
    <div class="modal-panel modal-panel-detail flex flex-col md:grid md:grid-cols-12 overflow-hidden">
      <!-- Kolom Kiri: Foto Utuh (Square di Desktop) + Strip Thumbnail -->
      <div class="md:col-span-6 bg-[#FAF9F6] flex flex-col border-b md:border-b-0 md:border-r border-[#E7E2D8] shrink-0">
        <div id="d_foto_wrap" class="img-shimmer relative aspect-[4/3] md:aspect-square bg-[#EFECE6] overflow-hidden">
          <img id="d_foto" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" decoding="async"
               onload="this.parentElement?.classList.remove('is-loading')"
               onerror="this.parentElement?.classList.remove('is-loading')"
               class="w-full h-full object-cover">

          <button type="button" onclick="tutupDetailProduk()" aria-label="Tutup detail produk"
                  class="md:hidden absolute top-3 right-3 z-[2] w-9 h-9 rounded-full bg-black/50 text-white hover:bg-black/70 flex items-center justify-center cursor-pointer transition backdrop-blur-xs">
            <svg class="w-[18px] h-[18px] block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
          </button>

          <button type="button" id="d_foto_prev" onclick="geserFotoDetail(-1)" aria-label="Foto sebelumnya"
                  class="hidden absolute left-2.5 top-1/2 -translate-y-1/2 z-[2] w-8 h-8 rounded-full bg-black/45 hover:bg-black/70 text-white items-center justify-center cursor-pointer transition backdrop-blur-xs">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
          </button>
          <button type="button" id="d_foto_next" onclick="geserFotoDetail(1)" aria-label="Foto berikutnya"
                  class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 z-[2] w-8 h-8 rounded-full bg-black/45 hover:bg-black/70 text-white items-center justify-center cursor-pointer transition backdrop-blur-xs">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
          </button>
          <span id="d_foto_counter" class="hidden absolute bottom-2.5 right-3 z-[2] px-2 py-0.5 rounded-full bg-black/55 text-white text-[11px] font-semibold tabular backdrop-blur-xs">1 / 1</span>
        </div>

        <div id="d_thumbs_wrap" class="hidden px-3.5 py-2.5 bg-[#FAF9F6] border-t border-[#E7E2D8] shrink-0">
          <div id="d_thumbs_list" class="flex items-center gap-2 overflow-x-auto no-scrollbar"></div>
        </div>
      </div>

      <!-- Kolom Kanan: Info Produk, Ukuran, Deskripsi & Bar Pesan -->
      <div class="md:col-span-6 flex flex-col min-h-0 flex-1 bg-white">
        <div id="detailProdukBody" class="p-4 sm:p-6 overflow-y-auto overscroll-contain flex-1 min-h-0 space-y-4">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-1.5 flex-wrap">
              <span id="d_kat_badge" class="badge bg-[#F4F1EC] text-[#44403C]">Tersedia</span>
              <span id="d_stok_badge" class="badge bg-emerald-50 text-emerald-800 tabular"></span>
            </div>
            <button type="button" onclick="tutupDetailProduk()" aria-label="Tutup detail produk"
                    class="hidden md:flex w-8 h-8 rounded-lg text-[#78716C] hover:text-[#1C1917] hover:bg-[#F4F1EC] items-center justify-center cursor-pointer transition shrink-0">
              <svg class="w-4 h-4 block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
            </button>
          </div>

          <div class="space-y-1.5">
            <div class="flex items-start justify-between gap-3">
              <h2 id="d_nama" class="font-display text-xl sm:text-2xl font-semibold tracking-tight text-[#1C1917] leading-snug"></h2>
              <span id="d_rating_wrap" class="hidden items-center gap-1 px-2 py-0.5 rounded-md bg-amber-50 text-xs font-semibold text-[#1C1917] shrink-0 tabular">
                <span class="text-amber-500">&#9733;</span>
                <span id="d_rating_val"></span>
              </span>
            </div>
            <p id="d_harga" class="product-price text-lg sm:text-[22px] leading-tight"></p>
          </div>

          <div id="d_varian_wrap" class="hidden space-y-2 pt-2 border-t border-[#EFECE6]">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[#78716C]">Pilih Ukuran</p>
            <div id="d_varian_list" class="flex flex-wrap gap-2"></div>
          </div>

          <p id="d_dimensi_wrap" class="hidden text-xs font-medium text-[#44403C] tabular"></p>

          <div class="pt-3 border-t border-[#EFECE6] space-y-1">
            <p class="text-[11px] font-bold uppercase tracking-wider text-[#78716C]">Deskripsi Produk</p>
            <p id="d_deskripsi" class="text-sm text-[#44403C] leading-relaxed"></p>
          </div>
        </div>

        <div class="px-4 py-3 sm:px-6 sm:py-3.5 border-t border-[#E7E2D8] bg-[#FCFBF9] flex items-center justify-between gap-3 shrink-0">
          <div class="min-w-0">
            <p id="d_footer_label" class="text-[11px] text-[#78716C] leading-none">Siap dipesan</p>
            <p id="d_footer_val" class="text-xs sm:text-[13px] font-bold text-[#1C1917] mt-1 truncate tabular"></p>
          </div>
          <button type="button" id="d_btn_pesan" onclick="pesanDariDetail()" class="btn btn-brand min-h-[44px] px-5 shrink-0">
            Pesan Sekarang &rarr;
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal Pemesanan 3 Langkah (Checkout Modern + Sticky Footer + Peta DIY + Pembayaran) -->
  <div id="modalPesan" class="modal-backdrop <?= $bukaModalOtomatis ? '' : 'hidden' ?>" role="dialog" aria-modal="true" aria-labelledby="judulModal">
    <div class="modal-panel modal-panel-order flex flex-col overflow-hidden">
      <!-- Header Modal Terang Hangat & Stepper Rapi -->
      <div class="order-modal-head px-4 py-3.5 sm:px-6 sm:py-4 shrink-0">
        <div class="flex items-center justify-between gap-3">
          <h2 id="judulModal" class="text-base sm:text-lg font-extrabold tracking-tight text-[#1C1917]">Pesan Gerabah</h2>
          <button type="button" onclick="tutupModal()" aria-label="Tutup modal"
                  class="w-8 h-8 rounded-lg text-[#78716C] hover:text-[#1C1917] hover:bg-[#EFECE6] flex items-center justify-center cursor-pointer transition shrink-0">
            <svg class="w-4 h-4 block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
          </button>
        </div>

        <!-- Progress Bar 3 Langkah -->
        <div class="flex items-center gap-1.5 sm:gap-2.5 mt-3">
          <div class="flex items-center gap-1.5 shrink-0">
            <span id="dotStep1" class="step-dot active">1</span>
            <span id="lblStep1" class="text-[11px] sm:text-xs font-bold text-[#1C1917]">Pesanan</span>
          </div>
          <div id="lineStep12" class="step-line"></div>
          <div class="flex items-center gap-1.5 shrink-0">
            <span id="dotStep2" class="step-dot">2</span>
            <span id="lblStep2" class="text-[11px] sm:text-xs font-medium text-[#78716C]">Lokasi</span>
          </div>
          <div id="lineStep23" class="step-line"></div>
          <div class="flex items-center gap-1.5 shrink-0">
            <span id="dotStep3" class="step-dot">3</span>
            <span id="lblStep3" class="text-[11px] sm:text-xs font-medium text-[#78716C]">Pembayaran</span>
          </div>
        </div>
      </div>

      <form id="formPesanan" method="POST" action="index.php" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="buat_pesanan">
        <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off" aria-hidden="true" class="hidden">
        <input type="hidden" name="produk_id" id="m_produk_id" value="<?= (int) ($_POST['produk_id'] ?? 0) ?>">
        <input type="hidden" name="varian_id" id="m_varian_id" value="<?= (int) ($_POST['varian_id'] ?? 0) ?>">
        <input type="hidden" name="tipe_pesanan" id="m_tipe_pesanan" value="<?= e($_POST['tipe_pesanan'] ?? 'tersedia') ?>">
        <input type="hidden" name="latitude" id="m_lat" value="<?= e((string) ($_POST['latitude'] ?? '')) ?>">
        <input type="hidden" name="longitude" id="m_lng" value="<?= e((string) ($_POST['longitude'] ?? '')) ?>">

        <div id="modalOrderBody" class="p-4 sm:p-6 overflow-y-auto overscroll-contain flex-1 min-h-0">
          <?php if (!empty($errorForm)): ?>
            <div class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
              <?php foreach ($errorForm as $err): ?>
                <p>&bull; <?= e($err) ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <!-- LANGKAH 1: Produk / Custom -->
          <div id="langkah1">
            <div class="space-y-4">
              <!-- Ringkasan Produk Terpilih -->
              <div id="previewProduk" class="flex items-center gap-3.5 pb-4 border-b border-[#EFECE6]">
                <img id="m_foto" src="data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7" alt="" class="w-16 h-16 rounded-xl object-cover bg-[#EFECE6] shrink-0 border border-[#E7E2D8]">
                <div class="min-w-0 flex-1">
                  <p id="m_nama_label" class="font-bold text-[#1C1917] text-sm sm:text-base truncate">Produk Gerabah</p>
                  <p id="m_dimensi_label" class="hidden text-xs text-[#78716C] mt-0.5 tabular"></p>
                  <p id="m_harga_label" class="text-xs font-bold text-[#B83D12] mt-1 tabular"></p>
                </div>
              </div>

              <!-- Pilihan Ukuran (tampil bila produk punya varian) -->
              <div id="bungkusVarianPesan" class="hidden space-y-2 pb-4 border-b border-[#EFECE6]">
                <span class="field-label">Pilih Ukuran</span>
                <div id="m_varian_list" class="flex flex-wrap gap-2"></div>
              </div>

              <!-- Khusus Custom Bebas -->
              <div id="bungkusNamaCustom" class="field-group hidden">
                <label for="nama_produk_custom" class="field-label">Nama / Bentuk Produk Custom</label>
                <input type="text" id="nama_produk_custom" name="nama_produk_custom"
                       value="<?= e($_POST['nama_produk_custom'] ?? '') ?>"
                       placeholder="Misal: Pot bonsai oval diameter 40 cm" class="ui-input">
              </div>

              <!-- Baris Jumlah -->
              <div class="flex items-center justify-between gap-4 pb-4 border-b border-[#EFECE6]">
                <div>
                  <label for="jumlah" class="field-label block">Jumlah Pesanan</label>
                  <p class="text-[11.5px] text-[#78716C] mt-0.5">Atur jumlah unit yang dibutuhkan</p>
                </div>
                <div class="qty-stepper">
                  <button type="button" onclick="ubahJumlah(-1)" aria-label="Kurangi jumlah">&minus;</button>
                  <input type="number" id="jumlah" name="jumlah" min="1" max="1000" required
                         value="<?= e((string) ($_POST['jumlah'] ?? '1')) ?>"
                         oninput="perbaruiEstimasi()" class="tabular">
                  <button type="button" onclick="ubahJumlah(1)" aria-label="Tambah jumlah">+</button>
                </div>
              </div>

              <!-- Catatan -->
              <div class="field-group">
                <label for="catatan" class="field-label">
                  Catatan <span id="labelWajibCustom" class="font-normal text-[#78716C]">(opsional)</span>
                </label>
                <textarea id="catatan" name="catatan" rows="2"
                          placeholder="Warna, ukuran, atau permintaan khusus" class="ui-input"><?= e($_POST['catatan'] ?? '') ?></textarea>
              </div>

              <!-- Khusus Custom: Upload Foto Referensi -->
              <div id="bungkusFotoCustom" class="field-group hidden">
                <span class="field-label">Foto Referensi <span class="font-normal text-[#78716C]">(opsional)</span></span>
                <label for="foto_referensi" id="labelDropzoneCustom" class="dropzone-box">
                  <svg class="w-5 h-5 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                  </svg>
                  <span class="text-xs font-semibold text-[#1C1917]">Pilih foto contoh desain</span>
                  <span class="text-[11px] text-[#78716C]">JPG, PNG, WebP &middot; Maks. 2 MB</span>
                </label>
                <input type="file" id="foto_referensi" name="foto_referensi" accept="image/jpeg,image/png,image/webp"
                       onchange="previewFotoCustom(this)" class="hidden">

                <div id="wrapPreviewCustom" class="hidden items-center gap-3 p-3 rounded-xl bg-[#FAF9F6] border border-[#E7E2D8]">
                  <img id="previewFotoCustomImg" src="" alt="Preview desain custom" class="w-12 h-12 rounded-lg object-cover shrink-0 bg-stone-200">
                  <div class="min-w-0 flex-1">
                    <p id="namaFotoCustom" class="text-xs font-semibold text-[#1C1917] truncate"></p>
                    <button type="button" onclick="hapusFotoCustom()" class="text-[11px] font-semibold text-rose-600 hover:underline mt-0.5 cursor-pointer">
                      Hapus
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- LANGKAH 2: Kontak + Peta Pilih Lokasi & Radius DIY -->
          <div id="langkah2" class="hidden">
            <div class="field-stack">
              <div class="grid sm:grid-cols-2 gap-3.5">
                <div class="field-group">
                  <label for="nama_pelanggan" class="field-label">Nama Lengkap</label>
                  <input type="text" id="nama_pelanggan" name="nama_pelanggan" required
                         value="<?= e($_POST['nama_pelanggan'] ?? '') ?>"
                         placeholder="Nama pemesan" class="ui-input">
                </div>

                <div class="field-group">
                  <label for="no_hp" class="field-label">Nomor WhatsApp</label>
                  <input type="tel" id="no_hp" name="no_hp" inputmode="tel" required
                         value="<?= e($_POST['no_hp'] ?? '') ?>"
                         placeholder="0812-3456-7890"
                         oninput="maskNoHp(this)" class="ui-input tabular">
                </div>
              </div>

              <!-- Peta Penanda Lokasi -->
              <div class="field-group">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <span class="field-label">Titik Lokasi Pengiriman</span>
                  <button type="button" onclick="gunakanGps()" class="btn btn-outline btn-sm">
                    <svg class="w-3.5 h-3.5 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                      <circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3"/>
                    </svg>
                    <span>Gunakan GPS</span>
                  </button>
                </div>

                <div id="petaOrder" class="map-picker-box"></div>

                <div class="space-y-1.5 mt-1">
                  <p id="statusRadius" class="field-hint">
                    Ketuk peta atau pakai GPS untuk lokasi &amp; ongkir (radius <?= (int) RADIUS_MAKS_KM ?> km DIY).
                  </p>
                  <div id="infoOngkirPeta" class="hidden text-xs rounded-xl px-3 py-2"></div>
                </div>
              </div>

              <div class="field-group">
                <label for="wilayah" class="field-label">Kabupaten / Kota</label>
                <select id="wilayah" name="wilayah" required onchange="cekWilayah(true)" class="ui-input">
                  <option value="">-- Pilih wilayah pengiriman --</option>
                  <?php foreach (WILAYAH_DIY as $w): ?>
                    <option value="<?= e($w) ?>" <?= ($_POST['wilayah'] ?? '') === $w ? 'selected' : '' ?>><?= e($w) ?></option>
                  <?php endforeach; ?>
                  <option value="LUAR_DIY" <?= ($_POST['wilayah'] ?? '') === 'LUAR_DIY' ? 'selected' : '' ?>>Luar D.I. Yogyakarta (via WhatsApp)</option>
                </select>
                <div id="peringatanLuarDiy" class="hidden mt-1.5 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs space-y-2">
                  <p>
                    <strong>Pengiriman Luar DIY:</strong> Pesanan ke luar D.I. Yogyakarta dilayani melalui WhatsApp untuk penyesuaian pengiriman dan ekspedisi.
                  </p>
                  <button type="button" onclick="pesanLuarDiyWa()" class="btn btn-emerald btn-sm">
                    Pesan Luar DIY via WhatsApp &rarr;
                  </button>
                </div>
              </div>

              <div class="field-group">
                <label for="alamat" class="field-label">Alamat Lengkap</label>
                <textarea id="alamat" name="alamat" rows="2" required
                          placeholder="Jalan, nomor rumah, RT/RW, dan patokan terdekat" class="ui-input"><?= e($_POST['alamat'] ?? '') ?></textarea>
              </div>
            </div>
          </div>

          <!-- LANGKAH 3: Ringkasan Biaya & Metode Pembayaran -->
          <div id="langkah3" class="hidden">
            <div class="field-stack">
              <!-- Ringkasan Biaya ala Struk Marketplace -->
              <div class="p-4 rounded-2xl bg-[#FAF9F6] border border-[#E7E2D8] space-y-2">
                <p class="text-[11px] font-bold uppercase tracking-wider text-[#78716C] mb-1">Ringkasan Pesanan</p>
                <div class="flex items-start justify-between gap-3 text-xs">
                  <span class="text-[#78716C] shrink-0">Produk</span>
                  <span id="ringkasProdukBayar" class="font-bold text-[#1C1917] text-right"></span>
                </div>
                <div class="flex items-start justify-between gap-3 text-xs">
                  <span class="text-[#78716C] shrink-0">Tujuan</span>
                  <span id="ringkasWilayahBayar" class="font-semibold text-[#44403C] text-right"></span>
                </div>
                <div class="flex items-center justify-between gap-3 text-xs">
                  <span class="text-[#78716C]">Subtotal</span>
                  <span id="ringkasSubtotalBayar" class="font-bold text-[#1C1917] text-right tabular"></span>
                </div>
                <div class="flex items-start justify-between gap-3 text-xs">
                  <span class="text-[#78716C] shrink-0">Estimasi Ongkir</span>
                  <span id="ringkasOngkirBayar" class="font-semibold text-[#44403C] text-right tabular"></span>
                </div>
                <div class="pt-2.5 mt-1 border-t border-dashed border-[#D6CEC2] flex items-center justify-between gap-2">
                  <span class="text-xs font-bold text-[#1C1917]">Estimasi Total</span>
                  <span id="ringkasTotalBayar" class="text-base font-extrabold text-[#B83D12] tabular text-right"></span>
                </div>
              </div>

              <!-- Pilih Metode Pembayaran (Kartu Radio Berikon ala Marketplace) -->
              <div class="field-group">
                <span class="field-label">Metode Pembayaran</span>
                <div class="space-y-2">
                  <label class="pay-option">
                    <span class="pay-option-icon" aria-hidden="true">
                      <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3zM20 14v.01M20 20h.01M14 20h3"/>
                      </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block text-xs sm:text-[13px] font-bold text-[#1C1917] leading-tight">QRIS Resmi</span>
                      <span class="block text-[11px] text-[#78716C] mt-0.5 truncate">Scan lewat e-wallet &amp; m-Banking</span>
                    </span>
                    <input type="radio" name="metode_bayar" id="metode_qris" value="qris"
                           <?= ($_POST['metode_bayar'] ?? 'qris') === 'qris' ? 'checked' : '' ?> onchange="aturMetodeBayar()">
                  </label>

                  <label class="pay-option">
                    <span class="pay-option-icon" aria-hidden="true">
                      <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 10h18M5 10v8M9 10v8M15 10v8M19 10v8M2 18h20M12 3 2 8h20L12 3z"/>
                      </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block text-xs sm:text-[13px] font-bold text-[#1C1917] leading-tight">Transfer Bank / m-Banking</span>
                      <span class="block text-[11px] text-[#78716C] mt-0.5 truncate"><?= $rekeningBank['aktif'] ? 'Rekening ' . e($rekeningBank['bank']) : 'Transfer manual' ?></span>
                    </span>
                    <input type="radio" name="metode_bayar" id="metode_transfer" value="transfer_bank"
                           <?= ($_POST['metode_bayar'] ?? '') === 'transfer_bank' ? 'checked' : '' ?> onchange="aturMetodeBayar()">
                  </label>

                  <label class="pay-option">
                    <span class="pay-option-icon" aria-hidden="true">
                      <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 11.5a8.4 8.4 0 0 1-12.5 7.3L3 20l1.3-5.2A8.4 8.4 0 1 1 21 11.5z"/>
                      </svg>
                    </span>
                    <span class="min-w-0 flex-1">
                      <span class="block text-xs sm:text-[13px] font-bold text-[#1C1917] leading-tight">Konfirmasi WA Dulu</span>
                      <span class="block text-[11px] text-[#78716C] mt-0.5 truncate">Bayar nanti setelah sepakat total &amp; ongkir</span>
                    </span>
                    <input type="radio" name="metode_bayar" id="metode_wa" value="konfirmasi_wa"
                           <?= ($_POST['metode_bayar'] ?? '') === 'konfirmasi_wa' ? 'checked' : '' ?> onchange="aturMetodeBayar()">
                  </label>
                </div>
              </div>

              <!-- Panel QRIS / Transfer Bank m-Banking + Upload Bukti -->
              <div id="panelQrisBayar" class="space-y-3">
                <div id="infoCustomQris" class="hidden px-3 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs">
                  Pesanan custom? Pilih <strong>Konfirmasi WA Dulu</strong>.
                </div>

                <!-- Detail QRIS -->
                <div id="panelInfoQris">
                  <?php if ($qrisAda): ?>
                    <div class="p-4 rounded-2xl bg-[#FAF9F6] border border-[#E7E2D8] text-center space-y-2.5">
                      <div>
                        <p class="text-xs font-bold text-[#1C1917]">RUMAH GERABAH DARNO PRODU</p>
                        <p class="text-[11px] text-[#78716C]">NMID: ID1026653527048</p>
                      </div>
                      <a href="<?= e($qrisDownloadSrc) ?>" target="_blank" rel="noopener"
                         class="inline-block bg-white p-3.5 rounded-xl border border-[#E7E2D8] shadow-2xs">
                        <img src="assets/img/qris-pak-darno.png" alt="QRIS <?= e(UMKM_NAMA) ?>"
                             class="mx-auto w-44 h-44 sm:w-48 sm:h-48 object-contain">
                      </a>
                      <div>
                        <a href="<?= e($qrisDownloadSrc) ?>" download="QRIS-Rumah-Gerabah-Darno-Production.jpg"
                           class="btn btn-outline btn-sm">
                          <svg class="w-4 h-4 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                          </svg>
                          <span>Download QRIS</span>
                        </a>
                      </div>
                    </div>
                  <?php endif; ?>
                </div>

                <!-- Detail Rekening Transfer Bank / m-Banking + Petunjuk Ringkas -->
                <div id="panelInfoTransfer" class="hidden space-y-2.5">
                  <?php if ($rekeningBank['aktif']): ?>
                    <div class="p-3.5 rounded-2xl bg-[#FAF9F6] border border-[#E7E2D8] flex flex-wrap items-center justify-between gap-2.5">
                      <div class="min-w-0">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#B83D12]"><?= e($rekeningBank['bank']) ?></p>
                        <p class="font-mono text-base sm:text-lg font-extrabold text-[#1C1917] tracking-wide select-all tabular mt-0.5"><?= e($rekeningBank['rekening']) ?></p>
                        <p class="text-xs text-[#78716C]">a.n. <strong class="text-[#1C1917]"><?= e($rekeningBank['atas_nama']) ?></strong></p>
                      </div>
                      <button type="button" id="btnSalinRek" onclick="salinNoRekening()" class="btn btn-outline btn-sm shrink-0">
                        Salin
                      </button>
                    </div>

                    <div class="px-3.5 py-3 rounded-xl bg-white border border-[#E7E2D8] space-y-1.5">
                      <p class="text-xs font-bold text-[#1C1917]">Petunjuk Transfer m-Banking</p>
                      <ol class="list-decimal list-inside space-y-1 text-xs text-[#44403C]">
                        <li>Buka aplikasi m-Banking, pilih menu <strong>Transfer</strong>.</li>
                        <li>Masukkan rekening tujuan (<strong><?= e($rekeningBank['bank']) ?></strong>) &amp; cek nama penerima.</li>
                        <li>Transfer sesuai total pesanan, simpan screenshot bukti.</li>
                        <li>Unggah bukti di bawah lalu kirim pesanan.</li>
                      </ol>
                    </div>
                  <?php else: ?>
                    <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex flex-wrap items-center justify-between gap-2">
                      <span>Rekening belum diaktifkan. Gunakan QRIS atau Konfirmasi WA.</span>
                      <button type="button" onclick="pilihMetodeWa()" class="btn btn-outline btn-sm">Pilih Konfirmasi WA</button>
                    </div>
                  <?php endif; ?>
                </div>

                <div id="wrapBuktiBayar" class="field-group">
                  <span id="labelBuktiBayar" class="field-label">Bukti Pembayaran QRIS <span class="text-rose-600">*</span></span>
                  <label for="bukti_bayar" id="labelDropzoneBukti" class="dropzone-box py-3.5">
                    <svg class="w-5 h-5 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                      <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                    <span class="text-xs font-semibold text-[#1C1917]">Unggah bukti pembayaran</span>
                    <span class="text-[11px] text-[#78716C]">JPG, PNG, WebP &middot; Maks. 2 MB</span>
                  </label>
                  <input type="file" id="bukti_bayar" name="bukti_bayar" accept="image/jpeg,image/png,image/webp"
                         onchange="previewBuktiBayar(this)" class="hidden">

                  <p id="peringatanBuktiWajib" class="hidden text-xs font-semibold text-rose-700 bg-rose-50 border border-rose-200 rounded-xl px-3 py-2">
                    Unggah bukti pembayaran dulu, atau pilih <strong>Konfirmasi WA Dulu</strong>.
                  </p>

                  <div id="wrapPreviewBukti" class="hidden items-center gap-3 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200">
                    <img id="previewBuktiImg" src="" alt="Preview bukti bayar" class="w-12 h-12 rounded-lg object-cover shrink-0 bg-white border border-emerald-200">
                    <div class="min-w-0 flex-1">
                      <p id="namaBuktiBayar" class="text-xs font-semibold text-[#1C1917] truncate"></p>
                      <button type="button" onclick="hapusBuktiBayar()" class="text-[11px] font-semibold text-rose-600 hover:underline mt-0.5 cursor-pointer">
                        Hapus
                      </button>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Sticky Footer CTA Bar (Zona Jempol Mobile & Desktop) -->
        <div class="order-modal-foot px-4 py-3 sm:px-6 sm:py-3.5 shrink-0">
          <div id="footLangkah1" class="flex items-center justify-between gap-3">
            <div class="min-w-0">
              <p class="text-[11px] text-[#78716C] leading-none">Estimasi Subtotal</p>
              <p id="infoEstimasi" class="text-sm sm:text-base font-extrabold text-[#B83D12] tabular mt-1 truncate"></p>
            </div>
            <button type="button" onclick="keLangkah(2)" class="btn btn-brand min-h-[44px] px-5 shrink-0">Lanjut ke Lokasi &rarr;</button>
          </div>

          <div id="footLangkah2" class="hidden items-center justify-between gap-2.5">
            <button type="button" onclick="keLangkah(1)" class="btn btn-neutral min-h-[44px]">&larr; Kembali</button>
            <button type="button" id="btnKePembayaran" onclick="keLangkah(3)" class="btn btn-brand min-h-[44px] flex-1 sm:flex-none px-5">Lanjut ke Pembayaran &rarr;</button>
          </div>

          <div id="footLangkah3" class="hidden items-center justify-between gap-2.5">
            <button type="button" onclick="keLangkah(2)" class="btn btn-neutral min-h-[44px]">&larr; Kembali</button>
            <button type="submit" id="btnKirimPesanan" class="btn btn-brand min-h-[44px] flex-1 sm:flex-none px-5">Kirim Pesanan</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    const UMKM_LAT = <?= json_encode(UMKM_LAT) ?>;
    const UMKM_LNG = <?= json_encode(UMKM_LNG) ?>;
    const RADIUS_MAKS_KM = <?= json_encode(RADIUS_MAKS_KM) ?>;
    const ONGKIR_MAKS_UNIT = <?= json_encode((int) $tarifOngkir['maks_unit']) ?>;
    const ONGKIR_ZONA = <?= json_encode($tarifOngkir['zona']) ?>;
    const BANK_REKENING_SALIN = <?= json_encode(preg_replace('/[^0-9]/', '', $rekeningBank['rekening']) ?? '') ?>;
    const BANK_REKENING_AKTIF = <?= json_encode((bool) $rekeningBank['aktif']) ?>;

    let hargaAktif = 0;
    let maksStokAktif = 1000;
    let petaOrder = null;
    let markerPembeli = null;
    let diLuarRadius = false;
    let jarakAktifKm = null;

    function hitungEstimasiOngkirJs(jarakKm, tipe, qty) {
      if (tipe === 'custom' || qty > ONGKIR_MAKS_UNIT) {
        return { ongkir: null, mode: 'wa_volume', label: 'Dihitung via WA sesuai volume/armada' };
      }
      if (jarakKm === null || Number.isNaN(jarakKm)) {
        return { ongkir: null, mode: 'belum_pin', label: 'Konfirmasi via WA (belum tandai peta)' };
      }
      if (jarakKm > RADIUS_MAKS_KM) {
        return { ongkir: null, mode: 'luar_radius', label: 'Di luar jangkauan pengiriman DIY' };
      }
      for (const z of ONGKIR_ZONA) {
        if (jarakKm <= Number(z.maks_km)) {
          const tarif = Math.max(0, Number(z.tarif));
          const teksTarif = tarif === 0 ? 'Gratis Ongkir' : 'Rp ' + tarif.toLocaleString('id-ID');
          return {
            ongkir: tarif,
            mode: 'zona',
            zona: z.label,
            label: teksTarif + ' (' + z.label + ' · final via WA)'
          };
        }
      }
      return { ongkir: null, mode: 'wa_jauh', label: 'Konfirmasi via WA (>30 km)' };
    }

    function perbaruiInfoOngkirPeta() {
      const box = document.getElementById('infoOngkirPeta');
      if (!box) return;
      const tipe = document.getElementById('m_tipe_pesanan').value;
      const qty = Math.max(1, Number(document.getElementById('jumlah').value || 1));
      const est = hitungEstimasiOngkirJs(jarakAktifKm, tipe, qty);

      if (est.mode === 'wa_volume') {
        box.className = 'text-xs rounded-xl px-3 py-2 bg-[#F4F1EC] border border-[#E7E2D8] text-[#44403C]';
        box.innerHTML = '<strong>Ongkir:</strong> Konfirmasi via WA (volume/armada).';
      } else if (est.mode === 'zona') {
        const teksNom = est.ongkir === 0 ? 'Gratis Ongkir' : 'Rp ' + est.ongkir.toLocaleString('id-ID');
        box.className = 'text-xs rounded-xl px-3 py-2 bg-emerald-50 border border-emerald-200 text-emerald-800';
        box.innerHTML = '<strong>Est. Ongkir:</strong> ' + teksNom + ' (' + est.zona + ' · final via WA)';
      } else if (est.mode === 'wa_jauh') {
        box.className = 'text-xs rounded-xl px-3 py-2 bg-amber-50 border border-amber-200 text-amber-800';
        box.innerHTML = '<strong>Est. Ongkir:</strong> Konfirmasi via WA (&gt; 30 km).';
      } else if (est.mode === 'luar_radius') {
        box.className = 'text-xs rounded-xl px-3 py-2 bg-rose-50 border border-rose-200 text-rose-700';
        box.innerHTML = '<strong>Di luar radius ' + RADIUS_MAKS_KM + ' km</strong> area D.I. Yogyakarta.';
      } else {
        box.className = 'hidden text-xs rounded-xl px-3 py-2';
        box.innerHTML = '';
      }
    }

    function toggleMenuMobile() {
      const menu = document.getElementById('menuMobile');
      const btn = document.getElementById('btnMenuMobile');
      const buka = menu.classList.contains('hidden');
      menu.classList.toggle('hidden', !buka);
      document.getElementById('icoMenuOpen').classList.toggle('hidden', buka);
      document.getElementById('icoMenuClose').classList.toggle('hidden', !buka);
      if (btn) btn.setAttribute('aria-expanded', buka ? 'true' : 'false');
    }

    function tutupMenuMobile() {
      const menu = document.getElementById('menuMobile');
      if (!menu || menu.classList.contains('hidden')) return;
      menu.classList.add('hidden');
      document.getElementById('icoMenuOpen').classList.remove('hidden');
      document.getElementById('icoMenuClose').classList.add('hidden');
      const btn = document.getElementById('btnMenuMobile');
      if (btn) btn.setAttribute('aria-expanded', 'false');
    }

    window.addEventListener('resize', () => {
      if (window.innerWidth >= 768) tutupMenuMobile();
    });

    let katAktif = 'semua';
    let produkDetailAktif = null;
    let varianDetailAktif = null;
    let produkOrderAktif = null;
    let varianOrderAktif = null;

    function filterKatalog(kat, btn) {
      katAktif = kat;
      document.querySelectorAll('.tab-kat').forEach((b) => {
        b.classList.toggle('active', b === btn);
      });
      terapkanFilterKatalog();
    }

    function resetCariKatalog() {
      const inp = document.getElementById('cariKatalog');
      if (inp) {
        inp.value = '';
        inp.focus();
      }
      terapkanFilterKatalog();
    }

    function terapkanFilterKatalog() {
      const inp = document.getElementById('cariKatalog');
      const q = (inp?.value || '').trim().toLowerCase();
      const btnReset = document.getElementById('btnResetCari');
      if (btnReset) {
        btnReset.classList.toggle('hidden', q === '');
        btnReset.classList.toggle('flex', q !== '');
      }

      const grid = document.getElementById('gridKatalog');
      const urut = document.getElementById('urutKatalog')?.value || 'default';
      const kartuList = Array.from(document.querySelectorAll('#gridKatalog .kartu-produk'));

      if (grid && kartuList.length > 1) {
        kartuList.sort((a, b) => {
          if (urut === 'harga_asc') {
            const ha = Number(a.dataset.harga || 0) || Number.MAX_SAFE_INTEGER;
            const hb = Number(b.dataset.harga || 0) || Number.MAX_SAFE_INTEGER;
            return ha - hb;
          }
          if (urut === 'harga_desc') {
            return Number(b.dataset.harga || 0) - Number(a.dataset.harga || 0);
          }
          return Number(a.dataset.urutan || 0) - Number(b.dataset.urutan || 0);
        });
        kartuList.forEach((el) => grid.appendChild(el));
      }

      let tampil = 0;
      kartuList.forEach((el) => {
        const cocokKat = katAktif === 'semua' || el.dataset.kat === katAktif;
        const cocokCari = q === '' || (el.dataset.cari || '').includes(q);
        const sembunyi = !(cocokKat && cocokCari);
        el.classList.toggle('hidden', sembunyi);
        if (!sembunyi) tampil++;
      });

      const infoJml = document.getElementById('infoJumlahKatalog');
      if (infoJml) {
        infoJml.textContent = tampil > 0
          ? 'Menampilkan ' + tampil + ' produk'
          : 'Tidak ada produk yang cocok';
      }
      const kosong = document.getElementById('kosongKatalog');
      if (kosong) kosong.classList.toggle('hidden', tampil > 0);
    }

    function renderDimensiDetail(tinggi, diameter, punyaVarian = false) {
      const dimWrap = document.getElementById('d_dimensi_wrap');
      if (!dimWrap) return;
      if (punyaVarian) {
        dimWrap.textContent = '';
        dimWrap.classList.add('hidden');
        return;
      }
      const dimItems = [
        ['Tinggi', tinggi],
        ['Diameter', diameter],
      ].filter(([, v]) => (v || '').trim() !== '');

      if (dimItems.length > 0) {
        dimWrap.textContent = dimItems.map(([label, val]) => {
          const sudahSatuan = /(cm|mm|m|custom|request)/i.test(val);
          return label + ' ' + val + (sudahSatuan ? '' : ' cm');
        }).join(' · ');
        dimWrap.classList.remove('hidden');
      } else {
        dimWrap.textContent = '';
        dimWrap.classList.add('hidden');
      }
    }

    function perbaruiStokDanHargaDetail(p, stok, harga, tinggi, diameter, punyaVarian = false) {
      const isCustom = p.kategori === 'custom';
      const isSold = Boolean(p.is_sold);
      const habis = isSold || (!isCustom && stok <= 0);
      const stokBadge = document.getElementById('d_stok_badge');
      if (isSold) {
        stokBadge.classList.remove('hidden');
        stokBadge.textContent = 'SOLD';
        stokBadge.className = 'badge bg-[#1C1917] text-white tracking-wider';
      } else if (isCustom) {
        stokBadge.classList.add('hidden');
      } else {
        stokBadge.classList.remove('hidden');
        if (habis) {
          stokBadge.textContent = 'Stok Habis';
          stokBadge.className = 'badge bg-rose-50 text-rose-700';
        } else if (stok <= 5) {
          stokBadge.textContent = 'Sisa ' + stok + ' ' + p.satuan;
          stokBadge.className = 'badge bg-amber-50 text-amber-800 tabular';
        } else {
          stokBadge.textContent = 'Stok ' + stok + ' ' + p.satuan;
          stokBadge.className = 'badge bg-emerald-50 text-emerald-800 tabular';
        }
      }

      renderDimensiDetail(tinggi, diameter, punyaVarian);

      document.getElementById('d_harga').textContent = harga > 0
        ? (isCustom ? 'Mulai ' : '') + 'Rp ' + harga.toLocaleString('id-ID') + ' / ' + p.satuan
        : 'Harga sesuai desain';

      const fLbl = document.getElementById('d_footer_label');
      const fVal = document.getElementById('d_footer_val');
      if (fLbl && fVal) {
        if (punyaVarian && varianDetailAktif && varianDetailAktif.label) {
          fLbl.textContent = 'Ukuran dipilih';
          fVal.textContent = varianDetailAktif.label;
        } else if (isSold) {
          fLbl.textContent = 'Status';
          fVal.textContent = 'SOLD';
        } else if (isCustom) {
          fLbl.textContent = 'Tipe Pesanan';
          fVal.textContent = 'Pesanan Custom';
        } else {
          fLbl.textContent = 'Ketersediaan';
          fVal.textContent = habis ? 'Stok Habis' : ('Tersedia ' + stok + ' ' + p.satuan);
        }
      }

      const btnPesan = document.getElementById('d_btn_pesan');
      btnPesan.disabled = habis;
      btnPesan.className = habis ? 'btn btn-neutral min-h-[44px] px-5 shrink-0' : 'btn btn-brand min-h-[44px] px-5 shrink-0';
      btnPesan.textContent = isSold ? 'SOLD' : (habis ? 'Stok Habis' : 'Pesan Sekarang →');
    }

    function pilihVarianDetail(v) {
      const p = produkDetailAktif;
      if (!p || !v) return;
      varianDetailAktif = v;
      document.querySelectorAll('#d_varian_list .variant-chip').forEach((btn) => {
        btn.classList.toggle('active', Number(btn.dataset.vid) === Number(v.id));
      });
      perbaruiStokDanHargaDetail(
        p,
        Number(v.stok || 0),
        Number(v.harga || 0),
        v.tinggi_cm || '',
        v.diameter_cm || '',
        true
      );
    }

    let galeriDetailAktif = [];
    let idxFotoDetail = 0;

    function tampilFotoDetailKe(idx) {
      if (!galeriDetailAktif.length) return;
      const total = galeriDetailAktif.length;
      idxFotoDetail = ((idx % total) + total) % total;

      const dFotoWrap = document.getElementById('d_foto_wrap');
      const dFoto = document.getElementById('d_foto');
      const targetSrc = galeriDetailAktif[idxFotoDetail];
      if (dFotoWrap) dFotoWrap.classList.add('is-loading');
      dFoto.src = targetSrc;
      if (dFoto.complete && dFoto.naturalWidth > 0 && dFotoWrap) {
        dFotoWrap.classList.remove('is-loading');
      }

      const counter = document.getElementById('d_foto_counter');
      if (counter) counter.textContent = (idxFotoDetail + 1) + ' / ' + total;

      document.querySelectorAll('#d_thumbs_list .d-thumb-btn').forEach((btn, i) => {
        const aktif = i === idxFotoDetail;
        btn.classList.toggle('border-[#B83D12]', aktif);
        btn.classList.toggle('border-transparent', !aktif);
        btn.classList.toggle('opacity-65', !aktif);
      });
    }

    function geserFotoDetail(delta) {
      if (galeriDetailAktif.length <= 1) return;
      tampilFotoDetailKe(idxFotoDetail + delta);
    }

    (function initSwipeDetail() {
      const wrap = document.getElementById('d_foto_wrap');
      if (!wrap) return;
      let startX = 0;
      wrap.addEventListener('touchstart', (e) => {
        if (e.touches && e.touches.length === 1) startX = e.touches[0].clientX;
      }, { passive: true });
      wrap.addEventListener('touchend', (e) => {
        if (!e.changedTouches || !e.changedTouches.length || galeriDetailAktif.length <= 1) return;
        const dx = e.changedTouches[0].clientX - startX;
        if (Math.abs(dx) >= 40) geserFotoDetail(dx < 0 ? 1 : -1);
      }, { passive: true });
    })();

    function bukaDetailProduk(p) {
      produkDetailAktif = p;
      varianDetailAktif = null;
      const isCustom = p.kategori === 'custom';
      const daftarVarian = Array.isArray(p.varian) ? p.varian : [];
      galeriDetailAktif = (Array.isArray(p.galeri) && p.galeri.length > 0) ? p.galeri : [p.foto];
      idxFotoDetail = 0;

      const dFoto = document.getElementById('d_foto');
      dFoto.alt = p.nama;

      const banyakFoto = galeriDetailAktif.length > 1;
      const btnPrev = document.getElementById('d_foto_prev');
      const btnNext = document.getElementById('d_foto_next');
      const counter = document.getElementById('d_foto_counter');
      const thumbsWrap = document.getElementById('d_thumbs_wrap');
      const thumbsList = document.getElementById('d_thumbs_list');

      [btnPrev, btnNext].forEach((b) => {
        if (!b) return;
        b.classList.toggle('hidden', !banyakFoto);
        b.classList.toggle('flex', banyakFoto);
      });
      if (counter) counter.classList.toggle('hidden', !banyakFoto);
      if (thumbsWrap) thumbsWrap.classList.toggle('hidden', !banyakFoto);

      if (thumbsList) {
        thumbsList.innerHTML = '';
        if (banyakFoto) {
          galeriDetailAktif.forEach((src, i) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'd-thumb-btn w-12 h-12 rounded-lg overflow-hidden shrink-0 border-2 bg-stone-200 cursor-pointer transition';
            btn.setAttribute('aria-label', 'Foto ' + (i + 1));
            const img = document.createElement('img');
            img.src = src;
            img.alt = p.nama + ' #' + (i + 1);
            img.loading = 'lazy';
            img.decoding = 'async';
            img.className = 'w-full h-full object-cover';
            btn.appendChild(img);
            btn.addEventListener('click', () => tampilFotoDetailKe(i));
            thumbsList.appendChild(btn);
          });
        }
      }

      tampilFotoDetailKe(0);
      document.getElementById('d_nama').textContent = p.nama;
      document.getElementById('d_deskripsi').textContent = p.deskripsi || '-';

      const katBadge = document.getElementById('d_kat_badge');
      katBadge.textContent = isCustom ? 'Custom' : 'Tersedia';
      katBadge.className = 'badge ' + (isCustom ? 'bg-[#2D160B] text-white' : 'bg-[#F4F1EC] text-[#44403C]');

      const ratWrap = document.getElementById('d_rating_wrap');
      if (p.rating && Number(p.ulasan) > 0) {
        document.getElementById('d_rating_val').textContent = p.rating + ' (' + p.ulasan + ')';
        ratWrap.classList.remove('hidden');
        ratWrap.classList.add('inline-flex');
      } else {
        ratWrap.classList.add('hidden');
        ratWrap.classList.remove('inline-flex');
      }

      const varWrap = document.getElementById('d_varian_wrap');
      const varList = document.getElementById('d_varian_list');
      varList.innerHTML = '';

      if (daftarVarian.length > 0) {
        varWrap.classList.remove('hidden');
        daftarVarian.forEach((v) => {
          const habisVar = !isCustom && Number(v.stok || 0) <= 0;
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'variant-chip tabular';
          btn.dataset.vid = String(v.id);
          btn.textContent = v.label;
          btn.disabled = habisVar;
          if (habisVar) btn.title = 'Ukuran ini sedang habis';
          btn.addEventListener('click', () => pilihVarianDetail(v));
          varList.appendChild(btn);
        });
        const defaultVar = daftarVarian.find((v) => isCustom || Number(v.stok || 0) > 0) || daftarVarian[0];
        pilihVarianDetail(defaultVar);
      } else {
        varWrap.classList.add('hidden');
        perbaruiStokDanHargaDetail(
          p,
          Number(p.stok || 0),
          Number(p.harga || 0),
          p.tinggi_cm || '',
          p.diameter_cm || '',
          false
        );
      }

      const body = document.getElementById('detailProdukBody');
      if (body) body.scrollTop = 0;
      document.getElementById('modalDetailProduk').classList.remove('hidden');
      document.body.style.overflow = 'hidden';
    }

    function tutupDetailProduk() {
      document.getElementById('modalDetailProduk').classList.add('hidden');
      document.body.style.overflow = '';
    }

    function pesanDariDetail() {
      const p = produkDetailAktif;
      if (!p || p.is_sold) return;
      const vid = varianDetailAktif ? Number(varianDetailAktif.id) : 0;
      tutupDetailProduk();
      bukaModalProduk(p, vid);
    }

    document.getElementById('modalDetailProduk').addEventListener('click', (e) => {
      if (e.target.id === 'modalDetailProduk') tutupDetailProduk();
    });

    function ubahJumlah(delta) {
      const inp = document.getElementById('jumlah');
      const maks = Math.max(1, maksStokAktif);
      const next = Math.max(1, Math.min(maks, Number(inp.value || 1) + delta));
      inp.value = String(next);
      perbaruiEstimasi();
    }

    function pilihVarianPesan(v) {
      const p = produkOrderAktif;
      if (!p || !v) return;
      const isCustom = p.kategori === 'custom';
      varianOrderAktif = v;

      document.getElementById('m_varian_id').value = String(v.id);
      document.querySelectorAll('#m_varian_list .variant-chip').forEach((btn) => {
        btn.classList.toggle('active', Number(btn.dataset.vid) === Number(v.id));
      });

      hargaAktif = Number(v.harga || 0);
      maksStokAktif = isCustom ? 1000 : Math.max(0, Number(v.stok || 0));
      const inpJumlah = document.getElementById('jumlah');
      const batasMax = Math.max(1, maksStokAktif);
      inpJumlah.max = String(batasMax);
      if (Number(inpJumlah.value || 1) > batasMax) {
        inpJumlah.value = String(batasMax);
      }

      const elDim = document.getElementById('m_dimensi_label');
      elDim.textContent = '';
      elDim.classList.add('hidden');

      const teksStok = isCustom
        ? ''
        : (maksStokAktif > 0 ? ' · Stok ' + maksStokAktif + ' ' + p.satuan : ' · Stok Habis');
      document.getElementById('m_harga_label').textContent = (hargaAktif > 0
        ? (isCustom ? 'Mulai ' : '') + 'Rp ' + hargaAktif.toLocaleString('id-ID') + ' / ' + p.satuan
        : 'Harga sesuai desain (konfirmasi WA)') + teksStok;

      perbaruiEstimasi();
    }

    function bukaModalProduk(p, preselectVarianId = 0) {
      produkOrderAktif = p;
      varianOrderAktif = null;
      const isCustom = p.kategori === 'custom';
      const daftarVarian = Array.isArray(p.varian) ? p.varian : [];

      document.getElementById('m_produk_id').value = String(p.id);
      document.getElementById('m_varian_id').value = '0';
      document.getElementById('m_tipe_pesanan').value = p.kategori;
      document.getElementById('judulModal').textContent = isCustom ? 'Pesan Custom' : 'Pesan Produk';

      document.getElementById('previewProduk').classList.remove('hidden');
      document.getElementById('bungkusNamaCustom').classList.add('hidden');
      document.getElementById('nama_produk_custom').value = '';
      document.getElementById('nama_produk_custom').required = false;

      document.getElementById('m_foto').src = p.foto;
      document.getElementById('m_nama_label').textContent = p.nama;
      const inpJumlah = document.getElementById('jumlah');
      inpJumlah.value = '1';

      const varWrap = document.getElementById('bungkusVarianPesan');
      const varList = document.getElementById('m_varian_list');
      varList.innerHTML = '';

      if (daftarVarian.length > 0) {
        varWrap.classList.remove('hidden');
        daftarVarian.forEach((v) => {
          const habisVar = !isCustom && Number(v.stok || 0) <= 0;
          const btn = document.createElement('button');
          btn.type = 'button';
          btn.className = 'variant-chip tabular';
          btn.dataset.vid = String(v.id);
          btn.textContent = v.label;
          btn.disabled = habisVar;
          if (habisVar) btn.title = 'Ukuran ini sedang habis';
          btn.addEventListener('click', () => pilihVarianPesan(v));
          varList.appendChild(btn);
        });
        const pilihanAwal = (preselectVarianId > 0
            ? daftarVarian.find((v) => Number(v.id) === Number(preselectVarianId) && (isCustom || Number(v.stok || 0) > 0))
            : null)
          || daftarVarian.find((v) => isCustom || Number(v.stok || 0) > 0)
          || daftarVarian[0];
        pilihVarianPesan(pilihanAwal);
      } else {
        varWrap.classList.add('hidden');
        hargaAktif = Number(p.harga || 0);
        maksStokAktif = isCustom ? 1000 : Math.max(1, Number(p.stok || 1));
        inpJumlah.max = String(maksStokAktif);

        const elDim = document.getElementById('m_dimensi_label');
        if (p.dimensi) {
          elDim.textContent = 'Ukuran: ' + p.dimensi;
          elDim.classList.remove('hidden');
        } else {
          elDim.textContent = '';
          elDim.classList.add('hidden');
        }
        const teksStok = isCustom ? '' : ' · Stok ' + maksStokAktif + ' ' + p.satuan;
        document.getElementById('m_harga_label').textContent = (hargaAktif > 0
          ? (isCustom ? 'Mulai ' : '') + 'Rp ' + hargaAktif.toLocaleString('id-ID') + ' / ' + p.satuan
          : 'Harga sesuai desain (konfirmasi WA)') + teksStok;
      }

      document.getElementById('labelWajibCustom').textContent = isCustom ? '(wajib detail ukuran/bentuk)' : '(opsional)';
      document.getElementById('catatan').required = isCustom;
      document.getElementById('bungkusFotoCustom').classList.toggle('hidden', !isCustom);
      if (!isCustom) hapusFotoCustom();
      hapusBuktiBayar();
      document.getElementById('metode_qris').checked = !isCustom;
      document.getElementById('metode_transfer').checked = false;
      document.getElementById('metode_wa').checked = isCustom;
      aturMetodeBayar();

      perbaruiEstimasi();
      keLangkah(1);
      tampilModal(true);
    }

    function bukaModalCustom() {
      produkOrderAktif = null;
      varianOrderAktif = null;
      hargaAktif = 0;
      maksStokAktif = 1000;
      const inpJumlah = document.getElementById('jumlah');
      inpJumlah.max = '1000';
      inpJumlah.value = '1';
      document.getElementById('m_produk_id').value = '0';
      document.getElementById('m_varian_id').value = '0';
      document.getElementById('bungkusVarianPesan').classList.add('hidden');
      document.getElementById('m_varian_list').innerHTML = '';
      document.getElementById('m_tipe_pesanan').value = 'custom';
      document.getElementById('judulModal').textContent = 'Pesan Custom';
      document.getElementById('previewProduk').classList.add('hidden');
      document.getElementById('bungkusNamaCustom').classList.remove('hidden');
      document.getElementById('nama_produk_custom').required = true;
      document.getElementById('labelWajibCustom').textContent = '(wajib ukuran/detail custom)';
      document.getElementById('catatan').required = true;
      document.getElementById('bungkusFotoCustom').classList.remove('hidden');
      hapusBuktiBayar();
      document.getElementById('metode_qris').checked = false;
      document.getElementById('metode_transfer').checked = false;
      document.getElementById('metode_wa').checked = true;
      aturMetodeBayar();

      perbaruiEstimasi();
      keLangkah(1);
      tampilModal(true);
    }

    function pilihMetodeWa() {
      const elWa = document.getElementById('metode_wa');
      if (elWa) {
        elWa.checked = true;
        aturMetodeBayar();
      }
    }

    function salinNoRekening() {
      if (!BANK_REKENING_SALIN) return;
      const btn = document.getElementById('btnSalinRek');
      const selesai = () => {
        if (btn) {
          const asli = btn.textContent;
          btn.textContent = 'Tersalin ✓';
          setTimeout(() => { btn.textContent = asli; }, 2000);
        }
        if (typeof Swal !== 'undefined') {
          Swal.fire({ toast: true, position: 'top', showConfirmButton: false, timer: 2000, icon: 'success', title: 'Nomor rekening disalin' });
        }
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(BANK_REKENING_SALIN).then(selesai).catch(() => prompt('Salin nomor rekening:', BANK_REKENING_SALIN));
      } else {
        prompt('Salin nomor rekening:', BANK_REKENING_SALIN);
      }
    }

    function sinkronTombolKirim() {
      const luarWilayah = document.getElementById('wilayah')?.value === 'LUAR_DIY';
      const wilayahDitolak = luarWilayah || diLuarRadius;
      const pakaiTransfer = document.getElementById('metode_transfer')?.checked ?? false;
      const transferBelumSiap = pakaiTransfer && !BANK_REKENING_AKTIF;
      const btnKirim = document.getElementById('btnKirimPesanan');
      if (btnKirim) btnKirim.disabled = wilayahDitolak || transferBelumSiap;
    }

    function aturMetodeBayar() {
      const pakaiQris = document.getElementById('metode_qris')?.checked ?? false;
      const pakaiTransfer = document.getElementById('metode_transfer')?.checked ?? false;
      const tampilPanel = pakaiQris || pakaiTransfer;
      const butuhBukti = pakaiQris || (pakaiTransfer && BANK_REKENING_AKTIF);
      const panel = document.getElementById('panelQrisBayar');
      if (panel) panel.classList.toggle('hidden', !tampilPanel);
      const panelQris = document.getElementById('panelInfoQris');
      if (panelQris) panelQris.classList.toggle('hidden', !pakaiQris);
      const panelTransfer = document.getElementById('panelInfoTransfer');
      if (panelTransfer) panelTransfer.classList.toggle('hidden', !pakaiTransfer);
      const wrapBukti = document.getElementById('wrapBuktiBayar');
      if (wrapBukti) wrapBukti.classList.toggle('hidden', !butuhBukti);
      const lblBukti = document.getElementById('labelBuktiBayar');
      if (lblBukti) {
        lblBukti.innerHTML = (pakaiTransfer ? 'Bukti Transfer m-Banking' : 'Bukti Pembayaran QRIS') + ' <span class="text-rose-600">*</span>';
      }
      const btnKirim = document.getElementById('btnKirimPesanan');
      if (btnKirim) {
        btnKirim.textContent = (pakaiTransfer && BANK_REKENING_AKTIF)
          ? 'Kirim Pesanan & Bukti Transfer'
          : (pakaiQris ? 'Kirim Pesanan & Bukti QRIS' : 'Kirim Pesanan');
      }
      const isCustom = document.getElementById('m_tipe_pesanan').value === 'custom' || hargaAktif <= 0;
      const infoCustom = document.getElementById('infoCustomQris');
      if (infoCustom) infoCustom.classList.toggle('hidden', !isCustom || !butuhBukti);
      if (!butuhBukti) sembunyikanPeringatanBukti();
      sinkronTombolKirim();
    }

    function sembunyikanPeringatanBukti() {
      const warn = document.getElementById('peringatanBuktiWajib');
      if (warn) warn.classList.add('hidden');
      const dz = document.getElementById('labelDropzoneBukti');
      if (dz) dz.classList.remove('border-rose-400', 'bg-rose-50/70');
    }

    let sedangProsesFile = 0;

    async function stabilkanFileInput(input, maksBytes = 2 * 1024 * 1024) {
      const raw = input?.files?.[0];
      if (!raw) return null;
      // Baca langsung ke memori (ArrayBuffer) agar pointer content:// Chrome Android/Galeri tidak memicu ERR_UPLOAD_FILE_CHANGED saat submit
      const buf = await raw.arrayBuffer();
      if (buf.byteLength > maksBytes) {
        return { error: 'size' };
      }
      const tipe = raw.type || 'image/jpeg';
      const nama = raw.name || 'gambar.jpg';
      const aman = new File([buf], nama, { type: tipe, lastModified: Date.now() });
      if (typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        dt.items.add(aman);
        input.files = dt.files;
      }
      return { file: aman };
    }

    async function previewBuktiBayar(input) {
      if (!input.files?.[0]) { hapusBuktiBayar(); return; }
      sedangProsesFile++;
      try {
        const res = await stabilkanFileInput(input, 2 * 1024 * 1024);
        if (!res) { hapusBuktiBayar(); return; }
        if (res.error === 'size') {
          hapusBuktiBayar();
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'File terlalu besar', text: 'Ukuran bukti transfer maksimal 2 MB.', confirmButtonColor: '#B83D12' });
          } else {
            alert('Ukuran bukti transfer maksimal 2 MB.');
          }
          return;
        }
        const file = res.file;
        sembunyikanPeringatanBukti();
        document.getElementById('previewBuktiImg').src = URL.createObjectURL(file);
        document.getElementById('namaBuktiBayar').textContent = file.name;
        document.getElementById('labelDropzoneBukti').classList.add('hidden');
        const wrap = document.getElementById('wrapPreviewBukti');
        wrap.classList.remove('hidden');
        wrap.classList.add('flex');
      } catch (err) {
        hapusBuktiBayar();
        if (typeof Swal !== 'undefined') {
          Swal.fire({ icon: 'error', title: 'File tidak terbaca', text: 'Simpan dulu screenshot bukti pembayaran ke penyimpanan lokal HP (Galeri/Unduhan), lalu pilih ulang.', confirmButtonColor: '#B83D12' });
        } else {
          alert('File gagal dibaca dari galeri/cloud. Simpan ke penyimpanan lokal HP lalu pilih ulang.');
        }
      } finally {
        sedangProsesFile = Math.max(0, sedangProsesFile - 1);
      }
    }

    function hapusBuktiBayar() {
      const inp = document.getElementById('bukti_bayar');
      if (inp) inp.value = '';
      const lbl = document.getElementById('labelDropzoneBukti');
      if (lbl) lbl.classList.remove('hidden');
      const wrap = document.getElementById('wrapPreviewBukti');
      if (wrap) {
        wrap.classList.add('hidden');
        wrap.classList.remove('flex');
      }
      sembunyikanPeringatanBukti();
    }

    document.getElementById('formPesanan').addEventListener('submit', (e) => {
      if (sedangProsesFile > 0) {
        e.preventDefault();
        if (typeof Swal !== 'undefined') {
          Swal.fire({ toast: true, position: 'top', showConfirmButton: false, timer: 2200, icon: 'info', title: 'Sedang memproses file gambar, tunggu sebentar lalu kirim ulang.' });
        }
        return;
      }
      const pakaiQris = document.getElementById('metode_qris')?.checked ?? false;
      const pakaiTransfer = document.getElementById('metode_transfer')?.checked ?? false;
      const fileBukti = document.getElementById('bukti_bayar')?.files?.[0];
      if ((pakaiQris || pakaiTransfer) && !fileBukti) {
        e.preventDefault();
        const warn = document.getElementById('peringatanBuktiWajib');
        const dz = document.getElementById('labelDropzoneBukti');
        if (warn) warn.classList.remove('hidden');
        if (dz) {
          dz.classList.add('border-rose-400', 'bg-rose-50/70');
          dz.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (typeof Swal !== 'undefined') {
          const namaMet = pakaiTransfer ? 'transfer m-Banking' : 'QRIS';
          Swal.fire({
            icon: 'warning',
            title: 'Bukti Pembayaran Belum Dimasukkan',
            text: 'Silakan unggah screenshot bukti pembayaran ' + namaMet + ' terlebih dahulu untuk melanjutkan pesanan, atau pilih metode "Konfirmasi WA Dulu".',
            confirmButtonText: 'Unggah Bukti Sekarang',
            confirmButtonColor: '#B83D12'
          });
        }
      }
    });

    async function previewFotoCustom(input) {
      if (!input.files?.[0]) { hapusFotoCustom(); return; }
      sedangProsesFile++;
      try {
        const res = await stabilkanFileInput(input, 2 * 1024 * 1024);
        if (!res) { hapusFotoCustom(); return; }
        if (res.error === 'size') {
          hapusFotoCustom();
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'File terlalu besar', text: 'Ukuran foto maksimal 2 MB.', confirmButtonColor: '#B83D12' });
          } else {
            alert('Ukuran foto maksimal 2 MB.');
          }
          return;
        }
        const file = res.file;
        document.getElementById('previewFotoCustomImg').src = URL.createObjectURL(file);
        document.getElementById('namaFotoCustom').textContent = file.name;
        document.getElementById('labelDropzoneCustom').classList.add('hidden');
        const wrap = document.getElementById('wrapPreviewCustom');
        wrap.classList.remove('hidden');
        wrap.classList.add('flex');
      } catch (err) {
        hapusFotoCustom();
        if (typeof Swal !== 'undefined') {
          Swal.fire({ icon: 'error', title: 'File tidak terbaca', text: 'Simpan dulu foto referensi ke penyimpanan lokal HP (Galeri/Unduhan), lalu pilih ulang.', confirmButtonColor: '#B83D12' });
        } else {
          alert('File gagal dibaca dari galeri/cloud. Simpan ke penyimpanan lokal HP lalu pilih ulang.');
        }
      } finally {
        sedangProsesFile = Math.max(0, sedangProsesFile - 1);
      }
    }

    function hapusFotoCustom() {
      document.getElementById('foto_referensi').value = '';
      document.getElementById('labelDropzoneCustom').classList.remove('hidden');
      const wrap = document.getElementById('wrapPreviewCustom');
      wrap.classList.add('hidden');
      wrap.classList.remove('flex');
    }

    function tampilModal(buka) {
      document.getElementById('modalPesan').classList.toggle('hidden', !buka);
      document.body.style.overflow = buka ? 'hidden' : '';
    }

    function tutupModal() {
      tampilModal(false);
    }

    document.getElementById('modalPesan').addEventListener('click', (e) => {
      if (e.target.id === 'modalPesan') tutupModal();
    });

    function fokusField(id, pesan) {
      const el = document.getElementById(id);
      if (el) {
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
        setTimeout(() => el.focus(), 120);
      }
      if (typeof Swal !== 'undefined') {
        Swal.fire({ toast: true, position: 'top', showConfirmButton: false, timer: 2600, icon: 'warning', title: pesan });
      }
    }

    function keLangkah(step) {
      if (step >= 2) {
        const tipe = document.getElementById('m_tipe_pesanan').value;
        const pid = Number(document.getElementById('m_produk_id').value || 0);
        const customNama = document.getElementById('nama_produk_custom').value.trim();
        const qty = Number(document.getElementById('jumlah').value || 0);
        const cat = document.getElementById('catatan').value.trim();

        if (pid === 0 && customNama === '') { fokusField('nama_produk_custom', 'Isi nama/bentuk produk custom dulu'); return; }
        if (produkOrderAktif && Array.isArray(produkOrderAktif.varian) && produkOrderAktif.varian.length > 0) {
          if (!varianOrderAktif) { fokusField('bungkusVarianPesan', 'Pilih ukuran produk terlebih dahulu'); return; }
          if (tipe !== 'custom' && Number(varianOrderAktif.stok || 0) < qty) {
            fokusField('bungkusVarianPesan', 'Stok ukuran terpilih tidak mencukupi');
            return;
          }
        }
        if (qty < 1) { fokusField('jumlah', 'Jumlah minimal 1 unit'); return; }
        if (tipe === 'custom' && cat === '') { fokusField('catatan', 'Tuliskan detail ukuran/bentuk custom'); return; }
      }

      if (step === 3) {
        const nama = document.getElementById('nama_pelanggan').value.trim();
        const hp = document.getElementById('no_hp').value.replace(/\D/g, '');
        const wil = document.getElementById('wilayah').value;
        const alm = document.getElementById('alamat').value.trim();

        if (nama.length < 2) { fokusField('nama_pelanggan', 'Isi nama pemesan terlebih dahulu'); return; }
        if (hp.length < 9) { fokusField('no_hp', 'Isi nomor WhatsApp aktif (9–15 digit)'); return; }
        if (wil === '' || wil === 'LUAR_DIY' || diLuarRadius) { cekWilayah(true); fokusField('wilayah', 'Pilih wilayah pengiriman D.I. Yogyakarta'); return; }
        if (alm.length < 8) { fokusField('alamat', 'Lengkapi alamat pengiriman terlebih dahulu'); return; }

        const pid = Number(document.getElementById('m_produk_id').value || 0);
        const tipe = document.getElementById('m_tipe_pesanan').value;
        const labelVar = varianOrderAktif && varianOrderAktif.label ? ' (' + varianOrderAktif.label + ')' : '';
        const namaItem = pid > 0 ? (document.getElementById('m_nama_label').textContent + labelVar) : document.getElementById('nama_produk_custom').value.trim();
        const qty = Math.max(1, Number(document.getElementById('jumlah').value || 1));
        const subtotal = hargaAktif > 0 ? hargaAktif * qty : 0;
        const estOngkir = hitungEstimasiOngkirJs(jarakAktifKm, tipe, qty);

        document.getElementById('ringkasProdukBayar').textContent = namaItem + ' × ' + qty;
        document.getElementById('ringkasWilayahBayar').textContent = wil + (jarakAktifKm !== null ? ' (~' + jarakAktifKm.toFixed(1) + ' km)' : '');
        document.getElementById('ringkasSubtotalBayar').textContent = subtotal > 0 ? 'Rp ' + subtotal.toLocaleString('id-ID') : 'Sesuai desain (WA)';
        document.getElementById('ringkasOngkirBayar').textContent = estOngkir.label;

        if (subtotal > 0 && estOngkir.ongkir !== null) {
          document.getElementById('ringkasTotalBayar').textContent = 'Rp ' + (subtotal + estOngkir.ongkir).toLocaleString('id-ID');
        } else if (subtotal > 0) {
          document.getElementById('ringkasTotalBayar').textContent = 'Rp ' + subtotal.toLocaleString('id-ID') + ' + ongkir';
        } else {
          document.getElementById('ringkasTotalBayar').textContent = 'Konfirmasi via WA';
        }
        aturMetodeBayar();
      }

      document.getElementById('langkah1').classList.toggle('hidden', step !== 1);
      document.getElementById('langkah2').classList.toggle('hidden', step !== 2);
      document.getElementById('langkah3').classList.toggle('hidden', step !== 3);

      [1, 2, 3].forEach((n) => {
        const f = document.getElementById('footLangkah' + n);
        if (f) {
          f.classList.toggle('hidden', step !== n);
          f.classList.toggle('flex', step === n);
        }
      });

      const modalBody = document.getElementById('modalOrderBody');
      if (modalBody) modalBody.scrollTop = 0;

      const d1 = document.getElementById('dotStep1');
      const d2 = document.getElementById('dotStep2');
      const d3 = document.getElementById('dotStep3');
      const lbl1 = document.getElementById('lblStep1');
      const lbl2 = document.getElementById('lblStep2');
      const lbl3 = document.getElementById('lblStep3');
      const l12 = document.getElementById('lineStep12');
      const l23 = document.getElementById('lineStep23');

      d1.className = step === 1 ? 'step-dot active' : 'step-dot done';
      d1.textContent = step === 1 ? '1' : '✓';
      d2.className = step === 2 ? 'step-dot active' : (step > 2 ? 'step-dot done' : 'step-dot');
      d2.textContent = step > 2 ? '✓' : '2';
      d3.className = step === 3 ? 'step-dot active' : 'step-dot';
      l12.className = step >= 2 ? 'step-line done' : 'step-line';
      l23.className = step >= 3 ? 'step-line done' : 'step-line';

      const clsLbl = (s) => s === step
        ? 'text-[11px] sm:text-xs font-bold text-[#1C1917]'
        : (s < step ? 'text-[11px] sm:text-xs font-semibold text-emerald-700' : 'text-[11px] sm:text-xs font-medium text-[#78716C]');
      if (lbl1) lbl1.className = clsLbl(1);
      if (lbl2) lbl2.className = clsLbl(2);
      if (lbl3) lbl3.className = clsLbl(3);

      if (step === 2) {
        perbaruiInfoOngkirPeta();
        setTimeout(inisialisasiPeta, 100);
      }
    }

    function hitungJarakKm(lat1, lng1, lat2, lng2) {
      const toRad = (deg) => (deg * Math.PI) / 180;
      const dLat = toRad(lat2 - lat1);
      const dLng = toRad(lng2 - lng1);
      const a = Math.sin(dLat / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLng / 2) ** 2;
      return 2 * 6371 * Math.asin(Math.min(1, Math.sqrt(a)));
    }

    function inisialisasiPeta() {
      if (typeof L === 'undefined') return;
      if (!petaOrder) {
        petaOrder = L.map('petaOrder', { zoomControl: true }).setView([UMKM_LAT, UMKM_LNG], 11);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
          attribution: '&copy; OpenStreetMap',
          maxZoom: 19
        }).addTo(petaOrder);

        // Titik toko & lingkaran radius pengiriman
        L.circle([UMKM_LAT, UMKM_LNG], {
          radius: RADIUS_MAKS_KM * 1000,
          color: '#B83D12',
          weight: 1.5,
          fillColor: '#B83D12',
          fillOpacity: 0.08
        }).addTo(petaOrder);

        L.circleMarker([UMKM_LAT, UMKM_LNG], {
          radius: 7,
          color: '#FFFFFF',
          weight: 2,
          fillColor: '#2D160B',
          fillOpacity: 1
        }).addTo(petaOrder).bindPopup('<strong><?= e(UMKM_NAMA) ?></strong><br><?= e(UMKM_LOKASI) ?>');

        petaOrder.on('click', (e) => tandaiLokasi(e.latlng.lat, e.latlng.lng, true));

        const savedLat = parseFloat(document.getElementById('m_lat').value);
        const savedLng = parseFloat(document.getElementById('m_lng').value);
        if (!Number.isNaN(savedLat) && !Number.isNaN(savedLng)) {
          tandaiLokasi(savedLat, savedLng, false);
        }
      }
      petaOrder.invalidateSize();
    }

    async function tandaiLokasi(lat, lng, fetchAlamat) {
      if (!petaOrder) return;
      if (!markerPembeli) {
        markerPembeli = L.marker([lat, lng], { draggable: true }).addTo(petaOrder);
        markerPembeli.on('dragend', () => {
          const pos = markerPembeli.getLatLng();
          tandaiLokasi(pos.lat, pos.lng, true);
        });
      } else {
        markerPembeli.setLatLng([lat, lng]);
      }
      petaOrder.panTo([lat, lng]);

      document.getElementById('m_lat').value = lat.toFixed(6);
      document.getElementById('m_lng').value = lng.toFixed(6);

      const jarak = hitungJarakKm(UMKM_LAT, UMKM_LNG, lat, lng);
      jarakAktifKm = jarak;
      diLuarRadius = jarak > RADIUS_MAKS_KM;
      perbaruiInfoOngkirPeta();
      const statusEl = document.getElementById('statusRadius');

      if (diLuarRadius) {
        statusEl.className = 'text-xs font-semibold text-rose-600';
        statusEl.textContent = `✕ Jarak ${jarak.toFixed(1)} km dari Kasongan (melebihi batas radius ${RADIUS_MAKS_KM} km DIY).`;
        document.getElementById('wilayah').value = 'LUAR_DIY';
        cekWilayah(true);
        return;
      }

      statusEl.className = 'text-xs font-semibold text-emerald-700';
      statusEl.textContent = `✓ Jarak ${jarak.toFixed(1)} km dari Kasongan · Dalam jangkauan pengiriman (mengambil alamat...)`;
      cekWilayah(false);

      if (!fetchAlamat) {
        statusEl.textContent = `✓ Jarak ${jarak.toFixed(1)} km dari Kasongan · Dalam jangkauan pengiriman.`;
        return;
      }

      // shortcut: memakai Nominatim OpenStreetMap gratis (tanpa billing/API key Google); rate limit 1 req/detik.
      try {
        const res = await fetch(`https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=${lat}&lon=${lng}&accept-language=id`);
        if (!res.ok) throw new Error('Gagal');
        const data = await res.json();
        const addr = data.address || {};
        const gabung = [
          addr.road,
          addr.hamlet || addr.neighbourhood || addr.suburb || addr.village,
          addr.city_district || addr.subdistrict || addr.district,
          addr.city || addr.county || addr.regency,
          addr.state
        ].filter(Boolean);
        document.getElementById('alamat').value = gabung.length ? gabung.join(', ') : (data.display_name || '');

        const teksWilayah = JSON.stringify(addr).toLowerCase();
        const selWil = document.getElementById('wilayah');
        if (teksWilayah.includes('bantul')) selWil.value = 'Kabupaten Bantul';
        else if (teksWilayah.includes('sleman')) selWil.value = 'Kabupaten Sleman';
        else if (teksWilayah.includes('kulon progo')) selWil.value = 'Kabupaten Kulon Progo';
        else if (teksWilayah.includes('gunungkidul') || teksWilayah.includes('gunung kidul')) selWil.value = 'Kabupaten Gunungkidul';
        else if (teksWilayah.includes('yogyakarta')) selWil.value = 'Kota Yogyakarta';
        else selWil.value = 'LUAR_DIY';

        statusEl.textContent = `✓ Jarak ${jarak.toFixed(1)} km dari Kasongan · Alamat terisi otomatis (silakan lengkapi nomor rumah/patokan).`;
        cekWilayah(selWil.value === 'LUAR_DIY');
      } catch (err) {
        statusEl.textContent = `✓ Jarak ${jarak.toFixed(1)} km dari Kasongan · Gagal membaca alamat otomatis, silakan ketik alamat manual.`;
      }
    }

    function gunakanGps() {
      if (!navigator.geolocation) {
        if (typeof Swal !== 'undefined') Swal.fire({ icon: 'info', title: 'GPS tidak tersedia', text: 'Silakan klik langsung titik rumah Anda di peta.', confirmButtonColor: '#B83D12' });
        return;
      }
      const statusEl = document.getElementById('statusRadius');
      statusEl.className = 'text-xs text-[#78716C]';
      statusEl.textContent = 'Mencari titik GPS Anda...';
      navigator.geolocation.getCurrentPosition(
        (pos) => {
          inisialisasiPeta();
          petaOrder.setView([pos.coords.latitude, pos.coords.longitude], 15);
          tandaiLokasi(pos.coords.latitude, pos.coords.longitude, true);
        },
        () => {
          statusEl.className = 'text-xs text-rose-600';
          statusEl.textContent = 'Izin lokasi ditolak. Klik langsung titik rumah Anda di peta.';
        },
        { enableHighAccuracy: true, timeout: 8000 }
      );
    }

    function perbaruiEstimasi() {
      const qty = Math.max(1, Number(document.getElementById('jumlah').value || 1));
      document.getElementById('infoEstimasi').textContent = hargaAktif > 0
        ? 'Rp ' + (hargaAktif * qty).toLocaleString('id-ID')
        : 'Konfirmasi via WA';
    }

    function maskNoHp(input) {
      const digits = input.value.replace(/\D/g, '').slice(0, 14);
      const parts = digits.match(/^(\d{0,4})(\d{0,4})(\d{0,6})$/);
      if (!parts) return;
      input.value = [parts[1], parts[2], parts[3]].filter(Boolean).join('-');
    }

    function pesanLuarDiyWa() {
      const pid = Number(document.getElementById('m_produk_id').value || 0);
      const labelVar = varianOrderAktif && varianOrderAktif.label ? ' (' + varianOrderAktif.label + ')' : '';
      const produk = pid > 0
        ? (document.getElementById('m_nama_label').textContent + labelVar)
        : (document.getElementById('nama_produk_custom').value.trim() || 'Gerabah Custom');
      const qty = Math.max(1, Number(document.getElementById('jumlah').value || 1));
      const nama = document.getElementById('nama_pelanggan').value.trim() || '-';
      const alamat = document.getElementById('alamat').value.trim() || '(akan diinfokan)';
      const catatan = document.getElementById('catatan').value.trim();
      const baris = [
        'Halo <?= e(UMKM_NAMA) ?>, saya ingin memesan khusus untuk pengiriman LUAR D.I. Yogyakarta:',
        '',
        'Nama: ' + nama,
        'Produk: ' + produk,
        'Jumlah: ' + qty + ' unit',
        'Alamat Tujuan: ' + alamat,
      ];
      if (catatan) baris.push('Catatan: ' + catatan);
      baris.push('', 'Mohon info estimasi ongkir dan ketersediaannya. Terima kasih.');
      window.open('https://wa.me/' + <?= json_encode(UMKM_WHATSAPP) ?> + '?text=' + encodeURIComponent(baris.join('\n')), '_blank', 'noopener');
    }

    function cekWilayah(scrollKeInfo = false) {
      const luarWilayah = document.getElementById('wilayah').value === 'LUAR_DIY';
      const ditolak = luarWilayah || diLuarRadius;
      const box = document.getElementById('peringatanLuarDiy');
      box.classList.toggle('hidden', !ditolak);
      const btnBayar = document.getElementById('btnKePembayaran');
      if (btnBayar) btnBayar.disabled = ditolak;
      sinkronTombolKirim();

      if (ditolak && scrollKeInfo) {
        box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    }

    document.addEventListener('keydown', (e) => {
      const detailTerbuka = !document.getElementById('modalDetailProduk').classList.contains('hidden');
      if (e.key === 'Escape') {
        if (detailTerbuka) tutupDetailProduk();
        if (!document.getElementById('modalPesan').classList.contains('hidden')) tutupModal();
      } else if (detailTerbuka && galeriDetailAktif.length > 1) {
        if (e.key === 'ArrowLeft') geserFotoDetail(-1);
        else if (e.key === 'ArrowRight') geserFotoDetail(1);
      }
    });

    // Pastikan gambar yang sudah selesai dari cache browser langsung melepas animasi shimmer
    document.querySelectorAll('.photo-frame.is-loading img, .img-shimmer.is-loading img').forEach((img) => {
      if (img.complete) img.closest('.photo-frame, .img-shimmer')?.classList.remove('is-loading');
    });

    <?php if ($bukaModalOtomatis): ?>
    const reloadProduk = <?= json_encode($produkReloadData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const reloadQty = <?= max(1, (int) ($_POST['jumlah'] ?? 1)) ?>;
    const reloadVid = <?= max(0, (int) ($_POST['varian_id'] ?? 0)) ?>;
    const reloadMetode = <?= json_encode((string) ($_POST['metode_bayar'] ?? ''), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    if (reloadProduk) {
      bukaModalProduk(reloadProduk, reloadVid);
      document.getElementById('jumlah').value = String(Math.min(Math.max(1, maksStokAktif), reloadQty));
      if (reloadMetode === 'qris' || reloadMetode === 'transfer_bank' || reloadMetode === 'konfirmasi_wa') {
        document.getElementById('metode_qris').checked = reloadMetode === 'qris';
        document.getElementById('metode_transfer').checked = reloadMetode === 'transfer_bank';
        document.getElementById('metode_wa').checked = reloadMetode === 'konfirmasi_wa';
      }
      perbaruiEstimasi();
    } else {
      const isCustomReload = document.getElementById('m_tipe_pesanan').value === 'custom';
      document.getElementById('judulModal').textContent = isCustomReload ? 'Pesan Custom' : 'Pesan Produk';
      if (document.getElementById('m_produk_id').value === '0') {
        document.getElementById('previewProduk').classList.add('hidden');
        document.getElementById('bungkusNamaCustom').classList.remove('hidden');
      }
      document.getElementById('bungkusFotoCustom').classList.toggle('hidden', !isCustomReload);
    }
    aturMetodeBayar();
    keLangkah(<?= (int) ($langkahReload ?? 2) ?>);
    cekWilayah(false);
    <?php endif; ?>

    <?php if ($pesanSuksesOrder): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'success',
        title: 'Pesanan Tercatat',
        html: 'Kode pesanan Anda: <b><?= e($pesanSuksesOrder['kode']) ?></b>'
            + '<br><span class="text-xs text-[#78716C]">Konfirmasi total &amp; ongkir via WhatsApp, atau pantau status &amp; info pembayaran di link pantau.</span>',
        confirmButtonText: 'Buka WhatsApp Pak Darno',
        confirmButtonColor: '#059669',
        showDenyButton: true,
        denyButtonText: 'Pantau & Pembayaran',
        denyButtonColor: '#2D160B',
        showCancelButton: true,
        cancelButtonText: 'Tutup',
        cancelButtonColor: '#78716C'
      }).then((res) => {
        if (res.isConfirmed) {
          window.open(<?= json_encode($pesanSuksesOrder['wa_link']) ?>, '_blank', 'noopener');
        } else if (res.isDenied && <?= json_encode(!empty($pesanSuksesOrder['pantau_url'])) ?>) {
          window.location.href = <?= json_encode((string) ($pesanSuksesOrder['pantau_url'] ?? '')) ?>;
        }
      });
    }
    <?php endif; ?>

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
