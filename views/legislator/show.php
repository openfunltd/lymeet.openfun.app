<?php $info = $this->info; $name = $this->name; $r = $this->result; $rounds = $this->chair ? [] : $this->rounds; $self = '/legislator/' . rawurlencode($name); ?>
<?= $this->partial('common/header') ?>
<div class="stack">
   <div class="meethead"><span class="muted small">立委</span><h1><?= $this->escape($name) ?></h1>
     <dl class="profile">
      <div><dt>黨籍</dt><dd><?= SiteHelper::partyChip($info['party']) ?></dd></div>
      <div><dt>選區</dt><dd><?= $this->escape($info['area']) ?></dd></div>
      <div><dt>委員會</dt><dd><?php
        // 最近一屆最後一個會期的委員會；滑鼠移過去（或點一下）展開各屆各會期的紀錄
        $sess = $info['sessions'] ?? [];
        $label = $info['committees'] ? implode('、', $info['committees']) : '—';
        if ($sess and $info['committees']) {
            $label = '第 ' . max(array_keys($sess)) . ' 會期 ' . $label;
        }
        $hist = [];
        $by_term = $info['terms'];
        krsort($by_term);
        foreach ($by_term as $t => $ti) {
            $ss = $ti['sessions'] ?? [];
            krsort($ss);
            foreach ($ss as $sp => $cs) {
                $hist[] = '第 ' . $t . ' 屆第 ' . $sp . ' 會期：' . implode('、', $cs);
            }
        }
        if (count($hist) > 1) { ?><span class="hoverlist" tabindex="0"><?= $this->escape($label) ?><span class="pop"><?php foreach ($hist as $h) { ?><span><?= $this->escape($h) ?></span><?php } ?></span></span><?php } else { ?><?= $this->escape($label) ?><?php } ?></dd></div>
      <div><dt>擔任立委</dt><dd><?php $first = true; foreach ($info['terms'] as $t => $ti) { ?><?= $first ? '' : '<br>' ?>第 <?= $t ?> 屆・<?= SiteHelper::partyChip($ti['party']) ?><?= $ti['left'] ? '（' . SiteHelper::ymd(str_replace('/', '-', $ti['leftDate'])) . ' 離職）' : '' ?><?php $first = false; } ?></dd></div>
     </dl>
     <div class="meta"><span>在 <?= $this->escape($this->meet_count ?? '—') ?> 場會議發言（限本站收錄）</span><?php if ($this->chair_count) { ?><span>擔任主席 <a class="linkish" href="<?= $self ?>?role=chair"><?= intval($this->chair_count) ?> 場</a></span><?php } ?></div></div>
   <section><div class="sechead"><h2><?= $this->chair ? '擔任主席的會議' : '有發言的會議' ?></h2><form class="filters" style="margin:0" method="get" action="<?= $self ?>"><input id="pf" name="q" type="search" value="<?= $this->escape($this->q) ?>" placeholder="在發言裡找議題" aria-label="在發言裡找議題" style="border:1px solid var(--line-strong);border-radius:4px;padding:4px 8px;background:var(--surface);color:var(--ink)">
      <label class="muted">身分 <select name="role" onchange="this.form.submit()"><option value="">委員發言</option><option value="chair" <?= $this->chair ? 'selected' : '' ?>>擔任主席</option></select></label>
      <label class="muted">時間 <select id="pd" name="days" onchange="this.form.submit()"><option value="">不限</option><?php foreach ([3, 7, 30, 90] as $d) { ?><option value="<?= $d ?>" <?= $this->days == $d ? 'selected' : '' ?>>最近 <?= $d ?> 天</option><?php } ?></select></label><button class="act" type="submit" aria-label="找" title="找" style="display:inline-flex;align-items:center"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="11" cy="11" r="6.5" fill="none" stroke="currentColor" stroke-width="2"/><path d="M16 16l4.5 4.5" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button></form></div>
    <div class="panel"><div class="list" id="plist">
    <?php if ($r->unavailable) { ?><p class="muted">發言資料暫時讀不到。</p><?php } elseif (!$r->groups) { ?><p class="muted" id="pempty"><?= ($this->q !== '' or $this->days) ? '這段期間沒有符合的發言。請放寬條件。' : ($this->chair ? '還沒有擔任主席的紀錄。' : '還沒有發言紀錄。') ?></p><?php } ?>
    <?php foreach ($r->groups as $g) { $m = $g['meet']; if (!$m) { continue; } $hits = $g['hits']; $first = $hits[0];
      $seg = MeetHelper::isSeg($m);
      $own = $rounds[$m->id] ?? [];
      // 只列最有內容的 3 段（依字數挑、照發言順序排），每段前 50 字，點了跳到那一段；其餘到會議頁看
      $pick = $hits;
      usort($pick, fn($a, $b) => mb_strlen($b->內文 ?? '') <=> mb_strlen($a->內文 ?? ''));
      $pick = array_slice($pick, 0, 3);
      // 照發言順序（AI 版的發言編號是 ai-{影片}-{秒數}，不能直接比字串）
      usort($pick, fn($a, $b) => [$a->日期 ?? '', $a->文件編號 ?? '', intval($a->順序 ?? 0)] <=> [$b->日期 ?? '', $b->文件編號 ?? '', intval($b->順序 ?? 0)]);
      $speechHref = fn($h) => SearchHelper::speechUrl($m->id, $h);   // 公報 → 那份文件；AI 修正版／AI 轉錄稿 → 那個版本的那一天
      $extra = '';
      foreach ($pick as $h) {
          $extra .= '<div class="quote">' . SearchHelper::sourceBadge($h) . '<a class="linkish" href="' . $this->escape($speechHref($h)) . '">' . ($this->q !== '' ? SearchHelper::highlightHtml($h, 1) : $this->escape(SiteHelper::snippet($h->內文 ?? '', '', 25))) . '</a></div>';   // snippet 的長度參數是一半（取前 2n 字）
      }
      if (count($hits) > count($pick)) {
          $extra .= '<div><a class="linkish small" href="' . $this->escape($speechHref($first)) . '">看更多（這場共 ' . count($hits) . ' 段發言）→</a></div>';
      }
      if ($this->chair) {
          // 擔任主席：不列「他的那一輪」
      } elseif ($seg and $own) {
          $extra .= '<div class="rounds"><div class="small muted">他的那一輪（' . count($own) . '）</div>';
          foreach ($own as $x) {
              $href = '/meet/' . rawurlencode($m->id) . ($x['doc'] ? '?doc=' . rawurlencode($x['doc']) : '') . ($x['anchor'] ? '#' . $x['anchor'] : '');
              $extra .= '<div class="quote"><a class="linkish" href="' . $this->escape($href) . '">' . $this->escape($x['unit']) . ' › ' . $this->escape(SiteHelper::parseSpeaker($x['label'])[0] ?: $x['label']) . '</a></div>';
          }
          $extra .= '</div>';
      }
    ?>
      <?= $this->partial('common/meet-row', ['meet' => $m, 'q' => $this->q, 'snippet' => $extra, 'agenda' => '', 'focus' => (($first->來源 ?? '公報') === '公報') ? ($first->發言編號 ?? '') : '']) /* AI 版的錨點要帶版本和日期才找得到，會議標題就只連到會議 */ ?>
    <?php } ?>
    </div>
    <?php if ($r->before or $r->next_before) { ?>
    <p class="row small" style="margin-top:12px">
      <?php $base = $self . '?q=' . rawurlencode($this->q) . '&days=' . intval($this->days) . ($this->chair ? '&role=chair' : ''); ?>
      <?php if ($r->before) { ?><a class="linkish" href="<?= $base ?>">← 回到最新</a><span class="muted">（<?= SiteHelper::ymd($r->before) ?> 以前的會議）</span><?php } ?>
      <?php if ($r->next_before) { ?><a class="linkish" href="<?= $base . '&before=' . $r->next_before ?>">更早的會議 →</a><?php } ?>
    </p>
    <?php } ?>
    </div></section>
</div>
<?= $this->partial('common/footer') ?>
