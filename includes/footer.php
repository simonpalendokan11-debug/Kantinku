</main>

<footer class="site-footer">
  <div class="container footer-bar">
    <div class="footer-brand">
      KantinKu &middot; SMP Negeri 3 Tondano
    </div>
    <div class="footer-links-inline">
      <?php if (is_admin()): ?>
        <a href="<?= e($basePath ?? '') ?>admin/dashboard.php">Ringkasan</a>
        <a href="<?= e($basePath ?? '') ?>admin/orders.php">Pesanan Masuk</a>
        <a href="<?= e($basePath ?? '') ?>admin/products.php">Kelola Menu</a>
      <?php else: ?>
        <a href="<?= e($basePath ?? '') ?>index.php">Menu Hari Ini</a>
        <a href="<?= e($basePath ?? '') ?>orders.php">Pesanan Saya</a>
      <?php endif; ?>
      <a href="<?= e($basePath ?? '') ?>privacy.php">Kebijakan Privasi</a>
      <span>&middot;</span>
      <span>&copy; <?= date('Y') ?> Sistem E-Business Kantin Sekolah</span>
    </div>
  </div>
</footer>

<?php if (is_logged_in()): ?>
  <?php
  $curFile  = basename($_SERVER['PHP_SELF'] ?? 'index.php');
  $returnTo = (($basePath ?? '') === '../' ? 'admin/' : '') . $curFile;
  ?>
  <div class="modal-backdrop" id="changePasswordModal" role="dialog" aria-modal="true" aria-labelledby="changePwdTitle">
    <div class="modal-dialog" style="max-width:440px;">
      <div class="modal-header">
        <h2 id="changePwdTitle">Ubah Kata Sandi</h2>
        <button type="button" class="modal-close" data-close-modal aria-label="Tutup">&times;</button>
      </div>
      <div class="modal-body">
        <form method="post" action="<?= e($basePath ?? '') ?>change_password.php" id="changePasswordForm">
          <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">

          <div class="form-group">
            <label for="old_password">Kata Sandi Lama</label>
            <div class="password-field">
              <input type="password" id="old_password" name="old_password" required placeholder="Masukkan kata sandi saat ini">
              <button type="button" class="password-toggle" data-toggle-password="old_password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <div class="form-group">
            <label for="new_password">Kata Sandi Baru</label>
            <div class="password-field">
              <input type="password" id="new_password" name="new_password" minlength="6" required placeholder="Minimal 6 karakter">
              <button type="button" class="password-toggle" data-toggle-password="new_password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <div class="form-group">
            <label for="confirm_new_password">Konfirmasi Kata Sandi Baru</label>
            <div class="password-field">
              <input type="password" id="confirm_new_password" name="confirm_new_password" minlength="6" required placeholder="Ulangi kata sandi baru">
              <button type="button" class="password-toggle" data-toggle-password="confirm_new_password" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
              </button>
            </div>
          </div>

          <div class="hero-actions" style="justify-content:flex-end;">
            <button type="button" class="btn btn-outline btn-sm" data-close-modal>Batal</button>
            <button type="submit" class="btn btn-primary btn-sm">Simpan Kata Sandi</button>
          </div>
        </form>
      </div>
    </div>
  </div>
<?php endif; ?>

<script src="<?= e($basePath ?? '') ?>assets/js/app.js"></script>
</body>
</html>
