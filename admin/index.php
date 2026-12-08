<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'simpan_kas') {
        $idEdit = (int) ($_POST['id'] ?? 0);
        $hasil = validasi_input_kas($_POST);
        if (!$hasil['ok']) {
            set_flash('error', 'Data belum lengkap', implode(' ', $hasil['errors']));
        } else {
            $d = $hasil['data'];
            if ($idEdit > 0) {
                $pdo->prepare(
                    'UPDATE kas SET tanggal = ?, jenis = ?, nominal = ?, keterangan = ?, jumlah_unit = ? WHERE id = ?'
                )->execute([$d['tanggal'], $d['jenis'], $d['nominal'], $d['keterangan'], $d['jumlah_unit'], $idEdit]);
                set_flash('success', 'Berhasil diperbarui', 'Catatan kas telah diperbarui.');
            } else {
                $pdo->prepare(
                    'INSERT INTO kas (tanggal, jenis, nominal, keterangan, jumlah_unit) VALUES (?, ?, ?, ?, ?)'
                )->execute([$d['tanggal'], $d['jenis'], $d['nominal'], $d['keterangan'], $d['jumlah_unit']]);
                set_flash('success', 'Berhasil dicatat', 'Transaksi kas berhasil disimpan.');
            }
        }
        $bulanRedirect = substr((string) ($_POST['tanggal'] ?? date('Y-m')), 0, 7);
        header('Location: index.php?bulan=' . urlencode($bulanRedirect));
        exit;
    }

    if ($aksi === 'hapus_kas') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT pesanan_id FROM kas WHERE id = ?');
            $stmt->execute([$id]);
            $row = $stmt->fetch();

            $pdo->beginTransaction();
            try {
                $pdo->prepare('DELETE FROM kas WHERE id = ?')->execute([$id]);
                if (!empty($row['pesanan_id'])) {
                    $pdo->prepare('UPDATE pesanan SET sudah_dicatat_kas = 0 WHERE id = ?')->execute([(int) $row['pesanan_id']]);
                }
                $pdo->commit();
                set_flash('success', 'Catatan dihapus', 'Transaksi telah dihapus dari pembukuan.');
            } catch (Throwable $e) {
                $pdo->rollBack();
                set_flash('error', 'Gagal menghapus', 'Terjadi kesalahan saat menghapus catatan.');
            }
        }
        $bulanAktif = (string) ($_POST['bulan_filter'] ?? date('Y-m'));
        header('Location: index.php?bulan=' . urlencode($bulanAktif));
        exit;
    }
}

$bulanFilter = (string) ($_GET['bulan'] ?? date('Y-m'));
if ($bulanFilter !== 'semua' && !preg_match('/^\d{4}-\d{2}$/', $bulanFilter)) {
    $bulanFilter = date('Y-m');
}

if ($bulanFilter === 'semua') {
    $transaksi = $pdo->query('SELECT * FROM kas ORDER BY tanggal DESC, id DESC')->fetchAll();
    $unitPesananBelumKas = (int) $pdo->query(
        "SELECT COALESCE(SUM(jumlah), 0) FROM pesanan WHERE status = 'selesai' AND sudah_dicatat_kas = 0"
    )->fetchColumn();
} else {
    $stmt = $pdo->prepare('SELECT * FROM kas WHERE DATE_FORMAT(tanggal, "%Y-%m") = ? ORDER BY tanggal DESC, id DESC');
    $stmt->execute([$bulanFilter]);
    $transaksi = $stmt->fetchAll();

    $stmtUnit = $pdo->prepare(
        "SELECT COALESCE(SUM(jumlah), 0) FROM pesanan
         WHERE status = 'selesai' AND sudah_dicatat_kas = 0 AND DATE_FORMAT(dibuat_pada, '%Y-%m') = ?"
    );
    $stmtUnit->execute([$bulanFilter]);
    $unitPesananBelumKas = (int) $stmtUnit->fetchColumn();
}

$ringkasan = hitung_ringkasan_kas($transaksi);
$totalUnitTerjual = $ringkasan['unit_kas'] + $unitPesananBelumKas;
$jumlahMasuk = count(array_filter($transaksi, fn($t) => $t['jenis'] === 'masuk'));
$jumlahKeluar = count($transaksi) - $jumlahMasuk;
$marginPersen = $ringkasan['pemasukan'] > 0
    ? (int) round(($ringkasan['saldo'] / $ringkasan['pemasukan']) * 100)
    : 0;

$grafikRows = $pdo->query(
    "SELECT DATE_FORMAT(tanggal, '%Y-%m') AS ym,
            SUM(CASE WHEN jenis = 'masuk' THEN nominal ELSE 0 END) AS total_masuk,
            SUM(CASE WHEN jenis = 'keluar' THEN nominal ELSE 0 END) AS total_keluar
     FROM kas
     WHERE tanggal >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
     GROUP BY ym
     ORDER BY ym ASC"
)->fetchAll();

$grafikMap = [];
foreach ($grafikRows as $g) {
    $grafikMap[$g['ym']] = ['masuk' => (int) $g['total_masuk'], 'keluar' => (int) $g['total_keluar']];
}

$chartLabels = [];
$chartMasuk = [];
$chartKeluar = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime("first day of -{$i} months"));
    $chartLabels[] = nama_bulan_id($ym);
    $chartMasuk[] = $grafikMap[$ym]['masuk'] ?? 0;
    $chartKeluar[] = $grafikMap[$ym]['keluar'] ?? 0;
}

$bulanTersedia = $pdo->query("SELECT DISTINCT DATE_FORMAT(tanggal, '%Y-%m') AS ym FROM kas")->fetchAll(PDO::FETCH_COLUMN);
for ($i = 0; $i < 6; $i++) {
    $bulanTersedia[] = date('Y-m', strtotime("first day of -{$i} months"));
}
if ($bulanFilter !== 'semua') {
    $bulanTersedia[] = $bulanFilter;
}
$daftarBulan = array_values(array_unique(array_filter($bulanTersedia)));
rsort($daftarBulan);

$flash = ambil_flash();
$csrf = csrf_token();
$halamanAktif = 'kas';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pembukuan Kas — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="../assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css', '../')) ?>">
</head>
<body class="admin-body">

  <?php require __DIR__ . '/_nav.php'; ?>

  <main class="max-w-6xl mx-auto px-4 sm:px-6 py-7 space-y-6">

    <!-- Header & Aksi Utama (2 grup terpisah jelas: Filter Periode | Aksi Utama) -->
    <div class="flex flex-wrap items-center justify-between gap-4">
      <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Pembukuan Kas</h1>

      <div class="w-full sm:w-auto flex flex-wrap items-center gap-2.5 sm:gap-3">
        <form method="GET" action="index.php" class="relative flex items-center flex-1 sm:flex-none">
          <svg class="w-4 h-4 text-slate-400 absolute left-3 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          <select name="bulan" aria-label="Pilih periode bulan" onchange="this.form.submit()"
                  class="ui-input-sm ui-input-search w-full sm:w-auto font-semibold text-slate-700 cursor-pointer">
            <option value="semua" <?= $bulanFilter === 'semua' ? 'selected' : '' ?>>Semua Bulan</option>
            <?php foreach ($daftarBulan as $ym): ?>
              <option value="<?= e($ym) ?>" <?= $bulanFilter === $ym ? 'selected' : '' ?>>
                <?= e(nama_bulan_id($ym)) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </form>

        <span class="hidden sm:block w-px h-6 bg-slate-200" aria-hidden="true"></span>

        <button type="button" onclick="bukaModalKas()" class="btn btn-brand btn-sm">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
          <span>Catat Transaksi</span>
        </button>
      </div>
    </div>

    <!-- 4 Kartu KPI Interaktif -->
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
      <button type="button" onclick="filterJenis('masuk')"
              class="ui-card ui-card-hover p-3.5 sm:p-5 text-left cursor-pointer min-w-0 flex flex-col">
        <div class="flex items-center justify-between gap-2 w-full">
          <span class="text-xs font-semibold text-slate-500">Pemasukan</span>
          <span class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
          </span>
        </div>
        <p class="tabular text-base sm:text-2xl font-extrabold text-slate-900 mt-2.5 sm:mt-3 break-words"><?= rupiah($ringkasan['pemasukan']) ?></p>
        <p class="text-[11px] sm:text-xs font-medium text-emerald-600 mt-1"><?= $jumlahMasuk ?> transaksi masuk</p>
        <div class="mt-auto pt-2.5 border-t border-slate-100 flex flex-wrap gap-x-2.5 gap-y-0.5 text-[11px] tabular text-slate-500 w-full">
          <span><strong class="text-sky-700">Web:</strong> <?= rupiah($ringkasan['pemasukan_web']) ?></span>
          <span><strong class="text-slate-700">Offline:</strong> <?= rupiah($ringkasan['pemasukan_offline']) ?></span>
        </div>
      </button>

      <button type="button" onclick="filterJenis('keluar')"
              class="ui-card ui-card-hover p-3.5 sm:p-5 text-left cursor-pointer min-w-0 flex flex-col">
        <div class="flex items-center justify-between gap-2 w-full">
          <span class="text-xs font-semibold text-slate-500">Pengeluaran</span>
          <span class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center shrink-0">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M12 5v14M19 12l-7 7-7-7"/></svg>
          </span>
        </div>
        <p class="tabular text-base sm:text-2xl font-extrabold text-slate-900 mt-2.5 sm:mt-3 break-words"><?= rupiah($ringkasan['pengeluaran']) ?></p>
        <p class="text-[11px] sm:text-xs font-medium text-rose-600 mt-1"><?= $jumlahKeluar ?> transaksi keluar</p>
      </button>

      <div class="ui-card p-3.5 sm:p-5 min-w-0 flex flex-col">
        <div class="flex items-center justify-between gap-2 w-full">
          <span class="text-xs font-semibold text-slate-500">Saldo Bersih</span>
          <span class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center shrink-0">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M16 12h.01M3 10h18"/></svg>
          </span>
        </div>
        <p class="tabular text-base sm:text-2xl font-extrabold mt-2.5 sm:mt-3 break-words <?= $ringkasan['saldo'] >= 0 ? 'text-slate-900' : 'text-rose-600' ?>">
          <?= rupiah($ringkasan['saldo']) ?>
        </p>
        <p class="text-[11px] sm:text-xs font-medium mt-1 <?= $marginPersen >= 0 ? 'text-slate-500' : 'text-rose-600' ?>">
          <?= $ringkasan['pemasukan'] > 0 ? 'Margin ' . $marginPersen . '% dari omzet' : 'Belum ada pemasukan' ?>
        </p>
      </div>

      <a href="pesanan.php" class="ui-card ui-card-hover p-3.5 sm:p-5 min-w-0 flex flex-col">
        <div class="flex items-center justify-between gap-2 w-full">
          <span class="text-xs font-semibold text-slate-500">Unit Terjual</span>
          <span class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-orange-50 text-[#C2410C] flex items-center justify-center shrink-0">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 7h12l1 12H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>
          </span>
        </div>
        <p class="tabular text-base sm:text-2xl font-extrabold text-slate-900 mt-2.5 sm:mt-3"><?= number_format($totalUnitTerjual, 0, ',', '.') ?> <span class="text-xs sm:text-sm font-semibold text-slate-400">unit</span></p>
        <p class="text-[11px] sm:text-xs font-medium text-[#C2410C] mt-1">Lihat pesanan &rarr;</p>
      </a>
    </section>

    <!-- Grafik Interaktif (Toggle Batang / Garis) -->
    <section class="ui-card p-5 sm:p-6">
      <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
          <h2 class="text-base font-bold text-slate-900">Arus Kas 6 Bulan Terakhir</h2>
          <p class="text-xs text-slate-500 mt-0.5">Klik legenda untuk menyembunyikan atau menampilkan kategori</p>
        </div>

        <div class="seg-control" role="tablist" aria-label="Jenis grafik">
          <button type="button" id="btnChartBar" onclick="ubahTipeGrafik('bar')" class="seg-btn active">Batang</button>
          <button type="button" id="btnChartLine" onclick="ubahTipeGrafik('line')" class="seg-btn">Garis</button>
        </div>
      </div>

      <div class="relative h-64 sm:h-72">
        <canvas id="grafikKas"></canvas>
      </div>
    </section>

    <!-- Tabel Riwayat Kas (Live Search + Filter Pill + Export) -->
    <section class="ui-card overflow-hidden">
      <div class="p-4 sm:p-5 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
        <div class="w-full sm:w-auto flex flex-wrap items-center gap-2.5 sm:gap-3">
          <div class="seg-control">
            <button type="button" data-filter="semua" onclick="filterJenis('semua')" class="filter-jenis seg-btn active">Semua</button>
            <button type="button" data-filter="masuk" onclick="filterJenis('masuk')" class="filter-jenis seg-btn">Masuk</button>
            <button type="button" data-filter="keluar" onclick="filterJenis('keluar')" class="filter-jenis seg-btn">Keluar</button>
          </div>

          <select id="filterSumber" aria-label="Filter sumber transaksi" onchange="terapkanFilterTabel()"
                  class="ui-input-sm font-semibold text-slate-700 cursor-pointer">
            <option value="semua">Semua Sumber</option>
            <option value="web">Dari Web</option>
            <option value="offline">Offline / Manual</option>
          </select>

          <div class="relative flex-1 sm:flex-none min-w-[180px]">
            <input type="search" id="cariKas" oninput="terapkanFilterTabel()"
                   placeholder="Cari keterangan..." class="ui-input-sm ui-input-search w-full sm:w-auto">
            <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <a href="export.php?bulan=<?= e($bulanFilter) ?>&amp;format=csv" class="btn btn-outline btn-sm">Excel</a>
          <a href="export.php?bulan=<?= e($bulanFilter) ?>&amp;format=pdf" target="_blank" class="btn btn-outline btn-sm">PDF</a>
          <form method="POST" action="backup.php" class="inline">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <button type="submit" class="btn btn-outline btn-sm">Backup SQL</button>
          </form>
        </div>
      </div>

      <!-- Tampilan Kartu Rapi Khusus Mobile (< md) -->
      <div class="md:hidden divide-y divide-slate-100">
        <?php if (empty($transaksi)): ?>
          <div class="px-4 py-10 text-center text-sm text-slate-500">
            Belum ada transaksi pada periode ini. Klik <strong>+ Catat Transaksi</strong> untuk mulai.
          </div>
        <?php else: ?>
          <?php foreach ($transaksi as $t): ?>
            <?php
              $sumberKode = sumber_kas_kode($t);
              $kasJson = json_encode([
                  'id'          => (int) $t['id'],
                  'tanggal'     => $t['tanggal'],
                  'jenis'       => $t['jenis'],
                  'nominal'     => (int) $t['nominal'],
                  'keterangan'  => $t['keterangan'],
                  'jumlah_unit' => (int) $t['jumlah_unit'],
              ], JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>
            <div class="row-kas p-4 space-y-2.5"
                 data-jenis="<?= e($t['jenis']) ?>"
                 data-sumber="<?= e($sumberKode) ?>"
                 data-cari="<?= e(mb_strtolower($t['keterangan'] . ' ' . $t['tanggal'] . ' ' . sumber_kas_label($t))) ?>">
              <div class="flex items-start justify-between gap-2">
                <div class="flex flex-wrap items-center gap-1.5">
                  <?php if ($t['jenis'] === 'masuk'): ?>
                    <span class="badge bg-emerald-50 text-emerald-700"><span class="badge-dot"></span>Masuk</span>
                  <?php else: ?>
                    <span class="badge bg-rose-50 text-rose-700"><span class="badge-dot"></span>Keluar</span>
                  <?php endif; ?>

                  <?php if ($sumberKode === 'web'): ?>
                    <span class="badge bg-sky-50 text-sky-700">Web</span>
                  <?php elseif ($t['jenis'] === 'masuk'): ?>
                    <span class="badge bg-stone-100 text-stone-700">Offline</span>
                  <?php else: ?>
                    <span class="badge bg-slate-100 text-slate-500">Manual</span>
                  <?php endif; ?>
                </div>

                <p class="font-extrabold text-sm whitespace-nowrap tabular <?= $t['jenis'] === 'masuk' ? 'text-emerald-600' : 'text-rose-600' ?>">
                  <?= ($t['jenis'] === 'masuk' ? '+' : '-') . ' ' . rupiah($t['nominal']) ?>
                </p>
              </div>

              <p class="text-sm font-semibold text-slate-800 leading-snug"><?= e($t['keterangan']) ?></p>

              <div class="flex items-center justify-between gap-2 pt-1 text-xs text-slate-500">
                <span class="tabular">
                  <?= date('d M Y', strtotime($t['tanggal'])) ?>
                  <?php if ((int) $t['jumlah_unit'] > 0): ?>
                    &middot; <?= (int) $t['jumlah_unit'] ?> unit
                  <?php endif; ?>
                </span>
                <div class="inline-flex items-center gap-1">
                  <button type="button" onclick='bukaModalKas(<?= $kasJson ?>)'
                          class="px-2.5 py-1 rounded-lg text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 cursor-pointer">
                    Edit
                  </button>
                  <form method="POST" action="index.php" class="inline form-hapus">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="aksi" value="hapus_kas">
                    <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                    <input type="hidden" name="bulan_filter" value="<?= e($bulanFilter) ?>">
                    <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 cursor-pointer">
                      Hapus
                    </button>
                  </form>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>

      <!-- Tampilan Tabel Lengkap Desktop (md+) -->
      <div class="hidden md:block overflow-x-auto">
        <table class="w-full min-w-[640px] text-sm text-left">
          <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
            <tr>
              <th class="px-5 py-3.5 font-semibold">Tanggal</th>
              <th class="px-5 py-3.5 font-semibold">Jenis</th>
              <th class="px-5 py-3.5 font-semibold">Sumber</th>
              <th class="px-5 py-3.5 font-semibold">Keterangan</th>
              <th class="px-5 py-3.5 font-semibold text-right">Unit</th>
              <th class="px-5 py-3.5 font-semibold text-right">Nominal</th>
              <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody id="tbodyKas" class="divide-y divide-slate-100">
            <?php if (empty($transaksi)): ?>
              <tr>
                <td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">
                  Belum ada transaksi pada periode ini. Klik <strong>+ Catat Transaksi</strong> untuk mulai.
                </td>
              </tr>
            <?php else: ?>
              <?php foreach ($transaksi as $t): ?>
                <?php $sumberKode = sumber_kas_kode($t); ?>
                <tr class="row-kas hover:bg-slate-50/80 transition"
                    data-jenis="<?= e($t['jenis']) ?>"
                    data-sumber="<?= e($sumberKode) ?>"
                    data-cari="<?= e(mb_strtolower($t['keterangan'] . ' ' . $t['tanggal'] . ' ' . sumber_kas_label($t))) ?>">
                  <td class="px-5 py-3.5 whitespace-nowrap text-slate-500 text-xs font-medium tabular">
                    <?= date('d M Y', strtotime($t['tanggal'])) ?>
                  </td>
                  <td class="px-5 py-3.5 whitespace-nowrap">
                    <?php if ($t['jenis'] === 'masuk'): ?>
                      <span class="badge bg-emerald-50 text-emerald-700"><span class="badge-dot"></span>Masuk</span>
                    <?php else: ?>
                      <span class="badge bg-rose-50 text-rose-700"><span class="badge-dot"></span>Keluar</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-5 py-3.5 whitespace-nowrap">
                    <?php if ($sumberKode === 'web'): ?>
                      <span class="badge bg-sky-50 text-sky-700">Pesanan Web</span>
                    <?php elseif ($t['jenis'] === 'masuk'): ?>
                      <span class="badge bg-stone-100 text-stone-700">Offline / Manual</span>
                    <?php else: ?>
                      <span class="badge bg-slate-100 text-slate-500">Manual</span>
                    <?php endif; ?>
                  </td>
                  <td class="px-5 py-3.5 font-medium text-slate-800"><?= e($t['keterangan']) ?></td>
                  <td class="px-5 py-3.5 text-right text-slate-500 text-xs tabular"><?= (int) $t['jumlah_unit'] > 0 ? (int) $t['jumlah_unit'] : '—' ?></td>
                  <td class="px-5 py-3.5 text-right font-bold whitespace-nowrap tabular <?= $t['jenis'] === 'masuk' ? 'text-emerald-600' : 'text-rose-600' ?>">
                    <?= ($t['jenis'] === 'masuk' ? '+' : '-') . ' ' . rupiah($t['nominal']) ?>
                  </td>
                  <td class="px-5 py-3.5 text-right whitespace-nowrap">
                    <div class="inline-flex items-center gap-1.5">
                      <button type="button"
                              onclick='bukaModalKas(<?= json_encode([
                                  "id"          => (int) $t["id"],
                                  "tanggal"     => $t["tanggal"],
                                  "jenis"       => $t["jenis"],
                                  "nominal"     => (int) $t["nominal"],
                                  "keterangan"  => $t["keterangan"],
                                  "jumlah_unit" => (int) $t["jumlah_unit"],
                              ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                              class="px-2.5 py-1 rounded-lg text-xs font-semibold text-slate-600 hover:bg-slate-100 hover:text-slate-900 cursor-pointer">
                        Edit
                      </button>
                      <form method="POST" action="index.php" class="inline form-hapus">
                        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                        <input type="hidden" name="aksi" value="hapus_kas">
                        <input type="hidden" name="id" value="<?= (int) $t['id'] ?>">
                        <input type="hidden" name="bulan_filter" value="<?= e($bulanFilter) ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">
                          Hapus
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>
  </main>

  <!-- Modal Tambah / Edit Transaksi Kas -->
  <div id="modalKas" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="judulModalKas">
    <div class="modal-panel p-4 sm:p-6">
      <div class="flex items-center justify-between gap-3 mb-5">
        <h2 id="judulModalKas" class="text-lg font-bold text-slate-900">Catat Transaksi Kas</h2>
        <button type="button" onclick="tutupModalKas()" aria-label="Tutup"
                class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer">
          <svg class="w-4 h-4 block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </div>

      <form method="POST" action="index.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_kas">
        <input type="hidden" name="id" id="kas_id" value="0">

        <div class="field-stack">
          <div class="field-group">
            <span class="field-label">Jenis Transaksi</span>
            <div class="grid grid-cols-2 gap-2.5">
              <label class="flex items-center justify-center gap-2 py-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer has-[:checked]:border-emerald-500 has-[:checked]:bg-emerald-50 font-semibold text-sm">
                <input type="radio" name="jenis" id="jenis_masuk" value="masuk" checked onchange="aturKolomUnit()">
                <span class="text-emerald-700">Uang Masuk</span>
              </label>
              <label class="flex items-center justify-center gap-2 py-2.5 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer has-[:checked]:border-rose-500 has-[:checked]:bg-rose-50 font-semibold text-sm">
                <input type="radio" name="jenis" id="jenis_keluar" value="keluar" onchange="aturKolomUnit()">
                <span class="text-rose-700">Uang Keluar</span>
              </label>
            </div>
          </div>

          <div class="field-group">
            <label for="nominal" class="field-label">Nominal (Rp)</label>
            <input type="text" id="nominal" name="nominal" inputmode="numeric" required
                   placeholder="150.000" oninput="maskRibuan(this)" class="ui-input tabular font-semibold">
            <div class="flex flex-wrap gap-1.5 pt-1">
              <button type="button" onclick="tambahNominal(50000)" class="chip-preset">+50rb</button>
              <button type="button" onclick="tambahNominal(100000)" class="chip-preset">+100rb</button>
              <button type="button" onclick="tambahNominal(250000)" class="chip-preset">+250rb</button>
              <button type="button" onclick="tambahNominal(500000)" class="chip-preset">+500rb</button>
            </div>
          </div>

          <div class="field-group">
            <label for="keterangan" class="field-label">Keterangan</label>
            <input type="text" id="keterangan" name="keterangan" required
                   placeholder="Contoh: Jual 3 vas bunga / Beli tanah liat" class="ui-input">
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div class="field-group">
              <label for="tanggal" class="field-label">Tanggal</label>
              <input type="date" id="tanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required class="ui-input">
            </div>
            <div id="bungkusUnit" class="field-group">
              <label for="jumlah_unit" class="field-label">Unit Terjual <span class="font-normal text-slate-400">(opsional)</span></label>
              <input type="number" id="jumlah_unit" name="jumlah_unit" min="0" value="0" class="ui-input tabular">
            </div>
          </div>
        </div>

        <div class="form-actions flex items-center justify-end gap-2.5">
          <button type="button" onclick="tutupModalKas()" class="btn btn-neutral">Batal</button>
          <button type="submit" id="btnSubmitKas" class="btn btn-brand">Simpan Catatan Kas</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    let jenisAktif = 'semua';
    let grafikInstance = null;

    function maskRibuan(input) {
      const digits = input.value.replace(/\D/g, '');
      input.value = digits ? Number(digits).toLocaleString('id-ID') : '';
    }

    function tambahNominal(tambahan) {
      const input = document.getElementById('nominal');
      const sekarang = Number(input.value.replace(/\D/g, '') || 0);
      input.value = (sekarang + tambahan).toLocaleString('id-ID');
      input.focus();
    }

    function aturKolomUnit() {
      const masuk = document.getElementById('jenis_masuk').checked;
      document.getElementById('bungkusUnit').classList.toggle('hidden', !masuk);
    }

    function bukaModalKas(data = null) {
      const isEdit = Boolean(data);
      document.getElementById('judulModalKas').textContent = isEdit ? 'Edit Transaksi Kas' : 'Catat Transaksi Kas';
      document.getElementById('btnSubmitKas').textContent = isEdit ? 'Perbarui Catatan Kas' : 'Simpan Catatan Kas';
      document.getElementById('kas_id').value = isEdit ? String(data.id) : '0';
      document.getElementById('jenis_masuk').checked = !isEdit || data.jenis === 'masuk';
      document.getElementById('jenis_keluar').checked = isEdit && data.jenis === 'keluar';
      document.getElementById('nominal').value = isEdit ? Number(data.nominal).toLocaleString('id-ID') : '';
      document.getElementById('keterangan').value = isEdit ? data.keterangan : '';
      document.getElementById('tanggal').value = isEdit ? data.tanggal : <?= json_encode(date('Y-m-d')) ?>;
      document.getElementById('jumlah_unit').value = isEdit ? String(data.jumlah_unit) : '0';
      aturKolomUnit();

      document.getElementById('modalKas').classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      setTimeout(() => document.getElementById('nominal').focus(), 50);
    }

    function tutupModalKas() {
      document.getElementById('modalKas').classList.add('hidden');
      document.body.style.overflow = '';
    }

    document.getElementById('modalKas').addEventListener('click', (e) => {
      if (e.target.id === 'modalKas') tutupModalKas();
    });

    function filterJenis(jenis) {
      jenisAktif = jenis;
      document.querySelectorAll('.filter-jenis').forEach((btn) => {
        btn.classList.toggle('active', btn.dataset.filter === jenis);
      });
      terapkanFilterTabel();
    }

    function terapkanFilterTabel() {
      const q = (document.getElementById('cariKas').value || '').trim().toLowerCase();
      const sumber = document.getElementById('filterSumber')?.value || 'semua';
      document.querySelectorAll('.row-kas').forEach((tr) => {
        const cocokJenis = jenisAktif === 'semua' || tr.dataset.jenis === jenisAktif;
        const cocokSumber = sumber === 'semua' || tr.dataset.sumber === sumber;
        const cocokCari = q === '' || tr.dataset.cari.includes(q);
        tr.classList.toggle('hidden', !(cocokJenis && cocokSumber && cocokCari));
      });
    }

    const labelsGrafik = <?= json_encode($chartLabels) ?>;
    const dataMasuk = <?= json_encode($chartMasuk) ?>;
    const dataKeluar = <?= json_encode($chartKeluar) ?>;

    function buatGrafik(tipe) {
      if (typeof Chart === 'undefined') return;
      if (grafikInstance) grafikInstance.destroy();
      const isLine = tipe === 'line';
      grafikInstance = new Chart(document.getElementById('grafikKas'), {
        type: tipe,
        data: {
          labels: labelsGrafik,
          datasets: [
            {
              label: 'Pemasukan',
              data: dataMasuk,
              backgroundColor: isLine ? 'rgba(5, 150, 105, 0.14)' : '#059669',
              borderColor: '#059669',
              borderWidth: isLine ? 2.5 : 0,
              borderRadius: isLine ? 0 : 8,
              fill: isLine,
              tension: 0.35,
              maxBarThickness: 36
            },
            {
              label: 'Pengeluaran',
              data: dataKeluar,
              backgroundColor: isLine ? 'rgba(225, 29, 72, 0.12)' : '#E11D48',
              borderColor: '#E11D48',
              borderWidth: isLine ? 2.5 : 0,
              borderRadius: isLine ? 0 : 8,
              fill: isLine,
              tension: 0.35,
              maxBarThickness: 36
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          layout: { padding: { left: 16, right: 8, top: 6, bottom: 0 } },
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { position: 'top', align: 'end', labels: { usePointStyle: true, boxWidth: 8, padding: 16, font: { family: 'Plus Jakarta Sans', weight: '600', size: 12 } } },
            tooltip: {
              backgroundColor: '#0F172A',
              padding: 12,
              cornerRadius: 10,
              callbacks: {
                label: (ctx) => ctx.dataset.label + ': Rp ' + Number(ctx.parsed.y).toLocaleString('id-ID')
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { color: '#64748B', font: { family: 'Plus Jakarta Sans', size: 11 } } },
            y: {
              beginAtZero: true,
              border: { display: false },
              grid: { color: '#F1F5F9' },
              ticks: {
                padding: 8,
                color: '#64748B',
                font: { family: 'Plus Jakarta Sans', size: 11 },
                callback: (v) => {
                  const n = Number(v);
                  if (n >= 1000000) return 'Rp ' + (n / 1000000).toFixed(n % 1000000 === 0 ? 0 : 1).replace('.', ',') + ' jt';
                  if (n >= 1000) return 'Rp ' + Math.round(n / 1000) + ' rb';
                  return 'Rp ' + n;
                }
              }
            }
          }
        }
      });
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && !document.getElementById('modalKas').classList.contains('hidden')) tutupModalKas();
    });

    function ubahTipeGrafik(tipe) {
      document.getElementById('btnChartBar').classList.toggle('active', tipe === 'bar');
      document.getElementById('btnChartLine').classList.toggle('active', tipe === 'line');
      buatGrafik(tipe);
    }

    buatGrafik('bar');

    document.querySelectorAll('.form-hapus').forEach((form) => {
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (typeof Swal === 'undefined') { if (confirm('Hapus catatan kas ini?')) form.submit(); return; }
        Swal.fire({
          icon: 'warning',
          title: 'Hapus catatan kas?',
          text: 'Data yang dihapus tidak bisa dikembalikan.',
          showCancelButton: true,
          confirmButtonText: 'Hapus Catatan',
          cancelButtonText: 'Batal',
          confirmButtonColor: '#E11D48',
          cancelButtonColor: '#64748B'
        }).then((r) => { if (r.isConfirmed) form.submit(); });
      });
    });

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        toast: true,
        position: 'top-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true,
        icon: <?= json_encode($flash['tipe']) ?>,
        title: <?= json_encode($flash['judul']) ?>,
        text: <?= json_encode($flash['pesan']) ?>
      });
    }
    <?php endif; ?>
  </script>
</body>
</html>
