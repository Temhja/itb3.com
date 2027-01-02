<?php
// Customer accounts, stored on the server (data/users.json, never served directly).
//   GET  ?me=1       → { user } or { user:null }
//   GET  ?orders=1   → the signed-in customer's orders
//   POST action=register|login|logout|profile
// Passwords are stored only as password_hash() hashes. Wrong passwords are limited per connection
// and account, so a stranger cannot lock a customer out of their own account.
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__.'/_user.php';
require_same_origin();

function out(array $d): void { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function pub(array $u): array { return ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'] ?? '']; }
function clean(string $k, int $max = 120): string { return mb_substr(trim(strip_tags(post_text($k, $max * 4))), 0, $max); }
function password(): string { return is_string($_POST['password'] ?? null) ? $_POST['password'] : ''; }

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $u = current_user();
  if (isset($_GET['orders'])) {
    if (!$u) { http_response_code(401); out(['success' => false, 'error' => 'unauthorized']); }
    $f = __DIR__.'/../data/orders.json';
    $all = file_exists($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    $mine = array_values(array_filter($all, fn($o) => ($o['user_id'] ?? '') === $u['id']));
    usort($mine, fn($a, $b) => strcmp($b['date'] ?? '', $a['date'] ?? ''));
    out(['orders' => array_map(fn($o) => ['id' => $o['id'], 'date' => $o['date'] ?? '', 'total' => $o['total'] ?? 0, 'status' => $o['status'] ?? 'pending'], $mine)]);
  }
  out(['user' => $u ? pub($u) : null]);
}

$action = $_POST['action'] ?? '';
if ($action === 'logout') { user_session(); $_SESSION = []; session_destroy(); out(['success' => true]); }

if ($action === 'register') {
  $name = clean('name'); $email = strtolower(clean('email', 160)); $phone = preg_replace('/[^0-9+]/', '', clean('phone', 20)); $pass = password();
  if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['success' => false, 'error' => 'invalid_input']);
  if (strlen($pass) < 8) out(['success' => false, 'error' => 'weak_password']);
  if (strlen($pass) > 72) out(['success' => false, 'error' => 'long_password']);
  if (!rate_hit('register', client_ip(), 30, 3600)) out(['success' => false, 'error' => 'locked']);
  $res = users_update(function (array &$users) use ($name, $email, $phone, $pass) {
    foreach ($users as $x) if ($x['email'] === $email) return ['success' => false, 'error' => 'email_exists'];
    $u = ['id' => 'U'.bin2hex(random_bytes(6)), 'name' => $name, 'email' => $email, 'phone' => $phone, 'hash' => password_hash($pass, PASSWORD_DEFAULT), 'created' => date('Y-m-d H:i')];
    $users[] = $u;
    return ['success' => true, 'user' => $u];
  });
  if (!empty($res['success'])) { user_login($res['user']['id']); $res['user'] = pub($res['user']); }
  out($res);
}

if ($action === 'login') {
  $email = strtolower(clean('email', 160)); $pass = password(); $ip = client_ip();
  $limits = [['login', $ip.'|'.$email, 5], ['login-ip', $ip, 40], ['login-acc', $email, 50]];
  foreach ($limits as [$n, $who, $max]) if (rate_wait($n, $who, $max) > 0) out(['success' => false, 'error' => 'locked']);
  $found = null;
  foreach (users_load() as $x) if ($x['email'] === $email) { $found = $x; break; }
  // Always do one password check, so the answer takes as long for an unknown email as for a known one.
  $ok = password_verify($pass, $found['hash'] ?? '$2y$10$DqnosUOyh8ziRCbzvVynneo1jyd80ABSJBQPOI7dfY2xPBHkGPrby');
  if (!$found || !$ok) {
    foreach ($limits as [$n, $who, $max]) rate_hit($n, $who, $max, 900);
    out(['success' => false, 'error' => 'invalid_credentials']);
  }
  rate_clear('login', $ip.'|'.$email);
  user_login($found['id']);
  out(['success' => true, 'user' => pub($found)]);
}

if ($action === 'profile') {
  $u = current_user();
  if (!$u) { http_response_code(401); out(['success' => false, 'error' => 'unauthorized']); }
  $name = clean('name'); $phone = preg_replace('/[^0-9+]/', '', clean('phone', 20));
  if ($name === '') out(['success' => false, 'error' => 'invalid_input']);
  $res = users_update(function (array &$users) use ($u, $name, $phone) {
    foreach ($users as &$x) if ($x['id'] === $u['id']) { $x['name'] = $name; $x['phone'] = $phone; return ['success' => true, 'user' => $x]; }
    return ['success' => false];
  });
  if (!empty($res['success'])) $res['user'] = pub($res['user']);
  out($res);
}
out(['success' => false, 'error' => 'unknown_action']);
