-- =====================================================================
-- Database Aplikasi HPP Sticky Milk
-- Kompatibel dengan MySQL 5.7+, MySQL 8.0+, dan MariaDB 10.3+
-- =====================================================================

CREATE DATABASE IF NOT EXISTS `stickymilk_hpp`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `stickymilk_hpp`;

-- 1. Tabel Identitas Usaha & Pengaturan Dasar
CREATE TABLE IF NOT EXISTS `identitas_usaha` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_usaha` VARCHAR(100) NOT NULL,
  `nama_pemilik` VARCHAR(100) NOT NULL,
  `tanggal_berdiri` DATE NOT NULL,
  `lokasi_usaha` VARCHAR(200) NOT NULL,
  `jumlah_pekerja_booth` INT NOT NULL DEFAULT 2,
  `hari_operasional_bulan` INT NOT NULL DEFAULT 26,
  `harga_jual_default` DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'wawancara',
  `catatan` TEXT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Bahan Baku (per gelas)
CREATE TABLE IF NOT EXISTS `bahan_baku` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `produk_varian` VARCHAR(100) NOT NULL DEFAULT 'Sticky Milk Cokelat',
  `nama_bahan` VARCHAR(100) NOT NULL,
  `jumlah_pemakaian` DECIMAL(12,4) NOT NULL,
  `satuan_pakai` VARCHAR(30) NOT NULL,
  `harga_beli` DECIMAL(12,2) NOT NULL,
  `satuan_beli` VARCHAR(30) NOT NULL,
  `isi_per_satuan_beli` DECIMAL(12,4) NOT NULL DEFAULT 1.0000,
  `biaya_per_gelas` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
  `catatan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_bahan_varian` (`produk_varian`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Biaya Tenaga Kerja Langsung
CREATE TABLE IF NOT EXISTS `tenaga_kerja` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_posisi` VARCHAR(100) NOT NULL,
  `jumlah_pekerja` INT NOT NULL,
  `upah_per_jam` DECIMAL(12,2) NOT NULL,
  `jam_kerja_per_hari` DECIMAL(6,2) NOT NULL,
  `sistem_pembayaran` ENUM('Harian','Mingguan','Bulanan') NOT NULL DEFAULT 'Harian',
  `total_biaya_harian` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
  `catatan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Biaya Overhead Pabrik (Bulanan)
CREATE TABLE IF NOT EXISTS `overhead_pabrik` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_biaya` VARCHAR(100) NOT NULL,
  `biaya_per_bulan` DECIMAL(12,2) NOT NULL,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
  `catatan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Jumlah Produksi & Penjualan Harian
CREATE TABLE IF NOT EXISTS `produksi` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `tanggal` DATE NOT NULL,
  `produk_varian` VARCHAR(100) NOT NULL DEFAULT 'Sticky Milk Cokelat',
  `jumlah_produksi` INT NOT NULL,
  `jumlah_penjualan` INT NOT NULL,
  `sisa_produksi` INT NOT NULL DEFAULT 0,
  `kondisi_cuaca` VARCHAR(50) NOT NULL DEFAULT 'Cerah',
  `harga_jual_per_gelas` DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
  `catatan` VARCHAR(255) NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  INDEX `idx_produksi_tanggal` (`tanggal`),
  INDEX `idx_produksi_varian` (`produk_varian`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Riwayat Laporan Perhitungan HPP
CREATE TABLE IF NOT EXISTS `laporan_hpp` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `produksi_id` INT NULL,
  `kode_laporan` VARCHAR(40) NOT NULL,
  `periode_label` VARCHAR(100) NOT NULL,
  `tanggal_laporan` DATE NOT NULL,
  `produk_varian` VARCHAR(100) NOT NULL,
  `jumlah_produksi` INT NOT NULL,
  `jumlah_penjualan` INT NOT NULL,
  `sisa_produksi` INT NOT NULL,
  `biaya_bahan_baku_per_unit` DECIMAL(12,2) NOT NULL,
  `total_biaya_bahan_baku` DECIMAL(12,2) NOT NULL,
  `total_biaya_tenaga_kerja` DECIMAL(12,2) NOT NULL,
  `total_overhead_bulanan` DECIMAL(12,2) NOT NULL,
  `hari_operasional_bulan` INT NOT NULL,
  `total_biaya_overhead` DECIMAL(12,2) NOT NULL,
  `total_biaya_produksi` DECIMAL(12,2) NOT NULL,
  `hpp_per_unit` DECIMAL(12,2) NOT NULL,
  `harga_jual_per_unit` DECIMAL(12,2) NOT NULL,
  `selisih_per_unit` DECIMAL(12,2) NOT NULL,
  `margin_persen` DECIMAL(6,2) NOT NULL,
  `snapshot_json` LONGTEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_kode_laporan` (`kode_laporan`),
  CONSTRAINT `fk_laporan_produksi`
    FOREIGN KEY (`produksi_id`) REFERENCES `produksi` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Akun Pengguna & Autentikasi
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_lengkap` VARCHAR(100) NOT NULL,
  `username` VARCHAR(50) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin','pengguna') NOT NULL DEFAULT 'pengguna',
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login` DATETIME NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_users_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Master Produk / Varian Minuman
CREATE TABLE IF NOT EXISTS `produk_varian` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nama_produk` VARCHAR(100) NOT NULL,
  `deskripsi` VARCHAR(255) NULL,
  `target_produksi_harian` INT NOT NULL DEFAULT 60,
  `harga_jual` DECIMAL(12,2) NOT NULL DEFAULT 10000.00,
  `resep_acuan` VARCHAR(100) NULL,
  `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
  `status_aktif` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_produk_nama` (`nama_produk`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- DATA AWAL (SEED) STICKY MILK
-- Catatan: Membedakan data hasil wawancara & data estimasi
-- =====================================================================

INSERT INTO `identitas_usaha`
  (`nama_usaha`, `nama_pemilik`, `tanggal_berdiri`, `lokasi_usaha`, `jumlah_pekerja_booth`, `hari_operasional_bulan`, `harga_jual_default`, `sumber_data`, `catatan`)
VALUES
  ('Sticky Milk', 'Norhamidah', '2026-07-08', 'Pantai Hambawang Barat', 2, 26, 10000.00, 'wawancara', 'Identitas usaha berasal dari hasil wawancara pemilik. Hari operasional (26 hari/bulan) dan harga jual contoh (Rp10.000/gelas) merupakan asumsi estimasi yang dapat diubah.');

INSERT INTO `bahan_baku`
  (`produk_varian`, `nama_bahan`, `jumlah_pemakaian`, `satuan_pakai`, `harga_beli`, `satuan_beli`, `isi_per_satuan_beli`, `biaya_per_gelas`, `sumber_data`, `catatan`)
VALUES
  ('Sticky Milk Cokelat', 'Susu krimer', 30.0000, 'gram', 30000.00, 'kg', 1000.0000, 900.00, 'estimasi', 'Estimasi takaran 30 gram per gelas dari harga Rp30.000/kg'),
  ('Sticky Milk Cokelat', 'Susu full cream', 100.0000, 'ml', 22000.00, 'liter', 1000.0000, 2200.00, 'estimasi', 'Estimasi takaran 100 ml per gelas dari harga Rp22.000/liter'),
  ('Sticky Milk Cokelat', 'Perasa cokelat', 20.0000, 'gram', 60000.00, 'kg', 1000.0000, 1200.00, 'estimasi', 'Estimasi takaran 20 gram per gelas dari harga Rp60.000/kg'),
  ('Sticky Milk Cokelat', 'Es batu', 1.0000, 'porsi', 400.00, 'porsi', 1.0000, 400.00, 'estimasi', 'Estimasi Rp400 per gelas (tidak dihitung ulang di overhead)'),
  ('Sticky Milk Cokelat', 'Gelas dan sedotan', 1.0000, 'set', 700.00, 'set', 1.0000, 700.00, 'estimasi', 'Estimasi Rp700 per set kemasan (tidak dihitung ulang di overhead)');

INSERT INTO `tenaga_kerja`
  (`nama_posisi`, `jumlah_pekerja`, `upah_per_jam`, `jam_kerja_per_hari`, `sistem_pembayaran`, `total_biaya_harian`, `status_aktif`, `sumber_data`, `catatan`)
VALUES
  ('Pekerja Booth / Peracik Minuman', 2, 5000.00, 8.00, 'Harian', 80000.00, 1, 'estimasi', 'Jumlah pekerja (2 orang) sesuai wawancara; upah Rp5.000/jam dan 8 jam/hari merupakan data estimasi');

INSERT INTO `overhead_pabrik`
  (`nama_biaya`, `biaya_per_bulan`, `sumber_data`, `catatan`)
VALUES
  ('Sewa tempat', 1500000.00, 'estimasi', 'Estimasi biaya sewa lokasi booth per bulan'),
  ('Listrik', 300000.00, 'estimasi', 'Estimasi biaya listrik operasional per bulan'),
  ('Air', 100000.00, 'estimasi', 'Estimasi biaya air bersih operasional per bulan'),
  ('Penyusutan peralatan', 260000.00, 'estimasi', 'Estimasi penyusutan blender, cooler, meja booth, dan peralatan per bulan');

INSERT INTO `produksi`
  (`tanggal`, `produk_varian`, `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`, `kondisi_cuaca`, `harga_jual_per_gelas`, `sumber_data`, `catatan`)
VALUES
  ('2026-12-27', 'Sticky Milk Cokelat', 150, 100, 50, 'Cerah', 10000.00, 'estimasi', 'Varian paling banyak terjual (wawancara). Angka produksi & penjualan merupakan data awal/estimasi; dapat berubah tergantung kondisi cuaca.');

-- Akun Demo Admin (password: StickyMilk123!)
INSERT INTO `users`
  (`nama_lengkap`, `username`, `password_hash`, `role`, `status_aktif`)
VALUES
  ('Administrator Sticky Milk', 'admin', '$2y$10$/jfCEmWua.J.GoArSxGkEuPgA/b60ACeeYxjb73KQS7QnKrPMuLaq', 'admin', 1);

-- Data Awal Produk / Varian Sticky Milk
INSERT INTO `produk_varian`
  (`nama_produk`, `deskripsi`, `target_produksi_harian`, `harga_jual`, `resep_acuan`, `sumber_data`, `status_aktif`)
VALUES
  ('Sticky Milk Cokelat', 'Varian paling banyak terjual (hasil wawancara). Resep bahan baku awal sudah tersedia.', 150, 10000.00, NULL, 'wawancara', 1),
  ('Sticky Milk Taro', 'Contoh varian tambahan. Resep khusus belum tersedia — sementara mengacu pada komposisi Sticky Milk Cokelat.', 60, 10000.00, 'Sticky Milk Cokelat', 'estimasi', 1),
  ('Sticky Milk Matcha', 'Contoh varian tambahan. Resep khusus belum tersedia — sementara mengacu pada komposisi Sticky Milk Cokelat.', 60, 10000.00, 'Sticky Milk Cokelat', 'estimasi', 1);
