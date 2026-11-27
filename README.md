# Website Minimalis & Pembukuan — Rumah Gerabah Pak Darno

Website profil usaha, katalog produk (tersedia & *custom*), pemesanan khusus wilayah **D.I. Yogyakarta** (*direct-to-WhatsApp*), ulasan pelanggan, serta panel admin pembukuan kas untuk **Rumah Gerabah Pak Darno** (Kasongan, Bantul).

## Tech Stack (Sesuai Bab 3)
* **PHP 8** + **MySQL / MariaDB** (**Laragon 6.0**)
* **HTML5**, **CSS3**, **Tailwind CSS 4** (CDN)
* **JavaScript**, **SweetAlert2**, **Chart.js**

## Cara Menjalankan di Laragon 6.0

1. **Jalankan Laragon** → klik **Start All** (pastikan Apache & MySQL aktif).
2. **Impor Database:**
   * Buka **HeidiSQL** (tombol *Database* di Laragon) atau phpMyAdmin.
   * Buka file `database.sql` lalu jalankan (*Execute*) untuk membuat database `gerabah_darno` beserta data awalnya.
3. **Arahkan Proyek ke Laragon (pilih salah satu):**
   * **Opsi A (Disarankan):** Ubah *Document Root* Laragon ke `C:\pjbl`, atau salin folder `c:\pjbl` ke `C:\laragon\www\gerabah-darno` lalu akses `http://localhost/gerabah-darno/`.
   * **Opsi B (Cepat tanpa pindah folder):** Jalankan PHP server bawaan Laragon dari terminal:
     ```powershell
     C:\laragon\bin\php\php-8.1.10-Win32-vs16-x64\php.exe -S localhost:8000 -t C:\pjbl
     ```
     Lalu buka `http://localhost:8000`.
4. **Sesuaikan Kontak UMKM:** Buka `config.php` lalu ganti `UMKM_WHATSAPP` dengan nomor WhatsApp asli Pak Darno (format `628xxx`) dan `UMKM_INSTAGRAM`.

## Akun Login Panel Admin
* **URL:** `/login.php`
* **Username:** `admin`
* **Password:** `darno2026`

## Ringkasan Fitur
* **Publik (`index.php` & `ulas.php`):** Profil & alamat usaha, katalog produk tersedia & contoh *custom* (tungku pizza, BBQ), modal pemesanan 2 langkah dari tombol `Pesan` dengan pembatasan wilayah khusus DIY dan *direct-to-WhatsApp* (`wa.me`), serta halaman ulasan terverifikasi (`ulas.php`) yang hanya terbuka setelah pesanan berstatus **Selesai**.
* **Admin (`admin/`):**
  * **Pembukuan Kas (`admin/index.php`):** Ringkasan pemasukan, pengeluaran, saldo, total unit terjual, grafik 6 bulan (`Chart.js`, toggle Batang/Garis), modal tambah & edit kas, pencarian/filter riwayat, ekspor **Excel (`.csv`)** & **PDF** (`admin/export.php`), serta tombol **Backup SQL** (`admin/backup.php`).
  * **Pesanan (`admin/pesanan.php`):** Ubah status (`Baru`, `Diproses`, `Dikirim`, `Selesai`, `Dibatalkan`), balas WA pelanggan, catat pembayaran ke pemasukan dalam 1 klik, dan kirim/salin tautan ulasan terverifikasi saat pesanan **Selesai**.
  * **Produk (`admin/produk.php`):** Tambah/edit/hapus produk dengan *live preview* foto ke folder `uploads/`.
  * **Ulasan (`admin/ulasan.php`):** Moderasi/hapus ulasan.
