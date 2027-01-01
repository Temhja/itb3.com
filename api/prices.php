<?php
// Price overrides set from the admin "الأسعار" screen.
//   GET                → { overrides }            public: every page applies them before showing a price
//   POST action=save   → admin only: stores the overrides and the price index the admin browser built from them.
// The index lists every orderable combination with its total; api/order.php checks orders against it.
date_default_timezone_set('Asia/Baghdad');
header('Content-Type: application/json');
header('Cache-Control: no-store');
require __DIR__.'/_auth.php';
const LIVE_FILE = __DIR__.'/../data/price-live.json';
function live(): array { return file_exists(LIVE_FILE) ? (json_decode((string)file_get_contents(LIVE_FILE), true) ?: []) : []; }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  require_admin();
  $action = $_POST['action'] ?? '';
  if ($action === 'reset') { if (file_exists(LIVE_FILE)) unlink(LIVE_FILE); echo json_encode(['success' => true]); exit; }
  $ov = json_decode($_POST['overrides'] ?? '', true);
  $ix = json_decode($_POST['index'] ?? '', true);
  if ($action !== 'save' || !is_array($ov) || !is_array($ix) || !$ix) { echo json_encode(['success' => false, 'error' => 'bad_data']); exit; }
  // Keep only what the calculator understands, and only sane numbers.
  $clean = ['supplier' => [], 'products' => []];
  foreach (['rate', 'markup'] as $k) { $v = (float)($ov['supplier'][$k] ?? 0); if ($v > 0 && $v < 100000) $clean['supplier'][$k] = $v; }
  foreach (($ov['products'] ?? []) as $id => $p) {
    if (!is_string($id) || !preg_match('/^[a-z0-9-]{1,60}$/', $id) || !is_array($p)) continue;
    $e = [];
    $pct = (float)($p['pct'] ?? 0); if ($pct >= -90 && $pct <= 500 && $pct != 0.0) $e['pct'] = $pct;
    foreach (($p['cells'] ?? []) as $size => $row) { if (!is_array($row)) continue; foreach ($row as $q => $v) { $v = (int)$v; if ($v > 0) $e['cells'][(string)$size][(string)(int)$q] = $v; } }
    if ($e) $clean['products'][$id] = $e;
  }
  $index = [];
  foreach ($ix as $id => $row) { if (!is_array($row)) continue; foreach ($row as $k => $v) { $v = (int)$v; if ($v > 0) $index[(string)$id][(string)$k] = $v; } }
  $ok = file_put_contents(LIVE_FILE, json_encode(['overrides' => $clean, 'index' => $index, 'saved' => date('Y-m-d H:i')], JSON_UNESCAPED_UNICODE), LOCK_EX);
  echo json_encode(['success' => $ok !== false]); exit;
}
$l = live();
echo json_encode(['overrides' => $l['overrides'] ?? new stdClass, 'saved' => $l['saved'] ?? null], JSON_UNESCAPED_UNICODE);
