<?php
require_once __DIR__ . '/config/database.php';
require_login();

if (is_admin()) {
    set_flash('info', 'Keranjang belanja khusus untuk akun Pembeli.');
    header('Location: admin/dashboard.php');
    exit;
}

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: cart.php');
        exit;
    }

    $action    = (string)($_POST['action'] ?? '');
    $productId = (isset($_POST['product_id']) && ctype_digit((string)$_POST['product_id'])) ? (int)$_POST['product_id'] : 0;
    $back      = (string)($_POST['back'] ?? 'cart');

    if ($action === 'add' && $productId > 0) {
        $qty = (isset($_POST['qty']) && ctype_digit((string)$_POST['qty'])) ? (int)$_POST['qty'] : 1;
        $qty = max(1, $qty);

        $stmt = $pdo->prepare('SELECT id, nama_produk, stok, tersedia FROM products WHERE id = ? LIMIT 1');
        $stmt->execute([$productId]);
        $prod = $stmt->fetch();

        if (!$prod || (int)$prod['tersedia'] !== 1 || (int)$prod['stok'] <= 0) {
            set_flash('error', 'Menu tidak tersedia atau stok sedang habis.');
        } else {
            $currentQty = (int)($_SESSION['cart'][$productId] ?? 0);
            $newQty     = $currentQty + $qty;
            $maxStok    = (int)$prod['stok'];

            if ($newQty > $maxStok) {
                $_SESSION['cart'][$productId] = $maxStok;
                set_flash('warning', 'Jumlah "' . $prod['nama_produk'] . '" disesuaikan ke stok maksimum (' . $maxStok . ' porsi).');
            } else {
                $_SESSION['cart'][$productId] = $newQty;
                set_flash('success', '"' . $prod['nama_produk'] . '" ditambahkan ke keranjang (' . $newQty . ' porsi).');
            }
        }

        if ($back === 'index') {
            header('Location: index.php#katalog');
        } elseif ($back === 'detail') {
            header('Location: detail.php?id=' . $productId);
        } else {
            header('Location: cart.php');
        }
        exit;
    }

    if ($action === 'update' && $productId > 0) {
        $rawQty = (string)($_POST['qty'] ?? '0');
        $qty    = ctype_digit($rawQty) ? (int)$rawQty : 0;

        if ($qty <= 0) {
            unset($_SESSION['cart'][$productId]);
            set_flash('info', 'Item telah dihapus dari keranjang.');
        } else {
            $stmt = $pdo->prepare('SELECT id, nama_produk, stok, tersedia FROM products WHERE id = ? LIMIT 1');
            $stmt->execute([$productId]);
            $prod = $stmt->fetch();

            if (!$prod || (int)$prod['tersedia'] !== 1 || (int)$prod['stok'] <= 0) {
                unset($_SESSION['cart'][$productId]);
                set_flash('warning', 'Item dihapus karena sudah tidak tersedia atau stok habis.');
            } else {
                $maxStok = (int)$prod['stok'];
                if ($qty > $maxStok) {
                    $_SESSION['cart'][$productId] = $maxStok;
                    set_flash('warning', 'Jumlah "' . $prod['nama_produk'] . '" disesuaikan menjadi ' . $maxStok . ' porsi.');
                } else {
                    $_SESSION['cart'][$productId] = $qty;
                    set_flash('success', 'Jumlah porsi "' . $prod['nama_produk'] . '" berhasil diperbarui.');
                }
            }
        }
        header('Location: cart.php');
        exit;
    }

    if ($action === 'remove' && $productId > 0) {
        unset($_SESSION['cart'][$productId]);
        set_flash('info', 'Menu dihapus dari keranjang.');
        header('Location: cart.php');
        exit;
    }

    if ($action === 'clear') {
        $_SESSION['cart'] = [];
        set_flash('info', 'Seluruh isi keranjang telah dikosongkan.');
        header('Location: cart.php');
        exit;
    }

    header('Location: cart.php');
    exit;
}

$cartItems  = [];
$grandTotal = 0;
$adjustNote = [];

if (!empty($_SESSION['cart'])) {
    $ids = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), static fn(int $v): bool => $v > 0));
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT p.*, c.nama_kategori
             FROM products p
             JOIN categories c ON p.category_id = c.id
             WHERE p.id IN ($placeholders)"
        );
        $stmt->execute($ids);
        $productsById = [];
        foreach ($stmt->fetchAll() as $row) {
            $productsById[(int)$row['id']] = $row;
        }

        foreach ($ids as $pid) {
            $reqQty = (int)($_SESSION['cart'][$pid] ?? 0);
            if ($reqQty <= 0 || !isset($productsById[$pid])) {
                unset($_SESSION['cart'][$pid]);
                continue;
            }
            $prod = $productsById[$pid];
            $stok = (int)$prod['stok'];
            if ((int)$prod['tersedia'] !== 1 || $stok <= 0) {
                unset($_SESSION['cart'][$pid]);
                $adjustNote[] = '"' . $prod['nama_produk'] . '" dihapus karena stok habis/nonaktif.';
                continue;
            }
            if ($reqQty > $stok) {
                $reqQty = $stok;
                $_SESSION['cart'][$pid] = $stok;
                $adjustNote[] = 'Jumlah "' . $prod['nama_produk'] . '" disesuaikan ke stok terbaru (' . $stok . ' porsi).';
            }
            $subtotal    = (int)$prod['harga'] * $reqQty;
            $grandTotal += $subtotal;
            $cartItems[] = [
                'product'  => $prod,
                'qty'      => $reqQty,
                'subtotal' => $subtotal,
            ];
        }
    }
}

$pageTitle = 'Keranjang Belanja';
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Keranjang Pre-Order</h1>
      <p class="muted small mb-0">Periksa kembali daftar menu dan porsi sebelum melanjutkan ke checkout.</p>
    </div>
    <a href="index.php#katalog" class="btn btn-outline btn-sm">+ Tambah Menu Lain</a>
  </div>

  <?php if (!empty($adjustNote)): ?>
    <div class="alert alert-warning" role="alert">
      <ul><?php foreach ($adjustNote as $note): ?><li><?= e($note) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <?php if (empty($cartItems)): ?>
    <div class="card empty-state">
      <h2>Keranjang Belanja Masih Kosong</h2>
      <p class="muted">Pilih makanan, minuman, atau snack favorit Anda dari KantinKu SMP Negeri 3 Tondano.</p>
      <a href="index.php#katalog" class="btn btn-primary">Jelajahi Menu Hari Ini</a>
    </div>
  <?php else: ?>
    <div class="two-col-layout">
      <div class="card table-card">
        <div class="table-card-header">
          <h2>Daftar Pesanan (<span class="mono"><?= cart_count() ?></span> porsi)</h2>
          <form method="post" action="cart.php" class="inline-form" data-confirm="Kosongkan seluruh isi keranjang?">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="clear">
            <button type="submit" class="btn btn-danger-outline btn-sm">Kosongkan</button>
          </form>
        </div>

        <div class="table-responsive">
          <table class="data-table">
            <thead>
              <tr>
                <th>Menu</th>
                <th>Harga</th>
                <th>Jumlah</th>
                <th>Subtotal</th>
                <th class="text-right">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($cartItems as $item): ?>
                <?php $p = $item['product']; ?>
                <tr>
                  <td>
                    <div class="product-cell">
                      <img class="table-thumb" src="<?= e(menu_img_src($p['gambar'])) ?>" alt="<?= e($p['nama_produk']) ?>">
                      <div>
                        <strong><a href="detail.php?id=<?= (int)$p['id'] ?>"><?= e($p['nama_produk']) ?></a></strong>
                        <div class="muted small"><?= e($p['lapak'] ?? 'LAPAK 1') ?> &middot; Sisa <span class="mono"><?= (int)$p['stok'] ?></span></div>
                      </div>
                    </div>
                  </td>
                  <td class="mono"><?= format_rupiah((int)$p['harga']) ?></td>
                  <td>
                    <form method="post" action="cart.php" class="qty-form">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="update">
                      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                      <div class="qty-stepper qty-stepper-sm">
                        <button type="button" class="stepper-btn" data-step="dec" aria-label="Kurangi jumlah">&minus;</button>
                        <input type="number" name="qty" min="0" max="<?= (int)$p['stok'] ?>" value="<?= (int)$item['qty'] ?>" aria-label="Jumlah <?= e($p['nama_produk']) ?>">
                        <button type="button" class="stepper-btn" data-step="inc" aria-label="Tambah jumlah">+</button>
                      </div>
                      <button type="submit" class="btn btn-outline btn-sm">Ubah</button>
                    </form>
                  </td>
                  <td class="mono"><strong><?= format_rupiah($item['subtotal']) ?></strong></td>
                  <td class="text-right">
                    <form method="post" action="cart.php" class="inline-form" data-confirm="Hapus menu ini dari keranjang?">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="action" value="remove">
                      <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="btn btn-danger-outline btn-sm">Hapus</button>
                    </form>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>

      <aside class="card sticky-summary">
        <h2>Ringkasan Pembayaran</h2>
        <div class="summary-meta-row"><span>Jenis Menu</span><strong class="mono"><?= count($cartItems) ?> item</strong></div>
        <div class="summary-meta-row"><span>Total Porsi</span><strong class="mono"><?= cart_count() ?> porsi</strong></div>
        <div class="summary-meta-row"><span>Metode</span><strong>QRIS, VA, Tunai</strong></div>
        <div class="summary-total-box">
          <span>Total Estimasi</span>
          <span class="price-lg"><?= format_rupiah($grandTotal) ?></span>
        </div>
        <div class="mt-16" style="display:flex;flex-direction:column;gap:10px;">
          <a href="checkout.php" class="btn btn-primary btn-lg btn-block">Lanjut ke Checkout &rarr;</a>
          <a href="index.php#katalog" class="btn btn-outline btn-block">Tambah Menu Lain</a>
        </div>
      </aside>
    </div>
  <?php endif; ?>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
