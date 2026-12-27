<?php
require_once __DIR__ . '/config.php';

$method = require_methods(array('GET', 'POST', 'PUT', 'DELETE'));
$admin = require_admin();
$pdo = get_db();

/**
 * Validasi format username (huruf, angka, titik, garis bawah, strip).
 */
function parse_username($raw) {
    $username = trim((string)$raw);
    if ($username === '') {
        send_json(array('success' => false, 'message' => 'Username tidak boleh kosong.'), 422);
    }
    if (strlen($username) < 3 || strlen($username) > 50) {
        send_json(array('success' => false, 'message' => 'Username harus terdiri dari 3 sampai 50 karakter.'), 422);
    }
    if (!preg_match('/^[a-zA-Z0-9._-]+$/', $username)) {
        send_json(array('success' => false, 'message' => 'Username hanya boleh berisi huruf, angka, titik (.), garis bawah (_), atau tanda strip (-).'), 422);
    }
    return $username;
}

if ($method === 'GET') {
    $rows = $pdo->query("
        SELECT `id`, `nama_lengkap`, `username`, `role`, `status_aktif`, `last_login`, `created_at`, `updated_at`
        FROM `users`
        ORDER BY (`role` = 'admin') DESC, `id` ASC
    ")->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['status_aktif'] = (int)$r['status_aktif'];
    }
    unset($r);

    send_json(array(
        'success' => true,
        'data' => $rows
    ));
}

if ($method === 'POST') {
    $input = get_json_input();
    $namaLengkap = parse_required_string(isset($input['nama_lengkap']) ? $input['nama_lengkap'] : '', 'Nama pengguna', 100);
    $username = parse_username(isset($input['username']) ? $input['username'] : '');
    $password = isset($input['password']) ? (string)$input['password'] : '';
    $konfirmasi = isset($input['konfirmasi_password']) ? (string)$input['konfirmasi_password'] : '';
    $role = isset($input['role']) && strtolower(trim((string)$input['role'])) === 'admin' ? 'admin' : 'pengguna';
    $statusAktif = isset($input['status_aktif']) ? ((int)$input['status_aktif'] ? 1 : 0) : 1;

    if ($password === '') {
        send_json(array('success' => false, 'message' => 'Password wajib diisi.'), 422);
    }
    if (strlen($password) < 6) {
        send_json(array('success' => false, 'message' => 'Password minimal 6 karakter.'), 422);
    }
    if ($password !== $konfirmasi) {
        send_json(array('success' => false, 'message' => 'Password dan konfirmasi password tidak sama.'), 422);
    }

    // Pastikan username unik
    $check = $pdo->prepare("SELECT `id` FROM `users` WHERE LOWER(`username`) = LOWER(?) LIMIT 1");
    $check->execute(array($username));
    if ($check->fetch()) {
        send_json(array('success' => false, 'message' => 'Username "' . $username . '" sudah digunakan. Silakan pilih username lain.'), 409);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("
        INSERT INTO `users` (`nama_lengkap`, `username`, `password_hash`, `role`, `status_aktif`)
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute(array($namaLengkap, $username, $hash, $role, $statusAktif));
    $id = (int)$pdo->lastInsertId();

    $getStmt = $pdo->prepare("SELECT `id`, `nama_lengkap`, `username`, `role`, `status_aktif`, `last_login`, `created_at` FROM `users` WHERE `id` = ?");
    $getStmt->execute(array($id));
    $created = $getStmt->fetch();
    $created['id'] = (int)$created['id'];
    $created['status_aktif'] = (int)$created['status_aktif'];

    send_json(array(
        'success' => true,
        'message' => 'Akun "' . $username . '" berhasil ditambahkan.',
        'data' => $created
    ), 201);
}

if ($method === 'PUT') {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
    if ($id <= 0) {
        send_json(array('success' => false, 'message' => 'ID akun tidak valid.'), 422);
    }

    $existingStmt = $pdo->prepare("SELECT * FROM `users` WHERE `id` = ? LIMIT 1");
    $existingStmt->execute(array($id));
    $existing = $existingStmt->fetch();
    if (!$existing) {
        send_json(array('success' => false, 'message' => 'Akun tidak ditemukan.'), 404);
    }

    // Mode khusus ubah password
    if (isset($input['mode']) && $input['mode'] === 'change_password') {
        $password = isset($input['password']) ? (string)$input['password'] : '';
        $konfirmasi = isset($input['konfirmasi_password']) ? (string)$input['konfirmasi_password'] : '';

        if ($password === '') {
            send_json(array('success' => false, 'message' => 'Password baru wajib diisi.'), 422);
        }
        if (strlen($password) < 6) {
            send_json(array('success' => false, 'message' => 'Password baru minimal 6 karakter.'), 422);
        }
        if ($password !== $konfirmasi) {
            send_json(array('success' => false, 'message' => 'Password baru dan konfirmasi password tidak sama.'), 422);
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $upd = $pdo->prepare("UPDATE `users` SET `password_hash` = ? WHERE `id` = ?");
        $upd->execute(array($hash, $id));

        send_json(array(
            'success' => true,
            'message' => 'Password untuk akun "' . $existing['username'] . '" berhasil diubah.'
        ));
    }

    // Mode edit profil akun
    $namaLengkap = parse_required_string(isset($input['nama_lengkap']) ? $input['nama_lengkap'] : '', 'Nama pengguna', 100);
    $username = parse_username(isset($input['username']) ? $input['username'] : '');
    $role = isset($input['role']) && strtolower(trim((string)$input['role'])) === 'admin' ? 'admin' : 'pengguna';
    $statusAktif = isset($input['status_aktif']) ? ((int)$input['status_aktif'] ? 1 : 0) : (int)$existing['status_aktif'];

    // Cegah username duplikat dengan akun lain
    $check = $pdo->prepare("SELECT `id` FROM `users` WHERE LOWER(`username`) = LOWER(?) AND `id` <> ? LIMIT 1");
    $check->execute(array($username, $id));
    if ($check->fetch()) {
        send_json(array('success' => false, 'message' => 'Username "' . $username . '" sudah digunakan oleh akun lain.'), 409);
    }

    // Cegah admin mengunci dirinya sendiri
    if ($id === (int)$admin['id']) {
        if ($role !== 'admin') {
            send_json(array('success' => false, 'message' => 'Anda tidak dapat menurunkan hak akses akun Anda sendiri.'), 422);
        }
        if ($statusAktif !== 1) {
            send_json(array('success' => false, 'message' => 'Anda tidak dapat menonaktifkan akun yang sedang Anda gunakan.'), 422);
        }
    }

    // Cegah menonaktifkan / menurunkan admin aktif terakhir
    if ($existing['role'] === 'admin' && (int)$existing['status_aktif'] === 1 && ($role !== 'admin' || $statusAktif !== 1)) {
        $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `status_aktif` = 1")->fetchColumn();
        if ($adminCount <= 1) {
            send_json(array('success' => false, 'message' => 'Minimal harus ada 1 akun Admin aktif di sistem.'), 422);
        }
    }

    $upd = $pdo->prepare("
        UPDATE `users`
        SET `nama_lengkap` = ?, `username` = ?, `role` = ?, `status_aktif` = ?
        WHERE `id` = ?
    ");
    $upd->execute(array($namaLengkap, $username, $role, $statusAktif, $id));

    // Jika admin mengedit namanya/username sendiri, sinkronkan session
    if ($id === (int)$admin['id']) {
        $_SESSION['user']['nama_lengkap'] = $namaLengkap;
        $_SESSION['user']['username'] = $username;
    }

    $getStmt = $pdo->prepare("SELECT `id`, `nama_lengkap`, `username`, `role`, `status_aktif`, `last_login`, `created_at` FROM `users` WHERE `id` = ?");
    $getStmt->execute(array($id));
    $updated = $getStmt->fetch();
    $updated['id'] = (int)$updated['id'];
    $updated['status_aktif'] = (int)$updated['status_aktif'];

    send_json(array(
        'success' => true,
        'message' => 'Data akun "' . $username . '" berhasil diperbarui.',
        'data' => $updated
    ));
}

// DELETE
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    $input = get_json_input();
    $id = isset($input['id']) ? (int)$input['id'] : 0;
}
if ($id <= 0) {
    send_json(array('success' => false, 'message' => 'ID akun tidak valid.'), 422);
}

if ($id === (int)$admin['id']) {
    send_json(array('success' => false, 'message' => 'Anda tidak dapat menghapus akun yang sedang digunakan untuk login.'), 422);
}

$check = $pdo->prepare("SELECT * FROM `users` WHERE `id` = ? LIMIT 1");
$check->execute(array($id));
$target = $check->fetch();
if (!$target) {
    send_json(array('success' => false, 'message' => 'Akun tidak ditemukan.'), 404);
}

if ($target['role'] === 'admin' && (int)$target['status_aktif'] === 1) {
    $adminCount = (int)$pdo->query("SELECT COUNT(*) FROM `users` WHERE `role` = 'admin' AND `status_aktif` = 1")->fetchColumn();
    if ($adminCount <= 1) {
        send_json(array('success' => false, 'message' => 'Minimal harus ada 1 akun Admin aktif di sistem.'), 422);
    }
}

$del = $pdo->prepare("DELETE FROM `users` WHERE `id` = ?");
$del->execute(array($id));

send_json(array(
    'success' => true,
    'message' => 'Akun "' . $target['username'] . '" berhasil dihapus.'
));
