<?php
function validate_shift(array $b) {
    $name = isset($b['name']) ? trim((string) $b['name']) : '';
    $s = isset($b['start_time']) ? (string) $b['start_time'] : '';
    $e = isset($b['end_time']) ? (string) $b['end_time'] : '';
    $err = [];
    if (ulen($name) < 1 || ulen($name) > 40) $err[] = 'Nama shift 1-40 karakter.';
    $re = '/^([01]\d|2[0-3]):[0-5]\d$/';
    if (!preg_match($re, $s) || !preg_match($re, $e)) $err[] = 'Jam harus berformat JJ:MM.';
    elseif ($s === $e) $err[] = 'Jam mulai dan selesai tidak boleh sama.';
    if ($err) json_out(['error' => implode(' ', $err)], 422);
    return [$name, $s, $e];
}

function shifts_list() {
    require_role(['supervisor']);
    $rows = db()->query('SELECT id, name, start_time, end_time, active FROM shifts ORDER BY start_time, name')->fetchAll();
    foreach ($rows as &$r) { $r['start_time'] = hm($r['start_time']); $r['end_time'] = hm($r['end_time']); $r['active'] = (int) $r['active']; }
    json_out(['items' => $rows]);
}

function shifts_create() {
    require_role(['supervisor']); require_csrf();
    list($name, $s, $e) = validate_shift(body());
    try { db()->prepare('INSERT INTO shifts (name, start_time, end_time) VALUES (?,?,?)')->execute([$name, $s, $e]); }
    catch (PDOException $ex) { if ($ex->getCode() === '23000') json_out(['error' => 'Nama shift sudah ada.'], 409); throw $ex; }
    $id = (int) db()->lastInsertId();
    audit('create', 'shift', $id, ['name' => $name]);
    json_out(['id' => $id], 201);
}

function shifts_update($id) {
    require_role(['supervisor']); require_csrf();
    $st = db()->prepare('SELECT name, start_time, end_time, active FROM shifts WHERE id = ?');
    $st->execute([$id]);
    $cur = $st->fetch();
    if (!$cur) json_out(['error' => 'Shift tidak ditemukan.'], 404);
    $b = array_merge(['name' => $cur['name'], 'start_time' => hm($cur['start_time']), 'end_time' => hm($cur['end_time'])], body());
    list($name, $s, $e) = validate_shift($b);
    $active = array_key_exists('active', $b) ? ($b['active'] ? 1 : 0) : (int) $cur['active'];
    try { db()->prepare('UPDATE shifts SET name = ?, start_time = ?, end_time = ?, active = ? WHERE id = ?')->execute([$name, $s, $e, $active, $id]); }
    catch (PDOException $ex) { if ($ex->getCode() === '23000') json_out(['error' => 'Nama shift sudah ada.'], 409); throw $ex; }
    audit('update', 'shift', $id, ['name' => $name, 'active' => $active]);
    json_out(['ok' => true]);
}

function week_dates($start) {
    $d = new DateTime($start); $out = [];
    for ($i = 0; $i < 7; $i++) { $out[] = $d->format('Y-m-d'); $d->modify('+1 day'); }
    return $out;
}

function schedule_get() {
    require_role(['supervisor']);
    $start = isset($_GET['start']) ? $_GET['start'] : date('Y-m-d', strtotime('monday this week'));
    if (!valid_date($start)) json_out(['error' => 'Tanggal tidak valid.'], 422);
    $days = week_dates($start);
    $ths = db()->query('SELECT t.id, t.code, u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE u.active = 1 ORDER BY u.name')->fetchAll();
    $st = db()->prepare('SELECT therapist_id, work_date, shift_id FROM schedules WHERE work_date BETWEEN ? AND ? AND shift_id IS NOT NULL');
    $st->execute([$days[0], $days[6]]);
    $cells = [];
    foreach ($st->fetchAll() as $r) $cells[$r['therapist_id'] . '|' . $r['work_date']] = (int) $r['shift_id'];
    $shifts = db()->query('SELECT id, name, start_time, end_time, active FROM shifts ORDER BY start_time')->fetchAll();
    foreach ($shifts as &$s) { $s['start_time'] = hm($s['start_time']); $s['end_time'] = hm($s['end_time']); $s['active'] = (int) $s['active']; }
    json_out(['start' => $days[0], 'days' => $days, 'today' => date('Y-m-d'), 'therapists' => $ths, 'shifts' => $shifts, 'cells' => (object) $cells]);
}

function schedule_put() {
    $u = require_role(['supervisor']); require_csrf();
    $b = body();
    $entries = isset($b['entries']) && is_array($b['entries']) ? $b['entries'] : [];
    if (!$entries) json_out(['error' => 'Tidak ada perubahan.'], 422);
    if (count($entries) > 700) json_out(['error' => 'Terlalu banyak perubahan sekaligus.'], 422);
    $today = date('Y-m-d');
    $thOk = array_map('intval', db()->query('SELECT t.id FROM therapists t JOIN users u ON u.id = t.user_id WHERE u.active = 1')->fetchAll(PDO::FETCH_COLUMN));
    $shOk = array_map('intval', db()->query('SELECT id FROM shifts WHERE active = 1')->fetchAll(PDO::FETCH_COLUMN));
    $pdo = db();
    $pdo->beginTransaction();
    $n = 0;
    foreach ($entries as $e) {
        $tid = isset($e['therapist_id']) ? (int) $e['therapist_id'] : 0;
        $date = isset($e['date']) ? (string) $e['date'] : '';
        $sid = isset($e['shift_id']) && $e['shift_id'] !== null && $e['shift_id'] !== '' ? (int) $e['shift_id'] : null;
        if (!in_array($tid, $thOk, true) || !valid_date($date)) { $pdo->rollBack(); json_out(['error' => 'Data jadwal tidak valid.'], 422); }
        if ($sid !== null && !in_array($sid, $shOk, true)) { $pdo->rollBack(); json_out(['error' => 'Shift tidak valid atau sudah nonaktif.'], 422); }
        if ($date < $today) { $pdo->rollBack(); json_out(['error' => 'Jadwal tanggal yang sudah lewat tidak bisa diubah. Gunakan Koreksi absensi.'], 422); }
        $a = attendance_for($tid, $date);
        if ($a && ($a['check_in'] !== null || $a['status'] !== 'belum')) { $pdo->rollBack(); json_out(['error' => 'Ada absensi yang sudah tercatat pada ' . $date . '; jadwalnya tidak bisa diubah.'], 409); }
        if ($sid === null) $pdo->prepare('DELETE FROM schedules WHERE therapist_id = ? AND work_date = ?')->execute([$tid, $date]);
        else $pdo->prepare('INSERT INTO schedules (therapist_id, work_date, shift_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id)')->execute([$tid, $date, $sid]);
        $n++;
    }
    audit('update', 'schedule', null, ['changes' => $n]);
    $pdo->commit();
    json_out(['saved' => $n]);
}

function schedule_mine() {
    $t = current_therapist();
    $from = isset($_GET['from']) ? $_GET['from'] : date('Y-m-d');
    $to = isset($_GET['to']) ? $_GET['to'] : date('Y-m-d', strtotime($from . ' +6 days'));
    if (!valid_date($from) || !valid_date($to) || $to < $from) json_out(['error' => 'Rentang tanggal tidak valid.'], 422);
    if ((strtotime($to) - strtotime($from)) / 86400 > 62) json_out(['error' => 'Rentang maksimal 62 hari.'], 422);
    $st = db()->prepare('SELECT sc.work_date, sh.name, sh.start_time, sh.end_time FROM schedules sc JOIN shifts sh ON sh.id = sc.shift_id WHERE sc.therapist_id = ? AND sc.work_date BETWEEN ? AND ? ORDER BY sc.work_date');
    $st->execute([$t['id'], $from, $to]);
    $map = [];
    foreach ($st->fetchAll() as $r) $map[$r['work_date']] = ['name' => $r['name'], 'start' => hm($r['start_time']), 'end' => hm($r['end_time'])];
    $days = [];
    for ($d = new DateTime($from); $d->format('Y-m-d') <= $to; $d->modify('+1 day')) {
        $ds = $d->format('Y-m-d');
        $days[] = ['date' => $ds, 'shift' => isset($map[$ds]) ? $map[$ds] : null];
    }
    json_out(['from' => $from, 'to' => $to, 'days' => $days]);
}
