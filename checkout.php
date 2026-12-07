<?php
require_once __DIR__ . '/config/database.php';
require_login();

if (is_admin()) {
    set_flash('info', 'Checkout belanja khusus untuk akun Pembeli.');
    header('Location: admin/dashboard.php');
    exit;
}

if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    set_flash('warning', 'Keranjang Anda masih kosong. Silakan pilih menu terlebih dahulu.');
    header('Location: cart.php');
    exit;
}

$pickupSlots    = allowed_pickup_slots();
$paymentMethods = allowed_payment_methods();
$user           = current_user();
$errors         = [];

$selectedSlot   = $pickupSlots[0];
$selectedMethod = 'ewallet_simulasi';
$catatan        = '';

$loadCartSummary = static function (PDO $pdo, array $cart): array {
    $ids = array_values(array_filter(array_map('intval', array_keys($cart)), static fn(int $v): bool => $v > 0));
    if (empty($ids)) {
        return ['items' => [], 'total' => 0];
    }
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT id, lapak, nama_produk, harga, stok, tersedia FROM products WHERE id IN ($placeholders)"
    );
    $stmt->execute($ids);
    $byId = [];
    foreach ($stmt->fetchAll() as $row) {
        $byId[(int)$row['id']] = $row;
    }

    $items = [];
    $total = 0;
    foreach ($ids as $pid) {
        $qty = (int)($cart[$pid] ?? 0);
        if ($qty <= 0 || !isset($byId[$pid])) {
            continue;
        }
        $p = $byId[$pid];
        if ((int)$p['tersedia'] !== 1 || (int)$p['stok'] <= 0) {
            continue;
        }
        $subtotal = (int)$p['harga'] * $qty;
        $total   += $subtotal;
        $items[]  = [
            'id'       => (int)$p['id'],
            'lapak'    => $p['lapak'] ?? 'LAPAK 1',
            'nama'     => $p['nama_produk'],
            'harga'    => (int)$p['harga'],
            'stok'     => (int)$p['stok'],
            'qty'      => $qty,
            'subtotal' => $subtotal,
        ];
    }
    return ['items' => $items, 'total' => $total];
};

$summary = $loadCartSummary($pdo, $_SESSION['cart']);
if (empty($summary['items'])) {
    $_SESSION['cart'] = [];
    set_flash('warning', 'Menu di keranjang sudah tidak tersedia. Silakan pilih menu lain.');
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $selectedSlot   = (string)($_POST['waktu_ambil'] ?? '');
        $selectedMethod = (string)($_POST['metode'] ?? '');
        $catatan        = trim((string)($_POST['catatan'] ?? ''));

        if (!in_array($selectedSlot, $pickupSlots, true)) {
            $errors[] = 'Jadwal pengambilan tidak valid.';
        }
        if (!array_key_exists($selectedMethod, $paymentMethods)) {
            $errors[] = 'Metode pembayaran tidak valid.';
        }
        if (mb_strlen($catatan) > 255) {
            $errors[] = 'Catatan pesanan maksimal 255 karakter.';
        }

        if (empty($errors)) {
            $cartIds = array_values(array_filter(array_map('intval', array_keys($_SESSION['cart'])), static fn(int $v): bool => $v > 0));
            if (empty($cartIds)) {
                $errors[] = 'Keranjang belanja kosong.';
            } else {
                $pdo->beginTransaction();
                try {
                    $placeholders = implode(',', array_fill(0, count($cartIds), '?'));
                    $lockStmt = $pdo->prepare(
                        "SELECT id, nama_produk, harga, stok, tersedia
                         FROM products
                         WHERE id IN ($placeholders)
                         FOR UPDATE"
                    );
                    $lockStmt->execute($cartIds);
                    $lockedProducts = [];
                    foreach ($lockStmt->fetchAll() as $row) {
                        $lockedProducts[(int)$row['id']] = $row;
                    }

                    $orderLines = [];
                    $totalHarga = 0;

                    foreach ($cartIds as $pid) {
                        $qty = (int)($_SESSION['cart'][$pid] ?? 0);
                        if ($qty <= 0) {
                            continue;
                        }
                        if (!isset($lockedProducts[$pid])) {
                            throw new RuntimeException('Salah satu menu di keranjang sudah tidak tersedia.');
                        }
                        $prod = $lockedProducts[$pid];
                        if ((int)$prod['tersedia'] !== 1) {
                            throw new RuntimeException('Menu "' . $prod['nama_produk'] . '" sedang dinonaktifkan oleh kantin.');
                        }
                        if ((int)$prod['stok'] < $qty) {
                            throw new RuntimeException(
                                'Stok "' . $prod['nama_produk'] . '" tersisa ' . (int)$prod['stok'] . ' porsi, tidak mencukupi untuk ' . $qty . ' porsi.'
                            );
                        }

                        $hargaSatuan = (int)$prod['harga'];
                        $subtotal    = $hargaSatuan * $qty;
                        $totalHarga += $subtotal;
                        $orderLines[] = [
                            'product_id' => $pid,
                            'nama'       => $prod['nama_produk'],
                            'harga'      => $hargaSatuan,
                            'qty'        => $qty,
                            'subtotal'   => $subtotal,
                        ];
                    }

                    if (empty($orderLines) || $totalHarga <= 0) {
                        throw new RuntimeException('Tidak ada item valid untuk diproses.');
                    }

                    $suffix         = date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(2)));
                    $kodePesanan    = 'KNT-' . $suffix;
                    $kodePembayaran = 'PAY-' . $suffix;
                    $initialStatus  = ($selectedMethod === 'bayar_di_kantin')
                        ? 'menunggu_konfirmasi'
                        : 'menunggu_pembayaran';

                    $insOrder = $pdo->prepare(
                        'INSERT INTO orders (kode_pesanan, user_id, waktu_ambil, catatan, total_harga, status_pesanan)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $insOrder->execute([
                        $kodePesanan,
                        (int)$user['id'],
                        $selectedSlot,
                        $catatan !== '' ? $catatan : null,
                        $totalHarga,
                        $initialStatus,
                    ]);
                    $orderId = (int)$pdo->lastInsertId();

                    $insItem  = $pdo->prepare(
                        'INSERT INTO order_items (order_id, product_id, nama_produk_snapshot, harga_satuan, qty, subtotal)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $updStock = $pdo->prepare(
                        'UPDATE products SET stok = stok - ?, terjual = terjual + ? WHERE id = ? AND stok >= ?'
                    );

                    foreach ($orderLines as $line) {
                        $insItem->execute([
                            $orderId,
                            $line['product_id'],
                            $line['nama'],
                            $line['harga'],
                            $line['qty'],
                            $line['subtotal'],
                        ]);
                        $updStock->execute([$line['qty'], $line['qty'], $line['product_id'], $line['qty']]);
                        if ($updStock->rowCount() !== 1) {
                            throw new RuntimeException('Gagal mengurangi stok untuk menu "' . $line['nama'] . '".');
                        }
                    }

                    $insPay = $pdo->prepare(
                        'INSERT INTO payments (order_id, kode_pembayaran, metode, nominal, status_pembayaran, paid_at)
                         VALUES (?, ?, ?, ?, ?, NULL)'
                    );
                    $insPay->execute([
                        $orderId,
                        $kodePembayaran,
                        $selectedMethod,
                        $totalHarga,
                        'menunggu',
                    ]);

                    $pdo->commit();

                    $_SESSION['cart'] = [];
                    set_flash('success', 'Pesanan ' . $kodePesanan . ' berhasil dibuat! Silakan lanjutkan konfirmasi pembayaran.');
                    header('Location: payment.php?order_id=' . $orderId);
                    exit;
                } catch (Throwable $ex) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errors[] = $ex instanceof RuntimeException
                        ? $ex->getMessage()
                        : 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.';
                    $summary = $loadCartSummary($pdo, $_SESSION['cart']);
                }
            }
        }
    }
}

$pageTitle = 'Checkout Pre-Order';
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Checkout Pre-Order</h1>
      <p class="muted small mb-0">Lengkapi jadwal pengambilan di KantinKu SMP Negeri 3 Tondano dan pilih metode pembayaran.</p>
    </div>
    <a href="cart.php" class="btn btn-outline btn-sm">&larr; Kembali ke Keranjang</a>
  </div>

  <?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
      <ul>
        <?php foreach ($errors as $err): ?>
          <li><?= e($err) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" action="checkout.php" id="checkoutForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

    <div class="two-col-layout">
      <div class="card form-card">
        <h2 style="margin-top:0;margin-bottom:14px;">Data Pengambilan &amp; Pembayaran</h2>

        <div class="info-callout">
          <strong>Pemesan:</strong> <?= e($user['nama']) ?> &middot;
          <span><?= e($user['kelas_unit']) ?></span> &middot;
          <span class="mono small"><?= e($user['email']) ?></span>
        </div>

        <div class="form-group">
          <label for="waktu_ambil">Jadwal Pengambilan di Kantin</label>
          <select id="waktu_ambil" name="waktu_ambil" required>
            <?php foreach ($pickupSlots as $slot): ?>
              <option value="<?= e($slot) ?>" <?= ($selectedSlot === $slot) ? 'selected' : '' ?>>
                <?= e($slot) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="form-group">
          <label for="catatan">Catatan untuk Lapak Kantin (Opsional)</label>
          <textarea id="catatan" name="catatan" rows="3" maxlength="255" placeholder="Sambal roa dipisah, es batu sedikit, tanpa daun bawang..."><?= e($catatan) ?></textarea>
        </div>

        <div class="form-group mb-0">
          <label>Metode Pembayaran</label>
          <div class="radio-group">
            <?php foreach ($paymentMethods as $methodKey => $info): ?>
              <label class="radio-card">
                <input type="radio" name="metode" value="<?= e($methodKey) ?>" <?= ($selectedMethod === $methodKey) ? 'checked' : '' ?> required>
                <span>
                  <strong><?= e($info['title']) ?></strong>
                  <small><?= e($info['desc']) ?></small>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <aside class="card sticky-summary">
        <h2>Ringkasan Pembayaran</h2>
        <ul class="summary-list">
          <?php foreach ($summary['items'] as $item): ?>
            <li>
              <span>
                <strong><?= e($item['nama']) ?></strong>
                <div class="muted small"><?= e($item['lapak']) ?> &middot; <span class="mono"><?= (int)$item['qty'] ?> &times; <?= format_rupiah($item['harga']) ?></span></div>
              </span>
              <strong class="mono"><?= format_rupiah($item['subtotal']) ?></strong>
            </li>
          <?php endforeach; ?>
        </ul>

        <div class="summary-total-box">
          <span>Total Bayar</span>
          <span class="price-lg"><?= format_rupiah($summary['total']) ?></span>
        </div>

        <div class="mt-16">
          <button type="submit" class="btn btn-primary btn-lg btn-block">Buat Pesanan &amp; Lanjut Bayar</button>
        </div>

        <p class="muted small mt-12 mb-0">
          Stok menu dikunci dan dikurangi secara atomik saat pesanan dikonfirmasi.
        </p>
      </aside>
    </div>
  </form>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
