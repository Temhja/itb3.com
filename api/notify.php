<?php
// Order-alert settings and the unread list for the admin panel. Every action requires the admin login.
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__ . '/_auth.php';
require __DIR__ . '/_notify.php';
require_admin();
session_write_close(); // the panel polls this; do not hold the session lock
$out = function (array $d, int $code = 200) { http_response_code($code); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $cfg = notify_load();
  $of = __DIR__ . '/../data/orders.json';
  $orders = file_exists($of) ? (json_decode((string)file_get_contents($of), true) ?: []) : [];
  $seen = array_flip($cfg['seen'] ?? []);
  $unread = [];
  foreach ($orders as $o) if (($o['status'] ?? '') === 'pending' && !isset($seen[$o['id'] ?? ''])) $unread[] = $o['id'];
  $out(['unread' => $unread, 'total' => count($orders), 'emails' => $cfg['emails'] ?? '', 'email_default' => NOTIFY_DEFAULT_EMAILS, 'smtp_user' => $cfg['smtp']['user'] ?? '',
    'devices' => array_map(fn($d) => ['label' => $d['label'], 'date' => $d['date'], 'id' => md5($d['endpoint'])], $cfg['devices'] ?? []), 'last' => $cfg['last'] ?? null, 'key' => push_public_key()]);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') $out(['success' => false], 405);
$action = $_POST['action'] ?? '';

if ($action === 'subscribe') {
  $s = json_decode($_POST['sub'] ?? '', true); $ep = $s['endpoint'] ?? ''; $p = $s['keys']['p256dh'] ?? ''; $a = $s['keys']['auth'] ?? '';
  $host = is_string($ep) && parse_url($ep, PHP_URL_SCHEME) === 'https' ? (string)parse_url($ep, PHP_URL_HOST) : '';
  // Only the browsers' real push services: this server will POST to whatever is stored here.
  if (!preg_match('/^(fcm\.googleapis\.com|([a-z0-9-]+\.)*push\.apple\.com|([a-z0-9-]+\.)*push\.services\.mozilla\.com|([a-z0-9-]+\.)*notify\.windows\.com)$/', $host)
    || !is_string($p) || !is_string($a) || strlen(b64u_dec($p)) !== 65 || strlen(b64u_dec($a)) !== 16) $out(['success' => false, 'error' => 'bad_subscription'], 400);
  $dev = ['endpoint' => $ep, 'p256dh' => $p, 'auth' => $a, 'label' => mb_substr(strip_tags((string)($_POST['label'] ?? '')), 0, 40), 'date' => date('Y-m-d H:i')];
  $out(['success' => notify_update(function (&$d) use ($dev) {
    $d['devices'] = array_values(array_filter($d['devices'] ?? [], fn($x) => $x['endpoint'] !== $dev['endpoint']));
    $d['devices'][] = $dev; $d['devices'] = array_slice($d['devices'], -10);
  })]);
}
if ($action === 'remove_device') {
  $id = (string)($_POST['id'] ?? '');
  $out(['success' => notify_update(function (&$d) use ($id) { $d['devices'] = array_values(array_filter($d['devices'] ?? [], fn($x) => md5($x['endpoint']) !== $id)); })]);
}
if ($action === 'seen') {
  $ids = array_filter(explode(',', (string)($_POST['ids'] ?? '')), fn($i) => preg_match('/^[A-Z0-9-]{1,40}$/', $i));
  $out(['success' => notify_update(function (&$d) use ($ids) { $d['seen'] = array_slice(array_values(array_unique(array_merge($d['seen'] ?? [], $ids))), -3000); })]);
}
if ($action === 'save_email') {
  $e = notify_emails(['emails' => (string)($_POST['emails'] ?? '')]);
  if (!$e) $out(['success' => false, 'error' => 'bad_email'], 400);
  $u = trim((string)($_POST['smtp_user'] ?? '')); $p = (string)($_POST['smtp_pass'] ?? '');
  if ($u !== '' && !filter_var($u, FILTER_VALIDATE_EMAIL)) $out(['success' => false, 'error' => 'bad_email'], 400);
  $out(['success' => notify_update(function (&$d) use ($e, $u, $p) {
    $d['emails'] = implode(', ', $e);
    if ($u === '') unset($d['smtp']);
    elseif ($p !== '') $d['smtp'] = ['user' => $u, 'pass' => $p];
    elseif (($d['smtp']['user'] ?? '') !== $u) unset($d['smtp']); // a different mailbox needs its own password
  }), 'smtp' => !empty(notify_load()['smtp'])]);
}
if ($action === 'test') {
  $out(['success' => true, 'result' => notify_send('تجربة إشعارات ITB3', "هاي رسالة تجريبية من لوحة التحكم.\nإذا وصلتك، إيميل الطلبات شغال.\n", ['title' => 'تجربة إشعارات ITB3', 'body' => 'الإشعارات شغالة على هذا الجهاز.', 'tag' => 'test', 'url' => '/admin/#notify'], 'test')]);
}
$out(['success' => false, 'error' => 'unknown_action'], 400);
