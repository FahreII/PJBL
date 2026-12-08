<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();

$bulan = (string) ($_GET['bulan'] ?? date('Y-m'));
if ($bulan !== 'semua' && !preg_match('/^\d{4}-\d{2}$/', $bulan)) {
    $bulan = date('Y-m');
}
$format = ($_GET['format'] ?? 'pdf') === 'csv' ? 'csv' : 'pdf';

if ($bulan === 'semua') {
    $rows = $pdo->query('SELECT * FROM kas ORDER BY tanggal ASC, id ASC')->fetchAll();
    $labelPeriode = 'Semua Waktu';
    $namaPeriode = 'semua';
} else {
    $stmt = $pdo->prepare('SELECT * FROM kas WHERE DATE_FORMAT(tanggal, "%Y-%m") = ? ORDER BY tanggal ASC, id ASC');
    $stmt->execute([$bulan]);
    $rows = $stmt->fetchAll();
    $labelPeriode = nama_bulan_id($bulan);
    $namaPeriode = $bulan;
}

$ringkasan = hitung_ringkasan_kas($rows);

if ($format === 'csv') {
    $filename = 'laporan-kas-gerabah-darno-' . $namaPeriode . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $out = fopen('php://output', 'w');
    // UTF-8 BOM agar Microsoft Excel langsung mengenali encoding karakter & pemisah
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['LAPORAN PEMBUKUAN KAS - ' . UMKM_NAMA], ';');
    fputcsv($out, ['Periode', $labelPeriode], ';');
    fputcsv($out, ['Dicetak Pada', date('d/m/Y H:i') . ' WIB'], ';');
    fputcsv($out, [], ';');
    fputcsv($out, ['No', 'Tanggal', 'Jenis', 'Sumber', 'Keterangan', 'Unit Terjual', 'Pemasukan (Rp)', 'Pengeluaran (Rp)'], ';');

    foreach ($rows as $i => $r) {
        $ket = (string) $r['keterangan'];
        if ($ket !== '' && in_array($ket[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $ket = "'" . $ket;
        }
        $sumberCsv = sumber_kas_label($r);
        if ($sumberCsv !== '' && in_array($sumberCsv[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $sumberCsv = "'" . $sumberCsv;
        }
        fputcsv($out, [
            $i + 1,
            date('d/m/Y', strtotime($r['tanggal'])),
            $r['jenis'] === 'masuk' ? 'Pemasukan' : 'Pengeluaran',
            $sumberCsv,
            $ket,
            (int) $r['jumlah_unit'],
            $r['jenis'] === 'masuk' ? (int) $r['nominal'] : 0,
            $r['jenis'] === 'keluar' ? (int) $r['nominal'] : 0,
        ], ';');
    }

    fputcsv($out, [], ';');
    fputcsv($out, ['', '', '', '', 'TOTAL', $ringkasan['unit_kas'], $ringkasan['pemasukan'], $ringkasan['pengeluaran']], ';');
    fputcsv($out, ['', '', '', '', 'Pemasukan dari Web', '', $ringkasan['pemasukan_web'], ''], ';');
    fputcsv($out, ['', '', '', '', 'Pemasukan Offline / Manual', '', $ringkasan['pemasukan_offline'], ''], ';');
    fputcsv($out, ['', '', '', '', 'SALDO BERSIH', '', $ringkasan['saldo'], ''], ';');
    fclose($out);
    exit;
}

// shortcut: cetak PDF memakai fitur Save-as-PDF bawaan browser agar tanpa library Composer/FPDF; upgrade ke Dompdf jika perlu unduh PDF otomatis di server.
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Laporan Kas <?= e($labelPeriode) ?> — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="../assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css', '../')) ?>">
</head>
<body class="bg-white text-stone-900 p-6 sm:p-10 max-w-4xl mx-auto">

  <div class="no-print mb-6 flex items-center justify-between gap-3 p-3 rounded-lg bg-amber-50 border border-amber-200">
    <p class="text-xs text-amber-900">Pilih <strong>Simpan sebagai PDF (Save as PDF)</strong> pada dialog cetak browser.</p>
    <div class="flex gap-2">
      <button type="button" onclick="window.print()"
              class="px-4 py-2 rounded-lg bg-stone-900 text-white text-xs font-semibold hover:bg-stone-800 cursor-pointer">
        Cetak / Simpan PDF
      </button>
      <a href="index.php?bulan=<?= e($bulan) ?>"
         class="px-3 py-2 rounded-lg border border-stone-300 bg-white text-xs font-medium text-stone-700">
        Kembali
      </a>
    </div>
  </div>

  <header class="border-b-2 border-stone-900 pb-4 mb-6">
    <div class="flex items-center gap-3.5">
      <img src="../assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-12 w-auto object-contain">
      <div>
        <h1 class="text-xl font-bold uppercase"><?= e(UMKM_NAMA) ?></h1>
        <p class="text-xs text-stone-600"><?= e(UMKM_ALAMAT) ?></p>
      </div>
    </div>
    <div class="mt-3 flex flex-wrap justify-between text-sm">
      <p><strong>Laporan Pembukuan Kas — Periode: <?= e($labelPeriode) ?></strong></p>
      <p class="text-stone-600">Dicetak: <?= date('d M Y, H:i') ?> WIB</p>
    </div>
  </header>

  <section class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6 text-sm">
    <div class="border border-stone-300 rounded-lg p-3">
      <p class="text-xs text-stone-500">Total Pemasukan</p>
      <p class="font-bold text-emerald-700"><?= rupiah($ringkasan['pemasukan']) ?></p>
      <p class="text-[11px] text-stone-500 mt-1">Web <?= rupiah($ringkasan['pemasukan_web']) ?> &middot; Offline <?= rupiah($ringkasan['pemasukan_offline']) ?></p>
    </div>
    <div class="border border-stone-300 rounded-lg p-3">
      <p class="text-xs text-stone-500">Total Pengeluaran</p>
      <p class="font-bold text-red-700"><?= rupiah($ringkasan['pengeluaran']) ?></p>
    </div>
    <div class="border border-stone-300 rounded-lg p-3">
      <p class="text-xs text-stone-500">Saldo Bersih</p>
      <p class="font-bold"><?= rupiah($ringkasan['saldo']) ?></p>
    </div>
    <div class="border border-stone-300 rounded-lg p-3">
      <p class="text-xs text-stone-500">Unit Terjual</p>
      <p class="font-bold"><?= (int) $ringkasan['unit_kas'] ?> unit</p>
    </div>
  </section>

  <table class="w-full text-xs border-collapse border border-stone-300">
    <thead class="bg-stone-100">
      <tr>
        <th class="border border-stone-300 px-2.5 py-2 text-center">No</th>
        <th class="border border-stone-300 px-2.5 py-2 text-left">Tanggal</th>
        <th class="border border-stone-300 px-2.5 py-2 text-left">Sumber</th>
        <th class="border border-stone-300 px-2.5 py-2 text-left">Keterangan</th>
        <th class="border border-stone-300 px-2.5 py-2 text-right">Unit</th>
        <th class="border border-stone-300 px-2.5 py-2 text-right">Pemasukan</th>
        <th class="border border-stone-300 px-2.5 py-2 text-right">Pengeluaran</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr>
          <td colspan="7" class="border border-stone-300 px-3 py-6 text-center text-stone-500">
            Tidak ada transaksi pada periode ini.
          </td>
        </tr>
      <?php else: ?>
        <?php foreach ($rows as $i => $r): ?>
          <tr>
            <td class="border border-stone-300 px-2.5 py-1.5 text-center"><?= $i + 1 ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5 whitespace-nowrap"><?= date('d/m/Y', strtotime($r['tanggal'])) ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5 whitespace-nowrap"><?= e(sumber_kas_label($r)) ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5"><?= e($r['keterangan']) ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5 text-right"><?= (int) $r['jumlah_unit'] > 0 ? (int) $r['jumlah_unit'] : '-' ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5 text-right"><?= $r['jenis'] === 'masuk' ? rupiah($r['nominal']) : '-' ?></td>
            <td class="border border-stone-300 px-2.5 py-1.5 text-right"><?= $r['jenis'] === 'keluar' ? rupiah($r['nominal']) : '-' ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
    </tbody>
    <tfoot class="font-bold bg-stone-50">
      <tr>
        <td colspan="4" class="border border-stone-300 px-2.5 py-2 text-right">TOTAL</td>
        <td class="border border-stone-300 px-2.5 py-2 text-right"><?= (int) $ringkasan['unit_kas'] ?></td>
        <td class="border border-stone-300 px-2.5 py-2 text-right"><?= rupiah($ringkasan['pemasukan']) ?></td>
        <td class="border border-stone-300 px-2.5 py-2 text-right"><?= rupiah($ringkasan['pengeluaran']) ?></td>
      </tr>
    </tfoot>
  </table>

</body>
</html>
