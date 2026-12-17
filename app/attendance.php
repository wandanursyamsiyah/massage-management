<?php
// ---- aturan dasar
// Check-in dibuka 120 menit sebelum shift mulai dan ditutup saat shift selesai.
// Terlambat bila check-in melewati jam mulai shift (dibulatkan ke atas, per menit).
const CHECKIN_OPENS_MIN = 120;
const CORRECTION_LOCK_DAYS = 5;

function shift_bounds($date, $start, $end) {
    $s = new DateTime($date . ' ' . $start);
    $e = new DateTime($date . ' ' . $end);
    if ($e <= $s) $e->modify('+1 day'); // shift lewat tengah malam
    return [$s, $e];
}

function schedule_for($tid, $date) {
    $st = db()->prepare('SELECT sc.shift_id, sh.name, sh.start_time, sh.end_time FROM schedules sc JOIN shifts sh ON sh.id = sc.shift_id WHERE sc.therapist_id = ? AND sc.work_date = ? AND sc.shift_id IS NOT NULL');
    $st->execute([$tid, $date]);
    return $st->fetch() ?: null;
}

function attendance_for($tid, $date, $lock = false) {
    $st = db()->prepare('SELECT * FROM attendance WHERE therapist_id = ? AND work_date = ?' . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$tid, $date]);
    return $st->fetch() ?: null;
}

function explain_window_hours() {
    static $h = null;
    if ($h === null) $h = max(1, (int) setting('explain_window_hours', 24));
    return $h;
}

function explanation_for($tid, $date) {
    $st = db()->prepare('SELECT e.status FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id WHERE a.therapist_id = ? AND a.work_date = ? LIMIT 1');
    $st->execute([$tid, $date]);
    $v = $st->fetchColumn();
    return $v === false ? null : $v;
}

// Status yang ditampilkan: gabungan jadwal + catatan absensi + keterangan + waktu sekarang.
// Shift sudah selesai tanpa check-in: "tidak_hadir" selama masih dalam batas keterangan (bawaan 24 jam
// setelah shift selesai) atau ada keterangan yang menunggu keputusan; lewat batas -> "unpaid" (otomatis).
function effective_status($sched, $att, $date, DateTime $now, $exp = null) {
    if ($att && in_array($att['status'], ['cuti', 'sakit', 'unpaid'], true)) return $att['status'];
    if ($att && ($att['check_in'] !== null || in_array($att['status'], ['hadir', 'terlambat'], true))) return $att['status'];
    if (!$sched) return 'libur';
    $today = $now->format('Y-m-d');
    if ($date > $today) return 'terjadwal';
    list(, $e) = shift_bounds($date, $sched['start_time'], $sched['end_time']);
    if ($now <= $e) return 'belum';
    if ($exp === 'menunggu') return 'tidak_hadir';
    $deadline = (clone $e)->modify('+' . explain_window_hours() . ' hours');
    return $now > $deadline ? 'unpaid' : 'tidak_hadir';
}

function explain_deadline($date, $sched) {
    list(, $e) = shift_bounds($date, $sched['start_time'], $sched['end_time']);
    return (clone $e)->modify('+' . explain_window_hours() . ' hours');
}

// Koreksi ditutup (gajian - 5 hari). Gajian = tanggal `payday` pada bulan SETELAH bulan tanggal kerja.
function correction_lock($date) {
    $payday = max(1, min(28, (int) setting('payday', 25)));
    $m = new DateTime(substr($date, 0, 7) . '-01');
    $m->modify('+1 month');
    $pay = new DateTime($m->format('Y-m-') . sprintf('%02d', $payday));
    $lockOn = (clone $pay)->modify('-' . CORRECTION_LOCK_DAYS . ' days');
    $today = (new DateTime())->format('Y-m-d');
    return ['locked' => $today > $lockOn->format('Y-m-d'), 'lock_on' => $lockOn->format('Y-m-d'), 'payday' => $pay->format('Y-m-d')];
}

function iso($dt) { return $dt->format('Y-m-d\TH:i:sP'); }

// ---------------- terapis
function api_today() {
    $t = current_therapist();
    $now = new DateTime();
    $date = $now->format('Y-m-d');
    $s = schedule_for($t['id'], $date);
    $a = attendance_for($t['id'], $date);
    $state = 'libur'; $sched = null;
    if ($s) {
        list($st, $en) = shift_bounds($date, $s['start_time'], $s['end_time']);
        $opens = (clone $st)->modify('-' . CHECKIN_OPENS_MIN . ' minutes');
        $sched = ['name' => $s['name'], 'start' => hm($s['start_time']), 'end' => hm($s['end_time']), 'start_at' => iso($st), 'end_at' => iso($en), 'opens' => $opens->format('H:i')];
        if ($a && $a['check_out'] !== null) $state = 'selesai';
        elseif ($a && $a['check_in'] !== null) $state = 'masuk';
        elseif ($a && in_array($a['status'], ['cuti', 'sakit', 'unpaid'], true)) $state = 'tercatat';
        elseif ($now > $en) $state = 'lewat';
        elseif ($now < $opens) $state = 'belum_buka';
        else $state = 'siap';
    }
    json_out(['now' => iso($now), 'date' => $date, 'schedule' => $sched, 'state' => $state, 'status' => effective_status($s, $a, $date, $now, $s ? explanation_for($t['id'], $date) : null),
        'attendance' => $a ? ['check_in' => $a['check_in'] ? substr($a['check_in'], 11, 5) : null, 'check_out' => $a['check_out'] ? substr($a['check_out'], 11, 5) : null, 'late_minutes' => (int) $a['late_minutes'], 'status' => $a['status']] : null]);
}

function api_checkin() {
    $t = current_therapist(); require_csrf();
    $now = new DateTime();
    $date = $now->format('Y-m-d');
    $s = schedule_for($t['id'], $date);
    if (!$s) json_out(['error' => 'Hari ini tidak ada jadwal shift untukmu.'], 409);
    $a0 = attendance_for($t['id'], $date);
    if ($a0 && in_array($a0['status'], ['cuti', 'sakit', 'unpaid'], true)) json_out(['error' => 'Hari ini sudah tercatat sebagai ' . $a0['status'] . ', tidak perlu check-in.'], 409);
    list($st, $en) = shift_bounds($date, $s['start_time'], $s['end_time']);
    $opens = (clone $st)->modify('-' . CHECKIN_OPENS_MIN . ' minutes');
    if ($now < $opens) json_out(['error' => 'Check-in dibuka mulai ' . $opens->format('H:i') . '.'], 409);
    if ($now > $en) json_out(['error' => 'Shift hari ini sudah selesai. Hubungi supervisor untuk koreksi.'], 409);
    $diff = $now->getTimestamp() - $st->getTimestamp();
    $late = $diff > 0 ? (int) ceil($diff / 60) : 0;
    $status = $late > 0 ? 'terlambat' : 'hadir';
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $a = attendance_for($t['id'], $date, true);
        if ($a && $a['check_in'] !== null) { $pdo->rollBack(); json_out(['error' => 'Kamu sudah check-in hari ini.'], 409); }
        if ($a && in_array($a['status'], ['cuti', 'sakit', 'unpaid'], true)) { $pdo->rollBack(); json_out(['error' => 'Hari ini sudah tercatat sebagai ' . $a['status'] . '.'], 409); }
        $ts = $now->format('Y-m-d H:i:s');
        if ($a) $pdo->prepare('UPDATE attendance SET shift_id = ?, check_in = ?, status = ?, late_minutes = ? WHERE id = ?')->execute([$s['shift_id'], $ts, $status, $late, $a['id']]);
        else $pdo->prepare('INSERT INTO attendance (therapist_id, work_date, shift_id, check_in, status, late_minutes) VALUES (?,?,?,?,?,?)')->execute([$t['id'], $date, $s['shift_id'], $ts, $status, $late]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') json_out(['error' => 'Kamu sudah check-in hari ini.'], 409);
        throw $e;
    }
    json_out(['status' => $status, 'late_minutes' => $late, 'check_in' => $now->format('H:i')]);
}

function api_checkout() {
    $t = current_therapist(); require_csrf();
    $now = new DateTime();
    $date = $now->format('Y-m-d');
    $pdo = db();
    $pdo->beginTransaction();
    $a = attendance_for($t['id'], $date, true);
    if (!$a || $a['check_in'] === null) { $pdo->rollBack(); json_out(['error' => 'Kamu belum check-in hari ini.'], 409); }
    if ($a['check_out'] !== null) { $pdo->rollBack(); json_out(['error' => 'Kamu sudah check-out hari ini.'], 409); }
    $pdo->prepare('UPDATE attendance SET check_out = ? WHERE id = ?')->execute([$now->format('Y-m-d H:i:s'), $a['id']]);
    $pdo->commit();
    json_out(['check_out' => $now->format('H:i')]);
}

// status harian satu bulan untuk beberapa terapis (sampai hari ini)
function month_status($month, array $tids) {
    $ids = implode(',', array_map('intval', $tids));
    if ($ids === '') return [];
    $first = new DateTime($month . '-01');
    $last = (clone $first)->modify('last day of this month');
    $a = $first->format('Y-m-d'); $b = $last->format('Y-m-d');
    $sch = []; $att = [];
    foreach (db()->query("SELECT sc.therapist_id tid, sc.work_date d, sh.name, sh.start_time, sh.end_time, sc.shift_id FROM schedules sc JOIN shifts sh ON sh.id = sc.shift_id WHERE sc.shift_id IS NOT NULL AND sc.therapist_id IN ($ids) AND sc.work_date BETWEEN '$a' AND '$b'") as $r) $sch[$r['tid']][$r['d']] = $r;
    foreach (db()->query("SELECT * FROM attendance WHERE therapist_id IN ($ids) AND work_date BETWEEN '$a' AND '$b'") as $r) $att[$r['therapist_id']][$r['work_date']] = $r;
    $exp = [];
    foreach (db()->query("SELECT a.therapist_id tid, a.work_date d, e.status s FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id WHERE a.therapist_id IN ($ids) AND a.work_date BETWEEN '$a' AND '$b'") as $r) $exp[$r['tid']][$r['d']] = $r['s'];
    $now = new DateTime();
    $end = min($b, $now->format('Y-m-d'));
    $out = [];
    foreach ($tids as $tid) {
        $out[$tid] = [];
        for ($d = new DateTime($a); $d->format('Y-m-d') <= $end; $d->modify('+1 day')) {
            $ds = $d->format('Y-m-d');
            $s = isset($sch[$tid][$ds]) ? $sch[$tid][$ds] : null;
            $x = isset($att[$tid][$ds]) ? $att[$tid][$ds] : null;
            if (!$s && !$x) continue;
            $out[$tid][$ds] = ['date' => $ds, 'status' => effective_status($s, $x, $ds, $now, isset($exp[$tid][$ds]) ? $exp[$tid][$ds] : null), 'shift' => $s ? $s['name'] : null,
                'check_in' => $x && $x['check_in'] ? substr($x['check_in'], 11, 5) : null, 'check_out' => $x && $x['check_out'] ? substr($x['check_out'], 11, 5) : null,
                'late_minutes' => $x ? (int) $x['late_minutes'] : 0];
        }
    }
    return $out;
}

function count_statuses(array $days) {
    $c = ['hadir' => 0, 'terlambat' => 0, 'cuti_sakit' => 0, 'unpaid' => 0, 'tidak_hadir' => 0];
    foreach ($days as $d) {
        $k = $d['status'];
        if ($k === 'hadir') $c['hadir']++;
        elseif ($k === 'terlambat') $c['terlambat']++;
        elseif ($k === 'cuti' || $k === 'sakit') $c['cuti_sakit']++;
        elseif ($k === 'unpaid') $c['unpaid']++;
        elseif ($k === 'tidak_hadir') $c['tidak_hadir']++;
    }
    return $c;
}

function api_attendance_mine() {
    $t = current_therapist();
    $month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
    if (!valid_month($month)) json_out(['error' => 'Bulan tidak valid.'], 422);
    $days = array_values(month_status($month, [$t['id']])[$t['id']]);
    usort($days, function ($x, $y) { return strcmp($y['date'], $x['date']); });
    json_out(['month' => $month, 'summary' => count_statuses($days), 'days' => $days]);
}

// ---------------- supervisor
function api_monitor() {
    require_role(['supervisor']);
    $date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
    if (!valid_date($date)) json_out(['error' => 'Tanggal tidak valid.'], 422);
    $now = new DateTime();
    $rows = []; $sum = ['hadir' => 0, 'terlambat' => 0, 'belum' => 0, 'tidak_hadir' => 0, 'unpaid' => 0, 'cuti_sakit' => 0, 'libur' => 0];
    $ths = db()->query('SELECT t.id, t.code, u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE u.active = 1 ORDER BY u.name')->fetchAll();
    foreach ($ths as $t) {
        $s = schedule_for($t['id'], $date);
        $a = attendance_for($t['id'], $date);
        $st = effective_status($s, $a, $date, $now, $s ? explanation_for($t['id'], $date) : null);
        if ($st === 'hadir') $sum['hadir']++;
        elseif ($st === 'terlambat') { $sum['hadir']++; $sum['terlambat']++; }
        elseif ($st === 'belum') $sum['belum']++;
        elseif ($st === 'tidak_hadir') $sum['tidak_hadir']++;
        elseif ($st === 'unpaid') $sum['unpaid']++;
        elseif ($st === 'cuti' || $st === 'sakit') $sum['cuti_sakit']++;
        elseif ($st === 'libur') $sum['libur']++;
        $rows[] = ['therapist_id' => (int) $t['id'], 'code' => $t['code'], 'name' => $t['name'], 'shift' => $s ? $s['name'] : null, 'hours' => $s ? hm($s['start_time']) . ' – ' . hm($s['end_time']) : null,
            'check_in' => $a && $a['check_in'] ? substr($a['check_in'], 11, 5) : null, 'check_out' => $a && $a['check_out'] ? substr($a['check_out'], 11, 5) : null,
            'status' => $st, 'late_minutes' => $a ? (int) $a['late_minutes'] : 0, 'reason' => $a ? $a['correction_reason'] : null];
    }
    json_out(['date' => $date, 'today' => $now->format('Y-m-d'), 'rows' => $rows, 'summary' => $sum, 'lock' => correction_lock($date)]);
}

function api_monthly() {
    require_role(['supervisor']);
    $month = isset($_GET['month']) ? $_GET['month'] : date('Y-m');
    if (!valid_month($month)) json_out(['error' => 'Bulan tidak valid.'], 422);
    $ths = db()->query('SELECT t.id, t.code, u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE u.active = 1 ORDER BY u.name')->fetchAll();
    $m = month_status($month, array_column($ths, 'id'));
    $rows = [];
    foreach ($ths as $t) $rows[] = array_merge(['therapist_id' => (int) $t['id'], 'name' => $t['name'], 'code' => $t['code']], count_statuses($m[$t['id']]));
    json_out(['month' => $month, 'rows' => $rows]);
}

function api_correct() {
    $u = require_role(['supervisor']); require_csrf();
    $b = body();
    $tid = isset($b['therapist_id']) ? (int) $b['therapist_id'] : 0;
    $date = isset($b['date']) ? (string) $b['date'] : '';
    $status = isset($b['status']) ? (string) $b['status'] : '';
    $reason = isset($b['reason']) ? trim((string) $b['reason']) : '';
    if (!valid_date($date)) json_out(['error' => 'Tanggal tidak valid.'], 422);
    if (!in_array($status, ['hadir', 'terlambat', 'cuti', 'sakit', 'unpaid'], true)) json_out(['error' => 'Status koreksi tidak valid.'], 422);
    if (ulen($reason) < 3 || ulen($reason) > 255) json_out(['error' => 'Alasan koreksi wajib diisi (3-255 karakter).'], 422);
    if ($date > date('Y-m-d')) json_out(['error' => 'Tanggal yang belum terjadi tidak bisa dikoreksi.'], 422);
    $st = db()->prepare('SELECT t.id FROM therapists t JOIN users u ON u.id = t.user_id WHERE t.id = ? AND u.active = 1');
    $st->execute([$tid]);
    if (!$st->fetchColumn()) json_out(['error' => 'Terapis tidak ditemukan.'], 404);
    $L = correction_lock($date);
    if ($L['locked']) json_out(['error' => 'Koreksi untuk periode ini sudah ditutup sejak ' . $L['lock_on'] . ' (5 hari sebelum gajian).'], 403);
    $s = schedule_for($tid, $date);
    db()->prepare("INSERT INTO attendance (therapist_id, work_date, shift_id, status, late_minutes, corrected_by, correction_reason) VALUES (?,?,?,?,0,?,?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), late_minutes = IF(VALUES(status) = 'terlambat', late_minutes, 0), corrected_by = VALUES(corrected_by), correction_reason = VALUES(correction_reason), shift_id = COALESCE(shift_id, VALUES(shift_id))")
        ->execute([$tid, $date, $s ? $s['shift_id'] : null, $status, $u['uid'], $reason]);
    audit('correct', 'attendance', $tid, ['date' => $date, 'status' => $status, 'reason' => $reason]);
    json_out(['ok' => true]);
}
