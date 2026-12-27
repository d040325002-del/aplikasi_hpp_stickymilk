<?php
/**
 * Konfigurasi Database MySQL & Helper API Sticky Milk HPP
 * Kompatibel PHP 7.4+ / 8.x
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');

date_default_timezone_set('Asia/Makassar');

define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') !== false ? getenv('DB_PORT') : '3306');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'stickymilk_hpp');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

/**
 * Memulai PHP Session secara aman (HttpOnly, SameSite=Lax).
 */
function start_app_session() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    if (PHP_VERSION_ID >= 70300) {
        session_set_cookie_params(array(
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ));
    } else {
        session_set_cookie_params(0, '/; samesite=Lax', '', $isHttps, true);
    }
    session_name('STICKYMILK_SESS');
    session_start();
}

/**
 * Mengambil data user yang sedang login dari session, atau null.
 */
function get_current_user_session() {
    start_app_session();
    if (empty($_SESSION['user']) || !is_array($_SESSION['user']) || empty($_SESSION['user']['id'])) {
        return null;
    }
    return $_SESSION['user'];
}

/**
 * Memastikan permintaan berasal dari pengguna yang sudah login dan akunnya masih aktif.
 */
function require_auth($asPdf = false) {
    $sessUser = get_current_user_session();
    if ($sessUser === null) {
        if ($asPdf) {
            http_response_code(401);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Akses ditolak. Silakan login terlebih dahulu untuk mengunduh laporan PDF.';
            exit;
        }
        send_json(array(
            'success' => false,
            'error_code' => 'UNAUTHORIZED',
            'message' => 'Sesi login tidak valid atau telah berakhir. Silakan login terlebih dahulu.'
        ), 401);
    }

    // Validasi ulang ke database agar akun yang dinonaktifkan / dihapus / diubah role segera berlaku
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT `id`, `nama_lengkap`, `username`, `role`, `status_aktif`, `last_login` FROM `users` WHERE `id` = ? LIMIT 1");
    $stmt->execute(array((int)$sessUser['id']));
    $dbUser = $stmt->fetch();

    if (!$dbUser || (int)$dbUser['status_aktif'] !== 1) {
        $_SESSION = array();
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();

        if ($asPdf) {
            http_response_code(401);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Akun sudah tidak aktif atau tidak ditemukan. Silakan login kembali.';
            exit;
        }
        send_json(array(
            'success' => false,
            'error_code' => 'UNAUTHORIZED',
            'message' => 'Akun Anda tidak aktif atau telah dihapus. Silakan login kembali.'
        ), 401);
    }

    $_SESSION['user'] = array(
        'id' => (int)$dbUser['id'],
        'nama_lengkap' => $dbUser['nama_lengkap'],
        'username' => $dbUser['username'],
        'role' => $dbUser['role'],
        'status_aktif' => (int)$dbUser['status_aktif'],
        'last_login' => $dbUser['last_login']
    );

    return $_SESSION['user'];
}

/**
 * Memastikan permintaan hanya dapat diakses oleh hak akses Admin.
 */
function require_admin() {
    $user = require_auth(false);
    if ($user['role'] !== 'admin') {
        send_json(array(
            'success' => false,
            'error_code' => 'FORBIDDEN',
            'message' => 'Akses ditolak. Fitur ini hanya dapat diakses oleh Admin.'
        ), 403);
    }
    return $user;
}

require_once __DIR__ . '/schema_seed.php';

/**
 * Mengirim respons JSON standar dan menghentikan eksekusi.
 */
function send_json($data, $status = 200) {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Membaca payload JSON dari request body.
 */
function get_json_input() {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return array();
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        send_json(array(
            'success' => false,
            'message' => 'Format data JSON tidak valid.'
        ), 400);
    }
    return $decoded;
}

/**
 * Koneksi PDO ke MySQL dengan auto-create database & auto-seed data awal.
 */
function get_db() {
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    try {
        $dsnNoDb = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4';
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 5
        );

        $serverPdo = new PDO($dsnNoDb, DB_USER, DB_PASS, $options);
        $dbNameSafe = str_replace('`', '', DB_NAME);
        $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbNameSafe}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);

        ensure_schema_and_seed($pdo);
        return $pdo;
    } catch (PDOException $e) {
        $msg = 'Tidak dapat terhubung ke database MySQL (' . DB_HOST . ':' . DB_PORT . '). '
             . 'Pastikan layanan MySQL/MariaDB di Laragon atau XAMPP sudah dijalankan, lalu muat ulang halaman.';
        send_json(array(
            'success' => false,
            'error_code' => 'DB_CONNECTION_ERROR',
            'message' => $msg,
            'detail' => $e->getMessage()
        ), 503);
    }
}

/**
 * Validasi sumber data agar hanya 'wawancara' atau 'estimasi'.
 */
function normalize_sumber_data($value, $default = 'estimasi') {
    $v = strtolower(trim((string)$value));
    if ($v === 'wawancara' || $v === 'estimasi') {
        return $v;
    }
    return $default;
}

/**
 * Validasi angka positif atau non-negatif.
 */
function parse_number($value, $fieldLabel, $allowZero = true, $strictPositive = false) {
    if ($value === null || $value === '' || !is_numeric($value)) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' wajib diisi dengan angka yang valid.'
        ), 422);
    }
    $num = (float)$value;
    if (is_nan($num) || is_infinite($num)) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' tidak valid.'
        ), 422);
    }
    if ($strictPositive && $num <= 0) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' harus lebih besar dari 0.'
        ), 422);
    }
    if (!$allowZero && $num <= 0) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' harus lebih besar dari 0.'
        ), 422);
    }
    if ($num < 0) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' tidak boleh bernilai negatif.'
        ), 422);
    }
    return $num;
}

/**
 * Validasi teks wajib.
 */
function parse_required_string($value, $fieldLabel, $maxLen = 255) {
    $str = trim((string)$value);
    if ($str === '') {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' tidak boleh kosong.'
        ), 422);
    }
    if (function_exists('mb_strlen')) {
        if (mb_strlen($str, 'UTF-8') > $maxLen) {
            send_json(array(
                'success' => false,
                'message' => $fieldLabel . ' maksimal ' . $maxLen . ' karakter.'
            ), 422);
        }
    } elseif (strlen($str) > $maxLen) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' maksimal ' . $maxLen . ' karakter.'
        ), 422);
    }
    return $str;
}

/**
 * Validasi tanggal YYYY-MM-DD.
 */
function parse_date_iso($value, $fieldLabel) {
    $str = trim((string)$value);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' harus menggunakan format tanggal YYYY-MM-DD.'
        ), 422);
    }
    $parts = explode('-', $str);
    if (!checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0])) {
        send_json(array(
            'success' => false,
            'message' => $fieldLabel . ' bukan tanggal yang valid.'
        ), 422);
    }
    return $str;
}

/**
 * Format Rupiah untuk backend (PDF / laporan teks).
 */
function format_rupiah($amount, $forceDecimals = null) {
    $num = (float)$amount;
    $isNeg = $num < 0;
    $abs = abs($num);

    if ($forceDecimals === null) {
        $rounded = round($abs, 2);
        $hasDecimals = abs($rounded - round($rounded)) > 0.001;
        $decimals = $hasDecimals ? 2 : 0;
    } else {
        $decimals = (int)$forceDecimals;
    }

    $formatted = number_format($abs, $decimals, ',', '.');
    return ($isNeg ? '-' : '') . 'Rp' . $formatted;
}

/**
 * Format tanggal Indonesia: 8 Juli 2026
 */
function format_tanggal_id($dateIso) {
    $bulan = array(
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
    );
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string)$dateIso, $m)) {
        return (string)$dateIso;
    }
    $b = isset($bulan[(int)$m[2]]) ? $bulan[(int)$m[2]] : $m[2];
    return (int)$m[3] . ' ' . $b . ' ' . $m[1];
}

/**
 * Menangani error method HTTP & preflight.
 */
function require_methods($allowed) {
    $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
    if ($method === 'OPTIONS') {
        header('Access-Control-Allow-Methods: ' . implode(', ', $allowed) . ', OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type');
        http_response_code(204);
        exit;
    }
    if (!in_array($method, $allowed, true)) {
        send_json(array(
            'success' => false,
            'message' => 'Metode HTTP ' . $method . ' tidak diizinkan.'
        ), 405);
    }
    return $method;
}
