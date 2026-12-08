<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $id = (int) ($_POST['id'] ?? 0);
    if ($id > 0) {
        $pdo->prepare('DELETE FROM ulasan WHERE id = ?')->execute([$id]);
        set_flash('success', 'Ulasan dihapus', 'Ulasan tidak lagi tampil di katalog.');
    }
    header('Location: ulasan.php');
    exit;
}

$ulasanList = $pdo->query(
    'SELECT u.*, p.nama AS nama_produk
     FROM ulasan u
     LEFT JOIN produk p ON p.id = u.produk_id
     ORDER BY u.dibuat_pada DESC'
)->fetchAll();

$flash = ambil_flash();
$csrf = csrf_token();
$halamanAktif = 'ulasan';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ulasan — <?= e(UMKM_NAMA) ?></title>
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
    <div class="flex items-center gap-3">
      <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Ulasan Pembeli</h1>
      <span class="badge bg-slate-200/70 text-slate-700 tabular"><?= count($ulasanList) ?></span>
    </div>

    <?php if (empty($ulasanList)): ?>
      <div class="ui-card p-12 text-center text-sm text-slate-500">Belum ada ulasan pembeli.</div>
    <?php else: ?>
      <!-- Tampilan Kartu Rapi Khusus Mobile (< md) -->
      <div class="md:hidden space-y-3">
        <?php foreach ($ulasanList as $u): ?>
          <article class="ui-card p-4 space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="font-bold text-slate-900 text-sm truncate"><?= e($u['nama_pelanggan']) ?></p>
                <p class="text-[11px] text-slate-500 mt-0.5 truncate"><?= e($u['nama_produk'] ?? 'Umum') ?> &middot; <span class="tabular"><?= date('d M Y', strtotime($u['dibuat_pada'])) ?></span></p>
              </div>
              <span class="text-amber-500 text-xs shrink-0"><?= str_repeat('★', (int) $u['rating']) ?></span>
            </div>
            <p class="text-xs sm:text-sm text-slate-700 leading-relaxed">&ldquo;<?= e($u['komentar']) ?>&rdquo;</p>
            <div class="pt-1 flex justify-end">
              <form method="POST" action="ulasan.php" class="inline form-hapus-ulasan">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 cursor-pointer">Hapus</button>
              </form>
            </div>
          </article>
        <?php endforeach; ?>
      </div>

      <!-- Tampilan Tabel Lengkap Desktop (md+) -->
      <div class="hidden md:block ui-card overflow-x-auto">
        <table class="w-full min-w-[600px] text-sm text-left">
          <thead class="bg-slate-50 text-slate-500 text-xs uppercase tracking-wider border-b border-slate-200">
            <tr>
              <th class="px-5 py-3.5 font-semibold">Tanggal</th>
              <th class="px-5 py-3.5 font-semibold">Pelanggan</th>
              <th class="px-5 py-3.5 font-semibold">Produk</th>
              <th class="px-5 py-3.5 font-semibold">Rating</th>
              <th class="px-5 py-3.5 font-semibold">Komentar</th>
              <th class="px-5 py-3.5 font-semibold text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($ulasanList as $u): ?>
              <tr class="hover:bg-slate-50/80 transition">
                <td class="px-5 py-3.5 whitespace-nowrap text-slate-500 text-xs tabular"><?= date('d M Y', strtotime($u['dibuat_pada'])) ?></td>
                <td class="px-5 py-3.5 font-semibold text-slate-900"><?= e($u['nama_pelanggan']) ?></td>
                <td class="px-5 py-3.5 text-slate-500 text-xs"><?= e($u['nama_produk'] ?? 'Umum') ?></td>
                <td class="px-5 py-3.5 text-amber-500 text-sm whitespace-nowrap"><?= str_repeat('★', (int) $u['rating']) ?></td>
                <td class="px-5 py-3.5 text-slate-700"><?= e($u['komentar']) ?></td>
                <td class="px-5 py-3.5 text-right">
                  <form method="POST" action="ulasan.php" class="inline form-hapus-ulasan">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                    <button type="submit" class="px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">Hapus</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </main>

  <script>
    document.querySelectorAll('.form-hapus-ulasan').forEach((form) => {
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (typeof Swal === 'undefined') { if (confirm('Hapus ulasan?')) form.submit(); return; }
        Swal.fire({
          icon: 'warning', title: 'Hapus ulasan ini?', showCancelButton: true,
          confirmButtonText: 'Hapus Ulasan', cancelButtonText: 'Batal', confirmButtonColor: '#E11D48', cancelButtonColor: '#64748B'
        }).then((r) => { if (r.isConfirmed) form.submit(); });
      });
    });

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
