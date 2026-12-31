<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';

soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = soap_req('action', 'get');

function p_out(array $d, int $s=200): void { global $cb; soap_api_out($d,$s,$cb); }
function p_require_login(): array {
    $cur = soap_session_current();
    if (!$cur) p_out(['ok'=>false,'error'=>'Нужно войти в аккаунт','auth'=>false], 401);
    return $cur;
}
function p_posts_read(string $local): array {
    $d = soap_json_read(soap_posts_file($local), []);
    $items = isset($d['items']) && is_array($d['items']) ? $d['items'] : [];
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $out[] = ['id'=>(int)($it['id']??0),'t'=>(int)($it['t']??0),'text'=>(string)($it['text']??'')];
    }
    usort($out, function($a,$b){ return ($b['t']??0) <=> ($a['t']??0); });
    return $out;
}
function p_posts_save(string $local, array $items): bool {
    $dir = soap_posts_dir(); if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return soap_json_write(soap_posts_file($local), ['items'=>array_values($items)]);
}

try {
    if ($action === 'get') {
        $local = strtolower(trim(soap_req('local', '')));
        $nick = trim(soap_req('nick', ''));
        $acc = null;
        if ($local !== '') $acc = soap_account_by_local($local);
        elseif ($nick !== '') $acc = soap_account_by_nick($nick);
        if (!$acc) p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        if (!empty($acc['banned'])) p_out(['ok'=>false,'error'=>'Профиль недоступен'], 404);
        $profile = soap_profile_public($acc);
        $posts = p_posts_read((string)$profile['local']);
        $cur = soap_session_current();
        $is_me = $cur && strcasecmp((string)($cur['account']['email'] ?? ''), (string)($acc['email'] ?? '')) === 0;
        p_out(['ok'=>true,'profile'=>$profile,'posts'=>$posts,'is_me'=>$is_me]);
    }

    if ($action === 'me') {
        $cur = p_require_login();
        $acc = $cur['account'];
        $profile = soap_public_account($acc);
        $posts = p_posts_read((string)$profile['local']);
        p_out(['ok'=>true,'profile'=>$profile,'posts'=>$posts]);
    }

    if ($action === 'save') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $r = soap_profile_update((string)$cur['account']['email'], [
            'first_name' => soap_req('first_name',''),
            'last_name' => soap_req('last_name',''),
            'nick' => soap_req('nick',''),
            'birth_date' => soap_req('birth_date',''),
        ]);
        if (empty($r['ok'])) p_out(['ok'=>false,'error'=>$r['error'] ?? 'Ошибка'], 400);
        $acc = $r['account'];
        p_out(['ok'=>true,'profile'=>soap_public_account($acc)]);
    }

    if ($action === 'avatar') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $dataUrl = (string)($_POST['avatar'] ?? '');
        if ($dataUrl === '') $dataUrl = soap_req('avatar','');
        $r = soap_avatar_save_dataurl((string)$cur['account']['email'], $dataUrl);
        if (empty($r['ok'])) p_out(['ok'=>false,'error'=>$r['error'] ?? 'Ошибка'], 400);
        $cur2 = soap_session_current();
        p_out(['ok'=>true,'avatar_url'=>soap_avatar_public_url($cur2['account'] ?? []),'profile'=>$cur2 ? soap_public_account($cur2['account']) : null]);
    }

    if ($action === 'post_add') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $text = soap_clean_text((string)soap_req('text',''), 4000);
        $text = trim($text);
        if ($text === '') p_out(['ok'=>false,'error'=>'Пустой пост'], 400);
        if (!preg_match('/^.{1,1000}$/us', $text)) p_out(['ok'=>false,'error'=>'Пост слишком длинный (макс. 1000 символов)'], 400);
        $local = soap_local_part((string)$cur['account']['email']);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$local) . '.lock');
        $items = p_posts_read($local);
        $id = (int)(time() . rand(10,99));
        $items[] = ['id'=>$id,'t'=>time(),'text'=>$text];
        if (count($items) > 100) $items = array_slice($items, -100);
        $ok = p_posts_save($local, $items);
        if ($fp) soap_unlock($fp);
        if (!$ok) p_out(['ok'=>false,'error'=>'Не удалось сохранить пост'], 500);
        p_out(['ok'=>true,'post'=>['id'=>$id,'t'=>time(),'text'=>$text]]);
    }

    if ($action === 'post_del') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $id = (int)soap_req('id','0');
        $local = soap_local_part((string)$cur['account']['email']);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$local) . '.lock');
        $items = p_posts_read($local);
        $new = []; $found=false;
        foreach ($items as $it) { if ((int)$it['id'] === $id) { $found=true; continue; } $new[]=$it; }
        if ($found) p_posts_save($local, $new);
        if ($fp) soap_unlock($fp);
        p_out(['ok'=>true,'removed'=>$found]);
    }

    p_out(['ok'=>false,'error'=>'Неизвестное действие'], 400);
} catch (Throwable $e) {
    p_out(['ok'=>false,'error'=>'Ошибка сервера'], 500);
}
