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
// 提案人右邊放黨徽：立委依那一屆的黨籍，黨團依黨團名稱；機關提案不放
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
        return $this->escape($nm) . SiteHelper::partyIcon($party);
    }
    if (preg_match('#^(.+?)(立法院)?黨團$#u', $key, $m)) {
        $full = in_array($m[1], SiteHelper::PARTY_LOGO) ? $m[1] : (array_search($m[1], SiteHelper::PARTY_SHORT) ?: null);
        if ($full) {
            return $this->escape($who) . SiteHelper::partyIcon($full);
        }
    }
    return $this->escape($who);
};
// 卡片上方：提案一件一顆按鈕（第一提案人＋黨徽＋等 N 人 ↗），連到 LawTrace 的單一議案頁（條文對照）；
// 條文超過 10 條加「…等 X 條」
$info = function ($p) use ($person) {
    $html = '';
    if ($p['bills']) {
        $items = [];
        foreach ($p['bills'] as $no => $who) {
            $n = $p['signers'][$no] ?? null;
            $items[] = '<a class="chip btn pbill" href="https://lawtrace.tw/law/compare?source=bill:' . rawurlencode($no) . '" target="_blank" rel="noopener" title="在 LawTrace 看這件提案的條文對照">'
                . ($who !== '' ? $person($who, $p['term']) : '（提案人待補）') . ($n ? '等' . $n . '人' : '') . ' ↗</a>';
        }
        $html .= '<div class="props"><span class="muted small">提案</span>' . implode('', $items) . '</div>';
    }
    if ($a = $p['articles']) {
        // 條號滑過／點開：比對日期當時的現行條文，以及這張卡片上各提案怎麼改（static/js/articles.js，資料 /law/{id}/articles）
        // 三讀的卡片比三讀前一天的條文（修法前），審議中的比今天的現行條文
        $third = $p['kind'] === '三讀' && !empty($p['date']);
        $cmp = $third ? date('Y-m-d', strtotime($p['date'] . ' -1 day')) : date('Y-m-d');
        $arts = [];
        foreach (array_slice($a, 0, 10) as $t) {
            $k = ArticleHelper::key($t);
            $arts[] = $k ? '<button type="button" class="art" data-law="' . $this->escape($this->code) . '" data-k="' . $k . '">' . $this->escape($t) . '</button>' : $this->escape($t);
        }
        $html .= '<p class="small art-src" data-bills="' . $this->escape(implode(',', array_keys($p['bills']))) . '" data-date="' . $cmp . '"'
            . ' data-label="' . ($third ? '三讀前' : '目前') . '"' . ($third ? ' data-passed="' . $this->escape(substr($p['date'], 0, 10)) . '"' : '') . '><span class="muted">條文</span> ' . implode('、', $arts)
            . (count($a) > 10 ? '…等 ' . count($a) . ' 條' : '') . '</p>';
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
<script>window.LYMEET_LAW = <?= json_encode(['id' => $this->code, 'name' => $name], JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="/static/js/articles.js?v=<?= filemtime(MINI_ENGINE_ROOT . '/static/js/articles.js') ?>" defer></script>
<?= $this->partial('common/footer') ?>
