<?= $this->partial('common/header') ?>
<?php
$link = fn($name) => '<a class="linkish" href="/dept/' . rawurlencode($name) . '">' . $this->escape($name) . '</a>';
?>
<div class="stack idxpage">
  <div class="stack" style="gap:6px"><h1>部會</h1></div>
  <div class="idxtools"><input type="search" class="idxq" placeholder="輸入部會名稱" aria-label="輸入部會名稱"></div>
  <?php foreach ($this->tree as $y) { ?>
  <section class="idxgrp"><h2><?= $y['count'] ? $link($y['name']) : $this->escape($y['name']) ?><?php if ($y['count']) { ?><span class="count"><?= intval($y['count']) ?> 場</span><?php } ?></h2>
    <ul class="idxlist">
    <?php foreach ($y['items'] as $d) {
        $tx = $y['name'] . $d['name'] . implode('', array_column($d['children'], 'name'));
    ?>
      <li data-tx="<?= $this->escape($tx) ?>" data-g=""><?= $d['count'] ? $link($d['name']) : '<span>' . $this->escape($d['name']) . '</span>' ?><span class="meta"></span><span class="n"><?= $d['count'] ? intval($d['count']) . ' 場' : '' ?></span><?php if ($d['children']) { ?>
        <span class="subs"><?php foreach ($d['children'] as $c) { ?><span><?= $link($c['name']) ?> <span class="muted"><?= intval($c['count']) ?></span></span><?php } ?></span><?php } ?></li>
    <?php } ?>
    </ul>
  </section>
  <?php } ?>
  <p class="muted small idxempty" hidden>沒有符合的項目。</p>
  <p class="muted small">機關層級依 <a class="linkish" href="https://ly.cc.govapi.tw/info/11/agencies">ly.cc.govapi.tw</a>（人事行政總處機關代碼資料）。</p>
</div>
<?= $this->partial('common/footer') ?>
