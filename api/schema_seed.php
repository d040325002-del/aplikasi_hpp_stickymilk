<?php
/**
 * Pembuatan skema tabel MySQL dan seeding data awal Sticky Milk
 */

function ensure_schema_and_seed(PDO $pdo) {
    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `overhead_pabrik` (
          `id` INT NOT NULL AUTO_INCREMENT,
          `nama_biaya` VARCHAR(100) NOT NULL,
          `biaya_per_bulan` DECIMAL(12,2) NOT NULL,
          `sumber_data` ENUM('wawancara','estimasi') NOT NULL DEFAULT 'estimasi',
          `catatan` VARCHAR(255) NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Seed akun demo admin hanya jika tabel users masih kosong
    $countUsers = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
    if ($countUsers === 0) {
        $stmtUser = $pdo->prepare("
            INSERT INTO `users` (`nama_lengkap`, `username`, `password_hash`, `role`, `status_aktif`)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmtUser->execute(array(
            'Administrator Sticky Milk',
            'admin',
            password_hash('StickyMilk123!', PASSWORD_DEFAULT),
            'admin',
            1
        ));
    }

    $pdo->exec("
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    // Seed produk/varian awal jika tabel produk_varian masih kosong
    $countProduk = (int)$pdo->query("SELECT COUNT(*) FROM `produk_varian`")->fetchColumn();
    if ($countProduk === 0) {
        $stmtProduk = $pdo->prepare("
            INSERT INTO `produk_varian`
              (`nama_produk`, `deskripsi`, `target_produksi_harian`, `harga_jual`, `resep_acuan`, `sumber_data`, `status_aktif`)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $seedProduk = array(
            array(
                'Sticky Milk Cokelat',
                'Varian paling banyak terjual (hasil wawancara). Resep bahan baku awal sudah tersedia.',
                150,
                10000.00,
                null,
                'wawancara',
                1
            ),
            array(
                'Sticky Milk Taro',
                'Contoh varian tambahan. Resep khusus belum tersedia — sementara mengacu pada komposisi Sticky Milk Cokelat.',
                60,
                10000.00,
                'Sticky Milk Cokelat',
                'estimasi',
                1
            ),
            array(
                'Sticky Milk Matcha',
                'Contoh varian tambahan. Resep khusus belum tersedia — sementara mengacu pada komposisi Sticky Milk Cokelat.',
                60,
                10000.00,
                'Sticky Milk Cokelat',
                'estimasi',
                1
            )
        );
        foreach ($seedProduk as $pr) {
            $stmtProduk->execute($pr);
        }
    }

    // Seed hanya jika tabel identitas masih kosong (agar data user tidak pernah tertimpa)
    $countIdentitas = (int)$pdo->query("SELECT COUNT(*) FROM `identitas_usaha`")->fetchColumn();
    if ($countIdentitas === 0) {
        $stmt = $pdo->prepare("
            INSERT INTO `identitas_usaha`
              (`nama_usaha`, `nama_pemilik`, `tanggal_berdiri`, `lokasi_usaha`, `jumlah_pekerja_booth`, `hari_operasional_bulan`, `harga_jual_default`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array(
            'Sticky Milk',
            'Norhamidah',
            '2026-07-08',
            'Pantai Hambawang Barat',
            2,
            26,
            10000.00,
            'wawancara',
            'Identitas usaha berasal dari hasil wawancara pemilik. Hari operasional (26 hari/bulan) dan contoh harga jual (Rp10.000/gelas) merupakan data estimasi yang dapat diubah.'
        ));
    }

    $countBahan = (int)$pdo->query("SELECT COUNT(*) FROM `bahan_baku`")->fetchColumn();
    $countTk = (int)$pdo->query("SELECT COUNT(*) FROM `tenaga_kerja`")->fetchColumn();
    $countOh = (int)$pdo->query("SELECT COUNT(*) FROM `overhead_pabrik`")->fetchColumn();
    $countProd = (int)$pdo->query("SELECT COUNT(*) FROM `produksi`")->fetchColumn();

    if ($countBahan === 0 && $countTk === 0 && $countOh === 0 && $countProd === 0) {
        // Seed Bahan Baku awal: Sticky Milk Cokelat (total Rp5.400/gelas)
        $stmtBahan = $pdo->prepare("
            INSERT INTO `bahan_baku`
              (`produk_varian`, `nama_bahan`, `jumlah_pemakaian`, `satuan_pakai`, `harga_beli`, `satuan_beli`, `isi_per_satuan_beli`, `biaya_per_gelas`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $seedBahan = array(
            array('Sticky Milk Cokelat', 'Susu krimer', 30, 'gram', 30000, 'kg', 1000, 900, 'estimasi', 'Estimasi takaran 30 gram/gelas dari harga Rp30.000/kg'),
            array('Sticky Milk Cokelat', 'Susu full cream', 100, 'ml', 22000, 'liter', 1000, 2200, 'estimasi', 'Estimasi takaran 100 ml/gelas dari harga Rp22.000/liter'),
            array('Sticky Milk Cokelat', 'Perasa cokelat', 20, 'gram', 60000, 'kg', 1000, 1200, 'estimasi', 'Estimasi takaran 20 gram/gelas dari harga Rp60.000/kg'),
            array('Sticky Milk Cokelat', 'Es batu', 1, 'porsi', 400, 'porsi', 1, 400, 'estimasi', 'Estimasi Rp400/gelas (sudah termasuk bahan baku, tidak dihitung di overhead)'),
            array('Sticky Milk Cokelat', 'Gelas dan sedotan', 1, 'set', 700, 'set', 1, 700, 'estimasi', 'Estimasi Rp700/set kemasan (sudah termasuk bahan baku, tidak dihitung di overhead)')
        );
        foreach ($seedBahan as $row) {
            $stmtBahan->execute($row);
        }

        // Seed Tenaga Kerja awal (2 × Rp5.000 × 8 = Rp80.000/hari)
        $stmtTk = $pdo->prepare("
            INSERT INTO `tenaga_kerja`
              (`nama_posisi`, `jumlah_pekerja`, `upah_per_jam`, `jam_kerja_per_hari`, `sistem_pembayaran`, `total_biaya_harian`, `status_aktif`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtTk->execute(array(
            'Pekerja Booth / Peracik Minuman',
            2,
            5000,
            8,
            'Harian',
            80000,
            1,
            'estimasi',
            'Jumlah pekerja aktif (2 orang) sesuai wawancara; upah Rp5.000/jam dan 8 jam/hari merupakan data estimasi.'
        ));

        // Seed Overhead Bulanan awal (total Rp2.160.000 / 26 hari = Rp83.077/hari)
        $stmtOh = $pdo->prepare("
            INSERT INTO `overhead_pabrik`
              (`nama_biaya`, `biaya_per_bulan`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?)
        ");
        $seedOh = array(
            array('Sewa tempat', 1500000, 'estimasi', 'Estimasi biaya sewa lokasi booth per bulan'),
            array('Listrik', 300000, 'estimasi', 'Estimasi biaya listrik operasional per bulan'),
            array('Air', 100000, 'estimasi', 'Estimasi biaya air bersih operasional per bulan'),
            array('Penyusutan peralatan', 260000, 'estimasi', 'Estimasi penyusutan peralatan produksi per bulan')
        );
        foreach ($seedOh as $row) {
            $stmtOh->execute($row);
        }

        // Seed Produksi awal (150 produksi, 100 terjual, 50 sisa)
        $stmtProd = $pdo->prepare("
            INSERT INTO `produksi`
              (`tanggal`, `produk_varian`, `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`, `kondisi_cuaca`, `harga_jual_per_gelas`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmtProd->execute(array(
            date('Y-m-d'),
            'Sticky Milk Cokelat',
            150,
            100,
            50,
            'Cerah',
            10000,
            'estimasi',
            'Varian paling banyak terjual (hasil wawancara). Angka produksi & penjualan merupakan data awal/estimasi; berubah tergantung kondisi cuaca.'
        ));
    }
}
