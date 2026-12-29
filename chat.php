<?php
// chat.php — retro chat backend (JSON + JSONP), file storage outside webroot
// + account login / nick reservation (login@soap.mail) + admin message moderation
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';

$DATA_DIR = soap_chat_data_dir();
$ROOMS = soap_chat_rooms();
$MAX_MSGS = 150;
$ONLINE_TTL = 65;

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store, no-cache, must-revalidate');

$cb = isset($_GET['callback']) ? (string)$_GET['callback'] : '';
if (!preg_match('/^[A-Za-z_$][A-Za-z0-9_$.]{0,63}$/', $cb)) $cb = '';

function chat_out(array $data): void {
    global $cb;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) $json = '{"ok":false,"error":"json encode error"}';
    if ($cb !== '') {
        header('Content-Type: application/javascript; charset=utf-8');
        echo $cb . '(' . $json . ');';
    } else {
        header('Content-Type: application/json; charset=utf-8');
        echo $json;
    }
    exit;
}
function chat_err(string $msg, array $extra = []): void {
    chat_out(array_merge(['ok' => false, 'error' => $msg], $extra));
}
function chat_param(string $name, string $default = ''): string {
    if (isset($_POST[$name]) && is_string($_POST[$name])) return $_POST[$name];
    if (isset($_GET[$name]) && is_string($_GET[$name])) return $_GET[$name];
    return $default;
}
function chat_ip(): string {
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}
function chat_read_json(string $file): array {
    if (!is_file($file)) return [];
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function chat_write_json(string $file, array $data): bool {
    $tmp = $file . '.tmp' . getmypid() . '.' . bin2hex(random_bytes(3));
    $raw = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($raw === false) return false;
    if (@file_put_contents($tmp, $raw, LOCK_EX) === false) return false;
    if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
    return true;
}

if (!is_dir($DATA_DIR)) @mkdir($DATA_DIR, 0777, true);
if (!is_dir($DATA_DIR) || !is_writable($DATA_DIR)) {
    chat_err('chat storage is not writable');
}

$action = chat_param('action', 'poll');

// ---------- account registration / login actions (no chat lock needed; library uses account lock) ----------
if ($action === 'register_start') {
    $r = soap_chat_register_start(chat_param('email'), chat_param('password'), chat_param('nick'));
    if (!empty($r['ok'])) $r['canAdmin'] = !empty($r['is_admin']);
    chat_out($r);
}
if ($action === 'login') {
    $r = soap_chat_login(chat_param('email'), chat_param('password'));
    if (!empty($r['ok'])) $r['canAdmin'] = !empty($r['is_admin']);
    chat_out($r);
}
if ($action === 'logout') {
    $r = soap_chat_logout(chat_param('token'));
    chat_out($r);
}
// site login (cookie soap_sid from login.html) -> chat token, so one login works everywhere
if ($action === 'sso') {
    $cur = soap_session_current();
    if (!$cur) chat_out(['ok' => false, 'auth' => false]);
    $acc = $cur['account'];
    $nick = (string)($acc['nick'] ?? '');
    if ($nick === '') chat_out(['ok' => false, 'auth' => true, 'error' => 'У аккаунта нет ника для чата']);
    $tok = bin2hex(random_bytes(32));
    $fp = soap_lock();
    if (!$fp) chat_err('Хранилище недоступно');
    $accounts = soap_accounts_read();
    $email = (string)$acc['email'];
    if (isset($accounts[$email])) { $accounts[$email]['chat_token'] = $tok; soap_accounts_save($accounts); }
    soap_unlock($fp);
    chat_out(['ok' => true, 'token' => $tok, 'email' => $email, 'nick' => $nick, 'is_admin' => !empty($acc['is_admin']), 'canAdmin' => !empty($acc['is_admin'])]);
}
if ($action === 'me') {
    $acc = soap_chat_account_by_token(chat_param('token'));
    if (!$acc) chat_out(['ok' => false, 'auth' => false, 'error' => 'Сессия не найдена']);
    chat_out(['ok' => true, 'email' => $acc['email'], 'nick' => $acc['nick'], 'is_admin' => !empty($acc['is_admin']), 'canAdmin' => !empty($acc['is_admin'])]);
}

$room = isset($_GET['room']) ? (string)$_GET['room'] : 'general';
if (!isset($ROOMS[$room])) $room = 'general';
$roomTitle = $ROOMS[$room];

$lockFp = @fopen($DATA_DIR . '/chat.lock', 'c');
if (!$lockFp) chat_err('lock error');
flock($lockFp, LOCK_EX);

$usersFile = $DATA_DIR . '/users.json';
$roomFile = $DATA_DIR . '/room_' . $room . '.json';
$users = chat_read_json($usersFile);
$now = time();
foreach ($users as $k => $v) {
    $t = is_array($v) ? (int)($v['t'] ?? 0) : (int)$v;
    if ($now - $t > $ONLINE_TTL) unset($users[$k]);
}

$nick = isset($_GET['nick']) ? soap_clean_line((string)$_GET['nick'], 40) : '';
if ($nick === '') $nick = soap_clean_line(chat_param('nick'), 40);
$nickOk = soap_valid_nick($nick);
$bans = chat_read_json($DATA_DIR . '/bans.json');
if (!isset($bans['nicks']) || !is_array($bans['nicks'])) $bans['nicks'] = [];
if (!isset($bans['ips']) || !is_array($bans['ips'])) $bans['ips'] = [];

$token = chat_param('token');
$authAcc = null;
if ($token !== '') $authAcc = soap_chat_account_by_token($token);
$cookieSess = soap_session_current();
$cookieAdmin = $cookieSess && !empty($cookieSess['account']['is_admin']);
$isAdmin = $cookieAdmin || ($authAcc && !empty($authAcc['is_admin']));

if ($action === 'send') {
    $ip = chat_ip();
    if (isset($bans['ips'][$ip])) {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Ваш IP-адрес заблокирован в чате' . (!empty($bans['ips'][$ip]['reason']) ? ': ' . $bans['ips'][$ip]['reason'] : ''));
    }
    $nickKey = soap_lower_nick($nick);
    if (isset($bans['nicks'][$nickKey])) {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Этот ник заблокирован в чате' . (!empty($bans['nicks'][$nickKey]['reason']) ? ': ' . $bans['nicks'][$nickKey]['reason'] : ''));
    }
    if ($token !== '') {
        if (!$authAcc) {
            flock($lockFp, LOCK_UN); fclose($lockFp);
            chat_err('Вход в чат устарел. Войдите снова.');
        }
        $accNick = (string)($authAcc['nick'] ?? '');
        if ($accNick === '' || soap_lower_nick($accNick) !== $nickKey) {
            flock($lockFp, LOCK_UN); fclose($lockFp);
            chat_err('За вашим аккаунтом закреплён ник «' . $accNick . '». Используйте его.');
        }
    } else {
        $owner = soap_nick_owner($nick);
        if ($owner) {
            flock($lockFp, LOCK_UN); fclose($lockFp);
            chat_err('Ник «' . $nick . '» закреплён за аккаунтом. Войдите в чат, чтобы писать под ним.');
        }
    }
    $rlFile = $DATA_DIR . '/rl_' . md5($ip) . '.json';
    $rl = chat_read_json($rlFile);
    $recent = [];
    foreach ($rl as $ts) {
        if (is_numeric($ts) && (int)$ts > $now - 60) $recent[] = (int)$ts;
    }
    if (count($recent) >= 20) {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Слишком часто! Подождите минуту.');
    }
    $rawText = isset($_GET['text']) ? (string)$_GET['text'] : chat_param('text');
    $text = soap_clean_text($rawText, 2000);
    $text = strip_tags($text);
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = trim((string)$text);
    if (!$nickOk) {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Ник: 2–20 символов (буквы, цифры, пробел, _ . -)');
    }
    if ($text === '') {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Пустое сообщение');
    }
    if (!preg_match('/^.{1,400}$/us', $text)) {
        flock($lockFp, LOCK_UN); fclose($lockFp);
        chat_err('Слишком длинное сообщение (макс. 400 символов)');
    }

    $messages = chat_read_json($roomFile);
    $maxId = 0;
    foreach ($messages as $m) {
        if (isset($m['id']) && (int)$m['id'] > $maxId) $maxId = (int)$m['id'];
    }
    $seq = chat_read_json($DATA_DIR . '/seq.json');
    $nextId = max((int)($seq[$room] ?? 0), $maxId) + 1;
    $seq[$room] = $nextId;
    chat_write_json($DATA_DIR . '/seq.json', $seq);
    $msg = [
        'id' => $nextId,
        'nick' => $nick,
        'text' => $text,
        't' => $now,
        'time' => date('H:i', $now),
    ];
    if ($authAcc) $msg['reg'] = 1;
    $messages[] = $msg;
    if (count($messages) > $MAX_MSGS) $messages = array_slice($messages, -$MAX_MSGS);
    chat_write_json($roomFile, $messages);

    $recent[] = $now;
    chat_write_json($rlFile, $recent);

    $users[$nick] = ['t' => $now, 'room' => $room];
    chat_write_json($usersFile, $users);

    flock($lockFp, LOCK_UN); fclose($lockFp);
    chat_out(['ok' => true, 'message' => $msg, 'room' => $room]);
}

if ($action === 'admin_delete') {
    if (!$isAdmin) { flock($lockFp, LOCK_UN); fclose($lockFp); chat_err('Требуются права администратора'); }
    $delRoom = chat_param('room', $room);
    if (!isset($ROOMS[$delRoom])) { flock($lockFp, LOCK_UN); fclose($lockFp); chat_err('Комната не найдена'); }
    $delId = (int)chat_param('id', '0');
    $file = $DATA_DIR . '/room_' . $delRoom . '.json';
    $messages = chat_read_json($file);
    $newMessages = [];
    $removed = false;
    foreach ($messages as $m) {
        if (is_array($m) && (int)($m['id'] ?? 0) === $delId) { $removed = true; continue; }
        $newMessages[] = $m;
    }
    if ($removed) {
        chat_write_json($file, $newMessages);
        $meta = chat_read_json($DATA_DIR . '/deleted.json');
        if (!isset($meta[$delRoom]) || !is_array($meta[$delRoom])) $meta[$delRoom] = ['ids' => [], 'clear' => 0];
        $ids = isset($meta[$delRoom]['ids']) && is_array($meta[$delRoom]['ids']) ? $meta[$delRoom]['ids'] : [];
        $ids[] = $delId;
        $ids = array_values(array_unique(array_map('intval', $ids)));
        if (count($ids) > 300) $ids = array_slice($ids, -300);
        $meta[$delRoom]['ids'] = $ids;
        chat_write_json($DATA_DIR . '/deleted.json', $meta);
    }
    flock($lockFp, LOCK_UN); fclose($lockFp);
    chat_out(['ok' => true, 'removed' => $removed, 'id' => $delId, 'room' => $delRoom]);
}

if ($action === 'admin_clear') {
    if (!$isAdmin) { flock($lockFp, LOCK_UN); fclose($lockFp); chat_err('Требуются права администратора'); }
    $delRoom = chat_param('room', $room);
    if (!isset($ROOMS[$delRoom])) { flock($lockFp, LOCK_UN); fclose($lockFp); chat_err('Комната не найдена'); }
    chat_write_json($DATA_DIR . '/room_' . $delRoom . '.json', []);
    $meta = chat_read_json($DATA_DIR . '/deleted.json');
    $meta[$delRoom] = ['ids' => [], 'clear' => time()];
    chat_write_json($DATA_DIR . '/deleted.json', $meta);
    flock($lockFp, LOCK_UN); fclose($lockFp);
    chat_out(['ok' => true, 'room' => $delRoom, 'clear' => $meta[$delRoom]['clear']]);
}

if ($action === 'poll' || $action === 'init') {
    $since = isset($_GET['since']) ? (int)$_GET['since'] : 0;
    if ($nickOk) {
        $users[$nick] = ['t' => $now, 'room' => $room];
        chat_write_json($usersFile, $users);
    }
    $messages = chat_read_json($roomFile);
    $maxId = 0;
    foreach ($messages as $m) {
        if (isset($m['id']) && (int)$m['id'] > $maxId) $maxId = (int)$m['id'];
    }
    $seq = chat_read_json($DATA_DIR . '/seq.json');
    $lastId = max($maxId, (int)($seq[$room] ?? 0));
    if ($since > 0) {
        $out = [];
        foreach ($messages as $m) {
            if ((int)($m['id'] ?? 0) > $since) $out[] = $m;
        }
    } else {
        $out = array_slice($messages, -60);
    }
    $meta = chat_read_json($DATA_DIR . '/deleted.json');
    $roomMeta = isset($meta[$room]) && is_array($meta[$room]) ? $meta[$room] : [];
    $deleted = isset($roomMeta['ids']) && is_array($roomMeta['ids']) ? array_values(array_map('intval', $roomMeta['ids'])) : [];
    $clear = (int)($roomMeta['clear'] ?? 0);
    $me = null;
    if ($authAcc) {
        $me = ['email' => $authAcc['email'], 'nick' => $authAcc['nick'], 'is_admin' => !empty($authAcc['is_admin'])];
    }
    $online = array_keys($users);
    sort($online, SORT_NATURAL | SORT_FLAG_CASE);
    $roomsList = [];
    foreach ($ROOMS as $rCode => $rTitle) $roomsList[] = ['code' => $rCode, 'title' => $rTitle];
    flock($lockFp, LOCK_UN); fclose($lockFp);
    chat_out([
        'ok' => true,
        'room' => $room,
        'roomTitle' => $roomTitle,
        'rooms' => $roomsList,
        'messages' => $out,
        'lastId' => $lastId,
        'users' => array_values($online),
        'online' => count($online),
        'serverTime' => $now,
        'deleted' => $deleted,
        'clear' => $clear,
        'me' => $me,
        'canAdmin' => $isAdmin,
        'authOk' => $token === '' ? null : ($authAcc !== null),
    ]);
}

flock($lockFp, LOCK_UN); fclose($lockFp);
chat_err('unknown action');
