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

    if ($aksi === 'toggle_sold') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT nama, is_sold FROM produk WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                $statusBaru = (int) ($row['is_sold'] ?? 0) === 1 ? 0 : 1;
                $pdo->prepare('UPDATE produk SET is_sold = ? WHERE id = ?')->execute([$statusBaru, $id]);
                if ($statusBaru === 1) {
                    set_flash('success', 'Ditandai SOLD', $row['nama'] . ' kini bertanda SOLD di katalog (data stok tetap aman).');
                } else {
                    set_flash('success', 'Status SOLD dibuka', $row['nama'] . ' kembali tersedia untuk dipesan.');
                }
            }
        }
        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'toggle_arsip') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT nama, aktif FROM produk WHERE id = ? LIMIT 1');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                $aktifBaru = (int) ($row['aktif'] ?? 1) === 1 ? 0 : 1;
                $pdo->prepare('UPDATE produk SET aktif = ? WHERE id = ?')->execute([$aktifBaru, $id]);
                if ($aktifBaru === 0) {
                    set_flash('success', 'Produk diarsipkan', $row['nama'] . ' disembunyikan dari katalog publik dan bisa diaktifkan lagi kapan saja.');
                } else {
                    set_flash('success', 'Produk diaktifkan kembali', $row['nama'] . ' kini tampil lagi di katalog publik.');
                }
            }
        }
        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'ubah_stok') {
        $id = (int) ($_POST['id'] ?? 0);
        $stokBaru = max(0, (int) ($_POST['stok'] ?? 0));
        if ($id > 0) {
            $cekVar = $pdo->prepare('SELECT COUNT(*) FROM produk_varian WHERE produk_id = ?');
            $cekVar->execute([$id]);
            if ((int) $cekVar->fetchColumn() > 0) {
                set_flash('info', 'Produk punya pilihan ukuran', 'Atur stok per ukuran melalui tombol Edit produk.');
            } else {
                $pdo->prepare("UPDATE produk SET stok = ? WHERE id = ? AND kategori = 'tersedia'")->execute([$stokBaru, $id]);
                set_flash('success', 'Stok diperbarui', 'Stok produk kini ' . $stokBaru . '.');
            }
        }
        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'simpan_produk') {
        $id = (int) ($_POST['id'] ?? 0);
        $nama = trim((string) ($_POST['nama'] ?? ''));
        $kategori = ($_POST['kategori'] ?? 'tersedia') === 'custom' ? 'custom' : 'tersedia';
        $harga = max(0, (int) (preg_replace('/[^0-9]/', '', (string) ($_POST['harga'] ?? '0')) ?? '0'));
        $satuan = trim((string) ($_POST['satuan'] ?? 'pcs')) ?: 'pcs';
        $stok = $kategori === 'custom' ? 0 : max(0, (int) ($_POST['stok'] ?? 0));
        $tinggiCm = mb_substr(trim((string) ($_POST['tinggi_cm'] ?? '')), 0, 30);
        $diameterCm = mb_substr(trim((string) ($_POST['diameter_cm'] ?? '')), 0, 30);
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        $isSold = isset($_POST['is_sold']) ? 1 : 0;

        if (mb_strlen($nama) < 2 || mb_strlen($deskripsi) < 5) {
            set_flash('error', 'Data belum lengkap', 'Nama produk dan deskripsi wajib diisi.');
            header('Location: produk.php');
            exit;
        }

        // Parse opsi ukuran (varian) bila ditambahkan
        $vIds = is_array($_POST['varian_id'] ?? null) ? $_POST['varian_id'] : [];
        $vDiams = is_array($_POST['varian_diameter'] ?? null) ? $_POST['varian_diameter'] : [];
        $vTinggis = is_array($_POST['varian_tinggi'] ?? null) ? $_POST['varian_tinggi'] : [];
        $vHargas = is_array($_POST['varian_harga'] ?? null) ? $_POST['varian_harga'] : [];
        $vStoks = is_array($_POST['varian_stok'] ?? null) ? $_POST['varian_stok'] : [];
        $jumlahBarisVar = min(25, max(count($vIds), count($vDiams), count($vTinggis), count($vHargas), count($vStoks)));

        $varianInput = [];
        for ($i = 0; $i < $jumlahBarisVar; $i++) {
            $vId = max(0, (int) ($vIds[$i] ?? 0));
            $vDiam = mb_substr(trim((string) ($vDiams[$i] ?? '')), 0, 30);
            $vTinggi = mb_substr(trim((string) ($vTinggis[$i] ?? '')), 0, 30);
            $vHargaRaw = trim((string) ($vHargas[$i] ?? ''));
            $vHarga = max(0, (int) (preg_replace('/[^0-9]/', '', $vHargaRaw) ?? '0'));
            $vStokRaw = trim((string) ($vStoks[$i] ?? ''));
            $vStok = $kategori === 'custom' ? 0 : max(0, (int) $vStokRaw);

            if ($vDiam === '' && $vTinggi === '' && $vHargaRaw === '') {
                continue;
            }
            $vLabel = format_label_varian($vDiam, $vTinggi);
            if ($vLabel === '') {
                set_flash('error', 'Ukuran varian belum lengkap', 'Isi Diameter atau Tinggi pada setiap pilihan ukuran yang ditambahkan.');
                header('Location: produk.php');
                exit;
            }
            $varianInput[] = [
                'id'          => $vId,
                'label'       => $vLabel,
                'tinggi_cm'   => $vTinggi,
                'diameter_cm' => $vDiam,
                'harga'       => $vHarga,
                'stok'        => $vStok,
            ];
        }

        if (!empty($varianInput)) {
            $ringkasVar = ringkas_varian_produk($varianInput);
            $harga = $ringkasVar['harga_min'];
            $stok = $kategori === 'custom' ? 0 : $ringkasVar['stok_total'];
            $tinggiCm = $ringkasVar['ringkasan_tinggi'];
            $diameterCm = $ringkasVar['ringkasan_diameter'];
        }

        $upload = simpan_foto_upload($_FILES['foto'] ?? []);
        if (!$upload['ok']) {
            set_flash('error', 'Upload gagal', (string) $upload['error']);
            header('Location: produk.php');
            exit;
        }

        // Proses foto tambahan galeri (maks. 4 foto tambahan + 1 foto utama = maks. 5 foto/produk)
        $hapusGaleriIds = array_values(array_unique(array_filter(
            array_map('intval', is_array($_POST['hapus_foto_galeri'] ?? null) ? $_POST['hapus_foto_galeri'] : []),
            static fn(int $x): bool => $x > 0
        )));
        $jumlahGaleriSisa = 0;
        if ($id > 0) {
            $stmtCurGal = $pdo->prepare('SELECT id FROM produk_foto WHERE produk_id = ?');
            $stmtCurGal->execute([$id]);
            $idsCurGal = array_map('intval', $stmtCurGal->fetchAll(PDO::FETCH_COLUMN));
            $jumlahGaleriSisa = count(array_diff($idsCurGal, $hapusGaleriIds));
        }
        $sisaSlotGaleri = max(0, 4 - $jumlahGaleriSisa);
        $fileGaleriList = normalisasi_multi_upload($_FILES['foto_galeri'] ?? []);
        $galeriBaruPaths = [];
        foreach (array_slice($fileGaleriList, 0, $sisaSlotGaleri) as $fileSatu) {
            $upGal = simpan_foto_upload($fileSatu, 'galeri');
            if (!$upGal['ok']) {
                if ($upload['path']) {
                    $pDel = dirname(__DIR__) . '/' . $upload['path'];
                    if (is_file($pDel)) @unlink($pDel);
                }
                foreach ($galeriBaruPaths as $gp) {
                    $pDel = dirname(__DIR__) . '/' . $gp;
                    if (is_file($pDel)) @unlink($pDel);
                }
                set_flash('error', 'Upload galeri gagal', (string) $upGal['error']);
                header('Location: produk.php');
                exit;
            }
            if ($upGal['path'] !== null) {
                $galeriBaruPaths[] = $upGal['path'];
            }
        }

        $fotoLamaUntukHapus = null;
        $galeriLamaUntukHapus = [];
        $pdo->beginTransaction();
        try {
            if ($id > 0) {
                $stmtLama = $pdo->prepare('SELECT foto FROM produk WHERE id = ?');
                $stmtLama->execute([$id]);
                $fotoLama = $stmtLama->fetchColumn();
                $fotoBaru = $upload['path'] ?: ($fotoLama ?: null);

                $pdo->prepare('UPDATE produk SET nama = ?, kategori = ?, harga = ?, satuan = ?, stok = ?, tinggi_cm = ?, lebar_cm = NULL, diameter_cm = ?, deskripsi = ?, foto = ?, aktif = ?, is_sold = ? WHERE id = ?')
                    ->execute([
                        $nama, $kategori, $harga, $satuan, $stok,
                        $tinggiCm !== '' ? $tinggiCm : null,
                        $diameterCm !== '' ? $diameterCm : null,
                        $deskripsi, $fotoBaru, $aktif, $isSold, $id,
                    ]);
                $produkIdAktif = $id;
                if ($upload['path'] && is_string($fotoLama) && str_starts_with($fotoLama, 'uploads/')) {
                    $fotoLamaUntukHapus = $fotoLama;
                }
            } else {
                $fotoDefault = $kategori === 'custom' ? 'assets/img/tungku-pizza.jpg' : 'assets/img/vas-klasik.jpg';
                $pdo->prepare('INSERT INTO produk (nama, kategori, harga, satuan, stok, tinggi_cm, lebar_cm, diameter_cm, deskripsi, foto, aktif, is_sold) VALUES (?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)')
                    ->execute([
                        $nama, $kategori, $harga, $satuan, $stok,
                        $tinggiCm !== '' ? $tinggiCm : null,
                        $diameterCm !== '' ? $diameterCm : null,
                        $deskripsi, $upload['path'] ?: $fotoDefault, $aktif, $isSold,
                    ]);
                $produkIdAktif = (int) $pdo->lastInsertId();
            }

            // Sinkronkan produk_foto (hapus foto galeri yang dipilih & simpan foto tambahan baru)
            if ($id > 0 && !empty($hapusGaleriIds)) {
                $phDel = implode(',', array_fill(0, count($hapusGaleriIds), '?'));
                $stmtPaths = $pdo->prepare("SELECT path FROM produk_foto WHERE produk_id = ? AND id IN ({$phDel})");
                $stmtPaths->execute(array_merge([$produkIdAktif], $hapusGaleriIds));
                foreach ($stmtPaths->fetchAll(PDO::FETCH_COLUMN) as $oldGalPath) {
                    if (is_string($oldGalPath) && str_starts_with($oldGalPath, 'uploads/')) {
                        $galeriLamaUntukHapus[] = $oldGalPath;
                    }
                }
                $pdo->prepare("DELETE FROM produk_foto WHERE produk_id = ? AND id IN ({$phDel})")
                    ->execute(array_merge([$produkIdAktif], $hapusGaleriIds));
            }
            if (!empty($galeriBaruPaths)) {
                $stmtMaxUrut = $pdo->prepare('SELECT COALESCE(MAX(urutan), -1) FROM produk_foto WHERE produk_id = ?');
                $stmtMaxUrut->execute([$produkIdAktif]);
                $urutMulai = (int) $stmtMaxUrut->fetchColumn() + 1;
                $stmtInsGal = $pdo->prepare('INSERT INTO produk_foto (produk_id, path, urutan) VALUES (?, ?, ?)');
                foreach ($galeriBaruPaths as $idxG => $gPath) {
                    $stmtInsGal->execute([$produkIdAktif, $gPath, $urutMulai + $idxG]);
                }
            }

            // Sinkronkan produk_varian sambil mempertahankan ID varian lama agar pesanan lama tetap terhubung
            $stmtExist = $pdo->prepare('SELECT id FROM produk_varian WHERE produk_id = ?');
            $stmtExist->execute([$produkIdAktif]);
            $existingIds = array_map('intval', $stmtExist->fetchAll(PDO::FETCH_COLUMN));
            $keepIds = [];

            $stmtUpdVar = $pdo->prepare('UPDATE produk_varian SET label = ?, tinggi_cm = ?, diameter_cm = ?, harga = ?, stok = ?, urutan = ? WHERE id = ? AND produk_id = ?');
            $stmtInsVar = $pdo->prepare('INSERT INTO produk_varian (produk_id, label, tinggi_cm, diameter_cm, harga, stok, urutan) VALUES (?, ?, ?, ?, ?, ?, ?)');

            foreach ($varianInput as $idxVar => $v) {
                if ($v['id'] > 0 && in_array($v['id'], $existingIds, true)) {
                    $stmtUpdVar->execute([
                        $v['label'],
                        $v['tinggi_cm'] !== '' ? $v['tinggi_cm'] : null,
                        $v['diameter_cm'] !== '' ? $v['diameter_cm'] : null,
                        $v['harga'],
                        $v['stok'],
                        $idxVar,
                        $v['id'],
                        $produkIdAktif,
                    ]);
                    $keepIds[] = $v['id'];
                } else {
                    $stmtInsVar->execute([
                        $produkIdAktif,
                        $v['label'],
                        $v['tinggi_cm'] !== '' ? $v['tinggi_cm'] : null,
                        $v['diameter_cm'] !== '' ? $v['diameter_cm'] : null,
                        $v['harga'],
                        $v['stok'],
                        $idxVar,
                    ]);
                    $keepIds[] = (int) $pdo->lastInsertId();
                }
            }

            if (empty($keepIds)) {
                $pdo->prepare('DELETE FROM produk_varian WHERE produk_id = ?')->execute([$produkIdAktif]);
            } else {
                $ph = implode(',', array_fill(0, count($keepIds), '?'));
                $pdo->prepare("DELETE FROM produk_varian WHERE produk_id = ? AND id NOT IN ({$ph})")
                    ->execute(array_merge([$produkIdAktif], $keepIds));
            }

            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($upload['path']) {
                $pathBaru = dirname(__DIR__) . '/' . $upload['path'];
                if (is_file($pathBaru)) @unlink($pathBaru);
            }
            foreach ($galeriBaruPaths as $gp) {
                $pDel = dirname(__DIR__) . '/' . $gp;
                if (is_file($pDel)) @unlink($pDel);
            }
            set_flash('error', 'Gagal menyimpan produk', 'Terjadi kesalahan saat menyimpan data produk, galeri foto, & opsi ukuran.');
            header('Location: produk.php');
            exit;
        }

        if ($fotoLamaUntukHapus !== null) {
            $pathLama = dirname(__DIR__) . '/' . $fotoLamaUntukHapus;
            if (is_file($pathLama)) @unlink($pathLama);
        }
        foreach ($galeriLamaUntukHapus as $gpLama) {
            $pathGalLama = dirname(__DIR__) . '/' . $gpLama;
            if (is_file($pathGalLama)) @unlink($pathGalLama);
        }

        if ($id > 0) {
            set_flash('success', 'Produk diperbarui', $nama . ' berhasil disimpan.');
        } else {
            set_flash('success', 'Produk ditambahkan', $nama . ' tampil di katalog.');
        }

        header('Location: produk.php');
        exit;
    }

    if ($aksi === 'hapus_produk') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $pdo->prepare('SELECT foto FROM produk WHERE id = ?');
            $stmt->execute([$id]);
            $foto = $stmt->fetchColumn();
            $stmtGalDel = $pdo->prepare('SELECT path FROM produk_foto WHERE produk_id = ?');
            $stmtGalDel->execute([$id]);
            $galPathsDel = $stmtGalDel->fetchAll(PDO::FETCH_COLUMN);
            $pdo->prepare('DELETE FROM produk WHERE id = ?')->execute([$id]);
            if (is_string($foto) && str_starts_with($foto, 'uploads/')) {
                $file = dirname(__DIR__) . '/' . $foto;
                if (is_file($file)) @unlink($file);
            }
            foreach ($galPathsDel as $gp) {
                if (is_string($gp) && str_starts_with($gp, 'uploads/')) {
                    $fileGal = dirname(__DIR__) . '/' . $gp;
                    if (is_file($fileGal)) @unlink($fileGal);
                }
            }
            set_flash('success', 'Produk dihapus', 'Produk telah dihapus dari katalog.');
        }
        header('Location: produk.php');
        exit;
    }
}

$daftarProduk = $pdo->query('SELECT * FROM produk ORDER BY kategori ASC, id DESC')->fetchAll();
$produkIdsSemua = array_map(static fn(array $r): int => (int) $r['id'], $daftarProduk);
$varianMap = ambil_varian_produk_map($pdo, $produkIdsSemua);
$galeriMap = ambil_galeri_produk_map($pdo, $produkIdsSemua);
$jmlAktif = 0;
$jmlSold = 0;
$jmlArsip = 0;
foreach ($daftarProduk as $rowP) {
    if ((int) ($rowP['aktif'] ?? 1) === 0) {
        $jmlArsip++;
    } elseif ((int) ($rowP['is_sold'] ?? 0) === 1) {
        $jmlSold++;
    } else {
        $jmlAktif++;
    }
}
$flash = ambil_flash();
$csrf = csrf_token();
$halamanAktif = 'produk';
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Produk — <?= e(UMKM_NAMA) ?></title>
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
        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Katalog Produk</h1>
        <span class="badge bg-slate-200/70 text-slate-700 tabular"><?= count($daftarProduk) ?></span>
      </div>

      <div class="w-full sm:w-auto flex flex-wrap items-center gap-2.5">
        <div class="relative flex-1 sm:flex-none min-w-[160px]">
          <input type="search" id="cariProduk" oninput="filterProduk()" placeholder="Cari produk..." class="ui-input-sm ui-input-search w-full sm:w-auto">
          <svg class="w-4 h-4 text-slate-400 absolute left-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        </div>

        <button type="button" onclick="bukaModalProduk()" class="btn btn-brand btn-sm shrink-0">
          <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
          <span>Tambah Produk</span>
        </button>
      </div>
    </div>

    <!-- Filter Status Katalog -->
    <div class="flex flex-wrap items-center gap-1 p-1 rounded-xl bg-slate-100 border border-slate-200/80 w-full sm:w-fit">
      <button type="button" onclick="pilihStatusProduk('semua', this)" class="tab-status-prod seg-btn active flex-1 sm:flex-none tabular">
        Semua <span class="text-[11px] opacity-65">(<?= count($daftarProduk) ?>)</span>
      </button>
      <button type="button" onclick="pilihStatusProduk('aktif', this)" class="tab-status-prod seg-btn flex-1 sm:flex-none tabular">
        Aktif <span class="text-[11px] opacity-65">(<?= $jmlAktif ?>)</span>
      </button>
      <button type="button" onclick="pilihStatusProduk('sold', this)" class="tab-status-prod seg-btn flex-1 sm:flex-none tabular">
        Sold <span class="text-[11px] opacity-65">(<?= $jmlSold ?>)</span>
      </button>
      <button type="button" onclick="pilihStatusProduk('arsip', this)" class="tab-status-prod seg-btn flex-1 sm:flex-none tabular">
        Arsip <span class="text-[11px] opacity-65">(<?= $jmlArsip ?>)</span>
      </button>
    </div>

    <div id="gridProdukAdmin" class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
      <?php foreach ($daftarProduk as $p): ?>
        <?php
          $foto = path_foto_aman($p['foto']);
          $isCustom = $p['kategori'] === 'custom';
          $isAktif = (int) ($p['aktif'] ?? 1) === 1;
          $isSold = (int) ($p['is_sold'] ?? 0) === 1;
          $statusKartu = !$isAktif ? 'arsip' : ($isSold ? 'sold' : 'aktif');
          $varianProduk = $varianMap[(int) $p['id']] ?? [];
          $galeriProduk = $galeriMap[(int) $p['id']] ?? [];
          $totalFotoKartu = 1 + count($galeriProduk);
          $ringkasVarian = ringkas_varian_produk($varianProduk);
          $punyaVarian = $ringkasVarian['punya_varian'];
          $stokVal = $punyaVarian ? $ringkasVarian['stok_total'] : (int) ($p['stok'] ?? 0);
          $dimensiTeks = $punyaVarian ? $ringkasVarian['ringkasan_ukuran'] : format_dimensi_produk($p);
          $hargaTampil = 'Sesuai desain';
          if ($punyaVarian && $ringkasVarian['harga_min'] > 0) {
              $hargaTampil = $ringkasVarian['harga_max'] > $ringkasVarian['harga_min']
                  ? rupiah($ringkasVarian['harga_min']) . ' – ' . rupiah($ringkasVarian['harga_max'])
                  : rupiah($ringkasVarian['harga_min']);
          } elseif ((int) $p['harga'] > 0) {
              $hargaTampil = rupiah($p['harga']);
          }
          $payloadEdit = json_encode([
              'id'          => (int) $p['id'],
              'nama'        => $p['nama'],
              'kategori'    => $p['kategori'],
              'harga'       => (int) $p['harga'],
              'satuan'      => $p['satuan'],
              'stok'        => $stokVal,
              'tinggi_cm'   => (string) ($p['tinggi_cm'] ?? ''),
              'diameter_cm' => (string) ($p['diameter_cm'] ?? ''),
              'deskripsi'   => $p['deskripsi'],
              'foto'        => '../' . $foto,
              'galeri'      => array_map(static fn(array $g): array => ['id' => $g['id'], 'url' => '../' . $g['path']], $galeriProduk),
              'aktif'       => $isAktif ? 1 : 0,
              'is_sold'     => $isSold ? 1 : 0,
              'varian'      => $varianProduk,
          ], JSON_HEX_APOS | JSON_HEX_QUOT);
        ?>
        <article class="card-prod ui-card ui-card-hover flex flex-col relative <?= !$isAktif ? 'opacity-75' : '' ?>"
                 data-status="<?= e($statusKartu) ?>"
                 data-cari="<?= e(mb_strtolower($p['nama'] . ' ' . $p['kategori'] . ' ' . $dimensiTeks . ' ' . $statusKartu)) ?>">
          <div class="photo-frame is-loading aspect-square relative rounded-t-[15px]">
            <img src="../<?= e($foto) ?>" alt="<?= e($p['nama']) ?>" loading="lazy" decoding="async"
                 onload="this.parentElement?.classList.remove('is-loading')"
                 onerror="this.parentElement?.classList.remove('is-loading')"
                 class="w-full h-full object-cover <?= ($isSold || !$isAktif) ? 'grayscale-[45%]' : '' ?>">

            <?php if (!$isAktif): ?>
              <span class="badge absolute top-2 left-2 px-2 py-0.5 text-[10px] bg-slate-800/90 text-white">Arsip</span>
            <?php elseif ($isCustom): ?>
              <span class="badge absolute top-2 left-2 px-2 py-0.5 text-[10px] bg-slate-900/80 text-white">Custom</span>
            <?php endif; ?>

            <?php if ($isSold): ?>
              <span class="badge absolute top-2 right-2 px-2 py-0.5 text-[10px] bg-slate-900 text-white tracking-wider">SOLD</span>
            <?php elseif (!$isCustom): ?>
              <?php if ($stokVal <= 0): ?>
                <span class="badge absolute top-2 right-2 px-2 py-0.5 text-[10px] bg-rose-600 text-white">Habis</span>
              <?php elseif ($stokVal <= 5): ?>
                <span class="badge absolute top-2 right-2 px-2 py-0.5 text-[10px] bg-amber-500 text-white tabular">Sisa <?= $stokVal ?></span>
              <?php else: ?>
                <span class="badge absolute top-2 right-2 px-2 py-0.5 text-[10px] bg-white/95 text-slate-700 shadow-xs tabular">Stok <?= $stokVal ?></span>
              <?php endif; ?>
            <?php endif; ?>

            <?php if ($totalFotoKartu > 1): ?>
              <span class="absolute bottom-2 right-2 z-[2] px-1.5 py-0.5 rounded-md bg-black/60 text-white text-[10px] font-semibold tabular">
                <?= $totalFotoKartu ?> foto
              </span>
            <?php endif; ?>
          </div>

          <div class="p-3 sm:p-3.5 flex flex-col flex-1 gap-1">
            <h2 class="font-bold text-slate-900 text-xs sm:text-[13.5px] leading-snug line-clamp-2"><?= e($p['nama']) ?></h2>
            <?php if ($dimensiTeks !== ''): ?>
              <p class="text-[11px] text-slate-500 truncate tabular" title="<?= e($dimensiTeks) ?>"><?= e($dimensiTeks) ?></p>
            <?php endif; ?>

            <div class="pt-2.5 mt-auto flex items-center justify-between gap-2">
              <p class="tabular font-bold text-[#B83D12] text-xs sm:text-sm truncate"><?= e($hargaTampil) ?></p>
            </div>

            <!-- 1 baris aksi bersih: Edit + Sold 1-klik + Menu ⋮ -->
            <div class="pt-2 mt-1 border-t border-slate-100 flex items-center gap-1.5">
              <button type="button"
                      onclick='bukaModalProduk(<?= $payloadEdit ?>)'
                      class="btn btn-outline btn-sm px-2.5 py-1.5 text-[11.5px] flex-1">
                Edit
              </button>

              <form method="POST" action="produk.php" class="shrink-0">
                <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                <input type="hidden" name="aksi" value="toggle_sold">
                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                <button type="submit"
                        title="<?= $isSold ? 'Buka status SOLD' : 'Tandai SOLD' ?>"
                        class="btn btn-sm px-2.5 py-1.5 text-[11.5px] <?= $isSold ? 'bg-slate-900 text-white hover:bg-slate-800' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
                  <?= $isSold ? 'SOLD' : 'Sold' ?>
                </button>
              </form>

              <div class="relative shrink-0">
                <button type="button"
                        onclick="toggleMenuProduk(event, <?= (int) $p['id'] ?>)"
                        aria-label="Menu lainnya"
                        class="w-8 h-8 rounded-lg border border-slate-200 bg-white hover:bg-slate-50 text-slate-500 hover:text-slate-900 inline-flex items-center justify-center cursor-pointer transition">
                  <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="5" r="1.7"/><circle cx="12" cy="12" r="1.7"/><circle cx="12" cy="19" r="1.7"/></svg>
                </button>

                <div id="menu-prod-<?= (int) $p['id'] ?>"
                     class="menu-prod-pop hidden absolute right-0 bottom-full mb-1.5 z-30 w-40 rounded-xl bg-white border border-slate-200 shadow-lg py-1 text-xs">
                  <?php if (!$isCustom && !$punyaVarian): ?>
                    <button type="button"
                            onclick='tutupSemuaMenuProduk(); aturStokCepat(<?= (int) $p["id"] ?>, <?= $stokVal ?>, <?= json_encode($p["nama"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                            class="w-full text-left px-3 py-2 font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                      Atur Stok
                    </button>
                  <?php elseif ($punyaVarian): ?>
                    <button type="button"
                            onclick='tutupSemuaMenuProduk(); bukaModalProduk(<?= $payloadEdit ?>, true)'
                            class="w-full text-left px-3 py-2 font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                      Atur Ukuran
                    </button>
                  <?php endif; ?>

                  <form method="POST" action="produk.php">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="aksi" value="toggle_arsip">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" class="w-full text-left px-3 py-2 font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">
                      <?= !$isAktif ? 'Aktifkan' : 'Arsipkan' ?>
                    </button>
                  </form>

                  <div class="my-1 border-t border-slate-100"></div>

                  <form method="POST" action="produk.php" class="form-hapus-produk">
                    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                    <input type="hidden" name="aksi" value="hapus_produk">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" class="w-full text-left px-3 py-2 font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">
                      Hapus
                    </button>
                  </form>
                </div>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <div id="kosongProdukAdmin" class="hidden ui-card p-10 text-center text-sm text-slate-500">
      Tidak ada produk.
    </div>
  </main>

  <!-- Modal Tambah / Edit Produk dengan Live Image Preview -->
  <div id="modalProduk" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="judulModalProduk">
    <div class="modal-panel p-4 sm:p-6">
      <div class="flex items-center justify-between gap-3 mb-5">
        <h2 id="judulModalProduk" class="text-lg font-bold text-slate-900">Tambah Produk</h2>
        <button type="button" onclick="tutupModalProduk()" aria-label="Tutup"
                class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer">
          <svg class="w-4 h-4 block" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
        </button>
      </div>

      <form method="POST" action="produk.php" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="simpan_produk">
        <input type="hidden" name="id" id="p_id" value="0">

        <div class="field-stack">
          <div class="field-group">
            <label for="p_nama" class="field-label">Nama Produk</label>
            <input type="text" id="p_nama" name="nama" required placeholder="Contoh: Vas Bunga Ukiran Daun" class="ui-input">
          </div>

          <div class="grid grid-cols-2 gap-3">
            <div class="field-group">
              <label for="p_kategori" class="field-label">Kategori</label>
              <select id="p_kategori" name="kategori" onchange="aturInputStok()" class="ui-input">
                <option value="tersedia">Tersedia</option>
                <option value="custom">Custom</option>
              </select>
            </div>
            <div class="field-group">
              <label for="p_satuan" class="field-label">Satuan</label>
              <input type="text" id="p_satuan" name="satuan" value="pcs" placeholder="pcs / unit" class="ui-input">
            </div>
          </div>

          <div id="bagianTunggal" class="space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div class="field-group">
                <label for="p_harga" class="field-label">Harga (Rp) <span class="font-normal text-slate-400">(0 = custom)</span></label>
                <input type="text" id="p_harga" name="harga" inputmode="numeric" placeholder="45.000"
                       oninput="maskRibuan(this)" class="ui-input tabular font-semibold">
              </div>
              <div id="bungkusStokModal" class="field-group">
                <label for="p_stok" class="field-label">Stok Tersedia</label>
                <input type="number" id="p_stok" name="stok" min="0" max="10000" value="10" class="ui-input tabular font-semibold">
              </div>
            </div>

            <div class="grid grid-cols-2 gap-2.5">
              <div class="field-group">
                <label for="p_tinggi" class="field-label">Tinggi (cm)</label>
                <input type="text" id="p_tinggi" name="tinggi_cm" maxlength="30" placeholder="30" class="ui-input tabular">
              </div>
              <div class="field-group">
                <label for="p_diameter" class="field-label">Diameter (cm)</label>
                <input type="text" id="p_diameter" name="diameter_cm" maxlength="30" placeholder="16" class="ui-input tabular">
              </div>
            </div>
          </div>

          <div id="bagianVarian" class="p-3 sm:p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 space-y-2.5">
            <div class="flex items-center justify-between gap-2">
              <div>
                <p class="field-label">Pilihan Ukuran <span class="font-normal text-slate-400">(opsional)</span></p>
                <p id="hintVarianMode" class="text-[11px] text-slate-500 mt-0.5">Mis. Ø 8 &amp; 10 cm.</p>
              </div>
              <button type="button" onclick="tambahBarisVarianKlik()" class="btn btn-outline btn-sm px-2.5 py-1.5 text-xs shrink-0">
                + Ukuran
              </button>
            </div>
            <div id="daftarVarianModal" class="space-y-2.5"></div>
          </div>

          <div class="field-group">
            <label for="p_deskripsi" class="field-label">Deskripsi</label>
            <textarea id="p_deskripsi" name="deskripsi" rows="2" required placeholder="Ukuran, bahan, kegunaan" class="ui-input"></textarea>
          </div>

          <div class="field-group">
            <label for="p_foto" class="field-label">Foto Utama <span class="font-normal text-slate-400">(maks 2 MB)</span></label>
            <div class="flex items-center gap-3">
              <img id="p_preview" src="../assets/img/vas-klasik.jpg" alt="Preview"
                   class="w-16 h-16 rounded-xl object-cover bg-slate-100 border border-slate-200 shrink-0">
              <input type="file" id="p_foto" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewFoto(this)"
                     class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-slate-200 file:bg-slate-50 file:text-slate-700 hover:file:bg-slate-100">
            </div>
          </div>

          <div class="p-3 sm:p-3.5 rounded-2xl bg-slate-50 border border-slate-200/90 space-y-2.5">
            <div class="flex items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <p class="field-label">Foto Tambahan</p>
                <span id="hitungFotoGaleri" class="text-[11px] font-semibold text-slate-500 tabular">1 / 5</span>
              </div>
              <button type="button" id="btnTambahGaleri" onclick="document.getElementById('p_foto_galeri_picker').click()"
                      class="btn btn-outline btn-sm px-2.5 py-1.5 text-xs shrink-0">
                + Foto
              </button>
            </div>
            <input type="file" id="p_foto_galeri_picker" accept="image/jpeg,image/png,image/webp" multiple
                   onchange="tambahFotoGaleri(this)" class="hidden">
            <input type="file" id="p_foto_galeri" name="foto_galeri[]" accept="image/jpeg,image/png,image/webp" multiple class="hidden">
            <div id="wrapHapusGaleri" class="hidden"></div>
            <div id="daftarGaleriModal" class="grid grid-cols-4 gap-2 empty:hidden"></div>
          </div>

          <div class="flex flex-wrap items-center gap-x-5 gap-y-2 pt-1">
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
              <input type="checkbox" id="p_aktif" name="aktif" value="1" checked>
              <span>Tampil di katalog</span>
            </label>
            <label class="inline-flex items-center gap-2 text-sm text-slate-700 cursor-pointer">
              <input type="checkbox" id="p_is_sold" name="is_sold" value="1">
              <span>Tandai <strong>SOLD</strong></span>
            </label>
          </div>
        </div>

        <div class="form-actions flex items-center justify-end gap-2.5">
          <button type="button" onclick="tutupModalProduk()" class="btn btn-neutral">Batal</button>
          <button type="submit" id="btnSubmitProduk" class="btn btn-brand">Tambah Produk</button>
        </div>
      </form>
    </div>
  </div>

  <form id="formStokCepat" method="POST" action="produk.php" class="hidden">
    <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
    <input type="hidden" name="aksi" value="ubah_stok">
    <input type="hidden" name="id" id="stokProdukId">
    <input type="hidden" name="stok" id="stokProdukNilai">
  </form>

  <script>
    function aturInputStok() {
      const isCustom = document.getElementById('p_kategori').value === 'custom';
      document.getElementById('bungkusStokModal').classList.toggle('hidden', isCustom);
      document.querySelectorAll('#daftarVarianModal .varian-stok-wrap').forEach((el) => {
        el.classList.toggle('hidden', isCustom);
      });
    }

    function formatPreviewVarianJs(diam, tinggi) {
      const d = (diam || '').trim();
      const t = (tinggi || '').trim();
      const tambahCm = (val) => /(cm|mm|m|custom|request)/i.test(val) ? val : (val + ' cm');
      const bagian = [];
      if (d) {
        if (/^Ø/.test(d)) bagian.push(tambahCm(d));
        else if (/^[0-9]/.test(d)) bagian.push('Ø ' + tambahCm(d));
        else if (/^(custom|request)/i.test(d)) bagian.push('Ø ' + d);
        else bagian.push(d);
      }
      if (t) {
        bagian.push(/^T\s/i.test(t) ? tambahCm(t) : ('T ' + tambahCm(t)));
      }
      return bagian.join(' · ') || 'Isi diameter / tinggi';
    }

    function sinkronTampilanVarian() {
      const daftar = document.getElementById('daftarVarianModal');
      const items = daftar.querySelectorAll('.varian-item');
      const punya = items.length > 0;
      document.getElementById('bagianTunggal').classList.toggle('hidden', punya);
      document.getElementById('hintVarianMode').textContent = punya
        ? 'Harga & stok mengikuti opsi di bawah.'
        : 'Mis. Ø 8 & 10 cm.';

      items.forEach((item, idx) => {
        const lbl = item.querySelector('.varian-no');
        if (lbl) lbl.textContent = 'Opsi #' + (idx + 1);
      });
      aturInputStok();
    }

    function buatKartuVarian(data = {}) {
      const wrap = document.createElement('div');
      wrap.className = 'varian-item p-3 rounded-xl bg-white border border-slate-200 space-y-2.5';

      const idVal = Number(data.id || 0);
      const diamVal = data.diameter_cm || '';
      const tinggiVal = data.tinggi_cm || '';
      const hargaNum = Number(data.harga || 0);
      const hargaStr = hargaNum > 0 ? hargaNum.toLocaleString('id-ID') : (data.harga_str || '');
      const stokVal = data.stok !== undefined && data.stok !== null ? String(data.stok) : '10';

      wrap.innerHTML = `
        <input type="hidden" name="varian_id[]" value="${idVal}">
        <div class="flex items-center justify-between gap-2">
          <div class="flex items-center gap-1.5 min-w-0">
            <span class="varian-no badge bg-slate-100 text-slate-700 px-2 py-0.5 text-[10px]">Opsi</span>
            <span class="varian-preview text-[11px] font-semibold text-[#C2410C] truncate tabular"></span>
          </div>
          <button type="button" class="btn-hapus-varian text-xs font-semibold text-rose-600 hover:underline shrink-0 cursor-pointer">Hapus</button>
        </div>
        <div class="grid grid-cols-2 gap-2">
          <div class="field-group">
            <label class="field-label text-[11px]">Diameter (cm)</label>
            <input type="text" name="varian_diameter[]" maxlength="30" placeholder="8" class="ui-input py-2 text-xs tabular varian-diam">
          </div>
          <div class="field-group">
            <label class="field-label text-[11px]">Tinggi (cm)</label>
            <input type="text" name="varian_tinggi[]" maxlength="30" placeholder="10" class="ui-input py-2 text-xs tabular varian-tinggi">
          </div>
          <div class="field-group">
            <label class="field-label text-[11px]">Harga (Rp)</label>
            <input type="text" name="varian_harga[]" inputmode="numeric" placeholder="25.000" class="ui-input py-2 text-xs tabular font-semibold varian-harga">
          </div>
          <div class="field-group varian-stok-wrap">
            <label class="field-label text-[11px]">Stok</label>
            <input type="number" name="varian_stok[]" min="0" max="10000" class="ui-input py-2 text-xs tabular font-semibold varian-stok">
          </div>
        </div>
      `;

      const inpDiam = wrap.querySelector('.varian-diam');
      const inpTinggi = wrap.querySelector('.varian-tinggi');
      const inpHarga = wrap.querySelector('.varian-harga');
      const inpStok = wrap.querySelector('.varian-stok');
      const prevEl = wrap.querySelector('.varian-preview');

      inpDiam.value = diamVal;
      inpTinggi.value = tinggiVal;
      inpHarga.value = hargaStr;
      inpStok.value = stokVal;

      const updatePrev = () => {
        prevEl.textContent = formatPreviewVarianJs(inpDiam.value, inpTinggi.value);
      };
      updatePrev();

      inpDiam.addEventListener('input', updatePrev);
      inpTinggi.addEventListener('input', updatePrev);
      inpHarga.addEventListener('input', () => maskRibuan(inpHarga));

      wrap.querySelector('.btn-hapus-varian').addEventListener('click', () => {
        const daftar = document.getElementById('daftarVarianModal');
        const sisaSetelah = daftar.querySelectorAll('.varian-item').length - 1;
        if (sisaSetelah === 0) {
          document.getElementById('p_diameter').value = inpDiam.value;
          document.getElementById('p_tinggi').value = inpTinggi.value;
          document.getElementById('p_harga').value = inpHarga.value;
          document.getElementById('p_stok').value = inpStok.value || '0';
        }
        wrap.remove();
        sinkronTampilanVarian();
      });

      return wrap;
    }

    function tambahBarisVarianKlik() {
      const daftar = document.getElementById('daftarVarianModal');
      const jumlahSekarang = daftar.querySelectorAll('.varian-item').length;
      if (jumlahSekarang >= 25) return;

      if (jumlahSekarang === 0) {
        const diamAwal = document.getElementById('p_diameter').value.trim();
        const tinggiAwal = document.getElementById('p_tinggi').value.trim();
        const hargaAwal = document.getElementById('p_harga').value.trim();
        const stokAwal = document.getElementById('p_stok').value.trim() || '10';

        if (diamAwal || tinggiAwal || hargaAwal) {
          daftar.appendChild(buatKartuVarian({
            diameter_cm: diamAwal,
            tinggi_cm: tinggiAwal,
            harga_str: hargaAwal,
            stok: stokAwal,
          }));
        }
      }

      const baru = buatKartuVarian({ stok: '10' });
      daftar.appendChild(baru);
      sinkronTampilanVarian();
      const inpFokus = baru.querySelector('.varian-diam');
      if (inpFokus) {
        baru.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        inpFokus.focus();
      }
    }

    function aturStokCepat(id, stokSekarang, nama) {
      if (typeof Swal === 'undefined') {
        const val = prompt('Atur stok untuk ' + nama + ':', String(stokSekarang));
        if (val !== null && val !== '' && Number(val) >= 0) {
          document.getElementById('stokProdukId').value = String(id);
          document.getElementById('stokProdukNilai').value = String(Math.floor(Number(val)));
          document.getElementById('formStokCepat').submit();
        }
        return;
      }
      Swal.fire({
        title: 'Atur Stok Produk',
        text: nama,
        input: 'number',
        inputValue: stokSekarang,
        inputAttributes: { min: 0, max: 10000, step: 1 },
        showCancelButton: true,
        confirmButtonText: 'Simpan Stok',
        cancelButtonText: 'Batal',
        confirmButtonColor: '#C2410C',
        cancelButtonColor: '#64748B',
        inputValidator: (v) => (v === '' || Number(v) < 0) ? 'Stok tidak boleh negatif' : null
      }).then((res) => {
        if (res.isConfirmed) {
          document.getElementById('stokProdukId').value = String(id);
          document.getElementById('stokProdukNilai').value = String(Math.floor(Number(res.value)));
          document.getElementById('formStokCepat').submit();
        }
      });
    }

    function maskRibuan(input) {
      const digits = input.value.replace(/\D/g, '');
      input.value = digits ? Number(digits).toLocaleString('id-ID') : '';
    }

    function tutupSemuaMenuProduk() {
      document.querySelectorAll('.menu-prod-pop').forEach((m) => m.classList.add('hidden'));
    }

    function toggleMenuProduk(e, id) {
      e.stopPropagation();
      const target = document.getElementById('menu-prod-' + id);
      if (!target) return;
      const sedangTutup = target.classList.contains('hidden');
      tutupSemuaMenuProduk();
      if (sedangTutup) target.classList.remove('hidden');
    }

    document.addEventListener('click', (e) => {
      if (!e.target.closest('.menu-prod-pop')) tutupSemuaMenuProduk();
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') tutupSemuaMenuProduk();
    });

    let statusProdukAktif = 'semua';

    function pilihStatusProduk(status, btn) {
      statusProdukAktif = status;
      document.querySelectorAll('.tab-status-prod').forEach((b) => b.classList.remove('active'));
      if (btn) btn.classList.add('active');
      filterProduk();
    }

    function filterProduk() {
      const q = (document.getElementById('cariProduk').value || '').trim().toLowerCase();
      let tampil = 0;
      document.querySelectorAll('.card-prod').forEach((el) => {
        const cocokCari = q === '' || (el.dataset.cari || '').includes(q);
        const cocokStatus = statusProdukAktif === 'semua' || el.dataset.status === statusProdukAktif;
        const sembunyi = !(cocokCari && cocokStatus);
        el.classList.toggle('hidden', sembunyi);
        if (!sembunyi) tampil++;
      });
      const boxKosong = document.getElementById('kosongProdukAdmin');
      if (boxKosong) boxKosong.classList.toggle('hidden', tampil > 0);
    }

    async function previewFoto(input) {
      const raw = input.files?.[0];
      if (!raw) return;
      try {
        const buf = await raw.arrayBuffer();
        if (buf.byteLength > 2 * 1024 * 1024) {
          input.value = '';
          if (typeof Swal !== 'undefined') {
            Swal.fire({ icon: 'error', title: 'File terlalu besar', text: 'Ukuran foto produk maksimal 2 MB.', confirmButtonColor: '#C2410C' });
          } else {
            alert('Ukuran foto produk maksimal 2 MB.');
          }
          return;
        }
        const aman = new File([buf], raw.name || 'produk.jpg', { type: raw.type || 'image/jpeg', lastModified: Date.now() });
        if (typeof DataTransfer !== 'undefined') {
          const dt = new DataTransfer();
          dt.items.add(aman);
          input.files = dt.files;
        }
        document.getElementById('p_preview').src = URL.createObjectURL(aman);
      } catch (err) {
        input.value = '';
        if (typeof Swal !== 'undefined') {
          Swal.fire({ icon: 'error', title: 'File tidak terbaca', text: 'Simpan foto produk ke penyimpanan lokal HP lalu pilih ulang.', confirmButtonColor: '#C2410C' });
        } else {
          alert('File gagal dibaca. Simpan foto ke penyimpanan lokal HP lalu pilih ulang.');
        }
      }
    }

    const MAKS_GALERI_TAMBAHAN = 4;
    let galeriTersimpan = [];
    let galeriDihapusIds = [];
    let galeriBaruFiles = [];

    function sinkronInputGaleri() {
      const inp = document.getElementById('p_foto_galeri');
      if (inp && typeof DataTransfer !== 'undefined') {
        const dt = new DataTransfer();
        galeriBaruFiles.forEach((item) => dt.items.add(item.file));
        inp.files = dt.files;
      }
      const wrapHapus = document.getElementById('wrapHapusGaleri');
      if (wrapHapus) {
        wrapHapus.innerHTML = '';
        galeriDihapusIds.forEach((id) => {
          const hid = document.createElement('input');
          hid.type = 'hidden';
          hid.name = 'hapus_foto_galeri[]';
          hid.value = String(id);
          wrapHapus.appendChild(hid);
        });
      }
    }

    function renderGaleriModal() {
      const grid = document.getElementById('daftarGaleriModal');
      const totalTambahan = galeriTersimpan.length + galeriBaruFiles.length;
      const totalSemua = 1 + totalTambahan;
      const lblHitung = document.getElementById('hitungFotoGaleri');
      if (lblHitung) lblHitung.textContent = totalSemua + ' / 5';
      const btnAdd = document.getElementById('btnTambahGaleri');
      if (btnAdd) btnAdd.disabled = totalTambahan >= MAKS_GALERI_TAMBAHAN;

      grid.innerHTML = '';

      galeriTersimpan.forEach((g) => {
        const box = document.createElement('div');
        box.className = 'relative aspect-square rounded-xl overflow-hidden bg-white border border-slate-200';
        const img = document.createElement('img');
        img.src = g.url;
        img.alt = 'Foto galeri';
        img.className = 'w-full h-full object-cover';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Hapus foto');
        btn.className = 'absolute top-1 right-1 w-6 h-6 rounded-full bg-black/65 hover:bg-rose-600 text-white text-xs font-bold flex items-center justify-center cursor-pointer transition';
        btn.textContent = '×';
        btn.addEventListener('click', () => {
          galeriTersimpan = galeriTersimpan.filter((x) => x.id !== g.id);
          if (!galeriDihapusIds.includes(g.id)) galeriDihapusIds.push(g.id);
          renderGaleriModal();
        });
        box.appendChild(img);
        box.appendChild(btn);
        grid.appendChild(box);
      });

      galeriBaruFiles.forEach((item, idx) => {
        const box = document.createElement('div');
        box.className = 'relative aspect-square rounded-xl overflow-hidden bg-white border border-[#B83D12]/60';
        const img = document.createElement('img');
        img.src = item.url;
        img.alt = 'Foto baru';
        img.className = 'w-full h-full object-cover';
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.setAttribute('aria-label', 'Batal tambah foto');
        btn.className = 'absolute top-1 right-1 w-6 h-6 rounded-full bg-black/65 hover:bg-rose-600 text-white text-xs font-bold flex items-center justify-center cursor-pointer transition';
        btn.textContent = '×';
        btn.addEventListener('click', () => {
          URL.revokeObjectURL(item.url);
          galeriBaruFiles.splice(idx, 1);
          renderGaleriModal();
        });
        box.appendChild(img);
        box.appendChild(btn);
        grid.appendChild(box);
      });

      sinkronInputGaleri();
    }

    async function tambahFotoGaleri(picker) {
      const files = Array.from(picker.files || []);
      picker.value = '';
      if (!files.length) return;

      const sisa = MAKS_GALERI_TAMBAHAN - (galeriTersimpan.length + galeriBaruFiles.length);
      if (sisa <= 0) return;

      const terlaluBesar = [];
      for (const raw of files.slice(0, sisa)) {
        try {
          const buf = await raw.arrayBuffer();
          if (buf.byteLength > 2 * 1024 * 1024) {
            terlaluBesar.push(raw.name || 'foto');
            continue;
          }
          const aman = new File([buf], raw.name || 'galeri.jpg', { type: raw.type || 'image/jpeg', lastModified: Date.now() });
          galeriBaruFiles.push({ file: aman, url: URL.createObjectURL(aman) });
        } catch (err) {
          terlaluBesar.push(raw.name || 'foto');
        }
      }

      if (files.length > sisa && typeof Swal !== 'undefined') {
        Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 2600, icon: 'info', title: 'Maksimal 5 foto per produk' });
      } else if (terlaluBesar.length > 0 && typeof Swal !== 'undefined') {
        Swal.fire({ icon: 'error', title: 'Sebagian foto dilewati', text: 'Ukuran tiap foto maksimal 2 MB.', confirmButtonColor: '#B83D12' });
      }
      renderGaleriModal();
    }

    function bukaModalProduk(p = null, fokusVarian = false) {
      const isEdit = Boolean(p);
      document.getElementById('judulModalProduk').textContent = isEdit ? 'Edit Produk' : 'Tambah Produk';
      document.getElementById('btnSubmitProduk').textContent = isEdit ? 'Perbarui Produk' : 'Tambah Produk';
      document.getElementById('p_id').value = isEdit ? String(p.id) : '0';
      document.getElementById('p_nama').value = isEdit ? p.nama : '';
      document.getElementById('p_kategori').value = isEdit ? p.kategori : 'tersedia';
      document.getElementById('p_satuan').value = isEdit ? p.satuan : 'pcs';
      document.getElementById('p_stok').value = isEdit ? String(p.stok ?? 0) : '10';
      document.getElementById('p_harga').value = isEdit && p.harga > 0 ? Number(p.harga).toLocaleString('id-ID') : '';
      document.getElementById('p_tinggi').value = isEdit ? (p.tinggi_cm || '') : '';
      document.getElementById('p_diameter').value = isEdit ? (p.diameter_cm || '') : '';
      document.getElementById('p_deskripsi').value = isEdit ? p.deskripsi : '';
      document.getElementById('p_aktif').checked = !isEdit || p.aktif === 1;
      document.getElementById('p_is_sold').checked = isEdit && Number(p.is_sold) === 1;
      document.getElementById('p_preview').src = isEdit ? p.foto : '../assets/img/vas-klasik.jpg';
      document.getElementById('p_foto').value = '';

      galeriBaruFiles.forEach((item) => URL.revokeObjectURL(item.url));
      galeriBaruFiles = [];
      galeriDihapusIds = [];
      galeriTersimpan = (isEdit && Array.isArray(p.galeri)) ? p.galeri.map((g) => ({ id: Number(g.id), url: String(g.url) })) : [];
      renderGaleriModal();

      const daftar = document.getElementById('daftarVarianModal');
      daftar.innerHTML = '';
      if (isEdit && Array.isArray(p.varian) && p.varian.length > 0) {
        p.varian.forEach((v) => daftar.appendChild(buatKartuVarian(v)));
      }
      sinkronTampilanVarian();

      document.getElementById('modalProduk').classList.remove('hidden');
      document.body.style.overflow = 'hidden';
      if (fokusVarian) {
        setTimeout(() => {
          document.getElementById('bagianVarian')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 120);
      }
    }

    function tutupModalProduk() {
      document.getElementById('modalProduk').classList.add('hidden');
      document.body.style.overflow = '';
    }

    document.getElementById('modalProduk').addEventListener('click', (e) => {
      if (e.target.id === 'modalProduk') tutupModalProduk();
    });

    document.querySelectorAll('.form-hapus-produk').forEach((form) => {
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (typeof Swal === 'undefined') { if (confirm('Hapus produk?')) form.submit(); return; }
        Swal.fire({
          icon: 'warning', title: 'Hapus permanen produk ini?', text: 'Data produk & fotonya akan dihapus permanen. Gunakan tombol "Arsipkan" atau "Tandai Sold" jika hanya ingin menyembunyikan sementara.', showCancelButton: true,
          confirmButtonText: 'Hapus Permanen', cancelButtonText: 'Batal', confirmButtonColor: '#E11D48', cancelButtonColor: '#64748B'
        }).then((r) => { if (r.isConfirmed) form.submit(); });
      });
    });

    document.querySelectorAll('.photo-frame.is-loading img').forEach((img) => {
      if (img.complete) img.closest('.photo-frame')?.classList.remove('is-loading');
    });

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
