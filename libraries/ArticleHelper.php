<?php

/**
 * 發言裡提到的法條（「第二百八十六條」）→ 會議當天的現行條文、這場會議議案裡各提案的修正版本。
 *
 * 法律：這場會議議事網關係文書列的議案的法律編號（黨團協商、委員會審查都有）；沒有議案的會議不提供。
 * 現行條文：會議日期當天以前最新的法律版本（LYAPI 版本日期是公布日，三讀未公布的還是舊條文）。
 * 修正版本：關係文書議案的條文對照表。審查報告的列有「提案對應」指到各提案的議案編號，再去那個提案的對照表拿修正文字。
 * 條號一律換成數字鍵（第二百八十六條 → 286、第二百七十二條之一 → 272-1），發言的寫法（國字、阿拉伯數字）跟條文對照表的寫法（第一百十條）才對得起來。
 */
class ArticleHelper
{
    const TTL = 604800;   // 法律版本、議案對照表很少變，快取一週

    /** 國字或阿拉伯數字 → 整數（二百八十六、一百十、28、２８） */
    public static function num($s)
    {
        $s = strtr(trim($s), ['０' => '0', '１' => '1', '２' => '2', '３' => '3', '４' => '4', '５' => '5', '６' => '6', '７' => '7', '８' => '8', '９' => '9']);
        if (preg_match('#^\d+$#', $s)) {
            return intval($s);
        }
        $digits = ['零' => 0, '〇' => 0, '一' => 1, '二' => 2, '兩' => 2, '三' => 3, '四' => 4, '五' => 5, '六' => 6, '七' => 7, '八' => 8, '九' => 9];
        $units = ['十' => 10, '百' => 100, '千' => 1000];
        $total = 0; $cur = 0;
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            if (isset($digits[$ch])) {
                $cur = $digits[$ch];
            } elseif (isset($units[$ch])) {
                $total += ($cur ?: 1) * $units[$ch];
                $cur = 0;
            } else {
                return null;
            }
        }
        return $total + $cur;
    }

    /** 「第二百七十二條之一」→ 272-1；不是條號回 null */
    public static function key($text)
    {
        if (!preg_match('#^\s*第\s*([零〇一二兩三四五六七八九十百千\d０-９]+)\s*條(?:\s*之\s*([零〇一二三四五六七八九十\d０-９]+))?#u', (string)$text, $m)) {
            return null;
        }
        $a = self::num($m[1]);
        if (!$a) {
            return null;
        }
        $b = isset($m[2]) && $m[2] !== '' ? self::num($m[2]) : null;
        return $b ? "{$a}-{$b}" : (string)$a;
    }

    /** 簡稱：「中華民國刑法」也叫「刑法」 */
    public static function aliases($name)
    {
        $out = [$name];
        if (mb_strpos($name, '中華民國') === 0 and mb_strlen($name) > 6) {
            $out[] = mb_substr($name, 4);
        }
        return array_values(array_unique($out));
    }

    /** 這場會議議案涉及的法律：[法律編號 => [name, aliases, bills[]]] */
    public static function meetLaws($meet)
    {
        $laws = [];
        $raw = $meet->raw ?? $meet;   // MeetHelper::getMeet 包過的會議，LYAPI 原始資料在 raw
        foreach ((array)($raw->議事網資料 ?? []) as $r) {
            foreach ((array)($r->關係文書->議案 ?? []) as $doc) {
                foreach ((array)($doc->法律編號 ?? []) as $lid) {
                    $laws[$lid]['bills'][$doc->議案編號] = true;
                }
            }
        }
        foreach ($laws as $lid => &$l) {
            $res = LYAPI::cachedQuery(LYAPI::path(['law', $lid]), "法律 {$lid}", self::TTL);
            $law = $res->data ?? $res;
            $l['name'] = $law->名稱 ?? $lid;
            $l['aliases'] = self::aliases($l['name']);
            foreach (array_merge((array)($law->其他名稱 ?? []), (array)($law->別名 ?? [])) as $a) {
                if (is_string($a) and $a !== '' and !in_array($a, $l['aliases'])) $l['aliases'][] = $a;
            }
            $l['bills'] = array_keys($l['bills']);
        }
        return $laws;
    }

    /** 會議日期當天以前最新的版本：[版本編號, 日期] */
    public static function versionAt($law_id, $date)
    {
        $res = LYAPI::cachedQuery('/law/' . rawurlencode($law_id) . '/versions?limit=1000', "法律 {$law_id} 的版本", self::TTL);
        $best = null;
        foreach ($res->lawversions ?? [] as $v) {
            if (($v->日期 ?? '') <= $date and (!$best or $v->日期 > $best->日期)) {
                $best = $v;
            }
        }
        return $best ? [$best->版本編號, $best->日期] : [null, null];
    }

    /** 某版本全部條文：[條號鍵 => [條號, 內容, 版本追蹤]] */
    public static function contents($version_id)
    {
        $res = LYAPI::cachedQuery('/law_contents?' . LYAPI::qs(['版本編號' => $version_id, 'limit' => 2000]), "{$version_id} 的條文", self::TTL);
        $out = [];
        foreach ($res->lawcontents ?? [] as $c) {
            if (empty($c->條號) or !($k = self::key($c->條號))) {
                continue;
            }
            $out[$k] = ['no' => $c->條號, 'text' => $c->內容 ?? '', 'since' => $c->版本追蹤 ?? null];
        }
        return $out;
    }

    public static function bill($bill_no)
    {
        try {
            $res = LYAPI::cachedQuery(LYAPI::path(['bills', $bill_no]), "議案 {$bill_no}", self::TTL);
        } catch (Exception $e) {
            return null;
        }
        return $res->data ?? null;
    }

    /** 議案名稱裡的提案人（「委員賴士葆等20人」「國民黨黨團」「行政院」） */
    public static function proposer($bill)
    {
        $p = $bill->{'提案單位/提案委員'} ?? '';
        $p = preg_replace('#^本院#u', '', trim((string)$p));
        return $p ?: ($bill->提案來源 ?? '');
    }

    /** 對照表一列的條號鍵（列有「條號」欄就用，沒有就看修正、現行文字開頭） */
    public static function rowKey($row)
    {
        foreach (['條號', '修正', '現行', '現行法', '審查會通過條文'] as $f) {
            if (!empty($row->$f) and ($k = self::key(is_array($row->$f) ? reset($row->$f) : $row->$f))) {
                return $k;
            }
        }
        return null;
    }

    /** 去掉條文開頭的條號（「第二百八十六條　對於…」→「對於…」） */
    public static function body($text)
    {
        return trim(preg_replace('#^\s*第\s*[^條]{1,12}條(?:\s*之\s*[^\s　]{1,4})?[\s　]*#u', '', (string)$text));
    }

    /**
     * 每部法律這場議案改到的條號、會議當天有的條號：前端判斷沒寫法律名稱的「第X條」是哪部法律用
     * 回傳 [法律編號 => ['touched' => [條號鍵...], 'exists' => [條號鍵...]]]
     */
    public static function keysByLaw($meet, $date)
    {
        $out = [];
        foreach (self::meetLaws($meet) as $lid => $l) {
            [$vid] = self::versionAt($lid, $date);
            $touched = [];
            foreach ($l['bills'] as $bno) {
                $bill = self::bill($bno);
                foreach ($bill->對照表 ?? [] as $table) {
                    foreach ($table->rows ?? [] as $row) {
                        if ($k = self::rowKey($row)) $touched[$k] = true;
                        // 審查報告的列不一定寫修正文字（保留、不予修正），條號看提案對應
                        foreach (is_array($row->提案對應 ?? null) ? $row->提案對應 : [] as $map) {
                            foreach ((array)($map->條號 ?? []) as $no) {
                                if ($k = self::key($no)) $touched[$k] = true;
                            }
                        }
                    }
                }
            }
            $out[$lid] = ['touched' => array_map('strval', array_keys($touched)), 'exists' => $vid ? array_map('strval', array_keys(self::contents($vid))) : []];   // 數字條號 PHP 會變成整數鍵，前端要字串
        }
        return $out;
    }

    /**
     * 這場會議要的條文資料。$keys：[[法律編號, 條號鍵], ...]（前端從發言找出來的）
     * 回傳 [法律編號 => ['name', 'version', 'version_date', 'articles' => [條號鍵 => [no, current, since, proposals[], reviews[]]]]]
     */
    public static function lookup($meet, $date, array $wanted)
    {
        return self::lookupLaws(self::meetLaws($meet), $date, $wanted);
    }

    /**
     * 法律頁「修法進度」一張卡片（一組修法）的條號：$bills 是卡片上的提案議案編號，$date 是要比對的現行條文日期
     * （三讀的卡片用三讀前一天，審議中用今天）。回傳格式同 lookup。
     */
    public static function lookupBills($law_id, $name, array $bills, $date, array $keys, $passed = null)
    {
        return self::lookupLaws([$law_id => ['name' => $name, 'aliases' => self::aliases($name), 'bills' => $bills]], $date, [$law_id => $keys], $passed);
    }

    /** $laws：[法律編號 => ['name', 'aliases', 'bills' => [議案編號]]]；$wanted：[法律編號 => [條號鍵]] */
    public static function lookupLaws(array $laws, $date, array $wanted, $passed = null)
    {
        $out = [];
        foreach ($laws as $lid => $l) {
            if (empty($wanted[$lid])) {
                continue;
            }
            [$vid, $vdate] = self::versionAt($lid, $date);
            $contents = $vid ? self::contents($vid) : [];
            $arts = [];
            foreach ($wanted[$lid] as $k) {
                $arts[$k] = ['no' => $contents[$k]['no'] ?? null, 'current' => $contents[$k]['text'] ?? null, 'since' => $contents[$k]['since'] ?? null, 'proposals' => [], 'reviews' => []];
            }
            // 三讀的修法：$passed＝三讀日期，加上三讀通過（那天起的版本）的條文
            if ($passed) {
                [$pvid] = self::versionAt($lid, $passed);
                $pc = ($pvid and $pvid !== $vid) ? self::contents($pvid) : [];
                foreach ($arts as $k => &$a) {
                    $a['passed'] = $pc[$k]['text'] ?? null;
                    $a['no'] = $a['no'] ?: ($pc[$k]['no'] ?? null);
                }
                unset($a);
            }
            $seen = [];
            $add = function ($k, $bill, $row) use (&$arts, &$seen) {
                $text = $row->修正 ?? '';
                if (!isset($arts[$k]) or isset($seen[$bill->議案編號][$k]) or trim($text) === '') {
                    return;
                }
                $seen[$bill->議案編號][$k] = true;
                $arts[$k]['proposals'][] = ['by' => self::proposer($bill), 'bill' => $bill->議案編號, 'date' => $bill->提案日期 ?? null, 'text' => self::body($text)];
            };
            foreach ($l['bills'] as $bno) {
                $bill = self::bill($bno);
                if (!$bill) {
                    continue;
                }
                foreach ($bill->對照表 ?? [] as $table) {
                    foreach ($table->rows ?? [] as $row) {
                        $k = self::rowKey($row);
                        if (!$k or !isset($arts[$k])) {
                            continue;
                        }
                        if (($bill->提案來源 ?? '') === '審查報告') {
                            // 審查報告：審查會的結論，加上提案對應指到的各提案版本
                            $arts[$k]['reviews'][] = ['bill' => $bno, 'result' => $row->{'審查會通過條文:備註'} ?? '', 'text' => self::body($row->修正 ?? '')];
                            $maps = is_array($row->提案對應 ?? null) ? $row->提案對應 : [];
                            foreach ($maps as $map) {
                                $pb = !empty($map->議案編號) ? self::bill($map->議案編號) : null;
                                foreach ($pb->對照表 ?? [] as $pt) {
                                    foreach ($pt->rows ?? [] as $prow) {
                                        if (self::rowKey($prow) === $k) {
                                            $add($k, $pb, $prow);
                                        }
                                    }
                                }
                            }
                        } else {
                            $add($k, $bill, $row);
                        }
                    }
                }
            }
            foreach ($arts as &$a) {
                usort($a['proposals'], fn($x, $y) => strcmp($x['date'] ?? '', $y['date'] ?? ''));
            }
            unset($a);
            $out[$lid] = ['name' => $l['name'], 'aliases' => $l['aliases'], 'version' => $vid, 'version_date' => $vdate, 'articles' => $arts];
        }
        return $out;
    }
}
