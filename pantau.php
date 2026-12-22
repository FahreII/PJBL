<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();
kirim_header_keamanan(true);
$pdo = db();
pastikan_kolom_ulasan($pdo);
$tarifOngkir = ambil_tarif_ongkir($pdo);
$rekeningBank = ambil_rekening_bank($pdo);
$qrisDownloadSrc = is_file(__DIR__ . '/assets/img/qris-darno-download.jpg')
    ? 'assets/img/qris-darno-download.jpg'
    : 'assets/img/qris-pak-darno.png';

$token = trim((string) ($_GET['token'] ?? ''));
$pesanan = null;
$sudahDiulas = false;

if ($token !== '' && preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
    $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE tracking_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $pesanan = $stmt->fetch() ?: null;

    if ($pesanan) {
        $cekUlasan = $pdo->prepare('SELECT id FROM ulasan WHERE pesanan_id = ? LIMIT 1');
        $cekUlasan->execute([(int) $pesanan['id']]);
        $sudahDiulas = (bool) $cekUlasan->fetchColumn();

        if ($pesanan['status'] === 'selesai' && !$sudahDiulas && empty($pesanan['review_token'])) {
            $tokenUlasBaru = bin2hex(random_bytes(16));
            $pdo->prepare('UPDATE pesanan SET review_token = ? WHERE id = ?')->execute([$tokenUlasBaru, (int) $pesanan['id']]);
            $pesanan['review_token'] = $tokenUlasBaru;
        }
    }
}

$tahap = [
    'baru'     => ['Pesanan Diterima', 'Pesanan tercatat dan menunggu konfirmasi bengkel.'],
    'diproses' => ['Sedang Dikerjakan', 'Gerabah sedang disiapkan di bengkel produksi.'],
    'dikirim'  => ['Dalam Pengiriman', 'Pesanan dalam perjalanan ke alamat tujuan.'],
    'selesai'  => ['Pesanan Selesai', 'Barang telah diterima. Terima kasih atas kepercayaan Anda.'],
];
$urutanTahap = array_keys($tahap);
$idxAktif = $pesanan ? array_search($pesanan['status'], $urutanTahap, true) : false;

$waTanya = 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode(
    $pesanan
        ? 'Halo Pak Darno, saya ingin menanyakan perkembangan pesanan ' . $pesanan['kode_pesanan'] . ' (' . $pesanan['nama_produk'] . ').'
        : 'Halo Pak Darno, saya ingin menanyakan pesanan gerabah saya.'
);

$ogTitle = 'Pantau Pesanan — ' . UMKM_NAMA;
$ogDesc = $pesanan
    ? 'Status pesanan ' . $pesanan['kode_pesanan'] . ': ' . (STATUS_PESANAN[$pesanan['status']] ?? $pesanan['status'])
    : 'Pantau status dan estimasi sampai pesanan gerabah Anda secara langsung.';
$punyaKoordinat = $pesanan && $pesanan['latitude'] !== null && $pesanan['longitude'] !== null;
$fotoKontak = is_file(__DIR__ . '/assets/img/pak-darno.jpg') ? 'assets/img/pak-darno.jpg' : 'assets/img/logo-pak-darno.jpg';
$telHref = 'tel:+' . UMKM_WHATSAPP;
$waTampil = preg_replace('/^62(\d{3})(\d{4})(\d+)$/', '+62 $1-$2-$3', UMKM_WHATSAPP) ?: ('+' . UMKM_WHATSAPP);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($ogTitle) ?></title>
  <meta property="og:title" content="<?= e($ogTitle) ?>">
  <meta property="og:description" content="<?= e($ogDesc) ?>">
  <meta property="og:type" content="website">
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <?php if ($punyaKoordinat): ?>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
  <?php endif; ?>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css')) ?>">
</head>
<body class="min-h-screen flex items-center justify-center p-3.5 sm:p-6 bg-[#F7F5F0] text-[#1C1917]">
  <main class="w-full max-w-lg craft-card overflow-hidden">

    <!-- Header Brand -->
    <div class="px-5 sm:px-7 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-[#EFECE6] bg-white">
      <div class="flex items-center gap-2.5">
        <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-9 w-auto object-contain shrink-0">
        <div>
          <p class="font-extrabold text-[#1C1917] text-sm leading-tight"><?= e(UMKM_NAMA) ?></p>
          <p class="text-[11px] text-[#78716C]">Pemantauan Status Pesanan</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <?php if ($pesanan): ?>
          <button type="button" onclick="bagikanPantau()" class="btn btn-outline btn-sm px-2.5 py-1.5 text-xs">
            <svg class="w-3.5 h-3.5 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
              <line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/><line x1="15.4" y1="6.5" x2="8.6" y2="10.5"/>
            </svg>
            <span>Bagikan</span>
          </button>
        <?php endif; ?>
        <a href="index.php" class="text-xs font-semibold text-[#78716C] hover:text-[#B83D12] transition">Katalog &rarr;</a>
      </div>
    </div>

    <?php if ($punyaKoordinat): ?>
      <!-- Peta Rute Statis: Sentra Gerabah Kasongan -> Titik Rumah Pembeli -->
      <div class="relative bg-[#EFECE6] border-b border-[#E7E2D8]">
        <div id="petaPantau" class="w-full h-52 sm:h-56 z-0"></div>
        <div class="pointer-events-none absolute top-3 left-3 z-[400] max-w-[85%]">
          <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/95 text-[#1C1917] border border-[#E7E2D8] shadow-xs text-[11px] font-bold">
            <span class="w-2 h-2 rounded-full bg-emerald-500 shrink-0"></span>
            <span class="truncate">
              <?= e(UMKM_LOKASI) ?> &rarr; <?= e($pesanan['wilayah']) ?>
              <?php if ($pesanan['jarak_km'] !== null): ?>
                (~<?= number_format((float) $pesanan['jarak_km'], 1, ',', '.') ?> km)
              <?php endif; ?>
            </span>
          </span>
        </div>
        <button type="button" onclick="bagikanPantau()"
                class="absolute bottom-3 right-3 z-[400] inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-white/95 hover:bg-white text-[#1C1917] border border-[#E7E2D8] shadow-sm text-[11px] font-bold cursor-pointer transition">
          <svg class="w-3.5 h-3.5 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
            <circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/>
            <line x1="8.6" y1="13.5" x2="15.4" y2="17.5"/><line x1="15.4" y1="6.5" x2="8.6" y2="10.5"/>
          </svg>
          <span>Bagikan Link Pantau</span>
        </button>
      </div>
    <?php endif; ?>

    <div class="p-5 sm:p-7 space-y-5">
      <div id="toastShare" class="hidden px-3.5 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold text-center">
        Tautan pantau pesanan berhasil disalin — silakan kirim ke keluarga atau penerima.
      </div>

    <?php if (!$pesanan): ?>
      <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-700">
        Tautan pemantauan pesanan tidak valid atau tidak ditemukan. Pastikan Anda membuka link lengkap dari WhatsApp Pak Darno.
      </div>
      <a href="index.php" class="btn btn-outline w-full">Kembali ke Katalog</a>

    <?php else: ?>
      <!-- Info Kode & Estimasi Sampai -->
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p class="text-[11px] font-semibold uppercase tracking-wider text-[#78716C]">Kode Pesanan</p>
          <h1 class="text-xl font-extrabold text-[#1C1917] tabular mt-0.5"><?= e($pesanan['kode_pesanan']) ?></h1>
          <p class="text-xs text-[#78716C] mt-0.5">Atas nama <strong class="text-[#44403C]"><?= e($pesanan['nama_pelanggan']) ?></strong> &middot; <?= date('d M Y, H:i', strtotime($pesanan['dibuat_pada'])) ?> WIB</p>
        </div>
        <span class="badge <?= match ($pesanan['status']) {
            'selesai'    => 'bg-emerald-50 text-emerald-700',
            'dikirim'    => 'bg-orange-50 text-[#B83D12]',
            'diproses'   => 'bg-sky-50 text-sky-700',
            'dibatalkan' => 'bg-rose-50 text-rose-700',
            default      => 'bg-amber-50 text-amber-700',
        } ?>">
          <span class="badge-dot"></span><?= e(STATUS_PESANAN[$pesanan['status']] ?? $pesanan['status']) ?>
        </span>
      </div>

      <!-- Kartu Sorotan Estimasi Sampai -->
      <?php if ($pesanan['status'] === 'dibatalkan'): ?>
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-700">
          <strong>Pesanan Dibatalkan.</strong> Hubungi Pak Darno lewat WhatsApp jika ada pertanyaan atau ingin memesan ulang.
        </div>
      <?php else: ?>
        <div class="p-4 rounded-2xl bg-[#FFF8F4] border border-[#F2D5C4] flex items-start gap-3">
          <span class="w-9 h-9 rounded-xl bg-[#B83D12] text-white flex items-center justify-center shrink-0 mt-0.5">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
              <circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/>
            </svg>
          </span>
          <div>
            <p class="text-[11px] font-bold uppercase tracking-wider text-[#962F0B]">
              <?= $pesanan['status'] === 'selesai' ? 'Status Pengiriman' : 'Perkiraan Barang Sampai' ?>
            </p>
            <p class="text-sm sm:text-base font-extrabold text-[#1C1917] mt-0.5">
              <?php if ($pesanan['status'] === 'selesai'): ?>
                Barang telah sampai di tujuan
              <?php elseif (!empty($pesanan['estimasi_sampai'])): ?>
                <?= e($pesanan['estimasi_sampai']) ?>
              <?php else: ?>
                Sedang dikonfirmasi Pak Darno
              <?php endif; ?>
            </p>
          </div>
        </div>

        <!-- 4-Step Progress Tracker -->
        <ol class="space-y-3.5 pl-1" aria-label="Tahapan pesanan">
          <?php foreach ($urutanTahap as $i => $key): ?>
            <?php
              [$judul, $desc] = $tahap[$key];
              $selesaiTahap = $idxAktif !== false && $i < $idxAktif;
              $sedangAktif = $idxAktif !== false && $i === $idxAktif;
              $finalSelesai = $pesanan['status'] === 'selesai' && $i === 3;
            ?>
            <li class="flex items-start gap-3.5">
              <span class="step-dot shrink-0 mt-0.5 <?= ($selesaiTahap || $finalSelesai) ? 'done' : ($sedangAktif ? 'active' : '') ?>">
                <?= ($selesaiTahap || $finalSelesai) ? '&#10003;' : ($i + 1) ?>
              </span>
              <div class="flex-1 pb-2 <?= $i < 3 ? 'border-b border-[#EFECE6]' : '' ?>">
                <p class="text-sm font-bold <?= ($selesaiTahap || $sedangAktif) ? 'text-[#1C1917]' : 'text-[#A8A29E]' ?>">
                  <?= e($judul) ?>
                </p>
                <?php if ($sedangAktif): ?>
                  <p class="text-xs text-[#78716C] mt-0.5"><?= e($desc) ?></p>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>

      <!-- Ringkasan Detail Pesanan -->
      <div class="p-4 rounded-2xl bg-[#FAF9F6] border border-[#E7E2D8] space-y-2.5 text-xs">
        <div class="flex justify-between gap-3">
          <span class="text-[#78716C]">Produk</span>
          <span class="font-bold text-[#1C1917] text-right"><?= e($pesanan['nama_produk']) ?> &times; <?= (int) $pesanan['jumlah'] ?></span>
        </div>
        <div class="flex justify-between gap-3">
          <span class="text-[#78716C]">Wilayah Tujuan</span>
          <span class="font-semibold text-[#44403C] text-right"><?= e($pesanan['wilayah']) ?></span>
        </div>
        <?php if ((int) $pesanan['total_estimasi'] > 0): ?>
          <div class="flex justify-between gap-3">
            <span class="text-[#78716C]">Estimasi Subtotal Barang</span>
            <span class="font-bold text-[#B83D12] tabular"><?= rupiah($pesanan['total_estimasi']) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between gap-3">
          <span class="text-[#78716C]">Metode Pembayaran</span>
          <span class="font-semibold text-[#44403C] text-right"><?= e(label_metode_bayar((string) ($pesanan['metode_bayar'] ?? 'konfirmasi_wa'))) ?></span>
        </div>
        <div class="flex justify-between gap-3">
          <span class="text-[#78716C]">Estimasi Ongkir</span>
          <span class="font-semibold text-[#44403C] text-right tabular">
            <?php if (isset($pesanan['ongkir_estimasi']) && $pesanan['ongkir_estimasi'] !== null): ?>
              <?= (int) $pesanan['ongkir_estimasi'] === 0 ? 'Gratis Ongkir' : rupiah((int) $pesanan['ongkir_estimasi']) ?> <span class="text-[10px] font-normal text-[#78716C]">(final via WA)</span>
            <?php elseif ($pesanan['tipe_pesanan'] === 'custom' || (int) $pesanan['jumlah'] > (int) $tarifOngkir['maks_unit']): ?>
              Dihitung via WA (volume/armada)
            <?php else: ?>
              Konfirmasi via WA
            <?php endif; ?>
          </span>
        </div>
        <?php if (!empty($pesanan['catatan'])): ?>
          <div class="pt-2 border-t border-[#E7E2D8]">
            <p class="text-[#78716C] mb-0.5">Catatan Custom:</p>
            <p class="text-[#1C1917] font-medium"><?= e($pesanan['catatan']) ?></p>
          </div>
        <?php endif; ?>
        <?php if (!empty($pesanan['foto_referensi']) && str_starts_with((string) $pesanan['foto_referensi'], 'uploads/')): ?>
          <div class="pt-2 border-t border-[#E7E2D8] flex items-center gap-3">
            <img src="<?= e(path_foto_aman($pesanan['foto_referensi'])) ?>" alt="Foto desain custom"
                 class="w-12 h-12 rounded-lg object-cover border border-[#E7E2D8]">
            <a href="<?= e(path_foto_aman($pesanan['foto_referensi'])) ?>" target="_blank" rel="noopener"
               class="link-utility text-xs">
              Lihat foto referensi Anda &rarr;
            </a>
          </div>
        <?php endif; ?>
      </div>

      <!-- Pembayaran QRIS Resmi (tampil saat status baru / diproses) -->
      <?php if (in_array($pesanan['status'], ['baru', 'diproses'], true) && is_file(__DIR__ . '/assets/img/qris-pak-darno.png')): ?>
        <details class="rounded-2xl border border-[#E7E2D8] bg-white overflow-hidden">
          <summary class="px-4 py-3 cursor-pointer flex items-center justify-between gap-2 text-xs font-bold text-[#1C1917] hover:bg-[#FAF9F6] select-none">
            <span>QRIS Resmi</span>
            <span class="text-[#B83D12] font-semibold">Lihat</span>
          </summary>
          <div class="p-4 border-t border-[#EFECE6] text-center space-y-2.5 bg-[#FAF9F6]">
            <a href="<?= e($qrisDownloadSrc) ?>" target="_blank" rel="noopener"
               class="inline-block bg-white p-3.5 rounded-xl border border-[#E7E2D8] shadow-2xs">
              <img src="assets/img/qris-pak-darno.png" alt="QRIS <?= e(UMKM_NAMA) ?>"
                   class="mx-auto w-48 h-48 object-contain">
            </a>
            <div class="pt-0.5 flex flex-col items-center gap-1">
              <a href="<?= e($qrisDownloadSrc) ?>" download="QRIS-Rumah-Gerabah-Darno-Production.jpg"
                 class="btn btn-outline btn-sm">
                <svg class="w-4 h-4 text-[#B83D12]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1">
                  <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>
                </svg>
                <span>Download QRIS</span>
              </a>
              <p class="text-[11px] text-[#78716C]">NMID: ID1026653527048</p>
            </div>
          </div>
        </details>
      <?php endif; ?>

      <!-- Pembayaran Transfer Bank / m-Banking + Petunjuk -->
      <?php if (in_array($pesanan['status'], ['baru', 'diproses'], true) && ($rekeningBank['aktif'] || ($pesanan['metode_bayar'] ?? '') === 'transfer_bank')): ?>
        <details class="rounded-2xl border border-[#E7E2D8] bg-white overflow-hidden" <?= ($pesanan['metode_bayar'] ?? '') === 'transfer_bank' ? 'open' : '' ?>>
          <summary class="px-4 py-3 cursor-pointer flex items-center justify-between gap-2 text-xs font-bold text-[#1C1917] hover:bg-[#FAF9F6] select-none">
            <span>Transfer Bank / m-Banking<?= $rekeningBank['aktif'] ? ' · ' . e($rekeningBank['bank']) : '' ?></span>
            <span class="text-[#B83D12] font-semibold">Lihat</span>
          </summary>
          <div class="p-4 border-t border-[#EFECE6] space-y-3 bg-[#FAF9F6]">
            <?php if ($rekeningBank['aktif']): ?>
              <div class="flex flex-wrap items-center justify-between gap-2 bg-white rounded-xl border border-[#E7E2D8] px-3.5 py-2.5">
                <div class="min-w-0">
                  <p class="text-[10px] font-bold uppercase tracking-wider text-[#B83D12]"><?= e($rekeningBank['bank']) ?></p>
                  <p class="font-mono text-base font-extrabold text-[#1C1917] tracking-wide select-all tabular"><?= e($rekeningBank['rekening']) ?></p>
                  <p class="text-[11px] text-[#78716C]">a.n. <strong class="text-[#1C1917]"><?= e($rekeningBank['atas_nama']) ?></strong></p>
                </div>
                <button type="button" id="btnSalinRekPantau" onclick="salinRekeningPantau()" class="btn btn-outline btn-sm shrink-0">
                  Salin
                </button>
              </div>
            <?php else: ?>
              <p class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                Nomor rekening dikirim via WhatsApp Pak Darno.
              </p>
            <?php endif; ?>

            <div class="bg-white rounded-xl border border-[#E7E2D8] p-3 space-y-1 text-left">
              <p class="text-[11px] font-bold text-[#1C1917]">Petunjuk Transfer m-Banking</p>
              <ol class="list-decimal list-inside space-y-1 text-[11px] text-[#44403C]">
                <li>Buka m-Banking, pilih menu <strong>Transfer</strong>.</li>
                <li>Masukkan rekening tujuan di atas &amp; cek nama penerima.</li>
                <li>Transfer sesuai total pesanan &amp; simpan bukti.</li>
                <li>Kirim bukti ke WhatsApp Pak Darno bila belum diunggah.</li>
              </ol>
            </div>
          </div>
        </details>
      <?php endif; ?>

      <!-- Kartu Kontak Bengkel Pengrajin -->
      <div class="p-3.5 rounded-2xl bg-white border border-[#E7E2D8] flex items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <img src="<?= e($fotoKontak) ?>" alt="<?= e(UMKM_NAMA) ?>" class="w-11 h-11 rounded-full object-cover border border-[#E7E2D8] shrink-0">
          <div class="min-w-0">
            <p class="font-bold text-[#1C1917] text-xs sm:text-sm truncate"><?= e(UMKM_NAMA) ?></p>
            <p class="text-[11px] text-[#78716C] truncate"><?= e(UMKM_LOKASI) ?> &middot; <?= e($waTampil) ?></p>
          </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <a href="<?= e($telHref) ?>" aria-label="Telepon bengkel" title="Telepon"
             class="w-9 h-9 rounded-full bg-[#EFECE6] hover:bg-[#E5E0D6] text-[#44403C] inline-flex items-center justify-center transition">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 3.1 5.2 2 2 0 0 1 5.1 3h3a2 2 0 0 1 2 1.7c.1 1 .4 2 .7 2.8a2 2 0 0 1-.5 2.1L9 10.9a16 16 0 0 0 4.1 4.1l1.3-1.3a2 2 0 0 1 2.1-.5c.8.3 1.8.6 2.8.7A2 2 0 0 1 22 16.9z"/>
            </svg>
          </a>
          <a href="<?= e($waTanya) ?>" target="_blank" rel="noopener" aria-label="Chat WhatsApp" title="WhatsApp"
             class="w-9 h-9 rounded-full bg-emerald-600 hover:bg-emerald-700 text-white inline-flex items-center justify-center transition">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
              <path d="M21 11.5a8.4 8.4 0 0 1-12.5 7.3L3 20l1.3-5.2A8.4 8.4 0 1 1 21 11.5z"/>
            </svg>
          </a>
        </div>
      </div>

      <!-- Tombol Aksi Bawah (Muncul saat pesanan selesai) -->
      <?php if ($pesanan['status'] === 'selesai'): ?>
        <div class="flex flex-col sm:flex-row gap-2.5 pt-1">
          <?php if ($sudahDiulas): ?>
            <a href="index.php#ulasan" class="btn btn-outline flex-1">
              Lihat Ulasan Pembeli
            </a>
          <?php elseif (!empty($pesanan['review_token'])): ?>
            <a href="ulas.php?token=<?= e(urlencode((string) $pesanan['review_token'])) ?>" class="btn btn-brand flex-1">
              <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
              <span>Beri Ulasan</span>
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
    </div>

  </main>

  <script>
    const REKENING_PANTAU = <?= json_encode(preg_replace('/[^0-9]/', '', $rekeningBank['rekening']) ?? '') ?>;

    function salinRekeningPantau() {
      if (!REKENING_PANTAU) return;
      const btn = document.getElementById('btnSalinRekPantau');
      const selesai = () => {
        if (btn) {
          const asli = btn.textContent;
          btn.textContent = 'Tersalin ✓';
          setTimeout(() => { btn.textContent = asli; }, 2000);
        }
      };
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(REKENING_PANTAU).then(selesai).catch(() => prompt('Salin nomor rekening:', REKENING_PANTAU));
      } else {
        prompt('Salin nomor rekening:', REKENING_PANTAU);
      }
    }

    function tampilToastShare() {
      const el = document.getElementById('toastShare');
      if (!el) return;
      el.classList.remove('hidden');
      clearTimeout(window.__shareTimer);
      window.__shareTimer = setTimeout(() => el.classList.add('hidden'), 3200);
    }

    async function bagikanPantau() {
      const url = window.location.href;
      const judul = <?= json_encode($ogTitle) ?>;
      const teks = <?= json_encode($ogDesc) ?>;
      if (navigator.share) {
        try {
          await navigator.share({ title: judul, text: teks, url: url });
          return;
        } catch (err) {
          if (err && err.name === 'AbortError') return;
        }
      }
      if (navigator.clipboard && navigator.clipboard.writeText) {
        try {
          await navigator.clipboard.writeText(url);
          tampilToastShare();
          return;
        } catch (e) {}
      }
      prompt('Salin tautan pemantauan pesanan ini:', url);
    }

    <?php if ($punyaKoordinat): ?>
    if (typeof L !== 'undefined') {
      const asal = [<?= json_encode(UMKM_LAT) ?>, <?= json_encode(UMKM_LNG) ?>];
      const tujuan = [<?= json_encode((float) $pesanan['latitude']) ?>, <?= json_encode((float) $pesanan['longitude']) ?>];
      const map = L.map('petaPantau', { zoomControl: false, scrollWheelZoom: false });
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap',
        maxZoom: 18
      }).addTo(map);

      L.circleMarker(asal, {
        radius: 7, color: '#FFFFFF', weight: 2.5, fillColor: '#2D160B', fillOpacity: 1
      }).addTo(map).bindPopup('<strong><?= e(UMKM_NAMA) ?></strong><br><?= e(UMKM_LOKASI) ?>');

      L.circleMarker(tujuan, {
        radius: 7, color: '#FFFFFF', weight: 2.5, fillColor: '#B83D12', fillOpacity: 1
      }).addTo(map).bindPopup('<strong>Tujuan Pengiriman</strong><br><?= e($pesanan['wilayah']) ?>');

      L.polyline([asal, tujuan], { color: '#B83D12', weight: 3, dashArray: '6, 8', opacity: 0.85 }).addTo(map);
      map.fitBounds([asal, tujuan], { padding: [36, 36], maxZoom: 14 });
    }
    <?php endif; ?>
  </script>
</body>
</html>
