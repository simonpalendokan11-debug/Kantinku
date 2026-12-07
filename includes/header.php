<?php
$basePath    = $basePath ?? '';
$pageTitle   = $pageTitle ?? APP_NAME;
$user        = current_user();
$flash       = get_flash();
$currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$isAdminArea = ($basePath === '../');
$isSeller    = is_admin();
$cartQty     = cart_count();
$headerQuery = (!$isAdminArea && $currentPage === 'index.php') ? trim((string)($_GET['q'] ?? '')) : '';

$userInitials = 'U';
if ($user && !empty($user['nama'])) {
    $parts = preg_split('/\s+/', trim((string)$user['nama']));
    $userInitials = strtoupper(mb_substr($parts[0] ?? 'U', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
}

$sellerPendingCount = 0;
if ($isSeller && isset($pdo) && $pdo instanceof PDO) {
    $pendStmt = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE status_pesanan IN (?, ?, ?)');
    $pendStmt->execute(['menunggu_pembayaran', 'menunggu_konfirmasi', 'diproses']);
    $sellerPendingCount = (int)$pendStmt->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($pageTitle) ?> — <?= e(APP_NAME) ?></title>
  <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 48 48'%3E%3Crect x='0' y='0' width='48' height='48' rx='12' fill='%23C62828'/%3E%3Ccircle cx='24' cy='14' r='2.7' fill='%23FFFFFF'/%3E%3Cpath d='M10.5 30 A13.5 13.5 0 0 1 37.5 30 Z' fill='%23FFFFFF'/%3E%3Cpath d='M15.88 25.68 A9.2 9.2 0 0 1 19.97 21.73' fill='none' stroke='%23C62828' stroke-width='2.6' stroke-linecap='round'/%3E%3Crect x='8.5' y='33' width='31' height='3.8' rx='1.9' fill='%23FFFFFF'/%3E%3C/svg%3E">
  <link rel="stylesheet" href="<?= e($basePath) ?>assets/css/style.css">
</head>
<body>
<div class="app-topbar">
<header class="site-header">
  <?php if ($isSeller): ?>
    <!-- HEADER KHUSUS ROLE PENJUAL (Tanpa Pencarian Belanja & Tanpa Keranjang) -->
    <div class="top-bar">
      <div class="container top-bar-inner seller-bar">
        <a class="brand" href="<?= e($basePath) ?>admin/dashboard.php">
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
            <span class="brand-title">KantinKu &middot; Portal Penjual</span>
            <span class="brand-sub">SMP Negeri 3 Tondano</span>
          </span>
        </a>

        <div class="top-actions">
          <?php if (!$isAdminArea && ($currentPage === 'index.php' || $currentPage === 'detail.php')): ?>
            <a href="<?= e($basePath) ?>admin/dashboard.php" class="header-ghost-btn">&larr; Kembali ke Portal Penjual</a>
          <?php else: ?>
            <a href="<?= e($basePath) ?>index.php?preview=1" class="header-ghost-btn">Lihat Katalog</a>
          <?php endif; ?>

          <div class="profile-menu">
            <button type="button" class="profile-trigger" id="profileMenuBtn" aria-expanded="false" aria-haspopup="true">
              <span class="profile-avatar" aria-hidden="true"><?= e($userInitials) ?></span>
              <span class="profile-name"><?= e($user['nama'] ?? 'Penjual') ?></span>
              <span class="profile-role-pill">Penjual</span>
            </button>
            <div class="profile-dropdown" id="profileDropdown" role="menu">
              <div class="profile-dropdown-head">
                <strong><?= e($user['nama'] ?? '') ?></strong>
                <span>Penjual &middot; <?= e($user['kelas_unit'] ?? '') ?></span>
              </div>
              <button type="button" class="dropdown-item" data-open-modal="changePasswordModal" role="menuitem">Ubah Kata Sandi</button>
              <a href="<?= e($basePath) ?>logout.php" class="dropdown-item dropdown-item-danger" role="menuitem">Keluar</a>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- SUB-NAVBAR KHUSUS PENJUAL -->
    <div class="sub-nav">
      <div class="container sub-nav-inner">
        <nav class="sub-tabs" aria-label="Navigasi Portal Penjual">
          <a href="<?= e($basePath) ?>admin/dashboard.php" class="sub-tab <?= ($isAdminArea && $currentPage === 'dashboard.php') ? 'active' : '' ?>">
            Ringkasan
          </a>
          <a href="<?= e($basePath) ?>admin/orders.php" class="sub-tab <?= ($isAdminArea && $currentPage === 'orders.php') ? 'active' : '' ?>">
            Pesanan Masuk
            <?php if ($sellerPendingCount > 0): ?>
              <span class="tab-count-badge"><?= $sellerPendingCount ?></span>
            <?php endif; ?>
          </a>
          <a href="<?= e($basePath) ?>admin/products.php" class="sub-tab <?= ($isAdminArea && $currentPage === 'products.php') ? 'active' : '' ?>">
            Kelola Menu
          </a>
        </nav>

        <a href="<?= e($basePath) ?>privacy.php" class="sub-privacy-link <?= (!$isAdminArea && $currentPage === 'privacy.php') ? 'active' : '' ?>" title="Kebijakan Privasi">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
          <span>Privasi</span>
        </a>
      </div>
    </div>
  <?php else: ?>
    <!-- HEADER KHUSUS ROLE PEMBELI (Siswa / Guru) -->
    <div class="top-bar">
      <div class="container top-bar-inner">
        <a class="brand" href="<?= e($basePath) ?>index.php">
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

        <form class="header-search" method="get" action="<?= e($basePath) ?>index.php">
          <?php if (!$isAdminArea && $currentPage === 'index.php'): ?>
            <?php if (!empty($_GET['kategori'])): ?><input type="hidden" name="kategori" value="<?= e((string)$_GET['kategori']) ?>"><?php endif; ?>
            <?php if (!empty($_GET['lapak'])): ?><input type="hidden" name="lapak" value="<?= e((string)$_GET['lapak']) ?>"><?php endif; ?>
            <?php if (!empty($_GET['sort'])): ?><input type="hidden" name="sort" value="<?= e((string)$_GET['sort']) ?>"><?php endif; ?>
          <?php endif; ?>
          <input type="text" name="q" value="<?= e($headerQuery) ?>" placeholder="Cari menu, misal: nasi goreng, es teh..." aria-label="Cari menu kantin">
          <button type="submit" class="header-search-btn" aria-label="Cari menu">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
          </button>
        </form>

        <div class="top-actions">
          <a href="<?= e($basePath) ?>cart.php" class="header-cart-btn" aria-label="Keranjang belanja">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.5"/><circle cx="17" cy="20" r="1.5"/><path d="M3 4h2l2.4 11.2a1 1 0 0 0 1 .8h9.8a1 1 0 0 0 1-.8L21 8H7"/></svg>
            <?php if ($cartQty > 0): ?>
              <span class="header-cart-badge"><?= $cartQty ?></span>
            <?php endif; ?>
          </a>

          <?php if ($user): ?>
            <div class="profile-menu">
              <button type="button" class="profile-trigger" id="profileMenuBtn" aria-expanded="false" aria-haspopup="true">
                <span class="profile-avatar" aria-hidden="true"><?= e($userInitials) ?></span>
                <span class="profile-name"><?= e($user['nama']) ?></span>
                <span class="profile-role-pill">Pembeli</span>
              </button>
              <div class="profile-dropdown" id="profileDropdown" role="menu">
                <div class="profile-dropdown-head">
                  <strong><?= e($user['nama']) ?></strong>
                  <span>Pembeli &middot; <?= e($user['kelas_unit']) ?></span>
                </div>
                <a href="<?= e($basePath) ?>orders.php" class="dropdown-item" role="menuitem">Pesanan Saya</a>
                <button type="button" class="dropdown-item" data-open-modal="changePasswordModal" role="menuitem">Ubah Kata Sandi</button>
                <a href="<?= e($basePath) ?>logout.php" class="dropdown-item dropdown-item-danger" role="menuitem">Keluar</a>
              </div>
            </div>
          <?php else: ?>
            <a href="<?= e($basePath) ?>login.php" class="header-ghost-btn">Masuk</a>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- SUB-NAVBAR KHUSUS PEMBELI -->
    <div class="sub-nav">
      <div class="container sub-nav-inner">
        <nav class="sub-tabs" aria-label="Navigasi Pembeli">
          <a href="<?= e($basePath) ?>index.php" class="sub-tab <?= (!$isAdminArea && in_array($currentPage, ['index.php', 'detail.php', 'cart.php', 'checkout.php'], true)) ? 'active' : '' ?>">
            Menu
          </a>
          <a href="<?= e($basePath) ?>orders.php" class="sub-tab <?= (!$isAdminArea && in_array($currentPage, ['orders.php', 'payment.php'], true)) ? 'active' : '' ?>">
            Pesanan Saya
          </a>
        </nav>

        <a href="<?= e($basePath) ?>privacy.php" class="sub-privacy-link <?= (!$isAdminArea && $currentPage === 'privacy.php') ? 'active' : '' ?>" title="Kebijakan Privasi">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M12 8v4"/><path d="M12 16h.01"/></svg>
          <span>Privasi</span>
        </a>
      </div>
    </div>
  <?php endif; ?>
</header>
</div>

<main class="container main-content">
  <?php if ($flash): ?>
    <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
      <?= e($flash['message']) ?>
    </div>
  <?php endif; ?>
