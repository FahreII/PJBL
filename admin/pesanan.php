<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();
pastikan_kolom_ulasan($pdo);
$tarifOngkir = ambil_tarif_ongkir($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'ubah_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        $estimasi = trim((string) ($_POST['estimasi_sampai'] ?? ''));
        if (mb_strlen($estimasi) > 120) {
            $estimasi = mb_substr($estimasi, 0, 120);
        }

        if ($id > 0 && array_key_exists($status, STATUS_PESANAN)) {
            $stmtOrder = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? LIMIT 1');
            $stmtOrder->execute([$id]);
            $order = $stmtOrder->fetch();

            if ($order) {
                $trackingToken = !empty($order['tracking_token']) ? (string) $order['tracking_token'] : bin2hex(random_bytes(16));
                $reviewToken = !empty($order['review_token']) ? (string) $order['review_token'] : bin2hex(random_bytes(16));
                $statusLama = (string) $order['status'];
                $pid = !empty($order['produk_id']) ? (int) $order['produk_id'] : 0;
                $vid = !empty($order['varian_id']) ? (int) $order['varian_id'] : 0;
                $qty = (int) $order['jumlah'];
                $isTersedia = ($order['tipe_pesanan'] ?? '') === 'tersedia' && $pid > 0 && $qty > 0;

                $sudahCatatKasBaru = (int) $order['sudah_dicatat_kas'];
                $kasAutoInfo = '';

                $pdo->beginTransaction();
                try {
                    // Kembalikan stok jika pesanan tersedia dibatalkan; kurangi lagi jika batal diaktifkan ulang
                    if ($isTersedia && $statusLama !== 'dibatalkan' && $status === 'dibatalkan') {
                        if ($vid > 0) {
                            $updVar = $pdo->prepare('UPDATE produk_varian SET stok = stok + ? WHERE id = ? AND produk_id = ?');
                            $updVar->execute([$qty, $vid, $pid]);
                            if ($updVar->rowCount() > 0) {
                                $pdo->prepare('UPDATE produk SET stok = (SELECT COALESCE(SUM(stok), 0) FROM produk_varian WHERE produk_id = ?) WHERE id = ?')
                                    ->execute([$pid, $pid]);
                            }
                        } else {
                            $pdo->prepare("UPDATE produk SET stok = stok + ? WHERE id = ? AND kategori = 'tersedia'")->execute([$qty, $pid]);
                        }
                    } elseif ($isTersedia && $statusLama === 'dibatalkan' && $status !== 'dibatalkan') {
                        if ($vid > 0) {
                            $updVar = $pdo->prepare('UPDATE produk_varian SET stok = stok - ? WHERE id = ? AND produk_id = ? AND stok >= ?');
                            $updVar->execute([$qty, $vid, $pid, $qty]);
                            if ($updVar->rowCount() === 0) {
                                $pdo->rollBack();
                                set_flash('error', 'Stok tidak mencukupi', 'Stok ukuran produk saat ini kurang untuk mengaktifkan kembali pesanan ini.');
                                header('Location: pesanan.php');
                                exit;
                            }
                            $pdo->prepare('UPDATE produk SET stok = (SELECT COALESCE(SUM(stok), 0) FROM produk_varian WHERE produk_id = ?) WHERE id = ?')
                                ->execute([$pid, $pid]);
                        } else {
                            $upd = $pdo->prepare("UPDATE produk SET stok = stok - ? WHERE id = ? AND kategori = 'tersedia' AND stok >= ?");
                            $upd->execute([$qty, $pid, $qty]);
                            if ($upd->rowCount() === 0) {
                                $pdo->rollBack();
                                set_flash('error', 'Stok tidak mencukupi', 'Stok produk saat ini kurang untuk mengaktifkan kembali pesanan ini.');
                                header('Location: pesanan.php');
                                exit;
                            }
                        }
                    }

                    // Otomatis catat ke pembukuan kas saat status berubah ke Selesai (harga barang saja; anti-dobel)
                    if ($status === 'selesai' && $sudahCatatKasBaru === 0) {
                        $cekKas = $pdo->prepare('SELECT COUNT(*) FROM kas WHERE pesanan_id = ?');
                        $cekKas->execute([$id]);
                        if ((int) $cekKas->fetchColumn() > 0) {
                            $sudahCatatKasBaru = 1;
                        } elseif ((int) $order['total_estimasi'] > 0) {
                            $nominalAuto = (int) $order['total_estimasi'];
                            $ketAuto = sprintf('Pesanan %s — %s (%dx %s)', $order['kode_pesanan'], $order['nama_pelanggan'], $qty, $order['nama_produk']);
                            $pdo->prepare("INSERT INTO kas (tanggal, jenis, nominal, keterangan, jumlah_unit, pesanan_id) VALUES (CURDATE(), 'masuk', ?, ?, ?, ?)")
                                ->execute([$nominalAuto, $ketAuto, $qty, $id]);
                            $sudahCatatKasBaru = 1;
                            $kasAutoInfo = 'Pemasukan ' . rupiah($nominalAuto) . ' otomatis tercatat di Kas (harga barang; edit di menu Kas jika nominal deal berbeda).';
                        } else {
                            $kasAutoInfo = 'Pesanan custom belum memiliki nominal harga — klik tombol Catat Pemasukan untuk mengisi nominal deal WA.';
                        }
                    }

                    $pdo->prepare('UPDATE pesanan SET status = ?, estimasi_sampai = ?, tracking_token = ?, review_token = ?, sudah_dicatat_kas = ? WHERE id = ?')
                        ->execute([$status, $estimasi !== '' ? $estimasi : null, $trackingToken, $reviewToken, $sudahCatatKasBaru, $id]);
                    $pdo->commit();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    set_flash('error', 'Gagal memperbarui status', 'Terjadi kesalahan saat memperbarui status & kas.');
                    header('Location: pesanan.php');
                    exit;
                }

                $order['status'] = $status;
                $order['estimasi_sampai'] = $estimasi;
                $urlPantau = buat_url_pantau($trackingToken);
                $_SESSION['status_updated_wa'] = [
                    'kode'       => $order['kode_pesanan'],
                    'status'     => STATUS_PESANAN[$status],
                    'estimasi'   => $estimasi,
                    'kas_info'   => $kasAutoInfo,
                    'wa_link'    => buat_link_wa_status($order, $urlPantau),
                    'pantau_url' => $urlPantau,
                ];
            }
        }
        header('Location: pesanan.php');
        exit;
    }

    if ($aksi === 'catat_ke_kas') {
        $id = (int) ($_POST['id'] ?? 0);
        $nominalRaw = preg_replace('/[^0-9]/', '', (string) ($_POST['nominal'] ?? '')) ?? '';
        $nominal = $nominalRaw === '' ? 0 : (int) $nominalRaw;

        if ($id > 0 && $nominal > 0) {
            $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $order = $stmt->fetch();

            if ($order && (int) $order['sudah_dicatat_kas'] === 0) {
                $pdo->beginTransaction();
                try {
                    $ket = sprintf('Pesanan %s — %s (%dx %s)', $order['kode_pesanan'], $order['nama_pelanggan'], (int) $order['jumlah'], $order['nama_produk']);
                    $pdo->prepare("INSERT INTO kas (tanggal, jenis, nominal, keterangan, jumlah_unit, pesanan_id) VALUES (CURDATE(), 'masuk', ?, ?, ?, ?)")
                        ->execute([$nominal, $ket, (int) $order['jumlah'], $id]);
                    $pdo->prepare("UPDATE pesanan SET sudah_dicatat_kas = 1, status = IF(status = 'baru', 'diproses', status) WHERE id = ?")
                        ->execute([$id]);
                    $pdo->commit();
                    set_flash('success', 'Masuk ke Kas', rupiah($nominal) . ' berhasil dicatat.');
                } catch (Throwable $e) {
                    $pdo->rollBack();
                    set_flash('error', 'Gagal', 'Tidak bisa mencatat ke kas.');
                }
            }
        }
        header('Location: pesanan.php');
        exit;
    }
}

$filterStatus = (string) ($_GET['status'] ?? '');
$sqlBase = 'SELECT p.*, (SELECT COUNT(*) FROM ulasan u WHERE u.pesanan_id = p.id) AS sudah_diulas FROM pesanan p';
if ($filterStatus !== '' && array_key_exists($filterStatus, STATUS_PESANAN)) {
    $stmt = $pdo->prepare($sqlBase . ' WHERE p.status = ? ORDER BY p.dibuat_pada DESC');
    $stmt->execute([$filterStatus]);
    $pesananList = $stmt->fetchAll();
} else {
    $filterStatus = '';
    $pesananList = $pdo->query($sqlBase . ' ORDER BY p.dibuat_pada DESC')->fetchAll();
}

$badgeStatus = [
    'baru'       => 'bg-amber-50 text-amber-700',
    'diproses'   => 'bg-sky-50 text-sky-700',
    'dikirim'    => 'bg-orange-50 text-[#C2410C]',
    'selesai'    => 'bg-emerald-50 text-emerald-700',
    'dibatalkan' => 'bg-slate-100 text-slate-600',
];

$flash = ambil_flash();
$statusUpdatedWa = null;
if (!empty($_SESSION['status_updated_wa'])) {
    $statusUpdatedWa = $_SESSION['status_updated_wa'];
    unset($_SESSION['status_updated_wa']);
}
$csrf = csrf_token();
$halamanAktif = 'pesanan';

// Lengkapi token pantau & token ulasan terpisah untuk pesanan lama yang belum memilikinya
foreach ($pesananList as &$itemOrder) {
    $perluUpdate = false;
    if (empty($itemOrder['tracking_token'])) {
        $itemOrder['tracking_token'] = bin2hex(random_bytes(16));
        $perluUpdate = true;
    }
    if (empty($itemOrder['review_token'])) {
        $itemOrder['review_token'] = bin2hex(random_bytes(16));
        $perluUpdate = true;
    }
    if ($perluUpdate) {
        $pdo->prepare('UPDATE pesanan SET tracking_token = ?, review_token = ? WHERE id = ?')
            ->execute([$itemOrder['tracking_token'], $itemOrder['review_token'], (int) $itemOrder['id']]);
    }
}
unset($itemOrder);
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Pesanan — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="../assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css', '../')) ?>">
</head>
<body class="admin-body">

  <?php require __DIR__ . '/_nav.php'; ?>

  <main class="max-w-6xl mx-auto px-4 sm:px-6 py-7 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Pesanan Masuk</h1>
        <span class="badge bg-slate-200/70 text-slate-700 tabular"><?= count($pesananList) ?></span>
      </div>

      <div class="w-full lg:w-auto flex flex-wrap items-center gap-2.5 max-w-full">
        <div class="relative w-full sm:w-auto">
          <input type="search" id="cariOrder" oninput="filterOrder()" placeholder="Cari nama / kode..." class="ui-input-sm ui-input-search w-full sm:w-auto">
          <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        </div>

        <div class="w-full sm:w-auto flex flex-wrap items-center gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80">
          <a href="pesanan.php" class="seg-btn flex-1 sm:flex-none text-center <?= $filterStatus === '' ? 'active' : '' ?>">Semua</a>
          <?php foreach (STATUS_PESANAN as $k => $label): ?>
            <a href="pesanan.php?status=<?= e($k) ?>" class="seg-btn flex-1 sm:flex-none text-center <?= $filterStatus === $k ? 'active' : '' ?>"><?= e($label) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <?php if (empty($pesananList)): ?>
      <div class="ui-card p-12 text-center text-sm text-slate-500">
        Belum ada pesanan pada kategori ini.
      </div>
    <?php else: ?>
      <div class="space-y-4">
        <?php foreach ($pesananList as $o): ?>
          <?php
            $urlPantau = !empty($o['tracking_token']) ? buat_url_pantau($o['tracking_token']) : '';
            $waStatus = $urlPantau !== '' ? buat_link_wa_status($o, $urlPantau) : '';
            $urlUlasan = !empty($o['review_token']) ? buat_url_ulasan($o['review_token']) : '';
            $waUlasan = $urlUlasan !== '' ? buat_link_wa_ulasan($o, $urlUlasan) : '';
          ?>
          <article class="card-order ui-card p-4 sm:p-5 space-y-4"
                   data-cari="<?= e(mb_strtolower($o['kode_pesanan'] . ' ' . $o['nama_pelanggan'] . ' ' . $o['nama_produk'] . ' ' . $o['wilayah'])) ?>">
            <div class="flex flex-wrap items-center justify-between gap-3">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-bold text-slate-900 tabular"><?= e($o['kode_pesanan']) ?></span>
                <span class="badge <?= $badgeStatus[$o['status']] ?? 'bg-slate-100 text-slate-700' ?>">
                  <span class="badge-dot"></span><?= e(STATUS_PESANAN[$o['status']] ?? $o['status']) ?>
                </span>
                <?php if ((int) $o['sudah_dicatat_kas'] === 1): ?>
                  <span class="badge bg-emerald-50 text-emerald-700">Masuk Kas</span>
                <?php endif; ?>
                <?php if (($o['metode_bayar'] ?? '') === 'qris'): ?>
                  <span class="badge bg-sky-50 text-sky-700">QRIS</span>
                <?php elseif (($o['metode_bayar'] ?? '') === 'transfer_bank'): ?>
                  <span class="badge bg-orange-50 text-[#B83D12]">m-Banking</span>
                <?php else: ?>
                  <span class="badge bg-slate-100 text-slate-600">Konfirmasi WA</span>
                <?php endif; ?>
                <?php if ((int) $o['sudah_diulas'] > 0): ?>
                  <span class="badge bg-amber-50 text-amber-700">Sudah Diulas</span>
                <?php endif; ?>
                <span class="text-xs text-slate-400 tabular"><?= date('d M Y, H:i', strtotime($o['dibuat_pada'])) ?></span>
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <?php if ($waStatus !== ''): ?>
                  <a href="<?= e($waStatus) ?>" target="_blank" rel="noopener" class="btn btn-emerald btn-sm">Kirim Update WA</a>
                <?php endif; ?>

                <?php if (!empty($o['tracking_token'])): ?>
                  <a href="../pantau.php?token=<?= e($o['tracking_token']) ?>" target="_blank" class="btn btn-outline btn-sm">
                    Link Pantau
                  </a>
                <?php endif; ?>

                <a href="nota.php?id=<?= (int) $o['id'] ?>" target="_blank" class="btn btn-outline btn-sm">
                  Nota
                </a>

                <?php if ((int) $o['sudah_dicatat_kas'] === 0 && $o['status'] !== 'dibatalkan'): ?>
                  <button type="button"
                          onclick='catatKeKas(<?= (int) $o['id'] ?>, <?= (int) $o['total_estimasi'] ?>, <?= json_encode($o['kode_pesanan'], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                          class="btn btn-brand btn-sm">
                    Catat Pemasukan
                  </button>
                <?php endif; ?>

                <?php if ($o['status'] === 'selesai' && (int) $o['sudah_diulas'] === 0 && $urlUlasan !== ''): ?>
                  <a href="<?= e($waUlasan) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                    Kirim Link Ulasan
                  </a>
                  <button type="button" onclick='salinLink(<?= json_encode($urlUlasan, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)' class="btn btn-neutral btn-sm">
                    Salin Ulasan
                  </button>
                <?php endif; ?>
              </div>
            </div>

            <div class="grid sm:grid-cols-3 gap-4 text-sm pt-3 border-t border-slate-100">
              <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Pelanggan</p>
                <p class="font-semibold text-slate-900 mt-0.5"><?= e($o['nama_pelanggan']) ?></p>
                <p class="text-xs text-slate-500 tabular"><?= e($o['no_hp']) ?></p>
              </div>
              <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Produk</p>
                <p class="font-semibold text-slate-900 mt-0.5"><?= e($o['nama_produk']) ?> &times; <?= (int) $o['jumlah'] ?></p>
                <p class="text-xs font-semibold text-[#C2410C] tabular"><?= (int) $o['total_estimasi'] > 0 ? rupiah($o['total_estimasi']) : 'Harga custom via WA' ?></p>
                <p class="text-[11px] text-slate-500 mt-0.5 tabular">
                  <?php if (isset($o['ongkir_estimasi']) && $o['ongkir_estimasi'] !== null): ?>
                    Est. ongkir: <strong class="text-slate-700"><?= (int) $o['ongkir_estimasi'] === 0 ? 'Gratis Ongkir' : rupiah((int) $o['ongkir_estimasi']) ?></strong> (final WA)
                  <?php elseif ($o['tipe_pesanan'] === 'custom' || (int) $o['jumlah'] > (int) $tarifOngkir['maks_unit']): ?>
                    Ongkir: via WA (volume/armada)
                  <?php else: ?>
                    Ongkir: konfirmasi WA
                  <?php endif; ?>
                </p>
              </div>
              <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Tujuan DIY</p>
                <p class="font-semibold text-slate-900 mt-0.5">
                  <?= e($o['wilayah']) ?>
                  <?php if ($o['jarak_km'] !== null): ?>
                    <span class="text-xs font-medium text-slate-500 tabular">(~<?= number_format((float) $o['jarak_km'], 1, ',', '.') ?> km)</span>
                  <?php endif; ?>
                </p>
                <p class="text-xs text-slate-500"><?= e($o['alamat']) ?></p>
                <?php if ($o['latitude'] !== null && $o['longitude'] !== null): ?>
                  <a href="https://www.google.com/maps?q=<?= e((string) $o['latitude']) ?>,<?= e((string) $o['longitude']) ?>"
                     target="_blank" rel="noopener"
                     class="inline-flex items-center gap-1 text-xs font-semibold text-[#C2410C] hover:underline mt-1">
                    Buka di Google Maps &rarr;
                  </a>
                <?php endif; ?>
              </div>
            </div>

            <?php if (!empty($o['catatan']) || !empty($o['foto_referensi']) || !empty($o['bukti_bayar'])): ?>
              <div class="flex flex-wrap items-start justify-between gap-3 bg-slate-50 border border-slate-200 rounded-xl p-3.5">
                <?php if (!empty($o['catatan'])): ?>
                  <p class="text-xs text-slate-700 flex-1 min-w-[200px]">
                    <strong class="text-slate-900">Catatan:</strong> <?= e($o['catatan']) ?>
                  </p>
                <?php endif; ?>

                <div class="flex flex-wrap items-center gap-3 shrink-0">
                  <?php if (!empty($o['foto_referensi']) && str_starts_with((string) $o['foto_referensi'], 'uploads/')): ?>
                    <?php $srcRef = '../' . path_foto_aman($o['foto_referensi']); ?>
                    <button type="button"
                            onclick='lihatFotoCustom(<?= json_encode($srcRef, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($o['kode_pesanan'] . " — Desain Custom", JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            class="group flex items-center gap-2 text-left cursor-pointer">
                      <img src="<?= e($srcRef) ?>" alt="Foto desain custom"
                           class="w-11 h-11 rounded-lg object-cover border border-slate-300 group-hover:opacity-90">
                      <span class="text-xs font-semibold text-[#C2410C] group-hover:underline">Foto Desain</span>
                    </button>
                  <?php endif; ?>

                  <?php if (!empty($o['bukti_bayar']) && str_starts_with((string) $o['bukti_bayar'], 'uploads/')): ?>
                    <?php
                      $srcBukti = '../' . path_foto_aman($o['bukti_bayar']);
                      $isMb = ($o['metode_bayar'] ?? '') === 'transfer_bank';
                      $judulBukti = $isMb ? 'Bukti Transfer m-Banking' : 'Bukti Bayar QRIS';
                      $labelBukti = $isMb ? 'Bukti m-Banking' : 'Bukti QRIS';
                    ?>
                    <button type="button"
                            onclick='lihatFotoCustom(<?= json_encode($srcBukti, JSON_HEX_APOS | JSON_HEX_QUOT) ?>, <?= json_encode($o['kode_pesanan'] . " — " . $judulBukti, JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            class="group flex items-center gap-2 text-left cursor-pointer">
                      <img src="<?= e($srcBukti) ?>" alt="<?= e($judulBukti) ?>"
                           class="w-11 h-11 rounded-lg object-cover border border-emerald-300 group-hover:opacity-90">
                      <span class="text-xs font-semibold text-emerald-700 group-hover:underline"><?= e($labelBukti) ?></span>
                    </button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endif; ?>

            <form method="POST" action="pesanan.php" class="flex flex-col sm:flex-row sm:flex-wrap sm:items-center gap-2 pt-3 border-t border-slate-100">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="aksi" value="ubah_status">
              <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
              <div class="flex items-center gap-2">
                <label class="text-xs font-semibold text-slate-500 shrink-0">Status:</label>
                <select name="status" class="ui-input-sm flex-1 sm:flex-none">
                  <?php foreach (STATUS_PESANAN as $k => $label): ?>
                    <option value="<?= e($k) ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
              <input type="text" name="estimasi_sampai" maxlength="120"
                     value="<?= e($o['estimasi_sampai'] ?? '') ?>"
                     placeholder="Estimasi sampai (misal: Besok, 14.00 WIB)"
                     class="ui-input-sm w-full sm:w-auto sm:flex-1 sm:min-w-[210px]">
              <button type="submit" class="btn btn-dark btn-sm w-full sm:w-auto">Simpan &amp; Siapkan WA</button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <form id="formCatatKas" method="POST" action="pesanan.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <input type="hidden" name="aksi" value="catat_ke_kas">
    <input type="hidden" name="id" id="kasOrderId">
    <input type="hidden" name="nominal" id="kasNominal">
  </form>

  <script>
    function filterOrder() {
      const q = (document.getElementById('cariOrder').value || '').trim().toLowerCase();
      document.querySelectorAll('.card-order').forEach((el) => {
        el.classList.toggle('hidden', q !== '' && !el.dataset.cari.includes(q));
      });
    }

    function salinLink(url) {
      if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
          if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: 'Link ulasan disalin', showConfirmButton: false, timer: 2000 });
          }
        });
      }
    }

    function lihatFotoCustom(src, judul) {
      if (typeof Swal !== 'undefined') {
        Swal.fire({
          title: judul,
          imageUrl: src,
          imageAlt: 'Foto referensi desain custom',
          confirmButtonText: 'Tutup',
          confirmButtonColor: '#0F172A'
        });
      } else {
        window.open(src, '_blank', 'noopener');
      }
    }

    function catatKeKas(id, estimasi, kode) {
      if (typeof Swal === 'undefined') {
        const val = prompt('Nominal diterima (' + kode + '):', estimasi > 0 ? String(estimasi) : '');
        if (val && Number(val) > 0) {
          document.getElementById('kasOrderId').value = String(id);
          document.getElementById('kasNominal').value = String(val);
          document.getElementById('formCatatKas').submit();
        }
        return;
      }
      Swal.fire({
        title: 'Catat Pemasukan Kas',
        text: 'Nominal diterima untuk pesanan ' + kode,
        input: 'number',
        inputValue: estimasi > 0 ? estimasi : '',
        inputAttributes: { min: 1, step: 1 },
        showCancelButton: true,
        confirmButtonText: 'Catat Pemasukan',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#059669',
        cancelButtonColor: '#64748B',
        inputValidator: (v) => (!v || Number(v) <= 0) ? 'Nominal harus lebih dari 0' : null
      }).then((res) => {
        if (res.isConfirmed) {
          document.getElementById('kasOrderId').value = String(id);
          document.getElementById('kasNominal').value = String(res.value);
          document.getElementById('formCatatKas').submit();
        }
      });
    }

    <?php if ($statusUpdatedWa): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'success',
        title: 'Status Diperbarui',
        html: 'Pesanan <b><?= e($statusUpdatedWa['kode']) ?></b> kini berstatus <b><?= e($statusUpdatedWa['status']) ?></b>.'
            + <?= !empty($statusUpdatedWa['estimasi']) ? json_encode('<br>Estimasi sampai: <b>' . e($statusUpdatedWa['estimasi']) . '</b>') : '""' ?>
            + <?= !empty($statusUpdatedWa['kas_info']) ? json_encode('<br><span class="inline-block mt-2 px-3 py-1.5 rounded-lg bg-emerald-50 text-emerald-800 text-xs font-medium">' . e($statusUpdatedWa['kas_info']) . '</span>') : '""' ?>
            + '<br><br>Kirim info beserta link pemantauan ke WhatsApp pembeli?',
        confirmButtonText: 'Kirim Update & Link WA',
        confirmButtonColor: '#059669',
        showDenyButton: true,
        denyButtonText: 'Salin Link Pantau',
        denyButtonColor: '#0F172A',
        showCancelButton: true,
        cancelButtonText: 'Tutup',
        cancelButtonColor: '#64748B'
      }).then((res) => {
        if (res.isConfirmed) {
          window.open(<?= json_encode($statusUpdatedWa['wa_link']) ?>, '_blank', 'noopener');
        } else if (res.isDenied) {
          salinLink(<?= json_encode($statusUpdatedWa['pantau_url']) ?>);
        }
      });
    }
    <?php endif; ?>

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
