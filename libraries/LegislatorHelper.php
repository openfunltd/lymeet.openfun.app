<?php
/**
 * 立委：第 8–11 屆每屆的名單（立法院開放資料 legislators）、個人頁、他的那一輪、發言。
 */
class LegislatorHelper
{
    const TERMS = [11, 10, 9, 8, 7, 6, 5];
    const YEARS = [11 => '2024–2028', 10 => '2020–2024', 9 => '2016–2020', 8 => '2012–2016', 7 => '2008–2012', 6 => '2005–2008', 5 => '2002–2005'];

    /** 某屆全部立委（含離職、遞補） */
    /** 某一天在任的立委（照 listTerm 的順序）：到職日 <= 那天，而且沒離職或離職日在那天之後 */
    public static function servingOn($term, $date)
    {
        $d = str_replace('-', '/', substr((string)$date, 0, 10));
        $out = [];
        foreach (self::listTerm($term) as $name => $p) {
            if ($p['startDate'] !== '' and $p['startDate'] > $d) continue;
            if ($p['leftDate'] !== '' and $p['leftDate'] <= $d) continue;
            $out[] = $name;
        }
        return $out;
    }

    public static function listTerm($term)
    {
        static $cache = [];
        if (isset($cache[$term])) {
            return $cache[$term];
        }
        $qs = LYAPI::qs([
            '屆' => $term,
            'limit' => 300,
            'output_fields' => ['委員姓名', '黨籍', '黨團', '選區名稱', '照片位址', '是否離職', '離職日期', '離職原因', '委員會', '到職日'],
        ]);
        $res = LYAPI::apiQuery("/legislators?{$qs}", "第 {$term} 屆立委名單");
        $people = [];
        foreach ($res->legislators ?? [] as $l) {
            $name = trim($l->委員姓名);
            $people[$name] = [
                'name' => $name,
                'term' => intval($term),
                'party' => trim($l->黨籍 ?? '') ?: '無黨籍',
                'caucus' => trim($l->黨團 ?? ''),
                'area' => trim($l->選區名稱 ?? ''),
                'committees' => self::lastCommittees((array)($l->委員會 ?? [])),
                'sessions' => self::committeesBySession((array)($l->委員會 ?? [])),
                'left' => ($l->是否離職 ?? '') === '是',
                'leftDate' => trim($l->離職日期 ?? ''),
                'startDate' => trim($l->到職日 ?? ''),
                'leftReason' => trim($l->離職原因 ?? ''),
                'photo' => $l->照片位址 ?? null,
                'count' => 0,
            ];
        }
        $cache[$term] = $people;
        return $people;
    }

    /** 各會期的委員會：會期 => [委員會]（API 的寫法是「第11屆第2會期：教育及文化委員會」） */
    public static function committeesBySession(array $list)
    {
        $out = [];
        foreach ($list as $c) {
            if (preg_match('#^第(\d+)屆第(\d+)會期：(.+)$#u', trim($c), $m)) {
                $out[intval($m[2])][] = $m[3];
            }
        }
        ksort($out);
        return array_map(fn($l) => array_values(array_unique($l)), $out);
    }

    /** 這一屆有委員會資料的會期 */
    public static function sessions($term)
    {
        $all = [];
        foreach (self::listTerm($term) as $p) {
            $all += array_fill_keys(array_keys($p['sessions']), true);
        }
        $all = array_keys($all);
        sort($all);
        return $all;
    }

    /**
     * 不分區的政黨名單排名（號次）：立法院資料沒有，取自 CCAPI（ly.cc.govapi.tw，中選會資料）。
     * 帶 LYAPI_TOKEN（同一組 token）；名單一屆內很少變，一天抓一次存在暫存目錄；抓不到回傳空陣列（組內退回照名字排）。
     * @return [姓名 => 號次]
     */
    public static function partyListRanks($term)
    {
        $file = sys_get_temp_dir() . "/lymeet-cc-ly-ranks-{$term}.json";
        if (file_exists($file) and filemtime($file) > time() - 86400) {
            return json_decode(file_get_contents($file), true) ?: [];
        }
        $url = 'https://ly.cc.govapi.tw/api/councilors?' . http_build_query(['屆次' => $term, 'limit' => 300]) . '&output_fields=' . urlencode('姓名') . '&output_fields=' . urlencode('號次') . '&output_fields=' . urlencode('選區別');
        $curl = curl_init($url);
        $headers = ['Accept: application/json'];
        if (getenv('LYAPI_TOKEN')) {
            $headers[] = 'Authorization: Bearer ' . getenv('LYAPI_TOKEN');   // CCAPI 和 LYAPI 共用 token
        }
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'lymeet.openfun.app (' . ($_SERVER['HTTP_HOST'] ?? 'cli') . ')']);
        $start = microtime(true);
        $res = curl_exec($curl);
        $ok = curl_getinfo($curl, CURLINFO_HTTP_CODE) == 200;
        curl_close($curl);
        LYAPI::addLog($url, "第 {$term} 屆不分區名單排名（CCAPI）", sprintf('%.2fs', microtime(true) - $start));
        $json = $ok ? json_decode($res) : null;
        if (!$json or !isset($json->councilors)) {
            @touch($file, time() - 86400 + 600);   // 失敗的話 10 分鐘內不再試
            return file_exists($file) ? (json_decode(file_get_contents($file), true) ?: []) : [];
        }
        $out = [];
        foreach ($json->councilors as $c) {
            if (str_starts_with($c->選區別 ?? '', '全國') and !empty($c->號次)) {
                $out[trim($c->姓名)] = intval($c->號次);
            }
        }
        @file_put_contents($file, json_encode($out, JSON_UNESCAPED_UNICODE));
        return $out;
    }

    /** 委員會取該屆最後一個會期的（API 的寫法是「第11屆第2會期：教育及文化委員會」） */
    public static function lastCommittees(array $list)
    {
        $by_session = [];
        foreach ($list as $c) {
            if (preg_match('#^第(\d+)屆第(\d+)會期：(.+)$#u', trim($c), $m)) {
                $by_session[intval($m[2])][] = $m[3];
            } elseif (trim($c) !== '') {
                $by_session[0][] = trim($c);
            }
        }
        if (!$by_session) {
            return [];
        }
        krsort($by_session);
        // 程序委員會是另外指派的，和常設委員會一起列
        return array_values(array_unique(reset($by_session)));
    }

    /**
     * 某屆立委依「該屆黨籍」分組：在任的依發言段數排序，已離職的留在原黨籍那組、排最後。
     * @return [parties => [短黨名 => ['full', 'people' => [...], 'gone' => n]], 'all' => people]
     */
    public static function byParty($term)
    {
        $people = self::listTerm($term);
        $counts = self::speechCounts($term);
        foreach ($people as &$p) {
            $p['count'] = $counts[$p['name']] ?? 0;
        }
        unset($p);
        uasort($people, function($a, $b) {
            if ($a['left'] !== $b['left']) {
                return $a['left'] <=> $b['left'];
            }
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }
            return strcmp($a['name'], $b['name']);
        });
        $groups = [];
        foreach ($people as $p) {
            $short = SiteHelper::partyShort($p['party']);
            if (!isset($groups[$short])) {
                $groups[$short] = ['short' => $short, 'full' => $p['party'], 'people' => [], 'gone' => 0, 'active' => 0];
            }
            $groups[$short]['people'][] = $p;
            if ($p['left']) {
                $groups[$short]['gone'] ++;
            } else {
                $groups[$short]['active'] ++;
            }
        }
        uasort($groups, function($a, $b) {
            if (($a['short'] === '無黨籍') !== ($b['short'] === '無黨籍')) {
                return ($a['short'] === '無黨籍') <=> ($b['short'] === '無黨籍');
            }
            return $b['active'] <=> $a['active'];
        });
        return $groups;
    }

    // 縣市順序同 cc.govapi.tw（直轄市在前）；第 8 屆的「桃園縣」排在桃園市的位置
    const COUNTIES = ['臺北市', '新北市', '臺中市', '臺南市', '高雄市', '桃園市', '宜蘭縣', '新竹縣', '新竹市', '基隆市', '苗栗縣', '彰化縣', '南投縣', '雲林縣', '嘉義市', '嘉義縣', '屏東縣', '臺東縣', '花蓮縣', '澎湖縣', '金門縣', '連江縣'];
    const STANDING = ['內政委員會', '外交及國防委員會', '經濟委員會', '財政委員會', '教育及文化委員會', '交通委員會', '司法及法制委員會', '社會福利及衛生環境委員會'];

    /** 選區名稱 → [排序鍵, 分組名稱, 組內顯示的選區] */
    public static function areaKey($area)
    {
        $a = str_replace('台', '臺', $area);
        if (preg_match('#不分區|僑#u', $a)) {
            return [[3, 0, 0], '全國不分區及僑居國外國民', ''];
        }
        if (preg_match('#^(平地|山地)原住民#u', $a, $m)) {
            return [[2, $m[1] === '平地' ? 0 : 1, 0], $m[1] . '原住民', ''];
        }
        $county = mb_substr($a, 0, 3);
        $rank = array_search($county === '桃園縣' ? '桃園市' : $county, self::COUNTIES);
        $no = preg_match('#第(\d+)選舉區#u', $a, $m) ? intval($m[1]) : 0;
        return [[1, $rank === false ? 99 : $rank, $no], $county, $no ? "第 {$no} 選區" : ''];
    }

    /**
     * 某屆立委分組（不依發言數量排序）：
     *   by=area：依縣市（順序同 cc.govapi.tw）、原住民，不分區再依政黨（席次多的在前），組內依名單排名
     *   by=committee：依指定會期（預設最後一個會期）的常設委員會；資料裡沒有常設委員會的（到職不久就離職）另一組
     * 組內依選區排；已離職的留在原組、排最後。
     * @return [['key', 'title', 'sub', 'people' => [...], 'active', 'gone']]
     */
    public static function grouped($term, $by = 'area', $session = null)
    {
        $people = array_values(self::listTerm($term));
        $ranks = $by === 'area' ? self::partyListRanks($term) : [];
        $seats = [];
        foreach ($people as &$p) {
            [$p['akey'], $p['county'], $p['district']] = self::areaKey($p['area']);
            if ($p['akey'][0] === 3) {
                $p['rank'] = $ranks[$p['name']] ?? null;
                $p['akey'][2] = $p['rank'] ?? 999;   // 不分區組內依名單排名
            }
            if ($session) {
                $p['committees'] = $p['sessions'][$session] ?? [];
            }
            $p['short'] = SiteHelper::partyShort($p['party']);
            if (!$p['left']) {
                $seats[$p['short']] = ($seats[$p['short']] ?? 0) + 1;
            }
        }
        unset($p);
        usort($people, fn($a, $b) => [$a['left'], $a['akey'], $a['name']] <=> [$b['left'], $b['akey'], $b['name']]);
        $groups = [];
        $put = function ($key, $title, $sub, $p, $order) use (&$groups) {
            if (!isset($groups[$key])) {
                $groups[$key] = ['key' => $key, 'title' => $title, 'sub' => $sub, 'people' => [], 'active' => 0, 'gone' => 0, 'order' => $order];
            }
            $groups[$key]['people'][] = $p;
            $groups[$key][$p['left'] ? 'gone' : 'active'] ++;
        };
        foreach ($people as $p) {
            if ($session and !isset($p['sessions'][$session]) and ($p['left'] or $p['sessions'])) {
                continue;   // 這個會期還沒到職或已離職
            }
            if ($by === 'committee') {
                $mine = array_values(array_intersect(self::STANDING, $p['committees']));
                if (!$mine) {
                    $put('none', '沒有常設委員會資料', '', $p, [1, 0]);
                }
                foreach ($mine as $c) {
                    $put($c, $c, '', $p, [0, array_search($c, self::STANDING)]);
                }
            } elseif ($p['akey'][0] === 3) {
                $put('party-list-' . $p['short'], '不分區・' . $p['short'], '', $p, [3, -($seats[$p['short']] ?? 0), $p['short'] === '無黨籍' ? 1 : 0]);
            } else {
                $put($p['county'], $p['county'], '', $p, array_slice($p['akey'], 0, 2));
            }
        }
        uasort($groups, fn($a, $b) => $a['order'] <=> $b['order']);
        return array_values($groups);
    }

    /** 這一屆有哪些黨（篩選用），依在任席次多到少，無黨籍最後 */
    public static function parties($term)
    {
        $seats = [];
        foreach (self::listTerm($term) as $p) {
            $short = SiteHelper::partyShort($p['party']);
            $seats[$short] = ($seats[$short] ?? 0) + ($p['left'] ? 0 : 1);
        }
        uksort($seats, fn($a, $b) => [$a === '無黨籍', -$seats[$a]] <=> [$b === '無黨籍', -$seats[$b]]);
        return array_keys($seats);
    }

    /** 這一屆每位委員的發言段數（公報發言索引），用來排序；agg 最多回 agg_size 個 */
    public static function speechCounts($term)
    {
        $qs = LYAPI::qs(['屆' => $term, '區塊種類' => '發言', '發言者身分' => '委員', 'limit' => 0, 'agg' => '發言者', 'agg_size' => 300]);
        $res = LYAPI::speeches($qs, "第 {$term} 屆每位委員的發言段數");
        $out = [];
        foreach ($res->aggs[0]->buckets ?? [] as $b) {
            $out[$b->發言者] = intval($b->count);
        }
        return $out;
    }

    /** 這個人在第 8–11 屆各屆的資料（看得出換黨）：屆 => info */
    public static function termsOf($name)
    {
        $out = [];
        foreach (self::TERMS as $t) {
            try {
                $list = self::listTerm($t);
            } catch (Exception $e) {
                continue;
            }
            if (isset($list[$name])) {
                $out[$t] = $list[$name];
            }
        }
        return $out;
    }

    /** 立委基本資料（最近一屆）；找不到丟 LYAPI_NotFound */
    public static function get($name)
    {
        $terms = self::termsOf($name);
        if (!$terms) {
            throw new LYAPI_NotFound("legislator {$name}");
        }
        $latest = max(array_keys($terms));
        $info = $terms[$latest];
        $info['terms'] = $terms;
        return $info;
    }

    /** 公報的發言者寫法：洪孟楷 → 洪委員孟楷（複姓的人用 q 片語比對也找得到） */
    public static function gazetteName($name)
    {
        return mb_substr($name, 0, 1) . '委員' . mb_substr($name, 1);
    }

    /**
     * 發言（公報發言索引），可加關鍵字與日期區間，依會議分組；一頁列最近 $per 場會議（不是 50 段發言：發言多的委員一場就上百段，
     * 以前一頁常常只有 1 場）。翻頁用日期：$before＝這一頁只看這天以前（不含）的會議。
     * 先只抓 會議代碼／日期 找出這一頁的會議（照日期往前數到 $per 場，同一天的會議一起列），再抓那幾天的發言全文。
     * @return object { unavailable, groups, next_before（還有更早的會議時給下一頁的 before）, before }
     */
    public static function speeches($name, $q = '', $before = null, $from = null, $to = null, $role = '委員', $per = 10)
    {
        $out = new StdClass;
        $out->unavailable = false;
        $out->groups = [];
        $out->before = $before;
        $out->next_before = null;
        $top = $to ?: SiteHelper::today();
        if ($before) {
            $top = min($top, SiteHelper::addDays($before, -1));
        }
        if ($from and $from > $top) {
            return $out;
        }
        $base = [
            '發言者' => $name,
            '發言者身分' => $role,   // 委員：以委員身分發言；主席：擔任主席（公報記的主席發言者）
            '區塊種類' => '發言',
            '包含AI' => 1,           // 還沒有公報的會議日用 AI 逐字稿（AI 修正版優先，同一場同一天只會有其中一種）
            'q' => $q !== '' ? '"' . trim($q, '"') . '"' : null,
            'sort' => '日期>',
        ];
        $what = "{$name} " . ($role === '主席' ? '擔任主席的發言' : '的發言') . ($q !== '' ? "（{$q}）" : '');
        // 1. 這一頁的會議：照日期往前，數到第 $per 場；那一天的其他會議也算進來（下一頁從更早一天開始，才不會漏）
        $meets = [];
        $cut = null;
        for ($pg = 1; $pg <= 5 and !$out->next_before; $pg ++) {
            $res = LYAPI::speeches(LYAPI::qs($base + ['日期:' => ($from ?: '1990-01-01') . ",{$top}", 'limit' => 1000, 'page' => $pg,
                'output_fields' => ['會議代碼', '日期']]), "{$what}：找這一頁的會議");
            if (is_null($res)) {
                $out->unavailable = true;
                return $out;
            }
            foreach ((array)($res->speeches ?? []) as $sp) {
                $d = substr((string)($sp->日期 ?? ''), 0, 10);
                if ($cut and $d < $cut) {
                    $out->next_before = $cut;
                    break;
                }
                $mid = is_array($sp->會議代碼) ? ($sp->會議代碼[0] ?? '') : $sp->會議代碼;
                $meets[$mid] = true;
                if (!$cut and count($meets) >= $per) {
                    $cut = $d;
                }
            }
            if ($pg >= intval($res->total_page ?? 1)) {
                break;
            }
        }
        if (!$meets) {
            return $out;
        }
        $low = $cut ?: ($from ?: '1990-01-01');
        // 2. 那幾天的發言全文（看更多的段數、挑最長的 3 段要用）
        $all = [];
        for ($pg = 1; $pg <= 5; $pg ++) {
            $res = LYAPI::speeches(LYAPI::qs($base + ['日期:' => "{$low},{$top}", 'limit' => 1000, 'page' => $pg,
                'output_fields' => ['發言編號', '文件編號', '會議代碼', '會議種類', '日期', '發言者', '發言者身分', '內文', '發言時間', '影片', '順序', '段落', '質詢輪次委員', '來源', 'AI版本']]), $what);
            if (is_null($res)) {
                $out->unavailable = true;
                return $out;
            }
            $all = array_merge($all, (array)($res->speeches ?? []));
            if ($pg >= intval($res->total_page ?? 1)) {
                break;
            }
        }
        $out->groups = SearchHelper::groupByMeet($all);
        // 依列表上顯示的會議日期排（同一天好幾場的發言交錯出現；公報發言的日期也可能跟會議日期差一天，照第一次出現的順序會亂）
        $last = fn($g) => ($g['meet']->date ?? '') ?: max(array_map(fn($h) => substr((string)($h->日期 ?? ''), 0, 10), $g['hits']));
        usort($out->groups, fn($a, $b) => strcmp($last($b), $last($a)));
        return $out;
    }

    /** 發言過的會議數（agg 最多 100 個 bucket，超過就寫 100+） */
    public static function meetCount($name)
    {
        $qs = LYAPI::qs(['發言者' => $name, '發言者身分' => '委員', '區塊種類' => '發言', '包含AI' => 1, 'limit' => 0, 'agg' => '會議代碼']);
        $res = LYAPI::speeches($qs, "{$name} 發言過的會議數");
        if (is_null($res)) {
            return [null, null];
        }
        $n = count($res->aggs[0]->buckets ?? []);
        return [$n >= 100 ? '100+' : $n, intval($res->total ?? 0)];
    }

    /** 擔任主席的會議數：公報發言索引裡發言者是他、身分是「主席」的會議（含代理主席；公報還沒出版的會議不算） */
    public static function chairCount($name)
    {
        $qs = LYAPI::qs(['發言者' => $name, '發言者身分' => '主席', 'limit' => 0, 'agg' => '會議代碼', 'agg_size' => 1000]);
        $res = LYAPI::speeches($qs, "{$name} 擔任主席的會議數");
        return is_null($res) ? null : count($res->aggs[0]->buckets ?? []);
    }

    /**
     * 他的那一輪：已細分、以人為單位的段（國是論壇、總質詢、委員詢答、公聽會、協商）。
     * @return [meet_id => [ ['unit', 'label', 'anchor', 'doc', 'date'] ]]
     */
    public static function rounds($name)
    {
        $qs = LYAPI::qs([
            'q' => '"' . self::gazetteName($name) . '"',
            '段種類' => 'person',
            'limit' => 200,
            'sort' => '日期>',
            'output_fields' => ['會議代碼', '段名', '單元名稱', '日期', '文件編號', '發言起', '段序', '單元序'],
        ]);
        try {
            $res = LYAPI::apiQuery("/meet_sections?{$qs}", "{$name} 的那一輪");
        } catch (LYAPI_NotFound $e) {
            return [];
        }
        $out = [];
        $seen = [];
        foreach ($res->meet_sections ?? [] as $s) {
            $mid = is_array($s->會議代碼) ? ($s->會議代碼[0] ?? '') : $s->會議代碼;
            $key = "{$mid}|{$s->單元序}|{$s->段序}";
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[$mid][] = [
                'unit' => $s->單元名稱,
                'label' => $s->段名,
                'anchor' => MeetHelper::sectionAnchor($s),
                'doc' => $s->文件編號 ?? null,
                'date' => $s->日期 ?? null,
            ];
        }
        return $out;
    }

    /** 搜尋用：第 8–11 屆名單裡名字符合的人 */
    public static function search($q)
    {
        $found = [];
        foreach (self::TERMS as $t) {
            try {
                foreach (self::listTerm($t) as $name => $p) {
                    if (isset($found[$name])) {
                        continue;
                    }
                    if (mb_strpos($name, $q) !== false or (mb_strlen($q) >= 2 and mb_strpos($q, $name) !== false)) {
                        $found[$name] = $p;
                    }
                }
            } catch (Exception $e) {
            }
        }
        return array_values($found);
    }
}
