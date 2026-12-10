-- Database: Rumah Gerabah Pak Darno (PjBL Ketahanan Teknologi)
-- Kompatibel dengan MySQL 8.0 / MariaDB di Laragon 6.0

CREATE DATABASE IF NOT EXISTS gerabah_darno
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE gerabah_darno;

-- 1. Akun Admin (Owner & Keluarga)
CREATE TABLE IF NOT EXISTS admin (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nama_lengkap VARCHAR(100) NOT NULL,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 1b. Kode Pemulihan Sekali Pakai Admin (disimpan dalam bentuk hash bcrypt)
CREATE TABLE IF NOT EXISTS admin_recovery_code (
  id INT AUTO_INCREMENT PRIMARY KEY,
  admin_id INT NOT NULL,
  code_hash VARCHAR(255) NOT NULL,
  dipakai_pada TIMESTAMP NULL DEFAULT NULL,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_recovery_admin (admin_id, dipakai_pada),
  CONSTRAINT fk_recovery_admin FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2. Katalog Produk (Tersedia & Contoh Custom)
CREATE TABLE IF NOT EXISTS produk (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nama VARCHAR(120) NOT NULL,
  kategori ENUM('tersedia', 'custom') NOT NULL DEFAULT 'tersedia',
  harga INT UNSIGNED NOT NULL DEFAULT 0,
  satuan VARCHAR(30) NOT NULL DEFAULT 'pcs',
  stok INT UNSIGNED NOT NULL DEFAULT 10,
  tinggi_cm VARCHAR(30) DEFAULT NULL,
  lebar_cm VARCHAR(30) DEFAULT NULL,
  diameter_cm VARCHAR(30) DEFAULT NULL,
  deskripsi TEXT NOT NULL,
  foto VARCHAR(255) DEFAULT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  is_sold TINYINT(1) NOT NULL DEFAULT 0,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2b. Varian Ukuran Produk (Opsional — multi-ukuran dengan harga & stok masing-masing)
CREATE TABLE IF NOT EXISTS produk_varian (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produk_id INT NOT NULL,
  label VARCHAR(80) NOT NULL,
  tinggi_cm VARCHAR(30) DEFAULT NULL,
  diameter_cm VARCHAR(30) DEFAULT NULL,
  harga INT UNSIGNED NOT NULL DEFAULT 0,
  stok INT UNSIGNED NOT NULL DEFAULT 0,
  urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_varian_produk (produk_id, urutan),
  CONSTRAINT fk_varian_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2c. Galeri Foto Tambahan Produk (1 foto utama + maks. 4 foto tambahan = maks. 5 foto/produk)
CREATE TABLE IF NOT EXISTS produk_foto (
  id INT AUTO_INCREMENT PRIMARY KEY,
  produk_id INT NOT NULL,
  path VARCHAR(255) NOT NULL,
  urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_foto_produk (produk_id, urutan),
  CONSTRAINT fk_foto_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. Pesanan Pelanggan (Khusus Wilayah D.I. Yogyakarta)
CREATE TABLE IF NOT EXISTS pesanan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kode_pesanan VARCHAR(30) NOT NULL UNIQUE,
  produk_id INT DEFAULT NULL,
  varian_id INT DEFAULT NULL,
  tipe_pesanan ENUM('tersedia', 'custom') NOT NULL DEFAULT 'tersedia',
  nama_produk VARCHAR(150) NOT NULL,
  harga_satuan INT UNSIGNED NOT NULL DEFAULT 0,
  jumlah INT UNSIGNED NOT NULL DEFAULT 1,
  total_estimasi BIGINT UNSIGNED NOT NULL DEFAULT 0,
  nama_pelanggan VARCHAR(100) NOT NULL,
  no_hp VARCHAR(25) NOT NULL,
  wilayah VARCHAR(60) NOT NULL,
  alamat TEXT NOT NULL,
  latitude DECIMAL(10, 7) DEFAULT NULL,
  longitude DECIMAL(10, 7) DEFAULT NULL,
  jarak_km DECIMAL(6, 2) DEFAULT NULL,
  ongkir_estimasi INT UNSIGNED DEFAULT NULL,
  catatan TEXT DEFAULT NULL,
  foto_referensi VARCHAR(255) DEFAULT NULL,
  metode_bayar ENUM('qris', 'transfer_bank', 'konfirmasi_wa') NOT NULL DEFAULT 'konfirmasi_wa',
  bukti_bayar VARCHAR(255) DEFAULT NULL,
  estimasi_sampai VARCHAR(120) DEFAULT NULL,
  status ENUM('baru', 'diproses', 'dikirim', 'selesai', 'dibatalkan') NOT NULL DEFAULT 'baru',
  sudah_dicatat_kas TINYINT(1) NOT NULL DEFAULT 0,
  tracking_token VARCHAR(64) DEFAULT NULL UNIQUE,
  review_token VARCHAR(64) DEFAULT NULL UNIQUE,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_pesanan_status (status),
  INDEX idx_pesanan_dibuat (dibuat_pada),
  INDEX idx_pesanan_varian (varian_id),
  CONSTRAINT fk_pesanan_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL,
  CONSTRAINT fk_pesanan_varian FOREIGN KEY (varian_id) REFERENCES produk_varian(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 4. Pembukuan Kas (Pemasukan & Pengeluaran)
CREATE TABLE IF NOT EXISTS kas (
  id INT AUTO_INCREMENT PRIMARY KEY,
  tanggal DATE NOT NULL,
  jenis ENUM('masuk', 'keluar') NOT NULL,
  nominal BIGINT UNSIGNED NOT NULL,
  keterangan VARCHAR(255) NOT NULL,
  jumlah_unit INT UNSIGNED NOT NULL DEFAULT 0,
  pesanan_id INT DEFAULT NULL,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kas_tanggal (tanggal),
  INDEX idx_kas_jenis (jenis),
  CONSTRAINT fk_kas_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. Ulasan Produk Pelanggan (Terverifikasi dari Pesanan Selesai)
CREATE TABLE IF NOT EXISTS ulasan (
  id INT AUTO_INCREMENT PRIMARY KEY,
  pesanan_id INT DEFAULT NULL UNIQUE,
  produk_id INT DEFAULT NULL,
  nama_pelanggan VARCHAR(100) NOT NULL,
  rating TINYINT UNSIGNED NOT NULL,
  komentar TEXT NOT NULL,
  dibuat_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_ulasan_pesanan FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE SET NULL,
  CONSTRAINT fk_ulasan_produk FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. Pengaturan Toko (Tarif Estimasi Ongkir yang Dapat Diatur Mandiri oleh Pak Darno)
CREATE TABLE IF NOT EXISTS pengaturan (
  kunci VARCHAR(50) PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL,
  diperbarui_pada TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT IGNORE INTO pengaturan (kunci, nilai) VALUES
('ongkir_zona_1', '10000'),
('ongkir_zona_2', '20000'),
('ongkir_zona_3', '35000'),
('ongkir_maks_unit', '5'),
('bank_nama', ''),
('bank_rekening', ''),
('bank_atas_nama', '');

-- =====================================================================
-- DATA AWAL (SEED)
-- Akun login default -> username: admin | password: darno2026
-- =====================================================================
INSERT IGNORE INTO admin (username, password_hash, nama_lengkap) VALUES
('admin', '$2y$10$LPSBuEM9Dy78ZaU4hDAC..k9GEjNXSkADcx6gplIzOt5USKmJhE5q', 'Pak Darno (Pemilik)');

INSERT INTO produk (nama, kategori, harga, satuan, stok, tinggi_cm, lebar_cm, diameter_cm, deskripsi, foto)
SELECT nama, kategori, harga, satuan, stok, tinggi_cm, lebar_cm, diameter_cm, deskripsi, foto FROM (
  SELECT 'Vas Bunga Tanah Liat Klasik' AS nama, 'tersedia' AS kategori, 45000 AS harga, 'pcs' AS satuan, 15 AS stok,
         '30' AS tinggi_cm, '18' AS lebar_cm, '16' AS diameter_cm,
         'Vas bunga kerajinan tangan asli Kasongan, finishing natural tahan lama untuk ruang tamu.' AS deskripsi,
         'assets/img/vas-klasik.jpg' AS foto
  UNION ALL
  SELECT 'Pot Kecil Minimalis', 'tersedia', 25000, 'pcs', 25,
         '14', '15', '15',
         'Pot tanah liat berpori baik untuk tanaman hias meja dan sukulen.',
         'assets/img/pot-minimalis.jpg'
  UNION ALL
  SELECT 'Guci Hias Ukir Kasongan', 'tersedia', 120000, 'pcs', 8,
         '50', '28', '24',
         'Guci sudut ruangan dengan motif ukir tangan khas sentra gerabah Kasongan.',
         'assets/img/guci-ukir.jpg'
  UNION ALL
  SELECT 'Tungku Pizza Tanah Liat (Custom)', 'custom', 650000, 'unit', 0,
         'Custom', 'Custom', 'Custom',
         'Contoh pesanan custom tungku pizza tanah liat tebal tahan panas untuk kafe maupun rumah tangga. Ukuran bisa disesuaikan.',
         'assets/img/tungku-pizza.jpg'
  UNION ALL
  SELECT 'Tungku BBQ Gerabah (Custom)', 'custom', 280000, 'unit', 0,
         'Custom', 'Custom', 'Custom',
         'Contoh pesanan custom panggangan BBQ dari tanah liat pilihan yang menjaga bara tetap stabil. Bentuk & diameter bisa request.',
         'assets/img/tungku-bbq.jpg'
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM produk LIMIT 1);

INSERT INTO kas (tanggal, jenis, nominal, keterangan, jumlah_unit)
SELECT tanggal, jenis, nominal, keterangan, jumlah_unit FROM (
  SELECT DATE_SUB(CURDATE(), INTERVAL 62 DAY) AS tanggal, 'masuk' AS jenis, 450000 AS nominal, 'Contoh: Penjualan 10 Vas Bunga Klasik (Kunjungan Toko)' AS keterangan, 10 AS jumlah_unit
  UNION ALL
  SELECT DATE_SUB(CURDATE(), INTERVAL 58 DAY), 'keluar', 180000, 'Contoh: Pembelian bahan baku tanah liat & kayu bakar', 0
  UNION ALL
  SELECT DATE_SUB(CURDATE(), INTERVAL 33 DAY), 'masuk', 650000, 'Contoh: Pesanan Custom 1 Tungku Pizza (Kafe Sleman)', 1
  UNION ALL
  SELECT DATE_SUB(CURDATE(), INTERVAL 29 DAY), 'keluar', 210000, 'Contoh: Pembelian pasir halus & bahan finishing cat', 0
  UNION ALL
  SELECT DATE_SUB(CURDATE(), INTERVAL 5 DAY), 'masuk', 375000, 'Contoh: Penjualan 15 Pot Kecil Minimalis (Bantul)', 15
  UNION ALL
  SELECT DATE_SUB(CURDATE(), INTERVAL 2 DAY), 'keluar', 125000, 'Contoh: Pembelian kardus & jerami pengemasan', 0
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM kas LIMIT 1);

INSERT INTO ulasan (produk_id, nama_pelanggan, rating, komentar)
SELECT p.id, 'Siti Rahmawati', 5, 'Vas bunganya rapi, tebal, dan pengemasan ke Sleman aman tanpa retak.'
FROM produk p WHERE p.nama LIKE 'Vas Bunga%' AND NOT EXISTS (SELECT 1 FROM ulasan LIMIT 1)
LIMIT 1;

INSERT INTO ulasan (produk_id, nama_pelanggan, rating, komentar)
SELECT p.id, 'Budi Santoso', 5, 'Pesan custom tungku pizza sesuai ukuran yang diminta, hasilnya memuaskan.'
FROM produk p WHERE p.nama LIKE 'Tungku Pizza%' AND (SELECT COUNT(*) FROM ulasan) < 2
LIMIT 1;
