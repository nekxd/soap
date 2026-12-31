(function(){
  var DEADLINE = 1798887360 * 1000; // 2027-01-02 13:56:00 MSK
  function now(){ return (new Date()).getTime(); }
  if (now() > DEADLINE) return;

  function esc(s){ return String(s==null?'':s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }
  function el(tag, css, html){ var e=document.createElement(tag); if(css) e.style.cssText=css; if(html!=null) e.innerHTML=html; return e; }

  var slides = [
    {
      bg:'#0b2f57',
      html:'<div style="font-size:42px;line-height:1.2;margin-bottom:18px;font-weight:bold;">Привет!</div>'
         + '<div style="font-size:28px;line-height:1.3;">Итоги 2026 с <span style="color:#ffd36a;">soap</span>!</div>'
         + '<div style="margin-top:28px;font-size:14px;color:#d7e8ff;">Небольшая история нашего года</div>'
    },
    {
      bg:'#123d67',
      render:function(box){
        box.innerHTML = ''
          + '<div style="font-size:30px;font-weight:bold;margin-bottom:18px;color:#ffd36a;">За весь 2026 год мы набрали</div>'
          + '<div style="display:flex;gap:24px;justify-content:center;flex-wrap:wrap;margin:10px 0 18px 0;">'
          +   '<div style="min-width:220px;background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.2);padding:18px 16px;border-radius:6px;">'
          +     '<div id="y26c1" style="font-size:56px;font-weight:bold;color:#fff;">0</div>'
          +     '<div style="font-size:16px;margin-top:6px;">подписчиков в OpenVK</div>'
          +   '</div>'
          +   '<div style="min-width:220px;background:rgba(255,255,255,0.08);border:1px solid rgba(255,255,255,0.2);padding:18px 16px;border-radius:6px;">'
          +     '<div id="y26c2" style="font-size:56px;font-weight:bold;color:#fff;">0</div>'
          +     '<div style="font-size:16px;margin-top:6px;">подписчиков в Telegram</div>'
          +   '</div>'
          + '</div>'
          + '<div style="font-size:18px;line-height:1.6;max-width:760px;margin:0 auto;">'
          + '<div style="margin-bottom:10px;">Офигеть! Нас почти 50 человек! Надеюсь, в 2027 мы наберём больше!</div>'
          + '<div>Блин, ну тут-то успехов поменьше. Но зато хоть что-то!</div>'
          + '<div style="margin-top:16px;font-size:22px;color:#ffd36a;font-weight:bold;">Спасибо вам огромное за такое!</div>'
          + '</div>';
        animateCount('y26c1', 49, 1400);
        animateCount('y26c2', 37, 1400);
      }
    },
    {
      bg:'#1a4f3a',
      html:'<div style="font-size:32px;font-weight:bold;margin-bottom:18px;color:#ffd36a;">Было много багов. И мы их исправили</div>'
         + '<div style="font-size:20px;line-height:1.8;max-width:760px;margin:0 auto;">'
         + 'Теперь сайт работает быстрее и лучше!<br/>'
         + 'И есть чат, и собственная соц. сеть!'
         + '</div>'
         + '<div style="margin-top:24px;font-size:13px;color:#d8efe5;">(да, мы реально это сделали)</div>'
    },
    {
      bg:'#4a2a12',
      html:'<div style="font-size:32px;font-weight:bold;margin-bottom:20px;color:#ffd36a;">Спасибо огромное за вклад, друзья!</div>'
         + '<div style="max-width:820px;margin:0 auto;text-align:left;font-size:18px;line-height:1.7;">'
         +   '<div style="padding:14px 16px;background:rgba(0,0,0,0.18);border:1px solid rgba(255,255,255,0.15);margin-bottom:14px;">'
         +     '<div style="font-size:14px;color:#ffd36a;margin-bottom:4px;">Первому, кому я хочу сказать спасибо...</div>'
         +     '<div style="font-size:24px;font-weight:bold;margin-bottom:8px;">Данил (yuno) Жужич!</div>'
         +     '<div>Друг, спасибо тебе огромное за хоть и мелкое, но значимое. А именно название сайта! Я тебе очень благодарен!</div>'
         +   '</div>'
         +   '<div style="padding:14px 16px;background:rgba(0,0,0,0.18);border:1px solid rgba(255,255,255,0.15);">'
         +     '<div style="font-size:14px;color:#ffd36a;margin-bottom:4px;">А второму хочу сказать...</div>'
         +     '<div style="font-size:24px;font-weight:bold;margin-bottom:8px;">Дмитрий (madebydimas) Стеклопакет!</div>'
         +     '<div>Спасибо огромное за идею сделать старый поиск. Если бы не ты — то проект был бы не реализован. '
         +     'И кстати, удачи с <a href="https://faero.top/" target="_blank" style="color:#9fd3ff;">Faero.Top</a> и с '
         +     '<a href="https://fm.faero.top/" target="_blank" style="color:#9fd3ff;">FaeroFM</a>! '
         +     'И ещё забыл: спасибо, что баннер мой вставил на Faero.Top!</div>'
         +   '</div>'
         + '</div>'
    },
    {
      bg:'#3b245f',
      html:'<div style="font-size:32px;font-weight:bold;margin-bottom:20px;color:#ffd36a;">Хочу выразить благодарение другим людям</div>'
         + '<div style="max-width:820px;margin:0 auto;text-align:left;font-size:17px;line-height:1.7;">'
         +   '<div style="margin-bottom:12px;"><b style="color:#ffd36a;">И первое место...</b><br/><span style="font-size:22px;font-weight:bold;">tixyq</span><br/>Спасибо тебе, что ты первым добавил баннер soap на OddMarket!</div>'
         +   '<div style="margin-bottom:12px;"><b style="color:#ffd36a;">Второе.</b><br/><span style="font-size:22px;font-weight:bold;">OldMarket</span><br/>Я был очень сильно рад видеть рекламу своего сайта на данном сайте! Спасибо вам огромное, что он есть на вашем сайте! &lt;3</div>'
         +   '<div style="margin-bottom:12px;"><b style="color:#ffd36a;">Третье место.</b><br/><span style="font-size:22px;font-weight:bold;">Моя Интернет Страна</span><br/>Форум для старых девайсов. Спасибо, что вставили мою кнопку на ваш сайт :)</div>'
         +   '<div style="margin-bottom:0;"><b style="color:#ffd36a;">И четвёртое.</b><br/><span style="font-size:22px;font-weight:bold;">LainLife</span><br/>Топ-3 инстанс OVK по юзерам. Спасибо за рекламу и галочку!</div>'
         + '</div>'
    },
    {
      bg:'#173a5c',
      html:'<div style="font-size:38px;font-weight:bold;margin-bottom:18px;color:#ffd36a;">Вот и всё.</div>'
         + '<div style="font-size:24px;line-height:1.7;max-width:760px;margin:0 auto;">Спасибо всем за 2026!<br/>До встречи в 2027!</div>'
         + '<div style="margin-top:26px;font-size:14px;color:#d7e8ff;">— Никита Яндиев</div>'
    }
  ];

  var overlay=null, content=null, audio=null, idx=0, timer1=null, timer2=null;

  function animateCount(id, to, ms){
    var node = document.getElementById(id);
    if (!node) return;
    var start = now();
    function step(){
      var t = now() - start;
      if (t < 0) t = 0;
      var p = t / ms; if (p > 1) p = 1;
      // ease out
      var e = 1 - Math.pow(1-p, 3);
      node.innerHTML = String(Math.floor(e * to));
      if (p < 1) setTimeout(step, 30);
      else node.innerHTML = String(to);
    }
    step();
  }

  function stopAudio(){
    try { if (audio) { audio.pause(); } } catch(e){}
  }
  function startAudio(){
    try {
      if (!audio) {
        audio = document.createElement('audio');
        audio.src = 'assets/media/dreamscape.mp3';
        audio.loop = true;
        audio.preload = 'auto';
        audio.volume = 0.6;
        document.body.appendChild(audio);
      }
      var p = audio.play();
      if (p && p.catch) p.catch(function(){});
    } catch(e){}
  }

  function renderSlide(){
    if (!content) return;
    var s = slides[idx];
    content.style.background = s.bg || '#123d67';
    var inner = document.getElementById('y26inner');
    if (!inner) return;
    inner.innerHTML = '';
    var h = el('div','max-width:980px;margin:0 auto;','');
    inner.appendChild(h);
    if (s.render) s.render(h); else h.innerHTML = s.html;
    var counter = document.getElementById('y26counter');
    if (counter) counter.innerHTML = (idx+1) + ' / ' + slides.length;
    var prev = document.getElementById('y26prev');
    var next = document.getElementById('y26next');
    if (prev) prev.style.visibility = (idx===0?'hidden':'visible');
    if (next) next.innerHTML = (idx===slides.length-1 ? 'Закрыть' : 'Дальше &rarr;');
  }

  function close(){
    if (overlay && overlay.parentNode) overlay.parentNode.removeChild(overlay);
    overlay = null; content = null;
    stopAudio();
  }

  function open(auto){
    if (now() > DEADLINE) return;
    if (overlay) return;
    overlay = el('div','position:fixed;left:0;top:0;right:0;bottom:0;background:rgba(0,0,0,0.78);z-index:10060;overflow:auto;padding:16px;','');
    content = el('div','max-width:1040px;margin:2% auto;border:1px solid #6f93b8;box-shadow:0 8px 30px rgba(0,0,0,0.45);font:16px Arial,Tahoma,sans-serif;color:#fff;position:relative;','');
    content.style.background = '#123d67';
    content.innerHTML = ''
      + '<div style="padding:10px 14px;background:linear-gradient(#2f79c6,#1a5ea8);border-bottom:1px solid #6f93b8;position:relative;">'
      +   '<b style="font-size:14px;">soap — итоги 2026</b>'
      +   '<a href="#" id="y26close" style="position:absolute;right:12px;top:7px;color:#fff;text-decoration:none;font-size:22px;line-height:1;">&times;</a>'
      + '</div>'
      + '<div id="y26inner" style="padding:34px 24px 24px 24px;text-align:center;min-height:320px;"></div>'
      + '<div style="padding:12px 16px;background:rgba(0,0,0,0.18);border-top:1px solid rgba(255,255,255,0.15);display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;">'
      +   '<a href="#" id="y26prev" style="color:#fff;text-decoration:none;padding:8px 14px;border:1px solid rgba(255,255,255,0.35);background:rgba(255,255,255,0.08);">&larr; Назад</a>'
      +   '<div style="color:#d7e8ff;font-size:13px;" id="y26counter"></div>'
      +   '<div style="display:flex;gap:10px;align-items:center;">'
      +     '<a href="#" id="y26music" style="color:#d7e8ff;font-size:12px;text-decoration:underline;">музыка вкл/выкл</a>'
      +     '<a href="#" id="y26next" style="color:#003d73;text-decoration:none;padding:8px 16px;border:1px solid #f0c35a;background:#ffd36a;font-weight:bold;">Дальше &rarr;</a>'
      +   '</div>'
      + '</div>';
    overlay.appendChild(content);
    overlay.onclick = function(ev){ ev = ev||window.event; var t=ev.target||ev.srcElement; if(t===overlay) close(); };
    (document.body||document.documentElement).appendChild(overlay);

    document.getElementById('y26close').onclick = function(){ close(); return false; };
    document.getElementById('y26prev').onclick = function(){ startAudio(); if(idx>0){ idx--; renderSlide(); } return false; };
    document.getElementById('y26next').onclick = function(){
      startAudio();
      if (idx < slides.length-1) { idx++; renderSlide(); }
      else { close(); }
      return false;
    };
    document.getElementById('y26music').onclick = function(){
      try {
        if (!audio) { startAudio(); return false; }
        if (audio.paused) audio.play(); else audio.pause();
      } catch(e){}
      return false;
    };

    idx = 0;
    renderSlide();
    startAudio(); // user click on open/banner makes this allowed; auto-open may be blocked but button still works
  }

  function addBanner(){
    if (now() > DEADLINE) return;
    var body = document.body || document.getElementsByTagName('body')[0];
    if (!body) return;
    if (document.getElementById('y26banner')) return;
    var bar = el('div', 'position:relative;z-index:9997;background:linear-gradient(90deg,#123d67,#2f79c6,#123d67);color:#fff;padding:8px 12px;font:13px Arial,Tahoma,sans-serif;border-bottom:1px solid #6f93b8;text-align:center;', '');
    bar.id = 'y26banner';
    bar.innerHTML = '<b style="color:#ffd36a;">Итоги 2026 с soap!</b> '
      + '<span style="margin-left:8px;color:#e6f2ff;">Спасибо, что были с нами в 2026 году.</span> '
      + '<a href="#" id="y26open" style="margin-left:10px;display:inline-block;padding:4px 10px;background:#ffd36a;color:#003d73;text-decoration:none;font-weight:bold;border:1px solid #e0b64a;">Открыть итоги</a>';
    // insert after soap-site-meta if present, else after topbar
    var meta = document.getElementById('soap-site-meta');
    var top = document.getElementById('soapTop');
    var anchor = meta ? meta.nextSibling : (top ? top.nextSibling : body.firstChild);
    body.insertBefore(bar, anchor);
    document.getElementById('y26open').onclick = function(){ open(false); return false; };
  }

  function init(){
    if (now() > DEADLINE) return;
    addBanner();
    var key = 'soap_y2026_seen';
    var seen = false;
    try { seen = !!localStorage.getItem(key); } catch(e){}
    if (!seen) {
      try { localStorage.setItem(key, '1'); } catch(e){}
      // auto-open slightly delayed so page renders
      setTimeout(function(){ open(true); }, 700);
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
})();
