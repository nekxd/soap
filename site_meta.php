<?php
declare(strict_types=1);
require_once __DIR__ . '/lib/soap_lib.php';
soap_api_headers();
$cb = soap_valid_callback((string)($_GET['callback'] ?? ''));
$meta = soap_site_meta_get();
// only expose safe fields
$notices = [];
foreach (($meta['notices'] ?? []) as $n) {
    if (!is_array($n)) continue;
    $notices[] = ['id'=>(int)($n['id']??0),'text'=>(string)($n['text']??''),'type'=>(string)($n['type']??'info'),'t'=>(int)($n['t']??0)];
}
$countdowns = [];
foreach (($meta['countdowns'] ?? []) as $c) {
    if (!is_array($c)) continue;
    $countdowns[] = ['id'=>(int)($c['id']??0),'title'=>(string)($c['title']??''),'date'=>(string)($c['date']??''),'ts'=>(int)($c['ts']??0)];
}
soap_api_out(['ok'=>true,'notices'=>$notices,'countdowns'=>$countdowns], 200, $cb);
