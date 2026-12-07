<?php
require_once __DIR__ . '/config/database.php';
require_login();

$isPreviewMode = is_admin() && isset($_GET['preview']) && (string)$_GET['preview'] === '1';
if (is_admin() && !$isPreviewMode) {
    header('Location: admin/dashboard.php');
    exit;
}

$id = (isset($_GET['id']) && ctype_digit((string)$_GET['id'])) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    set_flash('error', 'Menu yang diminta tidak valid.');
    header('Location: index.php' . ($isPreviewMode ? '?preview=1' : ''));
    exit;
}

$stmt = $pdo->prepare(
    'SELECT p.*, c.nama_kategori
     FROM products p
     JOIN categories c ON p.category_id = c.id
     WHERE p.id = ?
     LIMIT 1'
);
$stmt->execute([$id]);
$product = $stmt->fetch();

if (!$product) {
    set_flash('error', 'Menu tidak ditemukan di katalog KantinKu.');
    header('Location: index.php' . ($isPreviewMode ? '?preview=1' : ''));
    exit;
}

$relStmt = $pdo->prepare(
    'SELECT p.*, c.nama_kategori
     FROM products p
     JOIN categories c ON p.category_id = c.id
     WHERE p.lapak = ? AND p.id <> ? AND p.tersedia = 1
     ORDER BY p.terjual DESC, p.id DESC
     LIMIT 5'
);
$relStmt->execute([$product['lapak'] ?? 'LAPAK 1', (int)$product['id']]);
$relatedProducts = $relStmt->fetchAll();

$stok       = (int)$product['stok'];
$tersedia   = (int)$product['tersedia'] === 1;
$inCartQty  = (int)($_SESSION['cart'][$id] ?? 0);
$maxAddable = max(0, $stok - $inCartQty);
$backUrl    = 'index.php' . ($isPreviewMode ? '?preview=1' : '') . '#katalog';

$pageTitle = $product['nama_produk'];
require_once __DIR__ . '/includes/header.php';
?>
<div class="section-header" style="margin-bottom:14px;">
  <nav class="breadcrumb mb-0" aria-label="Breadcrumb">
    <a href="<?= e($backUrl) ?>">Menu</a>
    <span>/</span>
    <span><?= e($product['nama_kategori']) ?></span>
    <span>/</span>
    <strong><?= e($product['nama_produk']) ?></strong>
  </nav>
  <a href="<?= e($backUrl) ?>" class="btn btn-outline btn-sm">&larr; Kembali ke Menu</a>
</div>

<section class="card detail-grid">
  <div class="detail-image-frame">
    <img src="<?= e(menu_img_src($product['gambar'])) ?>" alt="<?= e($product['nama_produk']) ?>">
    <span class="overlay-cat"><?= e($product['nama_kategori']) ?></span>
    <span class="overlay-lapak"><?= e($product['lapak'] ?? 'LAPAK 1') ?></span>
  </div>

  <div class="detail-info">
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
      <span class="badge badge-lapak"><?= e(lapak_full_label($product['lapak'] ?? 'LAPAK 1')) ?></span>
      <span class="badge badge-secondary"><?= e($product['nama_kategori']) ?></span>
    </div>
    <h1><?= e($product['nama_produk']) ?></h1>

    <div class="detail-price-row">
      <span class="price-lg"><?= format_rupiah((int)$product['harga']) ?></span>
      <?php if (!$tersedia): ?>
        <span class="badge badge-secondary">Menu Nonaktif</span>
      <?php elseif ($stok > 0): ?>
        <span class="badge badge-success">Stok tersedia: <?= $stok ?> porsi</span>
      <?php else: ?>
        <span class="badge badge-danger">Stok Habis</span>
      <?php endif; ?>
      <span class="muted small mono"><?= (int)($product['terjual'] ?? 0) ?> terjual</span>
    </div>

    <p style="color:var(--text-secondary);margin:0 0 18px;"><?= e($product['deskripsi']) ?></p>

    <div class="info-callout">
      <strong>Pengambilan Pre-Order:</strong> Ambil langsung di <strong><?= e($product['lapak'] ?? 'LAPAK 1') ?></strong>
      SMP Negeri 3 Tondano pada <em>Istirahat 1 (09:30)</em>, <em>Istirahat 2 (12:00)</em>, atau <em>Pulang Sekolah (15:00)</em>.
    </div>

    <?php if ($isPreviewMode): ?>
      <div class="hero-actions">
        <a href="admin/products.php?edit=<?= (int)$product['id'] ?>" class="btn btn-primary">Edit Menu Ini</a>
        <a href="admin/dashboard.php" class="btn btn-outline">Kembali ke Portal Penjual</a>
      </div>
    <?php elseif (!$tersedia): ?>
      <button type="button" class="btn btn-disabled" disabled>Menu Tidak Tersedia</button>
    <?php elseif ($stok <= 0): ?>
      <button type="button" class="btn btn-disabled" disabled>Stok Habis</button>
    <?php elseif ($maxAddable <= 0): ?>
      <div class="alert alert-warning">
        Jumlah di keranjang sudah mencapai batas maksimum stok tersedia (<?= $stok ?> porsi).
      </div>
      <a href="cart.php" class="btn btn-primary">Lihat Keranjang</a>
    <?php else: ?>
      <?php if ($inCartQty > 0): ?>
        <p class="small muted">Saat ini sudah ada <strong class="mono"><?= $inCartQty ?> porsi</strong> di <a href="cart.php">keranjang Anda</a>.</p>
      <?php endif; ?>
      <form method="post" action="cart.php" class="add-cart-form">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add">
        <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
        <input type="hidden" name="back" value="cart">

        <div class="form-group inline-qty">
          <label for="qty">Jumlah Porsi</label>
          <div class="qty-stepper">
            <button type="button" class="stepper-btn" data-step="dec" aria-label="Kurangi porsi">&minus;</button>
            <input type="number" id="qty" name="qty" min="1" max="<?= $maxAddable ?>" value="1" required>
            <button type="button" class="stepper-btn" data-step="inc" aria-label="Tambah porsi">+</button>
          </div>
        </div>

        <button type="submit" class="btn btn-primary">+ Tambah ke Keranjang</button>
        <a href="<?= e($backUrl) ?>" class="btn btn-outline">Kembali</a>
      </form>
    <?php endif; ?>
  </div>
</section>

<?php if (!empty($relatedProducts)): ?>
  <section class="section-block mt-24">
    <div class="section-header">
      <h2>Menu Lain dari <?= e(lapak_full_label($product['lapak'] ?? 'LAPAK 1')) ?></h2>
    </div>
    <div class="product-grid">
      <?php foreach ($relatedProducts as $rp): ?>
        <?php $rpHref = 'detail.php?id=' . (int)$rp['id'] . ($isPreviewMode ? '&preview=1' : ''); ?>
        <article class="product-card">
          <div class="product-media">
            <a href="<?= e($rpHref) ?>">
              <img class="product-thumb" src="<?= e(menu_img_src($rp['gambar'])) ?>" alt="<?= e($rp['nama_produk']) ?>">
            </a>
            <span class="overlay-cat"><?= e($rp['nama_kategori']) ?></span>
            <span class="overlay-lapak"><?= e($rp['lapak'] ?? 'LAPAK 1') ?></span>
          </div>
          <div class="card-body">
            <h3 class="card-title"><a href="<?= e($rpHref) ?>"><?= e($rp['nama_produk']) ?></a></h3>
            <div class="card-stock-row">
              <span class="<?= (int)$rp['stok'] > 0 ? 'in-stock' : 'out-stock' ?>"><?= (int)$rp['stok'] > 0 ? 'Stok ' . (int)$rp['stok'] : 'Habis' ?></span>
              <span class="mono"><?= (int)($rp['terjual'] ?? 0) ?> terjual</span>
            </div>
            <div class="card-price"><?= format_rupiah((int)$rp['harga']) ?></div>
            <a href="<?= e($rpHref) ?>" class="btn btn-outline btn-sm btn-block">Lihat Detail</a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
