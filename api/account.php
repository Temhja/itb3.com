<?php
// Customer accounts, stored on the server (data/users.json, never served directly).
//   GET  ?me=1       → { user } or { user:null }
//   GET  ?orders=1   → the signed-in customer's orders
//   POST action=register|login|logout|profile
// Passwords are stored only as password_hash() hashes. Five wrong passwords lock the account for 15 minutes.
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__.'/_user.php';

function out(array $d): void { echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function pub(array $u): array { return ['id' => $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'] ?? '']; }
function clean(string $k, int $max = 120): string { $v = trim(strip_tags((string)($_POST[$k] ?? ''))); return function_exists('mb_substr') ? mb_substr($v, 0, $max) : substr($v, 0, $max * 4); }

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
  $name = clean('name'); $email = strtolower(clean('email', 160)); $phone = preg_replace('/[^0-9+]/', '', clean('phone', 20)); $pass = (string)($_POST['password'] ?? '');
  if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['success' => false, 'error' => 'invalid_input']);
  if (strlen($pass) < 6 || strlen($pass) > 200) out(['success' => false, 'error' => 'weak_password']);
  $res = users_update(function (array &$users) use ($name, $email, $phone, $pass) {
    foreach ($users as $x) if ($x['email'] === $email) return ['success' => false, 'error' => 'email_exists'];
    $u = ['id' => 'U'.bin2hex(random_bytes(6)), 'name' => $name, 'email' => $email, 'phone' => $phone, 'hash' => password_hash($pass, PASSWORD_DEFAULT), 'created' => date('Y-m-d H:i'), 'fails' => 0, 'locked_until' => 0];
    $users[] = $u;
    return ['success' => true, 'user' => $u];
  });
  if (!empty($res['success'])) { user_login($res['user']['id']); $res['user'] = pub($res['user']); }
  out($res);
}

if ($action === 'login') {
  $email = strtolower(clean('email', 160)); $pass = (string)($_POST['password'] ?? '');
  $res = users_update(function (array &$users) use ($email, $pass) {
    foreach ($users as &$x) {
      if ($x['email'] !== $email) continue;
      if (($x['locked_until'] ?? 0) > time()) return ['success' => false, 'error' => 'locked'];
      if (password_verify($pass, $x['hash'])) { $x['fails'] = 0; return ['success' => true, 'user' => $x]; }
      $x['fails'] = ($x['fails'] ?? 0) + 1;
      if ($x['fails'] >= 5) { $x['fails'] = 0; $x['locked_until'] = time() + 900; }
      return ['success' => false, 'error' => 'invalid_credentials'];
    }
    return ['success' => false, 'error' => 'invalid_credentials'];
  });
  if (!empty($res['success'])) { user_login($res['user']['id']); $res['user'] = pub($res['user']); }
  out($res);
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
