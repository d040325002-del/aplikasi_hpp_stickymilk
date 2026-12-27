<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $varian = isset($_GET['varian']) ? trim((string)$_GET['varian']) : '';
    if ($varian !== '' && strtolower($varian) !== 'semua') {
        $stmt = $pdo->prepare("SELECT * FROM `bahan_baku` WHERE `produk_varian` = ? ORDER BY `id` ASC");
        $stmt->execute(array($varian));
        $rows = $stmt->fetchAll();
    } else {
        $rows = $pdo->query("SELECT * FROM `bahan_baku` ORDER BY `produk_varian` ASC, `id` ASC")->fetchAll();
    }

    $totalPerGelas = 0.0;
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['jumlah_pemakaian'] = (float)$r['jumlah_pemakaian'];
        $r['harga_beli'] = (float)$r['harga_beli'];
        $r['isi_per_satuan_beli'] = (float)$r['isi_per_satuan_beli'];
        $r['biaya_per_gelas'] = hitung_biaya_bahan_per_gelas(
            $r['jumlah_pemakaian'],
            $r['harga_beli'],
            $r['isi_per_satuan_beli']
        );
        $totalPerGelas += $r['biaya_per_gelas'];
    }
    unset($r);

    send_json(array(
        'success' => true,
        'data' => $rows,
        'total_per_gelas' => round($totalPerGelas, 2)
    ));
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_json_input();
    $produkVarian = parse_required_string(
        isset($input['produk_varian']) ? $input['produk_varian'] : 'Sticky Milk Cokelat',
        'Varian produk',
        100
    );
    $namaBahan = parse_required_string(isset($input['nama_bahan']) ? $input['nama_bahan'] : '', 'Nama bahan baku', 100);
    $jumlahPemakaian = parse_number(isset($input['jumlah_pemakaian']) ? $input['jumlah_pemakaian'] : null, 'Jumlah pemakaian', false, true);
    $satuanPakai = parse_required_string(isset($input['satuan_pakai']) ? $input['satuan_pakai'] : '', 'Satuan pemakaian', 30);
    $hargaBeli = parse_number(isset($input['harga_beli']) ? $input['harga_beli'] : null, 'Harga satuan', true, false);
    $satuanBeli = parse_required_string(isset($input['satuan_beli']) ? $input['satuan_beli'] : $satuanPakai, 'Satuan beli', 30);
    $isiPerSatuan = parse_number(isset($input['isi_per_satuan_beli']) ? $input['isi_per_satuan_beli'] : 1, 'Isi per satuan beli', false, true);
    $sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'estimasi', 'estimasi');
    $catatan = trim(isset($input['catatan']) ? (string)$input['catatan'] : '');

    $biayaPerGelas = hitung_biaya_bahan_per_gelas($jumlahPemakaian, $hargaBeli, $isiPerSatuan);

    if ($method === 'POST') {
        $stmt = $pdo->prepare("
            INSERT INTO `bahan_baku`
              (`produk_varian`, `nama_bahan`, `jumlah_pemakaian`, `satuan_pakai`, `harga_beli`, `satuan_beli`, `isi_per_satuan_beli`, `biaya_per_gelas`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array(
            $produkVarian, $namaBahan, $jumlahPemakaian, $satuanPakai,
            $hargaBeli, $satuanBeli, $isiPerSatuan, $biayaPerGelas,
            $sumberData, $catatan
        ));
        $id = (int)$pdo->lastInsertId();
        $msg = 'Bahan baku berhasil ditambahkan.';
        $status = 201;
    } else {
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            send_json(array('success' => false, 'message' => 'ID bahan baku tidak valid.'), 422);
        }
        $check = $pdo->prepare("SELECT `id` FROM `bahan_baku` WHERE `id` = ?");
        $check->execute(array($id));
        if (!$check->fetch()) {
            send_json(array('success' => false, 'message' => 'Data bahan baku tidak ditemukan.'), 404);
        }

        $stmt = $pdo->prepare("
            UPDATE `bahan_baku`
            SET `produk_varian` = ?, `nama_bahan` = ?, `jumlah_pemakaian` = ?, `satuan_pakai` = ?,
                `harga_beli` = ?, `satuan_beli` = ?, `isi_per_satuan_beli` = ?, `biaya_per_gelas` = ?,
                `sumber_data` = ?, `catatan` = ?
            WHERE `id` = ?
        ");
        $stmt->execute(array(
            $produkVarian, $namaBahan, $jumlahPemakaian, $satuanPakai,
            $hargaBeli, $satuanBeli, $isiPerSatuan, $biayaPerGelas,
            $sumberData, $catatan, $id
        ));
        $msg = 'Data bahan baku berhasil diperbarui.';
        $status = 200;
    }

    $stmtGet = $pdo->prepare("SELECT * FROM `bahan_baku` WHERE `id` = ?");
    $stmtGet->execute(array($id));
    $row = $stmtGet->fetch();

    send_json(array(
        'success' => true,
        'message' => $msg,
        'data' => $row
    ), $status);
}

// DELETE
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
}
if ($id <= 0) {
    send_json(array('success' => false, 'message' => 'ID bahan baku tidak valid.'), 422);
}

$stmt = $pdo->prepare("DELETE FROM `bahan_baku` WHERE `id` = ?");
$stmt->execute(array($id));
if ($stmt->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Data bahan baku tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Data bahan baku berhasil dihapus.'));
