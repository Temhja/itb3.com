<?php
// New-order alerts: email + Web Push to the admin's own devices. Included by order.php and notify.php; not an endpoint.
// Settings, the push key pair and the subscribed devices live in data/notify.json (never in the repo, never served).
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

const NOTIFY_FILE = __DIR__ . '/../data/notify.json';
const NOTIFY_DEFAULT_EMAILS = 'info@itb3.com'; // until changed in the admin panel
const NOTIFY_FROM = 'noreply@itb3.com';

function notify_load(): array {
  return file_exists(NOTIFY_FILE) ? (json_decode((string)file_get_contents(NOTIFY_FILE), true) ?: []) : [];
}
// Read-modify-write under an exclusive lock. Returns false if the file cannot be written.
function notify_update(callable $fn): bool {
  $h = @fopen(NOTIFY_FILE, 'c+'); if (!$h) return false;
  flock($h, LOCK_EX);
  $d = json_decode((string)stream_get_contents($h), true) ?: [];
  $fn($d);
  ftruncate($h, 0); rewind($h);
  $ok = fwrite($h, json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) !== false;
  fflush($h); flock($h, LOCK_UN); fclose($h);
  @chmod(NOTIFY_FILE, 0600);
  return $ok;
}
function notify_emails(array $cfg): array {
  $list = array_map('trim', explode(',', $cfg['emails'] ?? NOTIFY_DEFAULT_EMAILS));
  return array_values(array_filter($list, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
}

/* ---------- Email ---------- */
function notify_email(array $cfg, string $subject, string $body): array {
  $to = notify_emails($cfg);
  if (!$to) return ['ok' => false, 'via' => 'none', 'error' => 'no_recipient'];
  $smtp = $cfg['smtp'] ?? [];
  $useSmtp = !empty($smtp['user']) && !empty($smtp['pass']);
  $from = $useSmtp ? $smtp['user'] : NOTIFY_FROM;
  $b64 = fn($s) => '=?UTF-8?B?' . base64_encode($s) . '?=';
  $headers = 'From: ' . $b64('اطبع ITB3') . " <$from>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64";
  $data = chunk_split(base64_encode($body));
  if ($useSmtp) {
    $err = notify_smtp($smtp, $to, "Subject: " . $b64($subject) . "\r\nTo: " . implode(', ', $to) . "\r\nDate: " . date('r') . "\r\nMessage-ID: <" . bin2hex(random_bytes(12)) . "@itb3.com>\r\n$headers\r\n\r\n$data");
    return ['ok' => $err === '', 'via' => 'smtp', 'error' => $err];
  }
  $ok = true;
  foreach ($to as $t) $ok = @mail($t, $b64($subject), $data, $headers) && $ok; // one each: a bad address must not block the other
  return ['ok' => $ok, 'via' => 'mail', 'error' => $ok ? '' : 'mail_refused'];
}
// Minimal authenticated SMTP over TLS. Returns '' on success, or a short error.
function notify_smtp(array $s, array $to, string $msg): string {
  $c = @stream_socket_client('ssl://' . ($s['host'] ?? 'smtp.hostinger.com') . ':' . (int)($s['port'] ?? 465), $no, $str, 10);
  if (!$c) return 'connect';
  stream_set_timeout($c, 10);
  $say = function (?string $line, string $want) use ($c): bool {
    if ($line !== null) fwrite($c, $line . "\r\n");
    do { $r = fgets($c, 1024); } while ($r !== false && ($r[3] ?? '') === '-');
    return $r !== false && str_starts_with($r, $want);
  };
  try {
    if (!$say(null, '220') || !$say('EHLO itb3.com', '250')) return 'greeting';
    if (!$say('AUTH LOGIN', '334') || !$say(base64_encode($s['user']), '334') || !$say(base64_encode($s['pass']), '235')) return 'login';
    if (!$say("MAIL FROM:<{$s['user']}>", '250')) return 'sender';
    $n = 0; foreach ($to as $t) if ($say("RCPT TO:<$t>", '25')) $n++;
    if (!$n) return 'recipient';
    if (!$say('DATA', '354')) return 'data';
    if (!$say(preg_replace('/^\./m', '..', rtrim($msg)) . "\r\n.", '250')) return 'rejected';
    fwrite($c, "QUIT\r\n");
    return $n === count($to) ? '' : 'some_recipients';
  } finally { fclose($c); }
}

/* ---------- Web Push (RFC 8030 / 8291 / 8292) ---------- */
function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64u_dec(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }
function ec_new(): array { // [private PEM, 65-byte public point]
  $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
  openssl_pkey_export($k, $pem);
  $e = openssl_pkey_get_details($k)['ec'];
  return [$pem, "\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT)];
}
function ec_public_pem(string $point): string {
  return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point), 64, "\n") . "-----END PUBLIC KEY-----\n";
}
// The server's own push key pair, created once. Changing it would silently disconnect every device.
function push_public_key(): string {
  $cfg = notify_load();
  if (empty($cfg['vapid'])) {
    notify_update(function (&$d) { if (empty($d['vapid'])) { [$pem, $pub] = ec_new(); $d['vapid'] = ['private' => $pem, 'public' => b64u($pub)]; } });
    $cfg = notify_load();
  }
  return $cfg['vapid']['public'] ?? '';
}
function push_jwt(array $vapid, string $endpoint): string {
  $u = parse_url($endpoint);
  $in = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u(json_encode(['aud' => $u['scheme'] . '://' . $u['host'], 'exp' => time() + 43200, 'sub' => 'https://itb3.com'], JSON_UNESCAPED_SLASHES));
  openssl_sign($in, $der, $vapid['private'], OPENSSL_ALGO_SHA256);
  $rl = ord($der[3]); $r = substr($der, 4, $rl); $s = substr($der, 6 + $rl, ord($der[5 + $rl]));
  $fix = fn($x) => str_pad(ltrim($x, "\0"), 32, "\0", STR_PAD_LEFT);
  return $in . '.' . b64u($fix($r) . $fix($s));
}
function push_encrypt(string $plain, string $uaPub, string $auth): string {
  [$pem, $asPub] = ec_new();
  $shared = str_pad((string)openssl_pkey_derive(ec_public_pem($uaPub), $pem), 32, "\0", STR_PAD_LEFT);
  $salt = random_bytes(16);
  $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPub . $asPub, $auth);
  $key = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
  $iv = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
  $ct = openssl_encrypt($plain . "\x02", 'aes-128-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
  return $salt . pack('N', 4096) . chr(65) . $asPub . $ct . $tag;
}
function push_send(array $vapid, array $sub, array $payload): int { // HTTP status, 0 if unreachable
  $body = push_encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE), b64u_dec($sub['p256dh']), b64u_dec($sub['auth']));
  $c = curl_init($sub['endpoint']);
  curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_HTTPHEADER => ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'TTL: 86400', 'Urgency: high', 'Authorization: vapid t=' . push_jwt($vapid, $sub['endpoint']) . ', k=' . $vapid['public']]]);
  curl_exec($c);
  return (int)curl_getinfo($c, CURLINFO_RESPONSE_CODE);
}
function push_all(array $cfg, array $payload): array {
  $res = ['sent' => 0, 'failed' => 0, 'codes' => []]; $gone = [];
  foreach ($cfg['devices'] ?? [] as $d) {
    $code = push_send($cfg['vapid'], $d, $payload); $res['codes'][] = $code;
    if ($code >= 200 && $code < 300) $res['sent']++; else $res['failed']++;
    if ($code === 404 || $code === 410) $gone[] = $d['endpoint']; // the browser removed this subscription
  }
  if ($gone) notify_update(function (&$n) use ($gone) { $n['devices'] = array_values(array_filter($n['devices'] ?? [], fn($d) => !in_array($d['endpoint'], $gone, true))); });
  return $res;
}

/* ---------- What is sent ---------- */
function notify_send(string $subject, string $body, array $payload, string $what): array {
  $cfg = notify_load();
  // Push first: it is the fast one. Each channel is isolated, so one failing never stops the other.
  try { $push = push_all($cfg, $payload); } catch (Throwable $e) { $push = ['sent' => 0, 'failed' => 1, 'codes' => [], 'error' => 'push_error']; }
  try { $email = notify_email($cfg, $subject, $body); } catch (Throwable $e) { $email = ['ok' => false, 'via' => '', 'error' => 'email_error']; }
  $res = ['what' => $what, 'date' => date('Y-m-d H:i'), 'push' => $push, 'email' => $email];
  notify_update(function (&$d) use ($res) { $d['last'] = $res; });
  return $res;
}
function notify_new_order(array $o, bool $saved = true): void {
  $t = fn($v) => html_entity_decode(is_scalar($v) ? (string)$v : '', ENT_QUOTES); // order fields are stored HTML-escaped
  $names = []; $lines = '';
  foreach ($o['cart'] ?? [] as $i => $it) {
    $nm = $t(is_array($it['name'] ?? null) ? ($it['name']['ar'] ?? '') : ($it['name'] ?? '')) ?: $t($it['productId'] ?? ''); $names[] = $nm;
    $lines .= ($i + 1) . ") $nm\n   " . $t($it['specLabel'] ?? '') . "\n   " . number_format((int)$it['totalPrice']) . " د.ع\n";
  }
  $total = number_format((int)$o['total']) . ' د.ع';
  $body = ($saved ? '' : "تنبيه: هذا الطلب لم يُحفظ على الخادم، احتفظ بهذه الرسالة.\n\n")
    . "طلب جديد: {$o['id']}\n{$o['date']}\n\nالاسم: {$t($o['name'])}\nالهاتف: {$t($o['phone'])}\nالمحافظة: {$t($o['city'])}\nالعنوان: {$t($o['address'])}\n\n$lines\nالتوصيل: " . number_format((int)$o['delivery']) . " د.ع\nالإجمالي: $total\n"
    . ($o['notes'] ? "\nملاحظات: {$t($o['notes'])}\n" : '') . ($o['note'] ? "\nملاحظة السلة: {$t($o['note'])}\n" : '')
    . "\nملف التصميم: " . ($o['design'] ? 'مرفوع' : 'لا يوجد') . "\n" . (!empty($o['price_flags']) ? "\nراجع السعر: يوجد سطر لم يطابق قائمة الأسعار.\n" : '')
    . "\nلوحة التحكم: https://itb3.com/admin/#notify\n";
  $cut = fn($s, $n) => mb_strlen($s) > $n ? mb_substr($s, 0, $n) . '…' : $s; // push payloads are limited to 4 KB
  notify_send("طلب جديد {$o['id']} — $total", $body, [
    'title' => "طلب جديد — $total",
    'body' => $cut($t($o['name']), 60) . ($o['city'] ? '، ' . $cut($t($o['city']), 40) : '') . "\n" . $cut(implode('، ', $names), 160),
    'tag' => $o['id'], 'url' => '/admin/#notify'], $o['id']);
}
