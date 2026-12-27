<?php
require_once __DIR__ . '/config.php';

$method = require_methods(array('GET', 'PUT', 'POST'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $row = $pdo->query("SELECT * FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
    send_json(array('success' => true, 'data' => $row));
}

$input = get_json_input();

// Mode update cepat hanya harga jual default atau hari operasional
if (isset($input['mode']) && $input['mode'] === 'pengaturan_cepat') {
    $row = $pdo->query("SELECT * FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
    if (!$row) {
        send_json(array('success' => false, 'message' => 'Data identitas usaha tidak ditemukan.'), 404);
    }

    $hariOperasional = isset($input['hari_operasional_bulan'])
        ? (int)parse_number($input['hari_operasional_bulan'], 'Hari operasional per bulan', false, true)
        : (int)$row['hari_operasional_bulan'];

    if ($hariOperasional < 1 || $hariOperasional > 31) {
        send_json(array('success' => false, 'message' => 'Hari operasional per bulan harus antara 1 sampai 31 hari.'), 422);
    }

    $hargaJual = isset($input['harga_jual_default'])
        ? parse_number($input['harga_jual_default'], 'Harga jual per gelas', false, true)
        : (float)$row['harga_jual_default'];

    $stmt = $pdo->prepare("UPDATE `identitas_usaha` SET `hari_operasional_bulan` = ?, `harga_jual_default` = ? WHERE `id` = ?");
    $stmt->execute(array($hariOperasional, $hargaJual, (int)$row['id']));

    // Opsional sinkronkan harga jual pada produksi yang dipilih jika dikirim
    if (isset($input['produksi_id']) && is_numeric($input['produksi_id']) && (int)$input['produksi_id'] > 0 && isset($input['harga_jual_default'])) {
        $stmtProd = $pdo->prepare("UPDATE `produksi` SET `harga_jual_per_gelas` = ? WHERE `id` = ?");
        $stmtProd->execute(array($hargaJual, (int)$input['produksi_id']));
    }

    $updated = $pdo->query("SELECT * FROM `identitas_usaha` WHERE `id` = " . (int)$row['id'])->fetch();
    send_json(array(
        'success' => true,
        'message' => 'Pengaturan perhitungan berhasil diperbarui.',
        'data' => $updated
    ));
}

$namaUsaha = parse_required_string(isset($input['nama_usaha']) ? $input['nama_usaha'] : '', 'Nama usaha', 100);
$namaPemilik = parse_required_string(isset($input['nama_pemilik']) ? $input['nama_pemilik'] : '', 'Nama pemilik', 100);
$tanggalBerdiri = parse_date_iso(isset($input['tanggal_berdiri']) ? $input['tanggal_berdiri'] : '', 'Tanggal berdiri');
$lokasiUsaha = parse_required_string(isset($input['lokasi_usaha']) ? $input['lokasi_usaha'] : '', 'Lokasi usaha', 200);
$jumlahPekerja = (int)parse_number(isset($input['jumlah_pekerja_booth']) ? $input['jumlah_pekerja_booth'] : null, 'Jumlah pekerja di booth', false, true);
$hariOperasional = (int)parse_number(isset($input['hari_operasional_bulan']) ? $input['hari_operasional_bulan'] : 26, 'Hari operasional per bulan', false, true);
$hargaJualDefault = parse_number(isset($input['harga_jual_default']) ? $input['harga_jual_default'] : 10000, 'Harga jual default', false, true);
$sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'wawancara', 'wawancara');
$catatan = trim(isset($input['catatan']) ? (string)$input['catatan'] : '');

if ($hariOperasional < 1 || $hariOperasional > 31) {
    send_json(array('success' => false, 'message' => 'Hari operasional per bulan harus antara 1 sampai 31 hari.'), 422);
}

$existing = $pdo->query("SELECT `id` FROM `identitas_usaha` ORDER BY `id` ASC LIMIT 1")->fetch();
if ($existing) {
    $stmt = $pdo->prepare("
        UPDATE `identitas_usaha`
        SET `nama_usaha` = ?, `nama_pemilik` = ?, `tanggal_berdiri` = ?, `lokasi_usaha` = ?,
            `jumlah_pekerja_booth` = ?, `hari_operasional_bulan` = ?, `harga_jual_default` = ?,
            `sumber_data` = ?, `catatan` = ?
        WHERE `id` = ?
    ");
    $stmt->execute(array(
        $namaUsaha, $namaPemilik, $tanggalBerdiri, $lokasiUsaha,
        $jumlahPekerja, $hariOperasional, $hargaJualDefault,
        $sumberData, $catatan, (int)$existing['id']
    ));
    $id = (int)$existing['id'];
} else {
    $stmt = $pdo->prepare("
        INSERT INTO `identitas_usaha`
          (`nama_usaha`, `nama_pemilik`, `tanggal_berdiri`, `lokasi_usaha`, `jumlah_pekerja_booth`, `hari_operasional_bulan`, `harga_jual_default`, `sumber_data`, `catatan`)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute(array(
        $namaUsaha, $namaPemilik, $tanggalBerdiri, $lokasiUsaha,
        $jumlahPekerja, $hariOperasional, $hargaJualDefault,
        $sumberData, $catatan
    ));
    $id = (int)$pdo->lastInsertId();
}

$updated = $pdo->query("SELECT * FROM `identitas_usaha` WHERE `id` = " . $id)->fetch();
send_json(array(
    'success' => true,
    'message' => 'Identitas usaha berhasil disimpan.',
    'data' => $updated
));
