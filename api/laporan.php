<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/calculator.php';

$method = require_methods(array('GET', 'POST', 'DELETE'));
require_auth();
$pdo = get_db();

if ($method === 'GET') {
    $detailId = isset($_GET['id']) && is_numeric($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($detailId > 0) {
        $stmt = $pdo->prepare("SELECT * FROM `laporan_hpp` WHERE `id` = ?");
        $stmt->execute(array($detailId));
        $row = $stmt->fetch();
        if (!$row) {
            send_json(array('success' => false, 'message' => 'Laporan tidak ditemukan.'), 404);
        }
        $row['snapshot'] = $row['snapshot_json'] ? json_decode($row['snapshot_json'], true) : null;
        unset($row['snapshot_json']);
        send_json(array('success' => true, 'data' => $row));
    }

    $rows = $pdo->query("
        SELECT `id`, `produksi_id`, `kode_laporan`, `periode_label`, `tanggal_laporan`,
               `produk_varian`, `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`,
               `biaya_bahan_baku_per_unit`, `total_biaya_bahan_baku`, `total_biaya_tenaga_kerja`,
               `total_overhead_bulanan`, `hari_operasional_bulan`, `total_biaya_overhead`,
               `total_biaya_produksi`, `hpp_per_unit`, `harga_jual_per_unit`,
               `selisih_per_unit`, `margin_persen`, `created_at`
        FROM `laporan_hpp`
        ORDER BY `id` DESC
    ")->fetchAll();

    send_json(array('success' => true, 'data' => $rows));
}

if ($method === 'POST') {
    $input = get_json_input();
    $produksiId = isset($input['produksi_id']) && is_numeric($input['produksi_id']) ? (int)$input['produksi_id'] : null;
    $periode = isset($input['periode']) ? normalize_periode($input['periode']) : 'harian';
    $summary = build_hpp_summary($pdo, $produksiId, $periode);
    $p = $summary['perhitungan'];

    if ($p['jumlah_produksi'] <= 0) {
        send_json(array(
            'success' => false,
            'message' => 'Belum ada data produksi untuk disimpan sebagai laporan HPP.'
        ), 422);
    }

    $periodeLabel = trim(isset($input['periode_label']) ? (string)$input['periode_label'] : '');
    if ($periodeLabel === '') {
        $periodeLabel = $p['periode_label'] . ' (' . $p['periode_deskripsi'] . ') - ' . format_tanggal_id($p['tanggal']);
    }

    $kodeLaporan = 'HPP-' . date('Ymd-His') . '-' . substr(uniqid(), -3);
    $snapshotJson = json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $pdo->prepare("
        INSERT INTO `laporan_hpp` (
            `produksi_id`, `kode_laporan`, `periode_label`, `tanggal_laporan`, `produk_varian`,
            `jumlah_produksi`, `jumlah_penjualan`, `sisa_produksi`,
            `biaya_bahan_baku_per_unit`, `total_biaya_bahan_baku`, `total_biaya_tenaga_kerja`,
            `total_overhead_bulanan`, `hari_operasional_bulan`, `total_biaya_overhead`,
            `total_biaya_produksi`, `hpp_per_unit`, `harga_jual_per_unit`,
            `selisih_per_unit`, `margin_persen`, `snapshot_json`
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute(array(
        $summary['produksi_terpilih'] ? (int)$summary['produksi_terpilih']['id'] : null,
        $kodeLaporan,
        $periodeLabel,
        $p['tanggal'],
        $p['produk_varian'],
        $p['jumlah_produksi'],
        $p['jumlah_penjualan'],
        $p['sisa_produksi'],
        $p['biaya_bahan_baku_per_unit'],
        $p['total_biaya_bahan_baku'],
        $p['total_biaya_tenaga_kerja'],
        $p['total_overhead_bulanan'],
        $p['hari_operasional_bulan'],
        $p['total_biaya_overhead'],
        $p['total_biaya_produksi'],
        $p['hpp_per_unit'],
        $p['harga_jual_per_unit'],
        $p['selisih_per_unit'],
        $p['margin_persen'],
        $snapshotJson
    ));

    $id = (int)$pdo->lastInsertId();
    send_json(array(
        'success' => true,
        'message' => 'Laporan HPP berhasil disimpan ke riwayat (' . $kodeLaporan . ').',
        'data' => array('id' => $id, 'kode_laporan' => $kodeLaporan)
    ), 201);
}

// DELETE
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
}
if ($id <= 0) {
    send_json(array('success' => false, 'message' => 'ID laporan tidak valid.'), 422);
}

$stmt = $pdo->prepare("DELETE FROM `laporan_hpp` WHERE `id` = ?");
$stmt->execute(array($id));
if ($stmt->rowCount() === 0) {
    send_json(array('success' => false, 'message' => 'Riwayat laporan tidak ditemukan.'), 404);
}

send_json(array('success' => true, 'message' => 'Riwayat laporan berhasil dihapus.'));
