<?php
require_once __DIR__ . '/config.php';

$method = require_methods(array('GET', 'POST'));
$action = isset($_GET['action']) ? strtolower(trim((string)$_GET['action'])) : '';

if ($method === 'GET' && ($action === '' || $action === 'me')) {
    $sessUser = get_current_user_session();
    if ($sessUser === null) {
        send_json(array(
            'success' => true,
            'authenticated' => false,
            'user' => null
        ));
    }

    // Sinkronkan status terbaru dari DB
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT `id`, `nama_lengkap`, `username`, `role`, `status_aktif`, `last_login` FROM `users` WHERE `id` = ? LIMIT 1");
    $stmt->execute(array((int)$sessUser['id']));
    $dbUser = $stmt->fetch();

    if (!$dbUser || (int)$dbUser['status_aktif'] !== 1) {
        $_SESSION = array();
        session_destroy();
        send_json(array(
            'success' => true,
            'authenticated' => false,
            'user' => null
        ));
    }

    $userData = array(
        'id' => (int)$dbUser['id'],
        'nama_lengkap' => $dbUser['nama_lengkap'],
        'username' => $dbUser['username'],
        'role' => $dbUser['role'],
        'status_aktif' => (int)$dbUser['status_aktif'],
        'last_login' => $dbUser['last_login']
    );
    $_SESSION['user'] = $userData;

    send_json(array(
        'success' => true,
        'authenticated' => true,
        'user' => $userData
    ));
}

if ($method === 'POST' && $action === 'login') {
    $input = get_json_input();
    $username = trim(isset($input['username']) ? (string)$input['username'] : '');
    $password = isset($input['password']) ? (string)$input['password'] : '';

    if ($username === '' || $password === '') {
        send_json(array(
            'success' => false,
            'message' => 'Username dan password wajib diisi.'
        ), 422);
    }

    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT * FROM `users` WHERE `username` = ? LIMIT 1");
    $stmt->execute(array($username));
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        send_json(array(
            'success' => false,
            'message' => 'Username atau password salah. Silakan periksa kembali.'
        ), 401);
    }

    if ((int)$user['status_aktif'] !== 1) {
        send_json(array(
            'success' => false,
            'message' => 'Akun ini sedang dinonaktifkan. Silakan hubungi Admin.'
        ), 403);
    }

    // Perbarui last_login dan regenerasi ID session
    $now = date('Y-m-d H:i:s');
    $upd = $pdo->prepare("UPDATE `users` SET `last_login` = ? WHERE `id` = ?");
    $upd->execute(array($now, (int)$user['id']));

    start_app_session();
    session_regenerate_id(true);

    $userData = array(
        'id' => (int)$user['id'],
        'nama_lengkap' => $user['nama_lengkap'],
        'username' => $user['username'],
        'role' => $user['role'],
        'status_aktif' => (int)$user['status_aktif'],
        'last_login' => $now
    );
    $_SESSION['user'] = $userData;

    send_json(array(
        'success' => true,
        'message' => 'Login berhasil! Selamat datang, ' . $user['nama_lengkap'] . '.',
        'user' => $userData
    ));
}

if ($method === 'POST' && $action === 'logout') {
    start_app_session();
    $_SESSION = array();
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();

    send_json(array(
        'success' => true,
        'message' => 'Anda telah berhasil keluar dari aplikasi.'
    ));
}

if ($method === 'POST' && $action === 'change_own_password') {
    $currentUser = require_auth();
    $input = get_json_input();
    $oldPass = isset($input['password_lama']) ? (string)$input['password_lama'] : '';
    $newPass = isset($input['password_baru']) ? (string)$input['password_baru'] : '';
    $confirmPass = isset($input['konfirmasi_password']) ? (string)$input['konfirmasi_password'] : '';

    if ($oldPass === '' || $newPass === '' || $confirmPass === '') {
        send_json(array('success' => false, 'message' => 'Semua kolom password wajib diisi.'), 422);
    }
    if (strlen($newPass) < 6) {
        send_json(array('success' => false, 'message' => 'Password baru minimal 6 karakter.'), 422);
    }
    if ($newPass !== $confirmPass) {
        send_json(array('success' => false, 'message' => 'Konfirmasi password baru tidak cocok.'), 422);
    }

    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT `password_hash` FROM `users` WHERE `id` = ?");
    $stmt->execute(array((int)$currentUser['id']));
    $row = $stmt->fetch();
    if (!$row || !password_verify($oldPass, $row['password_hash'])) {
        send_json(array('success' => false, 'message' => 'Password lama salah.'), 422);
    }

    $hash = password_hash($newPass, PASSWORD_DEFAULT);
    $upd = $pdo->prepare("UPDATE `users` SET `password_hash` = ? WHERE `id` = ?");
    $upd->execute(array($hash, (int)$currentUser['id']));

    send_json(array('success' => true, 'message' => 'Password akun Anda berhasil diperbarui.'));
}

send_json(array('success' => false, 'message' => 'Aksi autentikasi tidak dikenali.'), 404);
