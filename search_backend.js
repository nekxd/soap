#!/usr/bin/env node
/**
 * soap search backend — поиск по интернету без сторонних прокси (без Jina и mail.ru).
 *
 * Источники по приоритету (каждый скрапится напрямую):
 *   1. Google (HTML)           — основной поисковик
 *   2. Bing (HTML)             — русская выдача
 *   3. Brave Search (HTML)     — независимый поисковик
 *   4. DuckDuckGo html         — запасной
 *   5. DuckDuckGo Lite         — упрощённая версия DDG
 *   6. mwmbl.org (JSON API)    — независимый индекс
 *   7. r.jina.ai (reader API)  — последний резерв
 *
 * Отдаёт JSON или JSONP (?callback=fn) — JSONP нужен старым устройствам
 * (Android 1.6–4.3, Symbian, Opera Mini), у которых нет CORS/fetch.
 * Работает по обычному HTTP, внешних npm-пакетов не требует.
 *
 * Запуск отдельно:  node search_backend.js [порт]     (по умолчанию 8090)
 */
'use strict';

const https = require('https');
const http = require('http');
const zlib = require('zlib');
const { URL } = require('url');

const UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36';
const SOURCE_TIMEOUT = 8000;
const CACHE_TTL = 10 * 60 * 1000;
const CACHE_MAX = 300;
const RATE_LIMIT = 40; // запросов в минуту с одного IP

const cache = new Map();
const rate = new Map();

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
        if (res.statusCode >= 300 && res.statusCode < 400 && res.headers.location && redirects++ < 3) {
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
          if (size > 3 * 1024 * 1024) { req.destroy(); return done(new Error('too large')); }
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

/* ===================== GOOGLE ===================== */
function parseGoogle(html) {
  const out = [];
  html = String(html || '');
  
  // Парсинг основных результатов поиска Google
  const divRe = /<div[^>]*class="[^"]*g[^"]*"[^>]*>/g;
  const starts = [];
  let m;
  while ((m = divRe.exec(html)) !== null) {
    starts.push({ index: m.index, tagEnd: m.index + m[0].length });
  }
  
  for (let i = 0; i < starts.length; i++) {
    const s = starts[i];
    const limit = i + 1 < starts.length ? starts[i + 1].index : html.length;
    const chunk = html.slice(s.tagEnd, limit);
    
    // Находим ссылку
    const linkMatch = chunk.match(/<a[^>]*href="([^"]+)"[^>]*>/);
    if (!linkMatch) continue;
    
    let url = linkMatch[1];
    // Декодируем Google URL
    if (url.includes('/url?')) {
      const urlMatch = url.match(/[?&]q=([^&]+)/);
      if (urlMatch) {
        try { url = decodeURIComponent(urlMatch[1]); } catch (e) {}
      }
    }
    
    if (!/^https?:\/\//i.test(url) || url.includes('google.com/search') || url.includes('google.com/url')) continue;
    
    // Находим заголовок
    const titleMatch = chunk.match(/<h3[^>]*>([\s\S]*?)<\/h3>/i);
    if (!titleMatch) continue;
    const title = plainText(titleMatch[1]);
    if (!title) continue;
    
    // Находим сниппет
    const snippetMatch = chunk.match(/<div[^>]*class="[^"]*VwiC3b[^"]*"[^>]*>([\s\S]*?)<\/div>/i) ||
                         chunk.match(/<span[^>]*class="[^"]*st[^"]*"[^>]*>([\s\S]*?)<\/span>/i);
    
    // Находим отображаемый URL
    const citeMatch = chunk.match(/<cite[^>]*>([\s\S]*?)<\/cite>/i);
    
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, citeMatch ? citeMatch[1] : ''),
      snippet: snippetHtml(snippetMatch ? snippetMatch[1] : '')
    });
  }
  
  return dedupe(out);
}

async function googleSearch(q, page) {
  const start = (page - 1) * 10;
  const eq = encodeURIComponent(q);
  const urls = [
    'https://www.google.com/search?q=' + eq + '&lr=lang_ru&hl=ru&num=10&start=' + start,
    'https://www.google.com/search?q=' + eq + '&num=10&start=' + start,
    'https://www.google.ru/search?q=' + eq + '&num=10&start=' + start
  ];
  
  for (const u of urls) {
    try {
      const r = await fetchText(u, { 
        timeout: 6000,
        headers: { 
          'Accept-Language': 'ru-RU,ru;q=0.9,en;q=0.8',
          'Accept': 'text/html,application/xhtml+xml'
        }
      });
      const items = parseGoogle(r.body);
      if (items.length) return items;
    } catch (e) {}
  }
  return [];
}

/* ===================== BRAVE SEARCH ===================== */
function parseBrave(html) {
  const out = [];
  html = String(html || '');
  
  // Brave использует класс "snippet" для результатов
  const divRe = /<div[^>]*class="[^"]*snippet[^"]*"[^>]*>/g;
  const starts = [];
  let m;
  while ((m = divRe.exec(html)) !== null) {
    starts.push({ index: m.index, tagEnd: m.index + m[0].length });
  }
  
  for (let i = 0; i < starts.length; i++) {
    const s = starts[i];
    const limit = i + 1 < starts.length ? starts[i + 1].index : html.length;
    const chunk = html.slice(s.tagEnd, limit);
    
    // Находим основную ссылку
    const linkMatch = chunk.match(/<a[^>]*class="[^"]*result-header[^"]*"[^>]*href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/i);
    if (!linkMatch) continue;
    
    const url = decodeEntities(linkMatch[1]);
    if (!/^https?:\/\//i.test(url) || url.includes('search.brave.com')) continue;
    
    const title = plainText(linkMatch[2]);
    if (!title) continue;
    
    // Находим описание
    const descMatch = chunk.match(/<p[^>]*class="[^"]*snippet-description[^"]*"[^>]*>([\s\S]*?)<\/p>/i);
    
    // Находим URL для отображения
    const citeMatch = chunk.match(/<cite[^>]*>([\s\S]*?)<\/cite>/i);
    
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, citeMatch ? citeMatch[1] : ''),
      snippet: snippetHtml(descMatch ? descMatch[1] : '')
    });
  }
  
  return dedupe(out);
}

async function braveSearch(q, page) {
  const offset = (page - 1) * 10;
  const eq = encodeURIComponent(q);
  const url = 'https://search.brave.com/search?q=' + eq + '&offset=' + offset;
  
  try {
    const r = await fetchText(url, { 
      timeout: 6000,
      headers: { 
        'Accept-Language': 'ru-RU,ru;q=0.9',
        'Accept': 'text/html'
      }
    });
    return parseBrave(r.body);
  } catch (e) {
    return [];
  }
}

/* ===================== BING ===================== */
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
    const p = blk.match(/<p\b[^>]*>([\s\S]*?)<\/p>/i) || blk.match(/class="b_algoSlug"[^>]*>([\s\S]*?)<\/div>/i);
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

async function bingSearch(q, page) {
  const first = (page - 1) * 10 + 1;
  const eq = encodeURIComponent(q);
  const urls = [
    'https://www.bing.com/search?q=' + eq + '&setlang=ru&cc=RU&count=10&first=' + first,
    'https://www.bing.com/search?q=' + eq + '&mkt=ru-RU&FORM=QBLH&first=' + first,
    'https://www.bing.com/search?q=' + eq + '&first=' + first
  ];
  for (const u of urls) {
    try {
      const r = await fetchText(u, { timeout: 6000 });
      const items = parseBing(r.body);
      if (items.length) return items;
    } catch (e) {}
  }
  return [];
}

/* ===================== DUCKDUCKGO HTML ===================== */
function resolveDdgHref(href) {
  href = decodeEntities(href);
  const m = href.match(/[?&]uddg=([^&]+)/);
  if (m) { try { return decodeURIComponent(m[1]); } catch (e) { return ''; } }
  if (href.indexOf('//') === 0) return 'https:' + href;
  return href;
}

function parseDdg(html) {
  const out = [];
  html = String(html || '');
  const tagRe = /<a\b[^>]*class="[^"]*result__a[^"]*"[^>]*>/g;
  const starts = [];
  let m;
  while ((m = tagRe.exec(html)) !== null) starts.push({ index: m.index, tag: m[0], tagEnd: m.index + m[0].length });
  for (let i = 0; i < starts.length; i++) {
    const s = starts[i];
    const hrefM = s.tag.match(/href="([^"]+)"/);
    if (!hrefM) continue;
    const url = resolveDdgHref(hrefM[1]);
    if (!/^https?:\/\//i.test(url) || url.indexOf('duckduckgo.com/y.js') !== -1) continue;
    const close = html.indexOf('</a>', s.tagEnd);
    const title = plainText(html.slice(s.tagEnd, close > 0 ? close : s.tagEnd));
    if (!title) continue;
    const limit = i + 1 < starts.length ? starts[i + 1].index : html.length;
    const chunk = html.slice(s.tagEnd, limit);
    const sn = chunk.match(/class="result__snippet"[^>]*>([\s\S]*?)<\/a>/i);
    const un = chunk.match(/class="result__url"[^>]*>([\s\S]*?)<\/a>/i);
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, un ? un[1] : ''),
      snippet: snippetHtml(sn ? sn[1] : '')
    });
  }
  return dedupe(out);
}

async function ddgSearch(q, page) {
  const off = (page - 1) * 30;
  const body = 'q=' + encodeURIComponent(q) + '&kl=ru-ru' + (off ? '&s=' + off + '&dc=' + (off + 1) : '');
  const r = await fetchText('https://html.duckduckgo.com/html/', {
    body: body,
    headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'Referer': 'https://html.duckduckgo.com/' }
  });
  return parseDdg(r.body);
}

/* ===================== DUCKDUCKGO LITE ===================== */
function parseDdgLite(html) {
  const out = [];
  html = String(html || '');
  
  // DDG Lite использует простую разметку с таблицами
  // Результаты находятся в <tr> с классом "result-link"
  const linkRe = /<a[^>]*class="[^"]*result-link[^"]*"[^>]*href="([^"]+)"[^>]*>([\s\S]*?)<\/a>/gi;
  let m;
  
  while ((m = linkRe.exec(html)) !== null) {
    let url = m[1];
    const title = plainText(m[2]);
    
    if (!title) continue;
    
    // Декодируем DDG redirect URL
    url = resolveDdgHref(url);
    if (!/^https?:\/\//i.test(url) || url.includes('duckduckgo.com')) continue;
    
    // Находим сниппет — он идёт после ссылки в той же строке таблицы
    const idx = m.index + m[0].length;
    const nextTr = html.indexOf('<tr', idx);
    const chunk = html.slice(idx, nextTr > 0 ? nextTr : idx + 500);
    
    const snippetMatch = chunk.match(/<td[^>]*class="[^"]*result-snippet[^"]*"[^>]*>([\s\S]*?)<\/td>/i);
    
    out.push({
      title: title,
      url: url,
      displayUrl: displayUrlOf(url, ''),
      snippet: snippetHtml(snippetMatch ? snippetMatch[1] : '')
    });
  }
  
  return dedupe(out);
}

async function ddgLiteSearch(q, page) {
  const off = (page - 1) * 30;
  const body = 'q=' + encodeURIComponent(q) + '&kl=ru-ru' + (off ? '&s=' + off : '');
  const r = await fetchText('https://lite.duckduckgo.com/lite/', {
    body: body,
    timeout: 6000,
    headers: { 
      'Content-Type': 'application/x-www-form-urlencoded', 
      'Referer': 'https://lite.duckduckgo.com/lite/'
    }
  });
  return parseDdgLite(r.body);
}

/* ===================== MWMBL ===================== */
async function mwmblSearch(q, page) {
  const r = await fetchText('https://mwmbl.org/api/v1/search/?s=' + encodeURIComponent(q), { timeout: 7000 });
  let data;
  try { data = JSON.parse(r.body); } catch (e) { return []; }
  if (!Array.isArray(data)) return [];
  const join = (arr) => (arr || []).map((t) => t.is_bold ? '\u0001' + t.value + '\u0002' : t.value).join('');
  const all = [];
  for (const d of data) {
    if (!d || !/^https?:\/\//i.test(d.url || '')) continue;
    const title = plainText(join(d.title).replace(/[\u0001\u0002]/g, ''));
    if (!title) continue;
    const sn = join(d.extract);
    all.push({
      title: title,
      url: d.url,
      displayUrl: displayUrlOf(d.url, ''),
      snippet: escapeHtml(plainText(sn.replace(/[\u0001\u0002]/g, ''))).slice(0, 400)
    });
  }
  return dedupe(all).slice((page - 1) * 10, page * 10);
}

/* ===================== JINA READER ===================== */
async function jinaSearch(q, page) {
  const eq = encodeURIComponent(q);
  // Используем Jina Reader для получения поисковых результатов
  const url = 'https://r.jina.ai/https://www.google.com/search?q=' + eq + '&start=' + ((page - 1) * 10);
  
  try {
    const r = await fetchText(url, { 
      timeout: 11000,
      headers: { 
        'Accept': 'text/plain',
        'X-Return-Format': 'text'
      }
    });
    
    // Парсим текстовый вывод Jina Reader
    const lines = r.body.split('\n').filter(l => l.trim());
    const out = [];
    
    for (let i = 0; i < lines.length; i++) {
      const line = lines[i];
      
      // Ищем строки с URL (обычно в квадратных скобках или после "Link:")
      const urlMatch = line.match(/https?:\/\/[^\s\]]+/);
      if (!urlMatch) continue;
      
      const url = urlMatch[0];
      if (url.includes('google.com/search') || url.includes('google.com/url')) continue;
      
      // Заголовок — строка перед URL или сам текст
      let title = line.replace(/https?:\/\/[^\s\]]+/g, '').trim();
      if (!title && i > 0) title = lines[i - 1].trim();
      if (!title) title = url;
      
      // Сниппет — следующая строка
      const snippet = i + 1 < lines.length ? lines[i + 1] : '';
      
      out.push({
        title: plainText(title).slice(0, 200) || url,
        url: url,
        displayUrl: displayUrlOf(url, ''),
        snippet: escapeHtml(plainText(snippet)).slice(0, 400)
      });
    }
    
    return dedupe(out).slice(0, 10);
  } catch (e) {
    return [];
  }
}

/* ===================== WIKIPEDIA ===================== */
async function wikiSearch(q, page) {
  const u = 'https://ru.wikipedia.org/w/api.php?action=query&list=search&format=json&formatversion=2&srlimit=10&sroffset=' +
    ((page - 1) * 10) + '&srsearch=' + encodeURIComponent(q);
  const r = await fetchText(u, { timeout: 6000 });
  let data;
  try { data = JSON.parse(r.body); } catch (e) { return []; }
  const list = (data && data.query && data.query.search) || [];
  return list.map((it) => {
    const url = 'https://ru.wikipedia.org/wiki/' + encodeURIComponent(String(it.title).replace(/ /g, '_')).replace(/%3A/g, ':').replace(/%2C/g, ',').replace(/%28/g, '(').replace(/%29/g, ')');
    const sn = String(it.snippet || '').replace(/<span class="searchmatch">/g, '<b>').replace(/<\/span>/g, '</b>');
    return {
      title: it.title + ' — Википедия',
      url: url,
      displayUrl: 'ru.wikipedia.org/wiki/' + String(it.title).replace(/ /g, '_'),
      snippet: snippetHtml(sn)
    };
  });
}

/* ===================== ORCHESTRATION ===================== */
function delay(ms) { return new Promise((r) => setTimeout(r, ms)); }
function safe(p) { return Promise.resolve(p).then((r) => r || [], () => []); }

async function search(query, page) {
  query = String(query || '').replace(/\s+/g, ' ').trim().slice(0, 300);
  page = Math.max(1, Math.min(parseInt(page, 10) || 1, 20));
  if (!query) return { results: [], source: 'none' };

  const key = query.toLowerCase() + '|' + page;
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

  // Пробуем Google первым
  const google = safe(googleSearch(query, page));
  let r = await Promise.race([google, delay(2500).then(() => null)]);
  if (r && r.length) return finish(r, 'google');

  // Параллельно запускаем Bing и Brave
  const bing = safe(bingSearch(query, page));
  const brave = safe(braveSearch(query, page));
  
  r = await google;
  if (r.length) return finish(r, 'google');
  
  r = await bing;
  if (r.length) return finish(r, 'bing');
  
  r = await brave;
  if (r.length) return finish(r, 'brave');
  
  // Запасные варианты
  const ddg = safe(ddgSearch(query, page));
  r = await ddg;
  if (r.length) return finish(r, 'duckduckgo');
  
  // DDG Lite как запасной вариант
  r = await safe(ddgLiteSearch(query, page));
  if (r.length) return finish(r, 'duckduckgo-lite');
  
  r = await safe(mwmblSearch(query, page));
  if (r.length) return finish(r, 'mwmbl');
  
  // Последний резерв — Jina Reader
  r = await safe(jinaSearch(query, page));
  return finish(r, r.length ? 'jina' : 'none');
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

/* params: { q, page, callback } */
function handleSearchRequest(req, res, params) {
  const cb = /^[A-Za-z_$][\w$.]{0,63}$/.test(params.callback || '') ? params.callback : '';
  function send(code, obj) {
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

  if (!allowed(clientIp(req))) return send(429, { results: [], error: 'rate limit' });
  search(params.q, params.page).then(
    (r) => send(200, r),
    () => send(200, { results: [], source: 'none' })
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
        callback: u.searchParams.get('callback')
      });
    }
    res.writeHead(200, { 'Content-Type': 'text/plain; charset=utf-8' });
    res.end('soap search backend: /api/search?q=...&page=1[&callback=fn]');
  });
  server.listen(port, () => console.log('[soap search] http://0.0.0.0:' + port + '/api/search?q=test'));
  return server;
}

module.exports = {
  search: search,
  handleSearchRequest: handleSearchRequest,
  startServer: startServer,
  parseBing: parseBing,
  parseDdg: parseDdg,
  parseDdgLite: parseDdgLite
};

if (require.main === module) {
  startServer(parseInt(process.argv[2] || process.env.PORT || '8090', 10));
}
