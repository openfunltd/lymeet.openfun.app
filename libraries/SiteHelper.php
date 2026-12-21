<?php
/**
 * 全站共用的呈現小工具：日期、黨籍標籤、狀態標籤、一筆會議的各層、跑馬燈資料。
 * 規則照資訊架構 v2 第 5 節「共用元件」。
 */
class SiteHelper
{
    /** /debug 開關（cookie lymeet_debug=1）：開了才能在會議頁切換公報／AI轉錄／AI修正版本 */
    public static function isDebug()
    {
        return ($_COOKIE['lymeet_debug'] ?? '') === '1';
    }

    const WD = ['日', '一', '二', '三', '四', '五', '六'];

    const PARTY_SHORT = ['中國國民黨' => '國民黨', '民主進步黨' => '民進黨', '台灣民眾黨' => '民眾黨', '台灣團結聯盟' => '台聯'];
    // 黨徽取 LYAPI 立委資料的「黨籍黨徽」欄位（內政部備案黨徽，歐噴資料庫縮成 32x32 PNG），見 partyLogos()
    const PARTY_COLOR = ['民進黨' => '#1b9431', '國民黨' => '#000095', '民眾黨' => '#28c8c8', '無黨籍' => '#8a8a8a'];

    public static function e($s)
    {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }

    public static function today()
    {
        return date('Y-m-d');
    }

    public static function dow($d)
    {
        return self::WD[intval(date('w', strtotime($d)))];
    }

    /** 2026-07-17 → 07/17（五） */
    public static function fmtDate($d)
    {
        if (!$d) {
            return '';
        }
        return substr($d, 5, 2) . '/' . substr($d, 8, 2) . '（' . self::dow($d) . '）';
    }

    /**
     * 年份：民國、西元都輸出，依頁尾的設定（body[data-era]，存在 localStorage）只顯示一種，預設民國。
     * 回傳 HTML，不能放進屬性。
     */
    public static function year($d)
    {
        $y = intval(substr((string)$d, 0, 4));
        if (!$y) {
            return '';
        }
        return '<span class="era-roc">' . ($y - 1911) . '</span><span class="era-ad">' . $y . '</span>';
    }

    /** 本站網址（https://lymeet.openfun.app），分享連結、og:url 用 */
    public static function origin()
    {
        return 'https://' . ($_SERVER['HTTP_HOST'] ?? 'lymeet.openfun.app');
    }

    /** 2026-07-17 → 115/07/17，純文字（預覽卡片用，沒有西元切換） */
    public static function rocYmd($d)
    {
        if (!$d) {
            return '';
        }
        return (intval(substr($d, 0, 4)) - 1911) . '/' . substr($d, 5, 2) . '/' . substr($d, 8, 2);
    }

    /** 2026-07-17 → 115/07/17（西元設定時 2026/07/17），HTML */
    public static function ymd($d)
    {
        if (!$d) {
            return '';
        }
        return self::year($d) . '/' . substr($d, 5, 2) . '/' . substr($d, 8, 2);
    }

    /** 2026-07-17 → 115/07/17（五），HTML */
    public static function fmtFull($d)
    {
        if (!$d) {
            return '';
        }
        return self::ymd($d) . '（' . self::dow($d) . '）';
    }

    /** 2026-07-17 → 07/17 */
    public static function mmdd($d)
    {
        return $d ? substr($d, 5, 2) . '/' . substr($d, 8, 2) : '';
    }

    public static function addDays($d, $n)
    {
        return date('Y-m-d', strtotime("{$d} {$n} days"));
    }

    /** ISO 時間 → hh:mm:ss */
    public static function hms($iso)
    {
        return $iso ? substr($iso, 11, 8) : '';
    }

    /** 秒數 → h:mm:ss */
    public static function fmtSec($seconds)
    {
        $seconds = max(0, intval($seconds));
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /** 影片開始時間（ISO）＋影片內秒數 → 實際時間 HH:MM:SS；沒有開始時間就回 null */
    public static function clockAt($start_iso, $seconds)
    {
        if (!$start_iso or !preg_match('#T(\d{2}):(\d{2}):(\d{2})#', $start_iso, $m)) {
            return null;
        }
        $t = ($m[1] * 3600 + $m[2] * 60 + $m[3] + max(0, intval($seconds))) % 86400;
        return sprintf('%02d:%02d:%02d', intdiv($t, 3600), intdiv($t % 3600, 60), $t % 60);
    }

    /**
     * 發言者頭像。$unsure：AI 逐字稿的發言者是機器比對的，頭像半透明、右下角加「?」；
     * $score 是聲紋相似度（-1～1），有的話顯示成百分比
     */
    public static function avatar($photo, $unsure = false, $score = null, $note = null)
    {
        if (!$photo) {
            return '';
        }
        $photo = preg_replace('#^http://#', 'https://', $photo);
        $pct = is_null($score) ? null : max(0, min(100, round($score * 100)));
        $title = $unsure ? (is_null($pct) ? ($note ?? 'AI 依影片片段推定的發言者，可能有誤') : "AI 依聲紋比對的發言者（相似度 {$pct}%），可能有誤") : '';
        return '<span class="avatar' . ($unsure ? ' unsure' : '') . '"' . ($title ? ' title="' . htmlspecialchars($title) . '"' : '') . '>'
            . '<img src="' . htmlspecialchars($photo) . '" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer" onerror="this.parentNode.remove()">'
            . ($unsure ? '<span class="badge">?' . (is_null($pct) ? '' : '<small>' . $pct . '%</small>') . '</span>' : '')
            . '</span>';
    }

    /**
     * 還沒有照片的官員：用機關名稱第一個字當示意頭像（灰底圓圈，一看就不是照片），滑過顯示機關。
     * 「行政院主計總處」去掉行政院取「主」；沒有機關的用「官」。
     */
    public static function orgAvatar($org, $unsure = false, $score = null, $note = null)
    {
        $org = trim((string)$org);
        $short = preg_replace('#^(行政院|中央)(?=.{2,})#u', '', $org);
        $ch = $short !== '' ? mb_substr($short, 0, 1) : '官';
        $tip = '尚無照片' . ($org !== '' ? '（' . $org . '）' : '');
        // AI 逐字稿：跟委員頭像一樣標聲紋相似度
        $pct = is_null($score) ? null : max(0, min(100, round($score * 100)));
        if ($unsure) {
            $tip .= is_null($pct) ? '；' . ($note ?? 'AI 依影片片段推定的發言者，可能有誤') : "；AI 依聲紋比對的發言者（相似度 {$pct}%），可能有誤";
        }
        return '<span class="avatar orgph' . ($unsure ? ' unsure' : '') . '" title="' . htmlspecialchars($tip) . '"><span aria-hidden="true">' . htmlspecialchars($ch) . '</span>'
            . ($unsure ? '<span class="badge">?' . (is_null($pct) ? '' : '<small>' . $pct . '%</small>') . '</span>' : '')
            . '</span>';
    }

    /**
     * 對話式排版的左右：立委靠左（side-l）、官員靠右（side-r）、其他非立委（公聽會專家等）靠右但不同底色（side-x）；
     * 主席、紀錄、待確認不分左右
     */
    public static function speechSide($role)
    {
        return ['委員' => ' side-l', '官員' => ' side-r', '其他' => ' side-x'][$role] ?? '';
    }

    public static function partyShort($full)
    {
        $full = trim((string)$full) ?: '無黨籍';
        return self::PARTY_SHORT[$full] ?? $full;
    }

    /** 黨籍標籤：政黨 logo＋黨名；沒有 logo 的用灰點 */
    /**
     * 提案人／連署人一行拆成人名：去掉空白後用這屆立委名單由長到短比對（名字中間常有全形空白，如「范　雲」），
     * 「XX立法院黨團」整段當黨團。回傳 HTML，每個人前面放黨徽；對不到的字照原樣留著。
     */
    public static function peopleLine($str, array $parties, &$unmatched = null)
    {
        $unmatched = 0;
        static $idx = null, $idxFor = null;
        if ($idxFor !== $parties) {
            $idx = [];
            foreach ($parties as $n => $p) {
                $idx[preg_replace('#[\s　]+#u', '', $n)] = $n;
            }
            uksort($idx, fn($a, $b) => mb_strlen($b) - mb_strlen($a));
            $idxFor = $parties;
        }
        $rest = preg_replace('#[\s　‧．]+#u', '', (string)$str);
        $out = [];
        $junk = '';
        while ($rest !== '') {
            if (preg_match('#^(.{2,8}?)立法院黨團#u', $rest, $m)) {
                if ($junk !== '') { $out[] = self::e($junk); $junk = ''; }
                $full = $m[1];
                $out[] = '<span class="vname">' . self::partyIcon($full) . self::e($m[0]) . '</span>' . "\x01";   // 黨團後面接的是代表人，不用頓號
                $rest = substr($rest, strlen($m[0]));
                continue;
            }
            foreach ($idx as $k => $n) {
                if (strpos($rest, $k) === 0) {
                    if ($junk !== '') { $out[] = self::e($junk); $junk = ''; }
                    $out[] = '<span class="vname">' . self::partyIcon($parties[$n]) . '<a class="linkish" href="/legislator/' . rawurlencode($n) . '">' . self::e($n) . '</a></span>';
                    $rest = substr($rest, strlen($k));
                    continue 2;
                }
            }
            $junk .= mb_substr($rest, 0, 1);
            $rest = mb_substr($rest, 1);
        }
        if ($junk !== '') { $out[] = self::e($junk); }
        $unmatched = mb_strlen(implode('', array_filter($out, fn($x) => strpos($x, '<span class="vname">') !== 0)));
        return str_replace(["\x01、", "\x01"], [' ', ''], implode('、', $out));
    }

    /**
     * 公報裡宣讀的提案（「XX黨團提案：／案由：…／提案人：…／連署人：…」，一段常包好幾案）拆成一案一張卡片。
     * 每個「案由」開一張；案由前一兩行短標題（「民進黨黨團提案：」「院會提案」）當卡片標題。
     * 有任何一案找不到提案人／連署人就回 null，照原文顯示。
     * 回傳 ['html' => …, 'cards' => [['id' => 卡片 id, 'title' => 卡片標題], …]]；卡片 id 是 {$id_prefix}-p{序號}，給表決結果連回來。
     */
    public static function proposalCards($text, array $parties, $id_prefix = 'prop')
    {
        $lines = array_values(array_filter(array_map('trim', preg_split("#\n#u", (string)$text)), fn($l) => $l !== ''));
        $starts = [];
        foreach ($lines as $i => $l) {
            if (preg_match('#^案\s*由[：:]#u', $l)) $starts[] = $i;
        }
        if (!$starts) return null;
        $isPeople = fn($l) => (bool)preg_match('#^(提案人|連署人)[：:]#u', $l);
        $isHead = fn($l) => mb_strlen($l) <= 30 and mb_strpos($l, '。') === false and !preg_match('#^(提案人|連署人)[：:]#u', $l);
        // 每張卡片從哪一行開始：案由往回最多兩行短標題
        $cardStart = [];
        $floor = 0;
        foreach ($starts as $j) {
            $k = $j;
            while ($k - 1 >= $floor and $k - 1 >= $j - 2 and $isHead($lines[$k - 1])) $k--;
            $cardStart[] = $k;
            $floor = $j + 1;
        }
        $h = '';
        $pre = array_slice($lines, 0, $cardStart[0]);
        if ($pre) $h .= '<div class="pintro">' . implode('<br>', array_map([self::class, 'e'], $pre)) . '</div>';
        $h .= '<div class="pcards">';
        $cards = [];
        foreach ($starts as $n => $j) {
            $end = $cardStart[$n + 1] ?? count($lines);
            $heads = array_map(fn($l) => rtrim($l, '：:'), array_slice($lines, $cardStart[$n], $j - $cardStart[$n]));
            $body = [];
            $people = [];
            $cur = null;
            for ($i = $j; $i < $end; $i++) {
                $l = $lines[$i];
                if ($isPeople($l)) {
                    $cur = mb_substr($l, 0, 3);
                    $people[$cur] = ($people[$cur] ?? '') . preg_replace('#^(提案人|連署人)[：:]#u', '', $l);
                } elseif ($cur and mb_strpos($l, '：') === false and mb_strpos($l, '。') === false) {
                    $people[$cur] .= '　' . $l;   // 連署人名單換行
                } else {
                    $cur = null;
                    $body[] = $l;
                }
            }
            if (!$people) return null;
            $cid = $id_prefix . '-p' . ($n + 1);
            $cards[] = ['id' => $cid, 'title' => $heads[0] ?? ''];
            $h .= '<div class="pcard" id="' . self::e($cid) . '">';
            if ($heads) {
                $h .= '<div class="ptitle">' . self::e($heads[0]) . '</div>';
                foreach (array_slice($heads, 1) as $x) $h .= '<div class="psub muted small">' . self::e($x) . '</div>';
            }
            foreach ($body as $bi => $l) {
                if ($bi === 0 and preg_match('#^案\s*由[：:](.*)$#u', $l, $m)) {
                    $h .= '<div class="preason"><span class="pk">案由</span>' . self::e($m[1]) . '</div>';
                } else {
                    $h .= '<div class="pbody">' . self::e($l) . '</div>';
                }
            }
            foreach ($people as $k => $v) {
                $h .= '<div class="ppl"><span class="pk">' . $k . '</span>' . self::peopleLine($v, $parties) . '</div>';
            }
            $h .= '</div>';
        }
        return ['html' => $h . '</div>', 'cards' => $cards];
    }

    /**
     * 發言裡附的「黨團共識」（一行「黨團共識」／「協商結論」，接著條列，最後一行全是黨團代表人的名字）拆成卡片。
     * 回傳 [卡片前的文字, 卡片 HTML, 卡片後的文字]；找不到或最後沒有一行全是人名的就回 null。
     */
    public static function consensusSplit($text, array $parties)
    {
        $lines = preg_split("#\n#u", (string)$text);
        $head = null;
        foreach ($lines as $i => $l) {
            if (preg_match('#^\s*((?:黨團)?(?:共識|協商結論))\s*[：:]?\s*$#u', $l)) { $head = $i; break; }
        }
        if (is_null($head)) return null;
        $sign = null;
        for ($i = $head + 1; $i < count($lines); $i++) {
            $l = trim($lines[$i]);
            if ($l === '') continue;
            $html = self::peopleLine($l, $parties, $miss);
            if ($miss === 0 and mb_strlen(preg_replace('#[\s　]+#u', '', $l)) >= 4) { $sign = $i; $signHtml = $html; break; }
        }
        if (is_null($sign) or $sign === $head + 1) return null;
        $items = array_values(array_filter(array_map('trim', array_slice($lines, $head + 1, $sign - $head - 1)), 'strlen'));
        $h = '<div class="pcards"><div class="pcard"><div class="ptitle">' . self::e(trim($lines[$head], " 　：:")) . '</div>';
        foreach ($items as $l) $h .= '<div class="pbody">' . self::e($l) . '</div>';
        $h .= '<div class="ppl"><span class="pk">黨團代表</span>' . $signHtml . '</div></div></div>';
        return [trim(implode("\n", array_slice($lines, 0, $head))), $h, trim(implode("\n", array_slice($lines, $sign + 1)))];
    }

    /**
     * 院會報告事項的議程項目（「一、…請審議案。」＋「議事處意見：…」）。優先用 LYAPI 的「議程項目」（有對到的議案編號），
     * 沒有的話（v2 還沒有這欄、舊資料）自己從內文拆，只是沒有議案連結。回傳 [[起始行, 結束行, 卡片 HTML], …]
     */
    public static function agendaItemCards($b)
    {
        $items = [];
        foreach ((array)($b->議程項目 ?? []) as $it) {
            $items[] = ['no' => $it->序號 ?? null, 'text' => $it->案由 ?? '', 'opinion' => $it->議事處意見 ?? '',
                'bills' => array_values(array_filter((array)($it->議案編號 ?? []))), 'types' => array_values((array)($it->議案類別 ?? [])),
                'from' => intval($it->起始行 ?? 0), 'to' => intval($it->結束行 ?? 0)];
        }
        if (!$items and preg_match('#議事處意見#u', (string)($b->內文 ?? ''))) {
            $lines = explode("\n", (string)$b->內文);
            for ($i = 0; $i < count($lines); $i++) {
                if (!preg_match('#^\s*(?:項目：)?([一二三四五六七八九十百○零]+)、(.+)$#u', $lines[$i], $m)) continue;
                $body = trim($m[2]);
                for ($j = $i + 1; $j < min($i + 4, count($lines)); $j++) {
                    $l = trim($lines[$j]);
                    if (preg_match('#^議事處意見[：:](.*)$#u', $l, $o)) {
                        $items[] = ['no' => $m[1], 'text' => $body, 'opinion' => trim($o[1]), 'bills' => [], 'types' => [], 'from' => $i, 'to' => $j];
                        $i = $j;
                        continue 2;
                    }
                    if (preg_match('#^(?:項目：)?[一二三四五六七八九十百○零]+、#u', $l)) break;
                    $body .= $l;
                }
            }
        }
        $out = [];
        foreach ($items as $it) {
            $no = is_numeric($it['no']) ? self::cnNum(intval($it['no'])) : $it['no'];
            $h = '<div class="pcard agenda">';
            $h .= '<div class="ptitle">' . ($no ? self::e($no) . '、' : '') . self::e($it['text']) . '</div>';
            if ($it['opinion'] !== '') $h .= '<div class="pbody"><span class="pk">議事處意見</span>' . self::e($it['opinion']) . '</div>';
            if ($it['bills']) {
                $multi = count($it['bills']) > 1;
                $h .= '<div class="plinks">';
                foreach ($it['bills'] as $k => $bill) {
                    $bn = rawurlencode($bill);
                    $sfx = $multi ? '（' . ($k + 1) . '）' : '';
                    $h .= '<a class="act" href="https://ppg.ly.gov.tw/ppg/bills/' . $bn . '/details" target="_blank" rel="noopener">議事暨公報資訊網' . $sfx . ' ↗</a>';
                    if (($it['types'][$k] ?? null) === '法律案') $h .= '<a class="act" href="https://lawtrace.tw/law/compare?source=bill:' . $bn . '" target="_blank" rel="noopener">法律條文對照（LawTrace）' . $sfx . ' ↗</a>';
                }
                $h .= '</div>';
            }
            $out[] = [$it['from'], $it['to'], $h . '</div>'];
        }
        return $out;
    }

    /** 內文某幾行換成卡片（連續的卡片包在同一個 .pcards），其餘照原文斷行 */
    public static function textWithCards($text, array $cards)
    {
        $lines = explode("\n", (string)$text);
        usort($cards, fn($a, $b) => $a[0] - $b[0]);
        $h = '';
        $buf = [];
        $open = false;
        $flush = function () use (&$buf, &$h) {
            $t = trim(implode("\n", $buf));
            if ($t !== '') $h .= '<div>' . nl2br(self::e($t)) . '</div>';
            $buf = [];
        };
        $i = 0;
        foreach ($cards as [$from, $to, $card]) {
            if ($from < $i) continue;
            $gap = array_slice($lines, $i, $from - $i);
            if (trim(implode('', $gap)) !== '') {
                if ($open) { $h .= '</div>'; $open = false; }
                $buf = $gap;
                $flush();
            }
            if (!$open) { $h .= '<div class="pcards">'; $open = true; }
            $h .= $card;
            $i = $to + 1;
        }
        if ($open) $h .= '</div>';
        $buf = array_slice($lines, $i);
        $flush();
        return $h;
    }

    public static function cnNum($n)
    {
        $d = ['', '一', '二', '三', '四', '五', '六', '七', '八', '九'];
        if ($n <= 0) return (string)$n;
        if ($n < 10) return $d[$n];
        if ($n < 100) return ($n >= 20 ? $d[intdiv($n, 10)] : '') . '十' . $d[$n % 10];
        return $d[intdiv($n, 100)] . '百' . ($n % 100 ? ($n % 100 < 10 ? '零' . $d[$n % 100] : ($n % 100 < 20 ? '一' : '') . self::cnNum($n % 100)) : '');
    }

    /** 只有黨徽（沒有黨徽的政黨用小圓點），title 放政黨全名 */
    /** 黨籍名稱 => 黨徽網址：從 LYAPI 歷屆立委的「黨籍黨徽」整理，快取一天；沒有黨徽的政黨不在表裡 */
    public static function partyLogos()
    {
        static $map = null;
        if (is_null($map)) {
            $map = [];
            try {
                $res = LYAPI::cachedQuery('/legislators?' . LYAPI::qs(['output_fields' => ['黨籍', '黨籍黨徽'], 'limit' => 2000]), '各政黨黨徽');
                foreach ($res->legislators ?? [] as $l) {
                    if (($l->黨籍黨徽 ?? null) and ($p = trim($l->黨籍 ?? ''))) {
                        $map[$p] = $l->黨籍黨徽;
                    }
                }
            } catch (Exception $e) {
                // 拿不到就全部用色點，不影響頁面
            }
        }
        return $map;
    }

    public static function partyLogoUrl($full)
    {
        return self::partyLogos()[$full] ?? null;
    }

    public static function partyIcon($full)
    {
        $full = trim((string)$full) ?: '無黨籍';
        if ($url = self::partyLogoUrl($full)) {
            return sprintf('<img class="picon" src="%s" alt="%s" title="%s" width="16" height="16">', $url, self::e(self::partyShort($full)), self::e($full));
        }
        return sprintf('<i class="picon" role="img" aria-label="%s" title="%s" style="background:%s"></i>', self::e(self::partyShort($full)), self::e($full), self::PARTY_COLOR[self::partyShort($full)] ?? '#8a8a8a');
    }

    public static function partyChip($full)
    {
        $full = trim((string)$full) ?: '無黨籍';
        $short = self::partyShort($full);
        if ($url = self::partyLogoUrl($full)) {
            $icon = sprintf('<img src="%s" alt="" width="16" height="16">', $url);
        } else {
            $icon = sprintf('<i style="background:%s"></i>', self::PARTY_COLOR[$short] ?? '#8a8a8a');
        }
        return sprintf('<span class="pchip" title="%s">%s%s</span>', self::e($full), $icon, self::e($short));
    }

    /**
     * 公報記名表決的結構化區塊：議題、型態與時間、贊成／反對／棄權各列名單（照公報順序，名字前放黨徽；不用顏色區分選項，免得被讀成政黨陣營色）
     * $v 來自 LYAPI /votes；$parties 姓名 → 政黨全名
     */
    public static function voteBlock($v, array $parties, array $serving = [], $result = null, array $props = [], $screens = '')
    {
        $e = [self::class, 'e'];
        $sq = fn($x) => trim(preg_replace('#[\s　]+#u', ' ', (string)$x));
        $r = $v->表決結果 ?? null;
        $cnt = [];
        foreach (['贊成', '反對', '棄權'] as $k) {
            $cnt[$k] = intval($r->{$k . '人數'} ?? count((array)($v->{$k} ?? [])));
        }
        $time = preg_replace('#^(中華民國)?\d+年\d+月\d+日\s*#u', '', $sq($v->表決時間 ?? ''));
        $h = '<div class="vote">';
        $h .= '<div class="vtopic">' . $e($sq($v->表決議題 ?? '')) . '</div>';
        $h .= '<div class="vmeta muted small">' . $e(implode('・', array_filter([$sq($v->表決型態 ?? ''), $time, isset($r->出席人數) ? '出席 ' . intval($r->出席人數) . ' 人' : '']))) . '</div>';
        if ($props) {
            $h .= '<div class="vprops"><span class="pk">提案</span>' . implode('、', array_map(fn($c) => '<a class="linkish" href="#' . $e($c['id']) . '" data-jump="' . $e($c['id']) . '">' . $e($c['title'] ?: '提案') . ' ↑</a>', $props)) . '</div>';
        }
        if ($result) {
            $h .= '<div class="vresult"><span class="pk">結果</span>' . $e($result) . '</div>';
        }
        $h .= '<div class="vopts">';
        foreach (['贊成', '反對', '棄權'] as $k) {
            $h .= '<div class="vopt"><div class="vk">' . $k . ' ' . $cnt[$k] . ' 人</div>';
            $names = (array)($v->{$k} ?? []);
            if ($names) {
                // 照公報名單原本的順序，每個名字前面放黨徽
                $h .= '<div class="vnames">' . implode('、', array_map(function ($n) use ($parties, $e) {
                    $pty = $parties[$n] ?? null;
                    $icon = $pty ? self::partyIcon($pty) : '';
                    $name = $pty ? '<a class="linkish" href="/legislator/' . rawurlencode($n) . '">' . $e($n) . '</a>' : $e($n);
                    return '<span class="vname">' . $icon . $name . '</span>';
                }, $names)) . '</div>';
            }
            $h .= '</div>';
        }
        // 未投票：那天在任、但不在贊成／反對／棄權名單裡的立委（沒出席、出席沒按、或擔任主席）
        if ($serving) {
            $voted = array_flip(array_merge((array)($v->贊成 ?? []), (array)($v->反對 ?? []), (array)($v->棄權 ?? [])));
            $miss = array_values(array_filter($serving, fn($n) => !isset($voted[$n])));
            $h .= '<div class="vopt"><div class="vk">未投票 ' . count($miss) . ' 人</div>';
            if ($miss) {
                $h .= '<div class="vnames">' . implode('、', array_map(fn($n) => '<span class="vname">' . self::partyIcon($parties[$n] ?? '') . '<a class="linkish" href="/legislator/' . rawurlencode($n) . '">' . $e($n) . '</a></span>', $miss)) . '</div>';
            }
            $h .= '</div>';
        }
        return $h . '</div>' . $screens . '</div>';
    }

    /** 公報的表決時間（「中華民國115年11月20日 下午3時26分30秒」）→ unix time；看不懂回傳 null */
    public static function rocTime($s)
    {
        if (!preg_match('#(\d+)年(\d+)月(\d+)日\s*(上午|下午|中午)?\s*(\d+)時(\d+)分(?:(\d+)秒)?#u', (string)$s, $m)) {
            return null;
        }
        $h = intval($m[5]);
        if ($m[4] === '下午' and $h < 12) {
            $h += 12;
        }
        return strtotime(sprintf('%04d-%02d-%02d %02d:%02d:%02d +08:00', intval($m[1]) + 1911, $m[2], $m[3], $h, $m[6], intval($m[7] ?? 0)));
    }

    /**
     * 議場表決螢幕的畫面（ly.govapi.tw 的 IVOD 畫面分析，MeetHelper::ivodVotes 的一筆）：縮圖一排，
     * 點了用公報附圖的放大檢視（←→ 切換第一頁、第二頁）
     */
    public static function voteScreens(array $sv, $ivod, $clock)
    {
        $e = [self::class, 'e'];
        $n = count($sv['pages']);
        $h = '<figure class="vscreens"><div class="gzimgrow">';
        foreach ($sv['pages'] as $i => $p) {
            $cap = '約 ' . $clock . ' 議場表決螢幕' . ($n > 1 ? '（第 ' . ($i + 1) . ' 頁）' : '');
            $th = ($p['width'] and $p['height']) ? intval(round($p['height'] * 240 / $p['width'])) : 135;
            $h .= '<a class="gzimg" href="' . $e($p['url']) . '" target="_blank" rel="noopener" data-cap="' . $e($cap) . '" title="放大看表決螢幕"><img loading="lazy" src="' . $e($p['thumb']) . '" width="240" height="' . $th . '" alt="' . $e($cap) . '"></a>';
        }
        return $h . '</div></figure>';
    }

    /**
     * 還沒有公報時（AI 版本）的表決卡片：只有影片裡議場表決螢幕的票數和畫面。
     * 票數是畫面分析依座位格顏色數的，議題和每位委員投什麼看畫面，公報出版後以公報為準
     */
    public static function videoVoteBlock(array $sv, $ivod, $clock)
    {
        $e = [self::class, 'e'];
        $h = '<div class="vote">';
        $h .= '<div class="vtopic">議場表決螢幕</div>';
        $h .= '<div class="vmeta muted small">約 ' . $e($clock) . '・投票 ' . ($sv['贊成'] + $sv['反對'] + $sv['棄權']) . ' 人</div>';
        $h .= '<div class="vopts vcounts">';
        foreach (['贊成', '反對', '棄權'] as $k) {
            $h .= '<div class="vopt"><div class="vk">' . $k . ' ' . intval($sv[$k]) . ' 人</div></div>';
        }
        $h .= '</div><div class="muted small">票數依影片中議場表決螢幕的座位顏色計算，表決議題和每位委員的投票請看畫面；公報出版後以公報為準。</div>';
        return $h . self::voteScreens($sv, $ivod, $clock) . '</div>';
    }

    /** 資料狀態標籤（一筆會議只有這一個標籤） */
    public static function statusTag($m)
    {
        $cls = ['gazette' => 'gz', 'ai' => 'ai', 'processing' => 'live', 'scheduled' => '', 'novideo' => 'novideo', 'inspection' => 'novideo'][$m->status] ?? '';
        return sprintf('<span class="status %s">%s</span>', $cls, self::e($m->status_label));
    }

    /** 會議種類・委員會（一般文字） */
    public static function kind($m)
    {
        $unit = $m->unit ?? '';
        $extra = ($unit !== '' and strpos($unit, $m->type) === false) ? '・' . self::e($unit) : '';
        return '<span class="kind">' . Glossary::term($m->type) . $extra . '</span>';
    }

    /** 列表左側的日期 */
    public static function dateBlock($d)
    {
        if (!$d) {
            return '';
        }
        return sprintf('<span class="dyr">%s 年</span><span class="dnum">%s</span><span class="dwk">星期%s</span>', self::year($d), self::mmdd($d), self::dow($d));
    }

    /** 院會：三讀 N 案、表決 N 次；已排定的院會：排入討論事項 */
    public static function marksOf($m)
    {
        if ($m->type !== '院會') {
            return [];
        }
        $out = [];
        if (!empty($m->marks['三讀'])) {
            $out[] = "三讀 {$m->marks['三讀']} 案";
        }
        if (!empty($m->marks['表決'])) {
            $out[] = "表決 {$m->marks['表決']} 次";
        }
        if (!$out and $m->status === 'scheduled' and strpos($m->subject ?? '', '討論事項') !== false) {
            $out[] = '排入討論事項';
        }
        return $out;
    }

    public static function markKeys($m)
    {
        $keys = [];
        foreach (self::marksOf($m) as $t) {
            if (strpos($t, '三讀') === 0) {
                $keys[] = '三讀';
            } elseif (strpos($t, '表決') === 0) {
                $keys[] = '表決';
            }
        }
        return $keys;
    }

    /** 這天的議程：委員會在做什麼（審預算）、院會三讀表決、黨團協商誰主持 */
    public static function agendaLine($m)
    {
        $t = '';
        if (in_array($m->type, ['委員會', '聯席會議', '全院委員會'])) {
            $t = implode('、', array_diff($m->kinds ?? [], ['其他']));
        } elseif ($m->type === '院會') {
            $t = implode('、', self::marksOf($m));
        }
        return $t !== '' ? '<div class="agenda">這天的議程：' . self::e($t) . '</div>' : '';
    }

    /** 關鍵字標亮 */
    public static function hl($text, $q)
    {
        $s = self::e($text);
        if ($q === '' or is_null($q)) {
            return $s;
        }
        return str_replace(self::e($q), '<mark>' . self::e($q) . '</mark>', $s);
    }

    /** 關鍵字前後各 n 字 */
    public static function snippet($text, $q = '', $n = 60)
    {
        $text = trim(preg_replace('#\s+#u', ' ', (string)$text));
        $i = ($q !== '' and !is_null($q)) ? mb_strpos($text, $q) : false;
        if ($i === false) {
            return mb_substr($text, 0, $n * 2) . (mb_strlen($text) > $n * 2 ? '…' : '');
        }
        $a = max(0, $i - $n);
        $b = min(mb_strlen($text), $i + mb_strlen($q) + $n);
        return ($a > 0 ? '…' : '') . mb_substr($text, $a, $b - $a) . ($b < mb_strlen($text) ? '…' : '');
    }

    /**
     * 公報版的發言者字串 → [顯示名, 角色(立委／官員／主席／紀錄／其他), 人名]
     * 例：「林委員德福」→ ['林德福 委員', '立委', '林德福']
     */
    public static function parseSpeaker($sp)
    {
        $sp = trim((string)$sp);
        if ($sp === '' or $sp === '〔結構〕') {
            return ['', '紀錄', null];
        }
        if (strpos($sp, '主席') === 0) {
            return ['主席', '主席', null];
        }
        if (preg_match('#^(.)委員(\p{Han}{1,3}' . TranscriptHelper::INDIGENOUS . ')$#u', $sp, $m)) {
            return [$m[1] . $m[2] . ' 委員', '立委', $m[1] . $m[2]];
        }
        if (preg_match('#^(\p{Han}{2,4}' . TranscriptHelper::INDIGENOUS . ')委員$#u', $sp, $m)) {
            return [$m[1] . ' 委員', '立委', $m[1]];
        }
        if (preg_match('#^(.)(' . TranscriptHelper::OFFICIAL_TITLES . ')(.{1,3})$#u', $sp, $m)) {
            return [$m[1] . $m[3] . ' ' . $m[2], '官員', $m[1] . $m[3]];
        }
        return [$sp, '其他', null];
    }

    /** 公報發言內嵌的圖片（掃描的書面報告、提案單、對照表）：縮圖全部攤開，點了在本頁放大看（common.js），新分頁開原圖仍可用 */
    public static function gazetteImages(array $imgs)
    {
        if (!$imgs) {
            return '';
        }
        $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $out = '';
        foreach ($imgs as $i => $img) {
            $w = intval($img->寬 ?? 0);
            $ht = intval($img->高 ?? 0);
            $tw = 150;
            $th = ($w and $ht) ? intval(round($ht * $tw / $w)) : null;
            $out .= '<a class="gzimg" href="' . $h($img->網址 ?? '') . '" target="_blank" rel="noopener" title="開啟原圖' . ($w ? "（{$w}×{$ht}）" : '') . '"><img src="' . $h(($img->縮圖網址 ?? null) ?: ($img->網址 ?? '')) . '" loading="lazy" width="' . $tw . '"' . ($th ? ' height="' . $th . '"' : '') . ' alt="公報附圖 ' . ($i + 1) . '"></a>';
        }
        return '<div class="gzimgs"><div class="gzimgrow">' . $out . '</div></div>';
    }
}
