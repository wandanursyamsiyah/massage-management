<?php
$cfg = require __DIR__ . '/config.php';
foreach (['host' => 'DB_HOST', 'port' => 'DB_PORT', 'name' => 'DB_NAME', 'user' => 'DB_USER', 'pass' => 'DB_PASS'] as $k => $env) {
    if (getenv($env) !== false) $cfg['db_' . $k] = getenv($env);
}
date_default_timezone_set($cfg['timezone'] ?? 'Asia/Jakarta');

function cfg($k, $d = null) { global $cfg; return isset($cfg[$k]) ? $cfg[$k] : $d; }

function db() {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', cfg('db_host'), (int) cfg('db_port', 3306), cfg('db_name'));
        $pdo = new PDO($dsn, cfg('db_user'), cfg('db_pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+07:00'");
    }
    return $pdo;
}

function is_https() {
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
}

function security_headers() {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'");
}

session_set_save_handler(
        function () { return true; },
        function () { return true; },
        function ($id) {
            $st = db()->prepare('SELECT data FROM sessions WHERE id = ? AND updated_at > ?');
            $st->execute([$id, time() - 28800]);
            $d = $st->fetchColumn();
            return $d === false ? '' : (string) $d;
        },
        function ($id, $data) {
            $st = db()->prepare('REPLACE INTO sessions (id, data, updated_at) VALUES (?, ?, ?)');
            return $st->execute([$id, $data, time()]);
        },
        function ($id) {
            $st = db()->prepare('DELETE FROM sessions WHERE id = ?');
            return $st->execute([$id]);
        },
        function ($max) {
            $st = db()->prepare('DELETE FROM sessions WHERE updated_at < ?');
            return $st->execute([time() - $max]);
        }
    );
    register_shutdown_function('session_write_close');

function start_session() {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '28800');
    session_name('terapis_sid');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
    // sesi berlaku maksimal 8 jam sejak login
    if (isset($_SESSION['login_at']) && time() - $_SESSION['login_at'] > 28800) { $_SESSION = []; session_destroy(); session_start(); }
}

function json_out($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function body() {
    $ct = isset($_SERVER['CONTENT_TYPE']) ? $_SERVER['CONTENT_TYPE'] : '';
    if (stripos($ct, 'application/json') !== 0) json_out(['error' => 'Format permintaan tidak didukung.'], 415);
    $d = json_decode(file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}

function me() { return isset($_SESSION['uid']) ? $_SESSION : null; }

function require_role(array $roles) {
    $u = me();
    if (!$u) json_out(['error' => 'Belum masuk.'], 401);
    if (!in_array($u['role'], $roles, true)) json_out(['error' => 'Tidak punya akses.'], 403);
    return $u;
}

function require_csrf() {
    $t = isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? $_SERVER['HTTP_X_CSRF_TOKEN'] : '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) json_out(['error' => 'Sesi tidak valid. Muat ulang halaman.'], 403);
}

function audit($action, $entity, $id = null, $detail = null) {
    $st = db()->prepare('INSERT INTO audit_log (user_id, action, entity, entity_id, detail) VALUES (?,?,?,?,?)');
    $st->execute([isset($_SESSION['uid']) ? $_SESSION['uid'] : null, $action, $entity, $id, $detail === null ? null : json_encode($detail, JSON_UNESCAPED_UNICODE)]);
}

// ---- pembantu umum (tahap jadwal & absensi)
function valid_date($s) { $d = DateTime::createFromFormat('Y-m-d', (string) $s); return $d && $d->format('Y-m-d') === (string) $s; }
function valid_month($s) { return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $s); }
function setting($k, $default = null) {
    $st = db()->prepare('SELECT v FROM settings WHERE k = ?');
    $st->execute([$k]);
    $v = $st->fetchColumn();
    return $v === false ? $default : $v;
}
function current_therapist() {
    $u = require_role(['terapis']);
    $st = db()->prepare('SELECT t.id, t.code, u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE t.user_id = ? AND u.active = 1');
    $st->execute([$u['uid']]);
    $t = $st->fetch();
    if (!$t) json_out(['error' => 'Profil terapis tidak ditemukan.'], 404);
    return $t;
}
function hm($t) { return $t === null ? null : substr((string) $t, 0, 5); }

// ---- migrasi otomatis untuk instalasi lama (aman dijalankan berulang)
function column_exists($t, $c) {
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?');
    $st->execute([$t, $c]);
    return (int) $st->fetchColumn() > 0;
}
function index_exists($t, $i) {
    $st = db()->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?');
    $st->execute([$t, $i]);
    return (int) $st->fetchColumn() > 0;
}
function run_migrations() {
    static $done = false;
    if ($done) return;
    $done = true;
    try { $v = (int) setting('schema_version', '1'); } catch (Throwable $e) { return; } // belum setup
    if ($v >= 2) return;
    $pdo = db();
    $add = function ($t, $c, $ddl) use ($pdo) { if (!column_exists($t, $c)) $pdo->exec("ALTER TABLE $t ADD COLUMN $c $ddl"); };
    $pdo->exec("ALTER TABLE leave_requests MODIFY status ENUM('menunggu','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu'");
    $add('leave_requests', 'decision_note', 'VARCHAR(255) NULL');
    $pdo->exec("ALTER TABLE shift_swaps MODIFY status ENUM('menunggu_terapis','menunggu_supervisor','disetujui','ditolak','dibatalkan') NOT NULL DEFAULT 'menunggu_terapis'");
    foreach (['requester_shift_id' => 'INT UNSIGNED NULL', 'target_shift_id' => 'INT UNSIGNED NULL', 'target_decided_at' => 'DATETIME NULL', 'decided_by' => 'INT UNSIGNED NULL', 'decided_at' => 'DATETIME NULL', 'decision_note' => 'VARCHAR(255) NULL'] as $c => $d) $add('shift_swaps', $c, $d);
    foreach (['kind' => "ENUM('sakit','lainnya') NOT NULL DEFAULT 'lainnya'", 'decided_by' => 'INT UNSIGNED NULL', 'decided_at' => 'DATETIME NULL', 'result_status' => "ENUM('sakit','cuti','unpaid') NULL", 'decision_note' => 'VARCHAR(255) NULL'] as $c => $d) $add('absence_explanations', $c, $d);
    if (!index_exists('absence_explanations', 'uq_exp')) $pdo->exec('ALTER TABLE absence_explanations ADD UNIQUE KEY uq_exp (attendance_id)');
    $pdo->exec("INSERT INTO settings (k, v) VALUES ('schema_version', '2') ON DUPLICATE KEY UPDATE v = '2'");
}

// ---- unggah berkas (surat dokter): jpg/png/pdf, maks 2 MB, disimpan di app/uploads (tertutup)
function save_upload($field, $prefix) {
    if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES[$field];
    if ($f['error'] !== UPLOAD_ERR_OK) json_out(['error' => 'Unggahan gagal. Coba berkas yang lebih kecil (maks. 2 MB).'], 422);
    if ($f['size'] > 2 * 1024 * 1024) json_out(['error' => 'Ukuran berkas maksimal 2 MB.'], 422);
    $head = (string) file_get_contents($f['tmp_name'], false, null, 0, 8);
    if (strncmp($head, '%PDF-', 5) === 0) $ext = 'pdf';
    elseif (strncmp($head, "\xFF\xD8\xFF", 3) === 0) $ext = 'jpg';
    elseif (strncmp($head, "\x89PNG\r\n\x1a\n", 8) === 0) $ext = 'png';
    else json_out(['error' => 'Berkas harus berformat PDF, JPG, atau PNG.'], 422);
    $dir = __DIR__ . '/uploads';
    if (!is_dir($dir)) { mkdir($dir, 0755, true); file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n"); }
    $name = $prefix . '_' . bin2hex(random_bytes(12)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) json_out(['error' => 'Berkas gagal disimpan. Coba lagi.'], 500);
    return $name;
}
function send_upload($name) {
    $path = __DIR__ . '/uploads/' . basename((string) $name);
    if (!$name || !is_file($path)) json_out(['error' => 'Berkas tidak ditemukan.'], 404);
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    $types = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png'];
    header('Content-Type: ' . (isset($types[$ext]) ? $types[$ext] : 'application/octet-stream'));
    header('Content-Disposition: inline; filename="dokumen.' . $ext . '"');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: private, no-store');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}
