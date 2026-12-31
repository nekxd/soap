<?php
// account.php — site-wide account API (login@soap.mail), cookie session soap_sid
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';

soap_api_headers();
$action = soap_req('action', 'me');
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

if (!soap_dir_ready()) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500);

// failed-login limiter: 10 failures per IP per 10 minutes
function acc_rl_file(): string { return SOAP_DATA_DIR . '/login_rl.json'; }
function acc_rl_blocked(string $ip): bool {
    $rl = soap_json_read(acc_rl_file(), []);
    $recent = array_filter((array)($rl[$ip] ?? []), function ($t) { return (int)$t > time() - 600; });
    return count($recent) >= 10;
}
function acc_rl_fail(string $ip): void {
    $fp = soap_lock('login_rl.lock');
    $rl = soap_json_read(acc_rl_file(), []);
    $now = time();
    foreach ($rl as $k => $list) {
        $rl[$k] = array_values(array_filter((array)$list, function ($t) use ($now) { return (int)$t > $now - 600; }));
        if (!$rl[$k]) unset($rl[$k]);
    }
    $rl[$ip][] = $now;
    soap_json_write(acc_rl_file(), $rl);
    if ($fp) soap_unlock($fp);
}

function acc_public(array $acc): array {
    return [
        'email' => (string)($acc['email'] ?? ''),
        'nick' => (string)($acc['nick'] ?? ''),
        'is_admin' => !empty($acc['is_admin']),
    ];
}

$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

try {
    if ($action === 'me') {
        $cur = soap_session_current();
        $maint = soap_maintenance_get()['on'];
        if (!$cur) soap_api_out(['ok' => true, 'auth' => false, 'maintenance' => $maint]);
        soap_api_out(['ok' => true, 'auth' => true, 'account' => acc_public($cur['account']), 'maintenance' => $maint]);
    }

    if (!$isPost) soap_api_out(['ok' => false, 'error' => 'Нужен POST-запрос'], 405);

    if ($action === 'login') {
        if (acc_rl_blocked($ip)) soap_api_out(['ok' => false, 'error' => 'Слишком много попыток входа. Подождите 10 минут.'], 429);
        $r = soap_authenticate(soap_req('login'), soap_req('password'));
        if (!$r['ok']) { acc_rl_fail($ip); soap_api_out(['ok' => false, 'error' => $r['error']], 401); }
        $s = soap_session_create((string)$r['account']['email'], !empty($r['account']['is_admin']));
        if (!$s['ok']) soap_api_out(['ok' => false, 'error' => $s['error']], 500);
        soap_api_out(['ok' => true, 'account' => acc_public($r['account'])]);
    }

    if ($action === 'register') {
        $capToken = soap_req('captcha_token', '');
        $capAns = soap_req('captcha_answer', '');
        $capOk = false;
        $raw = base64_decode($capToken, true);
        if ($raw !== false) {
            $parts = explode(':', $raw);
            if (count($parts) === 3) {
                [$ts,$ans,$sig] = $parts;
                if (ctype_digit((string)$ts) && preg_match('/^-?\d+$/', (string)$ans)) {
                    $ts = (int)$ts;
                    $secretFile = SOAP_DATA_DIR . '/captcha_secret.txt';
                    $secret = is_file($secretFile) ? trim((string)@file_get_contents($secretFile)) : '';
                    if ($secret !== '' && abs(time() - $ts) <= 20*60) {
                        $good = hash_hmac('sha256', $ts . ':' . $ans, $secret);
                        if (hash_equals($good, $sig) && trim($capAns) === (string)$ans) $capOk = true;
                    }
                }
            }
        }
        if (!$capOk) soap_api_out(['ok' => false, 'error' => 'Неверная капча. Решите пример и попробуйте снова.'], 400);
        $r = soap_register_account(soap_req('login'), soap_req('password'), soap_req('nick'));
        if (!$r['ok']) soap_api_out(['ok' => false, 'error' => $r['error']], 400);
        $s = soap_session_create((string)$r['account']['email'], false);
        if (!$s['ok']) soap_api_out(['ok' => false, 'error' => $s['error']], 500);
        soap_api_out(['ok' => true, 'account' => acc_public($r['account'])]);
    }

    if ($action === 'logout') {
        $cur = soap_session_current();
        if ($cur) {
            // also end the chat login of this account so every page agrees
            $fp = soap_lock();
            if ($fp) {
                $accounts = soap_accounts_read();
                $email = (string)$cur['account']['email'];
                if (isset($accounts[$email])) { $accounts[$email]['chat_token'] = ''; soap_accounts_save($accounts); }
                soap_unlock($fp);
            }
        }
        soap_session_destroy();
        soap_api_out(['ok' => true]);
    }

    soap_api_out(['ok' => false, 'error' => 'Неизвестное действие'], 400);
} catch (Throwable $e) {
    soap_api_out(['ok' => false, 'error' => 'Ошибка сервера'], 500);
}
