<?php
function therapist_row_sql() {
    return 'SELECT t.id, t.code, u.username, u.name, t.phone, t.joined_on, u.active FROM therapists t JOIN users u ON u.id = t.user_id';
}

// panjang teks UTF-8 tanpa ekstensi mbstring
function ulen($s) { return (int) preg_match_all('/./su', $s); }

function validate_therapist(array $b, $creating) {
    $e = [];
    $name = isset($b['name']) ? trim((string) $b['name']) : '';
    if (ulen($name) < 2 || ulen($name) > 80) $e[] = 'Nama 2-80 karakter.';
    $phone = isset($b['phone']) ? trim((string) $b['phone']) : '';
    if ($phone !== '' && !preg_match('/^[0-9+ -]{6,20}$/', $phone)) $e[] = 'No. HP hanya angka, spasi, + dan -.';
    $joined = isset($b['joined_on']) ? trim((string) $b['joined_on']) : '';
    if ($joined !== '') {
        $d = DateTime::createFromFormat('Y-m-d', $joined);
        if (!$d || $d->format('Y-m-d') !== $joined) $e[] = 'Tanggal bergabung tidak valid.';
    }
    $pw = isset($b['password']) ? (string) $b['password'] : '';
    if ($creating || $pw !== '') { if (strlen($pw) < 8 || strlen($pw) > 200) $e[] = 'Password minimal 8 karakter.'; }
    $username = isset($b['username']) ? trim((string) $b['username']) : '';
    if ($creating && !preg_match('/^[a-zA-Z0-9._-]{3,32}$/', $username)) $e[] = 'Username 3-32 karakter: huruf, angka, titik, strip, garis bawah.';
    if ($e) json_out(['error' => implode(' ', $e)], 422);
    return [$name, $phone === '' ? null : $phone, $joined === '' ? null : $joined, $username, $pw];
}

function therapists_list() {
    require_role(['supervisor']);
    $rows = db()->query(therapist_row_sql() . ' ORDER BY u.active DESC, u.name')->fetchAll();
    foreach ($rows as &$r) $r['active'] = (int) $r['active'];
    json_out(['items' => $rows]);
}

function therapists_create() {
    require_role(['supervisor']); require_csrf();
    list($name, $phone, $joined, $username, $pw) = validate_therapist(body(), true);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO users (username, name, role, password_hash) VALUES (?,?, 'terapis', ?)")->execute([$username, $name, password_hash($pw, PASSWORD_DEFAULT)]);
        $uid = (int) $pdo->lastInsertId();
        $pdo->prepare('INSERT INTO therapists (user_id, phone, joined_on) VALUES (?,?,?)')->execute([$uid, $phone, $joined]);
        $tid = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE therapists SET code = ? WHERE id = ?')->execute([sprintf('T%02d', $tid), $tid]);
        audit('create', 'therapist', $tid, ['username' => $username]);
        $pdo->commit();
    } catch (PDOException $ex) {
        $pdo->rollBack();
        if ($ex->getCode() === '23000') json_out(['error' => 'Username sudah dipakai.'], 409);
        throw $ex;
    }
    json_out(['id' => $tid], 201);
}

function therapists_update($id) {
    require_role(['supervisor']); require_csrf();
    $st = db()->prepare('SELECT t.user_id, u.name, t.phone, t.joined_on FROM therapists t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([$id]);
    $cur = $st->fetch();
    if (!$cur) json_out(['error' => 'Terapis tidak ditemukan.'], 404);
    $uid = $cur['user_id'];
    // bidang yang tidak dikirim tetap memakai nilai yang sekarang
    $b = array_merge(['name' => $cur['name'], 'phone' => $cur['phone'], 'joined_on' => $cur['joined_on']], body());
    foreach (['phone', 'joined_on'] as $k) if ($b[$k] === null) $b[$k] = '';
    list($name, $phone, $joined, , $pw) = validate_therapist($b, false);
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE users SET name = ? WHERE id = ?')->execute([$name, $uid]);
    $pdo->prepare('UPDATE therapists SET phone = ?, joined_on = ? WHERE id = ?')->execute([$phone, $joined, $id]);
    if ($pw !== '') $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pw, PASSWORD_DEFAULT), $uid]);
    if (array_key_exists('active', $b)) $pdo->prepare('UPDATE users SET active = ? WHERE id = ?')->execute([$b['active'] ? 1 : 0, $uid]);
    audit('update', 'therapist', $id, ['password_changed' => $pw !== '', 'active' => array_key_exists('active', $b) ? (bool) $b['active'] : null]);
    $pdo->commit();
    json_out(['ok' => true]);
}
