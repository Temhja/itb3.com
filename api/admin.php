<?php
// Admin login / first-time setup / password change. Password is stored only as a hash in data/admin.json.
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__ . '/_auth.php';
require_same_origin();
admin_session();
$out = fn(array $d, int $code = 200) => (http_response_code($code) || true) && exit(json_encode($d));

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if (!admin_is_setup()) setup_code(); // put the code in place for the owner to read
  $out(['setup' => admin_is_setup(), 'authed' => is_admin()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['success' => false], 405);

$str = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
$action = $str('action');
$pass = $str('password');
$cfg = admin_load();
$ip = client_ip();

if ($action === 'logout') { $_SESSION = []; session_destroy(); $out(['success' => true]); }

// Every path that tests a secret shares these limits. The lock is per connection, so an attacker
// typing wrong passwords does not lock the owner out.
if (in_array($action, ['setup', 'login', 'change_password'], true)) {
  $wait = max(rate_wait('admin', $ip, MAX_FAILS), rate_wait('admin-all', 'all', MAX_FAILS_ALL));
  if ($wait > 0) $out(['success' => false, 'error' => 'locked', 'retry_in' => $wait], 429);
}
$failed = function (string $error) use ($out, $ip) {
  rate_hit('admin', $ip, MAX_FAILS, LOCK_SECONDS); rate_hit('admin-all', 'all', MAX_FAILS_ALL, LOCK_SECONDS);
  usleep(500000);
  $out(['success' => false, 'error' => $error], 401);
};
$bad = fn(string $p) => strlen($p) < 10 ? 'too_short' : (strlen($p) > 72 ? 'too_long' : ''); // bcrypt reads 72 bytes

if ($action === 'setup') {
  if (admin_is_setup()) $out(['success' => false, 'error' => 'already_setup'], 403);
  $code = setup_code();
  if ($code === '') $out(['success' => false, 'error' => 'write_failed'], 500);
  if (!hash_equals($code, strtoupper(trim($str('code'))))) $failed('bad_code');
  if ($e = $bad($pass)) $out(['success' => false, 'error' => $e], 400);
  $cfg = ['hash' => password_hash($pass, PASSWORD_DEFAULT)];
  if (!admin_save($cfg)) $out(['success' => false, 'error' => 'write_failed'], 500);
  @unlink(SETUP_CODE_FILE); rate_clear('admin', $ip);
  admin_sign_in($cfg);
  $out(['success' => true]);
}

if ($action === 'login') {
  if (empty($cfg['hash'])) $out(['success' => false, 'error' => 'not_setup'], 403);
  if (!password_verify($pass, $cfg['hash'])) $failed('invalid');
  rate_clear('admin', $ip);
  admin_sign_in($cfg);
  $out(['success' => true]);
}

if ($action === 'change_password') {
  require_admin();
  if (!password_verify($str('current'), $cfg['hash'])) $failed('bad_current');
  if ($e = $bad($pass)) $out(['success' => false, 'error' => $e], 400);
  $cfg['hash'] = password_hash($pass, PASSWORD_DEFAULT);
  if (!admin_save($cfg)) $out(['success' => false, 'error' => 'write_failed'], 500);
  rate_clear('admin', $ip);
  admin_sign_in($cfg); // this device stays signed in, every other one is signed out
  $out(['success' => true]);
}
$out(['success' => false, 'error' => 'unknown_action'], 400);
