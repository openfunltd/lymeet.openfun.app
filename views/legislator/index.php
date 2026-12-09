<?php $T = $this->term; $by = $this->by; $S = $this->session; $groups = $this->groups; ?>
<?= $this->partial('common/header') ?>
<div class="stack idxpage">
  <div class="stack" style="gap:6px"><h1>立委</h1><p class="muted">第 <?= $T ?> 屆（<?= LegislatorHelper::YEARS[$T] ?>）的立委，<?= $by === 'committee' ? '依第 ' . $S . ' 會期參加的常設委員會分組' : '依選區分組，不分區依政黨分組' ?>。每位立委一頁，列出他在哪些會議發言、說了什麼。可以輸入名字、選區或委員會。要找部長或其他官員，請用上方搜尋。</p></div>
  <div class="idxtools"><input type="search" class="idxq" placeholder="輸入名字、選區或委員會" aria-label="輸入名字、選區或委員會"><div class="filters" style="margin:0">
    <div class="filters" style="margin:0 0 8px;width:100%"><span class="muted">屆別</span><?php foreach (LegislatorHelper::TERMS as $t) { ?><a class="chip btn" aria-pressed="<?= $t === $T ? 'true' : 'false' ?>" href="/legislators?term=<?= $t ?><?= $by === 'committee' ? '&amp;by=committee' : '' ?>">第 <?= $t ?> 屆<span class="muted small" style="margin-left:4px"><?= LegislatorHelper::YEARS[$t] ?></span></a><?php } ?></div>
    <div class="filters" style="margin:0 0 8px;width:100%"><span class="muted">分組</span><a class="chip btn" aria-pressed="<?= $by === 'area' ? 'true' : 'false' ?>" href="/legislators?term=<?= $T ?>">依選區</a><a class="chip btn" aria-pressed="<?= $by === 'committee' ? 'true' : 'false' ?>" href="/legislators?term=<?= $T ?>&amp;by=committee">依委員會</a></div>
    <?php if ($by === 'committee' and $this->sessions) { ?><div class="filters" style="margin:0 0 8px;width:100%"><span class="muted">會期</span><?php foreach ($this->sessions as $n) { ?><a class="chip btn" aria-pressed="<?= $n === $S ? 'true' : 'false' ?>" href="/legislators?term=<?= $T ?>&amp;by=committee&amp;session=<?= $n ?>">第 <?= $n ?> 會期</a><?php } ?></div><?php } ?>
    <span class="muted">黨籍</span><button type="button" class="chip btn" aria-pressed="true" data-ig="">全部</button><?php foreach ($this->parties as $short) { ?><button type="button" class="chip btn" aria-pressed="false" data-ig="<?= $this->escape($short) ?>"><?= $this->escape($short) ?></button><?php } ?>
  </div></div>
  <?php foreach ($groups as $g) { ?>
  <section class="idxgrp"><h2><?= $this->escape($g['title']) ?><?php if ($g['active']) { ?><span class="count"><?= $g['active'] ?></span><?php } ?><?php if ($g['sub']) { ?><span class="muted small" style="margin-left:8px;font-weight:400"><?= $this->escape($g['sub']) ?></span><?php } ?><?php if ($g['gone']) { ?><span class="muted small" style="margin-left:8px;font-weight:400">另 <?= $g['gone'] ?> 位已離職，列在最後</span><?php } ?></h2>
    <ul class="idxlist">
    <?php foreach ($g['people'] as $p) {
        // 分組標題已經是縣市／原住民／不分區政黨，列內只補選區號；依委員會分組時列完整選區
        if ($by === 'committee') {
            $where = $p['area'];
        } else {
            $where = $p['akey'][0] === 1 ? $p['district'] : (!empty($p['rank']) ? '名單第 ' . $p['rank'] . ' 名' : '');
        }
        $coms = $by === 'committee' ? array_diff($p['committees'], LegislatorHelper::STANDING) : $p['committees'];
        $meta = array_filter([$where, $p['short'], ($p['left'] and !$S) ? '' : implode('、', $coms)]);
    ?>
      <li data-tx="<?= $this->escape($p['name'] . $p['area'] . implode('', $p['committees'])) ?>" data-g="<?= $this->escape($p['short']) ?>"><a class="linkish" href="/legislator/<?= rawurlencode($p['name']) ?>"><?= $this->escape($p['name']) ?></a><span class="meta"><?= $this->escape(implode('・', $meta)) ?><?php if ($p['left']) { ?>・<b>已離職</b>（<?= trim(SiteHelper::ymd(str_replace('/', '-', $p['leftDate'])) . ' ' . $this->escape($p['leftReason'])) ?>）<?php } ?></span></li>
    <?php } ?>
    </ul></section>
  <?php } ?>
  <p class="muted small">黨籍是立法院資料記的該屆黨籍；屆中換黨的，顯示屆末的黨籍。<?= $by === 'committee' ? '各會期的委員會可能不同；程序、紀律、經費稽核等委員會列在名字旁。這個會期還沒到職或已離職的不列。' : '不分區的名單排名取自中選會選舉資料（<a href="https://ly.cc.govapi.tw/info/' . $T . '/councilors" target="_blank" rel="noopener">ly.cc.govapi.tw</a>）。' ?></p>
  <p class="muted small idxempty" hidden>沒有符合的項目。</p>
</div>
<?= $this->partial('common/footer') ?>
