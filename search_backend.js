#!/usr/bin/env node
/**
 * soap backend — единый бэкенд для сайта soap (nekxd/soap).
 *
 * Возможности:
 *   1. Поиск по интернету:
 *        - основной источник: r.jina.ai (скрапит DuckDuckGo Lite + DuckDuckGo HTML);
 *        - фолбэк: прямой скрапинг Bing (работает, даже если r.jina.ai недоступен).
 *   2. Раздел «Софт»:
 *        - Windows: LunaStore API v3 (https://api.lunastore.app/v3/)
 *        - Android: OldMarket API (http://api.oldmarket.xyz/api/)
 *
 * Отдаёт JSON или JSONP (?callback=fn) — JSONP нужен старым устройствам
 * (Android 1.6–4.3, Symbian, Opera Mini), у которых нет CORS/fetch.
 * Работает по обычному HTTP, внешних npm-пакетов не требует.
 *
 * Запуск:  node search_backend.js [порт]     (по умолчанию 8090)
 */
'use strict';

const https = require('https');
const http = require('http');
const zlib = require('zlib');
const { URL } = require('url');

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';
const SOURCE_TIMEOUT = 12000;
const CACHE_TTL = 10 * 60 * 1000;
const CACHE_MAX = 300;
const RATE_LIMIT = 60; // запросов в минуту с одного IP

const cache = new Map();
const rate = new Map();

/*
 * Апстримы поиска (через запятую, пробуются по порядку до Jina/Bing):
 *   SEARXNG_URLS - свои инстансы SearXNG, например http://192.168.0.136:8888
 *   UPSTREAM_URLS - другие копии этого бэкенда (например, на ПК, где Jina доступна)
 */
const SEARXNG_URLS = (process.env.SEARXNG_URLS || '').split(',').map((s) => s.trim().replace(/\/+$/, '')).filter(Boolean);
const UPSTREAM_URLS = (process.env.UPSTREAM_URLS || '').split(',').map((s) => s.trim().replace(/\/+$/, '')).filter(Boolean);

const FOREIGN_RE = /[\u3040-\u30ff\u3400-\u4dbf\u4e00-\u9fff\uac00-\ud7af]/;
const JUNK_HOST_RE = /(^|\.)(zhihu\.com|baidu\.com|bilibili\.com|csdn\.net|weibo\.com|qq\.com|sina\.com\.cn|163\.com|douban\.com|sohu\.com|tieba\.baidu\.com|translations\.telegram\.org|jianshu\.com|cnblogs\.com|toutiao\.com|aliyun\.com|taobao\.com|tmall\.com|jd\.com)$|\.(cn|tw|hk|jp|kr)$/i;

/* ===================== HTTP ===================== */
function fetchText(target, opts) {
  opts = opts || {};
  return new Promise((resolve, reject) => {
    let redirects = 0;
    let finished = false;
    const timer = setTimeout(() => done(new Error('timeout')), opts.timeout || SOURCE_TIMEOUT);

    function done(err, val) {
      if (finished) return;
      finished = true;
      clearTimeout(timer);
      if (err) reject(err); else resolve(val);
    }

    function go(href) {
      let u;
      try { u = new URL(href); } catch (e) { return done(e); }
      const lib = u.protocol === 'http:' ? http : https;
      const headers = Object.assign({
        'User-Agent': UA,
        'Accept': 'text/html,application/json;q=0.9,*/*;q=0.8',
        'Accept-Language': 'ru-RU,ru;q=0.9,en;q=0.4',
        'Accept-Encoding': 'gzip, deflate'
      }, opts.headers || {});
      if (opts.body) headers['Content-Length'] = Buffer.byteLength(opts.body);

      const req = lib.request(u, { method: opts.body ? 'POST' : 'GET', headers: headers }, (res) => {
        if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location && redirects++ < 4) {
          res.resume();
          return go(new URL(res.headers.location, u).toString());
        }
        let stream = res;
        const enc = String(res.headers['content-encoding'] || '').toLowerCase();
        if (enc === 'gzip') stream = res.pipe(zlib.createGunzip());
        else if (enc === 'deflate') stream = res.pipe(zlib.createInflate());
        const chunks = [];
        let size = 0;
        stream.on('data', (c) => {
          size += c.length;
          if (size > 6 * 1024 * 1024) { req.destroy(); return done(new Error('too large')); }
          chunks.push(c);
        });
        stream.on('end', () => done(null, { status: res.statusCode, body: Buffer.concat(chunks).toString('utf8') }));
        stream.on('error', done);
      });
      req.on('error', done);
      if (opts.body) req.write(opts.body);
      req.end();
    }

    go(target);
  });
}

/* ===================== TEXT HELPERS ===================== */
function decodeEntities(s) {
  return String(s || '')
    .replace(/&#x([0-9a-f]+);/gi, (m, h) => safeFromCode(parseInt(h, 16)))
    .replace(/&#(\d+);/g, (m, d) => safeFromCode(parseInt(d, 10)))
    .replace(/&nbsp;/g, ' ')
    .replace(/&quot;/g, '"')
    .replace(/&apos;|&#39;/g, "'")
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/&amp;/g, '&');
}

function safeFromCode(n) {
  try { return String.fromCodePoint(n); } catch (e) { return ''; }
}

function escapeHtml(s) {
  return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

function plainText(html) {
  return decodeEntities(String(html || '').replace(/<[^>]*>/g, ' ')).replace(/\s+/g, ' ').trim();
}

/* Оставляем только <b> — всё остальное экранируется, поэтому клиент может вставлять сниппет как HTML */
function snippetHtml(raw) {
  let s = String(raw || '');
  s = s.replace(/<\s*(?:strong|b)\b[^>]*>/gi, '\u0001').replace(/<\s*\/\s*(?:strong|b)\s*>/gi, '\u0002');
  s = s.replace(/<[^>]*>/g, ' ');
  s = decodeEntities(s).replace(/\s+/g, ' ').replace(/\s*(Подробнее|Read more|Learn more)\s*$/i, '').trim();
  if (s.length > 400) s = s.slice(0, 397).replace(/[\u0001\u0002]/g, '') + '...';
  return escapeHtml(s).replace(/\u0001/g, '<b>').replace(/\u0002/g, '</b>');
}

function displayUrlOf(url, cite) {
  if (cite) {
    const c = plainText(cite).replace(/^https?:\/\//i, '').replace(/\s*[›»]\s*/g, '/').replace(/\s+/g, '').replace(/\/$/, '');
    if (c && c.indexOf('.') !== -1) return c.length > 85 ? c.slice(0, 82) + '...' : c;
  }
  try {
    const u = new URL(url);
    const d = u.hostname + (u.pathname !== '/' ? u.pathname : '');
    return d.length > 85 ? d.slice(0, 82) + '...' : d;
  } catch (e) {
    return url;
  }
}

function dedupe(items) {
  const seen = {};
  const out = [];
  for (const it of items) {
    const key = it.url.replace(/^https?:\/\/(www\.)?/i, '').replace(/\/$/, '');
    if (!seen[key]) { seen[key] = 1; out.push(it); }
  }
  return out;
}

/* ===================== RELEVANCE FILTER ===================== */
/*
 * Отсеиваем явно нерелевантные результаты. Основная проблема — поисковик
 * иногда подмешивает посторонние сайты (в т.ч. китайские) для русских
 * запросов. Считаем, что результат релевантен, если хотя бы одно
 * значимое слово запроса встречается в заголовке/сниппете/URL.
 */
function queryTokens(q) {
  return String(q || '')
    .toLowerCase()
    .replace(/[^\wа-яё\s-]/gi, ' ')
    .split(/\s+/)
    .filter((w) => w.length >= 3);
}

/* Транслит для сравнения латиница/кириллица (частый случай: "minecraft"/"майнкрафт") */
function translit(s) {
  const map = { а:'a',б:'b',в:'v',г:'g',д:'d',е:'e',ё:'e',ж:'zh',з:'z',и:'i',й:'y',
    к:'k',л:'l',м:'m',н:'n',о:'o',п:'p',р:'r',с:'s',т:'t',у:'u',ф:'f',х:'h',ц:'c',
    ч:'ch',ш:'sh',щ:'sch',ъ:'',ы:'y',ь:'',э:'e',ю:'yu',я:'ya' };
  return String(s || '').toLowerCase().replace(/[а-яё]/g, (c) => map[c] || c);
}

function isRelevant(item, tokens) {
  if (!tokens.length) return true;
  const hay = translit((item.title || '') + ' ' + (item.snippet || '') + ' ' + (item.url || ''));
  for (const t of tokens) {
    const tt = translit(t);
    if (hay.indexOf(tt) !== -1) return true;
    // «ё» и «е» взаимозаменяемы
    if (tt.indexOf('e') !== -1 && hay.indexOf(tt.replace(/e/g, 'e')) !== -1) return true;
  }
  return false;
}

/* Доля релевантных результатов; если их слишком мало — выдачу считаем мусорной */
function relevanceRatio(items, q) {
  const tokens = queryTokens(q);
  if (!tokens.length || !items.length) return 1;
  let ok = 0;
  for (const it of items) if (isRelevant(it, tokens)) ok++;
  return ok / items.length;
}

/* Оставляем только релевантные. Если релевантных нет — возвращаем пусто:
 * лучше показать «ничего не найдено», чем мусор (китайские/случайные сайты). */
function filterRelevant(items, q) {
  items = cleanResults(items);
  const tokens = queryTokens(q);
  if (!tokens.length) return items;
  return items.filter((it) => isRelevant(it, tokens));
}

/* Выкидываем китайские/японские/корейские сайты и мусорные выдачи (json, переводы) */
function cleanResults(items) {
  return (items || []).filter((it) => {
    if (!it || !it.url) return false;
    if (FOREIGN_RE.test(String(it.title || '') + ' ' + String(it.snippet || ''))) return false;
    let host = '';
    try { host = new URL(it.url).hostname; } catch (e) { return false; }
    if (JUNK_HOST_RE.test(host)) return false;
    if (/\.(json|xml|zip|exe|apk)(\?|$)/i.test(it.url)) return false;
    return true;
  });
}

/* Один SearXNG-инстанс: /search?format=json */
async function searxSearch(base, q, page) {
  const u = base + '/search?q=' + encodeURIComponent(q) + '&format=json&language=ru&safesearch=0&pageno=' + page;
  const r = await fetchText(u, { timeout: 12000, headers: { 'Accept': 'application/json' } });
  if (r.status !== 200) throw new Error('searx status ' + r.status);
  const d = JSON.parse(r.body);
  return (d.results || []).map((x) => ({
    title: plainText(x.title || ''),
    url: x.url,
    displayUrl: displayUrlOf(x.url, ''),
    snippet: snippetHtml(x.content || '')
  })).filter((x) => x.url && /^https?:\/\//i.test(x.url));
}

async function upstreamSearch(base, q, page) {
  const u = base + '/api/search?noup=1&q=' + encodeURIComponent(q) + '&page=' + page;
  const r = await fetchText(u, { timeout: 25000, headers: { 'Accept': 'application/json' } });
  if (r.status !== 200) throw new Error('upstream status ' + r.status);
  const d = JSON.parse(r.body);
  return { results: d.results || [], source: d.source || 'upstream' };
}

/* ===================== JINA READER (r.jina.ai) ===================== */
/*
 * r.jina.ai отдаёт страницу в виде чистого Markdown.
 * Используется как скрапер для DuckDuckGo Lite и DuckDuckGo HTML.
 * Может быть недоступен с некоторых IP (HTTP 451) — тогда сработает фолбэк.
 */
async function jinaReader(targetUrl, opts) {
  opts = opts || {};
  const headers = Object.assign({
    'Accept': 'text/plain',
    'X-Return-Format': 'markdown'
  }, opts.headers || {});
  const r = await fetchText('https://r.jina.ai/' + targetUrl, {
    timeout: opts.timeout || 14000,
    headers: headers
  });
  if (r.status !== 200) throw new Error('jina status ' + r.status);
  return r.body;
}

function resolveDdgHref(href) {
  href = decodeEntities(href);
  const m = href.match(/[?&]uddg=([^&]+)/);
  if (m) { try { return decodeURIComponent(m[1]); } catch (e) { return ''; } }
  if (href.indexOf('//') === 0) return 'https:' + href;
  return href;
}

/*
 * Парсит Markdown-вывод Jina для DDG Lite.
 * Формат строк:
 *   1.[Заголовок](https://duckduckgo.com/l/?uddg=...)
 *   **сниппет** с выделением
 *   www.example.com
 */
function parseJinaDdgLite(md) {
  const out = [];
  const lines = String(md || '').split('\n');
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i].trim();
    const m = line.match(/^\d+\.\s*\[([^\]]+)\]\((https?:\/\/[^)]+)\)/);
    if (!m) continue;
    const title = plainText(m[1]);
    const url = resolveDdgHref(m[2]);
    if (!title || !/^https?:\/\//i.test(url)) continue;
    if (/duckduckgo\.com/i.test(url)) continue;

    let snippet = '';
    let displayUrl = '';
    for (let j = i + 1; j < Math.min(i + 4, lines.length); j++) {
      const nxt = lines[j].trim();
      if (!nxt) continue;
      if (/^\d+\.\s*\[/.test(nxt)) break;
      if (/^[a-z0-9.-]+\.[a-z]{2,}(\/\S*)?$/i.test(nxt) && !displayUrl) {
        displayUrl = nxt;
      } else if (!snippet) {
        snippet = nxt;
      }
    }
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrl || displayUrlOf(url, ''),
      snippet: snippetHtml(snippet)
    });
  }
  return dedupe(out);
}

/*
 * Парсит Markdown-вывод Jina для DDG HTML.
 */
function parseJinaDdgHtml(md) {
  const out = [];
  const lines = String(md || '').split('\n');
  for (let i = 0; i < lines.length; i++) {
    const line = lines[i].trim();
    const m = line.match(/\[([^\]]+)\]\((https?:\/\/[^)]+)\)/);
    if (!m) continue;
    const url = resolveDdgHref(m[2]);
    if (!/^https?:\/\//i.test(url)) continue;
    if (/duckduckgo\.com/i.test(url)) continue;
    const title = plainText(m[1]);
    if (!title || title.length < 2) continue;
    let snippet = '';
    for (let j = i + 1; j < Math.min(i + 3, lines.length); j++) {
      const nxt = lines[j].trim();
      if (!nxt || /^\[/.test(nxt)) continue;
      snippet = nxt;
      break;
    }
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, ''),
      snippet: snippetHtml(snippet)
    });
  }
  return dedupe(out);
}

async function jinaDdgLiteSearch(q, page) {
  const off = (page - 1) * 30;
  const target = 'https://lite.duckduckgo.com/lite/?q=' + encodeURIComponent(q) + '&kl=ru-ru' + (off ? '&s=' + off : '');
  const md = await jinaReader(target, { timeout: 14000 });
  return parseJinaDdgLite(md);
}

async function jinaDdgHtmlSearch(q, page) {
  const off = (page - 1) * 30;
  const target = 'https://html.duckduckgo.com/html/?q=' + encodeURIComponent(q) + '&kl=ru-ru' + (off ? '&s=' + off + '&dc=' + (off + 1) : '');
  const md = await jinaReader(target, { timeout: 14000 });
  return parseJinaDdgHtml(md);
}

/* ===================== BING (прямой скрапинг, фолбэк) ===================== */
function unBingUrl(href) {
  href = decodeEntities(href);
  if (!/bing\.com\/ck\/a/i.test(href)) return href;
  const m = href.match(/[?&]u=([^&]+)/);
  if (!m) return '';
  let v = m[1];
  try { v = decodeURIComponent(v); } catch (e) {}
  if (/^https?:\/\//i.test(v)) return v;
  if (v.indexOf('a1') === 0) v = v.slice(2);
  v = v.replace(/-/g, '+').replace(/_/g, '/');
  while (v.length % 4) v += '=';
  try {
    const d = Buffer.from(v, 'base64').toString('utf8');
    if (/^https?:\/\//i.test(d)) return d;
  } catch (e) {}
  return '';
}

function parseBing(html) {
  const out = [];
  const parts = String(html || '').split('<li class="b_algo"').slice(1);
  for (const part of parts) {
    const end = part.indexOf('</li>');
    const blk = end > 0 ? part.slice(0, end) : part;
    const h = blk.match(/<h2[^>]*>\s*<a\b[^>]*?href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/i);
    if (!h) continue;
    const url = unBingUrl(h[1]);
    if (!/^https?:\/\//i.test(url) || /(^|\.)bing\.com\//i.test(url.replace(/^https?:\/\//i, ''))) continue;
    const title = plainText(h[2]);
    if (!title) continue;
    const p = blk.match(/<p\b[^>]*>([\s\S]*?)<\/p>/i);
    const cite = blk.match(/<cite[^>]*>([\s\S]*?)<\/cite>/i);
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, cite ? cite[1] : ''),
      snippet: snippetHtml(p ? p[1] : '')
    });
  }
  return dedupe(out);
}

/*
 * Bing с этого IP отдаёт релевантную русскую выдачу ТОЛЬКО когда заданы
 * регион/язык (setlang=ru&cc=RU&mkt=ru-RU). Без них приходит «мусор»
 * (иногда с китайскими/случайными сайтами). Поэтому ВСЕГДА добавляем
 * эти параметры — «голых» URL больше нет.
 *
 * ВАЖНО: Bing отдаёт «мусор» (Stack Overflow, случайные сайты) примерно
 * в половине случаев — это анти-скрапинг. Один и тот же запрос при
 * повторе даёт то мусор, то нормальную выдачу. Поэтому делаем несколько
 * попыток и берём первый ответ с приемлемой релевантностью.
 */
async function bingSearchOnce(q, page, nonce) {
  const first = (page - 1) * 10 + 1;
  const eq = encodeURIComponent(q);
  const ruParams = '&setlang=ru&cc=RU&mkt=ru-RU&setmkt=ru-RU&FORM=QBLH';
  const u = 'https://www.bing.com/search?q=' + eq + ruParams +
    '&count=10&first=' + first + (nonce ? '&cvid=' + nonce : '');
  const r = await fetchText(u, { timeout: 9000 });
  return parseBing(r.body);
}

async function bingSearch(q, page) {
  let best = [];
  let bestRatio = -1;
  // до 4 попыток — Bing «мусорит» случайно, повтор часто даёт норму
  for (let attempt = 0; attempt < 4; attempt++) {
    let items = [];
    try {
      items = await bingSearchOnce(q, page, attempt ? String(Date.now()) + attempt : '');
    } catch (e) { items = []; }
    if (!items.length) continue;
    const ratio = relevanceRatio(items, q);
    if (ratio > bestRatio) { bestRatio = ratio; best = items; }
    if (ratio >= 0.6) break; // достаточно хорошая выдача — дальше не мучаем Bing
  }
  return best;
}

/* ===================== ORCHESTRATION (поиск) ===================== */
function safe(p) { return Promise.resolve(p).then((r) => r || [], () => []); }

async function search(query, page, noup) {
  query = String(query || '').replace(/\s+/g, ' ').trim().slice(0, 300);
  page = Math.max(1, Math.min(parseInt(page, 10) || 1, 20));
  if (!query) return { results: [], source: 'none' };

  const key = 'q:' + query.toLowerCase() + '|' + page;
  const hit = cache.get(key);
  if (hit && Date.now() - hit.t < CACHE_TTL) return hit.v;

  function finish(results, source) {
    const v = { results: results, source: source };
    if (results.length) {
      if (cache.size >= CACHE_MAX) cache.delete(cache.keys().next().value);
      cache.set(key, { t: Date.now(), v: v });
    }
    return v;
  }

  let r, f;

  // 0. Свой SearXNG (самый качественный источник)
  for (const base of SEARXNG_URLS) {
    r = await safe(searxSearch(base, query, page));
    f = cleanResults(r);
    if (f.length) return finish(f, 'searxng');
  }

  // 0b. Другой экземпляр этого бэкенда (например, на ПК, где Jina доступна)
  if (!noup) {
    for (const base of UPSTREAM_URLS) {
      try {
        const up = await upstreamSearch(base, query, page);
        f = cleanResults(up.results);
        if (f.length) return finish(f, 'upstream:' + up.source);
      } catch (e) { /* пробуем дальше */ }
    }
  }

  // 1. DDG Lite через Jina (основной источник, если r.jina.ai доступен)
  r = await safe(jinaDdgLiteSearch(query, page));
  f = filterRelevant(r, query);
  if (f.length && relevanceRatio(r, query) >= 0.4) return finish(f, 'jina-duckduckgo-lite');

  // 2. DDG HTML через Jina
  r = await safe(jinaDdgHtmlSearch(query, page));
  f = filterRelevant(r, query);
  if (f.length && relevanceRatio(r, query) >= 0.4) return finish(f, 'jina-duckduckgo-html');

  // 3. Bing напрямую с русскими параметрами (основной рабочий источник,
  //    с повторами против «мусорной» выдачи)
  r = await safe(bingSearch(query, page));
  f = filterRelevant(r, query);
  if (f.length) return finish(f, 'bing');

  // 4. Последний резерв — Jina (без китайского и мусорных хостов)
  r = cleanResults(await safe(jinaDdgLiteSearch(query, page)));
  if (r.length) return finish(r, 'jina-duckduckgo-lite');
  r = cleanResults(await safe(jinaDdgHtmlSearch(query, page)));
  return finish(r, r.length ? 'jina-duckduckgo-html' : 'none');
}

/* ===================== СОФТ: LunaStore (Windows) ===================== */
const LUNA_API = 'https://api.lunastore.app/v3';

async function lunaGet(path) {
  const r = await fetchText(LUNA_API + path, {
    timeout: 14000,
    headers: { 'Accept': 'application/json', 'Accept-Language': 'ru' }
  });
  return JSON.parse(r.body);
}

function lunaNormalize(app) {
  const platforms = (app.platforms || []).map((p) => p.name).join(', ');
  return {
    id: app.id,
    title: app.title,
    version: app.version || '',
    developer: (app.user && app.user.username) || app.original_author || '',
    description: app.slogan || app.description || '',
    icon: app.icon_url || '',
    platforms: platforms,
    categories: (app.categories || []).map((c) => c.name).join(', '),
    rating: app.rating || 0,
    reviews: app.reviews_count || 0,
    url: 'https://lunastore.app/app.php?id=' + app.id
  };
}

async function lunaSearch(q, page, limit, cat, plat) {
  limit = limit || 20;
  const offset = (page - 1) * limit;
  let path = '/apps/?limit=' + limit + '&offset=' + offset;
  if (q) path += '&q=' + encodeURIComponent(q);
  if (cat) path += '&category=' + encodeURIComponent(cat);
  if (plat) path += '&platform=' + encodeURIComponent(plat);
  const data = await lunaGet(path);
  const results = (data.results || []).map(lunaNormalize);
  return { count: data.count || results.length, results: results };
}

async function lunaDistributions(id) {
  const data = await lunaGet('/apps/' + parseInt(id, 10) + '/distributions/');
  return (data.results || []).map((d) => ({
    id: d.id,
    version: d.version,
    platform: (d.platform && d.platform.name) || '',
    download_url: d.download_url,
    has_download: d.has_download
  }));
}

/* ===================== СОФТ: OldMarket (Android) ===================== */
const OM_API = 'http://api.oldmarket.xyz';

let omCache = { t: 0, apps: [] };
async function omAllApps() {
  if (omCache.apps.length && Date.now() - omCache.t < 5 * 60 * 1000) return omCache.apps;
  const r = await fetchText(OM_API + '/api/apps', { timeout: 14000 });
  const apps = JSON.parse(r.body);
  if (Array.isArray(apps)) omCache = { t: Date.now(), apps: apps };
  return omCache.apps;
}

function omNormalize(a) {
  return {
    id: a.id,
    title: a.name,
    version: a.version || '',
    developer: a.developer || a.author || '',
    description: a.description || '',
    icon: 'http://oldmarket.xyz/media.php?t=icon&f=' + encodeURIComponent(a.package || a.icon || ''),
    category: a.category_label || a.category || '',
    rating: a.rating || 0,
    downloads: a.downloads || 0,
    is_game: !!a.is_game,
    package: a.package || '',
    download_url: OM_API + '/api/download/' + a.id,
    url: 'http://oldmarket.xyz/app.php?p=' + encodeURIComponent(a.package || '')
  };
}

async function omSearch(q, page, limit, cat) {
  limit = limit || 20;
  let all = await omAllApps();
  if (cat) all = all.filter((a) => String(a.category || '') === cat);
  let list = all;
  if (q) {
    const ql = q.toLowerCase();
    list = all.filter((a) =>
      String(a.name || '').toLowerCase().indexOf(ql) !== -1 ||
      String(a.package || '').toLowerCase().indexOf(ql) !== -1 ||
      String(a.developer || '').toLowerCase().indexOf(ql) !== -1 ||
      String(a.description || '').toLowerCase().indexOf(ql) !== -1
    );
  } else {
    list = all.slice().sort((a, b) => (b.downloads || 0) - (a.downloads || 0));
  }
  const offset = (page - 1) * limit;
  const slice = list.slice(offset, offset + limit);
  return { count: list.length, results: slice.map(omNormalize) };
}

/* ===================== HTTP API ===================== */
function clientIp(req) {
  return String(req.headers['x-forwarded-for'] || req.socket.remoteAddress || '').split(',')[0].trim();
}

function allowed(ip) {
  const now = Date.now();
  let e = rate.get(ip);
  if (!e || now > e.reset) { e = { count: 0, reset: now + 60000 }; rate.set(ip, e); }
  e.count++;
  if (rate.size > 5000) {
    rate.forEach((v, k) => { if (now > v.reset) rate.delete(k); });
  }
  return e.count <= RATE_LIMIT;
}

function sendJson(req, res, code, obj, cb) {
  let body = JSON.stringify(obj);
  if (cb) {
    body = body.replace(/\u2028/g, '\\u2028').replace(/\u2029/g, '\\u2029');
    res.writeHead(200, { 'Content-Type': 'application/javascript; charset=utf-8', 'Access-Control-Allow-Origin': '*', 'Cache-Control': 'public, max-age=120' });
    res.end(cb + '(' + body + ');');
  } else {
    res.writeHead(code, { 'Content-Type': 'application/json; charset=utf-8', 'Access-Control-Allow-Origin': '*', 'Cache-Control': 'public, max-age=120' });
    res.end(body);
  }
}

function validCallback(v) {
  return /^[A-Za-z_$][\w$.]{0,63}$/.test(v || '') ? v : '';
}

function handleSearchRequest(req, res, params) {
  const cb = validCallback(params.callback);
  if (!allowed(clientIp(req))) return sendJson(req, res, 429, { results: [], error: 'rate limit' }, cb);
  search(params.q, params.page, params.noup).then(
    (r) => sendJson(req, res, 200, r, cb),
    () => sendJson(req, res, 200, { results: [], source: 'none' }, cb)
  );
}

/* Раздел «Софт»: /api/soft?store=luna|oldmarket&q=&page=&limit= */
function handleSoftRequest(req, res, params) {
  const cb = validCallback(params.callback);
  if (!allowed(clientIp(req))) return sendJson(req, res, 429, { results: [], error: 'rate limit' }, cb);

  const store = params.store === 'oldmarket' ? 'oldmarket' : 'luna';
  const page = Math.max(1, parseInt(params.page, 10) || 1);
  const limit = Math.min(50, Math.max(1, parseInt(params.limit, 10) || 20));
  const q = String(params.q || '').trim().slice(0, 100);

  const cat = String(params.cat || '').slice(0, 40);
  const plat = String(params.plat || '').slice(0, 40);
  const task = store === 'oldmarket'
    ? omSearch(q, page, limit, cat)
    : lunaSearch(q, page, limit, cat, plat);

  task.then(
    (r) => sendJson(req, res, 200, Object.assign({ store: store }, r), cb),
    () => sendJson(req, res, 200, { store: store, count: 0, results: [] }, cb)
  );
}

async function softCategories(store) {
  if (store === 'oldmarket') {
    const all = await omAllApps();
    const cnt = {};
    all.forEach((a) => { const k = a.category || 'user'; cnt[k] = cnt[k] || { code: k, name: a.category_label || k, count: 0 }; cnt[k].count++; });
    return Object.keys(cnt).map((k) => cnt[k]).sort((a, b) => b.count - a.count);
  }
  const c = await lunaGet('/categories/');
  const p = await lunaGet('/platforms/');
  return {
    categories: (c.results || []).map((x) => ({ code: String(x.id), name: x.name })),
    platforms: (p.results || []).map((x) => ({ code: x.code, name: x.name }))
  };
}

function handleSoftCatsRequest(req, res, params) {
  const cb = validCallback(params.callback);
  const store = params.store === 'oldmarket' ? 'oldmarket' : 'luna';
  softCategories(store).then(
    (r) => sendJson(req, res, 200, store === 'oldmarket' ? { store: store, categories: r, platforms: [] } : Object.assign({ store: store }, r), cb),
    () => sendJson(req, res, 200, { store: store, categories: [], platforms: [] }, cb)
  );
}

/* Дистрибутивы LunaStore: /api/luna/distributions?id=32 */
function handleLunaDistRequest(req, res, params) {
  const cb = validCallback(params.callback);
  if (!allowed(clientIp(req))) return sendJson(req, res, 429, { results: [], error: 'rate limit' }, cb);
  lunaDistributions(params.id).then(
    (r) => sendJson(req, res, 200, { results: r }, cb),
    () => sendJson(req, res, 200, { results: [] }, cb)
  );
}

function startServer(port) {
  const server = http.createServer((req, res) => {
    const u = new URL(req.url, 'http://localhost');
    if (req.method === 'OPTIONS') {
      res.writeHead(204, { 'Access-Control-Allow-Origin': '*', 'Access-Control-Allow-Methods': 'GET, OPTIONS', 'Access-Control-Allow-Headers': 'Content-Type' });
      return res.end();
    }
    if (u.pathname === '/api/search') {
      return handleSearchRequest(req, res, {
        q: u.searchParams.get('q'),
        page: u.searchParams.get('page'),
        noup: u.searchParams.get('noup'),
        callback: u.searchParams.get('callback')
      });
    }
    if (u.pathname === '/api/soft') {
      return handleSoftRequest(req, res, {
        store: u.searchParams.get('store'),
        q: u.searchParams.get('q'),
        page: u.searchParams.get('page'),
        limit: u.searchParams.get('limit'),
        cat: u.searchParams.get('cat'),
        plat: u.searchParams.get('plat'),
        callback: u.searchParams.get('callback')
      });
    }
    if (u.pathname === '/api/soft/categories') {
      return handleSoftCatsRequest(req, res, { store: u.searchParams.get('store'), callback: u.searchParams.get('callback') });
    }
    if (u.pathname === '/api/luna/distributions') {
      return handleLunaDistRequest(req, res, {
        id: u.searchParams.get('id'),
        callback: u.searchParams.get('callback')
      });
    }
    res.writeHead(200, { 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('soap backend:\n/api/search?q=...&page=1[&callback=fn]\n/api/soft?store=luna|oldmarket&q=...&page=1[&callback=fn]\n/api/luna/distributions?id=32[&callback=fn]');
  });
  server.listen(port, () => console.log('[soap backend] http://0.0.0.0:' + port + '/api/search?q=test'));
  return server;
}

module.exports = {
  search: search,
  lunaSearch: lunaSearch,
  lunaDistributions: lunaDistributions,
  omSearch: omSearch,
  handleSearchRequest: handleSearchRequest,
  startServer: startServer,
  parseJinaDdgLite: parseJinaDdgLite,
  parseJinaDdgHtml: parseJinaDdgHtml,
  parseBing: parseBing
};

if (require.main === module) {
  startServer(parseInt(process.argv[2] || process.env.PORT || '8090', 10));
}
