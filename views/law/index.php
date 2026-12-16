<?= $this->partial('common/header') ?>
<?php $d = fn($v) => $v ? '<span class="mono">' . SiteHelper::ymd($v) . '</span>' : '<span class="muted">—</span>'; ?>
<div class="stack idxpage">
  <div class="stack" style="gap:6px"><h1>法律</h1><p class="muted">第 8 屆以來有議案的法律。每部法一頁，列出審查它的議案和會議。點表頭可以排序。</p></div>
  <div class="idxtools"><input type="search" class="idxq" placeholder="輸入法律名稱" aria-label="輸入法律名稱"></div>
  <table class="sorttbl lawtbl">
    <thead><tr>
      <th scope="col" aria-sort="none"><button type="button" data-sort="name">法律名稱</button></th>
      <th scope="col" aria-sort="none"><button type="button" data-sort="passed">最近三讀通過日期</button></th>
      <th scope="col" aria-sort="none"><button type="button" data-sort="report">最近審查報告發布日期</button></th>
      <th scope="col" aria-sort="descending"><button type="button" data-sort="reviewed">最近審查日期</button></th>
    </tr></thead>
    <tbody>
    <?php foreach ($this->laws as $l) { ?>
      <tr data-tx="<?= $this->escape($l['name']) ?>" data-name="<?= $this->escape($l['name']) ?>" data-passed="<?= $this->escape($l['passed'] ?? '') ?>" data-report="<?= $this->escape($l['report'] ?? '') ?>" data-reviewed="<?= $this->escape($l['reviewed'] ?? '') ?>">
        <th scope="row"><a class="linkish" href="/law/<?= rawurlencode($l['code']) ?>"><?= $this->escape($l['name']) ?></a></th>
        <td><?= $d($l['passed']) ?></td><td><?= $d($l['report']) ?></td><td><?= $d($l['reviewed']) ?></td>
      </tr>
    <?php } ?>
    </tbody>
  </table>
  <p class="muted small idxempty" hidden>沒有符合的項目。</p>
  <p class="muted small">最近三讀通過日期：這部法目前最新版本三讀的日期。最近審查報告發布日期：委員會審查完這部法的議案、發出審查報告的日期。最近審查日期：最近一次審查這部法的委員會（含聯席會議）會議日期，依議事網的會議關係文書。</p>
</div>
<?= $this->partial('common/footer') ?>
