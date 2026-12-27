<?php
require_once __DIR__ . '/config.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $rows = $pdo->query("SELECT * FROM `produksi` ORDER BY `tanggal` DESC, `id` DESC")->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['jumlah_produksi'] = (int)$r['jumlah_produksi'];
        $r['jumlah_penjualan'] = (int)$r['jumlah_penjualan'];
        $r['sisa_produksi'] = max(0, $r['jumlah_produksi'] - $r['jumlah_penjualan']);
        $r['harga_jual_per_gelas'] = (float)$r['harga_jual_per_gelas'];
    }
    unset($r);

    send_json(array('success' => true, 'data' => $rows));
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_json_input();

    // Update cepat harga jual untuk 1 baris produksi
    if ($method === 'PUT' && isset($input['mode']) && $input['mode'] === 'harga_jual') {
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            send_json(array('success' => false, 'message' => 'ID produksi tidak valid.'), 422);
        }
        $hargaJual = parse_number(isset($input['harga_jual_per_gelas']) ? $input['harga_jual_per_gelas'] : null, 'Harga jual per gelas', false, true);
        $stmt = $pdo->prepare("UPDATE `produksi` SET `harga_jual_per_gelas` = ? WHERE `id` = ?");
        $stmt->execute(array($hargaJual, $id));
        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare("SELECT `id` FROM `produksi` WHERE `id` = ?");
            $check->execute(array($id));
            if (!$check->fetch()) {
                send_json(array('success' => false, 'message' => 'Data produksi tidak ditemukan.'), 404);
            }
        }
        $pdo->prepare("UPDATE `identitas_usaha` SET `harga_jual_default` = ? ORDER BY `id` ASC LIMIT 1")->execute(array($hargaJual));
        send_json(array(
            'success' => true,
            'message' => 'Harga jual per gelas berhasil diperbarui menjadi ' . format_rupiah($hargaJual) . '.'
        ));
    }

    $tanggal = parse_date_iso(isset($input['tanggal']) ? $input['tanggal'] : '', 'Tanggal produksi');
    $produkVarian = parse_required_string(
        isset($input['produk_varian']) ? $input['produk_varian'] : 'Sticky Milk Cokelat',
        'Nama varian minuman',
        100
    );
    $jumlahProduksi = (int)parse_number(isset($input['jumlah_produksi']) ? $input['jumlah_produksi'] : null, 'Jumlah produksi', false, true);
    $jumlahPenjualan = (int)parse_number(isset($input['jumlah_penjualan']) ? $input['jumlah_penjualan'] : 0, 'Jumlah penjualan', true, false);

    if ($jumlahPenjualan > $jumlahProduksi) {
        send_json(array(
            'success' => false,
            'message' => 'Jumlah penjualan (' . $jumlahPenjualan . ' gelas) tidak boleh melebihi jumlah produksi (' . $jumlahProduksi . ' gelas).'
        ), 422);
    }

    $sisaProduksi = $jumlahProduksi - $jumlahPenjualan;
    $kondisiCuaca = trim(isset($input['kondisi_cuaca']) ? (string)$input['kondisi_cuaca'] : 'Cerah');
    if ($kondisiCuaca === '') $kondisiCuaca = 'Cerah';

    $identitas = $pdo->query("SELECT `harga_jual_default` FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
    $defaultHarga = $identitas ? (float)$identitas['harga_jual_default'] : 10000;
    $hargaJual = isset($input['harga_jual_per_gelas']) && $input['harga_jual_per_gelas'] !== ''
        ? parse_number($input['harga_jual_per_gelas'], 'Harga jual per gelas', false, true)
        : $defaultHarga;

    $sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'estimasi', 'estimasi');
    $catatan = trim(isset($input['catatan']) ? (string)$input['catatan'] : '');

    if ($method === 'POST') {
        $stmt = $pdo->prepare("
            INSERT INTO `produksi`
              (`tanggal`, `produk_varian`, `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`, `kondisi_cuaca`, `harga_jual_per_gelas`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array(
            $tanggal, $produkVarian, $jumlahProduksi, $jumlahPenjualan,
            $sisaProduksi, $kondisiCuaca, $hargaJual, $sumberData, $catatan
        ));
        $id = (int)$pdo->lastInsertId();
        $msg = 'Data produksi berhasil ditambahkan.';
        $status = 201;
    } else {
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            send_json(array('success' => false, 'message' => 'ID produksi tidak valid.'), 422);
        }
        $check = $pdo->prepare("SELECT `id` FROM `produksi` WHERE `id` = ?");
        $check->execute(array($id));
        if (!$check->fetch()) {
            send_json(array('success' => false, 'message' => 'Data produksi tidak ditemukan.'), 404);
        }

        $stmt = $pdo->prepare("
            UPDATE `produksi`
            SET `tanggal` = ?, `produk_varian` = ?, `jumlah_produksi` = ?, `jumlah_penjualan` = ?,
                `sisa_produksi` = ?, `kondisi_cuaca` = ?, `harga_jual_per_gelas` = ?,
                `sumber_data` = ?, `catatan` = ?
            WHERE `id` = ?
        ");
        $stmt->execute(array(
            $tanggal, $produkVarian, $jumlahProduksi, $jumlahPenjualan,
            $sisaProduksi, $kondisiCuaca, $hargaJual, $sumberData, $catatan, $id
        ));
        $msg = 'Data produksi berhasil diperbarui.';
        $status = 200;
    }

    $stmtGet = $pdo->prepare("SELECT * FROM `produksi` WHERE `id` = ?");
    $stmtGet->execute(array($id));
    $row = $stmtGet->fetch();

    send_json(array('success' => true, 'message' => $msg, 'data' => $row), $status);
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
}
if ($id <= 0) {
    send_json(array('success' => false, 'message' => 'ID produksi tidak valid.'), 422);
}

$stmt = $pdo->prepare("DELETE FROM `produksi` WHERE `id` = ?");
$stmt->execute(array($id));
if ($stmt->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Data produksi tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Data produksi berhasil dihapus.'));
