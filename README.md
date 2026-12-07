# KantinKu — SMP Negeri 3 Tondano

Aplikasi web Sistem E-Business Pre-Order Kantin Sekolah (**KantinKu — SMP Negeri 3 Tondano**) dengan tema **Merah Putih** modern dan bersih. Tersedia dalam dua versi yang selaras penuh:
1. **Versi Full-Stack Web App:** HTML5, CSS3, JavaScript, PHP 8 (PDO), dan MySQL (`index.php`, `admin/`, `database/kantin_sekolah.sql`).
2. **Versi Prototipe Front-End Offline Mandiri:** Single-file `kantin.html` (HTML + CSS + JS + `localStorage`) yang dapat dibuka langsung via browser tanpa XAMPP maupun internet.

> **Keterangan Akademik:** Aplikasi ini dibuat untuk studi kasus pembelajaran mata kuliah *E-Business System*. Seluruh transaksi pembayaran bersifat simulasi akademik dan tidak memproses uang sungguhan.

---

## Fitur Utama

1. **Halaman Autentikasi Standalone Split-Screen (`login.php`, `register.php`, `kantin.html`)**
   - Menjadi gerbang awal sebelum masuk aplikasi tanpa navbar belanja sehingga antarmuka fokus dan bebas elemen terpotong.
   - Panel kiri gradasi Merah Putih (`#B71C1C` → `#D32F2F`) dengan identitas **KantinKu · SMP Negeri 3 Tondano** dan 3 keunggulan pre-order; panel kanan tab **Masuk | Daftar Akun** lengkap dengan tombol lihat/sembunyikan kata sandi, pilihan peran (**Pembeli** dengan input Kelas / **Penjual** dengan pilihan Lapak), serta tombol pill uji cepat **Pembeli** & **Penjual**.
2. **Alur & Navigasi Pembeli (`index.php`, `detail.php`, `cart.php`, `checkout.php`, `payment.php`, `orders.php`)**
   - Header merah solid (`#C62828`) dengan kolom pencarian panjang, ikon keranjang ber-badge, dropdown profil aktif (**Ubah Kata Sandi** & **Keluar**), dan sub-nav putih (**Menu**, **Pesanan Saya**, **Privasi**).
   - Katalog 15 menu khas Kantin SMP Negeri 3 Tondano dengan 5 ikon kategori, Hero Banner Merah Putih, urutan **Terbaru / Populer / Harga**, dan filter 5 lapak (`LAPAK 1` – `GERAI OSIS`).
   - Alur pre-order penuh dengan validasi stok, transaksi atomik PDO (`FOR UPDATE`), simulasi pembayaran (**Berhasil / Menunggu / Gagal** + pengembalian stok otomatis tanpa *double-restore*), pelacak progres pesanan, tombol **Konfirmasi Pesanan Diterima**, dan **Hapus Riwayat**.
3. **Portal Penjual Terpisah (`admin/dashboard.php`, `admin/orders.php`, `admin/products.php`)**
   - Header khusus **KantinKu · Portal Penjual** tanpa kotak pencarian belanja dan tanpa keranjang; tersedia tombol **Lihat Katalog** (mode pratinjau katalog) dan dropdown profil Penjual.
   - Sub-nav **Ringkasan**, **Pesanan Masuk** (dengan badge jumlah antrean), dan **Kelola Menu**.
   - **Ringkasan:** 4 kartu KPI (*Pendapatan Berhasil*, *Perlu Diproses*, *Siap Diambil*, *Total Menu Aktif*) dan tabel antrean pesanan terbaru dengan aksi cepat 1-klik.
   - **Pesanan Masuk:** Filter status (`Semua`, `Perlu Diproses`, `Siap Diambil`, `Selesai`, `Dibatalkan`) dan tombol aksi 1-klik (*Konfirmasi Bayar & Proses*, *Tandai Siap Diambil*, *Selesaikan Pesanan*, *Batalkan* dengan pengembalian stok otomatis).
   - **Kelola Menu (CRUD):** Tambah/Edit/Hapus menu lengkap dengan pilihan lapak, tambah kategori baru, filter per lapak, dan tombol cepat **Set Tersedia / Set Habis**.
4. **Keamanan & Privasi (`change_password.php`, `logout.php`, `privacy.php`)**
   - PDO Prepared Statements (`PDO::ATTR_EMULATE_PREPARES => false`), `password_hash()` / `password_verify()`, fitur **Ubah Kata Sandi** terverifikasi sandi lama, CSRF token (`hash_equals`), XSS escaping (`e()`), session cookie `HttpOnly` + `SameSite=Lax`, RBAC ketat Pembeli vs Penjual, dan prinsip minimisasi data.

---

## Cara Instalasi & Menjalankan

### Versi PHP + MySQL (XAMPP / Laragon)
1. Aktifkan Apache dan MySQL melalui XAMPP/Laragon.
2. Impor file `database/kantin_sekolah.sql` melalui phpMyAdmin (`http://localhost/phpmyadmin`).
3. Jika kredensial MySQL berbeda dari default (`root` tanpa password), salin `config/config.example.php` menjadi `config/config.php` lalu sesuaikan.
4. Buka di browser melalui `http://localhost/kantin_sekolah_ebusiness/` atau jalankan `php -S 127.0.0.1:8000`.

### Versi Prototipe Mandiri (Tanpa Server)
- Cukup klik dua kali file `kantin.html` langsung di browser (100% offline, seluruh data tersimpan di `localStorage` dengan tombol **Reset Data Demo** di footer).

---

## Akun Demo

| Peran | Email | Kata Sandi |
| :--- | :--- | :--- |
| **Pembeli (Siswa)** | `siswa@kantin-smpn3tondano.sch.id` | `siswa123` |
| **Penjual (Admin)** | `admin@kantin-smpn3tondano.sch.id` | `admin123` |
