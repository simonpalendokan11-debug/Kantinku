<?php
require_once __DIR__ . '/config/database.php';
require_login();

$allowedReturns = [
    'index.php',
    'orders.php',
    'cart.php',
    'checkout.php',
    'privacy.php',
    'admin/dashboard.php',
    'admin/orders.php',
    'admin/products.php',
];

$returnTo = (string)($_POST['return_to'] ?? '');
if (!in_array($returnTo, $allowedReturns, true)) {
    $returnTo = is_admin() ? 'admin/dashboard.php' : 'index.php';
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $returnTo);
    exit;
}

if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('error', 'Token keamanan tidak valid. Silakan coba lagi.');
    header('Location: ' . $returnTo);
    exit;
}

$oldPassword     = (string)($_POST['old_password'] ?? '');
$newPassword     = (string)($_POST['new_password'] ?? '');
$confirmPassword = (string)($_POST['confirm_new_password'] ?? '');

if ($oldPassword === '' || mb_strlen($newPassword) < 6 || mb_strlen($newPassword) > 72) {
    set_flash('error', 'Kata sandi lama wajib diisi dan kata sandi baru minimal 6 karakter.');
    header('Location: ' . $returnTo);
    exit;
}

if ($newPassword !== $confirmPassword) {
    set_flash('error', 'Konfirmasi kata sandi baru tidak cocok.');
    header('Location: ' . $returnTo);
    exit;
}

$user = current_user();
$stmt = $pdo->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
$stmt->execute([(int)$user['id']]);
$row = $stmt->fetch();

if (!$row || !password_verify($oldPassword, $row['password_hash'])) {
    set_flash('error', 'Kata sandi lama yang Anda masukkan salah.');
    header('Location: ' . $returnTo);
    exit;
}

$newHash = password_hash($newPassword, PASSWORD_DEFAULT);
$upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
$upd->execute([$newHash, (int)$user['id']]);

set_flash('success', 'Kata sandi Anda berhasil diperbarui.');
header('Location: ' . $returnTo);
exit;
