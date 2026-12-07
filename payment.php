<?php
require_once __DIR__ . '/config/database.php';
require_login();

$orderId = 0;
if (isset($_POST['order_id']) && ctype_digit((string)$_POST['order_id'])) {
    $orderId = (int)$_POST['order_id'];
} elseif (isset($_GET['order_id']) && ctype_digit((string)$_GET['order_id'])) {
    $orderId = (int)$_GET['order_id'];
}

if ($orderId <= 0) {
    set_flash('error', 'Nomor pesanan tidak valid.');
    header('Location: ' . (is_admin() ? 'admin/orders.php' : 'orders.php'));
    exit;
}

$fetchOrder = static function (PDO $pdo, int $id): ?array {
    $stmt = $pdo->prepare(
        'SELECT o.*, u.nama AS pemesan, u.kelas_unit,
                p.id AS payment_id, p.kode_pembayaran, p.metode, p.nominal, p.status_pembayaran, p.paid_at
         FROM orders o
         JOIN users u ON o.user_id = u.id
         JOIN payments p ON p.order_id = o.id
         WHERE o.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
};

$order = $fetchOrder($pdo, $orderId);
$user  = current_user();

if (!$order || ((int)$order['user_id'] !== (int)$user['id'] && !is_admin())) {
    http_response_code(403);
    set_flash('error', 'Pesanan tidak ditemukan atau Anda tidak berhak mengakses transaksi ini.');
    header('Location: ' . (is_admin() ? 'admin/orders.php' : 'orders.php'));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
        header('Location: payment.php?order_id=' . $orderId);
        exit;
    }

    $simStatus = (string)($_POST['sim_status'] ?? '');
    if (!in_array($simStatus, ['berhasil', 'menunggu', 'gagal'], true)) {
        set_flash('error', 'Aksi pembayaran tidak valid.');
        header('Location: payment.php?order_id=' . $orderId);
        exit;
    }

    $pdo->beginTransaction();
    try {
        $lockOrd = $pdo->prepare(
            'SELECT o.id, o.status_pesanan, p.metode, p.status_pembayaran
             FROM orders o
             JOIN payments p ON p.order_id = o.id
             WHERE o.id = ?
             FOR UPDATE'
        );
        $lockOrd->execute([$orderId]);
        $locked = $lockOrd->fetch();

        if (!$locked) {
            throw new RuntimeException('Data pesanan tidak ditemukan.');
        }

        $itemsStmt = $pdo->prepare(
            'SELECT product_id, qty, nama_produk_snapshot FROM order_items WHERE order_id = ?'
        );
        $itemsStmt->execute([$orderId]);
        $orderItems = $itemsStmt->fetchAll();

        $wasCancelled = ($locked['status_pesanan'] === 'dibatalkan');
        $alreadyPaid  = ($locked['status_pembayaran'] === 'berhasil');

        if ($simStatus === 'berhasil') {
            if ($locked['metode'] === 'bayar_di_kantin' && !is_admin()) {
                throw new RuntimeException('Pembayaran tunai di kantin hanya dapat dikonfirmasi oleh penjual di loket.');
            }
            if ($wasCancelled) {
                throw new RuntimeException('Pesanan yang sudah dibatalkan tidak dapat dibayar kembali. Silakan buat pesanan baru.');
            }

            if (!$alreadyPaid) {
                $updPay = $pdo->prepare(
                    'UPDATE payments SET status_pembayaran = ?, paid_at = ? WHERE order_id = ?'
                );
                $updPay->execute(['berhasil', date('Y-m-d H:i:s'), $orderId]);

                $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                $updOrd->execute(['diproses', $orderId]);
            }

            $pdo->commit();
            set_flash('success', 'Pembayaran berhasil diterima! Pesanan Anda sedang disiapkan oleh kantin.');
        } elseif ($simStatus === 'menunggu') {
            if (!$alreadyPaid && !$wasCancelled) {
                $nextOrderStatus = ($locked['metode'] === 'bayar_di_kantin')
                    ? 'menunggu_konfirmasi'
                    : 'menunggu_pembayaran';

                $updPay = $pdo->prepare(
                    'UPDATE payments SET status_pembayaran = ?, paid_at = NULL WHERE order_id = ?'
                );
                $updPay->execute(['menunggu', $orderId]);

                $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                $updOrd->execute([$nextOrderStatus, $orderId]);
            }

            $pdo->commit();
            set_flash('info', 'Status pembayaran tetap Menunggu. Anda dapat melanjutkan pembayaran kapan saja dari Pesanan Saya.');
            header('Location: ' . (is_admin() ? 'admin/orders.php' : 'orders.php'));
            exit;
        } else {
            // Batalkan pembayaran / pesanan -> status_pembayaran = gagal, status_pesanan = dibatalkan, kembalikan stok sekali saja
            if ($alreadyPaid && !is_admin()) {
                throw new RuntimeException('Pesanan yang sudah lunas tidak dapat dibatalkan oleh pembeli.');
            }

            if (!$wasCancelled) {
                $restore = $pdo->prepare('UPDATE products SET stok = stok + ?, terjual = GREATEST(0, terjual - ?) WHERE id = ?');
                foreach ($orderItems as $it) {
                    $restore->execute([(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
                }
            }

            $updPay = $pdo->prepare(
                'UPDATE payments SET status_pembayaran = ?, paid_at = NULL WHERE order_id = ?'
            );
            $updPay->execute(['gagal', $orderId]);

            $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
            $updOrd->execute(['dibatalkan', $orderId]);

            $pdo->commit();
            $msg = $wasCancelled
                ? 'Pembayaran tetap dibatalkan (stok menu sudah dikembalikan sebelumnya).'
                : 'Pembayaran dibatalkan dan stok menu telah dikembalikan.';
            set_flash('warning', $msg);
        }
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Gagal memperbarui status pembayaran.');
    }

    header('Location: payment.php?order_id=' . $orderId);
    exit;
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$itemsStmt->execute([$orderId]);
$items = $itemsStmt->fetchAll();

$vaNumber     = '8803 3026 ' . str_pad((string)$order['id'], 6, '0', STR_PAD_LEFT);
$vaPlain      = str_replace(' ', '', $vaNumber);
$payStatus    = (string)$order['status_pembayaran'];
$orderStatus  = (string)$order['status_pesanan'];
$isWaiting    = ($payStatus === 'menunggu' && $orderStatus !== 'dibatalkan');
$isPaid       = ($payStatus === 'berhasil');
$isCancelled  = ($payStatus === 'gagal' || $orderStatus === 'dibatalkan');
$isCashMethod = ($order['metode'] === 'bayar_di_kantin');
$backHref     = is_admin() ? 'admin/orders.php' : 'orders.php';
$backText     = is_admin() ? 'Kembali ke Pesanan Masuk' : 'Kembali ke Pesanan Saya';

$pageTitle = 'Pembayaran ' . $order['kode_pesanan'];
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-block payment-shell">
  <article class="card payment-card">
    <!-- 1. HEADER KARTU PEMBAYARAN -->
    <div class="payment-card-head">
      <div class="payment-head-left">
        <a href="<?= e($backHref) ?>" class="payment-back-btn">&larr; <?= e($backText) ?></a>
        <h1 class="payment-order-code"><?= e($order['kode_pesanan']) ?></h1>
        <div class="payment-meta-line">
          <span><strong><?= e($order['pemesan']) ?></strong> (<?= e($order['kelas_unit']) ?>)</span>
          <span aria-hidden="true">&middot;</span>
          <span>Ambil: <strong><?= e($order['waktu_ambil']) ?></strong></span>
          <span aria-hidden="true">&middot;</span>
          <span class="mono"><?= e($order['created_at']) ?></span>
        </div>
      </div>

      <div class="payment-badges">
        <span class="badge <?= status_badge_class($payStatus) ?>">
          Pembayaran: <?= e(status_label($payStatus)) ?>
        </span>
        <span class="badge <?= status_badge_class($orderStatus) ?>">
          Pesanan: <?= e(status_label($orderStatus)) ?>
        </span>
      </div>
    </div>

    <!-- 2. KARTU INSTRUKSI METODE PEMBAYARAN -->
    <div class="payment-instruction-card">
      <div class="pay-inst-grid">
        <div>
          <div class="pay-method-eyebrow">Metode Pembayaran</div>
          <h2 class="pay-method-title"><?= e(payment_method_label($order['metode'])) ?></h2>

          <?php if ($order['metode'] === 'virtual_account'): ?>
            <div class="small muted">Nomor Virtual Account</div>
            <div class="va-box">
              <span class="va-code"><?= e($vaNumber) ?></span>
              <button
                type="button"
                class="btn btn-outline btn-sm btn-copy"
                data-copy-text="<?= e($vaPlain) ?>"
                data-copy-feedback="vaCopyFeedback"
              >Salin No. VA</button>
              <span class="copy-feedback" id="vaCopyFeedback" aria-live="polite"></span>
            </div>
            <ol class="pay-steps">
              <li>Buka aplikasi mobile banking atau ATM, lalu pilih menu <strong>Transfer Virtual Account</strong>.</li>
              <li>Masukkan nomor Virtual Account di atas atas nama <strong>KantinKu — SMP Negeri 3 Tondano</strong>.</li>
              <li>Periksa nominal tagihan, selesaikan transfer, lalu klik tombol <strong>Saya Sudah Bayar</strong> di bawah.</li>
            </ol>

          <?php elseif ($order['metode'] === 'ewallet_simulasi'): ?>
            <div class="qr-row">
              <div class="qr-frame">
                <img class="qr-sim-img" src="<?= e(qris_sim_svg($order['kode_pembayaran'])) ?>" alt="Kode QRIS KantinKu">
              </div>
              <div class="qr-meta">
                <div class="qr-meta-row">Merchant: <strong>KantinKu — SMP Negeri 3 Tondano</strong></div>
                <div class="qr-meta-row">Kode Transaksi: <code><?= e($order['kode_pembayaran']) ?></code></div>
                <p class="muted small mb-0" style="margin-top:8px;">
                  Pindai kode QRIS di samping menggunakan aplikasi e-wallet atau mobile banking Anda, lalu klik <strong>Saya Sudah Bayar</strong> setelah transaksi berhasil.
                </p>
              </div>
            </div>

          <?php else: ?>
            <div class="cash-code-box">
              <span class="cash-code-label">Kode Pengambilan Loket Kantin</span>
              <span class="cash-code-value"><?= e($order['kode_pesanan']) ?></span>
            </div>
            <p class="small mb-0" style="color:var(--text-secondary);">
              Tunjukkan kode pesanan di atas ke loket kantin pada jadwal <strong><?= e($order['waktu_ambil']) ?></strong>. Pembayaran tunai dilakukan langsung kepada penjual saat pengambilan pesanan.
            </p>
          <?php endif; ?>
        </div>

        <div class="pay-total-box">
          <div class="pay-total-label">Total Tagihan</div>
          <div class="pay-total-amount"><?= format_rupiah((int)$order['nominal']) ?></div>
          <div class="pay-ref-chip">Ref: <code><?= e($order['kode_pembayaran']) ?></code></div>
        </div>
      </div>
    </div>

    <!-- 3. TABEL RINCIAN PESANAN -->
    <h3 class="payment-section-title">Rincian Pesanan</h3>
    <div class="table-responsive payment-table-wrap">
      <table class="data-table" style="min-width:440px;">
        <thead>
          <tr>
            <th>Menu</th>
            <th>Harga</th>
            <th>Qty</th>
            <th class="text-right">Subtotal</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($items as $it): ?>
            <tr>
              <td><strong><?= e($it['nama_produk_snapshot']) ?></strong></td>
              <td class="mono"><?= format_rupiah((int)$it['harga_satuan']) ?></td>
              <td class="mono"><?= (int)$it['qty'] ?> porsi</td>
              <td class="text-right mono"><strong><?= format_rupiah((int)$it['subtotal']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <td colspan="3">Total Akhir</td>
            <td class="text-right mono" style="color:var(--red-header);font-size:1.08rem;">
              <?= format_rupiah((int)$order['nominal']) ?>
            </td>
          </tr>
        </tfoot>
      </table>
    </div>

    <?php if (!empty($order['catatan'])): ?>
      <div class="payment-note-box">
        <strong>Catatan Pesanan:</strong> <?= e($order['catatan']) ?>
      </div>
    <?php endif; ?>

    <!-- 4. BAR AKSI PEMBAYARAN NATURAL ATAU BANNER STATUS AKHIR -->
    <?php if ($isWaiting): ?>
      <?php if ($isCashMethod && !is_admin()): ?>
        <div class="payment-cash-note">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
          <span>Tunjukkan kode pesanan ini saat mengambil pesanan di loket kantin. Penjual akan mengonfirmasi pembayaran Anda.</span>
        </div>

        <div class="payment-action-bar">
          <div class="payment-action-primary">
            <a href="orders.php" class="btn btn-outline">Kembali ke Pesanan Saya</a>
          </div>
          <form method="post" action="payment.php" class="inline-form" data-confirm="Batalkan pesanan <?= e($order['kode_pesanan']) ?>? Stok menu akan dikembalikan otomatis ke katalog.">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <input type="hidden" name="sim_status" value="gagal">
            <button type="submit" class="btn btn-danger-outline">Batalkan Pesanan</button>
          </form>
        </div>

      <?php elseif (!is_admin()): ?>
        <div class="payment-action-bar">
          <div class="payment-action-primary">
            <form method="post" action="payment.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
              <input type="hidden" name="sim_status" value="berhasil">
              <button type="submit" class="btn btn-pay-primary">Saya Sudah Bayar</button>
            </form>
            <a href="orders.php" class="btn btn-outline">Bayar Nanti</a>
          </div>

          <form method="post" action="payment.php" class="inline-form" data-confirm="Batalkan pembayaran untuk pesanan <?= e($order['kode_pesanan']) ?>? Pesanan akan dibatalkan dan stok menu dikembalikan otomatis.">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <input type="hidden" name="sim_status" value="gagal">
            <button type="submit" class="btn btn-danger-outline">Batalkan Pembayaran</button>
          </form>
        </div>

      <?php else: ?>
        <div class="payment-action-bar">
          <div class="payment-action-primary">
            <form method="post" action="payment.php" class="inline-form">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
              <input type="hidden" name="sim_status" value="berhasil">
              <button type="submit" class="btn btn-pay-primary">Konfirmasi Bayar &amp; Proses</button>
            </form>
            <a href="admin/orders.php" class="btn btn-outline">Kembali ke Pesanan Masuk</a>
          </div>

          <form method="post" action="payment.php" class="inline-form" data-confirm="Batalkan pesanan <?= e($order['kode_pesanan']) ?>? Stok menu akan dikembalikan otomatis.">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="order_id" value="<?= (int)$order['id'] ?>">
            <input type="hidden" name="sim_status" value="gagal">
            <button type="submit" class="btn btn-danger-outline">Batalkan Pesanan</button>
          </form>
        </div>
      <?php endif; ?>

    <?php elseif ($isPaid): ?>
      <div class="payment-status-banner banner-paid" role="status">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
        <div>
          <?php if ($orderStatus === 'siap_diambil'): ?>
            Pembayaran berhasil diterima pada <span class="mono"><?= e($order['paid_at'] ?: $order['created_at']) ?></span>. Pesanan Anda sudah <strong>Siap Diambil</strong> di kantin.
          <?php elseif ($orderStatus === 'selesai'): ?>
            Pembayaran berhasil diterima pada <span class="mono"><?= e($order['paid_at'] ?: $order['created_at']) ?></span>. Pesanan Anda telah <strong>Selesai</strong>.
          <?php else: ?>
            Pembayaran berhasil diterima pada <span class="mono"><?= e($order['paid_at'] ?: $order['created_at']) ?></span>. Pesanan Anda sedang diproses oleh kantin.
          <?php endif; ?>
        </div>
      </div>

    <?php elseif ($isCancelled): ?>
      <div class="payment-status-banner banner-cancelled" role="status">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
        <div>Pembayaran dibatalkan dan stok menu telah dikembalikan.</div>
      </div>
    <?php endif; ?>
  </article>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
