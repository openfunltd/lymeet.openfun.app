<?php
/**
 * 篩選列（共用元件 FilterBar）：會議種類 → 在做什麼 → 院會的有三讀／有表決＋時間。只列資料裡真的有的選項。
 * 參數：id、meets（要篩的會議，用來決定有哪些選項）、time（要不要時間篩選，預設 true）、
 *       urlsync（篩選條件同步到網址 ft／fk／fm，頁面上 a[data-keepfilter] 的連結也會帶上）
 */
$meets = $this->meets ?? [];
$id = $this->id ?? 'mt';
$types = [];
$kinds = [];
$has_marks = false;
foreach ($meets as $m) {
    $types[$m->type] = true;
    foreach ($m->kinds ?? [] as $k) {
        $kinds[$k][$m->type] = true;
    }
    if (SiteHelper::markKeys($m)) {
        $has_marks = true;
    }
}
// urlsync：篩選條件放在網址（ft 會議種類、fk 在做什麼、fm 院會三讀／表決，逗號分隔），翻頁（更早的會議）時帶著走。
// 網址指定的選項就算這一頁的會議裡沒有也要列出來，不然條件會被丟掉
$sync = !empty($this->urlsync);
$sel_t = ($sync and in_array($_GET['ft'] ?? '', MeetHelper::TYPE_ORDER, true)) ? $_GET['ft'] : '';
$sel_k = ($sync and $sel_t and in_array($_GET['fk'] ?? '', MeetHelper::KINDS, true)) ? $_GET['fk'] : '';
$sel_m = $sync ? array_values(array_intersect(explode(',', (string)($_GET['fm'] ?? '')), ['三讀', '表決'])) : [];
if ($sel_t) {
    $types[$sel_t] = true;
}
if ($sel_k) {
    $kinds[$sel_k][$sel_t] = true;
}
if ($sel_m) {
    $has_marks = true;
}
$types = array_values(array_filter(MeetHelper::TYPE_ORDER, fn($t) => isset($types[$t])));
$kind_rows = [];
foreach ($types as $t) {
    foreach (MeetHelper::KINDS as $k) {
        if (isset($kinds[$k][$t])) {
            $kind_rows[] = [$t, $k];
        }
    }
}
?>
<div class="filters" data-filter="<?= $this->escape($id) ?>"<?= $sync ? ' data-urlsync="1"' : '' ?>><span class="muted">會議種類</span>
  <span class="chiprow"><button type="button" class="chip btn" aria-pressed="<?= $sel_t ? 'false' : 'true' ?>" data-ft="">全部</button><?php if (count($types) > 1 or $sel_t) { foreach ($types as $t) { ?><button type="button" class="chip btn" aria-pressed="<?= $t === $sel_t ? 'true' : 'false' ?>" data-ft="<?= $this->escape($t) ?>"><?= $this->escape($t) ?></button><?php } } ?></span>
  <?php if ($kind_rows) { ?>
  <div class="filters kindrow" hidden style="width:100%;margin:0"><span class="muted kl">在做什麼</span><button type="button" class="chip btn" aria-pressed="<?= $sel_k ? 'false' : 'true' ?>" data-fk="">全部</button><?php foreach ($kind_rows as [$t, $k]) { ?><button type="button" class="chip btn" aria-pressed="<?= ($k === $sel_k and $t === $sel_t) ? 'true' : 'false' ?>" data-fk="<?= $this->escape($k) ?>" data-kt="<?= $this->escape($t) ?>"><?= $this->escape($k) ?></button><?php } ?></div>
  <?php } ?>
  <div class="filters frow" style="width:100%;margin:0">
    <?php if ($has_marks) { ?><span class="mrow"><span class="muted">院會</span><button type="button" class="chip btn" aria-pressed="<?= in_array('三讀', $sel_m) ? 'true' : 'false' ?>" data-fm="三讀">有三讀</button><button type="button" class="chip btn" aria-pressed="<?= in_array('表決', $sel_m) ? 'true' : 'false' ?>" data-fm="表決">有表決</button></span><?php } ?>
    <?php if ($this->time ?? true) { ?><label class="muted">時間 <select data-fd><option value="">不限</option><option value="3">最近 3 天</option><option value="7">最近 7 天</option><option value="30">最近 30 天</option><option value="90">最近 90 天</option></select></label><?php } ?>
  </div>
</div>
