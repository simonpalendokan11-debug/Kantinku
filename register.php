<?php
require_once __DIR__ . '/config/database.php';

if (is_logged_in()) {
    header('Location: ' . (is_admin() ? 'admin/dashboard.php' : 'index.php'));
    exit;
}

$allowedKelas = [
    'Kelas VII',
    'Kelas VIII',
    'Kelas IX',
    'Guru / Staf',
];
$registerLapaks = [
    'LAPAK 1'    => 'LAPAK 1 · Nasi & Lauk',
    'LAPAK 2'    => 'LAPAK 2 · Mie & Soto',
    'LAPAK 3'    => 'LAPAK 3 · Snack & Roti',
    'LAPAK 4'    => 'LAPAK 4 · Minuman',
    'GERAI OSIS' => 'OSIS · Gerai OSIS',
];
$errors    = [];
$nama      = '';
$email     = '';
$role      = 'siswa';
$kelasUnit = '';
$lapakUnit = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $nama            = trim((string)($_POST['nama'] ?? ''));
        $email           = strtolower(trim((string)($_POST['email'] ?? '')));
        $role            = (string)($_POST['role'] ?? 'siswa');
        $kelasUnit       = trim((string)($_POST['kelas_unit'] ?? ''));
        $lapakUnit       = trim((string)($_POST['lapak_unit'] ?? ''));
        $password        = (string)($_POST['password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');
        $agreePrivacy    = isset($_POST['agree_privacy']) && $_POST['agree_privacy'] === '1';

        if (!in_array($role, ['siswa', 'admin'], true)) {
            $errors[] = 'Pilihan peran tidak valid.';
        }
        if (mb_strlen($nama) < 3 || mb_strlen($nama) > 100) {
            $errors[] = 'Nama lengkap harus antara 3 sampai 100 karakter.';
        }
        if ($email === '' || mb_strlen($email) > 120 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format alamat email tidak valid.';
        }

        $finalUnit = '';
        if ($role === 'admin') {
            if (!array_key_exists($lapakUnit, $registerLapaks)) {
                $errors[] = 'Silakan pilih lapak kantin Anda.';
            } else {
                $finalUnit = $registerLapaks[$lapakUnit];
            }
        } else {
            if (!in_array($kelasUnit, $allowedKelas, true)) {
                $errors[] = 'Silakan pilih kelas atau status Anda.';
            } else {
                $finalUnit = $kelasUnit;
            }
        }

        if (mb_strlen($password) < 6 || mb_strlen($password) > 72) {
            $errors[] = 'Kata sandi minimal 6 karakter (maksimal 72 karakter).';
        }
        if ($password !== $confirmPassword) {
            $errors[] = 'Konfirmasi kata sandi tidak cocok.';
        }
        if (!$agreePrivacy) {
            $errors[] = 'Anda wajib menyetujui Kebijakan Privasi & Ketentuan Penggunaan.';
        }

        if (empty($errors)) {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $check->execute([$email]);
            if ($check->fetch()) {
                $errors[] = 'Email tersebut sudah terdaftar. Gunakan email lain atau langsung masuk.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    'INSERT INTO users (nama, email, password_hash, kelas_unit, role) VALUES (?, ?, ?, ?, ?)'
                );
                $ins->execute([$nama, $email, $passwordHash, $finalUnit, $role]);

                $roleName = ($role === 'admin') ? 'Penjual' : 'Pembeli';
                set_flash('success', 'Pendaftaran akun ' . $roleName . ' berhasil! Silakan masuk menggunakan email dan kata sandi Anda.');
                header('Location: login.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar Akun — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Crect x='0' y='0' width='48' height='48' rx='12' fill='%23C62828'/%3E%3Ccircle cx='24' cy='14' r='2.7' fill='%23FFFFFF'/%3E%3Cpath d='M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z' fill='%23FFFFFF'/%3E%3Cpath d='M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73' fill='none' stroke='%23C62828' stroke-width='2.6' stroke-linecap='round'/%3E%3Crect x='8.5' y='33' width='31' height='3.8' rx='1.9' fill='%23FFFFFF'/%3E%3C/svg%3E">
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="auth-page">
<div class="auth-split">
  <!-- Panel Kiri -->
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
            <small>Ambil pesanan tepat waktu tanpa berdesakan saat jam istirahat.</small>
          </div>
        </li>
        <li>
          <span class="auth-feat-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
          </span>
          <div>
            <strong>Pantau Status Real-Time</strong>
            <small>Transparansi antrean dari pesanan masuk hingga siap diambil.</small>
          </div>
        </li>
        <li>
          <span class="auth-feat-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
          </span>
          <div>
            <strong>Pembayaran Praktis</strong>
            <small>QRIS, Transfer Virtual Account, dan tunai langsung di lapak.</small>
          </div>
        </li>
      </ul>
    </div>

    <div class="auth-hero-foot">
      &copy; <?= date('Y') ?> KantinKu SMP Negeri 3 Tondano &middot; <a href="privacy.php">Kebijakan Privasi</a>
    </div>
  </section>

  <!-- Panel Kanan: Form Daftar Akun -->
  <section class="auth-form-panel">
    <div class="auth-form-box">
      <div class="auth-tabs" role="tablist" aria-label="Pilih tab autentikasi">
        <a href="login.php" class="auth-tab" role="tab" aria-selected="false">Masuk</a>
        <a href="register.php" class="auth-tab active" role="tab" aria-selected="true">Daftar Akun</a>
      </div>

      <h2 class="auth-form-title">Buat Akun Baru</h2>
      <p class="auth-form-sub">Lengkapi data di bawah untuk mulai menggunakan KantinKu.</p>

      <?php if (!empty($errors)): ?>
        <div class="alert alert-error" role="alert">
          <ul>
            <?php foreach ($errors as $err): ?>
              <li><?= e($err) ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <form method="post" action="register.php" id="registerForm" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

        <div class="form-group">
          <label for="nama">Nama Lengkap</label>
          <input type="text" id="nama" name="nama" value="<?= e($nama) ?>" placeholder="Masukkan nama lengkap" maxlength="100" required autocomplete="off">
        </div>

        <div class="form-group">
          <label for="email">Email</label>
          <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="Masukkan alamat email" maxlength="120" required autocomplete="off">
        </div>

        <div class="form-group">
          <label>Daftar Sebagai</label>
          <div class="role-choice-grid">
            <label class="role-choice-card <?= ($role === 'siswa') ? 'is-selected' : '' ?>">
              <input type="radio" name="role" value="siswa" <?= ($role === 'siswa') ? 'checked' : '' ?>>
              <span class="role-choice-text">
                <span class="role-choice-title">Pembeli</span>
                <span class="role-choice-sub">Siswa / Guru</span>
              </span>
            </label>
            <label class="role-choice-card <?= ($role === 'admin') ? 'is-selected' : '' ?>">
              <input type="radio" name="role" value="admin" <?= ($role === 'admin') ? 'checked' : '' ?>>
              <span class="role-choice-text">
                <span class="role-choice-title">Penjual</span>
                <span class="role-choice-sub">Pengelola Lapak</span>
              </span>
            </label>
          </div>
        </div>

        <div class="form-group <?= ($role === 'admin') ? 'hidden' : '' ?>" id="kelasFieldWrap">
          <label for="kelas_unit">Kelas / Status</label>
          <select id="kelas_unit" name="kelas_unit" <?= ($role === 'siswa') ? 'required' : '' ?>>
            <option value="" disabled <?= ($kelasUnit === '') ? 'selected' : '' ?>>Pilih kelas atau status</option>
            <?php foreach ($allowedKelas as $kOpt): ?>
              <option value="<?= e($kOpt) ?>" <?= ($kelasUnit === $kOpt) ? 'selected' : '' ?>><?= e($kOpt) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group <?= ($role === 'admin') ? '' : 'hidden' ?>" id="lapakFieldWrap">
          <label for="lapak_unit">Pilih Lapak</label>
          <select id="lapak_unit" name="lapak_unit" <?= ($role === 'admin') ? 'required' : '' ?>>
            <option value="" disabled <?= ($lapakUnit === '') ? 'selected' : '' ?>>Pilih lapak kantin</option>
            <?php foreach ($registerLapaks as $lKey => $lLabel): ?>
              <option value="<?= e($lKey) ?>" <?= ($lapakUnit === $lKey) ? 'selected' : '' ?>><?= e($lLabel) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="password">Kata Sandi</label>
            <div class="password-field">
              <input type="password" id="password" name="password" placeholder="Minimal 6 karakter" minlength="6" required autocomplete="new-password">
              <button type="button" class="password-toggle" data-toggle-password="password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <div class="form-group">
            <label for="confirm_password">Konfirmasi Kata Sandi</label>
            <div class="password-field">
              <input type="password" id="confirm_password" name="confirm_password" placeholder="Ulangi kata sandi" minlength="6" required autocomplete="new-password">
              <button type="button" class="password-toggle" data-toggle-password="confirm_password" aria-label="Tampilkan konfirmasi kata sandi" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>
        </div>

        <div class="form-group checkbox-group">
          <label for="agree_privacy">
            <input type="checkbox" id="agree_privacy" name="agree_privacy" value="1" required>
            <span class="small">
              Saya menyetujui <a href="privacy.php" target="_blank" rel="noopener">Kebijakan Privasi &amp; Ketentuan Penggunaan</a> KantinKu SMP Negeri 3 Tondano.
            </span>
          </label>
        </div>

        <button type="submit" class="btn btn-primary btn-lg btn-block">Daftar Akun</button>
      </form>
    </div>
  </section>
</div>
<script src="assets/js/app.js"></script>
</body>
</html>
