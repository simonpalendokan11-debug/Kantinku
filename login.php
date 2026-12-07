<?php
require_once __DIR__ . '/config/database.php';

if (is_logged_in()) {
    header('Location: ' . (is_admin() ? 'admin/dashboard.php' : 'index.php'));
    exit;
}

$errors = [];
$email  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $email    = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');

        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format alamat email tidak valid.';
        }
        if ($password === '') {
            $errors[] = 'Kata sandi wajib diisi.';
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare('SELECT id, nama, email, password_hash, kelas_unit, role FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user'] = [
                    'id'         => (int)$user['id'],
                    'nama'       => $user['nama'],
                    'email'      => $user['email'],
                    'kelas_unit' => $user['kelas_unit'],
                    'role'       => $user['role'],
                ];
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                set_flash('success', 'Selamat datang kembali, ' . $user['nama'] . '!');
                header('Location: ' . ($user['role'] === 'admin' ? 'admin/dashboard.php' : 'index.php'));
                exit;
            }

            $errors[] = 'Email atau kata sandi salah. Periksa kembali kredensial Anda.';
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Crect x='0' y='0' width='48' height='48' rx='12' fill='%23C62828'/%3E%3Ccircle cx='24' cy='14' r='2.7' fill='%23FFFFFF'/%3E%3Cpath d='M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z' fill='%23FFFFFF'/%3E%3Cpath d='M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73' fill='none' stroke='%23C62828' stroke-width='2.6' stroke-linecap='round'/%3E%3Crect x='8.5' y='33' width='31' height='3.8' rx='1.9' fill='%23FFFFFF'/%3E%3C/svg%3E">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<div class="auth-split">
  <!-- Panel Kiri: Identitas & Keunggulan KantinKu -->
  <section class="auth-hero-panel">
    <div class="auth-hero-brand">
      <span class="auth-hero-icon">
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48" width="42" height="42" role="img" aria-label="Logo KantinKu SMP Negeri 3 Tondano">
          <rect x="0" y="0" width="48" height="48" rx="12" fill="#FFFFFF"/>
          <circle cx="24" cy="14" r="2.7" fill="#C62828"/>
          <path d="M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z" fill="#C62828"/>
          <path d="M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73" fill="none" stroke="#FFFFFF" stroke-width="2.6" stroke-linecap="round"/>
          <rect x="8.5" y="33" width="31" height="3.8" rx="1.9" fill="#C62828"/>
        </svg>
      </span>
      <div>
        <strong>KantinKu</strong>
        <span>SMP Negeri 3 Tondano</span>
      </div>
    </div>

    <div class="auth-hero-copy">
      <h1>Pesan menu kantin sebelum jam istirahat, ambil tanpa antre.</h1>
      <p>Portal pemesanan digital resmi warga sekolah dan pengelola lapak kantin SMP Negeri 3 Tondano.</p>

      <ul class="auth-feature-list">
        <li>
          <span class="auth-feat-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>
          </span>
          <div>
            <strong>Pre-Order Terjadwal</strong>
            <small>Pilih pengambilan pada Istirahat 1 (09:30), Istirahat 2 (12:00), atau Pulang Sekolah.</small>
          </div>
        </li>
        <li>
          <span class="auth-feat-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </span>
          <div>
            <strong>Pantau Status Real-Time</strong>
            <small>Notifikasi status mulai dari pembayaran, disiapkan lapak, hingga siap diambil.</small>
          </div>
        </li>
        <li>
          <span class="auth-feat-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
          </span>
          <div>
            <strong>Pembayaran Praktis</strong>
            <small>Mendukung QRIS, Transfer Virtual Account, maupun Bayar di Kantin.</small>
          </div>
        </li>
      </ul>
    </div>

    <div class="auth-hero-foot">
      &copy; <?= date('Y') ?> KantinKu SMP Negeri 3 Tondano &middot; <a href="privacy.php">Kebijakan Privasi</a>
    </div>
  </section>

  <!-- Panel Kanan: Form Masuk Bersih -->
  <section class="auth-form-panel">
    <div class="auth-form-box">
      <div class="auth-tabs" role="tablist" aria-label="Pilih tab autentikasi">
        <a href="login.php" class="auth-tab active" role="tab" aria-selected="true">Masuk</a>
        <a href="register.php" class="auth-tab" role="tab" aria-selected="false">Daftar Akun</a>
      </div>

      <h2 class="auth-form-title">Selamat Datang</h2>
      <p class="auth-form-sub">Masuk sebagai Pembeli (Siswa/Guru) atau Penjual (Pengelola Kantin).</p>

      <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
          <?= e($flash['message']) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">
          <ul>
            <?php foreach ($errors as $err): ?>
              <li><?= e($err) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" autocomplete="off" novalidate>
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="Masukkan alamat email" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="password">Kata Sandi</label>
          <div class="password-field">
            <input type="password" id="password" name="password" placeholder="Masukkan kata sandi" required autocomplete="new-password">
            <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi" aria-pressed="false">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/>
                <circle cx="12" cy="12" r="3"/>
              </svg>
            </button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Masuk</button>
      </form>

      <div class="quick-test-row">
        <span class="quick-test-label">Masuk cepat untuk pengujian:</span>
        <div class="quick-test-pills">
          <button type="button" class="quick-pill" onclick="fillDemo('siswa@kantin-smpn3tondano.sch.id', 'siswa123')">Pembeli</button>
          <button type="button" class="quick-pill" onclick="fillDemo('admin@kantin-smpn3tondano.sch.id', 'admin123')">Penjual</button>
        </div>
      </div>
    </div>
  </section>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
