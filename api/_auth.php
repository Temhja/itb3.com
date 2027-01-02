<?php
// Shared admin authentication. Included by the API scripts; not an endpoint.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }
require_once __DIR__ . '/_security.php';

const ADMIN_FILE = __DIR__ . '/../data/admin.json';
const SETUP_CODE_FILE = __DIR__ . '/../data/setup-code.txt';
const MAX_FAILS = 5;              // wrong passwords from one connection before it is locked out
const MAX_FAILS_ALL = 200;        // wrong passwords from everywhere together, against a spread-out attack
const LOCK_SECONDS = 900;
const ADMIN_IDLE = 2 * 3600;      // signed out after 2 hours without activity
const ADMIN_MAX = 12 * 3600;      // and after 12 hours in any case

function admin_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_name('itb3_admin');
  session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
  session_start();
}
function admin_load(): array {
  if (!file_exists(ADMIN_FILE)) return [];
  return json_decode((string)file_get_contents(ADMIN_FILE), true) ?: [];
}
function admin_save(array $d): bool { return write_atomic(ADMIN_FILE, json_encode($d, JSON_PRETTY_PRINT)); }
// The file existing is what counts: an unreadable or damaged file must never reopen the first-time setup.
function admin_is_setup(): bool { return file_exists(ADMIN_FILE); }
// Changes with the password, so a password change signs out every other device.
function admin_stamp(array $cfg): string { return substr(hash('sha256', $cfg['hash'] ?? ''), 0, 24); }
function admin_sign_in(array $cfg): void {
  session_regenerate_id(true);
  $_SESSION = ['admin' => true, 'stamp' => admin_stamp($cfg), 'since' => time(), 'seen' => time()];
}
function is_admin(): bool {
  admin_session();
  if (empty($_SESSION['admin'])) return false;
  $cfg = admin_load(); $now = time();
  $ok = !empty($cfg['hash']) && hash_equals(admin_stamp($cfg), (string)($_SESSION['stamp'] ?? ''))
    && $now - ($_SESSION['seen'] ?? 0) < ADMIN_IDLE && $now - ($_SESSION['since'] ?? 0) < ADMIN_MAX;
  if (!$ok) { $_SESSION = []; return false; }
  $_SESSION['seen'] = $now;
  return true;
}
function require_admin(): void {
  require_same_origin();
  if (!is_admin()) { http_response_code(401); echo json_encode(['success' => false, 'error' => 'unauthorized']); exit; }
}
// First-time setup needs a code that only someone with access to the hosting files can read.
function setup_code(): string {
  $c = file_exists(SETUP_CODE_FILE) ? trim((string)file_get_contents(SETUP_CODE_FILE)) : '';
  if (strlen($c) >= 12) return $c;
  $c = strtoupper(bin2hex(random_bytes(6)));
  return write_atomic(SETUP_CODE_FILE, $c . "\n") ? $c : '';
}
