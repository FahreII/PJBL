<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();
pastikan_kolom_ulasan($pdo);

$adminId = (int) ($_SESSION['admin_id'] ?? 0);
$errorsSandi = [];
$errorsOngkir = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $aksi = (string) ($_POST['aksi'] ?? 'simpan_sandi');

    if ($aksi === 'simpan_ongkir') {
        $z1 = (int) (preg_replace('/[^0-9]/', '', (string) ($_POST['ongkir_zona_1'] ?? '0')) ?? '0');
        $z2 = (int) (preg_replace('/[^0-9]/', '', (string) ($_POST['ongkir_zona_2'] ?? '0')) ?? '0');
        $z3 = (int) (preg_replace('/[^0-9]/', '', (string) ($_POST['ongkir_zona_3'] ?? '0')) ?? '0');
        $maksUnit = (int) ($_POST['ongkir_maks_unit'] ?? 5);

        if ($z1 > 5000000 || $z2 > 5000000 || $z3 > 5000000) {
            $errorsOngkir[] = 'Tarif ongkir terlalu tinggi (maksimal Rp 5.000.000).';
        }
        if ($maksUnit < 1 || $maksUnit > 100) {
            $errorsOngkir[] = 'Batas muatan kecil harus antara 1 sampai 100 unit.';
        }

        if (empty($errorsOngkir)) {
            $stmtUp = $pdo->prepare(
                'INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
            );
            foreach ([
                'ongkir_zona_1'    => (string) max(0, $z1),
                'ongkir_zona_2'    => (string) max(0, $z2),
                'ongkir_zona_3'    => (string) max(0, $z3),
                'ongkir_maks_unit' => (string) $maksUnit,
            ] as $k => $v) {
                $stmtUp->execute([$k, $v]);
            }
            set_flash('success', 'Tarif ongkir disimpan', 'Estimasi ongkir terbaru langsung berlaku di form pemesanan.');
            header('Location: sandi.php');
            exit;
        }
    } else {
        $sandiLama = (string) ($_POST['sandi_lama'] ?? '');
        $sandiBaru = (string) ($_POST['sandi_baru'] ?? '');
        $konfirmasi = (string) ($_POST['konfirmasi_sandi'] ?? '');

        if ($sandiLama === '' || $sandiBaru === '' || $konfirmasi === '') {
            $errorsSandi[] = 'Semua kolom kata sandi wajib diisi.';
        }
        if (mb_strlen($sandiBaru) < 6) {
            $errorsSandi[] = 'Kata sandi baru minimal 6 karakter.';
        }
        if ($sandiBaru !== $konfirmasi) {
            $errorsSandi[] = 'Konfirmasi kata sandi baru tidak cocok.';
        }

        if (empty($errorsSandi)) {
            $stmt = $pdo->prepare('SELECT password_hash FROM admin WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $hashLama = $stmt->fetchColumn();

            if (!is_string($hashLama) || !password_verify($sandiLama, $hashLama)) {
                $errorsSandi[] = 'Kata sandi lama tidak sesuai.';
            } elseif ($sandiLama === $sandiBaru) {
                $errorsSandi[] = 'Kata sandi baru tidak boleh sama dengan kata sandi lama.';
            } else {
                $hashBaru = password_hash($sandiBaru, PASSWORD_DEFAULT);
                $pdo->prepare('UPDATE admin SET password_hash = ? WHERE id = ?')->execute([$hashBaru, $adminId]);
                session_regenerate_id(true);
                set_flash('success', 'Kata sandi diperbarui', 'Gunakan kata sandi baru saat login berikutnya.');
                header('Location: sandi.php');
                exit;
            }
        }
    }
}

$tarifCfg = ambil_tarif_ongkir($pdo);
$flash = ambil_flash();
$csrf = csrf_token();
$halamanAktif = 'sandi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Pengaturan — <?= e(UMKM_NAMA) ?></title>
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

  <main class="max-w-2xl mx-auto px-4 sm:px-6 py-7 space-y-6">
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Pengaturan Toko &amp; Akun</h1>
      <p class="text-xs sm:text-sm text-slate-500 mt-1">
        Akun aktif: <strong class="text-slate-700"><?= e((string) ($_SESSION['admin_user'] ?? 'admin')) ?></strong>
        (<?= e((string) ($_SESSION['admin_nama'] ?? 'Owner')) ?>)
      </p>
    </div>

    <!-- Kartu 1: Pengaturan Tarif Estimasi Ongkir Mandiri -->
    <section class="ui-card p-5 sm:p-6">
      <div class="mb-5">
        <h2 class="text-base sm:text-lg font-extrabold text-slate-900">Tarif Estimasi Ongkir (DIY)</h2>
        <p class="text-xs text-slate-500 mt-1">
          Khusus produk <strong>Tersedia</strong> muatan kecil (isi <strong>0</strong> untuk gratis ongkir). Pesanan custom, muatan besar, atau jarak &gt; 30 km otomatis via WA.
        </p>
      </div>

      <?php if (!empty($errorsOngkir)): ?>
        <div class="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
          <?php foreach ($errorsOngkir as $err): ?>
            <p>&bull; <?= e($err) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="sandi.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_ongkir">

        <div class="grid sm:grid-cols-2 gap-4">
          <div class="field-group">
            <label for="ongkir_zona_1" class="field-label">Zona 1 &middot; 0–5 km (Rp)</label>
            <input type="text" id="ongkir_zona_1" name="ongkir_zona_1" inputmode="numeric" required
                   value="<?= e(number_format((int) $tarifCfg['zona'][0]['tarif'], 0, ',', '.')) ?>"
                   oninput="maskRibuan(this)" placeholder="10.000" class="ui-input tabular font-semibold">
          </div>

          <div class="field-group">
            <label for="ongkir_zona_2" class="field-label">Zona 2 &middot; 5–15 km (Rp)</label>
            <input type="text" id="ongkir_zona_2" name="ongkir_zona_2" inputmode="numeric" required
                   value="<?= e(number_format((int) $tarifCfg['zona'][1]['tarif'], 0, ',', '.')) ?>"
                   oninput="maskRibuan(this)" placeholder="20.000" class="ui-input tabular font-semibold">
          </div>

          <div class="field-group">
            <label for="ongkir_zona_3" class="field-label">Zona 3 &middot; 15–30 km (Rp)</label>
            <input type="text" id="ongkir_zona_3" name="ongkir_zona_3" inputmode="numeric" required
                   value="<?= e(number_format((int) $tarifCfg['zona'][2]['tarif'], 0, ',', '.')) ?>"
                   oninput="maskRibuan(this)" placeholder="35.000" class="ui-input tabular font-semibold">
          </div>

          <div class="field-group">
            <label for="ongkir_maks_unit" class="field-label">Batas Muatan Kecil (unit)</label>
            <input type="number" id="ongkir_maks_unit" name="ongkir_maks_unit" min="1" max="100" required
                   value="<?= (int) $tarifCfg['maks_unit'] ?>" class="ui-input tabular font-semibold">
          </div>
        </div>

        <div class="form-actions flex justify-end">
          <button type="submit" class="btn btn-brand w-full sm:w-auto">Simpan Tarif Ongkir</button>
        </div>
      </form>
    </section>

    <!-- Kartu 2: Pengaturan Kata Sandi -->
    <section class="ui-card p-5 sm:p-6">
      <div class="mb-5">
        <h2 class="text-base sm:text-lg font-extrabold text-slate-900">Ganti Kata Sandi Admin</h2>
        <p class="text-xs text-slate-500 mt-1">Ganti kata sandi bawaan secara berkala agar dashboard tetap aman.</p>
      </div>

      <?php if (!empty($errorsSandi)): ?>
        <div class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
          <?php foreach ($errorsSandi as $err): ?>
            <p>&bull; <?= e($err) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="sandi.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_sandi">

        <div class="field-stack">
          <div class="field-group">
            <label for="sandi_lama" class="field-label">Kata Sandi Lama</label>
            <input type="password" id="sandi_lama" name="sandi_lama" autocomplete="current-password" required
                   placeholder="Masukkan kata sandi saat ini" class="ui-input">
          </div>

          <div class="field-group">
            <label for="sandi_baru" class="field-label">Kata Sandi Baru</label>
            <input type="password" id="sandi_baru" name="sandi_baru" autocomplete="new-password" minlength="6" required
                   placeholder="Minimal 6 karakter" class="ui-input">
          </div>

          <div class="field-group">
            <label for="konfirmasi_sandi" class="field-label">Ulangi Kata Sandi Baru</label>
            <input type="password" id="konfirmasi_sandi" name="konfirmasi_sandi" autocomplete="new-password" minlength="6" required
                   placeholder="Ketik ulang kata sandi baru" class="ui-input">
          </div>

          <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer w-fit">
            <input type="checkbox" onchange="toggleSemuaSandi(this.checked)">
            <span>Tampilkan kata sandi</span>
          </label>
        </div>

        <div class="form-actions flex flex-col-reverse sm:flex-row items-stretch sm:items-center justify-end gap-2.5">
          <a href="index.php" class="btn btn-neutral">Batal</a>
          <button type="submit" class="btn btn-dark">Simpan Kata Sandi</button>
        </div>
      </form>
    </section>
  </main>

  <script>
    function maskRibuan(input) {
      const digits = input.value.replace(/\D/g, '');
      input.value = digits ? Number(digits).toLocaleString('id-ID') : '0';
    }

    function toggleSemuaSandi(tampil) {
      ['sandi_lama', 'sandi_baru', 'konfirmasi_sandi'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.type = tampil ? 'text' : 'password';
      });
    }

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        toast: true, position: 'top-end', showConfirmButton: false, timer: 3200, timerProgressBar: true,
        icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?>
      });
    }
    <?php endif; ?>
  </script>
</body>
</html>
