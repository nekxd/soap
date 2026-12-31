<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';
soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$action = soap_req('action', 'new');

function cap_secret(): string {
    $f = SOAP_DATA_DIR . '/captcha_secret.txt';
    if (is_file($f)) { $s = trim((string)@file_get_contents($f)); if ($s !== '') return $s; }
    if (!soap_dir_ready()) return 'soap-fallback-secret';
    $s = bin2hex(random_bytes(16));
    @file_put_contents($f, $s, LOCK_EX);
    return $s;
}
function cap_make(): array {
    $a = random_int(2, 9);
    $b = random_int(1, 9);
    $op = random_int(0, 1) ? '+' : '-';
    if ($op === '-' && $b > $a) { $t=$a; $a=$b; $b=$t; }
    $ans = ($op === '+') ? ($a + $b) : ($a - $b);
    $ts = time();
    $payload = $ts . ':' . $ans;
    $sig = hash_hmac('sha256', $payload, cap_secret());
    $token = base64_encode($payload . ':' . $sig);
    return ['ok'=>true,'q'=>"Сколько будет $a $op $b ?","token"=>$token];
}
function cap_verify(string $token, string $answer): bool {
    $raw = base64_decode($token, true);
    if ($raw === false) return false;
    $parts = explode(':', $raw);
    if (count($parts) !== 3) return false;
    [$ts,$ans,$sig] = $parts;
    if (!ctype_digit($ts) || !preg_match('/^-?\d+$/', $ans)) return false;
    $ts = (int)$ts;
    if (abs(time() - $ts) > 20*60) return false;
    $good = hash_hmac('sha256', $ts . ':' . $ans, cap_secret());
    if (!hash_equals($good, $sig)) return false;
    return trim($answer) === (string)$ans;
}

if ($action === 'new') {
    soap_api_out(cap_make(), 200, $cb);
}
if ($action === 'verify_debug') { // not exposed in UI, harmless
    soap_api_out(['ok'=>false], 400, $cb);
}
soap_api_out(['ok'=>false,'error'=>'unknown'], 400, $cb);
