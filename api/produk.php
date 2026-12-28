<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $periode = isset($_GET['periode']) ? normalize_periode($_GET['periode']) : 'harian';
    $summary = build_hpp_summary($pdo, null, $periode);
    send_json(array(
        'success' => true,
        'periode' => $summary['periode'],
        'data' => $summary['produk_cards']
    ));
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_json_input();
    $namaProduk = parse_required_string(isset($input['nama_produk']) ? $input['nama_produk'] : '', 'Nama produk / varian', 100);
    $deskripsi = trim(isset($input['deskripsi']) ? (string)$input['deskripsi'] : '');
    $targetProduksi = (int)parse_number(isset($input['target_produksi_harian']) ? $input['target_produksi_harian'] : 60, 'Target produksi harian', false, true);
    $hargaJual = parse_number(isset($input['harga_jual']) ? $input['harga_jual'] : 10000, 'Harga jual per cup', false, true);
    $resepAcuanRaw = isset($input['resep_acuan']) ? trim((string)$input['resep_acuan']) : '';
    $resepAcuan = $resepAcuanRaw !== '' ? $resepAcuanRaw : null;
    $sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'estimasi', 'estimasi');
    $statusAktif = isset($input['status_aktif']) ? ((int)$input['status_aktif'] ? 1 : 0) : 1;

    if ($method === 'POST') {
        $chk = $pdo->prepare("SELECT `id` FROM `produk_varian` WHERE LOWER(`nama_produk`) = LOWER(?) LIMIT 1");
        $chk->execute(array($namaProduk));
        if ($chk->fetch()) {
            send_json(array('success' => false, 'message' => 'Produk "' . $namaProduk . '" sudah terdaftar.'), 409);
        }

        $salinResep = !empty($input['salin_resep_dari']) ? trim((string)$input['salin_resep_dari']) : '';
        if ($salinResep !== '') {
            // Jika user eksplisit meminta menyalin resep sebagai dasar yang bisa diedit
            $resepAcuan = null;
        }

        $stmt = $pdo->prepare("
            INSERT INTO `produk_varian`
              (`nama_produk`, `deskripsi`, `target_produksi_harian`, `harga_jual`, `resep_acuan`, `sumber_data`, `status_aktif`)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array($namaProduk, $deskripsi, $targetProduksi, $hargaJual, $resepAcuan, $sumberData, $statusAktif));
        $id = (int)$pdo->lastInsertId();

        // Salin resep jika diminta secara eksplisit oleh pengguna
        if ($salinResep !== '') {
            $srcStmt = $pdo->prepare("SELECT * FROM `bahan_baku` WHERE `produk_varian` = ? ORDER BY `id` ASC");
            $srcStmt->execute(array($salinResep));
            $srcRows = $srcStmt->fetchAll();
            if (count($srcRows) > 0) {
                $insBahan = $pdo->prepare("
                    INSERT INTO `bahan_baku`
                      (`produk_varian`, `nama_bahan`, `jumlah_pemakaian`, `satuan_pakai`, `harga_beli`, `satuan_beli`, `isi_per_satuan_beli`, `biaya_per_gelas`, `sumber_data`, `catatan`)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'estimasi', ?)
                ");
                foreach ($srcRows as $b) {
                    $note = 'Disalin dari ' . $salinResep . ' (estimasi — sesuaikan takaran/harga varian ini)';
                    $insBahan->execute(array(
                        $namaProduk,
                        $b['nama_bahan'],
                        $b['jumlah_pemakaian'],
                        $b['satuan_pakai'],
                        $b['harga_beli'],
                        $b['satuan_beli'],
                        $b['isi_per_satuan_beli'],
                        $b['biaya_per_gelas'],
                        $note
                    ));
                }
            }
        }

        $get = $pdo->prepare("SELECT * FROM `produk_varian` WHERE `id` = ?");
        $get->execute(array($id));
        send_json(array(
            'success' => true,
            'message' => 'Produk "' . $namaProduk . '" berhasil ditambahkan.',
            'data' => $get->fetch()
        ), 201);
    }

    // PUT
    $id = isset($input['id']) ? (int)$input['id'] : 0;
    if ($id <= 0) {
        send_json(array('success' => false, 'message' => 'ID produk tidak valid.'), 422);
    }
    $existingStmt = $pdo->prepare("SELECT * FROM `produk_varian` WHERE `id` = ? LIMIT 1");
    $existingStmt->execute(array($id));
    $existing = $existingStmt->fetch();
    if (!$existing) {
        send_json(array('success' => false, 'message' => 'Produk tidak ditemukan.'), 404);
    }

    $chk = $pdo->prepare("SELECT `id` FROM `produk_varian` WHERE LOWER(`nama_produk`) = LOWER(?) AND `id` <> ? LIMIT 1");
    $chk->execute(array($namaProduk, $id));
    if ($chk->fetch()) {
        send_json(array('success' => false, 'message' => 'Nama produk "' . $namaProduk . '" sudah dipakai varian lain.'), 409);
    }

    $oldName = $existing['nama_produk'];
    $upd = $pdo->prepare("
        UPDATE `produk_varian`
        SET `nama_produk` = ?, `deskripsi` = ?, `target_produksi_harian` = ?, `harga_jual` = ?,
            `resep_acuan` = ?, `sumber_data` = ?, `status_aktif` = ?
        WHERE `id` = ?
    ");
    $upd->execute(array($namaProduk, $deskripsi, $targetProduksi, $hargaJual, $resepAcuan, $sumberData, $statusAktif, $id));

    // Jika nama produk diubah, sinkronkan nama varian pada bahan_baku & produksi
    if (strcasecmp($oldName, $namaProduk) !== 0) {
        $pdo->prepare("UPDATE `bahan_baku` SET `produk_varian` = ? WHERE `produk_varian` = ?")->execute(array($namaProduk, $oldName));
        $pdo->prepare("UPDATE `produksi` SET `produk_varian` = ? WHERE `produk_varian` = ?")->execute(array($namaProduk, $oldName));
        $pdo->prepare("UPDATE `produk_varian` SET `resep_acuan` = ? WHERE `resep_acuan` = ?")->execute(array($namaProduk, $oldName));
    }

    $get = $pdo->prepare("SELECT * FROM `produk_varian` WHERE `id` = ?");
    $get->execute(array($id));
    send_json(array(
        'success' => true,
        'message' => 'Data produk "' . $namaProduk . '" berhasil diperbarui.',
        'data' => $get->fetch()
    ));
}

// DELETE
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
}
if ($id <= 0) {
    send_json(array('success' => false, 'message' => 'ID produk tidak valid.'), 422);
}

$del = $pdo->prepare("DELETE FROM `produk_varian` WHERE `id` = ?");
$del->execute(array($id));
if ($del->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Data produk tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Produk / varian berhasil dihapus.'));
