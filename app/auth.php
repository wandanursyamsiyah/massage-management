<?php
const HOME = ['terapis' => '/terapis', 'supervisor' => '/supervisor', 'admin' => '/admin'];

function handle_login() {
    $b = body();
    $username = isset($b['username']) && is_string($b['username']) ? trim($b['username']) : '';
    $password = isset($b['password']) && is_string($b['password']) ? $b['password'] : '';
    if ($username === '' || $password === '' || strlen($username) > 64 || strlen($password) > 200) json_out(['error' => 'Isi username dan password.'], 400);

    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    $key = strtolower($username);
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND username = ? AND at > (NOW() - INTERVAL 15 MINUTE)');
    $st->execute([$ip, $key]);
    if ((int) $st->fetchColumn() >= 10) json_out(['error' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.'], 429);

    $st = db()->prepare('SELECT id, username, name, role, password_hash, active FROM users WHERE username = ? LIMIT 1');
    $st->execute([$username]);
    $u = $st->fetch();
    // hash palsu agar waktu respons sama untuk username yang tidak ada
    $hash = $u ? $u['password_hash'] : '$2y$10$MS2uTwarQJ4Kj9OdD3PMtuHeqQbqKGsqE807teIDDvK8Y6PYJH61W';
    $ok = password_verify($password, $hash);
    if (!$u || !$ok || !(int) $u['active'] || !isset(HOME[$u['role']])) {
        db()->prepare('INSERT INTO login_attempts (ip, username) VALUES (?,?)')->execute([$ip, $key]);
        db()->exec('DELETE FROM login_attempts WHERE at < (NOW() - INTERVAL 1 DAY)');
        json_out(['error' => 'Username atau password salah.'], 401);
    }
    db()->prepare('DELETE FROM login_attempts WHERE ip = ? AND username = ?')->execute([$ip, $key]);
    session_regenerate_id(true);
    $_SESSION = ['uid' => (int) $u['id'], 'username' => $u['username'], 'name' => $u['name'], 'role' => $u['role'], 'login_at' => time(), 'csrf' => bin2hex(random_bytes(24))];
    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
    }
    json_out(['role' => $u['role'], 'redirect' => HOME[$u['role']]]);
}

function handle_logout() {
    require_csrf();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Lax']);
    }
    session_destroy();
    json_out(['ok' => true]);
}

function handle_me() {
    $u = me();
    if (!$u) json_out(['error' => 'Belum masuk.'], 401);
    json_out(['username' => $u['username'], 'name' => $u['name'], 'role' => $u['role'], 'csrf' => $u['csrf']]);
}

function serve_view($file) {
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    readfile(__DIR__ . '/../views/' . $file);
    exit;
}

function redirect($to) { header('Location: ' . $to, true, 302); exit; }

function serve_role_page($role) {
    $u = me();
    if (!$u || !isset(HOME[$u['role']])) redirect('/login');
    if ($u['role'] !== $role) redirect(HOME[$u['role']]);
    serve_view($role . '.html');
}
