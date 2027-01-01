<?php
// Shared customer-session helpers. Included by the API scripts; not an endpoint.
if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) { http_response_code(404); exit; }

const USERS_FILE = __DIR__ . '/../data/users.json';

function user_session(): void {
  if (session_status() === PHP_SESSION_ACTIVE) return;
  $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
  session_name('itb3_user');
  session_set_cookie_params(['lifetime' => 60 * 60 * 24 * 30, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
  session_start();
}
function user_login(string $id): void { user_session(); session_regenerate_id(true); $_SESSION['uid'] = $id; }
function users_load(): array { return file_exists(USERS_FILE) ? (json_decode((string)file_get_contents(USERS_FILE), true) ?: []) : []; }
// Read-modify-write under an exclusive lock so two sign-ups at once cannot lose one.
function users_update(callable $fn): array {
  $h = fopen(USERS_FILE, 'c+'); if (!$h) return ['success' => false, 'error' => 'storage'];
  flock($h, LOCK_EX);
  $users = json_decode((string)stream_get_contents($h), true) ?: [];
  $res = $fn($users);
  ftruncate($h, 0); rewind($h); fwrite($h, json_encode(array_values($users), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)); fflush($h);
  flock($h, LOCK_UN); fclose($h);
  return $res;
}
function current_user(): ?array {
  if (empty($_COOKIE['itb3_user'])) return null; // no cookie, no session: keeps anonymous visitors session-free
  user_session();
  $id = $_SESSION['uid'] ?? ''; if (!$id) return null;
  foreach (users_load() as $u) if ($u['id'] === $id) return $u;
  return null;
}
