<?php $m = $this->meet; ?>
<?= $this->partial('common/header') ?>
<div class="stack"><h1>考察沒有會議頁</h1><div class="empty">
  <p><?= $this->escape($m->title) ?>（<?= SiteHelper::ymd($m->date) ?>）</p>
  <p class="muted">考察是委員到外地了解狀況，沒有議事轉播影片，也沒有公報紀錄，所以本站沒有這場的逐字稿。</p>
  <div class="row" style="margin-top:8px;flex-wrap:wrap;gap:6px"><a class="chip btn" href="/">回首頁</a><a class="chip btn" href="/meets">看會議</a></div>
</div></div>
<?= $this->partial('common/footer') ?>
