<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();
kirim_header_keamanan(true);
$pdo = db();
pastikan_kolom_ulasan($pdo);

$token = trim((string) ($_GET['token'] ?? $_POST['token'] ?? ''));
$pesanan = null;
$sudahDiulas = false;
$error = '';
$berhasil = false;

if ($token !== '' && preg_match('/^[a-f0-9]{16,64}$/i', $token)) {
    $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE review_token = ? LIMIT 1');
    $stmt->execute([$token]);
    $pesanan = $stmt->fetch() ?: null;

    if ($pesanan) {
        $cekUlasan = $pdo->prepare('SELECT id FROM ulasan WHERE pesanan_id = ? LIMIT 1');
        $cekUlasan->execute([(int) $pesanan['id']]);
        $sudahDiulas = (bool) $cekUlasan->fetchColumn();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pesanan && $pesanan['status'] === 'selesai' && !$sudahDiulas) {
    wajib_csrf();
    $rating = (int) ($_POST['rating'] ?? 0);
    $komentar = trim((string) ($_POST['komentar'] ?? ''));

    if ($rating < 1 || $rating > 5 || mb_strlen($komentar) < 5) {
        $error = 'Pilih bintang 1–5 dan tulis ulasan minimal 5 huruf.';
    } else {
        $pdo->prepare(
            'INSERT INTO ulasan (pesanan_id, produk_id, nama_pelanggan, rating, komentar) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            (int) $pesanan['id'],
            $pesanan['produk_id'] ?: null,
            $pesanan['nama_pelanggan'],
            $rating,
            $komentar,
        ]);
        $berhasil = true;
        $sudahDiulas = true;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Ulasan Pesanan — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css')) ?>">
</head>
<body class="min-h-screen flex items-center justify-center p-3.5 sm:p-5 bg-[#F7F5F0] text-[#1C1917]">
  <div class="w-full max-w-md craft-card p-5 sm:p-8 space-y-5">
    <div class="flex items-center gap-3">
      <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-11 w-auto object-contain">
      <div>
        <p class="font-bold text-[#1C1917] text-base leading-tight"><?= e(UMKM_NAMA) ?></p>
        <p class="text-xs text-[#78716C]">Ulasan Pembeli Terverifikasi</p>
      </div>
    </div>

    <?php if (!$pesanan): ?>
      <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-sm text-rose-700">
        Tautan ulasan tidak valid atau tidak ditemukan.
      </div>
      <a href="index.php" class="btn btn-outline w-full">Kembali ke Katalog</a>

    <?php elseif ($berhasil): ?>
      <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-sm text-emerald-700">
        <strong>Terima kasih, <?= e($pesanan['nama_pelanggan']) ?>!</strong> Ulasan Anda sudah tampil di katalog.
      </div>
      <a href="index.php#ulasan" class="btn btn-brand w-full">Lihat di Halaman Ulasan</a>

    <?php elseif ($sudahDiulas): ?>
      <div class="p-4 rounded-xl bg-[#FAF9F6] border border-[#E7E2D8] text-sm text-[#44403C]">
        Ulasan untuk pesanan <strong><?= e($pesanan['kode_pesanan']) ?></strong> sudah pernah dikirim. Terima kasih!
      </div>
      <a href="index.php#ulasan" class="btn btn-outline w-full">Lihat Ulasan</a>

    <?php elseif ($pesanan['status'] !== 'selesai'): ?>
      <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-sm text-amber-800 space-y-1">
        <p class="font-bold">Pesanan belum sampai</p>
        <p class="text-xs">
          Status pesanan <strong><?= e($pesanan['kode_pesanan']) ?></strong> saat ini:
          <strong><?= e(STATUS_PESANAN[$pesanan['status']] ?? $pesanan['status']) ?></strong>.
          Form ulasan baru terbuka setelah status berubah menjadi Selesai.
        </p>
      </div>
      <a href="index.php" class="btn btn-outline w-full">Kembali ke Katalog</a>

    <?php else: ?>
      <div class="p-3.5 rounded-xl bg-[#FAF9F6] border border-[#E7E2D8] text-xs space-y-0.5">
        <p class="font-bold text-[#1C1917]"><?= e($pesanan['nama_produk']) ?> &times; <?= (int) $pesanan['jumlah'] ?></p>
        <p class="text-[#78716C]">Pembeli: <?= e($pesanan['nama_pelanggan']) ?> &middot; <?= e($pesanan['kode_pesanan']) ?></p>
      </div>

      <?php if ($error !== ''): ?>
        <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="POST" action="ulas.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <input type="hidden" name="rating" id="inputRating" value="5">

        <div class="field-stack">
          <div class="field-group">
            <span class="field-label">Penilaian Anda</span>
            <div class="flex flex-wrap items-center gap-1.5" role="radiogroup" aria-label="Pilih rating bintang">
              <?php for ($b = 1; $b <= 5; $b++): ?>
                <button type="button" data-star="<?= $b ?>" onclick="pilihBintang(<?= $b ?>)" class="star-btn lit" aria-label="<?= $b ?> bintang">&#9733;</button>
              <?php endfor; ?>
              <span id="labelBintang" class="ml-2 text-xs font-semibold text-[#44403C]">Sangat Puas (5/5)</span>
            </div>
          </div>

          <div class="field-group">
            <label for="komentar" class="field-label">Ulasan Produk</label>
            <textarea id="komentar" name="komentar" rows="3" required
                      placeholder="Bagaimana kualitas gerabah dan kondisi saat diterima?" class="ui-input"><?= e($_POST['komentar'] ?? '') ?></textarea>
          </div>
        </div>

        <div class="form-actions flex items-center justify-end gap-2.5">
          <a href="index.php" class="btn btn-neutral">Batal</a>
          <button type="submit" class="btn btn-brand">Kirim Ulasan</button>
        </div>
      </form>
    <?php endif; ?>
  </div>

  <script>
    const teksBintang = { 1: 'Tidak Puas (1/5)', 2: 'Kurang (2/5)', 3: 'Cukup (3/5)', 4: 'Puas (4/5)', 5: 'Sangat Puas (5/5)' };
    function pilihBintang(nilai) {
      document.getElementById('inputRating').value = String(nilai);
      document.getElementById('labelBintang').textContent = teksBintang[nilai] || '';
      document.querySelectorAll('.star-btn').forEach((btn) => {
        btn.classList.toggle('lit', Number(btn.dataset.star) <= nilai);
      });
    }
  </script>
</body>
</html>
