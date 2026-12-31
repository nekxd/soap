<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';
$u = isset($_GET['u']) ? strtolower(trim((string)$_GET['u'])) : '';
if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,19}$/', $u)) { http_response_code(404); exit; }
$file = soap_avatar_dir() . '/' . $u . '.webp';
if (!is_file($file)) { header('Content-Type: image/svg+xml; charset=utf-8'); header('Cache-Control: public, max-age=300'); echo '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100"><rect width="100" height="100" fill="#d9e6f2"/><circle cx="50" cy="40" r="18" fill="#9bb8d3"/><ellipse cx="50" cy="105" rx="34" ry="34" fill="#9bb8d3"/></svg>'; exit; }
header('Content-Type: image/webp');
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($file));
readfile($file);
