<?php
$this->title = 'Debug';
?>
<?= $this->partial('common/header') ?>
<div class="stack">
  <h1>Debug</h1>
  <p>目前：<b><?= $this->debug ? '開啟' : '關閉' ?></b></p>
  <p class="muted">開啟後，會議頁標題下會出現版本切換（公報／AI轉錄／AI修正），可以比較同一場會議的不同版本。設定存在這個瀏覽器的 cookie。</p>
  <p><?php if ($this->debug) { ?><a class="chip btn" href="/debug?set=off">關閉 debug</a><?php } else { ?><a class="chip btn" href="/debug?set=on">開啟 debug</a><?php } ?></p>
</div>
<?= $this->partial('common/footer') ?>
