/* 預算審查會議：發言提到的預算科目（「第2目」「數位韌性業務」第2節、分支計畫名稱、用途別）標起來，
 * 滑過或點開顯示預算案的金額（本年度、上年度、前年度決算）與層級，資料取自 openbudget（budget.openfun.app）。
 * 資料：/meet/{id}/budget?date=（lymeet 後端依會議事由判斷年度與機關，向 openbudget 取科目並快取，見 BudgetHelper）；
 *   分支計畫的預算數與說明滑過時才抓：/meet/{id}/budget?plan=工作計畫編號&year=&name=。
 * 判斷是哪個機關：段落所屬的機關（data-org，依主席宣告的機關分組）→ 前面提到的機關名稱 → 只審一個機關；都判斷不了就不標。
 * 不標：歲入的款項目（另一套編號）、附屬單位預算（openbudget 沒有科目表）、2 個字的用途別（保險、運費，太容易撞到一般用語）、
 *   沒加引號的 3 個字名稱（業務費這類太常見）。 */
(function () {
  'use strict';
  var MEET = window.LYMEET_MEET; if (!MEET) return;
  var date = MEET.docDay || MEET.day || MEET.date;
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
  var reEsc = function (s) { return s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'); };
  var V = null, planCache = {};

  /* ---------- 數字 ---------- */
  var DIG = { '零': 0, '〇': 0, '一': 1, '二': 2, '兩': 2, '三': 3, '四': 4, '五': 5, '六': 6, '七': 7, '八': 8, '九': 9 };
  function num(s) {
    s = s.replace(/[０-９]/g, function (c) { return String.fromCharCode(c.charCodeAt(0) - 0xFEE0); });
    if (/^\d+$/.test(s)) return parseInt(s, 10);
    var total = 0, cur = 0;
    for (var i = 0; i < s.length; i++) {
      var c = s[i];
      if (c in DIG) cur = DIG[c];
      else if (c === '十') { total += (cur || 1) * 10; cur = 0; }
      else return null;
    }
    return total + cur;
  }
  // 元 → 公報的寫法（11億2,346萬6千元）
  function money(n) {
    if (n == null) return '—';
    var neg = n < 0, q = Math.round(Math.abs(n) / 1000), yi = Math.floor(q / 100000), wan = Math.floor((q % 100000) / 10), qian = q % 10;
    var s = (yi ? yi.toLocaleString() + '億' : '') + (wan ? wan.toLocaleString() + '萬' : '') + (qian ? qian + '千' : '');
    return (neg ? '減 ' : '') + (s || '0') + '元';
  }
  function delta(now, last) {
    if (now == null || last == null) return '';
    var d = now - last;
    if (!d) return '<span class="muted">（與上年度相同）</span>';
    return '<span class="muted">（比上年度' + (d > 0 ? '增加 ' : '減少 ') + money(Math.abs(d)) + (last ? '，' + (d > 0 ? '+' : '') + (d / last * 100).toFixed(1) + '%' : '') + '）</span>';
  }

  /* ---------- 詞表 ---------- */
  var RE = null, aliasOf = {}, names = {}, subsidy = -1;
  function build() {
    var alts = [], nameList = [];
    V.agencies.forEach(function (a, ai) {
      if (a.name.indexOf('一般性補助款') === 0) subsidy = ai;
      a.aliases.forEach(function (x) { aliasOf[x] = ai; });
      var add = function (name, ref) { (names[name] = names[name] || []).push(ref); };
      a.mu.forEach(function (m) { add(m.name, { a: ai, k: 'mu', m: m.n }); m.jie.forEach(function (j) { add(j.name, { a: ai, k: 'jie', m: m.n, j: j.n }); }); });
      a.plans.forEach(function (p, pi) { add(p.name, { a: ai, k: 'plan', p: pi }); });
      a.use.forEach(function (u, ui) { add(u.name, { a: ai, k: 'use', u: ui }); });
    });
    var al = Object.keys(aliasOf).sort(function (x, y) { return y.length - x.length; });
    var l1 = {};
    V.agencies.forEach(function (a) { a.use.forEach(function (u) { if (u.level === 1) l1[u.name] = true; }); });
    nameList = Object.keys(names).filter(function (n) { return n.length >= 3; }).sort(function (x, y) { return y.length - x.length; });
    // 1 機關名稱（切換上下文）、2-3 第N目／第N節、4-6「獎補助費─對團體之捐助」這種用途別組合、7-9 科目名稱（前後可能有引號）
    RE = new RegExp('(' + (al.map(reEsc).join('|') || '(?!)') + ')|第\\s*([0-9０-９一二三四五六七八九十]+)\\s*([目節])' +
      '|(「?)(' + (Object.keys(l1).map(reEsc).join('|') || '(?!)') + ')\\s*[─—－\\-]\\s*([\\u4e00-\\u9fff、]{2,40})' +
      '|(「?)(' + (nameList.map(reEsc).join('|') || '(?!)') + ')(」?)', 'g');
  }

  /* ---------- 掃描發言 ---------- */
  var running = -1;   // 文件順序上最近提到的機關
  function orgAgency(el) {
    var sec = el.closest('.secblock'), org = sec && sec.dataset.org;
    if (!org) return -1;
    var best = -1, len = 0;
    Object.keys(aliasOf).forEach(function (x) { if (org.indexOf(x) >= 0 && x.length > len) { best = aliasOf[x]; len = x.length; } });
    return best;
  }
  function scan(tx) {
    if (tx.dataset.bud) return;
    tx.dataset.bud = '1';
    var org = orgAgency(tx);
    var ctx = { a: org >= 0 ? org : (V.agencies.length === 1 ? 0 : running), m: null, rev: false };
    var walker = document.createTreeWalker(tx, NodeFilter.SHOW_TEXT, {
      acceptNode: function (n) { return n.parentElement.closest('a,button,.art,.bud') ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT; }
    });
    var nodes = [];
    while (walker.nextNode()) nodes.push(walker.currentNode);
    nodes.forEach(function (node) {
      var t = node.nodeValue, m, last = 0, frag = null;
      RE.lastIndex = 0;
      while ((m = RE.exec(t))) {
        // 歲入的款項目是另一套編號：「歲入部分」「第2款 罰款及賠償收入」之後到「歲出」之前都不標號次
        var before = t.slice(last, m.index);
        var iOut = before.lastIndexOf('歲出'), mIn = before.match(/.*(歲入|第\s*\S{1,3}\s*款\s*\S{0,10}收入)/), iIn = mIn ? mIn[0].length : -1;
        if (iOut >= 0 || iIn >= 0) ctx.rev = iIn > iOut;
        var ref = null, start = m.index, end = m.index + m[0].length;
        if (m[1]) {
          if (org < 0 || V.agencies.length === 1) { ctx.a = aliasOf[m[1]]; running = ctx.a; }
          ctx.m = null;
          continue;
        } else if (m[2]) {
          var n = num(m[2]);
          if (!n || ctx.rev) continue;
          if (m[3] === '目') {
            // 「第4目觀光署及所屬」「第3目 一般性其他經濟服務補助－航港局」：一般性補助款的目
            var after = t.slice(end).replace(/^[\s　]+/, '');
            var ai = ctx.a;
            if (subsidy >= 0 && (/^一般性/.test(after) || Object.keys(aliasOf).some(function (x) { return aliasOf[x] !== subsidy && after.indexOf(x) === 0; }))) ai = subsidy;
            var a = V.agencies[ai];
            if (a && a.mu.some(function (x) { return x.n === n; })) { ref = { a: ai, k: 'mu', m: n }; ctx.m = n; }
          } else if (ctx.a >= 0 && ctx.m != null) {
            var mu = (V.agencies[ctx.a].mu.filter(function (x) { return x.n === ctx.m; })[0] || { jie: [] });
            if (mu.jie.some(function (x) { return x.n === n; })) ref = { a: ctx.a, k: 'jie', m: ctx.m, j: n };
          }
        } else if (m[5]) {
          // 用途別組合：「獎補助費─對團體之捐助」「業務費─大陸地區旅費及國外旅費」。細項的公報寫法常跟預算書不同
          // （預算書是「對國內團體之捐助」），比對時容許少了「國內」；細項一個都對不到就只標第一層
          var ua = ctx.a >= 0 ? ctx.a : (V.agencies.length === 1 ? 0 : -1);
          if (ua < 0) continue;
          var uses = V.agencies[ua].use, top = uses.findIndex(function (u) { return u.level === 1 && u.name === m[5]; });
          if (top < 0) continue;
          var sub = [], used = 0, tail = m[6], re2 = /[^及、與和]+/g, pm;
          while ((pm = re2.exec(tail))) {
            // 細項開頭是哪個第二層用途別（後面常接「的部分」「項下」），取最長的
            var hit = -1, hl = 0;
            uses.forEach(function (u, i) {
              if (u.level !== 2) return;
              [u.name, u.name.replace('國內', '')].forEach(function (f) { if (f.length > hl && pm[0].indexOf(f) === 0) { hit = i; hl = f.length; } });
            });
            if (hit < 0) break;
            sub.push(hit); used = pm.index + hl;
            if (hl < pm[0].length) break;
          }
          ref = { a: ua, k: 'usec', u: top, s: sub.join(',') };
          start = m.index + m[4].length;
          end = sub.length ? m.index + m[0].length - tail.length + used : start + m[5].length;
          RE.lastIndex = end;
        } else if (m[8]) {
          var quoted = m[7] && m[9];
          if (m[8].length < 4 && !quoted) continue;
          var refs = names[m[8]];
          // 好幾個機關都有這個名稱：用上下文的機關；判斷不了就不標
          var mine = refs.filter(function (r) { return r.a === ctx.a; });
          var pick = mine.length ? mine : refs.every(function (r) { return r.a === refs[0].a; }) ? refs : [];
          // 同一機關裡同名的（目名＝節名、分支計畫名＝節名）：目 > 節 > 分支計畫 > 用途別
          var order = { mu: 0, jie: 1, plan: 2, use: 3 };
          pick.sort(function (x, y) { return order[x.k] - order[y.k]; });
          ref = pick[0] || null;
          if (ref) {
            if (ref.k === 'mu' || ref.k === 'jie') ctx.m = ref.m;
            if (ref.k === 'plan') ctx.m = V.agencies[ref.a].plans[ref.p].mu;
            start = m.index + m[7].length; end = start + m[8].length;
          }
        }
        if (!ref) continue;
        frag = frag || document.createDocumentFragment();
        frag.appendChild(document.createTextNode(t.slice(last, start)));
        var el = document.createElement('button');
        el.type = 'button'; el.className = 'bud';
        Object.keys(ref).forEach(function (k) { el.dataset[k] = ref[k]; });
        el.textContent = t.slice(start, end);
        frag.appendChild(el);
        last = end;
      }
      if (frag) { frag.appendChild(document.createTextNode(t.slice(last))); node.parentNode.replaceChild(frag, node); }
    });
  }

  /* ---------- 小視窗 ---------- */
  function amounts(x) {
    return '<table class="bud-amt"><tr><th>本年度預算案</th><td>' + money(x.now) + ' ' + delta(x.now, x.last) + '</td></tr>' +
      '<tr><th>上年度預算</th><td>' + money(x.last) + '</td></tr>' +
      (x.final !== undefined ? '<tr><th>前年度決算</th><td>' + money(x.final) + '</td></tr>' : '') + '</table>';
  }
  function render(btn, plan) {
    var d = btn.dataset, a = V.agencies[+d.a], mu = null, jie = null;
    if (d.m) mu = a.mu.filter(function (x) { return x.n === +d.m; })[0];
    if (mu && d.j) jie = mu.jie.filter(function (x) { return x.n === +d.j; })[0];
    var path = [a.kuan, a.xiang || a.name].filter(Boolean).map(esc).join(' › ');
    if (mu) path += ' › 第' + mu.n + '目 ' + esc(mu.name);
    if (jie) path += ' › 第' + jie.n + '節 ' + esc(jie.name);
    var h = '<div class="bud-path">' + path + '</div>';
    if (d.k === 'jie' && jie) {
      h += '<b>第' + jie.n + '節 ' + esc(jie.name) + '</b>' + amounts(jie);
    } else if (d.k === 'mu' && mu) {
      h += '<b>第' + mu.n + '目 ' + esc(mu.name) + '</b>' + amounts(mu);
      if (mu.jie.length) h += '<div class="bud-sec">分 ' + mu.jie.length + ' 節</div><ul class="bud-list">' + mu.jie.map(function (j) { return '<li>第' + j.n + '節 ' + esc(j.name) + '<span class="muted">　' + money(j.now) + '</span></li>'; }).join('') + '</ul>';
    } else if (d.k === 'usec') {
      var top = a.use[+d.u];
      h += '<b>' + esc(btn.textContent) + '</b><table class="bud-amt"><tr><th>' + esc(top.name) + '</th><td>' + money(top.amount) + '</td></tr>' +
        (d.s ? d.s.split(',').map(function (i) { var u = a.use[+i]; return '<tr><th>' + esc(u.name) + '</th><td>' + money(u.amount) + '</td></tr>'; }).join('') : '') + '</table>' +
        '<p class="muted small">' + esc(a.name) + '全機關各用途別的合計（預算書的名稱）。</p>';
    } else if (d.k === 'use') {
      var u = a.use[+d.u];
      h += '<b>' + esc(u.name) + '</b><p>' + esc(a.name) + '全機關這個用途別合計 ' + money(u.amount) + '</p>';
    } else if (d.k === 'plan') {
      var p = a.plans[+d.p];
      var where = a.mu.filter(function (x) { return x.n === p.mu; })[0];
      h = '<div class="bud-path">' + esc(a.kuan || '') + ' › ' + esc(a.xiang || a.name) + (where ? ' › 第' + where.n + '目 ' + esc(where.name) : '') +
        (where && p.jie ? ' › 第' + p.jie + '節 ' + esc((where.jie.filter(function (x) { return x.n === p.jie; })[0] || {}).name || '') : '') + '</div>';
      h += '<b>分支計畫：' + esc(p.name) + '</b>';
      if (plan === undefined) h += '<p class="muted">讀取中…</p>';
      else if (!plan) h += '<p class="muted">讀不到這個分支計畫的資料。</p>';
      else {
        h += amounts({ now: plan.now, last: plan.last });
        if (plan.unit) h += '<div class="muted small">承辦單位：' + esc(plan.unit) + '</div>';
        if (plan.desc) h += '<div class="bud-sec">預算書說明</div><div class="bud-desc">' + esc(plan.desc) + '</div>';
        h += '<a class="linkish more" href="' + esc(plan.url) + '" target="_blank" rel="noopener">在 OpenBudget 看這個工作計畫 ↗</a>';
      }
    }
    h += '<div class="bud-src muted">' + V.year + ' 年度中央政府總預算' + esc(a.kind) + '，資料來源：OpenBudget</div>';
    h += '<a class="linkish more" href="' + esc(a.url) + '" target="_blank" rel="noopener">在 OpenBudget 看' + esc(a.name) + '的預算 ↗</a>';
    return h;
  }
  var pop = null, hideT = null, showT = null, owner = null;
  function close() { if (pop) { pop.remove(); pop = null; owner = null; } }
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
    pop = document.createElement('div'); pop.className = 'pop art-pop bud-pop'; pop.setAttribute('role', 'dialog');
    var d = btn.dataset;
    var key = d.k === 'plan' ? d.a + ':' + d.p : null;
    pop.innerHTML = render(btn, key ? planCache[key] : null);
    document.body.appendChild(pop); place(btn);
    pop.addEventListener('mouseenter', function () { clearTimeout(hideT); });
    pop.addEventListener('mouseleave', function () { hideT = setTimeout(close, 300); });
    if (key && planCache[key] === undefined) {
      var p = V.agencies[+d.a].plans[+d.p];
      fetch('/meet/' + encodeURIComponent(MEET.id) + '/budget?plan=' + encodeURIComponent(p.code) + '&year=' + V.year + '&name=' + encodeURIComponent(p.name))
        .then(function (r) { return r.json(); }).catch(function () { return null; })
        .then(function (j) { planCache[key] = j; if (owner === btn && pop) { pop.innerHTML = render(btn, j); place(btn); } });
    }
  }
  document.addEventListener('mouseover', function (e) {
    var b = e.target.closest && e.target.closest('.bud'); if (!b) return;
    clearTimeout(showT); clearTimeout(hideT);
    showT = setTimeout(function () { open(b); }, 250);
  });
  document.addEventListener('mouseout', function (e) {
    var b = e.target.closest && e.target.closest('.bud'); if (!b) return;
    clearTimeout(showT);
    if (owner === b) hideT = setTimeout(close, 300);
  });
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.bud');
    if (b) { e.preventDefault(); if (owner === b) close(); else open(b); return; }
    if (pop && !e.target.closest('.bud-pop')) close();
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });

  /* ---------- 啟動：抓詞表、掃現有的發言，之後展開才載入的內文再掃 ---------- */
  var scanAll = function () { if (V) Array.prototype.forEach.call(document.querySelectorAll('.speech .tx'), scan); };
  fetch('/meet/' + encodeURIComponent(MEET.id) + '/budget?date=' + encodeURIComponent(date))
    .then(function (r) { return r.json(); })
    .then(function (j) {
      if (!j || !j.agencies || !j.agencies.length) return;
      V = j; build(); scanAll();
      var t = null;
      new MutationObserver(function (ms) {
        if (ms.some(function (m) { return Array.prototype.some.call(m.addedNodes, function (n) { return n.nodeType === 1 && !n.classList.contains('bud') && !n.classList.contains('art') && !n.classList.contains('pop') && (n.closest('.speech') || n.querySelector && n.querySelector('.speech')); }); })) {
          clearTimeout(t); t = setTimeout(scanAll, 200);
        }
      }).observe(document.querySelector('main') || document.body, { childList: true, subtree: true });
    })
    .catch(function () {});
})();
