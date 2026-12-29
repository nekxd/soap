#!/usr/bin/env python3
# /home/user/soap_repo/soft.py — Python CGI for /api/soft, /api/soft/categories, /api/luna/distributions
# Stores: luna (LunaStore, Windows), oldmarket (Android), oddmarket (oddmarket.ct.ws, Android)
import sys, os, json, time, hashlib, urllib.request, urllib.parse, re, subprocess

sys.stdout.reconfigure(encoding='utf-8', errors='replace')

CACHE_DIR = '/tmp/soap_soft_cache'
UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/124 Safari/537.36'
ODD_BASE = 'https://oddmarket.ct.ws'


def cache_path(key):
    return os.path.join(CACHE_DIR, hashlib.md5(key.encode('utf-8')).hexdigest() + '.json')


def cache_get(key, ttl):
    p = cache_path(key)
    try:
        if ttl > 0 and time.time() - os.path.getmtime(p) <= ttl:
            with open(p, 'r', encoding='utf-8') as f:
                return json.load(f)
    except Exception:
        pass
    return None


def cache_any(key):
    try:
        with open(cache_path(key), 'r', encoding='utf-8') as f:
            return json.load(f)
    except Exception:
        return None


def cache_put(key, data):
    try:
        os.makedirs(CACHE_DIR, exist_ok=True)
        p = cache_path(key)
        tmp = p + '.tmp' + str(os.getpid())
        with open(tmp, 'w', encoding='utf-8') as f:
            json.dump(data, f, ensure_ascii=False)
        os.replace(tmp, p)
    except Exception:
        pass


def http_json(url, timeout=7, tries=2, ttl=120, headers=None, cache_key=None):
    ck = cache_key or url
    cached = cache_get(ck, ttl)
    if cached is not None:
        return cached
    last_err = None
    for attempt in range(tries):
        try:
            req = urllib.request.Request(url, headers=headers or {
                'User-Agent': UA,
                'Accept': 'application/json',
                'Accept-Language': 'ru-RU,ru;q=0.9',
            })
            with urllib.request.urlopen(req, timeout=timeout) as r:
                body = r.read()
            data = json.loads(body.decode('utf-8', errors='replace'))
            cache_put(ck, data)
            return data
        except Exception as e:
            last_err = e
            time.sleep(0.2)
    stale = cache_any(ck)
    if stale is not None:
        return stale
    raise last_err if last_err else Exception('fetch failed')


def json_response(data, status=200):
    body = json.dumps(data, ensure_ascii=False)
    cb = params.get('callback', [''])[0] if 'params' in globals() else ''
    if cb and not re.match(r'^[A-Za-z_$][A-Za-z0-9_$.]{0,63}$', cb):
        cb = ''
    if cb:
        out = (cb + '(' + body + ');').encode('utf-8')
        ctype = 'application/javascript; charset=utf-8'
    else:
        out = body.encode('utf-8')
        ctype = 'application/json; charset=utf-8'
    sys.stdout.buffer.write((
        'Status: %d\r\n'
        'Content-Type: %s\r\n'
        'Access-Control-Allow-Origin: *\r\n'
        'Cache-Control: public, max-age=60\r\n'
        'Content-Length: %d\r\n'
        '\r\n' % (status, ctype, len(out))
    ).encode('utf-8'))
    sys.stdout.buffer.write(out)
    sys.stdout.buffer.flush()


_req_uri = os.environ.get('REQUEST_URI', '') or ''
_req_parsed = urllib.parse.urlparse(_req_uri)
# lighttpd rewrite drops QUERY_STRING, but REQUEST_URI still has the original query
qs = _req_parsed.query if _req_parsed.query else os.environ.get('QUERY_STRING', '')
params = urllib.parse.parse_qs(qs, keep_blank_values=True)


def get_param(name, default=''):
    v = params.get(name, [default])
    return v[0] if v else default


store = get_param('store', 'luna')
q = get_param('q', '').strip()
try:
    page = max(1, int(get_param('page', '1') or '1'))
except Exception:
    page = 1
try:
    limit = int(get_param('limit', '12') or '12')
except Exception:
    limit = 12
limit = max(1, min(12, limit))
cat = get_param('cat', '').strip()
plat = get_param('plat', '').strip()
req_path = urllib.parse.urlparse(os.environ.get('REQUEST_URI', '') or '').path


def error_response(msg, status=200):
    json_response({'error': str(msg)[:300], 'results': [], 'count': 0}, status)


# ---------- LunaStore (Windows) ----------
def luna_normalize(app):
    platforms = []
    for p in app.get('platforms') or []:
        if isinstance(p, dict):
            platforms.append(str(p.get('name') or ''))
        else:
            platforms.append(str(p))
    cats = []
    for c in app.get('categories') or []:
        if isinstance(c, dict):
            cats.append(str(c.get('name') or ''))
        else:
            cats.append(str(c))
    dev = app.get('original_author') or ''
    if not dev:
        u = app.get('user')
        if isinstance(u, dict):
            dev = u.get('username') or ''
    return {
        'id': app.get('id', ''),
        'title': app.get('title', ''),
        'version': app.get('version', ''),
        'developer': dev,
        'description': app.get('description', ''),
        'icon': app.get('icon_url') or app.get('icon') or '',
        'platforms': ', '.join([x for x in platforms if x]),
        'categories': ', '.join([x for x in cats if x]),
        'rating': app.get('rating', 0),
        'reviews': app.get('reviews_count', app.get('reviews', 0)),
        'url': 'https://lunastore.app/app.php?id=' + str(app.get('id', '')),
    }


# ---------- OldMarket (Android) ----------
def om_load():
    return http_json('http://api.oldmarket.xyz/api/apps', timeout=12, tries=2, ttl=1800)


def om_normalize(a):
    pkg = a.get('package') or a.get('package_name') or a.get('icon') or ''
    return {
        'id': a.get('id', ''),
        'title': a.get('name', ''),
        'version': a.get('version', ''),
        'developer': a.get('developer') or a.get('author', ''),
        'description': a.get('description', ''),
        'icon': 'http://oldmarket.xyz/media.php?t=icon&f=' + urllib.parse.quote(str(pkg)),
        'category': a.get('category_label') or a.get('category', ''),
        'rating': a.get('rating', 0),
        'downloads': a.get('downloads', 0),
        'is_game': bool(a.get('is_game')),
        'package': a.get('package', ''),
        'download_url': 'http://api.oldmarket.xyz/api/download/' + str(a.get('id', '')),
        'url': 'http://oldmarket.xyz/app.php?p=' + urllib.parse.quote(str(pkg)),
    }


# ---------- OddMarket (oddmarket.ct.ws) ----------
def _odd_read(url, cookie, timeout=12):
    headers = {
        'User-Agent': UA,
        'Accept': 'application/json, text/plain, */*',
        'Accept-Language': 'ru-RU,ru;q=0.9,en;q=0.8',
        'Referer': ODD_BASE + '/?i=1',
        'X-Requested-With': 'XMLHttpRequest',
    }
    if cookie:
        headers['Cookie'] = cookie
    req = urllib.request.Request(url, headers=headers)
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return r.read().decode('utf-8', errors='replace')


def odd_cookie(force=False):
    key = 'oddmarket_cookie'
    if not force:
        c = cache_get(key, 18000)
        if isinstance(c, dict) and c.get('cookie'):
            return c['cookie']
    try:
        html = _odd_read(ODD_BASE + '/', '', timeout=12)
        m = re.search(r'a\s*=\s*toNumbers\("([0-9a-fA-F]{32})"\)\s*,\s*b\s*=\s*toNumbers\("([0-9a-fA-F]{32})"\)\s*,\s*c\s*=\s*toNumbers\("([0-9a-fA-F]{32})"\)', html)
        if not m:
            raise Exception('oddmarket challenge not found')
        a, b, c = m.group(1), m.group(2), m.group(3)
        p = subprocess.run(
            ['/usr/bin/openssl', 'enc', '-d', '-aes-128-cbc', '-K', a, '-iv', b, '-nopad'],
            input=bytes.fromhex(c), stdout=subprocess.PIPE, stderr=subprocess.PIPE, timeout=6
        )
        if p.returncode != 0 or len(p.stdout) < 16:
            raise Exception('oddmarket aes solve failed')
        cookie = '__test=' + p.stdout[:16].hex()
        cache_put(key, {'cookie': cookie, 'ts': time.time()})
        return cookie
    except Exception:
        old = cache_any(key)
        if isinstance(old, dict) and old.get('cookie'):
            return old['cookie']
        raise


def odd_fetch(path, ttl=180, timeout=25):
    key = 'odd:' + path
    cached = cache_get(key, ttl)
    if cached is not None:
        return cached
    last_err = None
    for attempt in range(2):
        try:
            ck = odd_cookie(force=(attempt > 0))
            text = _odd_read(ODD_BASE + path, ck, timeout=timeout)
            try:
                data = json.loads(text)
            except Exception:
                # anti-bot challenge returned again — refresh cookie and retry
                raise Exception('oddmarket non-json response')
            if isinstance(data, dict):
                cache_put(key, data)
                return data
            raise Exception('oddmarket bad json')
        except Exception as e:
            last_err = e
            time.sleep(0.2)
    stale = cache_any(key)
    if stale is not None:
        return stale
    raise last_err if last_err else Exception('oddmarket fetch failed')


def odd_normalize(a):
    pkg = str(a.get('pkg') or a.get('package') or '')
    versions = a.get('versions') or []
    dl = a.get('download_url') or ''
    version = a.get('version') or ''
    if versions and isinstance(versions, list):
        for v in versions:
            if isinstance(v, dict) and v.get('latest'):
                dl = dl or str(v.get('download_url') or '')
                version = version or str(v.get('version') or '')
                break
        if not dl:
            for v in versions:
                if isinstance(v, dict) and v.get('download_url'):
                    dl = str(v.get('download_url') or '')
                    version = version or str(v.get('version') or '')
                    break
    icon = str(a.get('icon') or '')
    if icon.startswith('/'):
        icon = ODD_BASE + icon
    cat = str(a.get('category') or '')
    mina = str(a.get('min_android') or '')
    return {
        'id': pkg,
        'title': str(a.get('name') or pkg),
        'version': version,
        'developer': str(a.get('developer') or a.get('author') or ''),
        'description': str(a.get('description') or ''),
        'icon': icon,
        'platforms': ('Android ' + mina) if mina else 'Android',
        'category': cat,
        'categories': cat,
        'rating': a.get('rating_avg') or 0,
        'reviews': a.get('rating_total') or 0,
        'package': pkg,
        'is_game': (str(a.get('cat') or '') == 'b'),
        'download_url': dl,
        'url': ODD_BASE + '/?' + urllib.parse.quote(pkg, safe=''),
    }


def odd_list(page_no, q_text='', tab='all'):
    path = '/?api=1&page=%d&tab=%s&lite=1' % (max(1, page_no), urllib.parse.quote(tab or 'all'))
    if q_text:
        path += '&q=' + urllib.parse.quote(q_text)
    d = odd_fetch(path)
    items = d.get('items') or []
    if not isinstance(items, list):
        items = []
    results = []
    for a in items:
        if isinstance(a, dict):
            results.append(odd_normalize(a))
    has_more = bool(d.get('hasMore'))
    has_prev = bool(d.get('hasPrev'))
    count = (max(1, page_no) - 1) * limit + len(results) + (limit if has_more else 0)
    out = {'store': 'oddmarket', 'count': count, 'results': results, 'hasMore': has_more, 'hasPrev': has_prev, 'page': max(1, page_no)}
    if not results:
        out['notice'] = 'Каталог OddMarket сейчас пуст или недоступен. Открыть сайт: https://oddmarket.ct.ws'
    return out


try:
    if req_path.startswith('/api/soft/categories'):
        if store == 'oldmarket':
            apps = om_load()
            if not isinstance(apps, list):
                apps = []
            cnt = {}
            for a in apps:
                if not isinstance(a, dict):
                    continue
                k = str(a.get('category_code') or a.get('category') or 'user')
                if k not in cnt:
                    cnt[k] = {'code': k, 'name': a.get('category_label') or k, 'count': 0}
                cnt[k]['count'] += 1
            cats = sorted(cnt.values(), key=lambda x: -x['count'])
            json_response({'store': 'oldmarket', 'categories': cats, 'platforms': []})
        elif store == 'oddmarket':
            json_response({'store': 'oddmarket', 'categories': [
                {'code': 'a', 'name': 'Приложения', 'count': 0},
                {'code': 'b', 'name': 'Игры', 'count': 0},
            ], 'platforms': []})
        else:
            c = http_json('https://api.lunastore.app/v3/categories/', timeout=7, tries=2, ttl=3600)
            p = http_json('https://api.lunastore.app/v3/platforms/', timeout=7, tries=2, ttl=3600)
            cats = []
            for x in (c.get('results') or []) if isinstance(c, dict) else []:
                cats.append({'code': str(x.get('id', '')), 'name': x.get('name', '')})
            plats = []
            for x in (p.get('results') or []) if isinstance(p, dict) else []:
                plats.append({'code': x.get('code', ''), 'name': x.get('name', '')})
            json_response({'store': 'luna', 'categories': cats, 'platforms': plats})

    elif req_path.startswith('/api/luna/distributions'):
        app_id = re.sub(r'[^0-9]', '', get_param('id', '')) or '0'
        d = http_json('https://api.lunastore.app/v3/apps/%s/distributions/' % app_id, timeout=7, tries=2, ttl=300)
        out = []
        for x in (d.get('results') or []) if isinstance(d, dict) else []:
            pf = x.get('platform') or {}
            out.append({
                'id': x.get('id', ''),
                'version': x.get('version', ''),
                'platform': pf.get('name', '') if isinstance(pf, dict) else '',
                'download_url': x.get('download_url', ''),
                'has_download': bool(x.get('has_download')),
            })
        json_response({'results': out})

    elif req_path.startswith('/api/soft'):
        if store == 'oldmarket':
            apps = om_load()
            if not isinstance(apps, list):
                apps = []
            if cat:
                apps = [a for a in apps if isinstance(a, dict) and str(a.get('category_code') or a.get('category') or '') == cat]
            if q:
                ql = q.lower()
                def hay(a):
                    return (str(a.get('name', '')) + ' ' + str(a.get('package', '')) + ' ' +
                            str(a.get('developer', '')) + ' ' + str(a.get('description', ''))).lower()
                apps = [a for a in apps if isinstance(a, dict) and ql in hay(a)]
            apps = [a for a in apps if isinstance(a, dict)]
            apps.sort(key=lambda a: a.get('downloads', 0) or 0, reverse=True)
            total = len(apps)
            offset = (page - 1) * limit
            result = [om_normalize(a) for a in apps[offset:offset + limit]]
            json_response({'store': 'oldmarket', 'count': total, 'results': result})
        elif store == 'oddmarket':
            tab = cat if cat in ('a', 'b', 'all') else 'all'
            try:
                out = odd_list(page, q, tab)
            except Exception as e:
                stale_note = 'Не удалось подключиться к OddMarket: ' + str(e)[:160]
                out = {'store': 'oddmarket', 'count': 0, 'results': [], 'hasMore': False, 'hasPrev': False, 'notice': stale_note}
            json_response(out)
        else:
            path = '/apps/?limit=%d&offset=%d' % (limit, (page - 1) * limit)
            if q:
                path += '&q=' + urllib.parse.quote(q)
            if cat:
                path += '&category=' + urllib.parse.quote(cat)
            if plat:
                path += '&platform=' + urllib.parse.quote(plat)
            d = http_json('https://api.lunastore.app/v3' + path, timeout=7, tries=2, ttl=120)
            results = []
            for app in (d.get('results') or []) if isinstance(d, dict) else []:
                if isinstance(app, dict):
                    results.append(luna_normalize(app))
            cnt = d.get('count', len(results)) if isinstance(d, dict) else len(results)
            json_response({'store': 'luna', 'count': cnt, 'results': results})
    else:
        error_response('not found', 404)
except Exception as e:
    error_response(e)
