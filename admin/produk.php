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

    if ($aksi === 'ubah_stok') {
        $id = (int) ($_POST['id'] ?? 0);
        $stokBaru = max(0, (int) ($_POST['stok'] ?? 0));
        if ($id > 0) {
            $pdo->prepare("UPDATE produk SET stok = ? WHERE id = ? AND kategori = 'tersedia'")->execute([$stokBaru, $id]);
            set_flash('success', 'Stok diperbarui', 'Stok produk kini ' . $stokBaru . '.');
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
        $lebarCm = mb_substr(trim((string) ($_POST['lebar_cm'] ?? '')), 0, 30);
        $diameterCm = mb_substr(trim((string) ($_POST['diameter_cm'] ?? '')), 0, 30);
        $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
        $aktif = isset($_POST['aktif']) ? 1 : 0;

        if (mb_strlen($nama) < 2 || mb_strlen($deskripsi) < 5) {
            set_flash('error', 'Data belum lengkap', 'Nama produk dan deskripsi wajib diisi.');
            header('Location: produk.php');
            exit;
        }

        $upload = simpan_foto_upload($_FILES['foto'] ?? []);
        if (!$upload['ok']) {
            set_flash('error', 'Upload gagal', (string) $upload['error']);
            header('Location: produk.php');
            exit;
        }

        if ($id > 0) {
            $stmtLama = $pdo->prepare('SELECT foto FROM produk WHERE id = ?');
            $stmtLama->execute([$id]);
            $fotoLama = $stmtLama->fetchColumn();
            $fotoBaru = $upload['path'] ?: ($fotoLama ?: null);

            $pdo->prepare('UPDATE produk SET nama = ?, kategori = ?, harga = ?, satuan = ?, stok = ?, tinggi_cm = ?, lebar_cm = ?, diameter_cm = ?, deskripsi = ?, foto = ?, aktif = ? WHERE id = ?')
                ->execute([
                    $nama, $kategori, $harga, $satuan, $stok,
                    $tinggiCm !== '' ? $tinggiCm : null,
                    $lebarCm !== '' ? $lebarCm : null,
                    $diameterCm !== '' ? $diameterCm : null,
                    $deskripsi, $fotoBaru, $aktif, $id,
                ]);

            if ($upload['path'] && is_string($fotoLama) && str_starts_with($fotoLama, 'uploads/')) {
                $pathLama = dirname(__DIR__) . '/' . $fotoLama;
                if (is_file($pathLama)) @unlink($pathLama);
            }
            set_flash('success', 'Produk diperbarui', $nama . ' berhasil disimpan.');
        } else {
            $fotoDefault = $kategori === 'custom' ? 'assets/img/tungku-pizza.jpg' : 'assets/img/vas-klasik.jpg';
            $pdo->prepare('INSERT INTO produk (nama, kategori, harga, satuan, stok, tinggi_cm, lebar_cm, diameter_cm, deskripsi, foto, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([
                    $nama, $kategori, $harga, $satuan, $stok,
                    $tinggiCm !== '' ? $tinggiCm : null,
                    $lebarCm !== '' ? $lebarCm : null,
                    $diameterCm !== '' ? $diameterCm : null,
                    $deskripsi, $upload['path'] ?: $fotoDefault, $aktif,
                ]);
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
            $pdo->prepare('DELETE FROM produk WHERE id = ?')->execute([$id]);
            if (is_string($foto) && str_starts_with($foto, 'uploads/')) {
                $file = dirname(__DIR__) . '/' . $foto;
                if (is_file($file)) @unlink($file);
            }
            set_flash('success', 'Produk dihapus', 'Produk telah dihapus dari katalog.');
        }
        header('Location: produk.php');
        exit;
    }
}

$daftarProduk = $pdo->query('SELECT * FROM produk ORDER BY kategori ASC, id DESC')->fetchAll();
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
  <link rel="stylesheet" href="../assets/app.css">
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

    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-5">
      <?php foreach ($daftarProduk as $p): ?>
        <?php
          $foto = path_foto_aman($p['foto']);
          $isCustom = $p['kategori'] === 'custom';
          $stokVal = (int) ($p['stok'] ?? 0);
        ?>
        <article class="card-prod ui-card ui-card-hover overflow-hidden flex flex-col"
                 data-cari="<?= e(mb_strtolower($p['nama'] . ' ' . $p['kategori'])) ?>">
          <div class="photo-frame aspect-square relative">
            <img src="../<?= e($foto) ?>" alt="<?= e($p['nama']) ?>" class="w-full h-full object-cover">
            <div class="absolute top-2 left-2 right-2 flex items-center justify-between gap-1">
              <div class="flex gap-1">
                <span class="badge px-2 py-0.5 text-[10px] sm:text-[11px] bg-white/95 text-slate-800 shadow-xs">
                  <?= $isCustom ? 'Custom' : 'Tersedia' ?>
                </span>
                <?php if ((int) $p['aktif'] === 0): ?>
                  <span class="badge px-1.5 py-0.5 text-[10px] bg-rose-600 text-white">Off</span>
                <?php endif; ?>
              </div>

              <?php if ($isCustom): ?>
                <span class="badge px-2 py-0.5 text-[10px] sm:text-[11px] bg-slate-900/85 text-white shadow-xs">Custom</span>
              <?php elseif ($stokVal <= 0): ?>
                <span class="badge px-2 py-0.5 text-[10px] sm:text-[11px] bg-rose-600 text-white shadow-xs">Habis</span>
              <?php elseif ($stokVal <= 5): ?>
                <span class="badge px-2 py-0.5 text-[10px] sm:text-[11px] bg-amber-500 text-white shadow-xs tabular">Sisa <?= $stokVal ?></span>
              <?php else: ?>
                <span class="badge px-2 py-0.5 text-[10px] sm:text-[11px] bg-emerald-600/95 text-white shadow-xs tabular">Stok <?= $stokVal ?></span>
              <?php endif; ?>
            </div>
          </div>

          <div class="p-2.5 sm:p-4 flex flex-col flex-1 gap-1.5 sm:gap-2">
            <h2 class="font-bold text-slate-900 text-xs sm:text-sm leading-snug line-clamp-2"><?= e($p['nama']) ?></h2>
            <?php $dimensiTeks = format_dimensi_produk($p); ?>
            <?php if ($dimensiTeks !== ''): ?>
              <p class="text-[10px] sm:text-[11px] font-semibold text-slate-600 bg-slate-100 rounded-md px-2 py-0.5 truncate max-w-full tabular" title="<?= e($dimensiTeks) ?>">
                <?= e($dimensiTeks) ?>
              </p>
            <?php endif; ?>
            <p class="hidden sm:block text-xs text-slate-500 line-clamp-2 flex-1"><?= e($p['deskripsi']) ?></p>

            <div class="pt-2 sm:pt-3 mt-auto border-t border-slate-100 space-y-2">
              <p class="tabular font-bold text-[#C2410C] text-xs sm:text-sm truncate">
                <?= (int) $p['harga'] > 0 ? rupiah($p['harga']) . ' / ' . e($p['satuan']) : 'Harga sesuai desain' ?>
              </p>

              <div class="flex flex-wrap items-center gap-1">
                <?php if (!$isCustom): ?>
                  <button type="button"
                          onclick='aturStokCepat(<?= (int) $p["id"] ?>, <?= $stokVal ?>, <?= json_encode($p["nama"], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                          class="btn btn-neutral btn-sm px-2 py-1 text-[11px] sm:text-xs flex-1">
                    Stok
                  </button>
                <?php endif; ?>
                <button type="button"
                        onclick='bukaModalProduk(<?= json_encode([
                            "id"          => (int) $p["id"],
                            "nama"        => $p["nama"],
                            "kategori"    => $p["kategori"],
                            "harga"       => (int) $p["harga"],
                            "satuan"      => $p["satuan"],
                            "stok"        => $stokVal,
                            "tinggi_cm"   => (string) ($p["tinggi_cm"] ?? ""),
                            "lebar_cm"    => (string) ($p["lebar_cm"] ?? ""),
                            "diameter_cm" => (string) ($p["diameter_cm"] ?? ""),
                            "deskripsi"   => $p["deskripsi"],
                            "foto"        => "../" . $foto,
                            "aktif"       => (int) $p["aktif"],
                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        class="btn btn-outline btn-sm px-2 py-1 text-[11px] sm:text-xs flex-1">
                  Edit
                </button>
                <form method="POST" action="produk.php" class="form-hapus-produk inline">
                  <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
                  <input type="hidden" name="aksi" value="hapus_produk">
                  <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                  <button type="submit" class="btn btn-sm px-2 py-1 text-[11px] sm:text-xs text-rose-600 hover:bg-rose-50">Hapus</button>
                </form>
              </div>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </main>

  <!-- Modal Tambah / Edit Produk dengan Live Image Preview -->
  <div id="modalProduk" class="modal-backdrop hidden" role="dialog" aria-modal="true" aria-labelledby="judulModalProduk">
    <div class="modal-panel p-4 sm:p-6">
      <div class="flex items-center justify-between gap-3 mb-5">
        <h2 id="judulModalProduk" class="text-lg font-bold text-slate-900">Tambah Produk</h2>
        <button type="button" onclick="tutupModalProduk()" aria-label="Tutup"
                class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer">
          &times;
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

          <div class="grid grid-cols-3 gap-2.5">
            <div class="field-group">
              <label for="p_tinggi" class="field-label">Tinggi (cm)</label>
              <input type="text" id="p_tinggi" name="tinggi_cm" maxlength="30" placeholder="30" class="ui-input tabular">
            </div>
            <div class="field-group">
              <label for="p_lebar" class="field-label">Lebar (cm)</label>
              <input type="text" id="p_lebar" name="lebar_cm" maxlength="30" placeholder="18" class="ui-input tabular">
            </div>
            <div class="field-group">
              <label for="p_diameter" class="field-label">Diameter (cm)</label>
              <input type="text" id="p_diameter" name="diameter_cm" maxlength="30" placeholder="16" class="ui-input tabular">
            </div>
          </div>

          <div class="field-group">
            <label for="p_deskripsi" class="field-label">Deskripsi</label>
            <textarea id="p_deskripsi" name="deskripsi" rows="2" required placeholder="Ukuran, bahan, kegunaan" class="ui-input"></textarea>
          </div>

          <div class="field-group">
            <label for="p_foto" class="field-label">Foto Produk (JPG/PNG/WebP, maks 2 MB)</label>
            <div class="flex items-center gap-3">
              <img id="p_preview" src="../assets/img/vas-klasik.jpg" alt="Preview"
                   class="w-16 h-16 rounded-xl object-cover bg-slate-100 border border-slate-200 shrink-0">
              <input type="file" id="p_foto" name="foto" accept="image/jpeg,image/png,image/webp" onchange="previewFoto(this)"
                     class="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border file:border-slate-200 file:bg-slate-50 file:text-slate-700 hover:file:bg-slate-100">
            </div>
          </div>

          <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" id="p_aktif" name="aktif" value="1" checked>
            <span>Tampilkan di katalog publik</span>
          </label>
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

    function filterProduk() {
      const q = (document.getElementById('cariProduk').value || '').trim().toLowerCase();
      document.querySelectorAll('.card-prod').forEach((el) => {
        el.classList.toggle('hidden', q !== '' && !el.dataset.cari.includes(q));
      });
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

    function bukaModalProduk(p = null) {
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
      document.getElementById('p_lebar').value = isEdit ? (p.lebar_cm || '') : '';
      document.getElementById('p_diameter').value = isEdit ? (p.diameter_cm || '') : '';
      document.getElementById('p_deskripsi').value = isEdit ? p.deskripsi : '';
      document.getElementById('p_aktif').checked = !isEdit || p.aktif === 1;
      document.getElementById('p_preview').src = isEdit ? p.foto : '../assets/img/vas-klasik.jpg';
      document.getElementById('p_foto').value = '';
      aturInputStok();

      document.getElementById('modalProduk').classList.remove('hidden');
      document.body.style.overflow = 'hidden';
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
          icon: 'warning', title: 'Hapus produk ini?', text: 'Produk akan hilang dari katalog publik.', showCancelButton: true,
          confirmButtonText: 'Hapus Produk', cancelButtonText: 'Batal', confirmButtonColor: '#E11D48', cancelButtonColor: '#64748B'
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
