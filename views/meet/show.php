<?php
$m = $this->meet;
$g = $this->gazette;
$ai = $this->ai;
$isAI = ($this->view_mode === 'ai' and $ai);
$isGZ = (bool)$g;
$aiv = $this->ai_version ?? null;   // ?ver= 的 AI 逐字稿處理版本：借用公報版畫法，但不是公報
$aivNote = 'AI 依聲紋和上下文判斷的發言者，可能有誤';   // AI 版頭像一律只標「?」不放百分比：AI 修正版沒有逐段相似度（LLM 可能依上下文改說話者），AI 轉錄版也跟著一致，免得兩版看起來不同
// 段落目錄旁的版本標記：公報／AI轉錄（原始-N、逐支影片）／AI修正（終結版-N）
$verTag = $aiv ? (preg_match('#^終結版#u', $aiv->版本) ? 'AI修正' : (preg_match('#^原始#u', $aiv->版本) ? 'AI轉錄' : 'AI ' . $aiv->版本)) : ($isAI ? 'AI轉錄' : '公報');
$hasText = ($isAI or $isGZ);
// AI 版（轉錄、修正）頂部說明：兩版同一套寫法；沒有公報的會議（非委員會主辦的公聽會）不提公報出版
$aiBanner = ($verTag === 'AI修正' ? '此內容為 AI 轉錄並修正生成' : '此內容為 AI 轉錄生成') . '，'
    . (($m->type === '公聽會' and !$m->committees) ? '非正式紀錄，這類會議多半不刊登公報，' : '非正式公報內容，公報內容會在會後 20-30 日出版後更新至本站中，')
    . '引用相關內容請與原始 IVOD 比對確認';
$seg = MeetHelper::isSeg($m);
$this->body_class = 'meet-page';
$e = fn($s) => $this->escape($s);
// 影片裡播過的投影片（試作，ly.govapi.tw 的 IVOD 畫面分析）：完整版影片的開始時間，換算投影片出現的時鐘時間
$fullStart = [];
foreach ($this->fulls as $f) { $fullStart[intval($f->IVOD_ID)] = $f->開始時間 ?? null; }
$slideFig = function ($sl, $ivod) use ($e, $fullStart) {
    $clock = SiteHelper::clockAt($fullStart[$ivod] ?? null, $sl['from']) ?? SiteHelper::fmtSec($sl['from']);
    // 逐字稿裡只放縮圖，點了用公報附圖的放大檢視（common.js，←→ 可切換這頁所有投影片）
    $tw = 240; $th = ($sl['width'] and $sl['height']) ? intval(round($sl['height'] * $tw / $sl['width'])) : 135;
    return '<figure class="vslide"><a class="gzimg vslideimg" href="' . $e($sl['url']) . '" target="_blank" rel="noopener" data-cap="' . $e($clock . ' 會議中播放的投影片') . '" title="放大看投影片"><img loading="lazy" src="' . $e($sl['thumb']) . '" width="' . $tw . '" height="' . $th . '" alt="會議中播放的投影片（' . $e($clock) . '）"></a>'
        . '<figcaption class="muted small"><span class="mono">' . $e($clock) . '</span> 會議中播放的投影片<button type="button" class="bplay" data-play="' . intval($sl['from']) . '" data-ivod="' . intval($ivod) . '" data-label="投影片" aria-label="從這張投影片播放影片" title="從這張投影片播放影片">▶</button></figcaption></figure>';
};
// 影片裡的議場表決螢幕（院會記名表決的計票畫面，ly.govapi.tw 的 IVOD 畫面分析）：公報版放進對應的表決結果卡片，
// AI 修正版（還沒有公報）依影片秒數插一張只有票數和畫面的表決卡片
$vidVotes = [];
$videoVotes = function ($ivod) use (&$vidVotes) {
    return $vidVotes[$ivod] ??= MeetHelper::ivodVotes($ivod);
};
$voteRow = function ($sv, $ivod) use ($fullStart) {
    $clock = SiteHelper::clockAt($fullStart[$ivod] ?? null, $sv['to']) ?? SiteHelper::fmtSec($sv['to']);
    return '<div class="speech rec vrow" data-t="' . intval($sv['from']) . '" data-ivod="' . intval($ivod) . '" data-est="0"><div class="who"><span class="vlabel">表決結果</span>'
        . '<div class="btime mono" title="影片 ' . SiteHelper::fmtSec($sv['from']) . '">' . (SiteHelper::clockAt($fullStart[$ivod] ?? null, $sv['from']) ?? SiteHelper::fmtSec($sv['from']))
        . '<button type="button" class="bplay" data-play="' . intval($sv['from']) . '" data-ivod="' . intval($ivod) . '" data-label="表決" aria-label="從這裡播放影片" title="從這裡播放影片">▶</button></div></div>'
        . '<div class="tx">' . SiteHelper::videoVoteBlock($sv, $ivod, $clock) . '</div></div>';
};
// 公報的一次表決 → 影片裡同一次的表決螢幕：票數一樣、時間差 5 分鐘內最近的那一筆
$matchVideoVote = function ($vote) use ($fullStart, $videoVotes) {
    $ts = SiteHelper::rocTime($vote->表決時間 ?? '');
    $r = $vote->表決結果 ?? null;
    if (!$ts or !$r) return null;
    $best = null;
    foreach ($fullStart as $ivod => $start) {
        $st = $start ? strtotime($start) : false;
        if (!$st or abs($st - $ts) > 86400) continue;
        foreach ($videoVotes($ivod) as $sv) {
            if ($sv['贊成'] !== intval($r->贊成人數 ?? -1) or $sv['反對'] !== intval($r->反對人數 ?? -1) or $sv['棄權'] !== intval($r->棄權人數 ?? -1)) continue;
            $d = abs($st + $sv['to'] - $ts);
            if ($d <= 300 and (!$best or $d < $best[0])) $best = [$d, $sv, $ivod];
        }
    }
    return $best ? SiteHelper::voteScreens($best[1], $best[2], SiteHelper::clockAt($fullStart[$best[2]], $best[1]['to'])) : '';
};

// 影片：全部用 Full；Clip 只拿「委員名稱＋起訖時間」當時間軸的標籤
$videos = [];
foreach ($this->fulls as $f) {
    $videos[] = [
        'id' => intval($f->IVOD_ID), 'url' => $f->video_url ?? null, 'ivod_url' => $f->IVOD_URL ?? null,
        'start' => $f->開始時間 ?? null, 'end' => $f->結束時間 ?? null, 'duration' => MeetHelper::toSeconds($f->影片長度 ?? 0),
        'date' => substr($f->開始時間 ?? '', 0, 10),
    ];
}
$vstart = array_column($videos, 'start', 'id');
$clipData = [];
foreach ($this->clips as $c) {
    $name = str_replace(' ', '', $c->委員名稱 ?? '');
    if ($name === '' or $name === '完整會議' or empty($c->開始時間)) {
        continue;
    }
    // 對到哪支 Full：開始時間落在哪支影片的區間
    $vid = null;
    foreach ($videos as $v) {
        if ($v['start'] and $c->開始時間 >= $v['start'] and (!$v['end'] or $c->開始時間 <= $v['end'])) {
            $vid = $v;
            break;
        }
    }
    $clipData[] = ['name' => $name, 'start' => $c->開始時間, 'end' => $c->結束時間 ?? null, 'ivod' => $vid['id'] ?? null, 'offset' => $vid ? max(0, strtotime($c->開始時間) - strtotime($vid['start'])) : null, 'offsetEnd' => ($vid and !empty($c->結束時間)) ? max(0, strtotime($c->結束時間) - strtotime($vid['start'])) : null];
}
// 質詢片段的開始秒數不會剛好是 AI 段落的開始秒數：對到當下正在講（或緊接在後）的那一段
if ($ai and $this->ai_ivod) {
    foreach ($clipData as $i => $c) {
        if (is_null($c['offset']) or $c['ivod'] !== intval($this->ai_ivod->IVOD_ID)) {
            continue;
        }
        foreach ($ai['blocks'] as $b) {
            if ($b['name'] === $c['name'] and $b['start'] >= $c['offset'] - 30 and $b['start'] <= $c['offset'] + 90) {
                $clipData[$i]['anchor'] = $b['anchor'];
                break;
            }
        }
        if (!isset($clipData[$i]['anchor'])) {
            foreach ($ai['blocks'] as $b) {
                if ($b['end'] > $c['offset']) {
                    $clipData[$i]['anchor'] = $b['anchor'];
                    break;
                }
            }
        }
    }
}
$hasVid = count($videos) > 0;

// 公報卷期、頁碼
$vols = [];
foreach ($this->pdfs as $p) {
    if ($p['gazette_id']) {
        $vols[preg_replace('#\d+冊$#u', '', MeetHelper::gazetteVol($p['gazette_id']))] = true;
    }
}
$pages = $g['pages'] ?? null;
$gzVol = $pages && $pages['gazette_id'] ? MeetHelper::gazetteVol($pages['gazette_id']) : (array_key_first($vols) ?: '');
$pdfP = $this->pdfs[0] ?? null;
foreach ($this->pdfs as $p) {
    if ($g and $p['agenda_id'] === $g['doc_id']) {
        $pdfP = $p;
    }
}
// 公報連結先開本站的公報閱讀器，要原始 PDF 再從閱讀器下載
$pdf = $pdfP ? MeetHelper::readerUrl($pdfP['gazette_id'], $pdfP['page_start'], $pdfP['url']) : null;
$pageText = ($pages and $pages['from']) ? ($pages['from'] . '–' . ($pages['to'] ?: $pages['from'])) : '';
// 整場一頁（同一場會議的所有公報文件接在一起顯示）
$wholeMeet = ($isGZ && !empty($g['single']));

// 黨籍（那場會議所屬屆的黨籍）
$parties = [];
$photos = [];
$legCanon = [];
try {
    foreach (LegislatorHelper::listTerm($m->term ?: MeetHelper::defaultTerm()) as $nm => $p) {
        $parties[$nm] = $p['party'];
        $photos[$nm] = $p['photo'];
        // 族名分隔寫法不一（AI 逐字稿「伍麗華Saidhai Tahovecahe」、委員資料「伍麗華Saidhai‧Tahovecahe」）：對回委員資料的姓名
        $legCanon[TranscriptHelper::legKey($nm)] = $nm;
        $parties[TranscriptHelper::legKey($nm)] = $p['party'];
    }
} catch (Exception $ex) {
}

$ivodLive = $m->ivod_links[0] ?? 'https://ivod.ly.gov.tw/';
$noGz = ($m->type === '公聽會' and !$m->committees);
$lyzer = null;
if ($isGZ and !$aiv and in_array($m->type, ['委員會', '公聽會']) and $g['doc_id']) {   // AI 版的文件編號（ASR_…）不是公報，LYZER 沒有
    $lyzer = 'https://lyzer.tw/gazettes/' . rawurlencode($g['doc_id']) . '/';
}
$bills = $this->bills;
// LawTrace 法案比較：委員會審查的會議，每部被審的法律一個連結（source=meet:{會議代碼}:{法律編號}）
$lawtrace = [];
if (in_array($m->type, ['委員會', '聯席會議'])) {
    foreach ((array)$bills as $b) {
        foreach ((array)($b->法律編號 ?? []) as $li => $lc) {
            $lawtrace[$lc] ??= ['name' => ((array)($b->{'法律編號:str'} ?? []))[$li] ?? $lc, 'url' => 'https://lawtrace.tw/law/compare?source=meet:' . rawurlencode($m->id) . ':' . rawurlencode($lc)];
        }
    }
}
// 公報會議紀錄開頭（時間、地點、議程、與會人員）：已搬到上方會議資訊，逐字稿就不再顯示這些文件的「標題」區塊
$day = $this->day;
// 這天的議事網連結和事由（多天會議每天不同）
$dayInfo = $m->by_day[$day ?: $m->date] ?? [];
$ppgUrl = $dayInfo['ppg_url'] ?? $m->ppg_url;
if ($day and ($dayInfo['subject'] ?? '') !== '') {
    $m->subject = $dayInfo['subject'];
}
$gh = array_values(array_filter($m->gheader ?? [], fn($h) => !$day or ($h->日期 ?? '') === $day));
// 這天的主席（公報寫「鍾委員佳濱」，拆成姓名）；沒有公報開頭就用會議資料的主席
$dayChair = $m->chair;
if ($gh and preg_match('#^(\p{Han})(?:委員|院長|副院長)(\p{Han}{1,3})$#u', preg_replace('#\s#u', '', (string)($gh[0]->主席 ?? '')), $cm)) {
    $dayChair = $cm[1] . $cm[2];
}
// 院會 AI 稿：聲音比對出來這天主持過的人（院長、副院長）
$aiChairs = (!$dayChair and $this->ai_chairs) ? $this->ai_chairs : [];
$chairLink = fn($c) => '<a class="linkish" href="' . (isset($parties[$c]) ? '/legislator/' . rawurlencode($c) : '/search?q=' . rawurlencode($c)) . '">' . $e($c) . '</a>';
$ghDocs = array_flip(array_map(fn($h) => $h->文件編號 ?? '', $gh));
$ghPeople = array_sum(array_map(fn($h) => count((array)($h->與會人員 ?? [])), $gh));
$minfo = array_filter([$gh ? '時間地點' : '', $m->subject ? '事由' : '', array_filter($gh, fn($h) => !empty($h->議程)) ? '議程' : '', $ghPeople ? '與會人員' : '', $bills ? '議案' : '', $m->docs ? '文件' : '', ($isGZ and ($gzVol or $pdf)) ? '公報' : '']);
?>
<?= $this->partial('common/header') ?>
<div class="stack">
<div class="meethead mband <?= ($isAI or $aiv) ? 'ai' : 'gz' ?>">
  <div class="row"><?= SiteHelper::statusTag($m) ?><?= SiteHelper::kind($m) ?></div>
  <h1><?= $e($m->title) ?></h1>
  <?php $shownVers = MeetHelper::displayAiVersions((array)$this->ai_versions); if ($this->debug and ($shownVers or $this->has_docs)) { $vq = fn($p) => '/meet/' . rawurlencode($m->id) . '?' . http_build_query(array_filter(['date' => $day] + $p)); ?><nav class="daytabs verstabs" aria-label="逐字稿版本（debug）"><span class="muted small">版本（debug）：</span>
    <?php if ($this->has_docs) { ?><a class="chip btn <?= (!$aiv and !$isAI) ? 'on' : '' ?>" aria-pressed="<?= (!$aiv and !$isAI) ? 'true' : 'false' ?>" href="<?= $e($vq(['view' => 'gazette'])) ?>" title="立法院公報（最終確認版）">公報</a><?php } ?>
    <?php foreach ($shownVers as $label => $vv) { $vn = $vv->版本; $on = ($aiv and $aiv->版本 === $vn); ?><a class="chip btn <?= $on ? 'on' : '' ?>" aria-pressed="<?= $on ? 'true' : 'false' ?>" href="<?= $e($vq(['ver' => $vn])) ?>" title="<?= $e($vn . '：' . ($vv->版本說明 ?? '') . '｜逐字稿 ' . intval($vv->逐字稿段數 ?? 0) . ' 段、段落 ' . intval($vv->段落數 ?? 0) . ' 個') ?>"><?= $e($label) ?></a><?php } ?>
    <?php if ($aiv and !isset(array_flip(array_map(fn($v) => $v->版本, $shownVers))[$aiv->版本])) { ?><span class="chip btn on" title="<?= $e($aiv->版本說明 ?? '') ?>">AI <?= $e($aiv->版本) ?></span><?php } ?>
  </nav><?php } ?>
  <?php if ($isGZ and $gzVol) { ?><div class="bigline"><span class="small">公報</span><span class="bignum"><?= $e($gzVol) ?></span><?php if ($wholeMeet and count($g['docs']) > 1) { ?><span class="small muted">共 <?= count($g['docs']) ?> 份文件</span><?php } elseif ($pageText) { ?><span class="small muted">這份文件第 <?= $e($pageText) ?> 頁</span><?php } ?></div>
  <?php } ?>
  <?php if ($day) { ?><nav class="daytabs" aria-label="會議日期"><?php foreach ($m->dates as $i => $d) { ?><?php $nh = in_array($d, $m->not_held, true); ?><a class="chip btn <?= $d === $day ? 'on' : '' ?><?= $nh ? ' nothold' : '' ?>" aria-pressed="<?= $d === $day ? 'true' : 'false' ?>" href="/meet/<?= rawurlencode($m->id) ?>?date=<?= $e($d) ?>"<?= $nh ? ' title="提早散會，這天沒有開會"' : '' ?>><?= SiteHelper::fmtFull($d) ?><?= $nh ? '<span class="small">（未開會）</span>' : '' ?></a><?php } ?></nav>
  <div class="meta"><?php if ($dayChair) { ?><span>主席：<?= $chairLink($dayChair) ?></span><?php } elseif ($aiChairs) { ?><span>主席：<?= implode('、', array_map($chairLink, $aiChairs)) ?><span class="muted small">（AI 聲音比對）</span></span><?php } ?></div>
  <?php } else { ?><div class="meta"><span><?= implode('、', array_map(fn($d) => SiteHelper::fmtFull($d) . (in_array($d, $m->not_held, true) ? '（未開會）' : ''), $m->dates)) ?></span><?php if ($dayChair) { ?><span>主席：<?= $chairLink($dayChair) ?></span><?php } elseif ($aiChairs) { ?><span>主席：<?= implode('、', array_map($chairLink, $aiChairs)) ?><span class="muted small">（AI 聲音比對）</span></span><?php } ?></div><?php } ?>
  <button type="button" class="minfobtn" data-act="minfo" aria-expanded="false"><span>會議資訊：<?= $e(implode('、', $minfo)) ?></span><span class="mi-o">展開 ▾</span><span class="mi-c">收起 ▴</span></button>
  <div class="ctx">
    <?php if ($gh) { $multi = count($gh) > 1; ?><div class="gzhead"><?php foreach ($gh as $h) {
      $when = trim(preg_replace('#^中華民國\s*#u', '', (string)($h->時間 ?? '')));
      $where = trim(preg_replace('#^本院#u', '', (string)($h->地點 ?? '')));
      $groups = [];
      foreach ((array)($h->與會人員 ?? []) as $p) { $groups[$p->分組 ?? '與會人員'][] = $p; }
    ?><div class="gzday">
      <?php if ($when or $where) { ?><div class="gzline"><?php if ($when) { ?><span><?= $e($when) ?></span><?php } ?><?php if ($where) { ?><span class="muted"><?= $e($where) ?></span><?php } ?></div><?php } ?>
      <?php if (!empty($h->議程)) { ?><details class="reason"><summary>議程<?= $multi && $h->日期 ? '（' . $e(SiteHelper::mmdd($h->日期)) . '）' : '' ?></summary><div style="margin-top:6px;white-space:pre-wrap"><?= $e($h->議程) ?></div></details><?php } ?>
      <?php $tg = (string)($h->討論題綱 ?? $h->討論提綱 ?? ''); $tgNorm = fn($x) => preg_replace('#^討論[題提]綱|[\s\p{P}]#u', '', (string)$x);
        // 公聽會的會議事由通常就是討論題綱，重複的就只留下方的「會議事由」
        if ($tg !== '' and !($m->subject and (str_contains($tgNorm($m->subject), $tgNorm($tg)) or str_contains($tgNorm($tg), $tgNorm($m->subject))))) { ?><details class="reason"><summary>討論題綱</summary><div style="margin-top:6px;white-space:pre-wrap"><?= $e($h->討論題綱 ?? $h->討論提綱) ?></div></details><?php } ?>
      <?php if (!empty($h->協商主題)) { ?><details class="reason" open><summary>協商主題</summary><div style="margin-top:6px;white-space:pre-wrap"><?= $e($h->協商主題) ?></div></details><?php } ?>
      <?php foreach ($groups as $gname => $ppl) { ?><details class="bills ppl"><summary><?= $e($gname) ?>（<?= $multi && $h->日期 ? $e(SiteHelper::mmdd($h->日期)) . '，' : '' ?><?= count($ppl) ?> 人）</summary><ul><?php foreach ($ppl as $p) { ?><li><?php if (!empty($p->姓名)) { ?><b><?= $e($p->姓名) ?></b> <?= $e($p->職稱 ?? '') ?><?php if (!empty($p->機關)) { ?><span class="muted"> · <?= $e($p->機關) ?></span><?php } ?><?php if (!empty($p->備註)) { ?><span class="muted small">（<?= $e($p->備註) ?>）</span><?php } ?><?php } else { ?><?= $e($p->原文 ?? '') ?><?php } ?></li><?php } ?></ul></details><?php } ?>
    </div><?php } ?></div><?php } ?>
    <?php if ($m->subject) { ?><details class="reason" open><summary>會議事由：</summary><div style="margin-top:6px;white-space:pre-wrap"><?= $e($m->subject) ?></div></details><?php } ?>
    <?php if ($m->docs) { ?><details class="bills docs"><summary>會議文件（<?= count($m->docs) ?> 份）</summary><ul><?php foreach ($m->docs as $d) { ?><li><a href="<?= $e($d['url']) ?>" target="_blank" rel="noopener"><?= $e($d['title']) ?> ↗</a><span class="ft"><?= $e($d['type']) ?></span></li><?php } ?></ul><p class="muted small" style="margin-top:8px">由立法院議事網提供，例如部會的書面報告。目前只能搜尋文件標題。</p></details><?php } ?>
    <?php if ($bills) { ?><details class="bills"><summary><?= Glossary::term('議案') ?>（<?= count($bills) ?>）：</summary><ul>
      <?php foreach (array_slice($bills, 0, 40) as $b) { $title = $b->議案名稱 ?? ($b->標題 ?? ''); ?>
      <li><?= $e($title) ?>
        <?php $st = LawHelper::billSteps($b); $i = -1; foreach ($st as $j => $s) { if ($s['id'] === $m->id) { $i = $j; } } ?>
        <?php if ($i >= 0) { $nx = $st[$i + 1] ?? null; ?><div class="nextstep"><?php if (!$nx) { ?><?= $st[$i]['l'] === '院會三讀' ? '這案在這場三讀，流程結束' : '同一案的下一步：尚未排定' ?><?php } elseif ($nx['l'] === '委員會審查') { ?>同一案的下一步：委員會審查（<?= $e($nx['committee']) ?><?= $nx['id'] ? '，<a class="linkish small" href="/meet/' . rawurlencode($nx['id']) . '">' . SiteHelper::mmdd($nx['date']) . ' →</a>' : '，哪一場待資料' ?>）<?php } else { ?>同一案的下一步：<?= $e($nx['l']) ?> <?php if ($nx['id']) { ?><a class="linkish small" href="/meet/<?= rawurlencode($nx['id']) ?>"><?= SiteHelper::mmdd($nx['date']) ?> →</a><?php } ?><?php } ?></div><?php } ?>
        <?php foreach (array_slice((array)($b->法律編號 ?? []), 0, 3) as $li => $lc) { $ln = ((array)($b->{'法律編號:str'} ?? []))[$li] ?? $lc; ?> <a class="linkish small" href="/law/<?= rawurlencode($lc) ?>">→ <?= $e($ln) ?>在其他會議的討論</a><?php } ?>
      </li>
      <?php } ?>
    </ul></details><?php } ?>
  </div>
  <?php if ($aiv) { $st = (array)($aiv->處理統計 ?? []); ?><div class="banner ai"><span><?= $e($aiBanner) ?></span><?php if ($st and $this->debug) { ?><details class="small"><summary>處理統計</summary><?= $e(implode('、', array_map(fn($k, $v) => "{$k} {$v}", array_keys($st), array_values($st)))) ?></details><?php } ?></div><?php } ?>
  <?php if ($isAI) { ?><div class="banner ai"><span><?= $e($aiBanner) ?></span></div>
  <?php } ?>
  <?php $offIvod = $m->ivod_links[0] ?? null; if ($ppgUrl or ($isGZ and $pdf) or $offIvod or $lyzer or $lawtrace) { ?><div class="banner gz srcs">
    <div class="srcgrp"><span class="muted small">立法院官方來源：</span><?php if ($ppgUrl) { ?><a href="<?= $e($ppgUrl) ?>" target="_blank" rel="noopener">議事網 ↗</a><?php } ?><?php if ($isGZ and $pdf and count($this->pdfs) > 1) {
      // 每個章節一個 PDF：列出卷期冊、頁碼、章節名稱；會議名稱、日期只有各章節不同時才列
      $multiName = count(array_unique(array_column($this->pdfs, 'meet_name'))) > 1;
      $multiDate = count(array_unique(array_column($this->pdfs, 'date'))) > 1;
    ?><details class="gzpdfs"><summary>公報（<?= count($this->pdfs) ?> 份）</summary><ol>
      <?php foreach ($this->pdfs as $p) { $pg = $p['page_start'] ? ('第 ' . $p['page_start'] . ($p['page_end'] && $p['page_end'] != $p['page_start'] ? '–' . $p['page_end'] : '') . ' 頁') : ''; ?>
      <li><a href="<?= $e(MeetHelper::readerUrl($p['gazette_id'], $p['page_start'], $p['url'])) ?>" target="_blank" rel="noopener"><?php $gn = MeetHelper::gazetteSectionName($p['content']) ?: '公報'; ?><span class="gn" title="<?= $e($gn) ?>"><?= $e(mb_strlen($gn) > 50 ? mb_substr($gn, 0, 50) . '…' : $gn) ?></span><span class="gm muted"><?= implode(' · ', array_filter([$multiName ? $e($p['meet_name']) : '', ($multiDate and $p['date']) ? SiteHelper::fmtFull(substr($p['date'], 0, 10)) : '', $p['gazette_id'] ? $e(MeetHelper::gazetteVol($p['gazette_id'])) : '', $e($pg)])) ?> ↗</span></a></li>
      <?php } ?>
    </ol></details><?php } elseif ($isGZ and $pdf) { ?><a href="<?= $e($pdf) ?>" target="_blank" rel="noopener">公報 ↗</a><?php } ?><?php if ($offIvod) { ?><a href="<?= $e($offIvod) ?>" target="_blank" rel="noopener">IVOD ↗</a><?php } ?></div>
    <?php if ($lyzer or $lawtrace) { ?><div class="srcgrp ext"><span class="muted small">民間參考連結：</span><?php if ($lyzer) { ?><a href="<?= $e($lyzer) ?>" target="_blank" rel="noopener">AI 摘要（LYZER）↗</a><?php } ?><?php foreach ($lawtrace as $lt) { ?><a href="<?= $e($lt['url']) ?>" target="_blank" rel="noopener" title="在 LawTrace 比較這場審查的<?= $e($lt['name']) ?>各版本條文"><?= count($lawtrace) > 1 ? $e($lt['name']) . '條文比較' : '條文比較' ?>（LawTrace）↗</a><?php } ?></div><?php } ?>
  </div><?php } ?>
  <?php if ($isAI and $noGz) { ?><div class="simbanner"><b>這類會議多半沒有公報</b>　非委員會主辦的公聽會幾乎都不刊登公報，這場會一直是 AI 轉錄稿，不能引用，只能分享連結。</div><?php } ?>
  <?php if ($this->from_ai and $isGZ) { ?><div class="banner ai landing"><span class="lbl">這個連結分享時還是 AI 轉錄稿</span><span>這段現在已換成公報正式紀錄，文字可能不同。請按時間旁的 ▶ 聽原音核對。</span></div><?php } ?>
</div>

<?php if ($m->status === 'novideo') { ?>
<div class="empty"><h3>沒有影片，無法轉錄</h3><p class="muted">到<a href="https://ivod.ly.gov.tw/" target="_blank" rel="noopener">IVOD ↗</a>或<a href="https://ppg.ly.gov.tw/" target="_blank" rel="noopener">議事暨公報資訊網 ↗</a>查詢</p></div>

<?php } elseif (!$hasText and $nhMsg = MeetHelper::notHeldMessage($m, $day)) { ?>
<div class="empty"><h3><?= $e($nhMsg['title']) ?></h3><p class="muted"><?= $e($nhMsg['note']) ?>。</p></div>

<?php } elseif (!$hasText) { ?>
  <?php if ($m->status === 'processing' and $m->is_live) { ?><div class="livecta"><a href="<?= $e($ivodLive) ?>" target="_blank" rel="noopener"><span class="dot" aria-hidden="true"></span>到立法院 IVOD 看直播 ↗</a></div><?php } ?>
  <?php if ($day and !$hasVid and $day < date('Y-m-d')) { ?>
  <div class="empty"><h3>沒有影片，無法轉錄</h3><p class="muted">到<a href="https://ivod.ly.gov.tw/" target="_blank" rel="noopener">IVOD ↗</a>或<a href="https://ppg.ly.gov.tw/" target="_blank" rel="noopener">議事暨公報資訊網 ↗</a>查詢</p></div>
  <?php } elseif ($m->status === 'scheduled') { ?>
  <div class="empty"><h3>會議還沒開始</h3><p class="muted">會後提供 AI 轉錄稿。</p></div>
  <?php } elseif ($m->status === 'processing') { ?>
  <div class="empty"><h3>尚無 AI 轉錄的會議記錄</h3><p class="muted">尚無 AI 轉錄會議紀錄，可能是會議尚未開完，或是本會議無直播</p></div>
  <?php } else { ?>
  <div class="empty"><h3>目前無法產生會議紀錄，處理中</h3></div>
  <?php } ?>
  <?php if ($hasVid) { ?><div class="livecta"><a href="<?= $e($videos[0]['ivod_url'] ?: $ivodLive) ?>" target="_blank" rel="noopener">在 IVOD 看整場影片 ↗</a></div><?php } ?>

<?php } else { ?>
<?php
// ===== 有逐字稿：段落目錄、議程時間軸、逐字稿、影片 =====
$units = $isGZ ? $g['units'] : [];
// 預算審查會議：每個段落屬於哪個機關（依主席宣告的機關分組，跟段落目錄同一套），給 budget.js 判斷「第2目」是哪個機關的
$orgOf = [];
if ($units and ($m->segmenter ?? '') === '委員會預算審查') {
    foreach ($units as $u) { $org = ''; foreach ($u['items'] as $it) { if ($it['kind'] === 'group') { $org = SectionHelper::name($it['label']); } if ($org !== '' and !empty($it['anchor'])) { $orgOf[$it['anchor']] = $org; } } }
}
if ($units) {
    // 議程時間軸：每個單元的寬度照實際時間（影片開始時間＋段落秒數換成時刻）。
    // 單元長度＝到下一個單元開始；跨天或最後一個單元算到自己最後一段＋影片結束；沒有時間的單元給一小格
    $vend = [];
    foreach ($videos as $v) {
        $vend[$v['id']] = $v['end'] ? strtotime($v['end']) : ($v['start'] ? strtotime($v['start']) + $v['duration'] : null);
    }
    // 每段發言的時間（比單元項目的時間細）依所在單元收集；單元項目自己的時間當備用
    $uclock = [];
    $addClock = function ($no, $start, $ivod) use (&$uclock, $vstart) {
        if (is_null($start) or empty($vstart[intval($ivod)])) {
            return;
        }
        $c = strtotime($vstart[intval($ivod)]) + $start;
        $uclock[$no][] = [$c, intval($ivod)];
    };
    $curNo = null;
    foreach ($g['blocks'] as $b) {
        foreach ($g['starts'][$b->發言編號] ?? [] as $stt) {
            $curNo = $stt['unit']['no'];
        }
        $t = $g['times'][$b->發言編號] ?? null;
        if (!is_null($curNo) and $t) {
            $addClock($curNo, $t['start'], $t['ivod']);
        }
    }
    // 單元長度＝它各段發言時刻相鄰間隔的加總（單一間隔最多算 30 分鐘，跨夜、休會的空檔不算），再加到下一個單元開始的那一小段
    $CAP = 1800;
    $atl = [];
    foreach ($units as $u) {
        if (empty($uclock[$u['no']])) {
            foreach ($u['items'] as $it) {
                $addClock($u['no'], $it['start'], $it['ivod']);
            }
        }
        $cs = array_column($uclock[$u['no']] ?? [], 0);
        sort($cs);
        $atl[] = ['u' => $u, 'cs' => $cs, 't0' => $cs[0] ?? null, 't1' => $cs ? end($cs) : null, 'end' => null, 'dur' => null];
    }
    foreach ($atl as $i => $x) {
        if (!$x['cs']) {
            continue;
        }
        $d = 0;
        for ($k = 1; $k < count($x['cs']); $k ++) {
            $d += min($CAP, $x['cs'][$k] - $x['cs'][$k - 1]);
        }
        $next = null;
        for ($j = $i + 1; $j < count($atl); $j ++) {
            if (!is_null($atl[$j]['t0'])) { $next = $atl[$j]['t0']; break; }
        }
        $tail = ($next and $next > $x['t1']) ? min($CAP, $next - $x['t1']) : 300;
        $atl[$i]['end'] = $x['t1'] + $tail;
        $atl[$i]['dur'] = max(60, $d + $tail);
    }
    // 排在最前面、沒有時間的單元（報告事項、機關報告常對不到影片）：從影片開始到第一個有時間的單元，平分
    $known = array_keys(array_filter($atl, fn($x) => !is_null($x['t0'])));
    if ($known and $known[0] > 0) {
        $f = $known[0];
        $vs = null;
        foreach ($uclock[$atl[$f]['u']['no']] ?? [] as [$c, $ivod]) {
            if ($c === $atl[$f]['t0']) { $vs = $vstart[$ivod] ?? null; break; }
        }
        $gap = $vs ? $atl[$f]['t0'] - strtotime($vs) : 0;
        if ($gap > 0 and $gap <= 3 * 3600) {
            for ($i = 0; $i < $f; $i ++) {
                $atl[$i]['t0'] = intval(strtotime($vs) + $gap / $f * $i);
                $atl[$i]['end'] = intval(strtotime($vs) + $gap / $f * ($i + 1));
                $atl[$i]['dur'] = max(60, $gap / $f);
            }
        }
    }
    $durs = array_filter(array_column($atl, 'dur'));
    $small = $durs ? max(60, array_sum($durs) * 0.03) : 1;
    $tsAll = array_filter(array_column($atl, 't0'));
    $endAll = array_filter(array_column($atl, 'end'));
    $multiDay = ($tsAll and $endAll and date('Ymd', min($tsAll)) !== date('Ymd', max($endAll)));
    $clk = fn($t) => date($multiDay ? 'n/j H:i' : 'H:i', $t);
    $atlRange = ($tsAll and $endAll) ? $clk(min($tsAll)) . '–' . $clk(max($endAll)) : '';
}
?>
<?php if ($units) { ?>
<div class="atl" aria-label="議程時間軸" data-atl><div class="wrap gutter">
<div class="ahead"><span class="ak">議程</span><span class="acur" aria-live="polite"></span><?php if ($aiv or $isAI) { ?><span class="aiwarn-s" title="<?= $verTag === 'AI修正' ? '此內容為 AI 轉錄並修正生成' : '此內容為 AI 轉錄生成' ?>，非正式公報內容，公報內容會在會後 20-30 日出版後更新至本站中，引用相關內容請與原始 IVOD 比對確認">公報未出版，此為 AI 轉錄生成內容，引用前請觀看 IVOD 確認</span><?php } ?><?php if ($atlRange) { ?><span class="ax"><?= $e($atlRange) ?></span><?php } ?></div>
<div class="bars">
<?php foreach ($atl as $i => $x) { $u = $x['u']; $w = $x['dur'] ?? $small; $first = null; $anchors = []; foreach ($u['items'] as $it) { if ($it['href'] and !$first) { $first = $it['href']; } if ($it['here'] and $it['anchor']) { $anchors[] = $it['anchor']; } } ?>
  <a class="aseg" style="flex:<?= round($w) ?> 1 0" href="<?= $e($first ?: '#unit-' . $u['no']) ?>" title="<?= $e(SectionHelper::unitTitle($u['label']) . (($x['t0'] and $x['end']) ? '（' . $clk($x['t0']) . '–' . $clk($x['end']) . '）' : '')) ?>" data-label="<?= $e(SectionHelper::unitTitle($u['label'])) ?>" data-anchors="<?= $e(implode(' ', $anchors)) ?>"><span class="lb"><?= $e(SectionHelper::unitTitle($u['label'])) ?></span><span class="fill" aria-hidden="true"><span class="lb"><?= $e(SectionHelper::unitTitle($u['label'])) ?></span></span></a>
<?php } ?>
</div></div></div>
<?php } ?>

<div class="meetgrid <?= $hasVid ? 'hasvid' : '' ?>"<?= ($isGZ and !empty($g['jump_doc'])) ? ' data-jump-doc="doc-' . $e($g['jump_doc']) . '"' : '' ?>>
  <button type="button" class="tocbtn" data-act="mtoc">段落目錄 <span class="vertag <?= $verTag === '公報' ? 'gz' : 'ai' ?>"><?= $e($verTag) ?></span> ☰</button>
  <aside class="toc" aria-label="段落目錄"><div class="tochead"><h3>段落目錄 <span class="vertag <?= $verTag === '公報' ? 'gz' : 'ai' ?>" title="目前顯示的逐字稿版本"><?= $e($verTag) ?></span></h3><button type="button" class="linkish tocx" data-act="mtoc">關閉 ✕</button></div>
  <?php if ($isGZ and $units) { ?>
    <?php if (($m->segmenter ?? '') === '委員會預算審查') { $orgs = []; foreach ($units as $u) { foreach ($u['items'] as $it) { if ($it['kind'] === 'group') { $orgs[SectionHelper::name($it['label'])] = true; } } } if (count($orgs) > 1) { ?>
    <div class="tocorg"><label class="muted small">機關 <select data-tocorg><option value="">全部</option><?php foreach (array_keys($orgs) as $o) { ?><option value="<?= $e($o) ?>"><?= $e($o) ?></option><?php } ?></select></label><span class="muted small">依主席宣告的機關分組，可能不完整</span></div>
    <?php } } ?>
    <?php foreach ($units as $u) {
      $single = (count($u['items']) === 1 and SectionHelper::name($u['items'][0]['label']) === $u['label']);
      $uhref = null; foreach ($u['items'] as $it) { if ($it['href']) { $uhref = $it['href']; break; } }
      if ($single or !$u['items']) { ?>
      <?php $ut = SectionHelper::unitTitle($u['label']); $utt = $ut !== trim($u['label']) ? ' title="' . $e($u['label']) . '"' : ''; ?>
      <div class="sess"<?= $utt ?>><?php if ($uhref) { ?><a class="linkish" href="<?= $e($uhref) ?>" style="font:inherit;color:inherit"><?= $e($ut) ?></a><?php } else { ?><?= $e($ut) ?><?php } ?></div>
    <?php } else { ?>
      <?php $ut = SectionHelper::unitTitle($u['label']); ?>
      <div class="sess" id="unit-<?= $u['no'] ?>"<?= $ut !== trim($u['label']) ? ' title="' . $e($u['label']) . '"' : '' ?>><?= $e($ut) ?></div><ol>
      <?php $org = ''; foreach ($u['items'] as $it) {
        if ($it['kind'] === 'group') { $org = SectionHelper::name($it['label']); }
        $person = SectionHelper::personOf($it);
        $attr = 'class="' . ($it['here'] ? '' : 'elsewhere') . '" data-org="' . $e($org) . '"' . ($person ? ' data-person="' . $e($person) . '"' : '') . ($it['anchor'] ? ' data-anchor="' . $e($it['anchor']) . '"' : '');
      ?>
        <li <?= $attr ?>><?php if ($it['href']) { ?><a class="tocbtn-item notime" href="<?= $e($it['href']) ?>" data-jump="<?= $e($it['anchor']) ?>"><?php } else { ?><span class="tocbtn-item notime off"><?php } ?><span class="sb"></span><?= SectionHelper::tocItem($it, $parties) ?><?= $it['href'] ? '</a>' : '</span>' ?></li>
      <?php } ?>
      </ol>
    <?php } } ?>
  <?php } elseif ($isAI) {
    // 沒有委員質詢片段（Clip）的會議（審預算、協商…）：改列逐字稿裡委員講比較長的發言，一樣可以跳過去
    $aiTurns = [];
    if (!$clipData) {
        $lastName = null;
        foreach ($ai['blocks'] as $b) {
            $nm = $b['name'] ?? '';
            if ($nm === '' or $b['role'] !== '委員' or ($dayChair and $nm === $dayChair)) { $lastName = $nm ?: $lastName; continue; }
            $len = array_sum(array_map(fn($x) => mb_strlen($x['text']), $b['sentences']));
            if ($len < 40 or $nm === $lastName) continue;
            $aiTurns[] = $b;
            $lastName = $nm;
        }
    }
  ?>
    <div class="sess"><?= $clipData ? '委員的影片段落' : '委員發言' ?></div>
    <?php if ($aiTurns) { ?><ol><?php foreach ($aiTurns as $b) { ?><li data-person="<?= $e($b['name']) ?>"><a class="tocbtn-item" href="#<?= $e($b['anchor']) ?>" data-play="<?= intval($b['start']) ?>" data-ivod="<?= intval($this->ai_ivod->IVOD_ID) ?>" data-label="<?= $e($b['name']) ?> 委員"><span class="tt"><?= $e(substr((string)(SiteHelper::clockAt($this->ai_ivod->開始時間 ?? null, $b['start']) ?? SiteHelper::fmtSec($b['start'])), 0, 5)) ?></span><span class="sb"></span><span class="tperson"><?= $e($b['name']) ?> 委員<?= isset($parties[$b['name']]) ? '<span class="tparty">' . SiteHelper::partyIcon($parties[$b['name']]) . '</span>' : '' ?></span></a></li><?php } ?></ol>
    <?php } elseif ($clipData) { ?><ol><?php foreach ($clipData as $i => $c) { ?><li data-person="<?= $e($c['name']) ?>"><?php if (!is_null($c['offset']) and $c['ivod'] === intval($this->ai_ivod->IVOD_ID)) { ?><a class="tocbtn-item" href="#<?= $e($c['anchor'] ?? ('ai-' . $c['ivod'] . '-' . intval($c['offset']))) ?>" data-play="<?= intval($c['offset']) ?>" data-ivod="<?= $c['ivod'] ?>" data-label="<?= $e($c['name']) ?> 委員"><?php } else { ?><span class="tocbtn-item off"><?php } ?><span class="tt"><?= $e(substr(SiteHelper::hms($c['start']), 0, 5)) ?></span><span class="sb"></span><span class="tperson"><?= $e($c['name']) ?> 委員<?= isset($parties[$c['name']]) ? '<span class="tparty">' . SiteHelper::partyIcon($parties[$c['name']]) . '</span>' : '' ?></span><?= (!is_null($c['offset']) and $c['ivod'] === intval($this->ai_ivod->IVOD_ID)) ? '</a>' : '</span>' ?></li><?php } ?></ol>
    <?php } else { ?><p class="muted small" style="padding:0 10px">這場沒有委員發言。</p><?php } ?>
  <?php } ?>
  </aside>

  <div style="min-width:0">
    <div class="txsize" role="group" aria-label="逐字稿字級"><span>逐字稿字級</span><button type="button" data-txs="s" aria-pressed="false">小</button><button type="button" data-txs="m" aria-pressed="true">中</button><button type="button" data-txs="l" aria-pressed="false">大</button></div>

    <?php if ($isGZ) { ?>
    <?php if ($wholeMeet) { ?>
    <?php } elseif (count($g['docs']) > 1) { ?>
    <nav class="doc-nav"><span class="muted small">這場會議的公報分 <?= count($g['docs']) ?> 份文件，目前看第 <?= array_search($g['doc_id'], array_keys($g['docs'])) + 1 ?> 份：</span>
      <?php $i = 0; foreach ($g['docs'] as $doc_id => $n) { $i ++; ?><a class="chip btn <?= $doc_id === $g['doc_id'] ? 'on' : '' ?>" aria-pressed="<?= $doc_id === $g['doc_id'] ? 'true' : 'false' ?>" href="/meet/<?= rawurlencode($m->id) ?>?doc=<?= rawurlencode($doc_id) ?>" title="<?= $e($doc_id) ?>（<?= intval($n) ?> 則）"><?= $i ?></a><?php } ?>
    </nav>
    <?php } ?>
    <?php if (!$seg and !$g['segmented'] and $m->type !== '委員會') { ?><div class="banner"><span>這類會議（<?= $e(implode('、', $m->kinds) ?: $m->type) ?>）還沒有細分段落：下面是整場逐字稿，依時間排列。</span></div><?php } ?>
    <?php
    $prev_speaker = null;
    $open = false;
    $secIndex = 0;
    $propSeen = []; // 這頁已經顯示的提案卡片（id、標題、在第幾段），給表決結果連回去
    $readOpen = false; // 宣讀內容（議事錄、協商結論、宣讀的提案…）收合區塊
    $gblocks = array_values($g['blocks']);
    $srcs = MeetHelper::speechSources($this->pdfs, $gblocks);
    $docNos = array_flip(array_keys($g['docs']));
    $prevDoc = null;
    // 投影片（試作）：只有完整版影片有畫面分析；依影片秒數放在播出當下那則發言之後（下一則開始前）
    $gzSlides = []; $gzSlideAt = [];
    // AI 修正版：表決螢幕跟投影片一樣依影片秒數插進去（公報版的放在表決結果卡片裡）
    $gzVotes = []; $gzVoteAt = [];
    foreach ($gblocks as $bi => $b) {
        $sid = $b->發言編號;
        $st = $g['times'][$sid] ?? null;
        if ($st and isset($fullStart[$st['ivod']])) {
            $sv = $st['ivod'];
            if (!isset($gzSlides[$sv])) { $gzSlides[$sv] = MeetHelper::ivodSlides($sv); $gzSlideAt[$sv] = 0; }
            while (isset($gzSlides[$sv][$gzSlideAt[$sv]]) and $gzSlides[$sv][$gzSlideAt[$sv]]['from'] < $st['start']) {
                echo $slideFig($gzSlides[$sv][$gzSlideAt[$sv]++], $sv);
            }
            if ($aiv) {
                if (!isset($gzVotes[$sv])) { $gzVotes[$sv] = $videoVotes($sv); $gzVoteAt[$sv] = 0; }
                while (isset($gzVotes[$sv][$gzVoteAt[$sv]]) and $gzVotes[$sv][$gzVoteAt[$sv]]['from'] < $st['start']) {
                    if ($readOpen) { echo '</div></details>'; $readOpen = false; }
                    echo $voteRow($gzVotes[$sv][$gzVoteAt[$sv]++], $sv);
                }
            }
        }
        $docChange = ($wholeMeet and count($g['docs']) > 1 and $b->文件編號 !== $prevDoc);
        if ($readOpen and ($docChange or !empty($g['starts'][$sid]) or !MeetHelper::isReadoutBlock($b))) {
            echo '</div></details>';
            $readOpen = false;
        }
        if ($docChange) {
            // 文件交界只放錨點（舊的 ?doc= 連結用）；來源改在每則發言的「公報第 N 頁」
            $d = $b->文件編號;
            $prevDoc = $d;
            $prev_speaker = null;
            echo '<div class="docanchor" id="doc-' . $e($d) . '"></div>';
        }
        foreach ($g['starts'][$sid] ?? [] as $stt) {
            $u = $stt['unit']; $it = $stt['item'];
            if ($open) { echo '</div>'; }
            $open = true;
            $secIndex ++;
            $prev_speaker = null;
            $person = SectionHelper::personOf($it);
            echo '<div class="secblock" id="sec-' . $e($it['anchor']) . '" data-anchor="' . $e($it['anchor']) . '"' . ($person ? ' data-person="' . $e($person) . '"' : '') . (isset($orgOf[$it['anchor']]) ? ' data-org="' . $e($orgOf[$it['anchor']]) . '"' : '') . '>';
            $h3 = $stt['show_label'] ? SectionHelper::show($it) : $u['label'];
            $kindText = $it['type'] ?: $u['label'];
            echo '<div class="sectitle"><span class="sbar"></span>' . ($kindText !== $h3 ? '<span class="kind">' . Glossary::term($kindText) . '</span>' : '') . SectionHelper::flags($it) . '<h3>' . $e($h3) . '</h3>';
            if (!is_null($it['start'])) {
                echo '<span class="muted small mono" title="影片 ' . SiteHelper::fmtSec($it['start']) . '">' . ($it['estimated'] ? '約 ' : '') . (SiteHelper::clockAt($vstart[intval($it['ivod'])] ?? null, $it['start']) ?? SiteHelper::fmtSec($it['start'])) . '</span><button type="button" class="bplay" data-play="' . intval($it['start']) . '" data-ivod="' . intval($it['ivod']) . '" data-anchor="sec-' . $e($it['anchor']) . '" data-label="' . $e(SectionHelper::show($it)) . '" aria-label="從這個段落播放影片" title="從這個段落播放影片">▶</button>';
            } elseif ($it['kind'] !== 'attachment') {
                // 書面資料本來就不是現場發言，不提示「還沒對到影片時間」
                echo '<span class="muted small">' . ($hasVid ? '<span class="dl">這個段落還沒有</span><span class="mo">未</span>對到影片時間' : '這場會議沒有對應的影片') . '</span>';
            }
            echo '</div>';
            if ($it['kind'] === 'attachment' and empty($b->圖片) and trim((string)($b->內文 ?? '')) === '') {
                echo '<div class="speech gap"><div class="who muted">—</div><div class="tx">本文為圖片，請看公報 PDF。</div><div></div></div>';
            }
        }
        $kind = $b->區塊種類 ?? '發言';
        if ($kind === '標題' and isset($ghDocs[$b->文件編號 ?? ''])) {
            continue;
        }
        $speaker = trim((string)($b->發言者 ?? ''));
        $role = $b->發言者身分 ?? '';
        if ($role === '委員') {
            $speaker = $legCanon[TranscriptHelper::legKey($speaker)] ?? $speaker;
        }
        $isRec = (!in_array($kind, ['發言', '主席程序']) or $speaker === '');
        $isChair = ($role === '主席' or strpos($speaker, '主席') === 0);
        // 主席是誰：公報發言者已經是人名就用它；只寫「主席」（AI 版、舊公報）用這天的主席
        $chairWho = $isChair ? (($speaker !== '' and strpos($speaker, '主席') !== 0) ? $speaker : (string)($b->主席姓名 ?? $dayChair)) : '';
        $cont = (!$isRec and $speaker === $prev_speaker);
        $prev_speaker = $isRec ? null : $speaker;
        $t = $g['times'][$b->發言編號] ?? null;
        $side = ($isRec or $isChair or $speaker === '') ? '' : SiteHelper::speechSide($role === '委員' ? '委員' : (($role === '官員' or !empty($b->發言者機關)) ? '官員' : '其他'));
        $cls = 'speech' . ($isRec ? ' rec' : '') . ($isChair ? ' chair' : '') . ($cont ? ' cont' : '') . $side;
        $title = $role === '委員' ? '委員' : ($b->發言者職稱 ?? '');
        $text = $b->內文;
        $read = (!$isRec and !$readOpen) ? MeetHelper::readoutSplit($gblocks, $bi, $g['starts']) : null;
        if ($read and $read['rest'] === '') {
            // 宣讀的全是提案、都拆得成卡片的話，就不收進「宣讀內容」，直接把卡片攤開
            $allProps = false;
            for ($rj = $bi + 1; $rj < count($gblocks); $rj++) {
                $rb = $gblocks[$rj];
                if (!empty($g['starts'][$rb->發言編號]) or !MeetHelper::isReadoutBlock($rb) or $rb->文件編號 !== $b->文件編號) break;
                $rt = (string)($rb->內文 ?? '');
                if (($rb->區塊種類 ?? '') !== '附件' or mb_strlen($rt) > MeetController::LAZY_CHARS or !SiteHelper::proposalCards($rt, $parties)) { $allProps = false; break; }
                $allProps = true;
            }
            if ($allProps) $read = null;
        }
        $agCards = (!$read and $kind !== '宣讀表決') ? SiteHelper::agendaItemCards($b) : [];
        // 整則就是議程項目（附件的「項目：二、…」）：標「報告事項」
        $agOnly = ($agCards and $isRec and trim(implode('', array_diff_key(explode("\n", (string)$text), array_flip(array_merge(...array_map(fn($c) => range($c[0], $c[1]), $agCards))))) ) === '');
        $vote = $kind === '宣讀表決' ? ($g['votes'][$b->文件編號 . '|' . ($b->段落行號 ?? '')] ?? null) : null;
        $props = ($kind === '附件' and !$read and mb_strlen($text) <= MeetController::LAZY_CHARS) ? SiteHelper::proposalCards($text, $parties, $b->發言編號) : null;
        if ($props) {
            foreach ($props['cards'] as $pc) { $propSeen[] = $pc + ['sec' => $secIndex, 'doc' => $b->文件編號]; }
            $props = $props['html'];
        }
        if ($read) {
            $text = $read['before'];
        }
        $textLong = (!$readOpen and in_array($kind, ['附件', '議事錄']) and mb_strlen($text) > 600);
        // 很長的附件（預算決議全文動輒幾十萬字）不論在不在宣讀收合區塊裡，都只放摘要，展開才抓
        $lazy = (!$read and $isRec and mb_strlen($text) > MeetController::LAZY_CHARS);
        $lazyUrl = '/meet/' . rawurlencode($m->id) . '/speech/' . rawurlencode($b->發言編號);
        $imgs = SiteHelper::gazetteImages((array)($b->圖片 ?? []));
        ?>
        <div class="<?= $cls ?>" id="<?= $e($b->發言編號) ?>" data-key="<?= $e($b->發言編號) ?>" data-who="<?= $e($isRec ? '會議紀錄' : ($isChair ? '主席' : $speaker . ($title ? ' ' . ($b->發言者機關 ?? '') . $title : ''))) ?>" data-spk="<?= $e($isRec ? '會議紀錄' : ($isChair ? '主席' : ($role === '委員' ? $speaker . ' 委員' : $speaker . ($title ? ' ' . $title : '')))) ?>" <?= $t ? 'data-t="' . intval($t['start']) . '" data-ivod="' . intval($t['ivod']) . '" data-est="' . ($t['estimated'] ? '1' : '0') . '"' : '' ?>>
          <div class="who"><?php $pk = $isChair ? $chairWho : $speaker; if (!$isRec and isset($photos[$pk]) and ($role === '委員' or $isChair)) { echo SiteHelper::avatar($photos[$pk], (bool)$aiv, null, $aivNote); } elseif ($side === ' side-r') { echo SiteHelper::orgAvatar($b->發言者機關 ?? '', (bool)$aiv, null, $aivNote); } ?><?php if ($kind === '宣讀表決') { ?><span class="vlabel">表決結果</span><?php } elseif ($props) { ?><span class="vlabel">提案</span><?php } elseif ($agOnly) { ?><span class="vlabel">報告事項</span><?php } elseif ($isRec and $readOpen) { /* 已收在「宣讀內容」裡，不再另外標 */ ?><?php } elseif ($isRec and $kind === '附件') { ?><span class="vlabel">附件<?= $speaker ? '：' . $e($speaker) : '' ?></span><?php } elseif ($isRec) { /* 會議開頭、議事錄等紀錄：不另外標 */ ?><?php } elseif ($isChair) { ?><span class="chairname">主席<?= $chairWho ? '（' . $e($chairWho) . '）' : '' ?></span><?php } elseif ($role === '委員') { ?><a class="linkish" href="/legislator/<?= rawurlencode($speaker) ?>"><?= $e($speaker) ?> 委員</a><span class="role">立委<?= isset($parties[$speaker]) ? SiteHelper::partyIcon($parties[$speaker]) : '' ?></span><?php } else { ?><span><?= $e($speaker) ?><?= $title ? ' ' . $e($title) : '' ?></span><?php if (!empty($b->發言者機關)) { ?><span class="role"><?= $e($b->發言者機關) ?></span><?php } elseif ($title) { ?><span class="role"><?= $e($role ?: '官員') ?></span><?php } ?><?php } ?><?php if ($t) { $clk = SiteHelper::clockAt($vstart[intval($t['ivod'])] ?? null, $t['start']); ?><div class="btime mono" title="影片 <?= SiteHelper::fmtSec($t['start']) ?>"><?= $t['estimated'] ? '約 ' : '' ?><?= $clk ?? SiteHelper::fmtSec($t['start']) ?><button type="button" class="bplay" data-play="<?= intval($t['start']) ?>" data-ivod="<?= intval($t['ivod']) ?>" data-label="<?= $e($isRec ? '會議紀錄' : ($isChair ? '主席' : $speaker)) ?>" aria-label="從這裡播放影片" title="從這裡播放影片">▶</button></div><?php } ?></div>
          <?php if ($vote) {
            // 結果照主席宣布的那句（「贊成者少數，民進黨黨團提議不通過」），不自己判斷門檻
            $vres = null;
            // 公報裡主席宣布結果常在名單前面一則，前後各找三則，近的優先
            foreach ([-1, 1, -2, 2, -3, 3] as $vd) {
                $vi = $bi + $vd;
                if ($vi < 0 or $vi >= count($gblocks) or (($gblocks[$vi]->區塊種類 ?? '') === '宣讀表決')) continue;
                if (preg_match('#表決結果[：:][^。]*?[，,]\s*(贊成者[^，,。]*[，,][^。]*?(?:通過|否決))#u', (string)($gblocks[$vi]->內文 ?? ''), $vm)) {
                    // 主席那句有報贊成人數的話，要跟這份名單一樣，免得抓到隔壁那次表決
                    if (preg_match('#贊成(\d+)位#u', $vm[0], $vy) and intval($vy[1]) !== intval($vote->表決結果->贊成人數 ?? -1)) continue;
                    $vres = $vm[1]; break;
                }
            }
            try { $vserv = LegislatorHelper::servingOn($m->term ?: MeetHelper::defaultTerm(), $b->日期 ?? ''); } catch (Exception $ex) { $vserv = []; }
            // 提案卡片標題開頭的「XX黨團」有出現在表決議題裡，就連回去（同一段、同一份公報，近的優先；照議題裡出現的順序）
            $vtopic = preg_replace('#[\s　]+#u', '', (string)($vote->表決議題 ?? ''));
            $vlinks = [];
            foreach (array_reverse($propSeen) as $pc) {
                if ($pc['sec'] !== $secIndex or $pc['doc'] !== $b->文件編號 or !preg_match('#^(.+?黨團)#u', $pc['title'], $vcm)) continue;
                $vpos = mb_strpos($vtopic, $vcm[1]);
                if ($vpos === false or isset($vlinks[$vcm[1]])) continue;
                $vlinks[$vcm[1]] = $pc + ['pos' => $vpos];
            }
            uasort($vlinks, fn($x, $y) => $x['pos'] - $y['pos']);
          ?><div class="tx"><?= SiteHelper::voteBlock($vote, $parties, $vserv, $vres, array_values($vlinks), $matchVideoVote($vote)) ?></div>
          <?php } elseif ($props) { ?><div class="tx"><?= $props ?><?= $imgs ?></div>
          <?php } elseif ($lazy) { ?><details class="tx long"><summary><?= $e(mb_substr(preg_replace('#\s+#u', ' ', $text), 0, 120)) ?>…<span class="muted">（<?= mb_strlen($text) ?> 字，展開）</span></summary><div class="lazybody muted" data-src="<?= $e($lazyUrl) ?>">載入中…</div><?= $read ? '' : $imgs ?></details>
          <?php } elseif ($textLong) { ?><details class="tx long"><summary><?= $e(mb_substr(preg_replace('#\s+#u', ' ', $text), 0, 120)) ?>…<span class="muted">（<?= mb_strlen($text) ?> 字，展開）</span></summary><?= nl2br($e($text)) ?><?= $read ? '' : $imgs ?></details>
          <?php } elseif ($agCards) { ?><div class="tx"><?= SiteHelper::textWithCards($text, $agCards) ?><?= $imgs ?></div>
          <?php } elseif ($cons = SiteHelper::consensusSplit($text, $parties)) { ?><div class="tx"><?= nl2br($e($cons[0])) ?><?= $cons[1] ?><?= $cons[2] !== '' ? nl2br($e($cons[2])) : '' ?><?= $read ? '' : $imgs ?></div>
          <?php } else { ?><div class="tx"><?= nl2br($e($text)) ?><?= $read ? '' : $imgs ?></div><?php } ?>
          <div class="acts"><?php if (!$isRec and !$aiv) { ?><button type="button" class="act primary" data-quote="<?= $e($b->發言編號) ?>">引用這段</button><?php } elseif (!$isRec) { ?><button type="button" class="act" data-quote="<?= $e($b->發言編號) ?>">分享這段</button><?php } ?><?php $src = $srcs[$b->發言編號] ?? null; if ($src) { ?><a class="act src" href="<?= $e($src['url']) ?>" target="_blank" rel="noopener" title="<?= $e('出自公報 ' . $src['vol'] . ($src['pages'] ? ' 第 ' . $src['pages'] . ' 頁' : '') . ($src['name'] ? '「' . $src['name'] . '」' : '') . '（在公報閱讀器開啟，可下載原始 PDF）') ?>"><?= empty($src['exact']) ? '公報 ' . $e(preg_replace('#^.*期#u', '', $src['vol'])) : '公報' ?><?= $src['pages'] ? ' 第 ' . $e($src['pages']) . ' 頁' : '' ?> ↗</a><?php } ?></div>
        </div>
        <?php if ($read) { $readOpen = true; $prev_speaker = null; ?>
        <details class="readout"><summary><span class="rk">宣讀內容</span><span class="rt"><?= $e($read['title']) ?></span><span class="muted small">（<?= intval($read['chars']) ?> 字，展開）</span></summary><div class="readbody">
        <?php if ($read['rest'] !== '' and mb_strlen($read['rest']) > MeetController::LAZY_CHARS) { ?><div class="speech rec"><div class="who"></div><div class="tx lazybody muted" data-src="<?= $e($lazyUrl . '?skip=' . intval($read['skip'])) ?>">載入中…（<?= mb_strlen($read['rest']) ?> 字）</div><div class="acts"></div></div>
        <?php } elseif ($read['rest'] !== '') { ?><div class="speech rec"><div class="who"></div><div class="tx"><?= nl2br($e($read['rest'])) ?></div><div class="acts"></div></div><?php } ?>
        <?php if ($imgs) { ?><div class="speech rec"><div class="who muted">公報附圖</div><div class="tx"><?= $imgs ?></div><div class="acts"></div></div><?php } ?>
        <?php } ?>
    <?php } ?>
    <?php if ($readOpen) { echo '</div></details>'; } ?>
    <?php foreach ($gzSlides as $sv => $sls) { while (isset($sls[$gzSlideAt[$sv]])) { echo $slideFig($sls[$gzSlideAt[$sv]++], $sv); } } ?>
    <?php foreach ($gzVotes as $sv => $svs) { while (isset($svs[$gzVoteAt[$sv]])) { echo $voteRow($svs[$gzVoteAt[$sv]++], $sv); } } ?>
    <?php if ($open) { echo '</div>'; } ?>

    <?php } elseif ($isAI) { $iv = intval($this->ai_ivod->IVOD_ID); ?>
    <?php if (count($this->ai_fulls) > 1) { ?><nav class="doc-nav"><span class="muted small">這場會議分 <?= count($this->ai_fulls) ?> 支影片：</span><?php foreach ($this->ai_fulls as $f) { ?><a class="chip btn <?= intval($f->IVOD_ID) === $iv ? 'on' : '' ?>" aria-pressed="<?= intval($f->IVOD_ID) === $iv ? 'true' : 'false' ?>" href="/meet/<?= rawurlencode($m->id) ?>?view=ai<?= $day ? '&date=' . $e($day) : '' ?>&ivod=<?= intval($f->IVOD_ID) ?>"><?= $e(substr($f->開始時間, 5, 5) . ' ' . substr($f->開始時間, 11, 5)) ?></a><?php } ?></nav><?php } ?>
    <?php
    // 投影片（試作）：依影片秒數插在播出當下那句話前面；最後一句之後才出現的放在最後一段結尾
    $slides = $this->ai_slides ?? []; $slideAt = 0;
    $lastBlock = count($ai['blocks']) - 1;
    $prevName = null; foreach ($ai['blocks'] as $bi => $b) {
      $unk = empty($b['name']);
      // 跟 AI 修正版一致：當天主席講話用主席樣式；宣讀人員（聲紋編號「宣讀人員7」）靠右、官員頭像、不列編號
      $isChair = ($b['role'] === '主席' or (!$unk and $dayChair and $b['name'] === $dayChair));
      $isReader = (!$unk and str_starts_with($b['name'], '宣讀人員'));
      $cont = (!$unk and $b['name'] === $prevName); $prevName = $unk ? null : $b['name'];
      $side = ($unk or $isChair) ? '' : ($isReader ? ' side-r' : SiteHelper::speechSide($b['role'])); ?>
      <div class="speech <?= $isChair ? 'chair' : '' ?> <?= $cont ? 'cont' : '' ?><?= $side ?>" id="<?= $e($b['anchor']) ?>" data-key="<?= $e($b['anchor']) ?>" data-who="<?= $e($unk ? '發言者待確認' : $b['name'] . ' ' . (($b['role'] === '官員' and $b['title']) ? ($b['org'] ?? '') . $b['title'] : $b['role'])) ?>" data-t="<?= intval($b['start']) ?>" data-tend="<?= intval($b['end']) ?>" data-ivod="<?= $iv ?>" data-est="0">
        <div class="who"><?php if (!$unk and isset($photos[$b['name']])) { echo SiteHelper::avatar($photos[$b['name']], true, null, $aivNote); } elseif ($side === ' side-r') { echo SiteHelper::orgAvatar($b['org'] ?? '', true, null, $aivNote); } ?><?php if ($unk) { ?><?= Glossary::term('發言者待確認', 'unk') ?><?php } elseif ($isChair) { ?><span class="chairname">主席<?= $b['name'] !== '主席' ? '（' . $e($b['name']) . '）' : '' ?></span><?php } elseif ($isReader) { ?><span>宣讀人員</span><?php } elseif ($b['role'] === '委員') { ?><a class="linkish" href="/legislator/<?= rawurlencode($b['name']) ?>"><?= $e($b['name']) ?> 委員</a><span class="role">立委<?= isset($parties[$b['name']]) ? SiteHelper::partyIcon($parties[$b['name']]) : '' ?></span><?php } elseif ($b['role'] === '官員' and $b['title']) { ?><span><?= $e($b['name']) ?> <?= $e($b['title']) ?></span><span class="role"><?= $e($b['org'] ?: '官員') ?></span><?php } else { ?><span><?= $e($b['name']) ?></span><?php if ($b['role'] !== '其他') { ?><span class="role"><?= $e($b['role']) ?></span><?php } ?><?php } ?><div class="btime mono" title="影片 <?= SiteHelper::fmtSec($b['start']) ?>"><?= SiteHelper::clockAt($this->ai_ivod->開始時間 ?? null, $b['start']) ?? SiteHelper::fmtSec($b['start']) ?><button type="button" class="bplay" data-play="<?= intval($b['start']) ?>" data-ivod="<?= $iv ?>" data-label="<?= $e($unk ? '發言者待確認' : $b['name']) ?>" aria-label="從這裡播放影片" title="從這裡播放影片">▶</button></div></div>
        <div class="tx"><?php foreach ($b['sentences'] as $si => $s) { while (isset($slides[$slideAt]) and $slides[$slideAt]['from'] <= $s['start']) { echo $slideFig($slides[$slideAt++], $iv); } ?><span role="button" tabindex="0" class="snt" id="s-<?= $e($b['anchor']) ?>-<?= $si ?>" data-play="<?= $s['start'] ?>" data-ivod="<?= $iv ?>" data-anchor="s-<?= $e($b['anchor']) ?>-<?= $si ?>" data-label="<?= $e($unk ? '發言者待確認' : $b['name']) ?>" title="<?= SiteHelper::clockAt($this->ai_ivod->開始時間 ?? null, $s['start']) ?? SiteHelper::fmtSec($s['start']) ?> 從這句播放"><?= $e($s['text']) ?></span> <?php } if ($bi === $lastBlock) { while (isset($slides[$slideAt])) { echo $slideFig($slides[$slideAt++], $iv); } } ?></div>
        <div class="acts"><button type="button" class="act" data-quote="<?= $e($b['anchor']) ?>">分享這段</button></div>
      </div>
    <?php } ?>
    <?php } ?>
  </div>

  <?php if ($hasVid) { ?><aside class="vcol" aria-label="影片"><div class="vdock" id="vdock"><video id="player" controls playsinline preload="none"></video></div><div id="vctl"></div></aside><?php } ?>
</div>
<?php } ?>
</div>
<?php
// 發言提到的法條（static/js/articles.js）：這場會議議案涉及的法律和簡稱；沒有議案就不提供
try { $artLaws = array_map(fn($l) => $l['aliases'], ArticleHelper::meetLaws($m)); } catch (Exception $ex) { $artLaws = []; }
?>
<?php if (!empty($this->share_anchor)) { ?><script>/* 分享短網址 /s/{影片}/{秒數}：補上段落錨點，讓下面捲到那一段的程式照常運作 */ if (!location.hash) history.replaceState(null, '', location.pathname + location.search + '#<?= $this->escape($this->share_anchor) ?>');</script><?php } ?>
<script>window.LYMEET_MEET = <?= json_encode([
    'laws' => $artLaws ?: null,
    'id' => $m->id, 'title' => $m->title, 'date' => $m->date, 'dates' => $m->dates, 'day' => $day, 'docDay' => $this->doc_day ?: null,
    'version' => ($isAI or $aiv) ? 'ai' : ($isGZ ? 'gazette' : null),
    'gazette' => $isGZ ? ['vol' => $gzVol, 'pages' => $pageText, 'doc' => $g['doc_id']] : null,
    'videos' => $videos, 'clips' => $clipData, 'ivodLive' => $ivodLive,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
<?php if (BudgetHelper::isBudgetDay($m, $day ?: $m->date)) { ?><script src="/static/js/budget.js?v=<?= filemtime(MINI_ENGINE_ROOT . '/static/js/budget.js') ?>" defer></script><?php } ?>
<?php if ($artLaws) { ?><script src="/static/js/articles.js?v=<?= filemtime(MINI_ENGINE_ROOT . '/static/js/articles.js') ?>" defer></script><?php } ?>
<?= $this->partial('common/footer') ?>
