<?php
// soap backend on PHP (lighttpd + php-cgi)
// search + soft catalog, JSONP + CORS, rate-limit (DDoS protection)
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: no-referrer');

if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// ---------- config ----------
$UPSTREAM_URLS = array_filter(array_map('trim', explode(',', getenv('UPSTREAM_URLS') ?: 'http://127.0.0.1:8090')));
$SEARXNG_URLS  = array_filter(array_map('trim', explode(',', getenv('SEARXNG_URLS') ?: 'http://127.0.0.1:8899')));
foreach ($UPSTREAM_URLS as &$u) { $u = rtrim($u, '/'); }
foreach ($SEARXNG_URLS as &$u) { $u = rtrim($u, '/'); }
$RATE_MAX = 90;
$RATE_WINDOW = 60;
$RATE_DIR = '/tmp/soap_ratelimit';

// ---------- rate limit (DDoS protection) ----------
function clientIp(): string {
    $xff = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';
    if ($xff !== '') { $parts = explode(',', $xff); return trim($parts[0]); }
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}
function rateLimit(): bool {
    global $RATE_DIR, $RATE_MAX, $RATE_WINDOW;
    if (!is_dir($RATE_DIR)) { @mkdir($RATE_DIR, 0700, true); }
    $ip = clientIp();
    $safe = preg_replace('/[^A-Za-z0-9_.-]/', '_', $ip);
    $file = $RATE_DIR . '/' . $safe;
    $now = time();
    $entries = [];
    if (is_file($file)) {
        $data = file_get_contents($file);
        foreach (explode("\n", trim($data)) as $line) {
            $line = trim($line);
            if ($line === '') continue;
            $parts = explode(' ', $line, 2);
            if (isset($parts[1]) && (float)$parts[1] > $now - $RATE_WINDOW) {
                $entries[] = $line;
            }
        }
    }
    $entries[] = $now . ' ' . $now;
    file_put_contents($file, implode("\n", $entries) . "\n");
    foreach (glob($RATE_DIR . '/*') as $f) {
        if (filemtime($f) < $now - 3600) @unlink($f);
    }
    return count($entries) <= $RATE_MAX;
}

// ---------- http ----------
function httpGet(string $url, int $timeout = 25): array {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'header' => 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124 Safari/537.36',
            'timeout' => $timeout,
            'ignore_errors' => true,
        ],
    ]);
    $res = ['status' => 0, 'body' => '', 'error' => ''];
    $body = @file_get_contents($url, false, $ctx);
    $http_response_header_local = $http_response_header ?? [];
    $status = 0;
    foreach ($http_response_header_local as $h) {
        if (stripos($h, 'HTTP/') === 0) {
            preg_match('/HTTP\/[\d.]+ (\d+)/', $h, $m);
            if (isset($m[1])) $status = (int)$m[1];
        }
    }
    $res['status'] = $status;
    $res['body'] = $body === false ? '' : $body;
    if ($status === 0 && $res['body'] !== '') $res['status'] = 200;
    if ($body === false) {
        $res['error'] = 'request failed';
    }
    return $res;
}

// ---------- clean results (без Википедии и китайских/японских/корейских сайтов) ----------
$FOREIGN_RE = '/[\x{3040}-\x{30ff}\x{3400}-\x{4dbf}\x{4e00}-\x{9fff}\x{ac00}-\x{d7af}]/u';
$JUNK_HOST_RE = '/(^|\.)(zhihu\.com|baidu\.com|bilibili\.com|csdn\.net|weibo\.com|qq\.com|sina\.com\.cn|163\.com|douban\.com|tieba\.baidu\.com|translations\.telegram\.org|jianshu\.com|cnblogs\.com|toutiao\.com|aliyun\.com|taobao\.com|tmall\.com|jd\.com|wikipedia\.org|wikimedia\.org)$|\.(cn|tw|hk|jp|kr)$/i';
function plainText(string $s): string {
    $s = strip_tags($s);
    $s = html_entity_decode($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return trim(preg_replace('/\s+/', ' ', $s));
}
function cleanResults(array $items): array {
    global $FOREIGN_RE, $JUNK_HOST_RE;
    $out = [];
    foreach ($items as $it) {
        if (!isset($it['url']) || $it['url'] === '') continue;
        $title = plainText($it['title'] ?? '');
        $snippet = plainText($it['snippet'] ?? '');
        if (preg_match($FOREIGN_RE, $title . ' ' . $snippet)) continue;
        $host = '';
        try { $host = parse_url($it['url'], PHP_URL_HOST) ?: ''; } catch (\Throwable $e) { continue; }
        if ($host === '' || preg_match($JUNK_HOST_RE, $host)) continue;
        if (preg_match('/\.(json|xml|zip|exe|apk)(\?|$)/i', $it['url'])) continue;
        $out[] = [
            'title' => $title,
            'url' => $it['url'],
            'displayUrl' => $it['displayUrl'] ?? ($host ?: ''),
            'snippet' => snippetHtml((string)($it['snippet'] ?? '')),
        ];
    }
    return $out;
}
function snippetHtml(string $s): string {
    return htmlspecialchars(plainText($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
function displayUrlOf(string $url, string $cite): string {
    $host = parse_url($url, PHP_URL_HOST) ?: '';
    return $host ?: $cite;
}

// ---------- SearXNG ----------
function searxSearch(string $base, string $q, int $page, string $engines = 'yahoo'): array {
    $url = $base . '/search?q=' . urlencode($q) . '&format=json&language=ru&safesearch=0&engines=' . rawurlencode($engines) . '&pageno=' . max(1, $page);
    $r = httpGet($url, 12);
    if ($r['status'] !== 200) throw new Exception('searx status ' . $r['status']);
    $d = json_decode($r['body'], true);
    if (!is_array($d) || !isset($d['results'])) throw new Exception('searx bad json');
    $out = [];
    foreach ($d['results'] as $x) {
        $url = $x['url'] ?? '';
        if ($url === '' || !preg_match('/^https?:\/\//i', $url)) continue;
        $out[] = [
            'title' => plainText($x['title'] ?? ''),
            'url' => $url,
            'displayUrl' => displayUrlOf($url, ''),
            'snippet' => (string)($x['content'] ?? ''),
        ];
    }
    return $out;
}

// ---------- upstream (ПК с Jina) ----------
function upstreamSearch(string $base, string $q, int $page): array {
    $url = $base . '/api/search?noup=1&q=' . urlencode($q) . '&page=' . max(1, $page);
    $r = httpGet($url, 8);
    if ($r['status'] !== 200) throw new Exception('upstream status ' . $r['status']);
    $d = json_decode($r['body'], true);
    if (!is_array($d)) throw new Exception('upstream bad json');
    return ['results' => $d['results'] ?? [], 'source' => $d['source'] ?? 'upstream'];
}

// ---------- search orchestration ----------
function search(string $q, int $page): array {
    global $SEARXNG_URLS, $UPSTREAM_URLS;
    if ($q === '') return ['results' => [], 'source' => 'none'];
    // 0. свой SearXNG (на телефоне). Yahoo даёт лучшие по качеству для RU запросов;
    // Google/Yandex/Bing/Mwmbl/Seznam — резерв, если Yahoo ничего не вернул.
    foreach ($SEARXNG_URLS as $base) {
        foreach (['yahoo', 'google', 'yandex', 'bing', 'mwmbl', 'seznam'] as $engine) {
            try {
                $res = searxSearch($base, $q, $page, $engine);
                $res = cleanResults($res);
                if ($res !== []) return ['results' => $res, 'source' => 'searxng:' . $engine];
            } catch (Throwable $e) { continue; }
        }
    }
    // 0b. апстрим (ПК с Jina)
    foreach ($UPSTREAM_URLS as $base) {
        try {
            $up = upstreamSearch($base, $q, $page);
            $res = cleanResults($up['results']);
            if ($res !== []) return ['results' => $res, 'source' => 'upstream:' . $up['source']];
        } catch (Throwable $e) { continue; }
    }
    return ['results' => [], 'source' => 'none'];
}

// ---------- soft (LunaStore / OldMarket) ----------
function lunaGet(string $path): array {
    $url = 'https://api.lunastore.app/v3' . $path;
    $esc = escapeshellarg($url);
    $out = @shell_exec('php /home/user/soap_repo/cli_fetch.php ' . $esc . ' 2>/dev/null');
    if ($out === '' || $out === 'null' || $out === 'false') return [];
    $d = json_decode($out, true);
    return is_array($d) ? $d : [];
}
function lunaNormalize(array $app): array {
    $platforms = [];
    foreach ((array)($app['platforms'] ?? []) as $p) { $platforms[] = $p['name'] ?? ''; }
    return [
        'id' => $app['id'] ?? '',
        'title' => $app['title'] ?? '',
        'version' => $app['version'] ?? '',
        'developer' => $app['developer'] ?? '',
        'description' => $app['description'] ?? '',
        'icon' => $app['icon'] ?? '',
        'platforms' => implode(', ', $platforms),
        'categories' => $app['categories'] ?? '',
        'rating' => $app['rating'] ?? 0,
        'reviews' => $app['reviews'] ?? 0,
        'url' => 'https://lunastore.app/app.php?id=' . ($app['id'] ?? ''),
    ];
}
function lunaSearch(string $q, int $page, int $limit, string $cat = '', string $plat = ''): array {
    $limit = max(1, min(50, $limit));
    $offset = ($page - 1) * $limit;
    $path = '/apps/?limit=' . $limit . '&offset=' . $offset;
    if ($q !== '') $path .= '&q=' . urlencode($q);
    if ($cat !== '') $path .= '&category=' . urlencode($cat);
    if ($plat !== '') $path .= '&platform=' . urlencode($plat);
    $data = lunaGet($path);
    $results = [];
    foreach ((array)($data['results'] ?? []) as $app) { $results[] = lunaNormalize($app); }
    return ['count' => $data['count'] ?? count($results), 'results' => $results];
}
function lunaDistributions(string $id): array {
    $data = lunaGet('/apps/' . (int)$id . '/distributions/');
    $out = [];
    foreach ((array)($data['results'] ?? []) as $d) {
        $out[] = [
            'id' => $d['id'] ?? '',
            'version' => $d['version'] ?? '',
            'platform' => $d['platform']['name'] ?? '',
            'download_url' => $d['download_url'] ?? '',
            'has_download' => $d['has_download'] ?? false,
        ];
    }
    return $out;
}

$OM_API = 'http://api.oldmarket.xyz';
$omCache = ['t' => 0, 'apps' => []];
function omAllApps(): array {
    global $OM_API, $omCache;
    $now = time();
    if ($omCache['apps'] !== [] && ($now - $omCache['t']) < 300) return $omCache['apps'];
    $esc = escapeshellarg($OM_API . '/api/apps');
    $out = @shell_exec('php /home/user/soap_repo/cli_fetch.php ' . $esc . ' 2>/dev/null');
    if ($out === '' || $out === 'null' || $out === 'false') return $omCache['apps'];
    $apps = json_decode($out, true);
    if (is_array($apps)) $omCache = ['t' => $now, 'apps' => $apps];
    return $omCache['apps'];
}
function omNormalize(array $a): array {
    return [
        'id' => $a['id'] ?? '',
        'title' => $a['name'] ?? '',
        'version' => $a['version'] ?? '',
        'developer' => $a['developer'] ?? $a['author'] ?? '',
        'description' => $a['description'] ?? '',
        'icon' => 'http://oldmarket.xyz/media.php?t=icon&f=' . urlencode($a['package'] ?? $a['icon'] ?? ''),
        'category' => $a['category_label'] ?? $a['category'] ?? '',
        'rating' => $a['rating'] ?? 0,
        'downloads' => $a['downloads'] ?? 0,
        'is_game' => !empty($a['is_game']),
        'package' => $a['package'] ?? '',
        'download_url' => $OM_API . '/api/download/' . ($a['id'] ?? ''),
        'url' => 'http://oldmarket.xyz/app.php?p=' . urlencode($a['package'] ?? ''),
    ];
}
function omSearch(string $q, int $page, int $limit, string $cat = ''): array {
    global $OM_API;
    $limit = max(1, min(50, $limit));
    $all = omAllApps();
    if ($cat !== '') {
        $all = array_values(array_filter($all, function($a) use ($cat) {
            return (string)($a['category'] ?? '') === $cat;
        }));
    }
    $list = $all;
    if ($q !== '') {
        $ql = mb_strtolower($q, 'UTF-8');
        $list = array_values(array_filter($all, function($a) use ($ql) {
            $hay = mb_strtolower(($a['name'] ?? '') . ' ' . ($a['package'] ?? '') . ' ' . ($a['developer'] ?? '') . ' ' . ($a['description'] ?? ''), 'UTF-8');
            return mb_strpos($hay, $ql, 0, 'UTF-8') !== false;
        }));
    } else {
        usort($list, function($a, $b) {
            return (($b['downloads'] ?? 0) <=> ($a['downloads'] ?? 0));
        });
    }
    $offset = ($page - 1) * $limit;
    $slice = array_slice($list, $offset, $limit);
    $results = array_map('omNormalize', $slice);
    return ['count' => count($list), 'results' => $results];
}
function softCategories(string $store): array {
    if ($store === 'oldmarket') {
        $all = omAllApps();
        $cnt = [];
        foreach ($all as $a) {
            $k = $a['category'] ?? 'user';
            if (!isset($cnt[$k])) $cnt[$k] = ['code' => $k, 'name' => $a['category_label'] ?? $k, 'count' => 0];
            $cnt[$k]['count']++;
        }
        uasort($cnt, function($a, $b){ return $b['count'] <=> $a['count']; });
        return ['store' => 'oldmarket', 'categories' => array_values($cnt), 'platforms' => []];
    }
    $c = lunaGet('/categories/');
    $p = lunaGet('/platforms/');
    $cats = [];
    foreach ((array)($c['results'] ?? []) as $x) {
        $cats[] = ['code' => (string)($x['id'] ?? ''), 'name' => $x['name'] ?? ''];
    }
    $plats = [];
    foreach ((array)($p['results'] ?? []) as $x) {
        $plats[] = ['code' => $x['code'] ?? '', 'name' => $x['name'] ?? ''];
    }
    return ['store' => 'luna', 'categories' => $cats, 'platforms' => $plats];
}

// ---------- jsonp / json ----------
function validCallback(string $v): string {
    return (preg_match('/^[A-Za-z_$][\w$.]{0,63}$/', $v)) ? $v : '';
}
function sendJson(int $code, array $obj, string $cb = '') {
    $body = json_encode($obj, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($cb !== '') {
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=120');
        echo $cb . '(' . $body . ');';
    } else {
        http_response_code($code);
        header('Cache-Control: public, max-age=120');
        echo $body;
    }
    exit;
}

// ---------- rate limit enforcement ----------
if (!rateLimit()) {
    http_response_code(429);
    header('Retry-After: 60');
    echo json_encode(['results' => [], 'error' => 'rate limit'], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------- routing ----------
$q = $_GET['q'] ?? '';
if ($q === '' && isset($_SERVER['REQUEST_URI'])) {
    $qs = parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY) ?: '';
    parse_str($qs, $_rq2);
    if (isset($_rq2['q'])) { $q = $_rq2['q']; $_GET = array_merge($_GET, $_rq2); }
}
$page = max(1, (int)($_GET['page'] ?? 1));
$cb = validCallback($_GET['callback'] ?? '');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($path === '/api/search') {
    $noup = $_GET['noup'] ?? '';
    $res = search($q, $page);
    sendJson(200, ['results' => $res['results'], 'source' => $res['source']], $cb);
}
if ($path === '/api/soft') {
    $store = ($_GET['store'] ?? '') === 'oldmarket' ? 'oldmarket' : 'luna';
    $limit = max(1, min(50, (int)($_GET['limit'] ?? 20)));
    $cat = $_GET['cat'] ?? '';
    $plat = $_GET['plat'] ?? '';
    try {
        if ($store === 'oldmarket') {
            $r = omSearch($q, $page, $limit, $cat);
        } else {
            $r = lunaSearch($q, $page, $limit, $cat, $plat);
        }
        $r['store'] = $store;
        sendJson(200, $r, $cb);
    } catch (Throwable $e) {
        sendJson(200, ['store' => $store, 'count' => 0, 'results' => [], 'error' => $e->getMessage()], $cb);
    }
}
if ($path === '/api/soft/categories') {
    $store = ($_GET['store'] ?? '') === 'oldmarket' ? 'oldmarket' : 'luna';
    try {
        sendJson(200, softCategories($store), $cb);
    } catch (Throwable $e) {
        sendJson(200, ['store' => $store, 'categories' => [], 'platforms' => [], 'error' => $e->getMessage()], $cb);
    }
}
if ($path === '/api/luna/distributions') {
    $id = $_GET['id'] ?? '';
    try {
        sendJson(200, ['results' => lunaDistributions($id)], $cb);
    } catch (Throwable $e) {
        sendJson(200, ['results' => [], 'error' => $e->getMessage()], $cb);
    }
}

http_response_code(404);
echo json_encode(['error' => 'not found'], JSON_UNESCAPED_UNICODE);
