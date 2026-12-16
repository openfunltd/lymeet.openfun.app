/* 發言提到的法條：把「第二百八十六條」「刑法第271條」標起來，滑過或點開顯示會議當天的現行條文，
 * 以及這場會議議案裡各提案怎麼改（跟現行條文比，新增的字標底色、刪掉的字劃線）。
 * 法律：條號前面寫了法律名稱就照寫的；沒寫的用同一段發言前面提過的法律、這場議案只涉及的那一部，
 *   或只有一部法律的議案改到（或只有一部法律有）這一條；都判斷不了就不標（避免標錯）。
 * 版本排序照 LawTrace：現行條文 → 這段發言者自己的提案 → 審查會 → 院版（行政院、司法院…）→ 提案日期。
 * 資料：/meet/{id}/articles（lymeet 後端整理 LYAPI 的法律版本、條文對照表並快取）。
 * 法律頁（window.LYMEET_LAW）：修法進度卡片上的條號已經是 .art，卡片（.art-src）帶提案議案編號和比對日期，
 *   顯示那天的條文和這張卡片上各提案的版本，資料 /law/{id}/articles。 */
(function () {
  'use strict';
  var MEET = window.LYMEET_MEET, LAW = window.LYMEET_LAW;
  var LAWPAGE = !(MEET && MEET.laws);
  if (LAWPAGE && !LAW) return;
  var lawIds = LAWPAGE ? [] : Object.keys(MEET.laws);
  var date = LAWPAGE ? null : (MEET.docDay || MEET.day || MEET.date);
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };

  /* ---------- 條號 → 數字鍵（第二百八十六條 → 286、第二百七十二條之一 → 272-1） ---------- */
  var DIG = { '零': 0, '〇': 0, '一': 1, '二': 2, '兩': 2, '三': 3, '四': 4, '五': 5, '六': 6, '七': 7, '八': 8, '九': 9 };
  var UNIT = { '十': 10, '百': 100, '千': 1000 };
  function num(s) {
    s = s.replace(/[０-９]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); }).replace(/\s/g, '');
    if (/^\d+$/.test(s)) return parseInt(s, 10);
    var total = 0, cur = 0;
    for (var i = 0; i < s.length; i++) {
      var c = s[i];
      if (c in DIG) cur = DIG[c];
      else if (c in UNIT) { total += (cur || 1) * UNIT[c]; cur = 0; }
      else return null;
    }
    return total + cur;
  }

  /* ---------- 找條號：前面可能接法律名稱（《刑法》、中華民國刑法、公務人員任用法） ---------- */
  var alias = [];   // [簡稱, 法律編號]，長的先比
  lawIds.forEach(function (id) { MEET.laws[id].forEach(function (a) { alias.push([a, id]); }); });
  alias.sort(function (a, b) { return b[0].length - a[0].length; });
  var N = '[零〇一二兩三四五六七八九十百千0-9０-９]+';
  var RE = new RegExp('(《?[\\u4e00-\\u9fff]{0,24}?(?:法|條例|通則|辦法|規則|細則|準則)》?\\s*)?第\\s*(' + N + ')\\s*條(?:\\s*之\\s*(' + N + '))?', 'g');
  // 好幾部法律時，沒寫名稱的條號：只有一部法律的議案改到這一條就算那部；都沒改到，只有一部法律有這一條也算
  var KEYS = null;
  function only(k, field) {
    if (!KEYS) return null;
    var hit = lawIds.filter(function (id) { return KEYS[id] && KEYS[id][field].indexOf(k) >= 0; });
    return hit.length === 1 ? hit[0] : null;
  }
  function lawOf(prefix, ctx, k) {
    var bare = lawIds.length === 1 ? lawIds[0] : (ctx || only(k, 'touched') || only(k, 'exists'));
    if (!prefix) return bare;
    var p = prefix.replace(/[《》\s]/g, '');
    for (var i = 0; i < alias.length; i++) if (p.slice(-alias[i][0].length) === alias[i][0]) return alias[i][1];
    // 「修法第…條」「依法第…條」的「法」不是法律名稱
    if (prefix.indexOf('《') < 0 && /(修|立|執|說|看|做|作|方|想|司|合|違|依|這個|新|舊)法$/.test(p)) return bare;
    return null;   // 寫了別的法律名稱：不是這場議案的法律，不標
  }

  var found = {};   // 法律編號:條號鍵 → true
  // ctx：同一段發言前面明寫過的法律（「修在刑法第二百八十六條，或者是第二百七十一條」的第二個也是刑法）
  function scan(root) {
    var ctx = null;
    var walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) { return n.parentElement.closest('a,button,.art') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT; }
    });
    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(function (node) {
      var t = node.nodeValue, m, last = 0, frag = null;
      RE.lastIndex = 0;
      while ((m = RE.exec(t))) {
        var a = num(m[2]), b = m[3] ? num(m[3]) : null;
        if (!a) continue;
        var k = a + (b ? '-' + b : '');
        var law = lawOf(m[1], ctx, k);
        if (!law) continue;
        ctx = law;
        // 法律名稱留在原文，只標「第…條」
        var start = m.index + (m[1] ? m[1].length : 0);
        frag = frag || document.createDocumentFragment();
        frag.appendChild(document.createTextNode(t.slice(last, start)));
        var el = document.createElement('button');
        el.type = 'button'; el.className = 'art'; el.dataset.law = law; el.dataset.k = k;
        el.textContent = t.slice(start, m.index + m[0].length);
        frag.appendChild(el);
        last = m.index + m[0].length;
        found[law + ':' + k] = true;
      }
      if (frag) { frag.appendChild(document.createTextNode(t.slice(last))); node.parentNode.replaceChild(frag, node); }
    });
  }

  /* ---------- 資料：一次抓頁面上所有條號；後來展開的發言再補抓 ---------- */
  var data = {}, asked = {}, pending = null;
  // 法律頁：一張卡片一份資料（提案和比對日期不同），卡片的條號一次抓
  var cards = [];
  function cardOf(btn) { return LAWPAGE ? btn.closest('.art-src') : null; }
  function dataOf(btn) {
    var c = cardOf(btn);
    return c ? (cards[c.dataset.i] || {}) : data;
  }
  function loadCard(c) {
    if (c.dataset.i != null) return cards[c.dataset.i].p;
    c.dataset.i = cards.length;
    var slot = { laws: {} };
    cards.push(slot);
    var ks = Array.prototype.map.call(c.querySelectorAll('.art'), function (b) { return b.dataset.k; });
    slot.p = fetch('/law/' + encodeURIComponent(LAW.id) + '/articles?b=' + encodeURIComponent(c.dataset.bills) + '&date=' + encodeURIComponent(c.dataset.date) + (c.dataset.passed ? '&passed=' + encodeURIComponent(c.dataset.passed) : '') + '&k=' + encodeURIComponent(ks.join(',')))
      .then(function (r) { return r.json(); })
      .then(function (j) { Object.keys(j.laws || {}).forEach(function (id) { slot.laws[id] = j.laws[id]; slot[id] = j.laws[id]; }); })
      .catch(function () {});
    return slot.p;
  }
  function load() {
    var ks = Object.keys(found).filter(function (k) { return !asked[k]; });
    if (!ks.length) return Promise.resolve();
    ks.forEach(function (k) { asked[k] = true; });
    var p = fetch('/meet/' + encodeURIComponent(MEET.id) + '/articles?date=' + encodeURIComponent(date) + '&k=' + encodeURIComponent(ks.join(',')))
      .then(function (r) { return r.json(); })
      .then(function (j) {
        Object.keys(j.laws || {}).forEach(function (id) {
          var l = j.laws[id];
          data[id] = data[id] || { name: l.name, version_date: l.version_date, articles: {} };
          Object.keys(l.articles).forEach(function (k) { data[id].articles[k] = l.articles[k]; });
        });
      })
      .catch(function () {});
    pending = p;
    return p;
  }

  /* ---------- 跟現行條文比：共同的前後段不動，中間用字元 LCS 標新增／刪除 ---------- */
  function norm(s) { return String(s || '').replace(/\r/g, '').replace(/[ \t　]+/g, '').replace(/\n{2,}/g, '\n').trim(); }
  function diff(a, b) {
    if (!a) return '<ins>' + esc(b) + '</ins>';
    var p = 0; while (p < a.length && p < b.length && a[p] === b[p]) p++;
    var s = 0; while (s < a.length - p && s < b.length - p && a[a.length - 1 - s] === b[b.length - 1 - s]) s++;
    var A = a.slice(p, a.length - s), B = b.slice(p, b.length - s), mid = '';
    if (A.length * B.length > 250000) {
      mid = (A ? '<del>' + esc(A) + '</del>' : '') + (B ? '<ins>' + esc(B) + '</ins>' : '');
    } else {
      var n = A.length, m = B.length, L = [];
      for (var i = 0; i <= n; i++) { L.push(new Uint16Array(m + 1)); }
      for (i = n - 1; i >= 0; i--) for (var j = m - 1; j >= 0; j--) L[i][j] = A[i] === B[j] ? L[i + 1][j + 1] + 1 : Math.max(L[i + 1][j], L[i][j + 1]);
      var out = [], push = function (t, c) { if (out.length && out[out.length - 1][0] === t) out[out.length - 1][1] += c; else out.push([t, c]); };
      i = 0; j = 0;
      while (i < n && j < m) {
        if (A[i] === B[j]) { push('=', A[i]); i++; j++; }
        else if (L[i + 1][j] >= L[i][j + 1]) { push('-', A[i]); i++; }
        else { push('+', B[j]); j++; }
      }
      while (i < n) push('-', A[i++]);
      while (j < m) push('+', B[j++]);
      mid = out.map(function (x) { return x[0] === '=' ? esc(x[1]) : x[0] === '+' ? '<ins>' + esc(x[1]) + '</ins>' : '<del>' + esc(x[1]) + '</del>'; }).join('');
    }
    return esc(b.slice(0, p)) + mid + esc(b.slice(b.length - s));
  }
  // 逐項比：項數一樣時，只顯示有改的項，連續沒改的收成「（第 1–3 項未修正）」；項數不同就整條比
  function diffLines(a, b) {
    var A = a.split('\n'), B = b.split('\n');
    if (!a || A.length !== B.length) return diff(a, b);
    var out = [], run = [];
    var flush = function () {
      if (!run.length) return;
      out.push('<span class="muted art-same">（第 ' + run[0] + (run.length > 1 ? '–' + run[run.length - 1] : '') + ' 項未修正）</span>');
      run = [];
    };
    for (var i = 0; i < A.length; i++) {
      if (A[i] === B[i]) { run.push(i + 1); continue; }
      flush(); out.push(diff(A[i], B[i]));
    }
    flush();
    return out.join('\n');
  }
  var roc = function (d) { if (!d) return ''; var x = d.split('-'); return (x[0] - 1911) + '/' + x[1] + '/' + x[2]; };

  /* ---------- 小視窗 ---------- */
  var pop = null, hideT = null, showT = null, owner = null;
  function close() { if (pop) { pop.remove(); pop = null; owner = null; } }
  function render(btn) {
    var card = cardOf(btn), l = dataOf(btn)[btn.dataset.law], a = l && l.articles[btn.dataset.k];
    var d = card ? card.dataset.date : date;
    var title = esc(l ? l.name : '') + ' ' + esc(btn.textContent.replace(/\s/g, ''));
    if (!a) return '<b>' + title + '</b><p class="muted">讀不到這一條的資料。</p>';
    var cur = norm(a.current), h = '<b>' + esc(l.name) + ' ' + esc(a.no || btn.textContent) + '</b>';
    h += '<div class="art-sec">' + (!card ? '會議當天（' + roc(d) + '）的現行條文' : card.dataset.label === '三讀前' ? '三讀前（' + roc(d) + '）的條文' : '現行條文') + '</div>';
    h += cur ? '<div class="art-cur">' + esc(cur) + '</div>' : '<p class="muted">當時還沒有這一條（提案新增）。</p>';
    if (card && card.dataset.passed) {
      var pt = norm(a.passed);
      h += '<div class="art-sec">' + roc(card.dataset.passed) + ' 三讀通過的條文<span class="muted">　底色是新增、劃線是刪除</span></div>';
      h += pt ? '<div class="art-txt">' + (pt === cur ? '<span class="muted">（文字沒有改）</span>' : diffLines(cur, pt)) + '</div>'
        : '<p class="muted">' + (a.passed === undefined ? '讀不到三讀通過的版本。' : '三讀後沒有這一條（刪除，或這一條沒有通過）。') + '</p>';
    }
    // 排序：發言者自己的提案 → 審查會 → 院版 → 提案日期
    var who = ((btn.closest('.speech') || {}).dataset || {}).who || '';
    who = who.split(' ')[0];
    var items = a.reviews.map(function (r) { return { review: true, by: '審查會', note: r.result, text: r.text, date: '' }; })
      .concat(a.proposals.map(function (p) { return { by: p.by, text: p.text, date: p.date || '' }; }));
    var rank = function (x) { return (who.length >= 2 && x.by.indexOf(who) >= 0) ? 0 : x.review ? 1 : /院$/.test(x.by) ? 2 : 3; };
    items.sort(function (x, y) { return rank(x) - rank(y) || (x.date < y.date ? -1 : x.date > y.date ? 1 : 0); });
    if (items.length) {
      h += '<div class="art-sec">' + (card ? '這次修法提案的版本（' : '這場會議議案的版本（') + a.proposals.length + ' 個提案' + (a.reviews.length ? '＋審查會' : '') + '）<span class="muted">　底色是新增、劃線是刪除</span></div>';
      items.forEach(function (p, i) {
        var t = norm(p.text), same = t === cur;
        var label = esc(p.by) + (rank(p) === 0 ? '<span class="art-tag">發言者的版本</span>' : '') + (p.date ? '<span class="muted">　' + roc(p.date) + ' 提案</span>' : '');
        var body = p.review ? '<div>' + esc(p.note || '') + '</div>' + (t ? '<div class="art-txt">' + diffLines(cur, t) + '</div>' : '')
          : '<div class="art-txt">' + (same ? '<span class="muted">（文字跟現行條文相同）</span>' : diffLines(cur, t)) + '</div>';
        h += '<div class="art-p"' + (i >= 3 ? ' hidden' : '') + '><div class="art-by">' + label + '</div>' + body + '</div>';
      });
      if (items.length > 3) h += '<button type="button" class="linkish art-more">再顯示 ' + (items.length - 3) + ' 個版本</button>';
    } else {
      h += '<p class="muted">' + (card ? '這次修法的提案沒有修改這一條。' : '這場會議的議案沒有修改這一條。') + '</p>';
    }
    if (card) {
      var lt = card.closest('.branch') && card.closest('.branch').querySelector('.bhead a[href*="lawtrace"]');
      if (lt) h += '<a class="linkish more" href="' + esc(lt.href) + '" target="_blank" rel="noopener">在 LawTrace 看這次修法的條文對照 ↗</a>';
      return h;
    }
    h += '<a class="linkish more" href="https://lawtrace.tw/law/compare?source=meet:' + encodeURIComponent(MEET.id) + ':' + encodeURIComponent(btn.dataset.law) + '" target="_blank" rel="noopener">在 LawTrace 看全部條文對照 ↗</a>';
    return h;
  }
  function place(btn) {
    var r = btn.getBoundingClientRect();
    var left = Math.min(window.scrollX + r.left, window.scrollX + document.documentElement.clientWidth - pop.offsetWidth - 16);
    pop.style.left = Math.max(16, left) + 'px';
    var below = window.innerHeight - r.bottom;
    pop.style.top = (below < pop.offsetHeight + 12 && r.top > pop.offsetHeight + 12 ? window.scrollY + r.top - pop.offsetHeight - 6 : window.scrollY + r.bottom + 6) + 'px';
  }
  function open(btn) {
    clearTimeout(hideT);
    if (owner === btn) return;
    close();
    owner = btn;
    pop = document.createElement('div'); pop.className = 'pop art-pop'; pop.setAttribute('role', 'dialog');
    pop.innerHTML = '<b>' + esc(btn.textContent) + '</b><p class="muted">讀取中…</p>';
    document.body.appendChild(pop); place(btn);
    pop.addEventListener('mouseenter', function () { clearTimeout(hideT); });
    pop.addEventListener('mouseleave', function () { hideT = setTimeout(close, 300); });
    pop.addEventListener('click', function (e) {
      var mb = e.target.closest('.art-more'); if (!mb) return;
      Array.prototype.forEach.call(pop.querySelectorAll('.art-p[hidden]'), function (x) { x.hidden = false; }); mb.remove();
    });
    var card = cardOf(btn);
    (card ? loadCard(card) : (pending || Promise.resolve()).then(function () {
      var need = !(data[btn.dataset.law] && data[btn.dataset.law].articles[btn.dataset.k]);
      return need ? load() : null;
    })).then(function () { if (owner === btn && pop) { pop.innerHTML = render(btn); place(btn); } });
  }
  document.addEventListener('mouseover', function (e) {
    var b = e.target.closest && e.target.closest('.art'); if (!b) return;
    clearTimeout(showT); clearTimeout(hideT);
    showT = setTimeout(function () { open(b); }, 250);
  });
  document.addEventListener('mouseout', function (e) {
    var b = e.target.closest && e.target.closest('.art'); if (!b) return;
    clearTimeout(showT);
    if (owner === b) hideT = setTimeout(close, 300);
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.art');
    if (b) { e.preventDefault(); if (owner === b) close(); else open(b); return; }
    if (pop && !e.target.closest('.art-pop')) close();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

  /* ---------- 掃描：現有的發言，加上之後展開才載入的內文 ---------- */
  if (LAWPAGE) return;   // 法律頁的條號在伺服器端就標好了，滑過才抓資料
  var scanAll = function (root) { Array.prototype.forEach.call((root || document).querySelectorAll('.speech .tx'), scan); };
  var start = function () { scanAll(); load(); };
  if (lawIds.length > 1) {
    fetch('/meet/' + encodeURIComponent(MEET.id) + '/articles?keys=1&date=' + encodeURIComponent(date))
      .then(function (r) { return r.json(); }).then(function (j) { KEYS = j.keys || null; }).catch(function () {}).then(start);
  } else {
    start();
  }
  var t = null;
  new MutationObserver(function (ms) {
    if (ms.some(function (m) { return Array.prototype.some.call(m.addedNodes, function (n) { return n.nodeType === 1 && !n.classList.contains('art') && !n.classList.contains('pop') && (n.closest('.speech') || n.querySelector && n.querySelector('.speech')); }); })) {
      clearTimeout(t); t = setTimeout(function () { scanAll(); load(); }, 200);
    }
  }).observe(document.querySelector('main') || document.body, { childList: true, subtree: true });
})();
