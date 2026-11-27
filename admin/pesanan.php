<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();
pastikan_kolom_ulasan($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $aksi = (string) ($_POST['aksi'] ?? '');

    if ($aksi === 'ubah_status') {
        $id = (int) ($_POST['id'] ?? 0);
        $status = (string) ($_POST['status'] ?? '');
        if ($id > 0 && array_key_exists($status, STATUS_PESANAN)) {
            if ($status === 'selesai') {
                $cekTok = $pdo->prepare('SELECT review_token FROM pesanan WHERE id = ?');
                $cekTok->execute([$id]);
                if (empty($cekTok->fetchColumn())) {
                    $pdo->prepare('UPDATE pesanan SET status = ?, review_token = ? WHERE id = ?')
                        ->execute([$status, bin2hex(random_bytes(16)), $id]);
                } else {
                    $pdo->prepare('UPDATE pesanan SET status = ? WHERE id = ?')->execute([$status, $id]);
                }
            } else {
                $pdo->prepare('UPDATE pesanan SET status = ? WHERE id = ?')->execute([$status, $id]);
            }
            set_flash('success', 'Status diperbarui', 'Pesanan sekarang berstatus ' . STATUS_PESANAN[$status] . '.');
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
$csrf = csrf_token();
$halamanAktif = 'pesanan';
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
  <link rel="stylesheet" href="../assets/app.css">
</head>
<body class="admin-body">

  <?php require __DIR__ . '/_nav.php'; ?>

  <main class="max-w-6xl mx-auto px-4 sm:px-6 py-7 space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div class="flex items-center gap-3">
        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Pesanan Masuk</h1>
        <span class="badge bg-slate-200/70 text-slate-700 tabular"><?= count($pesananList) ?></span>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <div class="relative">
          <input type="search" id="cariOrder" oninput="filterOrder()" placeholder="Cari nama / kode..." class="ui-input-sm ui-input-search">
          <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        </div>

        <div class="seg-control">
          <a href="pesanan.php" class="seg-btn <?= $filterStatus === '' ? 'active' : '' ?>">Semua</a>
          <?php foreach (STATUS_PESANAN as $k => $label): ?>
            <a href="pesanan.php?status=<?= e($k) ?>" class="seg-btn <?= $filterStatus === $k ? 'active' : '' ?>"><?= e($label) ?></a>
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
            $waBalas = 'https://wa.me/' . normalisasi_no_hp($o['no_hp']) . '?text=' . rawurlencode(
                'Halo Kak ' . $o['nama_pelanggan'] . ', pesanan ' . $o['kode_pesanan'] . ' (' . $o['nama_produk'] . ') sudah kami terima.'
            );
            $urlUlasan = !empty($o['review_token']) ? buat_url_ulasan($o['review_token']) : '';
            $waUlasan = $urlUlasan !== '' ? buat_link_wa_ulasan($o, $urlUlasan) : '';
          ?>
          <article class="card-order ui-card p-5 space-y-4"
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
                <?php if ((int) $o['sudah_diulas'] > 0): ?>
                  <span class="badge bg-amber-50 text-amber-700">Sudah Diulas</span>
                <?php endif; ?>
                <span class="text-xs text-slate-400 tabular"><?= date('d M Y, H:i', strtotime($o['dibuat_pada'])) ?></span>
              </div>

              <div class="flex flex-wrap items-center gap-2">
                <a href="<?= e($waBalas) ?>" target="_blank" rel="noopener" class="btn btn-emerald btn-sm">Balas WA</a>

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
                    Salin Link
                  </button>
                  <a href="../ulas.php?token=<?= e($o['review_token']) ?>" target="_blank"
                     class="text-xs font-semibold text-[#C2410C] hover:underline px-1">
                    Buka Form
                  </a>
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
              </div>
              <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Tujuan DIY</p>
                <p class="font-semibold text-slate-900 mt-0.5"><?= e($o['wilayah']) ?></p>
                <p class="text-xs text-slate-500"><?= e($o['alamat']) ?></p>
              </div>
            </div>

            <?php if (!empty($o['catatan'])): ?>
              <p class="text-xs bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5 text-slate-700">
                <strong class="text-slate-900">Catatan:</strong> <?= e($o['catatan']) ?>
              </p>
            <?php endif; ?>

            <form method="POST" action="pesanan.php" class="flex flex-wrap items-center gap-2 pt-3 border-t border-slate-100">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <input type="hidden" name="aksi" value="ubah_status">
              <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
              <label class="text-xs font-semibold text-slate-500">Status:</label>
              <select name="status" class="ui-input-sm">
                <?php foreach (STATUS_PESANAN as $k => $label): ?>
                  <option value="<?= e($k) ?>" <?= $o['status'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn btn-dark btn-sm">Simpan Status</button>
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

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
