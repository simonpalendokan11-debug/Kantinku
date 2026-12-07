<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Makassar');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$configPath = __DIR__ . '/config.php';
$config = file_exists($configPath)
    ? require $configPath
    : require __DIR__ . '/config.example.php';

if (!defined('APP_NAME')) {
    define('APP_NAME', $config['app_name'] ?? 'KantinKu — SMP Negeri 3 Tondano');
}

try {
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
        $config['db_host'],
        $config['db_port'],
        $config['db_name']
    );
    $pdo = new PDO($dsn, $config['db_user'], $config['db_pass'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    die(
        '<div style="font-family:system-ui,sans-serif;max-width:620px;margin:48px auto;padding:24px;border:1px solid #fca5a5;background:#fef2f2;border-radius:12px;color:#7f1d1d;">'
        . '<h2 style="margin-top:0;color:#991b1b;">Koneksi Database Gagal</h2>'
        . '<p>Pastikan layanan MySQL aktif di XAMPP/Laragon dan file <code>database/kantin_sekolah.sql</code> sudah diimpor ke database <code>'
        . htmlspecialchars((string)($config['db_name'] ?? 'kantin_sekolah_db'), ENT_QUOTES, 'UTF-8')
        . '</code>.</p>'
        . '<p style="font-size:0.9rem;color:#991b1b;">Jika kredensial MySQL Anda berbeda dari default (<code>root</code> tanpa password), salin <code>config/config.example.php</code> menjadi <code>config/config.php</code> lalu sesuaikan.</p>'
        . '</div>'
    );
}

/**
 * Mengubah placeholder INIT_ON_FIRST_RUN pada akun demo SMP Negeri 3 Tondano
 * menjadi hash password valid menggunakan password_hash(..., PASSWORD_DEFAULT).
 */
function ensure_demo_users_hashed(PDO $pdo): void
{
    try {
        $stmt = $pdo->prepare('SELECT id, email, password_hash FROM users WHERE email IN (?, ?)');
        $stmt->execute([
            'admin@kantin-smpn3tondano.sch.id',
            'siswa@kantin-smpn3tondano.sch.id',
        ]);
        $defaults = [
            'admin@kantin-smpn3tondano.sch.id' => 'admin123',
            'siswa@kantin-smpn3tondano.sch.id' => 'siswa123',
        ];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['password_hash'] === 'INIT_ON_FIRST_RUN') {
                $plain = $defaults[$row['email']] ?? 'demo123';
                $hash  = password_hash($plain, PASSWORD_DEFAULT);
                $upd   = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $upd->execute([$hash, (int)$row['id']]);
            }
        }
    } catch (PDOException $e) {
        // Abaikan jika skema belum diimpor
    }
}
ensure_demo_users_hashed($pdo);

function e(?string $val): string
{
    return htmlspecialchars((string)($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function format_rupiah(int|float $amount): string
{
    return 'Rp ' . number_format((float)$amount, 0, ',', '.');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $token): bool
{
    return !empty($token)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function current_user(): ?array
{
    return $_SESSION['user'] ?? null;
}

function is_logged_in(): bool
{
    return !empty($_SESSION['user']);
}

function is_admin(): bool
{
    return ($_SESSION['user']['role'] ?? '') === 'admin';
}

function require_login(string $prefix = ''): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan masuk terlebih dahulu untuk melanjutkan.');
        header('Location: ' . $prefix . 'login.php');
        exit;
    }
}

function require_admin(string $prefix = '../'): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan masuk dengan akun admin untuk mengakses Dashboard Admin.');
        header('Location: ' . $prefix . 'login.php');
        exit;
    }
    if (!is_admin()) {
        http_response_code(403);
        set_flash('error', 'Akses ditolak (HTTP 403): halaman ini khusus pengelola kantin (Admin).');
        header('Location: ' . $prefix . 'index.php');
        exit;
    }
}

function cart_count(): int
{
    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }
    $total = 0;
    foreach ($_SESSION['cart'] as $qty) {
        $total += max(0, (int)$qty);
    }
    return $total;
}

function status_badge_class(string $status): string
{
    return match ($status) {
        'berhasil', 'selesai', 'siap_diambil' => 'badge-success',
        'diproses', 'menunggu_konfirmasi'     => 'badge-info',
        'menunggu', 'menunggu_pembayaran'     => 'badge-warning',
        'gagal', 'dibatalkan'                 => 'badge-danger',
        default                               => 'badge-secondary',
    };
}

function status_label(string $status): string
{
    return match ($status) {
        'menunggu_pembayaran' => 'Menunggu Pembayaran',
        'menunggu_konfirmasi' => 'Menunggu Bayar di Kantin',
        'diproses'            => 'Sedang Disiapkan',
        'siap_diambil'        => 'Siap Diambil',
        'selesai'             => 'Selesai',
        'dibatalkan'          => 'Dibatalkan',
        'menunggu'            => 'Menunggu',
        'berhasil'            => 'Berhasil',
        'gagal'               => 'Gagal',
        default               => ucfirst(str_replace('_', ' ', $status)),
    };
}

function payment_method_label(?string $method): string
{
    return match ($method) {
        'virtual_account'  => 'Transfer Virtual Account',
        'ewallet_simulasi' => 'QRIS / E-Wallet',
        'bayar_di_kantin'  => 'Bayar di Kantin (Tunai)',
        default            => '-',
    };
}

function allowed_pickup_slots(): array
{
    return [
        'Istirahat 1 (09:30)',
        'Istirahat 2 (12:00)',
        'Pulang Sekolah (15:00)',
    ];
}

function allowed_lapaks(): array
{
    return [
        'LAPAK 1'    => 'LAPAK 1 · NASI & LAUK',
        'LAPAK 2'    => 'LAPAK 2 · MIE & SOTO',
        'LAPAK 3'    => 'LAPAK 3 · SNACK & ROTI',
        'LAPAK 4'    => 'LAPAK 4 · MINUMAN',
        'GERAI OSIS' => 'OSIS · GERAI OSIS',
    ];
}

function lapak_full_label(?string $lapak): string
{
    $all = allowed_lapaks();
    return $all[$lapak ?? ''] ?? ($lapak ?: 'LAPAK 1');
}

function allowed_payment_methods(): array
{
    return [
        'ewallet_simulasi' => [
            'title' => 'QRIS / E-Wallet',
            'desc'  => 'Pindai kode QRIS untuk pembayaran cepat tanpa uang tunai.',
        ],
        'virtual_account' => [
            'title' => 'Transfer Virtual Account',
            'desc'  => 'Nomor Virtual Account unik untuk pembayaran transfer pelajar.',
        ],
        'bayar_di_kantin' => [
            'title' => 'Bayar di Kantin (Tunai)',
            'desc'  => 'Bayar langsung di loket kantin saat mengambil pesanan sesuai jadwal.',
        ],
    ];
}

function allowed_menu_images(): array
{
    return [
        'menu-nasgor'   => 'Ilustrasi Nasi Goreng',
        'menu-tinutuan' => 'Ilustrasi Tinutuan (Bubur Manado)',
        'menu-ayam'     => 'Ilustrasi Nasi Ayam Rica',
        'menu-mie'      => 'Ilustrasi Mie Cakalang / Mie Ayam',
        'menu-soto'     => 'Ilustrasi Soto Ayam Hangat',
        'menu-pisang'   => 'Ilustrasi Pisang Goreng Roa',
        'menu-panada'   => 'Ilustrasi Panada Cakalang',
        'menu-roti'     => 'Ilustrasi Roti Bakar Cokelat Keju',
        'menu-risoles'  => 'Ilustrasi Risoles Sayur & Ayam',
        'menu-esteh'    => 'Ilustrasi Es Teh Manis',
        'menu-jeruk'    => 'Ilustrasi Jus Jeruk Murni',
        'menu-kelapa'   => 'Ilustrasi Es Kelapa Muda',
        'menu-paket'    => 'Ilustrasi Paket Hemat Promo',
    ];
}

/**
 * Ilustrasi SVG 4:3 lokal (bebas hak cipta, tampil 100% offline tanpa link rusak).
 */
function menu_img_src(string $key): string
{
    $alias = [
        'menu-nasi'    => 'menu-nasgor',
        'menu-snack'   => 'menu-risoles',
        'menu-minuman' => 'menu-esteh',
    ];
    $k = $alias[$key] ?? $key;

    $themes = [
        'menu-nasgor' => [
            'bg1'  => '#FFF7ED',
            'bg2'  => '#FED7AA',
            'icon' => '<ellipse cx="160" cy="148" rx="92" ry="30" fill="#FFFFFF" stroke="#EA580C" stroke-width="5"/>'
                    . '<path d="M90 140 C98 76, 222 76, 230 140 Z" fill="#F59E0B"/>'
                    . '<circle cx="132" cy="112" r="14" fill="#FFFFFF"/><circle cx="132" cy="112" r="7" fill="#FBBF24"/>'
                    . '<circle cx="176" cy="108" r="9" fill="#DC2626"/>'
                    . '<circle cx="194" cy="126" r="8" fill="#16A34A"/>'
                    . '<circle cx="154" cy="128" r="7" fill="#EA580C"/>'
                    . '<ellipse cx="206" cy="146" rx="18" ry="8" fill="#FDE68A" stroke="#D97706" stroke-width="2.5"/>',
        ],
        'menu-tinutuan' => [
            'bg1'  => '#FEFCE8',
            'bg2'  => '#FDE047',
            'icon' => '<path d="M84 114 H236 C232 164 202 184 160 184 C118 184 88 164 84 114 Z" fill="#C62828"/>'
                    . '<ellipse cx="160" cy="114" rx="76" ry="20" fill="#FACC15" stroke="#FFFFFF" stroke-width="4"/>'
                    . '<circle cx="132" cy="110" r="10" fill="#16A34A"/>'
                    . '<circle cx="160" cy="118" r="11" fill="#22C55E"/>'
                    . '<circle cx="188" cy="110" r="9" fill="#EA580C"/>'
                    . '<circle cx="148" cy="104" r="5" fill="#FEF08A"/>'
                    . '<circle cx="174" cy="104" r="5" fill="#FEF08A"/>',
        ],
        'menu-ayam' => [
            'bg1'  => '#FEF2F2',
            'bg2'  => '#FECACA',
            'icon' => '<ellipse cx="160" cy="148" rx="92" ry="30" fill="#FFFFFF" stroke="#C62828" stroke-width="5"/>'
                    . '<path d="M98 144 C104 94, 174 94, 180 144 Z" fill="#F8FAFC" stroke="#CBD5E1" stroke-width="3"/>'
                    . '<ellipse cx="192" cy="126" rx="34" ry="22" fill="#B91C1C"/>'
                    . '<circle cx="184" cy="122" r="7" fill="#F97316"/>'
                    . '<circle cx="204" cy="130" r="6" fill="#22C55E"/>'
                    . '<circle cx="176" cy="136" r="6" fill="#16A34A"/>',
        ],
        'menu-mie' => [
            'bg1'  => '#FFF7ED',
            'bg2'  => '#FDBA74',
            'icon' => '<path d="M84 116 H236 C232 166 202 186 160 186 C118 186 88 166 84 116 Z" fill="#D32F2F"/>'
                    . '<ellipse cx="160" cy="116" rx="76" ry="18" fill="#FEF3C7" stroke="#FFFFFF" stroke-width="4"/>'
                    . '<path d="M112 114 Q136 96 160 114 T208 114" fill="none" stroke="#F59E0B" stroke-width="6" stroke-linecap="round"/>'
                    . '<circle cx="136" cy="118" r="11" fill="#78350F"/>'
                    . '<circle cx="184" cy="118" r="11" fill="#78350F"/>'
                    . '<circle cx="160" cy="108" r="8" fill="#16A34A"/>'
                    . '<line x1="176" y1="62" x2="236" y2="96" stroke="#7C2D12" stroke-width="5" stroke-linecap="round"/>'
                    . '<line x1="186" y1="54" x2="242" y2="86" stroke="#7C2D12" stroke-width="5" stroke-linecap="round"/>',
        ],
        'menu-soto' => [
            'bg1'  => '#FEFCE8',
            'bg2'  => '#FEF08A',
            'icon' => '<path d="M86 118 H234 C230 166 200 184 160 184 C120 184 90 166 86 118 Z" fill="#FFFFFF" stroke="#D97706" stroke-width="5"/>'
                    . '<ellipse cx="160" cy="118" rx="72" ry="18" fill="#FDE047"/>'
                    . '<ellipse cx="144" cy="116" rx="18" ry="11" fill="#FFFFFF"/>'
                    . '<circle cx="144" cy="116" r="6" fill="#F59E0B"/>'
                    . '<path d="M174 112 Q188 102 200 118 Q186 126 174 112 Z" fill="#16A34A"/>'
                    . '<path d="M126 84 Q130 70 126 60 M160 80 Q164 66 160 56 M192 84 Q196 70 192 60" fill="none" stroke="#D97706" stroke-width="3.5" stroke-linecap="round" opacity="0.65"/>',
        ],
        'menu-pisang' => [
            'bg1'  => '#FFFBEB',
            'bg2'  => '#FDE68A',
            'icon' => '<ellipse cx="160" cy="162" rx="90" ry="22" fill="#FFFFFF" stroke="#D97706" stroke-width="4"/>'
                    . '<path d="M104 148 Q128 88 168 104 Q148 152 104 148 Z" fill="#F59E0B" stroke="#B45309" stroke-width="3"/>'
                    . '<path d="M138 152 Q164 92 204 110 Q182 156 138 152 Z" fill="#FBBF24" stroke="#B45309" stroke-width="3"/>'
                    . '<circle cx="204" cy="148" r="18" fill="#FFFFFF" stroke="#C62828" stroke-width="3"/>'
                    . '<circle cx="204" cy="148" r="12" fill="#DC2626"/>',
        ],
        'menu-panada' => [
            'bg1'  => '#FFF1F2',
            'bg2'  => '#FECDD3',
            'icon' => '<ellipse cx="160" cy="162" rx="88" ry="22" fill="#FFFFFF" stroke="#E11D48" stroke-width="4"/>'
                    . '<path d="M96 146 C100 94, 174 94, 178 146 Z" fill="#EA580C" stroke="#9A3412" stroke-width="3.5"/>'
                    . '<path d="M144 152 C148 100, 224 100, 228 152 Z" fill="#F59E0B" stroke="#9A3412" stroke-width="3.5"/>'
                    . '<path d="M104 140 Q138 110 170 140" fill="none" stroke="#FED7AA" stroke-width="3" stroke-dasharray="5 5"/>'
                    . '<path d="M152 146 Q186 116 220 146" fill="none" stroke="#FEF3C7" stroke-width="3" stroke-dasharray="5 5"/>',
        ],
        'menu-roti' => [
            'bg1'  => '#FEF3C7',
            'bg2'  => '#FCD34D',
            'icon' => '<rect x="96" y="76" width="128" height="104" rx="18" fill="#D97706" stroke="#92400E" stroke-width="4"/>'
                    . '<rect x="108" y="88" width="104" height="80" rx="10" fill="#FEF3C7"/>'
                    . '<path d="M108 128 Q134 114 160 128 T212 128 V168 H108 Z" fill="#78350F"/>'
                    . '<rect x="126" y="102" width="22" height="12" rx="3" fill="#FACC15" transform="rotate(-12 137 108)"/>'
                    . '<rect x="164" y="104" width="24" height="12" rx="3" fill="#FDE047" transform="rotate(10 176 110)"/>',
        ],
        'menu-risoles' => [
            'bg1'  => '#FFF7ED',
            'bg2'  => '#FDBA74',
            'icon' => '<ellipse cx="160" cy="162" rx="90" ry="22" fill="#FFFFFF" stroke="#EA580C" stroke-width="4"/>'
                    . '<rect x="98" y="100" width="84" height="44" rx="18" transform="rotate(-10 140 122)" fill="#F59E0B" stroke="#92400E" stroke-width="3.5"/>'
                    . '<rect x="138" y="112" width="86" height="44" rx="18" transform="rotate(8 181 134)" fill="#FBBF24" stroke="#92400E" stroke-width="3.5"/>'
                    . '<circle cx="118" cy="148" r="10" fill="#16A34A"/>',
        ],
        'menu-esteh' => [
            'bg1'  => '#FFFBEB',
            'bg2'  => '#FDE68A',
            'icon' => '<line x1="176" y1="44" x2="196" y2="76" stroke="#C62828" stroke-width="6" stroke-linecap="round"/>'
                    . '<path d="M116 76 H204 L190 184 H130 Z" fill="#FFFFFF" stroke="#B45309" stroke-width="4.5" stroke-linejoin="round"/>'
                    . '<path d="M121 102 H199 L188 180 H132 Z" fill="#D97706" opacity="0.88"/>'
                    . '<rect x="108" y="68" width="104" height="12" rx="6" fill="#C62828"/>'
                    . '<rect x="136" y="114" width="18" height="18" rx="4" fill="#FEF3C7" opacity="0.85"/>'
                    . '<rect x="164" y="132" width="18" height="18" rx="4" fill="#FEF3C7" opacity="0.85"/>',
        ],
        'menu-jeruk' => [
            'bg1'  => '#FFF7ED',
            'bg2'  => '#FDBA74',
            'icon' => '<circle cx="204" cy="84" r="24" fill="#F97316" stroke="#FFFFFF" stroke-width="4"/>'
                    . '<path d="M118 82 H202 L188 184 H132 Z" fill="#FFFFFF" stroke="#EA580C" stroke-width="4.5" stroke-linejoin="round"/>'
                    . '<path d="M123 106 H197 L186 180 H134 Z" fill="#FB923C"/>'
                    . '<rect x="112" y="74" width="96" height="11" rx="5.5" fill="#EA580C"/>'
                    . '<rect x="142" y="122" width="18" height="18" rx="4" fill="#FFEDD5" opacity="0.9"/>',
        ],
        'menu-kelapa' => [
            'bg1'  => '#F0F9FF',
            'bg2'  => '#BAE6FD',
            'icon' => '<line x1="176" y1="42" x2="196" y2="76" stroke="#D32F2F" stroke-width="6" stroke-linecap="round"/>'
                    . '<circle cx="160" cy="134" r="56" fill="#15803D" stroke="#166534" stroke-width="4"/>'
                    . '<ellipse cx="160" cy="96" rx="40" ry="14" fill="#FFFFFF" stroke="#166534" stroke-width="3.5"/>'
                    . '<ellipse cx="160" cy="96" rx="28" ry="8" fill="#E0F2FE"/>',
        ],
        'menu-paket' => [
            'bg1'  => '#FEF2F2',
            'bg2'  => '#FECACA',
            'icon' => '<rect x="74" y="88" width="114" height="84" rx="14" fill="#FFFFFF" stroke="#C62828" stroke-width="4.5"/>'
                    . '<line x1="132" y1="88" x2="132" y2="172" stroke="#C62828" stroke-width="3.5"/>'
                    . '<circle cx="103" cy="130" r="18" fill="#F59E0B"/>'
                    . '<circle cx="160" cy="116" r="12" fill="#16A34A"/>'
                    . '<circle cx="160" cy="144" r="12" fill="#EA580C"/>'
                    . '<path d="M202 92 H246 L238 172 H210 Z" fill="#FFFFFF" stroke="#C62828" stroke-width="4.5"/>'
                    . '<path d="M206 118 H242 L236 168 H212 Z" fill="#D97706"/>'
                    . '<rect x="198" y="84" width="52" height="10" rx="5" fill="#C62828"/>',
        ],
    ];

    $t = $themes[$k] ?? $themes['menu-nasgor'];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 320 240">'
         . '<defs><linearGradient id="bg" x1="0" y1="0" x2="1" y2="1">'
         . '<stop offset="0%" stop-color="' . $t['bg1'] . '"/>'
         . '<stop offset="100%" stop-color="' . $t['bg2'] . '"/>'
         . '</linearGradient></defs>'
         . '<rect width="320" height="240" fill="url(#bg)"/>'
         . '<circle cx="48" cy="48" r="38" fill="#FFFFFF" opacity="0.4"/>'
         . '<circle cx="282" cy="198" r="46" fill="#FFFFFF" opacity="0.35"/>'
         . $t['icon']
         . '</svg>';

    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}

/**
 * Ilustrasi QRIS simulasi lokal bertema Merah Putih KantinKu.
 */
function qris_sim_svg(string $kodePembayaran): string
{
    $hash = hash('sha256', $kodePembayaran);
    $cells = '';
    for ($r = 0; $r < 7; $r++) {
        for ($c = 0; $c < 7; $c++) {
            $idx = ($r * 7 + $c) % 64;
            if (hexdec($hash[$idx]) % 2 === 0) {
                $x = 46 + ($c * 10);
                $y = 32 + ($r * 10);
                $cells .= '<rect x="' . $x . '" y="' . $y . '" width="8" height="8" rx="1" fill="#111827"/>';
            }
        }
    }
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 160 150">'
         . '<rect width="160" height="150" rx="10" fill="#ffffff" stroke="#C62828" stroke-width="2"/>'
         . '<text x="80" y="20" text-anchor="middle" font-family="system-ui,sans-serif" font-size="11" font-weight="800" fill="#C62828">QRIS KANTINKU</text>'
         . '<rect x="16" y="30" width="22" height="22" fill="none" stroke="#111827" stroke-width="4"/>'
         . '<rect x="22" y="36" width="10" height="10" fill="#C62828"/>'
         . '<rect x="122" y="30" width="22" height="22" fill="none" stroke="#111827" stroke-width="4"/>'
         . '<rect x="128" y="36" width="10" height="10" fill="#C62828"/>'
         . '<rect x="16" y="88" width="22" height="22" fill="none" stroke="#111827" stroke-width="4"/>'
         . '<rect x="22" y="94" width="10" height="10" fill="#C62828"/>'
         . $cells
         . '<text x="80" y="136" text-anchor="middle" font-family="monospace" font-size="8.5" fill="#6B7280">SMPN 3 TONDANO</text>'
         . '</svg>';
    return 'data:image/svg+xml;utf8,' . rawurlencode($svg);
}
