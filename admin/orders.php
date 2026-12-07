<?php
require_once __DIR__ . '/../config/database.php';
require_admin('../');

$basePath  = '../';
$pageTitle = 'Pesanan Masuk — Portal Penjual';

$allowedQuickActions = ['confirm_pay_process', 'mark_ready', 'mark_done', 'cancel_order'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $returnTo = ((string)($_POST['return_to'] ?? '') === 'dashboard.php') ? 'dashboard.php' : 'orders.php';

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('error', 'Token keamanan tidak valid.');
    } else {
        $orderId     = isset($_POST['order_id']) && ctype_digit((string)$_POST['order_id']) ? (int)$_POST['order_id'] : 0;
        $quickAction = (string)($_POST['quick_action'] ?? '');

        if ($orderId > 0 && in_array($quickAction, $allowedQuickActions, true)) {
            $pdo->beginTransaction();
            try {
                $lockStmt = $pdo->prepare(
                    'SELECT o.id, o.kode_pesanan, o.status_pesanan, p.status_pembayaran
                     FROM orders o
                     LEFT JOIN payments p ON p.order_id = o.id
                     WHERE o.id = ?
                     FOR UPDATE'
                );
                $lockStmt->execute([$orderId]);
                $existing = $lockStmt->fetch();

                if (!$existing) {
                    throw new RuntimeException('Pesanan tidak ditemukan.');
                }

                $curStatus    = $existing['status_pesanan'];
                $wasCancelled = ($curStatus === 'dibatalkan');

                if ($quickAction === 'confirm_pay_process') {
                    if ($wasCancelled) {
                        throw new RuntimeException('Pesanan yang sudah dibatalkan tidak dapat diproses ulang.');
                    }
                    $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                    $updOrd->execute(['diproses', $orderId]);

                    $updPay = $pdo->prepare(
                        'UPDATE payments SET status_pembayaran = ?, paid_at = COALESCE(paid_at, ?) WHERE order_id = ?'
                    );
                    $updPay->execute(['berhasil', date('Y-m-d H:i:s'), $orderId]);

                    $pdo->commit();
                    set_flash('success', 'Pesanan ' . $existing['kode_pesanan'] . ' dikonfirmasi lunas dan sedang disiapkan.');
                } elseif ($quickAction === 'mark_ready') {
                    if ($curStatus !== 'diproses') {
                        throw new RuntimeException('Hanya pesanan berstatus Sedang Disiapkan yang dapat ditandai Siap Diambil.');
                    }
                    $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                    $updOrd->execute(['siap_diambil', $orderId]);

                    $pdo->commit();
                    set_flash('success', 'Pesanan ' . $existing['kode_pesanan'] . ' kini berstatus Siap Diambil.');
                } elseif ($quickAction === 'mark_done') {
                    if (!in_array($curStatus, ['siap_diambil', 'diproses'], true)) {
                        throw new RuntimeException('Pesanan tidak dapat diselesaikan dari status saat ini.');
                    }
                    $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                    $updOrd->execute(['selesai', $orderId]);

                    $updPay = $pdo->prepare(
                        'UPDATE payments SET status_pembayaran = ?, paid_at = COALESCE(paid_at, ?) WHERE order_id = ?'
                    );
                    $updPay->execute(['berhasil', date('Y-m-d H:i:s'), $orderId]);

                    $pdo->commit();
                    set_flash('success', 'Pesanan ' . $existing['kode_pesanan'] . ' telah diselesaikan.');
                } elseif ($quickAction === 'cancel_order') {
                    if ($curStatus === 'selesai') {
                        throw new RuntimeException('Pesanan yang sudah selesai tidak dapat dibatalkan.');
                    }
                    if (!$wasCancelled) {
                        $itStmt = $pdo->prepare('SELECT product_id, qty FROM order_items WHERE order_id = ?');
                        $itStmt->execute([$orderId]);
                        $restore = $pdo->prepare('UPDATE products SET stok = stok + ?, terjual = GREATEST(0, terjual - ?) WHERE id = ?');
                        foreach ($itStmt->fetchAll() as $it) {
                            $restore->execute([(int)$it['qty'], (int)$it['qty'], (int)$it['product_id']]);
                        }
                    }

                    $updOrd = $pdo->prepare('UPDATE orders SET status_pesanan = ? WHERE id = ?');
                    $updOrd->execute(['dibatalkan', $orderId]);

                    $updPay = $pdo->prepare('UPDATE payments SET status_pembayaran = ?, paid_at = NULL WHERE order_id = ?');
                    $updPay->execute(['gagal', $orderId]);

                    $pdo->commit();
                    set_flash('warning', 'Pesanan ' . $existing['kode_pesanan'] . ' dibatalkan dan stok menu otomatis dikembalikan.');
                }
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                set_flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'Gagal memproses aksi pesanan.');
            }
        } else {
            set_flash('error', 'Aksi pesanan tidak valid.');
        }
    }

    header('Location: ' . $returnTo);
    exit;
}

$ordStmt = $pdo->prepare(
    'SELECT o.*, u.nama AS pemesan, u.kelas_unit, p.kode_pembayaran, p.metode, p.status_pembayaran
     FROM orders o
     JOIN users u ON o.user_id = u.id
     LEFT JOIN payments p ON p.order_id = o.id
     ORDER BY o.created_at DESC, o.id DESC'
);
$ordStmt->execute();
$allOrders = $ordStmt->fetchAll();

$statusFilter   = (string)($_GET['status'] ?? 'all');
$allowedFilters = ['all', 'perlu_diproses', 'siap_diambil', 'selesai', 'dibatalkan'];
if (!in_array($statusFilter, $allowedFilters, true)) {
    $statusFilter = 'all';
}

$orders = array_values(array_filter($allOrders, static function (array $r) use ($statusFilter): bool {
    if ($statusFilter === 'all') return true;
    if ($statusFilter === 'perlu_diproses') {
        return in_array($r['status_pesanan'], ['menunggu_pembayaran', 'menunggu_konfirmasi', 'diproses'], true);
    }
    return $r['status_pesanan'] === $statusFilter;
}));

$itemsByOrder = [];
if (!empty($orders)) {
    $ids          = array_map(static fn(array $r): int => (int)$r['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $itStmt       = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ($placeholders) ORDER BY id ASC");
    $itStmt->execute($ids);
    foreach ($itStmt->fetchAll() as $it) {
        $itemsByOrder[(int)$it['order_id']][] = $it;
    }
}

$countPerlu = count(array_filter($allOrders, static fn(array $r): bool => in_array($r['status_pesanan'], ['menunggu_pembayaran', 'menunggu_konfirmasi', 'diproses'], true)));
$countReady = count(array_filter($allOrders, static fn(array $r): bool => $r['status_pesanan'] === 'siap_diambil'));

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Pesanan Masuk</h1>
      <p class="muted small mb-0">Kelola tahapan pesanan dengan aksi 1-klik sesuai progres pembayaran dan penyiapan.</p>
    </div>
    <span class="badge badge-lapak">Total: <span class="mono"><?= count($allOrders) ?></span> pesanan</span>
  </div>

  <div class="lapak-bar" style="border-bottom:none;padding-bottom:0;margin-bottom:16px;" role="navigation" aria-label="Filter status pesanan">
    <a href="orders.php" class="pill-btn <?= ($statusFilter === 'all') ? 'active' : '' ?>">Semua (<?= count($allOrders) ?>)</a>
    <a href="orders.php?status=perlu_diproses" class="pill-btn <?= ($statusFilter === 'perlu_diproses') ? 'active' : '' ?>">Perlu Diproses (<?= $countPerlu ?>)</a>
    <a href="orders.php?status=siap_diambil" class="pill-btn <?= ($statusFilter === 'siap_diambil') ? 'active' : '' ?>">Siap Diambil (<?= $countReady ?>)</a>
    <a href="orders.php?status=selesai" class="pill-btn <?= ($statusFilter === 'selesai') ? 'active' : '' ?>">Selesai</a>
    <a href="orders.php?status=dibatalkan" class="pill-btn <?= ($statusFilter === 'dibatalkan') ? 'active' : '' ?>">Dibatalkan</a>
  </div>

  <div class="card table-card">
    <?php if (empty($orders)): ?>
      <div class="empty-state">
        <h3>Tidak Ada Pesanan</h3>
        <p class="muted mb-0">Belum ada pesanan yang sesuai dengan filter tab yang dipilih.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Kode &amp; Waktu</th>
              <th>Pembeli</th>
              <th>Jadwal &amp; Rincian Menu</th>
              <th>Metode &amp; Status Bayar</th>
              <th class="text-right">Aksi 1-Klik</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($orders as $o): ?>
              <?php
              $oid       = (int)$o['id'];
              $ordStatus = $o['status_pesanan'];
              $payStatus = $o['status_pembayaran'] ?? 'menunggu';
              ?>
              <tr>
                <td>
                  <strong class="mono"><a href="../payment.php?order_id=<?= $oid ?>"><?= e($o['kode_pesanan']) ?></a></strong>
                  <div class="muted small mono"><?= e($o['created_at']) ?></div>
                  <div class="mt-8">
                    <span class="badge <?= status_badge_class($ordStatus) ?>"><?= e(status_label($ordStatus)) ?></span>
                  </div>
                </td>
                <td>
                  <strong><?= e($o['pemesan']) ?></strong>
                  <div class="muted small"><?= e($o['kelas_unit']) ?></div>
                </td>
                <td>
                  <div><strong><?= e($o['waktu_ambil']) ?></strong></div>
                  <?php if (!empty($itemsByOrder[$oid])): ?>
                    <ul class="simple-list" style="margin:4px 0;padding-left:16px;">
                      <?php foreach ($itemsByOrder[$oid] as $it): ?>
                        <li class="small" style="margin-bottom:2px;">
                          <?= e($it['nama_produk_snapshot']) ?> <strong class="mono">&times;<?= (int)$it['qty'] ?></strong>
                        </li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                  <?php if (!empty($o['catatan'])): ?>
                    <div class="muted small">Catatan: <em><?= e($o['catatan']) ?></em></div>
                  <?php endif; ?>
                </td>
                <td>
                  <strong class="mono"><?= format_rupiah((int)$o['total_harga']) ?></strong>
                  <div class="muted small"><?= e(payment_method_label($o['metode'] ?? null)) ?></div>
                  <div class="mt-8">
                    <span class="badge <?= status_badge_class($payStatus) ?>">Bayar: <?= e(status_label($payStatus)) ?></span>
                  </div>
                </td>
                <td class="text-right">
                  <div class="action-cell" style="justify-content:flex-end;">
                    <?php if (in_array($ordStatus, ['menunggu_konfirmasi', 'menunggu_pembayaran'], true) && $payStatus === 'menunggu'): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="confirm_pay_process">
                        <button type="submit" class="btn btn-primary btn-sm">Konfirmasi Bayar &amp; Proses</button>
                      </form>
                    <?php elseif ($ordStatus === 'diproses'): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="mark_ready">
                        <button type="submit" class="btn btn-info btn-sm">Tandai Siap Diambil</button>
                      </form>
                    <?php elseif ($ordStatus === 'siap_diambil'): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="mark_done">
                        <button type="submit" class="btn btn-success btn-sm">Selesaikan Pesanan</button>
                      </form>
                    <?php endif; ?>

                    <?php if (!in_array($ordStatus, ['selesai', 'dibatalkan'], true)): ?>
                      <form method="post" action="orders.php" class="inline-form" data-confirm="Batalkan pesanan <?= e($o['kode_pesanan']) ?>? Stok menu akan dikembalikan otomatis.">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="cancel_order">
                        <button type="submit" class="btn btn-danger-outline btn-sm">Batalkan</button>
                      </form>
                    <?php else: ?>
                      <a href="../payment.php?order_id=<?= $oid ?>" class="btn btn-outline btn-sm">Detail</a>
                    <?php endif; ?>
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
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
