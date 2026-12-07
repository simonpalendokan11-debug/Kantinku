<?php
require_once __DIR__ . '/../config/database.php';
require_admin('../');

$basePath  = '../';
$pageTitle = 'Ringkasan Portal Penjual';

$stmtPaid = $pdo->prepare('SELECT COALESCE(SUM(nominal), 0) FROM payments WHERE status_pembayaran = ?');
$stmtPaid->execute(['berhasil']);
$totalPaid = (int)$stmtPaid->fetchColumn();

$stmtPending = $pdo->prepare(
    'SELECT COUNT(*) FROM orders WHERE status_pesanan IN (?, ?, ?)'
);
$stmtPending->execute(['menunggu_pembayaran', 'menunggu_konfirmasi', 'diproses']);
$needProcessCount = (int)$stmtPending->fetchColumn();

$stmtReady = $pdo->prepare('SELECT COUNT(*) FROM orders WHERE status_pesanan = ?');
$stmtReady->execute(['siap_diambil']);
$readyCount = (int)$stmtReady->fetchColumn();

$stmtActiveMenu = $pdo->prepare('SELECT COUNT(*) FROM products WHERE tersedia = 1 AND stok > 0');
$stmtActiveMenu->execute();
$activeMenuCount = (int)$stmtActiveMenu->fetchColumn();

$stmtQueue = $pdo->prepare(
    'SELECT o.*, u.nama AS pemesan, u.kelas_unit, p.status_pembayaran, p.metode
     FROM orders o
     JOIN users u ON o.user_id = u.id
     LEFT JOIN payments p ON p.order_id = o.id
     ORDER BY FIELD(o.status_pesanan, "menunggu_konfirmasi", "diproses", "menunggu_pembayaran", "siap_diambil", "selesai", "dibatalkan"), o.created_at DESC
     LIMIT 8'
);
$stmtQueue->execute();
$queueOrders = $stmtQueue->fetchAll();

require_once __DIR__ . '/../includes/header.php';
?>
<section class="section-block">
  <div class="section-header">
    <div>
      <h1>Ringkasan Operasional Kantin</h1>
      <p class="muted small mb-0">Pantau performa harian dan proses antrean pesanan SMP Negeri 3 Tondano.</p>
    </div>
    <div class="hero-actions">
      <a href="products.php" class="btn btn-outline btn-sm">Kelola Menu</a>
      <a href="orders.php" class="btn btn-primary btn-sm">Buka Semua Pesanan</a>
    </div>
  </div>

  <!-- 4 KPI Bersih Portal Penjual -->
  <div class="kpi-strip">
    <div class="kpi-tile kpi-green">
      <span class="kpi-label">Pendapatan Berhasil</span>
      <span class="kpi-value mono"><?= format_rupiah($totalPaid) ?></span>
      <span class="kpi-sub">Total pembayaran lunas</span>
    </div>
    <div class="kpi-tile kpi-amber">
      <span class="kpi-label">Perlu Diproses</span>
      <span class="kpi-value mono"><?= $needProcessCount ?></span>
      <span class="kpi-sub">Menunggu &amp; sedang disiapkan</span>
    </div>
    <div class="kpi-tile kpi-blue">
      <span class="kpi-label">Siap Diambil</span>
      <span class="kpi-value mono"><?= $readyCount ?></span>
      <span class="kpi-sub">Menunggu pengambilan siswa</span>
    </div>
    <div class="kpi-tile">
      <span class="kpi-label">Total Menu Aktif</span>
      <span class="kpi-value mono"><?= $activeMenuCount ?></span>
      <span class="kpi-sub">Tersedia dengan stok aktif</span>
    </div>
  </div>

  <!-- Antrean Pesanan Terbaru + Aksi Proses Cepat -->
  <div class="card table-card">
    <div class="table-card-header">
      <h2>Antrean Pesanan Terbaru</h2>
      <a href="orders.php" class="btn btn-outline btn-sm">Kelola Semua Pesanan</a>
    </div>

    <?php if (empty($queueOrders)): ?>
      <div class="empty-state">
        <p class="muted mb-0">Belum ada pesanan masuk saat ini.</p>
      </div>
    <?php else: ?>
      <div class="table-responsive">
        <table class="data-table">
          <thead>
            <tr>
              <th>Kode Pesanan</th>
              <th>Pembeli</th>
              <th>Jadwal Ambil</th>
              <th>Total &amp; Metode</th>
              <th>Status</th>
              <th class="text-right">Aksi Cepat</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($queueOrders as $ro): ?>
              <?php
              $oid       = (int)$ro['id'];
              $ordStatus = $ro['status_pesanan'];
              $payStatus = $ro['status_pembayaran'] ?? 'menunggu';
              ?>
              <tr>
                <td>
                  <strong class="mono"><a href="../payment.php?order_id=<?= $oid ?>"><?= e($ro['kode_pesanan']) ?></a></strong>
                  <div class="muted small mono"><?= e($ro['created_at']) ?></div>
                </td>
                <td>
                  <strong><?= e($ro['pemesan']) ?></strong>
                  <div class="muted small"><?= e($ro['kelas_unit']) ?></div>
                </td>
                <td class="small"><strong><?= e($ro['waktu_ambil']) ?></strong></td>
                <td>
                  <strong class="mono"><?= format_rupiah((int)$ro['total_harga']) ?></strong>
                  <div class="muted small"><?= e(payment_method_label($ro['metode'] ?? null)) ?></div>
                </td>
                <td>
                  <div class="status-stack">
                    <span class="badge <?= status_badge_class($payStatus) ?>">Bayar: <?= e(status_label($payStatus)) ?></span>
                    <span class="badge <?= status_badge_class($ordStatus) ?>"><?= e(status_label($ordStatus)) ?></span>
                  </div>
                </td>
                <td class="text-right">
                  <div class="action-cell" style="justify-content:flex-end;">
                    <?php if (in_array($ordStatus, ['menunggu_konfirmasi', 'menunggu_pembayaran'], true)): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="confirm_pay_process">
                        <input type="hidden" name="return_to" value="dashboard.php">
                        <button type="submit" class="btn btn-primary btn-sm">Konfirmasi &amp; Proses</button>
                      </form>
                    <?php elseif ($ordStatus === 'diproses'): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="mark_ready">
                        <input type="hidden" name="return_to" value="dashboard.php">
                        <button type="submit" class="btn btn-info btn-sm">Tandai Siap Diambil</button>
                      </form>
                    <?php elseif ($ordStatus === 'siap_diambil'): ?>
                      <form method="post" action="orders.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="order_id" value="<?= $oid ?>">
                        <input type="hidden" name="quick_action" value="mark_done">
                        <input type="hidden" name="return_to" value="dashboard.php">
                        <button type="submit" class="btn btn-success btn-sm">Selesaikan</button>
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
