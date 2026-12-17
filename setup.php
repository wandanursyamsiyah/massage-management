<?php
// Halaman sekali pakai: membuat tabel dan akun awal. HAPUS file ini setelah berhasil.
require __DIR__ . '/app/bootstrap.php';
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('Cache-Control: no-store');
$lock = __DIR__ . '/app/setup.lock';
$msg = ''; $done = false;

function page($inner) {
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Setup</title><link rel="stylesheet" href="/css/app.css"></head><body class="login"><main class="lg"><div style="width:100%;max-width:420px;display:flex;flex-direction:column;gap:16px">' . $inner . '</div></main></body></html>';
    exit;
}
function h($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }

if (file_exists($lock)) { http_response_code(403); page('<h1>Setup sudah dijalankan</h1><p class="mu">Hapus file <b>setup.php</b> dari hosting demi keamanan.</p>'); }
if (cfg('setup_key') === 'GANTI-DENGAN-KODE-RAHASIA') page('<h1>Setup belum siap</h1><p class="mu">Buka <b>app/config.php</b> lalu ganti <b>setup_key</b> dan isi data database, kemudian muat ulang halaman ini.</p>');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $f = function ($k) { return isset($_POST[$k]) ? trim((string) $_POST[$k]) : ''; };
    $errs = [];
    if (!hash_equals((string) cfg('setup_key'), $f('key'))) $errs[] = 'Kode setup salah.';
    $accounts = [['admin', $f('a_user'), $f('a_name'), (string) ($_POST['a_pass'] ?? '')]];
    if ($f('s_user') !== '') $accounts[] = ['supervisor', $f('s_user'), $f('s_name'), (string) ($_POST['s_pass'] ?? '')];
    foreach ($accounts as $a) {
        if (!preg_match('/^[a-zA-Z0-9._-]{3,32}$/', $a[1])) $errs[] = "Username {$a[0]} 3-32 karakter: huruf, angka, titik, strip, garis bawah.";
        if (strlen($a[3]) < 8) $errs[] = "Password {$a[0]} minimal 8 karakter.";
    }
    if (count($accounts) > 1 && strtolower($accounts[0][1]) === strtolower($accounts[1][1])) $errs[] = 'Username admin dan supervisor harus berbeda.';
    if (!$errs) {
        try {
            $pdo = db();
            foreach (preg_split('/;\s*\n/', file_get_contents(__DIR__ . '/app/schema.sql')) as $sql) { if (trim($sql) !== '') $pdo->exec($sql); }
            $pdo->exec("INSERT IGNORE INTO shifts (name, start_time, end_time) VALUES ('Pagi','09:00','17:00'),('Siang','13:00','21:00')");
            $pdo->exec("INSERT IGNORE INTO leave_types (name, advance_days, deducts_quota, requires_doc, yearly_quota) VALUES ('Cuti tahunan',30,1,0,12),('Sakit',0,0,1,NULL),('Unpaid leave',0,0,0,NULL)");
            $pdo->exec("INSERT IGNORE INTO settings (k, v) VALUES ('commission_pct','15'),('late_deduction','0'),('payday','25'),('explain_window_hours','24'),('doc_upload_days','3'),('schema_version','2')");
            $ins = $pdo->prepare('INSERT INTO users (username, name, role, password_hash) VALUES (?,?,?,?)');
            foreach ($accounts as $a) $ins->execute([$a[1], $a[2] !== '' ? $a[2] : $a[1], $a[0], password_hash($a[3], PASSWORD_DEFAULT)]);
            file_put_contents($lock, date('c'));
            $done = true;
        } catch (PDOException $e) {
            error_log($e);
            $errs[] = $e->getCode() === '23000' || $e->getCode() === 1045 || $e->getCode() === 2002
                ? 'Tidak bisa menyelesaikan setup. Pastikan app/config.php benar dan database masih kosong.'
                : 'Setup gagal (kode ' . h($e->getCode()) . '). Periksa app/config.php dan hak akses database.';
        }
    }
    $msg = implode('<br>', array_map('h', $errs));
}
if ($done) page('<h1>Setup selesai</h1><p class="mu">Tabel dan akun sudah dibuat. <b>Sekarang hapus file setup.php</b> dari hosting, lalu <a href="/login">masuk</a>.</p>');

$v = function ($k) { return h($_POST[$k] ?? ''); };
page('<h1>Setup awal</h1><p class="mu">Membuat tabel database dan akun pertama. Hanya dijalankan sekali.</p>'
  . ($msg ? '<div class="err" role="alert">' . $msg . '</div>' : '')
  . '<form method="post" style="display:flex;flex-direction:column;gap:14px">'
  . '<label class="fld">Kode setup (dari app/config.php)<input class="in" name="key" type="password" required></label>'
  . '<b>Akun admin</b><label class="fld">Username<input class="in" name="a_user" value="' . $v('a_user') . '" required></label><label class="fld">Nama<input class="in" name="a_name" value="' . $v('a_name') . '"></label><label class="fld">Password (min. 8 karakter)<input class="in" name="a_pass" type="password" required></label>'
  . '<b>Akun supervisor/HRD (opsional)</b><label class="fld">Username<input class="in" name="s_user" value="' . $v('s_user') . '"></label><label class="fld">Nama<input class="in" name="s_name" value="' . $v('s_name') . '"></label><label class="fld">Password<input class="in" name="s_pass" type="password"></label>'
  . '<button class="btn" type="submit">Buat tabel dan akun</button></form>');
