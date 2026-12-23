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

$error = '';
$flash = ambil_flash();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $rl = cek_rate_limit('admin_login', 5, 900);
    if (!$rl['diizinkan']) {
        $menit = (int) ceil($rl['sisa_detik'] / 60);
        $error = "Terlalu banyak percobaan gagal. Coba lagi dalam {$menit} menit.";
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Masukkan nama pengguna dan kata sandi.';
        } else {
            $pdo = db();
            $stmt = $pdo->prepare('SELECT id, username, password_hash, nama_lengkap FROM admin WHERE username = ? LIMIT 1');
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password_hash'])) {
                if (password_needs_rehash($admin['password_hash'], PASSWORD_DEFAULT)) {
                    $pdo->prepare('UPDATE admin SET password_hash = ? WHERE id = ?')
                        ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $admin['id']]);
                }
                reset_rate_limit('admin_login');
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_nama'] = $admin['nama_lengkap'];
                $_SESSION['admin_user'] = $admin['username'];
                header('Location: admin/index.php');
                exit;
            }
            catat_rate_limit('admin_login', 900);
            $error = 'Nama pengguna atau kata sandi salah.';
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
  <title>Masuk Area Owner — <?= e(UMKM_NAMA) ?></title>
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
    .login-bg-photo {
      animation: kenBurns 18s ease-in-out infinite alternate;
      will-change: transform;
    }
    .login-sheen {
      background: linear-gradient(
        115deg,
        transparent 20%,
        rgba(253, 186, 116, 0.14) 48%,
        rgba(255, 255, 255, 0.06) 54%,
        transparent 78%
      );
      animation: sheenSweep 9s ease-in-out infinite;
      will-change: transform;
    }
    @keyframes kenBurns {
      0% { transform: scale(1.03) translate3d(0, 0, 0); }
      100% { transform: scale(1.13) translate3d(-14px, -8px, 0); }
    }
    @keyframes sheenSweep {
      0% { transform: translateX(-110%); }
      50%, 100% { transform: translateX(110%); }
    }
    @media (prefers-reduced-motion: reduce) {
      .login-bg-photo, .login-sheen {
        animation: none !important;
      }
    }
    .login-logo-white {
      filter: brightness(0) invert(1);
    }
    .ui-input-pw {
      padding-right: 44px;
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
    <!-- Panel Kiri (Desktop) -> Header Ringkas & Bersih (Mobile) -->
    <section class="login-brand-panel md:col-span-5 relative overflow-hidden px-5 py-5 sm:p-7 md:p-9 text-white flex flex-col justify-between gap-4 md:gap-6 md:min-h-[460px]">
      <img src="<?= e(url_aset('assets/img/hero-workshop.jpg')) ?>" alt="" aria-hidden="true"
           class="pointer-events-none absolute inset-0 w-full h-full object-cover opacity-28">
      <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#171210]/82 via-[#3A190E]/86 to-[#1B1411]/94"></div>
=======
    <!-- Panel Kiri (Desktop) -> Otomatis jadi Header Ringkas (Mobile) -->
    <section class="login-brand-panel md:col-span-5 relative overflow-hidden p-6 sm:p-8 md:p-9 text-white flex flex-col justify-between gap-6 md:min-h-[470px]">
      <!-- Latar foto workshop dengan gerakan halus Ken Burns + kilau cahaya lembut -->
      <img src="assets/img/hero-workshop.jpg" alt="" aria-hidden="true"
           class="login-bg-photo pointer-events-none absolute inset-0 w-full h-full object-cover opacity-30">
      <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#6E2410]/85 via-[#421709]/88 to-[#1F0A04]/95"></div>
      <div class="login-sheen pointer-events-none absolute inset-0"></div>
>>>>>>> parent of 6e1b411 (update)

      <div class="relative flex items-center gap-2.5">
        <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="login-logo-white h-8 w-auto object-contain shrink-0">
        <span class="font-bold text-sm tracking-tight text-white/95 leading-tight"><?= e(UMKM_NAMA) ?></span>
      </div>

      <div class="relative space-y-2.5 md:space-y-3">
        <h1 class="font-display text-2xl md:text-[34px] font-semibold tracking-tight leading-[1.12]">
          Selamat datang kembali
        </h1>
        <p class="text-xs md:text-[13px] text-amber-100/80 leading-relaxed max-w-[240px]">
          Kelola pembukuan kas, pesanan, stok katalog, dan tarif ongkir bengkel.
        </p>
      </div>

      <div class="relative hidden md:block">
        <a href="index.php" class="inline-flex items-center gap-1.5 text-xs font-medium text-amber-100/75 hover:text-white transition">
          &larr; Kembali ke Katalog
        </a>
      </div>
    </section>

    <!-- Panel Kanan: Form Masuk -->
    <section class="md:col-span-7 p-6 sm:p-9 md:p-11 flex flex-col justify-center bg-[#FAF9F7]">
      <div class="w-full max-w-sm mx-auto">
        <div class="mb-6">
          <h2 class="text-2xl font-extrabold tracking-tight text-slate-900">Masuk</h2>
          <p class="text-xs text-slate-500 mt-1">Gunakan akun pengelola <?= e(UMKM_NAMA) ?>.</p>
        </div>

        <?php if ($flash): ?>
          <div class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs space-y-0.5">
            <p class="font-bold"><?= e($flash['judul']) ?></p>
            <p><?= e($flash['pesan']) ?></p>
          </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <div class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
            <?= e($error) ?>
          </div>
        <?php endif; ?>

        <form method="POST" action="login.php">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

          <div class="field-stack">
            <div class="field-group">
              <label for="username" class="field-label">Nama Pengguna</label>
              <input type="text" id="username" name="username" autocomplete="username" required autofocus
                     value="<?= e($_POST['username'] ?? '') ?>"
                     placeholder="Nama pengguna" class="ui-input">
            </div>

            <div class="field-group">
              <div class="flex items-center justify-between gap-2">
                <label for="password" class="field-label">Kata Sandi</label>
                <a href="lupa-sandi.php" class="text-[11px] font-semibold text-[#8C3315] hover:underline">Lupa kata sandi?</a>
              </div>
              <div class="relative">
                <input type="password" id="password" name="password" autocomplete="current-password" required
                       placeholder="Kata sandi" class="ui-input ui-input-pw">
                <button type="button" id="btnTogglePw" onclick="toggleSandi()" aria-label="Tampilkan kata sandi"
                        class="absolute right-2.5 top-1/2 -translate-y-1/2 p-1.5 rounded-lg text-slate-400 hover:text-slate-700 cursor-pointer">
                  <svg id="icoEyeShow" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>
                  </svg>
                  <svg id="icoEyeHide" class="w-4 h-4 hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M17.94 17.94A10.94 10.94 0 0 1 12 19c-6.5 0-10-7-10-7a21.8 21.8 0 0 1 5.06-5.94"/>
                    <path d="M9.9 4.24A10.9 10.9 0 0 1 12 5c6.5 0 10 7 10 7a21.8 21.8 0 0 1-2.16 3.19"/>
                    <line x1="1" y1="1" x2="23" y2="23"/>
                  </svg>
                </button>
              </div>
            </div>
          </div>

          <div class="form-actions">
            <button type="submit" class="btn btn-login w-full">Masuk Panel Owner</button>
          </div>
        </form>

        <div class="mt-6 text-center md:hidden">
          <a href="index.php" class="text-xs font-semibold text-slate-500 hover:text-[#6B2113]">&larr; Kembali ke Katalog</a>
        </div>
      </div>
    </section>

  </main>

  <script>
    function toggleSandi() {
      const input = document.getElementById('password');
      const tampil = input.type === 'password';
      input.type = tampil ? 'text' : 'password';
      document.getElementById('icoEyeShow').classList.toggle('hidden', tampil);
      document.getElementById('icoEyeHide').classList.toggle('hidden', !tampil);
      document.getElementById('btnTogglePw').setAttribute('aria-label', tampil ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    }
  </script>
</body>
</html>
