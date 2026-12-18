<?php
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/auth.php';
require __DIR__ . '/app/therapists.php';
require __DIR__ . '/app/attendance.php';
require __DIR__ . '/app/schedule.php';
require __DIR__ . '/app/requests.php';
require __DIR__ . '/app/admin_api.php';

security_headers();
start_session();
try { run_migrations(); } catch (Throwable $e) { error_log($e); }

$method = $_SERVER['REQUEST_METHOD'];
$path = rtrim((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/');
if ($path === '') $path = '/';

try {
    if ($method === 'GET' && $path === '/') { $u = me(); redirect($u && isset(HOME[$u['role']]) ? HOME[$u['role']] : '/login'); }
    if ($method === 'GET' && $path === '/login') { $u = me(); if ($u && isset(HOME[$u['role']])) redirect(HOME[$u['role']]); serve_view('login.html'); }
    if ($method === 'GET' && isset(HOME[ltrim($path, '/')])) serve_role_page(ltrim($path, '/'));

    if ($method === 'POST' && $path === '/api/login') handle_login();
    if ($method === 'POST' && $path === '/api/logout') handle_logout();
    if ($method === 'GET' && $path === '/api/me') handle_me();

    if ($path === '/api/therapists') {
        if ($method === 'GET') therapists_list();
        if ($method === 'POST') therapists_create();
    }
    if (preg_match('#^/api/therapists/(\d+)$#', $path, $m) && $method === 'PUT') therapists_update((int) $m[1]);


    if ($method === 'GET' && $path === '/api/today') api_today();
    if ($method === 'POST' && $path === '/api/attendance/check-in') api_checkin();
    if ($method === 'POST' && $path === '/api/attendance/check-out') api_checkout();
    if ($method === 'GET' && $path === '/api/attendance/mine') api_attendance_mine();
    if ($method === 'GET' && $path === '/api/attendance/monitor') api_monitor();
    if ($method === 'GET' && $path === '/api/attendance/monthly') api_monthly();
    if ($method === 'PUT' && $path === '/api/attendance/correct') api_correct();
    if ($path === '/api/shifts') { if ($method === 'GET') shifts_list(); if ($method === 'POST') shifts_create(); }
    if (preg_match('#^/api/shifts/(\d+)$#', $path, $m) && $method === 'PUT') shifts_update((int) $m[1]);
    if ($path === '/api/schedule') { if ($method === 'GET') schedule_get(); if ($method === 'PUT') schedule_put(); }
    if ($method === 'GET' && $path === '/api/schedule/mine') schedule_mine();

    if ($method === 'GET' && $path === '/api/leave/types') api_leave_types();
    if ($method === 'POST' && $path === '/api/leave') api_leave_create();
    if (preg_match('#^/api/leave/(\d+)/(cancel|decide)$#', $path, $m) && $method === 'POST') { if ($m[2] === 'cancel') api_leave_cancel((int) $m[1]); else api_leave_decide((int) $m[1]); }
    if ($method === 'GET' && $path === '/api/swaps/options') api_swap_options();
    if ($method === 'GET' && $path === '/api/swaps/target') api_swap_target();
    if ($method === 'GET' && $path === '/api/swaps/incoming') api_swap_incoming();
    if ($method === 'POST' && $path === '/api/swaps') api_swap_create();
    if (preg_match('#^/api/swaps/(\d+)/(respond|cancel|decide)$#', $path, $m) && $method === 'POST') { $i = (int) $m[1]; if ($m[2] === 'respond') api_swap_respond($i); elseif ($m[2] === 'cancel') api_swap_cancel($i); else api_swap_decide($i); }
    if ($method === 'GET' && $path === '/api/absences/open') api_absence_open();
    if ($method === 'POST' && $path === '/api/absences/explain') api_absence_explain();
    if (preg_match('#^/api/absences/(\d+)/decide$#', $path, $m) && $method === 'POST') api_absence_decide((int) $m[1]);
    if ($method === 'GET' && $path === '/api/requests/mine') api_requests_mine();
    if ($method === 'GET' && $path === '/api/approvals') api_approvals();
    if (preg_match('#^/api/files/(leave|absence)/(\d+)$#', $path, $m) && $method === 'GET') api_file($m[1], (int) $m[2]);

    http_response_code(404);
    if ($method === 'GET' && $path === '/api/admin/dashboard') api_admin_dashboard();
    if ($method === 'GET' && $path === '/api/treatments') api_treatments_list();
    if ($method === 'GET' && $path === '/api/customers') api_customers_list();
    if ($path === '/api/bookings') {
    if ($method === 'GET') api_bookings_list();
    if ($method === 'POST') api_bookings_create();
}
    if (strpos($path, '/api/') === 0) json_out(['error' => 'Tidak ditemukan.'], 404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Halaman tidak ditemukan.';
} catch (Throwable $e) {
    error_log($e);
    if (strpos($path, '/api/') === 0) json_out(['error' => 'Terjadi kesalahan server. Coba lagi.'], 500);
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Terjadi kesalahan server.';
}
