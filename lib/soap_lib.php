<?php
// soap_lib.php — общая библиотека аккаунтов и сессий для сайта, чата и админ-панели.
// Данные хранятся в JSON-файлах вне webroot (flock, без SQLite и mbstring).
declare(strict_types=1);

if (!defined('SOAP_DATA_DIR')) {
    $soap_data_dir = getenv('SOAP_DATA_DIR');
    if (!$soap_data_dir) {
        $soap_data_dir = is_dir('/home/user/soap_mail_data')
            ? '/home/user/soap_mail_data'
            : dirname(__DIR__) . '/data/mail';
    }
    define('SOAP_DATA_DIR', rtrim($soap_data_dir, '/'));
    define('SOAP_ACCOUNTS_FILE', SOAP_DATA_DIR . '/accounts.json');
    define('SOAP_NICKS_FILE', SOAP_DATA_DIR . '/nicks.json');
    define('SOAP_SESSIONS_FILE', SOAP_DATA_DIR . '/sessions.json');
    define('SOAP_MAIL_DOMAIN', 'soap.mail');
    define('SOAP_LEGACY_DOMAIN', 'ynd.su'); // old logins still accepted on input
    define('SOAP_SESSION_TTL', 604800);    // 7 days
}

// Каталог данных чата: SOAP_CHAT_DIR -> /home/user/soap_chat_data (если есть) -> ./data/chat
function soap_chat_data_dir(): string {
    $dir = getenv('SOAP_CHAT_DIR');
    if (!$dir) {
        $dir = is_dir('/home/user/soap_chat_data')
            ? '/home/user/soap_chat_data'
            : dirname(__DIR__) . '/data/chat';
    }
    return rtrim($dir, '/');
}

function soap_dir_ready(): bool {
    if (!is_dir(SOAP_DATA_DIR)) @mkdir(SOAP_DATA_DIR, 0775, true);
    return is_dir(SOAP_DATA_DIR) && is_writable(SOAP_DATA_DIR);
}

function soap_lock(string $name = 'mail.lock') {
    if (!soap_dir_ready()) return null;
    $fp = @fopen(SOAP_DATA_DIR . '/' . $name, 'c');
    if (!$fp) return null;
    if (!@flock($fp, LOCK_EX)) { fclose($fp); return null; }
    return $fp;
}
function soap_unlock($fp): void {
    if ($fp) { @flock($fp, LOCK_UN); @fclose($fp); }
}

function soap_json_read(string $file, array $default = []): array {
    if (!is_file($file)) return $default;
    $raw = @file_get_contents($file);
    if ($raw === false || $raw === '') return $default;
    $d = json_decode($raw, true);
    return is_array($d) ? $d : $default;
}
function soap_json_write(string $file, array $data): bool {
    $dir = dirname($file);
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $raw = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($raw === false) return false;
    $tmp = $file . '.tmp.' . getmypid() . '.' . bin2hex(random_bytes(3));
    if (@file_put_contents($tmp, $raw, LOCK_EX) === false) return false;
    if (!@rename($tmp, $file)) { @unlink($tmp); return false; }
    return true;
}

function soap_utf8_clean(string $s): string {
    if (function_exists('iconv')) {
        $c = @iconv('UTF-8', 'UTF-8//IGNORE', $s);
        if ($c !== false) $s = $c;
    }
    return $s;
}
function soap_clean_line(string $s, int $maxLen = 200): string {
    $s = soap_utf8_clean($s);
    $s = strip_tags($s);
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s);
    $s = preg_replace('/\s+/u', ' ', (string)$s);
    $s = trim((string)$s);
    if ($s !== '' && !preg_match('/^.{0,' . $maxLen . '}$/us', $s)) {
        if (preg_match('/^.{0,' . $maxLen . '}/us', $s, $m)) $s = $m[0];
    }
    return $s;
}
function soap_clean_text(string $s, int $maxBytes = 200000): string {
    $s = soap_utf8_clean($s);
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s);
    $s = trim((string)$s);
    if (strlen($s) > $maxBytes) {
        $s = substr($s, 0, $maxBytes);
        if (function_exists('iconv')) { $c = @iconv('UTF-8', 'UTF-8//IGNORE', $s); if ($c !== false) $s = $c; }
        $s = rtrim($s);
    }
    return $s;
}
function soap_lower_nick(string $s): string {
    static $map = null;
    if ($map === null) {
        $map = [];
        $upper = ['А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П','Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я'];
        $lower = ['а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п','р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я'];
        for ($i = 0; $i < count($upper); $i++) $map[$upper[$i]] = $lower[$i];
        for ($c = 65; $c <= 90; $c++) $map[chr($c)] = strtolower(chr($c));
    }
    return strtr(soap_utf8_clean($s), $map);
}
function soap_valid_nick(string $nick): bool {
    return (bool)preg_match('/^[\p{L}\p{N} _.\-]{2,20}$/u', $nick);
}

function soap_valid_local(string $local): bool {
    return (bool)preg_match('/^[a-z0-9][a-z0-9._-]{1,19}$/', $local);
}
function soap_reserved_local(string $local): bool {
    static $res = ['admin','administrator','postmaster','mailer-daemon','mailerdaemon','nobody','root','www-data','system','soap','robot','support','abuse','hostmaster','webmaster','no-reply','noreply'];
    return in_array($local, $res, true);
}
function soap_normalize_email(string $input, bool $appendDomain = true): string {
    $input = trim(soap_lower_nick($input));
    if ($input === '') return '';
    if (strpos($input, '@') === false) {
        if (!$appendDomain) return '';
        $local = $input;
    } else {
        $parts = explode('@', $input);
        if (count($parts) !== 2) return '';
        [$local, $domain] = $parts;
        if ($domain !== SOAP_MAIL_DOMAIN && $domain !== SOAP_LEGACY_DOMAIN) return '';
    }
    if (!soap_valid_local($local) || soap_reserved_local($local)) return '';
    return $local . '@' . SOAP_MAIL_DOMAIN;
}
function soap_local_part(string $email): string {
    $p = explode('@', $email, 2);
    return $p[0] ?? $email;
}

function soap_accounts_read(): array { return soap_json_read(SOAP_ACCOUNTS_FILE, []); }
function soap_accounts_save(array $accounts): bool { return soap_json_write(SOAP_ACCOUNTS_FILE, $accounts); }
function soap_public_account(array $acc): array {
    $email = (string)($acc['email'] ?? '');
    $avatarFile = (string)($acc['avatar'] ?? '');
    $out = [
        'email' => $email,
        'local' => soap_local_part($email),
        'nick' => (string)($acc['nick'] ?? ''),
        'is_admin' => !empty($acc['is_admin']),
        'verified' => !empty($acc['verified']),
        'banned' => !empty($acc['banned']),
        'created' => (int)($acc['created'] ?? 0),
        'first_name' => (string)($acc['first_name'] ?? ''),
        'last_name' => (string)($acc['last_name'] ?? ''),
        'birth_date' => (string)($acc['birth_date'] ?? ''),
        'avatar' => $avatarFile,
        'avatar_rev' => (int)($acc['avatar_rev'] ?? 0),
    ];
    $out['has_avatar'] = $avatarFile !== '';
    $out['avatar_url'] = $out['has_avatar'] ? ('avatar.php?u=' . rawurlencode($out['local']) . '&rev=' . $out['avatar_rev']) : '';
    $out['birthday_today'] = soap_is_birthday_today($out['birth_date']);
    return $out;
}

function soap_profile_public(array $acc): array {
    $p = soap_public_account($acc);
    // public profile: no email, no admin flags except nick identity
    return [
        'local' => $p['local'],
        'nick' => $p['nick'],
        'first_name' => $p['first_name'],
        'last_name' => $p['last_name'],
        'birth_date' => $p['birth_date'],
        'avatar_url' => $p['avatar_url'],
        'has_avatar' => $p['has_avatar'],
        'birthday_today' => $p['birthday_today'],
        'created' => $p['created'],
    ];
}

function soap_is_birthday_today(string $birthDate): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $birthDate)) return false;
    $parts = explode('-', $birthDate);
    $now = getdate();
    return ((int)$parts[1] === (int)$now['mon'] && (int)$parts[2] === (int)$now['mday']);
}

function soap_valid_birth_date(string $d): bool {
    if ($d === '') return true;
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) return false;
    $p = explode('-', $d);
    $y = (int)$p[0]; $m = (int)$p[1]; $day = (int)$p[2];
    if (!checkdate($m, $day, $y)) return false;
    if ($y < 1900 || $y > (int)date('Y')) return false;
    return true;
}

function soap_valid_name(string $s): bool {
    if ($s === '') return true;
    return (bool)preg_match('/^[\p{L}\p{N} _.\-]{1,30}$/u', $s);
}

function soap_avatar_dir(): string { return SOAP_DATA_DIR . '/avatars'; }
function soap_avatar_path(string $local): string { return soap_avatar_dir() . '/' . preg_replace('/[^a-z0-9._-]/', '', $local) . '.webp'; }
function soap_posts_dir(): string { return SOAP_DATA_DIR . '/posts'; }
function soap_posts_file(string $local): string { return soap_posts_dir() . '/' . preg_replace('/[^a-z0-9._-]/', '', $local) . '.json'; }
function soap_dm_dir(): string { return SOAP_DATA_DIR . '/dm'; }
function soap_dm_key(string $a, string $b): string { $x = [soap_lower_nick($a), soap_lower_nick($b)]; sort($x, SORT_STRING); return $x[0] . '__' . $x[1]; }
function soap_dm_file(string $a, string $b): string { return soap_dm_dir() . '/' . preg_replace('/[^a-z0-9._-]/', '_', soap_dm_key($a,$b)) . '.json'; }
function soap_site_meta_file(): string { return SOAP_DATA_DIR . '/site_meta.json'; }
function soap_site_meta_get(): array {
    $m = soap_json_read(soap_site_meta_file(), []);
    $notices = isset($m['notices']) && is_array($m['notices']) ? array_values($m['notices']) : [];
    $countdowns = isset($m['countdowns']) && is_array($m['countdowns']) ? array_values($m['countdowns']) : [];
    // filter expired/disabled for public view happens client-side too, but keep raw
    return ['notices' => $notices, 'countdowns' => $countdowns];
}
function soap_site_meta_save(array $meta): bool { return soap_json_write(soap_site_meta_file(), $meta); }
function soap_mail_preview(string $text, int $n = 110): string {
    $t = trim((string)preg_replace('/\s+/u', ' ', $text));
    $cut = false;
    if (preg_match('/^.{0,' . $n . '}/us', $t, $m)) {
        $cut = ($m[0] !== $t);
        $t = $m[0];
    }
    return $cut ? $t . '…' : $t;
}

// ---------- password / accounts ----------
function soap_check_password(string $password): string {
    if (strlen($password) < 6) return 'Пароль должен быть не короче 6 символов';
    if (strlen($password) > 72) return 'Пароль слишком длинный (макс. 72 символа)';
    return '';
}

// New site account (login@soap.mail) with a reserved chat nick. Fails if the login is taken.
function soap_register_account(string $loginInput, string $password, string $nickInput): array {
    $email = soap_normalize_email($loginInput);
    if ($email === '') return ['ok' => false, 'error' => 'Логин: 2–20 символов (a-z, 0-9, точка, дефис, _), домен @soap.mail'];
    $pe = soap_check_password($password);
    if ($pe !== '') return ['ok' => false, 'error' => $pe];
    $nick = soap_clean_line($nickInput, 40);
    if (!soap_valid_nick($nick)) return ['ok' => false, 'error' => 'Ник: 2–20 символов (буквы, цифры, пробел, _ . -)'];
    $nickKey = soap_lower_nick($nick);
    $fp = soap_lock();
    if (!$fp) return ['ok' => false, 'error' => 'Хранилище недоступно'];
    $accounts = soap_accounts_read();
    if (isset($accounts[$email])) { soap_unlock($fp); return ['ok' => false, 'error' => 'Логин ' . $email . ' уже занят']; }
    $nicks = soap_json_read(SOAP_NICKS_FILE, []);
    if (isset($nicks[$nickKey])) { soap_unlock($fp); return ['ok' => false, 'error' => 'Ник «' . $nick . '» уже занят']; }
    $accounts[$email] = [
        'email' => $email,
        'local' => soap_local_part($email),
        'nick' => $nick,
        'pass_hash' => password_hash($password, PASSWORD_DEFAULT),
        'is_admin' => false,
        'verified' => true,
        'banned' => false,
        'ban_reason' => '',
        'created' => time(),
        'chat_token' => '',
        'first_name' => '',
        'last_name' => '',
        'birth_date' => '',
        'avatar' => '',
    ];
    $nicks[$nickKey] = ['email' => $email, 'nick' => $nick, 'pending' => false, 't' => time()];
    if (!soap_accounts_save($accounts) || !soap_json_write(SOAP_NICKS_FILE, $nicks)) {
        soap_unlock($fp);
        return ['ok' => false, 'error' => 'Не удалось сохранить аккаунт'];
    }
    soap_unlock($fp);
    return ['ok' => true, 'account' => $accounts[$email]];
}

function soap_authenticate(string $emailInput, string $password): array {
    $email = soap_normalize_email($emailInput);
    if ($email === '') return ['ok' => false, 'error' => 'Неверный логин или пароль'];
    $accounts = soap_accounts_read();
    $acc = $accounts[$email] ?? null;
    if (!is_array($acc) || !password_verify($password, (string)($acc['pass_hash'] ?? ''))) {
        return ['ok' => false, 'error' => 'Неверный логин или пароль'];
    }
    if (!empty($acc['banned'])) {
        return ['ok' => false, 'error' => 'Аккаунт заблокирован' . (!empty($acc['ban_reason']) ? ': ' . $acc['ban_reason'] : '')];
    }
    return ['ok' => true, 'account' => $acc];
}

// ---------- sessions ----------
function soap_cookie_set(string $token, int $expires): void {
    if (PHP_VERSION_ID >= 70300) {
        @setcookie('soap_sid', $token, ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    } else {
        @setcookie('soap_sid', $token, $expires, '/', '', false, true);
    }
}
function soap_cookie_clear(): void {
    if (PHP_VERSION_ID >= 70300) {
        @setcookie('soap_sid', '', ['expires' => time() - 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax']);
    } else {
        @setcookie('soap_sid', '', time() - 86400, '/', '', false, true);
    }
}
function soap_session_create(string $email, bool $admin = false): array {
    $token = bin2hex(random_bytes(32));
    $now = time();
    $fp = soap_lock();
    if (!$fp) return ['ok' => false, 'error' => 'Хранилище сессий недоступно'];
    $sessions = soap_json_read(SOAP_SESSIONS_FILE, []);
    foreach ($sessions as $k => $v) {
        if (!is_array($v) || (int)($v['exp'] ?? 0) < $now) unset($sessions[$k]);
    }
    $sessions[hash('sha256', $token)] = [
        'email' => $email,
        'admin' => $admin,
        'created' => $now,
        'exp' => $now + SOAP_SESSION_TTL,
        'ip' => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
    ];
    soap_json_write(SOAP_SESSIONS_FILE, $sessions);
    soap_unlock($fp);
    soap_cookie_set($token, $now + SOAP_SESSION_TTL);
    return ['ok' => true, 'token' => $token, 'expires' => $now + SOAP_SESSION_TTL];
}
function soap_session_current(): ?array {
    $token = (string)($_COOKIE['soap_sid'] ?? '');
    if ($token === '' || !preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $sessions = soap_json_read(SOAP_SESSIONS_FILE, []);
    $s = $sessions[hash('sha256', $token)] ?? null;
    if (!is_array($s) || (int)($s['exp'] ?? 0) < time()) return null;
    $accounts = soap_accounts_read();
    $acc = $accounts[(string)($s['email'] ?? '')] ?? null;
    if (!is_array($acc) || !empty($acc['banned'])) return null;
    return ['token' => $token, 'session' => $s, 'account' => $acc];
}
function soap_session_destroy(): void {
    $token = (string)($_COOKIE['soap_sid'] ?? '');
    if ($token !== '' && preg_match('/^[a-f0-9]{64}$/', $token)) {
        $fp = soap_lock();
        if ($fp) {
            $sessions = soap_json_read(SOAP_SESSIONS_FILE, []);
            unset($sessions[hash('sha256', $token)]);
            soap_json_write(SOAP_SESSIONS_FILE, $sessions);
            soap_unlock($fp);
        }
    }
    soap_cookie_clear();
}
function soap_require_admin(): array {
    $cur = soap_session_current();
    if (!$cur || empty($cur['account']['is_admin'])) {
        return ['ok' => false, 'error' => 'Требуется вход администратора', 'code' => 403];
    }
    return ['ok' => true, 'account' => $cur['account'], 'token' => $cur['token']];
}

// ---------- chat account registration / nick reservation ----------
function soap_chat_register_start(string $emailInput, string $password, string $nickInput): array {
    $email = soap_normalize_email($emailInput);
    if ($email === '') return ['ok' => false, 'error' => 'Укажите логин вида login@soap.mail (2–20 символов: a-z, 0-9, точка, дефис, _)'];
    $pe = soap_check_password($password);
    if ($pe !== '') return ['ok' => false, 'error' => $pe];
    $nick = soap_clean_line($nickInput, 40);
    if (!soap_valid_nick($nick)) return ['ok' => false, 'error' => 'Ник: 2–20 символов (буквы, цифры, пробел, _ . -)'];
    $nickKey = soap_lower_nick($nick);
    $fp = soap_lock();
    if (!$fp) return ['ok' => false, 'error' => 'Хранилище недоступно'];
    $accounts = soap_accounts_read();
    $nicks = soap_json_read(SOAP_NICKS_FILE, []);
    $acc = $accounts[$email] ?? null;
    $isNew = false;
    if (is_array($acc)) {
        if (!password_verify($password, (string)($acc['pass_hash'] ?? ''))) { soap_unlock($fp); return ['ok' => false, 'error' => 'Этот логин уже зарегистрирован, но пароль неверный.']; }
        if (!empty($acc['banned'])) { soap_unlock($fp); return ['ok' => false, 'error' => 'Аккаунт заблокирован']; }
    } else {
        $isNew = true;
        $acc = [
            'email' => $email,
            'local' => soap_local_part($email),
            'nick' => '',
            'pass_hash' => password_hash($password, PASSWORD_DEFAULT),
            'is_admin' => false,
            'verified' => true,
            'banned' => false,
            'ban_reason' => '',
            'created' => time(),
            'chat_token' => '',
            'first_name' => '',
            'last_name' => '',
            'birth_date' => '',
            'avatar' => '',
        ];
    }
    $owner = $nicks[$nickKey] ?? null;
    if (is_array($owner) && strcasecmp((string)($owner['email'] ?? ''), $email) !== 0) {
        soap_unlock($fp);
        return ['ok' => false, 'error' => 'Ник «' . $nick . '» уже занят другим пользователем'];
    }
    $oldNick = (string)($acc['nick'] ?? '');
    if ($oldNick !== '' && soap_lower_nick($oldNick) !== $nickKey) {
        $oldKey = soap_lower_nick($oldNick);
        if (isset($nicks[$oldKey]) && strcasecmp((string)($nicks[$oldKey]['email'] ?? ''), $email) === 0) unset($nicks[$oldKey]);
    }
    $token = bin2hex(random_bytes(32));
    $acc['nick'] = $nick;
    $acc['verified'] = true;
    $acc['chat_token'] = $token;
    $accounts[$email] = $acc;
    $nicks[$nickKey] = ['email' => $email, 'nick' => $nick, 'pending' => false, 't' => time()];
    soap_accounts_save($accounts);
    soap_json_write(SOAP_NICKS_FILE, $nicks);
    soap_unlock($fp);
    return ['ok' => true, 'token' => $token, 'email' => $email, 'nick' => $nick, 'is_admin' => !empty($acc['is_admin']), 'new_account' => $isNew];
}

function soap_chat_login(string $emailInput, string $password): array {
    $auth = soap_authenticate($emailInput, $password);
    if (!$auth['ok']) return $auth;
    $acc = $auth['account'];
    $email = (string)$acc['email'];
    if (empty($acc['verified']) || (string)($acc['nick'] ?? '') === '') {
        return ['ok' => false, 'error' => 'Аккаунт ещё не привязан к чату. Пройдите регистрацию в чате, чтобы занять ник.'];
    }
    $nick = (string)$acc['nick'];
    $nicks = soap_json_read(SOAP_NICKS_FILE, []);
    $owner = $nicks[soap_lower_nick($nick)] ?? null;
    if (!is_array($owner) || strcasecmp((string)($owner['email'] ?? ''), $email) !== 0) {
        return ['ok' => false, 'error' => 'Ник не закреплён за этим аккаунтом. Пройдите регистрацию в чате.'];
    }
    $token = bin2hex(random_bytes(32));
    $fp = soap_lock();
    if (!$fp) return ['ok' => false, 'error' => 'Хранилище недоступно'];
    $accounts = soap_accounts_read();
    if (isset($accounts[$email])) {
        $accounts[$email]['chat_token'] = $token;
        soap_accounts_save($accounts);
    }
    soap_unlock($fp);
    return ['ok' => true, 'token' => $token, 'email' => $email, 'nick' => $nick, 'is_admin' => !empty($acc['is_admin'])];
}
function soap_chat_logout(string $token): array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return ['ok' => true];
    $fp = soap_lock();
    if ($fp) {
        $accounts = soap_accounts_read();
        foreach ($accounts as $email => $acc) {
            if (is_array($acc) && isset($acc['chat_token']) && $acc['chat_token'] !== '' && hash_equals((string)$acc['chat_token'], $token)) {
                $accounts[$email]['chat_token'] = '';
                soap_accounts_save($accounts);
                break;
            }
        }
        soap_unlock($fp);
    }
    return ['ok' => true];
}
function soap_chat_account_by_token(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
    $accounts = soap_accounts_read();
    foreach ($accounts as $acc) {
        if (!is_array($acc)) continue;
        $t = (string)($acc['chat_token'] ?? '');
        if ($t !== '' && hash_equals($t, $token)) {
            if (!empty($acc['banned'])) return null;
            return $acc;
        }
    }
    return null;
}
function soap_nick_owner(string $nick): ?array {
    $nicks = soap_json_read(SOAP_NICKS_FILE, []);
    $o = $nicks[soap_lower_nick($nick)] ?? null;
    return is_array($o) ? $o : null;
}
function soap_account_by_nick(string $nick): ?array {
    $owner = soap_nick_owner($nick);
    if (!$owner) return null;
    $email = (string)($owner['email'] ?? '');
    $accounts = soap_accounts_read();
    $acc = $accounts[$email] ?? null;
    return is_array($acc) ? $acc : null;
}

// ---------- maintenance mode (тех. перерыв) ----------
function soap_maintenance_file(): string { return SOAP_DATA_DIR . '/maintenance.json'; }
function soap_maintenance_get(): array {
    $m = soap_json_read(soap_maintenance_file(), []);
    return ['on' => !empty($m['on']), 'since' => (int)($m['since'] ?? 0), 'by' => (string)($m['by'] ?? '')];
}
function soap_maintenance_set(bool $on, string $by): bool {
    return soap_json_write(soap_maintenance_file(), ['on' => $on, 'since' => $on ? time() : 0, 'by' => $by]);
}

// ---------- chat rooms (комнаты чата; добавление/удаление из админки) ----------
function soap_chat_rooms_file(): string { return soap_chat_data_dir() . '/rooms.json'; }
function soap_chat_rooms(): array {
    $defaults = [
        'general' => 'Общий',
        'dating'  => 'Знакомства',
        'fluff'   => 'Флудилка',
        'tech'    => 'Технологии',
    ];
    $d = soap_json_read(soap_chat_rooms_file(), []);
    $out = [];
    foreach ($d as $code => $title) {
        if (!is_string($code) || !is_string($title)) continue;
        if (!preg_match('/^[a-z0-9_-]{2,20}$/', $code)) continue;
        $title = trim($title);
        if ($title === '') continue;
        $title = soap_clean_line($title, 40);
        if ($title === '') continue;
        $out[$code] = $title;
    }
    return $out ?: $defaults;
}
function soap_chat_rooms_save(array $rooms): bool {
    $clean = [];
    foreach ($rooms as $code => $title) {
        if (!is_string($code) || !preg_match('/^[a-z0-9_-]{2,20}$/', $code)) continue;
        $title = trim((string)$title);
        if ($title === '') continue;
        $title = soap_clean_line($title, 40);
        if ($title === '') continue;
        $clean[$code] = $title;
    }
    if (!$clean) $clean = ['general' => 'Общий'];
    return soap_json_write(soap_chat_rooms_file(), $clean);
}

function soap_api_headers(): void {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: no-referrer');
}
function soap_api_out(array $data, int $status = 200, string $cb = ''): void {
    $data['ok'] = $data['ok'] ?? (($status >= 200 && $status < 300) && !isset($data['error']));
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json === false) $json = '{"ok":false,"error":"json encode error"}';
    if ($cb !== '') {
        header('Content-Type: application/javascript; charset=utf-8');
        echo $cb . '(' . $json . ');';
        exit;
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo $json;
    exit;
}
function soap_valid_callback(string $v): string {
    return preg_match('/^[A-Za-z_$][A-Za-z0-9_$.]{0,63}$/', $v) ? $v : '';
}
function soap_req(string $name, string $default = ''): string {
    if (isset($_POST[$name]) && is_string($_POST[$name])) return $_POST[$name];
    if (isset($_GET[$name]) && is_string($_GET[$name])) return $_GET[$name];
    return $default;
}

function soap_account_by_local(string $local): ?array {
    $local = strtolower(trim($local));
    if (!soap_valid_local($local)) return null;
    $email = $local . '@' . SOAP_MAIL_DOMAIN;
    $accounts = soap_accounts_read();
    $acc = $accounts[$email] ?? null;
    return is_array($acc) ? $acc : null;
}

function soap_current_account(): ?array {
    $cur = soap_session_current();
    if ($cur && isset($cur['account'])) return $cur['account'];
    $token = soap_req('token', '');
    if ($token !== '') {
        $acc = soap_chat_account_by_token($token);
        if ($acc) return $acc;
    }
    return null;
}

function soap_profile_update(string $email, array $in): array {
    $email = soap_normalize_email($email);
    if ($email === '') return ['ok'=>false,'error'=>'Неверный аккаунт'];
    $first = soap_clean_line((string)($in['first_name'] ?? ''), 30);
    $last = soap_clean_line((string)($in['last_name'] ?? ''), 30);
    $nick = soap_clean_line((string)($in['nick'] ?? ''), 40);
    $birth = trim((string)($in['birth_date'] ?? ''));
    if (!soap_valid_name($first)) return ['ok'=>false,'error'=>'Имя: до 30 символов (буквы/цифры/пробел/._-)'];
    if (!soap_valid_name($last)) return ['ok'=>false,'error'=>'Фамилия: до 30 символов (буквы/цифры/пробел/._-)'];
    if (!soap_valid_nick($nick)) return ['ok'=>false,'error'=>'Ник: 2–20 символов (буквы, цифры, пробел, _ . -)'];
    if (!soap_valid_birth_date($birth)) return ['ok'=>false,'error'=>'Дата рождения: формат ГГГГ-ММ-ДД'];
    $nickKey = soap_lower_nick($nick);
    $fp = soap_lock();
    if (!$fp) return ['ok'=>false,'error'=>'Хранилище недоступно'];
    $accounts = soap_accounts_read();
    $nicks = soap_json_read(SOAP_NICKS_FILE, []);
    $acc = $accounts[$email] ?? null;
    if (!is_array($acc)) { soap_unlock($fp); return ['ok'=>false,'error'=>'Аккаунт не найден']; }
    $owner = $nicks[$nickKey] ?? null;
    if (is_array($owner) && strcasecmp((string)($owner['email'] ?? ''), $email) !== 0) {
        soap_unlock($fp); return ['ok'=>false,'error'=>'Ник «'.$nick.'» уже занят'];
    }
    $oldNick = (string)($acc['nick'] ?? '');
    if ($oldNick !== '' && soap_lower_nick($oldNick) !== $nickKey) {
        $oldKey = soap_lower_nick($oldNick);
        if (isset($nicks[$oldKey]) && strcasecmp((string)($nicks[$oldKey]['email'] ?? ''), $email) === 0) unset($nicks[$oldKey]);
    }
    $acc['first_name'] = $first;
    $acc['last_name'] = $last;
    $acc['nick'] = $nick;
    $acc['birth_date'] = $birth;
    $accounts[$email] = $acc;
    $nicks[$nickKey] = ['email'=>$email,'nick'=>$nick,'pending'=>false,'t'=>time()];
    $ok = soap_accounts_save($accounts) && soap_json_write(SOAP_NICKS_FILE, $nicks);
    soap_unlock($fp);
    if (!$ok) return ['ok'=>false,'error'=>'Не удалось сохранить профиль'];
    return ['ok'=>true,'account'=>$acc];
}

function soap_avatar_save_dataurl(string $email, string $dataUrl): array {
    $email = soap_normalize_email($email);
    if ($email === '') return ['ok'=>false,'error'=>'Неверный аккаунт'];
    if (!preg_match('/^data:(image\/(?:webp|png|jpeg));base64,([A-Za-z0-9+\/=\r\n]+)$/', $dataUrl, $m)) {
        return ['ok'=>false,'error'=>'Нужна картинка (webp/png/jpeg)'];
    }
    $bin = base64_decode(str_replace(["\r","\n"], '', $m[2]), true);
    if ($bin === false || $bin === '') return ['ok'=>false,'error'=>'Не удалось прочитать картинку'];
    if (strlen($bin) > 200000) return ['ok'=>false,'error'=>'Картинка слишком большая (макс. 200 КБ)'];
    // basic signature check
    $isWebp = (substr($bin,0,4)==='RIFF' && substr($bin,8,4)==='WEBP');
    $isPng = (substr($bin,0,8) === "\x89PNG\x0D\x0A\x1A\x0A");
    $isJpg = (substr($bin,0,3) === "\xFF\xD8\xFF");
    if (!$isWebp && !$isPng && !$isJpg) return ['ok'=>false,'error'=>'Неподдерживаемый формат картинки'];
    $fp = soap_lock();
    if (!$fp) return ['ok'=>false,'error'=>'Хранилище недоступно'];
    $accounts = soap_accounts_read();
    $acc = $accounts[$email] ?? null;
    if (!is_array($acc)) { soap_unlock($fp); return ['ok'=>false,'error'=>'Аккаунт не найден']; }
    $dir = soap_avatar_dir();
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $local = soap_local_part($email);
    $file = soap_avatar_path($local);
    $ok = @file_put_contents($file, $bin, LOCK_EX) !== false;
    if ($ok) {
        @chmod($file, 0664);
        $acc['avatar'] = $local . '.webp?rev=' . time();
        // store canonical name without query in file field? keep query-less in account, add rev on output
        $accounts[$email] = $acc;
        // but we should store plain filename; rev handled by client. keep simple:
        $accounts[$email]['avatar'] = $local . '.webp';
        $accounts[$email]['avatar_rev'] = time();
        soap_accounts_save($accounts);
    }
    soap_unlock($fp);
    if (!$ok) return ['ok'=>false,'error'=>'Не удалось сохранить аватар'];
    return ['ok'=>true,'avatar'=>$local.'.webp','avatar_rev'=>$accounts[$email]['avatar_rev']];
}

function soap_avatar_public_url(array $acc): string {
    $a = (string)($acc['avatar'] ?? '');
    if ($a === '') return '';
    $rev = (int)($acc['avatar_rev'] ?? 0);
    return 'avatar.php?u=' . rawurlencode(soap_local_part((string)($acc['email'] ?? ''))) . ($rev ? '&rev=' . $rev : '');
}
