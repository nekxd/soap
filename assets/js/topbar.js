/* topbar.js — mail.ru-style portal bar + account status (login@soap.mail) on every soap page.
   Include right after <body>: <script type="text/javascript" src="assets/js/topbar.js"></script>
   Also provides old-mail.ru-style dialogs instead of browser prompt/alert/confirm:
   soapAlert(text, cb), soapConfirm(text, cb(ok)), soapPrompt(text, value, cb(valueOrNull)) */
/* capture JS errors (old browsers like RetroZilla/Gecko 1.8.1 silently break on modern APIs) */
window.onerror = function (msg, url, line) {
  try {
    if (!window._soapErrs) window._soapErrs = [];
    if (window._soapErrs.length < 6) window._soapErrs.push(String(msg) + ' @' + String(url).split('/').pop() + ':' + line);
  } catch (e) {}
  return false;
};
(function () {
  if (window.soapDialog) return;
  var open = null;

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text != null) e.appendChild(document.createTextNode(text));
    return e;
  }
  function close(result) {
    if (!open) return;
    var o = open; open = null;
    try { o.bg.parentNode.removeChild(o.bg); } catch (e) {}
    if (o.prevKey !== undefined) document.onkeydown = o.prevKey;
    try { if (o.prevFocus && o.prevFocus.focus) o.prevFocus.focus(); } catch (e) {}
    if (typeof o.cb === 'function') o.cb(result);
  }

  // kind: 'alert' | 'confirm' | 'prompt'
  window.soapDialog = function (kind, text, opts, cb) {
    opts = opts || {};
    var body = document.body || document.getElementsByTagName('body')[0];
    if (!body) {
      if (kind === 'prompt') { var v = window.prompt(text, opts.value || ''); if (cb) cb(v); }
      else if (kind === 'confirm') { var c = window.confirm(text); if (cb) cb(c); }
      else { window.alert(text); if (cb) cb(true); }
      return;
    }
    if (open) close(kind === 'prompt' ? null : false);

    var bg = el('div', 'sdlg-bg');
    var box = el('div', 'sdlg');
    var head = el('div', 'sdlg-head', opts.title || 'soap');
    var x = el('a', 'sdlg-x', '\u00d7');
    x.href = '#'; x.title = 'Закрыть';
    x.onclick = function () { close(kind === 'prompt' ? null : (kind === 'alert')); return false; };
    head.appendChild(x);
    box.appendChild(head);

    var inner = el('div', 'sdlg-body');
    var lines = String(text == null ? '' : text).split('\n');
    var p = el('div', 'sdlg-text');
    for (var i = 0; i < lines.length; i++) {
      if (i) p.appendChild(document.createElement('br'));
      p.appendChild(document.createTextNode(lines[i]));
    }
    inner.appendChild(p);

    var input = null;
    if (kind === 'prompt') {
      input = el('input', 'sdlg-inp');
      input.type = 'text';
      input.value = opts.value == null ? '' : String(opts.value);
      if (opts.maxLength) input.maxLength = opts.maxLength;
      inner.appendChild(input);
    }

    var btns = el('div', 'sdlg-btns');
    var ok = el('button', 'sdlg-btn sdlg-ok', opts.okText || (kind === 'alert' ? 'Закрыть' : 'OK'));
    ok.type = 'button';
    ok.onclick = function () { close(kind === 'prompt' ? input.value : true); };
    btns.appendChild(ok);
    if (kind !== 'alert') {
      var cancel = el('button', 'sdlg-btn sdlg-cancel', opts.cancelText || 'Отмена');
      cancel.type = 'button';
      cancel.onclick = function () { close(kind === 'prompt' ? null : false); };
      btns.appendChild(cancel);
    }
    inner.appendChild(btns);
    box.appendChild(inner);
    bg.appendChild(box);
    bg.onclick = function (ev) {
      ev = ev || window.event;
      if ((ev.target || ev.srcElement) === bg) close(kind === 'prompt' ? null : (kind === 'alert'));
    };

    open = {bg: bg, cb: cb, prevKey: document.onkeydown, prevFocus: document.activeElement};
    document.onkeydown = function (ev) {
      ev = ev || window.event;
      var k = ev.keyCode || ev.which;
      if (k === 27) { close(kind === 'prompt' ? null : (kind === 'alert')); return false; }
      if (k === 13) { ok.onclick(); return false; }
    };
    body.appendChild(bg);
    try {
      if (input) { input.focus(); input.select(); } else ok.focus();
    } catch (e) {}
  };
  window.soapAlert = function (text, cb, opts) { window.soapDialog('alert', text, opts, cb); };
  window.soapConfirm = function (text, cb, opts) { window.soapDialog('confirm', text, opts, function (r) { if (r && cb) cb(); }); };
  window.soapPrompt = function (text, value, cb, opts) {
    opts = opts || {}; opts.value = value;
    window.soapDialog('prompt', text, opts, cb);
  };
})();

/* maintenance mode: admin.php sets the flag, account.php?action=me reports it; visitors are sent to offline.html, admins see a warning */
(function () {
  var p = String(window.location.pathname || '');
  p = p.substring(p.lastIndexOf('/') + 1) || 'index.html';
  if (p === 'offline.html' || p === 'admin.html' || p === 'login.html') return;
  function get(url, cb) {
    var x;
    try { x = new XMLHttpRequest(); } catch (e) { return; }
    x.open('GET', url, true);
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      var obj = null;
      if (x.status === 200) { try { obj = JSON.parse(x.responseText); } catch (e) {} }
      cb(obj);
    };
    x.send(null);
  }
  get('account.php?action=me&_=' + new Date().getTime(), function (res) {
    if (!res || !res.maintenance) return;
    (function () {
      if (res.auth && res.account && res.account.is_admin) {
        var bar = document.createElement('div');
        bar.className = 'soap-maint-bar';
        bar.innerHTML = 'Включён тех. перерыв: посетители видят страницу «Опа!». <a href="admin.html#maintenance">Выключить</a>';
        document.body.insertBefore(bar, document.body.firstChild);
        return;
      }
      var back = p + (window.location.search || '') + (window.location.hash || '');
      window.location.replace('offline.html?back=' + encodeURIComponent(back));
    })();
  });
})();

(function () {
  if (window.SOAP_NO_TOPBAR) return;
  if (document.getElementById('soapTop')) return;

  var LINKS = [
    ['index.html', 'soap'],
    ['search.html', 'Поиск'],
    ['chat.html', 'Чат'],
    ['chat.html#dating', 'Знакомства'],
    ['soft.html', 'Софт'],
    ['https://habr.com/ru/news/', 'Новости'],
    ['https://openvk.org/', 'OpenVK'],
    ['https://mrim.su/', 'Renaissance'],
    ['help.html', 'Помощь'],
    ['index.html#projects', 'Все проекты']
  ];

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function curPage() {
    var p = String(window.location.pathname || '');
    p = p.substring(p.lastIndexOf('/') + 1);
    return p === '' ? 'index.html' : p;
  }
  function backParam() {
    var p = curPage();
    if (p === 'login.html') return 'index.html';
    return p + (window.location.search || '') + (window.location.hash || '');
  }

  var page = curPage();
  var hash = String(window.location.hash || '');
  var html = '<div class="st-left">';
  for (var i = 0; i < LINKS.length; i++) {
    var href = LINKS[i][0], cur = false;
    if (href.indexOf('://') === -1) {
      var base = href.split('#')[0], h = href.indexOf('#') !== -1 ? href.substring(href.indexOf('#')) : '';
      if (h === '#projects') cur = false;
      else if (h !== '') cur = (base === page && h === hash);
      else cur = (base === page && !(page === 'chat.html' && hash === '#dating'));
    }
    var ext = href.indexOf('://') !== -1;
    html += '<a href="' + esc(href) + '"' + (cur ? ' class="st-cur"' : '') + (ext ? ' target="_blank"' : '') + '>' + esc(LINKS[i][1]) + '</a>';
  }
  html += '</div><div class="st-right" id="soapTopRight">&nbsp;</div>';

  var bar = document.createElement('div');
  bar.id = 'soapTop';
  bar.innerHTML = html;
  var body = document.body || document.getElementsByTagName('body')[0];
  if (!body) return;
  body.insertBefore(bar, body.firstChild);

  function xhr(method, url, data, cb) {
    var x;
    try { x = new XMLHttpRequest(); } catch (e) { try { x = new ActiveXObject('Microsoft.XMLHTTP'); } catch (e2) { return; } }
    x.open(method, url, true);
    if (method === 'POST') x.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded; charset=UTF-8');
    x.onreadystatechange = function () {
      if (x.readyState !== 4) return;
      var obj = null;
      try { obj = window.JSON ? JSON.parse(x.responseText) : eval('(' + x.responseText + ')'); } catch (e) {}
      cb(obj);
    };
    x.send(data || null);
  }

  function renderGuest() {
    var b = encodeURIComponent(backParam());
    document.getElementById('soapTopRight').innerHTML =
      '<a href="login.html?back=' + b + '">Вход</a><span class="st-sep">&middot;</span>' +
      '<a href="login.html?tab=reg&amp;back=' + b + '">Регистрация</a>';
  }
  function renderUser(acc) {
    document.getElementById('soapTopRight').innerHTML =
      '<a class="st-user" href="profile.html" title="Мой профиль" style="color:#fff;text-decoration:underline;">' + esc(acc.email) + '</a><a href="#" id="soapTopLogout">выход</a>';
    document.getElementById('soapTopLogout').onclick = function () {
      xhr('POST', 'account.php', 'action=logout', function () {
        try {
          if (window.localStorage) {
            localStorage.removeItem('soap_chat_token');
            localStorage.removeItem('soap_chat_email');
            localStorage.removeItem('soap_chat_authnick');
          }
        } catch (e) {}
        window.location.reload();
      });
      return false;
    };
  }

  window.soapTopRefresh = function () {
    xhr('GET', 'account.php?action=me&_=' + new Date().getTime(), null, function (res) {
      if (res && res.ok && res.auth && res.account) renderUser(res.account);
      else renderGuest();
    });
  };
  window.soapTopRefresh();
})();

/* site notices + countdowns (admin-managed) */
(function () {
  function $(id){ return document.getElementById(id); }
  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function pad(n){ n=Math.floor(Math.abs(n)); return (n<10?'0':'')+n; }
  function fmtLeft(ms){
    if (ms <= 0) return 'уже наступило';
    var s=Math.floor(ms/1000), d=Math.floor(s/86400); s%=86400;
    var h=Math.floor(s/3600); s%=3600; var m=Math.floor(s/60); s%=60;
    var out=[]; if(d>0) out.push(d+' дн.'); out.push(pad(h)+':'+pad(m)+':'+pad(s));
    return out.join(' ');
  }
  function render(meta){
    var body = document.body || document.getElementsByTagName('body')[0];
    if (!body) return;
    if ($('soap-site-meta')) return;
    var notices = (meta && meta.notices) || [];
    var cds = (meta && meta.countdowns) || [];
    if (!notices.length && !cds.length) return;
    var wrap = document.createElement('div');
    wrap.id = 'soap-site-meta';
    wrap.style.cssText = 'font:12px/1.4 Arial,Tahoma,sans-serif;position:relative;z-index:9998;';
    var html = '';
    for (var i=0;i<notices.length;i++){
      var n=notices[i]||{}; var type=String(n.type||'info');
      var bg='#fff8d8', bd='#e6d27a', col='#6a5600';
      if(type==='warn'){ bg='#fff3cd'; bd='#e6c86a'; col='#7a5200'; }
      if(type==='danger'){ bg='#ffe3e3'; bd='#f0b5b5'; col='#8a1f1f'; }
      if(type==='ok'){ bg='#e8f7ea'; bd='#b9ddbF'; col='#1f6b2a'; bg='#e8f7ea'; bd='#b9ddbf'; }
      html += '<div style="padding:7px 12px;border-bottom:1px solid '+bd+';background:'+bg+';color:'+col+';">'+
        '<b style="margin-right:6px;">Внимание:</b><span>'+esc(n.text||'')+'</span></div>';
    }
    if (cds.length){
      html += '<div style="padding:6px 12px;border-bottom:1px solid #c9d8e8;background:#eef5fb;color:#234;">';
      for (var j=0;j<cds.length;j++){
        var c=cds[j]||{};
        html += '<span style="display:inline-block;margin:2px 14px 2px 0;white-space:nowrap;">' +
          '<b>'+esc(c.title||'Отсчёт')+':</b> <span class="soap-cd" data-ts="'+esc(c.ts||0)+'" data-date="'+esc(c.date||'')+'"></span></span>';
      }
      html += '</div>';
    }
    wrap.innerHTML = html;
    body.insertBefore(wrap, body.firstChild);
    function tick(){
      var els = wrap.getElementsByTagName('span');
      for (var k=0;k<els.length;k++){
        var e=els[k]; if (!e.className || e.className.indexOf('soap-cd')===-1) continue;
        var ts = parseInt(e.getAttribute('data-ts')||'0',10);
        if (!ts) {
          var d = String(e.getAttribute('data-date')||'');
          var m = d.match(/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}))?$/);
          if (m) ts = new Date(+m[1], +m[2]-1, +m[3], +(m[4]||0), +(m[5]||0), 0).getTime()/1000;
        }
        if (!ts) { e.innerHTML = ''; continue; }
        var left = (ts*1000) - (new Date().getTime());
        e.innerHTML = esc(fmtLeft(left));
        e.style.color = left <= 0 ? '#888' : '#c00';
        e.style.fontWeight = 'bold';
      }
    }
    tick();
    setInterval(tick, 1000);
  }
  function load(){
    try {
      var x = new XMLHttpRequest();
      x.open('GET', 'site_meta.php?action=get&_=' + (new Date().getTime()), true);
      x.onreadystatechange = function(){
        if (x.readyState !== 4 || x.status !== 200) return;
        var d=null; try { d = JSON.parse(x.responseText); } catch(e){}
        if (d && d.ok) render(d);
      };
      x.send(null);
    } catch(e){}
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', load);
  else load();
})();
