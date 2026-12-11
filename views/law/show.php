<?php
$name = $this->name;
$code = $this->code;
$procs = $this->processes;
$pm = $this->process_meets;
$lawtrace = 'https://lawtrace.tw/law/history/' . rawurlencode($code);

// 卡片標題：審議中的寫提案（前三位第一提案人＋件數），三讀的寫三讀日期（公布等後續請看 LawTrace）
$title = function ($p) {
    if ($p['kind'] === '三讀') {
        return SiteHelper::ymd($p['date']) . ' 三讀' . ($p['action'] ? '（' . $this->escape($p['action']) . '）' : '');
    }
    $names = array_values(array_unique(array_filter($p['bills'])));
    $n = count($p['bills']);
    return $this->escape(implode('、', array_slice($names, 0, 3))) . (count($names) > 3 ? '等 ' : ' ') . $n . ' 件提案';
};
// 右上角連到 LawTrace：三讀的連到那個版本，審議中的連到那一屆的審議進度
$lt = function ($p) use ($lawtrace, $code) {
    $v = $p['version_id'] ?: ($p['term'] ? "{$code}:{$p['term']}-progress" : null);
    return $v ? '<a class="linkish small lt" href="' . $lawtrace . '?version=' . rawurlencode($v) . '" target="_blank" rel="noopener">LawTrace ↗</a>' : '';
};
// 提案人右邊放黨徽：立委依那一屆的黨籍（連到立委頁），黨團依黨團名稱；機關提案不放
$partyOf = function ($term) {
    static $maps = [];
    if (!$term) {
        return [];
    }
    if (!isset($maps[$term])) {
        $maps[$term] = [];
        try {
            foreach (LegislatorHelper::listTerm($term) as $nm => $x) {
                $maps[$term][preg_replace('#[\s　]+#u', '', $nm)] = [$nm, $x['party']];
            }
        } catch (Exception $e) {
        }
    }
    return $maps[$term];
};
$person = function ($who, $term) use ($partyOf) {
    $key = preg_replace('#[\s　]+#u', '', $who);
    $map = $partyOf($term);
    if (isset($map[$key])) {
        [$nm, $party] = $map[$key];
        return '<span class="vname"><a class="linkish" href="/legislator/' . rawurlencode($nm) . '">' . $this->escape($nm) . '</a>' . SiteHelper::partyIcon($party) . '</span>';
    }
    if (preg_match('#^(.+?)(立法院)?黨團$#u', $key, $m)) {
        $full = in_array($m[1], SiteHelper::PARTY_LOGO) ? $m[1] : (array_search($m[1], SiteHelper::PARTY_SHORT) ?: null);
        if ($full) {
            return '<span class="vname">' . $this->escape($who) . SiteHelper::partyIcon($full) . '</span>';
        }
    }
    return $this->escape($who);
};
// 每件提案右邊一個書本圖示，連到 LawTrace 的單一議案頁（條文對照）
$book = '<svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><path d="M4 5.5A1.5 1.5 0 0 1 5.5 4H11v16H5.5A1.5 1.5 0 0 1 4 18.5zM13 4h5.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H13z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
$billLink = fn($no) => '<a class="billbook" href="https://lawtrace.tw/law/compare?source=bill:' . rawurlencode($no) . '" target="_blank" rel="noopener" title="在 LawTrace 看這件提案的條文對照" aria-label="在 LawTrace 看這件提案">' . $book . '</a>';
// 卡片上方：提案（全列，只留第一提案人）、條文（超過 10 條加「…等 X 條」）
$info = function ($p) use ($person, $billLink) {
    $html = '';
    if ($p['bills']) {
        $items = [];
        foreach ($p['bills'] as $no => $who) {
            $items[] = '<span class="pbill">' . ($who !== '' ? $person($who, $p['term']) : '（提案人待補）') . $billLink($no) . '</span>';
        }
        $html .= '<p class="small props"><span class="muted">提案</span> ' . implode('、', $items) . '</p>';
    }
    if ($a = $p['articles']) {
        $s = count($a) > 10 ? implode('、', array_slice($a, 0, 10)) . '…等 ' . count($a) . ' 條' : implode('、', $a);
        $html .= '<p class="small"><span class="muted">條文</span> ' . $this->escape($s) . '</p>';
    }
    return $html;
};
// 時間軸：審查會議 → 黨團協商 → 三讀會議，只列有會議的步驟，每一步列出會議
$render = function ($p) use ($pm) {
    $html = '<ol class="bsteps">';
    foreach (array_filter($p['stages']) as $stage => $ms) {
        $dates = array_values($ms);
        $range = SiteHelper::ymd($dates[0]) . (count($dates) > 1 && end($dates) !== $dates[0] ? '–<br>' . SiteHelper::ymd(end($dates)) : '');
        $links = [];
        foreach ($ms as $id => $date) {
            $label = LawHelper::meetLabel($id, $pm[$id] ?? null);
            $links[] = '<a class="linkish small" href="/meet/' . rawurlencode($id) . '">' . SiteHelper::ymd($date) . ' ' . $this->escape($label) . ' →</a>';
        }
        $html .= '<li><span class="bdate">' . $range . '</span><span class="bdot" aria-hidden="true"></span>'
            . '<div class="bbody"><b>' . $stage . '</b><div class="blinks">' . implode('', $links) . '</div></div></li>';
    }
    return $html . '</ol>';
};
?>
<?= $this->partial('common/header') ?>
<div class="stack">
   <div class="meethead"><span class="muted small">法律</span><h1><?= $this->escape($name) ?></h1>
     <div class="meta"><span>法律編號 <span class="mono"><?= $this->escape($code) ?></span></span></div>
     <div class="extlinks"><a class="act" href="<?= $lawtrace ?>" target="_blank" rel="noopener">條文對照與完整歷程：LawTrace ↗</a></div></div>

   <?php if ($procs) { ?>
   <section><div class="sechead"><h2>修法進度</h2></div>
    <div class="branches">
    <?php foreach ($procs as $p) { ?>
      <div class="branch"><div class="bhead"><b><?= $title($p) ?></b><?= $lt($p) ?></div><?= $info($p) ?><?= $render($p) ?></div>
    <?php } ?>
    </div></section>
   <?php } else { ?>
   <section><p class="muted">這部法目前沒有審查會議、黨團協商或三讀會議的紀錄。</p></section>
   <?php } ?>
</div>
<?= $this->partial('common/footer') ?>
