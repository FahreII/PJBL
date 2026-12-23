<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();
kirim_header_keamanan(true);

if (admin_sedang_login()) {
    header('Location: admin/index.php');
    exit;
}

$pdo = db();
pastikan_kolom_ulasan($pdo);

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $rl = cek_rate_limit('admin_recovery', 5, 900);
    if (!$rl['diizinkan']) {
        $menit = (int) ceil($rl['sisa_detik'] / 60);
        $error = "Terlalu banyak percobaan reset gagal. Coba lagi dalam {$menit} menit.";
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $kodeRaw = (string) ($_POST['kode_pemulihan'] ?? '');
        $sandiBaru = (string) ($_POST['sandi_baru'] ?? '');
        $konfirmasi = (string) ($_POST['konfirmasi_sandi'] ?? '');

        $kodeNorm = normalisasi_kode_pemulihan($kodeRaw);
        $errKuat = validasi_sandi_kuat($sandiBaru);

        if ($username === '' || $kodeNorm === '' || $sandiBaru === '' || $konfirmasi === '') {
            $error = 'Semua kolom wajib diisi.';
        } elseif ($errKuat !== null) {
            $error = $errKuat;
        } elseif ($sandiBaru !== $konfirmasi) {
            $error = 'Konfirmasi kata sandi baru tidak cocok.';
        } elseif (strlen($kodeNorm) < 12) {
            catat_rate_limit('admin_recovery', 900);
            $error = 'Nama pengguna atau kode pemulihan tidak valid.';
        } else {
            $stmt = $pdo->prepare('SELECT id, username FROM admin WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            $matchedCodeId = 0;
            if ($admin) {
                $stmtCodes = $pdo->prepare('SELECT id, code_hash FROM admin_recovery_code WHERE admin_id = ? AND dipakai_pada IS NULL');
                $stmtCodes->execute([(int) $admin['id']]);
                foreach ($stmtCodes->fetchAll() as $rowCode) {
                    if (password_verify($kodeNorm, (string) $rowCode['code_hash'])) {
                        $matchedCodeId = (int) $rowCode['id'];
                        break;
                    }
                }
            }

            if (!$admin || $matchedCodeId <= 0) {
                catat_rate_limit('admin_recovery', 900);
                $error = 'Nama pengguna atau kode pemulihan tidak valid.';
            } else {
                $pdo->beginTransaction();
                try {
                    $updCode = $pdo->prepare('UPDATE admin_recovery_code SET dipakai_pada = NOW() WHERE id = ? AND dipakai_pada IS NULL');
                    $updCode->execute([$matchedCodeId]);
                    if ($updCode->rowCount() !== 1) {
                        $pdo->rollBack();
                        catat_rate_limit('admin_recovery', 900);
                        $error = 'Nama pengguna atau kode pemulihan tidak valid.';
                    } else {
                        $hashBaru = password_hash($sandiBaru, PASSWORD_DEFAULT);
                        $pdo->prepare('UPDATE admin SET password_hash = ? WHERE id = ?')
                            ->execute([$hashBaru, (int) $admin['id']]);

                        $stmtSisa = $pdo->prepare('SELECT COUNT(*) FROM admin_recovery_code WHERE admin_id = ? AND dipakai_pada IS NULL');
                        $stmtSisa->execute([(int) $admin['id']]);
                        $sisaKode = (int) $stmtSisa->fetchColumn();

                        $pdo->commit();
                        reset_rate_limit('admin_recovery');
                        reset_rate_limit('admin_login');
                        session_regenerate_id(true);

                        $pesanSisa = $sisaKode > 0
                            ? "Silakan masuk dengan kata sandi baru. Tersisa {$sisaKode} kode pemulihan aktif."
                            : 'Silakan masuk dengan kata sandi baru, lalu segera buat ulang kode pemulihan di menu Pengaturan.';
                        set_flash('success', 'Kata sandi berhasil direset', $pesanSisa);
                        header('Location: login.php');
                        exit;
                    }
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $error = 'Gagal memproses reset kata sandi. Silakan coba lagi.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Pemulihan Kata Sandi — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css')) ?>">
  <style>
    .login-shell {
      background: radial-gradient(circle at 18% 20%, rgba(194, 65, 12, 0.08), transparent 45%), #F4F1EC;
    }
    .login-brand-panel {
      background: linear-gradient(155deg, #6E2410 0%, #421709 55%, #230B04 100%);
    }
    .login-logo-white {
      filter: brightness(0) invert(1);
    }
    .btn-login {
      background: #6B2113;
      color: #FFFFFF;
      box-shadow: 0 3px 12px rgba(107, 33, 19, 0.28);
    }
    .btn-login:hover {
      background: #52170C;
    }
  </style>
</head>
<body class="login-shell min-h-screen flex items-center justify-center p-4 sm:p-6">

  <main class="w-full max-w-[840px] rounded-3xl overflow-hidden bg-[#FAF9F7] border border-stone-200/90 shadow-xl grid md:grid-cols-12">

<<<<<<< HEAD
    <section class="login-brand-panel md:col-span-5 relative overflow-hidden px-5 py-5 sm:p-7 md:p-9 text-white flex flex-col justify-between gap-4 md:gap-6">
      <img src="<?= e(url_aset('assets/img/hero-workshop.jpg')) ?>" alt="" aria-hidden="true"
=======
    <section class="login-brand-panel md:col-span-5 relative overflow-hidden p-6 sm:p-8 md:p-9 text-white flex flex-col justify-between gap-6">
      <img src="assets/img/hero-workshop.jpg" alt="" aria-hidden="true"
>>>>>>> parent of 6e1b411 (update)
           class="pointer-events-none absolute inset-0 w-full h-full object-cover opacity-25">
      <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#6E2410]/88 via-[#421709]/92 to-[#1F0A04]/96"></div>

      <div class="relative flex items-center gap-2.5">
        <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="login-logo-white h-8 w-auto object-contain shrink-0">
        <span class="font-bold text-sm tracking-tight text-white/95 leading-tight"><?= e(UMKM_NAMA) ?></span>
      </div>

      <div class="relative space-y-2.5">
        <h1 class="font-display text-2xl md:text-[30px] font-semibold tracking-tight leading-[1.15]">
          Pemulihan Akun Owner
        </h1>
        <p class="text-xs md:text-[13px] text-amber-100/80 leading-relaxed max-w-[250px]">
          Gunakan salah satu kode pemulihan darurat sekali pakai yang telah dicatat dari menu Pengaturan.
        </p>
      </div>

      <div class="relative hidden md:block">
        <a href="login.php" class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-100/75 hover:text-white transition">
          &larr; Kembali ke Halaman Masuk
        </a>
      </div>
    </section>

    <section class="md:col-span-7 p-6 sm:p-9 md:p-11 flex flex-col justify-center bg-[#FAF9F7]">
      <div class="w-full max-w-sm mx-auto">
        <div class="mb-5">
          <h2 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900">Reset Kata Sandi</h2>
          <p class="text-xs text-slate-500 mt-1">Kode yang sudah dipakai otomatis hangus demi keamanan.</p>
        </div>

        <?php if ($error !== ''): ?>
          <div class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="lupa-sandi.php">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

          <div class="field-stack">
            <div class="field-group">
              <label for="username" class="field-label">Nama Pengguna</label>
              <input type="text" id="username" name="username" autocomplete="username" required autofocus
                     value="<?= e((string) ($_POST['username'] ?? '')) ?>"
                     placeholder="Nama pengguna admin" class="ui-input">
            </div>

            <div class="field-group">
              <label for="kode_pemulihan" class="field-label">Kode Pemulihan Darurat</label>
              <input type="text" id="kode_pemulihan" name="kode_pemulihan" autocomplete="off" required
                     value="<?= e((string) ($_POST['kode_pemulihan'] ?? '')) ?>"
                     placeholder="XXXX-XXXX-XXXX-XXXX" class="ui-input font-mono uppercase tracking-wider">
            </div>

            <div class="field-group">
              <label for="sandi_baru" class="field-label">Kata Sandi Baru</label>
              <input type="password" id="sandi_baru" name="sandi_baru" autocomplete="new-password" minlength="8" required
                     placeholder="Minimal 8 karakter (huruf & angka)" class="ui-input">
            </div>

            <div class="field-group">
              <label for="konfirmasi_sandi" class="field-label">Ulangi Kata Sandi Baru</label>
              <input type="password" id="konfirmasi_sandi" name="konfirmasi_sandi" autocomplete="new-password" minlength="8" required
                     placeholder="Ketik ulang kata sandi baru" class="ui-input">
            </div>

            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer w-fit">
              <input type="checkbox" onchange="toggleSandiReset(this.checked)">
              <span>Tampilkan kata sandi baru</span>
            </label>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn btn-login w-full">Simpan Kata Sandi Baru</button>
          </div>
        </form>

        <div class="mt-5 text-center">
          <a href="login.php" class="text-xs font-semibold text-slate-500 hover:text-[#6B2113]">&larr; Kembali ke Halaman Masuk</a>
        </div>
      </div>
    </section>

  </main>

  <script>
    function toggleSandiReset(tampil) {
      ['sandi_baru', 'konfirmasi_sandi'].forEach((id) => {
        const el = document.getElementById(id);
        if (el) el.type = tampil ? 'text' : 'password';
      });
    }
  </script>
</body>
</html>
