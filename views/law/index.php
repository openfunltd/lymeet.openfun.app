<?= $this->partial('common/header') ?>
<div class="stack idxpage">
  <div class="stack" style="gap:6px"><h1>法律</h1><p class="muted">第 8 屆以來有議案的法律。每部法一頁，列出審查它的議案和會議。</p></div>
  <div class="idxtools"><input type="search" class="idxq" placeholder="輸入法律名稱" aria-label="輸入法律名稱"><div class="filters" style="margin:0"><span class="muted">排序</span><button type="button" class="chip btn" aria-pressed="true" data-isort="reviewed">審查</button><button type="button" class="chip btn" aria-pressed="false" data-isort="passed">三讀</button><button type="button" class="chip btn" aria-pressed="false" data-isort="name">名稱</button></div></div>
  <ul class="idxlist">
  <?php foreach ($this->laws as $l) { ?>
    <li data-tx="<?= $this->escape($l['name']) ?>" data-g="" data-reviewed="<?= $this->escape($l['reviewed'] ?? '') ?>" data-passed="<?= $this->escape($l['passed'] ?? '') ?>" data-name="<?= $this->escape($l['name']) ?>"><a class="linkish" href="/law/<?= rawurlencode($l['code']) ?>"><?= $this->escape($l['name']) ?></a><span class="meta">審查 <span class="mono"><?= $l['reviewed'] ? $this->escape(str_replace('-', '/', $l['reviewed'])) : '—' ?></span>・三讀 <span class="mono"><?= $l['passed'] ? $this->escape(str_replace('-', '/', $l['passed'])) : '—' ?></span></span></li>
  <?php } ?>
  </ul>
  <p class="muted small">審查：最近一次審查這部法的委員會（含聯席會議）會議日期，依議事網的會議關係文書。三讀：最近一次三讀的日期（目前最新版本）。</p>
  <p class="muted small idxempty" hidden>沒有符合的項目。</p>
</div>
<?= $this->partial('common/footer') ?>
