<?php
// Shared protection for every API script: safe error handling, same-origin check, rate limits, input limits,
// upload checks. Included by the API scripts; not an endpoint.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

ini_set('display_errors', '0');          // errors go to the server log, never to the visitor
ini_set('session.use_strict_mode', '1'); // refuse session ids the server did not create
ini_set('session.use_only_cookies', '1');
header_remove('X-Powered-By');

const DATA_DIR = __DIR__ . '/../data';
const RATE_FILE = DATA_DIR . '/rate.json';

function deny(int $code, string $error): void {
  http_response_code($code);
  exit(json_encode(['success' => false, 'error' => $error]));
}

// A POST must come from a page of this site. Blocks other sites from acting with a visitor's session (CSRF).
function require_same_origin(): void {
  if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
  $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
  if ($site !== '') { if (!in_array($site, ['same-origin', 'none'], true)) deny(403, 'bad_origin'); return; }
  $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
  if ($origin === '') return; // older clients send neither header; SameSite cookies still protect them
  $host = strtolower((string)parse_url($origin, PHP_URL_HOST));
  $own = strtolower((string)preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
  if ($host === '' || !in_array($host, [$own, 'itb3.com', 'www.itb3.com'], true)) deny(403, 'bad_origin');
}

// Rate limits. Counters live in data/rate.json under hashed keys, so no IP address or email is stored.
// Iraqi mobile networks put many customers behind one IP: keep per-IP limits generous.
// If the file cannot be opened the request is allowed, so a storage fault never stops orders.
function rate_store(callable $fn) {
  $h = @fopen(RATE_FILE, 'c+'); if (!$h) return null;
  flock($h, LOCK_EX);
  $d = json_decode((string)stream_get_contents($h), true) ?: [];
  $now = time();
  $d = array_filter($d, fn($r) => is_array($r) && ($r[1] ?? 0) > $now);
  $res = $fn($d, $now);
  ftruncate($h, 0); rewind($h); fwrite($h, json_encode($d)); fflush($h);
  flock($h, LOCK_UN); fclose($h);
  return $res;
}
function rate_key(string $name, string $who): string { return $name . ':' . substr(hash('sha256', $who), 0, 24); }
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }
// Count one event; false once there were more than $max in the window.
function rate_hit(string $name, string $who, int $max, int $window): bool {
  $k = rate_key($name, $who);
  $n = rate_store(function (array &$d, int $now) use ($k, $window) {
    if (!isset($d[$k])) $d[$k] = [0, $now + $window];
    return ++$d[$k][0];
  });
  return $n === null || $n <= $max;
}
// Seconds left if the limit is already reached, otherwise 0. Does not count anything.
function rate_wait(string $name, string $who, int $max): int {
  $k = rate_key($name, $who);
  return (int)rate_store(fn(array &$d, int $now) => isset($d[$k]) && $d[$k][0] >= $max ? $d[$k][1] - $now : 0);
}
function rate_clear(string $name, string $who): void {
  $k = rate_key($name, $who);
  rate_store(function (array &$d) use ($k) { unset($d[$k]); return true; });
}

// One text field from the form: trimmed, without control characters, cut to $max characters.
function post_text(string $k, int $max): string {
  $v = $_POST[$k] ?? ''; if (!is_string($v)) return '';
  $v = mb_scrub($v, 'UTF-8');
  return mb_substr(trim((string)preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/u', '', $v)), 0, $max);
}

// Replace a file in one step, so another request never reads it half-written.
function write_atomic(string $file, string $data, int $mode = 0600): bool {
  $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
  if (file_put_contents($tmp, $data) !== strlen($data)) { @unlink($tmp); return false; }
  @chmod($tmp, $mode);
  if (rename($tmp, $file)) return true;
  @unlink($tmp); return false;
}

// Read-modify-write of a JSON list under an exclusive lock. A damaged file is left alone, never overwritten.
function json_update(string $file, callable $fn) {
  $h = @fopen($file, 'c+'); if (!$h) return false;
  flock($h, LOCK_EX);
  $raw = (string)stream_get_contents($h);
  $d = trim($raw) === '' ? [] : json_decode($raw, true);
  if (!is_array($d)) { flock($h, LOCK_UN); fclose($h); error_log('itb3: damaged data file ' . basename($file)); return false; }
  $res = $fn($d);
  $new = json_encode($d, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  if ($new === false) $res = false;
  else { rewind($h); $ok = fwrite($h, $new) === strlen($new); ftruncate($h, strlen($new)); fflush($h); if (!$ok) $res = false; }
  flock($h, LOCK_UN); fclose($h);
  return $res;
}
function json_read(string $file): array {
  $h = @fopen($file, 'r'); if (!$h) return [];
  flock($h, LOCK_SH); $raw = (string)stream_get_contents($h); flock($h, LOCK_UN); fclose($h);
  $d = json_decode($raw, true);
  return is_array($d) ? $d : [];
}

// Orders and messages live in data/live-orders.json and data/live-messages.json. data/orders.json and
// data/messages.json are in git, so a deploy could reset them: they are only copied from once, on first use.
function live_file(string $name): string {
  $live = DATA_DIR . "/live-$name.json"; $old = DATA_DIR . "/$name.json";
  if (!file_exists($live) && file_exists($old)) {
    // One request copies while the others wait. link() is switched off on Hostinger, so lock and rename.
    if ($h = @fopen($old, 'r')) {
      flock($h, LOCK_EX); clearstatcache();
      if (!file_exists($live)) write_atomic($live, (string)stream_get_contents($h));
      flock($h, LOCK_UN); fclose($h); clearstatcache();
    }
    if (!file_exists($live)) return $old; // could not copy: keep working with the old file
  }
  return $live;
}

// Does the content match the extension? Stops a script or web page renamed to .pdf or .jpg.
function upload_matches(string $path, string $ext): bool {
  $b = (string)file_get_contents($path, false, null, 0, 1024);
  $pdf = strpos($b, '%PDF-') !== false; // the spec allows a few bytes before the header
  switch ($ext) {
    case 'pdf': return $pdf;
    case 'ai':  return $pdf || strncmp($b, '%!PS', 4) === 0 || strncmp($b, "\xC5\xD0\xD3\xC6", 4) === 0;
    case 'psd': return strncmp($b, '8BPS', 4) === 0;
    case 'jpg': case 'jpeg': return strncmp($b, "\xFF\xD8\xFF", 3) === 0;
    case 'png': return strncmp($b, "\x89PNG\r\n\x1A\n", 8) === 0;
    case 'zip': return strncmp($b, "PK\x03\x04", 4) === 0;
  }
  return false;
}
