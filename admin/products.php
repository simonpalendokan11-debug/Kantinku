<?php
require_once __DIR__ . '/../config/database.php';
require_admin('../');

$basePath      = '../';
$pageTitle     = 'Kelola Menu — Portal Penjual';
$allowedImages = allowed_menu_images();
$allowedLapaks = allowed_lapaks();
$errors        = [];
$lastAction    = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $action     = (string)($_POST['action'] ?? '');
        $lastAction = $action;

        if ($action === 'add_category') {
            $namaKat = trim((string)($_POST['nama_kategori'] ?? ''));
            $descKat = trim((string)($_POST['deskripsi_kategori'] ?? ''));
            if (mb_strlen($namaKat) < 3 || mb_strlen($namaKat) > 80) {
                $errors[] = 'Nama kategori harus 3–80 karakter.';
            }
            if (mb_strlen($descKat) > 255) {
                $errors[] = 'Deskripsi kategori maksimal 255 karakter.';
            }

            if (empty($errors)) {
                try {
                    $stmt = $pdo->prepare('INSERT INTO categories (nama_kategori, deskripsi) VALUES (?, ?)');
                    $stmt->execute([$namaKat, $descKat !== '' ? $descKat : null]);
                    set_flash('success', 'Kategori baru "' . $namaKat . '" berhasil ditambahkan.');
                    header('Location: products.php');
                    exit;
                } catch (PDOException $ex) {
                    $errors[] = 'Nama kategori sudah digunakan atau gagal disimpan.';
                }
            }
        }

        if ($action === 'save_product') {
            $id         = isset($_POST['id']) && ctype_digit((string)$_POST['id']) ? (int)$_POST['id'] : 0;
            $categoryId = isset($_POST['category_id']) && ctype_digit((string)$_POST['category_id']) ? (int)$_POST['category_id'] : 0;
            $lapak      = trim((string)($_POST['lapak'] ?? 'LAPAK 1'));
            $nama       = trim((string)($_POST['nama_produk'] ?? ''));
            $deskripsi  = trim((string)($_POST['deskripsi'] ?? ''));
            $harga      = isset($_POST['harga']) && ctype_digit((string)$_POST['harga']) ? (int)$_POST['harga'] : -1;
            $stok       = isset($_POST['stok']) && ctype_digit((string)$_POST['stok']) ? (int)$_POST['stok'] : -1;
            $gambar     = (string)($_POST['gambar'] ?? 'menu-nasgor');
            $tersedia   = isset($_POST['tersedia']) ? 1 : 0;

            if ($categoryId <= 0) {
                $errors[] = 'Kategori wajib dipilih.';
            } else {
                $chkCat = $pdo->prepare('SELECT id FROM categories WHERE id = ? LIMIT 1');
                $chkCat->execute([$categoryId]);
                if (!$chkCat->fetch()) {
                    $errors[] = 'Kategori yang dipilih tidak ditemukan.';
                }
            }

            if (!array_key_exists($lapak, $allowedLapaks)) $errors[] = 'Lapak kantin tidak valid.';
            if (mb_strlen($nama) < 3 || mb_strlen($nama) > 120) $errors[] = 'Nama menu harus 3–120 karakter.';
            if (mb_strlen($deskripsi) < 5) $errors[] = 'Deskripsi menu minimal 5 karakter.';
            if ($harga < 500 || $harga > 500000) $errors[] = 'Harga harus antara Rp 500 – Rp 500.000.';
            if ($stok < 0 || $stok > 1000) $errors[] = 'Stok harus antara 0 – 1000 porsi.';
            if (!array_key_exists($gambar, $allowedImages)) $gambar = 'menu-nasgor';

            if (empty($errors)) {
                if ($id > 0) {
                    $stmt = $pdo->prepare(
                        'UPDATE products
                         SET category_id = ?, lapak = ?, nama_produk = ?, deskripsi = ?, harga = ?, stok = ?, gambar = ?, tersedia = ?
                         WHERE id = ?'
                    );
                    $stmt->execute([$categoryId, $lapak, $nama, $deskripsi, $harga, $stok, $gambar, $tersedia, $id]);
                    set_flash('success', 'Menu "' . $nama . '" berhasil diperbarui.');
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO products (category_id, lapak, nama_produk, deskripsi, harga, stok, terjual, gambar, tersedia)
                         VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)'
                    );
                    $stmt->execute([$categoryId, $lapak, $nama, $deskripsi, $harga, $stok, $gambar, $tersedia]);
                    set_flash('success', 'Menu baru "' . $nama . '" berhasil ditambahkan.');
                }
                header('Location: products.php');
                exit;
            }
        }

        if ($action === 'toggle_availability') {
            $id = isset($_POST['id']) && ctype_digit((string)$_POST['id']) ? (int)$_POST['id'] : 0;
            if ($id > 0) {
                $chk = $pdo->prepare('SELECT nama_produk, stok, tersedia FROM products WHERE id = ? LIMIT 1');
                $chk->execute([$id]);
                $prod = $chk->fetch();
                if ($prod) {
                    $currentlyAvailable = ((int)$prod['tersedia'] === 1 && (int)$prod['stok'] > 0);
                    if ($currentlyAvailable) {
                        $upd = $pdo->prepare('UPDATE products SET tersedia = 0 WHERE id = ?');
                        $upd->execute([$id]);
                        set_flash('info', 'Menu "' . $prod['nama_produk'] . '" ditandai Habis / Nonaktif.');
                    } else {
                        $newStok = max(15, (int)$prod['stok']);
                        $upd = $pdo->prepare('UPDATE products SET tersedia = 1, stok = ? WHERE id = ?');
                        $upd->execute([$newStok, $id]);
                        set_flash('success', 'Menu "' . $prod['nama_produk'] . '" kini Tersedia kembali (stok ' . $newStok . ' porsi).');
                    }
                }
                $redirLapak = trim((string)($_POST['filter_lapak'] ?? ''));
                header('Location: products.php' . (array_key_exists($redirLapak, $allowedLapaks) ? '?lapak=' . rawurlencode($redirLapak) : ''));
                exit;
            }
        }

        if ($action === 'delete_product') {
            $id = isset($_POST['id']) && ctype_digit((string)$_POST['id']) ? (int)$_POST['id'] : 0;
            if ($id > 0) {
                try {
                    $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
                    $stmt->execute([$id]);
                    set_flash('info', 'Menu berhasil dihapus secara permanen.');
                } catch (PDOException $ex) {
                    $upd = $pdo->prepare('UPDATE products SET tersedia = 0, stok = 0 WHERE id = ?');
                    $upd->execute([$id]);
                    set_flash('warning', 'Menu sudah memiliki riwayat transaksi sehingga dinonaktifkan dari katalog.');
                }
                header('Location: products.php');
                exit;
            }
        }
    }
}

$editProduct = null;
if (isset($_GET['edit']) && ctype_digit((string)$_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
    $stmt->execute([(int)$_GET['edit']]);
    $editProduct = $stmt->fetch() ?: null;
}

$filterLapak = trim((string)($_GET['lapak'] ?? ''));
if ($filterLapak !== '' && !array_key_exists($filterLapak, $allowedLapaks)) {
    $filterLapak = '';
}

$catStmt = $pdo->prepare('SELECT * FROM categories ORDER BY id ASC');
$catStmt->execute();
$categories = $catStmt->fetchAll();

$prodSql    = 'SELECT p.*, c.nama_kategori FROM products p JOIN categories c ON p.category_id = c.id';
$prodParams = [];
if ($filterLapak !== '') {
    $prodSql .= ' WHERE p.lapak = ?';
    $prodParams[] = $filterLapak;
}
$prodSql .= ' ORDER BY p.id DESC';
$prodStmt = $pdo->prepare($prodSql);
$prodStmt->execute($prodParams);
$products = $prodStmt->fetchAll();

$openProductModal  = ($editProduct !== null) || (!empty($errors) && $lastAction === 'save_product');
$openCategoryModal = (!empty($errors) && $lastAction === 'add_category');

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Kelola Menu &amp; Lapak</h1>
      <p class="muted small mb-0">Tambah, edit, hapus, atau ubah status Tersedia/Habis setiap menu kantin.</p>
    </div>
    <div class="hero-actions">
      <button type="button" class="btn btn-outline btn-sm" data-open-modal="categoryModal">+ Tambah Kategori</button>
      <button type="button" class="btn btn-primary btn-sm" data-open-modal="productModal">+ Tambah Menu Baru</button>
    </div>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <!-- Filter Lapak Penjual -->
  <div class="lapak-bar" style="border-bottom:none;padding-bottom:0;margin-bottom:16px;" role="navigation" aria-label="Filter lapak">
    <span class="filter-label">FILTER LAPAK</span>
    <a href="products.php" class="pill-btn <?= ($filterLapak === '') ? 'active' : '' ?>">Semua lapak</a>
    <?php foreach ($allowedLapaks as $lKey => $lLabel): ?>
      <a href="products.php?lapak=<?= rawurlencode($lKey) ?>" class="pill-btn <?= ($filterLapak === $lKey) ? 'active' : '' ?>"><?= e($lLabel) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="card table-card">
    <div class="table-card-header">
      <h2>Daftar Menu (<span class="mono"><?= count($products) ?></span>)</h2>
      <?php if ($editProduct): ?>
        <a href="products.php" class="btn btn-outline btn-sm">Tutup Mode Edit</a>
      <?php endif; ?>
    </div>

    <?php if (empty($products)): ?>
      <div class="empty-state">
        <p class="muted mb-0">Belum ada menu pada lapak ini.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Menu</th>
              <th>Lapak</th>
              <th>Kategori</th>
              <th>Harga</th>
              <th>Stok</th>
              <th>Ketersediaan</th>
              <th class="text-right">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($products as $p): ?>
              <?php
              $stok        = (int)$p['stok'];
              $isAvailable = ((int)$p['tersedia'] === 1 && $stok > 0);
              ?>
              <tr>
                <td>
                  <div class="product-cell">
                    <img class="table-thumb" src="<?= e(menu_img_src($p['gambar'])) ?>" alt="<?= e($p['nama_produk']) ?>">
                    <div>
                      <strong><?= e($p['nama_produk']) ?></strong>
                      <div class="muted small mono">#<?= (int)$p['id'] ?> &middot; <?= (int)($p['terjual'] ?? 0) ?> terjual</div>
                    </div>
                  </div>
                </td>
                <td><span class="badge badge-lapak"><?= e($p['lapak'] ?? 'LAPAK 1') ?></span></td>
                <td><?= e($p['nama_kategori']) ?></td>
                <td class="mono"><strong><?= format_rupiah((int)$p['harga']) ?></strong></td>
                <td class="mono"><?= $stok ?> porsi</td>
                <td>
                  <span class="badge <?= $isAvailable ? 'badge-success' : 'badge-danger' ?>">
                    <?= $isAvailable ? 'Tersedia' : 'Habis' ?>
                  </span>
                </td>
                <td class="text-right">
                  <div class="action-cell" style="justify-content:flex-end;">
                    <form method="post" action="products.php" class="inline-form">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="toggle_availability">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <input type="hidden" name="filter_lapak" value="<?= e($filterLapak) ?>">
                      <button type="submit" class="btn <?= $isAvailable ? 'btn-warning' : 'btn-success' ?> btn-sm">
                        <?= $isAvailable ? 'Set Habis' : 'Set Tersedia' ?>
                      </button>
                    </form>
                    <a href="products.php?edit=<?= (int)$p['id'] ?>" class="btn btn-outline btn-sm">Edit</a>
                    <form method="post" action="products.php" class="inline-form" data-confirm="Hapus menu '<?= e($p['nama_produk']) ?>'?">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="delete_product">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="btn btn-danger-outline btn-sm">Hapus</button>
                    </form>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- Modal Tambah / Edit Menu -->
<div class="modal-backdrop <?= $openProductModal ? 'open' : '' ?>" id="productModal" <?= $editProduct ? 'data-close-url="products.php"' : '' ?> role="dialog" aria-modal="true" aria-labelledby="productModalTitle">
  <div class="modal-dialog">
    <div class="modal-header">
      <h2 id="productModalTitle"><?= $editProduct ? 'Edit Menu #' . (int)$editProduct['id'] : 'Tambah Menu Baru' ?></h2>
      <?php if ($editProduct): ?>
        <a href="products.php" class="modal-close" aria-label="Tutup" style="display:grid;place-items:center;">&times;</a>
      <?php else: ?>
        <button type="button" class="modal-close" data-close-modal aria-label="Tutup">&times;</button>
      <?php endif; ?>
    </div>
    <div class="modal-body">
      <form method="post" action="products.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="save_product">
        <input type="hidden" name="id" value="<?= (int)($editProduct['id'] ?? 0) ?>">

        <div class="form-group">
          <label for="nama_produk">Nama Menu</label>
          <input type="text" id="nama_produk" name="nama_produk" maxlength="120" value="<?= e($editProduct['nama_produk'] ?? '') ?>" placeholder="Nasi Kuning Cakalang" required>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="category_id">Kategori</label>
            <select id="category_id" name="category_id" required>
              <?php foreach ($categories as $c): ?>
                <option value="<?= (int)$c['id'] ?>" <?= ((int)($editProduct['category_id'] ?? 0) === (int)$c['id']) ? 'selected' : '' ?>><?= e($c['nama_kategori']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group">
            <label for="lapak">Lapak / Gerai</label>
            <select id="lapak" name="lapak" required>
              <?php foreach ($allowedLapaks as $lKey => $lLabel): ?>
                <option value="<?= e($lKey) ?>" <?= (($editProduct['lapak'] ?? 'LAPAK 1') === $lKey) ? 'selected' : '' ?>><?= e($lLabel) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="form-row-2">
          <div class="form-group">
            <label for="harga">Harga (Rp)</label>
            <input type="number" id="harga" name="harga" min="500" max="500000" step="500" value="<?= (int)($editProduct['harga'] ?? 10000) ?>" required>
          </div>
          <div class="form-group">
            <label for="stok">Stok Porsi</label>
            <input type="number" id="stok" name="stok" min="0" max="1000" value="<?= (int)($editProduct['stok'] ?? 20) ?>" required>
          </div>
        </div>

        <div class="form-group">
          <label for="gambar">Ilustrasi Menu</label>
          <select id="gambar" name="gambar">
            <?php foreach ($allowedImages as $k => $lbl): ?>
              <option value="<?= e($k) ?>" <?= (($editProduct['gambar'] ?? 'menu-nasgor') === $k) ? 'selected' : '' ?>><?= e($lbl) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="deskripsi">Deskripsi Menu</label>
          <textarea id="deskripsi" name="deskripsi" rows="3" placeholder="Jelaskan komposisi dan porsi menu..." required><?= e($editProduct['deskripsi'] ?? '') ?></textarea>
        </div>

        <div class="form-group checkbox-group">
          <label for="tersedia">
            <input type="checkbox" id="tersedia" name="tersedia" value="1" <?= ((int)($editProduct['tersedia'] ?? 1) === 1) ? 'checked' : '' ?>>
            <span>Tampilkan di katalog Pembeli (Aktif)</span>
          </label>
        </div>

        <div class="hero-actions" style="justify-content:flex-end;">
          <?php if ($editProduct): ?>
            <a href="products.php" class="btn btn-outline">Batal</a>
          <?php else: ?>
            <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
          <?php endif; ?>
          <button type="submit" class="btn btn-primary"><?= $editProduct ? 'Simpan Perubahan' : 'Tambah Menu' ?></button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- Modal Tambah Kategori -->
<div class="modal-backdrop <?= $openCategoryModal ? 'open' : '' ?>" id="categoryModal" role="dialog" aria-modal="true" aria-labelledby="categoryModalTitle">
  <div class="modal-dialog" style="max-width:440px;">
    <div class="modal-header">
      <h2 id="categoryModalTitle">Tambah Kategori Menu</h2>
      <button type="button" class="modal-close" data-close-modal aria-label="Tutup">&times;</button>
    </div>
    <div class="modal-body">
      <form method="post" action="products.php">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="action" value="add_category">
        <div class="form-group">
          <label for="nama_kategori">Nama Kategori</label>
          <input type="text" id="nama_kategori" name="nama_kategori" maxlength="80" required placeholder="Buah Potong">
        </div>
        <div class="form-group">
          <label for="deskripsi_kategori">Deskripsi Singkat</label>
          <input type="text" id="deskripsi_kategori" name="deskripsi_kategori" maxlength="255" placeholder="Buah segar higienis siap santap">
        </div>
        <div class="hero-actions" style="justify-content:flex-end;">
          <button type="button" class="btn btn-outline" data-close-modal>Batal</button>
          <button type="submit" class="btn btn-primary">Simpan Kategori</button>
        </div>
      </form>
      <hr class="divider">
      <h3 style="margin:0 0 8px;font-size:0.95rem;">Kategori Tersimpan</h3>
      <ul class="simple-list small">
        <?php foreach ($categories as $c): ?>
          <li><strong><?= e($c['nama_kategori']) ?></strong> — <span class="muted"><?= e($c['deskripsi'] ?: '-') ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
