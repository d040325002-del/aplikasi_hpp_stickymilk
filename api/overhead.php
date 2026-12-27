<?php
require_once __DIR__ . '/config.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
require_auth();
$pdo = get_db();

$identitas = $pdo->query("SELECT `hari_operasional_bulan` FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
$hariOperasional = $identitas ? max(1, (int)$identitas['hari_operasional_bulan']) : 26;

if ($method === 'GET') {
    $rows = $pdo->query("SELECT * FROM `overhead_pabrik` ORDER BY `id` ASC")->fetchAll();
    $totalBulanan = 0.0;

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['biaya_per_bulan'] = (float)$r['biaya_per_bulan'];
        $r['biaya_per_hari'] = round($r['biaya_per_bulan'] / $hariOperasional, 2);
        $totalBulanan += $r['biaya_per_bulan'];
    }
    unset($r);

    send_json(array(
        'success' => true,
        'data' => $rows,
        'hari_operasional_bulan' => $hariOperasional,
        'total_bulanan' => round($totalBulanan, 2),
        'total_harian' => round($totalBulanan / $hariOperasional, 0)
    ));
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_json_input();
    $namaBiaya = parse_required_string(isset($input['nama_biaya']) ? $input['nama_biaya'] : '', 'Nama biaya overhead', 100);
    $biayaPerBulan = parse_number(isset($input['biaya_per_bulan']) ? $input['biaya_per_bulan'] : null, 'Biaya per bulan', true, false);
    $sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'estimasi', 'estimasi');
    $catatan = trim(isset($input['catatan']) ? (string)$input['catatan'] : '');

    // Peringatan / pencegahan double counting es batu dan kemasan
    $lowerName = strtolower($namaBiaya);
    $forbiddenKeywords = array('es batu', 'gelas', 'sedotan', 'kemasan', 'cup');
    foreach ($forbiddenKeywords as $kw) {
        if (strpos($lowerName, $kw) !== false && empty($input['izinkan_duplikat'])) {
            send_json(array(
                'success' => false,
                'error_code' => 'OVERHEAD_DUPLICATE_WARNING',
                'message' => 'Biaya "' . $namaBiaya . '" terdeteksi sebagai es batu/kemasan. Komponen ini sudah dihitung pada Biaya Bahan Baku agar tidak terjadi perhitungan ganda.'
            ), 422);
        }
    }

    if ($method === 'POST') {
        $stmt = $pdo->prepare("
            INSERT INTO `overhead_pabrik` (`nama_biaya`, `biaya_per_bulan`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute(array($namaBiaya, $biayaPerBulan, $sumberData, $catatan));
        $id = (int)$pdo->lastInsertId();
        $msg = 'Biaya overhead berhasil ditambahkan.';
        $status = 201;
    } else {
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            send_json(array('success' => false, 'message' => 'ID overhead tidak valid.'), 422);
        }
        $check = $pdo->prepare("SELECT `id` FROM `overhead_pabrik` WHERE `id` = ?");
        $check->execute(array($id));
        if (!$check->fetch()) {
            send_json(array('success' => false, 'message' => 'Data overhead tidak ditemukan.'), 404);
        }

        $stmt = $pdo->prepare("
            UPDATE `overhead_pabrik`
            SET `nama_biaya` = ?, `biaya_per_bulan` = ?, `sumber_data` = ?, `catatan` = ?
            WHERE `id` = ?
        ");
        $stmt->execute(array($namaBiaya, $biayaPerBulan, $sumberData, $catatan, $id));
        $msg = 'Biaya overhead berhasil diperbarui.';
        $status = 200;
    }

    $stmtGet = $pdo->prepare("SELECT * FROM `overhead_pabrik` WHERE `id` = ?");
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
    send_json(array('success' => false, 'message' => 'ID overhead tidak valid.'), 422);
}

$stmt = $pdo->prepare("DELETE FROM `overhead_pabrik` WHERE `id` = ?");
$stmt->execute(array($id));
if ($stmt->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Data overhead tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Biaya overhead berhasil dihapus.'));
