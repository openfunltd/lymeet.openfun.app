/* 立法院會議逐字稿：手機版開關、名詞小視窗、篩選列、逐字稿字級、影片播放與播放列、引用與分享面板。純前端，無框架。 */
(function () {
  'use strict';
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var fmt = function (sec) { sec = Math.max(0, Math.floor(Number(sec) || 0)); var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60; return String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0'); };
  var todayStr = function () { var d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };
  var addDays = function (d, n) { var t = new Date(d + 'T00:00:00'); t.setDate(t.getDate() + n); return t.getFullYear() + '-' + String(t.getMonth() + 1).padStart(2, '0') + '-' + String(t.getDate()).padStart(2, '0'); };
  var GL = window.LYMEET_GLOSS || { terms: {}, more: {} };
  var MEET = window.LYMEET_MEET || null;
  var layer = $('#layer'), barhost = $('#barhost');

  function toast(t) { var el = document.createElement('div'); el.className = 'toast'; el.setAttribute('role', 'status'); el.textContent = t; document.body.appendChild(el); setTimeout(function () { el.remove(); }, 1800); }
  function copy(t) {
    if (navigator.clipboard) { navigator.clipboard.writeText(t).then(function () { toast('已複製'); }, function () { toast('無法自動複製，請手動選取文字複製'); }); }
    else { window.prompt('複製下面的文字', t); }
  }

  /* ---------- 逐字稿字級：小 15／中 16／大 20，記在瀏覽器 ---------- */
  function getTx() { try { return localStorage.getItem('ivod-tx') || 'm'; } catch (e) { return 'm'; } }
  function setTx(v) { document.body.dataset.tx = v; try { localStorage.setItem('ivod-tx', v); } catch (e) {} $$('[data-txs]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.txs === v)); }); }
  setTx(getTx());

  /* ---------- 頁尾：全站日期顯示民國或西元（預設民國） ---------- */
  function setEra(v) { document.body.dataset.era = v; try { localStorage.setItem('lymeet-era', v); } catch (e) {} $$('[data-era-set]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.eraSet === v)); }); }
  setEra(document.body.dataset.era === 'ad' ? 'ad' : 'roc');
  $$('[data-era-set]').forEach(function (b) { b.addEventListener('click', function () { setEra(b.dataset.eraSet); }); });

  /* ---------- 名詞小視窗：點名詞打開，不用滑過 ---------- */
  function closePop() { var p = $('#pop'); if (p) p.remove(); }
  function showTerm(btn) {
    closePop();
    var t = btn.dataset.term, g = GL.terms[t]; if (!g) return;
    var r = btn.getBoundingClientRect();
    var mo = GL.more[t];
    var src = g.s && !(g.s.indexOf('本站說明') === 0 && mo) ? '<span class="src">出處：' + esc(g.s) + '</span>' : '';
    var more = mo ? '<a class="linkish more" href="' + (mo.indexOf('learn') === 0 ? '/learn' : '/about') + '#' + mo + '">' + (mo.indexOf('learn') === 0 ? '看更多：立法院怎麼運作' : '看更多：關於資料') + ' →</a>' : '';
    var p = document.createElement('div'); p.className = 'pop'; p.id = 'pop'; p.setAttribute('role', 'tooltip');
    p.innerHTML = '<b>' + esc(t) + '</b>' + esc(g.d) + src + more;
    document.body.appendChild(p);
    var left = Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - p.offsetWidth - 16);
    p.style.left = Math.max(16, left) + 'px'; p.style.top = (window.scrollY + r.bottom + 6) + 'px';
  }

  /* ---------- 篩選列：會議種類 → 在做什麼 → 院會三讀表決＋時間（前端篩已載入的列表） ---------- */
  function markDates(list) {
    var prev = null;
    $$('.item', list).forEach(function (el) { if (el.hidden) return; var d = el.dataset.d; el.classList.toggle('same', !!d && d === prev); prev = d; });
  }
  function kindsOfType(bar, t) {
    var out = [];
    $$('[data-fk][data-kt]', bar).forEach(function (b) { if (b.dataset.kt === t && out.indexOf(b.dataset.fk) < 0) out.push(b.dataset.fk); });
    return out;
  }
  function applyFilter(id) {
    var bar = $('[data-filter="' + id + '"]'); if (!bar) return;
    var lists = $$('[data-list="' + id + '"],[data-group="' + id + '"]'); if (!lists.length) return;
    var ft = $('[data-ft][aria-pressed="true"]', bar), t = ft ? ft.dataset.ft : '';
    var fd = $('[data-fd]', bar), days = fd ? +fd.value || 0 : 0;
    var kb = $('[data-fk][aria-pressed="true"]', bar), fk = kb ? kb.dataset.fk : '';
    var fms = $$('[data-fm][aria-pressed="true"]', bar).map(function (b) { return b.dataset.fm; });
    $$('[data-fk][data-kt]', bar).forEach(function (b) { b.hidden = !!t && b.dataset.kt !== t; });
    var kr = $('.kindrow', bar);
    if (kr) { kr.hidden = !t || kindsOfType(bar, t).length < 2; var kl = $('.kl', kr); if (kl) kl.textContent = t === '黨團協商' ? '誰主持' : '在做什麼'; }
    var mr = $('.mrow', bar);
    if (mr) { mr.hidden = !!t && t !== '院會'; if (mr.hidden) { $$('[data-fm]', mr).forEach(function (b) { b.setAttribute('aria-pressed', 'false'); }); fms = []; } }
    var today = todayStr(), cut = days ? addDays(today, -days) : '';
    lists.forEach(function (list) {
      var lim = +list.dataset.limit || 9999, all = list.dataset.all === '1' || !!(t || fk || fms.length || cut), shown = 0;
      $$('.item', list).forEach(function (el) {
        var ok = (!t || el.dataset.t === t) && (!fk || (el.dataset.k || '').indexOf('|' + fk + '|') >= 0) &&
          fms.every(function (x) { return (el.dataset.m || '').indexOf('|' + x + '|') >= 0; }) &&
          (!cut || el.dataset.d > today || (el.dataset.d >= cut && el.dataset.d <= today));
        el.hidden = !ok || (!all && shown >= lim); if (ok) shown++;
      });
      var em = list.nextElementSibling && list.nextElementSibling.classList.contains('fempty') ? list.nextElementSibling : null;
      markDates(list);
      var more = list.parentElement && $('[data-more="' + list.dataset.list + '"]', list.parentElement); if (more) more.hidden = !!(t || fk || fms.length || cut);
      if (!shown && list.children.length) { if (!em) { em = document.createElement('p'); em.className = 'muted fempty'; em.textContent = list.dataset.group ? '這一區沒有符合條件的會議。' : '沒有符合條件的會議。請放寬篩選條件。'; list.after(em); } }
      else if (em) em.remove();
    });
    if (bar.dataset.urlsync) syncFilterUrl(t, fk, fms);
  }
  // 篩選條件寫進網址（重新整理、分享、翻到更早的會議都保留）
  function syncFilterUrl(t, fk, fms) {
    var setp = function (u) { [['ft', t], ['fk', t ? fk : ''], ['fm', fms.join(',')]].forEach(function (kv) { if (kv[1]) u.searchParams.set(kv[0], kv[1]); else u.searchParams.delete(kv[0]); }); return u; };
    var cur = setp(new URL(location.href));
    if (cur.href !== location.href) history.replaceState(history.state, '', cur.pathname + cur.search + cur.hash);
    $$('a[data-keepfilter]').forEach(function (a) { var u = setp(new URL(a.getAttribute('href'), location.href)); a.setAttribute('href', u.pathname + u.search); });
  }
  $$('[data-filter][data-urlsync]').forEach(function (bar) { if ($('[data-ft][aria-pressed="true"]:not([data-ft=""]),[data-fm][aria-pressed="true"]', bar)) applyFilter(bar.dataset.filter); });
  $$('.list').forEach(markDates);

  /* ---------- 列表頁（立委、法律、部會）的輸入篩選與黨籍分組 ---------- */
  (function () {
    var pg = $('.idxpage'); if (!pg) return;
    var q = $('.idxq', pg); var g = '';
    var run = function () {
      var t = q ? q.value.trim() : ''; var shown = 0;
      $$('.idxlist li, .sorttbl tbody tr', pg).forEach(function (li) { var ok = (!t || (li.dataset.tx || '').indexOf(t) >= 0) && (!g || li.dataset.g === g); li.hidden = !ok; if (ok) shown++; });
      $$('.idxgrp', pg).forEach(function (sec) { sec.hidden = !$$('li', sec).some(function (li) { return !li.hidden; }); });
      var em = $('.idxempty', pg); if (em) em.hidden = shown > 0;
    };
    if (q) q.addEventListener('input', run);
    $$('[data-ig]', pg).forEach(function (b) { b.addEventListener('click', function () { g = b.dataset.ig; $$('[data-ig]', pg).forEach(function (x) { x.setAttribute('aria-pressed', String(x === b)); }); run(); }); });
    // 表格排序（法律列表）：點表頭排序，再點一次反過來；日期第一次點是新到舊、名稱依筆畫；沒有日期的永遠排最後
    var col = window.Intl && Intl.Collator ? new Intl.Collator('zh-Hant-TW-u-co-stroke') : null;
    $$('.sorttbl [data-sort]', pg).forEach(function (b) { b.addEventListener('click', function () {
      var k = b.dataset.sort, th = b.closest('th'), tb = $('.sorttbl tbody', pg); if (!tb) return;
      var desc = th.getAttribute('aria-sort') === 'none' ? k !== 'name' : th.getAttribute('aria-sort') === 'ascending';
      $$('.sorttbl thead th', pg).forEach(function (x) { x.setAttribute('aria-sort', x === th ? (desc ? 'descending' : 'ascending') : 'none'); });
      $$('tr', tb).sort(function (x, y) {
        var p = x.dataset[k] || '', q = y.dataset[k] || '';
        if (p === '' || q === '') return p === q ? 0 : (p === '' ? 1 : -1);
        var c = k === 'name' && col ? col.compare(p, q) : (p === q ? 0 : (p < q ? -1 : 1));
        return desc ? -c : c;
      }).forEach(function (tr) { tb.appendChild(tr); });
    }); });
    // 表頭固定在網站頁首下面：頁首高度會隨寬度換行改變
    var hdr = $('header.site'), setH = function () { if (hdr) document.documentElement.style.setProperty('--hdr-h', hdr.offsetHeight + 'px'); };
    setH(); window.addEventListener('resize', setH);
  })();

  /* ---------- 載入中：換頁時先畫灰色版面輪廓 ---------- */
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href]'); if (!a || e.defaultPrevented || e.metaKey || e.ctrlKey || e.shiftKey || a.target === '_blank') return;
    var href = a.getAttribute('href'); if (!href || href[0] === '#' || /^(https?:|mailto:|javascript:)/.test(href)) return;
    if (a.closest('.toc') || a.dataset.jump) return;
    setTimeout(function () { document.body.classList.add('loading'); window.scrollTo(0, 0); }, 250);
  });
  window.addEventListener('pageshow', function () { document.body.classList.remove('loading'); });

  /* ---------- 影片播放：全部用 Full，Clip 只當時間軸標籤 ---------- */
  var player = $('#player'), hls = null, current = null, playing = null, barDay = null;
  var autoScroll = false; try { autoScroll = localStorage.getItem('lymeet-autoscroll') === '1'; } catch (e) {}
  var vshut = true, vmin = window.innerWidth <= 860;
  var videos = MEET ? MEET.videos : [];
  var clips = MEET ? MEET.clips : [];
  /* 影片秒數 → 真實時刻（影片開始時刻＋秒數，跟伺服器端 SiteHelper::clockAt 一樣）；沒有開始時刻才退回影片時間 */
  function startSec(v) { var m = v && /T(\d{2}):(\d{2}):(\d{2})/.exec(v.start || ''); return m ? (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]) : null; }
  function clk(sec, v) { var s0 = startSec(v); return s0 == null ? fmt(sec) : fmt((s0 + Math.max(0, Math.floor(Number(sec) || 0))) % 86400); }
  /* 真實時刻（hh:mm:ss）→ 影片秒數；跨午夜的影片加一天 */
  function clkToOffset(s, v) { var t = parseTc(s), s0 = startSec(v); if (isNaN(t) || s0 == null) return t; var o = t - s0; return o < 0 ? o + 86400 : o; }
  function videoById(id) { for (var i = 0; i < videos.length; i++) if (videos[i].id === Number(id)) return videos[i]; return null; }
  function loadHls(cb) { if (window.Hls) return cb(); var s = document.createElement('script'); s.src = 'https://cdnjs.cloudflare.com/ajax/libs/hls.js/1.5.15/hls.min.js'; s.onload = cb; s.onerror = cb; document.head.appendChild(s); }
  function attach(video, done) {
    if (!player || !video || !video.url) return;
    if (current && current.id === video.id) return done && done();
    current = video;
    if (hls) { hls.destroy(); hls = null; }
    if (player.canPlayType('application/vnd.apple.mpegurl')) { player.src = video.url; return done && done(); }
    loadHls(function () {
      if (window.Hls && window.Hls.isSupported()) { hls = new window.Hls(); hls.loadSource(video.url); hls.attachMedia(player); hls.on(window.Hls.Events.MANIFEST_PARSED, function () { done && done(); }); }
      else { player.src = video.url; done && done(); }
    });
  }
  function seek(ivodId, offset, autoplay) {
    var v = videoById(ivodId); if (!v || !player) return;
    var want = autoplay !== false;
    var go = function () {
      var doSeek = function () { player.currentTime = Math.max(0, Number(offset)); if (want && player.paused) player.play().catch(function () {}); };
      if (player.readyState >= 1) doSeek(); else player.addEventListener('loadedmetadata', doSeek, { once: true });
    };
    var same = current && current.id === v.id;
    attach(v, go);
    if (same) go();
    // 播放器是 preload="none"：原生 HLS（Safari、新版 Chrome）沒呼叫 play() 就不會載入，loadedmetadata 永遠等不到，
    // 要使用者再按一次影片的播放；Safari 也要在點擊當下呼叫 play() 才算使用者允許有聲播放。所以點擊當下先 play()，載入後 doSeek 再跳到那一秒
    if (want && player.src && player.paused) player.play().catch(function () {});
  }
  function play(offset, ivod, anchor, label) {
    vshut = false; document.body.classList.remove('vshut');
    var v = videoById(ivod) || videos[0]; if (!v) return;
    playing = { ivod: v.id, offset: Number(offset), anchor: anchor, label: label || '' };
    barDay = v.date;
    $$('.speech.playing,.secblock.playing,.snt.playing').forEach(function (e) { e.classList.remove('playing'); });
    var el = anchor && document.getElementById(anchor); if (el) el.classList.add('playing');
    seek(v.id, offset);
    renderBar();
    var vd = $('#vdock'); if (vd) vd.classList.remove('min');
  }
  function clipIn(v) { return clips.filter(function (c) { return c.ivod === v.id && c.offset != null && c.offsetEnd != null; }).sort(function (a, b) { return a.offset - b.offset; }); }
  function renderBar() {
    if (!MEET || !videos.length || !player) return;
    var v = (playing && videoById(playing.ivod)) || videos[0];
    var segs = clipIn(v);
    var cur = playing;
    var inner = '<label class="small autoscroll"><input type="checkbox" data-autoscroll' + (autoScroll ? ' checked' : '') + '> 自動捲動逐字稿</label>' +
      '<div class="btns"><button type="button" class="act" data-act="tocur" ' + (cur ? '' : 'disabled') + '>回到正在播放的段落</button><button type="button" class="act" data-act="clip" ' + (cur ? '' : 'disabled') + ' title="' + (cur ? '' : '先播放一段，才能擷取') + '">分享或下載這段影片</button>' + (v.ivod_url ? '<a class="act" href="' + esc(v.ivod_url) + '" target="_blank" rel="noopener">在 IVOD 開啟 ↗</a>' : '') + '</div>';
    var vc = $('#vctl'), wide = window.matchMedia('(min-width:1200px)').matches;
    // 「收起影片、讓逐字稿變寬」只有寬螢幕有；窄螢幕用「顯示影片／收起影片」（vmin），vshut 留著會把影片藏起來、按顯示也打不開
    if (!wide) vshut = false;
    document.body.classList.toggle('vshut', vshut);
    if (vc && wide) { barhost.innerHTML = ''; document.body.classList.remove('has-bar'); vc.innerHTML = vshut ? '' : '<div class="vbar" role="region" aria-label="影片播放控制">' + inner + '</div>'; }
    else { if (vc) vc.innerHTML = ''; document.body.classList.add('has-bar'); barhost.innerHTML = '<div class="bar gutter" role="region" aria-label="影片播放列"><div class="wrap">' + inner + '</div></div>'; }
    barhost._segs = segs; barhost._video = v;
    // 播放列的實際高度（手機上會折成兩行）：浮動影片框要疊在它上面
    var barEl = $('.bar', barhost); document.documentElement.style.setProperty('--barh', (barEl ? barEl.offsetHeight : 0) + 'px');
    var vd = $('#vdock');
    if (vd) {
      var old = $('.vpill,.vclose,.vtoggle', vd); $$('.vpill,.vclose,.vtoggle', vd).forEach(function (x) { x.remove(); });
      if (wide) {
        if (vshut) { var b = document.createElement('button'); b.type = 'button'; b.className = 'vpill'; if (cur) { b.dataset.act = 'vopen'; } else if (segs.length) { b.dataset.play = segs[0].offset; b.dataset.ivod = v.id; b.dataset.label = segs[0].name + ' 委員'; } else { b.dataset.play = 0; b.dataset.ivod = v.id; b.dataset.label = ''; } b.innerHTML = '<span class="vplay">▶</span>' + (cur ? '展開影片 <span class="mono small">' + clk(cur.offset, v) + '</span>' : '看影片'); vd.appendChild(b); }
        else { var c = document.createElement('button'); c.type = 'button'; c.className = 'linkish small vclose'; c.dataset.act = 'vshut'; c.textContent = '收起影片，讓逐字稿變寬 ✕'; vd.insertBefore(c, vd.firstChild); }
      } else {
        vd.classList.toggle('min', vmin);
        var tg = document.createElement('button'); tg.type = 'button'; tg.className = 'linkish small vtoggle'; tg.dataset.act = 'vmin'; tg.textContent = vmin ? '顯示影片 ▾' : '收起影片 ▴'; vd.insertBefore(tg, vd.firstChild);
      }
    }
  }
  if (player && MEET) {
    attach(videos[0]);
    document.body.classList.add('vshut');
    renderBar();
    // 正在播放的位置：AI 轉錄稿逐句（.snt），公報版逐則（.speech 的 data-t）；勾了「自動捲動逐字稿」就把它捲到畫面中間
    var sentences = $$('.snt[data-play]'), stamp = 'play';
    if (!sentences.length) { sentences = $$('.speech[data-t][data-ivod]'); stamp = 't'; }
    var lastHl = null;
    player.addEventListener('timeupdate', function () {
      var t = player.currentTime;
      if (sentences.length && current && playing) {
        var best = null, bt = -1;
        for (var i = 0; i < sentences.length; i++) { var s = sentences[i]; if (Number(s.dataset.ivod) !== current.id) continue; var st = Number(s.dataset[stamp]); if (st <= t && st >= bt) { best = s; bt = st; } }
        if (best !== lastHl) {
          if (lastHl) lastHl.classList.remove('playing'); if (best) best.classList.add('playing'); lastHl = best;
          if (best && autoScroll) best.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
      }
    });
    var params = new URLSearchParams(location.search);
    if (params.get('t')) { vshut = false; document.body.classList.remove('vshut'); seek(params.get('ivod') || (videos[0] && videos[0].id), params.get('t'), false); playing = { ivod: Number(params.get('ivod') || videos[0].id), offset: Number(params.get('t')), anchor: '', label: '' }; renderBar(); }
    window.addEventListener('resize', renderBar);
  }

  /* ---------- 引用與分享面板 ---------- */
  function speechInfo(key) {
    var el = document.getElementById(key); if (!el) return null;
    var txEl = $('.tx', el); var text = txEl ? txEl.textContent.trim() : '';
    return { el: el, key: key, who: el.dataset.who || '', text: text, t: el.dataset.t != null ? Number(el.dataset.t) : null, tend: el.dataset.tend != null ? Number(el.dataset.tend) : null, ivod: el.dataset.ivod ? Number(el.dataset.ivod) : null, est: el.dataset.est === '1' };
  }
  function openQuote(key, from) {
    if (!MEET) return;
    var b = speechInfo(key); if (!b) return;
    var selObj = window.getSelection && window.getSelection(); var sel = selObj ? String(selObj).trim() : '';
    var useSel = sel && selObj.anchorNode && b.el.contains(selObj.anchorNode);
    var text = useSel ? sel : b.text;
    if (text.length > 220) text = text.slice(0, 220) + '……';
    var isAI = MEET.version === 'ai';
    var gz = MEET.gazette;
    var ver = isAI ? 'AI 轉錄稿（電腦自動產生，可能有誤，請以原音核對）' : '公報定稿' + (gz && gz.vol ? '（' + gz.vol + (gz.pages ? '，這段所在文件的第 ' + gz.pages + ' 頁' : '') + '）' : '');
    /* AI 轉錄稿的段落（#ai-{影片}-{秒數}）用短網址 /s/{影片}/{秒數}：網址短、沒有中文編碼，伺服器也看得到是哪一段（預覽卡片用） */
    var am = isAI && /^ai-(\d+)-(\d+(?:-\d+)?)$/.exec(key);
    var url = am ? location.origin + '/s/' + am[1] + '/' + am[2] : location.origin + '/meet/' + encodeURIComponent(MEET.id) + (isAI ? '?from=ai' + (MEET.day ? '&date=' + MEET.day : '') : (gz && gz.doc ? '?doc=' + encodeURIComponent(gz.doc) : '')) + '#' + key;
    var vt = b.t; var qs = from != null ? from : vt; var bv = videoById(b.ivod);
    var vday = MEET.day || (MEET.dates && MEET.dates[0]) || MEET.date;
    var cite = '「' + text + '」\n—— ' + b.who + '，' + MEET.title + '，' + String(vday).replace(/-/g, '/') + '\n版本：' + ver + '\n' + (vt != null ? '時間：' + (isAI ? '' : '約 ') + '這段發言從 ' + clk(vt, bv) + ' 開始' + (isAI ? '' : '（公報版的時間是估計值）') + '\n' : '') + '連結：' + url;
    var cut = text.slice(-2) === '……' && !useSel;
    var end = b.tend != null ? b.tend : (vt != null ? vt + 180 : null);
    var dl = (vt != null && end != null && b.ivod) ? '<div class="grp"><h3>下載這段影片</h3><div class="row small"><label>開始 <input type="text" id="qs" value="' + clk(qs, bv) + '" placeholder="hh:mm:ss"></label><label>結束 <input type="text" id="qe" value="' + clk(end, bv) + '" placeholder="hh:mm:ss"></label><button type="button" class="act" data-act="dl" data-ivod="' + b.ivod + '">擷取並下載</button></div><p class="muted small" id="dlstatus">' + (from != null ? '已帶入正在播放的時間，到這段發言結束' : '已帶入這段發言的開始與結束時間') + '，可以再調整。</p></div>' : '';
    layer.innerHTML = isAI ?
      '<div class="sheet-bg" data-close><div class="sheet" role="dialog" aria-modal="true" aria-label="分享這段"><div class="sechead"><h2>分享這段</h2><button type="button" class="linkish" data-close>關閉</button></div><div class="banner ai small"><span>AI 轉錄稿可能有錯字或認錯人，所以不提供引文。公報出版後，這段才能引用。</span></div><div class="row"><button type="button" class="act primary" data-copytext="' + esc(url) + '">複製這段的連結</button></div><p class="muted small">對方打開連結，影片會停在這段' + (vt != null ? '（' + clk(vt, bv) + '）' : '') + '，可以自己聽原音。</p>' + dl + '</div></div>' :
      '<div class="sheet-bg" data-close><div class="sheet" role="dialog" aria-modal="true" aria-label="引用這段話"><div class="sechead"><h2>引用這段話</h2><button type="button" class="linkish" data-close>關閉</button></div><p class="muted small">' + (useSel ? '已帶入選取的句子。' : cut ? '這段超過 220 字，引文只帶入開頭。想引用特定幾句，請先選取句子再按「引用這段」。' : '帶入了整段。想只引用其中幾句，請先選取句子再按「引用這段」。') + '</p><pre id="cite">' + esc(cite) + '</pre><div class="row"><button type="button" class="act primary" data-copy="cite">複製引文</button><button type="button" class="act" data-copytext="' + esc(url) + '">複製這段的連結</button></div>' + (b.who === '發言者待確認' ? '<div class="banner ai small"><span>這段的發言者待確認。引用前，請按 ▶ 播放，確認是誰說的。</span></div>' : '') + dl + '</div></div>';
  }
  function parseTc(s) { var p = String(s || '').trim().split(':').map(Number); if (p.some(isNaN) || !p.length) return NaN; if (p.length === 3) return p[0] * 3600 + p[1] * 60 + p[2]; if (p.length === 2) return p[0] * 60 + p[1]; return p[0]; }
  function curKey() {
    if (!playing || !playing.anchor) return null;
    var m = playing.anchor.match(/^s-(.+)-\d+$/); if (m) return m[1];
    var el = document.getElementById(playing.anchor); if (!el) return null;
    if (el.classList.contains('speech')) return el.dataset.key;
    var sp = $('.speech:not(.rec):not(.chair)', el) || $('.speech', el); return sp ? sp.dataset.key : null;
  }

  /* ---------- 段落目錄：正在讀的那一項標亮 ---------- */
  if (MEET && 'IntersectionObserver' in window) {
    /* 同時有好幾段在標亮帶裡（短段落後面接著別段）時，以最上面那段為準；
       不在目錄裡的段落（例如報告事項）不標任何一項。標亮的項目捲進目錄可見範圍 */
    var secs = $$('.secblock[data-anchor]'), inBand = new Set(), tocBox = $('.toc');
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) { if (en.isIntersecting) inBand.add(en.target); else inBand.delete(en.target); });
      var top = null; for (var i = 0; i < secs.length; i++) { if (inBand.has(secs[i])) { top = secs[i]; break; } }
      if (!top) return;
      var a = top.dataset.anchor, onLi = null;
      $$('.toc li').forEach(function (li) { var on = li.dataset.anchor === a; li.classList.toggle('on', on); if (on) onLi = li; });
      if (onLi && tocBox && tocBox.scrollHeight > tocBox.clientHeight) {
        var lr = onLi.getBoundingClientRect(), br = tocBox.getBoundingClientRect();
        if (lr.top < br.top || lr.bottom > br.bottom) tocBox.scrollTop += lr.top - br.top - br.height / 3;
      }
    }, { rootMargin: '-80px 0px -70% 0px' });
    secs.forEach(function (s) { io.observe(s); });
  }

  /* ---------- 底部議程時間軸：疊在影片播放列上面，捲動時標出目前讀到的單元 ---------- */
  var atl = $('[data-atl]');
  if (MEET && atl) {
    var asegs = $$('.aseg', atl), acur = $('.acur', atl), amarks = [], lastA = -2;
    asegs.forEach(function (a, i) {
      (a.dataset.anchors || '').split(' ').forEach(function (k) {
        var el = k && (document.getElementById('sec-' + k) || document.getElementById(k));
        if (el) amarks.push({ el: el, i: i });
      });
    });
    amarks.sort(function (a, b) { return a.el.compareDocumentPosition(b.el) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1; });
    var atlSize = function () {
      var vis = getComputedStyle(atl).display !== 'none', bar = $('.bar', barhost);
      document.body.classList.toggle('has-atl', vis);
      document.documentElement.style.setProperty('--barh', (bar ? bar.offsetHeight : 0) + 'px');
      document.documentElement.style.setProperty('--atlh', (vis ? atl.offsetHeight : 0) + 'px');
    };
    // 目前單元＝標題已經捲到畫面上方的最後一個段落；單元內進度＝這個單元在頁面上的起點到下一個單元起點之間捲了多少
    var atlCol = $('.meetgrid > div'), lastP = -1, lastS = null;
    // 目前讀到的那則發言（標題列下方 LINE 的位置）：「單元 / 發言者 / 時:分:秒」
    var spks = $$('.speech[data-key]');
    var vstart = {};
    (MEET.videos || []).forEach(function (v) { var m = v.start && String(v.start).match(/T(\d\d):(\d\d):(\d\d)/); if (m) vstart[v.id] = (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]); });
    var hms = function (sec) { sec = ((sec % 86400) + 86400) % 86400; var p2 = function (n) { return (n < 10 ? '0' : '') + n; }; return p2(Math.floor(sec / 3600)) + ':' + p2(Math.floor(sec / 60) % 60) + ':' + p2(sec % 60); };
    var curSpeech = function (LINE) {
      // 二分搜尋最後一則頂端在 LINE 以上的發言；收合中（看不到）的往前找
      var lo = 0, hi = spks.length - 1, ans = -1;
      while (lo <= hi) {
        var mid = (lo + hi) >> 1, r = spks[mid].getBoundingClientRect();
        if (!r.height) { var j = mid - 1; while (j >= lo && !spks[j].getBoundingClientRect().height) j--; if (j < lo) { lo = mid + 1; continue; } mid = j; r = spks[mid].getBoundingClientRect(); }
        if (r.top <= LINE) { ans = mid; lo = mid + 1; } else hi = mid - 1;
      }
      return ans >= 0 ? spks[ans] : null;
    };
    var spkLabel = function (el) {
      if (!el) return '';
      var who = el.dataset.spk || el.dataset.who || '';
      var t = el.dataset.t, iv = el.dataset.ivod, clk = '';
      if (t != null && t !== '' && vstart[iv] != null) clk = (el.dataset.est === '1' ? '約 ' : '') + hms(vstart[iv] + parseInt(t, 10));
      return [who, clk].filter(Boolean).join(' / ');
    };
    var atlTick = function () {
      var LINE = 140, k = -1;
      for (var i = 0; i < amarks.length; i++) { if (amarks[i].el.getBoundingClientRect().top <= LINE) k = i; else break; }
      var idx = k >= 0 ? amarks[k].i : -1, p = 0;
      if (k >= 0) {
        var s0 = k; while (s0 > 0 && amarks[s0 - 1].i === idx) s0--;
        var e0 = k + 1; while (e0 < amarks.length && amarks[e0].i === idx) e0++;
        var top = amarks[s0].el.getBoundingClientRect().top;
        var end = e0 < amarks.length ? amarks[e0].el.getBoundingClientRect().top : (atlCol ? atlCol.getBoundingClientRect().bottom - window.innerHeight + LINE : top + 1);
        p = Math.max(0, Math.min(1, (LINE - top) / Math.max(1, end - top)));
      }
      p = Math.round(p * 100) / 100;
      var sp = curSpeech(LINE);
      if (idx === lastA && p === lastP && sp === lastS) return;
      lastP = p; lastS = sp;
      asegs.forEach(function (a, j) { a.style.setProperty('--p', j === idx ? p : (j < idx ? 1 : 0)); });
      var label = idx >= 0 ? [asegs[idx].dataset.label, spkLabel(sp)].filter(Boolean).join(' / ') : '';
      if (idx === lastA) { if (idx >= 0) acur.textContent = label; return; }
      lastA = idx;
      asegs.forEach(function (a, j) { a.classList.toggle('on', j === idx); if (j === idx) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
      acur.textContent = label;
    };
    var atlRaf = 0;
    window.addEventListener('scroll', function () { if (!atlRaf) atlRaf = requestAnimationFrame(function () { atlRaf = 0; atlTick(); }); }, { passive: true });
    window.addEventListener('resize', atlSize);
    // 播放列會整個重畫（innerHTML），也會展開收合：換了就重新觀察新的那條
    var atlRO = 'ResizeObserver' in window ? new ResizeObserver(atlSize) : null;
    var atlWatch = function () { atlSize(); if (atlRO) { atlRO.disconnect(); var b = $('.bar', barhost); if (b) atlRO.observe(b); } };
    new MutationObserver(atlWatch).observe(barhost, { childList: true });
    atlWatch();
    atlTick();
  }

  /* ---------- 事件 ---------- */
  document.addEventListener('click', function (e) {
    var t = e.target.closest('button,a,[data-close],.snt'); if (!t) { closePop(); return; }
    var ds = t.dataset;
    if (t.classList.contains('term')) { e.preventDefault(); showTerm(t); return; }
    closePop();
    if (ds.close !== undefined && (e.target === t || t.tagName === 'BUTTON')) { layer.innerHTML = ''; return; }
    if (ds.act === 'minfo') { var on = document.body.classList.toggle('minfo'); $$('.minfobtn').forEach(function (b) { b.setAttribute('aria-expanded', String(on)); }); return; }
    if (['msearch', 'mnav', 'mticker', 'mtoc'].indexOf(ds.act) >= 0) { var c = ds.act, on2 = !document.body.classList.contains(c); if (c === 'msearch' || c === 'mnav') document.body.classList.remove('msearch', 'mnav'); document.body.classList.toggle(c, on2); if (c === 'msearch' && on2) { var q = $('#hq'); if (q) q.focus(); } return; }
    if (ds.act === 'retry') { location.reload(); return; }
    if (ds.act === 'vmin') { vmin = !vmin; renderBar(); return; }
    if (ds.act === 'vshut') { vshut = true; renderBar(); return; }
    if (ds.act === 'vopen') { vshut = false; renderBar(); return; }
    if (ds.act === 'tocur') { if (playing) { var el = document.getElementById(playing.anchor); if (el) el.scrollIntoView({ block: 'center' }); } return; }
    if (ds.act === 'clip') { var k = curKey(); if (k) openQuote(k, player ? player.currentTime : null); return; }
    if (ds.act === 'dl') {
      var v = videoById(ds.ivod), st = clkToOffset($('#qs').value, v), en = clkToOffset($('#qe').value, v), stat = $('#dlstatus');
      if (isNaN(st) || isNaN(en) || !v) { stat.textContent = '請輸入正確的時間格式，例如 00:01:23'; return; }
      t.disabled = true;
      import('/static/js/clip.js').then(function (mod) {
        return mod.clipAndDownload({ masterUrl: v.url, start: st, end: en, filename: 'ivod_' + v.id + '_' + Math.floor(st) + '-' + Math.floor(en) + '.mp4', onStatus: function (m) { stat.textContent = m; } });
      }).catch(function (err) { stat.textContent = '失敗：' + err.message; }).then(function () { t.disabled = false; });
      return;
    }
    if (ds.txs) { setTx(ds.txs); return; }
    if (ds.gl) { var g = ds.glg; $$('.glchip[data-glg="' + g + '"]').forEach(function (b) { b.setAttribute('aria-expanded', String(b === t)); }); var d = document.getElementById('gldef-' + g), gg = GL.terms[ds.gl]; if (d && gg) d.innerHTML = '<b>' + esc(ds.gl) + '</b><p>' + esc(gg.d) + '</p><span class="src">出處：' + esc(gg.s) + '</span>'; return; }
    if (ds.jump !== undefined && ds.play === undefined) { document.body.classList.remove('mtoc'); var el2 = document.getElementById(ds.jump) || document.getElementById('sec-' + ds.jump); if (el2 && t.getAttribute('href').charAt(0) === '#') { e.preventDefault(); el2.scrollIntoView({ block: 'start' }); history.replaceState(null, '', '#' + ds.jump); } return; }
    if (ds.play !== undefined) {
      e.preventDefault(); document.body.classList.remove('mtoc');
      // 左側目錄的項目：影片跳過去，逐字稿也捲到那段
      var tocA = t.closest('.toc') && (t.getAttribute('href') || '').charAt(0) === '#' ? t.getAttribute('href').slice(1) : null;
      var tocEl = tocA && document.getElementById(tocA);
      play(ds.play, ds.ivod, ds.anchor || (tocEl ? tocA : (t.closest('.speech') || {}).id), ds.label);
      if (tocEl) { tocEl.scrollIntoView({ block: 'start' }); history.replaceState(null, '', '#' + tocA); return; } var sp = t.closest('.speech'); if (sp && sp.id) history.replaceState(null, '', '#' + sp.id); return; }
    if (ds.quote) { openQuote(ds.quote); return; }
    if (ds.copy) { copy($('#' + ds.copy).textContent); return; }
    if (ds.copytext) { copy(ds.copytext); return; }
    if (ds.more) { var l = $('[data-list="' + ds.more + '"]'); if (l) { l.dataset.all = '1'; $$('.item', l).forEach(function (x) { x.hidden = false; }); applyFilter(ds.more); markDates(l); } t.remove(); return; }
    if (ds.ft !== undefined) { var bar = t.closest('[data-filter]'); $$('[data-ft]', bar).forEach(function (b) { b.setAttribute('aria-pressed', String(b === t)); }); $$('[data-fk]', bar).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.fk === '')); }); applyFilter(bar.dataset.filter); return; }
    if (ds.fm !== undefined) { var bar2 = t.closest('[data-filter]'); t.setAttribute('aria-pressed', String(t.getAttribute('aria-pressed') !== 'true')); applyFilter(bar2.dataset.filter); return; }
    if (ds.fk !== undefined) { var bar3 = t.closest('[data-filter]'); $$('[data-fk]', bar3).forEach(function (b) { b.setAttribute('aria-pressed', String(b === t)); }); applyFilter(bar3.dataset.filter); return; }
  });
  document.addEventListener('change', function (e) {
    var bar = e.target.closest('[data-filter]'); if (bar) applyFilter(bar.dataset.filter);
    if (e.target.matches('[data-autoscroll]')) { autoScroll = e.target.checked; try { localStorage.setItem('lymeet-autoscroll', autoScroll ? '1' : '0'); } catch (e2) {} if (autoScroll && lastHl) lastHl.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
    if (e.target.matches('[data-tocorg]')) { var o = e.target.value; $$('.toc li[data-org]').forEach(function (li) { li.hidden = !!o && li.dataset.org !== o && !(li.dataset.org === '' && false); }); }
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') { layer.innerHTML = ''; closePop(); document.body.classList.remove('mtoc', 'mnav', 'msearch'); }
    if ((e.key === 'Enter' || e.key === ' ') && e.target.classList && e.target.classList.contains('snt')) { e.preventDefault(); e.target.click(); }
  });

  /* 很長的附件、宣讀內容：所在的 details 展開時才抓全文（toggle 不冒泡，用 capture） */
  document.addEventListener('toggle', function (e) {
    var d = e.target;
    if (!d.open || !d.querySelectorAll) return;
    $$('.lazybody[data-src]', d).forEach(function (body) {
      if (body.closest('details') !== d || body.dataset.loaded) return;
      body.dataset.loaded = '1';
      fetch(body.dataset.src).then(function (r) { if (!r.ok) throw r; return r.text(); })
        .then(function (h) { body.innerHTML = h; body.classList.remove('muted'); })
        .catch(function () { body.textContent = '載入失敗，請重新整理再試一次。'; delete body.dataset.loaded; });
    });
  }, true);

  /* 舊的 ?doc= 連結（整場一頁之後）：沒有指定段落就捲到那份文件 */
  var jumpDoc = $('.meetgrid[data-jump-doc]');
  if (jumpDoc && !location.hash) {
    var jd = document.getElementById(jumpDoc.dataset.jumpDoc);
    if (jd) setTimeout(function () { jd.scrollIntoView({ block: 'start' }); }, 50);
  }

  /* 從分享連結進來：把那一段捲到畫面上、標亮，影片停在那一段 */
  if (location.hash) {
    var hid = decodeURIComponent(location.hash.slice(1));
    var target = document.getElementById(hid);
    /* AI 版本的 #ai-{影片}-{秒數}：重新切分後那一秒可能不再是段首，改找同一支影片裡、不晚於那一秒的最後一段 */
    var am = !target && /^ai-(\d+)-(\d+)/.exec(hid);
    if (am) {
      Array.prototype.forEach.call(document.querySelectorAll('.speech[id^="ai-' + am[1] + '-"]'), function (el) {
        var sec = +((/^ai-\d+-(\d+)/.exec(el.id) || [])[1]);
        if (sec <= +am[2]) target = el;
      });
    }
    /* 多天會議一次只顯示一天：#發言編號 是別天的文件就換到那天 */
    var hday = (!target && MEET && MEET.docDay) ? MEET.docDay[hid.replace(/-\d{4}$/, '')] : null;
    if (hday && hday !== MEET.day) {
      location.replace('/meet/' + encodeURIComponent(MEET.id) + '?date=' + hday + location.hash);
    } else if (target) {
      var rd = target.closest('details.readout'); if (rd) { rd.open = true; }
      setTimeout(function () { target.scrollIntoView({ block: 'start' }); }, 50);
      if (target.classList.contains('speech')) {
        target.classList.add('focus');
        if (MEET && target.dataset.ivod && target.dataset.t != null) { seek(target.dataset.ivod, target.dataset.t, false); }
      }
    }
  }
})();

// 公報附圖：點縮圖在本頁放大看（←→ 切換同一則發言的其他圖、Esc 或點背景關閉）；Ctrl／⌘／中鍵照舊開新分頁
(function () {
  var box = null, list = [], idx = 0;
  function show() {
    var a = list[idx];
    box.querySelector('img').src = a.getAttribute('href');
    box.querySelector('.lbinfo').textContent = (idx + 1) + ' / ' + list.length + (a.dataset.cap ? '　' + a.dataset.cap : '');
    box.querySelector('.lbopen').setAttribute('href', a.getAttribute('href'));
    box.querySelector('.lbprev').disabled = idx === 0;
    box.querySelector('.lbnext').disabled = idx === list.length - 1;
  }
  function close() {
    if (!box) return;
    box.remove(); box = null;
    document.removeEventListener('keydown', onKey);
  }
  function onKey(ev) {
    if (ev.key === 'Escape') close();
    else if (ev.key === 'ArrowLeft' && idx > 0) { idx--; show(); }
    else if (ev.key === 'ArrowRight' && idx < list.length - 1) { idx++; show(); }
    else return;
    ev.preventDefault();
  }
  document.addEventListener('click', function (ev) {
    var a = ev.target.closest && ev.target.closest('a.gzimg');
    if (!a || ev.ctrlKey || ev.metaKey || ev.shiftKey || ev.button !== 0) return;
    ev.preventDefault();
    // 影片裡播過的投影片：←→ 切換這頁所有投影片；公報附圖：切換同一則發言的圖
    var row = a.classList.contains('vslideimg') ? document : a.closest('.gzimgrow');
    list = row ? Array.prototype.slice.call(row.querySelectorAll(a.classList.contains('vslideimg') ? 'a.vslideimg' : 'a.gzimg')) : [a];
    idx = Math.max(0, list.indexOf(a));
    close();
    box = document.createElement('div');
    box.className = 'lightbox';
    box.setAttribute('role', 'dialog');
    box.setAttribute('aria-modal', 'true');
    box.setAttribute('aria-label', a.classList.contains('vslideimg') ? '投影片' : '公報附圖');
    box.innerHTML = '<div class="lbbar"><span class="lbinfo"></span><a class="lbopen" target="_blank" rel="noopener">開新分頁看原圖</a><button type="button" class="lbclose" aria-label="關閉">×</button></div>' +
      '<button type="button" class="lbprev" aria-label="上一張">‹</button><img alt="公報附圖"><button type="button" class="lbnext" aria-label="下一張">›</button>';
    box.addEventListener('click', function (e) {
      if (e.target.closest('.lbprev')) { if (idx > 0) { idx--; show(); } }
      else if (e.target.closest('.lbnext')) { if (idx < list.length - 1) { idx++; show(); } }
      else if (e.target === box || e.target.closest('.lbclose')) close();
    });
    document.body.appendChild(box);
    document.addEventListener('keydown', onKey);
    show();
    box.querySelector('.lbclose').focus();
  });
})();
