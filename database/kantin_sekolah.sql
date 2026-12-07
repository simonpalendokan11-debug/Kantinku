-- ============================================================================
-- Sistem E-Business "KantinKu — SMP Negeri 3 Tondano"
-- Skema Database MySQL (utf8mb4) + 6 Tabel Relasional + Data Awal Kantin SMP
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `kantin_sekolah_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `kantin_sekolah_db`;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. Tabel users (Minimisasi data: tanpa NISN, alamat rumah, atau nomor HP)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `kelas_unit` VARCHAR(60) NOT NULL,
  `role` ENUM('siswa','admin') NOT NULL DEFAULT 'siswa',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `nama_kategori` VARCHAR(80) NOT NULL,
  `deskripsi` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_categories_nama` (`nama_kategori`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Tabel products (Dilengkapi kolom lapak & terjual untuk filter & populer)
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `lapak` VARCHAR(60) NOT NULL DEFAULT 'LAPAK 1',
  `nama_produk` VARCHAR(120) NOT NULL,
  `deskripsi` TEXT NOT NULL,
  `harga` INT UNSIGNED NOT NULL,
  `stok` INT UNSIGNED NOT NULL DEFAULT 0,
  `terjual` INT UNSIGNED NOT NULL DEFAULT 0,
  `gambar` VARCHAR(100) NOT NULL DEFAULT 'menu-nasgor',
  `tersedia` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_lapak` (`lapak`),
  CONSTRAINT `fk_products_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Tabel orders
-- ----------------------------------------------------------------------------
CREATE TABLE `orders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `kode_pesanan` VARCHAR(40) NOT NULL,
  `user_id` INT UNSIGNED NOT NULL,
  `waktu_ambil` ENUM('Istirahat 1 (09:30)','Istirahat 2 (12:00)','Pulang Sekolah (15:00)') NOT NULL,
  `catatan` VARCHAR(255) DEFAULT NULL,
  `total_harga` INT UNSIGNED NOT NULL,
  `status_pesanan` ENUM('menunggu_pembayaran','menunggu_konfirmasi','diproses','siap_diambil','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu_pembayaran',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_orders_kode` (`kode_pesanan`),
  KEY `idx_orders_user` (`user_id`),
  CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel order_items
-- ----------------------------------------------------------------------------
CREATE TABLE `order_items` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `nama_produk_snapshot` VARCHAR(120) NOT NULL,
  `harga_satuan` INT UNSIGNED NOT NULL,
  `qty` INT UNSIGNED NOT NULL,
  `subtotal` INT UNSIGNED NOT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT `fk_order_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Tabel payments
-- ----------------------------------------------------------------------------
CREATE TABLE `payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `kode_pembayaran` VARCHAR(40) NOT NULL,
  `metode` ENUM('virtual_account','ewallet_simulasi','bayar_di_kantin') NOT NULL,
  `nominal` INT UNSIGNED NOT NULL,
  `status_pembayaran` ENUM('menunggu','berhasil','gagal') NOT NULL DEFAULT 'menunggu',
  `paid_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payments_order` (`order_id`),
  UNIQUE KEY `uq_payments_kode` (`kode_pembayaran`),
  CONSTRAINT `fk_payments_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- DATA AWAL KANTINKU — SMP NEGERI 3 TONDANO
-- ============================================================================

-- Akun Demo (di-hash otomatis oleh ensure_demo_users_hashed() di config/database.php)
-- Admin : admin@kantin-smpn3tondano.sch.id / admin123
-- Siswa : siswa@kantin-smpn3tondano.sch.id / siswa123
INSERT INTO `users` (`id`, `nama`, `email`, `password_hash`, `kelas_unit`, `role`) VALUES
(1, 'Ibu Meity (Pengelola Kantin)', 'admin@kantin-smpn3tondano.sch.id', 'INIT_ON_FIRST_RUN', 'Pengelola Kantin', 'admin'),
(2, 'Kevin Lumentut', 'siswa@kantin-smpn3tondano.sch.id', 'INIT_ON_FIRST_RUN', 'IX-A', 'siswa');

-- 4 Kategori Utama
INSERT INTO `categories` (`id`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Makanan', 'Hidangan nasi, tinutuan, mie cakalang, dan soto hangat untuk jam istirahat.'),
(2, 'Minuman', 'Minuman dingin dan segar pelepas dahaga warga sekolah.'),
(3, 'Snack', 'Camilan khas Minahasa, roti bakar, dan jajanan kantin favorit siswa.'),
(4, 'Promo', 'Paket hemat kombinasi makanan dan minuman khusus jam istirahat.');

-- 15 Menu Kantin SMP Negeri 3 Tondano tersebar di 5 Lapak
INSERT INTO `products` (`id`, `category_id`, `lapak`, `nama_produk`, `deskripsi`, `harga`, `stok`, `terjual`, `gambar`, `tersedia`) VALUES
(1, 1, 'LAPAK 1', 'Nasi Goreng Kantin', 'Nasi goreng gurih hangat khas kantin sekolah dengan telur dadar iris, sayuran, kerupuk, dan acar.', 12000, 25, 64, 'menu-nasgor', 1),
(2, 1, 'LAPAK 1', 'Tinutuan (Bubur Manado) Kantin', 'Bubur Manado hangat berisi labu kuning, kangkung, bayam, jagung manis, lengkap dengan sambal roa dan ikan asin renyah.', 10000, 22, 78, 'menu-tinutuan', 1),
(3, 1, 'LAPAK 1', 'Nasi Ayam Rica Kemangi', 'Nasi putih pulen dengan potongan ayam suwir bumbu rica kemangi segar yang harum dan gurih.', 14000, 20, 55, 'menu-ayam', 1),
(4, 1, 'LAPAK 2', 'Mie Cakalang Kuah Hangat', 'Mie kuah kaldu gurih khas Tondano dengan suwiran ikan cakalang fufu, sawi hijau, dan bawang goreng.', 13000, 20, 82, 'menu-mie', 1),
(5, 1, 'LAPAK 2', 'Mie Ayam Bakso Sapi', 'Mie kuning kenyal dengan topping ayam kecap manis, sawi hijau rebus, dan 2 butir bakso sapi.', 12000, 24, 69, 'menu-mie', 1),
(6, 1, 'LAPAK 2', 'Soto Ayam Bening + Nasi', 'Kuah soto ayam bening segar dengan suwiran ayam, soun, tauge, jeruk nipis, dan nasi putih hangat.', 13000, 18, 47, 'menu-soto', 1),
(7, 3, 'LAPAK 3', 'Pisang Goreng Sambal Roa', 'Pisang goroho/kepok goreng renyah disajikan hangat dengan cocolan sambal roa khas Minahasa.', 8000, 30, 91, 'menu-pisang', 1),
(8, 3, 'LAPAK 3', 'Panada Ikan Cakalang (Isi 2)', 'Dua buah roti goreng empuk berisi pampis ikan cakalang berbumbu gurih dan daun kemangi.', 7000, 35, 85, 'menu-panada', 1),
(9, 3, 'LAPAK 3', 'Roti Bakar Cokelat Keju', 'Roti tawar panggang mentega dengan isian meses cokelat lumer dan parutan keju cheddar.', 8000, 28, 52, 'menu-roti', 1),
(10, 3, 'LAPAK 3', 'Risoles Sayur & Ayam (Isi 2)', 'Dua potong risoles kulit lembut berisi ragout wortel, kentang, dan potongan ayam berbumbu gurih.', 6000, 36, 60, 'menu-risoles', 1),
(11, 2, 'LAPAK 4', 'Es Teh Manis Segar', 'Seduhan teh melati pilihan dengan gula asli dan es batu higienis dalam cup tertutup.', 4000, 50, 120, 'menu-esteh', 1),
(12, 2, 'LAPAK 4', 'Jus Jeruk Murni Dingin', 'Perasan jeruk manis segar kaya vitamin C disajikan dingin untuk menyegarkan jam istirahat.', 7000, 26, 74, 'menu-jeruk', 1),
(13, 2, 'LAPAK 4', 'Es Kelapa Muda Gula Merah', 'Daging kelapa muda segar dengan air kelapa alami dan sirup gula merah aren yang nikmat.', 6000, 30, 66, 'menu-kelapa', 1),
(14, 4, 'GERAI OSIS', 'Paket Hemat Istirahat OSIS', 'Paket hemat 1 porsi Nasi Goreng Kantin lengkap dengan 1 cup Es Teh Manis Segar lebih irit.', 15000, 18, 88, 'menu-paket', 1),
(15, 4, 'GERAI OSIS', 'Paket Panada + Es Teh Segar', 'Paket camilan favorit: 2 buah Panada Ikan Cakalang hangat dipadukan dengan 1 cup Es Teh Manis.', 10000, 20, 73, 'menu-paket', 1);

-- 2 Riwayat Pesanan Awal
INSERT INTO `orders` (`id`, `kode_pesanan`, `user_id`, `waktu_ambil`, `catatan`, `total_harga`, `status_pesanan`, `created_at`) VALUES
(1, 'KNT-20260501-0001', 2, 'Istirahat 1 (09:30)', 'Sambal roa dipisah ya Bu', 16000, 'selesai', DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'KNT-20260502-0002', 2, 'Istirahat 2 (12:00)', 'Es batu sedikit saja', 20000, 'menunggu_pembayaran', DATE_SUB(NOW(), INTERVAL 2 HOUR));

INSERT INTO `order_items` (`order_id`, `product_id`, `nama_produk_snapshot`, `harga_satuan`, `qty`, `subtotal`) VALUES
(1, 1, 'Nasi Goreng Kantin', 12000, 1, 12000),
(1, 11, 'Es Teh Manis Segar', 4000, 1, 4000),
(2, 4, 'Mie Cakalang Kuah Hangat', 13000, 1, 13000),
(2, 12, 'Jus Jeruk Murni Dingin', 7000, 1, 7000);

INSERT INTO `payments` (`order_id`, `kode_pembayaran`, `metode`, `nominal`, `status_pembayaran`, `paid_at`, `created_at`) VALUES
(1, 'PAY-20260501-0001', 'ewallet_simulasi', 16000, 'berhasil', DATE_SUB(NOW(), INTERVAL 23 HOUR), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 'PAY-20260502-0002', 'virtual_account', 20000, 'menunggu', NULL, DATE_SUB(NOW(), INTERVAL 2 HOUR));
