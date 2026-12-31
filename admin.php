<?php
// admin.php — site admin panel API
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';

soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = soap_req('action', '');

// Прямой заход в admin.php из браузера (GET без action) ведёт на страницу входа
if ($action === '' && $cb === '' && $method === 'GET') {
    header('Location: admin.html', true, 302);
    exit;
}
if ($action === '') $action = 'session';

// Все изменяющие действия — только через POST (защита от CSRF по GET-ссылкам)
if ($action !== 'session' && $action !== 'me' && $method !== 'POST') {
    soap_api_out(['ok' => false, 'error' => 'Требуется POST-запрос'], 405, $cb);
}

$CHAT_DIR = soap_chat_data_dir();
$ROOMS = soap_chat_rooms();
$clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if (!soap_dir_ready()) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);

function admin_chat_rooms_meta(): array {
    global $CHAT_DIR, $ROOMS;
    $now = time();
    $out = [];
    $users = soap_json_read($CHAT_DIR . '/users.json', []);
    $onlineMap = [];
    foreach ($users as $nick => $v) {
        $t = is_array($v) ? (int)($v['t'] ?? 0) : (int)$v;
        if ($now - $t <= 65) $onlineMap[$nick] = $v;
    }
    foreach ($ROOMS as $code => $title) {
        $msgs = soap_json_read($CHAT_DIR . '/room_' . $code . '.json', []);
        $msgs = array_values(array_filter($msgs, 'is_array'));
        $last = $msgs ? $msgs[count($msgs) - 1] : null;
        $out[] = [
            'code' => $code,
            'title' => $title,
            'count' => count($msgs),
            'last' => $last ? ['nick' => (string)($last['nick'] ?? ''), 'text' => soap_mail_preview((string)($last['text'] ?? ''), 80), 't' => (int)($last['t'] ?? 0)] : null,
        ];
    }
    return [$out, array_keys($onlineMap)];
}
function admin_trim_zero(array $a): array {
    return array_values(array_filter($a, function ($v) { return $v !== '' && $v !== null; }));
}

function admin_rl_file(): string { return SOAP_DATA_DIR . '/admin_login_rl.json'; }
function admin_rl_blocked(string $ip): bool {
    $rl = soap_json_read(admin_rl_file(), []);
    $recent = array_filter((array)($rl[$ip] ?? []), function ($t) { return (int)$t > time() - 600; });
    return count($recent) >= 10;
}
function admin_rl_fail(string $ip): void {
    $fp = soap_lock('admin_login_rl.lock');
    $rl = soap_json_read(admin_rl_file(), []);
    $now = time();
    foreach ($rl as $k => $list) {
        $rl[$k] = array_values(array_filter((array)$list, function ($t) use ($now) { return (int)$t > $now - 600; }));
        if (!$rl[$k]) unset($rl[$k]);
    }
    $rl[$ip][] = $now;
    soap_json_write(admin_rl_file(), $rl);
    if ($fp) soap_unlock($fp);
}
function admin_rl_clear(string $ip): void {
    $fp = soap_lock('admin_login_rl.lock');
    if (!$fp) return;
    $rl = soap_json_read(admin_rl_file(), []);
    if (isset($rl[$ip])) { unset($rl[$ip]); soap_json_write(admin_rl_file(), $rl); }
    soap_unlock($fp);
}

try {
    // ---------- login/logout without existing admin session ----------
    if ($action === 'login') {
        if (admin_rl_blocked($clientIp)) soap_api_out(['ok' => false, 'error' => 'Слишком много попыток входа. Попробуйте через 10 минут.'], 429, $cb);
        $r = soap_authenticate(soap_req('email'), soap_req('password'));
        if (!$r['ok']) { admin_rl_fail($clientIp); soap_api_out(['ok' => false, 'error' => $r['error']], 401, $cb); }
        if (empty($r['account']['is_admin'])) { admin_rl_fail($clientIp); soap_api_out(['ok' => false, 'error' => 'Этот аккаунт не является администратором'], 403, $cb); }
        $s = soap_session_create((string)$r['account']['email'], true);
        if (!$s['ok']) soap_api_out(['ok' => false, 'error' => $s['error']], 500, $cb);
        admin_rl_clear($clientIp);
        soap_api_out(['ok' => true, 'account' => soap_public_account($r['account'])], 200, $cb);
    }
    if ($action === 'logout') {
        soap_session_destroy();
        soap_api_out(['ok' => true], 200, $cb);
    }

    $adm = soap_require_admin();
    if (empty($adm['ok'])) soap_api_out(['ok' => false, 'error' => $adm['error'], 'auth' => false], 403, $cb);
    $adminEmail = (string)$adm['account']['email'];

    if ($action === 'session' || $action === 'me') {
        soap_api_out(['ok' => true, 'account' => soap_public_account($adm['account'])], 200, $cb);
    }

    if ($action === 'stats') {
        $accounts = soap_accounts_read();
        $banned = 0; $admins = 0;
        foreach ($accounts as $acc) {
            if (!is_array($acc)) continue;
            if (!empty($acc['banned'])) $banned++;
            if (!empty($acc['is_admin'])) $admins++;
        }
        [$rooms, $online] = admin_chat_rooms_meta();
        $nicks = soap_json_read(SOAP_NICKS_FILE, []);
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        $chatMsgs = 0;
        foreach ($rooms as $r) $chatMsgs += (int)$r['count'];
        soap_api_out(['ok' => true, 'stats' => [
            'accounts' => count($accounts),
            'banned' => $banned,
            'admins' => $admins,
            'nicks' => count($nicks),
            'chat_messages' => $chatMsgs,
            'chat_online' => count($online),
            'online_users' => $online,
            'nick_bans' => count($bans['nicks'] ?? []),
            'ip_bans' => count($bans['ips'] ?? []),
        ]], 200, $cb);
    }

    if ($action === 'accounts') {
        $accounts = soap_accounts_read();
        $out = [];
        foreach ($accounts as $email => $acc) {
            if (!is_array($acc)) continue;
            $p = soap_public_account($acc);
            $p['ban_reason'] = (string)($acc['ban_reason'] ?? '');
            $p['has_chat_token'] = ((string)($acc['chat_token'] ?? '')) !== '';
            $out[] = $p;
        }
        usort($out, function ($a, $b) { return ($b['created'] ?? 0) <=> ($a['created'] ?? 0); });
        soap_api_out(['ok' => true, 'accounts' => $out], 200, $cb);
    }

    if ($action === 'account_ban') {
        $email = soap_normalize_email(soap_req('email'));
        $ban = soap_req('ban', '1') === '1';
        $reason = soap_clean_line(soap_req('reason', ''), 200);
        if ($email === '') soap_api_out(['ok' => false, 'error' => 'Неверный логин'], 400, $cb);
        if ($ban && $email === $adminEmail) soap_api_out(['ok' => false, 'error' => 'Нельзя заблокировать самого себя'], 400, $cb);
        $fp = soap_lock();
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);
        $accounts = soap_accounts_read();
        if (!isset($accounts[$email])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Аккаунт не найден'], 404, $cb); }
        if ($ban && !empty($accounts[$email]['is_admin'])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Нельзя заблокировать администратора'], 400, $cb); }
        $accounts[$email]['banned'] = $ban;
        $accounts[$email]['ban_reason'] = $ban ? $reason : '';
        if ($ban) $accounts[$email]['chat_token'] = '';
        soap_accounts_save($accounts);
        soap_unlock($fp);
        soap_api_out(['ok' => true, 'email' => $email, 'banned' => $ban], 200, $cb);
    }

    if ($action === 'account_delete') {
        $email = soap_normalize_email(soap_req('email'));
        if ($email === '') soap_api_out(['ok' => false, 'error' => 'Неверный логин'], 400, $cb);
        if ($email === $adminEmail) soap_api_out(['ok' => false, 'error' => 'Нельзя удалить самого себя'], 400, $cb);
        $fp = soap_lock();
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);
        $accounts = soap_accounts_read();
        if (!isset($accounts[$email])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Аккаунт не найден'], 404, $cb); }
        if (!empty($accounts[$email]['is_admin'])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Нельзя удалить администратора'], 400, $cb); }
        unset($accounts[$email]);
        soap_accounts_save($accounts);
        $nicks = soap_json_read(SOAP_NICKS_FILE, []);
        foreach ($nicks as $k => $o) {
            if (is_array($o) && strcasecmp((string)($o['email'] ?? ''), $email) === 0) unset($nicks[$k]);
        }
        soap_json_write(SOAP_NICKS_FILE, $nicks);
        soap_unlock($fp);
        soap_api_out(['ok' => true, 'email' => $email], 200, $cb);
    }

    if ($action === 'chat_rooms') {
        [$rooms, $online] = admin_chat_rooms_meta();
        soap_api_out(['ok' => true, 'rooms' => $rooms, 'online' => $online], 200, $cb);
    }

    if ($action === 'chat_messages') {
        $room = soap_req('room', 'general');
        if (!isset($ROOMS[$room])) soap_api_out(['ok' => false, 'error' => 'Комната не найдена'], 404, $cb);
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if ($fp) flock($fp, LOCK_EX);
        $msgs = soap_json_read($CHAT_DIR . '/room_' . $room . '.json', []);
        $users = soap_json_read($CHAT_DIR . '/users.json', []);
        if ($fp) { flock($fp, LOCK_UN); fclose($fp); }
        $now = time();
        $online = [];
        foreach ($users as $nick => $v) {
            $t = is_array($v) ? (int)($v['t'] ?? 0) : (int)$v;
            if ($now - $t <= 65) $online[] = ['nick' => (string)$nick, 'room' => is_array($v) ? (string)($v['room'] ?? '') : '', 't' => $t];
        }
        usort($online, function ($a, $b) { return strcasecmp($a['nick'], $b['nick']); });
        soap_api_out(['ok' => true, 'room' => $room, 'title' => $ROOMS[$room], 'messages' => array_values(array_filter($msgs, 'is_array')), 'online' => $online], 200, $cb);
    }

    if ($action === 'chat_delete') {
        $room = soap_req('room', 'general');
        $id = (int)soap_req('id', '0');
        if (!isset($ROOMS[$room])) soap_api_out(['ok' => false, 'error' => 'Комната не найдена'], 404, $cb);
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        $file = $CHAT_DIR . '/room_' . $room . '.json';
        $msgs = soap_json_read($file, []);
        $newMsgs = []; $removed = false;
        foreach ($msgs as $m) {
            if (is_array($m) && (int)($m['id'] ?? 0) === $id) { $removed = true; continue; }
            $newMsgs[] = $m;
        }
        if ($removed) {
            soap_json_write($file, $newMsgs);
            $meta = soap_json_read($CHAT_DIR . '/deleted.json', []);
            if (!isset($meta[$room]) || !is_array($meta[$room])) $meta[$room] = ['ids' => [], 'clear' => 0];
            $ids = isset($meta[$room]['ids']) && is_array($meta[$room]['ids']) ? $meta[$room]['ids'] : [];
            $ids[] = $id;
            $ids = array_values(array_unique(array_map('intval', $ids)));
            if (count($ids) > 300) $ids = array_slice($ids, -300);
            $meta[$room]['ids'] = $ids;
            soap_json_write($CHAT_DIR . '/deleted.json', $meta);
        }
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => $removed, 'removed' => $removed, 'error' => $removed ? null : 'Сообщение не найдено'], 200, $cb);
    }

    if ($action === 'chat_clear') {
        $room = soap_req('room', 'general');
        if (!isset($ROOMS[$room])) soap_api_out(['ok' => false, 'error' => 'Комната не найдена'], 404, $cb);
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        soap_json_write($CHAT_DIR . '/room_' . $room . '.json', []);
        $meta = soap_json_read($CHAT_DIR . '/deleted.json', []);
        $meta[$room] = ['ids' => [], 'clear' => time()];
        soap_json_write($CHAT_DIR . '/deleted.json', $meta);
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => true, 'room' => $room], 200, $cb);
    }

    if ($action === 'room_add') {
        $code = strtolower(trim(soap_req('code', '')));
        $title = soap_clean_line(soap_req('title', ''), 40);
        if (!preg_match('/^[a-z0-9_-]{2,20}$/', $code)) soap_api_out(['ok' => false, 'error' => 'Код комнаты: 2–20 символов (a–z, 0–9, _ -)'], 400, $cb);
        if ($title === '') soap_api_out(['ok' => false, 'error' => 'Укажите название комнаты'], 400, $cb);
        $fp = soap_lock();
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);
        $rooms = soap_chat_rooms();
        if (isset($rooms[$code])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Комната «' . $code . '» уже существует'], 400, $cb); }
        $rooms[$code] = $title;
        $ok = soap_chat_rooms_save($rooms);
        soap_unlock($fp);
        if (!$ok) soap_api_out(['ok' => false, 'error' => 'Не удалось сохранить комнату'], 500, $cb);
        soap_api_out(['ok' => true, 'code' => $code, 'title' => $title], 200, $cb);
    }

    if ($action === 'room_edit') {
        $code = strtolower(trim(soap_req('code', '')));
        $title = soap_clean_line(soap_req('title', ''), 40);
        if (!preg_match('/^[a-z0-9_-]{2,20}$/', $code)) soap_api_out(['ok' => false, 'error' => 'Неверный код комнаты'], 400, $cb);
        if ($title === '') soap_api_out(['ok' => false, 'error' => 'Укажите название комнаты'], 400, $cb);
        $fp = soap_lock();
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);
        $rooms = soap_chat_rooms();
        if (!isset($rooms[$code])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Комната не найдена'], 404, $cb); }
        $rooms[$code] = $title;
        $ok = soap_chat_rooms_save($rooms);
        soap_unlock($fp);
        if (!$ok) soap_api_out(['ok' => false, 'error' => 'Не удалось сохранить комнату'], 500, $cb);
        soap_api_out(['ok' => true, 'code' => $code, 'title' => $title], 200, $cb);
    }

    if ($action === 'room_del') {
        $code = strtolower(trim(soap_req('code', '')));
        if (!preg_match('/^[a-z0-9_-]{2,20}$/', $code)) soap_api_out(['ok' => false, 'error' => 'Неверный код комнаты'], 400, $cb);
        if ($code === 'general') soap_api_out(['ok' => false, 'error' => 'Нельзя удалить основную комнату'], 400, $cb);
        $fp = soap_lock();
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'Хранилище недоступно'], 500, $cb);
        $rooms = soap_chat_rooms();
        if (!isset($rooms[$code])) { soap_unlock($fp); soap_api_out(['ok' => false, 'error' => 'Комната не найдена'], 404, $cb); }
        unset($rooms[$code]);
        $ok = soap_chat_rooms_save($rooms);
        soap_unlock($fp);
        if (!$ok) soap_api_out(['ok' => false, 'error' => 'Не удалось сохранить список комнат'], 500, $cb);
        // убрать сообщения и служебные данные комнаты
        @unlink($CHAT_DIR . '/room_' . $code . '.json');
        $seq = soap_json_read($CHAT_DIR . '/seq.json', []);
        if (isset($seq[$code])) { unset($seq[$code]); soap_json_write($CHAT_DIR . '/seq.json', $seq); }
        $meta = soap_json_read($CHAT_DIR . '/deleted.json', []);
        if (isset($meta[$code])) { unset($meta[$code]); soap_json_write($CHAT_DIR . '/deleted.json', $meta); }
        soap_api_out(['ok' => true, 'code' => $code], 200, $cb);
    }

    if ($action === 'bans') {
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        $nicks = [];
        foreach (($bans['nicks'] ?? []) as $k => $v) {
            if (!is_array($v)) continue;
            $nicks[] = ['key' => (string)$k, 'nick' => (string)($v['nick'] ?? $k), 'reason' => (string)($v['reason'] ?? ''), 't' => (int)($v['t'] ?? 0)];
        }
        $ips = [];
        foreach (($bans['ips'] ?? []) as $k => $v) {
            if (!is_array($v)) continue;
            $ips[] = ['ip' => (string)$k, 'reason' => (string)($v['reason'] ?? ''), 't' => (int)($v['t'] ?? 0)];
        }
        soap_api_out(['ok' => true, 'nicks' => $nicks, 'ips' => $ips], 200, $cb);
    }

    if ($action === 'ban_nick') {
        $nick = soap_clean_line(soap_req('nick', ''), 40);
        if (!soap_valid_nick($nick)) soap_api_out(['ok' => false, 'error' => 'Неверный ник'], 400, $cb);
        $reason = soap_clean_line(soap_req('reason', ''), 200);
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        if (!isset($bans['nicks']) || !is_array($bans['nicks'])) $bans['nicks'] = [];
        if (!isset($bans['ips']) || !is_array($bans['ips'])) $bans['ips'] = [];
        $bans['nicks'][soap_lower_nick($nick)] = ['nick' => $nick, 'reason' => $reason, 't' => time()];
        soap_json_write($CHAT_DIR . '/bans.json', $bans);
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => true], 200, $cb);
    }

    if ($action === 'unban_nick') {
        $key = soap_lower_nick(soap_req('key', soap_req('nick', '')));
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        if (isset($bans['nicks'][$key])) unset($bans['nicks'][$key]);
        soap_json_write($CHAT_DIR . '/bans.json', $bans);
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => true], 200, $cb);
    }

    if ($action === 'ban_ip') {
        $ip = trim(soap_req('ip', ''));
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) soap_api_out(['ok' => false, 'error' => 'Неверный IP-адрес'], 400, $cb);
        $reason = soap_clean_line(soap_req('reason', ''), 200);
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        if (!isset($bans['nicks']) || !is_array($bans['nicks'])) $bans['nicks'] = [];
        if (!isset($bans['ips']) || !is_array($bans['ips'])) $bans['ips'] = [];
        $bans['ips'][$ip] = ['reason' => $reason, 't' => time()];
        soap_json_write($CHAT_DIR . '/bans.json', $bans);
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => true], 200, $cb);
    }

    if ($action === 'unban_ip') {
        $ip = trim(soap_req('ip', ''));
        $fp = @fopen($CHAT_DIR . '/chat.lock', 'c');
        if (!$fp) soap_api_out(['ok' => false, 'error' => 'lock error'], 500, $cb);
        flock($fp, LOCK_EX);
        $bans = soap_json_read($CHAT_DIR . '/bans.json', []);
        if (isset($bans['ips'][$ip])) unset($bans['ips'][$ip]);
        soap_json_write($CHAT_DIR . '/bans.json', $bans);
        flock($fp, LOCK_UN); fclose($fp);
        soap_api_out(['ok' => true], 200, $cb);
    }

    if ($action === 'maintenance_get') {
        soap_api_out(['ok' => true, 'maintenance' => soap_maintenance_get()], 200, $cb);
    }

    if ($action === 'maintenance_set') {
        $on = soap_req('on', '0') === '1';
        if (!soap_maintenance_set($on, $adminEmail)) soap_api_out(['ok' => false, 'error' => 'Не удалось сохранить настройку'], 500, $cb);
        soap_api_out(['ok' => true, 'maintenance' => soap_maintenance_get()], 200, $cb);
    }

    if ($action === 'meta_get') {
        soap_api_out(['ok' => true, 'meta' => soap_site_meta_get()], 200, $cb);
    }

    if ($action === 'notice_add') {
        $text = soap_clean_line(soap_req('text', ''), 300);
        $type = soap_clean_line(soap_req('type', 'info'), 20);
        if ($text === '') soap_api_out(['ok' => false, 'error' => 'Введите текст объявления'], 400, $cb);
        if (!in_array($type, ['info','warn','danger','ok'], true)) $type = 'info';
        $fp = soap_lock('site_meta.lock');
        $meta = soap_site_meta_get();
        $notices = $meta['notices'];
        $id = (int)(time() . rand(10,99));
        $notices[] = ['id'=>$id,'text'=>$text,'type'=>$type,'t'=>time(),'by'=>$adminEmail];
        $meta['notices'] = array_values($notices);
        $ok = soap_site_meta_save($meta);
        if ($fp) soap_unlock($fp);
        if (!$ok) soap_api_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500, $cb);
        soap_api_out(['ok'=>true,'meta'=>soap_site_meta_get()], 200, $cb);
    }

    if ($action === 'notice_delete') {
        $id = (int)soap_req('id','0');
        $fp = soap_lock('site_meta.lock');
        $meta = soap_site_meta_get();
        $n = [];
        foreach ($meta['notices'] as $it) { if ((int)($it['id']??0) !== $id) $n[]=$it; }
        $meta['notices'] = array_values($n);
        $ok = soap_site_meta_save($meta);
        if ($fp) soap_unlock($fp);
        if (!$ok) soap_api_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500, $cb);
        soap_api_out(['ok'=>true,'meta'=>soap_site_meta_get()], 200, $cb);
    }

    if ($action === 'countdown_add') {
        $title = soap_clean_line(soap_req('title',''), 120);
        $date = soap_clean_line(soap_req('date',''), 30); // YYYY-MM-DD or YYYY-MM-DDTHH:MM
        if ($title === '') soap_api_out(['ok'=>false,'error'=>'Введите название отсчёта'], 400, $cb);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2})?$/', $date)) soap_api_out(['ok'=>false,'error'=>'Дата: ГГГГ-ММ-ДД или ГГГГ-ММ-ДДTЧЧ:ММ'], 400, $cb);
        $ts = strtotime($date);
        if ($ts === false) soap_api_out(['ok'=>false,'error'=>'Некорректная дата'], 400, $cb);
        $fp = soap_lock('site_meta.lock');
        $meta = soap_site_meta_get();
        $items = $meta['countdowns'];
        $id = (int)(time() . rand(10,99));
        $items[] = ['id'=>$id,'title'=>$title,'date'=>$date,'ts'=>$ts,'t'=>time(),'by'=>$adminEmail];
        $meta['countdowns'] = array_values($items);
        $ok = soap_site_meta_save($meta);
        if ($fp) soap_unlock($fp);
        if (!$ok) soap_api_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500, $cb);
        soap_api_out(['ok'=>true,'meta'=>soap_site_meta_get()], 200, $cb);
    }

    if ($action === 'countdown_delete') {
        $id = (int)soap_req('id','0');
        $fp = soap_lock('site_meta.lock');
        $meta = soap_site_meta_get();
        $n = [];
        foreach ($meta['countdowns'] as $it) { if ((int)($it['id']??0) !== $id) $n[]=$it; }
        $meta['countdowns'] = array_values($n);
        $ok = soap_site_meta_save($meta);
        if ($fp) soap_unlock($fp);
        if (!$ok) soap_api_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500, $cb);
        soap_api_out(['ok'=>true,'meta'=>soap_site_meta_get()], 200, $cb);
    }

    soap_api_out(['ok' => false, 'error' => 'Неизвестное действие'], 400, $cb);
} catch (Throwable $e) {
    soap_api_out(['ok' => false, 'error' => 'Ошибка сервера: ' . $e->getMessage()], 500, $cb);
}
