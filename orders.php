<?php
require_once __DIR__ . '/config/database.php';
require_login();

if (is_admin()) {
    header('Location: admin/orders.php');
    exit;
}

$user = current_user();

// Tangani aksi pembeli: Konfirmasi Pesanan Diterima & Hapus Riwayat (Selesai/Dibatalkan)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
    } else {
        $action  = (string)($_POST['action'] ?? '');
        $orderId = (isset($_POST['order_id']) && ctype_digit((string)$_POST['order_id'])) ? (int)$_POST['order_id'] : 0;

        if ($orderId > 0 && $action === 'confirm_received') {
            $upd = $pdo->prepare(
                "UPDATE orders SET status_pesanan = 'selesai'
                 WHERE id = ? AND user_id = ? AND status_pesanan = 'siap_diambil'"
            );
            $upd->execute([$orderId, (int)$user['id']]);
            if ($upd->rowCount() === 1) {
                set_flash('success', 'Terima kasih! Pesanan berhasil dikonfirmasi diterima dan selesai.');
            } else {
                set_flash('warning', 'Pesanan belum berstatus Siap Diambil.');
            }
        } elseif ($orderId > 0 && $action === 'delete_history') {
            $del = $pdo->prepare(
                "DELETE FROM orders
                 WHERE id = ? AND user_id = ? AND status_pesanan IN ('selesai', 'dibatalkan')"
            );
            $del->execute([$orderId, (int)$user['id']]);
            if ($del->rowCount() === 1) {
                set_flash('info', 'Riwayat pesanan berhasil dihapus.');
            } else {
                set_flash('warning', 'Hanya pesanan berstatus Selesai atau Dibatalkan yang dapat dihapus.');
            }
        }
    }
    header('Location: orders.php');
    exit;
}

$stmt = $pdo->prepare(
    'SELECT o.*, p.kode_pembayaran, p.metode, p.status_pembayaran, p.paid_at
     FROM orders o
     LEFT JOIN payments p ON p.order_id = o.id
     WHERE o.user_id = ?
     ORDER BY o.created_at DESC, o.id DESC'
);
$stmt->execute([(int)$user['id']]);
$allOrders = $stmt->fetchAll();

$statusFilter   = (string)($_GET['status'] ?? 'all');
$allowedFilters = ['all', 'menunggu', 'diproses', 'siap_diambil', 'selesai', 'dibatalkan'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

$orders = array_values(array_filter($allOrders, static function (array $o) use ($statusFilter): bool {
    if ($statusFilter === 'all') return true;
    if ($statusFilter === 'menunggu') return in_array($o['status_pesanan'], ['menunggu_pembayaran', 'menunggu_konfirmasi'], true);
    return $o['status_pesanan'] === $statusFilter;
}));

$itemsByOrder = [];
if (!empty($orders)) {
    $orderIds     = array_map(static fn(array $o): int => (int)$o['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemStmt     = $pdo->prepare(
        "SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC"
    );
    $itemStmt->execute($orderIds);
    foreach ($itemStmt->fetchAll() as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}

$stepIndex = static function (string $status): int {
    return match ($status) {
        'menunggu_pembayaran', 'menunggu_konfirmasi' => 0,
        'diproses'     => 1,
        'siap_diambil' => 2,
        'selesai'      => 3,
        default        => -1,
    };
};

$pageTitle = 'Pesanan Saya';
require_once __DIR__ . '/includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Pesanan Saya</h1>
      <p class="muted small mb-0">
        Riwayat pre-order atas nama <strong><?= e($user['nama']) ?></strong> (<?= e($user['kelas_unit']) ?>).
      </p>
    </div>
    <a href="index.php#katalog" class="btn btn-primary btn-sm">+ Buat Pesanan Baru</a>
  </div>

  <?php if (!empty($allOrders)): ?>
    <div class="lapak-bar" style="border-bottom:none;padding-bottom:0;margin-bottom:16px;" role="navigation" aria-label="Filter status pesanan">
      <a href="orders.php" class="pill-btn <?= ($statusFilter === 'all') ? 'active' : '' ?>">Semua (<?= count($allOrders) ?>)</a>
      <a href="orders.php?status=menunggu" class="pill-btn <?= ($statusFilter === 'menunggu') ? 'active' : '' ?>">Menunggu</a>
      <a href="orders.php?status=diproses" class="pill-btn <?= ($statusFilter === 'diproses') ? 'active' : '' ?>">Sedang Disiapkan</a>
      <a href="orders.php?status=siap_diambil" class="pill-btn <?= ($statusFilter === 'siap_diambil') ? 'active' : '' ?>">Siap Diambil</a>
      <a href="orders.php?status=selesai" class="pill-btn <?= ($statusFilter === 'selesai') ? 'active' : '' ?>">Selesai</a>
      <a href="orders.php?status=dibatalkan" class="pill-btn <?= ($statusFilter === 'dibatalkan') ? 'active' : '' ?>">Dibatalkan</a>
    </div>
  <?php endif; ?>

  <?php if (empty($orders)): ?>
    <div class="card empty-state">
      <h2><?= empty($allOrders) ? 'Belum Ada Riwayat Pesanan' : 'Tidak Ada Pesanan pada Filter Ini' ?></h2>
      <p class="muted">
        <?= empty($allOrders)
            ? 'Mulai pre-order menu favorit Anda dari KantinKu SMP Negeri 3 Tondano.'
            : 'Pilih tab status lain untuk melihat seluruh riwayat pesanan Anda.' ?>
      </p>
      <a href="<?= empty($allOrders) ? 'index.php#katalog' : 'orders.php' ?>" class="btn btn-primary">
        <?= empty($allOrders) ? 'Lihat Menu Hari Ini' : 'Tampilkan Semua Pesanan' ?>
      </a>
    </div>
  <?php else: ?>
    <div class="order-list">
      <?php foreach ($orders as $o): ?>
        <?php
        $oid        = (int)$o['id'];
        $payStatus  = $o['status_pembayaran'] ?? 'menunggu';
        $ordStatus  = $o['status_pesanan'];
        $ordItems   = $itemsByOrder[$oid] ?? [];
        $curIdx     = $stepIndex($ordStatus);
        $canConfirm = ($ordStatus === 'siap_diambil');
        $canDelete  = in_array($ordStatus, ['selesai', 'dibatalkan'], true);
        ?>
        <article class="card order-card">
          <div class="order-card-head">
            <div>
              <strong class="mono"><?= e($o['kode_pesanan']) ?></strong>
              <div class="muted small" style="margin-top:4px;">
                <span class="mono"><?= e($o['created_at']) ?></span> &middot;
                Jadwal Ambil: <strong><?= e($o['waktu_ambil']) ?></strong>
              </div>
              <?php if (!empty($o['catatan'])): ?>
                <div class="muted small">Catatan: <em><?= e($o['catatan']) ?></em></div>
              <?php endif; ?>
            </div>
            <div class="status-stack">
              <span class="badge <?= status_badge_class($payStatus) ?>">Pembayaran: <?= e(status_label($payStatus)) ?></span>
              <span class="badge <?= status_badge_class($ordStatus) ?>">Pesanan: <?= e(status_label($ordStatus)) ?></span>
            </div>
          </div>

          <?php if ($ordStatus !== 'dibatalkan'): ?>
            <?php
            $steps = ['Menunggu Pembayaran', 'Sedang Disiapkan', 'Siap Diambil', 'Selesai'];
            ?>
            <div class="order-progress" aria-label="Progres pesanan">
              <?php foreach ($steps as $idx => $lbl): ?>
                <?php
                $cls = $idx < $curIdx ? 'done' : ($idx === $curIdx ? 'current' : '');
                ?>
                <span class="prog-step <?= $cls ?>">
                  <?= $idx <= $curIdx ? '&#10003;' : '&#9675;' ?> <?= e($lbl) ?>
                </span>
                <?php if ($idx < count($steps) - 1): ?>
                  <span class="prog-arrow">&rarr;</span>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <ul class="order-items-mini">
            <?php foreach ($ordItems as $it): ?>
              <li>
                <span><?= e($it['nama_produk_snapshot']) ?> <strong class="mono">&times;<?= (int)$it['qty'] ?></strong></span>
                <span class="mono"><strong><?= format_rupiah((int)$it['subtotal']) ?></strong></span>
              </li>
            <?php endforeach; ?>
          </ul>

          <div class="order-card-foot">
            <div>
              <div class="muted small">
                <?= e(payment_method_label($o['metode'] ?? null)) ?>
                <?php if (!empty($o['kode_pembayaran'])): ?>
                  &middot; <code><?= e($o['kode_pembayaran']) ?></code>
                <?php endif; ?>
              </div>
              <div class="price-lg" style="font-size:1.18rem;margin-top:3px;"><?= format_rupiah((int)$o['total_harga']) ?></div>
            </div>

            <div class="hero-actions">
              <?php if ($canConfirm): ?>
                <form method="post" action="orders.php" class="inline-form" data-confirm="Konfirmasi pesanan <?= e($o['kode_pesanan']) ?> sudah Anda terima?">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="confirm_received">
                  <input type="hidden" name="order_id" value="<?= $oid ?>">
                  <button type="submit" class="btn btn-success btn-sm">Konfirmasi Pesanan Diterima</button>
                </form>
              <?php endif; ?>

              <?php if ($payStatus === 'menunggu' && $ordStatus !== 'dibatalkan'): ?>
                <a href="payment.php?order_id=<?= $oid ?>" class="btn btn-primary btn-sm">
                  <?= ($o['metode'] === 'bayar_di_kantin') ? 'Lihat Kode Bayar' : 'Lanjutkan Pembayaran' ?>
                </a>
              <?php else: ?>
                <a href="payment.php?order_id=<?= $oid ?>" class="btn btn-outline btn-sm">Detail Pesanan</a>
              <?php endif; ?>

              <?php if ($canDelete): ?>
                <form method="post" action="orders.php" class="inline-form" data-confirm="Hapus riwayat pesanan <?= e($o['kode_pesanan']) ?>?">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="action" value="delete_history">
                  <input type="hidden" name="order_id" value="<?= $oid ?>">
                  <button type="submit" class="btn btn-danger-outline btn-sm">Hapus Riwayat</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
