<?php
declare(strict_types=1);

require_once __DIR__ . '/inc/db.php';
require_once __DIR__ . '/inc/functions.php';

mulai_sesi();
$pdo = db();
pastikan_kolom_ulasan($pdo);

$pesanSuksesOrder = null;
$errorForm = [];
$bukaModalOtomatis = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    wajib_csrf();
    if (($_POST['aksi'] ?? '') === 'buat_pesanan') {
        $produkId = (int) ($_POST['produk_id'] ?? 0);
        $tipe = ($_POST['tipe_pesanan'] ?? 'tersedia') === 'custom' ? 'custom' : 'tersedia';
        $namaCustom = trim((string) ($_POST['nama_produk_custom'] ?? ''));
        $namaProduk = $namaCustom;
        $hargaSatuan = 0;

        if ($produkId > 0) {
            $stmt = $pdo->prepare('SELECT id, nama, harga, kategori FROM produk WHERE id = ? AND aktif = 1');
            $stmt->execute([$produkId]);
            $p = $stmt->fetch();
            if ($p) {
                $namaProduk = ($tipe === 'custom' && $namaCustom !== '') ? $namaCustom : $p['nama'];
                $hargaSatuan = ($tipe === 'custom' && $namaCustom !== '') ? 0 : (int) $p['harga'];
            } else {
                $produkId = 0;
            }
        }

        $hasil = validasi_input_pesanan([
            'nama_pelanggan' => $_POST['nama_pelanggan'] ?? '',
            'no_hp'          => $_POST['no_hp'] ?? '',
            'tipe_pesanan'   => $tipe,
            'nama_produk'    => $namaProduk,
            'jumlah'         => $_POST['jumlah'] ?? 1,
            'wilayah'        => $_POST['wilayah'] ?? '',
            'alamat'         => $_POST['alamat'] ?? '',
            'catatan'        => $_POST['catatan'] ?? '',
        ]);

        if (!$hasil['ok']) {
            $errorForm = $hasil['errors'];
            $bukaModalOtomatis = true;
        } else {
            $d = $hasil['data'];
            $kode = 'ORD-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
            $reviewToken = bin2hex(random_bytes(16));
            $totalEstimasi = $hargaSatuan * $d['jumlah'];

            $pdo->prepare(
                'INSERT INTO pesanan (kode_pesanan, produk_id, tipe_pesanan, nama_produk, harga_satuan, jumlah, total_estimasi, nama_pelanggan, no_hp, wilayah, alamat, catatan, review_token)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $kode,
                $produkId > 0 ? $produkId : null,
                $d['tipe_pesanan'],
                $d['nama_produk'],
                $hargaSatuan,
                $d['jumlah'],
                $totalEstimasi,
                $d['nama_pelanggan'],
                $d['no_hp'],
                $d['wilayah'],
                $d['alamat'],
                $d['catatan'] !== '' ? $d['catatan'] : null,
                $reviewToken,
            ]);

            $pesananTersimpan = $d + [
                'kode_pesanan'   => $kode,
                'total_estimasi' => $totalEstimasi,
            ];
            $_SESSION['order_terakhir'] = [
                'kode'    => $kode,
                'wa_link' => buat_link_wa_pesanan($pesananTersimpan),
            ];
            header('Location: index.php');
            exit;
        }
    }
}

if (!empty($_SESSION['order_terakhir'])) {
    $pesanSuksesOrder = $_SESSION['order_terakhir'];
    unset($_SESSION['order_terakhir']);
}

$flash = ambil_flash();

$semuaProduk = $pdo->query('SELECT * FROM produk WHERE aktif = 1 ORDER BY kategori ASC, id ASC')->fetchAll();
$ulasanList = $pdo->query(
    'SELECT u.*, p.nama AS nama_produk
     FROM ulasan u
     LEFT JOIN produk p ON p.id = u.produk_id
     ORDER BY u.dibuat_pada DESC
     LIMIT 9'
)->fetchAll();

$jumlahUlasan = count($ulasanList);
$rataRating = $jumlahUlasan > 0
    ? number_format(array_sum(array_column($ulasanList, 'rating')) / $jumlahUlasan, 1)
    : '5.0';

$heroBgAda = is_file(__DIR__ . '/assets/img/hero-workshop.jpg');
$waChatLangsung = 'https://wa.me/' . UMKM_WHATSAPP . '?text=' . rawurlencode('Halo Pak Darno, saya ingin bertanya tentang produk Rumah Gerabah Pak Darno.');
$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <link rel="stylesheet" href="assets/app.css">
</head>
<body>

  <!-- Navbar Terang Bersih + Logo Transparan Gelap (#422007) -->
  <header class="topbar-public">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-[72px] flex items-center justify-between gap-4">
      <a href="#beranda" class="flex items-center gap-3">
        <img src="assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-10 sm:h-11 w-auto object-contain">
        <div>
          <p class="font-extrabold text-[#1F2327] text-base sm:text-[17px] tracking-tight leading-none">Rumah Gerabah</p>
          <p class="brand-sub mt-1">Pak Darno</p>
        </div>
      </a>

      <nav class="hidden md:flex items-center gap-7" aria-label="Navigasi utama">
        <a href="#katalog" class="nav-link">Katalog</a>
        <a href="#ulasan" class="nav-link">Ulasan</a>
        <a href="#kontak" class="nav-link">Kontak</a>
      </nav>

      <div class="flex items-center gap-2">
        <a href="<?= e($waChatLangsung) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm hidden sm:inline-flex">WhatsApp</a>
        <a href="<?= admin_sedang_login() ? 'admin/index.php' : 'login.php' ?>" class="btn btn-espresso btn-sm">
          <?= admin_sedang_login() ? 'Panel Owner' : 'Area Owner' ?>
        </a>
      </div>
    </div>
  </header>

  <!-- Hero Editorial -->
  <section id="beranda" class="hero-editorial">
    <?php if ($heroBgAda): ?>
      <img src="assets/img/hero-workshop.jpg" alt="Rumah Gerabah Pak Darno" class="hero-bg-img">
    <?php endif; ?>
    <div class="hero-scrim"></div>

    <div class="relative max-w-6xl mx-auto px-4 sm:px-6 py-20 sm:py-28">
      <div class="max-w-xl space-y-5">
        <span class="glass-pill">
          <span class="pulse-dot"></span>
          <span>Kasongan, Bantul &middot; Pengiriman Khusus D.I. Yogyakarta</span>
        </span>

        <h1 class="text-4xl sm:text-5xl font-extrabold tracking-tight leading-[1.1] text-white">
          Gerabah Buatan Tangan <span class="text-amber-300">Asli Kasongan</span>
        </h1>

        <p class="text-stone-200 text-base max-w-md leading-relaxed">
          Vas bunga, pot minimalis, hingga pesanan custom tungku pizza &amp; BBQ langsung dari rumah produksi Pak Darno.
        </p>

        <div class="flex flex-wrap gap-3 pt-2">
          <a href="#katalog" class="btn btn-brand">Lihat Katalog</a>
          <button type="button" onclick="bukaModalCustom()" class="btn btn-glass">Pesan Custom</button>
        </div>
      </div>
    </div>
  </section>

  <!-- Katalog Produk -->
  <section id="katalog" class="py-16 sm:py-20 bg-white border-b border-stone-200">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-8">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p class="text-xs font-bold uppercase tracking-widest text-[#C2410C]">Katalog</p>
          <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 mt-1">Produk &amp; Custom</h2>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
          <div class="seg-control">
            <button type="button" onclick="filterKatalog('semua', this)" class="tab-kat seg-btn active">Semua</button>
            <button type="button" onclick="filterKatalog('tersedia', this)" class="tab-kat seg-btn">Tersedia</button>
            <button type="button" onclick="filterKatalog('custom', this)" class="tab-kat seg-btn">Custom</button>
          </div>
          <button type="button" onclick="bukaModalCustom()" class="btn btn-outline btn-sm">
            + Custom Lainnya
          </button>
        </div>
      </div>

      <div id="gridKatalog" class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
        <?php foreach ($semuaProduk as $p): ?>
          <?php $fotoSrc = path_foto_aman($p['foto']); ?>
          <article data-kat="<?= e($p['kategori']) ?>" class="kartu-produk ui-card ui-card-hover overflow-hidden flex flex-col">
            <div class="photo-frame aspect-[4/3] relative">
              <img src="<?= e($fotoSrc) ?>" alt="<?= e($p['nama']) ?>" loading="lazy" class="w-full h-full object-cover">
              <span class="badge absolute top-3 left-3 shadow-xs <?= $p['kategori'] === 'custom' ? 'bg-slate-900/90 text-white' : 'bg-white/95 text-slate-800' ?>">
                <?= $p['kategori'] === 'custom' ? 'Custom' : 'Tersedia' ?>
              </span>
            </div>
            <div class="p-5 flex flex-col flex-1 gap-2">
              <h3 class="font-bold text-slate-900 text-base leading-snug"><?= e($p['nama']) ?></h3>
              <p class="text-xs text-slate-500 line-clamp-2 flex-1"><?= e($p['deskripsi']) ?></p>
              <div class="pt-3.5 mt-1 border-t border-slate-100 flex items-center justify-between gap-2">
                <p class="tabular font-extrabold text-[#C2410C] text-base">
                  <?php if ((int) $p['harga'] > 0): ?>
                    <?= ($p['kategori'] === 'custom' ? 'Mulai ' : '') . rupiah($p['harga']) ?>
                  <?php else: ?>
                    Sesuai desain
                  <?php endif; ?>
                </p>
                <button type="button"
                        onclick='bukaModalProduk(<?= json_encode([
                            "id"       => (int) $p["id"],
                            "nama"     => $p["nama"],
                            "kategori" => $p["kategori"],
                            "harga"    => (int) $p["harga"],
                            "satuan"   => $p["satuan"],
                            "foto"     => $fotoSrc,
                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        class="btn btn-brand btn-sm">
                  Pesan
                </button>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <!-- Ulasan Pembeli Terverifikasi -->
  <section id="ulasan" class="py-16 sm:py-20">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 space-y-8">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p class="text-xs font-bold uppercase tracking-widest text-[#C2410C]">Ulasan</p>
          <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900 mt-1">Cerita Pembeli</h2>
        </div>

        <div class="ui-card px-4 py-2 flex items-center gap-2 text-xs rounded-full">
          <span class="text-amber-500 text-sm">&#9733;</span>
          <strong class="text-slate-900 tabular"><?= e($rataRating) ?> / 5.0</strong>
          <span class="text-slate-500">&middot; <?= $jumlahUlasan ?> ulasan terverifikasi</span>
        </div>
      </div>

      <?php if (empty($ulasanList)): ?>
        <div class="ui-card p-10 text-center text-sm text-slate-500">Belum ada ulasan pembeli.</div>
      <?php else: ?>
        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($ulasanList as $u): ?>
            <article class="ui-card p-5 flex flex-col gap-3">
              <div class="flex items-center justify-between gap-2">
                <div class="flex items-center gap-2.5 min-w-0">
                  <span class="w-9 h-9 rounded-full bg-orange-50 text-[#C2410C] font-bold text-xs flex items-center justify-center shrink-0">
                    <?= e(inisial_nama($u['nama_pelanggan'])) ?>
                  </span>
                  <div class="min-w-0">
                    <p class="font-bold text-sm text-slate-900 truncate"><?= e($u['nama_pelanggan']) ?></p>
                    <p class="text-[11px] text-slate-400 tabular"><?= date('d M Y', strtotime($u['dibuat_pada'])) ?></p>
                  </div>
                </div>
                <span class="text-amber-500 text-xs shrink-0"><?= str_repeat('★', (int) $u['rating']) ?></span>
              </div>

              <div>
                <span class="badge bg-emerald-50 text-emerald-700">&#10003; Pembeli Terverifikasi</span>
              </div>

              <p class="text-sm text-slate-700 flex-1 leading-relaxed">&ldquo;<?= e($u['komentar']) ?>&rdquo;</p>
              <?php if (!empty($u['nama_produk'])): ?>
                <span class="text-xs font-medium text-slate-400"><?= e($u['nama_produk']) ?></span>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Footer -->
  <footer id="kontak" class="bg-white border-t border-slate-200">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 py-8 flex flex-col sm:flex-row sm:items-center justify-between gap-4 text-xs text-slate-500">
      <div>
        <p class="font-bold text-slate-900 text-sm"><?= e(UMKM_NAMA) ?></p>
        <p class="mt-1"><?= e(UMKM_ALAMAT) ?> &middot; <?= e(UMKM_JAM_KERJA) ?></p>
      </div>
      <div class="flex items-center gap-2 shrink-0">
        <a href="<?= e(UMKM_INSTAGRAM) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm btn-pill">
          <?= e(UMKM_INSTAGRAM_HANDLE) ?>
        </a>
        <a href="<?= e($waChatLangsung) ?>" target="_blank" rel="noopener" class="btn btn-emerald btn-sm btn-pill">
          WhatsApp
        </a>
      </div>
    </div>
  </footer>

  <!-- Modal Pemesanan 2 Langkah -->
  <div id="modalPesan" class="modal-backdrop <?= $bukaModalOtomatis ? '' : 'hidden' ?>" role="dialog" aria-modal="true" aria-labelledby="judulModal">
    <div class="modal-panel p-6 sm:p-7">
      <div class="flex items-start justify-between gap-3">
        <div>
          <h2 id="judulModal" class="text-lg font-extrabold text-slate-900">Pesan Gerabah</h2>
          <p id="subModal" class="text-xs text-slate-500 mt-0.5">Langkah 1 dari 2 &middot; Detail Produk</p>
        </div>
        <button type="button" onclick="tutupModal()" aria-label="Tutup modal"
                class="w-8 h-8 rounded-full bg-slate-100 text-slate-500 hover:text-slate-900 flex items-center justify-center cursor-pointer">
          &times;
        </button>
      </div>

      <!-- Progress Stepper -->
      <div class="flex items-center gap-3 mt-5 mb-6">
        <div class="flex items-center gap-2">
          <span id="dotStep1" class="step-dot active">1</span>
          <span class="text-xs font-semibold text-slate-900">Produk</span>
        </div>
        <div id="lineStep" class="step-line"></div>
        <div class="flex items-center gap-2">
          <span id="dotStep2" class="step-dot">2</span>
          <span class="text-xs font-medium text-slate-500">Kirim DIY</span>
        </div>
      </div>

      <?php if (!empty($errorForm)): ?>
        <div class="mb-5 p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs space-y-1">
          <?php foreach ($errorForm as $err): ?>
            <p>&bull; <?= e($err) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form id="formPesanan" method="POST" action="index.php">
        <input type="hidden" name="csrf_token" value="<?= e($csrf) ?>">
        <input type="hidden" name="aksi" value="buat_pesanan">
        <input type="hidden" name="produk_id" id="m_produk_id" value="<?= (int) ($_POST['produk_id'] ?? 0) ?>">
        <input type="hidden" name="tipe_pesanan" id="m_tipe_pesanan" value="<?= e($_POST['tipe_pesanan'] ?? 'tersedia') ?>">

        <!-- LANGKAH 1 -->
        <div id="langkah1">
          <div class="field-stack">
            <div id="previewProduk" class="flex items-center gap-3.5 p-3 rounded-2xl bg-slate-50 border border-slate-200">
              <img id="m_foto" src="assets/img/vas-klasik.jpg" alt="" class="w-16 h-16 rounded-xl object-cover bg-slate-200 shrink-0">
              <div class="min-w-0">
                <p id="m_nama_label" class="font-bold text-slate-900 text-sm truncate">Produk Gerabah</p>
                <p id="m_harga_label" class="text-xs font-semibold text-[#C2410C] mt-0.5 tabular"></p>
              </div>
            </div>

            <div id="bungkusNamaCustom" class="field-group hidden">
              <label for="nama_produk_custom" class="field-label">Bentuk Gerabah Custom</label>
              <input type="text" id="nama_produk_custom" name="nama_produk_custom"
                     value="<?= e($_POST['nama_produk_custom'] ?? '') ?>"
                     placeholder="Contoh: Pot bonsai oval diameter 40 cm" class="ui-input">
            </div>

            <div class="field-group">
              <label for="jumlah" class="field-label">Jumlah (Unit)</label>
              <div class="flex items-center gap-2">
                <button type="button" onclick="ubahJumlah(-1)" class="btn btn-outline btn-sm w-10 h-10 p-0 text-base">&minus;</button>
                <input type="number" id="jumlah" name="jumlah" min="1" max="1000" required
                       value="<?= e((string) ($_POST['jumlah'] ?? '1')) ?>"
                       oninput="perbaruiEstimasi()" class="ui-input text-center font-bold tabular">
                <button type="button" onclick="ubahJumlah(1)" class="btn btn-outline btn-sm w-10 h-10 p-0 text-base">+</button>
              </div>
              <p id="infoEstimasi" class="text-xs font-semibold text-[#C2410C] tabular"></p>
            </div>

            <div class="field-group">
              <label for="catatan" class="field-label">
                Catatan <span id="labelWajibCustom" class="font-normal text-slate-400">(opsional)</span>
              </label>
              <textarea id="catatan" name="catatan" rows="2"
                        placeholder="Ukuran, warna, atau detail custom" class="ui-input"><?= e($_POST['catatan'] ?? '') ?></textarea>
            </div>
          </div>

          <div class="form-actions flex items-center justify-end gap-2.5">
            <button type="button" onclick="tutupModal()" class="btn btn-neutral">Batal</button>
            <button type="button" onclick="keLangkah(2)" class="btn btn-brand">Lanjut ke Pengiriman</button>
          </div>
        </div>

        <!-- LANGKAH 2 -->
        <div id="langkah2" class="hidden">
          <div class="field-stack">
            <div class="field-group">
              <label for="nama_pelanggan" class="field-label">Nama Pemesan</label>
              <input type="text" id="nama_pelanggan" name="nama_pelanggan" required
                     value="<?= e($_POST['nama_pelanggan'] ?? '') ?>"
                     placeholder="Nama lengkap Anda" class="ui-input">
            </div>

            <div class="field-group">
              <label for="no_hp" class="field-label">Nomor WhatsApp</label>
              <input type="tel" id="no_hp" name="no_hp" inputmode="tel" required
                     value="<?= e($_POST['no_hp'] ?? '') ?>"
                     placeholder="0812-3456-7890"
                     oninput="maskNoHp(this)" class="ui-input tabular">
            </div>

            <div class="field-group">
              <label for="wilayah" class="field-label">Wilayah Kirim (Khusus D.I. Yogyakarta)</label>
              <select id="wilayah" name="wilayah" required onchange="cekWilayah(true)" class="ui-input">
                <option value="">-- Pilih Kabupaten / Kota --</option>
                <?php foreach (WILAYAH_DIY as $w): ?>
                  <option value="<?= e($w) ?>" <?= ($_POST['wilayah'] ?? '') === $w ? 'selected' : '' ?>><?= e($w) ?></option>
                <?php endforeach; ?>
                <option value="LUAR_DIY" <?= ($_POST['wilayah'] ?? '') === 'LUAR_DIY' ? 'selected' : '' ?>>Di Luar D.I. Yogyakarta</option>
              </select>
              <p id="peringatanLuarDiy" class="hidden text-xs font-medium text-rose-600 mt-1">
                Pengiriman hanya melayani wilayah D.I. Yogyakarta (gerabah mudah pecah).
              </p>
            </div>

            <div class="field-group">
              <label for="alamat" class="field-label">Alamat Lengkap</label>
              <textarea id="alamat" name="alamat" rows="2" required
                        placeholder="Jalan, RT/RW, Kalurahan, Kecamatan" class="ui-input"><?= e($_POST['alamat'] ?? '') ?></textarea>
            </div>
          </div>

          <div class="form-actions flex items-center justify-between gap-2.5">
            <button type="button" onclick="keLangkah(1)" class="btn btn-neutral">Kembali</button>
            <button type="submit" id="btnKirimPesanan" class="btn btn-brand">Kirim Pesanan</button>
          </div>
        </div>
      </form>
    </div>
  </div>

  <script>
    let hargaAktif = 0;

    function filterKatalog(kat, btn) {
      document.querySelectorAll('.kartu-produk').forEach((el) => {
        el.classList.toggle('hidden', kat !== 'semua' && el.dataset.kat !== kat);
      });
      document.querySelectorAll('.tab-kat').forEach((b) => {
        b.classList.toggle('active', b === btn);
      });
    }

    function ubahJumlah(delta) {
      const inp = document.getElementById('jumlah');
      const next = Math.max(1, Math.min(1000, Number(inp.value || 1) + delta));
      inp.value = String(next);
      perbaruiEstimasi();
    }

    function bukaModalProduk(p) {
      hargaAktif = Number(p.harga || 0);
      document.getElementById('m_produk_id').value = String(p.id);
      document.getElementById('m_tipe_pesanan').value = p.kategori;
      document.getElementById('previewProduk').classList.remove('hidden');
      document.getElementById('bungkusNamaCustom').classList.add('hidden');
      document.getElementById('nama_produk_custom').value = '';
      document.getElementById('nama_produk_custom').required = false;

      document.getElementById('m_foto').src = p.foto;
      document.getElementById('m_nama_label').textContent = p.nama;
      document.getElementById('m_harga_label').textContent = hargaAktif > 0
        ? (p.kategori === 'custom' ? 'Mulai ' : '') + 'Rp ' + hargaAktif.toLocaleString('id-ID') + ' / ' + p.satuan
        : 'Harga sesuai desain (konfirmasi WA)';

      const isCustom = p.kategori === 'custom';
      document.getElementById('labelWajibCustom').textContent = isCustom ? '(wajib untuk custom)' : '(opsional)';
      document.getElementById('catatan').required = isCustom;

      perbaruiEstimasi();
      keLangkah(1);
      tampilModal(true);
    }

    function bukaModalCustom() {
      hargaAktif = 0;
      document.getElementById('m_produk_id').value = '0';
      document.getElementById('m_tipe_pesanan').value = 'custom';
      document.getElementById('previewProduk').classList.add('hidden');
      document.getElementById('bungkusNamaCustom').classList.remove('hidden');
      document.getElementById('nama_produk_custom').required = true;
      document.getElementById('labelWajibCustom').textContent = '(wajib ukuran/detail custom)';
      document.getElementById('catatan').required = true;

      perbaruiEstimasi();
      keLangkah(1);
      tampilModal(true);
    }

    function tampilModal(buka) {
      document.getElementById('modalPesan').classList.toggle('hidden', !buka);
      document.body.style.overflow = buka ? 'hidden' : '';
    }

    function tutupModal() {
      tampilModal(false);
    }

    document.getElementById('modalPesan').addEventListener('click', (e) => {
      if (e.target.id === 'modalPesan') tutupModal();
    });

    function keLangkah(step) {
      if (step === 2) {
        const tipe = document.getElementById('m_tipe_pesanan').value;
        const pid = Number(document.getElementById('m_produk_id').value || 0);
        const customNama = document.getElementById('nama_produk_custom').value.trim();
        const qty = Number(document.getElementById('jumlah').value || 0);
        const cat = document.getElementById('catatan').value.trim();

        if (pid === 0 && customNama === '') { document.getElementById('nama_produk_custom').focus(); return; }
        if (qty < 1) { document.getElementById('jumlah').focus(); return; }
        if (tipe === 'custom' && cat === '') { document.getElementById('catatan').focus(); return; }
      }

      document.getElementById('langkah1').classList.toggle('hidden', step !== 1);
      document.getElementById('langkah2').classList.toggle('hidden', step !== 2);
      document.getElementById('subModal').textContent = step === 1
        ? 'Langkah 1 dari 2 · Detail Produk'
        : 'Langkah 2 dari 2 · Pengiriman DIY';

      const d1 = document.getElementById('dotStep1');
      const d2 = document.getElementById('dotStep2');
      const line = document.getElementById('lineStep');

      d1.className = step === 1 ? 'step-dot active' : 'step-dot done';
      d1.textContent = step === 1 ? '1' : '✓';
      d2.className = step === 2 ? 'step-dot active' : 'step-dot';
      line.className = step === 2 ? 'step-line done' : 'step-line';
    }

    function perbaruiEstimasi() {
      const qty = Math.max(1, Number(document.getElementById('jumlah').value || 1));
      document.getElementById('infoEstimasi').textContent = hargaAktif > 0
        ? 'Estimasi subtotal: Rp ' + (hargaAktif * qty).toLocaleString('id-ID')
        : 'Harga dikonfirmasi via WhatsApp';
    }

    function maskNoHp(input) {
      const digits = input.value.replace(/\D/g, '').slice(0, 14);
      const parts = digits.match(/^(\d{0,4})(\d{0,4})(\d{0,6})$/);
      if (!parts) return;
      input.value = [parts[1], parts[2], parts[3]].filter(Boolean).join('-');
    }

    function cekWilayah(tampilAlert = false) {
      const luar = document.getElementById('wilayah').value === 'LUAR_DIY';
      document.getElementById('peringatanLuarDiy').classList.toggle('hidden', !luar);
      document.getElementById('btnKirimPesanan').disabled = luar;

      if (luar && tampilAlert && typeof Swal !== 'undefined') {
        Swal.fire({
          icon: 'warning',
          title: 'Di Luar Wilayah DIY',
          text: 'Pengiriman hanya melayani wilayah D.I. Yogyakarta karena gerabah mudah pecah.',
          confirmButtonText: 'Mengerti',
          confirmButtonColor: '#C2410C'
        });
      }
    }

    <?php if ($bukaModalOtomatis): ?>
    if (document.getElementById('m_produk_id').value === '0') {
      document.getElementById('previewProduk').classList.add('hidden');
      document.getElementById('bungkusNamaCustom').classList.remove('hidden');
    }
    keLangkah(2);
    cekWilayah(false);
    <?php endif; ?>

    <?php if ($pesanSuksesOrder): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({
        icon: 'success',
        title: 'Pesanan Tercatat',
        html: 'Kode pesanan Anda: <b><?= e($pesanSuksesOrder['kode']) ?></b>',
        confirmButtonText: 'Buka WhatsApp Pak Darno',
        confirmButtonColor: '#059669',
        showCancelButton: true,
        cancelButtonText: 'Tutup',
        cancelButtonColor: '#64748B'
      }).then((res) => {
        if (res.isConfirmed) window.open(<?= json_encode($pesanSuksesOrder['wa_link']) ?>, '_blank', 'noopener');
      });
    }
    <?php endif; ?>

    <?php if ($flash): ?>
    if (typeof Swal !== 'undefined') {
      Swal.fire({ toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, icon: <?= json_encode($flash['tipe']) ?>, title: <?= json_encode($flash['judul']) ?>, text: <?= json_encode($flash['pesan']) ?> });
    }
    <?php endif; ?>
  </script>
</body>
</html>
