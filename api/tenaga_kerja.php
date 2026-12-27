<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $rows = $pdo->query("SELECT * FROM `tenaga_kerja` ORDER BY `status_aktif` DESC, `id` ASC")->fetchAll();
    $totalHarian = 0.0;
    $totalPekerja = 0;

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['jumlah_pekerja'] = (int)$r['jumlah_pekerja'];
        $r['upah_per_jam'] = (float)$r['upah_per_jam'];
        $r['jam_kerja_per_hari'] = (float)$r['jam_kerja_per_hari'];
        $r['status_aktif'] = (int)$r['status_aktif'];
        $r['total_biaya_harian'] = hitung_biaya_tenaga_kerja_harian(
            $r['jumlah_pekerja'],
            $r['upah_per_jam'],
            $r['jam_kerja_per_hari']
        );
        if ($r['status_aktif'] === 1) {
            $totalHarian += $r['total_biaya_harian'];
            $totalPekerja += $r['jumlah_pekerja'];
        }
    }
    unset($r);

    send_json(array(
        'success' => true,
        'data' => $rows,
        'total_pekerja_aktif' => $totalPekerja,
        'total_biaya_harian' => round($totalHarian, 2)
    ));
}

if ($method === 'POST' || $method === 'PUT') {
    $input = get_json_input();
    $namaPosisi = parse_required_string(
        isset($input['nama_posisi']) ? $input['nama_posisi'] : 'Pekerja Booth',
        'Nama posisi / kelompok pekerja',
        100
    );
    $jumlahPekerja = (int)parse_number(isset($input['jumlah_pekerja']) ? $input['jumlah_pekerja'] : null, 'Jumlah pekerja', false, true);
    $upahPerJam = parse_number(isset($input['upah_per_jam']) ? $input['upah_per_jam'] : null, 'Upah per jam', true, false);
    $jamKerja = parse_number(isset($input['jam_kerja_per_hari']) ? $input['jam_kerja_per_hari'] : null, 'Jam kerja per hari', false, true);
    if ($jamKerja > 24) {
        send_json(array('success' => false, 'message' => 'Jam kerja per hari maksimal 24 jam.'), 422);
    }

    $sistemPembayaran = isset($input['sistem_pembayaran']) ? trim((string)$input['sistem_pembayaran']) : 'Harian';
    if (!in_array($sistemPembayaran, array('Harian', 'Mingguan', 'Bulanan'), true)) {
        $sistemPembayaran = 'Harian';
    }
    $statusAktif = isset($input['status_aktif']) ? ((int)$input['status_aktif'] ? 1 : 0) : 1;
    $sumberData = normalize_sumber_data(isset($input['sumber_data']) ? $input['sumber_data'] : 'estimasi', 'estimasi');
    $catatan = trim(isset($input['catatan']) ? (string)$input['catatan'] : '');

    $totalBiayaHarian = hitung_biaya_tenaga_kerja_harian($jumlahPekerja, $upahPerJam, $jamKerja);

    if ($method === 'POST') {
        $stmt = $pdo->prepare("
            INSERT INTO `tenaga_kerja`
              (`nama_posisi`, `jumlah_pekerja`, `upah_per_jam`, `jam_kerja_per_hari`, `sistem_pembayaran`, `total_biaya_harian`, `status_aktif`, `sumber_data`, `catatan`)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute(array(
            $namaPosisi, $jumlahPekerja, $upahPerJam, $jamKerja,
            $sistemPembayaran, $totalBiayaHarian, $statusAktif,
            $sumberData, $catatan
        ));
        $id = (int)$pdo->lastInsertId();
        $msg = 'Data tenaga kerja berhasil ditambahkan.';
        $status = 201;
    } else {
        $id = isset($input['id']) ? (int)$input['id'] : 0;
        if ($id <= 0) {
            send_json(array('success' => false, 'message' => 'ID tenaga kerja tidak valid.'), 422);
        }
        $check = $pdo->prepare("SELECT `id` FROM `tenaga_kerja` WHERE `id` = ?");
        $check->execute(array($id));
        if (!$check->fetch()) {
            send_json(array('success' => false, 'message' => 'Data tenaga kerja tidak ditemukan.'), 404);
        }

        $stmt = $pdo->prepare("
            UPDATE `tenaga_kerja`
            SET `nama_posisi` = ?, `jumlah_pekerja` = ?, `upah_per_jam` = ?, `jam_kerja_per_hari` = ?,
                `sistem_pembayaran` = ?, `total_biaya_harian` = ?, `status_aktif` = ?,
                `sumber_data` = ?, `catatan` = ?
            WHERE `id` = ?
        ");
        $stmt->execute(array(
            $namaPosisi, $jumlahPekerja, $upahPerJam, $jamKerja,
            $sistemPembayaran, $totalBiayaHarian, $statusAktif,
            $sumberData, $catatan, $id
        ));
        $msg = 'Data tenaga kerja berhasil diperbarui.';
        $status = 200;
    }

    $stmtGet = $pdo->prepare("SELECT * FROM `tenaga_kerja` WHERE `id` = ?");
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
    send_json(array('success' => false, 'message' => 'ID tenaga kerja tidak valid.'), 422);
}

$stmt = $pdo->prepare("DELETE FROM `tenaga_kerja` WHERE `id` = ?");
$stmt->execute(array($id));
if ($stmt->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Data tenaga kerja tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Data tenaga kerja berhasil dihapus.'));
