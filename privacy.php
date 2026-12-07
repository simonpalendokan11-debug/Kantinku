<?php
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Kebijakan Privasi & Ketentuan Penggunaan';
$loggedIn  = is_logged_in();

if ($loggedIn) {
    require_once __DIR__ . '/includes/header.php';
} else {
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Crect x='0' y='0' width='48' height='48' rx='12' fill='%23C62828'/%3E%3Ccircle cx='24' cy='14' r='2.7' fill='%23FFFFFF'/%3E%3Cpath d='M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z' fill='%23FFFFFF'/%3E%3Cpath d='M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73' fill='none' stroke='%23C62828' stroke-width='2.6' stroke-linecap='round'/%3E%3Crect x='8.5' y='33' width='31' height='3.8' rx='1.9' fill='%23FFFFFF'/%3E%3C/svg%3E">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-topbar">
<header class="site-header">
  <div class="top-bar">
    <div class="container top-bar-inner seller-bar">
      <a class="brand" href="login.php">
        <span class="brand-icon">
          <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="42" height="42" role="img" aria-label="Logo KantinKu SMP Negeri 3 Tondano">
            <rect x="0" y="0" width="48" height="48" rx="12" fill="#FFFFFF"/>
            <circle cx="24" cy="14" r="2.7" fill="#C62828"/>
            <path d="M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z" fill="#C62828"/>
            <path d="M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73" fill="none" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
            <rect x="8.5" y="33" width="31" height="3.8" rx="1.9" fill="#C62828"/>
          </svg>
        </span>
        <span>
          <span class="brand-title">KantinKu</span>
          <span class="brand-sub">SMP Negeri 3 Tondano</span>
        </span>
      </a>
      <a href="login.php" class="header-ghost-btn">&larr; Kembali ke Halaman Masuk</a>
    </div>
  </div>
</header>
</div>
<main class="container main-content">
<?php } ?>

<section class="section-block">
  <article class="card prose-card">
    <span class="badge badge-lapak">Dokumen Transparansi &amp; Etika Sistem</span>
    <h1>Kebijakan Privasi, Minimisasi Data &amp; Ketentuan Penggunaan</h1>
    <p class="muted small">
      Berlaku untuk portal pemesanan kantin <strong>KantinKu — SMP Negeri 3 Tondano</strong>.
    </p>

    <h2>1. Tujuan Akademik &amp; Simulasi Transaksi</h2>
    <p>
      Aplikasi web <strong>KantinKu — SMP Negeri 3 Tondano</strong> dikembangkan sebagai proyek sistem informasi
      pembelajaran mata kuliah <em>E-Business System</em>. Seluruh akun pengujian, nomor Virtual Account, kode QRIS, dan
      transaksi pembayaran bersifat <strong>simulasi akademik</strong> serta tidak memproses uang sungguhan.
    </p>

    <h2>2. Prinsip Minimisasi Data (Data Minimization)</h2>
    <p>
      Untuk melindungi privasi peserta didik SMP Negeri 3 Tondano, sistem hanya mengumpulkan data paling minimal:
    </p>
    <ul class="simple-list">
      <li><strong>Nama:</strong> identifikasi penerima pesanan pada lapak kantin yang dipilih.</li>
      <li><strong>Email:</strong> kredensial masuk ke akun KantinKu.</li>
      <li><strong>Kelas / Lapak:</strong> pengelompokan pesanan siswa/guru atau gerai penjual.</li>
      <li><strong>Kata Sandi Ter-hash:</strong> disimpan secara satu arah menggunakan <code>password_hash()</code>.</li>
    </ul>
    <p>
      Sistem <strong>tidak meminta dan tidak menyimpan</strong> data sensitif seperti NISN, NIK,
      alamat rumah, nomor telepon/WhatsApp, foto identitas, maupun informasi kartu debit/kredit.
    </p>

    <h2>3. Keamanan Teknis &amp; Pemisahan Hak Akses (RBAC)</h2>
    <ul class="simple-list">
      <li>Seluruh query basis data menggunakan <strong>PDO Prepared Statements</strong> (<code>PDO::ATTR_EMULATE_PREPARES =&gt; false</code>).</li>
      <li>Seluruh formulir POST dilindungi token anti-CSRF yang diverifikasi melalui <code>hash_equals()</code>.</li>
      <li>Seluruh keluaran dinamis di-escape menggunakan <code>htmlspecialchars(..., ENT_QUOTES, 'UTF-8')</code>.</li>
      <li>Alur antarmuka dan hak akses dipisahkan secara tegas antara peran <strong>Pembeli</strong> dan <strong>Penjual</strong>.</li>
    </ul>

    <h2>4. Aset Visual Bebas Hak Cipta</h2>
    <p>
      Seluruh ilustrasi menu makanan, minuman, snack, promo, dan QRIS dihasilkan secara lokal menggunakan grafis
      vektor SVG bebas hak cipta tanpa tautan eksternal.
    </p>

    <hr class="divider">
    <div class="hero-actions">
      <?php if ($loggedIn): ?>
        <a href="<?= is_admin() ? 'admin/dashboard.php' : 'index.php' ?>" class="btn btn-primary">
          <?= is_admin() ? 'Kembali ke Portal Penjual' : 'Kembali ke Menu Hari Ini' ?>
        </a>
      <?php else: ?>
        <a href="login.php" class="btn btn-primary">Kembali ke Halaman Masuk</a>
        <a href="register.php" class="btn btn-outline">Daftar Akun Baru</a>
      <?php endif; ?>
    </div>
  </article>
</section>

<?php
if ($loggedIn) {
    require_once __DIR__ . '/includes/footer.php';
} else {
?>
</main>
<footer class="site-footer">
  <div class="container footer-bar">
    <div class="footer-brand">KantinKu &middot; SMP Negeri 3 Tondano</div>
    <div>&copy; <?= date('Y') ?> Sistem E-Business Kantin Sekolah</div>
  </div>
</footer>
<script src="assets/js/app.js"></script>
</body>
</html>
<?php } ?>
