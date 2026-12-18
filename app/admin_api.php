<?php
// app/admin_api.php — API untuk Dashboard Admin, Booking, Treatment, Customer & Transaksi

function api_admin_dashboard() {
    require_role(['admin', 'supervisor']);
    $pdo = db();
    $today = date('Y-m-d');
    $ym = date('Y-m');

    // Ringkasan angka hari ini
    $st = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE DATE(start_at) = ? AND type = 'booking' AND status != 'batal'");
    $st->execute([$today]);
    $booking_today = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE DATE(start_at) = ? AND type = 'walkin' AND status != 'batal'");
    $st->execute([$today]);
    $walkin_today = (int) $st->fetchColumn();

    $st = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE DATE(printed_at) = ? AND voided = 0");
    $st->execute([$today]);
    $tx_today = (int) $st->fetchColumn();

    // Status periode komisi bulan ini
    $st = $pdo->prepare("SELECT status FROM commission_periods WHERE period_ym = ?");
    $st->execute([$ym]);
    $period_status = $st->fetchColumn() ?: 'terbuka';

    // Booking terdekat (mulai hari ini)
    $st = $pdo->query("
        SELECT b.id, b.start_at, b.type, b.status,
               COALESCE(c.name, b.customer_name, 'Pelanggan') AS customer_name,
               u.name AS therapist_name,
               t.name AS treatment_name
        FROM bookings b
        LEFT JOIN customers c ON c.id = b.customer_id
        JOIN therapists th ON th.id = b.therapist_id
        JOIN users u ON u.id = th.user_id
        JOIN treatments t ON t.id = b.treatment_id
        WHERE b.status IN ('terjadwal', 'berjalan')
        ORDER BY b.start_at ASC
        LIMIT 5
    ");
    $upcoming = $st->fetchAll();

    // Transaksi terakhir dicetak
    $st = $pdo->query("
        SELECT tx.id, tx.price, tx.commission_amount, tx.printed_at,
               COALESCE(c.name, 'Pelanggan') AS customer_name,
               u.name AS therapist_name,
               t.name AS treatment_name
        FROM transactions tx
        LEFT JOIN customers c ON c.id = tx.customer_id
        JOIN therapists th ON th.id = tx.therapist_id
        JOIN users u ON u.id = th.user_id
        JOIN treatments t ON t.id = tx.treatment_id
        WHERE tx.voided = 0
        ORDER BY tx.printed_at DESC
        LIMIT 5
    ");
    $recent_tx = $st->fetchAll();

    json_out([
        'booking_today' => $booking_today,
        'walkin_today'  => $walkin_today,
        'tx_today'      => $tx_today,
        'period_status' => $period_status,
        'upcoming'      => $upcoming,
        'recent_tx'     => $recent_tx,
    ]);
}

function api_treatments_list() {
    require_role(['admin', 'supervisor', 'terapis']);
    $st = db()->query("SELECT id, name, duration_min, price, active FROM treatments WHERE active = 1 ORDER BY name ASC");
    json_out(['items' => $st->fetchAll()]);
}

function api_customers_list() {
    require_role(['admin', 'supervisor']);
    $st = db()->query("SELECT id, name, phone, created_at FROM customers ORDER BY name ASC");
    json_out(['items' => $st->fetchAll()]);
}

function api_bookings_list() {
    require_role(['admin', 'supervisor']);
    $st = db()->query("
        SELECT b.id, b.start_at, b.end_at, b.type, b.status, b.notes,
               COALESCE(c.name, b.customer_name, 'Pelanggan') AS customer_name,
               u.name AS therapist_name,
               t.name AS treatment_name, t.price
        FROM bookings b
        LEFT JOIN customers c ON c.id = b.customer_id
        JOIN therapists th ON th.id = b.therapist_id
        JOIN users u ON u.id = th.user_id
        JOIN treatments t ON t.id = b.treatment_id
        ORDER BY b.start_at DESC
        LIMIT 50
    ");
    json_out(['items' => $st->fetchAll()]);
}

function api_bookings_create() {
    $u = require_role(['admin', 'supervisor']);
    require_csrf();
    $d = body();

    $therapist_id = (int) ($d['therapist_id'] ?? 0);
    $treatment_id = (int) ($d['treatment_id'] ?? 0);
    $start_at     = trim((string) ($d['start_at'] ?? ''));
    $type         = ($d['type'] ?? 'booking') === 'walkin' ? 'walkin' : 'booking';
    $customer_name = trim((string) ($d['customer_name'] ?? ''));
    $customer_id  = !empty($d['customer_id']) ? (int) $d['customer_id'] : null;
    $notes        = trim((string) ($d['notes'] ?? ''));

    if (!$therapist_id || !$treatment_id || !$start_at) {
        json_out(['error' => 'Terapis, treatment, dan waktu mulai wajib diisi.'], 422);
    }

    $pdo = db();
    $st = $pdo->prepare("SELECT duration_min FROM treatments WHERE id = ? AND active = 1");
    $st->execute([$treatment_id]);
    $dur = $st->fetchColumn();
    if (!$dur) json_out(['error' => 'Treatment tidak ditemukan.'], 404);

    $end_at = date('Y-m-d H:i:s', strtotime($start_at) + ((int) $dur * 60));

    $st = $pdo->prepare("
        INSERT INTO bookings (customer_id, customer_name, therapist_id, treatment_id, start_at, end_at, type, status, notes, created_by)
        VALUES (?, ?, ?, ?, ?, ?, ?, 'terjadwal', ?, ?)
    ");
    $st->execute([$customer_id, $customer_name ?: null, $therapist_id, $treatment_id, $start_at, $end_at, $type, $notes ?: null, $u['uid']]);

    json_out(['ok' => true, 'id' => (int) $pdo->lastInsertId()], 201);
}
