<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();

if (admin_sedang_login()) {
    header('Location: admin/index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Masukkan nama pengguna dan kata sandi.';
    } else {
        $stmt = db()->prepare('SELECT id, username, password_hash, nama_lengkap FROM admin WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_id'] = (int) $admin['id'];
            $_SESSION['admin_nama'] = $admin['nama_lengkap'];
            $_SESSION['admin_user'] = $admin['username'];
            header('Location: admin/index.php');
            exit;
        }
        $error = 'Nama pengguna atau kata sandi salah.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Area Owner — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body class="admin-body min-h-screen flex items-center justify-center p-5">
  <div class="w-full max-w-sm ui-card p-7 space-y-6">
    <div class="text-center space-y-2.5">
      <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-14 w-auto mx-auto object-contain">
      <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Area Owner</h1>
      <p class="text-xs text-slate-500">Masuk untuk mengelola pembukuan &amp; pesanan</p>
    </div>

    <?php if ($error !== ''): ?>
      <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium">
        <?= e($error) ?>
      </div>
    <?php endif; ?>

    <form method="POST" action="login.php">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

      <div class="field-stack">
        <div class="field-group">
          <label for="username" class="field-label">Nama Pengguna</label>
          <input type="text" id="username" name="username" required autofocus
                 value="<?= e($_POST['username'] ?? '') ?>" class="ui-input">
        </div>

        <div class="field-group">
          <label for="password" class="field-label">Kata Sandi</label>
          <input type="password" id="password" name="password" required class="ui-input">
        </div>
      </div>

      <div class="form-actions">
        <button type="submit" class="btn btn-brand w-full">Masuk Panel Owner</button>
      </div>
    </form>

    <div class="text-center pt-1">
      <a href="index.php" class="text-xs font-semibold text-slate-500 hover:text-[#C2410C]">&larr; Kembali ke Katalog</a>
    </div>
  </div>
</body>
</html>
