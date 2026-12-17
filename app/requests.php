<?php
// ============ pembantu
function days_between($a, $b) { return (int) round((strtotime($b) - strtotime($a)) / 86400) + 1; }
function lt_status($lt) { return $lt['requires_doc'] ? 'sakit' : ($lt['deducts_quota'] ? 'cuti' : 'unpaid'); }
function annual_used($tid, $year) {
    $st = db()->prepare("SELECT COALESCE(SUM(DATEDIFF(lr.end_date, lr.start_date) + 1), 0) FROM leave_requests lr JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.therapist_id = ? AND lt.deducts_quota = 1 AND lr.status IN ('menunggu','disetujui') AND YEAR(lr.start_date) = ?");
    $st->execute([$tid, $year]);
    return (int) $st->fetchColumn();
}
function quota_of($tid) {
    $st = db()->prepare('SELECT annual_leave_quota FROM therapists WHERE id = ?');
    $st->execute([$tid]);
    return (int) $st->fetchColumn();
}
function therapist_name($tid) {
    $st = db()->prepare('SELECT u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE t.id = ?');
    $st->execute([$tid]);
    return (string) $st->fetchColumn();
}
function att_blocks($tid, $date) { // sudah ada absensi nyata pada tanggal itu?
    $a = attendance_for($tid, $date);
    return $a && ($a['check_in'] !== null || $a['status'] !== 'belum');
}
function upsert_att_status($tid, $date, $status, $uid, $reason) {
    $s = schedule_for($tid, $date);
    db()->prepare("INSERT INTO attendance (therapist_id, work_date, shift_id, status, late_minutes, corrected_by, correction_reason) VALUES (?,?,?,?,0,?,?)
        ON DUPLICATE KEY UPDATE status = VALUES(status), late_minutes = 0, corrected_by = VALUES(corrected_by), correction_reason = VALUES(correction_reason), shift_id = COALESCE(shift_id, VALUES(shift_id))")
        ->execute([$tid, $date, $s ? $s['shift_id'] : null, $status, $uid, $reason]);
}
function post_str($k, $max = 255) {
    $v = isset($_POST[$k]) ? trim((string) $_POST[$k]) : '';
    if ($v !== '' && preg_match('/^.{0,' . (int) $max . '}/su', $v, $m)) $v = $m[0];
    return $v;
}

// ============ CUTI
function api_leave_types() {
    $t = current_therapist();
    $rows = db()->query('SELECT id, name, advance_days, deducts_quota, requires_doc FROM leave_types ORDER BY id')->fetchAll();
    $quota = quota_of($t['id']); $used = annual_used($t['id'], (int) date('Y'));
    foreach ($rows as &$r) { $r['advance_days'] = (int) $r['advance_days']; $r['deducts_quota'] = (int) $r['deducts_quota']; $r['requires_doc'] = (int) $r['requires_doc']; }
    json_out(['types' => $rows, 'quota' => $quota, 'used' => $used, 'remaining' => max(0, $quota - $used), 'today' => date('Y-m-d')]);
}

function api_leave_create() {
    $t = current_therapist(); require_csrf();
    $typeId = isset($_POST['type_id']) ? (int) $_POST['type_id'] : 0;
    $start = post_str('start_date', 10); $end = post_str('end_date', 10); $reason = post_str('reason');
    $st = db()->prepare('SELECT * FROM leave_types WHERE id = ?'); $st->execute([$typeId]); $lt = $st->fetch();
    if (!$lt) json_out(['error' => 'Pilih jenis cuti.'], 422);
    if (!valid_date($start) || !valid_date($end) || $end < $start) json_out(['error' => 'Tanggal mulai dan selesai tidak valid.'], 422);
    $days = days_between($start, $end);
    if ($days > 31) json_out(['error' => 'Satu pengajuan maksimal 31 hari.'], 422);
    $today = date('Y-m-d');
    if ($lt['requires_doc']) {
        if ($start < date('Y-m-d', strtotime('-7 days'))) json_out(['error' => 'Cuti sakit hanya bisa diajukan untuk 7 hari terakhir sampai ke depan.'], 422);
    } else {
        $earliest = date('Y-m-d', strtotime("+{$lt['advance_days']} days"));
        if ($start < $earliest) json_out(['error' => $lt['name'] . ' harus diajukan minimal H-' . (int) $lt['advance_days'] . ' (paling cepat untuk tanggal ' . $earliest . ').'], 422);
    }
    $ov = db()->prepare("SELECT COUNT(*) FROM leave_requests WHERE therapist_id = ? AND status IN ('menunggu','disetujui') AND start_date <= ? AND end_date >= ?");
    $ov->execute([$t['id'], $end, $start]);
    if ((int) $ov->fetchColumn() > 0) json_out(['error' => 'Sudah ada pengajuan cuti yang bertumpuk dengan tanggal itu.'], 409);
    if ($lt['deducts_quota']) {
        $left = quota_of($t['id']) - annual_used($t['id'], (int) substr($start, 0, 4));
        if ($days > $left) json_out(['error' => 'Sisa jatah cuti tahun ini tinggal ' . max(0, $left) . ' hari, sedangkan pengajuanmu ' . $days . ' hari.'], 422);
    }
    $doc = save_upload('doc', 'cuti');
    if ($lt['requires_doc'] && !$doc) json_out(['error' => 'Surat dokter wajib dilampirkan untuk cuti sakit.'], 422);
    db()->prepare('INSERT INTO leave_requests (therapist_id, leave_type_id, start_date, end_date, reason, doc_path) VALUES (?,?,?,?,?,?)')->execute([$t['id'], $typeId, $start, $end, $reason === '' ? null : $reason, $doc]);
    $id = (int) db()->lastInsertId();
    audit('create', 'leave_request', $id, ['type' => $lt['name'], 'start' => $start, 'end' => $end]);
    json_out(['id' => $id], 201);
}

function api_leave_cancel($id) {
    $t = current_therapist(); require_csrf();
    $st = db()->prepare("UPDATE leave_requests SET status = 'dibatalkan' WHERE id = ? AND therapist_id = ? AND status = 'menunggu'");
    $st->execute([$id, $t['id']]);
    if (!$st->rowCount()) json_out(['error' => 'Pengajuan tidak ditemukan atau sudah diproses.'], 409);
    audit('cancel', 'leave_request', $id);
    json_out(['ok' => true]);
}

function api_leave_decide($id) {
    $u = require_role(['supervisor']); require_csrf();
    $b = body(); $approve = !empty($b['approve']); $note = isset($b['note']) ? trim((string) $b['note']) : '';
    if (ulen($note) > 255) json_out(['error' => 'Catatan maksimal 255 karakter.'], 422);
    $pdo = db(); $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT lr.*, lt.name tname, lt.requires_doc, lt.deducts_quota FROM leave_requests lr JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.id = ? FOR UPDATE');
    $st->execute([$id]); $r = $st->fetch();
    if (!$r) { $pdo->rollBack(); json_out(['error' => 'Pengajuan tidak ditemukan.'], 404); }
    if ($r['status'] !== 'menunggu') { $pdo->rollBack(); json_out(['error' => 'Pengajuan ini sudah diproses.'], 409); }
    $skipped = 0;
    if ($approve) {
        $status = lt_status($r);
        for ($d = new DateTime($r['start_date']); $d->format('Y-m-d') <= $r['end_date']; $d->modify('+1 day')) {
            $ds = $d->format('Y-m-d');
            if ($ds <= date('Y-m-d') && correction_lock($ds)['locked']) { $pdo->rollBack(); json_out(['error' => 'Tanggal ' . $ds . ' berada di periode yang sudah ditutup (5 hari sebelum gajian).'], 403); }
            $a = attendance_for($r['therapist_id'], $ds, true);
            if ($a && $a['check_in'] !== null) { $skipped++; continue; }
            upsert_att_status($r['therapist_id'], $ds, $status, $u['uid'], $r['tname'] . ' disetujui (#' . $id . ')');
        }
    }
    $pdo->prepare('UPDATE leave_requests SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')->execute([$approve ? 'disetujui' : 'ditolak', $u['uid'], $note === '' ? null : $note, $id]);
    audit($approve ? 'approve' : 'reject', 'leave_request', $id, ['skipped_days' => $skipped]);
    $pdo->commit();
    json_out(['ok' => true, 'skipped' => $skipped]);
}

// ============ TUKAR SHIFT
function upcoming_shifts($tid, $days = 30) {
    $from = date('Y-m-d', strtotime('+1 day')); $to = date('Y-m-d', strtotime("+$days days"));
    $st = db()->prepare('SELECT sc.work_date d, sc.shift_id, sh.name, sh.start_time, sh.end_time FROM schedules sc JOIN shifts sh ON sh.id = sc.shift_id WHERE sc.therapist_id = ? AND sc.shift_id IS NOT NULL AND sc.work_date BETWEEN ? AND ? ORDER BY sc.work_date');
    $st->execute([$tid, $from, $to]);
    $out = [];
    foreach ($st->fetchAll() as $r) $out[] = ['date' => $r['d'], 'shift_id' => (int) $r['shift_id'], 'name' => $r['name'], 'start' => hm($r['start_time']), 'end' => hm($r['end_time'])];
    return $out;
}

function api_swap_options() {
    $t = current_therapist();
    $ths = db()->prepare('SELECT t.id, t.code, u.name FROM therapists t JOIN users u ON u.id = t.user_id WHERE u.active = 1 AND t.id <> ? ORDER BY u.name');
    $ths->execute([$t['id']]);
    json_out(['mine' => upcoming_shifts($t['id']), 'therapists' => $ths->fetchAll()]);
}

function api_swap_target() {
    current_therapist();
    $tid = isset($_GET['therapist_id']) ? (int) $_GET['therapist_id'] : 0;
    json_out(['shifts' => upcoming_shifts($tid)]);
}

function api_swap_create() {
    $t = current_therapist(); require_csrf();
    $b = body();
    $ad = isset($b['requester_date']) ? (string) $b['requester_date'] : '';
    $bd = isset($b['target_date']) ? (string) $b['target_date'] : '';
    $tg = isset($b['target_id']) ? (int) $b['target_id'] : 0;
    $reason = isset($b['reason']) ? trim((string) $b['reason']) : '';
    if (!valid_date($ad) || !valid_date($bd)) json_out(['error' => 'Pilih tanggal shift yang akan ditukar.'], 422);
    if ($ad <= date('Y-m-d') || $bd <= date('Y-m-d')) json_out(['error' => 'Tukar shift hanya untuk tanggal mulai besok.'], 422);
    if (ulen($reason) > 255) json_out(['error' => 'Alasan maksimal 255 karakter.'], 422);
    $chk = db()->prepare('SELECT t.id FROM therapists t JOIN users u ON u.id = t.user_id WHERE t.id = ? AND u.active = 1');
    $chk->execute([$tg]);
    if (!$chk->fetchColumn() || $tg === (int) $t['id']) json_out(['error' => 'Pilih terapis tujuan yang valid.'], 422);
    $mine = schedule_for($t['id'], $ad); $theirs = schedule_for($tg, $bd);
    if (!$mine) json_out(['error' => 'Kamu tidak punya shift pada tanggal ' . $ad . '.'], 422);
    if (!$theirs) json_out(['error' => 'Terapis tujuan tidak punya shift pada tanggal ' . $bd . '.'], 422);
    if ($ad !== $bd) {
        if (schedule_for($tg, $ad)) json_out(['error' => 'Terapis tujuan sudah punya shift pada ' . $ad . '.'], 422);
        if (schedule_for($t['id'], $bd)) json_out(['error' => 'Kamu sudah punya shift pada ' . $bd . '.'], 422);
    } elseif ((int) $mine['shift_id'] === (int) $theirs['shift_id']) json_out(['error' => 'Shift kalian pada tanggal itu sama, tidak perlu ditukar.'], 422);
    if (att_blocks($t['id'], $ad) || att_blocks($tg, $bd)) json_out(['error' => 'Ada absensi yang sudah tercatat pada tanggal itu.'], 409);
    $dup = db()->prepare("SELECT COUNT(*) FROM shift_swaps WHERE requester_id = ? AND requester_date = ? AND status IN ('menunggu_terapis','menunggu_supervisor')");
    $dup->execute([$t['id'], $ad]);
    if ((int) $dup->fetchColumn() > 0) json_out(['error' => 'Shift itu sudah punya pengajuan tukar yang masih berjalan.'], 409);
    db()->prepare('INSERT INTO shift_swaps (requester_id, target_id, requester_date, target_date, requester_shift_id, target_shift_id, reason) VALUES (?,?,?,?,?,?,?)')
        ->execute([$t['id'], $tg, $ad, $bd, $mine['shift_id'], $theirs['shift_id'], $reason === '' ? null : $reason]);
    $id = (int) db()->lastInsertId();
    audit('create', 'shift_swap', $id, ['with' => $tg, 'a' => $ad, 'b' => $bd]);
    json_out(['id' => $id], 201);
}

function swap_row_sql() {
    return 'SELECT s.*, ur.name req_name, ut.name tgt_name, sa.name req_shift, sb.name tgt_shift FROM shift_swaps s
        JOIN therapists tr ON tr.id = s.requester_id JOIN users ur ON ur.id = tr.user_id
        JOIN therapists tt ON tt.id = s.target_id JOIN users ut ON ut.id = tt.user_id
        LEFT JOIN shifts sa ON sa.id = s.requester_shift_id LEFT JOIN shifts sb ON sb.id = s.target_shift_id';
}
function swap_out($r) {
    return ['id' => (int) $r['id'], 'requester' => $r['req_name'], 'target' => $r['tgt_name'], 'requester_date' => $r['requester_date'], 'target_date' => $r['target_date'],
        'requester_shift' => $r['req_shift'], 'target_shift' => $r['tgt_shift'], 'reason' => $r['reason'], 'status' => $r['status']];
}

function api_swap_incoming() {
    $t = current_therapist();
    $st = db()->prepare(swap_row_sql() . " WHERE s.target_id = ? AND s.status = 'menunggu_terapis' ORDER BY s.created_at");
    $st->execute([$t['id']]);
    json_out(['items' => array_map('swap_out', $st->fetchAll())]);
}

function api_swap_respond($id) {
    $t = current_therapist(); require_csrf();
    $accept = !empty(body()['accept']);
    $st = db()->prepare("UPDATE shift_swaps SET status = ?, target_decided_at = NOW() WHERE id = ? AND target_id = ? AND status = 'menunggu_terapis'");
    $st->execute([$accept ? 'menunggu_supervisor' : 'ditolak', $id, $t['id']]);
    if (!$st->rowCount()) json_out(['error' => 'Permintaan tidak ditemukan atau sudah diproses.'], 409);
    audit($accept ? 'accept' : 'reject', 'shift_swap', $id);
    json_out(['ok' => true]);
}

function api_swap_cancel($id) {
    $t = current_therapist(); require_csrf();
    $st = db()->prepare("UPDATE shift_swaps SET status = 'dibatalkan' WHERE id = ? AND requester_id = ? AND status IN ('menunggu_terapis','menunggu_supervisor')");
    $st->execute([$id, $t['id']]);
    if (!$st->rowCount()) json_out(['error' => 'Pengajuan tidak ditemukan atau sudah diproses.'], 409);
    audit('cancel', 'shift_swap', $id);
    json_out(['ok' => true]);
}

function api_swap_decide($id) {
    $u = require_role(['supervisor']); require_csrf();
    $b = body(); $approve = !empty($b['approve']); $note = isset($b['note']) ? trim((string) $b['note']) : '';
    if (ulen($note) > 255) json_out(['error' => 'Catatan maksimal 255 karakter.'], 422);
    $pdo = db(); $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT * FROM shift_swaps WHERE id = ? FOR UPDATE'); $st->execute([$id]); $s = $st->fetch();
    if (!$s) { $pdo->rollBack(); json_out(['error' => 'Pengajuan tidak ditemukan.'], 404); }
    if ($s['status'] !== 'menunggu_supervisor') { $pdo->rollBack(); json_out(['error' => 'Pengajuan ini belum disetujui terapis tujuan atau sudah diproses.'], 409); }
    if ($approve) {
        $A = $s['requester_date']; $B = $s['target_date']; $r = (int) $s['requester_id']; $g = (int) $s['target_id'];
        $mine = schedule_for($r, $A); $theirs = schedule_for($g, $B);
        if (!$mine || !$theirs || (int) $mine['shift_id'] !== (int) $s['requester_shift_id'] || (int) $theirs['shift_id'] !== (int) $s['target_shift_id']) { $pdo->rollBack(); json_out(['error' => 'Jadwal berubah sejak pengajuan dibuat. Minta terapis mengajukan ulang.'], 409); }
        if ($A !== $B && (schedule_for($g, $A) || schedule_for($r, $B))) { $pdo->rollBack(); json_out(['error' => 'Jadwal berubah sejak pengajuan dibuat. Minta terapis mengajukan ulang.'], 409); }
        if (att_blocks($r, $A) || att_blocks($g, $B) || ($A !== $B && (att_blocks($g, $A) || att_blocks($r, $B)))) { $pdo->rollBack(); json_out(['error' => 'Ada absensi yang sudah tercatat pada tanggal itu.'], 409); }
        $up = $pdo->prepare('INSERT INTO schedules (therapist_id, work_date, shift_id) VALUES (?,?,?) ON DUPLICATE KEY UPDATE shift_id = VALUES(shift_id)');
        if ($A === $B) { $up->execute([$r, $A, $theirs['shift_id']]); $up->execute([$g, $A, $mine['shift_id']]); }
        else {
            $pdo->prepare('DELETE FROM schedules WHERE therapist_id = ? AND work_date = ?')->execute([$r, $A]);
            $pdo->prepare('DELETE FROM schedules WHERE therapist_id = ? AND work_date = ?')->execute([$g, $B]);
            $up->execute([$g, $A, $mine['shift_id']]); $up->execute([$r, $B, $theirs['shift_id']]);
        }
    }
    $pdo->prepare('UPDATE shift_swaps SET status = ?, decided_by = ?, decided_at = NOW(), decision_note = ? WHERE id = ?')->execute([$approve ? 'disetujui' : 'ditolak', $u['uid'], $note === '' ? null : $note, $id]);
    audit($approve ? 'approve' : 'reject', 'shift_swap', $id);
    $pdo->commit();
    json_out(['ok' => true]);
}

// ============ KETERANGAN ABSEN
function open_absences($tid) {
    $now = new DateTime(); $out = [];
    for ($i = 0; $i <= 3; $i++) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $s = schedule_for($tid, $date);
        if (!$s) continue;
        $a = attendance_for($tid, $date);
        if (effective_status($s, $a, $date, $now, null) !== 'tidak_hadir' || explanation_for($tid, $date) !== null) continue;
        $dl = explain_deadline($date, $s);
        $out[] = ['date' => $date, 'shift' => $s['name'], 'hours' => hm($s['start_time']) . ' – ' . hm($s['end_time']), 'deadline' => $dl->format('Y-m-d H:i'), 'minutes_left' => max(0, (int) floor(($dl->getTimestamp() - $now->getTimestamp()) / 60))];
    }
    return $out;
}

function api_absence_open() {
    $t = current_therapist();
    json_out(['items' => open_absences($t['id']), 'window_hours' => explain_window_hours()]);
}

function api_absence_explain() {
    $t = current_therapist(); require_csrf();
    $date = post_str('date', 10); $kind = post_str('kind', 10); $note = post_str('note');
    if (!in_array($kind, ['sakit', 'lainnya'], true)) json_out(['error' => 'Pilih alasan.'], 422);
    $cand = null;
    foreach (open_absences($t['id']) as $c) if ($c['date'] === $date) $cand = $c;
    if (!$cand) json_out(['error' => 'Tanggal itu tidak bisa diberi keterangan (tidak ada absensi yang menunggu, sudah diisi, atau batas waktu lewat).'], 409);
    if ($kind === 'lainnya' && ulen($note) < 3) json_out(['error' => 'Tulis catatan singkat untuk alasan lainnya.'], 422);
    $doc = save_upload('doc', 'absen');
    if ($kind === 'sakit' && !$doc) json_out(['error' => 'Surat dokter wajib dilampirkan untuk alasan sakit.'], 422);
    $s = schedule_for($t['id'], $date);
    $pdo = db(); $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO attendance (therapist_id, work_date, shift_id, status) VALUES (?,?,?, 'belum') ON DUPLICATE KEY UPDATE shift_id = COALESCE(shift_id, VALUES(shift_id))")->execute([$t['id'], $date, $s['shift_id']]);
        $a = attendance_for($t['id'], $date, true);
        $pdo->prepare('INSERT INTO absence_explanations (attendance_id, reason, doc_path, deadline_at, kind) VALUES (?,?,?,?,?)')->execute([$a['id'], $note === '' ? null : $note, $doc, $cand['deadline'] . ':00', $kind]);
        $id = (int) $pdo->lastInsertId();
        audit('create', 'absence_explanation', $id, ['date' => $date, 'kind' => $kind]);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($e->getCode() === '23000') json_out(['error' => 'Keterangan untuk tanggal itu sudah dikirim.'], 409);
        throw $e;
    }
    json_out(['id' => $id], 201);
}

function api_absence_decide($id) {
    $u = require_role(['supervisor']); require_csrf();
    $b = body(); $accept = !empty($b['accept']); $note = isset($b['note']) ? trim((string) $b['note']) : '';
    $result = isset($b['result']) ? (string) $b['result'] : '';
    if (ulen($note) > 255) json_out(['error' => 'Catatan maksimal 255 karakter.'], 422);
    if ($accept && !in_array($result, ['sakit', 'cuti', 'unpaid'], true)) json_out(['error' => 'Pilih dicatat sebagai apa.'], 422);
    $pdo = db(); $pdo->beginTransaction();
    $st = $pdo->prepare('SELECT e.*, a.therapist_id, a.work_date FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id WHERE e.id = ? FOR UPDATE');
    $st->execute([$id]); $e = $st->fetch();
    if (!$e) { $pdo->rollBack(); json_out(['error' => 'Keterangan tidak ditemukan.'], 404); }
    if ($e['status'] !== 'menunggu') { $pdo->rollBack(); json_out(['error' => 'Keterangan ini sudah diproses.'], 409); }
    if (correction_lock($e['work_date'])['locked']) { $pdo->rollBack(); json_out(['error' => 'Periode tanggal ini sudah ditutup (5 hari sebelum gajian).'], 403); }
    $final = $accept ? $result : 'unpaid';
    upsert_att_status($e['therapist_id'], $e['work_date'], $final, $u['uid'], 'Keterangan absen ' . ($accept ? 'diterima' : 'ditolak') . ' (#' . $id . ')');
    $pdo->prepare('UPDATE absence_explanations SET status = ?, decided_by = ?, decided_at = NOW(), result_status = ?, decision_note = ? WHERE id = ?')->execute([$accept ? 'diterima' : 'ditolak', $u['uid'], $final, $note === '' ? null : $note, $id]);
    audit($accept ? 'accept' : 'reject', 'absence_explanation', $id, ['result' => $final]);
    $pdo->commit();
    json_out(['ok' => true]);
}

// ============ riwayat terapis, persetujuan supervisor, berkas
function api_requests_mine() {
    $t = current_therapist(); $items = [];
    $st = db()->prepare('SELECT lr.id, lr.start_date, lr.end_date, lr.status, lr.created_at, lr.doc_path, lt.name FROM leave_requests lr JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.therapist_id = ? ORDER BY lr.created_at DESC LIMIT 40');
    $st->execute([$t['id']]);
    foreach ($st->fetchAll() as $r) $items[] = ['type' => 'cuti', 'id' => (int) $r['id'], 'title' => $r['name'], 'detail' => $r['start_date'] . ($r['end_date'] !== $r['start_date'] ? ' s/d ' . $r['end_date'] : ''), 'status' => $r['status'], 'cancellable' => $r['status'] === 'menunggu', 'doc' => $r['doc_path'] ? '/api/files/leave/' . $r['id'] : null, 'at' => $r['created_at']];
    $st = db()->prepare(swap_row_sql() . ' WHERE s.requester_id = ? OR s.target_id = ? ORDER BY s.created_at DESC LIMIT 40');
    $st->execute([$t['id'], $t['id']]);
    foreach ($st->fetchAll() as $r) {
        $mineReq = (int) $r['requester_id'] === (int) $t['id'];
        if (!$mineReq && $r['status'] === 'menunggu_terapis') continue; // tampil di "Respons tukar shift"
        $items[] = ['type' => 'tukar', 'id' => (int) $r['id'], 'title' => $mineReq ? 'Tukar shift dengan ' . $r['tgt_name'] : 'Diajak tukar shift oleh ' . $r['req_name'],
            'detail' => $r['requester_date'] . ' (' . $r['req_shift'] . ') ↔ ' . $r['target_date'] . ' (' . $r['tgt_shift'] . ')', 'status' => $r['status'], 'cancellable' => $mineReq && in_array($r['status'], ['menunggu_terapis', 'menunggu_supervisor'], true), 'doc' => null, 'at' => $r['created_at']];
    }
    $st = db()->prepare('SELECT e.id, e.status, e.kind, e.created_at, e.doc_path, a.work_date FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id WHERE a.therapist_id = ? ORDER BY e.created_at DESC LIMIT 40');
    $st->execute([$t['id']]);
    foreach ($st->fetchAll() as $r) $items[] = ['type' => 'keterangan', 'id' => (int) $r['id'], 'title' => 'Keterangan absen (' . ($r['kind'] === 'sakit' ? 'sakit' : 'lainnya') . ')', 'detail' => $r['work_date'], 'status' => $r['status'], 'cancellable' => false, 'doc' => $r['doc_path'] ? '/api/files/absence/' . $r['id'] : null, 'at' => $r['created_at']];
    usort($items, function ($a, $b) { return strcmp($b['at'], $a['at']); });
    json_out(['items' => array_slice($items, 0, 60)]);
}

function pending_counts() {
    $q = function ($sql) { return (int) db()->query($sql)->fetchColumn(); };
    return ['swaps' => $q("SELECT COUNT(*) FROM shift_swaps WHERE status = 'menunggu_supervisor'"), 'leaves' => $q("SELECT COUNT(*) FROM leave_requests WHERE status = 'menunggu'"), 'absences' => $q("SELECT COUNT(*) FROM absence_explanations WHERE status = 'menunggu'")];
}

function api_approvals() {
    require_role(['supervisor']);
    $sw = db()->query(swap_row_sql() . " WHERE s.status = 'menunggu_supervisor' ORDER BY s.created_at")->fetchAll();
    $lv = db()->query("SELECT lr.id, lr.start_date, lr.end_date, lr.reason, lr.doc_path, u.name, lt.name tname, lt.requires_doc, lt.deducts_quota FROM leave_requests lr JOIN therapists t ON t.id = lr.therapist_id JOIN users u ON u.id = t.user_id JOIN leave_types lt ON lt.id = lr.leave_type_id WHERE lr.status = 'menunggu' ORDER BY lr.created_at")->fetchAll();
    $ab = db()->query("SELECT e.id, e.kind, e.reason, e.doc_path, e.deadline_at, a.work_date, u.name, sh.name shift FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id JOIN therapists t ON t.id = a.therapist_id JOIN users u ON u.id = t.user_id LEFT JOIN shifts sh ON sh.id = a.shift_id WHERE e.status = 'menunggu' ORDER BY e.created_at")->fetchAll();
    json_out(['counts' => pending_counts(),
        'swaps' => array_map('swap_out', $sw),
        'leaves' => array_map(function ($r) { return ['id' => (int) $r['id'], 'name' => $r['name'], 'type' => $r['tname'], 'start' => $r['start_date'], 'end' => $r['end_date'], 'days' => days_between($r['start_date'], $r['end_date']), 'reason' => $r['reason'], 'doc' => $r['doc_path'] ? '/api/files/leave/' . $r['id'] : null, 'result' => lt_status($r)]; }, $lv),
        'absences' => array_map(function ($r) { return ['id' => (int) $r['id'], 'name' => $r['name'], 'date' => $r['work_date'], 'shift' => $r['shift'], 'kind' => $r['kind'], 'note' => $r['reason'], 'doc' => $r['doc_path'] ? '/api/files/absence/' . $r['id'] : null]; }, $ab)]);
}

function api_file($kind, $id) {
    $u = require_role(['terapis', 'supervisor']);
    if ($kind === 'leave') $st = db()->prepare('SELECT lr.doc_path, t.user_id FROM leave_requests lr JOIN therapists t ON t.id = lr.therapist_id WHERE lr.id = ?');
    elseif ($kind === 'absence') $st = db()->prepare('SELECT e.doc_path, t.user_id FROM absence_explanations e JOIN attendance a ON a.id = e.attendance_id JOIN therapists t ON t.id = a.therapist_id WHERE e.id = ?');
    else json_out(['error' => 'Tidak ditemukan.'], 404);
    $st->execute([$id]); $r = $st->fetch();
    if (!$r || !$r['doc_path']) json_out(['error' => 'Berkas tidak ditemukan.'], 404);
    if ($u['role'] === 'terapis' && (int) $r['user_id'] !== (int) $u['uid']) json_out(['error' => 'Tidak punya akses.'], 403);
    send_upload($r['doc_path']);
}
