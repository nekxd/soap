<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';

soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$action = soap_req('action', 'get');

function p_out(array $d, int $s=200): void { global $cb; soap_api_out($d,$s,$cb); }
function p_require_login(): array {
    $acc = soap_current_account();
    if (!$acc) p_out(['ok'=>false,'error'=>'Нужно войти в аккаунт','auth'=>false], 401);
    return ['account'=>$acc];
}
function p_clean_local(string $local): string {
    $local = strtolower(trim($local));
    return preg_match('/^[a-z0-9][a-z0-9._-]{1,19}$/', $local) ? $local : '';
}
function p_posts_file(string $local): string { $dir = soap_posts_dir(); if(!is_dir($dir)) @mkdir($dir,0775,true); return soap_posts_file($local); }
function p_posts_read(string $local): array {
    $d = soap_json_read(soap_posts_file($local), []);
    $items = isset($d['items']) && is_array($d['items']) ? $d['items'] : [];
    $out = [];
    foreach ($items as $it) {
        if (!is_array($it)) continue;
        $author = (string)($it['author'] ?? $local);
        $authorNick = (string)($it['author_nick'] ?? $author);
        $likes = isset($it['likes']) && is_array($it['likes']) ? array_values(array_unique(array_filter($it['likes'], 'is_string'))) : [];
        $comments = [];
        if (isset($it['comments']) && is_array($it['comments'])) {
            foreach ($it['comments'] as $c) {
                if (!is_array($c)) continue;
                $comments[] = [
                    'id'=>(int)($c['id']??0),
                    't'=>(int)($c['t']??0),
                    'text'=>(string)($c['text']??''),
                    'author'=>(string)($c['author']??''),
                    'author_nick'=>(string)($c['author_nick']??($c['author']??'')),
                ];
            }
        }
        $out[] = [
            'id'=>(int)($it['id']??0),
            't'=>(int)($it['t']??0),
            'text'=>(string)($it['text']??''),
            'author'=>$author,
            'author_nick'=>$authorNick,
            'likes'=>$likes,
            'likes_count'=>count($likes),
            'comments'=>$comments,
            'pinned'=>!empty($it['pinned']),
        ];
    }
    usort($out, function($a,$b){
        $pa = !empty($a['pinned']) ? 1 : 0; $pb = !empty($b['pinned']) ? 1 : 0;
        if ($pa !== $pb) return $pb - $pa;
        return ($b['t']??0) <=> ($a['t']??0);
    });
    return $out;
}
function p_posts_save(string $local, array $items): bool { return soap_json_write(soap_posts_file($local), ['items'=>array_values($items)]); }

function p_friends_file(string $local): string { $dir = SOAP_DATA_DIR . '/friends'; if(!is_dir($dir)) @mkdir($dir,0775,true); return $dir . '/' . preg_replace('/[^a-z0-9._-]/','',$local) . '.json'; }
function p_friends_read(string $local): array {
    $d = soap_json_read(p_friends_file($local), []);
    $norm = function($v): array { $out=[]; if(is_array($v)) foreach($v as $x){ if(is_string($x)&&$x!=='') $out[]=$x; } return array_values(array_unique($out)); };
    return ['friends'=>$norm($d['friends'] ?? $d['items'] ?? []), 'incoming'=>$norm($d['incoming'] ?? []), 'outgoing'=>$norm($d['outgoing'] ?? [])];
}
function p_friends_save(string $local, array $d): bool { return soap_json_write(p_friends_file($local), $d); }
function p_rel_remove(array $arr, string $v): array { return array_values(array_filter($arr, function($x) use($v){ return $x !== $v; })); }
function p_rel_has(array $arr, string $v): bool { return in_array($v, $arr, true); }

function p_subs_file(string $local): string { $dir = SOAP_DATA_DIR . '/subs'; if(!is_dir($dir)) @mkdir($dir,0775,true); return $dir . '/' . preg_replace('/[^a-z0-9._-]/','',$local) . '.json'; }
function p_subs_read(string $local): array {
    $d = soap_json_read(p_subs_file($local), []);
    $norm = function($v): array { $out=[]; if(is_array($v)) foreach($v as $x){ if(is_string($x)&&$x!=='') $out[]=$x; } return array_values(array_unique($out)); };
    return ['following'=>$norm($d['following'] ?? []), 'followers'=>$norm($d['followers'] ?? [])];
}
function p_subs_save(string $local, array $d): bool { return soap_json_write(p_subs_file($local), $d); }

function p_user_summary(string $local): ?array { $a = soap_account_by_local($local); if(!$a || !empty($a['banned'])) return null; return soap_profile_public($a); }
function p_users_list(array $locals): array { $out=[]; foreach($locals as $l){ $p=p_user_summary((string)$l); if($p) $out[]=$p; } return $out; }

try {
    if ($action === 'get') {
        $local = p_clean_local((string)soap_req('local', ''));
        $nick = trim(soap_req('nick', ''));
        $acc = null;
        if ($local !== '') $acc = soap_account_by_local($local);
        elseif ($nick !== '') $acc = soap_account_by_nick($nick);
        if (!$acc) p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        if (!empty($acc['banned'])) p_out(['ok'=>false,'error'=>'Профиль недоступен'], 404);
        $profile = soap_profile_public($acc);
        $posts = p_posts_read((string)$profile['local']);
        $curAcc = soap_current_account();
        $is_me = $curAcc && strcasecmp((string)($curAcc['email'] ?? ''), (string)($acc['email'] ?? '')) === 0;
        $meLocal = $curAcc ? soap_local_part((string)$curAcc['email']) : '';
        $friend_status = 'none'; // none|outgoing|incoming|friends
        $is_following = false;
        $can_post = $is_me || ($curAcc != null);
        if ($curAcc && !$is_me) {
            $fr = p_friends_read($meLocal);
            $target = (string)$profile['local'];
            if (p_rel_has($fr['friends'], $target)) $friend_status = 'friends';
            elseif (p_rel_has($fr['outgoing'], $target)) $friend_status = 'outgoing';
            elseif (p_rel_has($fr['incoming'], $target)) $friend_status = 'incoming';
            $mySubs = p_subs_read($meLocal);
            $is_following = p_rel_has($mySubs['following'], $target);
        }
        $subs = p_subs_read((string)$profile['local']);
        $frP = p_friends_read((string)$profile['local']);
        $my_profile = $curAcc ? soap_profile_public($curAcc) : null;
        // annotate posts for current viewer
        foreach ($posts as &$pp) {
            $pp['liked_by_me'] = ($meLocal !== '' && in_array($meLocal, $pp['likes'], true));
            $pp['likes_count'] = count($pp['likes']);
            // do not expose full liker locals list except count
            $likes = $pp['likes']; $pp['likes'] = [];
            $pp['can_delete'] = ($meLocal !== '' && ($is_me || $meLocal === (string)$pp['author']));
        }
        unset($pp);
        p_out([
            'ok'=>true,
            'profile'=>$profile,
            'posts'=>$posts,
            'is_me'=>$is_me,
            'friend_status'=>$friend_status,
            'is_following'=>$is_following,
            'can_post'=>$can_post,
            'followers_count'=>count($subs['followers']),
            'following_count'=>count($subs['following']),
            'friends_count'=>count($frP['friends']),
            'me'=>$my_profile
        ]);
    }

    if ($action === 'me') {
        $cur = p_require_login();
        $acc = $cur['account'];
        $profile = soap_public_account($acc);
        $posts = p_posts_read((string)$profile['local']);
        $meLocal = soap_local_part((string)$acc['email']);
        $subs = p_subs_read($meLocal);
        $fr = p_friends_read($meLocal);
        foreach ($posts as &$pp) { $pp['liked_by_me'] = in_array($meLocal, $pp['likes'], true); $pp['likes_count']=count($pp['likes']); $pp['likes']=[]; $pp['can_delete']=true; } unset($pp);
        p_out(['ok'=>true,'profile'=>$profile,'posts'=>$posts,'is_me'=>true,'friend_status'=>'none','is_following'=>false,'can_post'=>true,'followers_count'=>count($subs['followers']),'following_count'=>count($subs['following']),'friends_count'=>count($fr['friends']),'me'=>soap_profile_public($acc)]);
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
        $cur2 = soap_current_account();
        p_out(['ok'=>true,'avatar_url'=>$cur2 ? soap_avatar_public_url($cur2) : '','profile'=>$cur2 ? soap_public_account($cur2) : null]);
    }

    if ($action === 'post_add') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $text = soap_clean_text((string)soap_req('text',''), 4000);
        $text = trim($text);
        if ($text === '') p_out(['ok'=>false,'error'=>'Пустой пост'], 400);
        if (!preg_match('/^.{1,1000}$/us', $text)) p_out(['ok'=>false,'error'=>'Пост слишком длинный (макс. 1000 символов)'], 400);
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local', $meLocal));
        if ($target === '') $target = $meLocal;
        $targetAcc = soap_account_by_local($target);
        if (!$targetAcc || !empty($targetAcc['banned'])) p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        $local = soap_local_part((string)$targetAcc['email']);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$local) . '.lock');
        $items = p_posts_read($local);
        $maxId = 0; foreach ($items as $it) { $iid = (int)($it['id'] ?? 0); if ($iid > $maxId) $maxId = $iid; }
        $id = $maxId + 1;
        $post = ['id'=>$id,'t'=>time(),'text'=>$text,'author'=>$meLocal,'author_nick'=>(string)($cur['account']['nick'] ?? $meLocal),'likes'=>[],'comments'=>[],'pinned'=>false];
        $items[] = $post;
        if (count($items) > 200) $items = array_slice($items, -200);
        $ok = p_posts_save($local, $items);
        if ($fp) soap_unlock($fp);
        if (!$ok) p_out(['ok'=>false,'error'=>'Не удалось сохранить пост'], 500);
        p_out(['ok'=>true,'post'=>$post]);
    }

    if ($action === 'post_del') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $id = (int)soap_req('id','0');
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local', $meLocal));
        if ($target === '') $target = $meLocal;
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$target) . '.lock');
        $items = p_posts_read($target);
        $new = []; $found=false;
        foreach ($items as $it) {
            $pid = (int)($it['id'] ?? 0);
            $author = (string)($it['author'] ?? $target);
            if ($pid === $id && ($meLocal === $target || $meLocal === $author || !empty($cur['account']['is_admin']))) { $found=true; continue; }
            $new[]=$it;
        }
        if ($found) p_posts_save($target, $new);
        if ($fp) soap_unlock($fp);
        p_out(['ok'=>true,'removed'=>$found]);
    }

    if ($action === 'post_like') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',''));
        $id = (int)soap_req('id','0');
        if ($target==='') p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$target) . '.lock');
        $items = p_posts_read($target); $found=false; $liked=false; $likesCount=0;
        foreach ($items as &$it) {
            if ((int)$it['id'] !== $id) continue;
            $found=true;
            $likes = isset($it['likes']) && is_array($it['likes']) ? $it['likes'] : [];
            if (in_array($meLocal, $likes, true)) { $likes = array_values(array_filter($likes, function($x) use($meLocal){ return $x!==$meLocal; })); $liked=false; }
            else { $likes[] = $meLocal; $liked=true; }
            $it['likes']=$likes; $likesCount=count($likes);
            break;
        }
        unset($it);
        if ($found) p_posts_save($target, $items);
        if ($fp) soap_unlock($fp);
        if (!$found) p_out(['ok'=>false,'error'=>'Пост не найден'], 404);
        p_out(['ok'=>true,'liked'=>$liked,'likes_count'=>$likesCount]);
    }

    if ($action === 'post_pin' || $action === 'post_unpin') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',$meLocal)); if($target==='') $target=$meLocal;
        if ($meLocal !== $target && empty($cur['account']['is_admin'])) p_out(['ok'=>false,'error'=>'Можно закреплять только в своём профиле'], 403);
        $id = (int)soap_req('id','0');
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$target) . '.lock');
        $items = p_posts_read($target); $found=false;
        foreach ($items as &$it) {
            if ((int)$it['id'] === $id) { $it['pinned'] = ($action === 'post_pin'); $found=true; }
            elseif ($action === 'post_pin') { $it['pinned'] = false; } // only one pinned
        }
        unset($it);
        if ($found) p_posts_save($target,$items);
        if ($fp) soap_unlock($fp);
        p_out(['ok'=>true,'pinned'=>($action==='post_pin'),'found'=>$found]);
    }

    if ($action === 'comment_add') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',''));
        $postId = (int)soap_req('post_id','0');
        $text = trim(soap_clean_text((string)soap_req('text',''), 2000));
        if ($target==='') p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        if ($text==='') p_out(['ok'=>false,'error'=>'Пустой комментарий'], 400);
        if (!preg_match('/^.{1,500}$/us', $text)) p_out(['ok'=>false,'error'=>'Комментарий слишком длинный (макс. 500)'], 400);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$target) . '.lock');
        $items = p_posts_read($target); $found=false; $comment=null;
        foreach ($items as &$it) {
            if ((int)$it['id'] !== $postId) continue;
            $found=true;
            $comments = isset($it['comments']) && is_array($it['comments']) ? $it['comments'] : [];
            $cid = 0; foreach ($comments as $c) { $ci = (int)($c['id'] ?? 0); if ($ci > $cid) $cid = $ci; }
            $cid += 1;
            $comment = ['id'=>$cid,'t'=>time(),'text'=>$text,'author'=>$meLocal,'author_nick'=>(string)($cur['account']['nick'] ?? $meLocal)];
            $comments[] = $comment;
            if (count($comments) > 100) $comments = array_slice($comments, -100);
            $it['comments'] = $comments;
            break;
        }
        unset($it);
        if ($found) p_posts_save($target,$items);
        if ($fp) soap_unlock($fp);
        if (!$found) p_out(['ok'=>false,'error'=>'Пост не найден'], 404);
        p_out(['ok'=>true,'comment'=>$comment]);
    }

    if ($action === 'comment_del') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',''));
        $postId = (int)soap_req('post_id','0');
        $cid = (int)soap_req('comment_id','0');
        if ($target==='') p_out(['ok'=>false,'error'=>'Профиль не найден'], 404);
        $fp = soap_lock('posts_' . preg_replace('/[^a-z0-9._-]/','',$target) . '.lock');
        $items = p_posts_read($target); $found=false;
        foreach ($items as &$it) {
            if ((int)$it['id'] !== $postId) continue;
            $comments = isset($it['comments']) && is_array($it['comments']) ? $it['comments'] : [];
            $new=[]; foreach($comments as $c){ if((int)($c['id']??0)===$cid && ($meLocal===$target || $meLocal===(string)($c['author']??'') || !empty($cur['account']['is_admin']))) { $found=true; continue; } $new[]=$c; }
            $it['comments']=$new; break;
        }
        unset($it);
        if ($found) p_posts_save($target,$items);
        if ($fp) soap_unlock($fp);
        p_out(['ok'=>true,'removed'=>$found]);
    }

    if ($action === 'friend_request' || $action === 'friend_accept' || $action === 'friend_decline' || $action === 'friend_cancel' || $action === 'friend_remove') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',''));
        $acc = soap_account_by_local($target);
        if (!$acc) p_out(['ok'=>false,'error'=>'Пользователь не найден'], 404);
        $target = soap_local_part((string)$acc['email']);
        if ($target === $meLocal) p_out(['ok'=>false,'error'=>'Нельзя добавить самого себя'], 400);
        $lock = soap_lock('friends_global.lock');
        $me = p_friends_read($meLocal);
        $other = p_friends_read($target);
        if ($action === 'friend_request') {
            if (p_rel_has($me['friends'],$target)) { /* already */ }
            elseif (p_rel_has($me['incoming'],$target)) { // auto-accept
                $me['incoming']=p_rel_remove($me['incoming'],$target);
                $me['friends'][]=$target; $other['outgoing']=p_rel_remove($other['outgoing'],$meLocal); $other['friends'][]=$meLocal;
            } else {
                if (!p_rel_has($me['outgoing'],$target)) $me['outgoing'][]=$target;
                if (!p_rel_has($other['incoming'],$meLocal)) $other['incoming'][]=$meLocal;
            }
        } elseif ($action === 'friend_accept') {
            if (p_rel_has($me['incoming'],$target)) {
                $me['incoming']=p_rel_remove($me['incoming'],$target); $me['friends']=array_values(array_unique(array_merge($me['friends'],[$target])));
                $other['outgoing']=p_rel_remove($other['outgoing'],$meLocal); $other['friends']=array_values(array_unique(array_merge($other['friends'],[$meLocal])));
            }
        } elseif ($action === 'friend_decline') {
            $me['incoming']=p_rel_remove($me['incoming'],$target); $other['outgoing']=p_rel_remove($other['outgoing'],$meLocal);
        } elseif ($action === 'friend_cancel') {
            $me['outgoing']=p_rel_remove($me['outgoing'],$target); $other['incoming']=p_rel_remove($other['incoming'],$meLocal);
        } elseif ($action === 'friend_remove') {
            $me['friends']=p_rel_remove($me['friends'],$target); $me['incoming']=p_rel_remove($me['incoming'],$target); $me['outgoing']=p_rel_remove($me['outgoing'],$target);
            $other['friends']=p_rel_remove($other['friends'],$meLocal); $other['incoming']=p_rel_remove($other['incoming'],$meLocal); $other['outgoing']=p_rel_remove($other['outgoing'],$meLocal);
        }
        $ok = p_friends_save($meLocal,$me) && p_friends_save($target,$other);
        if ($lock) soap_unlock($lock);
        if (!$ok) p_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500);
        $status = p_rel_has($me['friends'],$target) ? 'friends' : (p_rel_has($me['outgoing'],$target) ? 'outgoing' : (p_rel_has($me['incoming'],$target) ? 'incoming' : 'none'));
        p_out(['ok'=>true,'friend_status'=>$status,'friends_count'=>count($me['friends'])]);
    }

    if ($action === 'friends') {
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $fr = p_friends_read($meLocal);
        p_out(['ok'=>true,'friends'=>p_users_list($fr['friends']),'incoming'=>p_users_list($fr['incoming']),'outgoing'=>p_users_list($fr['outgoing'])]);
    }

    if ($action === 'follow' || $action === 'unfollow') {
        if ($method !== 'POST') p_out(['ok'=>false,'error'=>'Требуется POST'], 405);
        $cur = p_require_login();
        $meLocal = soap_local_part((string)$cur['account']['email']);
        $target = p_clean_local((string)soap_req('local',''));
        $acc = soap_account_by_local($target);
        if (!$acc) p_out(['ok'=>false,'error'=>'Пользователь не найден'], 404);
        $target = soap_local_part((string)$acc['email']);
        if ($target === $meLocal) p_out(['ok'=>false,'error'=>'Нельзя подписаться на себя'], 400);
        $lock = soap_lock('subs_global.lock');
        $me = p_subs_read($meLocal); $other = p_subs_read($target);
        $me['following'] = p_rel_remove($me['following'],$target);
        $other['followers'] = p_rel_remove($other['followers'],$meLocal);
        if ($action === 'follow') { $me['following'][]=$target; $other['followers'][]=$meLocal; }
        $ok = p_subs_save($meLocal,$me) && p_subs_save($target,$other);
        if ($lock) soap_unlock($lock);
        if (!$ok) p_out(['ok'=>false,'error'=>'Не удалось сохранить'], 500);
        p_out(['ok'=>true,'is_following'=>($action==='follow'),'followers_count'=>count($other['followers']),'following_count'=>count($me['following'])]);
    }

    if ($action === 'followers' || $action === 'following') {
        $local = p_clean_local((string)soap_req('local',''));
        if ($local==='') { $cur=p_require_login(); $local=soap_local_part((string)$cur['account']['email']); }
        $subs = p_subs_read($local);
        $list = $action === 'followers' ? $subs['followers'] : $subs['following'];
        p_out(['ok'=>true,'items'=>p_users_list($list)]);
    }

    p_out(['ok'=>false,'error'=>'Неизвестное действие'], 400);
} catch (Throwable $e) {
    p_out(['ok'=>false,'error'=>'Ошибка сервера'], 500);
}
