<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';
soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = soap_req('action', 'inbox');
function dm_out(array $d, int $s=200): void { global $cb; soap_api_out($d,$s,$cb); }
function dm_me(): array {
    $cur = soap_session_current();
    if (!$cur) dm_out(['ok'=>false,'error'=>'Нужно войти в аккаунт','auth'=>false], 401);
    $acc = $cur['account'];
    if (empty($acc['nick'])) dm_out(['ok'=>false,'error'=>'У аккаунта нет ника'], 400);
    return $acc;
}
function dm_thread_id(string $a, string $b): string { return soap_dm_key($a,$b); }
function dm_read(string $a,string $b): array { return soap_json_read(soap_dm_file($a,$b), ['items'=>[]]); }
function dm_write(string $a,string $b,array $d): bool { $dir=soap_dm_dir(); if(!is_dir($dir)) @mkdir($dir,0775,true); return soap_json_write(soap_dm_file($a,$b),$d); }
function dm_index_file(): string { return soap_dm_dir() . '/index.json'; }
function dm_index_read(): array { $d=soap_json_read(dm_index_file(), []); return is_array($d)?$d:[]; }
function dm_index_write(array $d): bool { $dir=soap_dm_dir(); if(!is_dir($dir)) @mkdir($dir,0775,true); return soap_json_write(dm_index_file(),$d); }
function dm_touch_index(string $aLocal, string $bLocal, array $preview): void {
    $idx = dm_index_read();
    $k = dm_thread_id($aLocal,$bLocal);
    $idx[$k] = ['a'=>$aLocal,'b'=>$bLocal,'t'=>(int)($preview['t']??time()),'last_nick'=>(string)($preview['nick']??''),'last_text'=>(string)($preview['text']??'')];
    // keep bounded
    if (count($idx) > 2000) {
        uasort($idx, function($x,$y){ return (int)($y['t']??0) <=> (int)($x['t']??0); });
        $idx = array_slice($idx, 0, 2000, true);
    }
    dm_index_write($idx);
}

try {
    if ($action === 'inbox') {
        $me = dm_me();
        $myLocal = soap_local_part((string)$me['email']);
        $idx = dm_index_read();
        $out = [];
        $seen = [];
        foreach ($idx as $k=>$v) {
            if (!is_array($v)) continue;
            $a=(string)($v['a']??''); $b=(string)($v['b']??'');
            if ($a!==$myLocal && $b!==$myLocal) continue;
            $other = ($a===$myLocal)?$b:$a;
            $acc = soap_account_by_local($other);
            if (!$acc || !empty($acc['banned'])) continue;
            $pub = soap_profile_public($acc);
            $seen[$pub['local']] = true;
            $out[] = [
                'local'=>$pub['local'],'nick'=>$pub['nick'],'avatar_url'=>$pub['avatar_url'],'has_avatar'=>$pub['has_avatar'],
                'birthday_today'=>$pub['birthday_today'],
                'last_text'=>(string)($v['last_text']??''),'last_nick'=>(string)($v['last_nick']??''),'t'=>(int)($v['t']??0),
            ];
        }
        // Для админа показываем всех зарегистрированных пользователей в ЛС (как контакты)
        if (!empty($me['is_admin'])) {
            $accounts = soap_accounts_read();
            foreach ($accounts as $acc) {
                if (!is_array($acc) || !empty($acc['banned'])) continue;
                $local = soap_local_part((string)($acc['email'] ?? ''));
                if ($local === '' || $local === $myLocal) continue;
                if (isset($seen[$local])) continue;
                $pub = soap_profile_public($acc);
                $out[] = [
                    'local'=>$pub['local'],'nick'=>$pub['nick'],'avatar_url'=>$pub['avatar_url'],'has_avatar'=>$pub['has_avatar'],
                    'birthday_today'=>$pub['birthday_today'],
                    'last_text'=>'(нет сообщений)','last_nick'=>'','t'=>0,
                ];
            }
        }
        usort($out, function($x,$y){ $dt = ($y['t']??0) <=> ($x['t']??0); if ($dt !== 0) return $dt; return strcasecmp((string)($x['nick']??$x['local']??''), (string)($y['nick']??$y['local']??'')); });
        dm_out(['ok'=>true,'items'=>$out]);
    }

    if ($action === 'thread') {
        $me = dm_me();
        $myLocal = soap_local_part((string)$me['email']);
        $with = strtolower(trim(soap_req('with','')));
        $other = soap_account_by_local($with);
        if (!$other || !empty($other['banned'])) dm_out(['ok'=>false,'error'=>'Пользователь не найден'], 404);
        $since = (int)soap_req('since','0');
        $d = dm_read($myLocal, $with);
        $items = isset($d['items']) && is_array($d['items']) ? $d['items'] : [];
        $msgs = [];
        $last = $since;
        foreach ($items as $it) {
            if (!is_array($it)) continue;
            $id = (int)($it['id']??0);
            if ($id <= $since) continue;
            $msgs[] = ['id'=>$id,'from'=>(string)($it['from']??''),'nick'=>(string)($it['nick']??''),'text'=>(string)($it['text']??''),'t'=>(int)($it['t']??0)];
            if ($id > $last) $last = $id;
        }
        if ($since <= 0 && count($msgs) > 80) $msgs = array_slice($msgs, -80);
        dm_out(['ok'=>true,'with'=>soap_profile_public($other),'messages'=>$msgs,'last'=>$last,'me'=>soap_profile_public($me)]);
    }

    if ($action === 'send') {
        if ($method !== 'POST') dm_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $me = dm_me();
        $myLocal = soap_local_part((string)$me['email']);
        $with = strtolower(trim(soap_req('with','')));
        $other = soap_account_by_local($with);
        if (!$other || !empty($other['banned'])) dm_out(['ok'=>false,'error'=>'Пользователь не найден'], 404);
        $otherLocal = soap_local_part((string)$other['email']);
        if ($otherLocal === $myLocal) dm_out(['ok'=>false,'error'=>'Нельзя писать самому себе'], 400);
        $text = trim(strip_tags(soap_clean_text((string)soap_req('text',''), 4000)));
        $text = trim((string)preg_replace('/\s+/u',' ', $text));
        if ($text === '') dm_out(['ok'=>false,'error'=>'Пустое сообщение'], 400);
        if (!preg_match('/^.{1,1000}$/us', $text)) dm_out(['ok'=>false,'error'=>'Слишком длинное сообщение (макс. 1000)'], 400);
        $lockName = 'dm_' . preg_replace('/[^a-z0-9._-]/','_', dm_thread_id($myLocal,$otherLocal)) . '.lock';
        $fp = soap_lock($lockName);
        $d = dm_read($myLocal,$otherLocal);
        $items = isset($d['items']) && is_array($d['items']) ? $d['items'] : [];
        $max = 0; foreach ($items as $it) { $id=(int)($it['id']??0); if($id>$max) $max=$id; }
        $msg = ['id'=>$max+1,'from'=>$myLocal,'nick'=>(string)$me['nick'],'text'=>$text,'t'=>time()];
        $items[] = $msg;
        if (count($items) > 500) $items = array_slice($items, -500);
        $ok = dm_write($myLocal,$otherLocal,['items'=>$items]);
                $preview = $text;
        if (preg_match('/^.{0,120}/us', $preview, $mm)) $preview = $mm[0];
        if ($ok) dm_touch_index($myLocal,$otherLocal,['t'=>$msg['t'],'nick'=>$msg['nick'],'text'=>$preview]);
        if ($fp) soap_unlock($fp);
        if (!$ok) dm_out(['ok'=>false,'error'=>'Не удалось отправить'], 500);
        dm_out(['ok'=>true,'message'=>$msg]);
    }

    dm_out(['ok'=>false,'error'=>'Неизвестное действие'], 400);
} catch (Throwable $e) {
    dm_out(['ok'=>false,'error'=>'Ошибка сервера'], 500);
}
