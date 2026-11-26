<?php
// Local testing only: php -S localhost:8000 router.php
$p = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (strpos($p, '/api/') === 0) { require __DIR__ . '/api/index.php'; return true; }
$f = __DIR__ . '/public' . ($p === '/' ? '/index.html' : $p);
if (is_file($f)) { header('Content-Type: ' . (substr($f, -5) === '.html' ? 'text/html' : mime_content_type($f))); readfile($f); return true; }
http_response_code(404); echo 'Not found';
