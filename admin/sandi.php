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
$errorsRekening = [];
$errorsRecovery = [];
$errorsUsername = [];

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
            header('Location: sandi.php?bagian=ongkir');
            exit;
        }
    } elseif ($aksi === 'simpan_rekening') {
        $bankNama = trim((string) ($_POST['bank_nama'] ?? ''));
        $bankRekening = trim((string) ($_POST['bank_rekening'] ?? ''));
        $bankAtasNama = trim((string) ($_POST['bank_atas_nama'] ?? ''));

        $semuaKosong = ($bankNama === '' && $bankRekening === '' && $bankAtasNama === '');
        if (!$semuaKosong) {
            if ($bankNama === '' || mb_strlen($bankNama) > 50) {
                $errorsRekening[] = 'Nama bank wajib diisi (maksimal 50 karakter, misal BRI, BCA, Mandiri, atau BPD DIY).';
            }
            $digitRek = preg_replace('/\D/', '', $bankRekening) ?? '';
            if ($bankRekening === '' || mb_strlen($bankRekening) > 40 || preg_match('/^[0-9\s\-]+$/', $bankRekening) !== 1 || strlen($digitRek) < 5) {
                $errorsRekening[] = 'Nomor rekening hanya boleh angka/spasi/strip dengan minimal 5 digit.';
            }
            if ($bankAtasNama === '' || mb_strlen($bankAtasNama) > 100) {
                $errorsRekening[] = 'Nama pemilik rekening (a.n.) wajib diisi (maksimal 100 karakter).';
            }
        }

        if (empty($errorsRekening)) {
            $stmtUp = $pdo->prepare(
                'INSERT INTO pengaturan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)'
            );
            foreach ([
                'bank_nama'      => $bankNama,
                'bank_rekening'  => $bankRekening,
                'bank_atas_nama' => $bankAtasNama,
            ] as $k => $v) {
                $stmtUp->execute([$k, $v]);
            }
            if ($semuaKosong) {
                set_flash('success', 'Rekening dikosongkan', 'Nomor rekening tidak lagi ditampilkan di form pemesanan.');
            } else {
                set_flash('success', 'Rekening transfer disimpan', 'Detail bank & m-Banking langsung tampil di halaman checkout dan pantau pesanan.');
            }
            header('Location: sandi.php?bagian=rekening');
            exit;
        }
    } elseif ($aksi === 'buat_kode_pemulihan') {
        $sandiVerif = (string) ($_POST['sandi_verifikasi_kode'] ?? '');
        if ($sandiVerif === '') {
            $errorsRecovery[] = 'Masukkan kata sandi saat ini untuk membuat kode pemulihan baru.';
        } else {
            $stmt = $pdo->prepare('SELECT password_hash FROM admin WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $hashLama = $stmt->fetchColumn();

            if (!is_string($hashLama) || !password_verify($sandiVerif, $hashLama)) {
                $errorsRecovery[] = 'Kata sandi saat ini tidak sesuai.';
            } else {
                $kodeBaru = buat_kode_pemulihan(3);
                $pdo->beginTransaction();
                try {
                    $pdo->prepare('DELETE FROM admin_recovery_code WHERE admin_id = ?')->execute([$adminId]);
                    $ins = $pdo->prepare('INSERT INTO admin_recovery_code (admin_id, code_hash) VALUES (?, ?)');
                    foreach ($kodeBaru as $k) {
                        $ins->execute([$adminId, password_hash(normalisasi_kode_pemulihan($k), PASSWORD_DEFAULT)]);
                    }
                    $pdo->commit();
                    $_SESSION['kode_pemulihan_baru'] = $kodeBaru;
                    set_flash('success', 'Kode pemulihan dibuat', 'Segera catat 3 kode darurat di bawah — hanya tampil sekali.');
                    header('Location: sandi.php?bagian=pemulihan');
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorsRecovery[] = 'Gagal membuat kode pemulihan. Silakan coba lagi.';
                }
            }
        }
    } elseif ($aksi === 'simpan_username') {
        $usernameBaru = strtolower(trim((string) ($_POST['username_baru'] ?? '')));
        $sandiVerif = (string) ($_POST['sandi_verifikasi_user'] ?? '');
        $errUser = validasi_username_admin($usernameBaru);
        if ($errUser !== null) {
            $errorsUsername[] = $errUser;
        }
        if ($sandiVerif === '') {
            $errorsUsername[] = 'Masukkan kata sandi saat ini untuk mengubah nama pengguna.';
        }

        if (empty($errorsUsername)) {
            $stmt = $pdo->prepare('SELECT username, password_hash FROM admin WHERE id = ? LIMIT 1');
            $stmt->execute([$adminId]);
            $rowAdm = $stmt->fetch();

            if (!$rowAdm || !password_verify($sandiVerif, (string) $rowAdm['password_hash'])) {
                $errorsUsername[] = 'Kata sandi saat ini tidak sesuai.';
            } elseif ($usernameBaru === strtolower((string) $rowAdm['username'])) {
                $errorsUsername[] = 'Nama pengguna baru sama dengan yang aktif saat ini.';
            } else {
                $cekDuplikat = $pdo->prepare('SELECT COUNT(*) FROM admin WHERE username = ? AND id <> ?');
                $cekDuplikat->execute([$usernameBaru, $adminId]);
                if ((int) $cekDuplikat->fetchColumn() > 0) {
                    $errorsUsername[] = 'Nama pengguna sudah digunakan akun lain.';
                } else {
                    $pdo->prepare('UPDATE admin SET username = ? WHERE id = ?')->execute([$usernameBaru, $adminId]);
                    $_SESSION['admin_user'] = $usernameBaru;
                    session_regenerate_id(true);
                    set_flash('success', 'Nama pengguna diperbarui', 'Gunakan nama pengguna "' . $usernameBaru . '" saat login berikutnya.');
                    header('Location: sandi.php?bagian=username');
                    exit;
                }
            }
        }
    } else {
        $sandiLama = (string) ($_POST['sandi_lama'] ?? '');
        $sandiBaru = (string) ($_POST['sandi_baru'] ?? '');
        $konfirmasi = (string) ($_POST['konfirmasi_sandi'] ?? '');

        if ($sandiLama === '' || $sandiBaru === '' || $konfirmasi === '') {
            $errorsSandi[] = 'Semua kolom kata sandi wajib diisi.';
        }
        $errKuat = validasi_sandi_kuat($sandiBaru);
        if ($sandiBaru !== '' && $errKuat !== null) {
            $errorsSandi[] = $errKuat;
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
                header('Location: sandi.php?bagian=sandi');
                exit;
            }
        }
    }
}

$stmtRec = $pdo->prepare('SELECT COUNT(*) AS sisa, MAX(dibuat_pada) AS terakhir FROM admin_recovery_code WHERE admin_id = ? AND dipakai_pada IS NULL');
$stmtRec->execute([$adminId]);
$infoRecovery = $stmtRec->fetch() ?: ['sisa' => 0, 'terakhir' => null];
$sisaKodeRecovery = (int) ($infoRecovery['sisa'] ?? 0);
$terakhirBuatKode = $infoRecovery['terakhir'] ?? null;

$kodePemulihanBaru = null;
if (!empty($_SESSION['kode_pemulihan_baru']) && is_array($_SESSION['kode_pemulihan_baru'])) {
    $kodePemulihanBaru = $_SESSION['kode_pemulihan_baru'];
    unset($_SESSION['kode_pemulihan_baru']);
}

$tarifCfg = ambil_tarif_ongkir($pdo);
$rekeningCfg = ambil_rekening_bank($pdo);
$flash = ambil_flash();
$csrf = csrf_token();
$halamanAktif = 'sandi';

$adminUserAktif = (string) ($_SESSION['admin_user'] ?? 'admin');
$adminNamaAktif = (string) ($_SESSION['admin_nama'] ?? 'Owner');
$tarifZona1 = (int) $tarifCfg['zona'][0]['tarif'];

$bagianSah = ['ongkir', 'rekening', 'pemulihan', 'username', 'sandi'];
$bagianParam = (string) ($_GET['bagian'] ?? '');
$mobileBukaDetail = false;

if (!empty($errorsOngkir)) {
    $bagianAktif = 'ongkir';
    $mobileBukaDetail = true;
} elseif (!empty($errorsRekening)) {
    $bagianAktif = 'rekening';
    $mobileBukaDetail = true;
} elseif (!empty($errorsRecovery) || $kodePemulihanBaru !== null) {
    $bagianAktif = 'pemulihan';
    $mobileBukaDetail = true;
} elseif (!empty($errorsUsername)) {
    $bagianAktif = 'username';
    $mobileBukaDetail = true;
} elseif (!empty($errorsSandi)) {
    $bagianAktif = 'sandi';
    $mobileBukaDetail = true;
} elseif (in_array($bagianParam, $bagianSah, true)) {
    $bagianAktif = $bagianParam;
    $mobileBukaDetail = true;
} else {
    $bagianAktif = 'ongkir';
}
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
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css', '../')) ?>">
  <style>
    .set-item {
      position: relative;
      display: flex;
      align-items: center;
      gap: 13px;
      width: 100%;
      padding: 13px 16px;
      text-align: left;
      background: #FFFFFF;
      transition: background-color 0.15s ease;
      cursor: pointer;
    }
    .set-item:hover {
      background: #F8FAFC;
    }
    @media (min-width: 768px) {
      .set-item.is-active {
        background: #FFF7ED;
      }
      .set-item.is-active::before {
        content: '';
        position: absolute;
        left: 0;
        top: 10px;
        bottom: 10px;
        width: 3px;
        border-radius: 0 3px 3px 0;
        background: #B83D12;
      }
    }
    .set-icon {
      width: 34px;
      height: 34px;
      border-radius: 10px;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      background: #F1F5F9;
      color: #475569;
      transition: background-color 0.15s ease, color 0.15s ease;
    }
    @media (min-width: 768px) {
      .set-item.is-active .set-icon {
        background: #FFEDD5;
        color: #B83D12;
      }
    }
  </style>
</head>
<body class="admin-body">

  <?php require __DIR__ . '/_nav.php'; ?>

  <main class="max-w-5xl mx-auto px-4 sm:px-6 py-6 sm:py-8">
    <div class="md:grid md:grid-cols-12 md:gap-7 md:items-start">

      <!-- Kolom Kiri (Daftar Menu Pengaturan bergaya Grouped Settings List) -->
      <aside id="panelDaftarPengaturan" class="md:col-span-5 space-y-5 <?= $mobileBukaDetail ? 'hidden md:block' : '' ?>">
        <div class="px-1">
          <h1 class="font-display text-[28px] sm:text-3xl font-semibold tracking-tight text-slate-900 leading-tight">Pengaturan</h1>
          <p class="text-xs text-slate-500 mt-1">
            <?= e($adminNamaAktif) ?> &middot; <span class="font-semibold text-slate-700">@<?= e($adminUserAktif) ?></span>
          </p>
        </div>

        <!-- Grup 1: Pengaturan Toko -->
        <div class="space-y-2">
          <p class="px-1 text-[11px] font-bold uppercase tracking-[0.13em] text-slate-400">Toko</p>
          <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs divide-y divide-slate-100 overflow-hidden">
            <button type="button" data-bagian="ongkir" onclick="pilihBagian('ongkir')"
                    class="set-item <?= $bagianAktif === 'ongkir' ? 'is-active' : '' ?>">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5a7 7 0 1 0-14 0C5 14.8 12 21 12 21Z"/><circle cx="12" cy="9.5" r="2.5"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Tarif Ongkir DIY</span>
              <span class="flex items-center gap-1 text-xs font-medium text-slate-400 shrink-0 tabular">
                <span><?= $tarifZona1 > 0 ? rupiah($tarifZona1) : 'Gratis' ?></span>
                <svg class="w-4 h-4 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </span>
            </button>

            <button type="button" data-bagian="rekening" onclick="pilihBagian('rekening')"
                    class="set-item <?= $bagianAktif === 'rekening' ? 'is-active' : '' ?>">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Rekening m-Banking</span>
              <span class="flex items-center gap-1 text-xs font-medium shrink-0 max-w-[110px] <?= $rekeningCfg['aktif'] ? 'text-slate-500' : 'text-amber-600' ?>">
                <span class="truncate"><?= $rekeningCfg['aktif'] ? e($rekeningCfg['bank']) : 'Belum diisi' ?></span>
                <svg class="w-4 h-4 text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </span>
            </button>
          </div>
        </div>

        <!-- Grup 2: Keamanan Akun -->
        <div class="space-y-2">
          <p class="px-1 text-[11px] font-bold uppercase tracking-[0.13em] text-slate-400">Akun</p>
          <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs divide-y divide-slate-100 overflow-hidden">
            <button type="button" data-bagian="pemulihan" onclick="pilihBagian('pemulihan')"
                    class="set-item <?= $bagianAktif === 'pemulihan' ? 'is-active' : '' ?>">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="m9 12 2 2 4-4"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Kode Pemulihan</span>
              <span class="flex items-center gap-1 text-xs font-semibold shrink-0 tabular <?= $sisaKodeRecovery > 0 ? 'text-emerald-600' : 'text-amber-600' ?>">
                <span><?= $sisaKodeRecovery > 0 ? $sisaKodeRecovery . ' aktif' : 'Belum' ?></span>
                <svg class="w-4 h-4 text-slate-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </span>
            </button>

            <button type="button" data-bagian="username" onclick="pilihBagian('username')"
                    class="set-item <?= $bagianAktif === 'username' ? 'is-active' : '' ?>">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Nama Pengguna</span>
              <span class="flex items-center gap-1 text-xs font-medium text-slate-400 shrink-0 max-w-[100px]">
                <span class="truncate"><?= e($adminUserAktif) ?></span>
                <svg class="w-4 h-4 text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </span>
            </button>

            <button type="button" data-bagian="sandi" onclick="pilihBagian('sandi')"
                    class="set-item <?= $bagianAktif === 'sandi' ? 'is-active' : '' ?>">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Kata Sandi</span>
              <svg class="w-4 h-4 text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </button>
          </div>
        </div>

        <!-- Grup 3: Lainnya -->
        <div class="space-y-2">
          <p class="px-1 text-[11px] font-bold uppercase tracking-[0.13em] text-slate-400">Lainnya</p>
          <div class="bg-white rounded-2xl border border-slate-200/90 shadow-2xs divide-y divide-slate-100 overflow-hidden">
            <a href="backup.php" class="set-item">
              <span class="set-icon">
                <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
              </span>
              <span class="min-w-0 flex-1 text-sm font-semibold text-slate-900 truncate">Backup Database SQL</span>
              <svg class="w-4 h-4 text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
            </a>

            <form method="POST" action="../logout.php" class="block">
              <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
              <button type="submit" class="set-item">
                <span class="set-icon !bg-rose-50 !text-rose-600">
                  <svg class="w-[17px] h-[17px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                </span>
                <span class="min-w-0 flex-1 text-sm font-semibold text-rose-600 truncate">Keluar Panel Owner</span>
                <svg class="w-4 h-4 text-slate-300 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 18 6-6-6-6"/></svg>
              </button>
            </form>
          </div>
        </div>
      </aside>

      <!-- Kolom Kanan (Panel Detail Pengaturan) -->
      <div id="panelDetailPengaturan" class="md:col-span-7 <?= $mobileBukaDetail ? '' : 'hidden md:block' ?>">
        <button type="button" onclick="kembaliKeDaftar()"
                class="md:hidden inline-flex items-center gap-1 mb-4 text-sm font-semibold text-[#B83D12] hover:text-[#962F0B] cursor-pointer">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
          <span>Pengaturan</span>
        </button>

        <!-- Detail 1: Tarif Estimasi Ongkir -->
        <section id="detail-ongkir" class="detail-pengaturan bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 sm:p-7 <?= $bagianAktif === 'ongkir' ? '' : 'hidden' ?>">
          <h2 class="font-display text-xl font-semibold text-slate-900 pb-4 mb-5 border-b border-slate-100">Tarif Ongkir DIY</h2>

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

            <p class="mt-3 text-xs text-slate-400">Isi 0 jika gratis ongkir.</p>

            <div class="form-actions flex justify-end">
              <button type="submit" class="btn btn-brand w-full sm:w-auto">Simpan</button>
            </div>
          </form>
        </section>

        <!-- Detail 1b: Rekening Transfer Bank / m-Banking -->
        <section id="detail-rekening" class="detail-pengaturan bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 sm:p-7 <?= $bagianAktif === 'rekening' ? '' : 'hidden' ?>">
          <div class="flex items-center justify-between gap-3 pb-4 mb-5 border-b border-slate-100">
            <h2 class="font-display text-xl font-semibold text-slate-900">Rekening m-Banking</h2>
            <span class="badge <?= $rekeningCfg['aktif'] ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' ?>">
              <?= $rekeningCfg['aktif'] ? 'Aktif' : 'Belum diisi' ?>
            </span>
          </div>

          <?php if (!empty($errorsRekening)): ?>
            <div class="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
              <?php foreach ($errorsRekening as $err): ?>
                <p>&bull; <?= e($err) ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="sandi.php">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="aksi" value="simpan_rekening">

            <div class="field-stack">
              <div class="field-group">
                <label for="bank_nama" class="field-label">Nama Bank</label>
                <input type="text" id="bank_nama" name="bank_nama" maxlength="50"
                       value="<?= e((string) ($_POST['bank_nama'] ?? $rekeningCfg['bank'])) ?>"
                       placeholder="BRI / BCA / Mandiri / BPD DIY" class="ui-input">
              </div>

              <div class="field-group">
                <label for="bank_rekening" class="field-label">Nomor Rekening</label>
                <input type="text" id="bank_rekening" name="bank_rekening" inputmode="numeric" maxlength="40"
                       value="<?= e((string) ($_POST['bank_rekening'] ?? $rekeningCfg['rekening'])) ?>"
                       placeholder="0123 4567 8901 234" class="ui-input font-mono tabular">
              </div>

              <div class="field-group">
                <label for="bank_atas_nama" class="field-label">Atas Nama</label>
                <input type="text" id="bank_atas_nama" name="bank_atas_nama" maxlength="100"
                       value="<?= e((string) ($_POST['bank_atas_nama'] ?? $rekeningCfg['atas_nama'])) ?>"
                       placeholder="Darno / Rumah Gerabah Darno Production" class="ui-input">
                <p class="field-hint">Kosongkan semua kolom untuk menyembunyikan rekening.</p>
              </div>
            </div>

            <div class="form-actions flex justify-end">
              <button type="submit" class="btn btn-brand w-full sm:w-auto">Simpan</button>
            </div>
          </form>
        </section>

        <!-- Detail 2: Kode Pemulihan Darurat -->
        <section id="detail-pemulihan" class="detail-pengaturan bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 sm:p-7 <?= $bagianAktif === 'pemulihan' ? '' : 'hidden' ?>">
          <div class="flex items-center justify-between gap-3 pb-4 mb-5 border-b border-slate-100">
            <h2 class="font-display text-xl font-semibold text-slate-900">Kode Pemulihan</h2>
            <span class="badge tabular <?= $sisaKodeRecovery > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-800' ?>">
              <?= $sisaKodeRecovery > 0 ? $sisaKodeRecovery . ' aktif' : 'Belum dibuat' ?>
            </span>
          </div>

          <?php if ($kodePemulihanBaru !== null): ?>
            <div class="mb-5 p-4 rounded-2xl bg-amber-50 border border-amber-300 space-y-3">
              <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-xs font-bold text-amber-950">Catat sekarang — tampil sekali</p>
                <button type="button" onclick="salinSemuaKode()" class="btn btn-outline btn-sm px-2.5 py-1 text-xs">
                  Salin Semua
                </button>
              </div>
              <div class="grid sm:grid-cols-3 gap-2">
                <?php foreach ($kodePemulihanBaru as $idxKode => $kodeTeks): ?>
                  <div class="p-2.5 rounded-xl bg-white border border-amber-200 text-center">
                    <p class="font-mono text-xs sm:text-[13px] font-bold text-slate-900 tracking-wider select-all"><?= e($kodeTeks) ?></p>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          <?php elseif ($sisaKodeRecovery > 0 && $terakhirBuatKode): ?>
            <p class="mb-5 text-xs text-slate-500">
              Terakhir dibuat <?= e(date('d M Y, H:i', strtotime((string) $terakhirBuatKode))) ?> &middot; dipakai sekali di <code class="text-slate-700">lupa-sandi.php</code>.
            </p>
          <?php else: ?>
            <p class="mb-5 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2.5">
              Belum ada kode aktif. Buat 3 kode cadangan untuk reset sandi.
            </p>
          <?php endif; ?>

          <?php if (!empty($errorsRecovery)): ?>
            <div class="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
              <?php foreach ($errorsRecovery as $err): ?>
                <p>&bull; <?= e($err) ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="sandi.php" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="aksi" value="buat_kode_pemulihan">

            <div class="field-group">
              <label for="sandi_verifikasi_kode" class="field-label">Kata Sandi Saat Ini</label>
              <input type="password" id="sandi_verifikasi_kode" name="sandi_verifikasi_kode" autocomplete="current-password" required
                     placeholder="Masukkan sandi saat ini" class="ui-input">
              <?php if ($sisaKodeRecovery > 0): ?>
                <p class="field-hint">Kode lama otomatis hangus.</p>
              <?php endif; ?>
            </div>

            <div class="flex justify-end">
              <button type="submit" class="btn btn-brand w-full sm:w-auto">
                <?= $sisaKodeRecovery > 0 ? 'Buat Ulang Kode' : 'Buat 3 Kode' ?>
              </button>
            </div>
          </form>
        </section>

        <!-- Detail 3: Ubah Nama Pengguna -->
        <section id="detail-username" class="detail-pengaturan bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 sm:p-7 <?= $bagianAktif === 'username' ? '' : 'hidden' ?>">
          <h2 class="font-display text-xl font-semibold text-slate-900 pb-4 mb-5 border-b border-slate-100">Nama Pengguna</h2>

          <?php if (!empty($errorsUsername)): ?>
            <div class="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
              <?php foreach ($errorsUsername as $err): ?>
                <p>&bull; <?= e($err) ?></p>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" action="sandi.php">
            <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
            <input type="hidden" name="aksi" value="simpan_username">

            <div class="field-stack">
              <div class="field-group">
                <label for="username_baru" class="field-label">Username Baru</label>
                <input type="text" id="username_baru" name="username_baru" autocomplete="username" required
                       minlength="4" maxlength="32" pattern="[a-z0-9._-]{4,32}"
                       value="<?= e((string) ($_POST['username_baru'] ?? $adminUserAktif)) ?>"
                       placeholder="owner.darno" class="ui-input">
                <p class="field-hint">4–32 karakter (a–z, 0–9, . _ -).</p>
              </div>
              <div class="field-group">
                <label for="sandi_verifikasi_user" class="field-label">Kata Sandi Saat Ini</label>
                <input type="password" id="sandi_verifikasi_user" name="sandi_verifikasi_user" autocomplete="current-password" required
                       placeholder="Masukkan sandi saat ini" class="ui-input">
              </div>
            </div>

            <div class="form-actions flex justify-end">
              <button type="submit" class="btn btn-dark w-full sm:w-auto">Simpan</button>
            </div>
          </form>
        </section>

        <!-- Detail 4: Ganti Kata Sandi Admin -->
        <section id="detail-sandi" class="detail-pengaturan bg-white rounded-2xl border border-slate-200/90 shadow-2xs p-5 sm:p-7 <?= $bagianAktif === 'sandi' ? '' : 'hidden' ?>">
          <h2 class="font-display text-xl font-semibold text-slate-900 pb-4 mb-5 border-b border-slate-100">Kata Sandi</h2>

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
                       placeholder="Sandi saat ini" class="ui-input">
              </div>

              <div class="field-group">
                <label for="sandi_baru" class="field-label">Kata Sandi Baru</label>
                <input type="password" id="sandi_baru" name="sandi_baru" autocomplete="new-password" minlength="8" required
                       placeholder="Min. 8 karakter (huruf & angka)" class="ui-input">
              </div>

              <div class="field-group">
                <label for="konfirmasi_sandi" class="field-label">Ulangi Kata Sandi Baru</label>
                <input type="password" id="konfirmasi_sandi" name="konfirmasi_sandi" autocomplete="new-password" minlength="8" required
                       placeholder="Ulangi sandi baru" class="ui-input">
              </div>

              <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-600 cursor-pointer w-fit">
                <input type="checkbox" onchange="toggleSemuaSandi(this.checked)">
                <span>Tampilkan sandi</span>
              </label>
            </div>

            <div class="form-actions flex justify-end">
              <button type="submit" class="btn btn-dark w-full sm:w-auto">Simpan</button>
            </div>
          </form>
        </section>
      </div>

    </div>
  </main>

  <script>
    function pilihBagian(kunci) {
      document.querySelectorAll('.detail-pengaturan').forEach((sec) => {
        sec.classList.toggle('hidden', sec.id !== 'detail-' + kunci);
      });
      document.querySelectorAll('.set-item[data-bagian]').forEach((btn) => {
        btn.classList.toggle('is-active', btn.dataset.bagian === kunci);
      });

      // Pada mobile (< md), pindah dari daftar ke layar detail seperti iOS Settings
      const daftar = document.getElementById('panelDaftarPengaturan');
      const detail = document.getElementById('panelDetailPengaturan');
      daftar.classList.add('hidden', 'md:block');
      detail.classList.remove('hidden');
      window.scrollTo({ top: 0, behavior: 'instant' });

      if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.set('bagian', kunci);
        window.history.replaceState({}, '', url.toString());
      }
    }

    function kembaliKeDaftar() {
      const daftar = document.getElementById('panelDaftarPengaturan');
      const detail = document.getElementById('panelDetailPengaturan');
      daftar.classList.remove('hidden');
      detail.classList.add('hidden', 'md:block');
      window.scrollTo({ top: 0, behavior: 'instant' });

      if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.delete('bagian');
        window.history.replaceState({}, '', url.toString());
      }
    }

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

    const daftarKodeBaru = <?= json_encode($kodePemulihanBaru ?? []) ?>;
    function salinSemuaKode() {
      if (!Array.isArray(daftarKodeBaru) || daftarKodeBaru.length === 0) return;
      const teks = 'Kode Pemulihan Darurat — <?= e(UMKM_NAMA) ?>\n'
        + 'Akun: <?= e($adminUserAktif) ?>\n\n'
        + daftarKodeBaru.map((k, i) => (i + 1) + '. ' + k).join('\n');
      if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(teks).then(() => {
          if (typeof Swal !== 'undefined') {
            Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 2400, icon: 'success', title: '3 kode pemulihan disalin' });
          }
        });
      }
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
