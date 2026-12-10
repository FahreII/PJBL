<?php
declare(strict_types=1);

require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/functions.php';

wajib_login();
$pdo = db();
pastikan_kolom_ulasan($pdo);

$id = (int) ($_GET['id'] ?? 0);
$pesanan = null;
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM pesanan WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $pesanan = $stmt->fetch() ?: null;
}

if (!$pesanan) {
    set_flash('error', 'Pesanan tidak ditemukan', 'Data pesanan untuk nota tidak tersedia.');
    header('Location: pesanan.php');
    exit;
}

$rekeningBank = ambil_rekening_bank($pdo);
$waTampil = preg_replace('/^62(\d{3})(\d{4})(\d+)$/', '+62 $1-$2-$3', UMKM_WHATSAPP) ?: ('+' . UMKM_WHATSAPP);
$urlPantau = !empty($pesanan['tracking_token']) ? buat_url_pantau((string) $pesanan['tracking_token']) : '';
$qty = max(1, (int) $pesanan['jumlah']);
$subtotalAwal = max(0, (int) $pesanan['total_estimasi']);
$ongkirAwal = isset($pesanan['ongkir_estimasi']) && $pesanan['ongkir_estimasi'] !== null ? max(0, (int) $pesanan['ongkir_estimasi']) : 0;
$statusBayarAwal = ((int) ($pesanan['sudah_dicatat_kas'] ?? 0) === 1 || $pesanan['status'] === 'selesai')
    ? 'lunas'
    : 'belum';
$metodeLabel = label_metode_bayar((string) ($pesanan['metode_bayar'] ?? 'konfirmasi_wa'));
$tanggalNota = date('d M Y', strtotime((string) $pesanan['dibuat_pada']));
$noHpWa = normalisasi_no_hp((string) ($pesanan['no_hp'] ?? ''));
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Nota <?= e($pesanan['kode_pesanan']) ?> — <?= e(UMKM_NAMA) ?></title>
  <link rel="icon" type="image/jpeg" href="../assets/img/logo-pak-darno.jpg">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,600;9..144,700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
  <link rel="stylesheet" href="<?= e(url_aset('assets/app.css', '../')) ?>">
  <style>
    @page {
      size: A4 portrait;
      margin: 14mm;
    }
    @media print {
      body {
        background: #FFFFFF !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
      }
      .no-print {
        display: none !important;
      }
      #lembarNota {
        box-shadow: none !important;
        border: none !important;
        border-radius: 0 !important;
        margin: 0 !important;
        padding: 0 !important;
        max-width: 100% !important;
      }
    }
  </style>
</head>
<body class="admin-body min-h-screen py-5 sm:py-8 px-3.5 sm:px-6">

  <div class="max-w-2xl mx-auto space-y-4">
    <!-- Bar Aksi & Penyesuaian Nominal Final (tidak ikut tercetak) -->
    <div class="no-print space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="pesanan.php" class="btn btn-outline btn-sm">
          <svg class="w-3.5 h-3.5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 18-6-6 6-6"/></svg>
          <span>Pesanan</span>
        </a>
        <div class="flex items-center gap-2">
          <button type="button" onclick="kirimNotaWa()" class="btn btn-emerald btn-sm">
            Kirim WA
          </button>
          <button type="button" onclick="window.print()" class="btn btn-brand btn-sm">
            Cetak / PDF
          </button>
        </div>
      </div>

      <div class="bg-white rounded-2xl border border-slate-200 p-3.5 sm:p-4 grid grid-cols-2 sm:grid-cols-4 gap-3">
        <div class="field-group">
          <label for="inSubtotal" class="field-label text-[11px]">Subtotal Barang (Rp)</label>
          <input type="text" id="inSubtotal" inputmode="numeric"
                 value="<?= e(number_format($subtotalAwal, 0, ',', '.')) ?>"
                 oninput="maskRibuan(this); perbaruiNota()" class="ui-input py-2 text-xs tabular font-semibold">
        </div>

        <div class="field-group">
          <label for="inOngkir" class="field-label text-[11px]">Ongkir Final (Rp)</label>
          <input type="text" id="inOngkir" inputmode="numeric"
                 value="<?= e(number_format($ongkirAwal, 0, ',', '.')) ?>"
                 oninput="maskRibuan(this); perbaruiNota()" class="ui-input py-2 text-xs tabular font-semibold">
        </div>

        <div class="field-group">
          <label for="inStatusBayar" class="field-label text-[11px]">Status Bayar</label>
          <select id="inStatusBayar" onchange="perbaruiNota()" class="ui-input py-2 text-xs font-semibold">
            <option value="lunas" <?= $statusBayarAwal === 'lunas' ? 'selected' : '' ?>>LUNAS</option>
            <option value="dp">DP</option>
            <option value="belum" <?= $statusBayarAwal === 'belum' ? 'selected' : '' ?>>BELUM LUNAS</option>
          </select>
        </div>

        <div id="wrapInDp" class="field-group hidden">
          <label for="inDp" class="field-label text-[11px]">Nominal DP (Rp)</label>
          <input type="text" id="inDp" inputmode="numeric" value="0"
                 oninput="maskRibuan(this); perbaruiNota()" class="ui-input py-2 text-xs tabular font-semibold">
        </div>

        <div id="wrapInCatatan" class="field-group">
          <label for="inCatatan" class="field-label text-[11px]">Catatan Nota</label>
          <input type="text" id="inCatatan" maxlength="100" placeholder="Mis. Packing kayu"
                 oninput="perbaruiNota()" class="ui-input py-2 text-xs">
        </div>
      </div>
    </div>

    <!-- Lembar Nota Resmi (Siap Cetak / Simpan PDF) -->
    <article id="lembarNota" class="bg-white rounded-2xl border border-[#E7E2D8] shadow-sm p-6 sm:p-9 space-y-6 text-[#1C1917]">
      <!-- Kop Bengkel -->
      <header class="flex flex-wrap items-start justify-between gap-4 pb-5 border-b border-[#E7E2D8]">
        <div class="flex items-start gap-3 min-w-0">
          <img src="../assets/img/logo-pak-darno-dark.png" alt="Logo <?= e(UMKM_NAMA) ?>" class="h-11 w-auto object-contain shrink-0">
          <div class="min-w-0">
            <h1 class="font-display text-lg sm:text-xl font-semibold text-[#1C1917] leading-tight"><?= e(UMKM_NAMA) ?></h1>
            <p class="text-[11.5px] text-[#78716C] mt-0.5"><?= e(UMKM_ALAMAT) ?></p>
            <p class="text-[11.5px] text-[#78716C] tabular">WA <?= e($waTampil) ?> &middot; IG <?= e(UMKM_INSTAGRAM_HANDLE) ?></p>
          </div>
        </div>

        <div class="text-left sm:text-right shrink-0">
          <p class="text-[11px] font-bold uppercase tracking-[0.16em] text-[#B83D12]">Nota Pesanan</p>
          <p class="font-mono text-sm sm:text-base font-extrabold text-[#1C1917] tabular mt-0.5"><?= e($pesanan['kode_pesanan']) ?></p>
          <p class="text-xs text-[#78716C] mt-0.5 tabular"><?= e($tanggalNota) ?></p>
          <span id="notaBadgeBayar" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wider mt-2"></span>
        </div>
      </header>

      <!-- Info Pelanggan & Pesanan -->
      <section class="grid sm:grid-cols-2 gap-4 text-xs">
        <div class="space-y-1">
          <p class="text-[10.5px] font-bold uppercase tracking-wider text-[#78716C]">Kepada</p>
          <p class="text-sm font-bold text-[#1C1917]"><?= e($pesanan['nama_pelanggan']) ?></p>
          <p class="text-[#44403C] tabular"><?= e($pesanan['no_hp']) ?></p>
          <p class="text-[#44403C] leading-relaxed"><?= e($pesanan['alamat']) ?>, <?= e($pesanan['wilayah']) ?></p>
        </div>

        <div class="space-y-1 sm:text-right">
          <p class="text-[10.5px] font-bold uppercase tracking-wider text-[#78716C]">Pembayaran &amp; Status</p>
          <p class="font-semibold text-[#1C1917]"><?= e($metodeLabel) ?></p>
          <p class="text-[#44403C]">Status: <strong class="text-[#1C1917]"><?= e(STATUS_PESANAN[$pesanan['status']] ?? $pesanan['status']) ?></strong></p>
          <?php if (!empty($pesanan['estimasi_sampai'])): ?>
            <p class="text-[#44403C]">Estimasi: <?= e($pesanan['estimasi_sampai']) ?></p>
          <?php endif; ?>
        </div>
      </section>

      <!-- Tabel Rincian Barang -->
      <section class="overflow-x-auto">
        <table class="w-full text-xs border-collapse">
          <thead>
            <tr class="border-y border-[#E7E2D8] bg-[#FAF9F6] text-[10.5px] font-bold uppercase tracking-wider text-[#78716C]">
              <th class="py-2.5 px-3 text-left">Item</th>
              <th class="py-2.5 px-3 text-center w-16">Qty</th>
              <th class="py-2.5 px-3 text-right w-28">Harga</th>
              <th class="py-2.5 px-3 text-right w-32">Subtotal</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#F0ECE4]">
            <tr>
              <td class="py-3 px-3 align-top">
                <p class="font-bold text-[#1C1917] text-[13px]"><?= e($pesanan['nama_produk']) ?></p>
                <?php if (!empty($pesanan['catatan'])): ?>
                  <p class="text-[11px] text-[#78716C] mt-0.5"><?= e($pesanan['catatan']) ?></p>
                <?php endif; ?>
              </td>
              <td class="py-3 px-3 text-center align-top font-semibold tabular"><?= $qty ?></td>
              <td id="notaHargaSatuan" class="py-3 px-3 text-right align-top tabular text-[#44403C]"></td>
              <td id="notaSubtotalBaris" class="py-3 px-3 text-right align-top font-bold tabular text-[#1C1917]"></td>
            </tr>
          </tbody>
        </table>
      </section>

      <!-- Ringkasan Total -->
      <section class="flex justify-end">
        <div class="w-full sm:w-72 space-y-2 text-xs">
          <div class="flex items-center justify-between gap-3">
            <span class="text-[#78716C]">Subtotal Barang</span>
            <span id="notaSubtotal" class="font-semibold text-[#1C1917] tabular"></span>
          </div>
          <div class="flex items-center justify-between gap-3">
            <span class="text-[#78716C]">Ongkos Kirim</span>
            <span id="notaOngkir" class="font-semibold text-[#1C1917] tabular"></span>
          </div>
          <div class="pt-2.5 border-t border-[#E7E2D8] flex items-center justify-between gap-3">
            <span class="text-sm font-bold text-[#1C1917]">Total</span>
            <span id="notaTotal" class="text-base font-extrabold text-[#B83D12] tabular"></span>
          </div>
          <div id="notaBarisDp" class="hidden pt-2 border-t border-dashed border-[#E7E2D8] space-y-1.5">
            <div class="flex items-center justify-between gap-3">
              <span class="text-[#78716C]">Dibayar (DP)</span>
              <span id="notaDpNilai" class="font-semibold text-emerald-700 tabular"></span>
            </div>
            <div class="flex items-center justify-between gap-3">
              <span class="font-bold text-[#1C1917]">Sisa Tagihan</span>
              <span id="notaSisaNilai" class="font-extrabold text-[#1C1917] tabular"></span>
            </div>
          </div>
        </div>
      </section>

      <!-- Catatan Opsional & Info Rekening (jika belum lunas) -->
      <p id="notaCatatanTampil" class="hidden text-xs text-[#44403C] bg-[#FAF9F6] border border-[#E7E2D8] rounded-xl px-3.5 py-2.5"></p>

      <?php if ($rekeningBank['aktif']): ?>
        <div id="notaInfoRekening" class="hidden text-xs bg-[#FAF9F6] border border-[#E7E2D8] rounded-xl px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
          <span class="text-[#78716C]">Transfer <?= e($rekeningBank['bank']) ?></span>
          <span class="font-mono font-bold text-[#1C1917] tabular"><?= e($rekeningBank['rekening']) ?> &middot; a.n. <?= e($rekeningBank['atas_nama']) ?></span>
        </div>
      <?php endif; ?>

      <footer class="pt-5 border-t border-[#E7E2D8] flex flex-wrap items-center justify-between gap-2 text-[11px] text-[#78716C]">
        <span><?= e(UMKM_LOKASI) ?>, Bantul, D.I. Yogyakarta</span>
        <span>Terima kasih atas kepercayaan Anda.</span>
      </footer>
    </article>
  </div>

  <script>
    const NOTA_DATA = <?= json_encode([
        'kode'       => (string) $pesanan['kode_pesanan'],
        'nama'       => (string) $pesanan['nama_pelanggan'],
        'no_hp_wa'   => $noHpWa,
        'produk'     => (string) $pesanan['nama_produk'],
        'qty'        => $qty,
        'wilayah'    => (string) $pesanan['wilayah'],
        'metode'     => $metodeLabel,
        'tanggal'    => $tanggalNota,
        'pantau_url' => $urlPantau,
        'umkm'       => UMKM_NAMA,
        'rekening'   => $rekeningBank,
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    function parseAngka(id) {
      const val = (document.getElementById(id)?.value || '').replace(/\D/g, '');
      return val ? Number(val) : 0;
    }

    function fmtRp(n) {
      return 'Rp ' + Math.max(0, Math.round(n)).toLocaleString('id-ID');
    }

    function maskRibuan(input) {
      const digits = input.value.replace(/\D/g, '');
      input.value = digits ? Number(digits).toLocaleString('id-ID') : '0';
    }

    function ambilStateNota() {
      const subtotal = parseAngka('inSubtotal');
      const ongkir = parseAngka('inOngkir');
      const total = subtotal + ongkir;
      const status = document.getElementById('inStatusBayar').value;
      const dp = status === 'dp' ? Math.min(total, parseAngka('inDp')) : 0;
      const sisa = Math.max(0, total - dp);
      const catatan = (document.getElementById('inCatatan')?.value || '').trim();
      return { subtotal, ongkir, total, status, dp, sisa, catatan };
    }

    function perbaruiNota() {
      const s = ambilStateNota();
      const satuan = NOTA_DATA.qty > 0 ? Math.round(s.subtotal / NOTA_DATA.qty) : s.subtotal;

      document.getElementById('notaHargaSatuan').textContent = s.subtotal > 0 ? fmtRp(satuan) : '-';
      document.getElementById('notaSubtotalBaris').textContent = fmtRp(s.subtotal);
      document.getElementById('notaSubtotal').textContent = fmtRp(s.subtotal);
      document.getElementById('notaOngkir').textContent = s.ongkir > 0 ? fmtRp(s.ongkir) : 'Rp 0';
      document.getElementById('notaTotal').textContent = fmtRp(s.total);

      const badge = document.getElementById('notaBadgeBayar');
      if (s.status === 'lunas') {
        badge.textContent = 'LUNAS';
        badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wider mt-2 bg-emerald-50 text-emerald-700 border border-emerald-200';
      } else if (s.status === 'dp') {
        badge.textContent = 'DP';
        badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wider mt-2 bg-amber-50 text-amber-800 border border-amber-200';
      } else {
        badge.textContent = 'BELUM LUNAS';
        badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold tracking-wider mt-2 bg-slate-100 text-slate-700 border border-slate-200';
      }

      document.getElementById('wrapInDp').classList.toggle('hidden', s.status !== 'dp');
      document.getElementById('wrapInCatatan').classList.toggle('col-span-2', s.status === 'dp');
      document.getElementById('wrapInCatatan').classList.toggle('sm:col-span-4', s.status === 'dp');

      const barisDp = document.getElementById('notaBarisDp');
      barisDp.classList.toggle('hidden', s.status !== 'dp');
      if (s.status === 'dp') {
        document.getElementById('notaDpNilai').textContent = fmtRp(s.dp);
        document.getElementById('notaSisaNilai').textContent = fmtRp(s.sisa);
      }

      const catEl = document.getElementById('notaCatatanTampil');
      if (s.catatan) {
        catEl.textContent = 'Catatan: ' + s.catatan;
        catEl.classList.remove('hidden');
      } else {
        catEl.classList.add('hidden');
      }

      const rekEl = document.getElementById('notaInfoRekening');
      if (rekEl) rekEl.classList.toggle('hidden', s.status === 'lunas');
    }

    function kirimNotaWa() {
      const s = ambilStateNota();
      const labelStatus = s.status === 'lunas' ? 'LUNAS' : (s.status === 'dp' ? 'DP' : 'BELUM LUNAS');
      const baris = [
        '*NOTA PESANAN — ' + NOTA_DATA.umkm + '*',
        'No. Nota: ' + NOTA_DATA.kode,
        'Tanggal: ' + NOTA_DATA.tanggal,
        'Pembeli: ' + NOTA_DATA.nama,
        '',
        '• Produk: ' + NOTA_DATA.produk + ' × ' + NOTA_DATA.qty,
        '• Subtotal: ' + fmtRp(s.subtotal),
        '• Ongkir: ' + fmtRp(s.ongkir),
        '• *Total: ' + fmtRp(s.total) + '*',
        '• Status: *' + labelStatus + '* (' + NOTA_DATA.metode + ')',
      ];
      if (s.status === 'dp') {
        baris.push('• Dibayar (DP): ' + fmtRp(s.dp));
        baris.push('• Sisa Tagihan: ' + fmtRp(s.sisa));
      }
      if (s.catatan) {
        baris.push('• Catatan: ' + s.catatan);
      }
      if (s.status !== 'lunas' && NOTA_DATA.rekening && NOTA_DATA.rekening.aktif) {
        baris.push('', 'Rekening ' + NOTA_DATA.rekening.bank + ': ' + NOTA_DATA.rekening.rekening + ' a.n. ' + NOTA_DATA.rekening.atas_nama);
      }
      if (NOTA_DATA.pantau_url) {
        baris.push('', 'Link pantau: ' + NOTA_DATA.pantau_url);
      }
      baris.push('', 'Terima kasih! — ' + NOTA_DATA.umkm);

      window.open('https://wa.me/' + NOTA_DATA.no_hp_wa + '?text=' + encodeURIComponent(baris.join('\n')), '_blank', 'noopener');
    }

    perbaruiNota();
  </script>
</body>
</html>
