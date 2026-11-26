<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out($d, int $c = 200) { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; }

[$ulist, $demoUsers] = users();
$secure = !$demoUsers;   // sign-in is only required when APP_USERS is set
$SECRET = getenv('APP_SECRET') ?: hash('sha256', 'xchase|' . (getenv('APP_USERS') ?: 'review'));

const KEYS = ['stageProg','systems','links','providers','integrations','mapping','workflow','tests','golive','audit','inc','runs'];

function users(): array {
  $j = getenv('APP_USERS');
  if ($j) { $u = json_decode($j, true); if (is_array($u) && $u) return [$u, false]; }
  $pw = 'ChangeMe123!';
  return [[
    ['email' => 'lead@x-chase.com',     'password' => $pw, 'role' => 'Integration Lead', 'name' => 'Integration Lead'],
    ['email' => 'reviewer@x-chase.com', 'password' => $pw, 'role' => 'Reviewer',         'name' => 'Reviewer'],
    ['email' => 'viewer@x-chase.com',   'password' => $pw, 'role' => 'Viewer',           'name' => 'Viewer'],
  ], true];
}

class Store {
  private string $url; private string $tok;
  function __construct() {
    $this->url = rtrim(getenv('KV_REST_API_URL') ?: getenv('UPSTASH_REDIS_REST_URL') ?: '', '/');
    $this->tok = getenv('KV_REST_API_TOKEN') ?: getenv('UPSTASH_REDIS_REST_TOKEN') ?: '';
  }
  function kind(): string { return ($this->url && $this->tok) ? 'redis' : 'file'; }
  private function cmd(array $c) {
    $ch = curl_init($this->url);
    curl_setopt_array($ch, [CURLOPT_POST => 1, CURLOPT_RETURNTRANSFER => 1, CURLOPT_TIMEOUT => 8,
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->tok, 'Content-Type: application/json'],
      CURLOPT_POSTFIELDS => json_encode($c)]);
    $r = curl_exec($ch);
    if ($r === false) out(['error' => 'Storage unreachable'], 503);
    $j = json_decode($r, true);
    if (!is_array($j) || isset($j['error'])) out(['error' => 'Storage error'], 503);
    return $j['result'] ?? null;
  }
  private function f(string $k): string { return sys_get_temp_dir() . '/xchase_' . md5($k) . '.json'; }
  function get(string $k) {
    if ($this->kind() === 'redis') { $v = $this->cmd(['GET', $k]); return $v === null ? null : json_decode($v, true); }
    $f = $this->f($k); return is_file($f) ? json_decode((string)file_get_contents($f), true) : null;
  }
  function set(string $k, $v, int $ttl = 0): void {
    $s = json_encode($v, JSON_UNESCAPED_UNICODE);
    if ($this->kind() === 'redis') { $this->cmd($ttl ? ['SET', $k, $s, 'EX', $ttl] : ['SET', $k, $s]); return; }
    file_put_contents($this->f($k), $s, LOCK_EX);
  }
  function hit(string $k, int $ttl): int {
    if ($this->kind() === 'redis') { $n = (int)$this->cmd(['INCR', $k]); if ($n === 1) $this->cmd(['EXPIRE', $k, $ttl]); return $n; }
    $r = $this->get($k); if (!is_array($r) || $r['x'] < time()) $r = ['n' => 0, 'x' => time() + $ttl];
    $r['n']++; $this->set($k, $r); return $r['n'];
  }
}

function b64(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function b64d(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/')); }
function mint(array $u): string {
  global $SECRET;
  $p = b64(json_encode(['e' => $u['email'], 'n' => $u['name'] ?? $u['email'], 'r' => $u['role'], 'x' => time() + 43200]));
  return $p . '.' . b64(hash_hmac('sha256', $p, $SECRET, true));
}
function auth(): array {
  global $SECRET;
  $t = $_SERVER['HTTP_X_AUTH_TOKEN'] ?? '';
  $parts = explode('.', $t);
  if (count($parts) !== 2) out(['error' => 'Sign in required'], 401);
  if (!hash_equals(b64(hash_hmac('sha256', $parts[0], $SECRET, true)), $parts[1])) out(['error' => 'Invalid session'], 401);
  $p = json_decode(b64d($parts[0]), true);
  if (!is_array($p) || ($p['x'] ?? 0) < time()) out(['error' => 'Session expired'], 401);
  return ['email' => $p['e'], 'name' => $p['n'], 'role' => $p['r']];
}
function body(): array {
  $raw = file_get_contents('php://input');
  if (strlen($raw) > 900000) out(['error' => 'Payload too large'], 413);
  $j = json_decode($raw ?: '{}', true);
  return is_array($j) ? $j : [];
}

$store = new Store();
$path = trim(preg_replace('#^/?api/?#', '', (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH)), '/');
$path = trim(preg_replace('#^index\.php/?#', '', $path), '/');
$m = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$ip = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? 'x'))[0];

if ($path === 'health' && $m === 'GET')
  out(['ok' => true, 'mode' => $secure ? 'secure' : 'review', 'storage' => $store->kind(), 'php' => PHP_VERSION, 'time' => gmdate('c')]);

if ($path === 'login' && $m === 'POST') {
  if (!$secure) out(['error' => 'Sign-in is not enabled'], 404);
  if ($store->hit('rl:' . md5($ip), 900) > 10) out(['error' => 'Too many attempts. Try again in 15 minutes.'], 429);
  $b = body(); $email = strtolower(trim((string)($b['email'] ?? ''))); $pw = (string)($b['password'] ?? '');
  $found = null;
  foreach ($ulist as $u) {
    if (strtolower((string)$u['email']) !== $email) continue;
    $stored = (string)$u['password'];
    $ok = (strpos($stored, '$2y$') === 0) ? password_verify($pw, $stored) : hash_equals($stored, $pw);
    if ($ok) $found = $u;
  }
  if (!$found || !in_array($found['role'], ['Integration Lead', 'Reviewer', 'Viewer'], true)) out(['error' => 'Email or password is incorrect.'], 401);
  out(['token' => mint($found), 'user' => ['email' => $found['email'], 'name' => $found['name'] ?? $found['email'], 'role' => $found['role']]]);
}

if ($path === 'me' && $m === 'GET') { if (!$secure) out(['error' => 'Sign-in is not enabled'], 404); out(['user' => auth()]); }

if ($path === 'state') {
  if ($secure) { $u = auth(); $key = 'xchase:state'; $ttl = 0; }
  else {
    $w = $_SERVER['HTTP_X_WORKSPACE'] ?? '';
    if (!preg_match('/^[a-f0-9]{32}$/', $w)) out(['error' => 'Workspace id missing'], 400);
    $u = ['name' => 'Guest', 'role' => 'Integration Lead', 'email' => '']; $key = 'xchase:ws:' . $w; $ttl = 60 * 86400;
    if ($m !== 'GET' && $store->hit('wr:' . md5($ip), 60) > 150) out(['error' => 'Slow down'], 429);
  }
  $rec = $store->get($key) ?: null;
  if ($m === 'GET') out(['v' => $rec['v'] ?? 0, 'state' => $rec['state'] ?? null, 'by' => $rec['by'] ?? null, 'at' => $rec['at'] ?? null]);
  if ($m === 'PUT') {
    if ($u['role'] === 'Viewer') out(['error' => 'Viewers have read-only access.'], 403);
    $b = body(); $in = $b['state'] ?? null;
    if (!is_array($in) || !isset($in['tests'], $in['stageProg'])) out(['error' => 'Invalid state'], 422);
    $cur = $rec['v'] ?? 0;
    if ((int)($b['base'] ?? -1) !== $cur) out(['error' => 'Conflict', 'v' => $cur, 'state' => $rec['state'] ?? null], 409);
    $clean = [];
    foreach (KEYS as $k) if (array_key_exists($k, $in)) $clean[$k] = $in[$k];
    if ($u['role'] === 'Reviewer' && isset($rec['state']['golive'])) $clean['golive'] = $rec['state']['golive'];
    $new = ['v' => $cur + 1, 'state' => $clean, 'by' => $u['name'], 'at' => gmdate('c')];
    $store->set($key, $new, $ttl);
    out(['v' => $new['v'], 'golive' => $clean['golive'] ?? null]);
  }
  if ($m === 'DELETE') {
    if ($u['role'] !== 'Integration Lead') out(['error' => 'Only an Integration Lead can reset the workspace.'], 403);
    $store->set($key, null); out(['ok' => true]);
  }
}

out(['error' => 'Not found'], 404);
