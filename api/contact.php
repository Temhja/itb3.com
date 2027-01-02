<?php
// Contact form. POST stores the message and emails it; GET ?list=1 is for the admin panel.
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__ . '/_auth.php';
$mf = __DIR__ . '/../data/messages.json';

if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['list'])) { require_admin(); exit(json_encode(['messages' => json_read($mf)])); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') exit(json_encode(['success' => false]));
require_same_origin();
if (!rate_hit('contact', client_ip(), 20, 3600)) deny(429, 'too_many');

$name = post_text('name', 120); $phone = post_text('phone', 30); $message = post_text('message', 4000);
if ($name === '' || $message === '') exit(json_encode(['success' => false, 'error' => 'missing']));
$name = htmlspecialchars($name); $phone = htmlspecialchars($phone); $message = htmlspecialchars($message);
$saved = json_update($mf, function (array &$d) use ($name, $phone, $message) {
  $d[] = ['name' => $name, 'phone' => $phone, 'message' => $message, 'date' => date('Y-m-d H:i')];
  return true;
});
@mail('info@itb3.com', "رسالة جديدة من الموقع — ITB3", "الاسم: $name\nالهاتف: $phone\nالرسالة:\n$message", "From: noreply@itb3.com\r\nContent-Type: text/plain; charset=UTF-8");
echo json_encode(['success' => (bool)$saved]);
