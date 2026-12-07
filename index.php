<?php
require_once __DIR__ . '/config/database.php';

// Gerbang awal: pengunjung belum login langsung diarahkan ke login.php
if (!is_logged_in()) {
    header('Location: login.php');
    exit;
}

// Role Penjual diarahkan ke Portal Penjual kecuali membuka mode pratinjau (?preview=1)
$isPreviewMode = is_admin() && isset($_GET['preview']) && (string)$_GET['preview'] === '1';
if (is_admin() && !$isPreviewMode) {
    header('Location: admin/dashboard.php');
    exit;
}

$pageTitle = $isPreviewMode ? 'Pratinjau Katalog Pembeli' : 'Menu Kantin Hari Ini';

$search = trim((string)($_GET['q'] ?? ''));
$rawKat = trim((string)($_GET['kategori'] ?? ($_GET['category'] ?? '')));
$lapak  = trim((string)($_GET['lapak'] ?? ''));
$sort   = trim((string)($_GET['sort'] ?? 'terbaru'));

$allowedLapaks = allowed_lapaks();
if ($lapak !== '' && !array_key_exists($lapak, $allowedLapaks)) {
    $lapak = '';
}
if (!in_array($sort, ['terbaru', 'populer', 'harga'], true)) {
    $sort = 'terbaru';
}

$catStmt = $pdo->prepare('SELECT id, nama_kategori, deskripsi FROM categories ORDER BY id ASC');
$catStmt->execute();
$categories = $catStmt->fetchAll();

$activeKategoriName = '';
$activeCategoryId   = 0;
if ($rawKat !== '') {
    foreach ($categories as $c) {
        if ((ctype_digit($rawKat) && (int)$rawKat === (int)$c['id'])
            || strcasecmp($rawKat, $c['nama_kategori']) === 0) {
            $activeCategoryId   = (int)$c['id'];
            $activeKategoriName = $c['nama_kategori'];
            break;
        }
    }
}

$sql    = 'SELECT p.*, c.nama_kategori
           FROM products p
           JOIN categories c ON p.category_id = c.id
           WHERE p.tersedia = 1';
$params = [];

if ($activeCategoryId > 0) {
    $sql .= ' AND p.category_id = ?';
    $params[] = $activeCategoryId;
}

if ($lapak !== '') {
    $sql .= ' AND p.lapak = ?';
    $params[] = $lapak;
}

if ($search !== '') {
    $sql .= ' AND (p.nama_produk LIKE ? OR p.deskripsi LIKE ? OR p.lapak LIKE ?)';
    $kw       = '%' . $search . '%';
    $params[] = $kw;
    $params[] = $kw;
    $params[] = $kw;
}

$orderBy = match ($sort) {
    'populer' => 'p.terjual DESC, p.id DESC',
    'harga'   => 'p.harga ASC, p.id ASC',
    default   => 'p.id DESC',
};
$sql .= ' ORDER BY ' . $orderBy;

$prodStmt = $pdo->prepare($sql);
$prodStmt->execute($params);
$products = $prodStmt->fetchAll();

$buildUrl = static function (array $overrides = []) use ($search, $activeKategoriName, $lapak, $sort, $isPreviewMode): string {
    $state = [
        'q'        => $search,
        'kategori' => $activeKategoriName,
        'lapak'    => $lapak,
        'sort'     => $sort,
    ];
    foreach ($overrides as $k => $v) {
        $state[$k] = $v;
    }
    $clean = [];
    if ($isPreviewMode) $clean['preview'] = '1';
    if ($state['q'] !== '') $clean['q'] = $state['q'];
    if ($state['kategori'] !== '') $clean['kategori'] = $state['kategori'];
    if ($state['lapak'] !== '') $clean['lapak'] = $state['lapak'];
    if ($state['sort'] !== '' && $state['sort'] !== 'terbaru') $clean['sort'] = $state['sort'];
    return 'index.php' . (!empty($clean) ? '?' . http_build_query($clean) : '') . '#katalog';
};

$activeLapakText = $lapak !== '' ? $allowedLapaks[$lapak] : 'Semua lapak';

$categoryIconCards = [
    ['key' => '',        'label' => 'Semua',   'svg' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>'],
    ['key' => 'Makanan', 'label' => 'Makanan', 'svg' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3v7a2 2 0 0 0 2 2h1v9"/><path d="M8 3v5"/><path d="M11 3v7a2 2 0 0 1-2 2"/><path d="M16 3v18"/><path d="M16 3c2.5 0 4 2.5 4 6s-1.5 5-4 5"/></svg>'],
    ['key' => 'Minuman', 'label' => 'Minuman', 'svg' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 7h12l-1.5 13a2 2 0 0 1-2 1.8H9.5a2 2 0 0 1-2-1.8L6 7Z"/><path d="M5 7h14"/><path d="M15 3l-2 4"/></svg>'],
    ['key' => 'Snack',   'label' => 'Snack',   'svg' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a9 9 0 1 0 9 9 4 4 0 0 1-5-5 4 4 0 0 1-4-4Z"/><circle cx="8.5" cy="10.5" r="1"/><circle cx="11.5" cy="15.5" r="1"/><circle cx="15" cy="13" r="1"/></svg>'],
    ['key' => 'Promo',   'label' => 'Promo',   'svg' => '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="7.5" cy="7.5" r="2.5"/><circle cx="16.5" cy="16.5" r="2.5"/></svg>'],
];

require_once __DIR__ . '/includes/header.php';
?>

<?php if ($isPreviewMode): ?>
  <div class="preview-banner">
    <div>
      <strong>Mode Pratinjau Katalog Penjual</strong> — Anda sedang melihat tampilan menu seperti yang dilihat oleh Pembeli.
    </div>
    <a href="admin/dashboard.php" class="btn btn-primary btn-sm">&larr; Kembali ke Portal Penjual</a>
  </div>
<?php endif; ?>

<!-- Bar 5 Ikon Kategori -->
<nav class="category-icon-bar" aria-label="Pilih kategori menu">
  <?php foreach ($categoryIconCards as $item): ?>
    <?php $isActive = (strcasecmp($activeKategoriName, $item['key']) === 0); ?>
    <a href="<?= e($buildUrl(['kategori' => $item['key']])) ?>" class="cat-icon-item <?= $isActive ? 'active' : '' ?>">
      <span class="cat-icon-box" aria-hidden="true"><?= $item['svg'] ?></span>
      <span class="cat-icon-label"><?= e($item['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<!-- Hero Banner Merah Putih -->
<section class="hero-banner">
  <div class="hero-content">
    <span class="hero-eyebrow">PESAN ONLINE &middot; AMBIL DI KANTIN</span>
    <h1>Kantin SMP Negeri 3 Tondano, sekarang bisa dipesan online.</h1>
    <a href="#katalog" class="hero-cta">Lihat Menu &rarr;</a>
  </div>
  <div class="hero-decor" aria-label="Jadwal pengambilan kantin">
    <div class="hero-decor-title">Jadwal Ambil Pre-Order</div>
    <ul class="hero-slots">
      <li><span>Istirahat 1</span><span>09:30</span></li>
      <li><span>Istirahat 2</span><span>12:00</span></li>
      <li><span>Pulang Sekolah</span><span>15:00</span></li>
    </ul>
  </div>
</section>

<!-- Header Katalog, Urutkan & Filter Lapak -->
<section class="section-block" id="katalog">
  <div class="catalog-header-row">
    <div>
      <h2>Menu Hari Ini</h2>
      <p class="muted small mb-0">
        <strong class="mono"><?= count($products) ?></strong> menu &middot; <?= e($activeLapakText) ?>
        <?= $activeKategoriName !== '' ? ' &middot; Kategori ' . e($activeKategoriName) : '' ?>
        <?= $search !== '' ? ' &middot; Pencarian "' . e($search) . '"' : '' ?>
      </p>
    </div>

    <div class="sort-bar" role="navigation" aria-label="Urutkan menu">
      <span class="filter-label">URUTKAN</span>
      <a href="<?= e($buildUrl(['sort' => 'terbaru'])) ?>" class="pill-btn <?= ($sort === 'terbaru') ? 'active' : '' ?>">Terbaru</a>
      <a href="<?= e($buildUrl(['sort' => 'populer'])) ?>" class="pill-btn <?= ($sort === 'populer') ? 'active' : '' ?>">Populer</a>
      <a href="<?= e($buildUrl(['sort' => 'harga'])) ?>" class="pill-btn <?= ($sort === 'harga') ? 'active' : '' ?>">Harga</a>
      <?php if ($search !== '' || $activeKategoriName !== '' || $lapak !== '' || $sort !== 'terbaru'): ?>
        <a href="index.php<?= $isPreviewMode ? '?preview=1' : '' ?>#katalog" class="pill-btn">Reset</a>
      <?php endif; ?>
    </div>
  </div>

  <div class="lapak-bar" role="navigation" aria-label="Filter lapak kantin">
    <span class="filter-label">LAPAK</span>
    <a href="<?= e($buildUrl(['lapak' => ''])) ?>" class="pill-btn <?= ($lapak === '') ? 'active' : '' ?>">Semua lapak</a>
    <?php foreach ($allowedLapaks as $lapakKey => $lapakLabel): ?>
      <a href="<?= e($buildUrl(['lapak' => $lapakKey])) ?>" class="pill-btn <?= ($lapak === $lapakKey) ? 'active' : '' ?>">
        <?= e($lapakLabel) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (empty($products)): ?>
    <div class="card empty-state">
      <h3>Menu Tidak Ditemukan</h3>
      <p class="muted">Tidak ada menu yang cocok dengan filter pencarian, kategori, atau lapak yang dipilih.</p>
      <a href="index.php<?= $isPreviewMode ? '?preview=1' : '' ?>#katalog" class="btn btn-primary btn-sm">Tampilkan Semua Menu</a>
    </div>
  <?php else: ?>
    <div class="product-grid">
      <?php foreach ($products as $p): ?>
        <?php
        $stok       = (int)$p['stok'];
        $terjual    = (int)($p['terjual'] ?? 0);
        $stockClass = $stok <= 0 ? 'out-stock' : ($stok <= 5 ? 'low-stock' : 'in-stock');
        $stockText  = $stok <= 0 ? 'Stok Habis' : 'Stok ' . $stok;
        $detailHref = 'detail.php?id=' . (int)$p['id'] . ($isPreviewMode ? '&preview=1' : '');
        ?>
        <article class="product-card">
          <div class="product-media">
            <a href="<?= e($detailHref) ?>">
              <img class="product-thumb" src="<?= e(menu_img_src($p['gambar'])) ?>" alt="<?= e($p['nama_produk']) ?>">
            </a>
            <span class="overlay-cat"><?= e($p['nama_kategori']) ?></span>
            <span class="overlay-lapak"><?= e($p['lapak'] ?? 'LAPAK 1') ?></span>
          </div>

          <div class="card-body">
            <h3 class="card-title">
              <a href="<?= e($detailHref) ?>"><?= e($p['nama_produk']) ?></a>
            </h3>

            <div class="card-stock-row">
              <span class="<?= $stockClass ?>"><?= e($stockText) ?></span>
              <span class="mono"><?= $terjual ?> terjual</span>
            </div>

            <div class="card-price"><?= format_rupiah((int)$p['harga']) ?></div>

            <?php if ($isPreviewMode): ?>
              <a href="admin/products.php?edit=<?= (int)$p['id'] ?>" class="btn btn-outline btn-sm btn-block">Edit Menu</a>
            <?php elseif ($stok > 0): ?>
              <form method="post" action="cart.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="add">
                <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                <input type="hidden" name="qty" value="1">
                <input type="hidden" name="back" value="index">
                <button type="submit" class="btn btn-primary btn-sm btn-block">+ Keranjang</button>
              </form>
            <?php else: ?>
              <button type="button" class="btn btn-disabled btn-sm btn-block" disabled>Habis</button>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
