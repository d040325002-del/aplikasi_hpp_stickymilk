<?php
/**
 * Endpoint Backup, Restore, dan Reset Database Sticky Milk HPP
 * - Backup (download JSON): dapat diakses pengguna yang sudah login (tidak mengubah/menghapus data asli)
 * - Restore & Reset: HANYA boleh dilakukan oleh Admin
 */

require_once __DIR__ . '/config.php';

$action = isset($_GET['action']) ? strtolower(trim((string)$_GET['action'])) : '';
$dataTables = array(
    'identitas_usaha',
    'produk_varian',
    'bahan_baku',
    'tenaga_kerja',
    'overhead_pabrik',
    'produksi',
    'laporan_hpp'
);

if ($action === 'download') {
    require_methods(array('GET'));
    $user = require_auth();
    $pdo = get_db();

    $payload = array(
        'app' => 'Sticky Milk HPP',
        'schema_version' => 2,
        'exported_at' => date('Y-m-d H:i:s'),
        'exported_by' => $user['username'],
        'note' => 'Akun login (tabel users) tidak disertakan agar kredensial tetap aman.',
        'tables' => array()
    );

    foreach ($dataTables as $tbl) {
        $rows = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
        $payload['tables'][$tbl] = $rows;
    }

    $filename = 'Backup_StickyMilk_HPP_' . date('Ymd_His') . '.json';
    $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($json));
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo $json;
    exit;
}

if ($action === 'info') {
    require_methods(array('GET'));
    require_auth();
    $pdo = get_db();
    $counts = array();
    foreach ($dataTables as $tbl) {
        $counts[$tbl] = (int)$pdo->query("SELECT COUNT(*) FROM `{$tbl}`")->fetchColumn();
    }
    $counts['users'] = (int)$pdo->query("SELECT COUNT(*) FROM `users`")->fetchColumn();
    send_json(array('success' => true, 'counts' => $counts));
}

if ($action === 'restore') {
    require_methods(array('POST'));
    require_admin();
    $pdo = get_db();

    $rawJson = '';
    if (!empty($_FILES['backup_file']) && isset($_FILES['backup_file']['tmp_name'])) {
        if ($_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
            send_json(array('success' => false, 'message' => 'Gagal mengunggah file backup.'), 422);
        }
        $rawJson = file_get_contents($_FILES['backup_file']['tmp_name']);
    } else {
        $rawJson = file_get_contents('php://input');
    }

    if ($rawJson === false || trim($rawJson) === '') {
        send_json(array('success' => false, 'message' => 'File backup kosong atau tidak ditemukan.'), 422);
    }

    $decoded = json_decode($rawJson, true);
    if (!is_array($decoded) || empty($decoded['tables']) || !is_array($decoded['tables'])) {
        send_json(array('success' => false, 'message' => 'Format file backup tidak valid. Gunakan file JSON hasil backup aplikasi Sticky Milk HPP.'), 422);
    }

    if (isset($decoded['app']) && strpos((string)$decoded['app'], 'Sticky Milk') === false) {
        send_json(array('success' => false, 'message' => 'File backup bukan milik aplikasi Sticky Milk HPP.'), 422);
    }

    // Ambil kolom valid tiap tabel dari DB agar aman terhadap injection / kolom tak dikenal
    $validColsByTable = array();
    foreach ($dataTables as $tbl) {
        $desc = $pdo->query("DESCRIBE `{$tbl}`")->fetchAll();
        $cols = array();
        foreach ($desc as $col) {
            $cols[$col['Field']] = true;
        }
        $validColsByTable[$tbl] = $cols;
    }

    $restoredCounts = array();
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();

        // Hapus data lama terlebih dahulu (reverse order agar rapi)
        foreach (array_reverse($dataTables) as $tbl) {
            if (array_key_exists($tbl, $decoded['tables']) && is_array($decoded['tables'][$tbl])) {
                $pdo->exec("DELETE FROM `{$tbl}`");
            }
        }

        // Masukkan kembali data dari file backup
        foreach ($dataTables as $tbl) {
            if (!array_key_exists($tbl, $decoded['tables']) || !is_array($decoded['tables'][$tbl])) {
                continue;
            }
            $rows = $decoded['tables'][$tbl];
            $allowedCols = $validColsByTable[$tbl];
            $count = 0;

            foreach ($rows as $row) {
                if (!is_array($row)) continue;
                $filtered = array();
                foreach ($row as $colName => $val) {
                    if (isset($allowedCols[$colName])) {
                        $filtered[$colName] = $val;
                    }
                }
                if (empty($filtered)) continue;

                $colNames = array_keys($filtered);
                $escapedCols = array_map(function ($c) { return "`{$c}`"; }, $colNames);
                $placeholders = implode(', ', array_fill(0, count($colNames), '?'));
                $sql = "INSERT INTO `{$tbl}` (" . implode(', ', $escapedCols) . ") VALUES ({$placeholders})";
                $stmt = $pdo->prepare($sql);
                $stmt->execute(array_values($filtered));
                $count++;
            }
            $restoredCounts[$tbl] = $count;
        }

        $pdo->commit();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        send_json(array(
            'success' => true,
            'message' => 'Restore database berhasil dilakukan! Akun login tetap terjaga.',
            'restored_counts' => $restoredCounts
        ));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        send_json(array(
            'success' => false,
            'message' => 'Gagal melakukan restore database: ' . $e->getMessage()
        ), 500);
    }
}

if ($action === 'reset') {
    require_methods(array('POST'));
    require_admin();
    $pdo = get_db();
    $input = get_json_input();

    $konfirmasi = strtoupper(trim(isset($input['konfirmasi']) ? (string)$input['konfirmasi'] : ''));
    if ($konfirmasi !== 'RESET') {
        send_json(array(
            'success' => false,
            'message' => 'Ketik kata RESET dengan benar untuk mengonfirmasi reset data.'
        ), 422);
    }

    $mode = isset($input['mode']) && strtolower(trim((string)$input['mode'])) === 'kosong' ? 'kosong' : 'seed';

    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $pdo->beginTransaction();

        foreach (array_reverse($dataTables) as $tbl) {
            $pdo->exec("DELETE FROM `{$tbl}`");
            $pdo->exec("ALTER TABLE `{$tbl}` AUTO_INCREMENT = 1");
        }

        $pdo->commit();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        if ($mode === 'seed') {
            // Seed ulang data awal Sticky Milk (tabel users tetap utuh)
            ensure_schema_and_seed($pdo);
            $msg = 'Data berhasil direset dan dikembalikan ke data awal Sticky Milk. Akun pengguna tetap aman.';
        } else {
            // Sisakan 1 baris identitas kosong siap diisi ulang oleh pemilik usaha
            $pdo->exec("
                INSERT INTO `identitas_usaha`
                  (`nama_usaha`, `nama_pemilik`, `tanggal_berdiri`, `lokasi_usaha`, `jumlah_pekerja_booth`, `hari_operasional_bulan`, `harga_jual_default`, `sumber_data`, `catatan`)
                VALUES ('', '', '2026-07-08', '', 0, 26, 10000.00, 'wawancara', 'Data telah dikosongkan. Silakan isi kembali identitas usaha.')
            ");
            $msg = 'Seluruh data operasional HPP berhasil dikosongkan. Akun pengguna tetap aman.';
        }

        send_json(array('success' => true, 'message' => $msg, 'mode' => $mode));
    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        send_json(array(
            'success' => false,
            'message' => 'Gagal melakukan reset data: ' . $e->getMessage()
        ), 500);
    }
}

send_json(array('success' => false, 'message' => 'Aksi backup/restore tidak valid.'), 404);
