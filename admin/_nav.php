<?php
declare(strict_types=1);

/**
 * Topbar SaaS modern panel admin: ikon tajam + label 1 kata + badge order baru.
 */
$halamanAktif = $halamanAktif ?? 'kas';
$csrfNav = csrf_token();
$badgeBaruNav = 0;
if (isset($pdo) && $pdo instanceof PDO) {
    $badgeBaruNav = (int) $pdo->query("SELECT COUNT(*) FROM pesanan WHERE status = 'baru'")->fetchColumn();
}

$menu = [
    'kas' => [
        'Kas',
        'index.php',
        '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="6" width="18" height="13" rx="2.5"/><path d="M16 12h.01M3 10h18"/></svg>',
        0,
    ],
    'pesanan' => [
        'Pesanan',
        'pesanan.php',
        '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 7h12l1 12H5L6 7z"/><path d="M9 7a3 3 0 0 1 6 0"/></svg>',
        $badgeBaruNav,
    ],
    'produk' => [
        'Produk',
        'produk.php',
        '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>',
        0,
    ],
    'ulasan' => [
        'Ulasan',
        'ulasan.php',
        '<svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="12 3 15 9 21 10 16.5 14.5 17.5 21 12 18 6.5 21 7.5 14.5 3 10 9 9 12 3"/></svg>',
        0,
    ],
];
?>
<header class="topbar-admin no-print">
  <div class="max-w-6xl mx-auto px-3.5 sm:px-6 py-2.5 flex flex-wrap md:flex-nowrap items-center justify-between gap-2 sm:gap-3">
    <a href="index.php" class="order-1 flex items-center gap-2 sm:gap-3 min-w-0 flex-1 md:flex-none">
      <img src="../assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-8 sm:h-10 w-auto object-contain shrink-0">
      <div class="min-w-0">
        <p class="font-extrabold text-[#1F2327] text-sm sm:text-[15px] tracking-tight leading-none truncate">Rumah Gerabah</p>
        <p class="brand-sub mt-1 truncate">Panel Owner</p>
      </div>
    </a>

    <?php if ($halamanAktif !== 'sandi'): ?>
    <nav class="order-3 md:order-2 w-full md:w-auto grid grid-cols-4 md:flex items-center gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80" aria-label="Menu admin">
      <?php foreach ($menu as $k => [$label, $href, $ikon, $count]): ?>
        <a href="<?= e($href) ?>"
           class="relative flex flex-col sm:flex-row items-center justify-center gap-0.5 sm:gap-1.5 px-1.5 sm:px-3.5 py-2 md:py-1.5 rounded-lg text-[11px] sm:text-[13px] font-semibold transition <?= $halamanAktif === $k ? 'bg-white text-[#422007] shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
          <span class="<?= $halamanAktif === $k ? 'text-[#C2410C]' : 'text-slate-400' ?>"><?= $ikon ?></span>
          <span><?= e($label) ?></span>
          <?php if ($count > 0): ?>
            <span class="sm:ml-0.5 absolute top-1 right-1.5 sm:static px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-[#C2410C] text-white leading-none tabular">
              <?= $count ?>
            </span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <div class="order-2 md:order-3 flex items-center gap-1.5 sm:gap-2 shrink-0">
      <?php if ($halamanAktif === 'sandi'): ?>
        <a href="index.php" class="btn btn-outline btn-sm px-3">
          <svg class="w-3.5 h-3.5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
          <span>Kembali</span>
        </a>
        <a href="../index.php" target="_blank" class="hidden sm:inline-flex btn btn-outline btn-sm px-3">
          <span>Katalog</span>
          <svg class="w-3.5 h-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
        </a>
      <?php else: ?>
      <a href="sandi.php" title="Pengaturan Toko &amp; Akun" aria-label="Pengaturan Toko dan Akun"
         class="btn btn-outline btn-sm px-2.5">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
          <circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9c.26.6.85 1 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
        </svg>
        <span class="hidden lg:inline">Pengaturan</span>
      </a>
      <a href="../index.php" target="_blank" class="btn btn-outline btn-sm px-2.5 sm:px-3">
        <span>Katalog</span>
        <svg class="w-3.5 h-3.5 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
      </a>
      <?php endif; ?>
      <form method="POST" action="../logout.php" class="hidden sm:inline">
        <input type="hidden" name="csrf_token" value="<?= e($csrfNav) ?>">
        <button type="submit" class="btn btn-sm px-2.5 sm:px-3 text-rose-600 hover:bg-rose-50">
          Keluar
        </button>
      </form>
    </div>
  </div>
</header>
